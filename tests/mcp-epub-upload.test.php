<?php

declare( strict_types=1 );

/**
 * Focused behavioral tests for the bounded EPUB attach command.
 *
 * Covers Free_Library_Item_File_Service EPUB attach normalization, preview,
 * and execution (including strict Drive provider metadata, the explicit EPUB
 * decrypt bound, idempotent replay, and is_primary=0 selection semantics),
 * plus PDF-compatibility spot checks. The MCP registry/schema/resolve half
 * of this contract lives in tests/mcp-server.test.php.
 */

define( 'ABSPATH', __DIR__ . '/' );
if ( ! defined( 'MB_IN_BYTES' ) ) define( 'MB_IN_BYTES', 1048576 );

final class WP_Error {
	public function __construct( public $code, public $message = '', public $data = array() ) {}
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $text, $domain = '' ) { unset( $domain ); return $text; }
function apply_filters( $name, $value ) { unset( $name ); return $value; }
function wp_unslash( $value ) { return is_string( $value ) ? stripslashes( $value ) : $value; }
function wp_json_encode( $value, $flags = 0 ) { unset( $flags ); return json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); }
function wp_generate_password( $length = 8, $special = false, $extra = false ) { unset( $length, $special, $extra ); ++$GLOBALS['pw_seq']; return 'epubpw' . $GLOBALS['pw_seq']; }
function current_time( $type = 'mysql', $gmt = false ) { unset( $type, $gmt ); return '2026-09-26 12:00:00'; }
function get_temp_dir() { return sys_get_temp_dir(); }
function free_library_assert_item_library_writable( $item ) { unset( $item ); return $GLOBALS['writable'] ? true : new WP_Error( 'library_item_managed_by_lms', 'LMS', array( 'status' => 409 ) ); }
function free_library_user_can_edit_item( $item, $params = array(), $actor = 0 ) { unset( $item, $params ); return in_array( (int) $actor, $GLOBALS['editors'], true ) || 93 === (int) $actor; }
function free_library_is_editor_or_admin( $actor = 0 ) { return in_array( (int) $actor, $GLOBALS['editors'], true ); }
function free_library_bump_public_cache_version() { ++$GLOBALS['cache_bumps']; }
function wp_cache_delete( $key, $group = '' ) { unset( $key, $group ); return true; }
function free_library_decrypt( $cipher ) {
	if ( ! is_string( $cipher ) || 0 !== strpos( $cipher, 'ENC:' ) ) return new WP_Error( 'decrypt_failed', 'x', array( 'status' => 502 ) );
	return substr( $cipher, 4 );
}

final class Free_Library_Transaction_State {
	public static function is_active( $db ) { unset( $db ); return $GLOBALS['nested_txn'] ? true : false; }
}
final class Free_Library_Media_Storage_Migration {
	public static function acquire_item_storage_lock( $item_id ) { unset( $item_id ); return true; }
	public static function release_item_storage_lock( $item_id ) { unset( $item_id ); }
}
final class Free_Library_Database {
	public static function instance() { return new self(); }
	public function get_table_name( $name ) { return 'wp_free_library_' . $name; }
}
final class Free_Library_Local_Storage {
	public function get_path( $ref ) { return $GLOBALS['local_paths'][ (string) $ref ] ?? null; }
}
final class Epub_Test_Drive {
	public function is_authorized() { return true; }
	public function get_file_details( $id, $fields ) {
		unset( $fields );
		$map = $GLOBALS['drive_files'] ?? array();
		if ( ! isset( $map[ (string) $id ] ) ) return new WP_Error( 'drive_not_found', 'x', array( 'status' => 404 ) );
		return $map[ (string) $id ];
	}
	public function download_file_to_path_bounded( $id, $path, $cap ) {
		$map = $GLOBALS['drive_files'] ?? array();
		if ( ! isset( $map[ (string) $id ] ) ) return new WP_Error( 'drive_not_found', 'x', array( 'status' => 502 ) );
		$bytes = $map[ (string) $id ]['bytes'];
		if ( strlen( $bytes ) > (int) $cap ) return new WP_Error( 'gdrive_bounded_download_limit', 'x', array( 'status' => 413 ) );
		file_put_contents( $path, $bytes );
		return strlen( $bytes );
	}
}

