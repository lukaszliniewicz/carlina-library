<?php
// phpcs:ignoreFile WordPress.Files.FileName.NotHyphenatedLowercase -- Standalone contract fixture path is fixed by the PHP contract runner.
/**
 * Public language-prefixed equivalents, router and SEO contract.
 *
 * @package FreeLibrary
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'FREE_LIBRARY_PREFIX', 'free_library' );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['pe_assertions'] = 0;
$GLOBALS['pe_options']    = array(
	'free_library_page_id'               => 23,
	'free_library_public_content_languages' => array( 'de', 'pl' ),
	'free_library_catalogue_visibility'  => 'public',
);
$GLOBALS['pe_feature']      = true;
$GLOBALS['pe_languages']    = array( 'en' => 'English', 'de' => 'Deutsch', 'pl' => 'Polski' );
$GLOBALS['pe_site_languages'] = null;
$GLOBALS['pe_indexability'] = array();
$GLOBALS['pe_public_urls']  = array();
$GLOBALS['pe_item_rows']    = array();
$GLOBALS['pe_items_by_slug'] = array();
$GLOBALS['pe_localizations'] = array();
$GLOBALS['free_library_current_entity']       = null;
$GLOBALS['free_library_initial_state'] = null;
$GLOBALS['pe_logged_in']    = false;
$GLOBALS['pe_404']          = false;
$GLOBALS['pe_query_vars']   = array();
$GLOBALS['pe_presentation'] = null;
$GLOBALS['pe_presentation_localised'] = array();
$GLOBALS['pe_actions']      = array();
$GLOBALS['pe_status_headers'] = array();
$GLOBALS['pe_redirects']    = array();
$GLOBALS['pe_removed_actions'] = array();
$GLOBALS['pe_rest_requests'] = array();
$GLOBALS['pe_rest_resolved'] = 'pl';
$GLOBALS['pe_rest_fallback'] = false;
$GLOBALS['pe_seo_items_result'] = null;
$GLOBALS['pe_object_cache']  = array();
$GLOBALS['pe_cache_sets']    = array();
$GLOBALS['pe_cache_version'] = '7';
$GLOBALS['pe_rewrite_rules'] = array();
$GLOBALS['pe_nocache']       = 0;
$GLOBALS['pe_public_cache']  = array();
$GLOBALS['pe_public_cache_on'] = false;
$GLOBALS['pe_list_reads']    = array();
$GLOBALS['pe_list_result']   = array( 'data' => array(), 'total' => 0, 'pages' => 1 );

class WP_Error {
	public function __construct( public string $code = '', public string $message = '', public array $data = array() ) {}
	public function get_error_code() {
		return $this->code;
	}
}
class WP_REST_Response {
	public function __construct( private mixed $data, private int $status = 200 ) {}
	public function get_data() {
		return $this->data;
	}
	public function header( $name, $value ) {
		unset( $name, $value );
	}
}
class WP_REST_Request implements ArrayAccess {
	public function __construct( private string $method, private string $route ) {}
	public function set_url_params( $params ) {
		unset( $params );
	}
	public function set_query_params( $params ) {
		$GLOBALS['pe_rest_requests'][] = $params;
	}
	public function get_query_params() {
		return $GLOBALS['pe_rest_requests'][ count( $GLOBALS['pe_rest_requests'] ) - 1 ] ?? array();
	}
	public function get_param( $key ) {
		return $this->get_query_params()[ $key ] ?? null;
	}
	public function get_params() {
		return $this->get_query_params();
	}
	public function get_url_params() {
		return array();
	}
	public function offsetExists( $offset ): bool {
		return array_key_exists( $offset, $this->get_query_params() );
	}
	public function offsetGet( $offset ): mixed {
		return $this->get_query_params()[ $offset ] ?? null;
	}
	public function offsetSet( $offset, $value ): void {
		unset( $offset, $value );
	}
	public function offsetUnset( $offset ): void {
		unset( $offset );
	}
}
class WP_REST_Controller {}
class WP_Sitemaps_Provider {
	public $name = '';
}
#[AllowDynamicProperties]
class WP_Post {
	public function __construct( $values ) {
		foreach ( (array) $values as $key => $value ) {
			$this->$key = $value;
		}
	}
}

final class Free_Library_Database {
	public static function instance() {
		return new self();
	}
	public function get_table_name( $name ) {
		return 'wp_free_library_' . $name;
	}
}
final class Free_Library_Transaction_State {
	public static function is_active( $database ) {
		unset( $database );
		return false;
	}
}
final class Free_Library_Public_Presentation {
	public static function public_projection() {
		return $GLOBALS['pe_presentation'];
	}
	public static function public_projection_for_language( $language ) {
		$projection = $GLOBALS['pe_presentation'];
		return is_array( $projection )
			? array_merge( $projection, $GLOBALS['pe_presentation_localised'][ $language ] ?? array(), array( 'display_language' => '' === $language ? 'en' : $language ) )
			: null;
	}
}
final class Free_Library_Catalogue_Site_Text {
	public static function request_language() {
		return Free_Library_Public_Equivalents::launched_language( (string) Free_Library_Router::instance()->content_language() );
	}
}
final class Free_Library_REST_API {
	public static function instance() {
		return new self();
	}
	public function get_namespace() {
		return 'free-library/v1';
	}
}
final class Free_Library_Item_Read_Service {
	public function get_item( $id, $share_token = '', $requested_language = '' ) {
		unset( $id, $share_token );
		// A closure stands in for the real language resolution where a test needs it.
		return $GLOBALS['pe_rest_item'] instanceof Closure ? ( $GLOBALS['pe_rest_item'] )( (string) $requested_language ) : $GLOBALS['pe_rest_item'];
	}
	public function get_item_root( $id, $share_token = '', $requested_language = '' ) {
		return $this->get_item( $id, $share_token, $requested_language );
	}
	public function get_items( $params ) {
		$GLOBALS['pe_list_reads'][] = $params;
		return $GLOBALS['pe_list_result'];
	}
}
final class Free_Library_REST_Items_Controller_Stub extends WP_REST_Controller {
	public function get_item( $request ) {
		unset( $request );
		return new WP_REST_Response( array( 'resolved_language' => $GLOBALS['pe_rest_resolved'], 'fallback_used' => $GLOBALS['pe_rest_fallback'] ) );
	}
}

#[AllowDynamicProperties]
class PE_Query {
	public $is_404 = false;
	public $vars   = array( 'page_id' => 23 );
	public function is_main_query() {
		return true;
	}
	public function get( $key ) {
		return $this->vars[ $key ] ?? '';
	}
	public function set_404() {
		$this->is_404 = true;
		$GLOBALS['pe_404'] = true;
	}
}

class PE_DB {
	public $last_error = '';
	public $prefix = 'wp_';
	public $fail_localizations = false;
	public $fail_items = false;
	public $count = 1;
	public $queries = 0;
	public $log = array();

	public function esc_like( $value ) {
		return addcslashes( (string) $value, '_%\\' );
	}
	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$index = 0;
		return (string) preg_replace_callback(
			'/%[idsf]/',
			static function ( $matches ) use ( $args, &$index ) {
				$value = $args[ $index++ ] ?? null;
				if ( '%i' === $matches[0] ) {
					return '`' . str_replace( '`', '``', (string) $value ) . '`';
				}
				if ( '%d' === $matches[0] ) {
					return (string) (int) $value;
				}
				return "'" . addslashes( (string) $value ) . "'";
			},
			(string) $query
		);
	}
	public function get_var( $query ) {
		++$this->queries;
		$this->last_error = '';
		$query = (string) $query;
		if ( false !== strpos( $query, 'SHOW TABLES LIKE' ) ) {
			return 'wp_free_library_item_localizations';
		}
		if ( false !== strpos( $query, 'COUNT(*)' ) ) {
			return $this->count;
		}
		if ( false !== strpos( $query, 'SELECT 1' ) ) {
			return 1;
		}
		return null;
	}
	public function get_row( $query ) {
		++$this->queries;
		$this->last_error = '';
		$query = (string) $query;
		if ( preg_match( "/WHERE slug = '([^']+)'/", $query, $matches ) ) {
			return $GLOBALS['pe_items_by_slug'][ $matches[1] ] ?? null;
		}
		return null;
	}
	public function get_results( $query ) {
		++$this->queries;
		$this->log[] = (string) $query;
		$this->last_error = '';
		$query = (string) $query;
		if ( false !== strpos( $query, 'SELECT item_id, language_code' ) ) {
			if ( $this->fail_localizations ) {
				$this->last_error = 'synthetic localization failure';
				return array();
			}
			$languages = array();
			if ( preg_match( '/language_code IN \(([^)]*)\)/', $query, $matches ) ) {
				preg_match_all( "/'([^']*)'/", $matches[1], $quoted );
				$languages = $quoted[1];
			}
			$rows = array();
			foreach ( $GLOBALS['pe_localizations'] as $row ) {
				if ( (int) $row['published_revision'] > 0
					&& '' !== trim( (string) $row['published_title'] )
					&& in_array( (string) $row['language_code'], $languages, true ) ) {
					$rows[] = array( 'item_id' => (int) $row['item_id'], 'language_code' => (string) $row['language_code'] );
				}
			}
			usort( $rows, static fn( $a, $b ) => $a['item_id'] <=> $b['item_id'] );
			return $rows;
		}
		if ( false !== strpos( $query, 'SELECT DISTINCT item_id' ) ) {
			if ( $this->fail_localizations ) {
				$this->last_error = 'synthetic localization failure';
				return array();
			}
			$languages = array();
			if ( preg_match( '/language_code IN \(([^)]*)\)/', $query, $matches ) ) {
				preg_match_all( "/'([^']*)'/", $matches[1], $quoted );
				$languages = $quoted[1];
			}
			$ids = array();
			foreach ( $GLOBALS['pe_localizations'] as $row ) {
				if ( (int) $row['published_revision'] > 0
					&& '' !== trim( (string) $row['published_title'] )
					&& in_array( (string) $row['language_code'], $languages, true ) ) {
					$ids[ (int) $row['item_id'] ] = (int) $row['item_id'];
				}
			}
			sort( $ids );
			return array_map( static fn( $item_id ) => array( 'item_id' => $item_id ), $ids );
		}
		if ( false !== strpos( $query, 'SELECT item_id FROM' ) && preg_match( "/language_code = '([^']*)'/", $query, $page_language ) ) {
			if ( $this->fail_localizations ) {
				$this->last_error = 'synthetic localization failure';
				return array();
			}
			$page_limit  = preg_match( '/LIMIT ([0-9]+) OFFSET ([0-9]+)/', $query, $page_bounds ) ? (int) $page_bounds[1] : 0;
			$page_offset = isset( $page_bounds[2] ) ? (int) $page_bounds[2] : 0;
			$page_ids    = array();
			foreach ( $GLOBALS['pe_localizations'] as $row ) {
				if ( (int) $row['published_revision'] > 0
					&& '' !== trim( (string) $row['published_title'] )
					&& (string) $row['language_code'] === $page_language[1] ) {
					$page_ids[ (int) $row['item_id'] ] = (int) $row['item_id'];
				}
			}
			sort( $page_ids );
			return array_map( static fn( $item_id ) => array( 'item_id' => $item_id ), array_slice( array_values( $page_ids ), $page_offset, $page_limit ) );
		}
		if ( false !== strpos( $query, 'item_localizations' ) ) {
			if ( $this->fail_localizations ) {
				$this->last_error = 'synthetic localization failure';
				return array();
			}
			$ids = array();
			if ( preg_match( '/item_id IN \(([0-9, ]+)\)/', $query, $matches ) ) {
				$ids = array_map( 'intval', explode( ',', $matches[1] ) );
			}
			$rows = array();
			foreach ( $GLOBALS['pe_localizations'] as $row ) {
				if ( (int) $row['published_revision'] > 0 && in_array( (int) $row['item_id'], $ids, true ) ) {
					$rows[] = $row;
				}
			}
			return $rows;
		}
		if ( false !== strpos( $query, 'FROM `wp_free_library_items`' ) || false !== strpos( $query, 'FROM wp_free_library_items' ) ) {
			if ( $this->fail_items ) {
				$this->last_error = 'synthetic item failure';
				return array();
			}
			if ( false !== strpos( $query, 'i.id, i.slug, i.date_modified' ) && false === strpos( $query, 'id IN (' ) ) {
				return array_values( $GLOBALS['pe_item_rows'] );
			}
			$ids = array();
			if ( preg_match( '/id IN \(([0-9, ]+)\)/', $query, $matches ) ) {
				$ids = array_map( 'intval', explode( ',', $matches[1] ) );
			}
			$rows = array();
			foreach ( $GLOBALS['pe_item_rows'] as $row ) {
				if ( in_array( (int) $row['id'], $ids, true ) ) {
					$rows[] = $row;
				}
			}
			return $rows;
		}
		return array();
	}
}
final class PE_Spec {
	public function is_valid() {
		return true;
	}
	public function item_sitemap_query( $limit, $offset = 0 ) {
		return array(
			'sql'    => 'SELECT i.id, i.slug, i.date_modified FROM wp_free_library_items i LIMIT %d OFFSET %d',
			'params' => array( $limit, $offset ),
		);
	}
	public function item_count_query() {
		return array( 'sql' => 'SELECT COUNT(*) FROM wp_free_library_items i', 'params' => array() );
	}
	public function author_count_query() {
		return array( 'sql' => 'SELECT COUNT(*) FROM wp_free_library_authors a', 'params' => array() );
	}
	public function allows_item_result( $row ) {
		unset( $row );
		return true;
	}
}
/** Nobody here has a limit. */
final class Free_Library_Account_Reach {
	public static function is_limited( int $user = 0 ): bool {
		return $user < 0;
	}
}
final class Free_Library_Policy_Service {
	public static function decide_item_metadata_view( $item, $share_token ) {
		$GLOBALS['pe_policy_tokens'][] = $share_token;
		return array( 'allowed' => $GLOBALS['pe_metadata_view'] ?? true );
	}
	public static function begin_anonymous_index_query( $args = array() ) {
		unset( $args );
		return new PE_Spec();
	}
}

