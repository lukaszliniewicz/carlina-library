<?php
/**
 * Routes for where new uploads are stored (ADR-0200). For administrators only.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * GET and POST /storage, POST and DELETE /storage/bucket. Every answer that is
 * not a refusal is the whole picture after the change.
 */
final class Free_Library_REST_Storage_Controller extends WP_REST_Controller {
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
	protected $rest_base = 'storage';

	/**
	 * What the screen reads and asks.
	 *
	 * @var Free_Library_Upload_Storage|null
	 */
	private $storage;

	/**
	 * Select the namespace.
	 *
	 * @param Free_Library_Upload_Storage|null $storage Override.
	 */
	public function __construct( $storage = null ) {
		$this->namespace = class_exists( 'Free_Library_REST_API' ) ? Free_Library_REST_API::instance()->get_namespace() : 'free-library/v1';
		$this->storage   = $storage;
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
					'callback'            => array( $this, 'get_storage' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'choose' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/bucket',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'connect_bucket' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'disconnect_bucket' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/nextcloud',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'connect_nextcloud' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'disconnect_bucket' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
			)
		);

		// Refusals too must stay out of every cache, and they pass no callback.
		add_filter( 'rest_post_dispatch', array( $this, 'keep_private' ), 10, 3 );
	}

	/**
	 * Require an administrator.
	 *
	 * @return true|WP_Error
	 */
	public function manage_permissions_check() {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'rest_not_logged_in', __( 'Authentication is required.', 'free-library' ), array( 'status' => 401 ) );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'rest_forbidden', __( 'You are not allowed to manage Library settings.', 'free-library' ), array( 'status' => 403 ) );
		}
		return true;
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
	 * The places and the bucket.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_storage() {
		return $this->answer( true );
	}

	/**
	 * Choose where new uploads go.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function choose( $request ) {
		$destination = $request->get_param( 'destination' );
		return $this->answer( $this->storage()->choose( is_string( $destination ) ? $destination : '' ) );
	}

	/**
	 * Try a bucket and keep it.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function connect_bucket( $request ) {
		$given = array();
		foreach ( array( 'address', 'region', 'bucket', 'folder', 'access_key', 'secret' ) as $name ) {
			$value          = $request->get_param( $name ) ?? '';
			$given[ $name ] = is_string( $value ) && strlen( $value ) <= 2048 ? trim( $value ) : '';
		}
		$secret = $given['secret'];
		unset( $given['secret'] );
		return $this->answer( $this->storage()->connect( $given, $secret ) );
	}

	/**
	 * Try a folder in a Nextcloud and keep it.
	 *
	 * @param WP_REST_Request $request `connection`, as the routes of the sources make one, and `folder`; without a
	 *                                 folder the present one gets a new password.
	 * @return WP_REST_Response|WP_Error
	 */
	public function connect_nextcloud( $request ) {
		$connection = $request->get_param( 'connection' );
		$folder     = $request->get_param( 'folder' );
		return $this->answer( $this->storage()->connect_nextcloud( get_current_user_id(), is_string( $connection ) ? $connection : '', is_string( $folder ) ? $folder : null ) );
	}

	/**
	 * Take the bucket or the Nextcloud out of the settings.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function disconnect_bucket() {
		return $this->answer( $this->storage()->disconnect() );
	}

	/**
	 * The picture after what was done, or why it was not done.
	 *
	 * @param true|WP_Error $done Outcome.
	 * @return WP_REST_Response|WP_Error
	 */
	private function answer( $done ) {
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		try {
			return new WP_REST_Response( $this->storage()->view() + array( 'app_password' => $this->storage()->app_password() ), 200 );
		} catch ( RuntimeException $error ) {
			return new WP_Error( 'storage_unavailable', __( 'The storage settings could not be read just now. Try again in a moment.', 'free-library' ), array( 'status' => 503 ) );
		}
	}

	/** The service. */
	private function storage(): Free_Library_Upload_Storage {
		$this->storage ??= new Free_Library_Upload_Storage();
		return $this->storage;
	}
}
