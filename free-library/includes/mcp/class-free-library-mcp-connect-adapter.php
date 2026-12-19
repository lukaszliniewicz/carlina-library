<?php
/**
 * Optional companion authentication and app-owned invocation admission.
 *
 * @package FreeLibrary
 */

use WpMcpConnect\Contracts\AuthenticatedContextV1;
use WpMcpConnect\Contracts\AuthorizationFailure;
use WpMcpConnect\Contracts\OperationDefinitionV1;
use WpMcpConnect\Contracts\ResourceDefinitionV1;
use WpMcpConnect\Contracts\VerifiedRequestContextV1;
use WpMcpConnect\WordPress\Challenge;
use WpMcpConnect\WordPress\Plugin;
use WpMcpConnect\WordPress\ResourceCatalog;
use WpMcpConnect\WordPress\Runtime;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-free-library-mcp-connect-denial.php';
require_once __DIR__ . '/class-free-library-oauth-context.php';

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Versioned external companion API properties.

/** Keep OAuth identity separate from canonical Library authorization. */
final class Free_Library_MCP_Connect_Adapter {
	/**
	 * One passive adapter shared by endpoint instances.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Failure classification belongs only to its originating request.
	 *
	 * @var WeakMap<WP_REST_Request,Free_Library_MCP_Connect_Denial>
	 */
	private WeakMap $failures;

	/**
	 * Current callback's bridge, including native compatibility.
	 *
	 * @var Runtime|null
	 */
	private ?Runtime $runtime = null;

	/**
	 * Current callback's outer request.
	 *
	 * @var WP_REST_Request|null
	 */
	private ?WP_REST_Request $request = null;

	/**
	 * Whether the passive registration hook is already installed.
	 *
	 * @var bool
	 */
	private static bool $registered = false;

	/** Initialize request-local storage without requiring the companion. */
	private function __construct() {
		$this->failures = new WeakMap();
	}

	/**
	 * Return the passive adapter.
	 *
	 * @return self
	 */
	public static function instance(): self {
		return self::$instance ??= new self();
	}

	/** Register during plugin loading, before issuer and REST lifecycles. */
	public static function register(): void {
		if ( self::$registered ) {
			return;
		}
		self::$registered = true;
		add_action( 'wp_mcp_connect_resources', array( self::class, 'register_resource' ) );
	}

	/**
	 * Declare exact app routes and scopes against trusted configured identity.
	 *
	 * @param ResourceCatalog $catalog Companion registration phase.
	 * @return void
	 * @throws RuntimeException When configured registration is unavailable.
	 */
	public static function register_resource( ResourceCatalog $catalog ): void {
		$plugin = Plugin::instance();
		if ( null === $plugin ) {
			throw new RuntimeException( 'MCP resource registration unavailable.' );
		}
		$operations = array();
		foreach ( Free_Library_MCP_Operation_Manifest::definitions() as $name => $definition ) {
			$conditional  = $definition['conditional_scopes'];
			$private_pdf  = 'library_private_pdf_import' === $definition['tool'];
			$operations[] = new OperationDefinitionV1(
				$name,
				$definition['base_scopes'],
				$conditional,
				array( 'default' ),
				static fn( int $actor ): bool => self::account_eligible( $actor )
					&& ( ! $private_pdf || ( function_exists( 'free_library_is_editor_or_admin' ) && free_library_is_editor_or_admin( $actor ) ) ),
				array() === $conditional ? null : static fn( int $actor, array $input ): array => array_values(
					array_diff( Free_Library_MCP_Operation_Manifest::required_scopes( $name, $input ), $definition['base_scopes'] )
				)
			);
		}
		$catalog->register(
			new ResourceDefinitionV1(
				'free-library',
				rest_url( Free_Library_REST_API::instance()->get_namespace() . '/mcp' ),
				'/' . Free_Library_REST_API::instance()->get_namespace() . '/mcp',
				'local',
				Free_Library_MCP_Operation_Manifest::scopes(),
				Free_Library_MCP_Operation_Manifest::initial_scopes(),
				$operations,
				self::account_eligible( ... ),
				static function ( int $actor, string $scope ): bool {
					unset( $scope );
					return self::account_eligible( $actor );
				}
			)
		);
	}

