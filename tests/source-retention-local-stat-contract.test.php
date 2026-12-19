<?php
declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-retention-local-stat-contract.php';

function retention_local_stat_contract_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function retention_local_stat_contract_same( $expected, $actual, string $message ): void {
	retention_local_stat_contract_assert( $expected === $actual, $message );
}

$class = 'Free_Library_Source_Retention_Local_Stat_Contract';
$binding = Free_Library_Catalogue_Asset_Binding_Contract::materialize_binding(
	array(
		'schema_version'                  => 1,
		'binding_id'                      => '123e4567-e89b-42d3-a456-426614174000',
		'binding_revision'                => 2,
		'item_id'                         => 4,
		'item_version_id'                 => 5,
		'asset_kind'                      => 'source_object',
		'source_object_id'                => '123e4567-e89b-42d3-a456-426614174001',
		'managed_blob_id'                 => null,
		'source_configuration_generation' => 7,
		'state'                           => 'active',
	)
);
retention_local_stat_contract_assert( is_array( $binding ), 'Binding fixture materializes.' );
$request = array(
	'schema_version' => 1,
	'binding_ref'    => array(
		'schema_version'      => 1,
		'binding_id'          => $binding['binding_id'],
		'binding_revision'    => $binding['binding_revision'],
		'binding_fingerprint' => $binding['binding_fingerprint'],
	),
);
$authority_material = array(
	'schema_version'                  => 1,
	'binding_ref'                     => $request['binding_ref'],
	'source_uuid'                     => '123e4567-e89b-42d3-a456-426614174002',
	'source_type'                     => 'local_mount',
	'source_configuration_generation' => 7,
	'source_object_id'                => '123e4567-e89b-42d3-a456-426614174001',
	'source_object_observation_revision' => 3,
	'locator_ref'                     => 'books/one.pdf',
	'locator_fingerprint'             => hash( 'sha256', 'books/one.pdf' ),
	'expected_size_bytes'             => 55,
	'expected_etag_fingerprint'       => str_repeat( 'a', 64 ),
	'admission_fingerprint'           => str_repeat( 'b', 64 ),
);
$authority = $class::materialize_authority( $authority_material );
retention_local_stat_contract_assert( is_array( $authority ), 'Authority materializes.' );
retention_local_stat_contract_same( $class::authority_keys(), array_keys( $authority ), 'Authority keys are exact and ordered.' );
retention_local_stat_contract_same( $class::authority_keys(), $class::schema()['authority']['exact_keys'], 'Schema declares exact authority keys.' );
retention_local_stat_contract_assert( null !== $class::validate_complete_authority( $authority ), 'Complete authority validates.' );
retention_local_stat_contract_same( $authority['authority_fingerprint'], $class::authority_fingerprint( $authority_material ), 'Authority fingerprint is canonical.' );

foreach ( array( 'source_uuid', 'source_configuration_generation', 'source_object_id', 'source_object_observation_revision', 'locator_ref', 'expected_size_bytes', 'expected_etag_fingerprint', 'admission_fingerprint' ) as $key ) {
	$changed = $authority_material;
	$changed[ $key ] = $key === 'source_uuid' ? '123e4567-e89b-42d3-a456-426614174003' : $changed[ $key ];
	if ( 'source_configuration_generation' === $key ) { $changed[ $key ] = 8; }
	if ( 'source_object_id' === $key ) { $changed[ $key ] = '123e4567-e89b-42d3-a456-426614174004'; }
	if ( 'source_object_observation_revision' === $key ) { $changed[ $key ] = 4; }
	if ( 'locator_ref' === $key ) { $changed[ $key ] = 'books/two.pdf'; $changed['locator_fingerprint'] = hash( 'sha256', 'books/two.pdf' ); }
	if ( 'expected_size_bytes' === $key ) { $changed[ $key ] = 56; }
	if ( 'expected_etag_fingerprint' === $key ) { $changed[ $key ] = str_repeat( 'c', 64 ); }
	if ( 'admission_fingerprint' === $key ) { $changed[ $key ] = str_repeat( 'd', 64 ); }
	retention_local_stat_contract_assert( $class::authority_fingerprint( $changed ) !== $authority['authority_fingerprint'], "Authority fingerprint changes for {$key}." );
}
$tampered = $authority;
$tampered['authority_fingerprint'] = str_repeat( 'f', 64 );
retention_local_stat_contract_assert( null === $class::validate_complete_authority( $tampered ), 'Tampered authority fingerprint is rejected.' );
$reordered = $authority;
$reordered = array( 'authority_fingerprint' => $reordered['authority_fingerprint'] ) + $authority;
retention_local_stat_contract_assert( null === $class::validate_complete_authority( $reordered ), 'Reordered authority is rejected.' );
$unknown = $authority_material;
$unknown['extra'] = true;
retention_local_stat_contract_assert( null === $class::materialize_authority( $unknown ), 'Unknown authority fields are rejected.' );

