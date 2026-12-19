<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- The fixture must declare the WordPress request and LMS adapter doubles.
/**
 * Regression coverage for the passive public-cache helper module.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}

if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}

$GLOBALS['public_cache_test_effects']      = array();
$GLOBALS['public_cache_test_options']      = array( 'free_library_public_cache_version' => 'generation-initial' );
$GLOBALS['public_cache_test_object_cache'] = array( 'preexisting' => array( 'key' => 'preserve-me' ) );
$GLOBALS['public_cache_test_transients']   = array( 'preexisting' => 'preserve-me' );
$GLOBALS['public_cache_test_controls']     = array(
	'admin'         => false,
	'logged_in'     => false,
	'ttl_filter'    => null,
	'locale'        => 'en_US',
	'home'          => 'https://library.example',
	'lms_signature' => 'signature-current',
);

/**
 * Record a controlled WordPress API call made by the module.
 *
 * @param string $name      API name.
 * @param array  $arguments Arguments supplied to the API.
 * @return void
 */
function public_cache_helper_test_record( $name, $arguments = array() ) {
	$GLOBALS['public_cache_test_effects'][] = array( $name, $arguments );
}

/**
 * Assert one fixture condition.
 *
 * @param mixed  $condition Condition to check.
 * @param string $message   Failure description.
 * @return void
 * @throws RuntimeException When the assertion fails.
 */
function public_cache_helper_test_assert( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( esc_html( $message ) );
	}

	++$GLOBALS['public_cache_test_assertions'];
}

/**
 * Escape a test assertion message for an exception.
 *
 * @param string $text Assertion message.
 * @return string Escaped assertion message.
 */
