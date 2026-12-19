<?php
/**
 * Journal SQL primitives and row persistence for passive translation runs.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Translation_Runs_Schema', false ) ) {
	require_once __DIR__ . '/class-free-library-translation-runs-schema.php';
}

/**
 * Owns the run journal's bounded prepared queries and lease-row transitions.
 */
final class Free_Library_Translation_Run_Repository {

	/**
	 * wpdb-like journal database.
	 *
	 * @var object
	 */
	private $database;

	/**
	 * Build the repository over one database port.
	 *
	 * @param object $database wpdb-like database.
	 */
	public function __construct( $database ) {
		$this->database = $database;
	}

	/**
	 * Return the validated run table identifier map for this site.
	 *
	 * @return array<string,string> Table identifiers.
	 */
	public function tables(): array {
		return Free_Library_Translation_Runs_Schema::tables( $this->database );
	}

	/**
	 * Build one bounded storage error.
	 *
	 * @return WP_Error Storage failure.
	 */
	private function storage_error() {
		return new WP_Error( 'translation_run_storage_failed', __( 'The translation run operation could not be completed.', 'free-library' ), array( 'status' => 503 ) );
	}

	/**
	 * Prepare one checked statement.
	 *
	 * @param string $format Statement format.
	 * @param mixed  ...$args Statement arguments.
	 * @return string Prepared statement.
	 */
	public function prepare( string $format, ...$args ): string {
		$this->database->last_error = '';
		$sql                        = $this->database->prepare( $format, ...$args );
		if ( ! is_string( $sql ) || '' === $sql || '' !== (string) $this->database->last_error ) {
			throw new RuntimeException( 'Journal query unavailable.' );
		}
		return $sql;
	}

	/**
	 * Run one conditional UPDATE and require a checked integer result.
	 *
	 * @param string           $format Statement format.
	 * @param array<int,mixed> $args   Statement arguments.
	 * @return int|WP_Error Affected rows or storage error.
	 */
	public function conditional_update( string $format, array $args ) {
		$this->database->last_error = '';
		$sql                        = $this->prepare( $format, ...$args );
		$result                     = $this->database->query( $sql );
		if ( ! is_int( $result ) || $result < 0 || '' !== (string) $this->database->last_error ) {
			return $this->storage_error();
		}
		return $result;
	}

	/**
	 * Read one row with a checked diagnostic.
	 *
	 * @param string $sql Prepared statement.
	 * @return array<string,mixed>|WP_Error|null Row, healthy absence or storage error.
	 */
	public function row( string $sql ) {
		$this->database->last_error = '';
		$row                        = $this->database->get_row( $sql, ARRAY_A );
		if ( '' !== (string) $this->database->last_error || ( null !== $row && ! is_array( $row ) ) ) {
			return $this->storage_error();
		}
		return $row;
	}

	/**
	 * Read rows with a checked diagnostic.
	 *
	 * @param string $sql Prepared statement.
	 * @return list<array<string,mixed>>|WP_Error Rows or storage error.
	 */
	public function rows( string $sql ) {
		$this->database->last_error = '';
		$rows                       = $this->database->get_results( $sql, ARRAY_A );
		if ( ! is_array( $rows ) || '' !== (string) $this->database->last_error ) {
			return $this->storage_error();
		}
		return array_values( array_filter( $rows, 'is_array' ) );
	}

	/**
	 * Insert one row with a checked result.
	 *
	 * @param string              $table Table name.
	 * @param array<string,mixed> $data  Row data.
	 * @return true|WP_Error Insert result.
	 */
	public function insert( string $table, array $data ) {
		$this->database->last_error = '';
		$result                     = $this->database->insert( $table, $data );
		return 1 === $result && '' === (string) $this->database->last_error ? true : $this->storage_error();
	}

	/**
	 * Update rows with a checked result.
	 *
	 * @param string              $table Table name.
	 * @param array<string,mixed> $data  Updated values.
	 * @param array<string,mixed> $where Match values.
	 * @return int|WP_Error Affected rows or storage error.
	 */
	public function update( string $table, array $data, array $where ) {
		$this->database->last_error = '';
		$result                     = $this->database->update( $table, $data, $where );
		if ( ! is_int( $result ) || $result < 0 || '' !== (string) $this->database->last_error ) {
			return $this->storage_error();
		}
		return $result;
	}

