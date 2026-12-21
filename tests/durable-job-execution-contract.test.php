<?php
/** Focused pure validator coverage for the shared durable-job execution contract. */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-durable-job-execution-contract.php';

function durable_job_execution_contract_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function durable_job_execution_contract_command( int $max_attempts = 2 ): array {
	$payload = array(
		'schema_version'                => 1,
		'source_object_id'              => 'object-1',
		'expected_observation_revision' => 1,
	);
	$identity = array(
		'kind'                           => 'source_observation',
		'payload_schema_version'          => 1,
		'max_attempts'                   => $max_attempts,
		'source_id'                      => '11111111-1111-4111-8111-111111111111',
		'source_configuration_generation' => 1,
		'payload'                        => $payload,
	);
	$encoded = Free_Library_Source_Canonical_JSON::encode( $identity );
	return array(
		'schema_version'                 => 1,
		'kind'                           => 'source_observation',
		'payload_schema_version'          => 1,
		'max_attempts'                   => $max_attempts,
		'idempotency_fingerprint'        => $encoded['fingerprint'],
		'source_id'                       => $identity['source_id'],
		'source_configuration_generation' => 1,
		'payload'                         => $payload,
	);
}

function durable_job_execution_contract_envelope( string $token, string $state = 'leased' ): array {
	return array(
		'schema_version'          => 1,
		'job_id'                  => '22222222-2222-4222-8222-222222222222',
		'command'                 => durable_job_execution_contract_command(),
		'state'                   => $state,
		'revision'                => 1,
		'attempt'                 => 'leased' === $state ? 1 : 0,
		'max_attempts'            => 2,
		'checkpoint_revision'     => 0,
		'checkpoint_fingerprint'  => null,
		'checkpoint'              => null,
		'completed_units'         => 0,
		'total_units'             => null,
		'available_at'            => '2026-08-31 10:00:00',
		'lease_owner_fingerprint' => 'leased' === $state ? str_repeat( 'c', 64 ) : null,
		'lease_token_fingerprint' => 'leased' === $state ? hash( 'sha256', $token ) : null,
		'lease_expires_at'        => 'leased' === $state ? '2026-08-31 11:00:00' : null,
		'cancel_requested_at'     => null,
		'result'                  => null,
		'reason_code'             => null,
		'error_fingerprint'       => null,
		'created_at'              => '2026-08-31 09:00:00',
		'updated_at'              => '2026-08-31 10:00:00',
		'terminal_at'             => null,
	);
}

$token = str_repeat( 'b', 64 );
$envelope = durable_job_execution_contract_envelope( $token );
$claim = array( 'schema_version' => 1, 'job_envelope' => $envelope, 'lease_token' => $token );
$normalized_claim = Free_Library_Durable_Job_Execution_Contract::normalize_claim( $claim );
durable_job_execution_contract_assert( is_array( $normalized_claim ) && $normalized_claim['job_envelope'] === $envelope, 'A valid claim must retain the complete envelope.' );
durable_job_execution_contract_assert( array( 'schema_version', 'job_id', 'lease_token', 'expected_revision', 'checkpoint_revision' ) === array_keys( $normalized_claim['job_ref'] ), 'A claim must retain the exact job reference fields.' );
durable_job_execution_contract_assert( null !== Free_Library_Durable_Job_Execution_Contract::normalize_job_envelope( $envelope, true ), 'A leased envelope must validate when lease is required.' );
$unleased = durable_job_execution_contract_envelope( $token, 'queued' );
$unleased['available_at'] = '2026-08-31 09:00:00';
$unleased['updated_at'] = '2026-08-31 09:00:00';
durable_job_execution_contract_assert( null !== Free_Library_Durable_Job_Execution_Contract::normalize_job_envelope( $unleased, false ), 'A non-leased envelope must validate when lease is optional.' );
durable_job_execution_contract_assert( null === Free_Library_Durable_Job_Execution_Contract::normalize_job_envelope( $unleased, true ), 'A non-leased envelope must fail when lease is required.' );

