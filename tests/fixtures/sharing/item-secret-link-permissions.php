<?php

declare( strict_types=1 );

/**
 * Exercise the production item secret-link issuance predicate directly.
 */

define( 'ABSPATH', __DIR__ );

function __( string $text, string $domain = null ): string {
	unset( $domain );
	return $text;
}

function get_option( $name, $fallback = false ) { return $fallback; }
function get_current_user_id(): int {
	return (int) $GLOBALS['secret_link_current_user'];
}

function current_user_can( string $capability ): bool {
	unset( $capability );
	return false;
}

function user_can( int $user_id, string $capability ): bool {
	return 'edit_others_posts' === $capability && ! empty( $GLOBALS['secret_link_editors'][ $user_id ] );
}

final class Free_Library_Membership_Adapter {
	public static function is_approved_principal( int $user_id ): bool {
		unset( $user_id );
		return true;
	}
}

final class Free_Library_LMS_Projection_Classifier {
	public static function classify( object $item ): array {
		unset( $item );
		return array( 'kind' => 'standalone' );
	}
}

final class Free_Library_Group_Adapter {
	public static function has_management_provider(): bool {
		return true;
	}

	public static function user_can_manage_group( int $user_id, int $group_id ): bool {
		return ! empty( $GLOBALS['secret_link_managers'][ $user_id . ':' . $group_id ] );
	}
}

final class Free_Library_Database {
	public static function instance(): self {
		return new self();
	}

	public function get_table_name( string $name ): string {
		return 'wp_' . $name;
	}
}

final class Secret_Link_Permission_DB {
	public string $last_error = '';

	public function prepare( string $query, mixed ...$args ): string {
		unset( $args );
		return $query;
	}

	public function get_col( string $query ): array {
		unset( $query );
		return $GLOBALS['secret_link_group_ids'];
	}

	public function get_row( string $query ): object {
		unset( $query );
		return $GLOBALS['secret_link_item'];
	}
}

$GLOBALS['wpdb'] = new Secret_Link_Permission_DB();

require_once dirname( __DIR__, 3 ) . '/free-library/includes/free-library-permissions.php';

function secret_link_assert( bool $condition, string $message ): void {
	if ( $condition ) {
		return;
	}
	fwrite( STDERR, "FAIL: {$message}\n" );
	exit( 1 );
}

$GLOBALS['secret_link_item']        = (object) array(
	'id'        => 42,
	'author_id' => 7,
);
$GLOBALS['secret_link_group_ids']   = array( 201 );
$GLOBALS['secret_link_editors']     = array( 9 => true );
$GLOBALS['secret_link_managers']    = array( '8:201' => true );
$GLOBALS['secret_link_current_user'] = 7;
secret_link_assert( false === free_library_user_can_issue_item_secret_link( $GLOBALS['secret_link_item'], 7 ), 'A group item owner who is a group member cannot issue a secret link.' );
$GLOBALS['secret_link_current_user'] = 8;
secret_link_assert( false === free_library_user_can_issue_item_secret_link( $GLOBALS['secret_link_item'], 8 ), 'A group manager cannot issue a secret link for an item in a group collection.' );
$GLOBALS['secret_link_current_user'] = 7;
secret_link_assert( true === free_library_user_can_issue_item_secret_link( $GLOBALS['secret_link_item'], 9 ), 'An editor can issue a secret link for a group item for an explicit actor.' );
$GLOBALS['secret_link_current_user'] = 10;
secret_link_assert( false === free_library_user_can_issue_item_secret_link( $GLOBALS['secret_link_item'], 10 ), 'An unrelated actor cannot issue a secret link for a group item.' );
$GLOBALS['secret_link_group_ids']   = array();
$GLOBALS['secret_link_current_user'] = 7;
secret_link_assert( true === free_library_user_can_issue_item_secret_link( $GLOBALS['secret_link_item'], 7 ), 'A personal item owner can issue a secret link.' );
secret_link_assert( false === free_library_user_can_issue_item_secret_link( $GLOBALS['secret_link_item'], 10 ), 'An unrelated actor cannot issue a personal item secret link.' );
echo "item secret-link permissions passed\n";
