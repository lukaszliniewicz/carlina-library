<?php
/**
 * The Library's source names reach the host search dialog.
 *
 * The product scope is named by free_library_product_name(), a proper name
 * that is not translated; the group scope keeps a literal _x( ...,
 * 'search source', 'free-library' ) inside descriptor(), so it is translated
 * whichever host base class is installed. The test answers gettext from the
 * shipped catalogue of each launch language, as WordPress does once the
 * request's locale is set, and checks both scopes keep the provider key.
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . DIRECTORY_SEPARATOR );

function network_search_label_assert( bool $condition, string $message ): void {
    if ( $condition ) return;
    fwrite( STDERR, "Network search source label regression failed: {$message}\n" );
    exit( 1 );
}

$GLOBALS['network_search_label_catalogue'] = array();
$GLOBALS['network_search_label_domains'] = array();

function _x( $text, $context, $domain = 'default' ) {
    $GLOBALS['network_search_label_domains'][] = $domain;
    $translation = $GLOBALS['network_search_label_catalogue'][ $context . "\x04" . $text ] ?? '';
    return '' !== $translation ? $translation : $text;
}
function get_option( $name, $default = false ) { unset( $name ); return $default; }
function free_library_product_name() { return 'Carlina Library'; }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) ); }
function sanitize_text_field( $value ) { return trim( (string) $value ); }

class IARF_Search_Access_Context {
    public function has_member_access() { return true; }
    public function is_admin() { return false; }
}
/**
 * The host base as it was before display_label(): descriptor() reads $label, which the
 * provider no longer sets. The newer base returns the same empty $label from display_label(),
 * so in both the provider's own descriptor() supplies the name.
 */
abstract class IARF_Search_Provider_Base {
    protected $key = '';
    protected $label = '';
    protected $order = 100;
    protected $scopes = array( 'global' );

    public function descriptor( IARF_Search_Access_Context $context, $scope, $group = null ) {
        if ( ! in_array( $scope, $this->scopes, true ) || ! $this->is_available( $context, $scope, $group ) ) {
            return null;
        }
        return array(
            'key'   => sanitize_key( $this->key ),
            'label' => sanitize_text_field( $this->label ),
            'order' => (int) $this->order,
            'scope' => $scope,
        );
    }

    protected function is_available( IARF_Search_Access_Context $context, $scope, $group ) {
        unset( $context, $scope, $group );
        return true;
    }
}
final class Free_Library_Item_Read_Service {}
final class Free_Library_Database {
    public static function instance() { return new self(); }
    public function get_table_name( $name ) { return 'wp_free_library_' . $name; }
}
$GLOBALS['wpdb'] = new class() {
    public function prepare( $query, ...$args ) { unset( $args ); return $query; }
    public function get_var( $query ) { unset( $query ); return '1'; }
};

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-network-search-provider.php';

/**
 * Translated entries of a PO file, keyed as gettext keys them ("context\x04msgid").
 *
 * Fuzzy entries are left out, as msgfmt leaves them out of the compiled catalogue.
 *
 * @return array<string, string>
 */
function network_search_label_catalogue( string $path ): array {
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

$languages = dirname( __DIR__ ) . '/free-library/languages';
$sources = array( 'global' => 'Carlina Library', 'group' => 'Library resources' );
$group = (object) array( 'id' => 10 );
foreach ( array( 'en_US', 'de_DE_formal', 'hi_IN', 'hu_HU', 'ja', 'nl_NL', 'pl_PL' ) as $locale ) {
    $GLOBALS['network_search_label_catalogue'] = 'en_US' === $locale
        ? array()
        : network_search_label_catalogue( "{$languages}/free-library-{$locale}.po" );
    foreach ( $sources as $scope => $source ) {
        $expected = $source;
        // The product name is a proper name; only the group source is translated.
        if ( 'en_US' !== $locale && 'global' !== $scope ) {
            $expected = $GLOBALS['network_search_label_catalogue'][ "search source\x04{$source}" ] ?? '';
            network_search_label_assert( '' !== $expected, "{$locale} catalogue translates the search source \"{$source}\"" );
            network_search_label_assert( $expected !== $source, "{$locale} gives \"{$source}\" its own wording" );
        }
        $descriptor = ( new Free_Library_Network_Search_Provider() )->descriptor(
            new IARF_Search_Access_Context(),
            $scope,
            'group' === $scope ? $group : null
        );
        network_search_label_assert( is_array( $descriptor ), "{$locale} {$scope} search lists the Library" );
        network_search_label_assert( 'library' === $descriptor['key'], "{$locale} {$scope} keeps the provider key" );
        network_search_label_assert(
            $expected === $descriptor['label'],
            "{$locale} {$scope} names the Library \"{$expected}\", not \"{$descriptor['label']}\""
        );
    }
}
network_search_label_assert(
    array( 'free-library' ) === array_values( array_unique( $GLOBALS['network_search_label_domains'] ) ),
    'the source names use the free-library text domain'
);

echo "Network search source label regression passed.\n";
