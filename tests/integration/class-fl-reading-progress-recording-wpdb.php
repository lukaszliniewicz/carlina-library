<?php
/**
 * Native wpdb instrumentation for the reading-workspace rehearsal.
 *
 * @package FreeLibrary
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Instrumentation delegates every statement to the actual native WordPress wpdb connection.

/**
 * Instrument actual wpdb calls and inject only the fixed concurrent writes.
 *
 * @package FreeLibrary
 */
class FL_Reading_Progress_Recording_WPDB extends wpdb {
	/**
	 * Progress table name for the synthetic reading workspace.
	 *
	 * @var string
	 */
	public $progress_table = '';

	/**
	 * Annotation table name for the synthetic reading workspace.
	 *
	 * @var string
	 */
	public $annotation_table = '';

	/**
	 * Independent real wpdb connection for the fixed race cases.
	 *
	 * @var wpdb|null
	 */
	public $race_connection = null;

	/**
	 * Fixed race hook active for the current request.
	 *
	 * @var string
	 */
	public $race_hook = '';

	/**
	 * Replacement item identity for the tuple mismatch case.
	 *
	 * @var int
	 */
	public $replacement_item_id = 0;

	/**
	 * Native wpdb inputs, results, and call counters.
	 *
	 * @var array<string,mixed>
	 */
	public $stats = array();

	/**
	 * Whether the fixed competing write has fired.
	 *
	 * @var bool
	 */
	private $race_fired = false;

	/**
	 * Whether the handler completed its intended progress write.
	 *
	 * @var bool
	 */
	private $handler_write_completed = false;

	/**
	 * Whether this request's annotation handler completed a native write.
	 *
	 * @var bool
	 */
	private $annotation_handler_write_completed = false;

	/**
	 * Reset measurements before one actual controller request.
	 *
	 * @param string $race_hook Fixed optional race hook.
	 * @param int    $replacement_item_id Replacement identity for the tuple mismatch case.
	 * @return void
	 */
	public function reset_request_stats( string $race_hook = '', int $replacement_item_id = 0 ): void {
		$this->race_hook                          = $race_hook;
		$this->replacement_item_id                = $replacement_item_id;
		$this->race_fired                         = false;
		$this->handler_write_completed            = false;
		$this->annotation_handler_write_completed = false;
		$this->stats                              = array(
			'progress_insert_calls'               => 0,
			'progress_insert_results'             => array(),
			'progress_update_calls'               => 0,
			'progress_update_results'             => array(),
			'progress_delete_calls'               => 0,
			'progress_insert_inputs'              => array(),
			'progress_update_inputs'              => array(),
			'progress_context_reads'              => 0,
			'progress_postimage_reads'            => 0,
			'ddl_queries'                         => 0,
			'race_writer_calls'                   => 0,
			'race_writer_result'                  => null,
			'annotation_insert_calls'             => 0,
			'annotation_insert_results'           => array(),
			'annotation_insert_ids'               => array(),
			'annotation_insert_inputs'            => array(),
			'annotation_update_calls'             => 0,
			'annotation_update_results'           => array(),
			'annotation_update_inputs'            => array(),
			'annotation_delete_calls'             => 0,
			'annotation_delete_results'           => array(),
			'annotation_delete_inputs'            => array(),
			'annotation_delete_preimages'         => array(),
			'annotation_preimage_reads'           => 0,
			'annotation_preimage_rows'            => array(),
			'annotation_postimage_reads'          => 0,
			'annotation_postimage_rows'           => array(),
			'annotation_absence_reads'            => 0,
			'annotation_absence_ids'              => array(),
			'annotation_absence_results'          => array(),
			'annotation_absence_error_flags'      => array(),
			'annotation_absence_error_injections' => 0,
			'annotation_race_writer_calls'        => 0,
			'annotation_race_writer_inputs'       => array(),
			'annotation_race_writer_results'      => array(),
			'annotation_race_writer_driver_clean' => array(),
		);
	}

	/**
	 * Count DDL through the request's real wpdb connection.
	 *
	 * @param string $query SQL query.
	 * @return int|bool Query result.
	 */
	public function query( $query ) {
		if ( is_string( $query ) && 1 === preg_match( '/\A\s*(?:CREATE|ALTER|DROP|TRUNCATE)\b/i', $query ) ) {
			$this->stats['ddl_queries'] = ( $this->stats['ddl_queries'] ?? 0 ) + 1;
		}
		return parent::query( $query );
	}

