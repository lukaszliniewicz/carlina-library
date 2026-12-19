<?php
/**
 * Shared reader-link semantics and the MCP reader_link read resource.
 *
 * @package FreeLibraryTests
 */

require __DIR__ . '/mcp-server.test.php';

$reader_link_fixture = json_decode( (string) file_get_contents( __DIR__ . '/fixtures/reader-links.json' ), true );
mcp_assert( is_array( $reader_link_fixture ) && isset( $reader_link_fixture['version_id'], $reader_link_fixture['cases'] ), 'The shared reader-link fixture should decode.' );
$reader_link_share_path = new ReflectionMethod( 'Free_Library_MCP_Server', 'reader_link_share_path' );
$reader_link_is_toc_id  = new ReflectionMethod( 'Free_Library_MCP_Server', 'reader_link_is_toc_id' );
$reader_link_is_cfi     = new ReflectionMethod( 'Free_Library_MCP_Server', 'reader_link_is_cfi' );
foreach ( $reader_link_fixture['cases'] as $reader_link_case ) {
	$reader_link_path = $reader_link_share_path->invoke( null, $reader_link_fixture['version_id'], $reader_link_case['locator'], $reader_link_case['toc_id'] );
	mcp_assert(
		$reader_link_case['path'] === $reader_link_path,
		'The PHP reader path should match the shared fixture case ' . $reader_link_case['name'] . ': ' . $reader_link_path
	);
}
mcp_assert( true === $reader_link_is_toc_id->invoke( null, 'toc_' . str_repeat( 'a', 24 ) ) && false === $reader_link_is_toc_id->invoke( null, 'https://outside.example' ), 'TOC identifiers should follow the finite published shape.' );
mcp_assert( false === $reader_link_is_cfi->invoke( null, "epubcfi(/6/2!/4/2:1)\n" ) && true === $reader_link_is_cfi->invoke( null, 'epubcfi(/6/2!/4/2:1)' ), 'CFIs should reject control characters and accept the ordinary form.' );

$reader_toc_id = 'toc_' . str_repeat( 'a', 24 );
$reader_toc    = array(
	array(
		'id'       => $reader_toc_id,
		'label'    => 'Chapter 2',
		'target'   => array(
			'type'       => 'pdf',
			'page'       => 12,
			'page_label' => 'xii',
		),
		'children' => array(
			array(
				'id'       => 'pdf-outline-0-2-1',
				'label'    => 'A section',
				'target'   => array(
					'type' => 'pdf',
					'page' => 12,
				),
				'children' => array(),
			),
		),
	),
	array(
		'id'       => 'pdf-outline-0-5',
		'label'    => 'Appendix',
		'target'   => array(
			'type'       => 'pdf',
			'page'       => 5,
			'page_label' => '300',
		),
		'children' => array(),
	),
	array(
		'id'       => 'epub-toc-0-1',
		'label'    => 'Chapter 3',
		'target'   => array(
			'type' => 'epub',
			'href' => 'chapter3.xhtml#start',
		),
		'children' => array(),
	),
);

$reader_link_descriptor = static function ( $versions, $title = 'A book' ) {
	return array(
		'item_id'  => 42,
		'title'    => $title,
		'versions' => $versions,
	);
};
$reader_version_payload = static function ( $id, $format, $toc, $available = null, $title = 'A book' ) {
	return array(
		'asset_url'          => 'https://library.example.org/wp-json/free-library/v1/reader/assets/' . $id . '?media_cap=x',
		'format'             => $format,
		'item'               => array(
			'id'    => 42,
			'title' => $title,
		),
		'version'            => array( 'id' => $id ),
		'available_versions' => null === $available ? array( array( 'id' => $id, 'is_primary' => true, 'format' => $format ) ) : $available,
		'toc'                => $toc,
	);
};