$succeeded = $envelope;
$succeeded['state'] = 'succeeded';
$succeeded['revision'] = 2;
$succeeded['completed_units'] = 1;
$succeeded['total_units'] = 1;
$succeeded['lease_owner_fingerprint'] = null;
$succeeded['lease_token_fingerprint'] = null;
$succeeded['lease_expires_at'] = null;
$succeeded['result'] = array( 'schema_version' => 1, 'reason_code' => 'accepted', 'counts' => array( 'completed_units' => 1, 'total_units' => 1 ), 'completed_at' => '2026-08-31 10:30:00' );
$succeeded['reason_code'] = 'accepted';
$succeeded['updated_at'] = '2026-08-31 10:30:00';
$succeeded['terminal_at'] = '2026-08-31 10:30:00';
durable_job_execution_contract_assert( null !== Free_Library_Durable_Job_Execution_Contract::normalize_job_envelope( $succeeded, false ), 'A succeeded envelope may carry exact terminal counts without a cursor checkpoint.' );
$mismatched_succeeded = $succeeded;
$mismatched_succeeded['completed_units'] = 0;
durable_job_execution_contract_assert( null === Free_Library_Durable_Job_Execution_Contract::normalize_job_envelope( $mismatched_succeeded, false ), 'A succeeded envelope must match its exact terminal result counts.' );

// Checkpointing partial progress then completing with higher final counts is
// the normal worker path: the checkpoint keeps its earlier counts while the
// succeeded terminal projection carries the completion counts.
$checkpoint_state = array(
	'schema_version'     => 1,
	'revision'           => 1,
	'cursor_id'          => 'cursor-1',
	'cursor_fingerprint' => hash( 'sha256', 'cursor-1' ),
	'counts'             => array( 'completed_units' => 1, 'total_units' => 2 ),
	'updated_at'         => '2026-08-31 10:10:00',
);
$checkpoint_encoded = Free_Library_Source_Canonical_JSON::encode( $checkpoint_state );
$checkpoint_succeeded = $succeeded;
$checkpoint_succeeded['checkpoint_revision'] = 1;
$checkpoint_succeeded['checkpoint_fingerprint'] = $checkpoint_encoded['fingerprint'];
$checkpoint_succeeded['checkpoint'] = $checkpoint_state;
$checkpoint_succeeded['completed_units'] = 2;
$checkpoint_succeeded['total_units'] = 2;
$checkpoint_succeeded['result']['counts'] = array( 'completed_units' => 2, 'total_units' => 2 );
durable_job_execution_contract_assert( null !== Free_Library_Durable_Job_Execution_Contract::normalize_job_envelope( $checkpoint_succeeded, false ), 'A checkpointed succeeded envelope may carry larger completion counts than its retained checkpoint.' );

$checkpoint_leased = $envelope;
$checkpoint_leased['checkpoint_revision'] = 1;
$checkpoint_leased['checkpoint_fingerprint'] = $checkpoint_encoded['fingerprint'];
$checkpoint_leased['checkpoint'] = $checkpoint_state;
durable_job_execution_contract_assert( null === Free_Library_Durable_Job_Execution_Contract::normalize_job_envelope( $checkpoint_leased, true ), 'A non-succeeded leased envelope must still match its checkpoint progress counts.' );

// Store-owned transitions persist a null error fingerprint (ADR-0030): an
// expired-lease retry or exhausted attempt must still validate, while a
// present malformed fingerprint stays refused.
$store_retry = $envelope;
$store_retry['state'] = 'retry_wait';
$store_retry['attempt'] = 1;
$store_retry['reason_code'] = 'transient_failure';
$store_retry['lease_owner_fingerprint'] = null;
$store_retry['lease_token_fingerprint'] = null;
$store_retry['lease_expires_at'] = null;
$store_retry['available_at'] = '2026-08-31 10:05:00';
durable_job_execution_contract_assert( null !== Free_Library_Durable_Job_Execution_Contract::normalize_job_envelope( $store_retry, false ), 'A store-owned retry with a null error fingerprint must validate.' );

$store_failed = $store_retry;
$store_failed['state'] = 'failed';
$store_failed['reason_code'] = 'permanent_failure';
$store_failed['terminal_at'] = '2026-08-31 10:00:00';
durable_job_execution_contract_assert( null !== Free_Library_Durable_Job_Execution_Contract::normalize_job_envelope( $store_failed, false ), 'A store-owned failure with a null error fingerprint must validate.' );

$malformed_retry = $store_retry;
$malformed_retry['error_fingerprint'] = 'not-a-fingerprint';
durable_job_execution_contract_assert( null === Free_Library_Durable_Job_Execution_Contract::normalize_job_envelope( $malformed_retry, false ), 'A present malformed error fingerprint is still refused.' );

