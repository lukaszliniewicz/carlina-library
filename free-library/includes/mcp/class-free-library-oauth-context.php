<?php
/**
 * Request-local delegation and explicit-principal delivery reproof.
 *
 * @package FreeLibrary
 */

use WpMcpConnect\Contracts\DelegationReferenceV1;
use WpMcpConnect\Contracts\ResourceDefinitionV1;
use WpMcpConnect\Contracts\VerifiedRequestContextV1;
use WpMcpConnect\Resource\Registry;
use WpMcpConnect\WordPress\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Versioned external companion API properties.

/** No token, principal or authorization decision is stored outside a callback. */
final class Free_Library_OAuth_Context {
	/** Library's registered Connect resource ID. */
	private const SOURCE_ID = 'free-library';

	/** Optional, installation-owned map of Library scopes to registered source scopes. */
	private const SOURCE_FILTER = 'free_library_oauth_delegation_sources';

	/** The stable Library logical scope vocabulary used by adapters. */
	private const LOGICAL_SCOPES = array(
		'library.read',
		'library.personal.write',
		'library.content.write',
		'library.sharing',
		'library.import',
	);

	/** Stable identity mapping for Library's own registered source. */
	private const LOGICAL_SCOPE_MAP = array(
		'library.read'           => 'library.read',
		'library.personal.write' => 'library.personal.write',
		'library.content.write'  => 'library.content.write',
		'library.sharing'        => 'library.sharing',
		'library.import'         => 'library.import',
	);

	/**
	 * Current verified Bearer request; native authentication has no delegation.
	 *
	 * @var VerifiedRequestContextV1|null
	 */
	private static ?VerifiedRequestContextV1 $current = null;

	/**
	 * Enter an already verified app callback and restore nesting on every exit.
	 *
	 * @template TResult
	 * @param VerifiedRequestContextV1 $context Companion-verified context.
	 * @param callable(): TResult      $callback Protected callback.
	 * @return TResult
	 */
	public static function run( VerifiedRequestContextV1 $context, callable $callback ): mixed {
		$prior         = self::$current;
		self::$current = $context;
		try {
			return $callback();
		} finally {
			self::$current = $prior;
		}
	}

	/**
	 * Return the current local or shared verified OAuth context without opening
	 * the companion runtime. Older hosts without the inspection API retain the
	 * existing local-only behavior.
	 *
	 * @return VerifiedRequestContextV1|null
	 * @throws RuntimeException When local and shared verified contexts disagree.
	 */
	public static function current(): ?VerifiedRequestContextV1 {
		$shared = null;
		if ( class_exists( Plugin::class ) ) {
			try {
				$plugin = Plugin::instance();
				if ( null !== $plugin && self::supports_context_inspection( $plugin ) ) {
					$candidate = $plugin->currentContext();
					if ( $candidate instanceof VerifiedRequestContextV1 ) {
						$shared = $candidate;
					}
				}
			} catch ( Throwable ) {
				// A failed passive inspection cannot prove native identity is safe.
				throw new RuntimeException( 'Shared OAuth context inspection is unavailable.' );
			}
		}

		if ( null !== self::$current && null !== $shared && self::$current !== $shared ) {
			throw new RuntimeException( 'Multiple verified OAuth contexts are active.' );
		}

		return $shared ?? self::$current;
	}

	/**
	 * Capture a current, compact reference for an app-signed capability.
	 *
	 * Native requests return null. An OAuth request with an unknown source,
	 * incomplete mapping or unavailable lifecycle authority throws, so it can
	 * never mint a native credential instead.
	 *
	 * @param array $scopes Required Library logical scopes.
	 * @phpstan-param list<string> $scopes
	 * @return array{id:string,exp:int,binding:string}|null
	 * @throws RuntimeException When current delegation cannot be reproved.
	 */
	public static function capture( array $scopes = array( 'library.read' ) ): ?array {
		$context = self::current();
		if ( null === $context ) {
			return null;
		}

		try {
			$reference = $context->delegationReference();
			if ( ! $reference instanceof DelegationReferenceV1 ) {
				throw new RuntimeException( 'Delegation reference unavailable.' );
			}

			$registry = self::registry();
			$sources  = self::sources( $registry );
			$source   = self::source_for_context( $context, $sources );
			if ( null === $source ) {
				throw new RuntimeException( 'Registered delegation source unavailable.' );
			}

			$mapped_scopes = self::map_scopes( $scopes, $source['scopes'] );
			if ( null === $mapped_scopes || ! self::context_matches( $context, $source['resource'], $reference, $context->actorId(), $mapped_scopes ) ) {
				throw new RuntimeException( 'Current delegation does not match its registered source.' );
			}

			$verified = $registry->verifyDelegation( $source['resource']->id, $reference );
			if ( ! self::context_matches( $verified, $source['resource'], $reference, $context->actorId(), $mapped_scopes ) ) {
				throw new RuntimeException( 'Delegated credential reproof failed.' );
			}

			$after = self::current();
			if ( $after !== $context || ! self::same_reference( $after->delegationReference(), $reference ) ) {
				throw new RuntimeException( 'Delegation identity changed during reproof.' );
			}

			return array(
				'id'      => $reference->credentialId,
				'exp'     => $reference->expiresAt,
				'binding' => $reference->binding,
			);
		} catch ( Throwable ) {
			throw new RuntimeException( 'Current delegated credential unavailable.' );
		}
	}

