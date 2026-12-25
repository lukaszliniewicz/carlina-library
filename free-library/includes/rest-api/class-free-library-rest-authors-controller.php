<?php
/**
 * REST API endpoints for Library author operations.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-author-response-projection.php';

if ( ! class_exists( 'Free_Library_Author_Identifiers' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-author-identifiers.php';
}
if ( ! class_exists( 'Free_Library_Author_Addresses' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-author-addresses.php';
}

if ( ! class_exists( 'Free_Library_Directory_Adapter' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-directory-adapter.php';
}
if ( ! class_exists( 'Free_Library_Creator_Presentation_Adapter' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-creator-presentation-adapter.php';
}
if ( ! class_exists( 'Free_Library_Author_Page_Rule' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-author-page-rule.php';
}
if ( ! class_exists( 'Free_Library_Policy_Service' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-policy-service.php';
}
if ( ! class_exists( 'Free_Library_LMS_Author_Identity_Adapter' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-lms-author-identity-adapter.php';
}

if ( ! class_exists( 'Free_Library_TOC_Author_Reference_Guard' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-toc-author-reference-guard.php';
}


/**
 * Registers REST routes for Library author operations.
 *
 * @phpstan-type AuthorProfileReadFields array{
 *     id: int,
 *     slug: string,
 *     name: string,
 *     author_type: string,
 *     entity_type: string,
 *     bio: string,
 *     photo_path: string,
 *     og_photo_path: string,
 *     honorific_prefix: string,
 *     first_name: string,
 *     middle_name: string,
 *     last_name_prefix: string,
 *     last_name: string,
 *     honorific_suffix: string,
 *     date_of_birth: string,
 *     date_of_death: string,
 *     network_user_id: int,
 *     is_structured: bool,
 *     override_bio: bool,
 *     override_photo: bool
 * }
 * @phpstan-type AuthorReadContext array{driver:object,principal_id:int,is_editor:bool}
 */
class Free_Library_REST_Authors_Controller {
	/**
	 * REST namespace supplied by the REST API component.
	 *
	 * @var mixed
	 */
	protected $namespace;

	/**
	 * REST route base for author endpoints.
	 *
	 * @var string
	 */
	protected $rest_base = 'authors';

	/**
	 * Initializes this controller's REST namespace.
	 */
	public function __construct() {
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();
	}

	/**
	 * Registers REST routes for author operations.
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
					'callback'            => array( $this, 'get_authors' ),
					'permission_callback' => '__return_true',
					'args'                => array(
						'search'        => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'is_structured' => array(
							'type' => 'boolean',
						),
						// Editors only; ignored for everybody else.
						'certainty'     => array(
							'type' => 'string',
							'enum' => Free_Library_Author_Identifiers::CERTAINTIES,
						),
						'context'       => array(
							'type'    => 'string',
							'enum'    => array( 'view', 'directory' ),
							'default' => 'view',
						),
						'page'          => array(
							'type'              => 'integer',
							'default'           => 1,
							'minimum'           => 1,
							'sanitize_callback' => 'absint',
						),
						'per_page'      => array(
							'type'              => 'integer',
							'default'           => 100,
							'minimum'           => 1,
							'maximum'           => 500,
							'sanitize_callback' => 'absint',
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_author' ),
					'permission_callback' => array( $this, 'check_editor_admin_caps' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/merge',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'merge_authors' ),
					'permission_callback' => array( $this, 'check_editor_admin_caps' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/ensure-network-user/(?P<user_id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'ensure_network_user_author' ),
					'permission_callback' => array( $this, 'check_network_author_identity_permission' ),
					'args'                => array(
						'user_id'   => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'required'    => true,
							'description' => __( 'Canonical WordPress/Network user ID.', 'free-library' ),
						),
						'course_id' => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'default'     => 0,
							'description' => __( 'Optional LMS course context. Zero denotes new-course/global authority.', 'free-library' ),
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<slug>[^/]+)/aliases',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'add_author_alias' ),
					'permission_callback' => array( $this, 'check_editor_admin_caps' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<slug>[^/]+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_author' ),
					'permission_callback' => '__return_true',
					'args'                => array(
						'slug' => array(
							'description' => __( 'The slug for the author.', 'free-library' ),
							'type'        => 'string',
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_author' ),
					'permission_callback' => array( $this, 'check_editor_admin_caps' ),
					'args'                => array(
						'slug' => array(
							'description' => __( 'The slug for the author.', 'free-library' ),
							'type'        => 'string',
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_author' ),
					'permission_callback' => array( $this, 'check_editor_admin_caps' ),
					'args'                => array(
						'slug' => array(
							'description' => __( 'The slug for the author.', 'free-library' ),
							'type'        => 'string',
						),
					),
				),
			)
		);
	}

	/**
	 * Merge multiple authors into one primary author.
	 *
	 * @param WP_REST_Request $request Request containing the primary and merged author IDs.
	 * @return WP_REST_Response|WP_Error Merge result or an error.
	 * @throws RuntimeException When a pre-transaction dependency or failure reporter raises a runtime failure.
	 */
	public function merge_authors( $request ) {
		$permission = $this->require_callback_permission();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$wpdb   = $GLOBALS['wpdb'] ?? null;
		$params = $request->get_params();

		$merge_request_ids = $this->author_merge_request_ids( $params );

		if ( null === $merge_request_ids ) {
			return new WP_Error( 'invalid_params', __( 'Invalid merge parameters.', 'free-library' ), array( 'status' => 400 ) );
		}
		$make_pseudonyms = false;
		$pseudonym_flag  = $params['make_pseudonyms'] ?? null;
		if ( null !== $pseudonym_flag ) {
			if ( ! is_bool( $pseudonym_flag ) && ! is_string( $pseudonym_flag ) && ! is_int( $pseudonym_flag ) ) {
				return new WP_Error( 'invalid_params', __( 'Invalid merge parameters.', 'free-library' ), array( 'status' => 400 ) );
			}
			$make_pseudonyms = $this->author_boolean_value( $pseudonym_flag );
		}
		$primary_author_id = $merge_request_ids['primary_id'];
		$ids_to_merge      = $merge_request_ids['merge_ids'];

		$db_manager    = Free_Library_Database::instance();
		$authors_table = $db_manager->get_table_name( 'authors' );
		$rel_table     = $db_manager->get_table_name( 'item_author_relationships' );
		$aliases_table = $db_manager->get_table_name( 'author_aliases' );

		if ( ! $this->begin_author_transaction( $wpdb ) ) {
			return new WP_Error( 'author_merge_failed', __( 'The author merge transaction could not be started.', 'free-library' ), array( 'status' => 500 ) );
		}

		$transaction_open = true;
		try {
			$all_ids        = array_merge( array( $primary_author_id ), $ids_to_merge );
			$sql            = $this->author_sync_db( $wpdb, 'prepare', array_merge( array( $authors_table ), $all_ids ), 'SELECT * FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $all_ids ), '%d' ) ) . ') ORDER BY id ASC FOR UPDATE' );
			$locked_authors = is_string( $sql ) ? $this->author_sync_db( $wpdb, 'rows', array( $sql ) ) : false;
			if ( ! is_array( $locked_authors ) ) {
				throw new RuntimeException( 'author_lookup_failed' );
			}
			$authors_by_id = array();
			foreach ( $locked_authors as $locked_author ) {
				$values = get_object_vars( $locked_author );
				$id     = $this->author_list_nonnegative_total( $values['id'] ?? null );
				if ( null === $id || $id < 1 || ! in_array( $id, $all_ids, true ) || isset( $authors_by_id[ $id ] ) ) {
					throw new RuntimeException( 'author_lookup_failed' );
				}
				$authors_by_id[ $id ] = $locked_author;
			}
			if ( ! isset( $authors_by_id[ $primary_author_id ] ) ) {
				throw new RuntimeException( 'primary_author_not_found' );
			}
			if ( count( $locked_authors ) !== count( $all_ids ) ) {
				throw new RuntimeException( 'author_set_changed' );
			}
			$primary_author = $authors_by_id[ $primary_author_id ] ?? null;
			if ( ! $primary_author ) {
				throw new RuntimeException( 'primary_author_not_found' );
			}

			$primary_network_user_id = (int) ( $primary_author->network_user_id ?? 0 );
			$source_network_ids      = array();
			foreach ( $ids_to_merge as $source_id ) {
				$source_network_id = (int) ( $authors_by_id[ $source_id ]->network_user_id ?? 0 );
				if ( $source_network_id > 0 ) {
					$source_network_ids[ $source_network_id ] = true;
				}
			}
			if ( ! empty( $source_network_ids ) ) {
				if ( $primary_network_user_id > 0 ) {
					foreach ( array_keys( $source_network_ids ) as $source_network_id ) {
						if ( (int) $source_network_id !== $primary_network_user_id ) {
							throw new RuntimeException( 'author_merge_network_identity_conflict' );
						}
					}
				} else {
					if ( 1 !== count( $source_network_ids ) ) {
						throw new RuntimeException( 'author_merge_network_identity_conflict' );
					}
					$adopt_network_user_id = (int) array_key_first( $source_network_ids );
					$network_updated       = $wpdb->update(
						$authors_table,
						array( 'network_user_id' => $adopt_network_user_id ),
						array( 'id' => $primary_author_id ),
						array( '%d' ),
						array( '%d' )
					);
					if ( ! is_int( $network_updated ) || $network_updated < 0 || ! $this->author_profile_driver_is_current( $wpdb ) ) {
						throw new RuntimeException( 'author_merge_network_update_failed' );
					}
					$primary_author->network_user_id = $adopt_network_user_id;
				}
			}

			// Retained canonical JSON remains authoritative when its index is incomplete.
			if ( ! $this->author_profile_driver_is_current( $wpdb ) ) {
				throw new RuntimeException( 'author_lookup_failed' );
			}
			$toc_references = ( new Free_Library_TOC_Author_Reference_Guard() )->has_references( $ids_to_merge );
			if ( ! $this->author_transaction_is_current( $wpdb ) || is_wp_error( $toc_references ) ) {
				throw new RuntimeException( 'toc_reference_probe_failed' );
			}
			if ( $toc_references ) {
				throw new RuntimeException( 'author_merge_toc_references' );
			}

			$external_preview = apply_filters( 'free_library_author_merge_preview', array(), $primary_author_id, $ids_to_merge );
			if ( ! $this->author_transaction_is_current( $wpdb ) ) {
				throw new RuntimeException( 'external_reference_failed' );
			}
			$external_result = apply_filters(
				'free_library_author_merge_references',
				true,
				$primary_author_id,
				$ids_to_merge,
				$make_pseudonyms
			);
			if ( ! $this->author_transaction_is_current( $wpdb ) || is_wp_error( $external_result ) || false === $external_result ) {
				throw new RuntimeException( 'external_reference_failed' );
			}

			foreach ( $ids_to_merge as $source_id ) {
				$author = $authors_by_id[ $source_id ];

				if ( $make_pseudonyms ) {
					$sql = $this->author_sync_db( $wpdb, 'prepare', array( $rel_table, $primary_author_id, $author->name, $author->id ), "UPDATE IGNORE %i SET author_id = %d, display_name = COALESCE(NULLIF(display_name, ''), %s) WHERE author_id = %d" );
				} else {
					// A printed credit that only repeats the source author's name
					// moves with the merge; a deliberate different credit stays.
					$sql = $this->author_sync_db( $wpdb, 'prepare', array( $rel_table, $primary_author_id, $author->name, $author->id ), "UPDATE IGNORE %i SET author_id = %d, display_name = NULLIF(NULLIF(display_name, ''), %s) WHERE author_id = %d" );
				}
				$relationships_updated = is_string( $sql ) ? $this->author_sync_db( $wpdb, 'write', array( $sql ) ) : false;
				if ( false === $relationships_updated || ! $this->author_profile_driver_is_current( $wpdb ) ) {
					throw new RuntimeException( 'author_relationship_update_failed' );
				}

				$deleted = $wpdb->delete( $rel_table, array( 'author_id' => $author->id ), array( '%d' ) );
				if ( ! is_int( $deleted ) || $deleted < 0 || ! $this->author_profile_driver_is_current( $wpdb ) ) {
					throw new RuntimeException( 'author_relationship_cleanup_failed' );
				}
				$updated = $wpdb->update( $aliases_table, array( 'author_id' => $primary_author_id ), array( 'author_id' => $author->id ), array( '%d' ), array( '%d' ) );
				if ( ! is_int( $updated ) || $updated < 0 || ! $this->author_profile_driver_is_current( $wpdb ) ) {
					throw new RuntimeException( 'author_alias_update_failed' );
				}

				if ( $make_pseudonyms ) {
					$sql     = $this->author_sync_db( $wpdb, 'prepare', array( $aliases_table, $primary_author_id, $author->name ), 'SELECT id FROM %i WHERE author_id = %d AND alias_name = %s LIMIT 1' );
					$aliases = is_string( $sql ) ? $this->author_sync_db( $wpdb, 'rows', array( $sql ) ) : false;
					if ( ! is_array( $aliases ) || count( $aliases ) > 1 ) {
						throw new RuntimeException( 'author_alias_lookup_failed' );
					}
					if ( 1 === count( $aliases ) ) {
						$values   = get_object_vars( $aliases[0] );
						$alias_id = $this->author_list_nonnegative_total( $values['id'] ?? null );
						if ( null === $alias_id || $alias_id < 1 ) {
							throw new RuntimeException( 'author_alias_lookup_failed' );
						}
					} else {
						$alias_inserted = $wpdb->insert(
							$aliases_table,
							array(
								'author_id'  => $primary_author_id,
								'alias_name' => $author->name,
								'type'       => 'pseudonym',
							)
						);
						if ( 1 !== $alias_inserted || ! $this->author_profile_driver_is_current( $wpdb ) ) {
							throw new RuntimeException( 'author_alias_insert_failed' );
						}
					}
				}

				if ( ! $this->author_profile_driver_is_current( $wpdb ) || 1 !== $wpdb->delete( $authors_table, array( 'id' => $author->id ), array( '%d' ) ) || ! $this->author_profile_driver_is_current( $wpdb ) ) {
					throw new RuntimeException( 'author_delete_failed' );
				}
			}

			$synced = $this->sync_item_author_strings( $wpdb, $primary_author_id );
			if ( ! $this->author_profile_driver_is_current( $wpdb ) || is_wp_error( $synced ) ) {
				throw new RuntimeException( 'author_string_sync_failed' );
			}
			if ( ! $this->commit_author_transaction( $wpdb ) ) {
				throw new RuntimeException( 'author_merge_commit_failed' );
			}
			$transaction_open = false;
			if ( ! $this->complete_author_cache( $wpdb ) ) {
				throw new RuntimeException( 'author_merge_completion_failed' );
			}
			do_action( 'free_library_authors_merged', $primary_author_id, array_map( 'intval', $ids_to_merge ) );
			if ( ! $this->author_profile_driver_is_current( $wpdb ) ) {
				throw new RuntimeException( 'author_merge_commit_failed' );
			}

			return new WP_REST_Response(
				array(
					'message'             => __( 'Authors merged successfully.', 'free-library' ),
					'primary_author'      => (object) Free_Library_Author_Response_Projection::record( (array) $primary_author ),
					'external_references' => $external_preview,
				),
				200
			);

		} catch ( Throwable $e ) {
			if ( ! $transaction_open ) {
				return new WP_Error(
					'author_merge_completion_incomplete',
					__( 'The authors were merged, but final processing could not be confirmed.', 'free-library' ),
					array(
						'status'            => 500,
						'authors_merged'    => true,
						'primary_author_id' => $primary_author_id,
						'merged_author_ids' => $ids_to_merge,
					)
				);
			}
			$status = 'primary_author_not_found' === $e->getMessage()
				? 404
				: ( in_array( $e->getMessage(), array( 'author_set_changed', 'author_merge_toc_references', 'author_merge_network_identity_conflict' ), true ) ? 409 : 500 );
			if ( 'author_merge_network_identity_conflict' === $e->getMessage() ) {
				return $this->abort_author_transaction( new WP_Error( 'author_merge_network_identity_conflict', __( 'This merge combines Network-linked authors with conflicting user mappings. Resolve the linked accounts first.', 'free-library' ), array( 'status' => 409 ) ), false, $wpdb );
			}
			if ( 'author_merge_toc_references' === $e->getMessage() ) {
				return $this->abort_author_transaction( new WP_Error( 'author_merge_toc_references', __( 'This merge includes an author referenced by a draft or published table of contents. Complete the TOC-aware merge first.', 'free-library' ), array( 'status' => 409 ) ), false, $wpdb );
			}
			return $this->abort_author_transaction( new WP_Error( 'author_merge_failed', __( 'The authors could not be merged safely.', 'free-library' ), array( 'status' => $status ) ), false, $wpdb );
		}
	}

	/**
	 * Creates an author and returns the created resource.
	 *
	 * @param WP_REST_Request $request REST request containing author details.
	 * @return WP_REST_Response|WP_Error Created author response or an error.
	 */
	public function create_author( $request ) {
		$permission = $this->require_callback_permission();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$owner           = $GLOBALS['wpdb'] ?? null;
		$params          = $request->get_params();
		$authors_service = new Free_Library_Author_Service();
		$result          = $authors_service->save_author_details( $params, true );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return $this->complete_author_save( $owner, $result, true );
	}

