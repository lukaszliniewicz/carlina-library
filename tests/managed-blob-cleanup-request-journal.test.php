<?php
/** Focused bounded-database coverage for ADR-0054 P3-06e. */
define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
define( 'ARRAY_A', 'ARRAY_A' );
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-managed-blob-cleanup-request-journal.php';

function managed_blob_cleanup_journal_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function managed_blob_cleanup_journal_ready(): array {
	return array( 'verified' => true, 'phase' => 'verify', 'schema_version' => 13, 'target_schema_version' => 13, 'status' => 'verified', 'phase_state' => 'verified', 'schema_state' => 'ready', 'marker_state' => 'valid', 'marker_status' => 'ready', 'marker_schema_version' => 13, 'writes' => array( 'tables' => array(), 'options' => array() ), 'errors' => array() );
}

final class Managed_Blob_Cleanup_Journal_Fake_WPDB {
	public $last_error = '';
	public $managed_blobs = array();
	public $bindings = array();
	public $applications = array();
	public $jobs = array();
	public $requests = array();
	public $writes = 0;
	public $attempted_writes = 0;
	public $query_log = array();
	public $fail_get_results = false;
	public $fail_get_var = false;
	public $fail_insert = false;
	public $fail_start = false;
	public $fail_commit = false;
	public $durable_commit_failure = false;
	public $rollback_mode = null;
	public $rollback_count = 0;
	public $start_count = 0;
	public $in_transaction = false;
	private $prepared = array();
	private $sequence = 0;
	private $next_request_id = 1;
	private $snapshot = null;

	public function suppress_errors( $value = true ) { return false; }

	public function prepare( $sql, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$key = 'prepared_' . ++$this->sequence;
		$this->prepared[ $key ] = array( $sql, $args );
		return $key;
	}

	public function query( $query ) {
		$this->query_log[] = $query;
		$this->last_error = '';
		if ( 0 === strpos( $query, 'SAVEPOINT free_library_command_guard_' ) ) {
			return 0;
		}
		if ( 0 === strpos( $query, 'RELEASE SAVEPOINT free_library_command_guard_' ) ) {
			$this->last_error = 'SAVEPOINT does not exist';
			return false;
		}
		if ( 'START TRANSACTION' === $query ) {
			if ( $this->fail_start ) {
				$this->last_error = 'transaction failure';
				return false;
			}
			$this->snapshot = array( $this->requests, $this->writes, $this->attempted_writes );
			$this->in_transaction = true;
			++$this->start_count;
			return 0;
		}
		if ( 'ROLLBACK AND NO CHAIN NO RELEASE' === $query ) {
			++$this->rollback_count;
			if ( 'throw' === $this->rollback_mode ) {
				$this->rollback_mode = null;
				throw new RuntimeException( 'rollback transport failure' );
			}
			if ( 'error' === $this->rollback_mode ) {
				$this->rollback_mode = null;
				$this->last_error = 'rollback failure';
				return false;
			}
			if ( 'false' === $this->rollback_mode ) {
				$this->rollback_mode = null;
				return false;
			}
			if ( is_array( $this->snapshot ) ) {
				$this->requests = $this->snapshot[0];
				$this->writes = $this->snapshot[1];
				$this->attempted_writes = $this->snapshot[2];
			}
			$this->snapshot = null;
			$this->in_transaction = false;
			return 0;
		}
		if ( 'COMMIT AND NO CHAIN NO RELEASE' === $query ) {
			if ( $this->fail_commit ) {
				if ( $this->durable_commit_failure ) {
					$this->snapshot = null;
					$this->in_transaction = false;
					$this->fail_commit = false;
				}
				$this->last_error = 'commit failure';
				return false;
			}
			$this->snapshot = null;
			$this->in_transaction = false;
			return 0;
		}
		$entry = $this->prepared[ $query ] ?? null;
		if ( ! is_array( $entry ) ) {
			$this->last_error = 'unexpected query';
			return false;
		}
		list( $sql, $args ) = $entry;
		if ( 0 === strpos( $sql, 'INSERT INTO ' ) ) {
			++$this->attempted_writes;
			if ( $this->fail_insert ) {
				$this->last_error = 'duplicate or insert failure';
				return false;
			}
			$null_media = false !== strpos( $sql, ', NULL, ' );
			$media_index = $null_media ? null : 12;
			$lifecycle_index = $null_media ? 12 : 13;
			$audit_index = $null_media ? 16 : 17;
			$actor_index = $null_media ? 17 : 18;
			$created_index = $null_media ? 18 : 19;
			$updated_index = $null_media ? 19 : 20;
			$this->requests[] = array( 'id' => count( $this->requests ) + 1, 'request_uuid' => $args[0], 'request_intent_fingerprint' => $args[1], 'request_fingerprint' => $args[2], 'blob_uuid' => $args[3], 'blob_revision' => (int) $args[4], 'blob_snapshot_fingerprint' => $args[5], 'store_kind' => $args[6], 'store_ref_fingerprint' => $args[7], 'object_ref_fingerprint' => $args[8], 'integrity_algorithm' => $args[9], 'integrity_fingerprint' => $args[10], 'size_bytes' => (int) $args[11], 'media_type' => $null_media ? null : $args[ $media_index ], 'blob_lifecycle_state' => $args[ $lifecycle_index ], 'binding_reference_count' => 0, 'application_reference_count' => 0, 'cleanup_job_reference_count' => 0, 'reference_audit_fingerprint' => $args[ $audit_index ], 'actor_id' => (int) $args[ $actor_index ], 'lifecycle_state' => 'requested', 'revision' => 1, 'created_at' => $args[ $created_index ], 'updated_at' => $args[ $updated_index ] );
			++$this->writes;
			return 1;
		}
		$this->last_error = 'unexpected write';
		return false;
	}

