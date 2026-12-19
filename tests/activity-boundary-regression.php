<?php

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );
define( 'FREE_LIBRARY_PREFIX', 'free_library' );
define( 'ARRAY_A', 'ARRAY_A' );

$GLOBALS['activity_boundary_assertions'] = 0;
$GLOBALS['activity_boundary_options'] = array(
    'free_library_catalogue_visibility' => 'public',
    'free_library_access_visibility' => 'public',
    'free_library_page_id' => 19,
);
$GLOBALS['activity_boundary_item'] = null;
$GLOBALS['activity_boundary_comment'] = null;
$GLOBALS['activity_boundary_logged_in'] = false;
$GLOBALS['activity_boundary_enqueued'] = array();
$GLOBALS['activity_boundary_term_queries'] = 0;
$GLOBALS['activity_boundary_current_user_reads'] = 0;
$GLOBALS['activity_boundary_gateway_calls'] = array(
    'contract_version' => 0,
    'readiness'        => 0,
    'authorize'        => 0,
    'canonical_url'    => 0,
);
$GLOBALS['activity_boundary_attachment_srcset'] = 'https://example.test/cover.jpg 400w, https://example.test/cover-large.jpg 800w';

final class Free_Library_Database {
    public static function instance() {
        return new self();
    }

    public function get_table_name( $name ) {
        return 'wp_free_library_' . $name;
    }
}

final class IARF_LMS_Library_Gateway {
    const CONTRACT_VERSION = 1;

    public static function contract_version() {
        $GLOBALS['activity_boundary_gateway_calls']['contract_version']++;
        return 1;
    }

    public static function readiness() {
        $GLOBALS['activity_boundary_gateway_calls']['readiness']++;
        return array(
            'contract_version'    => 1,
            'ready'               => true,
            'status'              => 'ready',
            'reason'              => 'test_ready',
            'installed_db_version' => '1',
            'required_db_version'  => '1',
        );
    }

    public static function authorize_projection( $course_id, $action, $user_id = null ) {
        unset( $course_id, $action, $user_id );
        $GLOBALS['activity_boundary_gateway_calls']['authorize']++;
        return array(
            'decision'             => 'deny',
            'reason'               => 'test_unexpected_authorize',
            'course_id'            => 81,
            'published_revision_id' => 0,
        );
    }

    public static function canonical_url( $course_id, $user_id = 0 ) {
        unset( $course_id, $user_id );
        $GLOBALS['activity_boundary_gateway_calls']['canonical_url']++;
        return array(
            'decision'             => 'deny',
            'reason'               => 'test_unexpected_canonical_url',
            'course_id'            => 81,
            'published_revision_id' => 0,
            'url'                  => '',
        );
    }
}

final class Activity_Boundary_WPDB {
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

    public function get_row( $query ) {
        if ( false !== strpos( (string) $query, 'wp_free_library_comments' ) ) {
            return $GLOBALS['activity_boundary_comment'];
        }
        if ( false !== strpos( (string) $query, 'wp_free_library_items' ) ) {
            return $GLOBALS['activity_boundary_item'];
        }
        return null;
    }

    public function get_results( $query, $output = null ) {
        unset( $output );
        if ( false !== strpos( (string) $query, 'wp_free_library_terms' ) ) {
            $GLOBALS['activity_boundary_term_queries']++;
            return array( array( 'name' => 'Book', 'taxonomy' => 'type' ) );
        }
        return array();
    }

    public function get_var( $query ) {
        if ( false !== strpos( (string) $query, 'SELECT slug' ) ) return 'safe-item';
        return null;
    }
}

