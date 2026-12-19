<?php

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . DIRECTORY_SEPARATOR );

$GLOBALS['lms_catalogue_editor'] = false;
$GLOBALS['lms_catalogue_gateway_calls'] = [];

function sanitize_key( $value ) {
    return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) );
}
/**
 * Return a fixture translation unchanged.
 *
 * @param string      $text   Text to translate.
 * @param string|null $domain Text domain.
 * @return string
 */
function __( $text, $domain = null ) {
	unset( $domain );
	return $text;
}
function sanitize_text_field( $value ) { return trim( (string) $value ); }
function rest_sanitize_boolean( $value ) { return filter_var( $value, FILTER_VALIDATE_BOOLEAN ); }
/**
 * Encode the fixture's finite response through the production JSON boundary.
 *
 * @param mixed $value Response data.
 * @param int   $flags Native JSON options.
 * @param int   $depth Maximum encoding depth.
 * @return string|false
 */
function wp_json_encode( $value, $flags = 0, $depth = 512 ) {
	return json_encode( $value, $flags, $depth );
}
function get_current_user_id() { return 0; }
function get_option( $name, $default = false ) { unset( $name ); return $default; }
function free_library_current_user_has_member_access() { return false; }
function free_library_is_editor_or_admin() { return (bool) $GLOBALS['lms_catalogue_editor']; }
function is_wp_error( $value ) { return $value instanceof WP_Error; }

final class WP_Error {
	/**
	 * Error code.
	 *
	 * @var string
	 */
	private string $code;
	/**
	 * Error message.
	 *
	 * @var string
	 */
	private string $message;
	/**
	 * Error data.
	 *
	 * @var mixed
	 */
	private $data;

    public function __construct( $code = '', $message = '', $data = null ) {
		$this->code    = (string) $code;
		$this->message = (string) $message;
		$this->data    = $data;
	}

	/**
	 * Return the error code.
	 *
	 * @return string
	 */
	public function get_error_code(): string {
		return $this->code;
	}

	/**
	 * Return the error message.
	 *
	 * @return string
	 */
	public function get_error_message(): string {
		return $this->message;
	}

	/**
	 * Return the error data.
	 *
	 * @return mixed
	 */
	public function get_error_data() {
		return $this->data;
	}
}

final class IARF_LMS_Library_Gateway {
    public const CONTRACT_VERSION = 1;

    public static function contract_version() { return 1; }
    public static function readiness() {
        return [
            'contract_version' => 1,
            'ready' => true,
            'status' => 'ready',
            'reason' => 'ready',
            'installed_db_version' => '1',
            'required_db_version' => '1',
        ];
    }
    public static function authorize_projection( $course_id, $action, $user_id = null ) {
        unset( $action, $user_id );
        $course_id = (int) $course_id;
        $GLOBALS['lms_catalogue_gateway_calls'][] = $course_id;
        return [
            'decision' => 41 === $course_id ? 'allow' : 'unavailable',
            'reason' => 41 === $course_id ? 'policy_allowed' : 'migration_pending',
            'course_id' => $course_id,
            'published_revision_id' => 41 === $course_id ? 7 : 0,
        ];
    }
    public static function canonical_url( $course_id, $user_id = 0 ) {
        unset( $user_id );
        $decision = self::authorize_projection( $course_id, 'overview', 0 );
        $decision['url'] = 'allow' === $decision['decision'] ? 'https://network.invalid/courses/allowed/' : '';
        return $decision;
    }
}

final class LMS_Catalogue_Test_DB {
    public bool $scan_failure = false;
    public bool $scan_empty = false;
    public bool $main_failure = false;
	/**
	 * Simulate a null main-read result with no database error.
	 *
	 * @var bool
	 */
	public bool $main_null = false;
	/**
	 * Simulate a count query error.
	 *
	 * @var bool
	 */
	public bool $count_failure = false;
	/**
	 * Simulate a null count without a database error.
	 *
	 * @var bool
	 */
	public bool $count_null = false;
	/**
	 * Simulated count result.
	 *
	 * @var mixed
	 */
	public $count_result = 3;
	/**
	 * Number of catalogue count queries.
	 *
	 * @var int
	 */
	public int $count_calls        = 0;
    public int $scan_calls = 0;
    public array $main_queries = [];
    public array $count_queries = [];
    public array $prepared_queries = [];
    public string $last_error = '';

