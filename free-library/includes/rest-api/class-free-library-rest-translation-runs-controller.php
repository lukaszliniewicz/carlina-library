<?php
/**
 * REST endpoints for passive metadata translation runs.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/../services/class-free-library-translation-run-service.php';

/**
 * Exposes the finite lease-backed translation-run protocol under the Library namespace.
 *
 * @package FreeLibrary
 */
class Free_Library_REST_Translation_Runs_Controller extends WP_REST_Controller {
	/**
	 * REST namespace used by the controller.
	 *
	 * @var string
	 */
	protected $namespace;

	/**
	 * Translation-run service.
	 *
	 * @var Free_Library_Translation_Run_Service
	 */
	protected $service;

	/**
	 * Initialize the REST namespace and run service.
	 */
	public function __construct() {
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();
		$this->service   = new Free_Library_Translation_Run_Service();
	}

	/**
	 * Register the translation-run routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/translation-runs',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'start_run' ),
					'permission_callback' => array( $this, 'translation_runs_permissions_check' ),
					'args'                => array(
						'item_ids'          => array(
							'type'        => 'array',
							'minItems'    => 1,
							'maxItems'    => 200,
							'uniqueItems' => true,
							'items'       => array(
								'type'    => 'integer',
								'minimum' => 1,
							),
						),
						'selector'          => array(
							'type'        => 'object',
							'description' => 'A run selector; see MCP.md.',
						),
						'cursor'            => array(
							'type'    => 'string',
							'maxLength' => 512,
						),
						'pass'              => array(
							'type' => 'string',
							'enum' => array( 'translate', 'check' ),
						),
						'replace_person_version' => array(
							'type'    => 'boolean',
							'default' => false,
						),
						'target_language'   => array(
							'type'      => 'string',
							'required'  => true,
							'minLength' => 2,
							'maxLength' => 35,
						),
						'source_language'   => array(
							'type'      => 'string',
							'minLength' => 2,
							'maxLength' => 35,
						),
						'submit_for_review' => array(
							'type'    => 'boolean',
							'default' => false,
						),
						'ending'            => array(
							'type'    => 'string',
							'enum'    => array( 'draft', 'review', 'publish' ),
							'description' => 'How the run ends. Omitted, it follows submit_for_review: review when true, draft otherwise.',
						),
						'max_units'         => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => Free_Library_Translation_Runs_Schema::LEAN_MAX_UNITS,
							'default' => Free_Library_Translation_Runs_Schema::LEAN_MAX_UNITS,
						),
						'claim'             => array(
							'type'    => 'boolean',
							'default' => true,
						),
						'idempotency_key'   => array(
							'type'      => 'string',
							'required'  => true,
							'minLength' => 8,
							'maxLength' => 64,
							'pattern'   => '^[A-Za-z0-9_-]+$',
						),
					),
				),
			)
		);
		// Register the read-only overview before the run-key route so the
		// literal path is never captured as a run identifier.
		register_rest_route(
			$this->namespace,
			'/translation-runs/overview',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_overview' ),
					'permission_callback' => array( $this, 'translation_runs_permissions_check' ),
					'args'                => array(
						'target_language'        => array(
							'type'      => 'string',
							'required'  => true,
							'minLength' => 2,
							'maxLength' => 35,
						),
						'source_language'        => array(
							'type'      => 'string',
							'minLength' => 2,
							'maxLength' => 35,
						),
						'selector'               => array(
							'type'        => 'object',
							'description' => 'A run selector; see MCP.md.',
						),
						'replace_person_version' => array(
							'type'    => 'boolean',
							'default' => false,
						),
						'pass'                   => array(
							'type' => 'string',
							'enum' => array( 'translate', 'check' ),
						),
					),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/translation-runs/list',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_runs' ),
					'permission_callback' => array( $this, 'translation_runs_permissions_check' ),
					'args'                => array(
						'page'     => array(
							'type'    => 'integer',
							'minimum' => 1,
							'default' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 50,
							'default' => 20,
						),
						'all'      => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/translation-runs/(?P<run>[A-Za-z0-9-]+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_run' ),
					'permission_callback' => array( $this, 'translation_runs_permissions_check' ),
					'args'                => array(
						'run'    => array(
							'type'     => 'string',
							'required' => true,
							'pattern'  => '^[A-Za-z0-9-]+$',
						),
						'detail' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/translation-runs/(?P<run>[A-Za-z0-9-]+)/claim',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'claim_batch' ),
					'permission_callback' => array( $this, 'translation_runs_permissions_check' ),
					'args'                => array(
						'run'                 => array(
							'type'     => 'string',
							'required' => true,
							'pattern'  => '^[A-Za-z0-9-]+$',
						),
						'known_manifest_hash' => array(
							'type'    => 'string',
							'pattern' => '^[a-f0-9]{64}$',
						),
						'worker'              => array(
							'type'      => 'string',
							'minLength' => 1,
							'maxLength' => 80,
							'pattern'   => '^[A-Za-z0-9][A-Za-z0-9 ._:/()+-]{0,79}$',
						),
					),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/translation-runs/(?P<run>[A-Za-z0-9-]+)/batches/(?P<batch>[\d]+)/packet',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'get_batch' ),
					'permission_callback' => array( $this, 'translation_runs_permissions_check' ),
					'args'                => array(
						'run'         => array(
							'type'     => 'string',
							'required' => true,
							'pattern'  => '^[A-Za-z0-9-]+$',
						),
						'batch'       => array(
							'type'     => 'integer',
							'required' => true,
							'minimum'  => 1,
						),
						'lease_token'         => array(
							'type'     => 'string',
							'required' => true,
							'pattern'  => '^[a-f0-9]{64}$',
						),
						'known_manifest_hash' => array(
							'type'    => 'string',
							'pattern' => '^[a-f0-9]{64}$',
						),
					),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/translation-runs/(?P<run>[A-Za-z0-9-]+)/batches/(?P<batch>[\d]+)/renew',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'renew_batch' ),
					'permission_callback' => array( $this, 'translation_runs_permissions_check' ),
					'args'                => array(
						'run'         => array(
							'type'     => 'string',
							'required' => true,
							'pattern'  => '^[A-Za-z0-9-]+$',
						),
						'batch'       => array(
							'type'     => 'integer',
							'required' => true,
							'minimum'  => 1,
						),
						'lease_token' => array(
							'type'     => 'string',
							'required' => true,
							'pattern'  => '^[a-f0-9]{64}$',
						),
					),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/translation-runs/(?P<run>[A-Za-z0-9-]+)/batches/(?P<batch>[\d]+)/release',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'release_batch' ),
					'permission_callback' => array( $this, 'translation_runs_permissions_check' ),
					'args'                => array(
						'run'         => array(
							'type'     => 'string',
							'required' => true,
							'pattern'  => '^[A-Za-z0-9-]+$',
						),
						'batch'       => array(
							'type'     => 'integer',
							'required' => true,
							'minimum'  => 1,
						),
						'lease_token' => array(
							'type'     => 'string',
							'required' => true,
							'pattern'  => '^[a-f0-9]{64}$',
						),
					),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/translation-runs/(?P<run>[A-Za-z0-9-]+)/batches/(?P<batch>[\d]+)/submit',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'submit_batch' ),
					'permission_callback' => array( $this, 'translation_runs_permissions_check' ),
					'args'                => array(
						'run'         => array(
							'type'     => 'string',
							'required' => true,
							'pattern'  => '^[A-Za-z0-9-]+$',
						),
						'batch'       => array(
							'type'     => 'integer',
							'required' => true,
							'minimum'  => 1,
						),
						'lease_token' => array(
							'type'     => 'string',
							'required' => true,
							'pattern'  => '^[a-f0-9]{64}$',
						),
						'result'      => array(
							'type'     => 'object',
							'required' => true,
						),
						'claim_next'  => array(
							'type'    => 'boolean',
							'default' => true,
						),
						'worker'      => array(
							'type'      => 'string',
							'minLength' => 1,
							'maxLength' => 80,
							'pattern'   => '^[A-Za-z0-9][A-Za-z0-9 ._:/()+-]{0,79}$',
						),
					),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/translation-runs/(?P<run>[A-Za-z0-9-]+)/cancel',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'cancel_run' ),
					'permission_callback' => array( $this, 'translation_runs_permissions_check' ),
					'args'                => array(
						'run' => array(
							'type'     => 'string',
							'required' => true,
							'pattern'  => '^[A-Za-z0-9-]+$',
						),
					),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/translation-runs/(?P<run>[A-Za-z0-9-]+)/delete',
			array(
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_run' ),
					'permission_callback' => array( $this, 'translation_runs_permissions_check' ),
					'args'                => array(
						'run' => array(
							'type'     => 'string',
							'required' => true,
							'pattern'  => '^[A-Za-z0-9-]+$',
						),
					),
				),
			)
		);
	}

	/**
	 * Map one registered run route to the operation it executes.
	 *
	 * @param string $route Requested route.
	 * @return string Operation name; the collection route starts a run.
	 */
	public static function action_for_route( string $route ): string {
		foreach ( array(
			'/overview$'                        => 'overview',
			'/translation-runs/list$'           => 'list',
			'/claim$'                           => 'claim',
			'/packet$'                          => 'get_batch',
			'/renew$'                           => 'renew',
			'/release$'                         => 'release',
			'/submit$'                          => 'submit',
			'/cancel$'                          => 'cancel',
			'/delete$'                          => 'delete',
			'/translation-runs/[A-Za-z0-9-]+$'  => 'status',
		) as $pattern => $candidate ) {
			if ( 1 === preg_match( '#' . $pattern . '#', $route ) ) {
				return $candidate;
			}
		}
		return 'start';
	}

