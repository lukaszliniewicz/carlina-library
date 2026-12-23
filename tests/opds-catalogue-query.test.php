<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Standalone contract beside the item-read fixture it reuses.
/**
 * The reading-app filter of the catalogue query, and which files count as documents.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

$GLOBALS['item_read_policy_fixture_only'] = true;
require_once __DIR__ . '/item-read-policy-boundary-regression.php';
unset( $GLOBALS['item_read_policy_fixture_only'] );

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-version-withdrawal.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-document-files.php';

if ( ! function_exists( 'esc_sql' ) ) {
	/**
	 * As WordPress escapes a fixed word.
	 *
	 * @param string $value Word.
	 * @return string
	 */
	function esc_sql( $value ) {
		return addslashes( (string) $value );
	}
}

if ( ! function_exists( 'absint' ) ) {
	/**
	 * As WordPress does it.
	 *
	 * @param mixed $value Number.
	 * @return int
	 */
	function absint( $value ) {
		return abs( (int) $value );
	}
}

/**
 * Stop at the first broken promise.
 *
 * @param bool   $condition Whether it holds.
 * @param string $message   What should hold.
 */
function opds_query_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "OPDS catalogue query: {$message}\n" );
		exit( 1 );
	}
}

/**
 * The catalogue SELECT among the recorded queries.
 *
 * @return string
 */
function opds_query_catalogue_sql(): string {
	foreach ( $GLOBALS['wpdb']->queries as $query ) {
		if ( str_starts_with( $query, 'SELECT DISTINCT i.* FROM' ) ) {
			return $query;
		}
	}
	return '';
}

// A request cannot select the filter, however it spells the parameters.
$GLOBALS['wpdb'] = new Item_Read_Policy_DB();
( new Free_Library_Item_Read_Service() )->get_items(
	array(
		'with_document_file' => '1',
		'include_parts'      => '1',
	)
);
$public_sql = opds_query_catalogue_sql();
opds_query_assert( str_contains( $public_sql, 'i.parent_id = 0' ), 'a plain REST list still leaves parts out' );
opds_query_assert( ! str_contains( $public_sql, 'item_versions fv' ), 'request parameters do not add the document filter' );

$GLOBALS['wpdb']                  = new Item_Read_Policy_DB();
$GLOBALS['wpdb']->catalogue_roots = array(
	item_read_policy_item(
		array(
			'id'        => 5,
			'parent_id' => 1,
		)
	),
);
$result = ( new Free_Library_Item_Read_Service() )->get_document_file_items( array( 'per_page' => 30 ) );
$sql    = opds_query_catalogue_sql();
opds_query_assert( is_array( $result ) && isset( $result['rows'][5] ) && 1 === (int) $result['rows'][5]->parent_id, 'the stored rows come back keyed by ID' );
opds_query_assert( str_contains( $sql, 'item_versions fv' ), 'works without a document file are filtered in the query' );
opds_query_assert( ! str_contains( $sql, 'i.parent_id = 0' ), 'parts of larger works are listed' );
opds_query_assert( str_contains( $sql, "fv.version_role IN ('main','translated_document')" ), 'only the work and its translations count' );
opds_query_assert( str_contains( $sql, "fv.source_type IN ('local_file','media_library_id','google_drive','source_object')" ), 'outside addresses do not count' );
opds_query_assert( str_contains( $sql, "fv.readiness_status = 'ready'" ) && str_contains( $sql, 'replaced_by' ) && str_contains( $sql, 'reader_withdrawal_v1' ), 'unready, replaced and withdrawn files do not count' );
opds_query_assert( str_contains( $sql, "'epub'" ) && ! str_contains( $sql, "'mp3'" ) && str_contains( $sql, "i.status = 'publish'" ) && str_contains( $sql, 'i.is_unlisted = 0' ), 'document formats only, under the catalogue rules' );

