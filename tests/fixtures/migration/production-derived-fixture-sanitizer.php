<?php
/**
 * Offline sanitizer/verifier for a database already imported into the
 * disposable tests/integration fixture container.
 *
 * This file never connects to a source database. The runner supplies a local
 * SQL file to an isolated database, installs a one-run sentinel, and invokes
 * this code through WP-CLI with plugins and themes skipped.
 */

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	throw new RuntimeException( 'Fixture sanitization must run through WP-CLI in disposable WordPress.' );
}

final class Free_Library_Production_Derived_Fixture_Sanitizer {
	private const SCHEMA_VERSION = 1;
	private const SENTINEL_OPTION = 'free_library_fixture_sanitizer_token';
	private const MANIFEST_OPTION = 'free_library_fixture_manifest';
	private const LOCK_NAME = 'free_library_fixture_sanitizer';

	/** @var string */
	private static $token = '';

	/** @var array<string,int> */
	private static $stats = array(
		'dropped_tables' => 0,
		'cleared_rows'   => 0,
		'sanitized_rows' => 0,
		'deleted_options'=> 0,
		'sanitized_users'=> 0,
	);

	/** @var array<int,string> */
	private static $categorical_columns = array(
		'access_level', 'annotation_type', 'author_role', 'author_type',
		'compatibility_profile', 'display_mode', 'entity_type', 'file_type', 'format', 'kind', 'language',
		'language_code', 'managed_by', 'media_type', 'operation_type',
		'provenance', 'readiness_status', 'review_status', 'saga_status',
		'setup_status', 'source_type', 'status', 'subtitle_language', 'sync_status',
		'taxonomy', 'text_direction', 'timeline_group', 'type', 'version_role',
		'visibility', 'workflow_status', 'youtube_code', 'youtube_privacy',
	);

	/** @var array<int,string> */
	private static $structured_columns = array(
		'allowed_formats', 'allowed_roles', 'extra_data', 'locator_json',
		'metadata', 'source_metadata', 'tags', 'type_config',
	);

	/** @var array<int,string> */
	private static $legacy_user_meta_keys = array(
		'_free_library_bookmarks',
		'_free_library_profile_visibility',
		'_free_library_profile_sharing_token',
	);

	/** @var array<int,string> */
	private static $structured_keys = array(
		'allowed_formats', 'allowed_roles', 'annotations', 'author_id',
		'available', 'buddypress', 'caption_id', 'cfi', 'color',
		'compatibility_profile', 'cover_derivatives', 'created_at', 'date',
		'detected_integrations', 'enabled', 'entity_id', 'entity_type',
		'external_source_id',
		'file_type', 'format', 'height', 'id', 'item_id', 'language',
		'iarf_network', 'identity', 'kind', 'language_code', 'lms',
		'lms_course_id', 'lms_entity_type', 'lms_sync_mode',
		'locator', 'managed_by', 'metadata', 'mime_type', 'note', 'page',
		'name', 'path', 'plugin_version', 'progress_percent', 'provider', 'provider_managed',
		'publication_contract', 'access_policy_contract', 'localization_contract',
		'publication_access_available', 'media_upload_available',
		'readiness_status', 'revision', 'role', 'sort_key', 'source_hash',
		'schema_version', 'setup_status', 'slug', 'source_id', 'source_path',
		'source_type', 'status', 'tags', 'text',
		'timeline_group', 'title', 'token', 'type', 'updated_at', 'url',
		'user_id', 'version_id', 'visibility', 'width', 'workflow_status',
	);

	public static function run( array $arguments ): void {
		$phase = getenv( 'FL_FIXTURE_PHASE' ) ?: ( $arguments[0] ?? '' );
		self::assert_disposable_database( 'sanitize' === $phase );

		if ( 'sanitize' === $phase ) {
			self::sanitize();
			return;
		}
		if ( 'verify' === $phase ) {
			self::verify();
			return;
		}
		throw new InvalidArgumentException( 'Expected sanitize or verify.' );
	}

	private static function assert_disposable_database( bool $require_sentinel ): void {
		global $wpdb;
		$expected = (string) getenv( 'FL_FIXTURE_EXPECTED_DB_NAME' );
		$actual = (string) $wpdb->get_var( 'SELECT DATABASE()' );
		if ( ! preg_match( '/^fl_fixture_[a-f0-9]{8}$/', $expected ) || ! hash_equals( $expected, $actual ) ) {
			throw new RuntimeException( 'Refusing fixture work outside the exact disposable database.' );
		}
		$db_host = defined( 'DB_HOST' ) ? (string) DB_HOST : '';
		if ( ! in_array( $db_host, array( 'db', 'db:3306' ), true ) ) {
			throw new RuntimeException( 'Refusing fixture work outside the disposable Compose database host.' );
		}
		if ( ! preg_match( '/^[A-Za-z][A-Za-z0-9_]{0,30}$/', (string) $wpdb->prefix ) ) {
			throw new RuntimeException( 'Refusing an unsafe imported WordPress table prefix.' );
		}
		if ( is_multisite() ) {
			throw new RuntimeException( 'Production-derived fixture sanitization does not support WordPress Multisite.' );
		}
		if ( ! $require_sentinel ) return;

		$token = (string) getenv( 'FL_FIXTURE_SANITIZE_TOKEN' );
		$stored = (string) get_option( self::SENTINEL_OPTION, '' );
		if ( strlen( $token ) < 32 || ! hash_equals( $token, $stored ) ) {
			throw new RuntimeException( 'Disposable fixture sanitizer sentinel is missing or invalid.' );
		}
		self::$token = $token;
	}

