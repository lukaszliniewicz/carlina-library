<?php

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'MINUTE_IN_SECONDS', 60 );

$GLOBALS['seo_boundary_assertions'] = 0;
$GLOBALS['seo_boundary_options'] = array(
    'free_library_catalogue_visibility' => 'public',
    'free_library_page_id' => 23,
    'free_library_public_cache_version' => 'seo-test-v1',
);
$GLOBALS['seo_boundary_cache'] = array();
$GLOBALS['seo_boundary_principal_reads'] = 0;
$GLOBALS['seo_boundary_gateway_calls'] = array();
$GLOBALS['seo_boundary_option_reads'] = 0;

class WP_Sitemaps_Provider {
    public $name = '';
}

final class IARF_LMS_Library_Gateway {
    const CONTRACT_VERSION = 1;

    public static function contract_version() {
        $GLOBALS['seo_boundary_gateway_calls'][] = 'contract_version';
        return 1;
    }

    public static function readiness() {
        $GLOBALS['seo_boundary_gateway_calls'][] = 'readiness';
        return array( 'contract_version' => 1, 'ready' => true );
    }

    public static function authorize_projection( $course_id, $action, $user_id = null ) {
        unset( $course_id, $action, $user_id );
        $GLOBALS['seo_boundary_gateway_calls'][] = 'authorize_projection';
        return array( 'decision' => 'deny' );
    }

    public static function canonical_url( $course_id, $user_id = 0 ) {
        unset( $course_id, $user_id );
        $GLOBALS['seo_boundary_gateway_calls'][] = 'canonical_url';
        return array( 'decision' => 'deny' );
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

final class Free_Library_Version_TOC_Service {
    public static $calls = array();
    public static $states = array();

    public function public_state( $version_id, $share_token = '' ) {
        self::$calls[] = array( (int) $version_id, (string) $share_token );
        return self::$states[ (int) $version_id ] ?? array(
            'version_id' => (int) $version_id,
            'state' => 'empty',
            'content_revision' => 0,
            'entries' => array(),
            'source_kind' => '',
            'published_at' => '',
        );
    }
}

final class SEO_Boundary_WPDB {
    public $queries = array();
    public $prepare_calls = array();
    public $last_error = '';
    public $catalogue_reads = 0;
    public $author_reads = 0;
    public $collection_reads = 0;
    public $linked_scans = 0;
    public $fail_catalogue_query = false;
    public $marker_scan_overflow = false;
    public $type_exists = true;
    public $fail_indexability = false;
    public $type_exists_by_item = array();
    public $detail_parent_reads = 0;
    public $fail_detail_parent_query = false;
    public $detail_parent_row = null;
    public $item_count = 4001;
    public $fail_item_count = false;
    public $fail_item_urls = false;
    public $empty_item_urls = false;
    public $author_count = 2001;
    public $collection_count = 1;
    public $fail_author_count = false;
    public $fail_collection_count = false;
    public $fail_collection_index = false;
    public $empty_collection_index = false;
    public $catalogue_offsets = array();
    public $fail_author_urls = false;
    public $empty_author_urls = false;
    public $fail_collection_urls = false;
    public $empty_collection_urls = false;
    public $toc_version_reads = 0;
    public $fail_toc_version_query = false;
    public $toc_version_rows = array();

	/**
	 * Render the finite SQL placeholders consumed by this isolated database double.
	 *
	 * @param string $query SQL template.
	 * @param mixed  ...$args Bound identifiers and values.
	 * @return string Rendered query for fixture dispatch.
	 */
	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$this->prepare_calls[] = array(
			'query' => (string) $query,
			'args'  => array_values( $args ),
		);

		$index = 0;
		return (string) preg_replace_callback(
			'/%[ids]/',
			static function ( $parts ) use ( $args, &$index ) {
				$value = $args[ $index++ ] ?? null;
				if ( '%i' === $parts[0] ) {
					return '`' . str_replace( '`', '``', (string) $value ) . '`';
				}
				return '%d' === $parts[0] ? (string) (int) $value : "'" . addslashes( (string) $value ) . "'";
			},
			$query
		);
	}

    public function get_results( $query, $output = null ) {
        unset( $output );
        $this->last_error = '';
        $query = (string) $query;
        $this->queries[] = $query;

        if ( false !== strpos( $query, 'INNER JOIN wp_free_library_version_tocs toc ON toc.version_id = v.id' ) ) {
            $this->toc_version_reads++;
            if ( $this->fail_toc_version_query ) {
                $this->last_error = 'synthetic TOC candidate database failure';
            }
            return $this->toc_version_rows;
        }

        if ( false !== strpos( $query, 'SELECT id, lms_mode, extra_data' ) ) {
            $this->linked_scans++;
            if ( $this->marker_scan_overflow ) {
                return array_fill( 0, 10001, array( 'id' => 99, 'lms_mode' => 1, 'extra_data' => '{"lms_course_id":99,"lms_sync_mode":"linked","lms_entity_type":"resource"}' ) );
            }
            return array(
                array(
                    'id' => 2,
                    'lms_mode' => 1,
                    'extra_data' => '{"lms_course_id":12,"lms_sync_mode":" Linked ","lms_entity_type":"resource"}',
                ),
            );
        }

		if ( false !== strpos( $query, 'SELECT DISTINCT' ) && false !== strpos( $query, 'i.publisher' ) ) {
            $this->catalogue_reads++;
            $catalogue_limit = 100;
            $catalogue_offset = 0;
            if ( preg_match( '/LIMIT ([0-9]+) OFFSET ([0-9]+)/', $query, $matches ) ) {
                $catalogue_limit = (int) $matches[1];
                $catalogue_offset = (int) $matches[2];
            }
            $this->catalogue_offsets[] = $catalogue_offset;
            if ( $this->fail_catalogue_query ) {
                $this->last_error = 'synthetic catalogue database failure';
                return array();
            }
            $catalogue_rows = array(
                seo_boundary_item( 1, 0, null ),
                seo_boundary_item( 2, 1, array( 'lms_course_id' => 12, 'lms_sync_mode' => 'linked', 'lms_entity_type' => 'resource' ) ),
                seo_boundary_item( 3, 1, array( 'lms_course_id' => 13, 'lms_sync_mode' => 'owned', 'lms_entity_type' => 'course' ) ),
                seo_boundary_item( 4, 1, array( 'lms_course_id' => 14, 'lms_sync_mode' => 'foreign', 'lms_entity_type' => 'course' ) ),
            );
            if ( $catalogue_limit <= 2 ) {
                $catalogue_rows = array(
                    $catalogue_rows[0],
                    $catalogue_rows[1],
                    seo_boundary_item( 5, 0, null ),
                    seo_boundary_item( 6, 1, array( 'lms_course_id' => 12, 'lms_sync_mode' => 'linked', 'lms_entity_type' => 'resource' ) ),
                );
            }
            return array_slice( $catalogue_rows, $catalogue_offset, $catalogue_limit );
        }

        if ( false !== strpos( $query, 'SELECT a.id, a.name, a.slug' ) ) {
            $this->author_reads++;
            return array(
                array(
                    'id' => 31,
                    'name' => 'Public Author',
                    'slug' => 'public-author',
                    'date_modified' => '2026-08-20 10:00:00',
                    'public_item_count' => 2,
                ),
            );
        }

        if ( false !== strpos( $query, 'SELECT id, title, slug, description, date_modified' ) ) {
            $this->collection_reads++;
            if ( $this->fail_collection_index ) {
                $this->last_error = 'synthetic collection index database failure';
                return false;
            }
            if ( $this->empty_collection_index ) {
                return array();
            }
            return array(
                array(
                    'id' => 41,
                    'title' => 'Public Collection',
                    'slug' => 'public-collection',
                    'description' => 'Safe description',
                    'date_modified' => '2026-08-20 11:00:00',
                ),
            );
        }

        if ( false !== strpos( $query, 'SELECT i.id, i.slug, i.date_modified' ) ) {
            if ( $this->fail_item_urls ) {
                $this->last_error = 'synthetic item URL database failure';
                return array(
                    (object) array_merge( seo_boundary_item( 99, 0, null ), array( 'slug' => 'failed-row', 'date_modified' => '2026-08-20 12:00:00' ) ),
                );
            }
            if ( $this->empty_item_urls ) {
                return array();
            }
            return array(
                (object) array_merge( seo_boundary_item( 1, 0, null ), array( 'slug' => 'standalone', 'date_modified' => '2026-08-20 09:00:00' ) ),
                (object) array_merge( seo_boundary_item( 2, 1, array( 'lms_course_id' => 12, 'lms_sync_mode' => 'linked', 'lms_entity_type' => 'resource' ) ), array( 'slug' => 'linked', 'date_modified' => '2026-08-20 10:00:00' ) ),
                (object) array_merge( seo_boundary_item( 3, 1, array( 'lms_course_id' => 13, 'lms_sync_mode' => 'owned', 'lms_entity_type' => 'course' ) ), array( 'slug' => 'owned', 'date_modified' => '2026-08-20 11:00:00' ) ),
                (object) array_merge( seo_boundary_item( 4, 1, array( 'lms_course_id' => 14, 'lms_entity_type' => 'course' ) ), array( 'slug' => 'legacy-owned', 'date_modified' => '2026-08-20 12:00:00' ) ),
                (object) array_merge( seo_boundary_item( 5, 1, array( 'lms_course_id' => 15, 'lms_sync_mode' => 'unknown', 'lms_entity_type' => 'course' ) ), array( 'slug' => 'ambiguous', 'date_modified' => '2026-08-20 13:00:00' ) ),
            );
        }

        if ( false !== strpos( $query, 'SELECT a.slug, MAX(i.date_modified)' ) ) {
            if ( $this->fail_author_urls ) {
                $this->last_error = 'synthetic author URL database failure';
                return array( (object) array( 'slug' => 'partial-author', 'date_modified' => '2026-08-20 10:00:00' ) );
            }
            if ( $this->empty_author_urls ) {
                return array();
            }
            return array( (object) array( 'slug' => 'public-author', 'date_modified' => '2026-08-20 10:00:00' ) );
        }

        if ( false !== strpos( $query, 'SELECT slug, date_modified FROM wp_free_library_collections' ) ) {
            if ( $this->fail_collection_urls ) {
                $this->last_error = 'synthetic collection URL database failure';
                return array( (object) array( 'slug' => 'partial-collection', 'date_modified' => '2026-08-20 11:00:00' ) );
            }
            if ( $this->empty_collection_urls ) {
                return array();
            }
            return array( (object) array( 'slug' => 'public-collection', 'date_modified' => '2026-08-20 11:00:00' ) );
        }

        return array();
    }

    public function get_var( $query ) {
        $this->last_error = '';
        $query = (string) $query;
        $this->queries[] = $query;
        if ( false !== strpos( $query, 'COUNT(DISTINCT a.id)' ) ) {
            if ( $this->fail_author_count ) {
                $this->last_error = 'synthetic author count database failure';
                return null;
            }
            return $this->author_count;
        }
        if ( false !== strpos( $query, 'COUNT(*) FROM wp_free_library_collections' ) ) {
            if ( $this->fail_collection_count ) {
                $this->last_error = 'synthetic collection count database failure';
                return null;
            }
            return $this->collection_count;
        }
        if ( false !== strpos( $query, 'FROM wp_free_library_items i' ) ) {
            if ( $this->fail_item_count ) {
                $this->last_error = 'synthetic item count database failure';
                return null;
            }
            return $this->item_count;
        }
        if ( false !== strpos( $query, 'SELECT COUNT(*)' ) ) return 4001;
        if ( false !== strpos( $query, 'SELECT 1' ) ) {
            if ( $this->fail_indexability ) {
                $this->last_error = 'synthetic indexability database failure';
                return null;
            }
            if ( preg_match( '/tr\.item_id = ([0-9]+)/', $query, $matches ) && array_key_exists( (int) $matches[1], $this->type_exists_by_item ) ) {
                return $this->type_exists_by_item[ (int) $matches[1] ] ? 1 : null;
            }
            return $this->type_exists ? 1 : null;
        }
        return null;
    }

    public function get_row( $query, $output = null ) {
        unset( $output );
        $this->last_error = '';
        $query = (string) $query;
        $this->queries[] = $query;
        if ( false !== strpos( $query, 't_detail_child.is_subsidiary = 1' ) ) {
            $this->detail_parent_reads++;
            if ( $this->fail_detail_parent_query ) {
                $this->last_error = 'synthetic detail-parent database failure';
                return $this->detail_parent_row;
            }
            if ( is_array( $this->detail_parent_row ) && 0 !== (int) ( $this->detail_parent_row['parent_id'] ?? 0 ) ) return null;
            if ( is_object( $this->detail_parent_row ) && 0 !== (int) ( $this->detail_parent_row->parent_id ?? 0 ) ) return null;
            return $this->detail_parent_row;
        }
        return null;
    }
}

function seo_boundary_item( $id, $lms_mode, $extra_data ) {
    return array(
        'id' => (int) $id,
        'parent_id' => 0,
        'language_code' => 'en',
        'title' => 'Item ' . (int) $id,
        'slug' => 'item-' . (int) $id,
        'description' => 'Description',
        'date_display' => '2026',
        'date_start' => null,
        'date_end' => null,
        'publisher_name' => '',
        'thumbnail_id' => 0,
        'thumbnail_gdrive_id' => '',
        'author_id' => 0,
        'status' => 'publish',
        'date_created' => '2026-08-20 10:00:00',
        'date_modified' => '2026-08-20 10:00:00',
        'item_author' => '',
        'book_isbn' => '',
        'book_publication_date' => '',
        'book_publisher' => '',
        'book_page_count' => 0,
        'book_language' => '',
        'article_journal' => '',
        'periodical_issn' => '',
        'periodical_volume' => '',
        'periodical_issue' => '',
        'periodical_pages' => '',
        'is_recommendation' => 0,
        'is_unlisted' => 0,
        'tags' => '',
        'thumbnail_path' => '',
        'og_image_path' => '',
        'og_thumbnail_id' => 0,
        'access_level' => 'public',
        'visibility' => 'public',
        'menu_order' => 0,
        'lms_mode' => $lms_mode,
        'extra_data' => null === $extra_data ? null : json_encode( $extra_data ),
        'publisher' => '',
        'identifier_1' => '',
        'identifier_2' => '',
        'extent' => '',
    );
}

function seo_boundary_assert( $condition, $label ) {
    if ( ! $condition ) {
        fwrite( STDERR, 'FAIL: ' . $label . "\n" );
        exit( 1 );
    }
    $GLOBALS['seo_boundary_assertions']++;
}

function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) { unset( $hook, $callback, $priority, $accepted_args ); }
function get_option( $name, $default = false ) { $GLOBALS['seo_boundary_option_reads']++; return $GLOBALS['seo_boundary_options'][ $name ] ?? $default; }
function add_option( $name, $value, $deprecated = '', $autoload = false ) { unset( $deprecated, $autoload ); $GLOBALS['seo_boundary_options'][ $name ] = $value; return true; }
function is_admin() { return false; }
function is_user_logged_in() { return false; }
function apply_filters( $hook, $value ) { return 'free_library_public_cache_ttl' === $hook && null !== ( $GLOBALS['seo_cache_ttl_override'] ?? null ) ? (int) $GLOBALS['seo_cache_ttl_override'] : $value; }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ); }
function absint( $value ) { return abs( (int) $value ); }
function esc_sql( $value ) { return addslashes( (string) $value ); }
function wp_parse_args( $args, $defaults = array() ) { return array_merge( $defaults, is_array( $args ) ? $args : array() ); }
function wp_json_encode( $value ) { return json_encode( $value ); }
function esc_attr( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ); }
function determine_locale() { return 'en_US'; }
function get_locale() { return 'en_US'; }
function home_url( $path = '' ) { return 'https://example.test/' . ltrim( (string) $path, '/' ); }
function wp_cache_get( $key, $group = '', $force = false, &$found = null ) {
    unset( $force );
    $compound = $group . ':' . $key;
    $found = array_key_exists( $compound, $GLOBALS['seo_boundary_cache'] );
    return $found ? $GLOBALS['seo_boundary_cache'][ $compound ] : false;
}
function wp_cache_set( $key, $value, $group = '', $expiration = 0 ) {
    unset( $expiration );
    $GLOBALS['seo_boundary_cache'][ $group . ':' . $key ] = $value;
    return true;
}
function get_current_user_id() { $GLOBALS['seo_boundary_principal_reads']++; return 0; }
function current_user_can( $capability ) { unset( $capability ); return false; }
function get_permalink( $id ) { return 'https://example.test/library-' . (int) $id . '/'; }
function trailingslashit( $value ) { return rtrim( (string) $value, '/' ) . '/'; }
function user_trailingslashit( $value ) { return trailingslashit( $value ); }

