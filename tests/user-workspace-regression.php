<?php

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

$GLOBALS['user_workspace_assertions']                               = 0;
$GLOBALS['user_workspace_routes']                                   = array();
$GLOBALS['user_workspace_current_user']                             = 7;
$GLOBALS['user_workspace_logged_in']                                = true;
$GLOBALS['user_workspace_editor']                                   = false;
$GLOBALS['user_workspace_users']                                    = array(
	7 => true,
	8 => true,
);
$GLOBALS['user_workspace_meta']                                     = array();
$GLOBALS['user_workspace_meta_updates']                             = array();
$GLOBALS['user_workspace_meta_deletes']                             = array();
$GLOBALS['user_workspace_access_calls']                             = array();
$GLOBALS['user_workspace_current_user_reads']                       = 0;

$user_workspace_lms_scenario = '';
$user_workspace_lms_projection = 'owned';
$user_workspace_lms_health = '';
if ( '--lms' === (string) ( $argv[1] ?? '' ) ) {
    $user_workspace_lms_scenario = (string) ( $argv[2] ?? '' );
    $separator = strrpos( $user_workspace_lms_scenario, '-' );
    if ( false !== $separator ) {
        $user_workspace_lms_projection = substr( $user_workspace_lms_scenario, 0, $separator );
        $user_workspace_lms_health = substr( $user_workspace_lms_scenario, $separator + 1 );
    } else {
        $user_workspace_lms_health = $user_workspace_lms_scenario;
    }
    $GLOBALS['user_workspace_lms_actions'] = array();
    if ( 'incompatible' === $user_workspace_lms_health ) {
        final class IARF_LMS_Library_Gateway {
            const CONTRACT_VERSION = 2;
        }
    } else {
        final class IARF_LMS_Library_Gateway {
            const CONTRACT_VERSION = 1;

            public static function contract_version(): int {
                return 1;
            }

            public static function readiness(): array {
                $ready = 'unready' !== $GLOBALS['user_workspace_lms_health'];
                return array(
                    'contract_version' => 1,
                    'ready' => $ready,
                    'status' => $ready ? 'ready' : 'migration_pending',
                    'reason' => $ready ? 'ready' : 'migration_pending',
                    'installed_db_version' => '1',
                    'required_db_version' => '1',
                );
            }

            public static function authorize_projection( $course_id, $action, $user_id = null ): array {
                unset( $user_id );
                $GLOBALS['user_workspace_lms_actions'][] = (string) $action;
                $allow = 'ready' === $GLOBALS['user_workspace_lms_health'];
                return array(
                    'decision' => $allow ? 'allow' : 'deny',
                    'reason' => $allow ? 'published_public' : 'policy_denied',
                    'course_id' => (int) $course_id,
                    'published_revision_id' => 1,
                );
            }

            public static function canonical_url( $course_id, $user_id = 0 ): array {
                unset( $user_id );
                return array(
                    'decision' => 'allow',
                    'reason' => 'published_public',
                    'course_id' => (int) $course_id,
                    'published_revision_id' => 1,
                    'url' => 'https://network.invalid/course/' . (int) $course_id . '/',
                );
            }
        }
    }
}

final class WP_Error {
    private $code;
	/**
	 * Error message.
	 *
	 * @var string
	 */
	private $message;
    private $data;

    public function __construct( $code, $message = '', $data = array() ) {
        $this->code = $code;
		$this->message = $message;
        $this->data = $data;
    }

    public function get_error_code() {
        return $this->code;
    }

	/**
	 * Return the error message.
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
    const READABLE = 'READABLE';
    const CREATABLE = 'CREATABLE';
}

final class User_Workspace_Request implements ArrayAccess {
    private $params;

    public function __construct( array $params = array() ) {
        $this->params = $params;
    }

    public function get_param( $name ) {
        return $this->params[ $name ] ?? null;
    }

	/**
	 * Return URL parameters from the request fixture.
	 *
	 * @return array Request parameters.
	 */
	public function get_url_params() {
		return $this->params;
	}

