<?php
/**
 * Stateful contract coverage for the private ordered source-scan spool store.
 *
 * The fake recognises only the production store's prepared SQL and snapshots
 * all owned rows at START TRANSACTION.  It intentionally does not provide a
 * generic SQL interpreter, so tests fail when the store drifts into an
 * unreviewed query shape.
 */
define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
define( 'ARRAY_A', 'ARRAY_A' );

function source_scan_spool_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function source_scan_spool_same( $expected, $actual, string $message ): void {
	source_scan_spool_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

final class Source_Scan_Spool_Fake_WPDB {
	/**
	 * Whether WordPress database errors are currently suppressed.
	 *
	 * @var bool
	 */
	public bool $suppress_errors = false;

	public $prefix = 'wp_';
	public $last_error = '';
	public $sources = array();
	public $sessions = array();
	public $spools = array();
	public $entries = array();
	public $write_count = 0;
	public $in_transaction = false;
	public $fail_commit = false;
	public $commit_mode = null;
	public $rollback_mode = null;
	public $rollback_count = 0;
	public $transaction_start_count = 0;
		public $fail_next_write = null;
		public $fail_next_read = null;

	private $snapshot = null;
	private $prepared = array();
	private $counter = 0;
	private $next_spool_id = 1;
	private $next_entry_id = 1;
	private $savepoint = false;

	public function suppress_errors( $suppress = true ): bool {
		$previous              = $this->suppress_errors;
		$this->suppress_errors = (bool) $suppress;
		return $previous;
	}
	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$key = '__spool_query_' . ++$this->counter;
		$this->prepared[ $key ] = array( 'query' => $query, 'args' => $args );
		return $key;
	}
	public function query( $query ) {
		if ( 0 === strpos( $query, 'SAVEPOINT free_library_command_guard_' ) ) { $this->savepoint = $this->in_transaction; return 0; }
		if ( 0 === strpos( $query, 'RELEASE SAVEPOINT free_library_command_guard_' ) ) {
			if ( $this->savepoint ) { $this->savepoint = false; return 0; }
			$this->last_error = 'SAVEPOINT does not exist';
			return false;
		}
		if ( 'START TRANSACTION' === $query ) {
			if ( $this->in_transaction ) { $this->last_error = 'transaction already active'; return false; }
			$this->snapshot = array( $this->spools, $this->entries, $this->next_spool_id, $this->next_entry_id );
			$this->in_transaction = true;
			++$this->transaction_start_count;
			return 0;
		}
		if ( 'ROLLBACK AND NO CHAIN NO RELEASE' === $query ) {
			++$this->rollback_count;
			if ( 'throw' === $this->rollback_mode ) { $this->rollback_mode = null; throw new RuntimeException( 'rollback transport failure' ); }
			if ( 'error' === $this->rollback_mode ) { $this->rollback_mode = null; $this->last_error = 'rollback failed'; return false; }
			if ( 'false' === $this->rollback_mode ) { $this->rollback_mode = null; return false; }
			if ( $this->in_transaction && is_array( $this->snapshot ) ) { $this->spools = $this->snapshot[0]; $this->entries = $this->snapshot[1]; $this->next_spool_id = $this->snapshot[2]; $this->next_entry_id = $this->snapshot[3]; }
			$this->snapshot = null; $this->in_transaction = false; return 0;
		}
		if ( 'COMMIT AND NO CHAIN NO RELEASE' === $query ) {
			if ( 'open' === $this->commit_mode ) { $this->commit_mode = null; $this->last_error = 'ambiguous commit'; return false; }
			if ( $this->fail_commit || 'committed' === $this->commit_mode ) { $this->fail_commit = false; $this->commit_mode = null; $this->snapshot = null; $this->in_transaction = false; $this->last_error = 'ambiguous commit'; return false; }
			if ( 'rolled_back' === $this->commit_mode ) { $this->commit_mode = null; if ( is_array( $this->snapshot ) ) { $this->spools = $this->snapshot[0]; $this->entries = $this->snapshot[1]; $this->next_spool_id = $this->snapshot[2]; $this->next_entry_id = $this->snapshot[3]; } $this->snapshot = null; $this->in_transaction = false; $this->last_error = 'ambiguous rollback'; return false; }
			$this->snapshot = null; $this->in_transaction = false; return 0;
		}
		$prepared = $this->prepared[ $query ] ?? null;
		if ( ! is_array( $prepared ) ) { $this->last_error = 'unprepared query'; return false; }
		$sql = $prepared['query']; $args = $prepared['args'];
		$this->last_error = '';
		if ( null !== $this->fail_next_write && false !== strpos( $sql, $this->fail_next_write ) ) { $this->fail_next_write = null; return 0; }
		if ( false !== strpos( $sql, 'INSERT INTO' ) && false !== strpos( $sql, 'source_scan_spools' ) ) {
			$id = $this->next_spool_id++;
			$this->spools[ $id ] = array( 'id' => $id, 'spool_uuid' => $args[0], 'scan_id' => (int) $args[1], 'directory_fingerprint' => $args[2], 'directory_identity_fingerprint' => $args[3], 'producer_kind' => $args[4], 'producer_contract_version' => 1, 'producer_state_fingerprint' => null, 'manifest_fingerprint' => null, 'lifecycle_state' => 'building', 'revision' => 1, 'entry_quota' => (int) $args[6], 'byte_quota' => (int) $args[7], 'expected_entry_count' => null, 'expected_byte_count' => null, 'persisted_entry_count' => 0, 'persisted_byte_count' => 0, 'created_by' => (int) $args[8], 'updated_by' => (int) $args[9], 'created_at' => $args[10], 'updated_at' => $args[11], 'ready_at' => null, 'terminal_at' => null );
			++$this->write_count; return 1;
		}
		if ( false !== strpos( $sql, 'INSERT INTO' ) && false !== strpos( $sql, 'source_scan_spool_entries' ) ) {
			$id = $this->next_entry_id++;
			$this->entries[ $id ] = array( 'id' => $id, 'spool_id' => (int) $args[0], 'ordinal' => (int) $args[1], 'entry_name' => $args[2], 'entry_fingerprint' => $args[3], 'created_at' => $args[4] );
			++$this->write_count; return 1;
		}
		if ( false !== strpos( $sql, 'DELETE FROM' ) && false !== strpos( $sql, 'source_scan_spool_entries' ) ) {
			$count = 0;
			foreach ( $this->entries as $id => $entry ) {
				if ( (int) $entry['spool_id'] === (int) $args[0] && $entry['ordinal'] >= (int) $args[1] && $entry['ordinal'] <= (int) $args[2] ) { unset( $this->entries[ $id ] ); ++$count; }
			}
			++$this->write_count; return $count;
		}
		if ( false !== strpos( $sql, 'UPDATE' ) && false !== strpos( $sql, 'expected_entry_count' ) ) {
			$id = (int) $args[8]; $row = $this->spools[ $id ] ?? null;
			if ( ! is_array( $row ) || $row['revision'] !== (int) $args[9] || 'building' !== $row['lifecycle_state'] ) { return 0; }
			$row['lifecycle_state'] = $args[0]; $row['revision'] = (int) $args[1]; $row['expected_entry_count'] = (int) $args[2]; $row['expected_byte_count'] = (int) $args[3]; $row['manifest_fingerprint'] = $args[4]; $row['producer_state_fingerprint'] = $args[5]; $row['updated_by'] = (int) $args[6]; $row['updated_at'] = $args[7]; $this->spools[ $id ] = $row; ++$this->write_count; return 1;
		}
		if ( false !== strpos( $sql, 'UPDATE' ) && false !== strpos( $sql, 'producer_state_fingerprint = %s' ) && false === strpos( $sql, 'expected_entry_count' ) && false === strpos( $sql, 'lifecycle_state = %s' ) ) {
			$id = (int) $args[6]; $row = $this->spools[ $id ] ?? null;
			if ( ! is_array( $row ) || $row['revision'] !== (int) $args[7] || 'ingesting' !== $row['lifecycle_state'] || $row['persisted_entry_count'] !== (int) $args[8] || $row['persisted_byte_count'] !== (int) $args[9] || $row['producer_state_fingerprint'] !== $args[10] ) { return 0; }
			$row['revision'] = (int) $args[0]; $row['producer_state_fingerprint'] = $args[1]; $row['persisted_entry_count'] = (int) $args[2]; $row['persisted_byte_count'] = (int) $args[3]; $row['updated_by'] = (int) $args[4]; $row['updated_at'] = $args[5]; $this->spools[ $id ] = $row; ++$this->write_count; return 1;
		}
		if ( false !== strpos( $sql, 'UPDATE' ) && false !== strpos( $sql, "lifecycle_state = 'ready'" ) ) {
			$id = (int) $args[4]; $row = $this->spools[ $id ] ?? null;
			if ( ! is_array( $row ) || $row['revision'] !== (int) $args[5] || 'ingesting' !== $row['lifecycle_state'] ) { return 0; }
			$row['lifecycle_state'] = 'ready'; $row['revision'] = (int) $args[0]; $row['ready_at'] = $args[1]; $row['updated_by'] = (int) $args[2]; $row['updated_at'] = $args[3]; $this->spools[ $id ] = $row; ++$this->write_count; return 1;
		}
		if ( false !== strpos( $sql, 'UPDATE' ) && false !== strpos( $sql, "lifecycle_state = 'purging'" ) && false !== strpos( $sql, 'terminal_at' ) ) {
			$id = (int) $args[4]; $row = $this->spools[ $id ] ?? null;
			if ( ! is_array( $row ) || $row['revision'] !== (int) $args[5] || ! in_array( $row['lifecycle_state'], array( 'building', 'ingesting', 'ready' ), true ) ) { return 0; }
			$row['lifecycle_state'] = 'purging'; $row['revision'] = (int) $args[0]; $row['terminal_at'] = $args[1]; $row['updated_by'] = (int) $args[2]; $row['updated_at'] = $args[3]; $this->spools[ $id ] = $row; ++$this->write_count; return 1;
		}
		if ( false !== strpos( $sql, 'UPDATE' ) && false !== strpos( $sql, 'persisted_entry_count = %d' ) ) {
			$id = (int) $args[7]; $row = $this->spools[ $id ] ?? null;
			if ( ! is_array( $row ) || $row['revision'] !== (int) $args[8] || 'purging' !== $row['lifecycle_state'] || $row['persisted_entry_count'] !== (int) $args[9] || $row['persisted_byte_count'] !== (int) $args[10] ) { return 0; }
			$row['lifecycle_state'] = $args[0]; $row['revision'] = (int) $args[1]; $row['producer_state_fingerprint'] = $args[2]; $row['persisted_entry_count'] = (int) $args[3]; $row['persisted_byte_count'] = (int) $args[4]; $row['updated_by'] = (int) $args[5]; $row['updated_at'] = $args[6]; $this->spools[ $id ] = $row; ++$this->write_count; return 1;
		}
		$this->last_error = 'unrecognised write'; return false;
	}
	public function get_row( $query, $output = ARRAY_A ) {
		if ( 'SHOW ERRORS LIMIT 1' === $query ) {
			$this->last_error = '';
			return array( 'Code' => 1305 );
		}
			$prepared = $this->prepared[ $query ] ?? null; if ( ! is_array( $prepared ) ) { $this->last_error = 'unprepared read'; return false; }
			$sql = $prepared['query']; $args = $prepared['args'];
			if ( null !== $this->fail_next_read && false !== strpos( $sql, $this->fail_next_read ) ) { $this->fail_next_read = null; return false; }
			if ( false !== strpos( $sql, 'source_scan_sessions' ) ) {
			$row = null;
			foreach ( $this->sessions as $candidate ) { if ( false !== strpos( $sql, 'scan_ref = %s' ) ? $candidate['scan_ref'] === $args[0] : (int) $candidate['id'] === (int) $args[0] ) { $row = $candidate; break; } }
				$fields = false !== strpos( $sql, 'cursor_state' ) ? array( 'id', 'traversal_contract_version', 'lifecycle_state', 'cursor_state', 'cursor_fingerprint' ) : array( 'id', 'scan_ref', 'source_id', 'source_configuration_generation', 'lifecycle_state' );
				return $row ? array_intersect_key( $row, array_flip( $fields ) ) : null;
			}
		if ( false !== strpos( $sql, 'catalogue_sources' ) ) {
			foreach ( $this->sources as $candidate ) { if ( (int) $candidate['id'] === (int) $args[0] && (int) $candidate['configuration_generation'] === (int) $args[1] && 1 === (int) $candidate['enabled'] ) { return array_intersect_key( $candidate, array_flip( array( 'id', 'source_uuid', 'configuration_generation', 'enabled' ) ) ); } }
			return null;
		}
		if ( false !== strpos( $sql, 'source_scan_spools' ) ) {
			foreach ( $this->spools as $candidate ) { $match = false !== strpos( $sql, 'spool_uuid = %s' ) ? $candidate['spool_uuid'] === $args[0] : (int) $candidate['scan_id'] === (int) $args[0] && $candidate['directory_fingerprint'] === $args[1]; if ( $match ) { return $candidate; } }
			return null;
		}
		if ( false !== strpos( $sql, 'source_scan_spool_entries' ) ) { foreach ( $this->entries as $candidate ) { if ( (int) $candidate['spool_id'] === (int) $args[0] && (int) $candidate['ordinal'] === (int) $args[1] ) { return array_intersect_key( $candidate, array_flip( array( 'ordinal', 'entry_name', 'entry_fingerprint' ) ) ); } } return null; }
		$this->last_error = 'unrecognised read'; return false;
	}
	public function get_results( $query, $output = ARRAY_A ) {
			$prepared = $this->prepared[ $query ] ?? null; if ( ! is_array( $prepared ) ) { $this->last_error = 'unprepared read'; return false; }
			$sql = $prepared['query']; $args = $prepared['args'];
			if ( null !== $this->fail_next_read && false !== strpos( $sql, $this->fail_next_read ) ) { $this->fail_next_read = null; return false; }
			if ( false === strpos( $sql, 'source_scan_spool_entries' ) ) { $this->last_error = 'unrecognised results'; return false; }
		$rows = array(); foreach ( $this->entries as $candidate ) { $matches = false !== strpos( $sql, 'ordinal >= %d' ) ? ( (int) $candidate['spool_id'] === (int) $args[0] && (int) $candidate['ordinal'] >= (int) $args[1] && (int) $candidate['ordinal'] <= (int) $args[2] ) : ( (int) $candidate['spool_id'] === (int) $args[0] && (int) $candidate['ordinal'] > (int) $args[1] ); if ( $matches ) { $rows[] = array_intersect_key( $candidate, array_flip( array( 'ordinal', 'entry_name', 'entry_fingerprint' ) ) ); } }
		usort( $rows, static function ( $left, $right ) { return $left['ordinal'] <=> $right['ordinal']; } ); return array_slice( $rows, 0, false !== strpos( $sql, 'ordinal >= %d' ) ? (int) $args[3] : (int) $args[2] );
	}
}

