<?php
/** Isolated REST comment access and read-service contract fixture.
 *
 * @package FreeLibrary
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );
if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}
if ( ! defined( 'OBJECT' ) ) {
	define( 'OBJECT', 'OBJECT' );
}

/** WordPress error double required by the isolated controller. */
final class WP_Error {
	/**
	 * Build the fixture error envelope.
	 *
	 * @param string               $code Error code.
	 * @param string               $message Error message.
	 * @param array<string, mixed> $data Error data.
	 */
	public function __construct(
		private string $code,
		private string $message,
		private array $data = array()
	) {}
	/** Return the stable error code for boundary assertions. */
	public function get_error_code(): string {
		return $this->code;
	}
	/** Return the stable error message for output-boundary assertions. */
	public function get_error_message(): string {
		return $this->message;
	}
	public function get_error_data(): array {
		return $this->data;
	}
}

/** WordPress REST response double required by the isolated controller. */
final class WP_REST_Response {
	/**
	 * Build a fixture response with its native status.
	 *
	 * @param mixed $data Response body.
	 * @param int   $status Response status.
	 */
	public function __construct( public $data, public int $status = 200 ) {}
}

/** Small array-access request double for the REST controller. */
final class Phase2_Free_Library_Request implements ArrayAccess {
	/**
	 * Store the request parameters.
	 *
	 * @param array<string, mixed> $params Request parameters.
	 */
	public function __construct( private array $params ) {}
	/**
	 * Return one request parameter.
	 *
	 * @param string $name Parameter name.
	 * @return mixed
	 */
	public function get_param( string $name ) {
		return $this->params[ $name ] ?? null;
	}
	/**
	 * Return all request parameters.
	 *
	 * @return array<string, mixed>
	 */
	public function get_params(): array {
		return $this->params;
	}
	/**
	 * Check whether a request parameter is present.
	 *
	 * @param mixed $offset Parameter key.
	 * @return bool
	 */
	public function offsetExists( mixed $offset ): bool {
		return array_key_exists( $offset, $this->params );
	}
	/**
	 * Read one request parameter through ArrayAccess.
	 *
	 * @param mixed $offset Parameter key.
	 * @return mixed
	 */
	public function offsetGet( mixed $offset ): mixed {
		return $this->params[ $offset ] ?? null;
	}
	/**
	 * Store a request parameter through ArrayAccess.
	 *
	 * @param mixed $offset Parameter key.
	 * @param mixed $value Parameter value.
	 * @return void
	 */
	public function offsetSet( mixed $offset, mixed $value ): void {
		$this->params[ $offset ] = $value;
	}
	/**
	 * Remove a request parameter through ArrayAccess.
	 *
	 * @param mixed $offset Parameter key.
	 * @return void
	 */
	public function offsetUnset( mixed $offset ): void {
		unset( $this->params[ $offset ] );
	}
}

/** Instrumented wpdb double for bounded comment read behavior. */
final class Phase2_Free_Library_WPDB {
	/**
	 * The fake WordPress table prefix.
	 *
	 * @var string
	 */
	public string $prefix = 'wp_';
	/**
	 * The native database diagnostic shape.
	 *
	 * @var mixed
	 */
	public mixed $last_error = '';
	/**
	 * Native rows exposed by wpdb::query().
	 *
	 * @var array<int,object>
	 */
	public array $last_result = array();
	/**
	 * Arguments used by the comments read.
	 *
	 * @var array<int,array<int,mixed>>
	 */
	public array $comment_prepared_arguments = array();
	/**
	 * Prepared comment query templates.
	 *
	 * @var array<int,string>
	 */
	public array $comment_query_templates = array();
	/**
	 * Comment query templates actually read.
	 *
	 * @var array<int,string>
	 */
	public array $comment_queries = array();
	/**
	 * Requested wpdb result formats.
	 *
	 * @var array<int,string>
	 */
	public array $result_formats = array();
	/**
	 * Number of comment result reads.
	 *
	 * @var int
	 */
	public int $comment_query_count = 0;
	/**
	 * Number of attempted writes.
	 *
	 * @var int
	 */
	public int $write_count = 0;
	/**
	 * Number of transaction-control statements.
	 *
	 * @var int
	 */
	public int $transaction_control_count = 0;
	/**
	 * Configured comments result for the next read.
	 *
	 * @var mixed
	 */
	public mixed $comment_result = array();
	/**
	 * Configured comments-query diagnostic.
	 *
	 * @var string
	 */
	public string $comment_diagnostic = '';
	/**
	 * How the comments read exposes last_error.
	 *
	 * @var string
	 */
	public string $comment_last_error_mode = 'string';
	/**
	 * Where to replace the global driver during a read.
	 *
	 * @var string|null
	 */
	public ?string $replace_global_during_comment_read = null;
	/**
	 * Whether the comments result read throws.
	 *
	 * @var bool
	 */
	public bool $throw_comment_read = false;
	/**
	 * Whether errors are suppressed in the fake driver.
	 *
	 * @var bool
	 */
	private bool $errors_suppressed = false;

