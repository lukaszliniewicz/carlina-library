<?php
/**
 * Pure schema-v1 contract for persisted catalogue-asset bindings.
 *
 * This declaration owns only the canonical, path-free binding material and
 * its opaque reference.  It does not resolve a target, query WordPress,
 * evaluate policy, call a source/blob provider, or write a binding.
 *
 * The v1 fingerprint deliberately hashes the canonical binding map exactly as
 * it was defined by the original resolver.  The schema version and exact key
 * vocabulary are the v1 fingerprint namespace; adding a serialized domain
 * prefix would rotate existing fingerprints and requires a future algorithm
 * discriminator/migration.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Canonical_JSON', false ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}

/**
 * Validates canonical material and references for persisted catalogue bindings.
 */
final class Free_Library_Catalogue_Asset_Binding_Contract {
	/** Schema version used by binding material and references. */
	const SCHEMA_VERSION = 1;
	/** Source schema version reported in the contract schema output. */
	const SOURCE_SCHEMA_VERSION = 9;
	/** Domain label exposed for the binding contract namespace. */
	const CONTRACT_DOMAIN = 'free-library/catalogue-asset-binding/v1';
	/** Maximum positive identifier accepted by this contract. */
	const MAX_IDENTIFIER = 9007199254740991;

	/**
	 * Asset kinds paired with their exact target fields.
	 *
	 * @var array<int,string>
	 */
	const ASSET_KINDS = array( 'source_object', 'managed_blob' );

	/**
	 * Lifecycle values accepted for persisted bindings.
	 *
	 * @var array<int,string>
	 */
	const STATES = array( 'active', 'quarantined' );

	/**
	 * Lists the exact material fields before adding a fingerprint.
	 *
	 * @return array<int,string> Binding fields in their required order.
	 */
	public static function binding_keys(): array {
		return array(
			'schema_version',
			'binding_id',
			'binding_revision',
			'item_id',
			'item_version_id',
			'asset_kind',
			'source_object_id',
			'managed_blob_id',
			'source_configuration_generation',
			'state',
		);
	}

	/**
	 * Lists material fields followed by the persisted fingerprint field.
	 *
	 * @return array<int,string> Persisted binding fields in their required order.
	 */
	public static function persisted_binding_keys(): array {
		$keys   = self::binding_keys();
		$keys[] = 'binding_fingerprint';
		return $keys;
	}

	/**
	 * Lists the exact fields carried by a binding reference.
	 *
	 * @return array<int,string> Reference fields in their required order.
	 */
	public static function binding_ref_keys(): array {
		return array( 'schema_version', 'binding_id', 'binding_revision', 'binding_fingerprint' );
	}

	/**
	 * Return the inert schema and fingerprint namespace.
	 *
	 * @return array<string,mixed> Schema and fingerprint metadata.
	 */
	public static function schema(): array {
		return array(
			'schema_version'        => self::SCHEMA_VERSION,
			'source_schema_version' => self::SOURCE_SCHEMA_VERSION,
			'fingerprint'           => array(
				'contract_domain'   => self::CONTRACT_DOMAIN,
				'algorithm'         => 'legacy_v1_sha256_canonical_json',
				'v1_namespace'      => 'schema_version_plus_exact_binding_key_vocabulary',
				'serialized_domain' => false,
				'caller_output'     => 'forbidden',
			),
			'binding'               => array(
				'exact_keys'      => self::binding_keys(),
				'persisted_keys'  => self::persisted_binding_keys(),
				'asset_kinds'     => self::ASSET_KINDS,
				'states'          => self::STATES,
				'target_rule'     => 'exactly_one_target_by_asset_kind',
				'unknown_fields'  => 'forbidden',
				'material_limits' => 'bounded_canonical_json',
			),
			'runtime'               => array(
				'posture'          => 'require_only',
				'host_io'          => false,
				'policy_authority' => false,
				'binding_writer'   => false,
			),
		);
	}

