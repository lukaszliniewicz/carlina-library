<?php
/**
 * REST routes for invitations: making and ending them, and accepting one.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/services/class-free-library-invitation-acceptance.php';

/** Thin transport over the invitations, which decide. */
class Free_Library_REST_Invitations_Controller extends WP_REST_Controller {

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
	protected $rest_base = 'invitations';

	/** Initialize the configured namespace. */
	public function __construct() {
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();
	}

	/**
	 * Register the routes, where this kind of site can have invitations.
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
					'callback'            => array( $this, 'list_invitations' ),
					'permission_callback' => array( $this, 'administrator_permissions_check' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_invitation' ),
					'permission_callback' => array( $this, 'administrator_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[1-9][0-9]*)',
			array(
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'end_invitation' ),
					'permission_callback' => array( $this, 'administrator_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/invitation',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'read_invitation' ),
					// The token in the header is the only authority, checked in the callback.
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'accept_invitation' ),
					'permission_callback' => '__return_true',
				),
			)
		);
		add_filter( 'rest_post_dispatch', array( $this, 'keep_private' ), 10, 3 );
	}

	/**
	 * An administrator who may make accounts, while invitations are on.
	 *
	 * @return true|WP_Error
	 */
	public function administrator_permissions_check() {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'rest_not_logged_in', __( 'Authentication is required.', 'free-library' ), array( 'status' => 401 ) );
		}
		if ( ! Free_Library_Invitations::may_invite( get_current_user_id() ) ) {
			return Free_Library_Invitations::error( 'forbidden' );
		}
		return Free_Library_Invitations::on() ? true : Free_Library_Invitations::error( 'off' );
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
		if ( $response instanceof WP_REST_Response && 1 === preg_match( '~^/' . preg_quote( $this->namespace, '~' ) . '/invitations?(/|$)~', $route ) ) {
			$response->header( 'Cache-Control', 'private, no-store' );
			$response->header( 'Referrer-Policy', 'no-referrer' );
		}
		return $response;
	}

	/**
	 * All invitations.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function list_invitations( $request ) {
		$found = Free_Library_Invitations::all( (int) ( $request->get_param( 'page' ) ?? 1 ), (int) ( $request->get_param( 'per_page' ) ?? Free_Library_Invitations::PER_PAGE ) );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$presented = array();
		foreach ( $found['rows'] as $row ) {
			$shown = self::present( $row );
			if ( is_wp_error( $shown ) ) {
				return $shown;
			}
			$presented[] = $shown;
		}
		return new WP_REST_Response(
			array(
				'invitations' => $presented,
				'total'       => $found['total'],
				'page'        => $found['page'],
				'per_page'    => $found['per_page'],
				'mail_works'  => $found['mail_works'],
			),
			200
		);
	}

	/**
	 * Make an invitation.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_invitation( $request ) {
		/** @var mixed $json WordPress hands over whatever the JSON says, a single word too. */
		$json  = $request->get_json_params();
		$reach = null;
		if ( is_array( $json ) ) {
			// The one field that is no text.
			$reach = $json['reach'] ?? null;
			unset( $json['reach'] );
		}
		$body = self::body( $request, array( 'name', 'role', 'email' ), $json );
		if ( null === $body ) {
			return Free_Library_Invitations::error( 'invalid' );
		}
		$made = Free_Library_Invitations::create( get_current_user_id(), $body['name'], $body['role'], $body['email'], $reach );
		if ( is_wp_error( $made ) ) {
			return $made;
		}
		$shown = self::present( $made['row'], true );
		if ( is_wp_error( $shown ) ) {
			return $shown;
		}
		return new WP_REST_Response(
			$shown + array(
				'token' => $made['token'],
				'url'   => $made['url'],
			),
			201
		);
	}

	/**
	 * End one invitation.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function end_invitation( $request ) {
		$row = Free_Library_Invitations::end( get_current_user_id(), (int) $request['id'] );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		$shown = self::present( $row, true );
		return is_wp_error( $shown ) ? $shown : new WP_REST_Response( $shown, 200 );
	}

	/**
	 * What the invitation in the header is for. Reading uses nothing up.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function read_invitation( $request ) {
		if ( self::is_somebody() ) {
			return Free_Library_Invitations::error( 'logged_in' );
		}
		$row = Free_Library_Invitations::open_by_token( $request->get_header( Free_Library_Invitations::HEADER ) );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		return new WP_REST_Response(
			array(
				'library' => Free_Library_Invitations::library_name(),
				'name'    => (string) $row->name,
				'email'   => (string) $row->email,
				'ends_at' => self::time( $row->expires_at ),
			),
			200
		);
	}

	/**
	 * Make the account and log its owner in.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function accept_invitation( $request ) {
		if ( self::is_somebody() ) {
			return Free_Library_Invitations::error( 'logged_in' );
		}
		// A field that is missing breaks its own rule, so that every failed one is named at once.
		$body = self::body( $request, array( 'login', 'email', 'password', 'display_name' ) );
		if ( null === $body ) {
			return Free_Library_Invitations::error( 'invalid' );
		}
		$user = Free_Library_Invitation_Acceptance::accept(
			$request->get_header( Free_Library_Invitations::HEADER ),
			$body['login'],
			trim( $body['email'] ),
			$body['password'],
			trim( sanitize_text_field( $body['display_name'] ) )
		);
		if ( is_wp_error( $user ) ) {
			return $user;
		}
		wp_set_auth_cookie( $user );
		$page = (int) get_option( 'free_library_page_id', 0 );
		$url  = $page > 0 ? get_permalink( $page ) : false;
		return new WP_REST_Response( array( 'url' => is_string( $url ) && '' !== $url ? $url : home_url( '/' ) ), 200 );
	}

	/**
	 * Whether the caller is logged in. These requests carry no nonce, so
	 * WordPress takes a login cookie for nobody; it is looked at here.
	 */
	private static function is_somebody(): bool {
		return is_user_logged_in() || false !== wp_validate_auth_cookie( '', 'logged_in' );
	}

	/**
	 * The named text fields of a request body, never of its address; null when
	 * there is another field or one is not text.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @param list<string>    $names   Accepted fields.
	 * @param mixed           $json    Its JSON body, or null for the one that was sent.
	 * @return array<string,string>|null
	 */
	private static function body( $request, array $names, $json = null ): ?array {
		/** @var mixed $json WordPress hands over whatever the JSON says, a single word too. */
		$json = $json ?? $request->get_json_params();
		if ( null !== $json && ! is_array( $json ) ) {
			return null;
		}
		$body = $json ? $json : $request->get_body_params();
		if ( array_diff( array_map( 'strval', array_keys( $body ) ), $names ) ) {
			return null;
		}
		$found = array();
		foreach ( $names as $name ) {
			$value = $body[ $name ] ?? '';
			if ( ! is_string( $value ) ) {
				return null;
			}
			$found[ $name ] = $value;
		}
		return $found;
	}

	/**
	 * One invitation as the routes answer it. The token is never part of it.
	 *
	 * @param object $row     Row.
	 * @param bool   $written Whether it was just written, so that it is answered whatever happens to the names.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function present( object $row, bool $written = false ) {
		$maker = get_userdata( (int) $row->created_by );
		$used  = null === $row->used_by ? false : get_userdata( (int) $row->used_by );
		$reach = Free_Library_Invitations::present_reach( Free_Library_Invitations::stored_reach( $row->reach ?? null ), $written );
		if ( is_wp_error( $reach ) ) {
			return $reach;
		}
		return array(
			'id'         => (int) $row->id,
			'name'       => (string) $row->name,
			'email'      => (string) $row->email,
			'role'       => (string) $row->role,
			'created_at' => self::time( $row->created_at ),
			'by_name'    => is_object( $maker ) ? (string) $maker->display_name : '',
			'ends_at'    => self::time( $row->expires_at ),
			'state'      => Free_Library_Invitations::state( $row ),
			'used_at'    => self::time( $row->used_at ),
			'user_name'  => is_object( $used ) ? (string) $used->display_name : '',
			'mail'       => (string) $row->mail,
			'reach'      => $reach,
		);
	}

	/**
	 * A stored UTC time in ISO 8601, or null.
	 *
	 * @param mixed $stored `Y-m-d H:i:s` or null.
	 */
	private static function time( $stored ): ?string {
		return is_string( $stored ) && '' !== $stored ? str_replace( ' ', 'T', $stored ) . 'Z' : null;
	}
}
