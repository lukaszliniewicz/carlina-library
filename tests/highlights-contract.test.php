<?php

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'FREE_LIBRARY_PREFIX', 'free_library' );

final class WP_Error {
	public function __construct( public $code, public $message = '', public $data = array() ) {}
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $text, $domain = '' ) { unset( $domain ); return $text; }

/**
 * Invoke one optional, single-use fixture callback.
 *
 * @param string $name Fixed option or row boundary.
 * @return void
 */
function hl_run_hook( $name ) {
	$callback = $GLOBALS['hl_hooks'][ $name ] ?? null;
	if ( is_callable( $callback ) ) {
		unset( $GLOBALS['hl_hooks'][ $name ] );
		$callback();
	}
}

/**
 * Install one optional callback at a fixed synthetic boundary.
 *
 * @param string   $name Fixed option or row boundary.
 * @param callable $callback Callback used once by the fixture.
 * @return void
 */
function hl_set_test_hook( $name, $callback ) {
	$GLOBALS['hl_hooks'][ $name ] = $callback;
}

/**
 * Replace the global database binding in one controlled fixture callback.
 *
 * @param Highlights_Test_DB $database Synthetic replacement database.
 * @return void
 */
function hl_replace_test_database( $database ) {
	$GLOBALS['wpdb'] = $database;
}

/**
 * Test-only lock boundary for the highlight service fixture.
 *
 * @package FreeLibrary
 */
final class Free_Library_Settings_Lock {
	/**
	 * The sole currently held fixture handle.
	 *
	 * @var self|null
	 */
	private static $held = null;
	/**
	 * Original database captured when the fixture lock was acquired.
	 *
	 * @var Highlights_Test_DB|null
	 */
	private $database = null;
	/**
	 * Whether this handle has already been released.
	 *
	 * @var bool
	 */
	private $released = false;

	/**
	 * Acquire the fixture's existing observed highlight lock.
	 *
	 * @return self|string Owned handle or finite refusal.
	 */
	public static function acquire_highlights() {
		if ( null !== self::$held ) {
			return 'busy';
		}
		$database = $GLOBALS['wpdb'] ?? null;
		if ( ! is_a( $database, 'Highlights_Test_DB' ) ) {
			return 'unavailable';
		}
		$acknowledgment = $database->get_var( "SELECT GET_LOCK('free_library_highlights', 0)" );
		if ( '0' === $acknowledgment || 0 === $acknowledgment ) {
			return 'busy';
		}
		if ( '1' !== $acknowledgment && 1 !== $acknowledgment ) {
			return 'unavailable';
		}
		$owner           = new self();
		$owner->database = $database;
		self::$held      = $owner;
		return $owner;
	}

	/**
	 * Prove the exact fixture handle and captured driver are still current.
	 *
	 * @return bool Whether this owner remains current.
	 */
	public function is_highlights_current() {
		return false === $this->released && $this === self::$held && ( $GLOBALS['wpdb'] ?? null ) === $this->database && true === $this->database->lock_held;
	}

	/**
	 * Release only this handle through its original driver.
	 *
	 * @return void
	 */
	public function release() {
		if ( $this->released ) {
			return;
		}
		$this->released = true;
		if ( self::$held === $this ) {
			$this->database->get_var( "SELECT RELEASE_LOCK('free_library_highlights')" );
			self::$held = null;
		}
	}
}

function get_option( $name, $default = false ) {
	++$GLOBALS['hl_effect_counts']['get_option'];
	hl_run_hook( 'get_option' );
	if ( array_key_exists( $name, $GLOBALS['hl_option_cache'] ) ) {
		return $GLOBALS['hl_option_cache'][ $name ];
	}
	if ( ! empty( $GLOBALS['hl_notoptions'][ $name ] ) ) {
		return $default;
	}
	if ( is_array( $GLOBALS['hl_alloptions_cache'] ) && array_key_exists( $name, $GLOBALS['hl_alloptions_cache'] ) ) {
		$GLOBALS['hl_option_cache'][ $name ] = $GLOBALS['hl_alloptions_cache'][ $name ];
		return $GLOBALS['hl_alloptions_cache'][ $name ];
	}
	if ( array_key_exists( $name, $GLOBALS['hl_options'] ) ) {
		$GLOBALS['hl_option_cache'][ $name ] = $GLOBALS['hl_options'][ $name ];
		return $GLOBALS['hl_options'][ $name ];
	}
	$GLOBALS['hl_notoptions'][ $name ] = true;
	return $default;
}
function update_option( $name, $value, $autoload = null ) {
	++$GLOBALS['hl_effect_counts']['update_option'];
	$GLOBALS['hl_update_autoloads'][] = $autoload;
	if ( ! empty( $GLOBALS['hl_fail_persist'] ) ) {
		return false;
	}
	$GLOBALS['hl_options'][ $name ] = $value;
	hl_run_hook( 'update_option' );
	return true;
}
function add_option( $name, $value = '', $deprecated = '', $autoload = 'yes' ) {
	++$GLOBALS['hl_effect_counts']['add_option'];
	unset( $deprecated, $autoload );
	if ( ! empty( $GLOBALS['hl_fail_persist'] ) ) {
		return false;
	}
	if ( array_key_exists( $name, $GLOBALS['hl_options'] ) ) {
		return false;
	}
	$GLOBALS['hl_options'][ $name ] = $value;
	hl_run_hook( 'add_option' );
	return true;
}
function wp_cache_delete( $key, $group = '' ) {
	++$GLOBALS['hl_effect_counts']['cache_delete'];
	if ( 'options' !== $group ) {
		return false;
	}
	if ( 'free_library_highlights' === $key ) {
		unset( $GLOBALS['hl_option_cache'][ $key ] );
	} elseif ( 'notoptions' === $key ) {
		$GLOBALS['hl_notoptions'] = array();
	} elseif ( 'alloptions' === $key ) {
		$GLOBALS['hl_alloptions_cache'] = null;
	}
	hl_run_hook( 'cache_delete' );
	return true;
}

function free_library_is_editor_or_admin( $user_id = 0 ) {
	$uid = (int) $user_id > 0 ? (int) $user_id : (int) $GLOBALS['hl_current_user'];
	return in_array( $uid, $GLOBALS['hl_managers'], true );
}
function free_library_assert_item_library_writable( $item ) {
	$id = is_object( $item ) && isset( $item->id ) ? (int) $item->id : 0;
	if ( in_array( $id, $GLOBALS['hl_unwritable'], true ) ) {
		return new WP_Error( 'library_item_managed_by_lms', 'Managed by LMS.', array( 'status' => 409 ) );
	}
	if ( $id <= 0 ) {
		return new WP_Error( 'rest_item_not_found', 'Missing item.', array( 'status' => 404 ) );
	}
	return true;
}
function free_library_bump_public_cache_version() { ++$GLOBALS['hl_bumps']; return ! empty( $GLOBALS['hl_bump_fails'] ) ? false : 'v' . $GLOBALS['hl_bumps']; }
function add_action( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['hl_actions'][] = array( $hook, $callback, $priority ); return true; }
function free_library_invalidate_public_cache(): void { $GLOBALS['hl_actions'][] = array( 'shutdown', 'free_library_invalidate_public_cache', 0 ); }
function is_user_logged_in() { return ! empty( $GLOBALS['hl_logged_in'] ); }
function free_library_public_cache_enabled() { return ! empty( $GLOBALS['hl_read_cache_on'] ); }
function free_library_public_read_cache_only() { return ! empty( $GLOBALS['hl_cache_only'] ); }
function free_library_get_languages() { return array( 'en' => 'English', 'de' => 'German', 'fr' => 'French', 'nl' => 'Dutch', 'pl' => 'Polish' ); }
function free_library_public_offered_language_codes() { return array_map( 'strval', array_keys( free_library_get_languages() ) ); }
function free_library_public_read_cache_cold() { return new WP_Error( 'free_library_cache_cold', 'cold', array( 'status' => 404 ) ); }
function free_library_public_read_cache_key( $name, $parts = array() ) { return 'k-' . $name . '-' . md5( json_encode( $parts ) ); }
function free_library_public_read_cache_get( $key ) { return $GLOBALS['hl_read_cache'][ $key ] ?? null; }
function free_library_public_read_cache_put( $key, $payload ) { $GLOBALS['hl_read_cache'][ $key ] = $payload; return true; }
function get_locale() { return $GLOBALS['hl_locale'] ?? 'en_US'; }
function determine_locale() { return get_locale(); }
function get_current_user_id() { return (int) $GLOBALS['hl_current_user']; }

final class Free_Library_Database {
	public static function instance() { return new self(); }
	public function get_table_name( $name ) { return 'wp_free_library_' . $name; }
}

