<?php

declare(strict_types=1);

/**
 * Regression coverage for the authority order at privileged delivery paths.
 *
 * A WordPress editor can inspect Library records, but is not implicitly LMS
 * enrolled. These checks use the real Free Library helper, item-read service,
 * and delivery controllers with a versioned gateway fixture.
 */

define( 'ABSPATH', __DIR__ . DIRECTORY_SEPARATOR );
define( 'AUTH_SALT', 'free-library-lms-editor-authority-regression-salt' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'FREE_LIBRARY_PREFIX', 'free_library' );

$GLOBALS['lms_editor_gateway_state'] = 'deny';
$GLOBALS['lms_editor_gateway_actions'] = array();
$GLOBALS['lms_editor_enrichment_queries'] = 0;
$GLOBALS['lms_editor_can_edit'] = true;
$GLOBALS['lms_editor_user_id'] = 77;
$GLOBALS['lms_editor_query_vars'] = array();

function lms_editor_assert( $condition, $message ) {
    if ( $condition ) return;
    fwrite( STDERR, "FAIL: {$message}\n" );
    exit( 1 );
}

function __( $text, $domain = null ) { unset( $domain ); return $text; }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) ); }
function sanitize_text_field( $value ) { return trim( (string) $value ); }
function sanitize_file_name( $value ) { return preg_replace( '/[^A-Za-z0-9._-]/', '-', (string) $value ); }
function get_current_user_id() { return (int) $GLOBALS['lms_editor_user_id']; }
function current_user_can( $capability ) {
    return ! empty( $GLOBALS['lms_editor_can_edit'] )
        && in_array( $capability, array( 'edit_others_posts', 'manage_options' ), true );
}
function is_user_logged_in() { return true; }
function iarf_user_is_approved( $user_id ) { return 77 === (int) $user_id; }
function apply_filters( $hook, $value ) { unset( $hook ); return $value; }
function get_option( $name, $default = false ) {
    $localization_options = array(
        'free_library_localization_migration_pending' => 'no',
        'free_library_version'                        => '1.7.28',
        'free_library_localization_enabled'           => true,
    );
    return array_key_exists( $name, $localization_options ) ? $localization_options[ $name ] : $default;
}
function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) { unset( $hook, $callback, $priority, $accepted_args ); }
function add_filter( $hook, $callback, $priority = 10, $accepted_args = 1 ) { unset( $hook, $callback, $priority, $accepted_args ); }
function status_header( $status ) { unset( $status ); }
function remove_action( $hook, $callback, $priority = 10 ) { unset( $hook, $callback, $priority ); }
function is_admin() { return false; }
function get_query_var( $name, $default = '' ) { return $GLOBALS['lms_editor_query_vars'][ $name ] ?? $default; }
function sanitize_title( $value ) { return strtolower( preg_replace( '/[^a-z0-9]+/i', '-', trim( (string) $value ) ) ); }
function rest_url( $path ) { return 'https://library.invalid/wp-json/' . ltrim( (string) $path, '/' ); }
function add_query_arg( $key, $value, $url ) { return (string) $url . '?' . rawurlencode( (string) $key ) . '=' . rawurlencode( (string) $value ); }
function wp_json_encode( $value ) { return json_encode( $value, JSON_UNESCAPED_SLASHES ); }
function wp_unslash( $value ) { return $value; }
function wp_normalize_path( $value ) { return str_replace( '\\', '/', (string) $value ); }
function wp_upload_dir() { return array( 'basedir' => sys_get_temp_dir() ); }
function get_attached_file( $id ) { unset( $id ); return ''; }
function trailingslashit( $value ) { return rtrim( (string) $value, '/' ) . '/'; }
function user_trailingslashit( $value ) { return trailingslashit( $value ); }

final class WP_Error {
    private $code;
    private $data;

    public function __construct( $code, $message = '', $data = array() ) {
        unset( $message );
        $this->code = $code;
        $this->data = $data;
    }

    public function get_error_code() { return $this->code; }
    public function get_error_data() { return $this->data; }
}

final class WP_REST_Response {
    public $data;
    public $status;

