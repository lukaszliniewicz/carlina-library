<?php
/** Focused acceptance coverage for the managed-copy durable-job child. */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-managed-copy-job-child.php';

function managed_copy_job_child_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function managed_copy_job_child_same( $expected, $actual, string $message ): void {
	managed_copy_job_child_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

function managed_copy_job_child_descriptor( string $application_ref, string $state, int $revision ): array {
	$created = '2026-08-31 09:00:00';
	$updated = $created;
	$blob_ready = null;
	$applied = null;
	if ( 'copying' === $state ) {
		$updated = '2026-08-31 09:00:01';
	} elseif ( 'blob_ready' === $state ) {
		$updated = '2026-08-31 09:00:02';
		$blob_ready = $updated;
	} elseif ( 'applied' === $state ) {
		$blob_ready = '2026-08-31 09:00:02';
		$updated = '2026-08-31 09:00:03';
		$applied = $updated;
	}
	return array(
		'application_ref' => $application_ref,
		'revision'        => $revision,
		'lifecycle_state' => $state,
		'recovery_state'  => 'none',
		'strategy'        => 'copy_to_managed_blob',
		'created_at'      => $created,
		'updated_at'      => $updated,
		'prepared_at'     => $created,
		'blob_ready_at'   => $blob_ready,
		'applied_at'      => $applied,
	);
}

function managed_copy_job_child_authority( array $application, string $source_id = '33333333-3333-4333-8333-333333333333', int $generation = 1, string $state = 'ok', string $reason = 'accepted' ): array {
	return array(
		'schema_version'                  => 1,
		'state'                           => $state,
		'application'                     => 'ok' === $state ? $application : null,
		'source_id'                       => 'ok' === $state ? $source_id : null,
		'source_configuration_generation' => 'ok' === $state ? $generation : null,
		'reason_code'                     => $reason,
	);
}

function managed_copy_job_child_managed_result( array $application, string $state = 'ok', string $reason = 'accepted' ): array {
	return array(
		'schema_version' => 1,
		'state'          => $state,
		'application'    => 'ok' === $state ? $application : null,
		'managed_blob'   => 'ok' === $state ? array(
			'schema_version'  => 1,
			'blob_id'         => '44444444-4444-4444-8444-444444444444',
			'store_kind'      => 'local_private',
			'lifecycle_state' => 'available',
		) : null,
		'reason_code'     => $reason,
	);
}

function managed_copy_job_child_envelope( string $application_ref, int $actor = 9, string $source_id = '33333333-3333-4333-8333-333333333333', int $generation = 1 ): array {
	$payload = array(
		'schema_version'                => 2,
		'application_ref'               => $application_ref,
		'expected_application_revision' => 1,
		'application_actor_id'          => $actor,
	);
	$identity = array(
		'kind'                           => 'blob_import',
		'payload_schema_version'         => 2,
		'max_attempts'                  => 2,
		'source_id'                     => $source_id,
		'source_configuration_generation' => $generation,
		'payload'                       => $payload,
	);
	$encoded = Free_Library_Source_Canonical_JSON::encode( $identity );
	return array(
		'schema_version'                => 1,
		'job_id'                        => '22222222-2222-4222-8222-222222222222',
		'command'                       => array(
			'schema_version'                 => 1,
			'kind'                           => 'blob_import',
			'payload_schema_version'         => 2,
			'max_attempts'                  => 2,
			'idempotency_fingerprint'        => $encoded['fingerprint'],
			'source_id'                     => $source_id,
			'source_configuration_generation' => $generation,
			'payload'                       => $payload,
		),
		'state'                         => 'leased',
		'revision'                      => 1,
		'attempt'                       => 1,
		'max_attempts'                  => 2,
		'checkpoint_revision'           => 0,
		'checkpoint_fingerprint'        => null,
		'checkpoint'                    => null,
		'completed_units'               => 0,
		'total_units'                   => null,
		'available_at'                  => '2026-08-31 10:00:00',
		'lease_owner_fingerprint'       => str_repeat( 'c', 64 ),
		'lease_token_fingerprint'       => hash( 'sha256', str_repeat( 'b', 64 ) ),
		'lease_expires_at'              => '2026-08-31 11:00:00',
		'cancel_requested_at'           => null,
		'result'                        => null,
		'reason_code'                   => null,
		'error_fingerprint'             => null,
		'created_at'                    => '2026-08-31 09:00:00',
		'updated_at'                    => '2026-08-31 10:00:00',
		'terminal_at'                   => null,
	);
}

final class Managed_Copy_Job_Child_Test_Journal {
	public $calls = 0;
	public $requests = array();
	public $actors = array();
	public $authority;

	public function load_managed_copy_job_authority( array $request, $actor ): array {
		++$this->calls;
		$this->requests[] = $request;
		$this->actors[] = $actor;
		return $this->authority;
	}
}

final class Managed_Copy_Job_Child_Test_Handler {
	public $calls = 0;
	public $requests = array();
	public $actors = array();
	public $result;
	public $throw = false;

	public function execute( array $request, $actor ): array {
		++$this->calls;
		$this->requests[] = $request;
		$this->actors[] = $actor;
		if ( $this->throw ) {
			throw new RuntimeException( 'synthetic handler failure' );
		}
		return $this->result;
	}
}

$application_ref = 'import_application_v1_11111111-1111-4111-8111-111111111111';
$source_id = '33333333-3333-4333-8333-333333333333';
$journal = new Managed_Copy_Job_Child_Test_Journal();
$handler = new Managed_Copy_Job_Child_Test_Handler();
$child = new Free_Library_Managed_Copy_Job_Child( $journal, $handler );

/* Each valid application descendant is accepted, and the child derives the
 * current revision solely from the redacted server descriptor. */
foreach ( array( 1 => 'prepared', 2 => 'copying', 3 => 'blob_ready', 4 => 'applied' ) as $revision => $state ) {
	$application = managed_copy_job_child_descriptor( $application_ref, $state, $revision );
	$journal->authority = managed_copy_job_child_authority( $application, $source_id, 1 );
	$handler->result = managed_copy_job_child_managed_result( $application );
	$before = $handler->calls;
	$result = $child->handle( managed_copy_job_child_envelope( $application_ref ) );
	managed_copy_job_child_same( 'complete', $result['outcome'], 'Accepted revision ' . $revision . ' completes' );
	managed_copy_job_child_same( $before + 1, $handler->calls, 'Accepted revision ' . $revision . ' invokes the managed handler once' );
	managed_copy_job_child_same( $revision, $handler->requests[ count( $handler->requests ) - 1 ]['expected_revision'], 'Accepted revision ' . $revision . ' uses the server descriptor revision' );
	managed_copy_job_child_same( array( 'schema_version' => 1, 'application_ref' => $application_ref, 'expected_application_revision' => 1 ), $journal->requests[ count( $journal->requests ) - 1 ], 'Authority request is the fixed revision-one anchor' );
	managed_copy_job_child_same( 9, $journal->actors[ count( $journal->actors ) - 1 ], 'Actor is supplied out of band to authority' );
}

/* Refusal and enclosing-job identity disagreement happen before any managed
 * handler call. */
$refusal_journal = new Managed_Copy_Job_Child_Test_Journal();
$refusal_handler = new Managed_Copy_Job_Child_Test_Handler();
$refusal_journal->authority = managed_copy_job_child_authority( array(), $source_id, 1, 'failed', 'forbidden' );
$refusal_child = new Free_Library_Managed_Copy_Job_Child( $refusal_journal, $refusal_handler );
$refusal = $refusal_child->handle( managed_copy_job_child_envelope( $application_ref ) );
managed_copy_job_child_same( 'fail', $refusal['outcome'], 'Forbidden authority maps through the authority result contract' );
managed_copy_job_child_same( 0, $refusal_handler->calls, 'Authority refusal does not call the managed handler' );

$mismatch_application = managed_copy_job_child_descriptor( $application_ref, 'copying', 2 );
$mismatch_journal = new Managed_Copy_Job_Child_Test_Journal();
$mismatch_handler = new Managed_Copy_Job_Child_Test_Handler();
$mismatch_journal->authority = managed_copy_job_child_authority( $mismatch_application, $source_id, 1 );
$mismatch_child = new Free_Library_Managed_Copy_Job_Child( $mismatch_journal, $mismatch_handler );
$mismatch = $mismatch_child->handle( managed_copy_job_child_envelope( $application_ref, 9, '55555555-5555-4555-8555-555555555555' ) );
managed_copy_job_child_same( 'quarantine', $mismatch['outcome'], 'Enclosing source mismatch quarantines' );
managed_copy_job_child_same( 0, $mismatch_handler->calls, 'Source mismatch does not call the managed handler' );
$generation_mismatch = $mismatch_child->handle( managed_copy_job_child_envelope( $application_ref, 9, $source_id, 2 ) );
managed_copy_job_child_same( 'quarantine', $generation_mismatch['outcome'], 'Enclosing source-generation mismatch quarantines' );
managed_copy_job_child_same( 0, $mismatch_handler->calls, 'Generation mismatch does not call the managed handler' );

$wrong_application = managed_copy_job_child_descriptor( 'import_application_v1_aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'copying', 2 );
$mismatch_journal->authority = managed_copy_job_child_authority( $wrong_application, $source_id, 1 );
$wrong_application_result = $mismatch_child->handle( managed_copy_job_child_envelope( $application_ref ) );
managed_copy_job_child_same( 'quarantine', $wrong_application_result['outcome'], 'Application reference mismatch quarantines' );
managed_copy_job_child_same( 0, $mismatch_handler->calls, 'Application mismatch does not call the managed handler' );

$invalid_journal = new Managed_Copy_Job_Child_Test_Journal();
$invalid_handler = new Managed_Copy_Job_Child_Test_Handler();
$invalid_journal->authority = managed_copy_job_child_authority( $mismatch_application, $source_id, 1 );
$invalid_child = new Free_Library_Managed_Copy_Job_Child( $invalid_journal, $invalid_handler );
$invalid_envelope = managed_copy_job_child_envelope( $application_ref );
$invalid_envelope['state'] = 'queued';
$invalid = $invalid_child->handle( $invalid_envelope );
managed_copy_job_child_same( 'quarantine', $invalid['outcome'], 'Invalid leased envelope quarantines' );
managed_copy_job_child_same( 0, $invalid_journal->calls, 'Invalid envelope does not call authority' );
managed_copy_job_child_same( 0, $invalid_handler->calls, 'Invalid envelope does not call managed handler' );

$malformed_authority_journal = new Managed_Copy_Job_Child_Test_Journal();
$malformed_authority_handler = new Managed_Copy_Job_Child_Test_Handler();
$malformed_authority_journal->authority = array( 'schema_version' => 1, 'state' => 'ok' );
$malformed_authority_child = new Free_Library_Managed_Copy_Job_Child( $malformed_authority_journal, $malformed_authority_handler );
$malformed_authority = $malformed_authority_child->handle( managed_copy_job_child_envelope( $application_ref ) );
managed_copy_job_child_same( 'quarantine', $malformed_authority['outcome'], 'Malformed authority result quarantines' );
managed_copy_job_child_same( 0, $malformed_authority_handler->calls, 'Malformed authority does not call managed handler' );

$throwing_handler = new Managed_Copy_Job_Child_Test_Handler();
$throwing_handler->throw = true;
$throwing_journal = new Managed_Copy_Job_Child_Test_Journal();
$throwing_journal->authority = managed_copy_job_child_authority( $mismatch_application, $source_id, 1 );
$throwing_child = new Free_Library_Managed_Copy_Job_Child( $throwing_journal, $throwing_handler );
$thrown = $throwing_child->handle( managed_copy_job_child_envelope( $application_ref ) );
managed_copy_job_child_same( 'retry', $thrown['outcome'], 'Managed handler exception maps to a retry' );
managed_copy_job_child_same( 1, $throwing_handler->calls, 'Managed handler exception remains at-most-once' );

$malformed_managed_handler = new Managed_Copy_Job_Child_Test_Handler();
$malformed_managed_journal = new Managed_Copy_Job_Child_Test_Journal();
$malformed_managed_journal->authority = managed_copy_job_child_authority( $mismatch_application, $source_id, 1 );
$malformed_managed_handler->result = array( 'unexpected' => true );
$malformed_managed_child = new Free_Library_Managed_Copy_Job_Child( $malformed_managed_journal, $malformed_managed_handler );
$malformed_managed = $malformed_managed_child->handle( managed_copy_job_child_envelope( $application_ref ) );
managed_copy_job_child_same( 'quarantine', $malformed_managed['outcome'], 'Malformed managed-copy result quarantines through its contract mapper' );
managed_copy_job_child_same( 1, $malformed_managed_handler->calls, 'Malformed managed-copy result still comes from one handler call' );

/* Protocol framing is request-bound; malformed input is rejected before the
 * journal or managed handler can be reached. */
$protocol_application = managed_copy_job_child_descriptor( $application_ref, 'prepared', 1 );
$protocol_journal = new Managed_Copy_Job_Child_Test_Journal();
$protocol_journal->authority = managed_copy_job_child_authority( $protocol_application, $source_id, 1 );
$protocol_handler = new Managed_Copy_Job_Child_Test_Handler();
$protocol_handler->result = managed_copy_job_child_managed_result( $protocol_application );
$protocol_child = new Free_Library_Managed_Copy_Job_Child( $protocol_journal, $protocol_handler );
$protocol_request = Free_Library_Supervised_Php_Child_Protocol::prepare_request( managed_copy_job_child_envelope( $application_ref ) );
$protocol_response_payload = $protocol_child->respond( $protocol_request['payload'] );
managed_copy_job_child_assert( is_string( $protocol_response_payload ), 'Accepted protocol request returns only the response payload' );
$protocol_response = Free_Library_Supervised_Php_Child_Protocol::accept_response( $protocol_response_payload, $protocol_request['request_fingerprint'] );
managed_copy_job_child_same( 'accepted', $protocol_response['reason_code'], 'Protocol response is bound to the request fingerprint' );
managed_copy_job_child_same( 1, $protocol_handler->calls, 'Protocol exchange calls the managed handler once' );
$malformed_protocol = $protocol_child->respond( '{not-json' );
managed_copy_job_child_same( null, $malformed_protocol, 'Malformed protocol request returns null' );
managed_copy_job_child_same( 1, $protocol_handler->calls, 'Malformed protocol request does not call the managed handler' );

/* Child output and the exact internal managed request carry no protected
 * source, locator, store, policy, digest, or blob fields. */
$protected = array( 'id', 'actor', 'actor_id', 'review', 'review_id', 'target', 'target_item_id', 'target_item_version_id', 'alias', 'blob_store_alias', 'store', 'store_kind', 'store_identity_fingerprint', 'policy', 'principal', 'binding', 'binding_uuid', 'managed_blob_uuid', 'path', 'locator', 'digest', 'content_fingerprint', 'source_object_id', 'source_object_uuid', 'source_uuid', 'managed_blob', 'blob' );
$protected_keys = static function ( $value ) use ( &$protected_keys, $protected ): bool {
	if ( ! is_array( $value ) ) {
		return true;
	}
	foreach ( $value as $key => $child ) {
		if ( in_array( (string) $key, $protected, true ) || ! $protected_keys( $child ) ) {
			return false;
		}
	}
	return true;
};
managed_copy_job_child_assert( $protected_keys( $protocol_response['handler_result'] ), 'Protocol result contains no protected fields' );
managed_copy_job_child_assert( array( 'schema_version', 'application_ref', 'expected_revision' ) === array_keys( $protocol_handler->requests[0] ), 'Managed handler request has only the exact application revision fields' );

fwrite( STDOUT, "managed copy job child acceptance tests passed\n" );
