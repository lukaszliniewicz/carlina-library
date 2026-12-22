<?php
/** Focused fake-port coverage for the one-step durable-job executor. */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
}
if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-durable-job-executor.php';

function durable_job_executor_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

final class Durable_Job_Executor_Test_Handler implements Free_Library_Durable_Job_Handler {
	public $result;
	public $throw = false;
	public $calls = 0;
	public $received = null;

	public function job_kind(): string { return 'source_observation'; }

	public function schema_version(): int { return 1; }

	public function handle( array $job_envelope ): array {
		++$this->calls;
		$this->received = $job_envelope;
		if ( $this->throw ) {
			throw new RuntimeException( 'private handler message must not escape' );
		}
		return $this->result;
	}
}

final class Durable_Job_Executor_Test_Store implements Free_Library_Durable_Job_Store {
	public $calls = array();
	public $inspect_results = array();
	public $transition_results = array();
	public $throw_methods = array();
	public $default_envelope;

	public function __construct( array $envelope ) {
		$this->default_envelope = $envelope;
	}

	public function enqueue( array $job_command ): array { return $this->unused( 'enqueue' ); }

	public function claim( array $job_claim_request ): array { return $this->unused( 'claim' ); }

	public function recover_expired_leases( array $job_recovery_request ): array { return $this->unused( 'recover_expired_leases' ); }

	public function inspect( array $job_locator ): array {
		$this->calls[] = array( 'inspect', $job_locator );
		if ( in_array( 'inspect', $this->throw_methods, true ) ) {
			throw new RuntimeException( 'private store message' );
		}
		return array_shift( $this->inspect_results ) ?? self::accepted( $this->default_envelope );
	}

	public function checkpoint( array $job_ref, array $job_checkpoint ): array { return $this->transition( 'checkpoint', $job_ref, $job_checkpoint ); }

	public function complete( array $job_ref, array $job_completion ): array { return $this->transition( 'complete', $job_ref, $job_completion ); }

	public function retry( array $job_ref, array $job_retry ): array { return $this->transition( 'retry', $job_ref, $job_retry ); }

	public function fail( array $job_ref, array $job_failure ): array { return $this->transition( 'fail', $job_ref, $job_failure ); }

	public function quarantine( array $job_locator, array $job_quarantine ): array { return $this->unused( 'quarantine' ); }

	public function quarantine_leased( array $job_ref, array $job_quarantine ): array { return $this->transition( 'quarantine_leased', $job_ref, $job_quarantine ); }

	public function request_cancel( array $job_locator, array $job_cancellation ): array { return $this->unused( 'request_cancel' ); }

	public function acknowledge_cancel( array $job_ref, array $job_cancellation ): array { return $this->transition( 'acknowledge_cancel', $job_ref, $job_cancellation ); }

	public function earliest_pending( array $job_pending_request ): array { return $this->unused( 'earliest_pending' ); }

	public function counts_by_kind_and_state( array $job_status_request ): array { return $this->unused( 'counts_by_kind_and_state' ); }

	public static function accepted( array $envelope ): array {
		return array( 'schema_version' => 1, 'state' => 'ok', 'job_envelope' => $envelope, 'reason_code' => 'accepted' );
	}

	private function transition( string $name, array $job_ref, array $payload ): array {
		$this->calls[] = array( $name, $job_ref, $payload );
		if ( in_array( $name, $this->throw_methods, true ) ) {
			throw new RuntimeException( 'private store transition message' );
		}
		return $this->transition_results[ $name ] ?? self::accepted( $this->default_envelope );
	}

	private function unused( string $name ): array {
		$this->calls[] = array( $name );
		return array( 'schema_version' => 1, 'state' => 'failed', 'job_envelope' => null, 'reason_code' => 'permanent_failure' );
	}
}

function durable_job_executor_token(): string {
	return str_repeat( 'b', 64 );
}

function durable_job_executor_now(): string {
	return '2026-08-31 10:30:00';
}

function durable_job_executor_payload(): array {
	return array( 'schema_version' => 1, 'source_object_id' => 'object-1', 'expected_observation_revision' => 1 );
}