$GLOBALS['wpdb'] = new SEO_Boundary_WPDB();

require_once dirname( __DIR__ ) . '/free-library/includes/free-library-helpers.php';
require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-sitemap-provider.php';

$default_plus_icon = '<svg class="free-library-icon free-library-icon-plus" xmlns="http://www.w3.org/2000/svg" width="1em" height="1em" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M5 12h14" /><path d="M12 5v14" /></svg>';
$owned_plus_icon = free_library_render_lucide_icon( 'plus' );
seo_boundary_assert( $default_plus_icon === $owned_plus_icon, 'lucide-icon-retains-the-existing-default-markup-and-attributes' );

$lucide_icon = free_library_render_lucide_icon(
    'plus"><script>alert(1)</script>',
    'custom-icon & <marker>',
    array(
        'aria-label' => 'Add <script>alert("x")</script>',
        'data-testid' => 'icon-plus',
        'onload' => 'alert(1)',
        'onerror' => 'alert(2)',
        'style' => 'color:red',
        'href' => 'javascript:alert(3)',
        'xlink:href' => 'javascript:alert(4)',
        'xmlns:evil' => 'http://evil.test/',
        'aria--label' => 'malformed',
        'data--test' => 'malformed',
        'data:evil' => 'malformed',
        '"><script' => 'tag-breaking',
    )
);
seo_boundary_assert( false !== strpos( $lucide_icon, 'free-library-icon-book-alt custom-icon &amp; &lt;marker&gt;' ), 'lucide-icon-hostile-name-falls-back-and-class-values-are-escaped' );
seo_boundary_assert( false !== strpos( $lucide_icon, 'aria-label="Add &lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;"' ), 'lucide-icon-escapes-hostile-attribute-values' );
seo_boundary_assert( false !== strpos( $lucide_icon, 'data-testid="icon-plus"' ), 'lucide-icon-retains-safe-data-attributes' );
foreach ( array( ' onload=', ' onerror=', ' style=', ' href=', ' xlink:href=', ' xmlns:evil=', ' aria--label=', ' data--test=', ' data:evil=', '<script' ) as $forbidden_attr ) {
    seo_boundary_assert( false === strpos( $lucide_icon, $forbidden_attr ), 'lucide-icon-rejects-' . trim( $forbidden_attr ) . '-attributes' );
}
$icons_to_verify = array( 'hostile-fallback' => $lucide_icon );
foreach ( array( 'admin-links', 'arrow-left-alt', 'book-alt', 'download', 'edit', 'external', 'plus', 'shortcode', 'trash', 'upload', 'video-alt3', 'wordpress' ) as $trusted_icon_name ) {
    $icons_to_verify[ $trusted_icon_name ] = free_library_render_lucide_icon( $trusted_icon_name );
}
foreach ( $icons_to_verify as $trusted_icon_name => $trusted_icon ) {
    seo_boundary_assert( 1 === substr_count( $trusted_icon, '<svg' ) && 1 === substr_count( $trusted_icon, '</svg>' ), 'lucide-icon-' . $trusted_icon_name . '-emits-one-svg-boundary' );
    $lucide_children = preg_replace( '/\A<svg\b[^>]*>|<\/svg>\z/', '', $trusted_icon );
    $child_elements = array();
    $child_count = is_string( $lucide_children )
        ? preg_match_all( '/<(path|rect|circle)\b([^>]*)\/>/', $lucide_children, $child_elements, PREG_SET_ORDER )
        : false;
    $children_are_safe = is_string( $lucide_children ) && false !== $child_count && $child_count > 0;
    $reconstructed_children = '';
    $allowed_child_attrs = array(
        'path' => array( 'd' => true ),
        'rect' => array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true ),
        'circle' => array( 'cx' => true, 'cy' => true, 'r' => true ),
    );
    if ( $children_are_safe ) {
        foreach ( $child_elements as $child_element ) {
            $reconstructed_children .= $child_element[0];
            $tag_name = $child_element[1];
            $attribute_text = rtrim( $child_element[2] );
            $attribute_matches = array();
            $attribute_count = preg_match_all( '/\s+([a-z][a-z0-9-]*)="([^"]*)"/', $attribute_text, $attribute_matches, PREG_SET_ORDER );
            $reconstructed_attributes = '';
            $seen_attributes = array();
            if ( false === $attribute_count ) {
                $children_are_safe = false;
                continue;
            }
            foreach ( $attribute_matches as $attribute_match ) {
                $attribute_name = $attribute_match[1];
                if ( isset( $seen_attributes[ $attribute_name ] ) || ! isset( $allowed_child_attrs[ $tag_name ][ $attribute_name ] ) ) {
                    $children_are_safe = false;
                }
                $seen_attributes[ $attribute_name ] = true;
                $reconstructed_attributes .= $attribute_match[0];
            }
            if ( $reconstructed_attributes !== $attribute_text ) {
                $children_are_safe = false;
            }
        }
    }
    seo_boundary_assert( $children_are_safe && $reconstructed_children === $lucide_children, 'lucide-icon-' . $trusted_icon_name . '-children-have-only-fully-parsed-safe-attributes' );
}

