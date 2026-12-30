<?php

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'FREE_LIBRARY_PREFIX', 'free_library' );

$GLOBALS['router_boundary_assertions'] = 0;
$GLOBALS['router_boundary_query_vars'] = array();
$GLOBALS['router_boundary_current_entity'] = null;
$GLOBALS['router_boundary_statuses'] = array();
$GLOBALS['router_boundary_author_items'] = array();
$GLOBALS['router_boundary_author_error'] = '';
$GLOBALS['router_boundary_author_stale_error'] = '';
$GLOBALS['router_boundary_indexability_error'] = '';
$GLOBALS['router_boundary_indexability_result'] = null;
$GLOBALS['router_boundary_indexability_calls'] = 0;
$GLOBALS['router_boundary_access_allowed'] = true;
$GLOBALS['router_boundary_access_checks'] = 0;
$GLOBALS['router_boundary_access_operations'] = array();
$GLOBALS['router_boundary_access_tokens'] = array();
$GLOBALS['router_boundary_principal_reads'] = 0;
$GLOBALS['router_boundary_expect_policy_principal'] = false;
$GLOBALS['router_boundary_presentation'] = null;

final class Free_Library_Database {
    public static function instance() {
        return new self();
    }

    public function get_table_name( $name ) {
        return 'wp_free_library_' . $name;
    }
}

final class Free_Library_LMS_Projection_Classifier {
    public static function classify( $item ) {
        $item = is_array( $item ) ? $item : (array) $item;
        return array(
            'kind' => (string) ( $item['projection_kind'] ?? 'standalone' ),
            'course_id' => 99,
            'entity_type' => '',
        );
    }
}

final class Free_Library_Public_Presentation {
    public static function public_projection() {
        $GLOBALS['router_boundary_presentation_reads'] = ( $GLOBALS['router_boundary_presentation_reads'] ?? 0 ) + 1;
        return $GLOBALS['router_boundary_presentation'];
    }
    public static function public_projection_for_language( $language ) {
        $projection = $GLOBALS['router_boundary_presentation'];
        return is_array( $projection )
            ? array_merge( $projection, array( 'display_language' => '' === $language ? 'en' : $language ) )
            : null;
    }
}

final class Router_Boundary_WPDB {
    public $last_error = '';
    public $prepare_calls = array();
    public $queries = array();
    public $route_rows = array();
    public $route_errors = array();
    public $taxonomy_count = 0;
    public $taxonomy_error = '';

    public function prepare( $query, ...$args ) {
        if ( 1 === count( $args ) && is_array( $args[0] ) ) {
            $args = $args[0];
        }
        $this->prepare_calls[] = array(
            'query' => (string) $query,
            'args'  => array_values( $args ),
        );
        foreach ( $args as $argument ) {
            $replacement = is_int( $argument )
                ? (string) $argument
                : "'" . addslashes( (string) $argument ) . "'";
            $query = preg_replace( '/%[ds]/', $replacement, (string) $query, 1 );
        }
        return (string) $query;
    }

    public function get_row( $query, $output = null ) {
        unset( $output );
        $this->last_error = '';
        $query = (string) $query;
        $this->queries[] = $query;
        $route = false;
        if ( false !== strpos( $query, 'wp_free_library_items' ) ) {
            $route = 'item';
        } elseif ( false !== strpos( $query, 'wp_free_library_authors' ) ) {
            $route = 'author';
        } elseif ( false !== strpos( $query, 'wp_free_library_collections' ) ) {
            $route = 'collection';
        }
        if ( $route && ! empty( $this->route_errors[ $route ] ) ) {
            $this->last_error = $this->route_errors[ $route ];
            return null;
        }
        return $route ? ( $this->route_rows[ $route ] ?? null ) : null;
    }

    public function get_var( $query ) {
        $this->last_error = '';
        $query = (string) $query;
        $this->queries[] = $query;
        if ( false !== strpos( $query, 'COUNT(*) FROM wp_free_library_term_relationships' ) ) {
            if ( $this->taxonomy_error ) {
                $this->last_error = $this->taxonomy_error;
                return null;
            }
            return $this->taxonomy_count;
        }
        // The one query asking whether a person's page is worth indexing.
        if ( false !== strpos( $query, 'GROUP BY a.id' ) ) {
            return $GLOBALS['router_boundary_indexable_author'] ?? null;
        }
        return null;
    }

    public function get_results( $query ) {
        $this->queries[] = (string) $query;
        return array();
    }
}

final class Router_Boundary_Query {
    public $is_404 = false;

    public function is_main_query() {
        return true;
    }

    public function set_404() {
        $this->is_404 = true;
    }
}