    public function get_params() {
        return $this->params;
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

final class User_Workspace_WPDB {
	/**
	 * Native diagnostic privacy for required policy reads.
	 *
	 * @var bool
	 */
	private bool $policy_suppressed = false;

	/**
	 * Last rows from an acknowledged synthetic native SELECT.
	 *
	 * @var list<stdClass>
	 */
	public array $last_result = array();

	/**
	 * WordPress user-meta table name.
	 *
	 * @var string
	 */
	public $usermeta = 'wp_usermeta';
    public $items = array();
	/**
	 * Last database error.
	 *
	 * @var string
	 */
	public $last_error        = '';
    public $last_args = array();
    public $get_results_calls = 0;
    public $get_row_calls = 0;
    public $result_ids = array();
	/**
	 * Returned row counts for successful reads.
	 *
	 * @var int[]
	 */
	public $result_row_counts = array();
	/**
	 * Query number that simulates a failed read.
	 *
	 * @var int
	 */
	public $result_failure_call = 0;
	/**
	 * Query number that returns a malformed result without an error.
	 *
	 * @var int
	 */
	public $non_array_call = 0;

	/**
	 * Preserve existing native fixture dispatch for the checked policy boundary.
	 *
	 * @param string $query Exact native SQL.
	 * @param mixed  ...$args Native bindings.
	 * @return mixed Native fixture result.
	 */
	public function prepare( $query, ...$args ) {
		$this->last_args = $args;
		foreach ( $args as $argument ) {
			$replacement = is_int( $argument ) || ctype_digit( (string) $argument )
				? (string) (int) $argument
				: "'" . addslashes( (string) $argument ) . "'";
			$query       = preg_replace_callback(
				'/%[ids]/',
				static function ( array $parts ) use ( $argument, $replacement ): string {
					return '%i' === $parts[0] ? '`' . str_replace( '`', '``', (string) $argument ) . '`' : $replacement;
				},
				(string) $query,
				1
			);
		}
		return (string) $query;
	}

    public function get_results( $query ) {
		if ( false !== strpos( $query, 'wp_usermeta' ) ) {
			if ( ! empty( $GLOBALS['user_workspace_profile_failure'] ) ) {
				$this->last_error = 'private profile SQL detail';
				return array();
			}
			if ( null !== ( $GLOBALS['user_workspace_profile_rows'] ?? null ) ) {
				return $GLOBALS['user_workspace_profile_rows'];
			}
			$this->last_error = '';
			$rows             = array();
			$user_id          = (int) ( $this->last_args[1] ?? 0 );
			foreach ( array(
				'_free_library_profile_visibility',
				'_free_library_profile_sharing_token',
			) as $key ) {
				if ( array_key_exists( $key, $GLOBALS['user_workspace_meta'][ $user_id ] ?? array() ) ) {
					$value  = $GLOBALS['user_workspace_meta'][ $user_id ][ $key ];
					$rows[] = array(
						'meta_key'   => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- In-memory fixture row, no database query.
						'meta_value' => is_array( $value ) ? serialize( $value ) : (string) $value, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value, WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Mirrors WordPress metadata storage in memory.
					);
				}
			}
			return $rows;
		}
        $this->get_results_calls++;
		$this->last_error = '';
        preg_match( '/\bWHERE\s+id\s+IN\s*\(([^)]*)\)/i', (string) $query, $matches );
        $ids = array();
        foreach ( preg_split( '/\s*,\s*/', $matches[1] ?? '' ) as $value ) {
            if ( preg_match( '/^[0-9]+$/', trim( (string) $value ) ) ) {
                $ids[] = (int) $value;
            }
        }
        $this->result_ids[] = $ids;
		if ( $this->get_results_calls === $this->result_failure_call ) {
			$this->last_error = 'secret bookmark SQL detail';
			return array();
		}
		if ( $this->get_results_calls === $this->non_array_call ) {
			return null;
		}
        $rows = array();
        foreach ( array_reverse( $ids ) as $item_id ) {
            if ( isset( $this->items[ $item_id ] ) ) {
				$rows[] = $this->policy_item( $this->items[ $item_id ] );
			}
		}
		$this->result_row_counts[] = count( $rows );
		return $rows;
	}

	/**
	 * Reset injected result failures between regression cases.
	 *
	 * @return void
	 */
	public function clear_result_faults(): void {
		$this->last_error          = '';
		$this->result_failure_call = 0;
		$this->non_array_call      = 0;
	}

    public function get_row( $query ) {
        $this->get_row_calls++;
		$item_id = (int) end( $this->last_args );
        return isset( $this->items[ $item_id ] ) ? $this->policy_item( $this->items[ $item_id ] ) : null;
    }

    public function get_var( $query ) { unset( $query ); return null; }
    public function get_col( $query ) { unset( $query ); return array(); }

    private function policy_item( $item ) {
        $item = clone $item;
        if ( property_exists( $item, 'accessible' ) ) {
            $item->visibility = 'private';
            $item->author_id = ! empty( $item->accessible ) ? 7 : 0;
            $item->sharing_token = '';
            $item->access_level = 'default';
            $item->lms_mode = 0;
            $item->extra_data = array();
        }
        return $item;
    }

	/**
	 * Preserve the native error-suppression protocol for policy SELECTs.
	 *
	 * @param bool $value New suppression mode.
	 * @return bool Previous mode.
	 */
	public function suppress_errors( bool $value ): bool {
		$previous                = $this->policy_suppressed;
		$this->policy_suppressed = $value;
		return $previous;
	}

	/**
	 * Acknowledge only exact native SELECT projections used by item policy.
	 *
	 * @param string $query Prepared SQL.
	 * @return int|false Native row count or query refusal.
	 */
	public function query( string $query ): int|false {
		if ( str_starts_with( $query, 'SELECT 1 AS can_access FROM ' ) ) {
			$hit = $this->get_var( $query );
			if ( '' !== $this->last_error ) {
				return false; }
			$this->last_result = empty( $hit ) ? array() : array( (object) array( 'can_access' => '1' ) );
			return count( $this->last_result );
		}
		if ( str_starts_with( $query, 'SELECT DISTINCT c.bp_group_id FROM ' ) ) {
			$ids = $this->get_col( $query );
			if ( '' !== $this->last_error ) {
				return false; }
			$this->last_result = array_map( static fn( $id ): stdClass => (object) array( 'bp_group_id' => $id ), $ids );
			return count( $this->last_result );
		}
		if ( str_starts_with( $query, 'SELECT c.id, c.sharing_token FROM ' ) ) {
			$this->get_var( $query );
			if ( '' !== $this->last_error ) {
				return false; }
			$this->last_result = array();
			return 0;
		}
		$this->last_error = 'Unexpected synthetic policy SELECT.';
		return false;
	}
}

function register_rest_route( $namespace, $route, $handlers ) {
    foreach ( $handlers as $handler ) {
        $permission = is_array( $handler['permission_callback'] )
            ? $handler['permission_callback'][1]
            : $handler['permission_callback'];
        $GLOBALS['user_workspace_routes'][] = array(
            'namespace' => $namespace,
            'route' => $route,
            'method' => $handler['methods'],
            'callback' => $handler['callback'][1],
            'permission' => $permission,
        );
    }
}

function __( $value, $domain = null ) { return $value; }
function is_user_logged_in() { return ! empty( $GLOBALS['user_workspace_logged_in'] ); }
function get_current_user_id() {
    $GLOBALS['user_workspace_current_user_reads']++;
    return (int) $GLOBALS['user_workspace_current_user'];
}
function get_userdata( $user_id ) { return ! empty( $GLOBALS['user_workspace_users'][ (int) $user_id ] ) ? (object) array( 'ID' => (int) $user_id ) : false; }
function absint( $value ) { return abs( (int) $value ); }
/**
 * Recognize values serialized by the WordPress metadata API.
 *
 * @param mixed $value Value to test.
 * @return bool Whether the value has a serialized PHP prefix.
 */
function is_serialized( $value ) {
	return is_string( $value ) && 1 === preg_match( '/^(?:a|b|d|i|O|s|C):|^N;/', $value );
}
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ); }
function free_library_is_editor_or_admin() { return ! empty( $GLOBALS['user_workspace_editor'] ); }
function free_library_current_user_has_member_access() {
    $GLOBALS['user_workspace_access_calls'][] = array( 'operation' => 'canonical' );
    return true;
}
function free_library_user_can_edit_item( $item ) { return ! empty( $item->editable ); }
function free_library_get_request_share_token( $request ) { return trim( (string) $request->get_param( 'share_token' ) ); }
function free_library_can_user_access_item( $item, $operation, $share_token = '' ) {
    if ( is_object( $item ) && property_exists( $item, 'accessible' ) ) {
        $item = clone $item;
        $item->visibility = 'private';
        $item->author_id = ! empty( $item->accessible ) ? 7 : 0;
        $item->sharing_token = '';
        $item->access_level = 'default';
        $item->lms_mode = 0;
        $item->extra_data = array();
    }
    return Free_Library_Policy_Service::allows_legacy_item_access( $item, $operation, $share_token );
}
function is_multisite() { return false; }
function get_option( $name, $fallback = false ) {
    return $GLOBALS['user_workspace_options'][ $name ] ?? $fallback;
}
function get_user_meta( $user_id, $key, $single = false ) {
    return $GLOBALS['user_workspace_meta'][ (int) $user_id ][ $key ] ?? '';
}
function update_user_meta( $user_id, $key, $value ) {
    $GLOBALS['user_workspace_meta'][ (int) $user_id ][ $key ] = $value;
    $GLOBALS['user_workspace_meta_updates'][] = compact( 'user_id', 'key', 'value' );
    return true;
}
function delete_user_meta( $user_id, $key ) {
    unset( $GLOBALS['user_workspace_meta'][ (int) $user_id ][ $key ] );
    $GLOBALS['user_workspace_meta_deletes'][] = compact( 'user_id', 'key' );
    return true;
}
/** Same-ABI profile-token boundary with queued native failures. */
final class Free_Library_Sharing_Token {
	/** Queued fixture values or failures.
	 *
	 * @var array
	 */
	public static array $tokens = array();

