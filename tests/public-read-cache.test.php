<?php
/**
 * Regression for the anonymous catalogue read cache and its content generation.
 *
 * @package FreeLibrary
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . DIRECTORY_SEPARATOR );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );

$GLOBALS['read_cache_options']   = array();
$GLOBALS['read_cache_store']     = array();
$GLOBALS['read_cache_ttls']      = array();
$GLOBALS['read_cache_actions']   = array();
$GLOBALS['read_cache_logged_in'] = false;
$GLOBALS['read_cache_lms']       = 'gateway:1:ready:ok';
$GLOBALS['wpdb']                 = (object) array( 'prefix' => 'wp_' );

/**
 * Stop the run with a failure message.
 *
 * @param bool   $condition Expectation.
 * @param string $message   Failure message.
 * @return void
 */
function read_cache_assert( bool $condition, string $message ): void {
	if ( $condition ) {
		return;
	}
	fwrite( STDERR, "Public read cache regression failed: {$message}\n" );
	exit( 1 );
}

/**
 * Pass filters through.
 *
 * @param string $hook  Hook.
 * @param mixed  $value Value.
 * @return mixed
 */
function apply_filters( $hook, $value ) {
	unset( $hook );
	return $value;
}

/**
 * Record scheduled actions.
 *
 * @param string $hook     Hook.
 * @param mixed  $callback Callback.
 * @return void
 */
function add_action( $hook, $callback ) {
	$GLOBALS['read_cache_actions'][] = array( $hook, $callback );
}

/**
 * Report an anonymous front-end request unless the scenario signs in.
 *
 * @return bool
 */
function is_admin() {
	return false;
}

/**
 * Report whether the scenario is signed in.
 *
 * @return bool
 */
function is_user_logged_in() {
	return $GLOBALS['read_cache_logged_in'];
}

/**
 * Keep key characters.
 *
 * @param mixed $value Key.
 * @return string
 */
function sanitize_key( $value ) {
	return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) );
}

/**
 * Fixed locale.
 *
 * @return string
 */
function determine_locale() {
	return $GLOBALS['read_cache_locale'] ?? 'en_US';
}

/**
 * Fixed locale.
 *
 * @return string
 */
function get_locale() {
	return 'en_US';
}

/**
 * Fixed home address.
 *
 * @param string $path Path.
 * @return string
 */
function home_url( $path = '' ) {
	return ( $GLOBALS['read_cache_home'] ?? 'https://library.invalid' ) . $path;
}

/**
 * JSON encode.
 *
 * @param mixed $value Value.
 * @return string|false
 */
function wp_json_encode( $value ) {
	return json_encode( $value );
}

/**
 * Read a scenario option.
 *
 * @param string $name    Name.
 * @param mixed  $default Default.
 * @return mixed
 */
function get_option( $name, $default = false ) {
	return $GLOBALS['read_cache_options'][ $name ] ?? $default;
}

/**
 * Add a scenario option.
 *
 * @param string $name  Name.
 * @param mixed  $value Value.
 * @return bool
 */
function add_option( $name, $value ) {
	$GLOBALS['read_cache_options'][ $name ] = $value;
	return true;
}

/**
 * Update a scenario option.
 *
 * @param string $name  Name.
 * @param mixed  $value Value.
 * @return bool
 */
function update_option( $name, $value ) {
	$GLOBALS['read_cache_options'][ $name ] = $value;
	return true;
}

/**
 * Read the scenario object cache.
 *
 * @param string $key   Key.
 * @param string $group Group.
 * @param bool   $force Ignored.
 * @param mixed  $found Found flag.
 * @return mixed
 */
function wp_cache_get( $key, $group = '', $force = false, &$found = null ) {
	unset( $force );
	$id    = $group . ':' . $key;
	$found = array_key_exists( $id, $GLOBALS['read_cache_store'] );
	return $found ? $GLOBALS['read_cache_store'][ $id ] : false;
}

/**
 * Write the scenario object cache.
 *
 * @param string $key        Key.
 * @param mixed  $value      Value.
 * @param string $group      Group.
 * @param int    $expiration Lifetime.
 * @return bool
 */
function wp_cache_set( $key, $value, $group = '', $expiration = 0 ) {
	$GLOBALS['read_cache_store'][ $group . ':' . $key ] = $value;
	$GLOBALS['read_cache_ttls'][ $group . ':' . $key ]  = $expiration;
	return true;
}