function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) { unset( $hook, $callback, $priority, $accepted_args ); }
function add_filter( $hook, $callback, $priority = 10, $accepted_args = 1 ) { unset( $hook, $callback, $priority, $accepted_args ); }
function remove_action( $hook, $callback, $priority = 10 ) { unset( $hook, $callback, $priority ); }
function remove_filter( $hook, $callback, $priority = 10 ) { unset( $hook, $callback, $priority ); }
function get_query_var( $name, $default = '' ) { return $GLOBALS['router_boundary_query_vars'][ $name ] ?? $default; }
function is_admin() { return false; }
function is_user_logged_in() { return ! empty( $GLOBALS['router_boundary_signed_in'] ); }
function get_current_user_id() {
    if ( ! empty( $GLOBALS['router_boundary_expect_policy_principal'] ) ) {
        $GLOBALS['router_boundary_principal_reads']++;
        $GLOBALS['router_boundary_expect_policy_principal'] = false;
    }

    return empty( $GLOBALS['router_boundary_signed_in'] ) ? 0 : 7;
}
function get_userdata( $id ) { return (object) array( 'ID' => (int) $id ); }
function free_library_user_can_edit_item( $item, $payload = array(), $user_id = null ) { unset( $item, $payload ); return 7 === $user_id && ! empty( $GLOBALS['router_boundary_may_edit'] ); }
function status_header( $status ) { $GLOBALS['router_boundary_statuses'][] = (int) $status; }
function nocache_headers() { $GLOBALS['router_boundary_nocache'] = ( $GLOBALS['router_boundary_nocache'] ?? 0 ) + 1; }
function sanitize_title( $value ) { return strtolower( preg_replace( '/[^a-z0-9]+/i', '-', trim( (string) $value ) ) ); }
function sanitize_text_field( $value ) { return trim( (string) $value ); }
function absint( $value ) { return abs( (int) $value ); }
function esc_sql( $value ) { return addslashes( (string) $value ); }
function wp_unslash( $value ) { return $value; }
function free_library_current_user_has_member_access() {
    $GLOBALS['router_boundary_access_checks']++;
    $GLOBALS['router_boundary_access_operations'][] = 'canonical';
    $GLOBALS['router_boundary_expect_policy_principal'] = true;
    return (bool) $GLOBALS['router_boundary_access_allowed'];
}
function free_library_is_editor_or_admin() { return ! empty( $GLOBALS['router_boundary_editor'] ); }
function get_option( $name, $default = false ) {
    if ( 'free_library_catalogue_visibility' === $name || 'free_library_access_visibility' === $name ) {
        return 'members_only';
    }
    return $default;
}
function free_library_user_can_read_collection( $collection_id ) { unset( $collection_id ); return false; }
function free_library_get_public_catalogue_items_for_seo_result( $args = array() ) {
    $GLOBALS['router_boundary_last_seo_args'] = $args;
    global $wpdb;
    if ( $GLOBALS['router_boundary_author_error'] ) {
        return array( 'items' => array(), 'query_failed' => true, 'cache_hit' => false );
    }
    if ( $GLOBALS['router_boundary_author_stale_error'] ) {
        $wpdb->last_error = $GLOBALS['router_boundary_author_stale_error'];
    }
    return array(
        'items'        => $GLOBALS['router_boundary_author_items'],
        'query_failed' => false,
        'cache_hit'    => false,
    );
}
function free_library_get_public_catalogue_items_for_seo( $args = array() ) {
    $result = free_library_get_public_catalogue_items_for_seo_result( $args );
    return $result['items'];
}
function free_library_get_item_public_url( $item ) { return 'https://example.test/library/item/' . (string) ( is_array( $item ) ? $item['slug'] : $item->slug ) . '/'; }
function free_library_get_item_permalink( $slug ) { return 'https://example.test/library/item/' . (string) $slug . '/'; }
function free_library_get_catalogue_url() { return 'https://example.test/library/'; }
function free_library_get_author_permalink( $slug ) { return 'https://example.test/library/author/' . (string) $slug . '/'; }
function free_library_get_collection_permalink( $slug ) { return 'https://example.test/library/collection/' . (string) $slug . '/'; }
function free_library_item_public_detail_indexability_result( $item ) {
    unset( $item );
    $GLOBALS['router_boundary_indexability_calls']++;
    if ( $GLOBALS['router_boundary_indexability_error'] ) {
        return array( 'indexable' => false, 'query_failed' => true );
    }
    if ( is_array( $GLOBALS['router_boundary_indexability_result'] ) ) {
        return $GLOBALS['router_boundary_indexability_result'];
    }
    return array( 'indexable' => true, 'query_failed' => false );
}
function get_bloginfo( $show = '' ) { unset( $show ); return 'Boundary Library'; }
function get_site_icon_url( $size = 512 ) { unset( $size ); return ''; }
function wp_trim_words( $text, $num_words, $more = null ) { unset( $num_words, $more ); return (string) $text; }
function wp_strip_all_tags( $text ) { return strip_tags( (string) $text ); }
function strip_shortcodes( $text ) { return (string) $text; }
function wp_html_excerpt( $text, $count, $more = null ) { unset( $more ); return substr( (string) $text, 0, (int) $count ); }
function esc_attr( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ); }
function esc_url( $value ) { return (string) $value; }
function esc_url_raw( $value ) { return (string) $value; }
function wp_get_attachment_image_url( $id, $size ) {
	$GLOBALS['router_boundary_attachment_calls'][] = array( $id, $size );
	return '';
}
/**
 * Return a synthetic managed-image URL without filesystem or provider I/O.
 *
 * @param mixed $path Canonical fixture path.
 * @return string
 */
function free_library_get_local_file_url( $path ) {
	return 'https://example.test/media/' . $path;
}

/**
 * The synthetic managed paths have no native WordPress attachment.
 *
 * @param mixed $url Fixture image URL.
 * @return int
 */
function attachment_url_to_postid( $url ) {
	unset( $url );
	return 0;
}
function trailingslashit( $value ) { return rtrim( (string) $value, '/' ) . '/'; }
function home_url( $path = '' ) { return 'https://example.test/' . ltrim( (string) $path, '/' ); }
function __( $text, $domain = '' ) { unset( $domain ); return $text; }
final class WP_Error {}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
require_once __DIR__ . '/fixtures/contents-search-stand-in.php';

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


function router_boundary_assert( $condition, $label ) {
    if ( ! $condition ) {
        fwrite( STDERR, 'FAIL: ' . $label . "\n" );
        exit( 1 );
    }
    $GLOBALS['router_boundary_assertions']++;
}

function router_boundary_reset( $query_vars ) {
    global $wpdb;
    Free_Library_Router::reset_public_presentation_memo();
    $GLOBALS['router_boundary_query_vars'] = $query_vars;
    $GLOBALS['router_boundary_current_entity'] = null;
    $GLOBALS['router_boundary_statuses'] = array();
    $wpdb->last_error = '';
    $wpdb->route_rows = array();
    $wpdb->route_errors = array();
    $wpdb->prepare_calls = array();
    $wpdb->queries = array();
    $GLOBALS['router_boundary_author_error'] = '';
    $GLOBALS['router_boundary_author_stale_error'] = '';
    $GLOBALS['router_boundary_indexability_error'] = '';
    $GLOBALS['router_boundary_indexability_result'] = null;
    $GLOBALS['router_boundary_indexability_calls'] = 0;
    $GLOBALS['router_boundary_access_allowed'] = true;
    $GLOBALS['router_boundary_access_checks'] = 0;
    $GLOBALS['router_boundary_access_operations'] = array();
    $GLOBALS['router_boundary_access_tokens'] = array();
    $GLOBALS['router_boundary_principal_reads'] = 0;
    $GLOBALS['router_boundary_expect_policy_principal'] = false;
    unset( $_GET['share_token'] );
}

function router_boundary_run_route( $query_vars, $route, $row = null, $error = '', $author_error = '', $author_stale_error = '', $share_token = '', $access_allowed = null ) {
    global $wpdb;
    router_boundary_reset( $query_vars );
    $wpdb->route_rows[ $route ] = $row;
    $wpdb->route_errors[ $route ] = $error;
    $GLOBALS['router_boundary_author_error'] = $author_error;
    $GLOBALS['router_boundary_author_stale_error'] = $author_stale_error;
    if ( '' !== $share_token ) {
        $_GET['share_token'] = $share_token;
    }
    if ( null !== $access_allowed ) {
        $GLOBALS['router_boundary_access_allowed'] = (bool) $access_allowed;
    }
    $query = new Router_Boundary_Query();
    $GLOBALS['free_library_current_entity'] = null;
    Free_Library_Router::instance()->override_main_query_for_item( $query );
    $GLOBALS['router_boundary_current_entity'] = $GLOBALS['free_library_current_entity'] ?? null;
    return $query;
}

$GLOBALS['wpdb'] = new Router_Boundary_WPDB();
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-policy-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-membership-adapter.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-router.php';