final class Epub_Upload_Test_DB {
	public $prefix = 'wp_';
	public $last_error = '';
	public $items = array();
	public $versions = array();
	public $commits = 0;
	public $rollbacks = 0;

	public function prepare( $query, ...$args ) {
		foreach ( $args as $arg ) $query = preg_replace( '/%[ds]/', is_int( $arg ) ? (string) $arg : "'" . addslashes( (string) $arg ) . "'", $query, 1 );
		return $query;
	}
	private function table_of( $query ) {
		if ( false !== strpos( $query, 'item_versions' ) ) return 'versions';
		if ( false !== strpos( $query, 'free_library_items' ) ) return 'items';
		return '';
	}
	private function id_arg( $query, $field ) {
		if ( preg_match( '/' . preg_quote( $field, '/' ) . ' = (\d+)/', $query, $m ) ) return (int) $m[1];
		return 0;
	}
	public function get_row( $query ) {
		$this->last_error = '';
		$table = $this->table_of( $query );
		if ( 'items' === $table ) {
			$id = $this->id_arg( $query, 'id' );
			return isset( $this->items[ $id ] ) ? (object) $this->items[ $id ] : null;
		}
		if ( 'versions' === $table ) {
			$id = $this->id_arg( $query, 'id' );
			return isset( $this->versions[ $id ] ) ? (object) $this->versions[ $id ] : null;
		}
		return null;
	}
	public function get_var( $query ) {
		$this->last_error = '';
		if ( 'items' === $this->table_of( $query ) ) {
			$id = $this->id_arg( $query, 'id' );
			if ( ! isset( $this->items[ $id ] ) ) return null;
			if ( false !== strpos( $query, 'content_revision' ) ) return $this->items[ $id ]['content_revision'];
		}
		return null;
	}
	public function query( $query ) {
		$this->last_error = '';
		if ( 0 === strpos( $query, 'START TRANSACTION' ) ) return 1;
		if ( 0 === strpos( $query, 'COMMIT' ) ) { ++$this->commits; return 1; }
		if ( 0 === strpos( $query, 'ROLLBACK' ) ) { ++$this->rollbacks; return 1; }
		return 1;
	}
	public function update( $table, $data, $where ) {
		$this->last_error = '';
		$kind = $this->table_of( $table );
		if ( '' === $kind ) return false;
		$store = 'items' === $kind ? $this->items : $this->versions;
		$matched = 0;
		$changed = 0;
		foreach ( $store as $key => $row ) {
			$match = true;
			foreach ( $where as $field => $want ) {
				if ( (string) ( $row[ $field ] ?? '' ) !== (string) $want ) { $match = false; break; }
			}
			if ( ! $match ) continue;
			++$matched;
			foreach ( $data as $field => $value ) {
				if ( (string) ( $row[ $field ] ?? '' ) !== (string) $value ) { $store[ $key ][ $field ] = $value; ++$changed; }
			}
		}
		if ( 'items' === $kind ) $this->items = $store; else $this->versions = $store;
		if ( 0 === $matched ) return 0;
		return $changed > 0 ? 1 : 0;
	}
}

$GLOBALS['pw_seq'] = 0;
$GLOBALS['writable'] = true;
$GLOBALS['editors'] = array( 91 );
$GLOBALS['cache_bumps'] = 0;
$GLOBALS['nested_txn'] = false;
$GLOBALS['local_paths'] = array();
$GLOBALS['drive_files'] = array();

require __DIR__ . '/../free-library/includes/services/class-free-library-item-file-service.php';
require __DIR__ . '/../free-library/includes/services/class-free-library-epub-validator.php';

