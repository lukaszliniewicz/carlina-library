<?php
/**
 * Request-local scope for the existing collection-list visibility predicate.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Group_Adapter' ) ) {
	require_once __DIR__ . '/class-free-library-group-adapter.php';
}
require_once __DIR__ . '/class-free-library-account-reach.php';
require_once __DIR__ . '/class-free-library-own-works.php';
if ( ! class_exists( 'Free_Library_Database' ) ) {
	require_once dirname( __DIR__ ) . '/class-free-library-database.php';
}

/**
 * Internal request-local state for collection discovery.
 *
 * @internal
 */
final class Free_Library_Collection_Discovery_State {
	/**
	 * Predicate fragments assembled for the collection-list query.
	 *
	 * @var array<int,string>
	 */
	public $where = array();
	/**
	 * Prepared values corresponding to the assembled predicate fragments.
	 *
	 * @var array<int,mixed>
	 */
	public $query_params = array();

	/**
	 * Whether everything that the condition consists of could be read.
	 *
	 * @var bool
	 */
	public $valid = true;
}

/**
 * Request-local compiler for the historical collection-list visibility rule.
 *
 * The caller still owns collection filters, ordering, pagination, and
 * enrichment. This scope owns only the principal visibility predicate and its
 * prepared values, so it cannot be accidentally reused for collection detail
 * or collection indexing.
 */
final class Free_Library_Collection_Discovery_Scope {
	/**
	 * Request-local state keyed by the scope object.
	 *
	 * @var WeakMap<Free_Library_Collection_Discovery_Scope,Free_Library_Collection_Discovery_State>|null
	 */
	private static $states;

	/** Initialize request-local state for the current visibility scope. */
	public function __construct() {
		if ( ! self::$states instanceof WeakMap ) {
			self::$states = new WeakMap();
		}

		$state                 = new Free_Library_Collection_Discovery_State();
		self::$states[ $this ] = $state;

		$current_user_id = (int) get_current_user_id();
		if ( free_library_is_editor_or_admin() ) {
			if ( Free_Library_Own_Works::are_kept() ) {
				// All but the shelves that others keep private and have not shared (ADR-0226).
				$shared              = Free_Library_Database::instance()->get_table_name( 'shared_access' );
				$state->where[]      = "(c.visibility <> 'private' OR c.bp_group_id > 0 OR c.author_id IN (0, %d) OR EXISTS (SELECT 1 FROM {$shared} sa WHERE sa.entity_type = 'collection' AND sa.entity_id = c.id AND sa.user_id = %d))";
				$state->query_params = array( $current_user_id, $current_user_id );
			}
			return;
		}

		$db_manager          = Free_Library_Database::instance();
		$shared_access_table = $db_manager->get_table_name( 'shared_access' );
		$group_ids           = Free_Library_Group_Adapter::user_group_ids( $current_user_id );

		$owner_sql         = '';
		$grant_sql         = '';
		$visibility_params = array();
		if ( free_library_current_user_has_member_access() ) {
			$reach             = Free_Library_Account_Reach::collections_sql( 'c', $current_user_id );
			$public_sql        = $reach['sql'] ?? "c.visibility = 'public'";
			$visibility_params = $reach['query_params'] ?? array();
			$state->valid      = ! Free_Library_Account_Reach::was_unread();
		} else {
			$public_sql = free_library_open_collections_sql( 'c' );
		}
		if ( $current_user_id > 0 ) {
			$owner_sql           = 'OR c.author_id = %d ';
			$grant_sql           = "OR EXISTS (SELECT 1 FROM {$shared_access_table} sa WHERE sa.entity_type = 'collection' AND sa.entity_id = c.id AND sa.user_id = %d) ";
			$visibility_params[] = $current_user_id;
		}

		$group_sql = '';
		if ( ! empty( $group_ids ) ) {
			$group_placeholders = implode( ',', array_fill( 0, count( $group_ids ), '%d' ) );
			$group_sql          = "OR c.bp_group_id IN ({$group_placeholders})";
		}

		$state->where[] = "({$public_sql} {$owner_sql}{$grant_sql}{$group_sql})";
		if ( $current_user_id > 0 ) {
			// Preserve the legacy list's owner, direct-grant, then group bind
			// ordering. Group_Adapter has already normalized its IDs.
			$visibility_params[] = $current_user_id;
		}
		array_push( $visibility_params, ...$group_ids );
		$state->query_params = $visibility_params;
	}

	/** Whether the condition is complete. A list must not look empty because it is not. */
	public function is_valid(): bool {
		return self::$states[ $this ]->valid;
	}

	/** Prevent detached copies from escaping the request-local sidecar. */
	private function __clone() {}

	/**
	 * Reject serialization of this request-local scope.
	 *
	 * @throws LogicException Collection scopes are deliberately request-local.
	 */
	public function __serialize() {
		throw new LogicException( 'Collection discovery scopes cannot be serialized.' );
	}

	/**
	 * Reject serialized input for this request-local scope.
	 *
	 * @param array<int,mixed> $data Serialized data.
	 * @throws LogicException Collection scopes are deliberately request-local.
	 */
	public function __unserialize( array $data ) {
		unset( $data );
		throw new LogicException( 'Collection discovery scopes cannot be unserialized.' );
	}

	/**
	 * Return no scope state through PHP's debug representation.
	 *
	 * @return array<int,mixed> Empty debug representation.
	 */
	public function __debugInfo(): array {
		return array();
	}

	/**
	 * Return the policy-owned visibility predicate and prepared values.
	 *
	 * @return array{where:array<int,string>,query_params:array<int,mixed>} Predicate and prepared values for this scope.
	 */
	public function initial_predicates() {
		$state = $this->state();
		return array(
			'where'        => $state->where,
			'query_params' => $state->query_params,
		);
	}

	/**
	 * Alias describing this scope's narrower ownership explicitly.
	 *
	 * @return array{where:array<int,string>,query_params:array<int,mixed>} Predicate and prepared values for this scope.
	 */
	public function visibility_predicates() {
		return $this->initial_predicates();
	}

	/**
	 * Retrieve the state attached to this scope in the request-local sidecar.
	 *
	 * @return Free_Library_Collection_Discovery_State Request-local state attached to this instance.
	 * @throws LogicException The scope was not constructed for this request.
	 */
	private function state() {
		if ( ! self::$states instanceof WeakMap || ! isset( self::$states[ $this ] ) ) {
			throw new LogicException( 'Collection discovery scope is unavailable.' );
		}
		return self::$states[ $this ];
	}
}
