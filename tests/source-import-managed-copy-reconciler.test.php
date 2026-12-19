<?php
/**
 * Focused acceptance coverage for detached known managed-copy reconciliation.
 */
declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

require_once dirname( __DIR__ ) . '/free-library/includes/core/interface-free-library-blob-store.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-import-application-reconciliation-contract.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-managed-blob-stat-probe.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-import-managed-copy-reconciler.php';

function managed_copy_reconciler_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function managed_copy_reconciler_same( $expected, $actual, string $message ): void {
	managed_copy_reconciler_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

function managed_copy_reconciler_uuid( int $suffix ): string {
	return sprintf( '123e4567-e89b-42d3-a456-426614174%03d', $suffix );
}

function managed_copy_reconciler_request( int $revision = 2 ): array {
	return array(
		'schema_version'    => 1,
		'application_ref'   => 'import_application_v1_' . managed_copy_reconciler_uuid( 1 ),
		'expected_revision' => $revision,
	);
}

function managed_copy_reconciler_application( int $revision = 2, string $recovery = 'none' ): array {
	return array(
		'application_ref' => 'import_application_v1_' . managed_copy_reconciler_uuid( 1 ),
		'revision'        => $revision,
		'lifecycle_state' => 2 === $revision ? 'copying' : 'blob_ready',
		'recovery_state'  => $recovery,
		'strategy'        => 'copy_to_managed_blob',
		'created_at'      => '2026-08-29 10:00:00',
		'updated_at'      => 2 === $revision ? '2026-08-29 10:01:00' : '2026-08-29 10:02:00',
		'prepared_at'     => '2026-08-29 10:00:00',
		'blob_ready_at'   => 3 === $revision ? '2026-08-29 10:02:00' : null,
		'applied_at'      => null,
	);
}

function managed_copy_reconciler_blob( string $suffix = '0' ): array {
	return array(
		'schema_version'  => 1,
		'blob_id'         => managed_copy_reconciler_uuid( 10 + (int) $suffix ),
		'store_kind'      => 'local_private',
		'integrity'       => array( 'algorithm' => 'sha256', 'fingerprint' => str_repeat( 'a', 64 ) ),
		'lifecycle_state' => 'available',
	);
}

final class Managed_Copy_Reconciler_Test_Store implements Free_Library_Blob_Store {
	/** @var mixed */
	public $stat_result;
	public int $stat_calls = 0;
	public int $put_calls = 0;
	public int $open_read_calls = 0;
	public int $delete_calls = 0;

	public function descriptor(): array {
		return array();
	}

	public function put( array $request ): array {
		unset( $request );
		++$this->put_calls;
		return array();
	}

	public function stat( array $reference ): array {
		unset( $reference );
		++$this->stat_calls;
		if ( $this->stat_result instanceof Throwable ) {
			throw $this->stat_result;
		}
		return is_array( $this->stat_result ) ? $this->stat_result : array();
	}

	public function open_read( array $reference, array $context ): array {
		unset( $reference, $context );
		++$this->open_read_calls;
		return array();
	}

	public function request_delete( array $reference, array $audit ): array {
		unset( $reference, $audit );
		++$this->delete_calls;
		return array();
	}
}

final class Managed_Copy_Reconciler_Test_Journal {
	/** @var mixed */
	public $load_result;
	/** @var mixed */
	public $record_result;
	public int $load_calls = 0;
	public int $record_calls = 0;
    /** @var array<int,array<string,mixed>> */
	public array $record_receipts = array();
	/** @var mixed */
	public $load_throw;
	/** @var mixed */
	public $record_throw;

	public function load_copy_authority( array $request, $actor ): array {
		$this->load_calls++;
		if ( $this->load_throw instanceof Throwable ) {
			throw $this->load_throw;
		}
		unset( $request, $actor );
		return is_array( $this->load_result ) ? $this->load_result : array();
	}

	public function record_known_blob( array $receipt, $actor ): array {
		$this->record_calls++;
		$this->record_receipts[] = $receipt;
		if ( $this->record_throw instanceof Throwable ) {
			throw $this->record_throw;
		}
		unset( $receipt, $actor );
		return is_array( $this->record_result ) ? $this->record_result : array();
	}
}

function managed_copy_reconciler_current_authority( Managed_Copy_Reconciler_Test_Store $store, ?array $blob = null ): array {
	return array(
		'schema_version' => 1,
		'state'          => 'ok',
		'authority'      => array(
			'application'                     => managed_copy_reconciler_application(),
			'application_fingerprint'         => str_repeat( 'b', 64 ),
			'scan_ref'                        => 'scan_v1_' . managed_copy_reconciler_uuid( 2 ),
			'entry_fingerprint'               => str_repeat( 'c', 64 ),
			'source_uuid'                     => managed_copy_reconciler_uuid( 3 ),
			'source_configuration_generation' => 4,
			'store'                           => $store,
			'managed_blob_ref'                => $blob,
		),
		'reason_code'    => 'accepted',
	);
}

function managed_copy_reconciler_recovery_authority( Managed_Copy_Reconciler_Test_Store $store, array $blob, int $revision = 2 ): array {
	return array(
		'schema_version' => 1,
		'state'          => 'recovery_required',
		'authority'      => array(
			'application'      => managed_copy_reconciler_application( $revision ),
			'stat_probe'       => new Free_Library_Managed_Blob_Stat_Probe( $store ),
			'managed_blob_ref' => $blob,
		),
		'reason_code'    => 'conflict',
	);
}

function managed_copy_reconciler_recovery_result( int $revision = 2 ): array {
	return array(
		'schema_version' => 1,
		'state'          => 'recovery_required',
		'application'    => managed_copy_reconciler_application( $revision, 'known_blob' ),
		'reason_code'    => 'conflict',
	);
}

$class = 'Free_Library_Source_Import_Managed_Copy_Reconciler';
$reflection = new ReflectionClass( $class );
managed_copy_reconciler_assert( $reflection->isFinal(), 'reconciler is final' );
managed_copy_reconciler_assert( null !== $reflection->getMethod( 'reconcile' ), 'reconciler exposes reconcile()' );
$schema = $class::schema();
managed_copy_reconciler_same( 1, $schema['schema_version'], 'schema version is one' );
managed_copy_reconciler_same( 'require_only_trusted_managed_copy_reconciliation', $schema['posture'], 'schema posture is require-only' );
managed_copy_reconciler_same( false, $schema['transport_safe'], 'reconciler is not transport-safe' );
managed_copy_reconciler_same( true, $schema['transport_free'], 'reconciler is transport-free' );
managed_copy_reconciler_same( true, $schema['stat_only'], 'reconciler is stat-only' );
managed_copy_reconciler_same( false, $schema['runtime_registration'], 'reconciler has no runtime registration' );

try {
	new $class( new stdClass() );
	managed_copy_reconciler_assert( false, 'malformed journal dependency must be rejected' );
} catch ( InvalidArgumentException $exception ) {
	managed_copy_reconciler_assert( '' !== $exception->getMessage(), 'dependency rejection is explicit' );
}

$store = new Managed_Copy_Reconciler_Test_Store();
$journal = new Managed_Copy_Reconciler_Test_Journal();
$journal->load_result = managed_copy_reconciler_current_authority( $store );
$reconciler = new $class( $journal );
$request = managed_copy_reconciler_request();
$request_before = $request;
$current = $reconciler->reconcile( $request, 7 );
managed_copy_reconciler_same( $request_before, $request, 'reconcile does not mutate the request' );
managed_copy_reconciler_same( 'current', $current['state'], 'clean authority is current' );
managed_copy_reconciler_same( 'accepted', $current['reason_code'], 'clean authority is accepted' );
managed_copy_reconciler_same( $journal->load_result['authority']['application'], $current['application'], 'clean authority returns the exact application descriptor' );
managed_copy_reconciler_same( 1, $journal->load_calls, 'clean authority loads once' );
managed_copy_reconciler_same( 0, $journal->record_calls, 'clean authority does not record a marker' );
managed_copy_reconciler_same( 0, $store->stat_calls, 'clean authority does not stat' );

$malformed_blob_ready_current = managed_copy_reconciler_current_authority( new Managed_Copy_Reconciler_Test_Store() );
$malformed_blob_ready_current['authority']['application'] = managed_copy_reconciler_application( 3 );
$journal = new Managed_Copy_Reconciler_Test_Journal();
$journal->load_result = $malformed_blob_ready_current;
$reconciler = new $class( $journal );
$malformed_blob_ready_result = $reconciler->reconcile( managed_copy_reconciler_request( 3 ), 7 );
managed_copy_reconciler_same( 'unavailable', $malformed_blob_ready_result['state'], 'blob-ready current authority requires its exact available blob reference' );
managed_copy_reconciler_same( 'transient_failure', $malformed_blob_ready_result['reason_code'], 'missing blob-ready authority fails closed' );

$blob = managed_copy_reconciler_blob();
$store = new Managed_Copy_Reconciler_Test_Store();
$store->stat_result = array( 'schema_version' => 1, 'state' => 'ok', 'managed_blob_ref' => $blob, 'reason_code' => 'accepted' );
$journal = new Managed_Copy_Reconciler_Test_Journal();
$journal->load_result = managed_copy_reconciler_recovery_authority( $store, $blob );
$journal->record_result = managed_copy_reconciler_recovery_result();
$reconciler = new $class( $journal );
$recovered = $reconciler->reconcile( managed_copy_reconciler_request(), 7 );
managed_copy_reconciler_same( $journal->record_result, $recovered, 'recovery returns the exact valid journal result' );
managed_copy_reconciler_same( 1, $store->stat_calls, 'recovery stats exactly once' );
managed_copy_reconciler_same( 1, $journal->record_calls, 'recovery records exactly once' );
managed_copy_reconciler_same( array( 'schema_version', 'application_ref', 'expected_revision', 'managed_blob_ref' ), array_keys( $journal->record_receipts[0] ), 'record receives only the trusted marker receipt' );
managed_copy_reconciler_same( $blob, $journal->record_receipts[0]['managed_blob_ref'], 'record receives the exact stat-probed blob reference' );
managed_copy_reconciler_same( 0, $store->put_calls + $store->open_read_calls + $store->delete_calls, 'reconciliation never mutates or opens the provider' );

$stat_failures = array(
	array( 'schema_version' => 1, 'state' => 'unavailable', 'managed_blob_ref' => null, 'reason_code' => 'not_found' ),
	array( 'schema_version' => 1, 'state' => 'unavailable', 'managed_blob_ref' => null, 'reason_code' => 'not_ready' ),
	array( 'schema_version' => 1, 'state' => 'unavailable', 'managed_blob_ref' => null, 'reason_code' => 'transient_failure' ),
	array( 'schema_version' => 1, 'state' => 'conflict', 'managed_blob_ref' => null, 'reason_code' => 'conflict' ),
	array( 'schema_version' => 1, 'state' => 'ok', 'managed_blob_ref' => $blob, 'reason_code' => 'not_accepted' ),
	array( 'schema_version' => 1, 'state' => 'ok', 'managed_blob_ref' => $blob, 'reason_code' => 'accepted', 'unexpected' => true ),
	new RuntimeException( 'stat failure' ),
);
foreach ( $stat_failures as $failure ) {
	$store = new Managed_Copy_Reconciler_Test_Store();
	$store->stat_result = $failure;
	$journal = new Managed_Copy_Reconciler_Test_Journal();
	$journal->load_result = managed_copy_reconciler_recovery_authority( $store, $blob );
	$reconciler = new $class( $journal );
	$result = $reconciler->reconcile( managed_copy_reconciler_request(), 7 );
	managed_copy_reconciler_assert( Free_Library_Source_Import_Application_Reconciliation_Contract::valid_result( $result ), 'stat failure remains a valid redacted result' );
	managed_copy_reconciler_assert( in_array( $result['state'], array( 'unavailable', 'conflict' ), true ), 'stat failure is unavailable or conflict' );
	managed_copy_reconciler_same( 0, $journal->record_calls, 'stat failure performs no marker write' );
	managed_copy_reconciler_same( 1, $store->stat_calls, 'each stat failure probes once' );
}

$mismatched = $blob;
$mismatched['blob_id'] = managed_copy_reconciler_uuid( 19 );
$store = new Managed_Copy_Reconciler_Test_Store();
$store->stat_result = array( 'schema_version' => 1, 'state' => 'ok', 'managed_blob_ref' => $mismatched, 'reason_code' => 'accepted' );
$journal = new Managed_Copy_Reconciler_Test_Journal();
$journal->load_result = managed_copy_reconciler_recovery_authority( $store, $blob );
$reconciler = new $class( $journal );
$mismatch = $reconciler->reconcile( managed_copy_reconciler_request(), 7 );
managed_copy_reconciler_same( 'conflict', $mismatch['state'], 'a changed successful stat conflicts' );
managed_copy_reconciler_same( 0, $journal->record_calls, 'a changed stat performs no marker write' );

$malformed_authorities = array(
	array( 'schema_version' => 1, 'state' => 'ok', 'authority' => null, 'reason_code' => 'accepted' ),
	array( 'schema_version' => 1, 'state' => 'recovery_required', 'authority' => array(), 'reason_code' => 'conflict' ),
	array( 'schema_version' => 2, 'state' => 'ok', 'authority' => null, 'reason_code' => 'accepted' ),
	array( 'schema_version' => 1, 'state' => 'failed', 'authority' => null, 'reason_code' => 'not_found' ),
);
foreach ( $malformed_authorities as $authority_result ) {
	$journal = new Managed_Copy_Reconciler_Test_Journal();
	$journal->load_result = $authority_result;
	$reconciler = new $class( $journal );
	$result = $reconciler->reconcile( managed_copy_reconciler_request(), 7 );
	managed_copy_reconciler_assert( Free_Library_Source_Import_Application_Reconciliation_Contract::valid_result( $result ), 'malformed journal authority remains a valid result' );
	managed_copy_reconciler_same( 0, $journal->record_calls, 'malformed authority performs no marker write' );
}

$journal = new Managed_Copy_Reconciler_Test_Journal();
$journal->load_throw = new RuntimeException( 'journal failure' );
$reconciler = new $class( $journal );
$journal_failure = $reconciler->reconcile( managed_copy_reconciler_request(), 7 );
managed_copy_reconciler_same( 'unavailable', $journal_failure['state'], 'throwing authority is unavailable' );
managed_copy_reconciler_same( 'transient_failure', $journal_failure['reason_code'], 'throwing authority is transient' );

$journal = new Managed_Copy_Reconciler_Test_Journal();
$journal->load_result = managed_copy_reconciler_recovery_authority( $store, $blob );
$store->stat_result = array( 'schema_version' => 1, 'state' => 'ok', 'managed_blob_ref' => $blob, 'reason_code' => 'accepted' );
$journal->record_throw = new RuntimeException( 'record failure' );
$reconciler = new $class( $journal );
$record_failure = $reconciler->reconcile( managed_copy_reconciler_request(), 7 );
managed_copy_reconciler_same( 'unavailable', $record_failure['state'], 'throwing marker journal is unavailable' );
managed_copy_reconciler_same( 'transient_failure', $record_failure['reason_code'], 'throwing marker journal is transient' );

$journal = new Managed_Copy_Reconciler_Test_Journal();
$journal->load_result = managed_copy_reconciler_recovery_authority( $store, $blob );
$store->stat_result = array( 'schema_version' => 1, 'state' => 'ok', 'managed_blob_ref' => $blob, 'reason_code' => 'accepted' );
$journal->record_result = array( 'schema_version' => 1, 'state' => 'recovery_required', 'application' => null, 'reason_code' => 'conflict' );
$reconciler = new $class( $journal );
$malformed_record = $reconciler->reconcile( managed_copy_reconciler_request(), 7 );
managed_copy_reconciler_same( 'unavailable', $malformed_record['state'], 'malformed marker journal is unavailable' );
managed_copy_reconciler_same( 'transient_failure', $malformed_record['reason_code'], 'malformed marker journal is transient' );

$journal = new Managed_Copy_Reconciler_Test_Journal();
$journal->load_result = managed_copy_reconciler_recovery_authority( $store, $blob );
$store->stat_result = array( 'schema_version' => 1, 'state' => 'ok', 'managed_blob_ref' => $blob, 'reason_code' => 'accepted' );
$journal->record_result = array( 'schema_version' => 1, 'state' => 'current', 'application' => managed_copy_reconciler_application(), 'reason_code' => 'accepted' );
$reconciler = new $class( $journal );
$impossible_record_state = $reconciler->reconcile( managed_copy_reconciler_request(), 7 );
managed_copy_reconciler_same( 'unavailable', $impossible_record_state['state'], 'record-known-blob cannot fabricate the composer-owned current state' );
managed_copy_reconciler_same( 'transient_failure', $impossible_record_state['reason_code'], 'impossible marker journal state fails closed' );

$journal = new Managed_Copy_Reconciler_Test_Journal();
$journal->load_result = managed_copy_reconciler_recovery_authority( $store, $blob );
$store->stat_result = array( 'schema_version' => 1, 'state' => 'ok', 'managed_blob_ref' => $blob, 'reason_code' => 'accepted' );
$journal->record_result = array( 'schema_version' => 1, 'state' => 'failed', 'application' => null, 'reason_code' => 'forbidden' );
$reconciler = new $class( $journal );
$impossible_record_failure = $reconciler->reconcile( managed_copy_reconciler_request(), 7 );
managed_copy_reconciler_same( 'unavailable', $impossible_record_failure['state'], 'validated marker recording cannot fabricate a terminal forbidden result' );
managed_copy_reconciler_same( 'transient_failure', $impossible_record_failure['reason_code'], 'operation-impossible marker failure remains retriable' );

$journal = new Managed_Copy_Reconciler_Test_Journal();
$journal->load_result = managed_copy_reconciler_current_authority( new Managed_Copy_Reconciler_Test_Store() );
$reconciler = new $class( $journal );
foreach ( array( array(), 0, '7', null ) as $invalid_case ) {
	$invalid_request = is_array( $invalid_case ) ? $invalid_case : managed_copy_reconciler_request();
	$invalid_actor = is_array( $invalid_case ) ? 7 : $invalid_case;
	$result = $reconciler->reconcile( $invalid_request, $invalid_actor );
	managed_copy_reconciler_same( 'failed', $result['state'], 'invalid request or actor fails closed' );
	managed_copy_reconciler_same( 'invalid_request', $result['reason_code'], 'invalid request or actor has a finite reason' );
}
managed_copy_reconciler_same( 0, $journal->load_calls, 'invalid request and actor perform no journal calls' );

fwrite( STDOUT, "source-import-managed-copy-reconciler: ok\n" );