/** Stand in for the LMS readiness signature. */
final class Free_Library_LMS_Adapter {
	/**
	 * Return the scenario signature.
	 *
	 * @return string
	 */
	public static function cache_signature() {
		return $GLOBALS['read_cache_lms'];
	}
}

/** Request double for the key normaliser's instanceof test. */
final class WP_REST_Request {
	/**
	 * Return no parameters.
	 *
	 * @return array<string,mixed>
	 */
	public function get_params() {
		return array();
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-catalogue-seed-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/free-library-public-cache.php';

/**
 * Minimal transaction-aware database double for the write-watch child process.
 */
final class Read_Cache_Watch_DB {
	/**
	 * Table prefix used by the catalogue helpers.
	 *
	 * @var string
	 */
	public string $prefix = 'wp_';

	/**
	 * Current database diagnostic.
	 *
	 * @var string
	 */
	public string $last_error = '';

	/**
	 * Whether the fixture transaction is open.
	 *
	 * @var bool
	 */
	public bool $transaction_active = false;

	/**
	 * Report and set error suppression.
	 *
	 * @param bool $value Requested suppression.
	 * @return bool Previous suppression.
	 */
	public function suppress_errors( $value = true ): bool {
		unset( $value );
		return false;
	}

	/**
	 * Answer the savepoint probe and ignore ordinary statements.
	 *
	 * @param string $sql Statement.
	 * @return int|bool Statement result.
	 */
	public function query( $sql ) {
		if ( 0 === strpos( $sql, 'SAVEPOINT ' ) ) {
			return true;
		}
		if ( 0 === strpos( $sql, 'RELEASE SAVEPOINT ' ) ) {
			if ( ! $this->transaction_active ) {
				$this->last_error = 'SAVEPOINT does not exist';
				return false;
			}
			return true;
		}
		return 0;
	}

	/**
	 * Return the savepoint diagnostic row.
	 *
	 * @param string $sql    Statement.
	 * @param mixed  $output Result shape.
	 * @return array<string,mixed>|null Diagnostic row.
	 */
	public function get_row( $sql, $output = null ) {
		unset( $output );
		return 'SHOW ERRORS LIMIT 1' === $sql ? array( 'Code' => 1305 ) : null;
	}
}

if ( isset( $argv[1] ) && 'watch' === $argv[1] ) {
	$before = free_library_get_public_cache_version();
	free_library_public_content_write_watch( (string) base64_decode( (string) ( $argv[2] ?? '' ), true ) );
	fwrite( STDOUT, free_library_get_public_cache_version() === $before ? 'same' : 'moved' );
	exit( 0 );
}

if ( isset( $argv[1] ) && 'watch-sequence' === $argv[1] ) {
	require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-transaction-state.php';
	$GLOBALS['wpdb'] = new Read_Cache_Watch_DB();
	$sequence = json_decode( (string) base64_decode( (string) ( $argv[2] ?? '' ), true ), true );
	$moved    = array();
	foreach ( is_array( $sequence ) ? $sequence : array() as $step ) {
		$statement = is_array( $step ) ? (string) ( $step['sql'] ?? '' ) : (string) $step;
		if ( is_array( $step ) && ! empty( $step['clear_last_error'] ) ) {
			$GLOBALS['wpdb']->last_error = '';
		}
		$before    = free_library_get_public_cache_version();
		free_library_public_content_write_watch( $statement );
		if ( is_array( $step ) && array_key_exists( 'last_error', $step ) && isset( $GLOBALS['wpdb'] ) && is_object( $GLOBALS['wpdb'] ) ) {
			$GLOBALS['wpdb']->last_error = (string) $step['last_error'];
		}
		if ( is_array( $step ) && array_key_exists( 'transaction', $step ) && isset( $GLOBALS['wpdb'] ) && is_object( $GLOBALS['wpdb'] ) ) {
			$GLOBALS['wpdb']->transaction_active = (bool) $step['transaction'];
		}
		$moved[] = free_library_get_public_cache_version() === $before ? '0' : '1';
	}
	$initial = free_library_get_public_cache_version();
	foreach ( $GLOBALS['read_cache_actions'] as $action ) {
		if ( 'shutdown' === $action[0] && is_callable( $action[1] ) ) {
			call_user_func( $action[1] );
		}
	}
	fwrite(
		STDOUT,
		(string) json_encode(
			array(
				'moved'       => implode( '', $moved ),
				'actions'     => count( $GLOBALS['read_cache_actions'] ),
				'final_moved' => free_library_get_public_cache_version() !== $initial,
			)
		)
	);
	exit( 0 );
}

/**
 * Build a signed display URL that expires at the given time.
 *
 * @param int $exp Expiry.
 * @return string
 */
function read_cache_signed_url( int $exp ): string {
	$claims = rtrim( strtr( base64_encode( (string) json_encode( array( 'exp' => $exp ) ) ), '+/', '-_' ), '=' );
	return 'https://library.invalid/wp-json/free-library/v1/downloads/version/1?media_cap=' . $claims . '.sig';
}

$version = free_library_get_public_cache_version();
read_cache_assert( '' !== $version, 'a generation exists from the start' );

// A write to a catalogue table advances the generation once, and again at shutdown.
$statements = array(
	'SELECT * FROM wp_free_library_items',
	'UPDATE wp_free_library_reading_progress SET position = 3',
	'INSERT INTO wp_free_library_reading_annotations (a) VALUES (1)',
	'DELETE FROM wp_free_library_comments WHERE id = 1',
	'UPDATE wp_options SET option_value = 1',
	'UPDATE wp_free_library_items_extra SET a = 1',
);
foreach ( $statements as $statement ) {
	read_cache_assert( $statement === free_library_public_content_write_watch( $statement ), 'the statement is returned unchanged' );
}
read_cache_assert( free_library_get_public_cache_version() === $version, 'reads, reading progress, annotations, comments and unrelated tables leave the generation alone' );
read_cache_assert( array() === $GLOBALS['read_cache_actions'], 'no shutdown advance is scheduled without a content write' );

free_library_public_content_write_watch( 'INSERT INTO `wp_free_library_terms` (name) VALUES (\'x\')' );
$after_first = free_library_get_public_cache_version();
read_cache_assert( $after_first !== $version, 'a term insert advances the generation' );
read_cache_assert( 1 === count( $GLOBALS['read_cache_actions'] ) && 'shutdown' === $GLOBALS['read_cache_actions'][0][0], 'a shutdown advance is scheduled once' );
free_library_public_content_write_watch( 'UPDATE wp_free_library_items SET title = \'x\' WHERE id = 3' );
read_cache_assert( free_library_get_public_cache_version() === $after_first, 'later writes in the same request do not advance it again' );

// A write inside an open transaction advances only once it commits, and a
// rolled-back write leaves the generation alone (the 1.7.181 rehearsal follow-up).
$run_sequence = static function ( array $sequence ): array {
	$outcome = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' watch-sequence ' . escapeshellarg( base64_encode( (string) json_encode( $sequence ) ) ) );
	return (array) json_decode( $outcome, true );
};
$committed = $run_sequence( array( 'START TRANSACTION', "UPDATE wp_free_library_items SET title = 'x'", 'COMMIT AND NO CHAIN NO RELEASE' ) );
read_cache_assert( '000' === $committed['moved'] && 1 === $committed['actions'] && true === $committed['final_moved'], 'a write inside a transaction advances only after its commit, and the shutdown advance covers it' );
$rolled_back = $run_sequence( array( 'START TRANSACTION', "UPDATE wp_free_library_items SET title = 'x'", 'ROLLBACK AND NO CHAIN NO RELEASE' ) );
read_cache_assert( '000' === $rolled_back['moved'] && 1 === $rolled_back['actions'] && false === $rolled_back['final_moved'], 'a rolled-back write leaves the generation alone' );
$next_statement = $run_sequence( array( 'START TRANSACTION', "UPDATE wp_free_library_items SET title = 'x'", 'COMMIT AND NO CHAIN NO RELEASE', 'SELECT 1' ) );
read_cache_assert( '0001' === $next_statement['moved'], 'a committed write advances before the next statement' );
$direct_write = $run_sequence( array( "UPDATE wp_free_library_items SET title = 'x'" ) );
read_cache_assert( '1' === $direct_write['moved'], 'a write outside a transaction still advances at once' );

// A START that the driver rejected must not strand the depth counter: the
// following autocommit write still advances the generation.
$failed_start = $run_sequence(
	array(
		array(
			'sql'        => 'START TRANSACTION',
			'last_error' => 'synthetic start failure',
		),
		"UPDATE wp_free_library_items SET title = 'x'",
	)
);
read_cache_assert( '01' === $failed_start['moved'], 'a failed START is undone before the next write' );

// A caller that clears the error afterwards must not strand the depth counter
// either: the shutdown probe proves the session is idle and advances then.
$cleared_failed_start = $run_sequence(
	array(
		array(
			'sql'         => 'START TRANSACTION',
			'last_error'  => 'synthetic start failure',
			'transaction' => false,
		),
		array(
			'sql'              => "UPDATE wp_free_library_items SET title = 'x'",
			'clear_last_error' => true,
			'transaction'      => false,
		),
	)
);
read_cache_assert( '00' === $cleared_failed_start['moved'] && true === $cleared_failed_start['final_moved'], 'a failed START whose error was cleared is reset from the idle session at shutdown' );

// Every content table moves it, whatever the statement shape (one process per statement: the once-per-request latch).
$shapes = array(
	'UPDATE wp_free_library_items SET a = 1',
	'REPLACE INTO wp_free_library_collections (a) VALUES (1)',
	'DELETE FROM wp_free_library_collection_relationships WHERE a = 1',
	'TRUNCATE TABLE wp_free_library_item_localizations',
	'UPDATE `wp_iarf_content_languages` SET enabled = 0',
	'DELETE a FROM wp_free_library_authors a JOIN wp_options o ON 1=1',
	'INSERT IGNORE INTO wp_free_library_item_versions (a) VALUES (1)',
	"  \n update wp_free_library_version_tocs set a = 1",
);
foreach ( $shapes as $shape ) {
	$outcome = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' watch ' . escapeshellarg( base64_encode( $shape ) ) );
	read_cache_assert( 'moved' === $outcome, "this statement advances the generation: {$shape}" );
}
foreach ( array( 'UPDATE wp_free_library_reading_progress SET a = 1', 'SELECT 1 FROM wp_free_library_items', 'UPDATE wp_options SET a = 1' ) as $shape ) {
	$outcome = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' watch ' . escapeshellarg( base64_encode( $shape ) ) );
	read_cache_assert( 'same' === $outcome, "this statement leaves the generation alone: {$shape}" );
}

