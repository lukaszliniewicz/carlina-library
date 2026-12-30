<?php
/**
 * REST routes of the service that writes down what somebody says (ADR-0235).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/services/class-free-library-speech-service.php';
require_once dirname( __DIR__ ) . '/services/class-free-library-accounts.php';

/** Owns the routes for a recording and for the settings of the service. */
class Free_Library_REST_Speech_Service_Controller {
	/**
	 * REST namespace supplied by the REST API component.
	 *
	 * @var mixed
	 */
	protected $namespace;

	/** Initialize the controller's namespace. */
	public function __construct() {
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();
	}

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/speech',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'write_down' ),
					'permission_callback' => array( $this, 'check_login_session' ),
					'args'                => array(
						'service' => array(
							'type'     => 'string',
							'required' => true,
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/speech-service',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'show' ),
					'permission_callback' => array( $this, 'check_admin_caps' ),
				),
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'configure' ),
					'permission_callback' => array( $this, 'check_admin_caps' ),
					'args'                => array(
						'address' => array(
							'type'     => 'string',
							'required' => true,
						),
						'model'   => array(
							'type'     => 'string',
							'required' => true,
						),
						'key'     => array(
							'type' => array( 'string', 'null' ),
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'forget' ),
					'permission_callback' => array( $this, 'check_admin_caps' ),
				),
			)
		);
	}

	/**
	 * Whether somebody who logged in in a browser asks. Programs with a password of their own have nothing to say.
	 *
	 * @return bool
	 */
	public function check_login_session(): bool {
		return Free_Library_Accounts::is_login_session();
	}

	/**
	 * Whether the current user is an administrator who logged in in a browser, since a key may be given here.
	 *
	 * @return bool
	 */
	public function check_admin_caps(): bool {
		return function_exists( 'current_user_can' ) && current_user_can( 'manage_options' ) && Free_Library_Accounts::is_login_session();
	}

	/**
	 * Have a recording written down.
	 *
	 * @param WP_REST_Request $request Request whose body is the recording, with the service that this person agreed to.
	 * @return WP_REST_Response|WP_Error
	 */
	public function write_down( $request ) {
		$text = ( new Free_Library_Speech_Service() )->write_down( (string) $request->get_body(), get_current_user_id(), (string) $request->get_param( 'service' ) );
		return is_wp_error( $text ) ? $text : new WP_REST_Response( array( 'text' => $text ), 200 );
	}

	/**
	 * The settings, without the key.
	 *
	 * @return WP_REST_Response
	 */
	public function show(): WP_REST_Response {
		return new WP_REST_Response( array( 'service' => ( new Free_Library_Speech_Service() )->view() ), 200 );
	}

	/**
	 * Try a service and keep it.
	 *
	 * @param WP_REST_Request $request Request with the settings.
	 * @return WP_REST_Response|WP_Error
	 */
	public function configure( #[\SensitiveParameter] $request ) {
		$key  = $request->get_param( 'key' );
		$done = ( new Free_Library_Speech_Service() )->configure( (string) $request->get_param( 'address' ), (string) $request->get_param( 'model' ), null === $key ? null : (string) $key );
		return is_wp_error( $done ) ? $done : $this->show();
	}

	/**
	 * Forget the service and its key.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function forget() {
		$done = ( new Free_Library_Speech_Service() )->forget();
		return is_wp_error( $done ) ? $done : $this->show();
	}
}
