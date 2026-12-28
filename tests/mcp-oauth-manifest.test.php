<?php
/**
 * Behavioral coverage for the passive OAuth operation manifest.
 *
 * @package Free_Library
 */

// phpcs:disable WordPress.Files.FileName -- Repository PHP contract tests use the exact .test.php suffix.

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

$GLOBALS['mcp_oauth_manifest_sanitize_calls']  = array();
$GLOBALS['mcp_oauth_manifest_wordpress_reads'] = 0;

/**
 * Count the one selector normalization call made by the manifest.
 *
 * @param mixed $value Candidate selector.
 * @return string
 */
function sanitize_key( $value ) {
	$GLOBALS['mcp_oauth_manifest_sanitize_calls'][] = $value;
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) );
}

/** Count forbidden WordPress option reads. */
function get_option() {
	++$GLOBALS['mcp_oauth_manifest_wordpress_reads'];
	return false;
}

/** Count forbidden WordPress post reads. */
function get_post() {
	++$GLOBALS['mcp_oauth_manifest_wordpress_reads'];
	return null;
}

/** Count forbidden WordPress user reads. */
function get_userdata() {
	++$GLOBALS['mcp_oauth_manifest_wordpress_reads'];
	return false;
}

require_once dirname( __DIR__ ) . '/free-library/includes/mcp/class-free-library-mcp-operation-manifest.php';

/**
 * Assert one manifest condition.
 *
 * @param mixed  $condition Condition to assert.
 * @param string $message   Failure detail.
 * @return void
 */
function mcp_oauth_manifest_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- This executable contract reports assertion failures to CLI stderr only.
		exit( 1 );
	}
}

/**
 * Assert strict equality.
 *
 * @param mixed  $expected Expected value.
 * @param mixed  $actual   Actual value.
 * @param string $message  Failure detail.
 * @return void
 */
function mcp_oauth_manifest_same( $expected, $actual, string $message ): void {
	mcp_oauth_manifest_assert( $expected === $actual, $message );
}

/**
 * Assert that the callback rejects malformed manifest input.
 *
 * @param callable $callback Callback expected to throw.
 * @param string   $message  Failure detail.
 * @return void
 */
function mcp_oauth_manifest_rejects( callable $callback, string $message ): void {
	try {
		$callback();
	} catch ( InvalidArgumentException $exception ) {
		return;
	}

	mcp_oauth_manifest_assert( false, $message );
}

$class = 'Free_Library_MCP_Operation_Manifest';

mcp_oauth_manifest_same(
	array( 'library.read', 'library.personal.write', 'library.content.write', 'library.sharing', 'library.import' ),
	$class::scopes(),
	'The public scope vocabulary is exact.'
);
mcp_oauth_manifest_same( array( 'library.read' ), $class::initial_scopes(), 'Initial consent requests read only.' );
mcp_oauth_manifest_same(
	array( 'library_create', 'library_delete', 'library_ensure', 'library_get', 'library_shortcode', 'library_sources', 'library_source_review', 'library_source_checks', 'library_share_links', 'library_invitations', 'library_setup', 'library_toc', 'library_translation_runs', 'library_translation_review', 'library_list', 'library_preview', 'library_private_pdf_import', 'library_search', 'library_update', 'library_upload' ),
	$class::tool_names(),
	'Tool names preserve the current advertised set and order.'
);

