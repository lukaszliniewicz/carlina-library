<?php
/**
 * Stateful ADR-0034 contract coverage for the detached source scan store.
 *
 * This is intentionally a small in-process wpdb replacement. It recognises
 * the production store's prepared SQL, snapshots all owned rows at START
 * TRANSACTION, and therefore exercises the store's CAS/rollback contract
 * without requiring a live WordPress installation.
 */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
define( 'ARRAY_A', 'ARRAY_A' );

function source_scan_store_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function source_scan_store_same( $expected, $actual, string $message ): void {
	source_scan_store_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

function source_scan_store_canonical( $value ) {
	if ( ! is_array( $value ) ) {
		return $value;
	}
	$normalized = array();
	foreach ( $value as $key => $item ) {
		$normalized[ $key ] = source_scan_store_canonical( $item );
	}
	if ( array_keys( $normalized ) !== range( 0, count( $normalized ) - 1 ) ) {
		ksort( $normalized, SORT_STRING );
	}
	return $normalized;
}

/** A deterministic stateful wpdb double for the current scan-store SQL. */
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
			$row = $this->objects[ (int) $args[2] ] ?? null;
			if ( ! is_array( $row ) || (int) $row['observation_revision'] !== (int) $args[3] ) { return 0; }
			$row['last_observed_at'] = $args[0]; $row['updated_at'] = $args[1]; $this->objects[ (int) $args[2] ] = $row;
			++$this->write_count;
			return 1;
		}
		if ( 'object_update' === $which ) {
			$id = (int) $args[13];
			$row = $this->objects[ $id ] ?? null;
			if ( ! is_array( $row ) || (int) $row['observation_revision'] !== (int) $args[14] || (int) $row['source_configuration_generation'] !== (int) $args[15] ) { return 0; }
			$row['source_configuration_generation'] = (int) $args[0]; $row['locator_ref'] = $args[1]; $row['locator_fingerprint'] = $args[2]; $row['observation_revision'] = (int) $args[3]; $row['observation_state'] = 'available'; $row['display_name'] = $args[4]; $row['media_type'] = '' === $args[5] ? null : $args[5]; $row['size_bytes'] = null === $args[6] ? null : (int) $args[6]; $row['modified_at'] = '' === $args[7] ? null : $args[7]; $row['etag_fingerprint'] = '' === $args[8] ? null : $args[8]; $row['checksum_algorithm'] = '' === $args[9] ? null : $args[9]; $row['checksum_fingerprint'] = '' === $args[10] ? null : $args[10]; $row['last_observed_at'] = $args[11]; $row['updated_at'] = $args[12];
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
			if ( ! is_array( $row ) || 'active' !== $row['lifecycle_state'] || (int) $row['revision'] !== (int) $args[6] || $row['cursor_fingerprint'] !== $args[7] || null !== $row['completed_at'] ) { return 0; }
			$row['lifecycle_state'] = $args[0]; $row['revision'] = (int) $args[1]; $row['updated_by'] = (int) $args[2]; $row['updated_at'] = $args[3]; $row['completed_at'] = $args[4]; $row['active_source_id'] = null; $this->sessions[ $id ] = $row;
			++$this->write_count; return 1;
		}
		if ( 'object_touch_batch' === $which ) {
			$count = 0;
			foreach ( array_slice( $args, 2 ) as $id ) {
				$row = $this->objects[ (int) $id ] ?? null;
				if ( ! is_array( $row ) ) { continue; }
				$row['last_observed_at'] = $args[0]; $row['updated_at'] = $args[1]; $this->objects[ (int) $id ] = $row;
				++$count;
			}
			++$this->touch_batch_count;
			++$this->write_count;
			return $count;
		}
		$this->last_error = 'unexpected write: ' . $sql;
		return false;
	}

	public function get_row( $query, $format = 'ARRAY_A' ) {
		if ( 'SHOW ERRORS LIMIT 1' === $query ) {
			$diagnostic = $this->last_diagnostic; $this->last_diagnostic = null; $this->last_error = ''; return $diagnostic;
		}
		$prepared = $this->prepared[ $query ] ?? null;
		if ( ! is_array( $prepared ) ) { $this->last_error = 'unexpected row query'; return null; }
		$sql = $prepared['query']; $args = $prepared['args'];
		if ( false !== strpos( $sql, "( lifecycle_state = 'active' OR ( lifecycle_state IN ('completed', 'failed') AND completed_at >= %s ) )" ) ) {
			foreach ( $this->sessions as $session ) {
				if ( (int) $session['source_id'] !== (int) $args[0] || (int) $session['id'] === (int) $args[1] ) { continue; }
				if ( 'active' === $session['lifecycle_state'] || ( in_array( $session['lifecycle_state'], array( 'completed', 'failed' ), true ) && null !== $session['completed_at'] && strcmp( $session['completed_at'], (string) $args[2] ) >= 0 ) ) {
					return array( 'scan_ref' => $session['scan_ref'] );
				}
			}
			return null;
		}
		if ( false !== strpos( $sql, "AND lifecycle_state IN ('completed', 'failed') AND completed_at >= %s" ) ) {
			foreach ( $this->sessions as $session ) {
				if ( (int) $session['source_id'] === (int) $args[0] && (int) $session['id'] !== (int) $args[1] && in_array( $session['lifecycle_state'], array( 'completed', 'failed' ), true ) && null !== $session['completed_at'] && strcmp( $session['completed_at'], (string) $args[2] ) >= 0 ) {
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
			if ( false !== strpos( $sql, 'WHERE source_id = %d AND identity_kind' ) ) { foreach ( $this->objects as $object ) { if ( (int) $object['source_id'] === (int) $args[0] && $object['identity_kind'] === $args[1] && $object['identity_fingerprint'] === $args[2] ) { return $object; } } return null; }
			if ( false !== strpos( $sql, 'WHERE object_uuid = %s' ) ) { foreach ( $this->objects as $object ) { if ( $object['object_uuid'] === $args[0] ) { return $object; } } return null; }
			$id = (int) $args[0]; return isset( $this->objects[ $id ] ) ? $this->objects[ $id ] : null;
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

require_once __DIR__ . '/../free-library/includes/core/class-free-library-source-scan-store.php';

$schema_ready = static function (): array { return array( 'verified' => true, 'phase' => 'verify', 'schema_version' => 12, 'target_schema_version' => 12, 'status' => 'verified', 'phase_state' => 'verified', 'schema_state' => 'ready', 'marker_state' => 'valid', 'marker_status' => 'ready', 'marker_schema_version' => 12, 'writes' => array( 'tables' => array(), 'options' => array() ), 'errors' => array() ); };
$source_uuid = '11111111-1111-4111-8111-111111111111';
$timestamp = '2026-08-25 12:00:00';
$clock_base = strtotime( '2026-08-25 12:00:00 UTC' );
$clock_tick = 0;
$object_uuid_counter = 0;
$make_store = static function ( Source_Scan_Store_Fake_WPDB $db, $schema = null ) use ( &$object_uuid_counter, &$clock_tick, $clock_base, $schema_ready ): Free_Library_Source_Scan_Store { $schema = null === $schema ? $schema_ready : $schema; return new Free_Library_Source_Scan_Store( $db, 'wp_', $schema, static function () use ( &$object_uuid_counter ) { ++$object_uuid_counter; return sprintf( '22222222-2222-4222-8222-%012x', $object_uuid_counter ); }, static function () use ( &$clock_tick, $clock_base ) { return gmdate( 'Y-m-d H:i:s', $clock_base + $clock_tick++ ); } ); };
$initial_cursor = array( 'schema_version' => 1, 'ordering' => 'bytewise-v1', 'frames' => array( array( 'directory' => null, 'after_name_b64url' => null ) ) );
$done_cursor = array( 'schema_version' => 1, 'ordering' => 'bytewise-v1', 'frames' => array() );
$v2_initial_cursor = array( 'schema_version' => 2, 'ordering' => 'bytewise-v1', 'frames' => array( array( 'directory' => null, 'after_name_b64url' => null ) ) );
$v2_done_cursor = array( 'schema_version' => 2, 'ordering' => 'bytewise-v1', 'frames' => array() );
$v3_initial_cursor = array( 'schema_version' => 3, 'ordering' => 'bytewise-v1', 'directory_locator' => 'books', 'spool_ref' => null, 'spool_revision' => null, 'manifest_fingerprint' => null, 'expected_entry_count' => null, 'expected_byte_count' => null, 'after_ordinal' => 0, 'complete' => false );
$v3_bound_cursor = static function ( int $after, int $expected = 2, ?string $manifest = null, ?string $spool_ref = null ): array { return array( 'schema_version' => 3, 'ordering' => 'bytewise-v1', 'directory_locator' => 'books', 'spool_ref' => null === $spool_ref ? 'spool_v1_33333333-3333-4333-8333-333333333333' : $spool_ref, 'spool_revision' => 7, 'manifest_fingerprint' => null === $manifest ? str_repeat( 'f', 64 ) : $manifest, 'expected_entry_count' => $expected, 'expected_byte_count' => 0 === $expected ? 0 : 20, 'after_ordinal' => $after, 'complete' => $after === $expected ); };
$bad_cursor = array( 'schema_version' => 1, 'ordering' => 'bytewise-v1', 'frames' => array( array( 'directory' => null, 'after_name_b64url' => '=' ) ) );
$policy = str_repeat( 'a', 64 );
$scan_ref = 'scan_v1_test_one';
$create_request = static function ( string $ref = 'scan_v1_test_one', ?string $policy_fingerprint = null ) use ( $source_uuid, $initial_cursor, $policy ): array { return array( 'schema_version' => 1, 'scan_ref' => $ref, 'source_uuid' => $source_uuid, 'source_configuration_generation' => 1, 'traversal_contract_version' => 1, 'traversal_policy_fingerprint' => null === $policy_fingerprint ? $policy : $policy_fingerprint, 'initial_cursor' => $initial_cursor, 'actor' => 7 ); };
$observation = static function ( string $locator = 'books/alpha.pdf', ?string $etag = null ): array { return array( 'source_locator' => $locator, 'media_type' => 'application/pdf', 'size_bytes' => 42, 'modified_at' => '2026-08-25 11:00:00', 'etag_fingerprint' => null === $etag ? str_repeat( 'b', 64 ) : $etag, 'checksum_algorithm' => null, 'checksum_fingerprint' => null ); };

$source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-scan-store.php' );
source_scan_store_assert( class_exists( 'Free_Library_Source_Scan_Store' ), 'scan store declaration is available' );
source_scan_store_assert( is_string( $source ) && false !== strpos( $source, 'function create_session' ) && false !== strpos( $source, 'function inspect_session' ) && false !== strpos( $source, 'function load_cursor' ) && false !== strpos( $source, 'function apply_page' ) && false !== strpos( $source, 'function apply_discovery_page' ) && false !== strpos( $source, 'function apply_ready_spool_discovery_page' ) && false !== strpos( $source, 'function complete_session' ) && false !== strpos( $source, 'function review_status' ), 'ADR-0034 exposes the bounded scan-store operations.' );
source_scan_store_assert( 0 === preg_match( '/\b(?:add_action|add_filter|register_rest_route|wp_schedule_|wp_remote_|file_get_contents|fopen|scandir|glob)\b/i', $source ), 'scan store remains transport-free and does not enumerate or access providers/filesystems.' );
source_scan_store_assert( false !== strpos( $source, 'START TRANSACTION' ) && false !== strpos( $source, 'ROLLBACK AND NO CHAIN NO RELEASE' ) && false !== strpos( $source, 'COMMIT AND NO CHAIN NO RELEASE' ) && false !== strpos( $source, 'FOR UPDATE' ), 'page checkpoints retain explicit transaction, rollback, commit, and row-lock proof anchors.' );
source_scan_store_assert( false !== strpos( $source, 'source_scan_sessions' ) && false !== strpos( $source, 'source_scan_entries' ) && false !== strpos( $source, 'source_objects' ), 'scan store owns only session, membership, and observation persistence.' );

$db = new Source_Scan_Store_Fake_WPDB();
$db->seed_source( $source_uuid );
$store = $make_store( $db );
$invalid = $store->create_session( array( 'schema_version' => 99 ) );
source_scan_store_same( 'invalid_request', $invalid['reason_code'], 'invalid create is rejected' );
source_scan_store_same( 0, $db->write_count, 'invalid create writes nothing' );
$not_ready = $make_store( $db, static function (): array { return array( 'verified' => false ); } );
$result = $not_ready->create_session( $create_request() );
source_scan_store_same( 'not_ready', $result['reason_code'], 'schema-not-ready create is rejected' );
source_scan_store_same( 0, $db->write_count, 'schema-not-ready create writes nothing' );
$generation_mismatch = $create_request( 'scan_v1_generation_mismatch' );
$generation_mismatch['source_configuration_generation'] = 2;
$result = $store->create_session( $generation_mismatch );
source_scan_store_same( 'transient_failure', $result['reason_code'], 'source generation insert guard is fail-closed' );
source_scan_store_same( 0, $db->write_count, 'source generation insert guard writes nothing' );

$created = $store->create_session( $create_request() );
source_scan_store_same( 'ok', $created['state'], 'valid create is accepted' );
source_scan_store_same( 'prepared', $created['session']['lifecycle_state'], 'new session is prepared' );
source_scan_store_same( 1, $created['session']['revision'], 'new session starts at revision one' );
$not_ready_discovery = $not_ready->apply_discovery_page( array( 'schema_version' => 1, 'scan_ref' => $scan_ref, 'expected_revision' => 1, 'expected_cursor_fingerprint' => $created['session']['cursor_fingerprint'], 'expected_counts' => array( 'examined_count' => 0, 'observed_count' => 0, 'finding_count' => 0 ), 'next_cursor' => $done_cursor, 'observations' => array(), 'findings' => array( array( 'entry_fingerprint' => str_repeat( 'e', 64 ), 'evidence_fingerprint' => hash( 'sha256', "free-library/source-scan-finding-evidence/v1\0" . str_repeat( 'e', 64 ) . "\0invalid_utf8" ), 'reason_code' => 'invalid_utf8' ) ), 'actor' => 7 ) );
source_scan_store_same( 'not_ready', $not_ready_discovery['reason_code'], 'schema-not-ready discovery is rejected' );
source_scan_store_same( 1, $db->write_count, 'schema-not-ready discovery writes nothing' );
$writes_after_create = $db->write_count;
$retry = $store->create_session( $create_request() );
source_scan_store_same( 'ok', $retry['state'], 'exact create retry is accepted' );
source_scan_store_same( $writes_after_create, $db->write_count, 'exact create retry does not write again' );
$conflict = $store->create_session( $create_request( $scan_ref, str_repeat( 'c', 64 ) ) );
source_scan_store_same( 'conflict', $conflict['reason_code'], 'conflicting create reuse is rejected' );

$cursor_fingerprint = $created['session']['cursor_fingerprint'];
$loaded = $store->load_cursor( array( 'schema_version' => 1, 'scan_ref' => $scan_ref, 'revision' => 1, 'cursor_fingerprint' => $cursor_fingerprint ) );
source_scan_store_same( 'ok', $loaded['state'], 'private cursor load is accepted' );
source_scan_store_same( source_scan_store_canonical( $initial_cursor ), source_scan_store_canonical( $loaded['cursor'] ), 'loaded cursor is exact' );
$bad_request = $create_request( 'scan_v1_bad_cursor' );
$bad_request['initial_cursor'] = $bad_cursor;
$malformed_cursor = $store->create_session( $bad_request );
source_scan_store_same( 'invalid_request', $malformed_cursor['reason_code'], 'malformed cursor is rejected' );
$writes_before_path_ref = $db->write_count;
$path_ref = $store->create_session( $create_request( 'Library/private/research.pdf' ) );
source_scan_store_same( 'invalid_request', $path_ref['reason_code'], 'path-shaped scan reference is rejected' );
source_scan_store_same( $writes_before_path_ref, $db->write_count, 'path-shaped scan reference writes nothing' );
$empty_media = $observation();
$empty_media['media_type'] = '';
$empty_media_ref = 'scan_v1_empty_media';
$empty_media_created = $store->create_session( $create_request( $empty_media_ref ) );
$writes_before_empty_media = $db->write_count;
$empty_media_result = $store->apply_page( array( 'schema_version' => 1, 'scan_ref' => $empty_media_ref, 'expected_revision' => 1, 'expected_cursor_fingerprint' => $empty_media_created['session']['cursor_fingerprint'], 'expected_counts' => array( 'examined_count' => 0, 'observed_count' => 0, 'finding_count' => 0 ), 'next_cursor' => $done_cursor, 'observations' => array( $empty_media ), 'actor' => 7 ) );
source_scan_store_same( 'invalid_request', $empty_media_result['reason_code'], 'empty media type is rejected before persistence' );
source_scan_store_same( $writes_before_empty_media, $db->write_count, 'empty media type writes nothing' );
$bad_load = $store->load_cursor( array( 'schema_version' => 1, 'scan_ref' => $scan_ref, 'revision' => 1, 'cursor_fingerprint' => str_repeat( '0', 64 ) ) );
source_scan_store_same( 'conflict', $bad_load['reason_code'], 'cursor fingerprint conflict is fail-closed' );

$page = static function ( string $ref, int $expected_revision, string $expected_cursor, array $counts, array $next_cursor, array $observations, int $actor = 7 ): array { return array( 'schema_version' => 1, 'scan_ref' => $ref, 'expected_revision' => $expected_revision, 'expected_cursor_fingerprint' => $expected_cursor, 'expected_counts' => $counts, 'next_cursor' => $next_cursor, 'observations' => $observations, 'actor' => $actor ); };
$counts_zero = array( 'examined_count' => 0, 'observed_count' => 0, 'finding_count' => 0 );
$observation_one = $observation();

$finding = static function ( ?string $entry_fingerprint = null, string $reason = 'invalid_utf8' ): array {
	$entry_fingerprint = null === $entry_fingerprint ? str_repeat( 'e', 64 ) : $entry_fingerprint;
	return array( 'entry_fingerprint' => $entry_fingerprint, 'evidence_fingerprint' => hash( 'sha256', "free-library/source-scan-finding-evidence/v1\0{$entry_fingerprint}\0{$reason}" ), 'reason_code' => $reason );
};
$discovery_page = static function ( string $ref, int $expected_revision, string $expected_cursor, array $counts, array $next_cursor, array $observations, array $findings, int $actor = 7 ): array { return array( 'schema_version' => 1, 'scan_ref' => $ref, 'expected_revision' => $expected_revision, 'expected_cursor_fingerprint' => $expected_cursor, 'expected_counts' => $counts, 'next_cursor' => $next_cursor, 'observations' => $observations, 'findings' => $findings, 'actor' => $actor ); };
$spool_authority = static function ( string $spool_ref, string $directory_fingerprint, string $directory_identity_fingerprint, int $revision = 7, string $manifest = '' ): array { return array( 'spool_ref' => $spool_ref, 'revision' => $revision, 'manifest_fingerprint' => '' === $manifest ? str_repeat( 'f', 64 ) : $manifest, 'expected_entry_count' => 2, 'expected_byte_count' => 20, 'directory_fingerprint' => $directory_fingerprint, 'directory_identity_fingerprint' => $directory_identity_fingerprint, 'producer_kind' => 'linux_sqlite_find', 'producer_contract_version' => 1 ); };
$ready_spool_page = static function ( string $ref, int $expected_revision, string $expected_cursor, array $counts, array $next_cursor, array $observations, array $findings, array $authority, int $actor = 7 ): array { return array( 'schema_version' => 1, 'scan_ref' => $ref, 'expected_revision' => $expected_revision, 'expected_cursor_fingerprint' => $expected_cursor, 'expected_counts' => $counts, 'next_cursor' => $next_cursor, 'observations' => $observations, 'findings' => $findings, 'actor' => $actor, 'spool_authority' => $authority ); };
$mixed_db = new Source_Scan_Store_Fake_WPDB();
$mixed_db->seed_source( $source_uuid );
$mixed_store = $make_store( $mixed_db );
$finding_one = $finding();
$invalid_finding = $finding_one;
$invalid_finding['evidence_fingerprint'] = str_repeat( '0', 64 );
$mixed_invalid_ref = 'scan_v1_invalid_finding';
$mixed_invalid_created = $mixed_store->create_session( $create_request( $mixed_invalid_ref ) );
$mixed_invalid_writes = $mixed_db->write_count;
$mixed_invalid_result = $mixed_store->apply_discovery_page( $discovery_page( $mixed_invalid_ref, 1, $mixed_invalid_created['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array(), array( $invalid_finding ) ) );
source_scan_store_same( 'invalid_request', $mixed_invalid_result['reason_code'], 'finding evidence is validated before persistence' );
source_scan_store_same( $mixed_invalid_writes, $mixed_db->write_count, 'invalid finding writes nothing' );
$unknown_finding = $finding( str_repeat( 'f', 64 ), 'unknown_reason' );
$unknown_result = $mixed_store->apply_discovery_page( $discovery_page( $mixed_invalid_ref, 1, $mixed_invalid_created['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array(), array( $unknown_finding ) ) );
source_scan_store_same( 'invalid_request', $unknown_result['reason_code'], 'unknown finding reason is rejected' );
$too_many_findings = $mixed_store->apply_discovery_page( $discovery_page( $mixed_invalid_ref, 1, $mixed_invalid_created['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array(), array_fill( 0, 101, $finding_one ) ) );
source_scan_store_same( 'invalid_request', $too_many_findings['reason_code'], 'combined discovery page bound is enforced' );

$mixed_ref = 'scan_v1_mixed_page';
$mixed_created = $mixed_store->create_session( $create_request( $mixed_ref ) );
$mixed_apply = $mixed_store->apply_discovery_page( $discovery_page( $mixed_ref, 1, $mixed_created['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/mixed.pdf' ) ), array( $finding_one ) ) );
source_scan_store_same( 'ok', $mixed_apply['state'], 'mixed observation/finding page is accepted atomically' );
source_scan_store_same( 2, $mixed_apply['session']['counts']['examined_count'], 'mixed page examined count is combined' );
source_scan_store_same( 1, $mixed_apply['session']['counts']['observed_count'], 'mixed page observed count is exact' );
source_scan_store_same( 1, $mixed_apply['session']['counts']['finding_count'], 'mixed page finding count is exact' );
source_scan_store_same( 2, count( $mixed_db->entries ), 'mixed page persists both immutable memberships' );
$mixed_writes = $mixed_db->write_count;
$mixed_replay = $mixed_store->apply_discovery_page( $discovery_page( $mixed_ref, 1, $mixed_created['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/mixed.pdf' ) ), array( $finding_one ) ) );
source_scan_store_same( 'ok', $mixed_replay['state'], 'exact mixed page replay is accepted' );
source_scan_store_same( $mixed_writes, $mixed_db->write_count, 'exact mixed page replay does not double-write' );
$mixed_complete = $mixed_store->complete_session( array( 'schema_version' => 1, 'scan_ref' => $mixed_ref, 'expected_revision' => 2, 'expected_cursor_fingerprint' => $mixed_apply['session']['cursor_fingerprint'], 'actor' => 7 ) );
source_scan_store_same( 'ok', $mixed_complete['state'], 'mixed session completion is explicit' );
$mixed_current_review = $mixed_store->review_status( array( 'schema_version' => 1, 'scan_ref' => $mixed_ref ) );
source_scan_store_same( 'current', $mixed_current_review['review_status'], 'finding and observation review as current' );
$mixed_finding_id = null;
foreach ( $mixed_db->entries as $id => $entry ) { if ( 'finding' === $entry['entry_state'] && $entry['entry_fingerprint'] === $finding_one['entry_fingerprint'] ) { $mixed_finding_id = $id; break; } }
source_scan_store_assert( null !== $mixed_finding_id, 'mixed finding row is addressable for review mutation' );
$mixed_finding_before = $mixed_db->entries[ $mixed_finding_id ];
$mixed_db->entries[ $mixed_finding_id ]['reason_code'] = 'vanished';
$mixed_invalid_review = $mixed_store->review_status( array( 'schema_version' => 1, 'scan_ref' => $mixed_ref ) );
source_scan_store_same( 'invalid', $mixed_invalid_review['review_status'], 'malformed finding evidence is invalid review state' );
$mixed_db->entries[ $mixed_finding_id ] = $mixed_finding_before;
$mixed_db->sources[1]['configuration_generation'] = 2;
$mixed_stale_review = $mixed_store->review_status( array( 'schema_version' => 1, 'scan_ref' => $mixed_ref ) );
source_scan_store_same( 'stale', $mixed_stale_review['review_status'], 'mixed review becomes stale on source generation drift' );
$mixed_db->sources[1]['configuration_generation'] = 1;

$v2_db = new Source_Scan_Store_Fake_WPDB();
$v2_db->seed_source( $source_uuid );
$v2_store = $make_store( $v2_db );
$v2_ref = 'scan_v1_cursor_contract_v2';
$v2_request = $create_request( $v2_ref );
$v2_request['traversal_contract_version'] = 2;
$v2_request['initial_cursor'] = $v2_initial_cursor;
$v2_created = $v2_store->create_session( $v2_request );
source_scan_store_same( 'ok', $v2_created['state'], 'traversal contract v2 create is accepted' );
source_scan_store_same( 2, $v2_created['session']['traversal_contract_version'], 'v2 session binds its traversal contract' );
$v2_writes = $v2_db->write_count;
$v2_retry = $v2_store->create_session( $v2_request );
source_scan_store_same( 'ok', $v2_retry['state'], 'v2 exact create retry is accepted' );
source_scan_store_same( $v2_writes, $v2_db->write_count, 'v2 exact create retry writes nothing' );
$v2_after_name = rtrim( strtr( base64_encode( str_repeat( 'x', 300 ) ), '+/', '-_' ), '=' );
$v2_next_cursor = array( 'schema_version' => 2, 'ordering' => 'bytewise-v1', 'frames' => array( array( 'directory' => null, 'after_name_b64url' => $v2_after_name ) ) );
$v2_page = $v2_store->apply_page( $page( $v2_ref, 1, $v2_created['session']['cursor_fingerprint'], $counts_zero, $v2_next_cursor, array( $observation( 'books/v2.pdf' ) ) ) );
source_scan_store_same( 'ok', $v2_page['state'], 'v2 cursor accepts the expanded canonical after-name bound' );
source_scan_store_same( 2, $v2_page['session']['traversal_contract_version'], 'v2 page preserves the session traversal contract' );
$v2_done = $v2_store->apply_page( $page( $v2_ref, 2, $v2_page['session']['cursor_fingerprint'], array( 'examined_count' => 1, 'observed_count' => 1, 'finding_count' => 0 ), $v2_done_cursor, array( $observation( 'books/v2-second.pdf' ) ) ) );
source_scan_store_same( 'ok', $v2_done['state'], 'v2 page accepts a schema-matched completion cursor' );
$v2_completed = $v2_store->complete_session( array( 'schema_version' => 1, 'scan_ref' => $v2_ref, 'expected_revision' => 3, 'expected_cursor_fingerprint' => $v2_done['session']['cursor_fingerprint'], 'actor' => 7 ) );
source_scan_store_same( 'ok', $v2_completed['state'], 'v2 session completes with its exact cursor schema' );
$v2_bad = $create_request( 'scan_v1_schema_mismatch_v2' );
$v2_bad['traversal_contract_version'] = 2;
$v2_bad_before = $v2_db->write_count;
$v2_bad_result = $v2_store->create_session( $v2_bad );
source_scan_store_same( 'invalid_request', $v2_bad_result['reason_code'], 'v2 create rejects a schema-v1 initial cursor' );
source_scan_store_same( $v2_bad_before, $v2_db->write_count, 'v2 schema mismatch writes nothing' );
$v1_cross_ref = 'scan_v1_cross_version_cursor';
$v1_cross = $store->create_session( $create_request( $v1_cross_ref ) );
$v1_cross_writes = $db->write_count;
$v1_cross_result = $store->apply_page( $page( $v1_cross_ref, 1, $v1_cross['session']['cursor_fingerprint'], $counts_zero, $v2_next_cursor, array( $observation( 'books/v1-cross-version.pdf' ) ) ) );
source_scan_store_same( 'conflict', $v1_cross_result['reason_code'], 'v1 session rejects a v2 next cursor' );
source_scan_store_same( $v1_cross_writes, $db->write_count, 'cross-version next cursor writes nothing' );
$v1_long_cursor = array( 'schema_version' => 1, 'ordering' => 'bytewise-v1', 'frames' => array( array( 'directory' => null, 'after_name_b64url' => $v2_after_name ) ) );
$v1_long_result = $store->apply_page( $page( $v1_cross_ref, 1, $v1_cross['session']['cursor_fingerprint'], $counts_zero, $v1_long_cursor, array( $observation( 'books/v1-long-name.pdf' ) ) ) );
source_scan_store_same( 'invalid_request', $v1_long_result['reason_code'], 'v1 cursor retains its 255-byte after-name bound' );

$v3_db = new Source_Scan_Store_Fake_WPDB();
$v3_db->seed_source( $source_uuid );
$v3_store = $make_store( $v3_db );
$v3_ref = 'scan_v1_cursor_contract_v3';
$v3_request = $create_request( $v3_ref );
$v3_request['traversal_contract_version'] = 3;
$v3_request['initial_cursor'] = $v3_initial_cursor;
$v3_created = $v3_store->create_session( $v3_request );
source_scan_store_same( 'ok', $v3_created['state'], 'cursor-v3 accepts one exact unbound directory cursor' );
source_scan_store_same( 3, $v3_created['session']['traversal_contract_version'], 'cursor-v3 session binds its traversal contract' );
$v3_loaded = $v3_store->load_cursor( array( 'schema_version' => 1, 'scan_ref' => $v3_ref, 'revision' => 1, 'cursor_fingerprint' => $v3_created['session']['cursor_fingerprint'] ) );
source_scan_store_same( source_scan_store_canonical( $v3_initial_cursor ), source_scan_store_canonical( $v3_loaded['cursor'] ), 'cursor-v3 unbound state round-trips byte-exactly' );
$v3_bound_initial_request = $v3_request;
$v3_bound_initial_request['scan_ref'] = 'scan_v1_cursor_v3_bound_initial';
$v3_bound_initial_request['initial_cursor'] = $v3_bound_cursor( 0 );
source_scan_store_same( 'invalid_request', $v3_store->create_session( $v3_bound_initial_request )['reason_code'], 'cursor-v3 session creation rejects a pre-generated spool binding' );
$v3_partial_initial_request = $v3_request;
$v3_partial_initial_request['scan_ref'] = 'scan_v1_cursor_v3_partial';
$v3_partial_initial_request['initial_cursor']['spool_ref'] = 'spool_v1_33333333-3333-4333-8333-333333333333';
source_scan_store_same( 'invalid_request', $v3_store->create_session( $v3_partial_initial_request )['reason_code'], 'cursor-v3 rejects a partially bound spool tuple' );

$v3_impossible_totals = $v3_bound_cursor( 1, 1 );
$v3_impossible_totals['expected_byte_count'] = 0;
$v3_impossible_writes = $v3_db->write_count;
$v3_impossible = $v3_store->apply_discovery_page( $discovery_page( $v3_ref, 1, $v3_created['session']['cursor_fingerprint'], $counts_zero, $v3_impossible_totals, array( $observation( 'books/v3-impossible.pdf' ) ), array() ) );
source_scan_store_same( 'invalid_request', $v3_impossible['reason_code'], 'cursor-v3 rejects impossible nonempty spool byte totals' );
source_scan_store_same( $v3_impossible_writes, $v3_db->write_count, 'cursor-v3 impossible totals write nothing' );
$v3_first_cursor = $v3_bound_cursor( 1 );
$v3_first = $v3_store->apply_discovery_page( $discovery_page( $v3_ref, 1, $v3_created['session']['cursor_fingerprint'], $counts_zero, $v3_first_cursor, array( $observation( 'books/v3-first.pdf' ) ), array() ) );
source_scan_store_same( 'ok', $v3_first['state'], 'cursor-v3 first mixed page atomically binds the ready spool tuple' );
$v3_loaded_bound = $v3_store->load_cursor( array( 'schema_version' => 1, 'scan_ref' => $v3_ref, 'revision' => 2, 'cursor_fingerprint' => $v3_first['session']['cursor_fingerprint'] ) );
source_scan_store_same( source_scan_store_canonical( $v3_first_cursor ), source_scan_store_canonical( $v3_loaded_bound['cursor'] ), 'cursor-v3 bound tuple is the exact persisted page cursor' );
$v3_drift_cursor = $v3_bound_cursor( 2, 2, str_repeat( 'e', 64 ) );
$v3_writes_before_drift = $v3_db->write_count;
$v3_drift = $v3_store->apply_discovery_page( $discovery_page( $v3_ref, 2, $v3_first['session']['cursor_fingerprint'], array( 'examined_count' => 1, 'observed_count' => 1, 'finding_count' => 0 ), $v3_drift_cursor, array( $observation( 'books/v3-drift.pdf' ) ), array() ) );
source_scan_store_same( 'conflict', $v3_drift['reason_code'], 'cursor-v3 rejects manifest drift after its first binding' );
source_scan_store_same( $v3_writes_before_drift, $v3_db->write_count, 'cursor-v3 immutable-tuple drift writes nothing' );
$v3_final_cursor = $v3_bound_cursor( 2 );
$v3_final = $v3_store->apply_discovery_page( $discovery_page( $v3_ref, 2, $v3_first['session']['cursor_fingerprint'], array( 'examined_count' => 1, 'observed_count' => 1, 'finding_count' => 0 ), $v3_final_cursor, array( $observation( 'books/v3-second.pdf' ) ), array() ) );
source_scan_store_same( 'ok', $v3_final['state'], 'cursor-v3 advances by exactly the mixed-page entry count' );
$v3_completed = $v3_store->complete_session( array( 'schema_version' => 1, 'scan_ref' => $v3_ref, 'expected_revision' => 3, 'expected_cursor_fingerprint' => $v3_final['session']['cursor_fingerprint'], 'actor' => 7 ) );
source_scan_store_same( 'ok', $v3_completed['state'], 'cursor-v3 complete flag authorizes the separate session completion command' );

$v3_zero_ref = 'scan_v1_cursor_v3_zero';
$v3_zero_request = $v3_request;
$v3_zero_request['scan_ref'] = $v3_zero_ref;
$v3_zero_created = $v3_store->create_session( $v3_zero_request );
$v3_zero_cursor = $v3_bound_cursor( 0, 0 );
$v3_zero_page = $discovery_page( $v3_zero_ref, 1, $v3_zero_created['session']['cursor_fingerprint'], $counts_zero, $v3_zero_cursor, array(), array() );
$v3_zero = $v3_store->apply_discovery_page( $v3_zero_page );
source_scan_store_same( 'ok', $v3_zero['state'], 'an empty ready spool binds and completes through one zero-delta cursor transaction' );
$v3_zero_writes = $v3_db->write_count;
$v3_zero_replay = $v3_store->apply_discovery_page( $v3_zero_page );
source_scan_store_same( 'ok', $v3_zero_replay['state'], 'the exact zero-entry binding page retains store replay proof' );
source_scan_store_same( $v3_zero_writes, $v3_db->write_count, 'zero-entry binding replay does not write twice' );
$v3_zero_completed = $v3_store->complete_session( array( 'schema_version' => 1, 'scan_ref' => $v3_zero_ref, 'expected_revision' => 2, 'expected_cursor_fingerprint' => $v3_zero['session']['cursor_fingerprint'], 'actor' => 7 ) );
source_scan_store_same( 'ok', $v3_zero_completed['state'], 'the zero-entry binding session completes and releases its source' );
$v3_unbound_next_ref = 'scan_v1_cursor_v3_unbound_next';
$v3_unbound_next_request = $v3_request;
$v3_unbound_next_request['scan_ref'] = $v3_unbound_next_ref;
$v3_unbound_next_created = $v3_store->create_session( $v3_unbound_next_request );
$v3_unbound_next = $v3_store->apply_discovery_page( $discovery_page( $v3_unbound_next_ref, 1, $v3_unbound_next_created['session']['cursor_fingerprint'], $counts_zero, $v3_initial_cursor, array( $observation( 'books/v3-unbound.pdf' ) ), array() ) );
source_scan_store_same( 'conflict', $v3_unbound_next['reason_code'], 'cursor-v3 cannot persist observations without first binding a ready spool' );

$v3_authority_ref = 'scan_v1_cursor_v3_ready_authority';
$v3_authority_request = $v3_request;
$v3_authority_request['scan_ref'] = $v3_authority_ref;
$v3_authority_created = $v3_store->create_session( $v3_authority_request );
$v3_authority_spool_ref = 'spool_v1_33333333-3333-4333-8333-333333333333';
$v3_authority_manifest = str_repeat( 'f', 64 );
$v3_authority_directory = hash( 'sha256', 'authority-directory' );
$v3_authority_identity = hash( 'sha256', 'authority-identity' );
$v3_authority_scan_id = null;
foreach ( $v3_db->sessions as $session_id => $session_row ) {
	if ( $session_row['scan_ref'] === $v3_authority_ref ) {
		$v3_authority_scan_id = (int) $session_id;
		break;
	}
}
source_scan_store_assert( null !== $v3_authority_scan_id, 'ready-spool authority session is persisted' );
$v3_db->spools[1] = array( 'id' => 1, 'spool_uuid' => substr( $v3_authority_spool_ref, 9 ), 'scan_id' => $v3_authority_scan_id, 'directory_fingerprint' => $v3_authority_directory, 'directory_identity_fingerprint' => $v3_authority_identity, 'producer_kind' => 'linux_sqlite_find', 'producer_contract_version' => 1, 'producer_state_fingerprint' => str_repeat( 'a', 64 ), 'manifest_fingerprint' => $v3_authority_manifest, 'lifecycle_state' => 'ready', 'revision' => 7, 'entry_quota' => 10, 'byte_quota' => 100, 'expected_entry_count' => 2, 'expected_byte_count' => 20, 'persisted_entry_count' => 2, 'persisted_byte_count' => 20, 'created_by' => 7, 'updated_by' => 7, 'created_at' => $timestamp, 'updated_at' => $timestamp, 'ready_at' => $timestamp, 'terminal_at' => null );
$v3_authority_cursor = $v3_bound_cursor( 1, 2, $v3_authority_manifest, $v3_authority_spool_ref );
$v3_authority = $spool_authority( $v3_authority_spool_ref, $v3_authority_directory, $v3_authority_identity, 7, $v3_authority_manifest );
$v3_authority_page = $ready_spool_page( $v3_authority_ref, 1, $v3_authority_created['session']['cursor_fingerprint'], $counts_zero, $v3_authority_cursor, array( $observation( 'books/authority.pdf' ) ), array(), $v3_authority );
$v3_authority_applied = $v3_store->apply_ready_spool_discovery_page( $v3_authority_page );
source_scan_store_same( 'ok', $v3_authority_applied['state'], 'ready-spool authority page is atomic and accepted' );
source_scan_store_same( 1, $v3_authority_applied['session']['counts']['observed_count'], 'ready-spool authority page persists its observation' );
$v3_authority_writes = $v3_db->write_count;
$v3_db->spools[1]['lifecycle_state'] = 'purged';
$v3_authority_replay = $v3_store->apply_ready_spool_discovery_page( $v3_authority_page );
source_scan_store_same( 'ok', $v3_authority_replay['state'], 'committed ready-spool page replays after spool purge' );
source_scan_store_same( $v3_authority_writes, $v3_db->write_count, 'ready-spool replay after purge does not write' );
$v3_db->spools[1]['lifecycle_state'] = 'ready';
$v3_authority_next_cursor = $v3_bound_cursor( 2, 2, $v3_authority_manifest, $v3_authority_spool_ref );
$v3_authority_next = $ready_spool_page( $v3_authority_ref, 2, $v3_authority_applied['session']['cursor_fingerprint'], array( 'examined_count' => 1, 'observed_count' => 1, 'finding_count' => 0 ), $v3_authority_next_cursor, array( $observation( 'books/authority-second.pdf' ) ), array(), $v3_authority );
$v3_authority_drift_fields = array( 'revision', 'manifest_fingerprint', 'expected_entry_count', 'directory_fingerprint', 'directory_identity_fingerprint', 'producer_kind', 'producer_contract_version', 'scan_id' );
$v3_authority_before_drift = $v3_db->write_count;
foreach ( $v3_authority_drift_fields as $field ) {
	$before = $v3_db->spools[1][ $field ];
	$v3_db->spools[1][ $field ] = 'producer_kind' === $field ? 'other' : ( 'scan_id' === $field ? 99 : ( 'producer_contract_version' === $field ? 2 : ( is_int( $before ) ? $before + 1 : str_repeat( 'e', 64 ) ) ) );
	$v3_authority_drift_result = $v3_store->apply_ready_spool_discovery_page( $v3_authority_next );
	source_scan_store_assert( in_array( $v3_authority_drift_result['reason_code'], array( 'conflict', 'transient_failure' ), true ), 'ready-spool authority drift is rejected (' . $field . ')' );
	source_scan_store_same( $v3_authority_before_drift, $v3_db->write_count, 'ready-spool authority drift writes nothing (' . $field . ')' );
	$v3_db->spools[1][ $field ] = $before;
}

$rollback_mixed_ref = 'scan_v1_mixed_rollback';
$rollback_mixed_created = $mixed_store->create_session( $create_request( $rollback_mixed_ref ) );
$rollback_mixed_before = array( count( $mixed_db->objects ), count( $mixed_db->entries ) );
$mixed_db->fail_next_write = 'finding_insert';
$rollback_mixed_result = $mixed_store->apply_discovery_page( $discovery_page( $rollback_mixed_ref, 1, $rollback_mixed_created['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/rollback-mixed.pdf' ) ), array( $finding( str_repeat( 'd', 64 ) ) ) ) );
source_scan_store_same( 'transient_failure', $rollback_mixed_result['reason_code'], 'finding insert failure is reported as transient' );
source_scan_store_same( $rollback_mixed_before[0], count( $mixed_db->objects ), 'finding insert failure rolls back observed objects' );
source_scan_store_same( $rollback_mixed_before[1], count( $mixed_db->entries ), 'finding insert failure rolls back memberships' );
$rollback_mixed_inspect = $mixed_store->inspect_session( array( 'schema_version' => 1, 'scan_ref' => $rollback_mixed_ref ) );
source_scan_store_same( 1, $rollback_mixed_inspect['session']['revision'], 'finding insert failure rolls back session CAS' );

$collision_finding_ref = 'scan_v1_finding_collision';
$collision_finding_created = $mixed_store->create_session( $create_request( $collision_finding_ref ) );
$collision_finding = $finding( str_repeat( 'a', 64 ) );
$collision_finding_page = $mixed_store->apply_discovery_page( $discovery_page( $collision_finding_ref, 1, $collision_finding_created['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array(), array( $collision_finding ) ) );
source_scan_store_same( 'ok', $collision_finding_page['state'], 'first finding page is accepted' );
$collision_finding_repeat = $mixed_store->apply_discovery_page( $discovery_page( $collision_finding_ref, 2, $collision_finding_page['session']['cursor_fingerprint'], array( 'examined_count' => 1, 'observed_count' => 0, 'finding_count' => 1 ), $done_cursor, array(), array( $collision_finding ) ) );
source_scan_store_same( 'conflict', $collision_finding_repeat['reason_code'], 'cross-page finding identity collision is rejected' );

$older_db = new Source_Scan_Store_Fake_WPDB();
$older_db->seed_source( $source_uuid );
$older_store = $make_store( $older_db );
$older_ref = 'scan_v1_older_replay';
$older_created = $older_store->create_session( $create_request( $older_ref ) );
$older_page = $page( $older_ref, 1, $older_created['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/older-replay.pdf' ) ) );
$older_applied = $older_store->apply_page( $older_page );
source_scan_store_same( 'ok', $older_applied['state'], 'baseline page for older replay proof is accepted' );
$older_db->entries[999] = array( 'id' => 999, 'scan_id' => 1, 'entry_fingerprint' => str_repeat( '9', 64 ), 'source_object_id' => null, 'source_object_observation_revision' => null, 'entry_state' => 'finding', 'evidence_fingerprint' => $finding( str_repeat( '9', 64 ) )['evidence_fingerprint'], 'reason_code' => 'vanished', 'created_at' => $timestamp );
$older_replay = $older_store->apply_page( $older_page );
source_scan_store_same( 'conflict', $older_replay['reason_code'], 'replay rejects a newer substitute for the submitted membership set' );

$apply = $store->apply_page( $page( $scan_ref, 1, $cursor_fingerprint, $counts_zero, $done_cursor, array( $observation_one ) ) );
source_scan_store_same( 'ok', $apply['state'], 'observation page is accepted' );
source_scan_store_same( 2, $apply['session']['revision'], 'revision advances after page' );
source_scan_store_same( 1, $apply['session']['counts']['examined_count'], 'examined count advances once' );
source_scan_store_same( 1, $apply['session']['counts']['observed_count'], 'observed count advances once' );
source_scan_store_same( 1, count( $db->objects ), 'one observation object is persisted' );
source_scan_store_same( 1, count( $db->entries ), 'one scan membership is persisted' );
$writes_after_page = $db->write_count;
$replay = $store->apply_page( $page( $scan_ref, 1, $cursor_fingerprint, $counts_zero, $done_cursor, array( $observation_one ) ) );
source_scan_store_same( 'ok', $replay['state'], 'exact page replay is accepted' );
source_scan_store_same( $writes_after_page, $db->write_count, 'exact page replay does not double-write' );
source_scan_store_same( 1, count( $db->entries ), 'exact page replay does not double-count membership' );
$entry_id = array_key_first( $db->entries );
$entry_before_corrupt_replay = $db->entries[ $entry_id ];
$db->entries[ $entry_id ]['entry_fingerprint'] = str_repeat( 'f', 64 );
$corrupt_replay = $store->apply_page( $page( $scan_ref, 1, $cursor_fingerprint, $counts_zero, $done_cursor, array( $observation_one ) ) );
source_scan_store_same( 'conflict', $corrupt_replay['reason_code'], 'malformed observed entry fingerprint is rejected by replay proof' );
source_scan_store_same( $writes_after_page, $db->write_count, 'malformed replay writes nothing' );
$db->entries[ $entry_id ] = $entry_before_corrupt_replay;
$collision = $store->apply_page( $page( $scan_ref, 1, $cursor_fingerprint, $counts_zero, $done_cursor, array( $observation_one ), 8 ) );
source_scan_store_same( 'conflict', $collision['reason_code'], 'duplicate page/object collision is rejected' );
source_scan_store_same( 1, count( $db->entries ), 'duplicate page/object collision does not write' );

$completed = $store->complete_session( array( 'schema_version' => 1, 'scan_ref' => $scan_ref, 'expected_revision' => 2, 'expected_cursor_fingerprint' => $apply['session']['cursor_fingerprint'], 'actor' => 7 ) );
source_scan_store_same( 'ok', $completed['state'], 'completed cursor can be explicitly completed' );
source_scan_store_same( 'completed', $completed['session']['lifecycle_state'], 'completion is terminal' );
$review = $store->review_status( array( 'schema_version' => 1, 'scan_ref' => $scan_ref ) );
source_scan_store_same( 'current', $review['review_status'], 'completed current session reviews as current' );

$review_state_before  = array( $db->sources, $db->sessions, $db->objects, $db->entries, $db->spools );
$review_writes_before = $db->write_count;
$review_starts_before = $db->transaction_start_count;
foreach ( array( null, false, 0, 'malformed', new stdClass(), array() ) as $review_member ) {
	$db->review_rows = array( $review_member );
	try {
		$malformed_review = $store->review_status(
			array(
				'schema_version' => 1,
				'scan_ref'       => $scan_ref,
			)
		);
		source_scan_store_same( 'invalid', $malformed_review['review_status'], 'malformed membership rows return the existing finite invalid review' );
		source_scan_store_same( $review_state_before, array( $db->sources, $db->sessions, $db->objects, $db->entries, $db->spools ), 'malformed membership review preserves persisted source, session and observation state' );
		source_scan_store_same( $review_writes_before, $db->write_count, 'malformed membership review writes nothing' );
		source_scan_store_same( $review_starts_before, $db->transaction_start_count, 'malformed membership review starts no transaction' );
		source_scan_store_same( false, $db->in_transaction, 'malformed membership review retains the idle caller session' );
	} finally {
		$db->review_rows = null;
	}
}
$review_after_faults = $store->review_status(
	array(
		'schema_version' => 1,
		'scan_ref'       => $scan_ref,
	)
);
source_scan_store_same( 'current', $review_after_faults['review_status'], 'normal joined membership review remains current after fault controls are removed' );
$mixed_entry_id = array_key_first( $db->entries );
$mixed_entry = $db->entries[ $mixed_entry_id ];
$db->entries[ $mixed_entry_id ]['entry_state'] = 'finding';
$db->entries[ $mixed_entry_id ]['entry_fingerprint'] = str_repeat( 'c', 64 );
$db->entries[ $mixed_entry_id ]['source_object_id'] = null;
$db->entries[ $mixed_entry_id ]['source_object_observation_revision'] = null;
$db->entries[ $mixed_entry_id ]['reason_code'] = 'invalid_utf8';
$mixed_review = $store->review_status( array( 'schema_version' => 1, 'scan_ref' => $scan_ref ) );
source_scan_store_same( 'invalid', $mixed_review['review_status'], 'finding-shaped mixed membership rows are rejected by review' );
$db->entries[ $mixed_entry_id ] = $mixed_entry;
$db->sources[1]['configuration_generation'] = 2;
$stale_review = $store->review_status( array( 'schema_version' => 1, 'scan_ref' => $scan_ref ) );
source_scan_store_same( 'stale', $stale_review['review_status'], 'source generation drift makes review stale' );
$db->sources[1]['configuration_generation'] = 1;

$second_ref = 'scan_v1_unchanged';
$second = $store->create_session( $create_request( $second_ref ) );
$second_page = $store->apply_page( $page( $second_ref, 1, $second['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation_one ) ) );
source_scan_store_same( 'ok', $second_page['state'], 'unchanged observation page is accepted' );
source_scan_store_same( 1, $db->objects[1]['observation_revision'], 'unchanged evidence retains observation revision' );
$second_completed = $store->complete_session( array( 'schema_version' => 1, 'scan_ref' => $second_ref, 'expected_revision' => 2, 'expected_cursor_fingerprint' => $second_page['session']['cursor_fingerprint'], 'actor' => 7 ) );
source_scan_store_same( 'ok', $second_completed['state'], 'unchanged scan completes and releases its source' );
$third_ref = 'scan_v1_changed_one';
$third = $store->create_session( $create_request( $third_ref ) );
$changed_observation = $observation( 'books/alpha.pdf', str_repeat( 'd', 64 ) );
$third_page = $store->apply_page( $page( $third_ref, 1, $third['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $changed_observation ) ) );
source_scan_store_same( 'ok', $third_page['state'], 'changed observation page is accepted' );
source_scan_store_same( 2, $db->objects[1]['observation_revision'], 'changed evidence advances observation revision once' );
$third_completed = $store->complete_session( array( 'schema_version' => 1, 'scan_ref' => $third_ref, 'expected_revision' => 2, 'expected_cursor_fingerprint' => $third_page['session']['cursor_fingerprint'], 'actor' => 7 ) );
source_scan_store_same( 'ok', $third_completed['state'], 'changed scan completes and releases its source' );
$older_observation_review = $store->review_status( array( 'schema_version' => 1, 'scan_ref' => $scan_ref ) );
source_scan_store_same( 'stale', $older_observation_review['review_status'], 'a later valid object revision makes an older completed observation stale rather than structurally invalid' );

$rollback_cases = array( 'object_insert', 'membership_insert', 'session_page_cas' );
foreach ( $rollback_cases as $failure_kind ) {
	$ref = 'scan_v1_rollback_' . $failure_kind;
	$created_case = $store->create_session( $create_request( $ref ) );
	$db->fail_next_write = $failure_kind;
	$before = array( count( $db->objects ), count( $db->entries ), $created_case['session']['revision'] );
	$failed_page = $store->apply_page( $page( $ref, 1, $created_case['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/' . $failure_kind . '.pdf' ) ) ) );
	source_scan_store_same( 'session_page_cas' === $failure_kind ? 'conflict' : 'transient_failure', $failed_page['reason_code'], $failure_kind . ' failure is reported' );
	source_scan_store_same( $before[0], count( $db->objects ), $failure_kind . ' failure rolls back objects' );
	source_scan_store_same( $before[1], count( $db->entries ), $failure_kind . ' failure rolls back memberships' );
	$inspect = $store->inspect_session( array( 'schema_version' => 1, 'scan_ref' => $ref ) );
	source_scan_store_same( $before[2], $inspect['session']['revision'], $failure_kind . ' failure rolls back session revision' );
}

$ambiguous_ref = 'scan_v1_ambiguous_commit';
$ambiguous = $store->create_session( $create_request( $ambiguous_ref ) );
$db->fail_commit = true;
$ambiguous_page = $store->apply_page( $page( $ambiguous_ref, 1, $ambiguous['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/ambiguous-commit.pdf' ) ) ) );
source_scan_store_same( 'ok', $ambiguous_page['state'], 'ambiguous committed page is accepted only through its exact postcondition' );
source_scan_store_same( 2, $ambiguous_page['session']['revision'], 'ambiguous committed page advances exactly once' );
$ambiguous_completed = $store->complete_session( array( 'schema_version' => 1, 'scan_ref' => $ambiguous_ref, 'expected_revision' => 2, 'expected_cursor_fingerprint' => $ambiguous_page['session']['cursor_fingerprint'], 'actor' => 7 ) );
source_scan_store_same( 'ok', $ambiguous_completed['state'], 'ambiguous page session completes and releases its source' );

$duplicate_ref = 'scan_v1_duplicate';
$duplicate = $store->create_session( $create_request( $duplicate_ref ) );
$starts_before_duplicate = $db->transaction_start_count;
$duplicate_result = $store->apply_page( $page( $duplicate_ref, 1, $duplicate['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/dup.pdf' ), $observation( 'books/dup.pdf' ) ) ) );
source_scan_store_same( 'invalid_request', $duplicate_result['reason_code'], 'duplicate page objects are rejected' );
source_scan_store_same( $starts_before_duplicate, $db->transaction_start_count, 'duplicate page starts no transaction' );

$cross_page_ref = 'scan_v1_cross_page';
$cross_page_created = $store->create_session( $create_request( $cross_page_ref ) );
$cursor_after_first = array( 'schema_version' => 1, 'ordering' => 'bytewise-v1', 'frames' => array( array( 'directory' => null, 'after_name_b64url' => rtrim( strtr( base64_encode( 'alpha.pdf' ), '+/', '-_' ), '=' ) ) ) );
$cross_page_first = $store->apply_page( $page( $cross_page_ref, 1, $cross_page_created['session']['cursor_fingerprint'], $counts_zero, $cursor_after_first, array( $observation( 'books/cross-page.pdf' ) ) ) );
$cross_page_writes = $db->write_count;
$cross_page_repeat = $store->apply_page( $page( $cross_page_ref, 2, $cross_page_first['session']['cursor_fingerprint'], array( 'examined_count' => 1, 'observed_count' => 1, 'finding_count' => 0 ), $done_cursor, array( $observation( 'books/cross-page.pdf' ) ) ) );
source_scan_store_same( 'conflict', $cross_page_repeat['reason_code'], 'cross-page repeated identity is an explicit conflict' );
source_scan_store_same( $cross_page_writes, $db->write_count, 'cross-page repeated identity writes nothing' );

$stale_db = new Source_Scan_Store_Fake_WPDB();
$stale_db->seed_source( $source_uuid );
$stale_store = $make_store( $stale_db );
$stale_ref = 'scan_v1_stale_source';
$stale = $stale_store->create_session( $create_request( $stale_ref ) );
$stale_db->sources[1]['configuration_generation'] = 2;
$entries_before_stale = count( $stale_db->entries );
$stale_page = $stale_store->apply_page( $page( $stale_ref, 1, $stale['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/stale.pdf' ) ) ) );
source_scan_store_same( 'conflict', $stale_page['reason_code'], 'source generation drift blocks page' );
source_scan_store_same( $entries_before_stale, count( $stale_db->entries ), 'stale page creates no membership' );

$db->in_transaction = true;
$guarded = $store->apply_page( $page( 'scan_v1_guarded_one', 1, str_repeat( 'a', 64 ), $counts_zero, $done_cursor, array( $observation( 'books/guarded.pdf' ) ) ) );
source_scan_store_same( 'transient_failure', $guarded['reason_code'], 'active transaction is rejected by idle guard' );
$db->in_transaction = false;

$unconfirmed_commit_db = new Source_Scan_Store_Fake_WPDB();
$unconfirmed_commit_db->seed_source( $source_uuid );
$unconfirmed_commit_store = $make_store( $unconfirmed_commit_db );
$unconfirmed_commit_ref = 'scan_v1_unconfirmed_commit';
$unconfirmed_commit_created = $unconfirmed_commit_store->create_session( $create_request( $unconfirmed_commit_ref ) );
$unconfirmed_commit_db->fail_commit = 'open';
$unconfirmed_commit_db->fail_rollback = 'false';
$unconfirmed_commit_starts = $unconfirmed_commit_db->transaction_start_count;
$unconfirmed_commit_result = $unconfirmed_commit_store->apply_page( $page( $unconfirmed_commit_ref, 1, $unconfirmed_commit_created['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/unconfirmed-commit.pdf' ) ) ) );
source_scan_store_same( 'rollback_unconfirmed', $unconfirmed_commit_result['reason_code'], 'a failed commit with an unconfirmed rollback reports rollback_unconfirmed' );
source_scan_store_same( 'unavailable', $unconfirmed_commit_result['state'], 'an unconfirmed rollback is an unavailable outcome' );
source_scan_store_same( $unconfirmed_commit_starts + 1, $unconfirmed_commit_db->transaction_start_count, 'the unconfirmed commit issued exactly one start' );
source_scan_store_same( 1, $unconfirmed_commit_db->rollback_count, 'the unconfirmed commit issued exactly one rollback' );
$unconfirmed_commit_db->in_transaction = false;
$unconfirmed_commit_writes = $unconfirmed_commit_db->write_count;
$refused_after_commit = $unconfirmed_commit_store->apply_page( $page( $unconfirmed_commit_ref, 1, $unconfirmed_commit_created['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/refused.pdf' ) ) ) );
source_scan_store_same( $unconfirmed_commit_starts + 1, $unconfirmed_commit_db->transaction_start_count, 'after an unconfirmed rollback no further START TRANSACTION is issued' );
source_scan_store_same( $unconfirmed_commit_writes, $unconfirmed_commit_db->write_count, 'after an unconfirmed rollback no further write is issued' );
source_scan_store_same( 'transient_failure', $refused_after_commit['reason_code'], 'the refused operation reports its finite begin failure' );
$refused_create_after_commit = $unconfirmed_commit_store->create_session( $create_request( 'scan_v1_refused_create_after_commit' ) );
source_scan_store_same( 'rollback_unconfirmed', $refused_create_after_commit['reason_code'], 'create_session refuses after an unconfirmed rollback' );
source_scan_store_same( $unconfirmed_commit_starts + 1, $unconfirmed_commit_db->transaction_start_count, 'the refused create_session issues no START TRANSACTION' );
source_scan_store_same( $unconfirmed_commit_writes, $unconfirmed_commit_db->write_count, 'the refused create_session issues no write' );

$thrown_rollback_db = new Source_Scan_Store_Fake_WPDB();
$thrown_rollback_db->seed_source( $source_uuid );
$thrown_rollback_store = $make_store( $thrown_rollback_db );
$thrown_rollback_ref = 'scan_v1_thrown_rollback';
$thrown_rollback_created = $thrown_rollback_store->create_session( $create_request( $thrown_rollback_ref ) );
$thrown_rollback_db->fail_next_write = 'membership_insert';
$thrown_rollback_db->fail_rollback = 'throw';
$thrown_rollback_starts = $thrown_rollback_db->transaction_start_count;
$thrown_rollback_result = $thrown_rollback_store->apply_page( $page( $thrown_rollback_ref, 1, $thrown_rollback_created['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/thrown-rollback.pdf' ) ) ) );
source_scan_store_same( 'rollback_unconfirmed', $thrown_rollback_result['reason_code'], 'a mid-operation write failure whose rollback throws reports rollback_unconfirmed' );
source_scan_store_same( 'unavailable', $thrown_rollback_result['state'], 'a throwing rollback is an unavailable outcome' );
$thrown_rollback_db->in_transaction = false;
$thrown_rollback_writes = $thrown_rollback_db->write_count;
$refused_after_throw = $thrown_rollback_store->apply_page( $page( $thrown_rollback_ref, 1, $thrown_rollback_created['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/refused-after-throw.pdf' ) ) ) );
source_scan_store_same( $thrown_rollback_starts + 1, $thrown_rollback_db->transaction_start_count, 'after a throwing rollback no further START TRANSACTION is issued' );
source_scan_store_same( $thrown_rollback_writes, $thrown_rollback_db->write_count, 'after a throwing rollback no further write is issued' );
source_scan_store_same( 'transient_failure', $refused_after_throw['reason_code'], 'the refused operation after a throw reports its finite begin failure' );
$refused_create_after_throw = $thrown_rollback_store->create_session( $create_request( 'scan_v1_refused_create_after_throw' ) );
source_scan_store_same( 'rollback_unconfirmed', $refused_create_after_throw['reason_code'], 'create_session refuses after a throwing rollback' );
source_scan_store_same( $thrown_rollback_starts + 1, $thrown_rollback_db->transaction_start_count, 'the refused create_session issues no START TRANSACTION' );
source_scan_store_same( $thrown_rollback_writes, $thrown_rollback_db->write_count, 'the refused create_session issues no write' );

// One active scan per source: the activating UPDATE claims the source, a second claim is refused with the
// active scan reference, a legacy NULL-key active session blocks too, and every terminal transition releases it.
$claim_db = new Source_Scan_Store_Fake_WPDB();
$claim_db->seed_source( $source_uuid );
$claim_store = $make_store( $claim_db );
$claim_a_ref = 'scan_v1_claim_one';
$claim_a     = $claim_store->create_session( $create_request( $claim_a_ref ) );
$claim_a_page = $claim_store->apply_discovery_page( $discovery_page( $claim_a_ref, 1, $claim_a['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/claim-a.pdf' ) ), array() ) );
source_scan_store_same( 'ok', $claim_a_page['state'], 'the first scan claims its source' );
$claim_a_id = $claim_db->session_id( $claim_a_ref );
source_scan_store_assert( null !== $claim_a_id && 1 === (int) $claim_db->sessions[ $claim_a_id ]['active_source_id'], 'the activating UPDATE records the source claim' );

$claim_read = $claim_store->active_session( array( 'schema_version' => 1, 'source_id' => 1 ) );
source_scan_store_same( $claim_a_ref, $claim_read['session']['scan_ref'] ?? null, 'active_session returns the claimed session' );
$claim_none = $claim_store->active_session( array( 'schema_version' => 1, 'source_id' => 2 ) );
source_scan_store_same( null, $claim_none['session'], 'active_session reports none for a free source' );

$claim_b_ref  = 'scan_v1_claim_two';
$claim_b      = $claim_store->create_session( $create_request( $claim_b_ref ) );
$claim_b_writes = $claim_db->write_count;
$claim_b_page = $claim_store->apply_discovery_page( $discovery_page( $claim_b_ref, 1, $claim_b['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/claim-b.pdf' ) ), array() ) );
source_scan_store_same( 'scan_in_progress', $claim_b_page['reason_code'], 'a second activation is refused as scan_in_progress' );
source_scan_store_same( 'conflict', $claim_b_page['state'], 'the refusal is a conflict outcome' );
source_scan_store_same( $claim_a_ref, $claim_b_page['active_scan_ref'], 'the refusal carries the active scan reference' );
source_scan_store_same( $claim_b_writes, $claim_db->write_count, 'the refused activation writes nothing' );
$claim_b_id = $claim_db->session_id( $claim_b_ref );
source_scan_store_same( 'prepared', $claim_db->sessions[ $claim_b_id ]['lifecycle_state'], 'the refused session stays prepared' );

$claim_db->sessions[ $claim_a_id ]['active_source_id'] = null;
$claim_c_ref  = 'scan_v1_claim_three';
$claim_c      = $claim_store->create_session( $create_request( $claim_c_ref ) );
$legacy_refused = $claim_store->apply_discovery_page( $discovery_page( $claim_c_ref, 1, $claim_c['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/claim-c.pdf' ) ), array() ) );
source_scan_store_same( 'scan_in_progress', $legacy_refused['reason_code'], 'a legacy active session with a NULL key still blocks a claim' );
source_scan_store_same( $claim_a_ref, $legacy_refused['active_scan_ref'], 'the legacy refusal names the active session' );
$claim_a_next = $claim_store->apply_discovery_page( $discovery_page( $claim_a_ref, 2, $claim_a_page['session']['cursor_fingerprint'], array( 'examined_count' => 1, 'observed_count' => 1, 'finding_count' => 0 ), $done_cursor, array( $observation( 'books/claim-a2.pdf' ) ), array() ) );
source_scan_store_same( 'ok', $claim_a_next['state'], 'a legacy active session applies its next page' );
source_scan_store_same( 1, (int) $claim_db->sessions[ $claim_a_id ]['active_source_id'], 'a legacy active session claims the key on its next page' );

$claim_a_completed = $claim_store->complete_session( array( 'schema_version' => 1, 'scan_ref' => $claim_a_ref, 'expected_revision' => 3, 'expected_cursor_fingerprint' => $claim_a_next['session']['cursor_fingerprint'], 'actor' => 7 ) );
source_scan_store_same( 'ok', $claim_a_completed['state'], 'the active session completes' );
source_scan_store_same( null, $claim_db->sessions[ $claim_a_id ]['active_source_id'], 'completion clears the source claim in the same transition' );
$claim_c_page = $claim_store->apply_discovery_page( $discovery_page( $claim_c_ref, 1, $claim_c['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/claim-c.pdf' ) ), array() ) );
source_scan_store_same( 'stale_session', $claim_c_page['reason_code'], 'a session prepared before another terminal transition refuses activation' );
source_scan_store_same( 'conflict', $claim_c_page['state'], 'the stale refusal is a conflict outcome' );
$claim_e_ref  = 'scan_v1_claim_five';
$claim_e      = $claim_store->create_session( $create_request( $claim_e_ref ) );
$claim_e_page = $claim_store->apply_discovery_page( $discovery_page( $claim_e_ref, 1, $claim_e['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/claim-e.pdf' ) ), array() ) );
source_scan_store_same( 'ok', $claim_e_page['state'], 'a fresh session claims once the source is free' );

$claim_failed = $claim_store->fail_session( array( 'schema_version' => 1, 'scan_ref' => $claim_e_ref, 'expected_revision' => 2, 'expected_cursor_fingerprint' => $claim_e_page['session']['cursor_fingerprint'], 'actor' => 7 ) );
source_scan_store_same( 'ok', $claim_failed['state'], 'a failed session is recorded' );
source_scan_store_same( 'failed', $claim_failed['session']['lifecycle_state'], 'failure is terminal' );
$claim_c_id = $claim_db->session_id( $claim_e_ref );
source_scan_store_same( null, $claim_db->sessions[ $claim_c_id ]['active_source_id'], 'failure clears the source claim' );
$claim_d_ref  = 'scan_v1_claim_four';
$claim_d      = $claim_store->create_session( $create_request( $claim_d_ref ) );
$claim_d_page = $claim_store->apply_discovery_page( $discovery_page( $claim_d_ref, 1, $claim_d['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/claim-d.pdf' ) ), array() ) );
source_scan_store_same( 'ok', $claim_d_page['state'], 'a failed session leaves the source free' );

// A leftover unique claim on a completed row from an older store is repaired in the claim transaction.
$backstop_db = new Source_Scan_Store_Fake_WPDB();
$backstop_db->seed_source( $source_uuid );
$backstop_store      = $make_store( $backstop_db );
$backstop_holder_ref = 'scan_v1_backstop_holder';
$backstop_holder     = $backstop_store->create_session( $create_request( $backstop_holder_ref ) );
$backstop_store->apply_discovery_page( $discovery_page( $backstop_holder_ref, 1, $backstop_holder['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/backstop-holder.pdf' ) ), array() ) );
$backstop_holder_id   = $backstop_db->session_id( $backstop_holder_ref );
$backstop_db->sessions[ $backstop_holder_id ]['lifecycle_state'] = 'completed';
$backstop_db->sessions[ $backstop_holder_id ]['completed_at']    = $timestamp;
$backstop_next_ref = 'scan_v1_backstop_next';
$backstop_next     = $backstop_store->create_session( $create_request( $backstop_next_ref ) );
$backstop_result   = $backstop_store->apply_discovery_page( $discovery_page( $backstop_next_ref, 1, $backstop_next['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/backstop-next.pdf' ) ), array() ) );
source_scan_store_same( 'ok', $backstop_result['state'], 'a leftover unique claim on a completed row does not block the next scan' );
source_scan_store_same( null, $backstop_db->sessions[ $backstop_holder_id ]['active_source_id'], 'the leftover unique claim is cleared' );

// Entry rows only for changes: an unchanged rescan writes no entry row and records its sightings in one
// batched object update per page.
$bulk_db   = new Source_Scan_Store_Fake_WPDB();
$bulk_db->seed_source( $source_uuid );
$bulk_now  = '2026-12-20 08:00:00';
$bulk_uuid = 0;
$bulk_store = new Free_Library_Source_Scan_Store(
	$bulk_db,
	'wp_',
	$schema_ready,
	static function () use ( &$bulk_uuid ) {
		++$bulk_uuid;
		return sprintf( '44444444-4444-4444-8444-%012x', $bulk_uuid );
	},
	static function () use ( &$bulk_now ) {
		return $bulk_now;
	}
);
$bulk_observations = static function ( int $from, int $to ) use ( $observation ): array {
	$items = array();
	for ( $index = $from; $index < $to; $index++ ) {
		$items[] = $observation( sprintf( 'books/bulk-%03d.pdf', $index ) );
	}
	return $items;
};
$bulk_first_ref = 'scan_v1_bulk_first';
$bulk_first     = $bulk_store->create_session( $create_request( $bulk_first_ref ) );
$bulk_first_page = $bulk_store->apply_discovery_page( $discovery_page( $bulk_first_ref, 1, $bulk_first['session']['cursor_fingerprint'], $counts_zero, $done_cursor, $bulk_observations( 0, 100 ), array() ) );
source_scan_store_same( 'ok', $bulk_first_page['state'], 'the first 100-object page is accepted' );
$bulk_second_page = $bulk_store->apply_discovery_page( $discovery_page( $bulk_first_ref, 2, $bulk_first_page['session']['cursor_fingerprint'], array( 'examined_count' => 100, 'observed_count' => 100, 'finding_count' => 0 ), $done_cursor, $bulk_observations( 100, 200 ), array() ) );
source_scan_store_same( 'ok', $bulk_second_page['state'], 'the second 100-object page is accepted' );
$bulk_third_page = $bulk_store->apply_discovery_page( $discovery_page( $bulk_first_ref, 3, $bulk_second_page['session']['cursor_fingerprint'], array( 'examined_count' => 200, 'observed_count' => 200, 'finding_count' => 0 ), $done_cursor, $bulk_observations( 200, 250 ), array() ) );
source_scan_store_same( 'ok', $bulk_third_page['state'], 'the final 50-object page is accepted' );
$bulk_first_completed = $bulk_store->complete_session( array( 'schema_version' => 1, 'scan_ref' => $bulk_first_ref, 'expected_revision' => 4, 'expected_cursor_fingerprint' => $bulk_third_page['session']['cursor_fingerprint'], 'actor' => 7 ) );
source_scan_store_same( 'ok', $bulk_first_completed['state'], 'the first 250-object scan completes' );
source_scan_store_same( 250, count( $bulk_db->entries ), 'the first scan writes one entry per new object' );

$bulk_now = '2026-12-20 09:00:00';
$bulk_second_ref = 'scan_v1_bulk_second';
$bulk_second     = $bulk_store->create_session( $create_request( $bulk_second_ref ) );
$bulk_batches_before = $bulk_db->touch_batch_count;
$bulk_second_one = $bulk_store->apply_discovery_page( $discovery_page( $bulk_second_ref, 1, $bulk_second['session']['cursor_fingerprint'], $counts_zero, $done_cursor, $bulk_observations( 0, 100 ), array() ) );
source_scan_store_same( 'ok', $bulk_second_one['state'], 'an unchanged 100-object page is accepted' );
$bulk_second_two = $bulk_store->apply_discovery_page( $discovery_page( $bulk_second_ref, 2, $bulk_second_one['session']['cursor_fingerprint'], array( 'examined_count' => 100, 'observed_count' => 100, 'finding_count' => 0 ), $done_cursor, $bulk_observations( 100, 200 ), array() ) );
source_scan_store_same( 'ok', $bulk_second_two['state'], 'an unchanged second page is accepted' );
$bulk_second_three = $bulk_store->apply_discovery_page( $discovery_page( $bulk_second_ref, 3, $bulk_second_two['session']['cursor_fingerprint'], array( 'examined_count' => 200, 'observed_count' => 200, 'finding_count' => 0 ), $done_cursor, $bulk_observations( 200, 250 ), array() ) );
source_scan_store_same( 'ok', $bulk_second_three['state'], 'an unchanged final page is accepted' );
source_scan_store_same( 250, count( $bulk_db->entries ), 'an unchanged rescan of 250 objects adds no entry rows' );
source_scan_store_same( $bulk_batches_before + 3, $bulk_db->touch_batch_count, 'unchanged sightings update last_observed_at in one batched statement per page' );
source_scan_store_same( 250, $bulk_second_three['session']['counts']['examined_count'], 'the unchanged rescan still examines every object' );
$bulk_touched = true;
foreach ( $bulk_db->objects as $bulk_object ) {
	if ( '2026-12-20 09:00:00' !== $bulk_object['last_observed_at'] ) {
		$bulk_touched = false;
	}
}
source_scan_store_assert( $bulk_touched, 'every unchanged object records the rescan sighting' );
$bulk_second_completed = $bulk_store->complete_session( array( 'schema_version' => 1, 'scan_ref' => $bulk_second_ref, 'expected_revision' => 4, 'expected_cursor_fingerprint' => $bulk_second_three['session']['cursor_fingerprint'], 'actor' => 7 ) );
source_scan_store_same( 'ok', $bulk_second_completed['state'], 'the unchanged rescan completes' );

// unseen_objects lists present objects not seen since the scan started, paged by id, and only for a
// completed scan whose baseline is not stale.
$bulk_now = '2026-12-20 10:00:00';
$bulk_unseen_ref = 'scan_v1_bulk_unseen';
$bulk_unseen     = $bulk_store->create_session( $create_request( $bulk_unseen_ref ) );
$bulk_active = $bulk_store->apply_discovery_page( $discovery_page( $bulk_unseen_ref, 1, $bulk_unseen['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/bulk-000.pdf' ) ), array() ) );
source_scan_store_same( 'ok', $bulk_active['state'], 'a sighting in the new scan is accepted' );
$unseen_active = $bulk_store->unseen_objects( array( 'schema_version' => 1, 'scan_ref' => $bulk_unseen_ref, 'after_id' => 0, 'limit' => 100 ) );
source_scan_store_same( 'conflict', $unseen_active['reason_code'], 'unseen_objects refuses a scan that has not completed' );
$bulk_unseen_completed = $bulk_store->complete_session( array( 'schema_version' => 1, 'scan_ref' => $bulk_unseen_ref, 'expected_revision' => 2, 'expected_cursor_fingerprint' => $bulk_active['session']['cursor_fingerprint'], 'actor' => 7 ) );
source_scan_store_same( 'ok', $bulk_unseen_completed['state'], 'the unseen-baseline scan completes' );
$unseen_one = $bulk_store->unseen_objects( array( 'schema_version' => 1, 'scan_ref' => $bulk_unseen_ref, 'after_id' => 0, 'limit' => 100 ) );
source_scan_store_same( 'ok', $unseen_one['state'], 'unseen_objects reads a page' );
source_scan_store_same( 100, count( $unseen_one['objects'] ), 'unseen_objects honours its limit' );
source_scan_store_same( 101, $unseen_one['next_after_id'], 'a full unseen page carries its cursor' );
source_scan_store_same( 2, $unseen_one['objects'][0]['id'], 'an object seen in the scan is not unseen' );
$unseen_two = $bulk_store->unseen_objects( array( 'schema_version' => 1, 'scan_ref' => $bulk_unseen_ref, 'after_id' => $unseen_one['next_after_id'], 'limit' => 100 ) );
source_scan_store_same( 100, count( $unseen_two['objects'] ), 'unseen_objects continues after its cursor' );
source_scan_store_same( 201, $unseen_two['next_after_id'], 'the second unseen page carries its cursor' );
$unseen_three = $bulk_store->unseen_objects( array( 'schema_version' => 1, 'scan_ref' => $bulk_unseen_ref, 'after_id' => $unseen_two['next_after_id'], 'limit' => 100 ) );
source_scan_store_same( 49, count( $unseen_three['objects'] ), 'the final unseen page returns the remainder' );
source_scan_store_same( null, $unseen_three['next_after_id'], 'a short unseen page has no cursor' );

// unseen_objects refuses a scan whose handoff was superseded by a later session of the source.
$superseded_db   = new Source_Scan_Store_Fake_WPDB();
$superseded_db->seed_source( $source_uuid );
$superseded_now  = '2026-12-21 11:00:00';
$superseded_uuid = 0;
$superseded_store = new Free_Library_Source_Scan_Store(
	$superseded_db,
	'wp_',
	$schema_ready,
	static function () use ( &$superseded_uuid ) {
		++$superseded_uuid;
		return sprintf( '66666666-6666-4666-8666-%012x', $superseded_uuid );
	},
	static function () use ( &$superseded_now ) {
		return $superseded_now;
	}
);
$superseded_s_ref  = 'scan_v1_superseded_base';
$superseded_s      = $superseded_store->create_session( $create_request( $superseded_s_ref ) );
$superseded_s_page = $superseded_store->apply_discovery_page( $discovery_page( $superseded_s_ref, 1, $superseded_s['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/superseded-base.pdf' ) ), array() ) );
$superseded_s_done = $superseded_store->complete_session( array( 'schema_version' => 1, 'scan_ref' => $superseded_s_ref, 'expected_revision' => 2, 'expected_cursor_fingerprint' => $superseded_s_page['session']['cursor_fingerprint'], 'actor' => 7 ) );
source_scan_store_same( 'ok', $superseded_s_done['state'], 'the base scan completes' );
$superseded_now = '2026-12-21 11:00:01';
$superseded_t_ref  = 'scan_v1_superseded_later';
$superseded_t      = $superseded_store->create_session( $create_request( $superseded_t_ref ) );
$superseded_t_page = $superseded_store->apply_discovery_page( $discovery_page( $superseded_t_ref, 1, $superseded_t['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/superseded-missed.pdf' ) ), array() ) );
source_scan_store_same( 'ok', $superseded_t_page['state'], 'the later scan sights an object the base scan missed' );
$superseded_while_active = $superseded_store->unseen_objects( array( 'schema_version' => 1, 'scan_ref' => $superseded_s_ref, 'after_id' => 0, 'limit' => 100 ) );
source_scan_store_same( 'superseded', $superseded_while_active['reason_code'], 'unseen_objects refuses while a later session is active' );
source_scan_store_same( 'conflict', $superseded_while_active['state'], 'the superseded refusal is a conflict' );
$superseded_now = '2026-12-21 11:00:02';
$superseded_t_failed = $superseded_store->fail_session( array( 'schema_version' => 1, 'scan_ref' => $superseded_t_ref, 'expected_revision' => 2, 'expected_cursor_fingerprint' => $superseded_t_page['session']['cursor_fingerprint'], 'actor' => 7 ) );
source_scan_store_same( 'ok', $superseded_t_failed['state'], 'the later scan fails after its sighting' );
$superseded_after_fail = $superseded_store->unseen_objects( array( 'schema_version' => 1, 'scan_ref' => $superseded_s_ref, 'after_id' => 0, 'limit' => 100 ) );
source_scan_store_same( 'superseded', $superseded_after_fail['reason_code'], 'unseen_objects refuses after a later failed scan sighted an object' );
source_scan_store_same( 'conflict', $superseded_after_fail['state'], 'the post-failure superseded refusal is a conflict' );

