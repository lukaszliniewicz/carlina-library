<?php
/**
 * Focused coverage for the caller-transaction direct-source proof store.
 *
 * The fake deliberately models only the joined authority snapshot and v9
 * proof relation.  It records transaction statements so this test can prove
 * that the store never takes ownership of its caller's transaction.
 */
define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
define( 'ARRAY_A', 'ARRAY_A' );

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-direct-source-delivery-proof-store.php';

function direct_source_proof_store_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function direct_source_proof_store_same( $expected, $actual, string $message ): void {
	direct_source_proof_store_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

final class Direct_Source_Proof_Store_Fake_WPDB {
	public $prefix = 'wp_';
	public $last_error = '';
	public $in_transaction = false;
	public $binding = array();
	public $source_object_numeric_id = 10;
	public $proofs = array();
	public $write_count = 0;
	public $attempted_write_count = 0;
	public $transaction_queries = array();
	public $prepared_queries = array();
	public $fail_schema_reads = false;
	public $fail_proof_insert = false;
	public $ambiguous_proof_insert = false;
	private $prepared = array();
	private $token = 0;
	private $next_proof_id = 1;

	public function suppress_errors( $value = true ) { return false; }

	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$key = '__direct_proof_' . ++$this->token;
		$this->prepared[ $key ] = array( 'sql' => $query, 'args' => $args );
		$this->prepared_queries[] = array( 'sql' => $query, 'args' => $args );
		return $key;
	}

	public function query( $query ) {
		$this->transaction_queries[] = $query;
		if ( 0 === strpos( $query, 'SAVEPOINT free_library_command_guard_' ) ) {
			return 0;
		}
		if ( 0 === strpos( $query, 'RELEASE SAVEPOINT free_library_command_guard_' ) ) {
			if ( ! $this->in_transaction ) {
				$this->last_error = 'savepoint missing';
				return false;
			}
			return 0;
		}
		$prepared = $this->prepared[ $query ] ?? null;
		if ( ! is_array( $prepared ) ) {
			$this->last_error = 'unprepared query';
			return false;
		}
		$sql  = $prepared['sql'];
		$args = $prepared['args'];
		if ( false === strpos( $sql, 'INSERT INTO wp_free_library_direct_source_proof' ) ) {
			$this->last_error = 'unexpected write';
			return false;
		}
		++$this->attempted_write_count;
		if ( $this->fail_proof_insert ) {
			$this->fail_proof_insert = false;
			$this->last_error = 'duplicate proof';
			return false;
		}
		$row = array(
			'id' => $this->next_proof_id++,
			'binding_uuid' => $args[0],
			'proof_contract_version' => $args[1],
			'binding_revision' => $args[2],
			'binding_fingerprint' => $args[3],
			'source_object_uuid' => $args[4],
			'source_configuration_generation' => $args[5],
			'source_object_observation_revision' => $args[6],
			'expected_size_bytes' => $args[7],
			'expected_etag_fingerprint' => $args[8],
			'admission_fingerprint' => $args[9],
			'proof_fingerprint' => $args[10],
			'created_by' => $args[11],
			'created_at' => $args[12],
		);
		$this->proofs[] = $row;
		++$this->write_count;
		if ( $this->ambiguous_proof_insert ) {
			$this->ambiguous_proof_insert = false;
			$this->last_error = 'ambiguous proof insert';
			return false;
		}
		return 1;
	}

	public function get_row( $query, $format = 'ARRAY_A' ) {
		if ( 'SHOW ERRORS LIMIT 1' === $query ) {
			$this->last_error = '';
			return array( 'Code' => 1305 );
		}
		$prepared = $this->prepared[ $query ] ?? null;
		if ( ! is_array( $prepared ) ) {
			$this->last_error = 'unprepared read';
			return false;
		}
		if ( $this->fail_schema_reads && false !== strpos( $prepared['sql'], 'catalogue_asset_bindings' ) ) {
			$this->last_error = 'authority read failure';
			return false;
		}
		$sql  = $prepared['sql'];
		$args = $prepared['args'];
		if ( false !== strpos( $sql, 'FROM wp_free_library_catalogue_asset_bindings b' ) ) {
			return $this->binding;
		}
		if ( false !== strpos( $sql, 'FROM wp_free_library_direct_source_proof' ) ) {
			$value = $args[0] ?? null;
			foreach ( $this->proofs as $proof ) {
				if ( false !== strpos( $sql, 'WHERE binding_uuid = %s' ) && $proof['binding_uuid'] === $value ) {
					return $this->proof_row( $proof );
				}
				if ( false !== strpos( $sql, 'WHERE proof_fingerprint = %s' ) && $proof['proof_fingerprint'] === $value ) {
					return $this->proof_row( $proof );
				}
			}
			return null;
		}
		$this->last_error = 'unexpected read';
		return false;
	}

	private function proof_row( array $proof ): array {
		return $proof;
	}
}