	/**
	 * Delete one run and every journal row that belongs to it.
	 *
	 * The caller owns the surrounding transaction. The run row is deleted
	 * last and must have existed exactly once.
	 *
	 * @param int $run_id Run identifier.
	 * @return true|WP_Error Deletion result.
	 */
	public function delete_run_rows( int $run_id ) {
		$tables = Free_Library_Translation_Runs_Schema::tables( $this->database );
		foreach ( array( $tables['translation_batches'], $tables['translation_run_units'] ) as $table ) {
			$removed = $this->delete( $this->prepare( 'DELETE FROM %i WHERE run_id = %d', $table, $run_id ) );
			if ( is_wp_error( $removed ) ) {
				return $removed;
			}
		}
		$removed = $this->delete( $this->prepare( 'DELETE FROM %i WHERE id = %d', $tables['translation_runs'], $run_id ) );
		if ( is_wp_error( $removed ) || 1 !== $removed ) {
			return $this->storage_error();
		}
		return true;
	}

	/**
	 * Run one DELETE and require a checked non-negative row count.
	 *
	 * @param string $sql Prepared statement.
	 * @return int|WP_Error Removed rows or storage error.
	 */
	private function delete( string $sql ) {
		$this->database->last_error = '';
		$removed                    = $this->database->query( $sql );
		if ( ! is_int( $removed ) || $removed < 0 || '' !== (string) $this->database->last_error ) {
			return $this->storage_error();
		}
		return $removed;
	}

	/**
	 * Read one run by its public key.
	 *
	 * @param string $run_key Public run key.
	 * @return array<string,mixed>|WP_Error Decoded run or a bounded error.
	 */
	public function read_run( string $run_key ) {
		$tables = Free_Library_Translation_Runs_Schema::tables( $this->database );
		$row    = $this->row( $this->prepare( 'SELECT * FROM %i WHERE run_key = %s', $tables['translation_runs'], $run_key ) );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( ! is_array( $row ) ) {
			return new WP_Error( 'translation_run_not_found', __( 'Translation run not found.', 'free-library' ), array( 'status' => 404 ) );
		}
		return $this->decode_run( $row );
	}

	/**
	 * Decode one persisted run row.
	 *
	 * @param array<string,mixed> $row Database row.
	 * @return array<string,mixed>|WP_Error Decoded run.
	 */
	public function decode_run( array $row ) {
		$options = json_decode( (string) $row['options_json'], true, 64, JSON_THROW_ON_ERROR );
		$counts  = json_decode( (string) $row['counts_json'], true, 64, JSON_THROW_ON_ERROR );
		$units   = json_decode( (string) $row['units_json'], true, 64, JSON_THROW_ON_ERROR );
		if ( ! is_array( $options ) || ! is_array( $counts ) || ! is_array( $units ) ) {
			return $this->storage_error();
		}
		$ending = is_string( $options['ending'] ?? null ) ? (string) $options['ending'] : ( ! empty( $options['submit_for_review'] ) ? 'review' : 'draft' );
		$pass   = is_string( $options['pass'] ?? null ) && in_array( $options['pass'], array( 'translate', 'check' ), true ) ? (string) $options['pass'] : 'translate';
		return array(
			'id'                     => (int) $row['id'],
			'run_key'                => (string) $row['run_key'],
			'owner_user_id'          => (int) $row['owner_user_id'],
			'kind'                   => (string) $row['kind'],
			'target_language'        => (string) $row['target_language'],
			'lean'                   => is_array( $options['lean'] ?? null ) ? $options['lean'] : null,
			'ending'                 => $ending,
			'pass'                   => $pass,
			'checks_voided'          => 'probe_right' === (string) ( $row['checks_voided'] ?? '' ) ? 'probe_right' : null,
			'checks_recorded'        => ! empty( $row['checks_recorded'] ),
			'replace_person_version' => ! empty( $options['replace_person_version'] ),
			'selector'               => is_array( $options['selector'] ?? null ) ? $options['selector'] : null,
			'cursor'                 => is_string( $options['cursor'] ?? null ) ? $options['cursor'] : null,
			'selected'               => is_int( $options['selected'] ?? null ) ? (int) $options['selected'] : null,
			'skipped_options'        => is_array( $options['skipped'] ?? null ) ? $options['skipped'] : array(),
			'skipped_count'          => is_int( $options['skipped_count'] ?? null ) ? (int) $options['skipped_count'] : null,
			'more'                   => ! empty( $options['more'] ),
			'status'                 => (string) $row['status'],
			'counts'                 => $counts,
			'units'                  => $units,
			'protocol_hash'          => (string) $row['protocol_hash'],
			'created_at'             => (string) $row['created_at'],
			'updated_at'             => (string) $row['updated_at'],
			'units_table'            => ! empty( $options['units_table'] ),
		);
	}