$handler = array( 'schema_version' => 1, 'outcome' => 'complete', 'reason_code' => 'accepted', 'counts' => array( 'completed_units' => 1, 'total_units' => 1 ), 'cursor_id' => null, 'cursor_fingerprint' => null, 'retry_delay_seconds' => null, 'error_fingerprint' => null );
$normalized_handler = Free_Library_Durable_Job_Execution_Contract::normalize_handler_result( $handler );
durable_job_execution_contract_assert( $normalized_handler === $handler, 'Handler normalization must return the complete exact result map.' );
durable_job_execution_contract_assert( null === Free_Library_Durable_Job_Execution_Contract::normalize_handler_result( $handler, 'accepted' ), 'Handler output containing a forbidden secret must fail closed.' );
$handler['counts']['private'] = 'private-secret';
durable_job_execution_contract_assert( null === Free_Library_Durable_Job_Execution_Contract::normalize_handler_result( $handler, 'private-secret' ), 'Nested handler secrets must fail closed.' );

$store = array( 'schema_version' => 1, 'state' => 'ok', 'job_envelope' => $envelope, 'reason_code' => 'accepted' );
durable_job_execution_contract_assert( null === Free_Library_Durable_Job_Execution_Contract::normalize_store_result( $store, $envelope['job_id'] ), 'A store envelope containing a forbidden secret must fail closed.' );
durable_job_execution_contract_assert( is_array( Free_Library_Durable_Job_Execution_Contract::normalize_store_result( $store ) ), 'Store secret rejection must be optional.' );
foreach ( array( array( 'denied', 'forbidden' ), array( 'ok', 'not_found' ), array( 'conflict', 'conflict' ) ) as $state_reason ) {
	$invalid_store                = $store;
	$invalid_store['state']       = $state_reason[0];
	$invalid_store['reason_code'] = $state_reason[1];
	durable_job_execution_contract_assert( null === Free_Library_Durable_Job_Execution_Contract::normalize_store_result( $invalid_store ), 'Only accepted store results may carry a job envelope.' );
}
$missing_store = array(
	'schema_version' => 1,
	'state'          => 'ok',
	'job_envelope'   => null,
	'reason_code'    => 'not_found',
);
durable_job_execution_contract_assert( Free_Library_Durable_Job_Execution_Contract::normalize_store_result( $missing_store ) === $missing_store, 'A not-found store result must retain its null envelope.' );
$missing_store['reason_code'] = 'accepted';
durable_job_execution_contract_assert( null === Free_Library_Durable_Job_Execution_Contract::normalize_store_result( $missing_store ), 'Accepted store results require an actual validated job envelope.' );

$wrong_order = array( 'schema_version' => 1, 'lease_token' => $token, 'job_envelope' => $envelope );
durable_job_execution_contract_assert( null === Free_Library_Durable_Job_Execution_Contract::normalize_claim( $wrong_order ), 'Claim key order must be strict.' );
$wrong_token = $claim;
$wrong_token['lease_token'] = str_repeat( 'a', 64 );
durable_job_execution_contract_assert( null === Free_Library_Durable_Job_Execution_Contract::normalize_claim( $wrong_token ), 'A mismatched lease token fingerprint must fail closed.' );

durable_job_execution_contract_assert( Free_Library_Durable_Job_Execution_Contract::valid_timestamp( '2026-02-28 00:00:00' ), 'A valid UTC datetime must be accepted.' );
foreach ( array( '2026-02-29 00:00:00', '2026-08-31T10:00:00', '0999-12-31 23:59:59', '10000-01-01 00:00:00' ) as $timestamp ) {
	durable_job_execution_contract_assert( ! Free_Library_Durable_Job_Execution_Contract::valid_timestamp( $timestamp ), 'Malformed or out-of-range timestamps must fail closed.' );
}

