<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Descriptive contract fixture follows the repository test filename convention.
/**
 * Drive keeps only provider operations; the OAuth lifecycle lives in one
 * parameterised Free_Library_Google_Authorization base class.
 *
 * @package FreeLibraryTests
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );

require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-google-drive-api.php';
require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-youtube-api.php';

$checks = array();
$check  = static function ( bool $condition, string $label ) use ( &$checks ): void {
	$checks[ $label ] = $condition;
};

$check( class_exists( 'Free_Library_Google_Authorization' ), 'shared authorization class exists' );
$check( class_exists( 'Free_Library_Google_Drive_API' ), 'Drive API class exists' );
$check( class_exists( 'Free_Library_YouTube_API' ), 'YouTube API class exists' );
$check( is_subclass_of( 'Free_Library_Google_Drive_API', 'Free_Library_Google_Authorization' ), 'Drive API uses the shared authorization base' );
$check( is_subclass_of( 'Free_Library_YouTube_API', 'Free_Library_Google_Authorization' ), 'YouTube API uses the shared authorization base' );

$drive = new ReflectionClass( Free_Library_Google_Drive_API::class );
$youtube = new ReflectionClass( Free_Library_YouTube_API::class );
foreach ( array(
	'ensure_client',
	'get_auth_url',
	'handle_oauth_callback',
	'is_authorized',
	'deauthorize',
	'get_authorization_error_message',
	'get_client',
	'get_access_token',
	'refresh_access_token_if_needed',
	'refresh_access_token',
	'refresh_under_lock',
	'invalidate_refresh_token',
	'publish_authorization',
	'set_service_access_token',
	'refresh_state_changed',
	'format_token_error',
	'require_client',
	'install_bounded_http_client',
) as $method ) {
	$check(
		$drive->hasMethod( $method ) && Free_Library_Google_Authorization::class === $drive->getMethod( $method )->getDeclaringClass()->getName(),
		"authorization method inherited from shared base: {$method}"
	);
	$check(
		$youtube->hasMethod( $method ) && Free_Library_Google_Authorization::class === $youtube->getMethod( $method )->getDeclaringClass()->getName(),
		"YouTube inherits authorization method from shared base: {$method}"
	);
}
foreach ( array( 'authorization_service', 'authorization_scopes', 'authorization_messages' ) as $method ) {
	$check( $drive->hasMethod( $method ), "Drive parameterises shared authorization: {$method}" );
	$check( $youtube->hasMethod( $method ), "YouTube parameterises shared authorization: {$method}" );
}
$check( 1 === preg_match( '/class\s+Free_Library_Google_Drive_API\s+extends\s+Free_Library_Google_Authorization/', file_get_contents( __DIR__ . '/../free-library/includes/class-free-library-google-drive-api.php' ) ), 'Drive source declares the shared base extension' );
$check( 1 === preg_match( '/class\s+Free_Library_YouTube_API\s+extends\s+Free_Library_Google_Authorization/', file_get_contents( __DIR__ . '/../free-library/includes/class-free-library-youtube-api.php' ) ), 'YouTube source declares the shared base extension' );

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
fwrite( STDOUT, 'Shared Google authorization contract passed (' . count( $checks ) . " checks).\n" );
