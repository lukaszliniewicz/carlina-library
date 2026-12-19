<?php
/**
 * Regression coverage for the passive language-normalization helper module.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}

$GLOBALS['language_normalization_test_feature_enabled'] = true;
$GLOBALS['language_normalization_test_effects']         = array();
$GLOBALS['language_normalization_test_assertions']      = 0;

/**
 * Assert one fixture condition.
 *
 * @param mixed  $condition Condition to check.
 * @param string $message   Failure description.
 * @return void
 * @throws RuntimeException When the assertion fails.
 */
function language_normalization_test_assert( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( esc_html( $message ) );
	}

	++$GLOBALS['language_normalization_test_assertions'];
}

/**
 * Controlled localization feature-gate stub.
 *
 * @return bool Whether localization is enabled in this fixture.
 */
function free_library_localization_feature_enabled() {
	$GLOBALS['language_normalization_test_effects'][] = 'feature';
	return $GLOBALS['language_normalization_test_feature_enabled'];
}

/**
 * Controlled request-value unslashing stub.
 *
 * @param mixed $value Request value.
 * @return mixed Unslashed value.
 */
function wp_unslash( $value ) {
	$GLOBALS['language_normalization_test_effects'][] = 'unslash';
	return $value;
}

/**
 * Controlled request-value sanitization stub for ASCII header vectors.
 *
 * @param mixed $value Request value.
 * @return string Sanitized string value.
 */
function sanitize_text_field( $value ) {
	$GLOBALS['language_normalization_test_effects'][] = 'sanitize';
	return is_string( $value ) ? trim( $value ) : '';
}

/**
 * Controlled HTML-escaping stub for fixture assertion messages.
 *
 * @param string $text Text to escape.
 * @return string Escaped text.
 */