$ownership = free_library_library_owned_discovery_sql( 'i' );
seo_boundary_assert( 1 === $GLOBALS['wpdb']->linked_scans && false !== strpos( $ownership, 'i.id IN (2)' ), 'seo-boundary-normalized-linked-markers-enter-the-bounded-allowlist' );
seo_boundary_assert( false !== strpos( $ownership, "NOT LIKE '%lms_course_id%'" ) && false !== strpos( $ownership, "NOT LIKE '%lms_sync_mode%'" ), 'seo-boundary-standalone-base-fails-closed-on-any-LMS-marker-hint' );
$ownership_again = free_library_library_owned_discovery_sql( 'j' );
seo_boundary_assert( 1 === $GLOBALS['wpdb']->linked_scans && false !== strpos( $ownership_again, 'j.id IN (2)' ), 'seo-boundary-marker-scan-is-memoised-across-discovery-callers' );
seo_boundary_assert( false === free_library_public_cache_get( free_library_public_cache_key( 'lms_marker_kinds_v1' ) ), 'seo-boundary-marker-answer-is-never-kept-across-requests' );
$marker_scan_queries = array_values( array_filter( $GLOBALS['wpdb']->queries, static function( $query ) { return false !== strpos( (string) $query, 'SELECT id, lms_mode, extra_data' ); } ) );
seo_boundary_assert( 1 === count( $marker_scan_queries ) && false !== strpos( $marker_scan_queries[0], 'LIMIT 10001' ), 'seo-boundary-discovery-marker-scan-is-bounded' );

$catalogue_args = array(
    'limit' => 999,
    'author_id' => 31,
    'collection_id' => 41,
    'exclude_recommendations' => true,
    'top_level' => true,
);
wp_cache_set(
    free_library_public_cache_key( 'seo_catalogue_v3', $catalogue_args ),
    array(
        'items' => array( seo_boundary_item( 999, 1, array( 'lms_course_id' => 999, 'lms_sync_mode' => 'owned', 'lms_entity_type' => 'course' ) ) ),
        'query_failed' => false,
        'cache_hit' => false,
    ),
    free_library_public_cache_group(),
    60
);
$rows = free_library_get_public_catalogue_items_for_seo( $catalogue_args );
seo_boundary_assert( array( 1, 2 ) === array_column( $rows, 'id' ), 'seo-boundary-post-filter-retains-only-standalone-and-linked-records-even-if-SQL-returns-more' );
seo_boundary_assert( 1 === $GLOBALS['wpdb']->catalogue_reads, 'seo-boundary-catalogue-index-ignores-the-pre-spec-v2-cache-envelope' );
seo_boundary_assert( 1 === $GLOBALS['wpdb']->catalogue_reads, 'seo-boundary-performs-one-catalogue-read-before-caching' );
$catalogue_result = free_library_get_public_catalogue_items_for_seo_result( $catalogue_args );
seo_boundary_assert( $rows === $catalogue_result['items'], 'seo-boundary-result-envelope-retains-the-wrapper-items' );
seo_boundary_assert( false === $catalogue_result['query_failed'] && true === $catalogue_result['cache_hit'], 'seo-boundary-cache-hit-is-an-explicit-clean-result' );
$GLOBALS['wpdb']->last_error = 'stale ambient catalogue error';
$cached_result_with_stale_error = free_library_get_public_catalogue_items_for_seo_result(
    array(
        'limit' => 999,
        'author_id' => 31,
        'collection_id' => 41,
        'exclude_recommendations' => true,
        'top_level' => true,
    )
);
seo_boundary_assert( false === $cached_result_with_stale_error['query_failed'] && true === $cached_result_with_stale_error['cache_hit'], 'seo-boundary-stale-ambient-error-does-not-poison-a-cache-hit' );
seo_boundary_assert( 'stale ambient catalogue error' === $GLOBALS['wpdb']->last_error, 'seo-boundary-cache-hit-performs-no-database-query' );
$catalogue_sql = implode( "\n", $GLOBALS['wpdb']->queries );
foreach ( array( "i.status = 'publish'", "i.visibility = 'public'", 'i.is_unlisted = 0', 't_author_direct.show_in_catalogue = 1', 't_author_direct.is_subsidiary = 0', 'i.parent_id = 0', 'i.is_recommendation = 0', 'ar_public.author_id = 31', 'cr_public.collection_id = 41', 'LIMIT 100' ) as $required_sql ) {
    seo_boundary_assert( false !== strpos( $catalogue_sql, $required_sql ), 'seo-boundary-catalogue-SQL-requires-' . $required_sql );
}

$cached_rows = free_library_get_public_catalogue_items_for_seo(
    array(
        'limit' => 999,
        'author_id' => 31,
        'collection_id' => 41,
        'exclude_recommendations' => true,
        'top_level' => true,
    )
);
seo_boundary_assert( $rows === $cached_rows && 1 === $GLOBALS['wpdb']->catalogue_reads, 'seo-boundary-identical-anonymous-query-reuses-the-versioned-public-cache' );

$catalogue_page_prepare_before = count( $GLOBALS['wpdb']->prepare_calls );
$catalogue_page_reads_before = $GLOBALS['wpdb']->catalogue_reads;
$catalogue_page_one_args = array(
    'limit'     => 2,
    'offset'    => 0,
    'top_level' => false,
);
$catalogue_page_one = free_library_get_public_catalogue_items_for_seo_result( $catalogue_page_one_args );
$catalogue_page_two = free_library_get_public_catalogue_items_for_seo_result(
    array(
        'limit'     => 2,
        'offset'    => 2,
        'top_level' => false,
    )
);
seo_boundary_assert( array( 1, 2 ) === array_column( $catalogue_page_one['items'], 'id' ), 'seo-boundary-catalogue-result-page-one-uses-the-first-offset-window' );
seo_boundary_assert( array( 5, 6 ) === array_column( $catalogue_page_two['items'], 'id' ), 'seo-boundary-catalogue-result-page-two-uses-the-bound-offset-window' );
seo_boundary_assert( false === $catalogue_page_one['query_failed'] && false === $catalogue_page_two['query_failed'], 'seo-boundary-catalogue-result-pages-are-clean' );
seo_boundary_assert( $catalogue_page_reads_before + 2 === $GLOBALS['wpdb']->catalogue_reads, 'seo-boundary-catalogue-result-pages-have-isolated-cache-entries' );
$catalogue_page_prepare_calls = array_values( array_filter(
    array_slice( $GLOBALS['wpdb']->prepare_calls, $catalogue_page_prepare_before ),
    static function ( $prepare_call ) {
        return false !== strpos( $prepare_call['query'], 'SELECT DISTINCT' );
    }
) );
seo_boundary_assert( 2 === count( $catalogue_page_prepare_calls ), 'seo-boundary-catalogue-result-pages-each-prepare-one-query' );
seo_boundary_assert( array( 2, 0 ) === $catalogue_page_prepare_calls[0]['args'], 'seo-boundary-catalogue-result-page-one-binds-a-zero-offset' );
seo_boundary_assert( array( 2, 2 ) === $catalogue_page_prepare_calls[1]['args'], 'seo-boundary-catalogue-result-page-two-binds-a-nonzero-offset' );
seo_boundary_assert( false !== strpos( $catalogue_page_prepare_calls[0]['query'], 'LIMIT %d OFFSET %d' ), 'seo-boundary-catalogue-result-query-retains-typed-offset-placeholders' );
$catalogue_page_one_cached = free_library_get_public_catalogue_items_for_seo_result( $catalogue_page_one_args );
seo_boundary_assert( true === $catalogue_page_one_cached['cache_hit'] && $catalogue_page_one['items'] === $catalogue_page_one_cached['items'], 'seo-boundary-catalogue-result-page-one-reuses-only-its-own-cache-entry' );
seo_boundary_assert( $catalogue_page_reads_before + 2 === $GLOBALS['wpdb']->catalogue_reads, 'seo-boundary-catalogue-result-page-cache-hit-performs-no-query' );

$offset_spec = Free_Library_Policy_Service::begin_anonymous_index_query( array( 'top_level' => false ) );
$negative_offset_item_query = $offset_spec->item_query( 2, -10 );
$large_offset_author_query = $offset_spec->author_query( 2, PHP_INT_MAX );
seo_boundary_assert( array( 2, 0 ) === array_slice( $negative_offset_item_query['params'], -2 ), 'seo-boundary-item-query-clamps-negative-offset-to-zero' );
seo_boundary_assert( array( 2, PHP_INT_MAX - 100 ) === array_slice( $large_offset_author_query['params'], -2 ), 'seo-boundary-author-query-clamps-large-offset-to-the-safe-integer-bound' );