	public function get_results( $query, $format = 'ARRAY_A' ) {
		$this->last_error = '';
		if ( $this->fail_get_results ) {
			$this->last_error = 'read failure';
			return false;
		}
		$entry = $this->prepared[ $query ] ?? null;
		if ( ! is_array( $entry ) ) {
			$this->last_error = 'unexpected read';
			return false;
		}
		list( $sql, $args ) = $entry;
		if ( false !== strpos( $sql, 'blob_cleanup_requests' ) ) {
			if ( false !== strpos( $sql, 'request_uuid = %s' ) ) {
				return array_values( array_filter( $this->requests, static function ( array $row ) use ( $args ): bool { return $row['request_uuid'] === $args[0]; } ) );
			}
			return array_values( array_filter( $this->requests, static function ( array $row ) use ( $args ): bool { return $row['blob_uuid'] === $args[0] && $row['blob_revision'] === (int) $args[1]; } ) );
		}
		if ( false !== strpos( $sql, 'managed_blobs' ) ) {
			return array_values( array_filter( $this->managed_blobs, static function ( array $row ) use ( $args ): bool { return $row['blob_uuid'] === $args[0]; } ) );
		}
		$this->last_error = 'unknown read';
		return false;
	}

	public function get_var( $query ) {
		$this->last_error = '';
		if ( $this->fail_get_var ) {
			$this->last_error = 'variable read failure';
			return null;
		}
		$entry = $this->prepared[ $query ] ?? null;
		if ( ! is_array( $entry ) ) {
			$this->last_error = 'unexpected variable read';
			return null;
		}
		list( $sql, $args ) = $entry;
		if ( false !== strpos( $sql, 'GET_LOCK' ) || false !== strpos( $sql, 'RELEASE_LOCK' ) ) {
			return 1;
		}
		if ( false !== strpos( $sql, 'catalogue_asset_bindings' ) ) {
			return $this->has_binding( $args[0] ) ? 1 : null;
		}
		if ( false !== strpos( $sql, 'source_import_application' ) ) {
			return $this->has_application( $args[0] ) ? 1 : null;
		}
		if ( false !== strpos( $sql, 'durable_jobs' ) ) {
			foreach ( $this->jobs as $job ) {
				if ( 'blob_cleanup' === ( $job['job_kind'] ?? null ) ) {
					return 1;
				}
			}
			return null;
		}
		$this->last_error = 'unknown variable read';
		return null;
	}

