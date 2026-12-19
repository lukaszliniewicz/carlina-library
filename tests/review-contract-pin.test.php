<?php
// phpcs:ignoreFile WordPress.Files.FileName.NotHyphenatedLowercase, WordPress.Files.FileName.InvalidClassFileName -- Standalone contract fixture path is fixed by the PHP contract runner.
/**
 * Contract pin for the vendored translation review helper.
 *
 * @package FreeLibrary
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );

$root = dirname( __DIR__ );
$copy = $root . '/free-library/includes/review-v1/class-translation-review-v1.php';
$fail = static function ( string $message ): void {
	fwrite( STDERR, "FAIL: {$message}\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone contract fixture writes failures to STDERR.
	exit( 1 );
};

if ( ! is_file( $copy ) ) {
	$fail( 'The vendored translation review helper is absent.' );
}
$hash = hash_file( 'sha256', $copy );
if ( '5e7bf8315ccf6e6b6e0b5144b17a190585f7c492038b5e4f137647dba55ddf3c' !== $hash ) {
	$fail( 'The vendored translation review helper hash changed: ' . (string) $hash );
}

$manifest_path = $root . '/free-library/includes/review-v1/manifest.json';
if ( ! is_file( $manifest_path ) ) {
	$fail( 'The vendored review contract manifest is absent.' );
}
$manifest = json_decode( (string) file_get_contents( $manifest_path ), true );
if ( ! is_array( $manifest ) ) {
	$fail( 'The vendored review contract manifest is not a JSON object.' );
}
if ( 'sha256:b72b98d6d7e7e7d2e7b8f135d98e57911cc8e550bfa660f5a536d0d72dfc2671' !== ( $manifest['sourceRevision'] ?? '' ) ) {
	$fail( 'The vendored review contract source revision changed: ' . (string) ( $manifest['sourceRevision'] ?? '' ) );
}
if ( 7 !== ( $manifest['revision'] ?? null ) ) {
	$fail( 'The vendored review contract manifest revision changed.' );
}
if ( $hash !== ( $manifest['files']['class-translation-review-v1.php'] ?? '' ) ) {
	$fail( 'The vendored review contract manifest does not list the helper it carries.' );
}

// The contract README the review code cites ("review-v1.md section N"), copied at the vendored revision.
$readme = $root . '/docs/contracts/review-v1.md';
if ( ! is_file( $readme ) || 'be5868a8ea43b429a1a8eed155b719d260680e0715e2fdfe4b2d73e5f7e0364a' !== hash_file( 'sha256', $readme ) ) {
	$fail( 'The review contract README copy is absent or changed: re-copy it with the helper.' );
}

$platform_root = getenv( 'IARF_SITE_PLATFORM_ROOT' );
if ( is_string( $platform_root ) && '' !== $platform_root ) {
	$upstream = rtrim( $platform_root, '/\\' ) . '/contracts/review/v1/class-translation-review-v1.php';
	if ( ! is_file( $upstream ) ) {
		$fail( 'The configured Site Platform review helper is absent.' );
	}
	if ( file_get_contents( $upstream ) !== file_get_contents( $copy ) ) {
		$fail( 'The vendored translation review helper is not byte-identical to Site Platform.' );
	}
	if ( file_get_contents( rtrim( $platform_root, '/\\' ) . '/contracts/review/v1/README.md' ) !== file_get_contents( $readme ) ) {
		$fail( 'The review contract README copy is not byte-identical to Site Platform.' );
	}
}

require_once $copy;

if ( ! class_exists( 'IARF_Translation_Review_V1', false ) ) {
	$fail( 'The vendored translation review helper did not define its class.' );
}
if ( 7 !== IARF_Translation_Review_V1::REVISION ) {
	$fail( 'The vendored translation review helper revision changed.' );
}
if ( ! method_exists( 'IARF_Translation_Review_V1', 'is_person_request' ) ) {
	$fail( 'The vendored translation review helper lacks is_person_request().' );
}

fwrite( STDOUT, "Translation review contract pin: 1 file, exact hash and revision.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone contract fixture prints its summary.
