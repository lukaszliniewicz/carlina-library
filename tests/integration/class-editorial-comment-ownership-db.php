<?php
/**
 * Finite native comment ownership and coordination proof.
 *
 * Loaded by the opt-in disposable editorial runner; never by plugin runtime.
 *
 * @package FreeLibrary\Tests\Integration
 */

/**
 * Load the observer only after WordPress has declared wpdb.
 *
 * @return void
 */
function editorial_comment_ownership_load_db(): void {
	if ( class_exists( 'Editorial_Comment_Ownership_DB', false ) ) {
		return;
	}
	// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- One native observer declared after WordPress bootstrap.
	/** Native observer for owned comment mutations and one row-lock contender. */
	class Editorial_Comment_Ownership_DB extends wpdb {
		/**
		 * Fixed synthetic items table.
		 *
		 * @var string
		 */
		public $items_table = '';
		/**
		 * Fixed synthetic item.
		 *
		 * @var int
		 */
		public $target = 0;
		/**
		 * One-shot holder observation.
		 *
		 * @var callable|null
		 */
		public $after_item_lock = null;
		/**
		 * Closed native fault.
		 *
		 * @var string
		 */
		public $fault = '';
		/**
		 * Private owned contender barrier.
		 *
		 * @var string
		 */
		public $barrier = '';
		/**
		 * Whether this is the contender.
		 *
		 * @var bool
		 */
		public $contender = false;

		/**
		 * Observe actual item-row locks without replacing native result cells.
		 *
		 * @param string $query Native SQL.
		 * @return int|bool Native result.
		 */
		public function query( $query ) {
			$normalized = str_replace( chr( 96 ), '', (string) $query );
			$item_lock  = '' !== $this->items_table
				&& false !== strpos( $normalized, 'FROM ' . $this->items_table . ' ' )
				&& false !== stripos( $normalized, 'FOR UPDATE' )
				&& 1 === preg_match( '/\bWHERE\s+id\s*=\s*' . $this->target . '\b/i', $normalized );
			if ( $item_lock && $this->contender ) {
				editorial_comment_ownership_signal( $this->barrier, 'attempting', '1' );
			}
			if ( 'commit_before_send' === $this->fault && 'COMMIT AND NO CHAIN NO RELEASE' === $query ) {
				$this->last_error = 'Synthetic private commit diagnostic';
				return false;
			}
			$result = parent::query( $query );
			if ( $item_lock && 1 === $result && '' === $this->last_error ) {
				if ( $this->contender ) {
					editorial_comment_ownership_wait( $this->barrier . '/holder_done' );
				} elseif ( is_callable( $this->after_item_lock ) ) {
					$observe               = $this->after_item_lock;
					$this->after_item_lock = null;
					$observe();
				}
			}
			return $result;
		}

		/**
		 * Inject one diagnostic after an actual transactional insert.
		 *
		 * @param string     $table Fixed native table.
		 * @param array      $data Synthetic fields.
		 * @param array|null $format Native formats.
		 * @return int|false Native insert result.
		 */
		public function insert( $table, $data, $format = null ) {
			$result = parent::insert( $table, $data, $format );
			if ( 'insert_diagnostic' === $this->fault && 1 === $result ) {
				$this->last_error = 'Synthetic private insert diagnostic';
			}
			return $result;
		}

		/**
		 * Inject one diagnostic after an actual transactional update.
		 *
		 * @param string     $table Fixed native table.
		 * @param array      $data Synthetic fields.
		 * @param array      $where Native predicate.
		 * @param array|null $format Native formats.
		 * @param array|null $where_format Native predicate formats.
		 * @return int|false Native update result.
		 */
		public function update( $table, $data, $where, $format = null, $where_format = null ) {
			$result = parent::update( $table, $data, $where, $format, $where_format );
			if ( 'update_diagnostic' === $this->fault && 1 === $result ) {
				$this->last_error = 'Synthetic private update diagnostic';
			}
			return $result;
		}
	}
	// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound
}

/**
 * Signal only a known file in an owned mode-0700 native barrier.
 *
 * @param string $directory Owned barrier.
 * @param string $name Fixed marker.
 * @param string $value Finite marker value.
 * @return void
 */
function editorial_comment_ownership_signal( string $directory, string $name, string $value ): void {
	editorial_rehearsal_assert( in_array( $name, array( 'attempting', 'connection', 'holder_done' ), true ), 'Invalid comment barrier marker.' );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Exact private native fixture marker.
	editorial_rehearsal_assert( strlen( $value ) === file_put_contents( $directory . '/' . $name, $value ) && chmod( $directory . '/' . $name, 0600 ), 'Comment barrier signal failed.' );
}