    public function __construct( $data, $status = 200 ) {
        $this->data = $data;
        $this->status = $status;
    }
}

class WP_REST_Controller {}

final class Free_Library_REST_API {
    public static function instance() { return new self(); }
    public function get_namespace() { return 'free-library/v1'; }
}

final class Free_Library_Database {
    public static function instance() { return new self(); }
    public function get_table_name( $name ) { return 'wp_free_library_' . $name; }
}

final class Free_Library_Localization_Service {
    public function get_item_row( $item_id ) {
        return (int) $item_id === (int) $GLOBALS['lms_editor_item']->id
            ? (array) $GLOBALS['lms_editor_item']
            : null;
    }

    public function migration_required_error() {
        return new WP_Error( 'free_library_migration_required', '', array( 'status' => 503 ) );
    }
}

final class Free_Library_Local_Storage {
    public function get_path( $reference ) {
        unset( $reference );
        lms_editor_assert( false, 'a denied LMS cover must not resolve a local path' );
        return '';
    }
}

final class LMS_Editor_Authority_Request implements ArrayAccess {
    private $route;
    private $params;

    public function __construct( array $route, array $params = array() ) {
        $this->route = $route;
        $this->params = $params;
    }

    public function get_param( $name ) { return $this->params[ $name ] ?? null; }

	/**
	 * Supply the standard WordPress request header accessor.
	 *
	 * @param string $key Requested header name.
	 * @return null No header is set in this fixture.
	 */
	public function get_header( $key ) {
		unset( $key );
		return null;
	}

    #[\ReturnTypeWillChange]
    public function offsetExists( $offset ) { return array_key_exists( $offset, $this->route ); }
    #[\ReturnTypeWillChange]
    public function offsetGet( $offset ) { return $this->route[ $offset ] ?? null; }
    #[\ReturnTypeWillChange]
    public function offsetSet( $offset, $value ) { $this->route[ $offset ] = $value; }
    #[\ReturnTypeWillChange]
    public function offsetUnset( $offset ) { unset( $this->route[ $offset ] ); }
}

final class LMS_Editor_Authority_DB {
    public $prefix = 'wp_';
    public $last_error = '';

	/**
	 * Escape LIKE values as wpdb does.
	 *
	 * @param string $value Literal value.
	 * @return string
	 */
	public function esc_like( $value ) {
		return addcslashes( (string) $value, '_%\\' );
	}

	/**
	 * Render bound tables while preserving this double's recorded value suffix.
	 *
	 * @param string $query SQL template.
	 * @param mixed  ...$args Bound identifiers and values.
	 * @return string Query used by finite fixture dispatch.
	 */
	public function prepare( $query, ...$args ) {
		$index    = 0;
		$prepared = preg_replace_callback(
			'/%[ids]/',
			static function ( $parts ) use ( $args, &$index ) {
				$value = $args[ $index++ ] ?? null;
				return '%i' === $parts[0] ? '`' . str_replace( '`', '``', (string) $value ) . '`' : $parts[0];
			},
			$query
		);
		return (string) $prepared . ' /* ' . implode( '|', array_map( 'strval', $args ) ) . ' */';
	}

    public function get_var( $query ) {
        // Undo esc_like() in the recorded values before dispatching on table names.
        $query = str_replace( '\\', '', (string) $query );
        if ( false !== strpos( $query, 'SHOW TABLES LIKE' ) && false !== strpos( $query, 'free_library_item_localization_versions' ) ) {
            return 'wp_free_library_item_localization_versions';
        }
        if ( false !== strpos( $query, 'SHOW TABLES LIKE' ) && false !== strpos( $query, 'free_library_item_localization_suggestions' ) ) {
            return 'wp_free_library_item_localization_suggestions';
        }
        if ( false !== strpos( $query, 'SHOW TABLES LIKE' ) && false !== strpos( $query, 'free_library_item_localizations' ) ) {
            return 'wp_free_library_item_localizations';
        }
        if ( false !== strpos( $query, 'SHOW TABLES LIKE' ) && false !== strpos( $query, 'free_library_lms_projection_revisions' ) ) {
            return 'wp_free_library_lms_projection_revisions';
        }
		if ( false !== strpos( $query, 'SHOW COLUMNS FROM' ) ) {
            return 'readiness_status';
        }
		if ( false !== strpos( $query, 'SHOW INDEX FROM' ) ) {
            return 'language_state';
        }
        return 0;
    }