function durable_job_executor_command( int $max_attempts = 2 ): array {
	$command_without_fingerprint = array(
		'kind'                           => 'source_observation',
		'payload_schema_version'          => 1,
		'max_attempts'                    => $max_attempts,
		'source_id'                       => '11111111-1111-4111-8111-111111111111',
		'source_configuration_generation' => 1,
		'payload'                         => durable_job_executor_payload(),
	);
	$encoded = Free_Library_Source_Canonical_JSON::encode( $command_without_fingerprint );
	return array(
		'schema_version'                 => 1,
		'kind'                           => 'source_observation',
		'payload_schema_version'          => 1,
		'max_attempts'                    => $max_attempts,
		'idempotency_fingerprint'        => $encoded['fingerprint'],
		'source_id'                       => $command_without_fingerprint['source_id'],
		'source_configuration_generation' => 1,
		'payload'                         => durable_job_executor_payload(),
	);
}

function durable_job_executor_envelope( string $token, int $max_attempts = 2, int $attempt = 1, ?string $cancel_requested_at = null, int $revision = 1 ): array {
	return array(
		'schema_version'          => 1,
		'job_id'                  => '22222222-2222-4222-8222-222222222222',
		'command'                 => durable_job_executor_command( $max_attempts ),
		'state'                   => 'leased',
		'revision'                => $revision,
		'attempt'                 => $attempt,
		'max_attempts'            => $max_attempts,
		'checkpoint_revision'     => 0,
		'checkpoint_fingerprint'  => null,
		'checkpoint'              => null,
		'completed_units'         => 0,
		'total_units'             => null,
		'available_at'            => '2026-08-31 10:00:00',
		'lease_owner_fingerprint' => str_repeat( 'c', 64 ),
		'lease_token_fingerprint' => hash( 'sha256', $token ),
		'lease_expires_at'        => '2026-08-31 11:00:00',
		'cancel_requested_at'     => $cancel_requested_at,
		'result'                  => null,
		'reason_code'             => null,
		'error_fingerprint'       => null,
		'created_at'              => '2026-08-31 09:00:00',
		'updated_at'              => '2026-08-31 10:00:00',
		'terminal_at'             => null,
	);
}

function durable_job_executor_handler_result( string $outcome, array $counts = array() ): array {
	$result = array(
		'schema_version'       => 1,
		'outcome'              => $outcome,
		'reason_code'          => 'accepted',
		'counts'               => $counts,
		'cursor_id'            => null,
		'cursor_fingerprint'   => null,
		'retry_delay_seconds'  => null,
		'error_fingerprint'    => null,
	);
	if ( 'retry' === $outcome ) {
		$result['reason_code']         = 'transient_failure';
		$result['retry_delay_seconds'] = 5;
		$result['error_fingerprint']   = str_repeat( 'd', 64 );
	} elseif ( 'fail' === $outcome ) {
		$result['reason_code']       = 'permanent_failure';
		$result['error_fingerprint'] = str_repeat( 'd', 64 );
	} elseif ( 'quarantine' === $outcome ) {
		$result['reason_code']       = 'quarantined';
		$result['error_fingerprint'] = str_repeat( 'd', 64 );
	} elseif ( 'cancelled' === $outcome ) {
		$result['reason_code'] = 'cancelled';
	}
	return $result;
}

function durable_job_executor_case( $handler_result, int $max_attempts = 2, int $attempt = 1, ?string $cancel_requested_at = null ): array {
	$token   = durable_job_executor_token();
	$envelope = durable_job_executor_envelope( $token, $max_attempts, $attempt, $cancel_requested_at );
	$handler = new Durable_Job_Executor_Test_Handler();
	$handler->result = $handler_result;
	$registry = new Free_Library_Durable_Job_Handler_Registry( array( $handler ) );
	$store   = new Durable_Job_Executor_Test_Store( $envelope );
	$executor = new Free_Library_Durable_Job_Executor( $store, $registry, 'durable_job_executor_now' );
	return array( $executor, $store, $handler, $envelope, $token );
}

