<?php
// phpcs:ignoreFile WordPress.Files.FileName.NotHyphenatedLowercase, WordPress.Files.FileName.InvalidClassFileName -- Standalone contract fixture path is fixed by the PHP contract runner.
/**
 * Contract pin for the vendored passive translation protocol.
 *
 * @package FreeLibrary
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );

$root = dirname( __DIR__ );
$copy = $root . '/free-library/includes/translation-v1/class-translation-contract-v1.php';
$fail = static function ( string $message ): void {
	fwrite( STDERR, "FAIL: {$message}\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone contract fixture writes failures to STDERR.
	exit( 1 );
};

$equivalents_copy = $root . '/free-library/includes/equivalents-v1/class-public-equivalents-v1.php';
if ( ! is_file( $equivalents_copy ) ) {
	$fail( 'The vendored public equivalents contract is absent.' );
}
$equivalents_hash = hash_file( 'sha256', $equivalents_copy );
if ( '8d8c3311975bbf2f5d14d8e64da289cf7fab4a5852a03dc067611d95f5d6fcb6' !== $equivalents_hash ) {
	$fail( 'The vendored public equivalents contract hash changed: ' . (string) $equivalents_hash );
}
require_once $equivalents_copy;
if ( 3 !== IARF_Public_Equivalents_V1::REVISION ) {
	$fail( 'The vendored public equivalents contract revision changed.' );
}

$locale_copy = $root . '/free-library/includes/appearance-v1/locale.php';
if ( ! is_file( $locale_copy ) ) {
	$fail( 'The vendored appearance locale helper is absent.' );
}
$locale_hash = hash_file( 'sha256', $locale_copy );
if ( '5da170289bfea01b540b313914bd302b00e0238ed40ef3e31d47f6e16aa62192' !== $locale_hash ) {
	$fail( 'The vendored appearance locale helper hash changed: ' . (string) $locale_hash );
}
$locale_platform_root = getenv( 'IARF_SITE_PLATFORM_ROOT' );
if ( is_string( $locale_platform_root ) && '' !== $locale_platform_root ) {
	$locale_upstream = rtrim( $locale_platform_root, '/\\' ) . '/contracts/appearance/v1/locale.php';
	if ( ! is_file( $locale_upstream ) ) {
		$fail( 'The configured Site Platform appearance locale copy is absent.' );
	}
	if ( file_get_contents( $locale_upstream ) !== file_get_contents( $locale_copy ) ) {
		$fail( 'The vendored appearance locale helper is not byte-identical to Site Platform.' );
	}
}

if ( ! is_file( $copy ) ) {
	$fail( 'The vendored translation contract is absent.' );
}
$hash = hash_file( 'sha256', $copy );
if ( 'cc380f99a9dc1e3c9f0c1685f775ebceb4fc9cf27c9172196ea2ce02974e1f2f' !== $hash ) {
	$fail( 'The vendored translation contract hash changed: ' . (string) $hash );
}

$platform_root = getenv( 'IARF_SITE_PLATFORM_ROOT' );
if ( is_string( $platform_root ) && '' !== $platform_root ) {
	$upstream = rtrim( $platform_root, '/\\' ) . '/contracts/translation/v1/class-translation-contract-v1.php';
	if ( ! is_file( $upstream ) ) {
		$fail( 'The configured Site Platform contract copy is absent.' );
	}
	if ( file_get_contents( $upstream ) !== file_get_contents( $copy ) ) {
		$fail( 'The vendored translation contract is not byte-identical to Site Platform.' );
	}
}

require_once $copy;

if ( ! method_exists( 'IARF_Translation_Contract_V1', 'manifest_for' ) ) {
	$fail( 'The vendored contract lacks manifest_for().' );
}
if ( ! defined( 'IARF_Translation_Contract_V1::REVISION' ) || IARF_Translation_Contract_V1::REVISION < 4 ) {
	$fail( 'The vendored translation contract is not revision 4 or later.' );
}

$activity = IARF_Translation_Contract_V1::manifest();
if ( '7a597979468d1fd98379acbf2ef3431931eb2a10288bc608c0a3c8ccacfc874f' !== ( $activity['protocol_hash'] ?? null ) ) {
	$fail( 'The activity manifest hash is not the revision-2 compatibility value.' );
}

$manifest = IARF_Translation_Contract_V1::manifest_for(
	'library_item_metadata_translation',
	'^library-item:[1-9][0-9]*:metadata$',
	array( 'title', 'description' ),
	array( 'The title is plain text with no markup or line breaks; the description is HTML and must keep the source\'s tags and attributes exactly, translating only text.' )
);
if ( 'translation/v1' !== ( $manifest['protocol_version'] ?? null ) || ! isset( $manifest['protocol_hash'] ) ) {
	$fail( 'The Library manifest is incomplete.' );
}
$schema = $manifest['response_schema'];
if ( 'library_item_metadata_translation' !== ( $schema['properties']['result']['properties']['kind']['const'] ?? null ) ) {
	$fail( 'The Library manifest does not pin its result kind.' );
}
$item = $schema['properties']['result']['properties']['items']['items'];
$fields = array_keys( $item['properties'] );
sort( $fields );
if ( array( 'description', 'title', 'unit_id' ) !== $fields ) {
	$fail( 'The Library manifest fields are not title and description plus unit_id.' );
}
if ( ! in_array( $manifest['instructions'][3] ?? '', array( 'The title is plain text with no markup or line breaks; the description is HTML and must keep the source\'s tags and attributes exactly, translating only text.' ), true ) ) {
	$fail( 'The Library-specific instruction is missing.' );
}
if ( 8 !== ( $manifest['limits']['max_units'] ?? 0 ) || 32768 !== ( $manifest['limits']['max_source_bytes'] ?? 0 ) ) {
	$fail( 'The shared protocol limits changed.' );
}

fwrite( STDOUT, "Translation contract pin: 1 file, exact hash and manifest.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone contract fixture prints its summary.
