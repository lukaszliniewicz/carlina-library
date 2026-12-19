<?php
/**
 * Bounded native WordPress reading-workspace acceptance fixture.
 *
 * Parent invocation is deliberately not included here. The future runner must
 * create a fresh owned WordPress/database pair, API-copy this file and the
 * frozen first-party source payload, then start this CLI container once.
 * Progress calls are direct; principal checks also use real JSON route dispatch.
 * This fixture is not an HTTP authentication, plugin-activation, or support test.
 *
 * @package FreeLibrary
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.PHP.IniSet.display_errors_Disallowed, WordPress.WP.GlobalVariablesOverride.Prohibited -- This private fixture owns one isolated disposable WordPress database and suppresses its native diagnostics.

declare( strict_types=1 );

ini_set( 'display_errors', '0' );
ob_start( static fn(): string => '' );

$GLOBALS['fl_reading_native_case'] = 'bootstrap';

/**
 * Suppress mail during the synthetic WordPress installation.
 *
 * @param mixed $to Recipient.
 * @param mixed $subject Message subject.
 * @param mixed $message Message body.
 * @param mixed $headers Optional headers.
 * @param mixed $attachments Optional attachments.
 * @return bool
 */
function wp_mail( $to, $subject, $message, $headers = '', $attachments = array() ) {
	unset( $to, $subject, $message, $headers, $attachments );
	return true;
}

/**
 * Fail with only a finite fixture stage and assertion name.
 *
 * @param string $name Fixed assertion identifier.
 * @param bool   $condition Required invariant.
 * @return void
 * @throws RuntimeException When an invariant is not met.
 */
function fl_reading_native_assert( string $name, bool $condition ): void {
	$GLOBALS['fl_reading_native_case'] = $name;
	if ( ! $condition ) {
		throw new RuntimeException( 'Native assertion failed.' );
	}
}

/**
 * Admit only the fixture's fixed runtime, database and source payload.
 *
 * @return void
 */
function fl_reading_native_preflight(): void {
	$database_name = getenv( 'WORDPRESS_DB_NAME' );
	$table_prefix  = getenv( 'WORDPRESS_TABLE_PREFIX' );
	$source_root   = '/probe/source/free-library/includes';
	$source_files  = array(
		'database'   => 'class-free-library-database.php',
		'controller' => 'rest-api/class-free-library-rest-reading-controller.php',
		'helpers'    => 'free-library-helpers.php',
		'policy'     => 'core/class-free-library-policy-service.php',
		'migration'  => 'services/class-free-library-reading-workspace-migration.php',
	);

	fl_reading_native_assert( 'guard.cli', 'cli' === PHP_SAPI );
	fl_reading_native_assert( 'guard.enabled', '1' === getenv( 'FL_PROGRESS_NATIVE_REHEARSAL' ) );
	fl_reading_native_assert( 'guard.database_host', 'db:3306' === getenv( 'WORDPRESS_DB_HOST' ) );
	fl_reading_native_assert( 'guard.engine', in_array( getenv( 'FL_PROGRESS_NATIVE_ENGINE' ), array( 'mysql', 'mariadb' ), true ) );
	fl_reading_native_assert( 'guard.database_name', is_string( $database_name ) && 1 === preg_match( '/\Afl_progress_native_[a-f0-9]{12}\z/D', $database_name ) );
	fl_reading_native_assert( 'guard.table_prefix', is_string( $table_prefix ) && 1 === preg_match( '/\Aflp_[a-f0-9]{12}_\z/D', $table_prefix ) );

	foreach ( $source_files as $key => $relative_path ) {
		$actual_hash   = hash_file( 'sha256', $source_root . '/' . $relative_path );
		$expected_hash = getenv( 'FL_PROGRESS_' . strtoupper( $key ) . '_SHA256' );
		fl_reading_native_assert( 'guard.source_' . $key, is_string( $actual_hash ) && is_string( $expected_hash ) && hash_equals( $expected_hash, $actual_hash ) );
	}

	$helper_hash = hash_file( 'sha256', __DIR__ . '/class-fl-reading-progress-recording-wpdb.php' );
	fl_reading_native_assert( 'guard.wpdb_helper_hash', is_string( $helper_hash ) && hash_equals( (string) getenv( 'FL_PROGRESS_WPDB_HELPER_SHA256' ), $helper_hash ) );

	$fixture_hash = hash_file( 'sha256', __FILE__ );
	fl_reading_native_assert( 'guard.fixture_hash', is_string( $fixture_hash ) && hash_equals( (string) getenv( 'FL_PROGRESS_FIXTURE_SHA256' ), $fixture_hash ) );

	define( 'WP_DEBUG_DISPLAY', false );
	define( 'WP_DEBUG_LOG', false );
	define( 'DISABLE_WP_CRON', true );
	define( 'WP_HTTP_BLOCK_EXTERNAL', true );
	define( 'WP_HOME', 'http://reading-progress-fixture.invalid' );
	define( 'WP_SITEURL', 'http://reading-progress-fixture.invalid' );
	define( 'WP_USE_THEMES', false );
	define( 'WP_INSTALLING', true );
}

/**
 * Return only the response status and response body from a direct controller call.
 *
 * @param mixed $result Controller result.
 * @return array<string,mixed>
 */
function fl_reading_native_response( $result ): array {
	if ( is_wp_error( $result ) ) {
		$error_data = $result->get_error_data();
		return array(
			'kind'   => 'error',
			'code'   => $result->get_error_code(),
			'status' => is_array( $error_data ) && isset( $error_data['status'] ) ? (int) $error_data['status'] : 0,
		);
	}

	fl_reading_native_assert( 'response.type', $result instanceof WP_REST_Response );
	return array(
		'kind'   => 'response',
		'status' => $result->get_status(),
		'data'   => $result->get_data(),
	);
}

/**
 * Run one direct update_progress request and snapshot native call evidence.
 *
 * @param FL_Reading_Progress_Recording_WPDB   $recording_db Actual request wpdb connection.
 * @param Free_Library_REST_Reading_Controller $controller Actual production controller.
 * @param array<string,mixed>                  $params REST request parameters.
 * @param string                               $race_hook Fixed optional race hook.
 * @param int                                  $replacement_item_id Replacement item ID for tuple mismatch.
 * @return array<string,mixed>
 */
function fl_reading_native_call_progress( $recording_db, $controller, array $params, string $race_hook = '', int $replacement_item_id = 0 ): array {
	$recording_db->reset_request_stats( $race_hook, $replacement_item_id );
	$request = new WP_REST_Request( 'PUT', '/free-library/v1/reader/progress' );
	foreach ( $params as $key => $value ) {
		$request->set_param( $key, $value );
	}
	$result   = $controller->update_progress( $request );
	$response = fl_reading_native_response( $result );
	return array(
		'response' => $response,
		'stats'    => $recording_db->stats,
	);
}

/**
 * Dispatch one actual JSON request and measure every native request query.
 *
 * @param WP_REST_Server                     $server Actual WordPress REST server.
 * @param FL_Reading_Progress_Recording_WPDB $recording_db Actual request connection.
 * @param string                             $method Fixed request method.
 * @param string                             $route Fixed registered route.
 * @param array<string,mixed>                $params Synthetic JSON fields.
 * @return array<string,mixed>
 */
function fl_reading_native_dispatch_principal( $server, $recording_db, string $method, string $route, array $params ): array {
	$request = new WP_REST_Request( $method, $route );
	$request->set_header( 'Content-Type', 'application/json' );
	$body = wp_json_encode( (object) $params, JSON_PRESERVE_ZERO_FRACTION );
	fl_reading_native_assert( 'principal_dispatch.json_encoding', is_string( $body ) );
	$request->set_body( $body );
	$recording_db->reset_request_stats();
	$queries_before = $recording_db->num_queries;
	$response       = $server->dispatch( $request );
	fl_reading_native_assert( 'principal_dispatch.response_type', $response instanceof WP_REST_Response );
	$data = $response->get_data();
	fl_reading_native_assert( 'principal_dispatch.error_shape', is_array( $data ) && isset( $data['code'] ) && is_string( $data['code'] ) );
	return array(
		'status'        => $response->get_status(),
		'code'          => $data['code'],
		'query_count'   => $recording_db->num_queries - $queries_before,
		'driver_clean'  => '' === $recording_db->last_error,
		'expected_type' => get_debug_type( $request->get_param( 'expected_user_id' ) ),
	);
}

/**
 * Prove strict expected-principal admission at all four registered write routes.
 *
 * @param Free_Library_REST_Reading_Controller $controller Actual controller.
 * @param FL_Reading_Progress_Recording_WPDB   $recording_db Actual request connection.
 * @param wpdb                                 $inspection_db Independent observation connection.
 * @param int                                  $admin_id Current synthetic principal.
 * @return array<string,mixed>
 */
