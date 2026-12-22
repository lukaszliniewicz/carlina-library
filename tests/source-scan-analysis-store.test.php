<?php
/**
 * Focused stateful coverage for the protected schema-v13 analysis store.
 *
 * The double recognises the store's prepared SQL and snapshots every owned
 * row at START TRANSACTION.  This keeps the test transport-free while still
 * exercising authority, immutable replay/conflict, candidate insertion, and
 * rollback behaviour.
 */
define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
define( 'ARRAY_A', 'ARRAY_A' );

function source_scan_analysis_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function source_scan_analysis_same( $expected, $actual, string $message ): void {
	source_scan_analysis_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

final class Source_Scan_Analysis_Fake_WPDB {
	public $prefix = 'wp_';
	public $last_error = '';
	public $sources = array();
	public $sessions = array();
	public $entries = array();
	public $objects = array();
	public $analyses = array();
	public $candidates = array();
	public $write_count = 0;
	public $in_transaction = false;
	public $fail_next_write = null;
	public $fail_next_read = null;
	public $commit_mode = null;
	public $rollback_mode = null;
	public $rollback_count = 0;
	public $transaction_start_count = 0;
	private $snapshot = null;
	private $prepared = array();
	private $token = 0;
	private $next_analysis_id = 1;
	private $next_candidate_id = 1;
	private $diagnostic = null;

	public function suppress_errors( $suppress = true ) { return false; }
	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) { $args = $args[0]; }
		$key = '__analysis_' . ++$this->token;
		$this->prepared[ $key ] = array( 'query' => $query, 'args' => $args );
		return $key;
	}
	public function query( $query ) {
		if ( 0 === strpos( $query, 'SAVEPOINT free_library_command_guard_' ) ) { return 0; }
		if ( 0 === strpos( $query, 'RELEASE SAVEPOINT free_library_command_guard_' ) ) {
			$this->last_error = 'SAVEPOINT does not exist';
			$this->diagnostic = array( 'Code' => 1305 );
			return false;
		}
		if ( 'START TRANSACTION' === $query ) {
			if ( $this->in_transaction ) { $this->last_error = 'nested transaction'; return false; }
			$this->snapshot = array( $this->analyses, $this->candidates, $this->next_analysis_id, $this->next_candidate_id );
			$this->in_transaction = true;
			++$this->transaction_start_count;
			return 0;
		}
		if ( 'ROLLBACK AND NO CHAIN NO RELEASE' === $query ) {
			++$this->rollback_count;
			if ( 'throw' === $this->rollback_mode ) { $this->rollback_mode = null; throw new RuntimeException( 'rollback transport failure' ); }
			if ( 'error' === $this->rollback_mode ) { $this->rollback_mode = null; $this->last_error = 'rollback failed'; return false; }
			if ( 'false' === $this->rollback_mode ) { $this->rollback_mode = null; return false; }
			if ( $this->in_transaction && is_array( $this->snapshot ) ) { list( $this->analyses, $this->candidates, $this->next_analysis_id, $this->next_candidate_id ) = $this->snapshot; }
			$this->snapshot = null; $this->in_transaction = false; return 0;
		}
		if ( 'COMMIT AND NO CHAIN NO RELEASE' === $query ) {
			if ( 'open' === $this->commit_mode ) { $this->commit_mode = null; $this->last_error = 'commit failed'; return false; }
			if ( 'rolled_back' === $this->commit_mode ) {
				$this->commit_mode = null;
				if ( is_array( $this->snapshot ) ) { list( $this->analyses, $this->candidates, $this->next_analysis_id, $this->next_candidate_id ) = $this->snapshot; }
				$this->snapshot = null; $this->in_transaction = false; $this->last_error = 'ambiguous rollback'; return false;
			}
			if ( 'committed' === $this->commit_mode ) { $this->commit_mode = null; $this->snapshot = null; $this->in_transaction = false; $this->last_error = 'ambiguous commit'; return false; }
			$this->snapshot = null; $this->in_transaction = false; return 0;
		}
		$prepared = $this->prepared[ $query ] ?? null;
		if ( ! is_array( $prepared ) ) { $this->last_error = 'unprepared query'; return false; }
		$sql = $prepared['query']; $args = $prepared['args'];
		$kind = false !== strpos( $sql, 'source_scan_duplicates' ) ? 'candidate_insert' : ( false !== strpos( $sql, 'source_scan_analyses' ) ? 'analysis_insert' : null );
		if ( null !== $this->fail_next_write && $this->fail_next_write === $kind ) { $this->fail_next_write = null; return 0; }
		if ( 'analysis_insert' === $kind ) {
			foreach ( $this->analyses as $row ) { if ( $row['scan_entry_id'] === (int) $args[2] && $row['analysis_contract_version'] === (int) $args[8] && $row['analysis_policy_fingerprint'] === $args[9] ) { return 0; } }
			$id = $this->next_analysis_id++;
			$this->analyses[ $id ] = array( 'id' => $id, 'analysis_uuid' => $args[0], 'scan_id' => (int) $args[1], 'scan_entry_id' => (int) $args[2], 'source_object_id' => (int) $args[3], 'source_object_observation_revision' => (int) $args[4], 'source_configuration_generation' => (int) $args[5], 'entry_fingerprint' => $args[6], 'entry_evidence_fingerprint' => $args[7], 'analysis_contract_version' => (int) $args[8], 'analysis_policy_fingerprint' => $args[9], 'analysis_state' => $args[10], 'reason_code' => $args[11], 'detected_media_type' => $args[12], 'classifier_kind' => $args[13], 'classifier_version' => (int) $args[14], 'sniffed_bytes' => (int) $args[15], 'hashed_bytes' => (int) $args[16], 'metadata_status' => $args[17], 'content_fingerprint_kind' => $args[18], 'content_fingerprint_key_version' => null === $args[19] ? null : (int) $args[19], 'content_fingerprint' => $args[20], 'evidence_fingerprint' => $args[21], 'created_by' => (int) $args[22], 'created_at' => $args[23] );
			++$this->write_count; return 1;
		}
		if ( 'candidate_insert' === $kind ) {
			foreach ( $this->candidates as $row ) { if ( $row['scan_id'] === (int) $args[1] && $row['left_analysis_id'] === (int) $args[2] && $row['right_analysis_id'] === (int) $args[3] && $row['basis_kind'] === $args[4] ) { return 0; } }
			$id = $this->next_candidate_id++;
			$this->candidates[ $id ] = array( 'id' => $id, 'candidate_uuid' => $args[0], 'scan_id' => (int) $args[1], 'left_analysis_id' => (int) $args[2], 'right_analysis_id' => (int) $args[3], 'basis_kind' => $args[4], 'basis_fingerprint' => $args[5], 'evidence_fingerprint' => $args[6], 'created_by' => (int) $args[7], 'created_at' => $args[8] );
			++$this->write_count; return 1;
		}
		$this->last_error = 'unexpected write'; return false;
	}

	public function get_row( $query, $format = 'ARRAY_A' ) {
		if ( 'SHOW ERRORS LIMIT 1' === $query ) { $out = $this->diagnostic; $this->diagnostic = null; $this->last_error = ''; return $out; }
		$prepared = $this->prepared[ $query ] ?? null;
		if ( ! is_array( $prepared ) ) { $this->last_error = 'unprepared read'; return false; }
		$sql = $prepared['query']; $args = $prepared['args'];
		if ( null !== $this->fail_next_read && false !== strpos( $sql, $this->fail_next_read ) ) { $this->fail_next_read = null; return false; }
		if ( false !== strpos( $sql, 'source_scan_analyses' ) ) {
			foreach ( $this->analyses as $row ) {
				if ( false !== strpos( $sql, 'analysis_uuid = %s' ) && $row['analysis_uuid'] === $args[0] ) { return $row; }
				if ( false !== strpos( $sql, 'scan_entry_id = %d' ) && (int) $row['scan_id'] === (int) $args[0] && (int) $row['scan_entry_id'] === (int) $args[1] && (int) $row['analysis_contract_version'] === (int) $args[2] && $row['analysis_policy_fingerprint'] === $args[3] ) { return $row; }
				if ( false !== strpos( $sql, 'a.entry_fingerprint = %s' ) && $row['entry_fingerprint'] === $args[2] && $row['analysis_contract_version'] === (int) $args[3] && $row['analysis_policy_fingerprint'] === $args[4] ) { return $row; }
			}
			return null;
		}
		if ( false !== strpos( $sql, 'source_scan_sessions' ) ) {
			foreach ( $this->sessions as $row ) { if ( $row['scan_fingerprint'] === $args[0] && $row['scan_ref'] === $args[1] ) { return $row; } }
			return null;
		}
		if ( false !== strpos( $sql, 'catalogue_sources' ) ) {
			foreach ( $this->sources as $row ) {
				if ( (int) $row['id'] !== (int) $args[0] || (int) $row['configuration_generation'] !== (int) $args[1] || 1 !== (int) $row['enabled'] ) { continue; }
				return false !== strpos( $sql, 'source_type' )
					? array( 'id' => $row['id'], 'source_uuid' => $row['source_uuid'], 'source_type' => $row['source_type'], 'configuration_generation' => $row['configuration_generation'], 'enabled' => $row['enabled'] )
					: array( 'id' => $row['id'], 'source_uuid' => $row['source_uuid'], 'configuration_generation' => $row['configuration_generation'], 'enabled' => $row['enabled'] );
			}
			return null;
		}
		if ( false !== strpos( $sql, 'source_scan_entries' ) ) {
			foreach ( $this->entries as $row ) {
				if ( false !== strpos( $sql, 'entry_fingerprint = %s' ) && (int) $row['scan_id'] === (int) $args[0] && $row['entry_fingerprint'] === $args[1] ) { return $row; }
				if ( false !== strpos( $sql, 'WHERE id = %d' ) && (int) $row['id'] === (int) $args[0] ) { return $row; }
			}
			return null;
		}
		if ( false !== strpos( $sql, 'source_objects' ) ) { foreach ( $this->objects as $row ) { if ( (int) $row['id'] === (int) $args[0] ) { return $row; } } return null; }
		if ( false !== strpos( $sql, 'source_scan_duplicates' ) ) {
			foreach ( $this->candidates as $row ) {
				if ( false !== strpos( $sql, 'candidate_uuid = %s' ) && $row['candidate_uuid'] === $args[0] ) { return $row; }
				if ( false !== strpos( $sql, 'left_analysis_id = %d' ) && $row['scan_id'] === (int) $args[0] && $row['left_analysis_id'] === (int) $args[1] && $row['right_analysis_id'] === (int) $args[2] && $row['basis_kind'] === $args[3] ) { return $row; }
			}
			return null;
		}
		$this->last_error = 'unexpected read'; return false;
	}

	public function get_results( $query, $format = 'ARRAY_A' ) {
		$prepared = $this->prepared[ $query ] ?? null;
		if ( ! is_array( $prepared ) ) { $this->last_error = 'unprepared results'; return false; }
		$sql = $prepared['query']; $args = $prepared['args'];
		if ( null !== $this->fail_next_read && false !== strpos( $sql, $this->fail_next_read ) ) { $this->fail_next_read = null; return false; }
		if ( false !== strpos( $sql, 'source_scan_entries' ) ) {
			$rows = array_values( array_filter( $this->entries, static function ( array $row ) use ( $args ): bool { return (int) $row['scan_id'] === (int) $args[0]; } ) );
			usort( $rows, static function ( array $left, array $right ): int { return $left['id'] <=> $right['id']; } ); return $rows;
		}
		if ( false !== strpos( $sql, "analysis_state = 'complete' AND content_fingerprint_kind" ) ) {
			$rows = array_values( array_filter( $this->analyses, static function ( array $row ) use ( $args ): bool { return (int) $row['scan_id'] === (int) $args[0] && $row['content_fingerprint_kind'] === $args[1] && (int) $row['content_fingerprint_key_version'] === (int) $args[2] && $row['content_fingerprint'] === $args[3]; } ) );
			usort( $rows, static function ( array $left, array $right ): int { return $left['id'] <=> $right['id']; } ); return $rows;
		}
		if ( false !== strpos( $sql, 'source_scan_analyses' ) ) {
			$rows = array_values( array_filter( $this->analyses, static function ( array $row ) use ( $args ): bool { return (int) $row['scan_id'] === (int) $args[0] && (int) $row['analysis_contract_version'] === (int) $args[1] && $row['analysis_policy_fingerprint'] === $args[2]; } ) );
			usort( $rows, static function ( array $left, array $right ): int { return $left['id'] <=> $right['id']; } ); return $rows;
		}
		$this->last_error = 'unexpected results'; return false;
	}

	public function seed_source( string $uuid, int $generation = 1, int $enabled = 1 ): void { $this->sources[] = array( 'id' => count( $this->sources ) + 1, 'source_uuid' => $uuid, 'source_type' => 'local_mount', 'configuration_generation' => $generation, 'enabled' => $enabled ); }
	public function seed_session( array $row ): void { $this->sessions[ $row['id'] ] = $row; }
	public function seed_entry( array $row ): void { $this->entries[ $row['id'] ] = $row; }
	public function seed_object( array $row ): void { $this->objects[ $row['id'] ] = $row; }
}

