<?php
/**
 * Free Library schema, seed, and cover migration operations.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-free-library-image-marker-schema.php';
require_once __DIR__ . '/class-free-library-localization-record-migration.php';

/**
 * Runs the existing Library migrations and bounded compatibility repairs.
 *
 * @phpstan-type SeedDefinition array{name: string, archetype: string, media_type: string, formats: string, config: array<string, mixed>}
 * @phpstan-type ManagedSeedValues array{name: string, logical_archetype: string, media_type: string, allowed_formats: string, type_config: string|false, is_subsidiary: int, show_in_catalogue: int}
 * @phpstan-type CoverReport array{success: int, skipped: int, failed: int, cleanup_pending: array<array<string, mixed>>, cleanup_completed: array<array<string, mixed>>, cleanup_candidates: array<array<string, mixed>>, local_cleanup_pending: array<array<string, mixed>>, local_reference_uncertain: array<array<string, mixed>>, errors: array<array{code: string, message: string}>}
 */
class Free_Library_Migration {
	/**
	 * Seed modes are deliberately explicit because the migration runner is
	 * also used by legacy upgrade paths.  The default is read/write inert:
	 * existing term ownership is never inferred from a slug.
	 */
	const SEED_MODE_PRESERVE_EXISTING  = 'preserve_existing';
	const SEED_MODE_INITIALIZE_MISSING = 'initialize_missing';
	const SEED_MODE_LEGACY_OVERWRITE   = 'legacy_overwrite';

	/**
	 * Options that hold a Google OAuth client secret or refresh token. They are
	 * read only by the server-side OAuth flow, so they must not autoload on
	 * every request. The contract test keeps this list equal to the names the
	 * credential and settings sources actually write.
	 */
	const GOOGLE_SECRET_OPTIONS = array(
		'free_library_google_oauth_client_secret',
		'free_library_google_drive_client_secret',
		'free_library_youtube_client_secret',
		'free_library_google_drive_refresh_token',
		'free_library_youtube_refresh_token',
	);

	/**
	 * Keep the historical boolean API while exposing a bounded diagnostic
	 * result for callers that need to distinguish a completed migration from
	 * a retryable stage failure.
	 *
	 * @param mixed $mode Seed mode validated against the existing closed vocabulary.
	 * @return bool
	 */
	public static function run( $mode = self::SEED_MODE_PRESERVE_EXISTING ) {
		return true === self::run_result( $mode );
	}

	/**
	 * Run the composed schema/seed migration and preserve the stage that
	 * failed without exposing SQL, paths, credentials, or provider details.
	 *
	 * Legacy dbDelta-backed helpers do not provide a reliable result contract;
	 * their exceptions are observable, but their return values are not. The
	 * Canonical database creation and default-type initialization are the
	 * result-bearing stages and must return literal true.
	 *
	 * @param mixed $mode Seed mode validated against the existing closed vocabulary.
	 * @return true|WP_Error
	 */
	public static function run_result( $mode = self::SEED_MODE_PRESERVE_EXISTING ) {
		$mode_error = self::validate_seed_mode( $mode );
		if ( true !== $mode_error ) {
			return $mode_error;
		}

		$stages = array(
			array(
				'legacy_schema',
				static function () {
						self::create_tables();
						return true;
				},
				false,
			),
			array(
				'canonical_schema',
				static function () {
						return Free_Library_Database::instance()->create_tables();
				},
				true,
			),
			array(
				'schema_alignment',
				static function () {
						return self::align_schema_definitions();
				},
				true,
			),
			array(
				'secret_option_autoload',
				static function () {
						return self::disable_secret_option_autoload();
				},
				true,
			),
			array(
				'default_types',
				static function () use ( $mode ) {
						return self::seed_default_types( $mode );
				},
				true,
			),
			array(
				'versions_schema',
				static function () {
						self::update_versions_schema();
						return true;
				},
				false,
			),
			array(
				'author_relationship_order_schema',
				static function () {
						self::ensure_author_relationship_order_schema();
						return true;
				},
				false,
			),
			array(
				'local_cover_columns',
				static function () {
						self::ensure_local_cover_columns();
						return true;
				},
				false,
			),
			array(
				'item_relations_metadata_schema',
				static function () {
						return self::ensure_item_relations_metadata_schema();
				},
				true,
			),
			array(
				'content_languages',
				static function () {
						self::seed_content_languages();
						return true;
				},
				false,
			),
			array(
				'localization_record_backfill',
				static function () {
						$result = Free_Library_Localization_Record_Migration::backfill();
						if ( is_wp_error( $result ) ) {
							throw new RuntimeException( 'Localization record backfill failed.' );
						}
						if ( array_sum( $result ) > 0 ) {
							error_log( 'Free Library localization record backfill: ' . wp_json_encode( $result ) );
						}
						return true;
				},
				true,
			),
		);

		foreach ( $stages as $stage ) {
			try {
				$result = call_user_func( $stage[1] );
			} catch ( Throwable $error ) {
				free_library_schema_readiness_memo_reset();
				return self::stage_failure( $stage[0] );
			}

			if ( $stage[2] && true !== $result ) {
				free_library_schema_readiness_memo_reset();
				return self::stage_failure( $stage[0] );
			}
		}

		free_library_schema_readiness_memo_reset();
		return true;
	}

	/**
	 * Build a bounded stage-specific migration error.
	 *
	 * @param string $stage Internal stage identifier.
	 * @return WP_Error
	 */
	private static function stage_failure( $stage ) {
		$stage = preg_replace( '/[^a-z0-9_]+/i', '_', strtolower( (string) $stage ) );
		$stage = trim( (string) $stage, '_' );
		if ( '' === $stage ) {
			$stage = 'unknown';
		}

		return new WP_Error(
			'free_library_migration_' . $stage . '_failed',
			'Free Library migration failed at stage "' . $stage . '".',
			array(
				'status' => 500,
				'stage'  => $stage,
			)
		);
	}

	/**
	 * Add the legacy version and collection columns used by existing installations.
	 *
	 * @return void
	 */
	private static function update_versions_schema() {
		global $wpdb;
		$versions_table = $wpdb->prefix . 'free_library_item_versions';

		$row = $wpdb->get_results( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $versions_table, 'author_id' ) );
		if ( empty( $row ) ) {
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD author_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0 AFTER item_id', $versions_table ) );
			$wpdb->query( $wpdb->prepare( "ALTER TABLE %i ADD date_created DATETIME DEFAULT '0000-00-00 00:00:00' NOT NULL AFTER is_primary", $versions_table ) );
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD INDEX author_id (author_id)', $versions_table ) );
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD INDEX date_created (date_created)', $versions_table ) );
		}

