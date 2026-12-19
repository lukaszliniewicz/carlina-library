<?php
/**
 * Isolated anonymous collection-preview REST boundary regression fixture.
 *
 * @package Free_Library
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

$GLOBALS['collection_preview_read_current_user']         = 0;
$GLOBALS['collection_preview_read_catalogue_visibility'] = 'public';
$GLOBALS['collection_preview_read_requests']             = array();
$GLOBALS['collection_preview_read_queue']                = array();
$GLOBALS['collection_preview_read_option_calls']         = 0;
$GLOBALS['collection_preview_read_user_calls']           = 0;
$GLOBALS['collection_preview_read_cache_enabled']        = false;
$GLOBALS['collection_preview_read_cache_store']          = array();

if ( ! function_exists( 'free_library_public_cache_enabled' ) ) {
	function free_library_public_cache_enabled(): bool {
		return ! empty( $GLOBALS['collection_preview_read_cache_enabled'] );
	}
}
if ( ! function_exists( 'free_library_public_read_cache_key' ) ) {
	function free_library_public_read_cache_key( string $namespace, array $parts = array() ): string {
		return $namespace . ':' . md5( json_encode( $parts ) );
	}
}
if ( ! function_exists( 'free_library_public_read_cache_get' ) ) {
	function free_library_public_read_cache_get( string $key ) {
		return $GLOBALS['collection_preview_read_cache_store'][ $key ] ?? null;
	}
}
if ( ! function_exists( 'free_library_public_read_cache_put' ) ) {
	function free_library_public_read_cache_put( string $key, $payload ): bool {
		$GLOBALS['collection_preview_read_cache_store'][ $key ] = $payload;
		return true;
	}
}

/** Synthetic WordPress error result for the isolated fixture. */
final class Collection_Preview_Read_Test_Error {
	/**
	 * Capture a synthetic error code.
	 *
	 * @param string $code Error code.
	 */
	public function __construct( public string $code = 'error' ) {}
}

/** Minimal REST response double with configurable status and payload. */
final class WP_REST_Response {
	/**
	 * Capture the response payload and status.
	 *
	 * @param mixed $data Response payload.
	 * @param int   $status HTTP status.
	 */
	public function __construct( private mixed $data, private int $status = 200 ) {}
	/** Return the configured response payload. */
	public function get_data(): mixed {
		return $this->data; }
	/** Return the configured HTTP status. */
	public function get_status(): int {
		return $this->status; }
}

/** Minimal REST request double exposing the dispatched route and arguments. */
final class WP_REST_Request {
	/**
	 * Captured query parameters.
	 *
	 * @var array<string,mixed>
	 */
	public array $query_params = array();
	/**
	 * Captured request headers.
	 *
	 * @var array<string,string>
	 */
	public array $headers = array();
	/**
	 * Capture the request method and route.
	 *
	 * @param string $method Request method.
	 * @param string $route REST route.
	 */
	public function __construct( private string $method = 'GET', private string $route = '' ) {}
	/** Return the configured request method. */
	public function get_method(): string {
		return $this->method; }
	/** Return the configured REST route. */
	public function get_route(): string {
		return $this->route; }
	/**
	 * Capture query parameters for later assertions.
	 *
	 * @param array<string,mixed> $params Query parameters.
	 */
	public function set_query_params( array $params ): void {
		$this->query_params = $params; }
	/**
	 * Read a captured header using its normalized name.
	 *
	 * @param string $name Header name.
	 * @return string
	 */
	public function get_header( string $name ): string {
		return $this->headers[ strtolower( $name ) ] ?? ''; }
}

/**
 * Recognize the isolated fixture's error double.
 *
 * @param mixed $value Candidate result.
 * @return bool
 */
function is_wp_error( mixed $value ): bool {
	return $value instanceof Collection_Preview_Read_Test_Error;
}

/** Return the fixture principal while counting authority checks. */
function get_current_user_id(): int {
	++$GLOBALS['collection_preview_read_user_calls'];
	return (int) $GLOBALS['collection_preview_read_current_user'];
}

