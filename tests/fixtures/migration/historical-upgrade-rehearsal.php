<?php
/**
 * Synthetic, anonymized fixture for tests/integration/run-migration-rehearsal.sh.
 *
 * It deliberately models only a small set of legacy 1.6-compatible shapes.
 * It is not a production backup, dump, or claim about any deployed installation.
 */

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	throw new RuntimeException( 'This migration rehearsal fixture must run through WP-CLI in disposable WordPress.' );
}

final class Free_Library_Historical_Upgrade_Rehearsal {
	private const VERSION = '1.6.9';
	private const SENTINEL_OPTION = 'free_library_rehearsal_historical_sentinel';
	private const SENTINEL_VALUE = 'synthetic-historical-sentinel-v1';
	private const TRANSLATION_STATE_OPTION      = 'free_library_rehearsal_translation_state_v1';
	private const TRANSLATION_ALIASES_OPTION    = 'free_library_translation_retirement_aliases_v1';
	private const LEGACY_ENCRYPTION_MIMETYPES = "application/pdf\napplication/vnd.openxmlformats-officedocument.wordprocessingml.document\napplication/msword";
	private const ITEM_SLUG = 'synthetic-legacy-item';
	private const CUSTOM_TYPE_SLUG = 'book';
	private const SOURCE_V2_UNICODE_OBJECT_UUID = '00000000-0000-4000-8000-000000000002';
	private const SOURCE_V6_SENTINEL_UUID = '00000000-0000-4000-8000-000000000006';
	private const SOURCE_V6_SENTINEL_LABEL = 'v6 predecessor sentinel';

	private const HISTORICAL_CIPHER_STATE_OPTION     = 'free_library_rehearsal_historical_cipher_witness_v1';
	private const HISTORICAL_CIPHER_REFERENCE        = 'free-library/rehearsal-legacy-cipher.enc';
	private const HISTORICAL_CIPHER_FILENAME         = 'rehearsal-legacy-cipher.pdf.enc';
	private const HISTORICAL_CIPHER_KEY              = '0123456789abcdef0123456789abcdef';
	private const HISTORICAL_CIPHER_PLAINTEXT        = "%PDF-1.4\nSynthetic historical cipher fixture\n%%EOF\n";
	private const HISTORICAL_CIPHER_ADDITIVE_COLUMNS = array( 'timeline_group', 'source_version_id', 'source_metadata', 'readiness_status', 'playback_compatible', 'provider_managed', 'source_hash' );

	public static function run( array $arguments ): void {
		$phase = getenv( 'FL_REHEARSAL_PHASE' ) ?: ( $arguments[0] ?? '' );
		if ( 'setup' === $phase ) {
			self::setup();
			return;
		}
		if ( 'assert-pre-upgrade' === $phase || 'assert-restored' === $phase ) {
			self::assert_pre_upgrade_state( $phase );
			return;
		}
		if ( 'assert-source-schema-absent' === $phase ) {
			self::assert_source_boundary_absent( $phase );
			return;
		}
		if ( 'seed-source-schema-v1' === $phase ) {
			self::seed_source_boundary( 1 );
			return;
		}
		if ( 'assert-source-schema-v1' === $phase ) {
			self::assert_source_boundary_schema( 1 );
			return;
		}
		if ( 'seed-source-schema-v2' === $phase ) {
			self::seed_source_boundary( 2 );
			return;
		}
		if ( 'assert-source-schema-v2' === $phase ) {
			self::assert_source_boundary_schema( 2 );
			self::assert_source_boundary_v2_unicode_sentinel();
			return;
		}
		if ( 'assert-source-schema-v2-unicode-preserved' === $phase ) {
			self::assert_source_boundary_v2_unicode_sentinel();
			return;
		}
		if ( 'seed-source-schema-v3-partial' === $phase ) {
			self::seed_source_boundary_v3_partial();
			return;
		}
		if ( 'assert-source-schema-v3-partial' === $phase ) {
			self::assert_source_boundary_partial( 3 );
			return;
		}
		if ( 'seed-source-schema-v3-populated' === $phase ) {
			self::seed_source_boundary_v3_populated();
			return;
		}
		if ( 'assert-source-schema-v4-populated' === $phase ) {
			self::assert_source_boundary_v4_populated();
			return;
		}
		if ( 'seed-source-schema-v4-ready-populated' === $phase ) {
			self::seed_source_boundary_v4_ready_populated();
			return;
		}
		if ( 'assert-source-schema-v4-ready-populated' === $phase ) {
			self::assert_source_boundary_v4_ready_populated();
			return;
		}
		if ( 'seed-source-schema-v4-backfill-pending' === $phase ) {
			self::seed_source_boundary_v4_interruption( 'backfill_pending' );
			return;
		}
		if ( 'seed-source-schema-v4-index-pending' === $phase ) {
			self::seed_source_boundary_v4_interruption( 'index_pending' );
			return;
		}
		if ( 'seed-source-schema-v5-spool-prefix' === $phase ) {
			self::seed_source_boundary_v5_spool_prefix();
			return;
		}
		if ( 'assert-source-schema-v5-spool-prefix' === $phase ) {
			self::assert_source_boundary_v5_spool_prefix();
			return;
		}
		if ( 'seed-source-schema-v6-populated' === $phase ) {
			self::seed_source_boundary_v6_populated();
			return;
		}
		if ( 'assert-source-schema-v6-populated' === $phase ) {
			self::assert_source_boundary_v6_populated();
			return;
		}
		if ( 'seed-source-schema-v7-header-prefix' === $phase ) {
			self::seed_source_boundary_v7_prefix( 'header' );
			return;
		}
		if ( 'assert-source-schema-v7-header-prefix' === $phase ) {
			self::assert_source_boundary_v7_prefix( 'header' );
			return;
		}
		if ( 'seed-source-schema-v7-both-prefix' === $phase ) {
			self::seed_source_boundary_v7_prefix( 'both' );
			return;
		}
		if ( 'assert-source-schema-v7-both-prefix' === $phase ) {
			self::assert_source_boundary_v7_prefix( 'both' );
			return;
		}
		if ( 'seed-source-schema-v7-entry-only' === $phase ) {
			self::seed_source_boundary_v7_prefix( 'entry_only' );
			return;
		}
		if ( 'assert-source-schema-v7-entry-only' === $phase ) {
			self::assert_source_boundary_v7_prefix( 'entry_only' );
			return;
		}
		if ( 'seed-source-schema-v7-nonempty-header' === $phase ) {
			self::seed_source_boundary_v7_prefix( 'nonempty_header' );
			return;
		}
		if ( 'assert-source-schema-v7-nonempty-header' === $phase ) {
			self::assert_source_boundary_v7_prefix( 'nonempty_header' );
			return;
		}
		if ( 'seed-source-schema-v7-altered-header' === $phase ) {
			self::seed_source_boundary_v7_prefix( 'altered_header' );
			return;
		}
		if ( 'assert-source-schema-v7-altered-header' === $phase ) {
			self::assert_source_boundary_v7_prefix( 'altered_header' );
			return;
		}
		if ( 'seed-source-schema-v7-altered-index' === $phase ) {
			self::seed_source_boundary_v7_prefix( 'altered_index' );
			return;
		}
		if ( 'assert-source-schema-v7-altered-index' === $phase ) {
			self::assert_source_boundary_v7_prefix( 'altered_index' );
			return;
		}
		if ( 'seed-source-schema-v7-physical-name-collision' === $phase ) {
			self::seed_source_boundary_v7_prefix( 'physical_name_collision' );
			return;
		}
		if ( 'assert-source-schema-v7-physical-name-collision' === $phase ) {
			self::assert_source_boundary_v7_prefix( 'physical_name_collision' );
			return;
		}
		if ( 'seed-source-schema-v7-ready-missing-entry' === $phase ) {
			self::seed_source_boundary_v7_prefix( 'ready_missing_entry' );
			return;
		}
		if ( 'assert-source-schema-v7-ready-missing-entry' === $phase ) {
			self::assert_source_boundary_v7_prefix( 'ready_missing_entry' );
			return;
		}
		if ( 'seed-source-schema-v7-ready-populated' === $phase ) {
			self::seed_source_boundary_v7_ready_populated();
			return;
		}
		if ( 'assert-source-schema-v7-ready-populated' === $phase ) {
			self::assert_source_boundary_v7_ready_populated();
			return;
		}
		if ( 'assert-source-schema-v8-ready-populated' === $phase ) {
			self::assert_source_boundary_v8_ready_populated();
			return;
		}
		if ( 'seed-source-schema-v7-premature-v8' === $phase ) {
			self::seed_source_boundary_v7_premature_v8();
			return;
		}
		if ( 'assert-source-schema-v7-premature-v8' === $phase ) {
			self::assert_source_boundary_v7_premature_v8();
			return;
		}
		if ( 'seed-source-schema-v8-initializing-absent' === $phase ) {
			self::seed_source_boundary_v8_initializing_absent();
			return;
		}
		if ( 'assert-source-schema-v8-initializing-absent' === $phase ) {
			self::assert_source_boundary_v8_initializing_absent();
			return;
		}
		if ( 'seed-source-schema-v8-initializing-empty' === $phase ) {
			self::seed_source_boundary_v8_initializing_empty();
			return;
		}
		if ( 'assert-source-schema-v8-initializing-empty' === $phase ) {
			self::assert_source_boundary_v8_initializing_empty();
			return;
		}
		if ( 'seed-source-schema-v8-nonempty' === $phase ) {
			self::seed_source_boundary_v8_invalid( 'nonempty' );
			return;
		}
		if ( 'assert-source-schema-v8-nonempty' === $phase ) {
			self::assert_source_boundary_v8_invalid( 'nonempty' );
			return;
		}
		if ( 'seed-source-schema-v8-altered' === $phase ) {
			self::seed_source_boundary_v8_invalid( 'altered' );
			return;
		}
		if ( 'assert-source-schema-v8-altered' === $phase ) {
			self::assert_source_boundary_v8_invalid( 'altered' );
			return;
		}
		if ( 'assert-source-schema-v8-ready' === $phase ) {
			self::assert_source_boundary_schema( 8 );
			return;
		}
		if ( 'seed-source-schema-v8-ready-populated' === $phase ) {
			self::seed_source_boundary_v8_ready_populated();
			return;
		}
		if ( 'assert-source-schema-v8-application-populated' === $phase ) {
			self::assert_source_boundary_v8_application_populated();
			return;
		}
		if ( 'seed-source-schema-v9-initializing-absent' === $phase ) {
			self::seed_source_boundary_v9_initializing( 'absent' );
			return;
		}
		if ( 'assert-source-schema-v9-initializing-absent' === $phase ) {
			self::assert_source_boundary_v9_initializing( 'absent' );
			return;
		}
		if ( 'seed-source-schema-v9-initializing-empty' === $phase ) {
			self::seed_source_boundary_v9_initializing( 'empty' );
			return;
		}
		if ( 'assert-source-schema-v9-initializing-empty' === $phase ) {
			self::assert_source_boundary_v9_initializing( 'empty' );
			return;
		}
		if ( 'seed-source-schema-v9-initializing-nonempty' === $phase ) {
			self::seed_source_boundary_v9_invalid( 'nonempty' );
			return;
		}
		if ( 'assert-source-schema-v9-initializing-nonempty' === $phase ) {
			self::assert_source_boundary_v9_invalid( 'nonempty' );
			return;
		}
		if ( 'seed-source-schema-v9-initializing-altered' === $phase ) {
			self::seed_source_boundary_v9_invalid( 'altered' );
			return;
		}
		if ( 'assert-source-schema-v9-initializing-altered' === $phase ) {
			self::assert_source_boundary_v9_invalid( 'altered' );
			return;
		}
		if ( 'seed-source-schema-v8-premature-v9' === $phase ) {
			self::seed_source_boundary_v8_premature_v9();
			return;
		}
		if ( 'assert-source-schema-v8-premature-v9' === $phase ) {
			self::assert_source_boundary_v8_premature_v9();
			return;
		}
		if ( 'assert-source-schema-v9-ready' === $phase ) {
			self::assert_source_boundary_schema( 13 );
			return;
		}
		if ( 'assert-source-schema-v9-ready-populated' === $phase ) {
			self::assert_source_boundary_v9_ready_populated();
			return;
		}
		if ( 'assert-source-schema-v9-ready-from-v7' === $phase ) {
			self::assert_source_boundary_v9_ready_from_v7();
			return;
		}
		if ( 'seed-source-schema-v9-ready-populated-retention' === $phase ) {
			self::seed_source_boundary_v9_ready_populated_retention();
			return;
		}
		if ( 'assert-source-schema-v10-ready-populated-retention' === $phase ) {
			self::assert_source_boundary_v10_ready_populated_retention();
			return;
		}
		if ( preg_match( '/^seed-source-schema-v10-initializing-(cases|evidence|reviews)$/', $phase, $matches ) ) {
			self::seed_source_boundary_v10_initializing( $matches[1] );
			return;
		}
		if ( preg_match( '/^assert-source-schema-v10-initializing-(cases|evidence|reviews)$/', $phase, $matches ) ) {
			self::assert_source_boundary_v10_initializing( $matches[1] );
			return;
		}
		if ( preg_match( '/^seed-source-schema-v10-(nonempty-cases|altered-evidence|later-only|premature)$/', $phase, $matches ) ) {
			self::seed_source_boundary_v10_invalid( $matches[1] );
			return;
		}
		if ( preg_match( '/^assert-source-schema-v10-(nonempty-cases|altered-evidence|later-only|premature)$/', $phase, $matches ) ) {
			self::assert_source_boundary_v10_invalid( $matches[1] );
			return;
		}
		if ( 'assert-post-apply' === $phase ) {
			self::assert_post_apply_state();
			return;
		}
		if ( 'assert-translation-import' === $phase ) {
			self::assert_translation_import();
			return;
		}
		if ( 'contract-translations' === $phase ) {
			self::contract_translations();
			return;
		}
		if ( 'assert-translation-retired' === $phase ) {
			self::assert_translation_retired();
			return;
		}

		throw new InvalidArgumentException( 'Expected a recognized migration rehearsal phase.' );
	}