require_once __DIR__ . '/../free-library/includes/core/class-free-library-source-canonical-json.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-source-scan-spool-store.php';

$wpdb = new Source_Scan_Spool_Fake_WPDB();
$wpdb->sources[ 2 ] = array( 'id' => 2, 'source_uuid' => '22222222-2222-4222-8222-222222222222', 'configuration_generation' => 3, 'enabled' => 1 );
$wpdb->sessions[ 7 ] = array( 'id' => 7, 'scan_ref' => 'scan_v1_abcdefgh', 'source_id' => 2, 'source_configuration_generation' => 3, 'traversal_contract_version' => 1, 'lifecycle_state' => 'active', 'cursor_state' => '{}', 'cursor_fingerprint' => str_repeat( '0', 64 ) );
$verifier = static function () { return array( 'verified' => true, 'phase' => 'verify', 'schema_version' => 12, 'target_schema_version' => 12, 'status' => 'verified', 'phase_state' => 'verified', 'schema_state' => 'ready', 'marker_state' => 'valid', 'marker_status' => 'ready', 'marker_schema_version' => 12, 'writes' => array( 'tables' => array(), 'options' => array() ), 'errors' => array() ); };
$uuid_values = array( '11111111-1111-4111-8111-111111111111', '22222222-2222-4222-8222-222222222222', '33333333-3333-4333-8333-333333333333', '44444444-4444-4444-8444-444444444444', '55555555-5555-4555-8555-555555555555' ); $uuid_factory = static function () use ( &$uuid_values ) { return array_shift( $uuid_values ); };
$store         = new Free_Library_Source_Scan_Spool_Store( $wpdb, 'wp_', $verifier, $uuid_factory, static function () { return '2026-08-25 12:00:00'; } );
$fp            = static function ( $text ) { return hash( 'sha256', $text ); };
$set_v3_cursor = static function ( array $cursor, string $lifecycle = 'active' ) use ( $wpdb ): void {
	$encoded = Free_Library_Source_Canonical_JSON::encode( $cursor );
	source_scan_spool_assert( 'accepted' === ( $encoded['state'] ?? null ), 'cursor-v3 terminalization fixture must be canonical' );
	$wpdb->sessions[7]['traversal_contract_version'] = 3;
	$wpdb->sessions[7]['lifecycle_state'] = $lifecycle;
	$wpdb->sessions[7]['cursor_state'] = $encoded['payload'];
	$wpdb->sessions[7]['cursor_fingerprint'] = $encoded['fingerprint'];
};
$create        = array( 'schema_version' => 1, 'scan_ref' => 'scan_v1_abcdefgh', 'directory_fingerprint' => $fp( 'directory' ), 'directory_identity_fingerprint' => $fp( 'identity' ), 'producer_kind' => 'linux', 'producer_contract_version' => 1, 'entry_quota' => 10, 'byte_quota' => 100, 'actor_id' => 9 );
require_once __DIR__ . '/fixtures/migration/source-scan-spool-probe-faults.php';
try {
	free_library_source_scan_spool_probe_faults( $wpdb, $verifier, $create );
} catch ( Throwable $exception ) {
	source_scan_spool_assert( false, $exception->getMessage() );
}
$not_ready_store = new Free_Library_Source_Scan_Spool_Store( $wpdb, 'wp_', static function () { return array(); }, static function () { return '11111111-1111-4111-8111-111111111111'; }, static function () { return '2026-08-25 12:00:00'; } );
source_scan_spool_same( 'not_ready', $not_ready_store->create( $create )['reason_code'], 'schema readiness is a write gate' );
$bad_clock_store = new Free_Library_Source_Scan_Spool_Store( $wpdb, 'wp_', $verifier, static function () { return '11111111-1111-4111-8111-111111111111'; }, static function () { return 'not-a-clock'; } );
source_scan_spool_same( 'transient_failure', $bad_clock_store->create( $create )['reason_code'], 'invalid UTC clock fails closed' );
$bad_uuid_store = new Free_Library_Source_Scan_Spool_Store( $wpdb, 'wp_', $verifier, static function () { return 'not-a-uuid'; }, static function () { return '2026-08-25 12:00:00'; } );
source_scan_spool_same( 'transient_failure', $bad_uuid_store->create( $create )['reason_code'], 'invalid UUID factory fails closed' );
$writes_before_create_fault = $wpdb->write_count;
$wpdb->fail_next_read = 'source_scan_sessions';
$create_session_read_fault = $store->create( $create );
source_scan_spool_assert( 'unavailable' === $create_session_read_fault['state'] && 'transient_failure' === $create_session_read_fault['reason_code'] && $writes_before_create_fault === $wpdb->write_count && null === $wpdb->fail_next_read, 'create preserves a one-shot session read fault without writing' );
$source_read_fault_create = $create;
$source_read_fault_create['directory_fingerprint'] = $fp( 'source-read-fault-directory' );
$source_read_fault_create['directory_identity_fingerprint'] = $fp( 'source-read-fault-identity' );
$writes_before_source_fault = $wpdb->write_count;
$wpdb->fail_next_read = 'catalogue_sources';
$create_source_read_fault = $store->create( $source_read_fault_create );
source_scan_spool_assert( 'unavailable' === $create_source_read_fault['state'] && 'transient_failure' === $create_source_read_fault['reason_code'] && $writes_before_source_fault === $wpdb->write_count && null === $wpdb->fail_next_read, 'create preserves a one-shot source read fault without writing' );
$wpdb->in_transaction = true;
source_scan_spool_same( 'transient_failure', $store->create( $create )['reason_code'], 'nested transaction is rejected' );
$wpdb->in_transaction = false;
$created = $store->create( $create );
source_scan_spool_assert( 'ok' === $created['state'] && 'accepted' === $created['reason_code'] && null === $created['page'], 'create returns the exact success envelope' );
$ref = $created['spool']['spool_ref'];
source_scan_spool_same( $created, $store->create( $create ), 'matching create is idempotent' );
$invalid = $create; $invalid['producer_kind'] = "bad kind"; source_scan_spool_same( 'invalid_request', $store->create( $invalid )['reason_code'], 'invalid producer kind is rejected before I/O' );
$prepare_base = array( 'domain' => 'free-library/source-scan-spool-manifest/v1', 'spool_uuid' => substr( $ref, 9 ), 'scan_id' => 7, 'directory_fingerprint' => $create['directory_fingerprint'], 'directory_identity_fingerprint' => $create['directory_identity_fingerprint'], 'producer_kind' => 'linux', 'producer_contract_version' => 1, 'entry_quota' => 10, 'byte_quota' => 100, 'expected_entry_count' => 3, 'expected_byte_count' => 4 );
$prepare_base_fp = Free_Library_Source_Canonical_JSON::encode( $prepare_base )['fingerprint'];
$prepare_initial = hash( 'sha256', Free_Library_Source_Scan_Spool_Store::INITIAL_SEQUENCE_DOMAIN . "\0" . $prepare_base_fp );
$prepare_request = array( 'schema_version' => 1, 'spool_ref' => $ref, 'revision' => 1, 'expected_entry_count' => 3, 'expected_byte_count' => 4 );
$prepare_before = $wpdb->spools[1];
$prepare_writes = $wpdb->write_count;
$prepared = $store->prepare_manifest( $prepare_request );
source_scan_spool_assert( array( 'schema_version', 'state', 'spool', 'page', 'manifest_seed', 'reason_code' ) === array_keys( $prepared ) && 'ok' === $prepared['state'] && 'accepted' === $prepared['reason_code'] && $created['spool'] === $prepared['spool'] && null === $prepared['page'] && array( 'initial_sequence_fingerprint' => $prepare_initial, 'expected_entry_count' => 3, 'expected_byte_count' => 4 ) === $prepared['manifest_seed'], 'prepare_manifest preserves the exact store envelope with the independently reconstructable initial seed and feasible totals' );
source_scan_spool_assert( $prepare_before === $wpdb->spools[1] && $prepare_writes === $wpdb->write_count && false === strpos( serialize( $prepared ), 'scan_id' ) && false === strpos( serialize( $prepared ), 'entry_name' ), 'prepare_manifest is a strict zero-write redacted operation' );
$prepare_bad = $prepare_request; $prepare_bad['expected_byte_count'] = 1; $prepare_bad_result = $store->prepare_manifest( $prepare_bad ); source_scan_spool_assert( 'invalid_request' === $prepare_bad_result['reason_code'] && array( 'schema_version', 'state', 'spool', 'page', 'reason_code' ) === array_keys( $prepare_bad_result ) && ! array_key_exists( 'manifest_seed', $prepare_bad_result ), 'prepare_manifest rejects an infeasible non-zero count/byte pair without a seed' );
$prepare_malformed = $prepare_request; $prepare_malformed['unexpected'] = true; source_scan_spool_same( 'invalid_request', $store->prepare_manifest( $prepare_malformed )['reason_code'], 'prepare_manifest rejects an unexpected request field before I/O' );
$prepare_over_quota = $prepare_request; $prepare_over_quota['expected_entry_count'] = 11; $prepare_over_quota['expected_byte_count'] = 11; source_scan_spool_same( 'quota_exceeded', $store->prepare_manifest( $prepare_over_quota )['reason_code'], 'prepare_manifest enforces immutable spool quotas without writing' );
$prepare_wrong_revision = $prepare_request; $prepare_wrong_revision['revision'] = 2; source_scan_spool_same( 'conflict', $store->prepare_manifest( $prepare_wrong_revision )['reason_code'], 'prepare_manifest rejects a stale building revision' );
$prepare_missing = $prepare_request; $prepare_missing['spool_ref'] = 'spool_v1_99999999-9999-4999-8999-999999999999'; source_scan_spool_same( 'not_found', $store->prepare_manifest( $prepare_missing )['reason_code'], 'prepare_manifest distinguishes a missing spool' );
$prepare_spool_fault_writes = $wpdb->write_count; $wpdb->fail_next_read = 'source_scan_spools'; $prepare_spool_fault = $store->prepare_manifest( $prepare_request ); source_scan_spool_assert( 'unavailable' === $prepare_spool_fault['state'] && 'transient_failure' === $prepare_spool_fault['reason_code'] && $prepare_spool_fault_writes === $wpdb->write_count && null === $wpdb->fail_next_read, 'prepare_manifest fails closed on spool read uncertainty without writing' );
$prepare_fault_writes = $wpdb->write_count; $wpdb->fail_next_read = 'source_scan_sessions'; $prepare_fault = $store->prepare_manifest( $prepare_request ); source_scan_spool_assert( 'unavailable' === $prepare_fault['state'] && 'transient_failure' === $prepare_fault['reason_code'] && $prepare_fault_writes === $wpdb->write_count && null === $wpdb->fail_next_read, 'prepare_manifest fails closed on authority read uncertainty without writing' );
$prepare_session_drift_writes = $wpdb->write_count; $wpdb->sessions[7]['lifecycle_state'] = 'completed'; $prepare_session_drift = $store->prepare_manifest( $prepare_request ); source_scan_spool_assert( 'conflict' === $prepare_session_drift['reason_code'] && $prepare_session_drift_writes === $wpdb->write_count, 'prepare_manifest fails closed on scan-session drift without writing' ); $wpdb->sessions[7]['lifecycle_state'] = 'active';
$prepare_source_drift_writes = $wpdb->write_count; $wpdb->sources[2]['configuration_generation'] = 4; $prepare_source_drift = $store->prepare_manifest( $prepare_request ); source_scan_spool_assert( 'conflict' === $prepare_source_drift['reason_code'] && $prepare_source_drift_writes === $wpdb->write_count, 'prepare_manifest fails closed on source-generation drift without writing' ); $wpdb->sources[2]['configuration_generation'] = 3;
$zero_create = $create; $zero_create['directory_fingerprint'] = $fp( 'zero-directory' ); $zero_create['directory_identity_fingerprint'] = $fp( 'zero-identity' ); $zero_create['entry_quota'] = 1; $zero_create['byte_quota'] = 1;
$zero_created = $store->create( $zero_create ); source_scan_spool_assert( 'ok' === $zero_created['state'], 'zero-entry spool can be created' ); $zero_ref = $zero_created['spool']['spool_ref'];
$zero_base = array( 'domain' => 'free-library/source-scan-spool-manifest/v1', 'spool_uuid' => substr( $zero_ref, 9 ), 'scan_id' => 7, 'directory_fingerprint' => $zero_create['directory_fingerprint'], 'directory_identity_fingerprint' => $zero_create['directory_identity_fingerprint'], 'producer_kind' => 'linux', 'producer_contract_version' => 1, 'entry_quota' => 1, 'byte_quota' => 1, 'expected_entry_count' => 0, 'expected_byte_count' => 0 );
$zero_prepare = $store->prepare_manifest( array( 'schema_version' => 1, 'spool_ref' => $zero_ref, 'revision' => 1, 'expected_entry_count' => 0, 'expected_byte_count' => 0 ) );
$zero_prepare_base_fp = Free_Library_Source_Canonical_JSON::encode( $zero_base )['fingerprint'];
source_scan_spool_assert( 'ok' === $zero_prepare['state'] && hash( 'sha256', Free_Library_Source_Scan_Spool_Store::INITIAL_SEQUENCE_DOMAIN . "\0" . $zero_prepare_base_fp ) === $zero_prepare['manifest_seed']['initial_sequence_fingerprint'] && 0 === $zero_prepare['manifest_seed']['expected_entry_count'] && 0 === $zero_prepare['manifest_seed']['expected_byte_count'], 'prepare_manifest accepts and seeds the consistent zero-entry pair' );
$zero_base_fp = Free_Library_Source_Canonical_JSON::encode( $zero_base )['fingerprint']; $zero_initial = hash( 'sha256', 'free-library/source-scan-spool-sequence-initial/v1' . "\0" . $zero_base_fp ); $zero_manifest_base = $zero_base; $zero_manifest_base['final_sequence_fingerprint'] = $zero_initial; $zero_manifest = Free_Library_Source_Canonical_JSON::encode( $zero_manifest_base )['fingerprint'];
$zero_declared = $store->declare_manifest( array( 'schema_version' => 1, 'spool_ref' => $zero_ref, 'revision' => 1, 'expected_entry_count' => 0, 'expected_byte_count' => 0, 'final_sequence_fingerprint' => $zero_initial, 'actor_id' => 9 ) ); source_scan_spool_assert( 'ok' === $zero_declared['state'], 'zero-entry manifest is accepted' );
$zero_ready = $store->mark_ready( array( 'schema_version' => 1, 'spool_ref' => $zero_ref, 'revision' => 2, 'manifest_fingerprint' => $zero_manifest, 'final_sequence_fingerprint' => $zero_initial, 'actor_id' => 9 ) ); source_scan_spool_assert( 'ok' === $zero_ready['state'] && 'ready' === $zero_ready['spool']['lifecycle_state'], 'zero-entry spool can become ready' );