final class Highlights_Test_DB {
	public $last_error = '';
	public $items = array();
	public $type_ineligible = array();
	public $lock_held = false;
	public $lock_fail_next = false;
	public $fail_get_row = false;
	public $fail_eligibility = false;
	public $queries = array();

	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		foreach ( $args as $arg ) {
			$query = preg_replace( '/%[ds]/', is_int( $arg ) ? (string) $arg : "'" . (string) $arg . "'", $query, 1 );
		}
		return $query;
	}
	public function get_col( $query ) {
		$this->queries[] = $query;
		++$GLOBALS['hl_effect_counts']['get_col'];
		$this->last_error = '';
		if ( false !== strpos( $query, 'term_relationships' ) ) {
			$requested = array();
			if ( preg_match( '/IN \(([^)]+)\)/', $query, $match ) ) {
				foreach ( explode( ',', $match[1] ) as $part ) {
					$candidate = (int) trim( $part, " '\"\t\n\r\0\x0B" );
					if ( $candidate > 0 && ! in_array( $candidate, $requested, true ) ) {
						$requested[] = $candidate;
					}
				}
			}
			return array_values( array_diff( $requested, $this->type_ineligible ) );
		}
		return array();
	}
	public function get_results( $query, $output = null ) {
		$this->queries[] = $query;
		$this->last_error = '';
		if ( false === strpos( $query, 'SELECT DISTINCT i.*' ) || false === strpos( $query, 'term_relationships' ) ) {
			return array();
		}
		if ( $this->fail_eligibility ) {
			$this->last_error = 'lock wait timeout';
			return false;
		}
		$requested = array();
		if ( preg_match( '/IN \(([^)]+)\)/', $query, $match ) ) {
			foreach ( explode( ',', $match[1] ) as $part ) {
				$candidate = (int) trim( $part, " '\"\t\n\r\0\x0B" );
				if ( $candidate > 0 && ! in_array( $candidate, $requested, true ) ) {
					$requested[] = $candidate;
				}
			}
		}
		$rows = array();
		foreach ( $requested as $id ) {
			if ( in_array( $id, $this->type_ineligible, true ) || ! isset( $this->items[ $id ] ) ) {
				continue;
			}
			$row = clone $this->items[ $id ];
			$rows[] = $row;
		}
		if ( 'ARRAY_A' === $output || ( defined( 'ARRAY_A' ) && ARRAY_A === $output ) ) {
			return array_map( static function ( $row ) {
				return (array) $row;
			}, $rows );
		}
		return $rows;
	}
	public function get_var( $query ) {
		$this->queries[] = $query;
		$this->last_error = '';
		if ( false !== strpos( $query, 'GET_LOCK' ) ) {
			if ( $this->lock_fail_next ) {
				$this->lock_fail_next = false;
				return '0';
			}
			$this->lock_held = true;
			return '1';
		}
		if ( false !== strpos( $query, 'RELEASE_LOCK' ) ) {
			$this->lock_held = false;
			return '1';
		}
		return null;
	}
	public function get_row( $query ) {
		$this->queries[] = $query;
		++$GLOBALS['hl_effect_counts']['get_row'];
		if ( $this->fail_get_row ) {
			$this->last_error = 'connection lost';
			return null;
		}
		$this->last_error = '';
		if ( preg_match( '/WHERE id = (\d+)/', $query, $match ) ) {
			$id = (int) $match[1];
			hl_run_hook( 'get_row' );
			return isset( $this->items[ $id ] ) ? clone $this->items[ $id ] : null;
		}
		hl_run_hook( 'get_row' );
		return null;
	}
}

final class Free_Library_Item_Read_Service {
	public static $responses = array();
	public static $calls = array();
	public static $fail_all = false;
	public static $authority_degraded = false;

	public function get_items( $params ) {
		self::$calls[] = $params;
		if ( self::$fail_all ) {
			return array( 'unexpected' => true );
		}
		$status = $params['status'] ?? 'publish';
		$ids    = (array) ( $params['include'] ?? array() );
		$rows   = self::$responses[ $status ] ?? array();
		$out    = array();
		foreach ( $rows as $row ) {
			if ( in_array( $row['id'], $ids, true ) ) {
				$out[] = $row;
			}
		}
		return array( 'data' => $out, 'total' => count( $out ), 'pages' => 1, '_lms_authority' => array( 'cacheable' => ! self::$authority_degraded ) );
	}
}

class WP_REST_Controller {}
final class WP_REST_Server {
	const READABLE = 'GET';
	const CREATABLE = 'POST';
}
final class WP_REST_Request implements ArrayAccess {
	private $params;
	private $json;
	private $has_json = false;
	public $route_params = array();

	public function __construct( $params = array(), $json = null, $has_json = false ) {
		$this->params   = $params;
		$this->json     = $json;
		$this->has_json = $has_json;
	}
	public function get_param( $key ) { return $this->params[ $key ] ?? null; }
	public function get_json_params() { return $this->has_json ? $this->json : null; }
	public function offsetExists( mixed $offset ): bool { return isset( $this->route_params[ $offset ] ); }
	public function offsetGet( mixed $offset ): mixed { return $this->route_params[ $offset ] ?? null; }
	public function offsetSet( mixed $offset, mixed $value ): void { $this->route_params[ $offset ] = $value; }
	public function offsetUnset( mixed $offset ): void { unset( $this->route_params[ $offset ] ); }
}
final class WP_REST_Response {
	private $data;
	private $status;
	private $headers = array();
	public function __construct( $data = null, $status = 200 ) { $this->data = $data; $this->status = $status; }
	public function get_data() { return $this->data; }
	public function get_status() { return $this->status; }
	public function header( $key, $value ) { $this->headers[ (string) $key ] = (string) $value; }
	public function get_headers() { return $this->headers; }
}
final class Free_Library_REST_API {
	public static function instance() { return new self(); }
	public function get_namespace() { return 'free-library/v1'; }
}
function register_rest_route( $namespace, $route, $args ) {
	$GLOBALS['hl_routes'][] = array( $namespace, $route, $args );
	return true;
}

require_once __DIR__ . '/../free-library/includes/services/class-free-library-highlight-service.php';
require_once __DIR__ . '/../free-library/includes/rest-api/class-free-library-rest-highlights-controller.php';

$GLOBALS['hl_pass'] = 0;
$GLOBALS['hl_fail'] = 0;

function hl_assert( $condition, $message ) {
	if ( $condition ) {
		++$GLOBALS['hl_pass'];
	} else {
		++$GLOBALS['hl_fail'];
		fwrite( STDERR, "FAIL: {$message}\n" );
	}
}

function hl_error_status( $error ) {
	$data = $error instanceof WP_Error ? $error->get_error_data() : null;
	return is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
}

function hl_reset() {
	$GLOBALS['hl_options']      = array();
	$GLOBALS['hl_option_cache'] = array();
	$GLOBALS['hl_notoptions']   = array();
	$GLOBALS['hl_alloptions_cache'] = null;
	$GLOBALS['hl_update_autoloads'] = array();
	$GLOBALS['hl_hooks']                       = array();
	$GLOBALS['hl_effect_counts']               = array(
		'get_option'    => 0,
		'update_option' => 0,
		'add_option'    => 0,
		'cache_delete'  => 0,
		'get_col'       => 0,
		'get_row'       => 0,
	);
	$GLOBALS['hl_fail_persist'] = false;
	$GLOBALS['hl_managers']     = array( 7 );
	$GLOBALS['hl_current_user'] = 0;
	$GLOBALS['hl_logged_in']    = false;
	$GLOBALS['hl_unwritable']   = array();
	$GLOBALS['hl_bumps']        = 0;
	$GLOBALS['hl_bump_fails']   = false;
	$GLOBALS['hl_actions']      = array();
	$GLOBALS['hl_routes']       = array();
	$GLOBALS['hl_db']           = new Highlights_Test_DB();
	$GLOBALS['wpdb']            = $GLOBALS['hl_db'];
	Free_Library_Item_Read_Service::$responses = array();
	Free_Library_Item_Read_Service::$calls     = array();
	Free_Library_Item_Read_Service::$fail_all  = false;
	Free_Library_Highlight_Service::reset_request_cache();
}

function hl_login( $user_id ) {
	$GLOBALS['hl_current_user'] = (int) $user_id;
	$GLOBALS['hl_logged_in']    = (int) $user_id > 0;
}

function hl_seed_state( $state ) {
	$GLOBALS['hl_options']['free_library_highlights'] = $state;
	$GLOBALS['hl_option_cache'] = array();
	$GLOBALS['hl_notoptions']   = array();
	$GLOBALS['hl_alloptions_cache'] = null;
	Free_Library_Highlight_Service::reset_request_cache();
}

function hl_make_item( $id, array $overrides = array() ) {
	return (object) array_merge( array(
		'id'           => (int) $id,
		'status'       => 'publish',
		'visibility'   => 'public',
		'is_unlisted'  => 0,
		'parent_id'    => 0,
		'author_id'    => 5,
		'date_created' => '2026-01-01 00:00:00',
	), $overrides );
}

function hl_seed_raw_items( array $ids, array $overrides = array() ) {
	foreach ( $ids as $id ) {
		$GLOBALS['hl_db']->items[ (int) $id ] = hl_make_item( $id, $overrides );
	}
}

function hl_fmt( $id, array $overrides = array() ) {
	return array_merge( array(
		'id'           => (int) $id,
		'status'       => 'publish',
		'visibility'   => 'public',
		'is_unlisted'  => false,
		'parent_id'    => 0,
		'date_created' => '2026-01-01 00:00:00',
		'title'        => 'Item ' . (int) $id,
	), $overrides );
}

function hl_request( $params = array(), $json = null, $has_json = false, $route_params = array() ) {
	$request = new WP_REST_Request( $params, $json, $has_json );
	foreach ( $route_params as $key => $value ) {
		$request[ $key ] = $value;
	}
	return $request;
}

// --- Group 1: defaults ------------------------------------------------------