    public function get_row( $query, $output = 'OBJECT' ) {
        if ( false !== strpos( $query, 'wp_free_library_item_versions' ) ) {
            return $GLOBALS['lms_editor_version'];
        }
        if ( false !== strpos( $query, 'wp_free_library_items' ) ) {
            return ARRAY_A === $output && null !== $GLOBALS['lms_editor_item'] ? (array) $GLOBALS['lms_editor_item'] : $GLOBALS['lms_editor_item'];
        }
        return null;
    }

    public function get_results( $query, $output = OBJECT ) {
        unset( $query, $output );
        $GLOBALS['lms_editor_enrichment_queries']++;
        return array();
    }
}

final class LMS_Editor_Authority_Query {
    public $is_404 = false;

    public function is_main_query() { return true; }
    public function set_404() { $this->is_404 = true; }
}

final class IARF_LMS_Library_Gateway {
    public const CONTRACT_VERSION = 1;

    public static function contract_version() { return self::CONTRACT_VERSION; }

    public static function readiness() {
        $unready = 'unready' === $GLOBALS['lms_editor_gateway_state'];
        return array(
            'contract_version'      => 1,
            'ready'                 => ! $unready,
            'status'                => $unready ? 'migration_pending' : 'ready',
            'reason'                => $unready ? 'migration_pending' : 'ready',
            'installed_db_version'  => '1',
            'required_db_version'   => '1',
        );
    }

    public static function authorize_projection( $course_id, $action, $user_id = null ) {
        $GLOBALS['lms_editor_gateway_actions'][] = array( (int) $course_id, (string) $action, (int) $user_id );
        $allow = 'allow' === $GLOBALS['lms_editor_gateway_state'];
        return array(
            'decision'              => $allow ? 'allow' : 'deny',
            'reason'                => $allow ? 'policy_allowed' : 'policy_denied',
            'course_id'             => (int) $course_id,
            'published_revision_id' => 9,
        );
    }

    public static function canonical_url( $course_id, $user_id = 0 ) {
        unset( $user_id );
        $allow = 'allow' === $GLOBALS['lms_editor_gateway_state'];
        return array(
            'decision'              => $allow ? 'allow' : 'deny',
            'reason'                => $allow ? 'policy_allowed' : 'policy_denied',
            'course_id'             => (int) $course_id,
            'published_revision_id' => 9,
            'url'                   => $allow ? 'https://network.invalid/courses/99/' : '',
        );
    }
}

function lms_editor_item( $kind = 'owned' ) {
    $extra = array( 'lms_course_id' => 99, 'lms_sync_mode' => $kind );
    if ( 'missing_mode' === $kind ) unset( $extra['lms_sync_mode'] );
    return (object) array(
        'id'               => 501,
        'author_id'        => 77,
        'status'           => 'publish',
        'visibility'       => 'private',
        'access_level'     => 'default',
        'sharing_token'    => 'editor-authority-share-token',
        'content_revision' => 3,
        'date_modified'    => '2026-08-12 09:00:00',
        'lms_mode'         => 'standalone' === $kind ? 0 : 1,
        'extra_data'       => 'standalone' === $kind ? array() : $extra,
        'thumbnail_path'   => 'private://owned-cover.png',
        'og_image_path'    => '',
        'slug'             => 'owned-projection',
    );
}

function lms_editor_version() {
    return (object) array(
        'id'               => 601,
        'item_id'          => 501,
        'readiness_status' => 'ready',
        'file_type'        => 'application/pdf',
        'original_filename' => 'owned.pdf',
        'source_type'      => 'local_file',
        'source_value'     => 'private://owned.pdf',
        'is_encrypted'     => 0,
    );
}

