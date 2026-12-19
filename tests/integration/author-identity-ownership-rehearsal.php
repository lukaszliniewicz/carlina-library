<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- The fixed native fixture keeps its finite driver injector and assertions together.
/**
 * Real WordPress connections for the user-backed author resolver's owner fence.
 *
 * @package Free_Library_Tests
 */

// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed -- This fixed native fixture keeps its finite driver injector and assertions together.

/** Records actual native statements and fires one selected handoff. */
final class Editorial_Author_Identity_Owner_WPDB extends wpdb {

	/**
	 * Actual native acknowledgments.
	 *
	 * @var list<array{operation:string,result:int|bool|null}>
	 */
	public array $identity_events = array();
	/**
	 * Finite selected fault point.
	 *
	 * @var string
	 */
	public string $identity_fault_point = '';
	/**
	 * One-shot fixture callback.
	 *
	 * @var Closure|null
	 */
	public ?Closure $identity_fault_callback = null;
	/**
	 * Exact canonical author table.
	 *
	 * @var string
	 */
	public string $identity_authors_table = '';

	/**
	 * Preserve the native preparer and optionally hand off after its result.
	 *
	 * @param mixed $query Native SQL template.
	 * @param mixed ...$args Native placeholder values.
	 * @return string|void Native prepared SQL or refusal.
	 */
	public function prepare( $query, ...$args ) {
		$result = parent::prepare( $query, ...$args );
		if ( 'during_prepare' === $this->identity_fault_point && is_string( $result ) && 'user_lock' === $this->identity_operation( $result ) ) {
			$this->identity_handoff();
		}
		return $result;
	}

	/**
	 * Execute through real wpdb before the finite post-call hook.
	 *
	 * @param mixed $query Native SQL statement.
	 * @return int|bool Native affected-row acknowledgment or failure.
	 */
	public function query( $query ) {
		$result                  = parent::query( $query );
		$operation               = $this->identity_operation( (string) $query );
		$this->identity_events[] = array(
			'operation' => $operation,
			'result'    => is_int( $result ) || is_bool( $result ) ? $result : null,
		);
		$selected                = match ( $this->identity_fault_point ) {
			'after_start' => 'start',
			'after_user_lock' => 'user_lock',
			'after_insert' => 'insert',
			'after_commit', 'same_after_commit' => 'commit',
			default => '',
		};
		if ( '' !== $selected && $operation === $selected ) {
			$this->identity_handoff();
		}
		return $result;
	}

	/** Fire only the armed fixture callback, including during nested setup SQL. */
	private function identity_handoff(): void {
		$callback                      = $this->identity_fault_callback;
		$this->identity_fault_callback = null;
		if ( $callback instanceof Closure ) {
			$callback();
		}
	}

	/**
	 * Classify statements without retaining SQL or native diagnostics in results.
	 *
	 * @param string $query Observed statement.
	 * @return string Finite operation label.
	 */
	private function identity_operation( string $query ): string {
		$sql = strtoupper( trim( (string) preg_replace( '/\s+/', ' ', $query ) ) );
		foreach ( array(
			'START TRANSACTION'                => 'start',
			'COMMIT AND NO CHAIN NO RELEASE'   => 'commit',
			'ROLLBACK AND NO CHAIN NO RELEASE' => 'rollback',
		) as $control => $label ) {
			if ( $sql === $control ) {
				return $label;
			}
		}
		if ( str_starts_with( $sql, 'SELECT ID FROM ' ) && str_contains( $sql, strtoupper( $this->users ) ) && str_contains( $sql, ' FOR UPDATE' ) ) {
			return 'user_lock';
		}
		if ( '' !== $this->identity_authors_table && str_starts_with( $sql, 'INSERT INTO ' ) && str_contains( $sql, strtoupper( $this->identity_authors_table ) ) ) {
			return 'insert';
		}
		return 'other';
	}
}

/**
 * Observe actual persistence and transaction ownership on independent sessions.
 *
 * @param array<string,int> $users Installed synthetic principals.
 * @return array<string,array<string,int|string>> Measurements after behavioral assertions.
 */
