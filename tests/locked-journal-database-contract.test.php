<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Descriptive contract fixture follows the repository test filename convention.
/**
 * Locked journal database plumbing is shared, with cleanup journal as the
 * first adopted owner.
 *
 * @package FreeLibraryTests
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-managed-blob-cleanup-request-journal.php';

$checks = array();
$check  = static function ( bool $condition, string $label ) use ( &$checks ): void {
	$checks[ $label ] = $condition;
};

$check( class_exists( 'Free_Library_Locked_Journal_Database' ), 'shared locked journal database base exists' );
$check( is_subclass_of( 'Free_Library_Managed_Blob_Cleanup_Request_Journal', 'Free_Library_Locked_Journal_Database' ), 'cleanup journal uses the shared base' );
$journal = new ReflectionClass( Free_Library_Managed_Blob_Cleanup_Request_Journal::class );
foreach ( array( 'acquire_named_lock', 'release_lock', 'begin_transaction', 'commit', 'rollback', 'write', 'rows', 'var', 'clear_error', 'has_error' ) as $method ) {
	$check(
		$journal->hasMethod( $method ) && Free_Library_Locked_Journal_Database::class === $journal->getMethod( $method )->getDeclaringClass()->getName(),
		"database plumbing inherited from shared base: {$method}"
	);
}
foreach ( array( 'wpdb', 'prefix', 'in_transaction', 'lock_name' ) as $property ) {
	$check( $journal->getParentClass()->hasProperty( $property ), "shared base owns database property: {$property}" );
}
$check( 1 === preg_match( '/class\s+Free_Library_Managed_Blob_Cleanup_Request_Journal\s+extends\s+Free_Library_Locked_Journal_Database/', file_get_contents( __DIR__ . '/../free-library/includes/core/class-free-library-managed-blob-cleanup-request-journal.php' ) ), 'cleanup journal source declares the shared base extension' );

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
fwrite( STDOUT, 'Shared locked journal database contract passed (' . count( $checks ) . " checks).\n" );
