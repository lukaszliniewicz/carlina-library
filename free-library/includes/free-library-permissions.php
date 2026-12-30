<?php
/**
 * Existing item and collection permission helpers.
 *
 * Loaded passively by the shared Library helper bootstrap.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/core/class-free-library-own-works.php';
require_once __DIR__ . '/services/class-free-library-source-owners.php';

/**
 * Return the current principal's member-data admission.
 *
 * @return bool
 */
function free_library_current_user_has_member_access(): bool {
	return Free_Library_Membership_Adapter::current_user_has_member_access();
}

/**
 * Take a row as it was given, or read it by its number.
 *
 * A row that was read for something else may not say whose the work or the
 * collection is. Where people keep books of their own that decides, so what is
 * missing is read (ADR-0226).
 *
 * @param mixed  $given Raw row as an object or array, or a number.
 * @param string $table Table without its prefix: items or collections.
 * @return mixed
 */
function free_library_row_for_permissions( mixed $given, string $table ): mixed {
	$given = is_array( $given ) ? (object) $given : $given;
	$id    = is_object( $given ) ? (int) ( $given->id ?? 0 ) : (int) $given;
	if ( is_object( $given ) && ( $id < 1 || ( property_exists( $given, 'visibility' ) && property_exists( $given, 'author_id' ) ) || ! Free_Library_Own_Works::are_kept() ) ) {
		return $given;
	}
	if ( $id < 1 ) {
		return null;
	}

	global $wpdb;
	$stored = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Free_Library_Database::instance()->get_table_name( $table ), $id ) );
	return $stored && is_object( $given ) ? (object) ( (array) $given + (array) $stored ) : $stored;
}

/**
 * Resolve an item without asserting that a raw database result is valid.
 *
 * @param mixed $item_or_id Raw item object, array or scalar identity.
 * @return mixed
 */
function free_library_get_item_for_permissions( mixed $item_or_id ): mixed {
	return free_library_row_for_permissions( $item_or_id, 'items' );
}

/**
 * Check whether the current user or legacy share credential may access an item.
 *
 * @param mixed $item Raw item input forwarded to the legacy policy service.
 * @param mixed $type Legacy access operation, preserving caller input.
 * @param mixed $share_token Optional legacy share credential.
 * @return bool
 */
function free_library_can_user_access_item( mixed $item, mixed $type = 'view', mixed $share_token = '' ): bool {
	return Free_Library_Policy_Service::allows_legacy_item_access( $item, $type, $share_token );
}

/**
 * Determine whether an item is suitable for a site-wide BuddyPress activity.
 *
 * This is deliberately stricter than authenticated catalogue access because
 * BuddyPress action text is persisted outside the item REST authorization
 * boundary.
 *
 * @param mixed $item Raw item input or normalized write data.
 * @return bool
 */
function free_library_item_allows_public_activity( mixed $item ): bool {
	$item = is_array( $item ) ? (object) $item : $item;
	if ( ! is_object( $item ) ) {
		return false;
	}
	if ( 'publish' !== (string) ( $item->status ?? '' ) ) {
		return false;
	}
	if ( 'public' !== (string) ( $item->visibility ?? '' ) || ! empty( $item->is_unlisted ) ) {
		return false;
	}

	$projection = Free_Library_LMS_Projection_Classifier::classify( $item );
	if ( in_array( $projection['kind'], array( 'owned', 'ambiguous' ), true ) ) {
		return false;
	}

	$access_level = (string) ( $item->access_level ?? 'default' );
	if ( in_array( $access_level, array( 'public', 'public_view_private_access' ), true ) ) {
		return true;
	}

	return in_array( $access_level, array( '', 'default' ), true )
		&& 'public' === (string) get_option( 'free_library_catalogue_visibility', 'public' );
}

/**
 * Check whether an explicit or current actor is an editor or administrator.
 *
 * Nonpositive explicit IDs retain the existing current-user fallback.
 *
 * @param mixed $user_id Optional explicit WordPress user ID.
 * @return bool
 */