function editorial_rehearsal_author_identity_ownership( array $users ): array {
	$observer = $GLOBALS['wpdb'];
	$authors  = editorial_rehearsal_table( 'authors' );
	$previous = get_current_user_id();
	wp_set_current_user( $users['admin'] );
	// Initialize the ordinary locale/context before arming driver handoffs.
	__( 'Network user not found.', 'free-library' );
	$measurements = array();
	$points       = array( 'after_start', 'after_user_lock', 'during_prepare', 'after_insert', 'after_commit', 'same_after_commit', 'inherited' );
	try {
		foreach ( $points as $point ) {
			$suffix = bin2hex( random_bytes( 5 ) );
			$user   = wp_insert_user(
				array(
					'user_login'   => 'identity_' . $suffix,
					'user_pass'    => 'synthetic-identity-password',
					'user_email'   => 'identity-' . $suffix . '@example.invalid',
					'role'         => 'subscriber',
					'display_name' => 'Synthetic identity ' . $suffix,
				)
			);
			editorial_rehearsal_assert( is_int( $user ) && $user > 0, 'Native identity principal seed failed.' );
			$marker = 'free_library_identity_owner_' . $suffix;
			editorial_rehearsal_assert(
				1 === $observer->insert(
					$observer->options,
					array(
						'option_name'  => $marker,
						'option_value' => 'initial',
						'autoload'     => 'off',
					)
				),
				'Native unrelated marker seed failed.'
			);
			$later_marker = 'same_after_commit' === $point ? $marker . '_later' : $marker;
			if ( $later_marker !== $marker ) {
				editorial_rehearsal_assert(
					1 === $observer->insert(
						$observer->options,
						array(
							'option_name'  => $later_marker,
							'option_value' => 'initial',
							'autoload'     => 'off',
						)
					),
					'Native postcommit marker seed failed.'
				);
			}
			$actor = new Editorial_Author_Identity_Owner_WPDB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
			$other = new Editorial_Author_Identity_Owner_WPDB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
			$actor->set_prefix( $observer->prefix );
			$other->set_prefix( $observer->prefix );
			$actor->identity_authors_table = $authors;
			$other->identity_authors_table = $authors;
			$actor->suppress_errors( false );
			$other->suppress_errors( false );
			try {
				editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $actor ) && false === Free_Library_Transaction_State::is_active( $other ), 'Native identity sessions must start idle.' );
				$pending = 'inherited' === $point ? $actor : $other;
				editorial_rehearsal_assert( 0 === $pending->query( 'START TRANSACTION' ), 'Unrelated fixture transaction could not start.' );
				editorial_rehearsal_assert( 1 === $pending->update( $pending->options, array( 'option_value' => 'pending' ), array( 'option_name' => $marker ) ), 'Unrelated pending marker did not change.' );
				$actor->identity_events         = array();
				$other->identity_events         = array();
				$actor->identity_fault_point    = $point;
				$actor->identity_fault_callback = static function () use ( $point, $actor, $other, $later_marker ): void {
					if ( 'same_after_commit' === $point ) {
						editorial_rehearsal_assert( 0 === $actor->query( 'START TRANSACTION' ), 'Postcommit foreign scope did not start.' );
						editorial_rehearsal_assert( 1 === $actor->update( $actor->options, array( 'option_value' => 'same-session-pending' ), array( 'option_name' => $later_marker ) ), 'Postcommit foreign marker did not change.' );
						return;
					}
					// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The one-shot native fault replaces the known driver with the fixture's unrelated active session.
					$GLOBALS['wpdb'] = $other;
					if ( 'after_commit' === $point ) {
						$other->last_error = 'synthetic replacement diagnostic';
					}
				};
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Invoke the actual resolver on its explicitly owned native actor.
				$GLOBALS['wpdb'] = $actor;
				$result          = ( new Free_Library_Network_Author_Service() )->ensure( $user );
				$events          = $actor->identity_events;
				$other_events    = $other->identity_events;
				$armed           = null === $actor->identity_fault_callback;
				editorial_rehearsal_assert( ( in_array( $point, array( 'same_after_commit', 'inherited' ), true ) ? $actor : $other ) === ( $GLOBALS['wpdb'] ?? null ), 'Resolver changed the ambient native driver after its handoff.' );
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the independent observer before assertions and fixture cleanup.
				$GLOBALS['wpdb'] = $observer;
				editorial_rehearsal_assert( $result instanceof WP_Error, 'Native ownership fault reported success: ' . $point );
				$expected_code = 'inherited' === $point ? 'rest_network_author_transaction_active' : ( in_array( $point, array( 'after_commit', 'same_after_commit' ), true ) ? 'rest_network_author_commit_failed' : 'rest_network_author_transaction_failed' );
				editorial_rehearsal_assert( $expected_code === $result->get_error_code() && array( 'status' => 'inherited' === $point ? 409 : 503 ) === $result->get_error_data(), 'Native ownership fault lost its finite response: ' . $point );
				editorial_rehearsal_assert( 'inherited' === $point || $armed, 'Native ownership hook did not run: ' . $point );
				editorial_rehearsal_assert( array() === $other_events, 'The unrelated replacement received resolver SQL: ' . $point );
				editorial_rehearsal_assert( ( 'after_commit' === $point ? 'synthetic replacement diagnostic' : '' ) === $other->last_error, 'The unrelated replacement diagnostic was changed.' );
				editorial_rehearsal_assert( false === $actor->suppress_errors && false === $other->suppress_errors, 'Native ownership fault did not restore suppression.' );
				$committed = in_array( $point, array( 'after_commit', 'same_after_commit' ), true );
				$count     = $observer->get_var( $observer->prepare( 'SELECT COUNT(*) FROM %i WHERE network_user_id = %d', $authors, $user ) );
				editorial_rehearsal_assert( '' === $observer->last_error && is_numeric( $count ) && ( $committed ? 1 : 0 ) === (int) $count, 'Native identity durability disagrees with acknowledged ownership: ' . $point );
				$controls = array_values( array_filter( $events, static fn( array $event ): bool => in_array( $event['operation'], array( 'start', 'commit', 'rollback' ), true ) ) );
				foreach ( $controls as $control ) {
					editorial_rehearsal_assert( 0 === $control['result'], 'Native transaction control was not a real zero-row acknowledgment.' );
				}
				$rollbacks = count( array_filter( $controls, static fn( array $event ): bool => 'rollback' === $event['operation'] ) );
				editorial_rehearsal_assert( ( ! $committed && 'inherited' !== $point ? 1 : 0 ) === $rollbacks, 'Native ownership cleanup was retried or ended later work: ' . $point );
				if ( 'inherited' === $point ) {
					editorial_rehearsal_assert( array() === $controls, 'Inherited native transaction received a completion control.' );
				}
				if ( 'during_prepare' === $point ) {
					editorial_rehearsal_assert( array() === array_filter( $events, static fn( array $event ): bool => 'user_lock' === $event['operation'] ), 'Lost preparation context still executed the user lock.' );
				}
				$actor_active = Free_Library_Transaction_State::is_active( $actor );
				$other_active = Free_Library_Transaction_State::is_active( $other );
				editorial_rehearsal_assert( ( in_array( $point, array( 'inherited', 'same_after_commit' ), true ) ? true : false ) === $actor_active, 'Original native ownership did not end exactly its own scope: ' . $point );
				editorial_rehearsal_assert( ( 'inherited' === $point ? false : true ) === $other_active, 'Unrelated native transaction was completed: ' . $point );
				$marker_owner    = 'same_after_commit' === $point || 'inherited' === $point ? $actor : $other;
				$expected_marker = 'same_after_commit' === $point ? 'same-session-pending' : 'pending';
				$checked_marker  = 'same_after_commit' === $point ? $later_marker : $marker;
				editorial_rehearsal_assert( $expected_marker === $marker_owner->get_var( $marker_owner->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $marker_owner->options, $checked_marker ) ), 'Foreign native pending data was lost.' );
				editorial_rehearsal_assert( 'initial' === $observer->get_var( $observer->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $observer->options, $checked_marker ) ), 'Foreign native work became visible outside its transaction.' );
				if ( 'same_after_commit' === $point ) {
					editorial_rehearsal_assert( 'pending' === $other->get_var( $other->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $other->options, $marker ) ), 'Independent native pending data was lost after the new original-session scope.' );
				}
				$measurements[ $point ] = array(
					'error_code'                  => $expected_code,
					'original_rollbacks'          => $rollbacks,
					'replacement_service_queries' => count( $other_events ),
					'durable_mapping'             => (int) $count,
				);
			} finally {
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- All remaining A/B scopes belong only to this disposable fixture.
				$GLOBALS['wpdb'] = $observer;
				foreach ( array( $actor, $other ) as $connection ) {
					$connection->identity_fault_callback = null;
					$connection->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
					$connection->close();
				}
				$observer->delete( $observer->options, array( 'option_name' => $marker ) );
				if ( $later_marker !== $marker ) {
					$observer->delete( $observer->options, array( 'option_name' => $later_marker ) );
				}
			}
		}
	} finally {
		wp_set_current_user( $previous );
	}
	return $measurements;
}

/** Fixed native wpdb result injector for the owned-author acceptance fixture. */
final class Editorial_Author_REST_Result_WPDB extends wpdb /* phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound -- Keep the fixed native result injector with its owned-author acceptance fixture. */ {

	/**
	 * Bounded native acknowledgments; values contain no SQL or row content.
	 *
	 * @var list<array{operation:string,native_result:mixed,returned_result:mixed}>
	 */
	public array $native_events = array();

	/**
	 * One exact selected result substitution.
	 *
	 * @var string
	 */
	public string $result_fault = '';

	/**
	 * Exact owned tables used by this fixture.
	 *
	 * @var array{authors:string,aliases:string,relations:string}
	 */
	public array $result_tables = array(
		'authors'   => '',
		'aliases'   => '',
		'relations' => '',
	);

	/**
	 * Exact author affected by the selected operation.
	 *
	 * @var int
	 */
	public int $result_author_id = 0;

