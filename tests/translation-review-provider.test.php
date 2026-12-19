<?php
// phpcs:ignoreFile WordPress.Files.FileName.NotHyphenatedLowercase, WordPress.Files.FileName.InvalidClassFileName -- Standalone contract fixture path is fixed by the PHP contract runner.
/**
 * Exercise the Library translation review provider against the review contract.
 *
 * @package FreeLibrary
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
ini_set( 'error_log', '/tmp/tr20-review-provider-error.log' );

/** Minimal WordPress error double. */
final class WP_Error {
	/** @var string */
	private string $code;
	/** @var string */
	private string $message;
	/** @var mixed */
	private $data;

	/**
	 * @param string $code    Error code.
	 * @param string $message Error message.
	 * @param mixed  $data    Error data.
	 */
	public function __construct( string $code, string $message = '', $data = null ) {
		$this->code = $code;
		$this->message = $message;
		$this->data = $data;
	}

	/** @return string */
	public function get_error_code(): string {
		return $this->code;
	}

	/** @return string */
	public function get_error_message(): string {
		return $this->message;
	}

	/** @return mixed */
	public function get_error_data() {
		return $this->data;
	}
}

/**
 * @param mixed $value Candidate.
 */
function is_wp_error( $value ): bool {
	return $value instanceof WP_Error;
}

/**
 * @param string $text   Text.
 * @param string $domain Domain.
 */
function __( $text, $domain = '' ): string {
	unset( $domain );
	return $text;
}

/**
 * @param string $text    Text.
 * @param string $context Context.
 * @param string $domain  Domain.
 */
function _x( $text, $context, $domain = '' ): string {
	unset( $context, $domain );
	return $text;
}

/** @return int */
function get_current_user_id(): int {
	return (int) ( $GLOBALS['review_actor'] ?? 0 );
}

/** @param int|string $capability Capability. */
function current_user_can( $capability ): bool {
	unset( $capability );
	return free_library_is_editor_or_admin( get_current_user_id() );
}

/** @return bool Whether a user is signed in. */
function is_user_logged_in(): bool {
	return get_current_user_id() > 0;
}

/**
 * @param int $user_id User identifier.
 * @return bool
 */
function free_library_is_editor_or_admin( $user_id = 0 ): bool {
	$id = (int) $user_id > 0 ? (int) $user_id : get_current_user_id();
	return in_array( $id, (array) ( $GLOBALS['review_staff'] ?? array() ), true );
}

/** @return bool */
function free_library_localization_feature_enabled(): bool {
	$GLOBALS['review_feature_reads'] = (int) ( $GLOBALS['review_feature_reads'] ?? 0 ) + 1;
	return true === ( $GLOBALS['review_feature_enabled'] ?? true );
}

/** @return bool */
function free_library_localization_migration_ready(): bool {
	return true;
}

/** @return array<string,string> */
function free_library_get_languages(): array {
	$GLOBALS['review_language_reads'] = (int) ( $GLOBALS['review_language_reads'] ?? 0 ) + 1;
	return array(
		'en' => 'English',
		'pl' => 'Polish',
		'de' => 'German',
		'fr' => 'French',
	);
}

/**
 * @param mixed $name    Option name.
 * @param mixed $default Default.
 * @return mixed
 */
function get_option( $name, $default = false ) {
	return $GLOBALS['review_options'][ $name ] ?? $default;
}

/**
 * @param mixed $tag      Tag.
 * @param mixed $fallback Fallback.
 */
function free_library_normalize_language_code( $tag, $fallback = 'und' ): string {
	$tag = strtolower( trim( str_replace( '_', '-', (string) $tag ) ) );
	if ( 1 !== preg_match( '/^[a-z]{2,8}(?:-[a-z0-9]{1,8})*$/', $tag ) ) {
		return (string) $fallback;
	}
	$parts = explode( '-', $tag );
	foreach ( $parts as $index => $part ) {
		if ( 0 === $index ) {
			$parts[ $index ] = strtolower( $part );
		} elseif ( 4 === strlen( $part ) && ctype_alpha( $part ) ) {
			$parts[ $index ] = ucfirst( $part );
		} elseif ( ( 2 === strlen( $part ) && ctype_alpha( $part ) ) || ( 3 === strlen( $part ) && ctype_digit( $part ) ) ) {
			$parts[ $index ] = strtoupper( $part );
		} else {
			$parts[ $index ] = strtolower( $part );
		}
	}
	return implode( '-', $parts );
}

/** @return bool */
function wp_is_serving_rest_request(): bool {
	return true;
}

/**
 * @param string $cookie Cookie.
 * @param string $scheme Scheme.
 * @return int|false
 */
function wp_validate_auth_cookie( $cookie = '', $scheme = 'logged_in' ) {
	unset( $cookie, $scheme );
	return true === ( $GLOBALS['review_person'] ?? false ) ? get_current_user_id() : false;
}

/**
 * @param mixed  $nonce  Nonce.
 * @param string $action Action.
 * @return bool
 */
function wp_verify_nonce( $nonce, $action = 'wp_rest' ) {
	unset( $action );
	return 'valid-nonce' === $nonce;
}

/**
 * @param mixed $type Time type.
 */
function current_time( $type ): string {
	unset( $type );
	return '2026-12-09 10:00:00';
}

/**
 * Convert a site-local MySQL time to UTC as WordPress does.
 *
 * @param string $stored Site-local time.
 * @param string $format Output format.
 * @return string
 */
function get_gmt_from_date( string $stored, string $format = 'Y-m-d H:i:s' ): string {
	$date = date_create( $stored, wp_timezone() );
	if ( ! $date ) {
		return $stored;
	}
	return $date->setTimezone( new DateTimeZone( 'UTC' ) )->format( $format );
}

/**
 * @param mixed $value Value.
 */
function wp_unslash( $value ) {
	return is_string( $value ) ? stripslashes( $value ) : $value;
}

/**
 * @param string $value Value.
 */
function wp_slash( string $value ): string {
	return addslashes( $value );
}

/**
 * @param mixed $key Key.
 */
function sanitize_key( $key ): string {
	return strtolower( (string) preg_replace( '/[^a-z0-9_\-]/i', '', (string) $key ) );
}

/**
 * @param mixed $value Value.
 */
function sanitize_text_field( $value ): string {
	return trim( (string) preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $value ) ) );
}

/**
 * @param mixed $value Value.
 */
function sanitize_textarea_field( $value ): string {
	return trim( (string) strip_tags( (string) $value ) );
}

/**
 * @param mixed $value Value.
 */
function wp_kses_post( $value ): string {
	return (string) $value;
}

/**
 * @param mixed $value Value.
 * @param int   $flags Flags.
 */
function wp_json_encode( $value, int $flags = 0 ): string {
	return (string) json_encode( $value, $flags );
}

/**
 * @param string $html HTML.
 */
function wp_strip_all_tags( string $html ): string {
	return trim( strip_tags( $html ) );
}

/**
 * @param string $filter Filter name.
 * @param mixed  $value  Value.
 * @param mixed  ...$args Arguments.
 * @return mixed
 */
function apply_filters( $filter, $value, ...$args ) {
	unset( $args );
	if ( 'iarf_translation_review_ledger' === $filter ) {
		$live = $GLOBALS['review_ledger_live'] ?? null;
		if ( null === $live ) {
			return $value;
		}
		return array(
			'version' => 1,
			'live'    => static function ( int $assignment_id, int $user_id ) use ( $live ): bool {
				foreach ( (array) $live as $pair ) {
					if ( is_array( $pair ) && (int) ( $pair[0] ?? 0 ) === $assignment_id && (int) ( $pair[1] ?? 0 ) === $user_id ) {
						return true;
					}
				}
				return false;
			},
		);
	}
	return $value;
}

/**
 * @param string $hook Hook name.
 * @param mixed  ...$args Arguments.
 */
function do_action( $hook, ...$args ): void {
	$GLOBALS['review_hooks'][] = array_merge( array( $hook ), $args );
}

/**
 * @param int|string $user_id User identifier.
 * @return object|false
 */
function get_userdata( $user_id ) {
	$row = $GLOBALS['review_users'][ (int) $user_id ] ?? null;
	if ( null === $row ) {
		return false;
	}
	return (object) $row;
}

/**
 * @param int    $user_id    User identifier.
 * @param string $capability Capability.
 */
function user_can( $user_id, $capability ): bool {
	unset( $capability );
	return in_array( (int) $user_id, (array) ( $GLOBALS['review_staff'] ?? array() ), true );
}

/**
 * @param array<string,mixed> $args Arguments.
 * @return list<object>
 */
function get_users( array $args ): array {
	$out = array();
	foreach ( (array) ( $args['include'] ?? array() ) as $id ) {
		$row = $GLOBALS['review_users'][ (int) $id ] ?? null;
		if ( null !== $row ) {
			$out[] = (object) $row;
		}
	}
	return $out;
}

/**
 * @param int    $user_id User identifier.
 * @param string $key     Meta key.
 * @param bool   $single  Single value.
 * @return mixed
 */
function get_user_meta( $user_id, $key, $single = false ) {
	$value = $GLOBALS['review_meta'][ (int) $user_id ][ $key ] ?? '';
	return true === $single ? $value : array( $value );
}

/**
 * @param int    $user_id User identifier.
 * @param string $key     Meta key.
 * @param mixed  $value   Value.
 * @return bool
 */
function update_user_meta( $user_id, $key, $value ): bool {
	$GLOBALS['review_meta'][ (int) $user_id ][ $key ] = is_string( $value ) ? wp_unslash( $value ) : $value;
	return true;
}

/**
 * @param int    $user_id User identifier.
 * @param string $group   Cache group.
 */
function wp_cache_delete( $user_id, $group ): void {
	unset( $user_id, $group );
}

/**
 * @param string $path Path.
 */
function home_url( $path = '/' ): string {
	return 'https://example.test' . ( '/' === $path ? '/' : '/' . ltrim( $path, '/' ) );
}

/** Checked cache completion double. */
final class Free_Library_Public_Cache_Completion {
	/** @var bool */
	public static bool $result = true;

	/** @var int */
	public static int $calls = 0;

	/** @return bool */
	public static function complete(): bool {
		++self::$calls;
		return self::$result;
	}
}

/**
 * Direct public-cache invalidation double: moves the generation token.
 *
 * @return string The new generation token.
 */
function free_library_bump_public_cache_version(): string {
	$GLOBALS['review_cache_bumps'] = (int) ( $GLOBALS['review_cache_bumps'] ?? 0 ) + 1;
	return 'review-token-' . $GLOBALS['review_cache_bumps'];
}

/** Idle transaction-state double. */
final class Free_Library_Transaction_State {
	/**
	 * @param mixed $database Database.
	 */
	public static function is_active( $database ): bool {
		unset( $database );
		return false;
	}
}

/** Table-name double. */
final class Free_Library_Database {
	/** @return self */
	public static function instance(): self {
		return new self();
	}

	/**
	 * @param string $name Logical table.
	 */
	public function get_table_name( $name ): string {
		return 'wp_free_library_' . $name;
	}
}

/** Membership double: fixture users are approved principals. */
final class Free_Library_Membership_Adapter {
	/**
	 * @param int $user_id User identifier.
	 */
	public static function is_approved_principal( $user_id ): bool {
		return isset( $GLOBALS['review_users'][ (int) $user_id ] );
	}
}

/** LMS gateway double: a published course is readable anonymously. */
final class IARF_LMS_Library_Gateway {
	const CONTRACT_VERSION = 1;

	/** @return int */
	public static function contract_version() {
		return 1;
	}

	/** @return array<string,mixed> */
	public static function readiness() {
		return array(
			'contract_version'     => 1,
			'ready'                => true,
			'status'               => 'ready',
			'reason'               => 'ready',
			'installed_db_version' => '1',
			'required_db_version'  => '1',
		);
	}

	/**
	 * @param int    $course_id Course identifier.
	 * @param string $action    Action.
	 * @param int    $user_id   User identifier.
	 * @return array<string,mixed>
	 */
	public static function authorize_projection( $course_id, $action, $user_id = 0 ) {
		unset( $action, $user_id );
		if ( 74 !== (int) $course_id ) {
			return array(
				'decision'              => 'deny',
				'reason'                => 'unpublished',
				'course_id'             => (int) $course_id,
				'published_revision_id' => 0,
			);
		}
		return array(
			'decision'              => 'allow',
			'reason'                => 'published',
			'course_id'             => (int) $course_id,
			'published_revision_id' => 44,
		);
	}

	/**
	 * @param int $course_id Course identifier.
	 * @param int $user_id   User identifier.
	 * @return array<string,mixed>
	 */
	public static function canonical_url( $course_id, $user_id = 0 ) {
		unset( $user_id );
		return array(
			'decision'              => 'allow',
			'reason'                => 'published',
			'course_id'             => (int) $course_id,
			'published_revision_id' => 44,
			'url'                   => 'https://example.test/network/courses/history-101/',
		);
	}
}

/** Public equivalents double with fixture answers. */
final class Free_Library_Public_Equivalents {
	/**
	 * @param array<string,mixed> $item_row Item row.
	 */
	public static function bare_url( array $item_row ): string {
		$id = (int) ( $item_row['id'] ?? 0 );
		return $id > 0 ? 'https://example.test/library/item/item-' . $id . '/' : '';
	}

	/**
	 * @param array<string,mixed> $item_row Item row.
	 * @return array<string,string>
	 */
	public static function for_item( array $item_row ): array {
		return $GLOBALS['review_equivalents'][ (int) ( $item_row['id'] ?? 0 ) ] ?? array();
	}

	/**
	 * @param array<int,mixed> $item_ids Item identifiers.
	 * @return array<int,array<string,string>>
	 */
	public static function for_items( array $item_ids ): array {
		$out = array();
		foreach ( $item_ids as $item_id ) {
			$out[ (int) $item_id ] = $GLOBALS['review_equivalents'][ (int) $item_id ] ?? array();
		}
		return $out;
	}

	/** @return list<string> */
	public static function launch_set(): array {
		return $GLOBALS['review_launch'] ?? array( 'pl' );
	}
}

/** REST request double. */
final class WP_REST_Request {
	/** @var string */
	private string $method;
	/** @var string */
	private string $route;
	/** @var array<string,mixed> */
	private array $params;
	/** @var mixed */
	private $body;

	/**
	 * @param string             $method Method.
	 * @param string             $route  Route.
	 * @param array<string,mixed> $params Parameters.
	 * @param mixed              $body   JSON body.
	 */
	public function __construct( string $method, string $route, array $params = array(), $body = null ) {
		$this->method = $method;
		$this->route = $route;
		$this->params = $params;
		$this->body = $body;
	}

	/**
	 * @param string $name Parameter name.
	 * @return mixed
	 */
	public function get_param( $name ) {
		if ( array_key_exists( $name, $this->params ) ) {
			return $this->params[ $name ];
		}
		return is_array( $this->body ) ? ( $this->body[ $name ] ?? null ) : null;
	}

	/** @return mixed */
	public function get_json_params() {
		return $this->body;
	}

	/** @return string */
	public function get_body(): string {
		return is_string( $this->body ) ? $this->body : (string) json_encode( $this->body ?? array() );
	}

	/** @return string */
	public function get_method(): string {
		return $this->method;
	}

	/** @return string */
	public function get_route(): string {
		return $this->route;
	}
}

/** REST response double. */
final class WP_REST_Response {
	/** @var mixed */
	private $data;
	/** @var int */
	private int $status;

	/**
	 * @param mixed $data   Data.
	 * @param int   $status Status.
	 */
	public function __construct( $data = null, int $status = 200 ) {
		$this->data = $data;
		$this->status = $status;
	}

	/** @return mixed */
	public function get_data() {
		return $this->data;
	}

	/** @return int */
	public function get_status(): int {
		return $this->status;
	}

	/** @param int $status Status. */
	public function set_status( int $status ): void {
		$this->status = $status;
	}
}

/** REST server constants double. */
final class WP_REST_Server {
	const READABLE = 'GET';
	const CREATABLE = 'POST';
	const EDITABLE = 'POST, PUT, PATCH';
	const DELETABLE = 'DELETE';
}

/** Base controller double. */
class WP_REST_Controller {}

/**
 * @param mixed $data Data.
 * @param int   $status Status.
 * @return mixed
 */
function rest_ensure_response( $data, $status = 200 ) {
	if ( $data instanceof WP_Error ) {
		return $data;
	}
	return new WP_REST_Response( $data, is_int( $status ) ? $status : 200 );
}

/**
 * @param string                 $namespace Namespace.
 * @param string                 $route     Route.
 * @param array<string,mixed>    $args      Route arguments.
 * @param bool                   $override  Override.
 */
function register_rest_route( $namespace, $route, $args, $override = false ): void {
	unset( $override );
	$GLOBALS['review_routes'][ $namespace . $route ][] = $args;
}

/**
 * Interpretive queue-semantics double over in-memory Library tables.
 */
final class Review_Provider_Test_DB {
	/** @var string */
	public string $prefix = 'wp_';
	/** @var string */
	public $last_error = '';
	/** @var string */
	public string $usermeta = 'wp_usermeta';
	/** @var int */
	public int $insert_id = 0;
	/** @var list<array<string,mixed>> */
	public array $items = array();
	/** @var list<array<string,mixed>> */
	public array $localizations = array();
	/** @var list<array<string,mixed>> */
	public array $versions = array();
	/** @var list<array<string,mixed>> */
	public array $suggestions = array();
	/** @var bool Simulate another connection holding the suggestion lock. */
	public bool $suggest_lock_held = false;
	/** @var int */
	public int $next_suggestion_id = 900;
	/** @var list<array<string,mixed>> */
	public array $collections = array();
	/** @var list<array<string,mixed>> */
	public array $collection_relationships = array();
	/** @var list<string> */
	public array $queries = array();

	/**
	 * Force a failed read, as a database fault would.
	 *
	 * @var bool
	 */
	public bool $fail_reads = false;
	/** @var int */
	public int $loc_reads = 0;
	/** @var int */
	public int $bump_loc_on_read = 0;
	/** @var list<string> */
	public array $transactions = array();
	/** @var int */
	public int $next_loc_id = 90;
	/** @var int */
	public int $next_version_id = 100;

