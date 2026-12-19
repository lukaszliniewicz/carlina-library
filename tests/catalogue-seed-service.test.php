<?php

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

$GLOBALS['catalogue_seed_current_user']         = 0;
$GLOBALS['catalogue_seed_catalogue_visibility'] = 'public';
$GLOBALS['catalogue_seed_requests']             = array();
$GLOBALS['catalogue_seed_queue']                = array();

final class Catalogue_Seed_Test_Error {
	public function __construct( public string $code = 'error' ) {}
}

class WP_REST_Response {
	private mixed $data;
	private int $status;
	private array $headers;
	public function __construct( mixed $data = null, int $status = 200, array $headers = array() ) {
		$this->data    = $data;
		$this->status  = $status;
		$this->headers = $headers;
	}
	public function get_data(): mixed {
		return $this->data;
	}
	public function get_status(): int {
		return $this->status;
	}
	public function get_headers(): mixed {
		return $this->headers;
	}
}

// WordPress allows response subclasses with untyped getter overrides.
final class Catalogue_Seed_Malformed_Headers_Response extends WP_REST_Response {
	public function get_headers(): string {
		return 'invalid-header-container';
	}
}

final class WP_REST_Request {
	public array $query_params = array();
	public function __construct( private string $method = 'GET', private string $route = '' ) {}
	public function get_method(): string {
		return $this->method;
	}
	public function get_route(): string {
		return $this->route;
	}
	public function set_query_params( array $params ): void {
		$this->query_params = $params;
	}
}

function is_wp_error( mixed $value ): bool {
	return $value instanceof Catalogue_Seed_Test_Error;
}

function get_current_user_id(): int {
	return (int) $GLOBALS['catalogue_seed_current_user'];
}

function get_option( string $name, mixed $default = false ): mixed {
	return 'free_library_catalogue_visibility' === $name ? $GLOBALS['catalogue_seed_catalogue_visibility'] : $default;
}

function rest_do_request( WP_REST_Request $request ): mixed {
	$GLOBALS['catalogue_seed_requests'][] = $request;
	if ( empty( $GLOBALS['catalogue_seed_queue'] ) ) {
		throw new RuntimeException( 'unexpected REST request' );
	}
	$next = array_shift( $GLOBALS['catalogue_seed_queue'] );
	return is_callable( $next ) ? $next( $request ) : $next;
}

/**
 * Hold the cached-only latch the way the public cache does, and record its use.
 *
 * @param bool|null $set New state, or null to read it.
 * @return bool Current state.
 */
function free_library_public_read_cache_only( $set = null ): bool {
	if ( is_bool( $set ) ) {
		$GLOBALS['catalogue_seed_cache_only']          = $set;
		$GLOBALS['catalogue_seed_cache_only_history'][] = $set;
	}
	return $GLOBALS['catalogue_seed_cache_only'] ?? false;
}

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-catalogue-seed-service.php';

