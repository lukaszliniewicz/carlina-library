<?php
/**
 * Round 1 MCP compact-read, projection and response-cap regressions.
 *
 * @package FreeLibraryTests
 */

require __DIR__ . '/mcp-server.test.php';

$compact_call = static function ( $tool, $arguments ) use ( $server ) {
	return $server->handle_post(
		mcp_request(
			array(
				'jsonrpc' => '2.0',
				'id'      => 'compact-' . $tool . '-' . md5( wp_json_encode( $arguments ) ),
				'method'  => 'tools/call',
				'params'  => array(
					'name'      => $tool,
					'arguments' => $arguments,
				),
			)
		)
	)->get_data()['result'];
};

mcp_assert( '4' === ( new Free_Library_MCP_Server() )->get_capability_manifest()['contract_version'], 'The compact-read contract bumps the published MCP contract version.' );

$GLOBALS['mcp_test_rest_status']  = 200;
$GLOBALS['mcp_test_rest_fixture'] = array(
	array(
		'id'            => 3,
		'slug'          => 'three',
		'title'         => 'Three',
		'description'   => 'Description',
		'item_author'   => 'Author',
		'language_code' => 'en',
		'status'        => 'publish',
		'visibility'    => 'public',
		'secret'        => 'must not cross the compact boundary',
	),
);
$default_list = $compact_call( 'library_list', array( 'resource' => 'items' ) );
mcp_assert( false === $default_list['isError'] && 'compact' === $default_list['structuredContent']['meta']->projection['mode'], 'library_list should default to a compact projection.' );
mcp_assert( ! isset( $default_list['structuredContent']['data'][0]['secret'] ) && 3 === $default_list['structuredContent']['data'][0]['id'], 'The default library_list projection should keep identifying fields and drop unlisted fields.' );
mcp_assert( 10 === (int) $GLOBALS['mcp_test_last_internal_request']->query_params['per_page'], 'MCP list reads should default to a bounded page size of 10.' );

$GLOBALS['mcp_test_rest_fixture'] = array(
	array( 'id' => 5, 'label' => 'Projected', 'value' => 'Projected' ),
);
$default_search = $compact_call( 'library_search', array( 'resource' => 'items', 'params' => array( 'term' => 'pro' ) ) );
mcp_assert( false === $default_search['isError'] && 'compact' === $default_search['structuredContent']['meta']->projection['mode'], 'library_search should default to a compact projection.' );

$GLOBALS['mcp_test_rest_fixture'] = array( 'id' => 42, 'title' => 'Item', 'description' => 'D', 'secret' => 'x' );
$default_get = $compact_call( 'library_get', array( 'resource' => 'item', 'id' => 42 ) );
mcp_assert( false === $default_get['isError'] && 'compact' === $default_get['structuredContent']['meta']->projection['mode'] && ! isset( $default_get['structuredContent']['data']['secret'] ), 'library_get record reads should default to a compact projection.' );

$GLOBALS['mcp_test_rest_fixture'] = array(
	'id'              => 42,
	'slug'            => 'editable-item',
	'title'           => 'Editable item',
	'description'     => 'Description',
	'item_author'     => 'Author',
	'language_code'   => 'en',
	'status'          => 'draft',
	'visibility'      => 'private',
	'content_revision'=> 9,
	'access_level'    => 'edit',
	'is_unlisted'     => true,
	'secret'          => 'full editable shape',
);
$default_edit = $compact_call( 'library_get', array( 'resource' => 'item_edit', 'id' => 42 ) );
mcp_assert( false === $default_edit['isError'] && isset( $default_edit['structuredContent']['data']['secret'] ) && ! isset( $default_edit['structuredContent']['meta']->projection ), 'library_get item_edit should retain the full payload by default for complete-form editing.' );

$full_list = $compact_call( 'library_list', array( 'resource' => 'items', 'response' => array( 'mode' => 'full' ) ) );
mcp_assert( false === $full_list['isError'] && ! isset( $full_list['structuredContent']['meta']->projection ), 'Explicit response.mode=full should retain the complete list response.' );