function direct_source_proof_store_schema_report(): array {
	return array(
		'verified' => true,
		'phase' => 'verify',
		'schema_version' => 14,
		'target_schema_version' => 14,
		'status' => 'verified',
		'phase_state' => 'verified',
		'schema_state' => 'ready',
		'marker_state' => 'valid',
		'marker_status' => 'ready',
		'marker_schema_version' => 14,
		'writes' => array( 'tables' => array(), 'options' => array() ),
		'errors' => array(),
	);
}

$source_uuid = '123e4567-e89b-42d3-a456-426614174000';
$object_uuid = '123e4567-e89b-42d3-a456-426614174001';
$binding_uuid = '123e4567-e89b-42d3-a456-426614174002';
$admission_material = array(
	'schema_version' => 1,
	'source_uuid' => $source_uuid,
	'source_type' => 'local_mount',
	'source_configuration_generation' => 7,
	'ownership_model' => 'externally_owned',
	'retention_responsibility' => 'operator_retained',
	'read_only' => true,
	'direct_delivery' => true,
	'library_delete_authority' => false,
);
$admission = Free_Library_Direct_Source_Admission_Contract::materialize_admission( $admission_material );
$config = Free_Library_Source_Canonical_JSON::encode( array( 'source' => 'local_mount', 'generation' => 7 ) );
$binding = Free_Library_Catalogue_Asset_Binding_Contract::materialize_binding(
	array(
		'schema_version' => 1,
		'binding_id' => $binding_uuid,
		'binding_revision' => 3,
		'item_id' => 42,
		'item_version_id' => 43,
		'asset_kind' => 'source_object',
		'source_object_id' => $object_uuid,
		'managed_blob_id' => null,
		'source_configuration_generation' => 7,
		'state' => 'active',
	)
);
direct_source_proof_store_assert( is_array( $admission ) && is_array( $binding ) && 'accepted' === $config['state'], 'Fixtures materialize.' );

$db = new Direct_Source_Proof_Store_Fake_WPDB();
$db->binding = array(
	'binding_uuid' => $binding['binding_id'],
	'binding_item_id' => $binding['item_id'],
	'binding_item_version_id' => $binding['item_version_id'],
	'binding_asset_kind' => $binding['asset_kind'],
	'binding_source_object_uuid' => $binding['source_object_id'],
	'binding_managed_blob_uuid' => null,
	'binding_generation' => $binding['source_configuration_generation'],
	'binding_revision' => $binding['binding_revision'],
	'binding_fingerprint' => $binding['binding_fingerprint'],
	'binding_state' => $binding['state'],
	'version_id' => 43,
	'version_item_id' => 42,
	'item_id' => 42,
	'object_uuid' => $object_uuid,
	'object_numeric_id' => 10,
	'object_source_id' => 9,
	'object_generation' => 7,
	'object_observation_revision' => 4,
	'object_observation_state' => 'available',
	'object_size_bytes' => 1234,
	'object_etag_fingerprint' => str_repeat( 'e', 64 ),
	'source_numeric_id' => 9,
	'source_uuid' => $source_uuid,
	'source_type' => 'local_mount',
	'source_enabled' => 1,
	'source_configuration_ref' => 'cfg_v1_store7',
	'source_generation' => 7,
	'source_readiness_state' => 'ready',
	'config_ref' => 'cfg_v1_store7',
	'config_source_uuid' => $source_uuid,
	'config_source_type' => 'local_mount',
	'config_schema_version' => 1,
	'config_generation' => 7,
	'config_payload' => $config['payload'],
	'config_payload_fingerprint' => $config['fingerprint'],
);
$clock = static function (): string { return '2026-08-28 12:00:00'; };
$store = new Free_Library_Direct_Source_Delivery_Proof_Store( $db, 'wp_', 'direct_source_proof_store_schema_report', $clock );
direct_source_proof_store_same(
	array( 'wpdb' => $db, 'table_prefix' => 'wp_free_library_' ),
	$store->composition_identity(),
	'Proof-store composition identity exposes only the exact connection and normalized namespace.'
);
$command = array(
	'schema_version' => 1,
	'binding_id' => $binding_uuid,
	'binding_revision' => 3,
	'binding_fingerprint' => $binding['binding_fingerprint'],
	'source_object_id' => $object_uuid,
	'source_configuration_generation' => 7,
	'source_object_observation_revision' => 4,
	'expected_size_bytes' => 1234,
	'expected_etag_fingerprint' => str_repeat( 'e', 64 ),
	'admission' => $admission,
	'actor_id' => 5,
);

