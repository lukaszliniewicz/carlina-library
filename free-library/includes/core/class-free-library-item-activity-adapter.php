<?php
/**
 * Narrow compatibility adapter for optional BuddyPress item activity events.
 *
 * Loading this class is intentionally passive: it performs no provider calls,
 * principal reads, database access, identity inference, or eligibility
 * decisions. The item writer owns those concerns; this adapter forwards
 * already-constructed operations to the optional host. The explicitly invoked
 * ineligible-item and deleted-item cleanup operations have a narrow exception:
 * when activity is loaded, each
 * proves absence with checked current reads from the host's activity table
 * before reporting completion.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-free-library-activity-cleanup-proof.php';

/**
 * Keep optional host operations passive and scoped to their existing callers.
 */
final class Free_Library_Item_Activity_Adapter {
	/**
	 * Read-only host availability; does not publish or resolve a profile.
	 *
	 * @return bool Whether the activity publisher is present.
	 */
	public static function can_publish_item_activity() {
		return function_exists( 'bp_activity_add' );
	}

	/**
	 * Resolve the actor link used by item-save activity.
	 *
	 * @param mixed $user_id WordPress principal ID.
	 * @return mixed Raw host result, or false when the host is unavailable.
	 */
	public static function get_item_activity_actor_link( $user_id ) {
		if ( ! function_exists( 'bp_core_get_userlink' ) ) {
			return false;
		}

		return bp_core_get_userlink( $user_id );
	}

	/**
	 * Resolve the actor link used by moderation activity.
	 *
	 * This remains distinct from item-save activity so the two callers retain
	 * separate compatibility seams and payload ownership.
	 *
	 * @param mixed $user_id WordPress principal ID.
	 * @return mixed Raw host result, or false when the host is unavailable.
	 */
	public static function get_moderation_activity_actor_link( $user_id ) {
		if ( ! function_exists( 'bp_core_get_userlink' ) ) {
			return false;
		}

		return bp_core_get_userlink( $user_id );
	}

	/**
	 * Publish an item activity event through the optional host.
	 *
	 * @param array<array-key,mixed> $payload Exact host payload assembled by the caller.
	 * @return mixed Host result, or false when the host is unavailable.
	 */
	public static function publish_item_activity( array $payload ) {
		if ( ! function_exists( 'bp_activity_add' ) ) {
			return false;
		}

		return bp_activity_add( $payload );
	}

	/**
	 * Publish a moderation activity event through the optional host.
	 *
	 * This is deliberately a distinct operation from item-save activity:
	 * callers retain ownership of the moderation transition and its payload.
	 *
	 * @param array<array-key,mixed> $payload Exact host payload assembled by the caller.
	 * @return mixed Host result, or false when the host is unavailable.
	 */
	public static function publish_moderation_activity( array $payload ) {
		if ( ! function_exists( 'bp_activity_add' ) ) {
			return false;
		}

		return bp_activity_add( $payload );
	}

	/**
	 * Remove ineligible item activity through the optional host.
	 *
	 * @param array<array-key,mixed> $criteria Exact host criteria assembled by the caller.
	 * @return bool Whether the matching activity is proven absent.
	 */
	public static function remove_ineligible_item_activity( array $criteria ) {
		return Free_Library_Activity_Cleanup_Proof::remove_item_activity( $criteria );
	}

	/**
	 * Remove activity belonging to an item tree that has been deleted.
	 *
	 * This remains a distinct operation from removing an activity for an
	 * item that became ineligible. The caller owns the deletion lifecycle,
	 * including the post-commit ordering and exact criteria.
	 *
	 * @param array<array-key,mixed> $criteria Exact host criteria assembled by the caller.
	 * @return bool Whether the matching activity is proven absent.
	 */
	public static function remove_deleted_item_activity( array $criteria ) {
		return Free_Library_Activity_Cleanup_Proof::remove_item_activity( $criteria );
	}
}