function fl_reading_native_principal_dispatch( $controller, $recording_db, $inspection_db, int $admin_id ): array {
	$server    = rest_get_server();
	$namespace = new ReflectionProperty( Free_Library_REST_Reading_Controller::class, 'namespace' );
	$namespace->setValue( $controller, 'free-library/v1' );
	$controller->register_routes();
	// Finish this fixture's installer context before measuring ordinary requests.
	wp_installing( false );
	fl_reading_native_assert( 'principal_dispatch.core_parameter_option', is_string( get_option( 'permalink_structure' ) ) );
	$progress_table    = Free_Library_Database::instance()->get_table_name( 'reading_progress' );
	$annotations_table = Free_Library_Database::instance()->get_table_name( 'reading_annotations' );
	$progress_before   = $inspection_db->get_results( "SELECT * FROM {$progress_table} ORDER BY id", ARRAY_A );
	fl_reading_native_assert( 'principal_dispatch.progress_census', is_array( $progress_before ) && '' === $inspection_db->last_error );
	$annotations_before = $inspection_db->get_results( "SELECT * FROM {$annotations_table} ORDER BY id", ARRAY_A );
	fl_reading_native_assert( 'principal_dispatch.annotations_census', array() === $annotations_before && '' === $inspection_db->last_error );
	$routes         = array(
		'progress' => array( 'PUT', '/free-library/v1/reader/progress', 400, 'bad_request', 0 ),
		'create'   => array( 'POST', '/free-library/v1/reader/annotations', 400, 'bad_request', 0 ),
		'update'   => array( 'PUT', '/free-library/v1/reader/annotations/0', 404, 'not_found', 1 ),
		'delete'   => array( 'DELETE', '/free-library/v1/reader/annotations/0', 404, 'not_found', 1 ),
	);
	$invalid_values = array(
		'mismatch' => $admin_id + 1,
		'string'   => (string) $admin_id,
		'zero'     => 0,
		'negative' => -1,
		'null'     => null,
		'boolean'  => true,
		'float'    => (float) $admin_id,
		'array'    => array( $admin_id ),
		'object'   => (object) array( 'id' => $admin_id ),
	);
	$results        = array();
	foreach ( $routes as $operation => $route ) {
		foreach ( $invalid_values as $name => $value ) {
			$result = fl_reading_native_dispatch_principal( $server, $recording_db, $route[0], $route[1], array( 'expected_user_id' => $value ) );
			$stage  = 'principal_dispatch.' . $operation . '.' . $name;
			fl_reading_native_assert( $stage . '.refusal', 403 === $result['status'] && 'reader_principal_changed' === $result['code'] );
			fl_reading_native_assert( $stage . '.before_queries', 0 === $result['query_count'] && $result['driver_clean'] );
			$results[ $operation ][ $name ] = $result;
		}
		foreach ( array(
			'matched' => array( 'expected_user_id' => $admin_id ),
			'omitted' => array(),
		) as $name => $params ) {
			$result = fl_reading_native_dispatch_principal( $server, $recording_db, $route[0], $route[1], $params );
			$stage  = 'principal_dispatch.' . $operation . '.' . $name;
			fl_reading_native_assert( $stage . '.ordinary_continuation', $route[2] === $result['status'] && $route[3] === $result['code'] );
			fl_reading_native_assert( $stage . '.known_query_shape', $route[4] === $result['query_count'] && $result['driver_clean'] );
			$results[ $operation ][ $name ] = $result;
		}
	}
	$progress_after = $inspection_db->get_results( "SELECT * FROM {$progress_table} ORDER BY id", ARRAY_A );
	fl_reading_native_assert( 'principal_dispatch.progress_preserved', $progress_before === $progress_after && '' === $inspection_db->last_error );
	$annotations_after = $inspection_db->get_results( "SELECT * FROM {$annotations_table} ORDER BY id", ARRAY_A );
	fl_reading_native_assert( 'principal_dispatch.annotations_preserved', $annotations_before === $annotations_after && '' === $inspection_db->last_error );
	return $results;
}

/**
 * Insert a minimal synthetic Library item and optional ready local PDF version.
 *
 * @param wpdb $db Native setup/race connection.
 * @param int  $admin_id Installed WordPress administrator ID.
 * @param int  $sequence Unique fixture row sequence.
 * @param bool $with_version Whether to insert a ready version.
 * @return array<string,mixed>
 */
function fl_reading_native_context( $db, int $admin_id, int $sequence, bool $with_version = true ): array {
	$items_table    = Free_Library_Database::instance()->get_table_name( 'items' );
	$versions_table = Free_Library_Database::instance()->get_table_name( 'item_versions' );
	$item_result    = $db->insert(
		$items_table,
		array(
			'title'        => 'Native reading fixture ' . $sequence,
			'slug'         => 'native-reading-fixture-' . $sequence,
			'author_id'    => $admin_id,
			'visibility'   => 'public',
			'access_level' => 'default',
			'status'       => 'publish',
		)
	);
	fl_reading_native_assert( 'context.item_insert', 1 === $item_result && is_int( $db->insert_id ) && 0 < $db->insert_id );
	$item_id = $db->insert_id;

	$version_id = 0;
	if ( $with_version ) {
		$version_result = $db->insert(
			$versions_table,
			array(
				'item_id'           => $item_id,
				'file_type'         => 'pdf',
				'source_type'       => 'local',
				'original_filename' => 'native-reading-' . $sequence . '.pdf',
				'readiness_status'  => 'ready',
			)
		);
		fl_reading_native_assert( 'context.version_insert', 1 === $version_result && is_int( $db->insert_id ) && 0 < $db->insert_id );
		$version_id = $db->insert_id;
	}

	$item = $db->get_row( $db->prepare( "SELECT * FROM {$items_table} WHERE id = %d", $item_id ) );
	fl_reading_native_assert( 'context.item_readback', is_object( $item ) );
	$decision = Free_Library_Policy_Service::decide_item_content_read( $item, '' );
	fl_reading_native_assert( 'context.standalone_policy_allow', ! empty( $decision['allowed'] ) && 'standalone' === $decision['factors']['projection_kind'] );

	return array(
		'item_id'    => $item_id,
		'version_id' => $version_id,
		'item'       => $item,
		'decision'   => $decision,
	);
}

/**
 * Read a progress row directly through the independent real wpdb connection.
 *
 * @param wpdb $db Independent native database connection.
 * @param int  $row_id Progress ID.
 * @return array<string,mixed>|null
 */
function fl_reading_native_progress_row( $db, int $row_id ): ?array {
	$table = Free_Library_Database::instance()->get_table_name( 'reading_progress' );
	$row   = $db->get_row( $db->prepare( "SELECT * FROM {$table} WHERE id = %d", $row_id ), ARRAY_A );
	return is_array( $row ) ? $row : null;
}

/**
 * Insert a pre-existing progress row with exact stored bytes.
 *
 * @param wpdb  $db Independent native database connection.
 * @param int   $user_id Installed administrator ID.
 * @param array $context Item/version context.
 * @param mixed $locator Raw locator bytes or SQL NULL.
 * @return array<string,mixed> Seeded progress row.
 */
function fl_reading_native_seed_progress( $db, int $user_id, array $context, $locator ): array {
	$table  = Free_Library_Database::instance()->get_table_name( 'reading_progress' );
	$result = $db->insert(
		$table,
		array(
			'user_id'          => $user_id,
			'item_id'          => $context['item_id'],
			'version_id'       => $context['version_id'],
			'format'           => 'pdf',
			'locator_json'     => $locator,
			'progress_percent' => '7.89',
			'last_read_at'     => '2024-01-02 03:04:05',
			'created_at'       => '2024-01-02 03:04:05',
			'updated_at'       => '2024-01-02 03:04:05',
		)
	);
	fl_reading_native_assert( 'seed.progress_insert', 1 === $result && is_int( $db->insert_id ) && 0 < $db->insert_id );
	$row = fl_reading_native_progress_row( $db, $db->insert_id );
	fl_reading_native_assert( 'seed.progress_readback', is_array( $row ) && (string) $row['id'] === (string) $db->insert_id );
	return $row;
}

/**
 * Assert one request uses only its expected native progress write path.
 *
 * @param string              $case_name Fixed case identifier.
 * @param array<string,mixed> $stats Instrumented native call snapshot.
 * @param int                 $expected_inserts Expected progress inserts.
 * @param int                 $expected_updates Expected progress updates.
 * @return void
 */
function fl_reading_native_assert_call_shape( string $case_name, array $stats, int $expected_inserts, int $expected_updates ): void {
	fl_reading_native_assert( $case_name . '.insert_count', $expected_inserts === $stats['progress_insert_calls'] );
	fl_reading_native_assert( $case_name . '.update_count', $expected_updates === $stats['progress_update_calls'] );
	fl_reading_native_assert( $case_name . '.no_delete', 0 === $stats['progress_delete_calls'] );
	fl_reading_native_assert( $case_name . '.no_ddl', 0 === $stats['ddl_queries'] );
}

/**
 * Return the fixed native annotation storage columns in schema order.
 *
 * @return array<int,string>
 */
function fl_reading_native_annotation_columns(): array {
	return array( 'id', 'user_id', 'item_id', 'version_id', 'format', 'annotation_type', 'locator_json', 'selected_text', 'note', 'color', 'citation_text', 'tags', 'visibility', 'sort_key', 'created_at', 'updated_at' );
}

/**
 * Compare a native integer column, allowing only the driver's integer or decimal-string form.
 *
 * @param string     $case_name Fixed assertion identifier.
 * @param mixed      $actual Native database value.
 * @param int|string $expected Expected nonnegative integer.
 * @return void
 */
function fl_reading_native_assert_database_integer( string $case_name, $actual, $expected ): void {
	$expected_text = (string) $expected;
	$is_integer    = is_int( $actual ) && $actual === (int) $expected_text;
	$is_string     = is_string( $actual ) && 1 === preg_match( '/\A(?:0|[1-9][0-9]*)\z/D', $actual ) && $actual === $expected_text;
	fl_reading_native_assert( $case_name, $is_integer || $is_string );
}

/**
 * Assert that the actual native insert ID is a positive integer or decimal string.
 *
 * @param string $case_name Fixed assertion identifier.
 * @param mixed  $actual Native insert ID.
 * @return void
 */
function fl_reading_native_assert_positive_database_id( string $case_name, $actual ): void {
	$is_integer = is_int( $actual ) && 0 < $actual;
	$is_string  = is_string( $actual ) && 1 === preg_match( '/\A[1-9][0-9]*\z/D', $actual );
	fl_reading_native_assert( $case_name, $is_integer || $is_string );
}

/**
 * Read a raw annotation by ID on the independent native connection, without an owner filter.
 *
 * @param wpdb $db Independent inspection or race connection.
 * @param int  $annotation_id Annotation ID.
 * @return array<string,mixed>|null Native row or clean absence.
 */
function fl_reading_native_annotation_row( $db, int $annotation_id ): ?array {
	$table = Free_Library_Database::instance()->get_table_name( 'reading_annotations' );
	$row   = $db->get_row(
		$db->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", $annotation_id ),
		ARRAY_A
	);
	return is_array( $row ) ? $row : null;
}

/**
 * Insert a complete synthetic annotation preimage and return its independently read raw row.
 *
 * @param wpdb                $db Independent race connection.
 * @param int                 $user_id Synthetic WordPress principal.
 * @param array<string,mixed> $context Synthetic item/version context.
 * @param array<string,mixed> $overrides Exact raw field overrides.
 * @return array<string,mixed> Inserted native row.
 */
