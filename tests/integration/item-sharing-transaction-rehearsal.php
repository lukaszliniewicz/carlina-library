<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- This native fixture owns its runtime-declared wpdb observer.
/**
 * Native item-sharing transactions and explicit removal intent on disposable databases.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- This disposable native fixture must observe exact connection state and persisted rows without a cache.

/**
 * Exercise the registered REST controller and real WordPress sharing authority.
 *
 * The connection subclass observes native queries and injects only the selected
 * finite query failure. Healthy SQL, users and policy remain production code.
 * No claim is made about later connection replacement or uncertain completion.
 *
 * @param array<string,int> $users Existing disposable WordPress principals.
 * @return array Bounded measurements without fixture content or credentials.
 * @throws RuntimeException When a native assertion, cleanup or selected admission-query fault fails.
 * @throws Throwable When a checked native callback failure was caught during REST dispatch.
 */
function editorial_rehearsal_item_sharing_admission( array $users ): array {

	/** Observe native work and inject only a selected admission-query failure. */
	final class Editorial_Item_Sharing_Admission_DB extends wpdb {

		/**
		 * Transaction ownership statements attempted by the operation.
		 *
		 * @var string[]
		 */
		public array $controls = array();

		/**
		 * Product persistent statement attempts, including any unexpected repair.
		 *
		 * @var int
		 */
		public int $writes = 0;

		/**
		 * Autocommit reads attempted by admission.
		 *
		 * @var int
		 */
		public int $autocommit_reads = 0;

		/**
		 * Passive state-probe statements attempted by admission.
		 *
		 * @var int
		 */
		public int $probe_queries = 0;

		/**
		 * Attempts of only the two finite sharing-response SELECT statements.
		 *
		 * @var int
		 */
		public int $sharing_response_reads = 0;

		/**
		 * One callback after the exact quoted item-body read has captured its row.
		 *
		 * @var Closure|null
		 */
		public ?Closure $item_row_hook = null;

		/**
		 * Primary item UPDATE statements containing the title setter.
		 *
		 * @var int
		 */
		public int $item_title_writes = 0;

		/**
		 * Native item UPDATE statements assigning the token column.
		 *
		 * @var int
		 */
		public int $item_token_assignments = 0;

		/**
		 * One callback immediately before the selected exact locked item read.
		 *
		 * @var Closure|null
		 */
		public ?Closure $locked_item_hook = null;

		/**
		 * Exact item identity selected for the before-lock callback.
		 *
		 * @var int
		 */
		public int $locked_item_id = 0;

		/**
		 * Exact shared-owner locked item reads attempted.
		 *
		 * @var int
		 */
		public int $sharing_locked_reads = 0;

		/**
		 * One callback after the selected successful native token UPDATE.
		 *
		 * @var Closure|null
		 */
		public ?Closure $token_write_hook = null;

		/**
		 * First checked-hook failure, retained if production catches its throw.
		 *
		 * @var Throwable|null
		 */
		public ?Throwable $checked_hook_failure = null;

		/**
		 * Exact item identity selected for the after-write callback.
		 *
		 * @var int
		 */
		public int $token_write_id = 0;

		/**
		 * Exact shared-owner DELETE identities in native statement order.
		 *
		 * @var string[]
		 */
		public array $deleted_grant_ids = array();

		/**
		 * Additional native statement attempts owned only by the fixture hook.
		 *
		 * @var int
		 */
		public int $fixture_writes = 0;

		/**
		 * Attribute reentrant callback statements separately from product writes.
		 *
		 * @var bool
		 */
		private bool $fixture_write_active = false;

		/**
		 * Finite query-failure selector; empty means native behavior.
		 *
		 * @var string
		 */
		public string $fault = '';

		/**
		 * Number of selected query failures actually injected.
		 *
		 * @var int
		 */
		public int $fault_hits = 0;

		/** Reset observations after caller setup and before REST dispatch. */
		public function reset_observations(): void {
			$this->controls               = array();
			$this->writes                 = 0;
			$this->autocommit_reads       = 0;
			$this->probe_queries          = 0;
			$this->sharing_response_reads = 0;
			$this->item_title_writes      = 0;
			$this->item_token_assignments = 0;
			$this->fault_hits             = 0;
			$this->sharing_locked_reads   = 0;
			$this->deleted_grant_ids      = array();
			$this->fixture_writes         = 0;
			$this->checked_hook_failure   = null;
		}

		/**
		 * Return the captured native row after one exact body-hydration callback.
		 *
		 * @param string|null $query Native row query.
		 * @param string      $output Native output format.
		 * @param int         $y Row offset.
		 * @return object|array|null Original native row.
		 */
		public function get_row( $query = null, $output = OBJECT, $y = 0 ) {
			$row = parent::get_row( $query, $output, $y );
			if (
				null !== $this->item_row_hook
				&& OBJECT === $output && 0 === $y && is_string( $query )
				&& 1 === preg_match( '/^SELECT \* FROM `' . preg_quote( $this->prefix . 'free_library_items', '/' ) . '` WHERE id = [1-9][0-9]*$/D', $query )
			) {
				$hook                = $this->item_row_hook;
				$this->item_row_hook = null;
				$hook( $row );
			}
			return $row;
		}

		/**
		 * Run one before-lock callback only for the selected native owner read.
		 *
		 * @param string|null $query Native result query.
		 * @param string      $output Native output format.
		 * @return array|object|null Native results.
		 * @throws Throwable When the selected before-lock callback fails.
		 */
		public function get_results( $query = null, $output = OBJECT ) {
			if (
				ARRAY_A === $output && is_string( $query )
				&& 1 === preg_match( '/^SELECT \* FROM `' . preg_quote( $this->prefix . 'free_library_items', '/' ) . '` WHERE id = ([1-9][0-9]*) LIMIT 2 FOR UPDATE$/D', $query, $target )
			) {
				++$this->sharing_locked_reads;
				if ( null !== $this->locked_item_hook && $this->locked_item_id === (int) $target[1] ) {
					$hook                   = $this->locked_item_hook;
					$this->locked_item_hook = null;
					$this->locked_item_id   = 0;
					try {
						$hook();
					} catch ( Throwable $error ) {
						$this->checked_hook_failure ??= $error;
						throw $error;
					}
				}
			}
			return parent::get_results( $query, $output );
		}

		/**
		 * Preserve native query behavior except for the selected finite fault.
		 *
		 * @param string $query SQL statement.
		 * @return int|bool Native or explicitly injected result.
		 * @throws RuntimeException For the finite thrown-query case or a failed native grant precondition.
		 * @throws Throwable When the selected after-write callback fails.
		 */
		public function query( $query ) {
			$sql = trim( (string) $query );
			if ( 1 === preg_match( '/^UPDATE `' . preg_quote( $this->prefix . 'free_library_items', '/' ) . "` SET (.+) WHERE `id` = (?:[1-9][0-9]*|'[1-9][0-9]*')(?: AND .+)?$/Ds", $sql, $setters ) ) {
				if ( 1 === preg_match( '/(?:^|,\s*)`title`\s*=/', $setters[1] ) ) {
					++$this->item_title_writes;
				}
				if ( 1 === preg_match( '/(?:^|,\s*)`sharing_token`\s*=/', $setters[1] ) ) {
					++$this->item_token_assignments;
				}
			}
			$is_token_write = 1 === preg_match(
				'/^UPDATE `' . preg_quote( $this->prefix . 'free_library_items', '/' ) . "` SET sharing_token = (?:NULL|'[A-Za-z0-9_-]{32}'), date_modified = '[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}', content_revision = [1-9][0-9]* WHERE id = ([1-9][0-9]*) AND content_revision = [1-9][0-9]* AND CONNECTION_ID\\(\\) = [1-9][0-9]* AND @free_library_sharing_owner = '[a-f0-9]{32}'$/D",
				$sql,
				$token_target
			);
			if ( $is_token_write ) {
				++$this->item_token_assignments;
			}
			if ( 1 === preg_match( '/^DELETE FROM `' . preg_quote( $this->prefix . 'free_library_shared_access', '/' ) . "` WHERE id = ([1-9][0-9]*) AND entity_type = 'item' AND entity_id = [1-9][0-9]* AND user_id = [1-9][0-9]* AND CONNECTION_ID\\(\\) = [1-9][0-9]* AND @free_library_sharing_owner = '[a-f0-9]{32}'$/D", $sql, $deleted ) ) {
				$this->deleted_grant_ids[] = $deleted[1];
			}
			$response_item   = '/^SELECT visibility, sharing_token, content_revision FROM ' . preg_quote( $this->prefix . 'free_library_items', '/' ) . ' WHERE id = [1-9][0-9]*$/D';
			$response_grants = '/^SELECT user_id FROM ' . preg_quote( $this->prefix . 'free_library_shared_access', '/' ) . " WHERE entity_type = 'item' AND entity_id = [1-9][0-9]*$/D";
			if ( 1 === preg_match( $response_item, $sql ) || 1 === preg_match( $response_grants, $sql ) ) {
				++$this->sharing_response_reads;
			}
			if ( preg_match( '/^(START TRANSACTION|BEGIN|COMMIT|ROLLBACK)\b/i', $sql ) ) {
				$this->controls[] = $sql;
			}
			if ( preg_match( '/^(INSERT|REPLACE|UPDATE|DELETE|ALTER|CREATE|DROP|TRUNCATE)\b/i', $sql ) ) {
				if ( $this->fixture_write_active ) {
					++$this->fixture_writes;
				} else {
					++$this->writes;
				}
			}
			$is_autocommit = 'SELECT @@SESSION.autocommit' === $sql;
			$is_savepoint  = str_starts_with( $sql, 'SAVEPOINT free_library_command_guard_' );
			$is_probe      = $is_savepoint || str_starts_with( $sql, 'RELEASE SAVEPOINT free_library_command_guard_' ) || 'SHOW ERRORS LIMIT 1' === $sql;
			if ( $is_autocommit ) {
				++$this->autocommit_reads;
			}
			if ( $is_probe ) {
				++$this->probe_queries;
			}
			if ( $is_autocommit && 'autocommit_throw' === $this->fault ) {
				++$this->fault_hits;
				throw new RuntimeException( 'Synthetic admission query exception.' );
			}
			if ( ( $is_autocommit && 'autocommit_false' === $this->fault ) || ( $is_savepoint && 'savepoint_false' === $this->fault ) || ( 'SHOW ERRORS LIMIT 1' === $sql && 'probe_diagnostic_false' === $this->fault ) ) {
				++$this->fault_hits;
				$this->flush();
				$this->last_error = 'Synthetic admission query failure.';
				return false;
			}
			$result = parent::query( $query );
			if ( $is_token_write && null !== $this->token_write_hook && $this->token_write_id === (int) $token_target[1] ) {
				editorial_rehearsal_assert( 1 === $result && '' === $this->last_error, 'Sharing postimage fault did not follow one successful native token UPDATE.' );
				$hook                       = $this->token_write_hook;
				$this->token_write_hook     = null;
				$this->token_write_id       = 0;
				$this->fixture_write_active = true;
				try {
					$hook();
				} catch ( Throwable $error ) {
					$this->checked_hook_failure ??= $error;
					throw $error;
				} finally {
					$this->fixture_write_active = false;
				}
			}
			if (
				'grant_after_write' === $this->fault
				&& 0 === $this->fault_hits
				&& 1 === preg_match( '/^INSERT INTO `?' . preg_quote( $this->prefix . 'free_library_shared_access', '/' ) . '`?(?=\s|\()/i', $sql )
			) {
				editorial_rehearsal_assert( 1 === $result && '' === $this->last_error, 'Sharing completion grant fault did not follow one successful native INSERT.' );
				++$this->fault_hits;
				$this->last_error = 'Synthetic failure after native sharing grant INSERT.';
				return false;
			}
			if ( $is_autocommit && 'autocommit_diagnostic' === $this->fault ) {
				++$this->fault_hits;
				$this->last_error = 'Synthetic admission diagnostic after native result.';
			}
			return $result;
		}
	}

	global $wpdb;
	$original      = $wpdb;
	$previous_user = get_current_user_id();
	$items         = editorial_rehearsal_table( 'items' );
	$grants        = editorial_rehearsal_table( 'shared_access' );
	$notifications = editorial_rehearsal_table( 'share_notifications' );
	$results       = array();
	$server        = rest_get_server();
	$namespace     = Free_Library_REST_API::instance()->get_namespace();

	editorial_rehearsal_assert( class_exists( Free_Library_Public_Cache_Completion::class ), 'Sharing issuance requires the ordinary plugin bootstrap to load cache completion.' );
	editorial_rehearsal_assert( '1' === $original->get_var( 'SELECT @@SESSION.autocommit' ) && '' === $original->last_error && false === Free_Library_Transaction_State::is_active( $original ), 'Sharing fixture observer must start idle with autocommit.' );
	editorial_rehearsal_assert( get_userdata( $users['owner'] ) instanceof WP_User && get_userdata( $users['generic'] ) instanceof WP_User && get_userdata( $users['race'] ) instanceof WP_User, 'Sharing fixture requires real WordPress principals.' );
	wp_set_current_user( $users['owner'] );

	$connect                  = static function () use ( $original ): Editorial_Item_Sharing_Admission_DB {
		$db = new Editorial_Item_Sharing_Admission_DB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$db->set_prefix( $original->prefix );
		$db->suppress_errors( true );
		editorial_rehearsal_assert( '1' === $db->get_var( 'SELECT @@SESSION.autocommit' ) && '' === $db->last_error && false === Free_Library_Transaction_State::is_active( $db ), 'Sharing native connection did not start in idle autocommit.' );
		$db->reset_observations();
		return $db;
	};
	$snapshot                 = static function ( wpdb $connection ) use ( $items, $grants, $notifications ): array {
		$state = array();
		foreach ( array( $items, $grants, $notifications ) as $table ) {
			$rows = $connection->get_results( $connection->prepare( 'SELECT * FROM %i ORDER BY id ASC LIMIT 129', $table ), ARRAY_A );
			editorial_rehearsal_assert( is_array( $rows ) && count( $rows ) <= 128 && '' === $connection->last_error, 'Sharing fixture bounded exact-row census failed.' );
			$state[ $table ] = $rows;
		}
		return $state;
	};
	$seed                     = static function ( bool $with_token = false ) use ( $original, $items, $grants, $users ): int {
		$timestamp = '2026-09-12 12:00:00';
		editorial_rehearsal_assert(
			1 === $original->insert(
				$items,
				array(
					'title'            => 'Synthetic sharing admission item',
					'slug'             => 'sharing-admission-' . bin2hex( random_bytes( 8 ) ),
					'author_id'        => $users['owner'],
					'status'           => 'private',
					'visibility'       => 'private',
					'content_revision' => 9,
					'date_created'     => $timestamp,
					'date_modified'    => $timestamp,
					'sharing_token'    => $with_token ? bin2hex( random_bytes( 16 ) ) : null,
					'extra_data'       => '{}',
				)
			) && '' === $original->last_error,
			'Sharing canonical item seed failed.'
		);
		$item_id = (int) $original->insert_id;
		editorial_rehearsal_assert(
			$item_id > 0 && 1 === $original->insert(
				$grants,
				array(
					'entity_type' => 'item',
					'entity_id'   => $item_id,
					'user_id'     => $users['race'],
					'date_shared' => $timestamp,
				)
			) && '' === $original->last_error,
			'Sharing existing grant seed failed.'
		);
		editorial_rehearsal_assert( true === free_library_user_can_share_item( $item_id ), 'Real sharing authority refused its ordinary owner fixture.' );
		return $item_id;
	};
	$dispatch                 = static function ( int $item_id, array $params, string $method = 'POST', bool $query_params = false ) use ( $server, $namespace ): WP_REST_Response {
		$request = new WP_REST_Request( $method, '/' . $namespace . '/items/' . $item_id . '/share' );
		if ( $query_params ) {
			$request->set_query_params( $params );
		} else {
			$request->set_body_params( $params );
		}
		$connection = $GLOBALS['wpdb'] ?? null;
		$response   = $server->dispatch( $request );
		if ( $connection instanceof Editorial_Item_Sharing_Admission_DB && null !== $connection->checked_hook_failure ) {
			throw $connection->checked_hook_failure;
		}
		return $response;
	};
	$dispatch_item_form       = static function ( int $item_id, array $params ) use ( $server, $namespace ): WP_REST_Response {
		$request = new WP_REST_Request( 0 < $item_id ? 'PUT' : 'POST', '/' . $namespace . '/items' . ( 0 < $item_id ? '/' . $item_id : '' ) );
		$body    = wp_json_encode( $params );
		editorial_rehearsal_assert( is_string( $body ), 'Token input refusal fixture could not encode its finite request.' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( $body );
		return $server->dispatch( $request );
	};
	$assert_refused           = static function ( WP_REST_Response $response, Editorial_Item_Sharing_Admission_DB $db ): void {
		$data = $response->get_data();
		editorial_rehearsal_assert( 500 === $response->get_status() && is_array( $data ) && 'db_error' === ( $data['code'] ?? null ) && 500 === ( $data['data']['status'] ?? null ), 'Sharing admission did not return its generic database failure.' );
		editorial_rehearsal_assert( array() === $db->controls && 0 === $db->writes, 'Refused sharing attempted transaction ownership or a persistent write.' );
	};
	$close                    = static function ( Editorial_Item_Sharing_Admission_DB $db ) use ( $original ): void {
		$db->fault            = '';
		$db->item_row_hook    = null;
		$db->locked_item_hook = null;
		$db->locked_item_id   = 0;
		$db->token_write_hook = null;
		$db->token_write_id   = 0;
		try {
			editorial_rehearsal_assert( false !== $db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ) && '' === $db->last_error, 'Sharing fixture cleanup rollback failed.' );
			editorial_rehearsal_assert( false !== $db->query( 'SET SESSION autocommit = 1' ) && '' === $db->last_error && false === Free_Library_Transaction_State::is_active( $db ), 'Sharing fixture cleanup did not restore idle autocommit.' );
		} finally {
			$db->close();
			$GLOBALS['wpdb'] = $original; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the exact original connection after this isolated native case.
		}
	};
	$read_mode                = static function ( wpdb $db ): int {
		$mode = $db->get_var( 'SELECT @@session.completion_type' );
		editorial_rehearsal_assert( '' === $db->last_error && in_array( $mode, array( 0, 1, 2, '0', '1', '2', 'NO_CHAIN', 'CHAIN', 'RELEASE' ), true ), 'Sharing completion mode is unavailable or outside the admitted native representations.' );
		return match ( $mode ) {
			0, '0', 'NO_CHAIN' => 0,
			1, '1', 'CHAIN' => 1,
			2, '2', 'RELEASE' => 2,
		};
	};
	$set_mode                 = static function ( wpdb $db, int $mode ) use ( $read_mode ): void {
		editorial_rehearsal_assert( in_array( $mode, array( 0, 1, 2 ), true ), 'Sharing completion fixture requested an unsupported session mode.' );
		$query = $db->prepare( 'SET SESSION completion_type = %d', $mode );
		editorial_rehearsal_assert( is_string( $query ) && false !== $db->query( $query ) && '' === $db->last_error && $read_mode( $db ) === $mode, 'Sharing completion session mode could not be set and verified.' );
	};
	$read_id                  = static function ( wpdb $db ): string {
		$id = $db->get_var( 'SELECT CONNECTION_ID()' );
		editorial_rehearsal_assert( '' === $db->last_error && ( is_int( $id ) || is_string( $id ) ) && 1 === preg_match( '/^[1-9][0-9]*$/', (string) $id ), 'Sharing completion native connection identity is unavailable.' );
		return (string) $id;
	};
	$read_cache               = static function ( wpdb $db ): string {
		$value = $db->get_var( $db->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $db->options, 'free_library_public_cache_version' ) );
		editorial_rehearsal_assert( '' === $db->last_error && is_string( $value ) && '' !== $value, 'Sharing completion native cache version is unavailable.' );
		return $value;
	};
	$expected_notification    = static function ( array $after, array $grant, string $utc_before, string $utc_after ) use ( $notifications, $users ): array {
		$events = array_values( array_filter( $after[ $notifications ], static fn( array $row ): bool => $row['id'] === $grant['id'] ) );
		editorial_rehearsal_assert( 1 === count( $events ) && is_string( $events[0]['created_at'] ) && 1 === preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $events[0]['created_at'] ) && $events[0]['created_at'] >= $utc_before && $events[0]['created_at'] <= $utc_after, 'Sharing persistence did not add exactly the new grant notification in its bounded UTC time window.' );
		return array(
			'id'              => $grant['id'],
			'sender_id'       => (string) $users['owner'],
			'created_at'      => $events[0]['created_at'],
			'state'           => 'pending',
			'attempts'        => '0',
			'next_attempt_at' => $events[0]['created_at'],
			'lease_token'     => null,
			'lease_until'     => null,
			'email_status'    => 'pending',
			'in_app_status'   => 'pending',
			'push_status'     => 'pending',
		);
	};
	$assert_committed_sharing = static function ( array $before, array $after, wpdb $connection, int $item_id, string $time_before, string $time_after, string $utc_before, string $utc_after ) use ( $items, $grants, $notifications, $users, $snapshot, $expected_notification ): string {
		$stored = array_values( array_filter( $after[ $items ], static fn( array $row ): bool => $item_id === (int) $row['id'] ) )[0];
		editorial_rehearsal_assert( is_string( $stored['sharing_token'] ) && 1 === preg_match( '/^[A-Za-z0-9_-]{32}$/D', $stored['sharing_token'] ) && $stored['date_modified'] >= $time_before && $stored['date_modified'] <= $time_after, 'Sharing persistence did not retain its generated token and bounded modification time.' );
		$expected = $before;
		foreach ( $expected[ $items ] as &$row ) {
			if ( $item_id === (int) $row['id'] ) {
				$row['sharing_token']    = $stored['sharing_token'];
				$row['content_revision'] = (string) ( (int) $row['content_revision'] + 1 );
				$row['date_modified']    = $stored['date_modified'];
			}
		}
		unset( $row );
		$added = array_values( array_filter( $after[ $grants ], static fn( array $row ): bool => ! in_array( $row['id'], array_column( $before[ $grants ], 'id' ), true ) ) );
		editorial_rehearsal_assert( 1 === count( $added ) && 'item' === $added[0]['entity_type'] && $item_id === (int) $added[0]['entity_id'] && $users['generic'] === (int) $added[0]['user_id'] && $added[0]['date_shared'] >= $time_before && $added[0]['date_shared'] <= $time_after, 'Sharing persistence did not add exactly the missing recipient grant.' );
		$expected[ $grants ][]        = $added[0];
		$expected[ $notifications ][] = $expected_notification( $after, $added[0], $utc_before, $utc_after );
		editorial_rehearsal_assert( $expected === $after && $expected === $snapshot( $connection ), 'Sharing persistence changed an unrelated raw item/grant field or differed between observer and writer.' );
		return $stored['sharing_token'];
	};
	$profiles                 = array(
		'token_only' => array( 'create_token' => true ),
		'grant_only' => array( 'user_ids' => array( $users['generic'], $users['generic'] ) ),
		'combined'   => array(
			'create_token' => true,
			'user_ids'     => array( $users['generic'] ),
		),
	);

	$checked_results          = array();
	$token_isolation_results  = array();
	$token_cache_results      = array();
	$token_cache_filter       = null;
	$completion_results       = array();
	$completion_http_attempts = 0;
	$completion_http_denial   = null;
	$intent_results           = array();
	$intent_http_attempts     = 0;
	$intent_http_denial       = null;
	$canonical_token_inputs   = editorial_rehearsal_item_token_inputs( $users );
	$password_hook_calls      = 0;
	$password_hook            = static function () use ( &$password_hook_calls ): void {
		++$password_hook_calls;
		throw new RuntimeException( 'Account-password filters must not issue sharing secrets.' );
	};
	add_filter( 'random_password', $password_hook );
	try {
		foreach ( $profiles as $profile => $params ) {
			$item_id         = $seed();
			$before          = $snapshot( $original );
			$db              = $connect();
			$GLOBALS['wpdb'] = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Dispatch actual production code on this owned native fixture connection.
			try {
				$utc_before  = gmdate( 'Y-m-d H:i:s' );
				$time_before = current_time( 'mysql' );
				$response    = $dispatch( $item_id, $params );
				$time_after  = current_time( 'mysql' );
				$utc_after   = gmdate( 'Y-m-d H:i:s' );
				$data        = $response->get_data();
				editorial_rehearsal_assert( 200 === $response->get_status() && is_array( $data ) && 'private' === ( $data['visibility'] ?? null ), 'Healthy sharing [' . $profile . '] returned HTTP ' . $response->get_status() . ' instead of the private item.' );
				editorial_rehearsal_assert( array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $db->controls && false === Free_Library_Transaction_State::is_active( $db ), 'Healthy sharing did not own and finish exactly one native transaction.' );
				$after    = $snapshot( $original );
				$expected = $before;
				foreach ( $expected[ $items ] as &$row ) {
					if ( $item_id !== (int) $row['id'] ) {
						continue;
					}
					if ( ! empty( $params['create_token'] ) ) {
						$stored = array_values( array_filter( $after[ $items ], static fn( array $candidate ): bool => $item_id === (int) $candidate['id'] ) )[0];
						editorial_rehearsal_assert( is_string( $data['sharing_token'] ?? null ) && 1 === preg_match( '/^[A-Za-z0-9_-]{32}$/D', $data['sharing_token'] ) && $stored['sharing_token'] === $data['sharing_token'] && $stored['date_modified'] >= $time_before && $stored['date_modified'] <= $time_after, 'Healthy sharing did not persist the exact generated token and modification time.' );
						$row['sharing_token']    = $data['sharing_token'];
						$row['content_revision'] = (string) ( (int) $row['content_revision'] + 1 );
						$row['date_modified']    = $stored['date_modified'];
					} else {
						editorial_rehearsal_assert( array_key_exists( 'sharing_token', $data ) && null === $data['sharing_token'], 'Named sharing unexpectedly created a token.' );
					}
				}
				unset( $row );
				$expected_users = array( $users['race'] );
				if ( ! empty( $params['user_ids'] ) ) {
					$added = array_values( array_filter( $after[ $grants ], static fn( array $row ): bool => ! in_array( $row['id'], array_column( $before[ $grants ], 'id' ), true ) ) );
					editorial_rehearsal_assert( 1 === count( $added ) && 'item' === $added[0]['entity_type'] && $item_id === (int) $added[0]['entity_id'] && $users['generic'] === (int) $added[0]['user_id'] && $added[0]['date_shared'] >= $time_before && $added[0]['date_shared'] <= $time_after, 'Healthy sharing did not add exactly the normalized named grant.' );
					$expected[ $grants ][]        = $added[0];
					$expected[ $notifications ][] = $expected_notification( $after, $added[0], $utc_before, $utc_after );
					$expected_users[]             = $users['generic'];
				}
				$actual_users = array_map( 'intval', array_column( $data['shared_users'] ?? array(), 'id' ) );
				sort( $expected_users );
				sort( $actual_users );
				editorial_rehearsal_assert( $expected === $after && $expected_users === $actual_users, 'Healthy sharing changed an unrelated item/grant field or returned different recipients.' );
				$results[ 'healthy_' . $profile ] = true;

				$db->reset_observations();
				$repeat = $dispatch( $item_id, $params );
				editorial_rehearsal_assert( 200 === $repeat->get_status() && $data === $repeat->get_data() && $after === $snapshot( $original ) && 0 === $db->writes && array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $db->controls && false === Free_Library_Transaction_State::is_active( $db ), 'Repeated create/grant sharing changed its existing token, revision or grant.' );
				$results[ 'idempotent_' . $profile ] = true;
			} finally {
				$close( $db );
			}
		}

		foreach ( $profiles as $profile => $params ) {
			foreach ( array( 'borrowed', 'autocommit_zero' ) as $mode ) {
				$item_id         = $seed();
				$before          = $snapshot( $original );
				$db              = $connect();
				$GLOBALS['wpdb'] = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Dispatch actual production code on this owned native fixture connection.
				try {
					$control = 'borrowed' === $mode ? 'START TRANSACTION' : 'SET SESSION autocommit = 0';
					editorial_rehearsal_assert( false !== $db->query( $control ) && '' === $db->last_error, 'Sharing fixture caller scope could not start.' );
					editorial_rehearsal_assert( 1 === $db->update( $items, array( 'description' => 'Synthetic foreign pending work' ), array( 'id' => $item_id ) ) && '' === $db->last_error && true === Free_Library_Transaction_State::is_active( $db ), 'Sharing fixture foreign pending update is not active.' );
					$pending = $snapshot( $db );
					editorial_rehearsal_assert( $before !== $pending && $before === $snapshot( $original ), 'Sharing fixture foreign work was committed before the operation.' );
					$db->reset_observations();
					$assert_refused( $dispatch( $item_id, $params ), $db );
					editorial_rehearsal_assert( 'autocommit_zero' !== $mode || 0 === $db->probe_queries, 'Autocommit-disabled sharing reached the transaction-state probe.' );
					editorial_rehearsal_assert( 1 === $db->autocommit_reads && $pending === $snapshot( $db ) && $before === $snapshot( $original ) && true === Free_Library_Transaction_State::is_active( $db ), 'Refused sharing lost, committed or changed caller-owned pending work.' );
					if ( 'autocommit_zero' === $mode ) {
						editorial_rehearsal_assert( '0' === $db->get_var( 'SELECT @@SESSION.autocommit' ) && '' === $db->last_error, 'Refused sharing changed caller autocommit.' );
					}
					editorial_rehearsal_assert( false !== $db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ) && '' === $db->last_error && false !== $db->query( 'SET SESSION autocommit = 1' ) && '' === $db->last_error && false === Free_Library_Transaction_State::is_active( $db ) && $before === $snapshot( $db ) && $before === $snapshot( $original ), 'Explicit caller rollback did not restore the exact item/grant preimage.' );
					$results[ $mode . '_' . $profile ] = true;
				} finally {
					$close( $db );
				}
			}
		}

		foreach ( $profiles as $profile => $params ) {
			foreach ( array( 'autocommit_false', 'autocommit_diagnostic', 'autocommit_throw', 'savepoint_false', 'probe_diagnostic_false' ) as $fault ) {
				$item_id         = $seed();
				$before          = $snapshot( $original );
				$db              = $connect();
				$GLOBALS['wpdb'] = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Dispatch actual production code on this owned native fixture connection.
				try {
					$db->fault = $fault;
					$assert_refused( $dispatch( $item_id, $params ), $db );
					editorial_rehearsal_assert( $db->fault_hits > 0 && 1 === $db->autocommit_reads, 'Sharing admission query fault did not reach its selected native boundary.' );
					$db->fault = '';
					editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $db ) && $before === $snapshot( $db ) && $before === $snapshot( $original ), 'Uncertain sharing admission changed native state or an exact item/grant preimage.' );
					$results[ $fault . '_' . $profile ] = true;
				} finally {
					$close( $db );
				}
			}
		}

		foreach ( array( 'GET', 'POST' ) as $method ) {
			$item_id         = $seed( true );
			$before          = $snapshot( $original );
			$db              = $connect();
			$GLOBALS['wpdb'] = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Dispatch actual production code on this owned native fixture connection.
			try {
				editorial_rehearsal_assert( false !== $db->query( 'START TRANSACTION' ) && 1 === $db->update( $items, array( 'description' => 'Synthetic read caller pending work' ), array( 'id' => $item_id ) ) && '' === $db->last_error && true === Free_Library_Transaction_State::is_active( $db ), 'Sharing read fixture could not retain caller pending work.' );
				$pending = $snapshot( $db );
				$db->reset_observations();
				$response = $dispatch( $item_id, array(), $method );
				$data     = $response->get_data();
				$stored   = array_values( array_filter( $before[ $items ], static fn( array $row ): bool => $item_id === (int) $row['id'] ) )[0];
				editorial_rehearsal_assert( 200 === $response->get_status() && is_array( $data ) && 'private' === ( $data['visibility'] ?? null ) && ( $data['sharing_token'] ?? null ) === $stored['sharing_token'] && array( $users['race'] ) === array_map( 'intval', array_column( $data['shared_users'] ?? array(), 'id' ) ), 'Sharing read did not return its exact existing token and grant.' );
				editorial_rehearsal_assert( array() === $db->controls && 0 === $db->writes && 0 === $db->autocommit_reads && 0 === $db->probe_queries, 'Sharing read attempted admission, transaction ownership or repair writes.' );
				editorial_rehearsal_assert( $pending === $snapshot( $db ) && $before === $snapshot( $original ) && true === Free_Library_Transaction_State::is_active( $db ), 'Sharing read changed or committed caller-owned pending work.' );
				editorial_rehearsal_assert( false !== $db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ) && '' === $db->last_error && false === Free_Library_Transaction_State::is_active( $db ) && $before === $snapshot( $db ) && $before === $snapshot( $original ), 'Sharing read caller rollback did not restore its exact preimage.' );
				$results[ 'borrowed_read_' . strtolower( $method ) ] = true;
			} finally {
				$close( $db );
			}
		}
		$writer     = new Free_Library_Item_Write_Service();
		$private_id = $writer->create_item(
			array(
				'title'      => 'Synthetic native private default',
				'status'     => 'private',
				'visibility' => 'private',
			)
		);
		editorial_rehearsal_assert( is_int( $private_id ) && $private_id > 0, 'Native private item creation failed.' );
		$private_row = editorial_rehearsal_row( $items, $private_id );
		editorial_rehearsal_assert( $users['owner'] === (int) $private_row['author_id'] && null === $private_row['sharing_token'], 'Private item creation omitted its owner or issued a link that nobody asked for.' );
		$results['private_item_default'] = true;
		// A work from before links had a name and an end may still have such a link.
		editorial_rehearsal_assert( 1 === $GLOBALS['wpdb']->update( $items, array( 'sharing_token' => str_repeat( 'earlier-', 4 ) ), array( 'id' => $private_id ) ), 'The earlier link could not be put in place.' );
		$revoked = $dispatch( $private_id, array( 'revoke_token' => true ) );
		editorial_rehearsal_assert( 200 === $revoked->get_status() && null === editorial_rehearsal_row( $items, $private_id )['sharing_token'], 'Native private item revocation failed.' );
		editorial_rehearsal_assert( $private_id === $writer->update_item( $private_id, array( 'title' => 'Ordinary native edit after revocation' ) ), 'The ordinary native item edit failed.' );
		$edited_row = editorial_rehearsal_row( $items, $private_id );
		editorial_rehearsal_assert( 'Ordinary native edit after revocation' === $edited_row['title'] && null === $edited_row['sharing_token'], 'An ordinary native item edit failed to save or recreated its revoked link.' );
		$results['revocation_survives_item_edit'] = true;

		$profile_request = new WP_REST_Request( 'POST', '/' . $namespace . '/users/me/settings' );
		$profile_request->set_body_params( array( 'profile_visibility' => 'private' ) );
		editorial_rehearsal_assert( '' === get_user_meta( $users['owner'], '_free_library_profile_sharing_token', true ), 'Native profile fixture unexpectedly already has a token.' );
		$profile      = $server->dispatch( $profile_request );
		$profile_data = $profile->get_data();
		editorial_rehearsal_assert( 200 === $profile->get_status() && is_array( $profile_data ) && '' === get_user_meta( $users['owner'], '_free_library_profile_sharing_token', true ), 'A private profile failed to save or issued a link that nobody asked for.' );
		$results['private_profile_default'] = true;
		editorial_rehearsal_assert( false !== update_user_meta( $users['owner'], '_free_library_profile_sharing_token', 'synthetic-old-profile-secret' ) && 'synthetic-old-profile-secret' === get_user_meta( $users['owner'], '_free_library_profile_sharing_token', true ), 'The legacy profile fixture token was not seeded.' );
		$profile = $server->dispatch( $profile_request );
		editorial_rehearsal_assert( 200 === $profile->get_status() && 'synthetic-old-profile-secret' === get_user_meta( $users['owner'], '_free_library_profile_sharing_token', true ), 'A native profile update replaced its existing legacy token.' );
		$results['existing_profile_token_retained'] = true;

		$collection_request = new WP_REST_Request( 'POST', '/' . $namespace . '/collections' );
		$collection_request->set_body_params(
			array(
				'title'      => 'Synthetic native private collection',
				'visibility' => 'private',
			)
		);
		$collection      = $server->dispatch( $collection_request );
		$collection_data = (array) $collection->get_data();
		$collection_id   = (int) ( $collection_data['id'] ?? 0 );
		editorial_rehearsal_assert( 201 === $collection->get_status() && $collection_id > 0 && null === ( $collection_data['sharing_token'] ?? null ) && null === editorial_rehearsal_row( editorial_rehearsal_table( 'collections' ), $collection_id )['sharing_token'], 'Native private collection creation failed or issued a link that nobody asked for.' );
		$results['private_collection_default'] = true;
		$rotate_request                        = new WP_REST_Request( 'POST', '/' . $namespace . '/collections/' . $collection_id . '/share' );
		$rotate_request->set_body_params( array( 'rotate_token' => true ) );
		$rotated      = $server->dispatch( $rotate_request );
		$rotated_data = (array) $rotated->get_data();
		editorial_rehearsal_assert( 200 === $rotated->get_status() && 1 === preg_match( '/^[A-Za-z0-9_-]{32}$/D', $rotated_data['sharing_token'] ?? '' ) && editorial_rehearsal_row( editorial_rehearsal_table( 'collections' ), $collection_id )['sharing_token'] === $rotated_data['sharing_token'], 'Native collection token rotation failed.' );
		$results['collection_rotation'] = true;

		$intent_http_denial = static function () use ( &$intent_http_attempts ) {
			++$intent_http_attempts;
			return new WP_Error( 'item_unshare_fixture_http_disabled', 'External HTTP is outside item unshare intent proof.' );
		};
		add_filter( 'pre_http_request', $intent_http_denial, PHP_INT_MAX, 3 );
		$unrelated_item_id = $seed( true );
		foreach (
			array(
				array(
					'entity_type' => 'item',
					'entity_id'   => $unrelated_item_id,
				),
				array(
					'entity_type' => 'collection',
					'entity_id'   => $collection_id,
				),
			) as $unrelated_grant
		) {
			editorial_rehearsal_assert(
				1 === $original->insert(
					$grants,
					array_merge(
						$unrelated_grant,
						array(
							'user_id'     => $users['generic'],
							'date_shared' => '2026-09-12 12:00:00',
						)
					)
				) && '' === $original->last_error,
				'Unshare intent unrelated grant seed failed.'
			);
		}
		$intent_cases = array(
			'omitted'                => array(
				'params' => array(),
				'status' => 410,
				'code'   => 'item_unshare_intent_required',
			),
			'zero_user'              => array(
				'params' => array( 'user_id' => 0 ),
				'status' => 400,
				'code'   => 'bad_request',
			),
			'array_user'             => array(
				'params' => array( 'user_id' => array( $users['generic'] ) ),
				'status' => 400,
				'code'   => 'bad_request',
			),
			'string_bulk'            => array(
				'params' => array( 'all_users' => 'true' ),
				'status' => 400,
				'code'   => 'bad_request',
			),
			'conflicting'            => array(
				'params' => array(
					'user_id'   => $users['generic'],
					'all_users' => true,
				),
				'status' => 400,
				'code'   => 'bad_request',
			),
			'named_query'            => array(
				'params' => array( 'user_id' => (string) $users['generic'] ),
				'status' => 200,
				'query'  => true,
			),
			'explicit_bulk_body'     => array(
				'params' => array( 'all_users' => true ),
				'status' => 200,
			),
			'unauthorized_malformed' => array(
				'params'       => array( 'user_id' => array( $users['generic'] ) ),
				'status'       => 403,
				'code'         => 'rest_forbidden',
				'unauthorized' => true,
			),
		);
		foreach ( $intent_cases as $intent_case => $expectation ) {
			$item_id = $seed( true );
			if ( 200 === $expectation['status'] ) {
				editorial_rehearsal_assert(
					1 === $original->insert(
						$grants,
						array(
							'entity_type' => 'item',
							'entity_id'   => $item_id,
							'user_id'     => $users['generic'],
							'date_shared' => '2026-09-12 12:00:00',
						)
					) && '' === $original->last_error,
					'Unshare intent second target recipient seed failed.'
				);
			}
			$before = $snapshot( $original );
			$db     = $connect();
			try {
				if ( ! empty( $expectation['unauthorized'] ) ) {
					wp_set_current_user( $users['generic'] );
					editorial_rehearsal_assert( false === free_library_user_can_share_item( $item_id ), 'Unshare intent unauthorized principal unexpectedly has sharing authority.' );
				}
				$GLOBALS['wpdb'] = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Dispatch actual DELETE normalization and permission checks on this owned native connection.
				$db->reset_observations();
				$suppression_before = $db->suppress_errors;
				$case_connection_id = $read_id( $db );
				$cache_before       = $read_cache( $original );
				$response           = $dispatch( $item_id, $expectation['params'], 'DELETE', ! empty( $expectation['query'] ) );
				$data               = $response->get_data();
				editorial_rehearsal_assert( $expectation['status'] === $response->get_status() && is_array( $data ), 'Unshare intent returned an unexpected finite response.' );
				editorial_rehearsal_assert( $suppression_before === $db->suppress_errors && $read_id( $db ) === $case_connection_id, 'Unshare intent changed suppression or its native connection.' );
				$removed_ids = array();
				if ( 200 !== $expectation['status'] ) {
					editorial_rehearsal_assert( array() === $db->controls && 0 === $db->autocommit_reads && 0 === $db->probe_queries, 'Unshare intent refusal introduced transaction admission/control.' );
					editorial_rehearsal_assert( ( $data['code'] ?? null ) === $expectation['code'] && ( $data['data']['status'] ?? null ) === $expectation['status'] && 0 === $db->writes, 'Unshare intent refusal changed its finite code/status or attempted a write.' );
					editorial_rehearsal_assert( $before === $snapshot( $db ) && $before === $snapshot( $original ), 'Unshare intent refusal changed exact item/grant preimages.' );
				} else {
					$remove_all           = true === ( $expectation['params']['all_users'] ?? false );
					$removed              = array_values(
						array_filter(
							$before[ $grants ],
							static fn( array $row ): bool => 'item' === $row['entity_type'] && $item_id === (int) $row['entity_id'] && ( $remove_all || $users['generic'] === (int) $row['user_id'] )
						)
					);
					$removed_ids          = array_column( $removed, 'id' );
					$expected             = $before;
					$expected[ $grants ]  = array_values( array_filter( $before[ $grants ], static fn( array $row ): bool => ! in_array( $row['id'], $removed_ids, true ) ) );
					$actual_deleted_ids   = $db->deleted_grant_ids;
					$expected_deleted_ids = $removed_ids;
					sort( $actual_deleted_ids, SORT_NUMERIC );
					sort( $expected_deleted_ids, SORT_NUMERIC );
					editorial_rehearsal_assert( ( $remove_all ? 2 : 1 ) === count( $removed_ids ) && count( $removed_ids ) === $db->writes && $expected_deleted_ids === $actual_deleted_ids && $expected === $snapshot( $db ) && $expected === $snapshot( $original ), 'Unshare intent removed different grant IDs or changed an item/token/revision or unrelated grant.' );
					editorial_rehearsal_assert( array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $db->controls && 2 === $db->autocommit_reads && $db->probe_queries > 0 && false === Free_Library_Transaction_State::is_active( $db ), 'Successful unshare did not admit and finish exactly one owned native transaction.' );
					editorial_rehearsal_assert( $cache_before === $read_cache( $original ) && $cache_before === $read_cache( $db ), 'Invitation removal changed the native cache version.' );
					$stored         = array_values( array_filter( $before[ $items ], static fn( array $row ): bool => $item_id === (int) $row['id'] ) )[0];
					$expected_users = $remove_all ? array() : array( $users['race'] );
					editorial_rehearsal_assert( ( $data['visibility'] ?? null ) === $stored['visibility'] && ( $data['sharing_token'] ?? null ) === $stored['sharing_token'] && array_map( 'intval', array_column( $data['shared_users'] ?? array(), 'id' ) ) === $expected_users, 'Unshare intent response did not retain its existing sharing read envelope.' );
				}
				$intent_results[ $intent_case ] = array(
					'status'               => $response->get_status(),
					'code'                 => $expectation['code'] ?? 'success',
					'persistent_writes'    => $db->writes,
					'transaction_controls' => count( $db->controls ),
					'removed_grants'       => count( $removed_ids ),
				);
			} finally {
				$close( $db );
				wp_set_current_user( $users['owner'] );
			}
		}
		editorial_rehearsal_assert( 0 === $intent_http_attempts, 'Unshare intent attempted WordPress HTTP.' );
		remove_filter( 'pre_http_request', $intent_http_denial, PHP_INT_MAX );
		$intent_http_denial     = null;
		$completion_http_denial = static function () use ( &$completion_http_attempts ) {
			++$completion_http_attempts;
			return new WP_Error( 'item_sharing_completion_http_disabled', 'External HTTP is outside sharing completion-mode proof.' );
		};
		add_filter( 'pre_http_request', $completion_http_denial, PHP_INT_MAX, 3 );
		foreach ( array( 1, 2 ) as $mode ) {
			foreach ( array( 'healthy', 'grant_after_write' ) as $outcome ) {
				$item_id             = $seed();
				$before              = $snapshot( $original );
				$cache_before        = $read_cache( $original );
				$db                  = $connect();
				$original_completion = null;
				$case_connection_id  = null;
				try {
					$original_completion = $read_mode( $db );
					$case_connection_id  = $read_id( $db );
					$set_mode( $db, $mode );
					$GLOBALS['wpdb'] = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Dispatch the actual sharing writer on this owned session with its finite completion mode.
					$db->reset_observations();
					$db->fault          = 'grant_after_write' === $outcome ? 'grant_after_write' : '';
					$suppression_before = $db->suppress_errors;
					$utc_before         = gmdate( 'Y-m-d H:i:s' );
					$time_before        = current_time( 'mysql' );
					$response           = $dispatch( $item_id, $profiles['combined'] );
					$time_after         = current_time( 'mysql' );
					$utc_after          = gmdate( 'Y-m-d H:i:s' );
					$db->fault          = '';
					$data               = $response->get_data();
					$expected_control   = 'healthy' === $outcome ? 'COMMIT AND NO CHAIN NO RELEASE' : 'ROLLBACK AND NO CHAIN NO RELEASE';
					$expected_writes    = 'healthy' === $outcome ? 4 : 2;
					$cache_after        = $read_cache( $original );
					editorial_rehearsal_assert(
						array( 'START TRANSACTION', $expected_control ) === $db->controls && $expected_writes === $db->writes,
						'Sharing completion did not use exact owned controls around its token, grant and healthy cache writes: ' . wp_json_encode(
							array(
								'mode'     => $mode,
								'outcome'  => $outcome,
								'controls' => $db->controls,
								'writes'   => $db->writes,
							)
						)
					);
					editorial_rehearsal_assert( $suppression_before === $db->suppress_errors && false === Free_Library_Transaction_State::is_active( $db ) && $read_id( $db ) === $case_connection_id, 'Sharing completion changed suppression, left SQL active or replaced its native connection.' );
					if ( 'healthy' === $outcome ) {
						editorial_rehearsal_assert( $cache_before !== $cache_after && $read_cache( $db ) === $cache_after, 'Healthy sharing completion did not persist its existing post-commit cache invalidation.' );
						editorial_rehearsal_assert( 200 === $response->get_status() && is_array( $data ) && 'private' === ( $data['visibility'] ?? null ) && 0 === $db->fault_hits && 2 === $db->sharing_response_reads, 'Healthy sharing completion failed, consumed a grant fault or skipped its two response reads.' );
						$stored_token = $assert_committed_sharing( $before, $snapshot( $original ), $db, $item_id, $time_before, $time_after, $utc_before, $utc_after );
						editorial_rehearsal_assert( ( $data['sharing_token'] ?? null ) === $stored_token, 'Healthy sharing completion returned a different persisted token.' );
						$expected_users = array( $users['race'], $users['generic'] );
						$actual_users   = array_map( 'intval', array_column( $data['shared_users'] ?? array(), 'id' ) );
						sort( $expected_users );
						sort( $actual_users );
						editorial_rehearsal_assert( $expected_users === $actual_users, 'Healthy sharing completion returned a different recipient set.' );
					} else {
						editorial_rehearsal_assert( 500 === $response->get_status() && is_array( $data ) && 'db_error' === ( $data['code'] ?? null ) && 500 === ( $data['data']['status'] ?? null ) && 1 === $db->fault_hits, 'Sharing completion did not return its generic error after exactly one native grant fault.' );
						editorial_rehearsal_assert( $cache_before === $cache_after && $read_cache( $db ) === $cache_before, 'Failed sharing completion changed its native cache version.' );
						editorial_rehearsal_assert( $before === $snapshot( $db ) && $before === $snapshot( $original ), 'Sharing completion rollback did not restore the exact item/token/grant preimage.' );
					}
					$completion_results[ $mode ][ $outcome ] = array(
						'status'               => $response->get_status(),
						'fault_hits'           => $db->fault_hits,
						'persistent_writes'    => $db->writes,
						'transaction_controls' => count( $db->controls ),
						'cache_changed'        => $cache_before !== $cache_after,
					);
				} finally {
					$db->fault = '';
					try {
						if ( true === Free_Library_Transaction_State::is_active( $db ) ) {
							editorial_rehearsal_assert( false !== $db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ) && '' === $db->last_error, 'Sharing completion fixture could not end its owned residual transaction.' );
						}
						editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $db ), 'Sharing completion fixture could not restore idle SQL before close.' );
						if ( null !== $original_completion ) {
							editorial_rehearsal_assert( $read_id( $db ) === $case_connection_id, 'Sharing completion cleanup observed a replaced native connection.' );
							$set_mode( $db, $original_completion );
						}
					} finally {
						$close( $db );
					}
				}
			}
		}
		foreach ( array( 'cache_false', 'cache_throw' ) as $cache_fault ) {
			$item_id      = $seed();
			$before       = $snapshot( $original );
			$cache_before = $read_cache( $original );
			$db           = $connect();
			try {
				$case_connection_id = $read_id( $db );
				$suppression_before = $db->suppress_errors;
				$cache_filter_calls = 0;
				$GLOBALS['wpdb']    = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Dispatch actual postcommit cache acknowledgement on this owned default native session.
				$db->reset_observations();
				$token_cache_filter = static function ( $value, $old_value ) use ( &$cache_filter_calls, $cache_fault, $db ) {
					editorial_rehearsal_assert( array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $db->controls && false === Free_Library_Transaction_State::is_active( $db ), 'Sharing cache filter did not run after the exact owned commit on idle SQL.' );
					++$cache_filter_calls;
					if ( 'cache_throw' === $cache_fault ) {
						throw new RuntimeException( 'Synthetic private sharing cache update failure.' );
					}
					return $old_value;
				};
				add_filter( 'pre_update_option_free_library_public_cache_version', $token_cache_filter, PHP_INT_MAX, 2 );
				$utc_before  = gmdate( 'Y-m-d H:i:s' );
				$time_before = current_time( 'mysql' );
				$response    = $dispatch( $item_id, $profiles['combined'] );
				$time_after  = current_time( 'mysql' );
				$utc_after   = gmdate( 'Y-m-d H:i:s' );
				$data        = $response->get_data();
				editorial_rehearsal_assert(
					500 === $response->get_status() && array(
						'code'    => 'db_error',
						'message' => 'The item sharing could not be updated.',
						'data'    => array( 'status' => 500 ),
					) === $data,
					'Sharing cache failure did not retain its exact generic response without private or durability details.'
				);
				editorial_rehearsal_assert( 1 === $cache_filter_calls && 0 === $db->sharing_response_reads && 3 === $db->writes && array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $db->controls, 'Sharing cache failure repeated effects, reached response reads or attempted rollback/compensation.' );
				editorial_rehearsal_assert( $suppression_before === $db->suppress_errors && false === Free_Library_Transaction_State::is_active( $db ) && $read_id( $db ) === $case_connection_id, 'Sharing cache failure changed native connection, suppression or idle state.' );
				editorial_rehearsal_assert( $cache_before === $read_cache( $original ) && $cache_before === $read_cache( $db ), 'Sharing cache failure changed the native cache version.' );
				$assert_committed_sharing( $before, $snapshot( $original ), $db, $item_id, $time_before, $time_after, $utc_before, $utc_after );
				editorial_rehearsal_assert( 0 === $completion_http_attempts, 'Sharing cache acknowledgement attempted WordPress HTTP.' );
				$token_cache_results[ $cache_fault ] = array(
					'status'                 => $response->get_status(),
					'fault_hits'             => $cache_filter_calls,
					'sharing_response_reads' => $db->sharing_response_reads,
					'persistent_writes'      => $db->writes,
					'transaction_controls'   => count( $db->controls ),
				);
			} finally {
				if ( null !== $token_cache_filter ) {
					remove_filter( 'pre_update_option_free_library_public_cache_version', $token_cache_filter, PHP_INT_MAX );
					$token_cache_filter = null;
				}
				$close( $db );
			}
		}
		$db = $connect();
		try {
			$case_connection_id = $read_id( $db );
			$suppression_before = $db->suppress_errors;
			$before             = $snapshot( $original );
			$GLOBALS['wpdb']    = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Exercise the real writer's server-owned creation policy on this private native connection.
			$db->reset_observations();
			$created = $writer->create_item(
				array(
					'title'      => 'Synthetic native server-disabled link',
					'status'     => 'private',
					'visibility' => 'private',
				),
				null,
				false
			);
			editorial_rehearsal_assert( is_int( $created ) && $created > 0, 'Server-disabled native item creation failed.' );
			$stored = editorial_rehearsal_row( $items, $created );
			$after  = $snapshot( $original );
			$added  = array_values( array_filter( $after[ $items ], static fn( array $row ): bool => $created === (int) $row['id'] ) );
			editorial_rehearsal_assert( 1 === count( $added ) && $stored === $added[0] && null === $stored['sharing_token'] && 'private' === $stored['visibility'] && $users['owner'] === (int) $stored['author_id'], 'Server-disabled creation did not persist exactly its private owner item with native NULL token.' );
			$expected             = $before;
			$expected[ $items ][] = $stored;
			editorial_rehearsal_assert( $expected === $after && $expected === $snapshot( $db ), 'Server-disabled creation changed unrelated items or grants.' );
			editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $db ) && $read_id( $db ) === $case_connection_id && $suppression_before === $db->suppress_errors, 'Server-disabled creation changed its native connection, suppression or idle state.' );
			$token_isolation_results['server_false_create'] = array( 'native_null' => true );
		} finally {
			$close( $db );
		}

		$item_id = $seed( true );
		$before  = $snapshot( $original );
		$db      = $connect();
		try {
			$case_connection_id = $read_id( $db );
			$suppression_before = $db->suppress_errors;
			$GLOBALS['wpdb']    = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Exercise only the real writer's explicit server-owned token revocation policy.
			$db->reset_observations();
			$title = 'Synthetic native server hardening edit';
			editorial_rehearsal_assert( $item_id === $writer->update_item( $item_id, array( 'title' => $title ), null, false ), 'Server-disabled native metadata update failed.' );
			$stored = editorial_rehearsal_row( $items, $item_id );
			$after  = $snapshot( $original );
			editorial_rehearsal_assert( null === $stored['sharing_token'] && $title === $stored['title'] && $after === $snapshot( $db ) && $before[ $grants ] === $after[ $grants ] && $before[ $notifications ] === $after[ $notifications ], 'Server hardening did not save its title and native NULL token or changed grants.' );
			$other_items = static fn( array $rows ): array => array_values( array_filter( $rows, static fn( array $row ): bool => $item_id !== (int) $row['id'] ) );
			editorial_rehearsal_assert( $other_items( $before[ $items ] ) === $other_items( $after[ $items ] ) && $db->item_title_writes > 0 && $db->item_token_assignments > 0, 'Server hardening changed an unrelated item or omitted its native title/token setters.' );
			editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $db ) && $read_id( $db ) === $case_connection_id && $suppression_before === $db->suppress_errors, 'Server hardening changed its native connection, suppression or idle state.' );
			$token_isolation_results['server_false_update'] = array(
				'native_null'       => true,
				'primary_writes'    => $db->item_title_writes,
				'token_assignments' => $db->item_token_assignments,
			);
		} finally {
			$close( $db );
		}

		foreach ( array( 'rotate', 'revoke' ) as $peer_operation ) {
			$item_id   = $seed( true );
			$before    = $snapshot( $original );
			$db        = $connect();
			$peer      = null;
			$case_user = get_current_user_id();
			try {
				$peer               = $connect();
				$case_connection_id = $read_id( $db );
				$peer_connection_id = $read_id( $peer );
				editorial_rehearsal_assert( $case_connection_id !== $peer_connection_id, 'Metadata race requires two independent native connections.' );
				$suppression_before = $db->suppress_errors;
				$peer_suppression   = $peer->suppress_errors;
				$hook_calls         = 0;
				$peer_token         = null;
				$stored_before      = array_values( array_filter( $before[ $items ], static fn( array $row ): bool => $item_id === (int) $row['id'] ) )[0];
				$GLOBALS['wpdb']    = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The main real writer captures its row before the independent native sharing peer commits.
				$db->reset_observations();
				$peer->reset_observations();
				$db->item_row_hook = static function ( $captured ) use ( &$hook_calls, &$peer_token, $db, $peer, $item_id, $peer_operation, $stored_before, $dispatch, $items ): void {
					editorial_rehearsal_assert( $captured instanceof stdClass && $item_id === (int) $captured->id && $stored_before['sharing_token'] === $captured->sharing_token && 0 === $db->item_title_writes, 'Metadata race did not capture the target preimage before its primary UPDATE.' );
					++$hook_calls;
					try {
						$GLOBALS['wpdb'] = $peer; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Commit one actual registered sharing operation on an independent owned native peer.
						$response        = $dispatch( $item_id, array( $peer_operation . '_token' => true ) );
						$data            = $response->get_data();
						editorial_rehearsal_assert( 200 === $response->get_status() && is_array( $data ) && array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $peer->controls && false === Free_Library_Transaction_State::is_active( $peer ), 'Metadata race peer did not complete its exact registered sharing transaction.' );
						$peer_token = editorial_rehearsal_row( $items, $item_id )['sharing_token'];
						editorial_rehearsal_assert( array_key_exists( 'sharing_token', $data ) && $peer_token === $data['sharing_token'] && ( 'rotate' === $peer_operation ? ( is_string( $peer_token ) && 1 === preg_match( '/^[A-Za-z0-9_-]{32}$/D', $peer_token ) && $peer_token !== $stored_before['sharing_token'] ) : null === $peer_token ), 'Metadata race peer did not persist and return its exact rotation or revocation.' );
						editorial_rehearsal_assert( 0 === $db->item_title_writes && null === $db->item_row_hook, 'Metadata race peer ran after the primary UPDATE or left its hook armed.' );
					} finally {
						$GLOBALS['wpdb'] = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Resume the main real writer on the same original native handle after the peer commit.
					}
				};
				$title             = 'Synthetic native stale metadata ' . $peer_operation;
				editorial_rehearsal_assert( $item_id === $writer->update_item( $item_id, array( 'title' => $title ) ), 'The native metadata save failed after its sharing peer commit.' );
				$stored = editorial_rehearsal_row( $items, $item_id );
				$after  = $snapshot( $original );
				editorial_rehearsal_assert( 1 === $hook_calls && null === $db->item_row_hook && $db->item_title_writes > 0 && 0 === $db->item_token_assignments, 'Ordinary metadata update missed its exact hydration race or assigned a token column.' );
				editorial_rehearsal_assert( $title === $stored['title'] && $peer_token === $stored['sharing_token'] && $after === $snapshot( $db ) && $after === $snapshot( $peer ) && $before[ $grants ] === $after[ $grants ] && $before[ $notifications ] === $after[ $notifications ], 'Stale metadata update replaced the peer token/null, lost its title or changed grants.' );
				$other_items = static fn( array $rows ): array => array_values( array_filter( $rows, static fn( array $row ): bool => $item_id !== (int) $row['id'] ) );
				editorial_rehearsal_assert( $other_items( $before[ $items ] ) === $other_items( $after[ $items ] ), 'Metadata race changed unrelated item rows.' );
				editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $db ) && false === Free_Library_Transaction_State::is_active( $peer ) && $read_id( $db ) === $case_connection_id && $read_id( $peer ) === $peer_connection_id && $suppression_before === $db->suppress_errors && $peer_suppression === $peer->suppress_errors && get_current_user_id() === $case_user && null === $peer->item_row_hook, 'Metadata race changed native handles, suppression, principal or idle state.' );
				$token_isolation_results[ 'stale_' . $peer_operation ] = array(
					'hook_calls'        => $hook_calls,
					'primary_writes'    => $db->item_title_writes,
					'token_assignments' => $db->item_token_assignments,
					'peer_controls'     => count( $peer->controls ),
				);
			} finally {
				$db->item_row_hook = null;
				try {
					if ( $peer instanceof Editorial_Item_Sharing_Admission_DB ) {
						$peer->item_row_hook = null;
						$close( $peer );
					}
				} finally {
					try {
						$close( $db );
					} finally {
						wp_set_current_user( $case_user );
					}
				}
			}
		}

		$item_id   = $seed( true );
		$case_user = get_current_user_id();
		try {
			editorial_rehearsal_assert( get_userdata( $users['admin'] ) instanceof WP_User, 'Raw token REST refusal requires the existing real administrator principal.' );
			wp_set_current_user( $users['admin'] );
			editorial_rehearsal_assert( free_library_is_editor_or_admin() && free_library_user_can_edit_item( $item_id ), 'Raw token REST refusal principal lacks ordinary full-form authority.' );
			foreach ( array( 'create', 'update' ) as $form_operation ) {
				foreach ( array(
					'string' => str_repeat( 'R', 32 ),
					'null'   => null,
				) as $raw_kind => $raw_token ) {
					$before = $snapshot( $original );
					$db     = $connect();
					try {
						$case_connection_id = $read_id( $db );
						$suppression_before = $db->suppress_errors;
						$GLOBALS['wpdb']    = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Dispatch the authorized raw JSON full-form refusal through registered REST on its owned native handle.
						$db->reset_observations();
						$response = $dispatch_item_form(
							'update' === $form_operation ? $item_id : 0,
							array(
								'title'         => 'Synthetic native raw token refusal',
								'status'        => 'private',
								'visibility'    => 'private',
								'sharing_token' => $raw_token,
							)
						);
						editorial_rehearsal_assert(
							410 === $response->get_status() && array(
								'code'    => 'item_sharing_token_input_retired',
								'message' => 'Raw item sharing tokens are retired. Use item sharing link creation, rotation or revocation.',
								'data'    => array(
									'status'     => 410,
									'field_path' => 'sharing_token',
								),
							) === $response->get_data(),
							'Raw token full-form input did not retain its exact retired-input response.'
						);
						editorial_rehearsal_assert( 0 === $db->writes && array() === $db->controls && $before === $snapshot( $db ) && $before === $snapshot( $original ), 'Raw token REST refusal performed persistent work or changed the exact item/grant census.' );
						editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $db ) && $read_id( $db ) === $case_connection_id && $suppression_before === $db->suppress_errors && get_current_user_id() === $users['admin'], 'Raw token REST refusal changed its native handle, suppression, principal or idle state.' );
						$token_isolation_results[ 'raw_' . $form_operation . '_' . $raw_kind ] = array(
							'status'               => $response->get_status(),
							'code'                 => 'item_sharing_token_input_retired',
							'persistent_writes'    => $db->writes,
							'transaction_controls' => count( $db->controls ),
						);
					} finally {
						$close( $db );
					}
				}
			}
		} finally {
			wp_set_current_user( $case_user );
		}
		foreach ( array( 'borrowed', 'autocommit_zero' ) as $mode ) {
			$item_id      = $seed( true );
			$before       = $snapshot( $original );
			$cache_before = $read_cache( $original );
			$db           = $connect();
			try {
				$case_connection_id = $read_id( $db );
				$suppression_before = $db->suppress_errors;
				$GLOBALS['wpdb']    = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Exercise named removal against the existing real caller-owned native scope protocol.
				$control            = 'borrowed' === $mode ? 'START TRANSACTION' : 'SET SESSION autocommit = 0';
				editorial_rehearsal_assert( false !== $db->query( $control ) && '' === $db->last_error, 'Unshare fixture caller scope could not start.' );
				editorial_rehearsal_assert( 1 === $db->update( $items, array( 'description' => 'Synthetic foreign pending work' ), array( 'id' => $item_id ) ) && '' === $db->last_error && true === Free_Library_Transaction_State::is_active( $db ), 'Unshare fixture foreign pending update is not active.' );
				$pending = $snapshot( $db );
				editorial_rehearsal_assert( $before !== $pending && $before === $snapshot( $original ), 'Unshare fixture foreign work was committed before removal.' );
				$db->reset_observations();
				$response         = $dispatch( $item_id, array( 'user_id' => $users['race'] ), 'DELETE' );
				$admission_reads  = $db->autocommit_reads;
				$admission_probes = $db->probe_queries;
				$assert_refused( $response, $db );
				editorial_rehearsal_assert(
					array(
						'code'    => 'db_error',
						'message' => 'The item sharing could not be updated.',
						'data'    => array( 'status' => 500 ),
					) === $response->get_data(),
					'Borrowed unshare did not retain its exact generic refusal.'
				);
				editorial_rehearsal_assert( 1 === $admission_reads && ( 'autocommit_zero' === $mode ? 0 === $admission_probes : $admission_probes > 0 ) && 0 === $db->fixture_writes && array() === $db->deleted_grant_ids, 'Borrowed unshare missed admission or attempted a native deletion.' );
				editorial_rehearsal_assert( $pending === $snapshot( $db ) && $before === $snapshot( $original ) && true === Free_Library_Transaction_State::is_active( $db ), 'Refused unshare lost, committed or changed caller-owned pending work.' );
				editorial_rehearsal_assert( ( 'autocommit_zero' === $mode ? '0' : '1' ) === $db->get_var( 'SELECT @@SESSION.autocommit' ) && '' === $db->last_error && $read_id( $db ) === $case_connection_id && $suppression_before === $db->suppress_errors, 'Refused unshare changed caller autocommit, suppression or its native connection.' );
				editorial_rehearsal_assert( $cache_before === $read_cache( $original ) && $cache_before === $read_cache( $db ) && 0 === $db->sharing_response_reads, 'Borrowed unshare reached cache persistence or sharing response reads.' );
				$checked_results[ 'unshare_' . $mode ] = array(
					'status'               => $response->get_status(),
					'persistent_writes'    => $db->writes,
					'transaction_controls' => count( $db->controls ),
					'autocommit_reads'     => $admission_reads,
					'admission_probes'     => $admission_probes,
				);
				editorial_rehearsal_assert( false !== $db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ) && '' === $db->last_error && false !== $db->query( 'SET SESSION autocommit = 1' ) && '' === $db->last_error && false === Free_Library_Transaction_State::is_active( $db ) && $before === $snapshot( $db ) && $before === $snapshot( $original ), 'Unshare caller rollback did not restore the exact item/grant preimage.' );
				editorial_rehearsal_assert( $read_id( $db ) === $case_connection_id && $suppression_before === $db->suppress_errors, 'Unshare caller rollback changed its native connection or suppression.' );
			} finally {
				$close( $db );
			}
		}

		foreach ( array( 'grant_only', 'named_removal' ) as $drift_operation ) {
			$item_id      = $seed( true );
			$before       = $snapshot( $original );
			$cache_before = $read_cache( $original );
			$expected     = $before;
			foreach ( $expected[ $items ] as &$row ) {
				if ( $item_id === (int) $row['id'] ) {
					$row['author_id']        = (string) $users['generic'];
					$row['content_revision'] = (string) ( (int) $row['content_revision'] + 1 );
				}
			}
			unset( $row );
			$db        = $connect();
			$peer      = null;
			$case_user = get_current_user_id();
			try {
				$peer               = $connect();
				$case_connection_id = $read_id( $db );
				$peer_connection_id = $read_id( $peer );
				$suppression_before = $db->suppress_errors;
				$peer_suppression   = $peer->suppress_errors;
				$hook_calls         = 0;
				editorial_rehearsal_assert( $case_connection_id !== $peer_connection_id && $users['owner'] !== $users['generic'] && get_current_user_id() === $users['owner'] && false === free_library_is_editor_or_admin() && true === free_library_user_can_share_item( $item_id ), 'Locked authority drift requires independent sessions, distinct owners and initial owner-only route authority.' );
				$GLOBALS['wpdb'] = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The registered route starts with its real owner before the selected native locked read.
				$db->reset_observations();
				$peer->reset_observations();
				$db->locked_item_id   = $item_id;
				$db->locked_item_hook = static function () use ( &$hook_calls, $db, $peer, $item_id, $users, $items, $expected, $snapshot, $original ): void {
					editorial_rehearsal_assert( array( 'START TRANSACTION' ) === $db->controls && 0 === $db->writes && 1 === $db->sharing_locked_reads && null === $db->locked_item_hook && 0 === $db->locked_item_id, 'Authority drift hook did not run exactly once after START and before the selected native row lock.' );
					++$hook_calls;
					try {
						$GLOBALS['wpdb'] = $peer; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Commit only the exact owned peer metadata change before the main native row lock.
						editorial_rehearsal_assert( false !== $peer->query( 'START TRANSACTION' ) && '' === $peer->last_error, 'Authority drift peer could not start its fixture-owned transaction.' );
						$stored = editorial_rehearsal_row( $items, $item_id );
						editorial_rehearsal_assert(
							1 === $peer->update(
								$items,
								array(
									'author_id'        => $users['generic'],
									'content_revision' => (int) $stored['content_revision'] + 1,
								),
								array( 'id' => $item_id )
							) && '' === $peer->last_error,
							'Authority drift peer did not change exactly its owned author/revision row.'
						);
						editorial_rehearsal_assert( false !== $peer->query( 'COMMIT AND NO CHAIN NO RELEASE' ) && '' === $peer->last_error && false === Free_Library_Transaction_State::is_active( $peer ) && array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $peer->controls && 1 === $peer->writes, 'Authority drift peer did not commit exactly its fixture-owned metadata update.' );
						editorial_rehearsal_assert( $expected === $snapshot( $original ) && $expected === $snapshot( $peer ), 'Authority drift peer changed fields beyond its exact author/revision postimage.' );
					} finally {
						$GLOBALS['wpdb'] = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Resume the admitted main sharing owner before its original locked read executes.
					}
				};
				$response             = 'grant_only' === $drift_operation
					? $dispatch( $item_id, array( 'user_ids' => array( $users['generic'] ) ) )
					: $dispatch( $item_id, array( 'user_id' => $users['race'] ), 'DELETE' );
				editorial_rehearsal_assert(
					403 === $response->get_status() && array(
						'code'            => 'forbidden',
						'message'         => 'You do not have permission to share this item.',
						'data'            => array(
							'status'              => 403,
							'transaction_outcome' => 'rolled_back',
						),
						'additional_data' => array( array( 'status' => 403 ) ),
					) === $response->get_data(),
					'Locked authority drift did not return the exact rolled-back authority refusal.'
				);
				editorial_rehearsal_assert( 1 === $hook_calls && null === $db->locked_item_hook && 0 === $db->locked_item_id && 0 === $db->writes && 0 === $db->fixture_writes && array() === $db->deleted_grant_ids && array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === $db->controls, 'Locked authority drift missed its one callback, performed main DML or changed owned rollback controls.' );
				editorial_rehearsal_assert( $expected === $snapshot( $original ) && $expected === $snapshot( $db ) && $expected === $snapshot( $peer ), 'Locked authority refusal changed the exact peer-only item/grant postimage.' );
				editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $db ) && false === Free_Library_Transaction_State::is_active( $peer ) && $read_id( $db ) === $case_connection_id && $read_id( $peer ) === $peer_connection_id && $suppression_before === $db->suppress_errors && $peer_suppression === $peer->suppress_errors && get_current_user_id() === $case_user, 'Authority drift changed native sessions, suppression, principal or idle state.' );
				editorial_rehearsal_assert( $cache_before === $read_cache( $original ) && $cache_before === $read_cache( $db ) && 0 === $db->sharing_response_reads, 'Locked authority refusal reached cache persistence or sharing response reads.' );
				$checked_results[ 'authority_drift_' . $drift_operation ] = array(
					'status'               => $response->get_status(),
					'hook_calls'           => $hook_calls,
					'persistent_writes'    => $db->writes,
					'peer_fixture_writes'  => $peer->writes,
					'transaction_controls' => count( $db->controls ),
				);
			} finally {
				$db->locked_item_hook = null;
				$db->locked_item_id   = 0;
				try {
					if ( $peer instanceof Editorial_Item_Sharing_Admission_DB ) {
						$close( $peer );
					}
				} finally {
					try {
						$close( $db );
					} finally {
						wp_set_current_user( $case_user );
					}
				}
			}
		}

		$item_id      = $seed();
		$before       = $snapshot( $original );
		$cache_before = $read_cache( $original );
		$db           = $connect();
		try {
			$case_connection_id = $read_id( $db );
			$suppression_before = $db->suppress_errors;
			$fault_calls        = 0;
			editorial_rehearsal_assert( 0 === $read_mode( $db ), 'Item postimage proof requires the default native completion mode.' );
			$case_user       = get_current_user_id();
			$GLOBALS['wpdb'] = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Exercise one exact native item postimage mismatch on the captured default sharing session.
			$db->reset_observations();
			$db->token_write_id   = $item_id;
			$db->token_write_hook = static function () use ( &$fault_calls, $db, $items, $item_id ): void {
				editorial_rehearsal_assert( array( 'START TRANSACTION' ) === $db->controls && 1 === $db->writes && 1 === $db->item_token_assignments && null === $db->token_write_hook && 0 === $db->token_write_id && true === Free_Library_Transaction_State::is_active( $db ), 'Item postimage hook did not follow the selected acknowledged native token UPDATE.' );
				++$fault_calls;
				editorial_rehearsal_assert( 1 === $db->update( $items, array( 'description' => 'Synthetic native sharing postimage mismatch' ), array( 'id' => $item_id ) ) && '' === $db->last_error, 'Item postimage fixture did not execute exactly its extra native description UPDATE.' );
			};
			$response             = $dispatch( $item_id, $profiles['token_only'] );
			editorial_rehearsal_assert(
				500 === $response->get_status() && array(
					'code'            => 'db_error',
					'message'         => 'The item sharing could not be updated.',
					'data'            => array(
						'status'              => 500,
						'transaction_outcome' => 'rolled_back',
					),
					'additional_data' => array( array( 'status' => 500 ) ),
				) === $response->get_data(),
				'Item postimage mismatch did not return its exact rolled-back generic failure.'
			);
			editorial_rehearsal_assert( 1 === $fault_calls && null === $db->token_write_hook && 0 === $db->token_write_id && 1 === $db->writes && 1 === $db->fixture_writes && 1 === $db->item_token_assignments && array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === $db->controls, 'Item postimage mismatch missed its one native fault or misattributed writes and rollback controls.' );
			editorial_rehearsal_assert( $before === $snapshot( $original ) && $before === $snapshot( $db ), 'Item postimage rollback did not restore both native writes and the exact item/grant preimage.' );
			editorial_rehearsal_assert( $cache_before === $read_cache( $original ) && $cache_before === $read_cache( $db ) && 0 === $db->sharing_response_reads, 'Item postimage failure reached cache persistence or response reads.' );
			editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $db ) && $read_id( $db ) === $case_connection_id && $suppression_before === $db->suppress_errors && get_current_user_id() === $case_user, 'Item postimage failure changed its native session, suppression, principal or idle state.' );
			$checked_results['postimage_mismatch'] = array(
				'status'                 => $response->get_status(),
				'fault_calls'            => $fault_calls,
				'persistent_writes'      => $db->writes,
				'fixture_writes'         => $db->fixture_writes,
				'transaction_controls'   => count( $db->controls ),
				'sharing_response_reads' => $db->sharing_response_reads,
			);
		} finally {
			$db->token_write_hook = null;
			$db->token_write_id   = 0;
			$close( $db );
		}
		$media_capability_revocation = editorial_rehearsal_media_capability_revocation( $users, $seed( true ) );
		editorial_rehearsal_assert( 0 === $completion_http_attempts, 'Sharing completion modes attempted WordPress HTTP.' );
		editorial_rehearsal_assert( 0 === $password_hook_calls, 'Sharing issuance invoked the account-password hook.' );
	} finally {
		remove_filter( 'random_password', $password_hook );
		if ( null !== $token_cache_filter ) {
			remove_filter( 'pre_update_option_free_library_public_cache_version', $token_cache_filter, PHP_INT_MAX );
		}
		if ( null !== $intent_http_denial ) {
			remove_filter( 'pre_http_request', $intent_http_denial, PHP_INT_MAX );
		}
		if ( null !== $completion_http_denial ) {
			remove_filter( 'pre_http_request', $completion_http_denial, PHP_INT_MAX );
		}
		$GLOBALS['wpdb'] = $original; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the exact original connection after this isolated native case.
		wp_set_current_user( $previous_user );
	}

	return array(
		'cases'                         => count( $results ),
		'results'                       => $results,
		'real_wpdb'                     => true,
		'registered_rest_authority'     => true,
		'caller_transaction_retained'   => true,
		'connection_replacement_tested' => false,
		'commit_uncertainty_tested'     => false,
		'password_hook_calls'           => $password_hook_calls,
		'token_cache_completion'        => $token_cache_results,
		'item_token_write_isolation'    => $token_isolation_results,
		'checked_item_sharing'          => $checked_results,
		'canonical_token_inputs'        => $canonical_token_inputs,
		'media_capability_revocation'   => $media_capability_revocation,
		'completion_modes'              => array(
			'cases'         => array_sum( array_map( 'count', $completion_results ) ),
			'results'       => $completion_results,
			'http_attempts' => $completion_http_attempts,
		),
		'intent_normalization'          => array(
			'cases'         => count( $intent_results ),
			'results'       => $intent_results,
			'http_attempts' => $intent_http_attempts,
		),
	);
}