$expected_selectors = array(
	'library_get'                => array( 'doctor', 'highlights', 'item', 'item_edit', 'item_by_slug', 'item_sharing', 'item_localizations', 'media_variants', 'bibliography', 'document_resource', 'author', 'collection', 'collection_by_slug', 'collection_sharing', 'reader_version', 'reader_link', 'user_settings', 'quick_filters', 'item_file_trash', 'capabilities' ),
	'library_list'               => array( 'items', 'shared_items', 'content_languages', 'authors', 'collections', 'shared_collections', 'taxonomies', 'terms', 'comments', 'reading_progress', 'annotations', 'digest', 'user_bookmarks', 'editions' ),
	'library_search'             => array( 'items', 'authors', 'users', 'books', 'articles', 'contents_entries' ),
	'library_create'             => array( 'item', 'localization', 'author', 'collection', 'term', 'comment', 'annotation', 'book_import', 'item_share', 'collection_share', 'periodical_issue' ),
	'library_update'             => array( 'item_highlight', 'highlight_settings', 'item_patch', 'item_relations', 'item_activity', 'bibliography', 'item', 'localization', 'localization_transition', 'localization_unpublish', 'media_variant', 'item_order', 'quick_filters', 'author', 'author_merge', 'collection', 'collection_membership', 'term', 'terms_bulk', 'comment', 'reading_progress', 'annotation', 'user_settings', 'bookmark', 'moderation_approve', 'moderation_reject', 'items_bulk' ),
	'library_delete'             => array( 'item', 'author', 'collection', 'term', 'comment', 'annotation', 'item_share', 'collection_share' ),
	'library_ensure'             => array( 'network_author' ),
	'library_upload'             => array( 'gdrive_upload_url', 'youtube_upload_url', 'process_gdrive_file', 'generate_previews', 'cleanup_previews', 'generate_item_pdf_cover', 'cancel_staged_file', 'rename_item_file', 'replace_item_pdf', 'rollback_item_pdf', 'attach_staged_epub', 'trash_item_file', 'restore_item_file', 'purge_item_file', 'replace_item_epub', 'rollback_item_epub', 'attach_edition', 'publish_edition' ),
	'library_toc'                => array( 'read', 'replace_draft', 'publish', 'contributions', 'describe' ),
	'library_translation_runs'   => array( 'start', 'overview', 'status', 'claim', 'get_batch', 'renew', 'release', 'submit', 'cancel' ),
	'library_translation_review' => array( 'summary', 'items', 'item', 'save', 'publish', 'check', 'withdraw', 'discard', 'history', 'version', 'confirm', 'accept', 'return', 'restore', 'suggestions', 'decide_suggestion' ),
	'library_sources'            => array( 'overview', 'setup', 'connect', 'connection', 'disconnect', 'folders', 'add', 'reconnect', 'scan', 'pause', 'resume', 'cancel', 'schedule', 'lookups', 'confirm_absent', 'copying', 'copy', 'stop_copying', 'removal', 'remove' ),
	'library_source_review'      => array( 'list', 'correct', 'merge', 'split', 'skip', 'ignore', 'restore', 'add', 'take_back', 'publish', 'attach' ),
	'library_source_checks'      => array( 'start', 'claim', 'submit', 'release', 'status', 'runs', 'undo', 'picture' ),
	'library_share_links'        => array( 'list', 'create', 'end', 'end_earlier' ),
	'library_invitations'        => array( 'list', 'create', 'end' ),
	'library_setup'              => array( 'status', 'run' ),
	'library_private_pdf_import' => array( 'preflight', 'stage', 'process', 'finalize', 'status' ),
);
$definitions        = $class::definitions();
foreach ( $expected_selectors as $tool => $selectors ) {
	foreach ( $selectors as $selector ) {
		$operation = $tool . '.' . $selector;
		mcp_oauth_manifest_assert( isset( $definitions[ $operation ] ), "The selector census includes {$operation}." );
		mcp_oauth_manifest_same( $tool, $definitions[ $operation ]['tool'], "{$operation} maps to its native tool." );
		mcp_oauth_manifest_same( $selector, $definitions[ $operation ]['selector'], "{$operation} retains its native selector." );
		mcp_oauth_manifest_assert( in_array( 'library.read', $definitions[ $operation ]['base_scopes'], true ), "{$operation} always retains the read boundary." );
	}
}