hl_reset();
$resolved = Free_Library_Highlight_Service::resolve_highlights( 'view', 0 );
hl_assert(
	! is_wp_error( $resolved )
	&& array( 'settings', 'items' ) === array_keys( $resolved )
	&& false === $resolved['settings']['enabled']
	&& 'carousel' === $resolved['settings']['mode']
	&& 8 === $resolved['settings']['limit']
	&& array() === $resolved['items'],
	'absent option resolves to the disabled/carousel/limit-8 public default'
);

// --- Group 2: corrupt stored state fails closed ------------------------------

hl_reset();
hl_seed_state( 'corrupt' );
hl_assert( is_wp_error( Free_Library_Highlight_Service::read_state() ), 'corrupt stored state is a read error' );
$view = Free_Library_Highlight_Service::resolve_highlights( 'view', 0 );
hl_assert(
	! is_wp_error( $view ) && false === $view['settings']['enabled'] && array() === $view['items'],
	'corrupt state still resolves a safe disabled public projection'
);
hl_assert( is_wp_error( Free_Library_Highlight_Service::resolve_highlights( 'edit', 7 ) ), 'corrupt state fails the edit projection' );
hl_assert(
	is_wp_error( Free_Library_Highlight_Service::update_settings( array( 'enabled' => true ), 7 ) ),
	'corrupt state blocks settings writes without a repair write'
);
hl_assert( 'corrupt' === $GLOBALS['hl_options']['free_library_highlights'], 'failed writes never repair or rewrite corrupt state' );

foreach ( array(
	array( 'enabled' => 'yes', 'mode' => 'carousel', 'limit' => 8, 'ids' => array() ),
	array( 'enabled' => false, 'mode' => 'grid', 'limit' => 8, 'ids' => array() ),
	array( 'enabled' => false, 'mode' => 'carousel', 'limit' => 99, 'ids' => array() ),
	array( 'enabled' => false, 'mode' => 'carousel', 'limit' => 8, 'ids' => array( '7' ) ),
	array( 'enabled' => false, 'mode' => 'carousel', 'limit' => 8, 'ids' => array(), 'extra' => 1 ),
) as $index => $bad_state ) {
	hl_reset();
	hl_seed_state( $bad_state );
	hl_assert( is_wp_error( Free_Library_Highlight_Service::read_state() ), "malformed stored state variant {$index} fails closed" );
}

// --- Group 3: settings validation and authorization --------------------------

hl_reset();
hl_login( 0 );
$denied = Free_Library_Highlight_Service::update_settings( array( 'enabled' => true ), 0 );
hl_assert( is_wp_error( $denied ) && 401 === hl_error_status( $denied ), 'anonymous settings writes are unauthorized' );
hl_login( 9 );
$forbidden = Free_Library_Highlight_Service::update_settings( array( 'enabled' => true ), 9 );
hl_assert( is_wp_error( $forbidden ) && 403 === hl_error_status( $forbidden ), 'ordinary members cannot write settings' );

hl_reset();
hl_login( 7 );
hl_seed_state( array( 'enabled' => false, 'mode' => 'carousel', 'limit' => 8, 'ids' => array( 3 ) ) );
$updated = Free_Library_Highlight_Service::update_settings( array( 'enabled' => true ), 7 );
hl_assert(
	! is_wp_error( $updated )
	&& true === $updated['settings']['enabled']
	&& 'carousel' === $updated['settings']['mode']
	&& 8 === $updated['settings']['limit'],
	'partial settings update applies and preserves the registry'
);
hl_assert( array( 3 ) === $GLOBALS['hl_options']['free_library_highlights']['ids'], 'settings writes preserve curated ids' );
hl_assert( 1 === $GLOBALS['hl_bumps'], 'successful settings writes invalidate caches' );

$modes = Free_Library_Highlight_Service::update_settings( array( 'mode' => 'cards', 'limit' => 1 ), 7 );
hl_assert( ! is_wp_error( $modes ) && 'cards' === $modes['settings']['mode'] && 1 === $modes['settings']['limit'], 'mode and lower limit bound apply' );
$upper = Free_Library_Highlight_Service::update_settings( array( 'limit' => 24 ), 7 );
hl_assert( ! is_wp_error( $upper ) && 24 === $upper['settings']['limit'], 'upper limit bound applies' );

$before      = $GLOBALS['hl_options']['free_library_highlights'];
$bumpsBefore = $GLOBALS['hl_bumps'];
$invalid_payloads = array(
	array( 'enabled' => 'yes' ),
	array( 'enabled' => 1 ),
	array( 'mode' => 'grid' ),
	array( 'mode' => '' ),
	array( 'mode' => 5 ),
	array( 'limit' => 0 ),
	array( 'limit' => 25 ),
	array( 'limit' => -1 ),
	array( 'limit' => '8' ),
	array( 'limit' => 8.0 ),
	array( 'limit' => true ),
	array( 'limit' => null ),
	array( 'unknown' => true ),
	array( 'enabled' => true, 'unknown' => true ),
	'not-an-array',
	null,
	42,
);
foreach ( $invalid_payloads as $index => $payload ) {
	$result = Free_Library_Highlight_Service::update_settings( $payload, 7 );
	hl_assert(
		is_wp_error( $result ) && 400 === hl_error_status( $result ),
		"invalid settings payload {$index} is rejected"
	);
}
hl_assert( $before === $GLOBALS['hl_options']['free_library_highlights'], 'rejected settings leave stored state untouched' );
hl_assert( $bumpsBefore === $GLOBALS['hl_bumps'], 'rejected settings never invalidate caches' );

$noop = Free_Library_Highlight_Service::update_settings( array(), 7 );
hl_assert( ! is_wp_error( $noop ) && $before['limit'] === $noop['settings']['limit'], 'empty partial command is a no-op success' );
hl_assert( $bumpsBefore === $GLOBALS['hl_bumps'], 'no-op settings command performs no write' );

// --- Group 4: highlight mutation ---------------------------------------------

hl_reset();
hl_login( 7 );
$GLOBALS['hl_db']->items = array(
	10 => hl_make_item( 10 ),
	11 => hl_make_item( 11, array( 'status' => 'draft' ) ),
	12 => hl_make_item( 12, array( 'visibility' => 'private' ) ),
	13 => hl_make_item( 13, array( 'is_unlisted' => 1 ) ),
	14 => hl_make_item( 14, array( 'parent_id' => 41 ) ),
	15 => hl_make_item( 15 ),
);
$GLOBALS['hl_unwritable'] = array( 15 );

$added = Free_Library_Highlight_Service::set_item_highlighted( 10, array( 'highlighted' => true ), 7 );
hl_assert(
	! is_wp_error( $added ) && 10 === $added['id'] && true === $added['is_highlighted'],
	'eligible item add returns the narrow confirmation'
);
hl_assert( array( 10 ) === $GLOBALS['hl_options']['free_library_highlights']['ids'], 'add persists the curated id' );
hl_assert( 1 === $GLOBALS['hl_bumps'], 'add invalidates caches' );
hl_assert( false === $GLOBALS['hl_db']->lock_held, 'mutation lock is released after add' );

$repeat = Free_Library_Highlight_Service::set_item_highlighted( 10, array( 'highlighted' => true ), 7 );
hl_assert( ! is_wp_error( $repeat ) && true === $repeat['is_highlighted'], 'duplicate add is idempotent' );
hl_assert( 1 === $GLOBALS['hl_bumps'], 'idempotent add performs no write' );

hl_assert(
	is_wp_error( Free_Library_Highlight_Service::set_item_highlighted( 99, array( 'highlighted' => true ), 7 ) )
	&& 404 === hl_error_status( Free_Library_Highlight_Service::set_item_highlighted( 99, array( 'highlighted' => true ), 7 ) ),
	'adding a missing item returns not found'
);
foreach ( array( 11, 12, 13, 14, 15 ) as $ineligible_id ) {
	$rejected = Free_Library_Highlight_Service::set_item_highlighted( $ineligible_id, array( 'highlighted' => true ), 7 );
	hl_assert(
		is_wp_error( $rejected ) && 400 === hl_error_status( $rejected ) && 'highlight_not_eligible' === $rejected->get_error_code(),
		"ineligible item {$ineligible_id} cannot be added"
	);
}
hl_assert( array( 10 ) === $GLOBALS['hl_options']['free_library_highlights']['ids'], 'rejected adds leave the registry untouched' );

foreach ( array(
	array(),
	array( 'highlighted' => 'yes' ),
	array( 'highlighted' => 1 ),
	array( 'highlighted' => null ),
	array( 'highlighted' => true, 'extra' => 1 ),
	'highlighted',
	null,
) as $index => $bad_command ) {
	$result = Free_Library_Highlight_Service::set_item_highlighted( 10, $bad_command, 7 );
	hl_assert( is_wp_error( $result ) && 400 === hl_error_status( $result ), "invalid highlight command {$index} is rejected" );
}
$bad_id = Free_Library_Highlight_Service::set_item_highlighted( 0, array( 'highlighted' => true ), 7 );
hl_assert( is_wp_error( $bad_id ) && 404 === hl_error_status( $bad_id ), 'non-positive ids are not found' );

