<?php
/**
 * REST routes for accounts and what an account is limited to seeing.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Invitations', false ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-invitations.php';
}
if ( ! class_exists( 'Free_Library_Account_Reach', false ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-account-reach.php';
}

/** Thin transport over the accounts and their reach, which decide. */
class Free_Library_REST_Accounts_Controller extends WP_REST_Controller {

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
	protected $rest_base = 'accounts';

	/** Initialize the configured namespace. */
	public function __construct() {
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();
	}

	/**
	 * Register the routes, where this kind of site can have invitations and accounts.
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
					'callback'            => array( $this, 'list_accounts' ),
					'permission_callback' => array( $this, 'administrator_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[1-9][0-9]*)/reach',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'set_reach' ),
					'permission_callback' => array( $this, 'edit_reach_permissions_check' ),
				),
			)
		);
		add_filter( 'rest_post_dispatch', array( $this, 'keep_private' ), 10, 3 );
	}

	/**
	 * An administrator who may see accounts, whether or not invitations are switched on.
	 *
	 * @return true|WP_Error
	 */
	public function administrator_permissions_check() {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'rest_not_logged_in', __( 'Authentication is required.', 'free-library' ), array( 'status' => 401 ) );
		}
		if ( ! Free_Library_Invitations::may_invite( (int) get_current_user_id() ) || ! current_user_can( 'edit_users' ) ) {
			return Free_Library_Invitations::error( 'forbidden' );
		}
		return true;
	}

	/**
	 * The same permission, and the right to edit that account.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return true|WP_Error
	 */
	public function edit_reach_permissions_check( $request ) {
		$allowed = $this->administrator_permissions_check();
		if ( true !== $allowed ) {
			return $allowed;
		}
		if ( ! current_user_can( 'edit_user', (int) $request['id'] ) ) {
			return Free_Library_Invitations::error( 'forbidden' );
		}
		return true;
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
		$route = (string) $request->get_route();
		if ( $response instanceof WP_REST_Response && 1 === preg_match( '~^/' . preg_quote( $this->namespace, '~' ) . '/accounts(/|$)~', $route ) ) {
			$response->header( 'Cache-Control', 'private, no-store' );
			$response->header( 'Referrer-Policy', 'no-referrer' );
		}
		return $response;
	}

	/**
	 * The accounts, ordered by display name.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function list_accounts( $request ) {
		$page     = max( 1, (int) ( $request->get_param( 'page' ) ?? 1 ) );
		$per_page = max( 1, min( 100, (int) ( $request->get_param( 'per_page' ) ?? Free_Library_Invitations::PER_PAGE ) ) );
		$search   = $request->get_param( 'search' );
		$search   = is_scalar( $search ) ? trim( (string) $search ) : '';

		$args = array(
			'number'         => $per_page,
			'offset'         => ( $page - 1 ) * $per_page,
			'orderby'        => 'display_name',
			'order'          => 'ASC',
			'search_columns' => array( 'user_login', 'display_name', 'user_email' ),
		);
		if ( '' !== $search ) {
			$args['search'] = '*' . $search . '*';
		}

		$query = new WP_User_Query( $args );
		$users = $query->get_results();
		$total = (int) $query->get_total();

		$accounts = array();
		foreach ( $users as $user ) {
			$account = self::present( $user );
			if ( is_wp_error( $account ) ) {
				return $account;
			}
			$accounts[] = $account;
		}

		return new WP_REST_Response(
			array(
				'accounts' => $accounts,
				'total'    => $total,
				'page'     => $page,
				'per_page' => $per_page,
			),
			200
		);
	}

	/**
	 * Limit one account, or let it see everything again.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function set_reach( $request ) {
		/** @var mixed $json WordPress hands over whatever the JSON says, a single word too. */
		$json = $request->get_json_params();
		if ( ! is_array( $json ) || array( 'reach' ) !== array_keys( $json ) ) {
			return Free_Library_Invitations::error( 'invalid' );
		}
		$sent = $json['reach'];
		$id   = (int) $request['id'];
		$user = get_userdata( $id );
		if ( ! is_object( $user ) ) {
			return new WP_Error( 'free_library_account_not_found', __( 'This account is no longer there.', 'free-library' ), array( 'status' => 404 ) );
		}
		if ( ( user_can( $id, 'edit_others_posts' ) || user_can( $id, 'manage_options' ) ) && null !== $sent ) {
			return new WP_Error( 'free_library_reach_role', __( 'Librarians and administrators always see everything.', 'free-library' ), array( 'status' => 409 ) );
		}
		$checked = Free_Library_Account_Reach::checked( $sent );
		if ( is_wp_error( $checked ) ) {
			return $checked;
		}
		if ( ! Free_Library_Account_Reach::set( $id, $checked ) ) {
			return new WP_Error( 'free_library_reach_unavailable', __( 'The collections and categories could not be read. Try again.', 'free-library' ), array( 'status' => 503 ) );
		}
		$account = self::present( $user );
		return is_wp_error( $account ) ? $account : new WP_REST_Response( $account, 200 );
	}

	/**
	 * One account as the routes answer it.
	 *
	 * @param object $user Account.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function present( object $user ) {
		$id    = (int) $user->ID;
		$roles = isset( $user->roles ) ? array_values( (array) $user->roles ) : array();
		$role  = isset( $roles[0] ) ? (string) $roles[0] : '';
		$reach = Free_Library_Invitations::present_reach( Free_Library_Account_Reach::of( $id ) );
		if ( is_wp_error( $reach ) ) {
			return $reach;
		}
		return array(
			'id'               => $id,
			'name'             => (string) ( $user->display_name ?? '' ),
			'login'            => (string) ( $user->user_login ?? '' ),
			'role'             => $role,
			'role_label'       => self::role_label( $role ),
			'sees_all_by_role' => user_can( $id, 'edit_others_posts' ) || user_can( $id, 'manage_options' ),
			'reach'            => $reach,
		);
	}

	/**
	 * The name of a role, as the screens say it.
	 *
	 * @param string $role Role slug.
	 */
	private static function role_label( string $role ): string {
		if ( '' === $role ) {
			return '';
		}
		if ( in_array( $role, Free_Library_Invitations::ROLES, true ) ) {
			return Free_Library_Invitations::role_label( $role );
		}
		if ( 'administrator' === $role ) {
			return __( 'Administrator', 'free-library' );
		}
		$names = wp_roles()->role_names;
		return translate_user_role( (string) ( $names[ $role ] ?? $role ) );
	}
}
