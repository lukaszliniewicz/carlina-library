<?php

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );
define( 'FREE_LIBRARY_PREFIX', 'free_library' );

$GLOBALS['moderation_transition_assertions'] = 0;
$GLOBALS['moderation_transition_routes'] = array();
$GLOBALS['moderation_transition_editor'] = true;
$GLOBALS['moderation_transition_writable'] = true;
$GLOBALS['moderation_transition_cache_bumps'] = 0;
$GLOBALS['moderation_transition_activity_result'] = 0;
$GLOBALS['moderation_transition_activity_calls'] = array();
$GLOBALS['moderation_transition_event_log'] = array();
$GLOBALS['moderation_transition_catalogue_visibility'] = 'public';
$GLOBALS['moderation_transition_activity_policy_calls'] = array();

final class WP_Error {
    private $code;
    private $data;
	/**
	 * Finite error message exposed by the response.
	 *
	 * @var string
	 */
	private $message;

    public function __construct( $code, $message = '', $data = array() ) {
		$this->code    = $code;
		$this->data    = $data;
		$this->message = $message;
    }

    public function get_error_code() {
        return $this->code;
    }

	/**
	 * Return the visible diagnostic for redaction assertions.
	 *
	 * @return string
	 */
	public function get_error_message() {
		return $this->message;
	}

    public function get_error_data() {
        return $this->data;
    }
}

final class WP_REST_Response {
    public $data;
    public $status;

    public function __construct( $data, $status = 200 ) {
        $this->data = $data;
        $this->status = (int) $status;
    }
}

final class WP_REST_Server {
    const CREATABLE = 'CREATABLE';
}

final class Moderation_Transition_Request implements ArrayAccess {
    private $params;

    public function __construct( array $params = array() ) {
        $this->params = $params;
    }

    #[\ReturnTypeWillChange]
    public function offsetExists( $offset ) {
        return array_key_exists( $offset, $this->params );
    }

    #[\ReturnTypeWillChange]
    public function offsetGet( $offset ) {
        return $this->params[ $offset ] ?? null;
    }

    #[\ReturnTypeWillChange]
    public function offsetSet( $offset, $value ) {
        $this->params[ $offset ] = $value;
    }

