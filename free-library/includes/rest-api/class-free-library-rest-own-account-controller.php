<?php
/**
 * REST routes for the account of the person who asks.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Own_Account', false ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-own-account.php';
}

/** Thin transport over one's own account, for a browser in which that person is logged in (ADR-0225). */
class Free_Library_REST_Own_Account_Controller extends WP_REST_Controller {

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
	protected $rest_base = 'account';

	/** Initialize the configured namespace. */
	public function __construct() {
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();
	}

	/**
	 * Register the routes, where the Library may look after accounts at all.
	 *
	 * @return void
	 */
	public function register_routes() {
		if ( ! Free_Library_Invitations::available() ) {
			return;
		}
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'read_account' ),
					'permission_callback' => array( $this, 'own_account_permissions_check' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'change_account' ),
					'permission_callback' => array( $this, 'own_account_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/photo',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'set_photo' ),
					'permission_callback' => array( $this, 'own_account_permissions_check' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'remove_photo' ),
					'permission_callback' => array( $this, 'own_account_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/logins',
			array(
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'log_out_elsewhere' ),
					'permission_callback' => array( $this, 'own_account_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/connections/(?P<kind>app|password)/(?P<id>[a-f0-9-]{1,36})',
			array(
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'disconnect' ),
					'permission_callback' => array( $this, 'own_account_permissions_check' ),
				),
			)
		);
		add_filter( 'rest_post_dispatch', array( $this, 'keep_private' ), 10, 3 );
	}

	/**
	 * Somebody who is logged in, in a library that looks after accounts.
	 *
	 * @return true|WP_Error
	 */
	public function own_account_permissions_check() {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'rest_not_logged_in', __( 'Authentication is required.', 'free-library' ), array( 'status' => 401 ) );
		}
		if ( ! Free_Library_Accounts::are_looked_after() ) {
			return Free_Library_Accounts::error( 'off' );
		}
		return Free_Library_Accounts::is_login_session() ? true : Free_Library_Accounts::error( 'session' );
	}

	/**
	 * Keep every answer of these routes out of caches and referrers.
	 *
	 * @param mixed           $response REST response.
	 * @param WP_REST_Server  $server   Native server.
	 * @param WP_REST_Request $request  Current request.
	 * @return mixed
	 */
	public function keep_private( $response, $server, $request ) {
		unset( $server );
		if ( $response instanceof WP_REST_Response && 1 === preg_match( '~^/' . preg_quote( $this->namespace, '~' ) . '/account(/|$)~', (string) $request->get_route() ) ) {
			$response->header( 'Cache-Control', 'private, no-store' );
			$response->header( 'Referrer-Policy', 'no-referrer' );
		}
		return $response;
	}

	/**
	 * The account as it is now, or why something could not be done.
	 *
	 * @param true|WP_Error $done    What came of the change.
	 * @param bool          $written Whether there was one.
	 * @return WP_REST_Response|WP_Error
	 */
	private static function answer( $done, bool $written = true ) {
		$account = true === $done ? Free_Library_Own_Account::read( get_current_user_id(), $written ) : $done;
		return is_wp_error( $account ) ? $account : new WP_REST_Response( $account, 200 );
	}

	/**
	 * The account of the person who asks.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function read_account() {
		return self::answer( true, false );
	}

	/**
	 * Change the name, the address or the password.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function change_account( $request ) {
		/** @var mixed $json WordPress hands over whatever the JSON says, a single word too. */
		$json = $request->get_json_params();
		if ( ! is_array( $json ) || array() === $json || array_diff( array_map( 'strval', array_keys( $json ) ), array( 'display_name', 'email', 'new_password', 'password' ) ) || array_filter( $json, static fn( $value ): bool => ! is_string( $value ) ) ) {
			return Free_Library_Accounts::error( 'invalid' );
		}
		return self::answer( Free_Library_Own_Account::change( get_current_user_id(), $json ) );
	}

	/**
	 * Take a photograph, sent as the file `photo`.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function set_photo( $request ) {
		$file = $request->get_file_params()['photo'] ?? null;
		if ( null === $file || UPLOAD_ERR_OK !== $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
			return Free_Library_Account_Photo::error( 'picture' );
		}
		return self::answer( Free_Library_Account_Photo::set( get_current_user_id(), $file['tmp_name'] ) );
	}

	/**
	 * Take the photograph away.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function remove_photo() {
		return self::answer( Free_Library_Account_Photo::remove( get_current_user_id() ) ? true : Free_Library_Accounts::error( 'unavailable' ) );
	}

	/**
	 * End every other login.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function log_out_elsewhere() {
		return self::answer( Free_Library_Own_Account::log_out_elsewhere( get_current_user_id() ) );
	}

	/**
	 * Withdraw the password of a reading app or an assistant.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function disconnect( $request ) {
		$path = $request->get_url_params();
		return self::answer( Free_Library_Own_Account::disconnect( get_current_user_id(), (string) $path['kind'], (string) $path['id'] ) );
	}
}
