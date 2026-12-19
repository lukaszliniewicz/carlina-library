<?php
/**
 * Protected, transport-free persistence for direct-source delivery proof.
 *
 * A proof is an immutable, server-reproved association between an existing
 * catalogue binding and one source-object observation.  This store is a
 * caller-transaction component: it may use a savepoint only to prove that a
 * transaction already exists, and never starts, commits, or rolls back one.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Transaction_State', false ) ) {
	require_once __DIR__ . '/class-free-library-transaction-state.php';
}

if ( ! class_exists( 'Free_Library_Catalogue_Asset_Binding_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-catalogue-asset-binding-contract.php';
}
if ( ! class_exists( 'Free_Library_Direct_Source_Admission_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-direct-source-admission-contract.php';
}
if ( ! class_exists( 'Free_Library_Direct_Source_Delivery_Proof_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-direct-source-delivery-proof-contract.php';
}
if ( ! class_exists( 'Free_Library_Source_Canonical_JSON', false ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}

/**
 * Persist and authenticate immutable direct-source delivery proofs within caller-owned transactions.
 */
final class Free_Library_Direct_Source_Delivery_Proof_Store {
	const SCHEMA_VERSION        = 1;
	const SOURCE_SCHEMA_VERSION = 11;
	const MAX_IDENTIFIER        = 9007199254740991;

	/**
	 * Database connection used for caller-transaction proof queries.
	 *
	 * @var object Database connection used for caller-transaction proof queries.
	 */
	private $wpdb;
	/**
	 * Validated per-site prefix used to form table names.
	 *
	 * @var string Validated per-site prefix used to form table names.
	 */
	private $table_prefix;
	/**
	 * Optional read-only source schema verifier.
	 *
	 * @var callable|object|null Optional read-only source schema verifier.
	 */
	private $schema_verifier;
	/**
	 * Callable used to produce UTC SQL timestamps.
	 *
	 * @var callable Callable used to produce UTC SQL timestamps.
	 */
	private $clock;

