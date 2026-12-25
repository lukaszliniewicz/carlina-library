<?php
/**
 * Who has a page when contents lists name them, run against a real SQL engine.
 *
 * The rules are SQL predicates, so a stubbed database would only repeat them.
 * SQLite runs the queries as they are compiled; the few MySQL functions they
 * use are registered below.
 *
 * @package FreeLibrary\Tests
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );

function absint( $value ) { return abs( (int) $value ); }
function wp_parse_args( $args, $defaults ) { return array_merge( $defaults, $args ); }
function esc_sql( $value ) { return str_replace( "'", "''", (string) $value ); }
function get_option( $name, $fallback = false ) { return $GLOBALS['people_options'][ $name ] ?? $fallback; }
function get_current_user_id() { return 0; }
function current_user_can() { return false; }
function is_user_logged_in() { return false; }
function get_the_author_meta( $field, $user_id ) { return $GLOBALS['people_wp_bios'][ $user_id ] ?? ''; }
function wp_strip_all_tags( $value ) { return strip_tags( (string) $value ); }
function apply_filters( $hook, $value ) { return $value; }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function sanitize_key( $value ) { return strtolower( (string) $value ); }
function __( $value ) { return $value; }
final class WP_Error {
	public function __construct( public string $code = '' ) {}
}

// A host profile whose members choose who sees their biography.
function bp_is_active() { return true; }
function bp_get_profile_field_data( array $args ) { return $GLOBALS['people_profile_bios'][ $args['user_id'] ] ?? ''; }
function xprofile_get_field_id_from_name() { return 5; }
function xprofile_get_field_visibility_level( $field_id, $owner_id ) { return $GLOBALS['people_bio_levels'][ $owner_id ] ?? 'public'; }
function bp_xprofile_get_hidden_field_types_for_user() { return array(); }
function bp_xprofile_get_hidden_fields_for_user() { return array(); }
function bp_xprofile_get_groups() { return array( (object) array( 'fields' => array( (object) array( 'id' => 1, 'type' => 'textbox' ) ) ) ); }
function add_filter() {}
function remove_filter() {}

final class Free_Library_Database {
	public static function instance(): self { return new self(); }
	public function get_table_name( $name ) { return 'wp_' . $name; }
}

/** The part of wpdb these readers use, over SQLite. */
final class People_WPDB {
	public string $last_error = '';
	public PDO $pdo;

	public function __construct() {
		$this->pdo = new PDO( 'sqlite::memory:' );
		$this->pdo->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );
		$this->pdo->sqliteCreateFunction( 'regexp', static fn( $pattern, $value ) => (int) preg_match( '~' . $pattern . '~', (string) $value ) );
		$this->pdo->sqliteCreateFunction( 'if', static fn( $condition, $then, $other ) => $condition ? $then : $other );
		$this->pdo->sqliteCreateFunction(
			'json_contains_path',
			static fn( $json, $mode, $path ) => (int) array_key_exists( substr( $path, 2 ), (array) json_decode( $json, true ) )
		);
	}

	public function prepare( $query, ...$args ) {
		$args = isset( $args[0] ) && is_array( $args[0] ) ? $args[0] : $args;
		return preg_replace_callback(
			'/%[dsi]/',
			function ( $match ) use ( &$args ) {
				$value = array_shift( $args );
				return '%d' === $match[0] ? (string) (int) $value : ( '%i' === $match[0] ? $value : $this->pdo->quote( $value ) );
			},
			$query
		);
	}

	public function get_results( $query, $output = null ) {
		return $this->pdo->query( $query )->fetchAll( ARRAY_A === $output ? PDO::FETCH_ASSOC : PDO::FETCH_OBJ );
	}

	public function get_var( $query ) {
		$value = $this->pdo->query( $query )->fetchColumn();
		return false === $value ? null : $value;
	}
}

$GLOBALS['wpdb'] = new People_WPDB();
$db              = $GLOBALS['wpdb']->pdo;

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-author-page-rule.php';