$fixed_operations = array(
	'rpc.initialize'                        => array( 'rpc', 'initialize' ),
	'rpc.server.discover'                   => array( 'rpc', 'server/discover' ),
	'rpc.ping'                              => array( 'rpc', 'ping' ),
	'rpc.notification'                      => array( 'rpc', 'notification' ),
	'rpc.tools.list'                        => array( 'rpc', 'tools/list' ),
	'rpc.resources.list'                    => array( 'rpc', 'resources/list' ),
	'rpc.resources.templates.list'          => array( 'rpc', 'resources/templates/list' ),
	'rpc.prompts.list'                      => array( 'rpc', 'prompts/list' ),
	'resource.api-reference'                => array( 'resource', 'free-library://api/reference' ),
	'resource.catalogue-status'             => array( 'resource', 'free-library://catalogue/status' ),
	'resource.catalogue-taxonomies'         => array( 'resource', 'free-library://catalogue/taxonomies' ),
	'resource.mcp-help'                     => array( 'resource', 'free-library://mcp/help' ),
	'resource.mcp-setup'                    => array( 'resource', 'free-library://mcp/setup' ),
	'resource.mcp-files'                    => array( 'resource', 'free-library://mcp/files' ),
	'resource.mcp-catalogue'                => array( 'resource', 'free-library://mcp/catalogue' ),
	'resource.mcp-translations'             => array( 'resource', 'free-library://mcp/translations' ),
	'resource.catalogue-structure-guidance' => array( 'resource', 'free-library://catalogue/structure-guidance' ),
	'resource.translation-guidance'         => array( 'resource', 'free-library://translation/guidance' ),
	'prompt.catalogue_audit'                => array( 'prompt', 'catalogue_audit' ),
	'prompt.import_book'                    => array( 'prompt', 'import_book' ),
	'prompt.metadata_cleanup'               => array( 'prompt', 'metadata_cleanup' ),
	'prompt.translate_item'                 => array( 'prompt', 'translate_item' ),
	'prompt.review_translation'             => array( 'prompt', 'review_translation' ),
);
foreach ( $fixed_operations as $operation => $expected ) {
	mcp_oauth_manifest_assert( isset( $definitions[ $operation ] ), "The fixed operation census includes {$operation}." );
	mcp_oauth_manifest_same( $expected[0], $definitions[ $operation ]['tool'], "{$operation} identifies its fixed operation kind." );
	mcp_oauth_manifest_same( $expected[1], $definitions[ $operation ]['selector'], "{$operation} retains its exact method, URI, or prompt name." );
	mcp_oauth_manifest_same( array( 'library.read' ), $definitions[ $operation ]['base_scopes'], "{$operation} requires read scope." );
	mcp_oauth_manifest_same( array(), $definitions[ $operation ]['conditional_scopes'], "{$operation} has no conditional write scope." );
}

mcp_oauth_manifest_assert( isset( $definitions['library_shortcode'] ), 'The selector-free shortcode operation is explicit.' );
mcp_oauth_manifest_assert( ! isset( $definitions['library_preview'] ), 'Preview aliases its native target operation.' );
mcp_oauth_manifest_assert( ! isset( $definitions['rpc.tools.call'] ) && ! isset( $definitions['rpc.resources.read'] ) && ! isset( $definitions['rpc.prompts.get'] ), 'Child RPC calls resolve through their tool, resource, and prompt operation descriptors.' );

$GLOBALS['mcp_oauth_manifest_sanitize_calls'] = array();
$normalized                                   = $class::normalize(
	'library_get',
	array(
		'resource' => 'ITEM',
		'id'       => 42,
		'response' => array( 'mode' => 'compact' ),
	)
);
mcp_oauth_manifest_same( array( 'ITEM' ), $GLOBALS['mcp_oauth_manifest_sanitize_calls'], 'A resource selector passes through sanitize_key exactly once.' );
mcp_oauth_manifest_same( 'library_get.item', $normalized['name'], 'Resource selectors resolve to canonical operation names.' );
mcp_oauth_manifest_same(
	array(
		'resource' => 'item',
		'id'       => 42,
		'response' => array( 'mode' => 'compact' ),
	),
	$normalized['arguments'],
	'Normalization changes only the selector value.'
);
mcp_oauth_manifest_same( array( 'library.read' ), $normalized['scopes'], 'Ordinary reads need only library.read.' );
mcp_oauth_manifest_same( false, $normalized['sharing'], 'Ordinary reads do not acquire the sharing classification.' );

$GLOBALS['mcp_oauth_manifest_sanitize_calls'] = array();
$normalized                                   = $class::normalize(
	'library_upload',
	array(
		'action'  => 'GDRIVE_UPLOAD_URL',
		'item_id' => 42,
	)
);
mcp_oauth_manifest_same( array( 'GDRIVE_UPLOAD_URL' ), $GLOBALS['mcp_oauth_manifest_sanitize_calls'], 'Upload action passes through sanitize_key exactly once.' );
mcp_oauth_manifest_same( 'library_upload.gdrive_upload_url', $normalized['name'], 'Sanitized upload actions resolve to canonical operation names.' );
mcp_oauth_manifest_same( true, $normalized['provider_upload'], 'Provider upload URL creation is marked for capability wrapping.' );
mcp_oauth_manifest_same( array( 'library.content.write', 'library.import', 'library.read' ), $normalized['scopes'], 'Provider upload URL creation retains content, import, and read scopes.' );

