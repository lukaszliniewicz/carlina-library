<?php
/**
 * REST routes for sources, the folders the library reads.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Service' ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-source-service.php';
}
require_once dirname( __DIR__ ) . '/services/class-free-library-source-connections.php';
require_once dirname( __DIR__ ) . '/services/class-free-library-catalogue-import-service.php';

/**
 * Thin transport over the source service and the connections. Answers name
 * server folders by root alias and never carry a server path, a password or a token.
 */
class Free_Library_REST_Sources_Controller extends WP_REST_Controller {

	/** How a catalogue file is to be read; what is left out is found out. */
	private const READING_ARGS = array(
		'encoding'    => array( 'type' => 'string' ),
		'delimiter'   => array( 'type' => 'string' ),
		'has_heading' => array( 'type' => 'boolean' ),
		'fields'      => array(
			'type'  => 'array',
			'items' => array( 'type' => 'string' ),
		),
	);

	/** What else an import needs. */
	private const IMPORT_ARGS = array(
		'upload' => array(
			'type'     => 'string',
			'required' => true,
		),
		'label'  => array(
			'type'     => 'string',
			'required' => true,
		),
		'owner'  => array(
			'type'    => 'integer',
			'minimum' => 0,
		),
	);

	/**
	 * REST API namespace.
	 *
	 * @var string
	 */
	protected $namespace;
	/**
	 * Sources route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'sources';

	/**
	 * The rules the routes call.
	 *
	 * @var Free_Library_Source_Service
	 */
	private $service;

	/**
	 * Connections to other servers that are being made.
	 *
	 * @var Free_Library_Source_Connections
	 */
	private $connections;

	/**
	 * The rules of importing a catalogue file.
	 *
	 * @var Free_Library_Catalogue_Import_Service
	 */
	private $imports;

	/**
	 * Initialize the configured namespace, the service and the connections.
	 *
	 * @param Free_Library_Source_Service|null     $service     Precomposed service.
	 * @param Free_Library_Source_Connections|null $connections Precomposed connections, the same the service uses.
	 * @param Free_Library_Catalogue_Import_Service|null $imports Precomposed import rules.
	 */
	public function __construct( ?Free_Library_Source_Service $service = null, ?Free_Library_Source_Connections $connections = null, ?Free_Library_Catalogue_Import_Service $imports = null ) {
		$this->namespace   = Free_Library_REST_API::instance()->get_namespace();
		$this->connections = $connections ?? new Free_Library_Source_Connections();
		$this->service     = $service ?? new Free_Library_Source_Service( array( 'connections' => $this->connections ) );
		$this->imports     = $imports ?? new Free_Library_Catalogue_Import_Service();
	}

