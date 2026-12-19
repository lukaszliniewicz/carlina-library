<?php
/**
 * Focused regression coverage for the server-only managed blob-store registry.
 */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

require_once dirname( __DIR__ ) . '/free-library/includes/core/interface-free-library-blob-store.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-blob-store-registry.php';

function blob_store_registry_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function blob_store_registry_same( $expected, $actual, string $message ): void {
	blob_store_registry_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

final class Blob_Store_Registry_Test_Store implements Free_Library_Blob_Store {
	/** @var callable */
	private $descriptor_factory;

	public $descriptor_calls = 0;
	public $operation_calls = array(
		'put'          => 0,
		'stat'         => 0,
		'open_read'    => 0,
		'request_delete' => 0,
	);

	public function __construct( callable $descriptor_factory ) {
		$this->descriptor_factory = $descriptor_factory;
	}

	public function descriptor(): array {
		++$this->descriptor_calls;
		return call_user_func( $this->descriptor_factory );
	}

	public function put( array $blob_put_request ): array {
		++$this->operation_calls['put'];
		return array();
	}

	public function stat( array $managed_blob_ref ): array {
		++$this->operation_calls['stat'];
		return array();
	}

	public function open_read( array $managed_blob_ref, array $delivery_access_context ): array {
		++$this->operation_calls['open_read'];
		return array();
	}

	public function request_delete( array $managed_blob_ref, array $reference_audit ): array {
		++$this->operation_calls['request_delete'];
		return array();
	}
}

function blob_store_registry_descriptor( array $overrides = array() ): array {
	$descriptor = array(
		'schema_version' => 1,
		'store_id'       => 'primary_store',
		'store_kind'     => 'local_private',
		'label'          => 'Primary managed library',
		'capabilities'   => array(
			'schema_version' => 1,
			'values'         => array( 'put', 'stat', 'read' ),
		),
		'readiness'      => array(
			'schema_version'          => 1,
			'state'                   => 'ready',
			'reason_code'             => 'accepted',
			'configuration_generation' => null,
			'checked_at'              => '2026-08-28 12:00:00',
		),
	);
	foreach ( $overrides as $key => $value ) {
		$descriptor[ $key ] = $value;
	}
	return $descriptor;
}

function blob_store_registry_rejected( Free_Library_Blob_Store_Registry $registry, $alias, string $reason, string $message ): void {
	$result = $registry->resolve( $alias );
	blob_store_registry_same( 'rejected', $result['state'] ?? null, $message . ' state' );
	blob_store_registry_same( $reason, $result['reason'] ?? null, $message . ' reason' );
}

$class = 'Free_Library_Blob_Store_Registry';
$reflection = new ReflectionClass( $class );
blob_store_registry_assert( $reflection->isFinal(), 'blob-store registry is final' );

$valid_store = new Blob_Store_Registry_Test_Store(
	static function (): array {
		return blob_store_registry_descriptor();
	}
);
$registry = new $class( array( 'primary_library' => $valid_store ) );
blob_store_registry_same( 0, $valid_store->descriptor_calls, 'constructor does not inspect a store descriptor' );

$accepted = $registry->resolve( 'primary_library' );
blob_store_registry_same(
	array( 'state', 'reason', 'store', 'alias', 'store_kind', 'identity_fingerprint', 'store_ref_fingerprint' ),
	array_keys( $accepted ),
	'accepted registry result has an exact server-only key order'
);
blob_store_registry_same( 'accepted', $accepted['state'], 'accepted registry result state is explicit' );
blob_store_registry_same( 'accepted', $accepted['reason'], 'accepted registry result reason is explicit' );
blob_store_registry_same( $valid_store, $accepted['store'], 'accepted result carries the composed store object' );
blob_store_registry_same( 'primary_library', $accepted['alias'], 'accepted result carries the requested alias' );
blob_store_registry_same( 'local_private', $accepted['store_kind'], 'accepted result carries the validated store kind' );
blob_store_registry_assert( is_string( $accepted['identity_fingerprint'] ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $accepted['identity_fingerprint'] ), 'accepted result carries a lowercase identity fingerprint' );
blob_store_registry_same( hash( 'sha256', 'primary_store' ), $accepted['store_ref_fingerprint'], 'accepted result carries the exact managed-blob store relationship fingerprint' );
blob_store_registry_assert( ! array_key_exists( 'store_id', $accepted ) && ! array_key_exists( 'label', $accepted ), 'accepted result does not expose raw store identity or label fields' );
$accepted_metadata = $accepted;
unset( $accepted_metadata['store'] );
blob_store_registry_assert( false === strpos( serialize( $accepted_metadata ), 'primary_store' ) && false === strpos( serialize( $accepted_metadata ), 'Primary managed library' ), 'redacted registry metadata does not contain raw store identity or label' );

$identity_material = array(
	'domain'     => $class::IDENTITY_DOMAIN,
	'alias'      => 'primary_library',
	'store_kind' => 'local_private',
	'store_id'   => 'primary_store',
);
$identity_encoded = Free_Library_Source_Canonical_JSON::encode( $identity_material );
blob_store_registry_same( 'accepted', $identity_encoded['state'], 'independent identity material is canonical JSON' );
blob_store_registry_same( $identity_encoded['fingerprint'], $accepted['identity_fingerprint'], 'identity fingerprint equals independent canonical recomputation' );
blob_store_registry_same( $accepted['identity_fingerprint'], $registry->resolve( 'primary_library' )['identity_fingerprint'], 'identity fingerprint is stable across exact resolution' );
blob_store_registry_same( $accepted['store_ref_fingerprint'], $registry->resolve( 'primary_library' )['store_ref_fingerprint'], 'store relationship fingerprint is stable across exact resolution' );

$alias_store = new Blob_Store_Registry_Test_Store( static function (): array { return blob_store_registry_descriptor(); } );
$alias_result = ( new $class( array( 'secondary_library' => $alias_store ) ) )->resolve( 'secondary_library' );
blob_store_registry_assert( $accepted['identity_fingerprint'] !== $alias_result['identity_fingerprint'], 'alias changes the identity fingerprint' );
blob_store_registry_same( $accepted['store_ref_fingerprint'], $alias_result['store_ref_fingerprint'], 'alias does not change the underlying store relationship fingerprint' );

$different_id_store = new Blob_Store_Registry_Test_Store(
	static function (): array {
		return blob_store_registry_descriptor( array( 'store_id' => 'secondary_store' ) );
	}
);
$different_id_result = ( new $class( array( 'primary_library' => $different_id_store ) ) )->resolve( 'primary_library' );
blob_store_registry_assert( $accepted['identity_fingerprint'] !== $different_id_result['identity_fingerprint'], 'store_id changes the identity fingerprint' );
blob_store_registry_assert( $accepted['store_ref_fingerprint'] !== $different_id_result['store_ref_fingerprint'], 'store_id changes the managed-blob relationship fingerprint' );
$different_kind_material = $identity_material;
$different_kind_material['store_kind'] = 's3';
$different_kind_encoded = Free_Library_Source_Canonical_JSON::encode( $different_kind_material );
blob_store_registry_assert( $different_kind_encoded['fingerprint'] !== $identity_encoded['fingerprint'], 'store kind participates in identity derivation' );

blob_store_registry_rejected( $registry, 'missing_library', 'store_not_registered', 'unknown alias is rejected' );
foreach ( array( '', '1library', 'Primary_library', 'primary-library', 'primary.library', 'a' . str_repeat( '_', 64 ), null, 1 ) as $alias ) {
	blob_store_registry_rejected( $registry, $alias, 'invalid_alias', 'malformed alias is rejected' );
}

$malformed_descriptors = array(
	'schema_version' => blob_store_registry_descriptor( array( 'schema_version' => '1' ) ),
	'store_id'       => blob_store_registry_descriptor( array( 'store_id' => '1primary' ) ),
	'kind'           => blob_store_registry_descriptor( array( 'store_kind' => 's3' ) ),
	'label_empty'    => blob_store_registry_descriptor( array( 'label' => '' ) ),
	'label_control'  => blob_store_registry_descriptor( array( 'label' => "bad\nlabel" ) ),
	'capabilities'   => blob_store_registry_descriptor( array( 'capabilities' => array( 'schema_version' => 1, 'values' => array( 'read', 'stat', 'put' ) ) ) ),
	'readiness_state' => blob_store_registry_descriptor( array( 'readiness' => array( 'schema_version' => 1, 'state' => 'unavailable', 'reason_code' => 'not_ready', 'configuration_generation' => null, 'checked_at' => '2026-08-28 12:00:00' ) ) ),
	'readiness_generation' => blob_store_registry_descriptor( array( 'readiness' => array( 'schema_version' => 1, 'state' => 'ready', 'reason_code' => 'accepted', 'configuration_generation' => 2, 'checked_at' => '2026-08-28 12:00:00' ) ) ),
	'readiness_time' => blob_store_registry_descriptor( array( 'readiness' => array( 'schema_version' => 1, 'state' => 'ready', 'reason_code' => 'accepted', 'configuration_generation' => null, 'checked_at' => '' ) ) ),
);
foreach ( $malformed_descriptors as $name => $descriptor ) {
	$store = new Blob_Store_Registry_Test_Store( static function () use ( $descriptor ): array { return $descriptor; } );
	blob_store_registry_rejected( new $class( array( 'primary_library' => $store ) ), 'primary_library', 'malformed_descriptor', "{$name} descriptor is rejected" );
}
$reordered_descriptor = array(
	'store_id'       => 'primary_store',
	'schema_version' => 1,
	'store_kind'     => 'local_private',
	'label'          => 'Primary managed library',
	'capabilities'   => blob_store_registry_descriptor()['capabilities'],
	'readiness'      => blob_store_registry_descriptor()['readiness'],
);
$reordered_store = new Blob_Store_Registry_Test_Store( static function () use ( $reordered_descriptor ): array { return $reordered_descriptor; } );
blob_store_registry_rejected( new $class( array( 'primary_library' => $reordered_store ) ), 'primary_library', 'malformed_descriptor', 'reordered descriptor fields are rejected' );
$extra_descriptor = blob_store_registry_descriptor();
$extra_descriptor['unexpected'] = true;
$extra_store = new Blob_Store_Registry_Test_Store( static function () use ( $extra_descriptor ): array { return $extra_descriptor; } );
blob_store_registry_rejected( new $class( array( 'primary_library' => $extra_store ) ), 'primary_library', 'malformed_descriptor', 'unknown descriptor fields are rejected' );

$throwing_store = new Blob_Store_Registry_Test_Store(
	static function (): array {
		throw new RuntimeException( 'descriptor provider unavailable' );
	}
);
blob_store_registry_rejected( new $class( array( 'primary_library' => $throwing_store ) ), 'primary_library', 'descriptor_failed', 'throwing descriptor fails closed' );
$type_error_store = new Blob_Store_Registry_Test_Store(
	static function (): array {
		return 'not-an-array';
	}
);
blob_store_registry_rejected( new $class( array( 'primary_library' => $type_error_store ) ), 'primary_library', 'descriptor_failed', 'descriptor type failure fails closed' );

foreach ( array( '', '1store', 'a' . str_repeat( 'x', 63 ), 'Store', 'store.id', 'store/id' ) as $alias ) {
	$factory = static function (): array { return blob_store_registry_descriptor(); };
	$store = new Blob_Store_Registry_Test_Store( $factory );
	$valid = ( 'a' . str_repeat( 'x', 63 ) === $alias );
	try {
		new $class( array( $alias => $store ) );
		blob_store_registry_assert( $valid, "constructor rejects invalid alias {$alias}" );
	} catch ( InvalidArgumentException $exception ) {
		blob_store_registry_assert( ! $valid, "constructor accepts valid alias {$alias}" );
	}
}
$not_a_store_rejected = false;
try {
	new $class( array( 'primary_library' => new stdClass() ) );
} catch ( InvalidArgumentException $exception ) {
	$not_a_store_rejected = true;
}
blob_store_registry_assert( $not_a_store_rejected, 'constructor rejects values that do not implement the blob-store interface' );

foreach ( array( 'schema_version', 'store_id', 'store_kind', 'label', 'capabilities', 'readiness' ) as $field ) {
	$descriptor = blob_store_registry_descriptor();
	unset( $descriptor[ $field ] );
	$store = new Blob_Store_Registry_Test_Store( static function () use ( $descriptor ): array { return $descriptor; } );
	blob_store_registry_rejected( new $class( array( 'primary_library' => $store ) ), 'primary_library', 'malformed_descriptor', "missing {$field} is rejected" );
}

foreach ( $valid_store->operation_calls as $operation => $calls ) {
	blob_store_registry_same( 0, $calls, "registry never calls blob-store {$operation}" );
}

fwrite( STDOUT, "Blob store registry tests passed.\n" );
