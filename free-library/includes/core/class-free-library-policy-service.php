<?php
/**
 * Operation-owned policy decisions and compatibility delegates.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-free-library-share-link-token.php';
require_once __DIR__ . '/class-free-library-account-reach.php';
require_once __DIR__ . '/class-free-library-own-works.php';

// The service is bootstrapped before the broad helper module in production.
// Keep its direct-load contract narrow for CLI regressions and integrations
// that use the canonical operation methods without loading those helpers.
if ( ! class_exists( 'Free_Library_Database' ) ) {
	require_once dirname( __DIR__ ) . '/class-free-library-database.php';
}
if ( ! class_exists( 'Free_Library_LMS_Projection_Classifier' ) ) {
	require_once __DIR__ . '/class-free-library-lms-projection-classifier.php';
}
if ( ! class_exists( 'Free_Library_LMS_Adapter' ) ) {
	require_once __DIR__ . '/class-free-library-lms-adapter.php';
}
if ( ! class_exists( 'Free_Library_Membership_Adapter' ) ) {
	require_once __DIR__ . '/class-free-library-membership-adapter.php';
}
if ( ! class_exists( 'Free_Library_Group_Adapter' ) ) {
	require_once __DIR__ . '/class-free-library-group-adapter.php';
}
if ( ! class_exists( 'Free_Library_Catalogue_Discovery_Scope' ) ) {
	require_once __DIR__ . '/class-free-library-catalogue-discovery-scope.php';
}
if ( ! class_exists( 'Free_Library_Anonymous_Index_Query_Spec' ) ) {
	require_once __DIR__ . '/class-free-library-anonymous-index-query-spec.php';
}
if ( ! class_exists( 'Free_Library_Collection_Discovery_Scope' ) ) {
	require_once __DIR__ . '/class-free-library-collection-discovery-scope.php';
}
if ( ! class_exists( 'Free_Library_Recommendations' ) ) {
	require_once __DIR__ . '/class-free-library-recommendations.php';
}

/**
 * Parity-preserving migration boundary for item read/discovery/download policy.
 *
 * This service owns the legacy item-access evaluator behind an additive
 * compatibility bridge. Callers may consume the operation-shaped decision only
 * after its response and side-effect parity are covered.
 */
final class Free_Library_Policy_Service {

	/**
	 * Decide whether a write may set an item's effective publication state.
	 *
	 * Only an editor, an LMS-authorised write or a curator writing an editorial
	 * recommendation may set arbitrary publication, visibility, listing or
	 * access values. Other principals may create non-public unlisted values with
	 * default access, and on update only keep or narrow the stored state.
	 *
	 * @param array<string,mixed>      $effective Resolved effective item state.
	 * @param array<string,mixed>|null $stored Stored item state for updates, or null on create.
	 * @param int                      $actor_id Explicit principal, or 0 for the current principal.
	 * @return true|WP_Error True when allowed, otherwise the finite publication refusal.
	 */
	public static function assert_item_publication_write( array $effective, ?array $stored = null, int $actor_id = 0 ): true|WP_Error {
		if ( function_exists( 'free_library_is_editor_or_admin' ) && free_library_is_editor_or_admin( $actor_id > 0 ? $actor_id : 0 ) ) {
			return true;
		}

		$principal_id = $actor_id;
		if ( $principal_id < 1 && function_exists( 'get_current_user_id' ) ) {
			$principal_id = (int) get_current_user_id();
		}
		$lms_mode = ! empty( $effective['lms_mode'] );
		if ( $lms_mode && self::lms_authoring_operation_allowed( null === $stored ? 'lms_item_create' : 'lms_item_group_hardening_bypass', $principal_id ) ) {
			return true;
		}
		if ( Free_Library_Recommendations::can_curate( $actor_id > 0 ? $actor_id : 0 ) && 'editorial' === Free_Library_Recommendations::kind( $effective ) ) {
			return true;
		}

		$status           = isset( $effective['status'] ) && is_scalar( $effective['status'] ) ? (string) $effective['status'] : '';
		$visibility       = isset( $effective['visibility'] ) && is_scalar( $effective['visibility'] ) ? (string) $effective['visibility'] : '';
		$is_unlisted      = ! empty( $effective['is_unlisted'] );
		$access_level     = isset( $effective['access_level'] ) && is_scalar( $effective['access_level'] ) ? (string) $effective['access_level'] : '';
		if ( '' === $access_level ) {
			$access_level = 'default';
		}
		if ( null === $stored ) {
			if ( 'publish' === $status && ( 'private' !== $visibility || ! $is_unlisted ) ) {
				return self::publication_refusal();
			}
			if ( 'default' !== $access_level ) {
				return self::publication_refusal();
			}
			return true;
		}

		$stored_status     = isset( $stored['status'] ) && is_scalar( $stored['status'] ) ? (string) $stored['status'] : '';
		$stored_visibility = isset( $stored['visibility'] ) && is_scalar( $stored['visibility'] ) ? (string) $stored['visibility'] : '';
		$stored_access     = isset( $stored['access_level'] ) && is_scalar( $stored['access_level'] ) ? (string) $stored['access_level'] : '';
		if ( '' === $stored_status ) {
			$stored_status = 'publish';
		}
		if ( '' === $stored_visibility ) {
			$stored_visibility = 'public';
		}
		if ( '' === $stored_access ) {
			$stored_access = 'default';
		}
		$stored_unlisted   = ! empty( $stored['is_unlisted'] );
		if ( 'publish' === $status && 'publish' !== $stored_status && ( 'private' !== $visibility || ! $is_unlisted || 'default' !== $access_level ) ) {
			return self::publication_refusal();
		}
		if ( $visibility !== $stored_visibility && 'private' !== $visibility ) {
			return self::publication_refusal();
		}
		if ( $stored_unlisted && ! $is_unlisted ) {
			return self::publication_refusal();
		}
		$non_widening_access = $access_level === $stored_access
			|| 'members_only' === $access_level
			|| ( 'public' === $stored_access && in_array( $access_level, array( 'default', 'public_view_private_access' ), true ) );
		return $non_widening_access ? true : self::publication_refusal();
	}