$reader_link_call = static function ( $arguments ) use ( $server ) {
	return $server->handle_post(
		mcp_request(
			array(
				'jsonrpc' => '2.0',
				'id'      => 'reader-link-' . md5( (string) wp_json_encode( $arguments ) ),
				'method'  => 'tools/call',
				'params'  => array( 'name' => 'library_get', 'arguments' => $arguments ),
			)
		)
	)->get_data()['result'];
};
$reader_link_error_code = static function ( $result ) {
	return true === $result['isError'] ? (string) ( $result['structuredContent']['data']['code'] ?? '' ) : '';
};

$GLOBALS['mcp_test_rest_fixtures'] = array(
	$reader_link_descriptor(
		array(
			array(
				'id'         => 41,
				'reader_url' => 'https://library.example.org/catalogue/reader/41',
			),
		)
	),
	$reader_version_payload( 41, 'pdf', $reader_toc ),
);
$reader_page_result = $reader_link_call(
	array(
		'resource' => 'reader_link',
		'id'       => 42,
		'params'   => array( 'reader_page' => 12 ),
	)
);
$reader_page_data = $reader_page_result['structuredContent']['data'] ?? array();
mcp_assert( false === $reader_page_result['isError'], 'A readable PDF page should produce a reader link.' );
mcp_assert( 'https://library.example.org/catalogue/reader/41?reader_page=12' === ( $reader_page_data['url'] ?? '' ), 'The reader link should be absolute and carry the scan page as reader_page.' );
mcp_assert( 12 === ( $reader_page_data['page'] ?? null ) && 'xii' === ( $reader_page_data['printed_page_label'] ?? null ), 'A page covered by the published TOC should report its scan page and printed label.' );
mcp_assert( 'pdf' === ( $reader_page_data['format'] ?? '' ) && 41 === ( $reader_page_data['version_id'] ?? null ) && 42 === ( $reader_page_data['item_id'] ?? null ) && 'A book' === ( $reader_page_data['item_title'] ?? '' ), 'The reader link should report the resolved item, version and format.' );
mcp_assert( 'pdf-outline-0-2-1' === ( $reader_page_data['toc_id'] ?? '' ) && 'A section' === ( $reader_page_data['toc_label'] ?? '' ), 'The deepest TOC entry for a page should supply its id and label.' );

$GLOBALS['mcp_test_rest_fixtures'] = array(
	$reader_link_descriptor(
		array(
			array(
				'id'         => 41,
				'reader_url' => 'https://library.example.org/catalogue/reader/41',
			),
		)
	),
	$reader_version_payload( 41, 'pdf', $reader_toc ),
);
$printed_number_result = $reader_link_call(
	array(
		'resource' => 'reader_link',
		'id'       => 42,
		'params'   => array( 'reader_page' => 300 ),
	)
);
$printed_number_data = $printed_number_result['structuredContent']['data'] ?? array();
mcp_assert( 300 === ( $printed_number_data['page'] ?? null ) && array_key_exists( 'printed_page_label', $printed_number_data ) && null === $printed_number_data['printed_page_label'], 'A printed page number is never reinterpreted as the scan page the TOC maps it to.' );

$GLOBALS['mcp_test_rest_fixtures'] = array(
	$reader_link_descriptor(
		array(
			array(
				'id'         => 41,
				'reader_url' => 'https://library.example.org/catalogue/reader/41',
			),
		)
	),
	$reader_version_payload( 41, 'pdf', $reader_toc ),
);
$reader_toc_result = $reader_link_call(
	array(
		'resource' => 'reader_link',
		'id'       => 42,
		'params'   => array( 'toc' => $reader_toc_id ),
	)
);
$reader_toc_data = $reader_toc_result['structuredContent']['data'] ?? array();
mcp_assert( false === $reader_toc_result['isError'], 'A published TOC entry should produce a reader link.' );
mcp_assert( 'https://library.example.org/catalogue/reader/41?toc=' . $reader_toc_id === ( $reader_toc_data['url'] ?? '' ), 'A TOC locator should win over the entry page in the reader address.' );
mcp_assert( 12 === ( $reader_toc_data['page'] ?? null ) && 'xii' === ( $reader_toc_data['printed_page_label'] ?? null ) && 'Chapter 2' === ( $reader_toc_data['toc_label'] ?? '' ), 'A TOC locator should report its target scan page, printed label and label.' );