    public function esc_like( $value ) { return addcslashes( (string) $value, '_%\\' ); }

    public function prepare( $query, ...$args ) {
        if ( 1 === count( $args ) && is_array( $args[0] ) ) $args = $args[0];
        $this->prepared_queries[] = [
            'query' => $query,
            'args'  => $args,
        ];
        foreach ( $args as $argument ) {
            $replacement = is_int( $argument ) ? (string) $argument : "'" . addslashes( (string) $argument ) . "'";
            $query = preg_replace( '/%[ds]/', $replacement, $query, 1 );
        }
        return $query;
    }

    public function get_results( $query ) {
        $this->last_error = '';
        if ( 0 === strpos( $query, 'SELECT DISTINCT i.id, i.lms_mode, i.extra_data' ) ) {
            $this->scan_calls++;
            if ( $this->scan_failure ) {
                $this->last_error = 'secret marker scan SQL detail';
                return [];
            }
            if ( $this->scan_empty ) return [];
            return [
                (object) [ 'id' => 2, 'lms_mode' => 1, 'extra_data' => [ 'lms_course_id' => 40, 'lms_sync_mode' => 'linked' ] ],
                (object) [ 'id' => 3, 'lms_mode' => 1, 'extra_data' => [ 'lms_course_id' => 41, 'lms_sync_mode' => 'owned' ] ],
                (object) [ 'id' => 4, 'lms_mode' => 1, 'extra_data' => [ 'lms_course_id' => 42, 'lms_sync_mode' => 'owned' ] ],
                (object) [ 'id' => 5, 'lms_mode' => 1, 'extra_data' => [ 'lms_course_id' => 42, 'lms_sync_mode' => 'foreign' ] ],
                (object) [ 'id' => 6, 'lms_mode' => 1, 'extra_data' => [ 'lms_course_id' => 41, 'lms_sync_mode' => 'owned' ] ],
            ];
        }
        $this->main_queries[] = $query;
        if ( $this->main_failure ) {
            $this->last_error = 'secret main catalogue SQL detail';
            return [];
        }
		if ( $this->main_null ) {
			return null;
		}
        return [];
    }

    public function get_var( $query ) {
        $this->last_error = '';
        $this->count_queries[] = $query;
		++$this->count_calls;
        if ( $this->count_failure ) {
            $this->last_error = 'secret count SQL detail';
            return null;
        }
		if ( $this->count_null ) {
			return null;
		}
        return $this->count_result;
    }
}

final class Free_Library_Database {
    private static $instance;
    public static function instance() {
        if ( ! self::$instance ) self::$instance = new self();
        return self::$instance;
    }
    public function get_table_name( $name ) { return 'wp_free_library_' . $name; }
}