	/**
	 * Publish the exact permitted request fields for each run handler.
	 *
	 * The handlers themselves consume these lists, so the strict unknown-field
	 * filter and this census can never drift apart.
	 *
	 * @return array<string,list<string>> Handler => permitted fields.
	 */
	public static function handler_fields(): array {
		return array(
			'start'     => array( 'item_ids', 'target_language', 'source_language', 'submit_for_review', 'ending', 'selector', 'cursor', 'pass', 'replace_person_version', 'max_units', 'claim', 'idempotency_key' ),
			'overview'  => array( 'target_language', 'source_language', 'selector', 'replace_person_version', 'pass' ),
			'list'      => array( 'page', 'per_page', 'all' ),
			'status'    => array( 'run', 'detail' ),
			'claim'     => array( 'run', 'known_manifest_hash', 'worker' ),
			'packet'    => array( 'run', 'batch', 'lease_token', 'known_manifest_hash' ),
			'renew'     => array( 'run', 'batch', 'lease_token' ),
			'release'   => array( 'run', 'batch', 'lease_token' ),
			'submit'    => array( 'run', 'batch', 'lease_token', 'result', 'claim_next', 'worker' ),
			'cancel'    => array( 'run' ),
			'delete'    => array( 'run' ),
		);
	}

	/**
	 * Require the existing localization write gate plus the run opt-in and readiness.
	 *
	 * @param WP_REST_Request $request Request under evaluation.
	 * @return bool|WP_Error Permission decision or a finite refusal.
	 */
	public function translation_runs_permissions_check( $request ) {
		if ( ! function_exists( 'free_library_localization_migration_ready' ) || ! free_library_localization_migration_ready() ) {
			return Free_Library_Translation_Runs_Schema::not_ready_error();
		}
		if ( ! function_exists( 'free_library_localization_feature_enabled' ) || ! free_library_localization_feature_enabled() ) {
			return new WP_Error( 'free_library_feature_disabled', __( 'Library localization is not enabled.', 'free-library' ), array( 'status' => 503 ) );
		}
		if ( ! function_exists( 'free_library_translation_runs_feature_enabled' ) || ! free_library_translation_runs_feature_enabled() ) {
			return new WP_Error( 'translation_runs_disabled', __( 'Passive translation runs are not enabled.', 'free-library' ), array( 'status' => 403 ) );
		}
		if ( ! Free_Library_Translation_Runs_Schema::contract_ready() ) {
			return Free_Library_Translation_Runs_Schema::not_ready_error( __( 'The passive translation contract revision is unavailable.', 'free-library' ) );
		}
		if ( ! Free_Library_Translation_Runs_Schema::ready() ) {
			return Free_Library_Translation_Runs_Schema::not_ready_error();
		}
		$actor = get_current_user_id();
		if ( $actor < 1 ) {
			return false;
		}
		$action    = self::action_for_route( (string) $request->get_route() );
		$preflight = $this->service->preflight( $action, $request->get_params(), $actor );
		return is_wp_error( $preflight ) ? $preflight : true;
	}

