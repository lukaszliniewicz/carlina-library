<?php
/**
 * Explicit-principal sharing and collection helpers use the passed user.
 *
 * The editor check inside the collection-management, collection-attachment and
 * item-sharing helpers must consult the explicit principal, not whoever is
 * currently signed in, and the current-user fallback must stay unchanged.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['perm_current_user'] = 0;
$GLOBALS['perm_approved']     = array( 4 => true, 7 => true, 8 => true, 9 => true );
$GLOBALS['perm_caps']         = array(
	4 => array( 'manage_options' => true ),
	8 => array( 'edit_others_posts' => true ),
);

/**
 * Stop the run with a failure message.
 *
 * @param bool   $condition Expectation.
 * @param string $message   Failure message.
 * @return void
 */
function perm_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "Explicit-principal permissions failed: {$message}\n" );
		exit( 1 );
	}
}

function get_option( $name, $fallback = false ) { return $fallback; }
/** Return the scenario's current user. */
function get_current_user_id(): int {
	return (int) $GLOBALS['perm_current_user'];
}

/**
 * Native capability check for the current user.
 *
 * @param string $capability Capability.
 * @return bool
 */
function current_user_can( $capability ): bool {
	return (bool) ( $GLOBALS['perm_caps'][ (int) $GLOBALS['perm_current_user'] ][ (string) $capability ] ?? false );
}

/**
 * Native capability check for an explicit user.
 *
 * @param int    $user_id    User ID.
 * @param string $capability Capability.
 * @return bool
 */
function user_can( $user_id, $capability ): bool {
	return (bool) ( $GLOBALS['perm_caps'][ (int) $user_id ][ (string) $capability ] ?? false );
}

/**
 * Translate a finite message.
 *
 * @param string $text   Text.
 * @param string $domain Domain.
 * @return string
 */
function __( $text, $domain = null ): string {
	unset( $domain );
	return (string) $text;
}

/** Membership admission used by the editor check. */
final class Free_Library_Membership_Adapter {
	/**
	 * Whether the principal is an approved member.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function is_approved_principal( $user_id ): bool {
		return ! empty( $GLOBALS['perm_approved'][ (int) $user_id ] );
	}

	/** Whether the current user has member access. */
	public static function current_user_has_member_access(): bool {
		return (int) $GLOBALS['perm_current_user'] > 0;
	}
}

/** LMS projection classifier double: every fixture is a standalone item. */
final class Free_Library_LMS_Projection_Classifier {
	/**
	 * Classify a fixture.
	 *
	 * @param mixed $item Item.
	 * @return array<string,mixed>
	 */
	public static function classify( $item ): array {
		unset( $item );
		return array( 'kind' => 'standalone', 'course_id' => 0, 'entity_type' => '', 'reason' => '' );
	}
}

/** Group adapter double without a management provider. */
final class Free_Library_Group_Adapter {
	/** Whether group management is available. */
	public static function has_management_provider(): bool {
		return false;
	}

	/**
	 * Group-management decision.
	 *
	 * @param int $user_id  User ID.
	 * @param int $group_id Group ID.
	 * @return bool
	 */
	public static function user_can_manage_group( $user_id, $group_id ): bool {
		unset( $user_id, $group_id );
		return false;
	}

	/**
	 * Group memberships.
	 *
	 * @param int $user_id User ID.
	 * @return array<int,int>
	 */
	public static function user_group_ids( $user_id ): array {
		unset( $user_id );
		return array();
	}
}

/** Table-name owner double. */
final class Free_Library_Database {
	/** Shared instance. */
	public static function instance(): self {
		return new self();
	}

	/**
	 * Prefixed table name.
	 *
	 * @param string $name Logical name.
	 * @return string
	 */
	public function get_table_name( $name ): string {
		return 'wp_free_library_' . (string) $name;
	}
}

/** Recommendation authority double for the item-edit helper. */
final class Free_Library_Recommendations {
	/**
	 * Item kind.
	 *
	 * @param mixed $item Item.
	 * @return string
	 */
	public static function kind( $item ): string {
		unset( $item );
		return 'item';
	}

	/**
	 * Curation authority.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function can_curate( $user_id ): bool {
		unset( $user_id );
		return false;
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/free-library-permissions.php';

$item       = (object) array( 'id' => 31, 'author_id' => 9, 'status' => 'publish', 'visibility' => 'public' );
$draft_item = (object) array( 'id' => 32, 'author_id' => 9, 'status' => 'draft', 'visibility' => 'private' );
$collection = (object) array( 'id' => 51, 'author_id' => 9, 'bp_group_id' => 0, 'visibility' => 'public' );

// The current-user fallback is unchanged.
$GLOBALS['perm_current_user'] = 0;
perm_assert( false === free_library_user_can_manage_collection( $collection ), 'a visitor cannot manage a collection' );
perm_assert( false === free_library_user_can_attach_item_to_collection( $draft_item, 51 ), 'a visitor cannot attach to a private draft' );

$GLOBALS['perm_current_user'] = 7;
perm_assert( false === free_library_user_can_manage_collection( $collection ), 'a plain member cannot manage the collection' );
perm_assert( false === free_library_user_can_attach_item_to_collection( $draft_item, 51 ), 'a plain member cannot attach to the private draft' );

$GLOBALS['perm_current_user'] = 8;
perm_assert( true === free_library_user_can_manage_collection( $collection ), 'the fallback still lets the current editor manage it' );
perm_assert( true === free_library_user_can_attach_item_to_collection( $draft_item, 51 ), 'the fallback still lets the current editor attach' );

// An explicit principal decides, in both directions.
perm_assert( true === free_library_user_can_manage_collection( $collection, 8 ), 'an explicit editor may manage it' );
perm_assert( true === free_library_user_can_manage_collection( $collection, 4 ), 'an explicit administrator may manage it' );
perm_assert( false === free_library_user_can_manage_collection( $collection, 7 ), 'an explicit member may not manage it while an editor is signed in' );
perm_assert( true === free_library_user_can_attach_item_to_collection( $draft_item, 51, 8 ), 'an explicit editor may attach' );
perm_assert( false === free_library_user_can_attach_item_to_collection( $draft_item, 51, 7 ), 'an explicit member may not attach while an editor is signed in' );

// The already explicit-principal item share keeps the same contract.
perm_assert( true === free_library_user_can_share_item( $item, 8 ), 'an explicit editor may share' );
perm_assert( false === free_library_user_can_share_item( $item, 7 ), 'an explicit member may not share while an editor is signed in' );

// A collection author keeps authority over their own collection.
$own_collection = (object) array( 'id' => 52, 'author_id' => 7, 'bp_group_id' => 0, 'visibility' => 'private' );
perm_assert( true === free_library_user_can_manage_collection( $own_collection, 7 ), 'the author still manages their own collection' );

fwrite( STDOUT, "Explicit-principal permissions passed.\n" );