function fl_reading_native_seed_annotation( $db, int $user_id, array $context, array $overrides = array() ): array {
	$table  = Free_Library_Database::instance()->get_table_name( 'reading_annotations' );
	$data   = array_merge(
		array(
			'user_id'         => $user_id,
			'item_id'         => $context['item_id'],
			'version_id'      => $context['version_id'],
			'format'          => 0 === (int) $context['version_id'] ? '' : 'pdf',
			'annotation_type' => 'note',
			'locator_json'    => '0',
			'selected_text'   => 'Native annotation selected text',
			'note'            => 'Native annotation original note',
			'color'           => 'yellow',
			'citation_text'   => 'Native annotation citation',
			'tags'            => '["native"]',
			'visibility'      => 'private',
			'sort_key'        => 'native-annotation-sort',
			'created_at'      => '2024-01-02 03:04:05',
			'updated_at'      => '2024-01-02 03:04:05',
		),
		$overrides
	);
	$result = $db->insert( $table, $data );
	fl_reading_native_assert( 'seed.annotation_insert', 1 === $result );
	fl_reading_native_assert_positive_database_id( 'seed.annotation_insert_id', $db->insert_id );
	$row = fl_reading_native_annotation_row( $db, (int) $db->insert_id );
	fl_reading_native_assert( 'seed.annotation_readback', is_array( $row ) && array_keys( $row ) === fl_reading_native_annotation_columns() );
	fl_reading_native_assert_database_integer( 'seed.annotation_readback_id', $row['id'], $db->insert_id );
	return $row;
}

/**
 * Run one direct production annotation endpoint and snapshot native instrumentation.
 *
 * @param FL_Reading_Progress_Recording_WPDB   $recording_db Actual request wpdb connection.
 * @param Free_Library_REST_Reading_Controller $controller Actual production controller.
 * @param string                               $operation Fixed create, update, or delete action.
 * @param array<string,mixed>                  $params Synthetic request parameters.
 * @param string                               $race_hook Fixed optional race hook.
 * @param int                                  $replacement_item_id Replacement item identity for tuple movement.
 * @return array<string,mixed>
 */
function fl_reading_native_call_annotation( $recording_db, $controller, string $operation, array $params, string $race_hook = '', int $replacement_item_id = 0 ): array {
	$routes = array(
		'create' => array( 'POST', '/free-library/v1/reader/annotations' ),
		'update' => array( 'PUT', '/free-library/v1/reader/annotations/' . (int) ( $params['id'] ?? 0 ) ),
		'delete' => array( 'DELETE', '/free-library/v1/reader/annotations/' . (int) ( $params['id'] ?? 0 ) ),
	);
	fl_reading_native_assert( 'annotation.operation_supported', isset( $routes[ $operation ] ) );
	$recording_db->reset_request_stats( $race_hook, $replacement_item_id );
	$request = new WP_REST_Request( $routes[ $operation ][0], $routes[ $operation ][1] );
	foreach ( $params as $key => $value ) {
		$request->set_param( $key, $value );
	}
	$result = 'create' === $operation
		? $controller->create_annotation( $request )
		: ( 'update' === $operation ? $controller->update_annotation( $request ) : $controller->delete_annotation( $request ) );
	return array(
		'response' => fl_reading_native_response( $result ),
		'stats'    => array_merge(
			$recording_db->stats,
			array( 'driver_clean' => '' === $recording_db->last_error )
		),
	);
}

/**
 * Assert one annotation request uses only its exact native mutation and readback shape.
 *
 * @param string              $case_name Fixed case identifier.
 * @param array<string,mixed> $stats Instrumented native call snapshot.
 * @param string              $operation Expected handler mutation.
 * @param int                 $preimage_reads Expected owned preimage reads.
 * @param int                 $postimage_reads Expected owned postimage reads.
 * @param int                 $absence_reads Expected global by-ID absence reads.
 * @param int                 $race_calls Expected fixed competitor calls.
 * @param bool                $driver_clean Expected actual request driver's final error state.
 * @return void
 */
function fl_reading_native_assert_annotation_shape( string $case_name, array $stats, string $operation, int $preimage_reads, int $postimage_reads, int $absence_reads, int $race_calls, bool $driver_clean = true ): void {
	$expected = array(
		'insert' => 'insert' === $operation ? 1 : 0,
		'update' => 'update' === $operation ? 1 : 0,
		'delete' => 'delete' === $operation ? 1 : 0,
	);
	foreach ( $expected as $kind => $count ) {
		fl_reading_native_assert( $case_name . '.annotation_' . $kind . '_count', $count === $stats[ 'annotation_' . $kind . '_calls' ] );
		fl_reading_native_assert( $case_name . '.annotation_' . $kind . '_result_count', count( $stats[ 'annotation_' . $kind . '_results' ] ) === $count );
		fl_reading_native_assert( $case_name . '.annotation_' . $kind . '_input_count', count( $stats[ 'annotation_' . $kind . '_inputs' ] ) === $count );
	}
	fl_reading_native_assert( $case_name . '.preimage_reads', $stats['annotation_preimage_reads'] === $preimage_reads && count( $stats['annotation_preimage_rows'] ) === $preimage_reads );
	fl_reading_native_assert( $case_name . '.postimage_reads', $stats['annotation_postimage_reads'] === $postimage_reads && count( $stats['annotation_postimage_rows'] ) === $postimage_reads );
	fl_reading_native_assert(
		$case_name . '.owned_preimages_complete',
		! in_array( null, $stats['annotation_preimage_rows'], true ) && array_reduce(
			$stats['annotation_preimage_rows'],
			static function ( bool $complete, $row ): bool {
				return $complete && is_array( $row ) && array_keys( $row ) === fl_reading_native_annotation_columns();
			},
			true
		)
	);
	if ( in_array( $operation, array( 'update', 'delete' ), true ) ) {
		$write_input = $stats[ 'annotation_' . $operation . '_inputs' ][0] ?? array();
		$preimage    = $stats['annotation_preimage_rows'][0] ?? array();
		$where       = $write_input['where'] ?? array();
		fl_reading_native_assert( $case_name . '.full_tuple_fields', array( 'id', 'user_id', 'item_id', 'version_id' ) === ( $write_input['where_fields'] ?? array() ) );
		foreach ( array( 'id', 'user_id', 'item_id', 'version_id' ) as $field ) {
			fl_reading_native_assert_database_integer( $case_name . '.full_tuple_' . $field, $where[ $field ] ?? null, $preimage[ $field ] ?? -1 );
		}
	}
	fl_reading_native_assert(
		$case_name . '.owned_postimages_complete',
		array_reduce(
			$stats['annotation_postimage_rows'],
			static function ( bool $complete, $row ): bool {
				return $complete && ( null === $row || ( is_array( $row ) && array_keys( $row ) === fl_reading_native_annotation_columns() ) );
			},
			true
		)
	);
	fl_reading_native_assert( $case_name . '.global_absence_reads', $stats['annotation_absence_reads'] === $absence_reads && count( $stats['annotation_absence_ids'] ) === $absence_reads && count( $stats['annotation_absence_results'] ) === $absence_reads && count( $stats['annotation_absence_error_flags'] ) === $absence_reads );
	fl_reading_native_assert( $case_name . '.race_writer_count', $stats['annotation_race_writer_calls'] === $race_calls && count( $stats['annotation_race_writer_results'] ) === $race_calls );
	fl_reading_native_assert( $case_name . '.race_writer_driver_clean', count( $stats['annotation_race_writer_driver_clean'] ) === $race_calls && ! in_array( false, $stats['annotation_race_writer_driver_clean'], true ) );
	fl_reading_native_assert( $case_name . '.absence_error_hook_count', ( $driver_clean ? 0 : 1 ) === $stats['annotation_absence_error_injections'] );
	fl_reading_native_assert( $case_name . '.no_progress_writes', 0 === $stats['progress_insert_calls'] && 0 === $stats['progress_update_calls'] && 0 === $stats['progress_delete_calls'] );
	fl_reading_native_assert( $case_name . '.no_ddl', 0 === $stats['ddl_queries'] );
	fl_reading_native_assert( $case_name . '.driver_state', $driver_clean === $stats['driver_clean'] );
}

/**
 * Assert every submitted insert field equals its actual raw native postimage.
 *
 * @param string              $case_name Fixed case identifier.
 * @param array<string,mixed> $stats Instrumented native call snapshot.
 * @param array<string,mixed> $row Independent raw postimage.
 * @param array<string,mixed> $body Formatted REST response.
 * @return void
 */
function fl_reading_native_assert_annotation_insert_postimage( string $case_name, array $stats, array $row, array $body ): void {
	$columns = fl_reading_native_annotation_columns();
	$input   = $stats['annotation_insert_inputs'][0]['data'] ?? array();
	fl_reading_native_assert( $case_name . '.all_sixteen_raw_fields', array_keys( $row ) === $columns );
	fl_reading_native_assert( $case_name . '.complete_insert_input', array_keys( $input ) === array_slice( $columns, 1 ) );
	fl_reading_native_assert_positive_database_id( $case_name . '.positive_native_insert_id', $stats['annotation_insert_ids'][0] ?? null );
	fl_reading_native_assert_database_integer( $case_name . '.insert_id', $stats['annotation_insert_ids'][0] ?? null, $body['id'] ?? 0 );
	fl_reading_native_assert_database_integer( $case_name . '.stored_id', $row['id'], $body['id'] ?? 0 );
	foreach ( $input as $field => $expected ) {
		if ( in_array( $field, array( 'user_id', 'item_id', 'version_id' ), true ) ) {
			fl_reading_native_assert_database_integer( $case_name . '.stored_' . $field, $row[ $field ], $expected );
		} else {
			fl_reading_native_assert( $case_name . '.stored_' . $field, array_key_exists( $field, $row ) && $row[ $field ] === $expected );
		}
	}
	fl_reading_native_assert( $case_name . '.postimage_read_matches_independent', ( $stats['annotation_postimage_rows'][0] ?? null ) === $row );
}

/**
 * Exercise the fixed native annotation persistence, drift, race, and deletion cases.
 *
 * @param FL_Reading_Progress_Recording_WPDB   $recording_db Actual request wpdb connection.
 * @param Free_Library_REST_Reading_Controller $controller Actual production controller.
 * @param wpdb                                 $race_db Independent native competitor/inspection connection.
 * @param int                                  $admin_id Current synthetic administrator.
 * @param callable                             $make_context Fresh item/version context factory.
 * @return array<string,mixed> Neutral case measurements.
 */
