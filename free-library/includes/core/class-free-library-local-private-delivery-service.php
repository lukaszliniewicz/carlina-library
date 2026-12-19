<?php
/**
 * Detached policy-bound application-stream delivery for local private blobs.
 *
 * The service consumes a current canonical decision; it never evaluates policy,
 * accepts a nested asset from a caller, persists authority, or becomes a route.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! interface_exists( 'Free_Library_Delivery_Service' ) ) {
	require_once __DIR__ . '/interface-free-library-delivery-service.php';
}
if ( ! interface_exists( 'Free_Library_Blob_Store' ) ) {
	require_once __DIR__ . '/interface-free-library-blob-store.php';
}
if ( ! class_exists( 'Free_Library_Source_Canonical_JSON' ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}

/**
 * Coordinates policy-bound streaming from an existing local-private managed blob.
 */
final class Free_Library_Local_Private_Delivery_Service implements Free_Library_Delivery_Service {
	/**
	 * Schema version emitted in delivery envelopes.
	 */
	const SCHEMA_VERSION = 1;

	/**
	 * Resolver for the current catalogue asset binding.
	 *
	 * @var object
	 */
	private $binding_resolver;

	/**
	 * Store used to open the bound managed blob.
	 *
	 * @var Free_Library_Blob_Store
	 */
	private $blob_store;

	/**
	 * UTC clock used for request issue times.
	 *
	 * @var callable
	 */
	private $clock;

	/**
	 * Factory for bounded opaque request identifiers.
	 *
	 * @var callable
	 */
	private $request_id_factory;

	/**
	 * Construction validates only injected ports and performs no resolution,
	 * policy, filesystem, database, or clock work.
	 *
	 * @param object                  $binding_resolver Must expose resolve().
	 * @param Free_Library_Blob_Store $blob_store Exact local-private store.
	 * @param mixed                   $clock UTC `Y-m-d H:i:s` generator.
	 * @param mixed                   $request_id_factory Bounded opaque request ID generator.
	 * @throws InvalidArgumentException The resolver or an optional callable is invalid.
	 */
	public function __construct( object $binding_resolver, Free_Library_Blob_Store $blob_store, $clock = null, $request_id_factory = null ) {
		if ( ! method_exists( $binding_resolver, 'resolve' ) ) {
			throw new InvalidArgumentException( 'Invalid catalogue asset resolver.' );
		}
		if ( null !== $clock && ! is_callable( $clock ) ) {
			throw new InvalidArgumentException( 'Invalid delivery clock.' );
		}
		if ( null !== $request_id_factory && ! is_callable( $request_id_factory ) ) {
			throw new InvalidArgumentException( 'Invalid request ID source.' );
		}

		$this->binding_resolver   = $binding_resolver;
		$this->blob_store         = $blob_store;
		$this->clock              = is_callable( $clock ) ? $clock : static function (): string {
			return gmdate( 'Y-m-d H:i:s' );
		};
		$this->request_id_factory = is_callable( $request_id_factory ) ? $request_id_factory : static function (): string {
			return bin2hex( random_bytes( 16 ) );
		};
	}

