<?php

declare(strict_types=1);

// Protected LMS PDF/EPUB resumable-upload lifecycle (Library side only).
// Reuse the bounded provider/database doubles from the subtitle fixture while
// stopping it before its own scenarios execute.

function free_library_generate_pdf_covers( $pdf_path, $file_name_base, $max_pages = 3 ) {
	unset( $pdf_path, $file_name_base, $max_pages );
	$GLOBALS['lms_document_pdf_cover_calls'] = ( $GLOBALS['lms_document_pdf_cover_calls'] ?? 0 ) + 1;
	return new WP_Error( 'pdf_cover_unavailable', 'Synthetic cover generation is disabled.' );
}

function set_transient( $key, $value, $expiration ) {
	$GLOBALS['lms_document_transients'][ $key ] = [ 'value' => $value, 'expiration' => $expiration ];
	return true;
}

define( 'FREE_LIBRARY_LMS_SUBTITLE_FIXTURE_ONLY', true );
require_once __DIR__ . '/lms-drive-subtitle-regression.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-epub-validator.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-epub-extractor.php';

function lms_document_assert( $condition, $message ) {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function lms_document_error( $value, $code, $message ) {
	lms_document_assert( is_wp_error( $value ) && $code === $value->get_error_code(), $message . ' (got ' . ( is_wp_error( $value ) ? $value->get_error_code() : gettype( $value ) ) . ')' );
}

function lms_document_response( $value, $message ) {
	lms_document_assert( $value instanceof WP_REST_Response, $message . ' (got ' . ( is_wp_error( $value ) ? $value->get_error_code() : gettype( $value ) ) . ')' );
	return $value->get_data();
}

function lms_document_remove_tree( $path ) {
	if ( is_link( $path ) || is_file( $path ) ) {
		unlink( $path );
		return;
	}
	if ( ! is_dir( $path ) ) return;
	foreach ( scandir( $path ) as $entry ) {
		if ( '.' === $entry || '..' === $entry ) continue;
		lms_document_remove_tree( $path . '/' . $entry );
	}
	rmdir( $path );
}

$lms_document_callback_names = [
	'lms_version_fields',
	'lms_claim_metadata',
	'assert_staged_lms_claim',
	'canonical_version_payload',
	'gdrive_adoption_size',
	'persist_extracted_toc_advisory',
];
$missing_lms_document_callbacks_rejected = false;
try {
	new Free_Library_LMS_Document_Upload_Service( [] );
} catch ( InvalidArgumentException $error ) {
	$missing_lms_document_callbacks_rejected = true;
}
lms_document_assert( $missing_lms_document_callbacks_rejected, 'The document service must reject an incomplete internal callback set.' );
$lms_document_callbacks = array_fill_keys( $lms_document_callback_names, static function() { return null; } );
$lms_document_callbacks['client_callback'] = static function() { return null; };
$unexpected_lms_document_callback_rejected = false;
try {
	new Free_Library_LMS_Document_Upload_Service( $lms_document_callbacks );
} catch ( InvalidArgumentException $error ) {
	$unexpected_lms_document_callback_rejected = true;
}
lms_document_assert( $unexpected_lms_document_callback_rejected, 'The document service must reject arbitrary callbacks outside its named internal contract.' );
$lms_document_callbacks = array_diff_key( $lms_document_callbacks, [ 'client_callback' => true ] );
$lms_document_callbacks['lms_version_fields'] = 'not-callable';
$invalid_lms_document_callback_rejected = false;
try {
	new Free_Library_LMS_Document_Upload_Service( $lms_document_callbacks );
} catch ( InvalidArgumentException $error ) {
	$invalid_lms_document_callback_rejected = true;
}
lms_document_assert( $invalid_lms_document_callback_rejected, 'The document service must reject non-callable internal helpers.' );

$include_dir = ABSPATH . 'wp-admin/includes';
if ( ! is_dir( $include_dir ) ) mkdir( $include_dir, 0777, true );
foreach ( [ 'media.php', 'file.php', 'image.php' ] as $include_file ) {
	file_put_contents( $include_dir . '/' . $include_file, "<?php\n" );
}

$GLOBALS['fl_options'] = [ 'free_library_google_drive_folder_id' => 'folder-1' ];
$GLOBALS['fl_preflight'] = [
	'decision' => 'allow',
	'reason' => 'policy_allowed',
	'course_id' => 41,
	'entity_type' => 'attachment',
	'entity_id' => 31,
	'role' => 'main',
	'language_code' => 'en',
	'timeline_group' => 'original',
	'expected_revision' => 9,
	'source_version_id' => 0,
	'current_revision' => 9,
	'contract_version' => 1,
	'source' => 'gateway',
];
$GLOBALS['fl_gdrive_processing_max'] = 64;
$doc_context = [
	'lms_course_id' => 41,
	'lms_entity_type' => 'attachment',
	'lms_entity_id' => 31,
	'version_role' => 'main',
	'language_code' => 'en',
	'timeline_group' => 'original',
	'expected_revision' => 9,
];
$upload_id = str_repeat( 'A', 64 );
$document_bytes = "%PDF-1.7\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n";
$document_sha256 = hash( 'sha256', $document_bytes );

// Invalid names, MIME declarations, over-limit sizes and lineage IDs must all
// fail before the private folder is ensured or a provider session is allocated.
$provider_counts_before = [
	'resource_ensure_calls' => Free_Library_Google_Drive_API::$resource_ensure_calls,
	'resumable_folders' => count( Free_Library_Google_Drive_API::$resumable_folders ),
	'versions' => $db->versions,
];
$invalid_requests = [
	[ '../hostile.pdf', 'application/pdf', 10, $upload_id, 'lms_document_filename_invalid' ],
	[ 'mismatch.pdf', 'application/epub+zip', 10, $upload_id, 'lms_document_mime_mismatch' ],
	[ 'oversize.pdf', 'application/pdf', 65, $upload_id, 'upload_size_limit' ],
	[ 'bad-id.pdf', 'application/pdf', 10, 'not-a-64-char-id', 'resource_upload_id_invalid' ],
];
foreach ( $invalid_requests as $invalid_request ) {
	$invalid = $controller->get_gdrive_upload_url( new FL_Drive_Sub_Request( array_merge( $doc_context, [
		'file_name' => $invalid_request[0],
		'file_type' => $invalid_request[1],
		'file_size' => $invalid_request[2],
		'resource_upload_id' => $invalid_request[3],
	] ) ) );
	lms_document_error( $invalid, $invalid_request[4], 'Invalid declarations must be rejected before provider allocation.' );
}
lms_document_assert( Free_Library_Google_Drive_API::$resource_ensure_calls === $provider_counts_before['resource_ensure_calls'], 'Invalid declarations must not ensure the private resource archive.' );
lms_document_assert( count( Free_Library_Google_Drive_API::$resumable_folders ) === $provider_counts_before['resumable_folders'], 'Invalid declarations must not allocate resumable provider objects.' );
lms_document_assert( $provider_counts_before['versions'] === $db->versions, 'Invalid declarations must not create staged versions.' );
$GLOBALS['fl_gdrive_processing_max'] = 4096;

// A shared resource archive fails closed before staging or session creation.
Free_Library_Google_Drive_API::$folder_private = false;
$shared_folder = $controller->get_gdrive_upload_url( new FL_Drive_Sub_Request( array_merge( $doc_context, [
	'file_name' => 'course.pdf',
	'file_type' => 'application/pdf',
	'file_size' => strlen( $document_bytes ),
] ) ) );
lms_document_error( $shared_folder, 'resource_archive_folder_not_private', 'A shared resource archive must refuse document allocation.' );
lms_document_assert( count( Free_Library_Google_Drive_API::$resumable_folders ) === $provider_counts_before['resumable_folders'] && $provider_counts_before['versions'] === $db->versions, 'A shared archive must not allocate a session or staged version.' );
Free_Library_Google_Drive_API::$folder_private = true;

// One ticket matrix covers ordinary, subtitle and document staging consumers.
$ticket_preflight_preimage = $GLOBALS['fl_preflight'];
$ticket_database_preimage  = get_object_vars( $db );
$ticket_provider_preimage  = array();
foreach ( array( 'resumable_results', 'resumable_folders', 'resumable_purposes', 'ensure_calls', 'resource_ensure_calls' ) as $ticket_property ) {
	$ticket_provider_preimage[ $ticket_property ] = Free_Library_Google_Drive_API::${$ticket_property};
}
$ticket_valid   = array(
	'file_id'    => 'drive-ticket-exact-1',
	'upload_url' => 'https://upload.invalid/session?opaque=a%2Fb&part=1',
	'extra'      => 'ignored-provider-field',
);
$ticket_invalid = array(
	array(
		'file_id'    => $ticket_valid['file_id'],
		'upload_url' => array( $ticket_valid['upload_url'] ),
	),
	null,
	false,
	true,
	17,
	'invalid-ticket',
	(object) $ticket_valid,
	array(),
);
foreach ( array( 'file_id', 'upload_url' ) as $ticket_field ) {
	$ticket_missing = $ticket_valid;
	unset( $ticket_missing[ $ticket_field ] );
	$ticket_invalid[] = $ticket_missing;
	foreach ( array( null, false, 17, 1.5, array(), new stdClass(), '', " \r\n\t" ) as $ticket_bad_value ) {
		$ticket_invalid[] = array_replace( $ticket_valid, array( $ticket_field => $ticket_bad_value ) );
	}
}
$ticket_variants = array(
	'ordinary' => array(
		'context' => array(),
		'role'    => 'main',
		'name'    => 'ticket.bin',
		'mime'    => 'application/octet-stream',
		'folder'  => null,
	),
	'subtitle' => array(
		'context' => $lms_params,
		'role'    => 'subtitle',
		'name'    => 'ticket.srt',
		'mime'    => 'application/x-subrip',
		'folder'  => 'folder-arch-1',
	),
	'document' => array(
		'context' => $doc_context,
		'role'    => 'main',
		'name'    => 'ticket.pdf',
		'mime'    => 'application/pdf',
		'folder'  => 'folder-resource-1',
	),
);
// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Fixture-only warning-to-failure boundary; restored in finally.
set_error_handler(
	static function ( $severity, $message ) {
		unset( $severity, $message );
		throw new RuntimeException( 'Synthetic ticket admission emitted a warning.' );
	}
);
$ticket_editor_preimage = $GLOBALS['fl_editor'] ?? false;
try {
	foreach ( $ticket_variants as $ticket_variant => $ticket_details ) {
		$GLOBALS['fl_editor']    = 'ordinary' === $ticket_variant ? true : $ticket_editor_preimage;
		$GLOBALS['fl_preflight'] = array_replace( $ticket_preflight_preimage, array( 'role' => $ticket_details['role'] ) );
		$ticket_request          = new FL_Drive_Sub_Request(
			array_merge(
				$ticket_details['context'],
				array(
					'file_name' => $ticket_details['name'],
					'file_type' => $ticket_details['mime'],
					'file_size' => 10,
				)
			)
		);
		$ticket_cases            = $ticket_invalid;
		$ticket_cases[]          = new WP_Error( 'synthetic_ticket_failure', 'Synthetic upload-session refusal.', array( 'status' => 503 ) );
		foreach ( $ticket_cases as $ticket_case ) {
			Free_Library_Google_Drive_API::$resumable_results = array( $ticket_case );
			$ticket_before                                    = array( $db->versions, $db->audits, $db->insert_id, $db->next_version_id, $db->item_version_insert_calls );
			$ticket_deleted_before                            = Free_Library_Google_Drive_API::$deleted;
			$ticket_uploads_before                            = Free_Library_Google_Drive_API::$uploads;
			$ticket_temps_before                              = $GLOBALS['fl_tempnam_paths'];
			$ticket_result                                    = $controller->get_gdrive_upload_url( $ticket_request );
			lms_document_error( $ticket_result, 'gdrive_error', $ticket_variant . ' refuses a malformed or failed provider ticket.' );
			$ticket_expected_message = is_wp_error( $ticket_case ) ? 'Failed to get upload URL: Synthetic upload-session refusal.' : 'Failed to get upload URL: The provider returned an invalid upload session.';
			lms_document_assert( $ticket_expected_message === $ticket_result->get_error_message() && array( 'status' => 500 ) === $ticket_result->get_error_data(), 'Ticket refusal uses the exact finite error mapping without provider values.' );
			lms_document_assert( array( $db->versions, $db->audits, $db->insert_id, $db->next_version_id, $db->item_version_insert_calls ) === $ticket_before, 'Ticket refusal performs no canonical insert and retains rows and database identities.' );
			lms_document_assert( Free_Library_Google_Drive_API::$deleted === $ticket_deleted_before && Free_Library_Google_Drive_API::$uploads === $ticket_uploads_before && $ticket_temps_before === $GLOBALS['fl_tempnam_paths'], 'Ticket refusal neither deletes an uncertain provider object nor processes local or provider bytes.' );
			lms_document_assert( array() === Free_Library_Google_Drive_API::$resumable_results && end( Free_Library_Google_Drive_API::$resumable_folders ) === $ticket_details['folder'], 'Each refusal reaches the intended provider path and retains its destination.' );
		}
		Free_Library_Google_Drive_API::$resumable_results = array( $ticket_valid );
		$ticket_insert_before                             = $db->item_version_insert_calls;
		$ticket_payload                                   = lms_document_response( $controller->get_gdrive_upload_url( $ticket_request ), 'A valid ticket with extra provider fields still stages.' );
		$ticket_row                                       = $db->versions[ $ticket_payload['staged_file_id'] ];
		lms_document_assert( $ticket_valid['upload_url'] === $ticket_payload['upload_url'] && $ticket_valid['file_id'] === $ticket_payload['gdrive_id'] && $ticket_valid['file_id'] === $ticket_row['source_value'], 'Valid ticket values are preserved exactly in the existing stage and response.' );
		lms_document_assert( $ticket_insert_before + 1 === $db->item_version_insert_calls && ! isset( $ticket_payload['extra'] ) && ! isset( $ticket_row['extra'] ), 'A valid ticket makes one canonical insert without forwarding unknown provider fields.' );
	}
} finally {
	restore_error_handler();
	$GLOBALS['fl_preflight'] = $ticket_preflight_preimage;
	$GLOBALS['fl_editor']    = $ticket_editor_preimage;
	foreach ( $ticket_database_preimage as $ticket_property => $ticket_value ) {
		$db->$ticket_property = $ticket_value;
	}
	foreach ( $ticket_provider_preimage as $ticket_property => $ticket_value ) {
		Free_Library_Google_Drive_API::${$ticket_property} = $ticket_value;
	}
}

// A valid declaration is frozen apart from the separately scoped LMS claim.
Free_Library_Google_Drive_API::$next_resumable_id = 'drive-document-raw-1';
$start = lms_document_response( $controller->get_gdrive_upload_url( new FL_Drive_Sub_Request( array_merge( $doc_context, [
	'file_name' => 'course notes.pdf',
	'file_type' => 'application/pdf',
	'file_size' => strlen( $document_bytes ),
	'expected_sha256' => $document_sha256,
	'resource_upload_id' => $upload_id,
] ) ) ), 'A valid LMS main PDF declaration must start.' );
$staged_id = (int) $start['staged_file_id'];
lms_document_assert( 'drive-document-raw-1' === $start['gdrive_id'] && $staged_id > 0, 'Start must return the raw provider identity and staged Library version identity.' );
lms_document_assert( 'folder-resource-1' === end( Free_Library_Google_Drive_API::$resumable_folders ), 'Raw document bytes must be allocated in the dedicated resource archive, never the shared media root.' );
lms_document_assert( 'resource' === end( Free_Library_Google_Drive_API::$resumable_purposes ), 'The resumable upload must be explicitly bound to the resource archive purpose.' );
$staged = $db->versions[ $staged_id ];
$staged_metadata = json_decode( $staged['source_metadata'], true );
$declaration = $staged_metadata['lms_document_upload'] ?? null;
lms_document_assert( is_array( $declaration ) && 'drive-document-raw-1' === $declaration['original_drive_id'], 'The staged document envelope must preserve its original Drive identity.' );
lms_document_assert( $upload_id === $declaration['resource_upload_id'] && $document_sha256 === $declaration['expected_sha256'], 'The operation lineage ID and expected digest must be frozen in the document envelope.' );
lms_document_assert( strlen( $document_bytes ) === $declaration['declared_size'] && 'application/pdf' === $declaration['declared_mime'], 'The exact byte and MIME declaration must be frozen.' );
lms_document_assert( isset( $staged_metadata['lms_upload_claim'] ) && ! isset( $staged_metadata['upload_url'] ) && ! isset( $staged_metadata['upload_uri'] ) && false === strpos( $staged['source_metadata'], 'https://drive.test/upload/' ), 'The private declaration remains separate from the LMS claim and stores no upload URI/token.' );

Free_Library_Google_Drive_API::$files['drive-document-raw-1'] = [
	'name' => 'course-notes.pdf',
	'mime' => 'application/pdf',
	'size' => strlen( $document_bytes ),
	'trashed' => false,
	'bytes' => $document_bytes,
	'parents' => [ 'folder-resource-1' ],
];
$completion = array_merge( $doc_context, [
	'gdrive_id' => 'drive-document-raw-1',
	'staged_file_id' => $staged_id,
	'visibility' => 'private',
	'expected_revision' => 10,
	'file_name' => 'course notes.pdf',
	'file_type' => 'application/pdf',
	'file_size' => strlen( $document_bytes ),
	'expected_sha256' => $document_sha256,
	'resource_upload_id' => $upload_id,
] );
$downloads_before = Free_Library_Google_Drive_API::$downloads;
$uploads_before = count( Free_Library_Google_Drive_API::$uploads );
$resource_ensures_before = Free_Library_Google_Drive_API::$resource_ensure_calls;
Free_Library_Origins::$files = array();
$done = lms_document_response( $controller->process_gdrive_file( new FL_Drive_Sub_Request( $completion ) ), 'The verified LMS PDF must complete.' );
$document_origin = Free_Library_Origins::$files[0] ?? array( 0, array() );
lms_document_assert( $staged_id === $document_origin[0] && 'upload' === $document_origin[1]['route'] && 'course notes.pdf' === $document_origin[1]['name'] && 'sha256:' . $document_sha256 === $document_origin[1]['content_hash'], 'A course document is recorded with the name it came with, not the one it is stored under, and the hash of the bytes that came.' );
lms_document_assert( ! isset( $done['arrival'] ), 'What Drive said of the file must not reach the response.' );
lms_document_assert( $staged_id === (int) $done['file_id'] && $staged_id === (int) $done['library_version_id'], 'Completion must preserve the original staged version identity.' );
lms_document_assert( 'ready' === $done['library_version']['readiness_status'] && 'drive-arch-1' === $done['library_version']['provider_ref'], 'Completion must return the canonical provider payload for the original staged version.' );
lms_document_assert( $document_sha256 === $done['document_checksum']['original_sha256'], 'The completion receipt must bind the verified raw bytes.' );
$lms_document_pdf_cover_calls = (int) ( $GLOBALS['lms_document_pdf_cover_calls'] ?? 0 );
lms_document_assert( 0 === $lms_document_pdf_cover_calls, 'Private LMS PDF processing must not invoke the public cover writer.' );
$canonical_upload = end( Free_Library_Google_Drive_API::$uploads );
lms_document_assert( true === $canonical_upload['private'] && 'folder-resource-1' === $canonical_upload['folder'] && 'resource' === $canonical_upload['private_archive_purpose'], 'Canonical re-upload must be private in the exact server-resolved resource folder.' );
lms_document_assert( 'folder-1' !== $canonical_upload['folder'] && [] === Free_Library_Google_Drive_API::$visibility, 'Canonical course documents must never use the shared root or provider-anyone visibility.' );
lms_document_assert( $downloads_before + 1 === Free_Library_Google_Drive_API::$downloads && $uploads_before + 1 === count( Free_Library_Google_Drive_API::$uploads ), 'First completion must perform exactly one bounded download and one canonical provider write.' );
$ready_row = $db->versions[ $staged_id ];
$ready_metadata = json_decode( $ready_row['source_metadata'], true );
$ready_document = $ready_metadata['lms_document_upload'] ?? [];
lms_document_assert( 'drive-document-raw-1' === $ready_document['original_drive_id'] && 'ready' === $ready_document['upload_state'], 'The ready row must retain the frozen original Drive declaration.' );
lms_document_assert( true === ( $ready_metadata['library_private'] ?? null ), 'The ready row must say that only the Library hands the document out.' );
lms_document_assert( $document_sha256 === $ready_document['original_sha256'] && $done['document_checksum']['canonical_sha256'] === $ready_document['canonical_sha256'], 'Original and canonical digests must remain distinct server receipts.' );

// A byte-identical retry after readiness returns the committed payload without
// another download, transformation or Drive write.
$replay = lms_document_response( $controller->process_gdrive_file( new FL_Drive_Sub_Request( array_merge( $completion, [ 'expected_revision' => 11 ] ) ) ), 'An exact ready document replay must succeed.' );
lms_document_assert( true === $replay['idempotent_replay'] && $staged_id === (int) $replay['library_version_id'] && $done['library_version']['provider_ref'] === $replay['library_version']['provider_ref'], 'Ready replay must return the same canonical version payload.' );
lms_document_assert( $downloads_before + 1 === Free_Library_Google_Drive_API::$downloads && $uploads_before + 1 === count( Free_Library_Google_Drive_API::$uploads ) && $resource_ensures_before + 1 === Free_Library_Google_Drive_API::$resource_ensure_calls, 'Ready replay must not perform another transform, download, folder ensure or provider write.' );

// A structurally valid EPUB is accepted by the existing validator and follows
// the same private canonical destination as PDF input.
$epub_path = $root . '/lms-document-valid.epub';
$epub = new ZipArchive();
lms_document_assert( true === $epub->open( $epub_path, ZipArchive::CREATE | ZipArchive::OVERWRITE ), 'The valid EPUB fixture archive must open.' );
$epub->addFromString( 'mimetype', 'application/epub+zip' );
$epub->setCompressionName( 'mimetype', ZipArchive::CM_STORE );
$epub->addFromString( 'META-INF/container.xml', '<container xmlns="urn:oasis:names:tc:opendocument:xmlns:container" version="1.0"><rootfiles><rootfile full-path="EPUB/package.opf" media-type="application/oebps-package+xml"/></rootfiles></container>' );
$epub->addFromString( 'EPUB/package.opf', '<package xmlns="http://www.idpf.org/2007/opf" version="3.0"><metadata xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>Minimal</dc:title></metadata><manifest><item id="cover" href="images/cover.gif" media-type="image/gif" properties="cover-image"/><item id="nav" href="nav.xhtml" media-type="application/xhtml+xml" properties="nav"/><item id="chapter" href="chapter.xhtml" media-type="application/xhtml+xml"/></manifest><spine><itemref idref="chapter"/></spine></package>' );
$epub->addFromString( 'EPUB/images/cover.gif', base64_decode( 'R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw==' ) );
$epub->addFromString( 'EPUB/nav.xhtml', '<html xmlns="http://www.w3.org/1999/xhtml" xmlns:epub="http://www.idpf.org/2007/ops"><body><nav epub:type="toc"><ol><li><a href="chapter.xhtml">Start</a></li></ol></nav></body></html>' );
$epub->addFromString( 'EPUB/chapter.xhtml', '<html xmlns="http://www.w3.org/1999/xhtml"><body><h1>Start</h1></body></html>' );
$epub->close();
$epub_bytes = file_get_contents( $epub_path );
lms_document_assert( is_string( $epub_bytes ) && strlen( $epub_bytes ) > 0, 'The valid EPUB fixture bytes must be readable.' );
Free_Library_Google_Drive_API::$next_resumable_id = 'drive-document-valid-epub';
$valid_epub_start = lms_document_response( $controller->get_gdrive_upload_url( new FL_Drive_Sub_Request( array_merge( $doc_context, [
	'file_name' => 'valid.epub', 'file_type' => 'application/epub+zip', 'file_size' => strlen( $epub_bytes ),
] ) ) ), 'A valid EPUB declaration must start.' );
Free_Library_Google_Drive_API::$files['drive-document-valid-epub'] = [
	'name' => 'valid.epub', 'mime' => 'application/epub+zip', 'size' => strlen( $epub_bytes ), 'trashed' => false,
	'bytes' => $epub_bytes, 'parents' => [ 'folder-resource-1' ],
];
$valid_epub_done = lms_document_response( $controller->process_gdrive_file( new FL_Drive_Sub_Request( array_merge( $doc_context, [
	'gdrive_id' => 'drive-document-valid-epub', 'staged_file_id' => (int) $valid_epub_start['staged_file_id'], 'visibility' => 'private',
] ) ) ), 'A valid EPUB must complete through the canonical validator path.' );
lms_document_assert( 'ready' === $valid_epub_done['library_version']['readiness_status'] && 'epub' === $valid_epub_done['library_version']['file_type'], 'A validated EPUB must remain the canonical staged document type.' );
$extracted_epub = $valid_epub_done['extracted_metadata'] ?? [];
$cover_warning_codes = array_column( $extracted_epub['warnings'] ?? [], 'code' );
lms_document_assert( 'Minimal' === ( $extracted_epub['metadata']['title'] ?? '' ) && 'epub3_nav' === ( $extracted_epub['toc']['source_kind'] ?? '' ) && 1 === count( $extracted_epub['toc']['entries'] ?? [] ), 'Private EPUB processing must preserve metadata and TOC extraction.' );
lms_document_assert( empty( $extracted_epub['cover'] ) && in_array( 'cover_storage_unavailable', $cover_warning_codes, true ), 'A discovered EPUB cover must not be written to public temporary storage for private LMS processing.' );
$valid_epub_upload = end( Free_Library_Google_Drive_API::$uploads );
lms_document_assert( true === $valid_epub_upload['private'] && 'folder-resource-1' === $valid_epub_upload['folder'] && 'application/epub+zip' === $valid_epub_upload['mime'], 'A validated EPUB canonical object must remain private in the dedicated resource archive.' );

// Wrong actor, context, version and frozen declaration all fail before provider effects.
$effects_before_rejections = [
	'downloads' => Free_Library_Google_Drive_API::$downloads,
	'uploads' => count( Free_Library_Google_Drive_API::$uploads ),
	'resource_ensure_calls' => Free_Library_Google_Drive_API::$resource_ensure_calls,
];
$GLOBALS['fl_uid'] = 20;
$wrong_actor = $controller->process_gdrive_file( new FL_Drive_Sub_Request( $completion ) );
lms_document_error( $wrong_actor, 'staged_version_forbidden', 'A different actor must not replay or process the staged document.' );
$GLOBALS['fl_uid'] = 19;
$GLOBALS['fl_preflight']['entity_id'] = 32;
$wrong_claim = $controller->process_gdrive_file( new FL_Drive_Sub_Request( $completion ) );
lms_document_error( $wrong_claim, 'lms_upload_claim_mismatch', 'A different LMS entity claim must fail before provider work.' );
$GLOBALS['fl_preflight']['entity_id'] = 31;
$wrong_version = $controller->process_gdrive_file( new FL_Drive_Sub_Request( array_merge( $completion, [ 'staged_file_id' => $staged_id + 999 ] ) ) );
lms_document_error( $wrong_version, 'staged_version_required', 'A different staged version identity must fail before provider work.' );
$wrong_declaration = $controller->process_gdrive_file( new FL_Drive_Sub_Request( array_merge( $completion, [ 'resource_upload_id' => str_repeat( 'b', 64 ) ] ) ) );
lms_document_error( $wrong_declaration, 'lms_document_declaration_mismatch', 'A changed operation lineage ID must fail before provider work.' );
lms_document_assert( $effects_before_rejections['downloads'] === Free_Library_Google_Drive_API::$downloads && $effects_before_rejections['uploads'] === count( Free_Library_Google_Drive_API::$uploads ) && $effects_before_rejections['resource_ensure_calls'] === Free_Library_Google_Drive_API::$resource_ensure_calls, 'Wrong actor, claim, version and declaration must not cause Drive effects.' );

// Once the durable processing marker precedes a provider write attempt, an
// ambiguous result remains reconciliation-required and cannot be retried blind.
Free_Library_Google_Drive_API::$next_resumable_id = 'drive-document-ambiguous';
$ambiguous_start = lms_document_response( $controller->get_gdrive_upload_url( new FL_Drive_Sub_Request( array_merge( $doc_context, [
	'file_name' => 'ambiguous.pdf', 'file_type' => 'application/pdf', 'file_size' => strlen( $document_bytes ),
] ) ) ), 'An ambiguous-write probe must stage.' );
Free_Library_Google_Drive_API::$files['drive-document-ambiguous'] = [
	'name' => 'ambiguous.pdf', 'mime' => 'application/pdf', 'size' => strlen( $document_bytes ), 'trashed' => false,
	'bytes' => $document_bytes, 'parents' => [ 'folder-resource-1' ],
];
$ambiguous_params = array_merge( $doc_context, [
	'gdrive_id' => 'drive-document-ambiguous', 'staged_file_id' => (int) $ambiguous_start['staged_file_id'], 'visibility' => 'private',
] );
$downloads_before_ambiguous = Free_Library_Google_Drive_API::$downloads;
$uploads_before_ambiguous = count( Free_Library_Google_Drive_API::$uploads );
$deletes_before_ambiguous = Free_Library_Google_Drive_API::$deleted;
Free_Library_Google_Drive_API::$upload_mode = 'fail_all';
$ambiguous = $controller->process_gdrive_file( new FL_Drive_Sub_Request( $ambiguous_params ) );
lms_document_error( $ambiguous, 'lms_document_processing_reconciliation_required', 'A failed canonical provider write must require reconciliation.' );
$ambiguous_row = $db->versions[ (int) $ambiguous_start['staged_file_id'] ];
$ambiguous_metadata = json_decode( $ambiguous_row['source_metadata'], true );
lms_document_assert( 'processing' === $ambiguous_metadata['lms_document_upload']['upload_state'], 'An ambiguous provider result must retain its durable processing marker.' );
lms_document_assert( isset( Free_Library_Google_Drive_API::$files['drive-document-ambiguous'] ) && $deletes_before_ambiguous === Free_Library_Google_Drive_API::$deleted, 'An ambiguous failure must retain the raw source and issue no provider deletes.' );
$ambiguous_retry = $controller->process_gdrive_file( new FL_Drive_Sub_Request( $ambiguous_params ) );
lms_document_error( $ambiguous_retry, 'lms_document_processing_reconciliation_required', 'A processing marker must prevent blind retries.' );
lms_document_assert( $downloads_before_ambiguous + 1 === Free_Library_Google_Drive_API::$downloads && $uploads_before_ambiguous + 1 === count( Free_Library_Google_Drive_API::$uploads ), 'A reconciliation-required retry must not download, transform or write again.' );
Free_Library_Google_Drive_API::$upload_mode = 'ok';

// Drive size mismatch and downloaded-byte digest mismatch remain retryable
// pending inputs and cannot reach canonical provider upload.
Free_Library_Google_Drive_API::$next_resumable_id = 'drive-document-size-mismatch';
$size_start = lms_document_response( $controller->get_gdrive_upload_url( new FL_Drive_Sub_Request( array_merge( $doc_context, [
	'file_name' => 'size.pdf', 'file_type' => 'application/pdf', 'file_size' => strlen( $document_bytes ),
] ) ) ), 'A size-mismatch probe must stage.' );
Free_Library_Google_Drive_API::$files['drive-document-size-mismatch'] = [
	'name' => 'size.pdf', 'mime' => 'application/pdf', 'size' => strlen( $document_bytes ) + 1, 'trashed' => false,
	'bytes' => $document_bytes . 'x', 'parents' => [ 'folder-resource-1' ],
];
$before_size_uploads = count( Free_Library_Google_Drive_API::$uploads );
$size_mismatch = $controller->process_gdrive_file( new FL_Drive_Sub_Request( array_merge( $doc_context, [
	'gdrive_id' => 'drive-document-size-mismatch', 'staged_file_id' => (int) $size_start['staged_file_id'], 'visibility' => 'private',
] ) ) );
lms_document_error( $size_mismatch, 'lms_document_size_mismatch', 'Provider byte-size mismatch must fail before canonical writes.' );
lms_document_assert( $before_size_uploads === count( Free_Library_Google_Drive_API::$uploads ), 'Provider size mismatch must not upload canonical bytes.' );

Free_Library_Google_Drive_API::$next_resumable_id = 'drive-document-download-size-mismatch';
$download_size_start = lms_document_response( $controller->get_gdrive_upload_url( new FL_Drive_Sub_Request( array_merge( $doc_context, [
	'file_name' => 'truncated.pdf', 'file_type' => 'application/pdf', 'file_size' => strlen( $document_bytes ),
] ) ) ), 'A truncated-download probe must stage.' );
Free_Library_Google_Drive_API::$files['drive-document-download-size-mismatch'] = [
	'name' => 'truncated.pdf', 'mime' => 'application/pdf', 'size' => strlen( $document_bytes ), 'trashed' => false,
	'bytes' => substr( $document_bytes, 0, -1 ), 'parents' => [ 'folder-resource-1' ],
];
$before_download_size_uploads = count( Free_Library_Google_Drive_API::$uploads );
$before_download_size_ensures = Free_Library_Google_Drive_API::$resource_ensure_calls;
$download_size_mismatch = $controller->process_gdrive_file( new FL_Drive_Sub_Request( array_merge( $doc_context, [
	'gdrive_id' => 'drive-document-download-size-mismatch', 'staged_file_id' => (int) $download_size_start['staged_file_id'], 'visibility' => 'private',
] ) ) );
lms_document_error( $download_size_mismatch, 'lms_document_size_mismatch', 'Downloaded byte count differing from Drive metadata must fail before provider writes.' );
lms_document_assert( $before_download_size_uploads === count( Free_Library_Google_Drive_API::$uploads ) && $before_download_size_ensures === Free_Library_Google_Drive_API::$resource_ensure_calls, 'A truncated Drive download must not prepare or upload canonical bytes.' );

Free_Library_Google_Drive_API::$next_resumable_id = 'drive-document-hash-mismatch';
$hash_start = lms_document_response( $controller->get_gdrive_upload_url( new FL_Drive_Sub_Request( array_merge( $doc_context, [
	'file_name' => 'hash.pdf', 'file_type' => 'application/pdf', 'file_size' => strlen( $document_bytes ), 'expected_sha256' => str_repeat( '0', 64 ),
] ) ) ), 'A hash-mismatch probe must stage.' );
Free_Library_Google_Drive_API::$files['drive-document-hash-mismatch'] = [
	'name' => 'hash.pdf', 'mime' => 'application/pdf', 'size' => strlen( $document_bytes ), 'trashed' => false,
	'bytes' => $document_bytes, 'parents' => [ 'folder-resource-1' ],
];
$before_hash_uploads = count( Free_Library_Google_Drive_API::$uploads );
$before_hash_ensures = Free_Library_Google_Drive_API::$resource_ensure_calls;
$hash_mismatch = $controller->process_gdrive_file( new FL_Drive_Sub_Request( array_merge( $doc_context, [
	'gdrive_id' => 'drive-document-hash-mismatch', 'staged_file_id' => (int) $hash_start['staged_file_id'], 'visibility' => 'private',
] ) ) );
lms_document_error( $hash_mismatch, 'lms_document_hash_mismatch', 'Downloaded byte digest mismatch must fail before canonical provider work.' );
lms_document_assert( $before_hash_uploads === count( Free_Library_Google_Drive_API::$uploads ) && $before_hash_ensures === Free_Library_Google_Drive_API::$resource_ensure_calls, 'Downloaded hash mismatch must not ensure a destination or upload canonical bytes.' );
lms_document_assert( 'pending' === $db->versions[ (int) $hash_start['staged_file_id'] ]['readiness_status'], 'Initial input mismatches must remain safely retryable in pending state.' );

// EPUB input runs through the existing archive validator before the durable
// processing marker or canonical provider write.
Free_Library_Google_Drive_API::$next_resumable_id = 'drive-document-invalid-epub';
$invalid_epub_bytes = 'not an EPUB ZIP archive';
$epub_start = lms_document_response( $controller->get_gdrive_upload_url( new FL_Drive_Sub_Request( array_merge( $doc_context, [
	'file_name' => 'invalid.epub', 'file_type' => 'application/x-epub+zip', 'file_size' => strlen( $invalid_epub_bytes ),
] ) ) ), 'An EPUB declaration with a matching accepted MIME must start.' );
Free_Library_Google_Drive_API::$files['drive-document-invalid-epub'] = [
	'name' => 'invalid.epub', 'mime' => 'application/x-epub+zip', 'size' => strlen( $invalid_epub_bytes ), 'trashed' => false,
	'bytes' => $invalid_epub_bytes, 'parents' => [ 'folder-resource-1' ],
];
$before_epub_uploads = count( Free_Library_Google_Drive_API::$uploads );
$before_epub_ensures = Free_Library_Google_Drive_API::$resource_ensure_calls;
$invalid_epub = $controller->process_gdrive_file( new FL_Drive_Sub_Request( array_merge( $doc_context, [
	'gdrive_id' => 'drive-document-invalid-epub', 'staged_file_id' => (int) $epub_start['staged_file_id'], 'visibility' => 'private',
] ) ) );
lms_document_error( $invalid_epub, 'invalid_epub_archive', 'Malformed EPUB input must be rejected by the existing validator.' );
lms_document_assert( $before_epub_uploads === count( Free_Library_Google_Drive_API::$uploads ) && $before_epub_ensures === Free_Library_Google_Drive_API::$resource_ensure_calls, 'Invalid EPUB bytes must not prepare or write a canonical resource object.' );
lms_document_assert( 'pending' === $db->versions[ (int) $epub_start['staged_file_id'] ]['readiness_status'], 'EPUB validation failures must remain safe to retry.' );

foreach ( $GLOBALS['fl_tempnam_paths'] as $temporary_path ) {
	lms_document_assert( ! file_exists( $temporary_path ), 'The lifecycle must remove each owned server-side temporary file.' );
}
lms_document_remove_tree( $root );
echo "LMS document upload lifecycle passed.\n";
