<?php
/**
 * REST search and import endpoints for Free Library.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-own-works.php';
if ( ! class_exists( 'Free_Library_Creator_Presentation_Adapter' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-creator-presentation-adapter.php';
}
require_once dirname( __DIR__ ) . '/services/class-free-library-book-metadata-service.php';
require_once dirname( __DIR__ ) . '/services/class-free-library-cover-fetcher.php';

/**
 * Registers REST searches for catalogue authors, users, items, books, and articles.
 *
 * @phpstan-type OpenAlexArticleRow array{openalex_id: string, title: string, author_names: list<string>, author: string, journal: string, volume: string, issue: string, pages: string, year: int|'', doi: string}
 * @phpstan-type OpenAlexArticleResponse array{articles: list<OpenAlexArticleRow>, pagination: array{total_pages: int, current_page: int}}
 */
class Free_Library_REST_Searches_Controller {
	/**
	 * REST API namespace supplied by the API singleton.
	 *
	 * @var string
	 */
	protected $namespace;

	/**
	 * Base path for this controller's REST routes.
	 *
	 * @var string
	 */
	protected $rest_base = 'searches';

	/**
	 * Bounded ordered candidate window read before the policy filter.
	 *
	 * @var int
	 */
	private const ITEM_SEARCH_CANDIDATE_LIMIT = 50;

	/**
	 * Maximum policy-admitted item suggestions returned to the picker.
	 *
	 * @var int
	 */
	private const ITEM_SEARCH_RESULT_LIMIT = 10;

	/**
	 * Book metadata lookup service.
	 *
	 * @var Free_Library_Book_Metadata_Service
	 */
	private $book_metadata;

	/**
	 * Bounded cover fetch boundary with optional host integration.
	 *
	 * @var Free_Library_Cover_Fetcher
	 */
	private Free_Library_Cover_Fetcher $cover_fetcher;


	/**
	 * Initialize the REST namespace.
	 *
	 * @return void
	 */
	public function __construct() {
		$this->namespace     = Free_Library_REST_API::instance()->get_namespace();
		$this->book_metadata = new Free_Library_Book_Metadata_Service();
		$this->cover_fetcher = new Free_Library_Cover_Fetcher();
	}