// Cached reads: round trip, language and generation keys, signed payload expiry, signed-in bypass.
$key = free_library_public_read_cache_key( 'rest_facets_v2', array( 'lang' => 'en' ) );
read_cache_assert( null === free_library_public_read_cache_get( $key ), 'a cold key misses' );
read_cache_assert( true === free_library_public_read_cache_put( $key, array( 'type' => array() ) ), 'an unsigned payload is stored' );
read_cache_assert( array( 'type' => array() ) === free_library_public_read_cache_get( $key ), 'it reads back' );
read_cache_assert( 3600 === $GLOBALS['read_cache_ttls'][ 'free_library_public:' . $key ], 'an unsigned payload keeps the full lifetime' );
read_cache_assert( $key !== free_library_public_read_cache_key( 'rest_facets_v2', array( 'lang' => 'de' ) ), 'another language is another key' );
read_cache_assert( $key !== free_library_public_read_cache_key( 'rest_facets_v1', array( 'lang' => 'en' ) ), 'the raised facets key version never shares an older entry' );
read_cache_assert( $key !== free_library_public_read_cache_key( 'rest_highlights_v1', array( 'lang' => 'en' ) ), 'another read is another key' );
$GLOBALS['read_cache_lms'] = 'gateway:1:unready:down';
read_cache_assert( $key !== free_library_public_read_cache_key( 'rest_facets_v2', array( 'lang' => 'en' ) ), 'an LMS readiness change opens a new key' );
$GLOBALS['read_cache_lms'] = 'gateway:1:ready:ok';
read_cache_assert( $key === free_library_public_read_cache_key( 'rest_facets_v2', array( 'lang' => 'en' ) ), 'the same state gives the same key' );
free_library_bump_public_cache_version();
read_cache_assert( $key !== free_library_public_read_cache_key( 'rest_facets_v2', array( 'lang' => 'en' ) ), 'a new generation opens a new key' );

