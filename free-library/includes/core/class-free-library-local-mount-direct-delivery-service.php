<?php
/**
 * Detached policy-bound application-stream delivery for admitted local mounts.
 *
 * This service is deliberately a small composition boundary.  It consumes a
 * direct-binding proof and an already evaluated canonical policy decision,
 * re-admits the source, and then performs one stat followed by one read.  It
 * does not resolve policy, persist authority, expose source paths, or become a
 * route, job, Reader, or MCP surface.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! interface_exists( 'Free_Library_Delivery_Service' ) ) {
	require_once __DIR__ . '/interface-free-library-delivery-service.php';
}
if ( ! interface_exists( 'Free_Library_Catalogue_Source' ) ) {
	require_once __DIR__ . '/interface-free-library-catalogue-source.php';
}
if ( ! class_exists( 'Free_Library_Source_Canonical_JSON', false ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}
if ( ! class_exists( 'Free_Library_Catalogue_Asset_Binding_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-catalogue-asset-binding-contract.php';
}
if ( ! class_exists( 'Free_Library_Direct_Source_Delivery_Proof_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-direct-source-delivery-proof-contract.php';
}
if ( ! class_exists( 'Free_Library_Direct_Source_Admission_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-direct-source-admission-contract.php';
}
if ( ! class_exists( 'Free_Library_Local_Mount_Allowlist', false ) ) {
	require_once __DIR__ . '/class-free-library-local-mount-allowlist.php';
}

/**
 * Execute one policy-bound read from an admitted local-mount source.
 */
final class Free_Library_Local_Mount_Direct_Delivery_Service implements Free_Library_Delivery_Service {
	/**
	 * Schema version emitted in delivery envelopes.
	 */
	const SCHEMA_VERSION = 1;

	/**
	 * Resolver for current direct-source binding proofs.
	 *
	 * @var object
	 */
	private $binding_resolver;

	/**
	 * Registry used to resolve the admitted source.
	 *
	 * @var object
	 */
	private $source_registry;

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
	 * Construction only validates the injected structural ports.  In
	 * particular, it must not resolve a binding, inspect a registry, read a
	 * source, evaluate policy, or invoke either optional factory.
	 *
	 * @param object $binding_resolver Must expose resolve_direct_source_delivery().
	 * @param object $source_registry Must expose resolve().
	 * @param mixed  $clock UTC `Y-m-d H:i:s` generator.
	 * @param mixed  $request_id_factory Bounded opaque request ID generator.
	 * @throws InvalidArgumentException A required resolver or optional callable is invalid.
	 */
	public function __construct( object $binding_resolver, object $source_registry, $clock = null, $request_id_factory = null ) {
		if ( ! method_exists( $binding_resolver, 'resolve_direct_source_delivery' ) ) {
			throw new InvalidArgumentException( 'Invalid direct-source binding resolver.' );
		}
		if ( ! method_exists( $source_registry, 'resolve' ) ) {
			throw new InvalidArgumentException( 'Invalid direct-source registry.' );
		}
		if ( null !== $clock && ! is_callable( $clock ) ) {
			throw new InvalidArgumentException( 'Invalid delivery clock.' );
		}
		if ( null !== $request_id_factory && ! is_callable( $request_id_factory ) ) {
			throw new InvalidArgumentException( 'Invalid request ID source.' );
		}

		$this->binding_resolver   = $binding_resolver;
		$this->source_registry    = $source_registry;
		$this->clock              = is_callable( $clock ) ? $clock : static function (): string {
			return gmdate( 'Y-m-d H:i:s' );
		};
		$this->request_id_factory = is_callable( $request_id_factory ) ? $request_id_factory : static function (): string {
			return bin2hex( random_bytes( 16 ) );
		};
	}

