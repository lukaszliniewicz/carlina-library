<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Standalone contract fixture.

declare(strict_types=1);

/**
 * Who may read a creator's BuddyPress biography in the Library.
 */

define( 'ABSPATH', dirname( __DIR__ ) . '/' );

const VISIBILITY_OWNER  = 42;
const VISIBILITY_READER = 7;

$GLOBALS['visibility_filters']   = array();
$GLOBALS['bp_visibility_active'] = true;

function add_filter( string $name, callable $callback ): void {
	$GLOBALS['visibility_filters'][ $name ] = $callback;
}

function apply_filters( $name, $value, ...$args ) {
	return isset( $GLOBALS['visibility_filters'][ $name ] ) ? $GLOBALS['visibility_filters'][ $name ]( $value, ...$args ) : $value;
}

function remove_filter( string $name ): void {
	unset( $GLOBALS['visibility_filters'][ $name ] );
}

function bp_is_active( string $component ): bool {
	return 'xprofile' === $component && $GLOBALS['bp_visibility_active'];
}

function bp_get_profile_field_data(): string {
	return '';
}

function get_current_user_id(): int {
	return $GLOBALS['bp_visibility_fixture']['signed_in'];
}

require_once __DIR__ . '/fixtures/buddypress-profile-visibility.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-creator-presentation-adapter.php';

$checks = 0;

function visibility_assert( bool $expected, string $message, $field = 'Biography' ): void {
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
visibility_assert( false, 'a hidden field set by its number, not as text', 55 );
visibility_assert( false, 'a setting that names no field', array( 55 ) );

// A field the site does not have, by name or by number, hides nothing.
foreach ( array( 'Missing', '99' ) as $missing ) {
	foreach ( array( 'the public', 'a member' ) as $reader ) {
		bp_visibility_fixture_reset( 'Biography', $readers[ $reader ] );
		bp_visibility_fixture_choose( VISIBILITY_OWNER, 'adminsonly' );
		visibility_assert( true, "no field {$missing}, read by {$reader}", $missing );
	}
}

// The WordPress biography, which callers show for an empty or missing field.
function visibility_assert_description( bool $expected, string $message ): void {
	global $checks;
	++$checks;
	if ( Free_Library_Creator_Presentation_Adapter::wordpress_biography_is_visible( VISIBILITY_OWNER ) !== $expected ) {
		fwrite( STDERR, "FAIL: WordPress biography: {$message}\n" );
		exit( 1 );
	}
}

// Nothing in BuddyPress edits it, so nothing there hides it.
bp_visibility_fixture_reset( 'Biography' );
bp_visibility_fixture_choose( VISIBILITY_OWNER, 'adminsonly' );
bp_visibility_fixture_new_request();
visibility_assert_description( true, 'no BuddyPress field for it' );

// BuddyPress's own biography field edits it, under whatever name, so that field's visibility counts.
foreach ( $table as $level => $expected ) {
	foreach ( array_keys( $readers ) as $index => $reader ) {
		// On a profile page BuddyPress's list of fields leaves out the hidden ones.
		foreach ( array( 0, VISIBILITY_OWNER ) as $displayed ) {
			$where = $displayed ? 'on the profile page' : 'elsewhere';
			bp_visibility_fixture_reset( 'Biography', array( 'displayed' => $displayed ) + $readers[ $reader ] );
			bp_visibility_fixture_add_wordpress_biography( 'Bio (required) ', 'public' );
			bp_visibility_fixture_choose( VISIBILITY_OWNER, $level, 13 );
			bp_visibility_fixture_new_request();
			visibility_assert_description( $expected[ $index ], "chosen {$level}, read by {$reader} {$where}" );
			visibility_assert( true, "the other field stays public while the WordPress biography is {$level}, read by {$reader} {$where}" );

			$GLOBALS['bp_visibility_fixture']['user_meta']            = array();
			$GLOBALS['bp_visibility_fixture']['fields'][13]['default'] = $level;
			visibility_assert_description( $expected[ $index ], "default {$level}, read by {$reader} {$where}" );
			if ( 1 !== $GLOBALS['bp_visibility_fixture']['group_reads'] ) {
				fwrite( STDERR, "FAIL: BuddyPress's biography field is looked up once per request\n" );
				exit( 1 );
			}
			if ( array() !== $GLOBALS['visibility_filters'] ) {
				fwrite( STDERR, "FAIL: the lookup leaves no filter behind\n" );
				exit( 1 );
			}
		}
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
bp_visibility_fixture_new_request();
unset( $GLOBALS['bp_visibility_fixture']['fields'][55]['type'] );
visibility_assert_description( false, 'BuddyPress fails' );
bp_visibility_fixture_reset( 'Biography', array( 'unreadable' => true ) );
bp_visibility_fixture_new_request();
visibility_assert_description( false, 'BuddyPress cannot read its fields' );
bp_visibility_fixture_reset( 'Biography' );
visibility_assert_description( true, 'a failed read is not remembered' );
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

// Without BuddyPress's profiles there is nothing to ask.
$GLOBALS['bp_visibility_active'] = false;
bp_visibility_fixture_new_request();
visibility_assert_description( true, 'BuddyPress has no profiles here' );

echo "Creator profile field visibility contract passed ({$checks} checks).\n";
