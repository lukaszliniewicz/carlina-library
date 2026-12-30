<?php
/**
 * Request-local catalogue discovery state and policy predicates.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! class_exists( 'Free_Library_Group_Adapter' ) ) {
	require_once __DIR__ . '/class-free-library-group-adapter.php';
}

require_once __DIR__ . '/class-free-library-share-link-token.php';
require_once __DIR__ . '/class-free-library-account-reach.php';
require_once __DIR__ . '/class-free-library-own-works.php';

/**
 * Internal mutable state kept outside the opaque scope object.
 *
 * @internal
 */
final class Free_Library_Catalogue_Discovery_State {
	/**
	 * Policy predicates in SQL order.
	 *
	 * @var array<int,string>
	 */
	public $where = array();
	/**
	 * Prepared values in predicate order.
	 *
	 * @var array<int,mixed>
	 */
	public $query_params = array();
	/**
	 * Whether required policy reads succeeded.
	 *
	 * @var bool
	 */
	public $valid = true;
	/**
	 * Editor authority captured at construction.
	 *
	 * @var bool
	 */
	public $editor;
	/**
	 * Approved membership captured at construction.
	 *
	 * @var bool
	 */
	public $has_member_access;
	/**
	 * Whether the request selects an author attribution scope.
	 *
	 * @var bool
	 */
	public $author_attribution_scope;
	/**
	 * Whether the request selects specific item IDs.
	 *
	 * @var bool Explicitly requested items are not public-catalogue discovery.
	 */
	public $explicit_item_selection;
	/**
	 * The larger work of a listed part, as far as the principal may see it.
	 *
	 * @var array{sql:string,query_params:array<int,mixed>}|null Only where it was asked for.
	 */
	public $visible_whole;
	/**
	 * Whether classification encountered LMS-owned candidates.
	 *
	 * @var bool
	 */
	public $lms_authority_has_owned_candidates = false;
	/**
	 * Whether LMS authority observations permit result caching.
	 *
	 * @var bool
	 */
	public $lms_authority_cacheable = true;
	/**
	 * Classified LMS ownership kinds keyed by item ID.
	 *
	 * @var array<int,string>
	 */
	public $lms_authority_item_kinds = array();

	/**
	 * Capture the principal flags used by the discovery scope.
	 *
	 * @param bool $editor Whether the current principal has editor authority.
	 * @param bool $has_member_access Whether the current principal is an approved member.
	 * @param bool $author_attribution_scope Whether this query resolves works attributed to an author.
	 * @param bool $explicit_item_selection Whether specific item IDs were requested.
	 */
	public function __construct( $editor, $has_member_access, $author_attribution_scope, $explicit_item_selection = false ) {
		$this->editor                   = (bool) $editor;
		$this->has_member_access        = (bool) $has_member_access;
		$this->author_attribution_scope = (bool) $author_attribution_scope;
		$this->explicit_item_selection  = (bool) $explicit_item_selection;
	}
}

/**
 * Request-local policy compilation for a catalogue discovery query.
 *
 * This object deliberately has no public state and implements no export
 * interface. It may retain a submitted share credential only long enough to
 * bind it into the current prepared SQL statement; it is never a response,
 * cache, hook, log, or persistence payload.
 */
final class Free_Library_Catalogue_Discovery_Scope {
	/** Alias of the item a part belongs to. */
	public const WHOLE_ALIAS = 'p_author_parent';

	/**
	 * Mutable sidecars keyed by their opaque scope objects.
	 *
	 * @var WeakMap<Free_Library_Catalogue_Discovery_Scope,Free_Library_Catalogue_Discovery_State>|null
	 */
	private static $states;

	/**
	 * Capture current discovery authority and compile its initial predicates.
	 *
	 * @param array<string,mixed> $params Catalogue request parameters.
	 */
	public function __construct( array $params ) {
		if ( ! self::$states instanceof WeakMap ) {
			self::$states = new WeakMap();
		}
		$has_member_access        = free_library_current_user_has_member_access();
		$editor                   = free_library_is_editor_or_admin();
		$author_attribution_scope = ! empty( $params['author'] )
			|| array_key_exists( 'bibliographic_author_ids', $params )
			|| ! empty( $params['attributed_works'] );
		self::$states[ $this ]    = new Free_Library_Catalogue_Discovery_State(
			$editor,
			$has_member_access,
			$author_attribution_scope,
			! empty( $params['include'] )
		);
		$this->compile_discoverability_predicates( $params );
	}

	/** Prevent detached copies from escaping the request-local sidecar. */
	private function __clone() {}

	/**
	 * Prevent accidental persistence of request-scoped credentials and SQL.
	 *
	 * @throws LogicException Catalogue scopes are deliberately request-local.
	 */
	public function __serialize() {
		throw new LogicException( 'Catalogue discovery scopes cannot be serialized.' );
	}

	/**
	 * Reject crafted or persisted representations without invoking policy.
	 *
	 * @param array<int,mixed> $data Serialized data.
	 * @return void
	 * @throws LogicException Catalogue scopes are deliberately request-local.
	 */
	public function __unserialize( array $data ) {
		unset( $data );
		throw new LogicException( 'Catalogue discovery scopes cannot be unserialized.' );
	}