function free_library_is_editor_or_admin( mixed $user_id = 0 ): bool {
	$explicit_actor = (int) $user_id > 0;
	$user_id        = (int) $user_id;
	if ( ! $explicit_actor ) {
		$user_id = (int) get_current_user_id();
		if ( $user_id > 0 && ! Free_Library_Membership_Adapter::is_approved_principal( $user_id ) ) {
			return false;
		}
		return current_user_can( 'edit_others_posts' ) || current_user_can( 'manage_options' );
	}
	if ( ! Free_Library_Membership_Adapter::is_approved_principal( $user_id ) ) {
		return false;
	}

	return function_exists( 'user_can' ) && ( user_can( $user_id, 'edit_others_posts' ) || user_can( $user_id, 'manage_options' ) );
}

/**
 * Whether a user may look after sources, the server folders the library reads.
 * Adding one additionally needs manage_options.
 *
 * @param int $user_id WordPress user ID, or 0 for the current user.
 * @return bool
 */
function free_library_user_can_manage_sources( int $user_id = 0 ): bool {
	$user_id = $user_id > 0 ? $user_id : (int) get_current_user_id();
	if ( $user_id < 1 || ! Free_Library_Membership_Adapter::is_approved_principal( $user_id ) ) {
		return false;
	}
	// The review shows titles of books that belong to somebody, so only administrators look after sources while one has an owner.
	if ( Free_Library_Source_Owners::are_any() && ! user_can( $user_id, 'manage_options' ) ) {
		return false;
	}
	return user_can( $user_id, 'manage_options' ) || user_can( $user_id, 'free_library_manage_sources' );
}

/**
 * Return the complete marker payload for an LMS-owned Library projection.
 *
 * Extension fields and key types are retained for existing integrations.
 *
 * @param mixed $item_or_id Item row, payload, or raw item ID.
 * @return array<array-key, mixed>
 */
function free_library_get_lms_projection_marker( mixed $item_or_id ): array {
	$item = free_library_get_item_for_permissions( $item_or_id );
	if ( ! $item ) {
		return array();
	}

	$projection = Free_Library_LMS_Projection_Classifier::classify( $item );
	if ( 'owned' !== $projection['kind'] ) {
		return array();
	}

	$extra = $item->extra_data ?? null;
	if ( is_object( $extra ) ) {
		$extra = (array) $extra;
	} elseif ( is_string( $extra ) ) {
		$extra = json_decode( $extra, true );
	}

	return is_array( $extra ) ? $extra : array();
}

/**
 * Return whether an item is the Library projection of an LMS course overview.
 *
 * @param mixed $item_or_id Item row, payload, or raw item ID.
 * @return bool
 */
function free_library_is_lms_root_course_projection( mixed $item_or_id ): bool {
	$item = free_library_get_item_for_permissions( $item_or_id );
	if ( ! $item ) {
		return false;
	}

	$projection = Free_Library_LMS_Projection_Classifier::classify( $item );
	return 'owned' === $projection['kind']
		&& 'course' === $projection['entity_type']
		&& $projection['course_id'] > 0;
}

/**
 * Return the owning LMS course for a projected Library item.
 *
 * Both markers are required deliberately. A standalone Library item linked
 * from an LMS course remains Library-owned and editable; lms_mode on its own
 * is not enough to transfer ownership.
 *
 * @param mixed $item_or_id Item row, payload, or raw item ID.
 * @return int Positive LMS course ID for an LMS-owned projection, otherwise 0.
 */
function free_library_get_lms_projection_course_id( mixed $item_or_id ): int {
	$item = free_library_get_item_for_permissions( $item_or_id );
	if ( ! $item ) {
		return 0;
	}

	$projection = Free_Library_LMS_Projection_Classifier::classify( $item );
	return 'owned' === $projection['kind']
		? $projection['course_id']
		: 0;
}

/**
 * Retain the ordinary Library write refusal for owned or ambiguous LMS items.
 *
 * What somebody else keeps private is answered as what is not there (ADR-0226).
 *
 * @param mixed $item_or_id Raw item object, array or scalar identity.
 * @return true|WP_Error
 */
