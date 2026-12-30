<?php
/**
 * REST routes for the list of stored files (ADR-0197, ADR-0199).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * For administrators only: the list names the files of private items, and
 * files can be deleted from it for good.
 */
class Free_Library_REST_Stored_Files_Controller extends WP_REST_Controller {
	/** Rows in a page, unless asked otherwise, and at most. */
	const PER_PAGE     = 50;
	const MAX_PER_PAGE = 100;
	/** Files in one request to delete or set aside. */
	const MAX_IDS = 200;
	/** Seconds of the first pass, which runs while the request waits. */
	const FIRST_PASS = 5;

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
	protected $rest_base = 'stored-files';

	/**
	 * Drive client of the look, composed by the look itself when null.
	 *
	 * @var Free_Library_Google_Drive_API|null
	 */
	private $drive;

	/**
	 * Initialize the configured namespace.
	 *
	 * @param Free_Library_Google_Drive_API|null $drive Drive client override.
	 */
	public function __construct( ?object $drive = null ) {
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();
		$this->drive     = $drive;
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
					'callback'            => array( $this, 'get_files' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/summary',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_summary' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/look',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'look' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/delete',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'delete_files' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/move',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'move_files' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'stop_moving' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/aside',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'set_aside' ),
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
	 * @param WP_REST_Request $request Current request.
	 * @return true|WP_Error
	 */
	public function manage_permissions_check( $request ) {
		unset( $request );
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'rest_not_logged_in', __( 'Authentication is required.', 'free-library' ), array( 'status' => 401 ) );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'rest_forbidden', __( 'You do not have permission to see the stored files.', 'free-library' ), array( 'status' => 403 ) );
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
	 * The numbers of the latest look.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_summary( $request ) {
		unset( $request );
		return $this->summary_with( 200 );
	}