$base = array( 'domain' => 'free-library/source-scan-spool-manifest/v1', 'spool_uuid' => substr( $ref, 9 ), 'scan_id' => 7, 'directory_fingerprint' => $create['directory_fingerprint'], 'directory_identity_fingerprint' => $create['directory_identity_fingerprint'], 'producer_kind' => 'linux', 'producer_contract_version' => 1, 'entry_quota' => 10, 'byte_quota' => 100, 'expected_entry_count' => 3, 'expected_byte_count' => 4 );
$encoded = Free_Library_Source_Canonical_JSON::encode( $base ); $initial = hash( 'sha256', 'free-library/source-scan-spool-sequence-initial/v1' . "\0" . $encoded['fingerprint'] );
$over_quota = $store->declare_manifest( array( 'schema_version' => 1, 'spool_ref' => $ref, 'revision' => 1, 'expected_entry_count' => 11, 'expected_byte_count' => 101, 'final_sequence_fingerprint' => $initial, 'actor_id' => 9 ) ); source_scan_spool_same( 'quota_exceeded', $over_quota['reason_code'], 'manifest quotas are enforced before mutation' );
$manifest_before_shape_faults = $wpdb->spools[1]; $writes_before_shape_faults = $wpdb->write_count;
foreach ( array( array( 0, 1 ), array( 1, 0 ) ) as $invalid_shape ) { $invalid_manifest = $store->declare_manifest( array( 'schema_version' => 1, 'spool_ref' => $ref, 'revision' => 1, 'expected_entry_count' => $invalid_shape[0], 'expected_byte_count' => $invalid_shape[1], 'final_sequence_fingerprint' => $initial, 'actor_id' => 9 ) ); source_scan_spool_same( 'invalid_request', $invalid_manifest['reason_code'], 'manifest count/byte feasibility rejects an invalid pair before I/O' ); }
source_scan_spool_assert( $manifest_before_shape_faults === $wpdb->spools[1] && $writes_before_shape_faults === $wpdb->write_count, 'invalid manifest feasibility pairs do not write or advance revision' );
$overflow_append = $store->append_ordered_batch( array( 'schema_version' => 1, 'spool_ref' => $ref, 'revision' => 1, 'manifest_fingerprint' => $fp( 'not-current' ), 'persisted_entry_count' => Free_Library_Source_Scan_Spool_Store::MAX_COUNT, 'persisted_byte_count' => Free_Library_Source_Scan_Spool_Store::MAX_COUNT, 'sequence_fingerprint' => $initial, 'entries' => array( array( 'ordinal' => 1, 'entry_name' => 'x', 'entry_fingerprint' => hash( 'sha256', 'free-library/source-scan-spool-entry/v1' . "\0" . substr( $ref, 9 ) . "\0" . '1' . "\0x" ) ) ), 'actor_id' => 9 ) ); source_scan_spool_same( 'quota_exceeded', $overflow_append['reason_code'], 'overflowing persisted preconditions cannot mutate a spool' );
$names = array( "\x01", "\xff", "\xff\xff" ); $entries = array(); $sequence = $initial; foreach ( $names as $index => $name ) { $fingerprint = hash( 'sha256', 'free-library/source-scan-spool-entry/v1' . "\0" . substr( $ref, 9 ) . "\0" . strlen( $name ) . "\0" . $name ); $entries[] = array( 'ordinal' => $index + 1, 'entry_name' => $name, 'entry_fingerprint' => $fingerprint ); }
$sequence = hash( 'sha256', 'free-library/source-scan-spool-sequence/v1' . "\0" . '1' . "\0" . $sequence . "\0" . $entries[0]['entry_fingerprint'] ); $sequence = hash( 'sha256', 'free-library/source-scan-spool-sequence/v1' . "\0" . '2' . "\0" . $sequence . "\0" . $entries[1]['entry_fingerprint'] ); $sequence = hash( 'sha256', 'free-library/source-scan-spool-sequence/v1' . "\0" . '3' . "\0" . $sequence . "\0" . $entries[2]['entry_fingerprint'] );
$manifest_base = $base; $manifest_base['final_sequence_fingerprint'] = $sequence; $manifest = Free_Library_Source_Canonical_JSON::encode( $manifest_base )['fingerprint'];
$declared = $store->declare_manifest( array( 'schema_version' => 1, 'spool_ref' => $ref, 'revision' => 1, 'expected_entry_count' => 3, 'expected_byte_count' => 4, 'final_sequence_fingerprint' => $sequence, 'actor_id' => 9 ) );
source_scan_spool_assert( 'ok' === $declared['state'] && $manifest === $declared['spool']['manifest_fingerprint'], 'manifest declaration is circularity-free and records the derived fingerprint' );
$declared_replay = $store->declare_manifest( array( 'schema_version' => 1, 'spool_ref' => $ref, 'revision' => 1, 'expected_entry_count' => 3, 'expected_byte_count' => 4, 'final_sequence_fingerprint' => $sequence, 'actor_id' => 9 ) ); source_scan_spool_same( $declared, $declared_replay, 'manifest declaration replays exactly' );
$first_entries = array_slice( $entries, 0, 2 ); $seq_first = hash( 'sha256', 'free-library/source-scan-spool-sequence/v1' . "\0" . '1' . "\0" . $initial . "\0" . $first_entries[0]['entry_fingerprint'] ); $seq_first = hash( 'sha256', 'free-library/source-scan-spool-sequence/v1' . "\0" . '2' . "\0" . $seq_first . "\0" . $first_entries[1]['entry_fingerprint'] );
$before_cas_loss = $wpdb->spools[1]; $wpdb->fail_next_write = 'producer_state_fingerprint = %s'; $cas_loss = $store->append_ordered_batch( array( 'schema_version' => 1, 'spool_ref' => $ref, 'revision' => 2, 'manifest_fingerprint' => $manifest, 'persisted_entry_count' => 0, 'persisted_byte_count' => 0, 'sequence_fingerprint' => $initial, 'entries' => $first_entries, 'actor_id' => 9 ) ); source_scan_spool_assert( 'conflict' === $cas_loss['reason_code'] && $before_cas_loss === $wpdb->spools[1] && array() === $wpdb->entries, 'append CAS loss rolls back both inserted rows and header' );
$appended = $store->append_ordered_batch( array( 'schema_version' => 1, 'spool_ref' => $ref, 'revision' => 2, 'manifest_fingerprint' => $manifest, 'persisted_entry_count' => 0, 'persisted_byte_count' => 0, 'sequence_fingerprint' => $initial, 'entries' => $first_entries, 'actor_id' => 9 ) ); source_scan_spool_assert( 'ok' === $appended['state'] && $seq_first === $appended['spool']['sequence_fingerprint'], 'ordered append persists the binary-safe chain' );
$saved_entry_name = $wpdb->entries[1]['entry_name']; $wpdb->entries[1]['entry_name'] = "\x02"; source_scan_spool_same( 'conflict', $store->append_ordered_batch( array( 'schema_version' => 1, 'spool_ref' => $ref, 'revision' => 2, 'manifest_fingerprint' => $manifest, 'persisted_entry_count' => 0, 'persisted_byte_count' => 0, 'sequence_fingerprint' => $initial, 'entries' => $first_entries, 'actor_id' => 9 ) )['reason_code'], 'append replay rejects altered stored rows' ); $wpdb->entries[1]['entry_name'] = $saved_entry_name;
$gap_entry = $entries[2]; $gap_entry['ordinal'] = 4; source_scan_spool_same( 'conflict', $store->append_ordered_batch( array( 'schema_version' => 1, 'spool_ref' => $ref, 'revision' => 3, 'manifest_fingerprint' => $manifest, 'persisted_entry_count' => 2, 'persisted_byte_count' => 2, 'sequence_fingerprint' => $seq_first, 'entries' => array( $gap_entry ), 'actor_id' => 9 ) )['reason_code'], 'cross-batch gaps are rejected' );
$order_entry = $entries[2]; $order_entry['entry_name'] = '!'; $order_entry['entry_fingerprint'] = hash( 'sha256', 'free-library/source-scan-spool-entry/v1' . "\0" . substr( $ref, 9 ) . "\0" . '1' . "\0!" ); source_scan_spool_same( 'conflict', $store->append_ordered_batch( array( 'schema_version' => 1, 'spool_ref' => $ref, 'revision' => 3, 'manifest_fingerprint' => $manifest, 'persisted_entry_count' => 2, 'persisted_byte_count' => 2, 'sequence_fingerprint' => $seq_first, 'entries' => array( $order_entry ), 'actor_id' => 9 ) )['reason_code'], 'cross-batch bytewise name order is enforced' );
source_scan_spool_same( $appended, $store->append_ordered_batch( array( 'schema_version' => 1, 'spool_ref' => $ref, 'revision' => 2, 'manifest_fingerprint' => $manifest, 'persisted_entry_count' => 0, 'persisted_byte_count' => 0, 'sequence_fingerprint' => $initial, 'entries' => $first_entries, 'actor_id' => 9 ) ), 'ordered append replay is exact' );
$last = array( $entries[2] ); $second_append_request = array( 'schema_version' => 1, 'spool_ref' => $ref, 'revision' => 3, 'manifest_fingerprint' => $manifest, 'persisted_entry_count' => 2, 'persisted_byte_count' => 2, 'sequence_fingerprint' => $seq_first, 'entries' => $last, 'actor_id' => 9 ); $wpdb->commit_mode = 'rolled_back'; source_scan_spool_same( 'transient_failure', $store->append_ordered_batch( $second_append_request )['reason_code'], 'rolled-back ambiguous append is not accepted' ); source_scan_spool_assert( 2 === $wpdb->spools[1]['persisted_entry_count'] && 2 === count( $wpdb->entries ), 'rolled-back ambiguous append leaves no partial write' ); $wpdb->commit_mode = 'committed'; $appended_last = $store->append_ordered_batch( $second_append_request ); source_scan_spool_assert( 'ok' === $appended_last['state'], 'committed ambiguous append is accepted after exact reread' );
$ready_request = array( 'schema_version' => 1, 'spool_ref' => $ref, 'revision' => 4, 'manifest_fingerprint' => $manifest, 'final_sequence_fingerprint' => $sequence, 'actor_id' => 9 );
$writes_before_authority_fault = $wpdb->write_count;
$wpdb->fail_next_read = 'source_scan_sessions';
$authority_read_fault = $store->mark_ready( $ready_request );
source_scan_spool_assert( 'unavailable' === $authority_read_fault['state'] && 'transient_failure' === $authority_read_fault['reason_code'] && $writes_before_authority_fault === $wpdb->write_count && null === $wpdb->fail_next_read, 'authority read fault fails closed without writing' );
$ready = $store->mark_ready( $ready_request ); source_scan_spool_assert( 'ok' === $ready['state'] && 'ready' === $ready['spool']['lifecycle_state'], 'ready requires exact final chain and counts' );
$page = $store->load_page( array( 'schema_version' => 1, 'spool_ref' => $ref, 'revision' => 5, 'manifest_fingerprint' => $manifest, 'after_ordinal' => 0, 'limit' => 2 ) ); source_scan_spool_assert( 'ok' === $page['state'] && 2 === count( $page['page']['entries'] ) && "\xff" === $page['page']['entries'][1]['entry_name'], 'page returns private byte-preserving ordered entries' );
$writes_before_page_fault = $wpdb->write_count;
$wpdb->fail_next_read = 'catalogue_sources';
$page_read_fault = $store->load_page( array( 'schema_version' => 1, 'spool_ref' => $ref, 'revision' => 5, 'manifest_fingerprint' => $manifest, 'after_ordinal' => 0, 'limit' => 2 ) );
source_scan_spool_assert( 'unavailable' === $page_read_fault['state'] && 'transient_failure' === $page_read_fault['reason_code'] && null === $page_read_fault['page'] && $writes_before_page_fault === $wpdb->write_count && null === $wpdb->fail_next_read, 'page authority read fault fails closed without writing' );
$saved_page_entry_name = $wpdb->entries[1]['entry_name'];
$wpdb->entries[1]['entry_name'] = "\x02";
$altered_page_name = $store->load_page( array( 'schema_version' => 1, 'spool_ref' => $ref, 'revision' => 5, 'manifest_fingerprint' => $manifest, 'after_ordinal' => 0, 'limit' => 2 ) );
source_scan_spool_assert( 'unavailable' === $altered_page_name['state'] && 'transient_failure' === $altered_page_name['reason_code'] && null === $altered_page_name['page'], 'page rejects a stored name whose entry fingerprint no longer matches' );
$wpdb->entries[1]['entry_name'] = $saved_page_entry_name;
$saved_page_entry_fingerprint = $wpdb->entries[1]['entry_fingerprint'];
$wpdb->entries[1]['entry_fingerprint'] = hash( 'sha256', 'altered-page-fingerprint' );
$altered_page_fingerprint = $store->load_page( array( 'schema_version' => 1, 'spool_ref' => $ref, 'revision' => 5, 'manifest_fingerprint' => $manifest, 'after_ordinal' => 0, 'limit' => 2 ) );
source_scan_spool_assert( 'unavailable' === $altered_page_fingerprint['state'] && 'transient_failure' === $altered_page_fingerprint['reason_code'] && null === $altered_page_fingerprint['page'], 'page rejects a stored fingerprint whose entry bytes no longer authenticate' );
$wpdb->entries[1]['entry_fingerprint'] = $saved_page_entry_fingerprint;
$wpdb->sessions[7]['lifecycle_state'] = 'completed'; source_scan_spool_same( 'conflict', $store->load_page( array( 'schema_version' => 1, 'spool_ref' => $ref, 'revision' => 5, 'manifest_fingerprint' => $manifest, 'after_ordinal' => 0, 'limit' => 1 ) )['reason_code'], 'source drift fails closed on page reads' ); $wpdb->sessions[7]['lifecycle_state'] = 'active';
$terminal_request = array( 'schema_version' => 1, 'spool_ref' => $ref, 'revision' => 5, 'actor_id' => 9 );
$v3_unbound_cursor = array( 'schema_version' => 3, 'ordering' => 'bytewise-v1', 'directory_locator' => null, 'spool_ref' => null, 'spool_revision' => null, 'manifest_fingerprint' => null, 'expected_entry_count' => null, 'expected_byte_count' => null, 'after_ordinal' => 0, 'complete' => false );
$terminal_pin_writes = $wpdb->write_count;
$set_v3_cursor( $v3_unbound_cursor, 'prepared' );
source_scan_spool_same( 'conflict', $store->terminalize( $terminal_request )['reason_code'], 'a prepared unbound cursor-v3 session pins every owned ready-spool candidate' );
$set_v3_cursor( $v3_unbound_cursor );
source_scan_spool_same( 'conflict', $store->terminalize( $terminal_request )['reason_code'], 'an active unbound cursor-v3 session pins every owned ready-spool candidate' );
$v3_same_cursor = array( 'schema_version' => 3, 'ordering' => 'bytewise-v1', 'directory_locator' => null, 'spool_ref' => $ref, 'spool_revision' => 5, 'manifest_fingerprint' => $manifest, 'expected_entry_count' => 3, 'expected_byte_count' => 4, 'after_ordinal' => 2, 'complete' => false );
$set_v3_cursor( $v3_same_cursor );
source_scan_spool_same( 'conflict', $store->terminalize( $terminal_request )['reason_code'], 'an active cursor-v3 session pins its bound incomplete ready spool' );
$v3_same_cursor['after_ordinal'] = 3;
$v3_same_cursor['complete'] = true;
$set_v3_cursor( $v3_same_cursor );
source_scan_spool_same( 'conflict', $store->terminalize( $terminal_request )['reason_code'], 'a complete cursor-v3 cursor still pins its ready spool before separate session completion' );
$wpdb->sessions[7]['cursor_state'] = '{}';
$wpdb->sessions[7]['cursor_fingerprint'] = hash( 'sha256', '{}' );
$malformed_pin = $store->terminalize( $terminal_request );
source_scan_spool_assert( 'unavailable' === $malformed_pin['state'] && 'transient_failure' === $malformed_pin['reason_code'], 'malformed active cursor-v3 state cannot release a ready spool' );
source_scan_spool_same( $terminal_pin_writes, $wpdb->write_count, 'every cursor-v3 ready-spool pin rejection writes nothing' );
$different_uuid = '99999999-9999-4999-8999-999999999998';
$different_row = $wpdb->spools[1];
$different_row['id'] = 99;
$different_row['spool_uuid'] = $different_uuid;
$wpdb->spools[99] = $different_row;
$set_v3_cursor( $v3_same_cursor );
$different_terminal = $store->terminalize( array( 'schema_version' => 1, 'spool_ref' => 'spool_v1_' . $different_uuid, 'revision' => 5, 'actor_id' => 9 ) );
source_scan_spool_assert( 'ok' === $different_terminal['state'] && 'purging' === $different_terminal['spool']['lifecycle_state'], 'a cursor-v3 session does not pin a different owned ready spool' );
$wpdb->sessions[7]['traversal_contract_version'] = 1;
$wpdb->sessions[7]['lifecycle_state'] = 'active';
$wpdb->sessions[7]['cursor_state'] = '{}';
$wpdb->sessions[7]['cursor_fingerprint'] = str_repeat( '0', 64 );
$terminal = $store->terminalize( array( 'schema_version' => 1, 'spool_ref' => $ref, 'revision' => 5, 'actor_id' => 9 ) ); source_scan_spool_assert( 'ok' === $terminal['state'] && 'purging' === $terminal['spool']['lifecycle_state'] && null === $terminal['spool']['sequence_fingerprint'], 'terminalization hides the retired sequence state' );
$plan = $store->prepare_cleanup( array( 'schema_version' => 1, 'spool_ref' => $ref, 'revision' => 6, 'limit' => 2 ) ); source_scan_spool_assert( 'ok' === $plan['state'] && 2 === $plan['page']['entry_count'] && ! isset( $plan['page']['entry_name'] ) && false === strpos( serialize( $plan['page'] ), 'entry_name' ), 'cleanup plan is redacted and bounded' );
$cleanup_material = Free_Library_Source_Scan_Spool_Store::CLEANUP_DOMAIN . "\0" . substr( $ref, 9 ) . "\0" . '6' . "\0" . '1' . "\0" . '2' . "\0" . '2' . "\0" . '2';
foreach ( array_slice( $entries, 0, 2 ) as $cleanup_entry ) { $cleanup_material .= "\0" . $cleanup_entry['ordinal'] . "\0" . $cleanup_entry['entry_fingerprint'] . "\0" . strlen( $cleanup_entry['entry_name'] ); }
source_scan_spool_same( hash( 'sha256', $cleanup_material ), $plan['page']['batch_fingerprint'], 'cleanup receipt fingerprint has an independently reconstructed domain and row proof' );
$cleaned = $store->cleanup( array( 'schema_version' => 1, 'spool_ref' => $ref, 'revision' => 6, 'cleanup_plan' => $plan['page'], 'actor_id' => 9 ) ); source_scan_spool_assert( 'ok' === $cleaned['state'] && 1 === $cleaned['spool']['persisted_entry_count'], 'cleanup deletes only the lowest contiguous range' );
$altered_cleanup = $plan['page']; $altered_cleanup['batch_fingerprint'] = hash( 'sha256', 'altered' ); source_scan_spool_same( 'conflict', $store->cleanup( array( 'schema_version' => 1, 'spool_ref' => $ref, 'revision' => 6, 'cleanup_plan' => $altered_cleanup, 'actor_id' => 9 ) )['reason_code'], 'cleanup replay rejects an altered receipt fingerprint' );
$altered_cleanup = $plan['page']; $altered_cleanup['byte_count'] = 1; source_scan_spool_same( 'conflict', $store->cleanup( array( 'schema_version' => 1, 'spool_ref' => $ref, 'revision' => 6, 'cleanup_plan' => $altered_cleanup, 'actor_id' => 9 ) )['reason_code'], 'cleanup replay rejects altered byte totals' );
$altered_cleanup = $plan['page']; $altered_cleanup['first_ordinal'] = 2; $altered_cleanup['last_ordinal'] = 3; source_scan_spool_same( 'conflict', $store->cleanup( array( 'schema_version' => 1, 'spool_ref' => $ref, 'revision' => 6, 'cleanup_plan' => $altered_cleanup, 'actor_id' => 9 ) )['reason_code'], 'cleanup replay rejects altered ordinal ranges' );
$altered_cleanup = $plan['page']; $altered_cleanup['entry_count'] = 1; source_scan_spool_assert( 'invalid_request' === $store->cleanup( array( 'schema_version' => 1, 'spool_ref' => $ref, 'revision' => 6, 'cleanup_plan' => $altered_cleanup, 'actor_id' => 9 ) )['reason_code'], 'cleanup replay rejects altered counts' );
source_scan_spool_assert( $plan['page']['batch_fingerprint'] === $wpdb->spools[1]['producer_state_fingerprint'] && null === $cleaned['spool']['sequence_fingerprint'], 'cleanup stores a private receipt without relabelling it as sequence state' );
source_scan_spool_same( $cleaned, $store->cleanup( array( 'schema_version' => 1, 'spool_ref' => $ref, 'revision' => 6, 'cleanup_plan' => $plan['page'], 'actor_id' => 9 ) ), 'cleanup replay is exact' );
$wpdb->spools[1]['persisted_byte_count'] = 3; source_scan_spool_same( 'transient_failure', $store->prepare_cleanup( array( 'schema_version' => 1, 'spool_ref' => $ref, 'revision' => 7, 'limit' => 100 ) )['reason_code'], 'prepare cleanup detects a header byte mismatch' ); $wpdb->spools[1]['persisted_byte_count'] = 2;
$second_plan = $store->prepare_cleanup( array( 'schema_version' => 1, 'spool_ref' => $ref, 'revision' => 7, 'limit' => 100 ) ); $altered_final = $second_plan['page']; $altered_final['byte_count'] = 1; source_scan_spool_same( 'conflict', $store->cleanup( array( 'schema_version' => 1, 'spool_ref' => $ref, 'revision' => 7, 'cleanup_plan' => $altered_final, 'actor_id' => 9 ) )['reason_code'], 'final cleanup requires exact remaining byte total' ); $wpdb->commit_mode = 'committed'; $final = $store->cleanup( array( 'schema_version' => 1, 'spool_ref' => $ref, 'revision' => 7, 'cleanup_plan' => $second_plan['page'], 'actor_id' => 9 ) ); source_scan_spool_assert( 'ok' === $final['state'] && 'purged' === $final['spool']['lifecycle_state'] && 0 === $final['spool']['persisted_entry_count'], 'committed ambiguous final cleanup is accepted only after the exact receipt and row postcondition' );
$building_create = $create; $building_create['directory_fingerprint'] = $fp( 'building-directory' ); $building_create['directory_identity_fingerprint'] = $fp( 'building-identity' ); $building = $store->create( $building_create ); source_scan_spool_assert( 'ok' === $building['state'], 'building spool remains independently terminalizable' ); $saved_session = $wpdb->sessions[7]; unset( $wpdb->sessions[7] ); $building_missing_session_terminal = $store->terminalize( array( 'schema_version' => 1, 'spool_ref' => $building['spool']['spool_ref'], 'revision' => 1, 'actor_id' => 9 ) ); source_scan_spool_assert( 'ok' === $building_missing_session_terminal['state'] && 'purging' === $building_missing_session_terminal['spool']['lifecycle_state'], 'incomplete spool terminalization remains available after a missing session' ); $wpdb->sessions[7] = $saved_session;
$partial_create = $create; $partial_create['directory_fingerprint'] = $fp( 'partial-directory' ); $partial_create['directory_identity_fingerprint'] = $fp( 'partial-identity' ); $partial = $store->create( $partial_create ); $partial_ref = $partial['spool']['spool_ref']; $partial_base = array( 'domain' => 'free-library/source-scan-spool-manifest/v1', 'spool_uuid' => substr( $partial_ref, 9 ), 'scan_id' => 7, 'directory_fingerprint' => $partial_create['directory_fingerprint'], 'directory_identity_fingerprint' => $partial_create['directory_identity_fingerprint'], 'producer_kind' => 'linux', 'producer_contract_version' => 1, 'entry_quota' => 10, 'byte_quota' => 100, 'expected_entry_count' => 1, 'expected_byte_count' => 1 ); $partial_manifest_base = $partial_base; $partial_manifest_base['final_sequence_fingerprint'] = hash( 'sha256', 'partial-final' ); $partial_manifest = Free_Library_Source_Canonical_JSON::encode( $partial_manifest_base )['fingerprint']; $partial_declared = $store->declare_manifest( array( 'schema_version' => 1, 'spool_ref' => $partial_ref, 'revision' => 1, 'expected_entry_count' => 1, 'expected_byte_count' => 1, 'final_sequence_fingerprint' => $partial_manifest_base['final_sequence_fingerprint'], 'actor_id' => 9 ) ); source_scan_spool_assert( 'ok' === $partial_declared['state'], 'partially-ingested spool is declared before drift' );
$wpdb->sessions[7]['lifecycle_state'] = 'completed'; $building_terminal = $store->terminalize( array( 'schema_version' => 1, 'spool_ref' => $building['spool']['spool_ref'], 'revision' => 1, 'actor_id' => 9 ) ); source_scan_spool_assert( 'ok' === $building_terminal['state'], 'building spool terminalizes after source drift' ); $building_plan = $store->prepare_cleanup( array( 'schema_version' => 1, 'spool_ref' => $building['spool']['spool_ref'], 'revision' => 2, 'limit' => 100 ) ); $building_purged = $store->cleanup( array( 'schema_version' => 1, 'spool_ref' => $building['spool']['spool_ref'], 'revision' => 2, 'cleanup_plan' => $building_plan['page'], 'actor_id' => 9 ) ); source_scan_spool_assert( 'ok' === $building_purged['state'] && 'purged' === $building_purged['spool']['lifecycle_state'], 'building-origin spool completes an authenticated empty purge' ); source_scan_spool_same( $building_purged, $store->cleanup( array( 'schema_version' => 1, 'spool_ref' => $building['spool']['spool_ref'], 'revision' => 2, 'cleanup_plan' => $building_plan['page'], 'actor_id' => 9 ) ), 'building-origin empty purge replays exactly' ); $partial_terminal = $store->terminalize( array( 'schema_version' => 1, 'spool_ref' => $partial_ref, 'revision' => 2, 'actor_id' => 9 ) ); source_scan_spool_assert( 'ok' === $partial_terminal['state'], 'partially-ingested spool terminalizes after source drift' ); $partial_plan = $store->prepare_cleanup( array( 'schema_version' => 1, 'spool_ref' => $partial_ref, 'revision' => 3, 'limit' => 100 ) ); $partial_purged = $store->cleanup( array( 'schema_version' => 1, 'spool_ref' => $partial_ref, 'revision' => 3, 'cleanup_plan' => $partial_plan['page'], 'actor_id' => 9 ) ); source_scan_spool_assert( 'ok' === $partial_purged['state'] && 'purged' === $partial_purged['spool']['lifecycle_state'] && 1 === $partial_purged['spool']['expected_entry_count'], 'declared partial spool purges while retaining immutable manifest totals' );
$wpdb->sessions[7]['lifecycle_state'] = 'completed'; $zero_terminal = $store->terminalize( array( 'schema_version' => 1, 'spool_ref' => $zero_ref, 'revision' => 3, 'actor_id' => 9 ) ); source_scan_spool_assert( 'ok' === $zero_terminal['state'] && null === $zero_terminal['spool']['sequence_fingerprint'], 'zero-entry ready spool terminalizes after source drift' ); $zero_plan = $store->prepare_cleanup( array( 'schema_version' => 1, 'spool_ref' => $zero_ref, 'revision' => 4, 'limit' => 100 ) ); source_scan_spool_assert( 'ok' === $zero_plan['state'] && 0 === $zero_plan['page']['entry_count'], 'empty cleanup plan is explicit' ); $zero_final = $store->cleanup( array( 'schema_version' => 1, 'spool_ref' => $zero_ref, 'revision' => 4, 'cleanup_plan' => $zero_plan['page'], 'actor_id' => 9 ) ); source_scan_spool_assert( 'ok' === $zero_final['state'] && 'purged' === $zero_final['spool']['lifecycle_state'] && null === $zero_final['spool']['sequence_fingerprint'], 'empty final cleanup stores a receipt and purges' ); source_scan_spool_same( $zero_final, $store->cleanup( array( 'schema_version' => 1, 'spool_ref' => $zero_ref, 'revision' => 4, 'cleanup_plan' => $zero_plan['page'], 'actor_id' => 9 ) ), 'empty final cleanup replay is authenticated' ); source_scan_spool_same( 'conflict', $store->terminalize( array( 'schema_version' => 1, 'spool_ref' => $zero_ref, 'revision' => 5, 'actor_id' => 9 ) )['reason_code'], 'purged spools are immutable' ); $wpdb->sessions[7]['lifecycle_state'] = 'active';
source_scan_spool_same( 'purged', $store->inspect( array( 'schema_version' => 1, 'spool_ref' => $ref ) )['spool']['lifecycle_state'], 'inspect preserves purged lifecycle' );