	/**
	 * Register the routes for sources.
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
					'callback'            => array( $this, 'get_sources' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_source' ),
					'permission_callback' => array( $this, 'add_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/imports',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_import' ),
					'permission_callback' => array( $this, 'add_permissions_check' ),
					'args'                => self::IMPORT_ARGS + self::READING_ARGS,
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/imports/files',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'upload_file' ),
					'permission_callback' => array( $this, 'add_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/imports/files/(?P<upload>[0-9a-f]{32})',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'read_upload' ),
					'permission_callback' => array( $this, 'add_permissions_check' ),
					'args'                => self::READING_ARGS,
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_upload' ),
					'permission_callback' => array( $this, 'add_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/uploads',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_uploaded' ),
					'permission_callback' => array( $this, 'add_permissions_check' ),
					'args'                => array(
						'label' => array(
							'type'     => 'string',
							'required' => true,
						),
						'files' => array(
							'type'     => 'integer',
							'minimum'  => 1,
							'required' => true,
						),
						'bytes' => array(
							'type'     => 'integer',
							'minimum'  => 1,
							'required' => true,
						),
						'owner' => array(
							'type'    => 'integer',
							'minimum' => 0,
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<uuid>[0-9a-f-]+)/upload',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_uploaded' ),
					'permission_callback' => array( $this, 'add_permissions_check' ),
				),
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'take_uploaded' ),
					'permission_callback' => array( $this, 'add_permissions_check' ),
					'args'                => array(
						'path' => array(
							'type'     => 'string',
							'required' => true,
						),
						'size' => array(
							'type'     => 'integer',
							'minimum'  => 1,
							'required' => true,
						),
						'from' => array(
							'type'    => 'integer',
							'minimum' => 0,
							'default' => 0,
						),
						'sender' => array(
							'type'     => 'string',
							'pattern'  => '^[0-9a-f]{16,64}$',
							'required' => true,
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'finish_uploaded' ),
					'permission_callback' => array( $this, 'add_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<uuid>[0-9a-f-]+)',
			array(
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_source' ),
					'permission_callback' => array( $this, 'add_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<uuid>[0-9a-f-]+)/removal',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_removal' ),
					'permission_callback' => array( $this, 'add_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<uuid>[0-9a-f-]+)/copying',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_copying' ),
					'permission_callback' => array( $this, 'add_permissions_check' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'start_copying' ),
					'permission_callback' => array( $this, 'add_permissions_check' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'stop_copying' ),
					'permission_callback' => array( $this, 'add_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<uuid>[0-9a-f-]+)/owner',
			array(
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'set_owner' ),
					'permission_callback' => array( $this, 'add_permissions_check' ),
					'args'                => array(
						'owner' => array(
							'type'     => 'integer',
							'minimum'  => 0,
							'required' => true,
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/setup',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'set_up' ),
					'permission_callback' => array( $this, 'add_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/folders',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_folders' ),
					'permission_callback' => array( $this, 'add_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<uuid>[0-9a-f-]+)/lookups',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'set_lookups' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
					'args'                => array(
						'enabled' => array(
							'type'     => 'boolean',
							'required' => true,
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<uuid>[0-9a-f-]+)/schedule',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'set_schedule' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
					'args'                => array(
						'every' => array(
							'type'     => 'string',
							'required' => true,
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<uuid>[0-9a-f-]+)/scan',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'scan_source' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<uuid>[0-9a-f-]+)/cancel',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'cancel_scan' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<uuid>[0-9a-f-]+)/pause',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'pause_source' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<uuid>[0-9a-f-]+)/resume',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'resume_source' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<uuid>[0-9a-f-]+)/confirm-absent',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'confirm_absent' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<uuid>[0-9a-f-]+)/reconnect',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'reconnect_source' ),
					'permission_callback' => array( $this, 'add_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/connections',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_connection' ),
					'permission_callback' => array( $this, 'add_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/connections/(?P<id>[0-9a-f]{32})',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_connection' ),
					'permission_callback' => array( $this, 'add_permissions_check' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_connection' ),
					'permission_callback' => array( $this, 'add_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/connections/(?P<id>[0-9a-f]{32})/folders',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_connection_folders' ),
					'permission_callback' => array( $this, 'add_permissions_check' ),
				),
			)
		);

		// Refusals too must stay out of every cache, and they pass no callback.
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
	 * The setup state, the roots and the sources.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_sources( $request ) {
		unset( $request );
		return $this->overview();
	}

	/**
	 * Create or upgrade the source tables, once confirmed.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function set_up( $request ) {
		if ( true !== $request->get_param( 'confirm' ) ) {
			return $this->refusal( array( 'code' => 'confirmation_required' ) );
		}
		$result = $this->service->apply_setup( (int) get_current_user_id() );
		return 'ok' === $result['state'] ? $this->overview() : $this->refusal( $result );
	}

	/**
	 * One level of folders under a root.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_folders( $request ) {
		$alias  = $request->get_param( 'alias' );
		$folder = $request->get_param( 'folder' );
		$folder = '' === $folder ? null : $folder;
		if ( ! is_string( $alias ) || ( null !== $folder && ! is_string( $folder ) ) ) {
			return $this->refusal( array( 'code' => 'invalid_request' ) );
		}
		$not_ready = $this->not_ready();
		if ( null !== $not_ready ) {
			return $not_ready;
		}
		$result = $this->service->folders( $alias, $folder );
		if ( 'ok' !== $result['state'] ) {
			return $this->refusal( $result );
		}
		unset( $result['state'] );
		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Start connecting a server: its login page for a Nextcloud, or at once with a login and an app password,
	 * or with a bucket and its access key. For `service: gdrive` the Google Drive that the library is connected to is used.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_connection( $request ) {
		if ( 'gdrive' === $request->get_param( 'service' ) ) {
			return $this->not_ready() ?? $this->connection( $this->connections->connect_drive( (int) get_current_user_id() ) );
		}
		$url      = $request->get_param( 'url' );
		$login    = $request->get_param( 'login' ) ?? '';
		$password = $request->get_param( 'password' ) ?? '';
		$bucket   = $request->get_param( 'bucket' );
		$key      = $request->get_param( 'access_key' );
		$secret   = $request->get_param( 'secret' );
		if ( null !== $bucket || null !== $key || null !== $secret ) {
			return $this->create_bucket_connection( $url, $bucket, $key, $secret, $request->get_param( 'region' ) ?? '' );
		}
		if ( ! is_string( $url ) || '' === trim( $url ) || ! is_string( $login ) || ! is_string( $password ) || ( '' === $login ) !== ( '' === $password ) ) {
			return $this->refusal( array( 'code' => 'connection_incomplete' ) );
		}
		$not_ready = $this->not_ready();
		if ( null !== $not_ready ) {
			return $not_ready;
		}
		$user = (int) get_current_user_id();
		return $this->connection( '' === $login ? $this->connections->start( $user, $url ) : $this->connections->connect( $user, $url, $login, $password ) );
	}

	/**
	 * Connect a bucket.
	 *
	 * @param mixed $url    Address of the storage.
	 * @param mixed $bucket Bucket.
	 * @param mixed $key    Access key id.
	 * @param mixed $secret Secret access key.
	 * @param mixed $region Region, empty to find it out.
	 * @return WP_REST_Response|WP_Error
	 */
	private function create_bucket_connection( $url, $bucket, $key, #[\SensitiveParameter] $secret, $region ) {
		foreach ( array( $url, $bucket, $key, $secret ) as $value ) {
			if ( ! is_string( $value ) || '' === trim( $value ) ) {
				return $this->refusal( array( 'code' => 'connection_bucket_incomplete' ) );
			}
		}
		if ( ! is_string( $region ) ) {
			return $this->refusal( array( 'code' => 'connection_bucket_incomplete' ) );
		}
		$not_ready = $this->not_ready();
		if ( null !== $not_ready ) {
			return $not_ready;
		}
		// Spaces come along when a value is pasted.
		return $this->connection( $this->connections->connect_bucket( (int) get_current_user_id(), $url, trim( $bucket ), trim( $key ), trim( $secret ), trim( $region ) ) );
	}

