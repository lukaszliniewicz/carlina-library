<?php
/** Focused pure-contract coverage for canonical catalogue-asset bindings. */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

function catalogue_asset_binding_contract_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function catalogue_asset_binding_contract_same( $expected, $actual, string $message ): void {
	catalogue_asset_binding_contract_assert( $expected === $actual, $message );
}

$path   = dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-catalogue-asset-binding-contract.php';
$contract_source = file_get_contents( $path );
catalogue_asset_binding_contract_assert( is_string( $contract_source ), 'Binding contract source must be readable.' );
require_once $path;

$class      = 'Free_Library_Catalogue_Asset_Binding_Contract';
$reflection = new ReflectionClass( $class );
catalogue_asset_binding_contract_assert( $reflection->isFinal(), 'Binding contract must be final.' );
catalogue_asset_binding_contract_same( null, $reflection->getConstructor(), 'Binding contract must have no constructor.' );

$schema = $class::schema();
catalogue_asset_binding_contract_same(
	array( 'schema_version', 'source_schema_version', 'fingerprint', 'binding', 'runtime' ),
	array_keys( $schema ),
	'Binding schema keys must remain exact and ordered.'
);
catalogue_asset_binding_contract_same( 1, $schema['schema_version'], 'Binding schema version must be one.' );
catalogue_asset_binding_contract_same( 9, $schema['source_schema_version'], 'Binding contract must require schema-v9 readiness.' );
catalogue_asset_binding_contract_same( $class::CONTRACT_DOMAIN, $schema['fingerprint']['contract_domain'], 'Binding contract domain must be explicit.' );
catalogue_asset_binding_contract_same( 'legacy_v1_sha256_canonical_json', $schema['fingerprint']['algorithm'], 'Binding fingerprint algorithm must identify the preserved legacy-v1 bytes.' );
catalogue_asset_binding_contract_same( 'schema_version_plus_exact_binding_key_vocabulary', $schema['fingerprint']['v1_namespace'], 'The v1 namespace must preserve the existing fingerprint bytes.' );
catalogue_asset_binding_contract_same( false, $schema['fingerprint']['serialized_domain'], 'The contract must not pretend that the compatibility-preserved v1 hash serializes a domain prefix.' );
catalogue_asset_binding_contract_assert( false === $schema['runtime']['host_io'] && false === $schema['runtime']['binding_writer'], 'Binding contract must remain pure and writer-free.' );

$binding = array(
	'schema_version'                  => 1,
	'binding_id'                      => '11111111-1111-4111-8111-111111111111',
	'binding_revision'                => 1,
	'item_id'                         => 41,
	'item_version_id'                 => 410,
	'asset_kind'                      => 'managed_blob',
	'source_object_id'                => null,
	'managed_blob_id'                 => '22222222-2222-4222-8222-222222222222',
	'source_configuration_generation' => null,
	'state'                           => 'active',
);
$validated = $class::validate_binding( $binding );
catalogue_asset_binding_contract_same( $binding, $validated, 'Exact managed-blob material must validate unchanged.' );
$fingerprint = $class::binding_fingerprint( $binding );
catalogue_asset_binding_contract_assert( is_string( $fingerprint ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $fingerprint ), 'Binding fingerprint must be lowercase SHA-256.' );
$canonical = Free_Library_Source_Canonical_JSON::encode( $binding );
catalogue_asset_binding_contract_same( $canonical['fingerprint'], $fingerprint, 'v1 fingerprint bytes must remain the existing canonical map hash.' );
$materialized = $class::materialize_binding( $binding );
catalogue_asset_binding_contract_same( $fingerprint, $materialized['binding_fingerprint'], 'Materialization must derive the fingerprint server-side.' );
catalogue_asset_binding_contract_same( $materialized, $class::validate_persisted_binding( $materialized ), 'Exact materialized binding must pass readback validation.' );

$database_row = $materialized;
foreach ( array( 'binding_revision', 'item_id', 'item_version_id' ) as $field ) {
	$database_row[ $field ] = (string) $database_row[ $field ];
}
catalogue_asset_binding_contract_same( $materialized, $class::validate_persisted_binding( $database_row ), 'WPDB decimal-string integer readback must normalize to canonical integers.' );