function free_library_assert_item_library_writable( mixed $item_or_id ): true|WP_Error {
	$item  = free_library_get_item_for_permissions( $item_or_id );
	$actor = (int) get_current_user_id();
	$lent  = $item && $actor > 0 && ! empty( $item->id ) && Free_Library_Own_Works::is_anothers( $item, $actor );
	if ( ! $item || ( $lent && Free_Library_Policy_Service::conceals_item( $item ) ) ) {
		return new WP_Error(
			'rest_item_not_found',
			__( 'The Library item does not exist.', 'free-library' ),
			array( 'status' => 404 )
		);
	}
	// Whoever was lent a work reads it. Its owner looks after it.
	if ( $lent ) {
		return new WP_Error( 'rest_forbidden', __( 'You do not have permission to edit this item.', 'free-library' ), array( 'status' => 403 ) );
	}

	$projection = Free_Library_LMS_Projection_Classifier::classify( $item );
	if ( 'ambiguous' === $projection['kind'] ) {
		return new WP_Error(
			'library_item_lms_marker_reconciliation_required',
			__( 'This item has an ambiguous LMS ownership marker and requires reconciliation before it can be edited.', 'free-library' ),
			array(
				'status'        => 409,
				'lms_course_id' => $projection['course_id'],
				'managed_by'    => 'lms_reconciliation',
				'reason'        => $projection['reason'],
			)
		);
	}
	if ( 'owned' !== $projection['kind'] ) {
		return true;
	}

	return new WP_Error(
		'library_item_managed_by_lms',
		__( 'This item is managed by the LMS. Edit the canonical course instead.', 'free-library' ),
		array(
			'status'        => 409,
			'lms_course_id' => $projection['course_id'],
			'managed_by'    => 'lms',
		)
	);
}

/**
 * Read the positive group references consumed by item permission checks.
 *
 * @param mixed $item_id Item identity, normalized by the existing integer cast.
 * @return array<array-key,int>
 */
function free_library_get_item_group_ids( mixed $item_id ): array {
	$item_id = (int) $item_id;
	if ( $item_id <= 0 ) {
		return array();
	}

	global $wpdb;
	$db_manager                     = Free_Library_Database::instance();
	$collection_relationships_table = $db_manager->get_table_name( 'collection_relationships' );
	$collections_table              = $db_manager->get_table_name( 'collections' );

	return array_map(
		'intval',
		$wpdb->get_col(
			$wpdb->prepare(
				'SELECT DISTINCT c.bp_group_id
        FROM %i c
        JOIN %i cr ON c.id = cr.collection_id
        WHERE cr.item_id = %d AND c.bp_group_id > 0',
				$collections_table,
				$collection_relationships_table,
				$item_id
			)
		)
	);
}

/**
 * Consult the optional group adapter for the selected principal.
 *
 * @param mixed $group_id Raw group identity admitted by the adapter.
 * @param mixed $user_id Explicit principal or the existing current-user fallback.
 * @return bool
 */
function free_library_user_can_manage_group( mixed $group_id, mixed $user_id = 0 ): bool {
	$user_id = $user_id ? (int) $user_id : get_current_user_id();
	return Free_Library_Group_Adapter::user_can_manage_group( $user_id, $group_id );
}

/**
 * Apply the existing item-edit authority and explicit-principal precedence.
 *
 * @param mixed $item_or_id Raw item object, array or scalar identity.
 * @param mixed $params Unused compatibility argument, preserved for callers.
 * @param mixed $user_id Explicit principal or the existing current-user fallback.
 * @return bool
 */