	/**
	 * How far a connection is.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_connection( $request ) {
		return $this->connection( $this->connections->status( (int) get_current_user_id(), (string) $request['id'] ) );
	}

	/**
	 * Forget a connection.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response
	 */
	public function delete_connection( $request ) {
		$this->connections->discard( (int) get_current_user_id(), (string) $request['id'] );
		return new WP_REST_Response( array( 'deleted' => true ), 200 );
	}

	/**
	 * One level of folders of a connection.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_connection_folders( $request ) {
		$folder = $request->get_param( 'folder' );
		$folder = '' === $folder ? null : $folder;
		if ( null !== $folder && ! is_string( $folder ) ) {
			return $this->refusal( array( 'code' => 'invalid_request' ) );
		}
		$not_ready = $this->not_ready();
		if ( null !== $not_ready ) {
			return $not_ready;
		}
		$result = $this->service->connection_folders( (int) get_current_user_id(), (string) $request['id'], $folder );
		if ( 'ok' !== $result['state'] ) {
			return $this->refusal( $result );
		}
		unset( $result['state'] );
		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Replace a source's password with that of a connection.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function reconnect_source( $request ) {
		$not_ready = $this->not_ready();
		if ( null !== $not_ready ) {
			return $not_ready;
		}
		$source_id  = (string) $request['uuid'];
		$connection = $request->get_param( 'connection' );
		$result     = $this->service->reconnect( (int) get_current_user_id(), $source_id, is_string( $connection ) ? $connection : '' );
		return 'ok' === $result['state'] ? $this->entry( $source_id ) : $this->refusal( $result );
	}

	/**
	 * Add a folder as a source, of this server or of a connection.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_source( $request ) {
		$alias      = $request->get_param( 'alias' );
		$connection = $request->get_param( 'connection' );
		$folder     = $request->get_param( 'folder' );
		$folder     = '' === $folder ? null : $folder;
		$label      = $request->get_param( 'label' );
		// One or the other says where the folder is.
		if ( is_string( $alias ) === is_string( $connection ) || ! is_string( $label ) || ( null !== $folder && ! is_string( $folder ) ) ) {
			return $this->refusal( array( 'code' => 'invalid_request' ) );
		}
		$not_ready = $this->not_ready();
		if ( null !== $not_ready ) {
			return $not_ready;
		}
		$owner = self::owner_number( $request->get_param( 'owner' ) );
		if ( null === $owner ) {
			return $this->refusal( array( 'code' => 'invalid_request' ) );
		}
		$user   = (int) get_current_user_id();
		$result = is_string( $alias ) ? $this->service->add( $user, $alias, $folder, trim( $label ), $owner ) : $this->service->add_connected( $user, $connection, $folder, trim( $label ), $owner );
		return 'ok' === $result['state'] ? $this->entry( $result['source_id'] ) : $this->refusal( $result );
	}

	/**
	 * Scan a source now.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function scan_source( $request ) {
		return $this->act( $request, 'scan' );
	}

	/**
	 * End the open scan of a source.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function cancel_scan( $request ) {
		return $this->act( $request, 'cancel' );
	}

	/**
	 * Pause a source.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function pause_source( $request ) {
		return $this->act( $request, 'pause' );
	}

	/**
	 * Turn the online lookups of a source on or off, and answer with its entry.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function set_lookups( $request ) {
		$enabled = $request->get_param( 'enabled' );
		if ( ! is_bool( $enabled ) ) {
			return $this->refusal( array( 'code' => 'invalid_request' ) );
		}
		$not_ready = $this->not_ready();
		if ( null !== $not_ready ) {
			return $not_ready;
		}
		$source_id = (string) $request['uuid'];
		$result    = $this->service->set_lookups( (int) get_current_user_id(), $source_id, $enabled );
		return 'ok' === $result['state'] ? $this->entry( $source_id ) : $this->refusal( $result );
	}

	/**
	 * Give a source to an account, or back to everybody. Answers with its entry.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function set_owner( $request ) {
		$owner = self::owner_number( $request->get_param( 'owner' ) );
		if ( null === $owner || null === $request->get_param( 'owner' ) ) {
			return $this->refusal( array( 'code' => 'invalid_request' ) );
		}
		$not_ready = $this->not_ready();
		if ( null !== $not_ready ) {
			return $not_ready;
		}
		$source_id = (string) $request['uuid'];
		$result    = $this->service->set_owner( (int) get_current_user_id(), $source_id, $owner );
		return 'ok' === $result['state'] ? $this->entry( $source_id ) : $this->refusal( $result );
	}

	/**
	 * Say how often a source is scanned by itself, and answer with its entry.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function set_schedule( $request ) {
		$every = $request->get_param( 'every' );
		if ( ! is_string( $every ) ) {
			return $this->refusal( array( 'code' => 'invalid_request' ) );
		}
		$not_ready = $this->not_ready();
		if ( null !== $not_ready ) {
			return $not_ready;
		}
		$source_id = (string) $request['uuid'];
		$result    = $this->service->set_schedule( (int) get_current_user_id(), $source_id, $every );
		return 'ok' === $result['state'] ? $this->entry( $source_id ) : $this->refusal( $result );
	}

	/**
	 * Resume a source.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function resume_source( $request ) {
		return $this->act( $request, 'resume' );
	}

	/**
	 * Say that the files the last scan did not find are gone, and answer with
	 * the source's entry.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function confirm_absent( $request ) {
		$not_ready = $this->not_ready();
		if ( null !== $not_ready ) {
			return $not_ready;
		}
		$source_id = (string) $request['uuid'];
		$scan_ref  = $request->get_param( 'scan_ref' );
		$result    = $this->service->confirm_absent( (int) get_current_user_id(), $source_id, is_string( $scan_ref ) ? $scan_ref : '' );
		return 'ok' === $result['state'] ? $this->entry( $source_id ) : $this->refusal( $result );
	}

	/**
	 * Require someone who looks after sources.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return true|WP_Error
	 */
	public function manage_permissions_check( $request ) {
		unset( $request );
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'rest_not_logged_in', __( 'Authentication is required.', 'free-library' ), array( 'status' => 401 ) );
		}
		if ( ! free_library_user_can_manage_sources() ) {
			return new WP_Error( 'rest_forbidden', __( 'You do not have permission to manage sources.', 'free-library' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Require, in addition, an administrator: this reaches into the server's folders.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return true|WP_Error
	 */
	public function add_permissions_check( $request ) {
		$allowed = $this->manage_permissions_check( $request );
		if ( true !== $allowed ) {
			return $allowed;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'rest_forbidden', __( 'Only an administrator may add or connect sources.', 'free-library' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Run one action on a source and answer with its entry.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @param string          $action  scan, cancel, pause or resume.
	 * @return WP_REST_Response|WP_Error
	 */
	private function act( $request, string $action ) {
		$not_ready = $this->not_ready();
		if ( null !== $not_ready ) {
			return $not_ready;
		}
		$source_id = (string) $request['uuid'];
		$result    = $this->service->{$action}( (int) get_current_user_id(), $source_id );
		return 'ok' === $result['state'] ? $this->entry( $source_id ) : $this->refusal( $result );
	}

	/**
	 * Answer with a connection.
	 *
	 * @param array<string,mixed> $result Envelope of the connections.
	 * @return WP_REST_Response|WP_Error
	 */
	private function connection( array $result ) {
		return 'ok' === $result['state'] ? new WP_REST_Response( $result['connection'], 200 ) : $this->refusal( $result );
	}

	/**
	 * Answer with one source's entry.
	 *
	 * @param string $source_id Source UUID.
	 * @return WP_REST_Response|WP_Error
	 */
	private function entry( string $source_id ) {
		$result = $this->service->source( $source_id );
		return 'ok' === $result['state'] ? new WP_REST_Response( $result['source'], 200 ) : $this->refusal( $result );
	}

	/**
	 * Take a catalogue file and say what the Library makes of it.
	 *
	 * @param WP_REST_Request $request Multipart request with `file`.
	 * @return WP_REST_Response|WP_Error
	 */
	public function upload_file( $request ) {
		$not_ready = $this->not_ready();
		if ( null !== $not_ready ) {
			return $not_ready;
		}
		$files = $request->get_file_params();
		return $this->reading( $this->imports->upload( (int) get_current_user_id(), $files['file'] ?? null ), 201 );
	}

	/**
	 * Make a source of a folder that will be uploaded.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_uploaded( $request ) {
		$not_ready = $this->not_ready();
		if ( null !== $not_ready ) {
			return $not_ready;
		}
		$owner = self::owner_number( $request->get_param( 'owner' ) );
		if ( null === $owner ) {
			return $this->refusal( array( 'code' => 'invalid_request' ) );
		}
		$result = $this->service->add_uploaded( (int) get_current_user_id(), trim( (string) $request['label'] ), (int) $request['files'], (int) $request['bytes'], $owner );
		if ( 'ok' !== $result['state'] ) {
			return $this->refusal( $result );
		}
		$entry = $this->entry( $result['source_id'] );
		if ( $entry instanceof WP_REST_Response ) {
			$entry->set_status( 201 );
		}
		return $entry;
	}

	/**
	 * What has come of an uploaded folder, and how large a piece may be.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_uploaded( $request ) {
		$not_ready = $this->not_ready();
		if ( null !== $not_ready ) {
			return $not_ready;
		}
		$result = $this->service->uploaded( (int) get_current_user_id(), (string) $request['uuid'] );
		if ( 'ok' !== $result['state'] ) {
			return $this->refusal( $result );
		}
		return new WP_REST_Response(
			array(
				'open'                => $result['open'],
				'files'               => array_map(
					static fn( $path, int $size ): array => array(
						'path' => (string) $path,
						'size' => $size,
					),
					array_keys( $result['files'] ),
					array_values( $result['files'] )
				),
				'maximum_piece_bytes' => Free_Library_Uploaded_Folders::piece_bytes(),
			),
			200
		);
	}

	/**
	 * Take a piece of a file of an uploaded folder. The body is the piece.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function take_uploaded( $request ) {
		$not_ready = $this->not_ready();
		if ( null !== $not_ready ) {
			return $not_ready;
		}
		$result = $this->service->take_uploaded( (int) get_current_user_id(), (string) $request['uuid'], (string) $request['path'], (int) $request['size'], (int) $request['from'], (string) $request->get_body(), (string) $request['sender'] );
		if ( 'ok' !== $result['state'] ) {
			return $this->refusal( $result );
		}
		unset( $result['state'] );
		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Say that all of an uploaded folder has come, and scan it.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function finish_uploaded( $request ) {
		return $this->act( $request, 'finish_uploaded' );
	}

	/**
	 * Read a waiting file with other choices.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function read_upload( $request ) {
		$not_ready = $this->not_ready();
		if ( null !== $not_ready ) {
			return $not_ready;
		}
		return $this->reading( $this->imports->reading( (int) get_current_user_id(), (string) $request['upload'], self::choices( $request ) ), 200 );
	}

	/**
	 * Delete a waiting file.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_upload( $request ) {
		$not_ready = $this->not_ready();
		if ( null !== $not_ready ) {
			return $not_ready;
		}
		return $this->deleted( $this->imports->delete_upload( (int) get_current_user_id(), (string) $request['upload'] ) );
	}

	/**
	 * Import a waiting file.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_import( $request ) {
		$not_ready = $this->not_ready();
		if ( null !== $not_ready ) {
			return $not_ready;
		}
		$owner = self::owner_number( $request->get_param( 'owner' ) );
		if ( null === $owner ) {
			return $this->refusal( array( 'code' => 'invalid_request' ) );
		}
		$result = $this->imports->create( (int) get_current_user_id(), (string) $request['upload'], trim( (string) $request['label'] ), self::choices( $request ), $owner );
		if ( 'ok' !== $result['state'] ) {
			return $this->refusal( 'invalid_request' === $result['code'] ? array( 'reason' => 'import' ) + $result : $result );
		}
		$entry = $this->entry( $result['source_id'] );
		if ( $entry instanceof WP_REST_Response ) {
			$entry->set_status( 201 );
		}
		return $entry;
	}

	/**
	 * What removing a source would take and leave.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_removal( $request ) {
		$not_ready = $this->not_ready();
		if ( null !== $not_ready ) {
			return $not_ready;
		}
		$result = $this->service->removal( (int) get_current_user_id(), (string) $request['uuid'] );
		if ( 'ok' !== $result['state'] ) {
			return $this->refusal( $result );
		}
		unset( $result['state'] );
		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Start removing a source, or wake the removal of one that is marked.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_source( $request ) {
		$not_ready = $this->not_ready();
		if ( null !== $not_ready ) {
			return $not_ready;
		}
		$stay   = $request->get_param( 'stay' );
		$stay   = ( is_int( $stay ) || is_string( $stay ) ) && 1 === preg_match( '/^[0-9]{1,9}$/D', (string) $stay ) ? (int) $stay : null;
		$result = $this->service->remove( (int) get_current_user_id(), (string) $request['uuid'], $stay );
		if ( 'ok' !== $result['state'] ) {
			return $this->refusal( $result );
		}
		unset( $result['state'] );
		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * What there is to copy of a source.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_copying( $request ) {
		return $this->copying( $request, 'copying', 200 );
	}

	/**
	 * Start copying the files of a source into the Library.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function start_copying( $request ) {
		return $this->copying( $request, 'copy_files', 202 );
	}

	/**
	 * Stop copying.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function stop_copying( $request ) {
		return $this->copying( $request, 'stop_copying', 200 );
	}

	/**
	 * Run one of the copying rules and answer with what there is to say.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param string          $action  copying, copy_files or stop_copying.
	 * @param int             $status  Status of a success.
	 * @return WP_REST_Response|WP_Error
	 */
	private function copying( $request, string $action, int $status ) {
		$not_ready = $this->not_ready();
		if ( null !== $not_ready ) {
			return $not_ready;
		}
		$result = $this->service->{$action}( (int) get_current_user_id(), (string) $request['uuid'] );
		return 'ok' === $result['state'] ? new WP_REST_Response( $result['copying'], $status ) : $this->refusal( $result );
	}

	/**
	 * The choices a request sends about a file.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string,mixed>
	 */
	private static function choices( $request ): array {
		$choices = array();
		foreach ( Free_Library_Catalogue_File::CHOICES as $choice ) {
			if ( null !== $request[ $choice ] ) {
				$choices[ $choice ] = $request[ $choice ];
			}
		}
		return $choices;
	}

	/**
	 * Answer with a reading.
	 *
	 * @param array<string,mixed> $result Envelope of the import rules.
	 * @param int                 $status HTTP status.
	 * @return WP_REST_Response|WP_Error
	 */
	private function reading( array $result, int $status ) {
		return 'ok' === $result['state'] ? new WP_REST_Response( $result['reading'], $status ) : $this->refusal( $result );
	}

	/**
	 * Answer that something is gone.
	 *
	 * @param array<string,mixed> $result Envelope of the import rules.
	 * @return WP_REST_Response|WP_Error
	 */
	private function deleted( array $result ) {
		return 'ok' === $result['state'] ? new WP_REST_Response( array( 'deleted' => true ), 200 ) : $this->refusal( $result );
	}

	/**
	 * Build the answer of GET sources. Without ready tables it has empty lists.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	private function overview() {
		$setup   = $this->service->setup()['setup'];
		$roots   = array();
		$refused = array();
		$sources = array();
		$without = 0;
		if ( 'ready' === $setup ) {
			$configured = $this->service->roots();
			$listed     = $this->service->sources();
			if ( 'ok' !== $listed['state'] ) {
				return $this->refusal( $listed );
			}
			$roots   = $configured['roots'];
			$refused = $configured['refused'];
			$sources = $listed['sources'];
			$without = $listed['without_source'];
		}
		$data = array(
			'setup'          => $setup,
			'can_add'        => current_user_can( 'manage_options' ),
			'roots'          => $roots,
			'refused'        => $refused,
			'sources'        => $sources,
			'without_source' => $without,
			'connect'        => $this->connections->readiness(),
		);
		if ( current_user_can( 'manage_options' ) && Free_Library_Own_Works::are_kept() ) {
			$data['owners'] = self::owners();
		}
		return new WP_REST_Response( $data, 200 );
	}

	/**
	 * Accounts that may own a source: those whose roles include edit_posts, by name.
	 *
	 * @return list<array{id:int,name:string}>
	 */
	private static function owners(): array {
		$roles = function_exists( 'wp_roles' ) ? wp_roles() : null;
		$slugs = array();
		if ( is_object( $roles ) ) {
			foreach ( $roles->roles as $slug => $role ) {
				if ( ! empty( $role['capabilities']['edit_posts'] ) ) {
					$slugs[] = (string) $slug;
				}
			}
		}
		if ( array() === $slugs || ! function_exists( 'get_users' ) ) {
			return array();
		}
		$users = get_users(
			array(
				'role__in' => $slugs,
				'orderby'  => 'display_name',
				'order'    => 'ASC',
				'number'   => 100,
			)
		);
		$list  = array();
		foreach ( (array) $users as $user ) {
			$id = (int) ( $user->ID ?? 0 );
			if ( $id > 0 && Free_Library_Source_Owners::may_own( $id ) ) {
				$list[] = array(
					'id'   => $id,
					'name' => (string) ( $user->display_name ?? '' ),
				);
			}
		}
		return $list;
	}

	/**
	 * An owner from a request: 0 when left out, or null when it is not a whole number.
	 *
	 * @param mixed $value Raw parameter.
	 */
	private static function owner_number( $value ): ?int {
		if ( null === $value ) {
			return 0;
		}
		if ( is_int( $value ) && $value >= 0 ) {
			return $value;
		}
		return is_string( $value ) && 1 === preg_match( '/^[0-9]{1,9}$/D', $value ) ? (int) $value : null;
	}

	/**
	 * Refuse work that needs the source tables while they are not ready.
	 *
	 * @return WP_Error|null
	 */
	private function not_ready(): ?WP_Error {
		return 'ready' === $this->service->setup()['setup'] ? null : $this->refusal( array( 'code' => 'not_ready' ) );
	}

	/**
	 * Turn a service error into a sentence that says what to do.
	 *
	 * @param array<string,mixed> $result Service error.
	 * @return WP_Error
	 */
	private function refusal( array $result ): WP_Error {
		$code    = (string) $result['code'];
		$reason  = $result['reason'] ?? '';
		$status  = 503;
		$message = __( 'The sources could not be read or changed just now. Try again in a moment; if it goes on, check the server’s error log.', 'free-library' );
		switch ( $code ) {
			case 'invalid_request':
				$status  = 400;
				$message = 'import' === $reason
					? __( 'The import could not be started as sent. Give it a name, and if that does not help, upload the file again.', 'free-library' )
					: __( 'The request is incomplete or malformed. Choose a folder and give it a name.', 'free-library' );
				break;
			case 'confirmation_required':
				$status  = 400;
				$message = __( 'Confirm that the source tables should be created.', 'free-library' );
				break;
			case 'create_failed':
				if ( 'invalid_command' === $reason ) {
					$status  = 400;
					$message = __( 'The name cannot be used. Give a shorter, plain one.', 'free-library' );
				}
				break;
			case 'file_missing':
				$status  = 400;
				$message = __( 'No file arrived. Choose it again; if that does not help, it may be larger than this server accepts.', 'free-library' );
				break;
			case 'file_too_large':
				$status  = 413;
				$message = __( 'The file is larger than 10 MB, or than this server accepts. Split it into smaller files.', 'free-library' );
				break;
			case 'file_unreadable':
				$status  = 500;
				$message = __( 'The file could not be stored or read on the server. Try again; if it goes on, check the server’s error log.', 'free-library' );
				break;
			case 'no_private_folder':
				$status  = 500;
				$message = __( 'The Library has no private folder to keep the file in while it reads it. Set FREE_LIBRARY_PRIVATE_MEDIA_DIR in wp-config.php to a folder outside the website that PHP can write to.', 'free-library' );
				break;
			case 'spreadsheet_file':
				$status  = 400;
				$message = __( 'This is a spreadsheet file. Save it as CSV and upload that.', 'free-library' );
				break;
			case 'format_unknown':
				$status  = 400;
				$message = __( 'The file could not be read as a list of books. Upload a CSV file that has at least one row.', 'free-library' );
				break;
			case 'no_works':
				$status  = 400;
				$message = __( 'No record has a title. Choose the column with the titles.', 'free-library' );
				break;
			case 'too_many_works':
				$status  = 400;
				$message = __( 'The file has more than 20,000 works. Split it into smaller files.', 'free-library' );
				break;
			case 'upload_gone':
				$status  = 404;
				$message = __( 'The file is no longer on the server. Upload it again.', 'free-library' );
				break;
			case 'upload_empty':
				$status  = 400;
				$message = __( 'The folder has no files that the Library can use, or more than 50,000 of them.', 'free-library' );
				break;
			case 'upload_no_folder':
				$status  = 503;
				$message = __( 'The Library has no private folder on the server that it can write to. Whoever runs the server has to look.', 'free-library' );
				break;
			case 'upload_no_room':
				$status  = 507;
				$message = __( 'There is not enough free space on the server for this folder.', 'free-library' );
				break;
			case 'upload_closed':
				$status  = 409;
				$message = __( 'This upload has ended. Upload the rest as a new folder.', 'free-library' );
				break;
			case 'upload_open':
				$status  = 409;
				$message = __( 'This folder is still being uploaded. Go on with the upload, or use what has arrived.', 'free-library' );
				break;
			case 'upload_name':
				$status  = 400;
				$message = __( 'The Library cannot store a file of this name or format.', 'free-library' );
				break;
			case 'upload_piece':
				$status  = 400;
				$message = __( 'A part of the file did not arrive as it was sent. Try again.', 'free-library' );
				break;
			case 'upload_busy':
				$status  = 409;
				$message = __( 'This file is being uploaded in another window as well.', 'free-library' );
				break;
			case 'upload_in_use':
				$status  = 409;
				$message = __( 'Works in the Library still use files of this folder. Copy its files into the Library first.', 'free-library' );
				break;
			case 'removal_changed':
				$status  = 409;
				$message = __( 'What this source holds has changed. Look at the numbers again.', 'free-library' );
				break;
			case 'copy_no_space':
				$status  = 409;
				$message = __( 'There is not enough free space on the disk for these files. Make room, then try again.', 'free-library' );
				break;
			case 'being_removed':
				$status  = 409;
				$message = __( 'This source is being removed.', 'free-library' );
				break;
			case 'forbidden':
				$status  = 403;
				$message = __( 'You do not have permission to manage sources.', 'free-library' );
				break;
			case 'owner':
				$status  = 400;
				$message = __( 'Only an account that may keep books of its own can own a source.', 'free-library' );
				break;
			case 'owner_fixed':
				$status  = 409;
				$message = __( 'This source already has works, so its owner cannot be changed.', 'free-library' );
				break;
			case 'not_found':
				$status  = 404;
				$message = __( 'This source no longer exists. Reload the page.', 'free-library' );
				break;
			case 'root_unknown':
				$status  = 404;
				$message = __( 'This root is not configured. Reload the page and choose another.', 'free-library' );
				break;
			case 'roots_not_configured':
				$status  = 409;
				$message = __( 'No source roots are configured. Define CARLINA_LIBRARY_SOURCE_ROOTS in wp-config.php first.', 'free-library' );
				break;
			case 'root_refused':
				$status  = 409;
				$message = __( 'The library may not use this root. Correct it in wp-config.php.', 'free-library' );
				break;
			case 'folder_unresolved':
				$status  = 'not_found' === $reason ? 404 : 409;
				$message = __( 'The folder is not reachable. Check that it exists, that the disk is mounted and that the server may read it.', 'free-library' );
				break;
			case 'nextcloud_data':
				$status  = 409;
				$message = __( 'This folder holds Nextcloud’s own data, which can only be read through Nextcloud. Choose another folder.', 'free-library' );
				break;
			case 'overlap':
				$status = 409;
				/* translators: %s: name of the source that is in the way. */
				$message = sprintf( __( 'This folder overlaps the source “%s”. Choose a folder outside it.', 'free-library' ), (string) ( $result['label'] ?? '' ) );
				break;
			case 'holds_uploads':
				$status  = 409;
				$message = __( 'The library keeps its own uploads in this folder, and would find them a second time. Choose a folder outside it.', 'free-library' );
				break;
			case 'whole_drive':
				$status  = 400;
				$message = __( 'Choose a folder of the Drive. The whole of it cannot be a source.', 'free-library' );
				break;
			case 'disabled':
				$status  = 409;
				$message = __( 'This source is paused. Resume it first.', 'free-library' );
				break;
			case 'unsupported_type':
			case 'invalid_configuration':
				$status  = 409;
				$message = __( 'This source is not set up in a way that allows this. Reload the page; if it stays, add the folder again.', 'free-library' );
				break;
			case 'busy':
				$status  = 409;
				$message = __( 'Another change to the sources is under way. Try again in a moment.', 'free-library' );
				break;
			case 'scanning':
				$status  = 409;
				$message = __( 'This source is being scanned. Wait for the scan to finish.', 'free-library' );
				break;
			case 'scan_changed':
				$status  = 409;
				$message = __( 'The source has been scanned since. Reload the page and look again.', 'free-library' );
				break;
			case 'still_scanning':
				$status  = 409;
				$message = __( 'The scan is still running. Cancel it again.', 'free-library' );
				break;
			case 'session_failed':
			case 'update_failed':
			case 'enqueue_failed':
				if ( 'conflict' === $reason || 'stale_generation' === $reason ) {
					$status  = 409;
					$message = __( 'The source changed in the meantime. Reload the page and try again.', 'free-library' );
				}
				break;
			case 'not_ready':
				$message = __( 'The source tables are not ready. Set up sources first.', 'free-library' );
				break;
			case 'setup_failed':
				$message = __( 'The source tables could not be set up. Run “wp free-library source-schema preflight” on the server to see why.', 'free-library' );
				break;
			default:
				$explained = Free_Library_Source_Connections::explain( $code );
				$status    = $explained['status'] ?? $status;
				$message   = $explained['message'] ?? $message;
		}
		return new WP_Error( 'source_' . $code, $message, array( 'status' => $status ) );
	}
}