function lms_editor_reset_gateway() {
    $reflection = new ReflectionClass( Free_Library_LMS_Adapter::class );
    $property = $reflection->getProperty( 'gateway_readiness_cache' );
    $property->setValue( null, null );
    $GLOBALS['lms_editor_gateway_actions'] = array();
    $GLOBALS['lms_editor_enrichment_queries'] = 0;
}

function lms_editor_error( $response, $code, $status ) {
    return $response instanceof WP_Error
        && $code === $response->get_error_code()
        && (int) $status === (int) ( $response->get_error_data()['status'] ?? 0 );
}

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-media-capability.php';
require_once dirname( __DIR__ ) . '/free-library/includes/free-library-helpers.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-policy-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-read-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-reader-controller.php';
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-media-controller.php';
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-uploads-controller.php';
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-localizations-controller.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-router.php';

$GLOBALS['lms_editor_item'] = lms_editor_item();
$GLOBALS['lms_editor_version'] = lms_editor_version();
$GLOBALS['wpdb'] = new LMS_Editor_Authority_DB();
$reader = new Free_Library_REST_Reader_Controller();
$downloads = ( new ReflectionClass( Free_Library_REST_Uploads_Controller::class ) )->newInstanceWithoutConstructor();
$media = new Free_Library_REST_Media_Controller();
$localizations = new Free_Library_REST_Localizations_Controller();
$router = Free_Library_Router::instance();

foreach ( array( 'deny', 'unready' ) as $state ) {
    $GLOBALS['lms_editor_gateway_state'] = $state;
    lms_editor_reset_gateway();
    $permission = $localizations->read_localizations_permissions_check( new LMS_Editor_Authority_Request( array( 'id' => 501 ) ) );
    lms_editor_assert( false === $permission, $state . ': localization metadata fails closed for an owned LMS projection' );
    $localization_actions = $GLOBALS['lms_editor_gateway_actions'];
    lms_editor_assert(
        ( 'deny' === $state ? array( array( 99, 'overview', 77 ) ) : array() ) === $localization_actions,
        $state . ': localization metadata uses the real helper/adapter overview contract exactly once'
    );
}

foreach ( array( 'owned', 'missing_mode' ) as $projection_kind ) {
    foreach ( array( 'deny', 'unready' ) as $state ) {
        $GLOBALS['lms_editor_item'] = lms_editor_item( $projection_kind );
        $GLOBALS['lms_editor_gateway_state'] = $state;
        lms_editor_reset_gateway();
        $reader_metadata = $reader->get_reader_version( new LMS_Editor_Authority_Request( array( 'id' => 601 ) ) );
        lms_editor_assert( lms_editor_error( $reader_metadata, 'rest_forbidden', 403 ), $projection_kind . '/' . $state . ': Reader metadata fails closed' );
        lms_editor_assert(
            ( 'owned' === $projection_kind && 'deny' === $state ? array( array( 99, 'content', 77 ) ) : array() ) === $GLOBALS['lms_editor_gateway_actions'],
            $projection_kind . '/' . $state . ': Reader metadata maps content.read to exactly one LMS content decision'
        );

        lms_editor_reset_gateway();
        $reader_capability = Free_Library_Media_Capability::issue( $GLOBALS['lms_editor_item'], 'reader', 'version', 601 );
        $reader_asset = $reader->stream_reader_asset( new LMS_Editor_Authority_Request( array( 'id' => 601 ), array( 'media_cap' => $reader_capability ) ) );
        lms_editor_assert( lms_editor_error( $reader_asset, 'rest_forbidden', 403 ), $projection_kind . '/' . $state . ': Reader capability cannot bypass current LMS authority' );
        lms_editor_assert(
            ( 'owned' === $projection_kind && 'deny' === $state ? array( array( 99, 'content', 77 ), array( 99, 'content', 77 ) ) : array() ) === $GLOBALS['lms_editor_gateway_actions'],
            $projection_kind . '/' . $state . ': Reader rechecks signed credential and independent current LMS content authority'
        );

        lms_editor_reset_gateway();
        $download_capability = Free_Library_Media_Capability::issue( $GLOBALS['lms_editor_item'], 'download', 'version', 601 );
        $download_permission = $downloads->check_download_permissions(
            new LMS_Editor_Authority_Request(
                array( 'type' => 'version', 'id' => 601 ),
                array( 'media_cap' => $download_capability )
            )
        );
        lms_editor_assert( false === $download_permission, $projection_kind . '/' . $state . ': download capability cannot bypass current LMS authority' );
        lms_editor_assert(
            ( 'owned' === $projection_kind && 'deny' === $state ? array( array( 99, 'content', 77 ), array( 99, 'content', 77 ) ) : array() ) === $GLOBALS['lms_editor_gateway_actions'],
            $projection_kind . '/' . $state . ': Download rechecks signed credential and independent current LMS content authority'
        );

        lms_editor_reset_gateway();
        $cover_capability = Free_Library_Media_Capability::issue( $GLOBALS['lms_editor_item'], 'cover', 'cover', 'thumbnail' );
        $cover_response = $media->serve_item_cover(
            new LMS_Editor_Authority_Request(
                array( 'id' => 501, 'profile' => 'thumbnail' ),
                array( 'media_cap' => $cover_capability )
            )
        );
        lms_editor_assert( lms_editor_error( $cover_response, 'rest_forbidden', 403 ), $projection_kind . '/' . $state . ': cover capability cannot bypass current LMS authority' );
        lms_editor_assert(
            ( 'owned' === $projection_kind && 'deny' === $state ? array( array( 99, 'overview', 77 ), array( 99, 'overview', 77 ) ) : array() ) === $GLOBALS['lms_editor_gateway_actions'],
            $projection_kind . '/' . $state . ': Cover rechecks signed credential and independent current LMS overview authority'
        );
    }
}