	public function get_row( $query, $format = 'ARRAY_A' ) {
		if ( 'SHOW ERRORS LIMIT 1' === $query ) {
			return array( 'Code' => 1305 );
		}
		$this->last_error = 'unexpected row read';
		return null;
	}

	private function has_binding( string $uuid ): bool { foreach ( $this->bindings as $row ) { if ( $uuid === ( $row['managed_blob_uuid'] ?? null ) ) { return true; } } return false; }
	private function has_application( string $uuid ): bool { foreach ( $this->applications as $row ) { if ( $uuid === ( $row['managed_blob_uuid'] ?? null ) ) { return true; } } return false; }
}

function managed_blob_cleanup_journal_blob( string $state = 'available', int $revision = 2 ): array {
	$object_fp = str_repeat( 'b', 64 );
	return array( 'id' => 1, 'blob_uuid' => '11111111-1111-4111-8111-111111111111', 'store_kind' => 'local_private', 'store_ref' => 'primary_store', 'store_ref_fingerprint' => hash( 'sha256', 'primary_store' ), 'object_ref' => 'put-v1-' . $object_fp, 'object_ref_fingerprint' => $object_fp, 'integrity_algorithm' => 'sha256', 'integrity_fingerprint' => str_repeat( 'c', 64 ), 'size_bytes' => 42, 'media_type' => 'application/pdf', 'lifecycle_state' => $state, 'revision' => $revision, 'created_by' => null, 'updated_by' => 7, 'created_at' => '2026-08-31 12:00:00', 'updated_at' => '2026-08-31 12:01:00' );
}

function managed_blob_cleanup_journal_request(): array {
	return array( 'schema_version' => 1, 'blob_ref' => array( 'schema_version' => 1, 'blob_id' => '11111111-1111-4111-8111-111111111111', 'blob_revision' => 2 ), 'actor' => 7 );
}

function managed_blob_cleanup_journal_factory( Managed_Blob_Cleanup_Journal_Fake_WPDB $db, $schema = null, string $uuid = '22222222-2222-4222-8222-222222222222' ): Free_Library_Managed_Blob_Cleanup_Request_Journal {
	$schema = null === $schema ? static function (): array { return managed_blob_cleanup_journal_ready(); } : $schema;
	$clock = static function (): string { return '2026-08-31 12:02:00'; };
	return new Free_Library_Managed_Blob_Cleanup_Request_Journal( $db, 'wp_', $schema, static function () use ( $uuid ): string { return $uuid; }, $clock );
}

$db = new Managed_Blob_Cleanup_Journal_Fake_WPDB();
$schema_calls = 0;
$inert = new Free_Library_Managed_Blob_Cleanup_Request_Journal( $db, 'wp_', static function () use ( &$schema_calls ): array { ++$schema_calls; return managed_blob_cleanup_journal_ready(); }, static function (): string { return '22222222-2222-4222-8222-222222222222'; }, static function (): string { return '2026-08-31 12:02:00'; } );
managed_blob_cleanup_journal_assert( 0 === $schema_calls && 0 === count( $db->query_log ) && 0 === $db->writes, 'constructor is inert' );
managed_blob_cleanup_journal_assert( ! in_array( 'put', get_class_methods( $inert ), true ) && ! in_array( 'stat', get_class_methods( $inert ), true ) && ! in_array( 'open_read', get_class_methods( $inert ), true ) && ! in_array( 'request_delete', get_class_methods( $inert ), true ), 'journal has no provider or store operation' );

