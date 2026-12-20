<?php
/** Focused pure contract coverage for application-keyed managed-copy jobs. */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

function managed_copy_job_contract_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-managed-copy-job-contract.php';

$application_uuid = '11111111-1111-4111-8111-111111111111';
$application_ref  = 'import_application_v1_' . $application_uuid;
$source_uuid      = '22222222-2222-4222-8222-222222222222';
$blob_uuid        = '33333333-3333-4333-8333-333333333333';
$descriptor       = array(
	'application_ref' => $application_ref,
	'revision'       => 1,
	'lifecycle_state' => 'prepared',
	'recovery_state' => 'none',
	'strategy'       => 'copy_to_managed_blob',
	'created_at'     => '2026-08-31 10:00:00',
	'updated_at'     => '2026-08-31 10:00:00',
	'prepared_at'    => '2026-08-31 10:00:00',
	'blob_ready_at'  => null,
	'applied_at'     => null,
);
$payload = array(
	'schema_version'                => 2,
	'application_ref'               => $application_ref,
	'expected_application_revision' => 1,
	'application_actor_id'          => 17,
);

managed_copy_job_contract_assert( 1 === Free_Library_Managed_Copy_Job_Contract::SCHEMA_VERSION, 'Contract schema version must be one.' );
managed_copy_job_contract_assert( 2 === Free_Library_Managed_Copy_Job_Contract::PAYLOAD_SCHEMA_VERSION, 'Managed-copy payload version must be two.' );
managed_copy_job_contract_assert( 60 === Free_Library_Managed_Copy_Job_Contract::RETRY_DELAY_SECONDS, 'Managed-copy retry delay must be fixed at sixty seconds.' );
managed_copy_job_contract_assert( array( 'schema_version', 'application_ref', 'expected_application_revision', 'application_actor_id' ) === array_keys( $payload ), 'V2 payload order must be exact.' );
managed_copy_job_contract_assert( $payload === Free_Library_Managed_Copy_Job_Contract::validate_payload( $payload ), 'Exact v2 payload must validate.' );

foreach ( array(
	array( 'schema_version' => 2, 'application_ref' => $application_ref, 'expected_application_revision' => 1, 'application_actor_id' => 0 ),
	array( 'schema_version' => 1, 'application_ref' => $application_ref, 'expected_application_revision' => 1, 'application_actor_id' => 17 ),
	array( 'schema_version' => 2, 'application_ref' => $application_ref, 'expected_application_revision' => 2, 'application_actor_id' => 17 ),
) as $invalid_payload ) {
	managed_copy_job_contract_assert( null === Free_Library_Managed_Copy_Job_Contract::validate_payload( $invalid_payload ), 'Payload literal and principal drift must fail closed.' );
}

$identity = Free_Library_Source_Canonical_JSON::encode(
	array(
		'kind'                           => 'blob_import',
		'payload_schema_version'          => 2,
		'max_attempts'                    => 3,
		'source_id'                       => $source_uuid,
		'source_configuration_generation' => 9,
		'payload'                         => $payload,
	)
);
$command = array(
	'schema_version'                  => 1,
	'kind'                            => 'blob_import',
	'payload_schema_version'           => 2,
	'max_attempts'                     => 3,
	'idempotency_fingerprint'          => $identity['fingerprint'],
	'source_id'                        => $source_uuid,
	'source_configuration_generation' => 9,
	'payload'                          => $payload,
);
$envelope = array(
	'schema_version'          => 1,
	'job_id'                  => '44444444-4444-4444-8444-444444444444',
	'command'                 => $command,
	'state'                   => 'leased',
	'revision'                => 2,
	'attempt'                 => 1,
	'max_attempts'            => 3,
	'checkpoint_revision'     => 0,
	'checkpoint_fingerprint'  => null,
	'checkpoint'              => null,
	'completed_units'         => 0,
	'total_units'             => null,
	'available_at'            => '2026-08-31 10:00:00',
	'lease_owner_fingerprint' => str_repeat( 'a', 64 ),
	'lease_token_fingerprint' => str_repeat( 'b', 64 ),
	'lease_expires_at'        => '2026-08-31 11:00:00',
	'cancel_requested_at'     => null,
	'result'                  => null,
	'reason_code'             => null,
	'error_fingerprint'       => null,
	'created_at'              => '2026-08-31 09:00:00',
	'updated_at'              => '2026-08-31 10:00:00',
	'terminal_at'             => null,
);
// The shared envelope validator authenticates the lease fingerprint but does
// not require the transient raw token, so this synthetic leased envelope is
// sufficient for the operation-specific validator.
$validated_envelope = Free_Library_Managed_Copy_Job_Contract::validate_job_envelope( $envelope );
managed_copy_job_contract_assert( is_array( $validated_envelope ) && $validated_envelope === $envelope, 'Exact leased v2 envelope must validate.' );
$v1_command = $command;
$v1_command['payload_schema_version'] = 1;
$v1_command['payload'] = array( 'schema_version' => 1, 'source_object_id' => 'object-1', 'expected_observation_revision' => 1, 'target_store_id' => 'store-1' );
$v1_identity = Free_Library_Source_Canonical_JSON::encode( array( 'kind' => 'blob_import', 'payload_schema_version' => 1, 'max_attempts' => 3, 'source_id' => $source_uuid, 'source_configuration_generation' => 9, 'payload' => $v1_command['payload'] ) );
$v1_command['idempotency_fingerprint'] = $v1_identity['fingerprint'];
$v1_envelope = $envelope;
$v1_envelope['command'] = $v1_command;
managed_copy_job_contract_assert( null === Free_Library_Managed_Copy_Job_Contract::validate_job_envelope( $v1_envelope ), 'V1 must not be accepted by the v2 managed-copy handler contract.' );