$without_transaction = $store->record( $command );
direct_source_proof_store_same( 'unavailable', $without_transaction['state'], 'Missing caller transaction is rejected.' );
direct_source_proof_store_same( 0, $db->attempted_write_count, 'Missing caller transaction performs no write.' );
direct_source_proof_store_assert( 0 === count( preg_grep( '/START TRANSACTION|COMMIT|ROLLBACK/', $db->transaction_queries ) ), 'Store never owns the caller transaction.' );

$db->in_transaction = true;
$success = $store->record( $command );
direct_source_proof_store_same( array( 'schema_version', 'operation', 'state', 'reason_code', 'proof_ref' ), array_keys( $success ), 'Success result has the exact redacted keys.' );
direct_source_proof_store_same( 'ok', $success['state'], 'Exact authority records.' );
direct_source_proof_store_same( array( 'schema_version' => 1, 'binding_id' => $binding_uuid, 'proof_fingerprint' => $success['proof_ref']['proof_fingerprint'] ), $success['proof_ref'], 'Success exposes only the opaque proof reference.' );
direct_source_proof_store_assert( ! isset( $success['admission'] ) && ! isset( $success['source_object_id'] ) && ! isset( $success['expected_size_bytes'] ), 'Sensitive authority evidence is not returned.' );
direct_source_proof_store_same( 1, $db->write_count, 'One proof row is inserted.' );

$writes_before_replay = $db->write_count;
$replay = $store->record( $command );
direct_source_proof_store_same( 'ok', $replay['state'], 'Exact proof replay is accepted.' );
direct_source_proof_store_same( $writes_before_replay, $db->write_count, 'Exact replay is zero-write.' );
$authenticated = $store->authenticate( $command );
direct_source_proof_store_same( 'authenticate', $authenticated['operation'], 'Read-only proof authentication has its own finite operation.' );
direct_source_proof_store_same( 'ok', $authenticated['state'], 'Exact existing proof authenticates.' );
direct_source_proof_store_same( $writes_before_replay, $db->write_count, 'Authentication is always zero-write.' );
$saved_proofs = $db->proofs;
$db->proofs = array();
$missing_proof = $store->authenticate( $command );
direct_source_proof_store_same( 'conflict', $missing_proof['state'], 'Missing proof is an integrity conflict during authentication.' );
direct_source_proof_store_same( $writes_before_replay, $db->write_count, 'Missing-proof authentication never backfills evidence.' );
$db->proofs = $saved_proofs;

$collision = $db->proofs[0];
$collision['binding_uuid'] = '123e4567-e89b-42d3-a456-426614174003';
$db->proofs = array( $collision );
direct_source_proof_store_same( 'conflict', $store->record( $command )['state'], 'A proof-fingerprint collision on another binding conflicts.' );
$db->proofs = array();
$db->ambiguous_proof_insert = true;
direct_source_proof_store_same( 'ok', $store->record( $command )['state'], 'An ambiguous insert is resolved by exact binding readback.' );

$actor_drift = $command;
$actor_drift['actor_id'] = 6;
direct_source_proof_store_same( 'conflict', $store->record( $actor_drift )['state'], 'Actor drift conflicts.' );
$observation_drift = $command;
$observation_drift['source_object_observation_revision'] = 5;
direct_source_proof_store_same( 'conflict', $store->record( $observation_drift )['state'], 'Observation drift conflicts.' );
$admission_drift = $command;
$admission_drift['source_configuration_generation'] = 8;
$admission_drift['admission'] = Free_Library_Direct_Source_Admission_Contract::materialize_admission( array_replace( $admission_material, array( 'source_configuration_generation' => 8 ) ) );
direct_source_proof_store_same( 'conflict', $store->record( $admission_drift )['state'], 'Database generation drift conflicts.' );

$db->in_transaction = false;
$invalid = $command;
$invalid['expected_size_bytes'] = -1;
direct_source_proof_store_same( 'failed', $store->record( $invalid )['state'], 'Invalid command is rejected before database access.' );
$db->in_transaction = true;

$db->fail_schema_reads = true;
direct_source_proof_store_same( 'unavailable', $store->record( $command )['state'], 'Authority read failure is unavailable.' );
$db->fail_schema_reads = false;

/* A decimal-string readback is normalized by the proof contract. */
foreach ( $db->proofs[0] as $key => $value ) {
	if ( in_array( $key, array( 'proof_contract_version', 'binding_revision', 'source_configuration_generation', 'source_object_observation_revision', 'expected_size_bytes', 'created_by' ), true ) ) {
		$db->proofs[0][ $key ] = (string) $value;
	}
}
direct_source_proof_store_same( 'ok', $store->record( $command )['state'], 'Database decimal strings replay exactly.' );

echo "direct-source-delivery-proof-store: ok\n";