$removed = Free_Library_Highlight_Service::set_item_highlighted( 10, array( 'highlighted' => false ), 7 );
hl_assert( ! is_wp_error( $removed ) && false === $removed['is_highlighted'], 'remove returns the narrow confirmation' );
hl_assert( array() === $GLOBALS['hl_options']['free_library_highlights']['ids'], 'remove clears the curated id' );
$bumps_after_remove = $GLOBALS['hl_bumps'];
$remove_repeat = Free_Library_Highlight_Service::set_item_highlighted( 10, array( 'highlighted' => false ), 7 );
hl_assert( ! is_wp_error( $remove_repeat ) && false === $remove_repeat['is_highlighted'], 'duplicate remove is idempotent' );
hl_assert( $bumps_after_remove === $GLOBALS['hl_bumps'], 'idempotent remove performs no write' );

$purge_missing = Free_Library_Highlight_Service::set_item_highlighted( 99, array( 'highlighted' => false ), 7 );
hl_assert( ! is_wp_error( $purge_missing ) && false === $purge_missing['is_highlighted'], 'removing a missing id succeeds for stale cleanup' );

$GLOBALS['hl_db']->items[20] = hl_make_item( 20 );
hl_assert( ! is_wp_error( Free_Library_Highlight_Service::set_item_highlighted( 20, array( 'highlighted' => true ), 7 ) ), 'stale-cleanup fixture add succeeds' );
unset( $GLOBALS['hl_db']->items[20] );
$stale_remove = Free_Library_Highlight_Service::set_item_highlighted( 20, array( 'highlighted' => false ), 7 );
hl_assert(
	! is_wp_error( $stale_remove ) && array() === $GLOBALS['hl_options']['free_library_highlights']['ids'],
	'deleted selections can still be removed'
);

$anon_add = Free_Library_Highlight_Service::set_item_highlighted( 10, array( 'highlighted' => true ), 0 );
hl_assert( is_wp_error( $anon_add ) && 401 === hl_error_status( $anon_add ), 'anonymous highlight writes are unauthorized' );
$member_add = Free_Library_Highlight_Service::set_item_highlighted( 10, array( 'highlighted' => true ), 9 );
hl_assert( is_wp_error( $member_add ) && 403 === hl_error_status( $member_add ), 'ordinary members cannot curate highlights' );

// Registry hard cap: 100 ids may be stored, the 101st add is rejected.
hl_reset();
hl_login( 7 );
hl_seed_state( array( 'enabled' => true, 'mode' => 'carousel', 'limit' => 8, 'ids' => range( 1, 100 ) ) );
$GLOBALS['hl_db']->items[101] = hl_make_item( 101 );
$full = Free_Library_Highlight_Service::set_item_highlighted( 101, array( 'highlighted' => true ), 7 );
hl_assert(
	is_wp_error( $full ) && 400 === hl_error_status( $full ) && 'highlight_registry_full' === $full->get_error_code(),
	'registry rejects entries beyond the hard maximum'
);
hl_assert( range( 1, 100 ) === $GLOBALS['hl_options']['free_library_highlights']['ids'], 'rejected overflow leaves the registry untouched' );
hl_assert( ! is_wp_error( Free_Library_Highlight_Service::set_item_highlighted( 1, array( 'highlighted' => false ), 7 ) ), 'freeing one slot succeeds' );
hl_assert( ! is_wp_error( Free_Library_Highlight_Service::set_item_highlighted( 101, array( 'highlighted' => true ), 7 ) ), 'add succeeds after a slot is freed' );

// Unrelated state is preserved: exact option shape, sibling options, no item writes.
hl_assert(
	array( 'enabled', 'mode', 'limit', 'ids' ) === array_keys( $GLOBALS['hl_options']['free_library_highlights'] ),
	'stored state keeps exactly the four owned keys'
);
$GLOBALS['hl_options']['free_library_quick_filters'] = array( 'sentinel' );
Free_Library_Highlight_Service::set_item_highlighted( 101, array( 'highlighted' => false ), 7 );
hl_assert( array( 'sentinel' ) === $GLOBALS['hl_options']['free_library_quick_filters'], 'sibling options survive highlight mutations' );
$item_writes = array_filter( $GLOBALS['hl_db']->queries, static function( $query ) {
	return false !== stripos( $query, 'UPDATE' ) || false !== stripos( $query, 'DELETE' );
} );
hl_assert( array() === $item_writes, 'highlight mutations never write the items table' );

// --- Group 5: public and edit resolution -------------------------------------

hl_reset();
hl_login( 0 );
hl_seed_state( array( 'enabled' => false, 'mode' => 'cards', 'limit' => 5, 'ids' => array( 21, 22 ) ) );
Free_Library_Item_Read_Service::$responses = array( 'publish' => array( hl_fmt( 21 ), hl_fmt( 22 ) ) );
$disabled_view = Free_Library_Highlight_Service::resolve_highlights( 'view', 0 );
hl_assert(
	! is_wp_error( $disabled_view ) && array() === $disabled_view['items'] && 'cards' === $disabled_view['settings']['mode'],
	'disabled configuration resolves no public items'
);
hl_assert( array() === Free_Library_Item_Read_Service::$calls, 'disabled view performs no item query' );

hl_reset();
hl_seed_state( array( 'enabled' => true, 'mode' => 'carousel', 'limit' => 8, 'ids' => array() ) );
$empty_view = Free_Library_Highlight_Service::resolve_highlights( 'view', 0 );
hl_assert( ! is_wp_error( $empty_view ) && array() === $empty_view['items'], 'empty registry resolves no items' );
hl_assert( array() === Free_Library_Item_Read_Service::$calls, 'empty registry never issues an include-less catalogue query' );

hl_reset();
hl_seed_state( array( 'enabled' => true, 'mode' => 'carousel', 'limit' => 2, 'ids' => array( 21, 22, 23, 24, 25, 26 ) ) );
Free_Library_Item_Read_Service::$responses = array(
	'publish' => array(
		hl_fmt( 21, array( 'date_created' => '2026-01-01 00:00:00' ) ),
		hl_fmt( 22, array( 'is_unlisted' => true, 'date_created' => '2026-09-01 00:00:00' ) ),
		hl_fmt( 23, array( 'visibility' => 'private', 'date_created' => '2026-08-01 00:00:00' ) ),
		hl_fmt( 24, array( 'status' => 'draft', 'date_created' => '2026-07-01 00:00:00' ) ),
		hl_fmt( 25, array( 'parent_id' => 9, 'date_created' => '2026-06-01 00:00:00' ) ),
		hl_fmt( 26, array( 'date_created' => '2026-05-01 00:00:00' ) ),
		),
);
$GLOBALS['hl_db']->items = array(
	21 => hl_make_item( 21 ),
	22 => hl_make_item( 22, array( 'is_unlisted' => 1 ) ),
	23 => hl_make_item( 23, array( 'visibility' => 'private' ) ),
	24 => hl_make_item( 24, array( 'status' => 'draft' ) ),
	25 => hl_make_item( 25, array( 'parent_id' => 9 ) ),
	26 => hl_make_item( 26 ),
);
$public = Free_Library_Highlight_Service::resolve_highlights( 'view', 0 );
hl_assert( 1 === count( Free_Library_Item_Read_Service::$calls ), 'public resolution uses one batched list call' );
hl_assert(
	array( 21, 22, 23, 24, 25, 26 ) === Free_Library_Item_Read_Service::$calls[0]['include'],
	'batched call carries the complete curated include set'
);
hl_assert( 100 === Free_Library_Item_Read_Service::$calls[0]['per_page'], 'batched call covers the hard registry maximum' );
hl_assert(
	! is_wp_error( $public )
	&& array( 26, 21 ) === array_column( $public['items'], 'id' ),
	'public items exclude inaccessible candidates, slice the limit afterwards, and order newest-highlighted-first by reversed registry position'
);
hl_assert( array( 'settings', 'items' ) === array_keys( $public ), 'public envelope carries no totals that could skew counts' );

hl_reset();
Free_Library_Item_Read_Service::$fail_all = true;
hl_seed_state( array( 'enabled' => true, 'mode' => 'carousel', 'limit' => 8, 'ids' => array( 21 ) ) );
$failed_read = Free_Library_Highlight_Service::resolve_highlights( 'view', 0 );
hl_assert( ! is_wp_error( $failed_read ) && array() === $failed_read['items'], 'failed batch reads fail closed to empty public items' );

hl_reset();
hl_login( 7 );
hl_seed_state( array( 'enabled' => false, 'mode' => 'carousel', 'limit' => 8, 'ids' => array( 30, 31, 32 ) ) );
Free_Library_Item_Read_Service::$responses = array(
	'publish' => array( hl_fmt( 30, array( 'date_created' => '2026-01-01 00:00:00' ) ) ),
	'pending' => array( hl_fmt( 31, array( 'status' => 'pending', 'date_created' => '2026-03-01 00:00:00' ) ) ),
	'draft'   => array( hl_fmt( 32, array( 'status' => 'draft', 'date_created' => '2026-02-01 00:00:00' ) ) ),
);
$edit = Free_Library_Highlight_Service::resolve_highlights( 'edit', 7 );
hl_assert(
	! is_wp_error( $edit ) && array( 32, 31, 30 ) === array_column( $edit['items'], 'id' ),
	'edit projection merges every readable status newest-highlighted-first despite disabled config'
);
hl_assert( 3 === count( Free_Library_Item_Read_Service::$calls ), 'edit projection reuses three bounded batch calls, never per-item queries' );
hl_assert( array( 'settings', 'items' ) === array_keys( $edit ), 'edit envelope matches the public shape' );

