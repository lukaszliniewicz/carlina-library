<?php
/**
 * Fixed disposable WordPress/MySQL bookmark mutation experiment.
 *
 * Parent invocation: php this-file.php
 * Child invocation: php this-file.php child set|erase|privacy_erase USER ITEM pause|run
 * Never run against a retained or live installation.
 *
 * @package FreeLibrary
 */

// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.WP.AlternativeFunctions.file_system_operations_fread, WordPress.WP.AlternativeFunctions.file_system_operations_fclose, WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery, WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Owned synthetic native fixtures must inspect exact persisted bytes without caches.

declare( strict_types=1 );

ini_set( 'display_errors', '0' ); // phpcs:ignore WordPress.PHP.IniSet.display_errors_Disallowed -- CLI safety must apply before WordPress bootstrap or failure.
ini_set( 'log_errors', '0' ); // phpcs:ignore WordPress.PHP.IniSet.log_errors_Disallowed -- Never send native diagnostic or configuration values to container stderr.
// Discard buffered core output even if bootstrap terminates through wp_die().
ob_start( static fn(): string => '' );

/**
 * Fail without emitting diagnostic or configuration values.
 *
 * @param bool $condition Required invariant.
 * @return void
 * @throws RuntimeException When a fixed assertion fails.
 */
function bookmark_native_assert( bool $condition ): void {
	if ( ! $condition ) {
		throw new RuntimeException( 'Bookmark native assertion failed.' );
	}
}

/**
 * Suppress installation and synthetic-user email delivery.
 *
 * @return bool
 */
function wp_mail(): bool {
	return true;
}

/**
 * Admit only the explicitly enabled isolated native environment.
 *
 * @return void
 */
function bookmark_native_preflight(): void {
	bookmark_native_assert( '1' === getenv( 'FL_BOOKMARK_NATIVE_REHEARSAL' ) && 'db:3306' === getenv( 'WORDPRESS_DB_HOST' ) && 1 === preg_match( '/^fl_bookmark_native_[a-f0-9]+$/D', (string) getenv( 'WORDPRESS_DB_NAME' ) ) );
	define( 'WP_DEBUG_DISPLAY', false );
	define( 'WP_DEBUG_LOG', false );
	define( 'WP_INSTALLING', true );
	define( 'DISABLE_WP_CRON', true );
	define( 'WP_HTTP_BLOCK_EXTERNAL', true );
	define( 'WP_HOME', 'http://bookmark-fixture.invalid' );
	define( 'WP_SITEURL', 'http://bookmark-fixture.invalid' );
	define( 'WP_USE_THEMES', false );
}

/**
 * Finish actual core installation and finite plugin bootstrap after global wp-load.
 *
 * @param bool $child Child processes must never install core.
 * @return void
 */
function bookmark_native_bootstrap( bool $child ): void {
	global $wpdb, $wp_version;
	$wpdb->suppress_errors( true );
	bookmark_native_assert( '7.1.3' === $wp_version && PHP_VERSION_ID >= 80200 && PHP_VERSION_ID < 80300 && function_exists( 'proc_open' ) );
	if ( ! is_blog_installed() ) {
		bookmark_native_assert( ! $child );
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$result = wp_install( 'Bookmark fixture', 'bookmark_fixture_admin', 'fixture-admin@bookmark-fixture.invalid', false, '', wp_generate_password( 32, true, true ) );
		bookmark_native_assert( is_array( $result ) && ! empty( $result['user_id'] ) );
	}
	bookmark_native_assert( is_blog_installed() );
	foreach ( array( 'core/class-free-library-transaction-state.php', 'core/class-free-library-bookmark-service.php', 'core/class-free-library-privacy-service.php', 'free-library-helpers.php', 'class-free-library-rest-api.php', 'rest-api/class-free-library-rest-users-controller.php' ) as $relative ) {
		require_once '/fixtures/free-library/includes/' . $relative;
	}
	Free_Library_REST_API::instance();
	rest_get_server();
	bookmark_native_assert( false === Free_Library_Transaction_State::is_active( $wpdb ) );
}

/**
 * Create one synthetic principal with no external notification.
 *
 * @param string $suffix Fixed scenario suffix.
 * @return int
 */
function bookmark_native_user( string $suffix ): int {
	$identity = $suffix . '_' . bin2hex( random_bytes( 4 ) );
	$user     = wp_insert_user(
		array(
			'user_login' => 'bookmark_fixture_' . $identity,
			'user_email' => 'fixture-' . $identity . '@bookmark-fixture.invalid',
			'user_pass'  => wp_generate_password( 32, true, true ),
			'role'       => 'subscriber',
		)
	);
	bookmark_native_assert( is_int( $user ) && $user > 0 );
	return $user;
}