$GLOBALS['mcp_test_rest_fixtures'] = array(
	$reader_link_descriptor(
		array(
			array(
				'id'         => 41,
				'reader_url' => 'https://library.example.org/catalogue/reader/41',
			),
			array(
				'id'         => 43,
				'reader_url' => 'https://library.example.org/catalogue/reader/43',
			),
		)
	),
	array(
		'asset_url'          => 'https://library.example.org/wp-json/free-library/v1/reader/assets/41?media_cap=x',
		'format'             => 'pdf',
		'item'               => array( 'id' => 42, 'title' => 'A book' ),
		'version'            => array( 'id' => 41 ),
		'available_versions' => array(
			array( 'id' => 43, 'is_primary' => true, 'format' => 'pdf' ),
			array( 'id' => 41, 'is_primary' => false, 'format' => 'pdf' ),
		),
		'toc'                => array(),
	),
	$reader_version_payload( 43, 'pdf', array() ),
);
$reader_primary_result = $reader_link_call(
	array(
		'resource' => 'reader_link',
		'id'       => 42,
		'params'   => array( 'reader_page' => 3 ),
	)
);
$reader_primary_data = $reader_primary_result['structuredContent']['data'] ?? array();
mcp_assert( false === $reader_primary_result['isError'] && 43 === ( $reader_primary_data['version_id'] ?? null ), 'An item ID should resolve to the readable primary version, not storage order.' );
mcp_assert( 'https://library.example.org/catalogue/reader/43?reader_page=3' === ( $reader_primary_data['url'] ?? '' ), 'The reader link should use the primary version address.' );

$GLOBALS['mcp_test_rest_fixtures'] = array(
	$reader_link_descriptor(
		array(
			array(
				'id'         => 41,
				'reader_url' => 'https://library.example.org/catalogue/reader/41',
			),
		)
	),
	$reader_version_payload( 41, 'pdf', array() ),
);
$pinned_result = $reader_link_call(
	array(
		'resource' => 'reader_link',
		'id'       => 42,
		'params'   => array( 'version_id' => 41, 'reader_page' => 3 ),
	)
);
$pinned_descriptor_request = $GLOBALS['mcp_test_internal_requests'][ count( $GLOBALS['mcp_test_internal_requests'] ) - 2 ];
mcp_assert( false === $pinned_result['isError'], 'A readable pinned version should produce a reader link.' );
mcp_assert( array( 41 ) === $pinned_descriptor_request->query_params['version_ids'], 'A pinned version should be requested from the document resource by ID.' );

$GLOBALS['mcp_test_rest_fixtures'] = array(
	$reader_link_descriptor(
		array(
			array(
				'id'         => 41,
				'reader_url' => 'https://library.example.org/catalogue/reader/41',
			),
		)
	),
	$reader_version_payload( 41, 'epub', $reader_toc ),
);
$epub_cfi_result = $reader_link_call(
	array(
		'resource' => 'reader_link',
		'id'       => 42,
		'params'   => array( 'cfi' => 'epubcfi(/6/2!/4/2:1)' ),
	)
);
mcp_assert( 'https://library.example.org/catalogue/reader/41?cfi=epubcfi%28%2F6%2F2%21%2F4%2F2%3A1%29' === ( $epub_cfi_result['structuredContent']['data']['url'] ?? '' ), 'An EPUB CFI should be encoded into the canonical cfi parameter.' );