$filtered_spec  = Free_Library_Policy_Service::begin_anonymous_index_query(
    array(
        'author_id' => 31,
        'collection_id' => 41,
        'exclude_recommendations' => true,
        'top_level' => true,
    )
);
$filtered_items = $filtered_spec->item_query( 10, 0 );
$filtered_count = $filtered_spec->item_count_query();
seo_boundary_assert( array( 31, 41, 10, 0 ) === $filtered_items['params'], 'the filtered listing binds its author, collection and window in order' );
seo_boundary_assert( array( 31, 41 ) === $filtered_count['params'], 'the filtered count binds the same author and collection values as the listing' );
foreach ( array( 'i.parent_id = 0', 'i.is_recommendation = 0', 'ar_public.author_id = %d', 'cr_public.collection_id = %d', 'p_author_parent' ) as $shared_predicate ) {
    seo_boundary_assert( false !== strpos( $filtered_count['sql'], $shared_predicate ), 'the filtered count applies the listing predicate ' . $shared_predicate );
}
seo_boundary_assert( false !== strpos( $filtered_count['sql'], 'COUNT(DISTINCT i.id)' ), 'the joined filtered count counts distinct items' );

$part_extent_selection = explode( 'FROM', $negative_offset_item_query['sql'], 2 )[0];
preg_match_all( '/\bi\.([a-z_0-9]+)\b/', $part_extent_selection, $part_extent_selected_columns );
seo_boundary_assert( in_array( 'language_code', $part_extent_selected_columns[1], true ), 'anonymous-query-selects-the-canonical-item-language' );
seo_boundary_assert( ! in_array( 'book_language', $part_extent_selected_columns[1], true ), 'anonymous-query-does-not-select-the-retired-book-language-column' );
foreach ( array( 'part_detail_1', 'part_detail_2', 'extent' ) as $canonical_column ) {
	seo_boundary_assert( 1 === count( array_keys( $part_extent_selected_columns[1], $canonical_column, true ) ), 'anonymous-query-selects-each-canonical-part-extent-field-once' );
}
foreach ( array( 'periodical_volume', 'periodical_issue', 'periodical_pages', 'book_page_count' ) as $retired_column ) {
	seo_boundary_assert( ! in_array( $retired_column, $part_extent_selected_columns[1], true ), 'anonymous-query-does-not-project-retired-part-extent-columns' );
}
foreach ( array( 'identifier_1', 'identifier_2' ) as $canonical_identifier ) {
	seo_boundary_assert( 1 === count( array_keys( $part_extent_selected_columns[1], $canonical_identifier, true ) ), 'anonymous-query-selects-each-canonical-identifier-once' );
}
seo_boundary_assert( ! in_array( 'periodical_issn', $part_extent_selected_columns[1], true ), 'anonymous-query-does-not-select-the-retired-ISSN-column' );
seo_boundary_assert( ! in_array( 'book_isbn', $part_extent_selected_columns[1], true ), 'anonymous-query-does-not-select-the-retired-ISBN-column' );

$failure_args = array(
    'limit' => 7,
    'author_id' => 32,
    'collection_id' => 0,
    'exclude_recommendations' => false,
    'top_level' => false,
);
$legacy_cache_key = free_library_public_cache_key( 'seo_catalogue', $failure_args );
wp_cache_set( $legacy_cache_key, array(), free_library_public_cache_group(), 60 );
$GLOBALS['wpdb']->fail_catalogue_query = true;
$failed_catalogue_result = free_library_get_public_catalogue_items_for_seo_result( $failure_args );
seo_boundary_assert( array() === $failed_catalogue_result['items'] && true === $failed_catalogue_result['query_failed'] && false === $failed_catalogue_result['cache_hit'], 'seo-boundary-catalogue-query-failure-is-distinct-from-a-clean-empty-result' );
$failed_catalogue_reads = $GLOBALS['wpdb']->catalogue_reads;
seo_boundary_assert( false === free_library_public_cache_get( free_library_public_cache_key( 'seo_catalogue_v5', $failure_args ) ), 'seo-boundary-catalogue-failure-is-not-cached-in-the-new-result-namespace' );
$GLOBALS['wpdb']->fail_catalogue_query = false;
$healthy_catalogue_result = free_library_get_public_catalogue_items_for_seo_result( $failure_args );
seo_boundary_assert( false === $healthy_catalogue_result['query_failed'] && false === $healthy_catalogue_result['cache_hit'] && ! empty( $healthy_catalogue_result['items'] ), 'seo-boundary-healthy-retry-requeries-after-a-failed-catalogue-operation' );
seo_boundary_assert( $GLOBALS['wpdb']->catalogue_reads === $failed_catalogue_reads + 1, 'seo-boundary-failed-catalogue-operation-does-not-suppress-the-next-query' );
$healthy_wrapper_rows = free_library_get_public_catalogue_items_for_seo( $failure_args );
seo_boundary_assert( $healthy_catalogue_result['items'] === $healthy_wrapper_rows, 'seo-boundary-legacy-catalogue-wrapper-returns-only-items' );
seo_boundary_assert( $GLOBALS['wpdb']->catalogue_reads === $failed_catalogue_reads + 1, 'seo-boundary-wrapper-reuses-the-clean-result-cache' );
$author_attribution_queries = array_values( array_filter(
    $GLOBALS['wpdb']->queries,
    static function( $query ) {
        return false !== strpos( (string) $query, 'ar_public.author_id = 32' );
    }
) );
seo_boundary_assert( ! empty( $author_attribution_queries ), 'seo-boundary-author-item-query-is-observable' );
$author_attribution_sql = end( $author_attribution_queries );
foreach ( array(
    't_author_direct.show_in_catalogue = 1',
    't_author_direct.is_subsidiary = 0',
    'i.parent_id > 0',
    't_author_child.is_subsidiary = 1',
    'p_author_parent.id = i.parent_id',
    'p_author_parent.parent_id = 0',
    "p_author_parent.status = 'publish'",
    "p_author_parent.visibility = 'public'",
    'p_author_parent.is_unlisted = 0',
    't_author_parent.show_in_catalogue = 1',
    't_author_parent.is_subsidiary = 0',
) as $attribution_sql_fragment ) {
    seo_boundary_assert( false !== strpos( $author_attribution_sql, $attribution_sql_fragment ), 'seo-boundary-author-attribution-requires-' . $attribution_sql_fragment );
}

$legacy_author_cache_key = free_library_public_cache_key( 'seo_authors_v2', array( 'limit' => 500 ) );
wp_cache_set(
    $legacy_author_cache_key,
    array( array( 'id' => 999, 'name' => 'Legacy unsafe cache', 'slug' => 'legacy-unsafe-cache' ) ),
    free_library_public_cache_group(),
    60
);
$authors = free_library_get_public_authors_for_seo( 9999 );
$collections = free_library_get_public_collections_for_seo( 9999 );
seo_boundary_assert( array( 'id', 'name', 'slug', 'date_modified', 'public_item_count' ) === array_keys( $authors[0] ), 'seo-boundary-author-index-projects-only-the-least-data-public-shape' );
seo_boundary_assert( 31 === $authors[0]['id'] && 1 === $GLOBALS['wpdb']->author_reads, 'seo-boundary-author-index-ignores-the-pre-policy-raw-cache-namespace' );
$cached_author_result = free_library_get_public_authors_for_seo_result( 500 );
seo_boundary_assert( true === $cached_author_result['cache_hit'] && $authors === $cached_author_result['authors'] && 1 === $GLOBALS['wpdb']->author_reads, 'seo-boundary-author-index-reuses-only-the-versioned-clean-envelope' );
$author_scope = Free_Library_Policy_Service::begin_anonymous_index_query( array( 'top_level' => false ) );
$author_exists_sql = $author_scope->author_exists_predicate( 'wp_free_library_authors;DROP TABLE nope' );
seo_boundary_assert( false !== strpos( $author_exists_sql, 'ar_public.author_id = wp_free_library_authorsDROPTABLEnope.id' ), 'seo-boundary-author-exists-predicate-sanitizes-the-outer-alias' );
seo_boundary_assert( false !== strpos( $author_exists_sql, 't_author_child.is_subsidiary = 1' ) && false !== strpos( $author_exists_sql, 'p_author_parent.id = i.parent_id' ), 'seo-boundary-author-REST-index-predicate-reuses-subsidiary-parent-attribution' );
seo_boundary_assert( array( 'id', 'title', 'slug', 'description', 'date_modified' ) === array_keys( $collections[0] ), 'seo-boundary-collection-index-projects-only-the-least-data-public-shape' );
$collection_failure_limit = 499;
$collection_failure_reads = $GLOBALS['wpdb']->collection_reads;
$GLOBALS['wpdb']->fail_collection_index = true;
$failed_collection_index = free_library_get_public_collections_for_seo( $collection_failure_limit );
seo_boundary_assert( array() === $failed_collection_index, 'seo-boundary-collection-index-nonarray-database-failure-returns-empty' );
seo_boundary_assert( $collection_failure_reads + 1 === $GLOBALS['wpdb']->collection_reads, 'seo-boundary-collection-index-failure-performs-one-read' );
seo_boundary_assert( false === free_library_public_cache_get( free_library_public_cache_key( 'seo_collections_v2', array( 'limit' => $collection_failure_limit ) ) ), 'seo-boundary-collection-index-failure-is-not-cached' );
$GLOBALS['wpdb']->fail_collection_index = false;
$recovered_collection_index = free_library_get_public_collections_for_seo( $collection_failure_limit );
seo_boundary_assert( ! empty( $recovered_collection_index ) && $collection_failure_reads + 2 === $GLOBALS['wpdb']->collection_reads, 'seo-boundary-collection-index-requeries-and-recovers-after-failure' );
$recovered_collection_index_cached = free_library_get_public_collections_for_seo( $collection_failure_limit );
seo_boundary_assert( $recovered_collection_index === $recovered_collection_index_cached && $collection_failure_reads + 2 === $GLOBALS['wpdb']->collection_reads, 'seo-boundary-collection-index-reuses-only-the-recovered-clean-cache' );
$empty_collection_limit = 498;
$GLOBALS['wpdb']->empty_collection_index = true;
$empty_collection_index = free_library_get_public_collections_for_seo( $empty_collection_limit );
seo_boundary_assert( array() === $empty_collection_index, 'seo-boundary-collection-index-healthy-empty-result-is-empty' );
seo_boundary_assert( array() === free_library_public_cache_get( free_library_public_cache_key( 'seo_collections_v2', array( 'limit' => $empty_collection_limit ) ) ), 'seo-boundary-collection-index-healthy-empty-result-is-cacheable' );
$GLOBALS['wpdb']->empty_collection_index = false;
$empty_collection_index_cached = free_library_get_public_collections_for_seo( $empty_collection_limit );
seo_boundary_assert( array() === $empty_collection_index_cached && $collection_failure_reads + 3 === $GLOBALS['wpdb']->collection_reads, 'seo-boundary-collection-index-cached-empty-result-does-not-requery' );
$all_sql = implode( "\n", $GLOBALS['wpdb']->queries );
seo_boundary_assert( false !== strpos( $all_sql, 'LIMIT 500' ), 'seo-boundary-author-and-collection-index-limits-are-bounded' );
seo_boundary_assert( false !== strpos( $all_sql, "WHERE visibility = 'public'" ), 'seo-boundary-collection-index-is-public-only' );
$bounded_marker_queries = array_values( array_filter(
    $GLOBALS['wpdb']->queries,
    static function( $query ) {
        return false !== strpos( (string) $query, 'LIMIT 10001' );
    }
) );
seo_boundary_assert(
    2 === count( $bounded_marker_queries )
        && 1 === count( array_filter(
            $bounded_marker_queries,
            static function( $query ) {
                return false !== strpos( (string) $query, 'REGEXP' )
                    && false !== strpos( (string) $query, 'linked[[:space:]]*' )
                    && false === strpos( (string) $query, "LIKE '%lms_course_id%'" );
            }
        ) ),
    'seo-boundary-anonymous-index-and-discovery-marker-scans-are-bounded-and-the-index-scan-is-normalized'
);

