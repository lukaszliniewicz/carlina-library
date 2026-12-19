<?php
/**
 * Native WordPress rehearsal for taxonomy deletion session ownership.
 *
 * The caller provides an already bootstrapped disposable WordPress CLI. This
 * file is passive until `filecmd_taxonomy_owner_cases()` is called.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

/**
 * Exercise taxonomy deletion ownership against three native Library tables.
 *
 * @return array<string,int|float> Compact outcome flags and one operation measurement.
 * @throws RuntimeException When a fixed precondition or behavioral assertion fails.
 */
function filecmd_taxonomy_owner_cases(): array {
	$assert = static function ( bool $condition, string $code ): void {
		if ( ! $condition ) {
			throw new RuntimeException( 'filecmd_taxonomy_owner:' . esc_html( $code ) );
		}
	};

	$assert(
		'cli' === PHP_SAPI
		&& defined( 'WP_CLI' )
		&& true === WP_CLI
		&& defined( 'ABSPATH' )
		&& class_exists( 'wpdb' )
		&& class_exists( 'WP_REST_Request' )
		&& function_exists( 'get_current_user_id' )
		&& function_exists( 'wp_set_current_user' )
		&& function_exists( 'wp_using_ext_object_cache' )
		&& defined( 'DB_NAME' )
		&& 1 === preg_match( '/\Afl_taxonomy_rehearsal_[a-f0-9]{8}\z/', (string) DB_NAME )
		&& '1' === getenv( 'FL_TAXONOMY_OWNER_REHEARSAL' )
		&& 8 === PHP_MAJOR_VERSION
		&& 2 === PHP_MINOR_VERSION
		&& function_exists( 'posix_geteuid' )
		&& 33 === posix_geteuid(),
		'native_cli_runtime_guard'
	);
	$assert(
		defined( 'DB_USER' )
		&& defined( 'DB_PASSWORD' )
		&& defined( 'DB_HOST' )
		&& is_string( DB_USER )
		&& is_string( DB_PASSWORD )
		&& is_string( DB_HOST ),
		'database_constants_missing'
	);

	$root        = dirname( __DIR__, 2 );
	$plugin_root = realpath( $root . '/free-library' );
	$assert( is_string( $plugin_root ), 'plugin_root_missing' );
	if ( defined( 'FREE_LIBRARY_PLUGIN_DIR' ) ) {
		$configured_plugin_root = realpath( rtrim( (string) FREE_LIBRARY_PLUGIN_DIR, '/\\' ) );
		$assert( is_string( $configured_plugin_root ) && $plugin_root === $configured_plugin_root, 'plugin_root_mismatch' );
	}

	$declarations      = array(
		$plugin_root . '/includes/class-free-library-database.php',
		$plugin_root . '/includes/class-free-library-rest-api.php',
		$plugin_root . '/includes/core/class-free-library-transaction-state.php',
		$plugin_root . '/includes/free-library-helpers.php',
		$plugin_root . '/includes/core/class-free-library-membership-adapter.php',
		$plugin_root . '/includes/core/class-free-library-lms-projection-classifier.php',
		$plugin_root . '/includes/free-library-public-cache.php',
		$plugin_root . '/includes/rest-api/class-free-library-rest-taxonomies-controller.php',
		$plugin_root . '/includes/core/class-free-library-term-input-contract.php',
	);
	$preloaded_classes = array(
		'Free_Library_Database'                   => $declarations[0],
		'Free_Library_REST_API'                   => $declarations[1],
		'Free_Library_Transaction_State'          => $declarations[2],
		'Free_Library_Membership_Adapter'         => $declarations[4],
		'Free_Library_LMS_Projection_Classifier'  => $declarations[5],
		'Free_Library_REST_Taxonomies_Controller' => $declarations[7],
		'Free_Library_Term_Input_Contract'        => $declarations[8],
	);
	foreach ( $preloaded_classes as $class_name => $expected_file ) {
		if ( class_exists( $class_name, false ) ) {
			$loaded_file = ( new ReflectionClass( $class_name ) )->getFileName();
			$assert( is_string( $loaded_file ) && realpath( $expected_file ) === realpath( $loaded_file ), 'conflicting_plugin_class_preloaded' );
		}
	}
	$preloaded_functions = array(
		'free_library_assert_item_library_writable' => $declarations[3],
		'free_library_get_public_cache_version'     => $declarations[6],
		'free_library_bump_public_cache_version'    => $declarations[6],
	);
	foreach ( $preloaded_functions as $function_name => $expected_file ) {
		if ( function_exists( $function_name ) ) {
			$loaded_file = ( new ReflectionFunction( $function_name ) )->getFileName();
			$assert( is_string( $loaded_file ) && realpath( $expected_file ) === realpath( $loaded_file ), 'conflicting_plugin_function_preloaded' );
		}
	}
	foreach ( $declarations as $declaration ) {
		$assert( is_file( $declaration ) && is_readable( $declaration ), 'required_declaration_missing' );
		require_once $declaration;
	}
	$assert(
		class_exists( 'Free_Library_Database', false )
		&& class_exists( 'Free_Library_REST_API', false )
		&& class_exists( 'Free_Library_Transaction_State', false )
		&& class_exists( 'Free_Library_Membership_Adapter', false )
		&& class_exists( 'Free_Library_LMS_Projection_Classifier', false )
		&& class_exists( 'Free_Library_REST_Taxonomies_Controller', false )
		&& class_exists( 'Free_Library_Term_Input_Contract', false )
		&& function_exists( 'free_library_assert_item_library_writable' )
		&& function_exists( 'free_library_get_public_cache_version' )
		&& function_exists( 'free_library_bump_public_cache_version' ),
		'actual_declarations_unavailable'
	);
	$assert( ! function_exists( 'iarf_user_is_approved' ), 'unexpected_network_membership_authority' );
	$cache        = $GLOBALS['wp_object_cache'] ?? null;
	$cache_source = is_object( $cache ) ? ( new ReflectionClass( $cache ) )->getFileName() : false;
	$assert(
		in_array( wp_using_ext_object_cache(), array( false, null ), true )
		&& is_object( $cache )
		&& 'WP_Object_Cache' === get_class( $cache )
		&& is_string( $cache_source )
		&& realpath( ABSPATH . WPINC . '/class-wp-object-cache.php' ) === realpath( $cache_source )
		&& ! is_file( WP_CONTENT_DIR . '/object-cache.php' ),
		'external_object_cache_not_disposable'
	);

	$bootstrap_db = $GLOBALS['wpdb'] ?? null;
	$assert( $bootstrap_db instanceof wpdb, 'bootstrap_database_unavailable' );
	$prefix = $bootstrap_db->prefix;
	$assert( is_string( $prefix ) && '' !== $prefix, 'bootstrap_prefix_invalid' );

	$driver = new class( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST ) extends wpdb {
		/**
		 * Canonical items table used for related-item read matching.
		 *
		 * @var string
		 */
		public string $taxonomy_owner_items_table = '';
		/**
		 * Canonical relationships table used for related-item read matching.
		 *
		 * @var string
		 */
		public string $taxonomy_owner_relationships_table = '';
		/**
		 * Options table used to identify the permitted cache-option write.
		 *
		 * @var string
		 */
		public string $taxonomy_owner_options_table = '';
		/**
		 * Whether the controller operation should be observed.
		 *
		 * @var bool
		 */
		public bool $taxonomy_owner_tracking = false;
		/**
		 * Bounded categories observed during the controller operation.
		 *
		 * @var string[]
		 */
		public array $taxonomy_owner_events = array();
		/**
		 * One-shot interceptor for the actual related-items read.
		 *
		 * @var Closure|null
		 */
		public ?Closure $taxonomy_owner_related_read_interceptor = null;
		/**
		 * One-shot fixed transaction-control acknowledgement fault.
		 *
		 * @var string
		 */
		public string $taxonomy_owner_control_fault = '';
		/**
		 * Native results and acknowledgements for transaction control statements.
		 *
		 * @var array<int,array{kind:string,native:mixed,ack:mixed}>
		 */
		public array $taxonomy_owner_control_results = array();
		/**
		 * Number of related-item reads observed during the current operation.
		 *
		 * @var int
		 */
		public int $taxonomy_owner_related_reads = 0;

		/**
		 * Observe real wpdb results and apply one explicitly armed fixture fault.
		 *
		 * @param string $query SQL supplied by the real controller or fixture.
		 * @return mixed Native query result or the bounded malformed acknowledgement.
		 */
		public function query( $query ) {
			$sql  = is_string( $query ) ? trim( $query ) : '';
			$kind = $this->taxonomy_owner_query_kind( $sql );
			if ( $this->taxonomy_owner_tracking ) {
				$this->taxonomy_owner_events[] = $kind;
				if ( 'related_read' === $kind ) {
					++$this->taxonomy_owner_related_reads;
				}
			}

			if ( 'commit' === $kind && 'commit_before_native' === $this->taxonomy_owner_control_fault ) {
				$this->taxonomy_owner_control_fault     = '';
				$this->last_error                       = 'Synthetic taxonomy owner commit failure.';
				$this->taxonomy_owner_control_results[] = array(
					'kind'   => 'commit',
					'native' => null,
					'ack'    => false,
				);
				return false;
			}

			if ( 'related_read' === $kind && $this->taxonomy_owner_related_read_interceptor instanceof Closure ) {
				$interceptor                                   = $this->taxonomy_owner_related_read_interceptor;
				$this->taxonomy_owner_related_read_interceptor = null;
				$native_called                                 = false;
				$native_envelope                               = null;
				$native                                        = function ( ?string $replacement_query = null ) use ( $query, &$native_called, &$native_envelope ) {
					$native_called   = true;
					$result          = parent::query( null === $replacement_query ? $query : $replacement_query );
					$native_envelope = array(
						'last_result' => $this->last_result,
						'num_rows'    => $this->num_rows,
						'last_error'  => $this->last_error,
					);
					return $result;
				};
				try {
					return $interceptor( $this, $sql, $native );
				} finally {
					if ( $native_called && is_array( $native_envelope ) ) {
						$this->last_result = $native_envelope['last_result'];
						$this->num_rows    = $native_envelope['num_rows'];
						$this->last_error  = $native_envelope['last_error'];
					}
				}
			}

			if ( in_array( $kind, array( 'commit', 'rollback' ), true ) && in_array( $this->taxonomy_owner_control_fault, array( 'commit_after_native', 'rollback_after_native' ), true ) ) {
				$fault_kind = $this->taxonomy_owner_control_fault;
				if ( ( 'commit' === $kind && 'commit_after_native' === $fault_kind ) || ( 'rollback' === $kind && 'rollback_after_native' === $fault_kind ) ) {
					$this->taxonomy_owner_control_fault     = '';
					$native_result                          = parent::query( $query );
					$this->taxonomy_owner_control_results[] = array(
						'kind'   => $kind,
						'native' => $native_result,
						'ack'    => 'malformed',
					);
					return 'taxonomy_owner_malformed_acknowledgement';
				}
			}

			$native_result = parent::query( $query );
			if ( in_array( $kind, array( 'start', 'commit', 'rollback' ), true ) ) {
				$this->taxonomy_owner_control_results[] = array(
					'kind'   => $kind,
					'native' => $native_result,
					'ack'    => $native_result,
				);
			}
			return $native_result;
		}

		/**
		 * Classify fixed controller statements without retaining SQL text.
		 *
		 * @param string $query Native query text.
		 * @return string Bounded event kind.
		 */
		private function taxonomy_owner_query_kind( string $query ): string {
			$upper = strtoupper( ltrim( $query ) );
			if ( str_starts_with( $upper, 'START TRANSACTION' ) ) {
				return 'start';
			}
			if ( str_starts_with( $upper, 'COMMIT' ) ) {
				return 'commit';
			}
			if ( str_starts_with( $upper, 'ROLLBACK' ) ) {
				return 'rollback';
			}
			if ( str_starts_with( $upper, 'SAVEPOINT' ) || str_starts_with( $upper, 'RELEASE SAVEPOINT' ) ) {
				return 'savepoint';
			}
			if (
				( str_starts_with( $upper, 'UPDATE' ) || str_starts_with( $upper, 'INSERT' ) )
				&& '' !== $this->taxonomy_owner_options_table
				&& str_contains( $query, $this->taxonomy_owner_options_table )
				&& str_contains( $query, 'free_library_public_cache_version' )
			) {
				return 'cache_option_write';
			}
			if ( str_starts_with( $upper, 'INSERT' ) || str_starts_with( $upper, 'UPDATE' ) || str_starts_with( $upper, 'DELETE' ) || str_starts_with( $upper, 'REPLACE' ) ) {
				return 'dml';
			}
			if (
				str_starts_with( $upper, 'SELECT I.* FROM' )
				&& str_contains( $query, $this->taxonomy_owner_items_table )
				&& str_contains( $query, $this->taxonomy_owner_relationships_table )
				&& str_contains( $upper, 'ORDER BY I.ID ASC FOR UPDATE' )
			) {
				return 'related_read';
			}
			return 'read';
		}
	};

	$observer                      = null;
	$replacement_connections       = array();
	$owned_connections             = array();
	$created_tables                = array();
	$preexisting_cache_row         = null;
	$baseline_options              = null;
	$expected_final_options        = null;
	$baseline_tables               = null;
	$terms_table                   = null;
	$items_table                   = null;
	$relationships_table           = null;
	$previous_user                 = get_current_user_id();
	$cache_initialized             = false;
	$cache_initialization_started  = false;
	$connection_suppression_states = array();
	$cleanup_errors                = array();
	$outcomes                      = array();

	$driver->set_prefix( $prefix );
	$connection_suppression_states[ spl_object_id( $driver ) ] = $driver->suppress_errors( true );
	$observer = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
	$observer->set_prefix( $prefix );
	$connection_suppression_states[ spl_object_id( $observer ) ] = $observer->suppress_errors( true );
	$owned_connections[] = $driver;
	$owned_connections[] = $observer;

	try {
		$assert( $bootstrap_db !== $driver && $observer !== $driver, 'fixture_connection_identity_invalid' );
		$assert( Free_Library_Transaction_State::is_active( $bootstrap_db ) === false, 'bootstrap_transaction_not_idle' );
		$assert( Free_Library_Transaction_State::is_active( $driver ) === false, 'fixture_transaction_not_idle' );
		$assert( Free_Library_Transaction_State::is_active( $observer ) === false, 'observer_transaction_not_idle' );

		$driver_database   = $driver->get_var( 'SELECT DATABASE()' );
		$observer_database = $observer->get_var( 'SELECT DATABASE()' );
		$driver_id         = $driver->get_var( 'SELECT CONNECTION_ID()' );
		$observer_id       = $observer->get_var( 'SELECT CONNECTION_ID()' );
		$assert(
			DB_NAME === $driver_database
			&& DB_NAME === $observer_database
			&& (string) $driver_id !== (string) $observer_id
			&& '' === $driver->last_error
			&& '' === $observer->last_error,
			'fixture_database_binding_invalid'
		);

		$tables              = Free_Library_Database::instance();
		$terms_table         = $tables->get_table_name( 'terms' );
		$items_table         = $tables->get_table_name( 'items' );
		$relationships_table = $tables->get_table_name( 'term_relationships' );
		$assert(
			$prefix . 'free_library_terms' === $terms_table
			&& $prefix . 'free_library_items' === $items_table
			&& $prefix . 'free_library_term_relationships' === $relationships_table,
			'canonical_table_map_invalid'
		);
		$driver->taxonomy_owner_items_table         = $items_table;
		$driver->taxonomy_owner_relationships_table = $relationships_table;
		$GLOBALS['wpdb']                            = $driver;

		$option_rows = static function ( wpdb $connection, string $options_table, string $name ) use ( $assert ): array {
			$connection->last_error = '';
			$rows                   = $connection->get_results(
				$connection->prepare(
					'SELECT option_id, option_name, option_value, autoload FROM %i WHERE option_name = %s ORDER BY option_id LIMIT 2',
					$options_table,
					$name
				),
				ARRAY_A
			);
			$assert( is_array( $rows ) && count( $rows ) <= 1 && '' === $connection->last_error, 'selected_option_snapshot_unavailable' );
			foreach ( $rows as $row ) {
				$assert(
					is_array( $row )
					&& array( 'option_id', 'option_name', 'option_value', 'autoload' ) === array_keys( $row )
					&& $name === $row['option_name'],
					'selected_option_row_invalid'
				);
			}
			return $rows;
		};

		$options_table = $observer->options;
		$assert( is_string( $options_table ) && $prefix . 'options' === $options_table, 'options_table_invalid' );
		$driver->taxonomy_owner_options_table = $options_table;
		$prior_cache_rows                     = $option_rows( $observer, $options_table, 'free_library_public_cache_version' );
		$assert( count( $prior_cache_rows ) <= 1, 'cache_option_duplicate' );
		$preexisting_cache_row = $prior_cache_rows[0] ?? null;

		wp_set_current_user( 1 );
		$administrator = get_user_by( 'id', 1 );
		$assert(
			$administrator instanceof WP_User
			&& 1 === (int) $administrator->ID
			&& 1 === get_current_user_id()
			&& user_can( $administrator, 'manage_options' )
			&& Free_Library_Membership_Adapter::is_approved_principal( 1 ),
			'administrator_one_unavailable'
		);
		$cache_initialization_started = true;
		$cache_before_init            = free_library_get_public_cache_version();
		$cache_initialized            = true;
		$assert( is_string( $cache_before_init ) && '' !== $cache_before_init, 'public_cache_initialization_failed' );

		$options_image = static function ( wpdb $connection, string $table ) use ( $assert ): array {
			$connection->last_error = '';
			$rows                   = $connection->get_results(
				$connection->prepare( 'SELECT option_id, option_name, option_value, autoload FROM %i ORDER BY option_id', $table ),
				ARRAY_A
			);
			$assert( is_array( $rows ) && '' === $connection->last_error, 'complete_options_snapshot_unavailable' );
			foreach ( $rows as $row ) {
				$assert(
					is_array( $row )
					&& array( 'option_id', 'option_name', 'option_value', 'autoload' ) === array_keys( $row ),
					'complete_options_row_invalid'
				);
			}
			return $rows;
		};

		$table_census = static function ( wpdb $connection ) use ( $assert ): array {
			$connection->last_error = '';
			$names                  = $connection->get_col( 'SHOW TABLES' );
			$assert( is_array( $names ) && '' === $connection->last_error, 'table_census_unavailable' );
			sort( $names, SORT_STRING );
			return $names;
		};

		$table_image = static function ( wpdb $connection, string $kind, string $table ) use ( $assert ): array {
			$sql = match ( $kind ) {
				'terms'         => $connection->prepare( 'SELECT * FROM %i ORDER BY term_id', $table ),
				'items'         => $connection->prepare( 'SELECT * FROM %i ORDER BY id', $table ),
				'relationships' => $connection->prepare( 'SELECT * FROM %i ORDER BY term_id, item_id', $table ),
				default         => '',
			};
			$assert( is_string( $sql ) && '' !== $sql, 'table_image_query_invalid' );
			$connection->last_error = '';
			$rows                   = $connection->get_results( $sql, ARRAY_A );
			$assert( is_array( $rows ) && '' === $connection->last_error && array_is_list( $rows ), 'table_image_unavailable' );
			return $rows;
		};

		$snapshot = static function () use ( $observer, $terms_table, $items_table, $relationships_table, $table_image ): array {
			return array(
				'terms'         => $table_image( $observer, 'terms', $terms_table ),
				'items'         => $table_image( $observer, 'items', $items_table ),
				'relationships' => $table_image( $observer, 'relationships', $relationships_table ),
			);
		};

		$assert_no_cache_write            = static function ( array $before, array $after, array $events ) use ( $assert ): void {
			$assert( $before === $after, 'failure_changed_options' );
			$assert( ! in_array( 'cache_option_write', $events, true ), 'failure_attempted_cache_option_write' );
		};
		$assert_only_cache_option_changed = static function ( array $before, array $after ) use ( $assert ): void {
			$cache_name  = 'free_library_public_cache_version';
			$before_rest = array_values( array_filter( $before, static fn( array $row ): bool => $cache_name !== $row['option_name'] ) );
			$after_rest  = array_values( array_filter( $after, static fn( array $row ): bool => $cache_name !== $row['option_name'] ) );
			$before_row  = array_values( array_filter( $before, static fn( array $row ): bool => $cache_name === $row['option_name'] ) );
			$after_row   = array_values( array_filter( $after, static fn( array $row ): bool => $cache_name === $row['option_name'] ) );
			$assert( $before_rest === $after_rest && 1 === count( $before_row ) && 1 === count( $after_row ), 'success_changed_unrelated_options' );
			$assert(
				$before_row[0]['option_id'] === $after_row[0]['option_id']
				&& $cache_name === $after_row[0]['option_name']
				&& $before_row[0]['option_value'] !== $after_row[0]['option_value']
				&& 1 === preg_match( '/\A[a-f0-9]{32}\z/', (string) $after_row[0]['option_value'] ),
				'public_cache_option_change_invalid'
			);
		};

		$response_status = static function ( mixed $response ): int {
			if ( $response instanceof WP_Error ) {
				$data = $response->get_error_data();
				return is_array( $data ) && is_int( $data['status'] ?? null ) ? $data['status'] : 0;
			}
			return $response instanceof WP_REST_Response ? $response->get_status() : 0;
		};
		$response_code   = static function ( mixed $response ): string {
			return $response instanceof WP_Error ? $response->get_error_code() : '';
		};

		$baseline_options       = $options_image( $observer, $options_table );
		$baseline_tables        = $table_census( $observer );
		$expected_final_options = array_values(
			array_filter(
				$baseline_options,
				static fn( array $row ): bool => 'free_library_public_cache_version' !== $row['option_name']
			)
		);
		if ( is_array( $preexisting_cache_row ) ) {
			$expected_final_options[] = $preexisting_cache_row;
		}
		usort( $expected_final_options, static fn( array $left, array $right ): int => (int) $left['option_id'] <=> (int) $right['option_id'] );
		$assert(
			! in_array( $terms_table, $baseline_tables, true )
			&& ! in_array( $items_table, $baseline_tables, true )
			&& ! in_array( $relationships_table, $baseline_tables, true ),
			'owned_tables_preexist'
		);

		$create_table = static function ( string $sql, string $table ) use ( $driver, $assert, &$created_tables ): void {
			$driver->last_error = '';
			$result             = $driver->query( $sql );
			$assert( true === $result && '' === $driver->last_error, 'owned_table_create_failed' );
			$created_tables[] = $table;
		};
		$create_table(
			$driver->prepare(
				'CREATE TABLE %i (term_id BIGINT(20) UNSIGNED NOT NULL, taxonomy VARCHAR(32) NOT NULL, name VARCHAR(200) NOT NULL, PRIMARY KEY (term_id), KEY taxonomy (taxonomy)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
				$terms_table
			),
			$terms_table
		);
		$create_table(
			$driver->prepare(
				'CREATE TABLE %i (id BIGINT(20) UNSIGNED NOT NULL, title VARCHAR(255) NOT NULL, lms_mode TINYINT(1) NOT NULL DEFAULT 0, extra_data LONGTEXT NULL, PRIMARY KEY (id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
				$items_table
			),
			$items_table
		);
		$create_table(
			$driver->prepare(
				'CREATE TABLE %i (item_id BIGINT(20) UNSIGNED NOT NULL, term_id BIGINT(20) UNSIGNED NOT NULL, PRIMARY KEY (item_id, term_id), KEY term_id (term_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
				$relationships_table
			),
			$relationships_table
		);

		$engine_rows = $observer->get_results(
			$observer->prepare(
				'SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (%s, %s, %s) ORDER BY TABLE_NAME',
				$terms_table,
				$items_table,
				$relationships_table
			),
			ARRAY_A
		);
		$assert(
			is_array( $engine_rows )
			&& 3 === count( $engine_rows )
			&& array_is_list( $engine_rows )
			&& array_reduce( $engine_rows, static fn( bool $valid, array $row ): bool => $valid && 'InnoDB' === ( $row['ENGINE'] ?? null ), true )
			&& '' === $observer->last_error,
			'owned_tables_not_innodb'
		);

		$seed = static function ( int $related_item, bool $owned, bool $ambiguous ) use ( $driver, $terms_table, $items_table, $relationships_table, $assert ): void {
			$driver->taxonomy_owner_tracking                 = false;
			$driver->taxonomy_owner_related_read_interceptor = null;
			$driver->taxonomy_owner_control_fault            = '';
			$driver->taxonomy_owner_events                   = array();
			$driver->taxonomy_owner_control_results          = array();
			$driver->taxonomy_owner_related_reads            = 0;
			$driver->last_error                              = '';
			foreach ( array( $relationships_table, $terms_table, $items_table ) as $table ) {
				$result = $driver->query( $driver->prepare( 'DELETE FROM %i', $table ) );
				$assert( is_int( $result ) && $result >= 0 && '' === $driver->last_error, 'synthetic_table_reset_failed' );
			}

			foreach ( array( array( 50, 'target' ), array( 60, 'unrelated' ) ) as $term ) {
				$inserted = $driver->insert(
					$terms_table,
					array(
						'term_id'  => $term[0],
						'taxonomy' => 'type',
						'name'     => $term[1],
					),
					array( '%d', '%s', '%s' )
				);
				$assert( 1 === $inserted && '' === $driver->last_error, 'synthetic_term_seed_failed' );
			}

			$items = array(
				501 => array(
					'title'      => 'Fixture owned or ordinary item',
					'lms_mode'   => $owned ? 1 : 0,
					'extra_data' => $owned ? wp_json_encode(
						array(
							'lms_course_id'   => 901,
							'lms_sync_mode'   => 'owned',
							'lms_entity_type' => 'course',
						)
					) : '',
				),
				502 => array(
					'title'      => 'Fixture ambiguous item',
					'lms_mode'   => $ambiguous ? 1 : 0,
					'extra_data' => $ambiguous ? wp_json_encode(
						array(
							'lms_course_id'   => 902,
							'lms_entity_type' => 'course',
						)
					) : '',
				),
				503 => array(
					'title'      => 'Fixture unrelated standalone item',
					'lms_mode'   => 0,
					'extra_data' => '',
				),
			);
			foreach ( $items as $id => $item ) {
				$inserted = $driver->insert(
					$items_table,
					array(
						'id'         => $id,
						'title'      => $item['title'],
						'lms_mode'   => $item['lms_mode'],
						'extra_data' => $item['extra_data'],
					),
					array( '%d', '%s', '%d', '%s' )
				);
				$assert( 1 === $inserted && '' === $driver->last_error, 'synthetic_item_seed_failed' );
			}

			foreach ( array( array( $related_item, 50 ), array( 503, 60 ) ) as $relationship ) {
				$inserted = $driver->insert(
					$relationships_table,
					array(
						'item_id' => $relationship[0],
						'term_id' => $relationship[1],
					),
					array( '%d', '%d' )
				);
				$assert( 1 === $inserted && '' === $driver->last_error, 'synthetic_relationship_seed_failed' );
			}
		};

		$case_preimage = static function ( int $related_item = 501, bool $owned = false, bool $ambiguous = true ) use ( $driver, $observer, $seed, $assert, $snapshot, $options_image, $options_table ): array {
			$seed( $related_item, $owned, $ambiguous );
			$assert( false === Free_Library_Transaction_State::is_active( $driver ), 'case_seed_left_transaction_active' );
			return array(
				'tables'  => $snapshot(),
				'options' => $options_image( $observer, $options_table ),
			);
		};

		$controller                   = new Free_Library_REST_Taxonomies_Controller();
		$invoke                       = static function ( int $term_id ) use ( $controller ): mixed {
			$request = new WP_REST_Request( 'DELETE', '/free-library/v1/taxonomies/type/terms/' . $term_id );
			$request->set_url_params(
				array(
					'taxonomy' => 'type',
					'id'       => (string) $term_id,
				)
			);
			return $controller->delete_term( $request );
		};
		$run                          = static function ( int $term_id ) use ( $driver, $invoke ): array {
			$driver->taxonomy_owner_tracking        = true;
			$driver->taxonomy_owner_events          = array();
			$driver->taxonomy_owner_control_results = array();
			$started_at                             = hrtime( true );
			try {
				$response   = $invoke( $term_id );
				$elapsed_ns = hrtime( true ) - $started_at;
			} finally {
				$driver->taxonomy_owner_tracking                 = false;
				$driver->taxonomy_owner_related_read_interceptor = null;
			}
			return array(
				'response'   => $response,
				'events'     => $driver->taxonomy_owner_events,
				'controls'   => $driver->taxonomy_owner_control_results,
				'related'    => $driver->taxonomy_owner_related_reads,
				'elapsed_ms' => round( $elapsed_ns / 1000000, 3 ),
			);
		};
		$assert_images_same           = static function ( array $before, array $after, string $code ) use ( $assert ): void {
			$assert( $before === $after, $code );
		};
		$expected_deleted_target      = static function ( array $before ) use ( $assert ): array {
			$expected                  = $before;
			$expected['terms']         = array_values( array_filter( $before['terms'], static fn( array $row ): bool => '50' !== (string) $row['term_id'] ) );
			$expected['relationships'] = array_values( array_filter( $before['relationships'], static fn( array $row ): bool => '50' !== (string) $row['term_id'] ) );
			$assert( count( $before['terms'] ) >= 2 && count( $before['relationships'] ) >= 2, 'case_preimage_incomplete' );
			return $expected;
		};
		$assert_generic_500           = static function ( mixed $response ) use ( $assert, $response_status, $response_code ): void {
			$assert( 500 === $response_status( $response ) && 'db_error' === $response_code( $response ), 'expected_generic_database_500' );
		};
		$connection_id                = static function ( wpdb $connection ) use ( $assert ): string {
			$connection->last_error = '';
			$value                  = $connection->get_var( 'SELECT CONNECTION_ID()' );
			$id                     = is_int( $value ) || is_string( $value ) ? (string) $value : '';
			$assert( 1 === preg_match( '/\A[1-9][0-9]*\z/', $id ) && '' === $connection->last_error, 'connection_id_unavailable' );
			return $id;
		};
		$start_fixture_transaction    = static function ( wpdb $connection ) use ( $assert ): void {
			$connection->last_error = '';
			$result                 = $connection->query( 'START TRANSACTION' );
			$assert( in_array( $result, array( 0, 1 ), true ) && '' === $connection->last_error, 'fixture_transaction_start_failed' );
		};
		$write_witness                = static function ( wpdb $connection, string $table, string $name ) use ( $assert ): void {
			$connection->last_error = '';
			$updated                = $connection->update( $table, array( 'name' => $name ), array( 'term_id' => 60 ), array( '%s' ), array( '%d' ) );
			$assert( 1 === $updated && '' === $connection->last_error, 'fixture_witness_update_failed' );
		};
		$rollback_fixture_transaction = static function ( wpdb $connection ) use ( $assert ): void {
			$active = Free_Library_Transaction_State::is_active( $connection );
			$assert( true === $active, 'fixture_transaction_witness_missing_before_rollback' );
			$connection->last_error = '';
			$result                 = $connection->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			$assert(
				in_array( $result, array( 0, 1 ), true )
				&& '' === $connection->last_error
				&& false === Free_Library_Transaction_State::is_active( $connection ),
				'fixture_transaction_rollback_failed'
			);
		};

		$case           = $case_preimage();
		$before_options = $case['options'];
		$before_tables  = $case['tables'];
		$queries_before = $driver->num_queries;
		$success        = $run( 50 );
		$queries_after  = $driver->num_queries;
		$after_tables   = $snapshot();
		$after_options  = $options_image( $observer, $options_table );
		$success_data   = $success['response'] instanceof WP_REST_Response ? $success['response']->get_data() : null;
		$assert(
			200 === $response_status( $success['response'] )
			&& is_array( $success_data )
			&& 50 === (int) ( $success_data['id'] ?? 0 )
			&& 1 === $success['related']
			&& count( array_filter( $success['controls'], static fn( array $control ): bool => 'commit' === $control['kind'] && 0 === $control['native'] && 0 === $control['ack'] ) ) === 1,
			'valid_delete_not_confirmed'
		);
		$commit_position      = array_search( 'commit', $success['events'], true );
		$cache_write_position = array_search( 'cache_option_write', $success['events'], true );
		$assert(
			is_int( $commit_position )
			&& is_int( $cache_write_position )
			&& $commit_position < $cache_write_position
			&& 1 === count( array_keys( $success['events'], 'cache_option_write', true ) ),
			'cache_option_write_not_after_commit'
		);
		$assert( $expected_deleted_target( $before_tables ) === $after_tables, 'valid_delete_table_delta_invalid' );
		$assert_only_cache_option_changed( $before_options, $after_options );
		$assert( is_int( $queries_before ) && is_int( $queries_after ) && $queries_after >= $queries_before, 'query_measurement_invalid' );
		$outcomes['committed_delete']  = 1;
		$outcomes['num_queries_delta'] = $queries_after - $queries_before;
		$outcomes['elapsed_ms']        = $success['elapsed_ms'];

		$case          = $case_preimage( 501, true, true );
		$owner_before  = $case['tables'];
		$owner_options = $case['options'];
		$owner_result  = $run( 50 );
		$assert( 409 === $response_status( $owner_result['response'] ), 'owned_item_did_not_return_409' );
		$assert_images_same( $owner_before, $snapshot(), 'owned_item_changed_tables' );
		$assert_no_cache_write( $owner_options, $options_image( $observer, $options_table ), $owner_result['events'] );

		$case              = $case_preimage( 502, false, true );
		$ambiguous_before  = $case['tables'];
		$ambiguous_options = $case['options'];
		$ambiguous_result  = $run( 50 );
		$assert( 409 === $response_status( $ambiguous_result['response'] ), 'ambiguous_item_did_not_return_409' );
		$assert_images_same( $ambiguous_before, $snapshot(), 'ambiguous_item_changed_tables' );
		$assert_no_cache_write( $ambiguous_options, $options_image( $observer, $options_table ), $ambiguous_result['events'] );

		$case           = $case_preimage();
		$absent_before  = $case['tables'];
		$absent_options = $case['options'];
		$absent_result  = $run( 70 );
		$assert( 404 === $response_status( $absent_result['response'] ), 'absent_term_did_not_return_404' );
		$assert_images_same( $absent_before, $snapshot(), 'absent_term_changed_tables' );
		$assert_no_cache_write( $absent_options, $options_image( $observer, $options_table ), $absent_result['events'] );
		$outcomes['policy_conflicts']    = 1;
		$outcomes['ambiguous_conflicts'] = 1;
		$outcomes['absent_term']         = 1;

		$case           = $case_preimage();
		$before_tables  = $case['tables'];
		$before_options = $case['options'];
		$start_fixture_transaction( $driver );
		$write_witness( $driver, $terms_table, 'caller transaction witness' );
		$assert( true === Free_Library_Transaction_State::is_active( $driver ), 'caller_transaction_not_active_before_delete' );
		$assert(
			'caller transaction witness' === $driver->get_var( $driver->prepare( 'SELECT name FROM %i WHERE term_id = %d', $terms_table, 60 ) ),
			'caller_transaction_witness_not_visible_on_owner'
		);
		$caller_transaction = $run( 50 );
		$assert_generic_500( $caller_transaction['response'] );
		$assert( true === Free_Library_Transaction_State::is_active( $driver ), 'caller_transaction_not_preserved' );
		$assert(
			'caller transaction witness' === $driver->get_var( $driver->prepare( 'SELECT name FROM %i WHERE term_id = %d', $terms_table, 60 ) ),
			'caller_transaction_witness_lost'
		);
		$assert(
			array() === array_values( array_intersect( array( 'start', 'dml', 'commit', 'rollback' ), $caller_transaction['events'] ) ),
			'controller_touched_preexisting_caller_transaction'
		);
		$assert_images_same( $before_tables, $snapshot(), 'caller_transaction_changed_visible_tables' );
		$assert_no_cache_write( $before_options, $options_image( $observer, $options_table ), $caller_transaction['events'] );
		$rollback_fixture_transaction( $driver );
		$assert_images_same( $before_tables, $snapshot(), 'caller_transaction_rollback_changed_preimage' );
		$outcomes['caller_transaction_refusal'] = 1;

		$case           = $case_preimage();
		$before_tables  = $case['tables'];
		$before_options = $case['options'];
		$driver->taxonomy_owner_related_read_interceptor = static function ( wpdb $db, string $query, Closure $native ) use ( $items_table ): mixed {
			$failure_query = $db->prepare( 'SELECT taxonomy_owner_missing_column FROM %i WHERE 1 = 0', $items_table );
			return $native( $failure_query );
		};
		$read_failure                                    = $run( 50 );
		$assert_generic_500( $read_failure['response'] );
		$assert( 1 === $read_failure['related'], 'related_select_failure_not_injected' );
		$assert_images_same( $before_tables, $snapshot(), 'related_select_failure_changed_tables' );
		$assert_no_cache_write( $before_options, $options_image( $observer, $options_table ), $read_failure['events'] );

		$case           = $case_preimage();
		$before_tables  = $case['tables'];
		$before_options = $case['options'];
		$driver->taxonomy_owner_related_read_interceptor = static function ( wpdb $db, string $query, Closure $native ): mixed {
			$native( $query );
			throw new RuntimeException( 'taxonomy_owner_after_read_fault' );
		};
		$read_throw                                      = $run( 50 );
		$assert_generic_500( $read_throw['response'] );
		$assert( 1 === $read_throw['related'], 'related_read_throw_not_injected' );
		$assert_images_same( $before_tables, $snapshot(), 'related_read_throw_changed_tables' );
		$assert_no_cache_write( $before_options, $options_image( $observer, $options_table ), $read_throw['events'] );
		$outcomes['related_read_failure'] = 1;
		$outcomes['related_read_throw']   = 1;

		$case           = $case_preimage();
		$before_tables  = $case['tables'];
		$before_options = $case['options'];
		$replacement    = null;
		$driver->taxonomy_owner_related_read_interceptor = static function ( wpdb $db, string $query, Closure $native ) use ( &$replacement, &$replacement_connections, &$owned_connections, &$connection_suppression_states, $prefix, $terms_table, $write_witness, $start_fixture_transaction ): mixed {
			$native( $query );
			$db->taxonomy_owner_tracking = false;
			try {
				$replacement               = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
				$replacement_connections[] = $replacement;
				$owned_connections[]       = $replacement;
				$replacement->set_prefix( $prefix );
				$connection_suppression_states[ spl_object_id( $replacement ) ] = $replacement->suppress_errors( true );
				$start_fixture_transaction( $replacement );
				$write_witness( $replacement, $terms_table, 'replacement caller witness' );
				$GLOBALS['wpdb'] = $replacement;
			} finally {
				$db->taxonomy_owner_tracking = true;
			}
			return null;
		};
		$rebound = $run( 50 );
		$assert_generic_500( $rebound['response'] );
		$assert( $replacement instanceof wpdb && true === Free_Library_Transaction_State::is_active( $replacement ), 'replacement_caller_transaction_lost' );
		$assert( false === Free_Library_Transaction_State::is_active( $driver ), 'original_session_transaction_not_rolled_back_after_rebind' );
		$original_rollback_controls = array_values(
			array_filter(
				$rebound['controls'],
				static fn( array $control ): bool => 'rollback' === $control['kind'] && in_array( $control['native'], array( 0, 1 ), true ) && $control['native'] === $control['ack']
			)
		);
		$assert( 1 === count( $original_rollback_controls ), 'original_session_rollback_not_confirmed' );
		$related_read_position = array_search( 'related_read', $rebound['events'], true );
		$rebound_after_read    = is_int( $related_read_position ) ? array_slice( $rebound['events'], $related_read_position + 1 ) : array();
		$assert( is_int( $related_read_position ) && ! in_array( 'dml', $rebound_after_read, true ), 'controller_deleted_after_global_rebind' );
		$replacement_name = $replacement->get_var( $replacement->prepare( 'SELECT name FROM %i WHERE term_id = %d', $terms_table, 60 ) );
		$assert( 'replacement caller witness' === $replacement_name, 'replacement_witness_not_retained' );
		$assert_images_same( $before_tables, $snapshot(), 'replacement_rebind_changed_visible_tables' );
		$assert_no_cache_write( $before_options, $options_image( $observer, $options_table ), $rebound['events'] );
		$rollback_fixture_transaction( $replacement );
		$GLOBALS['wpdb'] = $driver;
		$assert_images_same( $before_tables, $snapshot(), 'replacement_witness_rollback_changed_preimage' );
		$outcomes['global_rebind'] = 1;

		$case                  = $case_preimage();
		$before_tables         = $case['tables'];
		$before_options        = $case['options'];
		$successor_event_start = null;
		$driver->taxonomy_owner_related_read_interceptor = static function ( wpdb $db, string $query, Closure $native ) use ( &$successor_event_start, $terms_table, $write_witness, $start_fixture_transaction ): mixed {
			$native( $query );
			$successor_event_start       = count( $db->taxonomy_owner_events );
			$db->taxonomy_owner_tracking = false;
			try {
				$db->query( 'COMMIT' );
				$start_fixture_transaction( $db );
				$write_witness( $db, $terms_table, 'successor caller witness' );
			} finally {
				$db->taxonomy_owner_tracking = true;
			}
			return null;
		};
		$successor                                       = $run( 50 );
		$assert_generic_500( $successor['response'] );
		$assert( true === Free_Library_Transaction_State::is_active( $driver ), 'same_session_successor_transaction_lost' );
		$successor_name = $driver->get_var( $driver->prepare( 'SELECT name FROM %i WHERE term_id = %d', $terms_table, 60 ) );
		$assert( 'successor caller witness' === $successor_name, 'same_session_successor_witness_lost' );
		$successor_events = is_int( $successor_event_start ) ? array_slice( $successor['events'], $successor_event_start ) : array();
		$assert(
			is_int( $successor_event_start )
			&& ! array_intersect( array( 'start', 'commit', 'rollback', 'dml' ), $successor_events ),
			'controller_touched_same_session_successor'
		);
		$assert_images_same( $before_tables, $snapshot(), 'same_session_successor_changed_visible_tables' );
		$assert_no_cache_write( $before_options, $options_image( $observer, $options_table ), $successor['events'] );
		$rollback_fixture_transaction( $driver );
		$assert_images_same( $before_tables, $snapshot(), 'same_session_successor_rollback_changed_preimage' );
		$outcomes['same_session_successor'] = 1;

		$case              = $case_preimage();
		$before_tables     = $case['tables'];
		$before_options    = $case['options'];
		$old_connection_id = $connection_id( $driver );
		$new_connection_id = null;
		$driver->taxonomy_owner_related_read_interceptor = static function ( wpdb $db, string $query, Closure $native ) use ( &$new_connection_id, $old_connection_id, $terms_table, $write_witness, $start_fixture_transaction, $connection_id, $assert ): mixed {
			$native( $query );
			$db->taxonomy_owner_tracking = false;
			try {
				$closed = $db->close();
				$assert( true === $closed, 'old_test_connection_close_failed' );
				$connected = $db->db_connect( false );
				$assert( true === $connected, 'public_db_connect_reopen_failed' );
				$new_connection_id = $connection_id( $db );
				$assert( $old_connection_id !== $new_connection_id, 'public_db_connect_reused_session' );
				$start_fixture_transaction( $db );
				$write_witness( $db, $terms_table, 'reconnected caller witness' );
			} finally {
				$db->taxonomy_owner_tracking = true;
			}
			return null;
		};
		$reconnected                                     = $run( 50 );
		$assert_generic_500( $reconnected['response'] );
		$assert( is_string( $new_connection_id ) && $old_connection_id !== $new_connection_id, 'connection_generation_change_unproved' );
		$assert( true === Free_Library_Transaction_State::is_active( $driver ), 'reconnected_successor_transaction_lost' );
		$reconnected_name = $driver->get_var( $driver->prepare( 'SELECT name FROM %i WHERE term_id = %d', $terms_table, 60 ) );
		$assert( 'reconnected caller witness' === $reconnected_name, 'reconnected_successor_witness_lost' );
		$related_read_position  = array_search( 'related_read', $reconnected['events'], true );
		$reconnected_after_read = is_int( $related_read_position ) ? array_slice( $reconnected['events'], $related_read_position + 1 ) : array();
		$assert(
			is_int( $related_read_position )
			&& ! array_intersect( array( 'start', 'commit', 'rollback', 'dml' ), $reconnected_after_read ),
			'controller_touched_reconnected_successor'
		);
		$assert_images_same( $before_tables, $snapshot(), 'reconnected_successor_changed_visible_tables' );
		$assert_no_cache_write( $before_options, $options_image( $observer, $options_table ), $reconnected['events'] );
		$rollback_fixture_transaction( $driver );
		$assert_images_same( $before_tables, $snapshot(), 'reconnected_successor_rollback_changed_preimage' );
		$outcomes['reconnected_session'] = 1;

		$case                                 = $case_preimage();
		$before_tables                        = $case['tables'];
		$before_options                       = $case['options'];
		$driver->taxonomy_owner_control_fault = 'commit_before_native';
		$commit_failure                       = $run( 50 );
		$assert_generic_500( $commit_failure['response'] );
		$assert(
			array_filter( $commit_failure['controls'], static fn( array $control ): bool => 'commit' === $control['kind'] && null === $control['native'] && false === $control['ack'] ) !== array(),
			'commit_failure_not_injected'
		);
		$assert_images_same( $before_tables, $snapshot(), 'failed_commit_did_not_rollback_deletes' );
		$assert_no_cache_write( $before_options, $options_image( $observer, $options_table ), $commit_failure['events'] );
		$outcomes['commit_failure_rollback'] = 1;

		$case                                 = $case_preimage();
		$before_tables                        = $case['tables'];
		$before_options                       = $case['options'];
		$driver->taxonomy_owner_control_fault = 'commit_after_native';
		$commit_malformed                     = $run( 50 );
		$assert_generic_500( $commit_malformed['response'] );
		$assert(
			1 === count( array_filter( $commit_malformed['controls'], static fn( array $control ): bool => 'commit' === $control['kind'] && 0 === $control['native'] && 'malformed' === $control['ack'] ) ),
			'native_commit_malformed_ack_not_injected'
		);
		$assert( $expected_deleted_target( $before_tables ) === $snapshot(), 'committed_delete_was_misreported_as_rollback' );
		$assert_no_cache_write( $before_options, $options_image( $observer, $options_table ), $commit_malformed['events'] );
		$outcomes['commit_malformed_ack'] = 1;

		$case                                 = $case_preimage( 501, true, true );
		$before_tables                        = $case['tables'];
		$before_options                       = $case['options'];
		$driver->taxonomy_owner_control_fault = 'rollback_after_native';
		$rollback_malformed                   = $run( 50 );
		$assert_generic_500( $rollback_malformed['response'] );
		$assert(
			1 === count( array_filter( $rollback_malformed['controls'], static fn( array $control ): bool => 'rollback' === $control['kind'] && 0 === $control['native'] && 'malformed' === $control['ack'] ) ),
			'native_rollback_malformed_ack_not_injected'
		);
		$assert_images_same( $before_tables, $snapshot(), 'confirmed_policy_rollback_changed_tables' );
		$assert_no_cache_write( $before_options, $options_image( $observer, $options_table ), $rollback_malformed['events'] );
		$outcomes['rollback_malformed_ack'] = 1;

		return $outcomes;
	} finally {
		$driver->taxonomy_owner_tracking                 = false;
		$driver->taxonomy_owner_related_read_interceptor = null;
		$driver->taxonomy_owner_control_fault            = '';
		$GLOBALS['wpdb']                                 = $bootstrap_db;

		foreach ( $owned_connections as $connection ) {
			if ( ! $connection instanceof wpdb ) {
				continue;
			}
			try {
				$state = Free_Library_Transaction_State::is_active( $connection );
				if ( true === $state ) {
					$connection->last_error = '';
					$rolled_back            = $connection->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
					if ( ! in_array( $rolled_back, array( 0, 1 ), true ) || '' !== $connection->last_error || false !== Free_Library_Transaction_State::is_active( $connection ) ) {
						$cleanup_errors[] = 'owned_transaction_cleanup_failed';
					}
				} elseif ( null === $state ) {
					$cleanup_errors[] = 'owned_transaction_state_unknown';
				}
			} catch ( Throwable $error ) {
				$cleanup_errors[] = 'owned_transaction_cleanup_threw';
			}
		}

		if ( $cache_initialization_started && $observer instanceof wpdb && is_string( $options_table ?? null ) ) {
			try {
				$observer->last_error = '';
				$deleted              = $observer->delete( $options_table, array( 'option_name' => 'free_library_public_cache_version' ), array( '%s' ) );
				if ( ! is_int( $deleted ) || $deleted < 0 || '' !== $observer->last_error ) {
					$cleanup_errors[] = 'cache_option_restore_delete_failed';
				} elseif ( is_array( $preexisting_cache_row ) ) {
					$row      = $preexisting_cache_row;
					$inserted = $observer->insert(
						$options_table,
						array(
							'option_id'    => (int) $row['option_id'],
							'option_name'  => (string) $row['option_name'],
							'option_value' => (string) $row['option_value'],
							'autoload'     => (string) $row['autoload'],
						),
						array( '%d', '%s', '%s', '%s' )
					);
					if ( 1 !== $inserted || '' !== $observer->last_error ) {
						$cleanup_errors[] = 'cache_option_restore_insert_failed';
					}
				}
			} catch ( Throwable $error ) {
				$cleanup_errors[] = 'cache_option_restore_threw';
			}
		}

		if ( $cache_initialization_started && function_exists( 'wp_cache_flush' ) ) {
			try {
				if ( true !== wp_cache_flush() ) {
					$cleanup_errors[] = 'disposable_object_cache_flush_failed';
				}
			} catch ( Throwable $error ) {
				$cleanup_errors[] = 'disposable_object_cache_flush_threw';
			}
		}

		if ( $cache_initialized && is_array( $expected_final_options ) && $observer instanceof wpdb && is_string( $options_table ?? null ) && isset( $options_image ) && $options_image instanceof Closure ) {
			try {
				if ( $expected_final_options !== $options_image( $observer, $options_table ) ) {
					$cleanup_errors[] = 'complete_options_image_not_restored';
				}
			} catch ( Throwable $error ) {
				$cleanup_errors[] = 'final_options_image_unavailable';
			}
		}

		wp_set_current_user( $previous_user );

		foreach ( array( $terms_table, $items_table, $relationships_table ) as $table ) {
			if ( ! is_string( $table ) || ! in_array( $table, $created_tables, true ) || ! $observer instanceof wpdb ) {
				continue;
			}
			try {
				$observer->last_error = '';
				$dropped              = $observer->query( $observer->prepare( 'DROP TABLE %i', $table ) );
				if ( true !== $dropped || '' !== $observer->last_error ) {
					$cleanup_errors[] = 'owned_table_drop_failed';
				}
			} catch ( Throwable $error ) {
				$cleanup_errors[] = 'owned_table_drop_threw';
			}
		}

		if ( $observer instanceof wpdb && is_array( $baseline_tables ) ) {
			try {
				$observer->last_error = '';
				$final_tables         = $observer->get_col( 'SHOW TABLES' );
				if ( ! is_array( $final_tables ) || '' !== $observer->last_error ) {
					$cleanup_errors[] = 'final_table_census_unavailable';
				} else {
					sort( $final_tables, SORT_STRING );
					if ( $baseline_tables !== $final_tables ) {
						$cleanup_errors[] = 'original_table_census_not_restored';
					}
				}
			} catch ( Throwable $error ) {
				$cleanup_errors[] = 'final_table_census_threw';
			}
		}

		foreach ( $owned_connections as $connection ) {
			if ( $connection instanceof wpdb && $connection !== $bootstrap_db ) {
				try {
					$suppression_state = $connection_suppression_states[ spl_object_id( $connection ) ] ?? false;
					$connection->suppress_errors( $suppression_state );
					$connection->close();
				} catch ( Throwable $error ) {
					$cleanup_errors[] = 'fixture_connection_close_failed';
				}
			}
		}
		if ( array() !== $cleanup_errors ) {
			throw new RuntimeException( 'filecmd_taxonomy_owner:cleanup_failed' );
		}
	}
}