	/**
	 * Validate the exact server-derived binding material before its fingerprint
	 * is added.  This is the input accepted by a future binding writer.
	 *
	 * @param array<string,mixed> $binding Binding material to validate.
	 * @return array<string,mixed>|null Validated fields in contract order, or null.
	 */
	public static function validate_binding( array $binding ): ?array {
		if ( array_keys( $binding ) !== self::binding_keys()
			|| self::SCHEMA_VERSION !== ( $binding['schema_version'] ?? null )
			|| ! self::valid_uuid( $binding['binding_id'] ?? null )
			|| ! self::valid_positive_int( $binding['binding_revision'] ?? null )
			|| ! self::valid_positive_int( $binding['item_id'] ?? null )
			|| ! self::valid_positive_int( $binding['item_version_id'] ?? null )
			|| ! is_string( $binding['asset_kind'] ?? null )
			|| ! in_array( $binding['asset_kind'], self::ASSET_KINDS, true )
			|| ! self::valid_state( $binding['state'] ?? null )
		) {
			return null;
		}

		if ( 'source_object' === $binding['asset_kind'] ) {
			if ( ! self::valid_uuid( $binding['source_object_id'] ?? null )
				|| null !== ( $binding['managed_blob_id'] ?? null )
				|| ! self::valid_positive_int( $binding['source_configuration_generation'] ?? null )
			) {
				return null;
			}
		} elseif ( null !== ( $binding['source_object_id'] ?? null )
			|| ! self::valid_uuid( $binding['managed_blob_id'] ?? null )
			|| null !== ( $binding['source_configuration_generation'] ?? null )
		) {
			return null;
		}

		return array(
			'schema_version'                  => self::SCHEMA_VERSION,
			'binding_id'                      => $binding['binding_id'],
			'binding_revision'                => $binding['binding_revision'],
			'item_id'                         => $binding['item_id'],
			'item_version_id'                 => $binding['item_version_id'],
			'asset_kind'                      => $binding['asset_kind'],
			'source_object_id'                => $binding['source_object_id'],
			'managed_blob_id'                 => $binding['managed_blob_id'],
			'source_configuration_generation' => $binding['source_configuration_generation'],
			'state'                           => $binding['state'],
		);
	}

	/**
	 * Add the server-derived v1 fingerprint to valid binding material.
	 *
	 * @param array<string,mixed> $binding Binding material to fingerprint.
	 * @return array<string,mixed>|null Validated fields with a fingerprint, or null.
	 */
	public static function materialize_binding( array $binding ): ?array {
		$validated = self::validate_binding( $binding );
		if ( null === $validated ) {
			return null;
		}
		$fingerprint = self::binding_fingerprint( $validated );
		if ( null === $fingerprint ) {
			return null;
		}
		$validated['binding_fingerprint'] = $fingerprint;
		return $validated;
	}

	/**
	 * Validate a complete persisted binding and verify its fingerprint.
	 *
	 * Database BIGINT values may be returned as decimal strings by WPDB.  They
	 * are normalized here before strict binding validation, so the exact
	 * readback value used by callers is independent of the database driver.
	 *
	 * @param array<string,mixed> $binding Persisted binding to validate.
	 * @return array<string,mixed>|null Validated binding with its fingerprint, or null.
	 */
	public static function validate_persisted_binding( array $binding ): ?array {
		if ( array_keys( $binding ) !== self::persisted_binding_keys() || ! self::valid_fingerprint( $binding['binding_fingerprint'] ?? null ) ) {
			return null;
		}
		$material = array();
		foreach ( self::binding_keys() as $key ) {
			$material[ $key ] = $binding[ $key ];
		}
		foreach ( array( 'binding_revision', 'item_id', 'item_version_id', 'source_configuration_generation' ) as $key ) {
			if ( null !== $material[ $key ] ) {
				$normalized = self::database_int( $material[ $key ] );
				if ( null === $normalized ) {
					return null;
				}
				$material[ $key ] = $normalized;
			}
		}
		$validated = self::validate_binding( $material );
		if ( null === $validated ) {
			return null;
		}
		$expected = self::binding_fingerprint( $validated );
		if ( null === $expected || ! hash_equals( $expected, $binding['binding_fingerprint'] ) ) {
			return null;
		}
		$validated['binding_fingerprint'] = $binding['binding_fingerprint'];
		return $validated;
	}