	/**
	 * Read one lease batch belonging to a run.
	 *
	 * @param int $batch_id Batch identifier.
	 * @param int $run_id   Run identifier.
	 * @return array<string,mixed>|WP_Error Decoded batch or a bounded error.
	 */
	public function read_batch( int $batch_id, int $run_id ) {
		$tables = Free_Library_Translation_Runs_Schema::tables( $this->database );
		$row    = $this->row( $this->prepare( 'SELECT * FROM %i WHERE id = %d AND run_id = %d', $tables['translation_batches'], $batch_id, $run_id ) );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( ! is_array( $row ) ) {
			return new WP_Error( 'translation_batch_not_found', __( 'Translation batch not found.', 'free-library' ), array( 'status' => 404 ) );
		}
		return $this->decode_batch( $row );
	}

	/**
	 * Decode one persisted batch row.
	 *
	 * @param array<string,mixed> $row Database row.
	 * @return array<string,mixed>|WP_Error Decoded batch.
	 */
	private function decode_batch( array $row ) {
		$units = json_decode( (string) $row['units_json'], true, 64, JSON_THROW_ON_ERROR );
		if ( ! is_array( $units ) ) {
			return $this->storage_error();
		}
		$expires = null;
		if ( is_string( $row['lease_expires_at'] ?? null ) && '' !== $row['lease_expires_at'] ) {
			$decoded = strtotime( $row['lease_expires_at'] . ' UTC' );
			$expires = false === $decoded ? 0 : $decoded;
		}
		$unit_ids = array_is_list( $units ) ? array_map( 'strval', $units ) : array_map( 'strval', array_keys( $units ) );
		return array(
			'id'                     => (int) $row['id'],
			'run_id'                 => (int) $row['run_id'],
			'sequence'               => (int) $row['sequence'],
			'status'                 => (string) $row['status'],
			'units'                  => $units,
			'unit_ids'               => $unit_ids,
			'lease_token_hash'       => is_string( $row['lease_token_hash'] ?? null ) ? $row['lease_token_hash'] : null,
			'lease_expires_at'       => is_string( $row['lease_expires_at'] ?? null ) && '' !== $row['lease_expires_at'] ? (string) $row['lease_expires_at'] : null,
			'expires_at'             => (int) ( $expires ?? 0 ),
			'attempt_count'          => (int) $row['attempt_count'],
			'submission_fingerprint' => is_string( $row['submission_fingerprint'] ?? null ) && '' !== $row['submission_fingerprint'] ? (string) $row['submission_fingerprint'] : null,
			'submitting_since'       => is_string( $row['submitting_since'] ?? null ) && '' !== $row['submitting_since'] ? (string) $row['submitting_since'] : null,
			'reply_json'             => is_string( $row['reply_json'] ?? null ) && '' !== $row['reply_json'] ? (string) $row['reply_json'] : null,
		);
	}

	/**
	 * Read and decode every batch for one run in sequence order.
	 *
	 * @param int $run_id Run identifier.
	 * @return list<array<string,mixed>>|WP_Error Batches or a storage error.
	 */
	public function read_run_batches( int $run_id ) {
		$tables = Free_Library_Translation_Runs_Schema::tables( $this->database );
		$rows   = $this->rows( $this->prepare( 'SELECT * FROM %i WHERE run_id = %d ORDER BY sequence ASC', $tables['translation_batches'], $run_id ) );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$batches = array();
		foreach ( $rows as $row ) {
			$batch = $this->decode_batch( $row );
			if ( is_wp_error( $batch ) ) {
				return $batch;
			}
			$batches[] = $batch;
		}
		return $batches;
	}