	/**
	 * One page of files.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_files( $request ) {
		$query = array();
		foreach ( array(
			'list'  => array( 'all', Free_Library_Stored_Files::LISTS ),
			'place' => array( '', array_merge( array( '' ), Free_Library_Stored_Files::PLACES ) ),
			'sort'  => array( 'size', array_keys( Free_Library_Stored_Files::SORTS ) ),
			'order' => array( 'desc', array( 'asc', 'desc' ) ),
		) as $name => list( $otherwise, $allowed ) ) {
			$value = $request->get_param( $name ) ?? $otherwise;
			if ( ! in_array( $value, $allowed, true ) ) {
				return $this->invalid();
			}
			$query[ $name ] = $value;
		}
		$search   = $request->get_param( 'q' ) ?? '';
		$page     = self::number( $request->get_param( 'page' ) ?? 1 );
		$per_page = self::number( $request->get_param( 'per_page' ) ?? self::PER_PAGE );
		if ( ! is_string( $search ) || mb_strlen( $search, 'UTF-8' ) > 100 || $page < 1 || $per_page < 1 || $per_page > self::MAX_PER_PAGE ) {
			return $this->invalid();
		}
		$query += array(
			'q'        => trim( $search ),
			'page'     => $page,
			'per_page' => $per_page,
		);
		try {
			return new WP_REST_Response( ( new Free_Library_Stored_Files() )->page( $query ), 200 );
		} catch ( RuntimeException $error ) {
			return $this->unavailable();
		}
	}

	/**
	 * Start a look, take a first pass of it and leave the rest to WP-Cron.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function look( $request ) {
		unset( $request );
		$look = new Free_Library_Stored_Files_Look( $this->drive );
		try {
			$look->request();
		} catch ( RuntimeException $error ) {
			return $this->unavailable();
		}
		$look->pass( self::FIRST_PASS );
		return $this->summary_with( 202 );
	}

	/**
	 * Delete files for good: mark them, take a first pass and leave the rest to WP-Cron.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_files( $request ) {
		$ids = self::ids( $request->get_param( 'ids' ) );
		if ( ! $ids ) {
			return $this->invalid();
		}
		try {
			$answer = ( new Free_Library_Stored_Files() )->delete( $ids, get_current_user_id() );
			if ( $answer['accepted'] > 0 ) {
				( new Free_Library_Stored_Files_Deletion( $this->drive ) )->pass( self::FIRST_PASS );
			}
			return new WP_REST_Response( $answer + array( 'summary' => ( new Free_Library_Stored_Files() )->summary() ), 202 );
		} catch ( RuntimeException $error ) {
			return $this->unavailable();
		}
	}

	/**
	 * Move files, or a whole place: mark them and leave the rest to WP-Cron, as
	 * one large file can take longer than a request may.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function move_files( $request ) {
		$given = $request->get_param( 'ids' );
		$place = $request->get_param( 'place' );
		$to    = $request->get_param( 'to' );
		$to    = is_string( $to ) ? Free_Library_Bucket_Storage::meant( $to ) : '';
		$ids   = self::ids( $given );
		// The files one by one or a whole place, never both.
		$named = null === $place ? (bool) $ids : null === $given && in_array( $place, Free_Library_Stored_Files::PLACES, true );
		if ( ! $named || ! in_array( $to, Free_Library_Stored_Files_Moving::TARGETS, true ) ) {
			return $this->invalid();
		}
		try {
			$moving = new Free_Library_Stored_Files_Moving( null === $this->drive ? array() : array( 'drive' => $this->drive ) );
			$answer = $moving->request( null === $place ? $ids : Free_Library_Stored_Files_Moving::in_place( $place ), $to, get_current_user_id() );
			return new WP_REST_Response( $answer + array( 'summary' => ( new Free_Library_Stored_Files() )->summary() ), 202 );
		} catch ( RuntimeException $error ) {
			return $this->unavailable();
		}
	}

	/**
	 * Stop moving: what waits is let go.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function stop_moving( $request ) {
		unset( $request );
		try {
			( new Free_Library_Stored_Files_Moving() )->stop();
		} catch ( RuntimeException $error ) {
			return $this->unavailable();
		}
		return $this->summary_with( 200 );
	}

	/**
	 * Set unused Drive files aside, or bring them back.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function set_aside( $request ) {
		$ids   = self::ids( $request->get_param( 'ids' ) );
		$aside = $request->get_param( 'aside' );
		if ( ! $ids || ! is_bool( $aside ) ) {
			return $this->invalid();
		}
		try {
			$service = new Free_Library_Stored_Files();
			return new WP_REST_Response(
				array(
					'changed' => $service->set_aside( $ids, $aside ),
					'summary' => $service->summary(),
				),
				200
			);
		} catch ( RuntimeException $error ) {
			return $this->unavailable();
		}
	}

	/**
	 * The files a request names.
	 *
	 * @param mixed $value Raw value.
	 * @return list<int> None when the value is not between one and 200 ids.
	 */
	private static function ids( $value ): array {
		if ( ! is_array( $value ) || ! $value || count( $value ) > self::MAX_IDS ) {
			return array();
		}
		$ids = array_values( array_map( array( self::class, 'number' ), $value ) );
		return min( $ids ) > 0 ? $ids : array();
	}

	/**
	 * The summary as an answer.
	 *
	 * @param int $status HTTP status.
	 * @return WP_REST_Response|WP_Error
	 */
	private function summary_with( int $status ) {
		try {
			return new WP_REST_Response( ( new Free_Library_Stored_Files() )->summary(), $status );
		} catch ( RuntimeException $error ) {
			return $this->unavailable();
		}
	}

	/**
	 * A whole number from a request, or zero, which is refused.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function number( $value ): int {
		return ( is_int( $value ) || is_string( $value ) ) && 1 === preg_match( '/^[0-9]{1,9}$/D', (string) $value ) ? (int) $value : 0;
	}

	/** Refuse a request that cannot be understood. */
	private function invalid(): WP_Error {
		return new WP_Error( 'stored_files_invalid_request', __( 'The request is incomplete or a value in it is not valid. Check what you typed.', 'free-library' ), array( 'status' => 400 ) );
	}

	/** Say that the records could not be read. */
	private function unavailable(): WP_Error {
		return new WP_Error( 'stored_files_unavailable', __( 'The list of stored files could not be read just now. Try again in a moment; if it goes on, check the server’s error log.', 'free-library' ), array( 'status' => 503 ) );
	}
}
