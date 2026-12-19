<?php
/**
 * Registered OAuth delegation-source context and reproof contract tests.
 *
 * @package FreeLibrary
 */

// phpcs:disable Universal.Namespaces.DisallowCurlyBraceSyntax, Universal.Namespaces.DisallowDeclarationWithoutName, Universal.Namespaces.OneDeclarationPerFile -- The isolated fixture must define exact companion namespaces and global WordPress hooks in one process.
// phpcs:disable Squiz.Commenting, Generic.Commenting -- Compact test doubles expose only the contract fields and behaviors asserted below.
// phpcs:disable WordPress.NamingConventions.ValidVariableName, WordPress.NamingConventions.ValidFunctionName -- Synthetic companion methods and fields mirror its camelCase API exactly.
// phpcs:disable Generic.Classes.DuplicateClassName.Found -- Conditional Plugin doubles represent old and new companion host versions.
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.PHP.YodaConditions.NotYoda -- Output is fixed CLI-only test status; assertions use ordinary strict comparisons.
// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter -- Some callbacks retain the exact registry signature while a case ignores inputs.
namespace {
	// phpcs:disable WordPress.Files.FileName -- Repository PHP contract tests use the exact .test.php suffix.
	// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed, Generic.Files.OneObjectStructurePerFile.MultipleFound -- This isolated test keeps finite WordPress and companion fakes in one process.
	define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
	$GLOBALS['oauth_source_legacy_host'] = in_array( '--legacy-host', $argv ?? array(), true );
	$GLOBALS['oauth_source_failures']    = array();
	$GLOBALS['oauth_source_assertions']  = 0;
}

namespace WpMcpConnect\Contracts {
	/** Synthetic exact delegation reference for this isolated contract test. */
	final class DelegationReferenceV1 {
		public function __construct(
			public string $credentialId,
			public int $expiresAt,
			public string $binding
		) {}
	}

	/** Synthetic verifier-produced context matching the companion boundary. */
	final class VerifiedRequestContextV1 {
		/** @param list<string> $scopes */
		public function __construct(
			private int $actor_id,
			public string $resourceUri,
			public array $scopes,
			private ?DelegationReferenceV1 $reference
		) {}

		/** Return the exact verified principal. */
		public function actorId(): int { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Mirrors the companion context API.
			return $this->actor_id;
		}

		/** Return the opaque delegated credential reference. */
		public function delegationReference(): ?DelegationReferenceV1 {
			return $this->reference;
		}
	}

	/** Registered source metadata consumed by the production adapter. */
	final class ResourceDefinitionV1 {
		/** @param list<string> $scopes */
		public function __construct(
			public string $id,
			public string $uri,
			public array $scopes
		) {}
	}
}

namespace WpMcpConnect\Resource {
	use WpMcpConnect\Contracts\DelegationReferenceV1;
	use WpMcpConnect\Contracts\ResourceDefinitionV1;
	use WpMcpConnect\Contracts\VerifiedRequestContextV1;

	/** Finite Connect registry double for exact source lookup and reproof. */
	final class Registry {
		/** @var array<string,ResourceDefinitionV1> */
		public array $resources = array();
		/** @var list<string> */
		public array $verification_calls = array();
		/** @var callable|null */
		public $verification_handler = null;

		/** Return one exactly registered resource. */
		public function byId( string $source_id ): ?ResourceDefinitionV1 {
			return $this->resources[ $source_id ] ?? null;
		}

		/** Recheck one source against the supplied compact reference. */
		public function verifyDelegation( string $source_id, DelegationReferenceV1 $reference ): VerifiedRequestContextV1 {
			$this->verification_calls[] = $source_id . ( '' !== $reference->credentialId ? ':reference' : ':missing' );
			if ( is_callable( $this->verification_handler ) ) {
				return ( $this->verification_handler )( $source_id, $reference );
			}
			throw new \RuntimeException( 'Synthetic source unavailable.' );
		}
	}
}