	/**
	 * Register the search and import routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		// Internal searches (autocomplete).
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/authors',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'search_authors' ),
					'permission_callback' => array( $this, 'check_logged_in' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/users',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'search_users' ),
					'permission_callback' => array( $this, 'check_logged_in' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/items',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'search_items' ),
					'permission_callback' => array( $this, 'check_logged_in' ),
				),
			)
		);

		// External searches.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/books',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'search_books' ),
					'permission_callback' => array( $this, 'check_logged_in' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/books/import',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'import_book' ),
					'permission_callback' => array( $this, 'check_logged_in' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/articles',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'search_articles' ),
					'permission_callback' => array( $this, 'check_logged_in' ),
				),
			)
		);
	}

	/**
	 * Search catalogue authors available to the current visitor.
	 *
	 * @param WP_REST_Request $request Current REST request.
	 * @return WP_REST_Response|WP_Error Author results or a database failure.
	 */
	public function search_authors( $request ) {
		global $wpdb;

		$term = $request->get_param( 'term' );
		if ( null === $term ) {
			$term = '';
		}
		if ( ! is_string( $term ) && ! is_int( $term ) && ( ! is_float( $term ) || ! is_finite( $term ) ) ) {
			return new WP_Error(
				'rest_invalid_param',
				__( 'Provide a valid author search term.', 'free-library' ),
				array(
					'status' => 400,
					'field'  => 'term',
				)
			);
		}
		$search_term = (string) $term;
		if ( '' === $search_term ) {
			return new WP_REST_Response( array(), 200 );
		}
		$search_term = mb_substr( sanitize_text_field( wp_unslash( $search_term ) ), 0, 100 );
		if ( '' === $search_term ) {
			return new WP_REST_Response( array(), 200 );
		}

		$db_manager       = Free_Library_Database::instance();
		$authors_table    = $db_manager->get_table_name( 'authors' );
		$aliases_table    = $db_manager->get_table_name( 'author_aliases' ); // Get alias table.
		$items_table      = $db_manager->get_table_name( 'items' );
		$author_rel_table = $db_manager->get_table_name( 'item_author_relationships' );
		$is_editor        = free_library_is_editor_or_admin();

		$like_term = '%' . $wpdb->esc_like( $search_term ) . '%';

		// 1. Search in Main Authors Table + Aliases Table.
		// Candidates are ordered before the bounded window. Members match
		// authors through the catalogue discovery predicate, and LMS-marked
		// rows keep the same owned/ambiguous authority as decide_item_discover().
		$author_where  = '(a.name LIKE %s OR aa.alias_name LIKE %s)';
		$author_params = array( $like_term, $like_term );
		$policy_where  = array();
		$policy_params = array();
		if ( ! $is_editor ) {
			$discovery = Free_Library_Policy_Service::begin_catalogue_discovery( array( 'include' => array( 1 ) ) );
			if ( ! $discovery->is_valid() ) {
				return new WP_Error( 'db_error', __( 'The author search could not be completed.', 'free-library' ), array( 'status' => 500 ) );
			}
			$predicates    = $discovery->initial_predicates();
			$policy_where  = array_map(
				static function ( $clause ) {
					return '(' . $clause . ')';
				},
				$predicates['where']
			);
			$policy_params = array_values( $predicates['query_params'] );
			$author_where .= ' AND EXISTS ( SELECT 1 FROM ' . $author_rel_table . ' ar_author_search INNER JOIN ' . $items_table . ' i ON i.id = ar_author_search.item_id WHERE ar_author_search.author_id = a.id AND ' . implode( ' AND ', $policy_where ) . ' )';
			$author_params = array_merge( $author_params, $policy_params );
		} else {
			$told = Free_Library_Policy_Service::told_authors_sql( 'a' );
			if ( null !== $told ) {
				$author_where .= ' AND ' . $told['sql'];
				$author_params = array_merge( $author_params, $told['query_params'] );
			}
		}
		$authors_sql = "SELECT DISTINCT a.id, a.name, a.author_type, a.slug, a.photo_path, a.network_user_id, a.bio, a.override_photo, a.override_bio FROM {$authors_table} a LEFT JOIN {$aliases_table} aa ON a.id = aa.author_id WHERE {$author_where} ORDER BY a.name ASC, a.id ASC LIMIT 50";
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Both table identifiers are fixed; the search and policy values are bound below.
		$authors_from_db = $wpdb->get_results( $wpdb->prepare( $authors_sql, $author_params ) );
		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'db_error', __( 'The author search could not be completed.', 'free-library' ), array( 'status' => 500 ) );
		}

		if ( ! $is_editor && ! empty( $authors_from_db ) ) {
			$candidate_ids = array();
			foreach ( $authors_from_db as $candidate_author ) {
				$candidate_id = (int) ( $candidate_author->id ?? 0 );
				if ( $candidate_id > 0 ) {
					$candidate_ids[ $candidate_id ] = true;
				}
			}
			$candidate_ids = array_keys( $candidate_ids );
			sort( $candidate_ids, SORT_NUMERIC );
			$excluded_lms_ids = array();
			$admitted_lms_ids = array();
			if ( ! empty( $candidate_ids ) ) {
				$candidate_placeholders = implode( ',', array_fill( 0, count( $candidate_ids ), '%d' ) );
				$potential_sql          = "SELECT DISTINCT i.id, i.lms_mode, i.extra_data FROM {$author_rel_table} ar_author_search INNER JOIN {$items_table} i ON i.id = ar_author_search.item_id WHERE ar_author_search.author_id IN ({$candidate_placeholders}) AND i.status = 'publish' AND ( COALESCE(i.lms_mode, 0) NOT IN (0, 1) OR COALESCE(i.extra_data, '') LIKE %s OR COALESCE(i.extra_data, '') LIKE %s OR COALESCE(i.extra_data, '') LIKE %s )";
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Both table identifiers are fixed; author IDs and marker patterns are bound below.
				$potential_rows = $wpdb->get_results( $wpdb->prepare( $potential_sql, array_merge( $candidate_ids, array( '%lms_course_id%', '%lms_sync_mode%', '%lms_entity_type%' ) ) ) );
				if ( ! empty( $wpdb->last_error ) || ! is_array( $potential_rows ) ) {
					return new WP_Error( 'db_error', __( 'The author search could not be completed.', 'free-library' ), array( 'status' => 500 ) );
				}
				$course_decisions = array();
				foreach ( $potential_rows as $potential_row ) {
					$projection     = Free_Library_LMS_Projection_Classifier::classify( $potential_row );
					$potential_id   = (int) ( $potential_row->id ?? 0 );
					if ( $potential_id < 1 || in_array( $projection['kind'], array( 'standalone', 'linked' ), true ) ) {
						continue;
					}
					$visible = false;
					if ( 'owned' === $projection['kind'] && class_exists( 'Free_Library_LMS_Adapter' ) ) {
						$course_id = (int) $projection['course_id'];
						$action    = 'attachment' === $projection['entity_type'] ? 'content' : 'overview';
						if ( ! isset( $course_decisions[ $course_id ][ $action ] ) ) {
							$course_decisions[ $course_id ][ $action ] = Free_Library_LMS_Adapter::authorize_projection( $course_id, $action, null );
						}
						$visible = 'allow' === $course_decisions[ $course_id ][ $action ]['decision'];
					}
					if ( $visible ) {
						$admitted_lms_ids[] = $potential_id;
					} else {
						$excluded_lms_ids[] = $potential_id;
					}
				}
				$excluded_lms_ids = array_values( array_unique( $excluded_lms_ids ) );
				$admitted_lms_ids = array_values( array_unique( $admitted_lms_ids ) );
				if ( ! empty( $excluded_lms_ids ) || ! empty( $admitted_lms_ids ) ) {
					$refined_item_where = array();
					$refined_params     = $policy_params;
					$policy_sql         = implode( ' AND ', $policy_where );
					$exclusion_sql      = '';
					if ( ! empty( $excluded_lms_ids ) ) {
						$exclusion_sql = ' AND i.id NOT IN (' . implode( ',', array_fill( 0, count( $excluded_lms_ids ), '%d' ) ) . ')';
						array_push( $refined_params, ...$excluded_lms_ids );
					}
					$admission_sql = '';
					if ( ! empty( $admitted_lms_ids ) ) {
						$admission_sql = ' OR i.id IN (' . implode( ',', array_fill( 0, count( $admitted_lms_ids ), '%d' ) ) . ')';
						array_push( $refined_params, ...$admitted_lms_ids );
					}
					$refined_where = '( ( ' . $policy_sql . $exclusion_sql . ' )' . $admission_sql . ' )';
					$refined_sql   = "SELECT DISTINCT a.id, a.name, a.author_type, a.slug, a.photo_path, a.network_user_id, a.bio, a.override_photo, a.override_bio FROM {$authors_table} a LEFT JOIN {$aliases_table} aa ON a.id = aa.author_id WHERE (a.name LIKE %s OR aa.alias_name LIKE %s) AND EXISTS ( SELECT 1 FROM {$author_rel_table} ar_author_search INNER JOIN {$items_table} i ON i.id = ar_author_search.item_id WHERE ar_author_search.author_id = a.id AND {$refined_where} ) ORDER BY a.name ASC, a.id ASC LIMIT 50";
					// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Both table identifiers are fixed; every search, policy and LMS value is bound below.
					$authors_from_db = $wpdb->get_results( $wpdb->prepare( $refined_sql, array_merge( array( $like_term, $like_term ), $refined_params ) ) );
					if ( ! empty( $wpdb->last_error ) || ! is_array( $authors_from_db ) ) {
						return new WP_Error( 'db_error', __( 'The author search could not be completed.', 'free-library' ), array( 'status' => 500 ) );
					}
				}
			}
		}

		$results    = array();
		$seen_names = array();

		// Add DB Authors (Structured/host).
		foreach ( $authors_from_db as $author ) {
			if ( ! isset( $seen_names[ $author->name ] ) ) {

				// Resolve Photo URL.
				$photo_url      = '';
				$override_photo = ! empty( $author->override_photo );

				if ( 'custom' === $author->author_type || $override_photo ) {
					if ( ! empty( $author->photo_path ) ) {
						$photo_url = free_library_get_local_file_url( $author->photo_path );
					}
				} elseif ( 'network' === $author->author_type && ! empty( $author->network_user_id ) && function_exists( 'bp_core_fetch_avatar' ) ) {
					$photo_url = Free_Library_Creator_Presentation_Adapter::thumbnail_avatar_url( $author->network_user_id );
				}

				// Resolve Bio.
				$bio          = '';
				$override_bio = ! empty( $author->override_bio );

				if ( 'custom' === $author->author_type || $override_bio ) {
					$bio = wp_trim_words( strip_tags( $author->bio ?? '' ), 20 );
				} elseif ( 'network' === $author->author_type && ! empty( $author->network_user_id ) ) {
					$bp_bio        = '';
					$bp_bio_hidden = false;
					if ( function_exists( 'bp_get_profile_field_data' ) ) {
						$bio_field_name = get_option( 'free_library_bp_bio_field_name', 'Bio' );
						if ( ! empty( $bio_field_name ) ) {
							if ( ! Free_Library_Creator_Presentation_Adapter::profile_field_is_visible( $author->network_user_id, $bio_field_name ) ) {
								$bp_bio_hidden = true;
							} else {
								$bp_bio = Free_Library_Creator_Presentation_Adapter::profile_field_value( $author->network_user_id, $bio_field_name );
							}
						}
					}
					if ( ! $bp_bio_hidden && empty( $bp_bio ) ) {
						$bp_bio = Free_Library_Creator_Presentation_Adapter::wordpress_biography_is_visible( $author->network_user_id ) ? get_the_author_meta( 'description', $author->network_user_id ) : '';
					}
					$bio = wp_trim_words( strip_tags( $bp_bio ), 20 );
				}

				$result = array(
					'id'          => (int) $author->id,
					'label'       => $author->name,
					'name'        => $author->name,
					'value'       => $author->name,
					'author_type' => $author->author_type,
					'slug'        => $author->slug,
					'photo_url'   => $photo_url,
					'bio'         => $bio,
				);
				if ( $is_editor ) {
					$result['network_user_id'] = (int) $author->network_user_id;
				}
				$results[]                   = $result;
				$seen_names[ $author->name ] = true;
			}
		}

		// Sort results.
		usort(
			$results,
			function ( $a, $b ) {
				return strcasecmp( $a['label'], $b['label'] );
			}
		);

		return new WP_REST_Response( array_slice( $results, 0, 10 ), 200 );
	}

	/**
	 * Search WordPress users for autocomplete.
	 *
	 * @param WP_REST_Request $request Current REST request.
	 * @return WP_REST_Response Matching WordPress users.
	 */
	public function search_users( $request ) {
		$search_term = $request->get_param( 'term' ) ? mb_substr( sanitize_text_field( wp_unslash( $request->get_param( 'term' ) ) ), 0, 100 ) : '';
		if ( empty( $search_term ) ) {
			return new WP_REST_Response( array(), 200 );
		}

		$user_query = new WP_User_Query(
			array(
				'search'         => '*' . $search_term . '*',
				'search_columns' => free_library_is_editor_or_admin()
					? array( 'user_login', 'user_email', 'user_nicename', 'display_name' )
					: array( 'user_nicename', 'display_name' ),
				'number'         => 10,
				'fields'         => array( 'ID', 'display_name' ),
			)
		);

		$users   = $user_query->get_results();
		$results = array();

		if ( ! empty( $users ) ) {
			foreach ( $users as $user ) {
				$results[] = array(
					'id'     => $user->ID,
					'label'  => $user->display_name,
					'value'  => $user->display_name,
					'avatar' => Free_Library_Creator_Presentation_Adapter::thumbnail_avatar_url( $user->ID ),
				);
			}
		}

		return new WP_REST_Response( $results, 200 );
	}

	/**
	 * Search discoverable catalogue items for editor and member pickers.
	 *
	 * @param WP_REST_Request $request Current REST request.
	 * @return WP_REST_Response|WP_Error Item results or a database failure.
	 */
	public function search_items( $request ) {
		global $wpdb;

		$term      = $request->get_param( 'term' );
		$archetype = $request->get_param( 'archetype' );
		foreach ( array( $term, $archetype ) as $input ) {
			if ( null !== $input && ( ! is_scalar( $input ) || ( is_float( $input ) && ! is_finite( $input ) ) ) ) {
				return new WP_Error( 'rest_invalid_param', __( 'Provide valid item search parameters.', 'free-library' ), array( 'status' => 400 ) );
			}
		}
		$exclude = $request->get_param( 'exclude' );
		if ( is_object( $exclude ) || is_resource( $exclude ) ) {
			return new WP_Error( 'rest_invalid_param', __( 'Provide valid item search parameters.', 'free-library' ), array( 'status' => 400 ) );
		}
		foreach ( (array) $exclude as $entry ) {
			if ( null !== $entry && ! is_scalar( $entry ) ) {
				return new WP_Error( 'rest_invalid_param', __( 'Provide valid item search parameters.', 'free-library' ), array( 'status' => 400 ) );
			}
		}
		$search_term = $term ? mb_substr( sanitize_text_field( wp_unslash( (string) $term ) ), 0, 100 ) : '';
		$archetype   = $archetype ? sanitize_text_field( (string) $archetype ) : '';
		$exclude_ids = $exclude ? array_map( 'intval', array_values( (array) $exclude ) ) : array();
		if ( empty( $search_term ) ) {
			return new WP_REST_Response( array(), 200 );
		}

		$failure = new WP_Error( 'db_error', __( 'The item search could not be completed.', 'free-library' ), array( 'status' => 500 ) );
		$db      = $wpdb;
		try {
			$db_manager  = Free_Library_Database::instance();
			$items_table = $db_manager->get_table_name( 'items' );
			$terms_table = $db_manager->get_table_name( 'terms' );
			$rel_table   = $db_manager->get_table_name( 'term_relationships' );
			// date_created is selected because DISTINCT forbids ordering by a
			// column the select list does not contain (MySQL error 3065).
			$sql         = "SELECT DISTINCT i.id, i.title, i.status, i.visibility, i.access_level, i.author_id, i.sharing_token, i.lms_mode, i.extra_data, i.is_unlisted, i.parent_id, i.date_created FROM {$items_table} i";
			$join        = '';
			$where       = array( "i.status = 'publish'", 'i.parent_id = 0', 'i.title LIKE %s' );
			$args        = array( '%' . $db->esc_like( $search_term ) . '%' );
			$known = Free_Library_Own_Works::known_sql( 'i' );
			if ( null !== $known ) {
				// Or the works of others would take the places of those that can be picked.
				$where[] = $known['sql'];
				array_push( $args, ...$known['query_params'] );
			}
			if ( ! free_library_is_editor_or_admin() ) {
				// Unlisted items stay out of member pickers; their owner keeps
				// them, and editors keep seeing the whole catalogue.
				$where[] = '(i.is_unlisted = 0 OR i.author_id = %d)';
				$args[]  = get_current_user_id();
			}
			if ( ! empty( $archetype ) ) {
				$join   .= " JOIN {$rel_table} r ON i.id = r.item_id JOIN {$terms_table} t ON r.term_id = t.term_id";
				$where[] = "t.taxonomy = 'type' AND t.logical_archetype = %s";
				$args[]  = $archetype;
			}
			if ( ! empty( $exclude_ids ) ) {
				$placeholders = implode( ',', array_fill( 0, count( $exclude_ids ), '%d' ) );
				$where[]      = "i.id NOT IN ($placeholders)";
				array_push( $args, ...$exclude_ids );
			}
			$sql .= $join . ' WHERE ' . implode( ' AND ', $where ) . ' ORDER BY i.date_created DESC, i.id DESC LIMIT ' . self::ITEM_SEARCH_CANDIDATE_LIMIT;
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed registry identifiers/clauses; all request values remain prepared bindings.
			$prepared = $db->prepare( $sql, $args );
			if ( ! is_string( $prepared ) || '' === $prepared || $wpdb !== $db ) {
				return $failure;
			}
			$items = $this->read_item_search_rows( $db, $prepared );
			if ( false === $items || $wpdb !== $db ) {
				return $failure;
			}
			$seen = array();
			foreach ( $items as $item ) {
				if ( ! $this->item_search_candidate( $item ) ) {
					return $failure;
				}
				$id = (int) $item->id;
				if ( isset( $seen[ $id ] ) ) {
					return $failure;
				}
				$seen[ $id ] = true;
			}
			$results = array();
			foreach ( $items as $item ) {
				$decision = Free_Library_Policy_Service::decide_item_discover( $item );
				if ( '' !== $this->item_search_diagnostic( $db ) || $wpdb !== $db || ! $this->item_search_decision( $decision, (int) $item->id ) ) {
					return $failure;
				}
				if ( true === $decision['allowed'] ) {
					$title     = stripslashes( $item->title );
					$results[] = array(
						'id'    => (int) $item->id,
						'label' => $title,
						'value' => $title,
					);
					if ( count( $results ) >= self::ITEM_SEARCH_RESULT_LIMIT ) {
						break;
					}
				}
			}
			return new WP_REST_Response( $results, 200 );
		} catch ( Throwable $error ) {
			return $failure;
		}
	}

	/**
	 * Require a real bounded native list while preserving driver suppression.
	 *
	 * @param wpdb   $db Captured WordPress driver.
	 * @param string $sql Exact prepared candidate query.
	 * @return list<mixed>|false Native candidate list or uncertainty.
	 */
	private function read_item_search_rows( $db, string $sql ): array|false {
		$previous = null;
		$result   = false;
		try {
			$previous = $db->suppress_errors( true );
			if ( ! $this->item_search_suppression( $previous ) ) {
				return false;
			}
			$rows = $this->item_search_list( $db->get_results( $sql ) );
			if ( '' === $this->item_search_diagnostic( $db ) && false !== $rows ) {
				$result = $rows;
			}
		} catch ( Throwable $error ) {
			$result = false;
		} finally {
			if ( $this->item_search_suppression( $previous ) ) {
				try {
					$diagnostic = $this->item_search_diagnostic( $db );
					$restored   = $db->suppress_errors( $previous );
					if ( ! $this->item_search_suppression( $restored ) || $diagnostic !== $this->item_search_diagnostic( $db ) ) {
						$result = false;
					}
				} catch ( Throwable $error ) {
					$result = false;
				}
			}
		}
		return $result;
	}

	/**
	 * Admit every consumed native candidate field before policy or formatting.
	 *
	 * @param mixed $item Raw database candidate.
	 * @return bool Whether the complete selected row can be consumed safely.
	 */
	private function item_search_candidate( mixed $item ): bool {
		if ( ! $item instanceof stdClass || stdClass::class !== get_class( $item ) ) {
			return false;
		}
		$fields = get_object_vars( $item );
		foreach ( array( 'id', 'title', 'status', 'visibility', 'access_level', 'author_id', 'sharing_token', 'lms_mode', 'extra_data', 'is_unlisted', 'parent_id' ) as $field ) {
			if ( ! array_key_exists( $field, $fields ) ) {
				return false;
			}
		}
		$author_id = is_int( $item->author_id ) || is_string( $item->author_id ) ? filter_var( $item->author_id, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0 ) ) ) : false;
		$id        = is_int( $item->id ) || is_string( $item->id ) ? filter_var(
			$item->id,
			FILTER_VALIDATE_INT,
			array(
				'options' => array(
					'min_range' => 1,
					'max_range' => min( PHP_INT_MAX, 9007199254740991 ),
				),
			)
		) : false;
		return false !== $id && (string) $id === (string) $item->id && is_string( $item->title ) && 'publish' === $item->status
			&& ( is_string( $item->visibility ) || null === $item->visibility ) && is_string( $item->access_level )
			&& false !== $author_id && (string) $author_id === (string) $item->author_id && ( is_string( $item->sharing_token ) || null === $item->sharing_token )
			&& ( is_int( $item->lms_mode ) || is_string( $item->lms_mode ) || null === $item->lms_mode ) && ( is_string( $item->extra_data ) || null === $item->extra_data )
			&& in_array( $item->is_unlisted, array( 0, 1, '0', '1' ), true ) && in_array( $item->parent_id, array( 0, '0' ), true );
	}

	/**
	 * Validate the factual native list independently of the wpdb PHPDoc promise.
	 *
	 * @param mixed $rows Actual required-read result.
	 * @return list<mixed>|false Admitted bounded list or uncertainty.
	 */
	private function item_search_list( mixed $rows ): array|false {
		return is_array( $rows ) && array_is_list( $rows ) && count( $rows ) <= self::ITEM_SEARCH_CANDIDATE_LIMIT ? $rows : false;
	}

	/**
	 * Check only the consumed canonical discovery envelope, without granting access.
	 *
	 * @param mixed $decision Actual canonical policy return.
	 * @param int   $id Admitted native subject identity.
	 * @return bool Whether the policy envelope can be consumed.
	 */
	private function item_search_decision( mixed $decision, int $id ): bool {
		return is_array( $decision ) && 1 === ( $decision['schema_version'] ?? null ) && is_bool( $decision['allowed'] ?? null )
			&& 'discover' === ( $decision['operation'] ?? null ) && is_array( $decision['subject'] ?? null )
			&& 'item' === ( $decision['subject']['kind'] ?? null ) && ( $decision['subject']['id'] ?? null ) === $id;
	}

	/**
	 * Observe a fresh raw diagnostic around callback-bearing policy and native reads.
	 *
	 * @param wpdb $db Captured WordPress driver.
	 * @return mixed Factual native diagnostic cell.
	 * @phpstan-impure
	 */
	private function item_search_diagnostic( $db ): mixed {
		return get_object_vars( $db )['last_error'] ?? null;
	}

	/**
	 * Admit actual suppression results at the native boundary.
	 *
	 * @param mixed $value Native suppression return.
	 * @return bool Whether a previous native mode was acknowledged.
	 */
	private function item_search_suppression( mixed $value ): bool {
		return is_bool( $value );
	}

	/**
	 * Search the configured external book catalogues.
	 *
	 * @param WP_REST_Request $request Current REST request.
	 * @return WP_REST_Response|WP_Error Book results or a provider failure.
	 */
	public function search_books( $request ) {
		$query     = $request->get_param( 'query' ) ? mb_substr( sanitize_text_field( $request->get_param( 'query' ) ), 0, 200 ) : '';
		$search_by = in_array( $request->get_param( 'search_by' ), array( 'title', 'author', 'isbn', 'all' ), true ) ? $request->get_param( 'search_by' ) : 'all';
		$api       = in_array( $request->get_param( 'api' ), array( 'auto', 'google', 'openlibrary' ), true ) ? $request->get_param( 'api' ) : 'auto';
		$page      = $request->get_param( 'page' ) ? min( 1000, max( 1, intval( $request->get_param( 'page' ) ) ) ) : 1;
		$raw_exact = $request->get_param( 'exact' );
		$exact     = is_string( $raw_exact ) ? rest_sanitize_boolean( $raw_exact ) : (bool) $raw_exact;
		$result    = $this->book_metadata->search( $query, $search_by, $api, $page, $exact );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Fetch book metadata for an ISBN and return the import response.
	 *
	 * @param WP_REST_Request $request Current REST request.
	 * @return WP_REST_Response|WP_Error Book metadata or a finite request/provider failure.
	 */
	public function import_book( $request ) {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'rest_not_logged_in', __( 'Authentication is required.', 'free-library' ), array( 'status' => 401 ) );
		}

		$isbn = $request->get_param( 'isbn' ) ? mb_substr( sanitize_text_field( $request->get_param( 'isbn' ) ), 0, 32 ) : '';
		if ( empty( $isbn ) ) {
			return new WP_Error( 'bad_request', __( 'Please provide an ISBN.', 'free-library' ), array( 'status' => 400 ) );
		}

		$source = in_array( $request->get_param( 'source' ), array( 'google', 'openlibrary' ), true ) ? $request->get_param( 'source' ) : 'google';
		$result = $this->book_metadata->lookup_by_isbn( $isbn, $source );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		// Sideload cover image.
		$result['thumbnail_id'] = 0;
		if ( ! empty( $result['thumbnail_url'] ) && current_user_can( 'upload_files' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';

			$image_url    = $result['thumbnail_url'];
			$content_type = '';
			$extensions   = array();
			$tmp          = '';
			$resource     = $this->cover_fetcher->fetch( $image_url );

			if ( ! is_wp_error( $resource ) ) {
				$content_type = $resource['content_type'];
				$extensions   = array(
					'image/jpeg' => 'jpg',
					'image/png'  => 'png',
					'image/webp' => 'webp',
					'image/gif'  => 'gif',
				);
				$tmp          = wp_tempnam( sanitize_title( $result['title'] ) . '.' . ( $extensions[ $content_type ] ?? 'img' ) );
				$body         = $resource['body'];
				if ( ! $tmp || file_put_contents( $tmp, $body, LOCK_EX ) !== strlen( $body ) ) {
					if ( $tmp ) {
						@unlink( $tmp );
					}
					$tmp = '';
				}
			}

			if ( '' !== $tmp ) {
				$file_array    = array(
					'name'     => sanitize_title( $result['title'] ) . '.' . ( $extensions[ $content_type ] ?? 'jpg' ),
					'tmp_name' => $tmp,
				);
				$attachment_id = media_handle_sideload( $file_array, 0, $result['title'] );

				@unlink( $tmp );

				if ( ! is_wp_error( $attachment_id ) ) {
					$result['thumbnail_id']  = $attachment_id;
					$result['thumbnail_url'] = wp_get_attachment_thumb_url( $attachment_id );
				}
			}
		}

		return new WP_REST_Response(
			array(
				'data'    => $result,
				'message' => __( 'Book data fetched successfully!', 'free-library' ),
			),
			200
		);
	}

	/**
	 * Search OpenAlex for scholarly articles.
	 *
	 * @param WP_REST_Request $request Current REST request.
	 * @return WP_REST_Response|WP_Error Article results or an invalid-query error.
	 */
	public function search_articles( $request ) {
		$raw_query = $request->get_param( 'query' );
		$query     = is_string( $raw_query ) ? trim( sanitize_text_field( $raw_query ) ) : '';
		$query     = mb_substr( $query, 0, 200 );

		if ( '' === $query ) {
			return new WP_Error( 'bad_request', __( 'Please provide a search term.', 'free-library' ), array( 'status' => 400 ) );
		}

		$raw_search_by = $request->get_param( 'search_by' );
		$search_by     = in_array( $raw_search_by, array( 'title', 'author', 'doi' ), true ) ? $raw_search_by : 'title';
		$raw_page      = $request->get_param( 'page' );
		if ( null !== $raw_page && ! is_scalar( $raw_page ) ) {
			return new WP_Error( 'bad_request', __( 'The page parameter is invalid.', 'free-library' ), array( 'status' => 400 ) );
		}
		$page = $raw_page ? min( 1000, max( 1, intval( $raw_page ) ) ) : 1;

		if ( 'doi' === $search_by ) {
			$query = preg_replace( '/^(https?:\/\/)?(dx\.)?doi\.org\//i', '', $query );
			if ( ! is_string( $query ) || '' === $query ) {
				return new WP_Error( 'bad_request', __( 'Please provide a search term.', 'free-library' ), array( 'status' => 400 ) );
			}
		}

		$results = $this->_search_openalex_articles( $query, $search_by, $page );
		if ( is_wp_error( $results ) ) {
			return $results;
		}

		return new WP_REST_Response( $results, 200 );
	}





































	/**
	 * Search OpenAlex for articles and build the existing result envelope.
	 *
	 * @param string $query Sanitized article query.
	 * @param string $search_by Selected article search field.
	 * @param int    $page Requested page.
	 * @return OpenAlexArticleResponse|WP_Error Article results, pagination, or a finite provider error.
	 */
	private function _search_openalex_articles( $query, $search_by, $page ) {
		$items_per_page = 10;
		$base_url       = 'https://api.openalex.org/works';
		$params         = array(
			'per-page' => $items_per_page,
			'page'     => $page,
		);

		if ( 'doi' === $search_by ) {
			$request_url = $base_url . '/https://doi.org/' . rawurlencode( $query );
		} else {
			if ( 'author' === $search_by ) {
				$author_phrase    = str_replace( '\\', '\\\\', $query );
				$author_phrase    = str_replace( '"', '\\"', $author_phrase );
				$params['filter'] = 'raw_author_name.search:"' . $author_phrase . '"';
			} else {
				$params['search.title'] = $query;
			}
			$request_url = $base_url . '?' . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
		}

		try {
			$response = $this->external_json_get( $request_url );
		} catch ( Throwable $error ) {
			return $this->openalex_lookup_error();
		}

		if ( ! is_array( $response ) || ! isset( $response['response'] ) || ! is_array( $response['response'] ) || ! array_key_exists( 'code', $response['response'] ) || ! array_key_exists( 'body', $response ) || ! is_string( $response['body'] ) ) {
			return $this->openalex_lookup_error();
		}

		$response_code = $response['response']['code'];
		if ( ! is_int( $response_code ) && ! is_string( $response_code ) ) {
			return $this->openalex_lookup_error();
		}

		if ( 'doi' === $search_by && ( 404 === $response_code || '404' === $response_code ) ) {
			return array(
				'articles'   => array(),
				'pagination' => array(
					'total_pages'  => 0,
					'current_page' => $page,
				),
			);
		}

		if ( 200 !== $response_code && '200' !== $response_code ) {
			return $this->openalex_lookup_error();
		}

		try {
			$data = json_decode( $response['body'], false, 512, JSON_THROW_ON_ERROR );
		} catch ( JsonException $error ) {
			return $this->openalex_lookup_error();
		}

		if ( ! is_object( $data ) ) {
			return $this->openalex_lookup_error();
		}

		if ( 'doi' === $search_by ) {
			$article = $this->openalex_article_row( $data );
			if ( is_wp_error( $article ) ) {
				return $article;
			}

			return array(
				'articles'   => array( $article ),
				'pagination' => array(
					'total_pages'  => 1,
					'current_page' => $page,
				),
			);
		}

		if ( ! property_exists( $data, 'results' ) || ! is_array( $data->results ) || 10 < count( $data->results ) ) {
			return $this->openalex_lookup_error();
		}
		$results = $data->results;
		if ( ! empty( $results ) && array_keys( $results ) !== range( 0, count( $results ) - 1 ) ) {
			return $this->openalex_lookup_error();
		}

		if ( ! property_exists( $data, 'meta' ) || ! is_object( $data->meta ) || ! property_exists( $data->meta, 'count' ) || ! is_int( $data->meta->count ) || 0 > $data->meta->count ) {
			return $this->openalex_lookup_error();
		}
		$total_items = $data->meta->count;

		$articles          = array();
		$seen_openalex_ids = array();
		foreach ( $results as $item ) {
			if ( ! is_object( $item ) ) {
				return $this->openalex_lookup_error();
			}

			$article = $this->openalex_article_row( $item );
			if ( is_wp_error( $article ) ) {
				return $article;
			}
			if ( isset( $seen_openalex_ids[ $article['openalex_id'] ] ) ) {
				return $this->openalex_lookup_error();
			}

			$seen_openalex_ids[ $article['openalex_id'] ] = true;
			$articles[]                                   = $article;
		}

		return array(
			'articles'   => $articles,
			'pagination' => array(
				'total_pages'  => min( 1000, (int) ceil( $total_items / $items_per_page ) ),
				'current_page' => $page,
			),
		);
	}

	/**
	 * Validate and project one OpenAlex work into the article response row.
	 *
	 * @param mixed $item Untrusted decoded OpenAlex work object.
	 * @return OpenAlexArticleRow|WP_Error Valid article row or a finite provider error.
	 */
	private function openalex_article_row( $item ) {
		if ( ! is_object( $item ) || ! property_exists( $item, 'id' ) || ! is_string( $item->id ) || 1 !== preg_match( '/^https:\/\/openalex\.org\/W[0-9]+$/D', $item->id ) ) {
			return $this->openalex_lookup_error();
		}

		$title = $this->openalex_optional_text( property_exists( $item, 'title' ) ? $item->title : null );
		if ( is_wp_error( $title ) ) {
			return $title;
		}

		$author_names = array();
		$authorships  = property_exists( $item, 'authorships' ) ? $item->authorships : null;
		if ( null !== $authorships ) {
			if ( ! is_array( $authorships ) || ( ! empty( $authorships ) && array_keys( $authorships ) !== range( 0, count( $authorships ) - 1 ) ) ) {
				return $this->openalex_lookup_error();
			}

			foreach ( $authorships as $authorship ) {
				if ( ! is_object( $authorship ) ) {
					return $this->openalex_lookup_error();
				}

				$raw_author_name = property_exists( $authorship, 'raw_author_name' ) ? $authorship->raw_author_name : null;
				if ( null !== $raw_author_name && ! is_string( $raw_author_name ) ) {
					return $this->openalex_lookup_error();
				}
				$author_name = is_string( $raw_author_name ) ? trim( $raw_author_name ) : '';

				if ( '' === $author_name && property_exists( $authorship, 'author' ) && null !== $authorship->author ) {
					if ( ! is_object( $authorship->author ) ) {
						return $this->openalex_lookup_error();
					}
					$display_name = property_exists( $authorship->author, 'display_name' ) ? $authorship->author->display_name : null;
					$author_name  = $this->openalex_optional_text( $display_name );
					if ( is_wp_error( $author_name ) ) {
						return $author_name;
					}
					$author_name = trim( $author_name );
				}

				if ( '' !== $author_name ) {
					$author_names[] = $author_name;
				}
			}
		}

		$journal = '';
		if ( property_exists( $item, 'primary_location' ) && null !== $item->primary_location ) {
			if ( ! is_object( $item->primary_location ) ) {
				return $this->openalex_lookup_error();
			}
			if ( property_exists( $item->primary_location, 'source' ) && null !== $item->primary_location->source ) {
				if ( ! is_object( $item->primary_location->source ) ) {
					return $this->openalex_lookup_error();
				}
				$journal = $this->openalex_optional_text(
					property_exists( $item->primary_location->source, 'display_name' ) ? $item->primary_location->source->display_name : null
				);
				if ( is_wp_error( $journal ) ) {
					return $journal;
				}
			}
		}

		$biblio = property_exists( $item, 'biblio' ) ? $item->biblio : null;
		if ( null !== $biblio && ! is_object( $biblio ) ) {
			return $this->openalex_lookup_error();
		}
		$volume = $this->openalex_optional_text( is_object( $biblio ) && property_exists( $biblio, 'volume' ) ? $biblio->volume : null, true );
		$issue  = $this->openalex_optional_text( is_object( $biblio ) && property_exists( $biblio, 'issue' ) ? $biblio->issue : null, true );
		$first  = $this->openalex_optional_text( is_object( $biblio ) && property_exists( $biblio, 'first_page' ) ? $biblio->first_page : null, true );
		$last   = $this->openalex_optional_text( is_object( $biblio ) && property_exists( $biblio, 'last_page' ) ? $biblio->last_page : null, true );
		foreach ( array( $volume, $issue, $first, $last ) as $biblio_field ) {
			if ( is_wp_error( $biblio_field ) ) {
				return $biblio_field;
			}
		}
		$pages = '' !== $first && '' !== $last ? $first . '–' . $last : $first;

		$year = '';
		if ( property_exists( $item, 'publication_year' ) && null !== $item->publication_year ) {
			if ( ! is_int( $item->publication_year ) || 0 > $item->publication_year || 9999 < $item->publication_year ) {
				return $this->openalex_lookup_error();
			}
			$year = $item->publication_year;
		}

		$doi = property_exists( $item, 'doi' ) ? $item->doi : null;
		if ( null !== $doi && ! is_string( $doi ) ) {
			return $this->openalex_lookup_error();
		}
		$doi = is_string( $doi ) ? $doi : '';
		if ( 0 === strpos( $doi, 'https://doi.org/' ) ) {
			$doi = substr( $doi, strlen( 'https://doi.org/' ) );
		}

		return array(
			'openalex_id'  => $item->id,
			'title'        => $title,
			'author_names' => $author_names,
			'author'       => implode( ', ', $author_names ),
			'journal'      => $journal,
			'volume'       => $volume,
			'issue'        => $issue,
			'pages'        => $pages,
			'year'         => $year,
			'doi'          => $doi,
		);
	}

	/**
	 * Admit one optional provider text value, optionally converting an integer.
	 *
	 * @param mixed $value Untrusted provider field.
	 * @param bool  $allow_integer Whether integer values may be converted to text.
	 * @return string|WP_Error Admitted text or a finite provider error.
	 */
	private function openalex_optional_text( $value, $allow_integer = false ) {
		if ( null === $value ) {
			return '';
		}
		if ( is_string( $value ) ) {
			return $value;
		}
		if ( $allow_integer && is_int( $value ) ) {
			return (string) $value;
		}
		return $this->openalex_lookup_error();
	}

	/**
	 * Return the fixed public article-lookup failure.
	 *
	 * @return WP_Error Finite provider-unavailable error.
	 */
	private function openalex_lookup_error() {
		return new WP_Error( 'article_lookup_unavailable', __( 'The article lookup could not be completed.', 'free-library' ), array( 'status' => 502 ) );
	}





	/**
	 * Send one bounded OpenAlex HTTP request.
	 *
	 * @param string $url Safe external URL.
	 * @return mixed Raw HTTP hook result; the consumer validates the runtime envelope.
	 */
	private function external_json_get( $url ) {
		return wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 15,
				'redirection'         => 3,
				'reject_unsafe_urls'  => true,
				'limit_response_size' => 2 * 1024 * 1024,
				'headers'             => array( 'Accept' => 'application/json' ),
			)
		);
	}

	/**
	 * Check whether a REST request has an authenticated WordPress user.
	 *
	 * @param WP_REST_Request $request Route request, retained for the REST callback contract.
	 * @return bool Whether a user is logged in.
	 */
	public function check_logged_in( $request ) {
		return is_user_logged_in();
	}

	/**
	 * Check the current user's editor or administrator capability.
	 *
	 * @param WP_REST_Request $request Route request, retained for the REST callback contract.
	 * @return bool Whether the user has the required capability.
	 */
	public function check_editor_admin_caps( $request ) {
		return free_library_is_editor_or_admin();
	}
}