/**
 * Read exact native bookmark rows with checked diagnostics.
 *
 * @param int $user_id Owned synthetic principal.
 * @return array
 */
function bookmark_native_rows( int $user_id ): array {
	global $wpdb;
	$wpdb->last_error = '';
	$rows             = $wpdb->get_results( $wpdb->prepare( 'SELECT umeta_id, meta_value FROM %i WHERE user_id = %d AND meta_key = %s ORDER BY umeta_id', $wpdb->usermeta, $user_id, '_free_library_bookmarks' ), ARRAY_A );
	bookmark_native_assert( '' === $wpdb->last_error && is_array( $rows ) );
	return $rows;
}

/**
 * Seed exact raw bytes only for a synthetic scenario principal.
 *
 * @param int    $user_id Owned principal.
 * @param string $raw Serialized preimage.
 * @param bool   $append Preserve the existing row to test duplication.
 * @return void
 */
function bookmark_native_raw( int $user_id, string $raw, bool $append = false ): void {
	global $wpdb;
	if ( ! $append ) {
		$wpdb->last_error = '';
		$result           = $wpdb->delete(
			$wpdb->usermeta,
			array(
				'user_id'  => $user_id,
				'meta_key' => '_free_library_bookmarks',
			),
			array( '%d', '%s' )
		);
		bookmark_native_assert( is_int( $result ) && '' === $wpdb->last_error );
	}
	$wpdb->last_error = '';
	$result           = $wpdb->insert(
		$wpdb->usermeta,
		array(
			'user_id'    => $user_id,
			'meta_key'   => '_free_library_bookmarks',
			'meta_value' => $raw,
		),
		array( '%d', '%s', '%s' )
	);
	bookmark_native_assert( 1 === $result && '' === $wpdb->last_error );
	wp_cache_delete( $user_id, 'user_meta' );
}

/**
 * Execute only a fixture-owned native transaction control or users-row lock.
 *
 * @param string $sql Fixed checked statement.
 * @return void
 */
function bookmark_native_query( string $sql ): void {
	global $wpdb;
	$wpdb->last_error = '';
	$result           = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Callers supply fixed controls or wpdb-prepared owned row locks.
	bookmark_native_assert( is_int( $result ) && $result >= 0 && '' === $wpdb->last_error );
}

/**
 * Check the finite neutral mutation failure without exposing its payload.
 *
 * @param mixed $result Result.
 * @return void
 */
function bookmark_native_error( mixed $result ): void {
	bookmark_native_assert( is_wp_error( $result ) );
	bookmark_native_assert( 'bookmark_storage_unavailable' === $result->get_error_code() && 500 === ( $result->get_error_data()['status'] ?? null ) );
}

/**
 * Dispatch through actual WordPress route validation and permissions.
 *
 * @param string     $method Method.
 * @param string     $route Fixed route.
 * @param array|null $payload JSON body.
 * @return WP_REST_Response
 */
function bookmark_native_rest( string $method, string $route, ?array $payload = null ): WP_REST_Response {
	$request = new WP_REST_Request( $method, $route );
	if ( null !== $payload ) {
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $payload ) );
	}
	return rest_get_server()->dispatch( $request );
}

/**
 * Write only the fixed child protocol to stdout, bypassing buffered core output.
 *
 * @param string $signal Fixed protocol signal.
 * @return void
 */
function bookmark_native_signal( string $signal ): void {
	fwrite( STDOUT, $signal . "\n" );
	fflush( STDOUT );
}

/**
 * Wait for the parent's one finite release command.
 *
 * @return void
 */
function bookmark_native_continue(): void {
	$deadline = microtime( true ) + 10;
	stream_set_blocking( STDIN, false );
	$buffer = '';
	while ( microtime( true ) < $deadline ) {
		$read   = array( STDIN );
		$write  = null;
		$except = null;
		$ready  = stream_select( $read, $write, $except, 0, 100000 );
		bookmark_native_assert( false !== $ready );
		if ( $ready > 0 ) {
			$chunk = fread( STDIN, 64 );
			bookmark_native_assert( false !== $chunk && ! ( '' === $chunk && feof( STDIN ) ) );
			$buffer .= $chunk;
			bookmark_native_assert( strlen( $buffer ) <= 32 );
			if ( str_contains( $buffer, "\n" ) ) {
				bookmark_native_assert( "continue\n" === $buffer );
				return;
			}
		}
	}
	bookmark_native_assert( false );
}

/**
 * Run one finite native setter or eraser child on the inherited disposable DB.
 *
 * @param string $action Set, erase, or privacy_erase.
 * @param int    $user_id Synthetic principal.
 * @param int    $item_id Synthetic item or zero for erase.
 * @param bool   $pause Pause after acquiring the user fence.
 * @return void
 */
