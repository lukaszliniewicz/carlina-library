<?php
// phpcs:ignoreFile WordPress.Files.FileName.NotHyphenatedLowercase -- Standalone contract fixture path is fixed by the PHP contract runner.
/**
 * Reader-language Library cards in the activity stream.
 *
 * @package FreeLibrary
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['acl_text']        = null;
$GLOBALS['acl_equivalents'] = array();
$GLOBALS['acl_assertions']  = 0;

function __( $message, $domain = null ) {
	unset( $domain );
	return $message;
}

function esc_html( $value ) {
	return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' );
}

function esc_attr( $value ) {
	return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' );
}

function esc_url( $value ) {
	return preg_match( '~^(?:https?://|/)~', (string) $value ) ? htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ) : '';
}

function sanitize_key( $value ) {
	return strtolower( preg_replace( '/[^a-zA-Z0-9_\-]/', '', (string) $value ) );
}

function wp_strip_all_tags( $value ) {
	return strip_tags( (string) $value );
}

function wp_trim_words( $value, $words, $more = '' ) {
	$parts = preg_split( '/\s+/', trim( (string) $value ) );
	return count( $parts ) > $words ? implode( ' ', array_slice( $parts, 0, $words ) ) . $more : (string) $value;
}

function free_library_get_item_public_url( $item ) {
	return 'https://example.test/library/item/item-' . (int) $item->id . '/';
}

function free_library_get_item_permalink( $item_id ) {
	return 'https://example.test/library/item/item-' . (int) $item_id . '/';
}

/**
 * Activity projection double: only the equivalent decisions under test.
 */
final class Free_Library_Public_Equivalents {
	public static function published_text( int $item_id, string $language ): ?array {
		unset( $item_id, $language );
		return $GLOBALS['acl_text'];
	}

	public static function for_item_id( int $item_id ): array {
		unset( $item_id );
		return $GLOBALS['acl_equivalents'];
	}

	public static function source_language( array $item_row ): string {
		$parts = explode( '-', strtolower( str_replace( '_', '-', trim( (string) ( $item_row['language_code'] ?? '' ) ) ) ) );
		$code  = (string) $parts[0];
		return in_array( $code, array( '', 'und', 'mul', 'zxx' ), true ) ? '' : $code;
	}
}

/**
 * Classification is only reached when an item has no public URL.
 */
final class Free_Library_LMS_Projection_Classifier {
	public static function classify( $item ) {
		unset( $item );
		return array( 'kind' => 'none' );
	}
}

/**
 * Recommendation labels are ordinary gettext; the card reads only the kind.
 */
final class Free_Library_Recommendations {
	public static function kind( $item ) {
		unset( $item );
		return 'standard';
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/free-library-activity-presentation.php';

/**
 * Stop the fixture on an unmet invariant.
 *
 * @param bool   $condition Fixture condition.
 * @param string $message Failure context.
 * @return void
 */
function acl_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, 'FAIL: ' . $message . "\n" );
		exit( 1 );
	}
	++$GLOBALS['acl_assertions'];
}

$stored = array(
	'id'            => 42,
	'title'         => 'Stored title',
	'description'   => 'Stored description',
	'language_code' => 'de',
);

// A published equivalent replaces the title, description and URL, and marks them.
$GLOBALS['acl_text']        = array(
	'title'       => 'Veröffentlichter Titel',
	'description' => 'Veröffentlichte Beschreibung',
);
$GLOBALS['acl_equivalents'] = array( 'de' => 'https://example.test/de/library/item/item-42/' );
$presentation               = free_library_activity_card_presentation( 42, $stored, 'de' );
acl_assert(
	array(
		'title'       => 'Veröffentlichter Titel',
		'description' => 'Veröffentlichte Beschreibung',
		'url'         => 'https://example.test/de/library/item/item-42/',
		'lang'        => 'de',
		'title_lang'  => 'de',
	) === $presentation,
	'a published equivalent supplies the localised title, description, URL and language'
);
$html = free_library_get_activity_card_html( $stored, $presentation );
acl_assert( false !== strpos( $html, '<h4 class="fl-bp-card-title" lang="de">' ), 'the localised title is marked with its language' );
acl_assert( false !== strpos( $html, '<div class="fl-bp-card-desc" lang="de">Veröffentlichte Beschreibung</div>' ), 'the localised description is marked and shown' );
acl_assert( false !== strpos( $html, 'href="https://example.test/de/library/item/item-42/"' ), 'both card links use the prefixed equivalent URL' );
acl_assert( false === strpos( $html, 'Stored title' ) && false === strpos( $html, 'Stored description' ), 'the stored text does not leak into a localised card' );