foreach (
	array(
		'authors (id INTEGER PRIMARY KEY, name, slug, author_type, override_bio, network_user_id, bio)',
		'items (id INTEGER PRIMARY KEY, parent_id DEFAULT 0, status DEFAULT \'publish\', visibility DEFAULT \'public\', is_unlisted DEFAULT 0, access_level DEFAULT \'public\', lms_mode DEFAULT 0, extra_data, date_modified)',
		'terms (term_id, taxonomy, show_in_catalogue, is_subsidiary)',
		'term_relationships (item_id, term_id)',
		'item_author_relationships (item_id, author_id, author_role)',
		'item_versions (id INTEGER PRIMARY KEY, item_id, readiness_status, source_metadata)',
		'version_toc_authors (version_id, toc_entry_id, author_id, entry_state)',
		'version_tocs (version_id INTEGER PRIMARY KEY, published_content_hash)',
		'version_toc_entries (version_id, toc_entry_id, content_hash, UNIQUE (version_id, toc_entry_id))',
		'author_aliases (author_id, alias_name)',
	) as $table
) {
	$db->exec( 'CREATE TABLE wp_' . $table );
}

$insert = static function ( string $table, array $row ) use ( $db ): void {
	$statement = $db->prepare( 'INSERT INTO wp_' . $table . ' (' . implode( ',', array_keys( $row ) ) . ') VALUES (' . implode( ',', array_fill( 0, count( $row ), '?' ) ) . ')' );
	// Untyped SQLite columns keep what is bound, and text '1' is not 1.
	foreach ( array_values( $row ) as $position => $value ) {
		$statement->bindValue( $position + 1, $value, is_int( $value ) ? PDO::PARAM_INT : PDO::PARAM_STR );
	}
	$statement->execute();
};
// Term 1 is a book, term 2 an issue, which is listed only under its periodical.
$insert( 'terms', array( 'term_id' => 1, 'taxonomy' => 'type', 'show_in_catalogue' => 1, 'is_subsidiary' => 0 ) );
$insert( 'terms', array( 'term_id' => 2, 'taxonomy' => 'type', 'show_in_catalogue' => 0, 'is_subsidiary' => 1 ) );

$item = static function ( int $id, array $fields = array(), int $type = 1 ) use ( $insert ): void {
	$insert( 'items', array_merge( array( 'id' => $id, 'date_modified' => '2026-01-01 00:00:00' ), $fields ) );
	$insert( 'term_relationships', array( 'item_id' => $id, 'term_id' => $type ) );
};
$version = static function ( int $id, int $item_id, array $fields = array() ) use ( $insert ): void {
	$insert( 'item_versions', array_merge( array( 'id' => $id, 'item_id' => $item_id, 'readiness_status' => 'ready' ), $fields ) );
	$insert( 'version_tocs', array( 'version_id' => $id, 'published_content_hash' => 'list-' . $id ) );
};
$person = static function ( int $id, string $slug, array $fields = array() ) use ( $insert ): void {
	$insert( 'authors', array_merge( array( 'id' => $id, 'name' => $slug, 'slug' => $slug, 'author_type' => 'custom', 'override_bio' => 0, 'network_user_id' => 0, 'bio' => '' ), $fields ) );
};
// The index has a row for each entry of the list its item shows.
$entry = static function ( int $author_id, int $version_id, string $entry_id = 'toc_a', string $state = 'published', string $indexed = '' ) use ( $db, $insert ): void {
	$insert( 'version_toc_authors', array( 'author_id' => $author_id, 'version_id' => $version_id, 'toc_entry_id' => $entry_id, 'entry_state' => $state ) );
	if ( 'none' !== $indexed ) {
		$db->exec( "INSERT OR IGNORE INTO wp_version_toc_entries VALUES ({$version_id}, '{$entry_id}', '" . ( '' === $indexed ? 'list-' . $version_id : $indexed ) . "')" );
	}
};

