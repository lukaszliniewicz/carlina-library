<?php
/**
 * REST routes for share links: making and ending them, and what a link opens.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Share_Links', false ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-share-links.php';
}

/** Thin transport over Free_Library_Share_Links, which decides. */
class Free_Library_REST_Share_Links_Controller extends WP_REST_Controller {

	/** Members of a collection or list in one answer of /shared. */
	const SHARED_PAGE = 200;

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
	protected $rest_base = 'share-links';

	/** Initialize the configured namespace. */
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
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_links' ),
					'permission_callback' => array( $this, 'member_permissions_check' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_link' ),
					'permission_callback' => array( $this, 'member_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/earlier',
			array(
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'end_earlier' ),
					'permission_callback' => array( $this, 'member_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<uuid>[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})',
			array(
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'end_link' ),
					'permission_callback' => array( $this, 'member_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/shared',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'shared' ),
					// The link in the header is the only authority, checked in the callback.
					'permission_callback' => '__return_true',
				),
			)
		);
		add_filter( 'rest_post_dispatch', array( $this, 'keep_private' ), 10, 3 );
	}

	/**
	 * A logged-in, approved member.
	 *
	 * @return true|WP_Error
	 */
	public function member_permissions_check() {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'rest_not_logged_in', __( 'Authentication is required.', 'free-library' ), array( 'status' => 401 ) );
		}
		return Free_Library_Membership_Adapter::is_approved_principal( get_current_user_id() )
			? true
			: new WP_Error( 'rest_forbidden', __( 'You do not have permission to share links.', 'free-library' ), array( 'status' => 403 ) );
	}

	/**
	 * Keep every answer of these routes, and every answer to a request with a
	 * link, out of caches.
	 *
	 * @param mixed           $response REST response.
	 * @param WP_REST_Server  $server   Native server.
	 * @param WP_REST_Request $request  Current request.
	 * @return mixed
	 */
	public function keep_private( $response, $server, $request ) {
		unset( $server );
		$ours = '/' . $this->namespace . '/';
		if ( ! $response instanceof WP_REST_Response ) {
			return $response;
		}
		$route = $request->get_route();
		$own   = 0 === strpos( $route, $ours . $this->rest_base ) || $ours . 'shared' === $route;
		if ( $own || free_library_request_has_link_token( $request ) ) {
			$response->header( 'Cache-Control', 'private, no-store' );
			$response->header( 'Vary', Free_Library_Share_Link_Token::HEADER . ', Cookie, Authorization' );
		}
		return $response;
	}

	/**
	 * The links of one object, or all the caller may see.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function list_links( $request ) {
		$links = Free_Library_Share_Links::instance();
		$actor = get_current_user_id();
		$type  = $request->get_param( 'type' );
		if ( null !== $type || null !== $request->get_param( 'id' ) ) {
			$result = $links->of_object( $actor, is_string( $type ) ? $type : '', (int) $request->get_param( 'id' ) );
		} else {
			$result = $links->all( $actor, (int) ( $request->get_param( 'page' ) ?? 1 ), 'open' === $request->get_param( 'state' ) );
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$available = true;
		$shown     = array();
		foreach ( $result['links'] as $row ) {
			$answered  = true;
			$shown[]   = $this->present( $row, $actor, $answered );
			$available = $available && $answered;
		}
		if ( ! $available ) {
			return Free_Library_Share_Links::error( 'unavailable' );
		}
		$result['links'] = $shown;
		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Make a link.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_link( $request ) {
		$json = $request->get_json_params();
		$body = ! empty( $json ) ? $json : $request->get_body_params();
		$unknown = array_diff( array_map( 'strval', array_keys( $body ) ), array( 'type', 'id', 'name', 'ends_on' ) );
		$type    = $body['type'] ?? null;
		$id      = $body['id'] ?? null;
		$name    = $body['name'] ?? '';
		$ends_on = $body['ends_on'] ?? null;
		if ( $unknown || ! is_string( $type ) || ! ( is_int( $id ) || ( is_string( $id ) && ctype_digit( $id ) ) )
			|| ! is_string( $name ) || ! ( null === $ends_on || is_string( $ends_on ) ) ) {
			return Free_Library_Share_Links::error( 'invalid' );
		}
		$page = Free_Library_Shared_Page::url();
		if ( null === $page ) {
			return Free_Library_Share_Links::error( 'no_page' );
		}
		$links = Free_Library_Share_Links::instance();
		// Left out, a link lasts a month; null is a link without end.
		if ( ! array_key_exists( 'ends_on', $body ) ) {
			$ends_on = $links->default_day();
		}
		$actor  = get_current_user_id();
		$result = $links->create( $actor, $type, (int) $id, $name, $ends_on );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return new WP_REST_Response(
			array(
				'link'  => $this->present( $result['link'], $actor ),
				'token' => $result['token'],
				'url'   => $page . '#' . $result['token'],
			),
			201
		);
	}

	/**
	 * End one link.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function end_link( $request ) {
		$actor  = get_current_user_id();
		$result = Free_Library_Share_Links::instance()->end( $actor, (string) $request['uuid'] );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( array( 'link' => $this->present( $result, $actor ) ), 200 );
	}

	/**
	 * Remove the earlier link of an object.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function end_earlier( $request ) {
		$type   = $request->get_param( 'type' );
		$result = Free_Library_Share_Links::instance()->end_earlier( get_current_user_id(), is_string( $type ) ? $type : '', (int) $request->get_param( 'id' ) );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( array( 'ended' => $result ), 200 );
	}

	/**
	 * What the link in the header opens. Every link that opens nothing answers
	 * alike, whether it is unknown, ended, past its day or resting.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function shared( $request ) {
		$token     = free_library_get_request_share_token( $request );
		$links     = Free_Library_Share_Links::instance();
		$available = true;
		$link      = $links->link( $token, $available );
		if ( ! $available ) {
			return Free_Library_Share_Links::error( 'unavailable' );
		}
		if ( null === $link ) {
			return Free_Library_Share_Links::error( 'closed' );
		}
		$language = (string) $request->get_param( 'lang' );
		$answer   = 'item' === $link->object_type
			? $this->shared_item( $link, $token, $language )
			: $this->shared_members( $link, $token, $language, max( 1, (int) ( $request->get_param( 'page' ) ?? 1 ) ) );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		$links->used( $link );
		return new WP_REST_Response(
			array(
				'type'     => (string) $link->object_type,
				'ends_at'  => self::time( $link->ends_at ),
				'last_day' => self::day( $link->ends_at ),
			) + $answer,
			200
		);
	}

	/**
	 * The one item of a link, as its own route answers this visitor.
	 *
	 * @param object $link     Row of the link.
	 * @param string $token    Its token.
	 * @param string $language Presentation language.
	 * @return array<string,mixed>|WP_Error
	 */
	private function shared_item( object $link, string $token, string $language ) {
		$read = new WP_REST_Request( 'GET', '/' . $this->namespace . '/items/' . (int) $link->object_id );
		$read->set_header( Free_Library_Share_Link_Token::HEADER, $token );
		// Its page reads the parts by itself, also those of a work with too many for one answer.
		$read->set_query_params( array( 'hierarchy' => 'omit' ) + ( '' === $language ? array() : array( 'lang' => $language ) ) );
		$response = rest_do_request( $read );
		if ( $response->get_status() >= 500 ) {
			return Free_Library_Share_Links::error( 'unavailable' );
		}
		if ( $response->get_status() >= 300 ) {
			return Free_Library_Share_Links::error( 'closed' );
		}
		$item = (array) $response->get_data();
		return array(
			'title'       => (string) ( $item['title'] ?? '' ),
			'description' => (string) ( $item['description'] ?? '' ),
			'item'        => $item,
			'items'       => null,
			'total'       => 1,
		);
	}

	/**
	 * The members of a collection or a bookmark list that the link opens.
	 *
	 * @param object $link     Row of the link.
	 * @param string $token    Its token.
	 * @param string $language Presentation language.
	 * @param int    $page     Page, from 1.
	 * @return array<string,mixed>|WP_Error
	 */
	private function shared_members( object $link, string $token, string $language, int $page ) {
		$links     = Free_Library_Share_Links::instance();
		$available = true;
		$opened    = $links->opened_members( $link, $available );
		if ( ! $available ) {
			return Free_Library_Share_Links::error( 'unavailable' );
		}
		$items = ( new Free_Library_Item_Read_Service() )->get_shared_items( array_slice( $opened, ( $page - 1 ) * self::SHARED_PAGE, self::SHARED_PAGE ), $token, $language );
		if ( is_wp_error( $items ) ) {
			return $items;
		}
		$collection = $links->object( (string) $link->object_type, (int) $link->object_id, $available );
		$named      = true;
		$title      = $links->title( $link, $named );
		if ( ! $available || ! $named ) {
			return Free_Library_Share_Links::error( 'unavailable' );
		}
		$description = 'collection' !== $link->object_type || null === $collection ? '' : wp_kses_post( stripslashes( (string) $collection->description ) );
		return array(
			'title'       => $title,
			'description' => $description,
			'item'        => null,
			'items'       => ( new Free_Library_REST_Items_Controller() )->project_list_items( $items ),
			'total'       => count( $opened ),
		);
	}

	/**
	 * One link as the routes answer it. The token is never part of it.
	 *
	 * @param object $row       Row of the link.
	 * @param int    $actor     Caller.
	 * @param bool   $available False when the database could not say what it is to, or its state.
	 * @return array<string,mixed>
	 */
	private function present( object $row, int $actor, bool &$available = true ): array {
		$links     = Free_Library_Share_Links::instance();
		$maker     = get_userdata( (int) $row->created_by );
		$named     = true;
		$title     = $links->title( $row, $named );
		$state     = $links->state( $row, $available );
		$available = $available && $named;
		return array(
			'id'           => (string) $row->link_uuid,
			'type'         => (string) $row->object_type,
			'object_id'    => (int) $row->object_id,
			'title'        => $title,
			'name'         => (string) $row->name,
			'by'           => (int) $row->created_by,
			'by_name'      => is_object( $maker ) ? (string) $maker->display_name : '',
			'mine'         => (int) $row->created_by === $actor,
			'created_at'   => self::time( $row->created_at ),
			'ends_at'      => self::time( $row->ends_at ),
			'last_day'     => self::day( $row->ends_at ),
			'ended_at'     => self::time( $row->ended_at ),
			'last_used_at' => self::time( $row->last_used_at ),
			'state'        => $state,
		);
	}

	/**
	 * The day of the site on which a stored UTC time falls, or null.
	 *
	 * @param mixed $stored `Y-m-d H:i:s` or null.
	 */
	private static function day( $stored ): ?string {
		return is_string( $stored ) && '' !== $stored
			? ( new DateTimeImmutable( $stored, new DateTimeZone( 'UTC' ) ) )->setTimezone( wp_timezone() )->format( 'Y-m-d' )
			: null;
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