	/**
	 * Issue the next token or propagate the selected failure.
	 *
	 * @return string Token.
	 * @throws Throwable Selected generation failure.
	 */
	public static function generate(): string {
		if ( self::$tokens ) {
			$token = array_shift( self::$tokens );
			if ( $token instanceof Throwable ) {
				throw $token;
			}
			return $token;
		}
		return str_repeat( 't', 32 );
	}
}
/**
 * Check whether a fixture value is a WordPress error.
 *
 * @param mixed $value Candidate value.
 * @return bool
 */
function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}

function user_workspace_assert( $condition, $label ) {
    if ( ! $condition ) {
        fwrite( STDERR, 'FAIL: ' . $label . "\n" );
        exit( 1 );
    }
    $GLOBALS['user_workspace_assertions']++;
}

function user_workspace_error_is( $value, $code, $status ) {
    return $value instanceof WP_Error
        && $code === $value->get_error_code()
        && $status === (int) ( $value->get_error_data()['status'] ?? 0 );
}

function user_workspace_run_lms_scenario( $scenario ) {
    $command = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' --lms ' . escapeshellarg( $scenario );
    $descriptors = array(
        1 => array( 'pipe', 'w' ),
        2 => array( 'pipe', 'w' ),
    );
    $process = proc_open( $command, $descriptors, $pipes );
    user_workspace_assert( is_resource( $process ), 'user-workspace-LMS-child-process-starts-' . $scenario );
    $stdout = stream_get_contents( $pipes[1] );
    $stderr = stream_get_contents( $pipes[2] );
    fclose( $pipes[1] );
    fclose( $pipes[2] );
    $status = proc_close( $process );
    user_workspace_assert( 0 === $status, 'user-workspace-LMS-child-process-passes-' . $scenario . ' ' . trim( $stdout . ' ' . $stderr ) );
}

function user_workspace_reset() {
	Free_Library_Sharing_Token::$tokens           = array();
	$GLOBALS['user_workspace_profile_failure']                          = false;
	$GLOBALS['user_workspace_profile_rows']                             = null;
	$GLOBALS['user_workspace_bookmark_failure']                         = false;
	$GLOBALS['user_workspace_current_user']                             = 7;
	$GLOBALS['user_workspace_logged_in']                                = true;
	$GLOBALS['user_workspace_editor']                                   = false;
	$GLOBALS['user_workspace_users']                                    = array(
		7 => true,
		8 => true,
	);
	$GLOBALS['user_workspace_meta']                                     = array();
	$GLOBALS['user_workspace_meta_updates']                             = array();
	$GLOBALS['user_workspace_meta_deletes']                             = array();
	$GLOBALS['user_workspace_access_calls']                             = array();
	$GLOBALS['user_workspace_current_user_reads']                       = 0;
	$GLOBALS['wpdb']->items             = array();
	$GLOBALS['wpdb']->last_args         = array();
	$GLOBALS['wpdb']->get_results_calls = 0;
	$GLOBALS['wpdb']->get_row_calls     = 0;
	$GLOBALS['wpdb']->result_ids        = array();
	$GLOBALS['wpdb']->result_row_counts = array();
	$GLOBALS['wpdb']->clear_result_faults();
}

function user_workspace_legacy_access_profile( $item, $share_token ) {
    $GLOBALS['user_workspace_access_calls'] = array();
    $GLOBALS['user_workspace_current_user_reads'] = 0;
    $allowed = free_library_can_user_access_item( $item, 'view', $share_token );
    $profile = array(
        'allowed' => $allowed,
        'principal_reads' => (int) $GLOBALS['user_workspace_current_user_reads'],
        'access_calls' => $GLOBALS['user_workspace_access_calls'],
    );
    $GLOBALS['user_workspace_access_calls'] = array();
    $GLOBALS['user_workspace_current_user_reads'] = 0;
    return $profile;
}

$GLOBALS['wpdb'] = new User_Workspace_WPDB();

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-policy-service.php';
/* phpcs:disable Generic.Classes.DuplicateClassName.Found -- Separate-process fixture double. */
/* phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- Separate-process fixture double. */
/** Controller boundary double; native persistence is covered by its own fixture. */
final class Free_Library_Bookmark_Service {
	/**
	 * Read normalized bookmarks for one user.
	 *
	 * @param int $user_id User ID.
	 * @return array|WP_Error Normalized bookmark IDs or a storage failure.
	 */
	public static function read_ids( int $user_id ): array|WP_Error {
		if ( ! empty( $GLOBALS['user_workspace_bookmark_failure'] ) ) {
			return new WP_Error( 'bookmark_storage_unavailable', 'Bookmarks are temporarily unavailable.', array( 'status' => 500 ) );
		}
		$ids = array();
		foreach ( (array) get_user_meta( $user_id, '_free_library_bookmarks', true ) as $id ) {
			$id = absint( $id );
			if ( $id > 0 ) {
				$ids[ $id ] = $id;
			}
		}
		return array_values( $ids );
	}

