<?php
declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-retention-quarantine-contract.php';

function retention_quarantine_contract_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function retention_quarantine_contract_same( $expected, $actual, string $message ): void {
	retention_quarantine_contract_assert( $expected === $actual, $message );
}

$class = 'Free_Library_Source_Retention_Quarantine_Contract';
$opening_binding = Free_Library_Catalogue_Asset_Binding_Contract::materialize_binding(
	array(
		'schema_version'                  => 1,
		'binding_id'                      => '123e4567-e89b-42d3-a456-426614174000',
		'binding_revision'                => 1,
		'item_id'                         => 4,
		'item_version_id'                 => 5,
		'asset_kind'                      => 'source_object',
		'source_object_id'                => '123e4567-e89b-42d3-a456-426614174001',
		'managed_blob_id'                 => null,
		'source_configuration_generation' => 7,
		'state'                           => 'active',
	)
);
retention_quarantine_contract_assert( is_array( $opening_binding ), 'Opening binding fixture materializes.' );
$opening_ref = array(
	'schema_version'      => 1,
	'binding_id'          => $opening_binding['binding_id'],
	'binding_revision'    => 1,
	'binding_fingerprint' => $opening_binding['binding_fingerprint'],
);
$confirmation_ref = 'source_retention_confirmation_v1_123e4567-e89b-42d3-a456-426614174002';
$command = array(
	'schema_version'           => 1,
	'binding_ref'              => $opening_ref,
	'review_intent_fingerprint' => str_repeat( 'a', 64 ),
	'actor'                    => 17,
	'confirmation_ref'         => $confirmation_ref,
);
retention_quarantine_contract_same( $class::command_keys(), array_keys( $command ), 'Command keys are exact and ordered.' );
retention_quarantine_contract_same( $command, $class::validate_command( $command ), 'Exact command validates.' );
foreach ( array( -1, 0, $class::MAX_IDENTIFIER + 1 ) as $actor ) {
	$invalid = $command;
	$invalid['actor'] = $actor;
	retention_quarantine_contract_assert( null === $class::validate_command( $invalid ), 'Actor bounds fail closed.' );
}
$invalid = $command;
$invalid['confirmation_ref'] = 'source_retention_confirmation_v1_not-a-uuid';
retention_quarantine_contract_assert( null === $class::validate_command( $invalid ), 'Malformed confirmation reference is rejected.' );
$invalid = $command;
$invalid['binding_ref'] = 'not-an-array';
retention_quarantine_contract_assert( null === $class::validate_command( $invalid ), 'Scalar binding reference is rejected without throwing.' );
$invalid = $command;
$invalid['fact_kind'] = 'object_not_found';
retention_quarantine_contract_assert( null === $class::validate_command( $invalid ), 'Caller-selected fact is forbidden.' );

$quarantined_binding = Free_Library_Catalogue_Asset_Binding_Contract::materialize_binding(
	array(
		'schema_version'                  => 1,
		'binding_id'                      => $opening_binding['binding_id'],
		'binding_revision'                => 2,
		'item_id'                         => 4,
		'item_version_id'                 => 5,
		'asset_kind'                      => 'source_object',
		'source_object_id'                => $opening_binding['source_object_id'],
		'managed_blob_id'                 => null,
		'source_configuration_generation' => 7,
		'state'                           => 'quarantined',
	)
);
retention_quarantine_contract_assert( is_array( $quarantined_binding ), 'Resulting binding fixture materializes.' );
$resulting_ref = array( 'schema_version' => 1, 'binding_id' => $quarantined_binding['binding_id'], 'binding_revision' => 2, 'binding_fingerprint' => $quarantined_binding['binding_fingerprint'] );
$action_audit_material = array(
	'schema_version'        => 1,
	'opening_binding_ref'   => $opening_ref,
	'resulting_binding_ref' => $resulting_ref,
	'created_by'            => 11,
	'created_at'            => '2026-08-29 10:00:00',
	'updated_by'            => 17,
	'updated_at'            => '2026-08-31 10:00:00',
);
$action_audit_fingerprint = $class::action_audit_fingerprint( $action_audit_material );
retention_quarantine_contract_assert( is_string( $action_audit_fingerprint ), 'Exact resulting binding audit material has a domain-separated fingerprint.' );
foreach ( array( 'created_by', 'created_at', 'updated_by', 'updated_at' ) as $field ) {
	$changed = $action_audit_material;
	$changed[ $field ] = false !== strpos( $field, '_by' ) ? $changed[ $field ] + 1 : '2026-08-31 11:00:00';
	retention_quarantine_contract_assert( $class::action_audit_fingerprint( $changed ) !== $action_audit_fingerprint, "Action audit fingerprint changes with {$field}." );
}

