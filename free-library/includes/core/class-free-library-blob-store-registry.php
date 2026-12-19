<?php
/**
 * Server-only registry for explicitly composed managed blob stores.
 *
 * The registry accepts already-created stores from a trusted composition
 * boundary.  It never constructs a store, invokes byte operations, persists
 * registration state, or exposes a store's raw identity. Accepted resolutions
 * include a server-only hash of the validated store ID solely so trusted
 * in-process database composition can match the managed-blob ownership
 * relation. That hash must not enter a transport, job, checkpoint, log, or
 * diagnostic.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! interface_exists( 'Free_Library_Blob_Store' ) ) {
	require_once __DIR__ . '/interface-free-library-blob-store.php';
}
if ( ! class_exists( 'Free_Library_Source_Canonical_JSON', false ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}

/** Resolves explicitly composed blob stores after validating their descriptors. */
final class Free_Library_Blob_Store_Registry {
	/** Schema version accepted by the registry. */
	const SCHEMA_VERSION = 1;
	/** Store kind accepted by the registry. */
	const STORE_KIND_LOCAL = 'local_private';
	/** Domain identifier used for server-only store identity fingerprints. */
	const IDENTITY_DOMAIN = 'free-library/blob-store-identity/v1';
	/** Maximum number of bytes in a registry alias. */
	const MAX_ALIAS_BYTES = 64;
	/** Maximum number of bytes in a store ID. */
	const MAX_STORE_ID_BYTES = 63;
	/** Maximum number of bytes in a store label. */
	const MAX_LABEL_BYTES = 191;

	/**
	 * Already-created stores indexed by registry alias.
	 *
	 * @var array<string,Free_Library_Blob_Store>
	 */
	private $stores = array();

	/**
	 * Construct from explicitly supplied already-created stores only.
	 *
	 * Constructor validation is lexical and type-only; descriptor/readiness
	 * validation remains a resolve-time operation so construction performs no
	 * store I/O or provider calls.
	 *
	 * @param array<mixed,mixed> $stores Exact alias-to-store map.
	 * @throws InvalidArgumentException If an entry has an invalid alias or is not a blob store.
	 */
	public function __construct( array $stores = array() ) {
		$seen = array();
		foreach ( $stores as $alias => $store ) {
			if ( ! is_string( $alias ) || ! self::valid_alias( $alias ) || isset( $seen[ $alias ] ) || ! $store instanceof Free_Library_Blob_Store ) {
				throw new InvalidArgumentException( 'Invalid blob-store registry.' );
			}
			$seen[ $alias ]         = true;
			$this->stores[ $alias ] = $store;
		}
	}

	/**
	 * Resolve one alias after exact descriptor and readiness validation.
	 *
	 * @param mixed $alias Alias to resolve from the registry.
	 * @return array<string,mixed>
	 */
	public function resolve( $alias ): array {
		if ( ! is_string( $alias ) || ! self::valid_alias( $alias ) ) {
			return self::failure( 'invalid_alias' );
		}
		if ( ! isset( $this->stores[ $alias ] ) ) {
			return self::failure( 'store_not_registered' );
		}

		$store = $this->stores[ $alias ];
		try {
			$descriptor = $store->descriptor();
		} catch ( Throwable $exception ) {
			return self::failure( 'descriptor_failed' );
		}
		if ( ! self::valid_descriptor( $descriptor ) ) {
			return self::failure( 'malformed_descriptor' );
		}

		$identity_fingerprint  = self::identity_fingerprint( $alias, $descriptor['store_kind'], $descriptor['store_id'] );
		$store_ref_fingerprint = hash( 'sha256', $descriptor['store_id'] );
		if ( null === $identity_fingerprint || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $store_ref_fingerprint ) ) {
			return self::failure( 'identity_failed' );
		}