function bookmark_native_child( string $action, int $user_id, int $item_id, bool $pause ): void {
	global $wpdb;
	$fence   = $wpdb->prepare( 'SELECT ID FROM %i WHERE ID = %d LIMIT 2 FOR UPDATE', $wpdb->users, $user_id );
	$locking = false;
	$entered = false;
	$query   = static function ( string $sql ) use ( $fence, &$locking, &$entered, $pause, $wpdb ): string {
		if ( $sql === $fence ) {
			bookmark_native_assert( ! $locking );
			$locking = true;
			bookmark_native_signal( 'locking' );
		}
		if ( $pause && $locking && str_contains( $sql, $wpdb->usermeta ) && str_contains( $sql, '_free_library_bookmarks' ) && 1 === preg_match( '/^(?:INSERT INTO|UPDATE|DELETE FROM) /D', $sql ) ) {
			bookmark_native_assert( ! $entered );
			$entered = true;
			bookmark_native_signal( 'entered' );
			bookmark_native_continue();
		}
		return $sql;
	};
	add_filter( 'query', $query );
	try {
		if ( 'privacy_erase' === $action ) {
			$user = get_userdata( $user_id );
			bookmark_native_assert( $user instanceof WP_User );
			$erased = Free_Library_Privacy_Service::erase_profile( $user->user_email );
			$result = is_array( $erased ) && true === ( $erased['items_removed'] ?? null ) && false === ( $erased['items_retained'] ?? null ) && true === ( $erased['done'] ?? null );
		} else {
			$result = 'erase' === $action ? Free_Library_Bookmark_Service::erase( $user_id ) : Free_Library_Bookmark_Service::set_state( $user_id, $item_id, true );
		}
		bookmark_native_assert( true === $result && $locking && ( ! $pause || $entered ) && false === Free_Library_Transaction_State::is_active( $wpdb ) );
	} finally {
		remove_filter( 'query', $query );
	}
	bookmark_native_signal( 'done' );
	bookmark_native_signal( '{"ok":true}' );
}

/**
 * Exercise actual core replay after interrupting only this fixture's connection.
 *
 * A second first-party setter commits after the original locks are released.
 * The original already-planned query must not replace that committed state.
 *
 * @param string $phase One finite write or transaction-control interruption.
 * @return void
 */
function bookmark_native_session_replay( string $phase ): void {
	global $wpdb;
	bookmark_native_assert( in_array( $phase, array( 'insert', 'update', 'erase', 'start', 'commit', 'rollback' ), true ) );
	$user_id = bookmark_native_user( 'replay_' . $phase );
	if ( 'insert' !== $phase ) {
		bookmark_native_raw( $user_id, serialize( array( 101 ) ) );
	}
	$original   = $wpdb;
	$connection = $original->get_var( 'SELECT CONNECTION_ID()' );
	bookmark_native_assert( is_string( $connection ) && ctype_digit( $connection ) && (int) $connection > 0 );
	$contender = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
	$contender->set_prefix( $original->prefix );
	$contender->suppress_errors( true );
	bookmark_native_assert( false === Free_Library_Transaction_State::is_active( $contender ) );
	$fired   = false;
	$faulted = false;
	$filter  = static function ( string $sql ) use ( &$filter, &$fired, &$faulted, $phase, $user_id, $original, $contender, $connection ): string {
		$bookmark_write = str_contains( $sql, $original->usermeta ) && str_contains( $sql, '_free_library_bookmarks' );
		if ( 'rollback' === $phase && ! $faulted && $bookmark_write && str_starts_with( $sql, 'UPDATE ' ) ) {
			$faulted = true;
			// A fixed syntax fault changes no schema and forces the owning abort path.
			return 'FREE_LIBRARY_SYNTHETIC_BOOKMARK_FAILURE';
		}
		$selected = match ( $phase ) {
			'insert' => $bookmark_write && str_starts_with( $sql, 'INSERT INTO ' ),
			'update' => $bookmark_write && str_starts_with( $sql, 'UPDATE ' ),
			'erase' => $bookmark_write && str_starts_with( $sql, 'DELETE FROM ' ),
			'start' => 'START TRANSACTION' === $sql,
			'commit' => 'COMMIT AND NO CHAIN NO RELEASE' === $sql,
			'rollback' => 'ROLLBACK AND NO CHAIN NO RELEASE' === $sql,
		};
		if ( ! $selected || $fired ) {
			return $sql;
		}
		$fired = true;
		remove_filter( 'query', $filter );
		bookmark_native_assert( $GLOBALS['wpdb'] === $original );
		$contender->last_error = '';
		$interrupted           = $contender->query( $contender->prepare( 'KILL CONNECTION %d', (int) $connection ) );
		bookmark_native_assert( is_int( $interrupted ) && '' === $contender->last_error );
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Only these two owned disposable connections participate in the fixed protocol.
		$GLOBALS['wpdb'] = $contender;
		try {
			bookmark_native_assert( true === Free_Library_Bookmark_Service::set_state( $user_id, 103, true ) );
			$expected = 'insert' === $phase ? array( 103 ) : array( 101, 103 );
			bookmark_native_assert( Free_Library_Bookmark_Service::read_ids( $user_id ) === $expected && false === Free_Library_Transaction_State::is_active( $contender ) );
		} finally {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the original owned fixture connection even when the contender fails.
			$GLOBALS['wpdb'] = $original;
		}
		return $sql;
	};
	add_filter( 'query', $filter );
	try {
		$result = 'erase' === $phase ? Free_Library_Bookmark_Service::erase( $user_id ) : Free_Library_Bookmark_Service::set_state( $user_id, 102, true );
		bookmark_native_error( $result );
		bookmark_native_assert( 'unverified' === ( $result->get_error_data()['transaction_outcome'] ?? null ) );
		$expected = 'insert' === $phase ? array( 103 ) : array( 101, 103 );
		bookmark_native_assert( $fired && ( 'rollback' !== $phase || $faulted ) && $connection !== $original->get_var( 'SELECT CONNECTION_ID()' ) );
		bookmark_native_assert( Free_Library_Bookmark_Service::read_ids( $user_id ) === $expected && 1 === count( bookmark_native_rows( $user_id ) ) && false === Free_Library_Transaction_State::is_active( $original ) );
		// The next explicit request may establish a fresh session and retain B's ID.
		$expected[] = 107;
		bookmark_native_assert( true === Free_Library_Bookmark_Service::set_state( $user_id, 107, true ) && Free_Library_Bookmark_Service::read_ids( $user_id ) === $expected );
	} finally {
		remove_filter( 'query', $filter );
		$contender->close();
	}
}