$GLOBALS['mcp_oauth_manifest_sanitize_calls'] = array();
$private_preflight                            = $class::normalize( 'library_private_pdf_import', array( 'action' => 'preflight' ) );
mcp_oauth_manifest_same( array(), $GLOBALS['mcp_oauth_manifest_sanitize_calls'], 'Private PDF actions retain their exact native spelling without sanitization.' );
mcp_oauth_manifest_same( 'library_private_pdf_import.preflight', $private_preflight['name'], 'Private PDF preflight resolves by its exact action.' );
mcp_oauth_manifest_same( array( 'library.content.write', 'library.import', 'library.read' ), $private_preflight['scopes'], 'Every private PDF action requires content and import scopes.' );
mcp_oauth_manifest_same( false, $private_preflight['provider_upload'], 'Only private PDF stage returns an independent provider upload capability.' );
$private_stage = $class::normalize( 'library_private_pdf_import', array( 'action' => 'stage' ) );
mcp_oauth_manifest_same( true, $private_stage['provider_upload'], 'Private PDF stage is marked for upload capability wrapping.' );

$GLOBALS['mcp_oauth_manifest_sanitize_calls'] = array();
$toc_read                                     = $class::normalize(
	'library_toc',
	array(
		'action'  => 'read',
		'item_id' => 42,
	)
);
mcp_oauth_manifest_same( array(), $GLOBALS['mcp_oauth_manifest_sanitize_calls'], 'TOC actions retain exact case-sensitive spelling.' );
mcp_oauth_manifest_same( 'library_toc.read', $toc_read['name'], 'TOC read resolves as a read operation.' );
mcp_oauth_manifest_same( array( 'library.read' ), $toc_read['scopes'], 'TOC read requires no content-write scope.' );
$facts_read = $class::normalize( 'library_toc', array( 'action' => 'contributions', 'version_id' => 42 ) );
mcp_oauth_manifest_same( array( 'library.read' ), $facts_read['scopes'], 'Reading entry facts requires no content-write scope.' );

$read_only_cases = array(
	array( 'library_list', array( 'resource' => 'items' ) ),
	array( 'library_search', array( 'resource' => 'items' ) ),
	array( 'library_get', array( 'resource' => 'capabilities' ) ),
	array( 'library_shortcode', array( 'collection_id' => 42 ) ),
);
foreach ( $read_only_cases as $case ) {
	$read = $class::normalize( $case[0], $case[1] );
	mcp_oauth_manifest_same( array( 'library.read' ), $read['scopes'], 'Read family operations remain read-only.' );
	mcp_oauth_manifest_same( false, $read['sharing'], 'Ordinary read family operations never receive the sharing flag.' );
}

$sharing_reads = array(
	array( 'library_get', array( 'resource' => 'item_sharing' ) ),
	array( 'library_get', array( 'resource' => 'collection_sharing' ) ),
);
foreach ( $sharing_reads as $case ) {
	$sharing_read = $class::normalize( $case[0], $case[1] );
	mcp_oauth_manifest_same( array( 'library.read', 'library.sharing' ), $sharing_read['scopes'], 'Explicit sharing inspection requires sharing scope.' );
	mcp_oauth_manifest_same( true, $sharing_read['sharing'], 'Explicit sharing inspection is classified as sharing.' );
}

$issue_preview = $class::normalize( 'library_create', array( 'resource' => 'periodical_issue', 'dry_run' => true, 'data' => array( 'periodical_id' => 3 ) ) );
mcp_oauth_manifest_same( array( 'library.content.write', 'library.read' ), $issue_preview['scopes'], 'Even a dry run of a new periodical issue needs the right to write.' );