$get_cases = array(
	'doctor'              => array( array( 'check' => 'no_cover', 'group' => 'missing', 'total' => 1, 'page' => 1, 'pages' => 1, 'complete' => true, 'files_as_of' => null, 'rows' => array( array( 'item' => array( 'id' => 1 ), 'detail' => array() ) ), 'secret' => 'x' ), array( 'check', 'group', 'total', 'page', 'pages', 'complete', 'files_as_of', 'rows' ) ),
	'highlights'          => array(
		array( 'settings' => array( 'enabled' => false, 'mode' => 'carousel', 'limit' => 8 ), 'items' => array( array( 'id' => 42, 'title' => 'Highlight' ) ), 'secret' => 'x' ),
		array( 'settings', 'items' ),
	),
	'item'                => array( array( 'id' => 42, 'slug' => 'item', 'title' => 'Item', 'description' => 'D', 'item_author' => 'A', 'language_code' => 'en', 'status' => 'publish', 'visibility' => 'public', 'secret' => 'x' ), array( 'id', 'slug', 'title', 'status', 'visibility' ) ),
	'item_edit'           => array( array( 'id' => 42, 'slug' => 'item', 'title' => 'Item', 'description' => 'D', 'item_author' => 'A', 'language_code' => 'en', 'status' => 'publish', 'visibility' => 'public', 'content_revision' => 5, 'access_level' => 'default', 'is_unlisted' => false, 'secret' => 'x' ), array( 'id', 'content_revision', 'visibility', 'access_level', 'is_unlisted' ), array( 'response' => array( 'mode' => 'compact' ) ) ),
	'item_by_slug'        => array( array( 'id' => 42, 'slug' => 'item', 'title' => 'Item', 'description' => 'D', 'item_author' => 'A', 'language_code' => 'en', 'status' => 'publish', 'visibility' => 'public', 'secret' => 'x' ), array( 'id', 'slug', 'title' ) ),
	'item_sharing'        => array( array( 'visibility' => 'private', 'sharing_token' => 'token', 'shared_users' => array(), 'content_revision' => 5, 'can_issue_secret_link' => true, 'secret' => 'x' ), array( 'visibility', 'sharing_token', 'shared_users', 'content_revision', 'can_issue_secret_link' ) ),
	'item_localizations'  => array( array( 'item_id' => 42, 'source_language' => 'en', 'source_hash' => str_repeat( 'a', 64 ), 'content_revision' => 5, 'localizations' => array(), 'secret' => 'x' ), array( 'item_id', 'source_language', 'source_hash', 'content_revision', 'localizations' ) ),
	'media_variants'      => array( array( 'item_id' => 42, 'content_revision' => 5, 'media_tracks' => array(), 'secret' => 'x' ), array( 'item_id', 'content_revision', 'media_tracks' ) ),
	'bibliography'        => array( array( 'item_id' => 42, 'expected_revision' => 5, 'relations' => array(), 'provenance' => array(), 'language_codes' => array( 'en' ), 'translation_group_id' => '', 'secret' => 'x' ), array( 'item_id', 'expected_revision', 'relations', 'provenance', 'language_codes' ) ),
	'document_resource'   => array( array( 'item_id' => 42, 'title' => 'T', 'language_codes' => array( 'en' ), 'edition_label' => '', 'contributors' => array(), 'provenance' => array(), 'permalink' => '', 'metadata_only' => false, 'versions' => array(), 'related_items' => array(), 'secret' => 'x' ), array( 'item_id', 'title', 'versions', 'related_items' ) ),
	'author'              => array( array( 'id' => 42, 'slug' => 'ada', 'name' => 'Ada', 'author_type' => 'custom', 'bio' => '', 'entity_type' => 'person', 'photo_url' => '', 'permalink' => '', 'secret' => 'x' ), array( 'id', 'slug', 'name', 'author_type', 'entity_type' ) ),
	'collection'          => array( array( 'id' => 42, 'slug' => 'c', 'title' => 'C', 'description' => '', 'visibility' => 'public', 'bp_group_id' => 0, 'parent_id' => 0, 'display_mode' => 'items', 'items' => array( array( 'id' => 1, 'title' => 'One' ) ), 'permalink' => '', 'secret' => 'x' ), array( 'id', 'slug', 'title', 'visibility', 'bp_group_id', 'items' ) ),
	'collection_by_slug'  => array( array( 'id' => 42, 'slug' => 'c', 'title' => 'C', 'description' => '', 'visibility' => 'public', 'bp_group_id' => 0, 'parent_id' => 0, 'display_mode' => 'items', 'items' => array(), 'permalink' => '', 'secret' => 'x' ), array( 'id', 'slug', 'title', 'visibility' ) ),
	'collection_sharing'  => array( array( 'id' => 42, 'visibility' => 'private', 'sharing_token' => 'token', 'shared_users' => array(), 'secret' => 'x' ), array( 'id', 'visibility', 'sharing_token', 'shared_users' ) ),
	'reader_version'      => array( array( 'asset_url' => 'https://library.example/media', 'format' => 'pdf', 'item' => array( 'id' => 42, 'title' => 'T' ), 'version' => array( 'id' => 73, 'item_id' => 42, 'file_type' => 'pdf' ), 'available_versions' => array(), 'toc' => null, 'secret' => 'x' ), array( 'asset_url', 'format', 'item', 'version', 'available_versions', 'toc' ) ),
	'user_settings'       => array( array( 'profile_visibility' => 'private', 'profile_sharing_token' => 'token', 'secret' => 'x' ), array( 'profile_visibility', 'profile_sharing_token' ) ),
	'quick_filters'       => array( array( 'schema_version' => 1, 'revision' => str_repeat( 'a', 64 ), 'enabled' => true, 'filters' => array(), 'secret' => 'x' ), array( 'schema_version', 'revision', 'enabled', 'filters' ) ),
	'item_file_trash'     => array( array( 'item_id' => 42, 'content_revision' => 5, 'entries' => array( array( 'id' => 7, 'filename' => 'old.pdf' ) ), 'limit' => 50, 'offset' => 0, 'secret' => 'x' ), array( 'item_id', 'content_revision', 'entries', 'limit', 'offset' ) ),
);
foreach ( $get_cases as $resource => $case ) {
	$GLOBALS['mcp_test_rest_fixture'] = $case[0];
	$arguments                        = isset( $case[2] ) ? array_merge( array( 'resource' => $resource, 'id' => 42 ), $case[2] ) : array( 'resource' => $resource, 'id' => 42 );
	if ( in_array( $resource, array( 'item_by_slug', 'author', 'collection_by_slug' ), true ) ) {
		$arguments = isset( $case[2] ) ? array_merge( array( 'resource' => $resource, 'slug' => 'item' ), $case[2] ) : array( 'resource' => $resource, 'slug' => 'item' );
	}
	if ( 'doctor' === $resource || 'highlights' === $resource || 'user_settings' === $resource || 'quick_filters' === $resource ) {
		$arguments = array( 'resource' => $resource );
	}
	$result = $compact_call( 'library_get', $arguments );
	mcp_assert( false === $result['isError'], 'library_get compact read should succeed for ' . $resource . '.' );
	$data = $result['structuredContent']['data'];
	mcp_assert( is_array( $data ) && array() !== $data, 'Compact library_get must not collapse ' . $resource . ' to an empty object.' );
	foreach ( $case[1] as $field ) {
		mcp_assert( array_key_exists( $field, $data ), 'Compact library_get should preserve ' . $field . ' for ' . $resource . '.' );
	}
	mcp_assert( ! isset( $data['secret'] ), 'Compact library_get should omit unlisted fields for ' . $resource . '.' );
}