require_once __DIR__ . '/../free-library/includes/core/class-free-library-source-analysis-evidence-contract.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-source-scan-analysis-store.php';

$schema = static function (): array { return array( 'verified' => true, 'phase' => 'verify', 'schema_version' => 14, 'target_schema_version' => 14, 'status' => 'verified', 'phase_state' => 'verified', 'schema_state' => 'ready', 'marker_state' => 'valid', 'marker_status' => 'ready', 'marker_schema_version' => 14, 'writes' => array( 'tables' => array(), 'options' => array() ), 'errors' => array() ); };
$source_uuid = '11111111-1111-4111-8111-111111111111';
$object_one_uuid = '22222222-2222-4222-8222-222222222222';
$object_two_uuid = '33333333-3333-4333-8333-333333333333';
$scan_ref = 'scan_v1_analysis_one';
$scan_fp = hash( 'sha256', $scan_ref );
$entry_one_fp = hash( 'sha256', "free-library/source-scan-entry/v1\0{$object_one_uuid}" );
$entry_two_fp = hash( 'sha256', "free-library/source-scan-entry/v1\0{$object_two_uuid}" );
$timestamp = '2026-08-26 12:00:00';
$completed_cursor = Free_Library_Source_Canonical_JSON::encode( array( 'schema_version' => 1, 'ordering' => 'bytewise-v1', 'frames' => array() ) );
source_scan_analysis_same( 'accepted', $completed_cursor['state'], 'completed scan cursor fixture is canonical' );
$completed_cursor_v2 = Free_Library_Source_Canonical_JSON::encode( array( 'schema_version' => 2, 'ordering' => 'bytewise-v1', 'frames' => array() ) );
$completed_cursor_v3 = Free_Library_Source_Canonical_JSON::encode( array( 'schema_version' => 3, 'ordering' => 'bytewise-v1', 'directory_locator' => null, 'spool_ref' => 'spool_v1_99999999-9999-4999-8999-999999999999', 'spool_revision' => 4, 'manifest_fingerprint' => hash( 'sha256', 'analysis-store-test-manifest' ), 'expected_entry_count' => 2, 'expected_byte_count' => 16, 'after_ordinal' => 2, 'complete' => true ) );
source_scan_analysis_same( 'accepted', $completed_cursor_v2['state'], 'completed cursor-v2 fixture is canonical' );
source_scan_analysis_same( 'accepted', $completed_cursor_v3['state'], 'completed cursor-v3 fixture is canonical' );
$analysis = static function ( ?string $content = null ): array { return array( 'analysis_state' => 'complete', 'reason_code' => 'accepted', 'detected_media_type' => 'application/pdf', 'classifier_kind' => 'signature', 'classifier_version' => 1, 'sniffed_bytes' => null === $content ? 10 : 42, 'hashed_bytes' => null === $content ? 0 : 42, 'metadata_status' => 'not_attempted', 'content_fingerprint_kind' => null === $content ? null : 'hmac_sha256_installation_v1', 'content_fingerprint_key_version' => null === $content ? null : 1, 'content_fingerprint' => $content ); };
$verifier = static function () use ( $schema ): array { return $schema(); };
$db = new Source_Scan_Analysis_Fake_WPDB();
$db->seed_source( $source_uuid );
$db->seed_session( array( 'id' => 7, 'scan_ref' => $scan_ref, 'scan_fingerprint' => $scan_fp, 'source_id' => 1, 'source_configuration_generation' => 1, 'traversal_contract_version' => 1, 'traversal_policy_fingerprint' => hash( 'sha256', 'analysis-store-test-traversal-policy' ), 'lifecycle_state' => 'completed', 'revision' => 3, 'cursor_state' => $completed_cursor['payload'], 'cursor_fingerprint' => $completed_cursor['fingerprint'], 'examined_count' => 2, 'observed_count' => 2, 'finding_count' => 0, 'created_by' => 9, 'updated_by' => 9, 'created_at' => $timestamp, 'updated_at' => $timestamp, 'completed_at' => $timestamp ) );
$seed_object = static function ( int $id, string $uuid, string $locator ) use ( $source_uuid, $timestamp ): array {
	$identity = Free_Library_Source_Canonical_JSON::encode( array( 'identity_kind' => 'source_locator', 'locator_ref' => $locator, 'schema_version' => 1, 'source_id' => $source_uuid ) );
	$locator_fingerprint = hash( 'sha256', $locator );
	$display = basename( $locator );
	$etag = hash( 'sha256', 'analysis-etag:' . $locator );
	$evidence = Free_Library_Source_Canonical_JSON::encode( array( 'source_uuid' => $source_uuid, 'source_configuration_generation' => 1, 'identity_kind' => 'source_locator', 'identity_fingerprint' => $identity['fingerprint'], 'source_locator' => $locator, 'locator_fingerprint' => $locator_fingerprint, 'availability' => 'available', 'display_name' => $display, 'media_type' => 'application/pdf', 'size_bytes' => 42, 'modified_at' => null, 'etag_fingerprint' => $etag, 'checksum_algorithm' => null, 'checksum_fingerprint' => null ) );
	return array( 'row' => array( 'id' => $id, 'object_uuid' => $uuid, 'source_id' => 1, 'source_configuration_generation' => 1, 'identity_kind' => 'source_locator', 'identity_fingerprint' => $identity['fingerprint'], 'locator_ref' => $locator, 'locator_fingerprint' => $locator_fingerprint, 'observation_revision' => 1, 'observation_state' => 'available', 'display_name' => $display, 'media_type' => 'application/pdf', 'size_bytes' => 42, 'modified_at' => null, 'etag_fingerprint' => $etag, 'checksum_algorithm' => null, 'checksum_fingerprint' => null, 'first_observed_at' => $timestamp, 'last_observed_at' => $timestamp, 'created_at' => $timestamp, 'updated_at' => $timestamp ), 'evidence_fingerprint' => $evidence['fingerprint'] );
};
$object_one = $seed_object( 11, $object_one_uuid, 'library/one.pdf' );
$object_two = $seed_object( 12, $object_two_uuid, 'library/two.pdf' );
$db->seed_object( $object_one['row'] );
$db->seed_object( $object_two['row'] );
$db->seed_entry( array( 'id' => 21, 'scan_id' => 7, 'entry_fingerprint' => $entry_one_fp, 'source_object_id' => 11, 'source_object_observation_revision' => 1, 'entry_state' => 'observed', 'evidence_fingerprint' => $object_one['evidence_fingerprint'], 'reason_code' => null, 'created_at' => $timestamp ) );
$db->seed_entry( array( 'id' => 22, 'scan_id' => 7, 'entry_fingerprint' => $entry_two_fp, 'source_object_id' => 12, 'source_object_observation_revision' => 1, 'entry_state' => 'observed', 'evidence_fingerprint' => $object_two['evidence_fingerprint'], 'reason_code' => null, 'created_at' => $timestamp ) );
$uuid_values = array( '44444444-4444-4444-8444-444444444444', '55555555-5555-4555-8555-555555555555', '66666666-6666-4666-8666-666666666666', '77777777-7777-4777-8777-777777777777', '88888888-8888-4888-8888-888888888888' );
$store = new Free_Library_Source_Scan_Analysis_Store( $db, 'wp_', $verifier, static function () use ( &$uuid_values ) { return array_shift( $uuid_values ); }, static function () use ( $timestamp ) { return $timestamp; } );
$request = static function ( string $entry, array $doc, string $policy = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', int $actor = 9 ) use ( $scan_ref ): array { return array( 'schema_version' => 1, 'scan_ref' => $scan_ref, 'entry_fingerprint' => $entry, 'analysis_contract_version' => 1, 'analysis_policy_fingerprint' => $policy, 'analysis' => $doc, 'actor' => $actor ); };

$target_request = array( 'schema_version' => 1, 'scan_ref' => $scan_ref, 'entry_fingerprint' => $entry_one_fp );
$target_writes = $db->write_count;
$target = $store->load_local_analysis_target( $target_request );
source_scan_analysis_same( 'ok', $target['state'], 'trusted target loader accepts one canonical local observation' );
source_scan_analysis_same( $source_uuid, $target['target']['source_id'], 'trusted target preserves the exact source UUID in-process' );
source_scan_analysis_same( 'library/one.pdf', $target['target']['source_object_ref']['locator_ref'], 'trusted target contains the protected locator only in-process' );
source_scan_analysis_same( 42, $target['target']['size_bytes'], 'trusted target carries the exact observed size' );
source_scan_analysis_same( $object_one['row']['etag_fingerprint'], $target['target']['etag_fingerprint'], 'trusted target carries the exact observed etag' );
source_scan_analysis_same( $target_writes, $db->write_count, 'trusted target loading is persistence-write-free' );
$invalid_target_request = $target_request;
$invalid_target_request['unexpected'] = true;
source_scan_analysis_same( 'invalid_request', $store->load_local_analysis_target( $invalid_target_request )['reason_code'], 'trusted target request rejects added fields before database work' );
$db->sources[0]['source_type'] = 'webdav';
source_scan_analysis_same( 'conflict', $store->load_local_analysis_target( $target_request )['state'], 'local target loader rejects a non-local source kind' );
$db->sources[0]['source_type'] = 'local_mount';
$saved_etag = $db->objects[11]['etag_fingerprint'];
$db->objects[11]['etag_fingerprint'] = null;
source_scan_analysis_same( 'conflict', $store->load_local_analysis_target( $target_request )['state'], 'local target loader requires an exact observed etag' );
$db->objects[11]['etag_fingerprint'] = $saved_etag;

source_scan_analysis_same( 1, Free_Library_Source_Analysis_Evidence_Contract::SCHEMA_VERSION, 'contract declares schema v1' );
source_scan_analysis_same( null, Free_Library_Source_Analysis_Evidence_Contract::validate_analysis( array( 'analysis_state' => 'complete', 'reason_code' => 'accepted', 'detected_media_type' => 'Application/PDF', 'classifier_kind' => 'signature', 'classifier_version' => 1, 'sniffed_bytes' => 0, 'hashed_bytes' => 0, 'metadata_status' => 'not_attempted', 'content_fingerprint_kind' => null, 'content_fingerprint_key_version' => null, 'content_fingerprint' => null ) ), 'uppercase MIME is rejected' );
$bad_sniff = $analysis(); $bad_sniff['sniffed_bytes'] = 1048577; source_scan_analysis_same( null, Free_Library_Source_Analysis_Evidence_Contract::validate_analysis( $bad_sniff ), 'sniff ceiling is independent of policy' );
$full_tuple = $analysis( str_repeat( 'c', 64 ) ); source_scan_analysis_assert( null !== Free_Library_Source_Analysis_Evidence_Contract::validate_analysis( $full_tuple ), 'full installation-blinded tuple is pure-contract valid before object-size proof' );
$deferred_hash = $analysis(); $deferred_hash['analysis_state'] = 'partial'; $deferred_hash['reason_code'] = 'hash_deferred'; $deferred_hash['content_fingerprint_kind'] = 'hmac_sha256_installation_v1'; $deferred_hash['content_fingerprint_key_version'] = 1; $deferred_hash['content_fingerprint'] = str_repeat( 'c', 64 ); source_scan_analysis_same( null, Free_Library_Source_Analysis_Evidence_Contract::validate_analysis( $deferred_hash ), 'hash-deferred evidence cannot carry a content fingerprint' );
$bad_request = $request( $entry_one_fp, $analysis() ); $bad_request['analysis']['content_fingerprint'] = str_repeat( 'c', 64 ); source_scan_analysis_same( 'invalid_request', $store->record( $bad_request )['reason_code'], 'partial content tuple is rejected before I/O' );
$authority_writes = $db->write_count;
$db->sessions[7]['revision'] = 2;
source_scan_analysis_same( 'unavailable', $store->record( $request( $entry_one_fp, $analysis( str_repeat( 'c', 64 ) ) ) )['state'], 'completed scan below canonical revision cannot authorize analysis' );
$db->sessions[7]['revision'] = 3;
$db->sessions[7]['cursor_state'] = '{}';
$db->sessions[7]['cursor_fingerprint'] = hash( 'sha256', '{}' );
source_scan_analysis_same( 'unavailable', $store->record( $request( $entry_one_fp, $analysis( str_repeat( 'c', 64 ) ) ) )['state'], 'noncanonical completed cursor cannot authorize analysis' );
$db->sessions[7]['cursor_state'] = $completed_cursor['payload'];
$db->sessions[7]['cursor_fingerprint'] = hash( 'sha256', 'wrong-cursor-fingerprint' );
source_scan_analysis_same( 'unavailable', $store->record( $request( $entry_one_fp, $analysis( str_repeat( 'c', 64 ) ) ) )['state'], 'cursor fingerprint drift cannot authorize analysis' );
$db->sessions[7]['cursor_fingerprint'] = $completed_cursor['fingerprint'];
$db->sessions[7]['traversal_contract_version'] = 4;
source_scan_analysis_same( 'unavailable', $store->record( $request( $entry_one_fp, $analysis( str_repeat( 'c', 64 ) ) ) )['state'], 'unknown traversal contract cannot authorize analysis' );
$db->sessions[7]['traversal_contract_version'] = 1;
foreach ( array( '1', '2' ) as $string_version ) {
	$string_cursor = Free_Library_Source_Canonical_JSON::encode( array( 'schema_version' => $string_version, 'ordering' => 'bytewise-v1', 'frames' => array() ) );
	$db->sessions[7]['traversal_contract_version'] = (int) $string_version;
	$db->sessions[7]['cursor_state'] = $string_cursor['payload'];
	$db->sessions[7]['cursor_fingerprint'] = $string_cursor['fingerprint'];
	source_scan_analysis_same( 'unavailable', $store->record( $request( $entry_one_fp, $analysis( str_repeat( 'c', 64 ) ) ) )['state'], "string cursor schema version {$string_version} cannot authorize analysis" );
}
$db->sessions[7]['traversal_contract_version'] = 1;
$db->sessions[7]['cursor_state'] = $completed_cursor['payload'];
$db->sessions[7]['cursor_fingerprint'] = $completed_cursor['fingerprint'];
source_scan_analysis_same( $authority_writes, $db->write_count, 'malformed completed scan authority is always zero-write' );
$writes = $db->write_count;
$first = $store->record( $request( $entry_one_fp, $analysis( str_repeat( 'c', 64 ) ) ) );
source_scan_analysis_same( 'ok', $first['state'], 'authoritative complete analysis is recorded' );
source_scan_analysis_same( 1, $db->write_count, 'first record has one immutable write' );
source_scan_analysis_assert( isset( $first['analysis']['analysis_ref'] ) && false === strpos( serialize( $first ), $object_one_uuid ), 'record result is opaque and excludes source object identity' );
$replay_writes = $db->write_count; source_scan_analysis_same( $first, $store->record( $request( $entry_one_fp, $analysis( str_repeat( 'c', 64 ) ) ) ), 'exact record is accepted as zero-write replay' ); source_scan_analysis_same( $replay_writes, $db->write_count, 'replay does not write' );
$actor_conflict = $store->record( $request( $entry_one_fp, $analysis( str_repeat( 'c', 64 ) ), 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', 10 ) ); source_scan_analysis_same( 'conflict', $actor_conflict['reason_code'], 'actor change conflicts with immutable row' );
$second = $store->record( $request( $entry_two_fp, $analysis( str_repeat( 'c', 64 ) ) ) ); source_scan_analysis_same( 'ok', $second['state'], 'second matching analysis is recorded: ' . var_export( $second, true ) ); source_scan_analysis_same( 1, count( $db->candidates ), 'one canonical same-scan duplicate candidate is inserted' );
$partial = $analysis( str_repeat( 'c', 64 ) ); $partial['analysis_state'] = 'partial'; $partial['reason_code'] = 'metadata_deferred'; $partial['metadata_status'] = 'deferred'; source_scan_analysis_same( 'ok', $store->record( $request( $entry_one_fp, $partial, str_repeat( 'b', 64 ) ) )['state'], 'partial metadata-deferred analysis is persisted' ); source_scan_analysis_same( 1, count( $db->candidates ), 'partial analysis never creates duplicate candidates' );
$unsupported = $analysis( str_repeat( 'c', 64 ) ); $unsupported['analysis_state'] = 'unsupported'; $unsupported['reason_code'] = 'archive_inspection_deferred'; $unsupported['metadata_status'] = 'deferred'; source_scan_analysis_same( 'ok', $store->record( $request( $entry_two_fp, $unsupported, str_repeat( 'd', 64 ) ) )['state'], 'unsupported analysis is persisted' ); source_scan_analysis_same( 1, count( $db->candidates ), 'unsupported analysis never creates duplicate candidates' );
$inspect = $store->inspect( array( 'schema_version' => 1, 'scan_ref' => $scan_ref, 'entry_fingerprint' => $entry_one_fp, 'analysis_contract_version' => 1, 'analysis_policy_fingerprint' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa' ) ); source_scan_analysis_same( 'ok', $inspect['state'], 'inspect finds immutable evidence' ); source_scan_analysis_assert( false === strpos( serialize( $inspect ), str_repeat( 'c', 64 ) ) && false === strpos( serialize( $inspect ), 'candidate' ) && array_key_exists( 'content_fingerprint_present', $inspect['analysis'] ), 'inspect redacts content and candidate details' );
$review = $store->review_status( array( 'schema_version' => 1, 'scan_ref' => $scan_ref, 'analysis_contract_version' => 1, 'analysis_policy_fingerprint' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa' ) ); source_scan_analysis_same( 'current', $review['review_status'], 'complete exact analysis coverage is current' ); source_scan_analysis_same( 2, $review['counts']['analysed_count'], 'review counts analysed entries only' ); source_scan_analysis_same( 2, $review['counts']['complete_count'], 'review projects complete count' );
$db->sessions[7]['traversal_contract_version'] = 2; $db->sessions[7]['cursor_state'] = $completed_cursor_v2['payload']; $db->sessions[7]['cursor_fingerprint'] = $completed_cursor_v2['fingerprint'];
$v2_review = $store->review_status( array( 'schema_version' => 1, 'scan_ref' => $scan_ref, 'analysis_contract_version' => 1, 'analysis_policy_fingerprint' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa' ) ); source_scan_analysis_same( 'current', $v2_review['review_status'], 'canonical completed cursor-v2 preserves analysis authority' );
$db->sessions[7]['traversal_contract_version'] = 3; $db->sessions[7]['cursor_state'] = $completed_cursor_v3['payload']; $db->sessions[7]['cursor_fingerprint'] = $completed_cursor_v3['fingerprint'];
$v3_review = $store->review_status( array( 'schema_version' => 1, 'scan_ref' => $scan_ref, 'analysis_contract_version' => 1, 'analysis_policy_fingerprint' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa' ) ); source_scan_analysis_same( 'current', $v3_review['review_status'], 'canonical completed cursor-v3 preserves analysis authority' );
$db->sessions[7]['traversal_contract_version'] = 1; $db->sessions[7]['cursor_state'] = $completed_cursor['payload']; $db->sessions[7]['cursor_fingerprint'] = $completed_cursor['fingerprint'];
$db->objects[11]['observation_revision'] = 2; $stale = $store->review_status( array( 'schema_version' => 1, 'scan_ref' => $scan_ref, 'analysis_contract_version' => 1, 'analysis_policy_fingerprint' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa' ) ); source_scan_analysis_same( 'stale', $stale['review_status'], 'review becomes stale on observation revision drift' );
$db->objects[11]['observation_revision'] = 1;
$finding_entry_fingerprint = hash( 'sha256', 'disposable-finding-entry' );
$finding_reason = 'unreadable';
$finding_evidence = hash( 'sha256', "free-library/source-scan-finding-evidence/v1\0{$finding_entry_fingerprint}\0{$finding_reason}" );
$db->seed_entry( array( 'id' => 23, 'scan_id' => 7, 'entry_fingerprint' => $finding_entry_fingerprint, 'source_object_id' => null, 'source_object_observation_revision' => null, 'entry_state' => 'finding', 'evidence_fingerprint' => $finding_evidence, 'reason_code' => $finding_reason, 'created_at' => $timestamp ) );
$db->sessions[7]['examined_count'] = 3;
$db->sessions[7]['finding_count'] = 1;
$finding_review = $store->review_status( array( 'schema_version' => 1, 'scan_ref' => $scan_ref, 'analysis_contract_version' => 1, 'analysis_policy_fingerprint' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa' ) ); source_scan_analysis_same( 'current', $finding_review['review_status'], 'canonical findings are excluded from otherwise current analysis coverage' );
$db->entries[23]['evidence_fingerprint'] = hash( 'sha256', 'tampered-finding-evidence' );
$finding_invalid = $store->review_status( array( 'schema_version' => 1, 'scan_ref' => $scan_ref, 'analysis_contract_version' => 1, 'analysis_policy_fingerprint' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa' ) ); source_scan_analysis_same( 'invalid', $finding_invalid['review_status'], 'finding evidence is recomputed rather than length-validated' );
$db->entries[23]['evidence_fingerprint'] = $finding_evidence;
$review_for = static function ( string $ref ) use ( $store ): array {
	return $store->review_status( array( 'schema_version' => 1, 'scan_ref' => $ref, 'analysis_contract_version' => 1, 'analysis_policy_fingerprint' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa' ) );
};
$sparse_session = static function ( int $id, string $ref, int $examined, int $observed, int $findings ) use ( $db, $source_uuid, $timestamp, $completed_cursor ): void {
	$db->seed_session( array( 'id' => $id, 'scan_ref' => $ref, 'scan_fingerprint' => hash( 'sha256', $ref ), 'source_id' => 1, 'source_configuration_generation' => 1, 'traversal_contract_version' => 1, 'traversal_policy_fingerprint' => hash( 'sha256', 'analysis-store-test-traversal-policy' ), 'lifecycle_state' => 'completed', 'revision' => 3, 'cursor_state' => $completed_cursor['payload'], 'cursor_fingerprint' => $completed_cursor['fingerprint'], 'examined_count' => $examined, 'observed_count' => $observed, 'finding_count' => $findings, 'created_by' => 9, 'updated_by' => 9, 'created_at' => $timestamp, 'updated_at' => $timestamp, 'completed_at' => $timestamp ) );
};
$sparse_session( 8, 'scan_v1_analysis_sparse_one', 1, 1, 0 );
$sparse_one = $review_for( 'scan_v1_analysis_sparse_one' );
source_scan_analysis_same( 'current', $sparse_one['review_status'], 'an unchanged one-object discovery scan with no entry rows is not invalid' );
source_scan_analysis_same( 0, $sparse_one['counts']['observed_count'], 'a sparse unchanged scan reports no observed entry rows' );
$sparse_session( 9, 'scan_v1_analysis_sparse_repeat', 2, 2, 0 );
$db->seed_entry( array( 'id' => 24, 'scan_id' => 9, 'entry_fingerprint' => $entry_one_fp, 'source_object_id' => 11, 'source_object_observation_revision' => 1, 'entry_state' => 'observed', 'evidence_fingerprint' => $object_one['evidence_fingerprint'], 'reason_code' => null, 'created_at' => $timestamp ) );
$sparse_repeat = $review_for( 'scan_v1_analysis_sparse_repeat' );
source_scan_analysis_same( 'incomplete', $sparse_repeat['review_status'], 'a repeated-sighting discovery scan with one entry row is not invalid' );
source_scan_analysis_same( 1, $sparse_repeat['counts']['observed_count'], 'a repeated-sighting scan reports its one recorded observation' );
$sparse_session( 10, 'scan_v1_analysis_sparse_excess', 1, 1, 0 );
$db->seed_entry( array( 'id' => 25, 'scan_id' => 10, 'entry_fingerprint' => $entry_one_fp, 'source_object_id' => 11, 'source_object_observation_revision' => 1, 'entry_state' => 'observed', 'evidence_fingerprint' => $object_one['evidence_fingerprint'], 'reason_code' => null, 'created_at' => $timestamp ) );
$db->seed_entry( array( 'id' => 26, 'scan_id' => 10, 'entry_fingerprint' => $entry_two_fp, 'source_object_id' => 12, 'source_object_observation_revision' => 1, 'entry_state' => 'observed', 'evidence_fingerprint' => $object_two['evidence_fingerprint'], 'reason_code' => null, 'created_at' => $timestamp ) );
source_scan_analysis_same( 'invalid', $review_for( 'scan_v1_analysis_sparse_excess' )['review_status'], 'a scan with more entry rows than its counts is still invalid' );
$sparse_session( 11, 'scan_v1_analysis_double_sighting', 1, 0, 1 );
$double_entry_fingerprint = hash( 'sha256', 'disposable-double-sighting-entry' );
$db->seed_entry( array( 'id' => 27, 'scan_id' => 11, 'entry_fingerprint' => $double_entry_fingerprint, 'source_object_id' => null, 'source_object_observation_revision' => null, 'entry_state' => 'finding', 'evidence_fingerprint' => hash( 'sha256', "free-library/source-scan-finding-evidence/v1\0{$double_entry_fingerprint}\0double_sighting" ), 'reason_code' => 'double_sighting', 'created_at' => $timestamp ) );
source_scan_analysis_same( 'current', $review_for( 'scan_v1_analysis_double_sighting' )['review_status'], 'a completed finding-only double_sighting page passes the analysis review' );
$db->fail_next_read = 'source_scan_sessions';
$uncertain_review = $store->review_status( array( 'schema_version' => 1, 'scan_ref' => $scan_ref, 'analysis_contract_version' => 1, 'analysis_policy_fingerprint' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa' ) ); source_scan_analysis_same( 'unavailable', $uncertain_review['state'], 'uncertain review reads fail closed as unavailable' ); source_scan_analysis_same( 'transient_failure', $uncertain_review['reason_code'], 'uncertain review uses the finite transient reason' );
$not_ready = new Free_Library_Source_Scan_Analysis_Store( $db, 'wp_', static function (): array { return array(); } ); source_scan_analysis_same( 'not_ready', $not_ready->inspect( array( 'schema_version' => 1, 'scan_ref' => $scan_ref, 'entry_fingerprint' => $entry_one_fp, 'analysis_contract_version' => 1, 'analysis_policy_fingerprint' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa' ) )['reason_code'], 'schema v12 verification is a hard read gate' );
source_scan_analysis_same( $writes + 5, $db->write_count, 'failed validation never writes and only four analyses plus one candidate were persisted' );

$fault_uuid_counter = 0;
$fault_uuid = static function () use ( &$fault_uuid_counter ) {
	++$fault_uuid_counter;
	return sprintf( '99999999-9999-4999-8999-%012x', $fault_uuid_counter );
};
$commit_fault_store = new Free_Library_Source_Scan_Analysis_Store( $db, 'wp_', $verifier, $fault_uuid, static function () use ( $timestamp ) { return $timestamp; } );
$db->commit_mode = 'open';
$db->rollback_mode = 'false';
$commit_fault_starts = $db->transaction_start_count;
$commit_fault_rollbacks = $db->rollback_count;
$commit_fault_result = $commit_fault_store->record( $request( $entry_one_fp, $analysis( str_repeat( 'e', 64 ) ), str_repeat( 'e', 64 ) ) );
source_scan_analysis_same( 'rollback_unconfirmed', $commit_fault_result['reason_code'], 'a failed commit with an unconfirmed rollback reports rollback_unconfirmed' );
source_scan_analysis_same( 'unavailable', $commit_fault_result['state'], 'an unconfirmed rollback is an unavailable outcome' );
source_scan_analysis_same( $commit_fault_rollbacks + 1, $db->rollback_count, 'the failed commit issues exactly one rollback' );
$db->in_transaction = false;
$commit_fault_writes = $db->write_count;
$refused_after_commit = $commit_fault_store->record( $request( $entry_one_fp, $analysis( str_repeat( 'e', 64 ) ), str_repeat( 'f', 64 ) ) );
source_scan_analysis_same( $commit_fault_starts + 1, $db->transaction_start_count, 'after an unconfirmed rollback no further START TRANSACTION is issued' );
source_scan_analysis_same( $commit_fault_writes, $db->write_count, 'after an unconfirmed rollback no further write is issued' );
source_scan_analysis_same( 'transient_failure', $refused_after_commit['reason_code'], 'the refused operation reports its finite begin failure' );

$throw_fault_store = new Free_Library_Source_Scan_Analysis_Store( $db, 'wp_', $verifier, $fault_uuid, static function () use ( $timestamp ) { return $timestamp; } );
$db->fail_next_write = 'analysis_insert';
$db->rollback_mode = 'throw';
$throw_fault_starts = $db->transaction_start_count;
$throw_fault_result = $throw_fault_store->record( $request( $entry_one_fp, $analysis( str_repeat( 'e', 64 ) ), str_repeat( 'd', 64 ) ) );
source_scan_analysis_same( 'rollback_unconfirmed', $throw_fault_result['reason_code'], 'a mid-operation write failure whose rollback throws reports rollback_unconfirmed: ' . var_export( $throw_fault_result, true ) );
source_scan_analysis_same( 'unavailable', $throw_fault_result['state'], 'a throwing rollback is an unavailable outcome' );
$db->in_transaction = false;
$throw_fault_writes = $db->write_count;
$refused_after_throw = $throw_fault_store->record( $request( $entry_one_fp, $analysis( str_repeat( 'e', 64 ) ), str_repeat( 'f', 64 ) ) );
source_scan_analysis_same( $throw_fault_starts + 1, $db->transaction_start_count, 'after a throwing rollback no further START TRANSACTION is issued' );
source_scan_analysis_same( $throw_fault_writes, $db->write_count, 'after a throwing rollback no further write is issued' );
source_scan_analysis_same( 'transient_failure', $refused_after_throw['reason_code'], 'the refused operation after a throw reports its finite begin failure' );

fwrite( STDOUT, "source-scan-analysis-store: ok\n" );