$contract_schema = Free_Library_Source_Boundary_Contract::get_schema();
$declared_kinds  = $contract_schema['finite_values']['job_kinds'];
$ownership       = $contract_schema['job_contract']['source_ownership'];
durable_job_execution_contract_assert( $declared_kinds === array_keys( $contract_schema['job_contract']['payload_schemas'] ), 'The execution contract kind vocabulary must match the declared payload schemas.' );
foreach ( $declared_kinds as $declared_kind ) {
	$required_source = in_array( $declared_kind, $ownership['required_for'], true );
	foreach ( $contract_schema['job_contract']['payload_schemas'][ $declared_kind ] as $declared_version => $field_types ) {
		$declared_payload = array();
		foreach ( $field_types as $declared_field => $declared_type ) {
			$declared_payload[ $declared_field ] = array(
				'literal:1'                => 1,
				'literal:2'                => 2,
				'opaque_id'                => 'opaque-id',
				'nullable_opaque_id'       => null,
				'sha256_lower_hex'         => str_repeat( 'a', 64 ),
				'nullable_sha256_lower_hex' => null,
				'positive_int'             => 1,
				'bounded_positive_int:100' => 100,
			)[ $declared_type ];
		}
		$declared_source = $required_source ? '11111111-1111-4111-8111-111111111111' : null;
		$declared_gen    = $required_source ? 1 : null;
		$declared_id     = Free_Library_Source_Canonical_JSON::encode( array( 'kind' => $declared_kind, 'payload_schema_version' => $declared_version, 'max_attempts' => 2, 'source_id' => $declared_source, 'source_configuration_generation' => $declared_gen, 'payload' => $declared_payload ) );
		$declared_command = array( 'schema_version' => 1, 'kind' => $declared_kind, 'payload_schema_version' => $declared_version, 'max_attempts' => 2, 'idempotency_fingerprint' => $declared_id['fingerprint'], 'source_id' => $declared_source, 'source_configuration_generation' => $declared_gen, 'payload' => $declared_payload );
		$declared_envelope = $envelope;
		$declared_envelope['command'] = $declared_command;
		durable_job_execution_contract_assert( null !== Free_Library_Durable_Job_Execution_Contract::normalize_job_envelope( $declared_envelope, true ), "Declared job kind {$declared_kind} v{$declared_version} must validate." );
		if ( $required_source ) {
			$missing_source_id  = Free_Library_Source_Canonical_JSON::encode( array( 'kind' => $declared_kind, 'payload_schema_version' => $declared_version, 'max_attempts' => 2, 'source_id' => null, 'source_configuration_generation' => null, 'payload' => $declared_payload ) );
			$missing_source_env = $declared_envelope;
			$missing_source_env['command']['idempotency_fingerprint'] = $missing_source_id['fingerprint'];
			$missing_source_env['command']['source_id'] = null;
			$missing_source_env['command']['source_configuration_generation'] = null;
			durable_job_execution_contract_assert( null === Free_Library_Durable_Job_Execution_Contract::normalize_job_envelope( $missing_source_env, true ), "Source-owned kind {$declared_kind} must refuse a missing source." );
		} else {
			$forbidden_source_id  = Free_Library_Source_Canonical_JSON::encode( array( 'kind' => $declared_kind, 'payload_schema_version' => $declared_version, 'max_attempts' => 2, 'source_id' => '11111111-1111-4111-8111-111111111111', 'source_configuration_generation' => 1, 'payload' => $declared_payload ) );
			$forbidden_source_env = $declared_envelope;
			$forbidden_source_env['command']['idempotency_fingerprint'] = $forbidden_source_id['fingerprint'];
			$forbidden_source_env['command']['source_id'] = '11111111-1111-4111-8111-111111111111';
			$forbidden_source_env['command']['source_configuration_generation'] = 1;
			durable_job_execution_contract_assert( null === Free_Library_Durable_Job_Execution_Contract::normalize_job_envelope( $forbidden_source_env, true ), "Source-free kind {$declared_kind} must refuse a source relation." );
		}
	}
}
$undeclared_id = Free_Library_Source_Canonical_JSON::encode( array( 'kind' => 'undeclared_kind', 'payload_schema_version' => 1, 'max_attempts' => 2, 'source_id' => null, 'source_configuration_generation' => null, 'payload' => array( 'schema_version' => 1 ) ) );
$undeclared_command = array( 'schema_version' => 1, 'kind' => 'undeclared_kind', 'payload_schema_version' => 1, 'max_attempts' => 2, 'idempotency_fingerprint' => $undeclared_id['fingerprint'], 'source_id' => null, 'source_configuration_generation' => null, 'payload' => array( 'schema_version' => 1 ) );
$undeclared_envelope = $envelope;
$undeclared_envelope['command'] = $undeclared_command;
durable_job_execution_contract_assert( null === Free_Library_Durable_Job_Execution_Contract::normalize_job_envelope( $undeclared_envelope, true ), 'An undeclared job kind must fail closed in the execution contract.' );

fwrite( STDOUT, "durable job execution contract tests passed\n" );