$capabilities = $compact_call( 'library_get', array( 'resource' => 'capabilities' ) );
mcp_assert( false === $capabilities['isError'] && isset( $capabilities['structuredContent']['data']['contract_version'], $capabilities['structuredContent']['data']['tool_schema_hash'], $capabilities['structuredContent']['data']['features'] ), 'Compact capabilities should retain the complete finite discovery manifest.' );

$list_cases = array(
	'items'            => array( array( array( 'id' => 1, 'slug' => 'i', 'title' => 'I', 'description' => 'D', 'item_author' => 'A', 'language_code' => 'en', 'status' => 'publish', 'visibility' => 'public', 'secret' => 'x' ) ), array( 'id', 'slug', 'title', 'status' ) ),
	'shared_items'     => array( array( array( 'id' => 1, 'slug' => 'i', 'title' => 'I', 'description' => 'D', 'item_author' => 'A', 'language_code' => 'en', 'status' => 'publish', 'visibility' => 'public', 'secret' => 'x' ) ), array( 'id', 'title' ) ),
	'content_languages'=> array( array( 'languages' => array( array( 'code' => 'en', 'name' => 'English', 'enabled' => true, 'secret' => 'x' ) ) ), array( 'languages' ) ),
	'authors'          => array( array( array( 'id' => 2, 'slug' => 'ada', 'name' => 'Ada', 'bio' => '', 'author_type' => 'custom', 'entity_type' => 'person', 'photo_url' => '', 'permalink' => '', 'secret' => 'x' ) ), array( 'id', 'slug', 'name', 'author_type' ) ),
	'collections'      => array( array( array( 'id' => 3, 'slug' => 'c', 'title' => 'C', 'description' => '', 'visibility' => 'public', 'bp_group_id' => 0, 'parent_id' => 0, 'display_mode' => 'items', 'items' => array(), 'permalink' => '', 'secret' => 'x' ) ), array( 'id', 'slug', 'title', 'visibility' ) ),
	'shared_collections'=> array( array( array( 'id' => 3, 'slug' => 'c', 'title' => 'C', 'description' => '', 'visibility' => 'public', 'bp_group_id' => 0, 'parent_id' => 0, 'display_mode' => 'items', 'items' => array(), 'permalink' => '', 'secret' => 'x' ) ), array( 'id', 'title' ) ),
	'taxonomies'       => array( array( array( 'slug' => 'type', 'name' => 'Types', '_links' => array() ) ), array( 'slug', 'name' ) ),
	'terms'            => array( array( array( 'id' => 4, 'name' => 'Book', 'slug' => 'book', 'description' => '', 'parent' => 0, 'item_count' => 2, 'media_type' => 'document', 'secret' => 'x' ) ), array( 'id', 'name', 'slug', 'description', 'parent', 'item_count' ) ),
	'comments'         => array( array( array( 'id' => 5, 'item_id' => 1, 'user_id' => 7, 'parent_id' => 0, 'content' => '<p>Hi</p>', 'type' => 'comment', 'status' => 'approved', 'date_created' => '2026-01-01 00:00:00', 'rating' => 0, 'author_name' => 'Ada', 'children' => array(), 'secret' => 'x' ) ), array( 'id', 'item_id', 'content', 'status', 'children' ) ),
	'reading_progress' => array( array( array( 'id' => 6, 'user_id' => 7, 'item_id' => 1, 'version_id' => 73, 'format' => 'pdf', 'locator' => array( 'page' => 4 ), 'progress_percent' => 12.5, 'last_read_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00', 'updated_at_epoch' => 1767225600, 'item' => array( 'id' => 1 ), 'secret' => 'x' ) ), array( 'id', 'item_id', 'version_id', 'locator', 'progress_percent', 'updated_at_epoch' ) ),
	'annotations'      => array( array( array( 'id' => 8, 'user_id' => 7, 'item_id' => 1, 'version_id' => 73, 'format' => 'pdf', 'annotation_type' => 'note', 'locator' => array( 'page' => 4 ), 'selected_text' => 'Text', 'note' => 'Note', 'color' => 'yellow', 'citation_text' => '', 'tags' => array(), 'visibility' => 'private', 'sort_key' => '', 'created_at' => '', 'updated_at' => '', 'item' => array( 'id' => 1 ), 'secret' => 'x' ) ), array( 'id', 'item_id', 'version_id', 'locator', 'note', 'visibility' ) ),
	'digest'           => array( array( array( 'id' => 9, 'title' => 'Digest', 'type' => 'Resource', 'permalink' => '', 'date_created' => '', 'author_text' => '', 'thumbnail_url' => null, 'description' => '', 'is_recommendation' => false, 'secret' => 'x' ) ), array( 'id', 'title', 'type', 'permalink' ) ),
	'user_bookmarks'   => array( array( 5, 7 ), array() ),
);
foreach ( $list_cases as $resource => $case ) {
	$GLOBALS['mcp_test_rest_fixture'] = $case[0];
	$arguments                        = array( 'resource' => $resource );
	if ( 'terms' === $resource ) {
		$arguments['taxonomy'] = 'type';
	}
	if ( 'user_bookmarks' === $resource ) {
		$arguments['id'] = 7;
	}
	$result = $compact_call( 'library_list', $arguments );
	mcp_assert( false === $result['isError'], 'library_list compact read should succeed for ' . $resource . '.' );
	$data = $result['structuredContent']['data'];
	if ( 'user_bookmarks' === $resource ) {
		mcp_assert( array( 5, 7 ) === $data, 'Compact bookmark ID lists should remain intact.' );
		continue;
	}
	mcp_assert( is_array( $data ) && array() !== $data, 'Compact library_list must not collapse ' . $resource . ' to an empty object.' );
	$first = isset( $data[0] ) ? $data[0] : ( 'content_languages' === $resource ? $data['languages'][0] : null );
	mcp_assert( is_array( $first ), 'Compact library_list should retain a first record for ' . $resource . '.' );
	foreach ( $case[1] as $field ) {
		if ( 'content_languages' === $resource ) {
			mcp_assert( array_key_exists( 'languages', $data ), 'Compact content_languages should retain languages.' );
			continue;
		}
		mcp_assert( array_key_exists( $field, $first ), 'Compact library_list should preserve ' . $field . ' for ' . $resource . '.' );
	}
	if ( isset( $first['secret'] ) ) {
		mcp_assert( false, 'Compact library_list should omit unlisted fields for ' . $resource . '.' );
	}
}