$item( 1 );
$version( 1, 1 );
$version( 2, 1 ); // The EPUB of the same volume.
$item( 2, array( 'access_level' => 'members' ) );
$item( 3, array( 'visibility' => 'private' ) );
$item( 4, array( 'is_unlisted' => 1 ) );
$item( 5, array( 'status' => 'draft' ) );
$item( 6, array( 'lms_mode' => 1, 'extra_data' => '{"lms_course_id":4,"lms_sync_mode":"owned"}' ) );
$item( 7, array( 'visibility' => 'private' ) ); // A private periodical.
$item( 8, array( 'parent_id' => 7 ), 2 );
foreach ( array( 2, 3, 4, 5, 6, 8 ) as $item_id ) {
	$version( 10 + $item_id, $item_id );
}
$item( 9 );
$version( 19, 9, array( 'source_metadata' => '{"reader_withdrawal_v1":{}}' ) );
$version( 20, 9, array( 'readiness_status' => 'superseded' ) );

$person( 1, 'one-entry' );
$entry( 1, 1 );
$entry( 1, 2, 'epub-toc-a', 'published', 'none' ); // The same paper in the other file.
foreach ( array( 2 => 12, 3 => 13, 4 => 14, 5 => 15, 6 => 16, 7 => 18, 8 => 19 ) as $author_id => $version_id ) {
	$person( $author_id, 'hidden-' . $author_id, array( 'bio' => 'A biography' ) );
	$entry( $author_id, $version_id );
}
$entry( 8, 20 );
$person( 9, 'credited-and-listed' );
$insert( 'item_author_relationships', array( 'item_id' => 1, 'author_id' => 9, 'author_role' => 'author' ) );
$insert( 'item_author_relationships', array( 'item_id' => 1, 'author_id' => 9, 'author_role' => 'editor' ) );
$entry( 9, 1 );
$person( 10, 'two-entries' );
$entry( 10, 1, 'toc_a' );
$entry( 10, 1, 'toc_b' );
$person( 11, 'own-biography', array( 'bio' => 'Born in 1844.' ) );
$entry( 11, 1 );
$person( 12, 'public-profile', array( 'author_type' => 'network', 'network_user_id' => 100 ) );
$entry( 12, 1 );
$person( 13, 'hidden-profile', array( 'author_type' => 'network', 'network_user_id' => 101, 'bio' => 'A stored copy the page does not show.' ) );
$entry( 13, 1 );
$person( 20, 'emptied-biography', array( 'bio' => '<p><br></p>' ) );
$entry( 20, 1 );
$person( 14, 'draft-list-only', array( 'bio' => 'A biography' ) );
$entry( 14, 1, 'toc_a', 'draft' );
$person( 15, 'unshown-list-only', array( 'bio' => 'A biography' ) );
$entry( 15, 1, 'toc_c', 'published', 'none' );
$person( 16, 'former-list-only', array( 'bio' => 'A biography' ) );
$entry( 16, 1, 'toc_d', 'published', 'an earlier list' );
$GLOBALS['people_profile_bios'] = array( 100 => 'Writes on liberty.', 101 => 'For friends only.' );
$GLOBALS['people_bio_levels']   = array( 101 => 'friends' );

$failures = 0;
$check    = static function ( bool $condition, string $label ) use ( &$failures ): void {
	if ( ! $condition ) {
		++$failures;
		fwrite( STDERR, "FAIL: {$label}\n" );
	}
};

$wpdb = $GLOBALS['wpdb'];
$spec = Free_Library_Policy_Service::begin_anonymous_index_query( array( 'top_level' => false ) );
$run  = static fn( array $query ) => $wpdb->get_results( $wpdb->prepare( $query['sql'], $query['params'] ), ARRAY_A );

// Between an update of the plugin and its upgrade the index has no table.
$db->exec( 'ALTER TABLE wp_version_toc_entries RENAME TO away' );
$check( array( 'credited-and-listed' ) === array_column( $run( $spec->author_query( 500 ) ), 'slug' ), 'without an index the list holds those whom items credit' );
$db->exec( 'ALTER TABLE away RENAME TO wp_version_toc_entries' );
$GLOBALS['people_options']['free_library_contents_index_ready'] = 1;