$db->managed_blobs[] = managed_blob_cleanup_journal_blob();
$journal = managed_blob_cleanup_journal_factory( $db );
$request = managed_blob_cleanup_journal_request();
$accepted = $journal->request_cleanup( $request );
managed_blob_cleanup_journal_assert( Free_Library_Managed_Blob_Cleanup_Request_Contract::valid_result( $accepted ) && 'ok' === $accepted['state'] && 'accepted' === $accepted['reason_code'], 'available blob receives a requested cleanup record' );
managed_blob_cleanup_journal_assert( 1 === $db->writes && 1 === count( $db->requests ), 'success performs one durable insert' );
managed_blob_cleanup_journal_assert( array( 'schema_version', 'request_id', 'request_fingerprint', 'request_intent_fingerprint', 'blob_snapshot_fingerprint', 'reference_audit_fingerprint', 'lifecycle_state', 'revision' ) === array_keys( $accepted['cleanup_request'] ), 'success is exactly redacted' );
$writes = $db->writes;
$db->query_log = array();
$replay = $journal->request( $request );
managed_blob_cleanup_journal_assert( $accepted === $replay && $writes === $db->writes, 'exact replay returns identical result without writes' );
foreach ( $db->query_log as $query ) {
	managed_blob_cleanup_journal_assert( false === strpos( $query, 'managed_blobs' ) && false === strpos( $query, 'catalogue_asset_bindings' ) && false === strpos( $query, 'source_import_application' ) && false === strpos( $query, 'durable_jobs' ), 'exact replay does not query current blob or reference relations' );
}
$changed_actor = $request;
$changed_actor['actor'] = 8;
$changed = $journal->request_cleanup( $changed_actor );
managed_blob_cleanup_journal_assert( 'conflict' === $changed['state'] && 'conflict' === $changed['reason_code'] && $writes === $db->writes, 'changed actor cannot replay or write' );

$quarantined_db = new Managed_Blob_Cleanup_Journal_Fake_WPDB();
$quarantined_db->managed_blobs[] = managed_blob_cleanup_journal_blob( 'quarantined', 2 );
$quarantined = managed_blob_cleanup_journal_factory( $quarantined_db )->request_cleanup( $request );
managed_blob_cleanup_journal_assert( 'ok' === $quarantined['state'] && 'accepted' === $quarantined['reason_code'], 'quarantined revision-2 blob is eligible' );
$pending_db = new Managed_Blob_Cleanup_Journal_Fake_WPDB();
$pending_db->managed_blobs[] = managed_blob_cleanup_journal_blob( 'pending', 1 );
$pending_request = $request;
$pending_request['blob_ref']['blob_revision'] = 1;
$pending_result = managed_blob_cleanup_journal_factory( $pending_db )->request_cleanup( $pending_request );
managed_blob_cleanup_journal_assert( 'retained' === $pending_result['state'] && 'in_flight' === $pending_result['reason_code'] && 0 === $pending_db->writes, 'pending blob is retained in flight' );
$pending_mismatch = managed_blob_cleanup_journal_factory( $pending_db )->request_cleanup( $request );
managed_blob_cleanup_journal_assert( 'conflict' === $pending_mismatch['state'] && 0 === $pending_db->writes, 'pending blob revision mismatch conflicts without a write' );

foreach ( array( 'binding', 'application', 'job' ) as $family ) {
	$blocked_db = new Managed_Blob_Cleanup_Journal_Fake_WPDB();
	$blocked_db->managed_blobs[] = managed_blob_cleanup_journal_blob();
	if ( 'binding' === $family ) {
		$blocked_db->bindings[] = array( 'managed_blob_uuid' => $request['blob_ref']['blob_id'], 'state' => 'quarantined' );
	} elseif ( 'application' === $family ) {
		$blocked_db->applications[] = array( 'managed_blob_uuid' => $request['blob_ref']['blob_id'], 'lifecycle_state' => 'applied', 'recovery_state' => 'malformed' );
	} else {
		$blocked_db->jobs[] = array( 'job_kind' => 'blob_cleanup', 'state' => 'succeeded' );
	}
	$blocked = managed_blob_cleanup_journal_factory( $blocked_db )->request_cleanup( $request );
	managed_blob_cleanup_journal_assert( 'retained' === $blocked['state'] && 'referenced' === $blocked['reason_code'] && 0 === $blocked_db->writes, "{$family} reference blocks cleanup request" );
}