	private static function sanitize(): void {
		global $wpdb;
		$locked = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::LOCK_NAME, 2 ) );
		if ( '1' !== (string) $locked ) throw new RuntimeException( 'Fixture sanitizer lock is unavailable.' );

		try {
			self::drop_imported_programs();
			self::drop_unrelated_tables();
			self::clear_core_content();
			self::sanitize_users();
			self::sanitize_usermeta();
			self::sanitize_library_tables();
			self::sanitize_options();
			self::write_manifest();
			self::delete_option_exact( self::SENTINEL_OPTION );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::LOCK_NAME ) );
			self::$token = '';
		}

		self::verify();
		WP_CLI::success( 'Disposable production-derived fixture was sanitized and verified.' );
		WP_CLI::line( wp_json_encode( self::$stats, JSON_UNESCAPED_SLASHES ) );
	}

	private static function drop_imported_programs(): void {
		global $wpdb;
		$programs = array(
			array( 'SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE()', 'TRIGGER' ),
			array( 'SELECT EVENT_NAME FROM information_schema.EVENTS WHERE EVENT_SCHEMA = DATABASE()', 'EVENT' ),
		);
		foreach ( $programs as $program ) {
			$names = $wpdb->get_col( $program[0] );
			if ( false === $names || ! empty( $wpdb->last_error ) ) throw new RuntimeException( 'Could not inventory imported database programs.' );
			foreach ( (array) $names as $name ) {
				self::assert_identifier( (string) $name );
				if ( false === $wpdb->query( "DROP {$program[1]} `{$name}`" ) ) throw new RuntimeException( 'Could not remove an imported database program.' );
			}
		}

		$routines = $wpdb->get_results( 'SELECT ROUTINE_NAME, ROUTINE_TYPE FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE()', ARRAY_A );
		if ( ! is_array( $routines ) || ! empty( $wpdb->last_error ) ) throw new RuntimeException( 'Could not inventory imported database routines.' );
		foreach ( $routines as $routine ) {
			$name = (string) $routine['ROUTINE_NAME'];
			$type = strtoupper( (string) $routine['ROUTINE_TYPE'] );
			self::assert_identifier( $name );
			if ( ! in_array( $type, array( 'FUNCTION', 'PROCEDURE' ), true ) ) throw new RuntimeException( 'Imported fixture has an unsupported database routine.' );
			if ( false === $wpdb->query( "DROP {$type} `{$name}`" ) ) throw new RuntimeException( 'Could not remove an imported database routine.' );
		}
	}

	private static function drop_unrelated_tables(): void {
		global $wpdb;
		$allowed = array_fill_keys( self::allowed_tables(), true );
		$rows = $wpdb->get_results(
			'SELECT TABLE_NAME, TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()',
			ARRAY_A
		);
		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
			throw new RuntimeException( 'Could not inventory imported fixture tables.' );
		}

		foreach ( $rows as $row ) {
			$table = (string) $row['TABLE_NAME'];
			self::assert_identifier( $table );
			$kind = 'VIEW' === strtoupper( (string) $row['TABLE_TYPE'] ) ? 'VIEW' : 'TABLE';
			if ( 'TABLE' === $kind && isset( $allowed[ $table ] ) ) continue;
			if ( false === $wpdb->query( "DROP {$kind} `{$table}`" ) ) {
				throw new RuntimeException( 'Could not remove an unrelated imported table.' );
			}
			self::$stats['dropped_tables']++;
		}
	}

	/** @return array<int,string> */
	private static function allowed_tables(): array {
		global $wpdb;
		$core = array(
			'commentmeta', 'comments', 'links', 'options', 'postmeta', 'posts',
			'termmeta', 'terms', 'term_relationships', 'term_taxonomy',
			'usermeta', 'users',
		);
		$tables = array_map( static function( string $name ) use ( $wpdb ): string {
			return $wpdb->prefix . $name;
		}, $core );

		$library = $wpdb->get_col( $wpdb->prepare(
			'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND (TABLE_NAME LIKE %s OR TABLE_NAME = %s)',
			$wpdb->esc_like( $wpdb->prefix . 'free_library_' ) . '%',
			$wpdb->prefix . 'iarf_content_languages'
		) );
		if ( false === $library || ! empty( $wpdb->last_error ) ) {
			throw new RuntimeException( 'Could not inventory Free Library fixture tables.' );
		}
		return array_values( array_unique( array_merge( $tables, array_map( 'strval', $library ) ) ) );
	}

	private static function clear_core_content(): void {
		global $wpdb;
		foreach ( array( 'commentmeta', 'comments', 'links', 'postmeta', 'posts', 'termmeta', 'terms', 'term_relationships', 'term_taxonomy' ) as $suffix ) {
			$table = $wpdb->prefix . $suffix;
			if ( ! self::table_exists( $table ) ) continue;
			$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" );
			if ( false === $wpdb->query( "DELETE FROM `{$table}`" ) ) {
				throw new RuntimeException( 'Could not clear imported WordPress content.' );
			}
			self::$stats['cleared_rows'] += $count;
		}
	}

	private static function sanitize_users(): void {
		global $wpdb;
		if ( ! self::table_exists( $wpdb->users ) ) return;
		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$wpdb->users}`" );
		if ( $count < 1 ) throw new RuntimeException( 'Imported WordPress fixture has no maintenance user.' );
		$updated = $wpdb->query(
			"UPDATE `{$wpdb->users}` SET
			user_login = CONCAT('fixture_user_', ID),
			user_pass = '!fixture-login-disabled!',
			user_nicename = CONCAT('fixture-user-', ID),
			user_email = CONCAT('fixture-user-', ID, '@example.invalid'),
			user_url = '',
			user_registered = '2020-01-01 00:00:00',
			user_activation_key = '',
			display_name = CONCAT('Fixture User ', ID)"
		);
		if ( false === $updated ) throw new RuntimeException( 'Could not sanitize imported WordPress users.' );
		self::$stats['sanitized_users'] = $count;
	}

	private static function sanitize_usermeta(): void {
		global $wpdb;
		if ( ! self::table_exists( $wpdb->usermeta ) ) return;
		$administrator_id = (int) $wpdb->get_var( "SELECT MIN(ID) FROM `{$wpdb->users}`" );
		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM `{$wpdb->usermeta}` WHERE LEFT(meta_key, 13) <> %s AND meta_key NOT IN (%s, %s, %s)",
				'free_library_',
				...self::$legacy_user_meta_keys
			)
		);
		if ( false === $deleted ) throw new RuntimeException( 'Could not remove imported personal user metadata.' );
		self::$stats['cleared_rows'] += (int) $deleted;

		$last_id = 0;
		while ( true ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare( "SELECT umeta_id, meta_key, meta_value FROM `{$wpdb->usermeta}` WHERE umeta_id > %d ORDER BY umeta_id ASC LIMIT 250", $last_id ),
				ARRAY_A
			);
			if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) throw new RuntimeException( 'Could not read imported Library user metadata.' );
			if ( ! $rows ) break;
			foreach ( $rows as $row ) {
				$value = self::sanitize_user_meta_value( (string) $row['meta_key'], $row['meta_value'] );
				if ( false === $wpdb->update( $wpdb->usermeta, array( 'meta_value' => $value ), array( 'umeta_id' => (int) $row['umeta_id'] ) ) ) {
					throw new RuntimeException( 'Could not sanitize imported Library user metadata.' );
				}
				$last_id = (int) $row['umeta_id'];
			}
			if ( count( $rows ) < 250 ) break;
		}

		$capability_key = $wpdb->prefix . 'capabilities';
		$level_key = $wpdb->prefix . 'user_level';
		$administrator_capabilities = serialize( array( 'administrator' => true ) );
		$subscriber_capabilities = serialize( array( 'subscriber' => true ) );
		$inserted = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO `{$wpdb->usermeta}` (user_id, meta_key, meta_value)
				SELECT ID, %s, CASE WHEN ID = %d THEN %s ELSE %s END FROM `{$wpdb->users}`",
				$capability_key,
				$administrator_id,
				$administrator_capabilities,
				$subscriber_capabilities
			)
		);
		if ( false === $inserted ) throw new RuntimeException( 'Could not create sanitized WordPress role assignments.' );
		$inserted = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO `{$wpdb->usermeta}` (user_id, meta_key, meta_value)
				SELECT ID, %s, CASE WHEN ID = %d THEN '10' ELSE '0' END FROM `{$wpdb->users}`",
				$level_key,
				$administrator_id
			)
		);
		if ( false === $inserted ) throw new RuntimeException( 'Could not create sanitized WordPress user levels.' );
	}

	private static function sanitize_library_tables(): void {
		global $wpdb;
		$tables = $wpdb->get_col( $wpdb->prepare(
			'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = %s AND (TABLE_NAME LIKE %s OR TABLE_NAME = %s) ORDER BY TABLE_NAME ASC',
			'BASE TABLE',
			$wpdb->esc_like( $wpdb->prefix . 'free_library_' ) . '%',
			$wpdb->prefix . 'iarf_content_languages'
		) );
		foreach ( (array) $tables as $table ) self::sanitize_library_table( (string) $table );
	}

	private static function sanitize_library_table( string $table ): void {
		global $wpdb;
		self::assert_identifier( $table );
		$columns = $wpdb->get_results( "SHOW FULL COLUMNS FROM `{$table}`", ARRAY_A );
		$column_types = array();
		foreach ( (array) $columns as $column ) $column_types[ (string) $column['Field'] ] = strtolower( (string) $column['Type'] );
		$primary_columns = array_map(
			'strval',
			(array) $wpdb->get_col(
				$wpdb->prepare(
					'SELECT COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND INDEX_NAME = %s ORDER BY SEQ_IN_INDEX ASC',
					$table,
					'PRIMARY'
				)
			)
		);
		if ( ! is_array( $columns ) || ! empty( $wpdb->last_error ) ) {
			throw new RuntimeException( 'Could not inspect an imported Library table.' );
		}
		foreach ( $primary_columns as $primary_column ) {
			if ( ! preg_match( '/^(?:tinyint|smallint|mediumint|int|bigint|decimal|float|double|bit)/', $column_types[ $primary_column ] ?? '' ) ) {
				throw new RuntimeException( 'An imported Library table has a non-numeric primary key that cannot be retained safely.' );
			}
		}
		if ( ! $primary_columns ) {
			$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" );
			if ( $count > 0 ) throw new RuntimeException( 'An imported Library table has rows but no primary key for safe keyset sanitization.' );
			return;
		}

		$last_key = null;
		while ( true ) {
			$order = implode( ', ', array_map( static function( string $column ): string { return "`{$column}`"; }, $primary_columns ) );
			$where = '';
			$args = array();
			if ( null !== $last_key ) {
				$clauses = array();
				for ( $index = 0; $index < count( $primary_columns ); $index++ ) {
					$equals = array();
					for ( $inner = 0; $inner < $index; $inner++ ) {
						$equals[] = "`{$primary_columns[$inner]}` = %s";
						$args[] = $last_key[ $inner ];
					}
					$equals[] = "`{$primary_columns[$index]}` > %s";
					$args[] = $last_key[ $index ];
					$clauses[] = '(' . implode( ' AND ', $equals ) . ')';
				}
				$where = ' WHERE ' . implode( ' OR ', $clauses );
			}
			$sql = "SELECT * FROM `{$table}`{$where} ORDER BY {$order} LIMIT 250";
			$rows = $args ? $wpdb->get_results( $wpdb->prepare( $sql, ...$args ), ARRAY_A ) : $wpdb->get_results( $sql, ARRAY_A );
			if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) throw new RuntimeException( 'Could not read an imported Library table for sanitization.' );
			if ( ! $rows ) break;

			foreach ( $rows as $row ) {
				$where_values = array();
				foreach ( $primary_columns as $column ) $where_values[ $column ] = $row[ $column ];
				$updates = array();
				foreach ( (array) $columns as $column ) {
					$name = (string) $column['Field'];
					if ( in_array( $name, $primary_columns, true ) || false !== stripos( (string) $column['Extra'], 'GENERATED' ) ) continue;
					$type = strtolower( (string) $column['Type'] );
					$value = $row[ $name ];
					$sanitized = self::sanitize_library_value( $table, $name, $type, $value, $row, $where_values );
					$sanitized = self::fit_column_value( $sanitized, $type );
					if ( $sanitized !== $value ) $updates[ $name ] = $sanitized;
				}
				if ( $updates && false === $wpdb->update( $table, $updates, $where_values ) ) {
					throw new RuntimeException( 'Could not checkpoint a sanitized Library row.' );
				}
				self::$stats['sanitized_rows']++;
				$last_key = array_map( static function( string $column ) use ( $row ) { return $row[ $column ]; }, $primary_columns );
			}
			if ( count( $rows ) < 250 ) break;
		}
	}

	private static function sanitize_library_value( string $table, string $column, string $type, $value, array $row, array $key ) {
		if ( null === $value ) return null;
		if ( preg_match( '/^(?:tinyint|smallint|mediumint|int|bigint|decimal|float|double|bit)/', $type ) ) return $value;
		if ( preg_match( '/^(?:date|datetime|timestamp|time|year)/', $type ) ) {
			if ( '' === (string) $value || 0 === strpos( (string) $value, '0000-00-00' ) ) return $value;
			return self::fixture_datetime( self::key_number( $key ) );
		}
		if ( '' === (string) $value ) return $value;
		if ( in_array( $column, self::$categorical_columns, true ) ) return self::sanitize_category( (string) $value );
		if ( in_array( $column, self::$structured_columns, true ) || preg_match( '/(?:_json|_metadata)$/', $column ) ) {
			return self::scrub_maybe_structured( $value, $table . ':' . $column );
		}
		if ( preg_match( '/(?:hash|checksum)$/', $column ) ) return self::digest( $column, (string) $value );
		if ( false !== strpos( $column, 'sharing_token' ) ) return substr( self::digest( 'share', (string) $value ), 0, 48 );
		if ( preg_match( '/(?:path|filename)$/', $column ) ) {
			$extension = pathinfo( (string) $value, PATHINFO_EXTENSION );
			return 'fixture/path/' . self::short_digest( $column, (string) $value ) . ( $extension ? '.' . strtolower( preg_replace( '/[^a-z0-9]/i', '', $extension ) ) : '' );
		}
		if ( 'source_value' === $column || 'subtitle_source_value' === $column ) {
			$source_column = 'subtitle_source_value' === $column ? 'subtitle_source_type' : 'source_type';
			return self::synthetic_source( (string) ( $row[ $source_column ] ?? '' ), (string) $value );
		}
		if ( preg_match( '/(?:gdrive|youtube|caption|external_source)_id$/', $column ) ) {
			return 'fixture-provider-' . self::short_digest( $column, (string) $value );
		}
		if ( preg_match( '/(?:^|_)url$/', $column ) ) return 'https://fixture.invalid/' . self::short_digest( $column, (string) $value );
		if ( 'slug' === $column ) return 'fixture-' . self::short_digest( $table . ':slug', (string) $value );
		if ( 'translation_group_id' === $column ) {
			$hex = self::digest( 'translation-group', (string) $value );
			return substr( $hex, 0, 8 ) . '-' . substr( $hex, 8, 4 ) . '-4' . substr( $hex, 13, 3 ) . '-a' . substr( $hex, 17, 3 ) . '-' . substr( $hex, 20, 12 );
		}
		return 'fixture-' . preg_replace( '/[^a-z0-9]+/', '-', strtolower( $column ) ) . '-' . self::short_digest( $table . ':' . $column, (string) $value );
	}

	private static function sanitize_options(): void {
		global $wpdb;
		$contract_file = WP_PLUGIN_DIR . '/free-library/includes/core/class-free-library-configuration-contract.php';
		if ( ! is_file( $contract_file ) ) throw new RuntimeException( 'Current configuration redaction contract is unavailable.' );
		require_once $contract_file;
		$descriptors = Free_Library_Configuration_Contract::get_option_descriptors();
		$core_keep = array_fill_keys( array(
			'siteurl', 'home', 'blogname', 'blogdescription', 'admin_email',
			'users_can_register', 'start_of_week', 'use_smilies', 'posts_per_page',
			'date_format', 'time_format', 'permalink_structure', 'rewrite_rules',
			'blog_charset', 'active_plugins', 'gmt_offset', 'template', 'stylesheet',
			'default_role', 'db_version', 'blog_public', 'timezone_string',
			'initial_db_version', $wpdb->prefix . 'user_roles', self::SENTINEL_OPTION,
		), true );

		$last_option_id = 0;
		while ( true ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare( "SELECT option_id, option_name, option_value FROM `{$wpdb->options}` WHERE option_id > %d ORDER BY option_id ASC LIMIT 250", $last_option_id ),
				ARRAY_A
			);
			if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) throw new RuntimeException( 'Could not read imported WordPress options.' );
			if ( ! $rows ) break;
			foreach ( $rows as $row ) {
				$last_option_id = (int) $row['option_id'];
				$name = (string) $row['option_name'];
				$value = $row['option_value'];
				if ( isset( $descriptors[ $name ] ) ) {
					$descriptor = $descriptors[ $name ];
					if ( 'secrets' === $descriptor['domain'] || 'queue' === $descriptor['type'] || false !== strpos( $name, '_lock' ) ) {
						self::delete_option_exact( $name );
						self::$stats['deleted_options']++;
						continue;
					}
					if ( 'page_id' === $descriptor['type'] ) $value = 0;
					elseif ( 'topology' === $descriptor['sensitivity'] ) $value = '';
					elseif ( in_array( $descriptor['type'], array( 'array', 'string' ), true ) && ! in_array( $name, array( 'free_library_version', 'free_library_localization_migration_pending' ), true ) ) {
						$value = self::scrub_maybe_structured( $value, $name, $descriptor['allowed_values'] ?? null );
						// The option API serializes native values itself; raw table rows retain their encoded form.
						$was_serialized = false;
						$value          = self::safe_unserialize( $value, $was_serialized );
					}
					update_option( $name, $value, false );
					continue;
				}
				if ( 0 === strpos( $name, 'free_library_' ) ) {
					self::delete_option_exact( $name );
					self::$stats['deleted_options']++;
					continue;
				}
				if ( ! isset( $core_keep[ $name ] ) ) {
					self::delete_option_exact( $name );
					self::$stats['deleted_options']++;
				}
			}
			if ( count( $rows ) < 250 ) break;
		}

		update_option( 'siteurl', 'http://fixture.invalid', false );
		update_option( 'home', 'http://fixture.invalid', false );
		update_option( 'blogname', 'Free Library fixture', false );
		update_option( 'blogdescription', 'Sanitized offline migration fixture', false );
		update_option( 'admin_email', 'fixture-admin@example.invalid', false );
		update_option( 'active_plugins', array(), false );
		update_option( 'rewrite_rules', array(), false );
		update_option( 'users_can_register', 0, false );
		update_option( 'blog_public', 0, false );
		update_option( 'permalink_structure', '', false );
		update_option( 'timezone_string', 'UTC', false );
		update_option( 'gmt_offset', 0, false );
		update_option( 'default_role', 'subscriber', false );
		update_option( 'template', 'twentytwentyfive', false );
		update_option( 'stylesheet', 'twentytwentyfive', false );
		update_option( $wpdb->prefix . 'user_roles', self::fixture_roles(), false );
	}

	private static function write_manifest(): void {
		global $wpdb;
		$tables = $wpdb->get_col( 'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME ASC' );
		$manifest = array(
			'schema_version' => self::SCHEMA_VERSION,
			'kind'           => 'sanitized-production-derived-database',
			'contains_media_bytes' => false,
			'known_contract_credentials_removed' => true,
			'contains_live_credentials' => 'not_certified',
			'privacy_review_required' => true,
			'public_release_approved' => false,
			'source_database_accessed_by_runner' => false,
			'input_file_consumed_locally' => true,
			'table_count'    => count( (array) $tables ),
			'table_shapes'   => array(),
		);
		foreach ( (array) $tables as $table ) {
			self::assert_identifier( (string) $table );
			$manifest['table_shapes'][ (string) $table ] = array(
				'columns' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table ) ),
				'rows'    => (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" ),
			);
		}
		update_option( self::MANIFEST_OPTION, $manifest, false );
	}

	private static function verify(): void {
		global $wpdb;
		$manifest = get_option( self::MANIFEST_OPTION, null );
		self::require( is_array( $manifest ) && self::SCHEMA_VERSION === (int) ( $manifest['schema_version'] ?? 0 ), 'Sanitized fixture manifest is missing or incompatible.' );
		self::require( false === get_option( self::SENTINEL_OPTION, false ), 'Fixture sanitizer sentinel survived export.' );
		self::require( array() === get_option( 'active_plugins', null ), 'Sanitized fixture must not activate imported plugins.' );
		self::require( 'http://fixture.invalid' === get_option( 'siteurl' ) && 'http://fixture.invalid' === get_option( 'home' ), 'Sanitized fixture topology is not neutral.' );
		self::require( false === ( $manifest['public_release_approved'] ?? null ) && true === ( $manifest['privacy_review_required'] ?? null ), 'Sanitized fixture must retain its manual-review warning.' );

		$program_count = (int) $wpdb->get_var( 'SELECT (SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE()) + (SELECT COUNT(*) FROM information_schema.EVENTS WHERE EVENT_SCHEMA = DATABASE()) + (SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE())' );
		self::require( empty( $wpdb->last_error ), 'Could not verify imported database program removal.' );
		$view_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'VIEW'" );
		self::require( empty( $wpdb->last_error ), 'Could not verify imported database view removal.' );
		self::require( 0 === $program_count && 0 === $view_count, 'Sanitized fixture retains executable database programs or views.' );
		foreach ( array( 'commentmeta', 'comments', 'links', 'postmeta', 'posts', 'termmeta', 'terms', 'term_relationships', 'term_taxonomy' ) as $suffix ) {
			$table = $wpdb->prefix . $suffix;
			if ( self::table_exists( $table ) ) self::require( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" ), 'Sanitized fixture retains imported WordPress content.' );
		}

		foreach ( self::allowed_tables() as $table ) {
			if ( ! self::table_exists( $table ) ) continue;
			if ( 0 === strpos( $table, $wpdb->prefix . 'free_library_' ) || $table === $wpdb->prefix . 'iarf_content_languages' ) {
				self::verify_library_table( $table );
			}
		}

		$unknown = array_diff(
			array_map( 'strval', (array) $wpdb->get_col( 'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()' ) ),
			self::allowed_tables()
		);
		self::require( array() === array_values( $unknown ), 'Sanitized fixture retains an unrelated table.' );

		self::require( 0 < (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$wpdb->users}`" ), 'Sanitized fixture has no WordPress user for maintenance.' );
		$bad_users = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$wpdb->users}` WHERE user_login NOT LIKE 'fixture_user_%' OR user_email NOT LIKE 'fixture-user-%@example.invalid' OR display_name NOT LIKE 'Fixture User %' OR user_url != '' OR user_activation_key != ''" );
		self::require( 0 === $bad_users, 'Sanitized fixture retains personal WordPress user fields.' );
		$administrator_id = (int) $wpdb->get_var( "SELECT MIN(ID) FROM `{$wpdb->users}`" );
		$user_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$wpdb->users}`" );
		$capability_key = $wpdb->prefix . 'capabilities';
		$level_key = $wpdb->prefix . 'user_level';
		$administrator_capabilities = serialize( array( 'administrator' => true ) );
		$subscriber_capabilities = serialize( array( 'subscriber' => true ) );
		$allowed_meta_args = array_merge( array( $capability_key, $level_key ), self::$legacy_user_meta_keys, array( 'free_library_' ) );
		$bad_meta = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM `{$wpdb->usermeta}` WHERE meta_key NOT IN (%s, %s, %s, %s, %s) AND LEFT(meta_key, 13) <> %s",
				...$allowed_meta_args
			)
		);
		self::require( 0 === $bad_meta, 'Sanitized fixture retains personal WordPress user metadata.' );
		$bad_capabilities = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM `{$wpdb->usermeta}` WHERE meta_key = %s AND ((user_id = %d AND meta_value <> %s) OR (user_id <> %d AND meta_value <> %s))",
				$capability_key,
				$administrator_id,
				$administrator_capabilities,
				$administrator_id,
				$subscriber_capabilities
			)
		);
		$capability_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$wpdb->usermeta}` WHERE meta_key = %s", $capability_key ) );
		self::require( 0 === $bad_capabilities && $user_count === $capability_count, 'Sanitized fixture retains imported or incomplete WordPress role assignments.' );
		$bad_levels = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM `{$wpdb->usermeta}` WHERE meta_key = %s AND ((user_id = %d AND meta_value <> '10') OR (user_id <> %d AND meta_value <> '0'))",
				$level_key,
				$administrator_id,
				$administrator_id
			)
		);
		$level_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$wpdb->usermeta}` WHERE meta_key = %s", $level_key ) );
		self::require( 0 === $bad_levels && $user_count === $level_count, 'Sanitized fixture retains imported or incomplete WordPress user levels.' );

		$last_meta_id = 0;
		while ( true ) {
			$library_meta = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT umeta_id, meta_key, meta_value FROM `{$wpdb->usermeta}` WHERE umeta_id > %d AND (LEFT(meta_key, 13) = %s OR meta_key IN (%s, %s, %s)) ORDER BY umeta_id ASC LIMIT 250",
					$last_meta_id,
					'free_library_',
					...self::$legacy_user_meta_keys
				),
				ARRAY_A
			);
			self::require( is_array( $library_meta ) && empty( $wpdb->last_error ), 'Could not verify sanitized Library user metadata.' );
			if ( ! $library_meta ) break;
			foreach ( $library_meta as $meta ) {
				$key = (string) $meta['meta_key'];
				if ( '_free_library_profile_visibility' === $key ) {
					self::require( in_array( $meta['meta_value'], array( 'public', 'private' ), true ), 'Sanitized fixture retains an invalid Library profile visibility.' );
				} elseif ( '_free_library_profile_sharing_token' === $key ) {
					self::require( (bool) preg_match( '/^[a-f0-9]{64}$/', (string) $meta['meta_value'] ), 'Sanitized fixture retains an invalid Library profile token.' );
				} else {
					self::require( self::structured_value_is_safe( $meta['meta_value'] ), 'Sanitized fixture retains unsafe Library user metadata.' );
				}
				$last_meta_id = (int) $meta['umeta_id'];
			}
			if ( count( $library_meta ) < 250 ) break;
		}
		self::require( self::fixture_roles() === get_option( $wpdb->prefix . 'user_roles' ), 'Sanitized fixture retains imported WordPress role definitions.' );

		$contract_file = WP_PLUGIN_DIR . '/free-library/includes/core/class-free-library-configuration-contract.php';
		require_once $contract_file;
		self::verify_configuration_options( Free_Library_Configuration_Contract::get_option_descriptors() );
		WP_CLI::success( 'Sanitized production-derived fixture verification passed.' );
	}

	/** @param array<string,array<string,mixed>> $descriptors */
	private static function verify_configuration_options( array $descriptors ): void {
		global $wpdb;
		foreach ( $descriptors as $name => $descriptor ) {
			$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM `{$wpdb->options}` WHERE option_name = %s", $name ) );
			self::require( empty( $wpdb->last_error ), 'Could not verify a sanitized configuration option.' );
			if ( 'secrets' === $descriptor['domain'] || 'queue' === $descriptor['type'] || false !== strpos( $name, '_lock' ) ) {
				self::require( null === $raw, 'Sanitized fixture retains a secret, lock, or cleanup queue option.' );
				continue;
			}
			if ( null === $raw ) continue;
			if ( 'page_id' === $descriptor['type'] ) {
				self::require( 0 === (int) $raw, 'Sanitized fixture retains an imported topology page.' );
				continue;
			}
			if ( 'topology' === $descriptor['sensitivity'] ) {
				self::require( '' === (string) $raw, 'Sanitized fixture retains imported provider topology.' );
				continue;
			}
			if ( 'free_library_version' === $name ) {
				self::require( (bool) preg_match( '/^[0-9]+(?:\.[0-9]+){1,3}(?:[-+][A-Za-z0-9.-]+)?$/', (string) $raw ), 'Sanitized fixture retains an invalid migration version.' );
				continue;
			}
			if ( 'free_library_localization_migration_pending' === $name ) {
				self::require( in_array( $raw, array( 'no', 'yes' ), true ), 'Sanitized fixture retains an invalid migration gate.' );
				continue;
			}
			if ( in_array( $descriptor['type'], array( 'array', 'string' ), true ) ) {
				$was_serialized = false;
				$value = self::safe_unserialize( $raw, $was_serialized );
				$allowed = is_array( $descriptor['allowed_values'] ?? null ) && in_array( $value, $descriptor['allowed_values'], true );
				self::require( $allowed || self::structured_value_is_safe( $raw ), 'Sanitized fixture retains unsafe configuration content.' );
			}
		}
	}

	private static function verify_library_table( string $table ): void {
		global $wpdb;
		self::assert_identifier( $table );
		$columns = $wpdb->get_results( "SHOW FULL COLUMNS FROM `{$table}`", ARRAY_A );
		self::require( is_array( $columns ) && empty( $wpdb->last_error ), 'Could not inspect a sanitized Library table.' );
		$column_types = array();
		foreach ( $columns as $column ) $column_types[ (string) $column['Field'] ] = strtolower( (string) $column['Type'] );
		$primary_columns = array_map(
			'strval',
			(array) $wpdb->get_col(
				$wpdb->prepare(
					'SELECT COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND INDEX_NAME = %s ORDER BY SEQ_IN_INDEX ASC',
					$table,
					'PRIMARY'
				)
			)
		);
		self::require( empty( $wpdb->last_error ), 'Could not inspect a sanitized Library primary key.' );
		if ( ! $primary_columns ) {
			self::require( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" ), 'Sanitized Library table has unverifiable rows without a primary key.' );
			return;
		}
		foreach ( $primary_columns as $primary_column ) {
			self::require( (bool) preg_match( '/^(?:tinyint|smallint|mediumint|int|bigint|decimal|float|double|bit)/', $column_types[ $primary_column ] ?? '' ), 'Sanitized Library table retains a non-numeric primary key.' );
		}

		$last_key = null;
		while ( true ) {
			$order = implode( ', ', array_map( static function( string $column ): string { return "`{$column}`"; }, $primary_columns ) );
			$where = '';
			$args = array();
			if ( null !== $last_key ) {
				$clauses = array();
				for ( $index = 0; $index < count( $primary_columns ); $index++ ) {
					$equals = array();
					for ( $inner = 0; $inner < $index; $inner++ ) {
						$equals[] = "`{$primary_columns[$inner]}` = %s";
						$args[] = $last_key[ $inner ];
					}
					$equals[] = "`{$primary_columns[$index]}` > %s";
					$args[] = $last_key[ $index ];
					$clauses[] = '(' . implode( ' AND ', $equals ) . ')';
				}
				$where = ' WHERE ' . implode( ' OR ', $clauses );
			}
			$sql = "SELECT * FROM `{$table}`{$where} ORDER BY {$order} LIMIT 250";
			$rows = $args ? $wpdb->get_results( $wpdb->prepare( $sql, ...$args ), ARRAY_A ) : $wpdb->get_results( $sql, ARRAY_A );
			self::require( is_array( $rows ) && empty( $wpdb->last_error ), 'Could not read a sanitized Library table for verification.' );
			if ( ! $rows ) break;

			foreach ( $rows as $row ) {
				foreach ( $columns as $column ) {
					$name = (string) $column['Field'];
					$type = strtolower( (string) $column['Type'] );
					$value = $row[ $name ];
					if ( null === $value || '' === (string) $value || preg_match( '/^(?:tinyint|smallint|mediumint|int|bigint|decimal|float|double|bit|date|datetime|timestamp|time|year)/', $type ) ) continue;
					if ( in_array( $name, self::$categorical_columns, true ) ) continue;
					if ( in_array( $name, self::$structured_columns, true ) || preg_match( '/(?:_json|_metadata)$/', $name ) ) {
						self::require( self::structured_value_is_safe( $value ), 'Sanitized fixture retains an unsafe structured Library value.' );
						continue;
					}
					if ( preg_match( '/(?:hash|checksum)$/', $name ) || false !== strpos( $name, 'sharing_token' ) ) {
						self::require( (bool) preg_match( '/^[a-f0-9]{32,64}$/', (string) $value ), 'Sanitized fixture retains an invalid sensitive digest.' );
						continue;
					}
					self::require(
						0 === strpos( (string) $value, 'fixture-' )
						|| 0 === strpos( (string) $value, 'fixture/' )
						|| 0 === strpos( (string) $value, 'https://fixture.invalid/' )
						|| ctype_digit( (string) $value ),
						'Sanitized fixture retains a non-synthetic Library string.'
					);
				}
				$last_key = array_map( static function( string $column ) use ( $row ) { return $row[ $column ]; }, $primary_columns );
			}
			if ( count( $rows ) < 250 ) break;
		}
	}

	private static function scrub_maybe_structured( $value, string $context, ?array $allowed_values = null ) {
		$was_serialized = false;
		$unserialized = self::safe_unserialize( $value, $was_serialized );
		if ( $was_serialized ) {
			return serialize( self::scrub_structure( $unserialized, $context ) );
		}
		$decoded = json_decode( (string) $value, true );
		if ( JSON_ERROR_NONE === json_last_error() && is_array( $decoded ) ) {
			return wp_json_encode( self::scrub_structure( $decoded, $context ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		}
		if ( is_array( $allowed_values ) && in_array( $value, $allowed_values, true ) ) return $value;
		return 'fixture-value-' . self::short_digest( $context, (string) $value );
	}

	private static function sanitize_user_meta_value( string $key, $value ) {
		if ( '_free_library_profile_visibility' === $key ) {
			return in_array( $value, array( 'public', 'private' ), true ) ? $value : 'private';
		}
		if ( '_free_library_profile_sharing_token' === $key ) {
			return self::digest( $key, (string) $value );
		}
		return self::scrub_maybe_structured( $value, $key );
	}

	private static function scrub_structure( $value, string $context, string $value_key = '' ) {
		if ( is_object( $value ) ) $value = (array) $value;
		if ( is_array( $value ) ) {
			$output = array();
			foreach ( $value as $key => $child ) {
				$safe_key = self::sanitize_structured_key( $key, $context );
				$output[ $safe_key ] = self::scrub_structure( $child, $context . ':' . (string) $safe_key, (string) $safe_key );
			}
			return $output;
		}
		if ( null === $value || is_bool( $value ) || is_int( $value ) || is_float( $value ) ) return $value;
		$key = strtolower( $value_key );
		if ( in_array( $key, self::$categorical_columns, true ) ) return self::sanitize_category( (string) $value );
		if ( preg_match( '/(?:^|_)id$/', $key ) && ctype_digit( (string) $value ) ) return (int) $value;
		if ( 'page' === $key && is_numeric( $value ) ) return (int) $value;
		if ( 'cfi' === $key ) return 'epubcfi(/6/2[fixture]!/4/1:0)';
		if ( false !== strpos( $key, 'url' ) ) return 'https://fixture.invalid/' . self::short_digest( $context, (string) $value );
		if ( preg_match( '/(?:hash|checksum|token|secret|key)$/', $key ) ) return self::digest( $context, (string) $value );
		return 'fixture-value-' . self::short_digest( $context, (string) $value );
	}

	private static function structured_value_is_safe( $value ): bool {
		$was_serialized = false;
		$decoded = self::safe_unserialize( $value, $was_serialized );
		if ( ! $was_serialized ) {
			$decoded = json_decode( (string) $value, true );
			if ( JSON_ERROR_NONE !== json_last_error() ) return 0 === strpos( (string) $value, 'fixture-value-' );
		}
		$walk = static function( $candidate, string $value_key = '' ) use ( &$walk ): bool {
			if ( is_object( $candidate ) ) $candidate = (array) $candidate;
			if ( is_array( $candidate ) ) {
				foreach ( $candidate as $key => $child ) {
					if ( ! is_int( $key ) && ! ctype_digit( (string) $key )
						&& ! in_array( (string) $key, self::$structured_keys, true )
						&& 0 !== strpos( (string) $key, 'fixture-key-' ) ) return false;
					if ( ! $walk( $child, (string) $key ) ) return false;
				}
				return true;
			}
			if ( null === $candidate || is_bool( $candidate ) || is_numeric( $candidate ) ) return true;
			if ( in_array( $value_key, self::$categorical_columns, true ) ) {
				return (bool) preg_match( '/^[A-Za-z0-9_.:-]{1,100}$/', (string) $candidate );
			}
			if ( 'cfi' === $value_key ) return 0 === strpos( (string) $candidate, 'epubcfi(' );
			return 0 === strpos( (string) $candidate, 'fixture-' )
				|| 0 === strpos( (string) $candidate, 'https://fixture.invalid/' )
				|| (bool) preg_match( '/^[a-f0-9]{64}$/', (string) $candidate );
		};
		return $walk( $decoded );
	}

	private static function sanitize_structured_key( $key, string $context ) {
		if ( is_int( $key ) || ctype_digit( (string) $key ) ) return $key;
		$key = (string) $key;
		if ( in_array( $key, self::$structured_keys, true ) ) return $key;
		return 'fixture-key-' . self::short_digest( $context . ':key', $key );
	}

	private static function safe_unserialize( $value, bool &$was_serialized ) {
		$was_serialized = is_string( $value ) && is_serialized( $value );
		if ( ! $was_serialized ) return $value;
		return unserialize( trim( $value ), array( 'allowed_classes' => false ) );
	}

	/** @return array<string,array<string,mixed>> */
	private static function fixture_roles(): array {
		return array(
			'administrator' => array(
				'name'         => 'Fixture Administrator',
				'capabilities' => array(
					'read'             => true,
					'manage_options'   => true,
					'activate_plugins' => true,
					'edit_users'       => true,
				),
			),
			'subscriber' => array(
				'name'         => 'Fixture Subscriber',
				'capabilities' => array( 'read' => true ),
			),
		);
	}

	private static function fit_column_value( $value, string $type ) {
		if ( ! is_string( $value ) || ! preg_match( '/^(?:var)?char\((\d+)\)/', $type, $matches ) ) return $value;
		$limit = (int) $matches[1];
		return strlen( $value ) > $limit ? substr( $value, 0, $limit ) : $value;
	}

	private static function synthetic_source( string $source_type, string $value ): string {
		$digest = self::short_digest( 'source:' . $source_type, $value );
		if ( 'youtube' === $source_type ) return 'fx' . substr( $digest, 0, 9 );
		if ( 'url' === $source_type ) return 'https://fixture.invalid/resource/' . $digest;
		if ( 'media_library_id' === $source_type && ctype_digit( $value ) ) return $value;
		if ( in_array( $source_type, array( 'local_file', 'file' ), true ) ) return 'fixture/path/' . $digest . '.bin';
		return 'fixture-provider-' . $digest;
	}

	private static function sanitize_category( string $value ): string {
		$value = trim( $value );
		return preg_match( '/^[A-Za-z0-9_.:-]{1,100}$/', $value ) ? $value : 'fixture-category';
	}

	private static function digest( string $context, string $value ): string {
		if ( '' === self::$token ) {
			$manifest = get_option( self::MANIFEST_OPTION, array() );
			self::$token = 'verify-only-no-new-values-' . (int) ( $manifest['schema_version'] ?? 0 );
		}
		return hash_hmac( 'sha256', $context . "\0" . $value, self::$token );
	}

	private static function short_digest( string $context, string $value ): string {
		return substr( self::digest( $context, $value ), 0, 16 );
	}

	private static function key_number( array $key ): int {
		foreach ( $key as $value ) if ( is_numeric( $value ) ) return max( 1, (int) $value );
		return 1;
	}

	private static function fixture_datetime( int $number ): string {
		return gmdate( 'Y-m-d H:i:s', gmmktime( 0, 0, 0, 1, 1, 2020 ) + max( 0, $number ) );
	}

	private static function table_exists( string $table ): bool {
		global $wpdb;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	private static function delete_option_exact( string $name ): void {
		global $wpdb;
		delete_option( $name );
		$remaining = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$wpdb->options}` WHERE option_name = %s", $name ) );
		if ( ! empty( $wpdb->last_error ) || 0 !== $remaining ) throw new RuntimeException( 'Could not remove a sensitive or unrelated imported option.' );
	}

	private static function assert_identifier( string $identifier ): void {
		if ( ! preg_match( '/^[A-Za-z0-9_]+$/', $identifier ) ) throw new RuntimeException( 'Imported fixture contains an unsafe SQL identifier.' );
	}

	private static function require( bool $condition, string $message ): void {
		if ( ! $condition ) throw new RuntimeException( $message );
	}
}

Free_Library_Production_Derived_Fixture_Sanitizer::run( array_slice( $argv ?? array(), 1 ) );