// Aggregate anonymous readers must not consult the actor-sensitive policy or
// the LMS gateway, even when an authenticated/editor-like test harness exists.
$GLOBALS['seo_boundary_principal_reads'] = 0;
$GLOBALS['seo_boundary_gateway_calls'] = array();
$aggregate_isolation_result = free_library_get_public_catalogue_items_for_seo_result(
    array(
        'limit'                   => 13,
        'author_id'               => 31,
        'collection_id'           => 41,
        'exclude_recommendations' => false,
        'top_level'               => false,
    )
);
seo_boundary_assert( false === $aggregate_isolation_result['query_failed'], 'seo-boundary-aggregate-anonymous-query-is-clean' );
seo_boundary_assert( 0 === $GLOBALS['seo_boundary_principal_reads'], 'seo-boundary-aggregate-anonymous-query-never-reads-the-principal' );
seo_boundary_assert( array() === $GLOBALS['seo_boundary_gateway_calls'], 'seo-boundary-aggregate-anonymous-query-never-calls-the-LMS-gateway' );
$author_result = free_library_get_public_authors_for_seo_result( 17 );
seo_boundary_assert( array( 'authors', 'query_failed', 'cache_hit' ) === array_keys( $author_result ), 'seo-boundary-author-reader-has-an-explicit-operation-envelope' );
seo_boundary_assert( false === $author_result['query_failed'], 'seo-boundary-author-reader-reports-a-clean-result' );

// An over-limit marker scan fails closed and cannot poison the public cache.
$marker_scan_reflection = new ReflectionProperty( 'Free_Library_Anonymous_Index_Query_Spec', 'marker_scan' );
$marker_scan_reflection->setValue( null, null );
$GLOBALS['wpdb']->marker_scan_overflow = true;
$overflow_args = array( 'limit' => 14, 'author_id' => 32, 'collection_id' => 0, 'top_level' => false );
$overflow_result = free_library_get_public_catalogue_items_for_seo_result( $overflow_args );
seo_boundary_assert( true === $overflow_result['query_failed'] && array() === $overflow_result['items'], 'seo-boundary-over-limit-marker-scan-fails-closed' );
seo_boundary_assert( false === free_library_public_cache_get( free_library_public_cache_key( 'seo_catalogue_v5', $overflow_args ) ), 'seo-boundary-marker-scan-failure-is-not-cached' );
$GLOBALS['wpdb']->marker_scan_overflow = false;
$marker_scan_reflection->setValue( null, null );

$public_item = (object) seo_boundary_item( 71, 0, null );

$index_query_count_before = count( $GLOBALS['wpdb']->queries );
$index_prepare_count_before = count( $GLOBALS['wpdb']->prepare_calls );
$GLOBALS['seo_boundary_principal_reads'] = 0;
$GLOBALS['seo_boundary_gateway_calls'] = array();
$GLOBALS['seo_boundary_option_reads'] = 0;
$public_index_decision = Free_Library_Policy_Service::decide_item_index( $public_item );
seo_boundary_assert(
    array( 'schema_version', 'allowed', 'operation', 'subject', 'principal', 'factors', 'reason', 'credential', 'cache', 'authority' ) === array_keys( $public_index_decision ),
    'seo-boundary-index-policy-uses-the-stable-envelope-shape'
);
seo_boundary_assert( true === $public_index_decision['allowed'] && 'index' === $public_index_decision['operation'], 'seo-boundary-index-policy-allows-a-public-primary-typed-item' );
seo_boundary_assert( array( 'kind' => 'item', 'id' => 71 ) === $public_index_decision['subject'], 'seo-boundary-index-policy-keeps-the-item-reference' );
seo_boundary_assert( array( 'kind' => 'anonymous' ) === $public_index_decision['principal'], 'seo-boundary-index-policy-is-explicitly-anonymous' );
seo_boundary_assert(
    array(
        'legacy_access_type' => 'index',
        'projection_kind'    => 'standalone',
        'visibility'         => 'public',
        'access_level'       => 'public',
        'credential_present' => false,
    ) === $public_index_decision['factors'],
    'seo-boundary-index-policy-exposes-only-redacted-index-factors'
);
seo_boundary_assert( array( 'code' => 'item_index_allowed' ) === $public_index_decision['reason'], 'seo-boundary-index-policy-has-a-stable-allow-reason' );
seo_boundary_assert( array( 'kind' => 'none', 'present' => false ) === $public_index_decision['credential'], 'seo-boundary-index-policy-has-no-credential' );
seo_boundary_assert( array( 'scope' => 'none' ) === $public_index_decision['cache'], 'seo-boundary-index-policy-has-no-cache-scope' );
seo_boundary_assert( 'canonical_policy_service.item_index' === $public_index_decision['authority'], 'seo-boundary-index-policy-identifies-its-canonical-authority' );
seo_boundary_assert( 1 === count( $GLOBALS['wpdb']->queries ) - $index_query_count_before && 1 === count( $GLOBALS['wpdb']->prepare_calls ) - $index_prepare_count_before, 'seo-boundary-index-policy-retains-one-primary-type-read' );
seo_boundary_assert( 0 === $GLOBALS['seo_boundary_principal_reads'] && array() === $GLOBALS['seo_boundary_gateway_calls'] && 0 === $GLOBALS['seo_boundary_option_reads'], 'seo-boundary-index-policy-never-reads-a-principal-option-or-LMS-gateway-for-explicit-public-access' );

$index_precondition_cases = array(
    array( 'item' => null, 'reason' => 'item_index_invalid_item', 'label' => 'invalid-item' ),
    array( 'item' => (object) array( 'id' => 0 ), 'reason' => 'item_index_invalid_item', 'label' => 'zero-id' ),
    array( 'item' => (object) array_merge( (array) $public_item, array( 'status' => 'draft' ) ), 'reason' => 'item_index_not_published', 'label' => 'draft' ),
    array( 'item' => (object) array_merge( (array) $public_item, array( 'visibility' => 'private' ) ), 'reason' => 'item_index_not_public', 'label' => 'private' ),
    array( 'item' => (object) array_merge( (array) $public_item, array( 'is_unlisted' => 1 ) ), 'reason' => 'item_index_unlisted', 'label' => 'unlisted' ),
    array( 'item' => (object) array_merge( (array) $public_item, array( 'access_level' => 'members_only' ) ), 'reason' => 'item_index_members_only', 'label' => 'members-only' ),
);
foreach ( $index_precondition_cases as $index_precondition_case ) {
    $index_queries_before_case = count( $GLOBALS['wpdb']->queries );
    $index_decision = Free_Library_Policy_Service::decide_item_index( $index_precondition_case['item'] );
    seo_boundary_assert( false === $index_decision['allowed'] && array( 'code' => $index_precondition_case['reason'] ) === $index_decision['reason'], 'seo-boundary-index-policy-denies-' . $index_precondition_case['label'] . '-with-a-stable-reason' );
    seo_boundary_assert( $index_queries_before_case === count( $GLOBALS['wpdb']->queries ), 'seo-boundary-index-policy-' . $index_precondition_case['label'] . '-does-not-read-primary-types' );
}

