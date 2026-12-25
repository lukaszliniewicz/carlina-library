<?php

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . DIRECTORY_SEPARATOR );

function lms_network_search_assert( bool $condition, string $message ): void {
    if ( $condition ) return;
    fwrite( STDERR, "LMS Network-search authority regression failed: {$message}\n" );
    exit( 1 );
}

function get_option( $name, $default = false ) { unset( $name ); return $default; }
function __( $text, $domain = 'default' ) { unset( $domain ); return $text; }
function _x( $text, $context, $domain = 'default' ) { unset( $context, $domain ); return $text; }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) ); }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function get_current_user_id() {
    $GLOBALS['lms_network_search_principal_reads']++;
    return 7;
}
function is_user_logged_in() { return false; }
function current_user_can( $capability ) { unset( $capability ); return false; }
function free_library_get_item_permalink( $slug ) { return 'https://library.invalid/item/' . $slug . '/'; }
function free_library_get_item_for_permissions( $item_id ) {
    return $GLOBALS['lms_network_search_raw_items'][ (int) $item_id ] ?? null;
}

class IARF_Search_Access_Context {
    public function has_member_access() { return false; }
    public function is_admin() { return (bool) $GLOBALS['lms_network_search_admin']; }
}
class IARF_Search_Query {
    public function per_provider() { return (int) $GLOBALS['lms_network_search_per_provider']; }
    public function include_terms() { return [ 'library' ]; }
    public function exact_phrases() { return []; }
    public function excluded_terms() { return []; }
    public function normalized() { return 'library'; }
    public function scope() { return 'global'; }
    public function matches( $title, $description, $metadata ) { unset( $title, $description, $metadata ); return true; }
    public function smart_excerpt( $description ) { return (string) $description; }
    public function score( $title, $description, $metadata, $date ) { unset( $title, $description, $metadata, $date ); return 1; }
}
class IARF_Search_Provider_Base {
    protected function result( array $result ) { return $result; }
}
final class WP_Error {
    private $data;
    public function __construct( $data = array() ) { $this->data = $data; }
    public function get_error_data() { return $this->data; }
}

final class Free_Library_Item_Read_Service {
    public function get_search_items( $params ) {
        $GLOBALS['lms_network_search_calls'][] = $params;
        if ( is_wp_error( $GLOBALS['lms_network_search_error'] ) ) {
            return $GLOBALS['lms_network_search_error'];
        }
        $items = [];
        foreach ( [ 1, 2, 3, 4, 5, 6, 7 ] as $id ) {
            // This mirrors the lean search DTO: raw LMS markers and storage
            // payloads never reach the adapter from the item data array.
            $items[] = [
                'id' => $id,
                'slug' => 'item-' . $id,
                'title' => 'Library item ' . $id,
                'description' => 'Search result',
                'status' => 'publish',
                'author_id' => 0,
                'visibility' => in_array( $id, $GLOBALS['lms_network_search_private_ids'], true ) ? 'private' : 'public',
                'access_level' => 'default',
                'date_created' => '2026-08-12 00:00:00',
                'date_modified' => '2026-08-12 00:00:00',
            ];
        }
        return [
            'data' => $items,
            'total' => 7,
            'pages' => 1,
            '_lms_authority' => [
                'schema_version' => 1,
                'cacheable' => true,
                'has_owned_candidates' => true,
                'cache_signature' => 'test',
                'item_kinds' => [ 1 => 'owned', 2 => 'linked', 3 => 'standalone', 5 => 'ambiguous' ],
            ],
        ];
    }
}

