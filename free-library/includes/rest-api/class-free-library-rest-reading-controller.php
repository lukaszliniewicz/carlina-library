<?php
/**
 * Reading workspace REST controller.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-derived-editions.php';

/**
 * Provides the reading workspace REST routes and response projections.
 *
 * @phpstan-type ReadingContext array{item_id:int,version_id:int,item:stdClass,version:stdClass|null,format:string}
 */
class Free_Library_REST_Reading_Controller {
	/** REST API namespace.
	 *
	 * @var string
	 */
	protected $namespace;
	/** REST route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'reader';

	const MAX_NOTE_CHARS           = 20000;
	const MAX_SELECTED_TEXT_CHARS  = 20000;
	const MAX_CITATION_TEXT_CHARS  = 4000;
	const MAX_LOCATOR_BYTES        = 65536;
	const MAX_ANNOTATIONS_PER_USER = 10000;

	/**
	 * Initializes the reading workspace REST controller.
	 */
	public function __construct() {
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();
	}

	/** Registers the reading workspace routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/progress',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_progress' ),
					'permission_callback' => array( $this, 'check_logged_in' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_progress' ),
					'permission_callback' => array( $this, 'check_logged_in' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/annotations',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_annotations' ),
					'permission_callback' => array( $this, 'check_logged_in' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_annotation' ),
					'permission_callback' => array( $this, 'check_logged_in' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/annotations/(?P<id>[\d]+)',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_annotation' ),
					'permission_callback' => array( $this, 'check_logged_in' ),
					'args'                => array(
						'id' => array(
							'description' => __( 'Unique identifier for the reading annotation.', 'free-library' ),
							'type'        => 'integer',
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_annotation' ),
					'permission_callback' => array( $this, 'check_logged_in' ),
					'args'                => array(
						'id' => array(
							'description' => __( 'Unique identifier for the reading annotation.', 'free-library' ),
							'type'        => 'integer',
						),
					),
				),
			)
		);
	}

	/** Loads the current user's reading progress.
	 *
	 * @param WP_REST_Request $request Current REST request.
	 * @return WP_REST_Response|WP_Error Progress response or request error.
	 */
	public function get_progress( $request ) {
		$params          = $request->get_params();
		$has_context     = ! empty( $params['item_id'] ) || ! empty( $params['version_id'] );
		$is_list_request = $this->is_progress_list_request( $request );
		if ( ! $has_context || $is_list_request ) {
			return $this->get_progress_list( $request );
		}

		$context = $this->resolve_reader_context( $request, true );
		if ( is_wp_error( $context ) ) {
			return $context;
		}

		global $wpdb;
		$table   = Free_Library_Database::instance()->get_table_name( 'reading_progress' );
		$user_id = get_current_user_id();

		if ( (int) $context['version_id'] > 0 ) {
			$row = $wpdb->get_row(
				$wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is fixed by Free_Library_Database; current-user, item, and version IDs remain typed placeholders.
					"SELECT * FROM {$table} WHERE user_id = %d AND item_id = %d AND version_id = %d LIMIT 1",
					$user_id,
					(int) $context['item_id'],
					(int) $context['version_id']
				),
				ARRAY_A
			);
		} else {
			// Where was I reading. A client that opens only text does not know a place in
			// a recording, so it is told of one when it asks.
			$where  = array( 'p.user_id = %d', 'p.item_id = %d', "( 1 = %d OR p.format <> 'audio' )" );
			$values = array( $user_id, (int) $context['item_id'], empty( $params['with_recordings'] ) ? 0 : 1 );
			$hidden = $this->leave_out_hidden_editions( $where, $values, 'p', $table );
			if ( is_wp_error( $hidden ) ) {
				return $hidden;
			}
			$where = implode( ' AND ', $where );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Fixed conditions and typed placeholders over the plugin's own table.
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT p.* FROM {$table} p WHERE {$where} ORDER BY p.updated_at DESC, p.id DESC LIMIT 1", ...$values ), ARRAY_A );
		}

		if ( ! empty( $wpdb->last_error ) ) {
			return $this->reading_workspace_database_error( __( 'Could not load reading progress.', 'free-library' ) );
		}

		// The place a reading app holds, when it is the later one (ADR-0193).
		$app_position = class_exists( 'Free_Library_App_Positions' )
			? Free_Library_App_Positions::for_reader( $user_id, (int) $context['item_id'], (int) $context['version_id'], $row ? $row : null )
			: null;

