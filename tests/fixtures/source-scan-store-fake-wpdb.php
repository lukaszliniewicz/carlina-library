<?php
/**
 * Stateful wpdb double shared by source-scan-store contract tests.
 *
 * @package FreeLibraryTests
 */

declare(strict_types=1);

final class Source_Scan_Store_Fake_WPDB {
	public $prefix = 'wp_';
	public $last_error = '';
	public $sources = array();
	public $sessions = array();
	public $objects = array();
	public $entries = array();
	public $spools = array();
	public $write_count = 0;
	public $transaction_start_count = 0;
	public $in_transaction = false;
	public $fail_next_write = null;
	public $fail_guard_probe = false;
	public $fail_commit = false;
	public $fail_rollback = '';
	public $rollback_count = 0;
	public $touch_batch_count = 0;
	public $source_locked = false;
	public $on_objects_read = null;
	public $write_log = array();

	/**
	 * Selected raw review rows; null retains the ordinary joined result.
	 *
	 * @var array<array-key,mixed>|null
	 */
	public $review_rows = null;

	private $snapshot = null;
	private $prepared = array();
	private $prepared_sequence = 0;
	private $next_source_id = 1;
	private $next_session_id = 1;
	private $next_object_id = 1;
	private $next_entry_id = 1;
	private $guard_savepoint = false;
	private $last_diagnostic = null;
	private $errors_suppressed = false;