function assert_lms_catalogue( bool $condition, string $message ): void {
    if ( $condition ) return;
    fwrite( STDERR, "LMS catalogue authority regression failed: {$message}\n" );
    exit( 1 );
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-lms-projection-classifier.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-lms-adapter.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-group-adapter.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-read-service.php';

$GLOBALS['wpdb'] = new LMS_Catalogue_Test_DB();
$service = new Free_Library_Item_Read_Service();
$result = $service->get_items( [ 'page' => 1, 'per_page' => 10 ] );
$main_sql = implode( "\n", $GLOBALS['wpdb']->main_queries );
$count_sql = implode( "\n", $GLOBALS['wpdb']->count_queries );
assert_lms_catalogue( 1 === $GLOBALS['wpdb']->scan_calls, 'non-editor catalogue performs one bounded projection scan' );
assert_lms_catalogue( false !== strpos( $main_sql, 'i.id NOT IN (4,5)' ), 'main query excludes unavailable and ambiguous projections before pagination' );
assert_lms_catalogue( false !== strpos( $count_sql, 'i.id NOT IN (4,5)' ), 'count query uses the same authority exclusion' );
assert_lms_catalogue( false === strpos( $main_sql, 'i.id NOT IN (2' ) && false === strpos( $main_sql, ',3' ) && false === strpos( $main_sql, ',6' ), 'linked and healthy owned projections remain catalogue candidates' );
assert_lms_catalogue( [ 41, 42 ] === $GLOBALS['lms_catalogue_gateway_calls'], 'one overview decision is reused for every projection of a course' );
assert_lms_catalogue( 3 === $result['total'] && 1 === $result['pages'], 'visible total and pages come from the authority-filtered query' );
assert_lms_catalogue(
    1 === $result['_lms_authority']['schema_version']
    && true === $result['_lms_authority']['has_owned_candidates']
    && 0 === strpos( $result['_lms_authority']['cache_signature'], 'gateway:1:ready:' ),
    'item service returns a private authority envelope when owned candidates influence rows or totals'
);

$GLOBALS['wpdb'] = new LMS_Catalogue_Test_DB();
$GLOBALS['wpdb']->scan_empty = true;
$empty_scan_result = $service->get_items( [ 'page' => 1, 'per_page' => 10 ] );
$empty_scan_sql = implode( "\n", $GLOBALS['wpdb']->main_queries );
assert_lms_catalogue( 1 === $GLOBALS['wpdb']->scan_calls, 'successful empty marker scans remain valid reads' );
assert_lms_catalogue( false === strpos( $empty_scan_sql, 'NOT (COALESCE(i.lms_mode, 0) NOT IN (0, 1)' ), 'successful empty marker scans do not trigger fail-closed degradation' );
assert_lms_catalogue( true === $empty_scan_result['_lms_authority']['cacheable'], 'successful empty marker scans remain cacheable' );
assert_lms_catalogue( 3 === $empty_scan_result['total'], 'successful empty marker scans preserve the count result' );

$GLOBALS['wpdb'] = new LMS_Catalogue_Test_DB();
$GLOBALS['wpdb']->scan_empty = true;
$GLOBALS['wpdb']->count_result = 0;
$empty_count_result = $service->get_items( [ 'page' => 1, 'per_page' => 10 ] );
assert_lms_catalogue( 0 === $empty_count_result['total'] && 0 === $empty_count_result['pages'], 'a successful zero count remains a valid catalogue result' );
assert_lms_catalogue( true === $empty_count_result['_lms_authority']['cacheable'], 'a successful zero count remains cacheable' );

$GLOBALS['wpdb'] = new LMS_Catalogue_Test_DB();
$GLOBALS['wpdb']->scan_empty = true;
$service->get_items( [ 'include' => [ '7', '8', 'not-an-id' ] ] );
$include_sql = implode( "\n", $GLOBALS['wpdb']->main_queries );
assert_lms_catalogue( false !== strpos( $include_sql, 'i.id IN (7,8)' ), 'include IDs use normalized prepared integer values' );
assert_lms_catalogue( false === strpos( $include_sql, 'not-an-id' ), 'invalid include IDs never enter the catalogue SQL' );
$include_prepares = array_values( array_filter(
    $GLOBALS['wpdb']->prepared_queries,
    static function ( $prepared ) {
        return false !== strpos( $prepared['query'], 'i.id IN (%d,%d)' );
    }
) );
assert_lms_catalogue( 3 === count( $include_prepares ), 'projection, main, and count reads all prepare the include placeholders' );
foreach ( $include_prepares as $prepared ) {
    $expected_args = false !== strpos( $prepared['query'], 'LIMIT %d OFFSET %d' )
        ? [ 7, 8, 10, 0 ]
        : [ 7, 8 ];
    assert_lms_catalogue( $expected_args === $prepared['args'], 'include prepare arguments are exact normalized integers in placeholder order' );
    assert_lms_catalogue( false === strpos( $prepared['query'], 'not-an-id' ), 'invalid include IDs never enter raw prepared SQL' );
}

$GLOBALS['lms_catalogue_editor'] = true;
$GLOBALS['wpdb'] = new LMS_Catalogue_Test_DB();
$GLOBALS['wpdb']->count_result = 5;
$result = $service->get_items( [ 'page' => 1, 'per_page' => 10 ] );
$admin_sql = implode( "\n", $GLOBALS['wpdb']->main_queries );
assert_lms_catalogue( 0 === $GLOBALS['wpdb']->scan_calls && false === strpos( $admin_sql, 'i.id NOT IN' ), 'editor catalogue retains diagnostic visibility without the public authority scan' );
assert_lms_catalogue( 5 === $result['total'], 'editor total is not reduced by public degradation rules' );

$GLOBALS['lms_catalogue_editor'] = false;
$GLOBALS['wpdb'] = new LMS_Catalogue_Test_DB();
$GLOBALS['wpdb']->scan_failure = true;
$GLOBALS['wpdb']->count_result = 0;
$failed_result = $service->get_items( [ 'page' => 1, 'per_page' => 10 ] );
$failure_sql = implode( "\n", $GLOBALS['wpdb']->main_queries );
assert_lms_catalogue(
    false !== strpos( $failure_sql, 'NOT (COALESCE(i.lms_mode, 0) NOT IN (0, 1)' )
    && false !== strpos( $failure_sql, "LIKE '%lms_course_id%'" ),
    'a failed marker scan excludes every potentially external row'
);
assert_lms_catalogue( false === $failed_result['_lms_authority']['cacheable'], 'a failed authority scan cannot seed a public cache entry' );
assert_lms_catalogue( false === strpos( serialize( $failed_result ), 'secret' ), 'a failed authority scan does not leak the database error' );

$GLOBALS['wpdb'] = new LMS_Catalogue_Test_DB();
$GLOBALS['wpdb']->main_failure = true;
$main_failure_result = $service->get_items( [ 'page' => 1, 'per_page' => 10 ] );
assert_lms_catalogue( $main_failure_result instanceof WP_Error, 'a failed main catalogue read returns an error instead of a successful empty response' );
assert_lms_catalogue( 'catalogue_unavailable' === $main_failure_result->get_error_code(), 'a failed main catalogue read uses the generic catalogue error code' );
assert_lms_catalogue( 'The catalogue is temporarily unavailable.' === $main_failure_result->get_error_message(), 'a failed main catalogue read uses neutral public text' );
assert_lms_catalogue( 503 === ( $main_failure_result->get_error_data()['status'] ?? 0 ), 'a failed main catalogue read returns HTTP 503' );
assert_lms_catalogue( false === strpos( serialize( $main_failure_result ), 'secret' ), 'a failed main catalogue read does not leak the database error' );

$GLOBALS['wpdb']->main_failure = false;
$GLOBALS['wpdb']->main_null    = true;
$main_null_result              = $service->get_items( array() );
assert_lms_catalogue( $main_null_result instanceof WP_Error, 'a null main catalogue result without a database error is unavailable' );
assert_lms_catalogue( 'catalogue_unavailable' === $main_null_result->get_error_code() && 503 === ( $main_null_result->get_error_data()['status'] ?? 0 ), 'a null main result retains the bounded 503 error contract' );

$GLOBALS['wpdb']->main_null     = false;
$GLOBALS['wpdb']->count_failure = true;
$count_failure_result           = $service->get_items( array() );
assert_lms_catalogue( $count_failure_result instanceof WP_Error, 'a failed catalogue count returns an error instead of a successful empty response' );
assert_lms_catalogue( 'catalogue_unavailable' === $count_failure_result->get_error_code(), 'a failed catalogue count uses the generic catalogue error code' );
assert_lms_catalogue( 'The catalogue is temporarily unavailable.' === $count_failure_result->get_error_message(), 'a failed catalogue count uses neutral public text' );
assert_lms_catalogue( 503 === ( $count_failure_result->get_error_data()['status'] ?? 0 ), 'a failed catalogue count returns HTTP 503' );
assert_lms_catalogue( false === strpos( serialize( $count_failure_result ), 'secret' ), 'a failed catalogue count does not leak the database error' );

$GLOBALS['wpdb']->count_failure = false;
$GLOBALS['wpdb']->count_null    = true;
$count_null_result              = $service->get_items( array() );
assert_lms_catalogue( $count_null_result instanceof WP_Error, 'a null catalogue count without a database error is unavailable' );
assert_lms_catalogue( 'catalogue_unavailable' === $count_null_result->get_error_code() && 503 === ( $count_null_result->get_error_data()['status'] ?? 0 ), 'a null count retains the bounded 503 error contract' );

$GLOBALS['wpdb']->count_null  = false;
$GLOBALS['wpdb']->scan_empty  = true;
$GLOBALS['wpdb']->count_calls = 0;
$countless_result             = $service->get_items( array( 'count_total' => false ) );
assert_lms_catalogue( 0 === $GLOBALS['wpdb']->count_calls, 'count_total false skips the count query' );
assert_lms_catalogue( 0 === $countless_result['total'] && 0 === $countless_result['pages'], 'count_total false keeps successful empty totals' );

echo "LMS catalogue authority regression passed.\n";