	/**
	 * Exact author and source name for the pseudonym insert.
	 *
	 * @var int
	 */
	public int $result_alias_owner_id = 0;

	/**
	 * Synthetic source name for the pseudonym insert.
	 *
	 * @var string
	 */
	public string $result_alias_name = '';

	/**
	 * Identity of the exact prepared locked-author query.
	 *
	 * @var string
	 */
	public string $result_locked_row_hash = '';

	/**
	 * Identity of the exact prepared reference-count query.
	 *
	 * @var string
	 */
	public string $result_reference_count_hash = '';

	/**
	 * Number of selected result substitutions actually made.
	 *
	 * @var int
	 */
	public int $result_fault_hits = 0;

	/**
	 * Record only native transaction-control acknowledgments.
	 *
	 * @param mixed $query Native SQL statement.
	 * @return int|bool Native acknowledgment or failure.
	 */
	public function query( $query ) {
		$result = parent::query( $query );
		$sql    = strtoupper( trim( (string) preg_replace( '/\s+/', ' ', (string) $query ) ) );
		$label  = match ( $sql ) {
			'START TRANSACTION'                => 'start',
			'COMMIT AND NO CHAIN NO RELEASE'   => 'commit',
			'ROLLBACK AND NO CHAIN NO RELEASE' => 'rollback',
			default                            => '',
		};
		if ( '' !== $label ) {
			$this->native_events[] = array(
				'operation'       => $label,
				'native_result'   => $result,
				'returned_result' => $result,
			);
		}
		return $result;
	}

	/**
	 * Perform the real alias insert before the one exact synthetic refusal.
	 *
	 * @param string       $table Table name.
	 * @param array        $data Column data.
	 * @param array|string $format Optional value formats.
	 * @return int|false Native acknowledgment or the selected refusal.
	 */
	public function insert( $table, $data, $format = null ) {
		$result = parent::insert( $table, $data, $format );
		$exact  = $table === $this->result_tables['aliases']
			&& is_array( $data )
			&& $this->result_same_id( $data['author_id'] ?? null, $this->result_alias_owner_id )
			&& ( $data['alias_name'] ?? null ) === $this->result_alias_name
			&& 'pseudonym' === ( $data['type'] ?? null );
		if ( ! $exact ) {
			return $result;
		}

		editorial_rehearsal_assert( 1 === $result, 'Native pseudonym insert did not acknowledge exactly one row.' );
		$returned = $result;
		if ( 'alias_insert_zero' === $this->result_fault ) {
			$this->result_fault = '';
			++$this->result_fault_hits;
			$returned = 0;
		}
		$this->native_events[] = array(
			'operation'       => 'alias_insert',
			'native_result'   => $result,
			'returned_result' => $returned,
		);
		return $returned;
	}

	/**
	 * Perform exact native deletes before any selected acknowledgment change.
	 *
	 * @param string       $table Table name.
	 * @param array        $where Exact where values.
	 * @param array|string $where_format Optional where formats.
	 * @return int|false|bool Native acknowledgment or the selected substitution.
	 */
	public function delete( $table, $where, $where_format = null ) {
		$result    = parent::delete( $table, $where, $where_format );
		$operation = '';
		if ( is_array( $where ) && $table === $this->result_tables['aliases'] && $this->result_same_id( $where['author_id'] ?? null, $this->result_author_id ) ) {
			$operation = 'alias_delete';
		} elseif ( is_array( $where ) && $table === $this->result_tables['authors'] && $this->result_same_id( $where['id'] ?? null, $this->result_author_id ) ) {
			$operation = 'author_delete';
		} elseif ( is_array( $where ) && $table === $this->result_tables['relations'] && $this->result_same_id( $where['author_id'] ?? null, $this->result_author_id ) ) {
			$operation = 'relationship_cleanup';
		}
		if ( '' === $operation ) {
			return $result;
		}

		$returned = $result;
		if ( 'relationship_cleanup_true' === $this->result_fault && 'relationship_cleanup' === $operation ) {
			editorial_rehearsal_assert( 0 === $result, 'Native final relationship cleanup did not acknowledge zero rows.' );
			$this->result_fault = '';
			++$this->result_fault_hits;
			$returned = true;
		}
		$this->native_events[] = array(
			'operation'       => $operation,
			'native_result'   => $result,
			'returned_result' => $returned,
		);
		return $returned;
	}

	/**
	 * Run the locked-row read natively before substituting the requested shape.
	 *
	 * @param mixed $query Native prepared query.
	 * @param mixed $output Requested row shape.
	 * @param int   $y Optional result column.
	 * @return mixed Native row or selected malformed shape.
	 */
	public function get_row( $query = null, $output = OBJECT, $y = 0 ) {
		$result = parent::get_row( $query, $output, $y );
		if ( '' === $this->result_locked_row_hash || ! hash_equals( $this->result_locked_row_hash, hash( 'sha256', (string) $query ) ) ) {
			return $result;
		}

		$kind                  = $result instanceof stdClass ? 'object' : gettype( $result );
		$this->native_events[] = array(
			'operation'       => 'locked_author_row',
			'native_result'   => $kind,
			'returned_result' => $kind,
		);
		if ( 'locked_row_array' !== $this->result_fault ) {
			return $result;
		}

		editorial_rehearsal_assert(
			$result instanceof stdClass && $this->result_same_id( $result->id ?? null, $this->result_author_id ),
			'Native locked-author read did not return the exact owned row.'
		);
		$this->result_fault = '';
		++$this->result_fault_hits;
		$this->native_events[ count( $this->native_events ) - 1 ]['returned_result'] = 'array';
		return array( 'id' => $this->result_author_id );
	}

	/**
	 * Run the exact reference-count read natively before a selected substitution.
	 *
	 * @param mixed $query Native prepared query.
	 * @param int   $x Optional result column.
	 * @param int   $y Optional result row.
	 * @return mixed Native value or selected malformed value.
	 */
	public function get_var( $query = null, $x = 0, $y = 0 ) {
		$result = parent::get_var( $query, $x, $y );
		if ( '' === $this->result_reference_count_hash || ! hash_equals( $this->result_reference_count_hash, hash( 'sha256', (string) $query ) ) ) {
			return $result;
		}

		$this->native_events[] = array(
			'operation'       => 'reference_count',
			'native_result'   => $result,
			'returned_result' => $result,
		);
		if ( 'reference_count_empty' !== $this->result_fault ) {
			return $result;
		}

		editorial_rehearsal_assert( in_array( $result, array( 0, '0' ), true ), 'Native reference count did not acknowledge zero.' );
		$this->result_fault = '';
		++$this->result_fault_hits;
		$this->native_events[ count( $this->native_events ) - 1 ]['returned_result'] = '';
		return '';
	}

	/**
	 * Compare only the exact native ID representations returned for owned rows.
	 *
	 * @param mixed $value Native ID representation.
	 * @param int   $expected Exact owned ID.
	 * @return bool Whether the value is the exact expected ID.
	 */
	private function result_same_id( $value, int $expected ): bool {
		return $value === $expected || ( is_string( $value ) && (string) $expected === $value );
	}
}