	/**
	 * Prevent routine debug output from exposing credentials or SQL state.
	 *
	 * @return array<int,mixed>
	 */
	public function __debugInfo(): array {
		return array();
	}

	/**
	 * Return the policy-owned predicates compiled before caller-owned filters.
	 *
	 * @return array{where:array<int,string>,query_params:array<int,mixed>}
	 */
	public function initial_predicates() {
		$state = $this->state();
		return array(
			'where'        => $state->where,
			'query_params' => $state->query_params,
		);
	}

	/**
	 * Whether resolving a policy credential scope completed without a DB error.
	 *
	 * @return bool
	 */
	public function is_valid() {
		return $this->state()->valid;
	}

	/** Something else that the list asks for could not be read. */
	public function invalidate(): void {
		$this->state()->valid = false;
	}

	/**
	 * Append the historical primary-type discoverability predicate.
	 *
	 * @param string            $sql Existing SELECT and caller-owned joins.
	 * @param array<int,string> $where Existing query predicates.
	 * @param bool              $has_type_filter Whether the caller supplied a type filter.
	 * @param array|null        $or A condition that lists an item whatever its type.
	 * @phpstan-param array{sql:string,query_params:array<int,mixed>}|null $or
	 * @return array{sql:string,where:array<int,string>,query_params:array<int,mixed>} The values are those of `$or`, if it was used.
	 */
	public function append_type_visibility( $sql, array $where, $has_type_filter, ?array $or = null ) {
		$state  = $this->state();
		$params = array();
		// An explicit selection (including a shared collection's members) is
		// a batch of direct item reads, not public-catalogue discovery. Missing
		// or catalogue-hidden type tags must not hide otherwise authorized
		// items. Visibility, publication and LMS predicates still apply.
		if ( ! $state->editor && ! $has_type_filter && ! $state->author_attribution_scope && ! $state->explicit_item_selection ) {
			$db_manager  = Free_Library_Database::instance();
			$rel_table   = $db_manager->get_table_name( 'term_relationships' );
			$terms_table = $db_manager->get_table_name( 'terms' );
			if ( null === $or ) {
				$sql    .= " INNER JOIN {$rel_table} AS tr_catalogue_type ON i.id = tr_catalogue_type.item_id";
				$sql    .= " INNER JOIN {$terms_table} AS t_catalogue_type ON tr_catalogue_type.term_id = t_catalogue_type.term_id";
				$where[] = "t_catalogue_type.taxonomy = 'type' AND t_catalogue_type.show_in_catalogue = 1";
			} else {
				$where[] = "(EXISTS (SELECT 1 FROM {$rel_table} tr_catalogue_type INNER JOIN {$terms_table} t_catalogue_type ON tr_catalogue_type.term_id = t_catalogue_type.term_id"
					. " WHERE tr_catalogue_type.item_id = i.id AND t_catalogue_type.taxonomy = 'type' AND t_catalogue_type.show_in_catalogue = 1) OR {$or['sql']})";
				$params  = $or['query_params'];
			}
		}
		return array(
			'sql'          => $sql,
			'where'        => $where,
			'query_params' => $params,
		);
	}

	/**
	 * How to join the larger work of a listed part, under WHOLE_ALIAS. A whole
	 * the principal would not find in the catalogue stays unjoined.
	 *
	 * @return array{sql:string,query_params:array<int,mixed>}|null Null unless the scope was built `with_whole`.
	 */
	public function visible_whole(): ?array {
		return $this->state()->visible_whole;
	}

	/**
	 * Apply LMS authority exclusions to the fully filtered candidate query.
	 *
	 * @param string            $sql Existing SELECT and all non-policy joins.
	 * @param array<int,string> $where Caller-owned filters appended after the
	 *                                 initial policy predicates.
	 * @param array<int,mixed>  $query_params Prepared values in SQL order.
	 * @param bool              $strict_external_authority Whether a candidate projection
	 *                                                      read failure invalidates the
	 *                                                      request instead of degrading the
	 *                                                      legacy list query.
	 * @return array{where:array<int,string>,query_params:array<int,mixed>}
	 */
	public function apply_external_authority( $sql, array $where, array $query_params, $strict_external_authority = false ) {
		global $wpdb;
		$state = $this->state();

		if ( $state->editor ) {
			return array(
				'where'        => $where,
				'query_params' => $query_params,
			);
		}

		$potential_projection = "(COALESCE(i.lms_mode, 0) NOT IN (0, 1)
            OR COALESCE(i.extra_data, '') LIKE '%lms_course_id%'
            OR COALESCE(i.extra_data, '') LIKE '%lms_sync_mode%'
            OR COALESCE(i.extra_data, '') LIKE '%lms_entity_type%')";
		$projection_select    = preg_replace(
			'/\\ASELECT DISTINCT i\\.\*/',
			'SELECT DISTINCT i.id, i.lms_mode, i.extra_data',
			$sql,
			1,
			$projection_select_replacements
		);
		$projection_rows      = null;
		if ( 1 === $projection_select_replacements ) {
			$projection_filter = $potential_projection;
			$projection_params = $query_params;
			// Reuse one request-memoised, generation-keyed marker read instead of
			// scanning the candidate set per build. A marker set too large to bind
			// keeps the existing scan.
			$marker = function_exists( 'free_library_lms_marker_kinds' )
				? free_library_lms_marker_kinds()
				: array(
					'ready' => false,
					'kinds' => array(),
				);
			if ( $marker['ready'] ) {
				if ( array() === $marker['kinds'] ) {
					return array(
						'where'        => $where,
						'query_params' => $query_params,
					);
				}
				$marker_ids = array_keys( $marker['kinds'] );
				if ( count( $marker_ids ) <= 1000 ) {
					$projection_filter .= ' AND i.id IN (' . implode( ',', array_fill( 0, count( $marker_ids ), '%d' ) ) . ')';
					array_push( $projection_params, ...array_map( 'intval', $marker_ids ) );
				}
			}
			$projection_sql = $projection_select . ' WHERE ' . implode( ' AND ', $where ) . ' AND ' . $projection_filter;
			if ( empty( $projection_params ) ) {
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- No caller values enter this branch; the statement contains only fixed fragments and table identifiers.
				$projection_rows = $wpdb->get_results( $projection_sql );
			} else {
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The statement is assembled from fixed fragments; all caller values are passed through the prepare argument list.
				$projection_rows = $wpdb->get_results( $wpdb->prepare( $projection_sql, $projection_params ) );
			}
		}