$authority_request = array( 'schema_version' => 1, 'application_ref' => $application_ref, 'expected_application_revision' => 1 );
managed_copy_job_contract_assert( $authority_request === Free_Library_Managed_Copy_Job_Contract::validate_authority_request( $authority_request ), 'Exact authority request must validate.' );
$authority_success = array( 'schema_version' => 1, 'state' => 'ok', 'application' => $descriptor, 'source_id' => $source_uuid, 'source_configuration_generation' => 9, 'reason_code' => 'accepted' );
managed_copy_job_contract_assert( $authority_success === Free_Library_Managed_Copy_Job_Contract::validate_authority_result( $authority_success ), 'Valid authority success must validate.' );
$authority_failure = array( 'schema_version' => 1, 'state' => 'unavailable', 'application' => null, 'source_id' => null, 'source_configuration_generation' => null, 'reason_code' => 'not_ready' );
managed_copy_job_contract_assert( is_array( Free_Library_Managed_Copy_Job_Contract::validate_authority_result( $authority_failure ) ), 'Valid authority failure must validate.' );

$authority_requires_execution = Free_Library_Managed_Copy_Job_Contract::from_authority_result( $authority_success );
managed_copy_job_contract_assert( array( 'schema_version', 'outcome', 'reason_code', 'counts', 'cursor_id', 'cursor_fingerprint', 'retry_delay_seconds', 'error_fingerprint' ) === array_keys( $authority_requires_execution ) && 'quarantine' === $authority_requires_execution['outcome'] && array() === $authority_requires_execution['counts'] && null === $authority_requires_execution['cursor_id'] && null === $authority_requires_execution['cursor_fingerprint'], 'Authority success alone must never complete a managed-copy job without the operation result.' );
$retry = Free_Library_Managed_Copy_Job_Contract::from_authority_result( $authority_failure );
managed_copy_job_contract_assert( 'retry' === $retry['outcome'] && 'transient_failure' === $retry['reason_code'] && array() === $retry['counts'] && 60 === $retry['retry_delay_seconds'] && is_string( $retry['error_fingerprint'] ) && 64 === strlen( $retry['error_fingerprint'] ), 'Authority not-ready must retry with a finite fingerprint.' );
managed_copy_job_contract_assert( $retry['error_fingerprint'] === Free_Library_Managed_Copy_Job_Contract::from_authority_result( $authority_failure )['error_fingerprint'], 'Retry fingerprint must be deterministic.' );
$authority_not_found = $authority_failure;
$authority_not_found['state'] = 'failed';
$authority_not_found['reason_code'] = 'not_found';
managed_copy_job_contract_assert( 'fail' === Free_Library_Managed_Copy_Job_Contract::from_authority_result( $authority_not_found )['outcome'], 'Authority not-found must fail permanently.' );
$authority_invalid = $authority_failure;
$authority_invalid['reason_code'] = 'invalid_request';
managed_copy_job_contract_assert( 'quarantine' === Free_Library_Managed_Copy_Job_Contract::from_authority_result( $authority_invalid )['outcome'], 'Authority invalid-request must quarantine.' );
$authority_rollback = $authority_failure;
$authority_rollback['reason_code'] = 'rollback_unconfirmed';
managed_copy_job_contract_assert( is_array( Free_Library_Managed_Copy_Job_Contract::validate_authority_result( $authority_rollback ) ), 'An unconfirmed rollback authority result must validate.' );
$rollback_retry = Free_Library_Managed_Copy_Job_Contract::from_authority_result( $authority_rollback );
managed_copy_job_contract_assert( 'retry' === $rollback_retry['outcome'] && 'transient_failure' === $rollback_retry['reason_code'] && 60 === $rollback_retry['retry_delay_seconds'], 'An unconfirmed rollback authority result must retry, never quarantine.' );