// unseen_objects locks the source row across the supersession check and the object read, so a session
// activating between those reads waits instead of producing a stale ok.
$unseen_lock_db = new Source_Scan_Store_Fake_WPDB();
$unseen_lock_db->seed_source( $source_uuid );
$unseen_lock_store = $make_store( $unseen_lock_db );
$unseen_s_ref  = 'scan_v1_unseen_locked';
$unseen_s      = $unseen_lock_store->create_session( $create_request( $unseen_s_ref ) );
$unseen_s_page = $unseen_lock_store->apply_discovery_page( $discovery_page( $unseen_s_ref, 1, $unseen_s['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/unseen-locked.pdf' ) ), array() ) );
$unseen_s_done = $unseen_lock_store->complete_session( array( 'schema_version' => 1, 'scan_ref' => $unseen_s_ref, 'expected_revision' => 2, 'expected_cursor_fingerprint' => $unseen_s_page['session']['cursor_fingerprint'], 'actor' => 7 ) );
source_scan_store_same( 'ok', $unseen_s_done['state'], 'the unseen-lock baseline completes' );
$unseen_t_ref = 'scan_v1_unseen_waiting';
$unseen_lock_store->create_session( $create_request( $unseen_t_ref ) );
$unseen_t_id = $unseen_lock_db->session_id( $unseen_t_ref );
$activation_refused   = false;
$activation_committed = false;
$unseen_lock_db->on_objects_read = static function () use ( &$activation_refused, &$activation_committed, $unseen_lock_db, $unseen_t_id ): void {
	if ( $unseen_lock_db->source_locked ) {
		$activation_refused = true;
		return;
	}
	$activation_committed = true;
	$unseen_lock_db->sessions[ $unseen_t_id ]['lifecycle_state'] = 'active';
	$unseen_lock_db->sessions[ $unseen_t_id ]['active_source_id'] = 1;
	$unseen_lock_db->sessions[ $unseen_t_id ]['revision'] = 2;
};
$unseen_locked_result = $unseen_lock_store->unseen_objects( array( 'schema_version' => 1, 'scan_ref' => $unseen_s_ref, 'after_id' => 0, 'limit' => 100 ) );
$unseen_lock_db->on_objects_read = null;
source_scan_store_same( 'ok', $unseen_locked_result['state'], 'the locked unseen read completes for the state it locked' );
source_scan_store_assert( $activation_refused && ! $activation_committed, 'a session activating between the unseen reads waits on the source lock' );