$item = array( 'id' => 7, 'slug' => 'safe-item', 'title' => 'Safe item', 'status' => 'publish' );
$query = router_boundary_run_route(
    array( 'free_library_item_slug' => 'Safe Item' ),
    'item',
    $item
);
router_boundary_assert( ! $query->is_404 && array( 'type' => 'item', 'data' => $item ) === $GLOBALS['router_boundary_current_entity'], 'item-route-success-retains-the-exact-allowed-entity' );
router_boundary_assert( 0 === ( $GLOBALS['router_boundary_nocache'] ?? 0 ), 'ordinary-item-route-adds-no-no-cache-marking' );
$query = router_boundary_run_route(
    array( 'free_library_item_slug' => 'Safe Item' ),
    'item',
    $item,
    '',
    '',
    '',
    'synthetic-token'
);
router_boundary_assert( 1 === ( $GLOBALS['router_boundary_nocache'] ?? 0 ) && defined( 'DONOTCACHEPAGE' ) && true === DONOTCACHEPAGE, 'share-token-item-route-is-marked-not-cacheable' );
unset( $_GET['share_token'] );
router_boundary_assert( false !== strpos( $GLOBALS['wpdb']->prepare_calls[0]['query'], 'wp_free_library_items' ), 'item-route-uses-the-canonical-database-map-identifier' );
router_boundary_assert( array( 'safe-item' ) === $GLOBALS['wpdb']->prepare_calls[0]['args'], 'item-route-prepares-the-sanitized-slug' );
router_boundary_assert( false !== strpos( $GLOBALS['wpdb']->prepare_calls[0]['query'], 'slug = %s' ), 'item-route-keeps-a-typed-slug-placeholder' );

router_boundary_assert( 1 === $GLOBALS['router_boundary_access_checks'] && array( 'canonical' ) === $GLOBALS['router_boundary_access_operations'] && 1 === $GLOBALS['router_boundary_principal_reads'], 'item-route-uses-one canonical metadata-policy decision and principal read' );

$query = router_boundary_run_route(
    array( 'free_library_item_slug' => 'Opaque Item' ),
    'item',
    $item,
    '',
    '',
    '',
    'opaque-router-share-token',
    false
);
router_boundary_assert( ! $query->is_404 && array( 'type' => 'view', 'data' => array( 'view' => 'item' ) ) === $GLOBALS['router_boundary_current_entity'], 'denied-standalone-item-route-keeps-the-generic-shell' );
router_boundary_assert( 1 === $GLOBALS['router_boundary_access_checks'] && array( 'canonical' ) === $GLOBALS['router_boundary_access_operations'] && 1 === $GLOBALS['router_boundary_principal_reads'], 'denied-item-route-reaches-the-canonical policy once' );

foreach ( array( 'owned', 'ambiguous' ) as $projection_kind ) {
    $hidden_item = $item;
    $hidden_item['projection_kind'] = $projection_kind;
    $query = router_boundary_run_route(
        array( 'free_library_item_slug' => $projection_kind ),
        'item',
        $hidden_item,
        '',
        '',
        '',
        '',
        false
    );
    router_boundary_assert( ! $query->is_404 && array( 'type' => 'view', 'data' => array( 'view' => 'item', 'missing' => true ) ) === $GLOBALS['router_boundary_current_entity'], 'anonymous-' . $projection_kind . '-item-route-answers-like-an-unknown-address' );
    router_boundary_assert( 0 === $GLOBALS['router_boundary_access_checks'] && 0 === $GLOBALS['router_boundary_principal_reads'], 'anonymous-' . $projection_kind . '-item-route-fails-closed-before-standalone-membership' );
}

// A draft: only looked for when somebody is signed in, and an unknown address to whoever may not edit it.
// Everybody here passes the view policy, which judges visibility and not publication.
router_boundary_run_route( array( 'free_library_item_slug' => 'draft' ), 'item', null );
router_boundary_assert( false !== strpos( $GLOBALS['wpdb']->prepare_calls[0]['query'], "status = 'publish'" ), 'an-anonymous-visitor-only-finds-published-items' );
$GLOBALS['router_boundary_signed_in'] = true;
$missing = array( 'type' => 'view', 'data' => array( 'view' => 'item', 'missing' => true ) );
foreach ( array( 'draft', 'pending', 'private', '' ) as $status ) {
    $draft = array( 'status' => $status ) + $item;
    $GLOBALS['router_boundary_may_edit'] = false;
    router_boundary_run_route( array( 'free_library_item_slug' => 'draft' ), 'item', $draft, '', '', '', '', true );
    router_boundary_assert( $missing === $GLOBALS['router_boundary_current_entity'], 'an-unpublished-item-is-an-unknown-address-to-a-member-' . $status );
    $GLOBALS['router_boundary_may_edit'] = true;
    router_boundary_run_route( array( 'free_library_item_slug' => 'draft' ), 'item', $draft, '', '', '', '', true );
    router_boundary_assert( false === strpos( $GLOBALS['wpdb']->prepare_calls[0]['query'], 'status' ) && array( 'type' => 'item', 'data' => $draft ) === $GLOBALS['router_boundary_current_entity'], 'an-unpublished-item-has-a-page-for-whoever-may-edit-it-' . $status );
}
$GLOBALS['router_boundary_signed_in'] = false;

$query = router_boundary_run_route( array( 'free_library_item_slug' => 'missing' ), 'item', null );
router_boundary_assert( ! $query->is_404 && array( 'type' => 'view', 'data' => array( 'view' => 'item', 'missing' => true ) ) === $GLOBALS['router_boundary_current_entity'], 'missing-item-route-renders-the-library-not-found-view' );
router_boundary_assert( 0 === $GLOBALS['router_boundary_access_checks'] && 0 === $GLOBALS['router_boundary_principal_reads'], 'missing-item-route-does-not-call-policy' );
$query = router_boundary_run_route( array( 'free_library_item_slug' => 'broken' ), 'item', null, 'synthetic item failure' );
router_boundary_assert( $query->is_404 && null === $GLOBALS['router_boundary_current_entity'], 'item-database-failure-is-a-fail-closed-404' );
router_boundary_assert( false === strpos( serialize( $GLOBALS['router_boundary_current_entity'] ), 'synthetic item failure' ), 'item-database-failure-does-not-leak-error-details' );
router_boundary_assert( 0 === $GLOBALS['router_boundary_access_checks'] && 0 === $GLOBALS['router_boundary_principal_reads'], 'item-database-failure-does-not-call-policy' );