	/**
	 * Read one run's unit rows in item order.
	 *
	 * @param int $run_id Run identifier.
	 * @return list<array<string,mixed>>|WP_Error Rows or a storage error.
	 */
	public function read_run_units( int $run_id ) {
		$tables = Free_Library_Translation_Runs_Schema::tables( $this->database );
		return $this->rows( $this->prepare( 'SELECT * FROM %i WHERE run_id = %d AND probe = 0 ORDER BY item_id ASC, id ASC', $tables['translation_run_units'], $run_id ) );
	}

	/**
	 * Read one item's unit rows in one run.
	 *
	 * @param int $run_id  Run identifier.
	 * @param int $item_id Item identifier.
	 * @return list<array<string,mixed>>|WP_Error Rows or a storage error.
	 */
	public function item_unit_rows( int $run_id, int $item_id ) {
		$tables = Free_Library_Translation_Runs_Schema::tables( $this->database );
		return $this->rows( $this->prepare( 'SELECT * FROM %i WHERE run_id = %d AND item_id = %d AND probe = 0 ORDER BY id ASC', $tables['translation_run_units'], $run_id, $item_id ) );
	}

	/**
	 * Read one batch's unit rows.
	 *
	 * @param array<string,mixed> $batch Decoded batch.
	 * @return list<array<string,mixed>>|WP_Error Rows or a storage error.
	 */
	public function batch_unit_rows( array $batch ) {
		$tables = Free_Library_Translation_Runs_Schema::tables( $this->database );
		$rows   = array();
		foreach ( $batch['unit_ids'] as $unit_id ) {
			$unit_id = (string) $unit_id;
			$row     = $this->row( $this->prepare( 'SELECT * FROM %i WHERE run_id = %d AND unit_id = %s', $tables['translation_run_units'], (int) $batch['run_id'], $unit_id ) );
			if ( is_wp_error( $row ) ) {
				return $row;
			}
			if ( is_array( $row ) ) {
				$rows[] = $row;
			}
		}
		return $rows;
	}

	/**
	 * Read the next free batch sequence.
	 *
	 * @param int $run_id Run identifier.
	 * @return int|WP_Error Sequence or a storage error.
	 */
	public function next_sequence( int $run_id ) {
		$tables = Free_Library_Translation_Runs_Schema::tables( $this->database );
		$rows   = $this->rows( $this->prepare( 'SELECT COALESCE(MAX(sequence), 0) AS max_sequence FROM %i WHERE run_id = %d', $tables['translation_batches'], $run_id ) );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		return (int) ( $rows[0]['max_sequence'] ?? 0 ) + 1;
	}

	/**
	 * Read one run's planted probe rows.
	 *
	 * @param int $run_id Run identifier.
	 * @return list<array<string,mixed>>|WP_Error Rows or a storage error.
	 */
	public function run_probe_rows( int $run_id ) {
		$tables = Free_Library_Translation_Runs_Schema::tables( $this->database );
		return $this->rows( $this->prepare( 'SELECT * FROM %i WHERE run_id = %d AND probe = 1 ORDER BY id ASC', $tables['translation_run_units'], $run_id ) );
	}

	/**
	 * Update one unit row by identity.
	 *
	 * @param array<string,mixed> $row  Unit row.
	 * @param array<string,mixed> $data Changed values.
	 * @return int|WP_Error Affected rows or a storage error.
	 */
	public function update_unit( array $row, array $data ) {
		return $this->update(
			Free_Library_Translation_Runs_Schema::tables( $this->database )['translation_run_units'],
			$data,
			array( 'id' => (int) $row['id'] )
		);
	}