/**
 * Start only this fixed fixture's PHP child with finite scalar arguments.
 *
 * @param string $action Set, erase, or privacy_erase.
 * @param int    $user_id Synthetic principal.
 * @param int    $item_id Synthetic item.
 * @param bool   $pause Pause after the lock.
 * @return int Owned child handle.
 */
function bookmark_native_spawn( string $action, int $user_id, int $item_id, bool $pause ): int {
	global $bookmark_native_children;
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- Fixed PHP fixture child; no shell, inherited disposable DB environment.
	$process = proc_open(
		array( PHP_BINARY, __FILE__, 'child', $action, (string) $user_id, (string) $item_id, $pause ? 'pause' : 'run' ),
		array(
			0 => array( 'pipe', 'r' ),
			1 => array( 'pipe', 'w' ),
			2 => array( 'pipe', 'w' ),
		),
		$pipes
	);
	bookmark_native_assert( is_resource( $process ) );
	foreach ( $pipes as $pipe ) {
		stream_set_blocking( $pipe, false );
	}
	$bookmark_native_children[] = array(
		'process' => $process,
		'pipes'   => $pipes,
		'buffer'  => '',
		'locking' => false,
		'entered' => false,
		'done'    => false,
		'result'  => null,
		'exit'    => null,
	);
	return array_key_last( $bookmark_native_children );
}

/**
 * Pump nonblocking child pipes; never disclose or retain raw stderr.
 *
 * @param int $microseconds Maximum select wait, bounded to 100ms.
 * @return void
 */
function bookmark_native_pump( int $microseconds = 50000 ): void {
	global $bookmark_native_children;
	$read = array();
	foreach ( $bookmark_native_children as $child ) {
		if ( ! is_resource( $child['process'] ) ) {
			continue;
		}
		foreach ( array( 1, 2 ) as $index ) {
			if ( is_resource( $child['pipes'][ $index ] ) && ! feof( $child['pipes'][ $index ] ) ) {
				$read[] = $child['pipes'][ $index ];
			}
		}
	}
	if ( array() !== $read ) {
		$write  = null;
		$except = null;
		bookmark_native_assert( false !== stream_select( $read, $write, $except, 0, $microseconds ) );
	}
	foreach ( $bookmark_native_children as &$child ) {
		if ( ! is_resource( $child['process'] ) ) {
			continue;
		}
		foreach ( array( 1, 2 ) as $index ) {
			$pipe = $child['pipes'][ $index ];
			if ( ! is_resource( $pipe ) || ! in_array( $pipe, $read, true ) ) {
				continue;
			}
			$chunk = fread( $pipe, 4096 );
			bookmark_native_assert( false !== $chunk );
			if ( 2 === $index ) {
				continue;
			}
			$child['buffer'] .= $chunk;
			bookmark_native_assert( strlen( $child['buffer'] ) <= 1024 );
			while ( false !== strpos( $child['buffer'], "\n" ) ) {
				$position        = strpos( $child['buffer'], "\n" );
				$line            = substr( $child['buffer'], 0, $position );
				$child['buffer'] = substr( $child['buffer'], $position + 1 );
				if ( in_array( $line, array( 'locking', 'entered', 'done' ), true ) ) {
					bookmark_native_assert( ! $child[ $line ] && ( 'locking' === $line || $child['locking'] ) && ( 'done' === $line || ! $child['done'] ) );
					$child[ $line ] = true;
				} else {
					bookmark_native_assert( $child['done'] && null === $child['result'] );
					$child['result'] = json_decode( $line, true );
					bookmark_native_assert( array( 'ok' => true ) === $child['result'] );
				}
			}
		}
		if ( is_resource( $child['process'] ) && null === $child['exit'] ) {
			$status = proc_get_status( $child['process'] );
			if ( ! $status['running'] ) {
				$child['exit'] = $status['exitcode'];
			}
		}
	}
	unset( $child );
}