	/**
	 * Enter after native WordPress authentication, separately for each callback.
	 *
	 * @template TResult
	 * @param WP_REST_Request     $request Outer MCP request.
	 * @param callable(): TResult $callback Canonical app callback.
	 * @return TResult
	 * @throws Free_Library_MCP_Connect_Denial On unavailable or refused delegation.
	 */
	public function run( WP_REST_Request $request, callable $callback ): mixed {
		unset( $this->failures[ $request ] );
		$runtime = null;
		try {
			$plugin  = class_exists( Plugin::class ) ? Plugin::instance() : null;
			$runtime = null === $plugin ? null : $plugin->runtime();
		} catch ( Throwable $error ) {
			$runtime = null;
		}
		if ( null === $runtime ) {
			$authorization = (string) $request->get_header( 'authorization' );
			$basic         = '' === $authorization || 1 === preg_match( '/^Basic [A-Za-z0-9+\/=]+$/iD', $authorization );
			if ( ! $basic ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Carries typed objects; the fixed exception message is serialized as JSON by the MCP boundary.
				throw $this->remember( $request, new Free_Library_MCP_Connect_Denial( class_exists( Plugin::class ) ? 503 : 401 ) );
			}
			// The canonical native callback retains its own established admission
			// and errors. A malformed/Bearer header can never acquire that path.
			return $callback();
		}
		try {
			return $runtime->bridge->run(
				$request,
				function ( AuthenticatedContextV1 $context ) use ( $runtime, $request, $callback ): mixed {
					$prior_runtime = $this->runtime;
					$prior_request = $this->request;
					try {
						$this->runtime = $runtime;
						$this->request = $request;
						return $context instanceof VerifiedRequestContextV1
							? Free_Library_OAuth_Context::run( $context, $callback ) : $callback();
					} finally {
						$this->runtime = $prior_runtime;
						$this->request = $prior_request;
					}
				}
			);
		} catch ( AuthorizationFailure $failure ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Carries typed objects; classify constructs a fixed public message and trusted challenge.
			throw $this->remember( $request, $this->classify( $runtime, $failure ) );
		}
	}

	/**
	 * Check the normalized invocation before reads, previews, replay or writes.
	 *
	 * @param string              $name Registered operation name.
	 * @param array<string,mixed> $arguments Normalized handler arguments.
	 * @return void
	 * @throws Free_Library_MCP_Connect_Denial When scope or resource checks fail.
	 */
	public function admit( string $name, array $arguments = array() ): void {
		$context = Free_Library_OAuth_Context::current();
		if ( null === $context ) {
			return;
		}
		if ( null === $this->runtime || null === $this->request ) {
			throw new Free_Library_MCP_Connect_Denial( 503 );
		}
		try {
			$this->runtime->registry->admitOperation( $context, $name, $arguments, 'default' );
		} catch ( AuthorizationFailure $failure ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Carries typed objects; classify constructs a fixed public message and trusted challenge.
			throw $this->remember( $this->request, $this->classify( $this->runtime, $failure ) );
		} catch ( Throwable $error ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The fixed denial message is serialized as JSON by the MCP boundary.
			throw $this->remember( $this->request, new Free_Library_MCP_Connect_Denial( 503 ) );
		}
	}