$refused_reader_link_calls = array(
	'zero page'          => array( 'resource' => 'reader_link', 'id' => 42, 'params' => array( 'reader_page' => 0 ) ),
	'oversize page'      => array( 'resource' => 'reader_link', 'id' => 42, 'params' => array( 'reader_page' => 10000000 ) ),
	'string page'        => array( 'resource' => 'reader_link', 'id' => 42, 'params' => array( 'reader_page' => '12' ) ),
	'malformed cfi'      => array( 'resource' => 'reader_link', 'id' => 42, 'params' => array( 'cfi' => 'epubcfi(/6/2' ) ),
	'no locator'         => array( 'resource' => 'reader_link', 'id' => 42, 'params' => array() ),
	'two locators'       => array( 'resource' => 'reader_link', 'id' => 42, 'params' => array( 'reader_page' => 2, 'cfi' => 'epubcfi(/6/2!/4/2:1)' ) ),
	'malformed toc id'   => array( 'resource' => 'reader_link', 'id' => 42, 'params' => array( 'toc' => 'https://outside.example' ) ),
	'zero version'       => array( 'resource' => 'reader_link', 'id' => 42, 'params' => array( 'version_id' => 0, 'reader_page' => 2 ) ),
);
$GLOBALS['mcp_test_rest_fixtures'] = array();
foreach ( $refused_reader_link_calls as $refusal_name => $refused_call ) {
	$refused_result = $reader_link_call( $refused_call );
	mcp_assert( 'free_library_mcp_invalid_arguments' === $reader_link_error_code( $refused_result ), 'A malformed reader-link call should be refused as invalid arguments: ' . $refusal_name );
}

$GLOBALS['mcp_test_rest_fixtures'] = array(
	$reader_link_descriptor( array() ),
);
$no_version_result = $reader_link_call( array( 'resource' => 'reader_link', 'id' => 42, 'params' => array( 'reader_page' => 2 ) ) );
mcp_assert( 'free_library_mcp_reader_link_unavailable' === $reader_link_error_code( $no_version_result ), 'An item with no readable version should refuse the reader link.' );

$GLOBALS['mcp_test_rest_fixtures'] = array(
	$reader_link_descriptor(
		array(
			array(
				'id'         => 41,
				'reader_url' => 'https://library.example.org/catalogue/reader/41',
			),
		)
	),
	$reader_version_payload( 41, 'epub', $reader_toc ),
);
$page_on_epub_result = $reader_link_call( array( 'resource' => 'reader_link', 'id' => 42, 'params' => array( 'reader_page' => 2 ) ) );
mcp_assert( 'free_library_mcp_invalid_arguments' === $reader_link_error_code( $page_on_epub_result ), 'A page locator should be refused for an EPUB version.' );

$GLOBALS['mcp_test_rest_fixtures'] = array(
	$reader_link_descriptor(
		array(
			array(
				'id'         => 41,
				'reader_url' => 'https://library.example.org/catalogue/reader/41',
			),
		)
	),
	$reader_version_payload( 41, 'pdf', $reader_toc ),
);
$unknown_toc_result = $reader_link_call( array( 'resource' => 'reader_link', 'id' => 42, 'params' => array( 'toc' => 'toc_' . str_repeat( 'b', 24 ) ) ) );
mcp_assert( 'free_library_mcp_invalid_arguments' === $reader_link_error_code( $unknown_toc_result ), 'A TOC ID absent from the published navigation should be refused.' );

$GLOBALS['mcp_test_rest_fixtures'] = array(
	array(
		'status' => 403,
		'body'   => array(
			'code'    => 'document_resource_version_forbidden',
			'message' => 'You do not have permission to access a requested version.',
			'data'    => array( 'status' => 403 ),
		),
	),
);
$forbidden_result = $reader_link_call( array( 'resource' => 'reader_link', 'id' => 42, 'params' => array( 'reader_page' => 2 ) ) );
mcp_assert( true === $forbidden_result['isError'] && 403 === ( $forbidden_result['structuredContent']['status'] ?? null ) && 'document_resource_version_forbidden' === ( $forbidden_result['structuredContent']['data']['code'] ?? '' ), 'A read refusal from the version boundary should pass through unchanged.' );

fwrite( STDOUT, "MCP reader link tests passed.\n" );