function free_library_user_can_edit_item( mixed $item_or_id, mixed $params = array(), mixed $user_id = 0 ): bool {
	$explicit_actor = (int) $user_id > 0;
	$user_id        = $explicit_actor ? (int) $user_id : get_current_user_id();
	$item           = free_library_get_item_for_permissions( $item_or_id );
	if ( ! $item || empty( $item->id ) ) {
		return false;
	}
	$projection = Free_Library_LMS_Projection_Classifier::classify( $item );
	if ( in_array( $projection['kind'], array( 'owned', 'ambiguous' ), true ) ) {
		return false;
	}
	if ( 'editorial' === Free_Library_Recommendations::kind( $item ) ) {
		return Free_Library_Recommendations::can_curate( $explicit_actor ? $user_id : 0 );
	}
	if ( free_library_is_editor_or_admin( $explicit_actor ? $user_id : 0 ) && ! Free_Library_Own_Works::is_anothers( $item, $user_id ) ) {
		return true;
	}
	if ( $user_id <= 0 ) {
		return false;
	}

	$is_owner   = (int) ( $item->author_id ?? 0 ) === $user_id;
	$status     = isset( $item->status ) ? (string) $item->status : '';
	$visibility = isset( $item->visibility ) ? (string) $item->visibility : 'public';
	if ( $is_owner && ( in_array( $status, array( 'draft', 'pending' ), true ) || 'private' === $visibility ) ) {
		return true;
	}
	// Whoever gave a book of their own to everybody still looks after it (ADR-0226).
	if ( $is_owner && Free_Library_Own_Works::may_add( $user_id ) ) {
		return true;
	}
	if ( ! $is_owner && ! Free_Library_Group_Adapter::has_management_provider() ) {
		return false;
	}

	$group_ids = free_library_get_item_group_ids( (int) $item->id );
	if ( ! empty( $group_ids ) ) {
		if ( $is_owner ) {
			return true;
		}

		foreach ( $group_ids as $group_id ) {
			if ( free_library_user_can_manage_group( $group_id, $user_id ) ) {
				return true;
			}
		}
	}

	return false;
}

/**
 * Reuse the existing item-edit authority for catalogue deletion.
 *
 * @param mixed $item_or_id Raw item object, array or scalar identity.
 * @param mixed $params Compatibility argument forwarded to edit admission.
 * @param mixed $user_id Explicit principal or the existing current-user fallback.
 * @return bool
 */
function free_library_user_can_delete_item( mixed $item_or_id, mixed $params = array(), mixed $user_id = 0 ): bool {
	return free_library_user_can_edit_item( $item_or_id, $params, $user_id );
}

/**
 * Apply the existing item-sharing authority in its established order.
 *
 * @param mixed $item_or_id Raw item object, array or scalar identity.
 * @param mixed $user_id Explicit principal or the existing current-user fallback.
 * @return bool
 */