/**
 * Wait finitely for one owned marker.
 *
 * @throws Editorial_Command_Rehearsal_Failure When the marker is absent at the deadline.
 * @param string $path Exact marker.
 * @return void
 */
function editorial_comment_ownership_wait( string $path ): void {
	$deadline = microtime( true ) + 10.0;
	do {
		clearstatcache( true, $path );
		if ( is_file( $path ) && ! is_link( $path ) ) {
			return;
		}
		usleep( 10000 );
	} while ( microtime( true ) < $deadline );
	throw new Editorial_Command_Rehearsal_Failure( 'Comment barrier timed out.' );
}

/**
 * Execute only a fixed real first-party operation.
 *
 * @param string $actor Closed operation.
 * @param int    $item Synthetic item.
 * @param int    $comment Synthetic parent/root.
 * @return mixed Actual operation result.
 */
function editorial_comment_ownership_call( string $actor, int $item, int $comment ) {
	if ( 'delete_item' === $actor ) {
		return ( new Free_Library_Item_Write_Service() )->delete_item( $item );
	}
	$request    = new WP_REST_Request( 'create' === $actor || 'reply' === $actor ? 'POST' : ( 'update' === $actor ? 'PUT' : 'DELETE' ) );
	$controller = new Free_Library_REST_Comments_Controller();
	if ( 'create' === $actor || 'reply' === $actor ) {
		$request->set_param( 'item_id', $item );
		$request->set_param( 'content', 'Synthetic native comment' );
		$request->set_param( 'parent_id', 'reply' === $actor ? $comment : 0 );
		return $controller->create_comment( $request );
	}
	$request->set_param( 'id', $comment );
	if ( 'update' === $actor ) {
		$request->set_param( 'content', 'Synthetic native comment' );
		return $controller->update_comment( $request );
	}
	editorial_rehearsal_assert( 'delete_comment' === $actor, 'Invalid comment native actor.' );
	return $controller->delete_comment( $request );
}

/**
 * Seed one canonical synthetic comment.
 *
 * @param int $item Synthetic item.
 * @param int $user WordPress principal.
 * @param int $parent_id Synthetic parent.
 * @return int Native comment ID.
 */
function editorial_comment_ownership_seed( int $item, int $user, int $parent_id = 0 ): int {
	global $wpdb;
	editorial_rehearsal_assert(
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Exact synthetic canonical row seed in disposable native scope.
		1 === $wpdb->insert(
			editorial_rehearsal_table( 'comments' ),
			array(
				'item_id'      => $item,
				'user_id'      => $user,
				'parent_id'    => $parent_id,
				'content'      => 'Synthetic native comment',
				'type'         => 'comment',
				'rating'       => 0,
				'status'       => 'approved',
				'date_created' => '2026-10-05 12:00:00',
			)
		) && '' === $wpdb->last_error,
		'Comment seed failed.'
	);
	return (int) $wpdb->insert_id;
}

/**
 * Execute a real contender in one bounded direct PHP child.
 *
 * @return array Closed response, never SQL diagnostics or paths.
 */
