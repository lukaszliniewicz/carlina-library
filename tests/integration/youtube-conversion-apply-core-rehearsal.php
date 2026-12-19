<?php
/**
 * Disposable native proof for the selected YouTube apply/inverse database core.
 *
 * @package FreeLibraryTests
 */

/**
 * Run actual staging/inverse methods on two native PHP sessions with exact barriers.
 *
 * @return array Finite outcomes only; private configuration is never emitted.
 */
function editorial_projection_stage_inverse_child(): array {
	$barrier = (string) getenv( 'EDITORIAL_REHEARSAL_BARRIER' );
	$index   = (string) getenv( 'EDITORIAL_REHEARSAL_CHILD_INDEX' );
	editorial_rehearsal_assert( 1 === preg_match( '~\A/tmp/free-library-stage-inverse-[a-f0-9]{12}\z~', $barrier ) && in_array( $index, array( '0', '1' ), true ), 'Invalid stage/inverse child input.' );
	$deadline = microtime( true ) + 30.0;
	$wait     = static function ( string $path ) use ( $deadline ): void {
		while ( ! is_file( $path ) && microtime( true ) < $deadline ) {
			usleep( 10000 );
		}
		editorial_rehearsal_assert( is_file( $path ), 'Stage/inverse barrier timed out.' );
	};
	$raw      = file_get_contents( $barrier . '/config.json', false, null, 0, 65537 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Owned disposable native CLI barrier/session only; no runtime or provider operation.
	$config   = is_string( $raw ) && strlen( $raw ) <= 65536 ? json_decode( $raw, true ) : null;
	editorial_rehearsal_assert( is_array( $config ) && in_array( $config['order'] ?? '', array( 'stage_first', 'inverse_first' ), true ), 'Invalid private stage/inverse config.' );
	$users = editorial_rehearsal_bootstrap();
	editorial_rehearsal_assert( $config['actor'] === $users['admin'], 'Race principal changed.' );
	wp_set_current_user( $config['actor'] );
	require_once '/fixtures/free-library/includes/services/class-free-library-youtube-conversion-apply.php';
	require_once '/fixtures/free-library/includes/services/class-free-library-lms-projection-service.php';
	global $wpdb;
	$observer = editorial_rehearsal_prepare_child_db();
	/** Hooks only the first real canonical version lock in this disposable child. */
	$db = new class( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST ) extends wpdb {
		/**
		 * Exact native fixture relation.
		 *
		 * @var string
		 */
		public string $versions = '';
		/**
		 * Fixed pre/post lock observer.
		 *
		 * @var callable|null
		 */
		public $lock_observer = null;
		/**
		 * Whether this child holds the first lock.
		 *
		 * @var bool
		 */
		public bool $first = false;
		/**
		 * Whether the observer was exercised.
		 *
		 * @var bool
		 */
		public bool $observed = false;
		/**
		 * Observe real query timing without changing native result/envelopes.
		 *
		 * @param string $query Native statement.
		 * @return int|bool Native database result.
		 */
		public function query( $query ) {
			$hook = ! $this->observed && is_callable( $this->lock_observer ) && str_starts_with( ltrim( $query ), 'SELECT' ) && str_contains( $query, $this->versions ) && str_contains( $query, 'FOR UPDATE' );
			if ( $hook ) {
				$this->observed = true;
				if ( ! $this->first ) {
					( $this->lock_observer )();
				}
			}
			$result = parent::query( $query );
			if ( $hook && $this->first ) {
				editorial_rehearsal_assert( is_int( $result ) && $result > 0 && '' === $this->last_error, 'First actual version lock failed.' );
				( $this->lock_observer )();
			}
			return $result;
		}
	};
	$db->set_prefix( $wpdb->prefix );
	$db->versions = editorial_rehearsal_table( 'item_versions' );
	$db->first    = '0' === $index;
	$thread       = (int) $db->get_var( 'SELECT CONNECTION_ID()' );
	editorial_rehearsal_assert( $thread > 0 && 0 < file_put_contents( $barrier . '/thread-' . $index, (string) $thread ), 'Race thread witness unavailable.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Owned disposable native CLI barrier/session only; no runtime or provider operation.
	$wait( $barrier . '/thread-' . ( '0' === $index ? '1' : '0' ) );
	$wait_proved       = false;
	$db->lock_observer = static function () use ( $db, $observer, $barrier, $wait, $deadline, &$wait_proved ): void {
		if ( ! $db->first ) {
			editorial_rehearsal_assert( 1 === file_put_contents( $barrier . '/attempting', '1' ), 'Second race attempt signal failed.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Owned disposable native CLI barrier/session only; no runtime or provider operation.
			return;
		}
		editorial_rehearsal_assert( 1 === file_put_contents( $barrier . '/held', '1' ), 'First race held signal failed.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Owned disposable native CLI barrier/session only; no runtime or provider operation.
		$wait( $barrier . '/attempting' );
		$second = (int) file_get_contents( $barrier . '/thread-1' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Owned disposable native CLI barrier/session only; no runtime or provider operation.
		do {
			$state = $observer->get_var( $observer->prepare( 'SELECT trx_state FROM information_schema.INNODB_TRX WHERE trx_mysql_thread_id=%d', $second ) );
			editorial_rehearsal_assert( '' === $observer->last_error, 'Native race lock observation failed.' );
			if ( 'LOCK WAIT' === $state ) {
				$wait_proved = true;
				break;
			}
			// InnoDB refreshes its INNODB_TRX snapshot only after 100 ms
			// without a read: a faster poll keeps reading the first one,
			// taken before the second worker reached its lock.
			usleep( 150000 );
		} while ( microtime( true ) < $deadline );
		editorial_rehearsal_assert( $wait_proved, 'Actual second method did not prove a native version wait.' );
	};
	if ( ! $db->first ) {
		$wait( $barrier . '/held' );
	}
	$GLOBALS['wpdb'] = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Owned disposable native CLI barrier/session only; no runtime or provider operation.
	$is_stage        = ( 'stage_first' === $config['order'] ) === $db->first;
	$result          = $is_stage ? ( new Free_Library_LMS_Projection_Service() )->stage_projection( $config['course'], $config['revision'], $config['payload'] ) : Free_Library_YouTube_Conversion_Apply::restore( $config['manifest'], $config['actor'] );
	editorial_rehearsal_assert( $db->observed && false === Free_Library_Transaction_State::is_active( $db ), 'Race missed its version lock or leaked SQL.' );
	return array(
		'operation'   => $is_stage ? 'stage' : 'inverse',
		'success'     => is_array( $result ),
		'error_code'  => is_wp_error( $result ) ? $result->get_error_code() : '',
		'error_stage' => is_wp_error( $result ) ? ( $result->get_error_data()['stage'] ?? '' ) : '',
		'wait_proved' => $wait_proved,
	);
}

/**
 * Read a live advisory owner; the native query also changes wpdb error state.
 *
 * @param wpdb   $observer Independent disposable observer.
 * @param string $lock_name Exact synthetic item lock.
 * @return string|null Current connection ID or native absence.
 * @phpstan-impure
 */
function editorial_youtube_conversion_race_lock_owner( wpdb $observer, string $lock_name ): ?string {
	return $observer->get_var( $observer->prepare( 'SELECT IS_USED_LOCK(%s)', $lock_name ) );
}

/**
 * Route constructor-only storage initialization into one owned native scratch root.
 *
 * @param string $root Exact private disposable upload root.
 * @return Closure Upload directory filter; source and provider storage stay untouched.
 */
function editorial_youtube_conversion_race_upload_filter( string $root ): Closure {
	editorial_rehearsal_assert( 1 === preg_match( '~\A/tmp/free-library-conversion-save-[a-f0-9]{12}\z~', $root ) && ! is_link( $root ) && realpath( $root ) === $root && is_dir( $root . '/free-library' ) && ! is_link( $root . '/free-library' ), 'Invalid owned race storage root.' );
	return static function ( array $uploads ) use ( $root ): array {
		$uploads['basedir'] = $root;
		$uploads['path']    = $root;
		$uploads['subdir']  = '';
		return $uploads;
	};
}

/**
 * Race one selected conversion operation against the normal item writer.
 *
 * @return array Finite native lock and operation outcomes only.
 */
function editorial_youtube_conversion_item_save_race_child(): array {
	$GLOBALS['editorial_rehearsal_conversion_save_stage'] = 'setup';
	$barrier = (string) getenv( 'EDITORIAL_REHEARSAL_BARRIER' );
	$index   = (string) getenv( 'EDITORIAL_REHEARSAL_CHILD_INDEX' );
	editorial_rehearsal_assert( 1 === preg_match( '~\A/tmp/free-library-stage-inverse-[a-f0-9]{12}\z~', $barrier ) && in_array( $index, array( '0', '1' ), true ), 'Invalid conversion/item-save child input.' );
	$deadline = microtime( true ) + 25.0;
	$wait     = static function ( string $path ) use ( $deadline ): void {
		while ( ! is_file( $path ) && microtime( true ) < $deadline ) {
			usleep( 10000 );
		}
		editorial_rehearsal_assert( is_file( $path ), 'Conversion/item-save barrier timed out.' );
	};
	$signal   = static function ( string $path, string $value = '1' ): void {
		editorial_rehearsal_assert( strlen( $value ) <= 2048 && strlen( $value ) === file_put_contents( $path, $value, LOCK_EX ), 'Conversion/item-save signal failed.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Bounded owned local CLI barrier; no remote URL.
	};
	$raw      = file_get_contents( $barrier . '/config.json', false, null, 0, 65537 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Owned disposable native CLI barrier/session only; no runtime or provider operation.
	$config   = is_string( $raw ) && strlen( $raw ) <= 65536 ? json_decode( $raw, true ) : null;
	editorial_rehearsal_assert(
		is_array( $config )
			&& in_array( $config['order'] ?? '', array( 'conversion_first', 'item_save_first' ), true )
			&& in_array( $config['conversion_operation'] ?? '', array( 'apply', 'restore' ), true )
			&& is_int( $config['item_id'] ?? null )
			&& $config['item_id'] > 0
			&& is_int( $config['actor'] ?? null )
			&& is_array( $config['manifest'] ?? null )
			&& is_array( $config['payload'] ?? null )
			&& is_string( $config['storage_root'] ?? null ),
		'Invalid private conversion/item-save config.'
	);
	$users         = editorial_rehearsal_bootstrap();
	$upload_filter = editorial_youtube_conversion_race_upload_filter( $config['storage_root'] );
	add_filter( 'upload_dir', $upload_filter, PHP_INT_MAX );
	$http_attempts = 0;
	$deny_http     = static function () use ( &$http_attempts ) {
		++$http_attempts;
		return new WP_Error( 'fixture_http_forbidden', 'Provider I/O is unavailable in this fixture.' );
	};
	add_filter( 'pre_http_request', $deny_http, PHP_INT_MAX );
	$db       = null;
	$observer = null;
	$original = $GLOBALS['wpdb'];
	try {
		editorial_rehearsal_assert( $config['actor'] === $users['admin'], 'Race principal changed.' );
		wp_set_current_user( $config['actor'] );
		require_once '/fixtures/free-library/includes/services/class-free-library-youtube-conversion-apply.php';
		$observer = editorial_rehearsal_prepare_child_db();
		$db       = new class( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST ) extends wpdb {
			/**
			 * Exact synthetic item whose first native storage lock is observed.
			 *
			 * @var int
			 */
			public int $race_item = 0;
			/**
			 * Whether this is the child which must acquire the lock first.
			 *
			 * @var bool
			 */
			public bool $race_first = false;
			/**
			 * Whether this child executes conversion Apply rather than item save.
			 *
			 * @var bool
			 */
			public bool $race_conversion = false;
			/**
			 * Whether the exact target lock query was observed.
			 *
			 * @var bool
			 */
			public bool $race_observed = false;
			/**
			 * Bounded native GET_LOCK result.
			 *
			 * @var string
			 */
			public string $race_lock_result = '';
			/**
			 * Native timeout argument.
			 *
			 * @var int
			 */
			public int $race_lock_timeout = -1;
			/**
			 * Callback run after the actual first lock succeeds.
			 *
			 * @var callable|null
			 */
			public $race_after_first_lock = null;

			/**
			 * Observe the real advisory call, preserving its query and result.
			 *
			 * @param string $query Native query.
			 * @return int|bool Native result.
			 * @phpstan-impure
			 */
			public function query( $query ) {
				$sql       = trim( (string) $query );
				$is_target = ! $this->race_observed && 1 === preg_match( "/\\ASELECT GET_LOCK\\('free_library_item_storage_([1-9][0-9]*)', ([0-9]+)\\)\\z/D", $sql, $match ) && $this->race_item === (int) $match[1];
				if ( $is_target ) {
					$this->race_observed     = true;
					$this->race_lock_timeout = (int) $match[2];
					editorial_rehearsal_assert( $this->race_conversion ? 0 === $this->race_lock_timeout : 5 === $this->race_lock_timeout, 'Native writer/conversion lock timeout changed.' );
					if ( ! $this->race_first ) {
						editorial_rehearsal_assert( 1 === file_put_contents( (string) getenv( 'EDITORIAL_REHEARSAL_BARRIER' ) . '/attempting', '1', LOCK_EX ), 'Second native lock-attempt signal failed.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Bounded owned local CLI barrier; no remote URL.
					}
				}
				$result = parent::query( $query );
				if ( $is_target ) {
					$cells                  = isset( $this->last_result[0] ) ? array_values( get_object_vars( $this->last_result[0] ) ) : array();
					$this->race_lock_result = isset( $cells[0] ) ? (string) $cells[0] : '';
					if ( $this->race_first ) {
						editorial_rehearsal_assert( false !== $result && '' === $this->last_error && '1' === $this->race_lock_result && is_callable( $this->race_after_first_lock ), 'First native item-storage lock failed.' );
						( $this->race_after_first_lock )();
					}
				}
				return $result;
			}
		};
		$db->set_prefix( $original->prefix );
		$db->race_item       = $config['item_id'];
		$db->race_first      = '0' === $index;
		$db->race_conversion = ( 'conversion_first' === $config['order'] ) === $db->race_first;
		$connection          = (int) $db->get_var( 'SELECT CONNECTION_ID()' );
		editorial_rehearsal_assert( $connection > 0 && 0 < file_put_contents( $barrier . '/thread-' . $index, (string) $connection, LOCK_EX ), 'Native race connection witness unavailable.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Bounded owned local CLI barrier; no remote URL.
		$GLOBALS['editorial_rehearsal_conversion_save_stage'] = 'waiting';
		$wait( $barrier . '/thread-' . ( '0' === $index ? '1' : '0' ) );
		$lock_name   = 'free_library_item_storage_' . $config['item_id'];
		$wait_proved = false;
		$contention  = '';
		if ( $db->race_first ) {
			$db->race_after_first_lock = static function () use ( $observer, $barrier, $wait, $signal, $deadline, $lock_name, $connection, $config, &$wait_proved, &$contention ): void {
				$GLOBALS['editorial_rehearsal_conversion_save_stage'] = 'lock_wait';
				$signal( $barrier . '/held' );
				$wait( $barrier . '/attempting' );
				$other_connection = file_get_contents( $barrier . '/thread-1', false, null, 0, 32 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Bounded owned local CLI barrier; no remote URL.
				editorial_rehearsal_assert( is_string( $other_connection ) && 1 === preg_match( '/\A[1-9][0-9]*\z/D', $other_connection ) && (int) $other_connection !== $connection, 'Native race sessions were not independent.' );
				$holder = editorial_youtube_conversion_race_lock_owner( $observer, $lock_name );
				editorial_rehearsal_assert( '' === (string) $observer->last_error && $connection === (int) $holder, 'Independent native lock-owner proof failed.' );
				if ( 'conversion_first' === $config['order'] ) {
					$expected      = $observer->prepare( 'SELECT GET_LOCK(%s, %d)', $lock_name, 5 );
					$wait_deadline = min( microtime( true ) + 3.0, $deadline );
					do {
						$waiting        = $observer->get_row( $observer->prepare( 'SELECT STATE, INFO FROM information_schema.PROCESSLIST WHERE ID = %d', (int) $other_connection ), ARRAY_A );
						$metadata_error = '' !== (string) $observer->last_error;
						$holder         = editorial_youtube_conversion_race_lock_owner( $observer, $lock_name );
						$metadata_error = $metadata_error || '' !== (string) $observer->last_error;
						editorial_rehearsal_assert( ! $metadata_error, 'Native advisory wait metadata unavailable.' );
						if ( is_array( $waiting ) && 0 === strcasecmp( (string) $waiting['STATE'], 'User lock' ) && $expected === $waiting['INFO'] && $connection === (int) $holder ) {
							$wait_proved = true;
							$contention  = 'native_user_lock_wait';
							break;
						}
						usleep( 10000 );
					} while ( microtime( true ) < $wait_deadline );
					editorial_rehearsal_assert( $wait_proved, 'Actual ordinary writer did not prove its native user-lock wait.' );
				}
				$wait( $barrier . '/second_done' );
				$raw_result = file_get_contents( $barrier . '/second_result.json', false, null, 0, 2049 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Bounded owned local CLI result; no remote URL.
				$second     = is_string( $raw_result ) && strlen( $raw_result ) <= 2048 ? json_decode( $raw_result, true ) : null;
				$holder     = editorial_youtube_conversion_race_lock_owner( $observer, $lock_name );
				editorial_rehearsal_assert( '' === (string) $observer->last_error && $connection === (int) $holder && is_array( $second ), 'First native lock was not held through the second operation.' );
				if ( 'conversion_first' === $config['order'] ) {
					editorial_rehearsal_assert( 'item_save' === ( $second['operation'] ?? '' ) && 'free_library_item_storage_busy' === ( $second['error_code'] ?? '' ) && '0' === ( $second['lock_result'] ?? '' ), 'Ordinary writer did not return its finite native busy result.' );
					$contention = 'native_user_lock_wait';
				} else {
					editorial_rehearsal_assert( in_array( $second['operation'] ?? '', array( 'apply', 'restore' ), true ) && 'storage_lock' === ( $second['error_stage'] ?? '' ) && 'not_committed' === ( $second['outcome'] ?? '' ) && '0' === ( $second['lock_result'] ?? '' ), 'Conversion contender did not prove immediate native busy.' );
					$wait_proved = true;
					$contention  = 'held_owner_busy';
				}
			};
		} else {
			$wait( $barrier . '/held' );
		}
		$GLOBALS['editorial_rehearsal_conversion_save_stage'] = 'operation';
		$GLOBALS['wpdb']                                      = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Owned independent disposable native process session.
		if ( $db->race_conversion ) {
			$result = 'apply' === $config['conversion_operation']
				? Free_Library_YouTube_Conversion_Apply::apply( $config['manifest'], $config['actor'] )
				: Free_Library_YouTube_Conversion_Apply::restore( $config['manifest'], $config['actor'] );
		} else {
			$result = ( new Free_Library_Item_Write_Service() )->update_item( $config['item_id'], $config['payload'] );
		}
		$GLOBALS['editorial_rehearsal_conversion_save_stage'] = 'transaction_end';
		$error_data = is_wp_error( $result ) ? $result->get_error_data() : null;
		$finite     = array(
			'operation'       => $db->race_conversion ? $config['conversion_operation'] : 'item_save',
			'success'         => $db->race_conversion ? is_array( $result ) && true === ( $result['committed'] ?? false ) : is_int( $result ) && $config['item_id'] === $result,
			'error_code'      => is_wp_error( $result ) ? (string) $result->get_error_code() : '',
			'error_stage'     => is_array( $error_data ) ? (string) ( $error_data['stage'] ?? '' ) : '',
			'outcome'         => is_array( $error_data ) ? (string) ( $error_data['outcome'] ?? '' ) : '',
			'lock_result'     => $db->race_lock_result,
			'lock_timeout'    => $db->race_lock_timeout,
			'connection_id'   => $connection,
			'wait_proved'     => $wait_proved,
			'contention_kind' => $contention,
			'http_attempts'   => $http_attempts,
		);
		editorial_rehearsal_assert( $db->race_observed && false === Free_Library_Transaction_State::is_active( $db ), 'Actual conversion/item-save operation missed its lock or leaked SQL.' );
		if ( ! $db->race_first ) {
			$signal( $barrier . '/second_result.json', (string) wp_json_encode( $finite, JSON_UNESCAPED_SLASHES ) );
			$signal( $barrier . '/second_done' );
			$wait( $barrier . '/first_done' );
		}
		if ( $db->race_first ) {
			$signal( $barrier . '/first_done' );
		}
		$owner_after = editorial_youtube_conversion_race_lock_owner( $observer, $lock_name );
		editorial_rehearsal_assert( '' === (string) $observer->last_error && null === $owner_after && 0 === $http_attempts, 'Race leaked an advisory lock or attempted HTTP.' );
		return $finite;
	} finally {
		remove_filter( 'upload_dir', $upload_filter, PHP_INT_MAX );
		remove_filter( 'pre_http_request', $deny_http, PHP_INT_MAX );
		$GLOBALS['wpdb'] = $original; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore only the child process's bootstrap connection.
		if ( $db instanceof wpdb ) {
			$db->close();
		}
		if ( $observer instanceof wpdb ) {
			$observer->close();
		}
	}
}

/**
 * Launch the finite two-order native experiment; dispose only its private barrier.
 *
 * @param array  $config One exact synthetic inverse/reference candidate.
 * @param string $child_mode One of the two fixed inverse/reference protocols.
 * @return array Two finite child results.
 * @throws Editorial_Command_Rehearsal_Failure When a bounded native child fails.
 */
function editorial_projection_stage_inverse_processes( array $config, string $child_mode = 'projection_stage_inverse_race' ): array {
	editorial_rehearsal_assert( in_array( $child_mode, array( 'projection_stage_inverse_race', 'network_publication_inverse_race', 'youtube_conversion_item_save_race' ), true ), 'Unsupported inverse/reference race protocol.' );
	$barrier = '/tmp/free-library-stage-inverse-' . bin2hex( random_bytes( 6 ) );
	editorial_rehearsal_assert( mkdir( $barrier, 0700 ) && chmod( $barrier, 0700 ), 'Race private barrier creation failed.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir,WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Owned disposable native CLI barrier/session only; no runtime or provider operation.
	$processes = array();
	try {
		$bytes = wp_json_encode( $config, JSON_UNESCAPED_SLASHES );
		editorial_rehearsal_assert( is_string( $bytes ) && strlen( $bytes ) <= 65536 && strlen( $bytes ) === file_put_contents( $barrier . '/config.json', $bytes ) && chmod( $barrier . '/config.json', 0600 ), 'Private exact race config failed.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Owned disposable native CLI barrier/session only; no runtime or provider operation.
		$environment = getenv();
		editorial_rehearsal_assert( is_array( $environment ), 'Race environment unavailable.' );
		for ( $index = 0; $index < 2; ++$index ) {
			foreach ( array( 'stdout-', 'stderr-' ) as $prefix ) {
				editorial_rehearsal_assert( 0 === file_put_contents( $barrier . '/' . $prefix . $index, '' ) && chmod( $barrier . '/' . $prefix . $index, 0600 ), 'Private race output setup failed.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Owned disposable native CLI barrier/session only; no runtime or provider operation.
			}
			$env                 = array_merge(
				$environment,
				array(
					'EDITORIAL_REHEARSAL_CHILD_MODE'  => $child_mode,
					'EDITORIAL_REHEARSAL_WORKER'      => '1',
					'EDITORIAL_REHEARSAL_CHILD_INDEX' => (string) $index,
					'EDITORIAL_REHEARSAL_BARRIER'     => $barrier,
				)
			);
			$descriptors         = array(
				0 => array( 'file', '/dev/null', 'r' ),
				1 => array( 'file', $barrier . '/stdout-' . $index, 'w' ),
				2 => array( 'file', $barrier . '/stderr-' . $index, 'w' ),
			);
			$processes[ $index ] = proc_open( array( PHP_BINARY, __DIR__ . '/editorial-command-rehearsal.php' ), $descriptors, $pipes, __DIR__, $env, array( 'bypass_shell' => true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- Owned disposable native CLI barrier/session only; no runtime or provider operation.
			editorial_rehearsal_assert( is_resource( $processes[ $index ] ), 'Actual race child launch failed.' );
		}
		$deadline = microtime( true ) + 35.0;
		$exits    = array();
		do {
			foreach ( $processes as $index => $process ) {
				foreach ( array( 'stdout-', 'stderr-' ) as $prefix ) {
					$path = $barrier . '/' . $prefix . $index;
					clearstatcache( true, $path );
					editorial_rehearsal_assert( ! is_link( $path ) && filesize( $path ) <= 65536, 'Race output exceeded its bound.' );
				}
				if ( ! isset( $exits[ $index ] ) ) {
					$status = proc_get_status( $process );
					if ( ! $status['running'] ) {
						$exits[ $index ] = $status['exitcode'];
					}
				}
			}
			if ( 2 === count( $exits ) ) {
				break;
			}
			usleep( 10000 );
		} while ( microtime( true ) < $deadline );
		editorial_rehearsal_assert( 2 === count( $exits ), 'Actual race children timed out.' );
		$results = array();
		foreach ( $processes as $index => $process ) {
			proc_close( $process );
			unset( $processes[ $index ] );
			clearstatcache( true, $barrier . '/stderr-' . $index );
			$raw   = file_get_contents( $barrier . '/stdout-' . $index, false, null, 0, 65537 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Owned disposable native CLI barrier/session only; no runtime or provider operation.
			$value = is_string( $raw ) ? json_decode( trim( $raw ), true ) : null;
			if ( 0 !== $exits[ $index ] && is_array( $value ) ) {
				$failure_source = in_array( $value['failure_source'] ?? '', array( 'conversion_fixture', 'editorial_fixture', 'runtime' ), true ) ? $value['failure_source'] : 'unavailable';
				$failure_line   = is_int( $value['failure_line'] ?? null ) && $value['failure_line'] > 0 && $value['failure_line'] < 100000 ? $value['failure_line'] : 0;
				throw new Editorial_Command_Rehearsal_Failure( 'Actual conversion/item-save child failed at ' . $failure_source . ':' . $failure_line . '.' );
			}
			editorial_rehearsal_assert(
				0 === $exits[ $index ] && 0 === filesize( $barrier . '/stderr-' . $index ) && is_array( $value ),
				'Actual race child envelope failed: ' . $child_mode . ':' . $index . ':exit=' . $exits[ $index ] . ':stdout_bytes=' . ( is_string( $raw ) ? strlen( $raw ) : 0 ) . ':stderr_bytes=' . filesize( $barrier . '/stderr-' . $index ) . ':json=' . ( is_array( $value ) ? 'valid' : 'invalid' ) . '.'
			);
			$results[ $index ] = $value;
		}
		editorial_rehearsal_assert( true === ( $results[0]['wait_proved'] ?? false ), 'Race omitted its native wait witness.' );
		return $results;
	} finally {
		foreach ( $processes as $process ) {
			if ( is_resource( $process ) ) {
				$status = proc_get_status( $process );
				if ( $status['running'] ) {
					proc_terminate( $process );
				}
				proc_close( $process );
			}
		}
		$paths = glob( $barrier . '/*' );
		foreach ( false === $paths ? array() : $paths as $path ) {
			unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Owned disposable native CLI barrier/session only; no runtime or provider operation.
		}
		rmdir( $barrier ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Owned disposable native CLI barrier/session only; no runtime or provider operation.
	}
}

/**
 * Exercise persisted results and replay on a native WordPress database.
 *
 * @param array<string,int> $users Disposable principals.
 * @return array<string,mixed> Finite measurements, without catalogue content.
 */
function editorial_rehearsal_youtube_conversion_apply_core( array $users ): array {
	global $wpdb;
	/** Observes one real connection and injects finite native faults. */
	$inspect = new class( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST ) extends wpdb {
		/**
		 * Exact disposable version table.
		 *
		 * @var string
		 */
		public string $version_table = '';
		/**
		 * One-shot failure selected by the fixture.
		 *
		 * @var string
		 */
		public string $fault = '';
		/**
		 * Recorded statements, private to this disposable process.
		 *
		 * @var string[]
		 */
		public array $statements = array();
		/**
		 * Observation while the core holds its item lock.
		 *
		 * @var callable|null
		 */
		public $observe_lock = null;

		/**
		 * Run real SQL with a one-shot controlled failure.
		 *
		 * @param string $query Native statement.
		 * @return int|bool Native WordPress protocol.
		 */
		public function query( $query ) {
			$sql                = ltrim( (string) $query );
			$this->statements[] = $sql;
			if ( is_callable( $this->observe_lock ) && str_contains( $sql, 'FOR UPDATE' ) ) {
				$observe            = $this->observe_lock;
				$this->observe_lock = null;
				$observe();
			}
			if ( 'version_insert' === $this->fault && str_starts_with( $sql, 'INSERT' ) && str_contains( $sql, $this->version_table ) ) {
				$this->fault      = '';
				$this->last_error = 'Synthetic private version diagnostic.';
				return false;
			}
			if ( 'stage_insert' === $this->fault && str_starts_with( $sql, 'INSERT' ) && str_contains( $sql, 'lms_projection_revisions' ) ) {
				$this->fault      = '';
				$this->last_error = 'Synthetic private stage insert diagnostic.';
				return false;
			}
			if ( 'receipt_insert' === $this->fault && str_starts_with( $sql, 'INSERT' ) && str_contains( $sql, 'free_library_youtube_conversion_' ) ) {
				$this->fault      = '';
				$this->last_error = 'Synthetic private receipt diagnostic.';
				return false;
			}
			if ( 'version_delete' === $this->fault && str_starts_with( $sql, 'DELETE' ) && str_contains( $sql, $this->version_table ) ) {
				$this->fault      = '';
				$this->last_error = 'Synthetic private version-delete diagnostic.';
				return false;
			}
			if ( 'cache_option' === $this->fault && str_starts_with( $sql, 'SELECT' ) && str_contains( $sql, 'free_library_public_cache_version' ) ) {
				$this->fault       = '';
				$this->last_result = array();
				$this->last_error  = 'Synthetic private cache-read diagnostic.';
				return false;
			}
			if ( 'cache_update' === $this->fault && str_starts_with( $sql, 'UPDATE' ) && str_contains( $sql, 'free_library_public_cache_version' ) ) {
				$this->fault      = '';
				$this->last_error = 'Synthetic private cache-write diagnostic.';
				return false;
			}
			$result = parent::query( $query );
			if ( 'cache_borrow' === $this->fault && str_starts_with( $sql, 'SELECT' ) && str_contains( $sql, 'free_library_public_cache_version' ) ) {
				$this->fault = '';
				parent::query( 'START TRANSACTION' );
			}
			if ( 'commit_response' === $this->fault && str_starts_with( $sql, 'COMMIT' ) ) {
				$this->fault      = '';
				$this->last_error = 'Synthetic private lost commit response.';
				return false;
			}
			return $result;
		}
	};

	require_once '/fixtures/free-library/includes/services/class-free-library-youtube-conversion-apply.php';
	$original          = $wpdb;
	$items             = editorial_rehearsal_table( 'items' );
	$versions          = editorial_rehearsal_table( 'item_versions' );
	$ids               = array();
	$receipts          = array();
	$subtitle_item_ids = array();
	$cases             = 0;
	$historical_cases  = 0;
	$seed              = static function ( ?string $legacy ) use ( $original, $items, $users, &$ids ): int {
		$id = editorial_rehearsal_item( 'bounded-core-' . bin2hex( random_bytes( 5 ) ), $users['admin'] );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Disposable fixture setup.
		editorial_rehearsal_assert( 1 === $original->update( $items, array( 'youtube_id' => $legacy ), array( 'id' => $id ) ) || null === $legacy, 'Core item setup failed.' );
		$ids[] = $id;
		return $id;
	};
	$attach            = static function ( int $id, string $value, bool $provider_managed = true, bool $race_ready = false ) use ( $original, $versions ): int {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Disposable exact version setup.
		$count = $original->insert(
			$versions,
			array(
				'item_id'             => $id,
				'author_id'           => 0,
				'file_type'           => 'video',
				'source_type'         => 'youtube',
				'source_value'        => $value,
				'language_code'       => 'en',
				'version_role'        => 'main',
				'timeline_group'      => 'original',
				'is_primary'          => 1,
				'readiness_status'    => 'ready',
				'playback_compatible' => 1,
				'provider_managed'    => $provider_managed ? 1 : 0,
				'source_version_id'   => null,
				'source_metadata'     => '{"fixture":"retained"}',
				'date_created'        => '2026-10-06 12:00:00',
			)
		);
		editorial_rehearsal_assert( 1 === $count, 'Core version setup failed.' );
		$version_id = (int) $original->insert_id;
		if ( $race_ready ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Synthetic canonical source identity for the bounded native race.
			editorial_rehearsal_assert(
				1 === $original->update(
					$versions,
					array(
						'source_hash'   => hash( 'sha256', 'youtube:' . $value ),
						'variant_label' => '',
					),
					array( 'id' => $version_id )
				),
				'Race source provenance setup failed.'
			);
		}
		return $version_id;
	};
	$inspect->set_prefix( $original->prefix );
	$inspect->version_table = $versions;
	$plan                   = static function ( array $selected ) use ( $users ): array {
		return editorial_rehearsal_require_success( Free_Library_YouTube_Conversion_Plan::create( $selected, $users['admin'] ), 'Core plan failed' );
	};
	$apply                  = static function ( array $manifest ) use ( $users, &$receipts ): array {
		$result     = editorial_rehearsal_require_success( Free_Library_YouTube_Conversion_Apply::apply( $manifest, $users['admin'] ), 'Native core apply failed' );
		$receipts[] = 'free_library_youtube_conversion_receipt_v1_' . $result['manifest_digest'];
		editorial_rehearsal_assert( true === $result['committed'] && true === $result['followup_required'], 'Core claimed transport/cache completion.' );
		return $result;
	};
	$state                  = static function ( int $id ) use ( $original, $items, $versions ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Independent exact synthetic preimage and observer.
		$item = $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE id=%d', $items, $id ), ARRAY_A );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Independent exact synthetic preimage and observer.
		$rows = $original->get_results( $original->prepare( 'SELECT * FROM %i WHERE item_id=%d ORDER BY id', $versions, $id ), ARRAY_A );
		return array(
			'item'     => $item,
			'versions' => $rows,
		);
	};
	$http_attempts          = 0;
	$deny_http              = static function () use ( &$http_attempts ) {
		++$http_attempts;
		return new WP_Error( 'fixture_http_forbidden', 'Provider I/O is unavailable in this fixture.' );
	};
	$storage_root           = '/tmp/free-library-conversion-save-' . bin2hex( random_bytes( 6 ) );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Exact owned disposable scratch directories; no installed storage mutation.
	editorial_rehearsal_assert( mkdir( $storage_root, 0700 ) && mkdir( $storage_root . '/free-library', 0700 ), 'Owned race storage setup failed.' );
	$upload_filter = editorial_youtube_conversion_race_upload_filter( $storage_root );
	add_filter( 'upload_dir', $upload_filter, PHP_INT_MAX );
	add_filter( 'pre_http_request', $deny_http, PHP_INT_MAX );
	try {
		// Optional parent-frozen prior-source declarations prove actual historical bytes.
		$history_dir = getenv( 'FL_YOUTUBE_HISTORICAL_DECLARATIONS_DIR' );
		if ( false !== $history_dir ) {
			editorial_rehearsal_assert( '/fixtures/youtube-history' === $history_dir, 'Historical declarations escaped the fixed read-only fixture root.' );
			require_once '/fixtures/youtube-history/historical-plan.php';
			require_once '/fixtures/youtube-history/historical-apply.php';
			$historical_plan  = 'Free_Library_Historical_YouTube_Conversion_Plan';
			$historical_apply = 'Free_Library_Historical_YouTube_Conversion_Apply';
			editorial_rehearsal_assert( class_exists( $historical_plan ) && class_exists( $historical_apply ), 'Frozen historical declarations were unavailable.' );
			foreach ( array( 'bare', 'matching', 'terminal' ) as $history_case ) {
				$history_id = $seed( 'matching' === $history_case ? 'HistoricalMatch123' : " Opaque'\\ID " );
				if ( 'matching' === $history_case ) {
					$attach( $history_id, 'HistoricalMatch123' );
				} elseif ( 'terminal' === $history_case ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Owned historical terminal-revision fixture seed.
					editorial_rehearsal_assert( 1 === $original->update( $items, array( 'content_revision' => PHP_INT_MAX - 2 ), array( 'id' => $history_id ) ), 'Historical terminal revision setup failed.' );
				}
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Native fixture selects its observed disposable connection.
				$GLOBALS['wpdb']        = $inspect;
				$historical_before      = $state( $history_id );
				$historical_manifest    = editorial_rehearsal_require_success( $historical_plan::create( array( $history_id ), $users['admin'] ), 'Historical source planning failed' );
				$reproved               = editorial_rehearsal_require_success( Free_Library_YouTube_Conversion_Plan::create( array( $history_id ), $users['admin'], 1 ), 'Historical structural reproof failed' );
				$reproved['created_at'] = $historical_manifest['created_at'];
				editorial_rehearsal_assert( $reproved === $historical_manifest, 'Historical manifest computation changed.' );
				$historical_refused = Free_Library_YouTube_Conversion_Apply::apply( $historical_manifest, $users['admin'] );
				editorial_rehearsal_assert(
					is_wp_error( $historical_refused ) && array(
						'stage'   => 'historical_manifest_requires_replan',
						'outcome' => 'not_committed',
					) === $historical_refused->get_error_data() && $historical_before === $state( $history_id ),
					'New runtime admitted a never-committed historical manifest.'
				);
				$historical_result      = editorial_rehearsal_require_success( $historical_apply::apply( $historical_manifest, $users['admin'] ), 'Actual historical source apply failed' );
				$historical_key         = 'free_library_youtube_conversion_receipt_v1_' . $historical_result['manifest_digest'];
				$historical_inverse_key = 'free_library_youtube_conversion_restore_v1_' . $historical_result['manifest_digest'];
				$receipts[]             = $historical_key;
				$receipts[]             = $historical_inverse_key;
				$historical_bytes       = $original->get_var( $original->prepare( 'SELECT option_value FROM %i WHERE option_name=%s', $original->options, $historical_key ) );
				$historical_applied     = $state( $history_id );
				$historical_replay      = editorial_rehearsal_require_success( Free_Library_YouTube_Conversion_Apply::apply( $historical_manifest, $users['admin'] ), 'Current historical replay failed' );
				editorial_rehearsal_assert( true === $historical_replay['replay'] && $historical_result['items'] === $historical_replay['items'] && 1 === $historical_replay['schema_version'] && $historical_applied === $state( $history_id ) && $historical_bytes === $original->get_var( $original->prepare( 'SELECT option_value FROM %i WHERE option_name=%s', $original->options, $historical_key ) ), 'Historical apply replay altered durable catalogue or receipt bytes.' );
				$historical_inverse       = editorial_rehearsal_require_success( 'matching' === $history_case ? $historical_apply::restore( $historical_manifest, $users['admin'] ) : Free_Library_YouTube_Conversion_Apply::restore( $historical_manifest, $users['admin'] ), 'Historical inverse failed' );
				$historical_restored      = $state( $history_id );
				$historical_inverse_bytes = $original->get_var( $original->prepare( 'SELECT option_value FROM %i WHERE option_name=%s', $original->options, $historical_inverse_key ) );
				editorial_rehearsal_assert( $historical_before['item']['youtube_id'] === $historical_restored['item']['youtube_id'] && $historical_before['versions'] === $historical_restored['versions'] && ( 'terminal' !== $history_case || PHP_INT_MAX === $historical_inverse['items'][0]['content_revision'] ), 'Historical inverse failed literal restoration or terminal revision.' );
				$historical_inverse_replay = editorial_rehearsal_require_success( Free_Library_YouTube_Conversion_Apply::restore( $historical_manifest, $users['admin'] ), 'Current historical inverse replay failed' );
				editorial_rehearsal_assert( true === $historical_inverse_replay['replay'] && $historical_inverse['items'] === $historical_inverse_replay['items'] && $historical_restored === $state( $history_id ) && $historical_inverse_bytes === $original->get_var( $original->prepare( 'SELECT option_value FROM %i WHERE option_name=%s', $original->options, $historical_inverse_key ) ) && $historical_bytes === $original->get_var( $original->prepare( 'SELECT option_value FROM %i WHERE option_name=%s', $original->options, $historical_key ) ), 'Historical inverse replay altered complete immutable bytes.' );
				++$cases;
				++$historical_cases;
			}
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Native fixture selects its observed disposable connection.
			$GLOBALS['wpdb'] = $original;
		}
		$missing = $seed( 'AbCdEfG1234' );
		$project = $seed( 'undefined' );
		$retain  = $seed( null );
		$outside = $seed( 'NoTouch12345' );
		$attach( $project, 'ZyXwVuT9876' );
		$attach( $retain, 'dQrStUv3456' );
		$before   = array(
			$missing => $state( $missing ),
			$project => $state( $project ),
			$retain  => $state( $retain ),
		);
		$unowned  = $state( $outside );
		$manifest = $plan( array( $retain, $missing, $project ) );
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Native fixture substitutes its observed disposable connection.
		$GLOBALS['wpdb'] = $inspect;
		$result          = $apply( $manifest );
		editorial_rehearsal_assert( 2 === $result['schema_version'] && false === $result['replay'] && 3 === count( $result['items'] ), 'Core batch lost a selected item.' );
		foreach ( $result['items'] as $row ) {
			$id   = $row['item_id'];
			$have = $state( $id );
			editorial_rehearsal_assert( null === $have['item']['youtube_id'], 'Native retirement did not clear the stored alias.' );
			foreach ( $before[ $id ]['item'] as $field => $value ) {
				if ( in_array( $field, array( 'youtube_id', 'content_revision', 'date_modified' ), true ) ) {
					continue;
				}
				editorial_rehearsal_assert( $value === $have['item'][ $field ], 'Core changed unrelated synthetic item data.' );
			}
			if ( $id !== $missing ) {
				editorial_rehearsal_assert( $before[ $id ]['versions'] === $have['versions'], 'Core changed a retained version or its ownership.' );
			}
			if ( $id === $missing ) {
				editorial_rehearsal_assert( 1 === count( $have['versions'] ), 'Native backfill inserted an unexpected version set.' );
				$new      = $have['versions'][0];
				$expected = array(
					'item_id'             => (string) $id,
					'author_id'           => '0',
					'file_type'           => 'video',
					'source_type'         => 'youtube',
					'source_value'        => 'AbCdEfG1234',
					'language_code'       => 'en',
					'version_role'        => 'main',
					'timeline_group'      => 'original',
					'is_primary'          => '1',
					'readiness_status'    => 'ready',
					'playback_compatible' => '1',
					'provider_managed'    => '0',
					'source_version_id'   => null,
					'source_hash'         => hash( 'sha256', 'youtube:AbCdEfG1234' ),
				);
				foreach ( $expected as $field => $value ) {
					editorial_rehearsal_assert( $value === $new[ $field ], 'Native backfill default did not persist.' );
				}
				editorial_rehearsal_assert( (int) $new['id'] === $row['created_version_id'], 'Result did not echo its actual new version.' );
			}
			if ( $id === $retain ) {
				editorial_rehearsal_assert( $before[ $id ] === $have, 'Retain changed a catalogue fact.' );
			}
			editorial_rehearsal_assert( (int) $have['item']['content_revision'] === $row['content_revision'], 'Core result revision was not persisted.' );
		}
		editorial_rehearsal_assert( $unowned === $state( $outside ), 'Core changed an unselected item.' );
		++$cases;
		$settled      = array_map( $state, array( $missing, $project, $retain ) );
		$replay       = $apply( $manifest );
		$after_replay = array_map( $state, array( $missing, $project, $retain ) );
		editorial_rehearsal_assert( true === $replay['replay'] && $settled === $after_replay, 'Exact retry repeated a mutation.' );
		++$cases;
		$option_name = end( $receipts );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Independent private receipt durability observation.
		$receipt           = $original->get_row( $original->prepare( 'SELECT option_value,autoload FROM %i WHERE option_name=%s', $original->options, $option_name ), ARRAY_A );
		$decoded           = json_decode( $receipt['option_value'], true );
		$sort_keys         = static function ( $value ) use ( &$sort_keys ) {
			if ( ! is_array( $value ) ) {
				return $value;
			}
			if ( ! array_is_list( $value ) ) {
				ksort( $value, SORT_STRING );
			}
			return array_map( $sort_keys, $value );
		};
		$expected_preimage = $sort_keys( $manifest );
		$stored_preimage   = $sort_keys( $decoded['preimage'] );
		editorial_rehearsal_assert( 'no' === $receipt['autoload'] && $expected_preimage === $stored_preimage && false === $decoded['result']['replay'], 'Receipt lost its preimage or became autoloaded.' );
		++$cases;

		$tampered = $manifest;
		$tampered['items'][0]['proposal']['content_revision'] += 1;
		$failure      = Free_Library_YouTube_Conversion_Apply::apply( $tampered, $users['admin'] );
		$after_tamper = array_map( $state, array( $missing, $project, $retain ) );
		editorial_rehearsal_assert( is_wp_error( $failure ) && $settled === $after_tamper, 'Tampered proposal was accepted.' );
		++$cases;
		editorial_rehearsal_assert( is_wp_error( Free_Library_YouTube_Conversion_Apply::apply( $manifest, $users['owner'] ) ), 'Nonadministrator gained maintenance authority.' );
		++$cases;

		foreach ( array( 'version_insert', 'receipt_insert' ) as $fault ) {
			$id             = $seed( 'FaultAb1234' );
			$batch_ids      = 'receipt_insert' === $fault ? array( $id, $seed( 'SecondAb123' ) ) : array( $id );
			$selected       = $plan( $batch_ids );
			$preimage       = array_map( $state, $batch_ids );
			$inspect->fault = $fault;
			$failed         = Free_Library_YouTube_Conversion_Apply::apply( $selected, $users['admin'] );
			$after_failure  = array_map( $state, $batch_ids );
			editorial_rehearsal_assert( is_wp_error( $failed ) && '' === $inspect->fault && $preimage === $after_failure, 'Required native failure retained an uncommitted mutation.' );
			editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $inspect ), 'Owned failure left a transaction active.' );
			++$cases;
		}

		$uncertain      = $seed( 'LostResp123' );
		$selected       = $plan( array( $uncertain ) );
		$inspect->fault = 'commit_response';
		$failed         = Free_Library_YouTube_Conversion_Apply::apply( $selected, $users['admin'] );
		editorial_rehearsal_assert( is_wp_error( $failed ) && 'unknown' === $failed->get_error_data()['outcome'], 'Lost commit response was classified as safe rollback.' );
		$committed = $state( $uncertain );
		$replayed  = $apply( $selected );
		editorial_rehearsal_assert( true === $replayed['replay'] && $committed === $state( $uncertain ) && 1 === count( $committed['versions'] ), 'Retry could not recover the committed receipt.' );
		++$cases;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Controlled independent post-commit writer.
		$original->update( $versions, array( 'source_metadata' => '{"fixture":"later"}' ), array( 'id' => $committed['versions'][0]['id'] ) );
		$later  = $state( $uncertain );
		$failed = Free_Library_YouTube_Conversion_Apply::apply( $selected, $users['admin'] );
		editorial_rehearsal_assert( is_wp_error( $failed ) && 'committed_drift' === $failed->get_error_data()['outcome'] && $later === $state( $uncertain ), 'Historical receipt replay concealed later drift.' );
		++$cases;

		$borrowed = $seed( 'Borrow123456' );
		$selected = $plan( array( $borrowed ) );
		$preimage = $state( $borrowed );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Caller-owned disposable transaction witness.
		$inspect->query( 'START TRANSACTION' );
		$statement_start = count( $inspect->statements );
		$failed          = Free_Library_YouTube_Conversion_Apply::apply( $selected, $users['admin'] );
		editorial_rehearsal_assert( is_wp_error( $failed ) && true === Free_Library_Transaction_State::is_active( $inspect ) && $preimage === $state( $borrowed ), 'Core took over caller SQL.' );
		foreach ( array_slice( $inspect->statements, $statement_start ) as $sql ) {
			editorial_rehearsal_assert( ! preg_match( '/^(START|COMMIT|ROLLBACK)\b/', $sql ), 'Core ended or restarted borrowed SQL.' );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Only fixture owns this transaction.
		$inspect->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
		++$cases;

		$locked   = $seed( 'LockAb12345' );
		$selected = $plan( array( $locked ) );
		$name     = 'free_library_item_storage_' . $locked;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Independent current shared-lock protocol witness.
		editorial_rehearsal_assert( '1' === (string) $original->get_var( $original->prepare( 'SELECT GET_LOCK(%s,0)', $name ) ), 'Writer lock witness failed.' );
		$preimage = $state( $locked );
		$failed   = Free_Library_YouTube_Conversion_Apply::apply( $selected, $users['admin'] );
		editorial_rehearsal_assert( is_wp_error( $failed ) && $preimage === $state( $locked ), 'Core ignored an existing writer lock.' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Release only the fixture-owned shared lock.
		$original->get_var( $original->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
		++$cases;
		$inspect->observe_lock = static function () use ( $original, $name ): void {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reverse-order shared-lock protocol witness.
			editorial_rehearsal_assert( '0' === (string) $original->get_var( $original->prepare( 'SELECT GET_LOCK(%s,0)', $name ) ), 'A competing writer entered the conversion lock.' );
		};
		$apply( $selected );
		editorial_rehearsal_assert( null === $inspect->observe_lock, 'Reverse-order lock witness did not execute.' );
		++$cases;
		// A real converted row must not gain reader references through either writer.
		require_once '/fixtures/free-library/includes/rest-api/class-free-library-rest-reading-controller.php';
		$reader            = new Free_Library_REST_Reading_Controller();
		$converted         = $state( $locked );
		$converted_version = (int) $converted['versions'][0]['id'];
		$reader_cases      = 0;
		foreach ( array( 'update_progress', 'create_annotation' ) as $method ) {
			foreach ( array( null, 'pdf', 'epub' ) as $format ) {
				$request = new WP_REST_Request( 'POST' );
				$request->set_param( 'version_id', $converted_version );
				if ( null !== $format ) {
					$request->set_param( 'format', $format );
				}
				$statement_start = count( $inspect->statements );
				$refused         = $reader->$method( $request );
				editorial_rehearsal_assert( is_wp_error( $refused ) && 'reader_version_unsupported' === $refused->get_error_code() && 400 === $refused->get_error_data()['status'], 'Converted video acquired a reader reference.' );
				foreach ( array_slice( $inspect->statements, $statement_start ) as $sql ) {
					editorial_rehearsal_assert( ! preg_match( '/^(INSERT|UPDATE|DELETE|REPLACE|START|COMMIT|ROLLBACK)\b/', $sql ), 'Reader refusal changed database state or transaction ownership.' );
				}
				++$reader_cases;
			}
		}
		foreach ( array( 'reading_progress', 'reading_annotations' ) as $family ) {
			editorial_rehearsal_assert( 0 === editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE version_id=%d', editorial_rehearsal_table( $family ), $converted_version ) ), 'Reader refusal persisted a dangling reference.' );
		}
		editorial_rehearsal_assert( $converted === $state( $locked ), 'Reader refusal changed the converted catalogue.' );
		$cases        += $reader_cases;
		$restore_cases = 0;
		$restore       = static function ( array $request ) use ( $users, &$receipts ): array {
			$result     = editorial_rehearsal_require_success( Free_Library_YouTube_Conversion_Apply::restore( $request, $users['admin'] ), 'Native inverse failed' );
			$receipts[] = 'free_library_youtube_conversion_restore_v1_' . $result['manifest_digest'];
			editorial_rehearsal_assert( 'restore' === $result['operation'] && true === $result['followup_required'], 'Inverse claimed follow-up completion.' );
			return $result;
		};
		$inverse       = $restore( $manifest );
		foreach ( $manifest['items'] as $record ) {
			$id   = $record['item_id'];
			$have = $state( $id );
			$want = $before[ $id ];
			if ( 'retain' !== $record['action'] ) {
				$want['item']['content_revision'] = (string) ( (int) $want['item']['content_revision'] + 2 );
				$want['item']['date_modified']    = $have['item']['date_modified'];
			}
			editorial_rehearsal_assert( $want === $have, 'Inverse failed exact original field/version preservation or monotonic revision.' );
		}
		++$restore_cases;
		$restored        = array_map( $state, array( $missing, $project, $retain ) );
		$retry           = $restore( $manifest );
		$retry['replay'] = false;
		editorial_rehearsal_assert( $inverse === $retry && array_map( $state, array( $missing, $project, $retain ) ) === $restored, 'Inverse replay repeated mutation.' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Independent original immutable receipt witness.
		$original_bytes = $original->get_var( $original->prepare( 'SELECT option_value FROM %i WHERE option_name=%s', $original->options, $option_name ) );
		editorial_rehearsal_assert( $receipt['option_value'] === $original_bytes, 'Inverse rewrote original apply receipt.' );
		++$restore_cases;
		$failed = Free_Library_YouTube_Conversion_Apply::apply( $manifest, $users['admin'] );
		editorial_rehearsal_assert( is_wp_error( $failed ) && 'committed_drift' === $failed->get_error_data()['outcome'] && array_map( $state, array( $missing, $project, $retain ) ) === $restored, 'Old apply retry silently reconverted restored data.' );
		++$restore_cases;

		foreach ( array( 'version_delete', 'receipt_insert', 'commit_response' ) as $fault ) {
			$selection = array( $seed( 'InverseA1234' ), $seed( 'InverseB1234' ) );
			$request   = $plan( $selection );
			$apply( $request );
			$applied_state  = array_map( $state, $selection );
			$inspect->fault = $fault;
			$failed         = Free_Library_YouTube_Conversion_Apply::restore( $request, $users['admin'] );
			editorial_rehearsal_assert( is_wp_error( $failed ) && '' === $inspect->fault && false === Free_Library_Transaction_State::is_active( $inspect ), 'Inverse fault not exercised or leaked transaction.' );
			if ( 'commit_response' === $fault ) {
				editorial_rehearsal_assert( 'unknown' === $failed->get_error_data()['outcome'], 'Inverse lost real COMMIT response claimed rollback.' );
				$durable = array_map( $state, $selection );
				$retry   = $restore( $request );
				editorial_rehearsal_assert( true === $retry['replay'] && array_map( $state, $selection ) === $durable, 'Inverse durable receipt did not recover uncertain commit.' );
			} else {
				editorial_rehearsal_assert( 'not_committed' === $failed->get_error_data()['outcome'] && array_map( $state, $selection ) === $applied_state, 'Inverse required failure did not roll back entire batch.' );
				$restore( $request );
			}
			++$restore_cases;
		}

		$source_tables = Free_Library_Source_Boundary_Storage::table_names();
		$source_sql    = Free_Library_Source_Boundary_Storage::schema_sql();
		foreach ( array( 'catalogue_asset_bindings', 'source_import_applications' ) as $logical ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Exact production DDL creates only disposable optional reference relations; no marker or producer activation.
			editorial_rehearsal_assert( false !== $original->query( $source_sql[ $logical ] ), 'Optional production reference schema setup failed.' );
		}
		$reference_rows  = array();
		$reference_cases = array( 'alias', 'reader', 'toc', 'caption', 'projection_number', 'projection_string', 'projection_malformed', 'projection_wrong_shape', 'source_binding', 'source_application' );
		foreach ( $reference_cases as $family ) {
			$id        = $seed( 'Reference123' );
			$request   = $plan( array( $id ) );
			$created   = $apply( $request )['items'][0]['created_version_id'];
			$date      = '2026-10-06 13:00:00';
			$ref_table = '';
			$ref_where = array();
			$data      = array();
			if ( 'alias' === $family ) {
				$ref_table  = $versions;
				$alias_item = $seed( null );
				$data       = array(
					'item_id'           => $alias_item,
					'source_version_id' => $created,
					'source_type'       => 'youtube',
					'source_value'      => 'Reference123',
					'file_type'         => 'video',
					'date_created'      => $date,
				);
			} elseif ( 'reader' === $family ) {
				$ref_table = editorial_rehearsal_table( 'reading_progress' );
				$data      = array(
					'user_id'    => $users['admin'],
					'item_id'    => $id,
					'version_id' => $created,
				);
			} elseif ( 'toc' === $family ) {
				$ref_table = editorial_rehearsal_table( 'version_tocs' );
				$data      = array(
					'version_id'    => $created,
					'date_created'  => $date,
					'date_modified' => $date,
				);
				$ref_where = array( 'version_id' => $created );
			} elseif ( 'caption' === $family ) {
				$ref_table = editorial_rehearsal_table( 'youtube_caption_bindings' );
				$data      = array(
					'item_id'                  => $id,
					'youtube_video_version_id' => $created,
					'subtitle_version_id'      => $created,
					'source_hash'              => str_repeat( 'a', 64 ),
					'date_created'             => $date,
					'date_modified'            => $date,
				);
			} elseif ( 'source_binding' === $family ) {
				$ref_table = $source_tables['catalogue_asset_bindings'];
				$data      = array(
					'binding_uuid'        => wp_generate_uuid4(),
					'item_id'             => $id,
					'item_version_id'     => $created,
					'asset_kind'          => 'video',
					'binding_fingerprint' => str_repeat( 'a', 64 ),
					'state'               => 'active',
					'created_by'          => $users['admin'],
					'updated_by'          => $users['admin'],
					'created_at'          => $date,
					'updated_at'          => $date,
				);
			} elseif ( 'source_application' === $family ) {
				$ref_table = $source_tables['source_import_applications'];
				$data      = array(
					'application_uuid'        => wp_generate_uuid4(),
					'application_fingerprint' => str_repeat( 'b', 64 ),
					'review_id'               => 1,
					'review_entry_id'         => 1,
					'target_item_id'          => $id,
					'target_item_version_id'  => $created,
					'actor_id'                => $users['admin'],
					'strategy'                => 'managed_copy',
					'created_at'              => $date,
					'updated_at'              => $date,
					'prepared_at'             => $date,
				);
			} else {
				$ref_table = editorial_rehearsal_table( 'lms_projection_revisions' );
				$payload   = 'projection_malformed' === $family ? '{broken' : wp_json_encode( array( 'media_tracks' => array( array( 'sources' => array( array( 'library_version_id' => 'projection_string' === $family ? (string) $created : $created ) ) ) ) ) );
				$data      = array(
					'lms_course_id'   => $id,
					'lms_revision_id' => $id,
					'payload'         => $payload,
					'checksum'        => hash( 'sha256', $payload ),
					'date_created'    => $date,
					'date_validated'  => $date,
					'date_modified'   => $date,
				);
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact synthetic retained-reference fixture.
			editorial_rehearsal_assert( 1 === $original->insert( $ref_table, $data ), 'Reference setup failed.' );
			if ( ! $ref_where ) {
				$ref_where = array( 'id' => (int) $original->insert_id );
			}
			$reference_rows[] = array( $ref_table, $ref_where );
			$applied_state    = $state( $id );
			$failed           = Free_Library_YouTube_Conversion_Apply::restore( $request, $users['admin'] );
			editorial_rehearsal_assert( is_wp_error( $failed ) && 'not_committed' === $failed->get_error_data()['outcome'] && $applied_state === $state( $id ), 'Inverse erased referenced attachment or failed closed-state proof.' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Remove only exact synthetic reference, then demonstrate admission.
			editorial_rehearsal_assert( 1 === $original->delete( $ref_table, $ref_where ), 'Reference cleanup failed.' );
			array_pop( $reference_rows );
			$restore( $request );
			++$restore_cases;
		}

		$max_id = $seed( 'Maximum1234' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Synthetic exact native maximum without overflow.
		editorial_rehearsal_assert( 1 === $original->update( $items, array( 'content_revision' => PHP_INT_MAX - 2 ), array( 'id' => $max_id ) ), 'Maximum revision setup failed.' );
		$request = $plan( array( $max_id ) );
		$apply( $request );
		$maximum = $restore( $request );
		editorial_rehearsal_assert( PHP_INT_MAX === $maximum['items'][0]['content_revision'] && true === $restore( $request )['replay'], 'Inverse MAX revision was rewound, overflowed, or could not replay.' );
		++$restore_cases;
		$overflow_id = $seed( 'Overflow1234' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Synthetic exact overflow preimage.
		$original->update( $items, array( 'content_revision' => PHP_INT_MAX - 1 ), array( 'id' => $overflow_id ) );
		$request = $plan( array( $overflow_id ) );
		$apply( $request );
		$maximum_state = $state( $overflow_id );
		$failed        = Free_Library_YouTube_Conversion_Apply::restore( $request, $users['admin'] );
		editorial_rehearsal_assert( is_wp_error( $failed ) && $maximum_state === $state( $overflow_id ), 'Inverse revision overflow mutated data.' );
		++$restore_cases;
		$cases += $restore_cases;

		require_once '/fixtures/free-library/includes/services/class-free-library-youtube-conversion-command.php';
		$completion_cases = 0;
		$cache_token      = static function () use ( $original ): string {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Independent persisted cache-token witness.
			$token = $original->get_var( $original->prepare( 'SELECT option_value FROM %i WHERE option_name=%s', $original->options, 'free_library_public_cache_version' ) );
			editorial_rehearsal_assert( is_string( $token ) && '' !== $token, 'Cache token was not persisted.' );
			return $token;
		};
		$prime_cache      = static function (): void {
			update_option( 'free_library_public_cache_version', 'synthetic-stale-cache', false );
			wp_cache_set( 'last_changed', 'synthetic-stale-cache', free_library_public_cache_group() );
		};
		$cache_proof      = static function () use ( $cache_token ): void {
			$token = $cache_token();
			editorial_rehearsal_assert( 'synthetic-stale-cache' !== $token && get_option( 'free_library_public_cache_version', '' ) === $token && wp_cache_get( 'last_changed', free_library_public_cache_group() ) === $token, 'Native cache token and cached getters disagreed.' );
		};
		$canonicalize     = static function ( array $value ) use ( &$canonicalize ): array {
			if ( ! array_is_list( $value ) ) {
				ksort( $value, SORT_STRING );
			}
			foreach ( $value as $key => $member ) {
				if ( is_array( $member ) ) {
					$value[ $key ] = $canonicalize( $member );
				}
			}
			return $value;
		};
		$receipt_bytes    = static function ( array $request ) use ( $original, $canonicalize ): array {
			$digest = hash( 'sha256', wp_json_encode( $canonicalize( $request ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION ) );
			$bytes  = array();
			foreach ( array( 'receipt', 'restore' ) as $kind ) {
				$name = 'free_library_youtube_conversion_' . $kind . '_v1_' . $digest;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Independent exact private history witness.
				$bytes[ $name ] = $original->get_var( $original->prepare( 'SELECT option_value FROM %i WHERE option_name=%s', $original->options, $name ) );
				if ( 'receipt' === $kind ) {
					editorial_rehearsal_assert( is_string( $bytes[ $name ] ) && '' !== $bytes[ $name ], 'Committed original receipt was missing from the independent witness.' );
				}
			}
			return $bytes;
		};
		$receipt_state    = static function ( array $request ) use ( $original, $canonicalize ): array {
			$digest = hash( 'sha256', wp_json_encode( $canonicalize( $request ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION ) );
			$state  = array();
			foreach ( array( 'receipt', 'restore' ) as $kind ) {
				$name = 'free_library_youtube_conversion_' . $kind . '_v1_' . $digest;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Independent exact receipt census for this synthetic manifest.
				$state[ $kind ] = $original->get_var( $original->prepare( 'SELECT option_value FROM %i WHERE option_name=%s', $original->options, $name ) );
				editorial_rehearsal_assert( '' === (string) $original->last_error, 'Race receipt census failed.' );
			}
			return $state;
		};
		$complete         = static function ( string $operation, array $request ) use ( $users, &$receipts ): array {
			$result     = 'apply' === $operation ? Free_Library_YouTube_Conversion_Command::apply( $request, $users['admin'] ) : Free_Library_YouTube_Conversion_Command::restore( $request, $users['admin'] );
			$result     = editorial_rehearsal_require_success( $result, 'Native conversion completion failed' );
			$kind       = 'apply' === $operation ? 'receipt' : 'restore';
			$receipts[] = 'free_library_youtube_conversion_' . $kind . '_v1_' . $result['manifest_digest'];
			return $result;
		};
		foreach ( array( 'apply', 'restore' ) as $operation ) {
			$id      = $seed( 'CacheAb1234' );
			$request = $plan( array( $id ) );
			if ( 'restore' === $operation ) {
				$apply( $request );
			}
			$prime_cache();
			$result = $complete( $operation, $request );
			editorial_rehearsal_assert( true === $result['committed'] && true === $result['cache_completed'] && false === $result['followup_required'], 'Verified cache completion remained pending.' );
			$cache_proof();
			++$completion_cases;
			$settled = $state( $id );
			$history = $receipt_bytes( $request );
			$prime_cache();
			$retry = $complete( $operation, $request );
			editorial_rehearsal_assert( true === $retry['replay'] && true === $retry['cache_completed'] && $settled === $state( $id ) && $history === $receipt_bytes( $request ), 'Completion retry rewrote catalogue or immutable receipts.' );
			$cache_proof();
			++$completion_cases;

			foreach ( array( 'cache_option', 'cache_update', 'cache_borrow', 'commit_response' ) as $fault ) {
				$id      = $seed( 'CacheCd5678' );
				$request = $plan( array( $id ) );
				if ( 'restore' === $operation ) {
					$apply( $request );
				}
				$prime_cache();
				$inspect->fault      = $fault;
				$inspect->statements = array();
				$failed              = 'apply' === $operation ? Free_Library_YouTube_Conversion_Command::apply( $request, $users['admin'] ) : Free_Library_YouTube_Conversion_Command::restore( $request, $users['admin'] );
				editorial_rehearsal_assert( '' === $inspect->fault, 'Selected native cache/completion fault did not run.' );
				if ( 'commit_response' === $fault ) {
					editorial_rehearsal_assert( is_wp_error( $failed ) && 'unknown' === $failed->get_error_data()['outcome'] && 'synthetic-stale-cache' === $cache_token(), 'Uncertain core completion ran cache effects or claimed rollback.' );
				} else {
					editorial_rehearsal_assert( is_array( $failed ) && true === $failed['committed'] && false === $failed['cache_completed'] && true === $failed['followup_required'], 'Cache uncertainty erased confirmed commit or claimed completion.' );
				}
				if ( 'cache_borrow' === $fault ) {
					editorial_rehearsal_assert( true === Free_Library_Transaction_State::is_active( $inspect ) && 'synthetic-stale-cache' === $cache_token(), 'Cache admission ended borrowed SQL or ran its bump.' );
					foreach ( $inspect->statements as $sql ) {
						editorial_rehearsal_assert( ! str_starts_with( $sql, 'ROLLBACK' ), 'Completion rolled back another SQL owner.' );
					}
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The fixture explicitly ends its own injected disposable transaction.
					editorial_rehearsal_assert( false !== $inspect->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ), 'Fixture could not end its borrowed transaction.' );
				}
				$settled = $state( $id );
				$history = $receipt_bytes( $request );
				$retry   = $complete( $operation, $request );
				editorial_rehearsal_assert( true === $retry['replay'] && true === $retry['cache_completed'] && false === $retry['followup_required'] && $settled === $state( $id ) && $history === $receipt_bytes( $request ), 'Follow-up retry repeated conversion or rewrote private history.' );
				$cache_proof();
				++$completion_cases;
			}
		}
		$cases += $completion_cases;
		require_once '/fixtures/free-library/includes/services/class-free-library-lms-projection-service.php';
		$projection_table = editorial_rehearsal_table( 'lms_projection_revisions' );
		$stage_cases      = 0;
		$payload_for      = static function ( int $course, int $version ): array {
			return array(
				'schema'        => 1,
				'course'        => array(
					'id'              => $course,
					'title'           => 'Synthetic stage',
					'source_language' => 'en',
					'status'          => 'published',
				),
				'syllabus'      => array(),
				'attachments'   => array(),
				'languages'     => array(),
				'localizations' => array(),
				'media_tracks'  => array(
					array(
						'id'               => 1,
						'entity_type'      => 'course',
						'entity_id'        => $course,
						'role'             => 'main',
						'language_code'    => 'en',
						'timeline_group'   => 'original',
						'readiness_status' => 'ready',
						'sources'          => array(
							array(
								'provider'           => 'youtube',
								'library_version_id' => $version,
								'readiness_status'   => 'ready',
							),
						),
					),
				),
			);
		};
		$stage_read       = static function ( int $course ) use ( $original, $projection_table ): ?array {
			$row = $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE lms_course_id=%d AND lms_revision_id=1', $projection_table, $course ), ARRAY_A );
			editorial_rehearsal_assert( '' === $original->last_error, 'Stage independent witness failed.' );
			return $row;
		};
		$stage_setup      = static function () use ( $seed, $plan, $apply, $payload_for, $stage_read, $projection_table, &$reference_rows ): array {
			$id      = $seed( 'StageAb12345' );
			$request = $plan( array( $id ) );
			$version = $apply( $request )['items'][0]['created_version_id'];
			$course  = 50000000 + $id;
			editorial_rehearsal_assert( null === $stage_read( $course ), 'Synthetic stage identity already existed.' );
			$reference_rows[] = array(
				$projection_table,
				array(
					'lms_course_id'   => $course,
					'lms_revision_id' => 1,
				),
			);
			return array( $id, $request, $version, $course, $payload_for( $course, $version ) );
		};
		$service          = new Free_Library_LMS_Projection_Service();
		list( $stage_item, $request, $version, $course, $payload ) = $stage_setup();
		$catalogue = $state( $stage_item );
		$staged    = editorial_rehearsal_require_success( $service->stage_projection( $course, 1, $payload ), 'Owned native stage failed' );
		$persisted = $stage_read( $course );
		editorial_rehearsal_assert( is_array( $persisted ) && $staged['id'] === (int) $persisted['id'] && wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) === $persisted['payload'] && hash( 'sha256', $persisted['payload'] ) === $persisted['checksum'] && $catalogue === $state( $stage_item ) && false === Free_Library_Transaction_State::is_active( $inspect ), 'Owned stage lacked exact persistence or changed catalogue.' );
		++$stage_cases;
		$replayed = editorial_rehearsal_require_success( $service->stage_projection( $course, 1, $payload ), 'Native stage retry failed' );
		editorial_rehearsal_assert( $staged === $replayed && $persisted === $stage_read( $course ) && $catalogue === $state( $stage_item ), 'Stage retry repeated or changed its persisted insert.' );
		++$stage_cases;

		list( $stage_item, $request, $version, $course, $payload ) = $stage_setup();
		editorial_rehearsal_assert( false !== $inspect->query( 'START TRANSACTION' ), 'Borrowed native stage setup failed.' );
		$control_start = count( $inspect->statements );
		$borrowed      = editorial_rehearsal_require_success( $service->stage_projection( $course, 1, $payload ), 'Borrowed native stage failed' );
		editorial_rehearsal_assert( true === Free_Library_Transaction_State::is_active( $inspect ) && null === $stage_read( $course ) && $borrowed['id'] > 0, 'Borrowed stage ended caller work or became externally committed.' );
		foreach ( array_slice( $inspect->statements, $control_start ) as $sql ) {
			editorial_rehearsal_assert( ! preg_match( '/^(START|COMMIT|ROLLBACK)\b/', $sql ), 'Borrowed stage issued a transaction boundary.' );
		}
		editorial_rehearsal_assert( false !== $inspect->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ) && null === $stage_read( $course ), 'Fixture rollback did not dispose borrowed stage.' );
		++$stage_cases;

		list( $stage_item, $request, $version, $course, $payload ) = $stage_setup();
		editorial_rehearsal_assert( false !== $inspect->query( 'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ' ) && false !== $inspect->query( 'START TRANSACTION' ), 'Stale stage snapshot setup failed.' );
		editorial_rehearsal_assert( (string) $version === (string) $inspect->get_var( $inspect->prepare( 'SELECT id FROM %i WHERE id=%d', $versions, $version ) ), 'Stale stage snapshot did not observe its original version.' );
		$GLOBALS['wpdb'] = $original; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Owned disposable native CLI barrier/session only; no runtime or provider operation.
		$restore( $request );
		$GLOBALS['wpdb'] = $inspect; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Owned disposable native CLI barrier/session only; no runtime or provider operation.
		$failed          = $service->stage_projection( $course, 1, $payload );
		editorial_rehearsal_assert( is_wp_error( $failed ) && 'library_projection_version_missing' === $failed->get_error_code() && true === Free_Library_Transaction_State::is_active( $inspect ) && null === $stage_read( $course ), 'Borrowed stale snapshot admitted a removed version or ended caller SQL.' );
		editorial_rehearsal_assert( false !== $inspect->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ), 'Stale fixture caller rollback failed.' );
		++$stage_cases;

		list( $stage_item, $request, $version, $course, $payload ) = $stage_setup();
		$catalogue      = $state( $stage_item );
		$inspect->fault = 'stage_insert';
		$failed         = $service->stage_projection( $course, 1, $payload );
		editorial_rehearsal_assert( is_wp_error( $failed ) && '' === $inspect->fault && null === $stage_read( $course ) && $catalogue === $state( $stage_item ) && false === Free_Library_Transaction_State::is_active( $inspect ), 'Native required stage insert failure retained a mutation or SQL scope.' );
		++$stage_cases;

		list( $stage_item, $request, $version, $course, $payload ) = $stage_setup();
		$inspect->fault = 'commit_response';
		$failed         = $service->stage_projection( $course, 1, $payload );
		$committed      = $stage_read( $course );
		editorial_rehearsal_assert( is_wp_error( $failed ) && 'unknown' === ( $failed->get_error_data()['outcome'] ?? '' ) && is_array( $committed ) && '' === $inspect->fault, 'Actual lost stage COMMIT response was treated as rollback.' );
		$retried = editorial_rehearsal_require_success( $service->stage_projection( $course, 1, $payload ), 'Lost stage COMMIT retry failed' );
		editorial_rehearsal_assert( $retried['id'] === (int) $committed['id'] && $committed === $stage_read( $course ), 'Lost stage COMMIT retry did not preserve exact persisted stage.' );
		++$stage_cases;

		foreach ( array( 'stage_first', 'inverse_first' ) as $order ) {
			list( $stage_item, $request, $version, $course, $payload ) = $stage_setup();
			$catalogue   = $state( $stage_item );
			$apply_name  = end( $receipts );
			$apply_bytes = $original->get_var( $original->prepare( 'SELECT option_value FROM %i WHERE option_name=%s', $original->options, $apply_name ) );
			editorial_rehearsal_assert( is_string( $apply_bytes ) && '' !== $apply_bytes, 'Race apply receipt witness missing.' );
			$actors         = editorial_projection_stage_inverse_processes(
				array(
					'order'    => $order,
					'manifest' => $request,
					'actor'    => $users['admin'],
					'course'   => $course,
					'revision' => 1,
					'payload'  => $payload,
				)
			);
			$stage_result   = 'stage_first' === $order ? $actors[0] : $actors[1];
			$inverse_result = 'stage_first' === $order ? $actors[1] : $actors[0];
			editorial_rehearsal_assert( 'stage' === $stage_result['operation'] && 'inverse' === $inverse_result['operation'], 'Race methods changed order.' );
			if ( 'stage_first' === $order ) {
				editorial_rehearsal_assert( true === $stage_result['success'] && false === $inverse_result['success'] && 'restore_references' === $inverse_result['error_stage'] && is_array( $stage_read( $course ) ) && $catalogue === $state( $stage_item ), 'Actual stage-first inverse removed a retained reference.' );
			} else {
				editorial_rehearsal_assert( true === $inverse_result['success'] && false === $stage_result['success'] && 'library_projection_version_missing' === $stage_result['error_code'] && null === $stage_read( $course ) && array() === $state( $stage_item )['versions'], 'Actual inverse-first stage retained a removed reference.' );
				$restore( $request ); // Record and verify the child's durable inverse receipt through exact replay.
			}
			editorial_rehearsal_assert( $apply_bytes === $original->get_var( $original->prepare( 'SELECT option_value FROM %i WHERE option_name=%s', $original->options, $apply_name ) ), 'Race rewrote immutable apply receipt.' );
			++$stage_cases;
		}
		$cases += $stage_cases;

		$ordinary_item_save_race_cases = 0;
		$finite_native_waits           = 0;
		$immediate_busy_proofs         = 0;
		foreach ( array( 'apply', 'restore' ) as $conversion_operation ) {
			foreach ( array( 'conversion_first', 'item_save_first' ) as $order ) {
				$id                  = $seed( 'undefined' );
				$subtitle_item_ids[] = $id;
				$base_id             = $attach( $id, 'RaceBase123', false, true );
				$second_id           = $attach( $id, 'RaceNext123', false, true );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact second canonical YouTube candidate for this disposable race.
				editorial_rehearsal_assert(
					1 === $original->update(
						$versions,
						array(
							'version_role' => 'dub',
							'is_primary'   => 0,
						),
						array( 'id' => $second_id )
					),
					'Second race candidate setup failed.'
				);
				$setup_user = get_current_user_id();
				try {
					wp_set_current_user( $users['admin'] );
					$setup_result = ( new Free_Library_Item_Write_Service() )->update_item(
						$id,
						array(
							'title'             => 'Legacy title',
							'expected_revision' => 1,
						)
					);
				} finally {
					wp_set_current_user( $setup_user );
				}
				editorial_rehearsal_assert( $id === $setup_result, 'Canonical ordinary-save preimage setup failed.' );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reintroduce only the selected synthetic stale projection after normalizing the ordinary-save preimage.
				editorial_rehearsal_assert( 1 === $original->update( $items, array( 'youtube_id' => 'undefined' ), array( 'id' => $id ) ), 'Selected stale projection setup failed.' );
				$request = $plan( array( $id ) );
				editorial_rehearsal_assert( 'retire' === $request['items'][0]['action'] && null === $request['items'][0]['proposal']['youtube_id'] && false === $request['items'][0]['proposal']['create_attachment'], 'Race manifest did not project the canonical main YouTube version.' );
				if ( 'restore' === $conversion_operation ) {
					$apply( $request );
				}
				$preimage          = $state( $id );
				$expected_revision = (int) $preimage['item']['content_revision'];
				$payload           = array(
					'title'             => 'Canonical competing save',
					'expected_revision' => $expected_revision,
					'versions'          => array(
						array(
							'id'             => $base_id,
							'version_role'   => 'dub',
							'is_primary'     => 0,
							'language_code'  => 'en',
							'timeline_group' => 'original',
							'variant_label'  => '',
						),
						array(
							'id'             => $second_id,
							'version_role'   => 'main',
							'is_primary'     => 1,
							'language_code'  => 'en',
							'timeline_group' => 'original',
							'variant_label'  => '',
						),
					),
				);
				$receipts_before   = $receipt_state( $request );
				if ( 'restore' === $conversion_operation ) {
					editorial_rehearsal_assert( is_string( $receipts_before['receipt'] ) && '' !== $receipts_before['receipt'] && null === $receipts_before['restore'], 'Restore race did not preserve its exact applied receipt preimage.' );
				} else {
					editorial_rehearsal_assert( null === $receipts_before['receipt'] && null === $receipts_before['restore'], 'Apply race began with conversion history.' );
				}
				$actors            = editorial_projection_stage_inverse_processes(
					array(
						'order'                => $order,
						'conversion_operation' => $conversion_operation,
						'manifest'             => $request,
						'actor'                => $users['admin'],
						'item_id'              => $id,
						'storage_root'         => $storage_root,
						'payload'              => $payload,
					),
					'youtube_conversion_item_save_race'
				);
				$conversion_first  = 'conversion_first' === $order;
				$conversion_result = $conversion_first ? $actors[0] : $actors[1];
				$item_save_result  = $conversion_first ? $actors[1] : $actors[0];
				editorial_rehearsal_assert( $actors[0]['connection_id'] !== $actors[1]['connection_id'] && 0 === $actors[0]['http_attempts'] && 0 === $actors[1]['http_attempts'], 'Race children did not use independent HTTP-free native sessions.' );
				if ( $conversion_first ) {
					editorial_rehearsal_assert( $actors[0]['wait_proved'] && 'native_user_lock_wait' === $actors[0]['contention_kind'] && true === $conversion_result['success'] && 0 === (int) $conversion_result['lock_timeout'] && false === $item_save_result['success'] && 'item_save' === $item_save_result['operation'] && 'free_library_item_storage_busy' === $item_save_result['error_code'] && '0' === $item_save_result['lock_result'] && 5 === (int) $item_save_result['lock_timeout'], 'Conversion-first race did not prove the real bounded writer wait and finite loser result.' );
					++$finite_native_waits;
				} else {
					editorial_rehearsal_assert( $actors[0]['wait_proved'] && 'held_owner_busy' === $actors[0]['contention_kind'] && true === $item_save_result['success'] && 0 === (int) $conversion_result['lock_timeout'] && false === $conversion_result['success'] && 'storage_lock' === $conversion_result['error_stage'] && 'not_committed' === $conversion_result['outcome'] && '0' === $conversion_result['lock_result'], 'Ordinary-first race did not prove native held-owner contention and finite conversion refusal.' );
					++$immediate_busy_proofs;
				}
				$postimage = $state( $id );
				if ( $conversion_first ) {
					$expected_youtube = 'apply' === $conversion_operation ? null : 'undefined';
					editorial_rehearsal_assert( $preimage['versions'] === $postimage['versions'] && $expected_youtube === $postimage['item']['youtube_id'] && (int) $postimage['item']['content_revision'] === $expected_revision + 1, 'Conversion winner changed retained versions or failed to persist its exact item projection.' );
					foreach ( $preimage['item'] as $field => $value ) {
						if ( in_array( $field, array( 'youtube_id', 'content_revision', 'date_modified' ), true ) ) {
							continue;
						}
						editorial_rehearsal_assert( $value === $postimage['item'][ $field ], 'Conversion winner changed unrelated item state.' );
					}
				} else {
					$expected_versions = $preimage['versions'];
					foreach ( $expected_versions as &$row ) {
						if ( $base_id === (int) $row['id'] ) {
							$row['version_role'] = 'dub';
							$row['is_primary']   = '0';
						} elseif ( $second_id === (int) $row['id'] ) {
							$row['version_role'] = 'main';
							$row['is_primary']   = '1';
						}
					}
					unset( $row );
					editorial_rehearsal_assert( $expected_versions === $postimage['versions'] && 'Canonical competing save' === $postimage['item']['title'] && null === $postimage['item']['youtube_id'] && (int) $postimage['item']['content_revision'] === $expected_revision + 1, 'Ordinary writer winner did not persist the exact canonical main selection.' );
					foreach ( $preimage['item'] as $field => $value ) {
						if ( in_array( $field, array( 'title', 'youtube_id', 'content_revision', 'date_modified', 'localization_source_hash' ), true ) ) {
							continue;
						}
						editorial_rehearsal_assert( $value === $postimage['item'][ $field ], 'Ordinary writer changed unrelated item field: ' . $field . '.' );
					}
				}
				$receipts_after_race = $receipt_state( $request );
				if ( 'apply' === $conversion_operation ) {
					editorial_rehearsal_assert( $conversion_first ? is_string( $receipts_after_race['receipt'] ) && null === $receipts_after_race['restore'] : null === $receipts_after_race['receipt'] && null === $receipts_after_race['restore'], 'Apply race created an unexpected immutable receipt.' );
				} else {
					editorial_rehearsal_assert( $receipts_before['receipt'] === $receipts_after_race['receipt'] && ( $conversion_first ? is_string( $receipts_after_race['restore'] ) : null === $receipts_after_race['restore'] ), 'Restore race rewrote its apply receipt or created an inverse without winning.' );
				}
				$digest = hash( 'sha256', wp_json_encode( $canonicalize( $request ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION ) );
				foreach ( array( 'receipt', 'restore' ) as $kind ) {
					if ( is_string( $receipts_after_race[ $kind ] ) ) {
						$receipts[] = 'free_library_youtube_conversion_' . $kind . '_v1_' . $digest;
					}
				}
				if ( $conversion_first ) {
					$previous_user = get_current_user_id();
					try {
						wp_set_current_user( $users['admin'] );
						$loser_retry = ( new Free_Library_Item_Write_Service() )->update_item( $id, $payload );
					} finally {
						wp_set_current_user( $previous_user );
					}
					editorial_rehearsal_assert( is_wp_error( $loser_retry ) && 'item_revision_conflict' === $loser_retry->get_error_code() && $postimage === $state( $id ) && $receipts_after_race === $receipt_state( $request ), 'Stale ordinary retry changed a conversion winner or its receipt.' );
					$replay = 'apply' === $conversion_operation ? Free_Library_YouTube_Conversion_Apply::apply( $request, $users['admin'] ) : Free_Library_YouTube_Conversion_Apply::restore( $request, $users['admin'] );
					editorial_rehearsal_assert( is_array( $replay ) && true === $replay['replay'] && $postimage === $state( $id ) && $receipts_after_race === $receipt_state( $request ), 'Winning conversion replay changed the exact postimage or immutable receipts.' );
				} else {
					$loser_retry = 'apply' === $conversion_operation ? Free_Library_YouTube_Conversion_Apply::apply( $request, $users['admin'] ) : Free_Library_YouTube_Conversion_Apply::restore( $request, $users['admin'] );
					$error_data  = is_wp_error( $loser_retry ) ? $loser_retry->get_error_data() : null;
					$stale_stage = 'apply' === $conversion_operation ? 'reproof' : 'restore_reproof';
					editorial_rehearsal_assert( is_wp_error( $loser_retry ) && is_array( $error_data ) && ( $error_data['stage'] ?? '' ) === $stale_stage && 'not_committed' === ( $error_data['outcome'] ?? '' ) && $postimage === $state( $id ) && $receipts_after_race === $receipt_state( $request ), 'Stale conversion retry changed an ordinary winner or its receipt.' );
				}
				++$ordinary_item_save_race_cases;
			}
		}
		$cases += $ordinary_item_save_race_cases;
		editorial_rehearsal_assert( 0 === $http_attempts, 'Selected conversion/item-save fixture attempted HTTP.' );

		return array(
			'cases'                         => $cases,
			'historical_receipt_cases'      => $historical_cases,
			'native_database'               => true,
			'atomic_batch'                  => true,
			'exact_retry'                   => true,
			'commit_response_recovery'      => true,
			'shared_lock_orders'            => 2,
			'reader_admission_cases'        => $reader_cases,
			'transport_registered'          => false,
			'restore_proved'                => true,
			'inverse_cases'                 => $restore_cases,
			'cache_completion_cases'        => $completion_cases,
			'projection_staging_cases'      => $stage_cases,
			'stage_inverse_race_orders'     => 2,
			'ordinary_item_save_race_cases' => $ordinary_item_save_race_cases,
			'finite_native_waits'           => $finite_native_waits,
			'immediate_busy_proofs'         => $immediate_busy_proofs,
			'http_attempts'                 => $http_attempts,
			'delivery_proved'               => false,
			'provider_io'                   => false,
		);
	} finally {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the original disposable fixture connection.
		$GLOBALS['wpdb'] = $original;
		remove_filter( 'pre_http_request', $deny_http, PHP_INT_MAX );
		remove_filter( 'upload_dir', $upload_filter, PHP_INT_MAX );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Empty exact owned scratch roots only; unexpected contents refuse cleanup.
		editorial_rehearsal_assert( rmdir( $storage_root . '/free-library' ) && rmdir( $storage_root ), 'Owned race storage cleanup failed.' );
		$inspect->close(); // Dispose the fixture-owned connection before reference cleanup; pending SQL cannot retain locks.
		foreach ( $subtitle_item_ids as $id ) {
			$hook = 'free_library_sync_youtube_subtitles_action';
			$args = array( $id, 0 );
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( $hook, $args, 'free-library' );
			}
			if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
				wp_clear_scheduled_hook( $hook, $args );
				editorial_rehearsal_assert( false === wp_next_scheduled( $hook, $args ), 'Owned subtitle event cleanup failed.' );
			}
		}
		foreach ( $reference_rows ?? array() as $reference ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact owned synthetic reference cleanup after refusal.
			$original->delete( $reference[0], $reference[1] );
		}
		foreach ( array_unique( $receipts ) as $name ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Dispose only exact receipt names created by this fixture.
			$original->delete( $original->options, array( 'option_name' => $name ) );
		}
		foreach ( $ids as $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Dispose only exact synthetic version owners.
			$original->delete( $versions, array( 'item_id' => $id ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Dispose only exact synthetic items.
			$original->delete( $items, array( 'id' => $id ) );
		}
	}
}
