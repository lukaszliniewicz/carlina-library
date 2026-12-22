<?php
/**
 * Read-only resolver for the server-authoritative catalogue asset binding.
 *
 * This boundary deliberately resolves one persisted binding and its current
 * target in one database snapshot.  It does not evaluate policy, open bytes,
 * call a connector or blob store, or write readiness/cache state.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Canonical_JSON' ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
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
if ( ! class_exists( 'Free_Library_Source_Boundary_Storage' ) ) {
	require_once __DIR__ . '/class-free-library-source-boundary-storage.php';
}
if ( ! class_exists( 'Free_Library_Database' ) ) {
	require_once dirname( __DIR__ ) . '/class-free-library-database.php';
}

/** Resolves current catalogue asset bindings from their persisted records. */
final class Free_Library_Catalogue_Asset_Resolver {
	/** Result envelope schema version. */
	const RESULT_SCHEMA_VERSION = 1;
	/** Required source-boundary schema version. */
	const SOURCE_SCHEMA_VERSION = 14;

	/** Optional timestamp provider used for resolver results.
	 *
	 * @var callable|null
	 */
	private $clock;

	/** Optional read-only source-schema verifier.
	 *
	 * @var callable|null
	 */
	private $schema_verifier;

	/**
	 * Set optional providers used by this resolver.
	 *
	 * @param callable|null $clock Returns a UTC `Y-m-d H:i:s` timestamp.
	 * @param callable|null $schema_verifier Read-only source-schema verification.
	 */
	public function __construct( $clock = null, $schema_verifier = null ) {
		$this->clock           = is_callable( $clock ) ? $clock : null;
		$this->schema_verifier = is_callable( $schema_verifier ) ? $schema_verifier : null;
	}

	/**
	 * Resolve one exact, opaque catalogue binding reference.
	 *
	 * @param array<string,mixed> $binding_ref Validated by the binding contract before use.
	 * @return array<string,mixed> Finite result describing the current binding resolution.
	 */
	public function resolve( array $binding_ref ): array {
		$validated = self::validate_binding_ref( $binding_ref );
		if ( null === $validated ) {
			return self::result( 'failed', 'invalid_request', null );
		}

		$schema = $this->verify_schema();
		if ( 'ready' !== $schema['state'] ) {
			return self::result( 'unavailable', $schema['reason'], null );
		}

		$tables = self::table_names();
		if ( null === $tables ) {
			return self::result( 'unavailable', 'transient_failure', null );
		}

		$row = $this->read_snapshot( $tables, $validated['binding_id'] );
		if ( 'ok' !== $row['state'] ) {
			return self::result( $row['state'], $row['reason'], null );
		}
		if ( null === $row['row'] ) {
			return self::result( 'failed', 'not_found', null );
		}

		$binding = $this->resolve_row( $row['row'], $validated );
		if ( 'ok' !== $binding['state'] ) {
			return self::result( $binding['state'], $binding['reason'], null );
		}

		$resolved_at = $this->now();
		if ( null === $resolved_at ) {
			return self::result( 'unavailable', 'transient_failure', null );
		}
		$binding['binding']['resolved_at'] = $resolved_at;
		return self::result( 'ok', 'accepted', $binding['binding'] );
	}

	/**
	 * Resolve one exact direct-source binding and immutable delivery proof.
	 *
	 * The accepted target is trusted in-process composition data. It is not a
	 * REST, MCP, job, log, or diagnostic envelope and grants no policy or byte
	 * access by itself.
	 *
	 * @param array<string,mixed> $binding_ref Validated by the binding contract before use.
	 * @return array<string,mixed> Direct-source proof result for trusted in-process composition.
	 */
	public function resolve_direct_source_delivery( array $binding_ref ): array {
		$validated = self::validate_binding_ref( $binding_ref );
		if ( null === $validated ) {
			return self::direct_result( 'failed', 'invalid_request', null );
		}
		$schema = $this->verify_schema();
		if ( 'ready' !== $schema['state'] ) {
			return self::direct_result( 'unavailable', $schema['reason'], null );
		}
		$tables = self::table_names();
		if ( null === $tables ) {
			return self::direct_result( 'unavailable', 'transient_failure', null );
		}
		$row = $this->read_direct_snapshot( $tables, $validated['binding_id'] );
		if ( 'ok' !== $row['state'] ) {
			return self::direct_result( $row['state'], $row['reason'], null );
		}
		if ( null === $row['row'] ) {
			return self::direct_result( 'failed', 'not_found', null );
		}
		$target = $this->resolve_direct_row( $row['row'], $validated );
		if ( 'ok' !== $target['state'] ) {
			return self::direct_result( $target['state'], $target['reason'], null );
		}
		$resolved_at = $this->now();
		if ( null === $resolved_at ) {
			return self::direct_result( 'unavailable', 'transient_failure', null );
		}
		$target['target']['resolved_at'] = $resolved_at;
		return self::direct_result( 'ok', 'accepted', $target['target'] );
	}