hl_reset();
hl_login( 7 );
hl_seed_state( array( 'enabled' => false, 'mode' => 'carousel', 'limit' => 8, 'ids' => array( 90, 91, 92 ) ) );
Free_Library_Item_Read_Service::$responses = array(
	'publish' => array( hl_fmt( 90 ) ),
	'pending' => array(),
	'draft'   => array(),
);
$edit_with_unavailable = Free_Library_Highlight_Service::resolve_highlights( 'edit', 7 );
$unavailable = array_values( array_filter( $edit_with_unavailable['items'], static function ( $item ) {
	return ! empty( $item['highlight_unavailable'] );
} ) );
hl_assert(
	! is_wp_error( $edit_with_unavailable )
	&& 3 === count( $edit_with_unavailable['items'] )
	&& 2 === count( $unavailable )
	&& array( 'id', 'title', 'is_highlighted', 'highlight_unavailable', 'capabilities' ) === array_keys( $unavailable[0] )
	&& 92 === $unavailable[0]['id']
	&& 'Unavailable selection' === $unavailable[0]['title']
	&& true === $unavailable[0]['is_highlighted']
	&& true === $unavailable[0]['highlight_unavailable']
	&& array( 'highlight' => true ) === $unavailable[0]['capabilities'],
	'edit projection represents deleted or unqueried selections with minimal removable placeholders'
);
$placeholder_removed = Free_Library_Highlight_Service::set_item_highlighted( 91, array( 'highlighted' => false ), 7 );
hl_assert(
	! is_wp_error( $placeholder_removed )
	&& false === $placeholder_removed['is_highlighted']
	&& array( 90, 92 ) === $GLOBALS['hl_options']['free_library_highlights']['ids'],
	'unavailable edit placeholders remain removable through the existing false command'
);

hl_reset();
hl_login( 0 );
$edit_anon = Free_Library_Highlight_Service::resolve_highlights( 'edit', 0 );
hl_assert( is_wp_error( $edit_anon ) && 401 === hl_error_status( $edit_anon ), 'anonymous edit projection is unauthorized' );
hl_login( 9 );
$edit_member = Free_Library_Highlight_Service::resolve_highlights( 'edit', 9 );
hl_assert( is_wp_error( $edit_member ) && 403 === hl_error_status( $edit_member ), 'ordinary members cannot open the edit projection' );

hl_reset();
hl_login( 7 );
$many_ids = range( 1, 100 );
hl_seed_state( array( 'enabled' => false, 'mode' => 'carousel', 'limit' => 8, 'ids' => $many_ids ) );
$many_rows = array();
foreach ( $many_ids as $id ) {
	$many_rows[] = hl_fmt( $id, array( 'date_created' => '2026-01-01 00:00:00' ) );
}
Free_Library_Item_Read_Service::$responses = array( 'publish' => $many_rows );
$capped = Free_Library_Highlight_Service::resolve_highlights( 'edit', 7 );
hl_assert( ! is_wp_error( $capped ) && 100 === count( $capped['items'] ), 'edit projection respects the hard maximum' );

// --- Group 5b: registry ordering, catalogue-type proof, and lang ---------

hl_reset();
hl_login( 0 );
hl_seed_state( array( 'enabled' => true, 'mode' => 'carousel', 'limit' => 8, 'ids' => array( 40, 41 ) ) );
Free_Library_Item_Read_Service::$responses = array(
	'publish' => array(
		hl_fmt( 40, array( 'date_created' => '2026-09-01 00:00:00' ) ),
		hl_fmt( 41, array( 'date_created' => '2026-01-01 00:00:00' ) ),
	),
);
$GLOBALS['hl_db']->items = array(
	40 => hl_make_item( 40 ),
	41 => hl_make_item( 41 ),
);
$registry_ordered = Free_Library_Highlight_Service::resolve_highlights( 'view', 0 );
hl_assert(
	! is_wp_error( $registry_ordered ) && array( 41, 40 ) === array_column( $registry_ordered['items'], 'id' ),
	'highlighting an older catalogue item puts it first via reversed registry order'
);

hl_reset();
hl_login( 0 );
hl_seed_state( array( 'enabled' => true, 'mode' => 'carousel', 'limit' => 8, 'ids' => array( 50, 51 ) ) );
$GLOBALS['hl_db']->type_ineligible = array( 51 );
Free_Library_Item_Read_Service::$responses = array(
	'publish' => array(
		hl_fmt( 50, array( 'date_created' => '2026-01-01 00:00:00' ) ),
		hl_fmt( 51, array( 'date_created' => '2026-09-01 00:00:00' ) ),
	),
);
$GLOBALS['hl_db']->items = array(
	50 => hl_make_item( 50 ),
	51 => hl_make_item( 51 ),
);
$typed = Free_Library_Highlight_Service::resolve_highlights( 'view', 0 );
hl_assert(
	! is_wp_error( $typed ) && array( 50 ) === array_column( $typed['items'], 'id' ),
	'subsidiary or catalogue-hidden types are excluded from the public projection despite top-level listed status'
);
hl_assert(
	1 === count( array_filter( $GLOBALS['hl_db']->queries, static function ( $query ) {
		return false !== strpos( $query, 'SELECT DISTINCT i.*' );
	} ) ),
	'public type and raw-ownership proof uses one bounded taxonomy batch query'
);
hl_assert(
	false === (bool) array_filter( $GLOBALS['hl_db']->queries, static function ( $query ) {
		return false !== strpos( $query, 'SELECT DISTINCT tr.item_id' );
	} ),
	'public type proof does not fall back to per-id column selection'
);

hl_reset();
hl_login( 7 );
$GLOBALS['hl_db']->items[70] = hl_make_item( 70 );
$GLOBALS['hl_db']->type_ineligible = array( 70 );
$typed_add = Free_Library_Highlight_Service::set_item_highlighted( 70, array( 'highlighted' => true ), 7 );
hl_assert(
	is_wp_error( $typed_add ) && 400 === hl_error_status( $typed_add ) && 'highlight_not_eligible' === $typed_add->get_error_code(),
	'catalogue-hidden or subsidiary types cannot be added to the registry'
);
hl_assert( array() === Free_Library_Highlight_Service::read_state()['ids'], 'rejected type adds leave the registry untouched' );

hl_reset();
hl_login( 0 );
hl_seed_state( array( 'enabled' => true, 'mode' => 'carousel', 'limit' => 8, 'ids' => array( 60 ) ) );
Free_Library_Item_Read_Service::$responses = array( 'publish' => array( hl_fmt( 60 ) ) );
$GLOBALS['hl_db']->items[60] = hl_make_item( 60 );
$lang_view = Free_Library_Highlight_Service::resolve_highlights( 'view', 0, 'pl' );
hl_assert(
	! is_wp_error( $lang_view )
	&& 'pl' === ( Free_Library_Item_Read_Service::$calls[0]['lang'] ?? null )
	&& array( 60 ) === array_column( $lang_view['items'], 'id' ),
	'requested language threads through the batched public list call'
);
Free_Library_Item_Read_Service::$calls = array();
$bad_lang_view = Free_Library_Highlight_Service::resolve_highlights( 'view', 0, 'not a language!!!' );
hl_assert(
	! is_wp_error( $bad_lang_view ) && ! array_key_exists( 'lang', Free_Library_Item_Read_Service::$calls[0] ),
	'invalid language tags never enter the batched list call'
);

hl_reset();
hl_login( 7 );
hl_seed_state( array( 'enabled' => true, 'mode' => 'carousel', 'limit' => 8, 'ids' => array( 80, 81, 82 ) ) );
hl_seed_raw_items( array( 80, 81, 82 ) );
$GLOBALS['hl_unwritable'] = array( 81, 82 );
Free_Library_Item_Read_Service::$responses = array(
	'publish' => array(
		hl_fmt( 80 ),
		hl_fmt( 81 ),
		array( 'id' => 82, 'title' => 'Redacted selection' ),
	),
);
$owned_only_for_editor = Free_Library_Highlight_Service::resolve_highlights( 'view', 7 );
hl_assert(
	! is_wp_error( $owned_only_for_editor ) && array( 80 ) === array_column( $owned_only_for_editor['items'], 'id' ),
	'editor public resolution excludes stale LMS-owned and ambiguous raw selections even when formatted data looks eligible or is redacted'
);
hl_login( 0 );
$owned_only_for_anonymous = Free_Library_Highlight_Service::resolve_highlights( 'view', 0 );
hl_assert(
	! is_wp_error( $owned_only_for_anonymous ) && array( 80 ) === array_column( $owned_only_for_anonymous['items'], 'id' ),
	'anonymous public resolution applies the same raw ownership proof to redacted canonical responses'
);

hl_reset();
hl_login( 0 );
hl_seed_state( array( 'enabled' => false, 'mode' => 'carousel', 'limit' => 8, 'ids' => array() ) );
$bootstrap = Free_Library_Highlight_Service::get_bootstrap_settings();
hl_assert(
	array( 'enabled' => false, 'mode' => 'carousel', 'limit' => 8 ) === $bootstrap,
	'bootstrap settings come from a pure read with safe defaults'
);
hl_seed_state( array( 'enabled' => true, 'mode' => 'cards', 'limit' => 5, 'ids' => array( 60 ) ) );
$bootstrap = Free_Library_Highlight_Service::get_bootstrap_settings();
hl_assert(
	array( 'enabled' => true, 'mode' => 'cards', 'limit' => 5 ) === $bootstrap,
	'bootstrap settings expose display state without the curated registry'
);

// --- Group 5c: locked fresh option reads bypass stale caches ------------------