$GLOBALS['lms_editor_item'] = lms_editor_item( 'ambiguous' );
$GLOBALS['lms_editor_gateway_state'] = 'deny';
$GLOBALS['lms_editor_can_edit'] = false;
lms_editor_reset_gateway();
$ambiguous_cover_capability = Free_Library_Media_Capability::issue( $GLOBALS['lms_editor_item'], 'cover', 'cover', 'thumbnail' );
$ambiguous_cover_response = $media->serve_item_cover(
    new LMS_Editor_Authority_Request(
        array( 'id' => 501, 'profile' => 'thumbnail' ),
        array( 'media_cap' => $ambiguous_cover_capability )
    )
);
lms_editor_assert( lms_editor_error( $ambiguous_cover_response, 'cover_not_found', 404 ), 'ambiguous/non-editor: cover capability remains non-enumerable' );
lms_editor_assert( array() === $GLOBALS['lms_editor_gateway_actions'], 'ambiguous/non-editor: cover denial does not call gateway authority' );
$GLOBALS['lms_editor_can_edit'] = true;
$GLOBALS['lms_editor_item'] = lms_editor_item();

foreach ( array( 'owned', 'missing_mode' ) as $projection_kind ) {
    foreach ( array( 'deny', 'unready' ) as $state ) {
        $GLOBALS['lms_editor_item'] = lms_editor_item( $projection_kind );
        $GLOBALS['lms_editor_gateway_state'] = $state;
        $GLOBALS['lms_editor_user_id'] = 0;
        $GLOBALS['lms_editor_can_edit'] = false;
        $GLOBALS['lms_editor_query_vars'] = array( 'free_library_item_slug' => 'owned-projection' );
        $GLOBALS['free_library_current_entity'] = null;
        lms_editor_reset_gateway();
        $router_query = new LMS_Editor_Authority_Query();
        $router->override_main_query_for_item( $router_query );
        lms_editor_assert( ! $router_query->is_404 && array( 'type' => 'view', 'data' => array( 'view' => 'item', 'missing' => true ) ) === $GLOBALS['free_library_current_entity'], $projection_kind . '/' . $state . ': anonymous Router alias answers like an unknown address' );
        lms_editor_assert(
            ( 'owned' === $projection_kind && 'deny' === $state ? array( array( 99, 'overview', 0 ) ) : array() ) === $GLOBALS['lms_editor_gateway_actions'],
            $projection_kind . '/' . $state . ': Router metadata maps to the exact LMS overview boundary'
        );
    }
}