	private static function setup(): void {
		global $wpdb;
		self::require( defined( 'DB_NAME' ) && 1 === preg_match( '/\Afl_rehearsal_[a-f0-9]{8}\z/D', DB_NAME ) && defined( 'DB_HOST' ) && in_array( DB_HOST, array( 'db', 'db:3306' ), true ), 'Historical setup requires the exact disposable database configuration.' );
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prove the actual disposable database before fixture DDL or deletion.
		self::require( DB_NAME === $wpdb->get_var( 'SELECT DATABASE()' ) && '' === $wpdb->last_error, 'Historical setup selected database mismatch.' );
		$tables = self::tables();
		$legacy_translation_table = self::legacy_translation_table();
		self::require( ! self::table_exists( $legacy_translation_table ), 'Fresh activation unexpectedly created the historical translation table.' );

		self::require_table( $tables['items'] );
		self::require_table( $tables['versions'] );
		self::require_table( $tables['collections'] );
		self::require_table( $tables['collection_relationships'] );
		self::require_table( $tables['shared_access'] );
		self::require_table( $tables['reading_progress'] );
		self::require_table( $tables['reading_annotations'] );
		self::require_table( $tables['terms'] );

		// Recreate only these two witnesses inside the guarded disposable fixture.
		// Current schema builders preserve existing values without creating columns.
		$historical_columns = array(
			'book_language' => 'ALTER TABLE %i ADD COLUMN book_language TEXT',
			'youtube_id'    => 'ALTER TABLE %i ADD COLUMN youtube_id VARCHAR(255)',
		);
		foreach ( $historical_columns as $column => $column_ddl ) {
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uncached historical fixture proof; exact disposable database checked above.
			$columns = $wpdb->get_results( $wpdb->prepare( 'SHOW COLUMNS FROM %i WHERE Field = %s', $tables['items'], $column ), ARRAY_A );
			self::require( '' === $wpdb->last_error && is_array( $columns ) && count( $columns ) <= 1, 'Historical scalar-column inspection failed.' );
			if ( array() === $columns ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Closed two-entry DDL map, guarded disposable historical witnesses only.
				self::require( false !== $wpdb->query( $wpdb->prepare( $column_ddl, $tables['items'] ) ) && '' === $wpdb->last_error, 'Could not establish the historical scalar-column witness.' );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read back the exact historical witness before seeding rows.
				$columns = $wpdb->get_results( $wpdb->prepare( 'SHOW COLUMNS FROM %i WHERE Field = %s', $tables['items'], $column ), ARRAY_A );
			}
			self::require( '' === $wpdb->last_error && is_array( $columns ) && 1 === count( $columns ) && ( $columns[0]['Field'] ?? null ) === $column, 'Historical scalar-column witness could not be verified.' );
		}

		$wpdb->query( "DELETE FROM {$tables['versions']}" );
		$wpdb->query( "DELETE FROM {$tables['items']}" );
		$wpdb->query( "DELETE FROM {$tables['shared_access']}" );
		$wpdb->query( "DELETE FROM {$tables['reading_annotations']}" );

		$custom_type_updated = $wpdb->update(
			$tables['terms'],
			array(
				'name'               => 'Customized research book',
				'logical_archetype'  => 'container',
				'media_type'         => 'document',
				'allowed_formats'    => 'pdf,custom',
				'allowed_roles'      => 'CustomRole',
				'type_config'        => '{"customized":true}',
				'is_subsidiary'      => 1,
				'show_in_catalogue'  => 0,
			),
			array( 'taxonomy' => 'type', 'slug' => self::CUSTOM_TYPE_SLUG ),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d' ),
			array( '%s', '%s' )
		);
		self::require( 1 === $custom_type_updated, 'Could not establish the customized type-row sentinel.' );

		$inserted = $wpdb->insert(
			$tables['items'],
			array(
				'title'        => 'Synthetic legacy catalogue item',
				'slug'         => self::ITEM_SLUG,
				'book_language' => 'English',
				'youtube_id'   => 'synthetic-youtube-001',
				'author_id'    => 0,
				'status'       => 'publish',
				'date_created' => '2020-01-01 00:00:00',
				'date_modified'=> '2020-01-01 00:00:00',
			),
			array( '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
		);
		self::require( false !== $inserted, 'Could not create the synthetic legacy item.' );
		$item_id = (int) $wpdb->insert_id;
		self::create_legacy_translation_table();
		$translation_rows = self::seed_legacy_translation_rows( $item_id );
		update_option( self::TRANSLATION_STATE_OPTION, $translation_rows, false );

		$inserted = $wpdb->insert(
			$tables['versions'],
			array(
				'item_id'           => $item_id,
				'author_id'         => 0,
				'file_type'         => 'video',
				'source_type'       => 'youtube',
				'source_value'      => 'synthetic-youtube-001',
				'original_filename' => 'synthetic-video.mp4',
				'language_code'     => 'EN',
				'version_role'      => 'main',
				'is_primary'        => 1,
				'date_created'      => '2020-01-01 00:00:00',
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s' )
		);
		self::require( false !== $inserted, 'Could not create the synthetic legacy media version.' );
		$version_id = (int) $wpdb->insert_id;
		self::seed_historical_cipher_witness( $item_id );

		self::drop_index_if_present( $tables['reading_annotations'], 'item_location' );
		self::drop_column_if_present( $tables['reading_annotations'], 'sort_key' );
		self::drop_column_if_present( $tables['reading_annotations'], 'tags' );
		$inserted = $wpdb->insert(
			$tables['reading_annotations'],
			array(
				'user_id'         => 7,
				'item_id'         => $item_id,
				'version_id'      => $version_id,
				'format'          => 'pdf',
				'annotation_type' => 'bookmark',
				'locator_json'    => '{"page":7}',
				'visibility'      => 'private',
				'created_at'      => '2020-01-01 00:00:00',
				'updated_at'      => '2020-01-01 00:00:00',
			),
			array( '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		self::require( false !== $inserted, 'Could not create the synthetic legacy reading annotation.' );

		self::drop_index_if_present( $tables['shared_access'], 'entity_user' );
		foreach ( array( '2020-01-01 00:00:00', '2020-01-02 00:00:00' ) as $date_shared ) {
			$inserted = $wpdb->insert(
				$tables['shared_access'],
				array( 'entity_type' => 'item', 'entity_id' => $item_id, 'user_id' => 99, 'date_shared' => $date_shared ),
				array( '%s', '%d', '%d', '%s' )
			);
			self::require( false !== $inserted, 'Could not create a synthetic duplicate shared grant.' );
		}

		foreach ( array( 'item_localizations', 'youtube_caption_bindings', 'youtube_caption_sagas', 'content_languages' ) as $table ) {
			self::drop_table_if_exists( $tables[ $table ] );
		}
		self::drop_index_if_present( $tables['versions'], 'item_timeline' );
		self::drop_index_if_present( $tables['versions'], 'source_version_id' );
		foreach ( array( 'timeline_group', 'source_version_id', 'source_metadata', 'readiness_status', 'playback_compatible', 'provider_managed', 'source_hash' ) as $column ) {
			self::drop_column_if_present( $tables['versions'], $column );
		}

		update_option( 'free_library_version', self::VERSION );
		update_option( 'free_library_localization_migration_pending', 'yes' );
		update_option( self::SENTINEL_OPTION, self::SENTINEL_VALUE );
		// upgrade_to_1_0_1() rewrites this exact historical default. Retaining it
		// proves the old thresholded routine did not run behind the pre-1.7 gate.
		update_option( 'free_library_encryption_mimetypes', self::LEGACY_ENCRYPTION_MIMETYPES );
		self::assert_pre_upgrade_state( 'setup' );
		WP_CLI::success( 'Synthetic historical migration fixture prepared.' );
	}

	private static function assert_pre_upgrade_state( string $phase ): void {
		global $wpdb;
		$tables = self::tables();
		self::require( self::VERSION === get_option( 'free_library_version' ), "{$phase}: stored Free Library version moved before explicit apply." );
		self::require( 'yes' === get_option( 'free_library_localization_migration_pending' ), "{$phase}: migration pending flag changed before explicit verify." );
		self::require( self::SENTINEL_VALUE === get_option( self::SENTINEL_OPTION ), "{$phase}: historical sentinel changed." );
		self::require( self::LEGACY_ENCRYPTION_MIMETYPES === get_option( 'free_library_encryption_mimetypes' ), "{$phase}: unreachable upgrade_to_1_0_1 changed the historical encryption MIME default." );
		self::require( ! self::table_exists( $tables['item_localizations'] ), "{$phase}: item localizations table was restored before explicit apply." );
		self::require( ! self::table_exists( $tables['youtube_caption_bindings'] ), "{$phase}: caption bindings table was restored before explicit apply." );
		self::require( ! self::table_exists( $tables['youtube_caption_sagas'] ), "{$phase}: caption saga table was restored before explicit apply." );
		self::require( ! self::table_exists( $tables['content_languages'] ), "{$phase}: language registry was restored before explicit apply." );
		self::require( ! self::column_exists( $tables['versions'], 'readiness_status' ), "{$phase}: additive version columns were restored before explicit apply." );
		self::require( ! self::column_exists( $tables['versions'], 'timeline_group' ), "{$phase}: additive timeline column was restored before explicit apply." );
		self::require( ! self::index_exists( $tables['versions'], 'item_timeline' ), "{$phase}: additive timeline index was restored before explicit apply." );
		self::require( ! self::index_exists( $tables['versions'], 'source_version_id' ), "{$phase}: additive source-version index was restored before explicit apply." );
		self::require( ! self::index_exists( $tables['shared_access'], 'entity_user' ), "{$phase}: shared-access unique index returned before explicit apply." );
		self::require( ! self::column_exists( $tables['reading_annotations'], 'tags' ), "{$phase}: annotation tags returned before explicit apply." );
		self::require( ! self::column_exists( $tables['reading_annotations'], 'sort_key' ), "{$phase}: annotation sort key returned before explicit apply." );
		self::require( ! self::index_exists( $tables['reading_annotations'], 'item_location' ), "{$phase}: annotation location index returned before explicit apply." );
		self::require( '{"page":7}' === $wpdb->get_var( "SELECT locator_json FROM {$tables['reading_annotations']} WHERE user_id=7" ), "{$phase}: synthetic annotation locator changed before explicit apply." );
		self::require( 2 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['shared_access']} WHERE entity_type='item' AND user_id=99" ), "{$phase}: synthetic duplicate grant shape changed before explicit apply." );
		self::assert_legacy_translation_preimage( $phase );
		$translation = self::translation_state_rows()[0];
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact uncached synthetic preimage proof in a disposable database fixture.
		$pre_upgrade_translation_count = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE item_id = %d AND version_role = %s AND language_code = %s',
				$tables['versions'],
				$translation['item_id'],
				'translated_document',
				'de'
			)
		);
		self::require(
			0 === (int) $pre_upgrade_translation_count,
			"{$phase}: canonical translated-document version existed before explicit localization apply."
		);
		self::assert_historical_cipher_witness( $phase, false );
		self::assert_custom_type_unchanged( $phase );
		self::assert_historical_item_unchanged( $phase );
		self::assert_source_boundary_absent( $phase );
	}

	private static function assert_post_apply_state(): void {
		global $wpdb;
		$tables = self::tables();
		self::require( FREE_LIBRARY_VERSION === get_option( 'free_library_version' ), 'verify did not advance the stored Free Library version.' );
		self::require( 'no' === get_option( 'free_library_localization_migration_pending' ), 'verify did not clear the migration pending flag.' );
		foreach ( array( 'item_localizations', 'youtube_caption_bindings', 'youtube_caption_sagas', 'content_languages' ) as $table ) {
			self::require( self::table_exists( $tables[ $table ] ), "apply did not restore {$table}." );
		}
		foreach ( array( 'items', 'versions', 'collections', 'collection_relationships', 'shared_access', 'item_localizations', 'youtube_caption_bindings', 'youtube_caption_sagas', 'content_languages', 'reading_progress', 'reading_annotations' ) as $table ) {
			self::require( 'innodb' === strtolower( self::table_engine( $tables[ $table ] ) ), "migration table {$table} is not using the required transactional InnoDB engine." );
		}
		foreach ( array( 'timeline_group', 'source_version_id', 'source_metadata', 'readiness_status', 'playback_compatible', 'provider_managed', 'source_hash' ) as $column ) {
			self::require( self::column_exists( $tables['versions'], $column ), "apply did not restore version column {$column}." );
		}
		self::require( self::index_matches( $tables['shared_access'], 'entity_user', array( 'entity_type', 'entity_id', 'user_id' ), true ), 'apply did not restore the exact shared-access unique index.' );
		self::require( self::index_matches( $tables['versions'], 'item_timeline', array( 'item_id', 'timeline_group' ), false ), 'apply did not restore the exact item timeline index.' );
		self::require( self::index_matches( $tables['versions'], 'source_version_id', array( 'source_version_id' ), false ), 'apply did not restore the exact source-version index.' );
		self::require( self::column_exists( $tables['reading_annotations'], 'tags' ), 'reading workspace apply did not restore annotation tags.' );
		self::require( self::column_exists( $tables['reading_annotations'], 'sort_key' ), 'reading workspace apply did not restore annotation sort keys.' );
		self::require( self::index_matches( $tables['reading_annotations'], 'item_location', array( 'item_id', 'sort_key' ), false ), 'reading workspace apply did not restore the exact item-location index.' );
		self::require( 'pdf:00000007' === $wpdb->get_var( "SELECT sort_key FROM {$tables['reading_annotations']} WHERE user_id=7" ), 'reading workspace apply did not backfill the synthetic annotation sort key.' );
		self::require( 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['shared_access']} WHERE entity_type='item' AND user_id=99" ), 'apply did not deterministically reconcile duplicate shared grants.' );
		self::require( '2020-01-02 00:00:00' === $wpdb->get_var( "SELECT date_shared FROM {$tables['shared_access']} WHERE entity_type='item' AND user_id=99" ), 'apply did not retain the most recent duplicate shared grant.' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact uncached main-role language proof in a disposable database fixture.
		$main_language = $wpdb->get_var( $wpdb->prepare( 'SELECT language_code FROM %i WHERE item_id = (SELECT id FROM %i WHERE slug = %s) AND version_role = %s', $tables['versions'], $tables['items'], self::ITEM_SLUG, 'main' ) );
		self::require( 'en' === $main_language, 'apply did not normalize the synthetic legacy main-version language.' );
		self::require( self::SENTINEL_VALUE === get_option( self::SENTINEL_OPTION ), 'apply changed the historical sentinel.' );
		self::require( self::LEGACY_ENCRYPTION_MIMETYPES === get_option( 'free_library_encryption_mimetypes' ), 'apply invoked unreachable historical encryption MIME migration.' );
		self::assert_historical_cipher_witness( 'post-apply', true );
		self::assert_custom_type_unchanged( 'post-apply' );
		self::assert_historical_item_unchanged( 'post-apply' );
		$source_boundary_tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $source_boundary_tables ), 'post-apply: source-boundary table names are unavailable.' );
		$scan_rows = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$source_boundary_tables['source_scan_sessions']}" );
		self::assert_source_boundary_schema( 13, $scan_rows );
		self::assert_source_schema_long_prefix_portability();
		WP_CLI::success( 'Synthetic migration postconditions verified.' );
	}