/**
 * Wait for one synchronized protocol signal with a finite deadline.
 *
 * @param int    $id Owned child handle.
 * @param string $signal Fixed expected field.
 * @return void
 */
function bookmark_native_wait( int $id, string $signal ): void {
	global $bookmark_native_children;
	$deadline = microtime( true ) + 10;
	while ( microtime( true ) < $deadline ) {
		bookmark_native_pump();
		$child = $bookmark_native_children[ $id ];
		if ( $child[ $signal ] ) {
			return;
		}
		bookmark_native_assert( null === $child['exit'] );
	}
	bookmark_native_assert( false );
}

/**
 * Observe a brief blocked interval only after locking synchronization.
 *
 * @param int[] $ids Children that must remain blocked.
 * @return void
 */
function bookmark_native_blocked( array $ids ): void {
	global $bookmark_native_children;
	$deadline = microtime( true ) + 0.08;
	do {
		bookmark_native_pump( 10000 );
		foreach ( $ids as $id ) {
			$child = $bookmark_native_children[ $id ];
			bookmark_native_assert( $child['locking'] && ! $child['entered'] && ! $child['done'] && null === $child['exit'] );
		}
	} while ( microtime( true ) < $deadline );
}

/**
 * Release an owned paused child through its finite stdin protocol.
 *
 * @param int $id Owned child handle.
 * @return void
 */
function bookmark_native_release( int $id ): void {
	global $bookmark_native_children;
	bookmark_native_assert( 9 === fwrite( $bookmark_native_children[ $id ]['pipes'][0], "continue\n" ) );
	fflush( $bookmark_native_children[ $id ]['pipes'][0] );
}

/**
 * Verify success JSON and reap the owned child after its native completion.
 *
 * @param int $id Owned child handle.
 * @return void
 */
function bookmark_native_finish( int $id ): void {
	global $bookmark_native_children;
	bookmark_native_wait( $id, 'result' );
	$deadline = microtime( true ) + 10;
	while ( null === $bookmark_native_children[ $id ]['exit'] && microtime( true ) < $deadline ) {
		bookmark_native_pump();
	}
	$child = &$bookmark_native_children[ $id ];
	bookmark_native_assert( 0 === $child['exit'] && '' === $child['buffer'] );
	foreach ( $child['pipes'] as $pipe ) {
		fclose( $pipe );
	}
	proc_close( $child['process'] );
	$child['process'] = null;
	$child['pipes']   = array();
}

/**
 * Terminate and reap only processes created by this fixture.
 *
 * @return void
 */