// Course works are left out by a lookup of their own. When it fails, there is no list instead of a shorter one.
$GLOBALS['wpdb']              = new class() extends Item_Read_Policy_DB {
	// WordPress forgets an error with the next query.
	public function get_results( $query, $format = null ): array {
		$this->last_error = '';
		return parent::get_results( $query, $format );
	}
};
$GLOBALS['wpdb']->read_faults = array( 'SELECT DISTINCT i.id, i.lms_mode' => 'lost' );
$service                      = new Free_Library_Item_Read_Service();
opds_query_assert( is_wp_error( $service->get_document_file_items( array() ) ) && is_wp_error( $service->get_document_file_ids( array() ) ), 'a failed lookup of course works is reported' );
opds_query_assert( ! is_wp_error( $service->get_items( array() ) ), 'the website keeps its own rule' );

// "All titles" sorts a part by the name it is shown under, in the one query.
$GLOBALS['wpdb'] = new Item_Read_Policy_DB();
$service         = new Free_Library_Item_Read_Service();
$service->get_document_file_items(
	array(
		'orderby'          => 'title',
		'order'            => 'asc',
		'content_category' => 'peace',
	)
);
$titled = implode( "\n", $GLOBALS['wpdb']->queries );
opds_query_assert( str_contains( $titled, "CONCAT(p_shown.title, ': ', i.title)" ) && str_contains( $titled, 'ORDER BY shown_title ASC, i.id ASC' ), 'a part is sorted as "Whole: part"' );
opds_query_assert( 1 === preg_match( '/SELECT COUNT\(DISTINCT i\.id\) FROM wp_free_library_items i LEFT JOIN wp_free_library_items p_author_parent ON .+ INNER JOIN .+ WHERE /s', $titled ) && ! preg_match( '/SELECT COUNT[^\n]*p_shown/', $titled ), 'the count keeps the joins and leaves the title out' );
$GLOBALS['wpdb'] = new Item_Read_Policy_DB();
$service->get_items(
	array(
		'orderby'          => 'title',
		'attributed_works' => '1',
		'with_whole'       => '1',
		'downloadable'     => '1',
		'topic_id'         => '3',
		'parts_of'         => array( 1 ),
	)
);
$public_sql = implode( "\n", $GLOBALS['wpdb']->queries );
opds_query_assert( ! str_contains( $public_sql, 'shown_title' ) && str_contains( $public_sql, 'i.parent_id = 0' ) && ! str_contains( $public_sql, 'p_author_parent' ) && ! str_contains( $public_sql, 'tr_topic' ), 'none of it can be asked for over REST' );

// The groups are read over the same catalogue query, so the same rules decide.
$GLOBALS['wpdb'] = new Item_Read_Policy_DB();
$service->get_document_file_authors( 2, 30 );
$service->get_document_file_term_ids();
$service->get_document_file_ids( array( 'include' => array( 5, 6 ) ) );
$service->get_document_file_ids( array( 'topic_id' => 3 ), 1 );
list( $authors, $count, $terms, $whole_terms, $chosen, $topic ) = array_values( array_filter( $GLOBALS['wpdb']->queries, static fn( $query ) => str_contains( $query, 'item_versions fv' ) && ! str_starts_with( $query, 'SELECT DISTINCT i.id, i.lms_mode' ) ) );
foreach ( array( $authors, $count, $terms, $whole_terms, $chosen, $topic ) as $query ) {
	opds_query_assert( str_contains( $query, "i.status = 'publish'" ) && str_contains( $query, 'i.is_unlisted = 0' ) !== str_contains( $query, 'i.id IN (5,6)' ) && str_contains( $query, "i.visibility = 'public'" ), 'publication, listing and visibility rules apply to every group' );
}
opds_query_assert( str_starts_with( $authors, 'SELECT DISTINCT a_list.id, a_list.name FROM' ) && str_contains( $authors, 'p_author_parent' ) && str_ends_with( $authors, 'ORDER BY a_list.name ASC, a_list.id ASC LIMIT 30 OFFSET 30' ), 'authors by name, paged, as their pages attribute works' );
opds_query_assert( str_starts_with( $count, 'SELECT COUNT(DISTINCT a_list.id) AS total FROM' ), 'authors are counted over the same works' );
opds_query_assert( str_starts_with( $terms, 'SELECT DISTINCT tr_list.term_id FROM' ) && str_contains( $terms, 'show_in_catalogue = 1' ), 'topics come from catalogued works' );
opds_query_assert( str_contains( $terms, 'tr_list.item_id = i.id' ) && str_contains( $whole_terms, 'tr_list.item_id = p_author_parent.id' ), 'and from the wholes of listed parts' );
opds_query_assert( str_contains( $topic, 'tr_topic.item_id = i.id AND tr_topic.term_id = 3' ) && str_contains( $topic, 'tr_whole_topic.item_id = p_author_parent.id AND tr_whole_topic.term_id = 3' ) && str_ends_with( $topic, 'LIMIT 1' ), 'a topic is chosen by ID, for parts by their whole too' );