// A second sighting of one object in a scan is a finding, never a page or scan failure.
$double_db = new Source_Scan_Store_Fake_WPDB();
$double_db->seed_source( $source_uuid );
$double_store = $make_store( $double_db );
$double_ref   = 'scan_v1_double_sighting';
$double       = $double_store->create_session( $create_request( $double_ref ) );
$double_first = $double_store->apply_discovery_page( $discovery_page( $double_ref, 1, $double['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/double.pdf' ) ), array() ) );
source_scan_store_same( 'ok', $double_first['state'], 'the first sighting writes its entry' );
$double_finding = $finding( str_repeat( 'd', 64 ), 'double_sighting' );
$double_second  = $double_store->apply_discovery_page( $discovery_page( $double_ref, 2, $double_first['session']['cursor_fingerprint'], array( 'examined_count' => 1, 'observed_count' => 1, 'finding_count' => 0 ), $done_cursor, array( $observation( 'books/double.pdf' ) ), array( $double_finding ) ) );
source_scan_store_same( 'ok', $double_second['state'], 'a second sighting of one object is accepted' );
source_scan_store_same( 1, $double_second['session']['counts']['finding_count'], 'the double sighting records one finding' );
source_scan_store_same( 2, count( $double_db->entries ), 'the second sighting writes no second observed entry' );
$double_completed = $double_store->complete_session( array( 'schema_version' => 1, 'scan_ref' => $double_ref, 'expected_revision' => 3, 'expected_cursor_fingerprint' => $double_second['session']['cursor_fingerprint'], 'actor' => 7 ) );
source_scan_store_same( 'ok', $double_completed['state'], 'a double sighting completes the scan' );