	/**
	 * End one unit row with an explicit state.
	 *
	 * @param array<string,mixed> $row      Unit row.
	 * @param string              $status   Ending.
	 * @param string              $reason   Reason, or an empty string.
	 * @param int|null            $problems Problem count to store, or null to keep it.
	 * @return int|WP_Error Affected rows or a storage error.
	 */
	public function end_unit( array $row, string $status, string $reason, ?int $problems = null ) {
		$data = array(
			'status'      => $status,
			'reason'      => '' === $reason ? null : $reason,
			'batch_id'    => null,
			'handed_json' => null,
			'handed_at'   => null,
			'updated_at'  => gmdate( 'Y-m-d H:i:s' ),
		);
		if ( null !== $problems ) {
			$data['problems'] = $problems;
		}
		return $this->update_unit( $row, $data );
	}

	/**
	 * End every open row with an explicit state.
	 *
	 * @param list<array<string,mixed>> $rows   Unit rows.
	 * @param string                    $status Ending.
	 * @param string                    $reason Reason.
	 * @return true|WP_Error Whether every unit ended.
	 */
	public function end_units( array $rows, string $status, string $reason ) {
		foreach ( $rows as $row ) {
			if ( in_array( (string) $row['status'], Free_Library_Translation_Run_Service::OPEN_STATES, true ) ) {
				$ended = $this->end_unit( $row, $status, $reason );
				if ( is_wp_error( $ended ) ) {
					return $ended;
				}
			}
		}
		return true;
	}

	/**
	 * Return handed-in units to the run as problems.
	 *
	 * @param list<array<string,mixed>> $rows   Unit rows.
	 * @param string                    $reason Reason.
	 * @return true|WP_Error Whether every handed unit was reopened.
	 */
	public function reopen_units( array $rows, string $reason ) {
		foreach ( $rows as $row ) {
			if ( null === $row['handed_json'] ) {
				continue;
			}
			$problems = (int) $row['problems'] + 1;
			if ( $problems >= 3 ) {
				$failed = $this->end_unit( $row, 'failed', $reason, $problems );
				if ( is_wp_error( $failed ) ) {
					return $failed;
				}
				continue;
			}
			$updated = $this->update_unit(
				$row,
				array(
					'status'      => 'problem',
					'reason'      => $reason,
					'problems'    => $problems,
					'batch_id'    => null,
					'handed_json' => null,
					'handed_at'   => null,
					'unit_json'   => empty( $row['probe'] ) ? null : $row['unit_json'],
				)
			);
			if ( is_wp_error( $updated ) ) {
				return $updated;
			}
		}
		return true;
	}

	/**
	 * Return one batch's unhanded units to pending.
	 *
	 * @param int $batch_id Batch identifier.
	 * @return void
	 */
	public function return_lease( int $batch_id ): void {
		$tables = Free_Library_Translation_Runs_Schema::tables( $this->database );
		$row    = $this->row( $this->prepare( 'SELECT * FROM %i WHERE id = %d', $tables['translation_batches'], $batch_id ) );
		if ( ! is_array( $row ) ) {
			return;
		}
		$batch = $this->decode_batch( $row );
		if ( is_wp_error( $batch ) ) {
			return;
		}
		$updated = $this->conditional_update(
			'UPDATE %i SET status = %s, lease_token_hash = NULL, lease_expires_at = NULL, updated_at = %s WHERE id = %d AND status = %s',
			array( $tables['translation_batches'], 'returned', gmdate( 'Y-m-d H:i:s' ), $batch_id, 'leased' )
		);
		if ( is_wp_error( $updated ) || 1 !== $updated ) {
			return;
		}
		foreach ( $this->batch_unit_rows( $batch ) as $unit ) {
			if ( 'leased' === $unit['status'] && null === $unit['handed_json'] && (int) ( $unit['batch_id'] ?? 0 ) === (int) $batch['id'] ) {
				$this->update(
					$tables['translation_run_units'],
					array(
						'status'    => 'pending',
						'batch_id'  => null,
						'unit_json' => empty( $unit['probe'] ) ? null : $unit['unit_json'],
					),
					array(
						'id'          => (int) $unit['id'],
						'batch_id'    => (int) $batch['id'],
						'status'      => 'leased',
						'handed_json' => null,
					)
				);
			}
		}
	}