		if ( ! is_array( $projection_rows ) || ! empty( $wpdb->last_error ) ) {
			$state->lms_authority_has_owned_candidates = true;
			$state->lms_authority_cacheable            = false;
			if ( $strict_external_authority ) {
				$state->valid = false;
			}
			$where[] = 'NOT ' . $potential_projection;
			return array(
				'where'        => $where,
				'query_params' => $query_params,
			);
		}

		$hidden_projection_ids = array();
		$course_decisions      = array();
		foreach ( $projection_rows as $projection_row ) {
			$projection = Free_Library_LMS_Projection_Classifier::classify( $projection_row );
			if ( in_array( $projection['kind'], array( 'standalone', 'linked' ), true ) ) {
				continue;
			}

			$visible = false;
			if ( 'owned' === $projection['kind'] ) {
				$state->lms_authority_has_owned_candidates = true;
				$course_id                                 = (int) $projection['course_id'];
				if ( 'attachment' === $projection['entity_type'] ) {
					if ( ! isset( $course_decisions[ $course_id ]['content'] ) ) {
						$course_decisions[ $course_id ]['content'] = Free_Library_LMS_Adapter::authorize_projection( $course_id, 'content' );
					}
					$visible = 'allow' === $course_decisions[ $course_id ]['content']['decision'];
				} else {
					if ( ! isset( $course_decisions[ $course_id ]['overview'] ) ) {
						$course_decisions[ $course_id ]['overview'] = Free_Library_LMS_Adapter::authorize_projection( $course_id, 'overview' );
					}
					$visible = 'allow' === $course_decisions[ $course_id ]['overview']['decision'];
				}
			}
			if ( ! $visible ) {
				$hidden_projection_ids[] = (int) $projection_row->id;
			}
		}

		foreach ( array_chunk(
			array_values(
				array_unique(
					array_filter(
						$hidden_projection_ids,
						static function ( $hidden_id ) {
							return (int) $hidden_id > 0;
						}
					)
				)
			),
			500
		) as $hidden_id_chunk ) {
			$hidden_placeholders = implode( ',', array_fill( 0, count( $hidden_id_chunk ), '%d' ) );
			$where[]             = 'i.id NOT IN (' . $hidden_placeholders . ')';
			array_push( $query_params, ...array_map( 'intval', $hidden_id_chunk ) );
		}