	/**
	 * Record and optionally race an actual progress or annotation insert.
	 *
	 * @param string $table Database table.
	 * @param array  $data Insert data.
	 * @param array  $format Field formats.
	 * @return int|false Native wpdb result.
	 */
	public function insert( $table, $data, $format = null ) {
		$is_progress   = $table === $this->progress_table;
		$is_annotation = $table === $this->annotation_table;
		if ( $is_progress ) {
			++$this->stats['progress_insert_calls'];
			$this->stats['progress_insert_inputs'][] = array(
				'fields' => array_keys( $data ),
				'data'   => $data,
			);
			if ( 'unique_insert_before_parent' === $this->race_hook && ! $this->race_fired ) {
				$competitor_data                     = $data;
				$competitor_data['progress_percent'] = '76.54';
				$competitor_data['locator_json']     = '{"page":99}';
				++$this->stats['race_writer_calls'];
				$this->stats['race_writer_result'] = $this->race_connection->insert( $table, $competitor_data );
				$this->race_fired                  = true;
			}
		}
		if ( $is_annotation ) {
			++$this->stats['annotation_insert_calls'];
			$this->stats['annotation_insert_inputs'][] = array(
				'fields' => array_keys( $data ),
				'data'   => $data,
			);
		}

		$result = parent::insert( $table, $data, $format );
		if ( $is_progress ) {
			$this->stats['progress_insert_results'][] = $result;
			$this->handler_write_completed            = 1 === $result;
		}
		if ( $is_annotation ) {
			$this->stats['annotation_insert_results'][] = $result;
			$this->stats['annotation_insert_ids'][]     = $this->insert_id;
			$this->annotation_handler_write_completed   = 1 === $result && '' === $this->last_error;
		}
		return $result;
	}

	/**
	 * Record and optionally race an actual progress or annotation update.
	 *
	 * @param string $table Database table.
	 * @param array  $data Update data.
	 * @param array  $where Identity predicate.
	 * @param array  $format Field formats.
	 * @param array  $where_format Predicate formats.
	 * @return int|false Native wpdb result.
	 */
	public function update( $table, $data, $where, $format = null, $where_format = null ) {
		$is_progress   = $table === $this->progress_table;
		$is_annotation = $table === $this->annotation_table;
		if ( $is_progress ) {
			++$this->stats['progress_update_calls'];
			$this->stats['progress_update_inputs'][] = array(
				'fields'       => array_keys( $data ),
				'data'         => $data,
				'where_fields' => array_keys( $where ),
				'where'        => $where,
			);

			if ( ! $this->race_fired && 'equal_update_before_parent' === $this->race_hook ) {
				++$this->stats['race_writer_calls'];
				$this->stats['race_writer_result'] = $this->race_connection->update( $table, $data, $where, $format, $where_format );
				$this->race_fired                  = true;
			} elseif ( ! $this->race_fired && 'identity_move_before_parent' === $this->race_hook ) {
				$identity_where = array(
					'id'         => $where['id'],
					'user_id'    => $where['user_id'],
					'item_id'    => $where['item_id'],
					'version_id' => $where['version_id'],
				);
				++$this->stats['race_writer_calls'];
				$this->stats['race_writer_result'] = $this->race_connection->update(
					$table,
					array( 'item_id' => $this->replacement_item_id ),
					$identity_where
				);
				$this->race_fired                  = true;
			}
		}
		if ( $is_annotation ) {
			++$this->stats['annotation_update_calls'];
			$this->stats['annotation_update_inputs'][] = array(
				'fields'       => array_keys( $data ),
				'data'         => $data,
				'where_fields' => array_keys( $where ),
				'where'        => $where,
			);

			if ( ! $this->race_fired && 'annotation_equal_update_before_parent' === $this->race_hook ) {
				$result = $this->race_connection->update( $table, $data, $where, $format, $where_format );
				$this->record_annotation_race(
					'equal_update',
					array(
						'data'  => $data,
						'where' => $where,
					),
					$result
				);
				$this->race_fired = true;
			} elseif ( ! $this->race_fired && 'annotation_item_move_before_update' === $this->race_hook ) {
				$result = $this->race_connection->update(
					$table,
					array( 'item_id' => $this->replacement_item_id ),
					$where
				);
				$this->record_annotation_race(
					'item_move_before_update',
					array(
						'data'  => array( 'item_id' => $this->replacement_item_id ),
						'where' => $where,
					),
					$result
				);
				$this->race_fired = true;
			}
		}

		$result = parent::update( $table, $data, $where, $format, $where_format );
		if ( $is_progress ) {
			$this->stats['progress_update_results'][] = $result;
			$this->handler_write_completed            = is_int( $result ) && 0 <= $result;
		}
		if ( $is_annotation ) {
			$this->stats['annotation_update_results'][] = $result;
			$this->annotation_handler_write_completed   = is_int( $result ) && 0 <= $result && '' === $this->last_error;
		}
		return $result;
	}