$GLOBALS['wpdb']->last_error = 'stale ambient indexability error';
$early_indexability_result = Free_Library_Policy_Service::decide_item_index( (object) array_merge( (array) $public_item, array( 'status' => 'draft' ) ) );
seo_boundary_assert( false === $early_indexability_result['allowed'] && 'item_index_not_published' === $early_indexability_result['reason']['code'], 'seo-boundary-indexability-precondition-is-a-clean-negative-result' );
seo_boundary_assert( 'stale ambient indexability error' === $GLOBALS['wpdb']->last_error, 'seo-boundary-indexability-early-return-ignores-stale-ambient-db-state' );
$GLOBALS['wpdb']->fail_indexability = true;
$failed_indexability_result = Free_Library_Policy_Service::decide_item_index( $public_item );
seo_boundary_assert( false === $failed_indexability_result['allowed'] && 'item_index_query_failed' === $failed_indexability_result['reason']['code'], 'seo-boundary-indexability-query-failure-is-explicit' );
$GLOBALS['wpdb']->fail_indexability = false;
seo_boundary_assert( false === Free_Library_Policy_Service::decide_item_index( (object) seo_boundary_item( 72, 1, array( 'lms_course_id' => 72, 'lms_sync_mode' => 'owned', 'lms_entity_type' => 'course' ) ) )['allowed'], 'seo-boundary-LMS-owned-item-is-not-Library-indexable' );
$missing_mode_index_decision = Free_Library_Policy_Service::decide_item_index( (object) seo_boundary_item( 73, 1, array( 'lms_course_id' => 73, 'lms_entity_type' => 'course' ) ) );
seo_boundary_assert( false === $missing_mode_index_decision['allowed'] && array( 'code' => 'item_index_lms_ambiguous' ) === $missing_mode_index_decision['reason'], 'seo-boundary-missing-mode-LMS-item-is-not-indexable-with-a-distinct-reason' );
$ambiguous_index_decision = Free_Library_Policy_Service::decide_item_index( (object) seo_boundary_item( 74, 1, array( 'lms_course_id' => 74, 'lms_sync_mode' => 'unknown', 'lms_entity_type' => 'course' ) ) );
seo_boundary_assert( false === $ambiguous_index_decision['allowed'] && array( 'code' => 'item_index_lms_ambiguous' ) === $ambiguous_index_decision['reason'], 'seo-boundary-ambiguous-LMS-item-is-not-indexable-without-gateway-access' );
$linked_index_decision = Free_Library_Policy_Service::decide_item_index( (object) seo_boundary_item( 75, 1, array( 'lms_course_id' => 75, 'lms_sync_mode' => 'linked', 'lms_entity_type' => 'resource' ) ) );
seo_boundary_assert( true === $linked_index_decision['allowed'] && 'linked' === $linked_index_decision['factors']['projection_kind'], 'seo-boundary-linked-LMS-item-retains-standalone-index-authority' );
$GLOBALS['seo_boundary_options']['free_library_catalogue_visibility'] = 'members_only';
$GLOBALS['seo_boundary_option_reads'] = 0;
$inherited_catalogue_decision = Free_Library_Policy_Service::decide_item_index( (object) array_merge( seo_boundary_item( 76, 0, null ), array( 'access_level' => 'default' ) ) );
seo_boundary_assert( false === $inherited_catalogue_decision['allowed'] && array( 'code' => 'item_index_catalogue_not_public' ) === $inherited_catalogue_decision['reason'], 'seo-boundary-inherited-nonpublic-catalogue-is-not-indexable' );
seo_boundary_assert( 1 === $GLOBALS['seo_boundary_option_reads'], 'seo-boundary-index-policy-reads-only-the-inherited-catalogue-option-for-default-access' );
$GLOBALS['seo_boundary_options']['free_library_catalogue_visibility'] = 'public';
$GLOBALS['wpdb']->type_exists = false;
$absent_indexability_result = Free_Library_Policy_Service::decide_item_index( $public_item );
seo_boundary_assert( false === $absent_indexability_result['allowed'] && 'item_index_no_public_type' === $absent_indexability_result['reason']['code'], 'seo-boundary-indexability-successful-absence-is-distinct-from-query-failure' );
$GLOBALS['wpdb']->type_exists = true;

$detail_reads_before_direct = $GLOBALS['wpdb']->detail_parent_reads;
$direct_detail_indexability = free_library_item_public_detail_indexability_result( $public_item );
seo_boundary_assert( true === $direct_detail_indexability['indexable'] && false === $direct_detail_indexability['query_failed'], 'seo-boundary-direct-catalogue-item-detail-remains-indexable' );
seo_boundary_assert( $detail_reads_before_direct === $GLOBALS['wpdb']->detail_parent_reads, 'seo-boundary-direct-catalogue-item-detail-does-not-load-a-parent' );

$subsidiary_item = (object) array_merge( seo_boundary_item( 770, 0, null ), array( 'parent_id' => 771 ) );
$GLOBALS['wpdb']->type_exists_by_item = array( 770 => false, 771 => true );
$GLOBALS['wpdb']->detail_parent_row = (object) seo_boundary_item( 771, 0, null );
$detail_prepare_count_before = count( $GLOBALS['wpdb']->prepare_calls );
$subsidiary_detail_indexability = free_library_item_public_detail_indexability_result( $subsidiary_item );
seo_boundary_assert( true === $subsidiary_detail_indexability['indexable'] && false === $subsidiary_detail_indexability['query_failed'], 'seo-boundary-subsidiary-detail-inherits-indexability-through-one-public-top-level-parent' );
seo_boundary_assert( 1 === $GLOBALS['wpdb']->detail_parent_reads, 'seo-boundary-subsidiary-detail-loads-one-bounded-parent-record' );
$detail_prepare_calls = array_values( array_filter(
    array_slice( $GLOBALS['wpdb']->prepare_calls, $detail_prepare_count_before ),
    static function ( $prepare_call ) {
        return false !== strpos( $prepare_call['query'], 't_detail_child.is_subsidiary = 1' );
    }
) );
seo_boundary_assert( 1 === count( $detail_prepare_calls ), 'seo-boundary-subsidiary-detail-prepares-one-parent-relation-query' );
$detail_parent_prepare = $detail_prepare_calls[0];
seo_boundary_assert( array( 771, 770 ) === $detail_parent_prepare['args'], 'seo-boundary-subsidiary-detail-binds-the-exact-parent-and-child-identifiers' );
foreach ( array( 'p.parent_id = 0', 'tr_detail_child.item_id = %d', "t_detail_child.taxonomy = 'type'", 't_detail_child.is_subsidiary = 1', 'LIMIT 1' ) as $detail_parent_fragment ) {
    seo_boundary_assert( false !== strpos( $detail_parent_prepare['query'], $detail_parent_fragment ), 'seo-boundary-subsidiary-detail-parent-query-requires-' . $detail_parent_fragment );
}
$detail_parent_select = strstr( $detail_parent_prepare['query'], 'FROM', true );
foreach ( array( 'sharing_token', 'source_value', 'source_hash', 'thumbnail_path' ) as $detail_sensitive_field ) {
    seo_boundary_assert( false === strpos( $detail_parent_select, $detail_sensitive_field ), 'seo-boundary-subsidiary-detail-parent-projection-excludes-' . $detail_sensitive_field );
}

$detail_reads_before_private = $GLOBALS['wpdb']->detail_parent_reads;
$private_subsidiary_detail = free_library_item_public_detail_indexability_result( (object) array_merge( (array) $subsidiary_item, array( 'visibility' => 'private' ) ) );
seo_boundary_assert( false === $private_subsidiary_detail['indexable'] && false === $private_subsidiary_detail['query_failed'], 'seo-boundary-private-subsidiary-detail-does-not-inherit-parent-indexability' );
seo_boundary_assert( $detail_reads_before_private === $GLOBALS['wpdb']->detail_parent_reads, 'seo-boundary-private-subsidiary-detail-does-not-load-a-parent' );

$GLOBALS['wpdb']->fail_detail_parent_query = true;
$failed_subsidiary_detail = free_library_item_public_detail_indexability_result( $subsidiary_item );
seo_boundary_assert( false === $failed_subsidiary_detail['indexable'] && true === $failed_subsidiary_detail['query_failed'], 'seo-boundary-subsidiary-detail-parent-query-failure-fails-closed' );
$GLOBALS['wpdb']->fail_detail_parent_query = false;
$GLOBALS['wpdb']->detail_parent_row = (object) array_merge( seo_boundary_item( 771, 0, null ), array( 'parent_id' => 700 ) );
$nested_subsidiary_detail = free_library_item_public_detail_indexability_result( $subsidiary_item );
seo_boundary_assert( false === $nested_subsidiary_detail['indexable'] && false === $nested_subsidiary_detail['query_failed'], 'seo-boundary-nested-subsidiary-detail-does-not-inherit-indexability' );
$GLOBALS['wpdb']->detail_parent_row = null;
$orphan_subsidiary_detail = free_library_item_public_detail_indexability_result( $subsidiary_item );
seo_boundary_assert( false === $orphan_subsidiary_detail['indexable'] && false === $orphan_subsidiary_detail['query_failed'], 'seo-boundary-orphan-subsidiary-detail-does-not-inherit-indexability' );
$GLOBALS['wpdb']->type_exists_by_item = array();

$GLOBALS['wpdb']->toc_version_rows = array(
    array( 'id' => 701, 'file_type' => 'application/pdf', 'original_filename' => 'primary-fr.pdf', 'language_code' => 'fr', 'is_primary' => 1, 'readiness_status' => 'ready' ),
    array( 'id' => 702, 'file_type' => 'application/epub+zip', 'original_filename' => 'english.epub', 'language_code' => 'en', 'is_primary' => 0, 'readiness_status' => 'ready' ),
    array( 'id' => 703, 'file_type' => 'pdf', 'original_filename' => 'primary-en.pdf', 'language_code' => 'en', 'is_primary' => 1, 'readiness_status' => 'ready' ),
    array( 'id' => 704, 'file_type' => 'text/plain', 'original_filename' => 'notes.txt', 'language_code' => 'en', 'is_primary' => 1, 'readiness_status' => 'ready' ),
);
Free_Library_Version_TOC_Service::$states[703] = array(
    'version_id' => 703,
    'state' => 'published',
    'content_revision' => 4,
    'entries' => array( array( 'id' => 'entry-1', 'label' => 'Opening report', 'target' => array( 'type' => 'pdf', 'page' => 1 ), 'children' => array() ) ),
    'source_kind' => 'manual',
    'published_at' => '2026-09-07 12:00:00',
);
$toc_prepare_count_before = count( $GLOBALS['wpdb']->prepare_calls );
$toc_state = free_library_get_item_public_toc_state( array_merge( (array) $public_item, array( 'versions' => array() ) ) );
seo_boundary_assert( 703 === (int) ( $toc_state['version_id'] ?? 0 ) && 'Opening report' === (string) ( $toc_state['entries'][0]['label'] ?? '' ), 'seo-boundary-anonymous-SSR-loads-a-published-TOC-without-projected-versions' );
seo_boundary_assert( 1 === $GLOBALS['wpdb']->toc_version_reads && array( array( 703, '' ) ) === Free_Library_Version_TOC_Service::$calls, 'seo-boundary-anonymous-SSR-selects-the-best-eligible-version-before-canonical-public-state-validation' );
$toc_prepare_calls = array_slice( $GLOBALS['wpdb']->prepare_calls, $toc_prepare_count_before );
$toc_candidate_prepare = $toc_prepare_calls[ count( $toc_prepare_calls ) - 1 ];
seo_boundary_assert( array( 71 ) === $toc_candidate_prepare['args'], 'seo-boundary-TOC-candidate-read-prepares-only-the-exact-item-ID' );
seo_boundary_assert( false !== strpos( $toc_candidate_prepare['query'], 'LIMIT 20' ) && false !== strpos( $toc_candidate_prepare['query'], 'INNER JOIN wp_free_library_version_tocs' ), 'seo-boundary-TOC-candidate-read-is-bounded-and-requires-a-published-TOC-row' );
$toc_select = strstr( $toc_candidate_prepare['query'], 'FROM', true );
foreach ( array( 'source_value', 'source_hash', 'is_encrypted', 'published_json' ) as $sensitive_toc_field ) {
    seo_boundary_assert( false === strpos( $toc_select, $sensitive_toc_field ), 'seo-boundary-TOC-candidate-projection-excludes-' . $sensitive_toc_field );
}