	/**
	 * Resolve one authoritative managed-blob binding and mint a request-scoped
	 * application stream only after exact canonical policy matching.
	 *
	 * @param array<string,mixed> $catalogue_asset_binding_ref Current binding reference to resolve.
	 * @param array<string,mixed> $delivery_request Requested item operation and stream preference.
	 * @param array<string,mixed> $canonical_policy_decision Already evaluated policy decision matched against the request and binding.
	 * @return array<string,mixed>
	 */
	public function deliver( array $catalogue_asset_binding_ref, array $delivery_request, array $canonical_policy_decision ): array {
		if ( ! self::valid_binding_ref( $catalogue_asset_binding_ref ) || ! self::valid_delivery_request( $delivery_request ) || ! self::valid_decision_shape( $canonical_policy_decision ) ) {
			return self::failure( 'failed', 'invalid_request' );
		}

		$resolved = $this->resolve( $catalogue_asset_binding_ref );
		if ( null === $resolved ) {
			return self::failure( 'unavailable', 'transient_failure' );
		}
		if ( 'ok' !== $resolved['state'] ) {
			return self::failure( $resolved['state'], $resolved['reason_code'] );
		}
		$binding = self::validated_binding( $resolved['binding'], $catalogue_asset_binding_ref );
		if ( null === $binding ) {
			return self::failure( 'failed', 'permanent_failure' );
		}

		if ( true !== $canonical_policy_decision['allowed'] ) {
			return self::failure( 'denied', 'forbidden' );
		}
		if ( 'canonical_policy_service.item_access' !== $canonical_policy_decision['authority'] || $delivery_request['operation'] !== $canonical_policy_decision['operation'] || 'item' !== $canonical_policy_decision['subject']['kind'] || $binding['subject_id'] !== $canonical_policy_decision['subject']['id'] ) {
			return self::failure( 'denied', 'forbidden' );
		}

		$decision = Free_Library_Source_Canonical_JSON::encode( $canonical_policy_decision );
		if ( 'accepted' !== ( $decision['state'] ?? null ) || ! self::valid_fingerprint( $decision['fingerprint'] ?? null ) ) {
			return self::failure( 'failed', 'invalid_request' );
		}
		$request_id = $this->request_id();
		$issued_at  = $this->now();
		if ( null === $request_id || null === $issued_at ) {
			return self::failure( 'unavailable', 'transient_failure' );
		}

		$access_context = array(
			'schema_version'                     => self::SCHEMA_VERSION,
			'operation'                          => $delivery_request['operation'],
			'subject_kind'                       => 'item',
			'subject_id'                         => $binding['subject_id'],
			'asset_binding_fingerprint'          => $binding['binding_fingerprint'],
			'source_configuration_generation'    => null,
			'authorization_decision_fingerprint' => $decision['fingerprint'],
			'request_id'                         => $request_id,
			'range'                              => null,
			'issued_at'                          => $issued_at,
		);

		$read = $this->open_blob( $binding['asset_ref'], $access_context );
		if ( null === $read ) {
			return self::failure( 'unavailable', 'transient_failure' );
		}
		if ( 'ok' !== $read['state'] ) {
			self::close_unexpected_handle( $read['read_handle'] );
			return self::failure( $read['state'], $read['reason_code'] );
		}
		if ( ! is_resource( $read['read_handle'] ) || ! is_int( $read['size_bytes'] ) || $read['size_bytes'] < 1 || ! self::valid_media_type( $read['media_type'] ) || ! self::valid_fingerprint( $read['etag_fingerprint'] ) || ! hash_equals( $binding['asset_ref']['integrity']['fingerprint'], $read['etag_fingerprint'] ) || 'accepted' !== $read['reason_code'] ) {
			self::close_unexpected_handle( $read['read_handle'] );
			return self::failure( 'failed', 'permanent_failure' );
		}

		return array(
			'schema_version'    => self::SCHEMA_VERSION,
			'state'             => 'ok',
			'strategy'          => 'application_stream',
			'delivery_handle'   => $read['read_handle'],
			'media_type'        => $read['media_type'],
			'size_bytes'        => $read['size_bytes'],
			'expires_at'        => null,
			'token_fingerprint' => null,
			'reason_code'       => 'accepted',
		);
	}

	/**
	 * Normalizes one current binding-resolver result into a finite envelope.
	 *
	 * @param array<string,mixed> $binding_ref Binding reference passed to the resolver.
	 * @return array<string,mixed>|null
	 */
	private function resolve( array $binding_ref ): ?array {
		try {
			$result = $this->binding_resolver->resolve( $binding_ref );
		} catch ( Throwable $exception ) {
			return null;
		}
		if ( ! is_array( $result ) || ! self::exact_keys( $result, array( 'schema_version', 'operation', 'state', 'reason_code', 'binding' ) ) || self::SCHEMA_VERSION !== ( $result['schema_version'] ?? null ) || 'resolve' !== ( $result['operation'] ?? null ) || ! self::finite_state( $result['state'] ?? null ) || ! self::finite_reason( $result['reason_code'] ?? null ) ) {
			self::close_nested_handle( $result );
			return null;
		}
		if ( 'ok' === $result['state'] && ( 'accepted' !== $result['reason_code'] || ! is_array( $result['binding'] ) ) ) {
			return null;
		}
		if ( 'ok' !== $result['state'] && null !== $result['binding'] ) {
			return null;
		}
		return $result;
	}