hl_reset();
hl_login( 7 );
hl_seed_state( array( 'enabled' => false, 'mode' => 'carousel', 'limit' => 8, 'ids' => array( 101 ) ) );
Free_Library_Highlight_Service::read_state();
$GLOBALS['hl_options']['free_library_highlights'] = array(
	'enabled' => true,
	'mode'    => 'cards',
	'limit'   => 5,
	'ids'     => array( 101, 102 ),
);
$positive_cache_update = Free_Library_Highlight_Service::update_settings( array( 'limit' => 6 ), 7 );
hl_assert(
	! is_wp_error( $positive_cache_update )
	&& array( 'enabled' => true, 'mode' => 'cards', 'limit' => 6 ) === $positive_cache_update['settings']
	&& array( 101, 102 ) === $GLOBALS['hl_options']['free_library_highlights']['ids']
	&& false === end( $GLOBALS['hl_update_autoloads'] ),
	'locked settings mutation evicts a stale positive option cache, preserves concurrent IDs/settings, and keeps autoload disabled'
);

hl_reset();
hl_login( 7 );
Free_Library_Highlight_Service::read_state();
$GLOBALS['hl_options']['free_library_highlights'] = array(
	'enabled' => false,
	'mode'    => 'cards',
	'limit'   => 4,
	'ids'     => array( 103 ),
);
$missing_cache_update = Free_Library_Highlight_Service::update_settings( array( 'enabled' => true ), 7 );
hl_assert(
	! is_wp_error( $missing_cache_update )
	&& array( 'enabled' => true, 'mode' => 'cards', 'limit' => 4 ) === $missing_cache_update['settings']
	&& array( 103 ) === $GLOBALS['hl_options']['free_library_highlights']['ids']
	&& false === end( $GLOBALS['hl_update_autoloads'] ),
	'locked settings mutation evicts a stale missing-option cache, observes concurrent state, and keeps autoload disabled'
);

// --- Group 6: concurrency and failure paths ----------------------------------

hl_reset();
hl_login( 7 );
hl_seed_state( array( 'enabled' => false, 'mode' => 'carousel', 'limit' => 8, 'ids' => array() ) );
$GLOBALS['hl_db']->lock_fail_next = true;
$locked_settings = Free_Library_Highlight_Service::update_settings( array( 'enabled' => true ), 7 );
hl_assert(
	is_wp_error( $locked_settings ) && 409 === hl_error_status( $locked_settings ),
	'lock contention fails settings writes with a retryable conflict'
);
hl_assert( false === $GLOBALS['hl_db']->lock_held, 'lock is released after contention' );
hl_assert( false === $GLOBALS['hl_options']['free_library_highlights']['enabled'], 'contended writes change nothing' );

$GLOBALS['hl_db']->items[10] = hl_make_item( 10 );
$GLOBALS['hl_db']->lock_fail_next = true;
$locked_add = Free_Library_Highlight_Service::set_item_highlighted( 10, array( 'highlighted' => true ), 7 );
hl_assert( is_wp_error( $locked_add ) && 409 === hl_error_status( $locked_add ), 'lock contention fails highlight writes' );
hl_assert( array() === $GLOBALS['hl_options']['free_library_highlights']['ids'], 'contended adds change nothing' );

hl_reset();
hl_login( 7 );
hl_seed_state( array( 'enabled' => false, 'mode' => 'carousel', 'limit' => 8, 'ids' => array() ) );
$GLOBALS['hl_db']->items[10] = hl_make_item( 10 );
$GLOBALS['hl_fail_persist'] = true;
$persist_failed = Free_Library_Highlight_Service::set_item_highlighted( 10, array( 'highlighted' => true ), 7 );
hl_assert( is_wp_error( $persist_failed ) && 500 === hl_error_status( $persist_failed ), 'persistence failure surfaces instead of false success' );
$GLOBALS['hl_fail_persist'] = false;
Free_Library_Highlight_Service::reset_request_cache();
hl_assert( array() === Free_Library_Highlight_Service::read_state()['ids'], 'failed writes leave the persisted registry unchanged' );

hl_reset();
hl_login( 7 );
$GLOBALS['hl_db']->items[10] = hl_make_item( 10 );
$GLOBALS['hl_db']->fail_get_row = true;
$row_failed = Free_Library_Highlight_Service::set_item_highlighted( 10, array( 'highlighted' => true ), 7 );
hl_assert( is_wp_error( $row_failed ) && 500 === hl_error_status( $row_failed ), 'item-read failure surfaces instead of false success' );

// --- Group 6b: highlight owner drift fences every later effect ---------------

/**
 * Exercise finite highlight-owner drift around the selected external effects.
 *
 * @return void
 */
function hl_test_highlight_lock_boundaries() {
	hl_reset();
	hl_login( 7 );
	$read_preimage = array(
		'enabled' => false,
		'mode'    => 'carousel',
		'limit'   => 8,
		'ids'     => array( 14 ),
	);
	hl_seed_state( $read_preimage );
	$original_db    = $GLOBALS['hl_db'];
	$replacement_db = new Highlights_Test_DB();
	hl_set_test_hook(
		'get_option',
		static function () use ( $replacement_db ) {
			hl_replace_test_database( $replacement_db );
		}
	);
	$read_drift = Free_Library_Highlight_Service::set_item_highlighted( 10, array( 'highlighted' => true ), 7 );
	hl_assert(
		is_wp_error( $read_drift ) && 'highlight_lock_failed' === $read_drift->get_error_code() && 500 === hl_error_status( $read_drift ),
		'database replacement during the first locked option read returns the finite lock failure'
	);
	hl_assert(
		$read_preimage === $GLOBALS['hl_options']['free_library_highlights']
		&& 0 === ( $GLOBALS['hl_effect_counts']['add_option'] ?? 0 )
		&& 0 === ( $GLOBALS['hl_effect_counts']['update_option'] ?? 0 ),
		'read-boundary drift preserves the option preimage and prevents writes'
	);
	hl_assert(
		false === $original_db->lock_held
			&& 1 === count(
				array_filter(
					$original_db->queries,
					static function ( $query ) {
						return false !== strpos( $query, 'RELEASE_LOCK' );
					}
				)
			)
		&& array() === $replacement_db->queries,
		'read-boundary drift releases only the original driver and never reaches the replacement'
	);

	hl_reset();
	hl_login( 7 );
	hl_seed_raw_items( array( 10 ) );
	$original_db    = $GLOBALS['hl_db'];
	$replacement_db = new Highlights_Test_DB();
	hl_set_test_hook(
		'add_option',
		static function () use ( $replacement_db ) {
			hl_replace_test_database( $replacement_db );
		}
	);
	$add_drift = Free_Library_Highlight_Service::set_item_highlighted( 10, array( 'highlighted' => true ), 7 );
	hl_assert(
		is_wp_error( $add_drift ) && 'highlight_lock_failed' === $add_drift->get_error_code() && 500 === hl_error_status( $add_drift ),
		'database replacement during add_option returns the finite lock failure'
	);
	hl_assert(
		array( 10 ) === $GLOBALS['hl_options']['free_library_highlights']['ids']
		&& 1 === ( $GLOBALS['hl_effect_counts']['add_option'] ?? 0 )
		&& 0 === ( $GLOBALS['hl_effect_counts']['update_option'] ?? 0 )
		&& 0 === $GLOBALS['hl_bumps'],
		'add-boundary drift keeps the completed add and stops later writes and public-cache invalidation'
	);
	hl_assert(
		false === $original_db->lock_held
		&& array() === $replacement_db->queries,
		'add-boundary drift releases the original owner without querying the replacement'
	);

	hl_reset();
	hl_login( 7 );
	$update_preimage = array(
		'enabled' => false,
		'mode'    => 'carousel',
		'limit'   => 8,
		'ids'     => array(),
	);
	hl_seed_state( $update_preimage );
	hl_seed_raw_items( array( 10 ) );
	$original_db    = $GLOBALS['hl_db'];
	$replacement_db = new Highlights_Test_DB();
	hl_set_test_hook(
		'update_option',
		static function () use ( $replacement_db ) {
			hl_replace_test_database( $replacement_db );
		}
	);
	$update_drift = Free_Library_Highlight_Service::set_item_highlighted( 10, array( 'highlighted' => true ), 7 );
	hl_assert(
		is_wp_error( $update_drift ) && 'highlight_lock_failed' === $update_drift->get_error_code() && 500 === hl_error_status( $update_drift ),
		'database replacement during update_option returns the finite lock failure'
	);
	hl_assert(
		array( 10 ) === $GLOBALS['hl_options']['free_library_highlights']['ids']
		&& 0 === ( $GLOBALS['hl_effect_counts']['add_option'] ?? 0 )
		&& 1 === ( $GLOBALS['hl_effect_counts']['update_option'] ?? 0 )
		&& 0 === $GLOBALS['hl_bumps'],
		'update-boundary drift retains the completed next state and stops later cache invalidation'
	);
	hl_assert(
		false === $original_db->lock_held
		&& array() === $replacement_db->queries,
		'update-boundary drift releases the original owner without querying the replacement'
	);

	hl_reset();
	hl_login( 7 );
	hl_seed_state( $update_preimage );
	hl_seed_raw_items( array( 10 ) );
	$original_db    = $GLOBALS['hl_db'];
	$replacement_db = new Highlights_Test_DB();
	hl_set_test_hook(
		'update_option',
		static function () use ( $replacement_db ) {
			hl_replace_test_database( $replacement_db );
			throw new RuntimeException( 'SYNTHETIC_PRIVATE_HIGHLIGHT_MARKER' );
		}
	);
	$thrown_drift = Free_Library_Highlight_Service::set_item_highlighted( 10, array( 'highlighted' => true ), 7 );
	hl_assert(
		is_wp_error( $thrown_drift ) && 'highlight_persist_failed' === $thrown_drift->get_error_code() && 500 === hl_error_status( $thrown_drift )
		&& false === strpos( $thrown_drift->get_error_message(), 'SYNTHETIC_PRIVATE_HIGHLIGHT_MARKER' ),
		'a throwing persistence callback returns a finite generic error without disclosing its marker'
	);
	hl_assert(
		array( 10 ) === $GLOBALS['hl_options']['free_library_highlights']['ids']
		&& 1 === ( $GLOBALS['hl_effect_counts']['update_option'] ?? 0 )
		&& 0 === $GLOBALS['hl_bumps'],
		'a throwing persistence callback preserves the completed option effect and skips the public-cache bump'
	);
	hl_assert(
		false === $original_db->lock_held
		&& array() === $replacement_db->queries,
		'a throwing persistence callback still releases only the captured original driver'
	);

	hl_reset();
	hl_login( 7 );
	hl_seed_raw_items( array( 10 ) );
	$original_db    = $GLOBALS['hl_db'];
	$replacement_db = new Highlights_Test_DB();
	hl_set_test_hook(
		'get_row',
		static function () use ( $replacement_db ) {
			hl_replace_test_database( $replacement_db );
		}
	);
	$eligibility_drift = Free_Library_Highlight_Service::set_item_highlighted( 10, array( 'highlighted' => true ), 7 );
	hl_assert(
		is_wp_error( $eligibility_drift ) && 'highlight_lock_failed' === $eligibility_drift->get_error_code() && 500 === hl_error_status( $eligibility_drift ),
		'database replacement during the add-time row eligibility read returns the finite lock failure'
	);
	hl_assert(
		0 === ( $GLOBALS['hl_effect_counts']['get_col'] ?? 0 )
		&& 0 === ( $GLOBALS['hl_effect_counts']['add_option'] ?? 0 )
		&& 0 === ( $GLOBALS['hl_effect_counts']['update_option'] ?? 0 )
		&& 0 === $GLOBALS['hl_bumps']
		&& ! array_key_exists( 'free_library_highlights', $GLOBALS['hl_options'] ),
		'eligibility-boundary drift prevents type queries, option writes, and cache invalidation'
	);
	hl_assert(
		false === $original_db->lock_held
		&& array() === $replacement_db->queries,
		'eligibility-boundary drift releases only the original owner without querying the replacement'
	);

	hl_reset();
	hl_login( 7 );
	hl_seed_state(
		array(
			'enabled' => false,
			'mode'    => 'carousel',
			'limit'   => 8,
			'ids'     => array( 10 ),
		)
	);
	$noop = Free_Library_Highlight_Service::set_item_highlighted( 10, array( 'highlighted' => true ), 7 );
	hl_assert(
		! is_wp_error( $noop )
		&& array(
			'id'             => 10,
			'is_highlighted' => true,
		) === $noop
		&& 0 === ( $GLOBALS['hl_effect_counts']['add_option'] ?? 0 )
		&& 0 === ( $GLOBALS['hl_effect_counts']['update_option'] ?? 0 )
		&& 0 === $GLOBALS['hl_bumps'],
		'idempotent highlight commands remain successful no-ops without option writes or public-cache invalidation'
	);
}