$search_cases = array(
	'items'    => array( array( array( 'id' => 1, 'label' => 'Item', 'value' => 'Item', 'secret' => 'x' ) ), 'list', array( 'id', 'label' ) ),
	'authors'  => array( array( array( 'id' => 2, 'label' => 'Ada', 'name' => 'Ada', 'value' => 'Ada', 'author_type' => 'custom', 'slug' => 'ada', 'secret' => 'x' ) ), 'list', array( 'id', 'label', 'name', 'slug' ) ),
	'users'    => array( array( array( 'id' => 7, 'label' => 'Admin', 'value' => 'Admin', 'avatar' => '', 'secret' => 'x' ) ), 'list', array( 'id', 'label', 'avatar' ) ),
	'books'    => array( array( 'books' => array( array( 'title' => 'Book', 'author' => 'Ada', 'author_names' => array( 'Ada' ), 'year' => '2026', 'isbn13' => '9780000000000', 'source' => 'Google Books', 'secret' => 'x' ) ), 'pagination' => array( 'total_pages' => 1, 'current_page' => 1 ), 'provider' => 'google' ), 'wrapper', array( 'books', 'pagination', 'provider' ) ),
	'articles' => array( array( 'articles' => array( array( 'openalex_id' => 'https://openalex.org/W1', 'title' => 'Article', 'author' => 'Ada', 'year' => 2026, 'doi' => '', 'secret' => 'x' ) ), 'pagination' => array( 'total_pages' => 1, 'current_page' => 1 ) ), 'wrapper', array( 'articles', 'pagination' ) ),
);
foreach ( $search_cases as $resource => $case ) {
	$GLOBALS['mcp_test_rest_fixture'] = $case[0];
	$params                           = array( 'query' => 'x' );
	if ( in_array( $resource, array( 'items', 'authors', 'users' ), true ) ) {
		$params = array( 'term' => 'x' );
	}
	$result = $compact_call( 'library_search', array( 'resource' => $resource, 'params' => $params ) );
	mcp_assert( false === $result['isError'], 'library_search compact read should succeed for ' . $resource . '.' );
	$data = $result['structuredContent']['data'];
	if ( 'list' === $case[1] ) {
		$first = $data[0] ?? null;
	} else {
		$first = $data;
		foreach ( $case[2] as $field ) {
			mcp_assert( array_key_exists( $field, $data ), 'Compact search wrapper should preserve ' . $field . ' for ' . $resource . '.' );
		}
		$inner = 'books' === $resource ? $data['books'][0] : $data['articles'][0];
		mcp_assert( is_array( $inner ) && ! isset( $inner['secret'] ), 'Compact search wrapper should project nested records for ' . $resource . '.' );
		foreach ( array( 'title', 'author' ) as $field ) {
			mcp_assert( array_key_exists( $field, $inner ), 'Compact search records should preserve ' . $field . ' for ' . $resource . '.' );
		}
		continue;
	}
	mcp_assert( is_array( $first ) && ! isset( $first['secret'] ), 'Compact search results should project records for ' . $resource . '.' );
	foreach ( $case[2] as $field ) {
		mcp_assert( array_key_exists( $field, $first ), 'Compact search should preserve ' . $field . ' for ' . $resource . '.' );
	}
}