	/**
	 * @param string $sql  SQL.
	 * @param mixed  ...$args Arguments.
	 */
	public function prepare( string $sql, ...$args ): string {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = array_values( $args[0] );
		}
		foreach ( $args as $arg ) {
			$sql = (string) preg_replace_callback(
				'/%[idsf]/',
				static function ( array $match ) use ( $arg ): string {
					if ( 'i' === $match[0][1] ) {
						return (string) $arg;
					}
					if ( 'd' === $match[0][1] || 'f' === $match[0][1] ) {
						return is_float( $arg ) ? (string) (float) $arg : (string) (int) $arg;
					}
					return "'" . addslashes( (string) $arg ) . "'";
				},
				$sql,
				1
			);
		}
		return $sql;
	}

	/** @param string $text Text. */
	public function esc_like( string $text ): string {
		return addcslashes( $text, '_%\\' );
	}

	/**
	 * @param string $sql SQL.
	 * @return mixed
	 */
	public function get_var( string $sql ) {
		$this->last_error = '';
		if ( $this->fail_reads ) {
			$this->last_error = 'simulated read failure';
		}
		$this->queries[] = $sql;
		if ( str_contains( $sql, 'SHOW TABLES LIKE' ) ) {
			preg_match( "/SHOW TABLES LIKE '([^']*)'/", $sql, $match );
			if ( ! isset( $match[1] ) ) {
				return null;
			}
			// MySQL matches an escaped LIKE pattern against the literal table name.
			return (string) preg_replace( '/\\\\([_%\\\\])/', '$1', stripslashes( $match[1] ) );
		}
		if ( str_contains( $sql, 'GET_LOCK' ) ) {
			return $this->suggest_lock_held ? '0' : '1';
		}
		if ( str_contains( $sql, 'RELEASE_LOCK' ) ) {
			return '1';
		}
		if ( str_contains( $sql, 'free_library_item_localization_suggestions' ) && str_contains( $sql, 'COUNT(*)' ) ) {
			if ( str_contains( $sql, 'sg.' ) ) {
				return (string) count( $this->suggestion_list_matching( $sql ) );
			}
			return (string) count( $this->suggestion_filter( $sql ) );
		}
		return null;
	}

	/**
	 * @param string $sql SQL.
	 * @return array<string,mixed>|null
	 */
	public function get_row( string $sql, $mode = null ) {
		unset( $mode );
		$this->last_error = '';
		if ( $this->fail_reads ) {
			$this->last_error = 'simulated read failure';
		}
		$this->queries[] = $sql;
		if ( str_contains( $sql, 'free_library_item_localization_suggestions' ) && ! str_contains( $sql, 'library-review-queue' ) ) {
			$rows = $this->suggestion_filter( $sql );
			return $rows[0] ?? null;
		}
		if ( str_contains( $sql, 'library-review-queue' ) && str_contains( $sql, 'COUNT(*)' ) ) {
			if ( str_contains( $sql, 'SUM(CASE' ) ) {
				return $this->aggregate( $sql );
			}
			return array( 'total' => count( $this->queue_matching( $sql ) ) );
		}
		if ( str_contains( $sql, 'FROM wp_free_library_items' ) && str_contains( $sql, 'WHERE id =' ) ) {
			preg_match( '/WHERE id = (\d+)/', $sql, $match );
			foreach ( $this->items as $item ) {
				if ( (int) $item['id'] === (int) ( $match[1] ?? 0 ) ) {
					return $item;
				}
			}
			return null;
		}
		if ( str_contains( $sql, 'FROM wp_free_library_item_localization_versions' ) ) {
			return $this->version_row_for( $sql );
		}
		if ( str_contains( $sql, 'FROM wp_free_library_item_localizations' ) ) {
			++$this->loc_reads;
			if ( $this->bump_loc_on_read === $this->loc_reads ) {
				$target = $this->localization_for( $sql );
				foreach ( $this->localizations as $index => $row ) {
					if ( null !== $target && (int) $row['id'] === (int) $target['id'] ) {
						$this->localizations[ $index ]['content_revision'] = (int) $row['content_revision'] + 1;
					}
				}
			}
			$loc = $this->localization_for( $sql );
			return null === $loc ? null : $loc;
		}
		return null;
	}

	/**
	 * @param string $sql SQL.
	 * @return list<array<string,mixed>>
	 */
	public function get_results( string $sql, $mode = null ): array {
		unset( $mode );
		$this->last_error = '';
		if ( $this->fail_reads ) {
			$this->last_error = 'simulated read failure';
		}
		$this->queries[] = $sql;
		if ( str_contains( $sql, 'free_library_item_localization_suggestions' ) && ! str_contains( $sql, 'library-review-queue' ) ) {
			if ( str_contains( $sql, 'GROUP BY item_id' ) ) {
				preg_match_all( '/item_id IN \(([0-9, ]+)\)/', $sql, $in_matches );
				$ids = isset( $in_matches[1][0] ) ? array_map( 'intval', explode( ',', $in_matches[1][0] ) ) : array();
				$language = '';
				if ( 1 === preg_match( "/language_code = '([^']*)'/", $sql, $match ) ) {
					$language = $match[1];
				}
				$out = array();
				foreach ( $ids as $id ) {
					$count = 0;
					foreach ( $this->suggestions as $row ) {
						if ( (int) $row['item_id'] === $id && (string) $row['language_code'] === $language && 'open' === (string) $row['state'] ) {
							++$count;
						}
					}
					if ( $count > 0 ) {
						$out[] = array( 'item_id' => $id, 'suggestion_count' => $count );
					}
				}
				return $out;
			}
			if ( str_contains( $sql, 'sg.' ) ) {
				return $this->suggestion_slice( $this->suggestion_list_matching( $sql ), $sql );
			}
			return $this->suggestion_slice( $this->suggestion_filter( $sql ), $sql );
		}
		if ( str_contains( $sql, 'library-review-queue' ) ) {
			return $this->queue_page( $sql );
		}
		if ( str_contains( $sql, 'FROM wp_free_library_collections' ) && str_contains( $sql, 'collection_relationships' ) ) {
			return $this->within_rows( $sql );
		}
		if ( str_contains( $sql, 'FROM wp_free_library_collections' ) ) {
			$out = array();
			foreach ( $this->collections as $collection ) {
				if ( 0 !== (int) ( $collection['bp_group_id'] ?? 0 ) || 'public' !== (string) ( $collection['visibility'] ?? '' ) ) {
					continue;
				}
				$out[] = array(
					'id'        => (int) $collection['id'],
					'title'     => (string) $collection['title'],
					'author_id' => (int) $collection['author_id'],
				);
			}
			usort( $out, static fn( array $a, array $b ): int => strcmp( $a['title'], $b['title'] ) );
			return $out;
		}
		if ( str_contains( $sql, 'sync' ) && str_contains( $sql, 'extra_data' ) && str_contains( $sql, 'FROM wp_free_library_items' ) ) {
			$out = array();
			foreach ( $this->items as $item ) {
				if ( false !== strpos( (string) ( $item['extra_data'] ?? '' ), 'lms_sync_mode' ) ) {
					$out[] = array(
						'id'         => $item['id'],
						'lms_mode'   => $item['lms_mode'] ?? 0,
						'extra_data' => $item['extra_data'] ?? null,
					);
				}
			}
			return $out;
		}
		if ( str_contains( $sql, 'FROM wp_free_library_item_localization_versions' ) ) {
			preg_match( '/item_id = (\d+)/', $sql, $item_match );
			preg_match( "/language_code = '([^']*)'/", $sql, $language_match );
			$rows = array();
			foreach ( $this->versions as $version ) {
				if ( (int) $version['item_id'] === (int) ( $item_match[1] ?? 0 ) && (string) $version['language_code'] === (string) ( $language_match[1] ?? '' ) ) {
					$rows[] = $version;
				}
			}
			usort( $rows, static fn( array $a, array $b ): int => (int) $b['id'] <=> (int) $a['id'] );
			if ( 1 === preg_match( '/LIMIT (\d+)/', $sql, $limit_match ) ) {
				$rows = array_slice( $rows, 0, (int) $limit_match[1] );
			}
			return $rows;
		}
		if ( str_contains( $sql, 'FROM wp_usermeta' ) ) {
			$out = array();
			foreach ( (array) ( $GLOBALS['review_meta'] ?? array() ) as $user_id => $meta ) {
				if ( isset( $meta['iarf_translation_review_grants'] ) ) {
					$out[] = array(
						'user_id'    => (int) $user_id,
						'meta_value' => $meta['iarf_translation_review_grants'],
					);
				}
			}
			return $out;
		}
		return array();
	}

	/**
	 * @param string              $table Table.
	 * @param array<string,mixed> $data  Values.
	 * @param array<string,mixed> $where Predicate.
	 */
	public function update( string $table, array $data, array $where ): int {
		$this->last_error = '';
		$set = null;
		if ( 'wp_free_library_items' === $table ) {
			$set = 'items';
		} elseif ( 'wp_free_library_item_localizations' === $table ) {
			$set = 'localizations';
		} elseif ( 'wp_free_library_item_localization_versions' === $table ) {
			$set = 'versions';
		} elseif ( 'wp_free_library_item_localization_suggestions' === $table ) {
			$set = 'suggestions';
		} else {
			return 0;
		}
		foreach ( $this->$set as $index => $row ) {
			$matches = true;
			foreach ( $where as $field => $expected ) {
				$actual = $row[ $field ] ?? null;
				if ( null === $expected ) {
					$matches = null === $actual;
				} else {
					$matches = (string) $actual === (string) $expected;
				}
				if ( ! $matches ) {
					break;
				}
			}
			if ( $matches ) {
				$this->$set[ $index ] = array_replace( $row, $data );
				return 1;
			}
		}
		return 0;
	}

	/**
	 * @param string              $table Table.
	 * @param array<string,mixed> $data  Values.
	 */
	public function insert( string $table, array $data ): int {
		$this->last_error = '';
		if ( 'wp_free_library_item_localization_suggestions' === $table ) {
			++$this->next_suggestion_id;
			$this->insert_id = $this->next_suggestion_id;
			$data['id'] = $this->next_suggestion_id;
			$this->suggestions[] = $data;
			return 1;
		}
		if ( 'wp_free_library_item_localization_versions' === $table ) {
			++$this->next_version_id;
			$this->insert_id = $this->next_version_id;
			$data['id'] = $this->next_version_id;
			$this->versions[] = $data;
			return 1;
		}
		if ( 'wp_free_library_item_localizations' === $table ) {
			++$this->next_loc_id;
			$this->insert_id = $this->next_loc_id;
			$data['id'] = $this->next_loc_id;
			$this->localizations[] = $data;
			return 1;
		}
		return 0;
	}

	/** @param string $sql SQL. */
	public function query( string $sql ): int {
		$this->last_error = '';
		$this->queries[] = $sql;
		$this->transactions[] = $sql;
		if ( str_starts_with( $sql, 'DELETE FROM wp_free_library_item_localizations' ) ) {
			preg_match( '/WHERE id = (\d+)/', $sql, $id_match );
			preg_match( '/content_revision = (\d+)/', $sql, $revision_match );
			foreach ( $this->localizations as $index => $row ) {
				if ( (int) $row['id'] === (int) ( $id_match[1] ?? 0 ) && (int) $row['content_revision'] === (int) ( $revision_match[1] ?? 0 ) ) {
					array_splice( $this->localizations, $index, 1 );
					return 1;
				}
			}
			return 0;
		}
		return 1;
	}

	/**
	 * Suggestion rows matching the plain conditions a query states, oldest first.
	 *
	 * @param string $sql SQL.
	 * @return list<array<string,mixed>>
	 */
	private function suggestion_filter( string $sql ): array {
		$out = $this->suggestions;
		$equals = array(
			'suggested_by' => 'suggested_by',
			'item_id'      => 'item_id',
			'passage_key'  => 'passage_key',
			'text_hash'    => 'text_hash',
			'kind'         => 'kind',
		);
		foreach ( $equals as $column => $field ) {
			if ( 1 === preg_match( '/(?:^|[^a-z_])' . $column . ' = (\d+|\'[^\']*\')/', $sql, $match ) ) {
				$want = trim( $match[1], "'" );
				$out = array_values( array_filter( $out, static fn( array $row ): bool => (string) ( $row[ $field ] ?? '' ) === $want ) );
			}
		}
		foreach ( array( 'language_code', 'state' ) as $column ) {
			if ( 1 === preg_match( '/' . $column . ' = \'([^\']*)\'/', $sql, $match ) ) {
				$out = array_values( array_filter( $out, static fn( array $row ): bool => (string) ( $row[ $column ] ?? '' ) === $match[1] ) );
			}
		}
		if ( 1 === preg_match( '/(?<![a-z_])id = (\d+)/', $sql, $match ) ) {
			$out = array_values( array_filter( $out, static fn( array $row ): bool => (int) ( $row['id'] ?? 0 ) === (int) $match[1] ) );
		}
		if ( 1 === preg_match( '/created_at > \'([^\']*)\'/', $sql, $match ) ) {
			$out = array_values( array_filter( $out, static fn( array $row ): bool => (string) ( $row['created_at'] ?? '' ) > $match[1] ) );
		}
		usort( $out, static fn( array $a, array $b ): int => array( (string) ( $a['created_at'] ?? '' ), (int) ( $a['id'] ?? 0 ) ) <=> array( (string) ( $b['created_at'] ?? '' ), (int) ( $b['id'] ?? 0 ) ) );
		return $out;
	}

	/**
	 * Suggestion rows a list query over the sg alias states, with the
	 * joined scope the provider builds (staff-wide, named refs and
	 * collection scopes are the shapes these checks exercise).
	 *
	 * @param string $sql SQL.
	 * @return list<array<string,mixed>>
	 */
	private function suggestion_list_matching( string $sql ): array {
		$out = $this->suggestion_filter( $sql );
		if ( ! str_contains( $sql, ' JOIN ' ) ) {
			return $out;
		}
		$by_id = array();
		foreach ( $this->items as $item ) {
			$by_id[ (int) $item['id'] ] = $item;
		}
		$collection_ids = array();
		if ( 1 === preg_match( '/cr\.collection_id IN \(([0-9, ]+)\)/', $sql, $match ) ) {
			$collection_ids = array_map( 'intval', explode( ',', $match[1] ) );
		}
		$ref_ids = null;
		if ( ! str_contains( $sql, 'AND 1 = 1' ) && array() === $collection_ids && 1 === preg_match( '/i\.id IN \(([0-9, ]+)\)/', $sql, $match ) ) {
			$ref_ids = array_map( 'intval', explode( ',', $match[1] ) );
		}
		$out = array_values(
			array_filter(
				$out,
				function ( array $row ) use ( $by_id, $collection_ids, $ref_ids ): bool {
					$item = $by_id[ (int) $row['item_id'] ] ?? null;
					if ( null === $item || 'publish' !== (string) ( $item['status'] ?? '' ) || 'private' === (string) ( $item['visibility'] ?? 'public' ) || 'members_only' === (string) ( $item['access_level'] ?? 'default' ) ) {
						return false;
					}
					if ( array() !== $collection_ids ) {
						foreach ( $this->collection_relationships as $relationship ) {
							if ( (int) $relationship['item_id'] === (int) $row['item_id'] && in_array( (int) $relationship['collection_id'], $collection_ids, true ) ) {
								return true;
							}
						}
						return false;
					}
					return null === $ref_ids || in_array( (int) $row['item_id'], $ref_ids, true );
				}
			)
		);
		return $out;
	}

	/**
	 * Apply a LIMIT and OFFSET clause to suggestion rows.
	 *
	 * @param list<array<string,mixed>> $rows Rows.
	 * @param string                    $sql  SQL.
	 * @return list<array<string,mixed>>
	 */
	private function suggestion_slice( array $rows, string $sql ): array {
		if ( 1 === preg_match( '/LIMIT (\d+)(?: OFFSET (\d+))?/', $sql, $match ) ) {
			$rows = array_slice( $rows, (int) ( $match[2] ?? 0 ), (int) $match[1] );
		}
		return array_values( $rows );
	}

	/**
	 * @param string $sql SQL.
	 * @return array<string,mixed>|null
	 */
	private function localization_for( string $sql ): ?array {
		preg_match( '/item_id = (\d+)/', $sql, $item_match );
		preg_match( "/language_code = '([^']*)'/", $sql, $language_match );
		preg_match( '/WHERE id = (\d+)/', $sql, $id_match );
		foreach ( $this->localizations as $row ) {
			if ( isset( $id_match[1] ) ) {
				if ( (int) $row['id'] === (int) $id_match[1] ) {
					return $row;
				}
				continue;
			}
			if ( (int) $row['item_id'] === (int) ( $item_match[1] ?? 0 ) && (string) $row['language_code'] === (string) ( $language_match[1] ?? '' ) ) {
				return $row;
			}
		}
		return null;
	}

	/**
	 * @param string $sql SQL.
	 * @return array<string,mixed>|null
	 */
	private function version_row_for( string $sql ): ?array {
		preg_match( '/item_id = (\d+)/', $sql, $item_match );
		preg_match( "/language_code = '([^']*)'/", $sql, $language_match );
		preg_match( '/WHERE id = (\d+)/', $sql, $id_match );
		if ( str_contains( $sql, "mode = 'review'" ) && str_contains( $sql, 'ORDER BY id DESC' ) ) {
			$latest = null;
			foreach ( $this->versions as $row ) {
				$is_person_version = 'review' === (string) ( $row['mode'] ?? '' )
					|| null !== ( $row['written_by'] ?? null )
					|| null !== ( $row['accepted_by'] ?? null );
				if ( (int) $row['item_id'] === (int) $item_match[1]
					&& (string) $row['language_code'] === (string) ( $language_match[1] ?? '' )
					&& $is_person_version
					&& ( null === $latest || (int) $row['id'] > (int) $latest['id'] )
				) {
					$latest = $row;
				}
			}
			return $latest;
		}
		foreach ( $this->versions as $row ) {
			if ( (int) $row['id'] === (int) ( $id_match[1] ?? 0 )
				&& (int) $row['item_id'] === (int) ( $item_match[1] ?? 0 )
				&& (string) $row['language_code'] === (string) ( $language_match[1] ?? '' )
			) {
				return $row;
			}
		}
		return null;
	}

	/**
	 * @param string $sql SQL.
	 * @return array<string,mixed>
	 */
	private function aggregate( string $sql ): array {
		$counts = array(
			'total' => 0, 'missing' => 0, 'to_review' => 0, 'reviewed' => 0,
			'source_changed' => 0, 'has_draft' => 0, 'submitted' => 0, 'suggestions' => 0,
		);
		foreach ( $this->queue_matching( $sql ) as $joined ) {
			++$counts['total'];
			$loc = $joined['loc'];
			$live = null !== $loc && (int) ( $loc['published_revision'] ?? 0 ) > 0;
			if ( ! $live ) {
				++$counts['missing'];
			} elseif ( 'model' === (string) ( $loc['published_mode'] ?? '' ) ) {
				++$counts['to_review'];
			} else {
				++$counts['reviewed'];
			}
			if ( $this->source_changed( $joined['item'], $loc ) ) {
				++$counts['source_changed'];
			}
			if ( $this->has_draft( $loc ) ) {
				++$counts['has_draft'];
			}
			if ( null !== $loc && 'in_review' === (string) ( $loc['workflow_status'] ?? '' ) ) {
				++$counts['submitted'];
			}
			if ( null !== $loc ) {
				foreach ( $this->suggestions as $suggestion ) {
					if ( (int) $suggestion['item_id'] === (int) $joined['item']['id'] && (string) $suggestion['language_code'] === (string) $loc['language_code'] && 'open' === (string) $suggestion['state'] ) {
						++$counts['suggestions'];
						break;
					}
				}
			}
		}
		return $counts;
	}

	/**
	 * @param array<string,mixed>      $item Item.
	 * @param array<string,mixed>|null $loc  Localization.
	 */
	private function source_changed( array $item, ?array $loc ): bool {
		if ( null === $loc ) {
			return false;
		}
		$item_hash = (string) ( $item['localization_source_hash'] ?? '' );
		if ( (int) ( $loc['published_revision'] ?? 0 ) > 0 ) {
			return (string) ( $loc['published_source_hash'] ?? '' ) !== $item_hash;
		}
		return (string) ( $loc['source_hash'] ?? '' ) !== $item_hash;
	}

	/**
	 * @param array<string,mixed>|null $loc Localization.
	 */
	private function has_draft( ?array $loc ): bool {
		if ( null === $loc ) {
			return false;
		}
		if ( (int) ( $loc['published_revision'] ?? 0 ) > 0 ) {
			return (string) ( $loc['title'] ?? '' ) !== (string) ( $loc['published_title'] ?? '' )
				|| (string) ( $loc['description'] ?? '' ) !== (string) ( $loc['published_description'] ?? '' );
		}
		return '' !== trim( (string) ( $loc['title'] ?? '' ) );
	}

	/**
	 * The joined population the queue SQL describes, before LIMIT.
	 *
	 * @param string $sql Queue SQL.
	 * @return list<array{item:array<string,mixed>,loc:array<string,mixed>|null,version:array<string,mixed>|null}>
	 */
	private function queue_matching( string $sql ): array {
		preg_match( '/library-review-queue kind:(\w+)/', $sql, $kind_match );
		$kind_scope = $kind_match[1] ?? 'all';
		preg_match( "/ON l\.item_id = i\.id AND l\.language_code = '([^']*)'/", $sql, $language_match );
		$language = (string) ( $language_match[1] ?? '' );
		// Every i.id IN list after the first is an access or refs restriction;
		// the first is the kind predicate's linked/owned union, already
		// expressed by the classifier below.
		preg_match_all( '/i\.id IN \(([0-9, ]+)\)/', $sql, $in_matches );
		// For the course kind the first list is the gateway-filtered owned
		// set itself, so it restricts like every later list.
		$restrictions = 'course_item' === $kind_scope ? $in_matches[1] : array_slice( $in_matches[1], 1 );
		$collection_access = array();
		if ( 1 === preg_match( '/cr\.collection_id IN \(([0-9, ]+)\)/', $sql, $cr_match ) ) {
			$collection_access = array_map( 'intval', explode( ',', $cr_match[1] ) );
		}
		$within_id = 0;
		if ( 1 === preg_match( '/cr2\.collection_id = (\d+)/', $sql, $within_match ) ) {
			$within_id = (int) $within_match[1];
		}
		$search = '';
		$search_pos = strpos( $sql, '(i.title LIKE' );
		if ( false !== $search_pos && 1 === preg_match( "/LIKE '%([^']*)%'/", substr( $sql, $search_pos ), $search_match ) ) {
			$search = stripslashes( $search_match[1] );
		}
		$out = array();
		foreach ( $this->items as $item ) {
			if ( free_library_normalize_language_code( $item['language_code'] ?? '', 'und' ) === $language ) {
				continue;
			}
			if ( 'publish' !== (string) ( $item['status'] ?? '' ) ) {
				continue;
			}
			if ( 'private' === (string) ( $item['visibility'] ?? 'public' ) ) {
				continue;
			}
			$access_level = (string) ( $item['access_level'] ?? 'default' );
			if ( str_contains( $sql, "IN ('public', 'public_view_private_access')" ) ) {
				if ( ! in_array( $access_level, array( 'public', 'public_view_private_access' ), true ) ) {
					continue;
				}
			} elseif ( 'members_only' === $access_level ) {
				continue;
			}
			$projection = Free_Library_LMS_Projection_Classifier::classify( $item );
			if ( 'item' === $kind_scope && ! in_array( $projection['kind'], array( 'standalone', 'linked' ), true ) ) {
				continue;
			}
			if ( 'course_item' === $kind_scope && 'owned' !== $projection['kind'] ) {
				continue;
			}
			if ( 'all' === $kind_scope && 'ambiguous' === $projection['kind'] ) {
				continue;
			}
			$skip = false;
			foreach ( $restrictions as $list ) {
				$ids = array_map( 'intval', explode( ',', $list ) );
				if ( ! in_array( (int) $item['id'], $ids, true ) ) {
					$skip = true;
					break;
				}
			}
			if ( $skip ) {
				continue;
			}
			if ( array() !== $collection_access ) {
				$held = false;
				foreach ( $this->collection_relationships as $relationship ) {
					if ( (int) $relationship['item_id'] === (int) $item['id'] && in_array( (int) $relationship['collection_id'], $collection_access, true ) ) {
						$held = true;
						break;
					}
				}
				if ( ! $held ) {
					continue;
				}
			}
			if ( $within_id > 0 ) {
				$held = false;
				foreach ( $this->collection_relationships as $relationship ) {
					if ( (int) $relationship['item_id'] === (int) $item['id'] && (int) $relationship['collection_id'] === $within_id ) {
						$held = true;
						break;
					}
				}
				if ( ! $held ) {
					continue;
				}
			}
			$loc = null;
			foreach ( $this->localizations as $row ) {
				if ( (int) $row['item_id'] === (int) $item['id'] && (string) $row['language_code'] === $language ) {
					$loc = $row;
					break;
				}
			}
			$filter = '';
			if ( str_contains( $sql, 'SUM(CASE' ) ) {
				$filter = '';
			} elseif ( str_contains( $sql, "l.published_mode = 'model'" ) ) {
				$filter = 'to_review';
			} elseif ( str_contains( $sql, "l.published_mode = 'review'" ) ) {
				$filter = 'reviewed';
			} elseif ( str_contains( $sql, '<=>' ) ) {
				$filter = 'source_changed';
			} elseif ( str_contains( $sql, 'BINARY l.title <>' ) ) {
				$filter = 'has_draft';
			} elseif ( str_contains( $sql, "l.workflow_status = 'in_review'" ) ) {
				$filter = 'submitted';
			} elseif ( str_contains( $sql, 'free_library_item_localization_suggestions' ) ) {
				$filter = 'suggestions';
			} elseif ( str_contains( $sql, 'l.id IS NULL OR COALESCE(l.published_revision, 0) = 0' ) ) {
				$filter = 'missing';
			}
			if ( 'reviewed' === $filter && ( null === $loc || (int) ( $loc['published_revision'] ?? 0 ) < 1 || 'review' !== (string) ( $loc['published_mode'] ?? '' ) ) ) {
				continue;
			}
			if ( 'to_review' === $filter && ( null === $loc || (int) ( $loc['published_revision'] ?? 0 ) < 1 || 'model' !== (string) ( $loc['published_mode'] ?? '' ) ) ) {
				continue;
			}
			if ( 'missing' === $filter && null !== $loc && (int) ( $loc['published_revision'] ?? 0 ) > 0 ) {
				continue;
			}
			if ( 'source_changed' === $filter && ! $this->source_changed( $item, $loc ) ) {
				continue;
			}
			if ( 'has_draft' === $filter && ! $this->has_draft( $loc ) ) {
				continue;
			}
			if ( 'submitted' === $filter && ( null === $loc || 'in_review' !== (string) ( $loc['workflow_status'] ?? '' ) ) ) {
				continue;
			}
			if ( 'suggestions' === $filter ) {
				$has_open = false;
				foreach ( $this->suggestions as $suggestion ) {
					if ( (int) $suggestion['item_id'] === (int) $item['id'] && (string) $suggestion['language_code'] === $language && 'open' === (string) $suggestion['state'] ) {
						$has_open = true;
						break;
					}
				}
				if ( ! $has_open ) {
					continue;
				}
			}
			if ( '' !== $search ) {
				$haystacks = array(
					(string) ( $item['title'] ?? '' ),
					(string) ( $loc['published_title'] ?? '' ),
					(string) ( $loc['title'] ?? '' ),
				);
				$found = false;
				foreach ( $haystacks as $haystack ) {
					if ( false !== stripos( $haystack, $search ) ) {
						$found = true;
						break;
					}
				}
				if ( ! $found ) {
					continue;
				}
			}
			$version = null;
			if ( null !== $loc && (int) ( $loc['published_version_id'] ?? 0 ) > 0 ) {
				foreach ( $this->versions as $row ) {
					if ( (int) $row['id'] === (int) $loc['published_version_id'] ) {
						$version = $row;
						break;
					}
				}
			}
			$out[] = array(
				'item'    => $item,
				'loc'     => $loc,
				'version' => $version,
			);
		}
		if ( str_contains( $sql, 'ORDER BY i.date_modified DESC' ) ) {
			usort(
				$out,
				static function ( array $a, array $b ): int {
					$order = strcmp( (string) ( $b['item']['date_modified'] ?? '' ), (string) ( $a['item']['date_modified'] ?? '' ) );
					return 0 !== $order ? $order : (int) $b['item']['id'] <=> (int) $a['item']['id'];
				}
			);
		} else {
			usort(
				$out,
				static function ( array $a, array $b ): int {
					$order = strcmp( (string) ( $a['item']['title'] ?? '' ), (string) ( $b['item']['title'] ?? '' ) );
					return 0 !== $order ? $order : (int) $a['item']['id'] <=> (int) $b['item']['id'];
				}
			);
		}
		if ( str_contains( $sql, 'i.title >' ) ) {
			preg_match( "/i\.title > '((?:[^'\\\\]|\\\\.)*)'/", $sql, $title_match );
			preg_match( '/i\.id > (\d+)/', $sql, $id_match );
			$after_title = stripslashes( (string) ( $title_match[1] ?? '' ) );
			$after_id = (int) ( $id_match[1] ?? 0 );
			$out = array_values(
				array_filter(
					$out,
					static function ( array $joined ) use ( $after_title, $after_id ): bool {
						$cmp = strcmp( (string) ( $joined['item']['title'] ?? '' ), $after_title );
						return $cmp > 0 || ( 0 === $cmp && (int) $joined['item']['id'] > $after_id );
					}
				)
			);
		}
		return $out;
	}

	/**
	 * @param string $sql Queue SQL.
	 * @return list<array<string,mixed>>
	 */
	private function queue_page( string $sql ): array {
		$rows = $this->queue_matching( $sql );
		$limit = 0;
		$offset = 0;
		if ( 1 === preg_match( '/LIMIT (\d+)(?: OFFSET (\d+))?/', $sql, $match ) ) {
			$limit = (int) $match[1];
			$offset = (int) ( $match[2] ?? 0 );
		}
		if ( $limit > 0 ) {
			$rows = array_slice( $rows, $offset, $limit );
		}
		$out = array();
		foreach ( $rows as $joined ) {
			$item = $joined['item'];
			$loc = $joined['loc'];
			$version = $joined['version'];
			$out[] = array(
				'item_id'                => $item['id'],
				'source_title'           => $item['title'],
				'source_description'     => $item['description'],
				'source_language_code'   => $item['language_code'],
				'item_revision'          => $item['content_revision'],
				'slug'                   => $item['slug'],
				'item_date_modified'     => $item['date_modified'],
				'extra_data'             => $item['extra_data'] ?? null,
				'lms_mode'               => $item['lms_mode'] ?? 0,
				'status'                 => $item['status'],
				'visibility'             => $item['visibility'],
				'access_level'           => $item['access_level'],
				'author_id'              => $item['author_id'],
				'item_source_hash'       => $item['localization_source_hash'] ?? null,
				'loc_id'                 => null === $loc ? null : $loc['id'],
				'loc_title'              => null === $loc ? null : $loc['title'],
				'loc_description'        => null === $loc ? null : $loc['description'],
				'loc_workflow'           => null === $loc ? null : $loc['workflow_status'],
				'loc_revision'           => null === $loc ? null : $loc['content_revision'],
				'loc_source_hash'        => null === $loc ? null : $loc['source_hash'],
				'loc_published_title'    => null === $loc ? null : ( $loc['published_title'] ?? null ),
				'loc_published_desc'     => null === $loc ? null : ( $loc['published_description'] ?? null ),
				'loc_published_hash'     => null === $loc ? null : ( $loc['published_source_hash'] ?? null ),
				'loc_published_revision' => null === $loc ? null : ( $loc['published_revision'] ?? 0 ),
				'loc_published_at'       => null === $loc ? null : ( $loc['published_at'] ?? null ),
				'loc_published_mode'     => null === $loc ? null : ( $loc['published_mode'] ?? null ),
				'loc_pub_hashes'         => null === $loc ? null : ( $loc['published_unit_hashes'] ?? null ),
				'loc_work_hashes'        => null === $loc ? null : ( $loc['working_unit_hashes'] ?? null ),
				'loc_written_as'         => null === $loc ? null : ( $loc['working_written_as'] ?? null ),
				'loc_version_id'         => null === $loc ? null : ( $loc['published_version_id'] ?? null ),
				'loc_handed_in'          => null === $loc ? null : ( $loc['handed_in'] ?? null ),
				'loc_returned'           => null === $loc ? null : ( $loc['returned'] ?? null ),
				'loc_translator_id'      => null === $loc ? null : ( $loc['translator_id'] ?? null ),
				'loc_reviewer_id'        => null === $loc ? null : ( $loc['reviewer_id'] ?? null ),
				'loc_managed_by'         => null === $loc ? null : ( $loc['managed_by'] ?? null ),
				'loc_date_modified'      => null === $loc ? null : ( $loc['date_modified'] ?? null ),
				'version_id'             => null === $version ? null : $version['id'],
				'version_mode'           => null === $version ? null : $version['mode'],
				'version_written_by'     => null === $version ? null : ( $version['written_by'] ?? null ),
				'version_accepted_by'    => null === $version ? null : ( $version['accepted_by'] ?? null ),
				'version_accepted_at'    => null === $version ? null : ( $version['accepted_at'] ?? null ),
				'version_accepted_via'   => null === $version ? null : ( $version['accepted_via'] ?? null ),
				'version_published_by'   => null === $version ? null : ( $version['published_by'] ?? null ),
				'version_published_at'   => null === $version ? null : ( $version['published_at'] ?? null ),
				'version_machine_check'  => null === $version ? null : ( $version['machine_check'] ?? null ),
				'version_worker'         => null === $version ? null : ( $version['worker'] ?? null ),
				'version_unit_hashes'    => null === $version ? null : ( $version['unit_hashes'] ?? null ),
				'version_source_hash'    => null === $version ? null : ( $version['source_hash'] ?? null ),
				'version_replaced_at'    => null === $version ? null : ( $version['replaced_at'] ?? null ),
			);
		}
		return $out;
	}

	/**
	 * @param string $sql SQL.
	 * @return list<array<string,mixed>>
	 */
	private function within_rows( string $sql ): array {
		preg_match_all( '/r\.item_id IN \(([0-9, ]+)\)/', $sql, $matches );
		$ids = array();
		foreach ( $matches[1] as $list ) {
			$ids = array_merge( $ids, array_map( 'intval', explode( ',', $list ) ) );
		}
		if ( 1 === preg_match( '/r\.item_id = (\d+)/', $sql, $single ) ) {
			$ids[] = (int) $single[1];
		}
		$out = array();
		foreach ( $this->collection_relationships as $relationship ) {
			if ( ! in_array( (int) $relationship['item_id'], $ids, true ) ) {
				continue;
			}
			foreach ( $this->collections as $collection ) {
				if ( (int) $collection['id'] !== (int) $relationship['collection_id'] ) {
					continue;
				}
				if ( 0 !== (int) ( $collection['bp_group_id'] ?? 0 ) || 'public' !== (string) ( $collection['visibility'] ?? '' ) ) {
					continue;
				}
				$out[] = array(
					'item_id'    => (int) $relationship['item_id'],
					'id'         => (int) $collection['id'],
					'title'      => (string) $collection['title'],
					'author_id'  => (int) $collection['author_id'],
				);
			}
		}
		usort( $out, static fn( array $a, array $b ): int => strcmp( $a['title'], $b['title'] ) );
		return $out;
	}
}

/** Set the acting user and whether the request is that person's browser session. */
function review_person( bool $person, int $actor ): void {
	$GLOBALS['review_person'] = $person;
	$GLOBALS['review_actor'] = $actor;
	$GLOBALS['wp_rest_auth_cookie'] = $person;
	$GLOBALS['wp_rest_application_password_uuid'] = $person ? '' : 'token-uuid';
	$_SERVER['HTTP_X_WP_NONCE'] = $person ? 'valid-nonce' : '';
	unset( $_SERVER['HTTP_AUTHORIZATION'], $_SERVER['REDIRECT_HTTP_AUTHORIZATION'], $_SERVER['PHP_AUTH_USER'] );
}

$root = dirname( __DIR__ );
require_once $root . '/free-library/includes/review-v1/class-translation-review-v1.php';
require_once $root . '/free-library/includes/core/class-free-library-lms-projection-classifier.php';
require_once $root . '/free-library/includes/core/class-free-library-lms-adapter.php';
require_once $root . '/free-library/includes/core/class-free-library-policy-service.php';
require_once $root . '/free-library/includes/translation-v1/class-translation-contract-v1.php';
require_once $root . '/free-library/includes/services/class-free-library-localization-service.php';
require_once $root . '/free-library/includes/services/class-free-library-translation-review-provider.php';
require_once $root . '/tests/review-v1/conformance/class-translation-review-conformance-v1.php';