function pe_assert( $condition, string $label ): void {
	if ( ! $condition ) {
		fwrite( STDERR, 'FAIL: ' . $label . "\n" );
		exit( 1 );
	}
	++$GLOBALS['pe_assertions'];
}
function __( $text, $domain = '' ) {
	unset( $domain );
	return $text;
}
function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}
function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
	unset( $hook, $callback, $priority, $accepted_args );
}
function add_filter( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
	unset( $hook, $callback, $priority, $accepted_args );
}
function remove_action( $hook, $callback, $priority = 10 ) {
	$GLOBALS['pe_removed_actions'][] = array( $hook, $callback, $priority );
}
function remove_filter( $hook, $callback, $priority = 10 ) {
	unset( $hook, $callback, $priority );
}
function apply_filters( $hook, $value ) {
	if ( 'iarf_public_content_languages' === $hook && null !== $GLOBALS['pe_site_languages'] ) {
		return $GLOBALS['pe_site_languages'];
	}
	return $value;
}
function get_option( $name, $default = false ) {
	return $GLOBALS['pe_options'][ $name ] ?? $default;
}
function update_option( $name, $value ) {
	$GLOBALS['pe_options'][ $name ] = $value;
	return true;
}
function add_option( $name, $value ) {
	$GLOBALS['pe_options'][ $name ] = $value;
	return true;
}
function get_bloginfo( $field = '' ) {
	unset( $field );
	return 'Test Site';
}
function home_url( $path = '' ) {
	return 'https://example.test/' . ltrim( (string) $path, '/' );
}
function get_permalink( $id = 0 ) {
	unset( $id );
	return 'https://example.test/library/';
}
function get_the_title( $id = 0 ) {
	unset( $id );
	return 'Catalogue';
}
function get_post_field( $field, $id = 0 ) {
	unset( $field, $id );
	return 'library';
}
function trailingslashit( $value ) {
	return rtrim( (string) $value, '/' ) . '/';
}
function untrailingslashit( $value ) {
	return rtrim( (string) $value, '/' );
}
function user_trailingslashit( $value ) {
	return trailingslashit( $value );
}
function wp_parse_url( $url, $component = -1 ) {
	return parse_url( (string) $url, $component );
}
function sanitize_text_field( $value ) {
	return trim( preg_replace( '/[\r\n\t ]+/', ' ', wp_strip_all_tags( (string) $value ) ) );
}
function sanitize_title( $value ) {
	return strtolower( preg_replace( '/[^a-z0-9\-]+/i', '-', (string) $value ) );
}
function sanitize_key( $value ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) );
}
function wp_strip_all_tags( $value, $remove_breaks = false ) {
	unset( $remove_breaks );
	return trim( strip_tags( (string) $value ) );
}
function wp_trim_words( $text, $words = 55, $more = '...' ) {
	$parts = preg_split( '/\s+/', trim( (string) $text ) );
	return implode( ' ', array_slice( (array) $parts, 0, $words ) ) . $more;
}
function esc_attr( $value ) {
	return htmlspecialchars( (string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
}
function esc_html( $value ) {
	return htmlspecialchars( (string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
}
function esc_url( $value ) {
	return (string) $value;
}
function esc_url_raw( $value ) {
	return (string) $value;
}
function absint( $value ) {
	return abs( (int) $value );
}
function wp_unslash( $value ) {
	return $value;
}
function wp_json_encode( $value ) {
	return json_encode( $value );
}
function mysql2date( $format, $date, $translate = true ) {
	unset( $translate );
	$time = strtotime( (string) $date );
	return false === $time ? '' : gmdate( $format, $time );
}
function current_time( $type ) {
	unset( $type );
	return '2026-11-14 12:00:00';
}
function status_header( $status ) {
	$GLOBALS['pe_status_headers'][] = (int) $status;
}
function is_admin() {
	return false;
}
function is_404() {
	return (bool) $GLOBALS['pe_404'];
}
function is_page( $id = 0 ) {
	return (int) $id === (int) ( $GLOBALS['pe_options']['free_library_page_id'] ?? 0 );
}
function is_user_logged_in() {
	return (bool) $GLOBALS['pe_logged_in'];
}
function get_current_user_id() {
	return $GLOBALS['pe_logged_in'] ? 7 : 0;
}
function current_user_can( $capability ) {
	unset( $capability );
	return false;
}
function get_query_var( $key ) {
	return $GLOBALS['pe_query_vars'][ $key ] ?? '';
}
function get_post( $id ) {
	unset( $id );
	return (object) array( 'post_type' => 'page', 'post_status' => 'publish' );
}
function get_page_uri( $id ) {
	unset( $id );
	return 'library';
}
function wp_cache_get( $key, $group = '', $force = false, &$found = null ) {
	unset( $force );
	$found = array_key_exists( $group . '|' . $key, $GLOBALS['pe_object_cache'] );
	return $found ? $GLOBALS['pe_object_cache'][ $group . '|' . $key ] : false;
}
function wp_cache_set( $key, $value, $group = '', $expire = 0 ) {
	$GLOBALS['pe_object_cache'][ $group . '|' . $key ] = $value;
	$GLOBALS['pe_cache_sets'][]                       = array( $key, $value, $group, $expire );
	return true;
}
function wp_list_pluck( $list, $field ) {
	return array_map( static fn( $row ) => is_array( $row ) ? ( $row[ $field ] ?? null ) : ( $row->$field ?? null ), (array) $list );
}
function nocache_headers() {
	++$GLOBALS['pe_nocache'];
}
function add_rewrite_rule( $regex, $query, $after = 'bottom' ) {
	$GLOBALS['pe_rewrite_rules'][] = array( $regex, $query, $after );
}
function free_library_get_public_cache_version() {
	return $GLOBALS['pe_cache_version'];
}
function free_library_public_cache_enabled() {
	return (bool) $GLOBALS['pe_public_cache_on'];
}
function free_library_public_items_cache_params_are_safe( $params ) {
	unset( $params );
	return true;
}
function free_library_public_cache_key( $prefix, $parts ) {
	return $prefix . ':' . md5( (string) wp_json_encode( $parts ) );
}
function free_library_public_cache_get( $key ) {
	return $GLOBALS['pe_public_cache'][ $key ] ?? false;
}
function free_library_public_cache_ttl() {
	return 600;
}
function free_library_public_offered_language_codes() {
	return array( 'en', 'pl', 'de' );
}
function free_library_public_known_term_slug( $taxonomy, $slug ) {
	return in_array( $taxonomy . ':' . $slug, array( 'type:book', 'type:article', 'content_category:ethics' ), true );
}
function free_library_public_cache_set( $key, $value, $ttl = null ) {
	$GLOBALS['pe_public_cache'][ $key ]     = $value;
	$GLOBALS['pe_public_cache_ttls'][ $key ] = $ttl;
}
function free_library_lms_public_cache_result_is_current( $cached ) {
	unset( $cached );
	return true;
}
function attachment_url_to_postid( $url ) {
	unset( $url );
	return 0;
}
function get_site_icon_url( $size = 512 ) {
	unset( $size );
	return '';
}
function add_query_arg( ...$arguments ) {
	// WordPress inserts the query values as given (build_query() does not
	// encode), so callers own the encoding. Both call forms are supported:
	// ( array $args, $url ) and ( $key, $value, $url ).
	if ( is_array( $arguments[0] ?? null ) ) {
		$args = $arguments[0];
		$url  = $arguments[1] ?? '';
	} else {
		$args = array( (string) ( $arguments[0] ?? '' ) => $arguments[1] ?? '' );
		$url  = $arguments[2] ?? '';
	}
	$separator = false === strpos( (string) $url, '?' ) ? '?' : '&';
	$pairs     = array();
	foreach ( $args as $key => $value ) {
		$pairs[] = (string) $key . '=' . (string) $value;
	}
	return (string) $url . ( $pairs ? $separator . implode( '&', $pairs ) : '' );
}
function map_deep( $value, $callback ) {
	if ( is_array( $value ) ) {
		return array_map( static fn( $item ) => map_deep( $item, $callback ), $value );
	}
	return is_callable( $callback ) ? $callback( $value ) : $value;
}
function rawurlencode_deep( $value ) {
	return map_deep( $value, 'rawurlencode' );
}
function wp_safe_redirect( $location, $status = 302 ) {
	$GLOBALS['pe_redirects'][] = array( $location, $status );
	return true;
}
function free_library_normalize_language_code( $input, $fallback = 'en' ) {
	if ( ! is_scalar( $input ) || '' === trim( (string) $input ) ) {
		return $fallback;
	}
	$raw = str_replace( '_', '-', trim( (string) $input ) );
	if ( ! preg_match( '/^[A-Za-z]{2,8}(?:-[A-Za-z0-9]{1,8})*$/', $raw ) ) {
		return $fallback;
	}
	return strtolower( (string) strtok( $raw, '-' ) ) . ( false !== strpos( $raw, '-' ) ? '-' . strtoupper( (string) substr( strstr( $raw, '-' ), 1 ) ) : '' );
}
function free_library_localization_feature_enabled() {
	return (bool) $GLOBALS['pe_feature'];
}
function free_library_get_languages() {
	return $GLOBALS['pe_languages'];
}
function free_library_get_catalogue_url() {
	return 'https://example.test/library/';
}
function free_library_get_item_permalink( $slug ) {
	return 'https://example.test/library/item/' . $slug . '/';
}
function free_library_get_author_permalink( $slug ) {
	return 'https://example.test/library/author/' . $slug . '/';
}
function free_library_get_collection_permalink( $slug ) {
	return 'https://example.test/library/collection/' . $slug . '/';
}
function free_library_get_item_public_url( $item ) {
	$id = is_array( $item ) ? (int) ( $item['id'] ?? 0 ) : (int) $item;
	if ( array_key_exists( $id, $GLOBALS['pe_public_urls'] ) ) {
		return $GLOBALS['pe_public_urls'][ $id ];
	}
	// The real helper classifies the item it is given. A row carries its LMS
	// markers; a public response has them stripped. This path keeps both
	// visible, so a decision made from the wrong shape is not hidden by an
	// ID-keyed expectation.
	if ( is_array( $item ) && null !== ( $item['extra_data'] ?? null ) ) {
		$projection = Free_Library_LMS_Projection_Classifier::classify( $item );
		if ( in_array( $projection['kind'], array( 'owned', 'ambiguous' ), true ) ) {
			return 'https://example.test/courses/' . $projection['course_id'] . '/';
		}
	}
	return is_array( $item ) && ! empty( $item['slug'] ) ? free_library_get_item_permalink( $item['slug'] ) : '';
}
function free_library_item_public_detail_indexability_result( $item ) {
	$id = is_array( $item ) ? (int) ( $item['id'] ?? 0 ) : (int) $item;
	return $GLOBALS['pe_indexability'][ $id ] ?? array( 'indexable' => true, 'query_failed' => false );
}
function wp_html_excerpt( $str, $count, $more = '' ) {
	return mb_substr( wp_strip_all_tags( (string) $str ), 0, (int) $count ) . (string) $more;
}
function strip_shortcodes( $content ) {
	return $content;
}
function free_library_get_request_share_token( $request ) {
	unset( $request );
	return '';
}
function free_library_get_public_catalogue_items_for_seo_result( $args = array() ) {
	unset( $args );
	if ( null !== $GLOBALS['pe_seo_items_result'] ) {
		return $GLOBALS['pe_seo_items_result'];
	}
	return array( 'items' => array(), 'query_failed' => false, 'cache_hit' => false );
}
function free_library_get_author_lms_courses( $author_id ) {
	unset( $author_id );
	return array();
}
function free_library_get_item_public_toc_state( $item ) {
	unset( $item );
	return null;
}
$GLOBALS['pe_view_seed_calls'] = array();
function free_library_get_public_authors_for_seo( $limit = 100 ) {
	$GLOBALS['pe_view_seed_calls'][] = array( 'authors', $limit );
	return array( array( 'slug' => 'unexpected-author-seed' ) );
}
function free_library_get_public_collections_for_seo( $limit = 100 ) {
	$GLOBALS['pe_view_seed_calls'][] = array( 'collections', $limit );
	return array();
}
final class Free_Library_REST_Authors_Controller {
	public function get_author( $request ) {
		unset( $request );
		$GLOBALS['pe_view_seed_calls'][] = array( 'author_controller' );
		return new WP_REST_Response( array( 'id' => 10, 'slug' => 'author-seed' ) );
	}
}
final class Free_Library_REST_Collections_Controller {
	public function get_collection_by_slug( $request ) {
		unset( $request );
		$GLOBALS['pe_view_seed_calls'][] = array( 'collection_controller' );
		return $GLOBALS['pe_collection_seed'] ?? new WP_REST_Response( array( 'items' => array(), 'display_mode' => 'items' ) );
	}
}
function free_library_is_lms_root_course_projection( $item ) {
	unset( $item );
	return false;
}

$root = dirname( __DIR__ );
$GLOBALS['wpdb'] = new PE_DB();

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

require_once $root . '/free-library/includes/core/class-free-library-lms-projection-classifier.php';
require_once $root . '/free-library/includes/equivalents-v1/class-public-equivalents-v1.php';
require_once $root . '/free-library/includes/class-free-library-public-equivalents.php';
require_once $root . '/free-library/includes/services/class-free-library-localization-service.php';
require_once $root . '/free-library/includes/core/class-free-library-router.php';
require_once $root . '/free-library/includes/class-free-library-sitemap-provider.php';

/**
 * Build one item row.
 *
 * @param int                  $id   Item ID.
 * @param string               $slug Slug.
 * @param string               $lang Source language.
 * @param array<string,mixed>|null $extra LMS markers.
 * @return array<string,mixed>
 */
function pe_item( int $id, string $slug, string $lang = 'en', ?array $extra = null ): array {
	return array(
		'id'            => $id,
		'parent_id'     => 0,
		'author_id'     => 1,
		'slug'          => $slug,
		'title'         => 'Item ' . $id,
		'description'   => 'Description ' . $id,
		'status'        => 'publish',
		'visibility'    => 'public',
		'access_level'  => 'public',
		'is_unlisted'   => 0,
		'language_code' => $lang,
		'lms_mode'      => null === $extra ? 0 : 1,
		'extra_data'    => null === $extra ? null : wp_json_encode( $extra ),
		'date_created'  => '2026-01-01 00:00:00',
		'date_modified' => '2026-01-02 00:00:00',
	);
}

/**
 * Build one published localization row.
 *
 * @param int    $item_id Item ID.
 * @param string $language Language.
 * @param string $title Title.
 * @return array<string,mixed>
 */
function pe_localization( int $item_id, string $language, string $title = 'Translated' ): array {
	return array(
		'id'                  => $item_id * 100 + ( ord( $language[0] ) % 90 ),
		'item_id'             => $item_id,
		'language_code'       => $language,
		'title'               => $title,
		'description'         => 'Translated description',
		'published_title'     => $title,
		'published_description' => 'Translated description',
		'published_source_hash' => 'hash',
		'published_revision'  => 2,
		'published_at'        => '2026-11-01 10:00:00',
		'content_revision'    => 2,
		'workflow_status'     => 'published',
		'is_stale'            => 0,
	);
}

/**
 * Reset the request-local equivalent memo.
 *
 * @return void
 */
function pe_reset(): void {
	Free_Library_Public_Equivalents::reset_launch_set();
}

/**
 * Simulate a request path for the current scenario.
 *
 * @param string $path Home-relative request path.
 * @return void
 */
function pe_request_uri( string $path ): void {
	$_SERVER['REQUEST_URI'] = '/' . ltrim( $path, '/' );
}

/**
 * Reset request state between scenarios.
 *
 * @return void
 */
function pe_reset_request(): void {
	pe_reset();
	Free_Library_Router::reset_public_presentation_memo();
	$router = Free_Library_Router::instance();
	foreach ( array( 'content_language' => null, 'item_text_language' => '', 'prefixed_item_redirect' => '' ) as $property => $value ) {
		$reflection = new ReflectionProperty( Free_Library_Router::class, $property );
		$reflection->setValue( $router, $value );
	}
	$GLOBALS['free_library_current_entity']        = null;
	$GLOBALS['free_library_initial_state'] = null;
	$GLOBALS['pe_logged_in']     = false;
	$GLOBALS['pe_404']           = false;
	$GLOBALS['pe_query_vars']    = array();
	$GLOBALS['pe_metadata_view'] = true;
	$GLOBALS['pe_policy_tokens'] = array();
	$GLOBALS['pe_rest_requests'] = array();
	$GLOBALS['pe_seo_items_result'] = null;
	$GLOBALS['wpdb']->last_error = '';
	$GLOBALS['pe_indexability']  = array();
	$GLOBALS['pe_public_urls']   = array();
	$GLOBALS['pe_object_cache']  = array();
	$GLOBALS['pe_cache_sets']    = array();
	$GLOBALS['pe_cache_version'] = '7';
	$GLOBALS['pe_rewrite_rules'] = array();
	$GLOBALS['pe_nocache']       = 0;
	$GLOBALS['pe_public_cache']  = array();
	$GLOBALS['pe_public_cache_on'] = false;
	$GLOBALS['pe_list_reads']    = array();
	$GLOBALS['pe_redirects']     = array();
	$GLOBALS['pe_status_headers'] = array();
	$GLOBALS['wpdb']->fail_localizations = false;
	$GLOBALS['wpdb']->log        = array();
	$_GET                        = array();
	$_SERVER['REQUEST_METHOD']   = 'GET';
	unset( $_SERVER['REQUEST_URI'] );
}

// Launch set: option, site filter, canonical order and the registry intersection.
pe_reset_request();
$GLOBALS['pe_options']['free_library_public_content_languages'] = array( 'pl', 'xx', 'pl-PL', 'de', 12 );
pe_assert( array( 'de', 'pl' ) === free_library_public_content_languages(), 'option-launch-set-is-normalized-in-canonical-order' );
pe_assert( 'de' === Free_Library_Public_Equivalents::launched_language( 'de_DE' ), 'a-launched-account-locale-resolves-its-primary-subtag' );
pe_assert( 'pl' === Free_Library_Public_Equivalents::launched_language( 'pl-PL' ), 'a-regional-variant-resolves-its-launched-primary-subtag' );
pe_assert( '' === Free_Library_Public_Equivalents::launched_language( 'en_US' ), 'english-is-never-a-launched-reader-language' );
pe_assert( '' === Free_Library_Public_Equivalents::launched_language( 'fr_FR' ), 'an-unlaunched-account-locale-resolves-nothing' );
pe_assert( '' === Free_Library_Public_Equivalents::launched_language( 'und' ), 'a-non-content-locale-resolves-nothing' );
pe_reset();
$GLOBALS['pe_site_languages'] = array( 'ja' );
$GLOBALS['pe_languages']['ja'] = '日本語';
pe_assert( array( 'ja' ) === free_library_public_content_languages(), 'site-filter-is-authoritative-over-the-option' );
pe_reset();
$GLOBALS['pe_site_languages'] = null;
unset( $GLOBALS['pe_languages']['ja'] );
$GLOBALS['pe_options']['free_library_public_content_languages'] = array( 'de', 'pl' );
$GLOBALS['pe_feature'] = false;
pe_assert( array() === free_library_public_content_languages(), 'feature-off-has-an-empty-launch-set' );
$GLOBALS['pe_feature'] = true;

// Every resolver condition removes the equivalent.
pe_reset_request();
$alpha = pe_item( 10, 'alpha' );
$GLOBALS['pe_item_rows']        = array( 10 => $alpha );
$GLOBALS['pe_items_by_slug']['alpha'] = $alpha;
$GLOBALS['pe_localizations']    = array( pe_localization( 10, 'pl' ), pe_localization( 10, 'de' ) );
$equivalents = Free_Library_Public_Equivalents::for_item( $alpha );
pe_assert( array( 'de', 'pl' ) === array_keys( $equivalents ), 'equivalent-languages-follow-launch-order' );
pe_assert( 'https://example.test/pl/library/item/alpha/' === $equivalents['pl'], 'equivalent-url-is-absolute-and-prefixed' );
pe_assert( 'https://example.test/library/item/alpha/' === Free_Library_Public_Equivalents::bare_url( $alpha ), 'bare-url-is-the-existing-public-item-url' );

pe_reset_request();
$GLOBALS['pe_localizations'] = array( pe_localization( 10, 'pl-PL' ) );
pe_assert( array() === Free_Library_Public_Equivalents::for_item( $alpha ), 'region-variant-row-does-not-produce-an-equivalent' );

pe_reset_request();
$GLOBALS['pe_localizations'] = array( pe_localization( 10, 'pl' ) );
$polish_source = pe_item( 10, 'alpha', 'pl' );
$GLOBALS['pe_item_rows'] = array( 10 => $polish_source );
$GLOBALS['pe_items_by_slug']['alpha'] = $polish_source;
pe_assert( array() === Free_Library_Public_Equivalents::for_item( $polish_source ), 'source-language-row-does-not-produce-an-equivalent' );

// An undetermined source language has no equivalent page to serve or list.
pe_reset_request();
$GLOBALS['pe_localizations'] = array( pe_localization( 10, 'pl' ) );
$undetermined                = pe_item( 10, 'alpha', 'und' );
$GLOBALS['pe_item_rows']     = array( 10 => $undetermined );
pe_assert( array() === Free_Library_Public_Equivalents::for_item( $undetermined ), 'und-is-not-a-source-language-for-an-equivalent' );
pe_assert( array() === Free_Library_Public_Equivalents::current_equivalents(), 'an-undetermined-source-is-never-listed' );
foreach ( array( array( '', 'empty' ), array( 'mul', 'mul' ), array( 'zxx', 'zxx' ) ) as $case ) {
	pe_reset();
	pe_assert( array() === Free_Library_Public_Equivalents::for_item( pe_item( 10, 'alpha', $case[0] ) ), 'an-' . $case[1] . '-source-language-has-no-equivalent' );
}

pe_reset_request();
$GLOBALS['pe_localizations'] = array( pe_localization( 10, 'pl' ) );
$owned = pe_item( 10, 'alpha', 'en', array( 'lms_course_id' => 12, 'lms_sync_mode' => 'owned', 'lms_entity_type' => 'course' ) );
pe_assert( array() === Free_Library_Public_Equivalents::for_item( $owned ), 'LMS-owned-item-has-no-equivalent' );

pe_reset_request();
$GLOBALS['pe_localizations'] = array( pe_localization( 10, 'pl' ) );
$GLOBALS['pe_indexability'][10] = array( 'indexable' => false, 'query_failed' => false );
pe_assert( array() === Free_Library_Public_Equivalents::for_item( $alpha ), 'unindexable-item-has-no-equivalent' );

pe_reset_request();
$GLOBALS['pe_localizations'] = array( pe_localization( 10, 'pl' ) );
$GLOBALS['pe_indexability'][10] = array( 'indexable' => false, 'query_failed' => true );
pe_assert( array() === Free_Library_Public_Equivalents::for_item( $alpha ), 'query-failed-indexability-has-no-equivalent' );

pe_reset_request();
$GLOBALS['pe_localizations'] = array( pe_localization( 10, 'pl' ) );
$GLOBALS['pe_public_urls'][10] = 'https://example.test/courses/12/';
pe_assert( array() === Free_Library_Public_Equivalents::for_item( $alpha ), 'non-Library-public-url-has-no-equivalent' );

pe_reset_request();
$GLOBALS['pe_localizations'] = array( pe_localization( 10, 'pl' ) );
$GLOBALS['wpdb']->fail_localizations = true;
pe_assert( array() === Free_Library_Public_Equivalents::for_item( $alpha ), 'database-error-is-no-equivalents' );
$GLOBALS['wpdb']->fail_localizations = false;

pe_reset_request();
$GLOBALS['pe_item_rows'] = array( 10 => $alpha );
$GLOBALS['pe_items_by_slug']['alpha'] = $alpha;
$GLOBALS['pe_localizations'] = array( pe_localization( 10, 'pl' ) );
$batch = Free_Library_Public_Equivalents::for_items( array( 10 ) );
pe_assert( array( 10 => array( 'pl' => 'https://example.test/pl/library/item/alpha/' ) ) === $batch, 'batch-form-returns-item-grouped-urls' );

pe_reset_request();
$GLOBALS['pe_feature'] = false;
pe_assert( array() === Free_Library_Public_Equivalents::for_item( $alpha ), 'feature-off-returns-no-equivalents' );
pe_assert( array() === Free_Library_Public_Equivalents::language_pages( $alpha ), 'feature-off-returns-no-language-pages' );
$GLOBALS['pe_feature'] = true;

// 2B. An item's pages under every launched prefix: the equivalent's gates,
// with no translation needed.
pe_reset_request();
$GLOBALS['pe_localizations'] = array();
pe_assert(
	array(
		'de' => 'https://example.test/de/library/item/alpha/',
		'pl' => 'https://example.test/pl/library/item/alpha/',
	) === Free_Library_Public_Equivalents::language_pages( $alpha ),
	'language-pages-cover-every-launched-language-without-a-translation'
);
$GLOBALS['pe_indexability'][10] = array( 'indexable' => false, 'query_failed' => false );
pe_assert( array() === Free_Library_Public_Equivalents::language_pages( $alpha ), 'an-unindexable-item-has-no-language-pages' );
pe_reset_request();
$GLOBALS['pe_public_urls'][10] = 'https://example.test/courses/12/';
pe_assert( array() === Free_Library_Public_Equivalents::language_pages( $alpha ), 'an-item-public-elsewhere-has-no-language-pages' );

// Router: route owner, prefixed request handling and legacy redirects.
pe_reset_request();
$GLOBALS['pe_localizations'] = array( pe_localization( 10, 'pl' ) );
$router = Free_Library_Router::instance();
$roots  = $router->filter_app_route_roots( array() );
pe_assert( array( array( 'owner' => 'free-library', 'path' => 'library', 'page_id' => 23 ) ) === $roots, 'route-owner-declares-the-catalogue-page' );

$query = new PE_Query();
$GLOBALS['pe_query_vars'] = array( 'free_library_item_slug' => 'alpha', 'free_library_content_language' => 'pl' );
pe_request_uri( '/pl/library/item/alpha/' );
$_GET['share_token'] = 'must-not-forward';
$router->override_main_query_for_item( $query );
pe_assert( false === $query->is_404, 'prefixed-existing-equivalent-is-served' );
pe_assert( 'pl' === $router->content_language(), 'prefixed-request-stores-its-language' );
pe_assert( array( '' ) === $GLOBALS['pe_policy_tokens'], 'prefixed-request-ignores-the-share-token' );

pe_reset_request();
$GLOBALS['pe_localizations'] = array( pe_localization( 10, 'pl' ) );
$query = new PE_Query();
$GLOBALS['pe_query_vars'] = array( 'free_library_item_slug' => 'alpha', 'free_library_content_language' => 'ja' );
pe_request_uri( '/ja/library/item/alpha/' );
$router->override_main_query_for_item( $query );
pe_assert( true === $query->is_404, 'language-outside-the-launch-set-is-a-404' );
pe_assert( null === $router->content_language(), 'a-prefixed-404-keeps-the-site-language' );
$GLOBALS['pe_404'] = true;
pe_assert( false === $router->filter_prefixed_redirect_canonical( 'https://example.test/library/' ), 'a-prefixed-404-is-never-a-guessed-redirect' );
pe_request_uri( '/library/item/alpha/' );
$GLOBALS['pe_query_vars'] = array( 'free_library_item_slug' => 'alpha' );
pe_assert( false === $router->filter_prefixed_redirect_canonical( 'https://example.test/library/' ), 'a-bare-library-entity-404-stays-at-its-address' );
$GLOBALS['pe_query_vars'] = array( 'free_library_author_slug' => 'nobody' );
pe_assert( false === $router->filter_prefixed_redirect_canonical( 'https://example.test/library/' ), 'a-bare-author-404-stays-at-its-address' );
pe_request_uri( '/some-other-page/' );
$GLOBALS['pe_query_vars'] = array();
pe_assert( 'https://example.test/library/' === $router->filter_prefixed_redirect_canonical( 'https://example.test/library/' ), 'another-404-keeps-core-redirects' );
$GLOBALS['pe_404'] = false;

// An unknown bare item address renders the Library's not-found view with a 404.
pe_reset_request();
$GLOBALS['pe_query_vars'] = array( 'free_library_item_slug' => 'no-such-item' );
pe_request_uri( '/library/item/no-such-item/' );
$query = new PE_Query();
$router->override_main_query_for_item( $query );
pe_assert( false === $query->is_404, 'an-unknown-item-renders-the-library-page' );
pe_assert( array( 'type' => 'view', 'data' => array( 'view' => 'item', 'missing' => true ) ) === $GLOBALS['free_library_current_entity'], 'an-unknown-item-is-the-missing-item-view' );
pe_assert( Free_Library_Router::is_missing_item_view(), 'the-missing-view-is-recognised' );
pe_assert( true === $router->filter_missing_item_status( false ) && array( 404 ) === $GLOBALS['pe_status_headers'] && 1 === $GLOBALS['pe_nocache'], 'the-missing-view-answers-404' );
$missing_document = $router->filter_seo_document(
	array(
		'site_name' => 'Example',
		'robots'    => array(
			'noindex'  => false,
			'nofollow' => false,
		),
		'schema'    => array(),
	)
);
pe_assert( 'Item not found' === $missing_document['title'] && true === $missing_document['robots']['noindex'] && '' === $missing_document['canonical'], 'the-missing-view-is-a-noindex-not-found-document' );
$GLOBALS['free_library_current_entity'] = array( 'type' => 'view', 'data' => array( 'view' => 'item' ) );
$GLOBALS['pe_status_headers']           = array();
pe_assert( false === $router->filter_missing_item_status( false ) && array() === $GLOBALS['pe_status_headers'], 'a-private-item-shell-keeps-its-status' );

pe_reset_request();
$GLOBALS['pe_query_vars'] = array( 'free_library_item_slug' => 'alpha', 'free_library_content_language' => 'pl' );
pe_request_uri( '/pl/library/item/alpha/' );
$GLOBALS['pe_logged_in']  = true;
$GLOBALS['pe_indexability'][10] = array( 'indexable' => false, 'query_failed' => false );
$query = new PE_Query();
$router->override_main_query_for_item( $query );
pe_assert( false === $query->is_404 && 'https://example.test/library/item/alpha/' === $router->unserved_prefixed_item_redirect(), 'an-unindexable-prefixed-item-goes-to-its-bare-address' );
pe_assert( null === $router->content_language() && null === $GLOBALS['free_library_current_entity'], 'an-unindexable-prefixed-item-serves-nothing-under-the-prefix' );

// 2B. An item without a translation in the prefix language is served there:
// the interface in the prefix language, the item's own text.
pe_reset_request();
$GLOBALS['pe_localizations'] = array( pe_localization( 10, 'de' ) );
$GLOBALS['pe_query_vars']    = array( 'free_library_item_slug' => 'alpha', 'free_library_content_language' => 'pl' );
pe_request_uri( '/pl/library/item/alpha/' );
$_GET['share_token'] = 'must-not-forward';
$query = new PE_Query();
$router->override_main_query_for_item( $query );
pe_assert( false === $query->is_404 && '' === $router->unserved_prefixed_item_redirect(), 'an-untranslated-public-item-is-served-under-the-prefix' );
pe_assert( 'pl' === $router->content_language() && 'en' === $router->item_text_language(), 'an-untranslated-prefixed-item-keeps-the-prefix-and-names-its-own-text-language' );
pe_assert( array( '' ) === $GLOBALS['pe_policy_tokens'], 'an-untranslated-prefixed-item-ignores-the-share-token' );
pe_assert( 'pl' === $router->filter_content_language( '' ), 'an-untranslated-prefixed-item-reports-the-prefix-to-the-theme' );

// An item catalogued with a regional tag names that full tag, which its read resolves to.
pe_reset_request();
$pe_alpha_before                      = $GLOBALS['pe_items_by_slug']['alpha'];
$GLOBALS['pe_items_by_slug']['alpha'] = array_merge( $pe_alpha_before, array( 'language_code' => 'en-gb' ) );
$GLOBALS['pe_localizations']          = array( pe_localization( 10, 'de' ) );
$GLOBALS['pe_query_vars']             = array( 'free_library_item_slug' => 'alpha', 'free_library_content_language' => 'pl' );
pe_request_uri( '/pl/library/item/alpha/' );
$router->override_main_query_for_item( new PE_Query() );
$GLOBALS['pe_items_by_slug']['alpha'] = $pe_alpha_before;
pe_assert( 'pl' === $router->content_language() && 'en-GB' === $router->item_text_language(), 'a-regional-item-names-its-full-text-language' );

pe_reset_request();
$GLOBALS['pe_localizations'] = array( pe_localization( 10, 'pl' ) );
$GLOBALS['pe_query_vars']    = array( 'free_library_item_slug' => 'alpha', 'free_library_content_language' => 'pl' );
pe_request_uri( '/pl/library/item/alpha/' );
$router->override_main_query_for_item( new PE_Query() );
pe_assert( 'pl' === $router->content_language() && '' === $router->item_text_language(), 'an-equivalent-shows-the-prefix-language-text' );

pe_reset_request();
$GLOBALS['pe_query_vars'] = array( 'free_library_item_slug' => 'no-such-item', 'free_library_content_language' => 'pl' );
pe_request_uri( '/pl/library/item/no-such-item/' );
parse_str( 'ref=a%26b&lang=pl', $_GET );
$query = new PE_Query();
$router->override_main_query_for_item( $query );
pe_assert( false === $query->is_404 && 'https://example.test/library/item/no-such-item/?ref=a%26b' === $router->unserved_prefixed_item_redirect(), 'an-unknown-prefixed-item-goes-to-the-bare-address-keeping-the-query-without-lang' );

pe_reset_request();
$GLOBALS['pe_query_vars'] = array( 'free_library_item_slug' => 'alpha', 'free_library_content_language' => 'pl' );
pe_request_uri( '/pl/library/item/alpha/' );
$pe_alpha_by_slug                     = $GLOBALS['pe_items_by_slug']['alpha'] ?? null;
$GLOBALS['pe_item_rows']              = array( 10 => $owned );
$GLOBALS['pe_items_by_slug']['alpha'] = $owned;
$query = new PE_Query();
$router->override_main_query_for_item( $query );
pe_assert( 'https://example.test/library/item/alpha/' === $router->unserved_prefixed_item_redirect() && null === $router->content_language(), 'an-lms-owned-prefixed-item-goes-to-its-bare-address' );
$GLOBALS['pe_items_by_slug']['alpha'] = $pe_alpha_by_slug;
$GLOBALS['pe_item_rows']              = array();

pe_reset_request();
$GLOBALS['pe_query_vars'] = array( 'free_library_item_slug' => 'alpha', 'free_library_content_language' => 'pl' );
pe_request_uri( '/p%6C/library/item/alpha/' );
$query = new PE_Query();
$router->override_main_query_for_item( $query );
pe_assert( false === $query->is_404 && '' === $router->unserved_prefixed_item_redirect() && null === $router->content_language(), 'a-decoded-prefixed-item-path-is-no-prefixed-request' );

// The prefix comes from the path only: a query variable cannot create one.
pe_reset_request();
$GLOBALS['pe_localizations'] = array( pe_localization( 10, 'pl' ) );
$GLOBALS['pe_item_rows']     = array( 10 => $alpha );
$GLOBALS['pe_query_vars']    = array( 'free_library_item_slug' => 'alpha', 'free_library_content_language' => 'pl' );
pe_request_uri( '/library/item/alpha/?free_library_content_language=' );
$query = new PE_Query();
$router->override_main_query_for_item( $query );
pe_assert( false === $query->is_404 && null === $router->content_language(), 'an-empty-query-override-cannot-prefix-a-bare-path' );

pe_reset_request();
$GLOBALS['pe_localizations'] = array( pe_localization( 10, 'pl' ), pe_localization( 10, 'de' ) );
$GLOBALS['pe_query_vars'] = array( 'free_library_item_slug' => 'alpha', 'free_library_content_language' => 'pl' );
pe_request_uri( '/de/library/item/alpha/' );
$query = new PE_Query();
$router->override_main_query_for_item( $query );
pe_assert( false === $query->is_404 && 'de' === $router->content_language(), 'a-mismatched-query-override-loses-to-the-path' );

pe_reset_request();
$GLOBALS['pe_localizations'] = array( pe_localization( 10, 'pl' ) );
$GLOBALS['pe_query_vars'] = array( 'free_library_item_slug' => 'alpha', 'free_library_content_language' => 'pl' );
pe_request_uri( '/library/item/alpha/' );
$query = new PE_Query();
$router->override_main_query_for_item( $query );
pe_assert( false === $query->is_404 && null === $router->content_language(), 'a-query-variable-on-a-bare-path-is-ignored' );

pe_reset_request();
$GLOBALS['pe_localizations'] = array( pe_localization( 10, 'pl' ) );
$GLOBALS['pe_query_vars'] = array( 'free_library_item_slug' => 'alpha', 'free_library_content_language' => 'pl' );
pe_request_uri( '/pl/libraryx/item/alpha/' );
$query = new PE_Query();
$router->override_main_query_for_item( $query );
pe_assert( null === $router->content_language(), 'the-catalogue-boundary-excludes-libraryx' );

pe_reset_request();
$GLOBALS['pe_localizations'] = array( pe_localization( 10, 'pl' ) );
$GLOBALS['free_library_current_entity'] = array( 'type' => 'item', 'data' => $alpha );
$_GET = array( 'lang' => 'pl', 'utm_source' => 'news' );
pe_assert(
	'https://example.test/pl/library/item/alpha/?utm_source=news' === $router->legacy_language_redirect_target(),
	'legacy-lang-redirects-to-the-equivalent-and-keeps-other-arguments'
);

pe_reset_request();
$GLOBALS['pe_localizations'] = array( pe_localization( 10, 'pl' ) );
$GLOBALS['free_library_current_entity'] = array( 'type' => 'item', 'data' => $alpha );
// Exactly what a browser sends: `ref=a%26b%3Dc&note=%2541&q=a+b&lang=pl`.
parse_str( 'ref=a%26b%3Dc&note=%2541&q=a+b&lang=pl', $_GET );
pe_assert(
	'https://example.test/pl/library/item/alpha/?ref=a%26b%3Dc&note=%2541&q=a%20b' === $router->legacy_language_redirect_target(),
	'legacy-lang-redirect-keeps-every-argument-exactly'
);

pe_reset_request();
$GLOBALS['free_library_current_entity'] = array( 'type' => 'item', 'data' => $alpha );
$_GET = array( 'lang' => 'en' );
pe_assert( 'https://example.test/library/item/alpha/' === $router->legacy_language_redirect_target(), 'legacy-source-language-redirects-to-the-bare-url' );

pe_reset_request();
$GLOBALS['free_library_current_entity'] = array( 'type' => 'item', 'data' => $alpha );
$_GET = array( 'lang' => 'pl' );
$_SERVER['REQUEST_METHOD'] = 'POST';
pe_assert( null === $router->legacy_language_redirect_target(), 'POST-is-not-redirected' );
$_SERVER['REQUEST_METHOD'] = 'GET';
$GLOBALS['pe_logged_in'] = true;
pe_assert( null === $router->legacy_language_redirect_target(), 'logged-in-request-is-not-redirected' );
$GLOBALS['pe_logged_in'] = false;
$_GET['share_token'] = 'token';
pe_assert( null === $router->legacy_language_redirect_target(), 'share-token-request-is-not-redirected' );
unset( $_GET['share_token'] );
$_GET['lang'] = 'fr';
pe_assert( null === $router->legacy_language_redirect_target(), 'non-launch-language-is-not-redirected' );

// Prefixed initial state passes the language explicitly and never a share token.
pe_reset_request();
require_once $root . '/free-library/includes/rest-api/class-free-library-rest-items-controller.php';
$content_language_property = new ReflectionProperty( Free_Library_Router::class, 'content_language' );
$content_language_property->setValue( $router, 'pl' );
$GLOBALS['free_library_current_entity'] = array( 'type' => 'item', 'data' => $alpha );
$GLOBALS['pe_rest_item'] = array(
	'id'                => 10,
	'slug'              => 'alpha',
	'title'             => 'Alfa',
	'description'       => 'Opis',
	'resolved_language' => 'pl',
	'fallback_used'     => false,
);
$_GET['share_token'] = 'never-forwarded';
$query = new PE_Query();
$router->setup_dummy_post( array( (object) array( 'ID' => 23 ) ), $query );
$initial_params = $GLOBALS['pe_rest_requests'][ count( $GLOBALS['pe_rest_requests'] ) - 1 ] ?? array();
pe_assert( 'pl' === ( $initial_params['lang'] ?? null ) && ! isset( $initial_params['share_token'] ), 'prefixed-initial-state-uses-the-prefixed-language-and-ignores-share-token' );
pe_assert( is_array( $GLOBALS['free_library_initial_state'] ) && 'pl' === ( $GLOBALS['free_library_initial_state']['resolved_language'] ?? null ), 'prefixed-initial-state-is-retained-with-its-resolved-language' );

pe_reset_request();
$content_language_property->setValue( $router, 'pl' );
$GLOBALS['free_library_current_entity'] = array( 'type' => 'item', 'data' => $alpha );
$GLOBALS['pe_rest_item'] = array( 'resolved_language' => 'en', 'fallback_used' => false );
$query = new PE_Query();
$router->setup_dummy_post( array( (object) array( 'ID' => 23 ) ), $query );
pe_assert( true === $query->is_404 && null === $GLOBALS['free_library_current_entity'], 'a-prefixed-initial-state-fallback-is-a-404' );

pe_reset_request();
$content_language_property->setValue( $router, 'pl' );
$GLOBALS['free_library_current_entity'] = array( 'type' => 'item', 'data' => $alpha );
$GLOBALS['pe_rest_item'] = array( 'resolved_language' => 'pl', 'fallback_used' => true );
$query = new PE_Query();
$router->setup_dummy_post( array( (object) array( 'ID' => 23 ) ), $query );
pe_assert( true === $query->is_404, 'a-prefixed-initial-state-fallback-flag-is-a-404' );

pe_reset_request();
$content_language_property->setValue( $router, 'pl' );
$GLOBALS['free_library_current_entity'] = array( 'type' => 'item', 'data' => $alpha );
$GLOBALS['pe_rest_item'] = new WP_Error( 'rest_forbidden', 'Synthetic read failure', array( 'status' => 403 ) );
$query = new PE_Query();
$router->setup_dummy_post( array( (object) array( 'ID' => 23 ) ), $query );
pe_assert( true === $query->is_404 && null === $GLOBALS['free_library_current_entity'], 'a-failed-prefixed-read-is-a-404-not-source-text' );
pe_assert( null === $router->content_language(), 'a-failed-prefixed-read-keeps-the-site-language' );

// 2B. An untranslated prefixed item reads the item's own text.
$item_text_property = new ReflectionProperty( Free_Library_Router::class, 'item_text_language' );
pe_reset_request();
$content_language_property->setValue( $router, 'pl' );
$item_text_property->setValue( $router, 'en' );
$GLOBALS['free_library_current_entity'] = array( 'type' => 'item', 'data' => $alpha );
$GLOBALS['pe_rest_item'] = array( 'id' => 10, 'slug' => 'alpha', 'title' => 'Alpha', 'resolved_language' => 'en', 'fallback_used' => false );
$query = new PE_Query();
$router->setup_dummy_post( array( (object) array( 'ID' => 23 ) ), $query );
$initial_params = $GLOBALS['pe_rest_requests'][ count( $GLOBALS['pe_rest_requests'] ) - 1 ] ?? array();
pe_assert( 'en' === ( $initial_params['lang'] ?? null ) && false === $query->is_404 && is_array( $GLOBALS['free_library_initial_state'] ), 'an-untranslated-prefixed-item-reads-its-own-text' );

// The read resolves as the localization service does (decorate_prepared_item): with no
// localization the resolved language is the source tag, and any other request is a fallback.
$pe_service_read = static function ( string $requested ): array {
	$source   = 'en-GB';
	$resolved = $source;
	return array( 'id' => 10, 'slug' => 'alpha', 'title' => 'Alpha', 'source_language' => $source, 'requested_language' => $requested, 'resolved_language' => $resolved, 'fallback_used' => $requested !== $resolved );
};
pe_reset_request();
$content_language_property->setValue( $router, 'pl' );
$item_text_property->setValue( $router, 'en-GB' );
$GLOBALS['free_library_current_entity'] = array( 'type' => 'item', 'data' => $alpha );
$GLOBALS['pe_rest_item']                = $pe_service_read;
$query                                  = new PE_Query();
$router->setup_dummy_post( array( (object) array( 'ID' => 23 ) ), $query );
$initial_params = $GLOBALS['pe_rest_requests'][ count( $GLOBALS['pe_rest_requests'] ) - 1 ] ?? array();
pe_assert( 'en-GB' === ( $initial_params['lang'] ?? null ) && false === $query->is_404 && is_array( $GLOBALS['free_library_initial_state'] ), 'a-regional-untranslated-item-is-read-in-its-full-tag' );
pe_assert( true === $pe_service_read( 'en' )['fallback_used'], 'asking-a-regional-item-for-its-primary-tag-would-be-a-fallback' );

pe_reset_request();
$content_language_property->setValue( $router, 'pl' );
$item_text_property->setValue( $router, 'en' );
$GLOBALS['free_library_current_entity'] = array( 'type' => 'item', 'data' => $alpha );
$GLOBALS['pe_rest_item'] = array( 'resolved_language' => 'pl', 'fallback_used' => false );
$query = new PE_Query();
$router->setup_dummy_post( array( (object) array( 'ID' => 23 ) ), $query );
pe_assert( true === $query->is_404 && null === $GLOBALS['free_library_current_entity'], 'an-untranslated-prefixed-read-in-another-language-is-a-404' );

// Router seeds are built only when the browser consumes them.
pe_reset_request();
$GLOBALS['pe_view_seed_calls']          = array();
$GLOBALS['free_library_current_entity'] = array( 'type' => 'view', 'data' => array( 'view' => 'authors', 'missing' => false ) );
$query                                  = new PE_Query();
$router->setup_dummy_post( array( (object) array( 'ID' => 23 ) ), $query );
pe_assert( null === $GLOBALS['free_library_initial_state'] && array() === $GLOBALS['pe_view_seed_calls'], 'authors-index-seed-is-never-built' );

pe_reset_request();
$GLOBALS['pe_view_seed_calls']          = array();
$GLOBALS['free_library_current_entity'] = array( 'type' => 'view', 'data' => array( 'view' => 'collections', 'missing' => false ) );
$query                                  = new PE_Query();
$router->setup_dummy_post( array( (object) array( 'ID' => 23 ) ), $query );
pe_assert( null === $GLOBALS['free_library_initial_state'] && array() === $GLOBALS['pe_view_seed_calls'], 'collections-index-seed-is-never-built' );

pe_reset_request();
$GLOBALS['pe_view_seed_calls']          = array();
$GLOBALS['free_library_current_entity'] = array( 'type' => 'author', 'data' => array( 'slug' => 'author-seed', 'name' => 'Author Seed', 'bio' => 'Synthetic biography', 'date_created' => '2026-01-01 00:00:00' ) );
$query                                  = new PE_Query();
$router->setup_dummy_post( array( (object) array( 'ID' => 23 ) ), $query );
pe_assert( null === $GLOBALS['free_library_initial_state'] && array() === $GLOBALS['pe_view_seed_calls'], 'author-page-seed-is-never-built-by-the-router' );

pe_reset_request();
$GLOBALS['pe_view_seed_calls']          = array();
$GLOBALS['free_library_current_entity'] = array( 'type' => 'collection', 'data' => array( 'slug' => 'collection-seed', 'title' => 'Collection Seed', 'author_id' => 7, 'date_created' => '2026-01-01 00:00:00' ) );
$GLOBALS['pe_collection_seed']          = new WP_REST_Response( array( 'items' => array( array( 'id' => 1 ) ), 'display_mode' => 'subcollections' ) );
$query                                  = new PE_Query();
$router->setup_dummy_post( array( (object) array( 'ID' => 23 ) ), $query );
pe_assert( null === $GLOBALS['free_library_initial_state'] && array( array( 'collection_controller' ) ) === $GLOBALS['pe_view_seed_calls'], 'subcollections-mode-collection-seed-is-not-built' );

pe_reset_request();
$GLOBALS['pe_view_seed_calls']          = array();
$GLOBALS['free_library_current_entity'] = array( 'type' => 'collection', 'data' => array( 'slug' => 'collection-seed', 'title' => 'Collection Seed', 'author_id' => 7, 'date_created' => '2026-01-01 00:00:00' ) );
$many_ids                               = range( 1, 101 );
$GLOBALS['pe_collection_seed']          = new WP_REST_Response( array( 'items' => array_map( static fn( $id ) => array( 'id' => $id ), $many_ids ), 'display_mode' => 'items' ) );
$query                                  = new PE_Query();
$router->setup_dummy_post( array( (object) array( 'ID' => 23 ) ), $query );
pe_assert( null === $GLOBALS['free_library_initial_state'] && array( array( 'collection_controller' ) ) === $GLOBALS['pe_view_seed_calls'], 'over-long-collection-seed-is-not-built' );

pe_reset_request();
$GLOBALS['pe_view_seed_calls']          = array();
$GLOBALS['free_library_current_entity'] = array( 'type' => 'collection', 'data' => array( 'slug' => 'collection-seed', 'title' => 'Collection Seed', 'author_id' => 7, 'date_created' => '2026-01-01 00:00:00' ) );
$GLOBALS['pe_collection_seed']          = new WP_REST_Response( array( 'items' => array(), 'display_mode' => 'items' ) );
$query                                  = new PE_Query();
$router->setup_dummy_post( array( (object) array( 'ID' => 23 ) ), $query );
pe_assert( is_array( $GLOBALS['free_library_initial_state'] ) && array() === $GLOBALS['free_library_initial_state']['items'] && array( array( 'collection_controller' ) ) === $GLOBALS['pe_view_seed_calls'], 'bounded-items-mode-collection-seed-is-retained' );

// Language list, document language and the integration filter.
pe_reset_request();
$GLOBALS['pe_localizations'] = array( pe_localization( 10, 'pl' ), pe_localization( 10, 'de' ) );
$GLOBALS['free_library_current_entity'] = array( 'type' => 'item', 'data' => $alpha );
$versions = $router->filter_theme_language_versions( array(), 23 );
pe_assert( array( 'en', 'de', 'pl' ) === array_column( $versions, 'hreflang' ), 'language-versions-list-source-then-equivalents' );
pe_assert( true === $versions[0]['current'] && false === $versions[2]['current'], 'language-versions-mark-the-current-bare-language' );
pe_assert( 'incoming' === $router->filter_content_language( 'incoming' ), 'content-language-returns-the-incoming-value-on-a-bare-page' );

// A bare item route reports the language its read resolved.
$GLOBALS['free_library_current_entity'] = array( 'type' => 'item', 'data' => $alpha );
$GLOBALS['free_library_initial_state']  = array( 'resolved_language' => 'pl', 'fallback_used' => false );
pe_assert( 'pl' === $router->filter_content_language( 'incoming' ), 'content-language-is-the-resolved-language-on-a-bare-item-route' );

$GLOBALS['free_library_initial_state'] = array( 'resolved_language' => '', 'fallback_used' => false );
pe_assert( 'incoming' === $router->filter_content_language( 'incoming' ), 'content-language-ignores-an-empty-resolved-language' );

$GLOBALS['free_library_initial_state'] = array( 'resolved_language' => 'pl pl', 'fallback_used' => false );
pe_assert( 'incoming' === $router->filter_content_language( 'incoming' ), 'content-language-ignores-a-malformed-resolved-language' );

$GLOBALS['free_library_initial_state'] = array( 'resolved_language' => '<x>', 'fallback_used' => false );
pe_assert( 'incoming' === $router->filter_content_language( 'incoming' ), 'content-language-ignores-a-tag-like-resolved-language' );
foreach ( array( 'und', 'mul', 'zxx', 'mis', 'und-Latn' ) as $pe_special ) {
	$GLOBALS['free_library_initial_state'] = array( 'resolved_language' => $pe_special, 'fallback_used' => false );
	pe_assert( 'incoming' === $router->filter_content_language( 'incoming' ), 'content-language-ignores-the-special-code-' . $pe_special );
}
$GLOBALS['free_library_initial_state'] = array( 'resolved_language' => 'pt-BR', 'fallback_used' => false );
pe_assert( 'pt-BR' === $router->filter_content_language( 'incoming' ), 'content-language-keeps-a-regional-resolved-language' );

$GLOBALS['free_library_current_entity'] = array( 'type' => 'author', 'data' => array( 'slug' => 'ada' ) );
$GLOBALS['free_library_initial_state']  = array( 'resolved_language' => 'pl' );
pe_assert( 'incoming' === $router->filter_content_language( 'incoming' ), 'content-language-ignores-a-bare-author-route' );

$GLOBALS['free_library_current_entity'] = array( 'type' => 'collection', 'data' => array( 'slug' => 'shelf' ) );
pe_assert( 'incoming' === $router->filter_content_language( 'incoming' ), 'content-language-ignores-a-bare-collection-route' );

$GLOBALS['free_library_current_entity'] = array( 'type' => 'item', 'data' => $alpha );
$GLOBALS['free_library_initial_state']  = null;
pe_assert( 'incoming' === $router->filter_content_language( 'incoming' ), 'content-language-is-the-incoming-value-without-initial-state' );

pe_reset_request();
$GLOBALS['pe_localizations'] = array( pe_localization( 10, 'pl' ) );
$GLOBALS['pe_query_vars'] = array( 'free_library_item_slug' => 'alpha', 'free_library_content_language' => 'pl' );
pe_request_uri( '/pl/library/item/alpha/' );
$router->override_main_query_for_item( new PE_Query() );
pe_assert( 'pl' === $router->filter_content_language( null ), 'content-language-is-the-prefixed-language' );$attributes = $router->filter_language_attributes( 'lang="en-US" class="no-js"', 'html' );
pe_assert( 'lang="pl-PL" class="no-js"' === $attributes, 'language-attributes-use-the-prefixed-html-language' );
$GLOBALS['free_library_initial_state'] = array( 'resolved_language' => 'pl', 'fallback_used' => false );
pe_assert( 'pl' === $router->filter_content_language( 'incoming' ), 'content-language-keeps-the-prefix-language-over-the-initial-state' );
$GLOBALS['free_library_initial_state'] = array( 'resolved_language' => 'de', 'fallback_used' => false );
pe_assert( 'pl' === $router->filter_content_language( 'incoming' ), 'content-language-prefers-the-prefixed-route-over-a-different-resolution' );
$GLOBALS['free_library_initial_state'] = array( 'resolved_language' => 'pl', 'fallback_used' => false );
$versions = $router->filter_theme_language_versions( array(), 23 );
pe_assert( true === $versions[1]['current'], 'language-versions-mark-the-prefixed-language-current' );

// The reader suggestion form's served item: exactly three string keys on a
// translated item page, null everywhere else, and another owner's item stands.
pe_reset_request();
$GLOBALS['pe_localizations'] = array( pe_localization( 10, 'pl' ) );
$content_language_property->setValue( $router, 'pl' );
$GLOBALS['free_library_current_entity'] = array( 'type' => 'item', 'data' => $alpha );
pe_assert(
	array( 'owner' => 'library', 'ref' => 'item.10', 'language' => 'pl' ) === $router->filter_theme_served_review_item( null ),
	'served-review-item-names-the-library-item-on-a-prefixed-translated-page'
);
$site_item = array( 'owner' => 'site', 'ref' => 'page.42', 'language' => 'pl' );
pe_assert( $site_item === $router->filter_theme_served_review_item( $site_item ), 'served-review-item-never-overwrites-another-owners-item' );
$item_text_property->setValue( $router, 'en' );
pe_assert( null === $router->filter_theme_served_review_item( null ), 'served-review-item-is-null-where-the-prefixed-page-shows-the-items-own-text' );

pe_reset_request();
$GLOBALS['pe_localizations'] = array( pe_localization( 10, 'pl' ) );
$GLOBALS['free_library_current_entity'] = array( 'type' => 'item', 'data' => $alpha );
$GLOBALS['free_library_initial_state'] = array( 'resolved_language' => 'pl', 'fallback_used' => false );
pe_assert(
	array( 'owner' => 'library', 'ref' => 'item.10', 'language' => 'pl' ) === $router->filter_theme_served_review_item( null ),
	'served-review-item-names-the-library-item-on-a-bare-translated-page'
);
$GLOBALS['free_library_initial_state'] = array( 'resolved_language' => 'en', 'fallback_used' => false );
pe_assert( null === $router->filter_theme_served_review_item( null ), 'served-review-item-is-null-on-the-english-page' );
$GLOBALS['free_library_initial_state'] = array( 'resolved_language' => 'pl', 'fallback_used' => true );
pe_assert( null === $router->filter_theme_served_review_item( null ), 'served-review-item-is-null-on-a-fallback-read' );

pe_reset_request();
$GLOBALS['pe_localizations'] = array( pe_localization( 10, 'de' ) );
$content_language_property->setValue( $router, 'pl' );
$GLOBALS['free_library_current_entity'] = array( 'type' => 'item', 'data' => $alpha );
pe_assert( null === $router->filter_theme_served_review_item( null ), 'served-review-item-is-null-where-no-translation-is-live-in-the-served-language' );
$GLOBALS['free_library_current_entity'] = array( 'type' => 'author', 'data' => array( 'slug' => 'ada' ) );
pe_assert( null === $router->filter_theme_served_review_item( null ), 'served-review-item-is-null-off-an-item-page' );

pe_reset_request();
$GLOBALS['pe_localizations'] = array( pe_localization( 42, 'pl' ) );
$pe_owned_item = pe_item( 42, 'owned-course', 'en', array( 'lms_course_id' => 12, 'lms_sync_mode' => 'owned', 'lms_entity_type' => 'course' ) );
$GLOBALS['free_library_current_entity'] = array( 'type' => 'item', 'data' => $pe_owned_item );
$GLOBALS['free_library_initial_state'] = array( 'resolved_language' => 'pl', 'fallback_used' => false );
pe_assert( null === $router->filter_theme_served_review_item( null ), 'served-review-item-is-null-for-an-owned-course-item-on-a-bare-translated-page' );
pe_reset_request();
$GLOBALS['pe_localizations'] = array( pe_localization( 42, 'pl' ) );
$content_language_property->setValue( $router, 'pl' );
$GLOBALS['free_library_current_entity'] = array( 'type' => 'item', 'data' => $pe_owned_item );
pe_assert( null === $router->filter_theme_served_review_item( null ), 'served-review-item-is-null-for-an-owned-course-item-on-a-prefixed-page' );

pe_reset_request();
$GLOBALS['pe_localizations'] = array( pe_localization( 10, 'pl' ) );
$GLOBALS['pe_items_by_slug']['alpha'] = $alpha;
pe_assert(
	'https://example.test/pl/library/item/alpha/#section' === $router->filter_app_equivalent_url( null, 'https://example.test/library/item/alpha/#section', 'pl' ),
	'integration-filter-returns-the-equivalent-and-keeps-the-fragment'
);
pe_assert( null === $router->filter_app_equivalent_url( null, 'https://example.test/library/item/alpha/', 'fr' ), 'integration-filter-leaves-an-unknown-language-unchanged' );
pe_assert( 'existing' === $router->filter_app_equivalent_url( 'existing', 'https://example.test/library/item/alpha/', 'pl' ), 'integration-filter-never-overwrites-an-existing-value' );

// SEO document: bare, fallback and prefixed forms.
pe_reset_request();
$GLOBALS['pe_localizations'] = array( pe_localization( 10, 'pl' ), pe_localization( 10, 'de' ) );
$GLOBALS['free_library_current_entity'] = array( 'type' => 'item', 'data' => $alpha );
$GLOBALS['free_library_initial_state'] = array(
	'title'             => 'Alpha',
	'description'       => 'Alpha description',
	'source_language'   => 'en',
	'resolved_language' => 'en',
	'fallback_used'     => false,
	'resource_languages' => array( 'en', 'pl' ),
);
$document = $router->filter_seo_document( array( 'robots' => array( 'noindex' => false, 'nofollow' => false ), 'schema' => array() ) );
pe_assert( 'https://example.test/library/item/alpha/' === $document['canonical'], 'bare-canonical-is-the-bare-url' );
pe_assert( array( 'en', 'de', 'pl', 'x-default' ) === array_keys( $document['alternates'] ), 'alternates-order-source-equivalents-x-default' );
pe_assert( 'https://example.test/library/item/alpha/' === $document['alternates']['x-default'], 'x-default-is-the-bare-url' );
pe_assert( false === $document['robots']['noindex'], 'indexable-bare-page-is-indexable' );
pe_assert( 'en_GB' === $document['og_locale'], 'bare-og-locale-is-the-source-locale' );
$webpage = null;
$work    = null;
foreach ( $document['schema'] as $node ) {
	if ( 'WebPage' === ( $node['@type'] ?? '' ) ) {
		$webpage = $node;
	}
	if ( isset( $node['@type'] ) && ! in_array( $node['@type'], array( 'WebPage', 'BreadcrumbList' ), true ) ) {
		$work = $node;
	}
}
pe_assert( 'en' === $webpage['inLanguage'], 'webpage-inLanguage-is-the-page-text-language' );
pe_assert( array( 'en', 'pl' ) === $work['inLanguage'], 'creative-work-inLanguage-is-the-resource-language-projection' );
pe_assert( false === strpos( wp_json_encode( $document ), '?lang=' ), 'seo-document-prints-no-lang-query-urls' );

pe_reset_request();
$GLOBALS['pe_localizations'] = array( pe_localization( 10, 'pl' ) );
$GLOBALS['free_library_current_entity'] = array( 'type' => 'item', 'data' => $alpha );
$GLOBALS['free_library_initial_state'] = array( 'title' => 'Alpha', 'description' => 'Alpha description', 'source_language' => 'en', 'resolved_language' => 'en', 'fallback_used' => false );
$_GET = array( 'lang' => 'pl' );
$document = $router->filter_seo_document( array() );
pe_assert( true === $document['robots']['noindex'], 'non-source-lang-bare-page-is-noindex' );
pe_assert( 'https://example.test/library/item/alpha/' === $document['canonical'], 'non-source-lang-bare-canonical-stays-bare' );

pe_reset_request();
$GLOBALS['pe_localizations'] = array( pe_localization( 10, 'pl' ), pe_localization( 10, 'de' ) );
$GLOBALS['pe_query_vars'] = array( 'free_library_item_slug' => 'alpha', 'free_library_content_language' => 'pl' );
pe_request_uri( '/pl/library/item/alpha/' );
$router->override_main_query_for_item( new PE_Query() );
$GLOBALS['free_library_current_entity'] = array( 'type' => 'item', 'data' => $alpha );
$GLOBALS['free_library_initial_state'] = array( 'title' => 'Alfa', 'description' => 'Opis', 'source_language' => 'en', 'resolved_language' => 'pl', 'fallback_used' => false );
$document = $router->filter_seo_document( array() );
pe_assert( 'https://example.test/pl/library/item/alpha/' === $document['canonical'], 'prefixed-canonical-is-the-equivalent' );
pe_assert( 'pl_PL' === $document['og_locale'], 'prefixed-og-locale-is-the-page-locale' );
pe_assert( array( 'en_GB', 'de_DE' ) === $document['og_locale_alternates'], 'prefixed-og-locale-alternates-are-source-and-other-equivalents' );
pe_assert( 'Alfa' === $document['title'] && 'Alfa – Test Site' === $document['document_title'], 'prefixed-title-comes-from-the-localized-initial-state' );

// 2B. The same item under a prefix it has no translation in.
pe_reset_request();
$GLOBALS['pe_localizations'] = array( pe_localization( 10, 'de' ) );
$GLOBALS['pe_query_vars']    = array( 'free_library_item_slug' => 'alpha', 'free_library_content_language' => 'pl' );
pe_request_uri( '/pl/library/item/alpha/' );
$router->override_main_query_for_item( new PE_Query() );
$GLOBALS['free_library_current_entity'] = array( 'type' => 'item', 'data' => $alpha );
$GLOBALS['free_library_initial_state']  = array( 'title' => 'Alpha', 'description' => 'Alpha description', 'source_language' => 'en', 'resolved_language' => 'en', 'fallback_used' => false );
$document = $router->filter_seo_document( array( 'robots' => array( 'noindex' => false, 'nofollow' => false ), 'schema' => array() ) );
pe_assert( true === $document['robots']['noindex'], 'an-untranslated-prefixed-item-is-noindex' );
pe_assert( 'https://example.test/library/item/alpha/' === $document['canonical'], 'an-untranslated-prefixed-item-names-the-bare-url-as-canonical' );
pe_assert( array( 'en', 'de', 'x-default' ) === array_keys( $document['alternates'] ), 'an-untranslated-prefixed-item-lists-only-real-translations' );
pe_assert( 'en_GB' === $document['og_locale'], 'an-untranslated-prefixed-item-names-its-own-locale' );
$webpage = null;
foreach ( $document['schema'] as $node ) {
	if ( 'WebPage' === ( $node['@type'] ?? '' ) ) {
		$webpage = $node;
	}
}
pe_assert( 'en' === ( $webpage['inLanguage'] ?? null ), 'an-untranslated-prefixed-item-text-language-is-its-own' );

pe_reset_request();
$GLOBALS['pe_localizations'] = array();
$GLOBALS['free_library_current_entity'] = array( 'type' => 'item', 'data' => $alpha );
$GLOBALS['free_library_initial_state'] = array( 'title' => 'Alpha', 'description' => 'Alpha description' );
$document = $router->filter_seo_document( array( 'alternates' => array( 'en' => 'https://example.test/stale/' ) ) );
pe_assert( ! isset( $document['alternates'] ), 'no-equivalent-means-no-alternates' );

pe_reset_request();
$owned = pe_item( 11, 'owned', 'en', array( 'lms_course_id' => 12, 'lms_sync_mode' => 'owned', 'lms_entity_type' => 'course' ) );
$GLOBALS['pe_public_urls'][11] = '';
$GLOBALS['free_library_current_entity'] = array( 'type' => 'item', 'data' => $owned );
$GLOBALS['free_library_initial_state'] = array( 'title' => 'Owned work', 'description' => 'Owned description' );
$document = $router->filter_seo_document( array() );
pe_assert( true === $document['robots']['noindex'] && 'Owned work – Test Site' === $document['document_title'], 'LMS-owned-branch-sets-the-title-before-returning' );

pe_reset_request();
$GLOBALS['free_library_current_entity'] = array( 'type' => 'item', 'data' => $alpha );
$GLOBALS['free_library_initial_state'] = array( 'title' => 'Alpha', 'description' => 'Alpha description' );
$GLOBALS['pe_indexability'][10] = array( 'indexable' => false, 'query_failed' => true );
$document = $router->filter_seo_document( array() );
pe_assert( 'Alpha – Test Site' === $document['document_title'] && true === $document['robots']['noindex'], 'query-failed-branch-sets-the-title-before-returning' );

pe_reset_request();
$GLOBALS['pe_presentation'] = array( 'catalogue_name' => 'Research Shelf', 'catalogue_summary' => 'Summary' );
$GLOBALS['free_library_current_entity'] = array( 'type' => 'view', 'data' => array( 'view' => 'item' ) );
$document = $router->filter_seo_document( array() );
pe_assert( 'Research Shelf' === $document['title'] && 'Research Shelf – Test Site' === $document['document_title'], 'private-item-shell-uses-the-catalogue-name' );
$GLOBALS['pe_presentation'] = null;

// A failed supporting read still carries the entity's own title.
pe_reset_request();
$GLOBALS['pe_seo_items_result'] = array( 'items' => array(), 'query_failed' => true, 'cache_hit' => false );
$GLOBALS['free_library_current_entity'] = array(
	'type' => 'author',
	'data' => array(
		'id'   => 4,
		'slug' => 'ada',
		'name' => 'Ada Lovelace',
		'bio'  => 'Biography',
	),
);
$document = $router->filter_seo_document( array( 'robots' => array( 'noindex' => false, 'nofollow' => false ), 'schema' => array() ) );
pe_assert( 'Ada Lovelace' === $document['title'] && 'Ada Lovelace – Test Site' === $document['document_title'], 'author-query-failed-branch-sets-the-title-before-returning' );
pe_assert( true === $document['robots']['noindex'] && '' === $document['canonical'], 'author-query-failed-branch-stays-unindexable' );

pe_reset_request();
$GLOBALS['pe_seo_items_result'] = array( 'items' => array(), 'query_failed' => true, 'cache_hit' => false );
$GLOBALS['free_library_current_entity'] = array(
	'type' => 'collection',
	'data' => array(
		'id'          => 5,
		'slug'        => 'shelf',
		'title'       => 'Shelf',
		'description' => 'Shelf description',
		'visibility'  => 'public',
	),
);
$document = $router->filter_seo_document( array( 'robots' => array( 'noindex' => false, 'nofollow' => false ), 'schema' => array() ) );
pe_assert( 'Shelf' === $document['title'] && 'Shelf – Test Site' === $document['document_title'], 'collection-query-failed-branch-sets-the-title-before-returning' );
pe_assert( true === $document['robots']['noindex'] && '' === $document['canonical'], 'collection-query-failed-branch-stays-unindexable' );

// The neutral path's title filter covers private item shells too.
pe_reset_request();
$GLOBALS['free_library_current_entity'] = array( 'type' => 'view', 'data' => array( 'view' => 'item' ) );
pe_assert( 'Carlina Library – Test Site' === $router->filter_neutral_document_title( 'Fallback title' ), 'neutral-title-filter-covers-a-private-item-shell' );
$GLOBALS['pe_presentation'] = array( 'catalogue_name' => 'Research Shelf', 'catalogue_summary' => 'Summary' );
Free_Library_Router::reset_public_presentation_memo();
pe_assert( 'Research Shelf – Test Site' === $router->filter_neutral_document_title( 'Fallback title' ), 'neutral-title-filter-uses-the-catalogue-name-for-a-shell' );
$GLOBALS['pe_presentation'] = null;
Free_Library_Router::reset_public_presentation_memo();
$GLOBALS['free_library_current_entity'] = array( 'type' => 'view', 'data' => array( 'view' => 'authors' ) );
pe_assert( 'Library authors – Test Site' === $router->filter_neutral_document_title( 'Fallback title' ), 'neutral-title-filter-serves-the-authors-index-title' );

// Neutral printer parity and the title filter.
pe_reset_request();
$GLOBALS['pe_localizations'] = array( pe_localization( 10, 'pl' ) );
$GLOBALS['free_library_current_entity'] = array( 'type' => 'item', 'data' => $alpha );
$GLOBALS['free_library_initial_state'] = array( 'title' => 'Alpha', 'description' => 'Alpha description', 'source_language' => 'en', 'resolved_language' => 'en', 'fallback_used' => false );
$GLOBALS['pe_removed_actions'] = array();
ob_start();
$router->add_item_meta_tags();
$neutral = ob_get_clean();
$document = $router->filter_seo_document( array( 'robots' => array( 'noindex' => false, 'nofollow' => false ), 'schema' => array() ) );
pe_assert( false !== strpos( $neutral, '<link rel="canonical" href="' . $document['canonical'] . '">' ), 'neutral-printer-canonical-matches-the-theme-document' );
pe_assert( false !== strpos( $neutral, 'hreflang="pl"' ) && false !== strpos( $neutral, 'hreflang="x-default"' ), 'neutral-printer-prints-the-alternate-set' );
pe_assert( false !== strpos( $neutral, '<meta property="og:locale" content="en_GB">' ), 'neutral-printer-prints-the-og-locale' );
pe_assert( false !== strpos( $neutral, '"inLanguage":"en"' ), 'neutral-printer-prints-the-webpage-language' );
pe_assert( false === strpos( $neutral, '?lang=' ), 'neutral-printer-prints-no-lang-query-urls' );
pe_assert( in_array( array( 'wp_head', 'rel_canonical', 10 ), $GLOBALS['pe_removed_actions'], true ), 'neutral-printer-removes-core-rel-canonical' );
pe_assert( 'Alpha – Test Site' === $router->filter_neutral_document_title( 'Fallback title' ), 'neutral-title-filter-supplies-the-document-title' );

// Sitemap subtype: only real, current equivalents are listed.
pe_reset_request();
$GLOBALS['pe_localizations'] = array( pe_localization( 10, 'pl' ) );
$GLOBALS['pe_item_rows'] = array( 10 => $alpha );
$provider = new Free_Library_Sitemap_Provider();
pe_assert( in_array( 'item-translations', array_keys( $provider->get_object_subtypes() ), true ), 'sitemap-lists-the-translation-subtype-when-an-equivalent-exists' );
$urls = $provider->get_url_list( 1, 'item-translations' );
pe_assert( array( 'loc' => 'https://example.test/pl/library/item/alpha/', 'lastmod' => '2026-11-01T10:00:00+00:00' ) === $urls[0], 'sitemap-translation-row-carries-loc-and-publication-lastmod' );
pe_assert( 1 === count( $urls ), 'sitemap-translation-page-lists-one-url' );
pe_assert( 1 === $provider->get_max_num_pages( 'item-translations' ), 'sitemap-translation-page-count-follows-the-equivalent-list' );
pe_assert( array() === $provider->get_url_list( 2, 'item-translations' ), 'sitemap-translation-page-past-the-end-is-empty' );

pe_reset_request();
$draft_only = pe_localization( 10, 'pl' );
$draft_only['published_revision'] = 0;
$GLOBALS['pe_localizations'] = array( $draft_only );
$GLOBALS['pe_item_rows'] = array( 10 => $alpha );
$provider = new Free_Library_Sitemap_Provider();
pe_assert( ! in_array( 'item-translations', array_keys( $provider->get_object_subtypes() ), true ), 'sitemap-hides-the-translation-subtype-without-a-qualifying-localisation' );
pe_assert( 0 === $provider->get_max_num_pages( 'item-translations' ), 'sitemap-translation-page-count-is-zero-without-a-qualifying-localisation' );
pe_assert( array() === $provider->get_url_list( 1, 'item-translations' ), 'sitemap-translation-list-is-empty-without-a-qualifying-localisation' );

pe_reset();
$GLOBALS['pe_feature'] = false;
$provider = new Free_Library_Sitemap_Provider();
pe_assert( ! in_array( 'item-translations', array_keys( $provider->get_object_subtypes() ), true ), 'sitemap-hides-the-translation-subtype-feature-off' );
pe_assert( array() === $provider->get_url_list( 1, 'item-translations' ), 'sitemap-translation-list-is-empty-feature-off' );
$GLOBALS['pe_feature'] = true;

// 2001 equivalents paginate into two pages.
pe_reset_request();
$many_rows          = array();
$many_localizations = array();
for ( $index = 1; $index <= 2001; $index++ ) {
	$many_rows[ $index ]   = pe_item( $index, 'item-' . $index );
	$many_localizations[] = pe_localization( $index, 'pl' );
}
$GLOBALS['pe_item_rows']     = $many_rows;
$GLOBALS['pe_localizations'] = $many_localizations;
$provider = new Free_Library_Sitemap_Provider();
pe_assert( 2 === $provider->get_max_num_pages( 'item-translations' ), 'sitemap-translation-pages-follow-the-equivalent-count' );
pe_assert( 2000 === count( $provider->get_url_list( 1, 'item-translations' ) ), 'sitemap-translation-first-page-is-full' );
$second_page = $provider->get_url_list( 2, 'item-translations' );
pe_assert( 1 === count( $second_page ) && 'https://example.test/pl/library/item/item-2001/' === $second_page[0]['loc'], 'sitemap-translation-second-page-holds-the-remainder' );

// REST single-item shape.
pe_reset_request();
$GLOBALS['pe_item_rows']     = array( 10 => $alpha );
$GLOBALS['pe_localizations'] = array( pe_localization( 10, 'pl' ) );
$controller                  = new Free_Library_REST_Items_Controller();
$GLOBALS['pe_rest_item']     = $alpha + array( 'bare_url' => '', 'equivalents' => array() );
$request = new WP_REST_Request( 'GET', '/free-library/v1/items/10' );
$request->set_query_params( array( 'id' => 10, 'hierarchy' => 'omit' ) );
$response = $controller->get_item( $request );
$data     = $response->get_data();
pe_assert( 'https://example.test/library/item/alpha/' === $data['bare_url'], 'rest-item-read-exposes-the-bare-url' );
pe_assert( array( 'pl' => 'https://example.test/pl/library/item/alpha/' ) === (array) $data['equivalents'], 'rest-item-read-exposes-the-equivalents' );

// The equivalent decision reads the canonical row, never the scrubbed response.
pe_reset_request();
$owned_row                            = pe_item( 10, 'alpha', 'en', array( 'lms_course_id' => 12, 'lms_sync_mode' => 'owned', 'lms_entity_type' => 'course' ) );
$GLOBALS['pe_item_rows']              = array( 10 => $owned_row );
$GLOBALS['pe_items_by_slug']['alpha'] = $owned_row;
$GLOBALS['pe_localizations']          = array( pe_localization( 10, 'pl' ) );
$controller                           = new Free_Library_REST_Items_Controller();
$GLOBALS['pe_rest_item']              = $owned_row;
unset( $GLOBALS['pe_rest_item']['lms_mode'] );
$GLOBALS['pe_rest_item']['extra_data'] = array();
$request = new WP_REST_Request( 'GET', '/free-library/v1/items/10' );
$request->set_query_params( array( 'id' => 10, 'hierarchy' => 'omit' ) );
$data = $controller->get_item( $request )->get_data();
pe_assert( 'https://example.test/courses/12/' === $data['bare_url'], 'rest-bare-url-comes-from-the-canonical-row' );
pe_assert( 'https://example.test/library/item/alpha/' !== $data['bare_url'], 'rest-never-advertises-the-library-alias-for-an-lms-owned-row' );
pe_assert( array() === (array) $data['equivalents'], 'rest-equivalents-are-empty-for-an-lms-owned-row' );

pe_reset_request();
$GLOBALS['pe_item_rows']     = array( 10 => $owned_row );
$GLOBALS['pe_localizations'] = array( pe_localization( 10, 'pl' ) );
$scrubbed                    = $owned_row;
$scrubbed['extra_data']      = array();
pe_assert( array( 'pl' => 'https://example.test/pl/library/item/alpha/' ) === Free_Library_Public_Equivalents::for_item( $scrubbed ), 'the-scrubbed-shape-alone-would-advertise-an-equivalent' );
pe_assert( array() === Free_Library_Public_Equivalents::for_item_id( 10 ), 'the-canonical-row-overrides-a-decision-made-from-a-scrubbed-shape' );
pe_assert( array() === Free_Library_Public_Equivalents::for_item_id( 999 ) && '' === Free_Library_Public_Equivalents::bare_url_for_id( 999 ), 'a-missing-canonical-row-has-no-url-and-no-equivalent' );

// LOC-05d. Listing routes: registration, order and what WordPress matches.
pe_reset_request();
$router->init_rewrite();
$pe_rules       = $GLOBALS['pe_rewrite_rules'];
$pe_regexes     = array_column( $pe_rules, 0 );
$pe_prefixes    = implode( '|', IARF_Public_Equivalents_V1::PREFIX_LANGUAGES );
$pe_listing     = Free_Library_Router::prefixed_listing_rule( 'library' );
$pe_fallback    = Free_Library_Router::prefixed_fallback_rule( 'library' );
$pe_item_rule   = '^(' . $pe_prefixes . ')/library/item/([^/]+)/?$';
$pe_listing_at  = array_search( $pe_listing, $pe_regexes, true );
$pe_fallback_at = array_search( $pe_fallback, $pe_regexes, true );
pe_assert( '^(' . $pe_prefixes . ')/library/?$' === $pe_listing, 'listing-rule-uses-the-item-rule-prefixes-and-catalogue-slug' );
pe_assert( false !== $pe_listing_at && 'index.php?page_id=23&free_library_content_language=$matches[1]' === $pe_rules[ $pe_listing_at ][1], 'listing-rule-serves-the-catalogue-page-with-its-language' );
pe_assert( array( 'top' ) === array_values( array_unique( array_column( $pe_rules, 2 ) ) ), 'every-library-rule-is-a-top-rule' );
pe_assert( '^library/reader/([0-9]+)/?$' === Free_Library_Router::reader_rule( 'library' ) && in_array( Free_Library_Router::reader_rule( 'library' ), $pe_regexes, true ), 'the-reader-rule-is-the-registered-reader-route' );
pe_assert( count( $pe_rules ) - 1 === $pe_fallback_at, 'fallback-rule-is-registered-last-among-the-library-rules' );
pe_assert( 7 === Free_Library_Router::REWRITE_RULES_VERSION, 'rewrite-version-is-bumped-so-installs-flush-once' );
$pe_reader_prefixed = Free_Library_Router::prefixed_reader_rule( 'library' );
$pe_view_prefixed   = Free_Library_Router::prefixed_view_rule( 'library' );
$pe_reader_at       = array_search( $pe_reader_prefixed, $pe_regexes, true );
$pe_view_at         = array_search( $pe_view_prefixed, $pe_regexes, true );
pe_assert( false !== $pe_reader_at && 'index.php?page_id=23&free_library_view=reader&free_library_reader_version_id=$matches[2]&free_library_content_language=$matches[1]' === $pe_rules[ $pe_reader_at ][1], 'the-prefixed-reader-rule-serves-the-reader-with-its-language' );
pe_assert( false !== $pe_view_at && 'index.php?page_id=23&free_library_view=$matches[2]&free_library_content_language=$matches[1]' === $pe_rules[ $pe_view_at ][1], 'the-prefixed-view-rule-serves-my-library-with-its-language' );
pe_assert( $pe_reader_at < $pe_fallback_at && $pe_view_at < $pe_fallback_at, 'the-prefixed-reader-and-view-rules-come-before-the-fallback' );
// WordPress takes the first matching rule, and core's page rule comes after every `top` rule.
$pe_first_match = static function ( string $path ) use ( $pe_regexes ): string {
	foreach ( $pe_regexes as $regex ) {
		if ( 1 === preg_match( '#' . $regex . '#', $path ) ) {
			return $regex;
		}
	}
	return '';
};
pe_assert( $pe_listing === $pe_first_match( 'pl/library/' ) && $pe_listing === $pe_first_match( 'pl/library' ), 'the-listing-rule-matches-the-prefixed-listing' );
pe_assert( $pe_item_rule === $pe_first_match( 'pl/library/item/alpha/' ), 'prefixed-items-keep-their-own-rule' );
pe_assert( $pe_reader_prefixed === $pe_first_match( 'pl/library/reader/4/' ) && $pe_reader_prefixed === $pe_first_match( 'de/library/reader/4' ), 'the-prefixed-reader-has-its-own-rule' );
pe_assert( $pe_view_prefixed === $pe_first_match( 'pl/library/my-library/' ) && $pe_view_prefixed === $pe_first_match( 'pl/library/my-library' ), 'prefixed-my-library-has-its-own-rule' );
foreach ( array( 'pl/library/author/ada/', 'pl/library/collection/shelf/', 'pl/library/reader/x/', 'pl/library/authors/', 'pl/library/item/alpha/extra/', 'pl/library/my-libraryx/', 'pl/library/collections/' ) as $pe_path ) {
	pe_assert( $pe_fallback === $pe_first_match( $pe_path ), 'unserved-prefixed-path-reaches-the-fallback-' . $pe_path );
}
pe_assert( '^library/author/([^/]+)/?$' === $pe_first_match( 'library/author/ada/' ), 'bare-paths-keep-their-rules' );
pe_assert( '' === $pe_first_match( 'pl/about/' ), 'other-prefixed-site-paths-are-not-the-librarys' );

// The player's page has its own rules and is an ordinary page, not the reader.
$pe_listen          = Free_Library_Router::listen_rule( 'library' );
$pe_listen_prefixed = Free_Library_Router::prefixed_listen_rule( 'library' );
pe_assert( $pe_listen === $pe_first_match( 'library/listen/4/' ) && $pe_listen_prefixed === $pe_first_match( 'pl/library/listen/4' ), 'the-player-has-its-own-rules-bare-and-prefixed' );
pe_assert( $pe_fallback === $pe_first_match( 'pl/library/listen/x/' ), 'a-player-address-without-a-version-reaches-the-fallback' );
foreach ( array( $pe_listen, $pe_listen_prefixed ) as $pe_rule ) {
	pe_reset_request();
	$GLOBALS['wp'] = (object) array( 'matched_rule' => $pe_rule );
	pe_assert( false === Free_Library_Router::is_reader_document(), 'the-player-is-no-reader-address' );
}
unset( $GLOBALS['wp'] );

// LOC-05d. The prefixed listing is served for a launched language only.
pe_reset_request();
pe_request_uri( '/pl/library/' );
$query = new PE_Query();
$router->override_main_query_for_item( $query );
pe_assert( false === $query->is_404 && 'pl' === $router->content_language(), 'launched-prefixed-listing-is-served-in-its-language' );
pe_assert( 'pl' === $router->filter_content_language( 'en' ), 'prefixed-listing-publishes-its-content-language' );
pe_assert( 'lang="pl-PL"' === $router->filter_language_attributes( 'lang="en-US"', 'html' ), 'prefixed-listing-sets-the-html-language' );

pe_reset_request();
pe_request_uri( '/de/library' );
$query = new PE_Query();
$router->override_main_query_for_item( $query );
pe_assert( false === $query->is_404 && 'de' === $router->content_language(), 'prefixed-listing-without-a-final-slash-is-served' );

pe_reset_request();
pe_request_uri( '/ja/library/' );
$query = new PE_Query();
$router->override_main_query_for_item( $query );
pe_assert( true === $query->is_404 && null === $router->content_language() && array( 404 ) === $GLOBALS['pe_status_headers'], 'unlaunched-prefixed-listing-is-a-finite-404' );
$GLOBALS['pe_404'] = true;
pe_assert( false === $router->filter_prefixed_redirect_canonical( 'https://example.test/library/' ), 'the-requested-language-includes-the-bare-catalogue-path' );

pe_reset_request();
$GLOBALS['pe_feature'] = false;
pe_request_uri( '/pl/library/' );
$query = new PE_Query();
$router->override_main_query_for_item( $query );
pe_assert( true === $query->is_404 && null === $router->content_language(), 'prefixed-listing-is-a-404-with-localisation-off' );
$GLOBALS['pe_feature'] = true;

pe_reset_request();
pe_request_uri( '/pl/libraryx/' );
$query = new PE_Query();
$router->override_main_query_for_item( $query );
pe_assert( false === $query->is_404 && null === $router->content_language(), 'the-listing-boundary-excludes-libraryx' );

pe_reset_request();
$GLOBALS['pe_query_vars'] = array( 'free_library_content_language' => 'pl' );
pe_request_uri( '/library/' );
$query = new PE_Query();
$router->override_main_query_for_item( $query );
pe_assert( false === $query->is_404 && null === $router->content_language(), 'a-query-variable-cannot-prefix-the-bare-listing' );

pe_reset_request();
$GLOBALS['wp'] = (object) array( 'matched_rule' => $pe_listing );
pe_request_uri( '/p%6C/library/' );
$query = new PE_Query();
$router->override_main_query_for_item( $query );
pe_assert( true === $query->is_404 && null === $router->content_language(), 'a-decoded-prefix-on-the-listing-rule-is-a-404' );
pe_reset_request();
pe_request_uri( '/pl/library/' );
$query = new PE_Query();
$router->override_main_query_for_item( $query );
pe_assert( false === $query->is_404 && 'pl' === $router->content_language(), 'the-listing-rule-still-serves-a-literal-prefix' );

// The reader's own address is told from the matched route, never from query variables.
pe_reset_request();
$GLOBALS['wp'] = (object) array( 'matched_rule' => Free_Library_Router::reader_rule( 'library' ) );
pe_assert( true === Free_Library_Router::is_reader_document(), 'the-reader-rule-marks-a-reader-address' );
$GLOBALS['pe_404'] = true;
pe_assert( false === Free_Library_Router::is_reader_document(), 'a-missing-page-is-never-laid-out-for-the-reader' );
$GLOBALS['pe_404'] = false;
$GLOBALS['wp']            = (object) array( 'matched_rule' => $pe_listing );
$GLOBALS['pe_query_vars'] = array(
	'free_library_view'              => 'reader',
	'free_library_reader_version_id' => '5',
);
pe_assert( false === Free_Library_Router::is_reader_document(), 'query-variables-alone-never-mark-a-reader-address' );
$GLOBALS['wp'] = (object) array( 'matched_rule' => '^other/reader/([0-9]+)/?$' );
pe_assert( false === Free_Library_Router::is_reader_document(), 'another-page-with-a-reader-path-is-not-the-reader' );
unset( $GLOBALS['wp'] );
pe_assert( false === Free_Library_Router::is_reader_document(), 'no-matched-route-is-no-reader-address' );

// 2B. The reader and My Library under a launched prefix: served with the
// prefix language; a decoded or unlaunched prefix is a 404.
foreach ( array(
	array( '/pl/library/reader/4/', $pe_reader_prefixed, array( 'free_library_view' => 'reader', 'free_library_reader_version_id' => '4' ), 'reader' ),
	array( '/pl/library/my-library/', $pe_view_prefixed, array( 'free_library_view' => 'my-library' ), 'my-library' ),
	array( '/pl/library/listen/4/', $pe_listen_prefixed, array( 'free_library_view' => 'listen', 'free_library_reader_version_id' => '4' ), 'listen' ),
) as list( $pe_path, $pe_rule, $pe_vars, $pe_name ) ) {
	pe_reset_request();
	$GLOBALS['wp']            = (object) array( 'matched_rule' => $pe_rule );
	$GLOBALS['pe_query_vars'] = $pe_vars + array( 'free_library_content_language' => 'pl' );
	pe_request_uri( $pe_path );
	$query = new PE_Query();
	$router->override_main_query_for_item( $query );
	pe_assert( false === $query->is_404 && 'pl' === $router->content_language(), 'the-prefixed-' . $pe_name . '-is-served-with-its-language' );
	pe_assert( ( 'reader' === $pe_name ) === Free_Library_Router::is_reader_document(), 'the-prefixed-' . $pe_name . '-is-a-reader-address-only-when-it-is-the-reader' );

	pe_reset_request();
	$GLOBALS['wp']            = (object) array( 'matched_rule' => $pe_rule );
	$GLOBALS['pe_query_vars'] = $pe_vars + array( 'free_library_content_language' => 'ja' );
	pe_request_uri( str_replace( '/pl/', '/ja/', $pe_path ) );
	$query = new PE_Query();
	$router->override_main_query_for_item( $query );
	pe_assert( true === $query->is_404 && null === $router->content_language(), 'an-unlaunched-prefixed-' . $pe_name . '-is-a-404' );
	$GLOBALS['pe_404'] = true;
	pe_assert( false === Free_Library_Router::is_reader_document(), 'an-unlaunched-prefixed-' . $pe_name . '-is-no-reader-address' );

	pe_reset_request();
	$GLOBALS['wp']            = (object) array( 'matched_rule' => $pe_rule );
	$GLOBALS['pe_query_vars'] = $pe_vars + array( 'free_library_content_language' => 'pl' );
	pe_request_uri( str_replace( '/pl/', '/p%6C/', $pe_path ) );
	$query = new PE_Query();
	$router->override_main_query_for_item( $query );
	pe_assert( true === $query->is_404 && null === $router->content_language(), 'a-decoded-prefixed-' . $pe_name . '-is-a-404' );
}
unset( $GLOBALS['wp'] );

// LOC-05d. Unserved prefixed Library paths: 302 to the bare path, or 404.
pe_reset_request();
$pe_wp = (object) array(
	'matched_rule' => $pe_fallback,
	'query_vars'   => array( 'free_library_content_language' => 'pl' ),
);
pe_request_uri( '/pl/library/author/ada/' );
// Exactly what a browser sends: `ref=a%26b&lang=pl&q=a+b`.
parse_str( 'ref=a%26b&lang=pl&q=a+b', $_GET );
pe_assert(
	array( 'redirect' => 'https://example.test/library/author/ada/?ref=a%26b&q=a%20b' ) === $router->prefixed_fallback_decision( $pe_wp ),
	'unserved-prefixed-path-redirects-bare-keeping-the-query-without-lang'
);
$_GET = array();
pe_request_uri( '/de/library/collection/shelf/' );
pe_assert( array( 'redirect' => 'https://example.test/library/collection/shelf/' ) === $router->prefixed_fallback_decision( $pe_wp ), 'unserved-prefixed-path-without-a-query-redirects-bare' );

pe_request_uri( '/ja/library/author/ada/' );
$router->handle_prefixed_fallback( $pe_wp );
pe_assert( array( 'error' => '404' ) === $pe_wp->query_vars && array() === $GLOBALS['pe_redirects'] && 0 === $GLOBALS['pe_nocache'], 'unlaunched-prefixed-path-is-a-404' );

$pe_wp->query_vars = array();
pe_request_uri( '/p%6C/library/author/ada/' );
pe_assert( array( 'redirect' => '' ) === $router->prefixed_fallback_decision( $pe_wp ), 'a-decoded-prefix-is-a-404-not-a-redirect' );

$pe_wp->matched_rule = '^(pl)/old-library/(.+)$';
$pe_wp->query_vars   = array( 'free_library_content_language' => 'pl', 'free_library_prefixed_fallback' => '1' );
pe_request_uri( '/pl/old-library/author/ada/' );
$router->handle_prefixed_fallback( $pe_wp );
pe_assert( array( 'error' => '404' ) === $pe_wp->query_vars && array() === $GLOBALS['pe_redirects'], 'an-undecided-fallback-match-is-a-404-not-the-blog-index' );

$pe_wp->query_vars   = array();
$pe_wp->matched_rule = '^library/author/([^/]+)/?$';
pe_request_uri( '/pl/library/author/ada/' );
pe_assert( null === $router->prefixed_fallback_decision( $pe_wp ), 'only-the-fallback-rule-is-decided-here' );
$router->handle_prefixed_fallback( $pe_wp );
pe_assert( array() === $pe_wp->query_vars && array() === $GLOBALS['pe_redirects'], 'other-rules-pass-through-untouched' );

// The redirect itself ends the request, so its headers are checked in the source.
$pe_router_source = (string) file_get_contents( $root . '/free-library/includes/core/class-free-library-router.php' );
pe_assert( 1 === preg_match( '/nocache_headers\(\);\s*wp_safe_redirect\( \$decision\[\'redirect\'\], 302, /', $pe_router_source ), 'the-fallback-redirect-is-an-uncached-302' );

// LOC-05d. List reads: equivalents only on request, cached translation part.
$pe_beta  = pe_item( 11, 'beta' );
$pe_gamma = pe_item( 12, 'gamma' );
$pe_owned = pe_item( 13, 'owned-course', 'en', array( 'lms_course_id' => 12, 'lms_sync_mode' => 'owned', 'lms_entity_type' => 'course' ) );
/**
 * Build one response-shaped list item.
 *
 * @param array<string,mixed> $row       Item row.
 * @param list<string>        $languages Published localization languages.
 * @return array<string,mixed>
 */
function pe_list_item( array $row, array $languages ): array {
	$coverage = array(
		array(
			'language' => 'en',
			'text'     => true,
			'source'   => true,
		),
	);
	foreach ( $languages as $language ) {
		$coverage[] = array(
			'language' => $language,
			'text'     => true,
		);
	}
	return array(
		'id'                  => $row['id'],
		'slug'                => $row['slug'],
		'title'               => $row['title'],
		'source_language'     => 'en',
		'language_code'       => 'en',
		'available_languages' => $coverage,
	);
}
/**
 * Read the list through the REST controller.
 *
 * @param array<string,mixed> $params Query parameters.
 * @return array<int,array<string,mixed>>
 */
function pe_list_read( array $params ): array {
	$request = new WP_REST_Request( 'GET', '/free-library/v1/items' );
	$request->set_query_params( $params );
	return ( new Free_Library_REST_Items_Controller() )->get_items( $request )->get_data();
}
/**
 * Count the logged localization reads.
 *
 * @return int
 */
function pe_localization_reads(): int {
	return count( array_filter( $GLOBALS['wpdb']->log, static fn( $query ) => false !== strpos( $query, 'item_localizations' ) ) );
}
/**
 * Set the list fixtures used by the list-read scenarios.
 *
 * @return void
 */
function pe_list_fixture(): void {
	global $alpha, $pe_beta, $pe_gamma, $pe_owned;
	$GLOBALS['pe_item_rows']     = array( 10 => $alpha, 11 => $pe_beta, 12 => $pe_gamma, 13 => $pe_owned );
	$GLOBALS['pe_localizations'] = array( pe_localization( 10, 'pl', 'Alfa' ), pe_localization( 11, 'de', 'Beta DE' ), pe_localization( 13, 'pl', 'Kurs' ) );
	$GLOBALS['pe_list_result']   = array(
		'data'  => array(
			pe_list_item( $alpha, array( 'pl' ) ),
			pe_list_item( $pe_beta, array( 'de' ) ),
			pe_list_item( $pe_gamma, array() ),
			pe_list_item( $pe_owned, array( 'pl' ) ),
		),
		'total' => 4,
		'pages' => 1,
	);
}

pe_reset_request();
pe_list_fixture();
$pe_list = pe_list_read( array( 'lang' => 'pl', 'hierarchy' => 'omit' ) );
pe_assert( ! array_key_exists( 'equivalents', $pe_list[0] ) && $GLOBALS['pe_list_result']['data'] === $pe_list, 'a-list-without-the-flag-is-unchanged' );
pe_assert( array() === $GLOBALS['wpdb']->log && array() === $GLOBALS['pe_cache_sets'], 'a-list-without-the-flag-makes-no-new-queries' );

pe_reset_request();
pe_list_fixture();
$pe_list = pe_list_read( array( 'lang' => 'ja', 'equivalents' => true, 'hierarchy' => 'omit' ) );
pe_assert( ! array_key_exists( 'equivalents', $pe_list[0] ) && array() === $GLOBALS['wpdb']->log, 'the-flag-is-ignored-without-a-launched-language' );
pe_assert( ! array_key_exists( 'equivalents', $GLOBALS['pe_list_reads'][0] ), 'the-flag-never-reaches-the-list-read' );

pe_reset_request();
pe_list_fixture();
$pe_list = pe_list_read( array( 'lang' => 'pl', 'equivalents' => true, 'hierarchy' => 'omit' ) );
pe_assert( array( 'pl' => 'https://example.test/pl/library/item/alpha/' ) === (array) $pe_list[0]['equivalents'], 'a-flagged-list-links-the-equivalent' );
pe_assert( array( 'de' => 'https://example.test/de/library/item/beta/' ) === (array) $pe_list[1]['equivalents'], 'a-flagged-list-uses-the-single-item-rule-for-every-launch-language' );
pe_assert( $pe_list[2]['equivalents'] instanceof stdClass && array() === (array) $pe_list[2]['equivalents'], 'an-item-without-an-equivalent-carries-an-empty-object' );
pe_assert( array() === (array) $pe_list[3]['equivalents'], 'an-lms-owned-item-has-no-list-equivalent' );
pe_assert( ! array_key_exists( 'equivalents', $GLOBALS['pe_list_reads'][0] ) && 'pl' === $GLOBALS['pe_list_reads'][0]['lang'], 'the-list-read-sees-the-same-params-as-without-the-flag' );
pe_assert( 1 === pe_localization_reads(), 'translation-part-is-one-batched-read' );
$pe_set_keys = array_column( $GLOBALS['pe_cache_sets'], 0 );
sort( $pe_set_keys );
pe_assert( array( '10:7:pl', '11:7:de', '13:7:pl' ) === $pe_set_keys, 'translation-part-is-cached-per-item-stamp-and-language' );
pe_assert( array( Free_Library_Public_Equivalents::LIST_CACHE_GROUP ) === array_values( array_unique( array_column( $GLOBALS['pe_cache_sets'], 2 ) ) ) && array( DAY_IN_SECONDS ) === array_values( array_unique( array_column( $GLOBALS['pe_cache_sets'], 3 ) ) ), 'translation-part-is-cached-for-one-day-in-its-group' );

// A warm cache needs no translation read, and access checks still run.
pe_reset();
$GLOBALS['wpdb']->log       = array();
$GLOBALS['pe_cache_sets']   = array();
$GLOBALS['pe_indexability'][10] = array( 'indexable' => false, 'query_failed' => false );
$pe_list = pe_list_read( array( 'lang' => 'pl', 'equivalents' => true, 'hierarchy' => 'omit' ) );
pe_assert( 0 === pe_localization_reads() && array() === $GLOBALS['pe_cache_sets'], 'a-warm-cache-needs-no-translation-read' );
pe_assert( array() === (array) $pe_list[0]['equivalents'], 'access-checks-are-never-cached' );
pe_assert( array( 'de' => 'https://example.test/de/library/item/beta/' ) === (array) $pe_list[1]['equivalents'], 'a-warm-cache-still-links-equivalents' );

// A new modification stamp is a new key.
pe_reset();
$GLOBALS['wpdb']->log        = array();
$GLOBALS['pe_indexability']  = array();
$GLOBALS['pe_cache_version'] = '8';
pe_list_read( array( 'lang' => 'pl', 'equivalents' => true, 'hierarchy' => 'omit' ) );
pe_assert( 1 === pe_localization_reads() && in_array( '10:8:pl', array_column( $GLOBALS['pe_cache_sets'], 0 ), true ), 'a-new-stamp-reads-again' );

// A failed translation read is not cached and claims no equivalent.
pe_reset_request();
pe_list_fixture();
$GLOBALS['wpdb']->fail_localizations = true;
$pe_list = pe_list_read( array( 'lang' => 'pl', 'equivalents' => true, 'hierarchy' => 'omit' ) );
pe_assert( array() === (array) $pe_list[0]['equivalents'] && array() === $GLOBALS['pe_cache_sets'], 'a-failed-read-is-not-cached-and-links-nothing' );
pe_reset();
$GLOBALS['wpdb']->fail_localizations = false;
$GLOBALS['wpdb']->last_error         = '';
$GLOBALS['wpdb']->log                = array();
$pe_list = pe_list_read( array( 'lang' => 'pl', 'equivalents' => true, 'hierarchy' => 'omit' ) );
pe_assert( 1 === pe_localization_reads() && array( 'pl' => 'https://example.test/pl/library/item/alpha/' ) === (array) $pe_list[0]['equivalents'], 'the-next-read-after-a-failure-reads-again' );

// Nothing to annotate means nothing is read.
pe_reset_request();
pe_list_fixture();
$GLOBALS['pe_list_result']['data'] = array( pe_list_item( $pe_gamma, array() ), pe_list_item( $pe_beta, array( 'de' ) ) );
$pe_list = pe_list_read( array( 'lang' => 'pl', 'equivalents' => '1', 'hierarchy' => 'omit' ) );
pe_assert( array() === (array) $pe_list[0]['equivalents'] && array( 'de' => 'https://example.test/de/library/item/beta/' ) === (array) $pe_list[1]['equivalents'], 'the-string-flag-is-honoured' );
$GLOBALS['pe_list_result']['data'] = array( pe_list_item( $pe_gamma, array() ) );
pe_reset();
$GLOBALS['wpdb']->log = array();
pe_list_read( array( 'lang' => 'pl', 'equivalents' => true, 'hierarchy' => 'omit' ) );
pe_assert( array() === $GLOBALS['wpdb']->log, 'a-list-without-launch-language-translations-makes-no-query' );

// The public list cache stores the read without equivalents; both paths annotate.
pe_reset_request();
pe_list_fixture();
$GLOBALS['pe_public_cache_on'] = true;
$GLOBALS['pe_list_result']['_lms_authority'] = array( 'cacheable' => true );
pe_list_read( array( 'lang' => 'pl', 'equivalents' => true, 'hierarchy' => 'omit' ) );
$pe_cached = array_values( $GLOBALS['pe_public_cache'] );
pe_assert( 1 === count( $pe_cached ) && ! array_key_exists( 'equivalents', $pe_cached[0]['data'][0] ), 'the-public-cache-never-stores-equivalents' );
pe_assert( 1 === count( $GLOBALS['pe_list_reads'] ), 'the-first-read-fills-the-public-cache' );
$pe_list = pe_list_read( array( 'lang' => 'pl', 'equivalents' => true, 'hierarchy' => 'omit' ) );
pe_assert( 1 === count( $GLOBALS['pe_list_reads'] ) && array( 'pl' => 'https://example.test/pl/library/item/alpha/' ) === (array) $pe_list[0]['equivalents'], 'a-public-cache-hit-is-annotated-too' );
pe_list_read( array( 'lang' => 'pl', 'hierarchy' => 'omit' ) );
pe_assert( 1 === count( $GLOBALS['pe_list_reads'] ), 'the-flag-shares-the-unflagged-cache-entry' );

// The list cache holds only requests the catalogue itself sends; anything a visitor can vary
// freely is computed each time and stored nowhere.
/**
 * Read the list twice under a clean cache and report what was computed and stored.
 *
 * @param array<string,mixed> $first  First request.
 * @param array<string,mixed> $second Second request.
 * @return array{reads:int,entries:int,same:bool}
 */
function pe_list_cache_probe( array $first, array $second ): array {
	pe_reset_request();
	pe_list_fixture();
	$GLOBALS['pe_public_cache_on']               = true;
	$GLOBALS['pe_list_result']['_lms_authority'] = array( 'cacheable' => true );
	$a = pe_list_read( $first );
	$b = pe_list_read( $second );
	return array(
		'reads'   => count( $GLOBALS['pe_list_reads'] ),
		'entries' => count( $GLOBALS['pe_public_cache'] ),
		'same'    => $a === $GLOBALS['pe_list_result']['data'] && $b === $GLOBALS['pe_list_result']['data'],
	);
}
$pe_start = array( 'lang' => 'pl', 'is_recommendation' => '0', 'orderby' => 'date_created', 'order' => 'desc', 'page' => '1', 'per_page' => '10', 'hierarchy' => 'omit', 'status' => 'publish', 'search_in' => 'all' );
foreach ( array(
	'the-plain-start-up-list'  => $pe_start,
	'a-valid-page-two'         => array_merge( $pe_start, array( 'page' => '2' ) ),
	'a-single-type-filter'     => array_merge( $pe_start, array( 'type' => 'book' ) ),
	'a-single-language-filter' => array_merge( $pe_start, array( 'available_in' => 'pl' ) ),
	'two-filter-dimensions'    => array_merge( $pe_start, array( 'type' => 'book', 'content_category' => 'ethics' ) ),
	'a-date-ascending-order'   => array_merge( $pe_start, array( 'order' => 'ASC' ) ),
	'the-full-hierarchy-the-route-defaults-to' => array( 'lang' => 'pl', 'hierarchy' => 'include', 'page' => 1, 'per_page' => 10, 'search_in' => 'all', 'status' => 'publish', 'orderby' => 'date_created', 'order' => 'desc' ),
) as $pe_label => $pe_request ) {
	$pe_probe = pe_list_cache_probe( $pe_request, $pe_request );
	pe_assert( 1 === $pe_probe['reads'] && 1 === $pe_probe['entries'] && $pe_probe['same'], $pe_label . '-is-cached-and-served-from-the-cache' );
}
foreach ( array(
	'an-unknown-parameter'     => array_merge( $pe_start, array( 'zz_fuzz' => '1' ) ),
	'a-search'                 => array_merge( $pe_start, array( 'search' => 'peace', 'search_mode' => 'terms' ) ),
	'page-six'                 => array_merge( $pe_start, array( 'page' => '6' ) ),
	'an-unknown-term'          => array_merge( $pe_start, array( 'type' => 'nonesuch' ) ),
	'an-unknown-category'      => array_merge( $pe_start, array( 'content_category' => '99' ) ),
	'a-list-of-terms'          => array_merge( $pe_start, array( 'type' => 'book,article' ) ),
	'three-filter-dimensions'  => array_merge( $pe_start, array( 'type' => 'book', 'content_category' => 'ethics', 'available_in' => 'pl' ) ),
	'another-page-size'        => array_merge( $pe_start, array( 'per_page' => '50' ) ),
	'a-sort-outside-the-enum'  => array_merge( $pe_start, array( 'orderby' => 'search_relevance' ) ),
	'an-unknown-language'      => array_merge( $pe_start, array( 'lang' => 'xx' ) ),
	'an-unknown-source-language' => array_merge( $pe_start, array( 'available_in' => 'xx' ) ),
	'an-id-list'               => array_merge( $pe_start, array( 'include' => array( 3, 4 ) ) ),
	'an-author-filter'         => array_merge( $pe_start, array( 'author' => 'x' ) ),
	'a-bad-recommendation-flag' => array_merge( $pe_start, array( 'is_recommendation' => '7' ) ),
	'a-padded-recommendation-flag' => array_merge( $pe_start, array( 'is_recommendation' => '0 ' ) ),
	'an-empty-recommendation-flag' => array_merge( $pe_start, array( 'is_recommendation' => '' ) ),
	'an-empty-count-total'     => array_merge( $pe_start, array( 'count_total' => '' ) ),
	'an-empty-source-language-beside-another' => array_merge( $pe_start, array( 'available_in' => '', 'language' => 'de' ) ),
	'a-padded-language'        => array_merge( $pe_start, array( 'lang' => ' pl' ) ),
	'a-sort-by-title'          => array_merge( $pe_start, array( 'orderby' => 'title' ) ),
) as $pe_label => $pe_request ) {
	$pe_probe = pe_list_cache_probe( $pe_request, $pe_request );
	pe_assert( 2 === $pe_probe['reads'] && 0 === $pe_probe['entries'] && $pe_probe['same'], $pe_label . '-is-read-correctly-and-never-stored' );
}
// The route fills in every declared default before the controller runs, so the request
// a visitor sends with nothing but the page size must still be cached (dev found it was not).
$pe_defaults = array();
foreach ( ( new Free_Library_REST_Items_Controller() )->get_collection_params() as $pe_name => $pe_schema ) {
	if ( is_array( $pe_schema ) && array_key_exists( 'default', $pe_schema ) ) {
		$pe_defaults[ $pe_name ] = $pe_schema['default'];
	}
}
$pe_probe = pe_list_cache_probe( $pe_defaults, $pe_defaults );
pe_assert( array() !== $pe_defaults && 1 === $pe_probe['reads'] && 1 === $pe_probe['entries'], 'the-route-defaults-alone-are-cached-and-served-from-the-cache' );
// Two spellings of one request, WordPress internals and defaults share a single entry.
foreach ( array(
	'numbers-and-strings'      => array( $pe_start, array_merge( $pe_start, array( 'page' => 1, 'per_page' => 10, 'is_recommendation' => 0 ) ) ),
	'another-order-of-keys'    => array( $pe_start, array_reverse( $pe_start, true ) ),
	'internals-are-ignored'    => array( $pe_start, array_merge( $pe_start, array( '_locale' => 'user', '_fields' => 'id', '_embed' => '1' ) ) ),
	'defaults-left-out'        => array( array( 'lang' => 'pl', 'hierarchy' => 'omit' ), array( 'lang' => 'pl', 'hierarchy' => 'omit', 'page' => '1', 'per_page' => '10', 'orderby' => 'date_created', 'order' => 'DESC', 'status' => 'publish' ) ),
	'the-routes-default-hierarchy' => array( array( 'lang' => 'pl' ), array( 'lang' => 'pl', 'hierarchy' => 'include' ) ),
	'a-filter-spelled-twice'   => array( array_merge( $pe_start, array( 'available_in' => 'pl' ) ), array_merge( $pe_start, array( 'language' => 'pl', 'available_in' => 'pl' ) ) ),
) as $pe_label => $pe_pair ) {
	$pe_probe = pe_list_cache_probe( $pe_pair[0], $pe_pair[1] );
	pe_assert( 1 === $pe_probe['reads'] && 1 === $pe_probe['entries'], $pe_label . '-share-one-entry' );
}
pe_list_cache_probe( array( 'lang' => 'pl', 'hierarchy' => 'omit' ), array( 'lang' => 'pl', 'hierarchy' => 'include' ) );
pe_assert( 2 === count( $GLOBALS['pe_list_reads'] ) && 2 === count( $GLOBALS['pe_public_cache'] ), 'the-list-without-its-hierarchy-is-not-the-full-list' );
pe_list_cache_probe( array_merge( $pe_start, array( 'lang' => 'pl' ) ), array_merge( $pe_start, array( 'lang' => 'de' ) ) );
pe_assert( 2 === count( $GLOBALS['pe_list_reads'] ) && 2 === count( $GLOBALS['pe_public_cache'] ), 'another-content-language-is-another-entry' );

// A cached list lives no longer than its signed display URLs stay usable.
foreach ( array(
	'an-unsigned-list'          => array( null, 510 ),
	'a-list-with-a-fresh-link'  => array( 300, 180 ),
	'a-list-with-a-short-link'  => array( 170, null ),
	'a-list-with-a-stale-link'  => array( 50, null ),
) as $pe_label => $pe_case ) {
	pe_reset_request();
	pe_list_fixture();
	$GLOBALS['pe_public_cache_on']               = true;
	$GLOBALS['pe_public_cache_ttls']             = array();
	$GLOBALS['pe_list_result']['_lms_authority'] = array( 'cacheable' => true );
	if ( null !== $pe_case[0] ) {
		$pe_claims = rtrim( strtr( base64_encode( (string) json_encode( array( 'exp' => time() + $pe_case[0] ) ) ), '+/', '-_' ), '=' );
		$GLOBALS['pe_list_result']['data'][0]['thumbnail_url'] = 'https://library.invalid/wp-json/free-library/v1/downloads/version/1?media_cap=' . $pe_claims . '.sig';
	}
	pe_list_read( array( 'lang' => 'pl', 'hierarchy' => 'omit' ) );
	$pe_ttls = array_values( $GLOBALS['pe_public_cache_ttls'] );
	if ( null === $pe_case[1] ) {
		pe_assert( array() === $pe_ttls && array() === $GLOBALS['pe_public_cache'], $pe_label . '-is-not-cached' );
	} else {
		pe_assert( 1 === count( $pe_ttls ) && $pe_ttls[0] <= $pe_case[1] && $pe_ttls[0] >= $pe_case[1] - 3, $pe_label . '-is-cached-for-its-links-lifetime' );
	}
}

// LOC-05d. Listing SEO: canonical, alternates, robots, Open Graph, ItemList.
/**
 * Set the listing SEO fixtures: pl has an indexable equivalent, de does not.
 *
 * @return void
 */
function pe_listing_fixture(): void {
	global $alpha, $pe_beta, $pe_gamma;
	$GLOBALS['pe_item_rows']        = array( 10 => $alpha, 11 => $pe_beta, 12 => $pe_gamma );
	$GLOBALS['pe_localizations']    = array( pe_localization( 10, 'pl', 'Alfa' ), pe_localization( 11, 'de', 'Beta DE' ) );
	$GLOBALS['pe_indexability'][11] = array( 'indexable' => false, 'query_failed' => false );
	$GLOBALS['pe_seo_items_result'] = array(
		'items'        => array( $alpha, $pe_gamma ),
		'query_failed' => false,
		'cache_hit'    => false,
	);
}
/**
 * Read the catalogue document.
 *
 * @return array<string,mixed>
 */
function pe_listing_document(): array {
	return Free_Library_Router::instance()->filter_seo_document(
		array(
			'robots' => array(
				'noindex'  => false,
				'nofollow' => false,
			),
			'schema' => array(),
		)
	);
}
/**
 * Return the ItemList node of a document.
 *
 * @param array<string,mixed> $document Document.
 * @return array<string,mixed>
 */
function pe_item_list( array $document ): array {
	foreach ( $document['schema'] as $node ) {
		if ( 'ItemList' === ( $node['@type'] ?? '' ) ) {
			return $node;
		}
	}
	return array();
}
$pe_alternates = array(
	'en'        => 'https://example.test/library/',
	'pl'        => 'https://example.test/pl/library/',
	'x-default' => 'https://example.test/library/',
);

pe_reset_request();
pe_listing_fixture();
pe_request_uri( '/library/' );
$document = pe_listing_document();
pe_assert( 'https://example.test/library/' === $document['canonical'], 'bare-listing-canonical-is-unchanged' );
pe_assert( $pe_alternates === $document['alternates'], 'bare-listing-lists-bare-equivalent-listings-and-x-default' );
pe_assert( false === $document['robots']['noindex'], 'bare-listing-stays-indexable' );
pe_assert( ! isset( $document['og_locale'] ), 'bare-listing-keeps-the-base-open-graph-locale' );
pe_assert( 'https://example.test/library/item/alpha/' === pe_item_list( $document )['itemListElement'][0]['url'], 'bare-listing-item-list-is-unchanged' );

foreach ( array( '/library/my-library/' => array(), '/pl/library/my-library/' => array( 'free_library_content_language' => 'pl' ) ) as $pe_path => $pe_vars ) {
	pe_reset_request();
	pe_listing_fixture();
	pe_request_uri( $pe_path );
	$GLOBALS['wp']            = (object) array( 'matched_rule' => array() === $pe_vars ? '' : Free_Library_Router::prefixed_view_rule( 'library' ) );
	$GLOBALS['pe_query_vars'] = array_merge( array( 'free_library_view' => 'my-library' ), $pe_vars );
	$router->override_main_query_for_item( new PE_Query() );
	$document = pe_listing_document();
	pe_assert(
		true === $document['robots']['noindex'] && '' === $document['canonical'] && ! isset( $document['alternates'] ) && '' !== $document['title'],
		'my-library-is-its-own-unindexed-page-without-catalogue-alternates:' . $pe_path
	);
}

pe_reset_request();
pe_listing_fixture();
pe_request_uri( '/pl/library/' );
$router->override_main_query_for_item( new PE_Query() );
$document = pe_listing_document();
pe_assert( 'https://example.test/pl/library/' === $document['canonical'], 'equivalent-prefixed-listing-is-its-own-canonical' );
pe_assert( $pe_alternates === $document['alternates'], 'prefixed-listing-lists-the-same-alternates' );
pe_assert( false === $document['robots']['noindex'], 'equivalent-prefixed-listing-is-indexable' );
pe_assert( 'pl_PL' === $document['og_locale'] && array( 'en_GB' ) === $document['og_locale_alternates'], 'equivalent-prefixed-listing-names-its-open-graph-locales' );
$pe_items = pe_item_list( $document )['itemListElement'];
pe_assert( 'https://example.test/pl/library/item/alpha/' === $pe_items[0]['url'] && 'Alfa' === $pe_items[0]['name'], 'prefixed-item-list-links-equivalents-under-their-translated-title' );
pe_assert( 'https://example.test/library/item/gamma/' === $pe_items[1]['url'] && 'Item 12' === $pe_items[1]['name'], 'prefixed-item-list-keeps-items-without-an-equivalent-bare' );
pe_assert( 'Catalogue' === $document['title'], 'a-prefixed-listing-without-configured-copy-keeps-the-page-title' );

// The page title has no translation, so a prefixed listing takes its translated heading.
$GLOBALS['pe_presentation']           = array( 'catalogue_name' => 'Research Shelf', 'catalogue_summary' => 'Summary' );
$GLOBALS['pe_presentation_localised'] = array( 'pl' => array( 'catalogue_name' => 'Półka badawcza' ) );
pe_reset_request();
pe_listing_fixture();
pe_request_uri( '/pl/library/' );
$router->override_main_query_for_item( new PE_Query() );
$document = pe_listing_document();
pe_assert( 'Półka badawcza' === $document['title'] && 'Półka badawcza – Test Site' === $document['document_title'], 'a-prefixed-listing-is-titled-by-its-translated-heading' );
pe_assert( 'Półka badawcza' === pe_item_list( $document )['name'], 'a-prefixed-listing-names-its-item-list-by-the-translated-heading' );
foreach ( array( '/pl/library/my-library/' => 'Półka badawcza', '/library/my-library/' => 'Catalogue' ) as $pe_path => $pe_title ) {
	pe_reset_request();
	pe_listing_fixture();
	pe_request_uri( $pe_path );
	$pe_prefixed              = 0 === strpos( $pe_path, '/pl/' );
	$GLOBALS['wp']            = (object) array( 'matched_rule' => $pe_prefixed ? Free_Library_Router::prefixed_view_rule( 'library' ) : '' );
	$GLOBALS['pe_query_vars'] = array_merge( array( 'free_library_view' => 'my-library' ), $pe_prefixed ? array( 'free_library_content_language' => 'pl' ) : array() );
	$router->override_main_query_for_item( new PE_Query() );
	pe_assert( ( $pe_prefixed ? 'pl' : null ) === $router->content_language() && $pe_title === pe_listing_document()['title'], 'my-library-keeps-the-catalogue-title-in-its-language:' . $pe_path );
}
pe_reset_request();
pe_listing_fixture();
pe_request_uri( '/de/library/' );
$router->override_main_query_for_item( new PE_Query() );
pe_assert( 'Catalogue' === pe_listing_document()['title'], 'a-prefixed-listing-with-an-untranslated-heading-keeps-the-page-title' );
pe_reset_request();
pe_listing_fixture();
pe_request_uri( '/library/' );
pe_assert( 'Catalogue – Test Site' === pe_listing_document()['document_title'], 'the-bare-listing-keeps-the-page-title' );
$GLOBALS['pe_presentation']           = null;
$GLOBALS['pe_presentation_localised'] = array();

pe_reset_request();
pe_listing_fixture();
pe_request_uri( '/de/library/' );
$router->override_main_query_for_item( new PE_Query() );
$document = pe_listing_document();
pe_assert( 'de' === $router->content_language(), 'a-non-equivalent-prefixed-listing-is-still-served' );
pe_assert( true === $document['robots']['noindex'] && false === $document['robots']['nofollow'], 'a-non-equivalent-prefixed-listing-is-noindex-follow' );
pe_assert( ! isset( $document['alternates']['de'] ) && $pe_alternates === $document['alternates'], 'a-non-equivalent-prefixed-listing-is-no-alternate' );
pe_assert( ! isset( $document['og_locale'] ), 'a-non-equivalent-prefixed-listing-keeps-the-base-open-graph-locale' );
ob_start();
$router->add_item_meta_tags();
$pe_head = ob_get_clean();
pe_assert( false !== strpos( $pe_head, 'noindex' ) && false === strpos( $pe_head, 'rel="canonical"' ) && false === strpos( $pe_head, 'hreflang' ), 'the-neutral-printer-prints-a-non-equivalent-listing-as-noindex' );

pe_reset_request();
pe_listing_fixture();
pe_request_uri( '/pl/library/' );
$_GET = array( 'fl_page' => '2' );
$router->override_main_query_for_item( new PE_Query() );
$document = pe_listing_document();
pe_assert( 'https://example.test/pl/library/?fl_page=2' === $document['canonical'], 'a-later-prefixed-page-is-its-own-canonical' );
pe_assert( 'https://example.test/pl/library/?fl_page=2' === $document['alternates']['pl'] && 'https://example.test/library/?fl_page=2' === $document['alternates']['x-default'], 'a-later-page-points-at-the-same-page-in-each-language' );

pe_reset_request();
pe_listing_fixture();
pe_request_uri( '/pl/library/' );
$_GET = array( 'q' => 'freedom' );
$router->override_main_query_for_item( new PE_Query() );
pe_assert( true === pe_listing_document()['robots']['noindex'], 'a-filtered-prefixed-listing-keeps-the-noindex-rule' );

pe_reset_request();
pe_listing_fixture();
pe_request_uri( '/library/' );
ob_start();
$router->add_item_meta_tags();
$pe_head = ob_get_clean();
pe_assert( false !== strpos( $pe_head, '<link rel="canonical" href="https://example.test/library/">' ), 'the-neutral-printer-prints-the-bare-listing-canonical' );
pe_assert( false !== strpos( $pe_head, 'hreflang="pl" href="https://example.test/pl/library/"' ) && false !== strpos( $pe_head, 'hreflang="x-default"' ) && false === strpos( $pe_head, 'hreflang="de"' ), 'the-neutral-printer-prints-the-listing-alternates' );

// An equivalent listing is decided per language without walking the catalogue.
pe_reset_request();
$pe_many_rows  = array();
$pe_many_local = array();
for ( $index = 1; $index <= 50; $index++ ) {
	$pe_many_rows[ $index ] = pe_item( $index, 'item-' . $index );
	$pe_many_local[]        = pe_localization( $index, 'pl' );
}
$GLOBALS['pe_item_rows']     = $pe_many_rows;
$GLOBALS['pe_localizations'] = $pe_many_local;
pe_assert( array( 'pl' ) === Free_Library_Public_Equivalents::listing_equivalent_languages(), 'a-language-with-an-indexable-equivalent-has-an-equivalent-listing' );
$pe_item_reads = array_values( array_filter( $GLOBALS['wpdb']->log, static fn( $query ) => false !== strpos( $query, 'wp_free_library_items' ) ) );
pe_assert( 1 === count( $pe_item_reads ) && 1 === preg_match( '/id IN \(1\)/', $pe_item_reads[0] ), 'the-first-candidate-settles-a-language-without-a-catalogue-walk' );
$pe_probe_queries = array_values( array_filter( $GLOBALS['wpdb']->log, static fn( $query ) => false !== strpos( (string) $query, 'SELECT item_id FROM' ) ) );
pe_assert( array() !== $pe_probe_queries, 'the-listing-equivalence-probe-reads-candidates' );
foreach ( $pe_probe_queries as $pe_probe_query ) {
	pe_assert( false !== strpos( $pe_probe_query, 'LIMIT' ) && false !== strpos( $pe_probe_query, 'OFFSET' ), 'the-listing-candidate-probe-is-bounded' );
}
$pe_listing_cache_entries = array_values( array_filter( array_keys( $GLOBALS['pe_public_cache'] ), static fn( $key ) => 0 === strpos( (string) $key, 'listing_equivalent_languages_v1:' ) ) );
pe_assert( 1 === count( $pe_listing_cache_entries ), 'the-listing-equivalence-answer-is-kept-under-the-public-cache-generation' );
$pe_queries = count( $GLOBALS['wpdb']->log );
Free_Library_Public_Equivalents::listing_equivalent_languages();
pe_assert( $pe_queries === count( $GLOBALS['wpdb']->log ), 'listing-equivalence-is-memoised-for-the-request' );

pe_reset_request();
$GLOBALS['pe_item_rows']     = $pe_many_rows;
$GLOBALS['pe_localizations'] = $pe_many_local;
for ( $index = 1; $index <= 49; $index++ ) {
	$GLOBALS['pe_indexability'][ $index ] = array( 'indexable' => false, 'query_failed' => false );
}
pe_assert( array( 'pl' ) === Free_Library_Public_Equivalents::listing_equivalent_languages(), 'a-late-indexable-candidate-still-decides-the-language' );
$pe_item_reads = array_filter( $GLOBALS['wpdb']->log, static fn( $query ) => false !== strpos( $query, 'wp_free_library_items' ) );
pe_assert( count( $pe_item_reads ) <= 6, 'rounds-double-so-unqualified-candidates-cost-few-reads' );

pe_reset_request();
$GLOBALS['pe_item_rows']             = $pe_many_rows;
$GLOBALS['pe_localizations']         = $pe_many_local;
$GLOBALS['wpdb']->fail_localizations = true;
pe_assert( array() === Free_Library_Public_Equivalents::listing_equivalent_languages(), 'a-failed-candidate-read-claims-no-equivalent-listing' );

// LOC-05d. Sitemap: only equivalent prefixed listings.
pe_reset_request();
pe_listing_fixture();
$provider = new Free_Library_Sitemap_Provider();
pe_assert( in_array( 'catalogue-translations', array_keys( $provider->get_object_subtypes() ), true ), 'sitemap-lists-the-catalogue-translation-subtype' );
pe_assert( array( array( 'loc' => 'https://example.test/pl/library/' ) ) === $provider->get_url_list( 1, 'catalogue-translations' ), 'sitemap-lists-only-equivalent-prefixed-listings' );
pe_assert( 1 === $provider->get_max_num_pages( 'catalogue-translations' ) && array() === $provider->get_url_list( 2, 'catalogue-translations' ), 'sitemap-catalogue-translations-have-one-page' );

pe_reset_request();
pe_listing_fixture();
$GLOBALS['pe_localizations'] = array( pe_localization( 11, 'de', 'Beta DE' ) );
$provider = new Free_Library_Sitemap_Provider();
pe_assert( ! in_array( 'catalogue-translations', array_keys( $provider->get_object_subtypes() ), true ) && 0 === $provider->get_max_num_pages( 'catalogue-translations' ), 'sitemap-omits-non-equivalent-prefixed-listings' );

// A transient localization failure must never be cached as "no equivalents".
pe_reset_request();
pe_listing_fixture();
$current_equivalents_memo = new ReflectionProperty( Free_Library_Public_Equivalents::class, 'current_equivalents' );
$current_equivalents_memo->setValue( null, null );
$GLOBALS['wpdb']->fail_localizations = true;
pe_assert( array() === Free_Library_Public_Equivalents::current_equivalents(), 'a-failed-equivalent-read-lists-nothing' );
$current_entries = array_values( array_filter( array_keys( $GLOBALS['pe_public_cache'] ), static fn( $key ) => 0 === strpos( (string) $key, 'current_equivalents_v1:' ) ) );
pe_assert( array() === $current_entries, 'a-failed-equivalent-read-is-not-cached' );
$GLOBALS['wpdb']->fail_localizations = false;
$current_equivalents_memo->setValue( null, null );
pe_assert( array() !== Free_Library_Public_Equivalents::current_equivalents(), 'a-later-equivalent-read-recovers' );
$current_entries = array_values( array_filter( array_keys( $GLOBALS['pe_public_cache'] ), static fn( $key ) => 0 === strpos( (string) $key, 'current_equivalents_v1:' ) ) );
pe_assert( array() !== $current_entries, 'the-completed-equivalent-read-is-cached' );

// LOC-05d. Theme language links on the listing.
pe_reset_request();
pe_request_uri( '/library/' );
$pe_links = $router->filter_theme_language_links( array( 'de' => 'https://example.test/kept/' ), array() );
pe_assert(
	array(
		'de' => 'https://example.test/kept/',
		'en' => 'https://example.test/library/',
		'pl' => 'https://example.test/pl/library/',
	) === $pe_links,
	'theme-links-add-the-bare-and-every-launched-listing-and-keep-existing-links'
);
pe_reset_request();
pe_request_uri( '/de/library/' );
$router->override_main_query_for_item( new PE_Query() );
pe_assert(
	array(
		'en' => 'https://example.test/library/',
		'de' => 'https://example.test/de/library/',
		'pl' => 'https://example.test/pl/library/',
	) === $router->filter_theme_language_links( array(), array() ),
	'theme-links-reach-a-non-equivalent-prefixed-listing'
);
// 2B. An item page links every launched language: its translation where it
// has one, otherwise its own text in that interface; alternates come first.
pe_reset_request();
$GLOBALS['free_library_current_entity'] = array( 'type' => 'item', 'data' => $alpha );
pe_assert(
	array(
		'de' => 'https://example.test/kept/',
		'en' => 'https://example.test/library/item/alpha/',
		'pl' => 'https://example.test/pl/library/item/alpha/',
	) === $router->filter_theme_language_links( array( 'de' => 'https://example.test/kept/' ), array() ),
	'theme-links-reach-the-item-in-every-launched-language-and-keep-existing-links'
);
pe_reset_request();
$GLOBALS['free_library_current_entity'] = array( 'type' => 'item', 'data' => $owned );
pe_assert( array() === $router->filter_theme_language_links( array(), array() ), 'theme-links-leave-an-item-with-no-prefixed-pages-alone' );
pe_reset_request();
$GLOBALS['free_library_current_entity'] = array( 'type' => 'item', 'data' => array_merge( $alpha, array( 'language_code' => 'fr' ) ) );
$pe_links                               = $router->filter_theme_language_links( array(), array() );
pe_assert( 'https://example.test/library/item/alpha/' === ( $pe_links['fr'] ?? null ) && ! isset( $pe_links['en'] ) && 'https://example.test/pl/library/item/alpha/' === ( $pe_links['pl'] ?? null ), 'theme-links-on-a-bare-item-name-only-its-own-language-as-bare' );
$content_language_property->setValue( $router, 'pl' );
$pe_links = $router->filter_theme_language_links( array(), array() );
pe_assert( 'https://example.test/library/item/alpha/' === ( $pe_links['fr'] ?? null ) && 'https://example.test/library/item/alpha/' === ( $pe_links['en'] ?? null ), 'theme-links-under-a-prefix-reach-the-bare-item-in-english-whatever-its-language' );
pe_reset_request();
$GLOBALS['pe_query_vars'] = array( 'free_library_view' => 'my-library' );
$pe_page_id               = $GLOBALS['pe_options']['free_library_page_id'];
$GLOBALS['pe_options']['free_library_page_id'] = 0;
pe_assert( array() === $router->filter_theme_language_links( array(), array() ), 'theme-links-ignore-the-my-library-query-off-the-library-page' );
$GLOBALS['pe_options']['free_library_page_id'] = $pe_page_id;
pe_reset_request();
$GLOBALS['pe_query_vars'] = array( 'free_library_view' => 'my-library' );
pe_assert(
	array(
		'en' => 'https://example.test/library/my-library/',
		'de' => 'https://example.test/de/library/my-library/',
		'pl' => 'https://example.test/pl/library/my-library/',
	) === $router->filter_theme_language_links( array(), array() ),
	'theme-links-reach-my-library-in-every-launched-language'
);
pe_reset_request();
$GLOBALS['free_library_current_entity'] = array( 'type' => 'view', 'data' => array( 'view' => 'reader' ) );
pe_assert( array() === $router->filter_theme_language_links( array(), array() ), 'theme-links-leave-other-library-pages-alone' );
pe_reset_request();
$GLOBALS['pe_404'] = true;
pe_assert( array() === $router->filter_theme_language_links( array(), array() ), 'theme-links-leave-a-404-alone' );
pe_reset_request();
$GLOBALS['pe_feature'] = false;
pe_assert( array() === $router->filter_theme_language_links( array(), array() ), 'theme-links-need-a-launch-set' );
$GLOBALS['pe_feature'] = true;


echo 'Public equivalents contract tests passed (' . (int) $GLOBALS['pe_assertions'] . " assertions).\n";