		$collections_table = $wpdb->prefix . 'free_library_collections';
		$col_row           = $wpdb->get_results( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $collections_table, 'bp_group_id' ) );
		if ( empty( $col_row ) ) {
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD bp_group_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0 AFTER id', $collections_table ) );
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD INDEX bp_group_id (bp_group_id)', $collections_table ) );
		}
	}

	/**
	 * Reconcile the index and column definitions the canonical DDL declares but
	 * dbDelta does not verify on an existing table. Every step reads the current
	 * definition first, so a repeated run performs no write.
	 *
	 * @return true|WP_Error
	 */
	private static function align_schema_definitions() {
		global $wpdb;

		$authors_table = $wpdb->prefix . 'free_library_authors';
		$authors_index = self::read_index( $authors_table, 'network_user_id' );
		if ( null === $authors_index ) {
			return self::stage_failure( 'schema_alignment' );
		}
		if ( false === $authors_index ) {
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD INDEX network_user_id (network_user_id)', $authors_table ) );
			if ( ! empty( $wpdb->last_error ) || ! self::read_index( $authors_table, 'network_user_id' ) ) {
				return self::stage_failure( 'schema_alignment' );
			}
		}

		$items_table = $wpdb->prefix . 'free_library_items';
		$items_index = self::read_index( $items_table, 'translation_group_id' );
		if ( null === $items_index ) {
			return self::stage_failure( 'schema_alignment' );
		}
		if ( false === $items_index ) {
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD INDEX translation_group_id (translation_group_id)', $items_table ) );
			if ( ! empty( $wpdb->last_error ) || ! self::read_index( $items_table, 'translation_group_id' ) ) {
				return self::stage_failure( 'schema_alignment' );
			}
		}

		$suggestions_table = $wpdb->prefix . 'free_library_item_localization_suggestions';
		$suggestions_index = self::read_index( $suggestions_table, 'item_language' );
		if ( null === $suggestions_index ) {
			return self::stage_failure( 'schema_alignment' );
		}
		if ( false === $suggestions_index ) {
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD INDEX item_language (item_id, language_code)', $suggestions_table ) );
			if ( ! empty( $wpdb->last_error ) || ! self::read_index( $suggestions_table, 'item_language' ) ) {
				return self::stage_failure( 'schema_alignment' );
			}
		}

		return self::align_item_versions_columns();
	}

	/**
	 * Read one named index. True when it exists, false when the table exists
	 * without it, null when the table is absent or the probe failed.
	 *
	 * @param string $table Internal table name.
	 * @param string $index Internal index name.
	 * @return bool|null
	 * @phpstan-impure
	 */
	private static function read_index( $table, $index ) {
		global $wpdb;
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
			return null;
		}
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW INDEX FROM %i WHERE Key_name = %s', $table, $index ) );
		if ( ! empty( $wpdb->last_error ) ) {
			return null;
		}
		return null !== $found;
	}

	/**
	 * Bring item_versions to the canonical column definitions. The legacy DDL
	 * left item_id without its default and is_encrypted nullable; a NULL
	 * is_encrypted is first folded to the existing false meaning.
	 *
	 * @return true|WP_Error
	 */
	private static function align_item_versions_columns() {
		global $wpdb;

		$table = $wpdb->prefix . 'free_library_item_versions';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
			return true;
		}

		if ( ! self::item_versions_column_is_canonical( $table, 'item_id' ) ) {
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i MODIFY item_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0', $table ) );
			if ( ! empty( $wpdb->last_error ) || ! self::item_versions_column_is_canonical( $table, 'item_id' ) ) {
				return self::stage_failure( 'schema_alignment' );
			}
		}

		if ( ! self::item_versions_column_is_canonical( $table, 'is_encrypted' ) ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET is_encrypted = 0 WHERE is_encrypted IS NULL', $table ) );
			if ( ! empty( $wpdb->last_error ) ) {
				return self::stage_failure( 'schema_alignment' );
			}
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i MODIFY is_encrypted TINYINT(1) NOT NULL DEFAULT 0', $table ) );
			if ( ! empty( $wpdb->last_error ) || ! self::item_versions_column_is_canonical( $table, 'is_encrypted' ) ) {
				return self::stage_failure( 'schema_alignment' );
			}
		}

		return true;
	}

	/**
	 * Whether one item_versions column already matches the canonical definition.
	 *
	 * @param string $table Internal table name.
	 * @param string $column Column name.
	 * @return bool
	 * @phpstan-impure
	 */
	private static function item_versions_column_is_canonical( $table, $column ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $table, $column ) );
		if ( ! empty( $wpdb->last_error ) || ! is_array( $rows ) || ! isset( $rows[0] ) ) {
			return false;
		}
		$row     = (array) $rows[0];
		$type    = strtolower( (string) ( $row['Type'] ?? '' ) );
		$type    = (string) preg_replace( '/\((\d+)\)/', '', $type );
		$null    = strtoupper( (string) ( $row['Null'] ?? '' ) ) === 'YES';
		$default = (string) ( $row['Default'] ?? '' );
		if ( 'item_id' === $column ) {
			return 'bigint unsigned' === $type && ! $null && '0' === $default;
		}
		return 'tinyint' === $type && ! $null && '0' === $default;
	}

	/**
	 * Keep the Google client secrets and refresh tokens out of the autoloaded
	 * option set. Reads only the server-side OAuth flow uses them.
	 *
	 * @return true|WP_Error
	 */
	private static function disable_secret_option_autoload() {
		global $wpdb;
		if ( ! function_exists( 'wp_set_option_autoload' ) ) {
			return self::stage_failure( 'secret_option_autoload' );
		}
		$options_table = $wpdb->options;
		foreach ( self::GOOGLE_SECRET_OPTIONS as $option_name ) {
			// Read the stored row, not get_option(): the option cache can report
			// a value for an option the table no longer holds, and the stored
			// autoload value is exactly what this stage must observe.
			$stored_autoload = $wpdb->get_var( $wpdb->prepare( 'SELECT autoload FROM %i WHERE option_name = %s', $options_table, $option_name ) );
			if ( ! empty( $wpdb->last_error ) ) {
				return self::stage_failure( 'secret_option_autoload' );
			}
			if ( null === $stored_autoload ) {
				continue;
			}
			// Core reports whether its update changed a row, so an option that
			// is already off returns false. The stored value is the contract.
			wp_set_option_autoload( $option_name, false );
			$autoload = $wpdb->get_var( $wpdb->prepare( 'SELECT autoload FROM %i WHERE option_name = %s', $options_table, $option_name ) );
			if ( ! empty( $wpdb->last_error ) || ! in_array( (string) $autoload, array( 'off', 'no', 'auto-off' ), true ) ) {
				return self::stage_failure( 'secret_option_autoload' );
			}
		}
		return true;
	}

	/**
	 * Ensure author relationships retain their stable display-order column and index.
	 *
	 * @return void
	 */
	private static function ensure_author_relationship_order_schema() {
		global $wpdb;
		$table = $wpdb->prefix . 'free_library_item_author_relationships';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
			return;
		}
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $table, 'sort_order' ) ) ) {
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD sort_order INT(11) NOT NULL DEFAULT 0 AFTER display_name', $table ) );
		}
		if ( ! $wpdb->get_var( $wpdb->prepare( "SHOW INDEX FROM %i WHERE Key_name = 'item_sort'", $table ) ) ) {
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD INDEX item_sort (item_id, sort_order, id)', $table ) );
		}
	}

	/**
	 * Add the existing local cover reference columns when they are absent.
	 *
	 * @return void
	 */
	private static function ensure_local_cover_columns() {
		global $wpdb;
		$items_table = $wpdb->prefix . 'free_library_items';

		$thumbnail_path = $wpdb->get_results( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $items_table, 'thumbnail_path' ) );
		if ( empty( $thumbnail_path ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Explicit migration adds the missing cover column; the identifier is prepared and no row cache applies.
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD thumbnail_path TEXT', $items_table ) );
		}

		$og_image_path = $wpdb->get_results( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $items_table, 'og_image_path' ) );
		if ( empty( $og_image_path ) ) {
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD og_image_path TEXT AFTER thumbnail_path', $items_table ) );
		}
	}

	/**
	 * Ensure the additive bibliography metadata column exists. Returns
	 * WP_Error (never silent success) so the installer retries instead of
	 * marking a failed ALTER as complete.
	 *
	 * @return true|WP_Error
	 */
	private static function ensure_item_relations_metadata_schema() {
		global $wpdb;
		$table  = $wpdb->prefix . 'free_library_item_relations';
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error(
				'free_library_migration_item_relations_metadata_failed',
				'Free Library migration failed at stage "item_relations_metadata_schema".',
				array(
					'status' => 500,
					'stage'  => 'item_relations_metadata_schema',
				)
			);
		}
		if ( $exists !== $table ) {
			return new WP_Error(
				'free_library_migration_item_relations_metadata_failed',
				'Free Library migration failed at stage "item_relations_metadata_schema".',
				array(
					'status' => 500,
					'stage'  => 'item_relations_metadata_schema',
				)
			);
		}
		$column = $wpdb->get_results( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $table, 'relation_metadata' ) );
		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error(
				'free_library_migration_item_relations_metadata_failed',
				'Free Library migration failed at stage "item_relations_metadata_schema".',
				array(
					'status' => 500,
					'stage'  => 'item_relations_metadata_schema',
				)
			);
		}
		if ( ! empty( $column ) ) {
			return true;
		}
		$altered = $wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD relation_metadata LONGTEXT AFTER relation_type', $table ) );
		if ( false === $altered || ! empty( $wpdb->last_error ) ) {
			return new WP_Error(
				'free_library_migration_item_relations_metadata_failed',
				'Free Library migration failed at stage "item_relations_metadata_schema".',
				array(
					'status' => 500,
					'stage'  => 'item_relations_metadata_schema',
				)
			);
		}
		$verify = $wpdb->get_results( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $table, 'relation_metadata' ) );
		if ( empty( $verify ) || ! empty( $wpdb->last_error ) ) {
			return new WP_Error(
				'free_library_migration_item_relations_metadata_failed',
				'Free Library migration failed at stage "item_relations_metadata_schema".',
				array(
					'status' => 500,
					'stage'  => 'item_relations_metadata_schema',
				)
			);
		}
		return true;
	}

	/**
	 * Create the legacy plugin tables using their existing dbDelta definitions.
	 *
	 * @return void
	 */
	private static function create_tables() {
		global $wpdb;
		$charset_collate = $wpdb->get_charset_collate();
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		// 1. TERMS Update
		$terms     = $wpdb->prefix . 'free_library_terms';
		$sql_terms = "CREATE TABLE $terms (
            term_id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            taxonomy VARCHAR(32) NOT NULL,
            name VARCHAR(200) NOT NULL,
            slug VARCHAR(200) NOT NULL,
            logical_archetype VARCHAR(50) DEFAULT 'singular',
            type_config LONGTEXT,
            description LONGTEXT,
            parent BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            media_type VARCHAR(20) NOT NULL DEFAULT 'document',
            allowed_formats TEXT,
            allowed_roles TEXT,
            is_subsidiary TINYINT(1) NOT NULL DEFAULT 0,
            show_in_catalogue TINYINT(1) NOT NULL DEFAULT 1,
            PRIMARY KEY  (term_id),
            UNIQUE KEY taxonomy_slug (taxonomy, slug),
            KEY taxonomy (taxonomy)
        ) $charset_collate;";
		dbDelta( $sql_terms );

		// 2. ITEMS Update
		$items     = $wpdb->prefix . 'free_library_items';
		$sql_items = "CREATE TABLE $items (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            parent_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            translation_group_id CHAR(36) DEFAULT NULL,
            language_code VARCHAR(35) DEFAULT 'en',
            content_revision BIGINT(20) UNSIGNED NOT NULL DEFAULT 1,
            title TEXT NOT NULL,
            slug VARCHAR(255) NOT NULL,
            description LONGTEXT,
            date_display VARCHAR(255),
            date_start DATETIME,
            date_end DATETIME,
            youtube_privacy VARCHAR(20) NOT NULL DEFAULT 'unlisted',
            author_id BIGINT(20) UNSIGNED NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            date_created DATETIME DEFAULT '0000-00-00 00:00:00' NOT NULL,
            date_modified DATETIME DEFAULT '0000-00-00 00:00:00' NOT NULL,
            item_author TEXT,
            publisher TEXT,
            container_title TEXT,
            identifier_1 VARCHAR(50),
            identifier_2 VARCHAR(50),
            part_detail_1 VARCHAR(50),
            part_detail_2 VARCHAR(50),
            extent VARCHAR(50),
            is_recommendation TINYINT(1) NOT NULL DEFAULT 0,
            is_unlisted TINYINT(1) NOT NULL DEFAULT 0,
            post_to_activity TINYINT(1) NOT NULL DEFAULT 0,
            tags TEXT,
            thumbnail_path TEXT,
            og_image_path TEXT,
            access_level VARCHAR(30) NOT NULL DEFAULT 'default',
            submission_reason TEXT,
            menu_order INT(11) NOT NULL DEFAULT 0,
            lms_mode TINYINT(1) DEFAULT 0,
            extra_data LONGTEXT,
            visibility VARCHAR(20) DEFAULT 'public',
            sharing_token VARCHAR(64) DEFAULT NULL,
            localization_source_hash CHAR(64) DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY slug (slug),
            UNIQUE KEY sharing_token (sharing_token),
            KEY status (status),
            KEY parent_id (parent_id),
            KEY date_start (date_start),
            KEY is_recommendation (is_recommendation),
            KEY is_unlisted (is_unlisted),
            KEY access_level (access_level)
        ) $charset_collate;";
		dbDelta( $sql_items );

		// 3. VERSIONS Update
		$versions     = $wpdb->prefix . 'free_library_item_versions';
		$sql_versions = "CREATE TABLE $versions (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            item_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            file_type VARCHAR(50) NOT NULL,
            source_type VARCHAR(20),
            source_value TEXT,
            is_encrypted TINYINT(1) NOT NULL DEFAULT 0,
            original_filename TEXT,
            language_code VARCHAR(35),
            variant_label VARCHAR(100),
            version_role VARCHAR(30) DEFAULT 'main',
            is_primary TINYINT(1) DEFAULT 0,
            timeline_group VARCHAR(64) NOT NULL DEFAULT 'original',
            source_version_id BIGINT(20) UNSIGNED DEFAULT NULL,
            source_metadata LONGTEXT,
            readiness_status VARCHAR(20) NOT NULL DEFAULT 'ready',
            playback_compatible TINYINT(1) NOT NULL DEFAULT 0,
            provider_managed TINYINT(1) NOT NULL DEFAULT 0,
            source_hash CHAR(64) DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY item_id (item_id),
            KEY item_role_language (item_id, version_role, language_code),
            KEY item_timeline (item_id, timeline_group),
            KEY source_version_id (source_version_id)
        ) $charset_collate;";
		dbDelta( $sql_versions );

		// 4. SHARED CONTENT LANGUAGE REGISTRY
		// The retained shared name is owned by
		// Free_Library_Database::get_table_name( 'content_languages' ); this
		// legacy builder runs before that resolution is allowed.
		$languages     = $wpdb->prefix . 'iarf_content_languages';
		$sql_languages = "CREATE TABLE $languages (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            language_code VARCHAR(35) NOT NULL,
            english_name VARCHAR(100) NOT NULL,
            native_name VARCHAR(100) NOT NULL,
            text_direction VARCHAR(3) NOT NULL DEFAULT 'ltr',
            enabled TINYINT(1) NOT NULL DEFAULT 1,
            sort_order INT(11) NOT NULL DEFAULT 0,
            is_default TINYINT(1) NOT NULL DEFAULT 0,
            youtube_code VARCHAR(10) NOT NULL DEFAULT '',
            date_created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            date_modified DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY language_code (language_code),
            KEY enabled_sort (enabled, sort_order, language_code)
        ) $charset_collate;";
		dbDelta( $sql_languages );

		// 5. ITEM-LOCALIZED TEXT OVERLAYS
		$localizations     = $wpdb->prefix . 'free_library_item_localizations';
		$sql_localizations = "CREATE TABLE $localizations (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            item_id BIGINT(20) UNSIGNED NOT NULL,
            language_code VARCHAR(35) NOT NULL,
            title TEXT NOT NULL,
            description LONGTEXT,
            workflow_status VARCHAR(20) NOT NULL DEFAULT 'draft',
            source_hash CHAR(64) NOT NULL,
            is_stale TINYINT(1) NOT NULL DEFAULT 0,
            provenance VARCHAR(32) NOT NULL DEFAULT 'manual',
            managed_by VARCHAR(20) NOT NULL DEFAULT 'library',
            external_source_id VARCHAR(191) DEFAULT NULL,
            content_revision BIGINT(20) UNSIGNED NOT NULL DEFAULT 1,
            translator_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            reviewer_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            published_title TEXT,
            published_description LONGTEXT,
            published_source_hash CHAR(64) DEFAULT NULL,
            published_revision BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            published_at DATETIME DEFAULT NULL,
            working_written_as VARCHAR(6) DEFAULT NULL,
            working_unit_hashes TEXT DEFAULT NULL,
            published_mode VARCHAR(6) DEFAULT NULL,
            published_unit_hashes TEXT DEFAULT NULL,
            published_version_id BIGINT(20) UNSIGNED DEFAULT NULL,
            handed_in LONGTEXT DEFAULT NULL,
            returned LONGTEXT DEFAULT NULL,
            date_created DATETIME NOT NULL,
            date_modified DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY item_language (item_id, language_code),
            KEY workflow_status (workflow_status),
            KEY managed_source (managed_by, external_source_id),
            KEY language_state (language_code, published_mode)
        ) $charset_collate;";
		dbDelta( $sql_localizations );

		// 5b. APPEND-ONLY PUBLICATION HISTORY. A publication closes the live
		// row through replaced_at and inserts its successor; nothing rewrites
		// an earlier version.
		$localization_versions     = $wpdb->prefix . 'free_library_item_localization_versions';
		$sql_localization_versions = "CREATE TABLE $localization_versions (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            item_id BIGINT(20) UNSIGNED NOT NULL,
            language_code VARCHAR(35) NOT NULL,
            title TEXT NOT NULL,
            description LONGTEXT,
            unit_hashes TEXT DEFAULT NULL,
            source_hash CHAR(64) NOT NULL,
            mode VARCHAR(10) NOT NULL,
            written_by BIGINT(20) UNSIGNED DEFAULT NULL,
            accepted_by BIGINT(20) UNSIGNED DEFAULT NULL,
            accepted_at DATETIME DEFAULT NULL,
            accepted_via VARCHAR(6) DEFAULT NULL,
            published_by BIGINT(20) UNSIGNED DEFAULT NULL,
            published_at DATETIME NOT NULL,
            replaced_at DATETIME DEFAULT NULL,
            machine_check LONGTEXT DEFAULT NULL,
            worker VARCHAR(80) DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY item (item_id, language_code, id)
        ) $charset_collate;";
		dbDelta( $sql_localization_versions );

		// 5c. READERS' SUGGESTIONS ON A PUBLISHED LOCALIZATION (review
		// contract section 7.6). Kept beside the localization and version
		// tables; the canonical builder in Free_Library_Database carries the
		// same definition.
		$localization_suggestions     = $wpdb->prefix . 'free_library_item_localization_suggestions';
		$sql_localization_suggestions = "CREATE TABLE $localization_suggestions (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            item_id BIGINT(20) UNSIGNED NOT NULL,
            kind VARCHAR(32) NOT NULL,
            language_code VARCHAR(35) NOT NULL,
            passage_key VARCHAR(191) NOT NULL,
            fingerprint CHAR(64) NOT NULL,
            text LONGTEXT NOT NULL,
            text_hash CHAR(64) NOT NULL,
            note TEXT NOT NULL,
            state VARCHAR(10) NOT NULL DEFAULT 'open',
            base_text LONGTEXT DEFAULT NULL,
            suggested_by BIGINT(20) UNSIGNED NOT NULL,
            by_via VARCHAR(6) NOT NULL DEFAULT 'person',
            created_at DATETIME NOT NULL,
            decided_by BIGINT(20) UNSIGNED DEFAULT NULL,
            decided_via VARCHAR(6) DEFAULT NULL,
            decided_at DATETIME DEFAULT NULL,
            decided_note TEXT DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY queue (language_code, state, item_id),
            KEY person_hour (suggested_by, created_at),
            KEY person_passage (suggested_by, item_id, language_code, passage_key, state, text_hash)
        ) $charset_collate;";
		dbDelta( $sql_localization_suggestions );

		// 6. ONLY CAPTIONS CREATED BY THE HOST RECEIVE A BINDING ROW AND MAY BE
		// REPLACED OR REMOVED BY THE SYNCHRONIZER.
		$caption_bindings     = $wpdb->prefix . 'free_library_youtube_caption_bindings';
		$sql_caption_bindings = "CREATE TABLE $caption_bindings (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            item_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            youtube_video_version_id BIGINT(20) UNSIGNED NOT NULL,
            subtitle_version_id BIGINT(20) UNSIGNED NOT NULL,
            youtube_caption_id VARCHAR(255) DEFAULT NULL,
            source_hash CHAR(64) NOT NULL,
            sync_status VARCHAR(20) NOT NULL DEFAULT 'pending',
            attempts INT(10) UNSIGNED NOT NULL DEFAULT 0,
            last_error TEXT,
            last_synced_at DATETIME DEFAULT NULL,
            date_created DATETIME NOT NULL,
            date_modified DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY video_subtitle (youtube_video_version_id, subtitle_version_id),
            KEY sync_status (sync_status),
            KEY item_status (item_id, sync_status),
            KEY subtitle_version_id (subtitle_version_id)
        ) $charset_collate;";
		dbDelta( $sql_caption_bindings );

		// Revision-keyed YouTube caption candidates. The active binding table
		// remains untouched until the matching Library projection is promoted
		// inside the LMS publisher's transaction.
		$caption_sagas     = $wpdb->prefix . 'free_library_youtube_caption_sagas';
		$sql_caption_sagas = "CREATE TABLE $caption_sagas (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            lms_course_id BIGINT(20) UNSIGNED NOT NULL,
            lms_revision_id BIGINT(20) UNSIGNED NOT NULL,
            requirement_key VARCHAR(100) NOT NULL,
            operation_type VARCHAR(20) NOT NULL DEFAULT 'upsert',
            item_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            youtube_video_version_id BIGINT(20) UNSIGNED NOT NULL,
            youtube_video_id VARCHAR(255) NOT NULL,
            subtitle_version_id BIGINT(20) UNSIGNED NOT NULL,
            timeline_group VARCHAR(64) NOT NULL DEFAULT 'original',
            language_code VARCHAR(35) NOT NULL,
            youtube_code VARCHAR(10) NOT NULL,
            source_hash CHAR(64) NOT NULL,
            candidate_name VARCHAR(150) NOT NULL,
            candidate_generation INT(10) UNSIGNED NOT NULL DEFAULT 1,
            candidate_caption_id VARCHAR(255) DEFAULT NULL,
            predecessor_binding_id BIGINT(20) UNSIGNED DEFAULT NULL,
            predecessor_subtitle_version_id BIGINT(20) UNSIGNED DEFAULT NULL,
            predecessor_caption_id VARCHAR(255) DEFAULT NULL,
            saga_status VARCHAR(20) NOT NULL DEFAULT 'pending',
            provider_status VARCHAR(20) NOT NULL DEFAULT '',
            attempts INT(10) UNSIGNED NOT NULL DEFAULT 0,
            last_error TEXT,
            date_created DATETIME NOT NULL,
            date_modified DATETIME NOT NULL,
            date_uploaded DATETIME DEFAULT NULL,
            date_activated DATETIME DEFAULT NULL,
            date_committed DATETIME DEFAULT NULL,
            date_finalized DATETIME DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY course_revision_requirement (lms_course_id, lms_revision_id, requirement_key),
            KEY course_revision_status (lms_course_id, lms_revision_id, saga_status),
            KEY candidate_caption_id (candidate_caption_id(100)),
            KEY predecessor_caption_id (predecessor_caption_id(100))
        ) $charset_collate;";
		dbDelta( $sql_caption_sagas );

		// 7. REVISION-KEYED LMS PROJECTION STAGING. Staging never mutates
		// public items; promotion is a pure local graph apply inside the LMS
		// publisher's existing database transaction.
		$lms_projection_revisions     = $wpdb->prefix . 'free_library_lms_projection_revisions';
		$sql_lms_projection_revisions = "CREATE TABLE $lms_projection_revisions (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            lms_course_id BIGINT(20) UNSIGNED NOT NULL,
            lms_revision_id BIGINT(20) UNSIGNED NOT NULL,
            expected_active_revision_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            root_item_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            projection_state VARCHAR(20) NOT NULL DEFAULT 'staged',
            payload LONGTEXT NOT NULL,
            checksum CHAR(64) NOT NULL,
            result_map LONGTEXT,
            error_code VARCHAR(100) NOT NULL DEFAULT '',
            error_message TEXT,
            date_created DATETIME NOT NULL,
            date_validated DATETIME NOT NULL,
            date_promoted DATETIME DEFAULT NULL,
            date_modified DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY course_revision (lms_course_id, lms_revision_id),
            KEY course_state (lms_course_id, projection_state, lms_revision_id),
            KEY state_modified (projection_state, date_modified)
        ) $charset_collate;";
		dbDelta( $sql_lms_projection_revisions );

		// 8. RELATIONS
		$relations     = $wpdb->prefix . 'free_library_item_relations';
		$sql_relations = "CREATE TABLE $relations (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            parent_item_id BIGINT(20) UNSIGNED NOT NULL,
            child_item_id BIGINT(20) UNSIGNED NOT NULL,
            relation_type VARCHAR(50) NOT NULL DEFAULT 'reference',
            relation_metadata LONGTEXT,
            menu_order INT(11) DEFAULT 0,
            PRIMARY KEY  (id),
            KEY parent (parent_item_id),
            KEY child (child_item_id)
        ) $charset_collate;";
		dbDelta( $sql_relations );

		// 5. READING PROGRESS
		$reading_progress     = $wpdb->prefix . 'free_library_reading_progress';
		$sql_reading_progress = "CREATE TABLE $reading_progress (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT(20) UNSIGNED NOT NULL,
            item_id BIGINT(20) UNSIGNED NOT NULL,
            version_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            format VARCHAR(20) NOT NULL DEFAULT '',
            locator_json LONGTEXT,
            progress_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
            last_read_at DATETIME DEFAULT '0000-00-00 00:00:00' NOT NULL,
            created_at DATETIME DEFAULT '0000-00-00 00:00:00' NOT NULL,
            updated_at DATETIME DEFAULT '0000-00-00 00:00:00' NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY user_item_version (user_id, item_id, version_id),
            KEY user_id (user_id),
            KEY item_id (item_id),
            KEY version_id (version_id),
            KEY last_read_at (last_read_at)
        ) $charset_collate;";
		dbDelta( $sql_reading_progress );

		// 6. READING ANNOTATIONS
		$reading_annotations     = $wpdb->prefix . 'free_library_reading_annotations';
		$sql_reading_annotations = "CREATE TABLE $reading_annotations (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT(20) UNSIGNED NOT NULL,
            item_id BIGINT(20) UNSIGNED NOT NULL,
            version_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            format VARCHAR(20) NOT NULL DEFAULT '',
            annotation_type VARCHAR(20) NOT NULL DEFAULT 'bookmark',
            locator_json LONGTEXT,
            selected_text LONGTEXT,
            note LONGTEXT,
            color VARCHAR(20) DEFAULT '',
            citation_text LONGTEXT,
            tags LONGTEXT,
            visibility VARCHAR(20) NOT NULL DEFAULT 'private',
            sort_key VARCHAR(191) DEFAULT '',
            created_at DATETIME DEFAULT '0000-00-00 00:00:00' NOT NULL,
            updated_at DATETIME DEFAULT '0000-00-00 00:00:00' NOT NULL,
            PRIMARY KEY  (id),
            KEY user_item (user_id, item_id),
            KEY user_version (user_id, version_id),
            KEY annotation_type (annotation_type),
            KEY item_location (item_id, sort_key),
            KEY created_at (created_at)
        ) $charset_collate;";
		dbDelta( $sql_reading_annotations );
	}

	/**
	 * Seed a small interoperable registry without overwriting host-managed
	 * labels or enablement choices on an existing multisite installation.
	 *
	 * @return void
	 */
	public static function seed_content_languages() {
		global $wpdb;
		$table = Free_Library_Database::instance()->get_table_name( 'content_languages' );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
			return;
		}

		$now   = current_time( 'mysql' );
		$seeds = array(
			array( 'en', 'English', 'English', 'ltr', 0, 1, 'en' ),
			array( 'pl', 'Polish', 'Polski', 'ltr', 10, 0, 'pl' ),
			array( 'de', 'German', 'Deutsch', 'ltr', 20, 0, 'de' ),
			array( 'nl', 'Dutch', 'Nederlands', 'ltr', 30, 0, 'nl' ),
			array( 'fr', 'French', 'Français', 'ltr', 40, 0, 'fr' ),
			array( 'es', 'Spanish', 'Español', 'ltr', 50, 0, 'es' ),
			array( 'it', 'Italian', 'Italiano', 'ltr', 60, 0, 'it' ),
			array( 'pt', 'Portuguese', 'Português', 'ltr', 70, 0, 'pt' ),
			array( 'hu', 'Hungarian', 'Magyar', 'ltr', 80, 0, 'hu' ),
			array( 'uk', 'Ukrainian', 'Українська', 'ltr', 90, 0, 'uk' ),
			array( 'ar', 'Arabic', 'العربية', 'rtl', 100, 0, 'ar' ),
		);

		foreach ( $seeds as $seed ) {
			$exists = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE language_code = %s', $table, $seed[0] ) );
			if ( $exists ) {
				continue;
			}
			$wpdb->insert(
				$table,
				array(
					'language_code'  => $seed[0],
					'english_name'   => $seed[1],
					'native_name'    => $seed[2],
					'text_direction' => $seed[3],
					'enabled'        => 1,
					'sort_order'     => $seed[4],
					'is_default'     => $seed[5],
					'youtube_code'   => $seed[6],
					'date_created'   => $now,
					'date_modified'  => $now,
				)
			);
		}
	}

	/**
	 * Seed the existing default type vocabulary under the selected compatibility mode.
	 *
	 * @param mixed $mode Seed mode validated against the existing closed vocabulary.
	 * @return true|WP_Error
	 */
	public static function seed_default_types( $mode = self::SEED_MODE_PRESERVE_EXISTING ) {
		$mode_error = self::validate_seed_mode( $mode );
		if ( true !== $mode_error ) {
			return $mode_error;
		}

		// Preserve mode is intentionally term-read/write inert.  This is the
		// default for the composed migration and protects user-owned rows.
		if ( self::SEED_MODE_PRESERVE_EXISTING === $mode ) {
			return true;
		}

		global $wpdb;
		$t = $wpdb->prefix . 'free_library_terms';

		$doc_formats   = 'pdf,epub,mobi,docx,txt';
		$video_formats = 'mp4,mov,avi,mkv,webm';
		$audio_formats = 'mp3,wav,ogg,m4a';

		$seeds = array();

		// --- 1. Books (Singular) ---
		// Decision: Identifier_1 is ISBN. Identifier_2 is unused (or DOI/LCCN).
		$seeds['book'] = array(
			'name'       => 'Book',
			'archetype'  => 'singular',
			'media_type' => 'document',
			'formats'    => $doc_formats,
			'config'     => array(
				'capabilities'  => array( 'google_books_import' ),
				'marc_leader'   => 'a',
				'fields'        => array(
					'identifier_1' => array(
						'label' => 'ISBN',
						'marc'  => '020$a',
						'type'  => 'text',
					),
					'publisher'    => array(
						'label' => 'Publisher',
						'marc'  => '264$b',
						'type'  => 'text',
					),
					'date_display' => array(
						'label' => 'Publication Date',
						'marc'  => '264$c',
						'type'  => 'date',
					),
					'extent'       => array(
						'label' => 'Pages',
						'marc'  => '300$a',
						'type'  => 'number',
					),
				),
				'custom_fields' => array(
					array(
						'key'   => 'edition',
						'label' => 'Edition',
						'marc'  => '250$a',
						'type'  => 'text',
					),
					array(
						'key'   => 'place_of_publication',
						'label' => 'Place of Publication',
						'marc'  => '264$a',
						'type'  => 'text',
					),
				),
			),
		);

		// --- 2. Articles (Singular) ---
		$seeds['article'] = array(
			'name'       => 'Article',
			'archetype'  => 'singular',
			'media_type' => 'document',
			'formats'    => $doc_formats,
			'config'     => array(
				'capabilities' => array( 'openalex_import' ),
				'marc_leader'  => 'a',
				'fields'       => array(
					'container_title' => array(
						'label' => 'Journal Name',
						'marc'  => '773$t',
						'type'  => 'text',
					),
					'identifier_2'    => array(
						'label' => 'DOI',
						'marc'  => '024$a',
						'type'  => 'text',
					),
					'part_detail_1'   => array(
						'label' => 'Volume',
						'marc'  => '773$v',
						'type'  => 'text',
					),
					'part_detail_2'   => array(
						'label' => 'Issue',
						'marc'  => '773$g',
						'type'  => 'text',
					),
					'extent'          => array(
						'label' => 'Page Range',
						'marc'  => '300$a',
						'type'  => 'text',
					),
					'date_display'    => array(
						'label' => 'Date',
						'type'  => 'date',
					),
				),
			),
		);

		// --- 3. Courses (Container) ---
		// Explicit endpoints are independent of bibliographic publishers.
		$seeds['course'] = array(
			'name'       => 'Course',
			'archetype'  => 'container',
			'media_type' => 'document',
			'formats'    => '',
			'config'     => array(
				'display_style'            => 'accordion',
				'child_label'              => 'Session',
				'label_structure'          => 'Curriculum',
				'label_auxiliary'          => 'Course Materials',
				'allowed_child_types'      => array( 'session', 'lesson' ),
				'supports_sub_units'       => true,
				'sub_unit_label'           => 'Recordings',
				'allowed_grandchild_types' => array( 'occurrence' ),
				'allowed_auxiliary_types'  => array( 'handout', 'reader', 'presentation-slides', 'transcript' ),
				'fields'                   => array(
					'date_display' => array(
						'label' => 'Start Date',
						'type'  => 'date',
					),
					'date_end'     => array(
						'label' => 'End Date',
						'type'  => 'date',
					),
				),
			),
		);

		// --- 4. Sessions (Unit) ---
		$seeds['session'] = array(
			'name'       => 'Session',
			'archetype'  => 'unit',
			'media_type' => 'video',
			'formats'    => $video_formats,
			'config'     => array(
				'unit_mode' => 'inline',
				'fields'    => array(
					'date_display' => array(
						'label'          => 'Session Date',
						'type'           => 'date',
						'show_in_parent' => 'secondary',
					),
				),
			),
		);

		// --- 5. Periodicals (Container) ---
		$seeds['periodical'] = array(
			'name'       => 'Periodical',
			'archetype'  => 'container',
			'media_type' => 'document',
			'formats'    => '',
			'config'     => array(
				'display_style'       => 'grid',
				'child_label'         => 'Issue',
				'label_structure'     => 'Archives',
				'title_template'      => 'Vol. {volume}, No. {issue}',
				'allowed_child_types' => array( 'periodical-issue' ),
				'fields'              => array(
					'identifier_1' => array(
						'label' => 'ISSN',
						'marc'  => '022$a',
						'type'  => 'text',
					),
					'publisher'    => array(
						'label' => 'Publisher',
						'marc'  => '264$b',
						'type'  => 'text',
					),
				),
			),
		);

		// --- 6. Periodical Issues (Unit) ---
		$seeds['periodical-issue'] = array(
			'name'       => 'Periodical Issue',
			'archetype'  => 'unit',
			'media_type' => 'document',
			'formats'    => $doc_formats,
			'config'     => array(
				'unit_mode' => 'standalone',
				'fields'    => array(
					'part_detail_1' => array(
						'label'          => 'Volume',
						'type'           => 'text',
						'show_in_parent' => 'primary',
						'parent_label'   => 'Vol.',
					),
					'part_detail_2' => array(
						'label'          => 'Issue',
						'type'           => 'text',
						'show_in_parent' => 'primary',
						'parent_label'   => 'No.',
					),
					'date_display'  => array(
						'label'          => 'Publication Date',
						'type'           => 'date',
						'show_in_parent' => 'secondary',
						'parent_label'   => '',
					),
				),
			),
		);

		// --- 7. Videos/Events (Singular) ---
		$seeds['video'] = array(
			'name'       => 'Video',
			'archetype'  => 'singular',
			'media_type' => 'video',
			'formats'    => $video_formats,
			'config'     => array(
				'marc_leader' => 'g',
				'fields'      => array(
					'publisher'    => array(
						'label' => 'Production Company',
						'type'  => 'text',
					),
					'date_display' => array(
						'label' => 'Release Date',
						'type'  => 'date',
					),
					'extent'       => array(
						'label' => 'Duration',
						'type'  => 'text',
					),
				),
			),
		);

		$seeds['event-recording'] = array(
			'name'       => 'Event Recording',
			'archetype'  => 'singular',
			'media_type' => 'video',
			'formats'    => $video_formats,
			'config'     => array(
				'marc_leader'   => 'g',
				'fields'        => array(
					'publisher'       => array(
						'label' => 'Organizer/Host',
						'type'  => 'text',
					),
					'date_display'    => array(
						'label' => 'Event Date',
						'type'  => 'date',
					),
					'container_title' => array(
						'label' => 'Conference Name',
						'type'  => 'text',
					),
				),
				'custom_fields' => array(
					array(
						'key'   => 'location',
						'label' => 'Location',
						'type'  => 'text',
					),
				),
			),
		);

		// --- 8. Auxiliary ---
		$seeds['handout']    = array(
			'name'       => 'Handout',
			'archetype'  => 'auxiliary',
			'media_type' => 'document',
			'formats'    => $doc_formats,
			'config'     => array(),
		);
		$seeds['transcript'] = array(
			'name'       => 'Transcript',
			'archetype'  => 'auxiliary',
			'media_type' => 'document',
			'formats'    => $doc_formats,
			'config'     => array(),
		);
		$seeds['occurrence'] = array(
			'name'       => 'Occurrence',
			'archetype'  => 'unit',
			'media_type' => 'video',
			'formats'    => $video_formats,
			'config'     => array(
				'fields' => array(
					'date_display' => array(
						'label'          => 'Date',
						'type'           => 'date',
						'show_in_parent' => 'secondary',
					),
				),
			),
		);

		if ( self::SEED_MODE_INITIALIZE_MISSING === $mode ) {
			return self::seed_default_types_initialize_missing( $t, $seeds );
		}

		// Legacy overwrite is retained only for callers that explicitly opt
		// into the historical update-or-insert behaviour.  In particular,
		// allowed_roles remains absent from this writer and is never replaced.
		foreach ( $seeds as $slug => $data ) {
			$exists      = $wpdb->get_var( $wpdb->prepare( "SELECT term_id FROM %i WHERE taxonomy = 'type' AND slug = %s", $t, $slug ) );
			$update_data = self::rich_seed_managed_values( $data );
			if ( $exists ) {
				$wpdb->update( $t, $update_data, array( 'term_id' => $exists ) );
			} else {
				$update_data['taxonomy'] = 'type';
				$update_data['slug']     = $slug;
				$wpdb->insert( $t, $update_data );
			}
		}

		return true;
	}

	/**
	 * Validate the closed seed-mode vocabulary before any migration stage can
	 * run.  The error intentionally carries no caller-supplied mode value.
	 *
	 * @param mixed $mode Mode value retained as mixed until closed-vocabulary validation.
	 * @return true|WP_Error
	 */
	private static function validate_seed_mode( $mode ) {
		if ( in_array(
			$mode,
			array(
				self::SEED_MODE_PRESERVE_EXISTING,
				self::SEED_MODE_INITIALIZE_MISSING,
				self::SEED_MODE_LEGACY_OVERWRITE,
			),
			true
		) ) {
			return true;
		}

		return new WP_Error(
			'free_library_migration_invalid_seed_mode',
			'Free Library migration received an unsupported seed mode.',
			array(
				'status' => 400,
				'stage'  => 'default_types',
			)
		);
	}

	/**
	 * Return the fields owned by the rich seed.  allowed_roles is deliberately
	 * excluded: it belongs to the historical Database seed and/or operators.
	 *
	 * @param array $data Validated default seed definition.
	 * @phpstan-param SeedDefinition $data
	 * @return ManagedSeedValues Managed fields written by this migration.
	 */
	private static function rich_seed_managed_values( array $data ) {
		return array(
			'name'              => $data['name'],
			'logical_archetype' => $data['archetype'],
			'media_type'        => $data['media_type'],
			'allowed_formats'   => $data['formats'],
			'type_config'       => json_encode( $data['config'] ),
			'is_subsidiary'     => ( 'unit' === $data['archetype'] || 'auxiliary' === $data['archetype'] ) ? 1 : 0,
			'show_in_catalogue' => ( 'singular' === $data['archetype'] || 'container' === $data['archetype'] ) ? 1 : 0,
		);
	}

	/**
	 * Initialize only missing rows or rows that are provably untouched copies
	 * of the old Database::insert_default_terms baseline.  Every row is read
	 * before the first write so a later read uncertainty cannot produce a
	 * partial seed.
	 *
	 * @param string                        $table Terms table name.
	 * @param array<string, SeedDefinition> $seeds Default terms keyed by slug.
	 * @return true|WP_Error
	 */
	private static function seed_default_types_initialize_missing( $table, array $seeds ) {
		global $wpdb;

		$rows = array();
		foreach ( $seeds as $slug => $data ) {
			try {
				$matches = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT term_id, taxonomy, slug, name, logical_archetype, media_type, allowed_formats, type_config, is_subsidiary, show_in_catalogue FROM %i WHERE taxonomy = 'type' AND slug = %s LIMIT 2",
						$table,
						$slug
					),
					ARRAY_A
				);
			} catch ( Throwable $error ) {
				return self::seed_stage_failure();
			}

			if ( ! empty( $wpdb->last_error ) || ! is_array( $matches ) || 1 < count( $matches ) ) {
				return self::seed_stage_failure();
			}
			$rows[ $slug ] = 1 === count( $matches ) ? $matches[0] : null;
		}

		foreach ( $seeds as $slug => $data ) {
			$row     = $rows[ $slug ];
			$managed = self::rich_seed_managed_values( $data );

			if ( null === $row ) {
				$insert_data             = $managed;
				$insert_data['taxonomy'] = 'type';
				$insert_data['slug']     = $slug;
				if ( false === $wpdb->insert( $table, $insert_data ) || ! empty( $wpdb->last_error ) ) {
					return self::seed_stage_failure();
				}
				continue;
			}

			if ( ! is_array( $row ) || ! self::term_row_matches_managed_values( $row, $managed ) ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$baseline = self::database_default_managed_values( $slug );
				if ( null === $baseline || ! self::term_row_matches_managed_values( $row, $baseline ) ) {
					continue;
				}
				if ( ! array_key_exists( 'term_id', $row ) || '' === (string) $row['term_id'] ) {
					continue;
				}
				$where   = array_merge(
					array(
						'term_id'  => $row['term_id'],
						'taxonomy' => 'type',
						'slug'     => $slug,
					),
					$baseline
				);
				$updated = $wpdb->update( $table, $managed, $where );
				if ( false === $updated || ! empty( $wpdb->last_error ) ) {
					return self::seed_stage_failure();
				}
				if ( 0 === $updated ) {
					try {
						$current = $wpdb->get_row(
							$wpdb->prepare(
								'SELECT term_id, taxonomy, slug, name, logical_archetype, media_type, allowed_formats, type_config, is_subsidiary, show_in_catalogue FROM %i WHERE term_id = %d LIMIT 1',
								$table,
								$row['term_id']
							),
							ARRAY_A
						);
					} catch ( Throwable $error ) {
						return self::seed_stage_failure();
					}
					if ( ! empty( $wpdb->last_error ) || ! is_array( $current ) ) {
						return self::seed_stage_failure();
					}
					if ( 'type' !== ( $current['taxonomy'] ?? null ) || ( $current['slug'] ?? null ) !== $slug ) {
						return self::seed_stage_failure();
					}
					if ( self::term_row_matches_managed_values( $current, $managed ) ) {
						continue;
					}
					if ( self::term_row_matches_managed_values( $current, $baseline ) ) {
						return self::seed_stage_failure();
					}
					// A concurrent operator edit won the exact-preimage CAS.
					// Preserve that row and continue initializing other slugs.
				}
			}
		}

		return true;
	}

	/**
	 * Compare only the seven rich managed fields, accepting the string form
	 * returned by MySQL for TINYINT columns but rejecting malformed values.
	 *
	 * @param array<string, mixed> $row Raw database term row.
	 * @param array<string, mixed> $managed Managed seed values to compare.
	 * @return bool Whether every managed field matches.
	 */
	private static function term_row_matches_managed_values( array $row, array $managed ) {
		foreach ( $managed as $field => $expected ) {
			if ( ! array_key_exists( $field, $row ) ) {
				return false;
			}
			$actual = $row[ $field ];
			if ( in_array( $field, array( 'is_subsidiary', 'show_in_catalogue' ), true ) ) {
				if ( is_int( $actual ) ) {
					if ( $actual !== $expected ) {
						return false;
					}
				} elseif ( is_string( $actual ) && in_array( $actual, array( '0', '1' ), true ) ) {
					if ( (int) $actual !== $expected ) {
						return false;
					}
				} else {
					return false;
				}
				continue;
			}
			if ( $actual !== $expected ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Exact managed-field projection of Database::insert_default_terms for
	 * the eleven slugs also represented by the rich seed.  Omitted columns use
	 * the current terms-table defaults: singular, NULL, 0, and 1.
	 *
	 * @param string $slug Default term slug.
	 * @return array<string, string|int|null>|null Managed fields or null for an unknown slug.
	 */
	private static function database_default_managed_values( $slug ) {
		$defaults = array(
			'book'             => array(
				'name'              => 'Book',
				'media_type'        => 'document',
				'allowed_formats'   => 'pdf,epub',
				'is_subsidiary'     => 0,
				'show_in_catalogue' => 1,
			),
			'article'          => array(
				'name'              => 'Article',
				'media_type'        => 'document',
				'allowed_formats'   => 'pdf',
				'is_subsidiary'     => 0,
				'show_in_catalogue' => 1,
			),
			'course'           => array(
				'name'              => 'Course',
				'media_type'        => 'document',
				'allowed_formats'   => '',
				'is_subsidiary'     => 0,
				'show_in_catalogue' => 1,
			),
			'session'          => array(
				'name'              => 'Session',
				'media_type'        => 'document',
				'allowed_formats'   => '',
				'is_subsidiary'     => 1,
				'show_in_catalogue' => 0,
			),
			'periodical'       => array(
				'name'              => 'Periodical',
				'media_type'        => 'document',
				'allowed_formats'   => '',
				'is_subsidiary'     => 0,
				'show_in_catalogue' => 1,
			),
			'periodical-issue' => array(
				'name'              => 'Periodical Issue',
				'media_type'        => 'document',
				'allowed_formats'   => 'pdf',
				'is_subsidiary'     => 0,
				'show_in_catalogue' => 1,
			),
			'video'            => array(
				'name'              => 'Video',
				'media_type'        => 'video',
				'allowed_formats'   => 'mp4,mov,avi,mkv,webm',
				'is_subsidiary'     => 0,
				'show_in_catalogue' => 1,
			),
			'event-recording'  => array(
				'name'              => 'Event recording',
				'media_type'        => 'video',
				'allowed_formats'   => 'mp4,mov,avi,mkv,webm',
				'is_subsidiary'     => 0,
				'show_in_catalogue' => 1,
			),
			'handout'          => array(
				'name'              => 'Handout',
				'media_type'        => 'document',
				'allowed_formats'   => 'pdf',
				'is_subsidiary'     => 1,
				'show_in_catalogue' => 0,
			),
			'transcript'       => array(
				'name'              => 'Transcript',
				'media_type'        => 'document',
				'allowed_formats'   => 'pdf,txt,docx',
				'is_subsidiary'     => 0,
				'show_in_catalogue' => 1,
			),
			'occurrence'       => array(
				'name'              => 'Occurrence',
				'media_type'        => 'document',
				'allowed_formats'   => '',
				'is_subsidiary'     => 1,
				'show_in_catalogue' => 0,
			),
		);
		if ( ! isset( $defaults[ $slug ] ) ) {
			return null;
		}
		return array_merge(
			array(
				'logical_archetype' => 'singular',
				'type_config'       => null,
			),
			$defaults[ $slug ]
		);
	}

	/**
	 * Keep seed failures bounded and free of database/provider details.
	 *
	 * @return WP_Error
	 */
	private static function seed_stage_failure() {
		return new WP_Error(
			'free_library_migration_default_types_failed',
			'Free Library default type seeding could not be completed.',
			array(
				'status' => 500,
				'stage'  => 'default_types',
			)
		);
	}

	/**
	 * Migrates Google Drive covers into local storage and queues app-owned cover derivative jobs.
	 *
	 * The Drive marker is intentionally retained until the local reference,
	 * derivative queue, and provider deletion have all been verified. This
	 * makes a failed run retryable without guessing whether the provider copy
	 * is still needed.
	 *
	 * @param bool $dry_run If true, only reports what would be processed.
	 * @param bool $regenerate If true, existing cover derivatives may be re-queued.
	 * @param bool $delete_source Report a deferred cleanup request after the full pass.
	 * @param bool $offline_confirmed Deprecated compatibility flag; cannot enable deletion.
	 * @return CoverReport Results summary containing compatibility and cleanup keys.
	 * @throws RuntimeException When an image marker or cover migration operation fails.
	 */
	public static function migrate_and_generate_thumbnails( $dry_run = false, $regenerate = false, $delete_source = false, $offline_confirmed = false ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Deprecated offline-confirmation argument preserves caller compatibility without granting deletion authority.
		global $wpdb;
		$report = array(
			'success'                   => 0,
			'skipped'                   => 0,
			'failed'                    => 0,
			'cleanup_pending'           => array(),
			'cleanup_completed'         => array(),
			'cleanup_candidates'        => array(),
			'local_cleanup_pending'     => array(),
			'local_reference_uncertain' => array(),
			'errors'                    => array(),
		);

		try {
			$image_markers = Free_Library_Image_Marker_Schema::present_columns( 'items' );
			if ( is_wp_error( $image_markers ) ) {
				throw new RuntimeException( 'Image marker schema proof failed.' );
			}

			$items_table      = Free_Library_Database::instance()->get_table_name( 'items' );
			$has_drive_marker = in_array( 'thumbnail_gdrive_id', $image_markers, true );
			$select           = 'SELECT id, title, parent_id, item_author, thumbnail_path, og_image_path, extra_data';
			$arguments        = array();
			if ( $has_drive_marker ) {
				$select     .= ', %i';
				$arguments[] = 'thumbnail_gdrive_id';
			}
			$select     .= ' FROM %i WHERE (thumbnail_path IS NOT NULL AND thumbnail_path != \'\') OR (og_image_path IS NOT NULL AND og_image_path != \'\')';
			$arguments[] = $items_table;
			if ( $has_drive_marker ) {
				$select     .= ' OR (%i IS NOT NULL AND %i != \'\')';
				$arguments[] = 'thumbnail_gdrive_id';
				$arguments[] = 'thumbnail_gdrive_id';
			}

			$items_query    = $wpdb->prepare( $select, ...$arguments ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The query is fixed here and uses only typed identifier placeholders.
			$database_state = get_object_vars( $wpdb );
			if ( ! is_string( $items_query ) || '' === $items_query || ! array_key_exists( 'last_error', $database_state ) || ! is_string( $database_state['last_error'] ) || '' !== $database_state['last_error'] ) {
				throw new RuntimeException( 'Cover migration item query preparation failed.' );
			}

			// This checked maintenance scan must read current candidates without caching.
			$items          = $wpdb->get_results( $items_query ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- The query was prepared and diagnostics are checked immediately.
			$database_state = get_object_vars( $wpdb );
			if ( ! array_key_exists( 'last_error', $database_state ) || ! is_string( $database_state['last_error'] ) || '' !== $database_state['last_error'] || ! is_array( $items ) ) {
				throw new RuntimeException( 'Cover migration item query failed.' );
			}
		} catch ( Throwable $error ) {
			self::cover_migration_error( $report, 'items_query_failed', 'Could not read cover migration candidates.' );
			++$report['failed'];
			return $report;
		}

		$gdrive_api = null;

		require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-local-storage.php';
		// Construction creates the local storage roots and guard files. Keep
		// dry-run genuinely read-only by instantiating only on a write path.
		$local_storage   = null;
		$candidate_ids   = array();
		$candidate_items = array();

		foreach ( $items as $item ) {
			$item_id       = (int) ( $item->id ?? 0 );
			$current_path  = (string) ( $item->thumbnail_path ?? '' );
			$raw_gdrive_id = $item->thumbnail_gdrive_id ?? null;
			$gdrive_id     = trim( (string) $raw_gdrive_id );

			// Drive-only covers are copied and committed first. The provider
			// marker remains in the row until the full pass reaches cleanup.
			if ( '' === $current_path && '' !== $gdrive_id ) {
				$candidate_ids[ $gdrive_id ]               = true;
				$candidate_items[ $gdrive_id ][ $item_id ] = true;

				if ( $dry_run ) {
					++$report['success'];
					continue;
				}
				if ( ! $gdrive_api && class_exists( 'Free_Library_Google_Drive_API' ) ) {
					$gdrive_api = Free_Library_Google_Drive_API::instance();
				}
				if ( ! $gdrive_api || ! $gdrive_api->is_authorized() ) {
					self::cover_migration_error( $report, 'gdrive_not_authorized', 'Google Drive is not authorized.' );
					++$report['failed'];
					continue;
				}

				/**
				 * Keep the allocator result mixed while the established guards validate it.
				 *
				 * @var mixed $tmp_path
				 */
				$tmp_path     = function_exists( 'wp_tempnam' ) ? wp_tempnam( 'gdrive_cover_' ) : tempnam( sys_get_temp_dir(), 'gdrive_cover_' );
				$saved        = null;
				$db_outcome   = null;
				$db_attempted = false;
				try {
					if ( ! $tmp_path || ! is_string( $tmp_path ) ) {
						throw new RuntimeException( 'Could not allocate a temporary cover file.' );
					}
					$downloaded = $gdrive_api->download_file_to_path( $gdrive_id, $tmp_path );
					if ( true !== $downloaded || ! self::cover_file_is_valid( $tmp_path ) ) {
						throw new RuntimeException( is_wp_error( $downloaded ) ? $downloaded->get_error_message() : 'Downloaded cover is missing, empty, or unreadable.' );
					}

					$terms_table = $wpdb->prefix . 'free_library_terms';
					$rel_table   = $wpdb->prefix . 'free_library_term_relationships';
					if ( ! is_object( $local_storage ) ) {
						$local_storage = new Free_Library_Local_Storage();
					}
					$type_slug = $wpdb->get_var(
						$wpdb->prepare(
							"SELECT t.slug FROM %i t JOIN %i r ON t.term_id = r.term_id WHERE r.item_id = %d AND t.taxonomy = 'type' LIMIT 1",
							$terms_table,
							$rel_table,
							$item_id
						)
					);
					$folder    = $local_storage->get_item_folder_path( $item_id, $item->title ?? '', $item->item_author ?? '', $type_slug ? $type_slug : '' );
					$saved     = $local_storage->upload_file(
						array(
							'name'     => 'cover.jpg',
							'tmp_name' => $tmp_path,
							'type'     => 'image/jpeg',
						),
						$folder,
						'cover.jpg'
					);
					if ( is_wp_error( $saved ) || ! self::cover_reference_is_valid( $local_storage, $saved ) ) {
						throw new RuntimeException( is_wp_error( $saved ) ? $saved->get_error_message() : 'Saved cover is missing, empty, or unreadable.' );
					}
					$download_hash = self::cover_file_hash( $tmp_path );
					$saved_hash    = self::cover_reference_hash( $local_storage, $saved );
					if ( '' === $download_hash || '' === $saved_hash || $download_hash !== $saved_hash ) {
						throw new RuntimeException( 'Saved cover verification failed.' );
					}

					$fallback = Free_Library_Cover_Derivatives::build_fallback_paths( $saved );
					$updates  = array(
						'thumbnail_path'      => $fallback['thumbnail_path'],
						'og_image_path'       => $fallback['og_image_path'],
						'thumbnail_gdrive_id' => $gdrive_id,
					);
					if ( in_array( 'thumbnail_id', $image_markers, true ) ) {
						$updates['thumbnail_id'] = 0;
					}
					if ( in_array( 'og_thumbnail_id', $image_markers, true ) ) {
						$updates['og_thumbnail_id'] = 0;
					}
					$db_attempted = true;
					$db_outcome   = self::update_cover_row_verified( $wpdb, $items_table, $item_id, $updates, array( 'thumbnail_path' => $item->thumbnail_path ?? null, 'thumbnail_gdrive_id' => $raw_gdrive_id ) );
					if ( empty( $db_outcome['operation_ok'] ) ) {
						throw new RuntimeException( 'Cover database reference could not be committed and verified.' );
					}

					$queued = Free_Library_Cover_Derivatives::queue_item_cover( $item_id, $saved, 'thumbnail_backfill', true );
					if ( is_wp_error( $queued ) ) {
						throw new RuntimeException( $queued->get_error_message() );
					}
					++$report['success'];
				} catch ( Throwable $e ) {
					++$report['failed'];
					self::cover_migration_error( $report, 'cover_migration_failed', $e->getMessage() );
					if ( $saved && ! is_wp_error( $saved ) ) {
						$safe_to_delete = ! $db_attempted || self::cover_saved_copy_is_unreferenced( $saved, $db_outcome );
						if ( $safe_to_delete ) {
							self::cleanup_unreferenced_cover_copy( $local_storage, $saved, $item_id, $report );
						} elseif ( ! is_array( $db_outcome ) || ( empty( $db_outcome['operation_ok'] ) && empty( $db_outcome['durable'] ) ) ) {
							// Do not describe a possibly live reference as an
							// orphan. It requires a fresh reference audit, not
							// an operator blindly deleting the saved file.
							$report['local_reference_uncertain'][] = array(
								'item_id'   => $item_id,
								'reference' => $saved,
							);
						}
					}
				} finally {
					if ( $tmp_path && is_string( $tmp_path ) ) {
						@unlink( $tmp_path );
					}
				}
				continue;
			}

			if ( ! is_object( $local_storage ) ) {
				$local_storage = new Free_Library_Local_Storage( ! $dry_run );
			}
			$source_path = Free_Library_Cover_Derivatives::pick_source_path( $current_path, $item->og_image_path ?? '', $local_storage, $dry_run );
			if ( '' === $source_path ) {
				if ( '' !== $gdrive_id ) {
					$candidate_ids[ $gdrive_id ]               = true;
					$candidate_items[ $gdrive_id ][ $item_id ] = true;
				}
				++$report['failed'];
				self::cover_migration_error( $report, 'cover_source_missing', 'Local cover source is missing or unreadable.' );
				continue;
			}

			if ( '' !== $gdrive_id ) {
				$candidate_ids[ $gdrive_id ]               = true;
				$candidate_items[ $gdrive_id ][ $item_id ] = true;
			}

			if ( ! self::cover_reference_is_valid( $local_storage, $source_path ) ) {
				++$report['failed'];
				self::cover_migration_error( $report, 'cover_source_invalid', 'Local cover source is missing, empty, or unreadable.' );
				continue;
			}

			$needs_refresh = Free_Library_Cover_Derivatives::needs_derivative_refresh( $source_path, $item->thumbnail_path ?? '', $item->og_image_path ?? '', $regenerate, $local_storage, $dry_run );
			if ( ! $needs_refresh ) {
				// A local cover with a Drive marker remains a cleanup candidate;
				// never clear that marker merely because derivatives are current.
				++$report['skipped'];
				continue;
			}
			if ( $dry_run ) {
				++$report['success'];
				continue;
			}

			$fallback   = Free_Library_Cover_Derivatives::build_fallback_paths( $source_path );
			$updates    = array(
				'thumbnail_path' => $fallback['thumbnail_path'],
				'og_image_path'  => $fallback['og_image_path'],
			);
			$db_outcome = self::update_cover_row_verified( $wpdb, $items_table, $item_id, $updates, array( 'thumbnail_path' => $item->thumbnail_path ?? null, 'og_image_path' => $item->og_image_path ?? null ) );
			if ( empty( $db_outcome['operation_ok'] ) ) {
				++$report['failed'];
				self::cover_migration_error( $report, 'cover_reference_update_failed', 'Local cover references could not be committed and verified.' );
				continue;
			}

			$queued = Free_Library_Cover_Derivatives::queue_item_cover( $item_id, $source_path, 'thumbnail_backfill', $regenerate );
			if ( is_wp_error( $queued ) ) {
				++$report['failed'];
				self::cover_migration_error( $report, 'cover_queue_failed', $queued->get_error_message() );
				continue;
			}
			++$report['success'];
		}

		foreach ( array_keys( $candidate_ids ) as $gdrive_id ) {
			$record                         = array(
				'gdrive_id' => $gdrive_id,
				'item_ids'  => array_map( 'intval', array_keys( $candidate_items[ $gdrive_id ] ?? array() ) ),
			);
			$report['cleanup_candidates'][] = $record;

			if ( $dry_run || ! $delete_source ) {
				continue;
			}
			// A caller flag is not shared coordination with every reference writer.
			// Keep originals and their exact markers until that contract exists.
			$report['cleanup_pending'][] = array_merge( $record, array( 'code' => 'reference_write_coordination_required' ) );

		}

		return $report;
	}

	/**
	 * Append a bounded sanitized cover migration error to its report.
	 *
	 * @param CoverReport $report Report updated in place.
	 * @param string      $code Error code sanitized before storing.
	 * @param mixed       $message Error message or provider failure value.
	 * @return void
	 */
	private static function cover_migration_error( &$report, $code, $message ) {
		if ( count( $report['errors'] ) >= 50 ) {
			return;
		}
		$report['errors'][] = array(
			'code'    => sanitize_key( $code ),
			'message' => substr( (string) $message, 0, 240 ),
		);
	}

	/**
	 * Check whether a local path names a readable non-empty file.
	 *
	 * @param mixed $path Candidate path.
	 * @return bool Whether the file is readable and non-empty.
	 */
	private static function cover_file_is_valid( $path ) {
		return is_string( $path ) && is_file( $path ) && is_readable( $path ) && (int) @filesize( $path ) > 0;
	}

	/**
	 * Return the SHA-256 digest for a valid local cover file.
	 *
	 * @param mixed $path Candidate path.
	 * @return string Digest, or an empty string when the file is invalid.
	 */
	private static function cover_file_hash( $path ) {
		if ( ! self::cover_file_is_valid( $path ) ) {
			return '';
		}
		$hash = @hash_file( 'sha256', $path );
		return is_string( $hash ) ? $hash : '';
	}

	/**
	 * Resolve a local-storage reference to its filesystem path.
	 *
	 * @param mixed $local_storage Storage adapter when available.
	 * @param mixed $reference Stored cover reference.
	 * @return string Resolved path, or an empty string for an invalid reference.
	 */
	private static function cover_reference_path( $local_storage, $reference ) {
		if ( ! is_string( $reference ) || '' === trim( $reference ) ) {
			return '';
		}
		if ( is_object( $local_storage ) && method_exists( $local_storage, 'get_path' ) ) {
			$path = $local_storage->get_path( $reference );
			return is_string( $path ) ? $path : '';
		}
		$uploads = wp_upload_dir();
		return trailingslashit( $uploads['basedir'] ) . ltrim( str_replace( '\\', '/', $reference ), '/' );
	}

	/**
	 * Check whether a stored cover reference resolves to a readable file.
	 *
	 * @param mixed $local_storage Storage adapter when available.
	 * @param mixed $reference Stored cover reference.
	 * @return bool Whether the referenced file is valid.
	 */
	private static function cover_reference_is_valid( $local_storage, $reference ) {
		return self::cover_file_is_valid( self::cover_reference_path( $local_storage, $reference ) );
	}

	/**
	 * Return the SHA-256 digest for a valid stored cover reference.
	 *
	 * @param mixed $local_storage Storage adapter when available.
	 * @param mixed $reference Stored cover reference.
	 * @return string Digest, or an empty string when the reference is invalid.
	 */
	private static function cover_reference_hash( $local_storage, $reference ) {
		return self::cover_file_hash( self::cover_reference_path( $local_storage, $reference ) );
	}

	/**
	 * A newly copied cover may be removed only when a readable post-read
	 * proves that the expected reference was not committed. A failed or
	 * stale read is deliberately treated as unknown: another process may
	 * have committed the path after the write returned.
	 *
	 * @param mixed $reference Stored cover reference.
	 * @param mixed $outcome Database write and post-read outcome.
	 * @return bool Whether the saved file is proven unreferenced.
	 */
	private static function cover_saved_copy_is_unreferenced( $reference, $outcome ) {
		if ( ! is_array( $outcome ) || 'mismatch' !== ( $outcome['postread'] ?? '' ) || ! empty( $outcome['conflict'] ) ) {
			return false;
		}
		if ( ! empty( $outcome['operation_ok'] ) || ! empty( $outcome['durable'] ) || ! in_array( $outcome['result'] ?? null, array( false, 0 ), true ) ) {
			return false;
		}
		$row = $outcome['row'] ?? null;
		if ( ! is_object( $row ) ) {
			return false;
		}
		return (string) ( $row->thumbnail_path ?? '' ) !== (string) $reference
			&& (string) ( $row->og_image_path ?? '' ) !== (string) $reference;
	}

	/**
	 * Remove a saved cover only after its database reference is proven absent.
	 *
	 * @param mixed       $local_storage Storage adapter when available.
	 * @param mixed       $reference Stored cover reference.
	 * @param int         $item_id Library item ID.
	 * @param CoverReport $report Report updated in place.
	 * @return void
	 */
	private static function cleanup_unreferenced_cover_copy( $local_storage, $reference, $item_id, &$report ) {
		if ( ! is_object( $local_storage ) || ! method_exists( $local_storage, 'delete_file' ) ) {
			$report['local_cleanup_pending'][] = array(
				'item_id'   => (int) $item_id,
				'reference' => $reference,
			);
			return;
		}
		try {
			$deleted = $local_storage->delete_file( $reference );
		} catch ( Throwable $e ) {
			$deleted = $e;
		}
		if ( true !== $deleted ) {
			$report['local_cleanup_pending'][] = array(
				'item_id'   => (int) $item_id,
				'reference' => $reference,
			);
		}
	}

	/**
	 * Write cover references and verify the exact values through a fresh row read.
	 *
	 * The scanned preimage joins the WHERE clause, so a row changed between the
	 * scan and this write is a conflict rather than a silent overwrite.
	 *
	 * @param wpdb                 $wpdb WordPress database connection.
	 * @param string               $table Items table name.
	 * @param int                  $item_id Library item ID.
	 * @param array<string, mixed> $updates Fields and values to persist.
	 * @param array<string, mixed> $preimage Scanned values that must still hold.
	 * @return array{operation_ok: bool, durable: bool, postread: string, result: mixed, row: mixed, conflict: bool} Operation and read-back outcome.
	 */
	private static function update_cover_row_verified( $wpdb, $table, $item_id, $updates, $preimage = array() ) {
		$outcome = array(
			'operation_ok' => false,
			'durable'      => false,
			'postread'     => 'unavailable',
			'result'       => null,
			'row'          => null,
			'conflict'     => false,
		);
		$guard = array( 'id' => (int) $item_id );
		foreach ( $preimage as $column => $value ) {
			if ( '' !== $column && ( is_scalar( $value ) || null === $value ) ) {
				$guard[ $column ] = $value;
			}
		}
		try {
			$result = $wpdb->update( $table, $updates, $guard );
		} catch ( Throwable $e ) {
			$result = 'exception';
		}
		$outcome['result'] = $result;
		try {
			$fields             = array_values( array_unique( array_merge( array_keys( $updates ), array_keys( $preimage ) ) ) );
			$field_placeholders = implode( ', ', array_fill( 0, count( $fields ), '%i' ) );
			$query              = 'SELECT ' . $field_placeholders . ' FROM %i WHERE id = %d';
			$arguments          = array_merge( $fields, array( $table, (int) $item_id ) );
			$row                = $wpdb->get_row( $wpdb->prepare( $query, ...$arguments ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed %i placeholder fragments are generated per field; field and table identifiers plus item ID are passed to prepare.
		} catch ( Throwable $e ) {
			return $outcome;
		}
		if ( ! $row ) {
			return $outcome;
		}
		$outcome['row'] = $row;
		$matches        = true;
		foreach ( $updates as $field => $expected ) {
			if ( ! self::cover_value_matches( $row->{$field} ?? null, $expected ) ) {
				$matches = false;
				break;
			}
		}
		$preimage_matches = true;
		foreach ( $preimage as $field => $expected ) {
			if ( ! self::cover_value_matches( $row->{$field} ?? null, $expected ) ) {
				$preimage_matches = false;
				break;
			}
		}
		if ( is_int( $result ) && 0 === $result && ! $matches && ! $preimage_matches ) {
			$outcome['conflict'] = true;
			return $outcome;
		}
		$outcome['durable']  = $matches;
		$outcome['postread'] = $matches ? 'exact' : 'mismatch';
		// A zero-row result is a safe no-op only when the complete intended
		// state is present after the read-back. A false result is always an
		// operation failure even when the state happens to be durable.
		$outcome['operation_ok'] = false !== $result && $matches;
		return $outcome;
	}

	/**
	 * Compare one stored value with an expected value, keeping NULL distinct.
	 *
	 * @param mixed $actual Stored value, including NULL.
	 * @param mixed $expected Expected value, including NULL.
	 * @return bool Whether the values match exactly.
	 */
	private static function cover_value_matches( $actual, $expected ): bool {
		if ( null === $expected ) {
			return null === $actual;
		}
		if ( null === $actual || ! is_scalar( $actual ) || ! is_scalar( $expected ) ) {
			return false;
		}
		return (string) $actual === (string) $expected;
	}
}