function fl_reading_native_annotation_cases( $recording_db, $controller, $race_db, int $admin_id, callable $make_context ): array {
	$results = array();

	$context      = $make_context();
	$created      = fl_reading_native_call_annotation(
		$recording_db,
		$controller,
		'create',
		array(
			'item_id'          => $context['item_id'],
			'version_id'       => $context['version_id'],
			'expected_user_id' => $admin_id,
			'annotation_type'  => 'highlight',
			'format'           => 'pdf',
			'locator_json'     => '0',
			'selected_text'    => 'Native PDF selected text',
			'note'             => 'Native PDF note',
			'tags'             => array( 'native', 'pdf' ),
			'color'            => 'yellow',
		)
	);
	$created_body = $created['response']['data'] ?? array();
	fl_reading_native_assert( 'annotation_create.status', 'response' === $created['response']['kind'] && 201 === $created['response']['status'] );
	fl_reading_native_assert( 'annotation_create.native_insert', array( 1 ) === $created['stats']['annotation_insert_results'] );
	fl_reading_native_assert_positive_database_id( 'annotation_create.positive_native_id', $created['stats']['annotation_insert_ids'][0] ?? null );
	$created_row = fl_reading_native_annotation_row( $race_db, (int) ( $created['stats']['annotation_insert_ids'][0] ?? 0 ) );
	fl_reading_native_assert( 'annotation_create.row_exists', is_array( $created_row ) );
	fl_reading_native_assert_annotation_insert_postimage( 'annotation_create', $created['stats'], $created_row, $created_body );
	fl_reading_native_assert( 'annotation_create.response_locator_decodes_zero', 0 === $created_body['locator'] );
	fl_reading_native_assert( 'annotation_create.canonical_fields', 'pdf' === $created_row['format'] && '0' === $created_row['locator_json'] && 'Native PDF selected text' === $created_body['selected_text'] && 'Native PDF note' === $created_body['note'] && array( 'native', 'pdf' ) === $created_body['tags'] && 'yellow' === $created_body['color'] );
	fl_reading_native_assert_annotation_shape( 'annotation_create', $created['stats'], 'insert', 0, 1, 0, 0 );
	$results['create_pdf_zero_locator'] = array(
		'response_status'  => $created['response']['status'],
		'insert_result'    => $created['stats']['annotation_insert_results'][0],
		'insert_id'        => $created['stats']['annotation_insert_ids'][0],
		'locator_json'     => $created_row['locator_json'],
		'response_locator' => $created_body['locator'],
		'call_stats'       => $created['stats'],
	);

	$context        = $make_context( false );
	$item_only      = fl_reading_native_call_annotation(
		$recording_db,
		$controller,
		'create',
		array(
			'item_id'          => $context['item_id'],
			'expected_user_id' => $admin_id,
			'annotation_type'  => 'note',
		)
	);
	$item_only_body = $item_only['response']['data'] ?? array();
	fl_reading_native_assert( 'annotation_item_only.status', 'response' === $item_only['response']['kind'] && 201 === $item_only['response']['status'] );
	$item_only_row = fl_reading_native_annotation_row( $race_db, (int) ( $item_only_body['id'] ?? 0 ) );
	fl_reading_native_assert( 'annotation_item_only.row_exists', is_array( $item_only_row ) );
	fl_reading_native_assert_annotation_insert_postimage( 'annotation_item_only', $item_only['stats'], $item_only_row, $item_only_body );
	fl_reading_native_assert_database_integer( 'annotation_item_only.version_zero', $item_only_row['version_id'], 0 );
	fl_reading_native_assert( 'annotation_item_only.blank_format', '' === $item_only_row['format'] && '' === $item_only_body['format'] );
	fl_reading_native_assert_annotation_shape( 'annotation_item_only', $item_only['stats'], 'insert', 0, 1, 0, 0 );
	$results['create_item_only_version_zero'] = array(
		'response_status' => $item_only['response']['status'],
		'version_id'      => $item_only_row['version_id'],
		'format'          => $item_only_row['format'],
		'call_stats'      => $item_only['stats'],
	);

	$context          = $make_context();
	$create_drift     = fl_reading_native_call_annotation(
		$recording_db,
		$controller,
		'create',
		array(
			'item_id'          => $context['item_id'],
			'version_id'       => $context['version_id'],
			'expected_user_id' => $admin_id,
			'annotation_type'  => 'note',
			'note'             => 'Submitted create note',
		),
		'annotation_create_postimage_drift'
	);
	$create_drift_id  = (int) ( $create_drift['stats']['annotation_insert_ids'][0] ?? 0 );
	$create_drift_row = fl_reading_native_annotation_row( $race_db, $create_drift_id );
	fl_reading_native_assert( 'annotation_create_drift.status', 'error' === $create_drift['response']['kind'] && 500 === $create_drift['response']['status'] );
	fl_reading_native_assert( 'annotation_create_drift.native_insert', array( 1 ) === $create_drift['stats']['annotation_insert_results'] );
	fl_reading_native_assert( 'annotation_create_drift.competitor_retained', is_array( $create_drift_row ) && 'annotation native competitor postimage drift' === $create_drift_row['note'] );
	fl_reading_native_assert( 'annotation_create_drift.no_compensation', 0 === $create_drift['stats']['annotation_delete_calls'] && 1 === $create_drift['stats']['annotation_race_writer_calls'] && array( 1 ) === $create_drift['stats']['annotation_race_writer_results'] );
	fl_reading_native_assert_annotation_shape( 'annotation_create_drift', $create_drift['stats'], 'insert', 0, 1, 0, 1 );
	$results['create_postimage_note_drift'] = array(
		'response_status'         => $create_drift['response']['status'],
		'insert_result'           => $create_drift['stats']['annotation_insert_results'][0],
		'competitor_result'       => $create_drift['stats']['annotation_race_writer_results'][0],
		'competing_note_retained' => $create_drift_row['note'],
		'call_stats'              => $create_drift['stats'],
	);

	$context        = $make_context( false );
	$seeded         = fl_reading_native_seed_annotation(
		$race_db,
		$admin_id,
		$context,
		array(
			'format'        => '',
			'item_id'       => 0,
			'version_id'    => 0,
			'locator_json'  => null,
			'selected_text' => null,
			'note'          => 'Historical annotation note',
			'color'         => null,
			'citation_text' => null,
			'tags'          => null,
			'sort_key'      => null,
			'created_at'    => '2020-02-03 04:05:06',
			'updated_at'    => '2020-02-03 04:05:06',
		)
	);
	$historical     = fl_reading_native_call_annotation(
		$recording_db,
		$controller,
		'update',
		array(
			'id'               => (int) $seeded['id'],
			'expected_user_id' => $admin_id,
			'note'             => 'Historical annotation updated',
		)
	);
	$historical_row = fl_reading_native_annotation_row( $race_db, (int) $seeded['id'] );
	fl_reading_native_assert( 'annotation_historical_update.status', 'response' === $historical['response']['kind'] && 200 === $historical['response']['status'] );
	fl_reading_native_assert( 'annotation_historical_update.native_result', array( 1 ) === $historical['stats']['annotation_update_results'] );
	fl_reading_native_assert( 'annotation_historical_update.full_raw_row', is_array( $historical_row ) && array_keys( $historical_row ) === fl_reading_native_annotation_columns() );
	fl_reading_native_assert_database_integer( 'annotation_historical_update.item_zero', $historical_row['item_id'], 0 );
	fl_reading_native_assert_database_integer( 'annotation_historical_update.version_zero', $historical_row['version_id'], 0 );
	fl_reading_native_assert( 'annotation_historical_update.blank_format', '' === $historical_row['format'] );
	fl_reading_native_assert( 'annotation_historical_update.note', 'Historical annotation updated' === $historical_row['note'] && 'Historical annotation updated' === $historical['response']['data']['note'] );
	foreach ( array( 'locator_json', 'selected_text', 'color', 'citation_text', 'tags', 'sort_key' ) as $nullable_field ) {
		fl_reading_native_assert( 'annotation_historical_update.preserve_' . $nullable_field, null === $seeded[ $nullable_field ] && null === $historical_row[ $nullable_field ] );
	}
	fl_reading_native_assert( 'annotation_historical_update.created_at', '2020-02-03 04:05:06' === $seeded['created_at'] && $seeded['created_at'] === $historical_row['created_at'] );
	fl_reading_native_assert( 'annotation_historical_update.predicate_fields', array( 'id', 'user_id', 'item_id', 'version_id' ) === $historical['stats']['annotation_update_inputs'][0]['where_fields'] );
	foreach ( array(
		'id'         => $seeded['id'],
		'user_id'    => $admin_id,
		'item_id'    => 0,
		'version_id' => 0,
	) as $field => $value ) {
		fl_reading_native_assert_database_integer( 'annotation_historical_update.predicate_' . $field, $historical['stats']['annotation_update_inputs'][0]['where'][ $field ], $value );
	}
	fl_reading_native_assert( 'annotation_historical_update.preimage_matches_seed', $historical['stats']['annotation_preimage_rows'][0] === $seeded );
	fl_reading_native_assert( 'annotation_historical_update.postimage_matches_raw', $historical['stats']['annotation_postimage_rows'][0] === $historical_row );
	fl_reading_native_assert_annotation_shape( 'annotation_historical_update', $historical['stats'], 'update', 1, 1, 0, 0 );
	$results['update_historical_raw_nulls'] = array(
		'response_status'       => $historical['response']['status'],
		'update_result'         => $historical['stats']['annotation_update_results'][0],
		'created_at'            => $historical_row['created_at'],
		'null_fields_preserved' => true,
		'update_predicate'      => $historical['stats']['annotation_update_inputs'][0]['where'],
		'call_stats'            => $historical['stats'],
	);

	$context        = $make_context();
	$seeded         = fl_reading_native_seed_annotation( $race_db, $admin_id, $context );
	$equal          = fl_reading_native_call_annotation(
		$recording_db,
		$controller,
		'update',
		array(
			'id'               => (int) $seeded['id'],
			'expected_user_id' => $admin_id,
			'note'             => 'Concurrent equal annotation note',
		),
		'annotation_equal_update_before_parent'
	);
	$equal_row      = fl_reading_native_annotation_row( $race_db, (int) $seeded['id'] );
	$equal_data     = $equal['stats']['annotation_update_inputs'][0]['data'] ?? array();
	$equal_expected = $seeded;
	foreach ( $equal_data as $field => $value ) {
		$equal_expected[ $field ] = $value;
	}
	fl_reading_native_assert( 'annotation_equal_update.status', 'response' === $equal['response']['kind'] && 200 === $equal['response']['status'] );
	fl_reading_native_assert( 'annotation_equal_update.native_results', array( 1 ) === $equal['stats']['annotation_race_writer_results'] && array( 0 ) === $equal['stats']['annotation_update_results'] );
	fl_reading_native_assert( 'annotation_equal_update.exact_stored_row', $equal_row === $equal_expected );
	fl_reading_native_assert( 'annotation_equal_update.preimage_matches_seed', $equal['stats']['annotation_preimage_rows'][0] === $seeded );
	fl_reading_native_assert( 'annotation_equal_update.postimage_matches_stored', $equal['stats']['annotation_postimage_rows'][0] === $equal_row );
	fl_reading_native_assert_annotation_shape( 'annotation_equal_update', $equal['stats'], 'update', 1, 1, 0, 1 );
	$results['update_equal_concurrent_zero'] = array(
		'response_status'   => $equal['response']['status'],
		'competitor_result' => $equal['stats']['annotation_race_writer_results'][0],
		'handler_result'    => $equal['stats']['annotation_update_results'][0],
		'exact_postimage'   => true,
		'call_stats'        => $equal['stats'],
	);

	$context       = $make_context();
	$replacement   = $make_context( false );
	$seeded        = fl_reading_native_seed_annotation( $race_db, $admin_id, $context );
	$item_move     = fl_reading_native_call_annotation(
		$recording_db,
		$controller,
		'update',
		array(
			'id'               => (int) $seeded['id'],
			'expected_user_id' => $admin_id,
			'note'             => 'Must not overwrite moved annotation',
		),
		'annotation_item_move_before_update',
		$replacement['item_id']
	);
	$item_move_row = fl_reading_native_annotation_row( $race_db, (int) $seeded['id'] );
	fl_reading_native_assert( 'annotation_update_item_move.status', 'error' === $item_move['response']['kind'] && 500 === $item_move['response']['status'] );
	fl_reading_native_assert( 'annotation_update_item_move.native_results', array( 1 ) === $item_move['stats']['annotation_race_writer_results'] && array( 0 ) === $item_move['stats']['annotation_update_results'] );
	fl_reading_native_assert( 'annotation_update_item_move.competitor_identity_retained', is_array( $item_move_row ) && (string) $replacement['item_id'] === (string) $item_move_row['item_id'] && $seeded['note'] === $item_move_row['note'] );
	fl_reading_native_assert_annotation_shape( 'annotation_update_item_move', $item_move['stats'], 'update', 1, 1, 0, 1 );
	$results['update_same_owner_item_move'] = array(
		'response_status'   => $item_move['response']['status'],
		'competitor_result' => $item_move['stats']['annotation_race_writer_results'][0],
		'handler_result'    => $item_move['stats']['annotation_update_results'][0],
		'moved_item_id'     => $item_move_row['item_id'],
		'note_preserved'    => $item_move_row['note'] === $seeded['note'],
		'call_stats'        => $item_move['stats'],
	);

	$context          = $make_context();
	$seeded           = fl_reading_native_seed_annotation( $race_db, $admin_id, $context );
	$update_drift     = fl_reading_native_call_annotation(
		$recording_db,
		$controller,
		'update',
		array(
			'id'               => (int) $seeded['id'],
			'expected_user_id' => $admin_id,
			'note'             => 'Submitted update note',
		),
		'annotation_update_postimage_drift'
	);
	$update_drift_row = fl_reading_native_annotation_row( $race_db, (int) $seeded['id'] );
	fl_reading_native_assert( 'annotation_update_drift.status', 'error' === $update_drift['response']['kind'] && 500 === $update_drift['response']['status'] );
	fl_reading_native_assert( 'annotation_update_drift.native_results', array( 1 ) === $update_drift['stats']['annotation_update_results'] && array( 1 ) === $update_drift['stats']['annotation_race_writer_results'] );
	fl_reading_native_assert( 'annotation_update_drift.competitor_retained', is_array( $update_drift_row ) && 'annotation native competitor postimage drift' === $update_drift_row['note'] );
	fl_reading_native_assert_annotation_shape( 'annotation_update_drift', $update_drift['stats'], 'update', 1, 1, 0, 1 );
	$results['update_postimage_note_drift'] = array(
		'response_status'         => $update_drift['response']['status'],
		'handler_result'          => $update_drift['stats']['annotation_update_results'][0],
		'competitor_result'       => $update_drift['stats']['annotation_race_writer_results'][0],
		'competing_note_retained' => $update_drift_row['note'],
		'call_stats'              => $update_drift['stats'],
	);

	$context = $make_context();
	$seeded  = fl_reading_native_seed_annotation( $race_db, $admin_id, $context );
	$deleted = fl_reading_native_call_annotation(
		$recording_db,
		$controller,
		'delete',
		array(
			'id'               => (int) $seeded['id'],
			'expected_user_id' => $admin_id,
		)
	);
	fl_reading_native_assert( 'annotation_delete.status', 'response' === $deleted['response']['kind'] && 200 === $deleted['response']['status'] && true === $deleted['response']['data']['deleted'] );
	fl_reading_native_assert( 'annotation_delete.native_result', array( 1 ) === $deleted['stats']['annotation_delete_results'] );
	fl_reading_native_assert( 'annotation_delete.response_old_row', (int) $seeded['id'] === $deleted['response']['data']['annotation']['id'] && 'pdf' === $deleted['response']['data']['annotation']['format'] && 0 === $deleted['response']['data']['annotation']['locator'] && $seeded['note'] === $deleted['response']['data']['annotation']['note'] );
	fl_reading_native_assert( 'annotation_delete.global_absence', 1 === $deleted['stats']['annotation_absence_reads'] && null === $deleted['stats']['annotation_absence_results'][0] && false === $deleted['stats']['annotation_absence_error_flags'][0] );
	fl_reading_native_assert_database_integer( 'annotation_delete.global_absence_id', $deleted['stats']['annotation_absence_ids'][0], $seeded['id'] );
	fl_reading_native_assert( 'annotation_delete.independent_absence', null === fl_reading_native_annotation_row( $race_db, (int) $seeded['id'] ) && '' === $race_db->last_error );
	fl_reading_native_assert_annotation_shape( 'annotation_delete', $deleted['stats'], 'delete', 1, 0, 1, 0 );
	$results['delete_native_one'] = array(
		'response_status'       => $deleted['response']['status'],
		'delete_result'         => $deleted['stats']['annotation_delete_results'][0],
		'global_absence_result' => $deleted['stats']['annotation_absence_results'][0],
		'response_locator'      => $deleted['response']['data']['annotation']['locator'],
		'call_stats'            => $deleted['stats'],
	);

	$context           = $make_context();
	$seeded            = fl_reading_native_seed_annotation( $race_db, $admin_id, $context );
	$competitor_delete = fl_reading_native_call_annotation(
		$recording_db,
		$controller,
		'delete',
		array(
			'id'               => (int) $seeded['id'],
			'expected_user_id' => $admin_id,
		),
		'annotation_delete_before_parent'
	);
	fl_reading_native_assert( 'annotation_delete_competitor.status', 'response' === $competitor_delete['response']['kind'] && 200 === $competitor_delete['response']['status'] && true === $competitor_delete['response']['data']['deleted'] );
	fl_reading_native_assert( 'annotation_delete_competitor.native_results', array( 1 ) === $competitor_delete['stats']['annotation_race_writer_results'] && array( 0 ) === $competitor_delete['stats']['annotation_delete_results'] );
	fl_reading_native_assert( 'annotation_delete_competitor.global_absence', 1 === $competitor_delete['stats']['annotation_absence_reads'] && null === $competitor_delete['stats']['annotation_absence_results'][0] );
	fl_reading_native_assert( 'annotation_delete_competitor.independent_absence', null === fl_reading_native_annotation_row( $race_db, (int) $seeded['id'] ) && '' === $race_db->last_error );
	fl_reading_native_assert_annotation_shape( 'annotation_delete_competitor', $competitor_delete['stats'], 'delete', 1, 0, 1, 1 );
	$results['delete_competitor_removed'] = array(
		'response_status'   => $competitor_delete['response']['status'],
		'competitor_result' => $competitor_delete['stats']['annotation_race_writer_results'][0],
		'handler_result'    => $competitor_delete['stats']['annotation_delete_results'][0],
		'global_absence'    => $competitor_delete['stats']['annotation_absence_results'][0],
		'call_stats'        => $competitor_delete['stats'],
	);

	$context    = $make_context();
	$seeded     = fl_reading_native_seed_annotation( $race_db, $admin_id, $context );
	$owner_move = fl_reading_native_call_annotation(
		$recording_db,
		$controller,
		'delete',
		array(
			'id'               => (int) $seeded['id'],
			'expected_user_id' => $admin_id,
		),
		'annotation_owner_move_before_delete'
	);
	$owner_row  = fl_reading_native_annotation_row( $race_db, (int) $seeded['id'] );
	fl_reading_native_assert( 'annotation_delete_owner_move.status', 'error' === $owner_move['response']['kind'] && 500 === $owner_move['response']['status'] );
	fl_reading_native_assert( 'annotation_delete_owner_move.native_results', array( 1 ) === $owner_move['stats']['annotation_race_writer_results'] && array( 0 ) === $owner_move['stats']['annotation_delete_results'] );
	$owner_absence_result = $owner_move['stats']['annotation_absence_results'][0] ?? null;
	fl_reading_native_assert( 'annotation_delete_owner_move.global_row_exists', is_array( $owner_row ) && is_array( $owner_absence_result ) && array( 'id' ) === array_keys( $owner_absence_result ) && 1 === $owner_move['stats']['annotation_absence_reads'] && (string) $owner_row['id'] === (string) $owner_absence_result['id'] );
	fl_reading_native_assert_database_integer( 'annotation_delete_owner_move.foreign_owner', $owner_row['user_id'], $admin_id + 1 );
	fl_reading_native_assert_annotation_shape( 'annotation_delete_owner_move', $owner_move['stats'], 'delete', 1, 0, 1, 1 );
	$results['delete_owner_moved'] = array(
		'response_status' => $owner_move['response']['status'],
		'handler_result'  => $owner_move['stats']['annotation_delete_results'][0],
		'global_row_id'   => $owner_absence_result['id'],
		'row_owner'       => $owner_row['user_id'],
		'call_stats'      => $owner_move['stats'],
	);

	$context         = $make_context();
	$replacement     = $make_context( false );
	$seeded          = fl_reading_native_seed_annotation( $race_db, $admin_id, $context );
	$item_delete     = fl_reading_native_call_annotation(
		$recording_db,
		$controller,
		'delete',
		array(
			'id'               => (int) $seeded['id'],
			'expected_user_id' => $admin_id,
		),
		'annotation_item_move_before_delete',
		$replacement['item_id']
	);
	$item_delete_row = fl_reading_native_annotation_row( $race_db, (int) $seeded['id'] );
	fl_reading_native_assert( 'annotation_delete_item_move.status', 'error' === $item_delete['response']['kind'] && 500 === $item_delete['response']['status'] );
	fl_reading_native_assert( 'annotation_delete_item_move.native_results', array( 1 ) === $item_delete['stats']['annotation_race_writer_results'] && array( 0 ) === $item_delete['stats']['annotation_delete_results'] );
	$item_absence_result = $item_delete['stats']['annotation_absence_results'][0] ?? null;
	fl_reading_native_assert( 'annotation_delete_item_move.global_row_exists', is_array( $item_delete_row ) && is_array( $item_absence_result ) && array( 'id' ) === array_keys( $item_absence_result ) && (string) $replacement['item_id'] === (string) $item_delete_row['item_id'] && (string) $item_delete_row['id'] === (string) $item_absence_result['id'] );
	fl_reading_native_assert_annotation_shape( 'annotation_delete_item_move', $item_delete['stats'], 'delete', 1, 0, 1, 1 );
	$results['delete_item_moved'] = array(
		'response_status' => $item_delete['response']['status'],
		'handler_result'  => $item_delete['stats']['annotation_delete_results'][0],
		'moved_item_id'   => $item_delete_row['item_id'],
		'global_row_id'   => $item_absence_result['id'],
		'call_stats'      => $item_delete['stats'],
	);

	$context      = $make_context();
	$seeded       = fl_reading_native_seed_annotation( $race_db, $admin_id, $context );
	$reinsert     = fl_reading_native_call_annotation(
		$recording_db,
		$controller,
		'delete',
		array(
			'id'               => (int) $seeded['id'],
			'expected_user_id' => $admin_id,
		),
		'annotation_reinsert_after_delete'
	);
	$reinsert_row = fl_reading_native_annotation_row( $race_db, (int) $seeded['id'] );
	fl_reading_native_assert( 'annotation_delete_reinsert.status', 'error' === $reinsert['response']['kind'] && 500 === $reinsert['response']['status'] );
	fl_reading_native_assert( 'annotation_delete_reinsert.native_results', array( 1 ) === $reinsert['stats']['annotation_delete_results'] && array( 1 ) === $reinsert['stats']['annotation_race_writer_results'] );
	fl_reading_native_assert( 'annotation_delete_reinsert.captured_exact_preimage', ( $reinsert['stats']['annotation_delete_preimages'][0] ?? null ) === $seeded );
	fl_reading_native_assert( 'annotation_delete_reinsert.preimage_driver_clean', true === ( $reinsert['stats']['annotation_delete_preimage_driver_clean'] ?? false ) );
	$reinsert_absence_result = $reinsert['stats']['annotation_absence_results'][0] ?? null;
	fl_reading_native_assert( 'annotation_delete_reinsert.row_remains', is_array( $reinsert_row ) && is_array( $reinsert_absence_result ) && array( 'id' ) === array_keys( $reinsert_absence_result ) && (string) $reinsert_row['id'] === (string) $seeded['id'] && (string) $reinsert_row['id'] === (string) $reinsert_absence_result['id'] );
	fl_reading_native_assert_database_integer( 'annotation_delete_reinsert.foreign_owner', $reinsert_row['user_id'], $admin_id + 1 );
	foreach ( fl_reading_native_annotation_columns() as $field ) {
		if ( 'user_id' !== $field ) {
			fl_reading_native_assert( 'annotation_delete_reinsert.preserve_' . $field, $seeded[ $field ] === $reinsert_row[ $field ] );
		}
	}
	fl_reading_native_assert_annotation_shape( 'annotation_delete_reinsert', $reinsert['stats'], 'delete', 1, 0, 1, 1 );
	$results['delete_same_id_foreign_reinsert'] = array(
		'response_status' => $reinsert['response']['status'],
		'delete_result'   => $reinsert['stats']['annotation_delete_results'][0],
		'reinsert_result' => $reinsert['stats']['annotation_race_writer_results'][0],
		'global_row_id'   => $reinsert_absence_result['id'],
		'row_owner'       => $reinsert_row['user_id'],
		'call_stats'      => $reinsert['stats'],
	);

	$context        = $make_context();
	$seeded         = fl_reading_native_seed_annotation( $race_db, $admin_id, $context );
	$read_error     = fl_reading_native_call_annotation(
		$recording_db,
		$controller,
		'delete',
		array(
			'id'               => (int) $seeded['id'],
			'expected_user_id' => $admin_id,
		),
		'annotation_absence_read_error'
	);
	$read_error_row = fl_reading_native_annotation_row( $race_db, (int) $seeded['id'] );
	fl_reading_native_assert( 'annotation_delete_absence_error.status', 'error' === $read_error['response']['kind'] && 500 === $read_error['response']['status'] );
	fl_reading_native_assert( 'annotation_delete_absence_error.native_delete', array( 1 ) === $read_error['stats']['annotation_delete_results'] );
	fl_reading_native_assert( 'annotation_delete_absence_error.real_driver_error', false === $read_error['stats']['driver_clean'] && array( true ) === $read_error['stats']['annotation_absence_error_flags'] && 1 === $read_error['stats']['annotation_absence_error_injections'] );
	fl_reading_native_assert( 'annotation_delete_absence_error.independent_absence', null === $read_error_row && '' === $race_db->last_error );
	fl_reading_native_assert( 'annotation_delete_absence_error.no_false_success', 'error' === $read_error['response']['kind'] && 500 === $read_error['response']['status'] );
	fl_reading_native_assert_annotation_shape( 'annotation_delete_absence_error', $read_error['stats'], 'delete', 1, 0, 1, 0, false );
	$results['delete_absence_read_error'] = array(
		'response_status'     => $read_error['response']['status'],
		'delete_result'       => $read_error['stats']['annotation_delete_results'][0],
		'absence_query_error' => $read_error['stats']['annotation_absence_error_flags'][0],
		'independent_absent'  => null === $read_error_row,
		'call_stats'          => $read_error['stats'],
	);

	return $results;
}