$managed_blob = array( 'schema_version' => 1, 'blob_id' => $blob_uuid, 'store_kind' => 'local_private', 'lifecycle_state' => 'available' );
$managed_success = array( 'schema_version' => 1, 'state' => 'ok', 'application' => $descriptor, 'managed_blob' => $managed_blob, 'reason_code' => 'accepted' );
managed_copy_job_contract_assert( 'complete' === Free_Library_Managed_Copy_Job_Contract::from_managed_copy_result( $managed_success )['outcome'], 'Managed-copy success must complete.' );
$managed_recovery = array( 'schema_version' => 1, 'state' => 'recovery_required', 'application' => $descriptor, 'managed_blob' => $managed_blob, 'reason_code' => 'transient_failure' );
managed_copy_job_contract_assert( 'retry' === Free_Library_Managed_Copy_Job_Contract::from_managed_copy_result( $managed_recovery )['outcome'], 'Managed-copy recovery must retry.' );
$managed_failed = array( 'schema_version' => 1, 'state' => 'failed', 'application' => null, 'managed_blob' => null, 'reason_code' => 'not_ready' );
managed_copy_job_contract_assert( 'retry' === Free_Library_Managed_Copy_Job_Contract::from_managed_copy_result( $managed_failed )['outcome'], 'Managed-copy transient failure must retry.' );
$managed_failed['reason_code'] = 'conflict';
managed_copy_job_contract_assert( 'retry' === Free_Library_Managed_Copy_Job_Contract::from_managed_copy_result( $managed_failed )['outcome'], 'A race-shaped managed-copy conflict must retry.' );
$managed_forbidden = $managed_failed;
$managed_forbidden['reason_code'] = 'forbidden';
managed_copy_job_contract_assert( 'fail' === Free_Library_Managed_Copy_Job_Contract::from_managed_copy_result( $managed_forbidden )['outcome'], 'Managed-copy permanent failure must fail.' );

$handler_result = array( 'schema_version' => 1, 'outcome' => 'complete', 'reason_code' => 'accepted', 'counts' => array( 'completed_units' => 1, 'total_units' => 1 ), 'cursor_id' => null, 'cursor_fingerprint' => null, 'retry_delay_seconds' => null, 'error_fingerprint' => null );
$supervision_success = array( 'schema_version' => 1, 'state' => 'ok', 'reason_code' => 'accepted', 'handler_result' => $handler_result, 'error_fingerprint' => null );
managed_copy_job_contract_assert( $handler_result === Free_Library_Managed_Copy_Job_Contract::from_supervision_result( $supervision_success ), 'Clean supervision must return only the validated null-cursor handler result.' );
foreach ( array( 'process_failed', 'timeout', 'transient_failure', 'unsupported_environment' ) as $reason ) {
	$supervision_failure = array( 'schema_version' => 1, 'state' => 'unsupported_environment' === $reason ? 'unavailable' : 'failed', 'reason_code' => $reason, 'handler_result' => null, 'error_fingerprint' => str_repeat( 'f', 64 ) );
	managed_copy_job_contract_assert( 'retry' === Free_Library_Managed_Copy_Job_Contract::from_supervision_result( $supervision_failure )['outcome'], "Supervision {$reason} must retry." );
}
$unavailable_supervision = array( 'schema_version' => 1, 'state' => 'unavailable', 'reason_code' => 'transient_failure', 'handler_result' => null, 'error_fingerprint' => str_repeat( 'e', 64 ) );
managed_copy_job_contract_assert( 'retry' === Free_Library_Managed_Copy_Job_Contract::from_supervision_result( $unavailable_supervision )['outcome'], 'An unavailable supervisor must retry with the fixed delay.' );
foreach ( array( 'invalid_request', 'quota_exceeded', 'malformed_output' ) as $reason ) {
	$supervision_failure = array( 'schema_version' => 1, 'state' => 'failed', 'reason_code' => $reason, 'handler_result' => null, 'error_fingerprint' => str_repeat( 'f', 64 ) );
	managed_copy_job_contract_assert( 'quarantine' === Free_Library_Managed_Copy_Job_Contract::from_supervision_result( $supervision_failure )['outcome'], "Supervision {$reason} must quarantine." );
}
$with_cursor = $supervision_success;
$with_cursor['handler_result']['cursor_id'] = 'not-allowed';
$with_cursor['handler_result']['cursor_fingerprint'] = hash( 'sha256', 'not-allowed' );
managed_copy_job_contract_assert( 'quarantine' === Free_Library_Managed_Copy_Job_Contract::from_supervision_result( $with_cursor )['outcome'], 'A child cursor must quarantine.' );
$malformed = array( 'private_text' => 'must-not-escape' );
$malformed_result = Free_Library_Managed_Copy_Job_Contract::from_authority_result( $malformed );
managed_copy_job_contract_assert( false === strpos( serialize( $malformed_result ), 'must-not-escape' ), 'Malformed/private authority material must not enter results or fingerprints.' );
$missing_supervision_fingerprint = $unavailable_supervision;
$missing_supervision_fingerprint['error_fingerprint'] = null;
managed_copy_job_contract_assert( 'quarantine' === Free_Library_Managed_Copy_Job_Contract::from_supervision_result( $missing_supervision_fingerprint )['outcome'], 'A non-success supervision result without its finite fingerprint must quarantine.' );

fwrite( STDOUT, "managed copy job contract tests passed\n" );
