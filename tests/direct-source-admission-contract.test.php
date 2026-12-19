<?php
/**
 * Focused coverage for the pure externally retained direct-source admission
 * contract.
 */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-direct-source-admission-contract.php';

function direct_source_admission_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function direct_source_admission_same( $expected, $actual, string $message ): void {
	direct_source_admission_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

$class = 'Free_Library_Direct_Source_Admission_Contract';
direct_source_admission_assert( ( new ReflectionClass( $class ) )->isFinal(), 'Admission contract is final.' );
direct_source_admission_same(
	array(
		'schema_version',
		'source_uuid',
		'source_type',
		'source_configuration_generation',
		'ownership_model',
		'retention_responsibility',
		'read_only',
		'direct_delivery',
		'library_delete_authority',
	),
	$class::admission_keys(),
	'Admission material keys retain the exact order.'
);
direct_source_admission_same(
	array(
		'schema_version',
		'source_uuid',
		'source_type',
		'source_configuration_generation',
		'ownership_model',
		'retention_responsibility',
		'read_only',
		'direct_delivery',
		'library_delete_authority',
		'admission_fingerprint',
	),
	$class::complete_admission_keys(),
	'Complete admission keys append only the derived fingerprint.'
);

$material = array(
	'schema_version' => 1,
	'source_uuid' => '123e4567-e89b-42d3-a456-426614174000',
	'source_type' => 'local_mount',
	'source_configuration_generation' => 7,
	'ownership_model' => 'externally_owned',
	'retention_responsibility' => 'operator_retained',
	'read_only' => true,
	'direct_delivery' => true,
	'library_delete_authority' => false,
);

$validated = $class::validate_admission( $material );
direct_source_admission_assert( is_array( $validated ), 'Exact admission material is accepted.' );
direct_source_admission_same( $material, $validated, 'Validation returns the exact material values.' );

$complete = $class::materialize_admission( $material );
direct_source_admission_assert( is_array( $complete ), 'Valid material can be materialized.' );
direct_source_admission_same( $class::complete_admission_keys(), array_keys( $complete ), 'Materialization returns the exact complete key order.' );
direct_source_admission_assert( is_string( $complete['admission_fingerprint'] ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $complete['admission_fingerprint'] ), 'Materialization derives a lowercase SHA-256 fingerprint.' );

$fingerprint_document = array( 'domain' => $class::CONTRACT_DOMAIN );
foreach ( $class::admission_keys() as $key ) {
	$fingerprint_document[ $key ] = $material[ $key ];
}
$encoded = Free_Library_Source_Canonical_JSON::encode( $fingerprint_document );
direct_source_admission_same( 'accepted', $encoded['state'], 'The independent fingerprint document is canonical JSON.' );
direct_source_admission_same( $encoded['fingerprint'], $complete['admission_fingerprint'], 'Fingerprint uses the domain-separated canonical document.' );
direct_source_admission_same( $complete, $class::materialize_admission( $material ), 'Materialization is deterministic.' );

$input_copy = $material;
$class::materialize_admission( $input_copy );
direct_source_admission_same( $material, $input_copy, 'Materialization does not mutate caller material.' );

$complete_from_driver = $complete;
$complete_from_driver['source_configuration_generation'] = '7';
$normalized = $class::validate_complete_admission( $complete_from_driver );
direct_source_admission_assert( is_array( $normalized ) && 7 === $normalized['source_configuration_generation'], 'Complete validation normalizes a safe database integer string.' );
direct_source_admission_same( $complete, $normalized, 'Normalized complete admission retains canonical values.' );

$invalid_values = array(
	'schema' => array( 'schema_version', 2 ),
	'uuid_upper' => array( 'source_uuid', strtoupper( $material['source_uuid'] ) ),
	'uuid_bad' => array( 'source_uuid', 'not-a-uuid' ),
	'source_type' => array( 'source_type', 'webdav' ),
	'generation_zero' => array( 'source_configuration_generation', 0 ),
	'generation_string' => array( 'source_configuration_generation', '7' ),
	'generation_too_large' => array( 'source_configuration_generation', 9007199254740992 ),
	'ownership' => array( 'ownership_model', 'library_owned' ),
	'retention' => array( 'retention_responsibility', 'library_retained' ),
	'read_only' => array( 'read_only', false ),
	'direct_delivery' => array( 'direct_delivery', false ),
	'delete_authority' => array( 'library_delete_authority', true ),
);
foreach ( $invalid_values as $label => $change ) {
	$invalid = $material;
	$invalid[ $change[0] ] = $change[1];
	direct_source_admission_same( null, $class::validate_admission( $invalid ), "Invalid {$label} admission is rejected." );
}

$extra = $material;
$extra['path'] = '/srv/library';
direct_source_admission_same( null, $class::validate_admission( $extra ), 'Unknown admission fields are rejected.' );
$missing = $material;
unset( $missing['library_delete_authority'] );
direct_source_admission_same( null, $class::validate_admission( $missing ), 'Missing admission fields are rejected.' );
$reordered = array();
foreach ( array_reverse( array_keys( $material ) ) as $key ) {
	$reordered[ $key ] = $material[ $key ];
}
direct_source_admission_same( null, $class::validate_admission( $reordered ), 'Reordered admission fields are rejected.' );

$invalid_complete = $complete;
$invalid_complete['admission_fingerprint'] = str_repeat( 'a', 63 );
direct_source_admission_same( null, $class::validate_complete_admission( $invalid_complete ), 'Malformed fingerprints are rejected.' );
$invalid_complete = $complete;
$invalid_complete['admission_fingerprint'] = str_repeat( 'a', 64 );
direct_source_admission_same( null, $class::validate_complete_admission( $invalid_complete ), 'Fingerprint mutations are rejected.' );
$invalid_complete = $complete;
$invalid_complete['source_uuid'] = '123e4567-e89b-42d3-a456-426614174001';
direct_source_admission_same( null, $class::validate_complete_admission( $invalid_complete ), 'Material mutations with an old fingerprint are rejected.' );
$invalid_complete = $complete;
$invalid_complete['source_configuration_generation'] = '07';
direct_source_admission_same( null, $class::validate_complete_admission( $invalid_complete ), 'Non-canonical database integer strings are rejected.' );
$invalid_complete = $complete;
$invalid_complete['source_configuration_generation'] = '9007199254740992';
direct_source_admission_same( null, $class::validate_complete_admission( $invalid_complete ), 'Over-bound database integer strings are rejected.' );

$schema = $class::schema();
direct_source_admission_same( 1, $schema['schema_version'], 'Schema exposes version one.' );
direct_source_admission_same( $class::CONTRACT_DOMAIN, $schema['contract_domain'], 'Schema exposes the direct-source domain.' );
direct_source_admission_same( false, $schema['runtime']['io'], 'Schema records no I/O.' );
direct_source_admission_same( false, $schema['runtime']['persistence'], 'Schema records no persistence.' );

echo "direct-source-admission-contract: ok\n";