// The whole of a part counts only if this person would find it in the catalogue.
$whole = '/ LEFT JOIN wp_free_library_items p_author_parent ON p_author_parent\.id = i\.parent_id AND p_author_parent\.parent_id = 0 AND p_author_parent\.status = \'publish\''
	. ' AND p_author_parent\.is_unlisted = 0 AND \(p_author_parent\.visibility = \'public\'\) AND COALESCE\(p_author_parent\.access_level, \'\'\) IN .+t_author_parent\.show_in_catalogue = 1/s';
// A part of a type the catalogue hides, such as an issue of a periodical, is listed where such a whole has no file.
$issues = '/ OR \(p_author_parent\.id IS NOT NULL AND NOT EXISTS \(\s+SELECT 1 FROM wp_free_library_item_versions fv\s+WHERE fv\.item_id = p_author_parent\.id/';
foreach ( array( $terms, $whole_terms, $topic ) as $query ) {
	opds_query_assert( 1 === preg_match( $whole, $query ) && 1 === preg_match( $issues, $query ), 'issues are listed through their periodical' );
}
opds_query_assert( ! str_contains( $authors, 'fv.item_id = p_author_parent.id' ) && ! str_contains( $chosen, 'p_author_parent' ), 'an author keeps every part, and a chosen work needs no whole' );
$GLOBALS['wpdb'] = new Item_Read_Policy_DB();
$service->get_document_file_items( array( 'search_terms' => 'peace', 'search_exclude' => 'war' ) );
$searched = opds_query_catalogue_sql();
opds_query_assert( str_contains( $searched, " OR COALESCE(p_author_parent.title, '') LIKE '%peace%' OR " ) && str_contains( $searched, " AND COALESCE(p_author_parent.title, '') NOT LIKE '%war%' AND " ), 'a part is found, and left out, by the title of its whole' );
$GLOBALS['wpdb'] = new Item_Read_Policy_DB();
$service->get_items( array( 'search_terms' => 'peace' ) );
opds_query_assert( str_contains( opds_query_catalogue_sql(), "LIKE '%peace%'" ) && ! str_contains( opds_query_catalogue_sql(), 'p_author_parent' ), 'the website searches as before' );
// Not knowing which items belong to courses costs the parts, not the whole feed.
$ownership = new ReflectionProperty( Free_Library_Anonymous_Index_Query_Spec::class, 'marker_scan' );
$known     = $ownership->getValue();
$ownership->setValue( null, array( 'ready' => false, 'failed' => true, 'linked_ids' => array() ) );
$GLOBALS['wpdb'] = new Item_Read_Policy_DB();
$list            = $service->get_document_file_items( array() );
opds_query_assert( ! is_wp_error( $list ) && str_contains( opds_query_catalogue_sql(), ' LEFT JOIN wp_free_library_items p_author_parent ON 1 = 0 ' ), 'works that stand by themselves stay listed' );
$ownership->setValue( null, $known );

