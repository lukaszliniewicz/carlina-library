<?php
/** Focused regression coverage for detached local-private delivery. */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

require_once dirname( __DIR__ ) . '/free-library/includes/core/interface-free-library-blob-store.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-canonical-json.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-local-private-delivery-service.php';

function local_private_delivery_assert( $condition, $message ) {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

final class Local_Private_Delivery_Fake_Resolver {
	public $calls = 0;
	public $last_ref;
	public $throw = false;
	public $result;

	public function resolve( array $ref ) {
		++$this->calls;
		$this->last_ref = $ref;
		if ( $this->throw ) {
			throw new RuntimeException( 'synthetic resolver failure' );
		}
		return $this->result;
	}
}

final class Local_Private_Delivery_Fake_Blob_Store implements Free_Library_Blob_Store {
	public $open_calls = 0;
	public $last_ref;
	public $last_context;
	public $throw = false;
	public $result;

	public function descriptor(): array {
		return array();
	}

	public function put( array $blob_put_request ): array {
		unset( $blob_put_request );
		return array();
	}

	public function stat( array $managed_blob_ref ): array {
		unset( $managed_blob_ref );
		return array();
	}

	public function open_read( array $managed_blob_ref, array $delivery_access_context ): array {
		++$this->open_calls;
		$this->last_ref     = $managed_blob_ref;
		$this->last_context = $delivery_access_context;
		if ( $this->throw ) {
			throw new RuntimeException( 'synthetic blob failure' );
		}
		return $this->result;
	}

	public function request_delete( array $managed_blob_ref, array $reference_audit ): array {
		unset( $managed_blob_ref, $reference_audit );
		return array();
	}
}

function local_private_delivery_binding_ref(): array {
	return array(
		'schema_version'      => 1,
		'binding_id'          => '11111111-1111-4111-8111-111111111111',
		'binding_revision'    => 3,
		'binding_fingerprint' => str_repeat( 'a', 64 ),
	);
}

function local_private_delivery_asset_ref(): array {
	return array(
		'schema_version'  => 1,
		'blob_id'         => '22222222-2222-4222-8222-222222222222',
		'store_kind'      => 'local_private',
		'integrity'       => array(
			'algorithm'   => 'sha256',
			'fingerprint' => str_repeat( 'b', 64 ),
		),
		'lifecycle_state' => 'available',
	);
}

function local_private_delivery_resolution( array $binding_ref ): array {
	return array(
		'schema_version' => 1,
		'operation'      => 'resolve',
		'state'          => 'ok',
		'reason_code'    => 'accepted',
		'binding'        => array(
			'schema_version'      => 1,
			'binding_id'          => $binding_ref['binding_id'],
			'binding_revision'    => $binding_ref['binding_revision'],
			'binding_fingerprint' => $binding_ref['binding_fingerprint'],
			'subject_kind'        => 'item',
			'subject_id'          => 41,
			'asset_kind'          => 'managed_blob',
			'asset_ref'           => local_private_delivery_asset_ref(),
			'resolver_authority'  => 'canonical_catalogue_asset_binding',
			'resolved_at'         => '2026-08-25 18:00:00',
		),
	);
}

function local_private_delivery_request(): array {
	return array(
		'schema_version'      => 1,
		'operation'           => 'content.read',
		'range'               => null,
		'response_preference' => 'application_stream',
	);
}

function local_private_delivery_decision(): array {
	return array(
		'schema_version' => 1,
		'allowed'        => true,
		'operation'      => 'content.read',
		'subject'        => array(
			'kind' => 'item',
			'id'   => 41,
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

function local_private_delivery_read_result( $handle ): array {
	return array(
		'schema_version'   => 1,
		'state'            => 'ok',
		'read_handle'      => $handle,
		'media_type'       => 'application/pdf',
		'size_bytes'       => 13,
		'etag_fingerprint' => str_repeat( 'b', 64 ),
		'reason_code'      => 'accepted',
	);
}

$resolver         = new Local_Private_Delivery_Fake_Resolver();
$store            = new Local_Private_Delivery_Fake_Blob_Store();
$ref              = local_private_delivery_binding_ref();
$resolver->result = local_private_delivery_resolution( $ref );
$success_handle   = fopen( 'php://temp', 'w+b' );
local_private_delivery_assert( is_resource( $success_handle ), 'The success fixture must own a stream.' );
$store->result = local_private_delivery_read_result( $success_handle );
$service       = new Free_Library_Local_Private_Delivery_Service(
	$resolver,
	$store,
	static function (): string {
		return '2026-08-25 18:00:01';
	},
	static function (): string {
		return 'delivery-request-41';
	}
);
local_private_delivery_assert( 0 === $resolver->calls && 0 === $store->open_calls, 'Construction must perform no resolver or blob work.' );

$request  = local_private_delivery_request();
$decision = local_private_delivery_decision();
$result   = $service->deliver( $ref, $request, $decision );
local_private_delivery_assert( array( 'schema_version', 'state', 'strategy', 'delivery_handle', 'media_type', 'size_bytes', 'expires_at', 'token_fingerprint', 'reason_code' ) === array_keys( $result ), 'Delivery results must use the exact envelope.' );
local_private_delivery_assert( 'ok' === $result['state'] && 'application_stream' === $result['strategy'] && $success_handle === $result['delivery_handle'], 'A canonical allow must return only the store stream.' );
local_private_delivery_assert( 1 === $resolver->calls && 1 === $store->open_calls && $ref === $resolver->last_ref, 'Success must resolve once before one blob read.' );
local_private_delivery_assert( local_private_delivery_asset_ref() === $store->last_ref, 'Only the resolver-owned nested blob reference may reach the store.' );
$decision_json = Free_Library_Source_Canonical_JSON::encode( $decision );
local_private_delivery_assert(
	array(
		'schema_version'                     => 1,
		'operation'                          => 'content.read',
		'subject_kind'                       => 'item',
		'subject_id'                         => 41,
		'asset_binding_fingerprint'          => str_repeat( 'a', 64 ),
		'source_configuration_generation'    => null,
		'authorization_decision_fingerprint' => $decision_json['fingerprint'],
		'request_id'                         => 'delivery-request-41',
		'range'                              => null,
		'issued_at'                          => '2026-08-25 18:00:01',
	) === $store->last_context,
	'The delivery-owned context must bind the resolved item, binding, operation, and exact in-memory decision fingerprint.'
);
fclose( $result['delivery_handle'] );

$resolver_calls = $resolver->calls;
foreach ( array(
	array( array(), $request, $decision ),
	array( $ref + array( 'asset_ref' => array() ), $request, $decision ),
	array(
		$ref,
		array_merge(
			$request,
			array(
				'range' => array(
					'start' => 0,
					'end'   => 1,
				),
			)
		),
		$decision,
	),
	array( $ref, array_merge( $request, array( 'response_preference' => 'signed_url' ) ), $decision ),
	array( $ref, $request, array_merge( $decision, array( 'extra' => true ) ) ),
) as $invalid ) {
	$failed = $service->deliver( $invalid[0], $invalid[1], $invalid[2] );
	local_private_delivery_assert( 'failed' === $failed['state'] && 'invalid_request' === $failed['reason_code'], 'Malformed outer inputs must fail finitely.' );
}
local_private_delivery_assert( $resolver_calls === $resolver->calls, 'Malformed outer inputs and unsupported strategies must fail before resolution.' );

foreach ( array(
	'allowed'   => false,
	'authority' => 'other_authority',
	'operation' => 'content.download',
) as $field => $value ) {
	$changed           = $decision;
	$changed[ $field ] = $value;
	$before_resolve    = $resolver->calls;
	$before_open       = $store->open_calls;
	$failed            = $service->deliver( $ref, $request, $changed );
	local_private_delivery_assert( 'denied' === $failed['state'] && 'forbidden' === $failed['reason_code'], 'A structurally valid mismatched policy decision must be denied.' );
	local_private_delivery_assert( $before_resolve + 1 === $resolver->calls && $before_open === $store->open_calls, 'Policy matching must happen after resolution but before blob access.' );
}
$wrong_subject                  = $decision;
$wrong_subject['subject']['id'] = 42;
$before_open                    = $store->open_calls;
local_private_delivery_assert( 'denied' === $service->deliver( $ref, $request, $wrong_subject )['state'] && $before_open === $store->open_calls, 'A decision for another item must not open bytes.' );

$tilde_handle = fopen( 'php://temp', 'w+b' );
$store->result = local_private_delivery_read_result( $tilde_handle );
$store->result['media_type'] = 'application/x~example';
$tilde_result = $service->deliver( $ref, $request, $decision );
local_private_delivery_assert( 'ok' === $tilde_result['state'] && 'application/x~example' === $tilde_result['media_type'], 'Store and delivery must share the bounded RFC token media-type grammar.' );
fclose( $tilde_result['delivery_handle'] );

$resolver_failure = $resolver->result;
$resolver->result = array(
	'schema_version' => 1,
	'operation'      => 'resolve',
	'state'          => 'conflict',
	'reason_code'    => 'stale_generation',
	'binding'        => null,
);
$before_open      = $store->open_calls;
$failed           = $service->deliver( $ref, $request, $decision );
local_private_delivery_assert( 'conflict' === $failed['state'] && 'stale_generation' === $failed['reason_code'] && $before_open === $store->open_calls, 'Finite resolver failures must pass through without blob access.' );
$resolver->throw = true;
$failed          = $service->deliver( $ref, $request, $decision );
local_private_delivery_assert( 'unavailable' === $failed['state'] && 'transient_failure' === $failed['reason_code'], 'Resolver exceptions must fail unavailable without detail.' );
$resolver->throw  = false;
$resolver->result = $resolver_failure;

foreach ( array(
	array( 'asset_kind', 'source_object' ),
	array( 'resolver_authority', 'other_resolver' ),
) as $mutation ) {
	$changed                            = local_private_delivery_resolution( $ref );
	$changed['binding'][ $mutation[0] ] = $mutation[1];
	$resolver->result                   = $changed;
	$before_open                        = $store->open_calls;
	$failed                             = $service->deliver( $ref, $request, $decision );
	local_private_delivery_assert( 'failed' === $failed['state'] && $before_open === $store->open_calls, 'Non-authoritative or unsupported bindings must fail before blob access.' );
}
$changed                                       = local_private_delivery_resolution( $ref );
$changed['binding']['asset_ref']['store_kind'] = 's3';
$resolver->result                              = $changed;
$before_open                                   = $store->open_calls;
local_private_delivery_assert( 'failed' === $service->deliver( $ref, $request, $decision )['state'] && $before_open === $store->open_calls, 'Unknown stores must fail before blob access.' );
$changed = local_private_delivery_resolution( $ref );
$changed['binding']['asset_ref']['lifecycle_state'] = 'pending';
$resolver->result                                   = $changed;
local_private_delivery_assert( 'failed' === $service->deliver( $ref, $request, $decision )['state'], 'Pending blobs must not be delivered.' );
$resolver->result = local_private_delivery_resolution( $ref );

$store->throw = true;
$failed       = $service->deliver( $ref, $request, $decision );
local_private_delivery_assert( 'unavailable' === $failed['state'] && 'transient_failure' === $failed['reason_code'], 'Blob exceptions must fail unavailable without detail.' );
$store->throw = false;

$bad_handle                        = fopen( 'php://temp', 'w+b' );
$store->result                     = local_private_delivery_read_result( $bad_handle );
$store->result['etag_fingerprint'] = str_repeat( 'c', 64 );
$failed                            = $service->deliver( $ref, $request, $decision );
local_private_delivery_assert( 'failed' === $failed['state'] && ! is_resource( $bad_handle ), 'A malformed store success must close its unexpected handle.' );

$store->result = array(
	'schema_version'   => 1,
	'state'            => 'unavailable',
	'read_handle'      => null,
	'media_type'       => null,
	'size_bytes'       => null,
	'etag_fingerprint' => null,
	'reason_code'      => 'not_ready',
);
$failed        = $service->deliver( $ref, $request, $decision );
local_private_delivery_assert( 'unavailable' === $failed['state'] && 'not_ready' === $failed['reason_code'], 'Finite blob failures must pass through.' );

$source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-local-private-delivery-service.php' );
local_private_delivery_assert( false !== $source, 'The delivery source must be inspectable.' );
foreach ( array( 'Free_Library_Policy_Service', 'get_option', 'update_option', '$wpdb', 'register_rest_route', 'add_action', 'add_filter', 'Free_Library_Local_Storage', 'wp_remote_', 'file_put_contents', 'unlink(', 'signed_url', 'internal_redirect' ) as $forbidden ) {
	local_private_delivery_assert( false === stripos( $source, $forbidden ), "Detached delivery must not contain {$forbidden}." );
}

fwrite( STDOUT, "Local private delivery service tests passed.\n" );