$GLOBALS['router_boundary_author_items'] = array( array( 'id' => 9 ) );
$query = router_boundary_run_route(
    array( 'free_library_author_slug' => 'Public Author' ),
    'author',
    array( 'id' => 9, 'slug' => 'public-author', 'name' => 'Public Author' )
);
router_boundary_assert( ! $query->is_404 && 'author' === $GLOBALS['router_boundary_current_entity']['type'], 'author-route-with-public-work-remains-available' );
router_boundary_assert( array( 'public-author' ) === $GLOBALS['wpdb']->prepare_calls[0]['args'], 'author-route-prepares-the-sanitized-slug' );
router_boundary_assert( false !== strpos( $GLOBALS['wpdb']->prepare_calls[0]['query'], 'wp_free_library_authors' ), 'author-route-uses-the-canonical-database-map-identifier' );
$query = router_boundary_run_route(
    array( 'free_library_author_slug' => 'stale-helper-state' ),
    'author',
    array( 'id' => 9, 'slug' => 'stale-helper-state', 'name' => 'Stale helper state' ),
    '',
    '',
    'stale ambient helper error'
);
router_boundary_assert( ! $query->is_404 && 'author' === $GLOBALS['router_boundary_current_entity']['type'], 'clean-author-result-ignores-stale-ambient-db-state' );
$GLOBALS['router_boundary_author_items'] = array();
$query = router_boundary_run_route(
    array( 'free_library_author_slug' => 'no-public-work' ),
    'author',
    array( 'id' => 10, 'slug' => 'no-public-work', 'name' => 'No public work' )
);
router_boundary_assert( $query->is_404 && null === $GLOBALS['router_boundary_current_entity'], 'author-without-public-work-is-a-clean-404-not-a-query-failure' );
$GLOBALS['contents_search_answer'] = true;
$query = router_boundary_run_route( array( 'free_library_author_slug' => 'named-in-contents' ), 'author', array( 'id' => 9, 'slug' => 'named-in-contents' ) );
router_boundary_assert( ! $query->is_404 && 'author' === ( $GLOBALS['router_boundary_current_entity']['type'] ?? '' ), 'author-named-only-in-contents-has-a-page' );
$GLOBALS['contents_search_answer'] = new WP_Error();
$query = router_boundary_run_route( array( 'free_library_author_slug' => 'unread' ), 'author', array( 'id' => 9, 'slug' => 'unread' ) );
router_boundary_assert( $query->is_404 && null === $GLOBALS['router_boundary_current_entity'], 'author-contents-read-failure-is-a-fail-closed-404' );
$GLOBALS['router_boundary_editor'] = true;
$query = router_boundary_run_route( array( 'free_library_author_slug' => 'unread' ), 'author', array( 'id' => 9, 'slug' => 'unread' ) );
router_boundary_assert( ! $query->is_404, 'an-editor-opens-an-author-whatever-the-contents-search-says' );
$GLOBALS['router_boundary_editor'] = false;
$GLOBALS['contents_search_answer'] = false;
$GLOBALS['router_boundary_author_items'] = array( array( 'id' => 9 ) );
$query = router_boundary_run_route( array( 'free_library_author_slug' => 'missing' ), 'author', null );
router_boundary_assert( $query->is_404 && null === $GLOBALS['router_boundary_current_entity'], 'missing-author-route-is-a-clean-404' );
$query = router_boundary_run_route( array( 'free_library_author_slug' => 'broken' ), 'author', null, 'synthetic author failure' );
router_boundary_assert( $query->is_404 && null === $GLOBALS['router_boundary_current_entity'], 'author-database-failure-is-a-fail-closed-404' );
$GLOBALS['router_boundary_author_items'] = array( array( 'id' => 9 ) );
$query = router_boundary_run_route(
    array( 'free_library_author_slug' => 'partial' ),
    'author',
    array( 'id' => 9, 'slug' => 'partial', 'name' => 'Partial' ),
    '',
    'synthetic author work failure'
);
router_boundary_assert( $query->is_404 && null === $GLOBALS['router_boundary_current_entity'], 'author-public-work-database-failure-is-a-fail-closed-404' );

$public_collection = array( 'id' => 41, 'slug' => 'public-collection', 'title' => 'Public', 'visibility' => 'public' );
$query = router_boundary_run_route( array( 'free_library_collection_slug' => 'Public Collection' ), 'collection', $public_collection );
router_boundary_assert( ! $query->is_404 && 'collection' === $GLOBALS['router_boundary_current_entity']['type'], 'public-collection-route-remains-available' );
router_boundary_assert( array( 'public-collection' ) === $GLOBALS['wpdb']->prepare_calls[0]['args'], 'collection-route-prepares-the-sanitized-slug' );
router_boundary_assert( false !== strpos( $GLOBALS['wpdb']->prepare_calls[0]['query'], 'wp_free_library_collections' ), 'collection-route-uses-the-canonical-database-map-identifier' );
$query = router_boundary_run_route( array( 'free_library_collection_slug' => 'missing' ), 'collection', null );
router_boundary_assert( $query->is_404 && null === $GLOBALS['router_boundary_current_entity'], 'missing-collection-route-is-a-clean-404' );
$query = router_boundary_run_route( array( 'free_library_collection_slug' => 'broken' ), 'collection', null, 'synthetic collection failure' );
router_boundary_assert( $query->is_404 && null === $GLOBALS['router_boundary_current_entity'], 'collection-database-failure-is-a-fail-closed-404' );
$private_collection = array( 'id' => 42, 'slug' => 'private', 'title' => 'Private', 'visibility' => 'private' );
$query = router_boundary_run_route( array( 'free_library_collection_slug' => 'private' ), 'collection', $private_collection );
router_boundary_assert( ! $query->is_404 && 'view' === $GLOBALS['router_boundary_current_entity']['type'], 'private-collection-route-preserves-the-generic-denied-shell' );

$GLOBALS['free_library_current_entity'] = array(
    'type' => 'item',
    'data' => array(
        'id' => 7,
        'slug' => 'safe-item',
        'title' => 'Safe item',
        'description' => 'A safe description',
        'status' => 'publish',
        'visibility' => 'public',
    ),
);
$GLOBALS['router_boundary_indexability_result'] = array( 'indexable' => true, 'query_failed' => false );
ob_start();
Free_Library_Router::instance()->add_item_meta_tags();
$metadata = ob_get_clean();
router_boundary_assert( false === strpos( $metadata, 'name="robots"' ), 'public-primary-indexability-keeps-the-fallback-crawlable' );
router_boundary_assert( false !== strpos( $metadata, 'https://example.test/library/item/safe-item/' ), 'public-primary-indexability-retains-the-current-public-url' );
router_boundary_assert( 1 === $GLOBALS['router_boundary_indexability_calls'], 'fallback-calls-the-indexability-wrapper-exactly-once-for-an-indexable-item' );
router_boundary_assert( 0 === $GLOBALS['router_boundary_access_checks'] && 0 === $GLOBALS['router_boundary_principal_reads'] && array() === $GLOBALS['router_boundary_access_operations'] && array() === $GLOBALS['router_boundary_access_tokens'], 'fallback-indexability-does-not-read-principal-or-credential-authorities' );

$GLOBALS['free_library_current_entity']['data']['access_level'] = 'members_only';
$GLOBALS['router_boundary_indexability_result'] = array( 'indexable' => false, 'query_failed' => false );
$GLOBALS['router_boundary_indexability_calls'] = 0;
ob_start();
Free_Library_Router::instance()->add_item_meta_tags();
$metadata = ob_get_clean();
router_boundary_assert( false !== strpos( $metadata, '<meta name="robots" content="noindex">' ), 'members-only-primary-indexability-emits-noindex' );
router_boundary_assert( false === strpos( $metadata, '<link rel="canonical"' ) && false === strpos( $metadata, 'og:url" content="https://example.test/library/item/safe-item/' ), 'noindex-suppresses-the-canonical-and-open-graph-url-in-the-neutral-printer' );
router_boundary_assert( 1 === $GLOBALS['router_boundary_indexability_calls'], 'fallback-calls-the-indexability-wrapper-once-for-a-members-only-denial' );