// A visitor's lists hold what a visitor may download, not all that the catalogue shows.
$levels = static function ( string $method, string $files, bool $member = false ) use ( $service ): array {
	$GLOBALS['item_read_policy_state']['options']['free_library_access_visibility'] = $files;
	$GLOBALS['item_read_policy_state']['member_access']                            = $member;
	$GLOBALS['wpdb'] = new Item_Read_Policy_DB();
	$service->$method( array() );
	preg_match_all( '/ AND \(?COALESCE\(i\.access_level, \'\'\) IN \(([^)]*)\)/', opds_query_catalogue_sql(), $found );
	return $found[1];
};
$shown = "'default', '', 'public', 'public_view_private_access'";
opds_query_assert( array( $shown, "'default', '', 'public'" ) === $levels( 'get_document_file_items', 'public' ), 'with public files, a visitor gets all but what is only shown' );
opds_query_assert( array( $shown, "'public'" ) === $levels( 'get_document_file_items', 'members_only' ), 'with files for members, only what is public by itself' );
opds_query_assert( array() === $levels( 'get_document_file_items', 'members_only', true ) && array( $shown ) === $levels( 'get_items', 'members_only' ), 'members, and the website\'s own lists, are not narrowed' );
$GLOBALS['item_read_policy_state']['member_access'] = false;
unset( $GLOBALS['item_read_policy_state']['options']['free_library_access_visibility'] );

$GLOBALS['wpdb'] = new Item_Read_Policy_DB();
$service->get_document_file_choice( array( 7, 8 ) );
$choice = array_values( array_filter( $GLOBALS['wpdb']->queries, static fn( $query ) => str_contains( $query, 'item_versions fv' ) && ! str_starts_with( $query, 'SELECT DISTINCT i.id, i.lms_mode' ) ) );
opds_query_assert( 2 === count( $choice ) && str_contains( $choice[0], 'i.id IN (7,8)' ) && 1 === preg_match( '/p_author_parent\.id IN \(7,8\) AND NOT EXISTS \(\s+SELECT 1 FROM wp_free_library_item_versions fv\s+WHERE fv\.item_id = p_author_parent\.id/', $choice[1] ) && str_ends_with( $choice[1], 'ORDER BY i.menu_order ASC, i.id ASC' ), 'chosen works without a file are looked up by their parts' );

$formats = array(
	array( 'pdf', 'a.pdf', 'pdf' ),
	array( 'EPUB', '', 'epub' ),
	array( 'application/epub+zip', '', 'epub' ),
	array( 'text/plain; charset=utf-8', '', 'txt' ),
	array( 'text', 'notes.md', 'txt' ),
	array( '', 'book.fb2.enc', 'fb2' ),
	array( 'file', 'comic.CBZ', 'cbz' ),
	array( 'url', 'a.pdf', null ),
	array( 'mp3', 'a.pdf', null ),
	array( 'text/vtt', 'a.vtt', null ),
);
foreach ( $formats as list( $type, $name, $expected ) ) {
	opds_query_assert( Free_Library_Document_Files::format_of( $type, $name ) === $expected, "format of '{$type}' '{$name}'" );
}
$offered = array(
	'version_role'      => 'main',
	'source_type'       => 'local_file',
	'readiness_status'  => 'ready',
	'file_type'         => 'pdf',
	'original_filename' => 'a.pdf',
);
opds_query_assert( Free_Library_Document_Files::is_offered( $offered ), 'a ready stored PDF is offered' );
foreach ( array(
	array( 'version_role' => 'subtitle' ),
	array( 'source_type' => 'url' ),
	array( 'source_type' => 'youtube' ),
	array( 'readiness_status' => 'processing' ),
	array( 'superseded_by' => 9 ),
	array( 'source_metadata' => '{"epub_replacement":{"replaced_by":9}}' ),
	array( 'source_metadata' => '{"reader_withdrawal_v1":{}}' ),
) as $change ) {
	opds_query_assert( ! Free_Library_Document_Files::is_offered( $change + $offered ), 'not offered: ' . (string) json_encode( $change ) );
}

echo "OPDS catalogue query and file rules passed.\n";