$rollback_fixture = static function () use ( $verifier ): array {
	$database                    = new Source_Scan_Spool_Fake_WPDB();
	$database->sources[2]        = array( 'id' => 2, 'source_uuid' => '22222222-2222-4222-8222-222222222222', 'configuration_generation' => 3, 'enabled' => 1 );
	$database->sessions[7]      = array( 'id' => 7, 'scan_ref' => 'scan_v1_abcdefgh', 'source_id' => 2, 'source_configuration_generation' => 3, 'traversal_contract_version' => 1, 'lifecycle_state' => 'active', 'cursor_state' => '{}', 'cursor_fingerprint' => str_repeat( '0', 64 ) );
	$counter                     = 0;
	$factory                     = static function () use ( &$counter ): string {
		++$counter;
		return sprintf( 'aaaaaaaa-aaaa-4aaa-8aaa-%012x', $counter );
	};
	$journal                     = new Free_Library_Source_Scan_Spool_Store( $database, 'wp_', $verifier, $factory, static function (): string { return '2026-08-25 12:00:00'; } );
	return array( $database, $journal );
};

$commit_fault = $create;
$commit_fault['directory_fingerprint'] = $fp( 'rollback-commit-directory' );
$commit_fault['directory_identity_fingerprint'] = $fp( 'rollback-commit-identity' );
list( $commit_fault_db, $commit_fault_store ) = $rollback_fixture();
$commit_fault_created = $commit_fault_store->create( $commit_fault );
source_scan_spool_assert( 'ok' === $commit_fault_created['state'], 'The rollback fault fixture creates its spool.' );
$commit_fault_prepare = array( 'schema_version' => 1, 'spool_ref' => $commit_fault_created['spool']['spool_ref'], 'revision' => 1, 'expected_entry_count' => 0, 'expected_byte_count' => 0 );
$commit_fault_db->commit_mode = 'open';
$commit_fault_db->rollback_mode = 'false';
$commit_fault_starts = $commit_fault_db->transaction_start_count;
$commit_fault_result = $commit_fault_store->prepare_manifest( $commit_fault_prepare );
source_scan_spool_assert( 'unavailable' === $commit_fault_result['state'] && 'rollback_unconfirmed' === $commit_fault_result['reason_code'], 'A failed commit with an unconfirmed rollback reports rollback_unconfirmed.' );
source_scan_spool_same( 1, $commit_fault_db->rollback_count, 'The failed commit issues exactly one rollback.' );
$commit_fault_db->in_transaction = false;
$commit_fault_writes = $commit_fault_db->write_count;
$commit_fault_refused = $commit_fault_store->prepare_manifest( $commit_fault_prepare );
source_scan_spool_assert( 'unavailable' === $commit_fault_refused['state'] && $commit_fault_starts + 1 === $commit_fault_db->transaction_start_count && $commit_fault_writes === $commit_fault_db->write_count, 'After an unconfirmed rollback, a further operation is refused without START or a write query.' );