$GLOBALS['free_library_current_entity']['data']['access_level'] = 'public';
$GLOBALS['free_library_current_entity']['data']['projection_kind'] = 'ambiguous';
$GLOBALS['router_boundary_indexability_result'] = array( 'indexable' => false, 'query_failed' => false );
$GLOBALS['router_boundary_indexability_calls'] = 0;
ob_start();
Free_Library_Router::instance()->add_item_meta_tags();
$metadata = ob_get_clean();
router_boundary_assert( false !== strpos( $metadata, '<meta name="robots" content="noindex">' ), 'missing-or-ambiguous-primary-indexability-emits-noindex' );
router_boundary_assert( 1 === $GLOBALS['router_boundary_indexability_calls'], 'fallback-calls-the-indexability-wrapper-once-for-a-missing-or-ambiguous-primary' );

$GLOBALS['router_boundary_indexability_result'] = array( 'indexable' => false, 'query_failed' => true );
$GLOBALS['router_boundary_indexability_calls'] = 0;
ob_start();
Free_Library_Router::instance()->add_item_meta_tags();
$metadata = ob_get_clean();
router_boundary_assert( false !== strpos( $metadata, '<meta name="robots" content="noindex">' ), 'primary-indexability-query-failure-emits-noindex' );
router_boundary_assert( false === strpos( $metadata, 'og:url" content="https://example.test/library/item/safe-item/' ), 'primary-indexability-query-failure-clears-the-open-graph-url' );
router_boundary_assert( 1 === $GLOBALS['router_boundary_indexability_calls'], 'fallback-calls-the-indexability-wrapper-once-on-query-failure' );
router_boundary_assert( 0 === $GLOBALS['router_boundary_access_checks'] && 0 === $GLOBALS['router_boundary_principal_reads'] && array() === $GLOBALS['router_boundary_access_operations'] && array() === $GLOBALS['router_boundary_access_tokens'], 'query-failed-fallback-indexability-does-not-read-principal-or-credential-authorities' );

$GLOBALS['router_boundary_indexability_error'] = 'synthetic primary taxonomy failure';
$seo_document = Free_Library_Router::instance()->filter_seo_document( array( 'canonical' => 'https://example.test/stale/' ) );
router_boundary_assert( true === $seo_document['robots']['noindex'], 'theme-seo-taxonomy-failure-forces-noindex' );
router_boundary_assert( '' === $seo_document['canonical'], 'theme-seo-taxonomy-failure-clears-the-canonical' );
$GLOBALS['router_boundary_indexability_error'] = '';

$GLOBALS['free_library_current_entity']['data']['description'] = '';
$GLOBALS['free_library_current_entity']['data']['projection_kind'] = 'standalone';
$GLOBALS['router_boundary_indexability_result'] = array( 'indexable' => true, 'query_failed' => false );
$GLOBALS['router_boundary_presentation'] = null;
ob_start();
Free_Library_Router::instance()->add_item_meta_tags();
$legacy_empty_metadata = ob_get_clean();
router_boundary_assert( false !== strpos( $legacy_empty_metadata, 'og:description" content="Explore' ) && false === strpos( $legacy_empty_metadata, 'Research Shelf' ), 'missing-presentation-generic-metadata-uses-the-theme-description-fallback' );
$legacy_item_entity = $GLOBALS['free_library_current_entity'];
$GLOBALS['free_library_current_entity'] = array( 'type' => 'view', 'data' => array( 'view' => 'authors' ) );
ob_start();
Free_Library_Router::instance()->add_item_meta_tags();
$legacy_view_metadata = ob_get_clean();
router_boundary_assert( false !== strpos( $legacy_view_metadata, 'og:type" content="article"' ), 'missing-presentation-generic-view-retains-the-legacy-open-graph-type' );
$GLOBALS['free_library_current_entity'] = $legacy_item_entity;

// A denied or missing view shell prints no empty Open Graph or Twitter tags.
$GLOBALS['router_boundary_presentation'] = null;
Free_Library_Router::reset_public_presentation_memo();
$GLOBALS['free_library_current_entity'] = array( 'type' => 'view', 'data' => array( 'view' => 'item' ) );
ob_start();
Free_Library_Router::instance()->add_item_meta_tags();
$shell_metadata = ob_get_clean();
router_boundary_assert(
    false === strpos( $shell_metadata, 'og:title" content=""' )
    && false === strpos( $shell_metadata, 'og:description" content=""' )
    && false === strpos( $shell_metadata, 'twitter:title" content=""' )
    && false === strpos( $shell_metadata, 'twitter:description" content=""' ),
    'view-shell-metadata-omits-empty-open-graph-and-twitter-tags'
);
$GLOBALS['free_library_current_entity'] = $legacy_item_entity;

$GLOBALS['router_boundary_presentation'] = array(
    'catalogue_name' => 'Research Shelf',
    'catalogue_summary' => 'A configured public summary.',
);
Free_Library_Router::reset_public_presentation_memo();
$GLOBALS['router_boundary_presentation_reads'] = 0;
ob_start();
Free_Library_Router::instance()->add_item_meta_tags();
$configured_metadata = ob_get_clean();
Free_Library_Router::instance()->filter_seo_document( array() );
Free_Library_Router::instance()->filter_neutral_document_title( 'Fallback title' );
router_boundary_assert( 1 === $GLOBALS['router_boundary_presentation_reads'], 'one-request-reads-the-public-presentation-once' );
router_boundary_assert( false !== strpos( $configured_metadata, 'Explore “Safe item” in the Research Shelf.' ), 'configured-presentation-reaches-generic-theme-entity-description-fallback' );
router_boundary_assert( false !== strpos( $configured_metadata, 'og:site_name" content="Boundary Library"' ), 'configured-presentation-does-not-replace-the-generic-theme-site-name' );
$configured_seo_document = Free_Library_Router::instance()->filter_seo_document( array( 'canonical' => 'https://example.test/stale/' ) );
router_boundary_assert( 'Explore “Safe item” in the Research Shelf.' === $configured_seo_document['description'], 'configured-presentation-reaches-theme-owned-entity-description-fallback' );
$GLOBALS['router_boundary_presentation'] = null;

// Whoever is linked to an account shows what the account says, so an earlier text or photograph of the library goes nowhere.
$linked_author = array( 'id' => 9, 'author_type' => 'network', 'bio' => 'Earlier text', 'photo_path' => 'a.jpg', 'og_photo_path' => 'a.jpg', 'override_bio' => '0', 'override_photo' => '0' );
$own_entry     = array( 'author_type' => 'custom' ) + $linked_author;
$with_own_text = array( 'override_bio' => '1' ) + $linked_author;
router_boundary_assert( array( 'bio' => '', 'photo_path' => '', 'og_photo_path' => '' ) + $linked_author == Free_Library_Router::author_as_shown( $linked_author ), 'linked-author-metadata-leaves-out-what-the-page-does-not-show' );
router_boundary_assert( $own_entry === Free_Library_Router::author_as_shown( $own_entry ) && 'Earlier text' === Free_Library_Router::author_as_shown( $with_own_text )['bio'] && '' === Free_Library_Router::author_as_shown( $with_own_text )['photo_path'], 'an-entry-of-its-own-and-an-override-are-shown' );