	/**
	 * Return the finite publication authorization refusal.
	 *
	 * @return WP_Error Refusal with HTTP 403.
	 */
	private static function publication_refusal(): WP_Error {
		return new WP_Error(
			'free_library_publication_forbidden',
			__( 'You do not have permission to change this item’s publication settings.', 'free-library' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * Check one finite LMS authoring operation without exposing its envelope.
	 *
	 * @param string $action Requested LMS authoring action.
	 * @param int    $user_id Explicit WordPress principal.
	 * @return bool Whether the adapter grants the exact operation.
	 */
	private static function lms_authoring_operation_allowed( string $action, int $user_id ): bool {
		if ( $user_id < 1 || ! class_exists( 'Free_Library_LMS_Authoring_Adapter' ) ) {
			return false;
		}
		try {
			$method = new ReflectionMethod( 'Free_Library_LMS_Authoring_Adapter', 'authorize_library_operation' );
			if ( ! $method->isPublic() || ! $method->isStatic() ) {
				return false;
			}
			$decision = $method->invoke( null, $action, $user_id );
		} catch ( Throwable $error ) {
			return false;
		}
		if ( ! is_array( $decision ) ) {
			return false;
		}
		$keys = array_keys( $decision );
		sort( $keys );
		$expected = array( 'action', 'contract_version', 'decision', 'reason', 'source' );
		return $keys === $expected
			&& 'allow' === ( $decision['decision'] ?? null )
			&& 'legacy_global_lms_authoring' === ( $decision['reason'] ?? null )
			&& $action === ( $decision['action'] ?? null )
			&& 1 === ( $decision['contract_version'] ?? null )
			&& 'gateway' === ( $decision['source'] ?? null );
	}

	/**
	 * Begin a request-local catalogue discovery scope.
	 *
	 * The scope is an opaque internal compiler rather than a policy envelope:
	 * callers must never return, cache, serialize, or otherwise export it.
	 *
	 * @param array<string,mixed> $params Catalogue request parameters.
	 * @return Free_Library_Catalogue_Discovery_Scope
	 */
	public static function begin_catalogue_discovery( array $params ) {
		return new Free_Library_Catalogue_Discovery_Scope( $params );
	}

	/**
	 * Begin a request-local anonymous aggregate index query specification.
	 *
	 * This authority is deliberately separate from actor-sensitive catalogue
	 * discovery. The returned object is internal query state and must never be
	 * returned, cached, serialized, or exposed in a public response.
	 *
	 * @param array<string,mixed> $params Optional index constraints.
	 * @return Free_Library_Anonymous_Index_Query_Spec
	 */
	public static function begin_anonymous_index_query( array $params = array() ) {
		return new Free_Library_Anonymous_Index_Query_Spec( $params );
	}

	/**
	 * SQL for the people with a work which the current reader finds. For editors, who see everybody, nobody asks.
	 *
	 * A member finds more than strangers do: in a catalogue for members, and by
	 * works that are kept for members in an open one.
	 *
	 * @param string $authors The authors table, or its alias, in the caller's query.
	 * @return array{sql:string,query_params:array<int,mixed>}|null Null when the works could not be asked for.
	 */
	public static function authors_sql( string $authors ): ?array {
		$index  = self::begin_anonymous_index_query( array( 'top_level' => false ) );
		if ( ! self::legacy_current_user_has_member_access() ) {
			return array(
				'sql'          => $index->author_exists_predicate( $authors ),
				'query_params' => array(),
			);
		}
		$works = self::begin_catalogue_discovery(
			array(
				'attributed_works' => true,
				'include_parts'    => true,
			)
		);
		$owned = $index->library_owned_predicate( 'i' );
		if ( ! $works->is_valid() || '' === $owned ) {
			return null;
		}
		$found = $works->initial_predicates();
		$items = Free_Library_Database::instance()->get_table_name( 'items' );
		return array(
			'sql'          => "EXISTS (SELECT 1 FROM {$index->credit_source()} author_credit INNER JOIN {$items} i ON i.id = author_credit.item_id WHERE author_credit.author_id = {$authors}.id AND {$owned} AND (" . implode( ') AND (', $found['where'] ) . '))',
			'query_params' => array_values( $found['query_params'] ),
		);
	}

	/**
	 * SQL for the people that a librarian is told of, and that anybody may name by number: all but those who stand only
	 * on works that somebody else keeps private (ADR-0226).
	 *
	 * @param string $authors The authors table, or its alias, in the caller's query.
	 * @return array{sql:string,query_params:list<int>}|null Null for everybody.
	 */
	public static function told_authors_sql( string $authors ): ?array {
		$known = Free_Library_Own_Works::known_sql( 'i' );
		if ( null === $known ) {
			return null;
		}
		$credits  = self::begin_anonymous_index_query( array( 'top_level' => false ) )->credit_source();
		$items    = Free_Library_Database::instance()->get_table_name( 'items' );
		$credited = "EXISTS (SELECT 1 FROM {$credits} told_credit INNER JOIN {$items} i ON i.id = told_credit.item_id WHERE told_credit.author_id = {$authors}.id";
		return array(
			'sql'          => "(NOT {$credited}) OR {$credited} AND {$known['sql']}))",
			'query_params' => $known['query_params'],
		);
	}

	/**
	 * Whether a librarian is told of this person.
	 *
	 * @param int $author Person.
	 * @return bool False also when the database did not answer.
	 */
	public static function tells_of_author( int $author ): bool {
		global $wpdb;
		$told = self::told_authors_sql( 'a' );
		if ( null === $told ) {
			return true;
		}
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The condition is the policy's own; its values are prepared here.
		$found = $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM %i a WHERE a.id = %d AND {$told['sql']}", array_merge( array( Free_Library_Database::instance()->get_table_name( 'authors' ), $author ), $told['query_params'] ) ) );
		return null !== $found && empty( $wpdb->last_error );
	}

	/**
	 * SQL for the number of works that the current reader finds of each person: those they are named with, and those in
	 * which a chapter or paper is theirs. A work counts once.
	 *
	 * @param list<int> $authors Only these people, or everybody when empty.
	 * @return array{sql:string,query_params:array<int,mixed>}|null Rows of author_id and works, or null when the works could not be asked for.
	 */
	public static function author_works_sql( array $authors = array() ): ?array {
		$index = self::begin_anonymous_index_query( array( 'top_level' => false ) );
		$works = self::begin_catalogue_discovery(
			array(
				'attributed_works' => true,
				'include_parts'    => true,
			)
		);
		$owned = $index->library_owned_predicate( 'i' );
		if ( ! $works->is_valid() || '' === $owned ) {
			return null;
		}
		$found = $works->initial_predicates();
		$items = Free_Library_Database::instance()->get_table_name( 'items' );
		$ids   = implode( ',', array_fill( 0, count( $authors ), '%d' ) );
		$only  = '' === $ids ? '' : "author_credit.author_id IN ({$ids}) AND ";
		return array(
			'sql'          => "SELECT author_credit.author_id, COUNT(DISTINCT i.id) AS works FROM {$index->credit_source()} author_credit INNER JOIN {$items} i ON i.id = author_credit.item_id WHERE {$only}{$owned} AND (" . implode( ') AND (', $found['where'] ) . ') GROUP BY author_credit.author_id',
			'query_params' => array_merge( $authors, array_values( $found['query_params'] ) ),
		);
	}

	/**
	 * Whether a refusal has to sound as if there were no such work: a limited
	 * account is not told that there is one (ADR-0220), and nobody is told what
	 * somebody else keeps private (ADR-0226).
	 *
	 * @param mixed $item Raw item row that was refused.
	 * @param int   $user Account, or zero for the one that asks now.
	 */
	public static function conceals_item( $item, int $user = 0 ): bool {
		$told = ! Free_Library_Account_Reach::is_limited( $user ) && ! Free_Library_Own_Works::is_anothers( $item, $user > 0 ? $user : null );
		return ! $told && empty( self::decide_item_metadata_view( $item, '', $user > 0 ? $user : null )['allowed'] );
	}

	/**
	 * Of these people, those whom an account is not told of: a limited one of
	 * all but its own, others of those who stand only on what somebody keeps
	 * private. Naming one by number is answered as if there were nobody. Whoever stands on the work
	 * already may stay there, and on its parts.
	 *
	 * @param list<int> $authors People.
	 * @param int       $item    Work that names them, or zero for a new one.
	 * @param int       $whole   Work that it is saved as a part of, or zero.
	 * @param int       $user    Account, or zero for the one that asks now.
	 * @return list<int>|null Null when the database could not say.
	 */
	public static function untold_authors( array $authors, int $item, int $whole = 0, int $user = 0 ): ?array {
		global $wpdb;
		$limited = Free_Library_Account_Reach::is_limited( $user );
		if ( array() === $authors || ( ! $limited && ! Free_Library_Own_Works::are_kept() ) ) {
			return array();
		}
		// What an account finds is answered for the one that asks now only.
		$found = $user > 0 && (int) get_current_user_id() !== $user ? null : ( $limited ? self::authors_sql( 'a' ) : self::told_authors_sql( 'a' ) );
		if ( null === $found ) {
			return null;
		}
		// Only a whole that the account sees tells it who stands on it.
		if ( $whole > 0 && self::conceals_item( free_library_get_item_for_permissions( $whole ) ) ) {
			$whole = 0;
		}
		$wpdb->last_error = '';
		$database = Free_Library_Database::instance();
		$places   = implode( ',', array_fill( 0, count( $authors ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The condition is the policy's own; its values are prepared here.
		$told = $wpdb->get_col( $wpdb->prepare( "SELECT a.id FROM %i a WHERE a.id IN ({$places}) AND ({$found['sql']} OR a.id IN (SELECT own.author_id FROM %i own WHERE own.item_id IN (%d, %d)))", array_merge( array( $database->get_table_name( 'authors' ) ), $authors, $found['query_params'], array( $database->get_table_name( 'item_author_relationships' ), $item, $whole ) ) ) );
		if ( ! is_array( $told ) || ! empty( $wpdb->last_error ) ) {
			return null;
		}
		return array_values( array_diff( $authors, array_map( 'intval', $told ) ) );
	}

	/**
	 * The same for categories.
	 *
	 * @param list<int> $terms Terms of any taxonomy.
	 * @param int       $item  Work that is filed under them, or zero for a new one.
	 * @param int       $user  Account, or zero for the one that asks now.
	 * @return list<int>|null Null when the database could not say.
	 */
	public static function untold_categories( array $terms, int $item, int $user = 0 ): ?array {
		if ( array() === $terms || ( ! Free_Library_Account_Reach::is_limited( $user ) && ! Free_Library_Own_Works::are_kept() ) ) {
			return array();
		}
		return $user > 0 && (int) get_current_user_id() !== $user ? null : ( new Free_Library_Taxonomy_Service() )->untold_categories( $terms, $item );
	}

	/**
	 * Whether the current reader finds a work of this person.
	 *
	 * @param int $author Person.
	 * @return bool False also when the database did not answer.
	 */
	public static function finds_author( int $author ): bool {
		global $wpdb;
		$works = self::authors_sql( 'a' );
		if ( null === $works || $author < 1 ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The condition is the policy's own; its values are prepared here.
		$found = $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM %i a WHERE a.id = %d AND {$works['sql']}", array_merge( array( Free_Library_Database::instance()->get_table_name( 'authors' ), $author ), $works['query_params'] ) ) );
		return null !== $found && empty( $wpdb->last_error );
	}

	/**
	 * Begin a request-local collection discovery scope.
	 *
	 * Collection indexing intentionally remains a separate visibility-only
	 * compatibility family. This scope is only for the actor-sensitive REST
	 * collection list and must not be returned, cached, or serialized.
	 *
	 * @return Free_Library_Collection_Discovery_Scope
	 */
	public static function begin_collection_discovery() {
		return new Free_Library_Collection_Discovery_Scope();
	}

	/**
	 * Return the parity-preserving legacy view decision for an item.
	 *
	 * @param object|array<string,mixed> $item Item record or response-shaped item.
	 * @param string                     $share_token Optional legacy share credential.
	 * @param mixed                      $principal_id Optional explicit native nonnegative principal; null preserves the current user.
	 * @return array<string,mixed>
	 */
	public static function decide_item_metadata_view( $item, $share_token = '', $principal_id = null ) {
		$available = true;
		if ( null === $principal_id ) {
			$allowed      = self::evaluate_legacy_item_access( $item, 'view', $share_token, null, $available );
			$principal_id = (int) get_current_user_id();
		} else {
			try {
				$allowed = self::evaluate_legacy_item_access( $item, 'view', $share_token, $principal_id, $available );
			} catch ( Throwable $error ) {
				$allowed   = false;
				$available = false;
			}
			$principal_id = is_int( $principal_id ) && $principal_id >= 0 ? $principal_id : 0;
		}

		return self::build_item_decision(
			$item,
			$allowed,
			$principal_id,
			'metadata.view',
			'view',
			$share_token,
			$available ? ( $allowed ? 'legacy_item_metadata_allowed' : 'legacy_item_metadata_denied' ) : 'legacy_item_metadata_unavailable'
		);
	}

	/**
	 * Return the parity-preserving legacy discovery decision for an item.
	 *
	 * Discovery has no bearer credential of its own. It remains a distinct
	 * operation in the envelope while delegating the historical view helper
	 * exactly once with an empty token.
	 *
	 * @param object|array<string,mixed> $item Item record or response-shaped item.
	 * @return array<string,mixed>
	 */
	public static function decide_item_discover( $item ) {
		$allowed      = self::evaluate_legacy_item_access( $item, 'view', '' );
		$principal_id = (int) get_current_user_id();

		return self::build_item_decision(
			$item,
			$allowed,
			$principal_id,
			'discover',
			'view',
			'',
			$allowed ? 'legacy_item_discover_allowed' : 'legacy_item_discover_denied'
		);
	}

	/**
	 * Resolve collection metadata with positive account ownership and named grants.
	 *
	 * The controller performs the historical row read and maps the fixed
	 * query-failed reason back to its existing generic 500. The envelope never
	 * retains a token, raw database message, group identifier, or user ID.
	 *
	 * @param object|array<string,mixed> $collection Collection record.
	 * @param mixed                      $share_token Optional collection token.
	 * @param array<string,mixed>        $context Internal request context.
	 * @return array<string,mixed>
	 */
	public static function decide_collection_metadata_view( $collection, $share_token = '', array $context = array() ) {
		$collection              = is_array( $collection ) ? (object) $collection : $collection;
		$principal_id            = array_key_exists( 'principal_id', $context )
			? (int) $context['principal_id']
			: (int) get_current_user_id();
		$skip_direct_grant_query = ! empty( $context['skip_direct_grant_query'] );
		$allowed                 = false;
		$reason_code             = 'legacy_collection_metadata_denied';
		$open                    = 'public' === (string) self::item_value( $collection, 'visibility', '' );
		if ( $open && 'public' !== (string) get_option( 'free_library_catalogue_visibility', 'public' ) ) {
			$member = array_key_exists( 'principal_id', $context )
				? $principal_id > 0 && Free_Library_Membership_Adapter::is_approved_principal( $principal_id )
				: self::legacy_current_user_has_member_access();
			$open   = $member && $principal_id > 0 ? Free_Library_Account_Reach::names_collection( self::positive_id( self::item_value( $collection, 'id', 0 ) ), $principal_id ) : $member;
			// Where this service is loaded without the helpers, a stranger is told nothing.
			if ( ! $member && function_exists( 'free_library_collection_is_open' ) ) {
				$open = free_library_collection_is_open( self::positive_id( self::item_value( $collection, 'id', 0 ) ) );
			}
		}

		if ( self::positive_id( self::item_value( $collection, 'id', 0 ) ) <= 0 ) {
			$reason_code = 'legacy_collection_metadata_denied';
		} elseif ( ! Free_Library_Own_Works::is_anothers( $collection, $principal_id ) && ( array_key_exists( 'principal_id', $context ) ? self::explicit_collection_editor( $principal_id ) : self::legacy_editor_or_admin() ) ) {
			$allowed     = true;
			$reason_code = 'legacy_collection_metadata_allowed';
		} elseif ( $open ) {
			$allowed     = true;
			$reason_code = 'legacy_collection_metadata_allowed';
		} elseif ( $principal_id > 0 && (int) self::item_value( $collection, 'author_id', 0 ) === $principal_id ) {
			$allowed     = true;
			$reason_code = 'legacy_collection_metadata_allowed';
		} elseif (
			( is_string( $share_token ) || is_numeric( $share_token ) )
			&& ( is_string( self::item_value( $collection, 'sharing_token', '' ) ) || is_numeric( self::item_value( $collection, 'sharing_token', '' ) ) )
			&& self::legacy_collection_credential_present( $share_token )
			&& self::legacy_collection_credential_present( self::item_value( $collection, 'sharing_token', '' ) )
			&& hash_equals(
				(string) self::item_value( $collection, 'sharing_token', '' ),
				(string) $share_token
			)
		) {
			$allowed     = true;
			$reason_code = 'legacy_collection_metadata_allowed';
		} elseif ( $principal_id > 0 && ! $skip_direct_grant_query ) {
			global $wpdb;
			$shared_access_table = Free_Library_Database::instance()->get_table_name( 'shared_access' );
			// Recheck current named-recipient authority; a stale permission cache cannot grant access.
			$is_shared = $wpdb->get_var(
				$wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is fixed by Free_Library_Database and both IDs are prepared.
					"SELECT 1 FROM {$shared_access_table} WHERE entity_type = 'collection' AND entity_id = %d AND user_id = %d",
					(int) self::item_value( $collection, 'id', 0 ),
					$principal_id
				)
			);
			if ( ! empty( $wpdb->last_error ) ) {
				$reason_code = 'collection_metadata_query_failed';
			} elseif ( ! empty( $is_shared ) ) {
				$allowed     = true;
				$reason_code = 'legacy_collection_metadata_allowed';
			}
		}
		if ( ! $allowed && null === $open ) {
			$reason_code = 'collection_metadata_query_failed';
		}

		if ( ! $allowed && 'collection_metadata_query_failed' !== $reason_code && ! $skip_direct_grant_query ) {
			$group_id = (int) self::item_value( $collection, 'bp_group_id', 0 );
			if ( Free_Library_Group_Adapter::user_can_view_group_collection_metadata( $principal_id, $group_id ) ) {
				$allowed     = true;
				$reason_code = 'legacy_collection_metadata_allowed';
			}
		}

		return self::build_collection_decision(
			$collection,
			$allowed,
			$principal_id,
			$share_token,
			$reason_code
		);
	}

	/**
	 * Return the explicitly anonymous indexability decision for an item.
	 *
	 * Indexability is deliberately not a form of actor-sensitive discovery.
	 * This method therefore evaluates only the item's publication, visibility,
	 * projection, catalogue, and primary-type facts. It must not read the
	 * current principal, inspect memberships/grants/tokens/capabilities, or
	 * invoke an LMS access or canonical-URL authority.
	 *
	 * @param object|array<string,mixed> $item Item record or response-shaped item.
	 * @return array<string,mixed>
	 */
	public static function decide_item_index( $item ) {
		global $wpdb;

		$item            = is_array( $item ) ? (object) $item : $item;
		$structure       = self::item_index_structure( $item );
		$projection_kind = $structure['projection_kind'];
		if ( ! $structure['eligible'] ) {
			return self::build_item_index_decision( $item, false, $projection_kind, $structure['reason_code'] );
		}

		$access_level = (string) ( $item->access_level ?? 'default' );
		if ( 'members_only' === $access_level ) {
			return self::build_item_index_decision( $item, false, $projection_kind, 'item_index_members_only' );
		}
		if (
			! in_array( $access_level, array( 'public', 'public_view_private_access' ), true )
			&& 'public' !== get_option( 'free_library_catalogue_visibility', 'public' )
		) {
			return self::build_item_index_decision( $item, false, $projection_kind, 'item_index_catalogue_not_public' );
		}

		$type_result = self::item_has_public_primary_type( (int) $item->id );
		if ( ! $type_result['available'] ) {
			return self::build_item_index_decision( $item, false, $projection_kind, 'item_index_query_failed' );
		}
		if ( ! $type_result['has_public_type'] ) {
			return self::build_item_index_decision( $item, false, $projection_kind, 'item_index_no_public_type' );
		}

		return self::build_item_index_decision( $item, true, $projection_kind, 'item_index_allowed' );
	}

	/**
	 * Classify a Library item's effective public/member content scope.
	 *
	 * Only exact stored enum values are accepted. This fact grants no access;
	 * callers must still obtain the canonical current-principal policy decision.
	 *
	 * @param mixed $item Item record.
	 * @return 'public'|'members_only'|null Effective scope, or null for malformed policy state.
	 */
	public static function resource_content_access( $item ): ?string {
		try {
			if ( is_array( $item ) ) {
				$access_level = array_key_exists( 'access_level', $item ) ? $item['access_level'] : 'default';
			} elseif ( is_object( $item ) ) {
				$access_level = property_exists( $item, 'access_level' ) ? $item->access_level : 'default';
			} else {
				return null;
			}

			if ( ! is_string( $access_level ) || ! in_array( $access_level, array( 'default', 'public', 'public_view_private_access', 'members_only' ), true ) ) {
				return null;
			}

			$catalogue_visibility = get_option( 'free_library_catalogue_visibility', 'public' );
			$access_visibility    = get_option( 'free_library_access_visibility', 'public' );
		} catch ( Throwable $error ) {
			return null;
		}

		if ( ! in_array( $catalogue_visibility, array( 'public', 'members_only' ), true )
			|| ! in_array( $access_visibility, array( 'public', 'members_only' ), true ) ) {
			return null;
		}

		if ( 'public' === $access_level
			|| ( 'default' === $access_level && 'public' === $catalogue_visibility && 'public' === $access_visibility ) ) {
			return 'public';
		}

		return 'members_only';
	}

	/**
	 * Decide whether a public or member-accessible Library work may be linked
	 * into an LMS resource placement.
	 *
	 * @param object|array<string,mixed> $item Item record or response-shaped item.
	 * @return array<string,mixed>
	 */
	public static function decide_item_resource_link( $item ) {
		global $wpdb;

		$item            = is_array( $item ) ? (object) $item : $item;
		$projection_kind = 'ambiguous';
		$content_access  = 'unknown';
		$reason_code     = 'item_resource_link_unavailable';
		$allowed         = false;

		try {
			$structure       = self::item_index_structure( $item );
			$projection_kind = $structure['projection_kind'];
			if ( ! $structure['eligible'] ) {
				$reason_code = str_replace( 'item_index_', 'item_resource_link_', $structure['reason_code'] );
			} elseif ( ! self::item_has_linkable_public_structure( $item ) ) {
				$reason_code = 'item_resource_link_malformed_item';
			} else {
				$content_access = self::resource_content_access( $item );
				if ( null === $content_access ) {
					$reason_code = 'item_resource_link_policy_unknown';
				} else {
					$type_result = self::item_has_public_primary_type( (int) $item->id );
					if ( ! $type_result['available'] ) {
						$reason_code = 'item_resource_link_query_failed';
					} elseif ( ! $type_result['has_public_type'] ) {
						$reason_code = 'item_resource_link_no_public_type';
					} elseif ( ! empty( $wpdb->last_error ) ) {
						$reason_code = 'item_resource_link_query_failed';
					} else {
						$metadata_decision = self::decide_item_metadata_view( $item );
						if ( true !== ( $metadata_decision['allowed'] ?? null ) ) {
							$reason_code = 'item_resource_link_metadata_denied';
						} else {
							$content_decision = self::decide_item_content_read( $item );
							if ( true !== ( $content_decision['allowed'] ?? null ) ) {
								$reason_code = 'item_resource_link_content_denied';
							} elseif ( ! empty( $wpdb->last_error ) ) {
								$reason_code = 'item_resource_link_query_failed';
							} else {
								$allowed     = true;
								$reason_code = 'item_resource_link_allowed';
							}
						}
					}
				}
			}
		} catch ( Throwable $error ) {
			$allowed     = false;
			$reason_code = 'item_resource_link_unavailable';
		}

		return self::build_item_resource_link_decision( $item, $allowed, $projection_kind, $content_access, $reason_code );
	}

	/**
	 * Preserve the structural portion of anonymous item index eligibility.
	 *
	 * @param object|array<string,mixed> $item Item record.
	 * @return array{eligible:bool,projection_kind:string,reason_code:string}
	 */
	private static function item_index_structure( $item ) {
		$projection_kind = 'ambiguous';
		$reason_code     = 'item_index_invalid_item';

		if ( empty( self::item_value( $item, 'id', null ) ) ) {
			return array(
				'eligible'        => false,
				'projection_kind' => $projection_kind,
				'reason_code'     => $reason_code,
			);
		}
		if ( 'publish' !== (string) self::item_value( $item, 'status', 'publish' ) ) {
			$reason_code = 'item_index_not_published';
		} elseif ( 'public' !== (string) self::item_value( $item, 'visibility', 'public' ) ) {
			$reason_code = 'item_index_not_public';
		} elseif ( ! empty( self::item_value( $item, 'is_unlisted', 0 ) ) ) {
			$reason_code = 'item_index_unlisted';
		} else {
			$projection = Free_Library_LMS_Projection_Classifier::classify( $item );
			$candidate  = $projection['kind'];
			if ( in_array( $candidate, array( 'standalone', 'linked', 'owned', 'ambiguous' ), true ) ) {
				$projection_kind = $candidate;
			}
			$projection_denials = array(
				'owned'     => 'item_index_lms_owned',
				'ambiguous' => 'item_index_lms_ambiguous',
			);
			if ( isset( $projection_denials[ $projection_kind ] ) ) {
				$reason_code = $projection_denials[ $projection_kind ];
			} else {
				return array(
					'eligible'        => true,
					'projection_kind' => $projection_kind,
					'reason_code'     => '',
				);
			}
		}

		return array(
			'eligible'        => false,
			'projection_kind' => $projection_kind,
			'reason_code'     => $reason_code,
		);
	}

	/**
	 * Admit a personal private source for a course copy, without granting access.
	 *
	 * @param object|array<string,mixed> $item Canonical item row.
	 * @return array<string,mixed>
	 */
	public static function decide_item_resource_copy( $item ) {
		global $wpdb;
		$connection = $wpdb;
		$allowed    = false;
		$reason     = 'item_resource_copy_denied';
		$actor      = (int) get_current_user_id();
		try {
			$extra         = self::item_value( $item, 'extra_data', null );
			$decoded_extra = is_string( $extra ) ? json_decode( $extra, true ) : null;
			$valid_extra   = null === $extra || '' === $extra || ( is_array( $decoded_extra )
				&& JSON_ERROR_NONE === json_last_error()
				&& ( array() === $decoded_extra || str_starts_with( trim( $extra ), '{' ) ) );
			$projection    = Free_Library_LMS_Projection_Classifier::classify( $item );
			if ( $valid_extra && $actor > 0
				&& self::positive_id( self::item_value( $item, 'id', null ) ) > 0
				&& self::positive_id( self::item_value( $item, 'author_id', null ) ) === $actor
				&& 'private' === self::item_value( $item, 'visibility', null )
				&& in_array( self::item_value( $item, 'status', null ), array( 'publish', 'draft' ), true )
				&& 'standalone' === $projection['kind'] ) {
				$type = self::item_has_public_primary_type( self::positive_id( self::item_value( $item, 'id', null ) ) );
				if ( ! $type['available'] ) {
					$reason = 'item_resource_copy_unavailable';
				} elseif ( $type['has_public_type'] ) {
					$metadata = self::decide_item_metadata_view( $item );
					$content  = self::decide_item_content_read( $item );
					$allowed  = true === ( $metadata['allowed'] ?? null ) && true === ( $content['allowed'] ?? null ) && empty( $wpdb->last_error );
					$reason   = $allowed ? 'item_resource_copy_allowed' : 'item_resource_copy_denied';
					if ( ! empty( $wpdb->last_error ) ) {
						$reason = 'item_resource_copy_unavailable';
					}
				}
			}
		} catch ( Throwable $error ) {
			$reason = 'item_resource_copy_unavailable';
		}
		if ( get_current_user_id() !== $actor || $wpdb !== $connection ) {
			$allowed = false;
			$reason  = $wpdb !== $connection ? 'item_resource_copy_unavailable' : 'item_resource_copy_denied';
		}
		$decision                              = self::build_item_decision( $item, $allowed, $actor, 'resource.copy', 'download', '', $reason );
		$decision['authority']                 = 'canonical_policy_service.item_resource_copy';
		$decision['factors']['content_access'] = 'private';
		return $decision;
	}

	/**
	 * Require an exact public row before linking it into an LMS resource.
	 *
	 * @param mixed $item Item row.
	 * @return bool
	 */
	private static function item_has_linkable_public_structure( $item ) {
		if ( ! is_object( $item ) && ! is_array( $item ) ) {
			return false;
		}
		$id         = self::item_value( $item, 'id', null );
		$status     = self::item_value( $item, 'status', null );
		$visibility = self::item_value( $item, 'visibility', null );
		$unlisted   = self::item_value( $item, 'is_unlisted', null );

		return self::positive_id( $id ) > 0
			&& 'publish' === $status
			&& 'public' === $visibility
			&& in_array( $unlisted, array( 0, '0', false ), true );
	}

	/**
	 * Check the same primary, catalogue-visible type used by item indexing.
	 *
	 * @param int $item_id Canonical positive item ID.
	 * @return array{available:bool,has_public_type:bool}
	 */
	private static function item_has_public_primary_type( $item_id ) {
		global $wpdb;

		$db_manager = Free_Library_Database::instance();
		$terms      = $db_manager->get_table_name( 'terms' );
		$term_rel   = $db_manager->get_table_name( 'term_relationships' );
		// Discovery admission needs the current primary-type flags, including their revocation.
		$has_public_type = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT 1
                FROM %i tr
                INNER JOIN %i t ON t.term_id = tr.term_id
                WHERE tr.item_id = %d
                AND t.taxonomy = 'type'
                AND t.show_in_catalogue = 1
                AND t.is_subsidiary = 0
                LIMIT 1",
				$term_rel,
				$terms,
				$item_id
			)
		);

		return array(
			'available'       => empty( $wpdb->last_error ),
			'has_public_type' => empty( $wpdb->last_error ) && ! empty( $has_public_type ),
		);
	}

	/**
	 * Return the parity-preserving legacy content-read decision for an item.
	 *
	 * @param object|array<string,mixed> $item Item record or response-shaped item.
	 * @param string                     $share_token Optional legacy share credential.
	 * @param mixed                      $principal_id Optional explicit native nonnegative principal; null preserves the current user.
	 * @return array<string,mixed>
	 */
	public static function decide_item_content_read( $item, $share_token = '', $principal_id = null ) {
		if ( null === $principal_id ) {
			$allowed      = self::evaluate_legacy_item_access( $item, 'download', $share_token );
			$principal_id = (int) get_current_user_id();
		} else {
			try {
				$allowed = self::evaluate_legacy_item_access( $item, 'download', $share_token, $principal_id );
			} catch ( Throwable $error ) {
				$allowed = false;
			}
			$principal_id = is_int( $principal_id ) && $principal_id >= 0 ? $principal_id : 0;
		}

		return self::build_item_decision(
			$item,
			$allowed,
			$principal_id,
			'content.read',
			'download',
			$share_token,
			$allowed ? 'legacy_item_content_read_allowed' : 'legacy_item_content_read_denied'
		);
	}

	/**
	 * Return the parity-preserving legacy content-download decision for an item.
	 *
	 * @param object|array<string,mixed> $item Item record or response-shaped item.
	 * @param string                     $share_token Optional legacy share credential.
	 * @param mixed                      $principal_id Optional explicit native nonnegative principal; null preserves the current user.
	 * @return array<string,mixed>
	 */
	public static function decide_item_content_download( $item, $share_token = '', $principal_id = null ) {
		if ( null === $principal_id ) {
			$allowed      = self::evaluate_legacy_item_access( $item, 'download', $share_token );
			$principal_id = (int) get_current_user_id();
		} else {
			try {
				$allowed = self::evaluate_legacy_item_access( $item, 'download', $share_token, $principal_id );
			} catch ( Throwable $error ) {
				$allowed = false;
			}
			$principal_id = is_int( $principal_id ) && $principal_id >= 0 ? $principal_id : 0;
		}

		return self::build_item_decision(
			$item,
			$allowed,
			$principal_id,
			'content.download',
			'download',
			$share_token,
			$allowed ? 'legacy_item_content_download_allowed' : 'legacy_item_content_download_denied'
		);
	}

	/**
	 * Capture only current bearer provenance after canonical authorization.
	 *
	 * @param object|array<string,mixed> $item Current canonical item.
	 * @param mixed                      $share_token Presented credential, never returned.
	 * @return array<string,mixed>|null Exact redacted provenance or unavailable.
	 */
	public static function media_capability_context( $item, $share_token = '' ): ?array {
		try {
			$principal  = array( 'kind' => 'principal' );
			$projection = Free_Library_LMS_Projection_Classifier::classify( $item );
			if ( in_array( $projection['kind'], array( 'owned', 'ambiguous' ), true ) ) {
				return $principal;
			}
			$token = is_string( $share_token ) || is_numeric( $share_token ) ? (string) $share_token : '';
			if ( '' === $token ) {
				return $principal;
			}
			if ( Free_Library_Share_Link_Token::is_link( $token ) ) {
				$available = true;
				$links     = self::share_links();
				$link      = $links->link( $token, $available );
				if ( $available && null !== $link && $links->opens_item( (object) (array) $item, $token, $available ) ) {
					$revision = self::media_share_revision( 'link', (int) $link->id, (string) $link->token_hash );
					return null === $revision ? null : array(
						'kind'     => 'share_link',
						'link_id'  => (int) $link->id,
						'revision' => $revision,
					);
				}
				return $available ? $principal : null;
			}
			$item_id = self::positive_id( self::item_value( $item, 'id', 0 ) );
			$stored  = self::item_value( $item, 'sharing_token', '' );
			if ( 'private' === self::item_value( $item, 'visibility', 'public' ) && ! empty( $token ) && is_string( $stored ) && ! empty( $stored ) && hash_equals( $stored, $token ) ) {
				$revision = $item_id > 0 ? self::media_share_revision( 'item', $item_id, $stored ) : null;
				return null === $revision ? null : array(
					'kind'     => 'item_link',
					'revision' => $revision,
				);
			}
			$rows = self::read_media_collection_rows( $item, 0, $token );
			if ( false === $rows ) {
				return null;
			}
			if ( array() === $rows || ! hash_equals( $rows[0]['sharing_token'], $token ) ) {
				return $principal;
			}
			$revision = self::media_share_revision( 'collection', $rows[0]['id'], $rows[0]['sharing_token'] );
			return null === $revision ? null : array(
				'kind'          => 'collection_link',
				'collection_id' => $rows[0]['id'],
				'revision'      => $revision,
			);
		} catch ( Throwable $error ) {
			return null;
		}
	}

	/**
	 * Whether the item's publication state admits this principal at this gate.
	 *
	 * A published item passes for every principal, leaving the ordinary
	 * policy decision to decide access. An unpublished item passes only for
	 * an existing, membership-approved principal who may edit the item;
	 * LMS owned and ambiguous projections never pass. Any exception denies.
	 *
	 * @param object|array<string,mixed> $item Current canonical item.
	 * @param int                        $principal_id Exact principal to admit.
	 * @return bool
	 */
	public static function allows_publication_state( $item, int $principal_id ): bool {
		try {
			return 'publish' === (string) self::item_value( $item, 'status', '' ) || self::may_see_unpublished( $item, $principal_id );
		} catch ( Throwable $error ) {
			return false;
		}
	}

	/**
	 * Whether the state of one file of an item admits this principal.
	 *
	 * A file that is ready passes and the ordinary policy decides. An edition that
	 * nobody has published yet (ADR-0209) is there only for those who would also
	 * see the item before it is published. Files in any other state, rows read
	 * without their state, and exceptions are refused.
	 *
	 * @param object|array<string,mixed> $version      Current version row, with its readiness_status.
	 * @param object|array<string,mixed> $item         Current canonical item.
	 * @param int                        $principal_id Exact principal to admit.
	 * @return bool
	 */
	public static function allows_version_state( $version, $item, int $principal_id ): bool {
		try {
			$state = self::item_value( $version, 'readiness_status', '' );
			return 'ready' === $state || ( Free_Library_Derived_Editions::WAITING === $state && self::may_see_unpublished( $item, $principal_id ) );
		} catch ( Throwable $error ) {
			return false;
		}
	}

	/**
	 * Whether this principal is an approved member who may edit the item.
	 *
	 * @param object|array<string,mixed> $item         Current canonical item.
	 * @param int                        $principal_id Exact principal.
	 * @return bool
	 */
	private static function may_see_unpublished( $item, int $principal_id ): bool {
		if ( $principal_id <= 0 ) {
			return false;
		}
		$projection = Free_Library_LMS_Projection_Classifier::classify( $item );
		if ( in_array( $projection['kind'], array( 'owned', 'ambiguous' ), true ) ) {
			return false;
		}
		$user = function_exists( 'get_userdata' ) ? get_userdata( $principal_id ) : false;
		return is_object( $user ) && self::positive_id( self::item_value( $user, 'ID', null ) ) === $principal_id
			&& Free_Library_Membership_Adapter::is_approved_principal( $principal_id )
			&& function_exists( 'free_library_user_can_edit_item' )
			&& true === free_library_user_can_edit_item( $item, array(), $principal_id );
	}

	/**
	 * Reprove a signed principal or live bearer against current canonical policy.
	 *
	 * @param object|array<string,mixed> $item Current canonical item.
	 * @param mixed                      $action Exact signed media action.
	 * @param mixed                      $principal_id Signed native nonnegative issuing principal.
	 * @param mixed                      $context Redacted signed provenance.
	 * @return array<string,mixed> Canonical redacted decision.
	 */
	public static function decide_media_capability( $item, $action, $principal_id, $context ): array {
		$operation = match ( $action ) {
			'cover' => 'metadata.view',
			'reader' => 'content.read',
			'download' => 'content.download',
			default => 'unknown',
		};
		$legacy_type = 'cover' === $action ? 'view' : 'download';
		try {
			if ( ! is_int( $principal_id ) || $principal_id < 0 || 'unknown' === $operation || ! is_array( $context ) || ! isset( $context['kind'] ) || ! is_string( $context['kind'] ) ) {
				return self::denied_media_capability( $item, $principal_id, $operation, $legacy_type );
			}
			$token              = '';
			$selected_principal = $principal_id;
			if ( 'principal' === $context['kind'] ) {
				if ( array( 'kind' ) !== array_keys( $context ) ) {
					return self::denied_media_capability( $item, $principal_id, $operation, $legacy_type );
				}
			} elseif ( 'share_link' === $context['kind'] ) {
				$keys = array( 'kind', 'link_id', 'revision' );
				if ( count( $keys ) !== count( $context ) || array_diff( $keys, array_keys( $context ) ) || ! is_int( $context['link_id'] ) || ! is_string( $context['revision'] ) ) {
					return self::denied_media_capability( $item, $principal_id, $operation, $legacy_type );
				}
				// The link is read anew: ending it ends every address signed for it.
				$available = true;
				$links     = self::share_links();
				$link      = $links->by_id( $context['link_id'], $available );
				$revision  = null === $link ? null : self::media_share_revision( 'link', (int) $link->id, (string) $link->token_hash );
				$token     = new Free_Library_Share_Link_Grant( $context['link_id'] );
				if ( null === $revision || ! hash_equals( $revision, $context['revision'] ) || ! $links->opens_item( (object) (array) $item, $token, $available ) ) {
					return self::denied_media_capability( $item, $principal_id, $operation, $legacy_type );
				}
				$selected_principal = 0;
			} else {
				$keys = 'item_link' === $context['kind'] ? array( 'kind', 'revision' ) : array( 'kind', 'collection_id', 'revision' );
				if ( ! in_array( $context['kind'], array( 'item_link', 'collection_link' ), true ) || count( $keys ) !== count( $context ) || array_diff( $keys, array_keys( $context ) ) || ! is_string( $context['revision'] ?? null ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $context['revision'] ) ) {
					return self::denied_media_capability( $item, $principal_id, $operation, $legacy_type );
				}
				$projection = Free_Library_LMS_Projection_Classifier::classify( $item );
				if ( in_array( $projection['kind'], array( 'owned', 'ambiguous' ), true ) ) {
					return self::denied_media_capability( $item, $principal_id, $operation, $legacy_type );
				}
				if ( 'item_link' === $context['kind'] ) {
					$item_id = self::positive_id( self::item_value( $item, 'id', 0 ) );
					$token   = self::item_value( $item, 'sharing_token', '' );
					if ( 'private' !== self::item_value( $item, 'visibility', 'public' ) || $item_id <= 0 || ! is_string( $token ) || empty( $token ) ) {
						return self::denied_media_capability( $item, $principal_id, $operation, $legacy_type );
					}
					$revision = self::media_share_revision( 'item', $item_id, $token );
				} else {
					if ( ! is_int( $context['collection_id'] ) || $context['collection_id'] <= 0 ) {
						return self::denied_media_capability( $item, $principal_id, $operation, $legacy_type );
					}
					$rows = self::read_media_collection_rows( $item, $context['collection_id'] );
					if ( false === $rows || 1 !== count( $rows ) || $rows[0]['id'] !== $context['collection_id'] ) {
						return self::denied_media_capability( $item, $principal_id, $operation, $legacy_type );
					}
					$token    = $rows[0]['sharing_token'];
					$revision = self::media_share_revision( 'collection', $context['collection_id'], $token );
				}
				if ( null === $revision || ! hash_equals( $revision, $context['revision'] ) ) {
					return self::denied_media_capability( $item, $principal_id, $operation, $legacy_type );
				}
				$selected_principal = 0;
			}
			if ( in_array( $action, array( 'reader', 'download' ), true ) && ! self::allows_publication_state( $item, $principal_id ) ) {
				return self::denied_media_capability( $item, $principal_id, $operation, $legacy_type );
			}
			return match ( $action ) {
				'cover' => self::decide_item_metadata_view( $item, $token, $selected_principal ),
				'reader' => self::decide_item_content_read( $item, $token, $selected_principal ),
				'download' => self::decide_item_content_download( $item, $token, $selected_principal ),
			};
		} catch ( Throwable $error ) {
			return self::denied_media_capability( $item, $principal_id, $operation, $legacy_type );
		}
	}

	/**
	 * Build the existing finite media denial without exposing a provider error.
	 *
	 * @param object|array<string,mixed> $item Current canonical item.
	 * @param mixed                      $principal_id Signed principal candidate.
	 * @param string                     $operation Fixed media policy operation or unknown.
	 * @param string                     $legacy_type Existing view/download mapping.
	 * @return array<string,mixed>
	 */
	private static function denied_media_capability( $item, $principal_id, string $operation, string $legacy_type ): array {
		try {
			return self::build_item_decision( $item, false, is_int( $principal_id ) && $principal_id >= 0 ? $principal_id : 0, $operation, $legacy_type, '', 'media_capability_context_invalid' );
		} catch ( Throwable $redaction_error ) {
			return self::build_item_decision( array(), false, 0, $operation, $legacy_type, '', 'media_capability_context_invalid' );
		}
	}

	/**
	 * Bind a link revision to its exact live stored token without retaining it.
	 *
	 * @param 'item'|'collection'|'link' $kind Fixed link domain.
	 * @param int                 $id Canonical link entity.
	 * @param string              $token Exact stored secret, or a share link's token hash.
	 * @return string|null
	 */
	private static function media_share_revision( string $kind, int $id, string $token ): ?string {
		$salt = function_exists( 'wp_salt' ) ? wp_salt( 'secure_auth' ) : ( defined( 'AUTH_SALT' ) ? AUTH_SALT : '' );
		// Preserve the native JSON bytes and failure behavior of existing signed revisions.
		$json = json_encode( array( $kind, $id, $token ) );
		if ( ! is_string( $salt ) || '' === $salt || ! is_string( $json ) ) {
			return null;
		}
		$key = hash( 'sha256', 'free-library-media-share-context|' . $salt, true );
		return hash_hmac( 'sha256', $json, $key );
	}

	/**
	 * Read exact current collection provenance under the existing narrow rules.
	 *
	 * @param object|array<string,mixed> $item Current item.
	 * @param int                        $collection_id Exact existing collection, or zero for token lookup.
	 * @param string                     $token Normalized presented token, including inherited string zero.
	 * @return list<array{id:int,sharing_token:string}>|false
	 */
	private static function read_media_collection_rows( $item, int $collection_id = 0, string $token = '' ): array|false {
		if ( 'private' !== (string) self::item_value( $item, 'visibility', 'public' ) || 'publish' !== (string) self::item_value( $item, 'status', 'publish' ) || (int) self::item_value( $item, 'parent_id', 0 ) > 0 ) {
			return array();
		}
		$item_id   = self::positive_id( self::item_value( $item, 'id', 0 ) );
		$author_id = self::positive_id( self::item_value( $item, 'author_id', 0 ) );
		if ( $item_id <= 0 || $author_id <= 0 || ( 0 === $collection_id && '' === $token ) ) {
			return array();
		}
		return self::read_item_access_rows( $collection_id > 0 ? 'collection_id' : 'collection_token', $item_id, $author_id, $collection_id, $token );
	}

	/**
	 * Build the stable redacted item policy envelope shared by metadata,
	 * discovery, content-read, and content-download compatibility boundaries.
	 *
	 * @param object|array<string,mixed> $item Item record or response-shaped item.
	 * @param bool                       $allowed Legacy authority result.
	 * @param int                        $principal_id Principal identifier.
	 * @param string                     $operation Policy operation.
	 * @param string                     $legacy_access_type Legacy helper operation.
	 * @param mixed                      $share_token Optional legacy credential.
	 * @param string                     $reason_code Redacted result reason.
	 * @return array<string,mixed>
	 */
	private static function build_item_decision( $item, $allowed, $principal_id, $operation, $legacy_access_type, $share_token, $reason_code ) {
		$projection_kind = 'ambiguous';
		if ( class_exists( 'Free_Library_LMS_Projection_Classifier', false ) ) {
			$projection = Free_Library_LMS_Projection_Classifier::classify( $item );
			$candidate  = $projection['kind'];
			if ( in_array( $candidate, array( 'standalone', 'linked', 'owned', 'ambiguous' ), true ) ) {
				$projection_kind = $candidate;
			}
		}

		$credential_present = self::credential_present( $share_token );
		$visibility         = self::normalize_enum(
			self::item_value( $item, 'visibility', 'unknown' ),
			array( 'public', 'private' ),
			'unknown'
		);
		$access_level       = self::normalize_enum(
			self::item_value( $item, 'access_level', 'default' ),
			array( 'default', 'public', 'public_view_private_access', 'members_only' ),
			'unknown'
		);

		return array(
			'schema_version' => 1,
			'allowed'        => $allowed,
			'operation'      => $operation,
			'subject'        => array(
				'kind' => 'item',
				'id'   => self::positive_id( self::item_value( $item, 'id', 0 ) ),
			),
			'principal'      => array(
				'kind' => $principal_id > 0 ? 'wp_user' : 'anonymous',
			),
			'factors'        => array(
				'legacy_access_type' => $legacy_access_type,
				'projection_kind'    => $projection_kind,
				'visibility'         => $visibility,
				'access_level'       => $access_level,
				'credential_present' => $credential_present,
			),
			'reason'         => array(
				'code' => $reason_code,
			),
			'credential'     => array(
				'kind'    => $credential_present ? 'share_token' : 'none',
				'present' => $credential_present,
			),
			'cache'          => array(
				'scope' => 'none',
			),
			'authority'      => 'canonical_policy_service.item_access',
		);
	}

	/**
	 * Build the stable redacted collection metadata-view envelope.
	 *
	 * @param object|array<string,mixed> $collection Collection record.
	 * @param bool                       $allowed Legacy authority result.
	 * @param int                        $principal_id Principal identifier.
	 * @param mixed                      $share_token Optional legacy credential.
	 * @param string                     $reason_code Stable redacted reason.
	 * @return array<string,mixed>
	 */
	private static function build_collection_decision( $collection, $allowed, $principal_id, $share_token, $reason_code ) {
		$visibility         = self::normalize_enum(
			self::item_value( $collection, 'visibility', 'unknown' ),
			array( 'public', 'private' ),
			'unknown'
		);
		$credential_present = self::legacy_collection_credential_present( $share_token );

		return array(
			'schema_version' => 1,
			'allowed'        => (bool) $allowed,
			'operation'      => 'metadata.view',
			'subject'        => array(
				'kind' => 'collection',
				'id'   => self::positive_id( self::item_value( $collection, 'id', 0 ) ),
			),
			'principal'      => array(
				'kind' => $principal_id > 0 ? 'wp_user' : 'anonymous',
			),
			'factors'        => array(
				'legacy_access_type' => 'view',
				'projection_kind'    => 'standalone',
				'visibility'         => $visibility,
				'access_level'       => 'default',
				'credential_present' => $credential_present,
			),
			'reason'         => array(
				'code' => $reason_code,
			),
			'credential'     => array(
				'kind'    => $credential_present ? 'share_token' : 'none',
				'present' => $credential_present,
			),
			'cache'          => array(
				'scope' => 'none',
			),
			'authority'      => 'canonical_policy_service.collection_access',
		);
	}

	/**
	 * Build the redacted, credential-free envelope for anonymous indexability.
	 *
	 * @param object|array<string,mixed> $item Item record.
	 * @param bool                       $allowed Indexability result.
	 * @param string                     $projection_kind Classified projection.
	 * @param string                     $reason_code Stable index reason.
	 * @return array<string,mixed>
	 */
	private static function build_item_index_decision( $item, $allowed, $projection_kind, $reason_code ) {
		$visibility   = self::normalize_enum(
			self::item_value( $item, 'visibility', 'unknown' ),
			array( 'public', 'private' ),
			'unknown'
		);
		$access_level = self::normalize_enum(
			self::item_value( $item, 'access_level', 'default' ),
			array( 'default', 'public', 'public_view_private_access', 'members_only' ),
			'unknown'
		);

		return array(
			'schema_version' => 1,
			'allowed'        => (bool) $allowed,
			'operation'      => 'index',
			'subject'        => array(
				'kind' => 'item',
				'id'   => self::positive_id( self::item_value( $item, 'id', 0 ) ),
			),
			'principal'      => array(
				'kind' => 'anonymous',
			),
			'factors'        => array(
				'legacy_access_type' => 'index',
				'projection_kind'    => $projection_kind,
				'visibility'         => $visibility,
				'access_level'       => $access_level,
				'credential_present' => false,
			),
			'reason'         => array(
				'code' => $reason_code,
			),
			'credential'     => array(
				'kind'    => 'none',
				'present' => false,
			),
			'cache'          => array(
				'scope' => 'none',
			),
			'authority'      => 'canonical_policy_service.item_index',
		);
	}

	/**
	 * Build the redacted envelope for one current-principal resource-link decision.
	 *
	 * @param object|array<string,mixed> $item Item record.
	 * @param bool                       $allowed Link admission result.
	 * @param string                     $projection_kind Classified projection.
	 * @param string                     $content_access Public or member-only content classification.
	 * @param string                     $reason_code Stable redacted result reason.
	 * @return array<string,mixed>
	 */
	private static function build_item_resource_link_decision( $item, $allowed, $projection_kind, $content_access, $reason_code ) {
		try {
			$principal_id = (int) get_current_user_id();
		} catch ( Throwable $error ) {
			$principal_id = 0;
			$allowed      = false;
			$reason_code  = 'item_resource_link_unavailable';
		}
		$visibility   = self::normalize_enum(
			self::item_value( $item, 'visibility', 'unknown' ),
			array( 'public', 'private' ),
			'unknown'
		);
		$access_level = self::normalize_enum(
			self::item_value( $item, 'access_level', 'default' ),
			array( 'default', 'public', 'public_view_private_access', 'members_only' ),
			'unknown'
		);
		if ( ! in_array( $content_access, array( 'public', 'members_only' ), true ) ) {
			$content_access = 'unknown';
			$allowed        = false;
		}

		return array(
			'schema_version' => 1,
			'allowed'        => (bool) $allowed,
			'operation'      => 'resource.link',
			'subject'        => array(
				'kind' => 'item',
				'id'   => self::positive_id( self::item_value( $item, 'id', 0 ) ),
			),
			'principal'      => array(
				'kind' => $principal_id > 0 ? 'wp_user' : 'anonymous',
			),
			'factors'        => array(
				'legacy_access_type' => 'resource_link',
				'projection_kind'    => $projection_kind,
				'visibility'         => $visibility,
				'access_level'       => $access_level,
				'content_access'     => $content_access,
				'credential_present' => false,
			),
			'reason'         => array(
				'code' => $reason_code,
			),
			'credential'     => array(
				'kind'    => 'none',
				'present' => false,
			),
			'cache'          => array(
				'scope' => 'none',
			),
			'authority'      => 'canonical_policy_service.item_resource_link',
		);
	}

	/**
	 * Preserve the historical helper entry point while the caller migration is
	 * incremental. This bridge is intentionally uninstrumented: the evaluator
	 * owns the legacy order and all host integration calls.
	 *
	 * @param mixed  $item Item record.
	 * @param string $type Access operation.
	 * @param string $share_token Optional legacy share credential.
	 * @return bool
	 */
	public static function allows_legacy_item_access( $item, $type = 'view', $share_token = '' ) {
		return self::evaluate_legacy_item_access( $item, $type, $share_token );
	}

	/**
	 * Evaluate the complete historical item-access rule in its original order.
	 *
	 * @param mixed  $item Item record.
	 * @param string $type Access operation.
	 * @param string $share_token Optional legacy share credential.
	 * @param mixed  $principal_id Optional explicit principal; null preserves implicit behavior.
	 * @param bool   $available Whether required native and external item-policy evidence is available.
	 * @return bool
	 */
	private static function evaluate_legacy_item_access( $item, $type = 'view', $share_token = '', $principal_id = null, bool &$available = true ) {
		$available = true;
		$item_obj  = is_array( $item ) ? (object) $item : $item;
		if ( ! is_object( $item_obj ) ) {
			return false;
		}

		if ( null !== $principal_id && ( ! is_int( $principal_id ) || $principal_id < 0 ) ) {
			return false;
		}

		$projection = Free_Library_LMS_Projection_Classifier::classify( $item_obj );
		if ( 'owned' === $projection['kind'] ) {
			$decision = Free_Library_LMS_Adapter::authorize_projection(
				$projection['course_id'],
				( 'download' === $type || 'attachment' === $projection['entity_type'] )
					? 'content'
					: 'overview',
				$principal_id
			);

			$available = 'unavailable' !== $decision['decision'];
			return 'allow' === $decision['decision'];
		}
		if ( 'ambiguous' === $projection['kind'] ) {
			return false;
		}

		// Library roles may inspect and manage Library-owned records, but never
		// supersede the LMS for a projection it owns. The classifier is
		// deliberately evaluated before this shortcut so an approved WordPress
		// editor cannot turn a gateway deny/unready decision into binary access.
		$explicit_member = false;
		if ( null !== $principal_id && $principal_id > 0 ) {
			$user            = function_exists( 'get_userdata' ) ? get_userdata( $principal_id ) : false;
			$explicit_member = is_object( $user ) && self::positive_id( self::item_value( $user, 'ID', null ) ) === $principal_id
				&& Free_Library_Membership_Adapter::is_approved_principal( $principal_id );
		}
		$editor = null === $principal_id ? self::legacy_editor_or_admin()
			: ( $explicit_member && ( user_can( $principal_id, 'edit_others_posts' ) || user_can( $principal_id, 'manage_options' ) ) );
		// Not even they see what somebody keeps for themselves, unless it was lent to them (ADR-0226).
		if ( $editor && ! Free_Library_Own_Works::is_anothers( $item_obj, $principal_id ) ) {
			return true;
		}

		// A share link lends the one item it names, whatever its visibility and
		// the library's settings; the links decide which item that is. A link
		// token means nothing to anything below.
		if ( Free_Library_Share_Link_Token::is_credential( $share_token ) ) {
			if ( in_array( $type, array( 'view', 'download' ), true ) && self::share_links()->opens_item( $item_obj, $share_token, $available ) ) {
				return true;
			}
			if ( ! $available ) {
				return false;
			}
			$share_token = '';
		}

		$access_level = $item_obj->access_level ?? 'default';
		$visibility   = $item_obj->visibility ?? 'public';
		$item_token   = $item_obj->sharing_token ?? '';
		$author_id    = (int) ( $item_obj->author_id ?? 0 );

		$is_logged_in    = null === $principal_id ? self::legacy_current_user_has_member_access() : $explicit_member;
		$current_user_id = null === $principal_id ? get_current_user_id() : $principal_id;

		// 1. Check Private Visibility First.
		if ( 'private' === $visibility ) {
			$is_authorized = false;
			if ( $is_logged_in && $current_user_id === $author_id ) {
				$is_authorized = true;
			} elseif ( ! empty( $share_token ) && ! empty( $item_token ) && hash_equals( (string) $item_token, (string) $share_token ) ) {
				$is_authorized = true;
			} elseif ( $is_logged_in ) {
				$grant_rows = self::read_item_access_rows( 'item_grant', self::positive_id( $item_obj->id ?? 0 ), 0, $current_user_id );
				if ( false === $grant_rows ) {
					$available = false;
					return false;
				}
				if ( ! empty( $grant_rows ) ) {
					$is_authorized = true;
				}
			}

			if ( ! $is_authorized && function_exists( 'groups_is_user_member' ) && $is_logged_in ) {
				$group_rows = self::read_item_access_rows( 'groups', self::positive_id( $item_obj->id ?? 0 ) );
				if ( false === $group_rows ) {
					$available = false;
					return false;
				}
				$group_ids = array_column( $group_rows, 'bp_group_id' );

				foreach ( $group_ids as $gid ) {
					$gid = (int) $gid;
					if ( Free_Library_Group_Adapter::user_can_view_group_item_read( $current_user_id, $gid ) ) {
						$is_authorized = true;
						break;
					}
				}
			}

			// Collection-share inheritance is intentionally narrow: only a
			// top-level private item directly held by a private,
			// non-group-bound collection owned by the same author may
			// inherit access, either through the collection secret link or
			// through a live named grant to a logged-in recipient. LMS
			// projections never reach these helpers.
			$collection_token_authorized = false;
			if ( ! $is_authorized ) {
				if ( self::collection_share_token_allows_item( $item_obj, $share_token, $available ) ) {
					$is_authorized               = true;
					$collection_token_authorized = true;
				} elseif ( ! $available ) {
					return false;
				} elseif ( self::collection_share_grant_allows_item( $item_obj, $current_user_id, $is_logged_in, $available ) ) {
					$is_authorized = true;
				} elseif ( $available && $is_logged_in ) {
					$is_authorized = Free_Library_Own_Works::lends( self::positive_id( $item_obj->id ?? 0 ), (int) $current_user_id, $available );
				}
			}

			if ( ! $available || ! $is_authorized ) {
				return false;
			}

			// If authorized for a private item via token or ownership, bypass global catalogue restrictions.
			if ( 'view' === $type ) {
				return true;
			}
			if ( 'download' === $type && ! empty( $share_token ) && ! empty( $item_token ) && hash_equals( (string) $item_token, (string) $share_token ) ) {
				return true; // Allow download via secret link.
			}
			if ( 'download' === $type && $collection_token_authorized ) {
				return true; // A valid collection secret link downloads like a direct secret link.
			}
		}

		$catalogue_visibility = get_option( 'free_library_catalogue_visibility', 'public' );
		$access_visibility    = get_option( 'free_library_access_visibility', 'public' );

		// Determine effective levels based on item override or global default.
		$effective_catalogue = $catalogue_visibility;
		$effective_access    = $access_visibility;

		if ( 'public' === $access_level ) {
			$effective_catalogue = 'public';
			$effective_access    = 'public';
		} elseif ( 'public_view_private_access' === $access_level ) {
			$effective_catalogue = 'public';
			$effective_access    = 'members_only';
		} elseif ( 'members_only' === $access_level ) {
			$effective_catalogue = 'members_only';
			$effective_access    = 'members_only';
		}

		// Now check permissions based on the requested access type ('view' or 'download').
		// What needs an account is also limited to the reach of that account (ADR-0220).
		if ( 'view' === $type ) {
			if ( 'public' === $effective_catalogue ) {
				return true;
			}
			if ( 'members_only' === $effective_catalogue ) {
				return $is_logged_in && ( 'private' === $visibility || Free_Library_Account_Reach::opens( self::positive_id( $item_obj->id ?? 0 ), $current_user_id, $available ) );
			}
		} elseif ( 'download' === $type ) {
			// First, check if they can even view the item.
			if ( 'members_only' === $effective_catalogue && ! $is_logged_in ) {
				return false;
			}

			// Then, check download-specific permissions.
			if ( 'public' === $effective_access && 'members_only' !== $effective_catalogue ) {
				return true;
			}
			if ( in_array( $effective_access, array( 'public', 'members_only' ), true ) ) {
				return $is_logged_in && ( 'private' === $visibility || Free_Library_Account_Reach::opens( self::positive_id( $item_obj->id ?? 0 ), $current_user_id, $available ) );
			}
		}

		return false;
	}
	/** The share links of this request, loaded only when a link token is presented. */
	private static function share_links(): Free_Library_Share_Links {
		if ( ! class_exists( 'Free_Library_Share_Links', false ) ) {
			require_once dirname( __DIR__ ) . '/services/class-free-library-share-links.php';
		}
		return Free_Library_Share_Links::instance();
	}

	/**
	 * Authorize a private item through a collection secret link.
	 *
	 * Direct membership only: the item must be held directly by a private,
	 * non-group-bound collection owned by the same author. The stored token
	 * is fetched and compared with hash_equals in PHP, exactly like direct
	 * item secret links, because SQL string comparison follows the table
	 * collation. Rotation, membership removal, visibility changes, and
	 * group attachment deny on the next evaluation.
	 *
	 * @param object $item_obj Item record.
	 * @param mixed  $share_token Presented bearer credential.
	 * @param bool   $available Whether required native item-policy evidence is available.
	 * @return bool
	 */
	private static function collection_share_token_allows_item( $item_obj, $share_token, bool &$available = true ) {
		if ( 'private' !== (string) ( $item_obj->visibility ?? 'public' )
			|| 'publish' !== (string) ( $item_obj->status ?? 'publish' ) ) {
			return false;
		}
		if ( (int) ( $item_obj->parent_id ?? 0 ) > 0 ) {
			return false;
		}
		$item_id   = (int) ( $item_obj->id ?? 0 );
		$author_id = (int) ( $item_obj->author_id ?? 0 );
		if ( $item_id <= 0 || $author_id <= 0 ) {
			return false;
		}
		$presented_token = '';
		if ( is_string( $share_token ) || is_numeric( $share_token ) ) {
			$presented_token = (string) $share_token;
		}
		if ( '' === $presented_token ) {
			return false;
		}

		$rows = self::read_item_access_rows( 'collection_token', $item_id, $author_id, 0, $presented_token );
		if ( false === $rows ) {
			$available = false;
			return false;
		}
		return 1 === count( $rows ) && hash_equals( $rows[0]['sharing_token'], $presented_token );
	}

	/**
	 * Authorize a private item through a named collection grant.
	 *
	 * Direct membership only: the logged-in recipient must hold a live
	 * grant on a private, non-group-bound collection owned by the same
	 * author that directly holds the item. A removed grant, lost
	 * membership, visibility change, or group attachment denies on the
	 * next evaluation. Grants never bypass the ordinary global rules.
	 *
	 * @param object $item_obj Item record.
	 * @param int    $current_user_id Current principal identifier.
	 * @param bool   $is_logged_in Whether the principal holds member access.
	 * @param bool   $available Whether required native item-policy evidence is available.
	 * @return bool
	 */
	private static function collection_share_grant_allows_item( $item_obj, $current_user_id, $is_logged_in, bool &$available = true ) {
		if ( 'private' !== (string) ( $item_obj->visibility ?? 'public' )
			|| 'publish' !== (string) ( $item_obj->status ?? 'publish' ) ) {
			return false;
		}
		if ( (int) ( $item_obj->parent_id ?? 0 ) > 0 ) {
			return false;
		}
		$item_id   = (int) ( $item_obj->id ?? 0 );
		$author_id = (int) ( $item_obj->author_id ?? 0 );
		if ( $item_id <= 0 || $author_id <= 0 ) {
			return false;
		}
		if ( ! $is_logged_in || $current_user_id <= 0 ) {
			return false;
		}

		$rows = self::read_item_access_rows( 'collection_grant', $item_id, $author_id, $current_user_id );
		if ( false === $rows ) {
			$available = false;
			return false;
		}
		return ! empty( $rows );
	}

	/**
	 * Admit only fresh acknowledged native SELECT rows for item-access families.
	 *
	 * No cache or native physical-session guarantee belongs to this boundary.
	 *
	 * @param 'item_grant'|'groups'|'collection_token'|'collection_grant'|'collection_id' $kind Fixed required read.
	 * @param int                                                                         $item_id Canonical target item.
	 * @param int                                                                         $author_id Existing matching collection owner.
	 * @param int                                                                         $principal_or_collection_id Explicit recipient or exact collection.
	 * @param string                                                                      $share_token Normalized presented collection secret.
	 * @return list<array<string,int|string>>|false Copied consumed fields only.
	 */
	private static function read_item_access_rows( string $kind, int $item_id, int $author_id = 0, int $principal_or_collection_id = 0, string $share_token = '' ): array|false {
		global $wpdb;
		$owner    = $wpdb;
		$previous = null;
		$result   = false;
		try {
			if ( $item_id <= 0 || ! is_object( $owner ) ) {
				return false;
			}
			$previous = $owner->suppress_errors( true );
			if ( ! is_bool( $previous ) || ( $GLOBALS['wpdb'] ?? null ) !== $owner ) {
				return false;
			}
			$db                = Free_Library_Database::instance();
			$grants            = $db->get_table_name( 'shared_access' );
			$collections       = $db->get_table_name( 'collections' );
			$relationships     = $db->get_table_name( 'collection_relationships' );
			$owner->last_error = '';
			$sql               = match ( $kind ) {
				'item_grant' => $owner->prepare( "SELECT 1 AS can_access FROM %i WHERE entity_type = 'item' AND entity_id = %d AND user_id = %d LIMIT 1", $grants, $item_id, $principal_or_collection_id ),
				'groups' => $owner->prepare( 'SELECT DISTINCT c.bp_group_id FROM %i c JOIN %i cr ON c.id = cr.collection_id WHERE cr.item_id = %d AND c.bp_group_id > 0', $collections, $relationships, $item_id ),
				'collection_token' => $owner->prepare( "SELECT c.id, c.sharing_token FROM %i c JOIN %i cr ON cr.collection_id = c.id WHERE cr.item_id = %d AND c.sharing_token = %s AND c.visibility = 'private' AND c.bp_group_id = 0 AND c.author_id = %d LIMIT 1", $collections, $relationships, $item_id, $share_token, $author_id ),
				'collection_id' => $owner->prepare( "SELECT c.id, c.sharing_token FROM %i c JOIN %i cr ON cr.collection_id = c.id WHERE cr.item_id = %d AND c.id = %d AND c.visibility = 'private' AND c.bp_group_id = 0 AND c.author_id = %d LIMIT 1", $collections, $relationships, $item_id, $principal_or_collection_id, $author_id ),
				'collection_grant' => $owner->prepare( "SELECT 1 AS can_access FROM %i sa JOIN %i c ON c.id = sa.entity_id JOIN %i cr ON cr.collection_id = c.id WHERE sa.entity_type = 'collection' AND sa.user_id = %d AND cr.item_id = %d AND c.visibility = 'private' AND c.bp_group_id = 0 AND c.author_id = %d LIMIT 1", $grants, $collections, $relationships, $principal_or_collection_id, $item_id, $author_id ),
			};
			if ( ! is_string( $sql ) || '' === trim( $sql ) || ! self::item_access_diagnostic( $owner ) ) {
				return false;
			}
			$owner->last_error = '';
			$count             = $owner->query( $sql );
			if ( ! is_int( $count ) || $count < 0 || ! self::item_access_diagnostic( $owner ) || ( 'groups' !== $kind && $count > 1 ) ) {
				return false;
			}
			$rows = $owner->last_result;
			if ( ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) !== $count ) {
				return false;
			}
			$normalized = array();
			foreach ( $rows as $row ) {
				if ( ! $row instanceof stdClass || stdClass::class !== get_class( $row ) ) {
					return false;
				}
				$fields = get_object_vars( $row );
				if ( in_array( $kind, array( 'item_grant', 'collection_grant' ), true ) ) {
					if ( array( 'can_access' ) !== array_keys( $fields ) || ! in_array( $fields['can_access'], array( 1, '1' ), true ) ) {
						return false;
					}
					$normalized[] = array( 'can_access' => 1 );
				} elseif ( 'groups' === $kind ) {
					$id = self::positive_id( $fields['bp_group_id'] ?? null );
					if ( array( 'bp_group_id' ) !== array_keys( $fields ) || $id <= 0 ) {
						return false;
					}
					$normalized[] = array( 'bp_group_id' => $id );
				} else {
					$id = self::positive_id( $fields['id'] ?? null );
					if ( 2 !== count( $fields ) || ! array_key_exists( 'sharing_token', $fields ) || $id <= 0 || ! is_string( $fields['sharing_token'] ) || '' === $fields['sharing_token'] ) {
						return false;
					}
					$normalized[] = array(
						'id'            => $id,
						'sharing_token' => $fields['sharing_token'],
					);
				}
			}
			$result = $normalized;
		} catch ( Throwable $error ) {
			$result = false;
		} finally {
			$diagnostic = null;
			try {
				$diagnostic        = is_string( $owner->last_error ) ? $owner->last_error : null;
				$owner->last_error = '';
				if ( is_bool( $previous ) ) {
					$restored = $owner->suppress_errors( $previous );
					if ( ! is_bool( $restored ) || ! self::item_access_diagnostic( $owner ) ) {
						$result = false;
					}
				}
			} catch ( Throwable $error ) {
				$result = false;
			}
			if ( is_string( $diagnostic ) && '' !== $diagnostic ) {
				$owner->last_error = $diagnostic;
			}
		}
		return $result;
	}

	/**
	 * Inspect fresh native diagnostics and the captured item-policy driver.
	 *
	 * @param wpdb $owner Captured original database.
	 * @return bool
	 * @phpstan-impure
	 */
	private static function item_access_diagnostic( $owner ): bool {
		return '' === $owner->last_error && ( $GLOBALS['wpdb'] ?? null ) === $owner;
	}

	/**
	 * Preserve the legacy editor helper when the broad helper module is
	 * available, while keeping direct canonical-method loads self-contained.
	 *
	 * @return bool
	 */
	private static function legacy_editor_or_admin() {
		if ( function_exists( 'free_library_is_editor_or_admin' ) ) {
			return free_library_is_editor_or_admin();
		}

		$user_id = get_current_user_id();
		if ( $user_id > 0 && ! Free_Library_Membership_Adapter::is_approved_principal( $user_id ) ) {
			return false;
		}
		return current_user_can( 'edit_others_posts' ) || current_user_can( 'manage_options' );
	}

	/**
	 * Check an explicit recipient without inheriting the worker's capabilities.
	 *
	 * @param int $principal_id Explicit WordPress account, including anonymous zero.
	 * @return bool
	 */
	private static function explicit_collection_editor( int $principal_id ): bool {
		if ( $principal_id <= 0 ) {
			return false;
		}
		if ( function_exists( 'free_library_is_editor_or_admin' ) ) {
			return free_library_is_editor_or_admin( $principal_id );
		}
		return Free_Library_Membership_Adapter::is_approved_principal( $principal_id )
			&& function_exists( 'user_can' )
			&& ( user_can( $principal_id, 'edit_others_posts' ) || user_can( $principal_id, 'manage_options' ) );
	}

	/**
	 * Preserve the legacy member helper when available, with the same adapter
	 * fallback for direct canonical-method loads.
	 *
	 * @return bool
	 */
	private static function legacy_current_user_has_member_access() {
		if ( function_exists( 'free_library_current_user_has_member_access' ) ) {
			return free_library_current_user_has_member_access();
		}

		return Free_Library_Membership_Adapter::current_user_has_member_access();
	}

	/**
	 * Read one item field without invoking WordPress or touching external state.
	 *
	 * @param object|array<string,mixed> $item Item record or response-shaped item.
	 * @param string                     $key Field name.
	 * @param mixed                      $fallback Redacted fallback value.
	 * @return mixed
	 */
	private static function item_value( $item, $key, $fallback ) {
		if ( is_array( $item ) && array_key_exists( $key, $item ) ) {
			return $item[ $key ];
		}
		if ( is_object( $item ) && isset( $item->{$key} ) ) {
			return $item->{$key};
		}
		return $fallback;
	}

	/**
	 * Normalize a bounded string enum, never preserving arbitrary input.
	 *
	 * @param mixed             $value Candidate value.
	 * @param array<int,string> $allowed Allowed values.
	 * @param string            $fallback Redacted fallback.
	 * @return string
	 */
	private static function normalize_enum( $value, array $allowed, $fallback ) {
		if ( ! is_string( $value ) ) {
			return $fallback;
		}
		$value = strtolower( trim( $value ) );
		return in_array( $value, $allowed, true ) ? $value : $fallback;
	}

	/**
	 * Determine credential presence without retaining the credential itself.
	 *
	 * @param mixed $share_token Candidate credential.
	 * @return bool
	 */
	private static function credential_present( $share_token ) {
		if ( is_string( $share_token ) || is_numeric( $share_token ) ) {
			return '' !== (string) $share_token;
		}
		return ! empty( $share_token );
	}

	/**
	 * Preserve the collection controller's historical `empty()` token rule.
	 *
	 * Unlike item share credentials, the falsey string `0` has never
	 * authorized collection access. Keeping this distinction prevents an
	 * orphaned or manually edited token from becoming a new bearer secret
	 * during the policy extraction.
	 *
	 * @param mixed $share_token Candidate collection credential.
	 * @return bool
	 */
	private static function legacy_collection_credential_present( $share_token ) {
		return ! empty( $share_token );
	}

	/**
	 * Return a positive integer ID or the redacted zero sentinel.
	 *
	 * @param mixed $value Candidate ID.
	 * @return int
	 */
	private static function positive_id( $value ) {
		if ( is_int( $value ) ) {
			return $value > 0 ? $value : 0;
		}
		if ( is_string( $value ) && preg_match( '/^[1-9][0-9]*$/D', $value ) && (string) (int) $value === $value ) {
			return (int) $value;
		}
		return 0;
	}
}
