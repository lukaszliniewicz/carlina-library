<?php
/**
 * Narrow compatibility adapter for optional BuddyPress group membership data.
 *
 * Loading this class is intentionally passive.  It does not inspect the
 * current principal, register hooks, or infer any group authority.  Callers
 * provide an explicit WordPress user ID when they need the normalized group
 * identifiers used by a read query.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Normalize optional BuddyPress group operations at one passive boundary.
 */
final class Free_Library_Group_Adapter {
	/**
	 * Resolve only the active provider's canonical collection-enrollment table.
	 *
	 * This passive lookup grants no authority and does not inspect group rows.
	 * Provider exceptions remain visible to the checked mutation owner.
	 *
	 * @return string|null
	 */
	public static function collection_enrollment_table(): ?string {
		if ( ! function_exists( 'bp_is_active' ) || ! function_exists( 'buddypress' ) || true !== bp_is_active( 'groups' ) ) {
			return null;
		}
		$provider = buddypress();
		if ( ! is_object( $provider ) ) {
			return null;
		}
		$groups = $provider->groups ?? null;
		if ( ! is_object( $groups ) ) {
			return null;
		}
		$table = $groups->table_name ?? null;
		return is_string( $table ) && 1 === preg_match( '/^[A-Za-z0-9_]{1,64}$/D', $table ) ? $table : null;
	}

	/**
	 * Return whether an explicit principal may view collection metadata via a
	 * BuddyPress group.
	 *
	 * Membership is the required host authority. When the optional admin
	 * authority exists it is deliberately evaluated first, but the member
	 * authority is still evaluated afterwards so the legacy call order and
	 * side effects remain observable. Moderation is not a read authority.
	 *
	 * @param mixed $user_id WordPress principal ID.
	 * @param mixed $group_id BuddyPress group ID.
	 * @return bool
	 */
	public static function user_can_view_group_collection_metadata( $user_id, $group_id ) {
		$user_id  = (int) $user_id;
		$group_id = (int) $group_id;

		if ( $user_id <= 0 || $group_id <= 0 || ! function_exists( 'groups_is_user_member' ) ) {
			return false;
		}

		$is_group_admin  = function_exists( 'groups_is_user_admin' ) && groups_is_user_admin( $user_id, $group_id );
		$is_group_member = groups_is_user_member( $user_id, $group_id );

		return (bool) $is_group_member || (bool) $is_group_admin;
	}

	/**
	 * Return whether an explicit principal may read an item through a
	 * BuddyPress group.
	 *
	 * Item-read authority is deliberately a separate operation from
	 * collection-metadata authority, even though the current host semantics
	 * are the same. The member check is required, the optional admin check is
	 * evaluated first, and the member check is still evaluated after an admin
	 * success so the legacy call order remains observable.
	 *
	 * @param mixed $user_id WordPress principal ID.
	 * @param mixed $group_id BuddyPress group ID.
	 * @return bool
	 */
	public static function user_can_view_group_item_read( $user_id, $group_id ) {
		$user_id  = (int) $user_id;
		$group_id = (int) $group_id;

		if ( $user_id <= 0 || $group_id <= 0 || ! function_exists( 'groups_is_user_member' ) ) {
			return false;
		}

		$is_group_admin  = function_exists( 'groups_is_user_admin' ) && groups_is_user_admin( $user_id, $group_id );
		$is_group_member = groups_is_user_member( $user_id, $group_id );

		return (bool) $is_group_member || (bool) $is_group_admin;
	}

	/**
	 * Return whether an explicit principal may submit an item to a group
	 * collection via BuddyPress membership.
	 *
	 * Submission is a member-only operation. Unlike the read adapters, the
	 * explicit user ID is intentionally not required to be positive: the
	 * legacy caller passed its normalized principal through to BuddyPress,
	 * including zero or negative values. The group ID remains bounded because
	 * the caller's collection row must identify a real BuddyPress group.
	 *
	 * @param mixed $user_id WordPress principal ID.
	 * @param mixed $group_id BuddyPress group ID.
	 * @return bool
	 */
	public static function user_can_submit_to_group_collection( $user_id, $group_id ) {
		$user_id  = (int) $user_id;
		$group_id = (int) $group_id;

		if ( $group_id <= 0 || ! function_exists( 'groups_is_user_member' ) ) {
			return false;
		}

		return (bool) groups_is_user_member( $user_id, $group_id );
	}

	/**
	 * Return whether an explicit principal may mutate an item's collection
	 * relationship through BuddyPress membership.
	 *
	 * Relationship mutation is a member-only operation. Unlike the read
	 * adapters, the explicit user ID is intentionally not required to be
	 * positive: the legacy caller forwarded its normalized principal to
	 * BuddyPress, including zero or negative values. The group ID remains
	 * bounded because the collection row must identify a real group.
	 *
	 * @param mixed $user_id WordPress principal ID.
	 * @param mixed $group_id BuddyPress group ID.
	 * @return bool
	 */
	public static function user_can_mutate_item_collection_relationship( $user_id, $group_id ) {
		$user_id  = (int) $user_id;
		$group_id = (int) $group_id;

		if ( $group_id <= 0 || ! function_exists( 'groups_is_user_member' ) ) {
			return false;
		}

		return (bool) groups_is_user_member( $user_id, $group_id );
	}

	/**
	 * Return whether an explicit principal may manage a BuddyPress group.
	 *
	 * The optional host functions are consulted in a deliberate order.  In
	 * particular, the moderator check is not short-circuited when the admin
	 * check succeeds: callers relying on the legacy authority boundary must
	 * observe both host decisions when the moderator function exists.
	 *
	 * @param mixed $user_id WordPress principal ID.
	 * @param mixed $group_id BuddyPress group ID.
	 * @return bool
	 */
	public static function user_can_manage_group( $user_id, $group_id ) {
		$user_id  = (int) $user_id;
		$group_id = (int) $group_id;

		if ( $user_id <= 0 || $group_id <= 0 || ! function_exists( 'groups_is_user_admin' ) ) {
			return false;
		}

		$is_group_admin = (bool) groups_is_user_admin( $user_id, $group_id );
		$is_group_mod   = function_exists( 'groups_is_user_mod' ) && groups_is_user_mod( $user_id, $group_id );

		return $is_group_admin || $is_group_mod;
	}

	/**
	 * Return whether the required group-management provider is present.
	 *
	 * @return bool Passive availability fact; no provider callback is invoked.
	 */
	public static function has_management_provider(): bool {
		return function_exists( 'groups_is_user_admin' );
	}

	/**
	 * Return the positive BuddyPress group IDs for an explicit user.
	 *
	 * @param mixed $user_id WordPress principal ID.
	 * @return array<int, int>
	 */
	public static function user_group_ids( $user_id ) {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 || ! function_exists( 'groups_get_user_groups' ) ) {
			return array();
		}

		$user_groups = groups_get_user_groups( $user_id );
		if ( ! is_array( $user_groups ) || empty( $user_groups['groups'] ) ) {
			return array();
		}

		return array_values(
			array_unique(
				array_filter(
					array_map( 'intval', (array) $user_groups['groups'] ),
					static function ( $group_id ) {
						return $group_id > 0;
					}
				)
			)
		);
	}
}
