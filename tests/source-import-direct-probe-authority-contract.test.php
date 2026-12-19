<?php
/**
 * Focused acceptance coverage for the pure direct-probe authority contract.
 */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

function source_import_direct_probe_assert( mixed $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function source_import_direct_probe_same( mixed $expected, mixed $actual, string $message ): void {
	source_import_direct_probe_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

$path   = dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-import-direct-probe-authority-contract.php';
$source = file_get_contents( $path );
source_import_direct_probe_assert( false !== $source, 'Direct-probe authority contract source is readable.' );
require_once $path;

$class      = 'Free_Library_Source_Import_Direct_Probe_Authority_Contract';
$reflection = new ReflectionClass( $class );
source_import_direct_probe_assert( $reflection->isFinal(), 'Direct-probe authority contract is final.' );
source_import_direct_probe_same( null, $reflection->getConstructor(), 'Direct-probe authority contract has no constructor.' );

$legacy_keys = $class::legacy_authority_keys();
$probe_keys  = $class::probe_keys();
$authority_keys = $class::authority_keys();
source_import_direct_probe_same( array_merge( $legacy_keys, $probe_keys ), $authority_keys, 'Probe fields append to the complete legacy authority.' );

$schema = $class::schema();
source_import_direct_probe_same(
	array( 'schema_version', 'contract_domain', 'request', 'result', 'authority', 'projection', 'runtime' ),
	array_keys( $schema ),
	'Schema has stable exact top-level keys.'
);
source_import_direct_probe_same( 1, $schema['schema_version'], 'Schema version is one.' );
source_import_direct_probe_same( $class::CONTRACT_DOMAIN, $schema['contract_domain'], 'Contract domain is fixed.' );
source_import_direct_probe_same( $probe_keys, $schema['authority']['probe_fields'], 'Schema exposes exact probe fields.' );
source_import_direct_probe_same( 'local_mount', $schema['authority']['source_type'], 'Only local mounts are currently accepted.' );
source_import_direct_probe_same( 'available', $schema['authority']['observation_state'], 'Only available observations are accepted.' );
source_import_direct_probe_assert( true === $schema['projection']['internal_only'], 'Authority is internal-only.' );
source_import_direct_probe_same( array( 'locator_ref' ), $schema['projection']['trusted_in_process_only'], 'Locator is marked trusted-process-only.' );
source_import_direct_probe_assert( false === $schema['runtime']['io'] && false === $schema['runtime']['persistence'], 'Pure contract performs no I/O or persistence.' );
source_import_direct_probe_same( 'not_constructed', $schema['runtime']['normal_runtime_use'], 'Contract is not constructed in normal runtime.' );

$request = array(
	'schema_version' => 1,
	'review_ref' => 'import_review_v1_123e4567-e89b-42d3-a456-426614174000',
	'review_revision' => 1,
	'entry_fingerprint' => str_repeat( 'a', 64 ),
	'import_strategy' => 'bind_source_object',
);
source_import_direct_probe_same( $request, $class::validate_request( $request ), 'Exact direct request is accepted.' );

$legacy = array(
	'review_id' => 1,
	'review_entry_id' => 2,
	'review_ref' => $request['review_ref'],
	'review_revision' => 1,
	'review_snapshot_fingerprint' => str_repeat( 'b', 64 ),
	'review_created_by' => 9,
	'scan_id' => 3,
	'source_id' => 4,
	'source_uuid' => '223e4567-e89b-42d3-a456-426614174000',
	'source_configuration_generation' => 1,
	'scan_entry_id' => 5,
	'entry_fingerprint' => $request['entry_fingerprint'],
	'source_object_id' => 6,
	'source_object_uuid' => '323e4567-e89b-42d3-a456-426614174000',
	'source_object_observation_revision' => 1,
	'entry_evidence_fingerprint' => str_repeat( 'c', 64 ),
	'analysis_id' => 7,
	'analysis_uuid' => '423e4567-e89b-42d3-a456-426614174000',
	'analysis_evidence_fingerprint' => str_repeat( 'd', 64 ),
	'analysis_contract_version' => 1,
	'analysis_policy_fingerprint' => str_repeat( 'e', 64 ),
	'analysis_state' => 'complete',
	'analysis_reason_code' => 'accepted',
	'detected_media_type' => 'application/pdf',
	'disposition' => 'eligible_for_import',
	'import_strategy' => 'bind_source_object',
	'entry_snapshot_fingerprint' => str_repeat( 'f', 64 ),
);
$authority = array_merge(
	$legacy,
	array(
		'locator_ref' => 'library/example.pdf',
		'locator_fingerprint' => hash( 'sha256', 'library/example.pdf' ),
		'expected_size_bytes' => 0,
		'expected_etag_fingerprint' => str_repeat( '1', 64 ),
	)
);
$success = array( 'schema_version' => 1, 'state' => 'ok', 'authority' => $authority, 'reason_code' => 'accepted' );
source_import_direct_probe_assert( $class::valid_result( $success ), 'Complete direct authority result is accepted.' );

$failure = array( 'schema_version' => 1, 'state' => 'conflict', 'authority' => null, 'reason_code' => 'conflict' );
source_import_direct_probe_assert( $class::valid_result( $failure ), 'Finite failure result is accepted.' );

$strategies = array( 'copy_to_managed_blob', 'defer', null, 1 );
foreach ( $strategies as $strategy ) {
	$changed = $request;
	$changed['import_strategy'] = $strategy;
	source_import_direct_probe_same( null, $class::validate_request( $changed ), 'Non-direct strategy is rejected.' );
}
$unknown = $request;
$unknown['path'] = '/srv/library';
source_import_direct_probe_same( null, $class::validate_request( $unknown ), 'Unknown request fields are rejected.' );
$reordered = array();
foreach ( array_reverse( array_keys( $request ) ) as $key ) {
	$reordered[ $key ] = $request[ $key ];
}
source_import_direct_probe_same( null, $class::validate_request( $reordered ), 'Reordered requests are rejected.' );

foreach ( array( '', '/absolute.pdf', '../escape.pdf', 'library//book.pdf', 'library/../book.pdf', "library/line\nbreak.pdf" ) as $locator ) {
	$changed = $success;
	$changed['authority']['locator_ref'] = $locator;
	source_import_direct_probe_assert( ! $class::valid_result( $changed ), 'Invalid locator is rejected.' );
}
foreach ( array( str_repeat( 'A', 64 ), str_repeat( '1', 63 ), 'not-a-fingerprint', 1 ) as $fingerprint ) {
	$changed = $success;
	$changed['authority']['locator_fingerprint'] = $fingerprint;
	source_import_direct_probe_assert( ! $class::valid_result( $changed ), 'Invalid locator fingerprint is rejected.' );
}
foreach ( array( -1, '0', '1', 1.0, true, $class::MAX_IDENTIFIER + 1 ) as $size ) {
	$changed = $success;
	$changed['authority']['expected_size_bytes'] = $size;
	source_import_direct_probe_assert( ! $class::valid_result( $changed ), 'Invalid expected size is rejected.' );
}
$changed = $success;
$changed['authority']['expected_etag_fingerprint'] = str_repeat( '2', 63 );
source_import_direct_probe_assert( ! $class::valid_result( $changed ), 'Invalid ETag fingerprint is rejected.' );
$changed = $success;
$changed['authority']['locator_fingerprint'] = str_repeat( '3', 64 );
source_import_direct_probe_assert( ! $class::valid_result( $changed ), 'Mismatched locator fingerprint is rejected.' );
$changed = $success;
$changed['authority']['source_object_uuid'] = 'not-a-uuid';
source_import_direct_probe_assert( ! $class::valid_result( $changed ), 'Legacy authority drift is rejected by the old contract.' );
$changed = $success;
$changed['authority']['locator_ref'] = '/srv/library/book.pdf';
source_import_direct_probe_assert( ! $class::valid_result( $changed ), 'Absolute path material is rejected.' );

$serialized = serialize( $success );
foreach ( array( 'source_bytes', 'path', 'policy_decision', 'binding', 'blob', 'deletion', 'checkpoint', 'diagnostic' ) as $forbidden ) {
	source_import_direct_probe_assert( false === stripos( $serialized, $forbidden ), "Direct authority result does not carry {$forbidden}." );
}
$contract_source = (string) $source;
foreach ( array( 'add_action(', 'add_filter(', 'register_rest_route(', 'wp_remote_', 'wp_schedule_', 'file_get_contents(', 'file_put_contents(', 'fopen(', 'scandir(', 'proc_open(', 'shell_exec(', '$wpdb', 'INSERT INTO', 'UPDATE ', 'DELETE FROM', 'random_bytes(', 'new ' ) as $forbidden ) {
	source_import_direct_probe_assert( false === stripos( $contract_source, $forbidden ), "Pure contract must not contain {$forbidden}." );
}

echo "source-import-direct-probe-authority-contract: ok\n";
