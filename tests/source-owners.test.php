<?php
/**
 * Sources that belong to an account, the option they are kept in, and who sees their folders (ADR-0227).
 *
 * @package FreeLibraryTests
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

$GLOBALS['owners_options'] = array();
$GLOBALS['owners_autoload'] = array();
$GLOBALS['owners_user']     = 3;
$GLOBALS['owners_caps']     = array(
	1 => array( 'manage_options', 'edit_posts', 'edit_others_posts' ),
	2 => array( 'free_library_manage_sources' ),
	3 => array( 'edit_posts' ),
	4 => array( 'read' ),
);

function get_option( string $name, mixed $fallback = false ): mixed {
	return array_key_exists( $name, $GLOBALS['owners_options'] ) ? $GLOBALS['owners_options'][ $name ] : $fallback;
}
function update_option( string $name, mixed $value, mixed $autoload = null ): bool {
	$GLOBALS['owners_options'][ $name ]  = $value;
	$GLOBALS['owners_autoload'][ $name ] = $autoload;
	return true;
}
function delete_option( string $name ): bool {
	unset( $GLOBALS['owners_options'][ $name ] );
	return true;
}
function get_current_user_id(): int {
	return $GLOBALS['owners_user'];
}
function user_can( int $user, string $capability ): bool {
	return in_array( $capability, $GLOBALS['owners_caps'][ $user ] ?? array(), true );
}

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-source-owners.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-accounts.php';

function owners_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

const OWNED = '11111111-1111-4111-8111-111111111111';
const OPEN  = '22222222-2222-4222-8222-222222222222';
const OTHER = '33333333-3333-4333-8333-333333333333';

// A source without an entry is everybody's; a damaged entry is nobody's.
owners_assert( 0 === Free_Library_Source_Owners::of( OWNED ) && false === Free_Library_Source_Owners::are_any(), 'No option means no source has an owner.' );
$GLOBALS['owners_options']['free_library_source_owners'] = array( OWNED => '3', OPEN => -1, OTHER => 4 );
owners_assert( 0 === Free_Library_Source_Owners::of( OWNED ) && 0 === Free_Library_Source_Owners::of( OPEN ) && 4 === Free_Library_Source_Owners::of( OTHER ) && true === Free_Library_Source_Owners::are_any(), 'Damaged entries are left out, the valid one counts.' );
$GLOBALS['owners_options']['free_library_source_owners'] = 'damaged';
owners_assert( false === Free_Library_Source_Owners::are_any() && 0 === Free_Library_Source_Owners::of( OWNED ), 'A damaged option is everybody\'s.' );
unset( $GLOBALS['owners_options']['free_library_source_owners'] );

// Set, read back, and take the entry away. The last entry leaves no option behind.
owners_assert( false === Free_Library_Source_Owners::set( OWNED, -1 ), 'A negative owner is refused.' );
owners_assert( true === Free_Library_Source_Owners::set( OWNED, 3 ) && 3 === Free_Library_Source_Owners::of( OWNED ), 'An owner is kept and read back.' );
owners_assert( array( OWNED => 3 ) === $GLOBALS['owners_options']['free_library_source_owners'] && false === $GLOBALS['owners_autoload']['free_library_source_owners'], 'The option is not autoloaded.' );
owners_assert( true === Free_Library_Source_Owners::set( OPEN, 4 ) && 4 === Free_Library_Source_Owners::of( OPEN ), 'Another source has another owner.' );
owners_assert( true === Free_Library_Source_Owners::set( OWNED, 0 ) && 0 === Free_Library_Source_Owners::of( OWNED ) && 4 === Free_Library_Source_Owners::of( OPEN ), 'Removing one entry leaves the others.' );
owners_assert( true === Free_Library_Source_Owners::set( OPEN, 0 ) && ! array_key_exists( 'free_library_source_owners', $GLOBALS['owners_options'] ), 'Removing the last entry deletes the option.' );

// Hand-over moves every entry of one account to another.
Free_Library_Source_Owners::set( OWNED, 3 );
Free_Library_Source_Owners::set( OPEN, 3 );
Free_Library_Source_Owners::set( OTHER, 4 );
owners_assert( true === Free_Library_Source_Owners::hand_over( 3, 5 ) && 5 === Free_Library_Source_Owners::of( OWNED ) && 5 === Free_Library_Source_Owners::of( OPEN ) && 4 === Free_Library_Source_Owners::of( OTHER ), 'Hand-over moves all entries of the account and no other.' );
owners_assert( true === Free_Library_Source_Owners::hand_over( 9, 5 ) && 5 === Free_Library_Source_Owners::of( OWNED ), 'An account without sources hands nothing over.' );

// Who may own and who sees a source's folders.
$GLOBALS['owners_options']['free_library_own_works'] = 'on';
owners_assert( true === Free_Library_Source_Owners::may_own( 3 ) && false === Free_Library_Source_Owners::may_own( 4 ), 'Whoever may add books of their own may own a source.' );
$GLOBALS['owners_options']['free_library_own_works'] = 'off';
owners_assert( false === Free_Library_Source_Owners::may_own( 3 ), 'Own books switched off: nobody may own.' );
owners_assert( true === Free_Library_Source_Owners::is_open_to( OWNED, 5 ) && false === Free_Library_Source_Owners::is_open_to( OWNED, 1 ) && false === Free_Library_Source_Owners::is_open_to( OWNED, 2 ), 'A source with an owner is seen by that owner only, not by an administrator or a librarian.' );
Free_Library_Source_Owners::set( OTHER, 0 );
owners_assert( true === Free_Library_Source_Owners::is_open_to( OTHER, 1 ) && true === Free_Library_Source_Owners::is_open_to( OTHER, 2 ) && false === Free_Library_Source_Owners::is_open_to( OTHER, 4 ), 'Everybody\'s source is seen by those who look after sources by capability.' );

// Closing an account hands over its sources too.
final class Free_Library_Database {
	public static function instance(): self {
		return new self();
	}
	public function get_table_name( string $name ): string {
		return 'wp_free_library_' . $name;
	}
}
$GLOBALS['wpdb'] = new class() {
	public array $updates = array();
	public function prepare( string $query, mixed ...$args ): string {
		$args = 1 === count( $args ) && is_array( $args[0] ) ? $args[0] : $args;
		foreach ( $args as $arg ) {
			if ( is_string( $arg ) && str_starts_with( $arg, 'wp_free_library_' ) ) {
				$query = preg_replace( '/%i/', $arg, $query, 1 );
			}
		}
		return $query;
	}
	public function query( string $query ): int {
		$this->updates[] = $query;
		return str_contains( $query, 'wp_free_library_items' ) ? 2 : 0;
	}
	public string $last_error = '';
	public string $left       = '0';
	public function get_col( string $query ): array {
		$this->updates[] = $query;
		return array();
	}
	public function get_var( string $query ): string {
		return str_contains( $query, 'COUNT(*)' ) ? $this->left : '12';
	}
};
$method = new ReflectionMethod( 'Free_Library_Accounts', 'hand_over' );
Free_Library_Source_Owners::set( OWNED, 3 );
$handed = $method->invoke( null, 3, 7 );
owners_assert( array( 'works' => 2, 'collections' => 0 ) === $handed && 7 === Free_Library_Source_Owners::of( OWNED ), 'Closing an account moves its works and its sources.' );

Free_Library_Source_Owners::set( OWNED, 3 );
$GLOBALS['wpdb']->left = '1';
owners_assert( null === $method->invoke( null, 3, 7 ) && 3 === Free_Library_Source_Owners::of( OWNED ), 'While something is still theirs, their sources stay with them and nothing is said to be handed over.' );

fwrite( STDOUT, "PASS: source owners contract\n" );
