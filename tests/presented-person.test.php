<?php
/**
 * The person whose work a library presents (ADR-0224): what stands on every page, and for whom.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

// phpcs:disable -- A test with doubles for WordPress and its database.
define( 'ABSPATH', __DIR__ . '/' );

final class WP_Error {
	public function __construct( private string $code = '', private string $message = '', private mixed $data = '' ) {}
	public function get_error_code() { return $this->code; }
}
function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
function __( $text ) { return $text; }
function wp_slash( $value ) { return addslashes( (string) $value ); }
function wp_strip_all_tags( $text ) { return trim( strip_tags( (string) $text ) ); }
function wp_trim_words( $text, $words, $more ) {
	$all = preg_split( '/\s+/', trim( $text ) );
	return count( $all ) > $words ? implode( ' ', array_slice( $all, 0, $words ) ) . $more : $text;
}
$GLOBALS['now']     = 0;
$GLOBALS['options'] = array();
function get_option( $name, $fallback = false ) { return $GLOBALS['options'][ $name ] ?? $fallback; }
function update_option( $name, $value ) { $GLOBALS['options'][ $name ] = $value; return true; }
function get_current_user_id() { return $GLOBALS['now']; }
/** Account 8 has signed in and is not a member yet. */
function free_library_current_user_has_member_access() { return $GLOBALS['now'] > 0 && 8 !== $GLOBALS['now']; }
function free_library_get_local_file_url( $path ) { return 'https://books.example/files/' . $path; }

final class Free_Library_Database {
	public static function instance() { return new self(); }
	public function get_table_name( $name ) { return 'wp_free_library_' . $name; }
}
/** Gives the credits as the list of authors counts them: works and chapters. */
final class Free_Library_Policy_Service {
	public static function begin_anonymous_index_query( array $scope ): object {
		return new class() {
			public function is_valid(): bool { return true; }
			public function credit_source(): string { return '(SELECT author_id, item_id FROM wp_free_library_item_author_relationships UNION ALL SELECT author_id, item_id FROM chapters)'; }
		};
	}
	/** What a reader finds of a person; that rule has tests of its own. */
	public static function author_works_sql( array $authors ): array {
		$open = free_library_current_user_has_member_access() ? '1' : "i.access_level <> 'members_only'";
		return array(
			'sql'          => "SELECT c.author_id, COUNT(DISTINCT i.id) AS works FROM (SELECT author_id, item_id FROM wp_free_library_item_author_relationships UNION ALL SELECT author_id, item_id FROM chapters) c INNER JOIN wp_free_library_items i ON i.id = c.item_id WHERE c.author_id IN (%d) AND i.status = 'publish' AND i.visibility <> 'private' AND i.is_unlisted = 0 AND {$open} GROUP BY c.author_id",
			'query_params' => $authors,
		);
	}
}
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
final class Free_Library_People_Lookup {
	public function credits( int $id ): array {
		return array(
			'photo_credit' => 1 === $id ? array( 'by' => 'Somebody', 'licence' => 'CC0', 'licence_url' => '', 'page' => 'https://commons.example/x' ) : null,
			'bio_credit'   => null,
		);
	}
}
/** People are found by name, and made. */
final class Free_Library_Author_Service {
	public static array $made = array();
	public function resolve_name( string $name, int $account = 0, bool $oldest = false ) {
		return 'Broken' === $name ? new WP_Error( 'lookup_failed' ) : array( 'id' => 'Known As' === $name ? 2 : 0, 'alias' => 'Known As' === $name );
	}
	public function save_author_details( $data ) {
		self::$made[] = stripslashes( $data['name'] );
		$GLOBALS['wpdb']->pdo->exec( "INSERT INTO wp_free_library_authors (id, name, slug, author_type) VALUES (9, 'New', 'new', 'custom')" );
		return array( 'id' => 9, 'slug' => 'new' );
	}
}
$GLOBALS['wpdb'] = new class() {
	public string $last_error = '';
	public bool $broken = false;
	public int $asked = 0;
	public PDO $pdo;
	public function __construct() { $this->pdo = new PDO( 'sqlite::memory:', null, null, array( PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION ) ); }
	public function prepare( $query, ...$args ) {
		$args = 1 === count( $args ) && is_array( $args[0] ) ? $args[0] : $args;
		return preg_replace_callback( '/%[dis]/', function ( $found ) use ( &$args ) { $value = array_shift( $args ); return match ( $found[0] ) { '%d' => (string) (int) $value, '%s' => $this->pdo->quote( $value ), default => "`$value`" }; }, $query );
	}
	public function get_row( $sql ) { ++$this->asked; if ( $this->broken && str_contains( $sql, 'works' ) ) { $this->last_error = 'gone away'; return null; } $row = $this->pdo->query( $sql )->fetch( PDO::FETCH_OBJ ); return false === $row ? null : $row; }
	public function get_var( $sql ) {
		++$this->asked;
		if ( $this->broken ) { $this->last_error = 'gone away'; return null; }
		$value = $this->pdo->query( $sql )->fetchColumn();
		return false === $value ? null : (string) $value;
	}
};
$wpdb->pdo->exec(
	"CREATE TABLE wp_free_library_authors (id INTEGER, name TEXT, slug TEXT, author_type TEXT, network_user_id INTEGER DEFAULT 0, bio TEXT DEFAULT '', override_bio INTEGER DEFAULT 0, photo_path TEXT DEFAULT '', override_photo INTEGER DEFAULT 0);
	CREATE TABLE wp_free_library_items (id INTEGER, status TEXT, visibility TEXT, is_unlisted INTEGER, access_level TEXT DEFAULT 'default');
	CREATE TABLE chapters (item_id INTEGER, author_id INTEGER);
	CREATE TABLE wp_free_library_item_author_relationships (item_id INTEGER, author_id INTEGER);
	INSERT INTO wp_free_library_authors (id, name, slug, author_type, bio, photo_path) VALUES (1, 'Ada Example', 'ada', 'custom', '<p>First line.</p><p>It\\''s the <b>second</b> &amp; last.</p>', 'people/ada.jpg'), (2, 'Bob Other', 'bob', 'custom', '', ''), (5, 'Eve Chapter', 'eve', 'custom', '', '');
	INSERT INTO wp_free_library_authors (id, name, slug, author_type, network_user_id, bio, photo_path) VALUES (3, 'Carl Account', 'carl', 'network', 30, 'Old text of the entry.', 'people/carl.jpg');
	INSERT INTO wp_free_library_items (id, status, visibility, is_unlisted) VALUES (10, 'publish', 'public', 0), (11, 'draft', 'public', 0), (12, 'publish', 'private', 0), (13, 'publish', 'public', 1);
	INSERT INTO wp_free_library_item_author_relationships VALUES (10, 1), (11, 2), (12, 2), (13, 2);"
);

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-presented-person.php';

