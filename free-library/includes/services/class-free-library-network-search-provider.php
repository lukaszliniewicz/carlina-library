<?php
/**
 * Free Library adapter for the host ecosystem-search contract.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Supplies authorized canonical Library candidates to optional host search. */
final class Free_Library_Network_Search_Provider extends IARF_Search_Provider_Base {

	/**
	 * Stable provider key.
	 *
	 * @var string
	 */
	protected $key = 'library';
	/**
	 * Singular result description.
	 *
	 * @var string
	 */
	protected $result_noun = 'library item';
	/**
	 * The host icon key.
	 *
	 * @var string
	 */
	protected $icon = 'book';
	/**
	 * Owning plugin key.
	 *
	 * @var string
	 */
	protected $owner = 'free_library';
	/**
	 * Global provider order.
	 *
	 * @var int
	 */
	protected $order = 40;
	/**
	 * Admitted host scopes.
	 *
	 * @var list<string>
	 */
	protected $scopes = array( 'global', 'group' );
	/**
	 * Initial audience classification; discovery policy still applies.
	 *
	 * @var string
	 */
	protected $audience = 'public';

	/**
	 * Check catalogue visibility and group collection availability.
	 *
	 * @param IARF_Search_Access_Context $context host access context.
	 * @param mixed                      $scope Requested scope.
	 * @param mixed                      $group Optional group supplied by the host.
	 * @return bool
	 */
	protected function is_available( IARF_Search_Access_Context $context, $scope, $group ) {
		if ( ! class_exists( 'Free_Library_Item_Read_Service' ) ) {
			return false;
		}
		$catalogue = get_option( 'free_library_catalogue_visibility', 'public' );
		if ( 'members_only' === $catalogue && ! $context->has_member_access() && ! $context->is_admin() ) {
			return false;
		}
		if ( 'group' !== $scope ) {
			return true;
		}
		if ( ! $group || empty( $group->id ) ) {
			return false;
		}

		global $wpdb;
		$collections = Free_Library_Database::instance()->get_table_name( 'collections' );
		return (bool) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT 1 FROM %i WHERE bp_group_id = %d LIMIT 1',
				$collections,
				(int) $group->id
			)
		);
	}

	/**
	 * Describe this provider within the authorized host scope.
	 *
	 * @param IARF_Search_Access_Context $context host access context.
	 * @param mixed                      $scope Requested scope.
	 * @param mixed                      $group Optional group supplied by the host.
	 * @return array<string, mixed>|null
	 */
	public function descriptor( IARF_Search_Access_Context $context, $scope, $group = null ) {
		$descriptor = parent::descriptor( $context, $scope, $group );
		if ( ! $descriptor ) {
			return $descriptor;
		}
		// The name is set here rather than through the host base class, so it
		// is translated whichever host version is installed.
		if ( 'group' === $scope ) {
			$descriptor['label'] = _x( 'Library resources', 'search source', 'free-library' );
			$descriptor['order'] = 60;
		} else {
			$descriptor['label'] = free_library_product_name();
		}
		return $descriptor;
	}

	/**
	 * Read bounded candidates and project currently discoverable Library results.
	 *
	 * @param IARF_Search_Query          $query Structured host query.
	 * @param IARF_Search_Access_Context $context host access context.
	 * @param mixed                      $group Optional group supplied by the host.
	 * @return list<array<array-key, mixed>>|WP_Error
	 */
	public function search( IARF_Search_Query $query, IARF_Search_Access_Context $context, $group = null ) {
		$params = array(
			'page'             => 1,
			'per_page'         => 100,
			'search_terms'     => $query->include_terms(),
			'search_exact'     => $query->exact_phrases(),
			'search_exclude'   => $query->excluded_terms(),
			'search_rank_term' => $query->normalized(),
			'search_in'        => 'all',
			'orderby'          => 'search_relevance',
			'count_total'      => false,
		);
		if ( $query->scope() === 'group' && $group ) {
			$params['bp_group_id'] = (int) $group->id;
		}

		$statuses = array( 'publish' );
		if ( $context->is_admin() ) {
			$statuses[] = 'pending';
			$statuses[] = 'draft';
		}

		$service         = new Free_Library_Item_Read_Service();
		$candidates      = array();
		$authority_kinds = array();
		foreach ( $statuses as $status ) {
			$params['status'] = $status;
			$response         = $service->get_search_items( $params );
			if ( is_wp_error( $response ) ) {
				return $response;
			}
			foreach ( (array) ( $response['_lms_authority']['item_kinds'] ?? array() ) as $item_id => $kind ) {
				$authority_kinds[ (int) $item_id ] = sanitize_key( (string) $kind );
			}
			foreach ( (array) ( $response['data'] ?? array() ) as $item ) {
				$item                                     = (array) $item;
				$candidates[ (int) ( $item['id'] ?? 0 ) ] = $item;
			}
		}

		$other_names = $this->other_author_names( array_keys( $candidates ) );
		if ( is_wp_error( $other_names ) ) {
			return $other_names;
		}

		$results = array();
		foreach ( $candidates as $item ) {
			$item_object       = (object) $item;
			$discover_decision = Free_Library_Policy_Service::decide_item_discover( $item_object );
			if ( empty( $discover_decision['allowed'] ) ) {
				continue;
			}
			$item_id        = (int) ( $item['id'] ?? 0 );
			$authority_kind = $authority_kinds[ $item_id ] ?? '';
			if ( '' === $authority_kind ) {
				// Compatibility fallback for a mixed-version/internal caller:
				// public DTOs deliberately scrub LMS marker fields, so reload
				// the raw row rather than misclassifying lms_mode by itself.
				$raw_item    = free_library_get_item_for_permissions( $item_id );
				$raw_item_id = is_object( $raw_item )
					? (int) ( $raw_item->id ?? 0 )
					: ( is_array( $raw_item ) ? (int) ( $raw_item['id'] ?? 0 ) : 0 );
				if ( $raw_item_id !== $item_id ) {
					continue;
				}
				$authority_kind = Free_Library_LMS_Projection_Classifier::classify( $raw_item )['kind'];
			}
			if ( in_array( $authority_kind, array( 'owned', 'ambiguous' ), true ) ) {
				continue;
			}

			$type_term    = $this->first_term( $item, 'type' );
			$type         = $this->type_label( $type_term );
			$author_names = $this->author_names( $item );
			$meta_search  = implode(
				' ',
				array_filter(
					array(
						(string) ( $type_term['name'] ?? '' ),
						implode( ' ', $author_names ),
						implode( ' ', $other_names[ $item_id ] ?? array() ),
						(string) ( $item['item_author'] ?? '' ),
						(string) ( $item['tags'] ?? '' ),
					)
				)
			);
			if ( ! $query->matches( $item['title'] ?? '', $item['description'] ?? '', $meta_search ) ) {
				continue;
			}

			$image  = is_array( $item['thumbnail_image'] ?? null ) ? $item['thumbnail_image'] : array();
			$status = sanitize_key( $item['status'] ?? 'publish' );
			$badges = array( '' !== $type ? $type : __( 'Library item', 'free-library' ) );
			if ( $context->is_admin() && 'publish' !== $status ) {
				$badges[] = $this->status_label( $status );
			}
			$date         = $item['date_modified'] ?? $item['date_created'] ?? '';
			$author_label = $author_names
				? implode( ', ', array_slice( $author_names, 0, 3 ) )
				: (string) ( $item['item_author'] ?? '' );

			$results[] = $this->result(
				array(
					'id'           => (int) $item['id'],
					'type'         => 'library_item',
					'title'        => stripslashes( (string) ( $item['title'] ?? '' ) ),
					'excerpt'      => $query->smart_excerpt( $item['description'] ?? '' ),
					'url'          => $item['permalink'] ?? free_library_get_item_permalink( $item['slug'] ?? (int) $item['id'] ),
					'image'        => $image['src'] ?? ( $item['thumbnail_url'] ?? '' ),
					'image_srcset' => $image['srcset'] ?? '',
					'image_width'  => (int) ( $image['width'] ?? 0 ),
					'image_height' => (int) ( $image['height'] ?? 0 ),
					'image_alt'    => $image['alt'] ?? ( $item['title'] ?? '' ),
					'image_shape'  => $this->image_shape( $image ),
					'meta'         => '' !== $author_label ? $author_label : ( '' !== $type ? $type : free_library_product_name() ),
					'badges'       => $badges,
					'score'        => $query->score(
						$item['title'] ?? '',
						$item['description'] ?? '',
						$meta_search,
						$date
					),
					'sort_date'    => $date,
				)
			);
		}
		return $results;
	}

	/**
	 * Read the first displayed term from a lean item projection.
	 *
	 * @param array<string, mixed> $item Lean item projection.
	 * @param string               $taxonomy Taxonomy key.
	 * @return array{name?: string, slug?: string}
	 */
	private function first_term( array $item, $taxonomy ) {
		$terms = (array) ( $item['terms'][ $taxonomy ] ?? array() );
		$first = reset( $terms );
		return is_array( $first ) ? $first : array();
	}

	/**
	 * The reader's name for a resource type, as typeLabel() in src/utils/typeLabels.ts gives it.
	 *
	 * Seeded types are stored in English, so their slug selects a translated literal. Any
	 * other type keeps the stored name, which an editor chose.
	 *
	 * @param array{name?: string, slug?: string} $term Type term from the lean projection.
	 * @return string
	 */
	private function type_label( array $term ) {
		switch ( (string) ( $term['slug'] ?? '' ) ) {
			case 'book':
				return __( 'Book', 'free-library' );
			case 'article':
				return __( 'Article', 'free-library' );
			case 'video':
				return __( 'Video', 'free-library' );
			case 'event-recording':
				return __( 'Event recording', 'free-library' );
			case 'webinar':
				return __( 'Webinar', 'free-library' );
			case 'interview':
				return __( 'Interview', 'free-library' );
			case 'documentary':
				return __( 'Documentary', 'free-library' );
			case 'film':
				return __( 'Film', 'free-library' );
			case 'audiobook':
				return __( 'Audiobook', 'free-library' );
			case 'podcast':
				return __( 'Podcast', 'free-library' );
			case 'periodical':
				return __( 'Periodical', 'free-library' );
			case 'periodical-issue':
				return __( 'Periodical Issue', 'free-library' );
			case 'other':
				return __( 'Other', 'free-library' );
			case 'transcript':
				return __( 'Transcript', 'free-library' );
			case 'presentation-slides':
				return __( 'Presentation Slides', 'free-library' );
			case 'course':
				return __( 'Course', 'free-library' );
			case 'handout':
				return __( 'Handout', 'free-library' );
			case 'related-reading':
				return __( 'Related Reading', 'free-library' );
			case 'reader':
				return __( 'Reader', 'free-library' );
			case 'session':
				return __( 'Session', 'free-library' );
			case 'sub-session':
				return __( 'Sub-session', 'free-library' );
			case 'lesson':
				return __( 'Lesson', 'free-library' );
			case 'occurrence':
				return __( 'Occurrence', 'free-library' );
			default:
				return (string) ( $term['name'] ?? '' );
		}
	}

	/**
	 * An unpublished item's status, shown to administrators.
	 *
	 * @param string $status Stored item status.
	 * @return string Translated label; an unknown status keeps its stored word.
	 */
	private function status_label( $status ) {
		switch ( $status ) {
			case 'pending':
				/* translators: Search result badge on a Library item awaiting review. */
				return _x( 'Pending', 'publication status', 'free-library' );
			case 'draft':
				return __( 'Draft', 'free-library' );
			default:
				return ucfirst( str_replace( array( '-', '_' ), ' ', $status ) );
		}
	}

	/**
	 * Read the names an item's credited people have besides the printed ones.
	 *
	 * The catalogue query finds an item by them, so the host's own matching has
	 * to see them too. They join the lowest-weighted text and are never shown.
	 *
	 * @param list<int> $item_ids Candidate items.
	 * @return array<int,list<string>>|WP_Error Names and aliases by item ID.
	 */
	private function other_author_names( array $item_ids ) {
		if ( array() === $item_ids ) {
			return array();
		}
		global $wpdb;
		$database = Free_Library_Database::instance();
		$rows     = $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The item IDs fill the built placeholders.
			$wpdb->prepare(
				'SELECT ar.item_id, a.name, alias.alias_name FROM %i ar INNER JOIN %i a ON a.id = ar.author_id LEFT JOIN %i alias ON alias.author_id = a.id WHERE ar.item_id IN (' . implode( ',', array_fill( 0, count( $item_ids ), '%d' ) ) . ')', // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.NotPrepared -- One %d for each item ID.
				$database->get_table_name( 'item_author_relationships' ),
				$database->get_table_name( 'authors' ),
				$database->get_table_name( 'author_aliases' ),
				...array_map( 'intval', $item_ids )
			)
		);
		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'catalogue_unavailable', __( 'The catalogue is temporarily unavailable.', 'free-library' ), array( 'status' => 503 ) );
		}
		$names = array();
		foreach ( $rows as $row ) {
			foreach ( array( $row->name ?? '', $row->alias_name ?? '' ) as $name ) {
				if ( '' !== (string) $name ) {
					$names[ (int) $row->item_id ][ (string) $name ] = (string) $name;
				}
			}
		}
		return array_map( 'array_values', $names );
	}

	/**
	 * Read distinct ordered display credits without changing identity.
	 *
	 * @param array<string, mixed> $item Lean item projection.
	 * @return list<string>
	 */
	private function author_names( array $item ) {
		$names = array();
		foreach ( (array) ( $item['authors_full'] ?? array() ) as $author ) {
			$author = (array) $author;
			$name   = trim( (string) ( $author['display_name'] ?? $author['name'] ?? '' ) );
			if ( '' !== $name ) {
				$names[] = $name;
			}
		}
		return array_values( array_unique( $names ) );
	}

	/**
	 * Library records include both portrait covers and landscape recordings.
	 * Use the canonical derivative dimensions instead of assuming one shape.
	 *
	 * @param array<string, mixed> $image Canonical image derivative projection.
	 * @return 'landscape'|'portrait'
	 */
	private function image_shape( array $image ) {
		$width  = max( 0, (int) ( $image['width'] ?? 0 ) );
		$height = max( 0, (int) ( $image['height'] ?? 0 ) );
		return $width > 0 && $height > 0 && $width > ( $height * 1.15 )
			? 'landscape'
			: 'portrait';
	}
}