	/**
	 * Save one desired bookmark state through the metadata fixture.
	 *
	 * @param int  $user_id    User ID.
	 * @param int  $item_id    Item ID.
	 * @param bool $bookmarked Desired bookmark state.
	 * @return true|WP_Error Success or a storage failure.
	 */
	public static function set_state( int $user_id, int $item_id, bool $bookmarked ): true|WP_Error {
		$ids = self::read_ids( $user_id );
		if ( is_wp_error( $ids ) ) {
			return $ids;
		}
		$next = array_values( array_diff( $ids, array( $item_id ) ) );
		if ( $bookmarked ) {
			$next[] = $item_id;
		}
		update_user_meta( $user_id, '_free_library_bookmarks', $next );
		return true;
	}
}
/* phpcs:enable Generic.Classes.DuplicateClassName.Found */
/* phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound */

require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-users-controller.php';

$controller = new Free_Library_REST_Users_Controller();
$controller->register_routes();
$users_source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-users-controller.php' );
$setter_source_start = strpos( $users_source, 'public function set_bookmark' );
$setter_source_end   = false === $setter_source_start ? false : strpos( $users_source, 'public function get_settings', $setter_source_start );
$setter_source       = false === $setter_source_end ? '' : substr( $users_source, $setter_source_start, $setter_source_end - $setter_source_start );
user_workspace_assert( 1 === preg_match_all( '/Free_Library_Policy_Service::decide_item_metadata_view\s*\(\s*\$item\s*,\s*\$share_token\s*\)/', $setter_source ), 'user-workspace-bookmark-add-uses-metadata-view-policy-with-the-extracted-token' );
user_workspace_assert( 0 === preg_match( '/free_library_can_user_access_item\s*\(/', $setter_source ), 'user-workspace-bookmark-add-does-not-bypass-the-metadata-policy-service' );
$listing_source_start = strpos( $users_source, 'private function get_accessible_bookmark_ids' );
$listing_source_end = false === $listing_source_start ? false : strpos( $users_source, 'private function get_bookmark_item', $listing_source_start );
$listing_source = false === $listing_source_end ? '' : substr( $users_source, $listing_source_start, $listing_source_end - $listing_source_start );
user_workspace_assert( 1 === preg_match_all( '/Free_Library_Policy_Service::decide_item_discover\s*\(\s*\$item\s*\)/', $listing_source ), 'user-workspace-bookmark-listing-uses-one-canonical-discover-decision-per-candidate' );
user_workspace_assert( 0 === preg_match( '/free_library_can_user_access_item\s*\(/', $listing_source ), 'user-workspace-bookmark-listing-does-not-call-the-legacy-view-helper' );
user_workspace_assert( 0 === preg_match( '/\$share_token/', $listing_source ), 'user-workspace-bookmark-listing-does-not-forward-the-profile-token-as-an-item-token' );
$expected_routes = array(
    array( '/users/(?P<id>[\d]+)/bookmarks', WP_REST_Server::READABLE, 'get_user_bookmarks', '__return_true' ),
	array( '/users/me/bookmarks/(?P<item_id>[\d]+)', 'PUT', 'set_bookmark', 'check_logged_in' ),
	array( '/users/me/ratings', WP_REST_Server::READABLE, 'get_ratings', 'check_logged_in' ),
	array( '/users/me/ratings/(?P<item_id>[\d]+)', 'PUT', 'set_rating', 'check_logged_in' ),
    array( '/users/me/settings', WP_REST_Server::READABLE, 'get_settings', 'check_logged_in' ),
    array( '/users/me/settings', WP_REST_Server::CREATABLE, 'update_settings', 'check_logged_in' ),
);
$actual_routes = array_map( static function( $route ) {
    return array( $route['route'], $route['method'], $route['callback'], $route['permission'] );
}, $GLOBALS['user_workspace_routes'] );
user_workspace_assert( $expected_routes === $actual_routes, 'user-workspace-registers-the-exact-six-route-handlers' );

if ( '' !== $user_workspace_lms_scenario ) {
    user_workspace_reset();
    $lms_extra_data = array(
        'lms_course_id' => 701,
        'lms_entity_type' => 'course',
    );
    if ( 'owned' === $user_workspace_lms_projection ) {
        $lms_extra_data['lms_sync_mode'] = 'owned';
    } elseif ( 'ambiguous' === $user_workspace_lms_projection ) {
        $lms_extra_data['lms_sync_mode'] = 'unverifiable';
    }
    $GLOBALS['user_workspace_meta'][8] = array(
        '_free_library_profile_visibility' => 'public',
        '_free_library_bookmarks' => array( 71 ),
    );
    $GLOBALS['wpdb']->items = array(
        71 => (object) array(
            'id' => 71,
            'status' => 'publish',
            'lms_mode' => 1,
            'extra_data' => $lms_extra_data,
        ),
    );
    $response = $controller->get_user_bookmarks( new User_Workspace_Request( array( 'id' => 8 ) ) );
    $expected_allowed = 'owned' === $user_workspace_lms_projection && 'ready' === $user_workspace_lms_health;
    user_workspace_assert( $response instanceof WP_REST_Response && 200 === $response->status, 'user-workspace-LMS-bookmark-listing-retains-200-response-' . $user_workspace_lms_scenario );
    user_workspace_assert( $expected_allowed ? array( 71 ) === $response->data : array() === $response->data, 'user-workspace-LMS-bookmark-listing-fails-closed-' . $user_workspace_lms_scenario );
    $expected_actions = 'owned' === $user_workspace_lms_projection
        && in_array( $user_workspace_lms_health, array( 'ready', 'deny' ), true )
        ? array( 'overview' )
        : array();
    user_workspace_assert( $expected_actions === $GLOBALS['user_workspace_lms_actions'], 'user-workspace-LMS-bookmark-listing-uses-overview-authority-' . $user_workspace_lms_scenario );
    echo "User workspace LMS scenario passed.\n";
    exit( 0 );
}

user_workspace_reset();
$response = $controller->get_user_bookmarks( new User_Workspace_Request( array( 'id' => 999 ) ) );
user_workspace_assert( user_workspace_error_is( $response, 'rest_user_not_found', 404 ), 'user-workspace-does-not-enumerate-missing-user-bookmarks' );