$scope_cases = array(
	array( 'library_create', array( 'resource' => 'comment' ), array( 'library.personal.write', 'library.read' ) ),
	array( 'library_create', array( 'resource' => 'annotation' ), array( 'library.personal.write', 'library.read' ) ),
	array( 'library_update', array( 'resource' => 'reading_progress' ), array( 'library.personal.write', 'library.read' ) ),
	array( 'library_update', array( 'resource' => 'user_settings' ), array( 'library.personal.write', 'library.read' ) ),
	array( 'library_delete', array( 'resource' => 'annotation' ), array( 'library.personal.write', 'library.read' ) ),
	array( 'library_create', array( 'resource' => 'item' ), array( 'library.content.write', 'library.read' ) ),
	array( 'library_update', array( 'resource' => 'item' ), array( 'library.content.write', 'library.read' ) ),
	array( 'library_delete', array( 'resource' => 'item' ), array( 'library.content.write', 'library.read' ) ),
	array( 'library_ensure', array( 'resource' => 'network_author' ), array( 'library.content.write', 'library.read' ) ),
	array( 'library_upload', array( 'action' => 'generate_previews' ), array( 'library.content.write', 'library.read' ) ),
	array( 'library_toc', array( 'action' => 'publish' ), array( 'library.content.write', 'library.read' ) ),
	array( 'library_toc', array( 'action' => 'describe' ), array( 'library.content.write', 'library.read' ) ),
	array( 'library_toc', array( 'action' => 'contributions' ), array( 'library.read' ) ),
	array( 'library_search', array( 'resource' => 'contents_entries' ), array( 'library.read' ) ),
	array( 'library_translation_runs', array( 'action' => 'start' ), array( 'library.content.write', 'library.read' ) ),
	array( 'library_translation_runs', array( 'action' => 'claim' ), array( 'library.content.write', 'library.read' ) ),
	array( 'library_translation_runs', array( 'action' => 'submit' ), array( 'library.content.write', 'library.read' ) ),
	array( 'library_translation_runs', array( 'action' => 'status' ), array( 'library.read' ) ),
	array( 'library_translation_runs', array( 'action' => 'overview' ), array( 'library.read' ) ),
	array( 'library_translation_runs', array( 'action' => 'get_batch' ), array( 'library.content.write', 'library.read' ) ),
	array( 'library_create', array( 'resource' => 'book_import' ), array( 'library.content.write', 'library.import', 'library.read' ) ),
	array( 'library_upload', array( 'action' => 'process_gdrive_file' ), array( 'library.content.write', 'library.import', 'library.read' ) ),
	array( 'library_upload', array( 'action' => 'youtube_upload_url' ), array( 'library.content.write', 'library.import', 'library.read' ) ),
	array( 'library_private_pdf_import', array( 'action' => 'status' ), array( 'library.content.write', 'library.import', 'library.read' ) ),
);
foreach ( $scope_cases as $case ) {
	$scopes = $class::normalize( $case[0], $case[1] )['scopes'];
	sort( $case[2], SORT_STRING );
	mcp_oauth_manifest_same( $case[2], $scopes, $case[0] . ' receives its finite base scope set.' );
}

$explicit_share_operations = array(
	array( 'library_create', array( 'resource' => 'item_share' ) ),
	array( 'library_create', array( 'resource' => 'collection_share' ) ),
	array( 'library_delete', array( 'resource' => 'item_share' ) ),
	array( 'library_delete', array( 'resource' => 'collection_share' ) ),
);
foreach ( $explicit_share_operations as $case ) {
	$share = $class::normalize( $case[0], $case[1] );
	mcp_oauth_manifest_same( array( 'library.content.write', 'library.read', 'library.sharing' ), $share['scopes'], 'Explicit share mutation requires content-write and sharing scope.' );
	mcp_oauth_manifest_same( true, $share['sharing'], 'Explicit share mutation is classified as sharing.' );
}

$audience_keys = array( 'visibility', 'access_level', 'bp_group_id', 'bp_group_ids' );
foreach ( $audience_keys as $audience_key ) {
	$audience_write = $class::normalize(
		'library_update',
		array(
			'resource' => 'item',
			'data'     => array( 'nested' => array( $audience_key => 'opaque-value' ) ),
		)
	);
	mcp_oauth_manifest_same( array( 'library.content.write', 'library.read', 'library.sharing' ), $audience_write['scopes'], "Nested {$audience_key} field adds the sharing consent scope." );
	mcp_oauth_manifest_same( false, $audience_write['sharing'], 'Conditional audience consent does not classify the call as an explicit sharing operation.' );
}

$audience_param_operations = array(
	array( 'library_create', 'item' ),
	array( 'library_update', 'item' ),
	array( 'library_create', 'collection' ),
	array( 'library_update', 'collection' ),
);
foreach ( $audience_param_operations as $audience_operation ) {
	foreach ( $audience_keys as $audience_key ) {
		$audience_params = $class::normalize(
			$audience_operation[0],
			array(
				'resource' => $audience_operation[1],
				'params'   => array( $audience_key => 'opaque-value' ),
			)
		);
		$operation_name  = $audience_operation[0] . '.' . $audience_operation[1];
		mcp_oauth_manifest_same( array( 'library.content.write', 'library.read', 'library.sharing' ), $audience_params['scopes'], "{$operation_name} params.{$audience_key} adds the sharing consent scope." );
	}
	$nested_audience_params = $class::normalize(
		$audience_operation[0],
		array(
			'resource' => $audience_operation[1],
			'params'   => array( 'nested' => array( 'visibility' => 'opaque-value' ) ),
		)
	);
	$operation_name         = $audience_operation[0] . '.' . $audience_operation[1];
	mcp_oauth_manifest_same( array( 'library.content.write', 'library.read', 'library.sharing' ), $nested_audience_params['scopes'], "{$operation_name} nested params visitor field adds the sharing consent scope." );
}