	/**
	 * Lazily finalise a submission interrupted beyond the lease and grace window.
	 *
	 * @param array<string,mixed> $run Decoded run.
	 * @return true|WP_Error Recovery result.
	 */
	public function recover_stale_submitting( array $run ) {
		$tables = Free_Library_Translation_Runs_Schema::tables( $this->database );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( Free_Library_Translation_Run_Service::LEASE_SECONDS + Free_Library_Translation_Run_Service::SUBMITTING_GRACE_SECONDS ) );
		$rows   = $this->rows(
			$this->prepare(
				'SELECT * FROM %i WHERE run_id = %d AND status = %s AND submitting_since IS NOT NULL AND submitting_since <= %s ORDER BY sequence ASC',
				$tables['translation_batches'],
				(int) $run['id'],
				'submitting',
				$cutoff
			)
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		foreach ( $rows as $row ) {
			$batch   = $this->decode_batch( $row );
			$updated = $this->conditional_update(
				'UPDATE %i SET status = %s, lease_expires_at = NULL, submitting_since = NULL, updated_at = %s WHERE id = %d AND status = %s AND submitting_since <= %s',
				array( $tables['translation_batches'], 'submitted', gmdate( 'Y-m-d H:i:s' ), $batch['id'], 'submitting', $cutoff )
			);
			if ( is_wp_error( $updated ) ) {
				return $updated;
			}
			if ( 1 !== $updated ) {
				continue;
			}
			foreach ( $this->batch_unit_rows( $batch ) as $unit ) {
				if ( 'leased' === $unit['status'] && null === $unit['handed_json'] && (int) ( $unit['batch_id'] ?? 0 ) === (int) $batch['id'] ) {
					$problems = (int) $unit['problems'] + 1;
					$updated_unit = $this->update(
						$tables['translation_run_units'],
						array(
							'status'   => $problems >= 3 ? 'failed' : 'problem',
							'reason'   => 'server_error',
							'problems' => $problems,
							'batch_id' => null,
						),
						array(
							'id'          => (int) $unit['id'],
							'batch_id'    => (int) $batch['id'],
							'status'      => 'leased',
							'handed_json' => null,
						)
					);
					if ( is_wp_error( $updated_unit ) ) {
						return $updated_unit;
					}
				}
			}
		}
		return true;
	}

	/**
	 * Return every expired lease's unhanded units to pending.
	 *
	 * @param array<string,mixed> $run Decoded run.
	 * @return true|WP_Error Whether recovery ran.
	 */
	public function recover_expired_leases( array $run ) {
		$tables = Free_Library_Translation_Runs_Schema::tables( $this->database );
		$now    = gmdate( 'Y-m-d H:i:s' );
		$rows   = $this->rows(
			$this->prepare(
				'SELECT * FROM %i WHERE run_id = %d AND status = %s AND lease_expires_at <= %s ORDER BY sequence ASC',
				$tables['translation_batches'],
				(int) $run['id'],
				'leased',
				$now
			)
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		foreach ( $rows as $row ) {
			$batch   = $this->decode_batch( $row );
			$updated = $this->conditional_update(
				'UPDATE %i SET status = %s, lease_token_hash = NULL, lease_expires_at = NULL, updated_at = %s WHERE id = %d AND status = %s AND lease_expires_at <= %s',
				array( $tables['translation_batches'], 'returned', $now, $batch['id'], 'leased', $now )
			);
			if ( is_wp_error( $updated ) ) {
				return $updated;
			}
			if ( 1 !== $updated ) {
				continue;
			}
			foreach ( $this->batch_unit_rows( $batch ) as $unit ) {
				if ( 'leased' === $unit['status'] && null === $unit['handed_json'] && (int) ( $unit['batch_id'] ?? 0 ) === (int) $batch['id'] ) {
					$returned = $this->update(
						$tables['translation_run_units'],
						array(
							'status'    => 'pending',
							'batch_id'  => null,
							'unit_json' => empty( $unit['probe'] ) ? null : $unit['unit_json'],
						),
						array(
							'id'          => (int) $unit['id'],
							'batch_id'    => (int) $batch['id'],
							'status'      => 'leased',
							'handed_json' => null,
						)
					);
					if ( is_wp_error( $returned ) ) {
						return $returned;
					}
				}
			}
		}
		return true;
	}
}
