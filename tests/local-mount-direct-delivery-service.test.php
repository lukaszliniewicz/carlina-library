<?php
/**
 * Focused acceptance coverage for detached local-mount direct delivery.
 *
 * The fakes model only trusted in-process boundaries.  No WordPress runtime,
 * database, filesystem path, or real source connector is used here.
 */
declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

require_once dirname( __DIR__ ) . '/free-library/includes/core/interface-free-library-delivery-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/interface-free-library-catalogue-source.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-canonical-json.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-local-mount-allowlist.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-catalogue-asset-binding-contract.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-direct-source-delivery-proof-contract.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-direct-source-admission-contract.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-local-mount-direct-delivery-service.php';

function local_mount_direct_delivery_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function local_mount_direct_delivery_same( $expected, $actual, string $message ): void {
	local_mount_direct_delivery_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

final class Local_Mount_Direct_Delivery_Test_Resolver {
	/** @var int */
	public $calls = 0;
	/** @var array<int,string> */
	public $events;
	/** @var mixed */
	public $result;
	/** @var bool */
	public $throw = false;
	/** @var array<string,mixed>|null */
	public $last_ref = null;

	/** @param array<int,string> $events */
	public function __construct( array &$events ) {
		$this->events =& $events;
	}

	/** @param array<string,mixed> $binding_ref */
	public function resolve_direct_source_delivery( array $binding_ref ): array {
		++$this->calls;
		$this->last_ref = $binding_ref;
		$this->events[] = 'resolver';
		if ( $this->throw ) {
			throw new RuntimeException( 'synthetic resolver failure' );
		}
		return is_callable( $this->result ) ? call_user_func( $this->result ) : $this->result;
	}
}

final class Local_Mount_Direct_Delivery_Test_Registry {
	/** @var int */
	public $calls = 0;
	/** @var array<int,string> */
	public $events;
	/** @var mixed */
	public $result;
	/** @var array<int,mixed> */
	public $last_args = array();

	/** @param array<int,string> $events */
	public function __construct( array &$events ) {
		$this->events =& $events;
	}

	public function resolve( $source_uuid, $source_type, $source_configuration_generation ): array {
		++$this->calls;
		$this->last_args = array( $source_uuid, $source_type, $source_configuration_generation );
		$this->events[] = 'registry';
		return is_callable( $this->result ) ? call_user_func( $this->result ) : $this->result;
	}
}

final class Local_Mount_Direct_Delivery_Test_Source implements Free_Library_Catalogue_Source {
	/** @var int */
	public $stat_calls = 0;
	/** @var int */
	public $open_calls = 0;
	/** @var array<int,string> */
	public $events;
	/** @var mixed */
	public $stat_result;
	/** @var mixed */
	public $open_result;
	/** @var array<string,mixed>|null */
	public $last_stat_ref = null;
	/** @var array<string,mixed>|null */
	public $last_open_ref = null;
	/** @var array<string,mixed>|null */
	public $last_context = null;
	/** @var bool */
	public $throw_stat = false;
	/** @var bool */
	public $throw_open = false;

	/** @param array<int,string> $events */
	public function __construct( array &$events ) {
		$this->events =& $events;
	}

	public function descriptor(): array {
		return array();
	}

	public function capabilities(): array {
		return array();
	}

	public function readiness(): array {
		return array();
	}

	public function discover( array $discovery_cursor, int $bounded_limit ): array {
		unset( $discovery_cursor, $bounded_limit );
		return array();
	}

	/** @param array<string,mixed> $source_object_ref */
	public function stat( array $source_object_ref ): array {
		++$this->stat_calls;
		$this->last_stat_ref = $source_object_ref;
		$this->events[] = 'stat';
		if ( $this->throw_stat ) {
			throw new RuntimeException( 'synthetic stat failure' );
		}
		return is_callable( $this->stat_result ) ? call_user_func( $this->stat_result ) : $this->stat_result;
	}

	/** @param array<string,mixed> $source_object_ref @param array<string,mixed> $delivery_access_context */
	public function open_read( array $source_object_ref, array $delivery_access_context ): array {
		++$this->open_calls;
		$this->last_open_ref = $source_object_ref;
		$this->last_context = $delivery_access_context;
		$this->events[] = 'open';
		if ( $this->throw_open ) {
			throw new RuntimeException( 'synthetic open failure' );
		}
		return is_callable( $this->open_result ) ? call_user_func( $this->open_result ) : $this->open_result;
	}
}

function local_mount_direct_delivery_uuid( int $suffix ): string {
	return sprintf( '123e4567-e89b-42d3-a456-426614174%03d', $suffix );
}

function local_mount_direct_delivery_ref(): array {
	return array(
		'schema_version'      => 1,
		'binding_id'          => local_mount_direct_delivery_uuid( 1 ),
		'binding_revision'    => 4,
		'binding_fingerprint' => str_repeat( 'a', 64 ),
	);
}

function local_mount_direct_delivery_source_ref(): array {
	$locator = 'papers/example.pdf';
	return array(
		'schema_version'                  => 1,
		'source_id'                       => local_mount_direct_delivery_uuid( 2 ),
		'source_configuration_generation' => 7,
		'identity_kind'                   => 'source_locator',
		'identity_fingerprint'            => str_repeat( 'd', 64 ),
		'locator_ref'                     => $locator,
		'locator_fingerprint'             => hash( 'sha256', $locator ),
		'observation_revision'            => 9,
	);
}

function local_mount_direct_delivery_admission(): array {
	$material = array(
		'schema_version'                  => 1,
		'source_uuid'                     => local_mount_direct_delivery_uuid( 2 ),
		'source_type'                     => 'local_mount',
		'source_configuration_generation' => 7,
		'ownership_model'                 => 'externally_owned',
		'retention_responsibility'        => 'operator_retained',
		'read_only'                       => true,
		'direct_delivery'                 => true,
		'library_delete_authority'        => false,
	);
	$admission = Free_Library_Direct_Source_Admission_Contract::materialize_admission( $material );
	local_mount_direct_delivery_assert( is_array( $admission ), 'The admission fixture must materialize.' );
	return $admission;
}

function local_mount_direct_delivery_target( array $ref ): array {
	$source_ref = local_mount_direct_delivery_source_ref();
	return array(
		'schema_version'      => 1,
		'binding_id'          => $ref['binding_id'],
		'binding_revision'    => $ref['binding_revision'],
		'binding_fingerprint' => $ref['binding_fingerprint'],
		'subject_kind'        => 'item',
		'subject_id'          => 41,
		'asset_kind'          => 'source_object',
		'source_ref'          => $source_ref,
		'proof'               => array(
			'proof_contract_version'              => 1,
			'proof_fingerprint'                   => str_repeat( 'b', 64 ),
			'source_object_observation_revision' => $source_ref['observation_revision'],
			'expected_size_bytes'                 => 17,
			'expected_etag_fingerprint'          => str_repeat( 'c', 64 ),
			'admission_fingerprint'               => local_mount_direct_delivery_admission()['admission_fingerprint'],
		),
		'resolver_authority'  => 'canonical_direct_source_delivery_proof',
		'resolved_at'        => '2026-08-28 14:00:00',
	);
}

function local_mount_direct_delivery_resolution( array $ref, ?array $target = null ): array {
	return array(
		'schema_version' => 1,
		'operation'      => 'resolve_direct_source_delivery',
		'state'          => 'ok',
		'reason_code'    => 'accepted',
		'target'         => $target ?? local_mount_direct_delivery_target( $ref ),
	);
}

function local_mount_direct_delivery_request( string $operation = 'content.read' ): array {
	return array(
		'schema_version'      => 1,
		'operation'           => $operation,
		'range'               => null,
		'response_preference' => 'application_stream',
	);
}

function local_mount_direct_delivery_decision( string $operation = 'content.read', int $subject_id = 41, bool $allowed = true ): array {
	return array(
		'schema_version' => 1,
		'allowed'        => $allowed,
		'operation'      => $operation,
		'subject'        => array(
			'kind' => 'item',
			'id'   => $subject_id,
		),
		'principal'      => array(
			'kind' => 'wp_user',
		),
		'factors'        => array(
			'visibility' => 'private',
		),
		'reason'         => array(
			'code' => 'legacy_item_content_allowed',
		),
		'credential'     => array(
			'kind'    => 'none',
			'present' => false,
		),
		'cache'          => array(
			'scope' => 'none',
		),
		'authority'      => 'canonical_policy_service.item_access',
	);
}

function local_mount_direct_delivery_stat_result( array $source_ref, int $size = 17, ?string $etag = null ): array {
	return array(
		'schema_version' => 1,
		'state'          => 'ok',
		'observation'    => array(
			'schema_version'       => 1,
			'source_object_ref'    => $source_ref,
			'display_name'         => 'example.pdf',
			'media_type'           => 'application/octet-stream',
			'size_bytes'           => $size,
			'modified_at'          => '2026-08-28 13:00:00',
			'etag_fingerprint'     => $etag ?? str_repeat( 'c', 64 ),
			'checksum_fingerprint' => null,
		),
		'reason_code'    => 'accepted',
	);
}

function local_mount_direct_delivery_open_result( $handle, int $size = 17, ?string $etag = null, string $state = 'ok', string $reason = 'accepted' ): array {
	return array(
		'schema_version'   => 1,
		'state'            => $state,
		'read_handle'      => $handle,
		'media_type'       => 'application/pdf',
		'size_bytes'       => $size,
		'etag_fingerprint' => $etag ?? str_repeat( 'c', 64 ),
		'reason_code'      => $reason,
	);
}

/** @return array<string,mixed> */
function local_mount_direct_delivery_harness(): array {
	$events   = array();
	$ref      = local_mount_direct_delivery_ref();
	$target   = local_mount_direct_delivery_target( $ref );
	$resolver = new Local_Mount_Direct_Delivery_Test_Resolver( $events );
	$registry = new Local_Mount_Direct_Delivery_Test_Registry( $events );
	$source   = new Local_Mount_Direct_Delivery_Test_Source( $events );
	$resolver->result = local_mount_direct_delivery_resolution( $ref, $target );
	$registry->result = array(
		'state'                 => 'accepted',
		'reason'                => 'accepted',
		'source'                => $source,
		'admission'             => local_mount_direct_delivery_admission(),
		'admission_fingerprint' => $target['proof']['admission_fingerprint'],
	);
	$source->stat_result = local_mount_direct_delivery_stat_result( $target['source_ref'] );
	$source->open_result = static function (): array {
		return local_mount_direct_delivery_open_result( fopen( 'php://temp', 'w+b' ) );
	};
	$service = new Free_Library_Local_Mount_Direct_Delivery_Service(
		$resolver,
		$registry,
		static function (): string {
			return '2026-08-28 14:00:01';
		},
		static function (): string {
			return 'direct-delivery-request-41';
		}
	);
	return array(
		'events'   => &$events,
		'ref'      => $ref,
		'target'   => $target,
		'resolver' => $resolver,
		'registry' => $registry,
		'source'   => $source,
		'service'  => $service,
	);
}

// Construction is inert and the canonical success path is resolver -> policy
// match -> registry admission -> stat -> open, with exactly one call each.
$harness = local_mount_direct_delivery_harness();
local_mount_direct_delivery_assert( array() === $harness['events'], 'Construction must perform no dependency calls.' );
$request  = local_mount_direct_delivery_request();
$decision = local_mount_direct_delivery_decision();
$result   = $harness['service']->deliver( $harness['ref'], $request, $decision );
local_mount_direct_delivery_same( array( 'resolver', 'registry', 'stat', 'open' ), $harness['events'], 'The happy path must preserve the guarded call order.' );
local_mount_direct_delivery_assert( 1 === $harness['resolver']->calls && 1 === $harness['registry']->calls && 1 === $harness['source']->stat_calls && 1 === $harness['source']->open_calls, 'The happy path must call every boundary exactly once.' );
local_mount_direct_delivery_assert( 'ok' === $result['state'] && 'application_stream' === $result['strategy'] && is_resource( $result['delivery_handle'] ), 'A valid direct source read must return an application stream.' );
local_mount_direct_delivery_same( array( $harness['target']['source_ref']['source_id'], 'local_mount', 7 ), $harness['registry']->last_args, 'Registry resolution must use the target source, literal type, and generation.' );
local_mount_direct_delivery_same( $harness['target']['source_ref'], $harness['source']->last_stat_ref, 'Stat must receive only the resolver-owned source reference.' );
local_mount_direct_delivery_same( $harness['target']['source_ref'], $harness['source']->last_open_ref, 'Open must receive only the resolver-owned source reference.' );
$decision_encoded = Free_Library_Source_Canonical_JSON::encode( $decision );
local_mount_direct_delivery_same(
	array(
		'schema_version'                     => 1,
		'operation'                          => 'content.read',
		'subject_kind'                       => 'item',
		'subject_id'                         => 41,
		'asset_binding_fingerprint'          => $harness['ref']['binding_fingerprint'],
		'source_configuration_generation'    => 7,
		'authorization_decision_fingerprint' => $decision_encoded['fingerprint'],
		'request_id'                         => 'direct-delivery-request-41',
		'range'                              => null,
		'issued_at'                          => '2026-08-28 14:00:01',
	),
	$harness['source']->last_context,
	'The source must receive an exact access context with the current generation and decision fingerprint.'
);
local_mount_direct_delivery_same( array( 'schema_version', 'state', 'strategy', 'delivery_handle', 'media_type', 'size_bytes', 'expires_at', 'token_fingerprint', 'reason_code' ), array_keys( $result ), 'Success must use the existing redacted delivery envelope.' );
fclose( $result['delivery_handle'] );

// Download is the same guarded flow with only the operation changed.
$download = local_mount_direct_delivery_harness();
$download_result = $download['service']->deliver( $download['ref'], local_mount_direct_delivery_request( 'content.download' ), local_mount_direct_delivery_decision( 'content.download' ) );
local_mount_direct_delivery_assert( 'ok' === $download_result['state'] && 'content.download' === $download['source']->last_context['operation'], 'Download must use the same direct-source flow and context operation.' );
fclose( $download_result['delivery_handle'] );

// Invalid outer schemas fail before every dependency, including a forbidden
// response strategy, range, decision field, or malformed opaque binding ref.
$invalid_inputs = array(
	array( array(), $request, $decision ),
	array( $harness['ref'] + array( 'path' => 'papers/example.pdf' ), $request, $decision ),
	array( $harness['ref'], array_merge( $request, array( 'range' => array( 'start' => 0 ) ) ), $decision ),
	array( $harness['ref'], array_merge( $request, array( 'response_preference' => 'signed_url' ) ), $decision ),
	array( $harness['ref'], $request, array_merge( $decision, array( 'extra' => true ) ) ),
);
$before_events = count( $harness['events'] );
foreach ( $invalid_inputs as $invalid ) {
	$failed = $harness['service']->deliver( $invalid[0], $invalid[1], $invalid[2] );
	local_mount_direct_delivery_assert( 'failed' === $failed['state'] && 'invalid_request' === $failed['reason_code'], 'Malformed outer input must fail as invalid_request.' );
}
local_mount_direct_delivery_assert( $before_events === count( $harness['events'] ), 'Malformed outer input must not call resolver, registry, stat, or open.' );

// Valid resolver failures are finite and opaque; malformed result/target and
// source-type assertions fail closed before policy or source I/O.
$resolver_failure_cases = array(
	array( 'unavailable', 'not_ready' ),
	array( 'conflict', 'stale_generation' ),
	array( 'failed', 'not_found' ),
);
foreach ( $resolver_failure_cases as $failure_case ) {
	$case = local_mount_direct_delivery_harness();
	$case['resolver']->result = array(
		'schema_version' => 1,
		'operation'      => 'resolve_direct_source_delivery',
		'state'          => $failure_case[0],
		'reason_code'    => $failure_case[1],
		'target'         => null,
	);
	$failed = $case['service']->deliver( $case['ref'], $request, $decision );
	local_mount_direct_delivery_same( array( $failure_case[0], $failure_case[1] ), array( $failed['state'], $failed['reason_code'] ), 'A valid resolver failure must propagate finitely.' );
	local_mount_direct_delivery_same( array( 'resolver' ), $case['events'], 'A resolver failure must not admit or read a source.' );
}
$malformed_resolver = local_mount_direct_delivery_harness();
$malformed_resolver['resolver']->result = array( 'state' => 'ok' );
$failed = $malformed_resolver['service']->deliver( $malformed_resolver['ref'], $request, $decision );
local_mount_direct_delivery_same( array( 'failed', 'permanent_failure' ), array( $failed['state'], $failed['reason_code'] ), 'A malformed resolver result must fail permanently.' );
$resolver_handle = fopen( 'php://temp', 'w+b' );
$malformed_resolver['resolver']->result = array( 'state' => 'ok', 'read_handle' => $resolver_handle );
$failed = $malformed_resolver['service']->deliver( $malformed_resolver['ref'], $request, $decision );
local_mount_direct_delivery_same( array( 'failed', 'permanent_failure' ), array( $failed['state'], $failed['reason_code'] ), 'A malformed resolver result with a resource must fail permanently.' );
local_mount_direct_delivery_assert( ! is_resource( $resolver_handle ), 'A resource smuggled through a malformed resolver envelope must be closed.' );
$target_handle = fopen( 'php://temp', 'w+b' );
$malformed_target = local_mount_direct_delivery_target( $malformed_resolver['ref'] );
$malformed_target['unexpected_handle'] = $target_handle;
$malformed_resolver['resolver']->result = local_mount_direct_delivery_resolution( $malformed_resolver['ref'], $malformed_target );
$failed = $malformed_resolver['service']->deliver( $malformed_resolver['ref'], $request, $decision );
local_mount_direct_delivery_same( array( 'failed', 'permanent_failure' ), array( $failed['state'], $failed['reason_code'] ), 'A malformed protected target must fail permanently.' );
local_mount_direct_delivery_assert( ! is_resource( $target_handle ), 'A resource smuggled through a malformed protected target must be closed.' );
$drift_target = local_mount_direct_delivery_target( $malformed_resolver['ref'] );
$drift_target['binding_id'] = local_mount_direct_delivery_uuid( 3 );
$malformed_resolver['resolver']->result = local_mount_direct_delivery_resolution( $malformed_resolver['ref'], $drift_target );
$failed = $malformed_resolver['service']->deliver( $malformed_resolver['ref'], $request, $decision );
local_mount_direct_delivery_same( array( 'failed', 'permanent_failure' ), array( $failed['state'], $failed['reason_code'] ), 'Binding identity drift must fail before source access.' );
$forbidden_target = local_mount_direct_delivery_target( $malformed_resolver['ref'] );
$forbidden_target['asset_kind'] = 'managed_blob';
$malformed_resolver['resolver']->result = local_mount_direct_delivery_resolution( $malformed_resolver['ref'], $forbidden_target );
$failed = $malformed_resolver['service']->deliver( $malformed_resolver['ref'], $request, $decision );
local_mount_direct_delivery_same( array( 'failed', 'permanent_failure' ), array( $failed['state'], $failed['reason_code'] ), 'A non-source-object target must be rejected.' );
$source_type_target = local_mount_direct_delivery_target( $malformed_resolver['ref'] );
$source_type_target['source_ref']['identity_kind'] = 'provider_id';
$malformed_resolver['resolver']->result = local_mount_direct_delivery_resolution( $malformed_resolver['ref'], $source_type_target );
$failed = $malformed_resolver['service']->deliver( $malformed_resolver['ref'], $request, $decision );
local_mount_direct_delivery_same( array( 'failed', 'permanent_failure' ), array( $failed['state'], $failed['reason_code'] ), 'A provider source reference must not enter local-mount delivery.' );

// Policy is consumed after the exact resolver target but before registry or
// source calls.  No policy mismatch can reach source admission or bytes.
foreach ( array(
	local_mount_direct_delivery_decision( 'content.read', 41, false ),
	array_merge( $decision, array( 'authority' => 'other_policy' ) ),
	local_mount_direct_delivery_decision( 'content.download', 41, true ),
	local_mount_direct_delivery_decision( 'content.read', 42, true ),
) as $mismatched_decision ) {
	$case = local_mount_direct_delivery_harness();
	$failed = $case['service']->deliver( $case['ref'], $request, $mismatched_decision );
	local_mount_direct_delivery_same( array( 'denied', 'forbidden' ), array( $failed['state'], $failed['reason_code'] ), 'A policy deny or mismatch must be forbidden.' );
	local_mount_direct_delivery_same( array( 'resolver' ), $case['events'], 'Policy denial must stop before registry and source work.' );
}

// Every finite registry rejection maps to the delivery vocabulary.  The
// accepted case additionally authenticates admission and exact source identity.
$registry_mappings = array(
	'invalid_request'       => array( 'failed', 'permanent_failure' ),
	'source_not_registered' => array( 'conflict', 'stale_generation' ),
	'admission_mismatch'    => array( 'conflict', 'stale_generation' ),
	'source_mismatch'       => array( 'conflict', 'stale_generation' ),
	'source_disabled'       => array( 'unavailable', 'not_ready' ),
	'source_not_ready'      => array( 'unavailable', 'not_ready' ),
	'descriptor_failed'     => array( 'unavailable', 'transient_failure' ),
	'malformed_descriptor'  => array( 'failed', 'permanent_failure' ),
);
foreach ( $registry_mappings as $registry_reason => $expected_failure ) {
	$case = local_mount_direct_delivery_harness();
	$case['registry']->result = array( 'state' => 'rejected', 'reason' => $registry_reason );
	$failed = $case['service']->deliver( $case['ref'], $request, $decision );
	local_mount_direct_delivery_same( $expected_failure, array( $failed['state'], $failed['reason_code'] ), 'Registry rejection must map through its finite reason vocabulary.' );
	local_mount_direct_delivery_same( array( 'resolver', 'registry' ), $case['events'], 'Registry rejection must stop before stat and open.' );
}
$case = local_mount_direct_delivery_harness();
$case['registry']->result = array( 'state' => 'rejected', 'reason' => 'unknown' );
$failed = $case['service']->deliver( $case['ref'], $request, $decision );
local_mount_direct_delivery_same( array( 'failed', 'permanent_failure' ), array( $failed['state'], $failed['reason_code'] ), 'Unknown registry rejection must fail permanently.' );
$case = local_mount_direct_delivery_harness();
$case['registry']->result = array( 'state' => 'accepted', 'reason' => 'accepted', 'source' => $case['source'], 'admission' => array(), 'admission_fingerprint' => str_repeat( 'c', 64 ) );
$failed = $case['service']->deliver( $case['ref'], $request, $decision );
local_mount_direct_delivery_same( array( 'failed', 'permanent_failure' ), array( $failed['state'], $failed['reason_code'] ), 'Malformed accepted admission must fail permanently.' );
$case = local_mount_direct_delivery_harness();
$registry_handle = fopen( 'php://temp', 'w+b' );
$admission = $case['registry']->result['admission'];
$case['registry']->result = array( 'state' => 'accepted', 'reason' => 'accepted', 'source' => $case['source'], 'admission' => $admission, 'admission_fingerprint' => $admission['admission_fingerprint'], 'read_handle' => $registry_handle );
$failed = $case['service']->deliver( $case['ref'], $request, $decision );
local_mount_direct_delivery_same( array( 'failed', 'permanent_failure' ), array( $failed['state'], $failed['reason_code'] ), 'A malformed registry result with a resource must fail permanently.' );
local_mount_direct_delivery_assert( ! is_resource( $registry_handle ), 'A resource smuggled through a malformed registry envelope must be closed.' );

// Stat is the only source operation before open.  Invalid observations and
// proof drift never permit a read; finite source failures remain finite.
$stat_cases = array(
	array( 'unavailable', 'not_ready' ),
	array( 'denied', 'forbidden' ),
	array( 'conflict', 'stale_generation' ),
	array( 'failed', 'permanent_failure' ),
);
foreach ( $stat_cases as $stat_case ) {
	$case = local_mount_direct_delivery_harness();
	$case['source']->stat_result = array( 'schema_version' => 1, 'state' => $stat_case[0], 'observation' => null, 'reason_code' => $stat_case[1] );
	$failed = $case['service']->deliver( $case['ref'], $request, $decision );
	local_mount_direct_delivery_same( $stat_case, array( $failed['state'], $failed['reason_code'] ), 'A valid finite stat failure must propagate.' );
	local_mount_direct_delivery_assert( 1 === $case['source']->stat_calls && 0 === $case['source']->open_calls, 'A stat failure must not open bytes.' );
}
$case = local_mount_direct_delivery_harness();
$case['source']->throw_stat = true;
$failed = $case['service']->deliver( $case['ref'], $request, $decision );
local_mount_direct_delivery_same( array( 'unavailable', 'transient_failure' ), array( $failed['state'], $failed['reason_code'] ), 'A thrown stat operation must be transiently unavailable.' );
$case = local_mount_direct_delivery_harness();
$case['source']->stat_result = array( 'schema_version' => 1, 'state' => 'ok', 'observation' => array(), 'reason_code' => 'accepted' );
$failed = $case['service']->deliver( $case['ref'], $request, $decision );
local_mount_direct_delivery_same( array( 'failed', 'permanent_failure' ), array( $failed['state'], $failed['reason_code'] ), 'A malformed stat observation must fail permanently.' );
$case = local_mount_direct_delivery_harness();
$stat_handle = fopen( 'php://temp', 'w+b' );
$case['source']->stat_result = array( 'schema_version' => 1, 'state' => 'ok', 'observation' => array( 'read_handle' => $stat_handle ), 'reason_code' => 'accepted' );
$failed = $case['service']->deliver( $case['ref'], $request, $decision );
local_mount_direct_delivery_same( array( 'failed', 'permanent_failure' ), array( $failed['state'], $failed['reason_code'] ), 'A malformed stat observation with a resource must fail permanently.' );
local_mount_direct_delivery_assert( ! is_resource( $stat_handle ), 'A resource smuggled through a malformed stat envelope must be closed.' );
foreach ( array( 'size' => 18, 'etag' => str_repeat( 'd', 64 ) ) as $field => $value ) {
	$case = local_mount_direct_delivery_harness();
	$case['source']->stat_result = 'size' === $field
		? local_mount_direct_delivery_stat_result( $case['target']['source_ref'], 18 )
		: local_mount_direct_delivery_stat_result( $case['target']['source_ref'], 17, $value );
	$failed = $case['service']->deliver( $case['ref'], $request, $decision );
	local_mount_direct_delivery_same( array( 'conflict', 'conflict' ), array( $failed['state'], $failed['reason_code'] ), 'Stat size or ETag proof drift must be a conflict.' );
	local_mount_direct_delivery_assert( 0 === $case['source']->open_calls, 'Stat proof drift must prevent open.' );
}
$case = local_mount_direct_delivery_harness();
$stat = local_mount_direct_delivery_stat_result( $case['target']['source_ref'] );
$stat['observation']['source_object_ref']['observation_revision']++;
$case['source']->stat_result = $stat;
$failed = $case['service']->deliver( $case['ref'], $request, $decision );
local_mount_direct_delivery_same( array( 'failed', 'permanent_failure' ), array( $failed['state'], $failed['reason_code'] ), 'A stat observation for another revision must fail closed.' );

// Open failures are finite and any returned resource is closed.  A thrown
// source operation is transient; malformed success or evidence drift is
// permanent and also closes the handle.
foreach ( array(
	array( 'denied', 'forbidden' ),
	array( 'unavailable', 'not_ready' ),
	array( 'conflict', 'conflict' ),
	array( 'failed', 'permanent_failure' ),
) as $open_case ) {
	$case = local_mount_direct_delivery_harness();
	$handle = fopen( 'php://temp', 'w+b' );
	$case['source']->open_result = local_mount_direct_delivery_open_result( $handle, 17, str_repeat( 'c', 64 ), $open_case[0], $open_case[1] );
	$failed = $case['service']->deliver( $case['ref'], $request, $decision );
	local_mount_direct_delivery_same( $open_case, array( $failed['state'], $failed['reason_code'] ), 'A valid finite open failure must propagate.' );
	local_mount_direct_delivery_assert( ! is_resource( $handle ), 'A resource attached to a finite open failure must be closed.' );
}
$case = local_mount_direct_delivery_harness();
$nested_failure_handle = fopen( 'php://temp', 'w+b' );
$case['source']->open_result = local_mount_direct_delivery_open_result( array( 'nested' => $nested_failure_handle ), 17, str_repeat( 'c', 64 ), 'failed', 'permanent_failure' );
$failed = $case['service']->deliver( $case['ref'], $request, $decision );
local_mount_direct_delivery_same( array( 'failed', 'permanent_failure' ), array( $failed['state'], $failed['reason_code'] ), 'A finite open failure with a nested resource must remain finite.' );
local_mount_direct_delivery_assert( ! is_resource( $nested_failure_handle ), 'A nested resource attached to a finite open failure must be closed.' );
$case = local_mount_direct_delivery_harness();
$case['source']->throw_open = true;
$failed = $case['service']->deliver( $case['ref'], $request, $decision );
local_mount_direct_delivery_same( array( 'unavailable', 'transient_failure' ), array( $failed['state'], $failed['reason_code'] ), 'A thrown open operation must be transiently unavailable.' );
$case = local_mount_direct_delivery_harness();
$malformed_handle = fopen( 'php://temp', 'w+b' );
$case['source']->open_result = array( 'schema_version' => 1, 'state' => 'ok', 'read_handle' => $malformed_handle );
$failed = $case['service']->deliver( $case['ref'], $request, $decision );
local_mount_direct_delivery_same( array( 'failed', 'permanent_failure' ), array( $failed['state'], $failed['reason_code'] ), 'A malformed open envelope must fail permanently.' );
local_mount_direct_delivery_assert( ! is_resource( $malformed_handle ), 'A resource attached to a malformed open envelope must be closed.' );
$case = local_mount_direct_delivery_harness();
$nested_success_handle = fopen( 'php://temp', 'w+b' );
$case['source']->open_result = local_mount_direct_delivery_open_result( array( 'nested' => $nested_success_handle ) );
$failed = $case['service']->deliver( $case['ref'], $request, $decision );
local_mount_direct_delivery_same( array( 'failed', 'permanent_failure' ), array( $failed['state'], $failed['reason_code'] ), 'A success envelope without one direct resource handle must fail permanently.' );
local_mount_direct_delivery_assert( ! is_resource( $nested_success_handle ), 'A nested resource attached to a malformed success envelope must be closed.' );
foreach ( array( 'size' => 18, 'etag' => str_repeat( 'd', 64 ), 'media' => 'not-a-media-type' ) as $field => $value ) {
	$case = local_mount_direct_delivery_harness();
	$handle = fopen( 'php://temp', 'w+b' );
	$open = local_mount_direct_delivery_open_result( $handle );
	if ( 'size' === $field ) {
		$open['size_bytes'] = $value;
	} elseif ( 'etag' === $field ) {
		$open['etag_fingerprint'] = $value;
	} else {
		$open['media_type'] = $value;
	}
	$case['source']->open_result = $open;
	$failed = $case['service']->deliver( $case['ref'], $request, $decision );
	$expected = 'media' === $field ? array( 'failed', 'permanent_failure' ) : array( 'conflict', 'conflict' );
	local_mount_direct_delivery_same( $expected, array( $failed['state'], $failed['reason_code'] ), 'Malformed open metadata must fail permanently while valid opened-file evidence drift must conflict.' );
	local_mount_direct_delivery_assert( ! is_resource( $handle ), 'A resource attached to open evidence drift must be closed.' );
}

fwrite( STDOUT, "local-mount-direct-delivery-service: ok\n" );