user_workspace_reset();
$GLOBALS['user_workspace_meta'][8] = array(
    '_free_library_profile_visibility' => 'public',
    '_free_library_bookmarks' => array( 11, '12', 13, 999, 0, '11' ),
);
$GLOBALS['wpdb']->items = array(
    11 => (object) array( 'id' => 11, 'status' => 'publish', 'accessible' => true ),
    12 => (object) array( 'id' => 12, 'status' => 'publish', 'accessible' => false ),
    13 => (object) array( 'id' => 13, 'status' => 'publish', 'accessible' => true ),
);
$response = $controller->get_user_bookmarks( new User_Workspace_Request( array( 'id' => 8 ) ) );
user_workspace_assert( $response instanceof WP_REST_Response && array( 11, 13 ) === $response->data, 'user-workspace-public-bookmarks-omit-missing-and-inaccessible-items' );
user_workspace_assert( 3 === count( $GLOBALS['user_workspace_access_calls'] ), 'user-workspace-bookmark-policy-checks-preserve-normalized candidate coverage' );
user_workspace_assert( array( 'canonical' ) === array_values( array_unique( array_column( $GLOBALS['user_workspace_access_calls'], 'operation' ) ) ), 'user-workspace-public-bookmarks-use-the-canonical policy operation' );

user_workspace_reset();
$GLOBALS['user_workspace_meta'][8] = array(
	'_free_library_profile_visibility' => 'public',
	'_free_library_bookmarks'          => array(),
);
$empty_bookmarks                   = $controller->get_user_bookmarks( new User_Workspace_Request( array( 'id' => 8 ) ) );
user_workspace_assert( $empty_bookmarks instanceof WP_REST_Response && 200 === $empty_bookmarks->status && array() === $empty_bookmarks->data, 'user-workspace-empty-bookmarks-remain-a-successful-empty-response' );
user_workspace_assert( 0 === $GLOBALS['wpdb']->get_results_calls, 'user-workspace-empty-bookmarks-skip-item-queries' );

user_workspace_reset();
$GLOBALS['user_workspace_meta'][8] = array(
	'_free_library_profile_visibility' => 'public',
	'_free_library_bookmarks'          => array( 71, 72 ),
);
$queried_empty_bookmarks           = $controller->get_user_bookmarks( new User_Workspace_Request( array( 'id' => 8 ) ) );
user_workspace_assert( $queried_empty_bookmarks instanceof WP_REST_Response && 200 === $queried_empty_bookmarks->status && array() === $queried_empty_bookmarks->data, 'user-workspace-healthy-empty-bookmark-query-remains-a-successful-empty-response' );
user_workspace_assert( 1 === $GLOBALS['wpdb']->get_results_calls && array( array( 71, 72 ) ) === $GLOBALS['wpdb']->result_ids && array( 0 ) === $GLOBALS['wpdb']->result_row_counts, 'user-workspace-healthy-empty-bookmark-query-is-distinct-from-no-bookmarks' );

user_workspace_reset();
$large_bookmarks = array();
for ( $bookmark_id = 205; $bookmark_id >= 1; $bookmark_id-- ) {
    $large_bookmarks[] = (string) $bookmark_id;
}
$large_bookmarks[] = 205;
$large_bookmarks[] = 9999;
$GLOBALS['user_workspace_meta'][8] = array(
    '_free_library_profile_visibility' => 'public',
	'_free_library_bookmarks'          => $large_bookmarks,
);
for ( $bookmark_id = 1; $bookmark_id <= 205; $bookmark_id++ ) {
    $GLOBALS['wpdb']->items[ $bookmark_id ] = (object) array(
        'id' => $bookmark_id,
        'status' => 'publish',
        'accessible' => 1 === $bookmark_id % 2,
    );
}
$response = $controller->get_user_bookmarks( new User_Workspace_Request( array( 'id' => 8 ) ) );
user_workspace_assert( $response instanceof WP_REST_Response && range( 205, 1, -2 ) === $response->data, 'user-workspace-large-bookmark-listing-reconstructs-normalized-order-and-omits-denied-or-missing-items' );
user_workspace_assert( 2 === $GLOBALS['wpdb']->get_results_calls, 'user-workspace-large-bookmark-listing-uses-two-200-row-queries' );
user_workspace_assert(
    array( range( 205, 6, -1 ), array_merge( range( 5, 1, -1 ), array( 9999 ) ) ) === $GLOBALS['wpdb']->result_ids,
    'user-workspace-large-bookmark-listing-fake-database-honors-prepared-chunk-identifiers'
);

foreach ( array( 1, 2 ) as $failed_call ) {
	user_workspace_reset();
	$GLOBALS['user_workspace_meta'][8] = array(
		'_free_library_profile_visibility' => 'public',
		'_free_library_bookmarks'          => range( 401, 1 ),
	);
	for ( $bookmark_id = 1; $bookmark_id <= 401; $bookmark_id++ ) {
		$GLOBALS['wpdb']->items[ $bookmark_id ] = (object) array(
			'id'         => $bookmark_id,
			'status'     => 'publish',
			'accessible' => true,
		);
	}
	$GLOBALS['wpdb']->result_failure_call = $failed_call;
	$failed_bookmarks                     = $controller->get_user_bookmarks( new User_Workspace_Request( array( 'id' => 8 ) ) );
	user_workspace_assert( user_workspace_error_is( $failed_bookmarks, 'catalogue_unavailable', 503 ), 'user-workspace-bookmark-query-failure-returns-generic-503-' . $failed_call );
	user_workspace_assert( 'The catalogue is temporarily unavailable.' === $failed_bookmarks->get_error_message(), 'user-workspace-bookmark-query-failure-uses-neutral-text-' . $failed_call );
	user_workspace_assert( array( 'status' => 503 ) === $failed_bookmarks->get_error_data(), 'user-workspace-bookmark-query-failure-does-not-expose-database-details-' . $failed_call );
	user_workspace_assert( $failed_call === $GLOBALS['wpdb']->get_results_calls && $GLOBALS['wpdb']->get_results_calls < 3, 'user-workspace-bookmark-failure-stops-before-any-later-chunk-' . $failed_call );
	user_workspace_assert( ( 1 === $failed_call ? array() : array( 200 ) ) === $GLOBALS['wpdb']->result_row_counts, 'user-workspace-bookmark-failure-follows-only-successful-prior-query-rows-' . $failed_call );
	user_workspace_assert( 200 === count( $GLOBALS['wpdb']->result_ids[0] ), 'user-workspace-bookmark-failure-first-request-is-a-full-200-id-chunk-' . $failed_call );
	user_workspace_assert( array() === $GLOBALS['user_workspace_access_calls'], 'user-workspace-bookmark-failure-never-evaluates-or-returns-partial-policy-results-' . $failed_call );
}