function bookmark_native_cleanup_children(): void {
	global $bookmark_native_children;
	foreach ( $bookmark_native_children as &$child ) {
		if ( ! is_resource( $child['process'] ) ) {
			continue;
		}
		$status = proc_get_status( $child['process'] );
		if ( $status['running'] ) {
			proc_terminate( $child['process'] );
			$deadline = microtime( true ) + 0.5;
			do {
				$status = proc_get_status( $child['process'] );
				if ( ! $status['running'] ) {
					break;
				}
				$read   = array( $child['pipes'][1], $child['pipes'][2] );
				$write  = null;
				$except = null;
				stream_select( $read, $write, $except, 0, 20000 );
				foreach ( $read as $pipe ) {
					fread( $pipe, 4096 );
				}
			} while ( microtime( true ) < $deadline );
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
	}
	unset( $child );
}

$bookmark_native_children = array();
$bookmark_native_owned    = false;
$bookmark_native_child    = isset( $argv[1] ) && 'child' === $argv[1];
$bookmark_native_stage    = 'bootstrap';
$bookmark_native_started  = microtime( true );
$bookmark_native_result   = array(
	'ok'    => false,
	'stage' => 'bootstrap',
);

try {
	bookmark_native_assert( 'cli' === PHP_SAPI );
	if ( $bookmark_native_child ) {
		bookmark_native_assert( 6 === count( $argv ) && in_array( $argv[2], array( 'set', 'erase', 'privacy_erase' ), true ) && in_array( $argv[5], array( 'pause', 'run' ), true ) );
		$user_id = filter_var( $argv[3], FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
		$item_id = filter_var( $argv[4], FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 'set' === $argv[2] ? 1 : 0 ) ) );
		bookmark_native_assert( false !== $user_id && false !== $item_id && ( 'set' === $argv[2] || 0 === $item_id ) );
	}
	bookmark_native_assert( $bookmark_native_child || 1 === count( $argv ) );
	bookmark_native_preflight();
	// Core must load in the global scope; included core globals must remain global.
	require '/var/www/html/wp-load.php';
	bookmark_native_bootstrap( $bookmark_native_child );
	if ( $bookmark_native_child ) {
		bookmark_native_child( $argv[2], $user_id, $item_id, 'pause' === $argv[5] );
		$bookmark_native_result = array( 'ok' => true );
	} else {
		global $wpdb;
		$bookmark_native_stage = 'storage';
		$a                     = bookmark_native_user( 'a' );
		$b                     = bookmark_native_user( 'b' );
		$c                     = bookmark_native_user( 'raw' );
		$d                     = bookmark_native_user( 'absent' );
		bookmark_native_assert( array() === Free_Library_Bookmark_Service::read_ids( $a ) );
		wp_set_current_user( $a );
		bookmark_native_assert( '' === get_user_meta( get_current_user_id(), '_free_library_bookmarks', true ) );
		bookmark_native_assert( true === Free_Library_Bookmark_Service::set_state( $a, 11, true ) && array( 11 ) === get_user_meta( get_current_user_id(), '_free_library_bookmarks', true ) );
		wp_set_current_user( $b );
		bookmark_native_assert( true === Free_Library_Bookmark_Service::set_state( $b, 22, true ) && array( 22 ) === get_user_meta( get_current_user_id(), '_free_library_bookmarks', true ) );
		wp_set_current_user( $a );
		bookmark_native_assert( array( 11 ) === get_user_meta( get_current_user_id(), '_free_library_bookmarks', true ) );
		bookmark_native_assert( true === Free_Library_Bookmark_Service::set_state( $a, 12, true ) && true === Free_Library_Bookmark_Service::set_state( $a, 12, true ) );
		bookmark_native_assert( true === Free_Library_Bookmark_Service::set_state( $a, 11, false ) && true === Free_Library_Bookmark_Service::set_state( $a, 11, false ) );
		bookmark_native_assert( array( 12 ) === Free_Library_Bookmark_Service::read_ids( $a ) && 1 === count( bookmark_native_rows( $a ) ) );
		bookmark_native_assert( true === Free_Library_Bookmark_Service::set_state( $d, 99, false ) && array() === bookmark_native_rows( $d ) );
		update_user_meta( $c, '_bookmark_fixture_guard', 'unchanged' );
		bookmark_native_raw( $c, serialize( array( '12', 0, '12', -13 ) ) );
		bookmark_native_assert( array( 12, 13 ) === Free_Library_Bookmark_Service::read_ids( $c ) && true === Free_Library_Bookmark_Service::set_state( $c, 12, true ) );
		bookmark_native_assert( serialize( array( 12, 13 ) ) === bookmark_native_rows( $c )[0]['meta_value'] && 'unchanged' === get_user_meta( $c, '_bookmark_fixture_guard', true ) );
		bookmark_native_raw( $c, serialize( array( 12 ) ), true );
		$preimage = bookmark_native_rows( $c );
		bookmark_native_error( Free_Library_Bookmark_Service::set_state( $c, 14, true ) );
		bookmark_native_error( Free_Library_Bookmark_Service::erase( $c ) );
		bookmark_native_assert( bookmark_native_rows( $c ) === $preimage );
		foreach ( array( 'broken', 'a:0:{}junk', 'a:1:{s:1:"0";i:3;}' ) as $raw ) {
			bookmark_native_raw( $c, $raw );
			$preimage = bookmark_native_rows( $c );
			bookmark_native_error( Free_Library_Bookmark_Service::read_ids( $c ) );
			bookmark_native_error( Free_Library_Bookmark_Service::set_state( $c, 14, true ) );
			bookmark_native_assert( bookmark_native_rows( $c ) === $preimage );
		}

		$bookmark_native_stage = 'rest_dispatch';
		bookmark_native_assert( true === Free_Library_Bookmark_Service::set_state( $a, 11, true ) );
		$response = bookmark_native_rest(
			'PUT',
			'/free-library/v1/users/me/bookmarks/11',
			array(
				'is_bookmarked' => false,
				'item_id'       => 12,
			)
		);
		bookmark_native_assert(
			200 === $response->get_status() && array(
				'item_id'       => 11,
				'is_bookmarked' => false,
			) === $response->get_data() && array( 12 ) === Free_Library_Bookmark_Service::read_ids( $a )
		);
		bookmark_native_assert( 200 === bookmark_native_rest( 'PUT', '/free-library/v1/users/me/bookmarks/11', array( 'is_bookmarked' => false ) )->get_status() && array( 12 ) === Free_Library_Bookmark_Service::read_ids( $a ) );
		foreach ( array( 'false', 0, 1 ) as $invalid ) {
			bookmark_native_assert( 400 === bookmark_native_rest( 'PUT', '/free-library/v1/users/me/bookmarks/12', array( 'is_bookmarked' => $invalid ) )->get_status() );
		}
		wp_set_current_user( 0 );
		bookmark_native_assert( in_array( bookmark_native_rest( 'PUT', '/free-library/v1/users/me/bookmarks/12', array( 'is_bookmarked' => false ) )->get_status(), array( 401, 403 ), true ) );
		bookmark_native_assert( array( 12 ) === Free_Library_Bookmark_Service::read_ids( $a ) );
		wp_set_current_user( $a );
		bookmark_native_assert( 404 === bookmark_native_rest( 'POST', '/free-library/v1/users/me/bookmarks/toggle', array( 'item_id' => 12 ) )->get_status() );
		update_user_meta( $a, '_free_library_profile_visibility', 'private' );
		update_user_meta( $a, '_free_library_profile_sharing_token', 'synthetic-fixture-token' );
		$response = bookmark_native_rest( 'GET', '/free-library/v1/users/me/settings' );
		bookmark_native_assert(
			200 === $response->get_status() && array(
				'profile_visibility'    => 'private',
				'profile_sharing_token' => 'synthetic-fixture-token',
			) === $response->get_data()
		);
		wp_set_current_user( $d );
		$response = bookmark_native_rest( 'GET', '/free-library/v1/users/me/settings' );
		bookmark_native_assert(
			200 === $response->get_status() && array(
				'profile_visibility'    => 'public',
				'profile_sharing_token' => '',
			) === $response->get_data()
		);

		$bookmark_native_stage = 'failure_and_caller';
		bookmark_native_assert( true === Free_Library_Bookmark_Service::set_state( $a, 11, true ) );
		update_user_meta( $a, '_bookmark_fixture_guard', 'unchanged' );
		$preimage         = bookmark_native_rows( $a );
		$absent           = $wpdb->prefix . 'bookmark_fixture_absent_' . bin2hex( random_bytes( 6 ) );
		$wpdb->last_error = '';
		$count            = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $absent ) );
		bookmark_native_assert( in_array( $count, array( 0, '0' ), true ) && '' === $wpdb->last_error );
		$fired = false;
		$fault = static function ( string $sql ) use ( $a, $absent, &$fired, $wpdb ): string {
			$plain = str_replace( '`', '', $sql );
			if ( ! $fired && str_starts_with( $plain, 'UPDATE ' . $wpdb->usermeta . ' SET ' ) && str_contains( $plain, $wpdb->prepare( 'user_id = %d', $a ) ) && str_contains( $plain, $wpdb->prepare( 'meta_key = %s', '_free_library_bookmarks' ) ) ) {
				$fired = true;
				return $wpdb->prepare( 'UPDATE %i SET meta_value = %s WHERE user_id = %d', $absent, 'synthetic', $a );
			}
			return $sql;
		};
		add_filter( 'query', $fault );
		try {
			bookmark_native_error( Free_Library_Bookmark_Service::set_state( $a, 44, true ) );
		} finally {
			remove_filter( 'query', $fault );
		}
		bookmark_native_assert( $fired && bookmark_native_rows( $a ) === $preimage && false === Free_Library_Transaction_State::is_active( $wpdb ) && 'unchanged' === get_user_meta( $a, '_bookmark_fixture_guard', true ) );
		bookmark_native_assert( ! metadata_exists( 'user', $a, '_bookmark_fixture_sentinel' ) );
		bookmark_native_query( 'START TRANSACTION' );
		$bookmark_native_owned = true;
		bookmark_native_assert( true === Free_Library_Transaction_State::is_active( $wpdb ) );
		bookmark_native_assert( is_int( add_user_meta( $a, '_bookmark_fixture_sentinel', 'pending', true ) ) );
		bookmark_native_error( Free_Library_Bookmark_Service::set_state( $a, 45, true ) );
		bookmark_native_assert( true === Free_Library_Transaction_State::is_active( $wpdb ) && 'pending' === get_user_meta( $a, '_bookmark_fixture_sentinel', true ) );
		bookmark_native_query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
		$bookmark_native_owned = false;
		wp_cache_delete( $a, 'user_meta' );
		bookmark_native_assert( false === Free_Library_Transaction_State::is_active( $wpdb ) && ! metadata_exists( 'user', $a, '_bookmark_fixture_sentinel' ) && bookmark_native_rows( $a ) === $preimage );

		foreach ( array( 'insert', 'update', 'erase', 'start', 'commit', 'rollback' ) as $phase ) {
			$bookmark_native_stage = 'session_replay_' . $phase;
			bookmark_native_session_replay( $phase );
		}

		$bookmark_native_stage = 'concurrent_absent';
		bookmark_native_assert( true === Free_Library_Bookmark_Service::erase( $a ) );
		bookmark_native_query( 'START TRANSACTION' );
		$bookmark_native_owned = true;
		bookmark_native_query( $wpdb->prepare( 'SELECT ID FROM %i WHERE ID = %d FOR UPDATE', $wpdb->users, $a ) );
		$first  = bookmark_native_spawn( 'set', $a, 101, false );
		$second = bookmark_native_spawn( 'set', $a, 102, false );
		bookmark_native_wait( $first, 'locking' );
		bookmark_native_wait( $second, 'locking' );
		bookmark_native_blocked( array( $first, $second ) );
		bookmark_native_query( 'COMMIT AND NO CHAIN NO RELEASE' );
		$bookmark_native_owned = false;
		bookmark_native_finish( $first );
		bookmark_native_finish( $second );
		$ids = Free_Library_Bookmark_Service::read_ids( $a );
		bookmark_native_assert( is_array( $ids ) );
		sort( $ids );
		bookmark_native_assert( array( 101, 102 ) === $ids && 1 === count( bookmark_native_rows( $a ) ) );

		$bookmark_native_stage = 'erase_then_set';
		foreach ( array( '_free_library_profile_visibility', '_free_library_profile_sharing_token' ) as $key ) {
			delete_user_meta( $a, $key );
			bookmark_native_assert( ! metadata_exists( 'user', $a, $key ) );
		}
		bookmark_native_raw( $a, serialize( array( 11 ) ) );
		$first = bookmark_native_spawn( 'erase', $a, 0, true );
		bookmark_native_wait( $first, 'entered' );
		$second = bookmark_native_spawn( 'set', $a, 22, false );
		bookmark_native_wait( $second, 'locking' );
		bookmark_native_blocked( array( $second ) );
		bookmark_native_release( $first );
		bookmark_native_finish( $first );
		bookmark_native_finish( $second );
		bookmark_native_assert( array( 22 ) === Free_Library_Bookmark_Service::read_ids( $a ) && 1 === count( bookmark_native_rows( $a ) ) );

		$bookmark_native_stage = 'set_then_erase';
		bookmark_native_raw( $a, serialize( array( 11 ) ) );
		$first = bookmark_native_spawn( 'set', $a, 22, true );
		bookmark_native_wait( $first, 'entered' );
		$second = bookmark_native_spawn( 'privacy_erase', $a, 0, false );
		bookmark_native_wait( $second, 'locking' );
		bookmark_native_blocked( array( $second ) );
		bookmark_native_release( $first );
		bookmark_native_finish( $first );
		bookmark_native_finish( $second );
		bookmark_native_assert( array() === Free_Library_Bookmark_Service::read_ids( $a ) && array() === bookmark_native_rows( $a ) && false === Free_Library_Transaction_State::is_active( $wpdb ) );
		$bookmark_native_result = array(
			'ok'                 => true,
			'storage'            => true,
			'rest_dispatch'      => true,
			'failure_and_caller' => true,
			'session_replay'     => true,
			'concurrent_absent'  => true,
			'erase_then_set'     => true,
			'set_then_erase'     => true,
			'elapsed_ms'         => (int) round( 1000 * ( microtime( true ) - $bookmark_native_started ) ),
		);
	}
} catch ( Throwable $error ) {
	$bookmark_native_result = array(
		'ok'           => false,
		'stage'        => $bookmark_native_stage,
		'fixture_line' => ( $error->getTrace()[0]['file'] ?? null ) === __FILE__ ? (int) ( $error->getTrace()[0]['line'] ?? 0 ) : 0,
	);
} finally {
	bookmark_native_cleanup_children();
	if ( $bookmark_native_owned && isset( $wpdb ) ) {
		try {
			$wpdb->suppress_errors( true );
			bookmark_native_query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			bookmark_native_assert( false === Free_Library_Transaction_State::is_active( $wpdb ) );
		} catch ( Throwable $cleanup_error ) {
			$bookmark_native_result = array(
				'ok'    => false,
				'stage' => 'cleanup',
			);
		}
	}
	ob_end_clean();
}
if ( ! $bookmark_native_child || empty( $bookmark_native_result['ok'] ) ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Neutral pre-bootstrap failures must not depend on WordPress loading.
	fwrite( STDOUT, json_encode( $bookmark_native_result ) . "\n" );
}
exit( empty( $bookmark_native_result['ok'] ) ? 1 : 0 );