	/**
	 * Start one run.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error Run status or a finite failure.
	 */
	public function start_run( $request ) {
		$params = $this->strict_params( $request, self::handler_fields()['start'] );
		if ( is_wp_error( $params ) ) {
			return $params;
		}
		$args = array(
			'item_ids'          => $params['item_ids'] ?? null,
			'target_language'   => $params['target_language'],
			'submit_for_review' => $params['submit_for_review'] ?? false,
			'idempotency_key'   => $params['idempotency_key'],
		);
		if ( array_key_exists( 'source_language', $params ) ) {
			$args['source_language'] = $params['source_language'];
		}
		if ( array_key_exists( 'ending', $params ) ) {
			$args['ending'] = $params['ending'];
		}
		foreach ( array( 'selector', 'cursor', 'pass' ) as $field ) {
			if ( array_key_exists( $field, $params ) ) {
				$args[ $field ] = $params[ $field ];
			}
		}
		$args['replace_person_version'] = $params['replace_person_version'] ?? false;
		if ( array_key_exists( 'max_units', $params ) ) {
			$args['max_units'] = (int) $params['max_units'];
		}
		if ( array_key_exists( 'claim', $params ) ) {
			$args['claim'] = $params['claim'];
		}
		return $this->reply( $this->service->execute( 'start', $args, get_current_user_id() ) );
	}