$count = 0;
$check = static function ( string $what, mixed $want, mixed $got ) use ( &$count ): void {
	++$count;
	if ( $want !== $got ) {
		fwrite( STDERR, "FAIL {$what}\nwanted " . var_export( $want, true ) . "\ngot " . var_export( $got, true ) . "\n" );
		exit( 1 );
	}
};
/** A new request, with somebody else before the screen. */
$as = static function ( int $account ): void {
	$GLOBALS['now'] = $account;
	( new ReflectionProperty( Free_Library_Presented_Person::class, 'found' ) )->setValue( null, array() );
};

$check( 'nobody is named at first', array( 0, null, 0 ), array( Free_Library_Presented_Person::id(), Free_Library_Presented_Person::shown(), $wpdb->asked ) );
/** What the settings do with what was sent: look at it, then store the number. */
$choose = static function ( mixed $sent ): mixed {
	$person = Free_Library_Presented_Person::checked( $sent );
	$number = is_wp_error( $person ) ? $person : Free_Library_Presented_Person::number_of( $person );
	if ( is_wp_error( $number ) ) {
		return $number->get_error_code();
	}
	update_option( 'free_library_presented_person', $number );
	return Free_Library_Presented_Person::chosen();
};
foreach ( array( 'Ada', 1, array(), array( 'id' => '1', 'name' => '' ), array( 'id' => -1, 'name' => '' ), array( 'id' => 0, 'name' => 7 ), array( 'id' => 0, 'name' => '', 'more' => 1 ), array( 'id' => 77, 'name' => 'Gone' ), array( 'id' => 0, 'name' => '***' ) ) as $wrong ) {
	$check( 'refused: ' . json_encode( $wrong ), 'invalid_settings_field', $choose( $wrong ) );
}
$check( 'somebody is named by number, whatever name came with it', array( 'id' => 1, 'name' => 'Ada Example' ), $choose( array( 'id' => 1, 'name' => 'Old name' ) ) );

$as( 0 );
$ada = Free_Library_Presented_Person::shown();
$check( 'photograph and text of the entry, with their credits', array( 'Ada Example', 'ada', 'https://books.example/files/people/ada.jpg', "First line. It's the second & last.", 'Somebody', null ), array( $ada['name'], $ada['slug'], $ada['photo'], $ada['lines'], $ada['photo_credit']['by'], $ada['bio_credit'] ) );
$check( 'she has a page and nobody else is told of: drafts, private and unlisted works do not count', array( true, true ), array( $ada['page'], $ada['alone'] ) );
$before = $wpdb->asked;
Free_Library_Presented_Person::shown();
$check( 'the same page asks once', $before, $wpdb->asked );