	/**
	 * Reprove an authenticated app capability without rebinding the global user.
	 *
	 * This method does not authenticate its caller. The app must first verify its
	 * own signature, exact object/action/resource and bounded times.
	 *
	 * @param mixed $value Signed compact reference.
	 * @param int   $actor Signed issuing actor.
	 * @param array $scopes Required Library logical scopes.
	 * @phpstan-param list<string> $scopes
	 * @return bool
	 */
	public static function verify( $value, int $actor, array $scopes = array( 'library.read' ) ): bool {
		try {
			if ( ! self::valid_payload( $value, $actor ) || null === self::map_scopes( $scopes, self::LOGICAL_SCOPE_MAP ) ) {
				return false;
			}

			$reference = new DelegationReferenceV1( $value['id'], $value['exp'], $value['binding'] );
			$registry  = self::registry();
			$sources   = self::sources( $registry );
			foreach ( $sources as $source ) {
				$mapped_scopes = self::map_scopes( $scopes, $source['scopes'] );
				if ( null === $mapped_scopes ) {
					continue;
				}

				try {
					$context = $registry->verifyDelegation( $source['resource']->id, $reference );
					if ( self::context_matches( $context, $source['resource'], $reference, $actor, $mapped_scopes ) ) {
						return true;
					}
				} catch ( Throwable ) {
					// A failed source is isolated; the fixed source list bounds retries.
					continue;
				}
			}
		} catch ( Throwable ) {
			// Invalid payload, source configuration or unavailable registry denies.
			return false;
		}

		return false;
	}

	/** Return whether a signed payload has the original strict three-field shape.
	 *
	 * @param mixed $value Signed compact reference.
	 * @param int   $actor Signed issuing actor.
	 * @return bool
	 */
	private static function valid_payload( $value, int $actor ): bool {
		return is_array( $value )
			&& 3 === count( $value )
			&& array() === array_diff( array( 'id', 'exp', 'binding' ), array_keys( $value ) )
			&& is_string( $value['id'] ?? null )
			&& is_int( $value['exp'] ?? null )
			&& is_string( $value['binding'] ?? null )
			&& $actor > 0
			&& $value['exp'] > time();
	}

	/**
	 * Detect the optional passive accessor across supported companion versions.
	 *
	 * @param object $plugin Existing companion singleton.
	 * @return bool
	 */
	private static function supports_context_inspection( object $plugin ): bool {
		return is_callable( array( $plugin, 'currentContext' ) );
	}

	/**
	 * Return the one existing Connect registry, opened only for delegated proof.
	 *
	 * @return Registry
	 * @throws RuntimeException When the companion or registry is unavailable.
	 */
	private static function registry(): Registry {
		if ( ! class_exists( Plugin::class ) ) {
			throw new RuntimeException( 'Delegation registry unavailable.' );
		}
		$plugin = Plugin::instance();
		if ( null === $plugin ) {
			throw new RuntimeException( 'Delegation registry unavailable.' );
		}
		return $plugin->runtime()->registry;
	}

	/**
	 * Resolve Library and at most seven optional source mappings against the
	 * currently registered Connect resource vocabulary.
	 *
	 * @param Registry $registry Current Connect registry.
	 * @return array<string,array{resource:ResourceDefinitionV1,scopes:array<string,string>}>
	 * @throws RuntimeException When source configuration is malformed.
	 */
	private static function sources( Registry $registry ): array {
		$library_resource = self::registered_resource( $registry, self::SOURCE_ID );
		$library_map      = self::LOGICAL_SCOPE_MAP;
		if ( ! self::resource_declares( $library_resource, array_values( $library_map ) ) ) {
			throw new RuntimeException( 'Library source registration is unavailable.' );
		}

		$sources    = array(
			self::SOURCE_ID => array(
				'resource' => $library_resource,
				'scopes'   => $library_map,
			),
		);
		$configured = function_exists( 'apply_filters' ) ? apply_filters( self::SOURCE_FILTER, array() ) : array();
		if ( ! is_array( $configured ) || count( $configured ) > 7 || ( array() !== $configured && array_is_list( $configured ) ) ) {
			throw new RuntimeException( 'Delegation source configuration is malformed.' );
		}

		foreach ( $configured as $source_id => $mapping ) {
			if ( ! is_string( $source_id ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,63}$/D', $source_id ) || self::SOURCE_ID === $source_id
				|| ! is_array( $mapping ) || array() === $mapping || array_is_list( $mapping ) ) {
				throw new RuntimeException( 'Delegation source configuration is malformed.' );
			}

			$resource = self::registered_resource( $registry, $source_id );
			foreach ( $mapping as $logical_scope => $source_scope ) {
				if ( ! is_string( $logical_scope ) || ! in_array( $logical_scope, self::LOGICAL_SCOPES, true )
					|| ! is_string( $source_scope ) || '' === $source_scope
					|| ! in_array( $source_scope, $resource->scopes, true ) ) {
					throw new RuntimeException( 'Delegation source configuration is malformed.' );
				}
			}

			$sources[ $source_id ] = array(
				'resource' => $resource,
				'scopes'   => $mapping,
			);
		}

		return $sources;
	}

