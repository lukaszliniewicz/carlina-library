<?php
/**
 * Actor connection for the fixed shared-root publication failure protocol.
 *
 * @package FreeLibraryTests
 */

/** Execute native SQL and inject only the named post-child graph failures. */
final class Editorial_Shared_Root_DB extends wpdb {
	/**
	 * Selected finite failure case.
	 *
	 * @var string
	 */
	public string $shared_root_fault = '';
	/**
	 * Allow the selected fault during the actual promote job.
	 *
	 * @var bool
	 */
	public bool $shared_root_fault_armed = false;
	/**
	 * Selected native SQL boundary was reached.
	 *
	 * @var bool
	 */
	public bool $shared_root_fault_fired = false;
	/**
	 * Number of times the named native statement was attempted while armed.
	 *
	 * @var int
	 */
	public int $shared_root_fault_hits = 0;
	/**
	 * Successful native item inserts observed in the projection transaction.
	 *
	 * @var int
	 */
	public int $shared_root_child_inserts = 0;
	/**
	 * Exact inserted child identity observed inside the transaction.
	 *
	 * @var int
	 */
	public int $shared_root_child_id = 0;
	/**
	 * Exact inserted attachment handout identity, when the fixed case has one.
	 *
	 * @var int
	 */
	public int $shared_root_handout_id = 0;
	/**
	 * Successful projected versions inserted for that child.
	 *
	 * @var array<int>
	 */
	public array $shared_root_child_version_ids = array();
	/**
	 * Projected version identities grouped by the newly created graph item.
	 *
	 * @var array<int,list<int>>
	 */
	public array $shared_root_versions_by_item = array();
	/**
	 * Native transaction currently observed on this actor connection.
	 *
	 * @var bool
	 */
	public bool $shared_root_transaction_active = false;
	/**
	 * Projection transaction generations containing the child insert and its rollback.
	 *
	 * @var int
	 */
	public int $shared_root_transaction_generation = 0;
	/**
	 * Transaction generation containing the successful child insert.
	 *
	 * @var int
	 */
	public int $shared_root_child_transaction_generation = 0;
	/**
	 * Number of rollbacks proved after the child insert.
	 *
	 * @var int
	 */
	public int $shared_root_child_rollbacks = 0;
	/**
	 * Observe native Library graph inserts for the active promote call.
	 *
	 * @var bool
	 */
	public bool $shared_root_observe_graph = false;
	/**
	 * Exact fixture identities used to validate the inserted child and fault SQL.
	 *
	 * @var int
	 */
	public int $shared_root_course_id = 0;
	/** The fixture syllabus identity used to validate inserted children.
	 *
	 * @var int
	 */
	public int $shared_root_syllabus_id = 0;
	/** The fixture root identity used to validate inserted children.
	 *
	 * @var int
	 */
	public int $shared_root_root_id = 0;
	/**
	 * Exact attachment row used to validate the optional handout child.
	 *
	 * @var int
	 */
	public int $shared_root_attachment_id = 0;

	/** Reset per-case evidence before seeding a new native journey. */
	public function reset_shared_root_state(): void {
		$this->shared_root_fault                        = '';
		$this->shared_root_fault_armed                  = false;
		$this->shared_root_fault_fired                  = false;
		$this->shared_root_fault_hits                   = 0;
		$this->shared_root_child_inserts                = 0;
		$this->shared_root_child_id                     = 0;
		$this->shared_root_handout_id                   = 0;
		$this->shared_root_child_version_ids            = array();
		$this->shared_root_versions_by_item             = array();
		$this->shared_root_transaction_active           = false;
		$this->shared_root_transaction_generation       = 0;
		$this->shared_root_child_transaction_generation = 0;
		$this->shared_root_child_rollbacks              = 0;
		$this->shared_root_observe_graph                = false;
		$this->shared_root_course_id                    = 0;
		$this->shared_root_syllabus_id                  = 0;
		$this->shared_root_root_id                      = 0;
		$this->shared_root_attachment_id                = 0;
	}