$saved_toc_version_rows = $GLOBALS['wpdb']->toc_version_rows;
$GLOBALS['wpdb']->toc_version_rows = array( array( 'id' => 703, 'file_type' => 'pdf', 'original_filename' => 'old.pdf', 'language_code' => 'en', 'is_primary' => 0, 'readiness_status' => 'ready', 'superseded_by' => 705 ) );
$toc_calls_before_superseded = count( Free_Library_Version_TOC_Service::$calls );
seo_boundary_assert( null === free_library_get_item_public_toc_state( (array) $public_item ), 'seo-boundary-superseded-TOC-not-selected-as-current' );
seo_boundary_assert( $toc_calls_before_superseded === count( Free_Library_Version_TOC_Service::$calls ), 'seo-boundary-superseded-TOC-skips-public-state-read' );
$GLOBALS['wpdb']->toc_version_rows = $saved_toc_version_rows;

$toc_reads_before_private = $GLOBALS['wpdb']->toc_version_reads;
$toc_calls_before_private = count( Free_Library_Version_TOC_Service::$calls );
seo_boundary_assert( null === free_library_get_item_public_toc_state( array_merge( (array) $public_item, array( 'status' => 'draft', 'versions' => array() ) ) ), 'seo-boundary-draft-item-has-no-anonymous-SSR-TOC' );
seo_boundary_assert( $toc_reads_before_private === $GLOBALS['wpdb']->toc_version_reads && $toc_calls_before_private === count( Free_Library_Version_TOC_Service::$calls ), 'seo-boundary-nonindexable-item-does-not-read-TOC-candidates-or-state' );

$GLOBALS['wpdb']->fail_toc_version_query = true;
$toc_calls_before_failure = count( Free_Library_Version_TOC_Service::$calls );
seo_boundary_assert( null === free_library_get_item_public_toc_state( array_merge( (array) $public_item, array( 'versions' => array() ) ) ), 'seo-boundary-TOC-candidate-database-failure-fails-closed' );
seo_boundary_assert( $toc_calls_before_failure === count( Free_Library_Version_TOC_Service::$calls ), 'seo-boundary-TOC-candidate-database-failure-never-consumes-partial-rows' );
$GLOBALS['wpdb']->fail_toc_version_query = false;

$sitemap = new Free_Library_Sitemap_Provider();
seo_boundary_assert( 'freelibrary' === $sitemap->name, 'seo-boundary-sitemap-provider-retains-its-stable-name' );
seo_boundary_assert( array( 'items', 'authors', 'collections' ) === array_keys( $sitemap->get_object_subtypes() ), 'seo-boundary-sitemap-retains-the-three-public-subtypes' );
$item_prepare_calls_before = count( $GLOBALS['wpdb']->prepare_calls );
$item_urls = $sitemap->get_url_list( 1, 'items' );
$item_urls_page_two = $sitemap->get_url_list( 2, 'items' );
seo_boundary_assert( array( 'https://example.test/library-23/item/standalone/', 'https://example.test/library-23/item/linked/' ) === array_column( $item_urls, 'loc' ), 'seo-boundary-sitemap-emits-standalone-and-linked-items-but-not-owned-legacy-owned-or-ambiguous-LMS-aliases' );
seo_boundary_assert( array_column( $item_urls, 'loc' ) === array_column( $item_urls_page_two, 'loc' ), 'seo-boundary-item-sitemap-page-offset-preserves-the-provider-result-shape' );
$item_url_prepare_calls = array();
foreach ( array_slice( $GLOBALS['wpdb']->prepare_calls, $item_prepare_calls_before ) as $prepare_call ) {
    if ( false !== strpos( $prepare_call['query'], 'SELECT i.id, i.slug, i.date_modified' ) ) {
        $item_url_prepare_calls[] = $prepare_call;
    }
}
seo_boundary_assert( 2 === count( $item_url_prepare_calls ), 'seo-boundary-item-sitemap-prepares-each-page-query-once' );
seo_boundary_assert( array( 2000, 0 ) === $item_url_prepare_calls[0]['args'], 'seo-boundary-item-sitemap-page-one-retains-the-typed-limit-and-zero-offset' );
seo_boundary_assert( array( 2000, 2000 ) === $item_url_prepare_calls[1]['args'], 'seo-boundary-item-sitemap-page-two-retains-the-typed-limit-and-offset' );
seo_boundary_assert( false !== strpos( $item_url_prepare_calls[0]['query'], 'LIMIT %d OFFSET %d' ), 'seo-boundary-item-sitemap-retains-raw-limit-and-offset-placeholders-before-prepare' );
foreach ( array( "i.status = 'publish'", "i.visibility = 'public'", 'i.is_unlisted = 0', 't.is_subsidiary = 0', 't.show_in_catalogue = 1', 'ORDER BY i.date_created DESC, i.id DESC' ) as $item_url_sql_fragment ) {
    seo_boundary_assert( false !== strpos( $item_url_prepare_calls[0]['query'], $item_url_sql_fragment ), 'seo-boundary-item-sitemap-query-retains-' . $item_url_sql_fragment );
}
seo_boundary_assert( 3 === $sitemap->get_max_num_pages( 'items' ), 'seo-boundary-item-sitemap-page-count-uses-the-bounded-2000-row-page-size' );
$GLOBALS['wpdb']->fail_item_count = true;
$failed_item_count_pages = $sitemap->get_max_num_pages( 'items' );
seo_boundary_assert( 0 === $failed_item_count_pages, 'seo-boundary-item-sitemap-database-count-failure-returns-zero-pages' );
seo_boundary_assert( false === strpos( serialize( $failed_item_count_pages ), 'synthetic item count database failure' ), 'seo-boundary-item-sitemap-count-failure-does-not-leak-database-detail' );
$GLOBALS['wpdb']->fail_item_count = false;
$GLOBALS['wpdb']->item_count = 0;
seo_boundary_assert( 0 === $sitemap->get_max_num_pages( 'items' ), 'seo-boundary-item-sitemap-successful-zero-count-remains-zero-pages' );
seo_boundary_assert( '' === $GLOBALS['wpdb']->last_error, 'seo-boundary-item-sitemap-successful-zero-count-clears-the-previous-database-error' );
$GLOBALS['wpdb']->item_count = 4001;
$GLOBALS['wpdb']->fail_item_urls = true;
$failed_item_urls = $sitemap->get_url_list( 1, 'items' );
seo_boundary_assert( array() === $failed_item_urls, 'seo-boundary-item-sitemap-database-url-failure-returns-no-urls' );
seo_boundary_assert( false === strpos( serialize( $failed_item_urls ), 'synthetic item URL database failure' ), 'seo-boundary-item-sitemap-url-failure-does-not-leak-database-detail' );
$GLOBALS['wpdb']->fail_item_urls = false;
$GLOBALS['wpdb']->empty_item_urls = true;
seo_boundary_assert( array() === $sitemap->get_url_list( 1, 'items' ), 'seo-boundary-item-sitemap-successful-empty-result-remains-empty' );
seo_boundary_assert( '' === $GLOBALS['wpdb']->last_error, 'seo-boundary-item-sitemap-successful-empty-result-clears-the-previous-database-error' );
$GLOBALS['wpdb']->empty_item_urls = false;

seo_boundary_assert( 2 === $sitemap->get_max_num_pages( 'authors' ), 'seo-boundary-author-sitemap-page-count-is-public-work-derived' );
seo_boundary_assert( 1 === $sitemap->get_max_num_pages( 'collections' ), 'seo-boundary-public-collection-sitemap-page-count-remains-compatible' );

$GLOBALS['wpdb']->fail_author_count = true;
$failed_author_count_pages = $sitemap->get_max_num_pages( 'authors' );
seo_boundary_assert( 0 === $failed_author_count_pages, 'seo-boundary-author-sitemap-database-count-failure-returns-zero-pages' );
seo_boundary_assert( false === strpos( serialize( $failed_author_count_pages ), 'synthetic author count database failure' ), 'seo-boundary-author-sitemap-count-failure-does-not-leak-database-detail' );
$GLOBALS['wpdb']->fail_author_count = false;
$GLOBALS['wpdb']->author_count = 0;
$GLOBALS['wpdb']->last_error = 'stale author count database failure';
seo_boundary_assert( 0 === $sitemap->get_max_num_pages( 'authors' ), 'seo-boundary-author-sitemap-successful-zero-count-remains-zero-pages' );
seo_boundary_assert( '' === $GLOBALS['wpdb']->last_error, 'seo-boundary-author-sitemap-successful-zero-count-clears-the-previous-database-error' );
$GLOBALS['wpdb']->author_count = 2001;

$GLOBALS['wpdb']->fail_collection_count = true;
$failed_collection_count_pages = $sitemap->get_max_num_pages( 'collections' );
seo_boundary_assert( 0 === $failed_collection_count_pages, 'seo-boundary-collection-sitemap-database-count-failure-returns-zero-pages' );
seo_boundary_assert( false === strpos( serialize( $failed_collection_count_pages ), 'synthetic collection count database failure' ), 'seo-boundary-collection-sitemap-count-failure-does-not-leak-database-detail' );
$GLOBALS['wpdb']->fail_collection_count = false;
$GLOBALS['wpdb']->collection_count = 0;
$GLOBALS['wpdb']->last_error = 'stale collection count database failure';
seo_boundary_assert( 0 === $sitemap->get_max_num_pages( 'collections' ), 'seo-boundary-collection-sitemap-successful-zero-count-remains-zero-pages' );
seo_boundary_assert( '' === $GLOBALS['wpdb']->last_error, 'seo-boundary-collection-sitemap-successful-zero-count-clears-the-previous-database-error' );
$GLOBALS['wpdb']->collection_count = 1;