	/**
	 * Return one exact registered source definition or fail closed.
	 *
	 * @param Registry $registry Current Connect registry.
	 * @param string   $source_id Exact registered Connect resource ID.
	 * @return ResourceDefinitionV1
	 * @throws RuntimeException When the source is not registered.
	 */
	private static function registered_resource( Registry $registry, string $source_id ): ResourceDefinitionV1 {
		$definition = $registry->byId( $source_id );
		if ( ! $definition instanceof ResourceDefinitionV1 || $definition->id !== $source_id ) {
			throw new RuntimeException( 'Registered delegation resource is unavailable.' );
		}

		return $definition;
	}

	/**
	 * Ensure every built-in scope was declared by the Library resource.
	 *
	 * @param ResourceDefinitionV1 $definition Registered resource.
	 * @param array                $scopes Required logical scopes.
	 * @phpstan-param array<mixed,mixed> $scopes
	 * @return bool
	 */
	private static function resource_declares( ResourceDefinitionV1 $definition, array $scopes ): bool {
		return array() === array_diff( $scopes, $definition->scopes );
	}

	/**
	 * Match the active context to exactly one registered source URI.
	 *
	 * @param VerifiedRequestContextV1                                                       $context Active verified context.
	 * @param array<string,array{resource:ResourceDefinitionV1,scopes:array<string,string>}> $sources Registered candidates.
	 * @return array{resource:ResourceDefinitionV1,scopes:array<string,string>}|null
	 * @throws RuntimeException When multiple registered sources share a URI.
	 */
	private static function source_for_context( VerifiedRequestContextV1 $context, array $sources ): ?array {
		$match = null;
		foreach ( $sources as $source ) {
			if ( $source['resource']->uri !== $context->resourceUri ) {
				continue;
			}
			if ( null !== $match ) {
				throw new RuntimeException( 'Delegation source URI is ambiguous.' );
			}
			$match = $source;
		}
		return $match;
	}

	/** Map every required Library logical scope to a registered source scope.
	 *
	 * @param array                $scopes Required Library logical scopes.
	 * @phpstan-param array<mixed,mixed> $scopes
	 * @param array<string,string> $mapping Registered logical-to-source mapping.
	 * @return list<string>|null
	 */
	private static function map_scopes( array $scopes, array $mapping ): ?array {
		if ( ! array_is_list( $scopes ) ) {
			return null;
		}
		$mapped = array();
		foreach ( $scopes as $scope ) {
			if ( ! is_string( $scope ) || ! in_array( $scope, self::LOGICAL_SCOPES, true ) || ! isset( $mapping[ $scope ] ) ) {
				return null;
			}
			$mapped[] = $mapping[ $scope ];
		}
		return array_values( array_unique( $mapped ) );
	}

	/**
	 * Check the exact registered source, actor, reference and every mapped scope.
	 *
	 * @param mixed                 $context Candidate verified context.
	 * @param ResourceDefinitionV1  $definition Registered source.
	 * @param DelegationReferenceV1 $reference Expected compact reference.
	 * @param int                   $actor Expected explicit actor.
	 * @param array                 $scopes Required mapped source scopes.
	 * @phpstan-param list<string>  $scopes
	 * @return bool
	 */
	private static function context_matches( $context, ResourceDefinitionV1 $definition, DelegationReferenceV1 $reference, int $actor, array $scopes ): bool {
		if ( ! $context instanceof VerifiedRequestContextV1 || $context->actorId() !== $actor
			|| $context->resourceUri !== $definition->uri || ! self::same_reference( $context->delegationReference(), $reference ) ) {
			return false;
		}
		return array() === array_diff( $scopes, $context->scopes );
	}

	/** Compare only the exact compact reference fields, using constant-time binding equality.
	 *
	 * @param mixed                 $left Current reference candidate.
	 * @param DelegationReferenceV1 $right Expected reference.
	 * @return bool
	 */
	private static function same_reference( $left, DelegationReferenceV1 $right ): bool {
		return $left instanceof DelegationReferenceV1
			&& $left->credentialId === $right->credentialId
			&& $left->expiresAt === $right->expiresAt
			&& hash_equals( $left->binding, $right->binding );
	}
}