$malformed_db = new Managed_Blob_Cleanup_Journal_Fake_WPDB();
$malformed = managed_blob_cleanup_journal_blob();
$malformed['store_ref_fingerprint'] = str_repeat( 'd', 64 );
$malformed_db->managed_blobs[] = $malformed;
$malformed_result = managed_blob_cleanup_journal_factory( $malformed_db )->request_cleanup( $request );
managed_blob_cleanup_journal_assert( 'conflict' === $malformed_result['state'] && 0 === $malformed_db->writes, 'tampered raw blob row fails closed' );

$faults = array();
$fault_db = new Managed_Blob_Cleanup_Journal_Fake_WPDB();
$fault_db->fail_get_results = true;
$faults[] = managed_blob_cleanup_journal_factory( $fault_db )->request_cleanup( $request );
$fault_db = new Managed_Blob_Cleanup_Journal_Fake_WPDB();
$fault_db->managed_blobs[] = managed_blob_cleanup_journal_blob();
$fault_db->fail_get_var = true;
$faults[] = managed_blob_cleanup_journal_factory( $fault_db )->request_cleanup( $request );
$fault_db = new Managed_Blob_Cleanup_Journal_Fake_WPDB();
$fault_db->managed_blobs[] = managed_blob_cleanup_journal_blob();
$fault_db->fail_insert = true;
$faults[] = managed_blob_cleanup_journal_factory( $fault_db )->request_cleanup( $request );
foreach ( $faults as $fault ) {
	managed_blob_cleanup_journal_assert( 'unavailable' === $fault['state'] && 'transient_failure' === $fault['reason_code'], 'database fault returns unavailable transient failure' );
}

$tamper_db = new Managed_Blob_Cleanup_Journal_Fake_WPDB();
$tamper_db->managed_blobs[] = managed_blob_cleanup_journal_blob();
$tamper_journal = managed_blob_cleanup_journal_factory( $tamper_db );
$tamper_journal->request_cleanup( $request );
foreach ( array( 'request_uuid', 'actor_id', 'request_fingerprint', 'request_intent_fingerprint', 'reference_audit_fingerprint', 'size_bytes', 'store_ref_fingerprint' ) as $field ) {
	$tamper_db->requests[0][ $field ] = 'request_uuid' === $field ? '33333333-3333-4333-8333-333333333333' : ( 'actor_id' === $field ? 8 : ( 'size_bytes' === $field ? 99 : ( 'request_intent_fingerprint' === $field ? str_repeat( 'e', 64 ) : ( 'request_fingerprint' === $field ? str_repeat( 'f', 64 ) : ( 'reference_audit_fingerprint' === $field ? str_repeat( 'a', 64 ) : str_repeat( '9', 64 ) ) ) ) ) );
	$tampered = $tamper_journal->request_cleanup( $request );
	managed_blob_cleanup_journal_assert( 'conflict' === $tampered['state'] && 'conflict' === $tampered['reason_code'], "tampered persisted {$field} fails exact replay" );
	$tamper_db->requests[0][ $field ] = 'request_uuid' === $field ? $accepted['cleanup_request']['request_id'] : ( 'actor_id' === $field ? 7 : ( 'request_fingerprint' === $field ? $accepted['cleanup_request']['request_fingerprint'] : ( 'request_intent_fingerprint' === $field ? $accepted['cleanup_request']['request_intent_fingerprint'] : ( 'reference_audit_fingerprint' === $field ? $accepted['cleanup_request']['reference_audit_fingerprint'] : ( 'size_bytes' === $field ? 42 : hash( 'sha256', 'primary_store' ) ) ) ) ) );
}