function esc_html( $text ) {
	return htmlspecialchars( $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
}

require dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-bibliography-service.php';

$bibliography_codes = array( '123', 123, 'en', '01', true, '0', false, 'und', 'EN', 'pl_PL' );
language_normalization_test_assert(
	array( '123', 'en', '01', '1', '0', 'pl_pl' ) === Free_Library_Bibliography_Service::normalize_language_codes( $bibliography_codes ),
	'Without the language helper, bibliography normalization must preserve text values, first occurrence order and deduplication.'
);

require dirname( __DIR__ ) . '/free-library/includes/free-library-language-normalization.php';

language_normalization_test_assert(
	array( 'en', 'pl-PL' ) === Free_Library_Bibliography_Service::normalize_language_codes( $bibliography_codes ),
	'With the language helper, bibliography normalization must retain canonical language validation and order.'
);

language_normalization_test_assert( empty( $GLOBALS['language_normalization_test_effects'] ), 'Including the module must not call WordPress APIs.' );

$aliases = array(
	'english'    => 'en',
	'en'         => 'en',
	'polish'     => 'pl',
	'pl'         => 'pl',
	'german'     => 'de',
	'ge'         => 'de',
	'de'         => 'de',
	'dutch'      => 'nl',
	'du'         => 'nl',
	'nl'         => 'nl',
	'hungarian'  => 'hu',
	'hu'         => 'hu',
	'spanish'    => 'es',
	'french'     => 'fr',
	'italian'    => 'it',
	'portuguese' => 'pt',
	'russian'    => 'ru',
	'ukrainian'  => 'uk',
	'chinese'    => 'zh',
	'japanese'   => 'ja',
	'korean'     => 'ko',
	'arabic'     => 'ar',
	'turkish'    => 'tr',
	'undefined'  => 'und',
	'unknown'    => 'und',
	'und'        => 'und',
	'hindi'      => 'hi',
	'bengali'    => 'bn',
	'swedish'    => 'sv',
	'norwegian'  => 'no',
	'danish'     => 'da',
	'finnish'    => 'fi',
	'greek'      => 'el',
	'hebrew'     => 'he',
	'thai'       => 'th',
	'vietnamese' => 'vi',
);
foreach ( $aliases as $input => $expected ) {
	language_normalization_test_assert( 0 === strcmp( $expected, free_library_normalize_language_code( $input ) ), 'Language alias normalization must remain compatible.' );
}

language_normalization_test_assert( 'zh-Hant-TW' === free_library_normalize_language_code( 'ZH_hant_tw' ), 'Language/script/region tags must use canonical casing.' );
language_normalization_test_assert( 'de-DE-1996' === free_library_normalize_language_code( 'DE_de_1996' ), 'Ordinary variant tags must remain supported.' );
language_normalization_test_assert( 'abcdefgh' === free_library_normalize_language_code( 'ABCDEFGH' ), 'An eight-letter primary subtag must remain admissible.' );
language_normalization_test_assert( 'x-fallback' === free_library_normalize_language_code( 'abcdefghi', 'x-fallback' ), 'A nine-letter primary subtag must remain invalid.' );
language_normalization_test_assert( 'x-fallback' === free_library_normalize_language_code( 'x', 'x-fallback' ), 'Malformed language shapes must return the supplied string fallback.' );
language_normalization_test_assert( 'x-fallback' === free_library_normalize_language_code( 'en--US', 'x-fallback' ), 'Empty language subtags must remain invalid.' );
language_normalization_test_assert( 'x-fallback' === free_library_normalize_language_code( 'en-12345678-12345678-12345678-12345678', 'x-fallback' ), 'Overlong normalized language tags must use the fallback.' );
language_normalization_test_assert( 'en' === free_library_normalize_language_code( null ), 'Null language input must use the default fallback.' );
language_normalization_test_assert( 'en' === free_library_normalize_language_code( array() ), 'Array language input must use the default fallback.' );
language_normalization_test_assert( 'en' === free_library_normalize_language_code( 0 ), 'A scalar value with an invalid language shape must use the default fallback.' );
language_normalization_test_assert( 'en' === free_library_normalize_language_code( '' ), 'An empty language input must use the default fallback.' );
language_normalization_test_assert( 'en' === free_library_normalize_language_code( '   ' ), 'A blank language input must use the default fallback.' );
language_normalization_test_assert( 'und' === free_library_normalize_language_code( 'x', null ), 'A non-string fallback must use the existing undefined fallback.' );
language_normalization_test_assert( 'und' === free_library_normalize_language_code( 'x', array() ), 'An array fallback must use the existing undefined fallback.' );
language_normalization_test_assert( 'und' === free_library_normalize_language_code( 'x', '' ), 'An empty string fallback must use the existing undefined fallback.' );
language_normalization_test_assert( 'en' === free_library_normalize_language_code( 'en', null ), 'Valid language input must ignore an invalid fallback.' );

language_normalization_test_assert( 'Fr-CA' === free_library_normalize_content_language( ' fr-ca ', array( 'Fr-CA' ) ), 'Exact content-language matches must retain the stored spelling.' );
language_normalization_test_assert( 'fr' === free_library_normalize_content_language( 'fr-CA', array( 'fr' ) ), 'Content-language matching must fall back to the primary code.' );
language_normalization_test_assert( 'fr-CA' === free_library_normalize_content_language( ' FR_ca ', array( 'fr-CA' ) ), 'Content-language inputs must trim and normalize underscores.' );
language_normalization_test_assert( 'zz-ZZ' === free_library_normalize_content_language( ' zz_ZZ ', array( 'en' ) ), 'Unmatched content-language input must be returned in its trimmed normalized form.' );
language_normalization_test_assert( 'FR-ca' === free_library_normalize_content_language( ' FR_ca ', null ), 'A non-array known-code value must return the normalized raw input.' );
language_normalization_test_assert( 'FR-ca' === free_library_normalize_content_language( ' FR_ca ', 'fr-CA' ), 'A string known-code value must not be admitted as an array.' );
language_normalization_test_assert( 'FR-ca' === free_library_normalize_content_language( ' FR_ca ', array() ), 'An empty known-code array must return the normalized raw input.' );
language_normalization_test_assert( 'fr-CA' === free_library_normalize_content_language( 'fr-CA', array( null, 3, array() ) ), 'Invalid known-code elements must not create a match.' );
language_normalization_test_assert( '--' === free_library_normalize_content_language( '--', array( '' ) ), 'Delimiter-only input must retain the native empty-primary behavior.' );
language_normalization_test_assert( 'en' === free_library_normalize_content_language( '-en-US', array( 'en' ) ), 'Leading delimiters must retain the native tokenizer behavior.' );
language_normalization_test_assert( '0' === free_library_normalize_content_language( '0-x', array( '0' ) ), 'A zero-valued primary language string must remain matchable.' );

$had_accept_language = array_key_exists( 'HTTP_ACCEPT_LANGUAGE', $_SERVER );
// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Preserve the original fixture slot byte-for-byte; the tested resolver sanitizes its own request read.
$original_accept_language = $had_accept_language ? $_SERVER['HTTP_ACCEPT_LANGUAGE'] : null;

try {
	$GLOBALS['language_normalization_test_feature_enabled'] = false;
	$_SERVER['HTTP_ACCEPT_LANGUAGE']                        = 'pl-PL,en-US';
	$effects_before = count( $GLOBALS['language_normalization_test_effects'] );
	language_normalization_test_assert( '' === free_library_resolve_catalogue_seed_language( array( 'pl', 'en' ) ), 'The localization feature gate must disable seed resolution.' );
	language_normalization_test_assert( array( 'feature' ) === array_slice( $GLOBALS['language_normalization_test_effects'], $effects_before ), 'A disabled feature gate must stop before reading or sanitizing the header.' );

	$GLOBALS['language_normalization_test_feature_enabled'] = true;
	unset( $_SERVER['HTTP_ACCEPT_LANGUAGE'] );
	language_normalization_test_assert( '' === free_library_resolve_catalogue_seed_language( array( 'en' ) ), 'A missing Accept-Language header must not seed a language.' );

	$_SERVER['HTTP_ACCEPT_LANGUAGE'] = '   ';
	language_normalization_test_assert( '' === free_library_resolve_catalogue_seed_language( array( 'en' ) ), 'A blank Accept-Language header must not seed a language.' );

	$_SERVER['HTTP_ACCEPT_LANGUAGE'] = ' * ';
	language_normalization_test_assert( '' === free_library_resolve_catalogue_seed_language( array( 'en' ) ), 'A wildcard Accept-Language range must be skipped.' );

	$_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'zz-ZZ';
	language_normalization_test_assert( '' === free_library_resolve_catalogue_seed_language( array( 'en' ) ), 'An unmatched Accept-Language range must not seed a language.' );

	$_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'pl-PL,en-US';
	language_normalization_test_assert( 'pl' === free_library_resolve_catalogue_seed_language( array( 'en', 'pl' ) ), 'Seed resolution must choose the first matching header candidate.' );

	$_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'en;q=0, pl;q=1';
	language_normalization_test_assert( 'pl' === free_library_resolve_catalogue_seed_language( array( 'en', 'pl' ) ), 'A zero-quality range must be dropped.' );

	$_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'pl;q=0.4, en;q=0.9';
	language_normalization_test_assert( 'en' === free_library_resolve_catalogue_seed_language( array( 'pl', 'en' ) ), 'Higher-quality ranges must be preferred regardless of header order.' );

	$_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'de;q=0.8, pl;q=0.8';
	language_normalization_test_assert( 'de' === free_library_resolve_catalogue_seed_language( array( 'pl', 'de' ) ), 'Equal qualities must keep the header order.' );

	$_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'fr-CA';
	language_normalization_test_assert( 'fr' === free_library_resolve_catalogue_seed_language( array( 'fr' ) ), 'Seed resolution must use the known primary code for regional requests.' );

	$_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'pt_BR';
	language_normalization_test_assert( 'pt-BR' === free_library_resolve_catalogue_seed_language( array( 'pt-BR' ) ), 'Seed resolution must normalize underscore-separated request tags.' );

	$_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'en';
	language_normalization_test_assert( '' === free_library_resolve_catalogue_seed_language( null ), 'A malformed known-code container must not authorize a seed.' );
	language_normalization_test_assert( '' === free_library_resolve_catalogue_seed_language( array( null, 3 ) ), 'Invalid known-code elements must not authorize a seed.' );
} finally {
	if ( $had_accept_language ) {
		$_SERVER['HTTP_ACCEPT_LANGUAGE'] = $original_accept_language;
	} else {
		unset( $_SERVER['HTTP_ACCEPT_LANGUAGE'] );
	}
}

echo "Language normalization regression passed.\n";