// Both metadata paths ask search engines to leave a thin person's page alone.
$entity_before_authors = $GLOBALS['free_library_current_entity'];
$items_before_authors  = $GLOBALS['router_boundary_author_items'];
$GLOBALS['free_library_current_entity'] = array( 'type' => 'author', 'data' => array( 'id' => 9, 'slug' => 'named', 'name' => 'Named', 'bio' => '' ) );
$GLOBALS['router_boundary_author_items'] = array();
foreach ( array( 9 => false, 0 => true ) as $found => $thin ) {
	$GLOBALS['router_boundary_indexable_author'] = $found ? $found : null;
	ob_start();
	Free_Library_Router::instance()->add_item_meta_tags();
	$author_head = ob_get_clean();
	router_boundary_assert( $thin === ( false !== strpos( $author_head, 'content="noindex' ) ), 'plain-author-metadata-follows-the-thin-page-rule' );
	$author_document = Free_Library_Router::instance()->filter_seo_document( array() );
	router_boundary_assert( $thin === (bool) ( $author_document['robots']['noindex'] ?? false ), 'theme-author-metadata-follows-the-thin-page-rule' );
}
unset( $GLOBALS['router_boundary_indexable_author'] );
$GLOBALS['free_library_current_entity']  = $entity_before_authors;
$GLOBALS['router_boundary_author_items'] = $items_before_authors;

// Retired storage markers cannot override canonical managed image paths.
$image_preimage_entity = $GLOBALS['free_library_current_entity'];
foreach ( array( 'item', 'author' ) as $image_entity_type ) {
	$primary_field                               = 'item' === $image_entity_type ? 'thumbnail_path' : 'photo_path';
	$social_field                                = 'item' === $image_entity_type ? 'og_image_path' : 'og_photo_path';
	$retired_markers                             = 'item' === $image_entity_type
		? array(
			'thumbnail_id'        => 81,
			'og_thumbnail_id'     => 82,
			'thumbnail_gdrive_id' => 'retired-item-image',
		)
		: array(
			'photo_id'        => 83,
			'og_photo_id'     => 84,
			'photo_gdrive_id' => 'retired-author-image',
		);
	$image_data                                  = array_merge(
		array(
			'id'          => 21,
			'slug'        => 'image-fixture',
			'title'       => 'Image fixture',
			'name'        => 'Image fixture',
			'description' => '',
			'bio'         => '',
		),
		$retired_markers
	);
	$GLOBALS['free_library_current_entity']      = array(
		'type' => $image_entity_type,
		'data' => $image_data,
	);
	$GLOBALS['router_boundary_attachment_calls'] = array();
	$image_router                                = Free_Library_Router::instance();
	router_boundary_assert( null === $image_router->filter_dummy_post_metadata( null, -1, '_thumbnail_id', true ), $image_entity_type . '-retired-markers-do-not-create-synthetic-thumbnail-metadata' );
	router_boundary_assert( '' === $image_router->filter_dummy_post_thumbnail_html( '', -1, 0, 'medium', array() ), $image_entity_type . '-retired-markers-do-not-render-a-thumbnail' );
	router_boundary_assert( false === $image_router->filter_dummy_attachment_src( false, -1, 'large', false ), $image_entity_type . '-retired-markers-do-not-create-an-attachment-source' );
	$image_document = $image_router->filter_seo_document( array() );
	router_boundary_assert( empty( $image_document['image'] ), $image_entity_type . '-retired-markers-do-not-create-a-theme-social-image' );
	ob_start();
	$image_router->add_item_meta_tags();
	$image_metadata = ob_get_clean();
	router_boundary_assert( false === strpos( $image_metadata, 'og:image' ), $image_entity_type . '-retired-markers-do-not-create-a-fallback-social-image' );
	router_boundary_assert( array() === $GLOBALS['router_boundary_attachment_calls'], $image_entity_type . '-retired-markers-never-resolve-a-wordpress-attachment' );

	$GLOBALS['free_library_current_entity']['data'][ $primary_field ] = 'images/primary.jpg';
	$GLOBALS['free_library_current_entity']['data'][ $social_field ]  = 'images/social.jpg';
	router_boundary_assert( -1 === $image_router->filter_dummy_post_metadata( null, -1, '_thumbnail_id', true ), $image_entity_type . '-canonical-primary-path-retains-synthetic-thumbnail-metadata' );
	router_boundary_assert( false !== strpos( $image_router->filter_dummy_post_thumbnail_html( '', -1, 0, 'medium', array() ), 'https://example.test/media/images/primary.jpg' ), $image_entity_type . '-canonical-primary-path-renders-the-thumbnail' );
	router_boundary_assert( array( 'https://example.test/media/images/primary.jpg', 1200, 630, false ) === $image_router->filter_dummy_attachment_src( false, -1, 'large', false ), $image_entity_type . '-canonical-primary-path-retains-the-attachment-source-contract' );
	$image_document = $image_router->filter_seo_document( array() );
	router_boundary_assert( 'https://example.test/media/images/social.jpg' === $image_document['image']['url'], $image_entity_type . '-canonical-social-path-precedes-the-primary-path' );
	ob_start();
	$image_router->add_item_meta_tags();
	$image_metadata = ob_get_clean();
	router_boundary_assert( false !== strpos( $image_metadata, 'og:image" content="https://example.test/media/images/social.jpg' ), $image_entity_type . '-canonical-social-path-reaches-the-fallback-metadata' );
	router_boundary_assert( array() === $GLOBALS['router_boundary_attachment_calls'], $image_entity_type . '-canonical-paths-never-consult-retired-attachment-ids' );
}
$GLOBALS['free_library_current_entity'] = $image_preimage_entity;

$router_source      = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-router.php' );
$meta_method        = new ReflectionMethod( Free_Library_Router::class, 'add_item_meta_tags' );
$meta_method_source = implode( "\n", array_slice( explode( "\n", $router_source ), $meta_method->getStartLine() - 1, $meta_method->getEndLine() - $meta_method->getStartLine() + 1 ) );
router_boundary_assert( false === strpos( $meta_method_source, 'COUNT(*)' ) && false === strpos( $meta_method_source, 'term_relationships' ) && false === strpos( $meta_method_source, 'is_subsidiary' ), 'fallback-item-metadata-does-not-own-subsidiary-taxonomy-count-authority' );

// Catalogue and denied-shell metadata must describe the requested view.
function sanitize_key( $value ) { return strtolower( (string) $value ); }
function get_the_title( $id = 0 ) { unset( $id ); return 'Library'; }
function get_post_field( $field, $id = 0 ) { unset( $field, $id ); return ''; }
function add_query_arg( $key, $value, $url ) { return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . rawurlencode( (string) $key ) . '=' . rawurlencode( (string) $value ); }
function esc_html( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); }
function esc_html_e( $value, $domain = '' ) { unset( $domain ); echo esc_html( $value ); }
function esc_attr_e( $value, $domain = '' ) { unset( $domain ); echo esc_attr( $value ); }

