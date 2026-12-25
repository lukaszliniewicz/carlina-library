<?php
/**
 * Library rows in the host search dialog read in the request's language.
 *
 * The dialog prints a result's badges and meta line as the server sends them.
 * Seeded resource types are stored in English, so the provider maps their slug
 * to a translated literal, as typeLabel() does in the reader; an editor's own
 * type keeps its stored name. "Library item" and the unpublished statuses are
 * literal messages too, while the meta fallback is the product's proper name,
 * which is not translated. The test answers gettext from the shipped catalogue
 * of each launch language, runs the provider's real search over fixtures, and
 * requires a translation of every literal message in the provider file in all
 * six catalogues.
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . DIRECTORY_SEPARATOR );

function network_search_text_assert( bool $condition, string $message ): void {
    if ( $condition ) {
        $GLOBALS['network_search_text_passes'] = ( $GLOBALS['network_search_text_passes'] ?? 0 ) + 1;
        return;
    }
    fwrite( STDERR, "Network search result text regression failed: {$message}\n" );
    exit( 1 );
}

$GLOBALS['network_search_text_catalogue'] = array();
$GLOBALS['network_search_text_domains'] = array();

function __( $text, $domain = 'default' ) {
    $GLOBALS['network_search_text_domains'][] = $domain;
    $translation = $GLOBALS['network_search_text_catalogue'][ $text ] ?? '';
    return '' !== $translation ? $translation : $text;
}
function _x( $text, $context, $domain = 'default' ) {
    $GLOBALS['network_search_text_domains'][] = $domain;
    $translation = $GLOBALS['network_search_text_catalogue'][ $context . "\x04" . $text ] ?? '';
    return '' !== $translation ? $translation : $text;
}
function get_option( $name, $default = false ) { unset( $name ); return $default; }
function free_library_product_name() { return 'Carlina Library'; }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) ); }
function sanitize_text_field( $value ) { return trim( (string) $value ); }
function is_wp_error( $value ) { unset( $value ); return false; }

class IARF_Search_Access_Context {
    public function has_member_access() { return true; }
    public function is_admin() { return true; }
}
class IARF_Search_Query {
    public function include_terms() { return array( 'board' ); }
    public function exact_phrases() { return array(); }
    public function excluded_terms() { return array(); }
    public function normalized() { return 'board'; }
    public function scope() { return 'global'; }
    public function matches( $title, $body = '', $meta = '' ) {
        return str_contains( strtolower( implode( ' ', array( $title, $body, $meta ) ) ), 'board' );
    }
    public function smart_excerpt( $content ) { return (string) $content; }
    public function score( $title, $body = '', $meta = '', $date = '' ) {
        unset( $title, $body, $meta, $date );
        return 1.0;
    }
}
abstract class IARF_Search_Provider_Base {
    protected $key = '';
    protected $label = '';
    protected $order = 100;
    protected $scopes = array( 'global' );

    protected function result( array $values ) {
        $values['provider'] = $this->key;
        return $values;
    }
}
final class Free_Library_Item_Read_Service {
    public function get_search_items( $params ) {
        $items = array(
            'publish' => array(
                array( 'id' => 1, 'title' => 'Board papers', 'status' => 'publish', 'permalink' => 'https://iarf.net/library/1/', 'terms' => array( 'type' => array( array( 'name' => 'Book', 'slug' => 'book' ) ) ), 'authors_full' => array( array( 'display_name' => 'Anna' ) ) ),
                array( 'id' => 4, 'title' => 'Board recording', 'status' => 'publish', 'permalink' => 'https://iarf.net/library/4/', 'terms' => array( 'type' => array( array( 'name' => 'Event recording', 'slug' => 'event-recording' ) ) ) ),
            ),
            'pending' => array(
                array( 'id' => 2, 'title' => 'Board notes', 'status' => 'pending', 'permalink' => 'https://iarf.net/library/2/' ),
            ),
            'draft'   => array(
                array( 'id' => 3, 'title' => 'Board zine', 'status' => 'draft', 'permalink' => 'https://iarf.net/library/3/', 'terms' => array( 'type' => array( array( 'name' => 'Zine', 'slug' => 'zine' ) ) ) ),
            ),
        );
        $data = $items[ $params['status'] ] ?? array();
        $kinds = array();
        foreach ( $data as $item ) {
            $kinds[ $item['id'] ] = 'none';
        }
        return array( 'data' => $data, '_lms_authority' => array( 'item_kinds' => $kinds ) );
    }
}
final class Free_Library_Policy_Service {
    public static function decide_item_discover( $item ) {
        unset( $item );
        return array( 'allowed' => true );
    }
}

final class Free_Library_Database {
    public static function instance() { return new self(); }
    public function get_table_name( $name ) { return 'wp_' . $name; }
}
// The provider reads the other names of the credited people.
$GLOBALS['wpdb'] = new class() {
    public $last_error = '';
    public function prepare( $query ) { return $query; }
    public function get_results() { return array(); }
};

$provider_file = dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-network-search-provider.php';
require_once $provider_file;

/**
 * Translated entries of a PO file, keyed as gettext keys them ("context\x04msgid").
 *
 * Fuzzy entries are left out, as msgfmt leaves them out of the compiled catalogue.
 *
 * @return array<string, string>
 */