	/**
	 * Keep ordinary reads, writes, and transaction controls native.
	 *
	 * @param string $query Prepared native SQL.
	 * @return int|bool Native result or the selected finite false return.
	 */
	public function query( $query ) {
		$plain = strtoupper( preg_replace( '/\s+/', ' ', str_replace( chr( 96 ), '', trim( (string) $query ) ) ) );
		if ( $this->shared_root_fault_armed && $this->is_selected_fault_query( $plain ) ) {
			++$this->shared_root_fault_hits;
			$expected_child_inserts = 1 + ( $this->shared_root_attachment_id > 0 ? 1 : 0 );
			editorial_rehearsal_assert(
				1 === $this->shared_root_fault_hits
					&& ! $this->shared_root_fault_fired
					&& $this->shared_root_transaction_active
					&& $expected_child_inserts === $this->shared_root_child_inserts
					&& $this->shared_root_child_id > 0
					&& $this->shared_root_child_transaction_generation === $this->shared_root_transaction_generation,
				'shared_root:injection_without_native_child'
			);
			$this->shared_root_fault_fired = true;
			$this->last_error              = 'Fixture named shared-root graph write failure.';
			$this->last_result             = array();
			$this->num_rows                = 0;
			$this->rows_affected           = 0;
			return false;
		}

		$result = parent::query( $query );
		if ( is_int( $result ) && 0 <= $result ) {
			if ( 'START TRANSACTION' === $plain ) {
				$this->shared_root_transaction_active = true;
				++$this->shared_root_transaction_generation;
			} elseif ( in_array( $plain, array( 'COMMIT', 'COMMIT AND NO CHAIN NO RELEASE', 'ROLLBACK', 'ROLLBACK AND NO CHAIN NO RELEASE' ), true ) ) {
				if ( str_starts_with( $plain, 'ROLLBACK' ) && $this->shared_root_child_transaction_generation === $this->shared_root_transaction_generation && $this->shared_root_child_transaction_generation > 0 ) {
					++$this->shared_root_child_rollbacks;
				}
				$this->shared_root_transaction_active = false;
			}
		}

		if ( 1 === $result && $this->shared_root_observe_graph && $this->shared_root_transaction_active ) {
			$items_table = strtoupper( str_replace( chr( 96 ), '', $this->prefix . 'free_library_items' ) );
			if ( str_starts_with( $plain, 'INSERT INTO ' . $items_table . ' ' ) ) {
				$this->observe_child_insert();
			}
			$versions_table = strtoupper( str_replace( chr( 96 ), '', $this->prefix . 'free_library_item_versions' ) );
			if ( str_starts_with( $plain, 'INSERT INTO ' . $versions_table . ' ' ) && $this->shared_root_child_id > 0 ) {
				$this->observe_child_version_insert();
			}
		}
		return $result;
	}

	/**
	 * Match only the named syllabus mapping or later child type-relation write.
	 *
	 * @param string $plain Normalized SQL statement.
	 * @return bool Whether the query matches the selected write.
	 */
	private function is_selected_fault_query( string $plain ): bool {
		if ( 'syllabus_mapping_false' === $this->shared_root_fault ) {
			$table    = preg_quote( strtoupper( $this->prefix . 'iarf_lms_syllabus' ), '/' );
			$child    = '(?:' . $this->shared_root_child_id . "|'" . $this->shared_root_child_id . "')";
			$syllabus = '(?:' . $this->shared_root_syllabus_id . "|'" . $this->shared_root_syllabus_id . "')";
			$course   = '(?:' . $this->shared_root_course_id . "|'" . $this->shared_root_course_id . "')";
			// wpdb::update() may format custom integer columns as quoted strings.
			$matched = 1 === preg_match(
				'/\AUPDATE\s+' . $table . '\s+SET\s+LIBRARY_ITEM_ID\s*=\s*' . $child . '\s+WHERE\s+ID\s*=\s*' . $syllabus . '\s+AND\s+COURSE_ID\s*=\s*' . $course . '\z/',
				$plain
			);
			if ( ! $matched ) {
				return false;
			}
			$expected_insert_count = $this->shared_root_attachment_id > 0 ? 2 : 1;
			if ( $this->shared_root_attachment_id > 0 ) {
				editorial_rehearsal_assert(
					$this->shared_root_handout_id > 0
						&& ! empty( $this->shared_root_versions_by_item[ $this->shared_root_child_id ] )
						&& ! empty( $this->shared_root_versions_by_item[ $this->shared_root_handout_id ] ),
					'shared_root:attachment_graph_not_inserted_before_mapping'
				);
			}
			editorial_rehearsal_assert( $expected_insert_count === $this->shared_root_child_inserts, 'shared_root:unexpected_child_insert_count_before_mapping' );
			return true;
		}
		if ( 'after_child_insert_false' === $this->shared_root_fault ) {
			$table = preg_quote( strtoupper( $this->prefix . 'free_library_term_relationships' ), '/' );
			return 1 === preg_match(
				'/\AINSERT IGNORE INTO\s+' . $table . '\s+\(ITEM_ID, TERM_ID\) VALUES\s*\(\s*' . $this->shared_root_child_id . '\s*,\s*[0-9]+\s*\)\z/',
				$plain
			);
		}
		return false;
	}