		if ( ! $row ) {
			// A client that asks can be told of an app's place where the Library has none.
			if ( null !== $app_position && ! empty( $params['with_app_position'] ) ) {
				return $this->private_response( new WP_REST_Response( array( 'app_position' => $app_position ), 200 ) );
			}
			// No saved place. WordPress sends an empty body for null data, which clients cannot parse
			// as JSON, so say "nothing" with 204; api-fetch reads that as null.
			return $this->private_response( new WP_REST_Response( null, 204 ) );
		}
		return $this->private_response( new WP_REST_Response( $this->format_progress( $row ) + array( 'app_position' => $app_position ), 200 ) );
	}

	/** Lists the current user's reading progress records.
	 *
	 * @param WP_REST_Request $request Current REST request.
	 * @return WP_REST_Response|WP_Error Progress list or request error.
	 */
	private function get_progress_list( $request ) {
		$requested_limit = $request->get_param( 'limit' );
		$limit           = $requested_limit ? min( max( (int) $requested_limit, 1 ), 100 ) : 50;
		$offset          = max( (int) $request->get_param( 'offset' ), 0 );
		$item_id         = absint( $request->get_param( 'item_id' ) );
		$version_id      = absint( $request->get_param( 'version_id' ) );
		$collection_id   = absint( $request->get_param( 'collection_id' ) );
		$search          = $this->sanitize_search_param( $request->get_param( 'search' ) );
		$date_filter     = $this->sanitize_reading_date_filter( $request->get_param( 'date_filter' ) );

		global $wpdb;
		$db             = Free_Library_Database::instance();
		$progress_table = $db->get_table_name( 'reading_progress' );
		$items_table    = $db->get_table_name( 'items' );
		$versions_table = $db->get_table_name( 'item_versions' );

		$where  = array( 'p.user_id = %d' );
		$values = array( get_current_user_id() );

		if ( $item_id > 0 ) {
			$where[]  = 'p.item_id = %d';
			$values[] = $item_id;
		}

		if ( $version_id > 0 ) {
			$where[]  = 'p.version_id = %d';
			$values[] = $version_id;
		} elseif ( empty( $request->get_param( 'with_recordings' ) ) ) {
			// Clients that know only text refuse a list with a place in a recording.
			$where[] = "p.format <> 'audio'";
		}

		$collection_filter = $this->add_collection_filter_sql( $where, $values, 'p.item_id', $collection_id );
		if ( is_wp_error( $collection_filter ) ) {
			return $collection_filter;
		}
		$hidden = $this->leave_out_hidden_editions( $where, $values, 'p', $progress_table );
		if ( is_wp_error( $hidden ) ) {
			return $hidden;
		}

		if ( $date_filter ) {
			$where[] = $this->get_date_filter_sql( 'p.last_read_at', 'p.updated_at', $date_filter, $values );
		}

		if ( '' !== $search ) {
			$like    = '%' . $wpdb->esc_like( $search ) . '%';
			$where[] = '(i.title LIKE %s OR p.format LIKE %s OR v.variant_label LIKE %s OR v.original_filename LIKE %s)';
			array_push( $values, $like, $like, $like, $like );
		}

		// The total counts the same filtered set as the page below, before limit values join.
		$count_sql = "
            SELECT COUNT(*)
            FROM {$progress_table} p
            LEFT JOIN {$items_table} i ON p.item_id = i.id
            LEFT JOIN {$versions_table} v ON p.version_id = v.id
            WHERE " . implode( ' AND ', $where );

		$total = (int) $wpdb->get_var(
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $count_sql is assembled from fixed table identifiers, fixed clauses, and typed placeholders immediately above.
			$wpdb->prepare( $count_sql, ...$values )
		);
		if ( ! empty( $wpdb->last_error ) ) {
			return $this->reading_workspace_database_error( __( 'Could not load reading progress.', 'free-library' ) );
		}

		$values[] = $limit;
		$values[] = $offset;

		$sql = "
            SELECT
                p.*,
                i.title AS item_title,
                i.slug AS item_slug,
                v.original_filename AS version_original_filename,
                v.variant_label AS version_variant_label,
                v.file_type AS version_file_type,
                v.language_code AS version_language_code
            FROM {$progress_table} p
            LEFT JOIN {$items_table} i ON p.item_id = i.id
            LEFT JOIN {$versions_table} v ON p.version_id = v.id
            WHERE " . implode( ' AND ', $where ) . '
            ORDER BY p.last_read_at DESC, p.updated_at DESC, p.id DESC
            LIMIT %d OFFSET %d
        ';

		$rows = $wpdb->get_results(
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is assembled from fixed table identifiers, fixed clauses, and typed placeholders immediately above.
			$wpdb->prepare( $sql, ...$values ),
			ARRAY_A
		);

		if ( ! empty( $wpdb->last_error ) ) {
			return $this->reading_workspace_database_error( __( 'Could not load reading progress.', 'free-library' ) );
		}

		$progress = array_map( array( $this, 'format_progress' ), $rows ? $rows : array() );
		$response = new WP_REST_Response( $progress, 200 );
		$response->header( 'X-WP-Total', (string) $total );
		return $this->private_response( $response );
	}

	/**
	 * A person keeps their places and notes when they lose sight of an item, but
	 * not those in an edition that waits and that they may no longer edit: the
	 * row would tell them that it is there (ADR-0209).
	 *
	 * @param list<string>     $where  Conditions of the list.
	 * @param list<int|string> $values Their values.
	 * @param 'p'|'a'          $alias  Alias of the listed table.
	 * @param string           $table  The listed table.
	 * @return true|WP_Error
	 */
	private function leave_out_hidden_editions( array &$where, array &$values, string $alias, string $table ): true|WP_Error {
		global $wpdb;
		$db   = Free_Library_Database::instance();
		$user = (int) get_current_user_id();
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT DISTINCT v.id, v.item_id, v.readiness_status FROM %i r INNER JOIN %i v ON v.id = r.version_id WHERE r.user_id = %d AND v.readiness_status = %s', $table, $db->get_table_name( 'item_versions' ), $user, Free_Library_Derived_Editions::WAITING ) );
		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
			return $this->reading_workspace_database_error( __( 'Could not load the reading item.', 'free-library' ) );
		}
		$hidden = array();
		foreach ( $rows as $row ) {
			$item = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $db->get_table_name( 'items' ), (int) $row->item_id ) );
			if ( ! $item || ! Free_Library_Policy_Service::allows_version_state( $row, $item, $user ) ) {
				$hidden[] = (int) $row->id;
			}
		}
		if ( $hidden ) {
			$where[] = "{$alias}.version_id NOT IN (" . implode( ',', array_fill( 0, count( $hidden ), '%d' ) ) . ')';
			array_push( $values, ...$hidden );
		}
		return true;
	}

	/** Creates or updates the current user's reading progress.
	 *
	 * @param WP_REST_Request $request Current REST request.
	 * @return WP_REST_Response|WP_Error Progress response or request error.
	 */
	public function update_progress( $request ) {
		$params = $request->get_params();
		if ( ! $this->expected_principal_is_current( $params ) ) {
			return new WP_Error(
				'reader_principal_changed',
				__( 'The reading session has changed. Reload the reader before saving progress.', 'free-library' ),
				array( 'status' => 403 )
			);
		}

		$context = $this->resolve_reader_context( $request, true );
		if ( is_wp_error( $context ) ) {
			return $context;
		}
		// A place, unlike a note, can also be kept in a recording (ADR-0210).
		$recording = '' === $context['format'] && '' !== free_library_audio_format_for_version( $context['version'] );
		$admission = $recording ? true : $this->admit_new_reader_reference( $context );
		if ( is_wp_error( $admission ) ) {
			return $admission;
		}
		if ( $recording && isset( $params['format'] ) && 'audio' !== $params['format'] ) {
			return new WP_Error( 'bad_request', __( 'A place in a recording has the format audio.', 'free-library' ), array( 'status' => 400 ) );
		}
		$has_locator  = array_key_exists( 'locator_json', $params ) || array_key_exists( 'locator', $params );
		$locator_json = '';
		if ( $has_locator ) {
			$locator_json = $this->normalize_json_param( array_key_exists( 'locator_json', $params ) ? $params['locator_json'] : $params['locator'] );
			if ( is_wp_error( $locator_json ) ) {
				return $locator_json;
			}
			if ( $recording ) {
				$locator_json = $this->audio_locator( $locator_json );
				if ( is_wp_error( $locator_json ) ) {
					return $locator_json;
				}
			}
		}

		global $wpdb;
		$table      = Free_Library_Database::instance()->get_table_name( 'reading_progress' );
		$user_id    = get_current_user_id();
		$item_id    = (int) $context['item_id'];
		$version_id = (int) $context['version_id'];

		$existing = $wpdb->get_row(
			$wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is fixed by Free_Library_Database; current-user, item, and version IDs remain typed placeholders.
				"SELECT * FROM {$table} WHERE user_id = %d AND item_id = %d AND version_id = %d LIMIT 1",
				$user_id,
				$item_id,
				$version_id
			),
			ARRAY_A
		);
		if ( ! empty( $wpdb->last_error ) ) {
			return $this->reading_workspace_database_error( __( 'Could not inspect reading progress.', 'free-library' ) );
		}

		$existing_id = null;
		if ( null !== $existing ) {
			if ( ! is_array( $existing ) ) {
				return $this->reading_workspace_database_error( __( 'Could not inspect reading progress.', 'free-library' ) );
			}
			$existing_id = $this->validated_progress_existing_id( $existing, $user_id, $item_id, $version_id );
			if ( null === $existing_id ) {
				return $this->reading_workspace_database_error( __( 'Could not inspect reading progress.', 'free-library' ) );
			}
		}

		if ( isset( $params['progress_percent'] ) ) {
			$progress_percent = $this->clamp_progress_percent( $params['progress_percent'] );
		} elseif ( null !== $existing ) {
			if (
				! array_key_exists( 'progress_percent', $existing )
				|| ! is_numeric( $existing['progress_percent'] )
				|| ! is_finite( (float) $existing['progress_percent'] )
				|| 0 > (float) $existing['progress_percent']
				|| 100 < (float) $existing['progress_percent']
			) {
				return $this->reading_workspace_database_error( __( 'Could not inspect reading progress.', 'free-library' ) );
			}
			$progress_percent = (float) $existing['progress_percent'];
		} else {
			$progress_percent = 0.0;
		}
		$progress_percent_storage = number_format( $progress_percent, 2, '.', '' );

		if ( $recording ) {
			$format = 'audio';
		} else {
			$format = isset( $params['format'] )
				? $this->sanitize_reader_format( $params['format'] )
				: $context['format'];
		}

		$now  = current_time( 'mysql' );
		$data = array(
			'format'           => $format,
			'progress_percent' => $progress_percent_storage,
			'last_read_at'     => $now,
			'updated_at'       => $now,
		);

		if ( $has_locator ) {
			$data['locator_json'] = $locator_json;
		}

		if ( null !== $existing ) {
			$result = $wpdb->update(
				$table,
				$data,
				array(
					'id'         => $existing_id,
					'user_id'    => $user_id,
					'item_id'    => $item_id,
					'version_id' => $version_id,
				)
			);

			if ( ! is_int( $result ) || ( 0 !== $result && 1 !== $result ) || '' !== $wpdb->last_error ) {
				return new WP_Error( 'db_error', __( 'Could not update reading progress.', 'free-library' ), array( 'status' => 500 ) );
			}

			$progress_id = $existing_id;
			$expected    = array(
				'id'               => $existing_id,
				'user_id'          => $user_id,
				'item_id'          => $item_id,
				'version_id'       => $version_id,
				'created_at'       => $existing['created_at'],
				'format'           => $format,
				'progress_percent' => $progress_percent_storage,
				'last_read_at'     => $now,
				'updated_at'       => $now,
				'locator_json'     => $has_locator ? $locator_json : $existing['locator_json'],
			);
		} else {
			$data = array_merge(
				array(
					'user_id'      => $user_id,
					'item_id'      => $item_id,
					'version_id'   => $version_id,
					'locator_json' => $has_locator ? $locator_json : '',
					'created_at'   => $now,
				),
				$data
			);

			$result = $wpdb->insert( $table, $data );
			if ( 1 !== $result || '' !== $wpdb->last_error ) {
				if ( ! $this->progress_insert_duplicate_error( $wpdb->last_error ) ) {
					return new WP_Error( 'db_error', __( 'Could not save reading progress.', 'free-library' ), array( 'status' => 500 ) );
				}
				// A concurrent first save won the unique key between our
				// read and insert. Re-read that row and apply the ordinary
				// update path once instead of answering 500.
				$race_row = $wpdb->get_row(
					$wpdb->prepare(
                        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is fixed by Free_Library_Database; current-user, item, and version IDs remain typed placeholders.
						"SELECT * FROM {$table} WHERE user_id = %d AND item_id = %d AND version_id = %d LIMIT 1",
						$user_id,
						$item_id,
						$version_id
					),
					ARRAY_A
				);
				if ( ! empty( $wpdb->last_error ) || ! is_array( $race_row ) ) {
					return $this->reading_workspace_database_error( __( 'Could not inspect reading progress.', 'free-library' ) );
				}
				$race_id = $this->validated_progress_existing_id( $race_row, $user_id, $item_id, $version_id );
				if ( null === $race_id ) {
					return $this->reading_workspace_database_error( __( 'Could not inspect reading progress.', 'free-library' ) );
				}
				if ( ! isset( $params['progress_percent'] ) ) {
					if (
						! array_key_exists( 'progress_percent', $race_row )
						|| ! is_numeric( $race_row['progress_percent'] )
						|| ! is_finite( (float) $race_row['progress_percent'] )
						|| 0 > (float) $race_row['progress_percent']
						|| 100 < (float) $race_row['progress_percent']
					) {
						return $this->reading_workspace_database_error( __( 'Could not inspect reading progress.', 'free-library' ) );
					}
					$progress_percent_storage = number_format( (float) $race_row['progress_percent'], 2, '.', '' );
				}
				$update_data = array(
					'format'           => $format,
					'progress_percent' => $progress_percent_storage,
					'last_read_at'     => $now,
					'updated_at'       => $now,
				);
				if ( $has_locator ) {
					$update_data['locator_json'] = $locator_json;
				}
				$update_result = $wpdb->update(
					$table,
					$update_data,
					array(
						'id'         => $race_id,
						'user_id'    => $user_id,
						'item_id'    => $item_id,
						'version_id' => $version_id,
					)
				);
				if ( ! is_int( $update_result ) || ( 0 !== $update_result && 1 !== $update_result ) || '' !== $wpdb->last_error ) {
					return new WP_Error( 'db_error', __( 'Could not update reading progress.', 'free-library' ), array( 'status' => 500 ) );
				}
				$existing     = $race_row;
				$existing_id  = $race_id;
				$progress_id  = $race_id;
				$expected     = array(
					'id'               => $race_id,
					'user_id'          => $user_id,
					'item_id'          => $item_id,
					'version_id'       => $version_id,
					'created_at'       => $race_row['created_at'],
					'format'           => $format,
					'progress_percent' => $progress_percent_storage,
					'last_read_at'     => $now,
					'updated_at'       => $now,
					'locator_json'     => $has_locator ? $locator_json : $race_row['locator_json'],
				);
			} else {
				$progress_id = $wpdb->insert_id;
				if ( ! is_int( $progress_id ) || 0 >= $progress_id ) {
					return new WP_Error( 'db_error', __( 'Could not save reading progress.', 'free-library' ), array( 'status' => 500 ) );
				}
				$expected = array_merge( array( 'id' => $progress_id ), $data );
			}
		}

		$row = $this->get_progress_row( $progress_id );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( ! is_array( $row ) || ! $this->reading_row_matches_write( $row, $expected ) ) {
			return $this->reading_workspace_database_error( __( 'Could not load the saved reading progress.', 'free-library' ) );
		}
		return $this->private_response( new WP_REST_Response( $this->format_progress( $row ), null !== $existing ? 200 : 201 ) );
	}

	/** Loads the current user's reading annotations.
	 *
	 * @param WP_REST_Request $request Current REST request.
	 * @return WP_REST_Response|WP_Error Annotation response or request error.
	 */
	public function get_annotations( $request ) {
		// A list of the member's own saved items does not depend on the current
		// readability of an item they once annotated (ADR-0174 'Limits'), and
		// its item/version filters are ordinary resource filters, as for progress.
		$is_list_request = $this->is_annotation_list_request( $request );
		$context         = null;
		if ( ! $is_list_request ) {
			$context = $this->resolve_reader_context( $request, false );
			if ( is_wp_error( $context ) ) {
				return $context;
			}
		}

		$annotation_type = $request->get_param( 'annotation_type' );
		if ( null !== $annotation_type && '' !== $annotation_type ) {
			$annotation_type = is_string( $annotation_type ) ? sanitize_key( $annotation_type ) : '';
			// The list speaks in displayed types: an annotation carrying both
			// selected text and note text is shown as a note.
			if ( ! in_array( $annotation_type, array( 'bookmark', 'citation', 'highlight', 'note' ), true ) ) {
				return new WP_Error( 'bad_request', __( 'Invalid annotation type.', 'free-library' ), array( 'status' => 400 ) );
			}
		}

		$requested_limit = $request->get_param( 'limit' );
		$limit           = $requested_limit ? min( max( (int) $requested_limit, 1 ), 100 ) : 50;
		$offset          = max( (int) $request->get_param( 'offset' ), 0 );
		$search          = $this->sanitize_search_param( $request->get_param( 'search' ) );
		$date_filter     = $this->sanitize_reading_date_filter( $request->get_param( 'date_filter' ) );
		$collection_id   = absint( $request->get_param( 'collection_id' ) );

		global $wpdb;
		$db                = Free_Library_Database::instance();
		$annotations_table = $db->get_table_name( 'reading_annotations' );
		$items_table       = $db->get_table_name( 'items' );
		$schema            = Free_Library_Reading_Workspace_Migration::schema_status();
		if ( empty( $schema['annotations_table'] ) ) {
			return $this->reading_workspace_migration_required_error();
		}

		$where  = array( 'a.user_id = %d' );
		$values = array( get_current_user_id() );
		$tag    = $this->sanitize_annotation_tag_filter( $request->get_param( 'tag' ) );
		if ( ( '' !== $search || '' !== $tag ) && empty( $schema['tags_column'] ) ) {
			return $this->reading_workspace_migration_required_error();
		}

		if ( $context ) {
			$where[]  = 'a.item_id = %d';
			$values[] = (int) $context['item_id'];

			if ( (int) $context['version_id'] > 0 ) {
				$where[]  = 'a.version_id = %d';
				$values[] = (int) $context['version_id'];
			}
		} else {
			$filter_item_id    = absint( $request->get_param( 'item_id' ) );
			$filter_version_id = absint( $request->get_param( 'version_id' ) );
			if ( $filter_item_id > 0 ) {
				$where[]  = 'a.item_id = %d';
				$values[] = $filter_item_id;
			}
			if ( $filter_version_id > 0 ) {
				$where[]  = 'a.version_id = %d';
				$values[] = $filter_version_id;
			}
		}

		$collection_filter = $this->add_collection_filter_sql( $where, $values, 'a.item_id', $collection_id );
		if ( is_wp_error( $collection_filter ) ) {
			return $collection_filter;
		}
		$hidden = $this->leave_out_hidden_editions( $where, $values, 'a', $annotations_table );
		if ( is_wp_error( $hidden ) ) {
			return $hidden;
		}

		$displayed_note = "( TRIM( COALESCE( a.selected_text, '' ) ) <> '' AND TRIM( COALESCE( a.note, '' ) ) <> '' )";
		$type_where     = null;
		$type_values    = array();
		if ( $annotation_type ) {
			// The displayed type is a note whenever selected text and note text
			// are both present, whatever the stored type. Match that exactly so
			// paging and the total agree with the member's list.
			if ( 'note' === $annotation_type ) {
				$type_where = "( a.annotation_type = 'note' OR {$displayed_note} )";
			} else {
				$type_where  = "a.annotation_type = %s AND NOT {$displayed_note}";
				$type_values = array( $annotation_type );
			}
		}

		if ( $date_filter ) {
			$where[] = $this->get_date_filter_sql( 'a.updated_at', 'a.created_at', $date_filter, $values );
		}

		if ( '' !== $search ) {
			$like    = '%' . $wpdb->esc_like( $search ) . '%';
			$where[] = '(i.title LIKE %s OR a.annotation_type LIKE %s OR a.selected_text LIKE %s OR a.note LIKE %s OR a.citation_text LIKE %s OR a.tags LIKE %s)';
			array_push( $values, $like, $like, $like, $like, $like, $like );
		}

		if ( '' !== $tag ) {
			$tag_json = wp_json_encode( $tag );
			$where[]  = 'a.tags LIKE %s';
			$values[] = '%' . $wpdb->esc_like( $tag_json ) . '%';
		}

		// The chips keep every type while one is chosen: count the displayed types
		// under the other filters, before the requested type narrows the list.
		$type_counts = null;
		if ( ! $context && null !== $type_where ) {
			$counts_sql = "
                SELECT
                    SUM( CASE WHEN {$displayed_note} OR a.annotation_type = 'note' THEN 1 ELSE 0 END ) AS note_count,
                    SUM( CASE WHEN NOT ( {$displayed_note} ) AND a.annotation_type = 'highlight' THEN 1 ELSE 0 END ) AS highlight_count,
                    SUM( CASE WHEN NOT ( {$displayed_note} ) AND a.annotation_type = 'bookmark' THEN 1 ELSE 0 END ) AS bookmark_count,
                    SUM( CASE WHEN NOT ( {$displayed_note} ) AND a.annotation_type = 'citation' THEN 1 ELSE 0 END ) AS citation_count
                FROM {$annotations_table} a
                LEFT JOIN {$items_table} i ON a.item_id = i.id
                WHERE " . implode( ' AND ', $where );
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $counts_sql is assembled from fixed table identifiers, fixed clauses, and typed placeholders immediately above.
			$counts_result = Free_Library_Db_Result::row( $wpdb->prepare( $counts_sql, ...$values ) );
			if ( $counts_result->is_error() ) {
				return $this->reading_workspace_database_error( __( 'Could not count reading annotations.', 'free-library' ) );
			}
			$counts_row  = $counts_result->is_ok() ? $counts_result->payload() : array();
			$type_counts = array(
				'bookmark'  => (int) ( $counts_row['bookmark_count'] ?? 0 ),
				'citation'  => (int) ( $counts_row['citation_count'] ?? 0 ),
				'highlight' => (int) ( $counts_row['highlight_count'] ?? 0 ),
				'note'      => (int) ( $counts_row['note_count'] ?? 0 ),
			);
		}
		if ( null !== $type_where ) {
			$where[] = $type_where;
			$values  = array_merge( $values, $type_values );
		}

		if ( $context ) {
			$order_by = ! empty( $schema['sort_key_column'] ) && ! empty( $schema['item_location_index'] )
				? "ORDER BY CASE WHEN a.sort_key = '' THEN 1 ELSE 0 END, a.sort_key ASC, a.created_at ASC, a.id ASC"
				: 'ORDER BY a.created_at ASC, a.id ASC';
		} else {
			$order_by = 'ORDER BY a.updated_at DESC, a.id DESC';
		}

		// The total counts the same filtered set as the page below, before limit values join.
		$count_sql = "
            SELECT COUNT(*)
            FROM {$annotations_table} a
            LEFT JOIN {$items_table} i ON a.item_id = i.id
            WHERE " . implode( ' AND ', $where );

		$total = (int) $wpdb->get_var(
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $count_sql is assembled from fixed table identifiers, fixed clauses, and typed placeholders immediately above.
			$wpdb->prepare( $count_sql, ...$values )
		);
		if ( ! empty( $wpdb->last_error ) ) {
			return $this->reading_workspace_database_error( __( 'Could not load reading annotations.', 'free-library' ) );
		}

		$values[] = $limit;
		$values[] = $offset;

		$sql = "
            SELECT a.*, i.title AS item_title, i.slug AS item_slug
            FROM {$annotations_table} a
            LEFT JOIN {$items_table} i ON a.item_id = i.id
            WHERE " . implode( ' AND ', $where ) . "
            {$order_by}
            LIMIT %d OFFSET %d
        ";

		$rows = $wpdb->get_results(
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is assembled from fixed table identifiers, fixed clauses, and typed placeholders immediately above.
			$wpdb->prepare( $sql, ...$values ),
			ARRAY_A
		);
		if ( ! empty( $wpdb->last_error ) ) {
			return $this->reading_workspace_database_error( __( 'Could not load reading annotations.', 'free-library' ) );
		}
		$annotations = array_map( array( $this, 'format_annotation' ), $rows ? $rows : array() );

		$response = new WP_REST_Response( $annotations, 200 );
		$response->header( 'X-WP-Total', (string) $total );
		if ( null !== $type_counts ) {
			$response->header( 'X-WP-Type-Counts', (string) wp_json_encode( $type_counts ) );
		}
		return $this->private_response( $response );
	}

	/** Creates the current user's reading annotation.
	 *
	 * @param WP_REST_Request $request Current REST request.
	 * @return WP_REST_Response|WP_Error Annotation response or request error.
	 */
	public function create_annotation( $request ) {
		if ( ! $this->expected_principal_is_current( $request->get_params() ) ) {
			return $this->annotation_principal_changed_error();
		}

		$context = $this->resolve_reader_context( $request, true );
		if ( is_wp_error( $context ) ) {
			return $context;
		}
		$admission = $this->admit_new_reader_reference( $context );
		if ( is_wp_error( $admission ) ) {
			return $admission;
		}
		if ( ! $this->reading_workspace_schema_is_ready() ) {
			return $this->reading_workspace_migration_required_error();
		}

		$params          = $request->get_params();
		$annotation_type = isset( $params['annotation_type'] ) ? $this->sanitize_annotation_type( $params['annotation_type'] ) : 'bookmark';
		if ( empty( $annotation_type ) ) {
			return new WP_Error( 'bad_request', __( 'Invalid annotation type.', 'free-library' ), array( 'status' => 400 ) );
		}

		$locator_value = array_key_exists( 'locator_json', $params ) ? $params['locator_json'] : ( $params['locator'] ?? '' );
		$locator_json  = $this->normalize_json_param( $locator_value );
		if ( is_wp_error( $locator_json ) ) {
			return $locator_json;
		}

		$sort_key = isset( $params['sort_key'] ) ? $this->sanitize_short_text( $params['sort_key'], 191 ) : '';
		if ( empty( $sort_key ) ) {
			$sort_key = $this->derive_sort_key( $locator_json );
		}

		global $wpdb;
		$table = Free_Library_Database::instance()->get_table_name( 'reading_annotations' );
		$now   = current_time( 'mysql' );

		$data = array(
			'user_id'         => get_current_user_id(),
			'item_id'         => (int) $context['item_id'],
			'version_id'      => (int) $context['version_id'],
			'format'          => isset( $params['format'] ) ? $this->sanitize_reader_format( $params['format'] ) : $context['format'],
			'annotation_type' => $annotation_type,
			'locator_json'    => $locator_json,
			'selected_text'   => $this->sanitize_text_param( $params, 'selected_text' ),
			'note'            => $this->sanitize_text_param( $params, 'note' ),
			'color'           => isset( $params['color'] ) ? $this->sanitize_short_text( $params['color'], 20 ) : '',
			'citation_text'   => $this->sanitize_text_param( $params, 'citation_text' ),
			'tags'            => wp_json_encode( $this->sanitize_annotation_tags_param( $params['tags'] ?? array() ) ),
			'visibility'      => isset( $params['visibility'] ) ? $this->sanitize_visibility( $params['visibility'] ) : 'private',
			'sort_key'        => $sort_key,
			'created_at'      => $now,
			'updated_at'      => $now,
		);

		$limit_error = $this->annotation_text_limit_error( $data );
		if ( is_wp_error( $limit_error ) ) {
			return $limit_error;
		}
		$annotation_count = $wpdb->get_var(
			$wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is fixed by Free_Library_Database; the current-user ID remains a typed placeholder.
				"SELECT COUNT(*) FROM {$table} WHERE user_id = %d",
				(int) $data['user_id']
			)
		);
		if ( ! is_numeric( $annotation_count ) ) {
			return new WP_Error( 'db_error', __( 'Could not save annotation.', 'free-library' ), array( 'status' => 500 ) );
		}
		if ( (int) $annotation_count >= self::MAX_ANNOTATIONS_PER_USER ) {
			return new WP_Error( 'annotation_limit_reached', __( 'You have reached the limit of 10,000 saved items.', 'free-library' ), array( 'status' => 409 ) );
		}

		$result = $wpdb->insert( $table, $data );
		if ( ! is_int( $result ) || 1 !== $result || '' !== $wpdb->last_error ) {
			return new WP_Error( 'db_error', __( 'Could not save annotation.', 'free-library' ), array( 'status' => 500 ) );
		}

		$annotation_id = $wpdb->insert_id;
		if ( ! is_int( $annotation_id ) || 0 >= $annotation_id ) {
			return new WP_Error( 'db_error', __( 'Could not save annotation.', 'free-library' ), array( 'status' => 500 ) );
		}

		$expected = array_merge( array( 'id' => $annotation_id ), $data );
		$row      = $this->get_annotation_row( $annotation_id );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( ! is_array( $row ) || ! $this->reading_row_matches_write( $row, $expected ) ) {
			return $this->reading_workspace_database_error( __( 'Could not load the reading annotation.', 'free-library' ) );
		}
		return $this->private_response( new WP_REST_Response( $this->format_annotation( $row ), 201 ) );
	}

	/** Updates the current user's reading annotation.
	 *
	 * @param WP_REST_Request $request Current REST request.
	 * @return WP_REST_Response|WP_Error Annotation response or request error.
	 */
	public function update_annotation( $request ) {
		if ( ! $this->expected_principal_is_current( $request->get_params() ) ) {
			return $this->annotation_principal_changed_error();
		}

		$annotation_id = (int) $request['id'];
		$row           = $this->get_annotation_row( $annotation_id );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( ! $row ) {
			return new WP_Error( 'not_found', __( 'Annotation not found.', 'free-library' ), array( 'status' => 404 ) );
		}
		if ( ! $this->reading_workspace_schema_is_ready() ) {
			return $this->reading_workspace_migration_required_error();
		}
		$preimage = $this->annotation_write_preimage( $row, $annotation_id );
		if ( null === $preimage ) {
			return new WP_Error( 'db_error', __( 'Could not update annotation.', 'free-library' ), array( 'status' => 500 ) );
		}

		$params = $request->get_params();
		$data   = array();

		if ( array_key_exists( 'annotation_type', $params ) ) {
			$annotation_type = $this->sanitize_annotation_type( $params['annotation_type'] );
			if ( empty( $annotation_type ) ) {
				return new WP_Error( 'bad_request', __( 'Invalid annotation type.', 'free-library' ), array( 'status' => 400 ) );
			}
			$data['annotation_type'] = $annotation_type;
		}

		$has_locator = array_key_exists( 'locator_json', $params ) || array_key_exists( 'locator', $params );
		if ( $has_locator ) {
			$locator_json = $this->normalize_json_param( array_key_exists( 'locator_json', $params ) ? $params['locator_json'] : $params['locator'] );
			if ( is_wp_error( $locator_json ) ) {
				return $locator_json;
			}
			$data['locator_json'] = $locator_json;

			if ( ! array_key_exists( 'sort_key', $params ) ) {
				$data['sort_key'] = $this->derive_sort_key( $locator_json );
			}
		}

		foreach ( array( 'selected_text', 'note', 'citation_text' ) as $field ) {
			if ( array_key_exists( $field, $params ) ) {
				$data[ $field ] = $this->sanitize_text_param( $params, $field );
			}
		}

		if ( array_key_exists( 'color', $params ) ) {
			$data['color'] = $this->sanitize_short_text( $params['color'], 20 );
		}
		if ( array_key_exists( 'visibility', $params ) ) {
			$data['visibility'] = $this->sanitize_visibility( $params['visibility'] );
		}
		if ( array_key_exists( 'tags', $params ) ) {
			$data['tags'] = wp_json_encode( $this->sanitize_annotation_tags_param( $params['tags'] ) );
		}
		if ( array_key_exists( 'sort_key', $params ) ) {
			$data['sort_key'] = $this->sanitize_short_text( $params['sort_key'], 191 );
		}
		if ( array_key_exists( 'format', $params ) ) {
			$data['format'] = $this->sanitize_reader_format( $params['format'] );
		}

		$limit_error = $this->annotation_text_limit_error( $data );
		if ( is_wp_error( $limit_error ) ) {
			return $limit_error;
		}

		if ( empty( $data ) ) {
			return $this->private_response( new WP_REST_Response( $this->format_annotation( $row ), 200 ) );
		}

		$data['updated_at'] = current_time( 'mysql' );

		global $wpdb;
		$table  = Free_Library_Database::instance()->get_table_name( 'reading_annotations' );
		$where  = array(
			'id'         => $preimage['id'],
			'user_id'    => $preimage['user_id'],
			'item_id'    => $preimage['item_id'],
			'version_id' => $preimage['version_id'],
		);
		$result = $wpdb->update(
			$table,
			$data,
			$where,
			null,
			array( '%d', '%d', '%d', '%d' )
		);

		if ( ! is_int( $result ) || ( 0 !== $result && 1 !== $result ) || '' !== $wpdb->last_error ) {
			return new WP_Error( 'db_error', __( 'Could not update annotation.', 'free-library' ), array( 'status' => 500 ) );
		}
		$expected = array_merge( $preimage, $data );

		$updated = $this->get_annotation_row( $annotation_id );
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}
		if ( ! is_array( $updated ) || ! $this->reading_row_matches_write( $updated, $expected ) ) {
			return $this->reading_workspace_database_error( __( 'Could not load the updated reading annotation.', 'free-library' ) );
		}
		return $this->private_response( new WP_REST_Response( $this->format_annotation( $updated ), 200 ) );
	}

	/** Deletes the current user's reading annotation.
	 *
	 * @param WP_REST_Request $request Current REST request.
	 * @return WP_REST_Response|WP_Error Deletion response or request error.
	 */
	public function delete_annotation( $request ) {
		if ( ! $this->expected_principal_is_current( $request->get_params() ) ) {
			return $this->annotation_principal_changed_error();
		}

		$annotation_id = (int) $request['id'];
		$row           = $this->get_annotation_row( $annotation_id );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( ! $row ) {
			return new WP_Error( 'not_found', __( 'Annotation not found.', 'free-library' ), array( 'status' => 404 ) );
		}
		$identity = $this->annotation_row_identity( $row, $annotation_id );
		if ( null === $identity ) {
			return new WP_Error( 'db_error', __( 'Could not delete annotation.', 'free-library' ), array( 'status' => 500 ) );
		}

		global $wpdb;
		$table  = Free_Library_Database::instance()->get_table_name( 'reading_annotations' );
		$result = $wpdb->delete(
			$table,
			$identity,
			array( '%d', '%d', '%d', '%d' )
		);

		if (
			! is_int( $result )
			|| ( 0 !== $result && 1 !== $result )
			|| '' !== $wpdb->last_error
			|| ! $this->annotation_is_absent( $annotation_id )
		) {
			return new WP_Error( 'db_error', __( 'Could not delete annotation.', 'free-library' ), array( 'status' => 500 ) );
		}

		return $this->private_response(
			new WP_REST_Response(
				array(
					'deleted'    => true,
					'annotation' => $this->format_annotation( $row ),
				),
				200
			)
		);
	}

	/** Checks whether a WordPress user is logged in.
	 *
	 * @return bool Whether a WordPress user is logged in.
	 */
	public function check_logged_in() {
		return is_user_logged_in();
	}

	/**
	 * Admit new progress writes and annotation creation after context policy.
	 *
	 * Item-level contexts retain their existing behavior. Explicit versions must
	 * be PDF/EPUB reader media according to the resolver's existing alias and
	 * legacy filename inference. Canonical non-reader types and YouTube sources
	 * cannot use a spoofed reader filename or request format to gain admission.
	 * This does not change retained-history reads, existing-annotation mutations,
	 * explicit request-format semantics, or reference-writer coordination.
	 *
	 * @param array<string,mixed> $context Successfully resolved current context.
	 * @return true|WP_Error True on admission, otherwise a finite unsupported error.
	 */
	private function admit_new_reader_reference( array $context ): true|WP_Error {
		if ( 0 === (int) $context['version_id'] ) {
			return true;
		}

		$version     = $context['version'] ?? null;
		$file_type   = is_object( $version ) ? strtolower( trim( (string) ( $version->file_type ?? '' ) ) ) : '';
		$source_type = is_object( $version ) ? strtolower( trim( (string) ( $version->source_type ?? '' ) ) ) : '';
		if ( ! is_object( $version ) || ! in_array( $context['format'] ?? null, array( 'pdf', 'epub' ), true ) || 'youtube' === $source_type || in_array( $file_type, array( 'video', 'audio', 'image' ), true ) || str_starts_with( $file_type, 'video/' ) || str_starts_with( $file_type, 'audio/' ) || str_starts_with( $file_type, 'image/' ) ) {
			return new WP_Error( 'reader_version_unsupported', __( 'Reading progress and annotations require a PDF or EPUB file version.', 'free-library' ), array( 'status' => 400 ) );
		}

		return true;
	}

	/** Resolves the authorized item and version context.
	 *
	 * @param WP_REST_Request $request  Current REST request.
	 * @param bool            $required Whether missing item context is an error.
	 * @return ReadingContext|WP_Error|null Resolved context, error, or optional absence.
	 * @phpstan-return ($required is true ? ReadingContext|WP_Error : ReadingContext|WP_Error|null)
	 */
	private function resolve_reader_context( $request, $required ) {
		$params     = $request->get_params();
		$item_id    = isset( $params['item_id'] ) ? absint( $params['item_id'] ) : 0;
		$version_id = isset( $params['version_id'] ) ? absint( $params['version_id'] ) : 0;

		if ( ! $item_id && ! $version_id ) {
			return $required
				? new WP_Error( 'bad_request', __( 'An item or file version is required.', 'free-library' ), array( 'status' => 400 ) )
				: null;
		}

		global $wpdb;
		$db             = Free_Library_Database::instance();
		$items_table    = $db->get_table_name( 'items' );
		$versions_table = $db->get_table_name( 'item_versions' );
		$version        = null;

		if ( $version_id ) {
			$version = $wpdb->get_row(
				$wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is fixed by Free_Library_Database; version ID remains a typed placeholder.
					"SELECT * FROM {$versions_table} WHERE id = %d",
					$version_id
				)
			);
			if ( ! empty( $wpdb->last_error ) ) {
				return $this->reading_workspace_database_error( __( 'Could not load the file version.', 'free-library' ) );
			}
			if ( ! $version || (int) $version->item_id <= 0 || ! in_array( (string) ( $version->readiness_status ?? '' ), array( 'ready', Free_Library_Derived_Editions::WAITING ), true ) ) {
				return new WP_Error( 'reader_version_not_found', __( 'File version not found.', 'free-library' ), array( 'status' => 404 ) );
			}
			// Before any other answer: a waiting edition is there only for those who
			// may edit the item (ADR-0209).
			if ( Free_Library_Derived_Editions::WAITING === $version->readiness_status ) {
				$owner = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $items_table, (int) $version->item_id ) );
				if ( ! empty( $wpdb->last_error ) ) {
					return $this->reading_workspace_database_error( __( 'Could not load the reading item.', 'free-library' ) );
				}
				if ( ! $owner || ! Free_Library_Policy_Service::allows_version_state( $version, $owner, (int) get_current_user_id() ) ) {
					return new WP_Error( 'reader_version_not_found', __( 'File version not found.', 'free-library' ), array( 'status' => 404 ) );
				}
			}

			if ( $item_id && $item_id !== (int) $version->item_id ) {
				if ( Free_Library_Policy_Service::conceals_item( free_library_get_item_for_permissions( (int) $version->item_id ) ) ) {
					return new WP_Error( 'reader_version_not_found', __( 'File version not found.', 'free-library' ), array( 'status' => 404 ) );
				}
				return new WP_Error( 'bad_request', __( 'The file version does not belong to this item.', 'free-library' ), array( 'status' => 400 ) );
			}

			$item_id = (int) $version->item_id;
		}

		$item = $wpdb->get_row(
			$wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is fixed by Free_Library_Database; item ID remains a typed placeholder.
				"SELECT * FROM {$items_table} WHERE id = %d",
				$item_id
			)
		);
		if ( ! empty( $wpdb->last_error ) ) {
			return $this->reading_workspace_database_error( __( 'Could not load the reading item.', 'free-library' ) );
		}
		if ( ! $item ) {
			return new WP_Error( 'reader_item_not_found', __( 'Item not found.', 'free-library' ), array( 'status' => 404 ) );
		}
		if ( 'publish' !== (string) ( $item->status ?? '' ) && ! Free_Library_Policy_Service::allows_publication_state( $item, (int) get_current_user_id() ) ) {
			return new WP_Error( 'reader_item_not_found', __( 'Item not found.', 'free-library' ), array( 'status' => 404 ) );
		}

		$share_token           = $this->get_share_token( $request );
		$content_read_decision = Free_Library_Policy_Service::decide_item_content_read( $item, $share_token );
		if ( empty( $content_read_decision['allowed'] ) ) {
			if ( Free_Library_Policy_Service::conceals_item( $item ) ) {
				return $version
					? new WP_Error( 'reader_version_not_found', __( 'File version not found.', 'free-library' ), array( 'status' => 404 ) )
					: new WP_Error( 'reader_item_not_found', __( 'Item not found.', 'free-library' ), array( 'status' => 404 ) );
			}
			return new WP_Error( 'rest_forbidden', __( 'You do not have permission to read this item.', 'free-library' ), array( 'status' => 403 ) );
		}

		return array(
			'item_id'    => $item_id,
			'version_id' => $version_id,
			'item'       => $item,
			'version'    => $version,
			'format'     => $version ? $this->get_reader_format( $version ) : '',
		);
	}

	/** Checks that a stored reading row contains the exact intended write fields.
	 *
	 * @param array<string,mixed> $row      Stored reading database row.
	 * @param array<string,mixed> $expected Intended stored fields.
	 * @return bool Whether all expected fields match.
	 */
	private function reading_row_matches_write( array $row, array $expected ): bool {
		$identity_fields = array( 'id', 'user_id', 'item_id', 'version_id' );
		foreach ( $expected as $key => $value ) {
			if ( ! array_key_exists( $key, $row ) ) {
				return false;
			}

			if ( in_array( $key, $identity_fields, true ) ) {
				if ( ! is_int( $value ) || 0 > $value ) {
					return false;
				}

				$actual = $row[ $key ];
				if ( is_int( $actual ) ) {
					if ( $actual !== $value ) {
						return false;
					}
				} elseif (
					! is_string( $actual )
					|| 1 !== preg_match( '/\A(?:0|[1-9][0-9]*)\z/', $actual )
					|| (string) $value !== $actual
				) {
					return false;
				}

				continue;
			}

			if ( 'progress_percent' === $key ) {
				if (
					! is_numeric( $row[ $key ] )
					|| ! is_finite( (float) $row[ $key ] )
					|| ! is_numeric( $value )
					|| ! is_finite( (float) $value )
					|| (float) $row[ $key ] !== (float) $value
				) {
					return false;
				}

				continue;
			}

			if ( $row[ $key ] !== $value ) {
				return false;
			}
		}

		return true;
	}

	/** Loads a progress row owned by the current user.
	 *
	 * @param int $progress_id Current user's progress row ID.
	 * @return array<string,mixed>|WP_Error|null Row, read error, or missing row.
	 */
	private function get_progress_row( $progress_id ) {
		global $wpdb;
		$table = Free_Library_Database::instance()->get_table_name( 'reading_progress' );
		$row   = $wpdb->get_row(
			$wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is fixed by Free_Library_Database; progress and current-user IDs remain typed placeholders.
				"SELECT * FROM {$table} WHERE id = %d AND user_id = %d LIMIT 1",
				$progress_id,
				get_current_user_id()
			),
			ARRAY_A
		);
		if ( ! empty( $wpdb->last_error ) ) {
			return $this->reading_workspace_database_error( __( 'Could not load the saved reading progress.', 'free-library' ) );
		}
		return $row;
	}

	/** Loads an annotation row owned by the current user.
	 *
	 * @param int $annotation_id Current user's annotation row ID.
	 * @return array<string,mixed>|WP_Error|null Row, read error, or missing row.
	 */
	private function get_annotation_row( $annotation_id ) {
		global $wpdb;
		$db                = Free_Library_Database::instance();
		$annotations_table = $db->get_table_name( 'reading_annotations' );
		$items_table       = $db->get_table_name( 'items' );

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Annotation and item tables are fixed by Free_Library_Database; annotation ID and current user ID remain typed placeholders.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT a.*, i.title AS item_title, i.slug AS item_slug
                FROM {$annotations_table} a
                LEFT JOIN {$items_table} i ON a.item_id = i.id
                WHERE a.id = %d AND a.user_id = %d
                LIMIT 1",
				$annotation_id,
				get_current_user_id()
			),
			ARRAY_A
		);
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if ( ! empty( $wpdb->last_error ) ) {
			return $this->reading_workspace_database_error( __( 'Could not load the reading annotation.', 'free-library' ) );
		}

		return $row;
	}

	/** Parses a stored nonnegative identity value without lossy coercion.
	 *
	 * @param mixed $value Stored identity value.
	 * @return int|null Native integer value, or null when invalid.
	 */
	private function annotation_identity_value( mixed $value ): ?int {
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

	/** Validates the exact ownership and reference identity of a stored annotation.
	 *
	 * @param array<string,mixed> $row           Stored annotation row.
	 * @param int                 $annotation_id Requested annotation ID.
	 * @return array{id:int,user_id:int,item_id:int,version_id:int}|null Validated native identity, or null.
	 */
	private function annotation_row_identity( array $row, int $annotation_id ): ?array {
		$identity = array();
		foreach ( array( 'id', 'user_id', 'item_id', 'version_id' ) as $field ) {
			if ( ! array_key_exists( $field, $row ) ) {
				return null;
			}

			$value = $this->annotation_identity_value( $row[ $field ] );
			if ( null === $value ) {
				return null;
			}
			$identity[ $field ] = $value;
		}

		if (
			0 >= $annotation_id
			|| 0 >= $identity['id']
			|| $annotation_id !== $identity['id']
			|| 0 >= $identity['user_id']
			|| get_current_user_id() !== $identity['user_id']
		) {
			return null;
		}

		return $identity;
	}

	/** Captures the complete exact stored preimage required for an annotation update.
	 *
	 * @param array<string,mixed> $row           Stored annotation row.
	 * @param int                 $annotation_id Requested annotation ID.
	 * @return array<string,int|string|null>|null Complete stored preimage, or null when malformed.
	 */
	private function annotation_write_preimage( array $row, int $annotation_id ): ?array {
		$identity = $this->annotation_row_identity( $row, $annotation_id );
		if ( null === $identity ) {
			return null;
		}

		$preimage = $identity;
		foreach ( array( 'format', 'annotation_type', 'visibility', 'created_at', 'updated_at' ) as $field ) {
			if ( ! array_key_exists( $field, $row ) || ! is_string( $row[ $field ] ) ) {
				return null;
			}
			$preimage[ $field ] = $row[ $field ];
		}

		foreach ( array( 'locator_json', 'selected_text', 'note', 'color', 'citation_text', 'tags', 'sort_key' ) as $field ) {
			if ( ! array_key_exists( $field, $row ) || ( null !== $row[ $field ] && ! is_string( $row[ $field ] ) ) ) {
				return null;
			}
			$preimage[ $field ] = $row[ $field ];
		}

		return $preimage;
	}

	/** Checks global by-ID absence after an annotation delete.
	 *
	 * @param int $annotation_id Deleted annotation ID.
	 * @return bool Whether the uncached global lookup proves absence.
	 */
	private function annotation_is_absent( int $annotation_id ): bool {
		global $wpdb;
		$table = Free_Library_Database::instance()->get_table_name( 'reading_annotations' );
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE id = %d LIMIT 1',
				$table,
				$annotation_id
			),
			ARRAY_A
		);

		return null === $row && '' === $wpdb->last_error;
	}

	/** Formats a reading progress database row.
	 *
	 * @param array<string,mixed> $row Progress database row.
	 * @return array<string,mixed> Response projection.
	 */
	private function format_progress( $row ) {
		$progress = array(
			'id'               => (int) $row['id'],
			'user_id'          => (int) $row['user_id'],
			'item_id'          => (int) $row['item_id'],
			'version_id'       => (int) $row['version_id'],
			'format'           => $row['format'],
			'locator'          => $this->decode_json_value( $row['locator_json'] ),
			'progress_percent' => (float) $row['progress_percent'],
			'last_read_at'     => $row['last_read_at'],
			'created_at'       => $row['created_at'],
			'updated_at'       => $row['updated_at'],
			'updated_at_epoch' => $this->get_progress_updated_at_epoch( $row['updated_at'] ),
		);

		if ( array_key_exists( 'item_title', $row ) || array_key_exists( 'item_slug', $row ) ) {
			$progress['item'] = array(
				'id'        => (int) $row['item_id'],
				'title'     => isset( $row['item_title'] ) ? $row['item_title'] : '',
				'slug'      => isset( $row['item_slug'] ) ? $row['item_slug'] : '',
				'permalink' => $this->item_permalink_from_row_slug( $row ),
			);
		}

		if ( array_key_exists( 'version_original_filename', $row ) || array_key_exists( 'version_variant_label', $row ) ) {
			$progress['version'] = array(
				'id'                => (int) $row['version_id'],
				'original_filename' => isset( $row['version_original_filename'] ) ? $row['version_original_filename'] : '',
				'variant_label'     => isset( $row['version_variant_label'] ) ? $row['version_variant_label'] : '',
				'file_type'         => isset( $row['version_file_type'] ) ? $row['version_file_type'] : '',
				'language_code'     => isset( $row['version_language_code'] ) ? $row['version_language_code'] : '',
			);
		}

		return $progress;
	}

	/** Converts a stored site-local progress timestamp to a Unix timestamp.
	 *
	 * @param mixed $value Stored MySQL timestamp.
	 * @return int|null Unix timestamp, or null for an invalid value.
	 */
	private function get_progress_updated_at_epoch( mixed $value ): ?int {
		if ( ! is_string( $value ) ) {
			return null;
		}

		if ( 1 !== preg_match( '/\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\z/', $value ) ) {
			return null;
		}

		$timestamp = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, wp_timezone() );
		$errors    = DateTimeImmutable::getLastErrors();

		if (
			false === $timestamp
			|| (
				false !== $errors
				&& ( 0 !== $errors['warning_count'] || 0 !== $errors['error_count'] )
			)
		) {
			return null;
		}

		if ( $timestamp->format( 'Y-m-d H:i:s' ) !== $value ) {
			return null;
		}

		return $timestamp->getTimestamp();
	}

	/** Formats a reading annotation database row.
	 *
	 * @param array<string,mixed> $row Annotation database row.
	 * @return array<string,mixed> Response projection.
	 */
	private function format_annotation( $row ) {
		return array(
			'id'              => (int) $row['id'],
			'user_id'         => (int) $row['user_id'],
			'item_id'         => (int) $row['item_id'],
			'version_id'      => (int) $row['version_id'],
			'format'          => $row['format'],
			'annotation_type' => $row['annotation_type'],
			'locator'         => $this->decode_json_value( $row['locator_json'] ),
			'selected_text'   => $row['selected_text'],
			'note'            => $row['note'],
			'color'           => $row['color'],
			'citation_text'   => $row['citation_text'],
			'tags'            => $this->decode_annotation_tags( $row['tags'] ?? '' ),
			'visibility'      => $row['visibility'],
			'sort_key'        => ! empty( $row['sort_key'] ) ? $row['sort_key'] : Free_Library_Reading_Workspace_Migration::derive_sort_key( $row['locator_json'] ?? '' ),
			'created_at'      => $row['created_at'],
			'updated_at'      => $row['updated_at'],
			'item'            => array(
				'id'        => (int) $row['item_id'],
				'title'     => isset( $row['item_title'] ) ? $row['item_title'] : '',
				'slug'      => isset( $row['item_slug'] ) ? $row['item_slug'] : '',
				'permalink' => $this->item_permalink_from_row_slug( $row ),
			),
		);
	}

	/** Encodes an admitted opaque locator value.
	 *
	 * @param mixed $value Opaque locator input.
	 * @return string|WP_Error Encoded JSON or validation error.
	 */
	private function normalize_json_param( $value ) {
		if ( null === $value || '' === $value ) {
			return '';
		}

		if ( is_array( $value ) || is_object( $value ) ) {
			$decoded = $value;
		} elseif ( ! is_string( $value ) ) {
			return new WP_Error( 'bad_request', __( 'Locator must be JSON data.', 'free-library' ), array( 'status' => 400 ) );
		} else {
			$decoded = json_decode( $value, true );
			if ( json_last_error() !== JSON_ERROR_NONE ) {
				return new WP_Error( 'bad_request', __( 'Locator must be valid JSON.', 'free-library' ), array( 'status' => 400 ) );
			}
		}

		$encoded = wp_json_encode( $decoded );
		if ( false === $encoded ) {
			return new WP_Error( 'bad_request', __( 'Locator must be valid JSON.', 'free-library' ), array( 'status' => 400 ) );
		}
		if ( strlen( $encoded ) > self::MAX_LOCATOR_BYTES ) {
			return new WP_Error( 'bad_request', __( 'The locator must not exceed 64 KB.', 'free-library' ), array( 'status' => 400 ) );
		}

		return $encoded;
	}

	/**
	 * The place in a recording, in the one shape that is stored: seconds from the
	 * start, and the length the player found, if it did.
	 *
	 * @param string $locator_json Encoded locator as sent.
	 * @return string|WP_Error
	 */
	private function audio_locator( string $locator_json ): string|WP_Error {
		$locator  = json_decode( $locator_json, true );
		$seconds  = is_array( $locator ) ? ( $locator['seconds'] ?? null ) : null;
		$duration = is_array( $locator ) ? ( $locator['duration'] ?? null ) : null;
		$is_time  = static fn( mixed $value ): bool => ( is_int( $value ) || is_float( $value ) ) && is_finite( (float) $value ) && $value >= 0;
		if ( ! is_array( $locator ) || 'audio' !== ( $locator['format'] ?? null ) || ! $is_time( $seconds ) || ( null !== $duration && ! $is_time( $duration ) ) ) {
			return new WP_Error( 'bad_request', __( 'The locator of a recording needs format audio, seconds and a duration or null.', 'free-library' ), array( 'status' => 400 ) );
		}
		return (string) wp_json_encode(
			array(
				'format'   => 'audio',
				'seconds'  => $seconds,
				'duration' => $duration,
			)
		);
	}

	/** Checks sanitised annotation text against its character limits.
	 *
	 * @param array<string,mixed> $data Sanitised annotation fields to check.
	 * @return WP_Error|null Limit error, or null when every present field fits.
	 */
	private function annotation_text_limit_error( $data ) {
		$limits = array(
			'note'          => array( self::MAX_NOTE_CHARS, __( 'The annotation note must not exceed 20,000 characters.', 'free-library' ) ),
			'selected_text' => array( self::MAX_SELECTED_TEXT_CHARS, __( 'The selected text must not exceed 20,000 characters.', 'free-library' ) ),
			'citation_text' => array( self::MAX_CITATION_TEXT_CHARS, __( 'The citation text must not exceed 4,000 characters.', 'free-library' ) ),
		);
		foreach ( $limits as $field => $limit ) {
			if ( array_key_exists( $field, $data ) && mb_strlen( (string) $data[ $field ] ) > $limit[0] ) {
				return new WP_Error( 'bad_request', $limit[1], array( 'status' => 400 ) );
			}
		}
		return null;
	}

	/** Adds the private no-store cache headers to a reading response.
	 *
	 * @param WP_REST_Response $response Response built by this controller.
	 * @return WP_REST_Response Response with cache headers.
	 */
	private function private_response( $response ) {
		$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
		$response->header( 'Pragma', 'no-cache' );
		return $response;
	}

	/** Builds an item permalink from a row's already-joined slug.
	 *
	 * @param array<string,mixed> $row Reading row with an optional item_slug.
	 * @return string Permalink for the joined slug, or empty when there is none.
	 */
	private function item_permalink_from_row_slug( $row ) {
		$slug = isset( $row['item_slug'] ) && is_string( $row['item_slug'] ) ? $row['item_slug'] : '';
		if ( '' === $slug ) {
			return '';
		}
		if ( function_exists( 'free_library_get_item_permalink_from_slug' ) ) {
			return (string) free_library_get_item_permalink_from_slug( $slug );
		}
		if ( function_exists( 'free_library_get_item_permalink' ) && ! is_numeric( $slug ) ) {
			return (string) free_library_get_item_permalink( $slug );
		}
		return '';
	}

	/** Validates a progress row's identity for an exact-owner write.
	 *
	 * @param array<string,mixed> $existing  Stored progress row.
	 * @param int                 $user_id   Expected owner.
	 * @param int                 $item_id   Expected item.
	 * @param int                 $version_id Expected version.
	 * @return int|null Validated progress row ID, or null when malformed.
	 */
	private function validated_progress_existing_id( $existing, $user_id, $item_id, $version_id ) {
		if ( ! array_key_exists( 'id', $existing ) ) {
			return null;
		}
		$raw_existing_id = $existing['id'];
		$existing_id     = null;
		if ( is_int( $raw_existing_id ) && 0 < $raw_existing_id ) {
			$existing_id = $raw_existing_id;
		} elseif (
			is_string( $raw_existing_id )
			&& 1 === preg_match( '/\A(?:0|[1-9][0-9]*)\z/', $raw_existing_id )
			&& 0 < (int) $raw_existing_id
			&& (string) (int) $raw_existing_id === $raw_existing_id
		) {
			$existing_id = (int) $raw_existing_id;
		}
		if (
			null === $existing_id
			|| ! $this->reading_row_matches_write(
				$existing,
				array(
					'id'         => $existing_id,
					'user_id'    => $user_id,
					'item_id'    => $item_id,
					'version_id' => $version_id,
				)
			)
			|| ! array_key_exists( 'created_at', $existing )
			|| ! is_string( $existing['created_at'] )
			|| ! array_key_exists( 'locator_json', $existing )
			|| ( null !== $existing['locator_json'] && ! is_string( $existing['locator_json'] ) )
		) {
			return null;
		}
		return $existing_id;
	}

	/** Checks whether a database error is the progress unique-key race.
	 *
	 * @param mixed $error Database error text from the failed insert.
	 * @return bool Whether the error reports a duplicate user_item_version entry.
	 */
	private function progress_insert_duplicate_error( $error ) {
		return is_string( $error )
			&& false !== strpos( $error, 'Duplicate entry' )
			&& false !== strpos( $error, 'user_item_version' );
	}

	/** Decodes a stored opaque locator value.
	 *
	 * @param mixed $value Stored JSON value.
	 * @return mixed Decoded JSON root or unavailable value.
	 */
	private function decode_json_value( $value ) {
		if ( ! is_string( $value ) || '' === $value ) {
			return null;
		}

		$decoded = json_decode( $value, true );
		return json_last_error() === JSON_ERROR_NONE ? $decoded : null;
	}

	/** Decodes stored annotation tags.
	 *
	 * @param mixed $value Stored annotation tags.
	 * @return list<string> Normalized tags.
	 */
	private function decode_annotation_tags( $value ) {
		if ( empty( $value ) ) {
			return array();
		}

		$decoded = json_decode( $value, true );
		if ( json_last_error() === JSON_ERROR_NONE && is_array( $decoded ) ) {
			return $this->sanitize_annotation_tags_param( $decoded );
		}

		return $this->sanitize_annotation_tags_param( $value );
	}

	/** Adds the requested collection scope to a prepared query.
	 *
	 * @param list<string>     $where              SQL predicates to extend.
	 * @param list<int|string> $values             Prepared values to extend.
	 * @param string           $item_id_expression Item ID SQL expression.
	 * @param int              $collection_id      Collection filter ID.
	 * @return WP_Error|null Collection scope error, if any.
	 */
	private function add_collection_filter_sql( &$where, &$values, $item_id_expression, $collection_id ) {
		if ( $collection_id <= 0 ) {
			return null;
		}

		$collection_ids = $this->get_manageable_collection_scope_ids( $collection_id );
		if ( is_wp_error( $collection_ids ) ) {
			return $collection_ids;
		}
		if ( empty( $collection_ids ) ) {
			$where[] = '1 = 0';
			return null;
		}

		$relationships_table = Free_Library_Database::instance()->get_table_name( 'collection_relationships' );
		$placeholders        = implode( ',', array_fill( 0, count( $collection_ids ), '%d' ) );
		$where[]             = "EXISTS (
            SELECT 1
            FROM {$relationships_table} cr
            WHERE cr.item_id = {$item_id_expression}
            AND cr.collection_id IN ({$placeholders})
        )";
		array_push( $values, ...$collection_ids );
		return null;
	}

	/** Resolves manageable descendant collection IDs.
	 *
	 * @param int $collection_id Requested collection ID.
	 * @return list<int>|WP_Error Collection IDs or read error.
	 */
	private function get_manageable_collection_scope_ids( $collection_id ) {
		$collection_id = absint( $collection_id );
		if ( $collection_id <= 0 || ! free_library_user_can_read_collection( $collection_id ) ) {
			return array();
		}

		global $wpdb;
		$collections_table = Free_Library_Database::instance()->get_table_name( 'collections' );
		$collection_ids    = array( $collection_id );
		$seen              = array( $collection_id => true );
		$queue             = array( $collection_id );

		while ( ! empty( $queue ) ) {
			$children = $wpdb->get_col(
				$wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The collections table is fixed by Free_Library_Database; bounded descendant IDs use generated typed placeholders.
					"SELECT id FROM {$collections_table} WHERE parent_id IN (" . implode( ',', array_fill( 0, count( $queue ), '%d' ) ) . ')',
					...$queue
				)
			);
			if ( ! empty( $wpdb->last_error ) ) {
				return $this->reading_workspace_database_error( __( 'Could not inspect the collection scope.', 'free-library' ) );
			}

			$queue = array();
			foreach ( $children ? $children : array() as $child_id ) {
				$child_id = (int) $child_id;
				if ( $child_id <= 0 || isset( $seen[ $child_id ] ) ) {
					continue;
				}

				$seen[ $child_id ] = true;
				$collection_ids[]  = $child_id;
				$queue[]           = $child_id;
			}
		}

		return $collection_ids;
	}

	/** Checks whether the request selects the progress list.
	 *
	 * @param WP_REST_Request $request Current REST request.
	 * @return bool Whether request parameters select the list.
	 */
	private function is_progress_list_request( $request ) {
		foreach ( array( 'limit', 'offset', 'search', 'date_filter', 'collection_id' ) as $param ) {
			if ( $request->get_param( $param ) !== null ) {
				return true;
			}
		}

		return false;
	}

	/** Checks whether the request selects the annotation list.
	 *
	 * @param WP_REST_Request $request Current REST request.
	 * @return bool Whether request parameters select the list.
	 */
	private function is_annotation_list_request( $request ) {
		foreach ( array( 'limit', 'offset', 'search', 'date_filter', 'tag', 'collection_id' ) as $param ) {
			if ( $request->get_param( $param ) !== null ) {
				return true;
			}
		}

		return false;
	}

	/** Sanitizes a reading workspace search term.
	 *
	 * @param mixed $value Search input.
	 * @return string Sanitized search text.
	 */
	private function sanitize_search_param( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}

		return mb_substr( sanitize_text_field( $value ), 0, 200 );
	}

	/** Sanitizes an annotation tag filter.
	 *
	 * @param mixed $value Tag filter input.
	 * @return string Sanitized tag filter.
	 */
	private function sanitize_annotation_tag_filter( $value ) {
		$tags = $this->sanitize_annotation_tags_param( $value );
		return empty( $tags ) ? '' : $tags[0];
	}

	/** Sanitizes annotation tags into a unique list.
	 *
	 * @param mixed $value Annotation tags input.
	 * @return list<string> Normalized tags.
	 */
	private function sanitize_annotation_tags_param( $value ) {
		if ( null === $value || '' === $value ) {
			return array();
		}

		if ( is_string( $value ) ) {
			$raw_value = $value;
			$decoded   = json_decode( $raw_value, true );
			$values    = json_last_error() === JSON_ERROR_NONE && is_array( $decoded )
				? $decoded
				: preg_split( '/[,;\n]+/', $raw_value );
		} elseif ( is_array( $value ) ) {
			$values = $value;
		} else {
			return array();
		}

		$tags = array();
		$seen = array();
		foreach ( $values as $tag ) {
			if ( is_array( $tag ) || is_object( $tag ) ) {
				continue;
			}

			$tag = preg_replace( '/\s+/', ' ', trim( ltrim( (string) $tag, "# \t\n\r\0\x0B" ) ) );
			$tag = sanitize_text_field( $tag );
			if ( '' === $tag ) {
				continue;
			}

			$tag = function_exists( 'mb_substr' ) ? mb_substr( $tag, 0, 40 ) : substr( $tag, 0, 40 );
			$key = function_exists( 'mb_strtolower' ) ? mb_strtolower( $tag ) : strtolower( $tag );
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}

			$seen[ $key ] = true;
			$tags[]       = $tag;
			if ( count( $tags ) >= 20 ) {
				break;
			}
		}

		return $tags;
	}

	/** Sanitizes a reading date filter.
	 *
	 * @param mixed $value Date filter input.
	 * @return string Sanitized date filter.
	 */
	private function sanitize_reading_date_filter( $value ) {
		$filter = sanitize_key( (string) $value );
		return in_array( $filter, array( 'today', 'week', 'month' ), true ) ? $filter : '';
	}

	/** Builds the SQL predicate for a reading date filter.
	 *
	 * @param string           $primary_column   Primary date SQL expression.
	 * @param string           $secondary_column Secondary date SQL expression.
	 * @param string           $date_filter      Sanitized date filter.
	 * @param list<int|string> $values           Prepared values to extend.
	 * @return string SQL predicate.
	 */
	private function get_date_filter_sql( $primary_column, $secondary_column, $date_filter, &$values ) {
		// WordPress returns site-local time as a pseudo-epoch; gmdate() avoids applying the PHP timezone again.
		$timestamp = current_time( 'timestamp' );
		if ( 'today' === $date_filter ) {
			$from = gmdate( 'Y-m-d 00:00:00', $timestamp );
		} elseif ( 'week' === $date_filter ) {
			$from = gmdate( 'Y-m-d H:i:s', $timestamp - 7 * DAY_IN_SECONDS );
		} else {
			$from = gmdate( 'Y-m-d H:i:s', $timestamp - 30 * DAY_IN_SECONDS );
		}

		$values[] = $from;
		$values[] = $from;
		return "({$primary_column} >= %s OR {$secondary_column} >= %s)";
	}

	/** Sanitizes an annotation type.
	 *
	 * @param mixed $value Annotation type input.
	 * @return string Sanitized annotation type.
	 */
	private function sanitize_annotation_type( $value ) {
		$type = sanitize_key( $value );
		return in_array( $type, array( 'bookmark', 'highlight', 'note', 'citation' ), true ) ? $type : '';
	}

	/** Sanitizes a reader format.
	 *
	 * @param mixed $value Reader format input.
	 * @return string Sanitized reader format.
	 */
	private function sanitize_reader_format( $value ) {
		$format = sanitize_key( $value );
		return in_array( $format, array( 'pdf', 'epub' ), true ) ? $format : '';
	}

	/** Sanitizes annotation visibility.
	 *
	 * @param mixed $value Visibility input.
	 * @return string Sanitized visibility.
	 */
	private function sanitize_visibility( $value ) {
		$visibility = sanitize_key( $value );
		return 'private' === $visibility ? 'private' : 'private';
	}

	/** Sanitizes text and limits its length.
	 *
	 * @param mixed $value      Text input.
	 * @param int   $max_length Maximum output length.
	 * @return string Sanitized text.
	 */
	private function sanitize_short_text( $value, $max_length ) {
		if ( is_array( $value ) || is_object( $value ) ) {
			return '';
		}

		return mb_substr( sanitize_text_field( (string) $value ), 0, $max_length );
	}

	/** Sanitizes a text request parameter.
	 *
	 * @param array<string,mixed> $params Request parameters.
	 * @param string              $key    Text parameter name.
	 * @return string Sanitized text.
	 */
	private function sanitize_text_param( $params, $key ) {
		if ( ! array_key_exists( $key, $params ) || is_array( $params[ $key ] ) || is_object( $params[ $key ] ) ) {
			return '';
		}

		return sanitize_textarea_field( (string) $params[ $key ] );
	}

	/** Clamps the reading progress percentage.
	 *
	 * @param mixed $value Progress percentage input.
	 * @return float Clamped progress percentage.
	 */
	private function clamp_progress_percent( $value ) {
		$progress = is_numeric( $value ) ? (float) $value : 0.0;
		return min( max( $progress, 0.0 ), 100.0 );
	}

	/** Derives the sort key from stored locator JSON.
	 *
	 * @param mixed $locator_json Stored locator JSON, including historical nulls.
	 * @return string Derived sort key.
	 */
	private function derive_sort_key( $locator_json ) {
		return Free_Library_Reading_Workspace_Migration::derive_sort_key( $locator_json );
	}

	/** Checks whether the reading workspace schema is ready.
	 *
	 * @return bool Whether the schema is ready.
	 */
	private function reading_workspace_schema_is_ready() {
		$status = Free_Library_Reading_Workspace_Migration::schema_status();
		return ! empty( $status['ready'] );
	}

	/** Checks an optional expected WordPress principal against the current user.
	 *
	 * @param array<string,mixed> $params Request parameters.
	 * @return bool Whether the expected principal is absent or exactly current.
	 */
	private function expected_principal_is_current( array $params ): bool {
		if ( ! array_key_exists( 'expected_user_id', $params ) ) {
			return true;
		}

		$expected_user_id = $params['expected_user_id'];
		return is_int( $expected_user_id )
			&& 0 < $expected_user_id
			&& get_current_user_id() === $expected_user_id;
	}

	/** Creates the fixed annotation principal-changed response error.
	 *
	 * @return WP_Error Annotation principal-changed error.
	 */
	private function annotation_principal_changed_error(): WP_Error {
		return new WP_Error(
			'reader_principal_changed',
			__( 'The reading session has changed. Reload the reader before changing saved items.', 'free-library' ),
			array( 'status' => 403 )
		);
	}

	/** Creates the migration required response error.
	 *
	 * @return WP_Error Migration required response error.
	 */
	private function reading_workspace_migration_required_error() {
		return new WP_Error(
			'free_library_reading_workspace_migration_required',
			__( 'Reading workspace maintenance is required before this operation can continue.', 'free-library' ),
			array( 'status' => 503 )
		);
	}

	/** Creates a generic database response error.
	 *
	 * @param string $message Safe error message.
	 * @return WP_Error Generic database response error.
	 */
	private function reading_workspace_database_error( $message ) {
		return new WP_Error( 'db_error', $message, array( 'status' => 500 ) );
	}

	/** Infers a reader format from version metadata.
	 *
	 * @param stdClass $version Ready version row.
	 * @return string Reader format inferred from version metadata.
	 */
	private function get_reader_format( $version ) {
		return free_library_reader_format_for_version( $version );
	}

	/** Extracts the request's opaque share token.
	 *
	 * @param WP_REST_Request $request Current REST request.
	 * @return string Opaque share token.
	 */
	private function get_share_token( $request ) {
		return free_library_get_request_share_token( $request );
	}
}