function free_library_user_can_share_item( mixed $item_or_id, mixed $user_id = 0 ): bool {
	$explicit_actor = (int) $user_id > 0;
	$user_id        = $explicit_actor ? (int) $user_id : get_current_user_id();
	$item           = free_library_get_item_for_permissions( $item_or_id );
	if ( ! $item || empty( $item->id ) ) {
		return false;
	}
	$projection = Free_Library_LMS_Projection_Classifier::classify( $item );
	if ( in_array( $projection['kind'], array( 'owned', 'ambiguous' ), true ) ) {
		return false;
	}
	if ( free_library_is_editor_or_admin( $explicit_actor ? $user_id : 0 ) && ! Free_Library_Own_Works::is_anothers( $item, $user_id ) ) {
		return true;
	}
	if ( $user_id <= 0 ) {
		return false;
	}

	if ( (int) ( $item->author_id ?? 0 ) === $user_id ) {
		return true;
	}
	if ( ! Free_Library_Group_Adapter::has_management_provider() ) {
		return false;
	}

	foreach ( free_library_get_item_group_ids( (int) $item->id ) as $group_id ) {
		if ( free_library_user_can_manage_group( $group_id, $user_id ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Check whether an explicit principal may create or rotate an item secret link.
 *
 * Item sharing authority remains required. Items bound to any group collection
 * reserve link issuance to editors and administrators; personal items retain
 * the existing share authority.
 *
 * @param mixed $item_or_id Raw item object, array or scalar identity.
 * @param mixed $user_id Explicit principal or the existing current-user fallback.
 * @return bool
 */
function free_library_user_can_issue_item_secret_link( mixed $item_or_id, mixed $user_id = 0 ): bool {
	$explicit_actor = (int) $user_id > 0;
	$user_id        = $explicit_actor ? (int) $user_id : get_current_user_id();
	if ( ! free_library_user_can_share_item( $item_or_id, $explicit_actor ? $user_id : 0 ) ) {
		return false;
	}
	if ( free_library_is_editor_or_admin( $explicit_actor ? $user_id : 0 ) ) {
		return true;
	}
	$item = free_library_get_item_for_permissions( $item_or_id );
	if ( ! is_object( $item ) || empty( $item->id ) ) {
		return false;
	}
	return array() === free_library_get_item_group_ids( (int) $item->id );
}

/**
 * Resolve a collection while retaining raw database uncertainty.
 *
 * @param mixed $collection_or_id Raw collection object, array or scalar identity.
 * @return mixed
 */
function free_library_get_collection_for_permissions( mixed $collection_or_id ): mixed {
	return free_library_row_for_permissions( $collection_or_id, 'collections' );
}

/**
 * Apply the existing editor, personal-owner and current group collection authority.
 *
 * Group-bound collections follow current group management; authorship retains
 * special authority only for personal collections.
 *
 * @param mixed $collection_or_id Raw collection object, array or scalar identity.
 * @param mixed $user_id Explicit principal or the existing current-user fallback.
 * @return bool
 */
function free_library_user_can_manage_collection( mixed $collection_or_id, mixed $user_id = 0 ): bool {
	$explicit_actor = (int) $user_id > 0;
	$user_id        = $explicit_actor ? (int) $user_id : get_current_user_id();
	$editor         = free_library_is_editor_or_admin( $explicit_actor ? $user_id : 0 );
	if ( $editor && ! Free_Library_Own_Works::are_kept() ) {
		return true;
	}

	if ( $user_id <= 0 ) {
		return false;
	}

	$collection = free_library_get_collection_for_permissions( $collection_or_id );
	if ( ! $collection || empty( $collection->id ) ) {
		return false;
	}
	if ( $editor && ! Free_Library_Own_Works::is_anothers( $collection, $user_id ) ) {
		return true;
	}

	if ( ! empty( $collection->bp_group_id ) ) {
		return free_library_user_can_manage_group( (int) $collection->bp_group_id, $user_id );
	}

	return (int) ( $collection->author_id ?? 0 ) === $user_id;
}

/**
 * Apply the retained read-side collection authority without narrowing it.
 *
 * Collection page admission and reading-workspace collection scopes keep the
 * previous editor, author and current group-manager admission. This is
 * separate from management so demotion does not narrow existing reads.
 *
 * @param mixed $collection_or_id Raw collection object, array or scalar identity.
 * @param mixed $user_id Explicit principal or the existing current-user fallback.
 * @return bool
 */
function free_library_user_can_read_collection( mixed $collection_or_id, mixed $user_id = 0 ): bool {
	$editor = free_library_is_editor_or_admin();
	if ( $editor && ! Free_Library_Own_Works::are_kept() ) {
		return true;
	}

	$user_id = $user_id ? (int) $user_id : get_current_user_id();
	if ( $user_id <= 0 ) {
		return false;
	}

	$collection = free_library_get_collection_for_permissions( $collection_or_id );
	if ( ! $collection || empty( $collection->id ) ) {
		return false;
	}
	if ( $editor && ! Free_Library_Own_Works::is_anothers( $collection, $user_id ) ) {
		return true;
	}

	if ( (int) ( $collection->author_id ?? 0 ) === $user_id ) {
		return true;
	}

	return ! empty( $collection->bp_group_id ) && free_library_user_can_manage_group( (int) $collection->bp_group_id, $user_id );
}

/**
 * SQL that finds the collections whose name anybody may read.
 *
 * With a public catalogue these are all public ones. When the catalogue is for
 * members, a collection's name is part of it: it shows only where a stranger
 * may see one of its works, because that work was made public by itself.
 *
 * @param string $alias Alias of the collections table in the caller's query, or nothing.
 * @return string Condition without values to prepare.
 */
function free_library_open_collections_sql( string $alias = '' ): string {
	$name = '' === $alias ? '' : preg_replace( '/[^a-z0-9_]/i', '', $alias ) . '.';
	if ( 'public' === (string) get_option( 'free_library_catalogue_visibility', 'public' ) ) {
		return "{$name}visibility = 'public'";
	}
	$database  = Free_Library_Database::instance();
	$relations = $database->get_table_name( 'collection_relationships' );
	$items     = $database->get_table_name( 'items' );
	$owned     = free_library_library_owned_discovery_sql( 'open_item' );
	return "({$name}visibility = 'public' AND {$name}id IN (
		SELECT open_relation.collection_id FROM {$relations} open_relation
		INNER JOIN {$items} open_item ON open_item.id = open_relation.item_id
		WHERE open_item.status = 'publish' AND open_item.visibility = 'public' AND open_item.is_unlisted = 0
		AND open_item.access_level IN ('public', 'public_view_private_access') AND {$owned}))";
}

/**
 * Whether anybody may read the name of this public collection.
 *
 * @param int $collection_id Collection that is marked public.
 * @return bool|null Null when the database did not answer.
 */
function free_library_collection_is_open( int $collection_id ): ?bool {
	if ( 'public' === (string) get_option( 'free_library_catalogue_visibility', 'public' ) ) {
		return true;
	}
	global $wpdb;
	$collections = Free_Library_Database::instance()->get_table_name( 'collections' );
	$open        = free_library_open_collections_sql( 'c' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table and the condition are the Library's own; the number is prepared.
	$found = $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$collections} c WHERE c.id = %d AND {$open}", $collection_id ) );
	return empty( $wpdb->last_error ) ? ! empty( $found ) : null;
}

/**
 * Reuse collection-management authority for sharing.
 *
 * @param mixed $collection_or_id Raw collection object, array or scalar identity.
 * @param mixed $user_id Explicit principal or the existing current-user fallback.
 * @return bool
 */
function free_library_user_can_share_collection( mixed $collection_or_id, mixed $user_id = 0 ): bool {
	return free_library_user_can_manage_collection( $collection_or_id, $user_id );
}

/**
 * Apply the existing item-side admission for a collection relationship.
 *
 * @param mixed $item_or_id Raw item object, array or scalar identity.
 * @param mixed $collection_id Unused compatibility identity; callers own target admission.
 * @param mixed $user_id Explicit principal or the existing current-user fallback.
 * @param mixed $is_existing_relationship Raw existing-link flag, preserving its current truthiness.
 * @return bool
 */
function free_library_user_can_attach_item_to_collection( mixed $item_or_id, mixed $collection_id, mixed $user_id = 0, mixed $is_existing_relationship = false ): bool {
	$explicit_actor = (int) $user_id > 0;
	$user_id        = $explicit_actor ? (int) $user_id : get_current_user_id();
	if ( $is_existing_relationship ) {
		return true;
	}
	if ( free_library_is_editor_or_admin( $explicit_actor ? $user_id : 0 ) ) {
		// A librarian may put anything on a shelf but what somebody else keeps private: the answer would say that it is there.
		$kept = Free_Library_Own_Works::are_kept() ? free_library_get_item_for_permissions( $item_or_id ) : null;
		return ! $kept || ! Free_Library_Policy_Service::conceals_item( $kept, $user_id );
	}

	if ( $user_id <= 0 ) {
		return false;
	}

	$item = free_library_get_item_for_permissions( $item_or_id );
	if ( ! $item || empty( $item->id ) ) {
		return false;
	}

	if ( 'publish' === ( $item->status ?? 'publish' ) && 'public' === ( $item->visibility ?? 'public' ) && ! Free_Library_Policy_Service::conceals_item( $item, $user_id ) ) {
		return true;
	}

	return free_library_user_can_edit_item( $item, array(), $user_id );
}