// A missing object sighted again is changed: entry row, present state, advanced observation revision.
$return_db = new Source_Scan_Store_Fake_WPDB();
$return_db->seed_source( $source_uuid );
$return_store = $make_store( $return_db );
$return_first_ref = 'scan_v1_return_first';
$return_first     = $return_store->create_session( $create_request( $return_first_ref ) );
$return_first_page = $return_store->apply_discovery_page( $discovery_page( $return_first_ref, 1, $return_first['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/return.pdf' ) ), array() ) );
$return_first_completed = $return_store->complete_session( array( 'schema_version' => 1, 'scan_ref' => $return_first_ref, 'expected_revision' => 2, 'expected_cursor_fingerprint' => $return_first_page['session']['cursor_fingerprint'], 'actor' => 7 ) );
source_scan_store_same( 'ok', $return_first_completed['state'], 'the first sighting scan completes' );
$return_db->objects[1]['observation_state'] = 'missing';
$return_second_ref = 'scan_v1_return_second';
$return_second     = $return_store->create_session( $create_request( $return_second_ref ) );
$entries_before_return = count( $return_db->entries );
$return_second_page = $return_store->apply_discovery_page( $discovery_page( $return_second_ref, 1, $return_second['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/return.pdf' ) ), array() ) );
source_scan_store_same( 'ok', $return_second_page['state'], 'a missing object sighted again is accepted' );
source_scan_store_same( 'available', $return_db->objects[1]['observation_state'], 'the returning object is present again' );
source_scan_store_same( 2, $return_db->objects[1]['observation_revision'], 'the returning object advances its observation revision' );
source_scan_store_same( $entries_before_return + 1, count( $return_db->entries ), 'the returning object writes a changed entry row' );