$case_ref = 'source_retention_case_v1_123e4567-e89b-42d3-a456-426614174003';
$context = array(
	'binding_ref'              => $opening_ref,
	'item_id'                  => 4,
	'item_version_id'          => 5,
	'case_ref'                 => $case_ref,
	'evidence_fingerprint'     => str_repeat( 'b', 64 ),
	'fact_kind'                => 'source_disabled',
	'review_intent_fingerprint' => str_repeat( 'a', 64 ),
	'review'                   => array( 'actor_id' => 11 ),
	'action_audit_fingerprint' => $action_audit_fingerprint,
);
$policy = $class::expected_policy( $context, 17, true );
retention_quarantine_contract_assert( is_array( $policy ) && null !== $class::validate_policy_decision( $policy ), 'Exact allowed policy validates.' );
retention_quarantine_contract_same( $class::policy_decision_keys(), array_keys( $policy ), 'Policy keys are exact and ordered.' );
retention_quarantine_contract_same( $class::subject_keys(), array_keys( $policy['subject'] ), 'Policy subject keys are exact and ordered.' );
retention_quarantine_contract_same( $class::policy_factor_keys(), array_keys( $policy['factors'] ), 'Policy factor keys are exact and ordered.' );
retention_quarantine_contract_assert( is_array( $class::expected_policy( $context, 17, false ) ), 'Exact denied policy is structurally valid.' );
foreach ( array( 'item_id', 'item_version_id', 'case_ref', 'evidence_fingerprint', 'fact_kind', 'review_intent_fingerprint', 'review_actor', 'action_audit_fingerprint' ) as $field ) {
	$changed = $policy;
	if ( 'item_id' === $field || 'item_version_id' === $field ) {
		$changed['subject'][ $field ]++;
	} elseif ( 'review_actor' === $field ) {
		$changed['factors'][ $field ]++;
	} elseif ( 'case_ref' === $field ) {
		$changed['factors'][ $field ] = 'source_retention_case_v1_123e4567-e89b-42d3-a456-426614174004';
	} elseif ( 'fact_kind' === $field ) {
		$changed['factors'][ $field ] = 'stale_generation';
	} else {
		$changed['factors'][ $field ] = str_repeat( 'c', 64 );
	}
	retention_quarantine_contract_assert( $class::policy_fingerprint( $changed ) !== $policy['factors']['policy_fingerprint'], "Policy fingerprint changes with {$field}." );
}
$tampered = $policy;
$tampered['factors']['policy_fingerprint'] = str_repeat( 'f', 64 );
retention_quarantine_contract_assert( null === $class::validate_policy_decision( $tampered ), 'Tampered policy fingerprint is rejected.' );
$malformed = $policy;
$malformed['subject']['binding_ref'] = 'not-an-array';
retention_quarantine_contract_assert( null === $class::validate_policy_decision( $malformed ), 'Scalar policy binding reference is rejected without throwing.' );

$confirmation = $class::expected_confirmation( $context, 17, $confirmation_ref, $policy['factors']['policy_fingerprint'], 'confirmed' );
retention_quarantine_contract_assert( is_array( $confirmation ) && null !== $class::validate_confirmation_decision( $confirmation ), 'Exact confirmed decision validates.' );
retention_quarantine_contract_same( $class::confirmation_decision_keys(), array_keys( $confirmation ), 'Confirmation keys are exact and ordered.' );
retention_quarantine_contract_same( $class::confirmation_factor_keys(), array_keys( $confirmation['factors'] ), 'Confirmation factor keys are exact and ordered.' );
retention_quarantine_contract_assert( is_array( $class::expected_confirmation( $context, 17, $confirmation_ref, $policy['factors']['policy_fingerprint'], 'denied' ) ), 'Denied confirmation is structurally valid.' );
retention_quarantine_contract_assert( is_array( $class::expected_confirmation( $context, 17, $confirmation_ref, $policy['factors']['policy_fingerprint'], 'expired' ) ), 'Expired confirmation is structurally valid.' );
foreach ( array( 'confirmation_ref', 'actor', 'policy_fingerprint', 'review_actor', 'action_audit_fingerprint' ) as $field ) {
	$changed = $confirmation;
	if ( 'confirmation_ref' === $field ) {
		$changed[ $field ] = 'source_retention_confirmation_v1_123e4567-e89b-42d3-a456-426614174005';
	} elseif ( 'actor' === $field ) {
		$changed['principal']['user_id'] = 18;
	} elseif ( 'review_actor' === $field ) {
		$changed['factors'][ $field ] = 12;
	} else {
		$changed['factors'][ $field ] = str_repeat( 'd', 64 );
	}
	retention_quarantine_contract_assert( $class::confirmation_fingerprint( $changed ) !== $confirmation['factors']['confirmation_fingerprint'], "Confirmation fingerprint changes with {$field}." );
}

