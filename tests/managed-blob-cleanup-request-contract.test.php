<?php
/** Focused pure-contract coverage for ADR-0054 P3-06e. */
define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-managed-blob-cleanup-request-contract.php';

function managed_blob_cleanup_contract_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

$class = 'Free_Library_Managed_Blob_Cleanup_Request_Contract';
$uuid  = '11111111-1111-4111-8111-111111111111';
$blob  = array( 'schema_version' => 1, 'blob_id' => $uuid, 'blob_revision' => 2 );
$request = array( 'schema_version' => 1, 'blob_ref' => $blob, 'actor' => 7 );

managed_blob_cleanup_contract_assert( ( new ReflectionClass( $class ) )->isFinal(), 'contract is final' );
managed_blob_cleanup_contract_assert(
	array(
		'free-library/managed-blob-cleanup-request-intent/v1',
		'free-library/managed-blob-cleanup-blob-snapshot/v1',
		'free-library/managed-blob-cleanup-reference-audit/v1',
		'free-library/managed-blob-cleanup-request/v1',
	) === array(
		$class::REQUEST_INTENT_DOMAIN,
		$class::BLOB_SNAPSHOT_DOMAIN,
		$class::REFERENCE_AUDIT_DOMAIN,
		$class::REQUEST_DOMAIN,
	),
	'four fingerprint namespaces retain their exact canonical identity'
);
managed_blob_cleanup_contract_assert( array( 'schema_version', 'blob_ref', 'actor' ) === $class::request_keys(), 'request keys are exact and ordered' );
managed_blob_cleanup_contract_assert( array( 'schema_version', 'blob_id', 'blob_revision' ) === $class::blob_ref_keys(), 'blob reference keys are exact and ordered' );
managed_blob_cleanup_contract_assert( $request === $class::validate_request( $request ), 'valid request is normalized without caller material' );
managed_blob_cleanup_contract_assert( null === $class::validate_request( array( 'schema_version' => 1, 'blob_ref' => $blob, 'actor' => '7' ) ), 'numeric-string actor is rejected' );
managed_blob_cleanup_contract_assert( null === $class::validate_request( array( 'schema_version' => 1, 'actor' => 7, 'blob_ref' => $blob ) ), 'wrong key order is rejected' );
$unknown = $request;
$unknown['fingerprint'] = str_repeat( 'a', 64 );
managed_blob_cleanup_contract_assert( null === $class::validate_request( $unknown ), 'caller fingerprints and unknown fields are rejected' );
$uppercase = $request;
$uppercase['blob_ref']['blob_id'] = 'AAAAAAAA-AAAA-4AAA-8AAA-AAAAAAAAAAAA';
managed_blob_cleanup_contract_assert( null === $class::validate_request( $uppercase ), 'uppercase UUID is rejected' );
$revision_changed = $request;
$revision_changed['blob_ref']['blob_revision'] = 3;
managed_blob_cleanup_contract_assert( $class::request_intent_fingerprint( $request ) !== $class::request_intent_fingerprint( $revision_changed ), 'request revision changes intent fingerprint' );
$actor_changed = $request;
$actor_changed['actor'] = 8;
managed_blob_cleanup_contract_assert( $class::request_intent_fingerprint( $request ) !== $class::request_intent_fingerprint( $actor_changed ), 'actor changes intent fingerprint' );

$store_ref  = 'primary_store';
$object_fp  = str_repeat( 'b', 64 );
$snapshot   = array(
	'schema_version'         => 1,
	'blob_id'                => $uuid,
	'blob_revision'          => 2,
	'store_kind'            => 'local_private',
	'store_ref'             => $store_ref,
	'store_ref_fingerprint' => hash( 'sha256', $store_ref ),
	'object_ref'            => 'put-v1-' . $object_fp,
	'object_ref_fingerprint' => $object_fp,
	'integrity_algorithm'   => 'sha256',
	'integrity_fingerprint' => str_repeat( 'c', 64 ),
	'size_bytes'            => 42,
	'media_type'            => 'application/pdf',
	'blob_lifecycle_state'  => 'available',
	'created_by'            => null,
	'updated_by'            => 7,
	'created_at'            => '2026-08-31 12:00:00',
	'updated_at'            => '2026-08-31 12:01:00',
);
managed_blob_cleanup_contract_assert( $snapshot === $class::validate_blob_snapshot( $snapshot ), 'complete available snapshot validates' );
managed_blob_cleanup_contract_assert( $class::valid_fingerprint( $class::blob_snapshot_fingerprint( $snapshot ) ), 'snapshot fingerprint is lowercase SHA-256' );
$snapshot_tampered = $snapshot;
$snapshot_tampered['store_ref'] = 'other_store';
managed_blob_cleanup_contract_assert( null === $class::validate_blob_snapshot( $snapshot_tampered ), 'store reference fingerprint mismatch is rejected' );
$snapshot_tampered = $snapshot;
$snapshot_tampered['object_ref'] = 'put-v1-' . str_repeat( 'd', 64 );
managed_blob_cleanup_contract_assert( null === $class::validate_blob_snapshot( $snapshot_tampered ), 'object reference mismatch is rejected' );
$snapshot_tampered = $snapshot;
$snapshot_tampered['updated_at'] = '2026-07-31 12:01:00';
managed_blob_cleanup_contract_assert( null === $class::validate_blob_snapshot( $snapshot_tampered ), 'reverse timestamp order is rejected' );
$pending = $snapshot;
$pending['blob_lifecycle_state'] = 'pending';
$pending['blob_revision'] = 1;
managed_blob_cleanup_contract_assert( null !== $class::validate_blob_snapshot( $pending ), 'pending revision-1 snapshot validates for retention' );
$pending['blob_revision'] = 2;
managed_blob_cleanup_contract_assert( null === $class::validate_blob_snapshot( $pending ), 'pending snapshots with a noncanonical revision are rejected' );