hl_test_highlight_lock_boundaries();

// --- Group 7: REST controller -------------------------------------------------

hl_reset();
hl_login( 0 );
$controller = new Free_Library_REST_Highlights_Controller();
$controller->register_routes();
hl_assert( 3 === count( $GLOBALS['hl_routes'] ), 'controller registers exactly three routes' );
hl_assert(
	'free-library/v1' === $GLOBALS['hl_routes'][0][0]
	&& '/highlights' === $GLOBALS['hl_routes'][0][1]
	&& WP_REST_Server::READABLE === $GLOBALS['hl_routes'][0][2][0]['methods']
	&& array( $controller, 'get_highlights' ) === $GLOBALS['hl_routes'][0][2][0]['callback']
	&& '__return_true' === $GLOBALS['hl_routes'][0][2][0]['permission_callback'],
	'public highlights route stays open with the canonical read token'
);
hl_assert(
	'/highlights/settings' === $GLOBALS['hl_routes'][1][1]
	&& WP_REST_Server::CREATABLE === $GLOBALS['hl_routes'][1][2][0]['methods']
	&& array( $controller, 'update_settings' ) === $GLOBALS['hl_routes'][1][2][0]['callback']
	&& array( $controller, 'highlights_permissions_check' ) === $GLOBALS['hl_routes'][1][2][0]['permission_callback'],
	'settings route requires the manager permission callback'
);
hl_assert(
	'/items/(?P<id>[\\d]+)/highlight' === $GLOBALS['hl_routes'][2][1]
	&& WP_REST_Server::CREATABLE === $GLOBALS['hl_routes'][2][2][0]['methods']
	&& array( $controller, 'set_item_highlight' ) === $GLOBALS['hl_routes'][2][2][0]['callback']
	&& array( $controller, 'highlights_permissions_check' ) === $GLOBALS['hl_routes'][2][2][0]['permission_callback'],
	'item highlight route requires the manager permission callback'
);

$permission = $controller->highlights_permissions_check( hl_request() );
hl_assert( $permission instanceof WP_Error && 401 === hl_error_status( $permission ), 'permission check rejects anonymous callers' );
hl_login( 9 );
$permission = $controller->highlights_permissions_check( hl_request() );
hl_assert( $permission instanceof WP_Error && 403 === hl_error_status( $permission ), 'permission check rejects ordinary members' );
hl_login( 7 );
hl_assert( true === $controller->highlights_permissions_check( hl_request() ), 'permission check allows editors' );

hl_reset();
hl_login( 0 );
Free_Library_Item_Read_Service::$responses = array( 'publish' => array() );
$response = $controller->get_highlights( hl_request() );
hl_assert(
	$response instanceof WP_REST_Response && 200 === $response->get_status()
	&& array( 'settings', 'items' ) === array_keys( $response->get_data() ),
	'controller public GET returns the agreed envelope'
);
$get_headers = $response instanceof WP_REST_Response ? $response->get_headers() : array();
hl_assert(
	'private, no-store, max-age=0' === ( $get_headers['Cache-Control'] ?? null )
	&& 'no-cache' === ( $get_headers['Pragma'] ?? null ),
	'controller GET sends private no-store headers so session capabilities never enter a shared cache'
);
$edit_denied = $controller->get_highlights( hl_request( array( 'context' => 'edit' ) ) );
hl_assert( $edit_denied instanceof WP_Error && 401 === hl_error_status( $edit_denied ), 'controller edit GET enforces authentication' );

// Anonymous public highlights are kept per language, only when the read was complete.
hl_reset();
hl_login( 0 );
$GLOBALS['hl_read_cache_on'] = true;
$GLOBALS['hl_read_cache']    = array();
hl_seed_state( array( 'enabled' => true, 'mode' => 'carousel', 'limit' => 8, 'ids' => array( 61 ) ) );
Free_Library_Item_Read_Service::$responses = array( 'publish' => array( hl_fmt( 61 ) ) );
$GLOBALS['hl_cache_only']                  = true;
$cold = $controller->get_highlights( hl_request( array( 'lang' => 'de' ) ) );
hl_assert( $cold instanceof WP_Error && 'free_library_cache_cold' === $cold->get_error_code() && array() === Free_Library_Item_Read_Service::$calls, 'a cached-only highlight read on a cold cache computes nothing' );
$GLOBALS['hl_cache_only'] = false;
$controller->get_highlights( hl_request( array( 'lang' => 'de' ) ) );
$calls_after_miss = count( Free_Library_Item_Read_Service::$calls );
hl_assert( 1 === $calls_after_miss && 1 === count( $GLOBALS['hl_read_cache'] ), 'the first anonymous read computes and is kept' );
$cached_response = $controller->get_highlights( hl_request( array( 'lang' => 'de' ) ) );
hl_assert( $calls_after_miss === count( Free_Library_Item_Read_Service::$calls ), 'a repeat in the same language is served from the cache' );
hl_assert( $cached_response instanceof WP_REST_Response && 'private, no-store, max-age=0' === ( $cached_response->get_headers()['Cache-Control'] ?? null ), 'a cached answer is still private to the browser' );
$GLOBALS['hl_cache_only'] = true;
$warm = $controller->get_highlights( hl_request( array( 'lang' => 'de' ) ) );
hl_assert( $warm instanceof WP_REST_Response && $calls_after_miss === count( Free_Library_Item_Read_Service::$calls ), 'a cached-only read on a warm cache is answered from it' );
$GLOBALS['hl_cache_only'] = false;
$controller->get_highlights( hl_request( array( 'lang' => 'fr' ) ) );
hl_assert( 2 === count( $GLOBALS['hl_read_cache'] ), 'another language is another cache entry' );
$keys_before_locale   = array_keys( $GLOBALS['hl_read_cache'] );
$GLOBALS['hl_locale'] = 'de_DE';
$controller->get_highlights( hl_request( array( 'lang' => 'de' ) ) );
$locale_keys = array_diff( array_keys( $GLOBALS['hl_read_cache'] ), $keys_before_locale );
hl_assert( 1 === count( $locale_keys ), 'another interface locale is another cache entry for the localized highlight labels' );
foreach ( $locale_keys as $locale_key ) {
	unset( $GLOBALS['hl_read_cache'][ $locale_key ] );
}
unset( $GLOBALS['hl_locale'] );
foreach ( array( 'zz', 'DE', 'de-DE' ) as $odd_language ) {
	$calls_before = count( Free_Library_Item_Read_Service::$calls );
	$controller->get_highlights( hl_request( array( 'lang' => $odd_language ) ) );
	$controller->get_highlights( hl_request( array( 'lang' => $odd_language ) ) );
	hl_assert( $calls_before + 2 === count( Free_Library_Item_Read_Service::$calls ) && 2 === count( $GLOBALS['hl_read_cache'] ), "a language the site does not offer ({$odd_language}) is computed each time and never kept" );
}
$GLOBALS['wpdb']->fail_eligibility = true;
$kept_before = count( $GLOBALS['hl_read_cache'] );
$controller->get_highlights( hl_request( array( 'lang' => 'pl' ) ) );
hl_assert( $kept_before === count( $GLOBALS['hl_read_cache'] ), 'a list emptied by a failed eligibility query is never kept' );
$GLOBALS['wpdb']->fail_eligibility = false;
Free_Library_Item_Read_Service::$authority_degraded = true;
$controller->get_highlights( hl_request( array( 'lang' => 'nl' ) ) );
hl_assert( 2 === count( $GLOBALS['hl_read_cache'] ), 'a read whose LMS authority could not be classified is never kept' );
Free_Library_Item_Read_Service::$authority_degraded = false;
hl_login( 7 );
$before_signed_in = count( $GLOBALS['hl_read_cache'] );
$GLOBALS['hl_read_cache_on'] = false;
$GLOBALS['hl_cache_only']    = true;
$controller->get_highlights( hl_request( array( 'lang' => 'de' ) ) );
hl_assert( $before_signed_in === count( $GLOBALS['hl_read_cache'] ), 'a signed-in read neither reads nor writes the cache' );
unset( $GLOBALS['hl_read_cache_on'], $GLOBALS['hl_cache_only'], $GLOBALS['hl_read_cache'] );