user_workspace_reset();
$GLOBALS['user_workspace_meta'][8] = array(
	'_free_library_profile_visibility' => 'public',
	'_free_library_bookmarks'          => range( 401, 1 ),
);
for ( $bookmark_id = 1; $bookmark_id <= 401; $bookmark_id++ ) {
	$GLOBALS['wpdb']->items[ $bookmark_id ] = (object) array(
		'id'         => $bookmark_id,
		'status'     => 'publish',
		'accessible' => true,
	);
}
$GLOBALS['wpdb']->non_array_call = 1;
$malformed_bookmark_rows         = $controller->get_user_bookmarks( new User_Workspace_Request( array( 'id' => 8 ) ) );
user_workspace_assert( user_workspace_error_is( $malformed_bookmark_rows, 'catalogue_unavailable', 503 ), 'user-workspace-non-array-bookmark-rows-without-last-error-return-503' );
user_workspace_assert( false === strpos( $malformed_bookmark_rows->get_error_message(), 'secret' ), 'user-workspace-non-array-bookmark-rows-use-neutral-text' );
user_workspace_assert( 1 === $GLOBALS['wpdb']->get_results_calls && array() === $GLOBALS['user_workspace_access_calls'], 'user-workspace-non-array-bookmark-rows-stop-before-policy-or-next-chunk' );

user_workspace_reset();
$GLOBALS['user_workspace_meta'][8] = array(
    '_free_library_profile_visibility' => 'private',
    '_free_library_profile_sharing_token' => 'profile-secret',
    '_free_library_bookmarks' => array( 11, 12 ),
);
$GLOBALS['wpdb']->items = array(
    11 => (object) array( 'id' => 11, 'status' => 'publish', 'visibility' => 'private', 'author_id' => 0, 'sharing_token' => 'profile-secret', 'access_level' => 'default', 'lms_mode' => 0, 'extra_data' => '' ),
    12 => (object) array( 'id' => 12, 'status' => 'publish', 'accessible' => true ),
);
$response = $controller->get_user_bookmarks( new User_Workspace_Request( array( 'id' => 8 ) ) );
user_workspace_assert( user_workspace_error_is( $response, 'rest_forbidden', 403 ), 'user-workspace-private-profile-requires-owner-editor-or-token' );
user_workspace_assert( 0 === $GLOBALS['wpdb']->get_results_calls, 'user-workspace-private-profile-denial-precedes-bookmark-item-reads' );
$response = $controller->get_user_bookmarks( new User_Workspace_Request( array( 'id' => 8, 'share_token' => 'profile-secret' ) ) );
user_workspace_assert( $response instanceof WP_REST_Response && array( 12 ) === $response->data, 'user-workspace-private-profile-token-does-not-authorize-a-matching-item-token' );
user_workspace_assert( 2 === count( $GLOBALS['user_workspace_access_calls'] ), 'user-workspace-profile-token-is-not-reused as an item authority path' );

user_workspace_reset();
$GLOBALS['user_workspace_meta'][8] = array(
	'_free_library_bookmarks' => array( 11 ),
);
$GLOBALS['wpdb']->items = array( 11 => (object) array( 'id' => 11, 'status' => 'publish', 'accessible' => true ) );
$response = $controller->get_user_bookmarks( new User_Workspace_Request( array( 'id' => 8 ) ) );
user_workspace_assert( user_workspace_error_is( $response, 'rest_forbidden', 403 ), 'user-workspace-absent-profile-visibility-is-private-by-default' );
user_workspace_assert( 0 === $GLOBALS['wpdb']->get_results_calls, 'user-workspace-default-private-denial-precedes-bookmark-item-reads' );
$GLOBALS['user_workspace_current_user'] = 8;
$response = $controller->get_user_bookmarks( new User_Workspace_Request( array( 'id' => 8 ) ) );
user_workspace_assert( $response instanceof WP_REST_Response && 200 === $response->status, 'user-workspace-owner-reads-own-default-private-bookmarks' );
$owner_settings = $controller->get_settings( new User_Workspace_Request( array() ) );
user_workspace_assert( $owner_settings instanceof WP_REST_Response && 'private' === $owner_settings->data['profile_visibility'] && '' === $owner_settings->data['profile_sharing_token'], 'the owner read of a default-private list creates no sharing token' );
user_workspace_assert( ! isset( $GLOBALS['user_workspace_meta'][8]['_free_library_profile_sharing_token'] ) && array() === $GLOBALS['user_workspace_meta_updates'], 'reading the settings writes nothing' );
$GLOBALS['user_workspace_current_user'] = 0;
$GLOBALS['user_workspace_logged_in'] = false;
$response = $controller->get_user_bookmarks( new User_Workspace_Request( array( 'id' => 8 ) ) );
user_workspace_assert( user_workspace_error_is( $response, 'rest_forbidden', 403 ), 'user-workspace-anonymous-visitor-cannot-read-a-default-private-list' );
$GLOBALS['user_workspace_current_user'] = 7;
$GLOBALS['user_workspace_logged_in'] = true;
$GLOBALS['user_workspace_meta'][8]['_free_library_profile_visibility'] = 'public';
$response = $controller->get_user_bookmarks( new User_Workspace_Request( array( 'id' => 8 ) ) );
user_workspace_assert( $response instanceof WP_REST_Response && array( 11 ) === $response->data, 'user-workspace-explicit-public-choice-remains-readable' );