	/**
	 * Deliver one source object only after exact proof, policy, admission, and
	 * current stat evidence have all been established.
	 *
	 * @param array<string,mixed> $catalogue_asset_binding_ref Current binding reference to resolve.
	 * @param array<string,mixed> $delivery_request Requested item operation and stream preference.
	 * @param array<string,mixed> $canonical_policy_decision Already evaluated policy decision matched against the request and binding.
	 * @return array<string,mixed>
	 */
	public function deliver( array $catalogue_asset_binding_ref, array $delivery_request, array $canonical_policy_decision ): array {
		if ( null === Free_Library_Catalogue_Asset_Binding_Contract::validate_binding_ref( $catalogue_asset_binding_ref )
			|| ! self::valid_delivery_request( $delivery_request )
			|| ! self::valid_decision_shape( $canonical_policy_decision )
		) {
			return self::failure( 'failed', 'invalid_request' );
		}

		$resolved = $this->resolve_binding( $catalogue_asset_binding_ref );
		if ( 'exception' === ( $resolved['state'] ?? null ) ) {
			return self::failure( 'unavailable', 'transient_failure' );
		}
		if ( 'malformed' === ( $resolved['state'] ?? null ) ) {
			return self::failure( 'failed', 'permanent_failure' );
		}
		if ( 'ok' !== ( $resolved['state'] ?? null ) ) {
			return self::failure( $resolved['state'], $resolved['reason_code'] );
		}

		$target = self::validated_target( $resolved['target'], $catalogue_asset_binding_ref );
		if ( null === $target ) {
			self::close_nested_handle( $resolved );
			return self::failure( 'failed', 'permanent_failure' );
		}

		// The policy decision is consumed unchanged; this class never evaluates it.
		if ( true !== $canonical_policy_decision['allowed']
			|| 'canonical_policy_service.item_access' !== $canonical_policy_decision['authority']
			|| $delivery_request['operation'] !== $canonical_policy_decision['operation']
			|| 'item' !== $canonical_policy_decision['subject']['kind']
			|| $target['subject_id'] !== $canonical_policy_decision['subject']['id']
		) {
			return self::failure( 'denied', 'forbidden' );
		}
		$decision = Free_Library_Source_Canonical_JSON::encode( $canonical_policy_decision );
		if ( 'accepted' !== ( $decision['state'] ?? null ) || ! self::valid_fingerprint( $decision['fingerprint'] ?? null ) ) {
			return self::failure( 'failed', 'invalid_request' );
		}

		$admitted = $this->resolve_registry( $target['source_ref'], $target['proof']['admission_fingerprint'] );
		if ( 'accepted' !== ( $admitted['state'] ?? null ) ) {
			return self::failure( $admitted['state'], $admitted['reason_code'] );
		}
		$source = $admitted['source'];

		$request_id = $this->request_id();
		$issued_at  = $this->now();
		if ( null === $request_id || null === $issued_at ) {
			return self::failure( 'unavailable', 'transient_failure' );
		}
		$access_context = array(
			'schema_version'                     => self::SCHEMA_VERSION,
			'operation'                          => $delivery_request['operation'],
			'subject_kind'                       => 'item',
			'subject_id'                         => $target['subject_id'],
			'asset_binding_fingerprint'          => $target['binding_fingerprint'],
			'source_configuration_generation'    => $target['source_ref']['source_configuration_generation'],
			'authorization_decision_fingerprint' => $decision['fingerprint'],
			'request_id'                         => $request_id,
			'range'                              => null,
			'issued_at'                          => $issued_at,
		);

		$stat = $this->stat_source( $source, $target['source_ref'] );
		if ( 'exception' === ( $stat['state'] ?? null ) ) {
			return self::failure( 'unavailable', 'transient_failure' );
		}
		if ( 'malformed' === ( $stat['state'] ?? null ) ) {
			return self::failure( 'failed', 'permanent_failure' );
		}
		if ( 'ok' !== ( $stat['state'] ?? null ) ) {
			return self::failure( $stat['state'], $stat['reason_code'] );
		}
		$observation = $stat['observation'];
		if ( $observation['size_bytes'] !== $target['proof']['expected_size_bytes']
			|| ! hash_equals( $target['proof']['expected_etag_fingerprint'], $observation['etag_fingerprint'] )
		) {
			return self::failure( 'conflict', 'conflict' );
		}

		$read = $this->open_source( $source, $target['source_ref'], $access_context );
		if ( 'exception' === ( $read['state'] ?? null ) ) {
			return self::failure( 'unavailable', 'transient_failure' );
		}
		if ( 'malformed' === ( $read['state'] ?? null ) ) {
			return self::failure( 'failed', 'permanent_failure' );
		}
		if ( 'ok' !== ( $read['state'] ?? null ) ) {
			self::close_nested_handle( $read );
			return self::failure( $read['state'], $read['reason_code'] );
		}
		if ( ! is_resource( $read['read_handle'] )
			|| ! self::valid_media_type( $read['media_type'] )
			|| ! is_int( $read['size_bytes'] )
			|| $read['size_bytes'] < 1
			|| ! self::valid_fingerprint( $read['etag_fingerprint'] )
			|| 'accepted' !== $read['reason_code']
		) {
			self::close_nested_handle( $read );
			return self::failure( 'failed', 'permanent_failure' );
		}
		if ( $read['size_bytes'] !== $observation['size_bytes']
			|| ! hash_equals( $observation['etag_fingerprint'], $read['etag_fingerprint'] )
			|| $read['size_bytes'] !== $target['proof']['expected_size_bytes']
			|| ! hash_equals( $target['proof']['expected_etag_fingerprint'], $read['etag_fingerprint'] )
		) {
			self::close_nested_handle( $read );
			return self::failure( 'conflict', 'conflict' );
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
	 * Normalizes the binding resolver result into a finite state envelope.
	 *
	 * @param array<string,mixed> $binding_ref Binding reference passed to the resolver.
	 * @return array<string,mixed>
	 */
	private function resolve_binding( array $binding_ref ): array {
		try {
			$result = $this->binding_resolver->resolve_direct_source_delivery( $binding_ref );
		} catch ( Throwable $exception ) {
			return array( 'state' => 'exception' );
		}
		$expected = array( 'schema_version', 'operation', 'state', 'reason_code', 'target' );
		if ( ! is_array( $result )
			|| ! self::exact_keys( $result, $expected )
			|| self::SCHEMA_VERSION !== ( $result['schema_version'] ?? null )
			|| 'resolve_direct_source_delivery' !== ( $result['operation'] ?? null )
			|| ! in_array( $result['state'] ?? null, array( 'ok', 'failed', 'conflict', 'unavailable' ), true )
			|| ! in_array( $result['reason_code'] ?? null, array( 'accepted', 'invalid_request', 'not_ready', 'stale_generation', 'conflict', 'transient_failure', 'permanent_failure', 'quarantined', 'not_found' ), true )
		) {
			self::close_nested_handle( $result );
			return array( 'state' => 'malformed' );
		}
		if ( 'ok' === $result['state'] ) {
			if ( 'accepted' === $result['reason_code'] && is_array( $result['target'] ) ) {
				return $result;
			}
			self::close_nested_handle( $result );
			return array( 'state' => 'malformed' );
		}
		if ( null === $result['target'] && 'accepted' !== $result['reason_code'] ) {
			return $result;
		}
		self::close_nested_handle( $result );
		return array( 'state' => 'malformed' );
	}

	/**
	 * Resolves one current source and checks its admission against the binding proof.
	 *
	 * @param array<string,mixed> $source_ref Source identity and generation from the resolved target.
	 * @param string              $expected_admission_fingerprint Admission fingerprint recorded by the direct-source proof.
	 * @return array<string,mixed>
	 */
	private function resolve_registry( array $source_ref, string $expected_admission_fingerprint ): array {
		try {
			$result = $this->source_registry->resolve(
				$source_ref['source_id'],
				Free_Library_Direct_Source_Admission_Contract::SOURCE_TYPE,
				$source_ref['source_configuration_generation']
			);
		} catch ( Throwable $exception ) {
			return array(
				'state'       => 'unavailable',
				'reason_code' => 'transient_failure',
			);
		}

		if ( ! is_array( $result ) ) {
			self::close_nested_handle( $result );
			return array(
				'state'       => 'failed',
				'reason_code' => 'permanent_failure',
			);
		}
		if ( array_keys( $result ) === array( 'state', 'reason' ) ) {
			if ( 'rejected' !== ( $result['state'] ?? null ) || ! is_string( $result['reason'] ?? null ) ) {
				self::close_nested_handle( $result );
				return array(
					'state'       => 'failed',
					'reason_code' => 'permanent_failure',
				);
			}
			$mapped = array(
				'invalid_request'       => array( 'failed', 'permanent_failure' ),
				'source_not_registered' => array( 'conflict', 'stale_generation' ),
				'admission_mismatch'    => array( 'conflict', 'stale_generation' ),
				'source_mismatch'       => array( 'conflict', 'stale_generation' ),
				'source_disabled'       => array( 'unavailable', 'not_ready' ),
				'source_not_ready'      => array( 'unavailable', 'not_ready' ),
				'descriptor_failed'     => array( 'unavailable', 'transient_failure' ),
				'malformed_descriptor'  => array( 'failed', 'permanent_failure' ),
			);
			if ( ! isset( $mapped[ $result['reason'] ] ) ) {
				self::close_nested_handle( $result );
				return array(
					'state'       => 'failed',
					'reason_code' => 'permanent_failure',
				);
			}
			return array(
				'state'       => $mapped[ $result['reason'] ][0],
				'reason_code' => $mapped[ $result['reason'] ][1],
			);
		}

		if ( ! self::exact_keys( $result, array( 'state', 'reason', 'source', 'admission', 'admission_fingerprint' ) )
			|| 'accepted' !== ( $result['state'] ?? null )
			|| 'accepted' !== ( $result['reason'] ?? null )
			|| ! $result['source'] instanceof Free_Library_Catalogue_Source
			|| ! is_array( $result['admission'] ?? null )
			|| ! is_string( $result['admission_fingerprint'] ?? null )
		) {
			self::close_nested_handle( $result );
			return array(
				'state'       => 'failed',
				'reason_code' => 'permanent_failure',
			);
		}
		$admission = Free_Library_Direct_Source_Admission_Contract::validate_complete_admission( $result['admission'] );
		if ( null === $admission
			|| ! self::valid_fingerprint( $result['admission_fingerprint'] )
			|| ! hash_equals( $admission['admission_fingerprint'], $result['admission_fingerprint'] )
		) {
			self::close_nested_handle( $result );
			return array(
				'state'       => 'failed',
				'reason_code' => 'permanent_failure',
			);
		}
		if ( ! hash_equals( $expected_admission_fingerprint, $admission['admission_fingerprint'] )
			|| $admission['source_uuid'] !== $source_ref['source_id']
			|| Free_Library_Direct_Source_Admission_Contract::SOURCE_TYPE !== $admission['source_type']
			|| $admission['source_configuration_generation'] !== $source_ref['source_configuration_generation']
		) {
			return array(
				'state'       => 'conflict',
				'reason_code' => 'stale_generation',
			);
		}
		return array(
			'state'  => 'accepted',
			'source' => $result['source'],
		);
	}

	/**
	 * Requests and validates one source observation.
	 *
	 * @param Free_Library_Catalogue_Source $source Admitted catalogue source used for the stat request.
	 * @param array<string,mixed>           $source_ref Protected source-object reference to inspect.
	 * @return array<string,mixed>
	 */
	private function stat_source( Free_Library_Catalogue_Source $source, array $source_ref ): array {
		try {
			$result = $source->stat( $source_ref );
		} catch ( Throwable $exception ) {
			return array( 'state' => 'exception' );
		}
		$expected = array( 'schema_version', 'state', 'observation', 'reason_code' );
		if ( ! self::exact_keys( $result, $expected )
			|| self::SCHEMA_VERSION !== ( $result['schema_version'] ?? null )
			|| ! in_array( $result['state'] ?? null, array( 'ok', 'denied', 'unavailable', 'conflict', 'failed' ), true )
			|| ! self::valid_reason( $result['reason_code'] ?? null )
		) {
			self::close_nested_handle( $result );
			return array( 'state' => 'malformed' );
		}
		if ( 'ok' !== $result['state'] ) {
			if ( null === $result['observation'] && 'accepted' !== $result['reason_code'] ) {
				return array(
					'state'       => $result['state'],
					'reason_code' => $result['reason_code'],
				);
			}
			self::close_nested_handle( $result );
			return array( 'state' => 'malformed' );
		}
		$observation = self::validated_observation( $result['observation'], $source_ref );
		if ( 'accepted' === $result['reason_code'] && null !== $observation ) {
			return array(
				'state'       => 'ok',
				'observation' => $observation,
			);
		}
		self::close_nested_handle( $result );
		return array( 'state' => 'malformed' );
	}

	/**
	 * Requests and validates one source read result.
	 *
	 * @param Free_Library_Catalogue_Source $source Admitted catalogue source used for the read request.
	 * @param array<string,mixed>           $source_ref Protected source-object reference to open.
	 * @param array<string,mixed>           $context Item delivery access context for the read.
	 * @return array<string,mixed>
	 */
	private function open_source( Free_Library_Catalogue_Source $source, array $source_ref, array $context ): array {
		try {
			$result = $source->open_read( $source_ref, $context );
		} catch ( Throwable $exception ) {
			return array( 'state' => 'exception' );
		}
		$expected = array( 'schema_version', 'state', 'read_handle', 'media_type', 'size_bytes', 'etag_fingerprint', 'reason_code' );
		if ( ! self::exact_keys( $result, $expected )
			|| self::SCHEMA_VERSION !== ( $result['schema_version'] ?? null )
			|| ! in_array( $result['state'] ?? null, array( 'ok', 'denied', 'unavailable', 'conflict', 'failed' ), true )
			|| ! self::valid_reason( $result['reason_code'] ?? null )
		) {
			self::close_nested_handle( $result );
			return array( 'state' => 'malformed' );
		}
		if ( 'ok' !== $result['state'] ) {
			if ( 'accepted' === $result['reason_code'] ) {
				self::close_nested_handle( $result );
				return array( 'state' => 'malformed' );
			}
			$state       = $result['state'];
			$reason_code = $result['reason_code'];
			self::close_nested_handle( $result );
			return array(
				'state'       => $state,
				'reason_code' => $reason_code,
			);
		}
		return $result;
	}

	/**
	 * Checks that the resolved source target matches the binding reference and proof shape.
	 *
	 * @param mixed               $target Candidate trusted resolved target.
	 * @param array<string,mixed> $binding_ref Requested binding reference to match.
	 * @return array<string,mixed>|null
	 */
	private static function validated_target( $target, array $binding_ref ): ?array {
		$keys = array( 'schema_version', 'binding_id', 'binding_revision', 'binding_fingerprint', 'subject_kind', 'subject_id', 'asset_kind', 'source_ref', 'proof', 'resolver_authority', 'resolved_at' );
		if ( ! is_array( $target )
			|| ! self::exact_keys( $target, $keys )
			|| self::SCHEMA_VERSION !== ( $target['schema_version'] ?? null )
			|| ! self::same_binding_ref( $target, $binding_ref )
			|| 'item' !== ( $target['subject_kind'] ?? null )
			|| ! is_int( $target['subject_id'] ?? null )
			|| $target['subject_id'] < 1
			|| 'source_object' !== ( $target['asset_kind'] ?? null )
			|| 'canonical_direct_source_delivery_proof' !== ( $target['resolver_authority'] ?? null )
			|| ! self::valid_timestamp( $target['resolved_at'] ?? null )
			|| ! is_array( $target['source_ref'] ?? null )
			|| ! is_array( $target['proof'] ?? null )
		) {
			return null;
		}

		$source_ref  = $target['source_ref'];
		$source_keys = array( 'schema_version', 'source_id', 'source_configuration_generation', 'identity_kind', 'identity_fingerprint', 'locator_ref', 'locator_fingerprint', 'observation_revision' );
		if ( ! self::exact_keys( $source_ref, $source_keys )
			|| self::SCHEMA_VERSION !== ( $source_ref['schema_version'] ?? null )
			|| ! Free_Library_Direct_Source_Delivery_Proof_Contract::valid_uuid( $source_ref['source_id'] ?? null )
			|| ! Free_Library_Direct_Source_Admission_Contract::valid_positive_int( $source_ref['source_configuration_generation'] ?? null )
			|| 'source_locator' !== ( $source_ref['identity_kind'] ?? null )
			|| ! Free_Library_Direct_Source_Delivery_Proof_Contract::valid_fingerprint( $source_ref['identity_fingerprint'] ?? null )
			|| ! Free_Library_Local_Mount_Allowlist::valid_locator( $source_ref['locator_ref'] ?? null )
			|| ! Free_Library_Direct_Source_Delivery_Proof_Contract::valid_fingerprint( $source_ref['locator_fingerprint'] ?? null )
			|| ! hash_equals( hash( 'sha256', $source_ref['locator_ref'] ), $source_ref['locator_fingerprint'] )
			|| ! Free_Library_Direct_Source_Delivery_Proof_Contract::valid_positive_int( $source_ref['observation_revision'] ?? null )
		) {
			return null;
		}

		$proof      = $target['proof'];
		$proof_keys = array( 'proof_contract_version', 'proof_fingerprint', 'source_object_observation_revision', 'expected_size_bytes', 'expected_etag_fingerprint', 'admission_fingerprint' );
		if ( ! self::exact_keys( $proof, $proof_keys )
			|| 1 !== ( $proof['proof_contract_version'] ?? null )
			|| ! Free_Library_Direct_Source_Delivery_Proof_Contract::valid_fingerprint( $proof['proof_fingerprint'] ?? null )
			|| ! Free_Library_Direct_Source_Delivery_Proof_Contract::valid_positive_int( $proof['source_object_observation_revision'] ?? null )
			|| ! Free_Library_Direct_Source_Delivery_Proof_Contract::valid_size_bytes( $proof['expected_size_bytes'] ?? null )
			|| ! Free_Library_Direct_Source_Delivery_Proof_Contract::valid_fingerprint( $proof['expected_etag_fingerprint'] ?? null )
			|| ! Free_Library_Direct_Source_Delivery_Proof_Contract::valid_fingerprint( $proof['admission_fingerprint'] ?? null )
			|| $source_ref['observation_revision'] !== $proof['source_object_observation_revision']
		) {
			return null;
		}

		return $target;
	}

	/**
	 * Compares the target binding identity with the requested reference.
	 *
	 * @param array<string,mixed> $target Resolved target envelope.
	 * @param array<string,mixed> $ref Requested binding reference.
	 */
	private static function same_binding_ref( array $target, array $ref ): bool {
		return $target['binding_id'] === $ref['binding_id']
			&& $target['binding_revision'] === $ref['binding_revision']
			&& is_string( $target['binding_fingerprint'] ?? null )
			&& hash_equals( $ref['binding_fingerprint'], $target['binding_fingerprint'] );
	}

	/**
	 * Checks source observation fields against the expected source reference.
	 *
	 * @param mixed               $observation Candidate source observation envelope.
	 * @param array<string,mixed> $source_ref Expected protected source-object reference.
	 * @return array<string,mixed>|null
	 */
	private static function validated_observation( $observation, array $source_ref ): ?array {
		$keys = array( 'schema_version', 'source_object_ref', 'display_name', 'media_type', 'size_bytes', 'modified_at', 'etag_fingerprint', 'checksum_fingerprint' );
		if ( ! is_array( $observation )
			|| ! self::exact_keys( $observation, $keys )
			|| self::SCHEMA_VERSION !== ( $observation['schema_version'] ?? null )
			|| ( $observation['source_object_ref'] ?? null ) !== $source_ref
			|| ! is_string( $observation['display_name'] ?? null )
			|| strlen( $observation['display_name'] ) > 255
			|| 1 !== preg_match( '//u', $observation['display_name'] )
			|| 0 !== preg_match( '/[\x00-\x1F\x7F]/', $observation['display_name'] )
			|| ! self::valid_media_type( $observation['media_type'] ?? null )
			|| ! Free_Library_Direct_Source_Delivery_Proof_Contract::valid_size_bytes( $observation['size_bytes'] ?? null )
			|| $observation['size_bytes'] < 1
			|| ! self::valid_timestamp( $observation['modified_at'] ?? null )
			|| ! self::valid_fingerprint( $observation['etag_fingerprint'] ?? null )
			|| null !== ( $observation['checksum_fingerprint'] ?? null )
		) {
			return null;
		}
		return $observation;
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
	 * Checks the supported request shape and operation.
	 *
	 * @param array<string,mixed> $value Candidate delivery request.
	 */
	private static function valid_delivery_request( array $value ): bool {
		return self::exact_keys( $value, array( 'schema_version', 'operation', 'range', 'response_preference' ) )
			&& self::SCHEMA_VERSION === ( $value['schema_version'] ?? null )
			&& in_array( $value['operation'] ?? null, array( 'content.read', 'content.download' ), true )
			&& null === ( $value['range'] ?? null )
			&& 'application_stream' === ( $value['response_preference'] ?? null );
	}

	/**
	 * Checks the canonical decision envelope shape and values.
	 *
	 * @param array<string,mixed> $value Candidate canonical policy decision.
	 */
	private static function valid_decision_shape( array $value ): bool {
		$expected = array( 'schema_version', 'allowed', 'operation', 'subject', 'principal', 'factors', 'reason', 'credential', 'cache', 'authority' );
		if ( ! self::exact_keys( $value, $expected )
			|| self::SCHEMA_VERSION !== ( $value['schema_version'] ?? null )
			|| ! is_bool( $value['allowed'] ?? null )
			|| ! in_array( $value['operation'] ?? null, array( 'content.read', 'content.download' ), true )
			|| ! self::valid_opaque_id( $value['authority'] ?? null )
		) {
			return false;
		}
		if ( ! is_array( $value['subject'] ?? null )
			|| ! self::exact_keys( $value['subject'], array( 'kind', 'id' ) )
			|| 'item' !== ( $value['subject']['kind'] ?? null )
			|| ! is_int( $value['subject']['id'] ?? null )
			|| $value['subject']['id'] < 1
		) {
			return false;
		}
		if ( ! is_array( $value['principal'] ?? null )
			|| ! self::exact_keys( $value['principal'], array( 'kind' ) )
			|| ! in_array( $value['principal']['kind'] ?? null, array( 'anonymous', 'wp_user', 'service' ), true )
			|| ! is_array( $value['factors'] ?? null )
			|| ! is_array( $value['reason'] ?? null )
			|| ! self::exact_keys( $value['reason'], array( 'code' ) )
			|| ! self::valid_opaque_id( $value['reason']['code'] ?? null )
		) {
			return false;
		}
		if ( ! is_array( $value['credential'] ?? null )
			|| ! self::exact_keys( $value['credential'], array( 'kind', 'present' ) )
			|| ! in_array( $value['credential']['kind'] ?? null, array( 'none', 'share_token', 'media_capability', 'application_password' ), true )
			|| ! is_bool( $value['credential']['present'] ?? null )
			|| ! is_array( $value['cache'] ?? null )
			|| ! self::exact_keys( $value['cache'], array( 'scope' ) )
			|| ! self::valid_opaque_id( $value['cache']['scope'] ?? null )
		) {
			return false;
		}
		return 'accepted' === ( Free_Library_Source_Canonical_JSON::encode( $value )['state'] ?? null );
	}

	/**
	 * Checks whether a reason belongs to the accepted finite vocabulary.
	 *
	 * @param mixed $value Candidate reason code.
	 */
	private static function valid_reason( $value ): bool {
		return is_string( $value ) && in_array( $value, array( 'accepted', 'invalid_request', 'not_ready', 'stale_generation', 'not_found', 'forbidden', 'conflict', 'transient_failure', 'permanent_failure', 'cancelled', 'quarantined' ), true );
	}

	/**
	 * Checks whether a media type has the accepted bounded syntax.
	 *
	 * @param mixed $value Candidate media type.
	 */
	private static function valid_media_type( $value ): bool {
		return is_string( $value )
			&& strlen( $value ) <= 191
			&& 1 === preg_match( '/^[a-z0-9!#$&^_.+~-]+\/[a-z0-9!#$&^_.+~-]+$/D', $value );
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
		return is_string( $value )
			&& '' !== $value
			&& strlen( $value ) <= 191
			&& trim( $value ) === $value
			&& 1 === preg_match( '//u', $value )
			&& 0 === preg_match( '/[\x00-\x1F\x7F]/', $value );
	}

	/**
	 * Checks for a valid UTC timestamp in the accepted format and year range.
	 *
	 * @param mixed $value Candidate UTC timestamp.
	 */
	private static function valid_timestamp( $value ): bool {
		if ( ! is_string( $value )
			|| 1 !== preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value )
			|| (int) substr( $value, 0, 4 ) < 1000
		) {
			return false;
		}
		try {
			$parsed = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, new DateTimeZone( 'UTC' ) );
		} catch ( Throwable $exception ) {
			return false;
		}
		return false !== $parsed && $parsed->format( 'Y-m-d H:i:s' ) === $value;
	}

	/**
	 * Closes a resource returned in an invalid result.
	 *
	 * @param mixed $value Candidate value to close when it is a resource.
	 */
	private static function close_unexpected_handle( $value ): void {
		if ( is_resource( $value ) ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Invalid source results must not leak a server handle.
			@fclose( $value );
		}
	}

	/**
	 * Closes any resource nested in a malformed result.
	 *
	 * @param mixed $value Candidate result that may contain a resource.
	 */
	private static function close_nested_handle( $value ): void {
		if ( is_resource( $value ) ) {
			self::close_unexpected_handle( $value );
			return;
		}
		if ( ! is_array( $value ) ) {
			return;
		}
		foreach ( $value as $nested ) {
			self::close_nested_handle( $nested );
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
			'state'             => in_array( $state, array( 'ok', 'denied', 'unavailable', 'conflict', 'failed' ), true ) ? $state : 'failed',
			'strategy'          => null,
			'delivery_handle'   => null,
			'media_type'        => null,
			'size_bytes'        => null,
			'expires_at'        => null,
			'token_fingerprint' => null,
			'reason_code'       => self::valid_reason( $reason ) ? $reason : 'transient_failure',
		);
	}
}