// A malformed claim is rejected before either injected port is touched, and
// its raw token cannot appear in the finite redacted result.
list( $executor, $store, $handler, $envelope, $token ) = durable_job_executor_case( durable_job_executor_handler_result( 'complete' ) );
$malformed = $executor->execute( array( 'schema_version' => 1, 'job_envelope' => $envelope, 'lease_token' => str_repeat( 'a', 64 ) ) );
durable_job_executor_assert( 'failed' === $malformed['state'] && 'invalid_request' === $malformed['reason_code'] && null === $malformed['job_envelope'], 'Malformed token hash must fail closed and redact.' );
durable_job_executor_assert( array() === $store->calls && 0 === $handler->calls, 'Malformed claim must make zero port or handler calls.' );

$embedded = $envelope;
$embedded['command']['payload']['source_object_id'] = 'prefix-' . $token . '-suffix';
$embedded_identity = Free_Library_Source_Canonical_JSON::encode(
	array(
		'kind'                           => $embedded['command']['kind'],
		'payload_schema_version'          => $embedded['command']['payload_schema_version'],
		'max_attempts'                    => $embedded['command']['max_attempts'],
		'source_id'                       => $embedded['command']['source_id'],
		'source_configuration_generation' => $embedded['command']['source_configuration_generation'],
		'payload'                         => $embedded['command']['payload'],
	)
);
$embedded['command']['idempotency_fingerprint'] = $embedded_identity['fingerprint'];
$embedded_result = $executor->execute( array( 'schema_version' => 1, 'job_envelope' => $embedded, 'lease_token' => $token ) );
durable_job_executor_assert( 'failed' === $embedded_result['state'] && 'invalid_request' === $embedded_result['reason_code'] && array() === $store->calls && 0 === $handler->calls, 'A token embedded inside an opaque payload value must be rejected before any port call.' );

// Exact pre-inspection authentication rejects a forged envelope before the
// handler; the one-revision cancellation race is accepted without a handler.
list( $executor, $store, $handler, $envelope, $token ) = durable_job_executor_case( durable_job_executor_handler_result( 'complete' ) );
$forged = $envelope;
$forged['revision'] = 2;
$store->inspect_results[] = Durable_Job_Executor_Test_Store::accepted( $forged );
$forged_result = $executor->execute( array( 'schema_version' => 1, 'job_envelope' => $envelope, 'lease_token' => $token ) );
durable_job_executor_assert( 'unavailable' === $forged_result['state'] && 0 === $handler->calls && 1 === count( $store->calls ), 'Mismatched pre-inspection envelope must not reach handler.' );

list( $executor, $store, $handler, $envelope, $token ) = durable_job_executor_case( durable_job_executor_handler_result( 'complete' ) );
$cancelled_race = durable_job_executor_envelope( $token, 2, 1, '2026-08-31 10:05:00', 2 );
$store->inspect_results[] = array( 'schema_version' => 1, 'state' => 'conflict', 'job_envelope' => null, 'reason_code' => 'conflict' );
$store->inspect_results[] = Durable_Job_Executor_Test_Store::accepted( $cancelled_race );
$race_result = $executor->execute( array( 'schema_version' => 1, 'job_envelope' => $envelope, 'lease_token' => $token ) );
durable_job_executor_assert( 0 === $handler->calls && 'acknowledge_cancel' === $store->calls[2][0] && 2 === $store->calls[2][1]['expected_revision'], 'Pre-handler cancellation race must acknowledge exactly revision plus one.' );
durable_job_executor_assert( 'ok' === $race_result['state'], 'Pre-handler cancellation acknowledgement result must be returned.' );

// Existing cancellation short-circuits the handler after exact inspection.
list( $executor, $store, $handler, $envelope, $token ) = durable_job_executor_case( durable_job_executor_handler_result( 'complete' ), 2, 1, '2026-08-31 10:05:00' );
$cancel_result = $executor->execute( array( 'schema_version' => 1, 'job_envelope' => $envelope, 'lease_token' => $token ) );
durable_job_executor_assert( 0 === $handler->calls && 'acknowledge_cancel' === $store->calls[1][0], 'Preexisting cancellation must acknowledge without a handler call.' );