// fail_session releases the claim even when the source is disabled or reconfigured, so an active session can
// never strand its source.
$release_db = new Source_Scan_Store_Fake_WPDB();
$release_db->seed_source( $source_uuid );
$release_store = $make_store( $release_db );
$release_ref   = 'scan_v1_release_disabled';
$release       = $release_store->create_session( $create_request( $release_ref ) );
$release_page  = $release_store->apply_discovery_page( $discovery_page( $release_ref, 1, $release['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/release.pdf' ) ), array() ) );
source_scan_store_same( 'ok', $release_page['state'], 'the release scan activates' );
$release_db->sources[1]['enabled'] = 0;
$release_failed = $release_store->fail_session( array( 'schema_version' => 1, 'scan_ref' => $release_ref, 'expected_revision' => 2, 'expected_cursor_fingerprint' => $release_page['session']['cursor_fingerprint'], 'actor' => 7 ) );
source_scan_store_same( 'ok', $release_failed['state'], 'a disabled source does not block failing its active session' );
$release_id = $release_db->session_id( $release_ref );
source_scan_store_same( null, $release_db->sessions[ $release_id ]['active_source_id'], 'failing a disabled source releases the claim' );
$release_db->sources[1]['enabled'] = 1;
$release_next_ref = 'scan_v1_release_next';
$release_next     = $release_store->create_session( $create_request( $release_next_ref ) );
$release_next_page = $release_store->apply_discovery_page( $discovery_page( $release_next_ref, 1, $release_next['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/release-next.pdf' ) ), array() ) );
source_scan_store_same( 'ok', $release_next_page['state'], 'a new session claims after the disabled source is re-enabled' );