user_workspace_reset();
$GLOBALS['user_workspace_meta'][7]['_free_library_bookmarks'] = array( '12', '12', 0 );
$GLOBALS['wpdb']->items = array( 11 => (object) array( 'id' => 11, 'status' => 'publish', 'accessible' => true ) );
$legacy_profile = user_workspace_legacy_access_profile( $GLOBALS['wpdb']->items[11], 'item-secret' );
user_workspace_assert(
    $legacy_profile['allowed']
        && 1 === $legacy_profile['principal_reads']
        && array( array( 'operation' => 'canonical' ) ) === $legacy_profile['access_calls'],
    'user-workspace-legacy-view-profile-retains-two-principal-reads and one canonical evaluation'
);
$response = $controller->set_bookmark(
	new User_Workspace_Request(
		array(
			'is_bookmarked' => true,
			'item_id'       => 11,
			'share_token'   => 'item-secret',
		)
	)
);
user_workspace_assert( $response instanceof WP_REST_Response && true === $response->data['is_bookmarked'] && 11 === $response->data['item_id'], 'user-workspace-adds-an-authorized-bookmark' );
user_workspace_assert( array( 12, 11 ) === $GLOBALS['user_workspace_meta'][7]['_free_library_bookmarks'], 'user-workspace-normalizes-existing-bookmarks-before-addition' );
user_workspace_assert(
    array( array( 'operation' => 'canonical' ) ) === $GLOBALS['user_workspace_access_calls'],
    'user-workspace-bookmark-addition-delegates one canonical metadata decision'
);
user_workspace_assert( 3 === $GLOBALS['user_workspace_current_user_reads'], 'user-workspace-bookmark-addition performs the route read plus evaluator and envelope principal reads' );
user_workspace_assert( 1 === count( $GLOBALS['user_workspace_meta_updates'] ), 'user-workspace-authorized-bookmark-addition-writes-meta-exactly-once' );

user_workspace_reset();
$GLOBALS['wpdb']->items = array( 12 => (object) array( 'id' => 12, 'status' => 'publish', 'accessible' => false ) );
$denied_legacy_profile = user_workspace_legacy_access_profile( $GLOBALS['wpdb']->items[12], '' );
user_workspace_assert(
    ! $denied_legacy_profile['allowed']
        && 1 === $denied_legacy_profile['principal_reads']
        && array( array( 'operation' => 'canonical' ) ) === $denied_legacy_profile['access_calls'],
    'user-workspace-denied-legacy-view-profile-retains two principal reads and one canonical evaluation'
);
$response = $controller->set_bookmark(
	new User_Workspace_Request(
		array(
			'is_bookmarked' => true,
			'item_id'       => 12,
		)
	)
);
user_workspace_assert( user_workspace_error_is( $response, 'rest_not_found', 404 ), 'user-workspace-rejects-an-inaccessible-new-bookmark' );
user_workspace_assert(
    array( array( 'operation' => 'canonical' ) ) === $GLOBALS['user_workspace_access_calls'],
    'user-workspace-inaccessible-bookmark-addition makes one canonical policy evaluation'
);
user_workspace_assert( 3 === $GLOBALS['user_workspace_current_user_reads'], 'user-workspace-inaccessible-bookmark-addition performs the route read plus evaluator and envelope principal reads' );
user_workspace_assert( array() === $GLOBALS['user_workspace_meta_updates'], 'user-workspace-inaccessible-bookmark-addition-does-not-write-meta' );

user_workspace_reset();
$response = $controller->set_bookmark(
	new User_Workspace_Request(
		array(
			'is_bookmarked' => true,
			'item_id'       => 404,
		)
	)
);
user_workspace_assert( user_workspace_error_is( $response, 'rest_not_found', 404 ), 'user-workspace-missing-bookmark-item-remains-non-enumerable' );
user_workspace_assert( 1 === $GLOBALS['user_workspace_current_user_reads'] && array() === $GLOBALS['user_workspace_access_calls'], 'user-workspace-missing-item-short-circuits-before-policy' );
user_workspace_assert( array() === $GLOBALS['user_workspace_meta_updates'], 'user-workspace-missing-item-does-not-write-meta' );

user_workspace_reset();
$GLOBALS['wpdb']->items = array( 14 => (object) array( 'id' => 14, 'status' => 'pending', 'editable' => false, 'accessible' => true ) );
$response               = $controller->set_bookmark(
	new User_Workspace_Request(
		array(
			'is_bookmarked' => true,
			'item_id'       => 14,
			'share_token'   => 'must-not-forward',
		)
	)
);
user_workspace_assert( user_workspace_error_is( $response, 'rest_not_found', 404 ), 'user-workspace-unpublished-noneditable-item-remains-non-enumerable' );
user_workspace_assert( 1 === $GLOBALS['user_workspace_current_user_reads'] && array() === $GLOBALS['user_workspace_access_calls'], 'user-workspace-unpublished-item-short-circuits-before-policy' );
user_workspace_assert( array() === $GLOBALS['user_workspace_meta_updates'], 'user-workspace-unpublished-item-does-not-write-meta' );

user_workspace_reset();
$GLOBALS['user_workspace_meta'][7]['_free_library_bookmarks'] = array( 12 );
$GLOBALS['wpdb']->items = array( 12 => (object) array( 'id' => 12, 'status' => 'publish', 'accessible' => false ) );
$response = $controller->set_bookmark(
	new User_Workspace_Request(
		array(
			'is_bookmarked' => false,
			'item_id'       => 12,
		)
	)
);
user_workspace_assert( $response instanceof WP_REST_Response && false === $response->data['is_bookmarked'] && 12 === $response->data['item_id'], 'user-workspace-can-remove-a-now-inaccessible-stale-bookmark' );
user_workspace_assert( array() === $GLOBALS['user_workspace_meta'][7]['_free_library_bookmarks'], 'user-workspace-stale-bookmark-removal-persists' );
user_workspace_assert( 0 === $GLOBALS['wpdb']->get_row_calls && array() === $GLOBALS['user_workspace_access_calls'], 'user-workspace-stale-removal-does-not-require-current-item-authority' );
user_workspace_assert( 1 === $GLOBALS['user_workspace_current_user_reads'], 'user-workspace-stale-removal-keeps-only-the-established-route-principal-read' );