	/**
	 * Requests and validates one managed-blob read result.
	 *
	 * @param array<string,mixed> $managed_blob_ref Resolved managed-blob reference to open.
	 * @param array<string,mixed> $access_context Item delivery access context for the read.
	 * @return array<string,mixed>|null
	 */
	private function open_blob( array $managed_blob_ref, array $access_context ): ?array {
		try {
			$result = $this->blob_store->open_read( $managed_blob_ref, $access_context );
		} catch ( Throwable $exception ) {
			return null;
		}
		if ( ! self::exact_keys( $result, array( 'schema_version', 'state', 'read_handle', 'media_type', 'size_bytes', 'etag_fingerprint', 'reason_code' ) ) || self::SCHEMA_VERSION !== ( $result['schema_version'] ?? null ) || ! self::finite_state( $result['state'] ?? null ) || ! self::finite_reason( $result['reason_code'] ?? null ) ) {
			self::close_nested_handle( $result );
			return null;
		}
		return $result;
	}

	/**
	 * Checks the binding envelope and managed-blob reference against the requested identity.
	 *
	 * @param array<string,mixed> $binding Candidate resolved binding envelope.
	 * @param array<string,mixed> $ref Requested binding reference to match.
	 * @return array<string,mixed>|null
	 */
	private static function validated_binding( array $binding, array $ref ): ?array {
		$expected = array( 'schema_version', 'binding_id', 'binding_revision', 'binding_fingerprint', 'subject_kind', 'subject_id', 'asset_kind', 'asset_ref', 'resolver_authority', 'resolved_at' );
		if ( ! self::exact_keys( $binding, $expected ) || self::SCHEMA_VERSION !== ( $binding['schema_version'] ?? null ) || ! self::same_binding_ref( $binding, $ref ) || 'item' !== ( $binding['subject_kind'] ?? null ) || ! is_int( $binding['subject_id'] ?? null ) || $binding['subject_id'] < 1 || 'managed_blob' !== ( $binding['asset_kind'] ?? null ) || 'canonical_catalogue_asset_binding' !== ( $binding['resolver_authority'] ?? null ) || ! self::valid_timestamp( $binding['resolved_at'] ?? null ) || ! is_array( $binding['asset_ref'] ?? null ) ) {
			return null;
		}
		$asset = $binding['asset_ref'];
		if ( ! self::exact_keys( $asset, array( 'schema_version', 'blob_id', 'store_kind', 'integrity', 'lifecycle_state' ) ) || self::SCHEMA_VERSION !== ( $asset['schema_version'] ?? null ) || ! self::valid_uuid( $asset['blob_id'] ?? null ) || 'local_private' !== ( $asset['store_kind'] ?? null ) || 'available' !== ( $asset['lifecycle_state'] ?? null ) || ! self::valid_integrity( $asset['integrity'] ?? null ) ) {
			return null;
		}
		return $binding;
	}

	/**
	 * Compares the binding identity with the requested reference.
	 *
	 * @param array<string,mixed> $binding Resolved binding envelope.
	 * @param array<string,mixed> $ref Requested binding reference.
	 */
	private static function same_binding_ref( array $binding, array $ref ): bool {
		return is_string( $binding['binding_id'] ?? null )
			&& hash_equals( $ref['binding_id'], $binding['binding_id'] )
			&& is_int( $binding['binding_revision'] ?? null )
			&& in_array( $binding['binding_revision'], array( $ref['binding_revision'] ), true )
			&& is_string( $binding['binding_fingerprint'] ?? null )
			&& hash_equals( $ref['binding_fingerprint'], $binding['binding_fingerprint'] );
	}

	/**
	 * Returns a generated opaque request identifier when it is valid.
	 *
	 * @return string|null Accepted request identifier, or null when generation or validation fails.
	 */
	private function request_id(): ?string {
		try {
			$value = call_user_func( $this->request_id_factory );
		} catch ( Throwable $exception ) {
			return null;
		}
		return self::valid_opaque_id( $value ) ? $value : null;
	}

	/**
	 * Returns the generated UTC timestamp when it is valid.
	 *
	 * @return string|null Accepted UTC timestamp, or null when generation or validation fails.
	 */
	private function now(): ?string {
		try {
			$value = call_user_func( $this->clock );
		} catch ( Throwable $exception ) {
			return null;
		}
		return self::valid_timestamp( $value ) ? $value : null;
	}