	/** Verifies the required source-boundary schema and normalizes its outcome.
	 *
	 * @return array{state:string,reason:string} Readiness state and reason code.
	 */
	private function verify_schema(): array {
		try {
			if ( null !== $this->schema_verifier ) {
				$report = call_user_func( $this->schema_verifier );
			} elseif ( class_exists( 'Free_Library_Source_Boundary_Migration' ) ) {
				$report = Free_Library_Source_Boundary_Migration::verify();
			} else {
				return array(
					'state'  => 'unavailable',
					'reason' => 'transient_failure',
				);
			}
		} catch ( Throwable $exception ) {
			return array(
				'state'  => 'unavailable',
				'reason' => 'transient_failure',
			);
		}

		if ( ! is_array( $report ) || self::SOURCE_SCHEMA_VERSION !== ( $report['schema_version'] ?? null ) ) {
			return array(
				'state'  => 'unavailable',
				'reason' => 'transient_failure',
			);
		}
		if ( true === ( $report['verified'] ?? null ) && 'verified' === ( $report['status'] ?? null ) ) {
			return array(
				'state'  => 'ready',
				'reason' => 'accepted',
			);
		}
		if ( 'unavailable' === ( $report['status'] ?? null ) || 'unavailable' === ( $report['schema_state'] ?? null ) ) {
			return array(
				'state'  => 'unavailable',
				'reason' => 'transient_failure',
			);
		}
		return array(
			'state'  => 'unavailable',
			'reason' => 'not_ready',
		);
	}