$mixed_audience = $class::normalize(
	'library_update',
	array(
		'resource' => 'item_patch',
		'data'     => array( 'expected_revision' => 4 ),
		'params'   => array( 'access_level' => 'public' ),
	)
);
mcp_oauth_manifest_same( array( 'library.content.write', 'library.read', 'library.sharing' ), $mixed_audience['scopes'], 'A params audience field adds sharing scope even when data has no audience field.' );

$conditional_operations = array(
	array( 'library_create', 'item' ),
	array( 'library_create', 'collection' ),
	array( 'library_update', 'item' ),
	array( 'library_update', 'item_patch' ),
	array( 'library_update', 'collection' ),
);
foreach ( $conditional_operations as $case ) {
	$operation = $case[0] . '.' . $case[1];
	mcp_oauth_manifest_same( array( 'library.sharing' ), $definitions[ $operation ]['conditional_scopes'], "{$operation} declares audience-conditioned sharing scope." );
	$without_audience = 'library_create' === $case[0] ? array(
		'resource' => $case[1],
		'data'     => array( 'title' => 'Example' ),
	) : array(
		'resource' => $case[1],
		'data'     => array( 'title' => 'Example' ),
	);
	mcp_oauth_manifest_same( array( 'library.content.write', 'library.read' ), $class::normalize( $case[0], $without_audience )['scopes'], "{$operation} without audience fields needs no sharing consent." );
}

$scopes_before_read           = count( $GLOBALS['mcp_oauth_manifest_sanitize_calls'] );
$conditional_args             = array(
	'resource' => 'item',
	'data'     => array( 'nested' => array( 'visibility' => 'private' ) ),
);
$conditional_operation        = $class::normalize( 'library_update', $conditional_args );
$calls_before_required_scopes = count( $GLOBALS['mcp_oauth_manifest_sanitize_calls'] );
$required_scopes              = $class::required_scopes( $conditional_operation['name'], $conditional_operation['arguments'] );
mcp_oauth_manifest_same( $calls_before_required_scopes, count( $GLOBALS['mcp_oauth_manifest_sanitize_calls'] ), 'required_scopes consumes normalized arguments without sanitizing again.' );
mcp_oauth_manifest_same( array( 'library.content.write', 'library.read', 'library.sharing' ), $required_scopes, 'required_scopes returns the complete sorted conditional set.' );
mcp_oauth_manifest_assert( $scopes_before_read <= count( $GLOBALS['mcp_oauth_manifest_sanitize_calls'] ), 'Scope calls do not reduce or rewrite sanitizer history.' );

$GLOBALS['mcp_oauth_manifest_sanitize_calls'] = array();
$preview_target_args                          = array(
	'resource' => 'ITEM',
	'id'       => 42,
	'dry_run'  => false,
	'data'     => array( 'title' => 'Example' ),
);
$direct_target                                = $class::normalize( 'library_update', $preview_target_args );
$preview_result                               = $class::normalize(
	'library_preview',
	array(
		'tool'      => 'library_update',
		'arguments' => $preview_target_args,
	)
);
mcp_oauth_manifest_same( array( 'ITEM', 'ITEM' ), $GLOBALS['mcp_oauth_manifest_sanitize_calls'], 'Direct and preview target normalization each sanitize their own selector exactly once.' );
mcp_oauth_manifest_same( 'library_update', $preview_result['tool'], 'Preview resolves to its actual native target tool.' );
mcp_oauth_manifest_same( 'library_update.item', $preview_result['name'], 'Preview uses the target operation name.' );
mcp_oauth_manifest_same( $direct_target['arguments'], $preview_result['arguments'], 'Preview target arguments match direct target normalization.' );
mcp_oauth_manifest_same( $direct_target['scopes'], $preview_result['scopes'], 'Preview target scopes exactly match direct target requirements.' );
mcp_oauth_manifest_same( true, $preview_result['preview'], 'Preview wrapper is always marked preview.' );