$GLOBALS['lms_editor_item'] = lms_editor_item( 'ambiguous' );
$GLOBALS['lms_editor_gateway_state'] = 'deny';
$GLOBALS['lms_editor_user_id'] = 0;
$GLOBALS['lms_editor_can_edit'] = false;
$GLOBALS['lms_editor_query_vars'] = array( 'free_library_item_slug' => 'owned-projection' );
$GLOBALS['free_library_current_entity'] = null;
lms_editor_reset_gateway();
$ambiguous_router_query = new LMS_Editor_Authority_Query();
$router->override_main_query_for_item( $ambiguous_router_query );
lms_editor_assert( ! $ambiguous_router_query->is_404 && array( 'type' => 'view', 'data' => array( 'view' => 'item', 'missing' => true ) ) === $GLOBALS['free_library_current_entity'], 'ambiguous/anonymous: Router alias answers like an unknown address' );
lms_editor_assert( array() === $GLOBALS['lms_editor_gateway_actions'], 'ambiguous/anonymous: Router denial does not call gateway authority' );

$GLOBALS['lms_editor_user_id'] = 77;
$GLOBALS['lms_editor_can_edit'] = true;
$GLOBALS['lms_editor_query_vars'] = array();
$GLOBALS['lms_editor_item'] = lms_editor_item();

foreach ( array( 'deny', 'unready' ) as $state ) {
    $GLOBALS['lms_editor_gateway_state'] = $state;
    lms_editor_reset_gateway();
    $item = $GLOBALS['lms_editor_item'];
    $reader_capability = Free_Library_Media_Capability::issue( $item, 'reader', 'version', 601 );
    $download_capability = Free_Library_Media_Capability::issue( $item, 'download', 'item', 501 );
    $cover_capability = Free_Library_Media_Capability::issue( $item, 'cover', 'cover', 'thumbnail' );

	// ADR-0167 keeps unavailable metadata distinct from a clean authority denial.
	$metadata_code   = 'unready' === $state ? 'catalogue_unavailable' : 'rest_forbidden';
	$metadata_status = 'unready' === $state ? 503 : 403;
	$direct          = ( new Free_Library_Item_Read_Service() )->get_item( 501 );
	lms_editor_assert( lms_editor_error( $direct, $metadata_code, $metadata_status ), $state . ': approved editor cannot receive owned direct item content' );
    lms_editor_assert( 0 === $GLOBALS['lms_editor_enrichment_queries'], $state . ': denied direct item does not reach enrichment or serialize delivery material' );
    $direct_actions = array_column( $GLOBALS['lms_editor_gateway_actions'], 1 );
    lms_editor_assert(
        ( 'deny' === $state ? array( 'overview' ) : array() ) === $direct_actions,
        $state . ': direct item metadata reaches the action-specific LMS authority at most once'
    );

    $metadata = $reader->get_reader_version( new LMS_Editor_Authority_Request( array( 'id' => 601 ) ) );
	// The Reader's earlier content gate retains its independent 403 contract.
	lms_editor_assert( lms_editor_error( $metadata, 'rest_forbidden', 403 ), $state . ': approved editor cannot obtain Reader metadata or capability' );
    lms_editor_assert( ! ( $metadata instanceof WP_REST_Response ), $state . ': denied Reader metadata has no asset URL or media capability' );

    $asset = $reader->stream_reader_asset( new LMS_Editor_Authority_Request( array( 'id' => 601 ), array( 'media_cap' => $reader_capability ) ) );
    lms_editor_assert( lms_editor_error( $asset, 'rest_forbidden', 403 ), $state . ': approved editor capability cannot stream owned Reader asset' );

    $download = $downloads->check_download_permissions( new LMS_Editor_Authority_Request( array( 'type' => 'item', 'id' => 501 ), array( 'media_cap' => $download_capability ) ) );
    lms_editor_assert( false === $download, $state . ': approved editor capability cannot download owned binary content' );

    $cover = $media->serve_item_cover( new LMS_Editor_Authority_Request( array( 'id' => 501, 'profile' => 'thumbnail' ), array( 'media_cap' => $cover_capability ) ) );
    lms_editor_assert( lms_editor_error( $cover, 'rest_forbidden', 403 ), $state . ': approved editor capability cannot receive owned cover' );

    if ( 'deny' === $state ) {
        $actions = array_column( $GLOBALS['lms_editor_gateway_actions'], 1 );
        lms_editor_assert( in_array( 'overview', $actions, true ) && in_array( 'content', $actions, true ), 'deny: owned view and binary paths call their action-specific LMS authority' );
    } else {
        lms_editor_assert( array() === $GLOBALS['lms_editor_gateway_actions'], 'unready: adapter fails closed before calling the gateway authorization method' );
    }
}

