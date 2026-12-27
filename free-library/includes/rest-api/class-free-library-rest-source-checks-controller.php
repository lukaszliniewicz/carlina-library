<?php
/**
 * REST routes for check runs over what source folders hold.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Service' ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-source-service.php';
}
if ( ! trait_exists( 'Free_Library_REST_Source_Items', false ) ) {
	require_once __DIR__ . '/trait-free-library-rest-source-items.php';
}

/** Thin transport over Free_Library_Source_Checks, which decides. */
class Free_Library_REST_Source_Checks_Controller extends WP_REST_Controller {
	use Free_Library_REST_Source_Items;

	/**
	 * REST API namespace.
	 *
	 * @var string
	 */
	protected $namespace;
	/**
	 * Route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'source-checks';

	/**
	 * Precomposed ports by name. A missing one is composed on first use.
	 *
	 * @var array<string,object>
	 */
	private $ports;

	/**
	 * Initialize the configured namespace.
	 *
	 * @param array<string,object> $ports Keys: service and checks.
	 */
	public function __construct( array $ports = array() ) {
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();
		$this->ports     = $ports;
	}

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_runs' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'start' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/preview',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'preview' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<run>[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'status' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<run>[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})/claim',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'claim' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<run>[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})/submit',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'submit' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<run>[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})/release',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'release' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<run>[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})/undo',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'undo' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
			)
		);
		add_filter( 'rest_post_dispatch', array( $this, 'keep_private' ), 10, 3 );
	}

	/**
	 * Mark every answer of these routes private.
	 *
	 * @param mixed           $response REST response.
	 * @param WP_REST_Server  $server   Native server.
	 * @param WP_REST_Request $request  Current request.
	 * @return mixed
	 */
	public function keep_private( $response, $server, $request ) {
		unset( $server );
		$base = '/' . $this->namespace . '/' . $this->rest_base;
		if ( $response instanceof WP_REST_Response && ( $request->get_route() === $base || 0 === strpos( $request->get_route(), $base . '/' ) ) ) {
			$response->header( 'Cache-Control', 'private, no-store' );
		}
		return $response;
	}

	/**
	 * Start a run, or go on with the open one.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function start( $request ) {
		$source = (string) $request->get_param( 'source' );
		return $this->answer(
			fn( object $checks, int $actor ): array => $checks->start(
				$actor,
				'' === $source ? null : $source,
				(string) ( $request->get_param( 'filter' ) ?? 'to_review' ),
				true === $request->get_param( 'again' ),
				self::size( $request )
			)
		);
	}

	/**
	 * How many works start() would hand out.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function preview( $request ) {
		$source = (string) $request->get_param( 'source' );
		return $this->answer(
			fn( object $checks, int $actor ): array => $checks->preview(
				$actor,
				'' === $source ? null : $source,
				(string) ( $request->get_param( 'filter' ) ?? 'to_review' ),
				in_array( $request->get_param( 'again' ), array( true, 'true', '1' ), true )
			)
		);
	}

	/**
	 * The latest runs.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function list_runs( $request ) {
		$source = (string) $request->get_param( 'source' );
		return $this->answer( fn( object $checks, int $actor ): array => $checks->runs( $actor, '' === $source ? null : $source ) );
	}

	/**
	 * One run.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function status( $request ) {
		return $this->answer( fn( object $checks, int $actor ): array => $checks->status( $actor, (string) $request['run'] ) );
	}

	/**
	 * Hand out works.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function claim( $request ) {
		return $this->answer( fn( object $checks, int $actor ): array => $checks->claim( $actor, (string) $request['run'], self::size( $request ), true === $request->get_param( 'instructions' ) ) );
	}

	/**
	 * Take the answers of a packet.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function submit( $request ) {
		return $this->answer(
			fn( object $checks, int $actor ): array => $checks->submit(
				$actor,
				(string) $request['run'],
				$request->get_param( 'token' ),
				$request->get_param( 'answers' ),
				false !== $request->get_param( 'next' ),
				self::size( $request )
			)
		);
	}

	/**
	 * Give a packet back.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function release( $request ) {
		return $this->answer( fn( object $checks, int $actor ): array => $checks->release( $actor, (string) $request['run'], $request->get_param( 'token' ) ) );
	}

	/**
	 * Take back what a run set.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function undo( $request ) {
		return $this->answer( fn( object $checks, int $actor ): array => $checks->undo( $actor, (string) $request['run'] ) );
	}

	/**
	 * The packet size asked for; anything that is no whole number is refused.
	 *
	 * @param WP_REST_Request $request Current request.
	 */
	private static function size( $request ): int {
		$size = $request->get_param( 'size' );
		return null === $size ? Free_Library_Source_Checks::PACKET : ( is_int( $size ) ? $size : 0 );
	}

	/**
	 * Run one operation and turn its envelope into an answer.
	 *
	 * @param callable $operation Takes the service and the actor.
	 * @return WP_REST_Response|WP_Error
	 */
	private function answer( callable $operation ) {
		$this->ports['service'] ??= new Free_Library_Source_Service();
		if ( 'ready' !== $this->ports['service']->setup()['setup'] ) {
			return self::refusal( array( 'reason_code' => 'not_ready' ) );
		}
		$this->ports['checks'] ??= Free_Library_Source_Composition::checks();
		if ( null === $this->ports['checks'] ) {
			return self::refusal( array( 'reason_code' => 'transient_failure' ) );
		}
		$result = $operation( $this->ports['checks'], (int) get_current_user_id() );
		return 'ok' === $result['state'] ? new WP_REST_Response( $result['result'], 200 ) : self::refusal( $result );
	}

	/**
	 * Turn a refusal into a sentence that says what to do.
	 *
	 * @param array<string,mixed> $result Service result.
	 */
	private static function refusal( array $result ): WP_Error {
		$code     = (string) $result['reason_code'];
		$known    = array(
			'invalid_request'  => array( 400, __( 'The request is incomplete or a value in it is not valid.', 'free-library' ) ),
			'forbidden'        => array( 403, __( 'You do not have permission to manage sources.', 'free-library' ) ),
			'not_owner'        => array( 403, __( 'This run belongs to somebody else. Start your own.', 'free-library' ) ),
			'not_found'        => array( 404, __( 'This run or source does not exist.', 'free-library' ) ),
			'nothing_to_check' => array( 404, __( 'There is nothing to check. Works that an earlier run answered are left out unless you ask for them again.', 'free-library' ) ),
			'stale_token'      => array( 409, __( 'These works were given back or handed out again. Claim works anew.', 'free-library' ) ),
			'run_undone'       => array( 409, __( 'This run was undone.', 'free-library' ) ),
			'busy'             => array( 503, __( 'Another check is being written. Try again in a moment.', 'free-library' ) ),
			'not_ready'        => array( 503, __( 'The source tables are not ready. Set up sources first.', 'free-library' ) ),
			'checks_not_ready' => array( 503, __( 'The tables for check runs are missing. Open the administration or run wp free-library upgrade.', 'free-library' ) ),
		);
		$fallback = array( 503, __( 'The sources could not be read or changed just now. Try again in a moment; if it goes on, check the server’s error log.', 'free-library' ) );
		if ( 'invalid_answers' === $code ) {
			/* translators: 1: identifier of a work, 2: what is wrong with its answer. */
			$message = sprintf( __( 'Nothing was written. The answer for %1$s %2$s.', 'free-library' ), '' === $result['detail']['id'] ? '?' : $result['detail']['id'], $result['detail']['problem'] );
			return new WP_Error( 'source_' . $code, $message, array( 'status' => 400 ) + $result['detail'] );
		}
		list( $status, $message ) = $known[ $code ] ?? $fallback;
		return new WP_Error( 'source_' . $code, $message, array( 'status' => $status ) );
	}
}
