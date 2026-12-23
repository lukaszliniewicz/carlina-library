<?php
/**
 * A member's connected reading apps (ADR-0192).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** List, add and remove a member's own reading app passwords. */
final class Free_Library_REST_Reading_Apps_Controller extends WP_REST_Controller {
	/**
	 * Existing Library REST namespace.
	 *
	 * @var string
	 */
	protected $namespace;

	/** Select the namespace. */
	public function __construct() {
		$this->namespace = class_exists( 'Free_Library_REST_API' ) ? Free_Library_REST_API::instance()->get_namespace() : 'free-library/v1';
	}

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/reading-apps',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_apps' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_app' ),
					'permission_callback' => array( $this, 'permissions_check' ),
					'args'                => array(
						'name' => array(
							'type'     => 'string',
							'required' => true,
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/reading-apps/(?P<id>[\d]+)',
			array(
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_app' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);
	}

	/**
	 * Signed-in approved members, while reading apps are on.
	 *
	 * @return true|WP_Error
	 */
	public function permissions_check() {
		if ( ! Free_Library_App_Access::enabled() ) {
			return new WP_Error( 'reading_apps_off', __( 'Reading apps are not turned on for this library.', 'free-library' ), array( 'status' => 404 ) );
		}
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'rest_not_logged_in', __( 'Sign in to connect a reading app.', 'free-library' ), array( 'status' => 401 ) );
		}
		if ( ! Free_Library_Membership_Adapter::is_approved_principal( get_current_user_id() ) ) {
			return new WP_Error( 'rest_forbidden', __( 'Only approved members can connect reading apps.', 'free-library' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * The person's apps and the addresses to give them.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_apps() {
		$apps = Free_Library_App_Connection_Store::for_user( get_current_user_id() );
		if ( is_wp_error( $apps ) ) {
			return $apps;
		}
		$addresses = self::addresses();

		return self::answer(
			array(
				'apps'      => array_map( array( self::class, 'present' ), $apps ),
				'user_name' => wp_get_current_user()->user_login,
				'limit'     => Free_Library_App_Connection_Store::LIMIT,
				'addresses' => $addresses,
				'encrypted' => wp_is_using_https(),
				'available' => null !== $addresses['catalogue'],
			),
			200
		);
	}

	/**
	 * Make a password for one more app.
	 *
	 * @param WP_REST_Request $request Request with the app's name.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_app( $request ) {
		$made = Free_Library_App_Connection_Store::create( get_current_user_id(), (string) $request->get_param( 'name' ) );
		if ( is_wp_error( $made ) ) {
			return $made;
		}

		return self::answer(
			array(
				'app'      => self::present( $made['app'] ),
				'password' => $made['password'],
			),
			201
		);
	}

	/**
	 * Withdraw one of the person's own passwords.
	 *
	 * @param WP_REST_Request $request Request with the connection's id.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_app( $request ) {
		$revoked = Free_Library_App_Connection_Store::revoke( get_current_user_id(), (int) $request->get_param( 'id' ) );
		if ( is_wp_error( $revoked ) ) {
			return $revoked;
		}
		if ( ! $revoked ) {
			return new WP_Error( 'reading_app_not_found', __( 'There is no such app.', 'free-library' ), array( 'status' => 404 ) );
		}

		return self::answer( array( 'deleted' => true ), 200 );
	}

	/**
	 * Where the catalogue feed lives. Plain permalinks and a missing catalogue
	 * page leave a site without such addresses.
	 *
	 * @return array{catalogue:string|null,public:string|null}
	 */
	private static function addresses(): array {
		$page_id = (int) get_option( 'free_library_page_id', 0 );
		$page    = $page_id > 0 ? get_post( $page_id ) : null;
		$link    = $page && 'publish' === $page->post_status && '' !== (string) get_option( 'permalink_structure' ) ? get_permalink( $page ) : false;
		if ( ! $link ) {
			return array(
				'catalogue' => null,
				'public'    => null,
			);
		}
		$catalogue = trailingslashit( $link ) . 'opds/';

		return array(
			'catalogue' => $catalogue,
			'public'    => 'public' === get_option( 'free_library_catalogue_visibility', 'public' ) ? $catalogue . 'public/' : null,
		);
	}

	/**
	 * One connection as the screen sees it.
	 *
	 * @param array<string,mixed> $row Stored connection.
	 * @return array<string,mixed>
	 */
	private static function present( array $row ): array {
		$time = static fn( $stored ): ?string => $stored ? str_replace( ' ', 'T', (string) $stored ) . 'Z' : null;

		return array(
			'id'            => (int) $row['id'],
			'name'          => (string) $row['name'],
			'created_at'    => $time( $row['created_at'] ),
			'last_used_at'  => $time( $row['last_used_at'] ),
			'last_used_for' => $row['last_used_for'] ? (string) $row['last_used_for'] : null,
		);
	}

	/**
	 * A personal answer, which nothing may keep.
	 *
	 * @param array<string,mixed> $data   Body.
	 * @param int                 $status Status.
	 */
	private static function answer( array $data, int $status ): WP_REST_Response {
		$response = new WP_REST_Response( $data, $status );
		$response->header( 'Cache-Control', 'private, no-store' );
		return $response;
	}
}