	/**
	 * Checks the exact binding reference shape and value constraints.
	 *
	 * @param array<string,mixed> $value Candidate binding reference.
	 */
	private static function valid_binding_ref( array $value ): bool {
		return self::exact_keys( $value, array( 'schema_version', 'binding_id', 'binding_revision', 'binding_fingerprint' ) ) && self::SCHEMA_VERSION === ( $value['schema_version'] ?? null ) && self::valid_uuid( $value['binding_id'] ?? null ) && is_int( $value['binding_revision'] ?? null ) && $value['binding_revision'] > 0 && self::valid_fingerprint( $value['binding_fingerprint'] ?? null );
	}

	/**
	 * Checks the supported request shape and operation.
	 *
	 * @param array<string,mixed> $value Candidate delivery request.
	 */
	private static function valid_delivery_request( array $value ): bool {
		return self::exact_keys( $value, array( 'schema_version', 'operation', 'range', 'response_preference' ) ) && self::SCHEMA_VERSION === ( $value['schema_version'] ?? null ) && in_array( $value['operation'] ?? null, array( 'content.read', 'content.download' ), true ) && null === ( $value['range'] ?? null ) && 'application_stream' === ( $value['response_preference'] ?? null );
	}

	/**
	 * Checks the canonical decision envelope shape and values.
	 *
	 * @param array<string,mixed> $value Candidate canonical policy decision.
	 */
	private static function valid_decision_shape( array $value ): bool {
		$expected = array( 'schema_version', 'allowed', 'operation', 'subject', 'principal', 'factors', 'reason', 'credential', 'cache', 'authority' );
		if ( ! self::exact_keys( $value, $expected ) || self::SCHEMA_VERSION !== ( $value['schema_version'] ?? null ) || ! is_bool( $value['allowed'] ?? null ) || ! in_array( $value['operation'] ?? null, array( 'content.read', 'content.download' ), true ) || ! self::valid_opaque_id( $value['authority'] ?? null ) ) {
			return false;
		}
		if ( ! is_array( $value['subject'] ?? null ) || ! self::exact_keys( $value['subject'], array( 'kind', 'id' ) ) || 'item' !== ( $value['subject']['kind'] ?? null ) || ! is_int( $value['subject']['id'] ?? null ) || $value['subject']['id'] < 1 ) {
			return false;
		}
		if ( ! is_array( $value['principal'] ?? null ) || ! self::exact_keys( $value['principal'], array( 'kind' ) ) || ! in_array( $value['principal']['kind'] ?? null, array( 'anonymous', 'wp_user', 'service' ), true ) ) {
			return false;
		}
		if ( ! is_array( $value['factors'] ?? null ) || ! is_array( $value['reason'] ?? null ) || ! self::exact_keys( $value['reason'], array( 'code' ) ) || ! self::valid_opaque_id( $value['reason']['code'] ?? null ) ) {
			return false;
		}
		if ( ! is_array( $value['credential'] ?? null ) || ! self::exact_keys( $value['credential'], array( 'kind', 'present' ) ) || ! in_array( $value['credential']['kind'] ?? null, array( 'none', 'share_token', 'media_capability', 'application_password' ), true ) || ! is_bool( $value['credential']['present'] ?? null ) ) {
			return false;
		}
		if ( ! is_array( $value['cache'] ?? null ) || ! self::exact_keys( $value['cache'], array( 'scope' ) ) || ! self::valid_opaque_id( $value['cache']['scope'] ?? null ) ) {
			return false;
		}
		$encoded = Free_Library_Source_Canonical_JSON::encode( $value );
		return 'accepted' === ( $encoded['state'] ?? null );
	}

	/**
	 * Checks the SHA-256 integrity envelope.
	 *
	 * @param mixed $value Candidate integrity envelope.
	 */
	private static function valid_integrity( $value ): bool {
		return is_array( $value ) && self::exact_keys( $value, array( 'algorithm', 'fingerprint' ) ) && 'sha256' === ( $value['algorithm'] ?? null ) && self::valid_fingerprint( $value['fingerprint'] ?? null );
	}