$dry_run_args = array(
	'resource' => 'item',
	'dry_run'  => true,
	'data'     => array( 'title' => 'Example' ),
);
$dry_run      = $class::normalize( 'library_update', $dry_run_args );
mcp_oauth_manifest_same( true, $dry_run['preview'], 'Exact boolean dry_run true resolves as a preview.' );
mcp_oauth_manifest_same( true, $dry_run['arguments']['dry_run'], 'Native dry_run remains available to the preview dispatcher.' );
mcp_oauth_manifest_same( $direct_target['scopes'], $dry_run['scopes'], 'Dry-run and direct target share the same scope requirements.' );
$non_boolean_dry_run = $class::normalize(
	'library_update',
	array(
		'resource' => 'item',
		'dry_run'  => 1,
	)
);
mcp_oauth_manifest_same( false, $non_boolean_dry_run['preview'], 'Only exact boolean true enables dry-run preview.' );
mcp_oauth_manifest_same( 1, $non_boolean_dry_run['arguments']['dry_run'], 'Other dry_run values remain unchanged for native validation.' );

$GLOBALS['mcp_oauth_manifest_sanitize_calls'] = array();
$normalized_upload                            = $class::normalize(
	'library_upload',
	array(
		'action'  => 'generate_previews',
		'dry_run' => true,
	)
);
mcp_oauth_manifest_same( array( 'generate_previews' ), $GLOBALS['mcp_oauth_manifest_sanitize_calls'], 'A dry-run upload selector is sanitized only once.' );
mcp_oauth_manifest_same( true, $normalized_upload['preview'], 'Upload mutation dry_run is a preview.' );
mcp_oauth_manifest_same( false, $normalized_upload['provider_upload'], 'Non-provider upload actions do not need URL capability wrapping.' );

mcp_oauth_manifest_rejects(
	static function () use ( $class ): void {
		$class::normalize(
			'library_preview',
			array(
				'tool'      => 'library_get',
				'arguments' => array( 'resource' => 'item' ),
			)
		);
	},
	'Preview rejects read-only targets before any native operation can run.'
);
mcp_oauth_manifest_rejects(
	static function () use ( $class ): void {
		$class::normalize(
			'library_preview',
			array(
				'tool'      => 'library_private_pdf_import',
				'arguments' => array( 'action' => 'stage' ),
			)
		);
	},
	'Preview rejects private PDF import targets.'
);
mcp_oauth_manifest_rejects(
	static function () use ( $class ): void {
		$class::normalize(
			'library_preview',
			array(
				'tool'      => 'library_shortcode',
				'arguments' => array(),
			)
		);
	},
	'Preview rejects selector-free read targets.'
);
mcp_oauth_manifest_rejects(
	static function () use ( $class ): void {
		$class::normalize(
			'library_preview',
			array(
				'tool'      => 'library_preview',
				'arguments' => array(
					'tool'      => 'library_update',
					'arguments' => array( 'resource' => 'item' ),
				),
			)
		);
	},
	'Nested preview targets are rejected.'
);
mcp_oauth_manifest_rejects(
	static function () use ( $class ): void {
		$class::normalize(
			'library_preview',
			array(
				'tool'      => 'library_update',
				'arguments' => 'not-an-array',
			)
		);
	},
	'Preview requires an argument array.'
);
mcp_oauth_manifest_rejects(
	static function () use ( $class ): void {
		$class::normalize(
			'library_preview',
			array(
				'tool'      => 'library_toc',
				'arguments' => array( 'action' => 'read' ),
			)
		);
	},
	'TOC reads cannot be previewed.'
);
mcp_oauth_manifest_rejects(
	static function () use ( $class ): void {
		$class::normalize(
			'library_toc',
			array(
				'action'  => 'read',
				'dry_run' => true,
			)
		);
	},
	'TOC read dry_run is rejected.'
);
mcp_oauth_manifest_same( 0, $GLOBALS['mcp_oauth_manifest_wordpress_reads'], 'Malformed previews reject without a WordPress data read.' );