// A translation that keeps the work's original title marks that title in the item's language.
$english_item               = array_merge( $stored, array( 'language_code' => 'en' ) );
$GLOBALS['acl_text']        = array(
	'title'       => 'Stored title',
	'description' => 'Przetłumaczony opis',
);
$GLOBALS['acl_equivalents'] = array( 'pl' => 'https://example.test/pl/library/item/item-42/' );
$kept                       = free_library_activity_card_presentation( 42, $english_item, 'pl' );
acl_assert( 'en' === ( $kept['title_lang'] ?? '' ) && 'pl' === ( $kept['lang'] ?? '' ), 'a kept original title keeps the item language while the description takes the reader language' );
$html = free_library_get_activity_card_html( $english_item, $kept );
acl_assert( false !== strpos( $html, '<h4 class="fl-bp-card-title" lang="en">' ), 'the kept title is marked as English' );
acl_assert( false !== strpos( $html, '<div class="fl-bp-card-desc" lang="pl">Przetłumaczony opis</div>' ), 'the translated description is marked as Polish' );

// Without published text, the stored card keeps its text and marks its own language.
$GLOBALS['acl_text']        = null;
$GLOBALS['acl_equivalents'] = array();
$fallback                   = free_library_activity_card_presentation( 42, $stored, 'pl' );
acl_assert( array( 'lang' => 'de' ) === $fallback, 'an untranslated item falls back to its own content language' );
$html = free_library_get_activity_card_html( $stored, $fallback );
acl_assert( false !== strpos( $html, '<h4 class="fl-bp-card-title" lang="de">' ), 'the stored title is marked with the item language' );
acl_assert( false !== strpos( $html, '<div class="fl-bp-card-desc" lang="de">Stored description</div>' ), 'the stored description is marked with the item language' );
acl_assert( false !== strpos( $html, 'href="https://example.test/library/item/item-42/"' ), 'the untranslated card keeps the bare item URL' );

$undetermined = array_merge( $stored, array( 'language_code' => 'und' ) );
acl_assert( array( 'lang' => 'en' ) === free_library_activity_card_presentation( 42, $undetermined, 'pl' ), 'an undetermined source language is marked as English' );

// A description-only published row cannot lend its language to the stored title.
$GLOBALS['acl_text'] = array(
	'title'       => '',
	'description' => 'Nur eine Beschreibung',
);
acl_assert( array( 'lang' => 'de' ) === free_library_activity_card_presentation( 42, $stored, 'pl' ), 'a published row without a title falls back to the stored item' );
$GLOBALS['acl_text'] = null;

// An English request keeps today's markup, byte for byte.
$english = free_library_get_activity_card_html( $stored );
acl_assert( null === free_library_activity_card_presentation( 42, $stored, '' ), 'English resolves no presentation at all' );
acl_assert( $english === free_library_get_activity_card_html( $stored, null ), 'an omitted or null presentation renders the same bytes' );
acl_assert( false === strpos( $english, ' lang=' ), 'an English card carries no language attribute' );
acl_assert(
	'<h4 class="fl-bp-card-title"><a href="https://example.test/library/item/item-42/" class="fl-bp-card-link">Stored title</a></h4>' === substr( $english, strpos( $english, '<h4 class="fl-bp-card-title">' ), strlen( '<h4 class="fl-bp-card-title"><a href="https://example.test/library/item/item-42/" class="fl-bp-card-link">Stored title</a></h4>' ) ),
	'an English card keeps the existing title markup exactly'
);
acl_assert( false !== strpos( $english, '<div class="fl-bp-card-desc">Stored description</div>' ), 'an English card keeps the existing description markup exactly' );

echo 'Activity card localisation passed (' . (int) $GLOBALS['acl_assertions'] . " assertions).\n";
