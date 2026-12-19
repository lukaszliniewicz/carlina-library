<?php
/**
 * Native acceptance for the content-category parent mutation owner.
 *
 * The library entrypoint is inert. Its fixed child protocol runs only when
 * this file is directly invoked with argv[1] = child by this fixture.
 *
 * @package FreeLibrary\Tests\Integration
 */

declare( strict_types=1 );

// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.WP.AlternativeFunctions.file_system_operations_fread, WordPress.WP.AlternativeFunctions.file_system_operations_fclose, WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- This disposable fixture owns a fixed child-process pipe protocol; WP_Filesystem cannot operate on its pipes.

/**
 * Assert a bounded fixture fact without exposing native diagnostics.
 *
 * @param bool   $condition Required invariant.
 * @param string $name Fixed assertion name.
 * @return void
 * @throws RuntimeException On a failed fixed assertion.
 */
function filecmd_taxonomy_parent_assert( bool $condition, string $name ): void {
	if ( $condition ) {
		return;
	}
	if ( function_exists( 'filecmd_assert' ) ) {
		filecmd_assert( false, 'Category-parent native assertion failed: ' . $name );
	}
	throw new RuntimeException( $name ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Private assertion identifiers are mapped to a bounded neutral pipe result, never rendered as HTML.
}

/**
 * Emit one fixed child signal.
 *
 * @param string $signal Fixed event or numeric connection identifier.
 * @return void
 */
function filecmd_taxonomy_parent_signal( string $signal ): void {
	filecmd_taxonomy_parent_assert( 1 === preg_match( '/\A(?:held|done|wait:[1-9][0-9]*)\z/D', $signal ), 'child.signal_shape' );
	fwrite( STDOUT, $signal . "\n" );
	fflush( STDOUT );
}

/**
 * Wait for the parent's exact release command with a finite deadline.
 *
 * @return void
 */
function filecmd_taxonomy_parent_wait_release(): void {
	$deadline = microtime( true ) + 20;
	$buffer   = '';
	stream_set_blocking( STDIN, false );
	while ( microtime( true ) < $deadline ) {
		$read   = array( STDIN );
		$write  = null;
		$except = null;
		$ready  = stream_select( $read, $write, $except, 0, 100000 );
		filecmd_taxonomy_parent_assert( false !== $ready, 'child.release_select' );
		if ( 0 === $ready ) {
			continue;
		}
		$chunk = fread( STDIN, 64 );
		filecmd_taxonomy_parent_assert( false !== $chunk && ! ( '' === $chunk && feof( STDIN ) ), 'child.release_read' );
		$buffer .= $chunk;
		filecmd_taxonomy_parent_assert( strlen( $buffer ) <= 32, 'child.release_bound' );
		if ( false !== strpos( $buffer, "\n" ) ) {
			filecmd_taxonomy_parent_assert( "release\n" === $buffer, 'child.release_command' );
			return;
		}
	}
	filecmd_taxonomy_parent_assert( false, 'child.release_deadline' );
}

/**
 * Parse one canonical positive native identifier.
 *
 * @param mixed $value Native integer or decimal string.
 * @param bool  $allow_zero Whether the parent-root sentinel is valid.
 * @return int
 */
function filecmd_taxonomy_parent_canonical_id( mixed $value, bool $allow_zero = false ): int {
	if ( is_int( $value ) ) {
		filecmd_taxonomy_parent_assert( $value >= ( $allow_zero ? 0 : 1 ), 'id.range' );
		return $value;
	}
	filecmd_taxonomy_parent_assert( is_string( $value ), 'id.type' );
	$pattern = $allow_zero ? '/\A(?:0|[1-9][0-9]*)\z/D' : '/\A[1-9][0-9]*\z/D';
	filecmd_taxonomy_parent_assert( 1 === preg_match( $pattern, $value ), 'id.decimal' );
	$integer = filter_var( $value, FILTER_VALIDATE_INT );
	filecmd_taxonomy_parent_assert( is_int( $integer ) && $integer >= ( $allow_zero ? 0 : 1 ), 'id.php_range' );
	return $integer;
}

/**
 * Build a controller request using the same REST method boundary as clients.
 *
 * @param string              $method HTTP method.
 * @param string              $route REST path.
 * @param array<string,mixed> $params Request parameters.
 * @return WP_REST_Request
 */
function filecmd_taxonomy_parent_request( string $method, string $route, array $params ): WP_REST_Request {
	$request = new WP_REST_Request( $method, $route );
	foreach ( $params as $key => $value ) {
		$request->set_param( $key, $value );
	}
	return $request;
}

/**
 * Seed one fixture-owned term row and retain its ID for exact cleanup.
 *
 * @param string $name Unique synthetic name.
 * @param string $taxonomy Term taxonomy.
 * @param int    $parent_id Direct parent value.
 * @return int
 */
function filecmd_taxonomy_parent_seed( string $name, string $taxonomy = 'content_category', int $parent_id = 0 ): int {
	global $wpdb;
	$table = filecmd_table( 'terms' );
	$slug  = sanitize_title( $name );
	filecmd_taxonomy_parent_assert(
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Seed only this fixture-owned native row and retain its exact ID for cleanup.
		1 === $wpdb->insert(
			$table,
			array(
				'taxonomy'    => $taxonomy,
				'name'        => $name,
				'slug'        => $slug,
				'description' => 'Synthetic category-parent acceptance row.',
				'parent'      => $parent_id,
			)
		) && '' === $wpdb->last_error,
		'seed.insert'
	);
	$id = filecmd_taxonomy_parent_canonical_id( $wpdb->insert_id );
	$GLOBALS['filecmd_taxonomy_parent_owned_ids'][] = $id;
	return $id;
}

/**
 * Read one exact terms-table row.
 *
 * @param int $term_id Term ID.
 * @return array<string,mixed>|null
 */
function filecmd_taxonomy_parent_row( int $term_id ): ?array {
	global $wpdb;
	$table = filecmd_table( 'terms' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the exact native disposable postimage without cache.
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE term_id = %d', $table, $term_id ), ARRAY_A );
	filecmd_taxonomy_parent_assert( ( null === $row || is_array( $row ) ) && '' === $wpdb->last_error, 'row.read' );
	return is_array( $row ) ? $row : null;
}

/**
 * Assert the REST error contract with no dependence on localized text.
 *
 * @param mixed  $response Actual controller result.
 * @param string $code Expected error code.
 * @param int    $status Expected HTTP status.
 * @param string $name Fixed assertion name.
 * @return void
 */
function filecmd_taxonomy_parent_expect_error( mixed $response, string $code, int $status, string $name ): void {
	filecmd_taxonomy_parent_assert(
		$response instanceof WP_Error
		&& $code === $response->get_error_code()
		&& array( 'status' => $status ) === $response->get_error_data(),
		$name
	);
}

/**
 * Match a fixed row-lock SELECT for one selected term ID.
 *
 * @param string $query SQL passed through WordPress' query filter.
 * @param string $table Exact terms table.
 * @param int    $term_id Exact locked term ID.
 * @return bool
 */
function filecmd_taxonomy_parent_is_lock_query( string $query, string $table, int $term_id ): bool {
	$sql = str_replace( '`', '', preg_replace( '/\s+/', ' ', trim( $query ) ) );
	return 1 === preg_match(
		'/\ASELECT\b.*\bFROM\s+' . preg_quote( $table, '/' ) . '\b.*\bWHERE\b.*\bterm_id\s*=\s*' . $term_id . '(?:\s|$).*\bFOR\s+UPDATE\z/i',
		$sql
	);
}

/**
 * Execute one child REST operation using the exact bounded pipe protocol.
 *
 * @param array<int,string> $argv Child command vector.
 * @return int Exit status.
 */
function filecmd_taxonomy_parent_child_main( array $argv ): int {
	ini_set( 'display_errors', '0' ); // phpcs:ignore WordPress.PHP.IniSet.display_errors_Disallowed -- Keep the private pipe protocol free of native diagnostics.
	ini_set( 'log_errors', '0' ); // phpcs:ignore WordPress.PHP.IniSet.log_errors_Disallowed -- Never copy fixture diagnostics to the child output.
	ob_start( static fn(): string => '' );
	$failed = 'child.unexpected';
	try {
		filecmd_taxonomy_parent_assert( 'cli' === PHP_SAPI && 6 === count( $argv ) && 'child' === ( $argv[1] ?? null ), 'child.argv' );
		filecmd_taxonomy_parent_assert( '1' === getenv( 'FL_FILECMD_CATEGORY_PARENT_REHEARSAL' ), 'child.disposable_flag' );
		filecmd_taxonomy_parent_assert( 'db:3306' === getenv( 'WORDPRESS_DB_HOST' ), 'child.db_host' );
		$database_name = getenv( 'WORDPRESS_DB_NAME' );
		filecmd_taxonomy_parent_assert( is_string( $database_name ) && 1 === preg_match( '/\Afl_filecmd_[a-f0-9]{8}\z/D', $database_name ), 'child.db_name' );
		$mode = $argv[2];
		filecmd_taxonomy_parent_assert( in_array( $mode, array( 'hold-update', 'wait-update', 'hold-delete', 'wait-delete' ), true ), 'child.mode' );
		$actor_id  = filecmd_taxonomy_parent_canonical_id( $argv[3] );
		$target_id = filecmd_taxonomy_parent_canonical_id( $argv[4] );
		$parent_id = filecmd_taxonomy_parent_canonical_id( $argv[5], true );

		define( 'WP_INSTALLING', true );
		define( 'DISABLE_WP_CRON', true );
		define( 'WP_HTTP_BLOCK_EXTERNAL', true );
		define( 'WP_HOME', 'http://category-parent-fixture.invalid' );
		define( 'WP_SITEURL', 'http://category-parent-fixture.invalid' );
		define( 'WP_USE_THEMES', false );
		$GLOBALS['filecmd_taxonomy_parent_child_mail_calls'] = 0;
		if ( ! function_exists( 'wp_mail' ) ) {
			/**
			 * Count and block mail in the isolated preinstalled child.
			 *
			 * @return bool
			 */
			function wp_mail(): bool { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- WordPress pluggable stub; extra call arguments are accepted by PHP.
				++$GLOBALS['filecmd_taxonomy_parent_child_mail_calls'];
				return true;
			}
		}
		require_once '/var/www/html/wp-load.php';
		global $wpdb, $wp_version;
		filecmd_taxonomy_parent_assert( '7.1.3' === $wp_version && 8 === PHP_MAJOR_VERSION && 2 === PHP_MINOR_VERSION, 'child.runtime' );
		filecmd_taxonomy_parent_assert( DB_NAME === $database_name && 'db:3306' === DB_HOST && true === wp_installing(), 'child.bootstrapped_environment' );
		filecmd_taxonomy_parent_assert( is_blog_installed(), 'child.site_preinstalled' );
		$http_calls = 0;
		$deny_http  = static function () use ( &$http_calls ) {
			++$http_calls;
			return new WP_Error( 'fixture_http_forbidden', 'Provider HTTP is unavailable in this fixture.' );
		};
		add_filter( 'pre_http_request', $deny_http, PHP_INT_MAX );
		if ( ! class_exists( 'Free_Library_Database' ) ) {
			require_once '/fixtures/free-library/free-library.php';
		}
		require_once '/fixtures/free-library/includes/rest-api/class-free-library-rest-taxonomies-controller.php';
		$wpdb->suppress_errors( true );
		filecmd_taxonomy_parent_assert( DB_NAME === $wpdb->get_var( 'SELECT DATABASE()' ) && '' === $wpdb->last_error, 'child.current_database' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixed current disposable database check.
		$connection_id = $wpdb->get_var( 'SELECT CONNECTION_ID()' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixed child-local physical session identity.
		filecmd_taxonomy_parent_assert( is_string( $connection_id ) && ctype_digit( $connection_id ) && (int) $connection_id > 0, 'child.connection_id' );
		filecmd_taxonomy_parent_assert( '1' === (string) $wpdb->get_var( 'SELECT @@SESSION.autocommit' ) && false === Free_Library_Transaction_State::is_active( $wpdb ), 'child.idle_autocommit' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixed native transaction preflight.
		$terms_table = Free_Library_Database::instance()->get_table_name( 'terms' );
		filecmd_taxonomy_parent_assert( is_string( $terms_table ) && '' !== $terms_table, 'child.terms_table' );
		$engine = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $terms_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixed terms-table engine preflight.
		filecmd_taxonomy_parent_assert( 'InnoDB' === $engine && '' === $wpdb->last_error, 'child.terms_engine' );
		$controller = new Free_Library_REST_Taxonomies_Controller();
		$actor      = get_user_by( 'id', $actor_id );
		filecmd_taxonomy_parent_assert( $actor instanceof WP_User, 'child.actor_exists' );
		wp_set_current_user( $actor_id );
		filecmd_taxonomy_parent_assert( current_user_can( 'manage_options' ), 'child.actor_admin' );
		$lock_signaled = false;
		$commit_paused = false;
		$commit_count  = 0;
		$filter        = static function ( string $query ) use ( $mode, $connection_id, $terms_table, $target_id, $parent_id, &$lock_signaled, &$commit_paused, &$commit_count ): string {
			if ( str_starts_with( $mode, 'wait-' ) && ! $lock_signaled ) {
				$lock_ids = 'wait-update' === $mode ? array_values( array_unique( array_filter( array( $target_id, $parent_id ) ) ) ) : array( $target_id );
				foreach ( $lock_ids as $lock_id ) {
					if ( filecmd_taxonomy_parent_is_lock_query( $query, $terms_table, (int) $lock_id ) ) {
						$lock_signaled = true;
						filecmd_taxonomy_parent_signal( 'wait:' . $connection_id );
						break;
					}
				}
			}
			if ( in_array( $mode, array( 'hold-update', 'hold-delete' ), true ) && 'COMMIT AND NO CHAIN NO RELEASE' === trim( $query ) ) {
				++$commit_count;
				filecmd_taxonomy_parent_assert( 1 === $commit_count && ! $commit_paused, 'child.commit_count' );
				$commit_paused = true;
				filecmd_taxonomy_parent_signal( 'held' );
				filecmd_taxonomy_parent_wait_release();
			}
			return $query;
		};
		add_filter( 'query', $filter, PHP_INT_MIN );
		try {
			if ( in_array( $mode, array( 'hold-update', 'wait-update' ), true ) ) {
				$name     = 'Category parent concurrent update ' . bin2hex( random_bytes( 6 ) );
				$request  = filecmd_taxonomy_parent_request(
					'PUT',
					'/free-library/v1/taxonomies/content_category/terms/' . $target_id,
					array(
						'taxonomy'    => 'content_category',
						'id'          => $target_id,
						'name'        => $name,
						'description' => 'Native category-parent concurrent update.',
						'parent'      => $parent_id,
					)
				);
				$response = $controller->update_term( $request );
			} else {
				$request  = filecmd_taxonomy_parent_request(
					'DELETE',
					'/free-library/v1/taxonomies/content_category/terms/' . $target_id,
					array(
						'taxonomy' => 'content_category',
						'id'       => $target_id,
					)
				);
				$response = $controller->delete_term( $request );
			}
		} finally {
			remove_filter( 'query', $filter, PHP_INT_MIN );
		}
		filecmd_taxonomy_parent_assert( ! str_starts_with( $mode, 'wait-' ) || $lock_signaled, 'child.lock_signal_missing' );
		filecmd_taxonomy_parent_assert( ! str_starts_with( $mode, 'hold-' ) || ( $commit_paused && 1 === $commit_count ), 'child.commit_pause_missing' );
		filecmd_taxonomy_parent_assert( false === Free_Library_Transaction_State::is_active( $wpdb ), 'child.transaction_idle' );
		remove_filter( 'pre_http_request', $deny_http, PHP_INT_MAX );
		filecmd_taxonomy_parent_assert( 0 === $http_calls && 0 === (int) $GLOBALS['filecmd_taxonomy_parent_child_mail_calls'], 'child.no_external_effects' );
		if ( $response instanceof WP_REST_Response ) {
			filecmd_taxonomy_parent_assert( in_array( $response->get_status(), array( 200, 201 ), true ), 'child.response_status' );
			$result = 'success';
		} elseif ( $response instanceof WP_Error && 'category_parent_cycle' === $response->get_error_code() && array( 'status' => 409 ) === $response->get_error_data() ) {
			$result = 'cycle';
		} elseif ( $response instanceof WP_Error && 'invalid_parent' === $response->get_error_code() && array( 'status' => 400 ) === $response->get_error_data() ) {
			$result = 'invalid_parent';
		} elseif ( $response instanceof WP_Error && 'term_not_found' === $response->get_error_code() && array( 'status' => 404 ) === $response->get_error_data() ) {
			$result = 'term_not_found';
		} else {
			filecmd_taxonomy_parent_assert( false, 'child.response_contract' );
		}
		filecmd_taxonomy_parent_signal( 'done' );
		fwrite(
			STDOUT,
			// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- The fixed child failure protocol must also work before WordPress bootstrap.
			(string) json_encode(
				array(
					'ok'     => true,
					'result' => $result,
				),
				JSON_UNESCAPED_SLASHES
			) . "\n"
		);
		fflush( STDOUT );
		return 0;
	} catch ( Throwable $error ) {
		$message = $error->getMessage();
		$failed  = 1 === preg_match( '/\A[A-Za-z0-9_.-]{1,160}\z/D', $message ) ? $message : $failed;
		filecmd_taxonomy_parent_signal( 'done' );
		fwrite(
			STDOUT,
			// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- The fixed child failure protocol must also work before WordPress bootstrap.
			(string) json_encode(
				array(
					'ok'            => false,
					'failed_assert' => $failed,
				),
				JSON_UNESCAPED_SLASHES
			) . "\n"
		);
		fflush( STDOUT );
		return 1;
	}
}

/**
 * Start one isolated child using a fixed argument vector, never a shell.
 *
 * @param string $mode Fixed child operation.
 * @param int    $actor_id Synthetic administrator ID.
 * @param int    $target_id Target term ID.
 * @param int    $parent_id Proposed parent or root sentinel.
 * @return int
 */
function filecmd_taxonomy_parent_spawn( string $mode, int $actor_id, int $target_id, int $parent_id ): int {
	filecmd_taxonomy_parent_assert( in_array( $mode, array( 'hold-update', 'wait-update', 'hold-delete', 'wait-delete' ), true ), 'parent.spawn_mode' );
	$command = array( PHP_BINARY, __FILE__, 'child', $mode, (string) $actor_id, (string) $target_id, (string) $parent_id );
	$process = proc_open(
		$command,
		array(
			0 => array( 'pipe', 'r' ),
			1 => array( 'pipe', 'w' ),
			2 => array( 'pipe', 'w' ),
		),
		$pipes
	);
	filecmd_taxonomy_parent_assert( is_resource( $process ) && is_array( $pipes ), 'parent.spawn_process' );
	foreach ( $pipes as $pipe ) {
		stream_set_blocking( $pipe, false );
	}
	$GLOBALS['filecmd_taxonomy_parent_children'][] = array(
		'process' => $process,
		'pipes'   => $pipes,
		'buffer'  => '',
		'events'  => array(),
		'json'    => null,
		'exit'    => null,
	);
	return array_key_last( $GLOBALS['filecmd_taxonomy_parent_children'] );
}

/**
 * Read bounded child output and reap process statuses without diagnostics.
 *
 * @param int $microseconds Maximum pipe wait.
 * @return void
 */
function filecmd_taxonomy_parent_pump( int $microseconds = 50000 ): void {
	$children = &$GLOBALS['filecmd_taxonomy_parent_children'];
	$read     = array();
	foreach ( $children as $child ) {
		if ( ! is_resource( $child['process'] ) ) {
			continue;
		}
		foreach ( array( 1, 2 ) as $index ) {
			$pipe = $child['pipes'][ $index ] ?? null;
			if ( is_resource( $pipe ) && ! feof( $pipe ) ) {
				$read[] = $pipe;
			}
		}
	}
	if ( array() !== $read ) {
		$write  = null;
		$except = null;
		filecmd_taxonomy_parent_assert( false !== stream_select( $read, $write, $except, 0, min( 100000, max( 0, $microseconds ) ) ), 'parent.pipe_select' );
	}
	foreach ( $children as &$child ) {
		if ( ! is_resource( $child['process'] ) ) {
			continue;
		}
		foreach ( array( 1, 2 ) as $index ) {
			$pipe = $child['pipes'][ $index ] ?? null;
			if ( ! is_resource( $pipe ) || ! in_array( $pipe, $read, true ) ) {
				continue;
			}
			$chunk = fread( $pipe, 4096 );
			filecmd_taxonomy_parent_assert( false !== $chunk, 'parent.pipe_read' );
			if ( 2 === $index ) {
				continue;
			}
			$child['buffer'] .= $chunk;
			filecmd_taxonomy_parent_assert( strlen( $child['buffer'] ) <= 4096, 'parent.stdout_bound' );
			while ( false !== strpos( $child['buffer'], "\n" ) ) {
				$position        = strpos( $child['buffer'], "\n" );
				$line            = substr( $child['buffer'], 0, $position );
				$child['buffer'] = substr( $child['buffer'], $position + 1 );
				if ( in_array( $line, array( 'held', 'done' ), true ) ) {
					filecmd_taxonomy_parent_assert( ! in_array( $line, $child['events'], true ), 'parent.signal_duplicate' );
					$child['events'][] = $line;
				} elseif ( 1 === preg_match( '/\Await:[1-9][0-9]*\z/D', $line ) ) {
					filecmd_taxonomy_parent_assert( ! array_filter( $child['events'], static fn( string $event ): bool => str_starts_with( $event, 'wait:' ) ), 'parent.wait_duplicate' );
					$child['events'][] = $line;
				} else {
					$decoded = json_decode( $line, true );
					if ( is_array( $decoded ) && false === ( $decoded['ok'] ?? null ) && is_string( $decoded['failed_assert'] ?? null ) && 1 === preg_match( '/\A[A-Za-z0-9_.-]{1,160}\z/D', $decoded['failed_assert'] ) ) {
						filecmd_taxonomy_parent_assert( false, $decoded['failed_assert'] );
					}
					filecmd_taxonomy_parent_assert( in_array( 'done', $child['events'], true ) && null === $child['json'] && array( 'ok', 'result' ) === array_keys( is_array( $decoded ) ? $decoded : array() ) && true === ( $decoded['ok'] ?? null ) && in_array( $decoded['result'] ?? null, array( 'success', 'cycle', 'invalid_parent', 'term_not_found' ), true ), 'parent.result_shape' );
					$child['json'] = $decoded;
				}
			}
		}
		if ( null === $child['exit'] ) {
			$status = proc_get_status( $child['process'] );
			if ( ! $status['running'] ) {
				$child['exit'] = $status['exitcode'];
			}
		}
	}
	unset( $child );
}

/**
 * Wait for a finite child event.
 *
 * @param int    $id Child handle.
 * @param string $event Fixed expected event.
 * @return string|null Connection ID for wait events.
 */
function filecmd_taxonomy_parent_wait_event( int $id, string $event ): ?string {
	$deadline = microtime( true ) + 15;
	while ( microtime( true ) < $deadline ) {
		filecmd_taxonomy_parent_pump();
		$child = $GLOBALS['filecmd_taxonomy_parent_children'][ $id ];
		foreach ( $child['events'] as $received ) {
			if ( $event === $received ) {
				return null;
			}
			if ( 'wait' === $event && str_starts_with( $received, 'wait:' ) ) {
				return substr( $received, strlen( 'wait:' ) );
			}
		}
		filecmd_taxonomy_parent_assert( null === $child['exit'], 'parent.event_child_exited' );
	}
	filecmd_taxonomy_parent_assert( false, 'parent.event_deadline' );
	return null;
}

/**
 * Prove a signaled child is actually waiting on an InnoDB row lock.
 *
 * @param string $connection_id Exact child connection identifier.
 * @return void
 */
function filecmd_taxonomy_parent_wait_for_lock( string $connection_id ): void {
	global $wpdb;
	filecmd_taxonomy_parent_assert( ctype_digit( $connection_id ) && (int) $connection_id > 0, 'observer.connection_id' );
	$password = getenv( 'FL_FILECMD_OBSERVER_PASSWORD' );
	filecmd_taxonomy_parent_assert( is_string( $password ) && '' !== $password, 'observer.password' );
	$observer = new wpdb( 'root', $password, DB_NAME, DB_HOST );
	unset( $password );
	$deadline = microtime( true ) + 12;
	try {
		$observer->set_prefix( $wpdb->prefix );
		$observer->suppress_errors( true );
		$observer_connection = $observer->get_var( 'SELECT CONNECTION_ID()' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixed separate read-only lock observer session.
		filecmd_taxonomy_parent_assert( is_string( $observer_connection ) && ctype_digit( $observer_connection ) && $observer_connection !== $connection_id, 'observer.independent_session' );
		filecmd_taxonomy_parent_assert( DB_NAME === $observer->get_var( 'SELECT DATABASE()' ) && '' === $observer->last_error, 'observer.database' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixed observer database confirmation.
		$version = (string) $observer->get_var( 'SELECT VERSION()' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixed engine-family read.
		filecmd_taxonomy_parent_assert( '' !== $version && '' === $observer->last_error, 'observer.version' );
		$mariadb = str_contains( strtolower( $version ), 'mariadb' );
		do {
			if ( $mariadb ) {
				$sql = $observer->prepare( 'SELECT COUNT(*) FROM information_schema.INNODB_LOCK_WAITS w JOIN information_schema.INNODB_TRX t ON t.trx_id = w.requesting_trx_id WHERE t.trx_mysql_thread_id = %d', (int) $connection_id );
			} else {
				$sql = $observer->prepare( 'SELECT COUNT(*) FROM performance_schema.data_lock_waits w JOIN performance_schema.threads t ON t.THREAD_ID = w.REQUESTING_THREAD_ID WHERE t.PROCESSLIST_ID = %d', (int) $connection_id );
			}
			filecmd_taxonomy_parent_assert( is_string( $sql ) && '' !== $sql, 'observer.query_prepare' );
			$count = $observer->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The observer statement is fixed and integer-bound above.
			filecmd_taxonomy_parent_assert( '' === $observer->last_error && ( is_int( $count ) || ( is_string( $count ) && ctype_digit( $count ) ) ), 'observer.query_result' );
			if ( (int) $count > 0 ) {
				return;
			}
			filecmd_taxonomy_parent_pump( 10000 );
			// MariaDB needs over 100 ms without an InnoDB metadata read to refresh its shared snapshot.
			usleep( $mariadb ? 250000 : 10000 );
		} while ( microtime( true ) < $deadline );
		filecmd_taxonomy_parent_assert( false, 'observer.lock_wait_unproven' );
	} finally {
		$observer->close();
	}
}

/**
 * Release and reap a successful child, checking its neutral outcome.
 *
 * @param int    $id Child handle.
 * @param string $expected_result Expected finite result.
 * @return void
 */
function filecmd_taxonomy_parent_finish_child( int $id, string $expected_result ): void {
	filecmd_taxonomy_parent_wait_event( $id, 'done' );
	$deadline = microtime( true ) + 15;
	while ( ( null === $GLOBALS['filecmd_taxonomy_parent_children'][ $id ]['json'] || null === $GLOBALS['filecmd_taxonomy_parent_children'][ $id ]['exit'] ) && microtime( true ) < $deadline ) {
		filecmd_taxonomy_parent_pump();
	}
	$child = &$GLOBALS['filecmd_taxonomy_parent_children'][ $id ];
	filecmd_taxonomy_parent_assert(
		0 === $child['exit'] && array(
			'ok'     => true,
			'result' => $expected_result,
		) === $child['json'] && '' === $child['buffer'],
		'parent.child_result'
	);
	foreach ( $child['pipes'] as $pipe ) {
		if ( is_resource( $pipe ) ) {
			fclose( $pipe );
		}
	}
	proc_close( $child['process'] );
	$child['process'] = null;
	$child['pipes']   = array();
}

/**
 * Release any held child, then terminate/reap only processes this fixture owns.
 *
 * @return void
 */
function filecmd_taxonomy_parent_cleanup_children(): void {
	foreach ( $GLOBALS['filecmd_taxonomy_parent_children'] as &$child ) {
		if ( ! is_resource( $child['process'] ) ) {
			continue;
		}
		if ( in_array( 'held', $child['events'], true ) && ! in_array( 'done', $child['events'], true ) && is_resource( $child['pipes'][0] ?? null ) ) {
			fwrite( $child['pipes'][0], "release\n" );
			fflush( $child['pipes'][0] );
		}
	}
	unset( $child );
	$deadline = microtime( true ) + 2;
	do {
		$running = false;
		try {
			filecmd_taxonomy_parent_pump( 20000 );
		} catch ( Throwable $ignored ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- Teardown deliberately continues after a pipe assertion so every owned process is reaped.
			// Continue reaping owned processes after any failed child assertion.
		}
		foreach ( $GLOBALS['filecmd_taxonomy_parent_children'] as &$child ) {
			if ( ! is_resource( $child['process'] ) ) {
				continue;
			}
			$status = proc_get_status( $child['process'] );
			if ( $status['running'] ) {
				$running = true;
			}
		}
		unset( $child );
	} while ( $running && microtime( true ) < $deadline );
	foreach ( $GLOBALS['filecmd_taxonomy_parent_children'] as &$child ) {
		if ( ! is_resource( $child['process'] ) ) {
			continue;
		}
		$status = proc_get_status( $child['process'] );
		if ( $status['running'] ) {
			proc_terminate( $child['process'] );
			$kill_deadline = microtime( true ) + 0.5;
			do {
				$status = proc_get_status( $child['process'] );
				if ( ! $status['running'] ) {
					break;
				}
				try {
					filecmd_taxonomy_parent_pump( 20000 );
				} catch ( Throwable $ignored ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- Teardown deliberately continues after a pipe assertion so every owned process is reaped.
					// Process teardown takes priority over secondary pipe assertions.
				}
			} while ( microtime( true ) < $kill_deadline );
			if ( $status['running'] ) {
				proc_terminate( $child['process'], 9 );
			}
		}
		foreach ( $child['pipes'] as $pipe ) {
			if ( is_resource( $pipe ) ) {
				fclose( $pipe );
			}
		}
		proc_close( $child['process'] );
		$child['process'] = null;
		$child['pipes']   = array();
	}
	unset( $child );
}

/**
 * Rehearse one opposite-reparent race with an observer-proven wait.
 *
 * @param int  $actor_id Synthetic administrator.
 * @param int  $term_a First root.
 * @param int  $term_b Second root.
 * @param bool $a_wins Whether A->B is held first.
 * @return void
 */
function filecmd_taxonomy_parent_cycle_race( int $actor_id, int $term_a, int $term_b, bool $a_wins ): void {
	$first_target  = $a_wins ? $term_a : $term_b;
	$first_parent  = $a_wins ? $term_b : $term_a;
	$second_target = $a_wins ? $term_b : $term_a;
	$second_parent = $a_wins ? $term_a : $term_b;
	$first         = filecmd_taxonomy_parent_spawn( 'hold-update', $actor_id, $first_target, $first_parent );
	filecmd_taxonomy_parent_wait_event( $first, 'held' );
	$second             = filecmd_taxonomy_parent_spawn( 'wait-update', $actor_id, $second_target, $second_parent );
	$waiting_connection = filecmd_taxonomy_parent_wait_event( $second, 'wait' );
	filecmd_taxonomy_parent_assert( is_string( $waiting_connection ), 'cycle_race.wait_signal' );
	filecmd_taxonomy_parent_wait_for_lock( (string) $waiting_connection );
	$pipe = $GLOBALS['filecmd_taxonomy_parent_children'][ $first ]['pipes'][0] ?? null;
	filecmd_taxonomy_parent_assert( is_resource( $pipe ) && 8 === fwrite( $pipe, "release\n" ), 'cycle_race.release_write' );
	fflush( $pipe );
	filecmd_taxonomy_parent_finish_child( $first, 'success' );
	filecmd_taxonomy_parent_finish_child( $second, 'cycle' );
	$row_a             = filecmd_taxonomy_parent_row( $term_a );
	$row_b             = filecmd_taxonomy_parent_row( $term_b );
	$expected_a_parent = $a_wins ? $term_b : 0;
	$expected_b_parent = $a_wins ? 0 : $term_a;
	filecmd_taxonomy_parent_assert( is_array( $row_a ) && (string) $expected_a_parent === (string) $row_a['parent'] && is_array( $row_b ) && (string) $expected_b_parent === (string) $row_b['parent'], 'cycle_race.persisted_edges' );
	filecmd_taxonomy_parent_assert( ! ( $term_a === (int) $row_b['parent'] && $term_b === (int) $row_a['parent'] ), 'cycle_race.no_cycle' );
}

/**
 * Prove category ancestry writes and opposite concurrent mutation winners.
 *
 * @param array<string,int> $users Synthetic WordPress principals.
 * @return array<string,array<string,mixed>> Bounded native observations.
 */
function filecmd_taxonomy_parent_cases( array $users ): array {
	global $wpdb;
	$database = $wpdb;
	filecmd_taxonomy_parent_assert( 1 === preg_match( '/\Afl_filecmd_[a-f0-9]{8}\z/D', (string) DB_NAME ), 'parent.disposable_database' );
	filecmd_taxonomy_parent_assert( '1' === getenv( 'FL_FILECMD_CATEGORY_PARENT_REHEARSAL' ), 'parent.disposable_flag' );
	filecmd_taxonomy_parent_assert( true === wp_installing() && false === Free_Library_Transaction_State::is_active( $database ), 'parent.installing_idle' );
	$actual_database = $database->get_var( 'SELECT DATABASE()' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixed current database admission probe.
	$connection      = $database->get_var( 'SELECT CONNECTION_ID()' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixed original session identity.
	$autocommit      = $database->get_var( 'SELECT @@SESSION.autocommit' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixed session transaction mode.
	$terms_table     = filecmd_table( 'terms' );
	$relations_table = filecmd_table( 'term_relationships' );
	$engine          = $database->get_var( $database->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $terms_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixed table-engine admission probe.
	filecmd_taxonomy_parent_assert( DB_NAME === $actual_database && is_string( $connection ) && ctype_digit( $connection ) && '1' === (string) $autocommit && 'InnoDB' === $engine && '' === $database->last_error, 'parent.native_environment' );
	filecmd_taxonomy_parent_assert( isset( $users['admin'] ) && is_int( $users['admin'] ) && $users['admin'] > 0, 'parent.synthetic_admin_id' );
	$original_user        = get_current_user_id();
	$original_suppression = $database->suppress_errors;
	$entry_terms          = $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY term_id ASC', $terms_table ), ARRAY_A );
	$entry_relations      = $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY item_id ASC, term_id ASC', $relations_table ), ARRAY_A );
	$entry_option         = $database->get_row( $database->prepare( 'SELECT * FROM %i WHERE option_name = %s', $database->options, 'free_library_public_cache_version' ), ARRAY_A );
	filecmd_taxonomy_parent_assert( is_array( $entry_terms ) && is_array( $entry_relations ) && ( null === $entry_option || is_array( $entry_option ) ) && '' === $database->last_error, 'parent.preimage_read' );
	$cache_specs                                  = array(
		array( 'free_library_public_cache_version', 'options' ),
		array( 'alloptions', 'options' ),
		array( 'notoptions', 'options' ),
		array( 'last_changed', free_library_public_cache_group() ),
	);
	$cache_image                                  = static function () use ( $cache_specs ): array {
		$image = array();
		foreach ( $cache_specs as [ $key, $group ] ) {
			$found   = false;
			$value   = wp_cache_get( $key, $group, false, $found );
			$image[] = array(
				'found' => $found,
				'value' => $value,
			);
		}
		return $image;
	};
	$cache_restore                                = static function ( array $image ) use ( $cache_specs ): void {
		foreach ( $cache_specs as $index => [ $key, $group ] ) {
			if ( $image[ $index ]['found'] ) {
				filecmd_taxonomy_parent_assert( true === wp_cache_set( $key, $image[ $index ]['value'], $group ), 'parent.cache_restore' );
			} else {
				wp_cache_delete( $key, $group );
			}
		}
	};
	$entry_cache                                  = $cache_image();
	$owned_ids                                    = array();
	$GLOBALS['filecmd_taxonomy_parent_owned_ids'] = &$owned_ids;
	$GLOBALS['filecmd_taxonomy_parent_children']  = array();
	$previous_suppression                         = $database->suppress_errors( true );
	$http_calls                                   = 0;
	$mail_calls                                   = (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 );
	$deny_http                                    = static function () use ( &$http_calls ) {
		++$http_calls;
		return new WP_Error( 'fixture_http_forbidden', 'Provider HTTP is unavailable in this fixture.' );
	};
	add_filter( 'pre_http_request', $deny_http, PHP_INT_MAX );
	$cases = array();
	$token = bin2hex( random_bytes( 8 ) );
	try {
		wp_set_current_user( $users['admin'] );
		filecmd_taxonomy_parent_assert( current_user_can( 'manage_options' ), 'parent.admin_capability' );
		require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-taxonomies-controller.php';
		$controller       = new Free_Library_REST_Taxonomies_Controller();
		$assert_unchanged = static function ( array $terms_before, ?array $option_before, array $cache_before, string $name ) use ( $database, $terms_table, $cache_image ): void {
			$terms_after  = $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY term_id ASC', $terms_table ), ARRAY_A );
			$option_after = $database->get_row( $database->prepare( 'SELECT * FROM %i WHERE option_name = %s', $database->options, 'free_library_public_cache_version' ), ARRAY_A );
			filecmd_taxonomy_parent_assert( $terms_before === $terms_after && $option_before === $option_after && $cache_before === $cache_image() && '' === $database->last_error, $name . '.unchanged' );
			filecmd_taxonomy_parent_assert( false === Free_Library_Transaction_State::is_active( $database ), $name . '.idle' );
		};
		$create           = static function ( string $name, int $parent_id ) use ( $controller ) {
			$request = filecmd_taxonomy_parent_request(
				'POST',
				'/free-library/v1/taxonomies/content_category/terms',
				array(
					'taxonomy'    => 'content_category',
					'name'        => $name,
					'description' => 'Native category-parent acceptance row.',
					'parent'      => $parent_id,
				)
			);
			return $controller->create_term( $request );
		};
		$update           = static function ( int $id, string $name, int $parent_id ) use ( $controller ) {
			$request = filecmd_taxonomy_parent_request(
				'PUT',
				'/free-library/v1/taxonomies/content_category/terms/' . $id,
				array(
					'taxonomy'    => 'content_category',
					'id'          => $id,
					'name'        => $name,
					'description' => 'Native category-parent acceptance update.',
					'parent'      => $parent_id,
				)
			);
			return $controller->update_term( $request );
		};
		$record_created   = static function ( $response, int $status, string $name ) use ( &$owned_ids ): int {
			filecmd_taxonomy_parent_assert( $response instanceof WP_REST_Response && $status === $response->get_status(), $name . '.response' );
			$data = $response->get_data();
			filecmd_taxonomy_parent_assert( is_array( $data ) && isset( $data['id'] ), $name . '.identity' );
			$id          = filecmd_taxonomy_parent_canonical_id( $data['id'] );
			$owned_ids[] = $id;
			return $id;
		};
		$root_id          = $record_created( $create( 'Parent root ' . $token, 0 ), 201, 'valid_root_create' );
		$root             = filecmd_taxonomy_parent_row( $root_id );
		filecmd_taxonomy_parent_assert( is_array( $root ) && 'content_category' === $root['taxonomy'] && '0' === (string) $root['parent'], 'valid_root_create.persisted_root' );
		$child_id = $record_created( $create( 'Parent child ' . $token, $root_id ), 201, 'valid_parent_create' );
		$child    = filecmd_taxonomy_parent_row( $child_id );
		filecmd_taxonomy_parent_assert( is_array( $child ) && (string) $root_id === (string) $child['parent'], 'valid_parent_create.persisted_parent' );
		$second_root = filecmd_taxonomy_parent_seed( 'Parent second root ' . $token );
		$updated     = $update( $child_id, 'Parent child moved ' . $token, $second_root );
		$row         = filecmd_taxonomy_parent_row( $child_id );
		filecmd_taxonomy_parent_assert( $updated instanceof WP_REST_Response && 200 === $updated->get_status() && is_array( $row ) && (string) $second_root === (string) $row['parent'], 'valid_parent_update.persisted_parent' );
		$cases['valid_root_parent'] = array( 'passed' => true );

		$missing_parent = filecmd_taxonomy_parent_canonical_id( $database->get_var( $database->prepare( 'SELECT COALESCE(MAX(term_id), 0) + 100 FROM %i', $terms_table ) ) );
		filecmd_taxonomy_parent_assert( null === filecmd_taxonomy_parent_row( $missing_parent ), 'invalid_parent.missing_is_absent' );
		$wrong_taxonomy_parent = filecmd_taxonomy_parent_seed( 'Parent wrong taxonomy ' . $token, 'type' );
		foreach (
			array(
				'missing_direct_parent'        => $missing_parent,
				'wrong_taxonomy_direct_parent' => $wrong_taxonomy_parent,
			) as $case_name => $parent_id
		) {
			$terms_before  = $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY term_id ASC', $terms_table ), ARRAY_A );
			$option_before = $database->get_row( $database->prepare( 'SELECT * FROM %i WHERE option_name = %s', $database->options, 'free_library_public_cache_version' ), ARRAY_A );
			$cache_before  = $cache_image();
			filecmd_taxonomy_parent_expect_error( $create( 'Invalid direct parent ' . $case_name . ' ' . $token, $parent_id ), 'invalid_parent', 400, $case_name . '.error' );
			$assert_unchanged( $terms_before, $option_before, $cache_before, $case_name );
		}
		$cases['invalid_direct_parent'] = array(
			'passed'   => true,
			'variants' => 2,
		);

		$self_before = $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY term_id ASC', $terms_table ), ARRAY_A );
		$self_option = $database->get_row( $database->prepare( 'SELECT * FROM %i WHERE option_name = %s', $database->options, 'free_library_public_cache_version' ), ARRAY_A );
		$self_cache  = $cache_image();
		filecmd_taxonomy_parent_expect_error( $update( $child_id, 'Parent self cycle ' . $token, $child_id ), 'category_parent_cycle', 409, 'self_parent.error' );
		$assert_unchanged( $self_before, $self_option, $self_cache, 'self_parent' );
		$descendant_before = $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY term_id ASC', $terms_table ), ARRAY_A );
		$descendant_option = $database->get_row( $database->prepare( 'SELECT * FROM %i WHERE option_name = %s', $database->options, 'free_library_public_cache_version' ), ARRAY_A );
		$descendant_cache  = $cache_image();
		filecmd_taxonomy_parent_expect_error( $update( $second_root, 'Parent descendant cycle ' . $token, $child_id ), 'category_parent_cycle', 409, 'descendant_parent.error' );
		$assert_unchanged( $descendant_before, $descendant_option, $descendant_cache, 'descendant_parent' );
		$child_after  = filecmd_taxonomy_parent_row( $child_id );
		$second_after = filecmd_taxonomy_parent_row( $second_root );
		filecmd_taxonomy_parent_assert( is_array( $child_after ) && (string) $second_root === (string) $child_after['parent'] && is_array( $second_after ) && 0 === (int) $second_after['parent'], 'descendant_parent.unchanged_rows' );
		$cases['self_and_descendant_cycles'] = array( 'passed' => true );

		$orphan_parent    = filecmd_taxonomy_parent_seed( 'Parent orphan ancestor ' . $token, 'content_category', $missing_parent );
		$orphan_child     = $record_created( $create( 'Parent through orphan ' . $token, $orphan_parent ), 201, 'orphan_ancestor' );
		$orphan_child_row = filecmd_taxonomy_parent_row( $orphan_child );
		filecmd_taxonomy_parent_assert( is_array( $orphan_child_row ) && (string) $orphan_parent === (string) $orphan_child_row['parent'], 'orphan_ancestor.missing_terminates' );
		$orphan_wrong_tax           = filecmd_taxonomy_parent_seed( 'Parent wrong taxonomy ancestor ' . $token, 'content_category', $wrong_taxonomy_parent );
		$wrong_tax_orphan_child     = $record_created( $create( 'Parent through wrong taxonomy ancestor ' . $token, $orphan_wrong_tax ), 201, 'wrong_taxonomy_orphan_ancestor' );
		$wrong_tax_orphan_child_row = filecmd_taxonomy_parent_row( $wrong_tax_orphan_child );
		filecmd_taxonomy_parent_assert( is_array( $wrong_tax_orphan_child_row ) && (string) $orphan_wrong_tax === (string) $wrong_tax_orphan_child_row['parent'], 'wrong_taxonomy_orphan_ancestor.terminates' );
		$cases['orphan_ancestor_roots'] = array(
			'passed'   => true,
			'variants' => 2,
		);

		$cycle_a = filecmd_taxonomy_parent_seed( 'Parent repair cycle A ' . $token );
		$cycle_b = filecmd_taxonomy_parent_seed( 'Parent repair cycle B ' . $token, 'content_category', $cycle_a );
		filecmd_taxonomy_parent_assert( 1 === $database->update( $terms_table, array( 'parent' => $cycle_b ), array( 'term_id' => $cycle_a ) ) && '' === $database->last_error, 'cycle_repair.fixture_cycle_seed' );
		$repair     = $update( $cycle_a, 'Parent repaired root ' . $token, 0 );
		$repaired_a = filecmd_taxonomy_parent_row( $cycle_a );
		$repaired_b = filecmd_taxonomy_parent_row( $cycle_b );
		filecmd_taxonomy_parent_assert( $repair instanceof WP_REST_Response && 200 === $repair->get_status() && is_array( $repaired_a ) && 0 === (int) $repaired_a['parent'] && is_array( $repaired_b ) && $cycle_a === (int) $repaired_b['parent'], 'cycle_repair.root_update' );
		$cases['root_update_repairs_cycle'] = array( 'passed' => true );

		$depth_ids    = array();
		$depth_parent = 0;
		for ( $depth = 1; $depth <= 257; ++$depth ) {
			$depth_parent = filecmd_taxonomy_parent_seed( 'Parent depth ' . $depth . ' ' . $token, 'content_category', $depth_parent );
			$depth_ids[]  = $depth_parent;
		}
		$depth_256_id  = $record_created( $create( 'Parent depth allowed ' . $token, $depth_ids[255] ), 201, 'depth_256_allowed' );
		$depth_256_row = filecmd_taxonomy_parent_row( $depth_256_id );
		filecmd_taxonomy_parent_assert( is_array( $depth_256_row ) && (string) $depth_ids[255] === (string) $depth_256_row['parent'], 'depth_256.persisted_parent' );
		$depth_before = $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY term_id ASC', $terms_table ), ARRAY_A );
		$depth_option = $database->get_row( $database->prepare( 'SELECT * FROM %i WHERE option_name = %s', $database->options, 'free_library_public_cache_version' ), ARRAY_A );
		$depth_cache  = $cache_image();
		filecmd_taxonomy_parent_expect_error( $create( 'Parent depth refused ' . $token, $depth_ids[256] ), 'category_parent_depth', 409, 'depth_257.error' );
		$assert_unchanged( $depth_before, $depth_option, $depth_cache, 'depth_257' );
		$cases['depth_limit'] = array(
			'passed'            => true,
			'allowed_ancestors' => 256,
			'refused_ancestors' => 257,
		);

		$backreference = filecmd_taxonomy_parent_seed( 'Parent postinsert backreference ' . $token );
		$predicted_id  = filecmd_taxonomy_parent_canonical_id( $database->get_var( $database->prepare( 'SELECT AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $terms_table ) ) );
		filecmd_taxonomy_parent_assert( 1 === $database->update( $terms_table, array( 'parent' => $predicted_id ), array( 'term_id' => $backreference ) ) && '' === $database->last_error, 'postinsert_cycle.fixture_orphan_update' );
		$backreference_before = $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY term_id ASC', $terms_table ), ARRAY_A );
		$backreference_option = $database->get_row( $database->prepare( 'SELECT * FROM %i WHERE option_name = %s', $database->options, 'free_library_public_cache_version' ), ARRAY_A );
		$backreference_cache  = $cache_image();
		$insert_id_seen       = null;
		$insert_seen          = false;
		$track_insert_id      = static function ( string $query ) use ( $database, $terms_table, &$insert_seen, &$insert_id_seen ): string {
			if ( $insert_seen && null === $insert_id_seen ) {
				$insert_id_seen = $database->insert_id;
			}
			if ( 1 === preg_match( '/\A\s*INSERT\s+INTO\s+[`]?' . preg_quote( $terms_table, '/' ) . '[`]?\b/i', $query ) ) {
				$insert_seen = true;
			}
			return $query;
		};
		add_filter( 'query', $track_insert_id, PHP_INT_MIN );
		try {
			filecmd_taxonomy_parent_expect_error( $create( 'Parent postinsert cycle ' . $token, $backreference ), 'category_parent_cycle', 409, 'postinsert_cycle.error' );
		} finally {
			remove_filter( 'query', $track_insert_id, PHP_INT_MIN );
		}
		$backreference_row = filecmd_taxonomy_parent_row( $backreference );
		filecmd_taxonomy_parent_assert( $predicted_id === (int) $insert_id_seen && null === filecmd_taxonomy_parent_row( $predicted_id ), 'postinsert_cycle.actual_id_rolled_back' );
		filecmd_taxonomy_parent_assert( is_array( $backreference_row ) && (string) $predicted_id === (string) $backreference_row['parent'], 'postinsert_cycle.original_orphan_preserved' );
		$assert_unchanged( $backreference_before, $backreference_option, $backreference_cache, 'postinsert_cycle' );
		$cases['postinsert_actual_id_cycle'] = array(
			'passed'                       => true,
			'actual_id_matched_prediction' => true,
			'row_rolled_back'              => true,
		);

		$borrow_target = filecmd_taxonomy_parent_seed( 'Parent borrowed target ' . $token );
		filecmd_taxonomy_parent_assert( 0 === $database->query( 'START TRANSACTION' ) && true === Free_Library_Transaction_State::is_active( $database ), 'borrowed.start' );
		$borrowed_open      = true;
		$borrowed_savepoint = 'fl_cat_parent_' . bin2hex( random_bytes( 6 ) );
		filecmd_taxonomy_parent_assert( 0 === $database->query( $database->prepare( 'SAVEPOINT %i', $borrowed_savepoint ) ), 'borrowed.savepoint' );
		$caller_work_name = 'Parent caller work ' . $token;
		$caller_work_id   = filecmd_taxonomy_parent_seed( $caller_work_name );
		$borrowed_before  = $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY term_id ASC', $terms_table ), ARRAY_A );
		$borrowed_option  = $database->get_row( $database->prepare( 'SELECT * FROM %i WHERE option_name = %s', $database->options, 'free_library_public_cache_version' ), ARRAY_A );
		$borrowed_cache   = $cache_image();
		filecmd_taxonomy_parent_expect_error( $update( $borrow_target, 'Parent borrowed refusal ' . $token, 0 ), 'db_error', 500, 'borrowed.refusal' );
		filecmd_taxonomy_parent_assert( true === Free_Library_Transaction_State::is_active( $database ) && is_array( filecmd_taxonomy_parent_row( $caller_work_id ) ) && $borrowed_before === $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY term_id ASC', $terms_table ), ARRAY_A ) && $borrowed_option === $database->get_row( $database->prepare( 'SELECT * FROM %i WHERE option_name = %s', $database->options, 'free_library_public_cache_version' ), ARRAY_A ) && $borrowed_cache === $cache_image() && '' === $database->last_error, 'borrowed.caller_work_preserved' );
		filecmd_taxonomy_parent_assert( 0 === $database->query( $database->prepare( 'RELEASE SAVEPOINT %i', $borrowed_savepoint ) ) && 0 === $database->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ) && false === Free_Library_Transaction_State::is_active( $database ), 'borrowed.fixture_rollback' );
		$borrowed_open = false;
		filecmd_taxonomy_parent_assert( null === filecmd_taxonomy_parent_row( $caller_work_id ), 'borrowed.caller_work_fixture_rolled_back' );
		$cases['borrowed_refusal'] = array(
			'passed'                     => true,
			'caller_savepoint_preserved' => true,
			'caller_work_preserved'      => true,
		);

		$prefix_name    = 'Parent bulk prefix ' . $token;
		$failed_name    = 'Parent bulk failed child ' . $token;
		$bulk_fault_sql = $database->prepare( 'SELECT %i FROM %i', 'fl_category_parent_bulk_missing_probe', $terms_table );
		$bulk_inserts   = 0;
		$bulk_injected  = 0;
		$bulk_filter    = static function ( string $query ) use ( $terms_table, $bulk_fault_sql, &$bulk_inserts, &$bulk_injected ): string {
			if ( 1 === preg_match( '/\A\s*INSERT\s+INTO\s+[`]?' . preg_quote( $terms_table, '/' ) . '[`]?\b/i', $query ) ) {
				++$bulk_inserts;
			}
			if ( 2 === $bulk_inserts && 0 === $bulk_injected && 1 === preg_match( '/\ASELECT\s+term_id,\s*taxonomy,\s*name,\s*slug,\s*parent\s+FROM\s+' . preg_quote( $terms_table, '/' ) . '\s+WHERE\s+term_id\s*=\s*/i', str_replace( '`', '', preg_replace( '/\s+/', ' ', trim( $query ) ) ) ) ) {
				++$bulk_injected;
				return $bulk_fault_sql;
			}
			return $query;
		};
		$bulk_request   = filecmd_taxonomy_parent_request(
			'POST',
			'/free-library/v1/taxonomies/content_category/bulk-add',
			array(
				'taxonomy' => 'content_category',
				'terms'    => array(
					array(
						'name'  => $prefix_name,
						'level' => 0,
					),
					array(
						'name'  => $failed_name,
						'level' => 1,
					),
				),
			)
		);
		add_filter( 'query', $bulk_filter, PHP_INT_MIN );
		try {
			$bulk_response = $controller->bulk_add_terms( $bulk_request );
		} finally {
			remove_filter( 'query', $bulk_filter, PHP_INT_MIN );
		}
		filecmd_taxonomy_parent_expect_error( $bulk_response, 'db_error', 500, 'bulk_prefix.failure' );
		$prefix_rows = $database->get_results( $database->prepare( 'SELECT * FROM %i WHERE taxonomy = %s AND slug = %s', $terms_table, 'content_category', sanitize_title( $prefix_name ) ), ARRAY_A );
		$failed_rows = $database->get_results( $database->prepare( 'SELECT * FROM %i WHERE taxonomy = %s AND slug = %s', $terms_table, 'content_category', sanitize_title( $failed_name ) ), ARRAY_A );
		filecmd_taxonomy_parent_assert( 2 === $bulk_inserts && 1 === $bulk_injected && is_array( $prefix_rows ) && 1 === count( $prefix_rows ) && '0' === (string) $prefix_rows[0]['parent'] && is_array( $failed_rows ) && array() === $failed_rows && '' === $database->last_error, 'bulk_prefix.persisted_prefix_only' );
		$owned_ids[]                    = filecmd_taxonomy_parent_canonical_id( $prefix_rows[0]['term_id'] );
		$cases['bulk_committed_prefix'] = array(
			'passed'                 => true,
			'committed_prefix_rows'  => 1,
			'failed_row_rolled_back' => true,
		);

		$race_a1 = filecmd_taxonomy_parent_seed( 'Parent cycle race A1 ' . $token );
		$race_b1 = filecmd_taxonomy_parent_seed( 'Parent cycle race B1 ' . $token );
		filecmd_taxonomy_parent_cycle_race( $users['admin'], $race_a1, $race_b1, true );
		$cases['opposite_reparent_race_a_wins'] = array(
			'passed'             => true,
			'lock_wait_observed' => true,
		);
		$race_a2                                = filecmd_taxonomy_parent_seed( 'Parent cycle race A2 ' . $token );
		$race_b2                                = filecmd_taxonomy_parent_seed( 'Parent cycle race B2 ' . $token );
		filecmd_taxonomy_parent_cycle_race( $users['admin'], $race_a2, $race_b2, false );
		$cases['opposite_reparent_race_b_wins'] = array(
			'passed'             => true,
			'lock_wait_observed' => true,
		);

		$delete_parent_wait = filecmd_taxonomy_parent_seed( 'Parent delete waits parent owner ' . $token );
		$orphaned_child     = filecmd_taxonomy_parent_seed( 'Parent deletion leaves child orphan ' . $token, 'content_category', $delete_parent_wait );
		$hold_update        = filecmd_taxonomy_parent_spawn( 'hold-update', $users['admin'], $orphaned_child, $delete_parent_wait );
		filecmd_taxonomy_parent_wait_event( $hold_update, 'held' );
		$wait_delete               = filecmd_taxonomy_parent_spawn( 'wait-delete', $users['admin'], $delete_parent_wait, 0 );
		$delete_waiting_connection = filecmd_taxonomy_parent_wait_event( $wait_delete, 'wait' );
		filecmd_taxonomy_parent_assert( is_string( $delete_waiting_connection ), 'parent_delete_wait.wait_signal' );
		filecmd_taxonomy_parent_wait_for_lock( (string) $delete_waiting_connection );
		$hold_pipe = $GLOBALS['filecmd_taxonomy_parent_children'][ $hold_update ]['pipes'][0] ?? null;
		filecmd_taxonomy_parent_assert( is_resource( $hold_pipe ) && 8 === fwrite( $hold_pipe, "release\n" ), 'parent_delete_wait.release_write' );
		fflush( $hold_pipe );
		filecmd_taxonomy_parent_finish_child( $hold_update, 'success' );
		filecmd_taxonomy_parent_finish_child( $wait_delete, 'success' );
		$orphaned_child_row = filecmd_taxonomy_parent_row( $orphaned_child );
		filecmd_taxonomy_parent_assert( null === filecmd_taxonomy_parent_row( $delete_parent_wait ) && is_array( $orphaned_child_row ) && (string) $delete_parent_wait === (string) $orphaned_child_row['parent'], 'parent_delete_wait.deletion_and_orphan' );
		$cases['parent_owner_first_delete_waits'] = array(
			'passed'                   => true,
			'lock_wait_observed'       => true,
			'existing_orphan_behavior' => true,
		);

		$disappearing_target = filecmd_taxonomy_parent_seed( 'Parent update target disappears ' . $token );
		$hold_delete_target  = filecmd_taxonomy_parent_spawn( 'hold-delete', $users['admin'], $disappearing_target, 0 );
		filecmd_taxonomy_parent_wait_event( $hold_delete_target, 'held' );
		$wait_disappearing_update = filecmd_taxonomy_parent_spawn( 'wait-update', $users['admin'], $disappearing_target, 0 );
		$disappearing_connection  = filecmd_taxonomy_parent_wait_event( $wait_disappearing_update, 'wait' );
		filecmd_taxonomy_parent_assert( is_string( $disappearing_connection ), 'update_disappears.wait_signal' );
		filecmd_taxonomy_parent_wait_for_lock( (string) $disappearing_connection );
		$disappearing_pipe = $GLOBALS['filecmd_taxonomy_parent_children'][ $hold_delete_target ]['pipes'][0] ?? null;
		filecmd_taxonomy_parent_assert( is_resource( $disappearing_pipe ) && 8 === fwrite( $disappearing_pipe, "release\n" ), 'update_disappears.release_write' );
		fflush( $disappearing_pipe );
		filecmd_taxonomy_parent_finish_child( $hold_delete_target, 'success' );
		filecmd_taxonomy_parent_finish_child( $wait_disappearing_update, 'term_not_found' );
		filecmd_taxonomy_parent_assert( null === filecmd_taxonomy_parent_row( $disappearing_target ), 'update_disappears.deleted_target' );
		$cases['update_target_disappears_under_lock'] = array(
			'passed'             => true,
			'lock_wait_observed' => true,
			'error_code'         => 'term_not_found',
			'status'             => 404,
		);

		$delete_parent_first = filecmd_taxonomy_parent_seed( 'Parent deletion committed first ' . $token );
		$update_target       = filecmd_taxonomy_parent_seed( 'Parent update after deletion ' . $token );
		$hold_delete         = filecmd_taxonomy_parent_spawn( 'hold-delete', $users['admin'], $delete_parent_first, 0 );
		filecmd_taxonomy_parent_wait_event( $hold_delete, 'held' );
		$wait_update               = filecmd_taxonomy_parent_spawn( 'wait-update', $users['admin'], $update_target, $delete_parent_first );
		$update_waiting_connection = filecmd_taxonomy_parent_wait_event( $wait_update, 'wait' );
		filecmd_taxonomy_parent_assert( is_string( $update_waiting_connection ), 'delete_first_update.wait_signal' );
		filecmd_taxonomy_parent_wait_for_lock( (string) $update_waiting_connection );
		$delete_pipe = $GLOBALS['filecmd_taxonomy_parent_children'][ $hold_delete ]['pipes'][0] ?? null;
		filecmd_taxonomy_parent_assert( is_resource( $delete_pipe ) && 8 === fwrite( $delete_pipe, "release\n" ), 'delete_first_update.release_write' );
		fflush( $delete_pipe );
		filecmd_taxonomy_parent_finish_child( $hold_delete, 'success' );
		filecmd_taxonomy_parent_finish_child( $wait_update, 'invalid_parent' );
		$update_target_row = filecmd_taxonomy_parent_row( $update_target );
		filecmd_taxonomy_parent_assert( null === filecmd_taxonomy_parent_row( $delete_parent_first ) && is_array( $update_target_row ) && 0 === (int) $update_target_row['parent'], 'delete_first_update.invalid_parent_not_persisted' );
		$cases['deletion_first_update_refuses'] = array(
			'passed'             => true,
			'lock_wait_observed' => true,
			'error_code'         => 'invalid_parent',
			'status'             => 400,
		);
		filecmd_taxonomy_parent_assert( 0 === $http_calls && (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 ) === $mail_calls, 'parent.no_external_effects' );
	} finally {
		remove_filter( 'pre_http_request', $deny_http, PHP_INT_MAX );
		filecmd_taxonomy_parent_cleanup_children();
		filecmd_bind_author_database( $database );
		try {
			if ( isset( $borrowed_open ) && $borrowed_open && Free_Library_Transaction_State::is_active( $database ) ) {
				filecmd_taxonomy_parent_assert( 0 === $database->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ), 'parent.borrowed_cleanup' );
			}
			foreach ( array_unique( $owned_ids ) as $id ) {
				$database->last_error = '';
				$deleted              = $database->delete( $terms_table, array( 'term_id' => $id ), array( '%d' ) );
				filecmd_taxonomy_parent_assert( in_array( $deleted, array( 0, 1 ), true ) && '' === $database->last_error && null === filecmd_taxonomy_parent_row( $id ), 'parent.owned_row_cleanup' );
			}
			$remaining_terms     = $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY term_id ASC', $terms_table ), ARRAY_A );
			$remaining_relations = $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY item_id ASC, term_id ASC', $relations_table ), ARRAY_A );
			filecmd_taxonomy_parent_assert( $entry_terms === $remaining_terms && $entry_relations === $remaining_relations && '' === $database->last_error, 'parent.full_table_preimages_restored' );
			if ( null === $entry_option ) {
				$deleted_option = $database->delete( $database->options, array( 'option_name' => 'free_library_public_cache_version' ), array( '%s' ) );
				filecmd_taxonomy_parent_assert( false !== $deleted_option, 'parent.option_absent_restore' );
			} else {
				filecmd_taxonomy_parent_assert( false !== $database->update( $database->options, $entry_option, array( 'option_id' => $entry_option['option_id'] ) ), 'parent.option_restore' );
			}
			$restored_option = $database->get_row( $database->prepare( 'SELECT * FROM %i WHERE option_name = %s', $database->options, 'free_library_public_cache_version' ), ARRAY_A );
			filecmd_taxonomy_parent_assert( $entry_option === $restored_option && '' === $database->last_error, 'parent.option_preimage_restored' );
		} finally {
			$cache_restore( $entry_cache );
			$database->suppress_errors( $original_suppression );
			wp_set_current_user( $original_user );
			unset( $GLOBALS['filecmd_taxonomy_parent_owned_ids'] );
		}
	}
	filecmd_taxonomy_parent_assert( ( $GLOBALS['wpdb'] ?? null ) === $database && $connection === $database->get_var( 'SELECT CONNECTION_ID()' ) && false === Free_Library_Transaction_State::is_active( $database ) && $database->suppress_errors === $original_suppression && get_current_user_id() === $original_user && $entry_cache === $cache_image(), 'parent.original_context_restored' );
	return $cases;
}

// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- CLI process path is compared canonically before bootstrap; it is not a web input or rendered value.
if ( 'cli' === PHP_SAPI && isset( $argv[1], $_SERVER['SCRIPT_FILENAME'] ) && 'child' === $argv[1] && realpath( $_SERVER['SCRIPT_FILENAME'] ) === __FILE__ ) {
	exit( filecmd_taxonomy_parent_child_main( $argv ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- This int return is the CLI exit status, not output.
}