	/**
	 * Read the coherent binding/target snapshot through one prepared SELECT.
	 *
	 * @param array<string,string> $tables Validated logical table-name map.
	 * @param string               $binding_id Opaque binding identifier to read.
	 * @return array{state:string,reason:string,row?:array<string,mixed>|null} Snapshot read state and optional row.
	 */
	private function read_snapshot( array $tables, string $binding_id ): array {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'get_row' ) ) {
			return array(
				'state'  => 'unavailable',
				'reason' => 'transient_failure',
			);
		}
		$query = "SELECT
			b.binding_uuid AS binding_id,
			b.item_id AS binding_item_id,
			b.item_version_id AS binding_item_version_id,
			b.asset_kind AS binding_asset_kind,
			b.source_object_uuid AS binding_source_object_id,
			b.managed_blob_uuid AS binding_managed_blob_id,
			b.source_configuration_generation AS binding_generation,
			b.binding_revision,
			b.binding_fingerprint,
			b.state AS binding_state,
			iv.id AS item_version_id,
			iv.item_id AS version_item_id,
			i.id AS item_id,
			so.object_uuid AS object_id,
			so.source_id AS object_source_numeric_id,
			so.source_configuration_generation AS object_generation,
			so.identity_kind,
			so.identity_fingerprint,
			so.locator_ref,
			so.locator_fingerprint,
			so.observation_revision,
			so.observation_state,
			s.id AS source_numeric_id,
			s.source_uuid AS source_id,
			s.source_type,
			s.enabled,
			s.configuration_ref,
			s.configuration_generation,
			s.readiness_state,
			c.configuration_ref AS config_ref,
			c.source_uuid AS config_source_id,
			c.source_type AS config_source_type,
			c.configuration_schema_version AS config_schema_version,
			c.configuration_generation AS config_generation,
			c.payload AS config_payload,
			c.payload_fingerprint AS config_payload_fingerprint,
			mb.blob_uuid AS blob_id,
			mb.store_kind,
			mb.integrity_algorithm,
			mb.integrity_fingerprint,
			mb.lifecycle_state
		FROM {$tables['catalogue_asset_bindings']} b
		LEFT JOIN {$tables['item_versions']} iv ON iv.id = b.item_version_id
		LEFT JOIN {$tables['items']} i ON i.id = b.item_id
		LEFT JOIN {$tables['source_objects']} so ON so.object_uuid = b.source_object_uuid
		LEFT JOIN {$tables['catalogue_sources']} s ON s.id = so.source_id
		LEFT JOIN {$tables['source_configurations']} c ON c.configuration_ref = s.configuration_ref
		LEFT JOIN {$tables['managed_blobs']} mb ON mb.blob_uuid = b.managed_blob_uuid
		WHERE b.binding_uuid = %s
		LIMIT 1";
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Every identifier comes from validated canonical table owners; the binding UUID is bound below.
			$prepared = $wpdb->prepare( $query, $binding_id );
			if ( ! is_string( $prepared ) || '' === $prepared ) {
				return array(
					'state'  => 'unavailable',
					'reason' => 'transient_failure',
				);
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The query is prepared immediately above.
			$row = $wpdb->get_row( $prepared, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
		} catch ( Throwable $exception ) {
			return array(
				'state'  => 'unavailable',
				'reason' => 'transient_failure',
			);
		}
		if ( ! empty( $wpdb->last_error ) ) {
			return array(
				'state'  => 'unavailable',
				'reason' => 'transient_failure',
			);
		}
		if ( null === $row || false === $row ) {
			return array(
				'state'  => 'ok',
				'reason' => 'accepted',
				'row'    => null,
			);
		}
		if ( ! is_array( $row ) ) {
			return array(
				'state'  => 'failed',
				'reason' => 'permanent_failure',
			);
		}
		return array(
			'state'  => 'ok',
			'reason' => 'accepted',
			'row'    => $row,
		);
	}

	/**
	 * Read the coherent direct-binding/proof snapshot through one prepared
	 * SELECT without changing the ordinary resolver query or result.
	 *
	 * @param array<string,string> $tables Validated logical table-name map.
	 * @param string               $binding_id Opaque binding identifier to read.
	 * @return array{state:string,reason:string,row?:array<string,mixed>|null} Direct-proof snapshot read state and optional row.
	 */
	private function read_direct_snapshot( array $tables, string $binding_id ): array {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'get_row' ) ) {
			return array(
				'state'  => 'unavailable',
				'reason' => 'transient_failure',
			);
		}
		$query = "SELECT
			b.binding_uuid AS binding_id,
			b.item_id AS binding_item_id,
			b.item_version_id AS binding_item_version_id,
			b.asset_kind AS binding_asset_kind,
			b.source_object_uuid AS binding_source_object_id,
			b.managed_blob_uuid AS binding_managed_blob_id,
			b.source_configuration_generation AS binding_generation,
			b.binding_revision,
			b.binding_fingerprint,
			b.state AS binding_state,
			iv.id AS item_version_id,
			iv.item_id AS version_item_id,
			i.id AS item_id,
			so.object_uuid AS object_id,
			so.source_id AS object_source_numeric_id,
			so.source_configuration_generation AS object_generation,
			so.identity_kind,
			so.identity_fingerprint,
			so.locator_ref,
			so.locator_fingerprint,
			so.observation_revision,
			so.observation_state,
			so.size_bytes AS object_size_bytes,
			so.etag_fingerprint AS object_etag_fingerprint,
			s.id AS source_numeric_id,
			s.source_uuid AS source_id,
			s.source_type,
			s.enabled,
			s.configuration_ref,
			s.configuration_generation,
			s.readiness_state,
			c.configuration_ref AS config_ref,
			c.source_uuid AS config_source_id,
			c.source_type AS config_source_type,
			c.configuration_schema_version AS config_schema_version,
			c.configuration_generation AS config_generation,
			c.payload AS config_payload,
			c.payload_fingerprint AS config_payload_fingerprint,
			mb.blob_uuid AS blob_id,
			mb.store_kind,
			mb.integrity_algorithm,
			mb.integrity_fingerprint,
			mb.lifecycle_state,
			dp.proof_contract_version,
			dp.binding_uuid AS proof_binding_id,
			dp.binding_revision AS proof_binding_revision,
			dp.binding_fingerprint AS proof_binding_fingerprint,
			dp.source_object_uuid AS proof_source_object_id,
			dp.source_configuration_generation AS proof_generation,
			dp.source_object_observation_revision AS proof_observation_revision,
			dp.expected_size_bytes,
			dp.expected_etag_fingerprint,
			dp.admission_fingerprint,
			dp.proof_fingerprint,
			dp.created_by AS proof_created_by,
			dp.created_at AS proof_created_at
		FROM {$tables['catalogue_asset_bindings']} b
		LEFT JOIN {$tables['item_versions']} iv ON iv.id = b.item_version_id
		LEFT JOIN {$tables['items']} i ON i.id = b.item_id
		LEFT JOIN {$tables['source_objects']} so ON so.object_uuid = b.source_object_uuid
		LEFT JOIN {$tables['catalogue_sources']} s ON s.id = so.source_id
		LEFT JOIN {$tables['source_configurations']} c ON c.configuration_ref = s.configuration_ref
		LEFT JOIN {$tables['managed_blobs']} mb ON mb.blob_uuid = b.managed_blob_uuid
		LEFT JOIN {$tables['direct_source_delivery_proofs']} dp ON dp.binding_uuid = b.binding_uuid
		WHERE b.binding_uuid = %s
		LIMIT 1";
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Every identifier comes from canonical table owners; the UUID is bound below.
			$prepared = $wpdb->prepare( $query, $binding_id );
			if ( ! is_string( $prepared ) || '' === $prepared ) {
				return array(
					'state'  => 'unavailable',
					'reason' => 'transient_failure',
				);
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared immediately above.
			$row = $wpdb->get_row( $prepared, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
		} catch ( Throwable $exception ) {
			return array(
				'state'  => 'unavailable',
				'reason' => 'transient_failure',
			);
		}
		if ( ! empty( $wpdb->last_error ) ) {
			return array(
				'state'  => 'unavailable',
				'reason' => 'transient_failure',
			);
		}
		if ( null === $row || false === $row ) {
			return array(
				'state'  => 'ok',
				'reason' => 'accepted',
				'row'    => null,
			);
		}
		if ( ! is_array( $row ) ) {
			return array(
				'state'  => 'failed',
				'reason' => 'permanent_failure',
			);
		}
		return array(
			'state'  => 'ok',
			'reason' => 'accepted',
			'row'    => $row,
		);
	}

	/**
	 * Authenticate the ordinary binding plus its immutable direct proof.
	 *
	 * @param array<string,mixed> $row Snapshot containing binding and proof fields.
	 * @param array<string,mixed> $ref Validated binding reference.
	 * @return array{state:string,reason:string,target?:array<string,mixed>} Proof result and accepted target when present.
	 */
	private function resolve_direct_row( array $row, array $ref ): array {
		$proof_fields = array(
			'object_size_bytes',
			'object_etag_fingerprint',
			'proof_contract_version',
			'proof_binding_id',
			'proof_binding_revision',
			'proof_binding_fingerprint',
			'proof_source_object_id',
			'proof_generation',
			'proof_observation_revision',
			'expected_size_bytes',
			'expected_etag_fingerprint',
			'admission_fingerprint',
			'proof_fingerprint',
			'proof_created_by',
			'proof_created_at',
		);
		if ( ! self::exact_keys( $row, array_merge( self::snapshot_fields(), $proof_fields ) ) ) {
			return array(
				'state'  => 'failed',
				'reason' => 'permanent_failure',
			);
		}
		$ordinary = array();
		foreach ( self::snapshot_fields() as $field ) {
			$ordinary[ $field ] = $row[ $field ];
		}
		$resolved = $this->resolve_row( $ordinary, $ref );
		if ( 'ok' !== $resolved['state'] ) {
			return array(
				'state'  => $resolved['state'],
				'reason' => $resolved['reason'],
			);
		}
		if ( 'source_object' !== ( $resolved['binding']['asset_kind'] ?? null ) || null === $row['proof_binding_id'] ) {
			return array(
				'state'  => 'failed',
				'reason' => 'not_found',
			);
		}
		foreach ( array( 'object_size_bytes', 'proof_contract_version', 'proof_binding_revision', 'proof_generation', 'proof_observation_revision', 'expected_size_bytes', 'proof_created_by' ) as $numeric_field ) {
			$normalized = self::bounded_database_int( $row[ $numeric_field ] );
			if ( null === $normalized ) {
				return array(
					'state'  => 'failed',
					'reason' => 'permanent_failure',
				);
			}
			$row[ $numeric_field ] = $normalized;
		}
		if ( ! self::valid_timestamp( $row['proof_created_at'] ) ) {
			return array(
				'state'  => 'failed',
				'reason' => 'permanent_failure',
			);
		}
		$proof           = array(
			'proof_contract_version'             => $row['proof_contract_version'],
			'binding_id'                         => $row['proof_binding_id'],
			'binding_revision'                   => $row['proof_binding_revision'],
			'binding_fingerprint'                => $row['proof_binding_fingerprint'],
			'source_object_id'                   => $row['proof_source_object_id'],
			'source_configuration_generation'    => $row['proof_generation'],
			'source_object_observation_revision' => $row['proof_observation_revision'],
			'expected_size_bytes'                => $row['expected_size_bytes'],
			'expected_etag_fingerprint'          => $row['expected_etag_fingerprint'],
			'admission_fingerprint'              => $row['admission_fingerprint'],
			'created_by'                         => $row['proof_created_by'],
			'proof_fingerprint'                  => $row['proof_fingerprint'],
		);
		$validated_proof = Free_Library_Direct_Source_Delivery_Proof_Contract::validate_complete_proof( $proof );
		if ( null === $validated_proof ) {
			return array(
				'state'  => 'failed',
				'reason' => 'permanent_failure',
			);
		}
		$binding = $resolved['binding'];
		$source  = $binding['asset_ref'];
		if ( $validated_proof['binding_id'] !== $binding['binding_id']
			|| $validated_proof['binding_revision'] !== $binding['binding_revision']
			|| ! hash_equals( $validated_proof['binding_fingerprint'], $binding['binding_fingerprint'] )
			|| $validated_proof['source_object_id'] !== $row['object_id']
			|| $validated_proof['source_configuration_generation'] !== $source['source_configuration_generation']
			|| $validated_proof['source_object_observation_revision'] !== $source['observation_revision']
			|| $validated_proof['expected_size_bytes'] !== $row['object_size_bytes']
			|| ! hash_equals( $validated_proof['expected_etag_fingerprint'], (string) $row['object_etag_fingerprint'] )
		) {
			return array(
				'state'  => 'conflict',
				'reason' => 'conflict',
			);
		}
		$admission_material = array(
			'schema_version'                  => 1,
			'source_uuid'                     => $row['source_id'],
			'source_type'                     => $row['source_type'],
			'source_configuration_generation' => $source['source_configuration_generation'],
			'ownership_model'                 => 'externally_owned',
			'retention_responsibility'        => 'operator_retained',
			'read_only'                       => true,
			'direct_delivery'                 => true,
			'library_delete_authority'        => false,
		);
		$expected_admission = Free_Library_Direct_Source_Admission_Contract::admission_fingerprint( $admission_material );
		if ( null === $expected_admission || ! hash_equals( $expected_admission, $validated_proof['admission_fingerprint'] ) ) {
			return array(
				'state'  => 'conflict',
				'reason' => 'conflict',
			);
		}
		return array(
			'state'  => 'ok',
			'reason' => 'accepted',
			'target' => array(
				'schema_version'      => self::RESULT_SCHEMA_VERSION,
				'binding_id'          => $binding['binding_id'],
				'binding_revision'    => $binding['binding_revision'],
				'binding_fingerprint' => $binding['binding_fingerprint'],
				'subject_kind'        => 'item',
				'subject_id'          => $binding['subject_id'],
				'asset_kind'          => 'source_object',
				'source_ref'          => $source,
				'proof'               => array(
					'proof_contract_version'             => $validated_proof['proof_contract_version'],
					'proof_fingerprint'                  => $validated_proof['proof_fingerprint'],
					'source_object_observation_revision' => $validated_proof['source_object_observation_revision'],
					'expected_size_bytes'                => $validated_proof['expected_size_bytes'],
					'expected_etag_fingerprint'          => $validated_proof['expected_etag_fingerprint'],
					'admission_fingerprint'              => $validated_proof['admission_fingerprint'],
				),
				'resolver_authority'  => 'canonical_direct_source_delivery_proof',
				'resolved_at'         => null,
			),
		);
	}

	/** Validates the persisted binding and resolves its current target.
	 *
	 * @param array<string,mixed> $row Snapshot row for one binding and target.
	 * @param array<string,mixed> $ref Validated binding reference.
	 * @return array{state:string,reason:string,binding?:array<string,mixed>} Resolution state and binding when accepted.
	 */
	private function resolve_row( array $row, array $ref ): array {
		$fields = self::snapshot_fields();
		if ( ! self::exact_keys( $row, $fields ) ) {
			return array(
				'state'  => 'failed',
				'reason' => 'permanent_failure',
			);
		}
		foreach ( array( 'binding_item_id', 'binding_item_version_id', 'binding_generation', 'binding_revision', 'item_version_id', 'version_item_id', 'item_id', 'object_source_numeric_id', 'object_generation', 'observation_revision', 'source_numeric_id', 'enabled', 'configuration_generation', 'config_schema_version', 'config_generation' ) as $numeric_field ) {
			if ( null !== $row[ $numeric_field ] ) {
				$normalized = self::database_int( $row[ $numeric_field ] );
				if ( null !== $normalized ) {
					$row[ $numeric_field ] = $normalized;
				}
			}
		}
		$persisted_binding = array(
			'schema_version'                  => self::RESULT_SCHEMA_VERSION,
			'binding_id'                      => $row['binding_id'],
			'binding_revision'                => $row['binding_revision'],
			'item_id'                         => $row['binding_item_id'],
			'item_version_id'                 => $row['binding_item_version_id'],
			'asset_kind'                      => $row['binding_asset_kind'],
			'source_object_id'                => $row['binding_source_object_id'],
			'managed_blob_id'                 => $row['binding_managed_blob_id'],
			'source_configuration_generation' => $row['binding_generation'],
			'state'                           => $row['binding_state'],
			'binding_fingerprint'             => $row['binding_fingerprint'],
		);
		$validated_binding = Free_Library_Catalogue_Asset_Binding_Contract::validate_persisted_binding( $persisted_binding );
		if ( null === $validated_binding ) {
			return array(
				'state'  => 'failed',
				'reason' => 'permanent_failure',
			);
		}
		if ( $row['binding_id'] !== $ref['binding_id'] ) {
			return array(
				'state'  => 'failed',
				'reason' => 'permanent_failure',
			);
		}
		if ( $row['binding_revision'] !== $ref['binding_revision'] || ! hash_equals( $row['binding_fingerprint'], $ref['binding_fingerprint'] ) ) {
			return array(
				'state'  => 'conflict',
				'reason' => 'conflict',
			);
		}
		$stored_map = $validated_binding;
		if ( 'quarantined' === $row['binding_state'] ) {
			return array(
				'state'  => 'failed',
				'reason' => 'quarantined',
			);
		}
		if ( 'active' !== $row['binding_state'] ) {
			return array(
				'state'  => 'failed',
				'reason' => 'permanent_failure',
			);
		}
		if ( null === $row['item_version_id'] || null === $row['item_id'] || null === $row['version_item_id'] ) {
			return array(
				'state'  => 'failed',
				'reason' => 'not_found',
			);
		}
		if ( ! self::positive_int( $row['item_version_id'] ) || ! self::positive_int( $row['item_id'] ) || $row['item_version_id'] !== $row['binding_item_version_id'] || $row['item_id'] !== $row['binding_item_id'] || ! self::positive_int( $row['version_item_id'] ) || $row['version_item_id'] !== $row['binding_item_id'] ) {
			return array(
				'state'  => 'failed',
				'reason' => 'permanent_failure',
			);
		}

		$source_target = null !== $row['binding_source_object_id'];
		$blob_target   = null !== $row['binding_managed_blob_id'];
		if ( ( 'source_object' === $row['binding_asset_kind'] && ( ! $source_target || $blob_target ) ) || ( 'managed_blob' === $row['binding_asset_kind'] && ( $source_target || ! $blob_target ) ) ) {
			return array(
				'state'  => 'failed',
				'reason' => 'permanent_failure',
			);
		}
		if ( 'source_object' === $row['binding_asset_kind'] ) {
			return $this->resolve_source_object( $row, $stored_map );
		}
		return $this->resolve_blob( $row, $stored_map );
	}

	/** Lists the selected fields expected in the ordinary binding snapshot.
	 *
	 * @return array<int,string> Ordered snapshot field names.
	 */
	private static function snapshot_fields(): array {
		return array(
			'binding_id',
			'binding_item_id',
			'binding_item_version_id',
			'binding_asset_kind',
			'binding_source_object_id',
			'binding_managed_blob_id',
			'binding_generation',
			'binding_revision',
			'binding_fingerprint',
			'binding_state',
			'item_version_id',
			'version_item_id',
			'item_id',
			'object_id',
			'object_source_numeric_id',
			'object_generation',
			'identity_kind',
			'identity_fingerprint',
			'locator_ref',
			'locator_fingerprint',
			'observation_revision',
			'observation_state',
			'source_numeric_id',
			'source_id',
			'source_type',
			'enabled',
			'configuration_ref',
			'configuration_generation',
			'readiness_state',
			'config_ref',
			'config_source_id',
			'config_source_type',
			'config_schema_version',
			'config_generation',
			'config_payload',
			'config_payload_fingerprint',
			'blob_id',
			'store_kind',
			'integrity_algorithm',
			'integrity_fingerprint',
			'lifecycle_state',
		);
	}

	/** Resolves the source-object side of a validated catalogue binding.
	 *
	 * @param array<string,mixed> $row Snapshot fields for the bound source object.
	 * @param array<string,mixed> $stored_map Validated persisted binding.
	 * @return array{state:string,reason:string,binding?:array<string,mixed>} Resolution state and binding when accepted.
	 */
	private function resolve_source_object( array $row, array $stored_map ): array {
		if ( null === $row['object_id'] || null === $row['source_id'] || null === $row['config_ref'] ) {
			return array(
				'state'  => 'failed',
				'reason' => 'not_found',
			);
		}
		if ( ! self::valid_uuid( $row['object_id'] ) || $row['object_id'] !== $row['binding_source_object_id'] || ! self::positive_int( $row['object_source_numeric_id'] ) || ! self::positive_int( $row['source_numeric_id'] ) || $row['object_source_numeric_id'] !== $row['source_numeric_id'] || ! self::valid_uuid( $row['source_id'] ) || ! self::valid_source_type( $row['source_type'] ) ) {
			return array(
				'state'  => 'failed',
				'reason' => 'permanent_failure',
			);
		}
		if ( 1 !== self::database_int( $row['enabled'] ) || 'ready' !== $row['readiness_state'] ) {
			return $this->source_state_failure( $row );
		}
		if ( ! self::positive_int( $row['object_generation'] ) || ! self::positive_int( $row['configuration_generation'] ) ) {
			return array(
				'state'  => 'failed',
				'reason' => 'permanent_failure',
			);
		}
		if ( $row['object_generation'] !== $row['configuration_generation'] || $row['object_generation'] !== $stored_map['source_configuration_generation'] ) {
			return array(
				'state'  => 'conflict',
				'reason' => 'stale_generation',
			);
		}
		if ( ! self::valid_configuration_ref( $row['configuration_ref'] ) || $row['configuration_ref'] !== $row['config_ref'] || $row['config_source_id'] !== $row['source_id'] || $row['config_source_type'] !== $row['source_type'] || 1 !== self::database_int( $row['config_schema_version'] ) || ! self::positive_int( $row['config_generation'] ) ) {
			return array(
				'state'  => 'failed',
				'reason' => 'permanent_failure',
			);
		}
		if ( $row['config_generation'] !== $row['configuration_generation'] ) {
			return array(
				'state'  => 'conflict',
				'reason' => 'stale_generation',
			);
		}
		if ( ! is_string( $row['config_payload'] ) || ! self::valid_hash( $row['config_payload_fingerprint'] ) || 'accepted' !== Free_Library_Source_Canonical_JSON::verify_payload( $row['config_payload'], $row['config_payload_fingerprint'] )['state'] ) {
			return array(
				'state'  => 'failed',
				'reason' => 'permanent_failure',
			);
		}
		if ( ! self::valid_identity_kind( $row['identity_kind'] ) || ! self::valid_hash( $row['identity_fingerprint'] ) || ! self::valid_locator( $row['locator_ref'] ) || ! self::valid_hash( $row['locator_fingerprint'] ) || ! self::positive_int( $row['observation_revision'] ) ) {
			return array(
				'state'  => 'failed',
				'reason' => 'permanent_failure',
			);
		}
		if ( 'quarantined' === $row['observation_state'] ) {
			return array(
				'state'  => 'failed',
				'reason' => 'quarantined',
			);
		}
		if ( 'unavailable' !== $row['observation_state'] && 'available' !== $row['observation_state'] ) {
			return array(
				'state'  => 'failed',
				'reason' => 'permanent_failure',
			);
		}
		if ( 'available' !== $row['observation_state'] ) {
			return array(
				'state'  => 'unavailable',
				'reason' => 'not_ready',
			);
		}
		return array(
			'state'   => 'ok',
			'reason'  => 'accepted',
			'binding' => array(
				'schema_version'      => self::RESULT_SCHEMA_VERSION,
				'binding_id'          => $stored_map['binding_id'],
				'binding_revision'    => $stored_map['binding_revision'],
				'binding_fingerprint' => $stored_map['binding_fingerprint'],
				'subject_kind'        => 'item',
				'subject_id'          => $stored_map['item_id'],
				'asset_kind'          => 'source_object',
				'asset_ref'           => array(
					'schema_version'                  => self::RESULT_SCHEMA_VERSION,
					'source_id'                       => $row['source_id'],
					'source_configuration_generation' => (int) $row['object_generation'],
					'identity_kind'                   => $row['identity_kind'],
					'identity_fingerprint'            => $row['identity_fingerprint'],
					'locator_ref'                     => $row['locator_ref'],
					'locator_fingerprint'             => $row['locator_fingerprint'],
					'observation_revision'            => (int) $row['observation_revision'],
				),
				'resolver_authority'  => 'canonical_catalogue_asset_binding',
				'resolved_at'         => null,
			),
		);
	}

	/** Resolves the managed-blob side of a validated catalogue binding.
	 *
	 * @param array<string,mixed> $row Snapshot fields for the bound managed blob.
	 * @param array<string,mixed> $stored_map Validated persisted binding.
	 * @return array{state:string,reason:string,binding?:array<string,mixed>} Resolution state and binding when accepted.
	 */
	private function resolve_blob( array $row, array $stored_map ): array {
		if ( null !== $stored_map['source_configuration_generation'] ) {
			return array(
				'state'  => 'failed',
				'reason' => 'permanent_failure',
			);
		}
		if ( null === $row['blob_id'] ) {
			return array(
				'state'  => 'failed',
				'reason' => 'not_found',
			);
		}
		if ( ! self::valid_uuid( $row['blob_id'] ) || $row['blob_id'] !== $row['binding_managed_blob_id'] || ! self::valid_store_kind( $row['store_kind'] ) || ! self::valid_integrity_algorithm( $row['integrity_algorithm'] ) || ! self::valid_hash( $row['integrity_fingerprint'] ) ) {
			return array(
				'state'  => 'failed',
				'reason' => 'permanent_failure',
			);
		}
		if ( 'pending' === $row['lifecycle_state'] ) {
			return array(
				'state'  => 'unavailable',
				'reason' => 'not_ready',
			);
		}
		if ( 'quarantined' === $row['lifecycle_state'] ) {
			return array(
				'state'  => 'failed',
				'reason' => 'quarantined',
			);
		}
		if ( in_array( $row['lifecycle_state'], array( 'deleting', 'deleted' ), true ) ) {
			return array(
				'state'  => 'failed',
				'reason' => 'permanent_failure',
			);
		}
		if ( 'available' !== $row['lifecycle_state'] ) {
			return array(
				'state'  => 'failed',
				'reason' => 'permanent_failure',
			);
		}
		return array(
			'state'   => 'ok',
			'reason'  => 'accepted',
			'binding' => array(
				'schema_version'      => self::RESULT_SCHEMA_VERSION,
				'binding_id'          => $stored_map['binding_id'],
				'binding_revision'    => $stored_map['binding_revision'],
				'binding_fingerprint' => $stored_map['binding_fingerprint'],
				'subject_kind'        => 'item',
				'subject_id'          => $stored_map['item_id'],
				'asset_kind'          => 'managed_blob',
				'asset_ref'           => array(
					'schema_version'  => self::RESULT_SCHEMA_VERSION,
					'blob_id'         => $row['blob_id'],
					'store_kind'      => $row['store_kind'],
					'integrity'       => array(
						'algorithm'   => $row['integrity_algorithm'],
						'fingerprint' => $row['integrity_fingerprint'],
					),
					'lifecycle_state' => $row['lifecycle_state'],
				),
				'resolver_authority'  => 'canonical_catalogue_asset_binding',
				'resolved_at'         => null,
			),
		);
	}

	/** Maps source enabled/readiness fields to a resolution failure.
	 *
	 * @param array<string,mixed> $row Snapshot row with source state fields.
	 * @return array{state:string,reason:string} Failure state and reason code.
	 */
	private function source_state_failure( array $row ): array {
		$enabled = self::database_int( $row['enabled'] );
		if ( null === $enabled || ! in_array( $enabled, array( 0, 1 ), true ) || ! is_string( $row['readiness_state'] ) ) {
			return array(
				'state'  => 'failed',
				'reason' => 'permanent_failure',
			);
		}
		if ( 0 === $enabled || in_array( $row['readiness_state'], array( 'unavailable', 'disabled', 'incompatible' ), true ) ) {
			return array(
				'state'  => 'unavailable',
				'reason' => 'not_ready',
			);
		}
		if ( 'quarantined' === $row['readiness_state'] ) {
			return array(
				'state'  => 'failed',
				'reason' => 'quarantined',
			);
		}
		return array(
			'state'  => 'failed',
			'reason' => 'permanent_failure',
		);
	}

	/** Returns a valid UTC timestamp from the optional clock or system clock.
	 *
	 * @return string|null Timestamp in `Y-m-d H:i:s` format, or null when invalid.
	 */
	private function now(): ?string {
		try {
			$value = null !== $this->clock ? call_user_func( $this->clock ) : gmdate( 'Y-m-d H:i:s' );
		} catch ( Throwable $exception ) {
			return null;
		}
		return is_string( $value ) && 1 === preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value ) ? $value : null;
	}

	/**
	 * Builds the finite ordinary binding-resolution result envelope.
	 *
	 * @param string                   $state Resolution state.
	 * @param string                   $reason Resolution reason code.
	 * @param array<string,mixed>|null $binding Resolved binding, when accepted.
	 * @return array<string,mixed> Ordinary resolver result.
	 */
	private static function result( string $state, string $reason, ?array $binding ): array {
		$states  = array( 'ok', 'failed', 'conflict', 'unavailable' );
		$reasons = array( 'accepted', 'invalid_request', 'not_ready', 'stale_generation', 'conflict', 'transient_failure', 'permanent_failure', 'quarantined', 'not_found' );
		return array(
			'schema_version' => self::RESULT_SCHEMA_VERSION,
			'operation'      => 'resolve',
			'state'          => in_array( $state, $states, true ) ? $state : 'failed',
			'reason_code'    => in_array( $reason, $reasons, true ) ? $reason : 'transient_failure',
			'binding'        => $binding,
		);
	}

	/**
	 * Builds the finite direct-source delivery proof result envelope.
	 *
	 * @param string                   $state Resolution state.
	 * @param string                   $reason Resolution reason code.
	 * @param array<string,mixed>|null $target Accepted direct-source target, when present.
	 * @return array<string,mixed> Direct-source resolver result.
	 */
	private static function direct_result( string $state, string $reason, ?array $target ): array {
		$states  = array( 'ok', 'failed', 'conflict', 'unavailable' );
		$reasons = array( 'accepted', 'invalid_request', 'not_ready', 'stale_generation', 'conflict', 'transient_failure', 'permanent_failure', 'quarantined', 'not_found' );
		return array(
			'schema_version' => self::RESULT_SCHEMA_VERSION,
			'operation'      => 'resolve_direct_source_delivery',
			'state'          => in_array( $state, $states, true ) ? $state : 'failed',
			'reason_code'    => in_array( $reason, $reasons, true ) ? $reason : 'transient_failure',
			'target'         => $target,
		);
	}

	/**
	 * Checks whether an array contains exactly the expected keys.
	 *
	 * @param array<string,mixed> $value Candidate array.
	 * @param array<int,string>   $expected Expected key names.
	 * @return bool Whether both key sets match.
	 */
	private static function exact_keys( array $value, array $expected ): bool {
		$keys = array_keys( $value );
		sort( $keys, SORT_STRING );
		sort( $expected, SORT_STRING );
		return $keys === $expected;
	}

	/** Reads and validates the logical source-boundary table names.
	 *
	 * @return array<string,string>|null Valid table-name map, or null when unavailable or invalid.
	 */
	private static function table_names(): ?array {
		if ( ! class_exists( 'Free_Library_Source_Boundary_Storage' ) ) {
			return null;
		}
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		if ( ! is_array( $tables ) ) {
			return null;
		}
		if ( ! class_exists( 'Free_Library_Database' ) ) {
			return null;
		}
		try {
			$database                = Free_Library_Database::instance();
			$tables['items']         = $database->get_table_name( 'items' );
			$tables['item_versions'] = $database->get_table_name( 'item_versions' );
		} catch ( Throwable $exception ) {
			return null;
		}
		$required = array( 'catalogue_asset_bindings', 'source_objects', 'catalogue_sources', 'source_configurations', 'managed_blobs', 'direct_source_delivery_proofs', 'items', 'item_versions' );
		foreach ( $required as $logical ) {
			$table_name = $tables[ $logical ] ?? null;
			if ( null === $table_name || 1 !== preg_match( '/^[A-Za-z0-9_]+$/D', $table_name ) ) {
				return null;
			}
		}
		return $tables;
	}

	/**
	 * Validates an opaque catalogue binding reference.
	 *
	 * @param array<string,mixed> $value Candidate binding reference.
	 * @return array<string,mixed>|null Normalized reference, or null when invalid.
	 */
	private static function validate_binding_ref( array $value ): ?array {
		return Free_Library_Catalogue_Asset_Binding_Contract::validate_binding_ref( $value );
	}

	/** Checks the lowercase UUID representation used by source-boundary records.
	 *
	 * @param mixed $value Candidate value.
	 * @return bool Whether the value is a valid UUID.
	 */
	private static function valid_uuid( $value ): bool {
		return is_string( $value ) && strtolower( $value ) === $value && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value );
	}

	/** Checks a lowercase hexadecimal SHA-256 fingerprint.
	 *
	 * @param mixed $value Candidate value.
	 * @return bool Whether the value is a 64-character hexadecimal hash.
	 */
	private static function valid_hash( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value );
	}

	/** Checks whether a value normalizes to a positive database integer.
	 *
	 * @param mixed $value Candidate database value.
	 * @return bool Whether the normalized value is greater than zero.
	 */
	private static function positive_int( $value ): bool {
		$normalized = self::database_int( $value );
		return null !== $normalized && 0 < $normalized;
	}

	/** Converts a nonnegative integer representation returned by the database.
	 *
	 * @param mixed $value Candidate database value.
	 * @return int|null Integer value, or null when the representation is invalid.
	 */
	private static function database_int( $value ): ?int {
		if ( is_int( $value ) ) {
			return $value;
		}
		return is_string( $value ) && 1 === preg_match( '/^(0|[1-9][0-9]*)$/D', $value ) ? (int) $value : null;
	}

	/** Converts an integer while enforcing the direct-proof numeric bound.
	 *
	 * @param mixed $value Candidate database value.
	 * @return int|null Bounded integer value, or null when invalid or out of range.
	 */
	private static function bounded_database_int( $value ): ?int {
		$integer = self::database_int( $value );
		return null !== $integer && $integer >= 0 && $integer <= 9007199254740991 && ( ! is_string( $value ) || (string) $integer === $value ) ? $integer : null;
	}

	/** Checks the exact UTC timestamp format and calendar value used by records.
	 *
	 * @param mixed $value Candidate timestamp.
	 * @return bool Whether the value is a valid UTC timestamp.
	 */
	private static function valid_timestamp( $value ): bool {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value ) || 1000 > (int) substr( $value, 0, 4 ) ) {
			return false;
		}
		try {
			$parsed = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, new DateTimeZone( 'UTC' ) );
		} catch ( Throwable $exception ) {
			return false;
		}
		return false !== $parsed && $parsed->format( 'Y-m-d H:i:s' ) === $value;
	}

	/** Checks for a supported source type identifier.
	 *
	 * @param mixed $value Candidate source type.
	 * @return bool Whether the value is `local_mount`, `webdav` or `s3`.
	 */
	private static function valid_source_type( $value ): bool {
		return is_string( $value ) && in_array( $value, array( 'local_mount', 'webdav', 's3' ), true );
	}

	/** Checks for a supported source-object identity kind.
	 *
	 * @param mixed $value Candidate identity kind.
	 * @return bool Whether the value is a supported identity kind.
	 */
	private static function valid_identity_kind( $value ): bool {
		return is_string( $value ) && in_array( $value, array( 'provider_id', 'source_locator' ), true );
	}

	/** Checks for a supported managed-blob store kind.
	 *
	 * @param mixed $value Candidate store kind.
	 * @return bool Whether the value is a supported store kind.
	 */
	private static function valid_store_kind( $value ): bool {
		return is_string( $value ) && in_array( $value, array( 'local_private', 's3', 'wordpress_uploads' ), true );
	}

	/** Checks the opaque reference format used for source configuration.
	 *
	 * @param mixed $value Candidate configuration reference.
	 * @return bool Whether the value is a valid configuration reference.
	 */
	private static function valid_configuration_ref( $value ): bool {
		return is_string( $value ) && strlen( $value ) <= 64 && 1 === preg_match( '/^cfg_v1_[A-Za-z0-9_-]+$/D', $value );
	}

	/** Checks a bounded locator reference without interpreting its contents.
	 *
	 * @param mixed $value Candidate locator reference.
	 * @return bool Whether the value satisfies the stored locator constraints.
	 */
	private static function valid_locator( $value ): bool {
		return is_string( $value ) && '' !== $value && strlen( $value ) <= 191 && trim( $value ) === $value && 0 === preg_match( '/[\x00-\x1F\x7F]/', $value );
	}

	/** Checks the stored integrity-algorithm identifier format.
	 *
	 * @param mixed $value Candidate algorithm identifier.
	 * @return bool Whether the value matches the identifier format.
	 */
	private static function valid_integrity_algorithm( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-z][a-z0-9_-]{0,31}$/D', $value );
	}
}