$audit = array(
	'schema_version'              => 1,
	'source_schema_version'       => 11,
	'audit_contract_version'      => 1,
	'blob_snapshot_fingerprint'   => $class::blob_snapshot_fingerprint( $snapshot ),
	'reference_families'          => $class::BLOB_REFERENCE_FAMILIES,
	'binding_reference_count'     => 0,
	'application_reference_count' => 0,
	'cleanup_job_reference_count' => 0,
	'audited_at'                  => '2026-08-31 12:02:00',
);
managed_blob_cleanup_contract_assert( $audit === $class::validate_reference_audit( $audit ), 'zero-reference audit validates' );
managed_blob_cleanup_contract_assert( $class::reference_audit_fingerprint( $audit ) === $class::audit_fingerprint( $audit ), 'audit fingerprint alias is stable' );
$audit_changed = $audit;
$audit_changed['binding_reference_count'] = 1;
managed_blob_cleanup_contract_assert( $class::reference_audit_fingerprint( $audit ) !== $class::reference_audit_fingerprint( $audit_changed ), 'audit counts change audit fingerprint' );

$material = array(
	'schema_version'              => 1,
	'request_id'                  => $uuid,
	'request_intent_fingerprint'  => $class::request_intent_fingerprint( $request ),
	'blob_snapshot_fingerprint'   => $class::blob_snapshot_fingerprint( $snapshot ),
	'reference_audit_fingerprint' => $class::reference_audit_fingerprint( $audit ),
	'blob_id'                     => $uuid,
	'blob_revision'               => 2,
	'store_kind'                  => 'local_private',
	'store_ref_fingerprint'       => $snapshot['store_ref_fingerprint'],
	'object_ref_fingerprint'      => $object_fp,
	'integrity_algorithm'         => 'sha256',
	'integrity_fingerprint'       => $snapshot['integrity_fingerprint'],
	'size_bytes'                  => 42,
	'media_type'                  => 'application/pdf',
	'blob_lifecycle_state'        => 'available',
	'actor'                       => 7,
	'lifecycle_state'             => 'requested',
	'revision'                    => 1,
	'created_at'                  => '2026-08-31 12:02:00',
	'updated_at'                  => '2026-08-31 12:02:00',
);
$durable_fp = $class::request_fingerprint( $material );
managed_blob_cleanup_contract_assert( $class::valid_fingerprint( $durable_fp ), 'durable request fingerprint is lowercase SHA-256' );
$domains = array( $class::request_intent_fingerprint( $request ), $class::blob_snapshot_fingerprint( $snapshot ), $class::reference_audit_fingerprint( $audit ), $durable_fp );
managed_blob_cleanup_contract_assert( 4 === count( array_unique( $domains ) ), 'four fingerprint domains are distinct for this material' );

$descriptor = array( 'schema_version' => 1, 'request_id' => $uuid, 'request_fingerprint' => $durable_fp, 'request_intent_fingerprint' => $material['request_intent_fingerprint'], 'blob_snapshot_fingerprint' => $material['blob_snapshot_fingerprint'], 'reference_audit_fingerprint' => $material['reference_audit_fingerprint'], 'lifecycle_state' => 'requested', 'revision' => 1 );
$success = array( 'schema_version' => 1, 'state' => 'ok', 'cleanup_request' => $descriptor, 'reason_code' => 'accepted' );
managed_blob_cleanup_contract_assert( $class::valid_result( $success ), 'redacted success result validates' );
managed_blob_cleanup_contract_assert( false === strpos( serialize( $success ), $uuid ) ? false : true, 'opaque request UUID is the only identity exposed' );
managed_blob_cleanup_contract_assert( $class::valid_result( array( 'schema_version' => 1, 'state' => 'retained', 'cleanup_request' => null, 'reason_code' => 'referenced' ) ), 'referenced result validates' );
managed_blob_cleanup_contract_assert( $class::valid_result( array( 'schema_version' => 1, 'state' => 'retained', 'cleanup_request' => null, 'reason_code' => 'in_flight' ) ), 'in-flight result validates' );
managed_blob_cleanup_contract_assert( $class::valid_result( array( 'schema_version' => 1, 'state' => 'unavailable', 'cleanup_request' => null, 'reason_code' => 'transient_failure' ) ), 'unavailable result validates' );
$tampered_result = $success;
$tampered_result['cleanup_request']['revision'] = 2;
managed_blob_cleanup_contract_assert( ! $class::valid_result( $tampered_result ), 'tampered redacted descriptor is rejected' );

$schema = $class::schema();
managed_blob_cleanup_contract_assert( 11 === $schema['source_schema_version'] && true === $schema['authority']['reference_audit'] && true === $schema['authority']['request_persistence'], 'schema declares v11 audit and request persistence' );
foreach ( array( 'policy', 'confirmation', 'provider_io', 'stat', 'open', 'read', 'put', 'request_delete', 'blob_transition', 'binding_mutation', 'application_mutation', 'job_mutation', 'job_enqueue', 'job_handler', 'route', 'browser', 'mcp', 'runtime_construction', 'detach', 'delete', 'trash', 'physical_cleanup' ) as $capability ) {
	managed_blob_cleanup_contract_assert( false === $schema['authority'][ $capability ], "{$capability} remains outside authority" );
}
fwrite( STDOUT, "managed blob cleanup request contract tests passed\n" );