	/**
	 * Record progress and annotation deletes; progress requests must never delete.
	 *
	 * @param string $table Database table.
	 * @param array  $data Delete predicate.
	 * @param array  $where_format Predicate formats.
	 * @return int|false Native wpdb result.
	 */
	public function delete( $table, $data, $where_format = null ) {
		if ( $table === $this->progress_table ) {
			++$this->stats['progress_delete_calls'];
		}
		$is_annotation = $table === $this->annotation_table;
		if ( $is_annotation ) {
			++$this->stats['annotation_delete_calls'];
			$this->stats['annotation_delete_inputs'][] = array(
				'fields'       => array_keys( $data ),
				'where_fields' => array_keys( $data ),
				'where'        => $data,
			);

			if ( ! $this->race_fired && 'annotation_delete_before_parent' === $this->race_hook ) {
				$result = $this->race_connection->delete( $table, $data, $where_format );
				$this->record_annotation_race( 'delete_before_parent', array( 'where' => $data ), $result );
				$this->race_fired = true;
			} elseif ( ! $this->race_fired && 'annotation_owner_move_before_delete' === $this->race_hook ) {
				$replacement_user_id = isset( $data['user_id'] ) ? (int) $data['user_id'] + 1 : 0;
				$result              = $this->race_connection->update(
					$table,
					array( 'user_id' => $replacement_user_id ),
					$data
				);
				$this->record_annotation_race(
					'owner_move_before_delete',
					array(
						'data'  => array( 'user_id' => $replacement_user_id ),
						'where' => $data,
					),
					$result
				);
				$this->race_fired = true;
			} elseif ( ! $this->race_fired && 'annotation_item_move_before_delete' === $this->race_hook ) {
				$result = $this->race_connection->update(
					$table,
					array( 'item_id' => $this->replacement_item_id ),
					$data
				);
				$this->record_annotation_race(
					'item_move_before_delete',
					array(
						'data'  => array( 'item_id' => $this->replacement_item_id ),
						'where' => $data,
					),
					$result
				);
				$this->race_fired = true;
			} elseif ( ! $this->race_fired && 'annotation_reinsert_after_delete' === $this->race_hook ) {
				$preimage                                     = $this->read_annotation_raw_row( $data );
				$this->stats['annotation_delete_preimages'][] = $preimage;
				$this->stats['annotation_delete_preimage_driver_clean'] = '' === $this->race_connection->last_error;
				$this->race_fired                                       = true;
			}
		}

		$result = parent::delete( $table, $data, $where_format );
		if ( $is_annotation ) {
			$this->stats['annotation_delete_results'][] = $result;
			$this->annotation_handler_write_completed   = is_int( $result ) && 0 <= $result && '' === $this->last_error;
			if ( 'annotation_reinsert_after_delete' === $this->race_hook && 1 === $result && is_array( $this->stats['annotation_delete_preimages'][0] ?? null ) ) {
				$reinsert_data            = $this->stats['annotation_delete_preimages'][0];
				$reinsert_data['user_id'] = (int) $reinsert_data['user_id'] + 1;
				$reinsert_result          = $this->race_connection->insert( $table, $reinsert_data );
				$this->record_annotation_race(
					'reinsert_after_delete',
					array( 'data' => $reinsert_data ),
					$reinsert_result
				);
			}
		}
		return $result;
	}

