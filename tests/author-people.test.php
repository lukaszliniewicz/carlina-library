<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Standalone contract with its own small doubles.
/**
 * Identifiers, former addresses and who may be the same person (ADR-0207).
 * Every name and number here is invented or a documentation example.
 *
 * The two stores run over SQLite.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

final class WP_Error {
	public function __construct( private $code = '', private $message = '', private $data = null ) {}
	public function get_error_code() { return $this->code; }
	public function get_error_data() { return $this->data; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $text ) { return $text; }
function current_time( $type ) { return '2026-01-02 03:04:05'; }

final class Free_Library_Database {
	public static function instance(): self { return new self(); }
	public function get_table_name( string $key ): string { return 'wp_free_library_' . $key; }
}

/** The part of wpdb the two stores use, on SQLite. */
final class People_WPDB {
	public $last_error = '';
	public PDO $pdo;

	public function __construct() {
		$this->pdo = new PDO( 'sqlite::memory:', null, null, array( PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_STRINGIFY_FETCHES => true ) );
		$this->pdo->exec( 'CREATE TABLE wp_free_library_authors (id INTEGER PRIMARY KEY, slug TEXT)' );
		$this->pdo->exec( 'CREATE TABLE wp_free_library_author_identifiers (author_id INTEGER, scheme TEXT, value TEXT, date_created TEXT, PRIMARY KEY (author_id, scheme))' );
		$this->pdo->exec( 'CREATE TABLE wp_free_library_author_addresses (slug TEXT PRIMARY KEY, author_id INTEGER, date_created TEXT)' );
	}
	public function prepare( $query, ...$args ) {
		return preg_replace_callback(
			'/%[dsi]/',
			function ( $found ) use ( &$args ) {
				$value = array_shift( $args );
				return match ( $found[0] ) {
					'%d' => (string) (int) $value,
					'%i' => '`' . $value . '`',
					default => $this->pdo->quote( (string) $value ),
				};
			},
			$query
		);
	}
	private bool $suppressed = false;
	public function suppress_errors( $on = true ) {
		$before           = $this->suppressed;
		$this->suppressed = (bool) $on;
		return $before;
	}
	public function query( $sql ) {
		$this->last_error = '';
		$sql = str_replace( array( 'START TRANSACTION', ' AND NO CHAIN NO RELEASE' ), array( 'BEGIN', '' ), $sql );
		try {
			$this->open = 'BEGIN' === $sql || ( $this->open && ! in_array( $sql, array( 'COMMIT', 'ROLLBACK' ), true ) );
			$rows = (int) $this->pdo->exec( $sql );
			// SQLite repeats the last row count for transaction control.
			return in_array( $sql, array( 'BEGIN', 'COMMIT', 'ROLLBACK' ), true ) ? 0 : $rows;
		} catch ( PDOException $error ) {
			$this->last_error = $error->getMessage();
			return false;
		}
	}
	public function get_results( $sql ) {
		// The person service reads rows as objects, the stores as arrays.
		$rows = $this->pdo->query( str_replace( ' FOR UPDATE', '', $sql ) )->fetchAll( PDO::FETCH_ASSOC );
		$by_service = str_contains( (string) ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 2 )[1]['class'] ?? '' ), 'Author_Service' );
		return $by_service ? array_map( static fn( $row ) => (object) $row, $rows ) : $rows;
	}
	public function get_col( $sql ) { return $this->pdo->query( $sql )->fetchAll( PDO::FETCH_COLUMN ); }
	public $insert_id = 0;
	public bool $open = false;
	public function get_var( $sql ) {
		if ( str_contains( $sql, 'information_schema' ) ) {
			return 'InnoDB';
		}
		$sql = str_replace( ' FOR UPDATE', '', $sql );
		$found = $this->pdo->query( $sql )->fetchColumn();
		return false === $found ? null : $found;
	}
	public function insert( $table, $row, $verb = 'INSERT' ) {
		$values = array_map( fn( $value ) => null === $value ? 'NULL' : $this->pdo->quote( (string) $value ), $row );
		$done   = $this->query( "{$verb} INTO {$table} (" . implode( ',', array_keys( $row ) ) . ') VALUES (' . implode( ',', $values ) . ')' );
		$this->insert_id = (int) $this->pdo->lastInsertId();
		return $done;
	}
	public function replace( $table, $row ) { return $this->insert( $table, $row, 'REPLACE' ); }
	private function pairs( array $values, string $between ): string {
		return implode( $between, array_map( fn( $key, $value ) => $key . ' = ' . ( null === $value ? 'NULL' : $this->pdo->quote( (string) $value ) ), array_keys( $values ), $values ) );
	}
	public function update( $table, $data, $where ) { return $this->query( "UPDATE {$table} SET " . $this->pairs( $data, ', ' ) . ' WHERE ' . $this->pairs( $where, ' AND ' ) ); }
	public function delete( $table, $where ) { return $this->query( "DELETE FROM {$table} WHERE " . $this->pairs( $where, ' AND ' ) ); }
}