function catalogue_seed_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function catalogue_seed_same( mixed $expected, mixed $actual, string $message ): void {
	catalogue_seed_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

function catalogue_seed_reset( array $queue = array() ): void {
	$GLOBALS['catalogue_seed_current_user']         = 0;
	$GLOBALS['catalogue_seed_catalogue_visibility'] = 'public';
	$GLOBALS['catalogue_seed_requests']             = array();
	$GLOBALS['catalogue_seed_queue']                = $queue;
}

function catalogue_seed_items_response( array $items, array $headers = array() ): WP_REST_Response {
	return new WP_REST_Response(
		$items,
		200,
		$headers + array(
			'X-WP-Total'      => 25,
			'X-WP-TotalPages' => 3,
		)
	);
}

function catalogue_seed_cap_token( int $exp ): string {
	$payload = rtrim( strtr( base64_encode( json_encode( array( 'exp' => $exp ) ) ), '+/', '-_' ), '=' );
	return $payload . '.testsig';
}

function catalogue_seed_cover( string $id, ?int $exp = null ): string {
	$url = 'https://library.invalid/media/cover/' . $id;
	return null === $exp ? $url : $url . '?media_cap=' . catalogue_seed_cap_token( $exp );
}

// Preloads: the facets and highlights the cache holds, asked for under the cached-only latch.
catalogue_seed_reset(
	array(
		new WP_REST_Response( array( 'type' => array( array( 'value' => 'book', 'count' => 2 ) ), 'content_category' => array(), 'language' => array() ), 200 ),
		new WP_REST_Response( array( 'settings' => array( 'enabled' => true ), 'items' => array( array( 'id' => 3, 'cover' => catalogue_seed_cover( '3' ) ) ) ), 200 ),
	)
);
$GLOBALS['catalogue_seed_cache_only_history'] = array();
$preloads                                     = Free_Library_Catalogue_Seed_Service::read_preloads( 'de' );
catalogue_seed_same( array( 'facets', 'highlights' ), array_keys( $preloads ), 'a warm cache preloads both reads' );
catalogue_seed_same( '/free-library/v1/items/facets', $GLOBALS['catalogue_seed_requests'][0]->get_route(), 'facets are read from their own route' );
catalogue_seed_same( 'de', $GLOBALS['catalogue_seed_requests'][0]->query_params['lang'] ?? null, 'the facets are asked for in the seed language' );
catalogue_seed_same( 0, $GLOBALS['catalogue_seed_requests'][0]->query_params['is_recommendation'] ?? null, 'the facets are the catalogue ones' );
catalogue_seed_same( '/free-library/v1/highlights', $GLOBALS['catalogue_seed_requests'][1]->get_route(), 'highlights are read from their own route' );
catalogue_seed_same( array( true, false, true, false ), $GLOBALS['catalogue_seed_cache_only_history'], 'each preload runs under the cached-only latch and releases it' );
catalogue_seed_assert( $preloads['highlights']['fresh_until'] > time() && $preloads['highlights']['fresh_until'] <= time() + 3600, 'highlights carry their own freshness bound' );

catalogue_seed_reset( array( new WP_REST_Response( array( 'code' => 'free_library_cache_cold' ), 404 ), new WP_REST_Response( array(), 404 ) ) );
catalogue_seed_same( array(), Free_Library_Catalogue_Seed_Service::read_preloads( '' ), 'a cold cache preloads nothing' );
catalogue_seed_assert( ! array_key_exists( 'lang', $GLOBALS['catalogue_seed_requests'][0]->query_params ), 'no language is sent when localization is off' );

catalogue_seed_reset( array( static function (): never { throw new RuntimeException( 'dispatcher failure' ); }, new WP_REST_Response( array( 'settings' => array(), 'items' => array() ), 200 ) ) );
$GLOBALS['catalogue_seed_cache_only_history'] = array();
$partial                                      = Free_Library_Catalogue_Seed_Service::read_preloads( 'en' );
catalogue_seed_same( array( 'highlights' ), array_keys( $partial ), 'a failing read leaves out only itself' );
catalogue_seed_same( array( true, false, true, false ), $GLOBALS['catalogue_seed_cache_only_history'], 'the latch is released after a failure' );

catalogue_seed_reset( array( new WP_REST_Response( array(), 200 ) ) );
$GLOBALS['catalogue_seed_current_user'] = 5;
catalogue_seed_same( array(), Free_Library_Catalogue_Seed_Service::read_preloads( 'en' ), 'a signed-in principal is preloaded nothing' );
catalogue_seed_same( array(), $GLOBALS['catalogue_seed_requests'], 'and no read is made for it' );

// Warming: a cold read is computed, then must answer under the latch, as the page render will ask.
$cold_answer = new WP_REST_Response( array( 'code' => 'free_library_cache_cold' ), 404 );
$facets_data = array( 'type' => array(), 'content_category' => array(), 'language' => array() );
catalogue_seed_reset(
	array(
		$cold_answer,
		new WP_REST_Response( $facets_data, 200 ),
		new WP_REST_Response( $facets_data, 200 ),
		new WP_REST_Response( array( 'settings' => array(), 'items' => array() ), 200 ),
		$cold_answer,
	)
);
$GLOBALS['catalogue_seed_cache_only_history'] = array();
$warmed                                       = Free_Library_Catalogue_Seed_Service::warm_preloads( array( 'pl' ) );
catalogue_seed_same(
	array(
		array( 'lang' => 'pl', 'read' => 'facets', 'ready' => true ),
		array( 'lang' => 'pl', 'read' => 'highlights', 'ready' => false ),
	),
	$warmed,
	'a computed read counts as warm only when the cache then answers it'
);
catalogue_seed_same( 5, count( $GLOBALS['catalogue_seed_requests'] ), 'a cold read is computed once and a warm one is not recomputed' );
catalogue_seed_same( array( 'is_recommendation' => 0, 'lang' => 'pl' ), $GLOBALS['catalogue_seed_requests'][1]->query_params, 'the warm read is the very read the page preloads' );
catalogue_seed_same( array( true, false, true, false, true, false, true, false ), $GLOBALS['catalogue_seed_cache_only_history'], 'only the cache checks hold the latch; the computing read runs without it' );
catalogue_seed_same( array( 'en', 'pl' ), Free_Library_Catalogue_Seed_Service::seed_languages(), 'every offered language is warmed when localization is on' );

catalogue_seed_reset( array() );
$GLOBALS['catalogue_seed_current_user'] = 5;
catalogue_seed_same( array(), Free_Library_Catalogue_Seed_Service::warm_preloads( array( 'en' ) ), 'a signed-in caller warms nothing' );
catalogue_seed_reset( array() );
$GLOBALS['catalogue_seed_catalogue_visibility'] = 'members';
catalogue_seed_same( array(), Free_Library_Catalogue_Seed_Service::warm_preloads( array( 'en' ) ), 'a catalogue that is not public is not warmed' );
catalogue_seed_same( array(), $GLOBALS['catalogue_seed_requests'], 'and no read is made for either' );

$class = 'Free_Library_Catalogue_Seed_Service';

// Anonymous public catalogue returns the exact anonymous page payload.
catalogue_seed_reset( array( catalogue_seed_items_response( array( array( 'id' => 1 ), array( 'id' => 2 ) ) ) ) );
$seed = $class::read( 1, 'en' );
catalogue_seed_same( array( 'seed_version', 'items', 'total', 'pages', 'page', 'lang', 'fresh_until' ), array_keys( $seed ), 'seed envelope has only the documented keys' );
catalogue_seed_same( 2, $seed['seed_version'], 'seed carries a version marker' );
catalogue_seed_same( array( array( 'id' => 1 ), array( 'id' => 2 ) ), $seed['items'], 'seed items pass through untouched' );
catalogue_seed_same( 25, $seed['total'], 'seed total comes from the response header' );
catalogue_seed_same( 3, $seed['pages'], 'seed page count comes from the response header' );
catalogue_seed_same( 1, $seed['page'], 'seed echoes the requested page' );
catalogue_seed_same( 'en', $seed['lang'], 'seed echoes the requested language' );
catalogue_seed_same( 1, count( $GLOBALS['catalogue_seed_requests'] ), 'seed makes exactly one REST call' );
catalogue_seed_same( '/free-library/v1/items', $GLOBALS['catalogue_seed_requests'][0]->get_route(), 'seed route is canonical' );
catalogue_seed_same(
	array(
		'page'              => 1,
		'per_page'          => 10,
		'hierarchy'         => 'omit',
		'orderby'           => 'date_created',
		'order'             => 'desc',
		'is_recommendation' => 0,
		'lang'              => 'en',
	),
	$GLOBALS['catalogue_seed_requests'][0]->query_params,
	'seed query parameters are exact and carry no credentials'
);

// A prefixed listing's seed asks for each item's equivalents, like its client reads.
catalogue_seed_reset( array( catalogue_seed_items_response( array( array( 'id' => 1 ) ) ) ) );
$class::read( 1, 'pl', true );
catalogue_seed_same( 1, $GLOBALS['catalogue_seed_requests'][0]->query_params['equivalents'] ?? null, 'prefixed seed asks for equivalents' );
catalogue_seed_same( 'pl', $GLOBALS['catalogue_seed_requests'][0]->query_params['lang'] ?? null, 'prefixed seed reads its language' );
catalogue_seed_reset( array( catalogue_seed_items_response( array( array( 'id' => 1 ) ) ) ) );
$class::read( 1, '', true );
catalogue_seed_assert( ! array_key_exists( 'equivalents', $GLOBALS['catalogue_seed_requests'][0]->query_params ), 'equivalents are never asked for without a language' );

// Paged seeds keep their page; missing headers degrade to counts.
catalogue_seed_reset( array( new WP_REST_Response( array( array( 'id' => 9 ) ), 200, array() ) ) );
$paged = $class::read( 3, '' );
catalogue_seed_same( 3, $paged['page'], 'paged seed echoes its page' );
catalogue_seed_same( 1, $paged['total'], 'missing total header falls back to the payload count' );
catalogue_seed_same( 1, $paged['pages'], 'missing pages header falls back to a single page' );
catalogue_seed_same( '', $paged['lang'], 'empty language is preserved for localization-off installs' );
catalogue_seed_same(
	array(
		'page'              => 3,
		'per_page'          => 10,
		'hierarchy'         => 'omit',
		'orderby'           => 'date_created',
		'order'             => 'desc',
		'is_recommendation' => 0,
	),
	$GLOBALS['catalogue_seed_requests'][0]->query_params,
	'empty language sends no lang parameter'
);

// A pluggable response's malformed header container keeps the finite count defaults.
catalogue_seed_reset( array( new Catalogue_Seed_Malformed_Headers_Response( array( array( 'id' => 9 ) ) ) ) );
$malformed_headers = $class::read( 1, '' );
catalogue_seed_same( 1, $malformed_headers['total'], 'malformed headers use the actual payload count' );
catalogue_seed_same( 1, $malformed_headers['pages'], 'malformed headers use the single-page default' );
catalogue_seed_same( array( array( 'id' => 9 ) ), $malformed_headers['items'], 'header fallback preserves the admitted payload' );

// Non-string language input retains the existing neutral language fallback.
catalogue_seed_reset( array( catalogue_seed_items_response( array() ) ) );
$raw_language = $class::read( 2, array( 'invalid' ) );
catalogue_seed_same( '', $raw_language['lang'], 'non-string language becomes the neutral empty language' );
catalogue_seed_assert( ! array_key_exists( 'lang', $GLOBALS['catalogue_seed_requests'][0]->query_params ), 'neutral language never enters the REST query' );

// Non-positive pages are coerced to page one.
catalogue_seed_reset( array( catalogue_seed_items_response( array() ) ) );
catalogue_seed_same( 1, $class::read( 0, '' )['page'], 'page zero becomes page one' );
catalogue_seed_same( 1, $GLOBALS['catalogue_seed_requests'][0]->query_params['page'], 'coerced page reaches the query' );

// Signed-in principals and private catalogues are declined without a REST call.
catalogue_seed_reset( array( catalogue_seed_items_response( array( array( 'id' => 1 ) ) ) ) );
$GLOBALS['catalogue_seed_current_user'] = 17;
catalogue_seed_same( null, $class::read( 1, 'en' ), 'signed-in principals are declined' );
catalogue_seed_same( 0, count( $GLOBALS['catalogue_seed_requests'] ), 'signed-in request makes no REST call' );

catalogue_seed_reset( array( catalogue_seed_items_response( array( array( 'id' => 1 ) ) ) ) );
$GLOBALS['catalogue_seed_catalogue_visibility'] = 'members_only';
catalogue_seed_same( null, $class::read( 1, 'en' ), 'non-public catalogue is declined' );
catalogue_seed_same( 0, count( $GLOBALS['catalogue_seed_requests'] ), 'non-public catalogue makes no REST call' );

// REST failures stay neutral.
foreach ( array(
	new Catalogue_Seed_Test_Error( 'rest_error' ),
	new stdClass(),
	new WP_REST_Response( array(), 500, array() ),
	new WP_REST_Response( 'not-an-array', 200, array() ),
	new WP_REST_Response( array( array( 'id' => 1 ) ), 201, array() ),
	static function (): never {
		throw new RuntimeException( 'synthetic REST failure' );
	},
) as $failure ) {
	catalogue_seed_reset( array( $failure ) );
	catalogue_seed_same( null, $class::read( 1, 'en' ), 'failed REST reads return neutral null' );
}

// A principal change during the request suppresses the payload.
catalogue_seed_reset(
	array(
		static function (): WP_REST_Response {
			$GLOBALS['catalogue_seed_current_user'] = 17;
			return catalogue_seed_items_response( array( array( 'id' => 1 ) ) );
		},
	)
);
catalogue_seed_same( null, $class::read( 1, 'en' ), 'principal mutation after the read suppresses output' );

// Capability-free payloads stay fresh for the unsigned TTL.
$before = time();
catalogue_seed_reset(
	array(
		catalogue_seed_items_response(
			array(
				array(
					'id'            => 1,
					'thumbnail_url' => catalogue_seed_cover( 'a' ),
				),
			)
		),
	)
);
$unsigned = $class::read( 1, 'en' );
catalogue_seed_assert( is_int( $unsigned['fresh_until'] ), 'unsigned seed carries an integer freshness bound' );
catalogue_seed_assert( $unsigned['fresh_until'] >= $before + 3500 && $unsigned['fresh_until'] <= time() + 3600, 'unsigned seed stays fresh for one hour' );

// Signed display URLs bound freshness to the earliest token expiry.
$expiry = time() + 300;
catalogue_seed_reset(
	array(
		catalogue_seed_items_response(
			array(
				array(
					'id'            => 1,
					'thumbnail_url' => catalogue_seed_cover( 'a', $expiry ),
				),
				array(
					'id'            => 2,
					'thumbnail_url' => catalogue_seed_cover( 'b', $expiry + 600 ),
				),
			)
		),
	)
);
$signed = $class::read( 1, 'en' );
catalogue_seed_same( $expiry - 30, $signed['fresh_until'], 'signed seed expires with the earliest token minus margin' );
catalogue_seed_same(
	array(
		array(
			'id'            => 1,
			'thumbnail_url' => catalogue_seed_cover( 'a', $expiry ),
		),
		array(
			'id'            => 2,
			'thumbnail_url' => catalogue_seed_cover( 'b', $expiry + 600 ),
		),
	),
	$signed['items'],
	'signed payloads are kept, freshness does the work'
);

// Signed thumbnail_image sources count the same way.
catalogue_seed_reset(
	array(
		catalogue_seed_items_response(
			array(
				array(
					'id'              => 3,
					'thumbnail_image' => array( 'src' => catalogue_seed_cover( 'c', $expiry ) ),
				),
			)
		),
	)
);
$nested = $class::read( 1, 'en' );
catalogue_seed_same( $expiry - 30, $nested['fresh_until'], 'nested signed sources bound freshness too' );

// Unparsable capability tokens are immediately stale, never guessed.
catalogue_seed_reset(
	array(
		catalogue_seed_items_response(
			array(
				array(
					'id'            => 4,
					'thumbnail_url' => 'https://library.invalid/media/cover/d?media_cap=not-a-token',
				),
			)
		),
	)
);
$opaque = $class::read( 1, 'en' );
catalogue_seed_assert( $opaque['fresh_until'] <= time(), 'unparsable signed URL is immediately stale' );

// One malformed URL must not be masked by another valid URL.
catalogue_seed_reset(
	array(
		catalogue_seed_items_response(
			array(
				array(
					'id'              => 5,
					'thumbnail_image' => array( 'src' => catalogue_seed_cover( 'valid', $expiry ) ),
					'thumbnail_url'   => 'https://library.invalid/x?media_cap=broken',
				),
			)
		),
	)
);
catalogue_seed_assert( $class::read( 1, 'en' )['fresh_until'] <= time(), 'mixed valid and malformed URLs are stale' );

// Nested downloads and every srcset candidate participate in freshness.
$asset_expiry = time() + 80;
catalogue_seed_reset(
	array(
		catalogue_seed_items_response(
			array(
				array(
					'id'            => 6,
					'thumbnail_url' => catalogue_seed_cover( 'cover', $expiry ),
					'assets'        => array( array( 'url' => catalogue_seed_cover( 'download', $asset_expiry ) ) ),
				),
			)
		),
	)
);
catalogue_seed_same( $asset_expiry - 30, $class::read( 1, 'en' )['fresh_until'], 'nested asset expiry bounds the whole seed' );
catalogue_seed_reset(
	array(
		catalogue_seed_items_response(
			array(
				array(
					'id'              => 7,
					'thumbnail_image' => array( 'srcset' => catalogue_seed_cover( 'large', $expiry ) . ' 800w, ' . catalogue_seed_cover( 'small', $asset_expiry ) . ' 300w' ),
				),
			)
		),
	)
);
catalogue_seed_same( $asset_expiry - 30, $class::read( 1, 'en' )['fresh_until'], 'all srcset candidates bound freshness' );

// The seed prints only what a catalogue card reads: no other version rows, no
// editorial provenance, no type field map, and no source locator except a YouTube id.
$full_item = array(
	'id'                => 11,
	'title'             => 'Seeded card',
	'slug'              => 'seeded-card',
	'description'       => '<p>Kept for the card.</p>',
	'item_author'       => 'A. Writer',
	'visibility'        => 'public',
	'thumbnail_url'     => catalogue_seed_cover( 'thumb', $expiry + 900 ),
	'cover_url'         => catalogue_seed_cover( 'cover', $asset_expiry ),
	'download_url'      => 'https://library.invalid/download/11',
	'source_url'        => 'https://library.invalid/source/11',
	'type_config'       => array( 'fields' => array( 'publisher' => array( 'label' => 'Publisher' ) ) ),
	'extra_data'        => array( 'bibliography_provenance' => array( 'supplied_by' => 'Someone' ) ),
	'publisher'         => 'A Press',
	'date_created'      => '2026-01-01 00:00:00',
	'capabilities'      => array(
		'read_content' => true,
		'share'        => false,
	),
	'terms'             => array(
		'type'     => array(
			array(
				'name'    => 'Book',
				'slug'    => 'book',
				'term_id' => 4,
			),
		),
		'category' => array( array( 'name' => 'History' ) ),
	),
	'authors_full'      => array(
		array(
			'id'           => 3,
			'name'         => 'A. Writer',
			'display_name' => 'Ann Writer',
			'role'         => 'author',
			'bio'          => 'A long biography.',
			'photo_url'    => 'https://library.invalid/photo/3',
		),
	),
	'versions'          => array( array( 'id' => 21, 'url' => catalogue_seed_cover( 'version', $asset_expiry ) ) ),
	'assets'            => array(
		array(
			'id'              => 21,
			'file_type'       => 'pdf',
			'source_type'     => 'google_drive',
			'source_value'    => 'drive-file-id',
			'url'             => 'https://library.invalid/download/21',
			'version_role'    => 'main',
			'is_primary'      => true,
			'readiness_status' => 'ready',
		),
		array(
			'id'           => 22,
			'file_type'    => 'mp4',
			'source_type'  => 'youtube',
			'source_value' => 'abcdefghijk',
			'version_role' => 'main',
		),
	),
	'resource_languages' => array( 'en' ),
);
catalogue_seed_reset( array( catalogue_seed_items_response( array( $full_item ) ) ) );
$carded = $class::read( 1, 'en' );
catalogue_seed_same(
	array(
		'id'                 => 11,
		'title'              => 'Seeded card',
		'slug'               => 'seeded-card',
		'description'        => '<p>Kept for the card.</p>',
		'item_author'        => 'A. Writer',
		'visibility'         => 'public',
		'thumbnail_url'      => catalogue_seed_cover( 'thumb', $expiry + 900 ),
		'capabilities'       => array(
			'read_content' => true,
			'share'        => false,
		),
		'terms'              => array(
			'type' => array(
				array(
					'name' => 'Book',
					'slug' => 'book',
				),
			),
		),
		'authors_full'       => array(
			array(
				'id'           => 3,
				'name'         => 'A. Writer',
				'display_name' => 'Ann Writer',
				'role'         => 'author',
			),
		),
		'assets'             => array(
			array(
				'id'               => 21,
				'file_type'        => 'pdf',
				'source_type'      => 'google_drive',
				'url'              => 'https://library.invalid/download/21',
				'version_role'     => 'main',
				'is_primary'       => true,
				'readiness_status' => 'ready',
			),
			array(
				'id'           => 22,
				'file_type'    => 'mp4',
				'source_type'  => 'youtube',
				'version_role' => 'main',
				'source_value' => 'abcdefghijk',
			),
		),
		'resource_languages' => array( 'en' ),
	),
	$carded['items'][0],
	'a seeded item keeps what its card reads and nothing else'
);
catalogue_seed_same( $expiry + 870, $carded['fresh_until'], 'a link that is not printed does not shorten the seed' );

// The highlight strip renders the same cards, so its preload is trimmed the same way.
catalogue_seed_reset(
	array(
		new WP_REST_Response( array( 'type' => array(), 'content_category' => array(), 'language' => array() ), 200 ),
		new WP_REST_Response(
			array(
				'settings' => array( 'enabled' => true ),
				'items'    => array( $full_item ),
			),
			200
		),
	)
);
$carded_highlights = Free_Library_Catalogue_Seed_Service::read_preloads( 'en' )['highlights'];
catalogue_seed_same( $carded['items'][0], $carded_highlights['data']['items'][0], 'a highlight keeps what its card reads' );
catalogue_seed_same( array( 'enabled' => true ), $carded_highlights['data']['settings'], 'the strip settings are kept' );
catalogue_seed_same( $expiry + 870, $carded_highlights['fresh_until'], 'highlights freshness follows the printed links' );

/**
 * Current display configuration at the shortcode boundary.
 *
 * @return array<string,string> Configured display labels.
 */
function free_library_get_languages(): array {
	return array(
		'en' => 'English',
		'pl' => 'Polski',
	);
}

/**
 * Enable catalogue text for the shortcode's locale selection cases.
 *
 * @return bool Whether localized seeding is enabled.
 */
function free_library_localization_feature_enabled(): bool {
	return true;
}

/**
 * Answer the theme's content-language control filter from the scenario.
 *
 * @param string $hook  Filter name.
 * @param mixed  $value Unfiltered value.
 * @return mixed Scenario control answer for the theme filter, otherwise the value.
 */
function apply_filters( string $hook, $value = null ) {
	return 'iarf_content_language_control' === $hook ? ( $GLOBALS['catalogue_seed_theme_control'] ?? $value ) : $value;
}

/**
 * Preserve the controlled ASCII Accept-Language header.
 *
 * @param string $value Synthetic header.
 * @return string Unslashed header.
 */
function wp_unslash( string $value ): string {
	return stripslashes( $value );
}

/**
 * Sanitize the controlled ASCII header without a WordPress bootstrap.
 *
 * @param string $value Synthetic header.
 * @return string Trimmed header.
 */
function sanitize_text_field( string $value ): string {
	return trim( $value );
}

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- This isolated boundary needs a route double beside the REST doubles.
/** Provide the unfiltered anonymous page to the real shortcode adapter. */
final class Free_Library_Router {
	/**
	 * Return the request-local router double.
	 *
	 * @return self
	 */
	public static function instance(): self {
		return new self();
	}

	/**
	 * Return the scenario's accepted prefix language.
	 *
	 * @return string|null
	 */
	public function content_language(): ?string {
		return $GLOBALS['catalogue_seed_prefix'] ?? null;
	}

	/**
	 * Return the fixed route context without a catalogue query.
	 *
	 * @return array{filtered:bool,page:int} Synthetic route context.
	 */
	public static function catalogue_request_context(): array {
		return array(
			'filtered' => false,
			'page'     => 1,
		);
	}
}
// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound

require_once dirname( __DIR__ ) . '/free-library/includes/free-library-language-normalization.php';
require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-frontend-assets.php';
require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-shortcode.php';

$shortcode   = ( new ReflectionClass( Free_Library_Shortcode::class ) )->newInstanceWithoutConstructor();
$seed_method = new ReflectionMethod( Free_Library_Shortcode::class, 'catalogue_page_seed' );
// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Retain the process-local header solely for exact restoration; it is never rendered or executed.
$previous_accept_language = $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? null;
try {
	catalogue_seed_reset( array( catalogue_seed_items_response( array( array( 'id' => 9 ) ) ) ) );
	$_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'pl-PL,en;q=0.8';

	$configured_seed = $seed_method->invoke( $shortcode );
	catalogue_seed_assert( is_array( $configured_seed ) && 'pl' === $configured_seed['lang'], 'shortcode seed uses a configured display language independently of published item languages' );
	catalogue_seed_same( 'pl', $GLOBALS['catalogue_seed_requests'][0]->query_params['lang'] ?? null, 'configured locale reaches the ordinary REST seed' );

	// A prefixed listing seeds its own language with equivalents, whatever
	// the browser prefers.
	catalogue_seed_reset( array( catalogue_seed_items_response( array( array( 'id' => 9 ) ) ) ) );
	$_SERVER['HTTP_ACCEPT_LANGUAGE']  = 'en';
	$GLOBALS['catalogue_seed_prefix'] = 'pl';
	$prefixed_seed                    = $seed_method->invoke( $shortcode );
	$GLOBALS['catalogue_seed_prefix'] = null;
	catalogue_seed_assert( is_array( $prefixed_seed ) && 'pl' === $prefixed_seed['lang'], 'prefixed listing seeds its prefix language' );
	catalogue_seed_same( 1, $GLOBALS['catalogue_seed_requests'][0]->query_params['equivalents'] ?? null, 'prefixed listing seed carries equivalents' );

	catalogue_seed_reset( array( catalogue_seed_items_response( array( array( 'id' => 9 ) ) ) ) );
	$_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'pl-PL,en;q=0.8';
	$seed_method->invoke( $shortcode );
	catalogue_seed_assert( ! array_key_exists( 'equivalents', $GLOBALS['catalogue_seed_requests'][0]->query_params ), 'a bare listing seed never asks for equivalents' );

	// No accepted language matches the registry: the registry's first language starts the catalogue.
	catalogue_seed_reset( array( catalogue_seed_items_response( array( array( 'id' => 9 ) ) ) ) );
	$_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'qaa';
	$default_seed                    = $seed_method->invoke( $shortcode );
	catalogue_seed_assert( is_array( $default_seed ) && 'en' === $default_seed['lang'], 'a content-only language outside configuration starts in the registry default' );
	catalogue_seed_same( 'en', Free_Library_Frontend_Assets::catalogue_start_language(), 'the page settings name the same start language' );

	// Where the theme owns the choice it never guesses from the browser.
	catalogue_seed_reset( array( catalogue_seed_items_response( array( array( 'id' => 9 ) ) ) ) );
	$_SERVER['HTTP_ACCEPT_LANGUAGE']         = 'pl-PL,en;q=0.8';
	$GLOBALS['catalogue_seed_theme_control'] = array( 'owner' => 'iarf-theme' );
	$theme_seed                              = $seed_method->invoke( $shortcode );
	$theme_start                             = Free_Library_Frontend_Assets::catalogue_start_language();
	$GLOBALS['catalogue_seed_theme_control'] = null;
	catalogue_seed_assert( is_array( $theme_seed ) && 'en' === $theme_seed['lang'], 'a theme-owned bare address seeds the default language, not the browser language' );
	catalogue_seed_same( 'en', $theme_start, 'a theme-owned bare address starts in the default language' );
} finally {
	if ( null === $previous_accept_language ) {
		unset( $_SERVER['HTTP_ACCEPT_LANGUAGE'] );
	} else {
		$_SERVER['HTTP_ACCEPT_LANGUAGE'] = $previous_accept_language;
	}
}

fwrite( STDOUT, "Catalogue seed service regression passed.\n" );