	/**
	 * Return one run's compact status.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error Run status or a finite failure.
	 */
	public function get_run( $request ) {
		$params = $this->strict_params( $request, self::handler_fields()['status'] );
		if ( is_wp_error( $params ) ) {
			return $params;
		}
		return $this->reply(
			$this->service->execute(
				'status',
				array(
					'run'    => $params['run'],
					'detail' => $params['detail'] ?? false,
				),
				get_current_user_id()
			)
		);
	}

	/**
	 * Count eligible items and their localization states for one target.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error Overview or a finite failure.
	 */
	public function get_overview( $request ) {
		$params = $this->strict_params( $request, self::handler_fields()['overview'] );
		if ( is_wp_error( $params ) ) {
			return $params;
		}
		$args = array( 'target_language' => $params['target_language'] );
		foreach ( array( 'source_language', 'selector', 'pass' ) as $field ) {
			if ( array_key_exists( $field, $params ) ) {
				$args[ $field ] = $params[ $field ];
			}
		}
		$args['replace_person_version'] = $params['replace_person_version'] ?? false;
		return $this->reply( $this->service->execute( 'overview', $args, get_current_user_id() ) );
	}

	/**
	 * List the caller's runs.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error List or a finite failure.
	 */
	public function list_runs( $request ) {
		$params = $this->strict_params( $request, self::handler_fields()['list'] );
		if ( is_wp_error( $params ) ) {
			return $params;
		}
		return $this->reply(
			$this->service->execute(
				'list',
				array(
					'page'     => (int) ( $params['page'] ?? 1 ),
					'per_page' => (int) ( $params['per_page'] ?? 20 ),
					'all'      => $params['all'] ?? false,
				),
				get_current_user_id()
			)
		);
	}

	/**
	 * Claim the next eligible batch.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error Lease and packet or a finite failure.
	 */
	public function claim_batch( $request ) {
		$params = $this->strict_params( $request, self::handler_fields()['claim'] );
		if ( is_wp_error( $params ) ) {
			return $params;
		}
		$args = array( 'run' => $params['run'] );
		if ( array_key_exists( 'known_manifest_hash', $params ) ) {
			$args['known_manifest_hash'] = $params['known_manifest_hash'];
		}
		if ( array_key_exists( 'worker', $params ) ) {
			$args['worker'] = $params['worker'];
		}
		return $this->reply( $this->service->execute( 'claim', $args, get_current_user_id() ) );
	}

	/**
	 * Hydrate the leased batch packet.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error Packet or a finite failure.
	 */
	public function get_batch( $request ) {
		$params = $this->strict_params( $request, self::handler_fields()['packet'] );
		if ( is_wp_error( $params ) ) {
			return $params;
		}
		$args = array(
			'run'         => $params['run'],
			'batch'       => (int) $params['batch'],
			'lease_token' => $params['lease_token'],
		);
		if ( array_key_exists( 'known_manifest_hash', $params ) ) {
			$args['known_manifest_hash'] = $params['known_manifest_hash'];
		}
		return $this->reply( $this->service->execute( 'get_batch', $args, get_current_user_id() ) );
	}