// Structured article metadata follows the canonical journal field, including
// intentional emptiness, even if stale input still contains the retired alias.
$journal_previous_entity = $GLOBALS['free_library_current_entity'];
$journal_previous_state  = $GLOBALS['free_library_initial_state'] ?? null;
foreach ( array( 'Research <b>Journal</b>', '', null ) as $canonical_journal ) {
	$journal_data                           = array(
		'id'              => 7,
		'slug'            => 'safe-item',
		'title'           => 'A study',
		'description'     => 'An article.',
		'date_display'    => '2026',
		'container_title' => $canonical_journal,
		'article_journal' => 'Retired Journal',
		'terms'           => array( 'type' => array( array( 'slug' => 'article' ) ) ),
	);
	$GLOBALS['free_library_current_entity'] = array(
		'type' => 'item',
		'data' => $journal_data,
	);
	$GLOBALS['free_library_initial_state']  = $journal_data;
	$journal_document                       = Free_Library_Router::instance()->filter_seo_document( array() );
	$journal_articles                       = array_values(
		array_filter(
			$journal_document['schema'],
			static fn( $node ) => 'Article' === ( $node['@type'] ?? '' )
		)
	);
	router_boundary_assert( 1 === count( $journal_articles ), 'journal-schema-retains-the-article-identity' );
	if ( '' === (string) $canonical_journal ) {
		router_boundary_assert( ! isset( $journal_articles[0]['isPartOf'] ), 'journal-schema-does-not-resurrect-a-cleared-or-null-canonical-title' );
	} else {
		router_boundary_assert(
			array(
				'@type' => 'Periodical',
				'name'  => 'Research Journal',
			) === $journal_articles[0]['isPartOf'],
			'journal-schema-uses-the-canonical-title-as-plain-text'
		);
	}
}
$GLOBALS['free_library_current_entity'] = $journal_previous_entity;
$GLOBALS['free_library_initial_state']  = $journal_previous_state;

foreach ( array( '978-<b>ISBN</b>', '0', '', null ) as $canonical_isbn ) {
	$isbn_data                              = array(
		'id'           => 7,
		'slug'         => 'safe-item',
		'title'        => 'A book',
		'description'  => 'Catalogue metadata.',
		'identifier_1' => $canonical_isbn,
		'book_isbn'    => 'Retired ISBN',
		'terms'        => array( 'type' => array( array( 'slug' => 'book' ) ) ),
	);
	$GLOBALS['free_library_current_entity'] = array(
		'type' => 'item',
		'data' => $isbn_data,
	);
	$GLOBALS['free_library_initial_state']  = $isbn_data;
	$isbn_document                          = Free_Library_Router::instance()->filter_seo_document( array() );
	$isbn_entities                          = array_values(
		array_filter( $isbn_document['schema'], static fn( $node ) => 'Book' === ( $node['@type'] ?? '' ) )
	);
	router_boundary_assert( 1 === count( $isbn_entities ), 'isbn-schema-retains-book-identity' );
	router_boundary_assert( ( '' !== (string) $canonical_isbn ? wp_strip_all_tags( $canonical_isbn ) : null ) === ( $isbn_entities[0]['isbn'] ?? null ), 'isbn-schema-uses-only-the-canonical-primary-identifier-including-zero' );
}
$GLOBALS['free_library_current_entity'] = $journal_previous_entity;
$GLOBALS['free_library_initial_state']  = $journal_previous_state;

foreach ( array( '1234-<b>X</b>', '0', '', null ) as $canonical_issn ) {
	$issn_data                              = array(
		'id'              => 7,
		'slug'            => 'safe-item',
		'title'           => 'A periodical',
		'description'     => 'Catalogue metadata.',
		'identifier_1'    => $canonical_issn,
		'periodical_issn' => 'Retired ISSN',
		'terms'           => array( 'type' => array( array( 'slug' => 'periodical' ) ) ),
	);
	$GLOBALS['free_library_current_entity'] = array(
		'type' => 'item',
		'data' => $issn_data,
	);
	$GLOBALS['free_library_initial_state']  = $issn_data;
	$issn_document                          = Free_Library_Router::instance()->filter_seo_document( array() );
	$issn_entities                          = array_values(
		array_filter( $issn_document['schema'], static fn( $node ) => 'Periodical' === ( $node['@type'] ?? '' ) )
	);
	router_boundary_assert( 1 === count( $issn_entities ), 'issn-schema-retains-periodical-identity' );
	router_boundary_assert( ( '' !== (string) $canonical_issn ? wp_strip_all_tags( $canonical_issn ) : null ) === ( $issn_entities[0]['issn'] ?? null ), 'issn-schema-uses-only-the-canonical-primary-identifier-including-zero' );
}
$GLOBALS['free_library_current_entity'] = $journal_previous_entity;
$GLOBALS['free_library_initial_state']  = $journal_previous_state;

foreach ( array(
	'book'       => 'Book',
	'article'    => 'Article',
	'periodical' => 'Periodical',
) as $extent_slug => $extent_schema_type ) {
	foreach ( array( '240', '10-20', '', null ) as $canonical_extent ) {
		$extent_data                            = array(
			'id'               => 7,
			'slug'             => 'safe-item',
			'title'            => 'A publication',
			'description'      => 'Catalogue metadata.',
			'extent'           => $canonical_extent,
			'book_page_count'  => '999',
			'periodical_pages' => 'Retired pages',
			'terms'            => array( 'type' => array( array( 'slug' => $extent_slug ) ) ),
		);
		$GLOBALS['free_library_current_entity'] = array(
			'type' => 'item',
			'data' => $extent_data,
		);
		$GLOBALS['free_library_initial_state']  = $extent_data;
		$extent_document                        = Free_Library_Router::instance()->filter_seo_document( array() );
		$extent_entities                        = array_values(
			array_filter( $extent_document['schema'], static fn( $node ) => ( $node['@type'] ?? '' ) === $extent_schema_type )
		);
		router_boundary_assert( 1 === count( $extent_entities ), 'extent-schema-retains-the-catalogue-type' );
		$extent_entity = $extent_entities[0];
		if ( 'Book' === $extent_schema_type ) {
			router_boundary_assert( ! isset( $extent_entity['pagination'] ), 'book-schema-keeps-page-count-distinct-from-pagination' );
			router_boundary_assert( ( '240' === $canonical_extent ? 240 : null ) === ( $extent_entity['numberOfPages'] ?? null ), 'book-schema-uses-only-digit-canonical-extent' );
		} else {
			router_boundary_assert( ( '' !== (string) $canonical_extent ? $canonical_extent : null ) === ( $extent_entity['pagination'] ?? null ), 'article-and-periodical-pagination-uses-only-canonical-extent' );
		}
	}
}
foreach ( array(
	array( '2024-02-29', '2024-02-29' ),
	array( '2026-05-12T13:14:15Z', '2026-05-12T13:14:15Z' ),
	array( '2026-05-12T13:14:15.123+02:00', '2026-05-12T13:14:15.123+02:00' ),
	array( '1983', null ),
	array( '1983-05', null ),
	array( 'Spring 1983', null ),
	array( '2026-02-30', null ),
	array( '2026-05-12T24:00:00Z', null ),
	array( '2026-05-12 13:14:15', null ),
	array( '', null ),
	array( null, null ),
) as $publication_case ) {
	$publication_data                       = array(
		'id'                    => 7,
		'slug'                  => 'safe-item',
		'title'                 => 'Publication claim',
		'date_display'          => $publication_case[0],
		'book_publication_date' => '1991-01-02',
		'date_created'          => '1992-01-02',
		'date_start'            => '1993-01-02',
		'publisher'             => '',
		'book_publisher'        => 'Retired Publisher',
		'terms'                 => array( 'type' => array( array( 'slug' => 'book' ) ) ),
	);
	$GLOBALS['free_library_current_entity'] = array(
		'type' => 'item',
		'data' => $publication_data,
	);
	$GLOBALS['free_library_initial_state']  = $publication_data;
	$publication_document                   = Free_Library_Router::instance()->filter_seo_document( array() );
	$publication_entities                   = array_values( array_filter( $publication_document['schema'], static fn( $node ) => 'Book' === ( $node['@type'] ?? '' ) ) );
	router_boundary_assert( 1 === count( $publication_entities ), 'Canonical publication claims retain the book identity.' );
	$actual_publication_date = $publication_entities[0]['datePublished'] ?? null;
	router_boundary_assert( $publication_case[1] === $actual_publication_date, 'Schema preserves exact ISO precision or omits unsupported and absent publication dates.' );
	router_boundary_assert( ! isset( $publication_entities[0]['publisher'] ), 'Schema never resurrects a cleared canonical publisher from legacy storage.' );
}