$pass = 0;
$fail = 0;
function check( $cond, $label ) {
	global $pass, $fail;
	if ( $cond ) { ++$pass; fwrite( STDOUT, "ok - {$label}\n" ); }
	else { ++$fail; fwrite( STDERR, "FAIL - {$label}\n" ); }
}
function is_err( $value, $code ) {
	return $value instanceof WP_Error && $value->get_error_code() === $code;
}
function err_status( $value ) {
	$data = $value instanceof WP_Error ? $value->get_error_data() : array();
	return (int) ( $data['status'] ?? 0 );
}
function fresh_db() {
	$db = new Epub_Upload_Test_DB();
	$GLOBALS['wpdb'] = $db;
	return $db;
}
function seed_item( $db, $id, $revision ) {
	$db->items[ $id ] = array(
		'id' => $id, 'content_revision' => $revision, 'status' => 'publish', 'visibility' => 'private',
		'source_type' => 'local_file', 'source_value' => 'local://main', 'original_filename' => 'main.pdf',
		'thumbnail_path' => '', 'thumbnail_id' => 0, 'thumbnail_gdrive_id' => '',
		'og_image_path' => '', 'og_thumbnail_id' => 0, 'extra_data' => '',
	);
}
function seed_version( $db, $id, $fields ) {
	$db->versions[ $id ] = array_merge( array(
		'id' => $id, 'item_id' => 0, 'author_id' => 91, 'file_type' => 'epub',
		'source_type' => 'local_file', 'source_value' => 'local://epub1', 'is_encrypted' => 0,
		'original_filename' => 'book.epub', 'language_code' => 'en', 'variant_label' => '',
		'version_role' => 'main', 'is_primary' => 0, 'timeline_group' => 'original',
		'source_version_id' => null, 'source_metadata' => '', 'readiness_status' => 'ready',
		'playback_compatible' => 0, 'provider_managed' => 0,
		'source_hash' => str_repeat( 'c', 64 ),
	), $fields );
}
function seed_pdf_version( $db, $id, $item_id, $primary ) {
	seed_version( $db, $id, array(
		'item_id' => $item_id, 'file_type' => 'pdf', 'source_value' => 'local://pdf1',
		'original_filename' => 'scan.pdf', 'is_primary' => $primary ? 1 : 0,
		'source_hash' => str_repeat( 'd', 64 ),
	) );
}
function build_minimal_epub( $path ) {
	$zip = new ZipArchive();
	if ( true !== $zip->open( $path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) return false;
	$zip->addFromString( 'mimetype', 'application/epub+zip' );
	$zip->setCompressionName( 'mimetype', ZipArchive::CM_STORE );
	$zip->addFromString(
		'META-INF/container.xml',
		'<?xml version="1.0"?><container version="1.0" xmlns="urn:oasis:names:tc:opendocument:xmlns:container"><rootfiles><rootfile full-path="OEBPS/content.opf" media-type="application/oebps-package+xml"/></rootfiles></container>'
	);
	$zip->addFromString(
		'OEBPS/content.opf',
		'<?xml version="1.0"?><package version="3.0" unique-identifier="uid" xmlns="http://www.idpf.org/2007/opf"><metadata xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>Fixture</dc:title><dc:language>en</dc:language><dc:identifier id="uid">urn:uuid:fixture-epub-1</dc:identifier></metadata><manifest><item id="ch1" href="ch1.xhtml" media-type="application/xhtml+xml"/></manifest><spine><itemref idref="ch1"/></spine></package>'
	);
	$zip->addFromString( 'OEBPS/ch1.xhtml', '<html xmlns="http://www.w3.org/1999/xhtml"><head><title>F</title></head><body><p>Fixture.</p></body></html>' );
	$zip->close();
	return true;
}
/** Mirror of the canonical reader download ordering (role main first, then primary, then id). */
function reader_download_candidate( $rows ) {
	$candidates = array_values( array_filter( $rows, function ( $row ) {
		return in_array( $row['version_role'], array( 'main', 'dub' ), true )
			&& 'ready' === (string) $row['readiness_status']
			&& '' !== trim( (string) $row['source_value'] );
	} ) );
	usort( $candidates, function ( $left, $right ) {
		$left_main = 'main' === $left['version_role'] ? 0 : 1;
		$right_main = 'main' === $right['version_role'] ? 0 : 1;
		if ( $left_main !== $right_main ) return $left_main <=> $right_main;
		if ( (int) $left['is_primary'] !== (int) $right['is_primary'] ) return (int) $right['is_primary'] <=> (int) $left['is_primary'];
		return (int) $left['id'] <=> (int) $right['id'];
	} );
	return $candidates ? $candidates[0] : null;
}
/** Mirror of document-resource discovery (main role + ready, no primary requirement). */
function document_resource_versions( $rows ) {
	return array_values( array_filter( $rows, function ( $row ) {
		return 'main' === (string) $row['version_role'] && 'ready' === (string) $row['readiness_status'];
	} ) );
}

$epub_path = sys_get_temp_dir() . '/epub-attach-fixture-' . getmypid() . '.epub';
check( build_minimal_epub( $epub_path ), 'minimal EPUB fixture builds' );
check( true === Free_Library_EPUB_Validator::validate( $epub_path ), 'minimal EPUB fixture passes the canonical validator' );
$epub_sha = hash_file( 'sha256', $epub_path );
$GLOBALS['local_paths']['local://epub1'] = $epub_path;

// --- A. Normalizer ---------------------------------------------------------
$valid_attach = array(
	'staged_version_id' => 200, 'expected_revision' => 1,
	'idempotency_key' => 'epub-attach-key-0001', 'expected_sha256' => $epub_sha,
);
$normalized = Free_Library_Item_File_Service::normalize_attach_epub( $valid_attach );
check( $valid_attach === $normalized, 'attach normalizer preserves the canonical bounded body' );
$with_name = Free_Library_Item_File_Service::normalize_attach_epub( $valid_attach + array( 'file_name' => 'renamed.epub' ) );
check( 'renamed.epub' === ( $with_name['file_name'] ?? null ), 'attach keeps the optional display filename' );
foreach ( array(
	array( 'staged_version_id' => 200, 'expected_revision' => 1, 'idempotency_key' => 'epub-attach-key-0001', 'expected_sha256' => 'not-a-checksum' ),
	array( 'staged_version_id' => 200, 'expected_revision' => 1, 'idempotency_key' => 'epub-attach-key-0001' ),
	array( 'staged_version_id' => 200, 'expected_revision' => 1, 'idempotency_key' => 'short', 'expected_sha256' => $epub_sha ),
	array( 'staged_version_id' => 0, 'expected_revision' => 1, 'idempotency_key' => 'epub-attach-key-0001', 'expected_sha256' => $epub_sha ),
	array( 'staged_version_id' => 200, 'expected_revision' => 0, 'idempotency_key' => 'epub-attach-key-0001', 'expected_sha256' => $epub_sha ),
	array( 'staged_version_id' => 200, 'expected_revision' => 1, 'idempotency_key' => 'epub-attach-key-0001', 'expected_sha256' => $epub_sha, 'unexpected' => true ),
	array( 'staged_version_id' => 200, 'expected_revision' => 1, 'idempotency_key' => 'epub-attach-key-0001', 'expected_sha256' => $epub_sha, 'file_name' => 42 ),
) as $invalid_attach ) {
	check( is_wp_error( Free_Library_Item_File_Service::normalize_attach_epub( $invalid_attach ) ), 'attach rejects malformed input' );
}

// --- B. Format guards (PDF compatibility) ----------------------------------
$db = fresh_db();
seed_item( $db, 10, 1 );
seed_pdf_version( $db, 100, 0, false );
$GLOBALS['local_paths']['local://pdf1'] = $epub_path; // Bytes are irrelevant: the type guard fires first.
$svc = new Free_Library_Item_File_Service();
$pdf_preview = $svc->preview_attach_epub( 10, array(
	'staged_version_id' => 100, 'expected_revision' => 1,
	'idempotency_key' => 'epub-attach-key-0002', 'expected_sha256' => $epub_sha,
), 91 );
check( is_err( $pdf_preview, 'library_version_epub_required' ), 'attach refuses a PDF staged row without touching provider bytes' );
$pdf_replace_still_ok = Free_Library_Item_File_Service::normalize_replace( array(
	'old_version_id' => 1, 'staged_version_id' => 2, 'expected_revision' => 3,
	'idempotency_key' => '0123456789abcdef', 'expected_sha256' => str_repeat( 'b', 64 ),
) );
check( is_array( $pdf_replace_still_ok ), 'PDF replacement normalization is unchanged' );

// --- C. Strict Drive provider metadata -------------------------------------
$db = fresh_db();
seed_item( $db, 10, 1 );
seed_version( $db, 201, array( 'source_type' => 'google_drive', 'source_value' => 'drv1' ) );
$drive_bytes = file_get_contents( $epub_path );
$drive_svc = new Free_Library_Item_File_Service( new Epub_Test_Drive() );
$drive_args = array(
	'staged_version_id' => 201, 'expected_revision' => 1,
	'idempotency_key' => 'epub-attach-key-0003', 'expected_sha256' => $epub_sha,
);
$GLOBALS['drive_files']['drv1'] = array( 'id' => '', 'mimeType' => 'application/epub+zip', 'size' => strlen( $drive_bytes ), 'bytes' => $drive_bytes );
$empty_id = $drive_svc->execute_attach_epub( 10, $drive_args, 91 );
check( is_err( $empty_id, 'item_file_provider_unavailable' ) && 502 === err_status( $empty_id ), 'attach fails closed when the provider returns no object ID' );
$GLOBALS['drive_files']['drv1'] = array( 'id' => 'drv1', 'mimeType' => '', 'size' => strlen( $drive_bytes ), 'bytes' => $drive_bytes );
$empty_mime = $drive_svc->execute_attach_epub( 10, $drive_args, 91 );
check( is_err( $empty_mime, 'item_file_invalid_mime' ) && 415 === err_status( $empty_mime ), 'attach fails closed when the provider returns no MIME type' );
$GLOBALS['drive_files']['drv1'] = array( 'id' => 'drv1', 'mimeType' => 'application/pdf', 'size' => strlen( $drive_bytes ), 'bytes' => $drive_bytes );
$wrong_mime = $drive_svc->execute_attach_epub( 10, $drive_args, 91 );
check( is_err( $wrong_mime, 'item_file_invalid_mime' ), 'attach fails closed when the provider MIME is not an EPUB type' );
$GLOBALS['drive_files']['drv1'] = array( 'id' => 'other-id', 'mimeType' => 'application/epub+zip', 'size' => strlen( $drive_bytes ), 'bytes' => $drive_bytes );
$mismatch_id = $drive_svc->execute_attach_epub( 10, $drive_args, 91 );
check( is_err( $mismatch_id, 'item_file_provider_conflict' ), 'attach fails closed when the provider ID does not match the staged row' );
$GLOBALS['drive_files']['drv1'] = array( 'id' => 'drv1', 'mimeType' => 'application/epub+zip', 'size' => 0, 'bytes' => '' );
$empty_size = $drive_svc->execute_attach_epub( 10, $drive_args, 91 );
check( is_err( $empty_size, 'item_file_provider_size_unavailable' ), 'attach fails closed when the provider reports no size' );
check( 1 === (int) $db->items[10]['content_revision'] && '' === (string) $db->items[10]['extra_data'], 'failed provider checks write nothing' );
$GLOBALS['drive_files']['drv1'] = array( 'id' => 'drv1', 'mimeType' => 'application/epub+zip', 'size' => strlen( $drive_bytes ), 'bytes' => $drive_bytes );
$drive_ok = $drive_svc->execute_attach_epub( 10, $drive_args, 91 );
check( is_array( $drive_ok ) && 201 === ( $drive_ok['version_id'] ?? 0 ), 'attach succeeds over Drive when provider metadata is exact' );

// --- D. Local attach end-to-end --------------------------------------------
$db = fresh_db();
seed_item( $db, 10, 1 );
seed_version( $db, 200, array() );
$svc = new Free_Library_Item_File_Service( null, new Free_Library_Local_Storage() );
$preview = $svc->preview_attach_epub( 10, $valid_attach, 91 );
check( is_array( $preview ) && 'files/attach-epub' === ( $preview['command'] ?? '' ), 'attach preview resolves read-only' );
check( 'book.epub' === ( $preview['file_name'] ?? null ) && false === ( $preview['will_become_primary'] ?? null ), 'attach preview reports the retained name and non-primary outcome' );
$named_preview = $svc->preview_attach_epub( 10, $valid_attach + array( 'file_name' => 'cleaned.epub' ), 91 );
check( 'cleaned.epub' === ( $named_preview['file_name'] ?? null ), 'attach preview honors an explicit EPUB filename' );
$wrong_ext_preview = $svc->preview_attach_epub( 10, $valid_attach + array( 'file_name' => 'cleaned.pdf' ), 91 );
check( is_err( $wrong_ext_preview, 'item_file_extension_mismatch' ), 'attach rejects a display name with a non-EPUB extension' );
$result = $svc->execute_attach_epub( 10, $valid_attach, 91 );
check( is_array( $result ) && 'files/attach-epub' === ( $result['command'] ?? '' ), 'attach executes' );
check( 200 === ( $result['version_id'] ?? 0 ) && $epub_sha === ( $result['verified_sha256'] ?? '' ), 'attach receipt carries the verified digest' );
check( false === ( $result['became_primary'] ?? null ) && false === ( $result['replay'] ?? null ), 'attach reports a fresh non-primary bind' );
check( 2 === (int) $db->items[10]['content_revision'], 'attach bumps the item revision once' );
check( 10 === (int) $db->versions[200]['item_id'] && 0 === (int) $db->versions[200]['is_primary'], 'attached EPUB stays non-primary' );
check( 'book.epub' === (string) $db->versions[200]['original_filename'], 'attach keeps the staged filename by default' );
check( str_repeat( 'c', 64 ) === (string) $db->versions[200]['source_hash'], 'attach never overwrites the provider-identity source hash' );
$meta = json_decode( (string) $db->versions[200]['source_metadata'], true );
check( is_array( $meta ) && $epub_sha === (string) ( $meta['epub_verified_receipt']['sha256'] ?? '' ), 'verified digest is stored separately from source_hash' );
check( 'local_file' === (string) $db->items[10]['source_type'] && 'local://main' === (string) $db->items[10]['source_value'], 'attach leaves legacy item source columns untouched' );
$replay = $svc->execute_attach_epub( 10, $valid_attach, 91 );
check( is_array( $replay ) && true === ( $replay['replay'] ?? null ) && 2 === (int) $db->items[10]['content_revision'], 'identical attach replays without a second write' );
$reattach = $svc->execute_attach_epub( 10, array(
	'staged_version_id' => 200, 'expected_revision' => 2,
	'idempotency_key' => 'epub-attach-key-0004', 'expected_sha256' => $epub_sha,
), 91 );
check( is_err( $reattach, 'item_file_staged_attached' ), 'an attached version cannot be attached again' );
$bad_sha_version = 206;
seed_version( $db, $bad_sha_version, array( 'source_value' => 'local://epub1' ) );
$bad_sha = $svc->execute_attach_epub( 10, array(
	'staged_version_id' => $bad_sha_version, 'expected_revision' => 2,
	'idempotency_key' => 'epub-attach-key-0005', 'expected_sha256' => str_repeat( '0', 64 ),
), 91 );
check( is_err( $bad_sha, 'item_file_hash_mismatch' ), 'a digest mismatch on an unbound staged EPUB fails closed with hash mismatch' );
check( 0 === (int) $db->versions[ $bad_sha_version ]['item_id'], 'a digest mismatch attaches nothing' );
check( 2 === (int) $db->items[10]['content_revision'], 'a digest mismatch bumps no revision' );
$key_reuse_conflict = $svc->execute_attach_epub( 10, array(
	'staged_version_id' => 200, 'expected_revision' => 2,
	'idempotency_key' => 'epub-attach-key-0001', 'expected_sha256' => str_repeat( '0', 64 ),
), 91 );
check( is_err( $key_reuse_conflict, 'item_file_idempotency_conflict' ), 'same idempotency key with differing input conflicts instead of replaying' );

// --- E. EPUB-only item stays selectable ------------------------------------
$db = fresh_db();
seed_item( $db, 12, 1 );
seed_version( $db, 202, array( 'source_value' => 'local://epub1' ) );
$only = $svc->execute_attach_epub( 12, array(
	'staged_version_id' => 202, 'expected_revision' => 1,
	'idempotency_key' => 'epub-attach-key-0006', 'expected_sha256' => $epub_sha,
), 91 );
check( is_array( $only ) && 0 === (int) $db->versions[202]['is_primary'], 'a first/only EPUB attach still does not claim primary' );
$item_rows = array_values( array_filter( $db->versions, function ( $row ) { return 12 === (int) $row['item_id']; } ) );
$download_pick = reader_download_candidate( $item_rows );
check( null !== $download_pick && 202 === (int) $download_pick['id'], 'the reader download ordering still selects the only EPUB despite is_primary=0' );
check( array( 202 ) === array_column( document_resource_versions( $item_rows ), 'id' ), 'document-resource discovery still lists the only EPUB despite is_primary=0' );

// --- F. EPUB alongside an existing primary PDF ------------------------------
$db = fresh_db();
seed_item( $db, 11, 1 );
seed_pdf_version( $db, 100, 11, true );
seed_version( $db, 203, array( 'source_value' => 'local://epub1' ) );
$alongside = $svc->execute_attach_epub( 11, array(
	'staged_version_id' => 203, 'expected_revision' => 1,
	'idempotency_key' => 'epub-attach-key-0007', 'expected_sha256' => $epub_sha,
), 91 );
check( is_array( $alongside ), 'EPUB attaches alongside an existing PDF' );
check( 1 === (int) $db->versions[100]['is_primary'] && 0 === (int) $db->versions[203]['is_primary'], 'attach never steals the existing primary' );
check( 2 === count( document_resource_versions( array( $db->versions[100], $db->versions[203] ) ) ), 'document-resource discovery admits both ready main formats' );

// --- G. Encrypted staged EPUB (explicit EPUB decrypt bound) -----------------
$db = fresh_db();
seed_item( $db, 10, 1 );
$enc_path = sys_get_temp_dir() . '/epub-attach-enc-' . getmypid() . '.bin';
file_put_contents( $enc_path, 'ENC:' . file_get_contents( $epub_path ) );
$GLOBALS['local_paths']['local://epub-enc'] = $enc_path;
seed_version( $db, 204, array( 'source_value' => 'local://epub-enc', 'is_encrypted' => 1 ) );
$enc_result = $svc->execute_attach_epub( 10, array(
	'staged_version_id' => 204, 'expected_revision' => 1,
	'idempotency_key' => 'epub-attach-key-0008', 'expected_sha256' => $epub_sha,
), 91 );
check( is_array( $enc_result ) && $epub_sha === ( $enc_result['verified_sha256'] ?? '' ), 'encrypted staged EPUB decrypts (under the EPUB bound) before validation' );
@unlink( $enc_path );

// --- H. Stale revision + foreign ownership ----------------------------------
$db = fresh_db();
seed_item( $db, 10, 5 );
seed_version( $db, 205, array( 'source_value' => 'local://epub1' ) );
$stale = $svc->execute_attach_epub( 10, array(
	'staged_version_id' => 205, 'expected_revision' => 4,
	'idempotency_key' => 'epub-attach-key-0009', 'expected_sha256' => $epub_sha,
), 91 );
check( is_err( $stale, 'item_revision_conflict' ), 'attach rejects a stale revision before provider I/O' );
$foreign = $svc->preview_attach_epub( 10, array(
	'staged_version_id' => 205, 'expected_revision' => 5,
	'idempotency_key' => 'epub-attach-key-0010', 'expected_sha256' => $epub_sha,
), 93 );
check( is_err( $foreign, 'item_file_staged_forbidden' ), 'attach refuses a foreign staged row to a non-editor item editor' );

@unlink( $epub_path );
fwrite( STDOUT, "EPUB upload tests: {$pass} passed, {$fail} failed.\n" );
exit( $fail > 0 ? 1 : 0 );