foreach ( array( 'false', 0, 1, null, array() ) as $invalid_state ) {
	user_workspace_reset();
	$response = $controller->set_bookmark(
		new User_Workspace_Request(
			array(
				'item_id'       => 11,
				'is_bookmarked' => $invalid_state,
			)
		)
	);
	user_workspace_assert(
		user_workspace_error_is( $response, 'bad_request', 400 ) && array() === $GLOBALS['user_workspace_meta_updates'],
		'explicit bookmark state rejects coercion without writes'
	);
}
user_workspace_reset();
$GLOBALS['user_workspace_logged_in'] = false;
$response                            = $controller->set_bookmark(
	new User_Workspace_Request(
		array(
			'item_id'       => 11,
			'is_bookmarked' => false,
		)
	)
);
user_workspace_assert( user_workspace_error_is( $response, 'rest_forbidden', 403 ), 'setter repeats authentication in the callback' );
user_workspace_reset();
$GLOBALS['user_workspace_bookmark_failure'] = true;
$response                                   = $controller->set_bookmark(
	new User_Workspace_Request(
		array(
			'item_id'       => 11,
			'is_bookmarked' => false,
		)
	)
);
user_workspace_assert( user_workspace_error_is( $response, 'bookmark_storage_unavailable', 500 ), 'setter never converts storage failure to successful removal' );
$response = $controller->get_user_bookmarks(
	new User_Workspace_Request(
		array(
			'id' => 7,
		)
	)
);
user_workspace_assert( user_workspace_error_is( $response, 'bookmark_storage_unavailable', 500 ), 'bookmark metadata failure is not a healthy empty profile' );
foreach ( array( 'sql', 'duplicate', 'unknown_visibility', 'structured_token' ) as $profile_failure ) {
	user_workspace_reset();
	$GLOBALS['user_workspace_meta'][8]['_free_library_profile_visibility'] = 'private';
	$GLOBALS['user_workspace_meta'][8]['_free_library_bookmarks']          = array( 11 );
	if ( 'sql' === $profile_failure ) {
		$GLOBALS['user_workspace_profile_failure'] = true;
	}
	if ( 'unknown_visibility' === $profile_failure ) {
		$GLOBALS['user_workspace_meta'][8]['_free_library_profile_visibility'] = array( 'private' );
	}
	if ( 'structured_token' === $profile_failure ) {
		$GLOBALS['user_workspace_meta'][8]['_free_library_profile_sharing_token'] = array( 'private' );
	}
	if ( 'duplicate' === $profile_failure ) {
		$GLOBALS['user_workspace_profile_rows'] = array_fill(
			0,
			2,
			array(
				// The test double returns two in-memory rows to model duplicate metadata.
				'meta_key'   => '_free_library_profile_visibility', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- In-memory fixture row, not query input.
				'meta_value' => 'private', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- In-memory fixture row, not query input.
			)
		);
	}
	$response = $controller->get_user_bookmarks(
		new User_Workspace_Request(
			array(
				'id' => 8,
			)
		)
	);
	user_workspace_assert(
		user_workspace_error_is( $response, 'profile_unavailable', 503 ) && 0 === $GLOBALS['wpdb']->get_results_calls,
		'unproved private profile never falls back to public or reads catalogue candidates'
	);
}

user_workspace_reset();
$response = $controller->update_settings( new User_Workspace_Request( array( 'profile_visibility' => 'friends' ) ) );
user_workspace_assert( user_workspace_error_is( $response, 'bad_request', 400 ), 'user-workspace-rejects-unknown-profile-visibility' );
user_workspace_assert( array() === $GLOBALS['user_workspace_meta_updates'] && array() === $GLOBALS['user_workspace_meta_deletes'], 'user-workspace-invalid-profile-setting-does-not-mutate-meta' );

$response = $controller->update_settings( new User_Workspace_Request( array( 'profile_visibility' => 'private' ) ) );
user_workspace_assert( $response instanceof WP_REST_Response && 'private' === $response->data['profile_visibility'], 'user-workspace-accepts-private-profile-visibility' );
user_workspace_assert( '' === $response->data['profile_sharing_token'] && ! isset( $GLOBALS['user_workspace_meta'][7]['_free_library_profile_sharing_token'] ), 'user-workspace-private-profile-makes-no-secret-link' );
$response = $controller->update_settings( new User_Workspace_Request( array( 'profile_visibility' => 'public' ) ) );
user_workspace_assert( $response instanceof WP_REST_Response && 'public' === $response->data['profile_visibility'], 'user-workspace-accepts-public-profile-visibility' );
user_workspace_assert( '' === $response->data['profile_sharing_token'] && array() !== $GLOBALS['user_workspace_meta_deletes'], 'user-workspace-public-profile-revokes-an-earlier-token' );

// One's own stars.
user_workspace_reset();
$response = $controller->get_ratings();
user_workspace_assert( user_workspace_error_is( $response, 'ratings_off', 409 ), 'user-workspace-ratings-are-off-until-switched-on' );
$rate = static fn( int $item, int $stars ) => $controller->set_rating( new User_Workspace_Request( array( 'item_id' => $item, 'stars' => $stars ) ) );
user_workspace_assert( user_workspace_error_is( $rate( 11, 4 ), 'ratings_off', 409 ) && array() === $GLOBALS['user_workspace_meta_updates'], 'user-workspace-ratings-off-keeps-nothing' );
$GLOBALS['user_workspace_options']['free_library_personal_ratings'] = 'on';
$GLOBALS['wpdb']->items = array(
	11 => (object) array( 'id' => 11, 'status' => 'publish', 'accessible' => true ),
	12 => (object) array( 'id' => 12, 'status' => 'publish', 'accessible' => false ),
);
$response = $rate( 11, 4 );
user_workspace_assert( $response instanceof WP_REST_Response && array( 'item_id' => 11, 'stars' => 4 ) === $response->data && '4' === $GLOBALS['user_workspace_meta'][7]['_free_library_rating_11'], 'user-workspace-keeps-the-stars-of-the-current-person' );
user_workspace_assert( user_workspace_error_is( $rate( 12, 4 ), 'rest_not_found', 404 ) && user_workspace_error_is( $rate( 404, 4 ), 'rest_not_found', 404 ), 'user-workspace-does-not-rate-what-the-person-does-not-see' );
user_workspace_assert( $rate( 12, 0 ) instanceof WP_REST_Response && $rate( 11, 0 ) instanceof WP_REST_Response && ! isset( $GLOBALS['user_workspace_meta'][7]['_free_library_rating_11'] ), 'user-workspace-takes-stars-away-from-any-work' );
unset( $GLOBALS['user_workspace_options']['free_library_personal_ratings'] );

foreach ( array(
    'owned-ready',
    'owned-deny',
    'owned-unready',
    'owned-incompatible',
    'legacy-ready',
    'legacy-deny',
    'legacy-unready',
    'legacy-incompatible',
    'ambiguous-ready',
    'ambiguous-deny',
    'ambiguous-unready',
    'ambiguous-incompatible',
) as $user_workspace_lms_scenario ) {
    user_workspace_run_lms_scenario( $user_workspace_lms_scenario );
}

echo 'User workspace regression tests passed (' . (int) $GLOBALS['user_workspace_assertions'] . " assertions).\n";
