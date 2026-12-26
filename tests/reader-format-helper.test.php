<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase -- Preserve the repository standalone *.test.php naming convention.
/**
 * Isolated contract fixture for the shared reader format resolver.
 *
 * @package FreeLibrary
 */

error_reporting( E_ALL ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_error_reporting, WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_error_reporting -- The isolated CLI fixture enables complete diagnostics.

define( 'ABSPATH', __DIR__ . '/../' );

if ( ! function_exists( 'add_action' ) ) {
	/**
	 * Keep helper hook registration inert in this isolated CLI fixture.
	 *
	 * @param mixed ...$hook_args Hook registration arguments.
	 * @return void
	 */
	function add_action( ...$hook_args ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Required WordPress registration stub for the isolated fixture.
		unset( $hook_args );
	}
}

require_once __DIR__ . '/../free-library/includes/free-library-helpers.php';

$reader_format_cases = array(
	array( 'application/pdf', 'book.epub', 'pdf', 'the declared PDF type wins over the EPUB filename' ),
	array( 'application/epub+zip', 'book.pdf', 'epub', 'the declared EPUB type wins over the PDF filename' ),
	array( '', 'book.pdf', 'pdf', 'an absent declaration falls back to the extension' ),
	array( 'text/plain', 'book.epub', 'epub', 'an unknown declaration falls back to the extension' ),
	array( 'PDF', 'book', 'pdf', 'the declared type is trimmed and lowercased' ),
	array( 'application/x-epub+zip', '', 'epub', 'the alternate EPUB media type is admitted' ),
	array( null, null, '', 'absent metadata resolves to unsupported' ),
);
foreach ( $reader_format_cases as $reader_format_case ) {
	list( $file_type, $filename, $expected, $label ) = $reader_format_case;
	$actual = free_library_reader_format_for_version(
		(object) array(
			'file_type'         => $file_type,
			'original_filename' => $filename,
		)
	);
	if ( $expected !== $actual ) {
		fwrite( STDERR, "Reader format helper failed: {$label} (expected {$expected}, got {$actual})\n" );
		exit( 1 );
	}
}

$audio_cases = array(
	array( array( 'file_type' => 'mp3' ), 'mp3', 'a declared extension' ),
	array( array( 'file_type' => 'audio/mpeg', 'original_filename' => 'talk.m4b' ), 'm4b', 'an audiobook declared as something else keeps its name' ),
	array( array( 'file_type' => 'audio/x-m4a' ), 'm4a', 'a media type' ),
	array( array( 'file_type' => 'audio/flac' ), 'flac', 'FLAC' ),
	array( array( 'file_type' => '', 'original_filename' => 'talk.OPUS' ), 'opus', 'the extension where nothing is declared' ),
	array( array( 'file_type' => 'pdf', 'original_filename' => 'talk.mp3' ), '', 'a declared text type wins over the name' ),
	array( array( 'file_type' => 'video', 'original_filename' => 'talk.mp4' ), '', 'a video' ),
	array( array( 'file_type' => 'mp3', 'is_encrypted' => 1 ), '', 'an encrypted file answers no ranges' ),
	array( array( 'file_type' => 'mp3', 'source_type' => 'url' ), '', 'a link to another site' ),
	array( array( 'file_type' => 'mp3', 'source_type' => 'youtube' ), '', 'a YouTube video' ),
);
foreach ( $audio_cases as list( $row, $expected, $label ) ) {
	$actual = free_library_audio_format_for_version( $row + array( 'source_type' => 'local_file', 'original_filename' => '' ) );
	if ( $expected !== $actual ) {
		fwrite( STDERR, "Audio format helper failed: {$label} (expected '{$expected}', got '{$actual}')\n" );
		exit( 1 );
	}
}

$array_binding = free_library_reader_format_for_version(
	array(
		'file_type'         => 'epub',
		'original_filename' => 'book.pdf',
	)
);
if ( 'epub' !== $array_binding ) {
	fwrite( STDERR, "Reader format helper failed: an array binding keeps the declared type\n" );
	exit( 1 );
}

$malformed_binding = free_library_reader_format_for_version( 'application/pdf' );
if ( '' !== $malformed_binding ) {
	fwrite( STDERR, "Reader format helper failed: a non-row binding resolves to unsupported\n" );
	exit( 1 );
}

fwrite( STDOUT, "Reader format helper: declared type first, extension fallback, unsupported otherwise.\n" );