namespace WpMcpConnect\WordPress {
	/** Synthetic companion shell; legacy mode intentionally omits currentContext(). */
	if ( $GLOBALS['oauth_source_legacy_host'] ) {
		final class Plugin {
			/** @var self|null */
			private static ?self $active = null;
			public mixed $testRuntime    = null;
			public int $runtimeCalls     = 0;

			public static function setInstance( ?self $fixture_plugin ): void {
				self::$active = $fixture_plugin;
			}

			public static function instance(): ?self {
				return self::$active;
			}

			public function runtime(): mixed {
				++$this->runtimeCalls;
				return $this->testRuntime;
			}
		}
	} else {
		final class Plugin {
			/** @var self|null */
			private static ?self $active = null;
			public mixed $sharedContext  = null;
			public mixed $testRuntime    = null;
			public int $contextCalls     = 0;
			public int $runtimeCalls     = 0;

			public static function setInstance( ?self $fixture_plugin ): void {
				self::$active = $fixture_plugin;
			}

			public static function instance(): ?self {
				return self::$active;
			}

			/** Inspect only the already-open bridge state. */
			public function currentContext(): mixed { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Mirrors the optional companion API.
				++$this->contextCalls;
				return $this->sharedContext;
			}

			public function runtime(): mixed {
				++$this->runtimeCalls;
				return $this->testRuntime;
			}
		}
	}
}

namespace {
	use WpMcpConnect\Contracts\DelegationReferenceV1;
	use WpMcpConnect\Contracts\ResourceDefinitionV1;
	use WpMcpConnect\Contracts\VerifiedRequestContextV1;
	use WpMcpConnect\Resource\Registry as OAuth_Source_Test_Registry;
	use WpMcpConnect\WordPress\Plugin;

	$GLOBALS['oauth_source_aliases'] = array();

	/** Return the synthetic source configuration installed through the filter. */
	function apply_filters( $hook, $value, ...$args ) {
		unset( $args );
		return 'free_library_oauth_delegation_sources' === $hook ? $GLOBALS['oauth_source_aliases'] : $value;
	}

	/** Assert one isolated contract condition without printing credential data. */
	function oauth_source_assert( $condition, string $label ): void {
		++$GLOBALS['oauth_source_assertions'];
		if ( ! $condition ) {
			$GLOBALS['oauth_source_failures'][] = $label;
		}
	}

	/** Assert that an operation throws the requested safe exception type. */
	function oauth_source_throws( callable $callback, string $exception, string $label ): ?Throwable {
		try {
			$callback();
		} catch ( Throwable $error ) {
			oauth_source_assert( $error instanceof $exception, $label . ' exception type' );
			return $error;
		}
		oauth_source_assert( false, $label . ' throws' );
		return null;
	}

	/** Return the exact five Library logical scopes used by registered sources. */
	function oauth_source_library_scopes(): array {
		return array(
			'library.read',
			'library.personal.write',
			'library.content.write',
			'library.sharing',
			'library.import',
		);
	}

	/** Create a synthetic, non-token credential reference. */
	function oauth_source_reference( string $source_id = 'synthetic-reference', ?int $expiry = null, string $binding = '' ): DelegationReferenceV1 {
		return new DelegationReferenceV1(
			$source_id,
			$expiry ?? time() + 300,
			'' !== $binding ? $binding : str_repeat( 'a', 64 )
		);
	}

	/** Compare reference values without printing or retaining credential data. */
	function oauth_source_same_reference( $left, $right ): bool {
		return $left instanceof DelegationReferenceV1
			&& $right instanceof DelegationReferenceV1
			&& $left->credentialId === $right->credentialId
			&& $left->expiresAt === $right->expiresAt
			&& $left->binding === $right->binding;
	}

	/** Create a verified context from only the fields used by this boundary. */
	function oauth_source_context(
		int $actor,
		string $uri,
		array $scopes,
		?DelegationReferenceV1 $reference = null
	): VerifiedRequestContextV1 {
		return new VerifiedRequestContextV1( $actor, $uri, $scopes, $reference ?? oauth_source_reference() );
	}