$GLOBALS['lms_network_search_principal_reads'] = 0;
$GLOBALS['lms_network_search_private_ids'] = array();
$GLOBALS['lms_network_search_admin'] = false;
$GLOBALS['lms_network_search_per_provider'] = 10;
$GLOBALS['lms_network_search_calls'] = array();
$GLOBALS['lms_network_search_error'] = null;
$GLOBALS['lms_network_search_raw_items'] = [
    4 => (object) [
        'id' => 4,
        'lms_mode' => 1,
        'extra_data' => [
            'lms_course_id' => 41,
            'lms_sync_mode' => 'owned',
            'lms_entity_type' => 'course',
        ],
    ],
    6 => (object) [
        'id' => 6,
        'lms_mode' => 1,
        'extra_data' => [
            'lms_course_id' => 42,
            'lms_sync_mode' => 'unknown',
        ],
    ],
];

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

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-lms-projection-classifier.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-policy-service.php';
if ( ! function_exists( 'free_library_product_name' ) ) {
	/**
	 * Provide the product name for the isolated fixture.
	 *
	 * @return string
	 */
	function free_library_product_name() {
		return 'Carlina Library';
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-network-search-provider.php';

$provider = new Free_Library_Network_Search_Provider();
$results = $provider->search( new IARF_Search_Query(), new IARF_Search_Access_Context() );
$ids = array_values( array_map( static function( $result ) { return (int) $result['id']; }, $results ) );

lms_network_search_assert( [ 2, 3 ] === $ids, 'provider excludes metadata-tagged and raw-fallback owned projections while preserving linked and standalone rows' );
lms_network_search_assert( 1 === count( $GLOBALS['lms_network_search_calls'] ), 'provider performs one internal lean candidate read for its public status' );
lms_network_search_assert( 100 === $GLOBALS['lms_network_search_calls'][0]['per_page'], 'candidate page size is fixed at the read-service cap and independent of per-provider result count' );
lms_network_search_assert( 'all' === $GLOBALS['lms_network_search_calls'][0]['search_in'], 'existing structured Network terms search all Library metadata fields' );
lms_network_search_assert( ! array_key_exists( 'lms_mode', $results[0] ) && ! array_key_exists( 'extra_data', $results[0] ), 'Network search result projection contains no raw LMS or internal marker fields' );
lms_network_search_assert( 21 === $GLOBALS['lms_network_search_principal_reads'], 'canonical discovery evaluates each candidate and retains its bounded envelope principal read' );
lms_network_search_assert(
    array( 'id', 'type', 'title', 'excerpt', 'url', 'image', 'image_srcset', 'image_width', 'image_height', 'image_alt', 'image_shape', 'meta', 'badges', 'score', 'sort_date' ) === array_keys( $results[0] ),
    'discover policy preserves the canonical Network result envelope'
);

$GLOBALS['lms_network_search_private_ids'] = array( 3 );
$GLOBALS['lms_network_search_principal_reads'] = 0;
$GLOBALS['lms_network_search_calls'] = array();
$denied_results = $provider->search( new IARF_Search_Query(), new IARF_Search_Access_Context() );
$denied_ids = array_values( array_map( static function( $result ) { return (int) $result['id']; }, $denied_results ) );
lms_network_search_assert( array( 2 ) === $denied_ids, 'provider silently omits an otherwise eligible standalone candidate when discover policy denies it' );
lms_network_search_assert( 21 === $GLOBALS['lms_network_search_principal_reads'], 'private-candidate denial retains canonical discovery evaluation for every candidate' );

$GLOBALS['lms_network_search_raw_items'] = [];
$GLOBALS['lms_network_search_private_ids'] = array();
$GLOBALS['lms_network_search_principal_reads'] = 0;
$GLOBALS['lms_network_search_calls'] = array();
$missing_raw_results = $provider->search( new IARF_Search_Query(), new IARF_Search_Access_Context() );
$missing_raw_ids = array_values( array_map( static function( $result ) { return (int) $result['id']; }, $missing_raw_results ) );
lms_network_search_assert( [ 2, 3 ] === $missing_raw_ids, 'mixed-version fallback excludes a candidate when its raw authority row cannot be reloaded' );
lms_network_search_assert( 21 === $GLOBALS['lms_network_search_principal_reads'], 'missing-raw discovery retains canonical evaluation for every candidate' );

$GLOBALS['lms_network_search_error'] = new WP_Error( array( 'status' => 503 ) );
$GLOBALS['lms_network_search_calls'] = array();
$provider_error = $provider->search( new IARF_Search_Query(), new IARF_Search_Access_Context() );
lms_network_search_assert( $GLOBALS['lms_network_search_error'] === $provider_error, 'unavailable catalogue policy or database errors propagate to Network for provider isolation' );

$GLOBALS['lms_network_search_error'] = null;
$GLOBALS['lms_network_search_admin'] = true;
$GLOBALS['lms_network_search_per_provider'] = 1;
$GLOBALS['lms_network_search_calls'] = array();
$provider->search( new IARF_Search_Query(), new IARF_Search_Access_Context() );
lms_network_search_assert( array( 'publish', 'pending', 'draft' ) === array_column( $GLOBALS['lms_network_search_calls'], 'status' ), 'administrator candidate discovery preserves the three separately authorized status reads' );
lms_network_search_assert( array( 100, 100, 100 ) === array_column( $GLOBALS['lms_network_search_calls'], 'per_page' ), 'each status read uses the fixed 100-candidate cap regardless of the requested result count' );

echo "LMS Network-search authority regression passed.\n";