		return array(
			'where'        => $where,
			'query_params' => $query_params,
		);
	}

	/**
	 * Record the result-only classifications consumed by private cache users.
	 *
	 * @param array<int,object> $items Queried catalogue rows.
	 * @return void
	 */
	public function record_result_items( array $items ) {
		$state = $this->state();
		foreach ( $items as $authority_item ) {
			$projection        = Free_Library_LMS_Projection_Classifier::classify( $authority_item );
			$authority_item_id = (int) ( $authority_item->id ?? 0 );
			if ( $authority_item_id > 0 ) {
				$state->lms_authority_item_kinds[ $authority_item_id ] = $projection['kind'];
			}
			if ( 'owned' === $projection['kind'] ) {
				$state->lms_authority_has_owned_candidates = true;
			}
		}
	}

	/**
	 * Return the exact private LMS cache envelope used by the controller.
	 *
	 * @return array<string,mixed>
	 */
	public function authority_metadata() {
		$state = $this->state();
		return array(
			'schema_version'       => 1,
			'cacheable'            => $state->lms_authority_cacheable,
			'has_owned_candidates' => $state->lms_authority_has_owned_candidates,
			'cache_signature'      => $state->lms_authority_has_owned_candidates
				? Free_Library_LMS_Adapter::cache_signature()
				: '',
			'item_kinds'           => $state->lms_authority_item_kinds,
		);
	}

	/**
	 * Compile publication, visibility and attribution predicates for this request.
	 *
	 * @param array<string,mixed> $params Catalogue request parameters.
	 * @return void
	 */
	private function compile_discoverability_predicates( array $params ) {
		global $wpdb;
		$state = $this->state();

		$has_search = ! empty( $params['search'] )
			|| ! empty( $params['search_terms'] )
			|| ! empty( $params['search_exact'] );
		$status     = isset( $params['status'] ) ? sanitize_key( $params['status'] ) : 'publish';

		if ( 'pending' === $status && $state->editor ) {
			$state->where = array( "i.status = 'pending'" );
		} elseif ( 'with_drafts' === $status && $state->editor ) {
			$state->where = array( "i.status IN ( 'publish', 'draft' )" );
		} elseif ( 'draft' === $status && $state->has_member_access ) {
			$state->where = array( "i.status = 'draft'" );
			if ( ! $state->editor ) {
				$state->where[]        = 'i.author_id = %d';
				$state->query_params[] = get_current_user_id();
			}
		} else {
			$state->where = array( "i.status = 'publish'" );
		}

		if ( isset( $params['parent_id'] ) ) {
			$state->where[]        = 'i.parent_id = %d';
			$state->query_params[] = (int) $params['parent_id'];
		} elseif (
			empty( $params['include'] )
			&& empty( $params['include_parts'] )
			&& ! $has_search
			&& empty( $params['type'] )
			&& empty( $params['author'] )
			&& empty( $params['bibliographic_author_ids'] )
		) {
			$state->where[] = 'i.parent_id = 0';
		}

		if ( ! $state->editor ) {
			$current_user_id         = $state->has_member_access ? get_current_user_id() : 0;
			$share_token             = isset( $params['share_token'] ) ? (string) free_library_without_link_token( sanitize_text_field( $params['share_token'] ) ) : '';
			$collection_share_token  = isset( $params['collection_share_token'] ) ? (string) free_library_without_link_token( sanitize_text_field( $params['collection_share_token'] ) ) : '';
			$collection_id_for_token = isset( $params['collection_id'] ) ? (int) $params['collection_id'] : 0;
			$db_manager              = Free_Library_Database::instance();
			$shared_access_table     = $db_manager->get_table_name( 'shared_access' );

			$bp_groups_sql = '';
			$bp_group_ids  = Free_Library_Group_Adapter::user_group_ids( $current_user_id );
			if ( ! empty( $bp_group_ids ) ) {
				$group_placeholders = implode( ',', array_fill( 0, count( $bp_group_ids ), '%d' ) );
				$col_rel            = $db_manager->get_table_name( 'collection_relationships' );
				$cols               = $db_manager->get_table_name( 'collections' );
				$bp_groups_sql      = " OR EXISTS (SELECT 1 FROM {$col_rel} cr JOIN {$cols} c ON cr.collection_id = c.id WHERE cr.item_id = i.id AND c.bp_group_id IN ({$group_placeholders}))";
			}

			if ( empty( $params['include'] ) ) {
				$listed = self::listed_sql( 'i', $current_user_id, $this->group_library_listing_predicate( $params, $bp_group_ids ) );

				$state->where[] = $listed['sql'];
				array_push( $state->query_params, ...$listed['query_params'] );
			}

			$collection_share_sql = '';
			$collection_share_ids = array();
			if ( $collection_id_for_token > 0 && ! empty( $collection_share_token ) ) {
				$collections_table = $db_manager->get_table_name( 'collections' );
				$stored_token      = $wpdb->get_var(
					$wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Canonical table identifier; collection ID is a prepared value.
						"SELECT sharing_token FROM {$collections_table} WHERE id = %d",
						$collection_id_for_token
					)
				);
				if ( ! empty( $wpdb->last_error ) ) {
					$state->valid = false;
					return;
				}

				if ( is_string( $stored_token ) && '' !== $stored_token && hash_equals( $stored_token, $collection_share_token ) ) {
					$collection_share_ids = array( $collection_id_for_token );
						$col_rel          = $db_manager->get_table_name( 'collection_relationships' );
						// Direct membership only: the token reveals items
						// held directly by the matched collection, never
						// descendant items. The per-row guard compares
						// columns only, so the prepared argument order below
						// is unchanged.
						$collection_share_sql = " OR (i.visibility = 'private' AND i.parent_id = 0 AND EXISTS (SELECT 1 FROM {$col_rel} cr_token WHERE cr_token.item_id = i.id AND cr_token.collection_id = %d AND EXISTS (SELECT 1 FROM {$collections_table} ctok WHERE ctok.id = cr_token.collection_id AND ctok.author_id = i.author_id AND ctok.visibility = 'private' AND ctok.bp_group_id = 0)))";
				}
			}

			$owner_sql               = '';
			$share_token_sql         = '';
			$shared_access_sql       = '';
			$visibility_query_params = array();
			if ( $current_user_id > 0 ) {
				$owner_sql                 = 'OR i.author_id = %d ';
				$visibility_query_params[] = $current_user_id;
			}
			if ( ! empty( $share_token ) ) {
				$share_token_sql           = 'OR BINARY i.sharing_token = BINARY %s ';
				$visibility_query_params[] = $share_token;
			}
			if ( $current_user_id > 0 ) {
				$cols                      = $db_manager->get_table_name( 'collections' );
				$col_rel                   = $db_manager->get_table_name( 'collection_relationships' );
				$shared_access_sql         = "OR EXISTS (SELECT 1 FROM {$shared_access_table} sa WHERE sa.user_id = %d AND ((sa.entity_type = 'item' AND sa.entity_id = i.id) OR (sa.entity_type = 'collection' AND i.parent_id = 0 AND EXISTS (SELECT 1 FROM {$cols} cgrant JOIN {$col_rel} cr_grant ON cr_grant.collection_id = cgrant.id WHERE cgrant.id = sa.entity_id AND cr_grant.item_id = i.id AND cgrant.author_id = i.author_id AND cgrant.visibility = 'private' AND cgrant.bp_group_id = 0))))";
				$visibility_query_params[] = $current_user_id;
				if ( Free_Library_Own_Works::are_kept() ) {
					$lent               = Free_Library_Own_Works::lent_sql( 'i', $current_user_id );
					$shared_access_sql .= " OR (i.visibility = 'private' AND {$lent['sql']})";
					array_push( $visibility_query_params, ...$lent['query_params'] );
				}
			}
			if ( ! empty( $bp_group_ids ) ) {
				array_push( $visibility_query_params, ...$bp_group_ids );
			}
			if ( ! empty( $collection_share_ids ) ) {
				array_push( $visibility_query_params, ...$collection_share_ids );
			}
			$state->where[] = "(i.visibility = 'public' " . $owner_sql . $share_token_sql . $shared_access_sql . $bp_groups_sql . $collection_share_sql . ')';
			array_push( $state->query_params, ...$visibility_query_params );
		}

		if ( ! $state->editor ) {
			$catalogue_visibility = get_option( 'free_library_catalogue_visibility', 'public' );
			if ( ! $state->has_member_access ) {
				$access_levels = 'public' === $catalogue_visibility
					? "'default', '', 'public', 'public_view_private_access'"
					: "'public', 'public_view_private_access'";
				// A verified collection secret link has the same private-item
				// metadata/read access as an individual secret link. Repeat
				// the scoped predicate here, not an unrestricted bypass.
				$state->where[] = "(COALESCE(i.access_level, '') IN ({$access_levels})" . $collection_share_sql . ')';
				if ( ! empty( $collection_share_ids ) ) {
					array_push( $state->query_params, ...$collection_share_ids );
				}
				// A list of files leaves out what a visitor finds but may not download. The policy still decides about each file.
				if ( ! empty( $params['downloadable'] ) ) {
					$by_default     = 'public' === $catalogue_visibility && 'public' === get_option( 'free_library_access_visibility', 'public' );
					$state->where[] = "COALESCE(i.access_level, '') IN (" . ( $by_default ? "'default', '', 'public'" : "'public'" ) . ')';
				}
			} else {
				// The policy decides the same about one work (ADR-0220).
				$reach = Free_Library_Account_Reach::works_sql( 'i', $current_user_id, self::open_levels( $catalogue_visibility, ! empty( $params['downloadable'] ) ) );
				if ( Free_Library_Account_Reach::was_unread() ) {
					// Nothing at all, should somebody use the condition without asking whether it is valid.
					$state->where[] = '0 = 1';
					$state->valid   = false;
					return;
				}
				if ( null !== $reach ) {
					$state->where[] = $reach['sql'];
					array_push( $state->query_params, ...$reach['query_params'] );
				}
			}
		}

		$own_user = $state->has_member_access && Free_Library_Own_Works::are_kept() ? (int) get_current_user_id() : 0;
		foreach ( array( $state->editor ? Free_Library_Own_Works::known_sql( 'i', $own_user ) : null, Free_Library_Own_Works::whose_sql( (string) ( $params['whose'] ?? '' ), 'i', $own_user ) ) as $own ) {
			if ( null !== $own ) {
				$state->where[] = $own['sql'];
				array_push( $state->query_params, ...$own['query_params'] );
			}
		}

		if ( $state->author_attribution_scope ) {
			if ( $state->editor ) {
				$state->where[] = $this->build_editor_author_attribution_predicate();
			} else {
				$attribution = $this->build_author_attribution_predicate(
					$current_user_id,
					$share_token,
					$bp_group_ids,
					$collection_share_ids,
					$catalogue_visibility
				);
				if ( ! is_array( $attribution ) ) {
					$state->valid = false;
					return;
				}
				$state->where[] = $attribution['sql'];
				array_push( $state->query_params, ...$attribution['query_params'] );
			}
		} elseif ( ! empty( $params['with_whole'] ) ) {
			if ( $state->editor ) {
				$known = Free_Library_Own_Works::known_sql( self::WHOLE_ALIAS, $own_user );
				$whole = array(
					'where'        => array_merge( array( self::WHOLE_ALIAS . '.id = i.parent_id' ), null === $known ? array() : array( $known['sql'] ) ),
					'query_params' => $known['query_params'] ?? array(),
				);
			} else {
				$whole = $this->visible_parent( $current_user_id, $share_token, $bp_group_ids, $collection_share_ids, $catalogue_visibility );
			}
			// Without knowing which wholes belong to a course, list no part through one. The other works stay.
			$state->visible_whole = array(
				'sql'          => null === $whole ? '1 = 0' : implode( ' AND ', $whole['where'] ),
				'query_params' => null === $whole ? array() : $whole['query_params'],
			);
		}
	}

	/**
	 * SQL for the works that a list shows. One that is unlisted shows only in the library of its group, and where people
	 * have books of their own to its owner and to those it was lent to (ADR-0226).
	 *
	 * @param string                                             $alias Alias of the items table.
	 * @param int                                                $user  Account, or zero for a stranger.
	 * @param array{sql:string,query_params:array<int,int>}|null $group Works of a group whose library is asked for.
	 * @return array{sql:string,query_params:array<int,int>}
	 */
	private static function listed_sql( string $alias, int $user, ?array $group = null ): array {
		$either = array( "{$alias}.is_unlisted = 0" );
		$values = array();
		if ( null !== $group ) {
			$either[] = $group['sql'];
			array_push( $values, ...$group['query_params'] );
		}
		if ( $user > 0 && Free_Library_Own_Works::are_kept() ) {
			$lent     = Free_Library_Own_Works::lent_sql( $alias, $user );
			$either[] = "{$alias}.author_id = %d";
			$either[] = "({$alias}.visibility = 'private' AND {$lent['sql']})";
			array_push( $values, $user, ...$lent['query_params'] );
		}
		return array(
			'sql'          => 1 === count( $either ) ? $either[0] : '(' . implode( ' OR ', $either ) . ')',
			'query_params' => $values,
		);
	}

	/**
	 * The access levels which anybody sees without an account.
	 *
	 * @param mixed $catalogue_visibility Global catalogue visibility.
	 * @param bool  $downloadable         Whether files are asked for, not works.
	 * @return list<string>
	 */
	private static function open_levels( $catalogue_visibility, bool $downloadable = false ): array {
		$open_by_default = 'public' === $catalogue_visibility && ( ! $downloadable || 'public' === get_option( 'free_library_access_visibility', 'public' ) );
		$levels          = $open_by_default ? array( 'default', '', 'public' ) : array( 'public' );
		return $downloadable ? $levels : array_merge( $levels, array( 'public_view_private_access' ) );
	}

	/**
	 * Build the structural author-attribution relation for editorial queries.
	 *
	 * Editors retain their established ability to inspect unpublished and
	 * unlisted records, but a subsidiary record still needs one immediate,
	 * top-level, directly cataloguable parent to participate in attribution.
	 *
	 * @return string
	 */
	private function build_editor_author_attribution_predicate() {
		$parent_alias = self::WHOLE_ALIAS;
		return $this->build_author_attribution_relation(
			array(
				"{$parent_alias}.id = i.parent_id",
				"{$parent_alias}.parent_id = 0",
				$this->build_type_predicate(
					$parent_alias,
					'tr_author_parent',
					't_author_parent',
					false,
					true
				),
			)
		);
	}

	/**
	 * Lets a group's own library list its unlisted items.
	 *
	 * Items saved to a group library are stored unlisted so that they stay out
	 * of the general catalogue. A list narrowed to the collection of one of the
	 * viewer's own groups, or to such a group, is the place they belong, so that
	 * scope alone lists them. Visibility is still decided by the caller.
	 *
	 * @param array<string,mixed> $params Request parameters.
	 * @param array<int,int>      $bp_group_ids Current principal's group IDs.
	 * @return array{sql:string,query_params:array<int,int>}|null Null when the request has no such scope.
	 */
	private function group_library_listing_predicate( array $params, array $bp_group_ids ) {
		$bp_group_ids = array_values( array_filter( array_map( 'intval', $bp_group_ids ) ) );
		if ( empty( $bp_group_ids ) ) {
			return null;
		}

		$collection_ids = array();
		if ( ! empty( $params['collections'] ) ) {
			$raw            = is_array( $params['collections'] ) ? $params['collections'] : explode( ',', (string) $params['collections'] );
			$collection_ids = array_values( array_unique( array_filter( array_map( 'intval', $raw ) ) ) );
		}
		$group_id = isset( $params['bp_group_id'] ) ? (int) $params['bp_group_id'] : 0;
		if ( $group_id > 0 && ! in_array( $group_id, $bp_group_ids, true ) ) {
			$group_id = 0;
		}
		if ( empty( $collection_ids ) && $group_id <= 0 ) {
			return null;
		}

		$db_manager   = Free_Library_Database::instance();
		$col_rel      = $db_manager->get_table_name( 'collection_relationships' );
		$cols         = $db_manager->get_table_name( 'collections' );
		$conditions   = array();
		$query_params = array();
		if ( ! empty( $collection_ids ) ) {
			$conditions[] = 'cr_group_list.collection_id IN (' . implode( ',', array_fill( 0, count( $collection_ids ), '%d' ) ) . ')';
			array_push( $query_params, ...$collection_ids );
		}
		if ( $group_id > 0 ) {
			$conditions[]   = 'c_group_list.bp_group_id = %d';
			$query_params[] = $group_id;
		}
		$conditions[] = 'c_group_list.bp_group_id IN (' . implode( ',', array_fill( 0, count( $bp_group_ids ), '%d' ) ) . ')';
		array_push( $query_params, ...$bp_group_ids );

		return array(
			'sql'          => "EXISTS (SELECT 1 FROM {$col_rel} cr_group_list JOIN {$cols} c_group_list ON c_group_list.id = cr_group_list.collection_id WHERE cr_group_list.item_id = i.id AND " . implode( ' AND ', $conditions ) . ')',
			'query_params' => $query_params,
		);
	}

	/**
	 * Build the same-viewer author-attribution relation for nested works.
	 *
	 * Directly cataloguable works are eligible on their own. A subsidiary work
	 * is eligible only through one top-level parent which the current principal
	 * can view and which remains Library-owned and directly cataloguable.
	 *
	 * @param int            $current_user_id Current approved principal, or zero.
	 * @param string         $share_token Request-local item share token.
	 * @param array<int,int> $bp_group_ids Current principal's group IDs.
	 * @param array<int,int> $collection_share_ids Collection-token scope IDs.
	 * @param string         $catalogue_visibility Global catalogue visibility.
	 * @return array{sql:string,query_params:array<int,mixed>}|null
	 */
	private function build_author_attribution_predicate(
		$current_user_id,
		$share_token,
		array $bp_group_ids,
		array $collection_share_ids,
		$catalogue_visibility
	) {
		$parent = $this->visible_parent( $current_user_id, $share_token, $bp_group_ids, $collection_share_ids, $catalogue_visibility );
		return null === $parent ? null : array(
			'sql'          => $this->build_author_attribution_relation( $parent['where'] ),
			'query_params' => $parent['query_params'],
		);
	}

	/**
	 * The conditions for a top-level parent which the current principal can find in the catalogue.
	 *
	 * @param int            $current_user_id Current approved principal, or zero.
	 * @param string         $share_token Request-local item share token.
	 * @param array<int,int> $bp_group_ids Current principal's group IDs.
	 * @param array<int,int> $collection_share_ids Collection-token scope IDs.
	 * @param string         $catalogue_visibility Global catalogue visibility.
	 * @return array{where:array<int,string>,query_params:array<int,mixed>}|null
	 */
	private function visible_parent( $current_user_id, $share_token, array $bp_group_ids, array $collection_share_ids, $catalogue_visibility ): ?array {
		$db_manager     = Free_Library_Database::instance();
		$shared_access  = $db_manager->get_table_name( 'shared_access' );
		$collection_rel = $db_manager->get_table_name( 'collection_relationships' );
		$collections    = $db_manager->get_table_name( 'collections' );
		$parent_alias   = self::WHOLE_ALIAS;
		$visibility     = array( "{$parent_alias}.visibility = 'public'" );
		$params         = array();

		if ( $current_user_id > 0 ) {
			$visibility[] = "{$parent_alias}.author_id = %d";
			$params[]     = (int) $current_user_id;
		}
		if ( '' !== (string) $share_token ) {
			$visibility[] = "BINARY {$parent_alias}.sharing_token = BINARY %s";
			$params[]     = (string) $share_token;
		}
		if ( $current_user_id > 0 ) {
			$visibility[] = "EXISTS (
                SELECT 1
                FROM {$shared_access} sa_author_parent
                WHERE sa_author_parent.entity_type = 'item'
                AND sa_author_parent.entity_id = {$parent_alias}.id
                AND sa_author_parent.user_id = %d
            )";
			$params[]     = (int) $current_user_id;
			// The main catalogue predicate also admits a top-level private
			// parent through a named grant on a private, non-group collection
			// that holds it directly. Keep the same author and membership
			// conditions here so an author-filtered list does not lose it.
			$visibility[] = "EXISTS (
                SELECT 1
                FROM {$shared_access} sa_author_collection
                WHERE sa_author_collection.entity_type = 'collection'
                AND sa_author_collection.user_id = %d
                AND EXISTS (
                    SELECT 1
                    FROM {$collections} c_author_collection
                    INNER JOIN {$collection_rel} cr_author_collection ON cr_author_collection.collection_id = c_author_collection.id
                    WHERE c_author_collection.id = sa_author_collection.entity_id
                    AND cr_author_collection.item_id = {$parent_alias}.id
                    AND c_author_collection.author_id = {$parent_alias}.author_id
                    AND c_author_collection.visibility = 'private'
                    AND c_author_collection.bp_group_id = 0
                )
            )";
			$params[]     = (int) $current_user_id;
			if ( Free_Library_Own_Works::are_kept() ) {
				$lent         = Free_Library_Own_Works::lent_sql( $parent_alias, (int) $current_user_id );
				$visibility[] = "({$parent_alias}.visibility = 'private' AND {$lent['sql']})";
				array_push( $params, ...$lent['query_params'] );
			}
		}
		if ( ! empty( $bp_group_ids ) ) {
			$group_placeholders = implode( ',', array_fill( 0, count( $bp_group_ids ), '%d' ) );
			$visibility[]       = "EXISTS (
                SELECT 1
                FROM {$collection_rel} cr_author_parent_group
                INNER JOIN {$collections} c_author_parent_group ON c_author_parent_group.id = cr_author_parent_group.collection_id
                WHERE cr_author_parent_group.item_id = {$parent_alias}.id
                AND c_author_parent_group.bp_group_id IN ({$group_placeholders})
            )";
			array_push( $params, ...array_map( 'intval', $bp_group_ids ) );
		}
		if ( ! empty( $collection_share_ids ) ) {
			$collection_placeholders = implode( ',', array_fill( 0, count( $collection_share_ids ), '%d' ) );
			$visibility[]            = "EXISTS (
                SELECT 1
                FROM {$collection_rel} cr_author_parent_token
                INNER JOIN {$collections} c_author_parent_token ON c_author_parent_token.id = cr_author_parent_token.collection_id
                WHERE cr_author_parent_token.item_id = {$parent_alias}.id
                AND cr_author_parent_token.collection_id IN ({$collection_placeholders})
                AND c_author_parent_token.author_id = {$parent_alias}.author_id
                AND c_author_parent_token.visibility = 'private'
                AND c_author_parent_token.bp_group_id = 0
            )";
			array_push( $params, ...array_map( 'intval', $collection_share_ids ) );
		}

		$listed       = self::listed_sql( $parent_alias, (int) $current_user_id );
		$parent_where = array(
			"{$parent_alias}.id = i.parent_id",
			"{$parent_alias}.parent_id = 0",
			"{$parent_alias}.status = 'publish'",
			$listed['sql'],
			'(' . implode( ' OR ', $visibility ) . ')',
		);
		$params       = array_merge( $listed['query_params'], $params );
		if ( ! $this->state()->has_member_access ) {
			$levels = array( 'public', 'public_view_private_access' );
			if ( 'public' === $catalogue_visibility ) {
				$levels[] = 'default';
				$levels[] = '';
			}
			$parent_where[] = "COALESCE({$parent_alias}.access_level, '') IN ('" . implode( "','", array_map( 'esc_sql', $levels ) ) . "')";
		} else {
			$reach = Free_Library_Account_Reach::works_sql( $parent_alias, (int) $current_user_id, self::open_levels( $catalogue_visibility ) );
			if ( Free_Library_Account_Reach::was_unread() ) {
				return null;
			}
			if ( null !== $reach ) {
				$parent_where[] = $reach['sql'];
				array_push( $params, ...$reach['query_params'] );
			}
		}

		// Reuse the bounded classifier scan rather than embedding a permissive
		// marker heuristic or introducing an unbounded parent scan.
		if ( ! class_exists( 'Free_Library_Anonymous_Index_Query_Spec' ) ) {
			return null;
		}
		$ownership_scope  = new Free_Library_Anonymous_Index_Query_Spec(
			array( 'top_level' => false )
		);
		$parent_ownership = $ownership_scope->library_owned_predicate( $parent_alias );
		if ( '' === $parent_ownership ) {
			return null;
		}
		$parent_where[] = $parent_ownership;
		$parent_where[] = $this->build_type_predicate(
			$parent_alias,
			'tr_author_parent',
			't_author_parent',
			false,
			true
		);

		return array(
			'where'        => $parent_where,
			'query_params' => $params,
		);
	}

	/**
	 * Compile the shared direct-work or subsidiary-through-parent relation.
	 *
	 * @param array<int,string> $parent_where Parent predicates in SQL order.
	 * @return string
	 */
	private function build_author_attribution_relation( array $parent_where ) {
		$db_manager   = Free_Library_Database::instance();
		$items        = $db_manager->get_table_name( 'items' );
		$parent_alias = self::WHOLE_ALIAS;
		$direct       = $this->build_type_predicate(
			'i',
			'tr_author_direct',
			't_author_direct',
			false,
			true
		);
		$subsidiary   = $this->build_type_predicate(
			'i',
			'tr_author_child',
			't_author_child',
			true,
			false
		);

		return "({$direct} OR (
            i.parent_id > 0
            AND {$subsidiary}
            AND EXISTS (
                SELECT 1
                FROM {$items} {$parent_alias}
                WHERE " . implode( "\nAND ", $parent_where ) . '
            )
        ))';
	}

	/**
	 * Build the requested primary or subsidiary type constraint.
	 *
	 * @param string $item_alias Item-table alias.
	 * @param string $relationship_alias Term-relationship-table alias.
	 * @param string $term_alias Term-table alias.
	 * @param bool   $subsidiary Whether the type must be subsidiary.
	 * @param bool   $show_in_catalogue Whether the type must be directly catalogued.
	 * @return string
	 */
	private function build_type_predicate( $item_alias, $relationship_alias, $term_alias, $subsidiary, $show_in_catalogue ) {
		$db_manager     = Free_Library_Database::instance();
		$terms          = $db_manager->get_table_name( 'terms' );
		$term_rel       = $db_manager->get_table_name( 'term_relationships' );
		$show_predicate = $show_in_catalogue ? "\n            AND {$term_alias}.show_in_catalogue = 1" : '';

		return "EXISTS (
            SELECT 1
            FROM {$term_rel} {$relationship_alias}
            INNER JOIN {$terms} {$term_alias} ON {$term_alias}.term_id = {$relationship_alias}.term_id
            WHERE {$relationship_alias}.item_id = {$item_alias}.id
            AND {$term_alias}.taxonomy = 'type'{$show_predicate}
            AND {$term_alias}.is_subsidiary = " . ( $subsidiary ? '1' : '0' ) . '
        )';
	}

	/**
	 * Return the request-local sidecar or fail closed for an invalid object.
	 *
	 * @return Free_Library_Catalogue_Discovery_State
	 * @throws LogicException The scope was not constructed for this request.
	 */
	private function state() {
		if ( ! self::$states instanceof WeakMap || ! isset( self::$states[ $this ] ) ) {
			throw new LogicException( 'Catalogue discovery scope is unavailable.' );
		}
		return self::$states[ $this ];
	}
}