/** The savepoint probe needs MySQL's diagnostics, so the double says what is open. */
final class Free_Library_Transaction_State {
	public static function is_active( $db ): bool { return $db->open; }
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-author-identifiers.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-author-addresses.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-person-name.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-same-person.php';

$checks = 0;
function people_assert( bool $condition, string $message ): void {
	global $checks;
	if ( ! $condition ) {
		fwrite( STDERR, "People test failed: {$message}\n" );
		exit( 1 );
	}
	++$checks;
}
$GLOBALS['wpdb'] = new People_WPDB();
$ids             = Free_Library_Author_Identifiers::class;

// The examples of the ORCID documentation, and a changed check character.
foreach ( array( '0000-0002-1825-0097', '0000-0001-5109-3700', '0000-0002-1694-233X' ) as $orcid ) {
	people_assert( $orcid === $ids::normalise( 'orcid', $orcid ), "{$orcid} is right" );
	people_assert( $orcid === $ids::normalise( 'orcid', 'https://orcid.org/' . strtolower( $orcid ) ), 'an address holds it' );
	people_assert( $orcid === $ids::normalise( 'orcid', str_replace( '-', '', $orcid ) ), 'hyphens are put back' );
	people_assert( str_replace( '-', '', $orcid ) === $ids::normalise( 'isni', str_replace( '-', ' ', $orcid ) ), 'ISNI is kept without spaces' );
}
foreach ( array( '0000-0002-1825-0098', '0000-0002-1694-2339', '0000-0002-1825-009X', '0000-0002-1825-009', 'orcid' ) as $wrong ) {
	people_assert( '' === $ids::normalise( 'orcid', $wrong ) && '' === $ids::normalise( 'isni', $wrong ), "{$wrong} is refused" );
}
people_assert( 'Q42' === $ids::normalise( 'wikidata', 'http://www.wikidata.org/entity/q42' ) && 'Q42' === $ids::normalise( 'wikidata', 'https://www.wikidata.org/wiki/Q42' ), 'Wikidata addresses' );
people_assert( '123456' === $ids::normalise( 'viaf', 'viaf.org/viaf/123456/' ) && '' === $ids::normalise( 'viaf', str_repeat( '1', 23 ) ), 'VIAF' );
people_assert( '' === $ids::normalise( 'wikidata', 'https://viaf.org/viaf/123' ) && '' === $ids::normalise( 'wikidata', 'Q0' ) && '' === $ids::normalise( 'other', '1' ), 'another address is not one' );
people_assert( array() === $ids::published( 'probable', array( 'viaf' => '1' ) ) && 'https://viaf.org/viaf/1' === $ids::published( 'confirmed', array( 'viaf' => '1' ) )[0]['url'], 'published once confirmed' );

// The store: a whole set at a time.
$refused = $ids::write( 1, array( 'viaf' => '11', 'orcid' => 'nonsense' ) );
people_assert( is_wp_error( $refused ) && 'orcid' === $refused->get_error_data()['scheme'] && array() === $ids::of( array( 1 ) ), 'nothing of a set with a wrong value is written' );
people_assert( true === $ids::write( 1, array( 'viaf' => '11', 'wikidata' => 'Q1' ) ), 'written' );
people_assert( true === $ids::write( 1, array( 'viaf' => '12' ) ) && array( 1 => array( 'viaf' => '12' ) ) === $ids::of( array( 1, 2 ) ), 'a missing scheme is removed' );
$ids::write( 2, array( 'viaf' => '22', 'wikidata' => 'Q2' ) );
$ids::write( 3, array( 'viaf' => '12', 'wikidata' => 'Q3' ) );
$lost = $ids::take_over( 1, array( 2, 3 ) );
people_assert( array( 1 => array( 'viaf' => '12', 'wikidata' => 'Q2' ) ) === $ids::of( array( 1, 2, 3 ) ), 'what was lacking is taken over in order' );
people_assert( array( array( 'author_id' => 2, 'scheme' => 'viaf', 'value' => '22' ), array( 'author_id' => 3, 'scheme' => 'wikidata', 'value' => 'Q3' ) ) === $lost, 'what differs is named' );
people_assert( true === $ids::write( 1, array() ) && array() === $ids::of( array( 1 ) ), 'an empty set clears' );

// Former addresses follow through two merges.
foreach ( array( 1 => 'j-carter', 2 => 'josiah-carter', 3 => 'josiah-b-carter' ) as $id => $slug ) {
	$GLOBALS['wpdb']->insert( 'wp_free_library_authors', array( 'id' => $id, 'slug' => $slug ) );
}
$addresses = Free_Library_Author_Addresses::class;
people_assert( null === $addresses::find( 'j-carter' ), 'a living record has no former address' );
people_assert( true === $addresses::take_over( 2, array( 1 ) ), 'first merge' );
$GLOBALS['wpdb']->delete( 'wp_free_library_authors', array( 'id' => 1 ) );
people_assert( 2 === $addresses::find( 'j-carter' ), 'the old address leads on' );
$addresses::take_over( 3, array( 2 ) );
$GLOBALS['wpdb']->delete( 'wp_free_library_authors', array( 'id' => 2 ) );
people_assert( 3 === $addresses::find( 'j-carter' ) && 3 === $addresses::find( 'josiah-carter' ), 'and on again' );
people_assert( true === $addresses::forget( 3 ) && null === $addresses::find( 'j-carter' ), 'forgotten with the person' );

// Who may be the same.
$person = static fn( int $id, string $name, bool $confirmed = false, array $identifiers = array() ): array => array(
	'id'           => $id,
	'name'         => $name,
	'others'       => array(),
	'network'      => false,
	'organisation' => false,
	'confirmed'    => $confirmed,
	'identifiers'  => $identifiers,
);
$groups = static fn( array ...$people ): array => array_map( static fn( array $group ): string => $group['reason'] . ':' . implode( ',', $group['ids'] ), Free_Library_Same_Person::groups( $people ) );
people_assert( array( 'same_identifier:1,2' ) === $groups( $person( 1, 'Ada Quill', false, array( 'viaf' => '5' ) ), $person( 2, 'Basil Finch', false, array( 'viaf' => '5' ) ) ), 'the same identifier' );
people_assert( array() === $groups( $person( 1, 'Ada Quill', true ), $person( 2, 'Ada Quill', true ) ), 'two confirmed are two' );
people_assert( array( 'same_name:1,3' ) === $groups( $person( 1, 'Ada Quill', true ), $person( 2, 'Ada Quill', true ), $person( 3, 'Ada Quill' ) ), 'not even through a third' );
foreach ( array( 'wikidata', 'isni', 'orcid' ) as $scheme ) {
	people_assert( array() === $groups( $person( 1, 'Ada Quill', false, array( $scheme => 'a' ) ), $person( 2, 'Ada Quill', false, array( $scheme => 'b' ) ) ), "two values of {$scheme} are two people" );
}
people_assert( array( 'same_name:1,2' ) === $groups( $person( 1, 'Ada Quill', false, array( 'viaf' => '1' ) ), $person( 2, 'Ada Quill', false, array( 'viaf' => '2' ) ) ), 'VIAF may have two' );
people_assert( array( 'same_identifier:2,3' ) === $groups( $person( 1, 'Ada Quill', false, array( 'orcid' => 'a' ) ), $person( 2, 'Ada Quill', false, array( 'orcid' => 'b' ) ), $person( 3, 'A. Quill', false, array( 'orcid' => 'b' ) ) ), 'the identifier decides before the name' );

// Saving a person: what is omitted stays, and a name that is taken is not a new person by itself.
function sanitize_text_field( $value ) { return trim( (string) $value ); }
function sanitize_textarea_field( $value ) { return trim( (string) $value ); }
function sanitize_title( $value ) { return strtolower( str_replace( ' ', '-', (string) $value ) ); }
function wp_unslash( $value ) { return $value; }
function wp_kses_post( $value ) { return $value; }
function get_userdata( $id ) { return false; }
function free_library_decode_input( $value ) { return $value; }
function do_action( $hook ) {}
function rest_sanitize_boolean( $value ) { return is_string( $value ) ? ! in_array( strtolower( $value ), array( '', 'false', '0' ), true ) : (bool) $value; }
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-author-service.php';

$GLOBALS['wpdb']->pdo->exec( 'DROP TABLE wp_free_library_authors' );
$GLOBALS['wpdb']->pdo->exec( "CREATE TABLE wp_free_library_authors (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, slug TEXT, author_type TEXT, entity_type TEXT, is_structured INTEGER, honorific_prefix TEXT, first_name TEXT, middle_name TEXT, last_name_prefix TEXT, last_name TEXT, honorific_suffix TEXT, date_of_birth TEXT, date_of_death TEXT, network_user_id INTEGER, bio TEXT, override_bio INTEGER, photo_path TEXT, og_photo_path TEXT, override_photo INTEGER, certainty TEXT NOT NULL DEFAULT 'printed', certainty_note TEXT, date_created TEXT, date_modified TEXT)" );
$service = new Free_Library_Author_Service();
$stored  = static fn( int $id ): array => $GLOBALS['wpdb']->get_results( "SELECT * FROM wp_free_library_authors WHERE id = {$id}" )[0];

$first = $service->save_author_details( array( 'name' => 'Ada Quill', 'certainty' => 'confirmed', 'certainty_note' => 'Met in person.', 'identifiers' => array( 'viaf' => 'https://viaf.org/viaf/77' ) ), true );
people_assert( ! is_wp_error( $first ) && 'confirmed' === $stored( $first['id'] )['certainty'] && array( 'viaf' => '77' ) === $ids::of( array( $first['id'] ) )[ $first['id'] ], 'a new person with all three' );
$service->save_author_details( array( 'author_id' => $first['id'], 'name' => 'Ada Quill', 'bio' => 'Invented.' ) );
people_assert( 'confirmed' === $stored( $first['id'] )['certainty'] && 'Met in person.' === $stored( $first['id'] )['certainty_note'] && array() !== $ids::of( array( $first['id'] ) ), 'omitted fields stay' );
$service->save_author_details( array( 'author_id' => $first['id'], 'certainty_note' => '', 'identifiers' => array() ) );
people_assert( null === $stored( $first['id'] )['certainty_note'] || '' === $stored( $first['id'] )['certainty_note'], 'an empty note clears' );
people_assert( array() === $ids::of( array( $first['id'] ) ), 'an empty object clears' );

foreach ( array( array( 'certainty' => 'sure' ), array( 'certainty_note' => str_repeat( 'a', 2001 ) ), array( 'identifiers' => array( 'isbn' => '1' ) ), array( 'identifiers' => 'viaf' ) ) as $wrong ) {
	$answer = $service->save_author_details( array( 'author_id' => $first['id'] ) + $wrong );
	people_assert( is_wp_error( $answer ) && 400 === $answer->get_error_data()['status'], 'refused: ' . json_encode( $wrong ) );
}

$taken = $service->save_author_details( array( 'name' => 'Ada Quill' ), true );
people_assert( is_wp_error( $taken ) && 'author_name_exists' === $taken->get_error_code() && $first['id'] === $taken->get_error_data()['people'][0]['id'], 'a taken name is refused' );
foreach ( array( 'false', '0', 0, false ) as $no ) {
	people_assert( is_wp_error( $service->save_author_details( array( 'name' => 'Ada Quill', 'allow_same_name' => $no ), true ) ), 'a no stays a no: ' . json_encode( $no ) );
}
$second = $service->save_author_details( array( 'name' => 'Ada Quill', 'allow_same_name' => true ), true );
people_assert( ! is_wp_error( $second ) && $second['id'] !== $first['id'] && 'ada-quill-2' === $second['slug'], 'unless another person is meant' );
$again = $service->save_author_details( array( 'name' => 'Ada Quill', 'allow_same_name' => true, 'identifiers' => array( 'viaf' => '78' ) ), true );
people_assert( ! is_wp_error( $again ) && ! in_array( $again['id'], array( $first['id'], $second['id'] ), true ), 'also with identifiers, which need a transaction' );

// A corrected name has a new address; the old one still leads to the person.
$service->save_author_details( array( 'author_id' => $second['id'], 'name' => 'Adelaide Quill' ) );
people_assert( 'adelaide-quill' === $stored( $second['id'] )['slug'] && $second['id'] === Free_Library_Author_Addresses::find( 'ada-quill-2' ), 'the address before a rename' );
people_assert( null === Free_Library_Author_Addresses::find( 'ada-quill' ), 'an unchanged name leaves nothing behind' );
$other = $service->save_author_details( array( 'name' => 'Ada Quill 2' ), true );
people_assert( ! is_wp_error( $other ) && 'ada-quill-2-2' === $other['slug'] && $second['id'] === Free_Library_Author_Addresses::find( 'ada-quill-2' ), 'nobody else gets an address that leads to somebody' );
$service->save_author_details( array( 'author_id' => $second['id'], 'name' => 'Ada Quill 2' ) );
people_assert( 'ada-quill-2' === $stored( $second['id'] )['slug'], 'they themselves get it back' );

echo "People tests passed ({$checks} checks).\n";
