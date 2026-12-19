<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Descriptive contract fixture follows the repository test filename convention.
/**
 * The migration's non-autoloaded Google secret list must equal the option names
 * the credential and settings sources actually use, so the two cannot drift.
 *
 * @package FreeLibraryTests
 */

declare(strict_types=1);

define( 'ABSPATH', sys_get_temp_dir() . '/' );

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-migration.php';

$google_secret_option_pattern = '/\bfree_library_[a-z0-9_]*(?:client_secret|refresh_token)\b/';
$google_secret_sources        = array(
	'free-library/includes/class-free-library-google-oauth-credentials.php',
	'free-library/includes/services/class-free-library-settings-service.php',
);

$declared = Free_Library_Migration::GOOGLE_SECRET_OPTIONS;
if ( count( $declared ) !== count( array_unique( $declared ) ) ) {
	fwrite( STDERR, "FAIL: the migration Google secret list contains a duplicate option.\n" );
	exit( 1 );
}
sort( $declared );

foreach ( $google_secret_sources as $source_path ) {
	$source = file_get_contents( dirname( __DIR__ ) . '/' . $source_path );
	if ( false === $source ) {
		fwrite( STDERR, "FAIL: cannot read {$source_path}.\n" );
		exit( 1 );
	}
	preg_match_all( $google_secret_option_pattern, $source, $matches );
	$written = array_values( array_unique( $matches[0] ) );
	sort( $written );
	if ( $written !== $declared ) {
		fwrite( STDERR, "FAIL: {$source_path} writes Google secret options the migration list does not cover: " . implode( ', ', array_diff( $written, $declared ) ) . "\n" );
		fwrite( STDERR, "FAIL: the migration list names options {$source_path} does not write: " . implode( ', ', array_diff( $declared, $written ) ) . "\n" );
		exit( 1 );
	}
}

fwrite( STDOUT, "Google secret option autoload contract: ok\n" );