$generation_db = new Source_Scan_Store_Fake_WPDB();
$generation_db->seed_source( $source_uuid );
$generation_store = $make_store( $generation_db );
$generation_ref   = 'scan_v1_release_generation';
$generation       = $generation_store->create_session( $create_request( $generation_ref ) );
$generation_page  = $generation_store->apply_discovery_page( $discovery_page( $generation_ref, 1, $generation['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/generation.pdf' ) ), array() ) );
$generation_db->sources[1]['configuration_generation'] = 2;
$generation_failed = $generation_store->fail_session( array( 'schema_version' => 1, 'scan_ref' => $generation_ref, 'expected_revision' => 2, 'expected_cursor_fingerprint' => $generation_page['session']['cursor_fingerprint'], 'actor' => 7 ) );
source_scan_store_same( 'ok', $generation_failed['state'], 'a changed configuration generation does not block failing the active session' );
$generation_id = $generation_db->session_id( $generation_ref );
source_scan_store_same( null, $generation_db->sessions[ $generation_id ]['active_source_id'], 'failing after a generation change releases the claim' );
$generation_next_ref = 'scan_v1_release_generation_next';
$generation_next_request = $create_request( $generation_next_ref );
$generation_next_request['source_configuration_generation'] = 2;
$generation_next     = $generation_store->create_session( $generation_next_request );
$generation_next_page = $generation_store->apply_discovery_page( $discovery_page( $generation_next_ref, 1, $generation_next['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/generation-next.pdf' ) ), array() ) );
source_scan_store_same( 'ok', $generation_next_page['state'], 'a new generation claims after the old session fails' );