$GLOBALS['mcp_oauth_manifest_sanitize_calls'] = array();
mcp_oauth_manifest_rejects(
	static function () use ( $class ): void {
		$class::normalize( 'not_a_tool', array() );
	},
	'Unknown tools are rejected.'
);
mcp_oauth_manifest_rejects(
	static function () use ( $class ): void {
		$class::normalize( 'library_get', array( 'resource' => 'not_a_resource' ) );
	},
	'Unknown resource selectors are rejected.'
);
mcp_oauth_manifest_same( array( 'not_a_resource' ), $GLOBALS['mcp_oauth_manifest_sanitize_calls'], 'Unknown resource selectors still pass through sanitize_key exactly once before rejection.' );
mcp_oauth_manifest_rejects(
	static function () use ( $class ): void {
		$class::normalize( 'library_private_pdf_import', array( 'action' => 'Preflight' ) );
	},
	'Private PDF actions remain case-sensitive.'
);
mcp_oauth_manifest_rejects(
	static function () use ( $class ): void {
		$class::normalize( 'library_toc', array( 'action' => 'contributions', 'dry_run' => true ) );
	},
	'A read of entry facts cannot be previewed.'
);
mcp_oauth_manifest_rejects(
	static function () use ( $class ): void {
		$class::normalize( 'library_toc', array( 'action' => 'READ' ) );
	},
	'TOC actions remain case-sensitive.'
);
mcp_oauth_manifest_same( array( 'not_a_resource' ), $GLOBALS['mcp_oauth_manifest_sanitize_calls'], 'Exact-case native enums are not sanitized.' );
mcp_oauth_manifest_rejects(
	static function () use ( $class ): void {
		$class::normalize( 'library_upload', array( 'action' => 'unknown' ) );
	},
	'Unknown upload actions are rejected.'
);
mcp_oauth_manifest_same( array( 'not_a_resource', 'unknown' ), $GLOBALS['mcp_oauth_manifest_sanitize_calls'], 'Unknown upload actions are sanitized exactly once before rejection.' );
mcp_oauth_manifest_rejects(
	static function () use ( $class ): void {
		$class::required_scopes( 'unknown.operation', array() );
	},
	'Unknown operation names fail closed at scope admission.'
);

$depth_control_data = array( 'visibility' => 'private' );
for ( $depth_index = 0; $depth_index < 31; $depth_index++ ) {
	$depth_control_data = array( 'nested' => $depth_control_data );
}
$depth_control = $class::normalize(
	'library_update',
	array(
		'resource' => 'item',
		'data'     => $depth_control_data,
	)
);
mcp_oauth_manifest_assert( in_array( 'library.sharing', $depth_control['scopes'], true ), 'Audience fields at the maximum supported array depth are detected.' );

$depth_data = array( 'visibility' => 'private' );
for ( $depth_index = 0; $depth_index < 32; $depth_index++ ) {
	$depth_data = array( 'nested' => $depth_data );
}
$depth_arguments = array(
	'resource' => 'item',
	'data'     => $depth_data,
);
mcp_oauth_manifest_rejects(
	static function () use ( $class, $depth_arguments ): void {
		$class::normalize( 'library_update', $depth_arguments );
	},
	'Audience scans reject data exceeding the maximum nested array depth.'
);

$maximum_entries = array_fill( 0, 10000, 'value' );
$entry_control   = $class::normalize(
	'library_update',
	array(
		'resource' => 'item',
		'data'     => $maximum_entries,
	)
);
mcp_oauth_manifest_same( array( 'library.content.write', 'library.read' ), $entry_control['scopes'], 'The maximum supported data entry count is accepted.' );

$too_many_entries = array_fill( 0, 10001, 'value' );
mcp_oauth_manifest_rejects(
	static function () use ( $class, $too_many_entries ): void {
		$class::normalize(
			'library_update',
			array(
				'resource' => 'item',
				'data'     => $too_many_entries,
			)
		);
	},
	'Audience scans reject data exceeding the maximum array entry count.'
);

$depth_params_data = array( 'visibility' => 'private' );
for ( $depth_index = 0; $depth_index < 32; $depth_index++ ) {
	$depth_params_data = array( 'nested' => $depth_params_data );
}
mcp_oauth_manifest_rejects(
	static function () use ( $class, $depth_params_data ): void {
		$class::normalize(
			'library_update',
			array(
				'resource' => 'item',
				'params'   => $depth_params_data,
			)
		);
	},
	'Audience scans reject params exceeding the maximum nested array depth.'
);

$too_many_param_entries = array_fill( 0, 10001, 'value' );
mcp_oauth_manifest_rejects(
	static function () use ( $class, $too_many_param_entries ): void {
		$class::normalize(
			'library_update',
			array(
				'resource' => 'item',
				'params'   => $too_many_param_entries,
			)
		);
	},
	'Audience scans reject params exceeding the maximum array entry count.'
);

mcp_oauth_manifest_same( 0, $GLOBALS['mcp_oauth_manifest_wordpress_reads'], 'Manifest normalization never reads WordPress state.' );

echo "mcp-oauth-manifest: ok\n";