/**
 * Return the catalogue option while counting configuration reads.
 *
 * @param string $name Option name.
 * @param mixed  $default Fallback value.
 * @return mixed
 */
function get_option( string $name, mixed $default = false ): mixed {
	++$GLOBALS['collection_preview_read_option_calls'];
	return 'free_library_catalogue_visibility' === $name ? $GLOBALS['collection_preview_read_catalogue_visibility'] : $default;
}

/**
 * Record a dispatch and consume the next synthetic response or callback.
 *
 * @param WP_REST_Request $request Dispatched request.
 * @return mixed
 * @throws RuntimeException When an unexpected REST request is dispatched.
 */
function rest_do_request( WP_REST_Request $request ): mixed {
	$GLOBALS['collection_preview_read_requests'][] = $request;
	if ( empty( $GLOBALS['collection_preview_read_queue'] ) ) {
		throw new RuntimeException( 'unexpected REST request' );
	}
	$next = array_shift( $GLOBALS['collection_preview_read_queue'] );
	return is_callable( $next ) ? $next( $request ) : $next;
}

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-collection-preview-read-service.php';

/**
 * Stop the fixture with a diagnostic when an assertion fails.
 *
 * @param bool   $condition Expected condition.
 * @param string $message Failure description.
 */
function collection_preview_read_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

/**
 * Compare values strictly with a diagnostic representation of both.
 *
 * @param mixed  $expected Expected value.
 * @param mixed  $actual Actual value.
 * @param string $message Failure description.
 */