	public function suppress_errors( $suppress = true ) {
		$previous = $this->errors_suppressed;
		$this->errors_suppressed = (bool) $suppress;
		return $previous;
	}

	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$token = '__scan_prepared_' . ++$this->prepared_sequence;
		$this->prepared[ $token ] = array( 'query' => $query, 'args' => $args );
		return $token;
	}

	public function query( $query ) {
		if ( 0 === strpos( $query, 'SAVEPOINT free_library_command_guard_' ) ) {
			if ( $this->fail_guard_probe ) {
				$this->fail_guard_probe = false;
				$this->last_error = 'guard probe unavailable';
				$this->last_diagnostic = array( 'Level' => 'Error', 'Code' => 2013, 'Message' => 'connection unavailable' );
				return false;
			}
			$this->guard_savepoint = $this->in_transaction;
			return 0;
		}
		if ( 0 === strpos( $query, 'RELEASE SAVEPOINT free_library_command_guard_' ) ) {
			if ( $this->guard_savepoint ) {
				$this->guard_savepoint = false;
				return 0;
			}
			$this->last_error = 'SAVEPOINT does not exist';
			$this->last_diagnostic = array( 'Level' => 'Error', 'Code' => 1305, 'Message' => 'SAVEPOINT does not exist' );
			return false;
		}
		if ( 'START TRANSACTION' === $query ) {
			if ( $this->in_transaction ) {
				$this->last_error = 'transaction already active';
				return false;
			}
			$this->snapshot = array( $this->sessions, $this->objects, $this->entries, $this->spools );
			$this->in_transaction = true;
			$this->source_locked = false;
			++$this->transaction_start_count;
			return 0;
		}
		if ( 'ROLLBACK AND NO CHAIN NO RELEASE' === $query ) {
			++$this->rollback_count;
			if ( 'throw' === $this->fail_rollback ) {
				$this->fail_rollback = '';
				throw new RuntimeException( 'rollback transport failure' );
			}
			if ( 'error' === $this->fail_rollback ) {
				$this->fail_rollback = '';
				$this->last_error = 'rollback failed';
				return false;
			}
			if ( 'false' === $this->fail_rollback ) {
				$this->fail_rollback = '';
				return false;
			}
			if ( $this->in_transaction && is_array( $this->snapshot ) ) {
				list( $this->sessions, $this->objects, $this->entries, $this->spools ) = $this->snapshot;
			}
			$this->snapshot = null;
			$this->in_transaction = false;
			$this->source_locked = false;
			return 0;
		}
		if ( 'COMMIT AND NO CHAIN NO RELEASE' === $query ) {
			if ( 'open' === $this->fail_commit ) {
				$this->fail_commit = '';
				$this->last_error = 'commit failed';
				return false;
			}
			if ( $this->fail_commit ) {
				$this->fail_commit = false;
				$this->snapshot = null;
				$this->in_transaction = false;
				$this->last_error = 'ambiguous commit';
				return false;
			}
			$this->snapshot = null;
			$this->in_transaction = false;
			$this->source_locked = false;
			return 0;
		}

		$prepared = $this->prepared[ $query ] ?? null;
		if ( ! is_array( $prepared ) ) {
			$this->last_error = 'unprepared write';
			return false;
		}
		$sql   = $prepared['query'];
		$args  = $prepared['args'];
		$which = $this->write_kind( $sql );
		$this->write_log[] = $which;
		if ( null !== $this->fail_next_write && $this->fail_next_write === $which ) {
			$this->fail_next_write = null;
			return 0;
		}

		if ( 'session_insert' === $which ) {
			$scan_fingerprint = $args[1];
			foreach ( $this->sessions as $row ) {
				if ( $row['scan_fingerprint'] === $scan_fingerprint ) {
					return 0;
				}
			}
			$source = $this->find_source( $args[10], (int) $args[11] );
			if ( null === $source || 1 !== (int) $source['enabled'] ) {
				return 0;
			}
			$id = $this->next_session_id++;
			$this->sessions[ $id ] = array(
				'id' => $id, 'scan_ref' => $args[0], 'scan_fingerprint' => $scan_fingerprint,
				'source_id' => $source['id'], 'source_configuration_generation' => (int) $source['configuration_generation'],
				'traversal_contract_version' => (int) $args[2], 'traversal_policy_fingerprint' => $args[3], 'lifecycle_state' => 'prepared',
				'revision' => 1, 'cursor_state' => $args[4], 'cursor_fingerprint' => $args[5],
				'examined_count' => 0, 'observed_count' => 0, 'finding_count' => 0,
				'created_by' => (int) $args[6], 'updated_by' => (int) $args[7], 'created_at' => $args[8], 'updated_at' => $args[9], 'completed_at' => null, 'active_source_id' => null,
			);
			++$this->write_count;
			return 1;
		}
		if ( 'object_insert' === $which ) {
			$identity = $args[4];
			foreach ( $this->objects as $row ) {
				if ( (int) $row['source_id'] === (int) $args[1] && $row['identity_kind'] === $args[3] && $row['identity_fingerprint'] === $identity ) {
					return 0;
				}
			}
			$id = $this->next_object_id++;
			$this->objects[ $id ] = array(
				'id' => $id, 'object_uuid' => $args[0], 'source_id' => (int) $args[1], 'source_configuration_generation' => (int) $args[2],
				'identity_kind' => $args[3], 'identity_fingerprint' => $identity, 'locator_ref' => $args[5], 'locator_fingerprint' => $args[6],
				'observation_revision' => 1, 'observation_state' => 'available', 'display_name' => $args[7], 'media_type' => '' === $args[8] ? null : $args[8],
				'size_bytes' => null === $args[9] ? null : (int) $args[9], 'modified_at' => '' === $args[10] ? null : $args[10],
				'etag_fingerprint' => '' === $args[11] ? null : $args[11], 'checksum_algorithm' => '' === $args[12] ? null : $args[12], 'checksum_fingerprint' => '' === $args[13] ? null : $args[13],
				'first_observed_at' => $args[14], 'last_observed_at' => $args[15], 'created_at' => $args[16], 'updated_at' => $args[17],
			);
			++$this->write_count;
			return 1;
		}
		if ( 'object_touch' === $which ) {
			$row = $this->objects[ (int) $args[3] ] ?? null;
			if ( ! is_array( $row ) || (int) $row['observation_revision'] !== (int) $args[4] ) { return 0; }
			$row['last_observed_at'] = $args[0]; $row['updated_at'] = $args[1]; $row['source_configuration_generation'] = (int) $args[2]; $this->objects[ (int) $args[3] ] = $row;
			++$this->write_count;
			return 1;
		}
		if ( 'object_update' === $which ) {
			$id = (int) $args[13];
			$row = $this->objects[ $id ] ?? null;
			if ( ! is_array( $row ) || (int) $row['observation_revision'] !== (int) $args[14] || (int) $row['source_configuration_generation'] !== (int) $args[15] ) { return 0; }
			$row['source_configuration_generation'] = (int) $args[0]; $row['locator_ref'] = $args[1]; $row['locator_fingerprint'] = $args[2]; $row['observation_revision'] = (int) $args[3]; $row['observation_state'] = 'available'; $row['display_name'] = $args[4]; $row['media_type'] = '' === $args[5] ? null : $args[5]; $row['size_bytes'] = null === $args[6] ? null : (int) $args[6]; $row['modified_at'] = '' === $args[7] ? null : $args[7]; $row['etag_fingerprint'] = '' === $args[8] ? null : $args[8]; $row['checksum_algorithm'] = '' === $args[9] ? null : $args[9]; $row['checksum_fingerprint'] = '' === $args[10] ? null : $args[10]; $row['last_observed_at'] = $args[11]; $row['updated_at'] = $args[12];
			if ( false !== strpos( $sql, 'sample_fingerprint = NULL' ) ) { $row['sample_fingerprint'] = null; }
			$this->objects[ $id ] = $row; ++$this->write_count; return 1;
		}
		if ( 'membership_update' === $which ) {
			$entry_id = (int) $args[2];
			$row = $this->entries[ $entry_id ] ?? null;
			if ( ! is_array( $row ) || (int) $row['scan_id'] !== (int) $args[3] || (int) $row['source_object_id'] !== (int) $args[4] || 'observed' !== $row['entry_state'] ) { return 0; }
			$row['source_object_observation_revision'] = (int) $args[0]; $row['evidence_fingerprint'] = $args[1]; $this->entries[ $entry_id ] = $row;
			++$this->write_count; return 1;
		}
		if ( 'membership_insert' === $which ) {
			$scan_id = (int) $args[0]; $object_id = (int) $args[2];
			foreach ( $this->entries as $row ) { if ( (int) $row['scan_id'] === $scan_id && (int) $row['source_object_id'] === $object_id ) { return 0; } }
			$id = $this->next_entry_id++;
			$this->entries[ $id ] = array( 'id' => $id, 'scan_id' => $scan_id, 'entry_fingerprint' => $args[1], 'source_object_id' => $object_id, 'source_object_observation_revision' => (int) $args[3], 'entry_state' => 'observed', 'evidence_fingerprint' => $args[4], 'reason_code' => null, 'created_at' => $args[5] );
			++$this->write_count; return 1;
		}
		if ( 'finding_insert' === $which ) {
			$scan_id = (int) $args[0];
			foreach ( $this->entries as $row ) { if ( (int) $row['scan_id'] === $scan_id && $row['entry_fingerprint'] === $args[1] ) { return 0; } }
			$id = $this->next_entry_id++;
			$this->entries[ $id ] = array( 'id' => $id, 'scan_id' => $scan_id, 'entry_fingerprint' => $args[1], 'source_object_id' => null, 'source_object_observation_revision' => null, 'entry_state' => 'finding', 'evidence_fingerprint' => $args[2], 'reason_code' => $args[3], 'created_at' => $args[4] );
			++$this->write_count; return 1;
		}
		if ( 'session_page_cas' === $which ) {
			$id = (int) $args[10]; $row = $this->sessions[ $id ] ?? null;
			if ( ! is_array( $row ) || $row['lifecycle_state'] !== $args[11] || (int) $row['revision'] !== (int) $args[12] || $row['cursor_fingerprint'] !== $args[13] || (int) $row['examined_count'] !== (int) $args[14] || (int) $row['observed_count'] !== (int) $args[15] || (int) $row['finding_count'] !== (int) $args[16] || null !== $row['completed_at'] ) { return 0; }
			if ( 0 !== (int) $args[1] ) { foreach ( $this->sessions as $other_id => $other ) { if ( $other_id !== $id && null !== $other['active_source_id'] && (int) $other['active_source_id'] === (int) $args[1] ) { return 0; } } }
			$row['lifecycle_state'] = $args[0]; $row['active_source_id'] = (int) $args[1]; $row['revision'] = (int) $args[2]; $row['cursor_state'] = $args[3]; $row['cursor_fingerprint'] = $args[4]; $row['examined_count'] = (int) $args[5]; $row['observed_count'] = (int) $args[6]; $row['finding_count'] = (int) $args[7]; $row['updated_by'] = (int) $args[8]; $row['updated_at'] = $args[9]; $this->sessions[ $id ] = $row;
			++$this->write_count; return 1;
		}
		if ( 'session_claim_release' === $which ) {
			$id = (int) $args[0]; $source_id = (int) $args[1]; $row = $this->sessions[ $id ] ?? null;
			if ( ! is_array( $row ) || null === $row['active_source_id'] || (int) $row['active_source_id'] !== $source_id ) { return 0; }
			$row['active_source_id'] = null; $this->sessions[ $id ] = $row;
			++$this->write_count; return 1;
		}
		if ( 'session_terminal_cas' === $which ) {
			$id = (int) $args[5]; $row = $this->sessions[ $id ] ?? null;
			$expected_state = $args[8] ?? 'active';
			if ( ! is_array( $row ) || $expected_state !== $row['lifecycle_state'] || (int) $row['revision'] !== (int) $args[6] || $row['cursor_fingerprint'] !== $args[7] || null !== $row['completed_at'] ) { return 0; }
			$row['lifecycle_state'] = $args[0]; $row['revision'] = (int) $args[1]; $row['updated_by'] = (int) $args[2]; $row['updated_at'] = $args[3]; $row['completed_at'] = $args[4]; $row['active_source_id'] = null; $this->sessions[ $id ] = $row;
			++$this->write_count; return 1;
		}
		if ( 'object_touch_batch' === $which ) {
			$count = 0;
			foreach ( array_slice( $args, 3 ) as $id ) {
				$row = $this->objects[ (int) $id ] ?? null;
				if ( ! is_array( $row ) ) { continue; }
				$row['last_observed_at'] = $args[0]; $row['updated_at'] = $args[1]; $row['source_configuration_generation'] = (int) $args[2]; $this->objects[ (int) $id ] = $row;
				++$count;
			}
			++$this->touch_batch_count;
			++$this->write_count;
			return $count;
		}
		$this->last_error = 'unexpected write: ' . $sql;
		return false;
	}

	/** The object selects never name the analysis-owned sample column. */
	private static function selected( array $object ): array { unset( $object['sample_fingerprint'] ); return $object; }

	public function get_row( $query, $format = 'ARRAY_A' ) {
		if ( 'SHOW ERRORS LIMIT 1' === $query ) {
			$diagnostic = $this->last_diagnostic; $this->last_diagnostic = null; $this->last_error = ''; return $diagnostic;
		}
		$prepared = $this->prepared[ $query ] ?? null;
		if ( ! is_array( $prepared ) ) { $this->last_error = 'unexpected row query'; return null; }
		$sql = $prepared['query']; $args = $prepared['args'];
		if ( false !== strpos( $sql, "( lifecycle_state = 'active' OR ( ( lifecycle_state = 'completed' OR ( lifecycle_state = 'failed' AND revision > 2 ) ) AND completed_at >= %s ) )" ) ) {
			foreach ( $this->sessions as $session ) {
				if ( (int) $session['source_id'] !== (int) $args[0] || (int) $session['id'] === (int) $args[1] ) { continue; }
				if ( 'active' === $session['lifecycle_state'] || ( self::ended( $session ) && null !== $session['completed_at'] && strcmp( $session['completed_at'], (string) $args[2] ) >= 0 ) ) {
					return array( 'scan_ref' => $session['scan_ref'] );
				}
			}
			return null;
		}
		if ( false !== strpos( $sql, "AND ( lifecycle_state = 'completed' OR ( lifecycle_state = 'failed' AND revision > 2 ) ) AND completed_at >= %s" ) ) {
			foreach ( $this->sessions as $session ) {
				if ( (int) $session['source_id'] === (int) $args[0] && (int) $session['id'] !== (int) $args[1] && self::ended( $session ) && null !== $session['completed_at'] && strcmp( $session['completed_at'], (string) $args[2] ) >= 0 ) {
					return array( 'scan_ref' => $session['scan_ref'] );
				}
			}
			return null;
		}
		if ( false !== strpos( $sql, 'WHERE active_source_id = %d' ) ) {
			foreach ( $this->sessions as $session ) {
				if ( null !== $session['active_source_id'] && (int) $session['active_source_id'] === (int) $args[0] ) {
					return false !== strpos( $sql, 'SELECT id, lifecycle_state FROM' ) ? array( 'id' => $session['id'], 'lifecycle_state' => $session['lifecycle_state'] ) : array( 'scan_ref' => $session['scan_ref'] );
				}
			}
			return null;
		}
		if ( false !== strpos( $sql, 'SELECT ss.completed_at FROM wp_free_library_source_scan_sessions ss' ) ) {
			$source_id = null;
			foreach ( $this->sources as $source ) {
				if ( $source['source_uuid'] === $args[0] ) {
					$source_id = (int) $source['id'];
					break;
				}
			}
			$latest = null;
			foreach ( $this->sessions as $session ) {
				if ( null !== $source_id && (int) $session['source_id'] === $source_id && null !== $session['completed_at'] ) {
					if ( null === $latest || strcmp( $session['completed_at'], $latest['completed_at'] ) > 0 || ( $session['completed_at'] === $latest['completed_at'] && (int) $session['id'] > (int) $latest['id'] ) ) {
						$latest = $session;
					}
				}
			}
			return null === $latest ? null : array( 'completed_at' => $latest['completed_at'] );
		}
		if ( false !== strpos( $sql, 'FROM wp_free_library_source_scan_sessions ss' ) ) {
			if ( false !== strpos( $sql, 'WHERE ss.source_id = %d' ) ) {
				foreach ( $this->sessions as $session ) {
					if ( (int) $session['source_id'] === (int) $args[0] && 'active' === $session['lifecycle_state'] ) {
						return $this->session_row( $session );
					}
				}
				return null;
			}
			$session = $this->find_session_by_fingerprint( $args[0] ); if ( null === $session ) { return null; }
			return $this->session_row( $session );
		}
		if ( false !== strpos( $sql, 'FROM wp_free_library_source_scan_spools' ) ) {
			foreach ( $this->spools as $spool ) {
				if ( false !== strpos( $sql, 'spool_uuid = %s' ) && $spool['spool_uuid'] === $args[0] ) {
					return $spool;
				}
			}
			return null;
		}
		if ( false !== strpos( $sql, 'SELECT id FROM wp_free_library_catalogue_sources WHERE id = %d' ) ) {
			$source = $this->sources[ (int) $args[0] ] ?? null;
			if ( ! is_array( $source ) ) { return null; }
			if ( $this->in_transaction && false !== strpos( $sql, 'FOR UPDATE' ) ) { $this->source_locked = true; }
			return array( 'id' => $source['id'] );
		}
		if ( false !== strpos( $sql, 'SELECT id, source_uuid, configuration_generation, enabled FROM wp_free_library_catalogue_sources' ) ) {
			$source = $this->sources[ (int) $args[0] ] ?? null; if ( ! is_array( $source ) || $source['source_uuid'] !== $args[1] || (int) $source['configuration_generation'] !== (int) $args[2] || 1 !== (int) $source['enabled'] ) { return null; }
			return array( 'id' => $source['id'], 'source_uuid' => $source['source_uuid'], 'configuration_generation' => $source['configuration_generation'], 'enabled' => $source['enabled'] );
		}
		if ( false !== strpos( $sql, 'SELECT e.source_object_id FROM wp_free_library_source_scan_entries e INNER JOIN' ) ) {
			foreach ( $this->entries as $entry ) { $object = $this->objects[ (int) $entry['source_object_id'] ] ?? null; if ( is_array( $object ) && (int) $entry['scan_id'] === (int) $args[0] && (int) $object['source_id'] === (int) $args[1] && $object['identity_kind'] === $args[2] && $object['identity_fingerprint'] === $args[3] ) { return array( 'source_object_id' => $entry['source_object_id'] ); } }
			return null;
		}
		if ( false !== strpos( $sql, 'SELECT e.entry_fingerprint FROM wp_free_library_source_scan_entries e WHERE e.scan_id' ) ) {
			foreach ( $this->entries as $entry ) { if ( (int) $entry['scan_id'] === (int) $args[0] && $entry['entry_fingerprint'] === $args[1] ) { return array( 'entry_fingerprint' => $entry['entry_fingerprint'] ); } }
			return null;
		}
		if ( false !== strpos( $sql, 'FROM wp_free_library_source_objects' ) ) {
			if ( false !== strpos( $sql, 'WHERE source_id = %d AND identity_kind' ) ) { foreach ( $this->objects as $object ) { if ( (int) $object['source_id'] === (int) $args[0] && $object['identity_kind'] === $args[1] && $object['identity_fingerprint'] === $args[2] ) { return self::selected( $object ); } } return null; }
			if ( false !== strpos( $sql, 'WHERE object_uuid = %s' ) ) { foreach ( $this->objects as $object ) { if ( $object['object_uuid'] === $args[0] ) { return self::selected( $object ); } } return null; }
			$id = (int) $args[0]; return isset( $this->objects[ $id ] ) ? self::selected( $this->objects[ $id ] ) : null;
		}
		if ( false !== strpos( $sql, 'SELECT e.scan_id, e.entry_fingerprint, e.source_object_id, e.source_object_observation_revision, e.entry_state, e.evidence_fingerprint, e.reason_code, e.created_at, o.object_uuid FROM' ) ) {
			foreach ( $this->entries as $entry ) { $object = $this->objects[ (int) $entry['source_object_id'] ] ?? null; if ( is_array( $object ) && (int) $entry['scan_id'] === (int) $args[0] && (int) $object['source_id'] === (int) $args[1] && $object['identity_kind'] === $args[2] && $object['identity_fingerprint'] === $args[3] ) { return array( 'scan_id' => $entry['scan_id'], 'entry_fingerprint' => $entry['entry_fingerprint'], 'source_object_id' => $entry['source_object_id'], 'source_object_observation_revision' => $entry['source_object_observation_revision'], 'entry_state' => $entry['entry_state'], 'evidence_fingerprint' => $entry['evidence_fingerprint'], 'reason_code' => $entry['reason_code'], 'created_at' => $entry['created_at'], 'object_uuid' => $object['object_uuid'] ); } }
			return null;
		}
		if ( false !== strpos( $sql, 'SELECT id, scan_id, entry_fingerprint, source_object_id, source_object_observation_revision, entry_state, evidence_fingerprint, reason_code, created_at FROM wp_free_library_source_scan_entries WHERE scan_id = %d AND source_object_id = %d' ) ) {
			foreach ( $this->entries as $entry ) {
				if ( (int) $entry['scan_id'] === (int) $args[0] && (int) $entry['source_object_id'] === (int) $args[1] ) {
					return array( 'id' => $entry['id'], 'scan_id' => $entry['scan_id'], 'entry_fingerprint' => $entry['entry_fingerprint'], 'source_object_id' => $entry['source_object_id'], 'source_object_observation_revision' => $entry['source_object_observation_revision'], 'entry_state' => $entry['entry_state'], 'evidence_fingerprint' => $entry['evidence_fingerprint'], 'reason_code' => $entry['reason_code'], 'created_at' => $entry['created_at'] );
				}
			}
			return null;
		}
		if ( false !== strpos( $sql, 'SELECT scan_id, entry_fingerprint, source_object_id, source_object_observation_revision, entry_state, evidence_fingerprint, reason_code, created_at FROM' ) ) {
			foreach ( $this->entries as $entry ) {
				if ( (int) $entry['scan_id'] !== (int) $args[0] || $entry['entry_fingerprint'] !== $args[1] ) { continue; }
				if ( false !== strpos( $sql, 'WHERE scan_id = %d AND entry_fingerprint = %s' ) ) { return array( 'scan_id' => $entry['scan_id'], 'entry_fingerprint' => $entry['entry_fingerprint'], 'source_object_id' => $entry['source_object_id'], 'source_object_observation_revision' => $entry['source_object_observation_revision'], 'entry_state' => $entry['entry_state'], 'evidence_fingerprint' => $entry['evidence_fingerprint'], 'reason_code' => $entry['reason_code'], 'created_at' => $entry['created_at'] ); }
			}
			if ( false !== strpos( $sql, 'WHERE scan_id = %d AND entry_fingerprint = %s' ) ) { return null; }
			foreach ( $this->entries as $entry ) { if ( (int) $entry['scan_id'] === (int) $args[0] && (int) $entry['source_object_id'] === (int) $args[1] ) { return array( 'scan_id' => $entry['scan_id'], 'entry_fingerprint' => $entry['entry_fingerprint'], 'source_object_id' => $entry['source_object_id'], 'source_object_observation_revision' => $entry['source_object_observation_revision'], 'entry_state' => $entry['entry_state'], 'evidence_fingerprint' => $entry['evidence_fingerprint'], 'reason_code' => $entry['reason_code'], 'created_at' => $entry['created_at'] ); } }
			return null;
		}
		$this->last_error = 'unrecognised SELECT: ' . $sql; return null;
	}

	public function get_results( $query, $format = 'ARRAY_A' ) {
		$prepared = $this->prepared[ $query ] ?? null;
		if ( ! is_array( $prepared ) ) { $this->last_error = 'unexpected results query'; return array(); }
		$sql = $prepared['query']; $args = $prepared['args'];
		if ( false !== strpos( $sql, 'FROM wp_free_library_source_scan_sessions ss INNER JOIN' ) && false !== strpos( $sql, 'WHERE s.source_uuid = %s' ) ) {
			$source_id = null;
			foreach ( $this->sources as $source ) {
				if ( $source['source_uuid'] === $args[0] ) {
					$source_id = (int) $source['id'];
					break;
				}
			}
			$rows = array();
			if ( null !== $source_id ) {
				$open_only = false !== strpos( $sql, "ss.lifecycle_state IN ('prepared', 'active')" );
				foreach ( $this->sessions as $session ) {
					if ( (int) $session['source_id'] === $source_id && ( ! $open_only || in_array( $session['lifecycle_state'], array( 'prepared', 'active' ), true ) ) ) {
						$rows[] = $this->session_row( $session );
					}
				}
				if ( $open_only ) {
					usort( $rows, static function ( array $left, array $right ): int { return (int) $left['id'] <=> (int) $right['id']; } );
				} else {
					usort( $rows, static function ( array $left, array $right ): int { return (int) $right['id'] <=> (int) $left['id']; } );
				}
				$rows = array_slice( $rows, 0, (int) $args[1] );
			}
			return $rows;
		}
		if ( false !== strpos( $sql, 'FROM wp_free_library_source_scan_sessions WHERE source_id = %d AND lifecycle_state' ) ) {
			$rows = array();
			foreach ( $this->sessions as $session ) {
				if ( (int) $session['source_id'] === (int) $args[0] && 'active' === $session['lifecycle_state'] ) {
					$rows[] = array( 'id' => $session['id'], 'scan_ref' => $session['scan_ref'] );
				}
			}
			return $rows;
		}
		if ( false !== strpos( $sql, 'FROM wp_free_library_source_objects WHERE source_id = %d AND observation_state' ) ) {
			if ( is_callable( $this->on_objects_read ) ) { call_user_func( $this->on_objects_read ); }
			$rows = array();
			foreach ( $this->objects as $object ) {
				if ( (int) $object['source_id'] !== (int) $args[0] || 'available' !== $object['observation_state'] || strcmp( $object['last_observed_at'], (string) $args[1] ) >= 0 || (int) $object['id'] <= (int) $args[2] ) { continue; }
				$rows[] = array( 'id' => $object['id'], 'object_uuid' => $object['object_uuid'], 'locator_ref' => $object['locator_ref'], 'observation_state' => $object['observation_state'], 'observation_revision' => $object['observation_revision'], 'last_observed_at' => $object['last_observed_at'] );
			}
			usort( $rows, static function ( array $left, array $right ): int { return (int) $left['id'] <=> (int) $right['id']; } );
			return array_slice( $rows, 0, (int) $args[3] );
		}
		if ( false === strpos( $sql, 'FROM wp_free_library_source_scan_entries e LEFT JOIN' ) ) { $this->last_error = 'unrecognised results query: ' . $sql; return array(); }
		$rows = array();
		if ( false !== strpos( $sql, 'ORDER BY e.id DESC LIMIT' ) ) {
			$entries = array_values( array_filter( $this->entries, static function ( array $entry ) use ( $prepared ): bool { return (int) $entry['scan_id'] === (int) $prepared['args'][0]; } ) );
			usort( $entries, static function ( array $left, array $right ): int { return (int) $right['id'] <=> (int) $left['id']; } );
			$entries = array_slice( $entries, 0, (int) $prepared['args'][1] );
			foreach ( $entries as $entry ) {
				$object = null === $entry['source_object_id'] ? null : ( $this->objects[ (int) $entry['source_object_id'] ] ?? null );
				$rows[] = array( 'id' => $entry['id'], 'scan_id' => $entry['scan_id'], 'entry_fingerprint' => $entry['entry_fingerprint'], 'source_object_id' => $entry['source_object_id'], 'source_object_observation_revision' => $entry['source_object_observation_revision'], 'entry_state' => $entry['entry_state'], 'evidence_fingerprint' => $entry['evidence_fingerprint'], 'reason_code' => $entry['reason_code'], 'created_at' => $entry['created_at'], 'object_uuid' => is_array( $object ) ? $object['object_uuid'] : null, 'source_id' => is_array( $object ) ? $object['source_id'] : null, 'identity_kind' => is_array( $object ) ? $object['identity_kind'] : null, 'identity_fingerprint' => is_array( $object ) ? $object['identity_fingerprint'] : null, 'observation_revision' => is_array( $object ) ? $object['observation_revision'] : null, 'source_configuration_generation' => is_array( $object ) ? $object['source_configuration_generation'] : null );
			}
			return $rows;
		}
		if ( null !== $this->review_rows ) {
			return $this->review_rows;
		}
		foreach ( $this->entries as $entry ) {
			if ( (int) $entry['scan_id'] !== (int) $prepared['args'][0] ) { continue; }
			$object = null === $entry['source_object_id'] ? null : ( $this->objects[ (int) $entry['source_object_id'] ] ?? null );
			if ( is_array( $object ) ) {
				$rows[] = array( 'scan_id' => $entry['scan_id'], 'entry_fingerprint' => $entry['entry_fingerprint'], 'source_object_id' => $entry['source_object_id'], 'source_object_observation_revision' => $entry['source_object_observation_revision'], 'entry_state' => $entry['entry_state'], 'evidence_fingerprint' => $entry['evidence_fingerprint'], 'reason_code' => $entry['reason_code'], 'created_at' => $entry['created_at'], 'object_id' => $object['id'], 'object_uuid' => $object['object_uuid'], 'source_id' => $object['source_id'], 'source_configuration_generation' => $object['source_configuration_generation'], 'identity_kind' => $object['identity_kind'], 'identity_fingerprint' => $object['identity_fingerprint'], 'locator_ref' => $object['locator_ref'], 'locator_fingerprint' => $object['locator_fingerprint'], 'observation_revision' => $object['observation_revision'], 'observation_state' => $object['observation_state'], 'display_name' => $object['display_name'], 'media_type' => $object['media_type'], 'size_bytes' => $object['size_bytes'], 'modified_at' => $object['modified_at'], 'etag_fingerprint' => $object['etag_fingerprint'], 'checksum_algorithm' => $object['checksum_algorithm'], 'checksum_fingerprint' => $object['checksum_fingerprint'], 'first_observed_at' => $object['first_observed_at'], 'last_observed_at' => $object['last_observed_at'], 'object_created_at' => $object['created_at'], 'object_updated_at' => $object['updated_at'] );
			} else {
				$rows[] = array( 'scan_id' => $entry['scan_id'], 'entry_fingerprint' => $entry['entry_fingerprint'], 'source_object_id' => null, 'source_object_observation_revision' => null, 'entry_state' => $entry['entry_state'], 'evidence_fingerprint' => $entry['evidence_fingerprint'], 'reason_code' => $entry['reason_code'], 'created_at' => $entry['created_at'], 'object_id' => null, 'object_uuid' => null, 'source_id' => null, 'source_configuration_generation' => null, 'identity_kind' => null, 'identity_fingerprint' => null, 'locator_ref' => null, 'locator_fingerprint' => null, 'observation_revision' => null, 'observation_state' => null, 'display_name' => null, 'media_type' => null, 'size_bytes' => null, 'modified_at' => null, 'etag_fingerprint' => null, 'checksum_algorithm' => null, 'checksum_fingerprint' => null, 'first_observed_at' => null, 'last_observed_at' => null, 'object_created_at' => null, 'object_updated_at' => null );
			}
		}
		return $rows;
	}

	private static function ended( array $session ): bool { return 'completed' === $session['lifecycle_state'] || ( 'failed' === $session['lifecycle_state'] && (int) $session['revision'] > 2 ); }
	private function write_kind( string $sql ): ?string {
		if ( 0 === strpos( $sql, 'INSERT INTO ' ) && false !== strpos( $sql, 'source_scan_sessions' ) ) { return 'session_insert'; }
		if ( 0 === strpos( $sql, 'INSERT INTO ' ) && false !== strpos( $sql, 'source_objects' ) ) { return 'object_insert'; }
		if ( 0 === strpos( $sql, 'INSERT INTO ' ) && false !== strpos( $sql, 'source_scan_entries' ) ) { return false !== strpos( $sql, "'finding'" ) ? 'finding_insert' : 'membership_insert'; }
		if ( 0 === strpos( $sql, 'UPDATE ' ) && false !== strpos( $sql, 'WHERE id IN (' ) ) { return 'object_touch_batch'; }
		if ( 0 === strpos( $sql, 'UPDATE ' ) && false !== strpos( $sql, 'SET last_observed_at' ) ) { return 'object_touch'; }
		if ( 0 === strpos( $sql, 'UPDATE ' ) && false !== strpos( $sql, 'source_configuration_generation = %d' ) ) { return 'object_update'; }
		if ( 0 === strpos( $sql, 'UPDATE ' ) && false !== strpos( $sql, 'SET active_source_id = NULL' ) ) { return 'session_claim_release'; }
		if ( 0 === strpos( $sql, 'UPDATE ' ) && false !== strpos( $sql, 'active_source_id = NULL' ) ) { return 'session_terminal_cas'; }
		if ( 0 === strpos( $sql, 'UPDATE ' ) && false !== strpos( $sql, 'SET source_object_observation_revision = %d, evidence_fingerprint = %s' ) ) { return 'membership_update'; }
		if ( 0 === strpos( $sql, 'UPDATE ' ) && false !== strpos( $sql, 'cursor_state = %s' ) ) { return 'session_page_cas'; }
		return null;
	}

	private function find_source( string $uuid, int $generation ) { foreach ( $this->sources as $source ) { if ( $source['source_uuid'] === $uuid && (int) $source['configuration_generation'] === $generation ) { return $source; } } return null; }
	private function session_row( array $session ): array { $source = $this->sources[ (int) $session['source_id'] ] ?? null; return array( 'id' => $session['id'], 'scan_ref' => $session['scan_ref'], 'scan_fingerprint' => $session['scan_fingerprint'], 'source_id' => $session['source_id'], 'source_configuration_generation' => $session['source_configuration_generation'], 'traversal_contract_version' => $session['traversal_contract_version'], 'traversal_policy_fingerprint' => $session['traversal_policy_fingerprint'], 'lifecycle_state' => $session['lifecycle_state'], 'revision' => $session['revision'], 'cursor_state' => $session['cursor_state'], 'cursor_fingerprint' => $session['cursor_fingerprint'], 'examined_count' => $session['examined_count'], 'observed_count' => $session['observed_count'], 'finding_count' => $session['finding_count'], 'created_by' => $session['created_by'], 'updated_by' => $session['updated_by'], 'created_at' => $session['created_at'], 'updated_at' => $session['updated_at'], 'completed_at' => $session['completed_at'], 'active_source_id' => $session['active_source_id'], 'projected_source_uuid' => is_array( $source ) ? $source['source_uuid'] : null, 'projected_source_configuration_generation' => is_array( $source ) ? $source['configuration_generation'] : null, 'projected_source_enabled' => is_array( $source ) ? $source['enabled'] : null ); }
	public function session_id( string $scan_ref ): ?int { foreach ( $this->sessions as $session_id => $session ) { if ( $session['scan_ref'] === $scan_ref ) { return (int) $session_id; } } return null; }
	private function find_session_by_fingerprint( string $fingerprint ) { foreach ( $this->sessions as $session ) { if ( $session['scan_fingerprint'] === $fingerprint ) { return $session; } } return null; }
	public function seed_source( string $uuid, int $generation = 1, int $enabled = 1 ): void { $id = $this->next_source_id++; $this->sources[ $id ] = array( 'id' => $id, 'source_uuid' => $uuid, 'configuration_generation' => $generation, 'enabled' => $enabled ); }
}