$listed = $run( $spec->author_query( 500 ) );
$counts = array_column( $listed, 'public_item_count', 'slug' );
ksort( $counts );
$expected = array( 'credited-and-listed' => 1, 'emptied-biography' => 0, 'hidden-profile' => 0, 'one-entry' => 0, 'own-biography' => 0, 'public-profile' => 0, 'two-entries' => 0 );
$check(
	$expected === array_map( 'intval', $counts ),
	'the list holds those a reader can find, once each, and counts credited items only: ' . json_encode( $counts )
);
$exists = $wpdb->get_results( 'SELECT slug FROM wp_authors WHERE ' . $spec->author_exists_predicate( 'wp_authors' ) . ' ORDER BY slug', ARRAY_A );
$check( array_keys( $expected ) === array_column( $exists, 'slug' ), 'the directory follows the same rule as the list' );

$with_biography = Free_Library_Author_Page_Rule::visible_profile_biographies( $spec );
$check( array( 12 ) === $with_biography, 'only a profile biography the reader may see is one' );
$sitemap = array_column( $run( $spec->author_sitemap_query( 100, 0, $with_biography ) ), 'slug' );
sort( $sitemap );
$check( array( 'credited-and-listed', 'own-biography', 'public-profile', 'two-entries' ) === $sitemap, 'the sitemap leaves out thin pages: ' . implode( ', ', $sitemap ) );
$counted = $run( $spec->author_count_query( $with_biography ) );
$check( count( $sitemap ) === (int) $counted[0]['public_author_count'], 'the count equals the sitemap' );
foreach ( range( 1, 16 ) as $author_id ) {
	$slug = (string) $wpdb->get_var( 'SELECT slug FROM wp_authors WHERE id = ' . $author_id );
	$check( in_array( $slug, $sitemap, true ) === Free_Library_Author_Page_Rule::is_indexable( $author_id ), 'robots and sitemap agree on ' . $slug );
}

// The host filters Library results again with its own matcher.
final class IARF_Search_Access_Context {
	public function has_member_access() { return false; }
	public function is_admin() { return false; }
}
final class IARF_Search_Query {
	public function __construct( private string $term = '' ) {}
	public function scope() { return 'global'; }
	public function include_terms() { return array( $this->term ); }
	public function exact_phrases() { return array(); }
	public function excluded_terms() { return array(); }
	public function normalized() { return $this->term; }
	public function matches( ...$texts ) { return false !== stripos( implode( ' ', $texts ), $this->term ); }
	public function score( $title ) { return false !== stripos( $title, $this->term ) ? 2 : 1; }
	public function smart_excerpt( $text ) { return $text; }
}
class IARF_Search_Provider_Base {
	protected function result( array $values ) { return $values; }
}
final class Free_Library_Item_Read_Service {
	public function get_search_items() {
		return array(
			'data'           => array( array( 'id' => 1, 'title' => 'Proceedings', 'slug' => 'proceedings', 'permalink' => 'https://example.test/p/', 'authors_full' => array( array( 'display_name' => 'J. E. C.' ) ) ) ),
			'_lms_authority' => array( 'item_kinds' => array( 1 => 'standalone' ) ),
		);
	}
}
function free_library_product_name() { return 'Library'; }
function free_library_get_item_permalink( $slug ) { return 'https://example.test/' . $slug; }
$insert( 'author_aliases', array( 'author_id' => 9, 'alias_name' => 'Aliased Writer' ) );
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-network-search-provider.php';
foreach ( array( 'aliased writer' => 'an alias', 'credited-and-listed' => 'the person\'s own name' ) as $term => $what ) {
	$found = ( new Free_Library_Network_Search_Provider() )->search( new IARF_Search_Query( $term ), new IARF_Search_Access_Context() );
	$check( 1 === count( $found ) && 1 === $found[0]['score'], "the host filter keeps a hit on {$what}, below a title hit" );
	$check( 'J. E. C.' === ( $found[0]['meta'] ?? '' ), 'the printed name is still what is shown' );
}

if ( $failures ) {
	exit( 1 );
}
echo "People from contents lists tests passed.\n";
