<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Standalone contract fixture.

declare(strict_types=1);

/**
 * Who may read a creator's BuddyPress biography in the Library.
 */

define( 'ABSPATH', dirname( __DIR__ ) . '/' );

const VISIBILITY_OWNER  = 42;
const VISIBILITY_READER = 7;

$GLOBALS['visibility_filters'] = array();

function add_filter( string $name, callable $callback ): void {
	$GLOBALS['visibility_filters'][ $name ] = $callback;
}

function apply_filters( $name, $value, ...$args ) {
	return isset( $GLOBALS['visibility_filters'][ $name ] ) ? $GLOBALS['visibility_filters'][ $name ]( $value, ...$args ) : $value;
}

function get_current_user_id(): int {
	return $GLOBALS['bp_visibility_fixture']['signed_in'];
}

require_once __DIR__ . '/fixtures/buddypress-profile-visibility.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-creator-presentation-adapter.php';

$checks = 0;

function visibility_assert( bool $expected, string $message, string $field = 'Biography' ): void {
	global $checks;
	++$checks;
	if ( Free_Library_Creator_Presentation_Adapter::profile_field_is_visible( VISIBILITY_OWNER, $field ) !== $expected ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

// Level => who sees the field: the public, a member, a friend, a moderator, the owner.
$readers = array(
	'the public'  => array( 'signed_in' => 0 ),
	'a member'    => array( 'signed_in' => VISIBILITY_READER ),
	'a friend'    => array(
		'signed_in' => VISIBILITY_READER,
		'friends'   => true,
	),
	'a moderator' => array(
		'signed_in' => VISIBILITY_READER,
		'moderator' => true,
	),
	'the owner'   => array( 'signed_in' => VISIBILITY_OWNER ),
);
$table   = array(
	'public'     => array( true, true, true, true, true ),
	'loggedin'   => array( false, true, true, true, true ),
	'friends'    => array( false, false, true, true, true ),
	'adminsonly' => array( false, false, false, true, true ),
);

foreach ( $table as $level => $expected ) {
	foreach ( array_keys( $readers ) as $index => $reader ) {
		// The owner chose this level, against an open default.
		bp_visibility_fixture_reset( 'Biography', $readers[ $reader ] );
		bp_visibility_fixture_choose( VISIBILITY_OWNER, $level );
		visibility_assert( $expected[ $index ], "chosen {$level}, read by {$reader}" );

		// The owner never chose, so the field's default counts.
		bp_visibility_fixture_reset( 'Biography', $readers[ $reader ] );
		$GLOBALS['bp_visibility_fixture']['fields'][55]['default'] = $level;
		visibility_assert( $expected[ $index ], "default {$level}, read by {$reader}" );

		// The default is locked, so an older choice does not count.
		$GLOBALS['bp_visibility_fixture']['fields'][55]['allow_custom'] = 'disabled';
		bp_visibility_fixture_choose( VISIBILITY_OWNER, 'public' === $level ? 'adminsonly' : 'public' );
		visibility_assert( $expected[ $index ], "locked {$level}, read by {$reader}" );
	}
}

// Another plugin hides the field through BuddyPress's own filter.
add_filter( 'bp_xprofile_get_hidden_fields_for_user', static fn( $hidden ) => array_merge( $hidden, array( '55' ) ) );
foreach ( array( 'the public', 'a member' ) as $reader ) {
	bp_visibility_fixture_reset( 'Biography', $readers[ $reader ] );
	visibility_assert( false, "hidden by a BuddyPress filter, read by {$reader}" );
}
$GLOBALS['visibility_filters'] = array();

// A request that WordPress treats as signed out, while BuddyPress still knows who sent it.
bp_visibility_fixture_reset( 'Biography', array( 'signed_in' => 0, 'moderator' => true ) );
bp_visibility_fixture_choose( VISIBILITY_OWNER, 'loggedin' );
add_filter( 'bp_xprofile_get_hidden_field_types_for_user', static fn() => array() );
visibility_assert( false, 'the public never sees more than public fields' );
$GLOBALS['visibility_filters'] = array();

// BuddyPress takes a field's number wherever it takes its name, and so may the setting.
bp_visibility_fixture_reset( 'Biography' );
visibility_assert( true, 'a public field set by its number', '55' );
bp_visibility_fixture_choose( VISIBILITY_OWNER, 'loggedin' );
visibility_assert( false, 'a hidden field set by its number', '55' );

// The site has no such field, by name or by number, so the WordPress biography is shown instead. Nothing hides it...
foreach ( array( 'Missing', '99' ) as $missing ) {
	foreach ( array( 'the public', 'a member' ) as $reader ) {
		bp_visibility_fixture_reset( 'Biography', $readers[ $reader ] );
		bp_visibility_fixture_choose( VISIBILITY_OWNER, 'adminsonly' );
		bp_visibility_fixture_new_request();
		visibility_assert( true, "no field {$missing}, read by {$reader}", $missing );
	}
	// ...unless BuddyPress's own biography field does: it edits the same text, under whatever name.
	foreach ( $table as $level => $expected ) {
		foreach ( array_keys( $readers ) as $index => $reader ) {
			bp_visibility_fixture_reset( 'Biography', $readers[ $reader ] );
			bp_visibility_fixture_add_wordpress_biography( 'Bio (required) ', $level );
			bp_visibility_fixture_new_request();
			visibility_assert( $expected[ $index ], "no field {$missing}, WordPress biography {$level} by default, read by {$reader}", $missing );
			bp_visibility_fixture_choose( VISIBILITY_OWNER, 'public' === $level ? 'adminsonly' : 'public', 13 );
			visibility_assert( 'public' !== $level || $index > 2, "no field {$missing}, WordPress biography {$level} by default and the other way by choice, read by {$reader}", $missing );
		}
	}
	if ( 1 !== $GLOBALS['bp_visibility_fixture']['group_reads'] ) {
		fwrite( STDERR, "FAIL: BuddyPress's biography field is looked up once per request\n" );
		exit( 1 );
	}
}

// What BuddyPress cannot answer stays hidden.
bp_visibility_fixture_reset( 'Biography' );
$GLOBALS['bp_visibility_fixture']['fields'][55]['default'] = '';
visibility_assert( false, 'no level at all, public' );
$GLOBALS['bp_visibility_fixture']['signed_in'] = VISIBILITY_READER;
visibility_assert( false, 'no level at all, member' );
set_error_handler(
	static function ( int $severity, string $message ): bool {
		throw new ErrorException( $message, 0, $severity );
	}
);
unset( $GLOBALS['bp_visibility_fixture']['fields'][55]['name'] );
visibility_assert( false, 'BuddyPress fails' );
restore_error_handler();

// The Library's own filter has the last word and receives the whole question.
bp_visibility_fixture_reset( 'Biography' );
bp_visibility_fixture_choose( VISIBILITY_OWNER, 'adminsonly' );
$asked = array();
add_filter(
	'free_library_creator_profile_field_visible',
	static function ( ...$arguments ) use ( &$asked ) {
		$asked = $arguments;
		return true;
	}
);
visibility_assert( true, 'the filter may show a hidden field' );
if ( array( false, VISIBILITY_OWNER, 'Biography', 0 ) !== $asked ) {
	fwrite( STDERR, "FAIL: the filter receives the decision, owner, field and reader\n" );
	exit( 1 );
}

echo "Creator profile field visibility contract passed ({$checks} checks).\n";