    #[\ReturnTypeWillChange]
    public function offsetUnset( $offset ) {
        unset( $this->params[ $offset ] );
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

final class Free_Library_Database {
    public static function instance() {
        return new self();
    }

    public function get_table_name( $name ) {
        return 'wp_free_library_' . $name;
    }
}

final class Moderation_Transition_WPDB {
    public $item;
	/**
	 * Native-style current database diagnostic.
	 *
	 * @var string
	 */
	public $last_error = '';
	/**
	 * Named injected read diagnostic.
	 *
	 * @var string
	 */
	public $read_error        = '';
    public $transition_result = 1;
    public $marker_result     = 1;
    public $selects = 0;
    public $updates = array();

    public function prepare( $query, ...$args ) {
        return (string) $query;
    }

    public function get_row( $query ) {
		++$this->selects;
		$this->last_error = $this->read_error;
        return $this->item;
    }

    public function get_var( $query ) {
        return 'Book';
    }

    public function update( $table, $data, $where, $formats = array(), $where_formats = array() ) {
        $this->record_update_event( $data );
        $this->updates[] = array(
            'data' => $data,
            'where' => $where,
            'formats' => $formats,
            'where_formats' => $where_formats,
        );

        if ( array_key_exists( 'status', $data ) ) {
            if ( false === $this->transition_result || 0 === $this->transition_result ) {
                return $this->transition_result;
            }
            if ( ! $this->item || (string) $this->item->status !== (string) ( $where['status'] ?? '' ) ) {
                return 0;
            }
            $this->item->status = $data['status'];
            return 1;
        }

        if ( $this->item && array_key_exists( 'post_to_activity', $data ) ) {
            if ( false === $this->marker_result ) {
                return false;
            }
            $this->item->post_to_activity = (int) $data['post_to_activity'];
        }
        return 1;
    }

    private function record_update_event( $data ) {
        $GLOBALS['moderation_transition_event_log'][] = array_key_exists( 'status', $data )
            ? 'transition_update'
            : 'marker_update';
    }
}

function get_option( $name, $fallback = false ) { return $fallback; }
function register_rest_route( $namespace, $route, $handlers ) {
    foreach ( $handlers as $handler ) {
        $GLOBALS['moderation_transition_routes'][] = array(
            'namespace' => $namespace,
            'route' => $route,
            'method' => $handler['methods'],
            'callback' => $handler['callback'][1],
            'permission' => $handler['permission_callback'][1],
        );
    }
}

function __( $value, $domain = null ) { return $value; }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function current_time( $type ) { return '2026-08-13 13:00:00'; }
function free_library_is_editor_or_admin() { return ! empty( $GLOBALS['moderation_transition_editor'] ); }
function free_library_assert_item_library_writable( $item ) { return $GLOBALS['moderation_transition_writable']; }
function free_library_bump_public_cache_version() {
    $GLOBALS['moderation_transition_cache_bumps']++;
    $GLOBALS['moderation_transition_event_log'][] = 'cache_bump';
    return (string) $GLOBALS['moderation_transition_cache_bumps'];
}
function free_library_get_item_permalink( $item_id ) { return 'https://example.test/library/item/' . (int) $item_id; }
function free_library_item_allows_public_activity( $item ) {
    $GLOBALS['moderation_transition_activity_policy_calls'][] = clone $item;
    if ( 'publish' !== (string) ( $item->status ?? '' ) ) return false;
    if ( 'public' !== (string) ( $item->visibility ?? '' ) || ! empty( $item->is_unlisted ) ) return false;
    $access_level = (string) ( $item->access_level ?? 'default' );
    if ( in_array( $access_level, array( 'public', 'public_view_private_access' ), true ) ) return true;
    return in_array( $access_level, array( '', 'default' ), true )
        && 'public' === $GLOBALS['moderation_transition_catalogue_visibility'];
}
if ( '--partial-actor-host' !== ( $argv[1] ?? '' ) ) {
    function bp_core_get_userlink( $user_id ) { return '<a>User ' . (int) $user_id . '</a>'; }
}
function bp_activity_add( $data ) {
    $GLOBALS['moderation_transition_event_log'][] = 'activity_add';
    $GLOBALS['moderation_transition_activity_calls'][] = $data;
    if ( $GLOBALS['moderation_transition_activity_result'] instanceof Throwable ) {
        throw $GLOBALS['moderation_transition_activity_result'];
    }
    return $GLOBALS['moderation_transition_activity_result'];
}

function moderation_transition_assert( $condition, $label ) {
    if ( ! $condition ) {
        fwrite( STDERR, 'FAIL: ' . $label . "\n" );
        exit( 1 );
    }
    $GLOBALS['moderation_transition_assertions']++;
}

function moderation_transition_error_is( $value, $code, $status ) {
    return $value instanceof WP_Error
        && $code === $value->get_error_code()
        && $status === (int) ( $value->get_error_data()['status'] ?? 0 );
}

function moderation_transition_seed( $id = 51 ) {
    $GLOBALS['moderation_transition_editor'] = true;
    $GLOBALS['moderation_transition_writable'] = true;
    $GLOBALS['moderation_transition_cache_bumps'] = 0;
    $GLOBALS['moderation_transition_activity_result'] = 0;
    $GLOBALS['moderation_transition_activity_calls'] = array();
    $GLOBALS['moderation_transition_event_log'] = array();
    $GLOBALS['moderation_transition_catalogue_visibility'] = 'public';
    $GLOBALS['moderation_transition_activity_policy_calls'] = array();
    $GLOBALS['wpdb']->item = (object) array(
        'id' => (int) $id,
        'status' => 'pending',
        'post_to_activity' => 0,
        'author_id' => 7,
        'title' => 'Pending submission',
        'is_recommendation' => 1,
        'visibility' => 'public',
        'is_unlisted' => 0,
        'access_level' => 'default',
        'lms_mode' => 0,
        'extra_data' => null,
    );
    $GLOBALS['wpdb']->transition_result = 1;
    $GLOBALS['wpdb']->marker_result = 1;
    $GLOBALS['wpdb']->selects = 0;
	$GLOBALS['wpdb']->last_error                            = '';
	$GLOBALS['wpdb']->read_error                            = '';
    $GLOBALS['wpdb']->updates = array();
}

$GLOBALS['wpdb'] = new Moderation_Transition_WPDB();

require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-moderation-controller.php';

$controller = new Free_Library_REST_Moderation_Controller();
$controller->register_routes();

if ( '--partial-actor-host' === ( $argv[1] ?? '' ) ) {
    moderation_transition_seed();
    $GLOBALS['wpdb']->item->post_to_activity = 1;
    $response = $controller->approve_submission( new Moderation_Transition_Request( array( 'id' => 51 ) ) );
    moderation_transition_assert( $response instanceof WP_REST_Response, 'moderation-transition-partial-actor-host-returns-success' );
    moderation_transition_assert( 'publish' === $GLOBALS['wpdb']->item->status, 'moderation-transition-partial-actor-host-commits-status' );
    moderation_transition_assert( array() === $GLOBALS['moderation_transition_activity_calls'], 'moderation-transition-partial-actor-host-skips-publication' );
    moderation_transition_assert( 1 === $GLOBALS['wpdb']->item->post_to_activity, 'moderation-transition-partial-actor-host-retains-marker' );
    moderation_transition_assert( array( 'transition_update', 'cache_bump' ) === $GLOBALS['moderation_transition_event_log'], 'moderation-transition-partial-actor-host-preserves-transition-cache-order' );
    echo 'Moderation transition partial actor-host regression passed (' . (int) $GLOBALS['moderation_transition_assertions'] . " assertions).\n";
    exit( 0 );
}
$expected_routes = array(
    array( '/moderation/submissions/(?P<id>[\d]+)/approve', WP_REST_Server::CREATABLE, 'approve_submission', 'check_editor_admin_caps' ),
    array( '/moderation/submissions/(?P<id>[\d]+)/reject', WP_REST_Server::CREATABLE, 'reject_submission', 'check_editor_admin_caps' ),
);
$actual_routes = array_map( static function( $route ) {
    return array( $route['route'], $route['method'], $route['callback'], $route['permission'] );
}, $GLOBALS['moderation_transition_routes'] );
moderation_transition_assert( $expected_routes === $actual_routes, 'moderation-transition-registers-the-exact-two-route-handlers' );

moderation_transition_seed();
$GLOBALS['moderation_transition_editor'] = false;
moderation_transition_assert( false === $controller->check_editor_admin_caps(), 'moderation-transition-permission-callback-rejects-ordinary-users' );
$response = $controller->approve_submission( new Moderation_Transition_Request( array( 'id' => 51 ) ) );
moderation_transition_assert( moderation_transition_error_is( $response, 'rest_forbidden', 403 ), 'moderation-transition-direct-approve-rechecks-editor-authority' );
moderation_transition_assert( 0 === $GLOBALS['wpdb']->selects && array() === $GLOBALS['wpdb']->updates && 0 === $GLOBALS['moderation_transition_cache_bumps'], 'moderation-transition-denial-precedes-read-write-and-cache-effects' );

moderation_transition_seed();
$GLOBALS['wpdb']->item = null;
$response = $controller->approve_submission( new Moderation_Transition_Request( array( 'id' => 999 ) ) );
moderation_transition_assert( moderation_transition_error_is( $response, 'invalid_item', 400 ), 'moderation-transition-rejects-a-missing-target' );
moderation_transition_assert( array() === $GLOBALS['wpdb']->updates && 0 === $GLOBALS['moderation_transition_cache_bumps'], 'moderation-transition-invalid-target-has-no-write-or-cache-effect' );

foreach ( array( false, true ) as $has_row ) {
	moderation_transition_seed();
	$GLOBALS['wpdb']->read_error = 'private synthetic moderation read failure';
	if ( ! $has_row ) {
		$GLOBALS['wpdb']->item = null;
	}
	$response = $controller->approve_submission( new Moderation_Transition_Request( array( 'id' => 51 ) ) );
	moderation_transition_assert( moderation_transition_error_is( $response, 'db_error', 500 ), 'moderation-transition-read-diagnostic-is-a-finite-server-error' );
	moderation_transition_assert( array() === $GLOBALS['wpdb']->updates && 0 === $GLOBALS['moderation_transition_cache_bumps'] && array() === $GLOBALS['moderation_transition_event_log'], 'moderation-transition-failed-read-has-no-write-cache-or-provider-effects' );
	$visible_error = $response->get_error_code() . $response->get_error_message();
	moderation_transition_assert( false === strpos( $visible_error, 'private synthetic moderation read failure' ) && array( 'status' => 500 ) === $response->get_error_data(), 'moderation-transition-read-diagnostic-is-redacted' );
}

moderation_transition_seed();
$GLOBALS['moderation_transition_writable'] = new WP_Error( 'library_item_managed_by_lms', 'Managed by LMS.', array( 'status' => 409 ) );
$response = $controller->approve_submission( new Moderation_Transition_Request( array( 'id' => 51 ) ) );
moderation_transition_assert( moderation_transition_error_is( $response, 'library_item_managed_by_lms', 409 ), 'moderation-transition-preserves-lms-single-writer-error' );
moderation_transition_assert( array() === $GLOBALS['wpdb']->updates && 0 === $GLOBALS['moderation_transition_cache_bumps'], 'moderation-transition-lms-guard-precedes-write-and-cache-effects' );

moderation_transition_seed();
$response = $controller->approve_submission( new Moderation_Transition_Request( array( 'id' => 51 ) ) );
moderation_transition_assert( $response instanceof WP_REST_Response && 200 === $response->status, 'moderation-transition-approves-a-pending-standalone-submission' );
moderation_transition_assert( 'publish' === $GLOBALS['wpdb']->item->status, 'moderation-transition-approval-publishes-the-row' );
moderation_transition_assert( array( 'id' => 51, 'status' => 'pending' ) === $GLOBALS['wpdb']->updates[0]['where'], 'moderation-transition-uses-an-atomic-id-and-pending-precondition' );
moderation_transition_assert( array( '%d', '%s' ) === $GLOBALS['wpdb']->updates[0]['where_formats'], 'moderation-transition-retains-the-typed-transition-precondition' );
moderation_transition_assert( 1 === $GLOBALS['moderation_transition_cache_bumps'], 'moderation-transition-success-bumps-public-cache-once' );

moderation_transition_seed( 52 );
$response = $controller->reject_submission( new Moderation_Transition_Request( array( 'id' => 52 ) ) );
moderation_transition_assert( $response instanceof WP_REST_Response && 'trash' === $GLOBALS['wpdb']->item->status, 'moderation-transition-rejection-moves-a-pending-row-to-trash' );
moderation_transition_assert( 1 === $GLOBALS['moderation_transition_cache_bumps'], 'moderation-transition-rejection-bumps-public-cache-once' );

moderation_transition_seed();
$GLOBALS['wpdb']->transition_result = 0;
$response = $controller->approve_submission( new Moderation_Transition_Request( array( 'id' => 51 ) ) );
moderation_transition_assert( moderation_transition_error_is( $response, 'moderation_transition_conflict', 409 ), 'moderation-transition-lost-race-returns-conflict' );
moderation_transition_assert( 0 === $GLOBALS['moderation_transition_cache_bumps'], 'moderation-transition-lost-race-does-not-bump-cache' );

moderation_transition_seed();
$GLOBALS['wpdb']->transition_result = false;
$response = $controller->approve_submission( new Moderation_Transition_Request( array( 'id' => 51 ) ) );
moderation_transition_assert( moderation_transition_error_is( $response, 'db_error', 500 ), 'moderation-transition-storage-failure-returns-server-error' );
moderation_transition_assert( 0 === $GLOBALS['moderation_transition_cache_bumps'], 'moderation-transition-storage-failure-does-not-bump-cache' );

moderation_transition_seed();
$GLOBALS['wpdb']->item->post_to_activity = 1;
$GLOBALS['moderation_transition_activity_result'] = 700;
$response = $controller->approve_submission( new Moderation_Transition_Request( array( 'id' => 51 ) ) );
moderation_transition_assert( $response instanceof WP_REST_Response && 1 === count( $GLOBALS['moderation_transition_activity_calls'] ), 'moderation-transition-successful-public-approval-emits-one-activity' );
moderation_transition_assert( 'publish' === $GLOBALS['moderation_transition_activity_policy_calls'][0]->status, 'moderation-transition-evaluates-the-post-transition-activity-snapshot' );
moderation_transition_assert( 0 === $GLOBALS['wpdb']->item->post_to_activity && 2 === count( $GLOBALS['wpdb']->updates ), 'moderation-transition-successful-activity-clears-the-retry-marker' );
moderation_transition_assert(
    array( 'transition_update', 'cache_bump', 'activity_add', 'marker_update' ) === $GLOBALS['moderation_transition_event_log'],
    'moderation-transition-retains-transition-cache-activity-marker-order'
);
moderation_transition_assert(
    array(
        'user_id'           => 7,
        'component'         => 'free_library',
        'type'              => 'new_library_item',
        'action'            => '<a>User 7</a> published a new book recommendation',
        'content'           => '[free-library-activity-card item_id="51"]',
        'primary_link'      => 'https://example.test/library/item/51',
        'item_id'           => 51,
        'secondary_item_id' => false,
    ) === $GLOBALS['moderation_transition_activity_calls'][0],
    'moderation-transition-forwards-the-exact-legacy-activity-payload'
);

moderation_transition_seed();
$GLOBALS['wpdb']->item->post_to_activity = 1;
$GLOBALS['moderation_transition_activity_result'] = 700;
$GLOBALS['wpdb']->marker_result = false;
$marker_log = tempnam( sys_get_temp_dir(), 'fl-moderation-marker-' );
$previous_error_log = ini_set( 'error_log', $marker_log );
$response = $controller->approve_submission( new Moderation_Transition_Request( array( 'id' => 51 ) ) );
ini_set( 'error_log', (string) $previous_error_log );
moderation_transition_assert( $response instanceof WP_REST_Response && 200 === $response->status, 'moderation-transition-failed-marker-write-preserves-publication-success' );
moderation_transition_assert( 1 === $GLOBALS['wpdb']->item->post_to_activity, 'moderation-transition-failed-marker-write-retains-the-retry-marker' );
$marker_log_contents = (string) file_get_contents( $marker_log );
@unlink( $marker_log );
moderation_transition_assert( false !== strpos( $marker_log_contents, 'Free Library public activity follow-up deferred.' ), 'moderation-transition-failed-marker-write-is-logged-for-follow-up' );

moderation_transition_seed();
$GLOBALS['wpdb']->item->post_to_activity = 1;
$GLOBALS['moderation_transition_activity_result'] = 0;
$response = $controller->approve_submission( new Moderation_Transition_Request( array( 'id' => 51 ) ) );
moderation_transition_assert( $response instanceof WP_REST_Response && 1 === count( $GLOBALS['moderation_transition_activity_calls'] ), 'moderation-transition-activity-failure-does-not-undo-publication' );
moderation_transition_assert( 1 === $GLOBALS['wpdb']->item->post_to_activity && 1 === count( $GLOBALS['wpdb']->updates ), 'moderation-transition-failed-activity-preserves-the-retry-marker' );
moderation_transition_assert(
    array( 'transition_update', 'cache_bump', 'activity_add' ) === $GLOBALS['moderation_transition_event_log'],
    'moderation-transition-failed-activity-stops-before-marker-clear'
);

moderation_transition_seed();
$GLOBALS['wpdb']->item->post_to_activity = 1;
$GLOBALS['moderation_transition_activity_result'] = false;
$response = $controller->approve_submission( new Moderation_Transition_Request( array( 'id' => 51 ) ) );
moderation_transition_assert( $response instanceof WP_REST_Response && 1 === $GLOBALS['wpdb']->item->post_to_activity, 'moderation-transition-false-activity-result-retains-the-retry-marker' );

moderation_transition_seed();
$GLOBALS['wpdb']->item->post_to_activity = 1;
$GLOBALS['moderation_transition_activity_result'] = null;
$response = $controller->approve_submission( new Moderation_Transition_Request( array( 'id' => 51 ) ) );
moderation_transition_assert( $response instanceof WP_REST_Response && 1 === $GLOBALS['wpdb']->item->post_to_activity, 'moderation-transition-null-activity-result-retains-the-retry-marker' );

moderation_transition_seed();
$GLOBALS['wpdb']->item->post_to_activity = 1;
$GLOBALS['moderation_transition_activity_result'] = '';
$response = $controller->approve_submission( new Moderation_Transition_Request( array( 'id' => 51 ) ) );
moderation_transition_assert( $response instanceof WP_REST_Response && 1 === $GLOBALS['wpdb']->item->post_to_activity, 'moderation-transition-empty-activity-result-retains-the-retry-marker' );

moderation_transition_seed();
$GLOBALS['wpdb']->item->post_to_activity = 1;
$GLOBALS['moderation_transition_activity_result'] = new WP_Error( 'activity_host_error' );
$response = $controller->approve_submission( new Moderation_Transition_Request( array( 'id' => 51 ) ) );
moderation_transition_assert( $response instanceof WP_REST_Response && 1 === $GLOBALS['wpdb']->item->post_to_activity && 1 === count( $GLOBALS['wpdb']->updates ), 'moderation-transition-wp-error-preserves-the-retry-marker' );
moderation_transition_assert( array( 'transition_update', 'cache_bump', 'activity_add' ) === $GLOBALS['moderation_transition_event_log'], 'moderation-transition-wp-error-stops-before-marker-clear' );

moderation_transition_seed();
$GLOBALS['wpdb']->item->post_to_activity = 1;
$GLOBALS['moderation_transition_activity_result'] = new RuntimeException( 'activity host failure' );
$caught = null;
try {
	$response = $controller->approve_submission( new Moderation_Transition_Request( array( 'id' => 51 ) ) );
} catch ( Throwable $exception ) {
    $caught = $exception;
}
moderation_transition_assert(
	null === $caught && $response instanceof WP_REST_Response && 200 === $response->status,
	'moderation-transition-activity-exception-preserves-primary-success'
);
moderation_transition_assert( 'publish' === $GLOBALS['wpdb']->item->status && 1 === $GLOBALS['moderation_transition_cache_bumps'], 'moderation-transition-host-exception-follows-committed-status-and-cache' );
moderation_transition_assert( 1 === $GLOBALS['wpdb']->item->post_to_activity && 1 === count( $GLOBALS['wpdb']->updates ), 'moderation-transition-host-exception-preserves-the-retry-marker' );
moderation_transition_assert(
    array( 'transition_update', 'cache_bump', 'activity_add' ) === $GLOBALS['moderation_transition_event_log'],
    'moderation-transition-host-exception-stops-before-marker-clear'
);

moderation_transition_seed();
$GLOBALS['wpdb']->item->post_to_activity          = 1;
$GLOBALS['moderation_transition_activity_result'] = new Error( 'private activity host failure' );
$response = $controller->approve_submission( new Moderation_Transition_Request( array( 'id' => 51 ) ) );
moderation_transition_assert( $response instanceof WP_REST_Response && 200 === $response->status && 'publish' === $GLOBALS['wpdb']->item->status, 'moderation-transition-activity-error-preserves-primary-success' );
moderation_transition_assert( 1 === $GLOBALS['wpdb']->item->post_to_activity && 1 === count( $GLOBALS['wpdb']->updates ), 'moderation-transition-activity-error-retains-retry-marker' );
moderation_transition_assert( array( 'transition_update', 'cache_bump', 'activity_add' ) === $GLOBALS['moderation_transition_event_log'], 'moderation-transition-activity-error-keeps-order-without-marker-clear' );

moderation_transition_seed();
$GLOBALS['wpdb']->item->post_to_activity = 1;
$GLOBALS['wpdb']->item->access_level = 'members_only';
$GLOBALS['moderation_transition_activity_result'] = 700;
$response = $controller->approve_submission( new Moderation_Transition_Request( array( 'id' => 51 ) ) );
moderation_transition_assert( $response instanceof WP_REST_Response && 'publish' === $GLOBALS['wpdb']->item->status, 'moderation-transition-members-only-approval-still-publishes-the-row' );
moderation_transition_assert( array() === $GLOBALS['moderation_transition_activity_calls'], 'moderation-transition-members-only-approval-never-persists-a-site-wide-activity-action' );
moderation_transition_assert( 1 === $GLOBALS['wpdb']->item->post_to_activity, 'moderation-transition-ineligible-activity-retains-the-marker-for-a-later-policy-change' );

moderation_transition_seed();
$GLOBALS['wpdb']->item->post_to_activity = 1;
$GLOBALS['moderation_transition_catalogue_visibility'] = 'members_only';
$response = $controller->approve_submission( new Moderation_Transition_Request( array( 'id' => 51 ) ) );
moderation_transition_assert( $response instanceof WP_REST_Response && array() === $GLOBALS['moderation_transition_activity_calls'], 'moderation-transition-default-access-inherits-the-members-only-catalogue-without-an-activity leak' );

moderation_transition_seed();
$GLOBALS['wpdb']->item->post_to_activity = 1;
$GLOBALS['wpdb']->item->access_level = 'public';
$GLOBALS['moderation_transition_catalogue_visibility'] = 'members_only';
$GLOBALS['moderation_transition_activity_result'] = 701;
$response = $controller->approve_submission( new Moderation_Transition_Request( array( 'id' => 51 ) ) );
moderation_transition_assert( $response instanceof WP_REST_Response && 1 === count( $GLOBALS['moderation_transition_activity_calls'] ), 'moderation-transition-explicit-public-override-remains-activity-compatible-on-a-members-only-catalogue' );

$moderation_source = (string) file_get_contents( dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-moderation-controller.php' );
$activity_adapter_source = (string) file_get_contents( dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-item-activity-adapter.php' );
moderation_transition_assert( false !== strpos( $moderation_source, "require_once dirname( __DIR__ ) . '/core/class-free-library-item-activity-adapter.php'" ), 'moderation-transition-direct-loads-the-item-activity-adapter' );
moderation_transition_assert( 1 === substr_count( $moderation_source, 'Free_Library_Item_Activity_Adapter::publish_moderation_activity(' ), 'moderation-transition-publishes-through-the-distinct-adapter-operation' );
moderation_transition_assert( false === strpos( $moderation_source, 'return bp_activity_add(' ), 'moderation-transition-controller-has-no-direct-activity-host-call' );
moderation_transition_assert( false !== strpos( $moderation_source, "function_exists( 'bp_core_get_userlink' )" ), 'moderation-transition-requires-the-actor host-in-the-outer-activity-guard' );
moderation_transition_assert( false !== strpos( $moderation_source, 'Free_Library_Item_Activity_Adapter::get_moderation_activity_actor_link(' ), 'moderation-transition-resolves-the-actor-through-the-distinct-adapter-operation' );
moderation_transition_assert( false !== strpos( $activity_adapter_source, 'public static function publish_moderation_activity( array $payload )' ), 'item-activity-adapter-exposes-the-distinct-moderation-operation' );
moderation_transition_assert( false !== strpos( $activity_adapter_source, "if ( ! function_exists( 'bp_activity_add' ) )" ), 'moderation-transition-adapter-retains-the-optional-host-guard' );

echo 'Moderation transition regression tests passed (' . (int) $GLOBALS['moderation_transition_assertions'] . " assertions).\n";