$authority_material = array(
	'schema_version'                  => 1,
	'binding_ref'                     => $opening_ref,
	'case_ref'                        => $case_ref,
	'evidence_fingerprint'            => str_repeat( 'b', 64 ),
	'review_intent_fingerprint'       => str_repeat( 'a', 64 ),
	'fact_kind'                       => 'object_not_found',
	'actor'                           => 17,
	'confirmation_ref'                => $confirmation_ref,
	'source_uuid'                     => '123e4567-e89b-42d3-a456-426614174006',
	'source_type'                     => 'local_mount',
	'source_configuration_generation' => 7,
	'source_object_id'                => '123e4567-e89b-42d3-a456-426614174001',
	'source_object_observation_revision' => 3,
	'locator_ref'                     => 'books/one.pdf',
	'locator_fingerprint'             => hash( 'sha256', 'books/one.pdf' ),
	'expected_size_bytes'             => 55,
	'expected_etag_fingerprint'       => str_repeat( 'e', 64 ),
	'admission_fingerprint'           => str_repeat( 'f', 64 ),
);
$authority = $class::materialize_authority( $authority_material );
retention_quarantine_contract_assert( is_array( $authority ) && null !== $class::validate_complete_authority( $authority ), 'Action-bound local-stat authority validates.' );
retention_quarantine_contract_same( $class::authority_keys(), array_keys( $authority ), 'Authority keys are exact and ordered.' );
$changed = $authority_material;
$changed['confirmation_ref'] = 'source_retention_confirmation_v1_123e4567-e89b-42d3-a456-426614174007';
retention_quarantine_contract_assert( $class::authority_fingerprint( $changed ) !== $authority['authority_fingerprint'], 'Authority fingerprint binds confirmation reference.' );
$changed = $authority_material;
$changed['review_intent_fingerprint'] = str_repeat( '0', 64 );
retention_quarantine_contract_assert( $class::authority_fingerprint( $changed ) !== $authority['authority_fingerprint'], 'Authority fingerprint binds review intent.' );
$malformed = $authority_material;
$malformed['binding_ref'] = 'not-an-array';
retention_quarantine_contract_assert( null === $class::materialize_authority( $malformed ), 'Scalar authority binding reference is rejected without throwing.' );
$reference = $class::source_object_ref_from_authority( $authority );
retention_quarantine_contract_assert( is_array( $reference ) && 'books/one.pdf' === $reference['locator_ref'], 'Private source reference derives only from complete authority.' );

$receipt_material = array(
	'schema_version'                  => 1,
	'binding_ref'                     => $opening_ref,
	'case_ref'                        => $case_ref,
	'evidence_fingerprint'            => str_repeat( 'b', 64 ),
	'review_intent_fingerprint'       => str_repeat( 'a', 64 ),
	'fact_kind'                       => 'object_not_found',
	'actor'                           => 17,
	'confirmation_ref'                => $confirmation_ref,
	'authority_fingerprint'           => $authority['authority_fingerprint'],
	'source_uuid'                     => $authority['source_uuid'],
	'source_type'                     => 'local_mount',
	'source_configuration_generation' => 7,
	'source_object_id'                => $authority['source_object_id'],
	'source_object_observation_revision' => 3,
	'admission_fingerprint'           => $authority['admission_fingerprint'],
	'stat_outcome'                    => 'not_found',
	'observed_size_bytes'             => null,
	'observed_etag_fingerprint'       => null,
);
$receipt = $class::materialize_receipt( $receipt_material );
retention_quarantine_contract_assert( is_array( $receipt ) && null !== $class::validate_complete_receipt( $receipt ), 'Action-bound path-free receipt validates.' );
retention_quarantine_contract_same( $class::receipt_keys(), array_keys( $receipt ), 'Receipt keys are exact and ordered.' );
retention_quarantine_contract_assert( false === strpos( serialize( $receipt ), 'locator_ref' ) && false === strpos( serialize( $receipt ), 'books/one.pdf' ), 'Receipt is path-free.' );
$malformed = $receipt_material;
$malformed['binding_ref'] = 'not-an-array';
retention_quarantine_contract_assert( null === $class::materialize_receipt( $malformed ), 'Scalar receipt binding reference is rejected without throwing.' );
$observed = $receipt_material;
$observed['stat_outcome'] = 'observed';
$observed['observed_size_bytes'] = 55;
$observed['observed_etag_fingerprint'] = str_repeat( 'e', 64 );
retention_quarantine_contract_assert( is_array( $class::materialize_receipt( $observed ) ), 'Observed receipt requires exact observation pair.' );
$observed['observed_etag_fingerprint'] = null;
retention_quarantine_contract_assert( null === $class::materialize_receipt( $observed ), 'Partial observed receipt is rejected.' );