$source = $binding;
$source['asset_kind']                      = 'source_object';
$source['source_object_id']                = '33333333-3333-4333-8333-333333333333';
$source['managed_blob_id']                 = null;
$source['source_configuration_generation'] = 7;
catalogue_asset_binding_contract_assert( null !== $class::materialize_binding( $source ), 'Exact source-object material must remain supported.' );

$invalid = $binding;
$invalid['source_object_id'] = '33333333-3333-4333-8333-333333333333';
catalogue_asset_binding_contract_same( null, $class::validate_binding( $invalid ), 'Managed blobs must reject source-object fields.' );
$invalid = $binding;
$invalid['source_configuration_generation'] = 2;
catalogue_asset_binding_contract_same( null, $class::validate_binding( $invalid ), 'Managed blobs must reject source generations.' );
$invalid = $binding;
$invalid['managed_blob_id'] = null;
catalogue_asset_binding_contract_same( null, $class::validate_binding( $invalid ), 'Managed blobs require a managed-blob UUID.' );
$invalid = $binding;
$invalid['binding_id'] = 'ABCDEFAB-CDEF-4ABC-8DEF-ABCDEFABCDEF';
catalogue_asset_binding_contract_same( null, $class::validate_binding( $invalid ), 'Binding UUIDs must be lowercase RFC-4122 values.' );
$invalid = $binding;
$invalid['binding_revision'] = '1';
catalogue_asset_binding_contract_same( null, $class::validate_binding( $invalid ), 'Future writer material must use exact integers.' );
$invalid = $binding;
$invalid['binding_revision'] = 0;
catalogue_asset_binding_contract_same( null, $class::validate_binding( $invalid ), 'Binding revisions must be positive.' );
$invalid = $binding;
$invalid['state'] = 'disabled';
catalogue_asset_binding_contract_same( null, $class::validate_binding( $invalid ), 'Unknown binding lifecycle states must be rejected.' );
$invalid = $binding;
$invalid['extra'] = 'unbounded';
catalogue_asset_binding_contract_same( null, $class::validate_binding( $invalid ), 'Extra binding material must be rejected.' );
$invalid = $materialized;
$invalid['binding_fingerprint'] = str_repeat( 'A', 64 );
catalogue_asset_binding_contract_same( null, $class::validate_persisted_binding( $invalid ), 'Malformed fingerprints must be rejected on readback.' );
$invalid = $materialized;
$invalid['binding_fingerprint'] = str_repeat( 'b', 64 );
catalogue_asset_binding_contract_same( null, $class::validate_persisted_binding( $invalid ), 'Fingerprint drift must be rejected on readback.' );
$invalid = $materialized;
$invalid['binding_revision'] = '01';
catalogue_asset_binding_contract_same( null, $class::validate_persisted_binding( $invalid ), 'Non-canonical database integers must be rejected.' );

$ref = array(
	'schema_version'      => 1,
	'binding_id'          => $binding['binding_id'],
	'binding_revision'    => 1,
	'binding_fingerprint' => $fingerprint,
);
catalogue_asset_binding_contract_same( $ref, $class::validate_binding_ref( $ref ), 'Exact binding references must validate unchanged.' );
$invalid_ref = $ref;
$invalid_ref['binding_revision'] = '1';
catalogue_asset_binding_contract_same( null, $class::validate_binding_ref( $invalid_ref ), 'Binding references require exact integer revisions.' );
$invalid_ref = $ref;
$invalid_ref['extra'] = true;
catalogue_asset_binding_contract_same( null, $class::validate_binding_ref( $invalid_ref ), 'Binding references reject extra fields.' );

foreach ( array( 'add_action(', 'add_filter(', 'register_rest_route(', 'wp_remote_', 'file_get_contents(', 'file_put_contents(', 'fopen(', 'proc_open(', 'shell_exec(', '$wpdb', 'INSERT INTO', 'UPDATE ', 'DELETE FROM', 'new ' ) as $forbidden ) {
	catalogue_asset_binding_contract_assert( false === stripos( $contract_source, $forbidden ), "Binding contract must not contain {$forbidden}" );
}

fwrite( STDOUT, "Catalogue asset binding contract tests passed.\n" );