	/**
	 * Inject fixed postimage drift before the controller's actual by-ID readback.
	 *
	 * @param string|null $query SQL query.
	 * @param string      $output Output format.
	 * @param int         $y Row offset.
	 * @return array|object|null Native wpdb row.
	 */
	public function get_row( $query = null, $output = OBJECT, $y = 0 ) {
		$annotation_absence_id = $this->annotation_absence_query_id( $query );
		if ( null !== $annotation_absence_id ) {
			$query = $this->prepare_annotation_absence_query( $query, $annotation_absence_id );
		}
		$is_progress_query  = is_string( $query ) && false !== strpos( $query, $this->progress_table );
		$is_postimage_query = $is_progress_query && 1 === preg_match( '/\bWHERE\s+id\s*=\s*[0-9]+\s+AND\s+user_id\s*=\s*[0-9]+\s+LIMIT\s+1\b/i', $query );
		$is_context_query   = $is_progress_query && 1 === preg_match( '/\bWHERE\s+user_id\s*=\s*[0-9]+\s+AND\s+item_id\s*=\s*[0-9]+\s+AND\s+version_id\s*=\s*[0-9]+\s+LIMIT\s+1\b/i', $query );

		if ( $is_context_query ) {
			++$this->stats['progress_context_reads'];
		}
		if ( $is_postimage_query ) {
			++$this->stats['progress_postimage_reads'];
			if ( $this->handler_write_completed && 'postimage_drift' === $this->race_hook && ! $this->race_fired ) {
				preg_match( '/\bWHERE\s+id\s*=\s*([0-9]+)/i', $query, $matches );
				$row_id = isset( $matches[1] ) ? (int) $matches[1] : 0;
				++$this->stats['race_writer_calls'];
				$this->stats['race_writer_result'] = $this->race_connection->update(
					$this->progress_table,
					array( 'progress_percent' => '44.44' ),
					array( 'id' => $row_id )
				);
				$this->race_fired                  = true;
			}
		}

		$is_annotation_owned_row = $this->is_annotation_owned_row_query( $query );
		if ( $is_annotation_owned_row && $this->annotation_handler_write_completed && ! $this->race_fired && in_array( $this->race_hook, array( 'annotation_create_postimage_drift', 'annotation_update_postimage_drift' ), true ) ) {
			preg_match( '/\bWHERE\s+(?:[a-z]\.)?`?id`?\s*=\s*([0-9]+)\s+AND\s+(?:[a-z]\.)?`?user_id`?\s*=\s*([0-9]+)/i', $query, $matches );
			$row_id  = isset( $matches[1] ) ? (int) $matches[1] : 0;
			$user_id = isset( $matches[2] ) ? (int) $matches[2] : 0;
			$result  = $this->race_connection->update(
				$this->annotation_table,
				array( 'note' => 'annotation native competitor postimage drift' ),
				array(
					'id'      => $row_id,
					'user_id' => $user_id,
				)
			);
			$this->record_annotation_race(
				'postimage_note_drift',
				array(
					'data'  => array( 'note' => 'annotation native competitor postimage drift' ),
					'where' => array(
						'id'      => $row_id,
						'user_id' => $user_id,
					),
				),
				$result
			);
			$this->race_fired = true;
		}

		$row = parent::get_row( $query, $output, $y );
		if ( null !== $annotation_absence_id ) {
			$this->record_annotation_absence_result( $row );
		}
		if ( $is_annotation_owned_row ) {
			$raw_row = $this->annotation_raw_fields( $row );
			if ( $this->annotation_handler_write_completed ) {
				++$this->stats['annotation_postimage_reads'];
				$this->stats['annotation_postimage_rows'][] = $raw_row;
			} else {
				++$this->stats['annotation_preimage_reads'];
				$this->stats['annotation_preimage_rows'][] = $raw_row;
			}
		}
		return $row;
	}

	/**
	 * Record the fixed annotation competitor's inputs, native result, and driver state.
	 *
	 * @param string $operation Fixed race operation.
	 * @param array  $input Fixed data and predicate.
	 * @param mixed  $result Native wpdb result.
	 * @return void
	 */
	private function record_annotation_race( string $operation, array $input, $result ): void {
		++$this->stats['annotation_race_writer_calls'];
		$this->stats['annotation_race_writer_inputs'][]       = array(
			'operation' => $operation,
			'input'     => $input,
		);
		$this->stats['annotation_race_writer_results'][]      = $result;
		$this->stats['annotation_race_writer_driver_clean'][] = '' === $this->race_connection->last_error;
	}