	/**
	 * Checks a nullable media type against the accepted syntax.
	 *
	 * @param mixed $value Candidate media type.
	 */
	private static function valid_media_type( $value ): bool {
		return null === $value || ( is_string( $value ) && strlen( $value ) <= 191 && 1 === preg_match( '/^[a-z0-9!#$&^_.+~-]+\/[a-z0-9!#$&^_.+~-]+$/D', $value ) );
	}

	/**
	 * Checks for a lowercase UUID using the accepted version and variant syntax.
	 *
	 * @param mixed $value Candidate UUID.
	 */
	private static function valid_uuid( $value ): bool {
		return is_string( $value ) && strtolower( $value ) === $value && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value );
	}

	/**
	 * Checks for a lowercase 64-character hexadecimal fingerprint.
	 *
	 * @param mixed $value Candidate lowercase fingerprint.
	 */
	private static function valid_fingerprint( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value );
	}

	/**
	 * Checks for a bounded UTF-8 identifier without surrounding whitespace or controls.
	 *
	 * @param mixed $value Candidate bounded opaque identifier.
	 */
	private static function valid_opaque_id( $value ): bool {
		return is_string( $value ) && '' !== $value && strlen( $value ) <= 191 && trim( $value ) === $value && 1 === preg_match( '//u', $value ) && 0 === preg_match( '/[\x00-\x1F\x7F]/', $value );
	}

	/**
	 * Checks for a valid UTC timestamp in the accepted format and year range.
	 *
	 * @param mixed $value Candidate UTC timestamp.
	 */
	private static function valid_timestamp( $value ): bool {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value ) || (int) substr( $value, 0, 4 ) < 1000 ) {
			return false;
		}
		$parsed = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, new DateTimeZone( 'UTC' ) );
		return false !== $parsed && $parsed->format( 'Y-m-d H:i:s' ) === $value;
	}

	/**
	 * Checks whether a value belongs to the accepted state vocabulary.
	 *
	 * @param mixed $value Candidate state value.
	 */
	private static function finite_state( $value ): bool {
		return is_string( $value ) && in_array( $value, array( 'ok', 'denied', 'unavailable', 'conflict', 'failed' ), true );
	}

	/**
	 * Checks whether a value belongs to the accepted reason vocabulary.
	 *
	 * @param mixed $value Candidate reason value.
	 */
	private static function finite_reason( $value ): bool {
		return is_string( $value ) && in_array( $value, array( 'accepted', 'invalid_request', 'not_ready', 'stale_generation', 'not_found', 'forbidden', 'conflict', 'transient_failure', 'permanent_failure', 'cancelled', 'quarantined' ), true );
	}

	/**
	 * Closes a resource returned in an invalid result.
	 *
	 * @param mixed $value Candidate value to close when it is a resource.
	 */
	private static function close_unexpected_handle( $value ): void {
		if ( is_resource( $value ) ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Invalid store results must not leak a server handle or warning.
			@fclose( $value );
		}
	}

	/**
	 * Closes a nested read handle when a result contains one.
	 *
	 * @param mixed $value Candidate result that may contain a read handle.
	 */
	private static function close_nested_handle( $value ): void {
		if ( is_array( $value ) && array_key_exists( 'read_handle', $value ) ) {
			self::close_unexpected_handle( $value['read_handle'] );
		}
	}

	/**
	 * Checks whether an envelope contains exactly the expected keys.
	 *
	 * @param array<string,mixed> $value Candidate envelope.
	 * @param array<int,string>   $expected Exact expected field names.
	 */
	private static function exact_keys( array $value, array $expected ): bool {
		$keys = array_keys( $value );
		sort( $keys, SORT_STRING );
		sort( $expected, SORT_STRING );
		return $keys === $expected;
	}

	/**
	 * Builds the finite delivery failure envelope.
	 *
	 * @param string $state Finite delivery state.
	 * @param string $reason Finite delivery reason.
	 * @return array<string,mixed>
	 */
	private static function failure( string $state, string $reason ): array {
		return array(
			'schema_version'    => self::SCHEMA_VERSION,
			'state'             => self::finite_state( $state ) ? $state : 'failed',
			'strategy'          => null,
			'delivery_handle'   => null,
			'media_type'        => null,
			'size_bytes'        => null,
			'expires_at'        => null,
			'token_fingerprint' => null,
			'reason_code'       => self::finite_reason( $reason ) ? $reason : 'transient_failure',
		);
	}
}