// A page may sight one locator twice: first unchanged, then changed. The changed sighting supersedes the
// deferred touch, and the page commits and replays exactly.
$dup_db = new Source_Scan_Store_Fake_WPDB();
$dup_db->seed_source( $source_uuid );
$dup_store = $make_store( $dup_db );
$dup_first_ref = 'scan_v1_duplicate_evidence_first';
$dup_first     = $dup_store->create_session( $create_request( $dup_first_ref ) );
$dup_first_page = $dup_store->apply_discovery_page( $discovery_page( $dup_first_ref, 1, $dup_first['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/dup-evidence.pdf' ) ), array() ) );
$dup_first_completed = $dup_store->complete_session( array( 'schema_version' => 1, 'scan_ref' => $dup_first_ref, 'expected_revision' => 2, 'expected_cursor_fingerprint' => $dup_first_page['session']['cursor_fingerprint'], 'actor' => 7 ) );
source_scan_store_same( 'ok', $dup_first_completed['state'], 'the first duplicate-evidence scan completes' );
$dup_second_ref = 'scan_v1_duplicate_evidence_second';
$dup_second     = $dup_store->create_session( $create_request( $dup_second_ref ) );
$dup_page_args  = array( 'schema_version' => 1, 'scan_ref' => $dup_second_ref, 'expected_revision' => 1, 'expected_cursor_fingerprint' => $dup_second['session']['cursor_fingerprint'], 'expected_counts' => $counts_zero, 'next_cursor' => $done_cursor, 'observations' => array( $observation( 'books/dup-evidence.pdf' ), $observation( 'books/dup-evidence.pdf', str_repeat( 'e', 64 ) ) ), 'findings' => array(), 'actor' => 7 );
$dup_page = $dup_store->apply_discovery_page( $dup_page_args );
source_scan_store_same( 'ok', $dup_page['state'], 'a page sighting one locator unchanged then changed reports success' );
source_scan_store_same( 2, $dup_page['session']['counts']['examined_count'], 'both duplicate sightings are examined' );
source_scan_store_same( 2, $dup_page['session']['counts']['observed_count'], 'both duplicate sightings are observed' );
$dup_writes = $dup_db->write_count;
$dup_replay = $dup_store->apply_discovery_page( $dup_page_args );
source_scan_store_same( 'ok', $dup_replay['state'], 'the duplicate-sighting page is recognised as a replay' );
source_scan_store_same( $dup_writes, $dup_db->write_count, 'the duplicate-sighting replay does not write again' );

// A retry with new evidence for an object whose entry holds the original evidence is refused, not accepted.
$evidence_db  = new Source_Scan_Store_Fake_WPDB();
$evidence_db->seed_source( $source_uuid );
$evidence_store = $make_store( $evidence_db );
$evidence_ref   = 'scan_v1_replay_evidence';
$evidence       = $evidence_store->create_session( $create_request( $evidence_ref ) );
$evidence_first = $evidence_store->apply_discovery_page( $discovery_page( $evidence_ref, 1, $evidence['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/replay-evidence.pdf' ) ), array() ) );
source_scan_store_same( 'ok', $evidence_first['state'], 'the original evidence page is accepted' );
$evidence_writes = $evidence_db->write_count;
$evidence_retry = $evidence_store->apply_discovery_page( $discovery_page( $evidence_ref, 1, $evidence['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/replay-evidence.pdf', str_repeat( 'e', 64 ) ) ), array() ) );
source_scan_store_same( 'conflict', $evidence_retry['state'], 'a retry with different evidence for a stored entry is refused' );
source_scan_store_same( 'conflict', $evidence_retry['reason_code'], 'the different-evidence retry is a conflict' );
source_scan_store_same( $evidence_writes, $evidence_db->write_count, 'the refused different-evidence retry writes nothing' );

// A later page that sights an already-entered object with different evidence records the change,
// the entry follows the latest sighting, and the exact retry of that later page is a no-write replay.
$later_db = new Source_Scan_Store_Fake_WPDB();
$later_db->seed_source( $source_uuid );
$later_store = $make_store( $later_db );
$later_ref   = 'scan_v1_later_sighting';
$later       = $later_store->create_session( $create_request( $later_ref ) );
$later_page_one = $later_store->apply_discovery_page( $discovery_page( $later_ref, 1, $later['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/later.pdf' ) ), array() ) );
source_scan_store_same( 'ok', $later_page_one['state'], 'the first sighting page is accepted' );
$later_page_two_request = array(
	'schema_version'              => 1,
	'scan_ref'                    => $later_ref,
	'expected_revision'           => 2,
	'expected_cursor_fingerprint' => $later_page_one['session']['cursor_fingerprint'],
	'expected_counts'             => array( 'examined_count' => 1, 'observed_count' => 1, 'finding_count' => 0 ),
	'next_cursor'                 => $done_cursor,
	'observations'                => array( $observation( 'books/later.pdf', str_repeat( 'c', 64 ) ) ),
	'findings'                    => array(),
	'actor'                       => 7,
);
$later_page_two = $later_store->apply_discovery_page( $later_page_two_request );
source_scan_store_same( 'ok', $later_page_two['state'], 'a later page with different evidence for an entered object is accepted' );
source_scan_store_same( 2, $later_db->objects[1]['observation_revision'], 'the later sighting advances the object observation revision' );
$later_entry = null;
foreach ( $later_db->entries as $entry ) {
	if ( (int) $entry['scan_id'] === $later_db->session_id( $later_ref ) && 1 === (int) $entry['source_object_id'] ) {
		$later_entry = $entry;
	}
}
source_scan_store_assert( null !== $later_entry && 2 === $later_entry['source_object_observation_revision'] && hash( 'sha256', 'free-library/source-scan-entry/v1' . "\0" . $later_db->objects[1]['object_uuid'] ) === $later_entry['entry_fingerprint'], 'the scan entry follows the later sighting revision' );
$later_entry_evidence = Free_Library_Source_Canonical_JSON::encode( array( 'source_uuid' => $source_uuid, 'source_configuration_generation' => 1, 'identity_kind' => 'source_locator', 'identity_fingerprint' => $later_db->objects[1]['identity_fingerprint'], 'source_locator' => 'books/later.pdf', 'locator_fingerprint' => $later_db->objects[1]['locator_fingerprint'], 'availability' => 'available', 'display_name' => 'later.pdf', 'media_type' => 'application/pdf', 'size_bytes' => 42, 'modified_at' => '2026-08-25 11:00:00', 'etag_fingerprint' => str_repeat( 'c', 64 ), 'checksum_algorithm' => null, 'checksum_fingerprint' => null ) );
source_scan_store_same( $later_entry_evidence['fingerprint'], $later_entry['evidence_fingerprint'], 'the scan entry records the latest sighting evidence' );
$later_writes = $later_db->write_count;
$later_replay = $later_store->apply_discovery_page( $later_page_two_request );
source_scan_store_same( 'ok', $later_replay['state'], 'the exact retry of the later changed page is accepted as a replay' );
source_scan_store_same( $later_writes, $later_db->write_count, 'the later changed page replay writes nothing' );