retention_quarantine_contract_assert( $class::valid_authority_result( array( 'schema_version' => 1, 'state' => 'ok', 'mode' => 'database', 'authority' => null, 'reason_code' => 'accepted' ) ), 'Database authority mode validates.' );
retention_quarantine_contract_assert( $class::valid_authority_result( array( 'schema_version' => 1, 'state' => 'ok', 'mode' => 'local_stat', 'authority' => $authority, 'reason_code' => 'accepted' ) ), 'Local-stat authority mode validates.' );
retention_quarantine_contract_assert( $class::valid_authority_result( array( 'schema_version' => 1, 'state' => 'unavailable', 'mode' => null, 'authority' => null, 'reason_code' => 'not_ready' ) ), 'Unavailable authority result validates.' );

$descriptor = array(
	'case_ref'                       => $case_ref,
	'revision'                       => 2,
	'lifecycle_state'                => 'quarantined',
	'binding_ref'                    => $resulting_ref,
	'review_intent_fingerprint'      => str_repeat( 'a', 64 ),
	'policy_fingerprint'             => $policy['factors']['policy_fingerprint'],
	'confirmation_fingerprint'       => $confirmation['factors']['confirmation_fingerprint'],
);
$success = array( 'schema_version' => 1, 'state' => 'ok', 'quarantine' => $descriptor, 'reason_code' => 'accepted' );
retention_quarantine_contract_assert( $class::valid_result( $success ), 'Redacted quarantine result validates.' );
foreach ( array( 'actor', 'fact_kind', 'item_id', 'source_uuid', 'locator_ref', 'quarantined_at', 'database_id' ) as $forbidden ) {
	retention_quarantine_contract_assert( false === strpos( serialize( $success ), $forbidden ), "Result omits {$forbidden}." );
}
$malformed = $success;
$malformed['quarantine']['binding_ref'] = 'not-an-array';
retention_quarantine_contract_assert( ! $class::valid_result( $malformed ), 'Scalar result binding reference is rejected without throwing.' );
foreach ( array(
	array( 'failed', 'invalid_request' ),
	array( 'failed', 'not_found' ),
	array( 'failed', 'forbidden' ),
	array( 'conflict', 'conflict' ),
	array( 'unavailable', 'not_ready' ),
	array( 'unavailable', 'transient_failure' ),
) as $failure ) {
	retention_quarantine_contract_assert( $class::valid_result( array( 'schema_version' => 1, 'state' => $failure[0], 'quarantine' => null, 'reason_code' => $failure[1] ) ), "{$failure[0]}/{$failure[1]} result validates." );
}
retention_quarantine_contract_assert( ! $class::valid_result( array( 'schema_version' => 1, 'state' => 'failed', 'quarantine' => null, 'reason_code' => 'accepted' ) ), 'Invalid state/reason combination is rejected.' );

$schema = $class::schema();
retention_quarantine_contract_same( $class::command_keys(), $schema['command']['exact_keys'], 'Schema exposes exact command keys.' );
retention_quarantine_contract_same( $class::action_audit_material_keys(), $schema['action_audit']['material_keys'], 'Schema exposes exact action-audit material keys.' );
retention_quarantine_contract_same( $class::authority_result_keys(), $schema['authority_result']['exact_keys'], 'Schema exposes exact authority-result keys.' );
retention_quarantine_contract_assert( false === $schema['runtime']['provider_io'] && false === $schema['runtime']['policy_evaluation'] && false === $schema['runtime']['binding_mutation'], 'Pure contract owns no I/O, evaluation, or mutation.' );

echo "source-retention-quarantine-contract: ok\n";
