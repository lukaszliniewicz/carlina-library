<?php
/**
 * Focused coverage for the pure direct-source delivery-proof contract.
 */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

function direct_source_delivery_proof_assert( mixed $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function direct_source_delivery_proof_same( mixed $expected, mixed $actual, string $message ): void {
	direct_source_delivery_proof_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

function direct_source_delivery_proof_source(): string {
	$path   = dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-direct-source-delivery-proof-contract.php';
	$source = file_get_contents( $path );
	direct_source_delivery_proof_assert( false !== $source, 'Delivery-proof contract source must be readable.' );
	return $source;
}

define( 'DIRECT_SOURCE_DELIVERY_PROOF_TEST_SOURCE', direct_source_delivery_proof_source() );
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-direct-source-delivery-proof-contract.php';

$class      = 'Free_Library_Direct_Source_Delivery_Proof_Contract';
$reflection = new ReflectionClass( $class );
direct_source_delivery_proof_assert( $reflection->isFinal(), 'Delivery-proof contract is final.' );
direct_source_delivery_proof_same( null, $reflection->getConstructor(), 'Delivery-proof contract has no constructor.' );

$proof_keys = array(
	'proof_contract_version',
	'binding_id',
	'binding_revision',
	'binding_fingerprint',
	'source_object_id',
	'source_configuration_generation',
	'source_object_observation_revision',
	'expected_size_bytes',
	'expected_etag_fingerprint',
	'admission_fingerprint',
	'created_by',
);
direct_source_delivery_proof_same( $proof_keys, $class::proof_keys(), 'Proof material keys retain the exact order.' );
direct_source_delivery_proof_same( array_merge( $proof_keys, array( 'proof_fingerprint' ) ), $class::complete_proof_keys(), 'Complete proof appends only the derived fingerprint.' );

$schema = $class::schema();
direct_source_delivery_proof_same(
	array( 'schema_version', 'proof_contract_version', 'contract_domain', 'proof', 'fingerprint', 'store_metadata', 'runtime' ),
	array_keys( $schema ),
	'Proof schema key order is stable.'
);
direct_source_delivery_proof_same( 1, $schema['schema_version'], 'Schema version is one.' );
direct_source_delivery_proof_same( 1, $schema['proof_contract_version'], 'Proof contract version is one.' );
direct_source_delivery_proof_same( $class::CONTRACT_DOMAIN, $schema['contract_domain'], 'Proof domain is fixed.' );
direct_source_delivery_proof_same( $proof_keys, $schema['proof']['exact_keys'], 'Schema declares exact proof keys.' );
direct_source_delivery_proof_same( array_merge( $proof_keys, array( 'proof_fingerprint' ) ), $schema['proof']['complete_keys'], 'Schema declares exact complete keys.' );
direct_source_delivery_proof_same( 'forbidden', $schema['proof']['unknown_fields'], 'Unknown proof fields are forbidden.' );
direct_source_delivery_proof_same( 'forbidden', $schema['proof']['caller_fingerprint'], 'Caller fingerprint is forbidden.' );
direct_source_delivery_proof_same( 'store_metadata_only', $schema['proof']['created_at'], 'Creation time belongs only to store metadata.' );
direct_source_delivery_proof_same( array( 'created_at' ), $schema['store_metadata']['exact_keys'], 'Store metadata declares only creation time.' );
direct_source_delivery_proof_same( 'store_owned', $schema['store_metadata']['created_at'], 'Creation time is store-owned.' );
direct_source_delivery_proof_same( $class::CONTRACT_DOMAIN, $schema['fingerprint']['domain'], 'Fingerprint uses the direct-source proof domain.' );
direct_source_delivery_proof_same( 'sha256_canonical_json', $schema['fingerprint']['algorithm'], 'Fingerprint uses canonical SHA-256.' );
direct_source_delivery_proof_same( 'forbidden', $schema['fingerprint']['caller_output'], 'Fingerprint output is server-derived.' );
direct_source_delivery_proof_assert( false === $schema['runtime']['io'], 'Proof contract performs no I/O.' );
direct_source_delivery_proof_assert( false === $schema['runtime']['persistence'], 'Proof contract performs no persistence.' );
direct_source_delivery_proof_assert( false === $schema['runtime']['policy_authority'], 'Proof contract has no policy authority.' );
direct_source_delivery_proof_assert( false === $schema['runtime']['delivery_authority'], 'Proof contract has no delivery authority.' );
direct_source_delivery_proof_same( 'not_constructed', $schema['runtime']['normal_runtime_use'], 'Proof contract is not constructed in normal runtime.' );

$material = array(
	'proof_contract_version'            => 1,
	'binding_id'                        => '123e4567-e89b-42d3-a456-426614174000',
	'binding_revision'                  => 2,
	'binding_fingerprint'               => str_repeat( 'a', 64 ),
	'source_object_id'                  => '323e4567-e89b-42d3-a456-426614174000',
	'source_configuration_generation'   => 7,
	'source_object_observation_revision' => 3,
	'expected_size_bytes'               => 0,
	'expected_etag_fingerprint'         => str_repeat( 'b', 64 ),
	'admission_fingerprint'             => str_repeat( 'c', 64 ),
	'created_by'                        => 31,
);
$validated = $class::validate_proof( $material );
direct_source_delivery_proof_assert( is_array( $validated ), 'Exact proof material is accepted.' );
direct_source_delivery_proof_same( $material, $validated, 'Validation preserves exact native material values.' );

$complete = $class::materialize_proof( $material );
direct_source_delivery_proof_assert( is_array( $complete ), 'Valid material can be materialized.' );
direct_source_delivery_proof_same( $class::complete_proof_keys(), array_keys( $complete ), 'Materialization returns exact complete key order.' );
direct_source_delivery_proof_assert( $class::valid_fingerprint( $complete['proof_fingerprint'] ), 'Materialization derives a lowercase SHA-256 fingerprint.' );

$fingerprint_document = array( 'domain' => $class::CONTRACT_DOMAIN );
foreach ( $class::proof_keys() as $key ) {
	$fingerprint_document[ $key ] = $material[ $key ];
}
$encoded = Free_Library_Source_Canonical_JSON::encode( $fingerprint_document );
direct_source_delivery_proof_same( 'accepted', $encoded['state'], 'Independent fingerprint document is canonical JSON.' );
direct_source_delivery_proof_same( $encoded['fingerprint'], $complete['proof_fingerprint'], 'Fingerprint uses the domain-separated canonical document.' );
direct_source_delivery_proof_same( $complete, $class::materialize_proof( $material ), 'Materialization is deterministic.' );
direct_source_delivery_proof_same( $class::proof_fingerprint( $material ), $complete['proof_fingerprint'], 'Proof fingerprint derives from exact material only.' );

$input_copy = $material;
$class::materialize_proof( $input_copy );
direct_source_delivery_proof_same( $material, $input_copy, 'Materialization does not mutate caller material.' );

$wrong_domain = $fingerprint_document;
$wrong_domain['domain'] = 'free-library/other-proof/v1';
$wrong_domain_encoded = Free_Library_Source_Canonical_JSON::encode( $wrong_domain );
direct_source_delivery_proof_assert( $wrong_domain_encoded['fingerprint'] !== $complete['proof_fingerprint'], 'Domain separation changes the fingerprint.' );

$field_changes = array(
	'proof_contract_version'             => 2,
	'binding_id'                         => '223e4567-e89b-42d3-a456-426614174000',
	'binding_revision'                   => 3,
	'binding_fingerprint'                => str_repeat( 'd', 64 ),
	'source_object_id'                   => '423e4567-e89b-42d3-a456-426614174000',
	'source_configuration_generation'    => 8,
	'source_object_observation_revision' => 4,
	'expected_size_bytes'                => 1,
	'expected_etag_fingerprint'          => str_repeat( 'd', 64 ),
	'admission_fingerprint'              => str_repeat( 'd', 64 ),
	'created_by'                         => 32,
);
foreach ( $field_changes as $field => $value ) {
	$changed           = $material;
	$changed[ $field ] = $value;
	$changed_hash      = $class::proof_fingerprint( $changed );
	if ( 'proof_contract_version' === $field ) {
		direct_source_delivery_proof_same( null, $changed_hash, 'Unsupported proof contract versions are rejected.' );
	} else {
		direct_source_delivery_proof_assert( is_string( $changed_hash ) && $changed_hash !== $complete['proof_fingerprint'], "Proof field {$field} changes fingerprint identity." );
	}
}

$maximum = $material;
foreach ( array( 'binding_revision', 'source_configuration_generation', 'source_object_observation_revision', 'created_by' ) as $field ) {
	$maximum[ $field ] = $class::MAX_IDENTIFIER;
}
$maximum['expected_size_bytes'] = $class::MAX_IDENTIFIER;
direct_source_delivery_proof_same( $maximum, $class::validate_proof( $maximum ), 'Maximum JSON-safe native values are accepted.' );

foreach ( array( 'binding_revision', 'source_configuration_generation', 'source_object_observation_revision', 'created_by' ) as $field ) {
	foreach ( array( 0, -1, '1', 1.0, true, $class::MAX_IDENTIFIER + 1 ) as $invalid ) {
		$changed           = $material;
		$changed[ $field ] = $invalid;
		direct_source_delivery_proof_same( null, $class::validate_proof( $changed ), "{$field} requires a bounded native positive integer." );
	}
}
foreach ( array( -1, '0', '1', 1.0, true, $class::MAX_IDENTIFIER + 1 ) as $invalid ) {
	$changed                       = $material;
	$changed['expected_size_bytes'] = $invalid;
	direct_source_delivery_proof_same( null, $class::validate_proof( $changed ), 'Expected size requires a bounded native nonnegative integer.' );
}

$uuid_invalid = array(
	strtoupper( $material['binding_id'] ),
	'not-a-uuid',
	'123e4567-e89b-62d3-a456-426614174000',
	'123e4567-e89b-42d3-c456-426614174000',
	123,
);
foreach ( $uuid_invalid as $invalid ) {
	foreach ( array( 'binding_id', 'source_object_id' ) as $field ) {
		$changed           = $material;
		$changed[ $field ] = $invalid;
		direct_source_delivery_proof_same( null, $class::validate_proof( $changed ), 'Malformed or non-lowercase RFC4122 proof UUID is rejected.' );
	}
}
foreach ( array( str_repeat( 'A', 64 ), str_repeat( 'a', 63 ), str_repeat( 'a', 65 ), 'not-a-fingerprint', 123 ) as $invalid ) {
	foreach ( array( 'binding_fingerprint', 'expected_etag_fingerprint', 'admission_fingerprint' ) as $field ) {
		$changed           = $material;
		$changed[ $field ] = $invalid;
		direct_source_delivery_proof_same( null, $class::validate_proof( $changed ), "Malformed {$field} is rejected." );
	}
}

$extra = $material;
$extra['path'] = '/srv/library';
direct_source_delivery_proof_same( null, $class::validate_proof( $extra ), 'Unknown path field is rejected.' );
$missing = $material;
unset( $missing['created_by'] );
direct_source_delivery_proof_same( null, $class::validate_proof( $missing ), 'Missing proof field is rejected.' );
$reordered = array();
foreach ( array_reverse( array_keys( $material ) ) as $key ) {
	$reordered[ $key ] = $material[ $key ];
}
direct_source_delivery_proof_same( null, $class::validate_proof( $reordered ), 'Reordered proof fields are rejected.' );
$caller_fingerprint = $material;
$caller_fingerprint['proof_fingerprint'] = str_repeat( 'e', 64 );
direct_source_delivery_proof_same( null, $class::validate_proof( $caller_fingerprint ), 'Caller-supplied proof fingerprint is rejected as material.' );
direct_source_delivery_proof_same( null, $class::materialize_proof( $caller_fingerprint ), 'Caller-supplied proof fingerprint cannot be materialized.' );

$complete_from_driver = $complete;
foreach ( array( 'proof_contract_version', 'binding_revision', 'source_configuration_generation', 'source_object_observation_revision', 'created_by' ) as $field ) {
	$complete_from_driver[ $field ] = (string) $complete_from_driver[ $field ];
}
$complete_from_driver['expected_size_bytes'] = '0';
$normalized = $class::validate_complete_proof( $complete_from_driver );
direct_source_delivery_proof_assert( is_array( $normalized ), 'Complete validation accepts canonical database decimal strings.' );
direct_source_delivery_proof_same( $complete, $normalized, 'Complete validation normalizes database integers to native ints.' );
direct_source_delivery_proof_same( null, $class::validate_complete_proof( $material ), 'Incomplete proof cannot pass complete readback validation.' );

foreach ( array( 'proof_contract_version', 'binding_revision', 'source_configuration_generation', 'source_object_observation_revision', 'created_by' ) as $field ) {
	foreach ( array( '01', '+1', ' 1', '1 ', '0', '-1', '9007199254740992', 1.0, true ) as $invalid ) {
		$changed           = $complete;
		$changed[ $field ] = $invalid;
		direct_source_delivery_proof_same( null, $class::validate_complete_proof( $changed ), "Noncanonical database {$field} is rejected." );
	}
}
foreach ( array( '-1', '00', '01', '+0', '9007199254740992', 1.0, true ) as $invalid ) {
	$changed                       = $complete;
	$changed['expected_size_bytes'] = $invalid;
	direct_source_delivery_proof_same( null, $class::validate_complete_proof( $changed ), 'Noncanonical database expected size is rejected.' );
}
$complete_with_time = $complete;
$complete_with_time['created_at'] = '2026-08-28 12:00:00';
direct_source_delivery_proof_same( null, $class::validate_complete_proof( $complete_with_time ), 'Store timestamp cannot enter the pure proof contract.' );
$invalid_complete = $complete;
$invalid_complete['proof_fingerprint'] = str_repeat( 'e', 64 );
direct_source_delivery_proof_same( null, $class::validate_complete_proof( $invalid_complete ), 'Mismatched proof fingerprint is rejected.' );

$serialized = serialize( $material ) . serialize( $complete );
foreach ( array( 'path', 'alias', 'locator', 'configuration_payload', 'credential', 'content_digest', 'policy', 'job', 'transport', 'deletion' ) as $forbidden ) {
	direct_source_delivery_proof_assert( false === stripos( $serialized, $forbidden ), "Proof material does not carry {$forbidden} vocabulary." );
}
$source = DIRECT_SOURCE_DELIVERY_PROOF_TEST_SOURCE;
foreach ( array( 'add_action(', 'add_filter(', 'register_rest_route(', 'wp_remote_', 'wp_schedule_', 'file_get_contents(', 'file_put_contents(', 'fopen(', 'scandir(', 'curl_exec(', 'proc_open(', 'shell_exec(', 'random_bytes(', 'mysqli', 'new PDO', 'new ', '$wpdb', 'INSERT INTO', 'UPDATE ', 'DELETE FROM', 'wp_insert_post', 'wp_update_post', 'wp_delete_post' ) as $forbidden ) {
	direct_source_delivery_proof_assert( false === stripos( $source, $forbidden ), "Proof contract must not contain {$forbidden}" );
}

echo "direct-source-delivery-proof-contract: ok\n";