// Every handler outcome has one exact store mapping.
$outcome_operations = array( 'complete' => 'complete', 'checkpoint' => 'checkpoint', 'retry' => 'retry', 'fail' => 'fail', 'quarantine' => 'quarantine_leased' );
foreach ( $outcome_operations as $outcome => $operation ) {
	list( $executor, $store, $handler, $envelope, $token ) = durable_job_executor_case( durable_job_executor_handler_result( $outcome, 'checkpoint' === $outcome ? array( 'completed_units' => 1, 'total_units' => 2 ) : array( 'completed_units' => 1 ) ) );
	$result = $executor->execute( array( 'schema_version' => 1, 'job_envelope' => $envelope, 'lease_token' => $token ) );
	durable_job_executor_assert( 'ok' === $result['state'] && $operation === $store->calls[1][0], "{$outcome} must map to {$operation}." );
	durable_job_executor_assert( 1 === $handler->calls, "{$outcome} handler-call count must be bounded." );
}

list( $executor, $store, $handler, $envelope, $token ) = durable_job_executor_case( durable_job_executor_handler_result( 'cancelled' ) );
$executor->execute( array( 'schema_version' => 1, 'job_envelope' => $envelope, 'lease_token' => $token ) );
durable_job_executor_assert( 1 === $handler->calls && 'acknowledge_cancel' === $store->calls[1][0], 'A handler cancelled instruction must map to the guarded cancellation acknowledgement.' );

// Checkpoint forwards the current and next checkpoint revisions; retry uses
// the current attempt, while exhausted retry becomes terminal failure.
list( $executor, $store, $handler, $envelope, $token ) = durable_job_executor_case( durable_job_executor_handler_result( 'checkpoint', array( 'completed_units' => 1, 'total_units' => 2 ) ) );
$handler->result['cursor_id'] = 'cursor-1';
$handler->result['cursor_fingerprint'] = hash( 'sha256', 'cursor-1' );
$executor->execute( array( 'schema_version' => 1, 'job_envelope' => $envelope, 'lease_token' => $token ) );
durable_job_executor_assert( 0 === $store->calls[1][2]['expected_checkpoint_revision'] && 1 === $store->calls[1][2]['next_checkpoint_revision'], 'Checkpoint must advance exactly one revision.' );

list( $executor, $store, $handler, $envelope, $token ) = durable_job_executor_case( durable_job_executor_handler_result( 'retry' ) );
$executor->execute( array( 'schema_version' => 1, 'job_envelope' => $envelope, 'lease_token' => $token ) );
durable_job_executor_assert( 1 === $store->calls[1][2]['expected_attempt'] && 5 === $store->calls[1][2]['delay_seconds'], 'Retry must carry current attempt and bounded delay.' );

list( $executor, $store, $handler, $envelope, $token ) = durable_job_executor_case( durable_job_executor_handler_result( 'retry' ), 1, 1 );
$executor->execute( array( 'schema_version' => 1, 'job_envelope' => $envelope, 'lease_token' => $token ) );
durable_job_executor_assert( 'fail' === $store->calls[1][0] && 'permanent_failure' === $store->calls[1][2]['reason_code'], 'Exhausted retry must fail terminally.' );

// Missing/invalid handler protocol and handler exceptions are redacted and
// bounded; exception messages never enter fingerprints or returned material.
list( $executor, $store, $handler, $envelope, $token ) = durable_job_executor_case( array( 'schema_version' => 1 ) );
$invalid_result = $executor->execute( array( 'schema_version' => 1, 'job_envelope' => $envelope, 'lease_token' => $token ) );
durable_job_executor_assert( 'quarantine_leased' === $store->calls[1][0] && 64 === strlen( $store->calls[1][2]['error_fingerprint'] ), 'Invalid handler output must quarantine with a deterministic fingerprint.' );

$empty_registry = new Free_Library_Durable_Job_Handler_Registry();
$store = new Durable_Job_Executor_Test_Store( $envelope );
$executor = new Free_Library_Durable_Job_Executor( $store, $empty_registry, 'durable_job_executor_now' );
$missing_result = $executor->execute( array( 'schema_version' => 1, 'job_envelope' => $envelope, 'lease_token' => $token ) );
durable_job_executor_assert( 'quarantine_leased' === $store->calls[1][0] && 'ok' === $missing_result['state'], 'Missing exact handler must quarantine after authentication.' );