	/** Independently read each successful owned graph insert inside the transaction. */
	private function observe_child_insert(): void {
		$id = (int) $this->insert_id;
		editorial_rehearsal_assert( $id > 0 && $id !== $this->shared_root_root_id, 'shared_root:child_insert_identity_missing' );
		$table               = $this->prefix . 'free_library_items';
		$envelope            = array(
			'insert_id'     => $this->insert_id,
			'last_error'    => $this->last_error,
			'last_result'   => $this->last_result,
			'num_rows'      => $this->num_rows,
			'rows_affected' => $this->rows_affected,
		);
		$row                 = $this->get_row( $this->prepare( 'SELECT * FROM %i WHERE id=%d LIMIT 2', $table, $id ), ARRAY_A );
		$read_error          = $this->last_error;
		$this->insert_id     = $envelope['insert_id'];
		$this->last_error    = $envelope['last_error'];
		$this->last_result   = $envelope['last_result'];
		$this->num_rows      = $envelope['num_rows'];
		$this->rows_affected = $envelope['rows_affected'];
		$metadata            = is_array( $row ) ? json_decode( (string) ( $row['extra_data'] ?? '' ), true ) : null;
		$common_valid        = '' === $read_error
			&& is_array( $row )
			&& 1 === (int) ( $row['lms_mode'] ?? 0 )
			&& null === ( $row['youtube_id'] ?? null )
			&& (int) ( $metadata['lms_course_id'] ?? 0 ) === $this->shared_root_course_id
			&& 'owned' === ( $metadata['lms_sync_mode'] ?? '' );
		if ( 'syllabus' === ( $metadata['lms_entity_type'] ?? '' ) ) {
			editorial_rehearsal_assert(
				$common_valid
					&& 0 === $this->shared_root_child_id
				&& (int) ( $row['parent_id'] ?? 0 ) === $this->shared_root_root_id
				&& (int) ( $metadata['lms_entity_id'] ?? 0 ) === $this->shared_root_syllabus_id
				&& (int) ( $metadata['lms_source_id'] ?? 0 ) === $this->shared_root_syllabus_id,
				'shared_root:syllabus_child_insert_postimage_invalid'
			);
			$this->shared_root_child_id = $id;
		} elseif ( 'attachment' === ( $metadata['lms_entity_type'] ?? '' ) ) {
			editorial_rehearsal_assert(
				$this->shared_root_attachment_id > 0
					&& $this->shared_root_child_id > 0
					&& 0 === $this->shared_root_handout_id
					&& $common_valid
				&& (int) ( $row['parent_id'] ?? 0 ) === $this->shared_root_child_id
				&& (int) ( $metadata['lms_entity_id'] ?? 0 ) === $this->shared_root_attachment_id
				&& (int) ( $metadata['lms_source_id'] ?? 0 ) === $this->shared_root_attachment_id,
				'shared_root:attachment_child_insert_postimage_invalid'
			);
			$this->shared_root_handout_id = $id;
		} else {
			editorial_rehearsal_assert( false, 'shared_root:unexpected_owned_graph_insert' );
		}
		++$this->shared_root_child_inserts;
		$this->shared_root_child_transaction_generation = $this->shared_root_transaction_generation;
	}

	/** Record any successfully inserted canonical version owned by the child. */
	private function observe_child_version_insert(): void {
		$id                  = (int) $this->insert_id;
		$table               = $this->prefix . 'free_library_item_versions';
		$envelope            = array(
			'insert_id'     => $this->insert_id,
			'last_error'    => $this->last_error,
			'last_result'   => $this->last_result,
			'num_rows'      => $this->num_rows,
			'rows_affected' => $this->rows_affected,
		);
		$row                 = $this->get_row( $this->prepare( 'SELECT * FROM %i WHERE id=%d LIMIT 2', $table, $id ), ARRAY_A );
		$read_error          = $this->last_error;
		$this->insert_id     = $envelope['insert_id'];
		$this->last_error    = $envelope['last_error'];
		$this->last_result   = $envelope['last_result'];
		$this->num_rows      = $envelope['num_rows'];
		$this->rows_affected = $envelope['rows_affected'];
		$item_id             = is_array( $row ) ? (int) ( $row['item_id'] ?? 0 ) : 0;
		if ( is_array( $row ) && in_array( $item_id, array_filter( array( $this->shared_root_child_id, $this->shared_root_handout_id ) ), true ) ) {
			editorial_rehearsal_assert( '' === $read_error && $id > 0, 'shared_root:child_version_postimage_invalid' );
			$this->shared_root_child_version_ids[]            = $id;
			$this->shared_root_versions_by_item[ $item_id ][] = $id;
		}
	}
}