function esc_html( $text ) {
	return htmlspecialchars( $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
}

/**
 * Count the recorded calls to one controlled WordPress API.
 *
 * @param string $name API name.
 * @return int Number of recorded calls.
 */
function public_cache_helper_test_effect_count( $name ) {
	$count = 0;
	foreach ( $GLOBALS['public_cache_test_effects'] as $effect ) {
		if ( $name === $effect[0] ) {
			++$count;
		}
	}

	return $count;
}

/**
 * Return the last recorded call to one controlled WordPress API.
 *
 * @param string $name API name.
 * @return array Last recorded effect, or an empty array.
 */
function public_cache_helper_test_last_effect( $name ) {
	foreach ( array_reverse( $GLOBALS['public_cache_test_effects'] ) as $effect ) {
		if ( $name === $effect[0] ) {
			return $effect;
		}
	}

	return array();
}

/**
 * Controlled WordPress filter stub.
 *
 * @param string $tag   Filter name.
 * @param mixed  $value Filter value.
 * @return mixed Filtered value.
 */
function apply_filters( $tag, $value ) {
	public_cache_helper_test_record( 'apply_filters', array( $tag, $value ) );
	if ( 'free_library_public_cache_ttl' === $tag && null !== $GLOBALS['public_cache_test_controls']['ttl_filter'] ) {
		return $GLOBALS['public_cache_test_controls']['ttl_filter'];
	}

	return $value;
}

/**
 * Controlled administrative-context stub.
 *
 * @return bool Whether the test request is administrative.
 */
function is_admin() {
	public_cache_helper_test_record( 'is_admin' );
	return $GLOBALS['public_cache_test_controls']['admin'];
}

/**
 * Controlled login-context stub.
 *
 * @return bool Whether the test request is logged in.
 */
function is_user_logged_in() {
	public_cache_helper_test_record( 'is_user_logged_in' );
	return $GLOBALS['public_cache_test_controls']['logged_in'];
}

/**
 * Controlled option reader.
 *
 * @param string $option  Option name.
 * @param mixed  $default_value Default value.
 * @return mixed Stored option or default.
 */
function get_option( $option, $default_value = false ) {
	public_cache_helper_test_record( 'get_option', array( $option, $default_value ) );
	return array_key_exists( $option, $GLOBALS['public_cache_test_options'] )
		? $GLOBALS['public_cache_test_options'][ $option ]
		: $default_value;
}

/**
 * Controlled option seeder.
 *
 * @param string $option     Option name.
 * @param mixed  $value      Option value.
 * @param string $deprecated Deprecated argument.
 * @param bool   $autoload   Whether the option autoloads.
 * @return bool Whether the option was added.
 */
function add_option( $option, $value, $deprecated = '', $autoload = true ) {
	public_cache_helper_test_record( 'add_option', array( $option, $value, $deprecated, $autoload ) );
	if ( ! array_key_exists( $option, $GLOBALS['public_cache_test_options'] ) ) {
		$GLOBALS['public_cache_test_options'][ $option ] = $value;
		return true;
	}

	return false;
}

/**
 * Controlled option updater.
 *
 * @param string $option   Option name.
 * @param mixed  $value    Option value.
 * @param mixed  $autoload Whether the option autoloads.
 * @return bool Whether the option changed.
 */
function update_option( $option, $value, $autoload = null ) {
	public_cache_helper_test_record( 'update_option', array( $option, $value, $autoload ) );
	$GLOBALS['public_cache_test_options'][ $option ] = $value;
	return true;
}

/**
 * Controlled transient deletion.
 *
 * @param string $transient Transient name.
 * @return bool Whether the transient was deleted.
 */
function delete_transient( $transient ) {
	public_cache_helper_test_record( 'delete_transient', array( $transient ) );
	unset( $GLOBALS['public_cache_test_transients'][ $transient ] );
	return true;
}

/**
 * Controlled object-cache reader.
 *
 * @param string|int $key   Cache key.
 * @param string     $group Cache group.
 * @param bool       $force Whether to force a persistent-cache read.
 * @param bool|null  $found Whether the key was found, passed by reference.
 * @return mixed Cached value or false when absent.
 */
function wp_cache_get( $key, $group = '', $force = false, &$found = null ) {
	public_cache_helper_test_record( 'wp_cache_get', array( $key, $group, $force ) );
	$group_cache = $GLOBALS['public_cache_test_object_cache'][ $group ] ?? array();
	$found       = array_key_exists( $key, $group_cache );
	return $found ? $group_cache[ $key ] : false;
}

/**
 * Controlled object-cache writer.
 *
 * @param string|int $key    Cache key.
 * @param mixed      $value  Cache value.
 * @param string     $group  Cache group.
 * @param int        $expire Expiration in seconds.
 * @return bool Whether the value was stored.
 */
function wp_cache_set( $key, $value, $group = '', $expire = 0 ) {
	public_cache_helper_test_record( 'wp_cache_set', array( $key, $value, $group, $expire ) );
	if ( ! isset( $GLOBALS['public_cache_test_object_cache'][ $group ] ) ) {
		$GLOBALS['public_cache_test_object_cache'][ $group ] = array();
	}

	$GLOBALS['public_cache_test_object_cache'][ $group ][ $key ] = $value;
	return true;
}

/**
 * Controlled cache-key sanitizer.
 *
 * @param string $key Key to sanitize.
 * @return string Sanitized key.
 */
function sanitize_key( $key ) {
	public_cache_helper_test_record( 'sanitize_key', array( $key ) );
	$key = strtolower( (string) $key );
	return preg_replace( '/[^a-z0-9_-]/', '', $key ) ?? '';
}

/**
 * Controlled locale resolver.
 *
 * @return string Current locale.
 */
function determine_locale() {
	public_cache_helper_test_record( 'determine_locale' );
	return $GLOBALS['public_cache_test_controls']['locale'];
}

/**
 * Controlled locale fallback.
 *
 * @return string Configured locale.
 */
function get_locale() {
	public_cache_helper_test_record( 'get_locale' );
	return $GLOBALS['public_cache_test_controls']['locale'];
}

/**
 * Controlled home URL builder.
 *
 * @param string $path Path appended to the configured home URL.
 * @return string Home URL.
 */
function home_url( $path = '' ) {
	public_cache_helper_test_record( 'home_url', array( $path ) );
	return rtrim( $GLOBALS['public_cache_test_controls']['home'], '/' ) . $path;
}

/**
 * Controlled WordPress JSON-encoder stub.
 *
 * @param mixed $value Value to encode.
 * @param int   $flags Encoding flags.
 * @param int   $depth Maximum depth.
 * @return string|false Encoded value or false on failure.
 */
function wp_json_encode( $value, $flags = 0, $depth = 512 ) {
	public_cache_helper_test_record( 'wp_json_encode' );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- This isolated WordPress API double must invoke the native encoder, not itself.
	return json_encode( $value, $flags, $depth );
}

/**
 * Controlled REST request double.
 */
class WP_REST_Request /* phpcs:ignore Universal.Files.SeparateFunctionsFromOO.Mixed -- This executable fixture supplies controlled WordPress functions and named request/adapter doubles. */ {
	/**
	 * Request parameters.
	 *
	 * @var array
	 */
	public $params;

	/**
	 * Save the supplied request parameters.
	 *
	 * @param array $params Request parameters.
	 */
	public function __construct( $params ) {
		$this->params = $params;
	}

	/**
	 * Return the request parameters.
	 *
	 * @return array Request parameters.
	 */
	public function get_params() {
		public_cache_helper_test_record( 'request_get_params' );
		return $this->params;
	}
}

$GLOBALS['public_cache_test_assertions'] = 0;
$initial_effects                         = $GLOBALS['public_cache_test_effects'];
$initial_options                         = $GLOBALS['public_cache_test_options'];
$initial_object_cache                    = $GLOBALS['public_cache_test_object_cache'];
$initial_transients                      = $GLOBALS['public_cache_test_transients'];
$initial_controls                        = $GLOBALS['public_cache_test_controls'];
$module_path                             = __DIR__ . '/../free-library/includes/free-library-public-cache.php';

require $module_path;

public_cache_helper_test_assert( $initial_effects === $GLOBALS['public_cache_test_effects'], 'module inclusion makes no WordPress API calls' );
public_cache_helper_test_assert( $initial_options === $GLOBALS['public_cache_test_options'], 'module inclusion leaves options unchanged' );
public_cache_helper_test_assert( $initial_object_cache === $GLOBALS['public_cache_test_object_cache'], 'module inclusion leaves object cache unchanged' );
public_cache_helper_test_assert( $initial_transients === $GLOBALS['public_cache_test_transients'], 'module inclusion leaves transients unchanged' );
public_cache_helper_test_assert( $initial_controls === $GLOBALS['public_cache_test_controls'], 'module inclusion leaves test controls unchanged' );
public_cache_helper_test_assert( ! class_exists( 'Free_Library_LMS_Adapter', false ), 'module inclusion does not discover the optional LMS adapter' );

$effects_before_second_require = $GLOBALS['public_cache_test_effects'];
require $module_path;
public_cache_helper_test_assert( $effects_before_second_require === $GLOBALS['public_cache_test_effects'], 'a second plain require has no runtime effects' );
public_cache_helper_test_assert( ! class_exists( 'Free_Library_LMS_Adapter', false ), 'a second require still does not discover the optional LMS adapter' );

public_cache_helper_test_assert( 'free_library_public' === free_library_public_cache_group(), 'public cache uses the existing fixed group' );

$GLOBALS['public_cache_test_controls']['ttl_filter'] = -15;
public_cache_helper_test_assert( 0 === free_library_public_cache_ttl(), 'negative TTL filter output clamps to zero' );
$GLOBALS['public_cache_test_controls']['ttl_filter'] = '37';
public_cache_helper_test_assert( 37 === free_library_public_cache_ttl(), 'positive TTL filter output is cast and retained' );

$GLOBALS['public_cache_test_controls']['admin']     = true;
$GLOBALS['public_cache_test_controls']['logged_in'] = false;
$filter_calls_before_admin                          = public_cache_helper_test_effect_count( 'apply_filters' );
public_cache_helper_test_assert( ! free_library_public_cache_enabled(), 'administrative requests cannot use the public cache' );
public_cache_helper_test_assert( public_cache_helper_test_effect_count( 'apply_filters' ) === $filter_calls_before_admin, 'admin gating precedes TTL filtering' );

$GLOBALS['public_cache_test_controls']['admin']     = false;
$GLOBALS['public_cache_test_controls']['logged_in'] = true;
$filter_calls_before_login                          = public_cache_helper_test_effect_count( 'apply_filters' );
public_cache_helper_test_assert( ! free_library_public_cache_enabled(), 'logged-in users cannot use the public cache' );
public_cache_helper_test_assert( public_cache_helper_test_effect_count( 'apply_filters' ) === $filter_calls_before_login, 'login gating precedes TTL filtering' );

$GLOBALS['public_cache_test_controls']['logged_in']  = false;
$GLOBALS['public_cache_test_controls']['ttl_filter'] = 37;
public_cache_helper_test_assert( free_library_public_cache_enabled(), 'anonymous public requests are enabled when TTL is positive' );
$GLOBALS['public_cache_test_controls']['ttl_filter'] = 0;
public_cache_helper_test_assert( ! free_library_public_cache_enabled(), 'zero TTL disables the public cache' );

define( 'FREE_LIBRARY_DISABLE_PUBLIC_CACHE', true );
$filter_calls_before_disable = public_cache_helper_test_effect_count( 'apply_filters' );
public_cache_helper_test_assert( ! free_library_public_cache_enabled(), 'the disable constant disables public caching' );
public_cache_helper_test_assert( public_cache_helper_test_effect_count( 'apply_filters' ) === $filter_calls_before_disable, 'the disable constant bypasses TTL filtering' );

$existing_generation = free_library_get_public_cache_version();
public_cache_helper_test_assert( 'generation-initial' === $existing_generation, 'an existing cache generation is returned unchanged' );
public_cache_helper_test_assert( 0 === public_cache_helper_test_effect_count( 'add_option' ), 'an existing generation is not reseeded' );

unset( $GLOBALS['public_cache_test_options']['free_library_public_cache_version'] );
$seeded_generation = free_library_get_public_cache_version();
$add_option_effect = public_cache_helper_test_last_effect( 'add_option' );
public_cache_helper_test_assert( is_string( $seeded_generation ) && '' !== $seeded_generation, 'a missing generation retains its existing cold-seed behavior' );
public_cache_helper_test_assert( array( 'free_library_public_cache_version', $seeded_generation, '', false ) === $add_option_effect[1], 'cold seeding uses the existing option name and non-autoload arguments' );
$GLOBALS['public_cache_test_options']['free_library_public_cache_version'] = 'generation-initial';

$nested_object = (object) array(
	'nonce'  => 'object-nonce',
	'second' => 2,
	'first'  => 1,
);
$request_input = array(
	'z'        => $nested_object,
	'b'        => array(
		'y'          => 2,
		'rest_nonce' => 'nested-rest-nonce',
		'x'          => 1,
		'_locale'    => 'fr_FR',
	),
	'_locale'  => 'de_DE',
	'_wpnonce' => 'request-nonce',
	'nonce'    => 'request-nonce',
	'a'        => 'kept',
);
$request       = new WP_REST_Request( $request_input );
$normalized    = free_library_normalize_public_cache_part( $request );
$expected      = array(
	'a' => 'kept',
	'b' => array(
		'x' => 1,
		'y' => 2,
	),
	'z' => array(
		'first'  => 1,
		'second' => 2,
	),
);
public_cache_helper_test_assert( $expected === $normalized, 'request, nested arrays, and objects normalize recursively with sorted keys and nonces removed' );
public_cache_helper_test_assert( $request_input === $request->params, 'normalization preserves the original request array' );
public_cache_helper_test_assert( 'object-nonce' === $nested_object->nonce, 'normalization preserves the original nested object' );
public_cache_helper_test_assert( 1 === public_cache_helper_test_effect_count( 'request_get_params' ), 'normalization reads request parameters once' );

$GLOBALS['public_cache_test_controls']['locale'] = 'en_GB';
$GLOBALS['public_cache_test_controls']['home']   = 'https://library.example/catalogue';
$parts_one                                       = array(
	'z'       => array(
		'y'     => 2,
		'x'     => 1,
		'nonce' => 'nonce-one',
	),
	'a'       => 'kept',
	'_locale' => 'fr_FR',
);
$parts_two                                       = array(
	'_locale' => 'de_DE',
	'a'       => 'kept',
	'z'       => array(
		'nonce' => 'nonce-two',
		'x'     => 1,
		'y'     => 2,
	),
);
$key_one = free_library_public_cache_key( 'Public Catalogue', $parts_one );
$key_two = free_library_public_cache_key( 'Public Catalogue', $parts_two );
public_cache_helper_test_assert( $key_one === $key_two, 'cache keys are deterministic across key ordering and nonce values' );
public_cache_helper_test_assert( 'nonce-one' === $parts_one['z']['nonce'], 'cache-key normalization preserves supplied input arrays' );
public_cache_helper_test_assert( free_library_public_cache_key( 'public_collection', $parts_one ) !== $key_one, 'cache namespace changes produce different keys' );
$GLOBALS['public_cache_test_controls']['locale'] = 'fr_FR';
public_cache_helper_test_assert( free_library_public_cache_key( 'Public Catalogue', $parts_one ) !== $key_one, 'locale changes produce different keys' );
$GLOBALS['public_cache_test_controls']['locale'] = 'en_GB';
$GLOBALS['public_cache_test_controls']['home']   = 'https://other.example/catalogue';
public_cache_helper_test_assert( free_library_public_cache_key( 'Public Catalogue', $parts_one ) !== $key_one, 'home URL changes produce different keys' );
$GLOBALS['public_cache_test_controls']['home']                             = 'https://library.example/catalogue';
$GLOBALS['public_cache_test_options']['free_library_public_cache_version'] = 'generation-next';
public_cache_helper_test_assert( free_library_public_cache_key( 'Public Catalogue', $parts_one ) !== $key_one, 'generation changes produce different keys' );
$GLOBALS['public_cache_test_options']['free_library_public_cache_version'] = 'generation-initial';

$GLOBALS['public_cache_test_object_cache'] = array(
	'free_library_public' => array(
		'cached-null' => null,
		0             => 'integer-zero-key',
	),
);
$get_calls_before_miss                     = public_cache_helper_test_effect_count( 'wp_cache_get' );
public_cache_helper_test_assert( false === free_library_public_cache_get( 'missing-key' ), 'an object-cache miss returns false' );
$get_effect = public_cache_helper_test_last_effect( 'wp_cache_get' );
public_cache_helper_test_assert( array( 'missing-key', 'free_library_public', false ) === $get_effect[1], 'cache reads use the exact fixed group and non-forced mode' );
public_cache_helper_test_assert( public_cache_helper_test_effect_count( 'wp_cache_get' ) === $get_calls_before_miss + 1, 'a nonempty cache read makes one object-cache call' );
public_cache_helper_test_assert( null === free_library_public_cache_get( 'cached-null' ), 'a cached null is distinguished from a miss' );
public_cache_helper_test_assert( 'integer-zero-key' === free_library_public_cache_get( 0 ), 'integer cache keys remain accepted and zero is not treated as empty' );
$get_calls_before_empty = public_cache_helper_test_effect_count( 'wp_cache_get' );
public_cache_helper_test_assert( false === free_library_public_cache_get( '' ), 'an empty cache key returns false' );
public_cache_helper_test_assert( public_cache_helper_test_effect_count( 'wp_cache_get' ) === $get_calls_before_empty, 'an empty cache key makes no object-cache call' );

$GLOBALS['public_cache_test_controls']['ttl_filter'] = 37;
public_cache_helper_test_assert( free_library_public_cache_set( 'stored-key', 'stored-value' ), 'a nonempty cache key is stored' );
$set_effect = public_cache_helper_test_last_effect( 'wp_cache_set' );
public_cache_helper_test_assert( array( 'stored-key', 'stored-value', 'free_library_public', 37 ) === $set_effect[1], 'cache writes use the exact fixed group and filtered TTL' );
$integer_set_calls_before = public_cache_helper_test_effect_count( 'wp_cache_set' );
public_cache_helper_test_assert( free_library_public_cache_set( 0, 'integer-zero-value' ), 'integer cache keys remain accepted for writes' );
$set_effect = public_cache_helper_test_last_effect( 'wp_cache_set' );
public_cache_helper_test_assert( array( 0, 'integer-zero-value', 'free_library_public', 37 ) === $set_effect[1], 'integer cache keys are forwarded unchanged' );
$integer_set_calls_after = public_cache_helper_test_effect_count( 'wp_cache_set' );
public_cache_helper_test_assert( $integer_set_calls_before + 1 === $integer_set_calls_after, 'an integer cache key makes one object-cache write' );
$set_calls_before_empty = public_cache_helper_test_effect_count( 'wp_cache_set' );
public_cache_helper_test_assert( ! free_library_public_cache_set( '', 'ignored-value' ), 'an empty cache key is not stored' );
public_cache_helper_test_assert( public_cache_helper_test_effect_count( 'wp_cache_set' ) === $set_calls_before_empty, 'an empty cache key makes no object-cache write' );

public_cache_helper_test_assert( ! free_library_public_items_cache_params_are_safe( array( 'share_token' => 'private-token' ) ), 'private item share tokens are not cacheable' );
public_cache_helper_test_assert( ! free_library_public_items_cache_params_are_safe( array( 'collection_share_token' => 'private-token' ) ), 'private collection share tokens are not cacheable' );
public_cache_helper_test_assert( ! free_library_public_items_cache_params_are_safe( array( 'context' => 'EDIT' ) ), 'edit-context item requests are not cacheable' );
public_cache_helper_test_assert( ! free_library_public_items_cache_params_are_safe( array( 'status' => 'draft' ) ), 'non-published item requests are not cacheable' );
public_cache_helper_test_assert(
	free_library_public_items_cache_params_are_safe(
		array(
			'context' => 'view',
			'status'  => 'publish',
		)
	),
	'published public-view item requests are cacheable'
);
public_cache_helper_test_assert( free_library_public_items_cache_params_are_safe( array() ), 'an empty public item request remains cacheable' );

public_cache_helper_test_assert( ! class_exists( 'Free_Library_LMS_Adapter', false ), 'the LMS adapter is absent before testing unowned results' );
public_cache_helper_test_assert( ! free_library_lms_public_cache_result_is_current( null ), 'a malformed non-array result is rejected' );
public_cache_helper_test_assert( ! free_library_lms_public_cache_result_is_current( array( '_lms_authority' => 'malformed' ) ), 'a malformed authority value is rejected' );
public_cache_helper_test_assert(
	! free_library_lms_public_cache_result_is_current(
		array(
			'_lms_authority' => array(
				'schema_version' => 2,
				'cacheable'      => true,
			),
		)
	),
	'an unknown LMS cache schema is rejected'
);
public_cache_helper_test_assert( ! free_library_lms_public_cache_result_is_current( array( '_lms_authority' => array( 'schema_version' => 1 ) ) ), 'an envelope without explicit cacheability is rejected' );
$unowned_result = array(
	'_lms_authority' => array(
		'schema_version'       => 1,
		'cacheable'            => true,
		'has_owned_candidates' => false,
	),
);
public_cache_helper_test_assert( free_library_lms_public_cache_result_is_current( $unowned_result ), 'a valid unowned result is current without an LMS signature' );
public_cache_helper_test_assert( ! class_exists( 'Free_Library_LMS_Adapter', false ), 'unowned results do not discover the optional LMS adapter' );

if ( ! class_exists( 'Free_Library_LMS_Adapter', false ) ) {
	/**
	 * Test-only LMS adapter double for cache-signature checks.
	 */
	class Free_Library_LMS_Adapter /* phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound -- The fixture needs both named WordPress request and LMS protocol doubles. */ {
		/**
		 * Number of signature requests made by the cache helper.
		 *
		 * @var int
		 */
		public static $cache_signature_calls = 0;

		/**
		 * Return the controlled LMS cache signature.
		 *
		 * @return string Current LMS cache signature.
		 */
		public static function cache_signature() {
			++self::$cache_signature_calls;
			return $GLOBALS['public_cache_test_controls']['lms_signature'];
		}
	}
}

$GLOBALS['public_cache_test_controls']['lms_signature'] = 'signature-current';
$owned_result = array(
	'_lms_authority' => array(
		'schema_version'       => 1,
		'cacheable'            => true,
		'has_owned_candidates' => true,
		'cache_signature'      => 'signature-current',
	),
);
public_cache_helper_test_assert( free_library_lms_public_cache_result_is_current( $owned_result ), 'an owned result with the current LMS signature is accepted' );
public_cache_helper_test_assert( 1 === Free_Library_LMS_Adapter::$cache_signature_calls, 'the current owned result performs one signature check' );
$owned_result['_lms_authority']['cache_signature'] = 'signature-stale';
public_cache_helper_test_assert( ! free_library_lms_public_cache_result_is_current( $owned_result ), 'an owned result with a stale LMS signature is rejected' );
public_cache_helper_test_assert( 2 === Free_Library_LMS_Adapter::$cache_signature_calls, 'the stale owned result performs one signature check' );

// Site Health must tell an operator when the object cache cannot outlive the
// request, because then every anonymous catalogue read is uncached.
$GLOBALS['public_cache_test_ext_object_cache'] = false;
/**
 * Return the controlled persistent-cache state.
 *
 * @return bool Whether an external object cache is in use.
 */
function wp_using_ext_object_cache() {
	return $GLOBALS['public_cache_test_ext_object_cache'];
}
/**
 * Return the text unchanged in this fixture.
 *
 * @param string $text   Text.
 * @param string $domain Text domain.
 * @return string Text.
 */
function __( $text, $domain = null ) {
	unset( $domain );
	return $text;
}
/**
 * Return the text unchanged in this fixture.
 *
 * @param string $text   Text.
 * @param string $domain Text domain.
 * @return string Text.
 */
function esc_html__( $text, $domain = null ) {
	unset( $domain );
	return $text;
}
$site_health_tests = free_library_public_cache_site_health_tests( array( 'direct' => array() ) );
public_cache_helper_test_assert( isset( $site_health_tests['direct']['free_library_public_cache'] ) && 'free_library_public_cache_site_health_test' === $site_health_tests['direct']['free_library_public_cache']['test'], 'Site Health must register the public-cache test.' );
$inert_cache = free_library_public_cache_site_health_test();
public_cache_helper_test_assert( 'recommended' === $inert_cache['status'], 'Without a persistent object cache the test must recommend one.' );
$GLOBALS['public_cache_test_ext_object_cache'] = true;
$persistent_cache = free_library_public_cache_site_health_test();
public_cache_helper_test_assert( 'good' === $persistent_cache['status'], 'With a persistent object cache the test must pass.' );

echo "Public-cache helper regression passed.\n";