$browser_params  = array( 'is_recommendation' => '0', 'lang' => 'en', '_locale' => 'user' );
$preload_params  = array( 'lang' => 'en', 'is_recommendation' => 0 );
read_cache_assert(
	free_library_public_read_cache_key( 'rest_facets_v2', array( 'params' => free_library_public_read_cache_params( $browser_params ) ) ) === free_library_public_read_cache_key( 'rest_facets_v2', array( 'params' => free_library_public_read_cache_params( $preload_params ) ) ),
	'the browser read and the page preload share one facets key'
);
// The route's schema hands the flag to the controller as a boolean (LIB-R-302).
read_cache_assert(
	free_library_public_read_cache_params( $browser_params ) === free_library_public_read_cache_params( array( 'is_recommendation' => false, 'lang' => 'en' ) )
		&& free_library_public_read_cache_params( array( 'is_recommendation' => '1', 'lang' => 'en' ) ) === free_library_public_read_cache_params( array( 'is_recommendation' => true, 'lang' => 'en' ) ),
	'a flag the route schema made boolean keys as the browser sends it'
);
read_cache_assert(
	array( 'lang' => 'en' ) === free_library_public_read_cache_params( array( 'lang' => 'en', '_locale' => 'user', '_wpnonce' => 'x' ) ),
	'transport-only parameters do not reach the key'
);
read_cache_assert(
	free_library_public_read_cache_params( $browser_params ) !== free_library_public_read_cache_params( array( 'is_recommendation' => '1', 'lang' => 'en' ) ),
	'a different filter value is a different key'
);
// The page preload runs in the visitor's interface language and the browser's read in the site's:
// they must still share an entry, while the content language keeps its own.
$interface_key                = free_library_public_read_cache_key( 'rest_facets_v2', array( 'lang' => 'en' ) );
$GLOBALS['read_cache_locale'] = 'de_DE_formal';
$GLOBALS['read_cache_home']   = 'https://library.invalid/de';
read_cache_assert( $interface_key === free_library_public_read_cache_key( 'rest_facets_v2', array( 'lang' => 'en' ) ), 'the interface locale and home address do not change a read key' );
read_cache_assert( $interface_key !== free_library_public_read_cache_key( 'rest_facets_v2', array( 'lang' => 'de' ) ), 'the content language still changes it' );
unset( $GLOBALS['read_cache_locale'], $GLOBALS['read_cache_home'] );
$signed_key = free_library_public_read_cache_key( 'rest_highlights_v1', array( 'lang' => 'en' ) );
read_cache_assert( true === free_library_public_read_cache_put( $signed_key, array( 'items' => array( array( 'source_url' => read_cache_signed_url( time() + 300 ) ) ) ) ), 'a payload with a fresh token is stored' );
$lifetime = $GLOBALS['read_cache_ttls'][ 'free_library_public:' . $signed_key ];
read_cache_assert( $lifetime <= 180 && $lifetime >= 170, 'it is kept only while its links will still have two minutes left' );
$thin_key = free_library_public_read_cache_key( 'rest_highlights_v1', array( 'lang' => 'ja' ) );
read_cache_assert( false === free_library_public_read_cache_put( $thin_key, array( 'items' => array( array( 'source_url' => read_cache_signed_url( time() + 150 ) ) ) ) ), 'a token with under two minutes after the margin is not stored' );
$short_key = free_library_public_read_cache_key( 'rest_highlights_v1', array( 'lang' => 'fr' ) );
read_cache_assert( false === free_library_public_read_cache_put( $short_key, array( 'items' => array( array( 'source_url' => read_cache_signed_url( time() + 60 ) ) ) ) ), 'a token about to expire is not stored' );
read_cache_assert( null === free_library_public_read_cache_get( $short_key ), 'nothing was kept' );
$bad_key = free_library_public_read_cache_key( 'rest_highlights_v1', array( 'lang' => 'ja' ) );
read_cache_assert( false === free_library_public_read_cache_put( $bad_key, array( 'items' => array( array( 'source_url' => 'https://library.invalid/x?media_cap=garbage' ) ) ) ), 'a malformed token is not stored' );

$GLOBALS['read_cache_store'][ 'free_library_public:' . $key ] = array(
	'expires_at' => time() - 1,
	'payload'    => array( 'stale' => true ),
);
read_cache_assert( null === free_library_public_read_cache_get( $key ), 'an expired entry is a miss' );

free_library_public_read_cache_put( $key, array( 'type' => array() ) );
$GLOBALS['read_cache_logged_in'] = true;
read_cache_assert( null === free_library_public_read_cache_get( $key ), 'a signed-in request never reads the cache' );
read_cache_assert( false === free_library_public_read_cache_put( $key, array( 'x' => 1 ) ), 'a signed-in request never writes it' );

fwrite( STDOUT, "Public read cache regression passed.\n" );