	/**
	 * Ensures a host user has a canonical Library author.
	 *
	 * @param WP_REST_Request $request REST request containing the host user ID.
	 * @return WP_REST_Response|WP_Error Resolved author response or an error.
	 */
	public function ensure_network_user_author( $request ) {
		$owner      = $GLOBALS['wpdb'] ?? null;
		$permission = $this->check_network_author_identity_permission( $request );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		if ( ! $permission ) {
			return new WP_Error( 'rest_forbidden', __( 'You do not have permission to resolve a Network author.', 'free-library' ), array( 'status' => 403 ) );
		}

		$user_id = (int) $request['user_id'];
		if ( $user_id < 1 ) {
			return new WP_Error(
				'rest_network_user_not_found',
				__( 'Network user not found.', 'free-library' ),
				array(
					'status' => 404,
					'path'   => '/user_id',
				)
			);
		}

		if ( ! class_exists( 'Free_Library_Network_Author_Service' ) ) {
			return new WP_Error( 'rest_network_author_ensure_unavailable', __( 'The canonical Library author resolver is unavailable.', 'free-library' ), array( 'status' => 503 ) );
		}
		if ( ! $this->author_profile_driver_is_current( $owner, false ) ) {
			return $this->author_profile_read_error();
		}
		try {
			$resolver = new Free_Library_Network_Author_Service();
			$resolved = $this->call_network_author_resolver( $resolver, $user_id );
		} catch ( Throwable $error ) {
			return new WP_Error( 'rest_network_author_ensure_failed', __( 'Could not resolve the canonical Library author.', 'free-library' ), array( 'status' => 500 ) );
		}
		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}
		if ( ! is_array( $resolved ) || ! array_key_exists( 'created', $resolved ) || ! is_bool( $resolved['created'] ) || ! isset( $resolved['author'] ) || ! is_object( $resolved['author'] ) || (int) ( $resolved['author']->id ?? 0 ) < 1 || ! isset( $resolved['warnings'] ) || ! is_array( $resolved['warnings'] ) ) {
			return new WP_Error( 'rest_network_author_ensure_failed', __( 'Could not resolve the canonical Library author.', 'free-library' ), array( 'status' => 500 ) );
		}
		$author   = $resolved['author'];
		$created  = $resolved['created'];
		$warnings = $resolved['warnings'];
		if ( ! $this->author_profile_driver_is_current( $owner, false ) ) {
			return $this->author_profile_read_error();
		}
		$author_response = $this->prepare_item_for_response( $author, $request );
		if ( is_wp_error( $author_response ) ) {
			return $author_response;
		}
		$author_data = $author_response->get_data();
		if ( ! free_library_is_editor_or_admin() && is_array( $author_data ) ) {
			$author_data = $this->public_author_projection( $author_data );
		}

