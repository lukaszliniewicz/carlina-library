<?php
/**
 * Contract coverage for the catalogue work matcher.
 *
 * The database double runs the matcher's prepared statements against an
 * in-memory SQLite database. Titles have a collation that ignores case,
 * accents and trailing spaces, as the column's own does.
 */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

require_once __DIR__ . '/../free-library/includes/core/class-free-library-catalogue-work-matcher.php';

function matcher_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function matcher_same( $expected, $actual, string $message ): void {
	matcher_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

/** A wpdb double backed by SQLite. A failed read returns no rows and sets the error cell, as wpdb does. */
final class Matcher_Fake_WPDB {
	public $last_error = '';
	public $queries = array();
	public $fail = '';
	public $reverse = false;
	private $db;
	private $next_id = 0;

	public function __construct() {
		$this->db = new SQLite3( ':memory:' );
		$this->db->enableExceptions( true );
		$this->db->createCollation(
			'catalogue_ci',
			static function ( string $first, string $second ): int {
				$fold = static function ( string $text ): string {
					return rtrim( strtr( mb_strtolower( $text, 'UTF-8' ), array( 'é' => 'e', 'É' => 'e' ) ) );
				};
				return strcmp( $fold( $first ), $fold( $second ) );
			}
		);
		$this->db->exec(
			'CREATE TABLE wp_free_library_items (id INTEGER PRIMARY KEY, title TEXT COLLATE catalogue_ci, identifier_1 TEXT, identifier_2 TEXT, status TEXT, author_id INTEGER, visibility TEXT DEFAULT \'public\');
			CREATE TABLE wp_free_library_authors (id INTEGER PRIMARY KEY, name TEXT);
			CREATE TABLE wp_free_library_item_author_relationships (id INTEGER PRIMARY KEY AUTOINCREMENT, item_id INTEGER, author_id INTEGER, author_role TEXT, display_name TEXT)'
		);
	}

	public function prepare( $query, $args ) {
		$index = 0;
		return preg_replace_callback(
			'/%[ds]/',
			static function ( array $match ) use ( $args, &$index ) {
				$value = $args[ $index++ ];
				return '%d' === $match[0] ? (string) (int) $value : "'" . SQLite3::escapeString( (string) $value ) . "'";
			},
			$query
		);
	}

	public function get_results( $query, $format ) {
		$this->queries[] = $query;
		if ( '' !== $this->fail && false !== strpos( $query, $this->fail ) ) {
			$this->last_error = 'read failed';
			return array();
		}
		$result = $this->db->query( $query );
		$rows   = array();
		while ( true ) {
			$row = $result->fetchArray( SQLITE3_ASSOC );
			if ( false === $row ) {
				// MySQL promises no order without ORDER BY.
				return $this->reverse ? array_reverse( $rows ) : $rows;
			}
			$rows[] = array_map( static function ( $value ) { return null === $value ? null : (string) $value; }, $row );
		}
	}

	/** Add an item; authors are names, or [name, display name]. */
	public function item( int $id, string $title, array $authors = array(), ?string $first = null, ?string $second = null, string $status = 'publish', ?int $author = null, string $visibility = 'public' ): void {
		$quote = static function ( ?string $value ): string {
			return null === $value ? 'NULL' : "'" . SQLite3::escapeString( $value ) . "'";
		};
		$author = $author ?? $id;
		$this->db->exec( "INSERT INTO wp_free_library_items VALUES ({$id}, {$quote($title)}, {$quote($first)}, {$quote($second)}, '{$status}', {$author}, '{$visibility}')" );
		foreach ( $authors as $author ) {
			list( $name, $display ) = is_array( $author ) ? $author : array( $author, null );
			++$this->next_id;
			$this->db->exec( "INSERT INTO wp_free_library_authors VALUES ({$this->next_id}, {$quote($name)})" );
			$this->db->exec( "INSERT INTO wp_free_library_item_author_relationships (item_id, author_id, author_role, display_name) VALUES ({$id}, {$this->next_id}, 'author', {$quote($display)})" );
		}
	}
}

$work = static function ( string $title, array $authors = array(), array $extra = array(), string $file_title = '' ): array {
	$fields = array( 'title' => $title ) + $extra;
	if ( $authors ) {
		$fields['authors'] = array_map( static function ( string $name ): array { return array( 'name' => $name ); }, $authors );
	}
	return array( 'fields' => $fields, 'file_title' => '' === $file_title ? $title : $file_title );
};
$matcher = static function ( Matcher_Fake_WPDB $db ): Free_Library_Catalogue_Work_Matcher {
	return new Free_Library_Catalogue_Work_Matcher( $db, 'wp_' );
};
$one = static function ( Matcher_Fake_WPDB $db, array $candidate ) use ( $matcher ): array {
	$result = $matcher( $db )->match( array( $candidate ) );
	matcher_assert( is_array( $result ), 'A match must succeed.' );
	return $result[0];
};
$hit = static function ( int $id, string $reason ): array {
	return array( 'item_id' => $id, 'reason' => $reason );
};

// ISBNs, however the catalogue writes them.
$db = new Matcher_Fake_WPDB();
$db->item( 1, 'Hyphenated', array(), '978-0-306-40615-7' );
$db->item( 2, 'Ten digits', array(), '0 306 40615 2' );
$db->item( 3, 'Second column', array(), null, '9780306406157' );
$db->item( 4, 'Check X', array(), '0-8044-2957-x' );
$db->item( 5, 'Other range', array(), '979-10-90636-07-1' );
$db->item( 6, 'Another book', array(), '9781234567897' );
matcher_same( array( $hit( 1, 'isbn' ), $hit( 2, 'isbn' ), $hit( 3, 'isbn' ) ), $one( $db, $work( 'No such title', array(), array( 'isbn' => array( '9780306406157' ) ) ) ), 'Hyphenated, 10 digit and spaced ISBNs must match in either column.' );
matcher_same( array( $hit( 4, 'isbn' ) ), $one( $db, $work( 'No such title', array(), array( 'isbn' => array( '9780804429573' ) ) ) ), 'A 10 digit ISBN ending in X must match in capitals.' );
matcher_same( array( $hit( 5, 'isbn' ) ), $one( $db, $work( 'No such title', array(), array( 'isbn' => array( '9791090636071' ) ) ) ), 'A 979 ISBN has no 10 digit form and must still match.' );
matcher_same( array( $hit( 1, 'isbn' ), $hit( 2, 'isbn' ), $hit( 3, 'isbn' ) ), $one( $db, $work( 'No such title', array(), array( 'isbn' => array( '0-306-40615-2' ) ) ) ), 'A work ISBN in 10 digit form must be compared in both forms.' );
matcher_same( array(), $one( $db, $work( 'No such title', array(), array( 'isbn' => array( 'not an isbn' ) ) ) ), 'A value that is no ISBN must match nothing.' );
$db = new Matcher_Fake_WPDB();
foreach ( array( 'ISBN: 978-0-306-40615-7', 'isbn 9780306406157', 'ISBN-13: 978-0-306-40615-7', 'ISBN-10: 0-306-40615-2', 'ISBN 0306406152' ) as $index => $typed ) {
	$db->item( $index + 1, "Labelled {$index}", array(), $typed );
}
matcher_same( array( 1, 2, 3, 4, 5 ), array_column( $one( $db, $work( 'No such title', array(), array( 'isbn' => array( '9780306406157' ) ) ) ), 'item_id' ), 'A label before the number must not hide an ISBN.' );

// DOIs, in either column and any case.
$db = new Matcher_Fake_WPDB();
$db->item( 1, 'Article', array(), null, '10.1000/ABC.1' );
$db->item( 2, 'Elsewhere', array(), '10.1000/abc.1' );
$db->item( 3, 'Other', array(), null, '10.1000/abc.2' );
matcher_same( array( $hit( 1, 'doi' ), $hit( 2, 'doi' ) ), $one( $db, $work( 'No such title', array(), array( 'doi' => '10.1000/abc.1' ) ) ), 'A DOI must match in either column, whatever its case.' );

// Titles.
$db = new Matcher_Fake_WPDB();
$db->item( 1, 'THE OPEN ROAD', array( 'Ann Smith' ) );
$db->item( 2, 'Peace', array( 'Ann Smith' ) );
$db->item( 3, 'Resume', array() );
$db->item( 4, 'Trailing   ', array() );
matcher_same( array( $hit( 1, 'title_author' ) ), $one( $db, $work( 'The Open Road', array( 'Smith, Ann' ) ) ), 'Titles that differ in case must match.' );
matcher_same( array( $hit( 2, 'title_author' ) ), $one( $db, $work( 'Peace: a history', array( 'Ann Smith' ) ) ), 'The main title must match when the work has a subtitle.' );
matcher_same( array( $hit( 2, 'title_author' ) ), $one( $db, $work( 'Something else', array( 'Ann Smith' ), array(), 'Peace' ) ), 'The title from the file name must match too.' );
matcher_same( array(), $one( $db, $work( 'Résumé' ) ), 'A title that only the collation takes for equal must be refused.' );
matcher_same( array( $hit( 4, 'title' ) ), $one( $db, $work( 'Trailing' ) ), 'A difference in surrounding space must not matter.' );
matcher_same( array(), $one( $db, $work( '!!!' ) ), 'A title with nothing to compare must match nothing.' );

// Authors.
$db = new Matcher_Fake_WPDB();
$db->item( 1, 'Dialogue', array( 'Smith, Ann' ) );
$db->item( 2, 'Dialogue', array( 'John Brown' ) );
$db->item( 3, 'Dialogue', array() );
$db->item( 4, 'Dialogue', array( array( 'Account name', 'Ann Smith' ) ) );
matcher_same( array( $hit( 1, 'title_author' ), $hit( 4, 'title_author' ), $hit( 3, 'title' ) ), $one( $db, $work( 'Dialogue', array( 'Ann Smith' ) ) ), 'Family, Given and Given Family must match, a display name counts, another author must not, and an item without authors matches by title.' );
matcher_same( array( $hit( 2, 'title_author' ), $hit( 3, 'title' ) ), $one( $db, $work( 'Dialogue', array( 'Nobody Else', 'BROWN, J.' ) ) ), 'One shared family name is enough.' );
matcher_same( array( $hit( 1, 'title' ), $hit( 2, 'title' ), $hit( 3, 'title' ), $hit( 4, 'title' ) ), $one( $db, $work( 'Dialogue' ) ), 'A work without authors matches by title alone.' );
matcher_same( array( $hit( 3, 'title' ) ), $one( $db, $work( 'Dialogue', array( 'Eve Jones' ) ) ), 'Different authors with one title must not match.' );

// A work without authors is known by its contributors.
$edited = static fn( string $name ): array => $work( 'Dialogue', array(), array( 'contributors' => array( array( 'name' => $name, 'role' => 'editor' ) ) ) );
matcher_same( array( $hit( 2, 'title_author' ), $hit( 3, 'title' ) ), $one( $db, $edited( 'John Brown' ) ), 'An edited volume matches by its editor.' );
matcher_same( array( $hit( 3, 'title' ) ), $one( $db, $edited( 'Eve Jones' ) ), 'Another editor, another book.' );

// The last word of the family name decides, however the name is written.
$db = new Matcher_Fake_WPDB();
$db->item( 1, 'Names', array( 'Jan van der Berg' ) );
$db->item( 2, 'Names', array( 'van der Berg, J.' ) );
$db->item( 3, 'Names', array( 'Berg Smith' ) );
foreach ( array( 'van der Berg, Jan', 'Jan van der Berg', 'Jan Berg, Jr.' ) as $name ) {
	matcher_same( array( $hit( 1, 'title_author' ), $hit( 2, 'title_author' ) ), $one( $db, $work( 'Names', array( $name ) ) ), "One family name in two spellings: {$name}." );
}

// Five at most, strongest first, each item once, whatever its status or owner.
$db = new Matcher_Fake_WPDB();
$db->item( 1, 'Many', array() );
$db->item( 2, 'Many', array( 'Ann Smith' ), null, null, 'draft' );
$db->item( 3, 'Many', array( 'Ann Smith' ), null, '10.1000/many', 'private' );
$db->item( 4, 'Unrelated', array(), null, '10.1000/many' );
$db->item( 5, 'Many', array( 'Ann Smith' ), '9780306406157', '10.1000/many', 'pending' );
$db->item( 6, 'Many', array() );
$db->item( 7, 'Many', array() );
matcher_same( array( $hit( 5, 'isbn' ), $hit( 3, 'doi' ), $hit( 4, 'doi' ), $hit( 2, 'title_author' ), $hit( 1, 'title' ) ), $one( $db, $work( 'Many', array( 'Ann Smith' ), array( 'isbn' => array( '9780306406157' ), 'doi' => '10.1000/many' ) ) ), 'Five matches at most, by strength, each item once.' );
$db->reverse = true;
matcher_same( array( $hit( 5, 'isbn' ), $hit( 3, 'doi' ), $hit( 4, 'doi' ), $hit( 2, 'title_author' ), $hit( 1, 'title' ) ), $one( $db, $work( 'Many', array( 'Ann Smith' ), array( 'isbn' => array( '9780306406157' ), 'doi' => '10.1000/many' ) ) ), 'The order of the rows must not change the order of the matches.' );

// Quotes, percent signs and backslashes.
$db = new Matcher_Fake_WPDB();
foreach ( array( 1 => 'Reader\'s "guide"', 2 => '100% %s %d sure', 3 => 'Back\\slash \\' ) as $id => $title ) {
	$db->item( $id, $title );
}
foreach ( array( 1 => 'Reader\'s "guide"', 2 => '100% %s %d sure', 3 => 'Back\\slash \\' ) as $id => $title ) {
	matcher_same( array( $hit( $id, 'title' ) ), $one( $db, $work( $title ) ), "Title {$id} must be bound as it is written." );
}

// With no owner named every work counts; otherwise private works of somebody else do not.
$db = new Matcher_Fake_WPDB();
$db->item( 1, 'Own Private', array(), null, '10.1000/private7', 'publish', 7, 'private' );
$db->item( 2, 'Other Private', array(), '9780306406157', '10.1000/private8', 'publish', 8, 'private' );
$db->item( 3, 'Public Book', array(), '9780306406157', '10.1000/public', 'publish', 8, 'public' );
$owned = static function ( Matcher_Fake_WPDB $db, array $candidate, ?int $owner ) use ( $matcher ): array {
	$result = $matcher( $db )->match( array( $candidate ), $owner );
	matcher_assert( is_array( $result ), 'A match with an owner must succeed.' );
	return array_column( $result[0], 'item_id' );
};
matcher_same( array( 1 ), $owned( $db, $work( 'No such title', array(), array( 'doi' => '10.1000/private7' ) ), null ), 'No owner named: one\'s own private work counts by identifier.' );
matcher_same( array( 2 ), $owned( $db, $work( 'No such title', array(), array( 'doi' => '10.1000/private8' ) ), null ), 'No owner named: another\'s private work counts by identifier.' );
matcher_same( array( 3 ), $owned( $db, $work( 'No such title', array(), array( 'doi' => '10.1000/public' ) ), null ), 'No owner named: a public work counts by identifier.' );
matcher_same( array( 1 ), $owned( $db, $work( 'Own Private' ), null ), 'No owner named: one\'s own private title counts.' );
matcher_same( array( 2 ), $owned( $db, $work( 'Other Private' ), null ), 'No owner named: another\'s private title counts.' );
matcher_same( array( 3 ), $owned( $db, $work( 'Public Book' ), null ), 'No owner named: a public title counts.' );
matcher_same( array(), $owned( $db, $work( 'No such title', array(), array( 'doi' => '10.1000/private8' ) ), 0 ), 'Owner 0: another\'s private work does not count by identifier.' );
matcher_same( array(), $owned( $db, $work( 'Other Private' ), 0 ), 'Owner 0: another\'s private work does not count by title.' );
matcher_same( array( 3 ), $owned( $db, $work( 'No such title', array(), array( 'doi' => '10.1000/public' ) ), 0 ), 'Owner 0: a public work still counts by identifier.' );
matcher_same( array( 3 ), $owned( $db, $work( 'Public Book' ), 0 ), 'Owner 0: a public work still counts by title.' );
matcher_same( array( 1 ), $owned( $db, $work( 'No such title', array(), array( 'doi' => '10.1000/private7' ) ), 7 ), 'The owner\'s own private work counts by identifier.' );
matcher_same( array( 1 ), $owned( $db, $work( 'Own Private' ), 7 ), 'The owner\'s own private work counts by title.' );
matcher_same( array(), $owned( $db, $work( 'No such title', array(), array( 'doi' => '10.1000/private8' ) ), 7 ), 'Another\'s private work does not count by identifier.' );
matcher_same( array(), $owned( $db, $work( 'Other Private' ), 7 ), 'Another\'s private work does not count by title.' );
matcher_same( array( 3 ), $owned( $db, $work( 'No such title', array(), array( 'doi' => '10.1000/public' ) ), 7 ), 'A public work counts beside one\'s own.' );
matcher_same( array( 3 ), $owned( $db, $work( 'Public Book' ), 7 ), 'A public title counts beside one\'s own.' );

// An empty catalogue, and no work at all.
$db = new Matcher_Fake_WPDB();
matcher_same( array( 0 => array(), 1 => array() ), $matcher( $db )->match( array( $work( 'A', array(), array( 'isbn' => array( '9780306406157' ) ) ), $work( 'B' ) ) ), 'An empty catalogue must give each work no match.' );
$db->queries = array();
matcher_same( array(), $matcher( $db )->match( array() ), 'No work must give no result.' );
matcher_same( array(), $db->queries, 'No work must ask nothing.' );

// A batch takes four queries at most.
$db = new Matcher_Fake_WPDB();
$works = array();
for ( $id = 1; $id <= 200; ++$id ) {
	$db->item( $id, "Book {$id}", array( "Author Number{$id}" ) );
	$works[] = $work( "Book {$id}", array( "Author Number{$id}" ), array( 'isbn' => array( '9780306406157' ), 'doi' => "10.1000/{$id}" ) );
}
$result = $matcher( $db )->match( $works );
matcher_assert( 200 === count( $result ) && array( $hit( 200, 'title_author' ) ) === $result[199], 'Each work must get its own matches by its index.' );
matcher_same( 4, count( $db->queries ), 'A batch must take one query for ISBNs, one for DOIs, one for titles and one for authors.' );
matcher_same( null, $matcher( $db )->match( array_merge( $works, array( $work( 'One too many' ) ) ) ), 'More than 200 works must be refused.' );

// Any failing query gives null, not an empty result.
foreach ( array( 'AS first_identifier, REPLACE', 'LOWER(identifier_1)', 'title IN', 'item_author_relationships' ) as $needle ) {
	$db->fail = $needle;
	matcher_same( null, $matcher( $db )->match( $works ), "A failing query ({$needle}) must give null." );
}
$db->fail = '';
matcher_assert( is_array( $matcher( $db )->match( $works ) ), 'An earlier error must not fail a later call.' );

fwrite( STDOUT, "PASS: catalogue work matcher contract\n" );