hl_reset();
hl_login( 0 );
hl_seed_state( array( 'enabled' => true, 'mode' => 'carousel', 'limit' => 8, 'ids' => array( 61 ) ) );
Free_Library_Item_Read_Service::$responses = array( 'publish' => array( hl_fmt( 61 ) ) );
$controller->get_highlights( hl_request( array( 'lang' => 'de' ) ) );
hl_assert(
	'de' === ( Free_Library_Item_Read_Service::$calls[0]['lang'] ?? null ),
	'controller GET threads the requested language to the batched list call'
);

hl_reset();
hl_login( 7 );
hl_seed_state( array( 'enabled' => false, 'mode' => 'carousel', 'limit' => 8, 'ids' => array() ) );
$settings_response = $controller->update_settings( hl_request( array(), array( 'enabled' => true ), true ) );
hl_assert(
	$settings_response instanceof WP_REST_Response && true === $settings_response->get_data()['settings']['enabled'],
	'controller settings POST returns the updated settings'
);
$settings_rejected = $controller->update_settings( hl_request( array(), null, false ) );
hl_assert( $settings_rejected instanceof WP_Error && 400 === hl_error_status( $settings_rejected ), 'controller rejects a non-object settings body' );

hl_reset();
hl_login( 7 );
$GLOBALS['hl_db']->items[10] = hl_make_item( 10 );
$item_response = $controller->set_item_highlight( hl_request( array(), array( 'highlighted' => true ), true, array( 'id' => 10 ) ) );
hl_assert(
	$item_response instanceof WP_REST_Response
	&& 10 === $item_response->get_data()['id']
	&& true === $item_response->get_data()['is_highlighted'],
	'controller item POST returns the narrow confirmation'
);
$item_rejected = $controller->set_item_highlight( hl_request( array(), array( 'highlighted' => true, 'mode' => 'cards' ), true, array( 'id' => 10 ) ) );
hl_assert( $item_rejected instanceof WP_Error && 400 === hl_error_status( $item_rejected ), 'controller rejects highlight bodies with unknown fields' );

// --- Group 8: item response decoration ----------------------------------------

hl_reset();
hl_login( 7 );
hl_seed_state( array( 'enabled' => true, 'mode' => 'carousel', 'limit' => 8, 'ids' => array( 50 ) ) );
$GLOBALS['hl_db']->items[50] = hl_make_item( 50 );
$GLOBALS['hl_db']->items[51] = hl_make_item( 51 );
$GLOBALS['hl_db']->items[52] = hl_make_item( 52, array( 'status' => 'draft' ) );
$valid_type_terms = array(
	array(
		'taxonomy'        => 'type',
		'show_in_catalogue' => '1',
		'is_subsidiary'    => '0',
	),
);

$decorated = Free_Library_Highlight_Service::decorate_item_response( array( 'id' => 51, 'capabilities' => array( 'edit' => true ) ), hl_make_item( 51 ), $valid_type_terms );
hl_assert(
	false === $decorated['is_highlighted'] && true === $decorated['capabilities']['highlight'] && true === $decorated['capabilities']['edit'],
	'editors may add eligible unhighlighted items without disturbing existing capabilities'
);
$decorated = Free_Library_Highlight_Service::decorate_item_response( array( 'id' => 50, 'capabilities' => array() ), hl_make_item( 50 ), $valid_type_terms );
hl_assert( true === $decorated['is_highlighted'] && true === $decorated['capabilities']['highlight'], 'highlighted items report membership' );
$decorated = Free_Library_Highlight_Service::decorate_item_response( array( 'id' => 52 ), hl_make_item( 52, array( 'status' => 'draft' ) ) );
hl_assert( false === $decorated['is_highlighted'] && false === $decorated['capabilities']['highlight'], 'ineligible unhighlighted items offer no toggle' );

foreach ( array(
	array( 'taxonomy' => 'type', 'show_in_catalogue' => '0', 'is_subsidiary' => '0' ),
	array( 'taxonomy' => 'type', 'show_in_catalogue' => '1', 'is_subsidiary' => '1' ),
	array( 'taxonomy' => 'type', 'show_in_catalogue' => '1' ),
	array( 'taxonomy' => 'content_category', 'show_in_catalogue' => '1', 'is_subsidiary' => '0' ),
	array(),
) as $index => $invalid_terms ) {
	$decorated = Free_Library_Highlight_Service::decorate_item_response( array( 'id' => 51 ), hl_make_item( 51 ), array( $invalid_terms ) );
	hl_assert( false === $decorated['capabilities']['highlight'], "missing or ineligible type proof {$index} hides the add capability" );
}

hl_seed_state( array( 'enabled' => true, 'mode' => 'carousel', 'limit' => 8, 'ids' => array( 52 ) ) );
$decorated = Free_Library_Highlight_Service::decorate_item_response( array( 'id' => 52 ), hl_make_item( 52, array( 'status' => 'draft' ) ) );
hl_assert( true === $decorated['is_highlighted'] && true === $decorated['capabilities']['highlight'], 'stale highlighted items remain removable' );

hl_login( 9 );
$decorated = Free_Library_Highlight_Service::decorate_item_response( array( 'id' => 52, 'capabilities' => array( 'edit' => false ) ), hl_make_item( 52, array( 'status' => 'draft' ) ) );
hl_assert( true === $decorated['is_highlighted'] && false === $decorated['capabilities']['highlight'], 'ordinary members never receive the highlight capability' );
hl_login( 0 );
$decorated = Free_Library_Highlight_Service::decorate_item_response( array( 'id' => 51 ), hl_make_item( 51 ), $valid_type_terms );
hl_assert( false === $decorated['is_highlighted'] && false === $decorated['capabilities']['highlight'], 'anonymous responses carry safe defaults' );

hl_reset();
hl_login( 7 );
hl_seed_state( array( 'enabled' => true, 'mode' => 'carousel', 'limit' => 8, 'ids' => array() ) );
$GLOBALS['hl_bump_fails'] = true;
$bump_log                = tempnam( sys_get_temp_dir(), 'fl-highlight-bump-' );
$previous_error_log      = ini_set( 'error_log', $bump_log );
$failed_bump             = Free_Library_Highlight_Service::update_settings( array( 'limit' => 5 ), 7 );
ini_set( 'error_log', (string) $previous_error_log );
hl_assert( ! is_wp_error( $failed_bump ) && 5 === $failed_bump['settings']['limit'], 'a failed public-cache bump does not fail the committed highlight settings write' );
hl_assert( in_array( array( 'shutdown', 'free_library_invalidate_public_cache', 0 ), $GLOBALS['hl_actions'], true ), 'a failed public-cache bump schedules a shutdown retry' );
hl_assert( false !== strpos( (string) file_get_contents( $bump_log ), 'public cache invalidation was not acknowledged' ), 'a failed public-cache bump is logged for follow-up' );
@unlink( $bump_log );

fwrite( STDOUT, "highlights-contract: {$GLOBALS['hl_pass']} passed, {$GLOBALS['hl_fail']} failed\n" );
exit( $GLOBALS['hl_fail'] > 0 ? 1 : 0 );