	/**
	 * Return the exact annotation columns from a native row without joined display fields.
	 *
	 * @param mixed $row Native wpdb row.
	 * @return array<string,mixed>|null
	 */
	private function annotation_raw_fields( $row ): ?array {
		if ( is_object( $row ) ) {
			$row = get_object_vars( $row );
		}
		if ( ! is_array( $row ) ) {
			return null;
		}

		$fields = array();
		foreach ( array( 'id', 'user_id', 'item_id', 'version_id', 'format', 'annotation_type', 'locator_json', 'selected_text', 'note', 'color', 'citation_text', 'tags', 'visibility', 'sort_key', 'created_at', 'updated_at' ) as $column ) {
			if ( array_key_exists( $column, $row ) ) {
				$fields[ $column ] = $row[ $column ];
			}
		}
		return $fields;
	}

	/**
	 * Recognize only the fixed by-ID/current-owner annotation row read.
	 *
	 * @param mixed $query Native wpdb query.
	 * @return bool
	 */
	private function is_annotation_owned_row_query( $query ): bool {
		return is_string( $query )
			&& '' !== $this->annotation_table
			&& false !== strpos( $query, $this->annotation_table )
			&& 1 === preg_match( '/\bWHERE\s+(?:[a-z]\.)?`?id`?\s*=\s*[0-9]+\s+AND\s+(?:[a-z]\.)?`?user_id`?\s*=\s*[0-9]+(?:\s+AND\s+(?:[a-z]\.)?`?[a-z_]+`?\s*=\s*[0-9]+)*\s+LIMIT\s+1\b/i', $query );
	}

	/**
	 * Read the fixed owned row through the independent connection before delete.
	 *
	 * @param array $where Native delete predicate.
	 * @return array<string,mixed>|null Exact raw database row.
	 */
	private function read_annotation_raw_row( array $where ): ?array {
		if ( empty( $where['id'] ) || empty( $where['user_id'] ) ) {
			return null;
		}
		$row = $this->race_connection->get_row(
			$this->race_connection->prepare(
				"SELECT * FROM {$this->annotation_table} WHERE id = %d AND user_id = %d LIMIT 1",
				(int) $where['id'],
				(int) $where['user_id']
			),
			ARRAY_A
		);
		return $this->annotation_raw_fields( $row );
	}

	/**
	 * Return the ID from the exact global annotation absence query, if present.
	 *
	 * @param mixed $query Native wpdb query.
	 * @return int|null Annotation ID or a nonmatching query.
	 */
	private function annotation_absence_query_id( $query ): ?int {
		if ( ! is_string( $query ) || '' === $this->annotation_table || false === strpos( $query, $this->annotation_table ) ) {
			return null;
		}

		$pattern = '/\bSELECT\s+`?id`?\s+FROM\s+`?' . preg_quote( $this->annotation_table, '/' ) . '`?\s+WHERE\s+`?id`?\s*=\s*([0-9]+)\s+LIMIT\s+1\b/i';
		if ( 1 !== preg_match( $pattern, $query, $matches ) ) {
			return null;
		}
		return (int) $matches[1];
	}

	/**
	 * Count a final global absence read and optionally replace it with a real SQL error.
	 *
	 * @param string $query Original uncached global by-ID query.
	 * @param int    $annotation_id Annotation ID.
	 * @return string Original query or the fixed invalid-column query.
	 */
	private function prepare_annotation_absence_query( string $query, int $annotation_id ): string {
		++$this->stats['annotation_absence_reads'];
		$this->stats['annotation_absence_ids'][] = $annotation_id;
		if ( ! $this->annotation_handler_write_completed || $this->race_fired || 'annotation_absence_read_error' !== $this->race_hook ) {
			return $query;
		}

		$this->race_fired = true;
		++$this->stats['annotation_absence_error_injections'];
		return $this->prepare(
			"SELECT fl_reading_native_missing_absence_marker_8f17 FROM {$this->annotation_table} WHERE id = %d LIMIT 1",
			$annotation_id
		);
	}

	/**
	 * Record the real native result and error state of a global absence read.
	 *
	 * @param mixed $result Native wpdb row or value.
	 * @return void
	 */
	private function record_annotation_absence_result( $result ): void {
		$this->stats['annotation_absence_results'][]     = $result;
		$this->stats['annotation_absence_error_flags'][] = '' !== $this->last_error;
	}
}