	/**
	 * Capture and validate the database, prefix, schema verifier, and clock dependencies.
	 *
	 * @param object|null          $wpdb            WPDB-like connection.
	 * @param string|null          $table_prefix    Per-site WordPress prefix.
	 * @param callable|object|null $schema_verifier Exact read-only v11 verifier.
	 * @param callable|null        $clock            UTC SQL datetime factory.
	 * @throws InvalidArgumentException When the database connection, table prefix, or schema verifier is invalid.
	 */
	public function __construct( ?object $wpdb = null, ?string $table_prefix = null, $schema_verifier = null, $clock = null ) {
		if ( null === $wpdb ) {
			global $wpdb;
		}
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'query' ) || ! method_exists( $wpdb, 'get_row' ) || ! method_exists( $wpdb, 'suppress_errors' ) ) {
			throw new InvalidArgumentException( 'Invalid direct-source delivery proof database dependency.' );
		}
		$prefix = $table_prefix;
		if ( null === $prefix && isset( $wpdb->prefix ) && is_string( $wpdb->prefix ) ) {
			$prefix = $wpdb->prefix;
		}
		if ( ! is_string( $prefix ) || ! preg_match( '/^[A-Za-z0-9_]+$/D', $prefix ) || strlen( $prefix ) > 64 ) {
			throw new InvalidArgumentException( 'Invalid direct-source delivery proof table prefix.' );
		}
		$this->wpdb            = $wpdb;
		$this->table_prefix    = 'free_library_' === substr( $prefix, -strlen( 'free_library_' ) ) ? $prefix : $prefix . 'free_library_';
		$this->schema_verifier = $schema_verifier;
		$this->clock           = is_callable( $clock ) ? $clock : static function (): string {
			return gmdate( 'Y-m-d H:i:s' );
		};
		if ( null !== $schema_verifier && ! is_callable( $schema_verifier ) && ! method_exists( $schema_verifier, 'verify' ) ) {
			throw new InvalidArgumentException( 'Invalid direct-source delivery proof schema verifier.' );
		}
	}

	/**
	 * Return the trusted composition identity for callers that must share this
	 * exact connection and per-site namespace. This performs no database I/O.
	 *
	 * @return array{wpdb:object,table_prefix:string} The captured database connection and table prefix.
	 */
	public function composition_identity(): array {
		return array(
			'wpdb'         => $this->wpdb,
			'table_prefix' => $this->table_prefix,
		);
	}

	/**
	 * Record one immutable proof inside the caller's active transaction.
	 *
	 * The admission is trusted composition input, but is still fully validated
	 * and compared with the source row.  It is never inferred from a database
	 * source identity and is never included in the result envelope.
	 *
	 * @param array<string,mixed> $command Validated proof record command.
	 * @return array<string,mixed> Finite result for recording or replaying the proof.
	 */
	public function record( array $command ): array {
		$input = $this->validate_command( $command );
		if ( null === $input ) {
			return self::failure( 'invalid_request' );
		}
		if ( true !== Free_Library_Transaction_State::is_active( $this->wpdb ) ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		$ready = $this->schema_ready();
		if ( null !== $ready ) {
			return $ready;
		}
		$tables    = $this->tables();
		$timestamp = $this->now();
		if ( null === $tables || null === $timestamp ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}

		try {
			$row = $this->binding_snapshot( $tables, $input['binding_id'] );
			if ( false === $row ) {
				return self::failure( 'transient_failure', 'unavailable' );
			}
			if ( null === $row ) {
				return self::failure( 'not_found' );
			}
			if ( ! $this->prove_snapshot( $row, $input ) ) {
				return self::failure( 'conflict', 'conflict' );
			}

			$proof = $this->materialize_proof( $input );
			if ( null === $proof ) {
				return self::failure( 'invalid_request' );
			}
			$existing = $this->proof_by_binding( $tables, $input['binding_id'] );
			if ( false === $existing ) {
				return self::failure( 'transient_failure', 'unavailable' );
			}
			if ( is_array( $existing ) ) {
				return $this->replay_result( $existing, $proof, $input['binding_id'] );
			}

			$collision = $this->proof_by_fingerprint( $tables, $proof['proof_fingerprint'] );
			if ( false === $collision ) {
				return self::failure( 'transient_failure', 'unavailable' );
			}
			if ( is_array( $collision ) ) {
				return self::failure( 'conflict', 'conflict' );
			}

			if ( ! $this->insert_proof( $tables, $proof, $timestamp, $row['object_uuid'] ) ) {
				/* A unique-key race is resolved only by exact binding readback. */
				$race = $this->proof_by_binding( $tables, $input['binding_id'] );
				if ( is_array( $race ) ) {
					return $this->replay_result( $race, $proof, $input['binding_id'] );
				}
				return self::failure( 'transient_failure', 'unavailable' );
			}
			$stored = $this->proof_by_binding( $tables, $input['binding_id'] );
			if ( ! is_array( $stored ) ) {
				return self::failure( 'transient_failure', 'unavailable' );
			}
			if ( ! $this->same_persisted_proof( $stored, $proof, $timestamp ) ) {
				return self::failure( 'transient_failure', 'unavailable' );
			}
			return self::success( $input['binding_id'], $proof['proof_fingerprint'] );
		} catch ( Throwable $exception ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
	}

	/**
	 * Authenticate one already-persisted immutable proof without creating it.
	 * Applied application replays must use this operation: a missing proof is an
	 * integrity conflict, never permission to repair a supposedly atomic result.
	 *
	 * @param array<string,mixed> $command Proof authentication command.
	 * @return array<string,mixed> Finite result for authenticating the existing proof.
	 */
	public function authenticate( array $command ): array {
		$input = $this->validate_command( $command );
		if ( null === $input ) {
			return self::failure( 'invalid_request', 'failed', 'authenticate' );
		}
		if ( true !== Free_Library_Transaction_State::is_active( $this->wpdb ) ) {
			return self::failure( 'transient_failure', 'unavailable', 'authenticate' );
		}
		$ready = $this->schema_ready();
		if ( null !== $ready ) {
			return self::failure( (string) $ready['reason_code'], (string) $ready['state'], 'authenticate' );
		}
		$tables = $this->tables();
		if ( null === $tables ) {
			return self::failure( 'transient_failure', 'unavailable', 'authenticate' );
		}

		try {
			$row = $this->binding_snapshot( $tables, $input['binding_id'] );
			if ( false === $row ) {
				return self::failure( 'transient_failure', 'unavailable', 'authenticate' );
			}
			if ( null === $row ) {
				return self::failure( 'not_found', 'failed', 'authenticate' );
			}
			if ( ! $this->prove_snapshot( $row, $input ) ) {
				return self::failure( 'conflict', 'conflict', 'authenticate' );
			}
			$proof = $this->materialize_proof( $input );
			if ( null === $proof ) {
				return self::failure( 'invalid_request', 'failed', 'authenticate' );
			}
			$existing = $this->proof_by_binding( $tables, $input['binding_id'] );
			if ( false === $existing ) {
				return self::failure( 'transient_failure', 'unavailable', 'authenticate' );
			}
			if ( null === $existing ) {
				return self::failure( 'conflict', 'conflict', 'authenticate' );
			}
			return $this->replay_result( $existing, $proof, $input['binding_id'], 'authenticate' );
		} catch ( Throwable $exception ) {
			return self::failure( 'transient_failure', 'unavailable', 'authenticate' );
		}
	}

	/**
	 * Validate the exact path-free record command and normalize DB integers.
	 *
	 * @param array<string,mixed> $command Record or authentication command to validate.
	 * @return array<string,mixed>|null Normalized command data, or null when invalid.
	 */
	private function validate_command( array $command ): ?array {
		$keys = array(
			'schema_version',
			'binding_id',
			'binding_revision',
			'binding_fingerprint',
			'source_object_id',
			'source_configuration_generation',
			'source_object_observation_revision',
			'expected_size_bytes',
			'expected_etag_fingerprint',
			'admission',
			'actor_id',
		);
		if ( array_keys( $command ) !== $keys || self::SCHEMA_VERSION !== ( $command['schema_version'] ?? null ) ) {
			return null;
		}
		$binding_revision = self::positive_db( $command['binding_revision'] );
		$generation       = self::positive_db( $command['source_configuration_generation'] );
		$observation      = self::positive_db( $command['source_object_observation_revision'] );
		$size             = self::nonnegative_db( $command['expected_size_bytes'] );
		$actor            = self::positive_db( $command['actor_id'] );
		$admission        = is_array( $command['admission'] ) ? Free_Library_Direct_Source_Admission_Contract::validate_complete_admission( $command['admission'] ) : null;
		if ( null === $binding_revision || null === $generation || null === $observation || null === $size || null === $actor || null === $admission
			|| ! self::valid_uuid( $command['binding_id'] ?? null )
			|| ! self::valid_hash( $command['binding_fingerprint'] ?? null )
			|| ! self::valid_uuid( $command['source_object_id'] ?? null )
			|| ! self::valid_hash( $command['expected_etag_fingerprint'] ?? null )
			|| $generation !== $admission['source_configuration_generation']
			|| 'local_mount' !== ( $admission['source_type'] ?? null )
		) {
			return null;
		}
		return array(
			'schema_version'                     => self::SCHEMA_VERSION,
			'binding_id'                         => $command['binding_id'],
			'binding_revision'                   => $binding_revision,
			'binding_fingerprint'                => $command['binding_fingerprint'],
			'source_object_id'                   => $command['source_object_id'],
			'source_configuration_generation'    => $generation,
			'source_object_observation_revision' => $observation,
			'expected_size_bytes'                => $size,
			'expected_etag_fingerprint'          => $command['expected_etag_fingerprint'],
			'admission'                          => $admission,
			'actor_id'                           => $actor,
		);
	}

	/**
	 * Reprove every database relation needed by direct-source admission.
	 *
	 * @param array<string,mixed> $row Current binding, object, source, and configuration snapshot.
	 * @param array<string,mixed> $input Normalized record or authentication command.
	 * @return bool False means an existing relation is malformed or conflicts
	 * with the command.
	 */
	private function prove_snapshot( array $row, array $input ): bool {
		$required = array(
			'binding_uuid',
			'binding_item_id',
			'binding_item_version_id',
			'binding_asset_kind',
			'binding_source_object_uuid',
			'binding_managed_blob_uuid',
			'binding_generation',
			'binding_revision',
			'binding_fingerprint',
			'binding_state',
			'version_id',
			'version_item_id',
			'item_id',
			'object_uuid',
			'object_numeric_id',
			'object_source_id',
			'object_generation',
			'object_observation_revision',
			'object_observation_state',
			'object_size_bytes',
			'object_etag_fingerprint',
			'source_numeric_id',
			'source_uuid',
			'source_type',
			'source_enabled',
			'source_configuration_ref',
			'source_generation',
			'source_readiness_state',
			'config_ref',
			'config_source_uuid',
			'config_source_type',
			'config_schema_version',
			'config_generation',
			'config_payload',
			'config_payload_fingerprint',
		);
		if ( array_keys( $row ) !== $required ) {
			return false;
		}
		foreach ( array( 'binding_item_id', 'binding_item_version_id', 'binding_generation', 'binding_revision', 'version_id', 'version_item_id', 'item_id', 'object_numeric_id', 'object_source_id', 'object_generation', 'object_observation_revision', 'source_numeric_id', 'source_enabled', 'source_generation', 'config_schema_version', 'config_generation' ) as $field ) {
			if ( null !== $row[ $field ] ) {
				$normalized = self::positive_db( $row[ $field ] );
				if ( null === $normalized ) {
					return false;
				}
				$row[ $field ] = $normalized;
			}
		}
		$binding = Free_Library_Catalogue_Asset_Binding_Contract::validate_persisted_binding(
			array(
				'schema_version'                  => 1,
				'binding_id'                      => $row['binding_uuid'],
				'binding_revision'                => $row['binding_revision'],
				'item_id'                         => $row['binding_item_id'],
				'item_version_id'                 => $row['binding_item_version_id'],
				'asset_kind'                      => $row['binding_asset_kind'],
				'source_object_id'                => $row['binding_source_object_uuid'],
				'managed_blob_id'                 => $row['binding_managed_blob_uuid'],
				'source_configuration_generation' => $row['binding_generation'],
				'state'                           => $row['binding_state'],
				'binding_fingerprint'             => $row['binding_fingerprint'],
			)
		);
		if ( null === $binding || 'source_object' !== $binding['asset_kind'] || 'active' !== $binding['state'] || null !== $binding['managed_blob_id'] ) {
			return false;
		}
		if ( $binding['binding_id'] !== $input['binding_id'] || $binding['binding_revision'] !== $input['binding_revision'] || ! hash_equals( $binding['binding_fingerprint'], $input['binding_fingerprint'] ) ) {
			return false;
		}
		if ( null === $row['version_id'] || null === $row['item_id'] || null === $row['version_item_id'] || $row['version_id'] !== $binding['item_version_id'] || $row['item_id'] !== $binding['item_id'] || $row['version_item_id'] !== $binding['item_id'] ) {
			return false;
		}
		if ( $row['object_uuid'] !== $input['source_object_id'] || $row['binding_source_object_uuid'] !== $row['object_uuid'] || null === $row['object_numeric_id'] || null === $row['object_source_id'] || $row['object_source_id'] !== $row['source_numeric_id'] || $row['object_generation'] !== $row['source_generation'] || $row['object_generation'] !== $binding['source_configuration_generation'] || $row['object_generation'] !== $input['source_configuration_generation'] ) {
			return false;
		}
		if ( ! self::valid_uuid( $row['object_uuid'] ) || ! self::valid_uuid( $row['source_uuid'] ) || 'local_mount' !== $row['source_type'] || 1 !== $row['source_enabled'] || 'ready' !== $row['source_readiness_state'] || 'available' !== $row['object_observation_state'] || $row['object_observation_revision'] !== $input['source_object_observation_revision'] || null === self::nonnegative_db( $row['object_size_bytes'] ) || self::nonnegative_db( $row['object_size_bytes'] ) !== $input['expected_size_bytes'] || ! self::valid_hash( $row['object_etag_fingerprint'] ) || ! hash_equals( $row['object_etag_fingerprint'], $input['expected_etag_fingerprint'] ) ) {
			return false;
		}
		if ( ! self::valid_configuration_ref( $row['source_configuration_ref'] ) || $row['source_configuration_ref'] !== $row['config_ref'] || $row['config_source_uuid'] !== $row['source_uuid'] || $row['config_source_type'] !== $row['source_type'] || 1 !== $row['config_schema_version'] || $row['config_generation'] !== $row['source_generation'] ) {
			return false;
		}
		if ( ! is_string( $row['config_payload'] ) || ! self::valid_hash( $row['config_payload_fingerprint'] ) || 'accepted' !== ( Free_Library_Source_Canonical_JSON::verify_payload( $row['config_payload'], $row['config_payload_fingerprint'] )['state'] ?? null ) ) {
			return false;
		}
		$admission = $input['admission'];
		return $admission['source_uuid'] === $row['source_uuid'] && $admission['source_configuration_generation'] === $input['source_configuration_generation'];
	}

	/**
	 * Materialize and validate a proof from normalized command data.
	 *
	 * @param array<string,mixed> $input Normalized command containing the admitted source identity and binding fields.
	 * @return array<string,mixed>|null Validated proof data, or null when materialization fails.
	 */
	private function materialize_proof( array $input ): ?array {
		$base = array(
			'proof_contract_version'             => 1,
			'binding_id'                         => $input['binding_id'],
			'binding_revision'                   => $input['binding_revision'],
			'binding_fingerprint'                => $input['binding_fingerprint'],
			'source_object_id'                   => $input['source_object_id'],
			'source_configuration_generation'    => $input['source_configuration_generation'],
			'source_object_observation_revision' => $input['source_object_observation_revision'],
			'expected_size_bytes'                => $input['expected_size_bytes'],
			'expected_etag_fingerprint'          => $input['expected_etag_fingerprint'],
			'admission_fingerprint'              => $input['admission']['admission_fingerprint'],
			'created_by'                         => $input['actor_id'],
		);
		try {
			$proof = Free_Library_Direct_Source_Delivery_Proof_Contract::materialize_proof( $base );
			if ( ! is_array( $proof ) ) {
				return null;
			}
			$validated = Free_Library_Direct_Source_Delivery_Proof_Contract::validate_complete_proof( $proof );
			return is_array( $validated ) ? $validated : null;
		} catch ( Throwable $exception ) {
			return null;
		}
	}

	/**
	 * Build and validate the per-site table-name map.
	 *
	 * @return array<string,string>|null Validated table-name map, or null if a name is invalid.
	 */
	private function tables(): ?array {
		$tables = array(
			'bindings'       => $this->table_prefix . 'catalogue_asset_bindings',
			'objects'        => $this->table_prefix . 'source_objects',
			'sources'        => $this->table_prefix . 'catalogue_sources',
			'configurations' => $this->table_prefix . 'source_configurations',
			'proofs'         => $this->table_prefix . 'direct_source_proof',
			'items'          => $this->table_prefix . 'items',
			'versions'       => $this->table_prefix . 'item_versions',
		);
		foreach ( $tables as $table ) {
			if ( ! preg_match( '/^[A-Za-z0-9_]+$/D', $table ) || strlen( $table ) > 64 ) {
				return null;
			}
		}
		return $tables;
	}

	/**
	 * Read the binding and related rows under the database row lock.
	 *
	 * @param array<string,string> $tables Validated per-site table-name map.
	 * @param string               $binding_id Binding UUID used to load the locked relation snapshot.
	 * @return array<string,mixed>|null|false Matched row, null when absent, or false on a database error.
	 */
	private function binding_snapshot( array $tables, string $binding_id ) {
		$sql = "SELECT b.binding_uuid, b.item_id AS binding_item_id, b.item_version_id AS binding_item_version_id, b.asset_kind AS binding_asset_kind, b.source_object_uuid AS binding_source_object_uuid, b.managed_blob_uuid AS binding_managed_blob_uuid, b.source_configuration_generation AS binding_generation, b.binding_revision, b.binding_fingerprint, b.state AS binding_state, iv.id AS version_id, iv.item_id AS version_item_id, i.id AS item_id, so.object_uuid, so.id AS object_numeric_id, so.source_id AS object_source_id, so.source_configuration_generation AS object_generation, so.observation_revision AS object_observation_revision, so.observation_state AS object_observation_state, so.size_bytes AS object_size_bytes, so.etag_fingerprint AS object_etag_fingerprint, s.id AS source_numeric_id, s.source_uuid, s.source_type, s.enabled AS source_enabled, s.configuration_ref AS source_configuration_ref, s.configuration_generation AS source_generation, s.readiness_state AS source_readiness_state, c.configuration_ref AS config_ref, c.source_uuid AS config_source_uuid, c.source_type AS config_source_type, c.configuration_schema_version AS config_schema_version, c.configuration_generation AS config_generation, c.payload AS config_payload, c.payload_fingerprint AS config_payload_fingerprint FROM {$tables['bindings']} b LEFT JOIN {$tables['versions']} iv ON iv.id = b.item_version_id LEFT JOIN {$tables['items']} i ON i.id = b.item_id LEFT JOIN {$tables['objects']} so ON so.object_uuid = b.source_object_uuid LEFT JOIN {$tables['sources']} s ON s.id = so.source_id LEFT JOIN {$tables['configurations']} c ON c.configuration_ref = s.configuration_ref WHERE b.binding_uuid = %s LIMIT 1 FOR UPDATE";
		return $this->row( $sql, array( $binding_id ) );
	}

	/**
	 * Read one proof row by binding UUID under the database row lock.
	 *
	 * @param array<string,string> $tables Validated per-site table-name map.
	 * @param string               $binding_id Binding UUID used to find the proof row.
	 * @return array<string,mixed>|null|false Matched proof row, null when absent, or false on a database error.
	 */
	private function proof_by_binding( array $tables, string $binding_id ) {
		return $this->row( "SELECT id, binding_uuid, proof_contract_version, binding_revision, binding_fingerprint, source_object_uuid, source_configuration_generation, source_object_observation_revision, expected_size_bytes, expected_etag_fingerprint, admission_fingerprint, proof_fingerprint, created_by, created_at FROM {$tables['proofs']} WHERE binding_uuid = %s LIMIT 1 FOR UPDATE", array( $binding_id ) );
	}

	/**
	 * Read one proof row by fingerprint under the database row lock.
	 *
	 * @param array<string,string> $tables Validated per-site table-name map.
	 * @param string               $fingerprint Proof fingerprint used to find the proof row.
	 * @return array<string,mixed>|null|false Matched proof row, null when absent, or false on a database error.
	 */
	private function proof_by_fingerprint( array $tables, string $fingerprint ) {
		return $this->row( "SELECT id, binding_uuid, proof_contract_version, binding_revision, binding_fingerprint, source_object_uuid, source_configuration_generation, source_object_observation_revision, expected_size_bytes, expected_etag_fingerprint, admission_fingerprint, proof_fingerprint, created_by, created_at FROM {$tables['proofs']} WHERE proof_fingerprint = %s LIMIT 1 FOR UPDATE", array( $fingerprint ) );
	}

	/**
	 * Insert one proof through the prepared database write.
	 *
	 * @param array<string,string> $tables Validated per-site table-name map.
	 * @param array<string,mixed>  $proof Validated proof fields to insert.
	 * @param string               $timestamp Creation timestamp recorded for the proof.
	 * @param string               $source_object_uuid Source-object UUID from the proved binding snapshot.
	 * @return bool Whether the write received the required acknowledgment without a database error.
	 */
	private function insert_proof( array $tables, array $proof, string $timestamp, string $source_object_uuid ): bool {
		return $this->write( "INSERT INTO {$tables['proofs']} (binding_uuid, proof_contract_version, binding_revision, binding_fingerprint, source_object_uuid, source_configuration_generation, source_object_observation_revision, expected_size_bytes, expected_etag_fingerprint, admission_fingerprint, proof_fingerprint, created_by, created_at) VALUES (%s, %d, %d, %s, %s, %d, %d, %d, %s, %s, %s, %d, %s)", array( $proof['binding_id'], $proof['proof_contract_version'], $proof['binding_revision'], $proof['binding_fingerprint'], $source_object_uuid, $proof['source_configuration_generation'], $proof['source_object_observation_revision'], $proof['expected_size_bytes'], $proof['expected_etag_fingerprint'], $proof['admission_fingerprint'], $proof['proof_fingerprint'], $proof['created_by'], $timestamp ) );
	}

	/**
	 * Compare the stored proof and creation time with the expected values.
	 *
	 * @param array<string,mixed> $row Read-back proof row.
	 * @param array<string,mixed> $proof Expected normalized proof fields.
	 * @param string              $timestamp Timestamp supplied for the insert.
	 * @return bool Whether the stored proof and creation timestamp match.
	 */
	private function same_persisted_proof( array $row, array $proof, string $timestamp ): bool {
		$complete = $this->complete_proof_from_row( $row );
		return null !== $complete && $complete === $proof && $timestamp === $row['created_at'];
	}

	/**
	 * Build the result for an exact proof replay or a conflicting row.
	 *
	 * @param array<string,mixed> $row Previously persisted proof row.
	 * @param array<string,mixed> $proof Expected normalized proof fields.
	 * @param string              $binding_id Binding UUID associated with the proof.
	 * @param string              $operation Operation name for the result envelope.
	 * @return array<string,mixed> Finite result for the proof replay.
	 */
	private function replay_result( array $row, array $proof, string $binding_id, string $operation = 'record' ): array {
		$complete = $this->complete_proof_from_row( $row );
		if ( null === $complete || $complete !== $proof || ! self::valid_timestamp( $row['created_at'] ) ) {
			return self::failure( 'conflict', 'conflict', $operation );
		}
		return self::success( $binding_id, $proof['proof_fingerprint'], $operation );
	}

	/**
	 * Extract and validate the complete proof from a database row.
	 *
	 * @param array<string,mixed> $row Persisted proof row to validate and normalize.
	 * @return array<string,mixed>|null Normalized complete proof, or null when the row is invalid.
	 */
	private function complete_proof_from_row( array $row ): ?array {
		$keys = array( 'id', 'binding_uuid', 'proof_contract_version', 'binding_revision', 'binding_fingerprint', 'source_object_uuid', 'source_configuration_generation', 'source_object_observation_revision', 'expected_size_bytes', 'expected_etag_fingerprint', 'admission_fingerprint', 'proof_fingerprint', 'created_by', 'created_at' );
		if ( array_keys( $row ) !== $keys ) {
			return null;
		}
		$proof = array(
			'proof_contract_version'             => self::positive_db( $row['proof_contract_version'] ),
			'binding_id'                         => $row['binding_uuid'],
			'binding_revision'                   => self::positive_db( $row['binding_revision'] ),
			'binding_fingerprint'                => $row['binding_fingerprint'],
			'source_object_id'                   => $row['source_object_uuid'],
			'source_configuration_generation'    => self::positive_db( $row['source_configuration_generation'] ),
			'source_object_observation_revision' => self::positive_db( $row['source_object_observation_revision'] ),
			'expected_size_bytes'                => self::nonnegative_db( $row['expected_size_bytes'] ),
			'expected_etag_fingerprint'          => $row['expected_etag_fingerprint'],
			'admission_fingerprint'              => $row['admission_fingerprint'],
			'created_by'                         => self::positive_db( $row['created_by'] ),
			'proof_fingerprint'                  => $row['proof_fingerprint'],
		);
		if ( null === self::positive_db( $row['id'] ) || null === $proof['proof_contract_version'] || null === $proof['binding_revision'] || null === $proof['source_configuration_generation'] || null === $proof['source_object_observation_revision'] || null === $proof['expected_size_bytes'] || null === $proof['created_by'] || ! self::valid_timestamp( $row['created_at'] ) ) {
			return null;
		}
		try {
			$validated = Free_Library_Direct_Source_Delivery_Proof_Contract::validate_complete_proof( $proof );
		} catch ( Throwable $exception ) {
			return null;
		}
		return is_array( $validated ) ? $validated : null;
	}

	/**
	 * Check whether the read-only schema verifier reports source schema v11 ready.
	 *
	 * @return array<string,mixed>|null Null when the verifier reports ready, otherwise a finite unavailable result.
	 */
	private function schema_ready(): ?array {
		try {
			$report = null === $this->schema_verifier ? null : ( is_callable( $this->schema_verifier ) ? call_user_func( $this->schema_verifier ) : $this->schema_verifier->verify() );
		} catch ( Throwable $exception ) {
			$report = null;
		}
		$valid = is_array( $report ) && true === ( $report['verified'] ?? null ) && 'verify' === ( $report['phase'] ?? null ) && self::SOURCE_SCHEMA_VERSION === ( $report['schema_version'] ?? null ) && self::SOURCE_SCHEMA_VERSION === ( $report['target_schema_version'] ?? null ) && 'verified' === ( $report['status'] ?? null ) && 'verified' === ( $report['phase_state'] ?? null ) && 'ready' === ( $report['schema_state'] ?? null ) && 'valid' === ( $report['marker_state'] ?? null ) && 'ready' === ( $report['marker_status'] ?? null ) && self::SOURCE_SCHEMA_VERSION === ( $report['marker_schema_version'] ?? null ) && array() === ( $report['writes']['tables'] ?? null ) && array() === ( $report['writes']['options'] ?? null ) && array() === ( $report['errors'] ?? null );
		return $valid ? null : self::failure( 'not_ready', 'unavailable' );
	}


	/**
	 * Run a prepared row query and preserve the no-row versus database-error result.
	 *
	 * @param string           $sql SQL statement prepared with the supplied values.
	 * @param array<int,mixed> $args Ordered values bound to the statement.
	 * @return array<string,mixed>|null|false Matched row, null when absent, or false on a database error.
	 */
	private function row( string $sql, array $args ) {
		try {
			/* phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table identifiers are constructor-validated; values are bound immediately below. */
			$query = $this->wpdb->prepare( $sql, $args );
			if ( ! is_string( $query ) || '' === $query ) {
				return false;
			}
			$this->clear_error();
			/* phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above. */
			$result = $this->wpdb->get_row( $query, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
		} catch ( Throwable $exception ) {
			return false;
		}
		return $this->has_error() ? false : ( null === $result ? null : ( is_array( $result ) ? $result : false ) );
	}

	/**
	 * Run a prepared write and check its native row-count acknowledgment.
	 *
	 * @param string           $sql SQL statement prepared with the supplied values.
	 * @param array<int,mixed> $args Ordered values bound to the statement.
	 * @return bool Whether the database acknowledged exactly one written row without an error.
	 */
	private function write( string $sql, array $args ): bool {
		try {
			/* phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table identifiers are constructor-validated; values are bound immediately below. */
			$query = $this->wpdb->prepare( $sql, $args );
			$this->clear_error();
			/* phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above. */
			$result = $this->wpdb->query( $query );
		} catch ( Throwable $exception ) {
			return false;
		}
		return 1 === $result && ! $this->has_error();
	}

	/**
	 * Clear the connection last-error field when that property exists.
	 */
	private function clear_error(): void {
		if ( property_exists( $this->wpdb, 'last_error' ) ) {
			$this->wpdb->last_error = '';
		}
	}

	/**
	 * Check whether the connection has a non-empty last-error field.
	 *
	 * @return bool Whether the connection has a non-empty last-error field.
	 */
	private function has_error(): bool {
		return property_exists( $this->wpdb, 'last_error' ) && '' !== (string) $this->wpdb->last_error;
	}

	/**
	 * Obtain and validate a UTC SQL timestamp from the configured clock.
	 *
	 * @return string|null Validated UTC SQL timestamp, or null when the clock result is invalid.
	 */
	private function now(): ?string {
		try {
			$value = call_user_func( $this->clock );
		} catch ( Throwable $exception ) {
			return null;
		}
		return is_string( $value ) && self::valid_timestamp( $value ) ? $value : null;
	}

	/**
	 * Normalize a positive database integer value.
	 *
	 * @param mixed $value Value to validate against the method contract.
	 * @return int|null Positive integer value, or null when invalid.
	 */
	private static function positive_db( $value ): ?int {
		$normalized = self::nonnegative_db( $value );
		return null !== $normalized && 0 < $normalized ? $normalized : null;
	}

	/**
	 * Normalize a nonnegative integer value within the configured maximum.
	 *
	 * @param mixed $value Value to validate against the method contract.
	 * @return int|null Nonnegative integer value, or null when invalid or above the configured maximum.
	 */
	private static function nonnegative_db( $value ): ?int {
		if ( is_int( $value ) ) {
			return $value >= 0 && $value <= self::MAX_IDENTIFIER ? $value : null;
		}
		if ( ! is_string( $value ) || 1 !== preg_match( '/^(0|[1-9][0-9]*)$/D', $value ) ) {
			return null;
		}
		$integer = (int) $value;
		return $integer >= 0 && $integer <= self::MAX_IDENTIFIER && (string) $integer === $value ? $integer : null;
	}

	/**
	 * Check for a lowercase canonical UUID value.
	 *
	 * @param mixed $value Value to validate against the method contract.
	 * @return bool Whether the value is a lowercase canonical UUID.
	 */
	private static function valid_uuid( $value ): bool {
		return is_string( $value ) && strtolower( $value ) === $value && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value );
	}

	/**
	 * Check for a lowercase 64-character hexadecimal value.
	 *
	 * @param mixed $value Value to validate against the method contract.
	 * @return bool Whether the value is a lowercase 64-character hexadecimal string.
	 */
	private static function valid_hash( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value );
	}

	/**
	 * Check the configuration reference prefix, characters, and length.
	 *
	 * @param mixed $value Value to validate against the method contract.
	 * @return bool Whether the value matches the configuration reference format.
	 */
	private static function valid_configuration_ref( $value ): bool {
		return is_string( $value ) && strlen( $value ) <= 64 && 1 === preg_match( '/^cfg_v1_[A-Za-z0-9_-]+$/D', $value );
	}

	/**
	 * Check the UTC SQL timestamp format and calendar round-trip.
	 *
	 * @param mixed $value Value to validate against the method contract.
	 * @return bool Whether the value matches the accepted UTC timestamp format.
	 */
	private static function valid_timestamp( $value ): bool {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value ) || 1000 > (int) substr( $value, 0, 4 ) ) {
			return false;
		}
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, new DateTimeZone( 'UTC' ) );
		return false !== $date && $date->format( 'Y-m-d H:i:s' ) === $value;
	}

	/**
	 * Build the accepted delivery-proof result.
	 *
	 * @param string $binding_id Binding UUID associated with the accepted proof.
	 * @param string $proof_fingerprint Fingerprint of the accepted proof.
	 * @param string $operation Operation name for the result envelope.
	 * @return array<string,mixed> Finite accepted delivery-proof result.
	 */
	private static function success( string $binding_id, string $proof_fingerprint, string $operation = 'record' ): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'operation'      => $operation,
			'state'          => 'ok',
			'reason_code'    => 'accepted',
			'proof_ref'      => array(
				'schema_version'    => self::SCHEMA_VERSION,
				'binding_id'        => $binding_id,
				'proof_fingerprint' => $proof_fingerprint,
			),
		);
	}

	/**
	 * Build a finite delivery-proof failure result.
	 *
	 * @param string $reason Finite failure reason code.
	 * @param string $state Result state to include.
	 * @param string $operation Operation name for the result envelope.
	 * @return array<string,mixed> Finite failure result envelope.
	 */
	private static function failure( string $reason, string $state = 'failed', string $operation = 'record' ): array {
		$states  = array( 'ok', 'conflict', 'failed', 'unavailable' );
		$reasons = array( 'accepted', 'invalid_request', 'not_ready', 'not_found', 'stale_generation', 'conflict', 'transient_failure', 'permanent_failure' );
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'operation'      => $operation,
			'state'          => in_array( $state, $states, true ) ? $state : 'failed',
			'reason_code'    => in_array( $reason, $reasons, true ) ? $reason : 'transient_failure',
			'proof_ref'      => null,
		);
	}
}