// Replay checks each object's final submitted sighting: A then B committed, retried as B then A, is refused.
$final_db = new Source_Scan_Store_Fake_WPDB();
$final_db->seed_source( $source_uuid );
$final_store = $make_store( $final_db );
$final_ref   = 'scan_v1_final_sighting';
$final       = $final_store->create_session( $create_request( $final_ref ) );
$final_a     = $observation( 'books/final.pdf' );
$final_b     = $observation( 'books/final.pdf', str_repeat( 'c', 64 ) );
$final_page_request = array(
	'schema_version'              => 1,
	'scan_ref'                    => $final_ref,
	'expected_revision'           => 1,
	'expected_cursor_fingerprint' => $final['session']['cursor_fingerprint'],
	'expected_counts'             => array( 'examined_count' => 0, 'observed_count' => 0, 'finding_count' => 0 ),
	'next_cursor'                 => $done_cursor,
	'observations'                => array( $final_a, $final_b ),
	'findings'                    => array(),
	'actor'                       => 7,
);
$final_page = $final_store->apply_discovery_page( $final_page_request );
source_scan_store_same( 'ok', $final_page['state'], 'a page sighting A then B is accepted' );
$final_reordered = $final_page_request;
$final_reordered['observations'] = array( $final_b, $final_a );
$final_writes = $final_db->write_count;
$final_retry = $final_store->apply_discovery_page( $final_reordered );
source_scan_store_same( 'conflict', $final_retry['state'], 'a replay with the final sighting out of order is refused' );
source_scan_store_same( 'conflict', $final_retry['reason_code'], 'the reordered final-sighting retry is a conflict' );
source_scan_store_same( $final_writes, $final_db->write_count, 'the reordered final-sighting retry writes nothing' );

// Replay proves an unchanged sighting belongs to this scan: an object the scan never saw is refused.
$old_now   = '2026-12-21 12:00:00';
$old_uuid  = 0;
$old_db = new Source_Scan_Store_Fake_WPDB();
$old_db->seed_source( $source_uuid );
$old_store = new Free_Library_Source_Scan_Store(
	$old_db,
	'wp_',
	$schema_ready,
	static function () use ( &$old_uuid ) {
		++$old_uuid;
		return sprintf( '77777777-7777-4777-8777-%012x', $old_uuid );
	},
	static function () use ( &$old_now ) {
		return $old_now;
	}
);
$old_p_ref  = 'scan_v1_old_sighting';
$old_p      = $old_store->create_session( $create_request( $old_p_ref ) );
$old_p_page = $old_store->apply_discovery_page( $discovery_page( $old_p_ref, 1, $old_p['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/old.pdf' ) ), array() ) );
$old_p_done = $old_store->complete_session( array( 'schema_version' => 1, 'scan_ref' => $old_p_ref, 'expected_revision' => 2, 'expected_cursor_fingerprint' => $old_p_page['session']['cursor_fingerprint'], 'actor' => 7 ) );
source_scan_store_same( 'ok', $old_p_done['state'], 'the earlier sighting scan completes' );
$old_now   = '2026-12-21 12:00:01';
$old_s_ref = 'scan_v1_new_sighting';
$old_s     = $old_store->create_session( $create_request( $old_s_ref ) );
$old_s_page = $old_store->apply_discovery_page( $discovery_page( $old_s_ref, 1, $old_s['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/new.pdf' ) ), array() ) );
source_scan_store_same( 'ok', $old_s_page['state'], 'the new scan sights a different object' );
$old_s_writes = $old_db->write_count;
$old_s_retry = $old_store->apply_discovery_page( $discovery_page( $old_s_ref, 1, $old_s['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/old.pdf' ) ), array() ) );
source_scan_store_same( 'conflict', $old_s_retry['state'], 'a retry naming an unchanged object this scan never sighted is refused' );
source_scan_store_same( 'conflict', $old_s_retry['reason_code'], 'the unseen unchanged-object retry is a conflict' );
source_scan_store_same( $old_s_writes, $old_db->write_count, 'the unseen unchanged-object retry writes nothing' );

// A scan prepared before another session of the source finished has an unreliable unseen baseline.
$stale_db    = new Source_Scan_Store_Fake_WPDB();
$stale_db->seed_source( $source_uuid );
$stale_now   = '2026-12-21 09:00:00';
$stale_uuid  = 0;
$stale_store = new Free_Library_Source_Scan_Store(
	$stale_db,
	'wp_',
	$schema_ready,
	static function () use ( &$stale_uuid ) {
		++$stale_uuid;
		return sprintf( '55555555-5555-4555-8555-%012x', $stale_uuid );
	},
	static function () use ( &$stale_now ) {
		return $stale_now;
	}
);
$stale_a_ref  = 'scan_v1_stale_baseline_a';
$stale_a      = $stale_store->create_session( $create_request( $stale_a_ref ) );
$stale_a_page = $stale_store->apply_discovery_page( $discovery_page( $stale_a_ref, 1, $stale_a['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/stale-a.pdf' ) ), array() ) );
$stale_a_completed = $stale_store->complete_session( array( 'schema_version' => 1, 'scan_ref' => $stale_a_ref, 'expected_revision' => 2, 'expected_cursor_fingerprint' => $stale_a_page['session']['cursor_fingerprint'], 'actor' => 7 ) );
source_scan_store_same( 'ok', $stale_a_completed['state'], 'the earlier baseline scan completes' );
$stale_s_ref  = 'scan_v1_stale_baseline_s';
$stale_s      = $stale_store->create_session( $create_request( $stale_s_ref ) );
$stale_s_page = $stale_store->apply_discovery_page( $discovery_page( $stale_s_ref, 1, $stale_s['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/stale-s.pdf' ) ), array() ) );
source_scan_store_same( 'conflict', $stale_s_page['state'], 'the stale baseline is a conflict outcome' );
$stale_now    = '2026-12-21 09:00:01';
$stale_s2_ref = 'scan_v1_stale_baseline_s2';
$stale_s2     = $stale_store->create_session( $create_request( $stale_s2_ref ) );
$stale_s2_page = $stale_store->apply_discovery_page( $discovery_page( $stale_s2_ref, 1, $stale_s2['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/stale-s2.pdf' ) ), array() ) );
source_scan_store_same( 'ok', $stale_s2_page['state'], 'a later second activates normally' );
$stale_now    = '2026-12-21 09:00:02';
$stale_s2_failed = $stale_store->fail_session( array( 'schema_version' => 1, 'scan_ref' => $stale_s2_ref, 'expected_revision' => 2, 'expected_cursor_fingerprint' => $stale_s2_page['session']['cursor_fingerprint'], 'actor' => 7 ) );
source_scan_store_same( 'ok', $stale_s2_failed['state'], 'the later baseline scan fails' );
$stale_s3_ref  = 'scan_v1_stale_baseline_s3';
$stale_s3      = $stale_store->create_session( $create_request( $stale_s3_ref ) );
$stale_s3_page = $stale_store->apply_discovery_page( $discovery_page( $stale_s3_ref, 1, $stale_s3['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/stale-s3.pdf' ) ), array() ) );
source_scan_store_same( 'conflict', $stale_s3_page['state'], 'the same-second failure makes the final baseline a conflict' );
source_scan_store_same( 'stale_session', $stale_s3_page['reason_code'], 'the same-second failure makes the final baseline stale_session' );

// Replay of unchanged sightings is page-specific: the object must carry the last page's touch time.
$touch_now = '2026-12-21 13:00:00';
$touch_uuid = 0;
$touch_db = new Source_Scan_Store_Fake_WPDB();
$touch_db->seed_source( $source_uuid );
$touch_store = new Free_Library_Source_Scan_Store(
	$touch_db,
	'wp_',
	$schema_ready,
	static function () use ( &$touch_uuid ) {
		++$touch_uuid;
		return sprintf( '88888888-8888-4888-8888-%012x', $touch_uuid );
	},
	static function () use ( &$touch_now ) {
		return $touch_now;
	}
);
$touch_p_ref  = 'scan_v1_touch_prior';
$touch_p      = $touch_store->create_session( $create_request( $touch_p_ref ) );
$touch_p_page = $touch_store->apply_discovery_page( $discovery_page( $touch_p_ref, 1, $touch_p['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/touch-a.pdf' ), $observation( 'books/touch-b.pdf' ) ), array() ) );
$touch_p_done = $touch_store->complete_session( array( 'schema_version' => 1, 'scan_ref' => $touch_p_ref, 'expected_revision' => 2, 'expected_cursor_fingerprint' => $touch_p_page['session']['cursor_fingerprint'], 'actor' => 7 ) );
source_scan_store_same( 'ok', $touch_p_done['state'], 'the touch baseline scan completes' );
$touch_now  = '2026-12-21 13:00:01';
$touch_mid_cursor = array( 'schema_version' => 1, 'ordering' => 'bytewise-v1', 'frames' => array( array( 'directory' => null, 'after_name_b64url' => rtrim( strtr( base64_encode( 'touch-a.pdf' ), '+/', '-_' ), '=' ) ) ) );
$touch_s_ref = 'scan_v1_touch_pages';
$touch_s     = $touch_store->create_session( $create_request( $touch_s_ref ) );
$touch_page_one = $touch_store->apply_discovery_page( $discovery_page( $touch_s_ref, 1, $touch_s['session']['cursor_fingerprint'], $counts_zero, $touch_mid_cursor, array( $observation( 'books/touch-a.pdf' ) ), array() ) );
source_scan_store_same( 'ok', $touch_page_one['state'], 'the first touch page is accepted' );
$touch_now = '2026-12-21 13:00:02';
$touch_page_two_request = array(
	'schema_version'              => 1,
	'scan_ref'                    => $touch_s_ref,
	'expected_revision'           => 2,
	'expected_cursor_fingerprint' => $touch_page_one['session']['cursor_fingerprint'],
	'expected_counts'             => array( 'examined_count' => 1, 'observed_count' => 1, 'finding_count' => 0 ),
	'next_cursor'                 => $done_cursor,
	'observations'                => array( $observation( 'books/touch-b.pdf' ) ),
	'findings'                    => array(),
	'actor'                       => 7,
);
$touch_page_two = $touch_store->apply_discovery_page( $touch_page_two_request );
source_scan_store_same( 'ok', $touch_page_two['state'], 'the second touch page is accepted' );
$touch_retry_request = $touch_page_two_request;
$touch_retry_request['observations'] = array( $observation( 'books/touch-a.pdf' ) );
$touch_retry = $touch_store->apply_discovery_page( $touch_retry_request );
source_scan_store_same( 'conflict', $touch_retry['state'], 'a retry naming an earlier page\'s unchanged object is refused' );
source_scan_store_same( 'conflict', $touch_retry['reason_code'], 'the earlier-page unchanged retry is a conflict' );

// A terminal session holding a stale source key from an older store does not block the next scan and is repaired.
$stale_key_now = '2026-12-21 14:00:00';
$stale_key_uuid = 0;
$stale_key_db = new Source_Scan_Store_Fake_WPDB();
$stale_key_db->seed_source( $source_uuid );
$stale_key_store = new Free_Library_Source_Scan_Store(
	$stale_key_db,
	'wp_',
	$schema_ready,
	static function () use ( &$stale_key_uuid ) {
		++$stale_key_uuid;
		return sprintf( '99999999-9999-4999-8999-%012x', $stale_key_uuid );
	},
	static function () use ( &$stale_key_now ) {
		return $stale_key_now;
	}
);
$stale_key_old_ref  = 'scan_v1_stale_key_old';
$stale_key_old      = $stale_key_store->create_session( $create_request( $stale_key_old_ref ) );
$stale_key_old_page = $stale_key_store->apply_discovery_page( $discovery_page( $stale_key_old_ref, 1, $stale_key_old['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/stale-key-old.pdf' ) ), array() ) );
source_scan_store_same( 'ok', $stale_key_old_page['state'], 'the old store scan activates' );
$stale_key_old_id = $stale_key_db->session_id( $stale_key_old_ref );
$stale_key_db->sessions[ $stale_key_old_id ]['lifecycle_state'] = 'completed';
$stale_key_db->sessions[ $stale_key_old_id ]['completed_at']    = '2026-12-21 14:00:01';
$stale_key_db->sessions[ $stale_key_old_id ]['updated_at']      = '2026-12-21 14:00:01';
$stale_key_db->sessions[ $stale_key_old_id ]['revision']        = 3;
source_scan_store_same( 1, (int) $stale_key_db->sessions[ $stale_key_old_id ]['active_source_id'], 'the simulated older store completion left the key set' );
$stale_key_now = '2026-12-21 14:00:02';
$stale_key_new_ref  = 'scan_v1_stale_key_new';
$stale_key_new      = $stale_key_store->create_session( $create_request( $stale_key_new_ref ) );
$stale_key_db->write_log = array();
$stale_key_new_page = $stale_key_store->apply_discovery_page( $discovery_page( $stale_key_new_ref, 1, $stale_key_new['session']['cursor_fingerprint'], $counts_zero, $done_cursor, array( $observation( 'books/stale-key-new.pdf' ) ), array() ) );
source_scan_store_same( 'ok', $stale_key_new_page['state'], 'a completed session with a stale key does not block the next scan' );
source_scan_store_same( null, $stale_key_db->sessions[ $stale_key_old_id ]['active_source_id'], 'the stale key on the completed session is cleared' );
source_scan_store_same( 1, (int) $stale_key_db->sessions[ $stale_key_db->session_id( $stale_key_new_ref ) ]['active_source_id'], 'the next scan holds the source claim' );
// The repair precedes the one CAS: a failed CAS may have ended the transaction, so nothing may follow it.
$stale_key_release = array_search( 'session_claim_release', $stale_key_db->write_log, true );
$stale_key_cas     = array_keys( $stale_key_db->write_log, 'session_page_cas', true );
source_scan_store_assert( false !== $stale_key_release && 1 === count( $stale_key_cas ) && $stale_key_release < $stale_key_cas[0], 'the stale key is released before the one page CAS, never as a retry after it' );

fwrite( STDOUT, "Stateful source scan store contract tests passed.\n" );