function editorial_comment_ownership_child(): array {
	$barrier = (string) getenv( 'EDITORIAL_COMMENT_BARRIER' );
	$actor   = (string) getenv( 'EDITORIAL_COMMENT_ACTOR' );
	$owner   = function_exists( 'posix_geteuid' ) ? posix_geteuid() : ( stat( '/proc/self' )['uid'] ?? -1 );
	$stat    = lstat( $barrier );
	editorial_rehearsal_assert( 1 === preg_match( '~\A/tmp/free-library-comment-race-[a-f0-9]{12}\z~D', $barrier ) && is_array( $stat ) && is_dir( $barrier ) && ! is_link( $barrier ) && 0700 === ( $stat['mode'] & 0777 ) && $owner === $stat['uid'], 'Invalid comment child barrier.' );
	editorial_rehearsal_assert( in_array( $actor, array( 'create', 'reply', 'delete_comment', 'delete_item' ), true ), 'Invalid comment contender.' );
	$ids = array();
	foreach ( array( 'ITEM', 'ROOT' ) as $field ) {
		$value = (string) getenv( 'EDITORIAL_COMMENT_' . $field );
		editorial_rehearsal_assert( 1 === preg_match( '/\A[1-9][0-9]*\z/D', $value ) && (string) (int) $value === $value, 'Invalid comment child identity.' );
		$ids[ $field ] = (int) $value;
	}
	$users = editorial_rehearsal_bootstrap();
	wp_set_current_user( $users['admin'] );
	editorial_comment_ownership_load_db();
	global $wpdb;
	$db = new Editorial_Comment_Ownership_DB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
	$db->set_prefix( $wpdb->prefix );
	$db->items_table = editorial_rehearsal_table( 'items' );
	$db->target      = $ids['ITEM'];
	$db->barrier     = $barrier;
	$db->contender   = true;
	$connection      = $db->get_var( 'SELECT CONNECTION_ID()' );
	editorial_rehearsal_assert( is_string( $connection ) && ctype_digit( $connection ), 'Comment child session unavailable.' );
	editorial_comment_ownership_signal( $barrier, 'connection', $connection );
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolated native child session.
	$GLOBALS['wpdb'] = $db;
	try {
		$result = editorial_comment_ownership_call( $actor, $ids['ITEM'], $ids['ROOT'] );
		editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $db ), 'Comment contender retained a transaction.' );
		return is_wp_error( $result ) ? editorial_rehearsal_error( $result ) : array( 'status' => 'passed' );
	} finally {
		$db->close();
	}
}

/**
 * Prove both race orders with native item-row waits, not timing assumptions.
 *
 * The contender pauses after obtaining the released row until the holder's
 * postcommit DTO work finishes. This does not alter transaction serialization.
 *
 * @param string $holder Closed first actor.
 * @param string $contender Closed second actor.
 * @param int    $item Synthetic item.
 * @param int    $root Synthetic comment.
 * @return array Closed native evidence.
 */