	/**
	 * Renew one batch lease.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error Renewal reply or a finite failure.
	 */
	public function renew_batch( $request ) {
		$params = $this->strict_params( $request, self::handler_fields()['renew'] );
		if ( is_wp_error( $params ) ) {
			return $params;
		}
		return $this->reply(
			$this->service->execute(
				'renew',
				array(
					'run'         => $params['run'],
					'batch'       => (int) $params['batch'],
					'lease_token' => $params['lease_token'],
				),
				get_current_user_id()
			)
		);
	}

	/**
	 * Release one batch lease.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error Release reply or a finite failure.
	 */
	public function release_batch( $request ) {
		$params = $this->strict_params( $request, self::handler_fields()['release'] );
		if ( is_wp_error( $params ) ) {
			return $params;
		}
		return $this->reply(
			$this->service->execute(
				'release',
				array(
					'run'         => $params['run'],
					'batch'       => (int) $params['batch'],
					'lease_token' => $params['lease_token'],
				),
				get_current_user_id()
			)
		);
	}

	/**
	 * Submit one translated batch.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error Submission reply or a finite failure.
	 */
	public function submit_batch( $request ) {
		$params = $this->strict_params( $request, self::handler_fields()['submit'] );
		if ( is_wp_error( $params ) ) {
			return $params;
		}
		$args = array(
			'run'         => $params['run'],
			'batch'       => (int) $params['batch'],
			'lease_token' => $params['lease_token'],
			'result'      => $params['result'],
			'claim_next'  => $params['claim_next'] ?? true,
		);
		if ( array_key_exists( 'worker', $params ) ) {
			$args['worker'] = $params['worker'];
		}
		return $this->reply( $this->service->execute( 'submit', $args, get_current_user_id() ) );
	}

	/**
	 * Cancel one run.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error Run status or a finite failure.
	 */
	public function cancel_run( $request ) {
		$params = $this->strict_params( $request, self::handler_fields()['cancel'] );
		if ( is_wp_error( $params ) ) {
			return $params;
		}
		return $this->reply( $this->service->execute( 'cancel', array( 'run' => $params['run'] ), get_current_user_id() ) );
	}

	/**
	 * Delete one finished run's journal rows.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error Deletion reply or a finite failure.
	 */
	public function delete_run( $request ) {
		$params = $this->strict_params( $request, self::handler_fields()['delete'] );
		if ( is_wp_error( $params ) ) {
			return $params;
		}
		return $this->reply( $this->service->execute( 'delete', array( 'run' => $params['run'] ), get_current_user_id() ) );
	}

	/**
	 * Reject unknown request fields while ignoring WordPress reserved parameters.
	 *
	 * @param array<string,mixed> $params  Raw request parameters.
	 * @param list<string>        $allowed Allowed operation fields.
	 * @return array<string,mixed>|WP_Error Filtered parameters or an invalid-argument error.
	 */
	public static function filter_request_params( array $params, array $allowed ) {
		$reserved = array( 'rest_route', '_wpnonce', '_locale', '_fields', '_envelope', '_method', '_embed', '_jsonp' );
		$unknown  = array_diff( array_keys( $params ), array_merge( $allowed, $reserved ) );
		if ( array() !== $unknown ) {
			return new WP_Error( 'translation_unknown_parameter', __( 'Unknown translation-run parameter.', 'free-library' ), array( 'status' => 400 ) );
		}
		foreach ( $reserved as $key ) {
			unset( $params[ $key ] );
		}
		return $params;
	}

	/**
	 * Reject unknown request fields before the service sees them.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param list<string>    $allowed Allowed field names.
	 * @return array<string,mixed>|WP_Error Request parameters or an invalid-argument error.
	 */
	private function strict_params( $request, array $allowed ) {
		return self::filter_request_params( $request->get_params(), $allowed );
	}

	/**
	 * Wrap one service reply with private response headers.
	 *
	 * @param array<string,mixed>|WP_Error $result Service reply.
	 * @return WP_REST_Response|WP_Error REST response or the original error.
	 */
	private function reply( $result ) {
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$response = new WP_REST_Response( $result, 200 );
		$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
		$response->header( 'Vary', 'Authorization, Cookie' );
		return $response;
	}
}