	/**
	 * Dispatch a fixed canonical child route without forwarding credentials.
	 *
	 * @param WP_REST_Request $request Canonical native request.
	 * @return WP_REST_Response|WP_Error
	 * @throws Free_Library_MCP_Connect_Denial When the bridge refuses current authority.
	 */
	public function dispatch_native( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		try {
			return null === $this->runtime ? rest_do_request( $request ) : $this->runtime->bridge->dispatchNative( $request );
		} catch ( AuthorizationFailure $failure ) {
			$denial = null === $this->runtime ? new Free_Library_MCP_Connect_Denial( 503 ) : $this->classify( $this->runtime, $failure );
			throw null === $this->request ? $denial : $this->remember( $this->request, $denial );
		}
	}

	/**
	 * Check a fixed native route's schema and permission callback without running
	 * its handler. The exact child object is the interception boundary.
	 *
	 * @param WP_REST_Request $request Canonical child request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function preview_native( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$intercepted = false;
		$intercept   = static function ( $result, $candidate ) use ( $request, &$intercepted ) {
			if ( $candidate === $request ) {
				$intercepted = true;
				return new WP_REST_Response( array(), 200 );
			}
			return $result;
		};
		add_filter( 'rest_dispatch_request', $intercept, 2147483647, 2 );
		try {
			$response = $this->dispatch_native( $request );
			if ( is_wp_error( $response ) || $response->get_status() >= 400 ) {
				return $response;
			}
			return $intercepted ? $response : new WP_Error( 'free_library_mcp_preview_unavailable', 'Native preview validation is unavailable.', array( 'status' => 503 ) );
		} finally {
			remove_filter( 'rest_dispatch_request', $intercept, 2147483647 );
		}
	}

	/**
	 * Preserve classified status and challenge after WordPress/handler wrapping.
	 *
	 * @param WP_REST_Request  $request Outer request.
	 * @param WP_REST_Response $response Response to decorate.
	 * @return WP_REST_Response
	 */
	public function response( WP_REST_Request $request, WP_REST_Response $response ): WP_REST_Response {
		$failure = $this->failures[ $request ] ?? null;
		if ( null !== $failure ) {
			$response->set_status( $failure->status );
			if ( null !== $failure->challenge ) {
				$response->header( 'WWW-Authenticate', $failure->challenge );
			}
		}
		return $response;
	}

	/**
	 * App account admission uses the supplied actor before any global mapping.
	 *
	 * @param int $actor Explicit WordPress account.
	 * @return bool
	 */
	public static function account_eligible( int $actor ): bool {
		try {
			return $actor > 0 && get_userdata( $actor ) instanceof WP_User
				&& class_exists( 'Free_Library_Membership_Adapter' )
				&& Free_Library_Membership_Adapter::is_approved_principal( $actor );
		} catch ( Throwable $error ) {
			return false;
		}
	}

	/**
	 * Convert only fixed companion classifications and trusted metadata URLs.
	 *
	 * @param Runtime              $runtime Current companion runtime.
	 * @param AuthorizationFailure $failure Typed failure.
	 * @return Free_Library_MCP_Connect_Denial
	 */
	private function classify( Runtime $runtime, AuthorizationFailure $failure ): Free_Library_MCP_Connect_Denial {
		try {
			$resource  = $runtime->registry->byId( 'free-library' );
			$challenge = null === $resource ? null : Challenge::forFailure( $runtime->settings->configuration, $resource, $failure );
			return new Free_Library_MCP_Connect_Denial( $failure->status, $challenge );
		} catch ( Throwable $error ) {
			return new Free_Library_MCP_Connect_Denial( 503 );
		}
	}

	/**
	 * Record a safe failure only on its originating outer request.
	 *
	 * @param WP_REST_Request                 $request Originating request.
	 * @param Free_Library_MCP_Connect_Denial $failure Safe failure.
	 * @return Free_Library_MCP_Connect_Denial
	 */
	private function remember( WP_REST_Request $request, Free_Library_MCP_Connect_Denial $failure ): Free_Library_MCP_Connect_Denial {
		$this->failures[ $request ] = $failure;
		return $failure;
	}
}