$GLOBALS['mcp_test_filters']['free_library_mcp_max_response_bytes'] = static function ( $limit ) {
	return 120;
};
$GLOBALS['mcp_test_rest_fixture'] = array( 'id' => 42, 'title' => str_repeat( 'x', 40 ) );
$oversized_result = $compact_call( 'library_get', array( 'resource' => 'item', 'id' => 42 ) );
mcp_assert( true === $oversized_result['isError'] && 413 === $oversized_result['structuredContent']['status'], 'The response cap should include the whole tool result when the serialized mirror and structured copy both travel.' );
mcp_assert( false !== strpos( $oversized_result['structuredContent']['data']['message'], 'response.mode=compact' ), 'An oversized read error should name response.mode=compact.' );
unset( $GLOBALS['mcp_test_filters']['free_library_mcp_max_response_bytes'] );

$GLOBALS['mcp_test_rest_fixture'] = array( 'id' => 42, 'title' => 'Small' );
$bounded_result = $compact_call( 'library_get', array( 'resource' => 'item', 'id' => 42 ) );
mcp_assert( ! empty( $bounded_result['content'] ) && isset( $bounded_result['structuredContent'] ), 'Small structured results should retain both the required text mirror and structured content.' );

// A cap hit on a committed write is a compact success, never an error that
// invites the caller to repeat the write.
$GLOBALS['mcp_test_filters']['free_library_mcp_max_response_bytes'] = static function () {
	return 1500;
};
$GLOBALS['mcp_test_rest_fixture'] = array(
	'id'               => 42,
	'title'            => str_repeat( 'x', 4000 ),
	'content_revision' => 5,
);
$oversized_write = $compact_call( 'library_delete', array( 'resource' => 'item', 'id' => 42 ) );
mcp_assert( false === $oversized_write['isError'], 'An oversized successful write must not become an error.' );
mcp_assert( 200 === $oversized_write['structuredContent']['status'] && true === $oversized_write['structuredContent']['meta']->result_truncated, 'An oversized write receipt should keep its success status and be marked as compacted.' );
mcp_assert( 42 === $oversized_write['structuredContent']['data']['id'] && strlen( $oversized_write['structuredContent']['data']['title'] ) < 4000, 'The compact write receipt should retain identity and bound long text.' );

$GLOBALS['mcp_test_rest_fixture'] = array(
	'run'      => 'run-9',
	'batch'    => 3,
	'content'  => str_repeat( 'y', 4000 ),
	'accepted' => true,
);
$oversized_data_only = $compact_call(
	'library_translation_runs',
	array(
		'action'      => 'submit',
		'run'         => 'run-9',
		'batch'       => 3,
		'lease_token' => str_repeat( 'a', 64 ),
		'result'      => array( 'items' => array() ),
	)
);
$data_only_reply = json_decode( (string) $oversized_data_only['content'][0]['text'], true );
mcp_assert( false === $oversized_data_only['isError'] && is_array( $data_only_reply ) && true === ( $data_only_reply['truncated'] ?? null ) && 'run-9' === ( $data_only_reply['run'] ?? null ), 'An oversized data-only write reply should keep a bounded success value with its identity.' );
unset( $GLOBALS['mcp_test_filters']['free_library_mcp_max_response_bytes'] );

fwrite( STDOUT, "MCP compact read tests passed.\n" );