/**
 * Reprove current media authority using real grants, links and native read refusal.
 *
 * Resource IDs are exact synthetic scopes, not stored versions. The separate
 * delivery fixtures exercise bytes and storage admission. No tokens are returned.
 *
 * @param array<string,int> $users Existing isolated WordPress principals.
 * @param int               $item_id Fixture-owned private item with a race grant.
 * @return array<string,bool> Bounded proof measurements without credentials.
 */
function editorial_rehearsal_media_capability_revocation( array $users, int $item_id ): array {
	global $wpdb;
	$connection    = $wpdb;
	$previous_user = get_current_user_id();
	$items         = editorial_rehearsal_table( 'items' );
	$grants        = editorial_rehearsal_table( 'shared_access' );
	$collections   = editorial_rehearsal_table( 'collections' );
	$relationships = editorial_rehearsal_table( 'collection_relationships' );
	$timestamp     = '2026-10-19 12:00:00';
	$scopes        = array(
		'reader'    => array( 'reader', 'version', $item_id ),
		'download'  => array( 'download', 'version', $item_id ),
		'thumbnail' => array( 'cover', 'cover', 'thumbnail' ),
	);
	$observer      = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
	$observer->suppress_errors( true );
	try {
		editorial_rehearsal_assert( '1' === $observer->get_var( 'SELECT @@SESSION.autocommit' ) && '' === $observer->last_error, 'Media revocation observer requires an independent native autocommit connection.' );
		editorial_rehearsal_assert( 1 === $connection->update( $items, array( 'status' => 'publish' ), array( 'id' => $item_id ) ) && '' === $connection->last_error, 'Media revocation fixture publication seed failed.' );
		editorial_rehearsal_assert(
			1 === $connection->insert(
				$grants,
				array(
					'entity_type' => 'item',
					'entity_id'   => $item_id,
					'user_id'     => $users['generic'],
					'date_shared' => $timestamp,
				)
			) && '' === $connection->last_error,
			'Media revocation named grant seed failed.'
		);
		$item = editorial_rehearsal_row( $items, $item_id );
		editorial_rehearsal_assert( is_array( $item ) && 'private' === $item['visibility'] && $users['owner'] === (int) $item['author_id'] && 'standalone' === Free_Library_LMS_Projection_Classifier::classify( $item )['kind'], 'Media revocation fixture must be an ordinary private published item.' );
		wp_set_current_user( $users['generic'] );
		$principal = get_userdata( $users['generic'] );
		editorial_rehearsal_assert( $principal instanceof WP_User && array( 'subscriber' ) === array_values( $principal->roles ) && Free_Library_Membership_Adapter::is_approved_principal( $users['generic'] ) && ! current_user_can( 'edit_others_posts' ) && ! current_user_can( 'manage_options' ), 'Media revocation fixture requires a real approved subscriber without editorial privileges.' );
		editorial_rehearsal_assert( true === Free_Library_Policy_Service::decide_item_content_read( $item )['allowed'] && true === Free_Library_Policy_Service::decide_item_content_download( $item )['allowed'], 'Media revocation preimage must have canonical named-grant authority without a secret link.' );
		$issue              = static function ( string $share_token = '' ) use ( $item, $scopes ): array {
			$credentials = array();
			foreach ( $scopes as $name => $scope ) {
				$credentials[ $name ] = Free_Library_Media_Capability::issue( $item, $scope[0], $scope[1], $scope[2], 0, null, $share_token );
				editorial_rehearsal_assert( '' !== $credentials[ $name ], 'Native media credential issuance failed.' );
			}
			return $credentials;
		};
		$assert_credentials = static function ( array $credentials, bool $expected ) use ( $users, $item, $scopes ): void {
			foreach ( array( $users['generic'], 0 ) as $user_id ) {
				wp_set_current_user( $user_id );
				foreach ( $scopes as $name => $scope ) {
					editorial_rehearsal_assert( Free_Library_Media_Capability::verify( $credentials[ $name ], $item, $scope[0], $scope[1], $scope[2] ) === $expected, 'Native media verification disagrees with the current authority.' );
					editorial_rehearsal_assert( get_current_user_id() === $user_id, 'Media verification rebound the ambient WordPress principal.' );
				}
			}
		};
		$named_credentials  = $issue();
		$assert_credentials( $named_credentials, true );

		// WordPress refuses an empty filtered query before flushing last_result.
		// A previously successful allow-shaped result must never supply authority.
		foreach ( array( $users['generic'], 0 ) as $user_id ) {
			wp_set_current_user( $user_id );
			foreach ( $scopes as $name => $scope ) {
				editorial_rehearsal_assert( 1 === $connection->query( 'SELECT 1 AS can_access' ) && '' === $connection->last_error && '1' === (string) $connection->last_result[0]->can_access, 'Native refused-read proof requires a real retained positive row.' );
				$refusals = 0;
				$refuse   = static function ( string $sql ) use ( $connection, $grants, $item_id, $users, &$refusals ): string {
					$target = $connection->prepare( "SELECT 1 AS can_access FROM %i WHERE entity_type = 'item' AND entity_id = %d AND user_id = %d LIMIT 1", $grants, $item_id, $users['generic'] );
					if ( $sql === $target ) {
						++$refusals;
						editorial_rehearsal_assert( '' === $connection->last_error && 1 === count( $connection->last_result ) && '1' === (string) $connection->last_result[0]->can_access, 'The native refusal did not reach the retained allow-shaped preimage.' );
						return '';
					}
					return $sql;
				};
				add_filter( 'query', $refuse, PHP_INT_MAX );
				try {
					editorial_rehearsal_assert( false === Free_Library_Media_Capability::verify( $named_credentials[ $name ], $item, $scope[0], $scope[1], $scope[2] ), 'A refused native grant query reused prior rows as media authority.' );
				} finally {
					remove_filter( 'query', $refuse, PHP_INT_MAX );
				}
				editorial_rehearsal_assert( 1 === $refusals && get_current_user_id() === $user_id, 'Native policy must acknowledge exactly the selected refused read without a principal change.' );
			}
		}
		$assert_credentials( $named_credentials, true );

		wp_set_current_user( $users['owner'] );
		$request = new WP_REST_Request( 'DELETE', '/' . Free_Library_REST_API::instance()->get_namespace() . '/items/' . $item_id . '/share' );
		$request->set_query_params( array( 'user_id' => (string) $users['generic'] ) );
		$response = rest_get_server()->dispatch( $request );
		editorial_rehearsal_assert( 200 === $response->get_status() && $observer->get_row( $observer->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $item_id ), ARRAY_A ) === $item && '' === $observer->last_error, 'Independent named-removal observation must preserve the complete committed item revision and secret.' );
		editorial_rehearsal_assert( '0' === $observer->get_var( $observer->prepare( "SELECT COUNT(*) FROM %i WHERE entity_type = 'item' AND entity_id = %d AND user_id = %d", $grants, $item_id, $users['generic'] ) ) && '' === $observer->last_error, 'Native named grant was not independently observed removed.' );
		wp_set_current_user( $users['generic'] );
		editorial_rehearsal_assert( false === Free_Library_Policy_Service::decide_item_content_read( $item )['allowed'] && false === Free_Library_Policy_Service::decide_item_content_download( $item )['allowed'], 'Native removal must revoke fresh canonical authority.' );
		$assert_credentials( $named_credentials, false );

		$collection_token = 'collection-A-' . bin2hex( random_bytes( 16 ) );
		editorial_rehearsal_assert(
			1 === $connection->insert(
				$collections,
				array(
					'title'         => 'Synthetic media collection',
					'slug'          => 'media-revocation-' . bin2hex( random_bytes( 8 ) ),
					'author_id'     => $users['owner'],
					'visibility'    => 'private',
					'sharing_token' => $collection_token,
					'date_created'  => $timestamp,
					'date_modified' => $timestamp,
				)
			) && '' === $connection->last_error,
			'Native collection provenance seed failed.'
		);
		$collection_id = (int) $connection->insert_id;
		$membership    = array(
			'collection_id' => $collection_id,
			'item_id'       => $item_id,
		);
		editorial_rehearsal_assert( $collection_id > 0 && 1 === $connection->insert( $relationships, $membership ) && '' === $connection->last_error, 'Native direct collection membership seed failed.' );
		wp_set_current_user( 0 );
		editorial_rehearsal_assert( true === Free_Library_Policy_Service::decide_item_content_read( $item, $collection_token )['allowed'] && false === Free_Library_Policy_Service::decide_item_content_read( $item, strtolower( $collection_token ) )['allowed'], 'Native collection inheritance must distinguish exact bytes from database collation matches.' );
		$collection_credentials = $issue( $collection_token );
		$assert_credentials( $collection_credentials, true );
		editorial_rehearsal_assert( 1 === $connection->delete( $relationships, $membership ) && '' === $connection->last_error, 'Native collection membership removal failed.' );
		$assert_credentials( $collection_credentials, false );
		editorial_rehearsal_assert( 1 === $connection->insert( $relationships, $membership ) && '' === $connection->last_error, 'Native collection membership restoration failed.' );
		$assert_credentials( $collection_credentials, true );
		editorial_rehearsal_assert( 1 === $connection->update( $collections, array( 'sharing_token' => 'collection-B-' . bin2hex( random_bytes( 16 ) ) ), array( 'id' => $collection_id ) ) && '' === $connection->last_error, 'Native collection token rotation failed.' );
		$assert_credentials( $collection_credentials, false );

		$collection_grant = array(
			'entity_type' => 'collection',
			'entity_id'   => $collection_id,
			'user_id'     => $users['generic'],
		);
		editorial_rehearsal_assert( 1 === $connection->insert( $grants, array_merge( $collection_grant, array( 'date_shared' => $timestamp ) ) ) && '' === $connection->last_error, 'Native collection named grant seed failed.' );
		wp_set_current_user( $users['generic'] );
		$collection_named_credentials = $issue();
		$assert_credentials( $collection_named_credentials, true );
		editorial_rehearsal_assert( 1 === $connection->delete( $grants, $collection_grant ) && '' === $connection->last_error, 'Native collection named grant removal failed.' );
		$assert_credentials( $collection_named_credentials, false );
		editorial_rehearsal_assert( editorial_rehearsal_row( $items, $item_id ) === $item, 'Grant or collection revocation changed the protected item row.' );
		return array(
			'named_grant_revoked'            => true,
			'cookieless_authority_reproved'  => true,
			'ambient_principal_unchanged'    => true,
			'native_refused_read_denied'     => true,
			'collection_bytes_exact'         => true,
			'collection_membership_revoked'  => true,
			'collection_token_revoked'       => true,
			'collection_named_grant_revoked' => true,
			'complete_item_row_preserved'    => true,
		);
	} finally {
		wp_set_current_user( $previous_user );
		editorial_rehearsal_assert( true === $observer->close(), 'Media revocation independent observer did not close.' );
	}
}

// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