list( $executor, $store, $handler, $envelope, $token ) = durable_job_executor_case( durable_job_executor_handler_result( 'complete' ) );
$handler->throw = true;
$thrown_result = $executor->execute( array( 'schema_version' => 1, 'job_envelope' => $envelope, 'lease_token' => $token ) );
durable_job_executor_assert( 'retry' === $store->calls[1][0] && false === strpos( serialize( $thrown_result ), 'private handler message' ) && false === strpos( serialize( $store->calls[1][2] ), 'private handler message' ), 'Handler exception must retry with a redacted deterministic fingerprint.' );

list( $executor, $store, $handler, $envelope, $token ) = durable_job_executor_case( durable_job_executor_handler_result( 'complete' ), 1, 1 );
$handler->throw = true;
$executor->execute( array( 'schema_version' => 1, 'job_envelope' => $envelope, 'lease_token' => $token ) );
durable_job_executor_assert( 'fail' === $store->calls[1][0], 'Exhausted handler exception must fail.' );

// Invalid result ordering, counts, cursor pairs, and a throwing store are
// finite failures with no arbitrary material escaping.
$invalid_results = array(
	array( 'schema_version' => 1, 'outcome' => 'complete', 'reason_code' => 'accepted', 'counts' => array( 'bad-key' => 1 ), 'cursor_id' => null, 'cursor_fingerprint' => null, 'retry_delay_seconds' => null, 'error_fingerprint' => null ),
	array( 'schema_version' => 1, 'outcome' => 'checkpoint', 'reason_code' => 'accepted', 'counts' => array( 'completed_units' => 2, 'total_units' => 1 ), 'cursor_id' => null, 'cursor_fingerprint' => null, 'retry_delay_seconds' => null, 'error_fingerprint' => null ),
	array( 'schema_version' => 1, 'outcome' => 'complete', 'reason_code' => 'accepted', 'counts' => array(), 'cursor_id' => 'cursor-1', 'cursor_fingerprint' => str_repeat( 'e', 64 ), 'retry_delay_seconds' => null, 'error_fingerprint' => null ),
	array( 'schema_version' => 1, 'outcome' => 'complete', 'reason_code' => 'accepted', 'counts' => array(), 'cursor_id' => null, 'cursor_fingerprint' => null, 'retry_delay_seconds' => null, 'error_fingerprint' => null, 'extra' => true ),
	array( 'outcome' => 'complete', 'schema_version' => 1, 'reason_code' => 'accepted', 'counts' => array(), 'cursor_id' => null, 'cursor_fingerprint' => null, 'retry_delay_seconds' => null, 'error_fingerprint' => null ),
);
foreach ( $invalid_results as $invalid_handler_result ) {
	list( $executor, $store, $handler, $envelope, $token ) = durable_job_executor_case( $invalid_handler_result );
	$executor->execute( array( 'schema_version' => 1, 'job_envelope' => $envelope, 'lease_token' => $token ) );
	durable_job_executor_assert( 'quarantine_leased' === $store->calls[1][0], 'Malformed handler result must quarantine.' );
}

list( $executor, $store, $handler, $envelope, $token ) = durable_job_executor_case( durable_job_executor_handler_result( 'complete' ) );
$store->throw_methods[] = 'complete';
$store_failure = $executor->execute( array( 'schema_version' => 1, 'job_envelope' => $envelope, 'lease_token' => $token ) );
durable_job_executor_assert( 'unavailable' === $store_failure['state'] && 'transient_failure' === $store_failure['reason_code'] && null === $store_failure['job_envelope'], 'Store exceptions must become finite unavailable failures.' );

list( $executor, $store, $handler, $envelope, $token ) = durable_job_executor_case( durable_job_executor_handler_result( 'complete' ) );
$store->throw_methods[] = 'inspect';
$inspection_failure = $executor->execute( array( 'schema_version' => 1, 'job_envelope' => $envelope, 'lease_token' => $token ) );
durable_job_executor_assert( 'unavailable' === $inspection_failure['state'] && 0 === $handler->calls && 1 === count( $store->calls ), 'A throwing authentication inspection must fail before the handler.' );