	/**
	 * Seed one fully synthetic CBC-backed version before the historical columns are removed.
	 *
	 * @param int $item_id Existing synthetic owner item ID.
	 */
	private static function seed_historical_cipher_witness( int $item_id ): void {
		global $wpdb;
		$key = self::HISTORICAL_CIPHER_KEY;
		self::require( 32 === strlen( $key ), 'The synthetic historical cipher fixture key must contain exactly 32 bytes.' );
		update_option( 'free_library_encryption_key', $key, false );
		self::require( get_option( 'free_library_encryption_key' ) === $key, 'The exact synthetic historical cipher fixture key was not retained in its disposable WordPress option.' );

		$iv = hex2bin( '000102030405060708090a0b0c0d0e0f' );
		self::require( is_string( $iv ) && 16 === strlen( $iv ), 'The synthetic historical cipher fixture IV must contain exactly 16 bytes.' );
		$ciphertext = openssl_encrypt( self::HISTORICAL_CIPHER_PLAINTEXT, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
		self::require( is_string( $ciphertext ) && '' !== $ciphertext, 'Could not encrypt the synthetic historical CBC fixture.' );
		$file_bytes = $iv . $ciphertext;
		$decrypted  = openssl_decrypt( substr( $file_bytes, 16 ), 'aes-256-cbc', $key, OPENSSL_RAW_DATA, substr( $file_bytes, 0, 16 ) );
		self::require( self::HISTORICAL_CIPHER_PLAINTEXT === $decrypted, 'The synthetic historical CBC fixture did not independently decrypt to its exact plaintext.' );

		$uploads = wp_upload_dir();
		self::require( is_array( $uploads ) && is_string( $uploads['basedir'] ?? null ) && '' !== $uploads['basedir'] && empty( $uploads['error'] ), 'The synthetic historical cipher fixture uploads directory is unavailable.' );
		$directory = trailingslashit( $uploads['basedir'] ) . 'free-library';
		$path      = $directory . '/rehearsal-legacy-cipher.enc';
		self::require( ! file_exists( $path ) && ! is_link( $path ), 'The owned synthetic historical cipher fixture path already exists; refusing to overwrite it.' );
		self::require( wp_mkdir_p( $directory ) && is_dir( $directory ) && ! is_link( $directory ), 'Could not create a regular synthetic historical cipher uploads directory.' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Exclusive create prevents overwriting a prior fixture artifact.
		$stream = fopen( $path, 'x+b' );
		self::require( is_resource( $stream ), 'Could not exclusively create the synthetic historical cipher fixture file.' );
		$written = 0;
		$length  = strlen( $file_bytes );
		while ( $written < $length ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Stream writes preserve the exact byte count after exclusive file creation.
			$count = fwrite( $stream, substr( $file_bytes, $written ) );
			if ( ! is_int( $count ) || 0 >= $count ) {
				break;
			}
			$written += $count;
		}
		$flushed = fflush( $stream );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the exclusively created fixture stream after its checked write.
		$closed = fclose( $stream );
		self::require( $length === $written && true === $flushed && true === $closed, 'The synthetic historical cipher file write was incomplete.' );
		self::require( is_file( $path ) && ! is_link( $path ) && filesize( $path ) === $length && hash_file( 'sha256', $path ) === hash( 'sha256', $file_bytes ), 'The owned synthetic historical cipher file did not match its written byte count and hash.' );

		self::require( class_exists( 'Free_Library_Local_Storage' ), 'The existing local storage owner is unavailable for the synthetic cipher reference.' );
		$storage       = new Free_Library_Local_Storage( false );
		$resolved_path = $storage->get_path( self::HISTORICAL_CIPHER_REFERENCE );
		$real_path     = realpath( $path );
		self::require( is_string( $real_path ) && is_string( $resolved_path ) && wp_normalize_path( $real_path ) === $resolved_path, 'The existing local storage owner did not resolve the exact recognized synthetic cipher reference.' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Seed the one exact legacy row in the fixture-owned disposable database.
		$inserted = $wpdb->insert(
			self::tables()['versions'],
			array(
				'item_id'           => $item_id,
				'author_id'         => 0,
				'file_type'         => 'pdf',
				'source_type'       => 'local_file',
				'source_value'      => self::HISTORICAL_CIPHER_REFERENCE,
				'is_encrypted'      => 1,
				'original_filename' => self::HISTORICAL_CIPHER_FILENAME,
				'language_code'     => 'de',
				'version_role'      => 'dub',
				'is_primary'        => 1,
				'date_created'      => '2020-01-01 00:00:00',
			),
			array( '%d', '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%s' )
		);
		self::require( false !== $inserted, 'Could not create the encrypted synthetic historical version.' );
		$version_id = (int) $wpdb->insert_id;
		self::require( 0 < $version_id, 'The encrypted synthetic historical version has no positive native ID.' );
		$row_preimage = self::historical_cipher_version_row( $version_id, 'setup' );
		$witness      = array(
			'schema_version' => 1,
			'version_id'     => $version_id,
			'row_preimage'   => $row_preimage,
			'file_path'      => $resolved_path,
			'file_bytes'     => $length,
			'file_sha256'    => hash( 'sha256', $file_bytes ),
		);
		update_option( self::HISTORICAL_CIPHER_STATE_OPTION, $witness, false );
		self::require( get_option( self::HISTORICAL_CIPHER_STATE_OPTION ) === $witness, 'Could not persist the exact synthetic historical cipher witness without its key.' );
	}

	/**
	 * Verify the one encrypted witness across historical restoration and migration apply.
	 *
	 * @param string $phase Current fixture phase for bounded diagnostics.
	 * @param bool   $post_apply Whether the current row should have post-apply state.
	 */
	private static function assert_historical_cipher_witness( string $phase, bool $post_apply ): void {
		global $wpdb;
		$witness = get_option( self::HISTORICAL_CIPHER_STATE_OPTION, null );
		$keys    = array( 'schema_version', 'version_id', 'row_preimage', 'file_path', 'file_bytes', 'file_sha256' );
		self::require( is_array( $witness ) && array_keys( $witness ) === $keys && 1 === ( $witness['schema_version'] ?? null ), "{$phase}: synthetic historical cipher witness state is missing or malformed." );
		$version_id = $witness['version_id'];
		$preimage   = $witness['row_preimage'];
		self::require( is_int( $version_id ) && 0 < $version_id && is_array( $preimage ) && array_key_exists( 'id', $preimage ), "{$phase}: synthetic historical cipher row preimage is malformed." );
		$items = self::tables()['items'];
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact uncached owner identity proof for one synthetic fixture row.
		$item_id = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE slug = %s', $items, self::ITEM_SLUG ) );
		self::require(
			is_string( $witness['file_path'] ?? null )
			&& '' !== $witness['file_path']
			&& is_int( $witness['file_bytes'] ?? null )
			&& 0 < $witness['file_bytes']
			&& is_string( $witness['file_sha256'] ?? null )
			&& 1 === preg_match( '/^[a-f0-9]{64}$/D', $witness['file_sha256'] )
			&& $version_id === (int) $preimage['id']
			&& is_string( $item_id )
			&& 0 < (int) $item_id
			&& hash_equals( (string) $item_id, (string) ( $preimage['item_id'] ?? '' ) )
			&& 0 === (int) ( $preimage['author_id'] ?? -1 )
			&& 'pdf' === ( $preimage['file_type'] ?? null )
			&& 'local_file' === ( $preimage['source_type'] ?? null )
			&& self::HISTORICAL_CIPHER_REFERENCE === ( $preimage['source_value'] ?? null )
			&& 1 === (int) ( $preimage['is_encrypted'] ?? 0 )
			&& self::HISTORICAL_CIPHER_FILENAME === ( $preimage['original_filename'] ?? null )
			&& 'de' === ( $preimage['language_code'] ?? null )
			&& 'dub' === ( $preimage['version_role'] ?? null )
			&& 1 === (int) ( $preimage['is_primary'] ?? 0 )
			&& '2020-01-01 00:00:00' === ( $preimage['date_created'] ?? null ),
			"{$phase}: the encrypted synthetic version does not retain its positive identity and complete source tuple."
		);
		$path = $witness['file_path'];
		self::require(
			is_file( $path )
			&& ! is_link( $path )
			&& filesize( $path ) === $witness['file_bytes']
			&& hash_file( 'sha256', $path ) === $witness['file_sha256'],
			"{$phase}: the original synthetic encrypted file is missing or its byte length/hash changed."
		);
		self::require( class_exists( 'Free_Library_Local_Storage' ), "{$phase}: the existing local storage owner is unavailable." );
		$storage       = new Free_Library_Local_Storage( false );
		$resolved_path = $storage->get_path( self::HISTORICAL_CIPHER_REFERENCE );
		self::require( $path === $resolved_path, "{$phase}: the existing local storage owner no longer resolves the exact synthetic cipher reference." );

		$actual = self::historical_cipher_version_row( $version_id, $phase );
		if ( $post_apply ) {
			$expected = $preimage;
			self::require(
				array_key_exists( 'is_primary', $expected )
				&& array_key_exists( 'timeline_group', $expected )
				&& array_key_exists( 'readiness_status', $expected )
				&& array_key_exists( 'source_hash', $expected ),
				"{$phase}: the full synthetic cipher preimage omitted a migrated version field."
			);
			$expected['is_primary']       = '0';
			$expected['readiness_status'] = 'quarantined';
			$expected['timeline_group']   = 'original';
			$expected['source_hash']      = hash( 'sha256', 'local_file:' . self::HISTORICAL_CIPHER_REFERENCE );
			self::require( self::historical_cipher_rows_match( $expected, $actual ), "{$phase}: migration changed the full synthetic cipher row beyond the four accepted normalizations." );

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read only this owned local fixture file for the current decryption contract.
			$encrypted_bytes = file_get_contents( $path );
			self::require( is_string( $encrypted_bytes ), "{$phase}: could not read the retained synthetic encrypted bytes for the decryption contract." );
			self::require( function_exists( 'free_library_decrypt' ), "{$phase}: the global current decryption helper is unavailable." );
			self::require( self::HISTORICAL_CIPHER_KEY === get_option( 'free_library_encryption_key' ), "{$phase}: the exact synthetic cipher key option changed before the decryption contract check." );
			$decrypted = free_library_decrypt( $encrypted_bytes );
			self::require( is_wp_error( $decrypted ) && 'decryption_error' === $decrypted->get_error_code(), "{$phase}: the ordinary decryption helper still accepted historical CBC bytes." );
			return;
		}

		$expected = $preimage;
		foreach ( self::HISTORICAL_CIPHER_ADDITIVE_COLUMNS as $column ) {
			self::require( array_key_exists( $column, $expected ), "{$phase}: the full synthetic cipher preimage is missing additive column {$column}." );
			unset( $expected[ $column ] );
		}
		foreach ( self::HISTORICAL_CIPHER_ADDITIVE_COLUMNS as $column ) {
			self::require( ! self::column_exists( self::tables()['versions'], $column ), "{$phase}: additive version column {$column} was restored before explicit apply." );
		}
		self::require( self::historical_cipher_rows_match( $expected, $actual ), "{$phase}: the retained pre-upgrade cipher row differs from its exact projected historical preimage." );
	}

	/**
	 * Read one exact version row with the database's native SELECT * shape.
	 *
	 * @param int    $version_id Exact native version identity.
	 * @param string $phase Current fixture phase for bounded diagnostics.
	 * @return array<string,mixed> Exact native row.
	 */
	private static function historical_cipher_version_row( int $version_id, string $phase ): array {
		global $wpdb;
		$versions = self::tables()['versions'];
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact uncached full-row witness read from the disposable historical database.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d LIMIT 2', $versions, $version_id ), ARRAY_A );
		self::require( is_array( $rows ) && 1 === count( $rows ), "{$phase}: expected exactly one native full-row synthetic cipher witness." );
		return $rows[0];
	}

	/**
	 * Compare complete native row shapes and values without weakening field identity.
	 *
	 * @param array<string,mixed> $expected Complete projected or normalized row.
	 * @param array<string,mixed> $actual Current native database row.
	 * @return bool Whether keys and values match exactly.
	 */
	private static function historical_cipher_rows_match( array $expected, array $actual ): bool {
		if ( count( $expected ) !== count( $actual ) || array_diff_key( $expected, $actual ) || array_diff_key( $actual, $expected ) ) {
			return false;
		}
		foreach ( $expected as $field => $value ) {
			if ( $value !== $actual[ $field ] ) {
				return false;
			}
		}
		return true;
	}

	/** Create the original pre-1.7 translation table only after proving fresh activation omitted it. */
	private static function create_legacy_translation_table(): void {
		global $wpdb;
		$table           = self::legacy_translation_table();
		$charset_collate = $wpdb->get_charset_collate();
		$sql             = $wpdb->prepare(
			'CREATE TABLE %i (
				id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
				item_id BIGINT(20) UNSIGNED NOT NULL,
				language VARCHAR(100) NOT NULL,
				type VARCHAR(50) NOT NULL,
				source_type VARCHAR(20),
				source_value TEXT,
				notes TEXT,
				is_encrypted TINYINT(1) NOT NULL DEFAULT 0,
				original_filename TEXT,
				PRIMARY KEY (id),
				KEY item_id (item_id)
			) ENGINE=InnoDB',
			$table
		);
		$sql            .= ' ' . $charset_collate;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Required fixture DDL uses a prepared physical table identifier and wpdb charset.
		$result = $wpdb->query( $sql );
		self::require( false !== $result, 'Could not create the exact historical translation table.' );
		self::assert_legacy_translation_schema( 'setup' );
	}

	/**
	 * Seed the two synthetic historical preimages and retain their native insert IDs.
	 *
	 * @param int $item_id Synthetic owner item ID.
	 * @return array<array<string,int|string|null>> Exact inserted row preimages.
	 */
	private static function seed_legacy_translation_rows( int $item_id ): array {
		global $wpdb;
		$table     = self::legacy_translation_table();
		$rows      = array(
			array(
				'id'                => 0,
				'item_id'           => $item_id,
				'language'          => 'German',
				'type'              => 'text_translation',
				'source_type'       => 'url',
				'source_value'      => 'https://example.invalid/synthetic-translation.pdf',
				'notes'             => 'Synthetic translation note',
				'is_encrypted'      => 0,
				'original_filename' => 'synthetic-translation.pdf',
			),
			array(
				'id'                => 0,
				'item_id'           => $item_id,
				'language'          => 'de',
				'type'              => 'subtitles',
				'source_type'       => null,
				'source_value'      => '',
				'notes'             => '',
				'is_encrypted'      => 1,
				'original_filename' => 'retained-placeholder.srt',
			),
		);
		$persisted = array();
		foreach ( $rows as $row ) {
			$insert_row = $row;
			unset( $insert_row['id'] );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Fixture seed uses wpdb's native insert ID as its stable legacy identity.
			$inserted = $wpdb->insert(
				$table,
				$insert_row,
				array( '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s' )
			);
			self::require( 1 === $inserted && 0 < (int) $wpdb->insert_id, 'Could not seed a synthetic historical translation row.' );
			$row['id']   = (int) $wpdb->insert_id;
			$persisted[] = $row;
		}
		return $persisted;
	}

	/** Assert imported translation identity before and after current-table retirement. */
	private static function assert_translation_import(): void {
		self::assert_legacy_translation_preimage( 'after localization apply' );
		self::assert_imported_translation_version( 'after localization apply' );
		WP_CLI::success( 'Synthetic historical translation import verified.' );
	}

	/** Drop only the empty fixture-owned current table, then prove canonical creation leaves it retired. */
	private static function contract_translations(): void {
		global $wpdb;
		$table = self::legacy_translation_table();
		self::require( self::table_exists( $table ), 'Translation retirement did not retain the exact current table for contraction.' );
		self::assert_legacy_translation_schema( 'translation contraction' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact uncached emptiness proof before dropping the fixture-owned table.
		$current_row_count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
		self::require( 0 === (int) $current_row_count, 'Translation contraction requires an empty current table.' );
		self::assert_translation_aliases( 'translation contraction' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- The fixture drops only its proven-empty synthetic translation table.
		$dropped = $wpdb->query( $wpdb->prepare( 'DROP TABLE %i', $table ) );
		self::require( false !== $dropped, 'Could not drop the empty fixture-owned translation table.' );
		self::require( ! self::table_exists( $table ), 'The fixture-owned translation table remained after its DROP.' );
		self::require( true === Free_Library_Database::instance()->create_tables(), 'Canonical database table creation did not report success after translation retirement.' );
		self::require( ! self::table_exists( $table ), 'Canonical database creation recreated the retired translation table.' );
		WP_CLI::success( 'Synthetic translation table retirement and non-recreation verified.' );
	}

	/** Prove imported canonical state, finite aliases and immutable legacy preimages after contraction. */
	private static function assert_translation_retired(): void {
		self::require( ! self::table_exists( self::legacy_translation_table() ), 'The retired historical translation table was recreated.' );
		self::assert_imported_translation_version( 'after translation retirement' );
		self::assert_translation_aliases( 'after translation retirement' );
		self::assert_translation_receipt_preimages();
		WP_CLI::success( 'Synthetic retired-translation postconditions verified.' );
	}

	/**
	 * Verify that the exact nine-column legacy rows survived localization import unchanged.
	 *
	 * @param string $phase Current fixture phase for bounded diagnostics.
	 */
	private static function assert_legacy_translation_preimage( string $phase ): void {
		global $wpdb;
		$table    = self::legacy_translation_table();
		$expected = self::translation_state_rows();
		self::require( self::table_exists( $table ), "{$phase}: historical current translation table is missing." );
		self::assert_legacy_translation_schema( $phase );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact uncached legacy preimage proof across the explicit import boundary.
		$rows   = $wpdb->get_results(
			$wpdb->prepare( 'SELECT id,item_id,language,type,source_type,source_value,notes,is_encrypted,original_filename FROM %i ORDER BY id ASC', $table ),
			ARRAY_A
		);
		$actual = array_map( array( __CLASS__, 'normalize_translation_row' ), is_array( $rows ) ? $rows : array() );
		self::require( self::translation_rows_match( $expected, $actual ), "{$phase}: exact synthetic nine-field translation preimages changed." );
	}

	/**
	 * Require the precise canonical version created for the direct URL translation.
	 *
	 * @param string $phase Current fixture phase for bounded diagnostics.
	 * @return int Exact canonical version ID.
	 */
	private static function assert_imported_translation_version( string $phase ): int {
		global $wpdb;
		$tables      = self::tables();
		$legacy_rows = self::translation_state_rows();
		$translation = $legacy_rows[0];
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact uncached canonical row identity proof for synthetic legacy input.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id,item_id,file_type,source_type,source_value,is_encrypted,original_filename,language_code,variant_label,version_role FROM %i WHERE item_id = %d AND version_role = %s AND language_code = %s ORDER BY id ASC',
				$tables['versions'],
				$translation['item_id'],
				'translated_document',
				'de'
			),
			ARRAY_A
		);
		self::require( is_array( $rows ) && 1 === count( $rows ), "{$phase}: expected exactly one canonical German translated-document version." );
		$row = $rows[0];
		self::require(
			preg_match( '/^[1-9][0-9]*$/D', (string) $row['id'] )
			&& (int) $row['item_id'] === $translation['item_id']
			&& 'pdf' === $row['file_type']
			&& 'url' === $row['source_type']
			&& $translation['source_value'] === $row['source_value']
			&& 0 === (int) $row['is_encrypted']
			&& $translation['original_filename'] === $row['original_filename']
			&& 'de' === $row['language_code']
			&& $translation['notes'] === $row['variant_label']
			&& 'translated_document' === $row['version_role'],
			"{$phase}: canonical translation does not preserve the exact direct URL tuple, filename, encryption flag, notes, language and role."
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact per-item version count includes the existing main, imported translation, and encrypted dub witness.
		$item_version_count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $tables['versions'], $translation['item_id'] ) );
		self::require( 3 === (int) $item_version_count, "{$phase}: the synthetic main, translated-document, and encrypted dub version count changed." );
		return (int) $row['id'];
	}

	/**
	 * Prove the finite two-entry retirement alias map with no unrelated legacy IDs.
	 *
	 * @param string $phase Current fixture phase for bounded diagnostics.
	 */
	private static function assert_translation_aliases( string $phase ): void {
		global $wpdb;
		$rows       = self::translation_state_rows();
		$version_id = self::assert_imported_translation_version( $phase );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact uncached read of the finite retirement alias option.
		$option_rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s LIMIT 2', $wpdb->options, self::TRANSLATION_ALIASES_OPTION ),
			ARRAY_A
		);
		self::require( is_array( $option_rows ) && 1 === count( $option_rows ) && is_string( $option_rows[0]['option_value'] ), "{$phase}: exact translation-retirement alias state is missing." );
		$aliases = json_decode( $option_rows[0]['option_value'] );
		self::require( $aliases instanceof stdClass && 2 === count( get_object_vars( $aliases ) ), "{$phase}: translation-retirement aliases contain an unexpected number of source IDs." );
		self::require( self::translation_alias_matches( $aliases, $rows[0], $version_id ), "{$phase}: text-translation source ID does not map to its canonical item/version." );
		self::require( self::translation_alias_matches( $aliases, $rows[1], null ), "{$phase}: source-less placeholder source ID does not map to null." );
	}

	/**
	 * Verify one exact item/version pair in the raw alias JSON object.
	 *
	 * @param stdClass            $aliases Raw finite alias object.
	 * @param array<string,mixed> $legacy Exact source row.
	 * @param int|null            $version_id Canonical target ID or null for the placeholder.
	 * @return bool Whether the exact pair is present.
	 */
	private static function translation_alias_matches( stdClass $aliases, array $legacy, ?int $version_id ): bool {
		$key = (string) $legacy['id'];
		if ( ! property_exists( $aliases, $key ) || ! ( $aliases->{$key} instanceof stdClass ) ) {
			return false;
		}
		$target = get_object_vars( $aliases->{$key} );
		return 2 === count( $target )
			&& array_key_exists( 'item_id', $target )
			&& array_key_exists( 'version_id', $target )
			&& $legacy['item_id'] === $target['item_id']
			&& $version_id === $target['version_id'];
	}