$throw_fault = $create;
$throw_fault['directory_fingerprint'] = $fp( 'rollback-throw-directory' );
$throw_fault['directory_identity_fingerprint'] = $fp( 'rollback-throw-identity' );
list( $throw_fault_db, $throw_fault_store ) = $rollback_fixture();
$throw_fault_db->fail_next_write = 'source_scan_spools';
$throw_fault_db->rollback_mode = 'throw';
$throw_fault_starts = $throw_fault_db->transaction_start_count;
$throw_fault_result = $throw_fault_store->create( $throw_fault );
source_scan_spool_assert( 'unavailable' === $throw_fault_result['state'] && 'rollback_unconfirmed' === $throw_fault_result['reason_code'], 'A mid-operation write failure whose rollback throws reports rollback_unconfirmed.' );
$throw_fault_db->in_transaction = false;
$throw_fault_writes = $throw_fault_db->write_count;
$throw_fault_refused = $throw_fault_store->create( $throw_fault );
source_scan_spool_assert( 'unavailable' === $throw_fault_refused['state'] && $throw_fault_starts + 1 === $throw_fault_db->transaction_start_count && $throw_fault_writes === $throw_fault_db->write_count, 'After a throwing rollback, a further operation is refused without START or a write query.' );

fwrite( STDOUT, "Source scan spool store contract tests passed.\n" );