// Exact row authentication does not revive an expired lease. An unavailable
// worker clock also fails before operation code can observe the envelope.
list( $executor, $store, $handler, $envelope, $token ) = durable_job_executor_case( durable_job_executor_handler_result( 'complete' ) );
$envelope['lease_expires_at'] = '2026-08-31 10:30:00';
$store->default_envelope = $envelope;
$expired = $executor->execute( array( 'schema_version' => 1, 'job_envelope' => $envelope, 'lease_token' => $token ) );
durable_job_executor_assert( 'conflict' === $expired['state'] && 'conflict' === $expired['reason_code'] && 0 === $handler->calls && array( 'inspect' ) === array_column( $store->calls, 0 ), 'An expired lease must not reach a handler or transition.' );

list( $executor, $store, $handler, $envelope, $token ) = durable_job_executor_case( durable_job_executor_handler_result( 'complete' ) );
$executor = new Free_Library_Durable_Job_Executor( $store, new Free_Library_Durable_Job_Handler_Registry( array( $handler ) ), static function (): string { throw new RuntimeException( 'private clock failure' ); } );
$clock_failure = $executor->execute( array( 'schema_version' => 1, 'job_envelope' => $envelope, 'lease_token' => $token ) );
durable_job_executor_assert( 'unavailable' === $clock_failure['state'] && 'transient_failure' === $clock_failure['reason_code'] && 0 === $handler->calls && array( 'inspect' ) === array_column( $store->calls, 0 ), 'An unavailable worker clock must fail closed before the handler.' );

// A cancellation that wins after the handler but before its CAS is the only
// accepted conflict recovery. A different next-revision lease stays conflict.
list( $executor, $store, $handler, $envelope, $token ) = durable_job_executor_case( durable_job_executor_handler_result( 'complete' ) );
$cancelled_race = durable_job_executor_envelope( $token, 2, 1, '2026-08-31 10:05:00', 2 );
$store->inspect_results[] = Durable_Job_Executor_Test_Store::accepted( $envelope );
$store->inspect_results[] = Durable_Job_Executor_Test_Store::accepted( $cancelled_race );
$store->transition_results['complete'] = array( 'schema_version' => 1, 'state' => 'conflict', 'job_envelope' => null, 'reason_code' => 'conflict' );
$post_handler_race = $executor->execute( array( 'schema_version' => 1, 'job_envelope' => $envelope, 'lease_token' => $token ) );
durable_job_executor_assert( 1 === $handler->calls && array( 'inspect', 'complete', 'inspect', 'acknowledge_cancel' ) === array_column( $store->calls, 0 ) && 'ok' === $post_handler_race['state'], 'A post-handler cancellation race must acknowledge only the exact next revision.' );

list( $executor, $store, $handler, $envelope, $token ) = durable_job_executor_case( durable_job_executor_handler_result( 'complete' ) );
$different_lease = durable_job_executor_envelope( str_repeat( 'a', 64 ), 2, 1, '2026-08-31 10:05:00', 2 );
$store->inspect_results[] = Durable_Job_Executor_Test_Store::accepted( $envelope );
$store->inspect_results[] = Durable_Job_Executor_Test_Store::accepted( $different_lease );
$store->transition_results['complete'] = array( 'schema_version' => 1, 'state' => 'conflict', 'job_envelope' => null, 'reason_code' => 'conflict' );
$unrelated_race = $executor->execute( array( 'schema_version' => 1, 'job_envelope' => $envelope, 'lease_token' => $token ) );
durable_job_executor_assert( 'conflict' === $unrelated_race['state'] && array( 'inspect', 'complete', 'inspect' ) === array_column( $store->calls, 0 ), 'A different next-revision lease must preserve conflict without acknowledgement.' );

// The handler sees only the envelope and is called at most once.
list( $executor, $store, $handler, $envelope, $token ) = durable_job_executor_case( durable_job_executor_handler_result( 'complete' ) );
$executor->execute( array( 'schema_version' => 1, 'job_envelope' => $envelope, 'lease_token' => $token ) );
durable_job_executor_assert( 1 === $handler->calls && false === strpos( serialize( $handler->received ), $token ), 'Handler must receive the envelope without the raw lease token.' );

fwrite( STDOUT, "durable job executor tests passed\n" );