	/**
	 * Compute the server-side fingerprint for exact binding material.
	 *
	 * The v1 namespace is represented by `schema_version` and the exact key
	 * vocabulary, preserving the existing persisted algorithm byte-for-byte.
	 * A caller-supplied fingerprint is therefore never included in this input.
	 *
	 * @param array<string,mixed> $binding Binding material to fingerprint.
	 * @return string|null Derived fingerprint, or null for invalid material.
	 */
	public static function binding_fingerprint( array $binding ): ?string {
		$validated = self::validate_binding( $binding );
		if ( null === $validated ) {
			return null;
		}
		$encoded = Free_Library_Source_Canonical_JSON::encode( $validated );
		return 'accepted' === ( $encoded['state'] ?? null ) && self::valid_fingerprint( $encoded['fingerprint'] ?? null ) ? $encoded['fingerprint'] : null;
	}

	/**
	 * Validate the exact fields and values of a binding reference.
	 *
	 * @param array<string,mixed> $value Binding reference to validate.
	 * @return array<string,mixed>|null Validated reference fields, or null.
	 */
	public static function validate_binding_ref( array $value ): ?array {
		if ( array_keys( $value ) !== self::binding_ref_keys()
			|| self::SCHEMA_VERSION !== ( $value['schema_version'] ?? null )
			|| ! self::valid_uuid( $value['binding_id'] ?? null )
			|| ! self::valid_positive_int( $value['binding_revision'] ?? null )
			|| ! self::valid_fingerprint( $value['binding_fingerprint'] ?? null )
		) {
			return null;
		}
		return array(
			'schema_version'      => self::SCHEMA_VERSION,
			'binding_id'          => $value['binding_id'],
			'binding_revision'    => $value['binding_revision'],
			'binding_fingerprint' => $value['binding_fingerprint'],
		);
	}

	/**
	 * Checks whether a value is a lowercase UUID with accepted version and variant bits.
	 *
	 * @param mixed $value UUID value to check.
	 * @return bool True when the value has the accepted UUID form.
	 */
	public static function valid_uuid( $value ): bool {
		return is_string( $value ) && strtolower( $value ) === $value && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value );
	}

	/**
	 * Checks whether a value is a lowercase 64-hex fingerprint.
	 *
	 * @param mixed $value Fingerprint value to check.
	 * @return bool True when the value has the accepted fingerprint form.
	 */
	public static function valid_fingerprint( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value );
	}

	/**
	 * Checks whether a value is a positive integer within the identifier limit.
	 *
	 * @param mixed $value Identifier value to check.
	 * @return bool True when the value is within the accepted range.
	 */
	public static function valid_positive_int( $value ): bool {
		return is_int( $value ) && 0 < $value && $value <= self::MAX_IDENTIFIER;
	}

	/**
	 * Checks whether a value is an accepted binding lifecycle state.
	 *
	 * @param mixed $value State value to check.
	 * @return bool True when the value is listed in the contract.
	 */
	private static function valid_state( $value ): bool {
		return is_string( $value ) && in_array( $value, self::STATES, true );
	}

	/**
	 * Converts an integer or decimal database value within the identifier limit.
	 *
	 * @param mixed $value Database value to convert.
	 * @return int|null Normalized integer, or null when the value is invalid.
	 */
	private static function database_int( $value ): ?int {
		if ( is_int( $value ) ) {
			return $value <= self::MAX_IDENTIFIER ? $value : null;
		}
		return is_string( $value ) && 1 === preg_match( '/^(0|[1-9][0-9]*)$/D', $value ) && (int) $value <= self::MAX_IDENTIFIER ? (int) $value : null;
	}
}