	/**
	 * Capture a query and its prepared argument list.
	 *
	 * @param string $query SQL template.
	 * @param mixed  ...$arguments Prepared values.
	 * @return string
	 */
	public function prepare( string $query, ...$arguments ): string {
		if ( $this->is_comment_query( $query, $arguments ) ) {
			$this->comment_prepared_arguments[] = $arguments;
			$this->comment_query_templates[]    = $query;
			if ( 'prepare' === $this->replace_global_during_comment_read ) {
				$this->replace_global_during_comment_read = null;
				$GLOBALS['wpdb']                          = new self(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulate a driver replacement during the required fault case.
			}
		}
		return $query;
	}

	/**
	 * Return the current fixture item and clear unrelated diagnostics.
	 *
	 * @param string $query Prepared item query.
	 * @return object|null
	 */
	public function get_row( string $query ) {
		// A native successful row read clears diagnostics left by earlier calls.
		$this->last_error = '';
		if ( str_contains( $query, 'wp_free_library_items' ) ) {
			if ( 'draft' === $GLOBALS['phase2_library_item_status'] ) {
				return (object) array(
					'id'            => 41,
					'status'        => 'draft',
					'visibility'    => 'private',
					'author_id'     => 99,
					'sharing_token' => 'opaque-share-token',
					'access_level'  => 'default',
				);
			}
			return (object) array(
				'id'            => 41,
				'status'        => 'publish',
				'visibility'    => 'private',
				'author_id'     => 99,
				'sharing_token' => 'opaque-share-token',
				'access_level'  => 'default',
			);
		}
		return null;
	}

	/**
	 * Return the configured comments result and preserve native diagnostics.
	 *
	 * @param string $query Prepared comment query.
	 * @param string $output Native row format.
	 * @return mixed
	 * @throws RuntimeException On the configured throwing-read fault.
	 */
	public function get_results( string $query, string $output = OBJECT ) {
		if ( in_array( $query, $this->comment_query_templates, true ) ) {
			++$this->comment_query_count;
			$this->comment_queries[]                        = $query;
			$this->result_formats[]                         = $output;
			$GLOBALS['phase2_library_comment_read_started'] = true;

			if ( 'read' === $this->replace_global_during_comment_read ) {
				$this->replace_global_during_comment_read = null;
				$GLOBALS['wpdb']                          = new self(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulate a driver replacement during the required fault case.
			}
			if ( $this->throw_comment_read ) {
				throw new RuntimeException( 'phase2-private-diagnostic' );
			}
			if ( 'missing' === $this->comment_last_error_mode ) {
				unset( $this->last_error );
			} elseif ( 'non_string' === $this->comment_last_error_mode ) {
				$this->last_error = array( 'phase2-private-diagnostic' );
			} else {
				$this->last_error = $this->comment_diagnostic;
			}
			return $this->comment_result;
		}

		$this->last_error = '';
		return array();
	}

	/**
	 * Match wpdb's error-suppression toggle for the item policy fixture.
	 *
	 * @param bool $suppress New suppression state.
	 * @return bool Previous suppression state.
	 */
	public function suppress_errors( bool $suppress = true ): bool {
		$previous                = $this->errors_suppressed;
		$this->errors_suppressed = $suppress;
		return $previous;
	}

	/**
	 * Record SELECTs, writes, and transaction controls for the read contract.
	 *
	 * @param string $query SQL statement.
	 * @return int|false
	 */
	public function query( string $query ) {
		$query = ltrim( $query );
		if ( preg_match( '/^(START\s+TRANSACTION|COMMIT|ROLLBACK|SAVEPOINT|RELEASE)\b/i', $query ) ) {
			++$this->transaction_control_count;
			return false;
		}
		$this->last_error = '';
		if ( preg_match( '/^SELECT\b/i', $query ) ) {
			$this->last_result = array();
			return 0;
		}
		++$this->write_count;
		return false;
	}

	/**
	 * Record an insert attempt without mutating fixture data.
	 *
	 * @param mixed ...$arguments wpdb insert arguments.
	 * @return false
	 */
	public function insert( ...$arguments ): int|false {
		unset( $arguments );
		++$this->write_count;
		return false;
	}

	/**
	 * Record an update attempt without mutating fixture data.
	 *
	 * @param mixed ...$arguments wpdb update arguments.
	 * @return false
	 */
	public function update( ...$arguments ): int|false {
		unset( $arguments );
		++$this->write_count;
		return false;
	}

	/**
	 * Record a delete attempt without mutating fixture data.
	 *
	 * @param mixed ...$arguments wpdb delete arguments.
	 * @return false
	 */
	public function delete( ...$arguments ): int|false {
		unset( $arguments );
		++$this->write_count;
		return false;
	}

	/**
	 * Classify a prepared query by its bound comments-table identity.
	 *
	 * @param string            $query SQL template.
	 * @param array<int, mixed> $arguments Prepared values.
	 * @return bool
	 */
	private function is_comment_query( string $query, array $arguments ): bool {
		return isset( $arguments[0] )
			&& 'wp_free_library_comments' === $arguments[0]
			&& str_contains( $query, '%i' );
	}
}

final class Free_Library_Database {
	public static function instance(): self {
		return new self();
	}
	public function get_table_name( string $name ): string {
		return 'wp_free_library_' . $name;
	}
}

function __( string $message ): string {
	return $message;
}
function is_wp_error( $value ): bool {
	return $value instanceof WP_Error;
}
function sanitize_text_field( $value ): string {
	return trim( (string) $value );
}
function wp_unslash( $value ) {
	return $value;
}
function is_user_logged_in(): bool {
	return ! empty( $GLOBALS['phase2_library_logged_in'] );
}
function get_current_user_id(): int {
	return is_user_logged_in() ? 7 : 0;
}
function free_library_current_user_has_member_access(): bool {
	return false;
}
function free_library_user_can_edit_item( $item ): bool {
	++$GLOBALS['phase2_library_edit_checks'];
	return ! empty( $GLOBALS['phase2_library_edit_allowed'] );
}
function free_library_is_editor_or_admin(): bool {
	++$GLOBALS['phase2_library_access_checks'];
	return ! empty( $GLOBALS['phase2_library_access_allowed'] ) || ! empty( $GLOBALS['phase2_library_edit_allowed'] );
}
function free_library_get_request_share_token( $request ): string {
	return sanitize_text_field( wp_unslash( $request->get_param( 'share_token' ) ?? '' ) );
}
function free_library_can_user_access_item( $item, string $operation, string $share_token = '' ): bool {
	return Free_Library_Policy_Service::allows_legacy_item_access( $item, $operation, $share_token );
}
/**
 * Count formatter callbacks reached after the comments query begins.
 *
 * @return void
 */
function phase2_library_record_comment_format_callback(): void {
	if ( ! empty( $GLOBALS['phase2_library_comment_read_started'] ) ) {
		++$GLOBALS['phase2_library_post_read_format_callbacks'];
	}
}
/**
 * Return the WordPress user lookup result used by the isolated read fixture.
 *
 * @param mixed $user_id WordPress user identity.
 * @return false
 */
function get_userdata( $user_id ) {
	unset( $user_id );
	phase2_library_record_comment_format_callback();
	return false;
}
/**
 * Return the WordPress avatar fallback used by the isolated read fixture.
 *
 * @param mixed $user_id WordPress user identity.
 * @return string
 */
function get_avatar_url( $user_id ): string {
	unset( $user_id );
	phase2_library_record_comment_format_callback();
	return 'fixture-avatar';
}
/**
 * Return the only option consumed by the existing comment formatter.
 *
 * @param string $option Option name.
 * @param mixed  $fallback Fallback value.
 * @return mixed
 */
function get_option( $option, $fallback = false ) {
	phase2_library_record_comment_format_callback();
	return 'date_format' === $option ? 'Y-m-d' : $fallback;
}
/**
 * Return a deterministic date string while consuming both WordPress inputs.
 *
 * @param string   $format Date format.
 * @param int|bool $timestamp Unix timestamp or false.
 * @return string
 */
function date_i18n( $format, $timestamp = false ): string {
	phase2_library_record_comment_format_callback();
	return gmdate( $format, (int) $timestamp );
}
/**
 * Return content unchanged while observing the formatter boundary.
 *
 * @param string $text Content value.
 * @return string
 */
function wpautop( string $text ): string {
	phase2_library_record_comment_format_callback();
	return $text;
}

function phase2_library_assert( bool $condition, string $message ): void {
	static $passes = 0;
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
	++$passes;
	$GLOBALS['phase2_library_passes'] = $passes;
}

/**
 * Build the smallest valid native comment row for finite failure cases.
 *
 * @return array<string, mixed>
 */
function phase2_library_valid_comment_row(): array {
	return array(
		'id'           => 91,
		'item_id'      => 41,
		'user_id'      => 55,
		'parent_id'    => 0,
		'date_created' => '2020-01-02 03:04:05',
		'content'      => 'fixture comment body',
	);
}

/**
 * Install a fresh fake driver with one selected comments-query outcome.
 *
 * @param array<string, mixed> $case_configuration Query outcome configuration.
 * @return Phase2_Free_Library_WPDB
 */
function phase2_library_configure_comment_read( array $case_configuration = array() ): Phase2_Free_Library_WPDB {
	$wpdb                                     = new Phase2_Free_Library_WPDB();
	$wpdb->comment_result                     = array_key_exists( 'result', $case_configuration ) ? $case_configuration['result'] : array();
	$wpdb->comment_diagnostic                 = $case_configuration['diagnostic'] ?? '';
	$wpdb->comment_last_error_mode            = $case_configuration['last_error_mode'] ?? 'string';
	$wpdb->replace_global_during_comment_read = $case_configuration['replacement'] ?? null;
	$wpdb->throw_comment_read                 = $case_configuration['throw_read'] ?? false;
	$GLOBALS['wpdb']                          = $wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Install the isolated fake database driver for this test case.
	$GLOBALS['phase2_library_comment_read_started']       = false;
	$GLOBALS['phase2_library_post_read_format_callbacks'] = 0;
	$GLOBALS['phase2_library_item_status']                = 'publish';
	$GLOBALS['phase2_library_edit_allowed']               = false;
	$GLOBALS['phase2_library_access_allowed']             = true;
	$GLOBALS['phase2_library_logged_in']                  = true;
	return $wpdb;
}

/**
 * Assert one failed read and no retry, formatting, write, or transaction effect.
 *
 * @param Phase2_Free_Library_WPDB $wpdb Fake driver used by the request.
 * @param string                   $case_name Failure case description.
 * @return void
 */
function phase2_library_assert_no_read_side_effects( Phase2_Free_Library_WPDB $wpdb, string $case_name ): void {
	phase2_library_assert(
		1 === $wpdb->comment_query_count,
		$case_name . ' performs one comment query without retrying'
	);
	phase2_library_assert(
		0 === $wpdb->write_count && 0 === $wpdb->transaction_control_count,
		$case_name . ' performs no writes or transaction controls'
	);
	phase2_library_assert(
		0 === $GLOBALS['phase2_library_post_read_format_callbacks'],
		$case_name . ' rejects the read before author, avatar, date, or content formatting callbacks'
	);
}

$GLOBALS['wpdb']                                      = new Phase2_Free_Library_WPDB();
$GLOBALS['phase2_library_logged_in']                  = true;
$GLOBALS['phase2_library_item_status']                = 'publish';
$GLOBALS['phase2_library_edit_allowed']               = false;
$GLOBALS['phase2_library_edit_checks']                = 0;
$GLOBALS['phase2_library_access_allowed']             = false;
$GLOBALS['phase2_library_access_checks']              = 0;
$GLOBALS['phase2_library_comment_read_started']       = false;
$GLOBALS['phase2_library_post_read_format_callbacks'] = 0;

require dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-lms-projection-classifier.php';
require dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-policy-service.php';
require dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-directory-adapter.php';
require dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-comments-controller.php';
$controller = ( new ReflectionClass( Free_Library_REST_Comments_Controller::class ) )->newInstanceWithoutConstructor();
$request    = new Phase2_Free_Library_Request(
	array(
		'item_id'     => 41,
		'share_token' => '',
	)
);

phase2_library_assert(
	method_exists( $controller, 'check_item_read_permission' ),
	'comment reads expose an item-aware permission callback'
);
phase2_library_assert(
	method_exists( $controller, 'check_item_comment_permission' ),
	'comment writes expose an item-aware permission callback'
);

$permission = $controller->check_item_read_permission( $request );
phase2_library_assert(
	$permission instanceof WP_Error && 'rest_not_found' === $permission->get_error_code(),
	'a private item comment thread is non-enumerable without item access'
);
$response = $controller->get_comments( $request );
phase2_library_assert(
	$response instanceof WP_Error && 0 === $GLOBALS['wpdb']->comment_query_count,
	'the callback itself rechecks access before reading private comments'
);
$write_permission = $controller->check_item_comment_permission( $request );
phase2_library_assert(
	$write_permission instanceof WP_Error,
	'login alone cannot create a comment on an inaccessible item'
);

$GLOBALS['phase2_library_access_allowed'] = true;
phase2_library_assert(
	true === $controller->check_item_read_permission( $request ),
	'a legitimate item viewer can read its comments'
);
phase2_library_assert(
	true === $controller->check_item_comment_permission( $request ),
	'a logged-in legitimate item viewer can create a comment'
);
$authorized_db             = $GLOBALS['wpdb'];
$authorized_db->last_error = 'phase2-unrelated-diagnostic';
$response                  = $controller->get_comments( $request );
phase2_library_assert(
	$response instanceof WP_REST_Response
		&& 200 === $response->status
		&& array() === $response->data
		&& 1 === $authorized_db->comment_query_count,
	'an authorized empty discussion returns a successful empty response through the real read service'
);
phase2_library_assert(
	array( array( 'wp_free_library_comments', 41 ) ) === $authorized_db->comment_prepared_arguments,
	'the comment read prepares the canonical table and requested item identity'
);
phase2_library_assert(
	array( ARRAY_A ) === $authorized_db->result_formats,
	'the comment read requests native associative rows'
);
$prepared_comment_query = strtolower( $authorized_db->comment_queries[0] ?? '' );
phase2_library_assert(
	str_contains( $prepared_comment_query, "status in ('approved','removed','pending','pending_again')" )
		&& ! str_contains( $prepared_comment_query, 'status = ' )
		&& str_contains( $prepared_comment_query, 'item_id = %d' )
		&& str_contains( $prepared_comment_query, 'order by date_created asc' ),
	'the comment read admits placeholders while excluding every other status, in ascending creation order'
);
phase2_library_assert(
	'' === $authorized_db->last_error,
	'the item row read clears an unrelated native database diagnostic before the comment query'
);
phase2_library_assert(
	0 === $GLOBALS['phase2_library_post_read_format_callbacks']
		&& 0 === $authorized_db->write_count
		&& 0 === $authorized_db->transaction_control_count,
	'valid empty reads do not format absent rows or perform writes or transaction controls'
);
phase2_library_assert(
	$GLOBALS['phase2_library_access_checks'] >= 4,
	'all read and write paths consult the canonical item access policy'
);

$GLOBALS['phase2_library_item_status'] = 'draft';
$access_checks_before_draft            = $GLOBALS['phase2_library_access_checks'];
$permission                            = $controller->check_item_read_permission( $request );
phase2_library_assert(
	$permission instanceof WP_Error
		&& 'rest_not_found' === $permission->get_error_code()
		&& $GLOBALS['phase2_library_access_checks'] === $access_checks_before_draft,
	'an unpublished item is non-enumerable before its general access policy is consulted'
);

$GLOBALS['phase2_library_edit_allowed'] = true;
$access_checks_before_editor            = $GLOBALS['phase2_library_access_checks'];
phase2_library_assert(
	true === $controller->check_item_read_permission( $request )
		&& $GLOBALS['phase2_library_edit_checks'] >= 2
		&& $GLOBALS['phase2_library_access_checks'] === $access_checks_before_editor + 1,
	'an unpublished item editor still passes through the canonical item access policy'
);

$GLOBALS['phase2_library_item_status']    = 'publish';
$GLOBALS['phase2_library_edit_allowed']   = false;
$GLOBALS['phase2_library_access_allowed'] = false;
$share_request                            = new Phase2_Free_Library_Request(
	array(
		'item_id'     => 41,
		'share_token' => 'opaque-share-token',
	)
);
$share_query_count_before                 = $authorized_db->comment_query_count;
$share_response                           = $controller->get_comments( $share_request );
phase2_library_assert(
	$share_response instanceof WP_REST_Response
		&& 200 === $share_response->status
		&& array() === $share_response->data
		&& $authorized_db->comment_query_count === $share_query_count_before + 1,
	'a valid item share token retains comment-read authority through the real read service'
);
$GLOBALS['phase2_library_logged_in'] = false;
$login_permission                    = $controller->check_item_comment_permission( $share_request );
phase2_library_assert(
	$login_permission instanceof WP_Error && 'rest_not_logged_in' === $login_permission->get_error_code(),
	'an anonymous share-token reader still cannot create a comment'
);
$GLOBALS['phase2_library_logged_in'] = true;

$invalid_item_request        = new Phase2_Free_Library_Request(
	array(
		'item_id'     => 0,
		'share_token' => '',
	)
);
$queries_before_invalid_item = $authorized_db->comment_query_count;
$invalid_item_response       = $controller->get_comments( $invalid_item_request );
phase2_library_assert(
	$invalid_item_response instanceof WP_Error
		&& 'rest_not_found' === $invalid_item_response->get_error_code()
		&& $authorized_db->comment_query_count === $queries_before_invalid_item,
	'endpoint item authority rejects an invalid identity before invoking the comment service'
);

$thread_db                 = phase2_library_configure_comment_read();
$thread_db->comment_result = array(
	array(
		'id'           => '91',
		'item_id'      => '41',
		'user_id'      => null,
		'parent_id'    => null,
		'date_created' => '2020-01-02 03:04:05',
		'content'      => 'root fixture body',
		'type'         => 'review',
	),
	array(
		'id'           => '92',
		'item_id'      => '41',
		'user_id'      => '55',
		'parent_id'    => '91',
		'date_created' => '2020-01-03 03:04:05',
		'content'      => 'reply fixture body',
		'type'         => 'comment',
	),
);
$thread_response           = $controller->get_comments( $request );
$thread_data               = $thread_response instanceof WP_REST_Response ? $thread_response->data : null;
phase2_library_assert(
	$thread_response instanceof WP_REST_Response
		&& 200 === $thread_response->status
		&& is_array( $thread_data )
		&& 1 === count( $thread_data )
		&& '91' === $thread_data[0]['id']
		&& '41' === $thread_data[0]['item_id']
		&& null === $thread_data[0]['user_id']
		&& null === $thread_data[0]['parent_id']
		&& 'review' === $thread_data[0]['type']
		&& 1 === count( $thread_data[0]['children'] )
		&& '92' === $thread_data[0]['children'][0]['id']
		&& '41' === $thread_data[0]['children'][0]['item_id']
		&& '55' === $thread_data[0]['children'][0]['user_id']
		&& '91' === $thread_data[0]['children'][0]['parent_id']
		&& 'comment' === $thread_data[0]['children'][0]['type'],
	'valid root and reply rows retain raw identifiers, nullable legacy fields, extra data, and their thread relationship'
);
phase2_library_assert(
	1 === $thread_db->comment_query_count
		&& 0 === $thread_db->write_count
		&& 0 === $thread_db->transaction_control_count
		&& $GLOBALS['phase2_library_post_read_format_callbacks'] > 0,
	'a valid thread is read once and only then reaches the existing formatter'
);

$malformed_row     = phase2_library_valid_comment_row();
$missing_field_row = phase2_library_valid_comment_row();
unset( $missing_field_row['content'] );
$bad_consumed_fields    = array(
	array(
		'field' => 'id',
		'value' => true,
	),
	array(
		'field' => 'item_id',
		'value' => array( 41 ),
	),
	array(
		'field' => 'user_id',
		'value' => false,
	),
	array(
		'field' => 'parent_id',
		'value' => new stdClass(),
	),
	array(
		'field' => 'date_created',
		'value' => 20200102,
	),
	array(
		'field' => 'content',
		'value' => null,
	),
);
$bad_type_failure_cases = array();
foreach ( $bad_consumed_fields as $bad_field ) {
	$invalid_row              = array_replace( $malformed_row, array( $bad_field['field'] => $bad_field['value'] ) );
	$bad_type_failure_cases[] = array(
		'name'   => 'row with malformed ' . $bad_field['field'] . ' field type',
		'result' => array( $invalid_row ),
	);
}
$comment_read_failure_cases = array_merge(
	array(
		array(
			'name'       => 'SQL null result with diagnostic',
			'result'     => null,
			'diagnostic' => 'phase2-private-diagnostic',
		),
		array(
			'name'       => 'SQL false result with diagnostic',
			'result'     => false,
			'diagnostic' => 'phase2-private-diagnostic',
		),
		array(
			'name'       => 'nonempty result with diagnostic',
			'result'     => array( phase2_library_valid_comment_row() ),
			'diagnostic' => 'phase2-private-diagnostic',
		),
		array(
			'name'   => 'null result without diagnostic',
			'result' => null,
		),
		array(
			'name'   => 'false result without diagnostic',
			'result' => false,
		),
		array(
			'name'   => 'non-array result',
			'result' => 'not-an-array',
		),
		array(
			'name'   => 'non-list result',
			'result' => array( 1 => phase2_library_valid_comment_row() ),
		),
		array(
			'name'   => 'malformed row',
			'result' => array( new stdClass() ),
		),
		array(
			'name'   => 'row missing a required field',
			'result' => array( $missing_field_row ),
		),
		array(
			'name'            => 'missing native last_error property',
			'result'          => array(),
			'last_error_mode' => 'missing',
		),
		array(
			'name'            => 'non-string native last_error property',
			'result'          => array(),
			'last_error_mode' => 'non_string',
		),
		array(
			'name'        => 'database global replaced during comment prepare',
			'result'      => array(),
			'replacement' => 'prepare',
		),
		array(
			'name'        => 'database global replaced during comment read',
			'result'      => array(),
			'replacement' => 'read',
		),
		array(
			'name'       => 'throwing comment read',
			'result'     => array(),
			'throw_read' => true,
		),
	),
	$bad_type_failure_cases
);

foreach ( $comment_read_failure_cases as $failure_case ) {
	$case_name    = $failure_case['name'];
	$case_db      = phase2_library_configure_comment_read( $failure_case );
	$failure      = $controller->get_comments( $request );
	$failure_data = $failure instanceof WP_Error ? $failure->get_error_data() : array();
	phase2_library_assert(
		$failure instanceof WP_Error
			&& 'db_error' === $failure->get_error_code()
			&& 500 === ( $failure_data['status'] ?? null ),
		$case_name . ' maps to the generic database failure'
	);
	phase2_library_assert(
		$failure instanceof WP_Error
			&& ! str_contains( $failure->get_error_message(), 'phase2-private-diagnostic' ),
		$case_name . ' does not expose service diagnostics'
	);
	phase2_library_assert_no_read_side_effects( $case_db, $case_name );
}

$invalid_identity_db      = phase2_library_configure_comment_read();
$invalid_identity_failure = Free_Library_Comment_Read_Service::read( 0 );
$invalid_identity_data    = $invalid_identity_failure instanceof WP_Error
	? $invalid_identity_failure->get_error_data()
	: array();
phase2_library_assert(
	$invalid_identity_failure instanceof WP_Error
		&& 'db_error' === $invalid_identity_failure->get_error_code()
		&& 500 === ( $invalid_identity_data['status'] ?? null )
		&& 0 === $invalid_identity_db->comment_query_count,
	'direct invalid service identity fails without issuing a comment query'
);

echo 'Phase 2 Free Library comment access tests passed (' . (int) $GLOBALS['phase2_library_passes'] . " assertions).\n";