$GLOBALS['free_library_current_entity'] = $journal_previous_entity;
$GLOBALS['free_library_initial_state']  = $journal_previous_state;

foreach ( array( 'item', 'collection', 'reader', 'manage', 'add-item', 'my-library', 'recommendations' ) as $shell_view ) {
    $GLOBALS['free_library_current_entity'] = array( 'type' => 'view', 'data' => array( 'view' => $shell_view ) );
    $document = Free_Library_Router::instance()->filter_seo_document( array( 'schema' => array( array( '@type' => 'WebPage' ) ) ) );
    router_boundary_assert( true === $document['robots']['noindex'] && '' === $document['canonical'] && array() === $document['schema'], 'non-public-shell-has-no-indexable-identity-' . $shell_view );
    ob_start();
    Free_Library_Router::instance()->add_item_meta_tags();
    $shell_metadata = ob_get_clean();
    router_boundary_assert( false !== strpos( $shell_metadata, 'noindex' ), 'generic-theme-shell-is-noindex-' . $shell_view );
}
$catalogue_filter = new ReflectionMethod( Free_Library_Router::class, 'filter_catalogue_seo_document' );
$GLOBALS['router_boundary_author_error'] = '';
$GLOBALS['router_boundary_author_items'] = array( array( 'id' => 21, 'slug' => 'page-three', 'title' => 'Page three item' ) );
$_GET = array( 'fl_page' => '3' );
$document = $catalogue_filter->invoke( Free_Library_Router::instance(), array(), 23 );
router_boundary_assert( 'https://example.test/library/?fl_page=3' === $document['canonical'], 'page-three-has-own-canonical' );
router_boundary_assert( false === $document['robots']['noindex'], 'unfiltered-page-three-remains-indexable' );
router_boundary_assert( 20 === $GLOBALS['router_boundary_last_seo_args']['offset'] && 10 === $GLOBALS['router_boundary_last_seo_args']['limit'], 'page-three-seo-uses-visible-ten-item-window' );
$list = array_values( array_filter( $document['schema'], static function ( $node ) { return 'ItemList' === $node['@type']; } ) )[0];
router_boundary_assert( 21 === $list['itemListElement'][0]['position'] && 'https://example.test/library/?fl_page=3#items' === $list['@id'], 'schema-has-absolute-position-and-valid-query-fragment' );
foreach ( array( array( 'q' => 'freedom' ), array( 'fl_page' => array( '3' ) ), array( 'fl_page' => '-2' ), array( 'fl_page' => '1000000000' ) ) as $query ) {
    $_GET = $query;
    $document = $catalogue_filter->invoke( Free_Library_Router::instance(), array(), 23 );
    router_boundary_assert( true === $document['robots']['noindex'], 'filtered-or-malformed-catalogue-is-noindex' );
}
$_GET = array( 'fl_page' => '3', 'view' => 'compact' );
router_boundary_assert( array( 'page' => 3, 'filtered' => false ) === Free_Library_Router::catalogue_request_context(), 'display-mode-does-not-change-indexable-page-content' );
$GLOBALS['router_boundary_author_items'] = array();
$document                                = $catalogue_filter->invoke( Free_Library_Router::instance(), array(), 23 );
router_boundary_assert( true === $document['robots']['noindex'], 'empty-out-of-range-page-is-noindex' );

require_once dirname( __DIR__ ) . '/free-library/includes/free-library-public-fallback.php';
$GLOBALS['router_boundary_author_items'] = array_fill( 0, 11, array( 'id' => 21, 'slug' => 'page-three', 'title' => 'Page three item', 'description' => 'Public description' ) );
$_GET                                    = array( 'fl_page' => '3' );
$fallback                                = free_library_public_fallback_data( 'catalogue', null );
router_boundary_assert( 10 === count( $fallback['entries'] ), 'noscript-page-selects-ten-items-not-next-page-probe' );
router_boundary_assert( 20 === $GLOBALS['router_boundary_last_seo_args']['offset'], 'noscript-page-uses-same-offset-as-canonical-schema' );
router_boundary_assert( 'https://example.test/library/?fl_page=2' === $fallback['previous_url'] && 'https://example.test/library/?fl_page=4' === $fallback['next_url'], 'noscript-pagination-retains-canonical-previous-next-links' );
$_GET     = array( 'q' => 'freedom' );
$fallback = free_library_public_fallback_data( 'catalogue', null );
router_boundary_assert( array() === $fallback['entries'], 'filtered-noscript-does-not-misrepresent-default-items-as-results' );
$_GET = array();

eval( 'function iarf_theme_get_seo_document() { return array(); }' );
ob_start();
Free_Library_Router::instance()->add_item_meta_tags();
$theme_metadata = ob_get_clean();
router_boundary_assert( '' === $theme_metadata, 'iarf-theme-seo-authority-suppresses-the-fallback-output' );

$item_branch_start  = strpos( $router_source, 'if ( $item_slug )' );
$item_branch_end = false === $item_branch_start ? false : strpos( $router_source, '} elseif ( $author_slug )', $item_branch_start );
$item_branch_source = false === $item_branch_end ? '' : substr( $router_source, $item_branch_start, $item_branch_end - $item_branch_start );
router_boundary_assert( 1 === preg_match_all( '/decide_item_metadata_view\s*\(/', $item_branch_source ), 'router-item-branch-consumes-metadata-policy-exactly-once' );
router_boundary_assert( false === strpos( $item_branch_source, 'free_library_can_user_access_item' ), 'router-item-branch-does-not-bypass-metadata-policy' );
router_boundary_assert( 0 === preg_match( '/\b(?:update_option|delete_option|wp_cache_(?:set|add|delete)|error_log)\s*\(/', $item_branch_source ), 'router-item-branch-has-no-write-cache-or-log-side-effect' );

echo 'Router SQL boundary regression tests passed (' . (int) $GLOBALS['router_boundary_assertions'] . " assertions).\n";