/**
 * Exercise seven fixed author REST outcomes on fresh real native connections.
 *
 * @param array<string,int> $users Runner-owned WordPress principals.
 * @return array<string,array{passed:bool}> Compact outcome flags only.
 */
function editorial_rehearsal_author_rest_native_results( array $users ): array {
	$observer        = $GLOBALS['wpdb'] ?? null;
	$original_global = $observer;
	editorial_rehearsal_assert( $observer instanceof wpdb, 'Author REST rehearsal requires the current native wpdb owner.' );
	$original_error          = $observer->last_error;
	$original_query          = $observer->last_query;
	$original_last_result    = $observer->last_result;
	$original_num_rows       = $observer->num_rows;
	$original_rows_affected  = $observer->rows_affected;
	$original_insert_id      = $observer->insert_id;
	$original_suppressed     = $observer->suppress_errors;
	$original_query_log      = $observer->queries ?? null;
	$previous_user           = get_current_user_id();
	$baseline_counts         = array();
	$baseline_census         = array();
	$tables                  = array(
		'authors'   => editorial_rehearsal_table( 'authors' ),
		'aliases'   => editorial_rehearsal_table( 'author_aliases' ),
		'relations' => editorial_rehearsal_table( 'item_author_relationships' ),
		'items'     => editorial_rehearsal_table( 'items' ),
	);
	$delete_guard_author_ids = array();
	$delete_guard            = static function ( $allowed, $author_id ) use ( &$delete_guard_author_ids ) {
		$delete_guard_author_ids[] = (int) $author_id;
		return $allowed;
	};
	$measurements            = array();

	$read_rows                   = static function ( $connection, string $table, string $column, int $id ): array {
		$connection->last_error = '';
		$query                  = $connection->prepare( 'SELECT * FROM %i WHERE %i = %d ORDER BY id ASC', $table, $column, $id );
		$rows                   = is_string( $query ) ? $connection->get_results( $query, ARRAY_A ) : null;
		editorial_rehearsal_assert( is_array( $rows ) && '' === (string) $connection->last_error, 'Author REST native census read failed.' );
		return $rows;
	};
	$owned_census                = static function ( $connection, array $author_ids, array $item_ids ) use ( $read_rows, $tables ): array {
		$authors   = array();
		$aliases   = array();
		$relations = array();
		$items     = array();
		foreach ( array_values( array_unique( $author_ids ) ) as $author_id ) {
			$authors   = array_merge( $authors, $read_rows( $connection, $tables['authors'], 'id', (int) $author_id ) );
			$aliases   = array_merge( $aliases, $read_rows( $connection, $tables['aliases'], 'author_id', (int) $author_id ) );
			$relations = array_merge( $relations, $read_rows( $connection, $tables['relations'], 'author_id', (int) $author_id ) );
		}
		foreach ( array_values( array_unique( $item_ids ) ) as $item_id ) {
			$items     = array_merge( $items, $read_rows( $connection, $tables['items'], 'id', (int) $item_id ) );
			$relations = array_merge( $relations, $read_rows( $connection, $tables['relations'], 'item_id', (int) $item_id ) );
		}
		foreach ( array(
			'authors'   => &$authors,
			'aliases'   => &$aliases,
			'relations' => &$relations,
			'items'     => &$items,
		) as &$rows ) {
			$unique = array();
			foreach ( $rows as $row ) {
				$unique[ (string) $row['id'] ] = $row;
			}
			ksort( $unique, SORT_NUMERIC );
			$rows = array_values( $unique );
		}
		unset( $rows );
		return array(
			'authors'   => $authors,
			'aliases'   => $aliases,
			'relations' => $relations,
			'items'     => $items,
		);
	};
	$table_counts                = static function ( $connection ) use ( $tables ): array {
		$counts = array();
		foreach ( $tables as $logical => $table ) {
			$connection->last_error = '';
			$query                  = $connection->prepare( 'SELECT COUNT(*) FROM %i', $table );
			$count                  = is_string( $query ) ? $connection->get_var( $query ) : null;
			editorial_rehearsal_assert( is_numeric( $count ) && '' === (string) $connection->last_error, 'Author REST native table count failed.' );
			$counts[ $logical ] = (int) $count;
		}
		return $counts;
	};
	$full_table_census           = static function ( $connection ) use ( $tables ): array {
		$census = array();
		foreach ( $tables as $logical => $table ) {
			$connection->last_error = '';
			$query                  = $connection->prepare( 'SELECT * FROM %i ORDER BY id ASC LIMIT 10001', $table );
			$rows                   = is_string( $query ) ? $connection->get_results( $query, ARRAY_A ) : null;
			editorial_rehearsal_assert( is_array( $rows ) && count( $rows ) <= 10000 && '' === (string) $connection->last_error, 'Author REST full native census was unavailable or exceeded its bound.' );
			$census[ $logical ] = $rows;
		}
		return $census;
	};
	$assert_count_delta          = static function ( array $before, array $after, array $delta ): void {
		foreach ( $before as $table => $count ) {
			editorial_rehearsal_assert( ( $count + ( $delta[ $table ] ?? 0 ) ) === $after[ $table ], 'Author REST native table count changed unexpectedly.' );
		}
	};
	$native_connection_identity  = static function ( $connection ): array {
		$connection->last_error = '';
		$database               = $connection->get_var( 'SELECT DATABASE()' );
		$connection_id          = $connection->get_var( 'SELECT CONNECTION_ID()' );
		editorial_rehearsal_assert(
			defined( 'DB_NAME' ) && DB_NAME === $database && is_numeric( $connection_id ) && (int) $connection_id > 0 && '' === (string) $connection->last_error,
			'Author REST connection identity did not match the admitted database.'
		);
		return array(
			'database'      => (string) $database,
			'connection_id' => (int) $connection_id,
		);
	};
	$event_rows                  = static function ( Editorial_Author_REST_Result_WPDB $actor, string $operation ): array {
		return array_values( array_filter( $actor->native_events, static fn( array $event ): bool => $operation === $event['operation'] ) );
	};
	$assert_controls             = static function ( Editorial_Author_REST_Result_WPDB $actor, bool $committed ) use ( $event_rows ): void {
		$controls = array_values( array_filter( $actor->native_events, static fn( array $event ): bool => in_array( $event['operation'], array( 'start', 'commit', 'rollback' ), true ) ) );
		foreach ( $controls as $control ) {
			editorial_rehearsal_assert( 0 === $control['native_result'] && $control['native_result'] === $control['returned_result'], 'Author REST native transaction control was not an ordinary zero-row acknowledgment.' );
		}
		$starts    = count( $event_rows( $actor, 'start' ) );
		$commits   = count( $event_rows( $actor, 'commit' ) );
		$rollbacks = count( $event_rows( $actor, 'rollback' ) );
		editorial_rehearsal_assert( 1 === $starts && ( $committed ? 1 : 0 ) === $commits && ( $committed ? 0 : 1 ) === $rollbacks, 'Author REST native transaction ownership did not match the result.' );
	};
	$assert_error                = static function ( $result, string $code, int $status ): void {
		editorial_rehearsal_assert( is_wp_error( $result ), 'Author REST fault unexpectedly completed successfully.' );
		$data = $result->get_error_data();
		editorial_rehearsal_assert( $result->get_error_code() === $code && is_array( $data ) && (int) ( $data['status'] ?? 0 ) === $status, 'Author REST fault lost its established finite response.' );
	};
	$assert_success              = static function ( $result ): void {
		editorial_rehearsal_assert( $result instanceof WP_REST_Response && 200 === $result->get_status(), 'Author REST native success did not complete its ordinary response.' );
	};
	$assert_empty_item_ownership = static function ( array $item_ids ): void {
		editorial_rehearsal_assert( array() === $item_ids, 'Author REST native case unexpectedly owns an item seed.' );
	};
	$cleanup_owned               = static function ( array $author_ids, array $item_ids ) use ( $observer, $tables ): void {
		foreach ( array_values( array_unique( $author_ids ) ) as $author_id ) {
			$observer->delete( $tables['relations'], array( 'author_id' => (int) $author_id ), array( '%d' ) );
			$observer->delete( $tables['aliases'], array( 'author_id' => (int) $author_id ), array( '%d' ) );
			$observer->delete( $tables['authors'], array( 'id' => (int) $author_id ), array( '%d' ) );
		}
		foreach ( array_values( array_unique( $item_ids ) ) as $item_id ) {
			$observer->delete( $tables['relations'], array( 'item_id' => (int) $item_id ), array( '%d' ) );
			$observer->delete( $tables['items'], array( 'id' => (int) $item_id ), array( '%d' ) );
		}
		editorial_rehearsal_assert( '' === (string) $observer->last_error, 'Author REST native fixture cleanup failed.' );
	};

	$run_case = static function ( string $name, callable $seed, callable $verify ) use ( $observer, $tables, $owned_census, $table_counts, $full_table_census, $cleanup_owned, $native_connection_identity, $event_rows, $assert_controls, $assert_error, $assert_success, $assert_count_delta, $delete_guard, &$delete_guard_author_ids, &$measurements, &$baseline_counts, &$baseline_census ): void {
		$author_ids        = array();
		$item_ids          = array();
		$actor             = null;
		$actor_diagnostics = array();
		try {
			editorial_rehearsal_assert( ( $GLOBALS['wpdb'] ?? null ) === $observer && false === Free_Library_Transaction_State::is_active( $observer ), 'Author REST native observer is not the idle current owner.' );
			$setup             = $seed( $author_ids, $item_ids );
			$before            = $owned_census( $observer, $author_ids, $item_ids );
			$counts_before     = $table_counts( $observer );
			$observer_identity = $native_connection_identity( $observer );
			$actor             = new Editorial_Author_REST_Result_WPDB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
			$actor->set_prefix( $observer->prefix );
			$actor->suppress_errors( false );
			$actor_identity = $native_connection_identity( $actor );
			editorial_rehearsal_assert( $actor->prefix === $observer->prefix && $actor_identity['database'] === $observer_identity['database'] && $actor_identity['connection_id'] !== $observer_identity['connection_id'], 'Author REST actor was not an exact independent native connection.' );
			$actor_diagnostics            = array(
				'last_error'      => $actor->last_error,
				'last_query'      => $actor->last_query,
				'suppress_errors' => $actor->suppress_errors,
			);
			$actor->result_tables         = array(
				'authors'   => $tables['authors'],
				'aliases'   => $tables['aliases'],
				'relations' => $tables['relations'],
			);
			$actor->result_author_id      = (int) ( $setup['target_author_id'] ?? 0 );
			$actor->result_alias_owner_id = (int) ( $setup['alias_owner_id'] ?? 0 );
			$actor->result_alias_name     = (string) ( $setup['alias_name'] ?? '' );
			$actor->result_fault          = (string) ( $setup['fault'] ?? '' );
			if ( isset( $setup['locked_slug'] ) ) {
				$query = $actor->prepare( 'SELECT * FROM %i WHERE slug = %s FOR UPDATE', $tables['authors'], $setup['locked_slug'] );
				editorial_rehearsal_assert( is_string( $query ) && '' !== $query, 'Author REST locked-row query identity could not be prepared.' );
				$actor->result_locked_row_hash = hash( 'sha256', $query );
			}
			if ( isset( $setup['reference_count_id'] ) ) {
				$query = $actor->prepare( 'SELECT COUNT(*) FROM %i WHERE author_id = %d', $tables['relations'], (int) $setup['reference_count_id'] );
				editorial_rehearsal_assert( is_string( $query ) && '' !== $query, 'Author REST reference-count query identity could not be prepared.' );
				$actor->result_reference_count_hash = hash( 'sha256', $query );
			}
			$delete_guard_author_ids = array();
			add_filter( 'free_library_author_delete_guard', $delete_guard, PHP_INT_MAX, 2 );
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Invoke the real controller on this explicitly owned native actor.
			$GLOBALS['wpdb'] = $actor;
			$result          = $setup['invoke']();
			editorial_rehearsal_assert( ( $GLOBALS['wpdb'] ?? null ) === $actor, 'Author REST operation replaced its captured native actor.' );
			editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $actor ) && false === Free_Library_Transaction_State::is_active( $observer ), 'Author REST operation did not leave both native connections idle.' );
			editorial_rehearsal_assert( '' === (string) $actor->last_error && $actor_diagnostics['suppress_errors'] === $actor->suppress_errors, 'Author REST operation did not preserve actor diagnostics or suppression.' );
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the captured observer before assertions and native visibility reads.
			$GLOBALS['wpdb'] = $observer;
			$after           = $owned_census( $observer, $author_ids, $item_ids );
			$counts_after    = $table_counts( $observer );
			$verify( $result, $actor, $before, $after, $counts_before, $counts_after, $delete_guard_author_ids, $event_rows, $assert_controls, $assert_error, $assert_success, $assert_count_delta );
			$measurements[ $name ] = array( 'passed' => true );
		} finally {
			remove_filter( 'free_library_author_delete_guard', $delete_guard, PHP_INT_MAX );
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the captured observer on every case exit before rollback or cleanup.
			$GLOBALS['wpdb'] = $observer;
			if ( $actor instanceof Editorial_Author_REST_Result_WPDB ) {
				if ( true === Free_Library_Transaction_State::is_active( $actor ) ) {
					$actor->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
				}
				if ( ! empty( $actor_diagnostics ) ) {
					$actor->last_error = $actor_diagnostics['last_error'];
					$actor->last_query = $actor_diagnostics['last_query'];
					$actor->suppress_errors( $actor_diagnostics['suppress_errors'] );
				}
				$actor->close();
			}
			$cleanup_owned( $author_ids, $item_ids );
			$remaining = $owned_census( $observer, $author_ids, $item_ids );
			editorial_rehearsal_assert(
				array(
					'authors'   => array(),
					'aliases'   => array(),
					'relations' => array(),
					'items'     => array(),
				) === $remaining,
				'Author REST native fixture left an owned row behind.'
			);
			editorial_rehearsal_assert( $table_counts( $observer ) === $baseline_counts, 'Author REST native fixture did not restore its table counts.' );
			editorial_rehearsal_assert( $full_table_census( $observer ) === $baseline_census, 'Author REST native fixture changed bytes in the bounded full-table census.' );
		}
	};

	try {
		$observer->last_error = '';
		$observer->last_query = '';
		editorial_rehearsal_assert(
			defined( 'DB_NAME' ) && 1 === preg_match( '/\Afl_editorial_[a-f0-9]{8}\z/D', (string) DB_NAME ),
			'Author REST rehearsal requires the runner-owned disposable database name.'
		);
		editorial_rehearsal_assert( ( $GLOBALS['wpdb'] ?? null ) === $original_global && false === Free_Library_Transaction_State::is_active( $observer ), 'Author REST rehearsal requires the current idle global database owner.' );
		$native_connection_identity( $observer );
		editorial_rehearsal_assert( isset( $users['admin'] ) && is_int( $users['admin'] ) && $users['admin'] > 0 && user_can( $users['admin'], 'manage_options' ), 'Author REST rehearsal requires the runner-owned administrator principal.' );
		wp_set_current_user( $users['admin'] );
		__( 'Author deleted successfully.', 'free-library' );
		foreach ( $tables as $table ) {
			$observer->last_error = '';
			$engine               = $observer->get_var( $observer->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s', DB_NAME, $table ) );
			editorial_rehearsal_assert( 'InnoDB' === $engine && '' === (string) $observer->last_error, 'Author REST native rehearsal requires its InnoDB fixture tables.' );
		}
		$baseline_census = $full_table_census( $observer );
		$baseline_counts = $table_counts( $observer );

		$run_case(
			'merge_success',
			static function ( array &$author_ids, array &$item_ids ) use ( $assert_empty_item_ownership ): array {
				$assert_empty_item_ownership( $item_ids );
				$suffix       = bin2hex( random_bytes( 5 ) );
				$primary_name = 'Synthetic primary ' . $suffix;
				$source_name  = 'Synthetic source ' . $suffix;
				$primary_id   = editorial_rehearsal_author( $primary_name, 'native-primary-' . $suffix, 'custom' );
				$author_ids[] = $primary_id;
				$source_id    = editorial_rehearsal_author( $source_name, 'native-source-' . $suffix, 'custom' );
				$author_ids[] = $source_id;
				return array(
					'target_author_id' => $source_id,
					'alias_owner_id'   => $primary_id,
					'alias_name'       => $source_name,
					'invoke'           => static function () use ( $primary_id, $source_id ) {
						$request = new WP_REST_Request();
						$request->set_param( 'primary_id', $primary_id );
						$request->set_param( 'merge_ids', array( $source_id ) );
						$request->set_param( 'make_pseudonyms', true );
						return ( new Free_Library_REST_Authors_Controller() )->merge_authors( $request );
					},
				);
			},
			static function ( $result, Editorial_Author_REST_Result_WPDB $actor, array $before, array $after, array $counts_before, array $counts_after, array $guard_ids, callable $event_rows, callable $assert_controls, callable $assert_error, callable $assert_success, callable $assert_count_delta ): void {
				$assert_success( $result );
				$primary     = $before['authors'][0] ?? array();
				$source_id   = (int) ( $before['authors'][1]['id'] ?? 0 );
				$source_name = $before['authors'][1]['name'] ?? null;
				editorial_rehearsal_assert( 2 === count( $before['authors'] ) && 1 === count( $after['authors'] ) && $primary === $after['authors'][0] && $source_id > 0, 'Successful pseudonym merge did not retain the exact primary author.' );
				$pseudonyms = array_values( array_filter( $after['aliases'], static fn( array $row ): bool => 'pseudonym' === $row['type'] && (int) $row['author_id'] === (int) $primary['id'] && $row['alias_name'] === $source_name ) );
				editorial_rehearsal_assert( array() === $before['aliases'] && 1 === count( $after['aliases'] ) && 1 === count( $pseudonyms ) && $before['relations'] === $after['relations'] && $before['items'] === $after['items'], 'Successful pseudonym merge did not create exactly the source-name alias or changed unrelated owned rows.' );
				$assert_count_delta(
					$counts_before,
					$counts_after,
					array(
						'authors' => -1,
						'aliases' => 1,
					)
				);
				$insertions = $event_rows( $actor, 'alias_insert' );
				$deletions  = $event_rows( $actor, 'author_delete' );
				$assert_controls( $actor, true );
				editorial_rehearsal_assert( 1 === count( $insertions ) && 1 === $insertions[0]['native_result'] && 1 === $insertions[0]['returned_result'] && 1 === count( $deletions ) && 1 === $deletions[0]['native_result'] && 1 === $deletions[0]['returned_result'] && array() === $guard_ids && 0 === $actor->result_fault_hits, 'Successful pseudonym merge did not use the ordinary native insert/delete path.' );
			},
		);

		$run_case(
			'merge_alias_insert_refusal',
			static function ( array &$author_ids, array &$item_ids ) use ( $assert_empty_item_ownership ): array {
				$assert_empty_item_ownership( $item_ids );
				$suffix       = bin2hex( random_bytes( 5 ) );
				$primary_name = 'Synthetic primary ' . $suffix;
				$source_name  = 'Synthetic source ' . $suffix;
				$primary_id   = editorial_rehearsal_author( $primary_name, 'native-primary-' . $suffix, 'custom' );
				$author_ids[] = $primary_id;
				$source_id    = editorial_rehearsal_author( $source_name, 'native-source-' . $suffix, 'custom' );
				$author_ids[] = $source_id;
				return array(
					'target_author_id' => $source_id,
					'alias_owner_id'   => $primary_id,
					'alias_name'       => $source_name,
					'fault'            => 'alias_insert_zero',
					'invoke'           => static function () use ( $primary_id, $source_id ) {
						$request = new WP_REST_Request();
						$request->set_param( 'primary_id', $primary_id );
						$request->set_param( 'merge_ids', array( $source_id ) );
						$request->set_param( 'make_pseudonyms', true );
						return ( new Free_Library_REST_Authors_Controller() )->merge_authors( $request );
					},
				);
			},
			static function ( $result, Editorial_Author_REST_Result_WPDB $actor, array $before, array $after, array $counts_before, array $counts_after, array $guard_ids, callable $event_rows, callable $assert_controls, callable $assert_error, callable $assert_success, callable $assert_count_delta ): void {
				$assert_error( $result, 'author_merge_failed', 500 );
				editorial_rehearsal_assert( $before === $after, 'Refused pseudonym merge did not restore the exact author/alias/relation preimage.' );
				$assert_count_delta( $counts_before, $counts_after, array() );
				$insertions = $event_rows( $actor, 'alias_insert' );
				$assert_controls( $actor, false );
				editorial_rehearsal_assert( 1 === count( $insertions ) && 1 === $insertions[0]['native_result'] && 0 === $insertions[0]['returned_result'] && 1 === $actor->result_fault_hits && array() === $event_rows( $actor, 'commit' ) && array() === $guard_ids, 'Alias-insert refusal did not follow one real native insert or attempted an owning commit.' );
			},
		);

		$run_case(
			'delete_locked_row_shape_refusal',
			static function ( array &$author_ids, array &$item_ids ) use ( $assert_empty_item_ownership ): array {
				$assert_empty_item_ownership( $item_ids );
				$suffix       = bin2hex( random_bytes( 5 ) );
				$name         = 'Synthetic locked author ' . $suffix;
				$slug         = 'native-locked-' . $suffix;
				$author_id    = editorial_rehearsal_author( $name, $slug, 'custom' );
				$author_ids[] = $author_id;
				return array(
					'target_author_id'   => $author_id,
					'locked_slug'        => $slug,
					'reference_count_id' => $author_id,
					'fault'              => 'locked_row_array',
					'invoke'             => static function () use ( $slug ) {
						$request = new WP_REST_Request( 'DELETE', '/free-library/v1/authors/' . $slug );
						$request->set_url_params( array( 'slug' => $slug ) );
						return ( new Free_Library_REST_Authors_Controller() )->delete_author( $request );
					},
				);
			},
			static function ( $result, Editorial_Author_REST_Result_WPDB $actor, array $before, array $after, array $counts_before, array $counts_after, array $guard_ids, callable $event_rows, callable $assert_controls, callable $assert_error, callable $assert_success, callable $assert_count_delta ): void {
				$assert_error( $result, 'rest_author_delete_failed', 500 );
				editorial_rehearsal_assert( $before === $after, 'Locked-row shape refusal did not retain the exact native preimage.' );
				$assert_count_delta( $counts_before, $counts_after, array() );
				$locked = $event_rows( $actor, 'locked_author_row' );
				$assert_controls( $actor, false );
				editorial_rehearsal_assert( 1 === count( $locked ) && 'object' === $locked[0]['native_result'] && 'array' === $locked[0]['returned_result'] && 1 === $actor->result_fault_hits && array() === $event_rows( $actor, 'reference_count' ) && array() === $guard_ids && array() === $event_rows( $actor, 'alias_delete' ) && array() === $event_rows( $actor, 'author_delete' ) && array() === $event_rows( $actor, 'relationship_cleanup' ), 'Locked-row shape refusal did not stop before the external guard, reference count, or DML.' );
			},
		);

		$run_case(
			'delete_reference_count_shape_refusal',
			static function ( array &$author_ids, array &$item_ids ) use ( $assert_empty_item_ownership ): array {
				$assert_empty_item_ownership( $item_ids );
				$suffix       = bin2hex( random_bytes( 5 ) );
				$name         = 'Synthetic count author ' . $suffix;
				$slug         = 'native-count-' . $suffix;
				$author_id    = editorial_rehearsal_author( $name, $slug, 'custom' );
				$author_ids[] = $author_id;
				return array(
					'target_author_id'   => $author_id,
					'locked_slug'        => $slug,
					'reference_count_id' => $author_id,
					'fault'              => 'reference_count_empty',
					'invoke'             => static function () use ( $slug ) {
						$request = new WP_REST_Request( 'DELETE', '/free-library/v1/authors/' . $slug );
						$request->set_url_params( array( 'slug' => $slug ) );
						return ( new Free_Library_REST_Authors_Controller() )->delete_author( $request );
					},
				);
			},
			static function ( $result, Editorial_Author_REST_Result_WPDB $actor, array $before, array $after, array $counts_before, array $counts_after, array $guard_ids, callable $event_rows, callable $assert_controls, callable $assert_error, callable $assert_success, callable $assert_count_delta ): void {
				$assert_error( $result, 'rest_author_delete_failed', 500 );
				editorial_rehearsal_assert( $before === $after, 'Reference-count shape refusal did not retain the exact native preimage.' );
				$assert_count_delta( $counts_before, $counts_after, array() );
				$counts = $event_rows( $actor, 'reference_count' );
				$assert_controls( $actor, false );
				editorial_rehearsal_assert( 1 === count( $counts ) && in_array( $counts[0]['native_result'], array( 0, '0' ), true ) && '' === $counts[0]['returned_result'] && 1 === $actor->result_fault_hits && 1 === count( $guard_ids ) && array() === $event_rows( $actor, 'alias_delete' ) && array() === $event_rows( $actor, 'author_delete' ) && array() === $event_rows( $actor, 'relationship_cleanup' ), 'Reference-count refusal did not follow the real zero read or retain the existing external-guard position.' );
			},
		);

		$run_case(
			'delete_cleanup_acknowledgment_refusal',
			static function ( array &$author_ids, array &$item_ids ) use ( $observer, $tables, $assert_empty_item_ownership ): array {
				$assert_empty_item_ownership( $item_ids );
				$suffix       = bin2hex( random_bytes( 5 ) );
				$name         = 'Synthetic cleanup author ' . $suffix;
				$slug         = 'native-cleanup-' . $suffix;
				$author_id    = editorial_rehearsal_author( $name, $slug, 'custom' );
				$author_ids[] = $author_id;
				$alias        = $observer->insert(
					$tables['aliases'],
					array(
						'author_id'  => $author_id,
						'alias_name' => 'Synthetic alternate ' . $suffix,
						'type'       => 'pseudonym',
					)
				);
				editorial_rehearsal_assert( 1 === $alias, 'Native author-delete alias seed failed.' );
				return array(
					'target_author_id'   => $author_id,
					'locked_slug'        => $slug,
					'reference_count_id' => $author_id,
					'fault'              => 'relationship_cleanup_true',
					'invoke'             => static function () use ( $slug ) {
						$request = new WP_REST_Request( 'DELETE', '/free-library/v1/authors/' . $slug );
						$request->set_url_params( array( 'slug' => $slug ) );
						return ( new Free_Library_REST_Authors_Controller() )->delete_author( $request );
					},
				);
			},
			static function ( $result, Editorial_Author_REST_Result_WPDB $actor, array $before, array $after, array $counts_before, array $counts_after, array $guard_ids, callable $event_rows, callable $assert_controls, callable $assert_error, callable $assert_success, callable $assert_count_delta ): void {
				$assert_error( $result, 'rest_author_delete_failed', 500 );
				editorial_rehearsal_assert( $before === $after, 'Final cleanup refusal did not restore exact author, alias, and relationship preimages.' );
				$assert_count_delta( $counts_before, $counts_after, array() );
				$alias_deletes        = $event_rows( $actor, 'alias_delete' );
				$author_deletes       = $event_rows( $actor, 'author_delete' );
				$relationship_cleanup = $event_rows( $actor, 'relationship_cleanup' );
				$operations           = array_column( $actor->native_events, 'operation' );
				$assert_controls( $actor, false );
				editorial_rehearsal_assert( 1 === count( $alias_deletes ) && 1 === $alias_deletes[0]['native_result'] && 1 === $alias_deletes[0]['returned_result'] && 1 === count( $author_deletes ) && 1 === $author_deletes[0]['native_result'] && 1 === count( $relationship_cleanup ) && 0 === $relationship_cleanup[0]['native_result'] && true === $relationship_cleanup[0]['returned_result'] && array_search( 'alias_delete', $operations, true ) < array_search( 'author_delete', $operations, true ) && array_search( 'author_delete', $operations, true ) < array_search( 'relationship_cleanup', $operations, true ) && 1 === $actor->result_fault_hits && 1 === count( $guard_ids ), 'Final cleanup refusal did not follow real alias and author erasure before its malformed acknowledgment.' );
			},
		);

		$run_case(
			'delete_zero_references_zero_aliases_success',
			static function ( array &$author_ids, array &$item_ids ) use ( $assert_empty_item_ownership ): array {
				$assert_empty_item_ownership( $item_ids );
				$suffix       = bin2hex( random_bytes( 5 ) );
				$name         = 'Synthetic empty author ' . $suffix;
				$slug         = 'native-empty-' . $suffix;
				$author_id    = editorial_rehearsal_author( $name, $slug, 'custom' );
				$author_ids[] = $author_id;
				return array(
					'target_author_id'   => $author_id,
					'locked_slug'        => $slug,
					'reference_count_id' => $author_id,
					'invoke'             => static function () use ( $slug ) {
						$request = new WP_REST_Request( 'DELETE', '/free-library/v1/authors/' . $slug );
						$request->set_url_params( array( 'slug' => $slug ) );
						return ( new Free_Library_REST_Authors_Controller() )->delete_author( $request );
					},
				);
			},
			static function ( $result, Editorial_Author_REST_Result_WPDB $actor, array $before, array $after, array $counts_before, array $counts_after, array $guard_ids, callable $event_rows, callable $assert_controls, callable $assert_error, callable $assert_success, callable $assert_count_delta ): void {
				$assert_success( $result );
				editorial_rehearsal_assert( 1 === count( $before['authors'] ) && array() === $after['authors'] && array() === $before['aliases'] && array() === $after['aliases'] && array() === $before['relations'] && array() === $after['relations'] && array() === $before['items'] && array() === $after['items'], 'Ordinary author deletion did not remove only its zero-reference, zero-alias target.' );
				$assert_count_delta( $counts_before, $counts_after, array( 'authors' => -1 ) );
				$counts               = $event_rows( $actor, 'reference_count' );
				$alias_deletes        = $event_rows( $actor, 'alias_delete' );
				$author_deletes       = $event_rows( $actor, 'author_delete' );
				$relationship_cleanup = $event_rows( $actor, 'relationship_cleanup' );
				$assert_controls( $actor, true );
				editorial_rehearsal_assert( 1 === count( $counts ) && in_array( $counts[0]['native_result'], array( 0, '0' ), true ) && $counts[0]['native_result'] === $counts[0]['returned_result'] && 1 === count( $alias_deletes ) && 0 === $alias_deletes[0]['native_result'] && 1 === count( $author_deletes ) && 1 === $author_deletes[0]['native_result'] && 1 === $author_deletes[0]['returned_result'] && 1 === count( $relationship_cleanup ) && 0 === $relationship_cleanup[0]['native_result'] && 0 === $relationship_cleanup[0]['returned_result'] && 0 === $actor->result_fault_hits && 1 === count( $guard_ids ), 'Ordinary zero-reference deletion did not preserve native zero cleanup and normal completion.' );
			},
		);

		$run_case(
			'delete_real_reference_conflict',
			static function ( array &$author_ids, array &$item_ids ) use ( $observer, $tables, $users ): array {
				$suffix       = bin2hex( random_bytes( 5 ) );
				$name         = 'Synthetic referenced author ' . $suffix;
				$slug         = 'native-referenced-' . $suffix;
				$author_id    = editorial_rehearsal_author( $name, $slug, 'custom' );
				$author_ids[] = $author_id;
				$item_id      = editorial_rehearsal_item( 'native-private-' . $suffix, $users['admin'] );
				$item_ids[]   = $item_id;
				$inserted     = $observer->insert(
					$tables['relations'],
					array(
						'item_id'      => $item_id,
						'author_id'    => $author_id,
						'author_role'  => 'author',
						'display_name' => null,
						'sort_order'   => 0,
					)
				);
				editorial_rehearsal_assert( 1 === $inserted, 'Native private item-author relation seed failed.' );
				return array(
					'target_author_id'   => $author_id,
					'locked_slug'        => $slug,
					'reference_count_id' => $author_id,
					'invoke'             => static function () use ( $slug ) {
						$request = new WP_REST_Request( 'DELETE', '/free-library/v1/authors/' . $slug );
						$request->set_url_params( array( 'slug' => $slug ) );
						return ( new Free_Library_REST_Authors_Controller() )->delete_author( $request );
					},
				);
			},
			static function ( $result, Editorial_Author_REST_Result_WPDB $actor, array $before, array $after, array $counts_before, array $counts_after, array $guard_ids, callable $event_rows, callable $assert_controls, callable $assert_error, callable $assert_success, callable $assert_count_delta ): void {
				$assert_error( $result, 'rest_author_has_items', 400 );
				$item     = $before['items'][0] ?? array();
				$relation = $before['relations'][0] ?? array();
				editorial_rehearsal_assert(
					$before === $after && 1 === count( $before['items'] ) && 1 === count( $before['relations'] ) && 'private' === ( $item['status'] ?? null ) && 'private' === ( $item['visibility'] ?? null ) && (int) ( $relation['item_id'] ?? 0 ) === (int) ( $item['id'] ?? 0 ) && (int) ( $relation['author_id'] ?? 0 ) === (int) ( $before['authors'][0]['id'] ?? 0 ),
					'Real private item-author reference refusal did not preserve its exact author, relation, and item preimages.'
				);
				$assert_count_delta( $counts_before, $counts_after, array() );
				$counts = $event_rows( $actor, 'reference_count' );
				$assert_controls( $actor, false );
				editorial_rehearsal_assert( 1 === count( $counts ) && in_array( $counts[0]['native_result'], array( 1, '1' ), true ) && $counts[0]['native_result'] === $counts[0]['returned_result'] && array() === $event_rows( $actor, 'alias_delete' ) && array() === $event_rows( $actor, 'author_delete' ) && array() === $event_rows( $actor, 'relationship_cleanup' ) && 1 === count( $guard_ids ), 'Real reference conflict did not follow native COUNT 1 or stop before deletion.' );
			},
		);
	} finally {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the caller's original global driver on every function exit.
		$GLOBALS['wpdb'] = $original_global;
		remove_filter( 'free_library_author_delete_guard', $delete_guard, PHP_INT_MAX );
		wp_set_current_user( $previous_user );
		$observer->last_error    = $original_error;
		$observer->last_query    = $original_query;
		$observer->last_result   = $original_last_result;
		$observer->num_rows      = $original_num_rows;
		$observer->rows_affected = $original_rows_affected;
		$observer->insert_id     = $original_insert_id;
		if ( is_array( $original_query_log ) ) {
			$observer->queries = $original_query_log;
		}
		$observer->suppress_errors( $original_suppressed );
	}
	return $measurements;
}
