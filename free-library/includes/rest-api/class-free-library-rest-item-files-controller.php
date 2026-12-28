<?php
/**
 * Free Library item-file REST controller.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Item_File_Service' ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-item-file-service.php';
}

/**
 * REST boundary for bounded existing-item file commands.
 *
 * Exact transport:
 * - POST /free-library/v1/items/{id}/files/rename
 * - POST /free-library/v1/items/{id}/files/replace-pdf
 * - POST /free-library/v1/items/{id}/files/rollback-pdf
 * - POST /free-library/v1/items/{id}/files/attach-epub
 * - GET|POST /free-library/v1/items/{id}/files/trash
 * - POST /free-library/v1/items/{id}/files/restore
 * - POST /free-library/v1/items/{id}/files/purge
 * - POST /free-library/v1/items/{id}/files/replace-epub
 * - POST /free-library/v1/items/{id}/files/rollback-epub
 * - POST /free-library/v1/items/{id}/files/withdraw
 * - POST /free-library/v1/items/{id}/files/reinstate
 *
 * Authorization is the canonical item-edit boundary for the authenticated
 * actor: logged-in, Library-writable item, and free_library_user_can_edit_item.
 * There is no plugin-specific bypass. A `dry_run: true` body resolves through
 * the service's strict read-only preview (zero target side effects) so MCP
 * library_preview can validate without dispatching provider or DB writes.
 */
class Free_Library_REST_Item_Files_Controller {

	/**
	 * REST namespace used by registered routes.
	 *
	 * @var string
	 */
	protected $namespace;

	/**
	 * Base path for registered item routes.
	 *
	 * @var string
	 */
	protected $rest_base = 'items';

	/**
	 * Existing service used for item-file commands.
	 *
	 * @var Free_Library_Item_File_Service
	 */
	protected $service;

	/**
	 * Resolve the REST namespace and create the item-file service.
	 */
	public function __construct() {
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();
		$this->service   = new Free_Library_Item_File_Service();
	}