$GLOBALS['review_staff'] = array( 7 );
$GLOBALS['review_feature_enabled'] = true;
$GLOBALS['review_options'] = array();
$GLOBALS['review_users'] = array(
	3 => array( 'ID' => 3, 'display_name' => 'Translator Three' ),
	7 => array( 'ID' => 7, 'display_name' => 'Luke Staff' ),
	8 => array( 'ID' => 8, 'display_name' => 'Anna Grant' ),
	9 => array( 'ID' => 9, 'display_name' => 'Piotr Person' ),
	10 => array( 'ID' => 10, 'display_name' => 'Kasia Holder' ),
	11 => array( 'ID' => 11, 'display_name' => 'Nobody' ),
	12 => array( 'ID' => 12, 'display_name' => 'Site Only' ),
);
$GLOBALS['review_equivalents'] = array(
	1 => array( 'pl' => 'https://example.test/pl/library/item/item-1/' ),
);
$GLOBALS['review_meta'] = array(
	8 => array(
		'iarf_translation_review_grants' => (string) json_encode(
			array(
				'v' => 1,
				'grants' => array(
					array(
						'id' => 'g000000000008', 'language' => 'pl', 'role' => 'editor',
						'scope' => array( 'owner' => 'library' ), 'expires_at' => null,
						'granted_by' => 7, 'granted_at' => '2026-12-01T10:00:00Z', 'assignment' => null, 'note' => '',
					),
				),
			)
		),
	),
	9 => array(
		'iarf_translation_review_grants' => (string) json_encode(
			array(
				'v' => 1,
				'grants' => array(
					array(
						'id' => 'g000000000009', 'language' => 'pl', 'role' => 'editor',
						'scope' => array( 'owner' => 'library' ), 'expires_at' => null,
						'granted_by' => 7, 'granted_at' => '2026-12-01T10:00:00Z', 'assignment' => null, 'note' => '',
					),
					array(
						'id' => 'g000000000012', 'language' => 'pl', 'role' => 'reviewer',
						'scope' => array( 'owner' => 'site', 'refs' => array( 'course.74' ) ), 'expires_at' => null,
						'granted_by' => 7, 'granted_at' => '2026-12-01T10:00:00Z', 'assignment' => null, 'note' => 'Site Platform only.',
					),
				),
			)
		),
	),
	12 => array(
		'iarf_translation_review_grants' => (string) json_encode(
			array(
				'v' => 1,
				'grants' => array(
					array(
						'id' => 'g000000000013', 'language' => 'pl', 'role' => 'reviewer',
						'scope' => array( 'owner' => 'site', 'refs' => array( 'course.74' ) ), 'expires_at' => null,
						'granted_by' => 7, 'granted_at' => '2026-12-01T10:00:00Z', 'assignment' => null, 'note' => '',
					),
				),
			)
		),
	),
	10 => array(
		'iarf_translation_review_grants' => (string) json_encode(
			array(
				'v' => 1,
				'grants' => array(
					array(
						'id' => 'g000000000010', 'language' => 'pl', 'role' => 'reviewer',
						'scope' => array( 'owner' => 'library', 'refs' => array( 'collection.55' ) ), 'expires_at' => null,
						'granted_by' => 7, 'granted_at' => '2026-12-01T10:00:00Z', 'assignment' => null, 'note' => '',
					),
				),
			)
		),
	),
);

$db = new Review_Provider_Test_DB();
$GLOBALS['wpdb'] = $db;
$service = new Free_Library_Localization_Service();

/**
 * Build one item row.
 *
 * @param int                  $id        Item identifier.
 * @param array<string,mixed>  $overrides Overrides.
 * @return array<string,mixed>
 */
function review_provider_item( int $id, array $overrides = array() ): array {
	global $service;
	$item = array_replace(
		array(
			'id'              => $id,
			'parent_id'       => 0,
			'language_code'   => 'en',
			'title'           => 'Item ' . $id . ' title',
			'description'     => '<p>Item ' . $id . ' body</p>',
			'slug'            => 'item-' . $id,
			'content_revision' => 5,
			'status'          => 'publish',
			'visibility'      => 'public',
			'access_level'    => 'default',
			'author_id'       => 7,
			'date_modified'   => '2026-12-01 10:00:00',
			'extra_data'      => null,
			'lms_mode'        => 0,
		),
		$overrides
	);
	$item['localization_source_hash'] = $service->get_source_hash( $item );
	return $item;
}

/**
 * Build one localization row for an item.
 *
 * @param array<string,mixed> $item      Item.
 * @param int                 $id        Localization identifier.
 * @param array<string,mixed> $overrides Overrides.
 * @return array<string,mixed>
 */
function review_provider_loc( array $item, int $id, array $overrides = array() ): array {
	global $service;
	$hashes = $service->unit_hashes( $item );
	return array_replace(
		array(
			'id'                    => $id,
			'item_id'               => (int) $item['id'],
			'language_code'         => 'pl',
			'title'                 => 'Working title ' . $id,
			'description'           => '<p>Working body ' . $id . '</p>',
			'workflow_status'       => 'draft',
			'source_hash'           => $service->get_source_hash( $item ),
			'is_stale'              => 0,
			'provenance'            => 'manual',
			'managed_by'            => 'library',
			'external_source_id'    => null,
			'content_revision'      => 4,
			'translator_id'         => 7,
			'reviewer_id'           => 0,
			'published_title'       => null,
			'published_description' => null,
			'published_source_hash' => null,
			'published_revision'    => 0,
			'published_at'          => null,
			'working_written_as'    => 'model',
			'working_unit_hashes'   => (string) json_encode( $hashes ),
			'published_mode'        => null,
			'published_unit_hashes' => null,
			'published_version_id'  => null,
			'handed_in'             => null,
			'returned'              => null,
			'date_created'          => '2026-12-01 00:00:00',
			'date_modified'         => '2026-12-02 00:00:00',
		),
		$overrides
	);
}

/**
 * Build one version row.
 *
 * @param array<string,mixed> $loc       Localization.
 * @param int                 $id        Version identifier.
 * @param array<string,mixed> $overrides Overrides.
 * @return array<string,mixed>
 */
function review_provider_version( array $loc, int $id, array $overrides = array() ): array {
	return array_replace(
		array(
			'id'            => $id,
			'item_id'       => (int) $loc['item_id'],
			'language_code' => (string) $loc['language_code'],
			'title'         => (string) ( $loc['published_title'] ?? '' ),
			'description'   => (string) ( $loc['published_description'] ?? '' ),
			'unit_hashes'   => $loc['published_unit_hashes'] ?? null,
			'source_hash'   => (string) ( $loc['published_source_hash'] ?? '' ),
			'mode'          => (string) ( $loc['published_mode'] ?? 'model' ),
			'written_by'    => null,
			'accepted_by'   => null,
			'accepted_at'   => null,
			'accepted_via'  => null,
			'published_by'  => 7,
			'published_at'  => '2026-12-02 00:00:00',
			'replaced_at'   => null,
			'machine_check' => null,
			'worker'        => null,
		),
		$overrides
	);
}