function network_search_text_catalogue( string $path ): array {
    $entries = array();
    $entry = array();
    $field = '';
    $flush = static function() use ( &$entries, &$entry ) {
        if ( '' !== ( $entry['msgid'] ?? '' ) && isset( $entry['msgstr'] ) && empty( $entry['fuzzy'] ) ) {
            $key = isset( $entry['msgctxt'] ) ? $entry['msgctxt'] . "\x04" . $entry['msgid'] : $entry['msgid'];
            $entries[ $key ] = $entry['msgstr'];
        }
        $entry = array();
    };
    foreach ( file( $path, FILE_IGNORE_NEW_LINES ) as $line ) {
        if ( '' === trim( $line ) ) {
            $flush();
            $field = '';
            continue;
        }
        if ( '#' === $line[0] ) {
            if ( str_starts_with( $line, '#,' ) && str_contains( $line, 'fuzzy' ) ) $entry['fuzzy'] = true;
            continue;
        }
        if ( preg_match( '/^(msgctxt|msgid|msgid_plural|msgstr(?:\[\d+\])?) "(.*)"$/', $line, $match ) ) {
            $field = $match[1];
            $entry[ $field ] = stripcslashes( $match[2] );
        } elseif ( '' !== $field && preg_match( '/^"(.*)"$/', $line, $match ) ) {
            $entry[ $field ] .= stripcslashes( $match[1] );
        }
    }
    $flush();
    return $entries;
}

/**
 * Literal __() and _x() messages in a PHP file, keyed as gettext keys them.
 *
 * @return list<string>
 */
function network_search_text_literals( string $path ): array {
    $tokens = array_values(
        array_filter(
            token_get_all( (string) file_get_contents( $path ) ),
            static fn( $token ) => ! is_array( $token ) || ! in_array( $token[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true )
        )
    );
    $literal = static function( $token ): ?string {
        if ( ! is_array( $token ) || T_CONSTANT_ENCAPSED_STRING !== $token[0] ) return null;
        return stripcslashes( substr( $token[1], 1, -1 ) );
    };
    $keys = array();
    foreach ( $tokens as $i => $token ) {
        if ( ! is_array( $token ) || T_STRING !== $token[0] || ! in_array( $token[1], array( '__', '_x' ), true ) || '(' !== ( $tokens[ $i + 1 ] ?? null ) ) continue;
        $text = $literal( $tokens[ $i + 2 ] ?? null );
        network_search_text_assert( null !== $text, "{$token[1]}() takes a literal message" );
        if ( '_x' === $token[1] ) {
            $context = $literal( $tokens[ $i + 4 ] ?? null );
            network_search_text_assert( null !== $context, "\"{$text}\" has a literal context" );
            $keys[] = $context . "\x04" . $text;
        } else {
            $keys[] = $text;
        }
    }
    return $keys;
}

/** The message as the current catalogue gives it; outside English it must be translated. */
function network_search_text( string $locale, string $text, ?string $context = null ): string {
    if ( 'en_US' === $locale ) return $text;
    $translation = $GLOBALS['network_search_text_catalogue'][ null === $context ? $text : $context . "\x04" . $text ] ?? '';
    network_search_text_assert( '' !== $translation, "{$locale} catalogue translates \"{$text}\"" );
    return $translation;
}

$languages = dirname( __DIR__ ) . '/free-library/languages';
$literals = network_search_text_literals( $provider_file );
network_search_text_assert( count( $literals ) > 20, 'the provider names its result text through literal messages' );
foreach ( array( 'en_US', 'de_DE_formal', 'hi_IN', 'hu_HU', 'ja', 'nl_NL', 'pl_PL' ) as $locale ) {
    $GLOBALS['network_search_text_catalogue'] = 'en_US' === $locale
        ? array()
        : network_search_text_catalogue( "{$languages}/free-library-{$locale}.po" );
    if ( 'en_US' !== $locale ) {
        foreach ( $literals as $key ) {
            network_search_text_assert(
                '' !== ( $GLOBALS['network_search_text_catalogue'][ $key ] ?? '' ),
                "{$locale} catalogue translates \"" . str_replace( "\x04", ' | ', $key ) . '"'
            );
        }
    }

    $rows = array();
    foreach ( ( new Free_Library_Network_Search_Provider() )->search( new IARF_Search_Query(), new IARF_Search_Access_Context() ) as $row ) {
        $rows[ $row['id'] ] = $row;
    }
    network_search_text_assert( array( 1, 2, 3, 4 ) === array_keys( $rows ) || array( 1, 4, 2, 3 ) === array_keys( $rows ), "{$locale} lists every fixture" );
    network_search_text_assert( 'library_item' === $rows[1]['type'] && 'library' === $rows[1]['provider'], "{$locale} keeps the result type and provider keys" );

    $book = network_search_text( $locale, 'Book' );
    network_search_text_assert( array( $book ) === $rows[1]['badges'], "{$locale} labels a book \"{$book}\", not \"" . implode( ', ', $rows[1]['badges'] ) . '"' );
    network_search_text_assert( 'Anna' === $rows[1]['meta'], "{$locale} keeps the credited author as the meta line" );

    $recording = network_search_text( $locale, 'Event recording' );
    network_search_text_assert( array( $recording ) === $rows[4]['badges'] && $recording === $rows[4]['meta'], "{$locale} labels an event recording and falls back to its type" );

    network_search_text_assert(
        array( network_search_text( $locale, 'Library item' ), network_search_text( $locale, 'Pending', 'publication status' ) ) === $rows[2]['badges'],
        "{$locale} labels an untyped pending item for administrators"
    );
    network_search_text_assert( 'Carlina Library' === $rows[2]['meta'], "{$locale} names the Library when an item has neither author nor type" );

    network_search_text_assert(
        array( 'Zine', network_search_text( $locale, 'Draft' ) ) === $rows[3]['badges'],
        "{$locale} keeps an editor's own type name and translates the draft status"
    );
}
network_search_text_assert(
    array( 'free-library' ) === array_values( array_unique( $GLOBALS['network_search_text_domains'] ) ),
    'the result text uses the free-library text domain'
);

echo 'Network search result text regression passed (' . $GLOBALS['network_search_text_passes'] . " assertions).\n";