	/**
	 * Register the existing item-file command routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)/files/rename',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'rename_file' ),
					'permission_callback' => array( $this, 'edit_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)/files/replace-pdf',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'replace_pdf' ),
					'permission_callback' => array( $this, 'edit_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)/files/rollback-pdf',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'rollback_pdf' ),
					'permission_callback' => array( $this, 'edit_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)/files/attach-epub',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'attach_epub' ),
					'permission_callback' => array( $this, 'edit_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/items/(?P<id>[\d]+)/files/trash',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_trash' ),
					'permission_callback' => array( $this, 'edit_permissions_check' ),
					'args'                => array(
						'limit'  => array(
							'type'        => 'integer',
							'default'     => 50,
							'minimum'     => 1,
							'maximum'     => 100,
							'description' => 'Maximum number of trashed versions to return (1-100).',
						),
						'offset' => array(
							'type'        => 'integer',
							'default'     => 0,
							'minimum'     => 0,
							'description' => 'Number of trashed versions to skip.',
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'trash_file' ),
					'permission_callback' => array( $this, 'edit_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/items/(?P<id>[\d]+)/files/restore',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'restore_file' ),
					'permission_callback' => array( $this, 'edit_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/items/(?P<id>[\d]+)/files/purge',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'purge_file' ),
					'permission_callback' => array( $this, 'edit_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/items/(?P<id>[\d]+)/files/replace-epub',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'replace_epub' ),
					'permission_callback' => array( $this, 'edit_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/items/(?P<id>[\d]+)/files/rollback-epub',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'rollback_epub' ),
					'permission_callback' => array( $this, 'edit_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/items/(?P<id>[\d]+)/files/withdraw',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'withdraw_file' ),
					'permission_callback' => array( $this, 'edit_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/items/(?P<id>[\d]+)/files/reinstate',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'reinstate_file' ),
					'permission_callback' => array( $this, 'edit_permissions_check' ),
				),
			)
		);
	}

	/**
	 * Check the canonical item-edit gate for the authenticated actor.
	 *
	 * @param WP_REST_Request $request WordPress REST request.
	 * @return true|WP_Error
	 */
	public function edit_permissions_check( $request ) {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'rest_not_logged_in', __( 'Authentication is required.', 'free-library' ), array( 'status' => 401 ) );
		}
		$item_id = (int) $request->get_param( 'id' );
		if ( $item_id < 1 ) {
			return new WP_Error( 'rest_item_invalid', __( 'A positive item ID is required.', 'free-library' ), array( 'status' => 400 ) );
		}
		$writable = function_exists( 'free_library_assert_item_library_writable' )
			? free_library_assert_item_library_writable( $item_id )
			: true;
		if ( is_wp_error( $writable ) ) {
			return $writable;
		}
		try {
			$can = function_exists( 'free_library_user_can_edit_item' )
				? free_library_user_can_edit_item( $item_id, array(), (int) get_current_user_id() )
				: false;
		} catch ( Throwable $error ) {
			$can = false;
		}
		if ( ! $can ) {
			if ( Free_Library_Policy_Service::conceals_item( free_library_get_item_for_permissions( $item_id ) ) ) {
				return new WP_Error( 'rest_item_not_found', __( 'The Library item does not exist.', 'free-library' ), array( 'status' => 404 ) );
			}
			return new WP_Error( 'rest_forbidden', __( 'You do not have permission to edit this item.', 'free-library' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Handle an item-file rename request.
	 *
	 * @param WP_REST_Request $request WordPress REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function rename_file( $request ) {
		return $this->dispatch_file_command( $request, 'preview_rename', 'execute_rename' );
	}

	/**
	 * Handle a PDF replacement request.
	 *
	 * @param WP_REST_Request $request WordPress REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function replace_pdf( $request ) {
		return $this->dispatch_file_command( $request, 'preview_replace', 'execute_replace' );
	}

	/**
	 * Handle a PDF rollback request.
	 *
	 * @param WP_REST_Request $request WordPress REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function rollback_pdf( $request ) {
		return $this->dispatch_file_command( $request, 'preview_rollback', 'execute_rollback' );
	}

	/**
	 * Handle an EPUB attachment request.
	 *
	 * @param WP_REST_Request $request WordPress REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function attach_epub( $request ) {
		return $this->dispatch_file_command( $request, 'preview_attach_epub', 'execute_attach_epub' );
	}

	/**
	 * Dispatch an item-file trash request.
	 *
	 * @param WP_REST_Request $request WordPress REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function trash_file( $request ) {
		return $this->dispatch_file_command( $request, 'preview_trash', 'execute_trash' );
	}

	/**
	 * Dispatch an item-file restore request.
	 *
	 * @param WP_REST_Request $request WordPress REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function restore_file( $request ) {
		return $this->dispatch_file_command( $request, 'preview_restore', 'execute_restore' );
	}

	/**
	 * Dispatch an item-file purge request.
	 *
	 * @param WP_REST_Request $request WordPress REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function purge_file( $request ) {
		return $this->dispatch_file_command( $request, 'preview_purge', 'execute_purge' );
	}

	/**
	 * Dispatch an EPUB replacement request.
	 *
	 * @param WP_REST_Request $request WordPress REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function replace_epub( $request ) {
		return $this->dispatch_file_command( $request, 'preview_replace_epub', 'execute_replace_epub' );
	}

	/**
	 * Dispatch an EPUB rollback request.
	 *
	 * @param WP_REST_Request $request WordPress REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function rollback_epub( $request ) {
		return $this->dispatch_file_command( $request, 'preview_rollback_epub', 'execute_rollback_epub' );
	}

	/**
	 * Dispatch a request to withdraw a file version from readers.
	 *
	 * @param WP_REST_Request $request WordPress REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function withdraw_file( $request ) {
		return $this->dispatch_file_command( $request, 'preview_withdraw', 'execute_withdraw' );
	}

	/**
	 * Dispatch a request to offer a withdrawn file version to readers again.
	 *
	 * @param WP_REST_Request $request WordPress REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function reinstate_file( $request ) {
		return $this->dispatch_file_command( $request, 'preview_reinstate', 'execute_reinstate' );
	}

	/**
	 * Dispatch one command through its preview or execution service method.
	 *
	 * @param WP_REST_Request $request       WordPress REST request.
	 * @param string          $preview_method Existing preview service method name.
	 * @param string          $execute_method Existing execution service method name.
	 * @return WP_REST_Response|WP_Error
	 */
	private function dispatch_file_command( $request, $preview_method, $execute_method ) {
		$dry_run = $this->is_dry_run( $request );
		if ( is_wp_error( $dry_run ) ) {
			return $dry_run;
		}
		$body = $this->json_body( $request );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		$item_id = (int) $request->get_param( 'id' );
		$actor   = (int) get_current_user_id();
		$result  = $dry_run
			? $this->service->{$preview_method}( $item_id, $body, $actor )
			: $this->service->{$execute_method}( $item_id, $body, $actor );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * List the existing trashed file versions.
	 *
	 * @param WP_REST_Request $request WordPress REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function list_trash( $request ) {
		$limit = $this->trash_query_integer( $request, 'limit', 50, 1, 100 );
		if ( is_wp_error( $limit ) ) {
			return $limit;
		}
		$offset = $this->trash_query_integer( $request, 'offset', 0, 0, null );
		if ( is_wp_error( $offset ) ) {
			return $offset;
		}

		$item_id = (int) $request->get_param( 'id' );
		$actor   = (int) get_current_user_id();
		$result  = $this->service->list_trash( $item_id, $actor, $limit, $offset );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * Validate and bound one trash pagination parameter.
	 *
	 * @param object   $request       Request object inspected for supported accessors.
	 * @param string   $name          Query parameter name.
	 * @param int      $default_value Default value when omitted.
	 * @param int      $minimum       Minimum accepted value.
	 * @param int|null $maximum       Maximum accepted value, or null when unbounded.
	 * @return int|WP_Error
	 */
	private function trash_query_integer( $request, $name, $default_value, $minimum, $maximum ) {
		$value = method_exists( $request, 'get_param' ) ? $request->get_param( $name ) : null;
		if ( null === $value ) {
			return $default_value;
		}
		if ( is_string( $value ) && preg_match( '/^(?:0|[1-9][0-9]*)$/D', $value ) ) {
			$value = filter_var(
				$value,
				FILTER_VALIDATE_INT,
				array(
					'options' => array_filter(
						array(
							'min_range' => $minimum,
							'max_range' => $maximum,
						),
						static function ( $bound ) {
							return null !== $bound;
						}
					),
				)
			);
		}
		if ( ! is_int( $value ) || $value < $minimum || ( null !== $maximum && $value > $maximum ) ) {
			return new WP_Error( 'item_file_invalid_trash_page', __( 'Trash pagination must use an integer limit from 1 to 100 and a non-negative integer offset.', 'free-library' ), array( 'status' => 400 ) );
		}
		return $value;
	}

	/**
	 * Read an item-file request body as an array.
	 *
	 * @param object $request Request object inspected for supported accessors.
	 * @return array<array-key,mixed>|WP_Error
	 */
	private function json_body( $request ) {
		$body = null;
		if ( method_exists( $request, 'get_json_params' ) ) {
			$body = $request->get_json_params();
		}
		if ( ! is_array( $body ) && method_exists( $request, 'get_body_params' ) ) {
			$body = $request->get_body_params();
		}
		if ( ! is_array( $body ) ) {
			return new WP_Error( 'item_file_invalid_body', __( 'The request body must be a JSON object.', 'free-library' ), array( 'status' => 400 ) );
		}
		unset( $body['dry_run'] );
		return $body;
	}

	/**
	 * Read and validate the request dry-run flag.
	 *
	 * @param object $request Request object inspected for supported accessors.
	 * @return bool|WP_Error
	 */
	private function is_dry_run( $request ) {
		$present = false;
		$value   = null;
		if ( method_exists( $request, 'get_param' ) ) {
			$value = $request->get_param( 'dry_run' );
			if ( null !== $value ) {
				$present = true;
			}
		}
		if ( ! $present ) {
			$sources = array();
			if ( method_exists( $request, 'get_json_params' ) ) {
				$sources[] = $request->get_json_params();
			}
			if ( method_exists( $request, 'get_body_params' ) ) {
				$sources[] = $request->get_body_params();
			}
			if ( method_exists( $request, 'get_query_params' ) ) {
				$sources[] = $request->get_query_params();
			}
			foreach ( $sources as $source ) {
				if ( is_array( $source ) && array_key_exists( 'dry_run', $source ) ) {
					$present = true;
					$value   = $source['dry_run'];
					break;
				}
			}
		}
		if ( ! $present ) {
			return false;
		}
		if ( ! is_bool( $value ) ) {
			return new WP_Error( 'item_file_invalid_dry_run', __( 'dry_run must be a boolean.', 'free-library' ), array( 'status' => 400 ) );
		}
		return $value;
	}
}