$abort_fault_db = new Managed_Blob_Cleanup_Journal_Fake_WPDB();
$abort_fault_db->managed_blobs[] = managed_blob_cleanup_journal_blob();
$abort_fault_db->fail_get_results = true;
$abort_fault_db->rollback_mode = 'false';
$abort_fault_journal = managed_blob_cleanup_journal_factory( $abort_fault_db );
$abort_fault_starts = $abort_fault_db->start_count;
$abort_fault_result = $abort_fault_journal->request_cleanup( $request );
managed_blob_cleanup_journal_assert( 'unavailable' === $abort_fault_result['state'] && 'transient_failure' === $abort_fault_result['reason_code'], 'an abort with a failed rollback reports transient_failure/unavailable' );
managed_blob_cleanup_journal_assert( 1 === $abort_fault_db->rollback_count, 'the abort issues exactly one rollback' );
$abort_fault_db->in_transaction = false;
$abort_fault_db->fail_get_results = false;
$abort_fault_writes = $abort_fault_db->writes;
$abort_fault_following = $abort_fault_journal->request_cleanup( $request );
managed_blob_cleanup_journal_assert( $abort_fault_starts + 1 === $abort_fault_db->start_count && $abort_fault_writes === $abort_fault_db->writes && 'unavailable' === $abort_fault_following['state'], 'after a failed abort rollback a following call issues no START TRANSACTION or write' );

$replay_fault_db = new Managed_Blob_Cleanup_Journal_Fake_WPDB();
$replay_fault_db->managed_blobs[] = managed_blob_cleanup_journal_blob();
$replay_fault_journal = managed_blob_cleanup_journal_factory( $replay_fault_db );
$replay_fault_first = $replay_fault_journal->request_cleanup( $request );
managed_blob_cleanup_journal_assert( 'ok' === $replay_fault_first['state'], 'the replay fixture persists its request' );
$replay_fault_db->rollback_mode = 'false';
$replay_fault_starts = $replay_fault_db->start_count;
$replay_fault_result = $replay_fault_journal->request_cleanup( $request );
managed_blob_cleanup_journal_assert( $replay_fault_first !== $replay_fault_result && 'unavailable' === $replay_fault_result['state'] && 'transient_failure' === $replay_fault_result['reason_code'], 'a replay with a failed rollback does not return the replay' );
$replay_fault_db->in_transaction = false;
$replay_fault_writes = $replay_fault_db->writes;
$replay_fault_following = $replay_fault_journal->request_cleanup( $request );
managed_blob_cleanup_journal_assert( $replay_fault_starts + 1 === $replay_fault_db->start_count && $replay_fault_writes === $replay_fault_db->writes && 'unavailable' === $replay_fault_following['state'], 'after a failed replay rollback a following call issues no START TRANSACTION or write' );

$retry_fault_db = new Managed_Blob_Cleanup_Journal_Fake_WPDB();
$retry_fault_db->managed_blobs[] = managed_blob_cleanup_journal_blob();
$retry_fault_db->fail_insert = true;
$retry_fault_db->rollback_mode = 'throw';
$retry_fault_journal = managed_blob_cleanup_journal_factory( $retry_fault_db );
$retry_fault_result = $retry_fault_journal->request_cleanup( $request );
managed_blob_cleanup_journal_assert( 'unavailable' === $retry_fault_result['state'] && 'transient_failure' === $retry_fault_result['reason_code'], 'the ambiguity retry after a throwing rollback fails closed' );
managed_blob_cleanup_journal_assert( 1 === $retry_fault_db->start_count && 0 === $retry_fault_db->writes, 'the ambiguity retry starts no second transaction and writes nothing' );

fwrite( STDOUT, "managed blob cleanup request journal tests passed\n" );