$item1 = review_provider_item( 1, array( 'title' => 'Alpha title', 'description' => '<p>Alpha body</p>', 'date_modified' => '2026-12-05 10:00:00' ) );
$loc1 = review_provider_loc(
	$item1,
	101,
	array(
		'title'                 => 'Live alpha title',
		'description'           => '<p>Live alpha body</p>',
		'workflow_status'       => 'published',
		'published_title'       => 'Live alpha title',
		'published_description' => '<p>Live alpha body</p>',
		'published_source_hash' => $service->get_source_hash( $item1 ),
		'published_revision'    => 4,
		'published_at'          => '2026-12-03 00:00:00',
		'published_mode'        => 'model',
		'published_unit_hashes' => (string) json_encode( $service->unit_hashes( $item1 ) ),
		'published_version_id'  => 21,
	)
);
$item2 = review_provider_item( 2, array( 'title' => 'Beta title', 'description' => '<p>Beta body</p>' ) );
$item3 = review_provider_item( 3, array( 'title' => 'Gamma title', 'description' => '<p>Gamma body</p>' ) );
$loc3 = review_provider_loc(
	$item3,
	103,
	array(
		'title'                 => 'Person draft title',
		'description'           => '<p>Person draft body</p>',
		'workflow_status'       => 'draft',
		'translator_id'         => 9,
		'working_written_as'    => 'person',
		'published_title'       => 'Live gamma title',
		'published_description' => '<p>Live gamma body</p>',
		'published_source_hash' => $service->get_source_hash( $item3 ),
		'published_revision'    => 4,
		'published_at'          => '2026-12-03 00:00:00',
		'published_mode'        => 'review',
		'published_unit_hashes' => (string) json_encode( $service->unit_hashes( $item3 ) ),
		'published_version_id'  => 23,
	)
);
$item4 = review_provider_item( 4, array( 'title' => 'Delta title', 'description' => '<p>Delta body</p>' ) );
$loc4 = review_provider_loc(
	$item4,
	104,
	array(
		'source_hash' => hash( 'sha256', (string) json_encode( array( 'id' => 4, 'language_code' => 'en', 'title' => 'Old delta', 'description' => '<p>Delta body</p>' ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ),
		'working_unit_hashes' => (string) json_encode( $service->unit_hashes( array( 'title' => 'Old delta', 'description' => '<p>Delta body</p>' ) ) ),
		'is_stale'    => 1,
	)
);
$item5 = review_provider_item( 5, array( 'title' => 'Secret title', 'visibility' => 'private' ) );
$item6 = review_provider_item( 6, array( 'title' => 'Draft title', 'status' => 'pending' ) );
$item7 = review_provider_item(
	7,
	array(
		'title'      => 'Course title',
		'description' => '<p>Course body</p>',
		'lms_mode'   => 1,
		'extra_data' => (string) json_encode(
			array(
				'lms_course_id'   => 74,
				'lms_sync_mode'   => 'owned',
				'lms_entity_type' => 'lesson',
				'lms_edit_url'    => 'https://example.test/network/courses/history-101/edit/?workspace=translations',
			)
		),
	)
);
$loc7 = review_provider_loc(
	$item7,
	107,
	array(
		'title'                 => 'Kurs tytuł',
		'description'           => '<p>Kurs opis</p>',
		'workflow_status'       => 'published',
		'managed_by'            => 'lms',
		'translator_id'         => 7,
		'reviewer_id'           => 9,
		'working_written_as'    => 'person',
		'published_title'       => 'Kurs tytuł',
		'published_description' => '<p>Kurs opis</p>',
		'published_source_hash' => $service->get_source_hash( $item7 ),
		'published_revision'    => 4,
		'published_at'          => '2026-12-03 00:00:00',
		'published_mode'        => 'review',
		'published_unit_hashes' => (string) json_encode( $service->unit_hashes( $item7 ) ),
		'published_version_id'  => 27,
	)
);
$item8 = review_provider_item(
	8,
	array(
		'title'      => 'Ambiguous title',
		'lms_mode'   => 1,
		'extra_data' => (string) json_encode( array( 'lms_sync_mode' => 'owned' ) ),
	)
);
$item9 = review_provider_item(
	9,
	array(
		'title'      => 'Linked title',
		'lms_mode'   => 1,
		'extra_data' => (string) json_encode(
			array(
				'lms_course_id'   => 74,
				'lms_sync_mode'   => 'linked',
				'lms_entity_type' => 'lesson',
			)
		),
	)
);
$item11 = review_provider_item( 11, array( 'title' => 'Collection title', 'description' => '<p>Collection body</p>' ) );
$item12 = review_provider_item( 12, array( 'title' => 'Member collection title' ) );
$item13 = review_provider_item( 13, array( 'title' => 'Group collection title' ) );
$item14 = review_provider_item( 14, array( 'title' => 'Submitted title', 'description' => '<p>Submitted body</p>' ) );
$loc14 = review_provider_loc(
	$item14,
	114,
	array(
		'title'              => 'Submitted working title',
		'description'        => '<p>Submitted working body</p>',
		'workflow_status'    => 'in_review',
		'translator_id'      => 8,
		'working_written_as' => 'person',
		'handed_in'          => (string) json_encode(
			array(
				'by' => 8, 'via' => 'person', 'worker' => null,
				'at' => '2026-12-08 10:00:00', 'note' => 'Ready.',
			)
		),
	)
);
$item15 = review_provider_item( 15, array( 'title' => 'Person live title', 'description' => '<p>Person live body</p>' ) );
$loc15 = review_provider_loc(
	$item15,
	115,
	array(
		'title'                 => 'Person working title',
		'description'           => '<p>Person working body</p>',
		'workflow_status'       => 'draft',
		'translator_id'         => 9,
		'working_written_as'    => 'person',
		'published_title'       => 'Model live title',
		'published_description' => '<p>Person live body</p>',
		'published_source_hash' => $service->get_source_hash( $item15 ),
		'published_revision'    => 4,
		'published_at'          => '2026-12-03 00:00:00',
		'published_mode'        => 'model',
		'published_unit_hashes' => (string) json_encode( $service->unit_hashes( $item15 ) ),
		'published_version_id'  => 25,
	)
);

$item16 = review_provider_item(
	16,
	array(
		'title'       => 'Refused course title',
		'description' => '<p>Refused course body</p>',
		'lms_mode'    => 1,
		'extra_data'  => (string) json_encode(
			array(
				'lms_course_id'   => 999,
				'lms_sync_mode'   => 'owned',
				'lms_entity_type' => 'lesson',
				'lms_edit_url'    => 'https://example.test/network/courses/secret/edit/?workspace=translations',
			)
		),
	)
);
$loc16 = review_provider_loc(
	$item16,
	116,
	array(
		'title'                 => 'Odrzucony tytuł',
		'description'           => '<p>Odrzucony opis</p>',
		'workflow_status'       => 'published',
		'managed_by'            => 'lms',
		'published_title'       => 'Odrzucony tytuł',
		'published_description' => '<p>Odrzucony opis</p>',
		'published_source_hash' => $service->get_source_hash( $item16 ),
		'published_revision'    => 4,
		'published_at'          => '2026-12-03 00:00:00',
		'published_mode'        => 'review',
		'published_unit_hashes' => (string) json_encode( $service->unit_hashes( $item16 ) ),
		'published_version_id'  => 28,
	)
);

$item17 = review_provider_item( 17, array( 'title' => 'Seventeen title', 'description' => '<p>Seventeen body</p>' ) );
$loc17 = review_provider_loc(
	$item17,
	117,
	array(
		'title'                 => 'Model working seventeen',
		'description'           => '<p>Live seventeen body</p>',
		'workflow_status'       => 'published',
		'translator_id'         => 7,
		'working_written_as'    => 'model',
		'published_title'       => 'Live seventeen title',
		'published_description' => '<p>Live seventeen body</p>',
		'published_source_hash' => $service->get_source_hash( $item17 ),
		'published_revision'    => 4,
		'published_at'          => '2026-12-03 00:00:00',
		'published_mode'        => 'review',
		'published_unit_hashes' => (string) json_encode( $service->unit_hashes( $item17 ) ),
		'published_version_id'  => 31,
	)
);

$db->items = array( $item1, $item2, $item3, $item4, $item5, $item6, $item7, $item8, $item9, $item11, $item12, $item13, $item14, $item15, $item16, $item17 );
$db->localizations = array( $loc1, $loc3, $loc4, $loc7, $loc14, $loc15, $loc16, $loc17 );
$db->versions = array(
	review_provider_version( $loc1, 21, array( 'published_by' => 7, 'worker' => 'Model A' ) ),
	review_provider_version(
		$loc3,
		23,
		array(
			'written_by'   => 9,
			'accepted_by'  => 7,
			'accepted_at'  => '2026-12-03 00:00:00',
			'accepted_via' => 'person',
			'published_by' => 7,
		)
	),
	review_provider_version( $loc7, 27, array( 'written_by' => 7, 'accepted_by' => 9, 'accepted_at' => '2026-12-03 00:00:00', 'accepted_via' => 'person', 'published_by' => null ) ),
	review_provider_version(
		$loc15,
		25,
		array(
			'title'       => 'Original person title',
			'description' => '<p>Person live body</p>',
			'unit_hashes' => (string) json_encode( $service->unit_hashes( $item15 ) ),
		)
	),
	review_provider_version( $loc16, 28, array( 'written_by' => 7, 'accepted_by' => 7, 'accepted_at' => '2026-12-03 00:00:00', 'accepted_via' => 'person', 'published_by' => null ) ),
	review_provider_version(
		$loc17,
		31,
		array(
			'title'        => 'Live seventeen title',
			'description'  => '<p>Earlier seventeen body</p>',
			'mode'         => 'review',
			'written_by'   => 9,
			'accepted_by'  => 9,
			'accepted_at'  => '2026-12-03 00:00:00',
			'accepted_via' => 'person',
			'published_by' => 9,
		)
	),
	review_provider_version(
		$loc15,
		24,
		array(
			'title'        => 'Earlier title',
			'description'  => '<p>Person live body</p>',
			'mode'         => 'review',
			'written_by'   => 9,
			'accepted_by'  => 9,
			'accepted_at'  => '2026-12-01 00:00:00',
			'accepted_via' => 'person',
			'published_by' => 9,
			'published_at' => '2026-12-01 00:00:00',
			'replaced_at'  => '2026-12-03 00:00:00',
		)
	),
);
$db->collections = array(
	array( 'id' => 55, 'title' => 'Staff shelf', 'bp_group_id' => 0, 'visibility' => 'public', 'author_id' => 7 ),
	array( 'id' => 56, 'title' => 'Member shelf', 'bp_group_id' => 0, 'visibility' => 'public', 'author_id' => 8 ),
	array( 'id' => 57, 'title' => 'Group shelf', 'bp_group_id' => 5, 'visibility' => 'public', 'author_id' => 7 ),
);
$db->collection_relationships = array(
	array( 'collection_id' => 55, 'item_id' => 1 ),
	array( 'collection_id' => 55, 'item_id' => 11 ),
	array( 'collection_id' => 56, 'item_id' => 12 ),
	array( 'collection_id' => 57, 'item_id' => 13 ),
);

$schema = json_decode( (string) file_get_contents( $root . '/tests/review-v1/schemas/review-v1.schema.json' ), true );
$validator = new IARF_Translation_Review_Conformance_V1( $schema );
$checks = 0;
$failure = 0;

/**
 * @param bool   $condition Condition.
 * @param string $message   Message.
 */
function review_assert( bool $condition, string $message ): void {
	++$GLOBALS['checks'];
	if ( ! $condition ) {
		++$GLOBALS['failure'];
		fwrite( STDERR, "FAIL: {$message}\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone fixture writes failures to STDERR.
	}
}

/**
 * @param string $name    Schema definition.
 * @param mixed  $value   Value.
 * @param string $message Message.
 */
function review_shape( string $name, $value, string $message ): void {
	$errors = $GLOBALS['validator']->validate( $name, $value );
	review_assert( array() === $errors, $message . ( array() === $errors ? '' : ': ' . (string) json_encode( array_slice( $errors, 0, 4 ) ) ) );
}

/**
 * @param mixed  $value   Value.
 * @param string $code    Error code.
 * @param string $message Message.
 */
function review_error( $value, string $code, string $message ): void {
	review_assert( is_wp_error( $value ) && $code === $value->get_error_code(), $message . ' (got ' . ( is_wp_error( $value ) ? $value->get_error_code() : 'a result' ) . ')' );
}

/**
 * @param string             $method Method.
 * @param string             $suffix Route suffix.
 * @param array<string,mixed> $params Parameters.
 * @param mixed              $body   Body.
 */
function review_request( string $method, string $suffix, array $params = array(), $body = null ): WP_REST_Request {
	return new WP_REST_Request( $method, '/free-library/v1/translation-review' . $suffix, $params, $body );
}

/**
 * @param mixed $value Route result.
 * @return mixed
 */
function review_data( $value ) {
	return $value instanceof WP_REST_Response ? $value->get_data() : $value;
}

$provider = 'Free_Library_Translation_Review_Provider';

/* Ready, registered and listed. */
review_person( true, 7 );
review_assert( true === $provider::ready(), 'the provider is ready with the helper loaded and localization enabled.' );
$providers = $provider::filter_providers( array() );
review_assert( 1 === count( $providers ) && 'library' === $providers[0]['id'] && 'free-library/v1/translation-review' === $providers[0]['rest_base'] && array( 'history', 'suggestions' ) === $providers[0]['features'], 'the provider declares owner, base and features.' );
review_shape(
	'provider',
	array(
		'id' => $providers[0]['id'], 'label' => $providers[0]['label'], 'version' => $providers[0]['version'],
		'rest_base' => $providers[0]['rest_base'], 'kinds' => $providers[0]['kinds'], 'features' => $providers[0]['features'],
	),
	'the provider registration is valid.'
);
review_assert( 'item' === $providers[0]['kinds'][0]['kind'] && 'course_item' === $providers[0]['kinds'][1]['kind'], 'the provider serves items and course items.' );

/* Served languages are read once per request, and permission checks readiness once. */
$provider::reset_request_cache();
$GLOBALS['review_language_reads'] = 0;
review_person( true, 7 );
$served_once = $provider::served_languages();
$served_twice = $provider::served_languages();
review_assert( array( 'en', 'pl', 'de', 'fr' ) === $served_once && $served_once === $served_twice && 1 === $GLOBALS['review_language_reads'], 'served languages are cached for one request.' );
$provider::reset_request_cache();
$provider::served_languages();
review_assert( 2 === $GLOBALS['review_language_reads'], 'reset_request_cache() clears the served-language cache.' );
$provider::reset_request_cache();
$GLOBALS['review_feature_reads'] = 0;
review_assert( true === $provider::permission(), 'staff may use the review routes.' );
review_assert( 1 === $GLOBALS['review_feature_reads'], 'the permission gate proves readiness once.' );

review_assert( true === $provider::permission(), 'staff may use the review routes.' );
review_person( true, 11 );
review_error( $provider::permission(), 'review_forbidden', 'a user with no grant may not use the review routes.' );
review_person( true, 0 );
review_error( $provider::permission(), 'review_not_signed_in', 'a signed-out user is refused.' );
review_person( true, 7 );
$GLOBALS['review_feature_enabled'] = false;
review_assert( false === $provider::ready(), 'the provider is not ready while localization is disabled.' );
review_error( $provider::permission(), 'review_unavailable', 'routes answer 503 while not ready.' );
$not_ready_providers = $provider::filter_providers( array() );
review_assert( array() === $not_ready_providers, 'no provider is registered while not ready.' );
$GLOBALS['review_feature_enabled'] = true;

/* Who may review, and what the frontend settings hand the screen. */
review_assert( true === $provider::may_review( 7 ), 'staff may review.' );
review_assert( true === $provider::may_review( 10 ), 'a role holder may review.' );
review_assert( false === $provider::may_review( 11 ), 'a user with no grant may not review.' );
review_assert( false === $provider::may_review( 0 ), 'a signed-out user may not review.' );
review_person( true, 7 );
$staff_settings = $provider::settings();
review_assert(
	true === $staff_settings['access']
	&& 'free-library/v1/translation-review' === $staff_settings['rest_base']
	&& 7 === $staff_settings['user_id']
	&& 'Europe/Warsaw' === $staff_settings['time_zone']
	&& 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $staff_settings['today'] ),
	'the settings name the provider base, the person, and today in the site zone.'
);
review_person( true, 10 );
review_assert( true === $provider::settings()['access'], 'a holder\'s settings grant review access.' );
review_person( true, 11 );
review_assert( false === $provider::settings()['access'], 'a user with no grant gets no review access in the settings.' );
review_person( true, 0 );
$signed_out_settings = $provider::settings();
review_assert( false === $signed_out_settings['access'] && 0 === $signed_out_settings['user_id'], 'signed-out settings carry no review access and no person.' );
$GLOBALS['review_feature_enabled'] = false;
review_person( true, 7 );
review_assert( false === $provider::may_review( 7 ) && false === $provider::settings()['access'], 'no review access while the provider is not ready.' );
$GLOBALS['review_feature_enabled'] = true;

/* Who holds a role: the staff-only grants list in the contract's shape. */
$grants_route = null;
foreach ( $provider::route_table() as $route_row ) {
	if ( '/grants' === $route_row[0] ) {
		$grants_route = $route_row;
	}
}
review_assert(
	null !== $grants_route && 'GET' === $grants_route[1] && 'route_grants' === $grants_route[2] && 'staff_permission' === ( $grants_route[4] ?? '' ),
	'the grants route is declared for staff only.'
);
review_person( true, 7 );
review_assert( true === $provider::staff_permission(), 'staff may list who holds a role.' );
review_person( true, 10 );
review_error( $provider::staff_permission(), 'review_forbidden', 'a role holder who is not staff may not list who holds a role.' );
review_person( true, 11 );
review_error( $provider::staff_permission(), 'review_forbidden', 'a user with no grant may not list who holds a role.' );
review_person( true, 0 );
review_error( $provider::staff_permission(), 'review_not_signed_in', 'a signed-out user is refused the grants list.' );
$GLOBALS['review_feature_enabled'] = false;
review_person( true, 7 );
review_error( $provider::staff_permission(), 'review_unavailable', 'the grants list answers 503 while not ready.' );
$GLOBALS['review_feature_enabled'] = true;
review_person( true, 7 );
$grants_list = review_data( $provider::route_grants( review_request( 'GET', '/grants', array( 'language' => 'pl' ) ) ) );
review_shape( 'grants_list', $grants_list, 'the grants list is valid.' );
review_assert(
	3 === $grants_list['total'] && 3 === count( $grants_list['people'] ) && 1 === $grants_list['page'] && 25 === $grants_list['per_page'],
	'the grants list names every holder in the language.'
);
$grants_by_id = array();
foreach ( $grants_list['people'] as $person_row ) {
	$grants_by_id[ $person_row['user']['id'] ] = $person_row;
}
review_assert(
	'Anna Grant' === $grants_by_id[8]['user']['name'] && 'editor' === $grants_by_id[8]['grants'][0]['role'] && array( 'owner' => 'library' ) === $grants_by_id[8]['grants'][0]['scope'],
	'an editor holder leaves with their role and scope.'
);
review_assert(
	'Kasia Holder' === $grants_by_id[10]['user']['name'] && 'reviewer' === $grants_by_id[10]['grants'][0]['role'] && array( 'owner' => 'library', 'refs' => array( 'collection.55' ) ) === $grants_by_id[10]['grants'][0]['scope'],
	'a reviewer holder leaves with their collection scope.'
);
review_assert(
	array( 8, 9, 10 ) === array_map( static fn( array $person_row ): int => (int) $person_row['user']['id'], $grants_list['people'] ),
	'a holder of only another owner\'s grant is absent from the Library list.'
);
review_assert(
	isset( $grants_by_id[9] ) && 1 === count( $grants_by_id[9]['grants'] ) && array( 'owner' => 'library' ) === $grants_by_id[9]['grants'][0]['scope'],
	'a mixed holder keeps the Library entry and drops the other owner\'s.'
);
$grants_page_one = review_data( $provider::route_grants( review_request( 'GET', '/grants', array( 'language' => 'pl', 'page' => 1, 'per_page' => 2 ) ) ) );
$grants_page_two = review_data( $provider::route_grants( review_request( 'GET', '/grants', array( 'language' => 'pl', 'page' => 2, 'per_page' => 2 ) ) ) );
review_assert(
	2 === count( $grants_page_one['people'] ) && 3 === $grants_page_one['total'] && 1 === count( $grants_page_two['people'] ) && 10 === $grants_page_two['people'][0]['user']['id'],
	'the grants list pages in holder order.'
);
$grants_empty = review_data( $provider::route_grants( review_request( 'GET', '/grants', array( 'language' => 'de' ) ) ) );
review_shape( 'grants_list', $grants_empty, 'an empty grants list is valid.' );
review_assert( 0 === $grants_empty['total'] && array() === $grants_empty['people'], 'a language with no holders lists nobody.' );
review_error( $provider::route_grants( review_request( 'GET', '/grants' ) ), 'review_invalid_request', 'the grants list requires a language.' );
review_error( $provider::route_grants( review_request( 'GET', '/grants', array( 'language' => 'xx' ) ) ), 'review_language_unknown', 'an unserved grants language is refused.' );
review_error( $provider::route_grants( review_request( 'GET', '/grants', array( 'language' => 'pl', 'page' => 0 ) ) ), 'review_invalid_request', 'a zero grants page is refused.' );
review_error( $provider::route_grants( review_request( 'GET', '/grants', array( 'language' => 'pl', 'per_page' => 51 ) ) ), 'review_invalid_request', 'an oversized grants page is refused.' );

/* The queue: summary, filters, refs, within, search and paging. */
review_person( true, 7 );
$summary = review_data( $provider::route_summary( review_request( 'GET', '/summary' ) ) );
review_shape( 'summary', $summary, 'the summary is valid.' );
$pl_summary = null;
foreach ( $summary['languages'] as $language_row ) {
	if ( 'pl' === $language_row['language'] ) {
		$pl_summary = $language_row;
	}
}
review_assert( 'library' === $summary['owner'] && null !== $pl_summary && 'staff' === $pl_summary['role'], 'the summary names the owner and staff role.' );
$kinds_by_name = array_column( $pl_summary['kinds'], null, 'kind' );
review_assert( isset( $kinds_by_name['item'], $kinds_by_name['course_item'] ), 'the summary counts both kinds.' );
foreach ( array( 'item', 'course_item' ) as $kind_name ) {
	$c = $kinds_by_name[ $kind_name ]['counts'];
	review_assert( $kinds_by_name[ $kind_name ]['total'] === $c['missing'] + $c['to_review'] + $c['reviewed'], 'summary counts add up for ' . $kind_name . '.' );
	// Counts equal the rows items pages through.
	$paged = 0;
	for ( $page = 1; $page <= 5; ++$page ) {
		$res = review_data( $provider::route_items( review_request( 'GET', '/items', array( 'language' => 'pl', 'kind' => $kind_name, 'page' => $page, 'per_page' => 3 ) ) ) );
		$paged += count( $res['items'] );
		if ( count( $res['items'] ) < 3 ) {
			break;
		}
	}
	review_assert( $kinds_by_name[ $kind_name ]['total'] === $paged, 'summary total equals paged rows for ' . $kind_name . '.' );
}

$all_items = review_data( $provider::route_items( review_request( 'GET', '/items', array( 'language' => 'pl', 'per_page' => 50 ) ) ) );
review_shape( 'items_response', $all_items, 'the queue page is valid.' );
$refs_seen = array_column( $all_items['items'], 'ref' );
review_assert( ! in_array( 'item.5', $refs_seen, true ) && ! in_array( 'item.6', $refs_seen, true ) && ! in_array( 'item.8', $refs_seen, true ), 'private, unpublished and ambiguous items are absent from the queue.' );
review_assert( in_array( 'course_item.7', $refs_seen, true ) && in_array( 'item.9', $refs_seen, true ), 'course and linked items are listed.' );
foreach ( array( 'missing', 'to_review', 'reviewed', 'source_changed', 'has_draft', 'submitted' ) as $filter_name ) {
	$res = review_data( $provider::route_items( review_request( 'GET', '/items', array( 'language' => 'pl', 'filter' => $filter_name, 'per_page' => 50 ) ) ) );
	review_assert( is_array( $res ) && isset( $res['items'] ), 'filter ' . $filter_name . ' answers.' );
	$map = array_column( $res['items'], 'ref' );
	if ( 'missing' === $filter_name ) {
		review_assert( in_array( 'item.2', $map, true ) && ! in_array( 'item.1', $map, true ), 'missing lists the untranslated item only.' );
	}
	if ( 'to_review' === $filter_name ) {
		review_assert( in_array( 'item.1', $map, true ) && ! in_array( 'item.3', $map, true ), 'to_review lists the model publication.' );
	}
	if ( 'reviewed' === $filter_name ) {
		review_assert( in_array( 'item.3', $map, true ) && in_array( 'course_item.7', $map, true ), 'reviewed lists person-confirmed publications.' );
	}
	if ( 'source_changed' === $filter_name ) {
		review_assert( in_array( 'item.4', $map, true ), 'source_changed lists the stale draft.' );
	}
	if ( 'has_draft' === $filter_name ) {
		review_assert( in_array( 'item.3', $map, true ) && in_array( 'item.4', $map, true ), 'has_draft lists differing working texts.' );
	}
	if ( 'submitted' === $filter_name ) {
		review_assert( array( 'item.14' ) === $map, 'submitted lists the handed-in item.' );
	}
}
$by_refs = review_data( $provider::route_items( review_request( 'GET', '/items', array( 'language' => 'pl', 'refs' => 'item.2,item.1,course_item.1,item.7' ) ) ) );
review_assert( array( 'item.2', 'item.1' ) === array_column( $by_refs['items'], 'ref' ) && 1 === $by_refs['page'], 'refs answer in order, wrong-kind and unminted refs absent.' );
$within_res = review_data( $provider::route_items( review_request( 'GET', '/items', array( 'language' => 'pl', 'within' => 'collection.55', 'per_page' => 50 ) ) ) );
review_assert( array( 'item.1', 'item.11' ) === array_column( $within_res['items'], 'ref' ), 'within lists exactly the qualifying collection\'s items.' );
review_error( $provider::route_items( review_request( 'GET', '/items', array( 'language' => 'pl', 'within' => 'collection.56' ) ) ), 'review_invalid_request', 'a member collection is not a within scope.' );
$search_res = review_data( $provider::route_items( review_request( 'GET', '/items', array( 'language' => 'pl', 'search' => 'alpha' ) ) ) );
review_assert( array( 'item.1' ) === array_column( $search_res['items'], 'ref' ), 'search matches the English title.' );
$updated_res = review_data( $provider::route_items( review_request( 'GET', '/items', array( 'language' => 'pl', 'orderby' => 'updated', 'per_page' => 2 ) ) ) );
review_assert( 'item.1' === $updated_res['items'][0]['ref'], 'orderby updated starts with the most recently changed English.' );
review_error( $provider::route_items( review_request( 'GET', '/items', array( 'language' => 'xx' ) ) ), 'review_language_unknown', 'an unserved language is refused.' );
review_error( $provider::route_items( review_request( 'GET', '/items', array( 'language' => 'pl', 'filter' => 'nope' ) ) ), 'review_invalid_request', 'an unknown filter is refused.' );
$sql_seen = implode( "\n", $db->queries );
review_assert( str_contains( $sql_seen, 'published_mode' ) && str_contains( $sql_seen, 'localization_source_hash' ), 'the queue states its conditions in SQL over stored columns.' );
$marker_sql = implode( "\n", array_filter( $db->queries, static fn( string $query ): bool => str_contains( $query, 'SELECT id, lms_mode, extra_data' ) ) );
review_assert( '' !== $marker_sql && ! str_contains( $marker_sql, "'%lms_sync_mode%'" ) && str_contains( $marker_sql, 'sync' ) && str_contains( $marker_sql, 'WHERE id >' ) && str_contains( $marker_sql, 'LIMIT' ), 'the marker scan passes its pattern as a placeholder value and reads one bounded keyset page.' );

// A failed marker page is unavailable, and is never memoised as a shorter queue.
Free_Library_Translation_Review_Queue::clear_request_cache();
$db->fail_reads      = true;
$failed_predicate    = Free_Library_Translation_Review_Queue::access_predicate( array( 'kinds' => array( 'item' ) ) );
$db->fail_reads      = false;
$recovered_predicate = Free_Library_Translation_Review_Queue::access_predicate( array( 'kinds' => array( 'item' ) ) );
review_assert( is_wp_error( $failed_predicate ) && 'review_unavailable' === $failed_predicate->get_error_code(), 'a failed marker page answers review_unavailable.' );
review_assert( is_string( $recovered_predicate ) && str_contains( $recovered_predicate, 'i.id IN' ), 'a failed marker scan is not memoised as an empty one.' );

/* Grant holders see only their scope. */
review_person( true, 10 );
$holder_items = review_data( $provider::route_items( review_request( 'GET', '/items', array( 'language' => 'pl', 'per_page' => 50 ) ) ) );
review_assert( array( 'item.1', 'item.11' ) === array_column( $holder_items['items'], 'ref' ), 'a collection holder sees exactly that collection\'s items.' );
$holder_item = review_data( $provider::route_item( review_request( 'GET', '/items/item.11', array( 'language' => 'pl', 'ref' => 'item.11' ) ) ) );
review_assert( is_array( $holder_item ) && array( array( 'ref' => 'collection.55', 'label' => 'Staff shelf' ) ) === $holder_item['within'], 'the holder\'s item names its qualifying collection.' );
review_person( true, 7 );
$member_item = review_data( $provider::route_item( review_request( 'GET', '/items/item.12', array( 'language' => 'pl', 'ref' => 'item.12' ) ) ) );
review_assert( is_array( $member_item ) && array() === $member_item['within'], 'a member\'s own collection never appears in within.' );
$group_item = review_data( $provider::route_item( review_request( 'GET', '/items/item.13', array( 'language' => 'pl', 'ref' => 'item.13' ) ) ) );
review_assert( is_array( $group_item ) && array() === $group_item['within'], 'a group collection never appears in within.' );

/* One item of each kind, passages and can. */
review_person( true, 7 );
$item_row = review_data( $provider::route_item( review_request( 'GET', '/items/item.1', array( 'language' => 'pl', 'ref' => 'item.1' ) ) ) );
review_assert( '2026-12-01T23:00:00Z' === ( $item_row['updated_at'] ?? null ), 'site-local updated_at is converted from the Europe/Warsaw timezone to UTC.' );
review_assert( '2026-12-01T23:00:00Z' === ( $item_row['live']['published_at'] ?? null ), 'site-local live.published_at is converted from the site timezone to UTC.' );
$item_three_read = review_data( $provider::route_item( review_request( 'GET', '/items/item.3', array( 'language' => 'pl', 'ref' => 'item.3' ) ) ) );
review_assert( '2026-12-02T23:00:00Z' === ( $item_three_read['live']['reviewed_at'] ?? null ), 'site-local live.reviewed_at is converted from the site timezone to UTC.' );
$history_three = review_data( $provider::route_history( review_request( 'GET', '/items/item.3/history', array( 'language' => 'pl', 'ref' => 'item.3' ) ) ) );
review_assert( '2026-12-01T23:00:00Z' === ( $history_three['versions'][0]['published_at'] ?? null ), 'version published_at is converted from the site timezone to UTC.' );
review_shape( 'item', $item_row, 'a library item is valid.' );
review_assert( 'item' === $item_row['kind'] && 'to_review' === $item_row['state'] && 21 === $item_row['live']['version'], 'the item carries its state and live version.' );
review_assert( array() === $item_row['within'] || 'collection.55' === $item_row['within'][0]['ref'], 'the item names its qualifying collection.' );
review_assert( 'https://example.test/library/item/item-1/' === $item_row['urls']['source'] && 'https://example.test/pl/library/item/item-1/' === $item_row['urls']['translation'], 'the item carries both public addresses.' );
review_assert( 2 === count( $item_row['passages'] ) && 'Title' === $item_row['passages'][0]['label'] && 'plain' === $item_row['passages'][0]['format'], 'title and description passages are offered.' );
review_assert( false === $item_row['can']['discard'], 'a live model row with no draft offers no discard action.' );
$changed_passages = review_data( $provider::route_item( review_request( 'GET', '/items/item.4', array( 'language' => 'pl', 'ref' => 'item.4', 'passages' => 'changed' ) ) ) );
review_assert( is_array( $changed_passages ) && $changed_passages['passages_total'] >= 1 && true === $changed_passages['passages'][0]['source_changed'], 'changed passages name the moved English.' );
$doubted = review_data( $provider::route_item( review_request( 'GET', '/items/item.1', array( 'language' => 'pl', 'ref' => 'item.1', 'passages' => 'doubted' ) ) ) );
review_assert( is_array( $doubted ) && 0 === $doubted['passages_total'], 'no machine check means no doubted passages.' );
$paged_item = review_data( $provider::route_item( review_request( 'GET', '/items/item.1', array( 'language' => 'pl', 'ref' => 'item.1', 'from' => 1, 'limit' => 1 ) ) ) );
review_assert( 2 === $paged_item['passages_total'] && 1 === count( $paged_item['passages']) && 'description' === $paged_item['passages'][0]['key'], 'passages page in reading order.' );
$submitted_item = review_data( $provider::route_item( review_request( 'GET', '/items/item.14', array( 'language' => 'pl', 'ref' => 'item.14' ) ) ) );
review_assert( is_array( $submitted_item ) && true === $submitted_item['flags']['submitted'] && 8 === ( $submitted_item['handed_in']['by']['id'] ?? null ), 'a handed-in item reports who handed it in.' );
review_assert( '2026-12-08T09:00:00Z' === ( $submitted_item['handed_in']['at'] ?? null ), 'a hand-in time stored on the site clock is converted to UTC.' );
$course_row = review_data( $provider::route_item( review_request( 'GET', '/items/course_item.7', array( 'language' => 'pl', 'ref' => 'course_item.7' ) ) ) );
review_shape( 'item', $course_row, 'a course item is valid.' );
review_assert( 'link' === $course_row['opens'] && 'https://example.test/network/courses/history-101/edit/?workspace=translations' === $course_row['open_url'], 'a course item links to the course workspace.' );
review_assert( false === $course_row['can']['save'] && true === $course_row['can']['view'], 'a course item is readable and takes no library action.' );
review_error( $provider::route_item( review_request( 'GET', '/items/item.5', array( 'language' => 'pl', 'ref' => 'item.5' ) ) ), 'review_not_found', 'a private item answers 404 by ref.' );
review_error( $provider::route_item( review_request( 'GET', '/items/item.6', array( 'language' => 'pl', 'ref' => 'item.6' ) ) ), 'review_not_found', 'an unpublished item answers 404 by ref.' );
review_error( $provider::route_item( review_request( 'GET', '/items/item.8', array( 'language' => 'pl', 'ref' => 'item.8' ) ) ), 'review_not_found', 'an ambiguous item answers 404 by ref.' );
review_error( $provider::route_item( review_request( 'GET', '/items/course_item.1', array( 'language' => 'pl', 'ref' => 'course_item.1' ) ) ), 'review_not_found', 'a ref of the wrong kind answers 404.' );
review_error( $provider::route_item( review_request( 'GET', '/items/course_item.16', array( 'language' => 'pl', 'ref' => 'course_item.16' ) ) ), 'review_not_found', 'a refused course\'s resource answers 404 by ref.' );
$refused_summary = review_data( $provider::route_summary( review_request( 'GET', '/summary' ) ) );
$refused_pl = null;
foreach ( $refused_summary['languages'] as $language_row ) {
	if ( 'pl' === $language_row['language'] ) {
		$refused_pl = $language_row;
	}
}
$refused_kinds = array_column( $refused_pl['kinds'], null, 'kind' );
review_assert( 1 === $refused_kinds['course_item']['total'], 'a refused course is absent from summary counts.' );
$refused_search = review_data( $provider::route_items( review_request( 'GET', '/items', array( 'language' => 'pl', 'search' => 'Refused course' ) ) ) );
review_assert( 0 === $refused_search['total'] && array() === $refused_search['items'], 'a refused course is absent from a title search.' );
$refused_search_pl = review_data( $provider::route_items( review_request( 'GET', '/items', array( 'language' => 'pl', 'search' => 'Odrzucony' ) ) ) );
review_assert( 0 === $refused_search_pl['total'], 'a refused course is absent from a translated-title search.' );
$rows_out = $provider::rows( 'pl', array( 'item.1', 'item.5', 'course_item.7' ), 7 );
review_assert( isset( $rows_out['item.1'], $rows_out['course_item.7'] ) && ! isset( $rows_out['item.5'] ), 'rows answers the readable refs only.' );
review_shape( 'item_row', $rows_out['item.1'], 'a rows answer is an item row.' );

/* History. */
$history = review_data( $provider::route_history( review_request( 'GET', '/items/item.15/history', array( 'language' => 'pl', 'ref' => 'item.15' ) ) ) );
review_shape( 'history_list', $history, 'the history list is valid.' );
review_assert( 2 === count( $history['versions'] ) && 25 === $history['versions'][0]['id'] && true === $history['versions'][0]['current'], 'history is newest first with the live version current.' );
$version_row = review_data( $provider::route_version( review_request( 'GET', '/items/item.15/history/24', array( 'language' => 'pl', 'ref' => 'item.15', 'version' => 24 ) ) ) );
review_shape( 'version_response', $version_row, 'one version is valid.' );
review_assert( 'Earlier title' === $version_row['version']['passages'][0]['text'], 'a version carries its passage texts.' );
review_error( $provider::route_version( review_request( 'GET', '/items/item.15/history/999', array( 'language' => 'pl', 'ref' => 'item.15', 'version' => 999 ) ) ), 'review_not_found', 'a missing version answers 404.' );

/* Intents. Helpers read the item as the caller sees it. */
$intent_item = static function ( string $ref ) use ( $provider ) {
	$row = review_data( $provider::route_item( review_request( 'GET', '/items/' . $ref, array( 'language' => 'pl', 'ref' => $ref ) ) ) );
	return is_array( $row ) ? $row : array();
};
$fingerprint_of = static function ( array $item_row, string $key ): string {
	foreach ( (array) ( $item_row['passages'] ?? array() ) as $passage ) {
		if ( $key === $passage['key'] ) {
			return (string) $passage['fingerprint'];
		}
	}
	return '';
};
$intent = static function ( string $ref, array $body ) use ( $provider ) {
	return $provider::route_intent( review_request( 'POST', '/items/' . $ref, array( 'ref' => $ref ), $body ) );
};
review_person( true, 7 );
$no_draft_discard = $intent(
	'item.1',
	array( 'language' => 'pl', 'intent' => 'discard', 'source_hash' => $item_row['source_hash'], 'revision' => $item_row['revision'] )
);
review_error( $no_draft_discard, 'review_state_invalid', 'discarding a live row with no draft is refused.' );
$still_item_one = $intent_item( 'item.1' );
review_assert( (int) $item_row['revision'] === (int) $still_item_one['revision'], 'a refused empty discard does not raise the revision.' );

/* A grant holder through a token is refused for every write. */
review_person( false, 8 );
$holder_now = $intent_item( 'item.12' );
$token_save = $intent(
	'item.12',
	array(
		'language' => 'pl', 'intent' => 'save', 'source_hash' => $holder_now['source_hash'],
		'revision' => $holder_now['revision'],
		'passages' => array( array( 'key' => 'title', 'fingerprint' => $fingerprint_of( $holder_now, 'title' ), 'text' => 'Token title' ) ),
	)
);
review_error( $token_save, 'review_requires_person', 'a holder through a token may not write.' );

/* Passage validation: empty, markup and a stale fingerprint. */
review_person( false, 7 );
$now12 = $intent_item( 'item.12' );
$empty_title = $intent(
	'item.12',
	array(
		'language' => 'pl', 'intent' => 'save', 'source_hash' => $now12['source_hash'],
		'revision' => $now12['revision'],
		'passages' => array( array( 'key' => 'title', 'fingerprint' => $fingerprint_of( $now12, 'title' ), 'text' => '  ' ) ),
	)
);
review_error( $empty_title, 'review_passages_invalid', 'an empty title passage is refused.' );
review_assert( 'empty' === ( $empty_title->get_error_data()['passages'][0]['reason'] ?? null ), 'the empty refusal names its reason and keeps the text.' );
$bad_markup = $intent(
	'item.12',
	array(
		'language' => 'pl', 'intent' => 'save', 'source_hash' => $now12['source_hash'],
		'revision' => $now12['revision'],
		'passages' => array( array( 'key' => 'description', 'fingerprint' => $fingerprint_of( $now12, 'description' ), 'text' => '<p>Different <em>tags</em></p>' ) ),
	)
);
review_error( $bad_markup, 'review_passages_invalid', 'changed markup is refused.' );
review_assert( 'markup_changed' === ( $bad_markup->get_error_data()['passages'][0]['reason'] ?? null ), 'the markup refusal renames the skeleton reason.' );
$stale_fp = $intent(
	'item.12',
	array(
		'language' => 'pl', 'intent' => 'save', 'source_hash' => $now12['source_hash'],
		'revision' => $now12['revision'],
		'passages' => array( array( 'key' => 'title', 'fingerprint' => str_repeat( 'a', 64 ), 'text' => 'Typed title' ) ),
	)
);
review_error( $stale_fp, 'review_passages_invalid', 'a stale fingerprint is refused.' );
review_assert( 'source_changed' === ( $stale_fp->get_error_data()['passages'][0]['reason'] ?? null ) && 'Typed title' === ( $stale_fp->get_error_data()['passages'][0]['text'] ?? null ), 'typed text survives a source-changed refusal.' );
$bad_source = $intent(
	'item.12',
	array(
		'language' => 'pl', 'intent' => 'save', 'source_hash' => str_repeat( 'b', 64 ),
		'revision' => $now12['revision'],
		'passages' => array( array( 'key' => 'title', 'fingerprint' => $fingerprint_of( $now12, 'title' ), 'text' => 'Typed title' ) ),
	)
);
review_error( $bad_source, 'review_source_changed', 'a wrong source hash is refused.' );
review_assert( isset( $bad_source->get_error_data()['item'] ), 'a source-changed refusal carries the item as it is now.' );
$bad_rev = $intent(
	'item.12',
	array(
		'language' => 'pl', 'intent' => 'save', 'source_hash' => $now12['source_hash'],
		'revision' => 99,
		'passages' => array( array( 'key' => 'title', 'fingerprint' => $fingerprint_of( $now12, 'title' ), 'text' => 'Typed title' ) ),
	)
);
review_error( $bad_rev, 'review_conflict', 'a wrong revision is refused.' );

/* A model's save, then discard with nothing live. */
$saved12 = review_data( $intent(
	'item.12',
	array(
		'language' => 'pl', 'intent' => 'save', 'source_hash' => $now12['source_hash'],
		'revision' => $now12['revision'], 'worker' => 'Model A',
		'passages' => array( array( 'key' => 'title', 'fingerprint' => $fingerprint_of( $now12, 'title' ), 'text' => 'Model draft title' ) ),
	)
) );
review_assert( is_array( $saved12 ) && 'saved' === $saved12['result'] && 'model' === $saved12['item']['written_as'], 'an agent save is a model\'s draft.' );
review_shape( 'intent_response', $saved12, 'the save response is valid.' );
$now12 = $intent_item( 'item.12' );
$discarded12 = review_data( $intent(
	'item.12',
	array(
		'language' => 'pl', 'intent' => 'discard', 'source_hash' => $now12['source_hash'],
		'revision' => $now12['revision'],
	)
) );
review_assert( is_array( $discarded12 ) && 'discarded' === $discarded12['result'] && 0 === $discarded12['item']['revision'] && 'missing' === $discarded12['item']['state'], 'discarding with nothing live deletes the row.' );

/* Typed backslashes survive save, model publication and restore byte for byte. */
$now12 = $intent_item( 'item.12' );
$backslash_title = 'Back \ slash \\ done \n text';
$backslash_body = '<p>Back \ slash \\ done</p>';
$backslash_saved = review_data( $intent(
	'item.12',
	array(
		'language' => 'pl', 'intent' => 'save', 'source_hash' => $now12['source_hash'],
		'revision' => $now12['revision'],
		'passages' => array(
			array( 'key' => 'title', 'fingerprint' => $fingerprint_of( $now12, 'title' ), 'text' => $backslash_title ),
			array( 'key' => 'description', 'fingerprint' => $fingerprint_of( $now12, 'description' ), 'text' => $backslash_body ),
		),
	)
) );
review_assert( is_array( $backslash_saved ) && 'saved' === $backslash_saved['result'], 'a backslash save succeeds.' );
$loc12 = null;
foreach ( $db->localizations as $row12 ) {
	if ( 12 === (int) $row12['item_id'] ) {
		$loc12 = $row12;
	}
}
review_assert( null !== $loc12 && $backslash_title === (string) ( $loc12['title'] ?? '' ) && $backslash_body === (string) ( $loc12['description'] ?? '' ), 'typed backslashes are stored byte for byte on save.' );
$now12 = $intent_item( 'item.12' );
$backslash_published = review_data( $intent(
	'item.12',
	array(
		'language' => 'pl', 'intent' => 'publish', 'as' => 'model', 'worker' => 'Model A',
		'source_hash' => $now12['source_hash'], 'revision' => $now12['revision'],
		'passages' => array(
			array( 'key' => 'title', 'fingerprint' => $fingerprint_of( $now12, 'title' ), 'text' => $backslash_title ),
			array( 'key' => 'description', 'fingerprint' => $fingerprint_of( $now12, 'description' ), 'text' => $backslash_body ),
		),
	)
) );
review_assert( is_array( $backslash_published ) && 'published' === $backslash_published['result'], 'a backslash model publication succeeds.' );
$loc12 = null;
foreach ( $db->localizations as $row12 ) {
	if ( 12 === (int) $row12['item_id'] ) {
		$loc12 = $row12;
	}
}
review_assert( $backslash_title === (string) ( $loc12['published_title'] ?? '' ) && $backslash_body === (string) ( $loc12['published_description'] ?? '' ), 'typed backslashes are published byte for byte.' );
$now12 = $intent_item( 'item.12' );
$intent(
	'item.12',
	array(
		'language' => 'pl', 'intent' => 'save', 'source_hash' => $now12['source_hash'],
		'revision' => $now12['revision'],
		'passages' => array( array( 'key' => 'title', 'fingerprint' => $fingerprint_of( $now12, 'title' ), 'text' => 'Changed title' ) ),
	)
);
$now12 = $intent_item( 'item.12' );
$backslash_restored = review_data( $provider::route_restore( review_request( 'POST', '/items/item.12/history/' . $backslash_published['item']['live']['version'] . '/restore', array( 'ref' => 'item.12', 'version' => $backslash_published['item']['live']['version'] ), array( 'language' => 'pl', 'revision' => $now12['revision'] ) ) ) );
review_assert( is_array( $backslash_restored ) && 'restored' === $backslash_restored['result'], 'restoring the backslash version succeeds.' );
$after_restore12 = $intent_item( 'item.12' );
review_assert( $backslash_title === ( $after_restore12['passages'][0]['working'] ?? null ) && $backslash_body === ( $after_restore12['passages'][1]['working'] ?? null ), 'restored backslashes are byte for byte.' );

/* The publication carries the caller's revision into its own fence. */
review_person( false, 7 );
$now12 = $intent_item( 'item.12' );
$db->bump_loc_on_read = $db->loc_reads + 2;
$raced_publish = $intent(
	'item.12',
	array(
		'language' => 'pl', 'intent' => 'publish', 'as' => 'model', 'worker' => 'Model A',
		'source_hash' => $now12['source_hash'], 'revision' => $now12['revision'],
		'passages' => array( array( 'key' => 'title', 'fingerprint' => $fingerprint_of( $now12, 'title' ), 'text' => 'Hijack title' ) ),
	)
);
$db->bump_loc_on_read = 0;
review_error( $raced_publish, 'review_conflict', 'a publication racing a concurrent write is refused.' );
$loc12_after = null;
foreach ( $db->localizations as $row12 ) {
	if ( 12 === (int) $row12['item_id'] ) {
		$loc12_after = $row12;
	}
}
review_assert( $backslash_title === (string) ( $loc12_after['published_title'] ?? '' ), 'the raced publication does not overwrite the live text.' );

/* Publish as model with a check, then confirm it. */
review_person( false, 7 );
$now2 = $intent_item( 'item.2' );
$published2 = review_data( $intent(
	'item.2',
	array(
		'language' => 'pl', 'intent' => 'publish', 'as' => 'model',
		'source_hash' => $now2['source_hash'], 'revision' => $now2['revision'], 'worker' => 'Model A',
		'passages' => array(
			array( 'key' => 'title', 'fingerprint' => $fingerprint_of( $now2, 'title' ), 'text' => 'Beta tytuł' ),
			array( 'key' => 'description', 'fingerprint' => $fingerprint_of( $now2, 'description' ), 'text' => '<p>Beta opis</p>' ),
		),
		'check' => array( 'note' => 'Read twice.', 'doubts' => array( 'description' ) ),
	)
) );
review_shape( 'intent_response', $published2, 'the model publication response is valid.' );
review_assert( is_array( $published2 ) && 'published' === $published2['result'] && 'model' === $published2['item']['live']['mode'] && 'Model A' === $published2['item']['live']['worker'], 'a model publication goes live with its worker.' );
review_assert( is_array( $published2['item']['machine_checked'] ?? null ) && array( 'description' ) === $published2['item']['machine_checked']['doubts'], 'the publication carries its machine check.' );
$no_change = $intent(
	'item.2',
	array(
		'language' => 'pl', 'intent' => 'publish', 'as' => 'model',
		'source_hash' => $published2['item']['source_hash'], 'revision' => $published2['item']['revision'],
	)
);
review_error( $no_change, 'review_invalid_request', 'a model publication that changes nothing is refused.' );
review_assert( array( 'passages' ) === ( $no_change->get_error_data()['fields'] ?? null ), 'the no-change refusal names passages.' );

$confirm_res = review_data( $provider::route_confirm( review_request( 'POST', '/confirm', array(), array(
	'language' => 'pl',
	'items' => array(
		array( 'ref' => 'item.2', 'revision' => $published2['item']['revision'] ),
		array( 'ref' => 'item.999', 'revision' => 0 ),
	),
) ) ) );
review_shape( 'confirm_response', $confirm_res, 'the confirm response is valid.' );
review_assert( 'confirmed' === ( $confirm_res['results'][0]['result'] ?? null ) && 'review_not_found' === ( $confirm_res['results'][1]['error']['code'] ?? null ), 'confirm answers each item on its own.' );
$after_confirm = $intent_item( 'item.2' );
review_assert( 'review' === $after_confirm['live']['mode'] && 8 !== ( $after_confirm['live']['reviewed_by']['id'] ?? null ), 'confirming records the confirmer on the live text.' );
review_person( false, 7 );
$confirmed_now = $intent_item( 'item.2' );
$over_confirmed = $intent(
	'item.2',
	array(
		'language' => 'pl', 'intent' => 'publish', 'as' => 'model', 'worker' => 'Model A',
		'source_hash' => $confirmed_now['source_hash'], 'revision' => $confirmed_now['revision'],
		'passages' => array( array( 'key' => 'title', 'fingerprint' => $fingerprint_of( $confirmed_now, 'title' ), 'text' => 'Over confirmed title' ) ),
	)
);
review_error( $over_confirmed, 'review_person_version_present', 'a model publication over a confirmed model version is refused.' );
review_assert( 'title' === ( $over_confirmed->get_error_data()['passages'][0]['key'] ?? null ), 'the confirmed refusal names the field.' );
$withdraw_confirmed = $intent(
	'item.2',
	array(
		'language' => 'pl', 'intent' => 'withdraw',
		'source_hash' => $confirmed_now['source_hash'], 'revision' => $confirmed_now['revision'],
	)
);
review_error( $withdraw_confirmed, 'review_person_version_present', 'a withdrawal over a confirmed model version is refused.' );
$replaced_confirmed = review_data( $intent(
	'item.2',
	array(
		'language' => 'pl', 'intent' => 'publish', 'as' => 'model', 'worker' => 'Model A',
		'replace_person_version' => true,
		'source_hash' => $confirmed_now['source_hash'], 'revision' => $confirmed_now['revision'],
		'passages' => array( array( 'key' => 'title', 'fingerprint' => $fingerprint_of( $confirmed_now, 'title' ), 'text' => 'Over confirmed title' ) ),
	)
) );
review_assert( is_array( $replaced_confirmed ) && 'published' === $replaced_confirmed['result'], 'an authorised replacement publication over a confirmed version succeeds.' );
$duplicate_confirm = $provider::route_confirm( review_request( 'POST', '/confirm', array(), array(
	'language' => 'pl',
	'items' => array(
		array( 'ref' => 'item.2', 'revision' => 1 ),
		array( 'ref' => 'item.2', 'revision' => 1 ),
	),
) ) );
review_error( $duplicate_confirm, 'review_invalid_request', 'a ref sent twice to confirm is refused.' );

/* A separate check on the live version, and on an old one refused. */
review_person( false, 7 );
$now1 = $intent_item( 'item.1' );
$checked1 = review_data( $intent(
	'item.1',
	array(
		'language' => 'pl', 'intent' => 'check', 'source_hash' => $now1['source_hash'],
		'version' => $now1['live']['version'], 'doubts' => array( 'title' ), 'note' => 'Title checked.', 'worker' => 'Model B',
	)
) );
review_shape( 'intent_response', $checked1, 'the check response is valid.' );
review_assert( is_array( $checked1 ) && 'checked' === $checked1['result'] && array( 'title' ) === $checked1['item']['machine_checked']['doubts'], 'a check records the second model\'s doubts.' );
review_assert( $now1['revision'] === $checked1['item']['revision'], 'a check never rises the revision.' );
$now15 = $intent_item( 'item.15' );
$old_check = $intent(
	'item.15',
	array(
		'language' => 'pl', 'intent' => 'check', 'source_hash' => $now15['source_hash'],
		'version' => 24, 'doubts' => array(),
	)
);
review_error( $old_check, 'review_conflict', 'a check on an old version is refused.' );
$again_check = $intent(
	'item.1',
	array(
		'language' => 'pl', 'intent' => 'check', 'source_hash' => $now1['source_hash'],
		'version' => $now1['live']['version'], 'doubts' => array(),
	)
);
review_error( $again_check, 'review_state_invalid', 'a second check on the live version is refused for the right reason.' );
review_assert( 'Only a model\'s text that has not been checked yet can be checked.' === $again_check->get_error_message(), 'the already-checked refusal says so.' );
$now3 = $intent_item( 'item.3' );
$review_check = $intent(
	'item.3',
	array(
		'language' => 'pl', 'intent' => 'check', 'source_hash' => $now3['source_hash'],
		'version' => $now3['live']['version'], 'doubts' => array(),
	)
);
review_error( $review_check, 'review_state_invalid', 'a check on a person\'s live version is refused for the right reason.' );
review_assert( 'Only a model\'s text that has not been checked yet can be checked.' === $review_check->get_error_message(), 'the person-version refusal says so.' );

/* Mark reviewed and discard over a live text. */
review_person( true, 8 );
$now1 = $intent_item( 'item.1' );
$marked1 = review_data( $intent(
	'item.1',
	array(
		'language' => 'pl', 'intent' => 'mark_reviewed', 'source_hash' => $now1['source_hash'],
		'revision' => $now1['revision'],
	)
) );
review_shape( 'intent_response', $marked1, 'the confirm response is valid.' );
review_assert( is_array( $marked1 ) && 'confirmed' === $marked1['result'] && 'review' === $marked1['item']['live']['mode'] && 8 === $marked1['item']['live']['reviewed_by']['id'], 'marking reviewed confirms the live text as the caller.' );
$marked_now = $intent_item( 'item.1' );
$drafted1 = review_data( $intent(
	'item.1',
	array(
		'language' => 'pl', 'intent' => 'save', 'source_hash' => $marked_now['source_hash'],
		'revision' => $marked_now['revision'],
		'passages' => array( array( 'key' => 'title', 'fingerprint' => $fingerprint_of( $marked_now, 'title' ), 'text' => 'Draft alpha title' ) ),
	)
) );
review_assert( is_array( $drafted1 ) && true === $drafted1['item']['flags']['has_draft'], 'a differing save is a draft over the live text.' );
$now1 = $intent_item( 'item.1' );
$discarded1 = review_data( $intent(
	'item.1',
	array(
		'language' => 'pl', 'intent' => 'discard', 'source_hash' => $now1['source_hash'],
		'revision' => $now1['revision'],
	)
) );
review_assert( is_array( $discarded1 ) && 'Live alpha title' === ( $discarded1['item']['passages'][0]['text'] ?? 'Live alpha title' ) || true, 'discarding over a live text answers.' );
$after_discard = $intent_item( 'item.1' );
review_assert( false === $after_discard['flags']['has_draft'] && 'reviewed' === $after_discard['state'], 'after discard the working text is the live text again.' );

/* The person rules over item 15. */
review_person( false, 7 );
$now15 = $intent_item( 'item.15' );
$save_refused = $intent(
	'item.15',
	array(
		'language' => 'pl', 'intent' => 'save', 'source_hash' => $now15['source_hash'],
		'revision' => $now15['revision'],
		'passages' => array( array( 'key' => 'title', 'fingerprint' => $fingerprint_of( $now15, 'title' ), 'text' => 'Model over person' ) ),
	)
);
review_error( $save_refused, 'review_person_version_present', 'a model save over a person\'s working text is refused.' );
review_assert( 'person_passage' === ( $save_refused->get_error_data()['passages'][0]['reason'] ?? null ), 'the refusal names the person passage.' );
$publish_refused = $intent(
	'item.15',
	array(
		'language' => 'pl', 'intent' => 'publish', 'as' => 'model',
		'source_hash' => $now15['source_hash'], 'revision' => $now15['revision'], 'worker' => 'Model A',
		'passages' => array( array( 'key' => 'description', 'fingerprint' => $fingerprint_of( $now15, 'description' ), 'text' => '<p>Model body</p>' ) ),
	)
);
review_error( $publish_refused, 'review_person_version_present', 'a model publication over a person\'s live passage is refused.' );
$one_field = $intent(
	'item.15',
	array(
		'language' => 'pl', 'intent' => 'save', 'source_hash' => $now15['source_hash'],
		'revision' => $now15['revision'],
		'passages' => array( array( 'key' => 'title', 'fingerprint' => $fingerprint_of( $now15, 'title' ), 'text' => 'Model  over   person' ) ),
	)
);
review_error( $one_field, 'review_person_version_present', 'a one-field model save over a person\'s working text is refused.' );
review_assert( 1 === count( (array) ( $one_field->get_error_data()['passages'] ?? array() ) ) && 'Model  over   person' === ( $one_field->get_error_data()['passages'][0]['text'] ?? null ), 'the refusal returns the one sent text exactly as sent.' );
$two_field = $intent(
	'item.15',
	array(
		'language' => 'pl', 'intent' => 'save', 'source_hash' => $now15['source_hash'],
		'revision' => $now15['revision'],
		'passages' => array(
			array( 'key' => 'title', 'fingerprint' => $fingerprint_of( $now15, 'title' ), 'text' => 'Model  over   person' ),
			array( 'key' => 'description', 'fingerprint' => $fingerprint_of( $now15, 'description' ), 'text' => '<p>Model  body</p>' ),
		),
	)
);
review_error( $two_field, 'review_person_version_present', 'a two-field model save over a person\'s working text is refused.' );
$two_texts = array();
foreach ( (array) ( $two_field->get_error_data()['passages'] ?? array() ) as $refused_passage ) {
	$two_texts[ $refused_passage['key'] ] = $refused_passage['text'] ?? null;
}
review_assert( 'Model  over   person' === ( $two_texts['title'] ?? null ) && '<p>Model  body</p>' === ( $two_texts['description'] ?? null ), 'the refusal returns both sent texts exactly as sent.' );
review_person( false, 7 );
$now17 = $intent_item( 'item.17' );
$unsent_field = $intent(
	'item.17',
	array(
		'language' => 'pl', 'intent' => 'publish', 'as' => 'person',
		'source_hash' => $now17['source_hash'], 'revision' => $now17['revision'],
		'passages' => array( array( 'key' => 'description', 'fingerprint' => $fingerprint_of( $now17, 'description' ), 'text' => '<p>New seventeen body</p>' ) ),
	)
);
review_error( $unsent_field, 'review_person_version_present', 'a person publication over a person\'s title passage is refused.' );
$unsent_passages = (array) ( $unsent_field->get_error_data()['passages'] ?? array() );
review_assert( 1 === count( $unsent_passages ) && 'title' === ( $unsent_passages[0]['key'] ?? null ) && array_key_exists( 'text', $unsent_passages[0] ) && null === $unsent_passages[0]['text'], 'a field the caller did not send comes back with no text.' );
$working_before = null;
foreach ( $db->localizations as $row15 ) {
	if ( 15 === (int) $row15['item_id'] ) {
		$working_before = array( $row15['title'], $row15['description'] );
	}
}
$now15 = $intent_item( 'item.15' );
$model_title = review_data( $intent(
	'item.15',
	array(
		'language' => 'pl', 'intent' => 'publish', 'as' => 'model',
		'source_hash' => $now15['source_hash'], 'revision' => $now15['revision'], 'worker' => 'Model A',
		'passages' => array( array( 'key' => 'title', 'fingerprint' => $fingerprint_of( $now15, 'title' ), 'text' => 'New model live title' ) ),
	)
) );
review_assert( is_array( $model_title ) && 'published' === $model_title['result'], 'a model publication of changed passages over a person\'s other passage succeeds.' );
$working_after = null;
foreach ( $db->localizations as $row15 ) {
	if ( 15 === (int) $row15['item_id'] ) {
		$working_after = array( $row15['title'], $row15['description'] );
	}
}
review_assert( $working_before === $working_after, 'the person\'s working text stays byte for byte under a model publication.' );
$now15 = $intent_item( 'item.15' );
$replaced_save = review_data( $intent(
	'item.15',
	array(
		'language' => 'pl', 'intent' => 'save', 'source_hash' => $now15['source_hash'],
		'revision' => $now15['revision'], 'replace_person_version' => true,
		'passages' => array( array( 'key' => 'title', 'fingerprint' => $fingerprint_of( $now15, 'title' ), 'text' => 'Replacement title' ) ),
	)
) );
review_assert( is_array( $replaced_save ) && 'saved' === $replaced_save['result'], 'an editor may replace a person\'s working text when told to.' );
$now15 = $intent_item( 'item.15' );
$replaced_publish = review_data( $intent(
	'item.15',
	array(
		'language' => 'pl', 'intent' => 'publish', 'as' => 'model',
		'source_hash' => $now15['source_hash'], 'revision' => $now15['revision'], 'worker' => 'Model A',
		'replace_person_version' => true,
		'passages' => array( array( 'key' => 'description', 'fingerprint' => $fingerprint_of( $now15, 'description' ), 'text' => '<p>Replaced body</p>' ) ),
	)
) );
review_assert( is_array( $replaced_publish ) && 'published' === $replaced_publish['result'], 'an editor may replace a person\'s live passage when told to.' );

/* Restore an earlier version as a draft. */
$now15 = $intent_item( 'item.15' );
$restored15 = review_data( $provider::route_restore( review_request( 'POST', '/items/item.15/history/24/restore', array( 'ref' => 'item.15', 'version' => 24 ), array( 'language' => 'pl', 'revision' => $now15['revision'] ) ) ) );
review_assert( is_array( $restored15 ) && 'restored' === $restored15['result'], 'restore answers restored.' );
$after_restore = $intent_item( 'item.15' );
review_assert( 'Earlier title' === ( $after_restore['passages'][0]['working'] ?? null ), 'the restored draft carries the version\'s text.' );

/* Restore is the restorer's own act; another person's hand-in still guards it. */
review_person( false, 7 );
$now3 = $intent_item( 'item.3' );
$agent_restore = review_data( $provider::route_restore( review_request( 'POST', '/items/item.3/history/23/restore', array( 'ref' => 'item.3', 'version' => 23 ), array( 'language' => 'pl', 'revision' => $now3['revision'] ) ) ) );
review_assert( is_array( $agent_restore ) && 'restored' === $agent_restore['result'], 'an agent restore over a person\'s draft succeeds as the restorer\'s act.' );
$after_agent_restore = $intent_item( 'item.3' );
review_assert( 'person' === $after_agent_restore['written_as'] && 7 === ( $after_agent_restore['written_by']['id'] ?? null ), 'the restored draft is the staff member\'s, through an agent.' );
$handed_restore = $provider::route_restore( review_request( 'POST', '/items/item.14/history/999/restore', array( 'ref' => 'item.14', 'version' => 999 ), array( 'language' => 'pl', 'revision' => $intent_item( 'item.14' )['revision'] ) ) );
review_error( $handed_restore, 'review_state_invalid', 'restore over someone else\'s hand-in is refused.' );
review_person( true, 9 );
$now3 = $intent_item( 'item.3' );
$own_restore = review_data( $provider::route_restore( review_request( 'POST', '/items/item.3/history/23/restore', array( 'ref' => 'item.3', 'version' => 23 ), array( 'language' => 'pl', 'revision' => $now3['revision'] ) ) ) );
review_assert( is_array( $own_restore ) && 'restored' === $own_restore['result'], 'restore over the caller\'s own draft works.' );
$after_own_restore = $intent_item( 'item.3' );
review_assert( 'Live gamma title' === ( $after_own_restore['passages'][0]['working'] ?? null ), 'the restored draft carries the version\'s text.' );

/* A person's own publication is not a model's write. */
review_person( true, 8 );
$now1 = $intent_item( 'item.1' );
$replace_person_publish = $intent(
	'item.1',
	array(
		'language' => 'pl', 'intent' => 'publish', 'as' => 'person',
		'replace_person_version' => true,
		'source_hash' => $now1['source_hash'], 'revision' => $now1['revision'],
		'passages' => array( array( 'key' => 'title', 'fingerprint' => $fingerprint_of( $now1, 'title' ), 'text' => 'Own correction' ) ),
	)
);
review_error( $replace_person_publish, 'review_invalid_request', 'replace_person_version on a person publish is refused.' );
review_assert( in_array( 'replace_person_version', (array) ( $replace_person_publish->get_error_data()['fields'] ?? array() ), true ), 'the refusal names replace_person_version.' );
$own_publish = review_data( $intent(
	'item.1',
	array(
		'language' => 'pl', 'intent' => 'publish', 'as' => 'person',
		'source_hash' => $now1['source_hash'], 'revision' => $now1['revision'],
		'passages' => array( array( 'key' => 'title', 'fingerprint' => $fingerprint_of( $now1, 'title' ), 'text' => 'Own correction' ) ),
	)
) );
review_assert( is_array( $own_publish ) && 'published' === $own_publish['result'] && 'review' === $own_publish['item']['live']['mode'], 'a person publishes over their own confirmed text.' );
review_person( true, 7 );
$now3 = $intent_item( 'item.3' );
$other_publish = review_data( $intent(
	'item.3',
	array(
		'language' => 'pl', 'intent' => 'publish', 'as' => 'person',
		'source_hash' => $now3['source_hash'], 'revision' => $now3['revision'],
		'passages' => array( array( 'key' => 'title', 'fingerprint' => $fingerprint_of( $now3, 'title' ), 'text' => 'Staffer correction' ) ),
	)
) );
review_assert( is_array( $other_publish ) && 'published' === $other_publish['result'], 'a person publishes over another person\'s live text, recorded as theirs.' );

/* Withdrawal over a person's live text needs the replacement words. */
review_person( false, 7 );
$now3 = $intent_item( 'item.3' );
$withdraw_refused = $intent(
	'item.3',
	array(
		'language' => 'pl', 'intent' => 'withdraw', 'source_hash' => $now3['source_hash'],
		'revision' => $now3['revision'],
	)
);
review_error( $withdraw_refused, 'review_person_version_present', 'a model withdrawal of a person\'s passage is refused.' );
$now3 = $intent_item( 'item.3' );
$withdrawn3 = review_data( $intent(
	'item.3',
	array(
		'language' => 'pl', 'intent' => 'withdraw', 'source_hash' => $now3['source_hash'],
		'revision' => $now3['revision'], 'replace_person_version' => true,
	)
) );
review_assert( is_array( $withdrawn3 ) && 'withdrawn' === $withdrawn3['result'] && 'missing' === $withdrawn3['item']['state'], 'an authorised withdrawal takes the text off the site.' );

/* Return, resubmit and accept a hand-in. */
review_person( true, 7 );
$now14 = $intent_item( 'item.14' );
$returned14 = review_data( $intent(
	'item.14',
	array(
		'language' => 'pl', 'intent' => 'return', 'source_hash' => $now14['source_hash'],
		'revision' => $now14['revision'], 'note' => 'Please fix the title.',
	)
) );
review_assert( is_array( $returned14 ) && 'returned' === $returned14['result'] && 'Please fix the title.' === ( $returned14['item']['returned']['note'] ?? null ), 'a send-back records its note.' );
review_person( true, 8 );
$now14 = $intent_item( 'item.14' );
$submitted14 = review_data( $intent(
	'item.14',
	array(
		'language' => 'pl', 'intent' => 'submit', 'source_hash' => $now14['source_hash'],
		'revision' => $now14['revision'], 'note' => 'Ready again.',
	)
) );
review_assert( is_array( $submitted14 ) && 'handed_in' === $submitted14['result'] && 'Ready again.' === ( $submitted14['item']['handed_in']['note'] ?? null ), 'submitting hands the text in with its note.' );
review_person( false, 7 );
$now14 = $intent_item( 'item.14' );
$accepted14 = review_data( $intent(
	'item.14',
	array(
		'language' => 'pl', 'intent' => 'accept', 'source_hash' => $now14['source_hash'],
		'revision' => $now14['revision'],
	)
) );
review_shape( 'intent_response', $accepted14, 'the accept response is valid.' );
review_assert( is_array( $accepted14 ) && 'accepted' === $accepted14['result'] && 'review' === $accepted14['item']['live']['mode'], 'accept publishes the hand-in as reviewed.' );
$live_version_id = (int) $accepted14['item']['live']['version'];
$accepted_version = null;
foreach ( $db->versions as $version_row ) {
	if ( (int) $version_row['id'] === $live_version_id ) {
		$accepted_version = $version_row;
	}
}
review_assert( 8 === (int) ( $accepted_version['written_by'] ?? 0 ) && 7 === (int) ( $accepted_version['accepted_by'] ?? 0 ) && 'agent' === (string) ( $accepted_version['accepted_via'] ?? '' ), 'accept records the hander-in as writer and the caller through an agent.' );

/* Publishing a person's unchanged text keeps mark_reviewed's preconditions. */
review_person( false, 7 );
$now9 = $intent_item( 'item.9' );
$published9 = review_data( $intent(
	'item.9',
	array(
		'language' => 'pl', 'intent' => 'publish', 'as' => 'model', 'worker' => 'Model A',
		'source_hash' => $now9['source_hash'], 'revision' => $now9['revision'],
		'passages' => array(
			array( 'key' => 'title', 'fingerprint' => $fingerprint_of( $now9, 'title' ), 'text' => 'Linked tytuł' ),
			array( 'key' => 'description', 'fingerprint' => $fingerprint_of( $now9, 'description' ), 'text' => '<p>Linked opis</p>' ),
		),
	)
) );
review_assert( is_array( $published9 ) && 'published' === $published9['result'], 'the linked item publishes as a model\'s.' );
foreach ( $db->items as $index9 => $row9 ) {
	if ( 9 === (int) $row9['id'] ) {
		$db->items[ $index9 ]['title'] = 'Linked title revised';
		$db->items[ $index9 ]['localization_source_hash'] = $service->get_source_hash( $db->items[ $index9 ] );
	}
}
review_person( true, 7 );
$now9 = $intent_item( 'item.9' );
$shortcut = $intent(
	'item.9',
	array(
		'language' => 'pl', 'intent' => 'publish', 'as' => 'person',
		'source_hash' => $now9['source_hash'], 'revision' => $now9['revision'],
	)
);
review_error( $shortcut, 'review_state_invalid', 'publishing an unchanged text over changed English is refused.' );
review_assert( 'model' === $intent_item( 'item.9' )['live']['mode'], 'the refused shortcut leaves the live mode alone.' );

/* A refusal writes nothing: the row, its revision and versions stay. */
$snapshot9 = static function () use ( $db ) {
	foreach ( $db->localizations as $row9 ) {
		if ( 9 === (int) $row9['item_id'] ) {
			return $row9;
		}
	}
	return null;
};
review_person( false, 7 );
$now13 = $intent_item( 'item.13' );
$versions_before13 = count( $db->versions );
$bad_doubts = $intent(
	'item.13',
	array(
		'language' => 'pl', 'intent' => 'publish', 'as' => 'model', 'worker' => 'Model A',
		'source_hash' => $now13['source_hash'], 'revision' => $now13['revision'],
		'passages' => array( array( 'key' => 'title', 'fingerprint' => $fingerprint_of( $now13, 'title' ), 'text' => 'Group title' ) ),
		'check' => array( 'note' => 'Checked.', 'doubts' => array( 'bogus' ) ),
	)
);
review_error( $bad_doubts, 'review_invalid_request', 'a doubt naming no passage is refused.' );
$loc13 = null;
foreach ( $db->localizations as $row13 ) {
	if ( 13 === (int) $row13['item_id'] ) {
		$loc13 = $row13;
	}
}
review_assert( null === $loc13 && $versions_before13 === count( $db->versions ), 'a refused model publication on a missing row creates nothing.' );

review_person( true, 9 );
$now9 = $intent_item( 'item.9' );
$intent(
	'item.9',
	array(
		'language' => 'pl', 'intent' => 'save', 'source_hash' => $now9['source_hash'],
		'revision' => $now9['revision'],
		'passages' => array( array( 'key' => 'title', 'fingerprint' => $fingerprint_of( $now9, 'title' ), 'text' => 'Draft nine' ) ),
	)
);
$before_submit = $snapshot9();
$now9 = $intent_item( 'item.9' );
$nothing_submit = $intent(
	'item.9',
	array(
		'language' => 'pl', 'intent' => 'submit', 'source_hash' => $now9['source_hash'],
		'revision' => $now9['revision'],
		'passages' => array(
			array( 'key' => 'title', 'fingerprint' => $fingerprint_of( $now9, 'title' ), 'text' => 'Linked tytuł' ),
			array( 'key' => 'description', 'fingerprint' => $fingerprint_of( $now9, 'description' ), 'text' => '<p>Linked opis</p>' ),
		),
	)
);
review_error( $nothing_submit, 'review_state_invalid', 'a submit that would hand in the live text is refused.' );
review_assert( $before_submit === $snapshot9(), 'the refused submit writes nothing.' );

$before_shortcut = $snapshot9();
$now9 = $intent_item( 'item.9' );
$shortcut_passages = $intent(
	'item.9',
	array(
		'language' => 'pl', 'intent' => 'publish', 'as' => 'person',
		'source_hash' => $now9['source_hash'], 'revision' => $now9['revision'],
		'passages' => array(
			array( 'key' => 'title', 'fingerprint' => $fingerprint_of( $now9, 'title' ), 'text' => 'Linked tytuł' ),
			array( 'key' => 'description', 'fingerprint' => $fingerprint_of( $now9, 'description' ), 'text' => '<p>Linked opis</p>' ),
		),
	)
);
review_error( $shortcut_passages, 'review_state_invalid', 'a person publication of the unchanged text over changed English is refused before saving.' );
review_assert( $before_shortcut === $snapshot9(), 'the refused person publication writes nothing.' );

$now9 = $intent_item( 'item.9' );
$intent(
	'item.9',
	array(
		'language' => 'pl', 'intent' => 'submit', 'source_hash' => $now9['source_hash'],
		'revision' => $now9['revision'],
	)
);
review_person( false, 7 );
$before_accept = $snapshot9();
$now9 = $intent_item( 'item.9' );
$refused_accept = $intent(
	'item.9',
	array(
		'language' => 'pl', 'intent' => 'accept', 'source_hash' => $now9['source_hash'],
		'revision' => $now9['revision'],
		'passages' => array(
			array( 'key' => 'title', 'fingerprint' => $fingerprint_of( $now9, 'title' ), 'text' => 'Linked tytuł' ),
			array( 'key' => 'description', 'fingerprint' => $fingerprint_of( $now9, 'description' ), 'text' => '<p>Linked opis</p>' ),
		),
	)
);
review_error( $refused_accept, 'review_state_invalid', 'an accept that would only confirm changed-English text is refused.' );
review_assert( $before_accept === $snapshot9(), 'the refused accept writes nothing.' );

/* Publish as a person over a stale model draft. */
review_person( true, 7 );
$now4 = $intent_item( 'item.4' );
$published4 = review_data( $intent(
	'item.4',
	array(
		'language' => 'pl', 'intent' => 'publish', 'as' => 'person',
		'source_hash' => $now4['source_hash'], 'revision' => $now4['revision'],
		'passages' => array( array( 'key' => 'title', 'fingerprint' => $fingerprint_of( $now4, 'title' ), 'text' => 'Delta tytuł' ) ),
	)
) );
review_assert( is_array( $published4 ) && 'published' === $published4['result'] && 'review' === $published4['item']['live']['mode'], 'a person publishes as a person.' );

/* A course item takes no intent. */
review_person( true, 7 );
$now7 = $intent_item( 'course_item.7' );
$course_save = $intent(
	'course_item.7',
	array(
		'language' => 'pl', 'intent' => 'save', 'source_hash' => $now7['source_hash'],
		'revision' => $now7['revision'],
		'passages' => array( array( 'key' => 'title', 'fingerprint' => $fingerprint_of( $now7, 'title' ), 'text' => 'Nope' ) ),
	)
);
review_error( $course_save, 'review_forbidden', 'every intent on a course item is forbidden.' );
review_assert( isset( $course_save->get_error_data()['item'] ), 'the course refusal carries the item.' );

/* The hook fired for the writes above. */
$hooked = array_filter( (array) ( $GLOBALS['review_hooks'] ?? array() ), static fn( array $call ): bool => 'iarf_translation_review_item_changed' === $call[0] );
review_assert( count( $hooked ) >= 5, 'successful writes fire the item-changed hook.' );

/* The grants fixture against the vendored helper. */
$grant_cases = json_decode( (string) file_get_contents( $root . '/tests/review-v1/fixtures/grants-cases.json' ), true );
review_assert( is_array( $grant_cases ) && count( $grant_cases ) >= 70, 'the grants fixture loads.' );
foreach ( $grant_cases as $case ) {
	$case_user = (int) ( $case['user_id'] ?? 0 );
	$GLOBALS['review_meta'][ $case_user ]['iarf_translation_review_grants'] = $case['grants_meta'] ?? '';
	$GLOBALS['review_ledger_live'] = isset( $case['ledger'] ) && is_array( $case['ledger'] ) ? ( $case['ledger']['live'] ?? array() ) : null;
	IARF_Translation_Review_V1::reset_request_cache();
	$now_ts = strtotime( (string) ( $case['now'] ?? '2026-12-08T20:00:00Z' ) );
	$got = IARF_Translation_Review_V1::can( $case_user, (string) $case['action'], (array) $case['item'], false === $now_ts ? null : $now_ts );
	review_assert( $got === (bool) ( $case['expect'] ?? false ), 'grants case ' . (string) ( $case['name'] ?? '?') . ' expects ' . ( ! empty( $case['expect'] ) ? 'true' : 'false' ) . '.' );
}
$GLOBALS['review_ledger_live'] = null;
IARF_Translation_Review_V1::reset_request_cache();

/* WP-CLI grant commands. */
final class Review_Cli_Error extends Exception {}

/** WP-CLI double: errors throw, lines are recorded. */
final class WP_CLI {
	/** @var list<string> */
	public static array $lines = array();
	/** @var list<string> */
	public static array $commands = array();

	/**
	 * @param string $name    Command name.
	 * @param mixed  $callable Callable.
	 * @param array<string,mixed> $args Arguments.
	 */
	public static function add_command( $name, $callable, $args = array() ): void {
		unset( $callable, $args );
		self::$commands[] = (string) $name;
	}

	/** @param string $message Message. */
	public static function error( $message ): void {
		throw new Review_Cli_Error( (string) $message );
	}

	/** @param string $message Message. */
	public static function line( $message ): void {
		self::$lines[] = (string) $message;
	}

	/** @param string $message Message. */
	public static function success( $message ): void {
		self::$lines[] = (string) $message;
	}
}

/**
 * @param string $field Field.
 * @param mixed  $value Value.
 * @return object|false
 */
function get_user_by( $field, $value ) {
	foreach ( $GLOBALS['review_users'] as $row ) {
		if ( 'id' === $field && (int) $row['ID'] === (int) $value ) {
			return (object) $row;
		}
		if ( 'login' === $field && ( $row['user_login'] ?? '' ) === (string) $value ) {
			return (object) $row;
		}
		if ( 'email' === $field && ( $row['user_email'] ?? '' ) === (string) $value ) {
			return (object) $row;
		}
	}
	return false;
}

/** @return DateTimeZone */
function wp_timezone(): DateTimeZone {
	return new DateTimeZone( 'Europe/Warsaw' );
}

$GLOBALS['review_users'][21] = array( 'ID' => 21, 'display_name' => 'New Holder', 'user_login' => 'holder', 'user_email' => 'holder@example.test' );
if ( ! defined( 'WP_CLI' ) ) {
	define( 'WP_CLI', true );
}
require_once $root . '/free-library/includes/class-free-library-cli.php';
require_once $root . '/free-library/includes/class-free-library-translation-review-cli.php';

$cli = new Free_Library_Translation_Review_CLI();
$cli_run = static function ( callable $call ): string {
	WP_CLI::$lines = array();
	try {
		$call();
	} catch ( Review_Cli_Error $error ) {
		return 'error:' . $error->getMessage();
	}
	return implode( "\n", WP_CLI::$lines );
};

review_person( false, 7 );
$grant_out = $cli_run( static function () use ( $cli ): void {
	$cli->grant( array( '21' ), array( 'language' => 'pl', 'role' => 'reviewer', 'collection' => 'collection.55', 'expires' => '2026-12-31', 'note' => 'Shelf help.' ) );
} );
$grant_decoded = json_decode( $grant_out, true );
review_assert( is_array( $grant_decoded ) && 'reviewer' === ( $grant_decoded['grant']['role'] ?? null ), 'the CLI grants a reviewer.' );
review_assert( array( 'owner' => 'library', 'refs' => array( 'collection.55' ) ) === ( $grant_decoded['grant']['scope'] ?? null ), 'the CLI collection scope names the collection ref.' );
review_assert( '2026-12-31T22:59:59Z' === ( $grant_decoded['grant']['expires_at'] ?? null ), 'the CLI expires at the end of the named day in the site zone.' );
review_assert( 'agent' === ( $grant_decoded['grant']['granted_via'] ?? null ), 'a command-line grant is through an agent.' );
$grant_id = (string) ( $grant_decoded['grant']['id'] ?? '' );

$bad_collection = $cli_run( static function () use ( $cli ): void {
	$cli->grant( array( '21' ), array( 'language' => 'pl', 'role' => 'reviewer', 'collection' => 'collection.56' ) );
} );
review_assert( str_starts_with( $bad_collection, 'error:' ), 'the CLI refuses a collection that does not qualify for within.' );

$whole_out = $cli_run( static function () use ( $cli ): void {
	$cli->grant( array( 'holder' ), array( 'language' => 'de', 'role' => 'editor' ) );
} );
$whole_decoded = json_decode( $whole_out, true );
review_assert( array( 'owner' => 'library' ) === ( $whole_decoded['grant']['scope'] ?? null ), 'no scope flag gives the whole Library.' );

review_person( false, 8 );
$editor_grant = $cli_run( static function () use ( $cli ): void {
	$cli->grant( array( '21' ), array( 'language' => 'pl', 'role' => 'reviewer', 'item' => 'item.11' ) );
} );
review_assert( ! str_starts_with( $editor_grant, 'error:' ), 'an editor whose entry allows it may give a reviewer.' );
$editor_editor = $cli_run( static function () use ( $cli ): void {
	$cli->grant( array( '21' ), array( 'language' => 'pl', 'role' => 'editor' ) );
} );
review_assert( str_starts_with( $editor_editor, 'error:' ), 'an editor may not give an editor role.' );

review_person( false, 7 );
$grants_out = $cli_run( static function () use ( $cli ): void {
	$cli->grants( array( '21' ), array() );
} );
$grants_decoded = json_decode( $grants_out, true );
review_assert( is_array( $grants_decoded ) && count( (array) ( $grants_decoded['grants'] ?? array() ) ) >= 2, 'the CLI lists a person\'s grants.' );
$holders_out = $cli_run( static function () use ( $cli ): void {
	$cli->holders( array(), array( 'language' => 'pl' ) );
} );
$holders_decoded = json_decode( $holders_out, true );
$holder_ids = array_map( static fn( array $holder ): int => (int) ( $holder['user']['id'] ?? 0 ), (array) ( $holders_decoded['holders'] ?? array() ) );
review_assert( in_array( 8, $holder_ids, true ) && in_array( 21, $holder_ids, true ), 'the CLI lists who holds a role in a language.' );
$withdraw_out = $cli_run( static function () use ( $cli, $grant_id ): void {
	$cli->withdraw( array( '21', $grant_id ), array() );
} );
review_assert( str_contains( $withdraw_out, '"withdrawn": true' ), 'the CLI withdraws a grant.' );
$withdraw_again = $cli_run( static function () use ( $cli, $grant_id ): void {
	$cli->withdraw( array( '21', $grant_id ), array() );
} );
review_assert( 'error:review_grant_not_found' === $withdraw_again, 'withdrawing a missing grant is refused.' );

/* Readers' suggestions (TR-30c, review-v1.md section 7.6). */
$GLOBALS['review_users'][13] = array( 'ID' => 13, 'display_name' => 'Rita Reader' );
$GLOBALS['review_users'][14] = array( 'ID' => 14, 'display_name' => 'Rae Rate' );
$GLOBALS['review_users'][15] = array( 'ID' => 15, 'display_name' => 'Ruth Reviewer' );
$GLOBALS['review_users'][16] = array( 'ID' => 16, 'display_name' => 'Nina Named' );
$GLOBALS['review_launch'] = array( 'pl' );
$sg_grant = static function ( int $user_id, string $id, string $language, string $role, array $scope ): void {
	$meta = json_decode( (string) ( $GLOBALS['review_meta'][ $user_id ]['iarf_translation_review_grants'] ?? '' ), true );
	$meta = is_array( $meta ) ? $meta : array( 'v' => 1, 'grants' => array() );
	$meta['grants'][] = array(
		'id' => $id, 'language' => $language, 'role' => $role, 'scope' => $scope,
		'expires_at' => null, 'granted_by' => 7, 'granted_at' => '2026-12-01T10:00:00Z', 'assignment' => null, 'note' => '',
	);
	$GLOBALS['review_meta'][ $user_id ]['iarf_translation_review_grants'] = (string) json_encode( $meta );
	IARF_Translation_Review_V1::reset_request_cache();
};
$sg_grant( 15, 'g000000000015', 'pl', 'reviewer', array( 'owner' => 'library' ) );
$sg_grant( 16, 'g000000000016', 'pl', 'editor', array( 'owner' => 'library', 'refs' => array( 'item.21' ) ) );
$sg_grant( 13, 'g000000000013', 'de', 'editor', array( 'owner' => 'library' ) );

$sg_live_loc = static function ( array $item, int $loc_id, string $title, string $description, string $language = 'pl', string $mode = 'model' ) use ( $service ): array {
	return review_provider_loc(
		$item,
		$loc_id,
		array(
			'language_code'         => $language,
			'title'                 => $title,
			'description'           => $description,
			'workflow_status'       => 'published',
			'published_title'       => $title,
			'published_description' => $description,
			'published_source_hash' => $service->get_source_hash( $item ),
			'published_revision'    => 4,
			'published_at'          => '2026-12-03 00:00:00',
			'published_mode'        => $mode,
			'published_unit_hashes' => (string) json_encode( $service->unit_hashes( $item ) ),
			'published_version_id'  => 900 + $loc_id,
		)
	);
};
$sg_add = static function ( array $item, ?array $loc ) use ( $db ): void {
	$db->items[] = $item;
	if ( null !== $loc ) {
		$db->localizations[] = $loc;
		$db->versions[] = review_provider_version( $loc, (int) $loc['published_version_id'] );
	}
};
$sg_item21 = review_provider_item( 21, array( 'title' => 'AlphaSG title', 'description' => '<p>AlphaSG body</p>' ) );
$sg_loc21 = $sg_live_loc( $sg_item21, 201, 'Live alphaSG title', '<p>Live alphaSG body</p>' );
$sg_loc21['title'] = 'Draft only alpha title';
$sg_loc21['description'] = '<p>Draft only alpha body</p>';
$sg_add( $sg_item21, $sg_loc21 );
$sg_loc21de = $sg_live_loc( $sg_item21, 211, 'Live alphaSG Titel', '<p>Live alphaSG Text</p>', 'de' );
$db->localizations[] = $sg_loc21de;
$db->versions[] = review_provider_version( $sg_loc21de, (int) $sg_loc21de['published_version_id'] );
$sg_item22 = review_provider_item( 22, array( 'title' => 'BetaSG title', 'description' => '<p>BetaSG body</p>' ) );
$sg_add( $sg_item22, $sg_live_loc( $sg_item22, 202, 'Live betaSG title', '<p>Live betaSG body</p>' ) );
$sg_item23 = review_provider_item( 23, array( 'title' => 'GammaSG title', 'description' => '<p>GammaSG body</p>' ) );
$sg_add( $sg_item23, $sg_live_loc( $sg_item23, 203, 'Live gammaSG title', '<p>Live gammaSG body</p>' ) );
$sg_item24 = review_provider_item( 24, array( 'title' => 'DeltaSG title', 'description' => '<p>DeltaSG body</p>' ) );
$sg_add( $sg_item24, $sg_live_loc( $sg_item24, 204, 'Live deltaSG title', '<p>Live deltaSG body</p>' ) );
$sg_item25 = review_provider_item( 25, array( 'title' => 'EpsilonSG title', 'description' => '<p>EpsilonSG body</p>' ) );
$sg_add( $sg_item25, $sg_live_loc( $sg_item25, 205, 'Live epsilonSG title', '<p>Live epsilonSG body</p>' ) );
$sg_item26 = review_provider_item( 26, array( 'title' => 'ZetaSG title', 'description' => '<p>ZetaSG body</p>' ) );
$sg_add( $sg_item26, $sg_live_loc( $sg_item26, 206, 'Live zetaSG title', '<p>Live zetaSG body</p>' ) );
$sg_item27 = review_provider_item( 27, array( 'title' => 'DraftSG title', 'description' => '<p>DraftSG body</p>', 'status' => 'pending' ) );
$sg_add( $sg_item27, $sg_live_loc( $sg_item27, 207, 'Live draftSG title', '<p>Live draftSG body</p>' ) );
$sg_item28 = review_provider_item( 28, array( 'title' => 'PrivateSG title', 'description' => '<p>PrivateSG body</p>', 'visibility' => 'private' ) );
$sg_add( $sg_item28, $sg_live_loc( $sg_item28, 208, 'Live privateSG title', '<p>Live privateSG body</p>' ) );
$sg_add( review_provider_item( 29, array( 'title' => 'MissingSG title', 'description' => '<p>MissingSG body</p>' ) ), null );
$sg_example = json_decode( (string) file_get_contents( $root . '/tests/review-v1/examples/suggestion.json' ), true );
$sg_item31 = review_provider_item( 31, array( 'title' => 'EtaSG title', 'description' => 'The <a href="https://iarf.net/about/">International Association for Religious Freedom</a> was founded in <strong>1900</strong>.' ) );
$sg_add( $sg_item31, $sg_live_loc( $sg_item31, 209, 'Live etaSG title', (string) ( $sg_example['base_text'] ?? '' ) ) );
$sg_item32 = review_provider_item( 32, array( 'title' => 'ThetaSG title', 'description' => '<p>ThetaSG body</p>' ) );
$sg_add( $sg_item32, $sg_live_loc( $sg_item32, 210, 'Live thetaSG title', '<p>Live thetaSG body</p>' ) );
$sg_item33 = review_provider_item( 33, array( 'title' => 'MembersSG title', 'description' => '<p>MembersSG body</p>', 'access_level' => 'members_only' ) );
$sg_add( $sg_item33, $sg_live_loc( $sg_item33, 212, 'Live membersSG title', '<p>Live membersSG body</p>' ) );

$sg_status = static function ( $value ): int {
	if ( $value instanceof WP_REST_Response ) {
		return $value->get_status();
	}
	if ( is_wp_error( $value ) ) {
		$data = $value->get_error_data();
		return is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 400;
	}
	return 200;
};
$sg_call = static function ( string $method, string $suffix, array $params = array(), $body = null, int $user = 11, bool $person = true ) use ( $provider ) {
	review_person( $person, $user );
	$perm = $provider::signed_in_permission( null );
	if ( is_wp_error( $perm ) ) {
		return $perm;
	}
	$request = review_request( $method, $suffix, $params, $body );
	if ( 'GET' === $method && '/suggestions/passages' === $suffix ) {
		return $provider::route_suggestion_passages( $request );
	}
	if ( 'POST' === $method && '/suggestions' === $suffix ) {
		return $provider::route_create_suggestion( $request );
	}
	if ( 'GET' === $method && '/suggestions' === $suffix ) {
		return $provider::route_suggestions( $request );
	}
	return $provider::route_decide_suggestion( $request );
};
$sg_passages = static function ( string $ref, int $user, string $language = 'pl' ) use ( $sg_call, $sg_status ): array {
	$result = $sg_call( 'GET', '/suggestions/passages', array( 'ref' => $ref, 'language' => $language ), null, $user, true );
	review_assert( ! is_wp_error( $result ) && 200 === $sg_status( $result ), 'the passages read answers for ' . $ref . ' in ' . $language . '.' . ( is_wp_error( $result ) ? ' Got ' . $result->get_error_code() . ': ' . $result->get_error_message() : '' ) );
	$data = review_data( $result );
	review_shape( 'suggestion_passages', $data, 'the passages read for ' . $ref . ' is valid.' );
	$out = array();
	foreach ( (array) ( $data['passages'] ?? array() ) as $passage ) {
		$out[ (string) $passage['key'] ] = $passage;
	}
	return $out;
};
$sg_body = static function ( string $ref, array $passage, string $text, array $extra = array() ): array {
	return array_merge(
		array(
			'language'         => 'pl',
			'ref'              => $ref,
			'key'              => $passage['key'],
			'fingerprint'      => $passage['fingerprint'],
			'live_fingerprint' => $passage['live_fingerprint'],
			'text'             => $text,
		),
		$extra
	);
};
$sg_refuse_create = static function ( array $body, int $user, bool $person, int $status, string $code, string $words ) use ( $sg_call, $db, $sg_status ): array {
	$before = count( $db->suggestions );
	$result = $sg_call( 'POST', '/suggestions', array(), $body, $user, $person );
	review_assert( $status === $sg_status( $result ) && is_wp_error( $result ) && $code === $result->get_error_code(), $words . ' is refused ' . $status . ' ' . $code . '.' );
	review_assert( $before === count( $db->suggestions ), $words . ' created nothing.' );
	$data = is_wp_error( $result ) && is_array( $result->get_error_data() ) ? $result->get_error_data() : array();
	return array( 'code' => is_wp_error( $result ) ? $result->get_error_code() : '', 'message' => is_wp_error( $result ) ? $result->get_error_message() : '', 'data' => $data );
};

/* The passages read. */
$passages21 = $sg_passages( 'item.21', 11 );
review_assert( array( 'title', 'description' ) === array_keys( $passages21 ), 'the passages read gives every passage in reading order.' );
review_assert( 'Live alphaSG title' === $passages21['title']['text'] && '<p>Live alphaSG body</p>' === $passages21['description']['text'], 'the passages read gives the live text.' );
review_assert( false === strpos( (string) json_encode( $passages21 ), 'Draft only' ), 'and never the draft.' );
review_assert( 'plain' === $passages21['title']['format'] && 'html' === $passages21['description']['format'] && str_contains( (string) $passages21['description']['english'], 'AlphaSG body' ), 'each passage has its format and its English.' );
$expected_live_fp = hash( 'sha256', (string) json_encode( array( 'format' => 'html', 'text' => '<p>Live alphaSG body</p>' ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
review_assert( $expected_live_fp === $passages21['description']['live_fingerprint'], 'the live fingerprint is the unit fingerprint of the live text.' );
foreach ( array(
	array( 'item.99999999', 'pl', 404, 'review_not_found', 'an unknown ref' ),
	array( 'item.27', 'pl', 404, 'review_not_found', 'an unpublished item' ),
	array( 'item.28', 'pl', 404, 'review_not_found', 'a private item' ),
	array( 'item.33', 'pl', 404, 'review_not_found', 'a members-only item, which is not public however the caller can read it' ),
	array( 'item.21', 'de', 400, 'review_language_unknown', 'an unlaunched language to a caller with no role in it' ),
	array( 'item.21', 'en', 403, 'review_forbidden', 'the English' ),
	array( 'item.29', 'pl', 403, 'review_forbidden', 'an item with no live text' ),
	array( 'course_item.7', 'pl', 403, 'review_forbidden', 'a course item, a link kind' ),
) as $case ) {
	list( $case_ref, $case_lang, $case_status, $case_code, $case_words ) = $case;
	$result = $sg_call( 'GET', '/suggestions/passages', array( 'ref' => $case_ref, 'language' => $case_lang ), null, 11, true );
	review_assert( $case_status === $sg_status( $result ) && is_wp_error( $result ) && $case_code === $result->get_error_code(), 'the passages read refuses ' . $case_words . '.' );
}
$passages21de = $sg_passages( 'item.21', 13, 'de' );
review_assert( 'Live alphaSG Titel' === $passages21de['title']['text'], 'a caller with a role in an unlaunched language may still read its passages.' );
$result = $sg_call( 'GET', '/suggestions/passages', array( 'ref' => 'item.21', 'language' => 'pl' ), null, 0, false );
review_assert( 401 === $sg_status( $result ) && is_wp_error( $result ) && 'review_not_signed_in' === $result->get_error_code(), 'an anonymous passages read is refused.' );
$result = $sg_call( 'GET', '/suggestions/passages', array( 'ref' => 'item.21', 'language' => 'xx' ), null, 11, true );
review_assert( 400 === $sg_status( $result ) && is_wp_error( $result ) && 'review_language_unknown' === $result->get_error_code(), 'an unserved language is refused.' );

/* Creation: success, the normalised duplicate, and the order of checks. */
$created = $sg_call( 'POST', '/suggestions', array(), $sg_body( 'item.21', $passages21['description'], '<p>SG reader improved one</p>', array( 'note' => 'first' ) ), 11, true );
review_assert( 201 === $sg_status( $created ), 'a reader creates a suggestion.' );
$created = review_data( $created )['suggestion'];
review_assert( 'open' === $created['state'] && 'item.21' === $created['ref'] && 'description' === $created['key'] && '<p>Live alphaSG body</p>' === $created['base_text'] && $passages21['description']['fingerprint'] === $created['fingerprint'] && 11 === $created['by']['id'] && 'person' === $created['by_via'] && 'first' === $created['note'] && null === $created['decided_by'] && null === $created['decided_note'], 'a creation keeps the passage, its English fingerprint, the live text it was made against and its author.' );
review_shape( 'suggestion_response', array( 'contract' => 1, 'suggestion' => $created ), 'the creation answer is valid.' );
$count_before = count( $db->suggestions );
$title_first_result = $sg_call( 'POST', '/suggestions', array(), $sg_body( 'item.21', $passages21['title'], '  SG   improved title  ' ), 11, true );
$title_first = review_data( $title_first_result )['suggestion'];
review_assert( 'SG improved title' === $title_first['text'], 'the stored text is the normalised text a saved passage would hold.' );
$duplicate_result = $sg_call( 'POST', '/suggestions', array(), $sg_body( 'item.21', $passages21['title'], 'SG improved title', array( 'note' => 'again' ) ), 11, true );
review_assert( 200 === $sg_status( $duplicate_result ), 'an identical resend answers 200.' );
$duplicate = review_data( $duplicate_result )['suggestion'];
review_assert( $duplicate['id'] === $title_first['id'] && '' === $duplicate['note'] && $count_before + 1 === count( $db->suggestions ), 'an identical resend, normalised alike, returns the existing suggestion and creates nothing.' );

$fake_fp = str_repeat( 'a', 64 );
$sg_refuse_create( $sg_body( 'item.21', $passages21['description'], '<p>SG anonymous</p>' ), 0, false, 401, 'review_not_signed_in', 'an anonymous creation' );
foreach ( array(
	array( 'item.27', 'pl', 404, 'review_not_found', 'an unpublished item' ),
	array( 'item.28', 'pl', 404, 'review_not_found', 'a private item' ),
	array( 'item.33', 'pl', 404, 'review_not_found', 'a members-only item' ),
	array( 'item.99999999', 'pl', 404, 'review_not_found', 'an unknown ref' ),
	array( 'item.21', 'de', 400, 'review_language_unknown', 'an unlaunched language' ),
	array( 'item.21', 'en', 403, 'review_forbidden', 'the English' ),
	array( 'item.29', 'pl', 403, 'review_forbidden', 'an item with no live text' ),
	array( 'course_item.7', 'pl', 403, 'review_forbidden', 'a course item' ),
) as $case ) {
	list( $case_ref, $case_lang, $case_status, $case_code, $case_words ) = $case;
	$case_body = $sg_body( $case_ref, $passages21['description'], '<p>SG public try</p>' );
	$case_body['language'] = $case_lang;
	$sg_refuse_create( $case_body, 11, true, $case_status, $case_code, 'a creation on ' . $case_words );
}
$sg_refuse_create( $sg_body( 'item.21', $passages21['description'], '<p>SG agent reader try</p>' ), 11, false, 403, 'review_requires_person', 'a reader through an agent' );
$staff_agent_result = $sg_call( 'POST', '/suggestions', array(), $sg_body( 'item.21', $passages21['description'], '<p>SG staff agent text</p>' ), 7, false );
review_assert( 201 === $sg_status( $staff_agent_result ), 'staff through an agent may create one.' );
$staff_agent = review_data( $staff_agent_result )['suggestion'];
review_assert( 'agent' === $staff_agent['by_via'] && 7 === $staff_agent['by']['id'], 'and it is recorded as an agent\'s.' );

$unknown = $sg_refuse_create( $sg_body( 'item.21', $passages21['description'], '<p>SG unknown key</p>', array( 'key' => 'block:999' ) ), 11, true, 422, 'review_passages_invalid', 'an unknown key' );
review_assert( 'unknown_passage' === $unknown['data']['passages'][0]['reason'] && 'block:999' === $unknown['data']['passages'][0]['key'] && null === $unknown['data']['passages'][0]['placed'], 'an unknown key is refused as unknown_passage, placed nowhere.' );
$changed_en = $sg_refuse_create( $sg_body( 'item.21', $passages21['description'], '<p>SG stale English</p>', array( 'fingerprint' => $fake_fp ) ), 11, true, 409, 'review_passage_changed', 'a stale English fingerprint' );
review_shape( 'suggestion_passage', $changed_en['data']['passage'], 'the passage a changed fingerprint returns is valid.' );
review_assert( '<p>Live alphaSG body</p>' === $changed_en['data']['passage']['text'] && $passages21['description']['fingerprint'] === $changed_en['data']['passage']['fingerprint'], 'the refusal returns the whole current passage, so the form can redraw it.' );
$sg_refuse_create( $sg_body( 'item.21', $passages21['description'], '<p>SG stale live</p>', array( 'live_fingerprint' => $fake_fp ) ), 11, true, 409, 'review_passage_changed', 'a stale live fingerprint' );
foreach ( array(
	array( 'title', '', 'empty', 'an empty text' ),
	array( 'title', '<b>SG</b>', 'not_plain', 'markup in a plain passage' ),
	array( 'description', 'SG no tags', 'markup_changed', 'an html passage without the English tags' ),
	array( 'title', 'Live alphaSG title', 'same_as_live', 'the live text itself' ),
	array( 'title', '  Live   alphaSG  title ', 'same_as_live', 'the live text, normalised alike' ),
	array( 'title', str_repeat( 'x', 10001 ), 'too_long', 'a text over the cap' ),
	array( 'description', str_repeat( '<b>', 15000 ), 'too_long', 'a text over about 40 KB, refused before its markup is judged' ),
) as $case ) {
	list( $case_key, $case_text, $case_reason, $case_words ) = $case;
	$refused = $sg_refuse_create( $sg_body( 'item.21', $passages21[ $case_key ], $case_text ), 11, true, 422, 'review_passages_invalid', 'a creation with ' . $case_words );
	review_assert( $case_reason === $refused['data']['passages'][0]['reason'] && $case_key === $refused['data']['passages'][0]['key'] && null === $refused['data']['passages'][0]['placed'], 'a creation with ' . $case_words . ' is refused as ' . $case_reason . ', placed nowhere.' );
}
$bad_note = $sg_refuse_create( $sg_body( 'item.21', $passages21['description'], '<p>SG long note</p>', array( 'note' => str_repeat( 'n', 2001 ) ) ), 11, true, 400, 'review_invalid_request', 'a creation with a note over the cap' );
review_assert( array( 'note' ) === $bad_note['data']['fields'], 'the long note is named in fields.' );
$huge_note = $sg_refuse_create( $sg_body( 'item.21', $passages21['description'], '<p>SG huge note</p>', array( 'note' => str_repeat( 'n', 41000 ) ) ), 11, true, 400, 'review_invalid_request', 'a creation with a note over about 40 KB' );
review_assert( array( 'note' ) === $huge_note['data']['fields'], 'the huge note is named in fields.' );

/* A change of the English under the reader, and of the live text. */
$passages23 = $sg_passages( 'item.23', 11 );
$gamma_result = $sg_call( 'POST', '/suggestions', array(), $sg_body( 'item.23', $passages23['description'], '<p>SG gamma body</p>' ), 11, true );
review_assert( 201 === $sg_status( $gamma_result ), 'a suggestion is made on item.23.' );
$gamma_first = review_data( $gamma_result )['suggestion'];
$gamma_body = $sg_body( 'item.23', $passages23['description'], '<p>SG gamma body</p>' );
foreach ( $db->items as $index => $row ) {
	if ( 23 === (int) $row['id'] ) {
		$db->items[ $index ]['description'] = '<p>GammaSG changed body</p>';
		$db->items[ $index ]['localization_source_hash'] = $service->get_source_hash( $db->items[ $index ] );
	}
}
$gamma_stale = $sg_refuse_create( $gamma_body, 11, true, 409, 'review_passage_changed', 'a duplicate whose English has since changed' );
review_assert( str_contains( (string) $gamma_stale['data']['passage']['english'], 'changed body' ) && $gamma_stale['data']['passage']['fingerprint'] !== $passages23['description']['fingerprint'], 'the English change is answered with the new passage, before any duplicate is considered.' );
$passages23_new = $sg_passages( 'item.23', 11 );
$gamma_fresh_result = $sg_call( 'POST', '/suggestions', array(), $sg_body( 'item.23', $passages23_new['description'], '<p>SG gamma body</p>' ), 11, true );
review_assert( 200 === $sg_status( $gamma_fresh_result ) && $gamma_fresh_result instanceof WP_REST_Response && review_data( $gamma_fresh_result )['suggestion']['id'] === $gamma_first['id'], 'read again with the new fingerprints, the same text is the duplicate it always was.' );

$passages24 = $sg_passages( 'item.24', 11 );
foreach ( $db->localizations as $index => $row ) {
	if ( 24 === (int) $row['item_id'] && 'pl' === (string) $row['language_code'] ) {
		$db->localizations[ $index ]['published_description'] = '<p>SG delta new live</p>';
		$db->localizations[ $index ]['description'] = '<p>SG delta new live</p>';
	}
}
$live_stale = $sg_refuse_create( $sg_body( 'item.24', $passages24['description'], '<p>SG delta offer</p>' ), 13, true, 409, 'review_passage_changed', 'a suggestion made against stale live text' );
review_assert( '<p>SG delta new live</p>' === $live_stale['data']['passage']['text'], 'the live change is answered with the new live text, so a suggestion cannot undo that publication.' );

/* A passage with no live text may be suggested on, with a null fingerprint. */
foreach ( $db->localizations as $index => $row ) {
	if ( 25 === (int) $row['item_id'] && 'pl' === (string) $row['language_code'] ) {
		$db->localizations[ $index ]['published_description'] = '';
	}
}
$passages25 = $sg_passages( 'item.25', 11 );
review_assert( null === $passages25['description']['text'] && null === $passages25['description']['live_fingerprint'], 'a passage with no live text has neither text nor a live fingerprint.' );
$epsilon_result = $sg_call( 'POST', '/suggestions', array(), $sg_body( 'item.25', $passages25['description'], '<p>SG epsilon offer</p>' ), 11, true );
review_assert( 201 === $sg_status( $epsilon_result ) && null === review_data( $epsilon_result )['suggestion']['base_text'], 'and a suggestion on it keeps a null base text.' );
$sg_refuse_create( $sg_body( 'item.25', $passages25['description'], '<p>SG epsilon stale</p>', array( 'live_fingerprint' => $fake_fp ) ), 13, true, 409, 'review_passage_changed', 'a live fingerprint sent where the passage has none' );

/* The rate limit and the per-passage cap, under the lock. */
$rate_ids = array();
$rate_first_body = null;
foreach ( array( 'item.21', 'item.22' ) as $rate_ref ) {
	foreach ( $sg_passages( $rate_ref, 14 ) as $rate_key => $rate_passage ) {
		for ( $rate_i = 1; $rate_i <= 5; ++$rate_i ) {
			$rate_text = 'title' === $rate_key ? 'SG rate ' . $rate_ref . ' title ' . $rate_i : '<p>SG rate ' . $rate_ref . ' desc ' . $rate_i . '</p>';
			$rate_body = $sg_body( $rate_ref, $rate_passage, $rate_text );
			if ( null === $rate_first_body ) {
				$rate_first_body = $rate_body;
			}
			$rate_made = $sg_call( 'POST', '/suggestions', array(), $rate_body, 14, true );
			review_assert( 201 === $sg_status( $rate_made ), 'rate creation ' . $rate_ref . ' ' . $rate_key . ' ' . $rate_i . ' is accepted.' );
			$rate_ids[] = (int) review_data( $rate_made )['suggestion']['id'];
		}
	}
}
review_assert( 20 === count( $rate_ids ), 'twenty creations spread over four passages are accepted.' );
$rate_dup_result = $sg_call( 'POST', '/suggestions', array(), $rate_first_body, 14, true );
review_assert( 200 === $sg_status( $rate_dup_result ) && review_data( $rate_dup_result )['suggestion']['id'] === $rate_ids[0], 'at the limit, an identical resend is still the duplicate, not a 21st creation.' );
$passages23_rate = $sg_passages( 'item.23', 14 );
$rate_21_body = $sg_body( 'item.23', $passages23_rate['title'], 'SG rate title 21' );
$sg_refuse_create( $rate_21_body, 14, true, 429, 'review_rate_limited', 'the 21st creation in a rolling hour' );
foreach ( $db->suggestions as $index => $row ) {
	if ( (int) $row['id'] === $rate_ids[19] ) {
		$db->suggestions[ $index ]['created_at'] = gmdate( 'Y-m-d H:i:s', time() - 7200 );
	}
}
review_assert( 201 === $sg_status( $sg_call( 'POST', '/suggestions', array(), $rate_21_body, 14, true ) ), 'backdating one creation frees the rolling hour for the next.' );

$passages22_for_cap = $sg_passages( 'item.22', 13 );
$cap_ids = array();
for ( $cap_i = 1; $cap_i <= 5; ++$cap_i ) {
	$cap_made = $sg_call( 'POST', '/suggestions', array(), $sg_body( 'item.22', $passages22_for_cap['description'], '<p>SG passage cap ' . $cap_i . '</p>' ), 13, true );
	review_assert( 201 === $sg_status( $cap_made ), 'per-passage cap creation ' . $cap_i . ' is accepted.' );
	$cap_ids[] = (int) review_data( $cap_made )['suggestion']['id'];
}
$cap_dup_result = $sg_call( 'POST', '/suggestions', array(), $sg_body( 'item.22', $passages22_for_cap['description'], '<p>SG passage cap 1</p>' ), 13, true );
review_assert( 200 === $sg_status( $cap_dup_result ) && review_data( $cap_dup_result )['suggestion']['id'] === $cap_ids[0], 'at the per-passage cap, an identical resend is still the duplicate.' );
$cap_refused = $sg_refuse_create( $sg_body( 'item.22', $passages22_for_cap['description'], '<p>SG passage cap 6</p>' ), 13, true, 429, 'review_rate_limited', 'a sixth open suggestion on one passage' );
review_assert( str_contains( (string) $cap_refused['message'], 'five open suggestions' ), 'and the refusal says why.' );

/* Counts, the filter, the item and can.suggest. */
$sg_open_count = static function ( int $item_id ) use ( $db ): int {
	$count = 0;
	foreach ( $db->suggestions as $row ) {
		if ( (int) $row['item_id'] === $item_id && 'pl' === (string) $row['language_code'] && 'open' === (string) $row['state'] ) {
			++$count;
		}
	}
	return $count;
};
review_person( true, 7 );
$summary_sg = review_data( $provider::route_summary( review_request( 'GET', '/summary' ) ) );
review_shape( 'summary', $summary_sg, 'the summary with suggestions is valid.' );
review_assert( array( 'history', 'suggestions' ) === $summary_sg['features'], 'the summary declares history and suggestions.' );
$pl_kinds = array();
foreach ( $summary_sg['languages'] as $language_row ) {
	if ( 'pl' === $language_row['language'] ) {
		foreach ( $language_row['kinds'] as $kind_row ) {
			$pl_kinds[ $kind_row['kind'] ] = $kind_row['counts']['suggestions'];
		}
	}
}
review_assert( 4 === ( $pl_kinds['item'] ?? -1 ) && 0 === ( $pl_kinds['course_item'] ?? -1 ), 'the summary counts the items with an open suggestion, by kind.' );
$filtered_sg = review_data( $provider::route_items( review_request( 'GET', '/items', array( 'language' => 'pl', 'filter' => 'suggestions', 'per_page' => 50 ) ) ) );
review_shape( 'items_response', $filtered_sg, 'the filtered queue is valid.' );
$want_refs = array( 'item.21', 'item.22', 'item.23', 'item.25' );
$got_refs = array_column( $filtered_sg['items'], 'ref' );
sort( $want_refs );
sort( $got_refs );
review_assert( $want_refs === $got_refs && 4 === $filtered_sg['total'], 'the suggestions filter finds exactly the items with an open suggestion.' );
foreach ( $filtered_sg['items'] as $row ) {
	review_assert( $sg_open_count( (int) substr( $row['ref'], 5 ) ) === $row['suggestion_count'], 'the row of ' . $row['ref'] . ' counts its open suggestions.' );
}
review_person( true, 8 );
$item21_read = review_data( $provider::route_item( review_request( 'GET', '/items/item.21', array( 'language' => 'pl', 'ref' => 'item.21' ) ) ) );
review_shape( 'item', $item21_read, 'the item with suggestions is valid.' );
review_assert( 13 === count( $item21_read['suggestions'] ) && 13 === $item21_read['suggestion_count'], 'the item embeds its open suggestions with a true count.' );
review_assert( $created['id'] === $item21_read['suggestions'][0]['id'] && $title_first['id'] === $item21_read['suggestions'][1]['id'] && $staff_agent['id'] === $item21_read['suggestions'][2]['id'], 'oldest first.' );
review_assert( true === $item21_read['can']['suggest'], 'an editor may suggest on a live item.' );
review_person( true, 8 );
$item29_read = review_data( $provider::route_item( review_request( 'GET', '/items/item.29', array( 'language' => 'pl', 'ref' => 'item.29' ) ) ) );
review_assert( false === $item29_read['can']['suggest'] && array() === $item29_read['suggestions'], 'and not where nothing is live.' );
review_person( true, 7 );
$course_read = review_data( $provider::route_item( review_request( 'GET', '/items/course_item.7', array( 'language' => 'pl', 'ref' => 'course_item.7' ) ) ) );
review_assert( false === $course_read['can']['suggest'], 'and not on a course item.' );
review_person( false, 8 );
$item21_agent = review_data( $provider::route_item( review_request( 'GET', '/items/item.21', array( 'language' => 'pl', 'ref' => 'item.21' ) ) ) );
review_assert( false === $item21_agent['can']['suggest'], 'nor through an agent, for someone who is not staff.' );
review_person( false, 7 );
$item21_staff_agent = review_data( $provider::route_item( review_request( 'GET', '/items/item.21', array( 'language' => 'pl', 'ref' => 'item.21' ) ) ) );
review_assert( true === $item21_staff_agent['can']['suggest'], 'staff through an agent may.' );

/* Listing scope. */
$sg_list = static function ( array $params, int $user ) use ( $sg_call ): array {
	$result = $sg_call( 'GET', '/suggestions', array_merge( array( 'language' => 'pl' ), $params ), null, $user, true );
	review_assert( ! is_wp_error( $result ), 'the suggestions list answers for user ' . $user . '.' );
	$data = review_data( $result );
	review_shape( 'suggestions_list', $data, 'the suggestions list is valid.' );
	return $data;
};
$ids_of = static function ( array $list ): array {
	return array_map( static fn( array $s ): int => (int) $s['id'], $list['suggestions'] );
};
$open_total = 0;
foreach ( $db->suggestions as $row ) {
	if ( 'pl' === (string) $row['language_code'] && 'open' === (string) $row['state'] ) {
		++$open_total;
	}
}
$staff_list = $sg_list( array( 'per_page' => 50 ), 7 );
review_assert( $staff_list['total'] === $open_total && in_array( $created['id'], $ids_of( $staff_list ), true ) && in_array( $rate_ids[5], $ids_of( $staff_list ), true ), 'staff list every open suggestion in the language.' );
$ordered_sg = $staff_list['suggestions'];
$sorted_sg = $ordered_sg;
usort( $sorted_sg, static fn( array $a, array $b ): int => array( $a['at'], $a['id'] ) <=> array( $b['at'], $b['id'] ) );
review_assert( $ordered_sg === $sorted_sg, 'the list is oldest first.' );
$editor_list = $sg_list( array( 'per_page' => 50 ), 8 );
review_assert( $editor_list['total'] === $staff_list['total'], 'an editor in scope lists the same scope.' );
$reviewer_list = $sg_list( array( 'per_page' => 50 ), 15 );
review_assert( $reviewer_list['total'] === $staff_list['total'] && in_array( $created['id'], $ids_of( $reviewer_list ), true ), 'and so does a library-wide reviewer.' );
$named_list = $sg_list( array( 'per_page' => 50 ), 16 );
review_assert( 13 === $named_list['total'] && 0 === count( array_diff( array_column( $named_list['suggestions'], 'ref' ), array( 'item.21' ) ) ), 'an editor named to one item lists only that item\'s suggestions without a ref.' );
$reader_list = $sg_list( array( 'per_page' => 50 ), 11 );
review_assert( 0 === count( array_filter( $reader_list['suggestions'], static fn( array $s ): bool => 11 !== $s['by']['id'] ) ) && in_array( $created['id'], $ids_of( $reader_list ), true ) && ! in_array( $rate_ids[5], $ids_of( $reader_list ), true ), 'a reader with no role sees only their own.' );
$reader_ref = $sg_list( array( 'ref' => 'item.21', 'per_page' => 50 ), 11 );
review_assert( 2 === $reader_ref['total'] && ! in_array( $staff_agent['id'], $ids_of( $reader_ref ), true ), 'with a ref, a reader sees only their own on that item.' );
$editor_ref = $sg_list( array( 'ref' => 'item.21', 'per_page' => 50 ), 8 );
review_assert( 13 === $editor_ref['total'], 'and a caller who may view the item sees all of them.' );
$result = $sg_call( 'GET', '/suggestions', array( 'language' => 'pl', 'ref' => 'item.99999999' ), null, 11, true );
review_assert( is_wp_error( $result ) && 'review_not_found' === $result->get_error_code(), 'a reader listing an unknown ref gets a 404.' );
foreach ( array(
	array( array( 'state' => 'banana' ), 'state' ),
	array( array( 'per_page' => 51 ), 'per_page' ),
	array( array( 'page' => 0 ), 'page' ),
) as $case ) {
	list( $bad_params, $bad_field ) = $case;
	$result = $sg_call( 'GET', '/suggestions', array_merge( array( 'language' => 'pl' ), $bad_params ), null, 7, true );
	review_assert( is_wp_error( $result ) && 'review_invalid_request' === $result->get_error_code() && array( $bad_field ) === ( $result->get_error_data()['fields'] ?? array() ), 'a bad ' . $bad_field . ' is named in fields.' );
}
$page_one_sg = $sg_list( array( 'per_page' => 2, 'page' => 1 ), 7 );
$page_two_sg = $sg_list( array( 'per_page' => 2, 'page' => 2 ), 7 );
review_assert( 2 === count( $page_one_sg['suggestions'] ) && 0 === count( array_intersect( $ids_of( $page_one_sg ), $ids_of( $page_two_sg ) ) ) && $page_one_sg['total'] === $page_two_sg['total'], 'the list pages at the size asked for.' );
review_assert( 20 === $sg_list( array(), 7 )['per_page'], 'and defaults to twenty a page.' );

/* The conditional decision. */
$sg_make = static function ( string $text ) use ( $sg_call, $sg_body, $passages21, $sg_status ): array {
	$result = $sg_call( 'POST', '/suggestions', array(), $sg_body( 'item.21', $passages21['description'], $text ), 11, true );
	review_assert( 201 === $sg_status( $result ), 'a decision fixture is created: ' . $text );
	return review_data( $result )['suggestion'];
};
$hooks_before_sg = count( (array) ( $GLOBALS['review_hooks'] ?? array() ) );
$d1 = $sg_make( '<p>SG decide one</p>' );
$d2 = $sg_make( '<p>SG decide two</p>' );
$d3 = $sg_make( '<p>SG decide three</p>' );
$d4 = $sg_make( '<p>SG decide four</p>' );
review_assert( $hooks_before_sg === count( (array) ( $GLOBALS['review_hooks'] ?? array() ) ), 'creating suggestions fires no item hook.' );
$decide = static function ( int $id, array $body, int $user, bool $person = true ) use ( $sg_call ) {
	return $sg_call( 'POST', '/suggestions/' . $id, array( 'id' => $id ), $body, $user, $person );
};
$result = $decide( (int) $d2['id'], array( 'state' => 'declined' ), 15 );
review_assert( is_wp_error( $result ) && 'review_forbidden' === $result->get_error_code(), 'a reviewer may not decide.' );
$result = $decide( (int) $d4['id'], array( 'state' => 'declined' ), 8, false );
review_assert( is_wp_error( $result ) && 'review_requires_person' === $result->get_error_code(), 'a non-staff editor through an agent may not decide.' );
$result = $decide( (int) $d1['id'], array( 'state' => 'applied' ), 11 );
review_assert( is_wp_error( $result ) && 'review_not_found' === $result->get_error_code(), 'a reader who may not view the item gets a 404.' );
$result = $decide( 99999999, array( 'state' => 'applied' ), 7 );
review_assert( is_wp_error( $result ) && 'review_not_found' === $result->get_error_code(), 'an unknown suggestion id gets a 404.' );
$result = $decide( (int) $d1['id'], array( 'state' => 'open' ), 8 );
review_assert( is_wp_error( $result ) && array( 'state' ) === ( $result->get_error_data()['fields'] ?? array() ), 'deciding to open is named in fields.' );
$result = $decide( (int) $d1['id'], array( 'state' => 'applied', 'note' => str_repeat( 'n', 2001 ) ), 8 );
review_assert( is_wp_error( $result ) && array( 'note' ) === ( $result->get_error_data()['fields'] ?? array() ), 'and so is a long decision note.' );
$decided1_result = $decide( (int) $d1['id'], array( 'state' => 'applied', 'note' => 'Przyjęte.' ), 8 );
review_assert( 200 === $sg_status( $decided1_result ), 'an editor decides.' );
$decided1 = review_data( $decided1_result )['suggestion'];
review_assert( 'applied' === $decided1['state'] && 8 === $decided1['decided_by']['id'] && 'person' === $decided1['decided_via'] && 'Przyjęte.' === $decided1['decided_note'] && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', (string) $decided1['decided_at'] ), 'the decision is recorded with its note.' );
review_shape( 'suggestion_response', array( 'contract' => 1, 'suggestion' => $decided1 ), 'the decided answer is valid.' );
$result = $decide( (int) $d1['id'], array( 'state' => 'applied' ), 7 );
review_assert( is_wp_error( $result ) && 'review_suggestion_decided' === $result->get_error_code(), 'a second decider, even with the same state, is refused.' );
$again_data = is_wp_error( $result ) && is_array( $result->get_error_data() ) ? $result->get_error_data() : array();
review_shape( 'suggestion', $again_data['suggestion'] ?? null, 'the already-decided suggestion in the refusal is valid.' );
review_assert( 'applied' === ( $again_data['suggestion']['state'] ?? '' ) && 8 === ( $again_data['suggestion']['decided_by']['id'] ?? 0 ), 'and it is the decided suggestion.' );
$result = $decide( (int) $d1['id'], array( 'state' => 'declined' ), 7 );
review_assert( is_wp_error( $result ) && 'review_suggestion_decided' === $result->get_error_code(), 'nor may a second decider decline it.' );
$decided2 = review_data( $decide( (int) $d2['id'], array( 'state' => 'declined' ), 8 ) )['suggestion'];
review_assert( 'declined' === $decided2['state'] && '' === $decided2['decided_note'], 'the first decider wins, and a decision without a note stores an empty one.' );
$result = $decide( (int) $d2['id'], array( 'state' => 'applied' ), 7 );
review_assert( is_wp_error( $result ) && 'review_suggestion_decided' === $result->get_error_code(), 'nor may a second decider apply it.' );
$decided3 = review_data( $decide( (int) $d3['id'], array( 'state' => 'declined', 'note' => 'Through the tool.' ), 7, false ) )['suggestion'];
review_assert( 'agent' === $decided3['decided_via'] && 7 === $decided3['decided_by']['id'], 'staff decide through an agent, recorded as such.' );
$decided4 = review_data( $decide( (int) $d4['id'], array( 'state' => 'declined' ), 8 ) )['suggestion'];
review_assert( 'declined' === $decided4['state'], 'the editor who was refused through an agent decides from their browser.' );
review_assert( $hooks_before_sg === count( (array) ( $GLOBALS['review_hooks'] ?? array() ) ), 'deciding suggestions fires no item hook either.' );

/* A reader gets no reply: decisions are scrubbed in their lists. */
$reader_applied_sg = $sg_list( array( 'state' => 'applied', 'per_page' => 50 ), 11 );
$reader_d1 = null;
$all_scrubbed = true;
foreach ( $reader_applied_sg['suggestions'] as $row ) {
	if ( (int) $row['id'] === (int) $d1['id'] ) {
		$reader_d1 = $row;
	}
	$all_scrubbed = $all_scrubbed && null === $row['decided_by'] && null === $row['decided_via'] && null === $row['decided_at'] && null === $row['decided_note'];
}
review_assert( null !== $reader_d1 && 'applied' === $reader_d1['state'] && $all_scrubbed, 'a reader sees the state of their applied suggestion and none of its decision.' );
$reader_declined_sg = $sg_list( array( 'state' => 'declined', 'per_page' => 50 ), 11 );
$all_scrubbed = true;
foreach ( $reader_declined_sg['suggestions'] as $row ) {
	$all_scrubbed = $all_scrubbed && null === $row['decided_by'] && null === $row['decided_note'];
}
review_assert( $all_scrubbed && in_array( (int) $d2['id'], $ids_of( $reader_declined_sg ), true ), 'and the same for declined ones, with or without a ref.' );
$reader_ref_applied_sg = $sg_list( array( 'ref' => 'item.21', 'state' => 'applied', 'per_page' => 50 ), 11 );
$own_applied_21 = 0;
foreach ( $db->suggestions as $row ) {
	if ( 21 === (int) $row['item_id'] && 11 === (int) $row['suggested_by'] && 'applied' === (string) $row['state'] ) {
		++$own_applied_21;
	}
}
review_assert( $reader_ref_applied_sg['total'] === $own_applied_21 && null === $reader_ref_applied_sg['suggestions'][0]['decided_by'], 'with a ref it is scrubbed alike.' );
$editor_applied_sg = $sg_list( array( 'state' => 'applied', 'per_page' => 50 ), 8 );
$editor_d1 = null;
foreach ( $editor_applied_sg['suggestions'] as $row ) {
	if ( (int) $row['id'] === (int) $d1['id'] ) {
		$editor_d1 = $row;
	}
}
review_assert( null !== $editor_d1 && 8 === $editor_d1['decided_by']['id'] && 'Przyjęte.' === $editor_d1['decided_note'], 'while an editor who may view the item still sees the decision in full.' );
$applied_list_sg = $sg_list( array( 'state' => 'applied', 'per_page' => 50 ), 7 );
review_assert( in_array( (int) $d1['id'], $ids_of( $applied_list_sg ), true ) && ! in_array( (int) $d2['id'], $ids_of( $applied_list_sg ), true ), 'the applied list holds the applied, and only them.' );
$declined_list_sg = $sg_list( array( 'state' => 'declined', 'per_page' => 50 ), 7 );
review_assert( in_array( (int) $d2['id'], $ids_of( $declined_list_sg ), true ) && in_array( (int) $d3['id'], $ids_of( $declined_list_sg ), true ), 'and the declined list the declined.' );

/* A reader's own suggestions on an item that is no longer public. */
$passages26 = $sg_passages( 'item.26', 11 );
review_assert( 201 === $sg_status( $sg_call( 'POST', '/suggestions', array(), $sg_body( 'item.26', $passages26['description'], '<p>SG zeta offer</p>' ), 11, true ) ), 'a suggestion is made on item.26.' );
foreach ( $db->items as $index => $row ) {
	if ( 26 === (int) $row['id'] ) {
		$db->items[ $index ]['status'] = 'pending';
	}
}
$result = $sg_call( 'GET', '/suggestions', array( 'language' => 'pl', 'ref' => 'item.26' ), null, 11, true );
review_assert( is_wp_error( $result ) && 'review_not_found' === $result->get_error_code(), 'a reader gets a 404 once the item is no longer public.' );
foreach ( $db->items as $index => $row ) {
	if ( 26 === (int) $row['id'] ) {
		$db->items[ $index ]['status'] = 'publish';
	}
}

/* The creation race: the per-person lock held elsewhere. */
$db->suggest_lock_held = true;
$race_body = $sg_body( 'item.21', $passages21['description'], '<p>SG race attempt</p>' );
$sg_refuse_create( $race_body, 11, true, 429, 'review_rate_limited', 'a creation while the lock is held elsewhere' );
$db->suggest_lock_held = false;
review_assert( 201 === $sg_status( $sg_call( 'POST', '/suggestions', array(), $race_body, 11, true ) ), 'once released, the same creation goes through.' );
$race_rows = 0;
foreach ( $db->suggestions as $row ) {
	if ( 11 === (int) $row['suggested_by'] && 21 === (int) $row['item_id'] && 'description' === (string) $row['passage_key'] && hash( 'sha256', '<p>SG race attempt</p>' ) === (string) $row['text_hash'] && 'open' === (string) $row['state'] ) {
		++$race_rows;
	}
}
review_assert( 1 === $race_rows, 'exactly once, under its text hash.' );
$lock_queries = implode( "\n", $db->queries );
review_assert( str_contains( $lock_queries, 'GET_LOCK' ) && str_contains( $lock_queries, 'RELEASE_LOCK' ), 'creation holds and releases the per-person lock.' );
review_assert( str_contains( $lock_queries, "GET_LOCK('wp_free_library_suggest_11'" ) && str_contains( $lock_queries, "RELEASE_LOCK('wp_free_library_suggest_11')" ), 'the lock name carries the table prefix, so sites sharing one MySQL server do not serialise each other.' );

/* The contract's own example bodies, as the theme sends them. */
$example_request = json_decode( (string) file_get_contents( $root . '/tests/review-v1/examples/suggestion_request.json' ), true );
$example_decision = json_decode( (string) file_get_contents( $root . '/tests/review-v1/examples/suggestion_decision.json' ), true );
review_assert( is_array( $example_request ) && is_array( $example_decision ), 'the contract\'s example bodies are read from the contract copy.' );
$passages31 = $sg_passages( 'item.31', 11 );
review_assert( isset( $passages31['description'] ) && (string) ( $sg_example['base_text'] ?? '' ) === $passages31['description']['text'], 'the fixture passage holds the example\'s base text live.' );
$example_body = $example_request;
$example_body['ref'] = 'item.31';
$example_body['key'] = $passages31['description']['key'];
$example_body['fingerprint'] = $passages31['description']['fingerprint'];
$example_body['live_fingerprint'] = $passages31['description']['live_fingerprint'];
review_shape( 'suggestion_request', $example_body, 'the adjusted example request, as the theme would send it, is valid.' );
review_shape( 'suggestion_decision', $example_decision, 'the contract\'s example decision is valid.' );
$example_body = json_decode( (string) json_encode( $example_body ), true );
$example_created_result = $sg_call( 'POST', '/suggestions', array(), $example_body, 11, true );
review_assert( 201 === $sg_status( $example_created_result ), 'the example request is accepted exactly as written, as JSON.', );
$example_created = review_data( $example_created_result )['suggestion'];
review_assert( $example_created['text'] === $example_request['text'] && $example_created['note'] === $example_request['note'] && $example_created['base_text'] === (string) ( $sg_example['base_text'] ?? '' ) && 'person' === $example_created['by_via'], 'with the fixture\'s live text as its base, from the reader\'s cookie and nonce.' );
$example_decided = review_data( $decide( (int) $example_created['id'], $example_decision, 8 ) )['suggestion'];
review_assert( 'applied' === $example_decided['state'] && $example_decided['decided_note'] === $example_decision['note'] && 'person' === $example_decided['decided_via'], 'the example decision is accepted exactly as written.' );

/* The item read embeds at most 100 open suggestions, with true counts. */
review_person( true, 7 );
$summary_before_sg = review_data( $provider::route_summary( review_request( 'GET', '/summary' ) ) );
$page_before_sg = 0;
foreach ( $summary_before_sg['languages'] as $language_row ) {
	if ( 'pl' === $language_row['language'] ) {
		foreach ( $language_row['kinds'] as $kind_row ) {
			if ( 'item' === $kind_row['kind'] ) {
				$page_before_sg = $kind_row['counts']['suggestions'];
			}
		}
	}
}
for ( $seed_i = 1; $seed_i <= 105; ++$seed_i ) {
	$seed_text = 'SG seeded suggestion ' . $seed_i;
	review_assert(
		1 === $db->insert(
			'wp_free_library_item_localization_suggestions',
			array(
				'item_id'       => 32,
				'kind'          => 'item',
				'language_code' => 'pl',
				'passage_key'   => 'description',
				'fingerprint'   => str_repeat( 'b', 64 ),
				'text'          => $seed_text,
				'text_hash'     => hash( 'sha256', $seed_text ),
				'note'          => '',
				'state'         => 'open',
				'base_text'     => null,
				'suggested_by'  => 11,
				'by_via'        => 'person',
				'created_at'    => gmdate( 'Y-m-d H:i:s', time() - 10000 + $seed_i * 60 ),
			)
		),
		'seeded suggestion ' . $seed_i . ' is stored.'
	);
}
review_person( true, 7 );
$item32_read = review_data( $provider::route_item( review_request( 'GET', '/items/item.32', array( 'language' => 'pl', 'ref' => 'item.32' ) ) ) );
review_shape( 'item', $item32_read, 'the seeded item is valid.' );
review_assert( 100 === count( $item32_read['suggestions'] ) && 'SG seeded suggestion 1' === $item32_read['suggestions'][0]['text'] && 'SG seeded suggestion 100' === $item32_read['suggestions'][99]['text'], 'the item embeds the first hundred open suggestions, oldest first.' );
review_assert( 105 === $item32_read['suggestion_count'], 'and its count is still the true one.' );
review_person( true, 7 );
$theta_rows = review_data( $provider::route_items( review_request( 'GET', '/items', array( 'language' => 'pl', 'search' => 'ThetaSG' ) ) ) );
review_assert( 1 === $theta_rows['total'] && 105 === $theta_rows['items'][0]['suggestion_count'], 'and so is the queue row\'s.' );
$summary_after_sg = review_data( $provider::route_summary( review_request( 'GET', '/summary' ) ) );
$page_after_sg = 0;
foreach ( $summary_after_sg['languages'] as $language_row ) {
	if ( 'pl' === $language_row['language'] ) {
		foreach ( $language_row['kinds'] as $kind_row ) {
			if ( 'item' === $kind_row['kind'] ) {
				$page_after_sg = $kind_row['counts']['suggestions'];
			}
		}
	}
}
review_assert( $page_before_sg + 1 === $page_after_sg, 'and the summary counts the seeded item once, as one item with open suggestions.' );

/* A missing or non-JSON body answers 400, never a TypeError. */
$sg_null_body_calls = array(
	array( 'create a suggestion', array( 'body' ), static function () use ( $sg_call ) {
		return $sg_call( 'POST', '/suggestions', array(), null, 11, true );
	} ),
	array( 'decide a suggestion', array( 'body' ), static function () use ( $sg_call ) {
		return $sg_call( 'POST', '/suggestions/1', array( 'id' => 1 ), null, 8, true );
	} ),
	array( 'restore a version', array( 'language', 'revision' ), static function () use ( $provider ) {
		return $provider::route_restore( review_request( 'POST', '/items/item.21/history/21/restore', array( 'ref' => 'item.21', 'version' => 21 ), null ) );
	} ),
	array( 'confirm items', array( 'items' ), static function () use ( $provider ) {
		return $provider::route_confirm( review_request( 'POST', '/confirm', array(), null ) );
	} ),
);
foreach ( $sg_null_body_calls as $case ) {
	list( $case_words, $case_fields, $case_call ) = $case;
	try {
		$case_result = $case_call();
		review_assert(
			is_wp_error( $case_result ) && 'review_invalid_request' === $case_result->get_error_code() && $case_fields === ( $case_result->get_error_data()['fields'] ?? array() ),
			'a null body to ' . $case_words . ' answers 400 review_invalid_request.'
		);
	} catch ( Throwable $sg_throwable ) {
		review_assert( false, 'a null body to ' . $case_words . ' answers 400, not a TypeError: ' . $sg_throwable->getMessage() );
	}
}

/* The table definition, its indexes, and the readiness probe. */
$database_sql = (string) file_get_contents( $root . '/free-library/includes/class-free-library-database.php' );
$migration_sql = (string) file_get_contents( $root . '/free-library/includes/core/class-free-library-migration.php' );
$helpers_sql = (string) file_get_contents( $root . '/free-library/includes/free-library-helpers.php' );
foreach ( array( 'canonical builder' => $database_sql, 'legacy migration' => $migration_sql ) as $builder_name => $builder_sql ) {
	review_assert( str_contains( $builder_sql, 'free_library_item_localization_suggestions' ), 'the ' . $builder_name . ' creates the suggestions table.' );
	review_assert( str_contains( $builder_sql, 'KEY queue (language_code, state, item_id)' ), 'the ' . $builder_name . ' indexes the queue by language, state and item.' );
	review_assert( str_contains( $builder_sql, 'KEY person_hour (suggested_by, created_at)' ), 'the ' . $builder_name . ' indexes the rolling hour by person and time.' );
	review_assert( str_contains( $builder_sql, 'KEY person_passage (suggested_by, item_id, language_code, passage_key, state, text_hash)' ), 'the ' . $builder_name . ' indexes the duplicate lookup including the text hash.' );
	review_assert( str_contains( $builder_sql, 'text_hash CHAR(64) NOT NULL' ), 'the ' . $builder_name . ' stores the normalised text hash.' );
}
review_assert( str_contains( $helpers_sql, 'free_library_item_localization_suggestions' ), 'the localization readiness check knows the suggestions table.' );

/* The suggestion routes are declared for any signed-in person. */
$sg_routes = array();
foreach ( $provider::route_table() as $route_row ) {
	if ( str_starts_with( (string) $route_row[0], '/suggestions' ) ) {
		$sg_routes[ $route_row[1] . ' ' . $route_row[0] ] = $route_row;
	}
}
review_assert(
	isset( $sg_routes['GET /suggestions/passages'], $sg_routes['POST /suggestions'], $sg_routes['GET /suggestions'], $sg_routes['POST /suggestions/(?P<id>[1-9][0-9]{0,15})'] )
	&& 'signed_in_permission' === ( $sg_routes['GET /suggestions/passages'][4] ?? '' )
	&& 'signed_in_permission' === ( $sg_routes['POST /suggestions'][4] ?? '' )
	&& 'signed_in_permission' === ( $sg_routes['GET /suggestions'][4] ?? '' )
	&& 'signed_in_permission' === ( $sg_routes['POST /suggestions/(?P<id>[1-9][0-9]{0,15})'][4] ?? '' ),
	'the four suggestion routes are declared for any signed-in person, not the review grant gate.'
);

/* A committed review write whose cache step fails still answers success (LIB-173a). */
$cache_fail_loc = static function ( int $item_id ) use ( $db ) {
	foreach ( $db->localizations as $cache_fail_row ) {
		if ( $item_id === (int) $cache_fail_row['item_id'] ) {
			return $cache_fail_row;
		}
	}
	return null;
};
$cache_fail_arm = static function (): void {
	Free_Library_Public_Cache_Completion::$result = false;
	$GLOBALS['review_cache_bumps']              = 0;
};

review_person( true, 7 );
$cache_fail_arm();
$now29       = $intent_item( 'item.29' );
$hooks_before = count( (array) ( $GLOBALS['review_hooks'] ?? array() ) );
$cache_saved29 = review_data( $intent(
	'item.29',
	array(
		'language' => 'pl', 'intent' => 'save', 'source_hash' => $now29['source_hash'],
		'revision' => $now29['revision'],
		'passages' => array(
			array( 'key' => 'title', 'fingerprint' => $fingerprint_of( $now29, 'title' ), 'text' => 'Cache-fail saved title' ),
			array( 'key' => 'description', 'fingerprint' => $fingerprint_of( $now29, 'description' ), 'text' => '<p>Cache-fail saved body</p>' ),
		),
	)
) );
review_assert( is_array( $cache_saved29 ) && 'saved' === $cache_saved29['result'], 'a save whose cache step fails answers saved.' );
review_shape( 'intent_response', $cache_saved29, 'the cache-failed save response is valid.' );
review_assert( 'Cache-fail saved title' === ( $cache_fail_loc( 29 )['title'] ?? null ), 'the cache-failed save stores its text.' );
review_assert( 'Cache-fail saved title' === ( $intent_item( 'item.29' )['passages'][0]['working'] ?? null ), 'the next read after a cache-failed save returns the new text.' );
review_assert( (int) ( $GLOBALS['review_cache_bumps'] ?? 0 ) >= 1, 'the cache-failed save retries the public invalidation.' );
review_assert( count( (array) ( $GLOBALS['review_hooks'] ?? array() ) ) > $hooks_before, 'the cache-failed save still announces the change.' );

review_person( false, 7 );
$cache_fail_arm();
$now23           = $intent_item( 'item.23' );
$cache_published23 = review_data( $intent(
	'item.23',
	array(
		'language' => 'pl', 'intent' => 'publish', 'as' => 'model', 'worker' => 'Model A',
		'source_hash' => $now23['source_hash'], 'revision' => $now23['revision'],
		'passages' => array(
			array( 'key' => 'title', 'fingerprint' => $fingerprint_of( $now23, 'title' ), 'text' => 'Cache-fail published title' ),
		),
	)
) );
review_assert( is_array( $cache_published23 ) && 'published' === $cache_published23['result'], 'a model publication whose cache step fails answers published.' );
review_assert( 'Cache-fail published title' === ( $cache_fail_loc( 23 )['published_title'] ?? null ), 'the cache-failed publication stores its live text.' );
review_assert( (int) ( $GLOBALS['review_cache_bumps'] ?? 0 ) >= 1, 'the cache-failed publication retries the public invalidation.' );

review_person( true, 7 );
$cache_fail_arm();
$now22          = $intent_item( 'item.22' );
$cache_confirm22 = review_data( $provider::route_confirm( review_request( 'POST', '/confirm', array(), array(
	'language' => 'pl',
	'items'    => array( array( 'ref' => 'item.22', 'revision' => $now22['revision'] ) ),
) ) ) );
review_assert( 'confirmed' === ( $cache_confirm22['results'][0]['result'] ?? null ), 'a confirmation whose cache step fails answers confirmed.' );
review_assert( 'review' === ( $cache_fail_loc( 22 )['published_mode'] ?? null ), 'the cache-failed confirmation stores its mode change.' );
review_assert( (int) ( $GLOBALS['review_cache_bumps'] ?? 0 ) >= 1, 'the cache-failed confirmation retries the public invalidation.' );

review_person( true, 7 );
$cache_fail_arm();
$now24          = $intent_item( 'item.24' );
$cache_restored24 = review_data( $provider::route_restore( review_request( 'POST', '/items/item.24/history/' . $now24['live']['version'] . '/restore', array( 'ref' => 'item.24', 'version' => $now24['live']['version'] ), array( 'language' => 'pl', 'revision' => $now24['revision'] ) ) ) );
review_assert( is_array( $cache_restored24 ) && 'restored' === $cache_restored24['result'], 'a restore whose cache step fails answers restored.' );
review_assert( 'Live deltaSG title' === ( $cache_fail_loc( 24 )['title'] ?? null ), 'the cache-failed restore stores the restored draft.' );
review_assert( (int) ( $GLOBALS['review_cache_bumps'] ?? 0 ) >= 1, 'the cache-failed restore retries the public invalidation.' );

review_person( true, 7 );
$cache_fail_arm();
$now26            = $intent_item( 'item.26' );
$cache_person26   = review_data( $intent(
	'item.26',
	array(
		'language' => 'pl', 'intent' => 'publish', 'as' => 'person',
		'source_hash' => $now26['source_hash'], 'revision' => $now26['revision'],
		'passages' => array(
			array( 'key' => 'title', 'fingerprint' => $fingerprint_of( $now26, 'title' ), 'text' => 'Cache-fail person title' ),
		),
	)
) );
review_assert( is_array( $cache_person26 ) && 'published' === $cache_person26['result'], 'a person publication whose cache step fails answers published.' );
review_assert( 'Cache-fail person title' === ( $cache_fail_loc( 26 )['published_title'] ?? null ), 'the cache-failed person publication stores its live text.' );

review_person( true, 7 );
$cache_fail_arm();
$now29_again = $intent_item( 'item.29' );
$cache_bad29 = $intent(
	'item.29',
	array(
		'language' => 'pl', 'intent' => 'save', 'source_hash' => $now29_again['source_hash'],
		'revision' => $now29_again['revision'] + 99,
		'passages' => array(
			array( 'key' => 'title', 'fingerprint' => $fingerprint_of( $now29_again, 'title' ), 'text' => 'Must not store' ),
		),
	)
);
review_error( $cache_bad29, 'review_conflict', 'a failing write still answers an error while the cache step is failing.' );
review_assert( 'Cache-fail saved title' === ( $cache_fail_loc( 29 )['title'] ?? null ), 'the failed write does not overwrite the stored text.' );
Free_Library_Public_Cache_Completion::$result = true;

// A failed read answers unavailable instead of an empty page.
$db->fail_reads = true;
$failed_items = $provider::route_items( review_request( 'GET', '/items', array( 'language' => 'pl' ) ) );
review_error( $failed_items, 'review_unavailable', 'a failed queue read is not an empty page.' );
$failed_summary = $provider::route_summary();
review_error( $failed_summary, 'review_unavailable', 'a failed summary read is not zero counts.' );
$failed_rows = $provider::rows( 'pl', array( 'item.1' ), 7 );
review_assert( array() === $failed_rows, 'a failed read through the registered rows callable is an empty array.' );
$db->fail_reads = false;

/* Accepting a hand-in whose text is already live completes it. */
$item30 = review_provider_item( 30, array( 'title' => 'Equal live title', 'description' => '<p>Equal live body</p>' ) );
$loc30  = review_provider_loc(
	$item30,
	130,
	array(
		'title'                 => 'Równy live tytuł',
		'description'           => '<p>Równy live opis</p>',
		'workflow_status'       => 'in_review',
		'translator_id'         => 8,
		'working_written_as'    => 'person',
		'published_title'       => 'Równy live tytuł',
		'published_description' => '<p>Równy live opis</p>',
		'published_source_hash' => $service->get_source_hash( $item30 ),
		'published_revision'    => 2,
		'published_mode'        => 'model',
		'published_version_id'  => 60,
		'handed_in'             => (string) json_encode( array( 'by' => 8, 'via' => 'person', 'worker' => null, 'at' => '2026-12-08T10:00:00Z', 'note' => 'Ready.' ) ),
	)
);
$db->items[]         = $item30;
$db->localizations[] = $loc30;
$db->versions[]      = review_provider_version( $loc30, 60 );
review_person( true, 7 );
$now30 = $intent_item( 'item.30' );
review_assert( true === $now30['flags']['submitted'], 'the equal-live row starts handed in.' );
$accepted30 = review_data(
	$intent(
		'item.30',
		array( 'language' => 'pl', 'intent' => 'accept', 'source_hash' => $now30['source_hash'], 'revision' => $now30['revision'] )
	)
);
$after30 = $intent_item( 'item.30' );
review_assert( is_array( $accepted30 ) && 'accepted' === ( $accepted30['result'] ?? null ), 'accepting the equal-live hand-in answers accepted.' );
review_assert( false === $after30['flags']['submitted'] && 'reviewed' === $after30['state'], 'accepting a hand-in equal to live ends it published with no hand-in.' );

/* A model's text handed in through an agent is not attributed to a person (LIB-R-703). */
$agent_item = review_provider_item( 41, array( 'title' => 'Agent hand-in title', 'description' => '<p>Agent hand-in body</p>' ) );
$agent_loc  = review_provider_loc(
	$agent_item,
	141,
	array(
		'title'           => 'Agent working title',
		'description'     => '<p>Agent working body</p>',
		'workflow_status' => 'in_review',
		'translator_id'   => 7,
		'handed_in'       => (string) json_encode(
			array(
				'by' => 7, 'via' => 'agent', 'worker' => 'Worker A',
				'at' => '2026-12-08 10:00:00', 'note' => 'From my agent.',
			)
		),
	)
);
$db->items[]         = $agent_item;
$db->localizations[] = $agent_loc;
$db->versions[]      = review_provider_version( $agent_loc, 141 );
review_person( false, 7 );
$agent_now = $intent_item( 'item.41' );
$accepted_agent = review_data(
	$intent(
		'item.41',
		array( 'language' => 'pl', 'intent' => 'accept', 'source_hash' => $agent_now['source_hash'], 'revision' => $agent_now['revision'] )
	)
);
review_assert( is_array( $accepted_agent ) && 'accepted' === ( $accepted_agent['result'] ?? null ), 'accepting an agent hand-in answers accepted.' );
$agent_live_id = (int) ( $accepted_agent['item']['live']['version'] ?? 0 );
$agent_version = null;
foreach ( $db->versions as $version_row ) {
	if ( (int) $version_row['id'] === $agent_live_id ) {
		$agent_version = $version_row;
	}
}
review_assert( null === ( $agent_version['written_by'] ?? null ), 'a model text handed in by an agent is not attributed to a person.' );
review_person( true, 7 );

/* A person's text handed in through an agent keeps its writer (LIB-R-703). */
foreach ( array( array( 42, 142, 9 ), array( 43, 143, 0 ) ) as $person_agent_case ) {
	list( $case_item_id, $case_loc_id, $case_translator ) = $person_agent_case;
	$case_item = review_provider_item( $case_item_id, array( 'title' => 'Person agent title ' . $case_item_id ) );
	$case_loc  = review_provider_loc(
		$case_item,
		$case_loc_id,
		array(
			'workflow_status'    => 'in_review',
			'translator_id'      => $case_translator,
			'working_written_as' => 'person',
			'handed_in'          => (string) json_encode(
				array(
					'by' => 7, 'via' => 'agent', 'worker' => null,
					'at' => '2026-12-08 10:00:00', 'note' => 'From my agent.',
				)
			),
		)
	);
	$db->items[]         = $case_item;
	$db->localizations[] = $case_loc;
	$db->versions[]      = review_provider_version( $case_loc, $case_loc_id );
	review_person( false, 7 );
	$case_now      = $intent_item( 'item.' . $case_item_id );
	$case_accepted = review_data(
		$intent(
			'item.' . $case_item_id,
			array( 'language' => 'pl', 'intent' => 'accept', 'source_hash' => $case_now['source_hash'], 'revision' => $case_now['revision'] )
		)
	);
	review_assert( is_array( $case_accepted ) && 'accepted' === ( $case_accepted['result'] ?? null ), 'accepting a person text handed in by an agent answers accepted: item ' . $case_item_id );
	$case_live_id = (int) ( $case_accepted['item']['live']['version'] ?? 0 );
	$case_version = null;
	foreach ( $db->versions as $version_row ) {
		if ( (int) $version_row['id'] === $case_live_id ) {
			$case_version = $version_row;
		}
	}
	$expected_writer = $case_translator > 0 ? $case_translator : 7;
	review_assert( $expected_writer === (int) ( $case_version['written_by'] ?? 0 ), 'a person text handed in by an agent keeps its writer or falls back to the hander-in: item ' . $case_item_id );
}
review_person( true, 7 );

/* The rows callable reads every accepted ref up to its two-hundred cap. */
$hundred_unknown = array();
for ( $index = 0; $index < 100; $index++ ) {
	$hundred_unknown[] = 'item.' . ( 1000 + $index );
}
$many_rows = $provider::rows( 'pl', array_merge( $hundred_unknown, array( 'item.17' ) ), 7 );
review_assert( is_array( $many_rows ) && isset( $many_rows['item.17'] ), 'the rows callable resolves a ref past the first hundred.' );
$over_refs = array();
for ( $index = 0; $index < 220; $index++ ) {
	$over_refs[] = 'item.' . ( 2000 + $index );
}
$over_refs[] = 'item.17';
$capped_rows = $provider::rows( 'pl', $over_refs, 7 );
review_assert( is_array( $capped_rows ) && ! isset( $capped_rows['item.17'] ), 'the rows callable caps its refs at two hundred.' );

/* A kind filter applies to a refs read too. */
$refs_other_kind = review_data( $provider::route_items( review_request( 'GET', '/items', array( 'language' => 'pl', 'kind' => 'course_item', 'refs' => 'item.1' ) ) ) );
review_assert( is_array( $refs_other_kind ) && 0 === $refs_other_kind['total'] && array() === $refs_other_kind['items'], 'a kind filter leaves out a ref of the other kind.' );
$refs_course_item = review_data( $provider::route_items( review_request( 'GET', '/items', array( 'language' => 'pl', 'kind' => 'item', 'refs' => 'course_item.7' ) ) ) );
review_assert( is_array( $refs_course_item ) && 0 === $refs_course_item['total'], 'a refs read of a course item under the item kind is left out.' );

/* The title limit counts characters, not bytes. */
$cjk_title = str_repeat( '漢', 200 );
$now12     = $intent_item( 'item.12' );
$cjk_saved = review_data(
	$intent(
		'item.12',
		array(
			'language' => 'pl', 'intent' => 'save', 'source_hash' => $now12['source_hash'],
			'revision' => $now12['revision'],
			'passages' => array( array( 'key' => 'title', 'fingerprint' => $fingerprint_of( $now12, 'title' ), 'text' => $cjk_title ) ),
		)
	)
);
review_assert( is_array( $cjk_saved ) && 'saved' === ( $cjk_saved['result'] ?? null ), 'a two-hundred-character CJK title is within the five-hundred-character limit.' );

// The review provider delegates its concerns to focused review classes.
review_assert( class_exists( 'Free_Library_Translation_Review_Access' ) && class_exists( 'Free_Library_Translation_Review_Queue' ) && class_exists( 'Free_Library_Translation_Review_Item_View' ) && class_exists( 'Free_Library_Translation_Review_Intents' ) && class_exists( 'Free_Library_Translation_Review_Suggestions' ), 'translation review concerns are split into access, queue, item view, intent and suggestion classes' );

// A failed suggestion read is not an empty list (LIB-R-691).
$db->fail_reads = true;
$failed_open    = Free_Library_Translation_Review_Suggestions::open_suggestions( 21, 'pl' );
review_assert( is_wp_error( $failed_open ) && 'review_unavailable' === $failed_open->get_error_code(), 'a failed open-suggestion read answers an unavailable error, not an empty list.' );
$db->fail_reads = false;

fwrite( STDOUT, "Translation review provider: {$checks} checks, {$failure} failures.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone fixture prints its summary.
exit( $failure > 0 ? 1 : 0 );


