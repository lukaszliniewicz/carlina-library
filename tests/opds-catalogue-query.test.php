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