function get_option( $name, $default = false ) {
    return $GLOBALS['activity_boundary_options'][ $name ] ?? $default;
}
function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) { unset( $hook, $callback, $priority, $accepted_args ); }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ); }
function get_current_user_id() {
    $GLOBALS['activity_boundary_current_user_reads']++;
    return 0;
}
function current_user_can( $capability ) { unset( $capability ); return false; }
function is_user_logged_in() { return ! empty( $GLOBALS['activity_boundary_logged_in'] ); }
function get_permalink( $post_id ) { return 'https://example.test/library-' . (int) $post_id . '/'; }
function user_trailingslashit( $url ) { return rtrim( (string) $url, '/' ) . '/'; }
function trailingslashit( $url ) { return rtrim( (string) $url, '/' ) . '/'; }
function wp_enqueue_style( $handle ) { $GLOBALS['activity_boundary_enqueued'][] = $handle; }
function wp_get_attachment_image_src( $id, $size ) { unset( $id, $size ); return false; }
function wp_json_encode( $value ) { return json_encode( $value ); }
function wp_trim_words( $text, $limit, $more = null ) {
    $words = preg_split( '/\s+/', trim( (string) $text ) );
    if ( count( $words ) <= (int) $limit ) return implode( ' ', $words );
    return implode( ' ', array_slice( $words, 0, (int) $limit ) ) . (string) $more;
}
function __( $text, $domain = null ) { unset( $domain ); return (string) $text; }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ); }
function esc_attr( $text ) { return esc_html( $text ); }
function esc_html__( $text, $domain = null ) { return esc_html( __( $text, $domain ) ); }
function esc_attr__( $text, $domain = null ) { return esc_attr( __( $text, $domain ) ); }
function esc_html_e( $text, $domain = null ) { echo esc_html__( $text, $domain ); }
function esc_url( $url ) { return filter_var( (string) $url, FILTER_SANITIZE_URL ); }
function date_i18n( $format, $timestamp ) { return date( (string) $format ?: 'Y-m-d', (int) $timestamp ); }
function wpautop( $value ) { return '<p>' . trim( (string) $value ) . '</p>'; }
function wp_kses_post( $value ) {
    $value = (string) $value;
    $value = preg_replace( '/<\s*(script|style|iframe|object|embed|form)\b[^>]*>.*?<\s*\/\s*\1\s*>/is', '', $value );
    $value = preg_replace_callback( '/<[^>]*>/', static function ( $tag_match ) {
        $tag = preg_replace( '/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $tag_match[0] );
        return preg_replace( '/\s+(?:href|src)\s*=\s*["\']\s*javascript:[^"\']*["\']/i', '', $tag );
    }, $value );
    return strip_tags( $value, '<a><br><div><em><img><p><span><strong>' );
}
function wp_allowed_protocols() { return array( 'http', 'https' ); }
function wp_kses_bad_protocol( $value, $protocols ) {
    $value = (string) $value;
    if ( 0 === strpos( $value, '/' ) ) {
        return $value;
    }

    $scheme = parse_url( $value, PHP_URL_SCHEME );
    return in_array( strtolower( (string) $scheme ), $protocols, true ) ? $value : '';
}
final class WP_HTML_Tag_Processor {
    public static $fail = false;

    private $html;
    private $tags = array();
    private $current = -1;

    public function __construct( $html ) {
        if ( self::$fail ) {
            throw new RuntimeException( 'HTML tag processor unavailable' );
        }

        $this->html = (string) $html;
        preg_match_all( '/<img\b[^>]*>/i', $this->html, $matches, PREG_OFFSET_CAPTURE );
        foreach ( $matches[0] as $match ) {
            $this->tags[] = array(
                'offset'     => $match[1],
                'length'     => strlen( $match[0] ),
                'attributes' => $this->parse_attributes( $match[0] ),
            );
        }
    }

    public function next_tag( $query = null ) {
        if ( null !== $query && 'IMG' !== strtoupper( (string) ( $query['tag_name'] ?? '' ) ) ) {
            return false;
        }

        $this->current++;
        return isset( $this->tags[ $this->current ] );
    }

    public function get_attribute( $name ) {
        return $this->tags[ $this->current ]['attributes'][ strtolower( (string) $name ) ] ?? null;
    }

    public function remove_attribute( $name ) {
        unset( $this->tags[ $this->current ]['attributes'][ strtolower( (string) $name ) ] );
    }

    public function get_updated_html() {
        $html = $this->html;
        for ( $index = count( $this->tags ) - 1; $index >= 0; $index-- ) {
            $tag = $this->tags[ $index ];
            $replacement = '<img';
            foreach ( $tag['attributes'] as $name => $value ) {
                $replacement .= ' ' . $name . '="' . esc_attr( $value ) . '"';
            }
            $replacement .= ' />';
            $html = substr_replace( $html, $replacement, $tag['offset'], $tag['length'] );
        }

        return $html;
    }

    private function parse_attributes( $tag ) {
        $attributes = array();
        preg_match_all(
            '/([a-z_:][a-z0-9_:.-]*)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+)))?/i',
            $tag,
            $matches,
            PREG_SET_ORDER
        );
        foreach ( $matches as $match ) {
            $name = strtolower( $match[1] );
            if ( 'img' === $name ) {
                continue;
            }
            $attributes[ $name ] = $match[2] ?? $match[3] ?? $match[4] ?? '';
        }
        return $attributes;
    }
}
function wp_kses_allowed_html( $context ) {
    if ( 'post' !== $context ) {
        return array();
    }

    return array(
        'img' => array(
            'alt'       => true,
            'align'     => true,
            'border'    => true,
            'class'     => true,
            'data-*'    => true,
            'height'    => true,
            'hspace'    => true,
            'id'        => true,
            'ismap'     => true,
            'loading'   => true,
            'longdesc'  => true,
            'name'      => true,
            'src'       => true,
            'style'     => true,
            'title'     => true,
            'usemap'    => true,
            'vspace'    => true,
            'width'     => true,
        ),
    );
}
function wp_kses( $value, $allowed_html ) {
    $allowed_attributes = array_keys( $allowed_html['img'] ?? array() );
    $allows_data_attrs  = in_array( 'data-*', $allowed_attributes, true );

    $value = preg_replace_callback(
        '/<img\b([^>]*)>/i',
        static function ( $match ) use ( $allowed_attributes, $allows_data_attrs ) {
            $attributes = preg_replace_callback(
                '/([a-z_:][a-z0-9_:.-]*)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+)))?/i',
                static function ( $attribute_match ) use ( $allowed_attributes, $allows_data_attrs ) {
                    $name = strtolower( $attribute_match[1] );
                    $is_allowed_data_attr = $allows_data_attrs && 0 === strpos( $name, 'data-' );
                    if ( ! in_array( $name, $allowed_attributes, true ) && ! $is_allowed_data_attr ) {
                        return '';
                    }

                    $value = $attribute_match[2] ?? $attribute_match[3] ?? $attribute_match[4] ?? '';
                    if ( preg_match( '/(?:^|[^a-z])javascript\s*:/i', $value ) ) {
                        return '';
                    }

                    return ' ' . $name . '="' . esc_attr( $value ) . '"';
                },
                $match[1]
            );

            return '<img' . $attributes . ' />';
        },
        (string) $value
    );

    return preg_replace( '/<(?!\/?img\b)[^>]*>/i', '', $value );
}
/**
 * Supply hostile thumbnail markup to exercise the shared sanitizer directly.
 *
 * @return string Synthetic fragment with safe and unsafe image attributes.
 */
function activity_boundary_hostile_thumbnail() {
    return '<div class="hostile-wrapper"><img src="https://example.test/cover.jpg" srcset="' . esc_attr( $GLOBALS['activity_boundary_attachment_srcset'] ) . '" sizes="(max-width: 600px) 100vw, 400px" decoding="async" fetchpriority="high" alt="' . esc_attr( 'Cover & <script>alert(1)</script>' ) . '" loading="lazy" style="background:url(javascript:alert(8))" onclick="alert(9)" data-hostile="removed" /></div><script>alert(10)</script>';
}

/**
 * Resolve a synthetic canonical path without provider or filesystem work.
 *
 * @param string $reference Canonical path.
 * @return string Synthetic local URL.
 */
function free_library_get_local_file_url( $reference ) {
	return 'https://example.test/uploads/' . $reference;
}
function apply_filters( $hook, $value ) { unset( $hook ); return $value; }

function activity_boundary_reset_access_trace() {
    $GLOBALS['activity_boundary_current_user_reads'] = 0;
    foreach ( array_keys( $GLOBALS['activity_boundary_gateway_calls'] ) as $key ) {
        $GLOBALS['activity_boundary_gateway_calls'][ $key ] = 0;
    }
}

function activity_boundary_access_trace_is_empty() {
    return 0 === (int) $GLOBALS['activity_boundary_current_user_reads']
        && activity_boundary_gateway_trace_is_empty();
}

function activity_boundary_gateway_trace_is_empty() {
    return array( 'contract_version' => 0, 'readiness' => 0, 'authorize' => 0, 'canonical_url' => 0 ) === $GLOBALS['activity_boundary_gateway_calls'];
}

function activity_boundary_legacy_access_profile( $item ) {
    activity_boundary_reset_access_trace();
    $allowed = free_library_can_user_access_item( $item, 'view', '' );
    $reads = (int) $GLOBALS['activity_boundary_current_user_reads'];
    activity_boundary_reset_access_trace();
    return array( 'allowed' => $allowed, 'principal_reads' => $reads );
}

function activity_boundary_assert( $condition, $label ) {
    if ( ! $condition ) {
        fwrite( STDERR, 'FAIL: ' . $label . "\n" );
        exit( 1 );
    }
    $GLOBALS['activity_boundary_assertions']++;
}

function activity_boundary_item( array $overrides = array() ) {
    return (object) array_merge(
        array(
            'id' => 71,
            'slug' => 'safe-item',
            'title' => 'Public <Resource>',
            'status' => 'publish',
            'visibility' => 'public',
            'is_unlisted' => 0,
            'access_level' => 'default',
            'author_id' => 7,
            'lms_mode' => 0,
            'extra_data' => null,
            'is_recommendation' => 0,
            'submission_reason' => '',
            'description' => 'A useful description.',
            'item_author' => 'Careful Author',
            'book_publication_date' => '2026-01-01',
            'thumbnail_path' => '',
            'thumbnail_gdrive_id' => '',
            'thumbnail_id' => 0,
        ),
        $overrides
    );
}

$GLOBALS['wpdb'] = new Activity_Boundary_WPDB();

require_once dirname( __DIR__ ) . '/free-library/includes/free-library-helpers.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-policy-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-bp-integration.php';

$integration_reflection = new ReflectionClass( Free_Library_BP_Integration::class );
$integration = $integration_reflection->newInstanceWithoutConstructor();

$bp_source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/class-free-library-bp-integration.php' );
$activity_source_start = strpos( $bp_source, 'public function render_library_activity_content' );
$activity_source = false === $activity_source_start ? '' : substr( $bp_source, $activity_source_start );
activity_boundary_assert( 2 === preg_match_all( '/Free_Library_Policy_Service::decide_item_metadata_view\s*\(\s*\$item_obj\s*,\s*\'\'\s*\)/', $activity_source ), 'activity-boundary-uses-empty-credential-metadata-policy-for-item-and-comment-cards' );
activity_boundary_assert( false === strpos( $activity_source, 'free_library_can_user_access_item' ), 'activity-boundary-does-not-bypass-the-canonical-policy-service' );
activity_boundary_assert( 2 === substr_count( $activity_source, 'free_library_item_allows_public_activity' ), 'activity-boundary-retains-the-public-activity-predicate-before-each-policy-decision' );

$public_policy_profile = activity_boundary_legacy_access_profile( activity_boundary_item() );
activity_boundary_assert( $public_policy_profile['allowed'] && 2 === $public_policy_profile['principal_reads'], 'activity-boundary-legacy-view-helper-profile-is-allowed-with-its-bounded-principal-reads' );
activity_boundary_reset_access_trace();
$public_policy_decision = Free_Library_Policy_Service::decide_item_metadata_view( activity_boundary_item(), '' );
activity_boundary_assert( ! empty( $public_policy_decision['allowed'] ) && empty( $public_policy_decision['credential']['present'] ), 'activity-boundary-policy-forwards-no-credential-and-redacts-credential-value' );
activity_boundary_assert( $public_policy_profile['principal_reads'] + 1 === (int) $GLOBALS['activity_boundary_current_user_reads'], 'activity-boundary-policy-adds-one-bounded-principal-read-after-the-legacy-view-helper' );
activity_boundary_reset_access_trace();

$public = activity_boundary_item();
activity_boundary_assert( free_library_item_allows_public_activity( $public ), 'activity-boundary-allows-a-published-listed-public-standalone-item' );
activity_boundary_assert( free_library_item_allows_public_activity( (array) $public ), 'activity-boundary-allows-the-equivalent-normalized-write-array' );
foreach ( array( null, false, 0, 71, 'malformed', array() ) as $raw_activity_item ) {
	activity_boundary_assert( ! free_library_item_allows_public_activity( $raw_activity_item ), 'activity-boundary-rejects-a-malformed-' . get_debug_type( $raw_activity_item ) . '-item' );
}
activity_boundary_assert( ! free_library_item_allows_public_activity( activity_boundary_item( array( 'status' => 'pending' ) ) ), 'activity-boundary-rejects-pending-items' );
activity_boundary_assert( ! free_library_item_allows_public_activity( activity_boundary_item( array( 'visibility' => 'private' ) ) ), 'activity-boundary-rejects-private-items' );
activity_boundary_assert( ! free_library_item_allows_public_activity( activity_boundary_item( array( 'is_unlisted' => 1 ) ) ), 'activity-boundary-rejects-unlisted-items' );
activity_boundary_assert( ! free_library_item_allows_public_activity( activity_boundary_item( array( 'access_level' => 'members_only' ) ) ), 'activity-boundary-rejects-members-only-item-overrides' );

$GLOBALS['activity_boundary_options']['free_library_catalogue_visibility'] = 'members_only';
activity_boundary_assert( ! free_library_item_allows_public_activity( $public ), 'activity-boundary-default-access-inherits-a-members-only-catalogue' );
activity_boundary_assert( free_library_item_allows_public_activity( activity_boundary_item( array( 'access_level' => 'public' ) ) ), 'activity-boundary-explicit-public-access-overrides-a-members-only-catalogue' );
$GLOBALS['activity_boundary_options']['free_library_catalogue_visibility'] = 'public';

$owned = activity_boundary_item( array(
    'lms_mode' => 1,
    'extra_data' => wp_json_encode( array(
        'lms_course_id' => 81,
        'lms_sync_mode' => 'owned',
        'lms_entity_type' => 'course',
    ) ),
) );
activity_boundary_assert( ! free_library_item_allows_public_activity( $owned ), 'activity-boundary-never-assigns-library-owned-activity-to-an-lms-projection' );

$GLOBALS['activity_boundary_item'] = $public;
$GLOBALS['activity_boundary_term_queries'] = 0;
$GLOBALS['activity_boundary_enqueued'] = array();
activity_boundary_reset_access_trace();
$rendered = $integration->render_library_activity_content( 'before [free-library-activity-card item_id="71"] after' );
activity_boundary_assert( false !== strpos( $rendered, 'fl-bp-card' ) && false !== strpos( $rendered, 'Public &lt;Resource&gt;' ), 'activity-boundary-renders-and-escapes-an-authorized-current-item' );
activity_boundary_assert( array( 'free-library-activity' ) === $GLOBALS['activity_boundary_enqueued'], 'activity-boundary-enqueues-card-css-only-after-current-record-authorization' );
activity_boundary_assert( 0 === $GLOBALS['activity_boundary_term_queries'], 'activity-boundary-card-reads-no-terms' );
activity_boundary_assert( $public_policy_profile['principal_reads'] + 1 === (int) $GLOBALS['activity_boundary_current_user_reads'], 'activity-boundary-item-card-performs-the-legacy-profile-and-one-policy-principal-read' );
activity_boundary_assert( activity_boundary_gateway_trace_is_empty(), 'activity-boundary-item-card-does-not-invoke-the-lms-gateway' );

$GLOBALS['activity_boundary_item'] = activity_boundary_item( array( 'visibility' => 'private' ) );
$GLOBALS['activity_boundary_enqueued'] = array();
$GLOBALS['activity_boundary_term_queries'] = 0;
activity_boundary_reset_access_trace();
activity_boundary_assert( '' === $integration->render_library_activity_content( '[free-library-activity-card item_id="71"]' ), 'activity-boundary-hides-a-stale-item-card-after-visibility-revocation' );
activity_boundary_assert( array() === $GLOBALS['activity_boundary_enqueued'] && 0 === $GLOBALS['activity_boundary_term_queries'], 'activity-boundary-revocation-precedes-assets-and-card-enrichment' );
activity_boundary_assert( activity_boundary_access_trace_is_empty(), 'activity-boundary-private-revocation-precedes-helper-and-policy-calls' );

$GLOBALS['activity_boundary_item'] = activity_boundary_item( array( 'access_level' => 'members_only' ) );
activity_boundary_reset_access_trace();
activity_boundary_assert( '' === $integration->render_library_activity_content( '[free-library-activity-card item_id="71"]' ), 'activity-boundary-hides-a-stale-members-only-item-card' );
activity_boundary_assert( activity_boundary_access_trace_is_empty(), 'activity-boundary-members-only-revocation-precedes-helper-and-policy-calls' );

$GLOBALS['activity_boundary_item'] = $owned;
activity_boundary_reset_access_trace();
activity_boundary_assert( '' === $integration->render_library_activity_content( '[free-library-activity-card item_id="71"]' ), 'activity-boundary-hides-an-lms-owned-item-from-library activity' );
activity_boundary_assert( activity_boundary_access_trace_is_empty(), 'activity-boundary-owned-projection-is-rejected-before-helper-policy-and-lms-gateway' );

$missing_mode = activity_boundary_item( array(
    'lms_mode' => 1,
    'extra_data' => wp_json_encode( array(
        'lms_course_id' => 82,
        'lms_entity_type' => 'course',
    ) ),
) );
$GLOBALS['activity_boundary_item'] = $missing_mode;
activity_boundary_reset_access_trace();
activity_boundary_assert( '' === $integration->render_library_activity_content( '[free-library-activity-card item_id="71"]' ), 'activity-boundary-hides-a-legacy-owned-item-from-library-activity' );
activity_boundary_assert( activity_boundary_access_trace_is_empty(), 'activity-boundary-legacy-owned-projection-is-rejected-before-helper-policy-and-lms-gateway' );

$ambiguous = activity_boundary_item( array(
    'lms_mode' => 1,
    'extra_data' => '{"lms_course_id":"not-an-id","lms_entity_type":"course"}',
) );
$GLOBALS['activity_boundary_item'] = $ambiguous;
activity_boundary_reset_access_trace();
activity_boundary_assert( '' === $integration->render_library_activity_content( '[free-library-activity-card item_id="71"]' ), 'activity-boundary-hides-an-ambiguous-projection-from-library-activity' );
activity_boundary_assert( activity_boundary_access_trace_is_empty(), 'activity-boundary-ambiguous-projection-is-rejected-before-helper-policy-and-lms-gateway' );

$GLOBALS['activity_boundary_item'] = null;
activity_boundary_reset_access_trace();
activity_boundary_assert( '' === $integration->render_library_activity_content( '[free-library-activity-card item_id="71"]' ), 'activity-boundary-missing-item-is-rejected-before-helper-and-policy-calls' );
activity_boundary_assert( activity_boundary_access_trace_is_empty(), 'activity-boundary-missing-item-has-no-access-side-effects' );

$GLOBALS['activity_boundary_item'] = $public;
$GLOBALS['activity_boundary_comment'] = (object) array(
    'id' => 91,
    'item_id' => 71,
    'type' => 'comment',
    'status' => 'approved',
    'rating' => 0,
    'content' => 'A <script>bad()</script> useful comment.',
);
$GLOBALS['activity_boundary_enqueued'] = array();
activity_boundary_reset_access_trace();
$rendered = $integration->render_library_activity_content( '[free-library-comment-activity-card comment_id="91"]' );
activity_boundary_assert( false !== strpos( $rendered, 'A bad() useful comment.' ) && false === strpos( $rendered, '<script>' ), 'activity-boundary-renders-only-escaped-approved-comment-content' );
activity_boundary_assert( $public_policy_profile['principal_reads'] + 1 === (int) $GLOBALS['activity_boundary_current_user_reads'], 'activity-boundary-comment-card-performs-the-legacy-profile-and-one-policy-principal-read' );
activity_boundary_assert( activity_boundary_gateway_trace_is_empty(), 'activity-boundary-comment-card-does-not-invoke-the-lms-gateway' );
$public_comment_rendered = $rendered;

foreach ( array(
    'owned'        => $owned,
    'missing_mode' => $missing_mode,
    'ambiguous'    => $ambiguous,
) as $projection_kind => $projection_item ) {
    $GLOBALS['activity_boundary_item'] = $projection_item;
    $GLOBALS['activity_boundary_enqueued'] = array();
    $GLOBALS['activity_boundary_term_queries'] = 0;
    activity_boundary_reset_access_trace();
    $projection_comment = $integration->render_library_activity_content( '[free-library-comment-activity-card comment_id="91"]' );
    activity_boundary_assert( '' === $projection_comment, 'activity-boundary-' . $projection_kind . '-comment-parent-is-hidden-before-policy' );
    activity_boundary_assert( array() === $GLOBALS['activity_boundary_enqueued'] && 0 === $GLOBALS['activity_boundary_term_queries'], 'activity-boundary-' . $projection_kind . '-comment-parent-denial-precedes-assets-and-enrichment' );
    activity_boundary_assert( activity_boundary_access_trace_is_empty(), 'activity-boundary-' . $projection_kind . '-comment-parent-denial-has-no-helper-policy-or-gateway-trace' );
}

$linked = activity_boundary_item( array(
    'lms_mode' => 1,
    'extra_data' => wp_json_encode( array(
        'lms_course_id' => 83,
        'lms_sync_mode' => 'linked',
        'lms_entity_type' => 'course',
    ) ),
) );
$GLOBALS['activity_boundary_item'] = $linked;
$GLOBALS['activity_boundary_enqueued'] = array();
$GLOBALS['activity_boundary_term_queries'] = 0;
activity_boundary_reset_access_trace();
$linked_comment = $integration->render_library_activity_content( '[free-library-comment-activity-card comment_id="91"]' );
activity_boundary_assert( $public_comment_rendered === $linked_comment, 'activity-boundary-linked-comment-parent-preserves-approved-comment-output' );
activity_boundary_assert( array( 'free-library-activity' ) === $GLOBALS['activity_boundary_enqueued'] && 0 === $GLOBALS['activity_boundary_term_queries'], 'activity-boundary-linked-comment-parent-preserves-asset-and-enrichment-shape' );
activity_boundary_assert( $public_policy_profile['principal_reads'] + 1 === (int) $GLOBALS['activity_boundary_current_user_reads'], 'activity-boundary-linked-comment-parent-performs-the-legacy-profile-and-one-policy-principal-read' );
activity_boundary_assert( activity_boundary_gateway_trace_is_empty(), 'activity-boundary-linked-comment-parent-does-not-invoke-the-lms-gateway' );
activity_boundary_reset_access_trace();
$linked_policy_decision = Free_Library_Policy_Service::decide_item_metadata_view( $linked, '' );
activity_boundary_assert( ! empty( $linked_policy_decision['allowed'] ) && empty( $linked_policy_decision['credential']['present'] ), 'activity-boundary-linked-comment-parent-uses-an-empty-redacted-credential' );
activity_boundary_reset_access_trace();

$GLOBALS['activity_boundary_comment']->status = 'pending';
$GLOBALS['activity_boundary_enqueued'] = array();
activity_boundary_reset_access_trace();
activity_boundary_assert( '' === $integration->render_library_activity_content( '[free-library-comment-activity-card comment_id="91"]' ), 'activity-boundary-hides-a-non-approved-comment-card' );
activity_boundary_assert( array() === $GLOBALS['activity_boundary_enqueued'], 'activity-boundary-comment-status-denial-precedes-card-assets' );
activity_boundary_assert( activity_boundary_access_trace_is_empty(), 'activity-boundary-comment-status-denial-precedes-helper-and-policy-calls' );

$GLOBALS['activity_boundary_comment']->status = 'approved';
$GLOBALS['activity_boundary_item'] = activity_boundary_item( array( 'status' => 'trash' ) );
activity_boundary_reset_access_trace();
activity_boundary_assert( '' === $integration->render_library_activity_content( '[free-library-comment-activity-card comment_id="91"]' ), 'activity-boundary-hides-a-comment-activity-after-parent-item withdrawal' );
activity_boundary_assert( activity_boundary_access_trace_is_empty(), 'activity-boundary-withdrawn-parent-precedes-helper-and-policy-calls' );

$GLOBALS['activity_boundary_comment'] = null;
activity_boundary_reset_access_trace();
activity_boundary_assert( '' === $integration->render_library_activity_content( '[free-library-comment-activity-card comment_id="91"]' ), 'activity-boundary-missing-comment-is-rejected-before-helper-and-policy-calls' );
activity_boundary_assert( activity_boundary_access_trace_is_empty(), 'activity-boundary-missing-comment-has-no-access-side-effects' );

$plain = '<p>Ordinary BuddyPress activity.</p>';
activity_boundary_assert( $plain === $integration->render_library_activity_content( $plain ), 'activity-boundary-leaves-unrelated-BuddyPress-content-unchanged' );

echo 'Activity boundary regression tests passed (' . (int) $GLOBALS['activity_boundary_assertions'] . " assertions).\n";