		return rest_ensure_response(
			array(
				'success'        => true,
				'created'        => $created,
				'identity'       => array(
					'network_user_id'   => $user_id,
					'library_author_id' => (int) $author->id,
					'linked'            => true,
				),
				'author'         => $author_data,
				'access_effects' => array(
					'lms_access_granted' => false,
					'explanation'        => __( 'A Library author controls public attribution only. LMS editing requires a separate course-manager assignment; learner access requires enrollment or an applicable course access mode.', 'free-library' ),
				),
				'warnings'       => $warnings,
			)
		);
	}

	/**
	 * Updates an author and synchronizes associated item author strings.
	 *
	 * @param WP_REST_Request $request REST request containing author details.
	 * @return WP_REST_Response|WP_Error Updated author response or an error.
	 */
	public function update_author( $request ) {
		$permission = $this->require_callback_permission();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$slug = $this->author_route_slug( $request );
		if ( null === $slug ) {
			return new WP_Error( 'rest_author_identity_required', __( 'A valid author identity is required.', 'free-library' ), array( 'status' => 400 ) );
		}
		$params = $request->get_params();

		// Ensure we have the existing author to reference ID if slug changes.
		$wpdb          = $GLOBALS['wpdb'] ?? null;
		$db_manager    = Free_Library_Database::instance();
		$authors_table = $db_manager->get_table_name( 'authors' );
		$existing      = $this->read_author_profile_row( $wpdb, $authors_table, $slug );
		if ( is_wp_error( $existing ) ) {
			return $existing;
		}

		if ( null === $existing ) {
			return new WP_Error( 'rest_author_not_found', __( 'Author not found.', 'free-library' ), array( 'status' => 404 ) );
		}
		$identity = $this->author_profile_identity( $existing );
		if ( ! $existing instanceof stdClass || null === $identity ) {
			return $this->author_profile_read_error();
		}

		// Pass ID explicitly to ensure update.
		$params['author_id'] = $identity['id'];
		$params['slug']      = $identity['slug'];

		$authors_service = new Free_Library_Author_Service();
		$result          = $authors_service->save_author_details( $params );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		// Component/classification input can change the derived name without a raw name.
		$sync_name = array_key_exists( 'name', $params ) && $existing->name !== $params['name'];
		foreach ( array( 'is_structured', 'entity_type', 'honorific_prefix', 'first_name', 'middle_name', 'last_name_prefix', 'last_name', 'honorific_suffix' ) as $field ) {
			if ( array_key_exists( $field, $params ) ) {
				$sync_name = true;
			}
		}
		if ( $sync_name ) {
			$synced = $this->sync_item_author_strings( $wpdb, $identity['id'] );
			if ( is_wp_error( $synced ) ) {
				return $synced;
			}
		}

		return $this->complete_author_save( $wpdb, $result, false );
	}

	/**
	 * Append one alias to the exact expected current bibliographic profile.
	 *
	 * @param WP_REST_Request $request Route identity and single alias input.
	 * @return WP_REST_Response|WP_Error Confirmed profile, resolved alias and creation flag.
	 */
	public function add_author_alias( $request ) {
		$permission = $this->require_callback_permission();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$params           = $request->get_params();
		$expected_user_id = $params['expected_user_id'] ?? null;
		if ( ! is_int( $expected_user_id ) || $expected_user_id <= 0 || get_current_user_id() !== $expected_user_id ) {
			return new WP_Error( 'rest_author_alias_principal_changed', __( 'The session changed. Reload before saving this name.', 'free-library' ), array( 'status' => 403 ) );
		}
		$id   = $this->author_list_nonnegative_total( $params['author_id'] ?? null );
		$slug = $this->author_route_slug( $request );
		if ( null === $id || $id < 1 || null === $slug ) {
			return new WP_Error( 'rest_author_alias_identity_required', __( 'A valid author identity is required.', 'free-library' ), array( 'status' => 400 ) );
		}
		$owner         = $GLOBALS['wpdb'] ?? null;
		$database      = Free_Library_Database::instance();
		$authors_table = $database->get_table_name( 'authors' );
		$existing      = $this->read_author_profile_row( $owner, $authors_table, $slug );
		if ( is_wp_error( $existing ) ) {
			return $existing;
		}
		if ( null === $existing ) {
			return new WP_Error( 'rest_author_not_found', __( 'Author not found.', 'free-library' ), array( 'status' => 404 ) );
		}
		$identity = $this->author_profile_identity( $existing );
		if ( ! $existing instanceof stdClass || null === $identity ) {
			return $this->author_profile_read_error();
		}
		if ( $id !== $identity['id'] ) {
			return new WP_Error( 'rest_author_alias_target_changed', __( 'This author has changed. Reload the profile before trying again.', 'free-library' ), array( 'status' => 409 ) );
		}
		$result = ( new Free_Library_Author_Service() )->append_author_alias( $id, $identity['slug'], $params['alias'] ?? null );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return $this->complete_author_alias_save( $owner, $result, $id, $identity['slug'] );
	}

	/**
	 * Admit finite alias completion before returning the confirmed profile envelope.
	 *
	 * @param mixed  $owner Original database captured before the append.
	 * @param mixed  $result Raw successful service result to admit.
	 * @param int    $id Exact expected bibliographic identity.
	 * @param string $slug Exact admitted current slug.
	 * @return WP_REST_Response|WP_Error Confirmed append envelope or existing uncertainty.
	 */
	private function complete_author_alias_save( $owner, $result, int $id, string $slug ) {
		$failure = new WP_Error( 'rest_author_save_unconfirmed', __( 'The author save could not be confirmed.', 'free-library' ), array( 'status' => 500 ) );
		try {
			if ( ! is_array( $result ) || ( $result['id'] ?? null ) !== $id || ( $result['slug'] ?? null ) !== $slug || ! isset( $result['alias'] ) || ! is_array( $result['alias'] ) || ! isset( $result['alias']['name'], $result['alias']['type'] ) || ! is_string( $result['alias']['name'] ) || '' === trim( $result['alias']['name'] ) || ! is_string( $result['alias']['type'] ) || ! isset( $result['created'] ) || ! is_bool( $result['created'] ) ) {
				return $failure;
			}
			$resolved = array(
				'name' => $result['alias']['name'],
				'type' => $result['alias']['type'],
			);
			$response = $this->complete_author_save( $owner, $result, false );
			if ( ! $response instanceof WP_REST_Response ) {
				return $failure;
			}
			$author = $response->get_data();
			if ( ! is_array( $author ) || ! $this->author_profile_aliases_are_valid( $author['aliases'] ?? null ) || ! $this->author_profile_driver_is_current( $owner ) ) {
				return $failure;
			}
			foreach ( $author['aliases'] as $alias ) {
				$values = get_object_vars( $alias );
				if ( $values['name'] === $resolved['name'] && $values['type'] === $resolved['type'] ) {
					return new WP_REST_Response(
						array(
							'author'  => $author,
							'alias'   => $resolved,
							'created' => $result['created'],
						),
						200
					);
				}
			}
		} catch ( Throwable $error ) {
			return $failure;
		}
		return $failure;
	}

	/**
	 * Confirm the saved identity through fixed cache completion and profile readback.
	 *
	 * @param mixed $owner Original database captured before the service save.
	 * @param mixed $saved Successful service result to admit.
	 * @param bool  $created Whether this response acknowledges creation.
	 * @return WP_REST_Response|WP_Error Confirmed original response or finite uncertainty.
	 */
	private function complete_author_save( $owner, $saved, bool $created ) {
		$failure = new WP_Error( 'rest_author_save_unconfirmed', __( 'The author save could not be confirmed.', 'free-library' ), array( 'status' => 500 ) );
		try {
			if ( ! is_array( $saved ) ) {
				return $failure;
			}
			$id = $this->author_list_nonnegative_total( $saved['id'] ?? null );
			if ( null === $id || $id < 1 || ! isset( $saved['slug'] ) || ! is_string( $saved['slug'] ) || '' === $saved['slug'] ) {
				return $failure;
			}
			if ( ! $this->complete_author_cache( $owner ) ) {
				return $failure;
			}
			$new_request = new WP_REST_Request( 'GET', '/' . $this->namespace . '/' . $this->rest_base . '/' . $saved['slug'] );
			$new_request->set_url_params( array( 'slug' => $saved['slug'] ) );
			$response = $this->get_author( $new_request );
			if ( ! $response instanceof WP_REST_Response || 200 !== $response->get_status() ) {
				return $failure;
			}
			$data = $response->get_data();
			if ( ! is_array( $data ) || $id !== $this->author_list_nonnegative_total( $data['id'] ?? null ) || ( $data['slug'] ?? null ) !== $saved['slug'] || ! $this->author_profile_driver_is_current( $owner ) ) {
				return $failure;
			}
			if ( $created ) {
				$response->set_status( 201 );
			}
			return $response;
		} catch ( Throwable $error ) {
			return $failure;
		}
	}

	/**
	 * Admit the existing fixed cache completion on the operation's captured owner.
	 *
	 * @param mixed $owner Original database owner.
	 * @return bool Whether cache completion and current ownership were confirmed.
	 */
	private function complete_author_cache( $owner ): bool {
		try {
			if ( ! class_exists( 'Free_Library_Public_Cache_Completion' ) ) {
				require_once __DIR__ . '/../services/class-free-library-public-cache-completion.php';
			}
			return $this->author_profile_driver_is_current( $owner )
				&& true === Free_Library_Public_Cache_Completion::complete()
				&& $this->author_profile_driver_is_current( $owner );
		} catch ( Throwable $error ) {
			return false;
		}
	}

	/**
	 * Rebuild related item credits from complete reads and prove each stored result.
	 *
	 * @param mixed $owner Captured original database.
	 * @param mixed $author_id Raw Library author ID used to find linked items.
	 * @return true|WP_Error Whether synchronization succeeded or an error.
	 */
	private function sync_item_author_strings( $owner, $author_id ) {
		$load_error   = new WP_Error( 'author_sync_failed', __( 'Related Library items could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
		$credit_error = new WP_Error( 'author_sync_failed', __( 'Related Library author strings could not be rebuilt.', 'free-library' ), array( 'status' => 500 ) );
		$save_error   = new WP_Error( 'author_sync_failed', __( 'A related Library author string could not be saved.', 'free-library' ), array( 'status' => 500 ) );
		$author_id    = $this->author_list_nonnegative_total( $author_id );
		if ( null === $author_id || $author_id < 1 ) {
			return $load_error;
		}
		try {
			$db_manager            = Free_Library_Database::instance();
			$items_table           = $db_manager->get_table_name( 'items' );
			$item_author_rel_table = $db_manager->get_table_name( 'item_author_relationships' );
			$authors_table         = $db_manager->get_table_name( 'authors' );
			foreach ( array( $items_table, $item_author_rel_table, $authors_table ) as $table ) {
				if ( ! is_string( $table ) || '' === trim( $table ) ) {
					return $load_error;
				}
			}
		} catch ( Throwable $error ) {
			return $load_error;
		}
		$sql       = $this->author_sync_db( $owner, 'prepare', array( $item_author_rel_table, $author_id ), 'SELECT item_id FROM %i WHERE author_id = %d' );
		$item_rows = is_string( $sql ) ? $this->author_sync_db( $owner, 'rows', array( $sql ) ) : false;
		if ( ! is_array( $item_rows ) ) {
			return $load_error;
		}
		$item_ids = array();
		foreach ( $item_rows as $row ) {
			$values  = get_object_vars( $row );
			$item_id = $this->author_list_nonnegative_total( $values['item_id'] ?? null );
			if ( null === $item_id || $item_id < 1 ) {
				return $load_error;
			}
			$item_ids[] = $item_id;
		}
		$credits_by_item = array();
		if ( ! empty( $item_ids ) ) {
			$credit_item_ids     = array_values( array_unique( $item_ids ) );
			$credit_placeholders = implode( ',', array_fill( 0, count( $credit_item_ids ), '%d' ) );
			$sql                 = $this->author_sync_db( $owner, 'prepare', array_merge( array( $authors_table, $item_author_rel_table ), $credit_item_ids ), 'SELECT r.item_id, a.name, r.display_name FROM %i a JOIN %i r ON a.id = r.author_id WHERE r.item_id IN (' . $credit_placeholders . ') ORDER BY r.item_id ASC, r.sort_order ASC, r.id ASC' );
			$credit_rows         = is_string( $sql ) ? $this->author_sync_db( $owner, 'rows', array( $sql ) ) : false;
			if ( ! is_array( $credit_rows ) ) {
				return $credit_error;
			}
			try {
				foreach ( $credit_rows as $row ) {
					if ( ! $row instanceof stdClass ) {
						return $credit_error;
					}
					$values  = get_object_vars( $row );
					$item_id = $this->author_list_nonnegative_total( $values['item_id'] ?? null );
					if ( null === $item_id || ! in_array( $item_id, $item_ids, true )
						|| ! array_key_exists( 'name', $values ) || ! array_key_exists( 'display_name', $values )
						|| ( null !== $values['name'] && ! is_string( $values['name'] ) ) || ( null !== $values['display_name'] && ! is_string( $values['display_name'] ) ) ) {
						return $credit_error;
					}
					$credits_by_item[ $item_id ][] = array(
						'name'         => $values['name'],
						'display_name' => $values['display_name'],
					);
				}
				if ( ! $this->author_profile_driver_is_current( $owner ) ) {
					return $credit_error;
				}
			} catch ( Throwable $error ) {
				return $credit_error;
			}
		}
		foreach ( $item_ids as $item_id ) {
			$author_names = array();
			try {
				foreach ( $credits_by_item[ $item_id ] ?? array() as $credit ) {
					$display_name = trim( (string) $credit['display_name'] );
					$name         = sanitize_text_field( '' !== $display_name ? $display_name : (string) $credit['name'] );
					if ( '' !== $name ) {
						$author_names[] = $name;
					}
				}
				$final_string = implode( ', ', $author_names );
				if ( ! $this->author_profile_driver_is_current( $owner ) ) {
					return $credit_error;
				}
			} catch ( Throwable $error ) {
				return $credit_error;
			}
			$updated = $this->author_sync_db( $owner, 'update', array( $items_table, array( 'item_author' => $final_string ), array( 'id' => $item_id ), array( '%s' ), array( '%d' ) ) );
			if ( false === $updated ) {
				return $save_error;
			}
			$sql    = $this->author_sync_db( $owner, 'prepare', array( $items_table, $item_id ), 'SELECT id, item_author FROM %i WHERE id = %d LIMIT 2' );
			$stored = is_string( $sql ) ? $this->author_sync_db( $owner, 'rows', array( $sql ) ) : false;
			if ( ! is_array( $stored ) || 1 !== count( $stored ) ) {
				return $save_error;
			}
			$values = get_object_vars( $stored[0] );
			if ( $item_id !== $this->author_list_nonnegative_total( $values['id'] ?? null ) || ! array_key_exists( 'item_author', $values ) || ! is_string( $values['item_author'] ) || $final_string !== $values['item_author'] ) {
				return $save_error;
			}
		}
		return true;
	}

	/**
	 * Execute only finite author prepare, checked read and native write operations.
	 *
	 * @param wpdb                $owner Captured original database.
	 * @param string              $operation Fixed prepare, rows, write or update operation.
	 * @param array<mixed>        $arguments Fixed native values.
	 * @param literal-string|null $template Fixed SQL template for preparation only.
	 * @return mixed Admitted native result or false on any uncertain boundary.
	 * @phpstan-impure
	 */
	private function author_sync_db( $owner, string $operation, array $arguments, ?string $template = null ): mixed {
		$previous = null;
		$result   = false;
		try {
			if ( ! in_array( $operation, array( 'prepare', 'rows', 'write', 'update' ), true ) || ! $this->author_profile_driver_is_current( $owner, false ) ) {
				return false;
			}
			$previous = $owner->suppress_errors( true );
			if ( ! $this->author_sync_suppression( $previous ) || ! $this->author_profile_driver_is_current( $owner, false ) ) {
				return false;
			}
			$owner->last_error = '';
			$native            = match ( $operation ) {
				'prepare' => null === $template ? false : $owner->prepare( $template, ...$arguments ),
				'rows', 'write' => $owner->query( ...$arguments ),
				'update' => $owner->update( ...$arguments ),
			};
			if ( $this->author_profile_driver_is_current( $owner ) ) {
				if ( 'prepare' === $operation && is_string( $native ) && '' !== trim( $native ) ) {
					$result = $native;
				} elseif ( 'update' === $operation && in_array( $native, array( 0, 1 ), true ) ) {
					$result = $native;
				} elseif ( 'write' === $operation && is_int( $native ) && $native >= 0 ) {
					$result = $native;
				} elseif ( 'rows' === $operation && is_int( $native ) && $native >= 0 ) {
					$properties = get_object_vars( $owner );
					$rows       = $properties['last_result'] ?? null;
					$count      = $properties['num_rows'] ?? null;
					if ( is_int( $count ) && $native === $count && is_array( $rows ) && array_is_list( $rows ) && count( $rows ) === $native ) {
						$result = $rows;
						foreach ( $rows as $row ) {
							if ( ! $row instanceof stdClass ) {
								$result = false;
								break;
							}
						}
					}
				}
			}
		} catch ( Throwable $error ) {
			$result = false;
		} finally {
			try {
				if ( is_bool( $previous ) ) {
					$owner->last_error = '';
					$restored          = $owner->suppress_errors( $previous );
					if ( ! $this->author_sync_suppression( $restored ) || ! $this->author_profile_driver_is_current( $owner ) ) {
						$result = false;
					}
				}
			} catch ( Throwable $error ) {
				$result = false;
			}
		}
		return $result;
	}

	/**
	 * Require an actual native boolean suppression acknowledgment.
	 *
	 * @param mixed $value Native suppression result.
	 * @return bool
	 */
	private function author_sync_suppression( $value ): bool {
		return is_bool( $value );
	}

	/**
	 * Deletes an author after checking its remaining references.
	 *
	 * @param WP_REST_Request $request REST request identifying the author by slug.
	 * @return WP_REST_Response|WP_Error Deletion response or an error.
	 */
	public function delete_author( $request ) {
		$permission = $this->require_callback_permission();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$slug = $this->author_route_slug( $request );
		if ( null === $slug ) {
			return new WP_Error( 'rest_author_identity_required', __( 'A valid author identity is required.', 'free-library' ), array( 'status' => 400 ) );
		}
		$wpdb                  = $GLOBALS['wpdb'] ?? null;
		$db_manager            = Free_Library_Database::instance();
		$authors_table         = $db_manager->get_table_name( 'authors' );
		$aliases_table         = $db_manager->get_table_name( 'author_aliases' );
		$item_author_rel_table = $db_manager->get_table_name( 'item_author_relationships' );

		if ( ! is_object( $wpdb ) || ! $this->begin_author_transaction( $wpdb ) ) {
			return new WP_Error( 'rest_author_delete_failed', __( 'The author deletion transaction could not be started.', 'free-library' ), array( 'status' => 500 ) );
		}
		$transaction_open = true;
		$deleted_identity = null;
		try {
			$author_query = $wpdb->prepare( 'SELECT * FROM %i WHERE slug = %s FOR UPDATE', $authors_table, $slug );
			if ( ! is_string( $author_query ) || '' === trim( $author_query ) || ! $this->author_profile_driver_is_current( $wpdb ) ) {
				return $this->abort_author_transaction( new WP_Error( 'rest_author_delete_failed', __( 'The author could not be checked before deletion.', 'free-library' ), array( 'status' => 500 ) ), true, $wpdb );
			}
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed query is prepared and admitted above on the captured driver.
			$author = $wpdb->get_row( $author_query );
			if ( ! $this->author_profile_driver_is_current( $wpdb ) ) {
				return $this->abort_author_transaction( new WP_Error( 'rest_author_delete_failed', __( 'The author could not be checked before deletion.', 'free-library' ), array( 'status' => 500 ) ), true, $wpdb );
			}
			if ( null === $author ) {
				return $this->abort_author_transaction( new WP_Error( 'rest_author_not_found', __( 'Invalid author slug.', 'free-library' ), array( 'status' => 404 ) ), true, $wpdb );
			}
			if ( ! $author instanceof stdClass || null === $this->author_profile_identity( $author ) ) {
				return $this->abort_author_transaction( new WP_Error( 'rest_author_delete_failed', __( 'The author could not be checked before deletion.', 'free-library' ), array( 'status' => 500 ) ), true, $wpdb );
			}

			$external_guard = apply_filters( 'free_library_author_delete_guard', true, (int) $author->id );
			if ( ! $this->author_profile_driver_is_current( $wpdb ) ) {
				return $this->abort_author_transaction( $this->author_profile_read_error(), true, $wpdb );
			}
			if ( is_wp_error( $external_guard ) ) {
				return $this->abort_author_transaction( $external_guard, true, $wpdb );
			}
			if ( false === $external_guard ) {
				return $this->abort_author_transaction( new WP_Error( 'rest_author_in_use', __( 'This author is still referenced by an integration.', 'free-library' ), array( 'status' => 409 ) ), true, $wpdb );
			}

			// Any relationship, including a draft/private one, is canonical data.
			// Deletion never doubles as an implicit detach operation.
			$item_count_query = $wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE author_id = %d',
				$item_author_rel_table,
				$author->id
			);
			if ( ! is_string( $item_count_query ) || '' === trim( $item_count_query ) || ! $this->author_profile_driver_is_current( $wpdb ) ) {
				return $this->abort_author_transaction( new WP_Error( 'rest_author_delete_failed', __( 'The author relationships could not be checked.', 'free-library' ), array( 'status' => 500 ) ), true, $wpdb );
			}
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed query is prepared and admitted above on the captured driver.
			$item_count = $this->author_list_nonnegative_total( $wpdb->get_var( $item_count_query ) );
			if ( null === $item_count || ! $this->author_profile_driver_is_current( $wpdb ) ) {
				return $this->abort_author_transaction( new WP_Error( 'rest_author_delete_failed', __( 'The author relationships could not be checked.', 'free-library' ), array( 'status' => 500 ) ), true, $wpdb );
			}

			if ( $item_count > 0 ) {
				return $this->abort_author_transaction( new WP_Error( 'rest_author_has_items', __( 'This author cannot be deleted because they are associated with items.', 'free-library' ), array( 'status' => 400 ) ), true, $wpdb );
			}

			$toc_references = ( new Free_Library_TOC_Author_Reference_Guard() )->has_references( array( (int) $author->id ), true );
			if ( ! $this->author_profile_driver_is_current( $wpdb ) ) {
				return $this->abort_author_transaction( $this->author_profile_read_error(), true, $wpdb );
			}
			if ( is_wp_error( $toc_references ) ) {
				return $this->abort_author_transaction( new WP_Error( 'rest_author_delete_failed', __( 'The author relationships could not be checked.', 'free-library' ), array( 'status' => 500 ) ), true, $wpdb );
			}
			if ( $toc_references ) {
				return $this->abort_author_transaction( new WP_Error( 'rest_author_has_items', __( 'This author cannot be deleted because they are associated with items.', 'free-library' ), array( 'status' => 400 ) ), true, $wpdb );
			}

			// Prepare response data *before* deleting, as per WP REST API best practices.
			$previous_data_response = $this->prepare_item_for_response( $author, $request );
			if ( is_wp_error( $previous_data_response ) ) {
				return $this->abort_author_transaction( $previous_data_response, true, $wpdb );
			}
			$previous_data = $this->prepare_response_for_collection( $previous_data_response );
			if ( ! $this->author_profile_driver_is_current( $wpdb ) ) {
				return $this->abort_author_transaction( $this->author_profile_read_error(), true, $wpdb );
			}
			$deleted_identity = $this->author_profile_identity( $author );
			if ( null === $deleted_identity ) {
				return $this->abort_author_transaction( $this->author_profile_read_error(), true, $wpdb );
			}

			// Canonical alias writers hold this same author-row lock.
			$alias_count = count( $previous_data['aliases'] );
			if ( $alias_count !== $wpdb->delete( $aliases_table, array( 'author_id' => $author->id ), array( '%d' ) ) || ! $this->author_profile_driver_is_current( $wpdb ) ) {
				return $this->abort_author_transaction( new WP_Error( 'rest_author_delete_failed', __( 'The author could not be deleted.', 'free-library' ), array( 'status' => 500 ) ), true, $wpdb );
			}
			$alias_count_query = $wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE author_id = %d',
				$aliases_table,
				$author->id
			);
			if ( ! is_string( $alias_count_query ) || '' === trim( $alias_count_query ) || ! $this->author_profile_driver_is_current( $wpdb ) ) {
				return $this->abort_author_transaction( new WP_Error( 'rest_author_delete_failed', __( 'The author could not be deleted.', 'free-library' ), array( 'status' => 500 ) ), true, $wpdb );
			}
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed query is prepared and admitted above on the captured driver.
			$remaining_aliases = $wpdb->get_var( $alias_count_query );
			if ( 0 !== $this->author_list_nonnegative_total( $remaining_aliases ) || ! $this->author_profile_driver_is_current( $wpdb ) ) {
				return $this->abort_author_transaction( new WP_Error( 'rest_author_delete_failed', __( 'The author could not be deleted.', 'free-library' ), array( 'status' => 500 ) ), true, $wpdb );
			}

			$identifiers_cleared = Free_Library_Author_Identifiers::write( (int) $author->id, array() );
			$addresses_cleared   = Free_Library_Author_Addresses::forget( (int) $author->id );
			if ( is_wp_error( $identifiers_cleared ) || is_wp_error( $addresses_cleared ) || ! $this->author_profile_driver_is_current( $wpdb ) ) {
				return $this->abort_author_transaction( new WP_Error( 'rest_author_delete_failed', __( 'The author could not be deleted.', 'free-library' ), array( 'status' => 500 ) ), true, $wpdb );
			}

			// Delete author.
			if ( 1 !== $wpdb->delete( $authors_table, array( 'id' => $author->id ), array( '%d' ) ) || ! $this->author_profile_driver_is_current( $wpdb ) ) {
				return $this->abort_author_transaction( new WP_Error( 'rest_author_delete_failed', __( 'The author could not be deleted.', 'free-library' ), array( 'status' => 500 ) ), true, $wpdb );
			}

			// Delete any orphaned relationships (should be none, but good practice).
			$relationships_deleted = $wpdb->delete( $item_author_rel_table, array( 'author_id' => $author->id ), array( '%d' ) );
			if ( ! is_int( $relationships_deleted ) || $relationships_deleted < 0 || ! $this->author_profile_driver_is_current( $wpdb ) ) {
				return $this->abort_author_transaction( new WP_Error( 'rest_author_delete_failed', __( 'The author relationships could not be cleaned up.', 'free-library' ), array( 'status' => 500 ) ), true, $wpdb );
			}
			if ( ! $this->commit_author_transaction( $wpdb ) ) {
				return $this->abort_author_transaction( new WP_Error( 'rest_author_delete_failed', __( 'The author deletion could not be committed.', 'free-library' ), array( 'status' => 500 ) ), true, $wpdb );
			}
			$transaction_open = false;
			if ( ! $this->complete_author_cache( $wpdb ) ) {
				return $this->author_deletion_completion_error( $deleted_identity );
			}

			$previous_data['message'] = __( 'Author deleted successfully.', 'free-library' );
			return new WP_REST_Response( $previous_data, 200 );
		} catch ( Throwable $error ) {
			if ( ! $transaction_open && null !== $deleted_identity ) {
				return $this->author_deletion_completion_error( $deleted_identity );
			}
			$failure = new WP_Error( 'rest_author_delete_failed', __( 'The author could not be deleted.', 'free-library' ), array( 'status' => 500 ) );
			return $transaction_open ? $this->abort_author_transaction( $failure, true, $wpdb ) : $failure;
		}
	}

	/**
	 * Preserve the admitted deletion identity after a confirmed owning commit.
	 *
	 * @param array{id:int,slug:string} $identity Checked pre-delete identity.
	 * @return WP_Error Known deletion with unavailable final processing.
	 */
	private function author_deletion_completion_error( array $identity ): WP_Error {
		return new WP_Error(
			'rest_author_delete_completion_incomplete',
			__( 'The author was deleted, but final processing could not be confirmed.', 'free-library' ),
			array(
				'status'         => 500,
				'author_deleted' => true,
				'author_id'      => $identity['id'],
				'author_slug'    => $identity['slug'],
			)
		);
	}


	/**
	 * Start an owned transaction only on the admitted current connection.
	 *
	 * @param mixed $owner Captured original connection.
	 * @return bool Whether the transaction started.
	 */
	private function begin_author_transaction( $owner ): bool {
		$wpdb      = $owner;
		$attempted = false;
		$accepted  = false;
		try {
			if ( ! $this->author_profile_driver_is_current( $wpdb, false ) || false !== Free_Library_Transaction_State::is_active( $wpdb ) || ! $this->author_profile_driver_is_current( $wpdb ) ) {
				return false;
			}
			$wpdb->last_error = '';
			$attempted        = true;
			$started          = $wpdb->query( 'START TRANSACTION' );
			$accepted         = in_array( $started, array( 0, 1 ), true )
				&& $this->author_profile_driver_is_current( $wpdb )
				&& true === Free_Library_Transaction_State::is_active( $wpdb )
				&& $this->author_profile_driver_is_current( $wpdb );
			return $accepted;
		} catch ( Throwable $error ) {
			return false;
		} finally {
			if ( $attempted && ! $accepted ) {
				$this->rollback_author_transaction( $wpdb );
			}
		}
	}

	/**
	 * Prove current original ownership around a fresh active transaction check.
	 *
	 * @phpstan-impure
	 *
	 * @param mixed $owner Captured original connection.
	 * @return bool Whether the current original transaction is active.
	 */
	private function author_transaction_is_current( $owner ): bool {
		return $this->author_profile_driver_is_current( $owner )
			&& true === Free_Library_Transaction_State::is_active( $owner )
			&& $this->author_profile_driver_is_current( $owner );
	}

	/**
	 * Complete only the current owned active transaction and prove its idle state.
	 *
	 * @param mixed $owner Captured original connection.
	 * @return bool Whether commit and current ownership are confirmed.
	 */
	private function commit_author_transaction( $owner ): bool {
		try {
			if ( ! $this->author_transaction_is_current( $owner ) ) {
				return false;
			}
			$committed = $this->author_sync_db( $owner, 'write', array( 'COMMIT AND NO CHAIN NO RELEASE' ) );
			return in_array( $committed, array( 0, 1 ), true )
				&& false === Free_Library_Transaction_State::is_active( $owner )
				&& $this->author_profile_driver_is_current( $owner );
		} catch ( Throwable $error ) {
			return false;
		}
	}

	/**
	 * Refuse to report a normal conflict when rollback itself could not be proved.
	 *
	 * @param WP_Error $error Error from the operation that failed.
	 * @param bool     $deleting Whether the operation was deleting an author.
	 * @param mixed    $owner Captured original connection; never clean up its replacement.
	 * @return WP_Error Original error or a server error when rollback is uncertain.
	 */
	private function abort_author_transaction( WP_Error $error, bool $deleting, $owner ): WP_Error {
		if ( $this->rollback_author_transaction( $owner ) ) {
			return $error;
		}
		return new WP_Error(
			$deleting ? 'rest_author_delete_failed' : 'author_merge_failed',
			$deleting ? __( 'The author could not be deleted.', 'free-library' ) : __( 'The authors could not be merged safely.', 'free-library' ),
			array( 'status' => 500 )
		);
	}

	/**
	 * Attempt one original-handle rollback and admit only its acknowledged idle state.
	 *
	 * @param mixed $wpdb Captured connection owning the attempted transaction.
	 * @return bool Whether cleanup and current connection ownership are confirmed.
	 */
	private function rollback_author_transaction( $wpdb ): bool {
		try {
			if ( ! is_object( $wpdb ) ) {
				return false;
			}
			$wpdb->last_error = '';
			$rolled_back      = $wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			$diagnostics      = get_object_vars( $wpdb );
			return in_array( $rolled_back, array( 0, 1 ), true )
				&& '' === ( $diagnostics['last_error'] ?? null )
				&& false === Free_Library_Transaction_State::is_active( $wpdb )
				&& $this->author_profile_driver_is_current( $wpdb );
		} catch ( Throwable $error ) {
			return false;
		}
	}

	/**
	 * Checks the current user's editor or administrator capability.
	 *
	 * @return bool Result returned by the shared editor/admin check.
	 */
	public function check_editor_admin_caps() {
		return free_library_is_editor_or_admin();
	}

	/**
	 * Author identity is a neutral Library editor operation unless the caller
	 * is an LMS manager resolving an author for an explicit course context.
	 * The latter path must be decided by the versioned LMS gateway.
	 *
	 * @param mixed $request Request value inspected for a course ID accessor.
	 * @return bool|WP_Error Permission result for the author identity operation.
	 */
	public function check_network_author_identity_permission( $request ) {
		if ( free_library_is_editor_or_admin() ) {
			return true;
		}

		$course_id = $request && method_exists( $request, 'get_param' )
			? max( 0, (int) $request->get_param( 'course_id' ) )
			: 0;
		$actor_id  = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		$decision  = Free_Library_LMS_Author_Identity_Adapter::authorize( $course_id, $actor_id );
		return $this->author_identity_permission_result( $decision );
	}

	/**
	 * Map raw author-identity authority to the existing REST permission results.
	 *
	 * @param mixed $decision Raw authority result.
	 * @return bool|WP_Error Exact allow or the existing finite refusal.
	 */
	private function author_identity_permission_result( $decision ) {
		if ( ! is_array( $decision ) || ! isset( $decision['decision'] ) ) {
			return new WP_Error( 'rest_network_author_ensure_unavailable', __( 'The LMS author identity authority is unavailable.', 'free-library' ), array( 'status' => 503 ) );
		}
		if ( 'allow' === $decision['decision'] ) {
			return true;
		}
		if ( 'unavailable' === $decision['decision'] ) {
			return new WP_Error( 'rest_network_author_ensure_unavailable', __( 'The LMS author identity authority is unavailable.', 'free-library' ), array( 'status' => 503 ) );
		}
		return new WP_Error( 'rest_forbidden', __( 'You do not have permission to resolve a Network author for this course.', 'free-library' ), array( 'status' => 403 ) );
	}

	/**
	 * Invoke the optional resolver without assuming its installed callable shape.
	 *
	 * Exceptions remain owned by the caller; the returned envelope is admitted there.
	 *
	 * @param object $resolver Constructed resolver instance.
	 * @param int    $user_id Canonical WordPress user ID.
	 * @return mixed Raw resolver result or the existing unavailable error.
	 */
	private function call_network_author_resolver( $resolver, int $user_id ) {
		if ( ! is_callable( array( $resolver, 'ensure' ) ) ) {
			return new WP_Error( 'rest_network_author_ensure_unavailable', __( 'The canonical Library author resolver is unavailable.', 'free-library' ), array( 'status' => 503 ) );
		}
		return $resolver->ensure( $user_id );
	}

	/**
	 * Checks the shared permission for an author callback.
	 *
	 * @return true|WP_Error Permission result or a forbidden error.
	 */
	private function require_callback_permission() {
		return free_library_is_editor_or_admin()
			? true
			: new WP_Error( 'rest_forbidden', __( 'You do not have permission to perform this action.', 'free-library' ), array( 'status' => 403 ) );
	}

	/**
	 * Read one bounded page of discoverable authors.
	 *
	 * @param WP_REST_Request $request Current REST request.
	 * @return WP_REST_Response|WP_Error Author page and pagination headers, or a finite read error.
	 */
	public function get_authors( $request ) {
		$input = $this->author_list_request_input( $request );
		if ( is_wp_error( $input ) ) {
			return $input;
		}
		// Capture a local driver; query hooks can replace the global connection.
		$wpdb         = $GLOBALS['wpdb'] ?? null;
		$read_context = $this->capture_author_read_context( $wpdb );
		if ( null === $read_context ) {
			return $this->author_list_read_error();
		}

		$context       = $input['context'];
		$db_manager    = Free_Library_Database::instance();
		$authors_table = $db_manager->get_table_name( 'authors' );

		$sql    = 'SELECT * FROM %i';
		$params = array( $authors_table );
		$where  = array();

		if ( '' !== $input['search'] ) {
			$like    = '%' . $wpdb->esc_like( $input['search'] ) . '%';
			$where[] = '(name LIKE %s OR EXISTS (SELECT 1 FROM %i author_alias WHERE author_alias.author_id = %i.id AND author_alias.alias_name LIKE %s))';
			array_push( $params, $like, $db_manager->get_table_name( 'author_aliases' ), $authors_table, $like );
		}

		if ( null !== $input['is_structured'] ) {
			$is_structured = $input['is_structured'] ? 1 : 0;
			$where[]       = 'is_structured = %d';
			$params[]      = $is_structured;
		}

		// Others are not told how sure we are, not even by what a filter finds.
		if ( '' !== $input['certainty'] && $read_context['is_editor'] ) {
			$where[]  = 'certainty = %s';
			$params[] = $input['certainty'];
		}

		if ( ! $read_context['is_editor'] ) {
			$author_scope = Free_Library_Policy_Service::begin_anonymous_index_query(
				array( 'top_level' => false )
			);
			$where[]      = $author_scope->author_exists_predicate( $authors_table );
		}

		if ( ! empty( $where ) ) {
			$sql .= ' WHERE ' . implode( ' AND ', $where );
		}

		if ( ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
			return $this->author_list_read_error();
		}

		$count_sql = preg_replace(
			'/^SELECT \* FROM /',
			'SELECT COUNT(*) FROM ',
			$sql,
			1
		);
		if ( ! is_string( $count_sql ) || '' === trim( $count_sql ) ) {
			return $this->author_list_read_error();
		}

		try {
			$count_query = $wpdb->prepare( $count_sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed SELECT and filters use a policy-owned placeholder-free predicate; identifiers and values are bound.
			if ( ! is_string( $count_query ) || '' === trim( $count_query ) || ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
				return $this->author_list_read_error();
			}

			$wpdb->last_error = '';
			$count_result     = $wpdb->get_var( $count_query ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared immediately above and admitted as a nonempty string on the same driver; the policy compiler adds no request values or placeholders.
			if ( ! $this->author_read_context_is_current( $wpdb, $read_context, true ) ) {
				return $this->author_list_read_error();
			}
			$count_error = $wpdb->last_error;
		} catch ( Throwable $throwable ) {
			return $this->author_list_read_error();
		}

		if ( ! is_string( $count_error ) || '' !== $count_error ) {
			return $this->author_list_read_error();
		}
		$total = $this->author_list_nonnegative_total( $count_result );
		if ( null === $total ) {
			return $this->author_list_read_error();
		}

		$sql     .= ' ORDER BY name ASC, id ASC';
		$per_page = $input['per_page'];
		$sql     .= ' LIMIT %d OFFSET %d';
		$params[] = $per_page;
		$params[] = $input['offset'];

		try {
			$page_query = $wpdb->prepare( $sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed SELECT and filters use a policy-owned placeholder-free predicate; identifiers and values are bound.
			if ( ! is_string( $page_query ) || '' === trim( $page_query ) || ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
				return $this->author_list_read_error();
			}

			$wpdb->last_error = '';
			$authors          = $wpdb->get_results( $page_query ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared immediately above with bound identifiers, filters and pagination, then admitted on the same driver; the policy predicate is placeholder-free.
			if ( ! $this->author_read_context_is_current( $wpdb, $read_context, true ) ) {
				return $this->author_list_read_error();
			}
			$page_error = $wpdb->last_error;
		} catch ( Throwable $throwable ) {
			return $this->author_list_read_error();
		}

		if ( ! is_string( $page_error ) || '' !== $page_error || ! is_array( $authors ) ) {
			return $this->author_list_read_error();
		}
		if ( ! empty( $authors ) && array_keys( $authors ) !== range( 0, count( $authors ) - 1 ) ) {
			return $this->author_list_read_error();
		}
		foreach ( $authors as $author ) {
			if ( ! is_object( $author ) ) {
				return $this->author_list_read_error();
			}
		}

		$preloaded_aliases       = array();
		$preloaded_contributions = array();
		if ( 'directory' !== $context && ! empty( $authors ) ) {
			$batch_author_ids = array();
			foreach ( $authors as $author ) {
				$fields = $this->author_profile_read_fields( $author );
				if ( is_wp_error( $fields ) ) {
					return $fields;
				}
				$batch_author_ids[] = $fields['id'];
			}
			$batch_author_ids = array_values( array_unique( $batch_author_ids ) );
			sort( $batch_author_ids, SORT_NUMERIC );
			$preloaded_aliases = $this->read_author_aliases_for_ids( $wpdb, $batch_author_ids, $read_context );
			if ( is_wp_error( $preloaded_aliases ) ) {
				return $preloaded_aliases;
			}
			$preloaded_contributions = $this->get_published_toc_contributions_for_authors( $batch_author_ids, $wpdb, $read_context );
			if ( is_wp_error( $preloaded_contributions ) ) {
				return $preloaded_contributions;
			}
		}

		// Editors see all identifiers, others only those of confirmed people.
		$preloaded_identifiers = array();
		if ( 'directory' !== $context ) {
			$wanted = array();
			foreach ( $authors as $author ) {
				if ( $read_context['is_editor'] || 'confirmed' === ( $author->certainty ?? null ) ) {
					$wanted[] = (int) $author->id;
				}
			}
			$preloaded_identifiers = Free_Library_Author_Identifiers::of( $wanted );
			if ( is_wp_error( $preloaded_identifiers ) || ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
				return $this->author_profile_read_error();
			}
		}

		$data = array();
		foreach ( $authors as $author ) {
			$item_preloaded = array();
			if ( 'directory' !== $context ) {
				$fields = $this->author_profile_read_fields( $author );
				if ( is_wp_error( $fields ) ) {
					return $fields;
				}
				if ( array_key_exists( $fields['id'], $preloaded_aliases ) ) {
					$item_preloaded['aliases'] = $preloaded_aliases[ $fields['id'] ];
				}
				if ( array_key_exists( $fields['id'], $preloaded_contributions ) ) {
					$item_preloaded['toc_contributions'] = $preloaded_contributions[ $fields['id'] ];
				}
				$item_preloaded['identifiers'] = $preloaded_identifiers;
			}
			$author_data = $this->prepare_item_for_response( $author, $request, $context, $read_context, $item_preloaded );
			if ( ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
				return $this->author_profile_read_error();
			}
			if ( is_wp_error( $author_data ) ) {
				return $author_data;
			}
			$collection_data = $this->prepare_response_for_collection( $author_data );
			if ( ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
				return $this->author_profile_read_error();
			}
			if ( 'directory' === $context ) {
				$directory_fields = array(
					'id',
					'slug',
					'name',
					'entity_type',
					'bio',
					'photo_url',
					'permalink',
					'network_user_avatar',
				);
				$collection_data  = array_intersect_key( (array) $collection_data, array_fill_keys( $directory_fields, true ) );
			} elseif ( $read_context['is_editor'] ) {
				$collection_data = $this->with_editor_certainty( (array) $collection_data, $author, $preloaded_identifiers );
				if ( is_wp_error( $collection_data ) ) {
					return $collection_data;
				}
			}
			$data[] = $collection_data;
		}

		$response = new WP_REST_Response( $data, 200 );
		$response->header( 'X-WP-Total', (string) $total );
		$total_pages = intdiv( $total, $per_page ) + ( 0 === $total % $per_page ? 0 : 1 );
		$response->header( 'X-WP-TotalPages', (string) $total_pages );
		if ( ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
			return $this->author_profile_read_error();
		}
		return $response;
	}

	/**
	 * Admit author collection parameters before any required read or policy work.
	 *
	 * @param WP_REST_Request $request Current REST request.
	 * @return array{context:'view'|'directory',search:string,is_structured:bool|null,certainty:string,page:int,per_page:int,offset:int}|WP_Error Checked collection inputs or a finite input error.
	 */
	private function author_list_request_input( WP_REST_Request $request ): array|WP_Error {
		$context = $request->get_param( 'context' );
		if ( null === $context || '' === $context ) {
			$context = 'view';
		}
		if ( ! in_array( $context, array( 'view', 'directory' ), true ) ) {
			return $this->author_read_input_error( 'context' );
		}
		$search = $request->get_param( 'search' );
		if ( null === $search ) {
			$search = '';
		}
		if ( ! is_string( $search ) && ! is_int( $search ) && ( ! is_float( $search ) || ! is_finite( $search ) ) ) {
			return $this->author_read_input_error( 'search' );
		}
		$structured = $request->get_param( 'is_structured' );
		if ( null !== $structured && ! is_bool( $structured ) && ! is_string( $structured ) && ! is_int( $structured ) ) {
			return $this->author_read_input_error( 'is_structured' );
		}
		$certainty = $request->get_param( 'certainty' ) ?? '';
		if ( '' !== $certainty && ! in_array( $certainty, Free_Library_Author_Identifiers::CERTAINTIES, true ) ) {
			return $this->author_read_input_error( 'certainty' );
		}
		$page = $this->author_read_page_value( $request->get_param( 'page' ), 1, 'page' );
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		$per_page = $this->author_read_page_value( $request->get_param( 'per_page' ), 100, 'per_page' );
		if ( is_wp_error( $per_page ) ) {
			return $per_page;
		}
		$per_page    = max( 1, min( 500, $per_page ) );
		$page_offset = $page - 1;
		if ( $page_offset > intdiv( PHP_INT_MAX, $per_page ) ) {
			return $this->author_read_input_error( 'page' );
		}
		$offset = $page_offset * $per_page;
		return array(
			'context'       => $context,
			'search'        => (string) $search,
			'is_structured' => null === $structured ? null : $this->author_boolean_value( $structured ),
			'certainty'     => (string) $certainty,
			'page'          => $page,
			'per_page'      => $per_page,
			'offset'        => $offset,
		);
	}

	/**
	 * Admit optional canonical positive pagination through the native count grammar.
	 *
	 * @param mixed  $value         Raw pagination value.
	 * @param int    $default_value Positive default for omitted or exact zero input.
	 * @param string $field         Addressed pagination field.
	 * @return int|WP_Error Admitted page value or finite input failure.
	 */
	private function author_read_page_value( mixed $value, int $default_value, string $field ): int|WP_Error {
		if ( null === $value || '' === $value || 0 === $value || '0' === $value ) {
			return $default_value;
		}
		$page = $this->author_list_nonnegative_total( $value );
		if ( null === $page || $page < 1 ) {
			return $this->author_read_input_error( $field );
		}
		return $page;
	}

	/**
	 * Admit the merged profile selector and read context before lookup.
	 *
	 * @param WP_REST_Request $request Current REST request.
	 * @return array{slug:string,context:'view'|'edit'}|WP_Error Checked profile inputs or finite input error.
	 */
	private function author_profile_request_input( WP_REST_Request $request ): array|WP_Error {
		$slug = $request->get_param( 'slug' );
		if ( ! is_string( $slug ) || '' === trim( $slug ) ) {
			return $this->author_read_input_error( 'slug' );
		}
		$context = $request->get_param( 'context' );
		if ( null !== $context && ! is_string( $context ) ) {
			return $this->author_read_input_error( 'context' );
		}
		$context = 'edit' === $context ? 'edit' : 'view';
		return array(
			'slug'    => $slug,
			'context' => $context,
		);
	}

	/**
	 * Build the fixed addressed author read-input refusal.
	 *
	 * @param string $field Closed author read parameter name.
	 * @return WP_Error Finite author input error.
	 */
	private function author_read_input_error( string $field ): WP_Error {
		return new WP_Error(
			'rest_invalid_param',
			__( 'Provide a valid author query parameter.', 'free-library' ),
			array(
				'status' => 400,
				'field'  => $field,
			)
		);
	}

	/**
	 * Preserve WordPress boolean coercion through its typed scalar boundary.
	 *
	 * @param bool|string|int $value Admitted request value.
	 * @return bool WordPress boolean value.
	 */
	private function author_boolean_value( bool|string|int $value ): bool {
		return rest_sanitize_boolean( $value );
	}

	/**
	 * Return the fixed failure for an incomplete author-list read.
	 *
	 * @return WP_Error Finite author-list database error.
	 */
	private function author_list_read_error() {
		return new WP_Error( 'db_error', __( 'The author list could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
	}

	/**
	 * Admit a nonnegative scalar identity or count as a representable integer.
	 *
	 * @param mixed $value Raw scalar identity or count.
	 * @return int|null A representable nonnegative identity or count, or null when invalid.
	 */
	private function author_list_nonnegative_total( $value ) {
		if ( is_int( $value ) ) {
			return 0 <= $value ? $value : null;
		}

		if ( ! is_string( $value ) || 1 !== preg_match( '/\A(?:0|[1-9][0-9]*)\z/', $value ) ) {
			return null;
		}

		$maximum = (string) PHP_INT_MAX;
		if ( strlen( $value ) > strlen( $maximum ) || ( strlen( $value ) === strlen( $maximum ) && strcmp( $value, $maximum ) > 0 ) ) {
			return null;
		}

		return (int) $value;
	}

	/**
	 * Admit and normalize the primary and source identities in an author merge request.
	 *
	 * @param array<string,mixed> $params Raw request parameters.
	 * @return array{primary_id:int,merge_ids:list<int>}|null Normalized merge identities, or null.
	 */
	private function author_merge_request_ids( array $params ): ?array {
		if ( ! array_key_exists( 'primary_id', $params ) ) {
			return null;
		}

		$primary_id = $this->author_list_nonnegative_total( $params['primary_id'] );
		if ( null === $primary_id || $primary_id < 1 ) {
			return null;
		}

		if ( ! array_key_exists( 'merge_ids', $params ) || ! is_array( $params['merge_ids'] ) || ! array_is_list( $params['merge_ids'] ) || empty( $params['merge_ids'] ) ) {
			return null;
		}

		$merge_ids = array();
		foreach ( $params['merge_ids'] as $raw_merge_id ) {
			$merge_id = $this->author_list_nonnegative_total( $raw_merge_id );
			if ( null === $merge_id || $merge_id < 1 ) {
				return null;
			}

			if ( $primary_id === $merge_id || in_array( $merge_id, $merge_ids, true ) ) {
				continue;
			}

			if ( count( $merge_ids ) >= 100 ) {
				return null;
			}
			$merge_ids[] = $merge_id;
		}

		if ( empty( $merge_ids ) ) {
			return null;
		}

		return array(
			'primary_id' => $primary_id,
			'merge_ids'  => $merge_ids,
		);
	}

	/**
	 * Return the fixed failure for an incomplete author-profile read.
	 *
	 * @return WP_Error Finite author-profile database error.
	 */
	private function author_profile_read_error() {
		return new WP_Error( 'db_error', __( 'The author profile could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
	}

	/**
	 * Admit the opaque nonblank slug from the author route placeholder.
	 *
	 * @param WP_REST_Request $request Request containing URL route parameters.
	 * @return string|null Exact route slug or null when it is absent or invalid.
	 */
	private function author_route_slug( WP_REST_Request $request ): ?string {
		$url_params = $request->get_url_params();
		$slug       = $url_params['slug'] ?? null;

		if ( ! is_string( $slug ) || '' === trim( $slug ) ) {
			return null;
		}

		return $slug;
	}

	/**
	 * Admit the stored identity needed to safely hydrate an author profile.
	 *
	 * @param mixed $row Raw author row or edit projection.
	 * @return array{id:int,slug:string}|null Canonical row identity or null.
	 */
	private function author_profile_identity( $row ) {
		if ( is_array( $row ) ) {
			$values = $row;
		} elseif ( is_object( $row ) ) {
			$values = get_object_vars( $row );
		} else {
			return null;
		}

		if ( ! array_key_exists( 'id', $values ) || ! array_key_exists( 'name', $values ) || ! array_key_exists( 'slug', $values ) ) {
			return null;
		}

		$id   = $this->author_list_nonnegative_total( $values['id'] );
		$name = $values['name'];
		$slug = $values['slug'];
		if ( null === $id || $id < 1 || ! is_string( $name ) || ! is_string( $slug ) || '' === trim( $slug ) ) {
			return null;
		}

		return array(
			'id'   => $id,
			'slug' => $slug,
		);
	}

	/**
	 * Admit the stored fields consumed by author profile formatting.
	 *
	 * @param mixed $row Raw author row or repeated edit projection.
	 * @return AuthorProfileReadFields|WP_Error Checked consumed fields or finite read error.
	 */
	private function author_profile_read_fields( mixed $row ): array|WP_Error {
		if ( is_array( $row ) ) {
			$values = $row;
		} elseif ( is_object( $row ) ) {
			$values = get_object_vars( $row );
		} else {
			return $this->author_profile_read_error();
		}
		$identity = $this->author_profile_identity( $values );
		if ( null === $identity || ! is_string( $values['author_type'] ?? null ) ) {
			return $this->author_profile_read_error();
		}
		$fields = array(
			'id'               => $identity['id'],
			'slug'             => $identity['slug'],
			'name'             => '',
			'author_type'      => '',
			'entity_type'      => 'person',
			'bio'              => '',
			'photo_path'       => '',
			'og_photo_path'    => '',
			'honorific_prefix' => '',
			'first_name'       => '',
			'middle_name'      => '',
			'last_name_prefix' => '',
			'last_name'        => '',
			'honorific_suffix' => '',
			'date_of_birth'    => '',
			'date_of_death'    => '',
			'network_user_id'  => 0,
			'is_structured'    => false,
			'override_bio'     => false,
			'override_photo'   => false,
		);
		foreach ( array( 'name', 'author_type', 'entity_type', 'bio', 'photo_path', 'og_photo_path', 'honorific_prefix', 'first_name', 'middle_name', 'last_name_prefix', 'last_name', 'honorific_suffix', 'date_of_birth', 'date_of_death' ) as $field ) {
			$value = $values[ $field ] ?? $fields[ $field ];
			if ( ! is_string( $value ) ) {
				return $this->author_profile_read_error();
			}
			$fields[ $field ] = $value;
		}
		$network_user_id = $this->author_list_nonnegative_total( $values['network_user_id'] ?? 0 );
		if ( null === $network_user_id ) {
			return $this->author_profile_read_error();
		}
		$fields['network_user_id'] = $network_user_id;
		foreach ( array( 'is_structured', 'override_bio', 'override_photo' ) as $field ) {
			$value = $values[ $field ] ?? false;
			if ( ! is_bool( $value ) && ! is_string( $value ) && ! is_int( $value ) ) {
				return $this->author_profile_read_error();
			}
			$fields[ $field ] = ! empty( $value );
		}
		return $fields;
	}

	/**
	 * Require the captured driver and its diagnostic to remain current.
	 *
	 * @param mixed $wpdb Database driver captured by the caller.
	 * @param bool  $require_clean Whether the diagnostic must be empty.
	 * @return bool Whether the captured driver and diagnostic are current.
	 * @phpstan-impure Reads the mutable current driver and native diagnostic.
	 */
	private function author_profile_driver_is_current( $wpdb, bool $require_clean = true ): bool {
		if ( ! is_object( $wpdb ) || ( $GLOBALS['wpdb'] ?? null ) !== $wpdb ) {
			return false;
		}

		$diagnostics = get_object_vars( $wpdb );
		if ( ! array_key_exists( 'last_error', $diagnostics ) || ! is_string( $diagnostics['last_error'] ) ) {
			return false;
		}

		return ! $require_clean || '' === $diagnostics['last_error'];
	}

	/**
	 * Bind one read to its entry principal and editor scope without caching policy.
	 *
	 * @param mixed $wpdb Original driver captured before optional callbacks.
	 * @return array{driver:object,principal_id:int,is_editor:bool}|null Stable entry context or refusal.
	 */
	private function capture_author_read_context( $wpdb ): ?array {
		if ( ! is_object( $wpdb ) || ! $this->author_profile_driver_is_current( $wpdb, false ) ) {
			return null;
		}
		$context = array(
			'driver'       => $wpdb,
			'principal_id' => get_current_user_id(),
			'is_editor'    => free_library_is_editor_or_admin(),
		);

		return $this->author_read_context_is_current( $wpdb, $context ) ? $context : null;
	}

	/**
	 * Reprove context after callbacks before further reads or response publication.
	 *
	 * The capability check can itself invoke filters. Check the principal and driver
	 * on both sides; driver identity does not prove physical-session continuity.
	 *
	 * @param mixed $wpdb Original database driver, never a replacement to adopt.
	 * @param array $context Original principal and editor scope.
	 * @param bool  $require_clean Whether the caller's native diagnostic must be empty.
	 * @return bool Whether the same context still owns this read.
	 * @phpstan-param AuthorReadContext $context
	 * @phpstan-impure Reads current authority and its mutable callback dependencies.
	 */
	private function author_read_context_is_current( $wpdb, array $context, bool $require_clean = false ): bool {
		if ( $context['driver'] !== $wpdb || ! $this->author_profile_driver_is_current( $wpdb, $require_clean ) || get_current_user_id() !== $context['principal_id'] ) {
			return false;
		}

		$is_editor = free_library_is_editor_or_admin();
		return $is_editor === $context['is_editor']
			&& $this->author_profile_driver_is_current( $wpdb, $require_clean )
			&& get_current_user_id() === $context['principal_id'];
	}

	/**
	 * Read one author row without treating a failed lookup as absence.
	 *
	 * @param mixed $wpdb          Captured database driver.
	 * @param mixed $authors_table Canonical author table name.
	 * @param mixed $slug          Requested stored slug.
	 * @param bool  $array_output  Whether edit hydration requires an array.
	 * @return mixed Native row, clean absence or the fixed read error.
	 */
	private function read_author_profile_row( $wpdb, $authors_table, $slug, bool $array_output = false ) {
		try {
			if ( ! is_object( $wpdb ) || ! $this->author_profile_driver_is_current( $wpdb, false ) || ! is_string( $authors_table ) || '' === trim( $authors_table ) ) {
				return $this->author_profile_read_error();
			}
			$wpdb->last_error = '';
			if ( ! $this->author_profile_driver_is_current( $wpdb ) ) {
				return $this->author_profile_read_error();
			}

			$author_query = $wpdb->prepare( 'SELECT * FROM %i WHERE slug = %s', $authors_table, $slug );
			if ( ! is_string( $author_query ) || '' === trim( $author_query ) || ! $this->author_profile_driver_is_current( $wpdb ) ) {
				return $this->author_profile_read_error();
			}

			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed SQL is prepared above; its nonempty string, diagnostic and captured driver are checked before this read.
			$author = $wpdb->get_row( $author_query, $array_output ? ARRAY_A : OBJECT );
			if ( ! $this->author_profile_driver_is_current( $wpdb ) || is_wp_error( $author ) ) {
				return $this->author_profile_read_error();
			}
		} catch ( Throwable $error ) {
			return $this->author_profile_read_error();
		}

		return $author;
	}

	/**
	 * The person whose former address this is.
	 *
	 * @param mixed  $wpdb          Captured database driver.
	 * @param mixed  $authors_table Canonical author table.
	 * @param string $slug          Address that no record has now.
	 * @return object|null|WP_Error Person, nobody, or the fixed read error.
	 */
	private function read_former_author_row( $wpdb, $authors_table, string $slug ) {
		$author_id = Free_Library_Author_Addresses::find( $slug );
		if ( null === $author_id ) {
			return null;
		}
		$query = $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $authors_table, $author_id );
		if ( ! is_string( $query ) || '' === trim( $query ) || ! $this->author_profile_driver_is_current( $wpdb ) ) {
			return $this->author_profile_read_error();
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared and admitted above on the captured driver.
		$author = $wpdb->get_row( $query );
		return $this->author_profile_driver_is_current( $wpdb ) ? $author : $this->author_profile_read_error();
	}

	/**
	 * Add what only editors see of a person: certainty, note and all identifiers.
	 *
	 * @param array<string,mixed>      $data        Author projection.
	 * @param object|array<mixed>      $author      Stored row.
	 * @param array<int,mixed>|null    $identifiers Identifiers of a whole page, when read already.
	 * @return array<string,mixed>|WP_Error
	 */
	private function with_editor_certainty( array $data, $author, ?array $identifiers = null ) {
		$row       = (array) $author;
		$author_id = (int) ( $row['id'] ?? 0 );
		if ( null === $identifiers ) {
			$identifiers = Free_Library_Author_Identifiers::of( array( $author_id ) );
			if ( is_wp_error( $identifiers ) ) {
				return $this->author_profile_read_error();
			}
		}
		$data['certainty']      = (string) ( $row['certainty'] ?? 'printed' );
		$data['certainty_note'] = (string) ( $row['certainty_note'] ?? '' );
		// An object, so that none is `{}`.
		$data['identifiers'] = (object) ( $identifiers[ $author_id ] ?? array() );
		return $data;
	}

	/**
	 * Admit the dense edit-alias projection without coercing stored strings.
	 *
	 * @param mixed $aliases Raw edit-alias result.
	 * @return bool Whether every alias has string name and type fields.
	 */
	private function author_profile_aliases_are_valid( $aliases ): bool {
		if ( ! is_array( $aliases ) || ( ! empty( $aliases ) && array_keys( $aliases ) !== range( 0, count( $aliases ) - 1 ) ) ) {
			return false;
		}

		foreach ( $aliases as $alias ) {
			if ( ! is_object( $alias ) ) {
				return false;
			}
			$values = get_object_vars( $alias );
			if (
				! array_key_exists( 'name', $values )
				|| ! array_key_exists( 'type', $values )
				|| ! is_string( $values['name'] )
				|| ! is_string( $values['type'] )
			) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Read the same admitted alias list for full and edit author projections.
	 *
	 * @param mixed $wpdb Captured original database driver.
	 * @param mixed $author_id Canonical positive author identity.
	 * @return array<object>|WP_Error Dense native alias rows or the fixed read error.
	 */
	private function read_author_aliases( $wpdb, $author_id ) {
		$author_id     = $this->author_list_nonnegative_total( $author_id );
		$db_manager    = Free_Library_Database::instance();
		$aliases_table = $db_manager->get_table_name( 'author_aliases' );
		try {
			if ( ! $this->author_profile_driver_is_current( $wpdb, false ) || ! is_string( $aliases_table ) || '' === trim( $aliases_table ) || null === $author_id || $author_id < 1 ) {
				return $this->author_profile_read_error();
			}
			$wpdb->last_error = '';
			if ( ( $GLOBALS['wpdb'] ?? null ) !== $wpdb ) {
				return $this->author_profile_read_error();
			}

			$aliases_query = $wpdb->prepare(
				'SELECT alias_name as name, type FROM %i WHERE author_id = %d',
				$aliases_table,
				$author_id
			);
			if ( ! is_string( $aliases_query ) || '' === trim( $aliases_query ) || ! $this->author_profile_driver_is_current( $wpdb ) ) {
				return $this->author_profile_read_error();
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed SQL is prepared above; its nonempty string, diagnostic and captured driver are checked before this read.
			$aliases = $wpdb->get_results( $aliases_query );
			if ( ! $this->author_profile_driver_is_current( $wpdb ) ) {
				return $this->author_profile_read_error();
			}
		} catch ( Throwable $error ) {
			return $this->author_profile_read_error();
		}

		if ( ! $this->author_profile_aliases_are_valid( $aliases ) ) {
			return $this->author_profile_read_error();
		}
		return $aliases;
	}

	/**
	 * Read an author under the existing discovery and edit boundaries.
	 *
	 * @param WP_REST_Request $request Current REST request.
	 * @return WP_REST_Response|WP_Error Author response or finite refusal.
	 */
	public function get_author( $request ) {
		$input = $this->author_profile_request_input( $request );
		if ( is_wp_error( $input ) ) {
			return $input;
		}
		$wpdb         = $GLOBALS['wpdb'] ?? null;
		$read_context = $this->capture_author_read_context( $wpdb );
		if ( null === $read_context ) {
			return $this->author_profile_read_error();
		}
		$db_manager    = Free_Library_Database::instance();
		$authors_table = $db_manager->get_table_name( 'authors' );
		$slug          = $input['slug'];
		$context       = $input['context'];

		$author = $this->read_author_profile_row( $wpdb, $authors_table, $slug );
		if ( ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
			return $this->author_profile_read_error();
		}
		if ( is_wp_error( $author ) ) {
			return $author;
		}

		if ( null === $author ) {
			// A merged record's address answers for the person who remains,
			// under the same rules of who may see them.
			$author = $this->read_former_author_row( $wpdb, $authors_table, $slug );
			if ( ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
				return $this->author_profile_read_error();
			}
			if ( is_wp_error( $author ) ) {
				return $author;
			}
		}

		if ( null === $author ) {
			return new WP_Error( 'rest_author_not_found', __( 'Invalid author slug.', 'free-library' ), array( 'status' => 404 ) );
		}

		$author_fields = $this->author_profile_read_fields( $author );
		if ( is_wp_error( $author_fields ) ) {
			return $author_fields;
		}

		$lms_courses = function_exists( 'free_library_get_author_lms_courses' )
			? free_library_get_author_lms_courses( $author_fields['id'] )
			: array();
		$lms_courses = $this->normalize_author_lms_courses( $lms_courses );
		if ( ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
			return $this->author_profile_read_error();
		}

		if ( ! $read_context['is_editor'] && empty( $lms_courses ) ) {
			$can_discover = $this->current_principal_can_discover_author( $author_fields['id'] );
			if ( ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
				return $this->author_profile_read_error();
			}
			if ( is_wp_error( $can_discover ) ) {
				return $this->author_profile_read_error();
			}
			if ( ! $can_discover ) {
				return new WP_Error( 'rest_author_not_found', __( 'Invalid author slug.', 'free-library' ), array( 'status' => 404 ) );
			}
		}

		if ( 'edit' === $context && $read_context['is_editor'] ) {
			if ( ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
				return $this->author_profile_read_error();
			}
			$data = $this->prepare_item_for_edit_response( (array) $author, $read_context );
			if ( ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
				return $this->author_profile_read_error();
			}
			if ( is_wp_error( $data ) ) {
				return $data;
			}
		} else {
			$author_for_response = (object) $author;
			$data                = $this->prepare_item_for_response( $author_for_response, $request, 'view', $read_context );
			if ( ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
				return $this->author_profile_read_error();
			}
			if ( is_wp_error( $data ) ) {
				return $data;
			}
			$data = $this->prepare_response_for_collection( $data );
			if ( ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
				return $this->author_profile_read_error();
			}
		}

		if ( is_array( $data ) && $read_context['is_editor'] && 'edit' !== $context && $request->get_param( 'editor_fields' ) ) {
			// For agents, which read the public projection but may see more.
			$data = $this->with_editor_certainty( $data, $author );
			if ( is_wp_error( $data ) ) {
				return $data;
			}
		}

		if ( is_array( $data ) ) {
			$data['lms_courses'] = $lms_courses;
		}

		return new WP_REST_Response( $data, 200 );
	}

	/**
	 * Admit an optional provider's course projection without trusting its shape.
	 *
	 * @param mixed $courses Raw provider result.
	 * @return array<array-key,mixed> Existing opaque array or empty fallback.
	 */
	private function normalize_author_lms_courses( $courses ): array {
		return is_array( $courses ) ? $courses : array();
	}

	/**
	 * Require one attributable work visible to the same request principal.
	 *
	 * Anonymous callers retain the fixed anonymous-index boundary. Approved
	 * members use the canonical actor-sensitive item reader so direct grants,
	 * ownership, groups, and the subsidiary-parent relation cannot disagree
	 * between the author record and its resource list. A person whom only the
	 * contents lists of such works name has a page too.
	 *
	 * @param int $author_id Canonical bibliographic author ID.
	 * @return bool|WP_Error
	 */
	private function current_principal_can_discover_author( $author_id ) {
		if ( ! free_library_current_user_has_member_access() ) {
			$items = free_library_get_public_catalogue_items_for_seo(
				array(
					'author_id' => $author_id,
					'limit'     => 1,
					'top_level' => false,
				)
			);
			return ! empty( $items ) ? true : Free_Library_Author_Page_Rule::has_contents_entries( $author_id );
		}

		if ( ! class_exists( 'Free_Library_Item_Read_Service' ) ) {
			require_once dirname( __DIR__ ) . '/services/class-free-library-item-read-service.php';
		}
		$result = ( new Free_Library_Item_Read_Service() )->get_items(
			array(
				'bibliographic_author_ids' => array( $author_id ),
				'page'                     => 1,
				'per_page'                 => 1,
			)
		);

		$has_items = is_array( $result )
			&& isset( $result['data'] )
			&& is_array( $result['data'] )
			&& ! empty( $result['data'] );

		return $has_items ? true : Free_Library_Author_Page_Rule::has_contents_entries( $author_id );
	}

	/**
	 * Prepare the current public or editor author projection.
	 *
	 * @param object          $author Canonical author row.
	 * @param WP_REST_Request $request Current REST request.
	 * @param string          $context Existing view or directory projection.
	 * @param array|null      $read_context Original outer read binding, when present.
	 * @param array<string,mixed>|null $preloaded Optional list-batch aliases and contributions by author ID.
	 * @return WP_REST_Response|WP_Error Author projection with links or a finite read error.
	 * @phpstan-param AuthorReadContext|null $read_context
	 */
	protected function prepare_item_for_response( $author, $request, $context = 'view', ?array $read_context = null, ?array $preloaded = null ) {
		$preloaded    = is_array( $preloaded ) ? $preloaded : array();
		$read_context = $read_context ?? $this->capture_author_read_context( $GLOBALS['wpdb'] ?? null );
		if ( null === $read_context ) {
			return $this->author_profile_read_error();
		}
		$wpdb = $read_context['driver'];
		if ( ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
			return $this->author_profile_read_error();
		}
		$fields = $this->author_profile_read_fields( $author );
		if ( is_wp_error( $fields ) ) {
			return $fields;
		}
		$data = (array) $author;

		$data['override_bio']   = $fields['override_bio'];
		$data['override_photo'] = $fields['override_photo'];
		$data['is_structured']  = $fields['is_structured'];

		if ( 'directory' !== $context ) {
			if ( array_key_exists( 'aliases', $preloaded ) ) {
				$aliases = $preloaded['aliases'];
				if ( ! $this->author_profile_aliases_are_valid( $aliases ) ) {
					return $this->author_profile_read_error();
				}
			} else {
				$aliases = $this->read_author_aliases( $wpdb, $fields['id'] );
				if ( ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
					return $this->author_profile_read_error();
				}
				if ( is_wp_error( $aliases ) ) {
					return $aliases;
				}
			}
			$data['aliases'] = $aliases;

			$certainty = $data['certainty'] ?? 'printed';
			$known     = $preloaded['identifiers'] ?? null;
			if ( null === $known ) {
				$known = 'confirmed' === $certainty ? Free_Library_Author_Identifiers::of( array( $fields['id'] ) ) : array();
				if ( is_wp_error( $known ) || ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
					return $this->author_profile_read_error();
				}
			}
			$data['identifiers'] = Free_Library_Author_Identifiers::published( $certainty, $known[ $fields['id'] ] ?? array() );
		}

		$data['network_user_name']   = '';
		$data['network_user_avatar'] = '';
		$data['network_user_link']   = '';

		// Photo URL Logic.
		$photo_url = '';
		if ( ( 'network' === $fields['author_type'] && $data['override_photo'] ) || 'custom' === $fields['author_type'] ) {
			if ( ! empty( $fields['photo_path'] ) ) {
				$photo_url = free_library_get_local_file_url( $fields['photo_path'] );
			}
		} elseif ( 'network' === $fields['author_type'] && ! empty( $fields['network_user_id'] ) && function_exists( 'bp_is_active' ) ) {
			$photo_url = Free_Library_Author_Response_Projection::avatar_value( Free_Library_Creator_Presentation_Adapter::full_avatar_url( $fields['network_user_id'] ) );
		}
		if ( ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
			return $this->author_profile_read_error();
		}
		$data['photo_url'] = $photo_url;

		// User details and link logic.
		if ( 'network' === $fields['author_type'] && ! empty( $fields['network_user_id'] ) ) {
			$user_id = $fields['network_user_id'];
			$user    = get_userdata( $user_id );
			if ( ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
				return $this->author_profile_read_error();
			}

			if ( $user ) {
				$data['network_user_name'] = $user->display_name;

				$data['network_user_link'] = Free_Library_Directory_Adapter::public_author_profile_url( $user_id );
				if ( ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
					return $this->author_profile_read_error();
				}

				// This local avatar field is still empty after its initialization above.
				$data['network_user_avatar'] = Free_Library_Author_Response_Projection::avatar_value( Free_Library_Creator_Presentation_Adapter::thumbnail_avatar_url( $user_id ) );
				if ( ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
					return $this->author_profile_read_error();
				}
			}
		}

		// Bio.
		$bio = '';
		if ( ( 'network' === $fields['author_type'] && $data['override_bio'] ) || 'custom' === $fields['author_type'] ) {
			$bio = wpautop( wp_kses_post( stripslashes( $fields['bio'] ) ) );
		} elseif ( 'network' === $fields['author_type'] && ! empty( $fields['network_user_id'] ) ) {
			$bp_bio                = '';
			$bp_bio_hidden         = false;
			$has_profile_component = function_exists( 'bp_is_active' ) && bp_is_active( 'xprofile' );
			if ( ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
				return $this->author_profile_read_error();
			}
			if ( $has_profile_component ) {
				$bio_field_name = get_option( 'free_library_bp_bio_field_name', 'Bio' );
				if ( ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
					return $this->author_profile_read_error();
				}

				if ( function_exists( 'bp_get_profile_field_data' ) && ! empty( $bio_field_name ) ) {
					if ( ! Free_Library_Creator_Presentation_Adapter::profile_field_is_visible( $fields['network_user_id'], $bio_field_name ) ) {
						$bp_bio_hidden = true;
					} else {
						$bp_bio = Free_Library_Creator_Presentation_Adapter::profile_field_value( $fields['network_user_id'], $bio_field_name );
					}
				}
			}
			if ( ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
				return $this->author_profile_read_error();
			}
			if ( ! $bp_bio_hidden && empty( $bp_bio ) ) {
				$bp_bio = Free_Library_Creator_Presentation_Adapter::wordpress_biography_is_visible( $fields['network_user_id'] ) ? get_the_author_meta( 'description', $fields['network_user_id'] ) : '';
			}
			if ( ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
				return $this->author_profile_read_error();
			}
			if ( ! Free_Library_Author_Response_Projection::biography_value_is_supported( $bp_bio ) ) {
				return $this->author_profile_read_error();
			}
			$bio = wpautop( wp_kses_post( $bp_bio ) );
		}
		if ( ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
			return $this->author_profile_read_error();
		}
		$data['bio'] = $bio;

		$data['permalink'] = free_library_get_author_permalink( $fields['slug'] );
		if ( ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
			return $this->author_profile_read_error();
		}

		if ( 'directory' !== $context ) {
			if ( array_key_exists( 'toc_contributions', $preloaded ) ) {
				if ( ! is_array( $preloaded['toc_contributions'] ) || ! array_is_list( $preloaded['toc_contributions'] ) ) {
					return $this->author_profile_read_error();
				}
				$contributions = $preloaded['toc_contributions'];
			} else {
				$contributions = $this->get_published_toc_contributions( $fields['id'], $wpdb, $read_context );
				if ( is_wp_error( $contributions ) ) {
					return $contributions;
				}
			}
			$data['toc_contributions'] = $contributions;
		}

		if ( ! $read_context['is_editor'] ) {
			foreach ( array(
				'network_user_id',
				'photo_path',
				'og_photo_path',
				'override_bio',
				'override_photo',
			) as $internal_field ) {
				unset( $data[ $internal_field ] );
			}
		}

		$response = new WP_REST_Response( Free_Library_Author_Response_Projection::profile( $data ) );
		$response->add_links( $this->prepare_links( $author ) );
		if ( ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
			return $this->author_profile_read_error();
		}

		return $response;
	}

	/**
	 * Hydrate the existing editor-only form projection.
	 *
	 * @param array<string,mixed> $data Current author projection.
	 * @param array|null          $read_context Original outer read binding, when present.
	 * @return array<string,mixed>|WP_Error Editor fields or missing-author error.
	 * @phpstan-param AuthorReadContext|null $read_context
	 */
	protected function prepare_item_for_edit_response( $data, ?array $read_context = null ) {
		$read_context = $read_context ?? $this->capture_author_read_context( $GLOBALS['wpdb'] ?? null );
		if ( null === $read_context ) {
			return $this->author_profile_read_error();
		}
		$wpdb = $read_context['driver'];
		if ( ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
			return $this->author_profile_read_error();
		}
		$db_manager    = Free_Library_Database::instance();
		$authors_table = $db_manager->get_table_name( 'authors' );
		$identity      = $this->author_profile_identity( $data );
		if ( null === $identity || ! $this->author_profile_driver_is_current( $wpdb, false ) ) {
			return $this->author_profile_read_error();
		}

		$author_data_raw = $this->read_author_profile_row( $wpdb, $authors_table, $identity['slug'], true );
		if ( ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
			return $this->author_profile_read_error();
		}
		if ( is_wp_error( $author_data_raw ) ) {
			return $author_data_raw;
		}

		if ( null === $author_data_raw ) {
			return new WP_Error( 'rest_author_not_found', __( 'Invalid author slug.', 'free-library' ), array( 'status' => 404 ) );
		}
		if ( ! is_array( $author_data_raw ) ) {
			return $this->author_profile_read_error();
		}
		$fields = $this->author_profile_read_fields( $author_data_raw );
		if ( is_wp_error( $fields ) ) {
			return $fields;
		}
		if ( $identity['id'] !== $fields['id'] || $identity['slug'] !== $fields['slug'] ) {
			return $this->author_profile_read_error();
		}

		$author_data = array(
			'id'                  => $fields['id'],
			'slug'                => $fields['slug'],
			'name'                => stripslashes( $fields['name'] ),
			'author_type'         => $fields['author_type'],
			'network_user_id'     => $fields['network_user_id'],
			'bio'                 => stripslashes( $fields['bio'] ),
			'override_bio'        => $fields['override_bio'],
			'photo_path'          => $fields['photo_path'],
			'og_photo_path'       => $fields['og_photo_path'],
			'override_photo'      => $fields['override_photo'],
			'entity_type'         => $fields['entity_type'],
			'is_structured'       => $fields['is_structured'],
			'honorific_prefix'    => $fields['honorific_prefix'],
			'first_name'          => $fields['first_name'],
			'middle_name'         => $fields['middle_name'],
			'last_name_prefix'    => $fields['last_name_prefix'],
			'last_name'           => $fields['last_name'],
			'honorific_suffix'    => $fields['honorific_suffix'],
			'date_of_birth'       => $fields['date_of_birth'],
			'date_of_death'       => $fields['date_of_death'],
			'photo_url'           => '',
			'network_user_avatar' => '',
			'network_user_name'   => '',
		);

		if ( 'network' === $author_data['author_type'] && ! empty( $author_data['network_user_id'] ) ) {
			if ( ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
				return $this->author_profile_read_error();
			}
			$user = get_userdata( $author_data['network_user_id'] );
			if ( ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
				return $this->author_profile_read_error();
			}
			if ( $user ) {
				$author_data['network_user_name']   = $user->display_name;
				$author_data['network_user_avatar'] = Free_Library_Author_Response_Projection::avatar_value( Free_Library_Creator_Presentation_Adapter::thumbnail_avatar_url( $user->ID ) );
				if ( ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
					return $this->author_profile_read_error();
				}
			}
		}

		$aliases = $this->read_author_aliases( $wpdb, $author_data['id'] );
		if ( ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
			return $this->author_profile_read_error();
		}
		if ( is_wp_error( $aliases ) ) {
			return $aliases;
		}
		$author_data['aliases'] = $aliases;

		if ( 'custom' === $author_data['author_type'] || $author_data['override_photo'] ) {
			if ( ! empty( $author_data['photo_path'] ) ) {
				if ( ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
					return $this->author_profile_read_error();
				}
				$author_data['photo_url'] = free_library_get_local_file_url( $author_data['photo_path'] );
				if ( ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
					return $this->author_profile_read_error();
				}
			}
		} elseif ( 'network' === $author_data['author_type'] && ! empty( $author_data['network_user_avatar'] ) ) {
			$author_data['photo_url'] = $author_data['network_user_avatar'];
		}

		if ( ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
			return $this->author_profile_read_error();
		}
		$contributions = $this->get_published_toc_contributions( (int) $author_data['id'], $wpdb, $read_context );
		if ( is_wp_error( $contributions ) ) {
			return $contributions;
		}
		$author_data['toc_contributions'] = $contributions;
		$author_data                      = $this->with_editor_certainty( $author_data, $author_data_raw );
		if ( is_wp_error( $author_data ) || ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
			return $this->author_profile_read_error();
		}

		return $author_data;
	}

	/**
	 * Probe the optional metadata policy before publishing contribution links.
	 *
	 * @param string $policy_class Optional policy class name.
	 * @return bool Whether the existing metadata method is present.
	 */
	private function has_toc_metadata_policy( string $policy_class ): bool {
		return class_exists( $policy_class ) && method_exists( $policy_class, 'decide_item_metadata_view' );
	}

	/**
	 * Batch-load aliases for a page of canonical authors.
	 *
	 * @param mixed     $wpdb Captured database driver.
	 * @param list<int> $author_ids Positive author identities.
	 * @param array     $read_context Original preparation principal and editor scope.
	 * @return array<int,list<object>>|WP_Error Alias rows grouped by author ID or a finite profile read error.
	 * @phpstan-param AuthorReadContext $read_context
	 */
	private function read_author_aliases_for_ids( $wpdb, array $author_ids, array $read_context ) {
		$ids = array();
		foreach ( $author_ids as $author_id ) {
			$id = (int) $author_id;
			if ( $id > 0 ) {
				$ids[ $id ] = true;
			}
		}
		$ids = array_keys( $ids );
		sort( $ids, SORT_NUMERIC );
		if ( empty( $ids ) ) {
			return array();
		}
		try {
			if ( ! $this->author_read_context_is_current( $wpdb, $read_context, true ) ) {
				return $this->author_profile_read_error();
			}
			$db_manager    = Free_Library_Database::instance();
			$aliases_table = $db_manager->get_table_name( 'author_aliases' );
			if ( ! is_string( $aliases_table ) || '' === trim( $aliases_table ) || ! is_object( $wpdb ) || ! $this->author_read_context_is_current( $wpdb, $read_context, true ) ) {
				return $this->author_profile_read_error();
			}
			$wpdb->last_error = '';
			$placeholders     = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The fixed table identifier and generated integer placeholders are prepared; every requested author ID remains a typed replacement.
			$query            = $wpdb->prepare( 'SELECT author_id, alias_name as name, type FROM %i WHERE author_id IN (' . $placeholders . ') ORDER BY author_id ASC, id ASC', $aliases_table, ...$ids );
			if ( ! is_string( $query ) || '' === trim( $query ) || ! $this->author_read_context_is_current( $wpdb, $read_context, true ) ) {
				return $this->author_profile_read_error();
			}
			$wpdb->last_error = '';
			$rows             = $wpdb->get_results( $query );
			// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			if ( ! $this->author_read_context_is_current( $wpdb, $read_context, true ) || ! is_array( $rows ) || ! array_is_list( $rows ) ) {
				return $this->author_profile_read_error();
			}
			$grouped = array_fill_keys( $ids, array() );
			foreach ( $rows as $row ) {
				if ( ! is_object( $row ) || stdClass::class !== get_class( $row ) ) {
					return $this->author_profile_read_error();
				}
				$values = get_object_vars( $row );
				if ( ! array_key_exists( 'author_id', $values ) || ! array_key_exists( 'name', $values ) || ! array_key_exists( 'type', $values ) ) {
					return $this->author_profile_read_error();
				}
				$author_id = $this->author_list_nonnegative_total( $values['author_id'] );
				if ( null === $author_id || $author_id < 1 || ! in_array( $author_id, $ids, true ) || ! is_string( $values['name'] ) || ! is_string( $values['type'] ) ) {
					return $this->author_profile_read_error();
				}
				$grouped[ $author_id ][] = (object) array(
					'name' => $values['name'],
					'type' => $values['type'],
				);
			}
			return $grouped;
		} catch ( Throwable $error ) {
			return $this->author_profile_read_error();
		}
	}

	/**
	 * Batch-load and policy-filter published TOC contributions for a page of authors.
	 *
	 * @param list<int> $author_ids Positive author identities.
	 * @param mixed     $wpdb Captured database driver.
	 * @param array     $read_context Original preparation principal and editor scope.
	 * @return array<int,list<array<string,mixed>>>|WP_Error Contributions by author ID or a finite profile read error.
	 * @phpstan-param AuthorReadContext $read_context
	 */
	private function get_published_toc_contributions_for_authors( array $author_ids, $wpdb, array $read_context ) {
		$ids = array();
		foreach ( $author_ids as $author_id ) {
			$id = (int) $author_id;
			if ( $id > 0 ) {
				$ids[ $id ] = true;
			}
		}
		$ids = array_keys( $ids );
		sort( $ids, SORT_NUMERIC );
		if ( empty( $ids ) ) {
			return array();
		}
		$empty = array_fill_keys( $ids, array() );
		try {
			if ( ! $this->author_read_context_is_current( $wpdb, $read_context, true ) ) {
				return $this->author_profile_read_error();
			}
			if ( ! class_exists( 'Free_Library_Version_TOC_Service' ) || ! $this->author_read_context_is_current( $wpdb, $read_context, true ) ) {
				return $empty;
			}
			$has_policy = $this->has_toc_metadata_policy( 'Free_Library_Policy_Service' );
			if ( ! $this->author_read_context_is_current( $wpdb, $read_context, true ) ) {
				return $this->author_profile_read_error();
			}
			if ( ! $has_policy ) {
				return $empty;
			}
			$toc_service = new Free_Library_Version_TOC_Service();
			if ( ! $this->author_read_context_is_current( $wpdb, $read_context, true ) ) {
				return $this->author_profile_read_error();
			}
			$entries_by_author = $this->read_published_toc_entries_for_authors( $toc_service, $ids, $wpdb, $read_context );
			if ( is_wp_error( $entries_by_author ) ) {
				return $entries_by_author;
			}
			$item_ids = array();
			foreach ( $entries_by_author as $entries ) {
				foreach ( $entries as $entry ) {
					if ( ! isset( $entry['item_id'] ) || ! is_int( $entry['item_id'] ) || $entry['item_id'] < 1 ) {
						return $this->author_profile_read_error();
					}
					$item_ids[ $entry['item_id'] ] = true;
				}
			}
			if ( empty( $item_ids ) ) {
				return $empty;
			}
			$item_ids = array_keys( $item_ids );
			sort( $item_ids, SORT_NUMERIC );
			$db_manager = Free_Library_Database::instance();
			if ( ! $this->author_read_context_is_current( $wpdb, $read_context, true ) ) {
				return $this->author_profile_read_error();
			}
			$items_table = $db_manager->get_table_name( 'items' );
			if ( ! is_string( $items_table ) || '' === trim( $items_table ) || ! $this->author_read_context_is_current( $wpdb, $read_context, true ) ) {
				return $this->author_profile_read_error();
			}
			$items = $this->read_toc_contribution_item_rows( $wpdb, $items_table, $item_ids, $read_context );
			if ( is_wp_error( $items ) ) {
				return $items;
			}
			$results = array_fill_keys( $ids, array() );
			foreach ( $entries_by_author as $author_id => $entries ) {
				if ( ! isset( $results[ $author_id ] ) ) {
					return $this->author_profile_read_error();
				}
				foreach ( $entries as $entry ) {
					if ( ! isset( $entry['item_id'] ) || ! is_int( $entry['item_id'] ) ) {
						return $this->author_profile_read_error();
					}
					$item = $items[ $entry['item_id'] ] ?? null;
					if ( null === $item ) {
						continue;
					}
					if ( ! $this->author_read_context_is_current( $wpdb, $read_context, true ) ) {
						return $this->author_profile_read_error();
					}
					/**
					 * Admit the actual policy acknowledgment before using its allow flag.
					 *
					 * @var mixed $decision
					 */
					$decision = Free_Library_Policy_Service::decide_item_metadata_view( $item, '' );
					if ( ! $this->author_read_context_is_current( $wpdb, $read_context, true ) || ! is_array( $decision ) || ! array_key_exists( 'allowed', $decision ) || ! is_bool( $decision['allowed'] ) ) {
						return $this->author_profile_read_error();
					}
					if ( ! $decision['allowed'] ) {
						continue;
					}
					$publication_allowed = Free_Library_Policy_Service::allows_publication_state( $item, $read_context['principal_id'] );
					if ( ! $this->author_read_context_is_current( $wpdb, $read_context, true ) ) {
						return $this->author_profile_read_error();
					}
					if ( true === $publication_allowed ) {
						$results[ $author_id ][] = $entry;
					}
				}
			}
			return $results;
		} catch ( Throwable $error ) {
			return $this->author_profile_read_error();
		}
	}

	/**
	 * Read verified published TOC entries for a page of authors with bounded queries per table.
	 *
	 * @param object    $toc_service Current TOC service instance.
	 * @param list<int> $author_ids Positive author identities.
	 * @param mixed     $wpdb Captured database driver.
	 * @param array     $read_context Original preparation principal and editor scope.
	 * @return array<int,list<array<string,mixed>>>|WP_Error Raw service-shaped contributions by author ID or a finite profile read error.
	 * @phpstan-param AuthorReadContext $read_context
	 */
	private function read_published_toc_entries_for_authors( $toc_service, array $author_ids, $wpdb, array $read_context ) {
		$empty = array_fill_keys( $author_ids, array() );
		try {
			if ( ! is_object( $wpdb ) || ! $this->author_read_context_is_current( $wpdb, $read_context, true ) ) {
				return $this->author_profile_read_error();
			}
			$wpdb->last_error = '';
			$schema           = $toc_service->toc_authors_schema_status();
			if ( ! $this->author_read_context_is_current( $wpdb, $read_context, true ) || ! is_array( $schema ) ) {
				return $this->author_profile_read_error();
			}
			foreach ( array( 'table', 'columns', 'ready', 'probe_failed' ) as $key ) {
				if ( ! array_key_exists( $key, $schema ) || ! is_bool( $schema[ $key ] ) ) {
					return $this->author_profile_read_error();
				}
			}
			if ( $schema['probe_failed'] || ( $schema['ready'] && ( ! $schema['table'] || ! $schema['columns'] ) ) ) {
				return $this->author_profile_read_error();
			}
			if ( ! $schema['ready'] ) {
				return $empty;
			}
			$relations_table = $toc_service->toc_authors_table_name();
			if ( ! is_string( $relations_table ) || '' === trim( $relations_table ) || ! $this->author_read_context_is_current( $wpdb, $read_context, true ) ) {
				return $this->author_profile_read_error();
			}
			$db_manager = class_exists( 'Free_Library_Database' ) ? Free_Library_Database::instance() : null;
			if ( ! $this->author_read_context_is_current( $wpdb, $read_context, true ) ) {
				return $this->author_profile_read_error();
			}
			$prefix         = isset( $wpdb->prefix ) ? (string) $wpdb->prefix : 'wp_';
			$versions_table = null !== $db_manager ? $db_manager->get_table_name( 'item_versions' ) : $prefix . 'free_library_item_versions';
			$items_table    = null !== $db_manager ? $db_manager->get_table_name( 'items' ) : $prefix . 'free_library_items';
			$tocs_table     = $toc_service->table_name();
			foreach ( array( $versions_table, $items_table, $tocs_table ) as $table ) {
				if ( ! is_string( $table ) || '' === trim( $table ) || ! $this->author_read_context_is_current( $wpdb, $read_context, true ) ) {
					return $this->author_profile_read_error();
				}
			}
			$limit        = 50 * count( $author_ids );
			$placeholders = implode( ',', array_fill( 0, count( $author_ids ), '%d' ) );
			// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- All four table identifiers, the generated integer placeholders and the bounded limit are prepared; every author ID and the limit remain typed replacements.
			$query        = $wpdb->prepare(
				'SELECT r.author_id, r.version_id, r.toc_entry_id, r.author_role, r.display_name, v.item_id, i.title AS item_title, i.slug AS item_slug FROM %i r INNER JOIN %i v ON v.id = r.version_id INNER JOIN %i i ON i.id = v.item_id INNER JOIN %i t ON t.version_id = r.version_id WHERE r.author_id IN (' . $placeholders . ") AND r.entry_state = 'published' AND v.item_id > 0 AND v.readiness_status = 'ready' ORDER BY r.author_id ASC, r.version_id ASC, r.id ASC LIMIT %d",
				$relations_table,
				$versions_table,
				$items_table,
				$tocs_table,
				...array_merge( $author_ids, array( $limit ) )
			);
			if ( ! is_string( $query ) || '' === trim( $query ) || ! $this->author_read_context_is_current( $wpdb, $read_context, true ) ) {
				return $this->author_profile_read_error();
			}
			$wpdb->last_error = '';
			$rows             = $wpdb->get_results( $query );
			// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			if ( ! $this->author_read_context_is_current( $wpdb, $read_context, true ) || ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) > $limit ) {
				return $this->author_profile_read_error();
			}
			$grouped      = array_fill_keys( $author_ids, array() );
			$version_ids  = array();
			foreach ( $rows as $row ) {
				if ( ! is_object( $row ) || stdClass::class !== get_class( $row ) ) {
					return $this->author_profile_read_error();
				}
				$values = get_object_vars( $row );
				foreach ( array( 'author_id', 'version_id', 'toc_entry_id', 'author_role', 'display_name', 'item_id', 'item_title', 'item_slug' ) as $key ) {
					if ( ! array_key_exists( $key, $values ) ) {
						return $this->author_profile_read_error();
					}
				}
				$author_id = $this->author_list_nonnegative_total( $values['author_id'] );
				$version_id = $this->author_list_nonnegative_total( $values['version_id'] );
				$item_id    = $this->author_list_nonnegative_total( $values['item_id'] );
				if (
					null === $author_id || $author_id < 1 || ! in_array( $author_id, $author_ids, true )
					|| null === $version_id || $version_id < 1
					|| null === $item_id || $item_id < 1
					|| ! is_string( $values['toc_entry_id'] ) || ! is_string( $values['author_role'] )
					|| ! is_string( $values['item_title'] ) || ! is_string( $values['item_slug'] )
					|| ( null !== $values['display_name'] && ! is_string( $values['display_name'] ) )
				) {
					return $this->author_profile_read_error();
				}
				if ( count( $grouped[ $author_id ] ) >= 50 ) {
					continue;
				}
				$grouped[ $author_id ][] = array(
					'version_id'   => $version_id,
					'toc_entry_id' => $values['toc_entry_id'],
					'author_role'  => $values['author_role'],
					'display_name' => $values['display_name'],
					'item_id'      => $item_id,
					'item_title'   => $values['item_title'],
					'item_slug'    => $values['item_slug'],
				);
				$version_ids[ $version_id ] = true;
			}
			if ( empty( $version_ids ) ) {
				return $empty;
			}
			$version_ids = array_keys( $version_ids );
			sort( $version_ids, SORT_NUMERIC );
			$version_rows = $this->read_toc_contribution_version_rows( $wpdb, $versions_table, $version_ids, $read_context );
			if ( is_wp_error( $version_rows ) ) {
				return $version_rows;
			}
			$candidates = array();
			foreach ( $grouped as $relations ) {
				foreach ( $relations as $relation ) {
					$version_id = $relation['version_id'];
					$version    = $version_rows[ $version_id ] ?? null;
					if ( null === $version ) {
						continue;
					}
					$version_values = get_object_vars( $version );
					$version_item   = $this->author_list_nonnegative_total( $version_values['item_id'] ?? 0 );
					if ( null === $version_item || $version_item !== $relation['item_id'] ) {
						continue;
					}
					if ( 'ready' !== strtolower( (string) ( $version_values['readiness_status'] ?? '' ) ) ) {
						continue;
					}
					if ( '' === $this->toc_contribution_version_format( $version ) ) {
						continue;
					}
					$candidates[ $version_id ] = $version;
				}
			}
			if ( empty( $candidates ) ) {
				return $empty;
			}
			$wpdb->last_error = '';
			$toc_status       = $toc_service->schema_status();
			if ( ! $this->author_read_context_is_current( $wpdb, $read_context, true ) || ! is_array( $toc_status ) ) {
				return $this->author_profile_read_error();
			}
			foreach ( array( 'table', 'columns', 'primary_key', 'ready', 'probe_failed' ) as $key ) {
				if ( ! array_key_exists( $key, $toc_status ) || ! is_bool( $toc_status[ $key ] ) ) {
					return $this->author_profile_read_error();
				}
			}
			if ( $toc_status['probe_failed'] || ( $toc_status['ready'] && ( ! $toc_status['table'] || ! $toc_status['columns'] || ! $toc_status['primary_key'] ) ) ) {
				return $this->author_profile_read_error();
			}
			if ( ! $toc_status['ready'] ) {
				return $empty;
			}
			$candidate_ids = array_keys( $candidates );
			sort( $candidate_ids, SORT_NUMERIC );
			$toc_rows = $this->read_toc_contribution_toc_rows( $wpdb, $tocs_table, $candidate_ids, $read_context );
			if ( is_wp_error( $toc_rows ) ) {
				return $toc_rows;
			}
			$publications = array();
			foreach ( $candidates as $version_id => $version ) {
				$toc_row = $toc_rows[ $version_id ] ?? null;
				if ( null === $toc_row ) {
					continue;
				}
				$toc_values = get_object_vars( $toc_row );
				$published  = (string) ( $toc_values['published_json'] ?? '' );
				if ( '' === $published || '[]' === trim( $published ) ) {
					continue;
				}
				$fingerprint = $toc_service->source_fingerprint( $version );
				if ( ! is_string( $fingerprint ) || ! $this->author_read_context_is_current( $wpdb, $read_context, true ) ) {
					return $this->author_profile_read_error();
				}
				if ( ! hash_equals( (string) ( $toc_values['published_source_fingerprint'] ?? '' ), $fingerprint ) ) {
					continue;
				}
				$content_hash = (string) ( $toc_values['published_content_hash'] ?? '' );
				$entries      = $toc_service->verify_stored_entries( $published, $content_hash );
				if ( ! $this->author_read_context_is_current( $wpdb, $read_context, true ) || ( null !== $entries && ! is_array( $entries ) ) ) {
					return $this->author_profile_read_error();
				}
				if ( is_array( $entries ) ) {
					$publications[ $version_id ] = $entries;
				}
			}
			if ( empty( $publications ) ) {
				return $empty;
			}
			$results = array_fill_keys( $author_ids, array() );
			foreach ( $grouped as $author_id => $relations ) {
				foreach ( $relations as $relation ) {
					$entries = $publications[ $relation['version_id'] ] ?? null;
					if ( null === $entries ) {
						continue;
					}
					$entry = $this->find_toc_contribution_entry( $entries, $relation['toc_entry_id'] );
					if ( null === $entry ) {
						continue;
					}
					$linked = false;
					foreach ( (array) ( $entry['contributors'] ?? array() ) as $contributor ) {
						if ( is_array( $contributor ) && (int) ( $contributor['author_id'] ?? 0 ) === $author_id && (string) ( $contributor['role'] ?? '' ) === $relation['author_role'] ) {
							$linked = true;
							break;
						}
					}
					if ( ! $linked ) {
						continue;
					}
					$item_url = '';
					if ( '' !== $relation['item_slug'] ) {
						if ( function_exists( 'free_library_get_item_permalink_from_slug' ) ) {
							$item_url = (string) free_library_get_item_permalink_from_slug( $relation['item_slug'] );
						} elseif ( function_exists( 'free_library_get_item_permalink' ) ) {
							$item_url = (string) free_library_get_item_permalink( $relation['item_slug'] );
						}
					}
					$target    = is_array( $entry['target'] ?? null ) ? $entry['target'] : array();
					$results[ $author_id ][] = array(
						'item_id'      => $relation['item_id'],
						'item_title'   => stripslashes( $relation['item_title'] ),
						'item_slug'    => $relation['item_slug'],
						'item_url'     => $item_url,
						'version_id'   => $relation['version_id'],
						'toc_entry_id' => $relation['toc_entry_id'],
						'entry_label'  => (string) ( $entry['label'] ?? '' ),
						'entry_role'   => $relation['author_role'],
						'display_name' => isset( $relation['display_name'] ) ? stripslashes( (string) $relation['display_name'] ) : '',
						'page'         => isset( $target['page'] ) ? (int) $target['page'] : 0,
						'page_label'   => (string) ( $target['page_label'] ?? '' ),
						'href'         => (string) ( $target['href'] ?? '' ),
					);
				}
			}
			return $results;
		} catch ( Throwable $error ) {
			return $this->author_profile_read_error();
		}
	}

	/**
	 * Batch-load admitted version rows for contribution candidates.
	 *
	 * @param mixed     $wpdb Captured database driver.
	 * @param string    $versions_table Canonical item versions table.
	 * @param list<int> $version_ids Positive version identities.
	 * @param array     $read_context Original preparation principal and editor scope.
	 * @return array<int,stdClass>|WP_Error Version rows by version ID or a finite profile read error.
	 * @phpstan-param AuthorReadContext $read_context
	 */
	private function read_toc_contribution_version_rows( $wpdb, string $versions_table, array $version_ids, array $read_context ) {
		if ( empty( $version_ids ) ) {
			return array();
		}
		try {
			if ( ! is_object( $wpdb ) || ! $this->author_read_context_is_current( $wpdb, $read_context, true ) ) {
				return $this->author_profile_read_error();
			}
			$wpdb->last_error = '';
			$placeholders     = implode( ',', array_fill( 0, count( $version_ids ), '%d' ) );
			// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The fixed table identifier and generated integer placeholders are prepared; every version ID remains a typed replacement.
			$query            = $wpdb->prepare( 'SELECT * FROM %i WHERE id IN (' . $placeholders . ')', $versions_table, ...$version_ids );
			if ( ! is_string( $query ) || '' === trim( $query ) || ! $this->author_read_context_is_current( $wpdb, $read_context, true ) ) {
				return $this->author_profile_read_error();
			}
			$wpdb->last_error = '';
			$rows             = $wpdb->get_results( $query );
			// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			if ( ! $this->author_read_context_is_current( $wpdb, $read_context, true ) || ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) > count( $version_ids ) ) {
				return $this->author_profile_read_error();
			}
			$versions = array();
			foreach ( $rows as $row ) {
				if ( ! is_object( $row ) || stdClass::class !== get_class( $row ) ) {
					return $this->author_profile_read_error();
				}
				$values     = get_object_vars( $row );
				$version_id = $this->author_list_nonnegative_total( $values['id'] ?? null );
				if ( null === $version_id || $version_id < 1 || ! in_array( $version_id, $version_ids, true ) || isset( $versions[ $version_id ] ) ) {
					return $this->author_profile_read_error();
				}
				$item_id = $this->author_list_nonnegative_total( $values['item_id'] ?? 0 );
				if ( null === $item_id ) {
					return $this->author_profile_read_error();
				}
				foreach ( array( 'readiness_status', 'file_type', 'original_filename' ) as $field ) {
					if ( array_key_exists( $field, $values ) && ! is_string( $values[ $field ] ) ) {
						return $this->author_profile_read_error();
					}
				}
				$versions[ $version_id ] = $row;
			}
			return $versions;
		} catch ( Throwable $error ) {
			return $this->author_profile_read_error();
		}
	}

	/**
	 * Batch-load published TOC rows for contribution candidates.
	 *
	 * @param mixed     $wpdb Captured database driver.
	 * @param string    $tocs_table Canonical version TOCs table.
	 * @param list<int> $version_ids Positive version identities.
	 * @param array     $read_context Original preparation principal and editor scope.
	 * @return array<int,stdClass>|WP_Error TOC rows by version ID or a finite profile read error.
	 * @phpstan-param AuthorReadContext $read_context
	 */
	private function read_toc_contribution_toc_rows( $wpdb, string $tocs_table, array $version_ids, array $read_context ) {
		if ( empty( $version_ids ) ) {
			return array();
		}
		try {
			if ( ! is_object( $wpdb ) || ! $this->author_read_context_is_current( $wpdb, $read_context, true ) ) {
				return $this->author_profile_read_error();
			}
			$wpdb->last_error = '';
			$placeholders     = implode( ',', array_fill( 0, count( $version_ids ), '%d' ) );
			// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The fixed table identifier and generated integer placeholders are prepared; every version ID remains a typed replacement.
			$query            = $wpdb->prepare( 'SELECT * FROM %i WHERE version_id IN (' . $placeholders . ')', $tocs_table, ...$version_ids );
			if ( ! is_string( $query ) || '' === trim( $query ) || ! $this->author_read_context_is_current( $wpdb, $read_context, true ) ) {
				return $this->author_profile_read_error();
			}
			$wpdb->last_error = '';
			$rows             = $wpdb->get_results( $query );
			// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			if ( ! $this->author_read_context_is_current( $wpdb, $read_context, true ) || ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) > count( $version_ids ) ) {
				return $this->author_profile_read_error();
			}
			$tocs = array();
			foreach ( $rows as $row ) {
				if ( ! is_object( $row ) || stdClass::class !== get_class( $row ) ) {
					return $this->author_profile_read_error();
				}
				$values     = get_object_vars( $row );
				$version_id = $this->author_list_nonnegative_total( $values['version_id'] ?? null );
				if ( null === $version_id || $version_id < 1 || ! in_array( $version_id, $version_ids, true ) || isset( $tocs[ $version_id ] ) ) {
					return $this->author_profile_read_error();
				}
				foreach ( array( 'published_json', 'published_source_fingerprint', 'published_content_hash' ) as $field ) {
					if ( array_key_exists( $field, $values ) && null !== $values[ $field ] && ! is_string( $values[ $field ] ) ) {
						return $this->author_profile_read_error();
					}
				}
				$tocs[ $version_id ] = $row;
			}
			return $tocs;
		} catch ( Throwable $error ) {
			return $this->author_profile_read_error();
		}
	}

	/**
	 * Batch-load admitted containing item rows for contribution policy checks.
	 *
	 * @param mixed     $wpdb Captured database driver.
	 * @param string    $items_table Canonical items table.
	 * @param list<int> $item_ids Positive item identities.
	 * @param array     $read_context Original preparation principal and editor scope.
	 * @return array<int,stdClass|null>|WP_Error Native rows by item ID or a finite profile read error.
	 * @phpstan-param AuthorReadContext $read_context
	 */
	private function read_toc_contribution_item_rows( $wpdb, string $items_table, array $item_ids, array $read_context ) {
		if ( empty( $item_ids ) ) {
			return array();
		}
		try {
			if ( ! is_object( $wpdb ) || ! $this->author_read_context_is_current( $wpdb, $read_context, true ) ) {
				return $this->author_profile_read_error();
			}
			$wpdb->last_error = '';
			$placeholders     = implode( ',', array_fill( 0, count( $item_ids ), '%d' ) );
			// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The fixed table identifier and generated integer placeholders are prepared; every item ID remains a typed replacement.
			$query            = $wpdb->prepare( 'SELECT * FROM %i WHERE id IN (' . $placeholders . ')', $items_table, ...$item_ids );
			if ( ! is_string( $query ) || '' === trim( $query ) || ! $this->author_read_context_is_current( $wpdb, $read_context, true ) ) {
				return $this->author_profile_read_error();
			}
			$wpdb->last_error = '';
			$rows             = $wpdb->get_results( $query );
			// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			if ( ! $this->author_read_context_is_current( $wpdb, $read_context, true ) || ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) > count( $item_ids ) ) {
				return $this->author_profile_read_error();
			}
			$items = array_fill_keys( $item_ids, null );
			foreach ( $rows as $row ) {
				if ( ! is_object( $row ) || stdClass::class !== get_class( $row ) ) {
					return $this->author_profile_read_error();
				}
				$values = get_object_vars( $row );
				foreach ( array( 'id', 'author_id', 'parent_id', 'access_level', 'status', 'visibility', 'sharing_token' ) as $key ) {
					if ( ! array_key_exists( $key, $values ) ) {
						return $this->author_profile_read_error();
					}
				}
				$item_id = $this->author_list_nonnegative_total( $values['id'] );
				if (
					null === $item_id || $item_id < 1 || ! in_array( $item_id, $item_ids, true )
					|| null !== $items[ $item_id ]
					|| null === $this->author_list_nonnegative_total( $values['author_id'] )
					|| null === $this->author_list_nonnegative_total( $values['parent_id'] )
					|| ! is_string( $values['access_level'] )
					|| ! is_string( $values['status'] )
					|| ( null !== $values['visibility'] && ! is_string( $values['visibility'] ) )
					|| ( null !== $values['sharing_token'] && ! is_string( $values['sharing_token'] ) )
				) {
					return $this->author_profile_read_error();
				}
				$items[ $item_id ] = $row;
			}
			return $items;
		} catch ( Throwable $error ) {
			return $this->author_profile_read_error();
		}
	}

	/**
	 * Admit the PDF/EPUB media format required for published TOC navigation.
	 *
	 * @param stdClass $version Admitted version row.
	 * @return ''|'pdf'|'epub' Supported format or unsupported absence.
	 */
	private function toc_contribution_version_format( $version ): string {
		$values    = get_object_vars( $version );
		$file_type = strtolower( trim( (string) ( $values['file_type'] ?? '' ) ) );
		$extension = strtolower( pathinfo( (string) ( $values['original_filename'] ?? '' ), PATHINFO_EXTENSION ) );
		if ( in_array( $file_type, array( 'pdf', 'application/pdf' ), true ) || 'pdf' === $extension ) {
			return 'pdf';
		}
		if ( in_array( $file_type, array( 'epub', 'application/epub+zip', 'application/x-epub+zip' ), true ) || 'epub' === $extension ) {
			return 'epub';
		}
		return '';
	}

	/**
	 * Find the first canonical TOC entry matching one entry identifier.
	 *
	 * @param list<array<string,mixed>> $entries Canonical TOC entry tree.
	 * @param string                    $toc_entry_id Requested entry identifier.
	 * @return array<string,mixed>|null Matching entry or null.
	 */
	private function find_toc_contribution_entry( array $entries, string $toc_entry_id ): ?array {
		if ( '' === $toc_entry_id ) {
			return null;
		}
		$found = null;
		$walk  = function ( mixed $nodes ) use ( &$walk, $toc_entry_id, &$found ): void {
			foreach ( (array) $nodes as $entry ) {
				if ( ! is_array( $entry ) ) {
					continue;
				}
				if ( (string) ( $entry['id'] ?? '' ) === $toc_entry_id ) {
					$found = $entry;
					return;
				}
				if ( ! empty( $entry['children'] ) ) {
					$walk( $entry['children'] );
				}
				if ( null !== $found ) {
					return;
				}
			}
		};
		$walk( $entries );
		return is_array( $found ) ? $found : null;
	}

	/**
	 * Published TOC/article contributions for one canonical author.
	 * Each entry names the containing issue so an entry author is never
	 * misrepresented as the author of the whole issue.
	 *
	 * @param int   $author_id Canonical bibliographic author ID.
	 * @param mixed $wpdb Original preparation driver.
	 * @param array $read_context Original preparation principal and editor scope.
	 * @return array<int,array<string,mixed>>|WP_Error Contributions or a finite profile read error.
	 * @phpstan-param AuthorReadContext $read_context
	 */
	private function get_published_toc_contributions( $author_id, $wpdb, array $read_context ) {
		$author_id = (int) $author_id;
		if ( $author_id < 1 ) {
			return array();
		}
		try {
			$has_toc_service = class_exists( 'Free_Library_Version_TOC_Service' );
			if ( ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
				return $this->author_profile_read_error();
			}
			if ( ! $has_toc_service ) {
				return array();
			}
			if ( ! $this->author_read_context_is_current( $wpdb, $read_context ) ) {
				return $this->author_profile_read_error();
			}
			$wpdb->last_error = '';
			if ( ! $this->author_read_context_is_current( $wpdb, $read_context, true ) ) {
				return $this->author_profile_read_error();
			}
			$toc_service = new Free_Library_Version_TOC_Service();
			if ( ! $this->author_read_context_is_current( $wpdb, $read_context, true ) ) {
				return $this->author_profile_read_error();
			}
			$wpdb->last_error = '';
			/**
			 * Admit the actual service result independently from its declared shape.
			 *
			 * @var mixed $entries
			 */
			$entries = $toc_service->get_published_entries_for_author( $author_id, 50 );
			if ( ! $this->author_read_context_is_current( $wpdb, $read_context, true ) || ! is_array( $entries ) || ! array_is_list( $entries ) || count( $entries ) > 50 ) {
				return $this->author_profile_read_error();
			}
			if ( empty( $entries ) ) {
				return array();
			}
			$has_policy = $this->has_toc_metadata_policy( 'Free_Library_Policy_Service' );
			if ( ! $this->author_read_context_is_current( $wpdb, $read_context, true ) ) {
				return $this->author_profile_read_error();
			}
			if ( ! $has_policy ) {
				return array();
			}
			$db_manager = Free_Library_Database::instance();
			if ( ! $this->author_read_context_is_current( $wpdb, $read_context, true ) ) {
				return $this->author_profile_read_error();
			}
			$items_table = $db_manager->get_table_name( 'items' );
			if ( ! is_string( $items_table ) || '' === trim( $items_table ) || ! $this->author_read_context_is_current( $wpdb, $read_context, true ) ) {
				return $this->author_profile_read_error();
			}
			$results     = array();
			$items_cache = array();
			foreach ( $entries as $entry ) {
				if ( ! is_array( $entry ) || ! isset( $entry['item_id'] ) || ! is_int( $entry['item_id'] ) || $entry['item_id'] < 1 ) {
					return $this->author_profile_read_error();
				}
				$item_id = $entry['item_id'];
				if ( ! array_key_exists( $item_id, $items_cache ) ) {
					$item = $this->read_toc_contribution_item( $wpdb, $items_table, $item_id, $read_context );
					if ( is_wp_error( $item ) ) {
						return $item;
					}
					$items_cache[ $item_id ] = $item;
				}
				$item = $items_cache[ $item_id ];
				if ( null === $item ) {
					continue;
				}
				if ( ! $this->author_read_context_is_current( $wpdb, $read_context, true ) ) {
					return $this->author_profile_read_error();
				}
				/**
				 * Admit the actual policy acknowledgment before using its allow flag.
				 *
				 * @var mixed $decision
				 */
				$decision = Free_Library_Policy_Service::decide_item_metadata_view( $item, '' );
				if ( ! $this->author_read_context_is_current( $wpdb, $read_context, true ) || ! is_array( $decision ) || ! array_key_exists( 'allowed', $decision ) || ! is_bool( $decision['allowed'] ) ) {
					return $this->author_profile_read_error();
				}
				if ( $decision['allowed'] ) {
					$publication_allowed = Free_Library_Policy_Service::allows_publication_state( $item, $read_context['principal_id'] );
					if ( ! $this->author_read_context_is_current( $wpdb, $read_context, true ) ) {
						return $this->author_profile_read_error();
					}
					if ( true === $publication_allowed ) {
						$results[] = $entry;
					}
				}
			}
			return $results;
		} catch ( Throwable $error ) {
			return $this->author_profile_read_error();
		}
	}

	/**
	 * Read and admit only the native cells consumed by contribution metadata policy.
	 *
	 * @param mixed  $wpdb Captured original database driver.
	 * @param string $items_table Admitted canonical items table.
	 * @param int    $item_id Positive containing-item identity.
	 * @param array  $read_context Original preparation principal and editor scope.
	 * @return stdClass|null|WP_Error Native policy row, clean absence or profile read error.
	 * @phpstan-param AuthorReadContext $read_context
	 */
	private function read_toc_contribution_item( $wpdb, string $items_table, int $item_id, array $read_context ) {
		if ( ! $this->author_read_context_is_current( $wpdb, $read_context, true ) ) {
			return $this->author_profile_read_error();
		}
		$wpdb->last_error = '';
		$item_query       = $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $items_table, $item_id );
		if ( ! is_string( $item_query ) || '' === trim( $item_query ) || ! $this->author_read_context_is_current( $wpdb, $read_context, true ) ) {
			return $this->author_profile_read_error();
		}
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed query is prepared and admitted above on the captured driver.
		$item = $wpdb->get_row( $item_query );
		if ( ! $this->author_read_context_is_current( $wpdb, $read_context, true ) ) {
			return $this->author_profile_read_error();
		}
		if ( null === $item ) {
			return null;
		}
		if ( ! is_object( $item ) || stdClass::class !== get_class( $item ) ) {
			return $this->author_profile_read_error();
		}
		$values = get_object_vars( $item );
		foreach ( array( 'id', 'author_id', 'parent_id', 'access_level', 'status', 'visibility', 'sharing_token' ) as $key ) {
			if ( ! array_key_exists( $key, $values ) ) {
				return $this->author_profile_read_error();
			}
		}
		if (
			$item_id !== $this->author_list_nonnegative_total( $values['id'] )
			|| null === $this->author_list_nonnegative_total( $values['author_id'] )
			|| null === $this->author_list_nonnegative_total( $values['parent_id'] )
			|| ! is_string( $values['access_level'] )
			|| ! is_string( $values['status'] )
			|| ( null !== $values['visibility'] && ! is_string( $values['visibility'] ) )
			|| ( null !== $values['sharing_token'] && ! is_string( $values['sharing_token'] ) )
		) {
			return $this->author_profile_read_error();
		}
		return $item;
	}

	/**
	 * Keep author and collection links scoped to this installation.
	 *
	 * @param object $author Canonical author row.
	 * @return array<string,array<string,string>> REST links.
	 */
	protected function prepare_links( $author ) {
		$links = array(
			'self'       => array(
				'href' => rest_url( sprintf( '%s/%s/%s', $this->namespace, $this->rest_base, $author->slug ) ),
			),
			'collection' => array(
				'href' => rest_url( sprintf( '%s/%s', $this->namespace, $this->rest_base ) ),
			),
		);
		return $links;
	}

	/**
	 * Apply the existing public-field allowlist to a collection projection.
	 *
	 * @param mixed $response Raw response or previously prepared value.
	 * @return mixed Public/editor projection or unchanged non-response value.
	 */
	public function prepare_response_for_collection( $response ) {
		if ( ! ( $response instanceof WP_REST_Response ) ) {
			return $response;
		}

		$data  = (array) $response->get_data();
		$links = $response->get_links();

		// Public author profiles deliberately expose presentation fields, not
		// editor controls, filesystem paths, host IDs, birth/death data, or
		// internal media records. Editors retain the complete response needed
		// by Author Manager and the edit modal.
		if ( ! free_library_is_editor_or_admin() ) {
			$data = $this->public_author_projection( $data );
		}

		if ( ! empty( $links ) ) {
			$data['_links'] = $links;
		}

		return $data;
	}

	/**
	 * Keep only the public author presentation fields.
	 *
	 * @param array<string,mixed> $data Raw author projection.
	 * @return array<string,mixed> Public fields only.
	 */
	private function public_author_projection( array $data ): array {
		$public_fields = array(
			'id',
			'slug',
			'name',
			'entity_type',
			'bio',
			'photo_url',
			'permalink',
			'aliases',
			'network_user_name',
			'network_user_avatar',
			'network_user_link',
			'network_profile_url',
			'toc_contributions',
			'lms_courses',
			'identifiers',
		);
		return array_intersect_key( $data, array_fill_keys( $public_fields, true ) );
	}
}
