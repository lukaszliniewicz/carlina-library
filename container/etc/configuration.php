<?php
/**
 * WordPress's settings in the image. Everything that differs from one library
 * to the next comes from the environment; the keys come from the kept folder.
 *
 * @package Carlina_Library_Container
 */

/**
 * A setting from the environment, or from the file that NAME_FILE names.
 *
 * @param string $name     Name of the variable.
 * @param string $fallback Value when it is not set.
 * @return string
 */
function library_setting( string $name, string $fallback = '' ): string {
	$file = getenv( $name . '_FILE' );
	if ( is_string( $file ) && '' !== $file ) {
		return rtrim( (string) file_get_contents( $file ), "\n" ); // As the shell does in bin/library.
	}
	$value = getenv( $name );
	return is_string( $value ) && '' !== $value ? $value : $fallback;
}

define( 'DB_NAME', library_setting( 'LIBRARY_DB_NAME', 'library' ) );
define( 'DB_USER', library_setting( 'LIBRARY_DB_USER', 'library' ) );
define( 'DB_PASSWORD', library_setting( 'LIBRARY_DB_PASSWORD' ) );
define( 'DB_HOST', library_setting( 'LIBRARY_DB_HOST', 'database' ) );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );
$table_prefix = 'wp_'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- WordPress reads its prefix from here.

$library_address = rtrim( library_setting( 'LIBRARY_ADDRESS', 'http://localhost:8080' ), '/' );
define( 'WP_HOME', $library_address );
define( 'WP_SITEURL', $library_address );
if ( str_starts_with( $library_address, 'https://' ) ) {
	// The proxy in front speaks HTTPS with the reader, whatever it says to this server.
	$_SERVER['HTTPS'] = 'on';
	define( 'FORCE_SSL_ADMIN', true );
}
// On the computer itself reading apps and agents may connect without HTTPS.
define( 'WP_ENVIRONMENT_TYPE', in_array( parse_url( $library_address, PHP_URL_HOST ), array( 'localhost', '127.0.0.1' ), true ) ? 'local' : 'production' );

// The keys of this library, made at its first start.
require '/var/lib/library/keys.php';

define( 'FREE_LIBRARY_PRIVATE_MEDIA_DIR', '/var/lib/library/private' );
define( 'CARLINA_LIBRARY_SOURCE_ROOTS', array( 'books' => '/books' ) );
define( 'CARLINA_LIBRARY_ALLOWED_HOSTS', library_setting( 'LIBRARY_PRIVATE_HOSTS' ) );

// The program is sealed: a new version is a new image.
define( 'DISALLOW_FILE_MODS', true );
define( 'AUTOMATIC_UPDATER_DISABLED', true );
define( 'WP_DEFAULT_THEME', 'carlina-library-app' );
define( 'WP_DEBUG', false );
// The worker does the jobs.
define( 'DISABLE_WP_CRON', true );
define( 'WP_POST_REVISIONS', 5 );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
require_once ABSPATH . 'wp-settings.php';