	/** Create an exact registered resource definition. */
	function oauth_source_resource( string $source_id, string $uri, array $scopes ): ResourceDefinitionV1 {
		return new ResourceDefinitionV1( $source_id, $uri, $scopes );
	}

	/** Return the logical built-in resource and a fresh fake runtime. */
	function oauth_source_runtime( array $extra_resources = array() ): array {
		$registry  = new OAuth_Source_Test_Registry();
		$resources = array_merge(
			array(
				oauth_source_resource(
					'free-library',
					'https://library.example.test/wp-json/free-library/v1/mcp',
					oauth_source_library_scopes()
				),
			),
			$extra_resources
		);
		foreach ( $resources as $resource ) {
			$registry->resources[ $resource->id ] = $resource;
		}
		return array( $registry, (object) array( 'registry' => $registry ) );
	}

	/** Install an isolated fake plugin and registry for the next case. */
	function oauth_source_reset( array $extra_resources = array() ): array {
		[ $registry, $runtime ] = oauth_source_runtime( $extra_resources );
		$fixture_plugin         = new Plugin();
		if ( ! $GLOBALS['oauth_source_legacy_host'] ) {
			$fixture_plugin->sharedContext = null;
		}
		$fixture_plugin->testRuntime = $runtime;
		Plugin::setInstance( $fixture_plugin );
		$GLOBALS['oauth_source_aliases'] = array();
		return array( $fixture_plugin, $registry );
	}