$wpdb->pdo->exec( 'INSERT INTO chapters VALUES (10, 5)' );
$as( 0 );
$check( 'whoever wrote a chapter is in the list of authors, so she is not alone', false, Free_Library_Presented_Person::shown()['alone'] );
$wpdb->pdo->exec( 'DELETE FROM chapters' );
$wpdb->pdo->exec( "UPDATE wp_free_library_items SET access_level = 'members_only' WHERE id = 10" );
$as( 0 );
$check( 'a visitor finds no page of somebody whose works are all for members', false, Free_Library_Presented_Person::shown()['page'] );
$as( 7 );
$check( 'a member does', true, Free_Library_Presented_Person::shown()['page'] );
$wpdb->pdo->exec( "UPDATE wp_free_library_items SET access_level = 'default' WHERE id = 10" );

$wpdb->pdo->exec( "UPDATE wp_free_library_items SET status = 'publish' WHERE id = 11" );
$as( 0 );
$check( 'with a second person in the catalogue she is not alone', false, Free_Library_Presented_Person::shown()['alone'] );
$wpdb->broken = true;
$as( 0 );
$check( 'when that cannot be read, the menu keeps its usual word, and no link leads to a page that may not be there', array( false, false ), array( Free_Library_Presented_Person::shown()['alone'], Free_Library_Presented_Person::shown()['page'] ) );
$wpdb->broken = false;

$GLOBALS['options']['free_library_catalogue_visibility'] = 'members_only';
$as( 0 );
$check( 'a closed library says nothing to strangers', null, Free_Library_Presented_Person::shown() );
$as( 8 );
$check( 'nor to an account that is not a member yet', null, Free_Library_Presented_Person::shown() );
$as( 7 );
$check( 'and names the person to its members', 'Ada Example', Free_Library_Presented_Person::shown()['name'] );
unset( $GLOBALS['options']['free_library_catalogue_visibility'] );

$wpdb->pdo->exec( "UPDATE wp_free_library_authors SET bio = '" . str_repeat( 'word ', 80 ) . "' WHERE id = 1" );
$as( 0 );
$check( 'a long text is cut', 'word word…', substr( Free_Library_Presented_Person::shown()['lines'], -12 ) );

$choose( array( 'id' => 5, 'name' => '' ) );
$as( 0 );
$check( 'without a work there is no page', false, Free_Library_Presented_Person::shown()['page'] );
$wpdb->pdo->exec( 'INSERT INTO chapters VALUES (10, 5)' );
$as( 0 );
$check( 'a chapter is enough for one', true, Free_Library_Presented_Person::shown()['page'] );
$choose( array( 'id' => 3, 'name' => '' ) );
$as( 0 );
$check( 'what an account says is left to its page', array( '', '' ), array( Free_Library_Presented_Person::shown()['lines'], Free_Library_Presented_Person::shown()['photo'] ) );
$wpdb->pdo->exec( 'UPDATE wp_free_library_authors SET override_bio = 1, override_photo = 1 WHERE id = 3' );
$as( 0 );
$check( 'unless the entry has its own', array( 'Old text of the entry.', 'https://books.example/files/people/carl.jpg' ), array( Free_Library_Presented_Person::shown()['lines'], Free_Library_Presented_Person::shown()['photo'] ) );

Free_Library_Presented_Person::follow( 1, array( 4, 5 ) );
$check( 'other people may become one', 3, Free_Library_Presented_Person::id() );
Free_Library_Presented_Person::follow( 1, array( 4, 3 ) );
$check( 'after two entries became one the setting follows', 1, Free_Library_Presented_Person::id() );
update_option( 'free_library_presented_person', 88 );
$as( 7 );
$check( 'somebody who was deleted is nobody', array( null, array( 'id' => 0, 'name' => '' ) ), array( Free_Library_Presented_Person::shown(), Free_Library_Presented_Person::chosen() ) );

$check( 'the setup finds somebody who is there', array( 'id' => 1, 'name' => 'Ada Example' ), $choose( array( 'id' => 0, 'name' => ' Ada Example ' ) ) );
$check( 'or by another name of theirs', array( 'id' => 2, 'name' => 'Bob Other' ), $choose( array( 'id' => 0, 'name' => 'Known As' ) ) );
$check( 'or makes an entry, with every letter of the name', array( 9, array( "Dana O'New" ) ), array( $choose( array( 'id' => 0, 'name' => "Dana O'New" ) )['id'], Free_Library_Author_Service::$made ) );
$check( 'and says so when it cannot', 'lookup_failed', $choose( array( 'id' => 0, 'name' => 'Broken' ) ) );
$check( 'nobody again', array( 'id' => 0, 'name' => '' ), $choose( array( 'id' => 0, 'name' => '' ) ) );

fwrite( STDOUT, "presented person: {$count} checks passed\n" );