function collection_preview_read_same( mixed $expected, mixed $actual, string $message ): void {
	collection_preview_read_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

/**
 * Reset the principal, queued responses and read counters.
 *
 * @param array<int,mixed> $queue Responses and callbacks to consume.
 */
function collection_preview_read_reset( array $queue = array() ): void {
	$GLOBALS['collection_preview_read_current_user']         = 0;
	$GLOBALS['collection_preview_read_catalogue_visibility'] = 'public';
	$GLOBALS['collection_preview_read_requests']             = array();
	$GLOBALS['collection_preview_read_queue']                = $queue;
	$GLOBALS['collection_preview_read_option_calls']         = 0;
	$GLOBALS['collection_preview_read_user_calls']           = 0;
}

/**
 * Build a collection response with optional malformed-field overrides.
 *
 * @param array<int,mixed>    $items Collection members.
 * @param array<string,mixed> $overrides Field overrides.
 * @param int                 $status HTTP status.
 * @return WP_REST_Response
 */
function collection_preview_read_collection( array $items, array $overrides = array(), int $status = 200 ): WP_REST_Response {
	return new WP_REST_Response(
		array_merge(
			array(
				'id'            => 7,
				'title'         => 'Collection title',
				'description'   => '<p>Description</p>',
				'permalink'     => 'https://example.test/collection/seven/',
				'visibility'    => 'public',
				'display_mode'  => 'items',
				'items'         => $items,
				'sharing_token' => 'must-not-leak',
			),
			$overrides
		),
		$status
	);
}

/**
 * Build an item containing public fields and deliberate private-field sentinels.
 *
 * @param int    $id Item identity.
 * @param string $title Item title.
 * @return array<string,mixed>
 */
function collection_preview_read_item( int $id, string $title = 'Item' ): array {
	return array(
		'id'            => $id,
		'title'         => $title,
		'permalink'     => 'https://example.test/item/' . $id . '/',
		'sharing_token' => 'must-not-leak',
		'description'   => 'must-not-leak',
	);
}

$class      = 'Free_Library_Collection_Preview_Read_Service';
$reflection = new ReflectionClass( $class );
collection_preview_read_assert( $reflection->isFinal(), 'read service is final' );
collection_preview_read_same( null, $reflection->getConstructor(), 'read service has no constructor' );

collection_preview_read_reset( array( collection_preview_read_collection( array( 1 ) ) ) );
$GLOBALS['collection_preview_read_current_user'] = 17;
collection_preview_read_same(
	null,
	$class::read(
		7,
		array(
			'limit'    => null,
			'item_ids' => null,
		)
	),
	'signed-in principals are declined'
);
collection_preview_read_same( 0, count( $GLOBALS['collection_preview_read_requests'] ), 'signed-in request makes no REST call' );

collection_preview_read_reset( array( collection_preview_read_collection( array( 1 ) ) ) );
$GLOBALS['collection_preview_read_catalogue_visibility'] = 'private';
collection_preview_read_same(
	null,
	$class::read(
		7,
		array(
			'limit'    => null,
			'item_ids' => null,
		)
	),
	'private catalogue is declined'
);
collection_preview_read_same( 0, count( $GLOBALS['collection_preview_read_requests'] ), 'private catalogue makes no REST call' );
collection_preview_read_same(
	null,
	$class::read(
		0,
		array(
			'limit'    => null,
			'item_ids' => null,
		)
	),
	'non-positive collection IDs are declined'
);

collection_preview_read_reset( array( collection_preview_read_collection( array( 1 ), array( 'visibility' => 'private' ) ) ) );
collection_preview_read_same(
	null,
	$class::read(
		7,
		array(
			'limit'    => null,
			'item_ids' => null,
		)
	),
	'protected collection is declined'
);
collection_preview_read_same( 1, count( $GLOBALS['collection_preview_read_requests'] ), 'protected collection stops before item read' );
collection_preview_read_reset( array( collection_preview_read_collection( array( 1 ), array( 'display_mode' => 'subcollections' ) ) ) );
collection_preview_read_same(
	null,
	$class::read(
		7,
		array(
			'limit'    => null,
			'item_ids' => null,
		)
	),
	'subcollection mode is declined'
);
collection_preview_read_same( 1, count( $GLOBALS['collection_preview_read_requests'] ), 'subcollection mode stops before item read' );

collection_preview_read_reset( array( collection_preview_read_collection( array( 1 ), array( 'id' => 8 ) ) ) );
collection_preview_read_same(
	null,
	$class::read(
		7,
		array(
			'limit'    => null,
			'item_ids' => null,
		)
	),
	'mismatched collection IDs are declined'
);
collection_preview_read_same( 1, count( $GLOBALS['collection_preview_read_requests'] ), 'mismatched collection ID makes no item request' );

foreach ( array(
	array( 'title' => 'missing id' ),
	array( 'id' => 0 ),
	array( 'id' => 'not-an-id' ),
) as $malformed_member ) {
	collection_preview_read_reset( array( collection_preview_read_collection( array( $malformed_member ) ) ) );
	collection_preview_read_same(
		null,
		$class::read(
			7,
			array(
				'limit'    => null,
				'item_ids' => null,
			)
		),
		'malformed collection members are declined'
	);
	collection_preview_read_same( 1, count( $GLOBALS['collection_preview_read_requests'] ), 'malformed collection members make no item request' );
}

foreach ( array(
	new Collection_Preview_Read_Test_Error( 'rest_error' ),
	new WP_REST_Response( array(), 500 ),
	new WP_REST_Response( array( 'id' => 7 ), 201 ),
) as $failure ) {
	collection_preview_read_reset( array( $failure ) );
	collection_preview_read_same(
		null,
		$class::read(
			7,
			array(
				'limit'    => null,
				'item_ids' => null,
			)
		),
		'REST failures return neutral null'
	);
}
collection_preview_read_reset(
	array(
		static function (): never {
			throw new RuntimeException( 'synthetic REST failure' );
		},
	)
);
collection_preview_read_same(
	null,
	$class::read(
		7,
		array(
			'limit'    => null,
			'item_ids' => null,
		)
	),
	'throwing REST calls return neutral null'
);

$selection = array(
	'limit'    => 2,
	'item_ids' => array( 3, 5, 99 ),
);
collection_preview_read_reset(
	array(
		collection_preview_read_collection(
			array(
				5,
				array(
					'id'    => 2,
					'title' => 'Ignored summary',
				),
				5,
				3,
				1,
			)
		),
		new WP_REST_Response( array( collection_preview_read_item( 99 ), collection_preview_read_item( 3 ), collection_preview_read_item( 5 ) ), 200 ),
	)
);
$selected = $class::read( 7, $selection );
collection_preview_read_same(
	array(
		'title'       => 'Collection title',
		'description' => '<p>Description</p>',
		'permalink'   => 'https://example.test/collection/seven/',
		'items'       => array(
			array(
				'id'        => 5,
				'title'     => 'Item',
				'permalink' => 'https://example.test/item/5/',
			),
			array(
				'id'        => 3,
				'title'     => 'Item',
				'permalink' => 'https://example.test/item/3/',
			),
		),
	),
	$selected,
	'selection preserves membership order and intersects before limit'
);
collection_preview_read_same( '/free-library/v1/collections/7', $GLOBALS['collection_preview_read_requests'][0]->get_route(), 'collection route is canonical' );
collection_preview_read_same( '/free-library/v1/items', $GLOBALS['collection_preview_read_requests'][1]->get_route(), 'item route is canonical' );
collection_preview_read_same(
	array(
		'include'       => '5,3',
		'per_page'      => 100,
		'hierarchy'     => 'omit',
		'collection_id' => 7,
	),
	$GLOBALS['collection_preview_read_requests'][1]->query_params,
	'item query parameters are exact'
);
collection_preview_read_same( array(), $GLOBALS['collection_preview_read_requests'][0]->headers, 'collection request carries no credentials' );
collection_preview_read_same( array(), $GLOBALS['collection_preview_read_requests'][1]->headers, 'item request carries no credentials' );

collection_preview_read_reset( array( collection_preview_read_collection( array( 1 ) ) ) );
collection_preview_read_same(
	array(
		'title'       => 'Collection title',
		'description' => '<p>Description</p>',
		'permalink'   => 'https://example.test/collection/seven/',
		'items'       => array(),
	),
	$class::read(
		7,
		array(
			'limit'    => null,
			'item_ids' => array( 99 ),
		)
	),
	'empty selected IDs return a minimal collection without item request'
);
collection_preview_read_same( 1, count( $GLOBALS['collection_preview_read_requests'] ), 'empty selected IDs make no item request' );

$item_failures = array(
	new Collection_Preview_Read_Test_Error( 'item_rest_error' ),
	new WP_REST_Response( array(), 500 ),
	new WP_REST_Response( 'not-an-array', 200 ),
	new WP_REST_Response(
		array(
			array(
				'id'    => 1,
				'title' => 'missing permalink',
			),
		),
		200
	),
	static function (): never {
		throw new RuntimeException( 'synthetic item REST failure' ); },
);
foreach ( $item_failures as $item_failure ) {
	collection_preview_read_reset(
		array(
			collection_preview_read_collection( array( 1 ) ),
			$item_failure,
		)
	);
	collection_preview_read_same(
		null,
		$class::read(
			7,
			array(
				'limit'    => 1,
				'item_ids' => null,
			)
		),
		'malformed or failed item responses return neutral null'
	);
	collection_preview_read_same( 2, count( $GLOBALS['collection_preview_read_requests'] ), 'item response failure occurs on the item request' );
}

$large_membership = range( 1, 101 );
collection_preview_read_reset( array( collection_preview_read_collection( $large_membership ) ) );
collection_preview_read_same(
	null,
	$class::read(
		7,
		array(
			'limit'    => null,
			'item_ids' => null,
		)
	),
	'unbounded large membership remains neutral'
);
collection_preview_read_same( 1, count( $GLOBALS['collection_preview_read_requests'] ), 'unbounded large membership makes no item request' );

collection_preview_read_reset(
	array(
		collection_preview_read_collection( $large_membership ),
		new WP_REST_Response( array( collection_preview_read_item( 101 ) ), 200 ),
	)
);
collection_preview_read_same(
	array(
		'id'        => 101,
		'title'     => 'Item',
		'permalink' => 'https://example.test/item/101/',
	),
	$class::read(
		7,
		array(
			'limit'    => null,
			'item_ids' => array( 101 ),
		)
	)['items'][0],
	'bounded subset of large membership is allowed'
);
collection_preview_read_same( 2, count( $GLOBALS['collection_preview_read_requests'] ), 'bounded subset makes one item request' );

collection_preview_read_reset(
	array(
		collection_preview_read_collection( array( 1, 2 ) ),
		new WP_REST_Response( array( collection_preview_read_item( 2 ), collection_preview_read_item( 99 ) ), 200 ),
	)
);
$omitted = $class::read(
	7,
	array(
		'limit'    => null,
		'item_ids' => array( 1, 2 ),
	)
);
collection_preview_read_same( array( 2 ), array_column( $omitted['items'], 'id' ), 'omitted requested rows stay omitted without refill' );
collection_preview_read_same( array( 2 ), array_column( $omitted['items'], 'id' ), 'unrequested rows are ignored' );

collection_preview_read_reset(
	array(
		collection_preview_read_collection( array( 1 ) ),
		new WP_REST_Response( array( collection_preview_read_item( 1 ) ), 200 ),
	)
);
$minimal = $class::read(
	7,
	array(
		'limit'    => 1,
		'item_ids' => null,
	)
);
collection_preview_read_same( array( 'title', 'description', 'permalink', 'items' ), array_keys( $minimal ), 'collection output has only minimal fields' );
collection_preview_read_same( array( 'id', 'title', 'permalink' ), array_keys( $minimal['items'][0] ), 'item output has only minimal fields' );

collection_preview_read_reset(
	array(
		static function (): WP_REST_Response {
			$GLOBALS['collection_preview_read_current_user'] = 17;
			return collection_preview_read_collection( array( 1 ) );
		},
	)
);
collection_preview_read_same(
	null,
	$class::read(
		7,
		array(
			'limit'    => null,
			'item_ids' => null,
		)
	),
	'principal mutation after collection read suppresses output'
);

collection_preview_read_reset(
	array(
		collection_preview_read_collection( array( 1 ) ),
		static function (): WP_REST_Response {
			$GLOBALS['collection_preview_read_current_user'] = 17;
			return new WP_REST_Response( array( collection_preview_read_item( 1 ) ), 200 );
		},
	)
);
collection_preview_read_same(
	null,
	$class::read(
		7,
		array(
			'limit'    => 1,
			'item_ids' => null,
		)
	),
	'principal mutation after item read suppresses output'
);

$GLOBALS['collection_preview_read_cache_enabled'] = true;
$GLOBALS['collection_preview_read_cache_store']   = array();
collection_preview_read_reset(
	array(
		collection_preview_read_collection( array( 1 ) ),
		new WP_REST_Response( array( collection_preview_read_item( 1 ) ), 200 ),
	)
);
$first_cached_preview = $class::read( 7, array( 'limit' => 1, 'item_ids' => null ) );
$cached_preview_reads = count( $GLOBALS['collection_preview_read_requests'] );
$GLOBALS['collection_preview_read_requests'] = array();
collection_preview_read_same( 2, $cached_preview_reads, 'uncached preview makes its collection and item requests' );
collection_preview_read_same( $first_cached_preview, $class::read( 7, array( 'limit' => 1, 'item_ids' => null ) ), 'cached preview returns the same projection' );
collection_preview_read_same( 0, count( $GLOBALS['collection_preview_read_requests'] ), 'cached preview makes no REST request' );
collection_preview_read_same( 1, count( $GLOBALS['collection_preview_read_cache_store'] ), 'preview projection is stored once under its cache key' );
$GLOBALS['collection_preview_read_cache_enabled'] = false;

fwrite( STDOUT, "Collection preview read service regression passed.\n" );