	/** Prove the persisted immutable apply receipt retains both exact original row preimages. */
	private static function assert_translation_receipt_preimages(): void {
		global $wpdb;
		$prefix = 'free_library_translation_retirement_receipt_v1_';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Finite option-name prefix lookup finds only the fixture's exact digest-bound receipt.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT option_name,option_value FROM %i WHERE option_name LIKE %s ORDER BY option_name ASC LIMIT 2',
				$wpdb->options,
				$wpdb->esc_like( $prefix ) . '%'
			),
			ARRAY_A
		);
		self::require( is_array( $rows ) && 1 === count( $rows ), 'Expected one digest-scoped immutable translation apply receipt.' );
		$digest = substr( $rows[0]['option_name'], strlen( $prefix ) );
		self::require( 1 === preg_match( '/^[a-f0-9]{64}$/D', $digest ), 'Translation apply receipt option name does not contain one exact manifest digest.' );
		$receipt = json_decode( $rows[0]['option_value'], true, 128, JSON_THROW_ON_ERROR );
		self::require(
			is_array( $receipt )
			&& 1 === ( $receipt['schema_version'] ?? null )
			&& 'translation_table' === ( $receipt['family'] ?? null )
			&& 'apply' === ( $receipt['operation'] ?? null )
			&& ( $receipt['manifest_digest'] ?? null ) === $digest,
			'Persisted translation receipt is not the exact digest-bound immutable apply receipt.'
		);
		$records = $receipt['preimage']['records'] ?? null;
		self::require( is_array( $records ) && 2 === count( $records ), 'Translation apply receipt does not retain both synthetic source records.' );
		$preimages = array_column( $records, 'legacy' );
		$preimages = array_map( array( __CLASS__, 'normalize_translation_row' ), $preimages );
		self::require( self::translation_rows_match( self::translation_state_rows(), $preimages ), 'Immutable translation apply receipt did not preserve the exact original nine-field preimages.' );
	}

	/** Read the fixture-owned insert identities and original row fields from its state option. */
	private static function translation_state_rows(): array {
		$rows = get_option( self::TRANSLATION_STATE_OPTION, null );
		$keys = array( 'id', 'item_id', 'language', 'type', 'source_type', 'source_value', 'notes', 'is_encrypted', 'original_filename' );
		self::require( is_array( $rows ) && 2 === count( $rows ), 'Fixture-owned translation preimage state is missing or malformed.' );
		foreach ( $rows as $row ) {
			self::require( is_array( $row ) && array_keys( $row ) === $keys, 'Fixture-owned translation preimage does not have the exact nine historical fields.' );
		}
		self::require(
			$rows[0]['id'] > 0
			&& $rows[1]['id'] > 0
			&& $rows[0]['id'] !== $rows[1]['id']
			&& $rows[0]['item_id'] > 0
			&& $rows[0]['item_id'] === $rows[1]['item_id']
			&& 'text_translation' === $rows[0]['type']
			&& 'German' === $rows[0]['language']
			&& 'url' === $rows[0]['source_type']
			&& 'https://example.invalid/synthetic-translation.pdf' === $rows[0]['source_value']
			&& 'Synthetic translation note' === $rows[0]['notes']
			&& 0 === $rows[0]['is_encrypted']
			&& 'synthetic-translation.pdf' === $rows[0]['original_filename']
			&& 'subtitles' === $rows[1]['type']
			&& 'de' === $rows[1]['language']
			&& null === $rows[1]['source_type']
			&& '' === $rows[1]['source_value']
			&& '' === $rows[1]['notes']
			&& 1 === $rows[1]['is_encrypted']
			&& 'retained-placeholder.srt' === $rows[1]['original_filename'],
			'Fixture-owned translation preimage fields do not match the exact synthetic input contract.'
		);
		return $rows;
	}

	/**
	 * Validate the exact original table columns, types, engine and keys.
	 *
	 * @param string $phase Current fixture phase for bounded diagnostics.
	 */
	private static function assert_legacy_translation_schema( string $phase ): void {
		global $wpdb;
		$table      = self::legacy_translation_table();
		$is_mariadb = false !== stripos( $wpdb->db_server_info(), 'mariadb' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema inspection proves the exact fixture-owned historical DDL before import and contraction.
		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT COLUMN_NAME,ORDINAL_POSITION,DATA_TYPE,CHARACTER_MAXIMUM_LENGTH,NUMERIC_PRECISION,IS_NULLABLE,COLUMN_DEFAULT,EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND CAST(TABLE_NAME AS BINARY) = CAST(%s AS BINARY) ORDER BY ORDINAL_POSITION ASC',
				$table
			),
			ARRAY_A
		);
		$actual = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$column_default = $row['COLUMN_DEFAULT'];
			// MariaDB reports the SQL NULL default as unquoted text; quoted
			// string defaults and MySQL's literal string NULL remain distinct.
			if ( $is_mariadb && 'YES' === $row['IS_NULLABLE'] && 'NULL' === $column_default ) {
				$column_default = null;
			}
			$type     = strtolower( $row['DATA_TYPE'] );
			$actual[] = array(
				$row['COLUMN_NAME'],
				(int) $row['ORDINAL_POSITION'],
				$type,
				'varchar' === $type ? (int) $row['CHARACTER_MAXIMUM_LENGTH'] : null,
				in_array( $type, array( 'bigint', 'tinyint' ), true ) ? (int) $row['NUMERIC_PRECISION'] : null,
				$row['IS_NULLABLE'],
				null === $column_default ? null : (string) $column_default,
				strtolower( $row['EXTRA'] ),
			);
		}
		$expected = array(
			array( 'id', 1, 'bigint', null, 20, 'NO', null, 'auto_increment' ),
			array( 'item_id', 2, 'bigint', null, 20, 'NO', null, '' ),
			array( 'language', 3, 'varchar', 100, null, 'NO', null, '' ),
			array( 'type', 4, 'varchar', 50, null, 'NO', null, '' ),
			array( 'source_type', 5, 'varchar', 20, null, 'YES', null, '' ),
			array( 'source_value', 6, 'text', null, null, 'YES', null, '' ),
			array( 'notes', 7, 'text', null, null, 'YES', null, '' ),
			array( 'is_encrypted', 8, 'tinyint', null, 3, 'NO', '0', '' ),
			array( 'original_filename', 9, 'text', null, null, 'YES', null, '' ),
		);
		self::require( $expected === $actual, "{$phase}: current translation table does not have the exact historical nine-column schema." );
		self::require( 'innodb' === strtolower( self::table_engine( $table ) ), "{$phase}: current translation table is not transactional InnoDB." );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uncached index inspection proves the exact historical keys.
		$indexes = $wpdb->get_results( $wpdb->prepare( 'SHOW INDEX FROM %i', $table ), ARRAY_A );
		self::require(
			is_array( $indexes )
			&& 2 === count( $indexes )
			&& self::index_matches( $table, 'PRIMARY', array( 'id' ), true )
			&& self::index_matches( $table, 'item_id', array( 'item_id' ), false ),
			"{$phase}: current translation table indexes differ from the original primary and item_id keys."
		);
	}

	/**
	 * Compare legacy row sets without depending on associative-key order.
	 *
	 * @param array<array<string,mixed>> $expected Fixture-owned exact preimages.
	 * @param array<array<string,mixed>> $actual Rows from the current table or receipt.
	 * @return bool Whether both complete row sets agree.
	 */
	private static function translation_rows_match( array $expected, array $actual ): bool {
		if ( count( $expected ) !== count( $actual ) ) {
			return false;
		}
		foreach ( $expected as $index => $expected_row ) {
			$actual_row = $actual[ $index ] ?? null;
			if ( ! is_array( $actual_row ) || count( $expected_row ) !== count( $actual_row ) ) {
				return false;
			}
			foreach ( $expected_row as $field => $value ) {
				if ( ! array_key_exists( $field, $actual_row ) || $value !== $actual_row[ $field ] ) {
					return false;
				}
			}
		}
		return true;
	}

	/**
	 * Normalize native database number strings while preserving SQL NULL exactly.
	 *
	 * @param array<string,mixed> $row Exact nine-field translation row.
	 * @return array<string,mixed> Normalized row.
	 */
	private static function normalize_translation_row( array $row ): array {
		foreach ( array( 'id', 'item_id', 'is_encrypted' ) as $field ) {
			if ( array_key_exists( $field, $row ) ) {
				$row[ $field ] = (int) $row[ $field ];
			}
		}
		return $row;
	}

	/** Return the physical table name used by the actual pre-1.7 installation. */
	private static function legacy_translation_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'free_library_item_translations';
	}

	private static function assert_source_schema_long_prefix_portability(): void {
		global $wpdb;
		$original_prefix = $wpdb->prefix;
		$tables = array();
		try {
			$wpdb->prefix = str_repeat( 'a', 25 ) . '_';
			$tables = Free_Library_Source_Boundary_Storage::table_names();
			self::require( is_array( $tables ) && 64 >= max( array_map( 'strlen', $tables ) ), 'long-prefix source schema exceeds the database identifier limit.' );
			self::require( str_repeat( 'a', 25 ) . '_free_library_source_scan_analyses' === $tables['source_scan_entry_analyses'], 'long-prefix analysis physical table name drifted.' );
			self::require( str_repeat( 'a', 25 ) . '_free_library_source_scan_duplicates' === $tables['source_scan_duplicate_candidates'], 'long-prefix duplicate-candidate physical table name drifted.' );
			self::require( str_repeat( 'a', 25 ) . '_free_library_source_import_reviews' === $tables['source_import_reviews'], 'long-prefix review physical table name drifted.' );
			self::require( str_repeat( 'a', 25 ) . '_free_library_source_import_entries' === $tables['source_import_review_entries'], 'long-prefix review-entry physical table name drifted.' );
			self::require( str_repeat( 'a', 25 ) . '_free_library_source_import_application' === $tables['source_import_applications'], 'long-prefix application physical table name drifted.' );
			self::require( str_repeat( 'a', 25 ) . '_free_library_direct_source_proof' === $tables['direct_source_delivery_proofs'], 'long-prefix direct-source proof physical table name drifted.' );
			self::require( str_repeat( 'a', 25 ) . '_free_library_source_retention_cases' === $tables['source_retention_cases'], 'long-prefix retention-case physical table name drifted.' );
			self::require( str_repeat( 'a', 25 ) . '_free_library_source_retention_evidence' === $tables['source_retention_evidence'], 'long-prefix retention-evidence physical table name drifted.' );
			self::require( str_repeat( 'a', 25 ) . '_free_library_source_retention_reviews' === $tables['source_retention_reviews'], 'long-prefix retention-review physical table name drifted.' );
			self::require( 61 === strlen( $tables['source_retention_cases'] ) && 64 === strlen( $tables['source_retention_evidence'] ) && 63 === strlen( $tables['source_retention_reviews'] ), 'long-prefix retention physical identifiers changed their exact portable lengths.' );
			$sql = Free_Library_Source_Boundary_Storage::schema_sql( 10 );
			self::require( is_array( $sql ) && 20 === count( $sql ), 'long-prefix source schema SQL is unavailable.' );
			if ( ! function_exists( 'dbDelta' ) ) {
				require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			}
			self::require( function_exists( 'dbDelta' ), 'long-prefix source schema dbDelta is unavailable.' );
			foreach ( $sql as $statement ) {
				dbDelta( $statement );
			}
			$inspection = Free_Library_Source_Boundary_Storage::inspect( 10 );
			self::require( 'ready' === ( $inspection['schema_state'] ?? null ), 'long-prefix source schema did not verify after real-engine DDL.' );
		} finally {
			if ( is_array( $tables ) ) {
				foreach ( array_reverse( $tables ) as $table ) {
					$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
				}
			}
			$wpdb->prefix = $original_prefix;
		}
	}

	private static function seed_source_boundary( int $version ): void {
		global $wpdb;
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( in_array( $version, array( 1, 2, 3, 6, 7, 8, 9 ), true ), 'seed-source-schema: only v1, v2, v3, v6, v7, v8, and v9 are valid fixtures.' );
		self::require( is_array( $tables ), "seed-source-schema-v{$version}: source-boundary table names are unavailable." );
		foreach ( $tables as $logical_name => $table ) {
			$dropped = $wpdb->query( "DROP TABLE IF EXISTS {$table}" );
			self::require( false !== $dropped && empty( $wpdb->last_error ), "seed-source-schema-v{$version}: could not remove source-boundary table {$logical_name}." );
		}
		$long_review_entry_table = $wpdb->prefix . Free_Library_Source_Boundary_Storage::TABLE_PREFIX_SUFFIX . 'source_import_review_entries';
		$dropped = $wpdb->query( "DROP TABLE IF EXISTS {$long_review_entry_table}" );
		self::require( false !== $dropped && empty( $wpdb->last_error ), "seed-source-schema-v{$version}: could not remove the stray long-form review-entry table." );
		$sql = Free_Library_Source_Boundary_Storage::schema_sql( $version );
		$expected_table_count = 1 === $version ? 4 : ( 2 === $version ? 7 : ( 3 === $version ? 9 : ( 6 === $version ? 13 : ( 7 === $version ? 15 : ( 8 === $version ? 16 : 17 ) ) ) ) );
		self::require( is_array( $sql ) && $expected_table_count === count( $sql ), "seed-source-schema-v{$version}: exact fixture DDL is unavailable." );
		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}
		self::require( function_exists( 'dbDelta' ), "seed-source-schema-v{$version}: dbDelta is unavailable." );
		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}
		if ( 2 === $version ) {
			self::seed_source_boundary_v2_unicode_sentinel();
		}
		$marker = serialize( array( 'schema_version' => $version, 'target_schema_version' => $version, 'status' => 'ready' ) );
		$updated = $wpdb->update(
			$wpdb->options,
			array( 'option_value' => $marker, 'autoload' => 'no' ),
			array( 'option_name' => 'free_library_source_boundary_schema' ),
			array( '%s', '%s' ),
			array( '%s' )
		);
		self::require( false !== $updated, "seed-source-schema-v{$version}: could not install the exact predecessor ready marker." );
		$row = self::source_boundary_option_row();
		self::require( is_array( $row ) && $marker === $row['option_value'] && 'no' === $row['autoload'], "seed-source-schema-v{$version}: predecessor marker readback did not match." );
		self::require( 'ready' === Free_Library_Source_Boundary_Storage::inspect( $version )['schema_state'], "seed-source-schema-v{$version}: seeded tables are not exact schema v{$version}." );
	}

	private static function seed_source_boundary_v3_partial(): void {
		global $wpdb;
		self::seed_source_boundary( 3 );
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		$dropped = $wpdb->query( "DROP TABLE IF EXISTS {$tables['source_scan_entries']}" );
		self::require( false !== $dropped && empty( $wpdb->last_error ), 'seed-source-schema-v3-partial: could not remove the scan-entry table.' );
		$marker = serialize( array( 'schema_version' => 3, 'target_schema_version' => 3, 'status' => 'initializing' ) );
		$updated = $wpdb->update(
			$wpdb->options,
			array( 'option_value' => $marker, 'autoload' => 'no' ),
			array( 'option_name' => 'free_library_source_boundary_schema' ),
			array( '%s', '%s' ),
			array( '%s' )
		);
		self::require( 1 === $updated, 'seed-source-schema-v3-partial: could not install the exact v3 initializing marker.' );
		self::assert_source_boundary_partial( 3 );
	}

	private static function seed_source_boundary_v3_populated(): void {
		global $wpdb;
		self::seed_source_boundary( 3 );
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), 'seed-source-schema-v3-populated: source-boundary table names are unavailable.' );
		$timestamp = '2026-08-25 12:00:00';
		$source_uuid = '00000000-0000-4000-8000-000000000003';
		$object_uuid = '00000000-0000-4000-8000-000000000004';
		$scan_ref = 'scan_v1_fixture0001';
		$cursor_state = '{"schema_version":1,"ordering":"bytewise-v1","frames":[]}';
		$inserted = $wpdb->insert(
			$tables['catalogue_sources'],
			array(
				'source_uuid' => $source_uuid,
				'source_type' => 'local_mount',
				'label' => 'Synthetic source',
				'enabled' => 1,
				'configuration_ref' => 'cfg_v1_synthetic_source',
				'credential_ref' => null,
				'configuration_generation' => 1,
				'readiness_state' => 'ready',
				'readiness_code' => null,
				'cursor_ref' => null,
				'cursor_fingerprint' => null,
				'revision' => 1,
				'created_by' => 1,
				'updated_by' => 1,
				'created_at' => $timestamp,
				'updated_at' => $timestamp,
			)
		);
		self::require( 1 === $inserted, 'seed-source-schema-v3-populated: could not insert the source.' );
		$source_id = (int) $wpdb->insert_id;
		$inserted = $wpdb->insert(
			$tables['source_objects'],
			array(
				'object_uuid' => $object_uuid,
				'source_id' => $source_id,
				'source_configuration_generation' => 1,
				'identity_kind' => 'source_locator',
				'identity_fingerprint' => hash( 'sha256', 'synthetic-identity' ),
				'locator_ref' => 'research/example.pdf',
				'locator_fingerprint' => hash( 'sha256', 'research/example.pdf' ),
				'observation_revision' => 1,
				'observation_state' => 'available',
				'display_name' => 'example.pdf',
				'media_type' => null,
				'size_bytes' => 123,
				'modified_at' => null,
				'etag_fingerprint' => null,
				'checksum_algorithm' => null,
				'checksum_fingerprint' => null,
				'first_observed_at' => $timestamp,
				'last_observed_at' => $timestamp,
				'created_at' => $timestamp,
				'updated_at' => $timestamp,
			)
		);
		self::require( 1 === $inserted, 'seed-source-schema-v3-populated: could not insert the source object.' );
		$object_id = (int) $wpdb->insert_id;
		$inserted = $wpdb->insert(
			$tables['source_scan_sessions'],
			array(
				'scan_ref' => $scan_ref,
				'scan_fingerprint' => hash( 'sha256', $scan_ref ),
				'source_id' => $source_id,
				'source_configuration_generation' => 1,
				'traversal_contract_version' => 1,
				'traversal_policy_fingerprint' => str_repeat( 'a', 64 ),
				'lifecycle_state' => 'completed',
				'revision' => 3,
				'cursor_state' => $cursor_state,
				'cursor_fingerprint' => hash( 'sha256', $cursor_state ),
				'examined_count' => 1,
				'observed_count' => 1,
				'finding_count' => 0,
				'created_by' => 1,
				'updated_by' => 1,
				'created_at' => $timestamp,
				'updated_at' => $timestamp,
				'completed_at' => $timestamp,
			)
		);
		self::require( 1 === $inserted, 'seed-source-schema-v3-populated: could not insert the scan session.' );
		$scan_id = (int) $wpdb->insert_id;
		$inserted = $wpdb->insert(
			$tables['source_scan_entries'],
			array(
				'scan_id' => $scan_id,
				'source_object_id' => $object_id,
				'source_object_observation_revision' => 1,
				'entry_state' => 'observed',
				'evidence_fingerprint' => str_repeat( 'e', 64 ),
				'reason_code' => null,
				'created_at' => $timestamp,
			)
		);
		self::require( 1 === $inserted, 'seed-source-schema-v3-populated: could not insert the scan membership.' );
		self::require( 'ready' === Free_Library_Source_Boundary_Storage::inspect( 3 )['schema_state'], 'seed-source-schema-v3-populated: populated predecessor is not exact v3.' );
	}

	private static function assert_source_boundary_v4_populated(): void {
		global $wpdb;
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), 'assert-source-schema-v4-populated: source-boundary table names are unavailable.' );
		// The current migration promotes a valid v3 predecessor through the
		// v4 finding shape, v5 spool tables, v6 analysis-evidence tables, and
		// v7 reviewed-import tables, v8 application table, v9 proof sidecar,
		// v10 retention journal, v11 cleanup-request journal, v12
		// link-model tables and the v13 object-analysis table in one explicit apply. Keep this phase name
		// as historical v3->v4 evidence while also proving the exact current
		// boundary and its append-only relations.
		self::assert_source_boundary_schema( 4, 1, 13 );
		self::assert_source_boundary_schema( 13, 1 );
		$object_uuid = '00000000-0000-4000-8000-000000000004';
		$expected = hash( 'sha256', "free-library/source-scan-entry/v1\0{$object_uuid}" );
		$row = $wpdb->get_row( "SELECT scan_id, entry_fingerprint, source_object_id, source_object_observation_revision, entry_state, evidence_fingerprint, reason_code, created_at FROM {$tables['source_scan_entries']} ORDER BY id ASC LIMIT 1", ARRAY_A );
		self::require( is_array( $row ) && hash_equals( $expected, (string) ( $row['entry_fingerprint'] ?? '' ) ) && 'observed' === ( $row['entry_state'] ?? null ) && null === ( $row['reason_code'] ?? null ), 'assert-source-schema-v4-populated: migrated observation facts or fingerprint changed.' );
		$scan_id = (int) $row['scan_id'];
		foreach ( array( '1', '2' ) as $suffix ) {
			$inserted = $wpdb->insert(
				$tables['source_scan_entries'],
				array(
					'scan_id' => $scan_id,
					'entry_fingerprint' => str_repeat( $suffix, 64 ),
					'source_object_id' => null,
					'source_object_observation_revision' => null,
					'entry_state' => 'finding',
					'evidence_fingerprint' => str_repeat( (string) ( (int) $suffix + 2 ), 64 ),
					'reason_code' => 'invalid_utf8',
					'created_at' => '2026-08-25 12:00:00',
				)
			);
			self::require( 1 === $inserted, 'assert-source-schema-v4-populated: distinct null-object findings must coexist.' );
		}
		$previous_suppression = $wpdb->suppress_errors( true );
		$duplicate = $wpdb->insert(
			$tables['source_scan_entries'],
			array(
				'scan_id' => $scan_id,
				'entry_fingerprint' => str_repeat( '1', 64 ),
				'source_object_id' => null,
				'source_object_observation_revision' => null,
				'entry_state' => 'finding',
				'evidence_fingerprint' => str_repeat( '5', 64 ),
				'reason_code' => 'vanished',
				'created_at' => '2026-08-25 12:00:00',
			)
		);
		$wpdb->suppress_errors( $previous_suppression );
		self::require( false === $duplicate, 'assert-source-schema-v4-populated: duplicate universal entry identity was accepted.' );
		$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$tables['source_scan_entries']} WHERE scan_id = %d AND source_object_id IS NULL", $scan_id ) );
		self::require( 2 === $deleted, 'assert-source-schema-v4-populated: disposable finding rows were not cleaned up exactly.' );
	}

	private static function seed_source_boundary_v4_ready_populated(): void {
		self::restore_v4_predecessor_from_current_schema( 'seed-source-schema-v4-ready-populated' );
	}

	private static function assert_source_boundary_v4_ready_populated(): void {
		global $wpdb;
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), 'assert-source-schema-v4-ready-populated: source-boundary table names are unavailable.' );
		self::assert_source_boundary_schema( 4, 1 );
		foreach ( array( 'source_scan_spools', 'source_scan_spool_entries' ) as $spool_table ) {
			self::require( ! self::source_table_exists_exact( $tables[ $spool_table ] ), "assert-source-schema-v4-ready-populated: {$spool_table} must be absent from the exact v4 predecessor." );
		}
	}

	private static function restore_v4_predecessor_from_current_schema( string $phase ): void {
		global $wpdb;
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), "{$phase}: source-boundary table names are unavailable." );
		foreach ( array( 'source_scan_spools', 'source_scan_spool_entries', 'source_scan_entry_analyses', 'source_scan_duplicate_candidates', 'source_import_reviews', 'source_import_review_entries', 'source_import_applications', 'direct_source_delivery_proofs', 'source_retention_cases', 'source_retention_evidence', 'source_retention_reviews', 'managed_blob_cleanup_requests', 'source_version_links', 'source_link_events', 'source_folders', 'source_proposals', 'source_proposal_objects', 'source_apply_reservations', 'source_ignores' ) as $appended_table ) {
			$dropped = $wpdb->query( "DROP TABLE IF EXISTS {$tables[ $appended_table ]}" );
			self::require( false !== $dropped && empty( $wpdb->last_error ), "{$phase}: could not remove the appended {$appended_table} table." );
		}
		$marker = serialize( array( 'schema_version' => 4, 'target_schema_version' => 4, 'status' => 'ready' ) );
		$updated = $wpdb->update(
			$wpdb->options,
			array( 'option_value' => $marker, 'autoload' => 'no' ),
			array( 'option_name' => 'free_library_source_boundary_schema' ),
			array( '%s', '%s' ),
			array( '%s' )
		);
		self::require( 1 === $updated, "{$phase}: could not install the exact v4 ready marker." );
		self::assert_source_boundary_schema( 4, 1 );
	}

	private static function seed_source_boundary_v4_interruption( string $stage ): void {
		global $wpdb;
		self::require( in_array( $stage, array( 'backfill_pending', 'index_pending' ), true ), 'seed-source-schema-v4-interruption: unknown stage.' );
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), "seed-source-schema-v4-{$stage}: source-boundary table names are unavailable." );
		// Recreate the exact populated v4 preimage before staging each retained
		// v4 interruption. This keeps the historical phase evidence independent
		// of the current v5/v6/v7 append-only tables.
		self::restore_v4_predecessor_from_current_schema( "seed-source-schema-v4-{$stage}" );
		$table = $tables['source_scan_entries'];

		$altered = $wpdb->query( "ALTER TABLE {$table} MODIFY entry_fingerprint CHAR(64) DEFAULT NULL" );
		self::require( false !== $altered && empty( $wpdb->last_error ), "seed-source-schema-v4-{$stage}: could not make the entry fingerprint nullable." );
		$cleared = $wpdb->query( "UPDATE {$table} SET entry_fingerprint = NULL" );
		self::require( 1 === $cleared && empty( $wpdb->last_error ), "seed-source-schema-v4-{$stage}: could not clear the populated entry fingerprint." );
		if ( 'backfill_pending' === $stage ) {
			$dropped = $wpdb->query( "ALTER TABLE {$table} DROP INDEX scan_entry" );
			self::require( false !== $dropped && empty( $wpdb->last_error ), 'seed-source-schema-v4-backfill-pending: could not remove the universal entry index.' );
		}

		$marker = serialize( array( 'schema_version' => 4, 'target_schema_version' => 4, 'status' => 'initializing' ) );
		$updated = $wpdb->update(
			$wpdb->options,
			array( 'option_value' => $marker, 'autoload' => 'no' ),
			array( 'option_name' => 'free_library_source_boundary_schema' ),
			array( '%s', '%s' ),
			array( '%s' )
		);
		self::require( 1 === $updated, "seed-source-schema-v4-{$stage}: could not install the exact v4 initializing marker." );

		$column = $wpdb->get_row( "SHOW COLUMNS FROM {$table} LIKE 'entry_fingerprint'", ARRAY_A );
		self::require( is_array( $column ) && 'YES' === strtoupper( (string) ( $column['Null'] ?? '' ) ), "seed-source-schema-v4-{$stage}: entry fingerprint is not nullable." );
		self::require( null === $wpdb->get_var( "SELECT entry_fingerprint FROM {$table} ORDER BY id ASC LIMIT 1" ), "seed-source-schema-v4-{$stage}: populated entry fingerprint was not cleared." );
		self::require( ( 'index_pending' === $stage ) === self::index_exists( $table, 'scan_entry' ), "seed-source-schema-v4-{$stage}: universal entry index does not match the intended stage." );
		self::require( 'partial' === Free_Library_Source_Boundary_Storage::inspect( 4 )['schema_state'], "seed-source-schema-v4-{$stage}: staged table is not classified as partial." );
		$row = self::source_boundary_option_row();
		self::require( is_array( $row ) && $marker === $row['option_value'], "seed-source-schema-v4-{$stage}: initializing marker readback did not match." );
	}

	private static function seed_source_boundary_v5_spool_prefix(): void {
		global $wpdb;
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), 'seed-source-schema-v5-spool-prefix: source-boundary table names are unavailable.' );
		self::require( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['source_scan_spools']}" ), 'seed-source-schema-v5-spool-prefix: the existing spool prefix must be empty.' );
		foreach ( array( 'source_scan_entry_analyses', 'source_scan_duplicate_candidates', 'source_import_reviews', 'source_import_review_entries', 'source_import_applications', 'direct_source_delivery_proofs', 'source_retention_cases', 'source_retention_evidence', 'source_retention_reviews', 'managed_blob_cleanup_requests', 'source_version_links', 'source_link_events', 'source_folders', 'source_proposals', 'source_proposal_objects', 'source_apply_reservations', 'source_ignores' ) as $analysis_table ) {
			$dropped = $wpdb->query( "DROP TABLE IF EXISTS {$tables[ $analysis_table ]}" );
			self::require( false !== $dropped && empty( $wpdb->last_error ), "seed-source-schema-v5-spool-prefix: could not remove the appended {$analysis_table} table." );
		}
		$dropped = $wpdb->query( "DROP TABLE IF EXISTS {$tables['source_scan_spool_entries']}" );
		self::require( false !== $dropped && empty( $wpdb->last_error ), 'seed-source-schema-v5-spool-prefix: could not remove the final spool table.' );
		$marker = serialize( array( 'schema_version' => 5, 'target_schema_version' => 5, 'status' => 'initializing' ) );
		$updated = $wpdb->update(
			$wpdb->options,
			array( 'option_value' => $marker, 'autoload' => 'no' ),
			array( 'option_name' => 'free_library_source_boundary_schema' ),
			array( '%s', '%s' ),
			array( '%s' )
		);
		self::require( 1 === $updated, 'seed-source-schema-v5-spool-prefix: could not install the exact v5 initializing marker.' );
		self::assert_source_boundary_v5_spool_prefix();
	}

	private static function assert_source_boundary_v5_spool_prefix(): void {
		global $wpdb;
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), 'assert-source-schema-v5-spool-prefix: source-boundary table names are unavailable.' );
		$schema = Free_Library_Source_Boundary_Storage::inspect();
		self::require( 'partial' === ( $schema['schema_state'] ?? null ), 'assert-source-schema-v5-spool-prefix: the missing final spool table must be classified as partial.' );
		self::require( 'ready' === ( $schema['tables']['source_scan_spools']['state'] ?? null ) && 'missing' === ( $schema['tables']['source_scan_spool_entries']['state'] ?? null ), 'assert-source-schema-v5-spool-prefix: the v5 spool tables are not an ordered one-table prefix.' );
		self::require( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['source_scan_spools']}" ), 'assert-source-schema-v5-spool-prefix: the present spool table must remain empty.' );
		$row = self::source_boundary_option_row();
		self::require( is_array( $row ) && serialize( array( 'schema_version' => 5, 'target_schema_version' => 5, 'status' => 'initializing' ) ) === $row['option_value'], 'assert-source-schema-v5-spool-prefix: initializing marker readback did not match.' );
	}

	private static function seed_source_boundary_v6_populated(): void {
		global $wpdb;
		self::seed_source_boundary( 6 );
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), 'seed-source-schema-v6-populated: source-boundary table names are unavailable.' );
		$timestamp = '2026-08-26 12:00:00';
		$inserted = $wpdb->insert(
			$tables['catalogue_sources'],
			array(
				'source_uuid'              => self::SOURCE_V6_SENTINEL_UUID,
				'source_type'              => 'local_mount',
				'label'                    => self::SOURCE_V6_SENTINEL_LABEL,
				'enabled'                  => 0,
				'configuration_ref'        => 'cfg_v1_v6_sentinel',
				'credential_ref'           => null,
				'configuration_generation' => 1,
				'readiness_state'          => 'disabled',
				'readiness_code'           => null,
				'cursor_ref'               => null,
				'cursor_fingerprint'       => null,
				'revision'                 => 1,
				'created_by'               => 1,
				'updated_by'               => 1,
				'created_at'               => $timestamp,
				'updated_at'               => $timestamp,
			),
			array( '%s', '%s', '%s', '%d', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%s' )
		);
		self::require( 1 === $inserted && empty( $wpdb->last_error ), 'seed-source-schema-v6-populated: could not insert the v6 predecessor sentinel.' );
		self::assert_source_boundary_v6_populated();
	}

	private static function assert_source_boundary_v6_populated(): void {
		global $wpdb;
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), 'assert-source-schema-v6-populated: source-boundary table names are unavailable.' );
		if ( self::source_table_exists_exact( $tables['source_retention_reviews'] ) ) {
			self::assert_source_boundary_schema( 13 );
		} else {
			self::assert_source_boundary_schema( 6 );
			foreach ( array( 'source_import_reviews', 'source_import_review_entries' ) as $logical_name ) {
				self::require( ! self::source_table_exists_exact( $tables[ $logical_name ] ), 'assert-source-schema-v6-populated: v7 review table exists before the append.' );
			}
		}
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT source_uuid, label, source_type, configuration_ref FROM {$tables['catalogue_sources']} WHERE source_uuid = %s LIMIT 1", self::SOURCE_V6_SENTINEL_UUID ),
			ARRAY_A
		);
		self::require(
			is_array( $row )
				&& self::SOURCE_V6_SENTINEL_UUID === ( $row['source_uuid'] ?? null )
				&& self::SOURCE_V6_SENTINEL_LABEL === ( $row['label'] ?? null )
				&& 'local_mount' === ( $row['source_type'] ?? null )
				&& 'cfg_v1_v6_sentinel' === ( $row['configuration_ref'] ?? null ),
			'assert-source-schema-v6-populated: v6 predecessor sentinel is missing or changed.'
		);
	}

	/**
	 * Seed one exact v7 review-table interruption or malformed surface over a
	 * clean v6 predecessor. The v6 rows are intentionally recreated for each
	 * case so every assertion is independent and deterministic.
	 */
	private static function seed_source_boundary_v7_prefix( string $stage ): void {
		global $wpdb;
		self::require( in_array( $stage, array( 'header', 'both', 'entry_only', 'nonempty_header', 'altered_header', 'altered_index', 'physical_name_collision', 'ready_missing_entry' ), true ), 'seed-source-schema-v7-prefix: unknown stage.' );
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), "seed-source-schema-v7-{$stage}: source-boundary table names are unavailable." );
		self::seed_source_boundary( 6 );
		$sql = Free_Library_Source_Boundary_Storage::schema_sql( 7 );
		self::require( is_array( $sql ), "seed-source-schema-v7-{$stage}: v7 schema SQL is unavailable." );
		if ( in_array( $stage, array( 'header', 'both', 'entry_only', 'nonempty_header', 'altered_header', 'altered_index', 'physical_name_collision', 'ready_missing_entry' ), true ) ) {
			self::create_source_boundary_v7_table( 'source_import_reviews', $sql, $stage );
		}
		if ( in_array( $stage, array( 'both', 'entry_only', 'nonempty_header', 'altered_header', 'altered_index', 'physical_name_collision' ), true ) ) {
			self::create_source_boundary_v7_table( 'source_import_review_entries', $sql, $stage );
		}
		if ( 'entry_only' === $stage ) {
			$dropped = $wpdb->query( "DROP TABLE IF EXISTS {$tables['source_import_reviews']}" );
			self::require( false !== $dropped && empty( $wpdb->last_error ), 'seed-source-schema-v7-entry-only: could not remove the review header table.' );
		}
		if ( 'nonempty_header' === $stage ) {
			self::insert_source_boundary_v7_review_sentinel( $tables['source_import_reviews'] );
		}
		if ( 'altered_header' === $stage ) {
			$altered = $wpdb->query( "ALTER TABLE {$tables['source_import_reviews']} MODIFY intent_fingerprint CHAR(63) NOT NULL" );
			self::require( false !== $altered && empty( $wpdb->last_error ), 'seed-source-schema-v7-altered-header: could not alter the review header column.' );
		}
		if ( 'altered_index' === $stage ) {
			$dropped = $wpdb->query( "ALTER TABLE {$tables['source_import_reviews']} DROP INDEX snapshot_fingerprint" );
			self::require( false !== $dropped && empty( $wpdb->last_error ), 'seed-source-schema-v7-altered-index: could not alter the review header index.' );
		}
		if ( 'physical_name_collision' === $stage ) {
			$long_review_entry_table = $wpdb->prefix . Free_Library_Source_Boundary_Storage::TABLE_PREFIX_SUFFIX . 'source_import_review_entries';
			$long_form_sql = str_replace( $tables['source_import_review_entries'], $long_review_entry_table, $sql['source_import_review_entries'] );
			dbDelta( $long_form_sql );
			self::require( self::source_table_exists_exact( $long_review_entry_table ), 'seed-source-schema-v7-physical-name-collision: could not create the stray long-form review-entry table.' );
		}
		if ( 'ready_missing_entry' === $stage ) {
			$marker_status = 'ready';
			$dropped = $wpdb->query( "DROP TABLE IF EXISTS {$tables['source_import_review_entries']}" );
			self::require( false !== $dropped && empty( $wpdb->last_error ), 'seed-source-schema-v7-ready-missing-entry: could not remove the review-entry table.' );
		} else {
			$marker_status = 'initializing';
		}
		self::set_source_boundary_marker( 7, $marker_status, "seed-source-schema-v7-{$stage}" );
		self::assert_source_boundary_v7_prefix( $stage );
	}

	private static function create_source_boundary_v7_table( string $logical_name, array $sql, string $stage ): void {
		if ( ! isset( $sql[ $logical_name ] ) ) {
			self::require( false, "seed-source-schema-v7-{$stage}: {$logical_name} DDL is unavailable." );
		}
		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}
		self::require( function_exists( 'dbDelta' ), "seed-source-schema-v7-{$stage}: dbDelta is unavailable." );
		dbDelta( $sql[ $logical_name ] );
	}

	private static function insert_source_boundary_v7_review_sentinel( string $table ): void {
		global $wpdb;
		$inserted = $wpdb->insert(
			$table,
			array(
				'review_uuid'                     => '00000000-0000-4000-8000-000000000007',
				'intent_fingerprint'              => str_repeat( '1', 64 ),
				'snapshot_fingerprint'            => str_repeat( '2', 64 ),
				'scan_id'                         => 7,
				'scan_ref'                        => 'scan_v1_fixture0007',
				'scan_fingerprint'                => str_repeat( '3', 64 ),
				'source_id'                       => 7,
				'source_configuration_generation' => 1,
				'analysis_contract_version'       => 1,
				'analysis_policy_fingerprint'     => str_repeat( '4', 64 ),
				'lifecycle_state'                 => 'reviewed',
				'revision'                        => 1,
				'entry_count'                     => 1,
				'created_by'                      => 1,
				'updated_by'                      => 1,
				'created_at'                      => '2026-08-26 12:00:00',
				'updated_at'                      => '2026-08-26 12:00:00',
			),
			array( '%s', '%s', '%s', '%d', '%s', '%s', '%d', '%d', '%d', '%s', '%s', '%d', '%d', '%d', '%d', '%s', '%s' )
		);
		self::require( 1 === $inserted && empty( $wpdb->last_error ), 'seed-source-schema-v7-nonempty-header: could not insert the nonempty review sentinel.' );
	}

	private static function set_source_boundary_marker( int $version, string $status, string $phase ): void {
		global $wpdb;
		$marker = serialize( array( 'schema_version' => $version, 'target_schema_version' => $version, 'status' => $status ) );
		$updated = $wpdb->update(
			$wpdb->options,
			array( 'option_value' => $marker, 'autoload' => 'no' ),
			array( 'option_name' => 'free_library_source_boundary_schema' ),
			array( '%s', '%s' ),
			array( '%s' )
		);
		self::require( false !== $updated && empty( $wpdb->last_error ), "{$phase}: could not install the exact v{$version} {$status} marker." );
		$row = self::source_boundary_option_row();
		self::require( is_array( $row ) && $marker === $row['option_value'] && in_array( strtolower( (string) $row['autoload'] ), array( 'no', 'off', 'auto-off' ), true ), "{$phase}: exact v{$version} {$status} marker readback failed." );
	}

	private static function assert_source_boundary_v7_prefix( string $stage ): void {
		global $wpdb;
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), "assert-source-schema-v7-{$stage}: source-boundary table names are unavailable." );
		$schema = Free_Library_Source_Boundary_Storage::inspect( 7 );
		$descriptor = Free_Library_Source_Boundary_Storage::schema_descriptor( 7 );
		self::require( is_array( $descriptor ) && array_keys( $descriptor['tables'] ) === array_keys( $schema['tables'] ), "assert-source-schema-v7-{$stage}: current table report shape changed." );
		$expected_extra_tables = 'physical_name_collision' === $stage ? array( 'source_import_review_entries' ) : array();
		self::require( $expected_extra_tables === $schema['extra_tables'] && array() === $schema['errors'], "assert-source-schema-v7-{$stage}: current schema has unexpected table or probe errors." );
		foreach ( array_slice( array_keys( $descriptor['tables'] ), 0, 13 ) as $logical_name ) {
			self::require( 'ready' === ( $schema['tables'][ $logical_name ]['state'] ?? null ), "assert-source-schema-v7-{$stage}: v6 predecessor table {$logical_name} is not exact." );
		}
		$expected_states = array(
			'source_import_reviews'       => in_array( $stage, array( 'entry_only' ), true ) ? 'missing' : ( in_array( $stage, array( 'altered_header', 'altered_index' ), true ) ? 'mismatch' : 'ready' ),
			'source_import_review_entries' => in_array( $stage, array( 'header', 'ready_missing_entry' ), true ) ? 'missing' : 'ready',
		);
		foreach ( $expected_states as $logical_name => $expected_state ) {
			self::require( $expected_state === ( $schema['tables'][ $logical_name ]['state'] ?? null ), "assert-source-schema-v7-{$stage}: {$logical_name} is not the expected {$expected_state} state." );
		}
		$expected_schema_state = in_array( $stage, array( 'both', 'nonempty_header' ), true ) ? 'ready' : 'partial';
		self::require( $expected_schema_state === ( $schema['schema_state'] ?? null ), "assert-source-schema-v7-{$stage}: current schema state is not {$expected_schema_state}." );
		$expected_status = 'ready_missing_entry' === $stage ? 'ready' : 'initializing';
		$row = self::source_boundary_option_row();
		self::require( is_array( $row ) && serialize( array( 'schema_version' => 7, 'target_schema_version' => 7, 'status' => $expected_status ) ) === $row['option_value'] && 'no' === $row['autoload'], "assert-source-schema-v7-{$stage}: marker changed or is not byte-exact." );
		self::require( ! self::source_table_exists_exact( $tables['source_import_applications'] ), "assert-source-schema-v7-{$stage}: v8 application table exists before the v8 append." );
		if ( self::source_table_exists_exact( $tables['source_import_reviews'] ) ) {
			$expected_header_count = 'nonempty_header' === $stage ? 1 : 0;
			self::require( $expected_header_count === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['source_import_reviews']}" ), "assert-source-schema-v7-{$stage}: review header row count changed." );
		}
		if ( self::source_table_exists_exact( $tables['source_import_review_entries'] ) ) {
			self::require( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['source_import_review_entries']}" ), "assert-source-schema-v7-{$stage}: review-entry row count changed." );
		}
		if ( 'altered_header' === $stage ) {
			$column = $wpdb->get_row( "SHOW COLUMNS FROM {$tables['source_import_reviews']} LIKE 'intent_fingerprint'", ARRAY_A );
			self::require( is_array( $column ) && 'char(63)' === strtolower( (string) ( $column['Type'] ?? '' ) ), 'assert-source-schema-v7-altered-header: altered column shape was repaired.' );
		}
		if ( 'altered_index' === $stage ) {
			self::require( ! self::index_exists( $tables['source_import_reviews'], 'snapshot_fingerprint' ), 'assert-source-schema-v7-altered-index: altered index shape was repaired.' );
		}
		if ( 'physical_name_collision' === $stage ) {
			$long_review_entry_table = $wpdb->prefix . Free_Library_Source_Boundary_Storage::TABLE_PREFIX_SUFFIX . 'source_import_review_entries';
			self::require( self::source_table_exists_exact( $long_review_entry_table ), 'assert-source-schema-v7-physical-name-collision: stray long-form review-entry table was removed.' );
		}
	}

	/**
	 * Seed a legitimate, populated v7 ready predecessor. The v8 append must
	 * preserve these review rows while creating only its own empty table.
	 */
	private static function seed_source_boundary_v7_ready_populated(): void {
		global $wpdb;
		self::seed_source_boundary( 7 );
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), 'seed-source-schema-v7-ready-populated: source-boundary table names are unavailable.' );
		self::insert_source_boundary_v7_review_sentinel( $tables['source_import_reviews'] );
		$review_id = (int) $wpdb->insert_id;
		$inserted = $wpdb->insert(
			$tables['source_import_review_entries'],
			array(
				'review_id'                          => $review_id,
				'ordinal'                            => 1,
				'scan_entry_id'                      => 7,
				'entry_fingerprint'                  => str_repeat( '5', 64 ),
				'source_object_id'                   => 7,
				'source_object_observation_revision' => 1,
				'entry_evidence_fingerprint'         => str_repeat( '6', 64 ),
				'analysis_id'                        => 7,
				'analysis_uuid'                      => '00000000-0000-4000-8000-000000000007',
				'analysis_evidence_fingerprint'      => str_repeat( '7', 64 ),
				'disposition'                        => 'eligible_for_import',
				'import_strategy'                    => 'copy_to_managed_blob',
				'entry_snapshot_fingerprint'         => str_repeat( '8', 64 ),
				'created_at'                         => '2026-08-27 12:00:00',
			),
			array( '%d', '%d', '%d', '%s', '%d', '%d', '%s', '%d', '%s', '%s', '%s', '%s', '%s' )
		);
		self::require( 1 === $inserted && empty( $wpdb->last_error ), 'seed-source-schema-v7-ready-populated: could not insert the review-entry sentinel.' );
		self::set_source_boundary_marker( 7, 'ready', 'seed-source-schema-v7-ready-populated' );
		self::assert_source_boundary_v7_ready_populated();
	}

	private static function assert_source_boundary_v7_ready_populated(): void {
		global $wpdb;
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), 'assert-source-schema-v7-ready-populated: source-boundary table names are unavailable.' );
		self::assert_source_boundary_schema( 7, 0, 7, false );
		self::require( ! self::source_table_exists_exact( $tables['source_import_applications'] ), 'assert-source-schema-v7-ready-populated: v8 application table exists before the append.' );
		self::require( 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['source_import_reviews']}" ), 'assert-source-schema-v7-ready-populated: review header sentinel is missing.' );
		self::require( 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['source_import_review_entries']}" ), 'assert-source-schema-v7-ready-populated: review-entry sentinel is missing.' );
	}

	/**
	 * Seed an exact v7-ready surface with the v8 table already present. This is
	 * out-of-order pre-marker drift and must remain entirely write-free.
	 */
	private static function seed_source_boundary_v7_premature_v8(): void {
		self::seed_source_boundary( 8 );
		global $wpdb;
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), 'seed-source-schema-v7-premature-v8: source-boundary table names are unavailable.' );
		self::insert_source_boundary_v7_review_sentinel( $tables['source_import_reviews'] );
		self::set_source_boundary_marker( 7, 'ready', 'seed-source-schema-v7-premature-v8' );
		self::assert_source_boundary_v7_premature_v8();
	}

	private static function assert_source_boundary_v7_premature_v8(): void {
		global $wpdb;
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), 'assert-source-schema-v7-premature-v8: source-boundary table names are unavailable.' );
		self::assert_source_boundary_schema( 8, 0, 7 );
		self::require( 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['source_import_reviews']}" ), 'assert-source-schema-v7-premature-v8: v7 review row changed.' );
		self::require( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['source_import_applications']}" ), 'assert-source-schema-v7-premature-v8: premature application table is not empty.' );
	}

	private static function seed_source_boundary_v8_initializing_absent(): void {
		self::seed_source_boundary( 7 );
		self::set_source_boundary_marker( 8, 'initializing', 'seed-source-schema-v8-initializing-absent' );
		self::assert_source_boundary_v8_initializing_absent();
	}

	private static function assert_source_boundary_v8_initializing_absent(): void {
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), 'assert-source-schema-v8-initializing-absent: source-boundary table names are unavailable.' );
		self::require( ! self::source_table_exists_exact( $tables['source_import_applications'] ), 'assert-source-schema-v8-initializing-absent: application table exists before resume.' );
		self::require( ! self::source_table_exists_exact( $tables['direct_source_delivery_proofs'] ), 'assert-source-schema-v8-initializing-absent: direct-source proof table exists before the v9 append.' );
		$schema = Free_Library_Source_Boundary_Storage::inspect( 8 );
		self::require( 'partial' === ( $schema['schema_state'] ?? null ) && 'missing' === ( $schema['tables']['source_import_applications']['state'] ?? null ), 'assert-source-schema-v8-initializing-absent: missing application table was not classified as an ordered partial suffix.' );
		$row = self::source_boundary_option_row();
		self::require( is_array( $row ) && serialize( array( 'schema_version' => 8, 'target_schema_version' => 8, 'status' => 'initializing' ) ) === $row['option_value'], 'assert-source-schema-v8-initializing-absent: marker changed before resume.' );
	}

	private static function seed_source_boundary_v8_initializing_empty(): void {
		self::seed_source_boundary( 8 );
		self::set_source_boundary_marker( 8, 'initializing', 'seed-source-schema-v8-initializing-empty' );
		self::assert_source_boundary_v8_initializing_empty();
	}

	private static function assert_source_boundary_v8_initializing_empty(): void {
		global $wpdb;
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), 'assert-source-schema-v8-initializing-empty: source-boundary table names are unavailable.' );
		self::require( ! self::source_table_exists_exact( $tables['direct_source_delivery_proofs'] ), 'assert-source-schema-v8-initializing-empty: direct-source proof table exists before the v9 append.' );
		$schema = Free_Library_Source_Boundary_Storage::inspect( 8 );
		self::require( 'ready' === ( $schema['schema_state'] ?? null ) && 'ready' === ( $schema['tables']['source_import_applications']['state'] ?? null ), 'assert-source-schema-v8-initializing-empty: exact application table shape is not ready.' );
		self::require( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['source_import_applications']}" ), 'assert-source-schema-v8-initializing-empty: application table is not empty.' );
		$row = self::source_boundary_option_row();
		self::require( is_array( $row ) && serialize( array( 'schema_version' => 8, 'target_schema_version' => 8, 'status' => 'initializing' ) ) === $row['option_value'], 'assert-source-schema-v8-initializing-empty: marker changed before resume.' );
	}

	private static function seed_source_boundary_v8_invalid( string $stage ): void {
		global $wpdb;
		self::require( in_array( $stage, array( 'nonempty', 'altered' ), true ), 'seed-source-schema-v8-invalid: unknown stage.' );
		self::seed_source_boundary( 8 );
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), "seed-source-schema-v8-{$stage}: source-boundary table names are unavailable." );
		if ( 'nonempty' === $stage ) {
			$inserted = $wpdb->insert(
				$tables['source_import_applications'],
				array(
					'application_uuid'         => '00000000-0000-4000-8000-000000000008',
					'application_fingerprint'  => str_repeat( '1', 64 ),
					'review_id'                => 7,
					'review_entry_id'          => 7,
					'target_item_id'           => 7,
					'target_item_version_id'   => 7,
					'actor_id'                 => 7,
					'strategy'                 => 'copy_to_managed_blob',
					'created_at'               => '2026-08-27 12:00:00',
					'updated_at'               => '2026-08-27 12:00:00',
					'prepared_at'              => '2026-08-27 12:00:00',
				),
				array( '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s' )
			);
			self::require( 1 === $inserted && empty( $wpdb->last_error ), 'seed-source-schema-v8-nonempty: could not insert the application sentinel.' );
		} else {
			$dropped = $wpdb->query( "ALTER TABLE {$tables['source_import_applications']} DROP INDEX recovery_state" );
			self::require( false !== $dropped && empty( $wpdb->last_error ), 'seed-source-schema-v8-altered: could not remove the recovery index.' );
		}
		self::set_source_boundary_marker( 8, 'initializing', "seed-source-schema-v8-{$stage}" );
		self::assert_source_boundary_v8_invalid( $stage );
	}

	private static function assert_source_boundary_v8_invalid( string $stage ): void {
		global $wpdb;
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), "assert-source-schema-v8-{$stage}: source-boundary table names are unavailable." );
		self::require( ! self::source_table_exists_exact( $tables['direct_source_delivery_proofs'] ), "assert-source-schema-v8-{$stage}: direct-source proof table exists before the v9 append." );
		$schema = Free_Library_Source_Boundary_Storage::inspect( 8 );
		self::require( ( 'nonempty' === $stage ? 'ready' : 'partial' ) === ( $schema['schema_state'] ?? null ), "assert-source-schema-v8-{$stage}: invalid application table is not classified as expected." );
		$row = self::source_boundary_option_row();
		self::require( is_array( $row ) && serialize( array( 'schema_version' => 8, 'target_schema_version' => 8, 'status' => 'initializing' ) ) === $row['option_value'], "assert-source-schema-v8-{$stage}: marker changed before apply." );
		if ( 'nonempty' === $stage ) {
			self::require( 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['source_import_applications']}" ), 'assert-source-schema-v8-nonempty: application row changed before apply.' );
		} else {
			self::require( ! self::index_exists( $tables['source_import_applications'], 'recovery_state' ), 'assert-source-schema-v8-altered: altered index was unexpectedly restored.' );
		}
	}

	private static function assert_source_boundary_v8_ready_populated(): void {
		global $wpdb;
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), 'assert-source-schema-v8-ready-populated: source-boundary table names are unavailable.' );
		self::assert_source_boundary_schema( 8 );
		self::require( 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['source_import_reviews']}" ), 'assert-source-schema-v8-ready-populated: v7 review header was not preserved.' );
		self::require( 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['source_import_review_entries']}" ), 'assert-source-schema-v8-ready-populated: v7 review entry was not preserved.' );
	}

	/**
	 * Seed an exact populated v8 predecessor. The application row is
	 * intentionally retained while the v9 proof sidecar is appended.
	 */
	private static function seed_source_boundary_v8_ready_populated(): void {
		global $wpdb;
		self::seed_source_boundary( 8 );
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), 'seed-source-schema-v8-ready-populated: source-boundary table names are unavailable.' );
		$inserted = $wpdb->insert(
			$tables['source_import_applications'],
			array(
				'application_uuid'         => '00000000-0000-4000-8000-000000000008',
				'application_fingerprint'  => str_repeat( '1', 64 ),
				'review_id'                => 7,
				'review_entry_id'          => 7,
				'target_item_id'           => 7,
				'target_item_version_id'   => 7,
				'actor_id'                 => 7,
				'strategy'                 => 'copy_to_managed_blob',
				'created_at'               => '2026-08-27 12:00:00',
				'updated_at'               => '2026-08-27 12:00:00',
				'prepared_at'              => '2026-08-27 12:00:00',
			),
			array( '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s' )
		);
		self::require( 1 === $inserted && empty( $wpdb->last_error ), 'seed-source-schema-v8-ready-populated: could not insert the application sentinel.' );
		self::set_source_boundary_marker( 8, 'ready', 'seed-source-schema-v8-ready-populated' );
		self::assert_source_boundary_v8_application_populated();
	}

	private static function assert_source_boundary_v8_application_populated(): void {
		global $wpdb;
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), 'assert-source-schema-v8-ready-populated: source-boundary table names are unavailable.' );
		self::assert_source_boundary_schema( 8, 0, 8, true, false );
		$row = $wpdb->get_row( "SELECT application_uuid, application_fingerprint, review_id, review_entry_id, target_item_id, target_item_version_id, actor_id, strategy, created_at, updated_at, prepared_at FROM {$tables['source_import_applications']} ORDER BY id ASC LIMIT 1", ARRAY_A );
		self::require(
			is_array( $row )
				&& '00000000-0000-4000-8000-000000000008' === (string) ( $row['application_uuid'] ?? '' )
				&& str_repeat( '1', 64 ) === (string) ( $row['application_fingerprint'] ?? '' )
				&& 7 === (int) ( $row['review_id'] ?? 0 )
				&& 7 === (int) ( $row['review_entry_id'] ?? 0 )
				&& 7 === (int) ( $row['target_item_id'] ?? 0 )
				&& 7 === (int) ( $row['target_item_version_id'] ?? 0 )
				&& 7 === (int) ( $row['actor_id'] ?? 0 )
				&& 'copy_to_managed_blob' === (string) ( $row['strategy'] ?? '' )
				&& '2026-08-27 12:00:00' === (string) ( $row['created_at'] ?? '' )
				&& '2026-08-27 12:00:00' === (string) ( $row['updated_at'] ?? '' )
				&& '2026-08-27 12:00:00' === (string) ( $row['prepared_at'] ?? '' ),
			'assert-source-schema-v8-ready-populated: application sentinel is missing or changed.'
		);
		self::require( ! self::source_table_exists_exact( $tables['direct_source_delivery_proofs'] ), 'assert-source-schema-v8-ready-populated: v9 direct-source proof table exists before the append.' );
	}

	private static function seed_source_boundary_v9_initializing( string $stage ): void {
		self::require( in_array( $stage, array( 'absent', 'empty' ), true ), 'seed-source-schema-v9-initializing: unknown stage.' );
		self::seed_source_boundary( 8 );
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), "seed-source-schema-v9-initializing-{$stage}: source-boundary table names are unavailable." );
		if ( 'empty' === $stage ) {
			self::create_source_boundary_v9_table( $tables );
		}
		self::set_source_boundary_marker( 9, 'initializing', "seed-source-schema-v9-initializing-{$stage}" );
		self::assert_source_boundary_v9_initializing( $stage );
	}

	private static function assert_source_boundary_v9_initializing( string $stage ): void {
		global $wpdb;
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), "assert-source-schema-v9-initializing-{$stage}: source-boundary table names are unavailable." );
		$schema = Free_Library_Source_Boundary_Storage::inspect( 9 );
		$expected_state = 'absent' === $stage ? 'missing' : 'ready';
		self::require( $expected_state === ( $schema['tables']['direct_source_delivery_proofs']['state'] ?? null ), "assert-source-schema-v9-initializing-{$stage}: direct-source proof table is not {$expected_state}." );
		self::require( 'absent' === $stage ? 'partial' === ( $schema['schema_state'] ?? null ) : 'ready' === ( $schema['schema_state'] ?? null ), "assert-source-schema-v9-initializing-{$stage}: v9 schema state is unexpected." );
		self::require( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['source_import_applications']}" ), "assert-source-schema-v9-initializing-{$stage}: v8 application table changed before v9 completion." );
		if ( 'empty' === $stage ) {
			self::require( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['direct_source_delivery_proofs']}" ), 'assert-source-schema-v9-initializing-empty: direct-source proof table is not empty.' );
		}
		$row = self::source_boundary_option_row();
		self::require( is_array( $row ) && serialize( array( 'schema_version' => 9, 'target_schema_version' => 9, 'status' => 'initializing' ) ) === $row['option_value'], "assert-source-schema-v9-initializing-{$stage}: marker changed before resume." );
	}

	private static function create_source_boundary_v9_table( array $tables ): void {
		global $wpdb;
		$sql = Free_Library_Source_Boundary_Storage::schema_sql( 9 );
		self::require( is_array( $sql ) && isset( $sql['direct_source_delivery_proofs'] ), 'seed-source-schema-v9: proof-table DDL is unavailable.' );
		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}
		self::require( function_exists( 'dbDelta' ), 'seed-source-schema-v9: dbDelta is unavailable.' );
		dbDelta( $sql['direct_source_delivery_proofs'] );
		self::require( self::source_table_exists_exact( $tables['direct_source_delivery_proofs'] ), 'seed-source-schema-v9: proof table was not created.' );
	}

	private static function seed_source_boundary_v9_invalid( string $stage ): void {
		global $wpdb;
		self::require( in_array( $stage, array( 'nonempty', 'altered' ), true ), 'seed-source-schema-v9-invalid: unknown stage.' );
		self::seed_source_boundary( 8 );
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), "seed-source-schema-v9-{$stage}: source-boundary table names are unavailable." );
		self::create_source_boundary_v9_table( $tables );
		if ( 'nonempty' === $stage ) {
			self::insert_source_boundary_v9_proof_sentinel( $tables['direct_source_delivery_proofs'] );
		} else {
			$altered = $wpdb->query( "ALTER TABLE {$tables['direct_source_delivery_proofs']} MODIFY proof_fingerprint CHAR(63) NOT NULL" );
			self::require( false !== $altered && empty( $wpdb->last_error ), 'seed-source-schema-v9-altered: could not alter the proof fingerprint column.' );
			$dropped = $wpdb->query( "ALTER TABLE {$tables['direct_source_delivery_proofs']} DROP INDEX source_observation" );
			self::require( false !== $dropped && empty( $wpdb->last_error ), 'seed-source-schema-v9-altered: could not remove the proof observation index.' );
		}
		self::set_source_boundary_marker( 9, 'initializing', "seed-source-schema-v9-{$stage}" );
		self::assert_source_boundary_v9_invalid( $stage );
	}

	private static function insert_source_boundary_v9_proof_sentinel( string $table ): void {
		global $wpdb;
		$inserted = $wpdb->insert(
			$table,
			array(
				'binding_uuid'                       => '00000000-0000-4000-8000-000000000009',
				'proof_contract_version'             => 1,
				'binding_revision'                   => 1,
				'binding_fingerprint'                => str_repeat( '1', 64 ),
				'source_object_uuid'                 => '00000000-0000-4000-8000-000000000004',
				'source_configuration_generation'    => 1,
				'source_object_observation_revision' => 1,
				'expected_size_bytes'                => 123,
				'expected_etag_fingerprint'          => str_repeat( '2', 64 ),
				'admission_fingerprint'              => str_repeat( '3', 64 ),
				'proof_fingerprint'                  => str_repeat( '4', 64 ),
				'created_by'                         => 1,
				'created_at'                         => '2026-08-28 12:00:00',
			),
			array( '%s', '%d', '%d', '%s', '%s', '%d', '%d', '%d', '%s', '%s', '%s', '%d', '%s' )
		);
		self::require( 1 === $inserted && empty( $wpdb->last_error ), 'seed-source-schema-v9-nonempty: could not insert the proof sentinel.' );
	}

	private static function assert_source_boundary_v9_invalid( string $stage ): void {
		global $wpdb;
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), "assert-source-schema-v9-{$stage}: source-boundary table names are unavailable." );
		$schema = Free_Library_Source_Boundary_Storage::inspect( 9 );
		self::require( ( 'nonempty' === $stage ? 'ready' : 'partial' ) === ( $schema['schema_state'] ?? null ), "assert-source-schema-v9-{$stage}: invalid proof table is not classified as expected." );
		$row = self::source_boundary_option_row();
		self::require( is_array( $row ) && serialize( array( 'schema_version' => 9, 'target_schema_version' => 9, 'status' => 'initializing' ) ) === $row['option_value'], "assert-source-schema-v9-{$stage}: marker changed before apply." );
		if ( 'nonempty' === $stage ) {
			self::require( 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['direct_source_delivery_proofs']}" ), 'assert-source-schema-v9-nonempty: proof row changed before apply.' );
		} else {
			self::require( ! self::index_exists( $tables['direct_source_delivery_proofs'], 'source_observation' ), 'assert-source-schema-v9-altered: altered proof index was unexpectedly restored.' );
			$column = $wpdb->get_row( "SHOW COLUMNS FROM {$tables['direct_source_delivery_proofs']} LIKE 'proof_fingerprint'", ARRAY_A );
			self::require( is_array( $column ) && 'char(63)' === strtolower( (string) ( $column['Type'] ?? '' ) ), 'assert-source-schema-v9-altered: altered proof column was unexpectedly restored.' );
		}
	}

	private static function seed_source_boundary_v8_premature_v9(): void {
		self::seed_source_boundary( 8 );
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), 'seed-source-schema-v8-premature-v9: source-boundary table names are unavailable.' );
		self::create_source_boundary_v9_table( $tables );
		self::set_source_boundary_marker( 8, 'ready', 'seed-source-schema-v8-premature-v9' );
		self::assert_source_boundary_v8_premature_v9();
	}

	private static function assert_source_boundary_v8_premature_v9(): void {
		global $wpdb;
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), 'assert-source-schema-v8-premature-v9: source-boundary table names are unavailable.' );
		$schema = Free_Library_Source_Boundary_Storage::inspect( 9 );
		self::require( 'ready' === ( $schema['schema_state'] ?? null ) && array() === ( $schema['extra_tables'] ?? array() ), 'assert-source-schema-v8-premature-v9: premature proof table did not form an exact v9 surface.' );
		self::require( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['direct_source_delivery_proofs']}" ), 'assert-source-schema-v8-premature-v9: premature proof table is not empty.' );
		$row = self::source_boundary_option_row();
		self::require( is_array( $row ) && serialize( array( 'schema_version' => 8, 'target_schema_version' => 8, 'status' => 'ready' ) ) === $row['option_value'], 'assert-source-schema-v8-premature-v9: v8 ready marker changed before apply.' );
	}

	private static function assert_source_boundary_v9_ready_populated(): void {
		global $wpdb;
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), 'assert-source-schema-v9-ready-populated: source-boundary table names are unavailable.' );
		self::assert_source_boundary_schema( 13, 0, null, true, false, true );
		self::require( 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['source_import_applications']}" ), 'assert-source-schema-v9-ready-populated: v8 application sentinel was not preserved.' );
		self::require( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['direct_source_delivery_proofs']}" ), 'assert-source-schema-v9-ready-populated: proof table is not empty.' );
	}

	private static function assert_source_boundary_v9_ready_from_v7(): void {
		global $wpdb;
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), 'assert-source-schema-v9-ready-from-v7: source-boundary table names are unavailable.' );
		self::assert_source_boundary_schema( 13, 0, null, false );
		self::require( 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['source_import_reviews']}" ), 'assert-source-schema-v9-ready-from-v7: v7 review header was not preserved.' );
		self::require( 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['source_import_review_entries']}" ), 'assert-source-schema-v9-ready-from-v7: v7 review entry was not preserved.' );
	}

	/** A populated exact v9 predecessor must survive the retention append verbatim. */
	private static function seed_source_boundary_v9_ready_populated_retention(): void {
		self::seed_source_boundary_v8_ready_populated();
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), 'seed-source-schema-v9-ready-populated-retention: source-boundary table names are unavailable.' );
		self::create_source_boundary_v9_table( $tables );
		self::insert_source_boundary_v9_proof_sentinel( $tables['direct_source_delivery_proofs'] );
		self::set_source_boundary_marker( 9, 'ready', 'seed-source-schema-v9-ready-populated-retention' );
		self::assert_source_boundary_schema( 9, 0, 9, true, false, false );
	}

	private static function assert_source_boundary_v10_ready_populated_retention(): void {
		global $wpdb;
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), 'assert-source-schema-v10-ready-populated-retention: source-boundary table names are unavailable.' );
		self::assert_source_boundary_schema( 13, 0, 13, true, false, false );
		$application = $wpdb->get_row( "SELECT application_uuid, application_fingerprint FROM {$tables['source_import_applications']} ORDER BY id ASC LIMIT 1", ARRAY_A );
		$proof = $wpdb->get_row( "SELECT binding_uuid, proof_fingerprint FROM {$tables['direct_source_delivery_proofs']} ORDER BY id ASC LIMIT 1", ARRAY_A );
		self::require( is_array( $application ) && '00000000-0000-4000-8000-000000000008' === (string) ( $application['application_uuid'] ?? '' ) && str_repeat( '1', 64 ) === (string) ( $application['application_fingerprint'] ?? '' ), 'assert-source-schema-v10-ready-populated-retention: v9 application sentinel was not preserved.' );
		self::require( is_array( $proof ) && '00000000-0000-4000-8000-000000000009' === (string) ( $proof['binding_uuid'] ?? '' ) && str_repeat( '4', 64 ) === (string) ( $proof['proof_fingerprint'] ?? '' ), 'assert-source-schema-v10-ready-populated-retention: v9 direct-proof sentinel was not preserved.' );
	}

	private static function create_source_boundary_v10_prefix( array $tables, string $stage ): void {
		$stages = array(
			'cases' => array( 'source_retention_cases' ),
			'evidence' => array( 'source_retention_cases', 'source_retention_evidence' ),
			'reviews' => array( 'source_retention_cases', 'source_retention_evidence', 'source_retention_reviews' ),
		);
		self::require( isset( $stages[ $stage ] ), 'seed-source-schema-v10: unknown retention prefix.' );
		$sql = Free_Library_Source_Boundary_Storage::schema_sql( 10 );
		self::require( is_array( $sql ), 'seed-source-schema-v10: retention DDL is unavailable.' );
		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}
		foreach ( $stages[ $stage ] as $logical_name ) {
			self::require( isset( $sql[ $logical_name ] ), "seed-source-schema-v10: {$logical_name} DDL is unavailable." );
			dbDelta( $sql[ $logical_name ] );
			self::require( self::source_table_exists_exact( $tables[ $logical_name ] ), "seed-source-schema-v10: {$logical_name} was not created." );
		}
	}

	private static function seed_source_boundary_v10_initializing( string $stage ): void {
		self::seed_source_boundary( 9 );
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), "seed-source-schema-v10-initializing-{$stage}: source-boundary table names are unavailable." );
		self::create_source_boundary_v10_prefix( $tables, $stage );
		self::set_source_boundary_marker( 10, 'initializing', "seed-source-schema-v10-initializing-{$stage}" );
		self::assert_source_boundary_v10_initializing( $stage );
	}

	private static function assert_source_boundary_v10_initializing( string $stage ): void {
		global $wpdb;
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), "assert-source-schema-v10-initializing-{$stage}: source-boundary table names are unavailable." );
		$prefixes = array( 'cases' => 1, 'evidence' => 2, 'reviews' => 3 );
		self::require( isset( $prefixes[ $stage ] ), 'assert-source-schema-v10-initializing: unknown retention prefix.' );
		$logical_names = array( 'source_retention_cases', 'source_retention_evidence', 'source_retention_reviews' );
		foreach ( $logical_names as $index => $logical_name ) {
			self::require( ( $index < $prefixes[ $stage ] ) === self::source_table_exists_exact( $tables[ $logical_name ] ), "assert-source-schema-v10-initializing-{$stage}: {$logical_name} prefix state drifted." );
			if ( $index < $prefixes[ $stage ] ) {
				self::require( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables[$logical_name]}" ), "assert-source-schema-v10-initializing-{$stage}: {$logical_name} is not empty." );
			}
		}
		$row = self::source_boundary_option_row();
		self::require( is_array( $row ) && serialize( array( 'schema_version' => 10, 'target_schema_version' => 10, 'status' => 'initializing' ) ) === $row['option_value'], "assert-source-schema-v10-initializing-{$stage}: marker changed before resume." );
	}

	private static function insert_source_boundary_v10_case_sentinel( string $table ): void {
		global $wpdb;
		$inserted = $wpdb->insert(
			$table,
			array(
				'case_uuid' => '00000000-0000-4000-8000-000000000010',
				'case_fingerprint' => str_repeat( 'a', 64 ),
				'binding_uuid' => '00000000-0000-4000-8000-000000000009',
				'source_object_uuid' => '00000000-0000-4000-8000-000000000004',
				'source_configuration_generation' => 1,
				'opening_binding_revision' => 1,
				'opening_binding_fingerprint' => str_repeat( 'b', 64 ),
				'created_at' => '2026-08-29 12:00:00',
				'updated_at' => '2026-08-29 12:00:00',
			),
			array( '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s' )
		);
		self::require( 1 === $inserted && empty( $wpdb->last_error ), 'seed-source-schema-v10-nonempty-cases: could not insert the retention-case sentinel.' );
	}

	private static function seed_source_boundary_v10_invalid( string $stage ): void {
		global $wpdb;
		self::require( in_array( $stage, array( 'nonempty-cases', 'altered-evidence', 'later-only', 'premature' ), true ), 'seed-source-schema-v10: unknown invalid state.' );
		self::seed_source_boundary( 9 );
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), "seed-source-schema-v10-{$stage}: source-boundary table names are unavailable." );
		if ( 'nonempty-cases' === $stage ) {
			self::create_source_boundary_v10_prefix( $tables, 'cases' );
			self::insert_source_boundary_v10_case_sentinel( $tables['source_retention_cases'] );
			self::set_source_boundary_marker( 10, 'initializing', "seed-source-schema-v10-{$stage}" );
		} elseif ( 'altered-evidence' === $stage ) {
			self::create_source_boundary_v10_prefix( $tables, 'evidence' );
			$altered = $wpdb->query( "ALTER TABLE {$tables['source_retention_evidence']} MODIFY evidence_fingerprint CHAR(63) NOT NULL" );
			self::require( false !== $altered && empty( $wpdb->last_error ), 'seed-source-schema-v10-altered-evidence: could not alter the evidence fingerprint column.' );
			self::set_source_boundary_marker( 10, 'initializing', "seed-source-schema-v10-{$stage}" );
		} elseif ( 'later-only' === $stage ) {
			$sql = Free_Library_Source_Boundary_Storage::schema_sql( 10 );
			if ( ! function_exists( 'dbDelta' ) ) {
				require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			}
			dbDelta( $sql['source_retention_reviews'] );
			self::require( self::source_table_exists_exact( $tables['source_retention_reviews'] ), 'seed-source-schema-v10-later-only: later retention review table was not created.' );
			self::set_source_boundary_marker( 10, 'initializing', "seed-source-schema-v10-{$stage}" );
		} else {
			self::create_source_boundary_v10_prefix( $tables, 'cases' );
			self::set_source_boundary_marker( 9, 'ready', "seed-source-schema-v10-{$stage}" );
		}
		self::assert_source_boundary_v10_invalid( $stage );
	}

	private static function assert_source_boundary_v10_invalid( string $stage ): void {
		global $wpdb;
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), "assert-source-schema-v10-{$stage}: source-boundary table names are unavailable." );
		$marker_version = 'premature' === $stage ? 9 : 10;
		$marker_status = 'premature' === $stage ? 'ready' : 'initializing';
		$row = self::source_boundary_option_row();
		self::require( is_array( $row ) && serialize( array( 'schema_version' => $marker_version, 'target_schema_version' => $marker_version, 'status' => $marker_status ) ) === $row['option_value'], "assert-source-schema-v10-{$stage}: marker changed before rejected apply." );
		if ( 'nonempty-cases' === $stage ) {
			self::require( 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['source_retention_cases']}" ), 'assert-source-schema-v10-nonempty-cases: sentinel row changed.' );
		} elseif ( 'altered-evidence' === $stage ) {
			$column = $wpdb->get_row( "SHOW COLUMNS FROM {$tables['source_retention_evidence']} LIKE 'evidence_fingerprint'", ARRAY_A );
			self::require( is_array( $column ) && 'char(63)' === strtolower( (string) ( $column['Type'] ?? '' ) ), 'assert-source-schema-v10-altered-evidence: altered column was unexpectedly restored.' );
		} elseif ( 'later-only' === $stage ) {
			self::require( ! self::source_table_exists_exact( $tables['source_retention_cases'] ) && ! self::source_table_exists_exact( $tables['source_retention_evidence'] ) && self::source_table_exists_exact( $tables['source_retention_reviews'] ), 'assert-source-schema-v10-later-only: out-of-order retention table state changed.' );
		} else {
			self::require( self::source_table_exists_exact( $tables['source_retention_cases'] ) && ! self::source_table_exists_exact( $tables['source_retention_evidence'] ) && ! self::source_table_exists_exact( $tables['source_retention_reviews'] ), 'assert-source-schema-v10-premature: v9-ready premature case table changed.' );
		}
	}

	private static function assert_source_boundary_partial( int $version ): void {
		$row = self::source_boundary_option_row();
		self::require( 'partial' === Free_Library_Source_Boundary_Storage::inspect( $version )['schema_state'], "source-boundary schema v{$version} partial fixture must be classified as partial." );
		self::require( is_array( $row ) && serialize( array( 'schema_version' => $version, 'target_schema_version' => $version, 'status' => 'initializing' ) ) === $row['option_value'], "source-boundary schema v{$version} partial fixture must retain its initializing marker." );
	}

	private static function assert_source_boundary_absent( string $phase ): void {
		self::require( class_exists( 'Free_Library_Source_Boundary_Storage' ), "{$phase}: source-boundary storage contract is unavailable." );
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		self::require( is_array( $tables ), "{$phase}: source-boundary table names are unavailable." );
		foreach ( $tables as $logical_name => $table ) {
			self::require( ! self::source_table_exists_exact( $table ), "{$phase}: source-boundary table {$logical_name} exists before explicit apply or after restore." );
		}
		$row = self::source_boundary_option_row();
		self::require( null === $row, "{$phase}: source-boundary schema marker exists before explicit apply or after restore." );
	}

	private static function assert_source_boundary_schema( int $version = 2, int $expected_scan_rows = 0, ?int $marker_version = null, bool $require_v7_empty = true, bool $require_v8_empty = true, bool $require_v9_empty = true ): void {
		global $wpdb;
		$marker_version = null === $marker_version ? $version : $marker_version;
		self::require( class_exists( 'Free_Library_Source_Boundary_Storage' ), 'post-apply: source-boundary storage contract is unavailable.' );
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		$descriptor = Free_Library_Source_Boundary_Storage::schema_descriptor( $version );
		self::require( is_array( $tables ) && is_array( $descriptor ), 'post-apply: source-boundary schema descriptor is unavailable.' );
		self::require( $version === (int) $descriptor['schema_version'], "post-apply: source-boundary schema descriptor is not schema v{$version}." );
		if ( 1 === $version ) {
			foreach ( array_diff_key( $tables, $descriptor['tables'] ) as $logical_name => $table ) {
				self::require( ! self::source_table_exists_exact( $table ), "post-apply: appended source-boundary table {$logical_name} must be absent from the seeded schema-v{$version} checkpoint." );
			}
		}

		foreach ( $descriptor['tables'] as $logical_name => $expected ) {
			self::require( isset( $tables[ $logical_name ] ), "post-apply: source-boundary table {$logical_name} is not named by the descriptor." );
			$table = $tables[ $logical_name ];
			self::require( self::source_table_exists_exact( $table ), "post-apply: source-boundary table {$logical_name} is missing." );
			self::require( 'innodb' === strtolower( self::table_engine( $table ) ), "post-apply: source-boundary table {$logical_name} is not using InnoDB." );

			$column_rows = $wpdb->get_results( "SHOW COLUMNS FROM {$table}", ARRAY_A );
			self::require( is_array( $column_rows ), "post-apply: source-boundary columns for {$logical_name} could not be inspected." );
			$actual_columns = array_map( static function( array $row ): string {
				return (string) ( $row['Field'] ?? '' );
			}, $column_rows );
			$expected_columns = array_keys( $expected['columns'] );
			// A historical checkpoint is proved against its own descriptor; the
			// v12 evidence columns are appended to two retained relations and
			// are tolerated only as the exact known suffix.
			$v12_added_columns = 'source_objects' === $logical_name ? array( 'provider_file_id', 'local_identity', 'sample_fingerprint' ) : ( 'source_scan_sessions' === $logical_name ? array( 'active_source_id' ) : array() );
			if ( 12 > $version && array() !== $v12_added_columns && $v12_added_columns === array_slice( $actual_columns, -count( $v12_added_columns ) ) ) {
				$actual_columns = array_slice( $actual_columns, 0, -count( $v12_added_columns ) );
			}
			self::require( $expected_columns === $actual_columns, "post-apply: source-boundary columns for {$logical_name} do not exactly match schema v{$version}." );
			if ( 3 <= $version && 'source_objects' === $logical_name ) {
				$actual_types = array();
				foreach ( $column_rows as $column_row ) {
					$actual_types[ (string) ( $column_row['Field'] ?? '' ) ] = strtolower( (string) ( $column_row['Type'] ?? '' ) );
				}
				self::require( 'varbinary(4096)' === ( $actual_types['locator_ref'] ?? null ), "post-apply: schema v{$version} locator_ref must be VARBINARY(4096)." );
				self::require( 'varbinary(764)' === ( $actual_types['display_name'] ?? null ), "post-apply: schema v{$version} display_name must be VARBINARY(764)." );
			}

			$index_rows = $wpdb->get_results( "SHOW INDEX FROM {$table}", ARRAY_A );
			self::require( is_array( $index_rows ), "post-apply: source-boundary indexes for {$logical_name} could not be inspected." );
			$actual_indexes = array_values( array_unique( array_map( static function( array $row ): string {
				return (string) ( $row['Key_name'] ?? '' );
			}, $index_rows ) ) );
			$expected_indexes = array_keys( $expected['indexes'] );
			$v12_added_indexes = 'source_objects' === $logical_name ? array( 'source_provider_file', 'source_local_identity', 'source_size_sample' ) : ( 'source_scan_sessions' === $logical_name ? array( 'active_source' ) : array() );
			if ( 12 > $version && array() !== $v12_added_indexes ) {
				$actual_indexes = array_values( array_diff( $actual_indexes, $v12_added_indexes ) );
			}
			sort( $actual_indexes );
			$sorted_expected_indexes = $expected_indexes;
			sort( $sorted_expected_indexes );
			self::require( $sorted_expected_indexes === $actual_indexes, "post-apply: source-boundary indexes for {$logical_name} do not exactly match schema v{$version}." );
			foreach ( $expected['indexes'] as $index => $index_definition ) {
				self::require(
					self::index_matches( $table, $index, $index_definition['columns'], (bool) $index_definition['unique'] ),
					"post-apply: source-boundary index {$logical_name}.{$index} does not match schema v{$version}."
				);
			}
			if ( 3 <= $version && in_array( $logical_name, array( 'source_scan_sessions', 'source_scan_entries' ), true ) ) {
				self::require( $expected_scan_rows === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ), "post-apply: schema v{$version} {$logical_name} has an unexpected row count." );
			}
			if ( 5 === $version && in_array( $logical_name, array( 'source_scan_spools', 'source_scan_spool_entries' ), true ) ) {
				self::require( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ), "post-apply: schema v5 {$logical_name} must remain empty before a spool writer exists." );
			}
			if ( 6 === $version && in_array( $logical_name, array( 'source_scan_entry_analyses', 'source_scan_duplicate_candidates' ), true ) ) {
				self::require( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ), "post-apply: schema v6 {$logical_name} must remain empty before an analysis writer exists." );
			}
			if ( 7 === $version && $require_v7_empty && in_array( $logical_name, array( 'source_import_reviews', 'source_import_review_entries' ), true ) ) {
				self::require( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ), "post-apply: schema v7 {$logical_name} must remain empty before a review writer exists." );
			}
			if ( 8 <= $version && $require_v8_empty && 'source_import_applications' === $logical_name ) {
				self::require( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ), 'post-apply: schema v8 application table must remain empty before an application writer exists.' );
			}
			if ( 9 <= $version && $require_v9_empty && 'direct_source_delivery_proofs' === $logical_name ) {
				self::require( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ), 'post-apply: schema v9 direct-source proof table must remain empty before a proof writer exists.' );
			}
		}
		if ( 5 === $version ) {
			self::require( 11 === count( $descriptor['tables'] ) && array_keys( $descriptor['tables'] ) === array_slice( array_keys( $tables ), 0, 11 ), 'post-apply: source-boundary schema must expose exactly eleven canonical v5 tables.' );
		}
		if ( 6 === $version ) {
			self::require( 13 === count( $descriptor['tables'] ), 'post-apply: source-boundary schema v6 descriptor must expose exactly thirteen canonical tables.' );
		}
		if ( 7 === $version ) {
			self::require( 15 === count( $descriptor['tables'] ) && array_keys( $descriptor['tables'] ) === array_slice( array_keys( $tables ), 0, 15 ), 'post-apply: source-boundary schema must expose exactly fifteen canonical v7 tables.' );
		}
		if ( 8 === $version ) {
			self::require( 16 === count( $descriptor['tables'] ) && array_keys( $descriptor['tables'] ) === array_slice( array_keys( $tables ), 0, 16 ), 'post-apply: source-boundary schema v8 descriptor must expose exactly sixteen canonical tables before the v9 append.' );
			self::require( ! self::source_table_exists_exact( $tables['direct_source_delivery_proofs'] ), 'post-apply: source-boundary v8 predecessor must not contain the v9 direct-source proof table.' );
			self::require( str_ends_with( $tables['source_import_applications'], '_free_library_source_import_application' ), 'post-apply: application table must retain the singular physical suffix.' );
			$actor_column = $wpdb->get_row( "SHOW COLUMNS FROM {$tables['source_import_applications']} LIKE 'actor_id'", ARRAY_A );
			$actor_type = preg_replace( '/\(\d+\)/', '', strtolower( (string) ( $actor_column['Type'] ?? '' ) ) );
			self::require( is_array( $actor_column ) && 'NO' === strtoupper( (string) ( $actor_column['Null'] ?? '' ) ) && 'bigint unsigned' === $actor_type, 'post-apply: application actor_id must remain a non-null BIGINT UNSIGNED column.' );
		}
		if ( 9 === $version ) {
			self::require( 17 === count( $descriptor['tables'] ) && array_keys( $descriptor['tables'] ) === array_slice( array_keys( $tables ), 0, 17 ), 'post-apply: source-boundary schema v9 must retain exactly seventeen canonical preimage tables.' );
			self::require( str_ends_with( $tables['direct_source_delivery_proofs'], '_free_library_direct_source_proof' ), 'post-apply: direct-source proof table must retain the bounded physical suffix.' );
			$actor_column = $wpdb->get_row( "SHOW COLUMNS FROM {$tables['source_import_applications']} LIKE 'actor_id'", ARRAY_A );
			$actor_type = preg_replace( '/\(\d+\)/', '', strtolower( (string) ( $actor_column['Type'] ?? '' ) ) );
			self::require( is_array( $actor_column ) && 'NO' === strtoupper( (string) ( $actor_column['Null'] ?? '' ) ) && 'bigint unsigned' === $actor_type, 'post-apply: application actor_id must remain a non-null BIGINT UNSIGNED column.' );
		}
		if ( 10 === $version ) {
			self::require( 20 === count( $tables ) && array_keys( $tables ) === array_keys( $descriptor['tables'] ), 'post-apply: current source-boundary schema must expose exactly twenty canonical v10 tables.' );
			self::require( 64 >= strlen( $tables['source_retention_cases'] ) && 64 >= strlen( $tables['source_retention_evidence'] ) && 64 >= strlen( $tables['source_retention_reviews'] ), 'post-apply: v10 retention physical identifiers must remain portable.' );
			foreach ( array( 'source_retention_cases', 'source_retention_evidence', 'source_retention_reviews' ) as $logical_name ) {
				self::require( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables[$logical_name]}" ), "post-apply: v10 {$logical_name} must remain empty before its later writer exists." );
			}
		}
		if ( 11 === $version ) {
			self::require( 21 === count( $tables ) && array_keys( $tables ) === array_keys( $descriptor['tables'] ), 'post-apply: current source-boundary schema must expose exactly twenty-one canonical v11 tables.' );
			self::require( 64 >= strlen( $tables['managed_blob_cleanup_requests'] ) && str_ends_with( $tables['managed_blob_cleanup_requests'], '_free_library_blob_cleanup_requests' ), 'post-apply: v11 cleanup-request physical identifier must remain portable.' );
			self::require( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['managed_blob_cleanup_requests']}" ), 'post-apply: v11 cleanup-request table must remain empty before its later writer exists.' );
		}
		if ( 13 === $version ) {
			self::require( 29 === count( $tables ) && array_keys( $tables ) === array_keys( $descriptor['tables'] ), 'post-apply: current source-boundary schema must expose exactly twenty-nine canonical v13 tables.' );
			self::require( 64 >= strlen( $tables['source_apply_reservations'] ) && str_ends_with( $tables['source_apply_reservations'], '_free_library_source_apply_reservations' ), 'post-apply: v12 reservation physical identifier must remain portable.' );
			self::require( self::column_exists( $tables['source_objects'], 'provider_file_id' ) && self::column_exists( $tables['source_objects'], 'local_identity' ) && self::column_exists( $tables['source_objects'], 'sample_fingerprint' ) && self::column_exists( $tables['source_scan_sessions'], 'active_source_id' ), 'post-apply: v12 observation columns must exist on source objects and scan sessions.' );
			foreach ( array( 'source_version_links', 'source_link_events', 'source_folders', 'source_proposals', 'source_proposal_objects', 'source_apply_reservations', 'source_ignores', 'source_object_analyses' ) as $logical_name ) {
				self::require( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables[$logical_name]}" ), "post-apply: v12 {$logical_name} must remain empty before its later writer exists." );
			}
		}

		self::require( self::column_exists( $tables['source_objects'], 'source_configuration_generation' ), 'post-apply: source objects lost source configuration generation.' );
		self::require( self::column_exists( $tables['durable_jobs'], 'source_configuration_generation' ), 'post-apply: durable jobs lost source configuration generation.' );
		self::require( self::column_exists( $tables['durable_jobs'], 'lease_token_fingerprint' ), 'post-apply: durable jobs lost the lease-token fingerprint column.' );
		self::require( ! self::column_exists( $tables['durable_jobs'], 'lease_token' ), 'post-apply: durable jobs must never persist a raw lease token.' );

		$row = self::source_boundary_option_row();
		self::require( is_array( $row ), 'post-apply: source-boundary schema marker is missing.' );
		self::require( serialize( array( 'schema_version' => $marker_version, 'target_schema_version' => $marker_version, 'status' => 'ready' ) ) === $row['option_value'], "post-apply: source-boundary schema marker is not the exact ready schema-v{$marker_version} payload." );
		self::require( in_array( strtolower( (string) $row['autoload'] ), array( 'no', 'off', 'auto-off' ), true ), 'post-apply: source-boundary schema marker must be non-autoloaded.' );
	}

	private static function seed_source_boundary_v2_unicode_sentinel(): void {
		global $wpdb;
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		$display_name = self::source_boundary_v2_unicode_display_name();
		self::require( 764 === strlen( $display_name ), 'seed-source-schema-v2: Unicode display-name sentinel must occupy the full legacy utf8mb4 byte capacity.' );
		$inserted = $wpdb->insert(
			$tables['source_objects'],
			array(
				'object_uuid'                    => self::SOURCE_V2_UNICODE_OBJECT_UUID,
				'source_id'                      => 1,
				'source_configuration_generation' => 1,
				'identity_kind'                  => 'source_locator',
				'identity_fingerprint'           => hash( 'sha256', 'source-v2-unicode-identity' ),
				'locator_ref'                    => 'sentinel/unicode-display-name.pdf',
				'locator_fingerprint'            => hash( 'sha256', 'sentinel/unicode-display-name.pdf' ),
				'observation_revision'           => 1,
				'observation_state'              => 'available',
				'display_name'                   => $display_name,
				'media_type'                     => 'application/pdf',
				'size_bytes'                     => 764,
				'modified_at'                    => '2020-01-01 00:00:00',
				'etag_fingerprint'               => null,
				'checksum_algorithm'             => 'sha256',
				'checksum_fingerprint'           => hash( 'sha256', 'source-v2-unicode-content' ),
				'first_observed_at'              => '2020-01-01 00:00:00',
				'last_observed_at'               => '2020-01-01 00:00:00',
				'created_at'                     => '2020-01-01 00:00:00',
				'updated_at'                     => '2020-01-01 00:00:00',
			),
			array( '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		self::require( 1 === $inserted && empty( $wpdb->last_error ), 'seed-source-schema-v2: could not insert the full-width Unicode display-name sentinel.' );
	}

	private static function assert_source_boundary_v2_unicode_sentinel(): void {
		global $wpdb;
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT display_name, OCTET_LENGTH(display_name) AS display_name_bytes FROM {$tables['source_objects']} WHERE object_uuid = %s LIMIT 1",
				self::SOURCE_V2_UNICODE_OBJECT_UUID
			),
			ARRAY_A
		);
		self::require( is_array( $row ), 'source-schema v2 Unicode display-name sentinel is missing.' );
		self::require( 764 === (int) $row['display_name_bytes'], 'source-schema upgrade truncated the full legacy utf8mb4 display-name byte capacity.' );
		self::require( self::source_boundary_v2_unicode_display_name() === $row['display_name'], 'source-schema upgrade changed the exact Unicode display-name bytes.' );
	}

	private static function source_boundary_v2_unicode_display_name(): string {
		return str_repeat( "\xF0\x9F\x98\x80", 191 );
	}

	private static function source_table_exists_exact( string $table ): bool {
		global $wpdb;
		return 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table ) );
	}

	private static function source_boundary_option_row(): ?array {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT option_value, autoload FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", 'free_library_source_boundary_schema' ),
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}

	private static function assert_historical_item_unchanged( string $phase ): void {
		global $wpdb;
		$tables = self::tables();
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT title, book_language, youtube_id FROM {$tables['items']} WHERE slug = %s", self::ITEM_SLUG ), ARRAY_A );
		self::require( is_array( $row ), "{$phase}: synthetic historical item is missing." );
		self::require( 'Synthetic legacy catalogue item' === $row['title'], "{$phase}: historical item title changed." );
		self::require( 'English' === $row['book_language'], "{$phase}: historical item language sentinel changed." );
		$expected_alias = 'post-apply' === $phase ? null : 'synthetic-youtube-001';
		self::require( $expected_alias === $row['youtube_id'], "{$phase}: historical compatibility state differs from its conversion/restore phase." );
	}

	private static function assert_custom_type_unchanged( string $phase ): void {
		global $wpdb;
		$terms = self::tables()['terms'];
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT name, logical_archetype, media_type, allowed_formats, allowed_roles, type_config, is_subsidiary, show_in_catalogue FROM {$terms} WHERE taxonomy = %s AND slug = %s",
				'type',
				self::CUSTOM_TYPE_SLUG
			),
			ARRAY_A
		);
		self::require( is_array( $row ), "{$phase}: customized type-row sentinel is missing." );
		self::require(
			array(
				'name'              => 'Customized research book',
				'logical_archetype' => 'container',
				'media_type'        => 'document',
				'allowed_formats'   => 'pdf,custom',
				'allowed_roles'     => 'CustomRole',
				'type_config'       => '{"customized":true}',
				'is_subsidiary'     => '1',
				'show_in_catalogue' => '0',
			) === $row,
			"{$phase}: generic migration changed administrator-owned type configuration."
		);
	}

	private static function tables(): array {
		$db = Free_Library_Database::instance();
		return array(
			'items'                    => $db->get_table_name( 'items' ),
			'versions'                 => $db->get_table_name( 'item_versions' ),
			'collections'              => $db->get_table_name( 'collections' ),
			'collection_relationships' => $db->get_table_name( 'collection_relationships' ),
			'shared_access'            => $db->get_table_name( 'shared_access' ),
			'reading_progress'         => $db->get_table_name( 'reading_progress' ),
			'reading_annotations'      => $db->get_table_name( 'reading_annotations' ),
			'terms'                    => $db->get_table_name( 'terms' ),
			'item_localizations'       => $db->get_table_name( 'item_localizations' ),
			'youtube_caption_bindings' => $db->get_table_name( 'youtube_caption_bindings' ),
			'youtube_caption_sagas'    => $db->get_table_name( 'youtube_caption_sagas' ),
			'content_languages'        => $db->get_table_name( 'content_languages' ),
		);
	}

	private static function require_table( string $table ): void {
		self::require( self::table_exists( $table ), "Required Free Library table is missing before fixture setup: {$table}." );
	}

	private static function table_exists( string $table ): bool {
		global $wpdb;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
	}

	private static function column_exists( string $table, string $column ): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM {$table} LIKE %s", $column ) );
	}

	private static function table_engine( string $table ): string {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table ) );
	}

	private static function drop_table_if_exists( string $table ): void {
		global $wpdb;
		$result = $wpdb->query( "DROP TABLE IF EXISTS {$table}" );
		self::require( false !== $result, "Could not remove synthetic additive table {$table}." );
	}

	private static function drop_column_if_present( string $table, string $column ): void {
		global $wpdb;
		if ( ! self::column_exists( $table, $column ) ) return;
		$result = $wpdb->query( "ALTER TABLE {$table} DROP COLUMN {$column}" );
		self::require( false !== $result, "Could not remove synthetic additive column {$column}." );
	}

	private static function drop_index_if_present( string $table, string $index ): void {
		global $wpdb;
		$exists = $wpdb->get_var( $wpdb->prepare( "SHOW INDEX FROM {$table} WHERE Key_name = %s", $index ) );
		if ( null === $exists ) return;
		$result = $wpdb->query( "ALTER TABLE {$table} DROP INDEX {$index}" );
		self::require( false !== $result, "Could not remove synthetic index {$index}." );
	}

	private static function index_exists( string $table, string $index ): bool {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SHOW INDEX FROM {$table} WHERE Key_name = %s", $index ), ARRAY_A );
		return ! empty( $rows );
	}

	private static function index_matches( string $table, string $index, array $columns, bool $unique ): bool {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SHOW INDEX FROM {$table} WHERE Key_name = %s", $index ), ARRAY_A );
		usort( $rows, static function( array $left, array $right ): int {
			return (int) $left['Seq_in_index'] <=> (int) $right['Seq_in_index'];
		} );
		if ( $columns !== array_column( $rows, 'Column_name' ) ) return false;
		$expected_non_unique = $unique ? 0 : 1;
		return ! array_filter( $rows, static function( array $row ) use ( $expected_non_unique ): bool {
			return $expected_non_unique !== (int) $row['Non_unique']
				|| null !== $row['Sub_part']
				|| 'BTREE' !== strtoupper( (string) $row['Index_type'] )
				|| ( isset( $row['Collation'] ) && null !== $row['Collation'] && 'A' !== strtoupper( (string) $row['Collation'] ) )
				|| ( isset( $row['Visible'] ) && 'NO' === strtoupper( (string) $row['Visible'] ) )
				|| ( isset( $row['Ignored'] ) && 'YES' === strtoupper( (string) $row['Ignored'] ) );
		} );
	}

	private static function require( bool $condition, string $message ): void {
		if ( ! $condition ) throw new RuntimeException( $message );
	}
}

Free_Library_Historical_Upgrade_Rehearsal::run( array_slice( $argv ?? array(), 1 ) );
