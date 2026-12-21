<?php
/** Focused coverage for the inert durable-job handler registry. */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

function durable_job_handler_registry_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function durable_job_handler_registry_failure( array $result, string $reason ): void {
	durable_job_handler_registry_assert( array( 'state', 'reason' ) === array_keys( $result ), 'Failure must be finite and redacted.' );
	durable_job_handler_registry_assert( 'rejected' === $result['state'] && $reason === $result['reason'], "Expected failure reason {$reason}." );
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-durable-job-handler-registry.php';

final class Durable_Job_Handler_Registry_Test_Handler implements Free_Library_Durable_Job_Handler {
	public $kind;
	public $version;
	public $handle_calls = 0;

	public function __construct( string $kind, int $version = 1 ) {
		$this->kind    = $kind;
		$this->version = $version;
	}

	public function job_kind(): string { return $this->kind; }

	public function schema_version(): int { return $this->version; }

	public function handle( array $job_envelope ): array {
		++$this->handle_calls;
		return array( 'outcome' => 'complete' );
	}
}

final class Durable_Job_Handler_Registry_Test_Throwing_Handler implements Free_Library_Durable_Job_Handler {
	public function job_kind(): string {
		throw new RuntimeException( 'private candidate secret' );
	}

	public function schema_version(): int { return 1; }

	public function handle( array $job_envelope ): array {
		throw new RuntimeException( 'must never execute' );
	}
}

$schema = Free_Library_Source_Boundary_Contract::get_schema();
$kinds  = array_keys( $schema['job_contract']['payload_schemas'] );
$handlers = array();
foreach ( $kinds as $kind ) {
	$handlers[ $kind ] = new Durable_Job_Handler_Registry_Test_Handler( $kind );
}

$registry = new Free_Library_Durable_Job_Handler_Registry( array_values( $handlers ) );
$results  = $registry->get_registration_results();
durable_job_handler_registry_assert( count( $kinds ) === count( $results ), 'Constructor must preserve one result for every candidate.' );
foreach ( $kinds as $index => $kind ) {
	durable_job_handler_registry_assert( array( 'state', 'reason', 'job_kind', 'schema_version' ) === array_keys( $results[ $index ] ), 'Accepted registration shape must be exact.' );
	durable_job_handler_registry_assert( 'accepted' === $results[ $index ]['state'] && $kind === $results[ $index ]['job_kind'] && 1 === $results[ $index ]['schema_version'], 'Constructor results must preserve candidate order.' );
	durable_job_handler_registry_assert( $handlers[ $kind ] === $registry->get( $kind, 1 ), 'get() must return the exact registered object.' );
}
durable_job_handler_registry_assert( $kinds === $schema['finite_values']['job_kinds'] && $kinds === $registry->claimable_kinds(), 'The registry must read its declared job kinds from the boundary contract and report them as claimable in order.' );
durable_job_handler_registry_assert( null === $registry->get( 'unknown_kind', 1 ), 'get() must return null for an absent kind.' );
durable_job_handler_registry_assert( null === $registry->get( 'source_discovery', 2 ), 'get() must return null for an absent schema.' );
durable_job_handler_registry_assert( $kinds === $registry->claimable_kinds(), 'A rejected registration must not change the claimable kinds.' );

durable_job_handler_registry_failure( $registry->add( new stdClass() ), 'invalid_handler' );
durable_job_handler_registry_failure( $registry->add( new Durable_Job_Handler_Registry_Test_Throwing_Handler() ), 'handler_descriptor_failed' );
durable_job_handler_registry_failure( $registry->add( new Durable_Job_Handler_Registry_Test_Handler( 'not_a_job' ) ), 'unknown_job_kind' );
durable_job_handler_registry_failure( $registry->add( new Durable_Job_Handler_Registry_Test_Handler( 'source_discovery', 2 ) ), 'unsupported_schema_version' );
durable_job_handler_registry_failure( $registry->add( new Durable_Job_Handler_Registry_Test_Handler( 'source_discovery' ) ), 'duplicate_job_handler' );

function durable_job_handler_registry_payload( array $field_types ): array {
	$payload = array();
	foreach ( $field_types as $field => $type ) {
		$payload[ $field ] = array(
			'literal:1'                => 1,
			'literal:2'                => 2,
			'opaque_id'                => 'opaque-id',
			'nullable_opaque_id'        => null,
			'sha256_lower_hex'          => str_repeat( 'a', 64 ),
			'nullable_sha256_lower_hex' => null,
			'positive_int'              => 1,
			'bounded_positive_int:100'  => 100,
		)[ $type ] ?? null;
	}
	return $payload;
}

foreach ( $kinds as $kind ) {
	$field_types = $schema['job_contract']['payload_schemas'][ $kind ][1];
	$payload     = durable_job_handler_registry_payload( $field_types );
	$validated   = $registry->validate_payload( $kind, 1, $payload );
	durable_job_handler_registry_assert( array( 'state', 'reason', 'job_kind', 'schema_version', 'payload', 'fingerprint' ) === array_keys( $validated ), "{$kind} payload success shape must be exact." );
	durable_job_handler_registry_assert( 'accepted' === $validated['state'] && $kind === $validated['job_kind'] && 1 === $validated['schema_version'], "{$kind} valid payload must be accepted." );
	durable_job_handler_registry_assert( $validated['fingerprint'] === hash( 'sha256', $validated['payload'] ), "{$kind} payload fingerprint must cover canonical JSON." );
	$canonical = Free_Library_Source_Canonical_JSON::encode( $payload );
	durable_job_handler_registry_assert( $canonical['payload'] === $validated['payload'], "{$kind} payload must use canonical JSON." );

	$missing = $payload;
	array_pop( $missing );
	durable_job_handler_registry_failure( $registry->validate_payload( $kind, 1, $missing ), 'payload_invalid_shape' );
	$extra = $payload;
	$extra['unexpected'] = 'value';
	durable_job_handler_registry_failure( $registry->validate_payload( $kind, 1, $extra ), 'payload_invalid_shape' );
	$reordered = array();
	foreach ( array_reverse( array_keys( $payload ) ) as $field ) {
		$reordered[ $field ] = $payload[ $field ];
	}
	durable_job_handler_registry_failure( $registry->validate_payload( $kind, 1, $reordered ), 'payload_invalid_shape' );

	foreach ( $field_types as $field => $type ) {
		$invalid = $payload;
		switch ( $type ) {
			case 'literal:1':
				$invalid[ $field ] = '1';
				break;
			case 'opaque_id':
				$invalid[ $field ] = '';
				break;
			case 'nullable_opaque_id':
				$invalid[ $field ] = false;
				break;
			case 'sha256_lower_hex':
				$invalid[ $field ] = strtoupper( str_repeat( 'a', 64 ) );
				break;
			case 'nullable_sha256_lower_hex':
				$invalid[ $field ] = false;
				break;
			case 'positive_int':
				$invalid[ $field ] = 0;
				break;
			case 'bounded_positive_int:100':
				$invalid[ $field ] = 101;
				break;
		}
		durable_job_handler_registry_failure( $registry->validate_payload( $kind, 1, $invalid ), 'payload_invalid_type' );
	}
}

$v2_handler = new Durable_Job_Handler_Registry_Test_Handler( 'blob_import', 2 );
$v2_registration = $registry->add( $v2_handler );
durable_job_handler_registry_assert( array( 'state', 'reason', 'job_kind', 'schema_version' ) === array_keys( $v2_registration ) && 'accepted' === $v2_registration['state'] && 2 === $v2_registration['schema_version'], 'The explicitly declared blob-import v2 handler must register.' );
$v2_types = $schema['job_contract']['payload_schemas']['blob_import'][2];
$v2_payload = durable_job_handler_registry_payload( $v2_types );
$v2_validated = $registry->validate_payload( 'blob_import', 2, $v2_payload );
durable_job_handler_registry_assert( 'accepted' === $v2_validated['state'] && 2 === $v2_validated['schema_version'] && Free_Library_Source_Canonical_JSON::encode( $v2_payload )['payload'] === $v2_validated['payload'], 'Blob-import v2 payloads must round-trip through the registry.' );
$v2_literal_drift = $v2_payload;
$v2_literal_drift['schema_version'] = 1;
durable_job_handler_registry_failure( $registry->validate_payload( 'blob_import', 2, $v2_literal_drift ), 'payload_invalid_type' );
durable_job_handler_registry_failure( $registry->validate_payload( 'blob_import', 3, $v2_payload ), 'handler_not_registered' );
durable_job_handler_registry_assert( $v2_handler === $registry->get( 'blob_import', 2 ), 'The v2 registry lookup must preserve the exact handler object.' );

$discovery = durable_job_handler_registry_payload( $schema['job_contract']['payload_schemas']['source_discovery'][1] );
$discovery['batch_limit'] = 100;
durable_job_handler_registry_assert( 'accepted' === $registry->validate_payload( 'source_discovery', 1, $discovery )['state'], 'Discovery batch limit 100 must be accepted.' );
$discovery['batch_limit'] = 101;
durable_job_handler_registry_failure( $registry->validate_payload( 'source_discovery', 1, $discovery ), 'payload_invalid_type' );
$discovery['batch_limit'] = 100;

$nested = durable_job_handler_registry_payload( $schema['job_contract']['payload_schemas']['source_discovery'][1] );
$nested['scan_id'] = array( 'nested' => array( 'authorization_headers' => 'secret' ) );
durable_job_handler_registry_failure( $registry->validate_payload( 'source_discovery', 1, $nested ), 'payload_forbidden_field' );
$nested['scan_id'] = array( 'deep' => array( 'deeper' => array( 'credentials' => 'secret' ) ) );
durable_job_handler_registry_failure( $registry->validate_payload( 'source_discovery', 1, $nested ), 'payload_forbidden_field' );

$wrong_scalar = $discovery;
$wrong_scalar['batch_limit'] = '100';
durable_job_handler_registry_failure( $registry->validate_payload( 'source_discovery', 1, $wrong_scalar ), 'payload_invalid_type' );
$wrong_container = $discovery;
$wrong_container['scan_id'] = array();
durable_job_handler_registry_failure( $registry->validate_payload( 'source_discovery', 1, $wrong_container ), 'payload_invalid_type' );
$wrong_object = $discovery;
$wrong_object['scan_id'] = new stdClass();
durable_job_handler_registry_failure( $registry->validate_payload( 'source_discovery', 1, $wrong_object ), 'payload_invalid_type' );
$invalid_utf8 = $discovery;
$invalid_utf8['scan_id'] = "\xC3\x28";
durable_job_handler_registry_failure( $registry->validate_payload( 'source_discovery', 1, $invalid_utf8 ), 'payload_invalid_type' );
$too_large = $discovery;
$too_large['scan_id'] = str_repeat( 'x', Free_Library_Source_Canonical_JSON::MAX_ENCODED_BYTES );
durable_job_handler_registry_failure( $registry->validate_payload( 'source_discovery', 1, $too_large ), 'payload_invalid_type' );
$opaque_boundary = $discovery;
$opaque_boundary['scan_id'] = str_repeat( 'x', 191 );
durable_job_handler_registry_assert( 'accepted' === $registry->validate_payload( 'source_discovery', 1, $opaque_boundary )['state'], 'Opaque ID byte maximum must be accepted.' );
$opaque_boundary['scan_id'] = str_repeat( 'x', 192 );
durable_job_handler_registry_failure( $registry->validate_payload( 'source_discovery', 1, $opaque_boundary ), 'payload_invalid_type' );
foreach ( array( ' leading', 'trailing ', "control\nvalue", "delete\x7fvalue" ) as $invalid_opaque_id ) {
	$opaque_boundary['scan_id'] = $invalid_opaque_id;
	durable_job_handler_registry_failure( $registry->validate_payload( 'source_discovery', 1, $opaque_boundary ), 'payload_invalid_type' );
}
$deep = $discovery;
$deep_value = 'leaf';
for ( $index = 0; $index <= Free_Library_Source_Canonical_JSON::MAX_DEPTH; $index++ ) {
	$deep_value = array( $deep_value );
}
$deep['scan_id'] = $deep_value;
durable_job_handler_registry_failure( $registry->validate_payload( 'source_discovery', 1, $deep ), 'payload_invalid_type' );

$empty_registry = new Free_Library_Durable_Job_Handler_Registry();
durable_job_handler_registry_assert( array() === $empty_registry->claimable_kinds(), 'An empty registry must claim no kinds.' );
durable_job_handler_registry_failure( $empty_registry->validate_payload( 'source_discovery', 1, $discovery ), 'handler_not_registered' );
$serialized_failures = serialize( array( $registry->add( new Durable_Job_Handler_Registry_Test_Throwing_Handler() ), $registry->validate_payload( 'source_discovery', 1, $nested ) ) );
durable_job_handler_registry_assert( false === strpos( $serialized_failures, 'private candidate secret' ) && false === strpos( $serialized_failures, 'secret' ), 'Failure results must not leak candidate or exception details.' );
foreach ( $handlers as $handler ) {
	durable_job_handler_registry_assert( 0 === $handler->handle_calls, 'Registry operations must never call handle().' );
}

fwrite( STDOUT, "durable job handler registry tests passed\n" );