try {
	fl_reading_native_preflight();
	require '/var/www/html/wp-load.php';
	$includes_root = '/probe/source/free-library/includes/';
	require_once $includes_root . 'class-free-library-database.php';
	require_once $includes_root . 'core/class-free-library-policy-service.php';
	require_once $includes_root . 'services/class-free-library-reading-workspace-migration.php';
	require_once $includes_root . 'rest-api/class-free-library-rest-reading-controller.php';
	require_once $includes_root . 'free-library-helpers.php';

	require_once __DIR__ . '/class-fl-reading-progress-recording-wpdb.php';

	global $wpdb, $wp_version;
	$wpdb->suppress_errors( true );
	fl_reading_native_assert( 'runtime.php', '8.2.34' === PHP_VERSION );
	fl_reading_native_assert( 'runtime.WordPress', '7.1.3' === $wp_version );
	fl_reading_native_assert( 'runtime.mysqli', extension_loaded( 'mysqli' ) );
	fl_reading_native_assert( 'runtime.fixture_db', DB_NAME === getenv( 'WORDPRESS_DB_NAME' ) && DB_HOST === getenv( 'WORDPRESS_DB_HOST' ) );
	fl_reading_native_assert( 'runtime.fresh_database', ! is_blog_installed() );

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$installed = wp_install(
		'Reading progress fixture',
		'reading_fixture_admin',
		'reading-fixture@invalid',
		false,
		'',
		wp_generate_password( 32, true, true )
	);
	fl_reading_native_assert( 'runtime.wordpress_install', is_array( $installed ) && ! empty( $installed['user_id'] ) && is_blog_installed() );
	$admin_id = (int) $installed['user_id'];
	wp_set_current_user( $admin_id );
	fl_reading_native_assert( 'runtime.admin_principal', get_current_user_id() === $admin_id && current_user_can( 'manage_options' ) );

	$database_version = $wpdb->get_var( 'SELECT VERSION()' );
	$sql_mode         = $wpdb->get_var( 'SELECT @@SESSION.sql_mode' );
	fl_reading_native_assert( 'runtime.database_identity', is_string( $database_version ) && is_string( $sql_mode ) );

	$first_connection = $wpdb;
	$table_prefix     = $wpdb->prefix;
	$recording_db     = new FL_Reading_Progress_Recording_WPDB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
	$recording_db->set_prefix( $table_prefix, true );
	$recording_db->suppress_errors( true );
	$race_db = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
	$race_db->set_prefix( $table_prefix, true );
	$race_db->suppress_errors( true );
	$recording_db->progress_table   = $table_prefix . 'free_library_reading_progress';
	$recording_db->annotation_table = $table_prefix . 'free_library_reading_annotations';
	$recording_db->race_connection  = $race_db;
	$wpdb                           = $recording_db;
	fl_reading_native_assert( 'runtime.request_db_identity', $wpdb->prefix === $table_prefix && $wpdb->get_var( 'SELECT DATABASE()' ) === DB_NAME );
	fl_reading_native_assert( 'runtime.race_db_identity', $race_db->prefix === $table_prefix && $race_db->get_var( 'SELECT DATABASE()' ) === DB_NAME );
	unset( $first_connection );

	$schema_result = Free_Library_Database::instance()->ensure_reading_workspace_schema();
	$schema_status = Free_Library_Reading_Workspace_Migration::schema_status();
	fl_reading_native_assert( 'schema.ensure_ready', is_array( $schema_result ) && ! empty( $schema_result['ready'] ) );
	fl_reading_native_assert( 'schema.read_only_status_ready', is_array( $schema_status ) && ! empty( $schema_status['ready'] ) );

	$charset_collate = $wpdb->get_charset_collate();
	$items_table     = Free_Library_Database::instance()->get_table_name( 'items' );
	$versions_table  = Free_Library_Database::instance()->get_table_name( 'item_versions' );
	$items_sql       = "CREATE TABLE {$items_table} (
		id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
		title TEXT NOT NULL,
		slug VARCHAR(255) NOT NULL,
		author_id BIGINT(20) UNSIGNED NOT NULL,
		visibility VARCHAR(20) NOT NULL DEFAULT 'public',
		access_level VARCHAR(30) NOT NULL DEFAULT 'default',
		status VARCHAR(20) NOT NULL DEFAULT 'publish',
		PRIMARY KEY (id),
		UNIQUE KEY slug (slug)
	) {$charset_collate}";
	$versions_sql    = "CREATE TABLE {$versions_table} (
		id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
		item_id BIGINT(20) UNSIGNED NOT NULL,
		file_type VARCHAR(50) NOT NULL,
		source_type VARCHAR(20) DEFAULT NULL,
		original_filename TEXT,
		readiness_status VARCHAR(20) NOT NULL DEFAULT 'ready',
		PRIMARY KEY (id),
		KEY item_id (item_id)
	) {$charset_collate}";
	fl_reading_native_assert( 'schema.synthetic_items', false !== $race_db->query( $items_sql ) );
	fl_reading_native_assert( 'schema.synthetic_versions', false !== $race_db->query( $versions_sql ) );

	$controller_reflection = new ReflectionClass( Free_Library_REST_Reading_Controller::class );
	$controller            = $controller_reflection->newInstanceWithoutConstructor();
	fl_reading_native_assert( 'controller.instance', $controller instanceof Free_Library_REST_Reading_Controller );

	$next_sequence = 0;
	$make_context  = static function ( bool $with_version = true ) use ( &$next_sequence, $race_db, $admin_id ): array {
		++$next_sequence;
		return fl_reading_native_context( $race_db, $admin_id, $next_sequence, $with_version );
	};
	$results       = array();

	$context = $make_context();
	$insert  = fl_reading_native_call_progress(
		$recording_db,
		$controller,
		array(
			'item_id'          => $context['item_id'],
			'version_id'       => $context['version_id'],
			'expected_user_id' => $admin_id,
			'progress_percent' => 8.1234,
			'locator'          => array( 'page' => 4 ),
		)
	);
	fl_reading_native_assert( 'insert.status', 'response' === $insert['response']['kind'] && 201 === $insert['response']['status'] );
	$insert_body = $insert['response']['data'];
	fl_reading_native_assert( 'insert.body_identity', $insert_body['user_id'] === $admin_id && $insert_body['item_id'] === $context['item_id'] && $insert_body['version_id'] === $context['version_id'] );
	fl_reading_native_assert( 'insert.body_values', 'pdf' === $insert_body['format'] && array( 'page' => 4 ) === $insert_body['locator'] && 8.12 === $insert_body['progress_percent'] );
	$insert_row = fl_reading_native_progress_row( $race_db, $insert_body['id'] );
	fl_reading_native_assert( 'insert.native_postimage', is_array( $insert_row ) && '8.12' === $insert_row['progress_percent'] && '{"page":4}' === $insert_row['locator_json'] );
	$insert_data = $insert['stats']['progress_insert_inputs'][0]['data'];
	foreach ( array( 'created_at', 'updated_at', 'last_read_at' ) as $timestamp_field ) {
		fl_reading_native_assert( 'insert.timestamp_postimage.' . $timestamp_field, $insert_row[ $timestamp_field ] === $insert_data[ $timestamp_field ] );
	}
	fl_reading_native_assert_call_shape( 'insert', $insert['stats'], 1, 0 );
	$results['ordinary_insert'] = array(
		'response_status'      => $insert['response']['status'],
		'response_progress'    => $insert_body['progress_percent'],
		'response_locator'     => $insert_body['locator'],
		'native_progress_text' => $insert_row['progress_percent'],
		'native_locator_bytes' => $insert_row['locator_json'],
		'call_stats'           => $insert['stats'],
	);

	$context = $make_context();
	$seeded  = fl_reading_native_seed_progress( $race_db, $admin_id, $context, '{"page":3}' );
	$update  = fl_reading_native_call_progress(
		$recording_db,
		$controller,
		array(
			'item_id'          => $context['item_id'],
			'version_id'       => $context['version_id'],
			'expected_user_id' => $admin_id,
			'progress_percent' => 33.335,
			'locator'          => array( 'page' => 8 ),
		)
	);
	fl_reading_native_assert( 'update.status', 'response' === $update['response']['kind'] && 200 === $update['response']['status'] );
	$update_body = $update['response']['data'];
	fl_reading_native_assert( 'update.body_values', 33.34 === $update_body['progress_percent'] && array( 'page' => 8 ) === $update_body['locator'] );
	$update_row = fl_reading_native_progress_row( $race_db, (int) $seeded['id'] );
	fl_reading_native_assert( 'update.native_postimage', is_array( $update_row ) && '33.34' === $update_row['progress_percent'] && '{"page":8}' === $update_row['locator_json'] );
	fl_reading_native_assert( 'update.created_at_preserved', $seeded['created_at'] === $update_row['created_at'] );
	$update_data = $update['stats']['progress_update_inputs'][0]['data'];
	foreach ( array( 'updated_at', 'last_read_at' ) as $timestamp_field ) {
		fl_reading_native_assert( 'update.timestamp_postimage.' . $timestamp_field, $update_row[ $timestamp_field ] === $update_data[ $timestamp_field ] );
	}
	$update_where = $update['stats']['progress_update_inputs'][0]['where'] ?? array();
	fl_reading_native_assert(
		'update.exact_tuple_predicate',
		array( 'id', 'user_id', 'item_id', 'version_id' ) === ( $update['stats']['progress_update_inputs'][0]['where_fields'] ?? array() )
		&& (int) ( $update_where['id'] ?? 0 ) === (int) $seeded['id']
		&& (int) ( $update_where['user_id'] ?? 0 ) === $admin_id
		&& (int) ( $update_where['item_id'] ?? 0 ) === $context['item_id']
		&& (int) ( $update_where['version_id'] ?? 0 ) === $context['version_id']
	);
	fl_reading_native_assert_call_shape( 'update', $update['stats'], 0, 1 );
	$results['ordinary_update'] = array(
		'response_status'      => $update['response']['status'],
		'response_progress'    => $update_body['progress_percent'],
		'native_progress_text' => $update_row['progress_percent'],
		'created_at_preserved' => $update_row['created_at'] === $seeded['created_at'],
		'update_predicate'     => $update_where,
		'call_stats'           => $update['stats'],
	);

	$context = $make_context();
	$seeded  = fl_reading_native_seed_progress( $race_db, $admin_id, $context, '{"page":2}' );
	$equal   = fl_reading_native_call_progress(
		$recording_db,
		$controller,
		array(
			'item_id'          => $context['item_id'],
			'version_id'       => $context['version_id'],
			'expected_user_id' => $admin_id,
			'progress_percent' => 20.25,
			'locator'          => array( 'page' => 7 ),
		),
		'equal_update_before_parent'
	);
	fl_reading_native_assert( 'zero_equal.status', 'response' === $equal['response']['kind'] && 200 === $equal['response']['status'] );
	fl_reading_native_assert( 'zero_equal.native_results', 1 === $equal['stats']['race_writer_result'] && array( 0 ) === $equal['stats']['progress_update_results'] );
	$equal_row = fl_reading_native_progress_row( $race_db, (int) $seeded['id'] );
	fl_reading_native_assert( 'zero_equal.postimage', is_array( $equal_row ) && '20.25' === $equal_row['progress_percent'] && '{"page":7}' === $equal_row['locator_json'] );
	fl_reading_native_assert_call_shape( 'zero_equal', $equal['stats'], 0, 1 );
	$results['legitimate_native_zero'] = array(
		'response_status'         => $equal['response']['status'],
		'race_writer_result'      => $equal['stats']['race_writer_result'],
		'controller_write_result' => $equal['stats']['progress_update_results'],
		'native_postimage'        => array(
			'progress_percent' => $equal_row['progress_percent'],
			'locator_json'     => $equal_row['locator_json'],
		),
		'call_stats'              => $equal['stats'],
	);

	$context     = $make_context();
	$replacement = $make_context( false );
	$seeded      = fl_reading_native_seed_progress( $race_db, $admin_id, $context, '{"page":5}' );
	$mismatch    = fl_reading_native_call_progress(
		$recording_db,
		$controller,
		array(
			'item_id'          => $context['item_id'],
			'version_id'       => $context['version_id'],
			'expected_user_id' => $admin_id,
			'progress_percent' => 45.67,
			'locator'          => array( 'page' => 6 ),
		),
		'identity_move_before_parent',
		$replacement['item_id']
	);
	fl_reading_native_assert( 'tuple_mismatch.status', 'error' === $mismatch['response']['kind'] && 500 === $mismatch['response']['status'] );
	fl_reading_native_assert( 'tuple_mismatch.native_result', 1 === $mismatch['stats']['race_writer_result'] && array( 0 ) === $mismatch['stats']['progress_update_results'] );
	$mismatch_row = fl_reading_native_progress_row( $race_db, (int) $seeded['id'] );
	fl_reading_native_assert(
		'tuple_mismatch.preimage_retained',
		is_array( $mismatch_row )
		&& (string) $replacement['item_id'] === $mismatch_row['item_id']
		&& '7.89' === $mismatch_row['progress_percent']
		&& '{"page":5}' === $mismatch_row['locator_json']
		&& $seeded['created_at'] === $mismatch_row['created_at']
	);
	fl_reading_native_assert_call_shape( 'tuple_mismatch', $mismatch['stats'], 0, 1 );
	$results['mismatching_zero'] = array(
		'response_status'         => $mismatch['response']['status'],
		'race_writer_result'      => $mismatch['stats']['race_writer_result'],
		'controller_write_result' => $mismatch['stats']['progress_update_results'],
		'native_postimage'        => array(
			'item_id'          => $mismatch_row['item_id'],
			'progress_percent' => $mismatch_row['progress_percent'],
			'locator_json'     => $mismatch_row['locator_json'],
			'created_at'       => $mismatch_row['created_at'],
		),
		'call_stats'              => $mismatch['stats'],
	);

	$context = $make_context();
	$seeded  = fl_reading_native_seed_progress( $race_db, $admin_id, $context, '{"page":1}' );
	$drift   = fl_reading_native_call_progress(
		$recording_db,
		$controller,
		array(
			'item_id'          => $context['item_id'],
			'version_id'       => $context['version_id'],
			'expected_user_id' => $admin_id,
			'progress_percent' => 12.34,
			'locator'          => array( 'page' => 10 ),
		),
		'postimage_drift'
	);
	fl_reading_native_assert( 'postimage_drift.status', 'error' === $drift['response']['kind'] && 500 === $drift['response']['status'] );
	fl_reading_native_assert( 'postimage_drift.race_writer', 1 === $drift['stats']['race_writer_result'] && 1 === $drift['stats']['progress_postimage_reads'] );
	$drift_row = fl_reading_native_progress_row( $race_db, (int) $seeded['id'] );
	fl_reading_native_assert( 'postimage_drift.competing_value_retained', is_array( $drift_row ) && '44.44' === $drift_row['progress_percent'] && '{"page":10}' === $drift_row['locator_json'] );
	fl_reading_native_assert_call_shape( 'postimage_drift', $drift['stats'], 0, 1 );
	$results['postimage_drift'] = array(
		'response_status'    => $drift['response']['status'],
		'race_writer_result' => $drift['stats']['race_writer_result'],
		'native_postimage'   => array(
			'progress_percent' => $drift_row['progress_percent'],
			'locator_json'     => $drift_row['locator_json'],
		),
		'call_stats'         => $drift['stats'],
	);

	$context     = $make_context();
	$unique_race = fl_reading_native_call_progress(
		$recording_db,
		$controller,
		array(
			'item_id'          => $context['item_id'],
			'version_id'       => $context['version_id'],
			'expected_user_id' => $admin_id,
			'progress_percent' => 23.45,
			'locator'          => array( 'page' => 11 ),
		),
		'unique_insert_before_parent'
	);
	fl_reading_native_assert( 'unique_insert.status', 'error' === $unique_race['response']['kind'] && 500 === $unique_race['response']['status'] );
	fl_reading_native_assert( 'unique_insert.native_results', 1 === $unique_race['stats']['race_writer_result'] && array( false ) === $unique_race['stats']['progress_insert_results'] );
	$unique_table = Free_Library_Database::instance()->get_table_name( 'reading_progress' );
	$unique_row   = $race_db->get_row(
		$race_db->prepare(
			"SELECT * FROM {$unique_table} WHERE user_id = %d AND item_id = %d AND version_id = %d",
			$admin_id,
			$context['item_id'],
			$context['version_id']
		),
		ARRAY_A
	);
	fl_reading_native_assert( 'unique_insert.competitor_retained', is_array( $unique_row ) && '76.54' === $unique_row['progress_percent'] && '{"page":99}' === $unique_row['locator_json'] );
	fl_reading_native_assert_call_shape( 'unique_insert', $unique_race['stats'], 1, 0 );
	$results['insert_uniqueness_race'] = array(
		'response_status'       => $unique_race['response']['status'],
		'race_writer_result'    => $unique_race['stats']['race_writer_result'],
		'parent_insert_result'  => $unique_race['stats']['progress_insert_results'],
		'native_competitor_row' => array(
			'progress_percent' => $unique_row['progress_percent'],
			'locator_json'     => $unique_row['locator_json'],
		),
		'call_stats'            => $unique_race['stats'],
	);

	$locator_cases = array(
		'sql_null'      => null,
		'empty'         => '',
		'zero_string'   => '0',
		'false_string'  => 'false',
		'json_object'   => '{"page":8}',
		'invalid_bytes' => '{legacy bytes',
	);
	foreach ( $locator_cases as $locator_case => $locator ) {
		$context = $make_context();
		$seeded  = fl_reading_native_seed_progress( $race_db, $admin_id, $context, $locator );
		$omitted = fl_reading_native_call_progress(
			$recording_db,
			$controller,
			array(
				'item_id'          => $context['item_id'],
				'version_id'       => $context['version_id'],
				'expected_user_id' => $admin_id,
				'progress_percent' => 30.12,
			)
		);
		fl_reading_native_assert( 'omitted_locator.status', 'response' === $omitted['response']['kind'] && 200 === $omitted['response']['status'] );
		$omitted_row = fl_reading_native_progress_row( $race_db, (int) $seeded['id'] );
		fl_reading_native_assert( 'omitted_locator.bytes_preserved', is_array( $omitted_row ) && $seeded['locator_json'] === $omitted_row['locator_json'] );
		fl_reading_native_assert( 'omitted_locator.created_preserved', $seeded['created_at'] === $omitted_row['created_at'] );
		fl_reading_native_assert_call_shape( 'omitted_locator', $omitted['stats'], 0, 1 );
		$results[ 'omitted_locator_' . $locator_case ] = array(
			'response_status'      => $omitted['response']['status'],
			'locator_before'       => $seeded['locator_json'],
			'locator_after'        => $omitted_row['locator_json'],
			'created_at_preserved' => $seeded['created_at'] === $omitted_row['created_at'],
			'call_stats'           => $omitted['stats'],
		);
	}

	$context   = $make_context( false );
	$item_only = fl_reading_native_call_progress(
		$recording_db,
		$controller,
		array(
			'item_id'          => $context['item_id'],
			'expected_user_id' => $admin_id,
			'progress_percent' => 18.5,
			'locator_json'     => 'false',
		)
	);
	fl_reading_native_assert( 'item_only_false_locator.status', 'response' === $item_only['response']['kind'] && 201 === $item_only['response']['status'] );
	fl_reading_native_assert( 'item_only_false_locator.response', false === $item_only['response']['data']['locator'] && 0 === $item_only['response']['data']['version_id'] );
	$item_only_row = fl_reading_native_progress_row( $race_db, (int) $item_only['response']['data']['id'] );
	fl_reading_native_assert( 'item_only_false_locator.storage', is_array( $item_only_row ) && 'false' === $item_only_row['locator_json'] && '0' === $item_only_row['version_id'] );
	fl_reading_native_assert_call_shape( 'item_only', $item_only['stats'], 1, 0 );
	$results['item_only_version_zero'] = array(
		'response_status'     => $item_only['response']['status'],
		'response_version_id' => $item_only['response']['data']['version_id'],
		'response_locator'    => $item_only['response']['data']['locator'],
		'native_locator_json' => $item_only_row['locator_json'],
		'call_stats'          => $item_only['stats'],
	);

	$context = $make_context();
	$denied  = fl_reading_native_call_progress(
		$recording_db,
		$controller,
		array(
			'item_id'          => $context['item_id'],
			'version_id'       => $context['version_id'],
			'expected_user_id' => $admin_id + 1,
			'progress_percent' => 64.32,
		)
	);
	fl_reading_native_assert( 'principal_mismatch.status', 'error' === $denied['response']['kind'] && 403 === $denied['response']['status'] && 'reader_principal_changed' === $denied['response']['code'] );
	fl_reading_native_assert_call_shape( 'principal_mismatch', $denied['stats'], 0, 0 );
	fl_reading_native_assert( 'principal_mismatch.no_progress_reads', 0 === $denied['stats']['progress_context_reads'] && 0 === $denied['stats']['progress_postimage_reads'] );
	$results['expected_principal_mismatch'] = array(
		'response_status' => $denied['response']['status'],
		'response_code'   => $denied['response']['code'],
		'call_stats'      => $denied['stats'],
	);
	$results['dispatched_principal_guards'] = fl_reading_native_principal_dispatch( $controller, $recording_db, $race_db, $admin_id );
	$results['annotation_persistence']      = fl_reading_native_annotation_cases( $recording_db, $controller, $race_db, $admin_id, $make_context );

	$measurement = array(
		'ok'                => true,
		'engine'            => getenv( 'FL_PROGRESS_NATIVE_ENGINE' ),
		'php_version'       => PHP_VERSION,
		'wordpress_version' => $wp_version,
		'database_version'  => $database_version,
		'sql_mode'          => $sql_mode,
		'principal'         => array(
			'wp_user_id'     => $admin_id,
			'manage_options' => current_user_can( 'manage_options' ),
		),
		'schema_ready'      => ! empty( $schema_status['ready'] ),
		'policy'            => array(
			'kind'                           => $context['decision']['factors']['projection_kind'] ?? 'standalone',
			'actual_admin_decision_verified' => true,
		),
		'cases'             => $results,
	);

	while ( ob_get_level() > 0 ) {
		ob_end_clean();
	}
	fwrite( STDOUT, wp_json_encode( $measurement, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Emits the fixture's neutral result on its captured CLI stream.
	fflush( STDOUT );
	exit( 0 );
} catch ( Throwable $exception ) {
	$failure = array(
		'ok'                => false,
		'stage'             => $GLOBALS['fl_reading_native_case'],
		'exception_type'    => get_class( $exception ),
		'php_version'       => PHP_VERSION,
		'wordpress_version' => isset( $wp_version ) ? $wp_version : null,
	);
	while ( ob_get_level() > 0 ) {
		ob_end_clean();
	}
	fwrite( STDERR, json_encode( $failure, JSON_UNESCAPED_SLASHES ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.WP.AlternativeFunctions.json_encode_json_encode -- This pre-bootstrap failure path must work even when WordPress is unavailable.
	fflush( STDERR );
	exit( 1 );
}
