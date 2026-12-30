<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Descriptive contract fixture follows the repository test filename convention.
/**
 * Uploads keeps upload/preview orchestration and route entry points, while
 * protected download delivery and LMS upload context/claim helpers live in
 * their own focused files.
 *
 * @package FreeLibraryTests
 */

declare(strict_types=1);

$root             = dirname( __DIR__ );
$downloads_source = file_get_contents( $root . '/free-library/includes/rest-api/class-free-library-rest-downloads-controller.php' );
$lms_source       = file_get_contents( $root . '/free-library/includes/rest-api/class-free-library-upload-lms-context.php' );
$uploads_source   = file_get_contents( $root . '/free-library/includes/rest-api/class-free-library-rest-uploads-controller.php' );
$checks           = array();
$check            = static function ( bool $condition, string $label ) use ( &$checks ): void {
	$checks[ $label ] = $condition;
};

$check( false !== strpos( $downloads_source, 'class Free_Library_REST_Downloads_Controller {' ), 'downloads controller class exists in its own file' );
$check( false !== strpos( $lms_source, 'final class Free_Library_Upload_LMS_Context {' ), 'LMS upload context collaborator exists in its own file' );
$check( false !== strpos( $uploads_source, 'class Free_Library_REST_Uploads_Controller extends Free_Library_REST_Downloads_Controller {' ), 'uploads controller uses downloads controller collaborator' );
$check( false === strpos( $uploads_source, 'class Free_Library_REST_Downloads_Controller {' ), 'uploads file does not also declare the downloads controller' );
$check( false === strpos( $uploads_source, 'final class Free_Library_Upload_LMS_Context {' ), 'uploads file does not also declare the LMS context collaborator' );

foreach ( array(
	'download_encrypted_file',
	'deliver_file_download',
	'stream_encrypted_download',
	'get_max_buffered_download_bytes',
	'get_version_content_type',
	'normalize_download_content_type',
	'check_download_permissions',
	'get_download_link',
	'can_access_current_lms_version',
) as $method ) {
	$check( 1 === preg_match( '/function\s+' . preg_quote( $method, '/' ) . '\s*\(/', $downloads_source ), "downloads controller owns {$method}" );
	$check( 0 === preg_match( '/function\s+' . preg_quote( $method, '/' ) . '\s*\(/', $uploads_source ), "uploads controller no longer declares {$method}" );
}
foreach ( array(
	'get_lms_upload_context',
	'delegated_upload_context',
	'lms_upload_context_error',
	'lms_version_fields',
	'assert_staging_capacity',
	'lms_claim_metadata',
	'gdrive_adoption_error',
	'gdrive_adoption_size',
	'assert_staged_lms_claim',
	'upload_database_diagnostic_is_clean',
) as $method ) {
	$check( 1 === preg_match( '/function\s+' . preg_quote( $method, '/' ) . '\s*\(/', $lms_source ), "LMS collaborator owns {$method}" );
	$check( 0 === preg_match( '/function\s+' . preg_quote( $method, '/' ) . '\s*\(/', $uploads_source ), "uploads controller no longer declares {$method}" );
}
$check( false !== strpos( $uploads_source, 'Free_Library_Upload_LMS_Context::get_lms_upload_context(' ), 'uploads controller calls the LMS collaborator' );
$check( false !== strpos( $uploads_source, 'Free_Library_Upload_LMS_Context::assert_staged_lms_claim(' ), 'upload services are wired to the LMS collaborator claim proof' );

// Every heavy processing route, including PDF-cover generation, must request
// the established processing allowance before it touches a source file.
$method_body = static function ( string $source, string $method ): string {
	$start = strpos( $source, 'function ' . $method . '(' );
	if ( false === $start ) {
		return '';
	}
	$end = strpos( $source, "\n\t}", $start );
	return false === $end ? '' : substr( $source, $start, $end - $start );
};
foreach ( array( 'process_gdrive_file', 'stage_upload', 'generate_previews', 'generate_item_pdf_cover' ) as $processing_method ) {
	$check( false !== strpos( $method_body( $uploads_source, $processing_method ), '$this->raise_processing_memory_limit();' ), "processing route {$processing_method} raises the memory allowance" );
}
// Files from a browser and files that an agent sent in pieces go through the same method.
foreach ( array( 'smart_upload_file', 'stage_sent_file' ) as $upload_method ) {
	$check( false !== strpos( $method_body( $uploads_source, $upload_method ), '$this->stage_upload(' ), "{$upload_method} stages through stage_upload" );
}

$failed = array();
foreach ( $checks as $label => $condition ) {
	if ( ! $condition ) {
		$failed[] = $label;
	}
}
if ( array() !== $failed ) {
	foreach ( $failed as $label ) {
		fwrite( STDERR, "FAIL: {$label}\n" );
	}
	exit( 1 );
}
fwrite( STDOUT, 'Uploads controller decomposition contract passed (' . count( $checks ) . " checks).\n" );
