<?php
/** Focused regression coverage for the read-only binding resolver. */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
define( 'ARRAY_A', 'ARRAY_A' );

final class Catalogue_Asset_Resolver_Fake_WPDB {
	public $prefix        = 'wp_';
	public $last_error    = '';
	public $row           = null;
	public $direct_row    = null;
	public $prepare_count = 0;
	public $read_count    = 0;
	public $queries       = array();
	public $throw_on_read = false;

	public function prepare( $query, ...$args ) {
		++$this->prepare_count;
		$this->queries[] = array(
			'query' => $query,
			'args'  => $args,
		);
		return $query;
	}

	public function get_row( $query, $output ) {
		++$this->read_count;
		if ( $this->throw_on_read ) {
			throw new RuntimeException( 'synthetic database failure' );
		}
		return false !== strpos( $query, 'direct_source_proof' ) ? $this->direct_row : $this->row;
	}
}

function catalogue_asset_resolver_assert( $condition, $message ) {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function catalogue_asset_resolver_uuid( $hex ) {
	return substr( $hex, 0, 8 ) . '-' . substr( $hex, 8, 4 ) . '-4' . substr( $hex, 13, 3 ) . '-8' . substr( $hex, 17, 3 ) . '-' . substr( $hex, 20, 12 );
}

function catalogue_asset_resolver_hash( array $map ) {
	$encoded = Free_Library_Source_Canonical_JSON::encode( $map );
	catalogue_asset_resolver_assert( 'accepted' === $encoded['state'], 'Synthetic binding map must be canonical.' );
	return $encoded['fingerprint'];
}

function catalogue_asset_resolver_binding_map( array $row ) {
	return array(
		'schema_version'                  => 1,
		'binding_id'                      => $row['binding_id'],
		'binding_revision'                => (int) $row['binding_revision'],
		'item_id'                         => (int) $row['binding_item_id'],
		'item_version_id'                 => (int) $row['binding_item_version_id'],
		'asset_kind'                      => $row['binding_asset_kind'],
		'source_object_id'                => $row['binding_source_object_id'],
		'managed_blob_id'                 => $row['binding_managed_blob_id'],
		'source_configuration_generation' => null === $row['binding_generation'] ? null : (int) $row['binding_generation'],
		'state'                           => $row['binding_state'],
	);
}

function catalogue_asset_resolver_ref_for_row( array &$row ) {
	$row['binding_fingerprint'] = catalogue_asset_resolver_hash( catalogue_asset_resolver_binding_map( $row ) );
	return array(
		'schema_version'      => 1,
		'binding_id'          => $row['binding_id'],
		'binding_revision'    => (int) $row['binding_revision'],
		'binding_fingerprint' => $row['binding_fingerprint'],
	);
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-catalogue-asset-resolver.php';

$wpdb            = new Catalogue_Asset_Resolver_Fake_WPDB();
$GLOBALS['wpdb'] = $wpdb;
$binding_id      = catalogue_asset_resolver_uuid( '11111111111141118111111111111111' );
$source_id       = catalogue_asset_resolver_uuid( '22222222222241118222222222222222' );
$object_id       = catalogue_asset_resolver_uuid( '33333333333341118333333333333333' );
$blob_id         = catalogue_asset_resolver_uuid( '44444444444441118444444444444444' );
$payload         = Free_Library_Source_Canonical_JSON::encode( array( 'root_ref' => 'opaque-root' ) );
$clock           = static function (): string {
	return '2026-08-25 16:00:00';
};
$ready           = static function (): array {
	return array(
		'schema_version' => 12,
		'status'         => 'verified',
		'verified'       => true,
	);
};
$resolver        = new Free_Library_Catalogue_Asset_Resolver( $clock, $ready );

$map             = array(
	'schema_version'                  => 1,
	'binding_id'                      => $binding_id,
	'binding_revision'                => 3,
	'item_id'                         => 41,
	'item_version_id'                 => 410,
	'asset_kind'                      => 'source_object',
	'source_object_id'                => $object_id,
	'managed_blob_id'                 => null,
	'source_configuration_generation' => 7,
	'state'                           => 'active',
);
$row             = array(
	'binding_id'                 => $binding_id,
	'binding_item_id'            => 41,
	'binding_item_version_id'    => 410,
	'binding_asset_kind'         => 'source_object',
	'binding_source_object_id'   => $object_id,
	'binding_managed_blob_id'    => null,
	'binding_generation'         => 7,
	'binding_revision'           => 3,
	'binding_fingerprint'        => catalogue_asset_resolver_hash( $map ),
	'binding_state'              => 'active',
	'item_version_id'            => 410,
	'version_item_id'            => 41,
	'item_id'                    => 41,
	'object_id'                  => $object_id,
	'object_source_numeric_id'   => 9,
	'object_generation'          => 7,
	'identity_kind'              => 'source_locator',
	'identity_fingerprint'       => str_repeat( 'a', 64 ),
	'locator_ref'                => 'loc_v1_object',
	'locator_fingerprint'        => str_repeat( 'b', 64 ),
	'observation_revision'       => 2,
	'observation_state'          => 'available',
	'source_numeric_id'          => 9,
	'source_id'                  => $source_id,
	'source_type'                => 'local_mount',
	'enabled'                    => 1,
	'configuration_ref'          => 'cfg_v1_config',
	'configuration_generation'   => 7,
	'readiness_state'            => 'ready',
	'config_ref'                 => 'cfg_v1_config',
	'config_source_id'           => $source_id,
	'config_source_type'         => 'local_mount',
	'config_schema_version'      => 1,
	'config_generation'          => 7,
	'config_payload'             => $payload['payload'],
	'config_payload_fingerprint' => $payload['fingerprint'],
	'blob_id'                    => null,
	'store_kind'                 => null,
	'integrity_algorithm'        => null,
	'integrity_fingerprint'      => null,
	'lifecycle_state'            => null,
);
$ref             = array(
	'schema_version'      => 1,
	'binding_id'          => $binding_id,
	'binding_revision'    => 3,
	'binding_fingerprint' => $row['binding_fingerprint'],
);
$wpdb->row       = $row;
$reads_before    = $wpdb->read_count;
$prepares_before = $wpdb->prepare_count;
$result          = $resolver->resolve( $ref );
catalogue_asset_resolver_assert( array( 'schema_version', 'operation', 'state', 'reason_code', 'binding' ) === array_keys( $result ), 'Result keys must be exact.' );
catalogue_asset_resolver_assert( 'ok' === $result['state'] && 'accepted' === $result['reason_code'], 'Source object success must resolve.' );
catalogue_asset_resolver_assert( 1 === $wpdb->read_count - $reads_before && 1 === $wpdb->prepare_count - $prepares_before, 'A resolution must use one prepared snapshot query.' );
catalogue_asset_resolver_assert( array( 'schema_version', 'binding_id', 'binding_revision', 'binding_fingerprint', 'subject_kind', 'subject_id', 'asset_kind', 'asset_ref', 'resolver_authority', 'resolved_at' ) === array_keys( $result['binding'] ), 'Resolved binding keys must be exact.' );
catalogue_asset_resolver_assert( array( 'schema_version', 'source_id', 'source_configuration_generation', 'identity_kind', 'identity_fingerprint', 'locator_ref', 'locator_fingerprint', 'observation_revision' ) === array_keys( $result['binding']['asset_ref'] ), 'Source-object reference keys must be exact.' );
catalogue_asset_resolver_assert( $source_id === $result['binding']['asset_ref']['source_id'], 'Success must emit source UUID, not internal numeric ID.' );
catalogue_asset_resolver_assert( 'canonical_catalogue_asset_binding' === $result['binding']['resolver_authority'] && '2026-08-25 16:00:00' === $result['binding']['resolved_at'], 'Success must carry exact authority and UTC resolution time.' );
catalogue_asset_resolver_assert( false === strpos( serialize( $result ), 'opaque-root' ) && 'loc_v1_object' === $result['binding']['asset_ref']['locator_ref'], 'Success must omit configuration payload while retaining the exact source reference envelope.' );

$blob_map                                    = $map;
$blob_map['asset_kind']                      = 'managed_blob';
$blob_map['source_object_id']                = null;
$blob_map['managed_blob_id']                 = $blob_id;
$blob_map['source_configuration_generation'] = null;
$blob_row                                    = $row;
foreach ( array( 'object_id', 'object_source_numeric_id', 'object_generation', 'identity_kind', 'identity_fingerprint', 'locator_ref', 'locator_fingerprint', 'observation_revision', 'observation_state', 'source_numeric_id', 'source_id', 'source_type', 'enabled', 'configuration_ref', 'configuration_generation', 'readiness_state', 'config_ref', 'config_source_id', 'config_source_type', 'config_schema_version', 'config_generation', 'config_payload', 'config_payload_fingerprint' ) as $field ) {
	$blob_row[ $field ] = null;
}
$blob_row['binding_asset_kind']       = 'managed_blob';
$blob_row['binding_source_object_id'] = null;
$blob_row['binding_managed_blob_id']  = $blob_id;
$blob_row['binding_generation']       = null;
$blob_row['binding_fingerprint']      = catalogue_asset_resolver_hash( $blob_map );
$blob_row['blob_id']                  = $blob_id;
$blob_row['store_kind']               = 's3';
$blob_row['integrity_algorithm']      = 'sha256';
$blob_row['integrity_fingerprint']    = str_repeat( 'c', 64 );
$blob_row['lifecycle_state']          = 'available';
$blob_ref                             = $ref;
$blob_ref['binding_fingerprint']      = $blob_row['binding_fingerprint'];
$wpdb->row                            = $blob_row;
$reads_before                         = $wpdb->read_count;
$prepares_before                      = $wpdb->prepare_count;
$blob_result                          = $resolver->resolve( $blob_ref );
catalogue_asset_resolver_assert( 'ok' === $blob_result['state'] && 'managed_blob' === $blob_result['binding']['asset_kind'], 'Managed blob success must resolve.' );
catalogue_asset_resolver_assert( 1 === $wpdb->read_count - $reads_before && 1 === $wpdb->prepare_count - $prepares_before, 'Managed-blob resolution must use one prepared snapshot query.' );
catalogue_asset_resolver_assert( array( 'schema_version', 'blob_id', 'store_kind', 'integrity', 'lifecycle_state' ) === array_keys( $blob_result['binding']['asset_ref'] ), 'Blob reference keys must be exact.' );

$assert_failure     = static function ( $value, $state, $reason, $message ): void {
	catalogue_asset_resolver_assert( $state === $value['state'] && $reason === $value['reason_code'] && null === $value['binding'], $message );
};
$spliced            = $ref;
$spliced['item_id'] = 41;
$reads_before       = $wpdb->read_count;
$assert_failure( $resolver->resolve( $spliced ), 'failed', 'invalid_request', 'Caller-spliced fields must be rejected.' );
catalogue_asset_resolver_assert( $reads_before === $wpdb->read_count, 'Invalid caller input must not reach the database.' );
$stale                     = $ref;
$stale['binding_revision'] = 4;
$assert_failure( $resolver->resolve( $stale ), 'conflict', 'conflict', 'Caller revision drift must conflict.' );
$stale                        = $ref;
$stale['binding_fingerprint'] = str_repeat( 'd', 64 );
$assert_failure( $resolver->resolve( $stale ), 'conflict', 'conflict', 'Caller fingerprint drift must conflict.' );

$corrupted                            = $row;
$corrupted['binding_fingerprint']     = str_repeat( 'e', 64 );
$corrupted_ref                        = $ref;
$corrupted_ref['binding_fingerprint'] = $corrupted['binding_fingerprint'];
$wpdb->row                            = $corrupted;
$assert_failure( $resolver->resolve( $corrupted_ref ), 'failed', 'permanent_failure', 'A stored fingerprint that does not match authoritative fields must fail.' );

foreach ( array(
	'quarantined' => array( 'failed', 'quarantined' ),
	'disabled'    => array( 'failed', 'permanent_failure' ),
) as $state => $expected ) {
	$changed                  = $row;
	$changed['binding_state'] = $state;
	$changed_ref              = catalogue_asset_resolver_ref_for_row( $changed );
	$wpdb->row                = $changed;
	$assert_failure( $resolver->resolve( $changed_ref ), $expected[0], $expected[1], 'A finite inactive binding must fail closed after exact fingerprint proof.' );
}

foreach ( array( 'item_version_id', 'item_id', 'version_item_id' ) as $missing_relation ) {
	$changed                      = $row;
	$changed[ $missing_relation ] = null;
	$wpdb->row                    = $changed;
	$assert_failure( $resolver->resolve( $ref ), 'failed', 'not_found', 'A missing item/version relation must be not_found.' );
}
$changed                    = $row;
$changed['version_item_id'] = 99;
$wpdb->row                  = $changed;
$assert_failure( $resolver->resolve( $ref ), 'failed', 'permanent_failure', 'A wrong item/version association must fail permanently.' );

$changed                            = $row;
$changed['binding_managed_blob_id'] = $blob_id;
$changed_ref                        = catalogue_asset_resolver_ref_for_row( $changed );
$wpdb->row                          = $changed;
$assert_failure( $resolver->resolve( $changed_ref ), 'failed', 'permanent_failure', 'A double-target binding must fail closed.' );
$changed                             = $row;
$changed['binding_source_object_id'] = null;
$changed_ref                         = catalogue_asset_resolver_ref_for_row( $changed );
$wpdb->row                           = $changed;
$assert_failure( $resolver->resolve( $changed_ref ), 'failed', 'permanent_failure', 'A targetless binding must fail closed.' );

$source_join_fields   = array( 'source_numeric_id', 'source_id', 'source_type', 'enabled', 'configuration_ref', 'configuration_generation', 'readiness_state', 'config_ref', 'config_source_id', 'config_source_type', 'config_schema_version', 'config_generation', 'config_payload', 'config_payload_fingerprint' );
$config_join_fields   = array( 'config_ref', 'config_source_id', 'config_source_type', 'config_schema_version', 'config_generation', 'config_payload', 'config_payload_fingerprint' );
$changed              = $row;
$changed['object_id'] = null;
$wpdb->row            = $changed;
$assert_failure( $resolver->resolve( $ref ), 'failed', 'not_found', 'A missing source object must be not_found.' );
$changed = $row;
foreach ( $source_join_fields as $field ) {
	$changed[ $field ] = null;
}
$wpdb->row = $changed;
$assert_failure( $resolver->resolve( $ref ), 'failed', 'not_found', 'A missing owning source must be not_found.' );
$changed = $row;
foreach ( $config_join_fields as $field ) {
	$changed[ $field ] = null;
}
$wpdb->row = $changed;
$assert_failure( $resolver->resolve( $ref ), 'failed', 'not_found', 'A missing current configuration row must be not_found.' );

foreach ( array( 'object_generation', 'configuration_generation', 'config_generation' ) as $generation_field ) {
	$changed                      = $row;
	$changed[ $generation_field ] = 8;
	$wpdb->row                    = $changed;
	$assert_failure( $resolver->resolve( $ref ), 'conflict', 'stale_generation', 'Source-generation drift must return the finite stale-generation conflict.' );
}
$changed                       = $row;
$changed['binding_generation'] = 8;
$changed_ref                   = catalogue_asset_resolver_ref_for_row( $changed );
$wpdb->row                     = $changed;
$assert_failure( $resolver->resolve( $changed_ref ), 'conflict', 'stale_generation', 'Binding-generation drift must return the finite stale-generation conflict.' );

foreach ( array(
	'observation_state' => array( 'quarantined', 'failed', 'quarantined' ),
	'readiness_state'   => array( 'quarantined', 'failed', 'quarantined' ),
) as $field => $mutation ) {
	$changed           = $row;
	$changed[ $field ] = $mutation[0];
	$wpdb->row         = $changed;
	$assert_failure( $resolver->resolve( $ref ), $mutation[1], $mutation[2], 'Quarantined source metadata must remain quarantined.' );
}
foreach ( array( 'unavailable', 'disabled', 'incompatible' ) as $readiness_state ) {
	$changed                    = $row;
	$changed['readiness_state'] = $readiness_state;
	$wpdb->row                  = $changed;
	$assert_failure( $resolver->resolve( $ref ), 'unavailable', 'not_ready', 'An unready source must remain unavailable.' );
}
$changed            = $row;
$changed['enabled'] = 0;
$wpdb->row          = $changed;
$assert_failure( $resolver->resolve( $ref ), 'unavailable', 'not_ready', 'A disabled source must be unavailable.' );
$changed                      = $row;
$changed['observation_state'] = 'unavailable';
$wpdb->row                    = $changed;
$assert_failure( $resolver->resolve( $ref ), 'unavailable', 'not_ready', 'An unavailable observation must remain unavailable.' );

foreach ( array(
	'pending'     => array( 'unavailable', 'not_ready' ),
	'quarantined' => array( 'failed', 'quarantined' ),
	'deleting'    => array( 'failed', 'permanent_failure' ),
	'deleted'     => array( 'failed', 'permanent_failure' ),
) as $state => $expected ) {
	$changed                    = $blob_row;
	$changed['lifecycle_state'] = $state;
	$wpdb->row                  = $changed;
	$assert_failure( $resolver->resolve( $blob_ref ), $expected[0], $expected[1], 'Managed blob lifecycle must fail closed.' );
}
$changed            = $blob_row;
$changed['blob_id'] = null;
$wpdb->row          = $changed;
$assert_failure( $resolver->resolve( $blob_ref ), 'failed', 'not_found', 'A missing managed blob must be not_found.' );
$changed                       = $blob_row;
$changed['binding_generation'] = 1;
$changed_ref                   = catalogue_asset_resolver_ref_for_row( $changed );
$wpdb->row                     = $changed;
$assert_failure( $resolver->resolve( $changed_ref ), 'failed', 'permanent_failure', 'A managed-blob binding must not carry source generation.' );

$wpdb->row = null;
$assert_failure( $resolver->resolve( $ref ), 'failed', 'not_found', 'Clean absence must be not_found.' );
$wpdb->row = array( 'malformed' => true );
$assert_failure( $resolver->resolve( $ref ), 'failed', 'permanent_failure', 'Malformed rows must fail closed.' );
$wpdb->throw_on_read = true;
$assert_failure( $resolver->resolve( $ref ), 'unavailable', 'transient_failure', 'Database exceptions must be unavailable.' );
$wpdb->throw_on_read = false;
$wpdb->last_error    = 'synthetic database uncertainty';
$wpdb->row           = $row;
$assert_failure( $resolver->resolve( $ref ), 'unavailable', 'transient_failure', 'Database error state must be unavailable.' );
$wpdb->last_error = '';
$not_ready        = new Free_Library_Catalogue_Asset_Resolver(
	$clock,
	static function (): array {
		return array(
		'schema_version' => 12,
			'status'         => 'not_ready',
		);
	}
);
$reads_before     = $wpdb->read_count;
$assert_failure( $not_ready->resolve( $ref ), 'unavailable', 'not_ready', 'Unready schema must fail closed.' );
catalogue_asset_resolver_assert( $reads_before === $wpdb->read_count, 'An unready schema must not reach the resolver query.' );
$clock_failure = new Free_Library_Catalogue_Asset_Resolver(
	static function (): string {
		throw new RuntimeException( 'clock unavailable' );
	},
	$ready
);
$wpdb->row     = $row;
$assert_failure( $clock_failure->resolve( $ref ), 'unavailable', 'transient_failure', 'Clock failure must not emit a binding.' );

$admission = Free_Library_Direct_Source_Admission_Contract::materialize_admission(
	array(
		'schema_version' => 1,
		'source_uuid' => $source_id,
		'source_type' => 'local_mount',
		'source_configuration_generation' => 7,
		'ownership_model' => 'externally_owned',
		'retention_responsibility' => 'operator_retained',
		'read_only' => true,
		'direct_delivery' => true,
		'library_delete_authority' => false,
	)
);
catalogue_asset_resolver_assert( is_array( $admission ), 'Direct fixture requires one canonical admission.' );
$proof_material = array(
	'proof_contract_version' => 1,
	'binding_id' => $binding_id,
	'binding_revision' => 3,
	'binding_fingerprint' => $row['binding_fingerprint'],
	'source_object_id' => $object_id,
	'source_configuration_generation' => 7,
	'source_object_observation_revision' => 2,
	'expected_size_bytes' => 1234,
	'expected_etag_fingerprint' => str_repeat( '7', 64 ),
	'admission_fingerprint' => $admission['admission_fingerprint'],
	'created_by' => 17,
);
$proof = Free_Library_Direct_Source_Delivery_Proof_Contract::materialize_proof( $proof_material );
catalogue_asset_resolver_assert( is_array( $proof ), 'Direct fixture requires one canonical proof.' );
$direct_row = $row;
$direct_row['object_size_bytes'] = 1234;
$direct_row['object_etag_fingerprint'] = str_repeat( '7', 64 );
$direct_row['proof_contract_version'] = $proof['proof_contract_version'];
$direct_row['proof_binding_id'] = $proof['binding_id'];
$direct_row['proof_binding_revision'] = $proof['binding_revision'];
$direct_row['proof_binding_fingerprint'] = $proof['binding_fingerprint'];
$direct_row['proof_source_object_id'] = $proof['source_object_id'];
$direct_row['proof_generation'] = $proof['source_configuration_generation'];
$direct_row['proof_observation_revision'] = $proof['source_object_observation_revision'];
$direct_row['expected_size_bytes'] = $proof['expected_size_bytes'];
$direct_row['expected_etag_fingerprint'] = $proof['expected_etag_fingerprint'];
$direct_row['admission_fingerprint'] = $proof['admission_fingerprint'];
$direct_row['proof_fingerprint'] = $proof['proof_fingerprint'];
$direct_row['proof_created_by'] = $proof['created_by'];
$direct_row['proof_created_at'] = '2026-08-28 12:00:00';
$wpdb->row = $row;
$wpdb->direct_row = $direct_row;
$reads_before = $wpdb->read_count;
$prepares_before = $wpdb->prepare_count;
$direct = $resolver->resolve_direct_source_delivery( $ref );
catalogue_asset_resolver_assert( array( 'schema_version', 'operation', 'state', 'reason_code', 'target' ) === array_keys( $direct ), 'Direct result keys must be exact.' );
catalogue_asset_resolver_assert( 'ok' === $direct['state'] && 'accepted' === $direct['reason_code'] && 'resolve_direct_source_delivery' === $direct['operation'], 'An exact direct proof must resolve.' );
catalogue_asset_resolver_assert( 1 === $wpdb->read_count - $reads_before && 1 === $wpdb->prepare_count - $prepares_before, 'Direct resolution must use one prepared snapshot.' );
catalogue_asset_resolver_assert( array( 'schema_version', 'binding_id', 'binding_revision', 'binding_fingerprint', 'subject_kind', 'subject_id', 'asset_kind', 'source_ref', 'proof', 'resolver_authority', 'resolved_at' ) === array_keys( $direct['target'] ), 'Direct target keys must be exact.' );
catalogue_asset_resolver_assert( array( 'proof_contract_version', 'proof_fingerprint', 'source_object_observation_revision', 'expected_size_bytes', 'expected_etag_fingerprint', 'admission_fingerprint' ) === array_keys( $direct['target']['proof'] ), 'Direct proof projection must be exact.' );
catalogue_asset_resolver_assert( 'canonical_direct_source_delivery_proof' === $direct['target']['resolver_authority'] && 1234 === $direct['target']['proof']['expected_size_bytes'], 'Direct success must retain internal proof authority and expected size.' );
catalogue_asset_resolver_assert( false === strpos( serialize( $direct ), 'opaque-root' ) && false === strpos( serialize( $direct ), '2026-08-28 12:00:00' ) && ! array_key_exists( 'created_by', $direct['target']['proof'] ) && ! array_key_exists( 'created_at', $direct['target']['proof'] ), 'Direct output must omit configuration payload and immutable proof metadata.' );

$assert_direct_failure = static function ( $value, $state, $reason, $message ): void {
	catalogue_asset_resolver_assert( $state === $value['state'] && $reason === $value['reason_code'] && null === $value['target'], $message );
};
$without_proof = $direct_row;
foreach ( array( 'proof_contract_version', 'proof_binding_id', 'proof_binding_revision', 'proof_binding_fingerprint', 'proof_source_object_id', 'proof_generation', 'proof_observation_revision', 'expected_size_bytes', 'expected_etag_fingerprint', 'admission_fingerprint', 'proof_fingerprint', 'proof_created_by', 'proof_created_at' ) as $field ) {
	$without_proof[ $field ] = null;
}
$wpdb->direct_row = $without_proof;
$assert_direct_failure( $resolver->resolve_direct_source_delivery( $ref ), 'failed', 'not_found', 'A legacy source binding without a proof must remain inspection-only.' );

$changed = $direct_row;
$changed['object_size_bytes'] = 1235;
$wpdb->direct_row = $changed;
$assert_direct_failure( $resolver->resolve_direct_source_delivery( $ref ), 'conflict', 'conflict', 'Current observed-size drift must conflict.' );
$changed = $direct_row;
$changed['object_etag_fingerprint'] = str_repeat( '8', 64 );
$wpdb->direct_row = $changed;
$assert_direct_failure( $resolver->resolve_direct_source_delivery( $ref ), 'conflict', 'conflict', 'Current ETag drift must conflict.' );
$changed = $direct_row;
$changed['observation_revision'] = 3;
$wpdb->direct_row = $changed;
$assert_direct_failure( $resolver->resolve_direct_source_delivery( $ref ), 'conflict', 'conflict', 'Current observation revision drift must conflict.' );
$changed = $direct_row;
$changed['admission_fingerprint'] = str_repeat( '9', 64 );
$changed_proof_material = $proof_material;
$changed_proof_material['admission_fingerprint'] = $changed['admission_fingerprint'];
$changed_proof = Free_Library_Direct_Source_Delivery_Proof_Contract::materialize_proof( $changed_proof_material );
$changed['proof_fingerprint'] = $changed_proof['proof_fingerprint'];
$wpdb->direct_row = $changed;
$assert_direct_failure( $resolver->resolve_direct_source_delivery( $ref ), 'conflict', 'conflict', 'Admission identity drift must conflict.' );
$changed = $direct_row;
$changed['proof_fingerprint'] = str_repeat( 'a', 64 );
$wpdb->direct_row = $changed;
$assert_direct_failure( $resolver->resolve_direct_source_delivery( $ref ), 'failed', 'permanent_failure', 'A corrupt proof fingerprint must fail permanently.' );
$changed = $direct_row;
$changed['proof_created_at'] = '2026-02-30 12:00:00';
$wpdb->direct_row = $changed;
$assert_direct_failure( $resolver->resolve_direct_source_delivery( $ref ), 'failed', 'permanent_failure', 'Impossible proof timestamps must fail permanently.' );
$wpdb->direct_row = array_merge( $blob_row, array_fill_keys( array( 'object_size_bytes', 'object_etag_fingerprint', 'proof_contract_version', 'proof_binding_id', 'proof_binding_revision', 'proof_binding_fingerprint', 'proof_source_object_id', 'proof_generation', 'proof_observation_revision', 'expected_size_bytes', 'expected_etag_fingerprint', 'admission_fingerprint', 'proof_fingerprint', 'proof_created_by', 'proof_created_at' ), null ) );
$assert_direct_failure( $resolver->resolve_direct_source_delivery( $blob_ref ), 'failed', 'not_found', 'Managed blobs are not direct-source targets.' );
$wpdb->direct_row = $direct_row;
$assert_direct_failure( $clock_failure->resolve_direct_source_delivery( $ref ), 'unavailable', 'transient_failure', 'Clock failure must not emit a direct target.' );

catalogue_asset_resolver_assert( $wpdb->prepare_count === $wpdb->read_count && $wpdb->read_count > 0, 'Every database resolution must prepare and execute exactly one snapshot read.' );
foreach ( $wpdb->queries as $entry ) {
	catalogue_asset_resolver_assert( 0 === preg_match( '/\b(?:INSERT|UPDATE|DELETE|ALTER|CREATE|DROP|START TRANSACTION|COMMIT|ROLLBACK)\b/i', $entry['query'] ), 'Resolver query must remain read-only.' );
	catalogue_asset_resolver_assert( 1 === preg_match( '/^SELECT\b/i', ltrim( $entry['query'] ) ) && false === strpos( $entry['query'], 'FOR UPDATE' ) && false === strpos( $entry['query'], 'iv.readiness_status' ), 'Resolver must use only the canonical read snapshot and must not absorb legacy delivery readiness.' );
	catalogue_asset_resolver_assert( array( $binding_id ) === $entry['args'], 'The prepared query must bind only the validated binding UUID.' );
}
echo "Catalogue asset binding resolver tests passed.\n";