		return array(
			'state'                 => 'accepted',
			'reason'                => 'accepted',
			'store'                 => $store,
			'alias'                 => $alias,
			'store_kind'            => $descriptor['store_kind'],
			'identity_fingerprint'  => $identity_fingerprint,
			'store_ref_fingerprint' => $store_ref_fingerprint,
		);
	}

	/**
	 * Validate the descriptor fields required by the registry.
	 *
	 * @param mixed $descriptor Candidate blob-store descriptor.
	 * @return bool Whether the descriptor satisfies the registry checks.
	 */
	private static function valid_descriptor( $descriptor ): bool {
		if ( ! is_array( $descriptor )
			|| array_keys( $descriptor ) !== array( 'schema_version', 'store_id', 'store_kind', 'label', 'capabilities', 'readiness' )
			|| self::SCHEMA_VERSION !== ( $descriptor['schema_version'] ?? null )
			|| ! self::valid_store_id( $descriptor['store_id'] ?? null )
			|| self::STORE_KIND_LOCAL !== ( $descriptor['store_kind'] ?? null )
			|| ! self::valid_label( $descriptor['label'] ?? null )
			|| ! self::valid_capabilities( $descriptor['capabilities'] ?? null )
			|| ! self::valid_readiness( $descriptor['readiness'] ?? null )
		) {
			return false;
		}
		return true;
	}

	/**
	 * Check the descriptor's declared capabilities against the expected values.
	 *
	 * @param mixed $capabilities Candidate capabilities value.
	 * @return bool Whether the capabilities have the expected shape and values.
	 */
	private static function valid_capabilities( $capabilities ): bool {
		return is_array( $capabilities )
			&& array_keys( $capabilities ) === array( 'schema_version', 'values' )
			&& self::SCHEMA_VERSION === ( $capabilities['schema_version'] ?? null )
			&& is_array( $capabilities['values'] ?? null )
			&& array_keys( $capabilities['values'] ) === array( 0, 1, 2 )
			&& array( 'put', 'stat', 'read' ) === $capabilities['values'];
	}

	/**
	 * Check the readiness descriptor shape and required state markers.
	 *
	 * @param mixed $readiness Candidate readiness value.
	 * @return bool Whether the readiness value matches the expected descriptor shape.
	 */
	private static function valid_readiness( $readiness ): bool {
		return is_array( $readiness )
			&& array_keys( $readiness ) === array( 'schema_version', 'state', 'reason_code', 'configuration_generation', 'checked_at' )
			&& self::SCHEMA_VERSION === ( $readiness['schema_version'] ?? null )
			&& 'ready' === ( $readiness['state'] ?? null )
			&& 'accepted' === ( $readiness['reason_code'] ?? null )
			&& null === ( $readiness['configuration_generation'] ?? null )
			&& is_string( $readiness['checked_at'] ?? null )
			&& '' !== $readiness['checked_at'];
	}

	/**
	 * Check whether a value has the expected alias form and byte limit.
	 *
	 * @param mixed $value Candidate registry alias.
	 * @return bool Whether the value is a valid alias.
	 */
	private static function valid_alias( $value ): bool {
		return is_string( $value ) && strlen( $value ) <= self::MAX_ALIAS_BYTES && 1 === preg_match( '/^[a-z][a-z0-9_]{0,63}$/D', $value );
	}

	/**
	 * Check whether a value has the expected store-ID form and byte limit.
	 *
	 * @param mixed $value Candidate store ID.
	 * @return bool Whether the value is a valid store ID.
	 */
	private static function valid_store_id( $value ): bool {
		return is_string( $value ) && strlen( $value ) <= self::MAX_STORE_ID_BYTES && 1 === preg_match( '/^[a-z][a-z0-9_-]{0,62}$/D', $value );
	}

	/**
	 * Check whether a value is a non-empty label within the byte limit.
	 *
	 * @param mixed $value Candidate store label.
	 * @return bool Whether the value is a valid label.
	 */
	private static function valid_label( $value ): bool {
		return is_string( $value ) && strlen( $value ) > 0 && strlen( $value ) <= self::MAX_LABEL_BYTES && 0 === preg_match( '/[\x00-\x1F\x7F]/', $value );
	}

	/**
	 * Fingerprint the server-only alias, store kind, and store ID tuple.
	 *
	 * @param string $alias Registry alias included in the identity tuple.
	 * @param string $store_kind Store kind included in the identity tuple.
	 * @param string $store_id Store ID included in the identity tuple.
	 * @return string|null Fingerprint, or null when encoding or fingerprint validation fails.
	 */
	private static function identity_fingerprint( string $alias, string $store_kind, string $store_id ): ?string {
		$encoded = Free_Library_Source_Canonical_JSON::encode(
			array(
				'domain'     => self::IDENTITY_DOMAIN,
				'alias'      => $alias,
				'store_kind' => $store_kind,
				'store_id'   => $store_id,
			)
		);
		return 'accepted' === ( $encoded['state'] ?? null ) && is_string( $encoded['fingerprint'] ?? null ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $encoded['fingerprint'] )
			? $encoded['fingerprint']
			: null;
	}

	/**
	 * Return a finite rejected resolution result.
	 *
	 * @param string $reason Candidate failure reason.
	 * @return array<string,string>
	 */
	private static function failure( string $reason ): array {
		$allowed = array( 'invalid_alias', 'store_not_registered', 'descriptor_failed', 'malformed_descriptor', 'identity_failed' );
		return array(
			'state'  => 'rejected',
			'reason' => in_array( $reason, $allowed, true ) ? $reason : 'malformed_descriptor',
		);
	}
}