	/** Finish one test mode and return a status without exposing fixture values. */
	function oauth_source_finish( string $label ): void {
		$failures = $GLOBALS['oauth_source_failures'];
		if ( array() !== $failures ) {
			foreach ( $failures as $failure ) {
				fwrite( STDERR, 'FAIL: ' . $failure . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Writes fixed assertion labels to this isolated CLI fixture.
			}
			exit( 1 );
		}
		echo $label . ': ' . $GLOBALS['oauth_source_assertions'] . " assertions passed.\n";
	}

	require_once dirname( __DIR__ ) . '/free-library/includes/mcp/class-free-library-oauth-context.php';

	/** Reproduce the new shared-context visibility/capture regression by itself. */
	function oauth_source_preimage_probe(): void {
		$network_resource                = oauth_source_resource(
			'network',
			'https://network.example.test/wp-json/iarf/v1/mcp',
			array( 'network.read', 'network.write' )
		);
		[ $fixture_plugin, $registry ]   = oauth_source_reset( array( $network_resource ) );
		$GLOBALS['oauth_source_aliases'] = array(
			'network' => array( 'library.read' => 'network.read' ),
		);
		$reference                       = oauth_source_reference();
		$shared                          = oauth_source_context( 41, $network_resource->uri, array( 'network.read' ), $reference );
		$fixture_plugin->sharedContext   = $shared;
		$registry->verification_handler  = static fn( string $source_id, DelegationReferenceV1 $candidate ): ?VerifiedRequestContextV1 =>
			'network' === $source_id && $reference === $candidate ? $shared : null;

		oauth_source_assert( $shared === Free_Library_OAuth_Context::current(), 'shared context is visible before capture' );
		oauth_source_assert(
			array(
				'id'      => $reference->credentialId,
				'exp'     => $reference->expiresAt,
				'binding' => $reference->binding,
			) === Free_Library_OAuth_Context::capture(),
			'shared context captures its original three-field reference'
		);
		oauth_source_assert( array( 'network:reference' ) === $registry->verification_calls, 'shared capture rechecks the registered source' );
	}

	if ( in_array( '--preimage-only', $argv ?? array(), true ) ) {
		oauth_source_preimage_probe();
		oauth_source_finish( 'OAuth delegation source preimage' );
	}

	if ( $GLOBALS['oauth_source_legacy_host'] ) {
		[ $fixture_plugin, $registry ] = oauth_source_reset();
		oauth_source_assert( null === Free_Library_OAuth_Context::current(), 'legacy native request has no local OAuth context' );
		oauth_source_assert( 0 === $fixture_plugin->runtimeCalls, 'legacy native inspection does not open runtime' );
		$reference                      = oauth_source_reference();
		$local                          = oauth_source_context(
			41,
			'https://library.example.test/wp-json/free-library/v1/mcp',
			oauth_source_library_scopes(),
			$reference
		);
		$registry->verification_handler = static fn( string $source_id, DelegationReferenceV1 $candidate ): ?VerifiedRequestContextV1 =>
			'free-library' === $source_id && $reference === $candidate ? $local : null;
		Free_Library_OAuth_Context::run(
			$local,
			static function () use ( $local, $reference ): void {
				oauth_source_assert( $local === Free_Library_OAuth_Context::current(), 'legacy host retains the local verified context' );
				oauth_source_assert(
					$reference->credentialId === ( Free_Library_OAuth_Context::capture() )['id'],
					'legacy host retains local Library capture'
				);
			}
		);
		oauth_source_assert( 1 === $fixture_plugin->runtimeCalls, 'legacy local capture opens the registry only after a context exists' );
		oauth_source_finish( 'OAuth delegation legacy-host compatibility' );
		exit( 0 );
	}

	// The focused preimage probe is included in the full regression run.
	oauth_source_preimage_probe();

	// Native requests see no OAuth context, and inspection never opens runtime().
	[ $fixture_plugin, $registry ] = oauth_source_reset();
	oauth_source_assert( null === Free_Library_OAuth_Context::current(), 'native request has no OAuth context' );
	oauth_source_assert( null === Free_Library_OAuth_Context::capture(), 'native capture remains null' );
	oauth_source_assert( 0 === $fixture_plugin->runtimeCalls, 'native context inspection never calls runtime' );
	$fixture_plugin->sharedContext = new \stdClass(); // Represents a non-OAuth native bridge context.
	oauth_source_assert( null === Free_Library_OAuth_Context::current(), 'native non-verified bridge context remains native' );
	oauth_source_assert( 0 === $fixture_plugin->runtimeCalls, 'native bridge inspection still does not open runtime' );

	// Library's own source keeps the exact original logical scope vocabulary.
	[ $fixture_plugin, $registry ]  = oauth_source_reset();
	$reference                      = oauth_source_reference();
	$local                          = oauth_source_context(
		41,
		'https://library.example.test/wp-json/free-library/v1/mcp',
		oauth_source_library_scopes(),
		$reference
	);
	$registry->verification_handler = static fn( string $source_id, DelegationReferenceV1 $candidate ): ?VerifiedRequestContextV1 =>
		'free-library' === $source_id && $reference === $candidate ? $local : null;
	Free_Library_OAuth_Context::run(
		$local,
		static function () use ( $local, $reference ): void {
			oauth_source_assert( $local === Free_Library_OAuth_Context::current(), 'local Library context remains visible' );
			oauth_source_assert(
				array(
					'id'      => $reference->credentialId,
					'exp'     => $reference->expiresAt,
					'binding' => $reference->binding,
				) === Free_Library_OAuth_Context::capture( oauth_source_library_scopes() ),
				'Library source retains all five identity scope mappings'
			);
		}
	);
	oauth_source_assert( null === Free_Library_OAuth_Context::current(), 'local context is restored after callback exit' );

	// A foreign context must match one registered exact URI and configured alias.
	$network_resource                = oauth_source_resource(
		'network',
		'https://network.example.test/wp-json/iarf/v1/mcp',
		array( 'network.read', 'network.write' )
	);
	[ $fixture_plugin, $registry ]   = oauth_source_reset( array( $network_resource ) );
	$GLOBALS['oauth_source_aliases'] = array(
		'network' => array(
			'library.read'          => 'network.read',
			'library.content.write' => 'network.write',
			'library.import'        => 'network.write',
		),
	);
	$reference                       = oauth_source_reference();
	$shared                          = oauth_source_context( 41, $network_resource->uri, array( 'network.read', 'network.write' ), $reference );
	$fixture_plugin->sharedContext   = $shared;
	$registry->verification_handler  = static fn( string $source_id, DelegationReferenceV1 $candidate ): ?VerifiedRequestContextV1 =>
		'network' === $source_id && $reference === $candidate ? $shared : null;
	oauth_source_assert( $shared === Free_Library_OAuth_Context::current(), 'verified shared context is visible' );
	oauth_source_assert(
		array( 'library.read', 'library.content.write', 'library.import' ) === array_keys(
			$GLOBALS['oauth_source_aliases']['network']
		),
		'fixture config covers the declared Network logical scopes'
	);
	oauth_source_assert(
		array( 'id', 'exp', 'binding' ) === array_keys( Free_Library_OAuth_Context::capture( array( 'library.read', 'library.content.write', 'library.import' ) ) ?? array() ),
		'shared source capture preserves the three-field payload'
	);
	oauth_source_assert( array( 'network:reference' ) === $registry->verification_calls, 'shared source capture verifies by its registered source ID' );

	// Simultaneous independent wrapper and bridge contexts fail closed safely.
	[ $fixture_plugin, $registry ] = oauth_source_reset();
	$shared                        = oauth_source_context( 41, 'https://library.example.test/wp-json/free-library/v1/mcp', oauth_source_library_scopes() );
	$local                         = oauth_source_context( 42, 'https://library.example.test/wp-json/free-library/v1/mcp', oauth_source_library_scopes() );
	$fixture_plugin->sharedContext = $shared;
	$conflict                      = oauth_source_throws(
		static fn() => Free_Library_OAuth_Context::run( $local, static fn() => Free_Library_OAuth_Context::current() ),
		RuntimeException::class,
		'different local and shared contexts are rejected'
	);
	oauth_source_assert( null !== $conflict && ! str_contains( $conflict->getMessage(), '42' ), 'conflict error excludes actor details' );

	// Nested callbacks restore the prior local context even after a conflict.
	[ $fixture_plugin, $registry ] = oauth_source_reset();
	$outer                         = oauth_source_context( 41, 'https://library.example.test/wp-json/free-library/v1/mcp', oauth_source_library_scopes() );
	$inner                         = oauth_source_context( 42, 'https://library.example.test/wp-json/free-library/v1/mcp', oauth_source_library_scopes() );
	$fixture_plugin->sharedContext = $outer;
	Free_Library_OAuth_Context::run(
		$outer,
		static function () use ( $outer, $inner ): void {
			oauth_source_assert( $outer === Free_Library_OAuth_Context::current(), 'matching shared/local context enters outer callback' );
			oauth_source_throws(
				static fn() => Free_Library_OAuth_Context::run( $inner, static fn() => Free_Library_OAuth_Context::current() ),
				RuntimeException::class,
				'nested independent context is rejected'
			);
			oauth_source_assert( $outer === Free_Library_OAuth_Context::current(), 'outer context is restored after nested refusal' );
		}
	);
	$fixture_plugin->sharedContext = null;
	oauth_source_assert( null === Free_Library_OAuth_Context::current(), 'shared/local state is empty after outer callback exit' );

	// Capture refuses unknown URIs and missing logical mappings rather than native fallback.
	[ $fixture_plugin, $registry ]   = oauth_source_reset( array( $network_resource ) );
	$GLOBALS['oauth_source_aliases'] = array( 'network' => array( 'library.read' => 'network.read' ) );
	$unknown_uri                     = oauth_source_context( 41, 'https://unknown.example.test/wp-json/mcp', array( 'network.read' ) );
	$fixture_plugin->sharedContext   = $unknown_uri;
	oauth_source_throws( static fn() => Free_Library_OAuth_Context::capture(), RuntimeException::class, 'unknown source URI capture is rejected' );
	$known_but_unmapped            = oauth_source_context( 41, $network_resource->uri, array( 'network.read' ) );
	$fixture_plugin->sharedContext = $known_but_unmapped;
	oauth_source_throws(
		static fn() => Free_Library_OAuth_Context::capture( array( 'library.personal.write' ) ),
		RuntimeException::class,
		'missing registered scope mapping is rejected'
	);

	// Capture checks that the same context and compact reference survive reproof.
	[ $fixture_plugin, $registry ]   = oauth_source_reset( array( $network_resource ) );
	$GLOBALS['oauth_source_aliases'] = array( 'network' => array( 'library.read' => 'network.read' ) );
	$reference                       = oauth_source_reference();
	$shared                          = oauth_source_context( 41, $network_resource->uri, array( 'network.read' ), $reference );
	$fixture_plugin->sharedContext   = $shared;
	$registry->verification_handler  = static function () use ( $fixture_plugin, $shared ): VerifiedRequestContextV1 {
		$fixture_plugin->sharedContext = oauth_source_context( 41, $shared->resourceUri, $shared->scopes, $shared->delegationReference() );
		return $shared;
	};
	oauth_source_throws( static fn() => Free_Library_OAuth_Context::capture(), RuntimeException::class, 'capture rejects context identity drift during reproof' );

	// Filter aliases are installation configuration and malformed values fail closed.
	$malformed_aliases = array(
		'non-array'             => 'network',
		'builtin-override'      => array( 'free-library' => array( 'library.read' => 'network.read' ) ),
		'invalid-id'            => array( 'Network' => array( 'library.read' => 'network.read' ) ),
		'empty-map'             => array( 'network' => array() ),
		'unknown-logical-scope' => array( 'network' => array( 'library.unknown' => 'network.read' ) ),
		'empty-source-scope'    => array( 'network' => array( 'library.read' => '' ) ),
		'undeclared-scope'      => array( 'network' => array( 'library.read' => 'network.admin' ) ),
		'unregistered-source'   => array( 'missing' => array( 'library.read' => 'missing.read' ) ),
	);
	foreach ( $malformed_aliases as $case => $aliases ) {
		[ $fixture_plugin, $registry ]   = oauth_source_reset( array( $network_resource ) );
		$local                           = oauth_source_context(
			41,
			'https://library.example.test/wp-json/free-library/v1/mcp',
			oauth_source_library_scopes()
		);
		$GLOBALS['oauth_source_aliases'] = $aliases;
		Free_Library_OAuth_Context::run(
			$local,
			static function () use ( $case ): void {
				oauth_source_throws(
					static fn() => Free_Library_OAuth_Context::capture(),
					RuntimeException::class,
					'malformed alias ' . $case . ' rejects capture'
				);
			}
		);
		oauth_source_assert(
			! Free_Library_OAuth_Context::verify(
				array(
					'id'      => 'synthetic-reference',
					'exp'     => time() + 300,
					'binding' => str_repeat( 'a', 64 ),
				),
				41
			),
			'malformed alias ' . $case . ' rejects delivery verification'
		);
	}

	// Seven optional mappings plus Library are accepted; an eighth is rejected.
	$seven_resources = array();
	$seven_aliases   = array();
	for ( $index = 1; $index <= 7; ++$index ) {
		$source_id                   = 'source-' . $index;
		$uri                         = 'https://' . $source_id . '.example.test/wp-json/mcp';
		$seven_resources[]           = oauth_source_resource( $source_id, $uri, array( $source_id . '.read' ) );
		$seven_aliases[ $source_id ] = array( 'library.read' => $source_id . '.read' );
	}
	[ $fixture_plugin, $registry ]   = oauth_source_reset( $seven_resources );
	$GLOBALS['oauth_source_aliases'] = $seven_aliases;
	$local                           = oauth_source_context(
		41,
		'https://library.example.test/wp-json/free-library/v1/mcp',
		oauth_source_library_scopes()
	);
	$registry->verification_handler  = static fn( string $source_id, DelegationReferenceV1 $candidate ): ?VerifiedRequestContextV1 =>
		'free-library' === $source_id ? $local : null;
	Free_Library_OAuth_Context::run(
		$local,
		static function (): void {
			oauth_source_assert( is_array( Free_Library_OAuth_Context::capture() ), 'seven optional sources plus Library remain within the bound' );
		}
	);
	$eight_id                        = 'source-8';
	$eight_aliases                   = $seven_aliases;
	$eight_aliases[ $eight_id ]      = array( 'library.read' => $eight_id . '.read' );
	$eight_resources                 = array_merge( $seven_resources, array( oauth_source_resource( $eight_id, 'https://source-8.example.test/wp-json/mcp', array( 'source-8.read' ) ) ) );
	[ $fixture_plugin, $registry ]   = oauth_source_reset( $eight_resources );
	$GLOBALS['oauth_source_aliases'] = $eight_aliases;
	$fixture_plugin->sharedContext   = $local;
	oauth_source_throws( static fn() => Free_Library_OAuth_Context::capture(), RuntimeException::class, 'eighth optional source exceeds candidate bound' );

	// Verification maps required scopes and rejects actor, URI, scope and reference drift.
	[ $fixture_plugin, $registry ]   = oauth_source_reset( array( $network_resource ) );
	$GLOBALS['oauth_source_aliases'] = array( 'network' => array( 'library.read' => 'network.read' ) );
	$reference                       = oauth_source_reference();
	$proof                           = oauth_source_context( 41, $network_resource->uri, array( 'network.read' ), $reference );
	$registry->verification_handler  = static function ( string $source_id, DelegationReferenceV1 $candidate ) use ( $proof, $reference ): ?VerifiedRequestContextV1 {
		return 'network' === $source_id && oauth_source_same_reference( $reference, $candidate ) ? $proof : null;
	};
	$payload                         = array(
		'id'      => $reference->credentialId,
		'exp'     => $reference->expiresAt,
		'binding' => $reference->binding,
	);
	oauth_source_assert( Free_Library_OAuth_Context::verify( $payload, 41 ), 'registered foreign source accepts matching proof' );

	$drift_cases = array(
		'actor'     => oauth_source_context( 42, $network_resource->uri, array( 'network.read' ), $reference ),
		'resource'  => oauth_source_context( 41, 'https://other.example.test/wp-json/mcp', array( 'network.read' ), $reference ),
		'scope'     => oauth_source_context( 41, $network_resource->uri, array(), $reference ),
		'reference' => oauth_source_context( 41, $network_resource->uri, array( 'network.read' ), oauth_source_reference( 'synthetic-reference', $reference->expiresAt, str_repeat( 'b', 64 ) ) ),
	);
	foreach ( $drift_cases as $case => $drifted ) {
		$registry->verification_handler = static fn( string $source_id ): ?VerifiedRequestContextV1 => 'network' === $source_id ? $drifted : null;
		oauth_source_assert( ! Free_Library_OAuth_Context::verify( $payload, 41 ), 'verification rejects ' . $case . ' drift' );
	}
	$registry->verification_calls   = array();
	$registry->verification_handler = static fn(): ?VerifiedRequestContextV1 => null;
	oauth_source_assert( ! Free_Library_OAuth_Context::verify( $payload, 41 ), 'revoked or absent credential proof denies without native fallback' );

	$registry->verification_calls   = array();
	$registry->verification_handler = static function ( string $source_id ): never {
		throw new RuntimeException( 'Synthetic provider unavailable.' );
	};
	oauth_source_assert( ! Free_Library_OAuth_Context::verify( $payload, 41 ), 'provider failure denies without native fallback' );
	oauth_source_assert( count( $registry->verification_calls ) <= 8, 'verification candidate calls remain bounded' );

	// Expiry and every malformed three-field payload shape deny before provider calls.
	$registry->verification_calls = array();
	$invalid_payloads             = array(
		'expired'           => array(
			'id'      => 'synthetic-reference',
			'exp'     => time(),
			'binding' => str_repeat( 'a', 64 ),
		),
		'extra-field'       => array(
			'id'      => 'synthetic-reference',
			'exp'     => time() + 300,
			'binding' => str_repeat( 'a', 64 ),
			'extra'   => true,
		),
		'missing-field'     => array(
			'id'  => 'synthetic-reference',
			'exp' => time() + 300,
		),
		'wrong-id-type'     => array(
			'id'      => 1,
			'exp'     => time() + 300,
			'binding' => str_repeat( 'a', 64 ),
		),
		'wrong-expiry-type' => array(
			'id'      => 'synthetic-reference',
			'exp'     => (string) ( time() + 300 ),
			'binding' => str_repeat( 'a', 64 ),
		),
		'wrong-bind-type'   => array(
			'id'      => 'synthetic-reference',
			'exp'     => time() + 300,
			'binding' => 1,
		),
	);
	foreach ( $invalid_payloads as $case => $invalid_payload ) {
		oauth_source_assert( ! Free_Library_OAuth_Context::verify( $invalid_payload, 41 ), 'invalid reference ' . $case . ' is rejected' );
	}
	oauth_source_assert( ! Free_Library_OAuth_Context::verify( $payload, 0 ), 'invalid signed actor is rejected' );
	oauth_source_assert( array() === $registry->verification_calls, 'invalid and expired payloads do not reach the registry' );

	// One unavailable candidate may be followed by another bounded valid source.
	$second_resource                 = oauth_source_resource(
		'partner',
		'https://partner.example.test/wp-json/mcp',
		array( 'partner.read' )
	);
	[ $fixture_plugin, $registry ]   = oauth_source_reset( array( $network_resource, $second_resource ) );
	$GLOBALS['oauth_source_aliases'] = array(
		'network' => array( 'library.read' => 'network.read' ),
		'partner' => array( 'library.read' => 'partner.read' ),
	);
	$partner_proof                   = oauth_source_context( 41, $second_resource->uri, array( 'partner.read' ), $reference );
	$registry->verification_handler  = static function ( string $source_id ) use ( $partner_proof ): ?VerifiedRequestContextV1 {
		if ( 'partner' === $source_id ) {
			return $partner_proof;
		}
		throw new RuntimeException( 'Synthetic first source unavailable.' );
	};
	oauth_source_assert( Free_Library_OAuth_Context::verify( $payload, 41 ), 'valid later candidate survives earlier provider failure' );
	oauth_source_assert( 3 === count( $registry->verification_calls ), 'source failures continue across the bounded registered candidates' );

	// Exactly eight total registered sources fit the fixed verifier candidate bound.
	[ $fixture_plugin, $registry ]   = oauth_source_reset( $seven_resources );
	$GLOBALS['oauth_source_aliases'] = $seven_aliases;
	$registry->verification_handler  = static function (): never {
		throw new RuntimeException( 'Synthetic provider unavailable.' );
	};
	$bounded_payload                 = array(
		'id'      => 'synthetic-reference',
		'exp'     => time() + 300,
		'binding' => str_repeat( 'a', 64 ),
	);
	oauth_source_assert( ! Free_Library_OAuth_Context::verify( $bounded_payload, 41 ), 'eight candidates with no proof deny' );
	oauth_source_assert( 8 === count( $registry->verification_calls ), 'default plus seven optional candidates is the exact upper bound' );

	// An absent optional resource cannot authorize an old reference.
	[ $fixture_plugin, $registry ]   = oauth_source_reset();
	$GLOBALS['oauth_source_aliases'] = array( 'network' => array( 'library.read' => 'network.read' ) );
	oauth_source_assert( ! Free_Library_OAuth_Context::verify( $payload, 41 ), 'missing original source resource denies old reference' );

	oauth_source_finish( 'OAuth delegation source context' );
}
