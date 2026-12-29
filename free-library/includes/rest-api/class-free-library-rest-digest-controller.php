<?php
/**
 * Current-principal digest reads and their finite REST projection.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-recommendations.php';

/** Read published digest candidates without disclosing hidden cardinality. */
class Free_Library_REST_Digest_Controller {
	/**
	 * Current REST namespace.
	 *
	 * @var string
	 */
	protected $namespace;
	/**
	 * Digest route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'digest';

	/** Bind this controller to the existing REST host. */
	public function __construct() {
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();
	}

	/**
	 * Register the existing authenticated digest route.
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
					'callback'            => array( $this, 'get_digest_items' ),
					'permission_callback' => array( $this, 'check_read_permissions' ),
					'args'                => array(
						'after'    => array(
							'description' => __( 'Limit results to items created after a specific date (ISO 8601).', 'free-library' ),
							'type'        => 'string',
							'format'      => 'date-time',
							'required'    => false,
						),
						'page'     => array(
							'type'              => 'integer',
							'minimum'           => 1,
							'default'           => 1,
							'sanitize_callback' => 'absint',
						),
						'per_page' => array(
							'type'              => 'integer',
							'minimum'           => 1,
							'maximum'           => 100,
							'default'           => 20,
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);
	}

	/**
	 * Fetch digest items.
	 *
	 * @param WP_REST_Request $request Validated route parameters.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_digest_items( $request ) {
		global $wpdb;
		$db_manager  = Free_Library_Database::instance();
		$items_table = $db_manager->get_table_name( 'items' );
		$terms_table = $db_manager->get_table_name( 'terms' );
		$rel_table   = $db_manager->get_table_name( 'term_relationships' );

		$page       = max( 1, (int) $request->get_param( 'page' ) );
		$per_page   = min( 100, max( 1, (int) $request->get_param( 'per_page' ) ) );
		$offset     = ( $page - 1 ) * $per_page;
		$after_date = $request->get_param( 'after' );

		$where_clauses = array( "i.status = 'publish'", 'i.is_unlisted = 0' );
		$query_args    = array( $items_table );

		// Convert the requested date to the existing local SQL representation.
		if ( ! empty( $after_date ) ) {
			if ( ! is_string( $after_date ) ) {
				return new WP_Error( 'bad_request', __( 'The digest after date is invalid.', 'free-library' ), array( 'status' => 400 ) );
			}
			try {
				$dt = new DateTime( $after_date );
			} catch ( Exception $error ) {
				return new WP_Error( 'bad_request', __( 'The digest after date is invalid.', 'free-library' ), array( 'status' => 400 ) );
			}
			$dt->setTimezone( new DateTimeZone( wp_timezone_string() ) );
			$where_clauses[] = 'i.date_created > %s';
			$query_args[]    = $dt->format( 'Y-m-d H:i:s' );
		}

		// Exclude subsidiary types before candidate pagination.
		$where_sql  = implode( ' AND ', $where_clauses );
		$where_sql .= " AND NOT EXISTS (
            SELECT 1 FROM %i tr
            JOIN %i t ON tr.term_id = t.term_id
            WHERE tr.item_id = i.id 
            AND t.taxonomy = 'type' 
            AND t.is_subsidiary = 1
        )";

		// Read the bounded candidates before policy projection.
		$sql = "SELECT i.*
				FROM %i i
                WHERE {$where_sql} 
                ORDER BY i.date_created DESC 
                LIMIT %d OFFSET %d";

		$query_args[] = $rel_table;
		$query_args[] = $terms_table;
		$query_args[] = $per_page;
		$query_args[] = $offset;

		try {
			$items = $wpdb->get_results(
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The template uses fixed clauses; table identifiers and admitted values are bound.
				$wpdb->prepare( $sql, $query_args )
			);
		} catch ( Throwable $error ) {
			return $this->digest_read_error();
		}
		if ( ! is_array( $items ) || ! empty( $wpdb->last_error ) ) {
			return $this->digest_read_error();
		}

		// Project only visible candidates; required failures cannot become a partial page.
		$visible_items = array();
		foreach ( $items as $item ) {
			if ( ! is_object( $item ) ) {
				return $this->digest_read_error();
			}
			$discover_decision = Free_Library_Policy_Service::decide_item_discover( $item );
			if ( empty( $discover_decision['allowed'] ) ) {
				continue;
			}
			$visible_items[] = $item;
		}

		// One label read for the whole page, then project in candidate order.
		$type_names = $this->read_type_names( $visible_items );
		if ( is_wp_error( $type_names ) ) {
			return $type_names;
		}

		$data = array();
		foreach ( $visible_items as $item ) {
			$data[] = $this->prepare_item_for_digest( $item, $type_names[ (int) $item->id ] ?? null );
		}

		// The SQL candidate count includes rows whose group/LMS policy cannot
		// be expressed safely here. Do not leak that hidden cardinality.
		$total_items = count( $data );

		$response = new WP_REST_Response( $data, 200 );
		$response->header( 'X-WP-Total', (string) $total_items );
		$response->header( 'X-WP-TotalPages', (string) (int) ceil( $total_items / $per_page ) );

		return $response;
	}

	/**
	 * Read the type labels of the visible digest candidates in one query.
	 *
	 * @param array<int,object> $items Visible candidate rows.
	 * @return array<int,string|null>|WP_Error Item ID => first type name, or a finite read error.
	 */
	private function read_type_names( array $items ) {
		global $wpdb;

		$item_ids = array();
		foreach ( $items as $item ) {
			$item_id = (int) ( $item->id ?? 0 );
			if ( $item_id > 0 ) {
				$item_ids[ $item_id ] = $item_id;
			}
		}
		if ( array() === $item_ids ) {
			return array();
		}

		$db_manager   = Free_Library_Database::instance();
		$terms_table  = $db_manager->get_table_name( 'terms' );
		$rel_table    = $db_manager->get_table_name( 'term_relationships' );
		$placeholders = implode( ',', array_fill( 0, count( $item_ids ), '%d' ) );

		// A missing label is valid; an unavailable label query is not.
		try {
			$rows = $wpdb->get_results(
				// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Two fixed table identifiers plus one bounded generated %d list; every value is prepared.
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed table identifiers and a bounded generated %d list; every item ID is prepared.
					"SELECT r.item_id, t.name FROM %i t JOIN %i r ON t.term_id = r.term_id WHERE r.item_id IN ({$placeholders}) AND t.taxonomy = 'type' ORDER BY r.item_id ASC, t.term_id ASC",
					array_merge( array( $terms_table, $rel_table ), array_values( $item_ids ) )
				)
			);
		} catch ( Throwable $error ) {
			return $this->digest_read_error();
		}
		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
			return $this->digest_read_error();
		}

		$names = array();
		foreach ( $rows as $row ) {
			$item_id = is_object( $row ) ? (int) ( $row->item_id ?? 0 ) : 0;
			$name    = is_object( $row ) ? ( $row->name ?? null ) : null;
			if ( $item_id <= 0 || ( null !== $name && ! is_string( $name ) ) ) {
				return $this->digest_read_error();
			}
			if ( ! array_key_exists( $item_id, $names ) ) {
				$names[ $item_id ] = $name;
			}
		}

		return $names;
	}

	/**
	 * Format a single item specifically for the digest card.
	 *
	 * @param object      $item      Current visible database row.
	 * @param string|null $type_name First type label read for the page, or null when absent.
	 * @return array<string,mixed>
	 */
	private function prepare_item_for_digest( $item, $type_name = null ) {
		// Preserve the established card fields and optional thumbnail fallback.
		$out = array(
			'id'           => (int) $item->id,
			'title'        => stripslashes( (string) ( $item->title ?? '' ) ),
			'type'         => $type_name ? $type_name : __( 'Resource', 'free-library' ),
			'permalink'    => free_library_get_item_public_url( $item ),
			'date_created' => mysql_to_rfc3339( get_gmt_from_date( $item->date_created ) ),
			'author_text'  => stripslashes( (string) ( $item->item_author ?? '' ) ),
		);

		if ( ! empty( $item->thumbnail_path ) ) {
			$out['thumbnail_url'] = free_library_get_item_cover_url( $item );
		} elseif ( ! empty( $item->thumbnail_gdrive_id ) ) {
			$out['thumbnail_url'] = 'https://drive.google.com/thumbnail?id=' . $item->thumbnail_gdrive_id . '&sz=w400';
		} elseif ( ! empty( $item->thumbnail_id ) ) {
			$out['thumbnail_url'] = wp_get_attachment_image_url( $item->thumbnail_id, 'medium' );
		} else {
			$out['thumbnail_url'] = null;
		}

		$out['description']       = wp_kses_post( stripslashes( (string) ( $item->description ?? '' ) ) );
		$out['is_recommendation'] = (bool) $item->is_recommendation && Free_Library_Recommendations::are_used();

		$out = Free_Library_Recommendations::project( $out, $item );
		if ( $out['is_recommendation'] && 'community' === $out['recommendation_kind'] ) {
			$out['recommendation_reason'] = ! empty( $item->submission_reason ) ? stripslashes( (string) $item->submission_reason ) : null;

			if ( $item->author_id ) {
				$user = get_userdata( $item->author_id );
				if ( $user ) {
					$avatar = get_avatar_url( $user->ID );
					$avatar = Free_Library_Directory_Adapter::preferred_avatar_url( $user->ID, $avatar );

					$out['recommended_by'] = array(
						'name'       => $user->display_name,
						'avatar_url' => $avatar,
					);
				}
			}
		}

		return $out;
	}

	/**
	 * Return the finite required-read failure without a database diagnostic.
	 *
	 * @return WP_Error
	 */
	private function digest_read_error() {
		return new WP_Error( 'db_error', __( 'The digest could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
	}

	/**
	 * Keep the existing authenticated route admission.
	 *
	 * @return bool
	 */
	public function check_read_permissions() {
		return is_user_logged_in();
	}
}