function editorial_comment_ownership_race( string $holder, string $contender, int $item, int $root ): array {
	global $wpdb;
	$original  = $wpdb;
	$directory = '/tmp/free-library-comment-race-' . bin2hex( random_bytes( 6 ) );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Private disposable CLI barrier.
	editorial_rehearsal_assert( mkdir( $directory, 0700 ), 'Comment race barrier creation failed.' );
	editorial_comment_ownership_load_db();
	$db       = new Editorial_Comment_Ownership_DB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
	$observer = editorial_rehearsal_prepare_child_db();
	$db->set_prefix( $original->prefix );
	$db->items_table     = editorial_rehearsal_table( 'items' );
	$db->target          = $item;
	$process             = null;
	$wait_proved         = false;
	$exit_code           = null;
	$db->after_item_lock = static function () use ( &$process, &$wait_proved, $directory, $contender, $item, $root, $observer, $db ): void {
		$environment = getenv();
		editorial_rehearsal_assert( is_array( $environment ), 'Comment child environment unavailable.' );
		$environment = array_merge(
			$environment,
			array(
				'EDITORIAL_REHEARSAL_CHILD_MODE' => 'comment_mutation_race',
				'EDITORIAL_REHEARSAL_WORKER'     => '1',
				'EDITORIAL_COMMENT_BARRIER'      => $directory,
				'EDITORIAL_COMMENT_ACTOR'        => $contender,
				'EDITORIAL_COMMENT_ITEM'         => (string) $item,
				'EDITORIAL_COMMENT_ROOT'         => (string) $root,
			)
		);
		foreach ( array( 'stdout', 'stderr' ) as $name ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Exact owned mode-0600 native output.
			editorial_rehearsal_assert( 0 === file_put_contents( $directory . '/' . $name, '' ) && chmod( $directory . '/' . $name, 0600 ), 'Comment child output preparation failed.' );
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- One bounded direct native PHP contender, no shell.
		$process = proc_open(
			array( PHP_BINARY, __DIR__ . '/editorial-command-rehearsal.php' ),
			array(
				0 => array( 'file', '/dev/null', 'r' ),
				1 => array( 'file', $directory . '/stdout', 'w' ),
				2 => array( 'file', $directory . '/stderr', 'w' ),
			),
			$pipes,
			__DIR__,
			$environment,
			array( 'bypass_shell' => true )
		);
		editorial_rehearsal_assert( is_resource( $process ), 'Comment contender did not start.' );
		editorial_comment_ownership_wait( $directory . '/attempting' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Exact owned native connection marker.
		$connection = file_get_contents( $directory . '/connection' );
		editorial_rehearsal_assert( is_string( $connection ) && ctype_digit( $connection ) && $connection !== $observer->get_var( 'SELECT CONNECTION_ID()' ), 'Comment contender session malformed.' );
		$deadline = microtime( true ) + 10.0;
		do {
			$row = $observer->get_row( $observer->prepare( 'SELECT trx_state, trx_query FROM information_schema.INNODB_TRX WHERE trx_mysql_thread_id = %d', (int) $connection ), ARRAY_A );
			editorial_rehearsal_assert( '' === $observer->last_error, 'Comment native lock metadata failed.' );
			$query = is_array( $row ) && is_string( $row['trx_query'] ?? null ) ? str_replace( chr( 96 ), '', $row['trx_query'] ) : '';
			if ( is_array( $row ) && 'LOCK WAIT' === $row['trx_state'] && false !== strpos( $query, 'FROM ' . $db->items_table . ' ' ) && false !== stripos( $query, 'FOR UPDATE' ) && 1 === preg_match( '/\bWHERE\s+id\s*=\s*' . $item . '\b/i', $query ) ) {
				$wait_proved = true;
				break;
			}
			// InnoDB refreshes its INNODB_TRX snapshot only after 100 ms
			// without a read: a faster poll keeps reading the first one,
			// taken before the second worker reached its lock.
			usleep( 150000 );
		} while ( microtime( true ) < $deadline );
		editorial_rehearsal_assert( $wait_proved, 'Comment native item-row wait was not proved.' );
	};
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Holder uses its own real native session.
	$GLOBALS['wpdb'] = $db;
	try {
		$result = editorial_comment_ownership_call( $holder, $item, $root );
		editorial_rehearsal_assert( ! is_wp_error( $result ) && $wait_proved && false === Free_Library_Transaction_State::is_active( $db ), 'Comment holder failed its committed operation.' );
		editorial_comment_ownership_signal( $directory, 'holder_done', '1' );
		$deadline = microtime( true ) + 10.0;
		do {
			$status = proc_get_status( $process );
			if ( ! $status['running'] ) {
				$exit_code = $status['exitcode'];
				break;
			}
			usleep( 10000 );
		} while ( microtime( true ) < $deadline );
		editorial_rehearsal_assert( 0 === $exit_code, 'Comment contender did not complete finitely.' );
		proc_close( $process );
		$process = null;
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Exact owned finite child output.
		$raw = file_get_contents( $directory . '/stdout' );
		editorial_rehearsal_assert( is_string( $raw ) && strlen( $raw ) <= 4096, 'Comment child response exceeded its bound.' );
		$lines    = preg_split( '/\R/', trim( $raw ) );
		$child    = json_decode( (string) end( $lines ), true );
		$expected = 'delete_comment' === $holder ? array(
			'error_code' => 'invalid_comment_parent',
			'status'     => 400,
		) : ( 'delete_item' === $holder ? array(
			'error_code' => 'rest_not_found',
			'status'     => 404,
		) : array( 'status' => 'passed' ) );
		editorial_rehearsal_assert( $expected === $child, 'Comment serialized contender outcome differed.' );
		$comments       = editorial_rehearsal_table( 'comments' );
		$items          = editorial_rehearsal_table( 'items' );
		$count          = (int) $observer->get_var( $observer->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $comments, $item ) );
		$item_gone      = in_array( 'delete_item', array( $holder, $contender ), true );
		// A reply first makes the contender's delete a placeholder update, not a row delete.
		$soft_removed   = 'reply' === $holder && 'delete_comment' === $contender;
		$expected_count = $soft_removed ? 2 : ( $item_gone ? ( 'create' === $holder ? 2 : 1 ) : 0 );
		editorial_rehearsal_assert( '' === $observer->last_error && $expected_count === $count, 'Comment serialized row count differed:' . $holder . '/' . $contender . ':expected=' . $expected_count . ':actual=' . $count );
		editorial_rehearsal_assert( ( $item_gone ? '0' : '1' ) === $observer->get_var( $observer->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d', $items, $item ) ) && '' === $observer->last_error, 'Comment race item state differed.' );
		return array(
			'holder'                => $holder,
			'contender'             => $contender,
			'native_item_wait'      => true,
			'retained_comment_rows' => $count,
		);
	} finally {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore original disposable session.
		$GLOBALS['wpdb'] = $original;
		if ( is_resource( $process ) ) {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_terminate -- Stop only the fixture's direct child.
			proc_terminate( $process, 15 );
			$deadline = microtime( true ) + 1.0;
			do {
				$status = proc_get_status( $process );
				if ( ! $status['running'] ) {
					break;
				}
				usleep( 10000 );
			} while ( microtime( true ) < $deadline );
			if ( $status['running'] ) {
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_terminate -- Escalate only the fixture's unreaped direct child.
				proc_terminate( $process, 9 );
			}
			proc_close( $process );
		}
		if ( true === Free_Library_Transaction_State::is_active( $db ) ) {
			$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
		}
		$db->close();
		$observer->close();
		foreach ( array( 'stdout', 'stderr', 'attempting', 'connection', 'holder_done' ) as $name ) {
			$path = $directory . '/' . $name;
			if ( is_file( $path ) && ! is_link( $path ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Exact owned native marker/output.
				unlink( $path );
			}
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Exact owned empty native barrier.
		editorial_rehearsal_assert( rmdir( $directory ), 'Comment race barrier cleanup failed.' );
	}
}

/**
 * Selected real-driver controls plus four ordered coordination proofs.
 *
 * @param array $users Disposable WordPress principals.
 * @return array Finite native acceptance evidence.
 */
function editorial_rehearsal_comment_ownership( array $users ): array {
	global $wpdb;
	$original = $wpdb;
	$previous = get_current_user_id();
	wp_set_current_user( $users['admin'] );
	editorial_comment_ownership_load_db();
	$db = new Editorial_Comment_Ownership_DB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
	$db->set_prefix( $original->prefix );
	$observer         = editorial_rehearsal_prepare_child_db();
	$comments         = editorial_rehearsal_table( 'comments' );
	$cases            = 0;
	$completion       = $db->get_var( 'SELECT @@SESSION.completion_type' );
	$completion_modes = array(
		'0'        => 0,
		'NO_CHAIN' => 0,
		'1'        => 1,
		'CHAIN'    => 1,
		'2'        => 2,
		'RELEASE'  => 2,
	);
	editorial_rehearsal_assert( is_string( $completion ) && array_key_exists( $completion, $completion_modes ), 'Comment session completion mode unavailable.' );
	$completion = $completion_modes[ $completion ];
	editorial_rehearsal_assert( 0 === $db->query( 'SET SESSION completion_type = 1' ), 'Comment chain-mode preparation failed.' );
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolated session exercises the actual controller.
	$GLOBALS['wpdb'] = $db;
	try {
		$item = editorial_rehearsal_item( 'comment-owned-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
		$root = editorial_comment_ownership_seed( $item, $users['admin'] );
		foreach ( array( 'create', 'reply', 'update' ) as $actor ) {
			$response = editorial_comment_ownership_call( $actor, $item, $root );
			editorial_rehearsal_assert( $response instanceof WP_REST_Response && ( 'update' === $actor ? 200 : 201 ) === $response->get_status() && false === Free_Library_Transaction_State::is_active( $db ) && false === $db->suppress_errors, 'Comment healthy mutation lost response/idle/diagnostic state.' );
			++$cases;
		}
		foreach ( array( 'create', 'update', 'delete_comment' ) as $actor ) {
			editorial_rehearsal_assert( 0 === $db->query( 'START TRANSACTION' ), 'Comment borrowed transaction preparation failed.' );
			$sentinel = editorial_comment_ownership_seed( $item, $users['admin'] );
			$response = editorial_comment_ownership_call( $actor, $item, $root );
			editorial_rehearsal_assert( is_wp_error( $response ) && 'comment_transaction_not_owned' === $response->get_error_code() && true === Free_Library_Transaction_State::is_active( $db ), 'Comment mutation ended or accepted borrowed ownership.' );
			editorial_rehearsal_assert( '0' === $observer->get_var( $observer->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d', $comments, $sentinel ) ), 'Comment mutation committed caller sentinel.' );
			editorial_rehearsal_assert( 0 === $db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ) && false === Free_Library_Transaction_State::is_active( $db ), 'Caller could not roll back its own comment sentinel.' );
			editorial_rehearsal_assert( '0' === $db->get_var( $db->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d', $comments, $sentinel ) ), 'Caller sentinel survived rollback.' );
			++$cases;
		}
		foreach ( array( 'insert_diagnostic', 'commit_before_send' ) as $fault ) {
			$before    = $observer->get_var( $observer->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $comments, $item ) );
			$db->fault = $fault;
			$response  = editorial_comment_ownership_call( 'create', $item, $root );
			$db->fault = '';
			editorial_rehearsal_assert( is_wp_error( $response ) && false === Free_Library_Transaction_State::is_active( $db ) && $before === $observer->get_var( $observer->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $comments, $item ) ), 'Comment native owned fault did not roll back actual insert.' );
			++$cases;
		}
		$foreign  = editorial_rehearsal_item( 'comment-foreign-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
		$valid    = editorial_comment_ownership_seed( $item, $users['admin'], $root );
		$invalid  = editorial_comment_ownership_seed( $foreign, $users['admin'], $root );
		$selected = $observer->prepare( 'SELECT * FROM %i WHERE id IN (%d,%d,%d) ORDER BY id', $comments, $root, $valid, $invalid );
		$before   = $observer->get_results( $selected, ARRAY_A );
		$preimage = array_column( $before, null, 'id' );
		// A commented root becomes an exact placeholder; its replies stay, whoever owns them.
		$response = editorial_comment_ownership_call( 'delete_comment', $item, $root );
		$rows     = array_column( $observer->get_results( $selected, ARRAY_A ), null, 'id' );
		editorial_rehearsal_assert(
			$response instanceof WP_REST_Response && 200 === $response->get_status() && false === Free_Library_Transaction_State::is_active( $db )
			&& '' === $rows[ $root ]['content'] && '0' === (string) $rows[ $root ]['user_id'] && '0' === (string) $rows[ $root ]['rating'] && 'removed' === $rows[ $root ]['status']
			&& $preimage[ $valid ] === $rows[ $valid ] && $preimage[ $invalid ] === $rows[ $invalid ],
			'Comment soft removal did not keep replies behind an exact placeholder.'
		);
		++$cases;
		// Restore the root exactly, then fail after the actual placeholder UPDATE:
		// the owned transaction must restore every row it touched.
		editorial_rehearsal_assert( 1 === $observer->update( $comments, $preimage[ $root ], array( 'id' => $root ) ), 'Comment corrupt fixture preimage restore failed.' );
		$db->fault = 'update_diagnostic';
		$response  = editorial_comment_ownership_call( 'delete_comment', $item, $root );
		$db->fault = '';
		editorial_rehearsal_assert( is_wp_error( $response ) && false === Free_Library_Transaction_State::is_active( $db ) && $before === $observer->get_results( $selected, ARRAY_A ), 'Comment failed placeholder update did not restore every touched row.' );
		++$cases;
		$remaining = $observer->get_col( $observer->prepare( 'SELECT id FROM %i WHERE parent_id = %d', $comments, $root ) );
		editorial_rehearsal_assert( is_array( $remaining ) && array() !== $remaining, 'Comment leaf fixture children missing.' );
		foreach ( $remaining as $child_id ) {
			editorial_rehearsal_assert( 1 === $db->delete( $comments, array( 'id' => (int) $child_id ), array( '%d' ) ), 'Comment leaf fixture removal failed.' );
		}
		$response = editorial_comment_ownership_call( 'delete_comment', $item, $root );
		editorial_rehearsal_assert( $response instanceof WP_REST_Response && 200 === $response->get_status() && '0' === $observer->get_var( $observer->prepare( 'SELECT COUNT(*) FROM %i WHERE parent_id = %d OR id = %d', $comments, $root, $root ) ) && false === Free_Library_Transaction_State::is_active( $db ), 'Comment leaf deletion did not commit.' );
		++$cases;
	} finally {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore disposable original connection.
		$GLOBALS['wpdb'] = $original;
		if ( true === Free_Library_Transaction_State::is_active( $db ) ) {
			$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
		}
		$db->query( 'SET SESSION completion_type = ' . (int) $completion ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Closed validated native session enum.
		$db->close();
		$observer->close();
	}
	$races = array();
	try {
		foreach ( array( array( 'delete_comment', 'reply' ), array( 'reply', 'delete_comment' ), array( 'delete_item', 'create' ), array( 'create', 'delete_item' ) ) as $pair ) {
			$item    = editorial_rehearsal_item( 'comment-race-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
			$root    = editorial_comment_ownership_seed( $item, $users['admin'] );
			$races[] = editorial_comment_ownership_race( $pair[0], $pair[1], $item, $root );
		}
	} finally {
		wp_set_current_user( $previous );
	}
	return array(
		'cases'                      => $cases,
		'ordered_races'              => $races,
		'native_waits_proved'        => true,
		'existing_comment_retention' => true,
		'installed_provider'         => false,
	);
}