$authority_result = array( 'schema_version' => 1, 'state' => 'ok', 'authority' => $authority, 'fact' => null, 'reason_code' => 'accepted' );
retention_local_stat_contract_assert( $class::valid_result( $authority_result ), 'Authority result validates.' );
$db_case = array( 'case_ref' => 'source_retention_case_v1_123e4567-e89b-42d3-a456-426614174005', 'revision' => 1, 'lifecycle_state' => 'open', 'fact_kind' => 'source_disabled', 'evidence_fingerprint' => str_repeat( 'e', 64 ) );
$db_result = array( 'schema_version' => 1, 'state' => 'ok', 'case' => $db_case, 'reason_code' => 'accepted' );
retention_local_stat_contract_assert( $class::valid_result( array( 'schema_version' => 1, 'state' => 'ok', 'authority' => null, 'fact' => $db_result, 'reason_code' => 'accepted' ) ), 'Database fact arm validates.' );
retention_local_stat_contract_assert( ! $class::valid_result( array( 'schema_version' => 1, 'state' => 'ok', 'authority' => null, 'fact' => array( 'schema_version' => 1, 'state' => 'ok', 'case' => array_merge( $db_case, array( 'fact_kind' => 'object_not_found' ) ), 'reason_code' => 'accepted' ), 'reason_code' => 'accepted' ) ), 'Provider fact cannot use authority result fact arm.' );

$base_receipt = array(
	'schema_version'                  => 1,
	'binding_ref'                     => $request['binding_ref'],
	'authority_fingerprint'           => $authority['authority_fingerprint'],
	'source_uuid'                     => $authority['source_uuid'],
	'source_type'                     => 'local_mount',
	'source_configuration_generation' => 7,
	'source_object_id'                => $authority['source_object_id'],
	'source_object_observation_revision' => 3,
	'admission_fingerprint'           => $authority['admission_fingerprint'],
	'stat_outcome'                    => 'observed',
	'observed_size_bytes'              => 55,
	'observed_etag_fingerprint'       => str_repeat( 'a', 64 ),
);
$receipt = $class::materialize_receipt( $base_receipt );
retention_local_stat_contract_assert( is_array( $receipt ) && null !== $class::validate_complete_receipt( $receipt ), 'Observed receipt materializes and validates.' );
retention_local_stat_contract_same( $class::receipt_keys(), array_keys( $receipt ), 'Receipt keys are exact and ordered.' );
$not_found = $base_receipt;
$not_found['stat_outcome'] = 'not_found';
$not_found['observed_size_bytes'] = null;
$not_found['observed_etag_fingerprint'] = null;
retention_local_stat_contract_assert( is_array( $class::materialize_receipt( $not_found ) ), 'Not-found receipt has null observation pair.' );
$bad_nullability = $not_found;
$bad_nullability['observed_size_bytes'] = 1;
retention_local_stat_contract_assert( null === $class::materialize_receipt( $bad_nullability ), 'Non-observed receipt rejects observation values.' );
$observed_missing = $base_receipt;
$observed_missing['observed_etag_fingerprint'] = null;
retention_local_stat_contract_assert( null === $class::materialize_receipt( $observed_missing ), 'Observed receipt requires ETag.' );
retention_local_stat_contract_assert( false === strpos( serialize( $receipt ), 'locator_ref' ) && false === strpos( serialize( $receipt ), 'books/one.pdf' ), 'Receipt is path-free.' );

$reference = $class::source_object_ref_from_authority( $authority );
retention_local_stat_contract_assert( is_array( $reference ), 'Source-object reference derives from authority.' );
retention_local_stat_contract_same( array( 'schema_version', 'source_id', 'source_configuration_generation', 'identity_kind', 'identity_fingerprint', 'locator_ref', 'locator_fingerprint', 'observation_revision' ), array_keys( $reference ), 'Source-object reference keys are exact.' );
retention_local_stat_contract_same( hash( 'sha256', Free_Library_Source_Canonical_JSON::encode( array( 'identity_kind' => 'source_locator', 'locator_ref' => 'books/one.pdf', 'schema_version' => 1, 'source_id' => $authority['source_uuid'] ) )['payload'] ), $reference['identity_fingerprint'], 'Source-object identity fingerprint is canonical.' );
echo "source-retention-local-stat-contract: ok\n";