$author_prepare_calls_before = count( $GLOBALS['wpdb']->prepare_calls );
$author_urls = $sitemap->get_url_list( 1, 'authors' );
$author_urls_page_two = $sitemap->get_url_list( 2, 'authors' );
seo_boundary_assert( array( 'https://example.test/library-23/author/public-author/' ) === array_column( $author_urls, 'loc' ), 'seo-boundary-author-sitemap-uses-the-configured-Library-base' );
seo_boundary_assert( array_column( $author_urls, 'loc' ) === array_column( $author_urls_page_two, 'loc' ), 'seo-boundary-author-sitemap-page-offset-preserves-the-provider-result-shape' );
$author_url_prepare_calls = array();
foreach ( array_slice( $GLOBALS['wpdb']->prepare_calls, $author_prepare_calls_before ) as $prepare_call ) {
    if ( false !== strpos( $prepare_call['query'], 'SELECT a.slug, MAX(i.date_modified)' ) ) {
        $author_url_prepare_calls[] = $prepare_call;
    }
}
seo_boundary_assert( 2 === count( $author_url_prepare_calls ), 'seo-boundary-author-sitemap-prepares-each-page-query-once' );
seo_boundary_assert( array( 2000, 0 ) === $author_url_prepare_calls[0]['args'], 'seo-boundary-author-sitemap-page-one-retains-the-typed-limit-and-zero-offset' );
seo_boundary_assert( array( 2000, 2000 ) === $author_url_prepare_calls[1]['args'], 'seo-boundary-author-sitemap-page-two-retains-the-typed-limit-and-offset' );
seo_boundary_assert( false !== strpos( $author_url_prepare_calls[0]['query'], 'LIMIT %d OFFSET %d' ), 'seo-boundary-author-sitemap-retains-raw-limit-and-offset-placeholders-before-prepare' );
foreach ( array( "i.status = 'publish'", "i.visibility = 'public'", 'i.is_unlisted = 0', 't_author_direct.is_subsidiary = 0', 't_author_direct.show_in_catalogue = 1', 't_author_child.is_subsidiary = 1', 'p_author_parent.id = i.parent_id', 'p_author_parent.parent_id = 0', 't_author_parent.show_in_catalogue = 1', 'ORDER BY MAX(i.date_modified) DESC, a.id ASC' ) as $author_url_sql_fragment ) {
    seo_boundary_assert( false !== strpos( $author_url_prepare_calls[0]['query'], $author_url_sql_fragment ), 'seo-boundary-author-sitemap-query-retains-' . $author_url_sql_fragment );
}
seo_boundary_assert( false === strpos( $author_url_prepare_calls[0]['query'], 'AND i.parent_id = 0' ), 'seo-boundary-author-sitemap-does-not-impose-the-ordinary-top-level-child-filter' );
seo_boundary_assert( false === strpos( $author_url_prepare_calls[0]['query'], 'i.is_recommendation' ), 'seo-boundary-author-sitemap-keeps-recommendation-items-in-author-discovery' );

$collection_prepare_calls_before = count( $GLOBALS['wpdb']->prepare_calls );
$collection_urls = $sitemap->get_url_list( 1, 'collections' );
$collection_urls_page_two = $sitemap->get_url_list( 2, 'collections' );
seo_boundary_assert( array( 'https://example.test/library-23/collection/public-collection/' ) === array_column( $collection_urls, 'loc' ), 'seo-boundary-collection-sitemap-uses-the-configured-Library-base' );
seo_boundary_assert( array_column( $collection_urls, 'loc' ) === array_column( $collection_urls_page_two, 'loc' ), 'seo-boundary-collection-sitemap-page-offset-preserves-the-provider-result-shape' );
$collection_url_prepare_calls = array();
foreach ( array_slice( $GLOBALS['wpdb']->prepare_calls, $collection_prepare_calls_before ) as $prepare_call ) {
    if ( false !== strpos( $prepare_call['query'], 'SELECT slug, date_modified FROM wp_free_library_collections' ) ) {
        $collection_url_prepare_calls[] = $prepare_call;
    }
}
seo_boundary_assert( 2 === count( $collection_url_prepare_calls ), 'seo-boundary-collection-sitemap-prepares-each-page-query-once' );
seo_boundary_assert( array( 2000, 0 ) === $collection_url_prepare_calls[0]['args'], 'seo-boundary-collection-sitemap-page-one-retains-the-typed-limit-and-zero-offset' );
seo_boundary_assert( array( 2000, 2000 ) === $collection_url_prepare_calls[1]['args'], 'seo-boundary-collection-sitemap-page-two-retains-the-typed-limit-and-offset' );
seo_boundary_assert( false !== strpos( $collection_url_prepare_calls[0]['query'], 'LIMIT %d OFFSET %d' ), 'seo-boundary-collection-sitemap-retains-raw-limit-and-offset-placeholders-before-prepare' );
foreach ( array( "visibility = 'public'", 'ORDER BY date_created DESC, id ASC' ) as $collection_url_sql_fragment ) {
    seo_boundary_assert( false !== strpos( $collection_url_prepare_calls[0]['query'], $collection_url_sql_fragment ), 'seo-boundary-collection-sitemap-query-retains-' . $collection_url_sql_fragment );
}
seo_boundary_assert( false === strpos( $collection_url_prepare_calls[0]['query'], 'is_unlisted' ), 'seo-boundary-collection-sitemap-does-not-add-item-listing-filters' );

$GLOBALS['wpdb']->empty_author_urls = true;
$GLOBALS['wpdb']->last_error = 'stale author URL database failure';
seo_boundary_assert( array() === $sitemap->get_url_list( 1, 'authors' ), 'seo-boundary-author-sitemap-successful-empty-result-remains-empty' );
seo_boundary_assert( '' === $GLOBALS['wpdb']->last_error, 'seo-boundary-author-sitemap-successful-empty-result-clears-the-previous-database-error' );
$GLOBALS['wpdb']->empty_author_urls = false;
$GLOBALS['wpdb']->fail_author_urls = true;
$failed_author_urls = $sitemap->get_url_list( 1, 'authors' );
seo_boundary_assert( array() === $failed_author_urls, 'seo-boundary-author-sitemap-database-url-failure-returns-no-urls' );
seo_boundary_assert( false === strpos( serialize( $failed_author_urls ), 'synthetic author URL database failure' ), 'seo-boundary-author-sitemap-url-failure-does-not-leak-database-detail' );
$GLOBALS['wpdb']->fail_author_urls = false;

$GLOBALS['wpdb']->empty_collection_urls = true;
$GLOBALS['wpdb']->last_error = 'stale collection URL database failure';
seo_boundary_assert( array() === $sitemap->get_url_list( 1, 'collections' ), 'seo-boundary-collection-sitemap-successful-empty-result-remains-empty' );
seo_boundary_assert( '' === $GLOBALS['wpdb']->last_error, 'seo-boundary-collection-sitemap-successful-empty-result-clears-the-previous-database-error' );
$GLOBALS['wpdb']->empty_collection_urls = false;
$GLOBALS['wpdb']->fail_collection_urls = true;
$failed_collection_urls = $sitemap->get_url_list( 1, 'collections' );
seo_boundary_assert( array() === $failed_collection_urls, 'seo-boundary-collection-sitemap-database-url-failure-returns-no-urls' );
seo_boundary_assert( false === strpos( serialize( $failed_collection_urls ), 'synthetic collection URL database failure' ), 'seo-boundary-collection-sitemap-url-failure-does-not-leak-database-detail' );
$GLOBALS['wpdb']->fail_collection_urls = false;

seo_boundary_assert( array() === $sitemap->get_url_list( 1, 'unknown' ), 'seo-boundary-unknown-sitemap-subtype-fails-empty' );

foreach ( array( $item_urls, $author_urls, $collection_urls ) as $sitemap_entries ) {
	foreach ( $sitemap_entries as $sitemap_entry ) {
		seo_boundary_assert( ! array_key_exists( 'lastmod', $sitemap_entry ), 'seo-boundary-sitemap-omits-unproved-modification-dates-without-dropping-eligible-urls' );
	}
}

// A disabled public cache neither reads nor writes the SEO discovery entries.
$GLOBALS['seo_boundary_cache']     = array();
$GLOBALS['seo_cache_ttl_override'] = 0;
$disabled_args                    = array(
	'limit'                   => 5,
	'author_id'               => 0,
	'collection_id'           => 0,
	'exclude_recommendations' => false,
	'top_level'               => true,
	'offset'                  => 0,
);
$disabled_key                     = free_library_public_cache_key( 'seo_catalogue_v5', $disabled_args );
$GLOBALS['seo_boundary_cache'][ free_library_public_cache_group() . ':' . $disabled_key ] = array(
	'items'        => array( array( 'id' => 999 ) ),
	'query_failed' => false,
	'cache_hit'    => false,
);
$disabled_reads_before = $GLOBALS['wpdb']->catalogue_reads;
$disabled_result       = free_library_get_public_catalogue_items_for_seo_result( $disabled_args );
seo_boundary_assert( $GLOBALS['wpdb']->catalogue_reads === $disabled_reads_before + 1, 'seo-boundary-a-disabled-public-cache-ignores-existing-entries' );
seo_boundary_assert( array( 999 ) !== array_column( $disabled_result['items'], 'id' ), 'seo-boundary-a-disabled-public-cache-returns-live-results' );
seo_boundary_assert( false === free_library_public_cache_set( 'seo-disabled', array( 1 ) ), 'seo-boundary-a-zero-lifetime-refuses-cache-writes' );
seo_boundary_assert(
	array(
		'items'        => array( array( 'id' => 999 ) ),
		'query_failed' => false,
		'cache_hit'    => false,
	) === $GLOBALS['seo_boundary_cache'][ free_library_public_cache_group() . ':' . $disabled_key ],
	'seo-boundary-a-disabled-public-cache-does-not-overwrite-existing-entries'
);
$GLOBALS['seo_cache_ttl_override'] = null;

echo 'SEO discovery boundary regression tests passed (' . (int) $GLOBALS['seo_boundary_assertions'] . " assertions).\n";