$GLOBALS['lms_editor_gateway_state'] = 'allow';
lms_editor_reset_gateway();
lms_editor_assert( free_library_can_user_access_item( lms_editor_item(), 'view' ), 'LMS allow permits an approved editor to view an owned projection' );
lms_editor_assert( free_library_can_user_access_item( lms_editor_item(), 'download' ), 'LMS allow permits an approved editor to read owned content' );
$allow_actions = array_column( $GLOBALS['lms_editor_gateway_actions'], 1 );
lms_editor_assert( array( 'overview', 'content' ) === $allow_actions, 'LMS allow retains action-specific overview and content decisions' );

$GLOBALS['lms_editor_gateway_state'] = 'deny';
lms_editor_reset_gateway();
lms_editor_assert( free_library_can_user_access_item( lms_editor_item( 'standalone' ), 'download' ), 'WordPress editor compatibility remains for standalone Library content' );
lms_editor_assert( free_library_can_user_access_item( lms_editor_item( 'linked' ), 'download' ), 'WordPress editor compatibility remains for linked Library content' );
lms_editor_assert( array() === $GLOBALS['lms_editor_gateway_actions'], 'standalone and linked editor access never calls LMS authority' );

$redact = new ReflectionMethod( Free_Library_Item_Read_Service::class, 'redact_lms_unavailable_delivery_material' );
$redacted = $redact->invoke( new Free_Library_Item_Read_Service(), array(
    'id'              => 501,
    'lms_managed'     => true,
    'versions'        => array( array( 'url' => 'https://library.invalid/download?media_cap=secret', 'source_value' => 'private://owned.pdf' ) ),
    'assets'          => array( array( 'url' => 'https://library.invalid/download?media_cap=secret' ) ),
    'translations'    => array( array( 'url' => 'https://library.invalid/download?media_cap=secret' ) ),
    'subtitles'       => array( array( 'url' => 'https://library.invalid/download?media_cap=secret' ) ),
    'transcripts'     => array( array( 'url' => 'https://library.invalid/download?media_cap=secret' ) ),
    'media_tracks'    => array( array( 'url' => 'https://library.invalid/download?media_cap=secret' ) ),
    'source_url'      => 'https://library.invalid/download?media_cap=secret',
    'download_url'    => 'https://library.invalid/download?media_cap=secret',
    'source_type'     => 'local_file',
    'source_value'    => 'private://owned.pdf',
    'thumbnail_path'  => 'private://owned-cover.png',
    'thumbnail_url'   => 'https://library.invalid/cover?media_cap=secret',
    'cover_url'       => 'https://library.invalid/cover?media_cap=secret',
    'sharing_token'   => 'reusable-share-token',
) );
lms_editor_assert(
    array() === $redacted['versions']
    && array() === $redacted['assets']
    && array() === $redacted['translations']
    && array() === $redacted['subtitles']
    && array() === $redacted['transcripts']
    && array() === $redacted['media_tracks'],
    'denied editor catalogue diagnostics contain no serialized versions or media tracks'
);
foreach ( array( 'source_url', 'download_url', 'source_type', 'source_value', 'thumbnail_path', 'thumbnail_url', 'cover_url', 'sharing_token' ) as $forbidden_field ) {
    lms_editor_assert( ! array_key_exists( $forbidden_field, $redacted ), 'denied editor catalogue diagnostics remove ' . $forbidden_field );
}

echo "LMS editor authority regression passed.\n";
