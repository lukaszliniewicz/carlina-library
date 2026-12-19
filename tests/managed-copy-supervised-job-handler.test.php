<?php
/** Focused coverage for the cursor-free supervised managed-copy parent. */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

function managed_copy_supervised_handler_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-managed-copy-supervised-job-handler.php';

final class Managed_Copy_Supervised_Handler_Test_Runner {
	public $calls = 0;
	public $result;

	public function __construct( array $result ) {
		$this->result = $result;
	}

	public function run( array $job_envelope ): array {
		++$this->calls;
		return $this->result;
	}
}

final class Managed_Copy_Supervised_Handler_Throwing_Runner {
	public function run( array $job_envelope ): array {
		throw new RuntimeException( 'private runner failure' );
	}
}

function managed_copy_supervised_handler_envelope(): array {
	$application_ref = 'import_application_v1_11111111-1111-4111-8111-111111111111';
	$payload = array( 'schema_version' => 2, 'application_ref' => $application_ref, 'expected_application_revision' => 1, 'application_actor_id' => 23 );
	$identity = Free_Library_Source_Canonical_JSON::encode( array( 'kind' => 'blob_import', 'payload_schema_version' => 2, 'max_attempts' => 2, 'source_id' => '22222222-2222-4222-8222-222222222222', 'source_configuration_generation' => 4, 'payload' => $payload ) );
	return array(
		'schema_version' => 1,
		'job_id' => '33333333-3333-4333-8333-333333333333',
		'command' => array( 'schema_version' => 1, 'kind' => 'blob_import', 'payload_schema_version' => 2, 'max_attempts' => 2, 'idempotency_fingerprint' => $identity['fingerprint'], 'source_id' => '22222222-2222-4222-8222-222222222222', 'source_configuration_generation' => 4, 'payload' => $payload ),
		'state' => 'leased',
		'revision' => 2,
		'attempt' => 1,
		'max_attempts' => 2,
		'checkpoint_revision' => 0,
		'checkpoint_fingerprint' => null,
		'checkpoint' => null,
		'completed_units' => 0,
		'total_units' => null,
		'available_at' => '2026-08-31 10:00:00',
		'lease_owner_fingerprint' => str_repeat( 'a', 64 ),
		'lease_token_fingerprint' => str_repeat( 'b', 64 ),
		'lease_expires_at' => '2026-08-31 11:00:00',
		'cancel_requested_at' => null,
		'result' => null,
		'reason_code' => null,
		'error_fingerprint' => null,
		'created_at' => '2026-08-31 09:00:00',
		'updated_at' => '2026-08-31 10:00:00',
		'terminal_at' => null,
	);
}

$complete = array( 'schema_version' => 1, 'outcome' => 'complete', 'reason_code' => 'accepted', 'counts' => array( 'completed_units' => 1, 'total_units' => 1 ), 'cursor_id' => null, 'cursor_fingerprint' => null, 'retry_delay_seconds' => null, 'error_fingerprint' => null );
$runner = new Managed_Copy_Supervised_Handler_Test_Runner( array( 'schema_version' => 1, 'state' => 'ok', 'reason_code' => 'accepted', 'handler_result' => $complete, 'error_fingerprint' => null ) );
$handler = new Free_Library_Managed_Copy_Supervised_Job_Handler( $runner );
managed_copy_supervised_handler_assert( 'blob_import' === $handler->job_kind() && 2 === $handler->schema_version(), 'Parent handler must own blob_import payload schema v2.' );
$result = $handler->handle( managed_copy_supervised_handler_envelope() );
managed_copy_supervised_handler_assert( $complete === $result && 1 === $runner->calls, 'Valid envelope must invoke the runner once and return its validated result.' );

$invalid = managed_copy_supervised_handler_envelope();
$invalid['command']['payload_schema_version'] = 1;
$invalid['command']['payload'] = array( 'schema_version' => 1, 'source_object_id' => 'object-1', 'expected_observation_revision' => 1, 'target_store_id' => 'store-1' );
$invalid_runner = new Managed_Copy_Supervised_Handler_Test_Runner( array( 'private' => 'must-not-be-called' ) );
$invalid_handler = new Free_Library_Managed_Copy_Supervised_Job_Handler( $invalid_runner );
$invalid_result = $invalid_handler->handle( $invalid );
managed_copy_supervised_handler_assert( 0 === $invalid_runner->calls, 'Invalid v1 envelope must not call the v2 runner.' );
managed_copy_supervised_handler_assert( 'quarantine' === $invalid_result['outcome'] && null === $invalid_result['cursor_id'] && null === $invalid_result['cursor_fingerprint'], 'Invalid envelope must quarantine with null cursors.' );

$retry_runner = new Managed_Copy_Supervised_Handler_Test_Runner( array( 'schema_version' => 1, 'state' => 'failed', 'reason_code' => 'timeout', 'handler_result' => null, 'error_fingerprint' => str_repeat( 'f', 64 ) ) );
$retry_handler = new Free_Library_Managed_Copy_Supervised_Job_Handler( $retry_runner );
$retry_result = $retry_handler->handle( managed_copy_supervised_handler_envelope() );
managed_copy_supervised_handler_assert( 'retry' === $retry_result['outcome'] && 60 === $retry_result['retry_delay_seconds'] && 1 === $retry_runner->calls, 'Timeout supervision must retry with the fixed delay.' );

try {
	new Free_Library_Managed_Copy_Supervised_Job_Handler( new stdClass() );
	managed_copy_supervised_handler_assert( false, 'A runner without run() must be rejected.' );
} catch ( InvalidArgumentException $exception ) {
	managed_copy_supervised_handler_assert( true, 'Invalid runner rejection is finite.' );
}
$throwing_handler = new Free_Library_Managed_Copy_Supervised_Job_Handler( new Managed_Copy_Supervised_Handler_Throwing_Runner() );
$throwing_result = $throwing_handler->handle( managed_copy_supervised_handler_envelope() );
managed_copy_supervised_handler_assert( 'retry' === $throwing_result['outcome'] && 60 === $throwing_result['retry_delay_seconds'], 'A runner exception must map to a finite process-failure retry without exposing exception text.' );
managed_copy_supervised_handler_assert( false === strpos( serialize( $throwing_result ), 'private runner failure' ), 'Runner exception text must never enter the parent result.' );

fwrite( STDOUT, "managed copy supervised job handler tests passed\n" );
