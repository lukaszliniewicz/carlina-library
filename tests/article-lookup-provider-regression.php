<?php
/**
 * Synthetic OpenAlex article lookup contract regression fixture.
 *
 * @package FreeLibrary\Tests
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}

if ( ! class_exists( 'WP_Error' ) ) {
	/** Minimal error double for this standalone fixture. */
	class WP_Error {
		/**
		 * Error identifier.
		 *
		 * @var string
		 */
		public $code;

		/**
		 * Error message.
		 *
		 * @var string
		 */
		public $message;

		/**
		 * Error metadata.
		 *
		 * @var mixed
		 */
		public $data;

		/**
		 * Construct a test error.
		 *
		 * @param string $code Error identifier.
		 * @param string $message Error message.
		 * @param mixed  $data Error metadata.
		 */
		public function __construct( $code, $message, $data = null ) {
			$this->code    = $code;
			$this->message = $message;
			$this->data    = $data;
		}

		/**
		 * Return the error identifier.
		 *
		 * @return string Error identifier.
		 */
		public function get_error_code() {
			return $this->code;
		}

		/**
		 * Return the error message.
		 *
		 * @return string Error message.
		 */
		public function get_error_message() {
			return $this->message;
		}

		/**
		 * Return error metadata.
		 *
		 * @return mixed Error metadata.
		 */
		public function get_error_data() {
			return $this->data;
		}
	}
}

if ( ! class_exists( 'WP_REST_Response' ) ) {
	/** Minimal REST response double for this standalone fixture. */
	class WP_REST_Response {
		/**
		 * Response payload.
		 *
		 * @var mixed
		 */
		public $data;

		/**
		 * HTTP response status.
		 *
		 * @var int
		 */
		public $status;

		/**
		 * Construct a test REST response.
		 *
		 * @param mixed $data Response payload.
		 * @param int   $status HTTP status.
		 */
		public function __construct( $data = null, $status = 200 ) {
			$this->data   = $data;
			$this->status = $status;
		}
	}
}

if ( ! class_exists( 'Article_Lookup_Request' ) ) {
	/** Request double that returns only explicitly supplied parameters. */
	class Article_Lookup_Request {
		/**
		 * Request parameter values.
		 *
		 * @var array<string, mixed>
		 */
		private $params;

		/**
		 * Construct a test request.
		 *
		 * @param array<string, mixed> $params Request parameters.
		 */
		public function __construct( $params ) {
			$this->params = $params;
		}

		/**
		 * Return a request parameter or null when absent.
		 *
		 * @param string $key Parameter name.
		 * @return mixed Parameter value.
		 */
		public function get_param( $key ) {
			return array_key_exists( $key, $this->params ) ? $this->params[ $key ] : null;
		}
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	/**
	 * Check the fixture's WP_Error double.
	 *
	 * @param mixed $value Candidate error value.
	 * @return bool Whether the value is a fixture error.
	 */
	function is_wp_error( $value ) {
		return $value instanceof WP_Error;
	}
}

if ( ! function_exists( '__' ) ) {
	/**
	 * Return the untranslated fixture string.
	 *
	 * @param string $message Message to return.
	 * @param string $domain Translation domain.
	 * @return string Untranslated message.
	 */
	function __( $message, $domain = 'default' ) {
		return $message;
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	/**
	 * Apply the small string-cleaning behavior exercised by these tests.
	 *
	 * @param string $value Text to sanitize.
	 * @return string Sanitized text.
	 */
	function sanitize_text_field( $value ) {
		return trim( strip_tags( $value ) );
	}
}

if ( ! function_exists( 'wp_safe_remote_get' ) ) {
	/**
	 * Record a synthetic bounded request and return its configured result.
	 *
	 * @param string               $url Request URL.
	 * @param array<string, mixed> $args Request arguments.
	 * @return mixed Configured raw transport result.
	 * @throws RuntimeException When the synthetic hook is configured to throw.
	 */
	function wp_safe_remote_get( $url, $args = array() ) {
		$GLOBALS['article_lookup_http_calls'][] = array(
			'url'  => $url,
			'args' => $args,
		);
		if ( $GLOBALS['article_lookup_http_throws'] ) {
			throw new RuntimeException( 'provider transport secret' );
		}
		return $GLOBALS['article_lookup_http_result'];
	}
}

/**
 * Stop this fixture at the first failed behavior and name the missing contract.
 *
 * @param bool   $condition Whether the contract held.
 * @param string $label Stable assertion label.
 * @return void
 */
function article_lookup_assert( $condition, $label ) {
	++$GLOBALS['article_lookup_assertions'];
	if ( ! $condition ) {
		fwrite( STDERR, 'FAIL: ' . $label . "\n" );
		exit( 1 );
	}
}

/**
 * Encode a synthetic provider payload as native OpenAlex JSON.
 *
 * @param mixed $payload Provider payload.
 * @return string JSON response body.
 */
function article_lookup_json( $payload ) {
	return json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR );
}

/**
 * Create one standard WordPress raw HTTP response array.
 *
 * @param mixed $payload Provider payload.
 * @param mixed $code HTTP status code.
 * @return array<string, mixed> Raw HTTP response envelope.
 */
function article_lookup_raw_response( $payload, $code = 200 ) {
	return array(
		'response' => array( 'code' => $code ),
		'body'     => article_lookup_json( $payload ),
	);
}

/**
 * Build a valid OpenAlex work with selected field overrides.
 *
 * @param array<string, mixed> $overrides Work fields to replace.
 * @return array<string, mixed> Synthetic work object data.
 */
function article_lookup_work( $overrides = array() ) {
	return array_replace(
		array(
			'id'               => 'https://openalex.org/W1234567890',
			'title'            => 'A test article',
			'authorships'      => array(),
			'primary_location' => null,
			'biblio'           => null,
			'publication_year' => null,
			'doi'              => null,
		),
		$overrides
	);
}

/**
 * Build a valid search root with selected result and count values.
 *
 * @param mixed $results Search result list.
 * @param mixed $count Total provider result count.
 * @return array<string, mixed> Synthetic search payload.
 */
function article_lookup_search_payload( $results = array(), $count = 0 ) {
	return array(
		'results' => $results,
		'meta'    => array( 'count' => $count ),
	);
}

/**
 * Configure the synthetic transport for one controller call.
 *
 * @param mixed $result Raw transport result.
 * @param bool  $throws Whether the HTTP hook throws.
 * @return void
 */
function article_lookup_set_transport( $result, $throws = false ) {
	$GLOBALS['article_lookup_http_calls']  = array();
	$GLOBALS['article_lookup_http_result'] = $result;
	$GLOBALS['article_lookup_http_throws'] = $throws;
}

/**
 * Call the real controller with a request double.
 *
 * @param array<string, mixed> $params Request parameters.
 * @return WP_REST_Response|WP_Error Controller result.
 */
function article_lookup_call( $params ) {
	return $GLOBALS['article_lookup_controller']->search_articles( new Article_Lookup_Request( $params ) );
}

/**
 * Assert the fixed provider error and its redacted public surface.
 *
 * @param mixed  $result Controller result.
 * @param string $label Assertion label.
 * @param int    $calls Expected number of transport calls.
 * @return void
 */
function article_lookup_assert_unavailable( $result, $label, $calls = 1 ) {
	article_lookup_assert( is_wp_error( $result ), $label . '-is-error' );
	article_lookup_assert( 'article_lookup_unavailable' === $result->get_error_code(), $label . '-code' );
	article_lookup_assert( 'The article lookup could not be completed.' === $result->get_error_message(), $label . '-finite-message' );
	article_lookup_assert( array( 'status' => 502 ) === $result->get_error_data(), $label . '-status-only-data' );
	article_lookup_assert( count( $GLOBALS['article_lookup_http_calls'] ) === $calls, $label . '-bounded-call-count' );
}

/**
 * Assert a bad request and that no provider request was issued.
 *
 * @param mixed  $result Controller result.
 * @param string $message Expected localized message.
 * @param string $label Assertion label.
 * @return void
 */
function article_lookup_assert_bad_request( $result, $message, $label ) {
	article_lookup_assert( is_wp_error( $result ), $label . '-is-error' );
	article_lookup_assert( 'bad_request' === $result->get_error_code(), $label . '-code' );
	article_lookup_assert( $message === $result->get_error_message(), $label . '-message' );
	article_lookup_assert( array( 'status' => 400 ) === $result->get_error_data(), $label . '-status' );
	article_lookup_assert( array() === $GLOBALS['article_lookup_http_calls'], $label . '-no-provider-call' );
}

/**
 * Return a valid title-search response for a controller request.
 *
 * @param int   $count Provider result count.
 * @param array $results Search result list.
 * @return void
 */
function article_lookup_use_search_result( $count = 0, $results = array() ) {
	article_lookup_set_transport( article_lookup_raw_response( article_lookup_search_payload( $results, $count ) ) );
}

$GLOBALS['article_lookup_assertions']  = 0;
$GLOBALS['article_lookup_http_calls']  = array();
$GLOBALS['article_lookup_http_result'] = new WP_Error( 'unexpected_transport', 'Unexpected synthetic transport access.' );
$GLOBALS['article_lookup_http_throws'] = false;

require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-searches-controller.php';
$controller_reflection                = new ReflectionClass( 'Free_Library_REST_Searches_Controller' );
$GLOBALS['article_lookup_controller'] = $controller_reflection->newInstanceWithoutConstructor();

if ( in_array( '--emit-payload', $argv, true ) ) {
	$representative = article_lookup_work(
		array(
			'title'            => 'Literal <em>title</em>',
			'authorships'      => array(
				array(
					'raw_author_name' => '  Doe, 李  ',
					'author'          => 'unused malformed normalized value',
				),
				array(
					'raw_author_name' => '  ',
					'author'          => array( 'display_name' => '  Jane É  ' ),
				),
			),
			'primary_location' => array( 'source' => array( 'display_name' => 'Current Journal' ) ),
			'host_venue'       => array( 'display_name' => 'Legacy Host Venue' ),
			'biblio'           => array(
				'volume'     => 0,
				'issue'      => 2,
				'first_page' => '0',
				'last_page'  => '9',
			),
			'publication_year' => 0,
			'doi'              => 'https://doi.org/10.1000/current',
		)
	);
	article_lookup_set_transport( article_lookup_raw_response( article_lookup_search_payload( array( $representative ), 11 ) ) );
	$emitted = article_lookup_call(
		array(
			'query' => 'paper',
			'page'  => 1,
		)
	);
	if ( ! $emitted instanceof WP_REST_Response ) {
		fwrite( STDERR, "FAIL: emit-payload did not return a success response.\n" );
		exit( 1 );
	}
	echo json_encode( $emitted->data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR ) . "\n";
	exit( 0 );
}

// Search title values use native RFC3986 encoding exactly once.
$title_query = 'Paper + comma, quote" slash\\ and colon: & end';
article_lookup_use_search_result();
$title_response = article_lookup_call(
	array(
		'query'     => $title_query,
		'search_by' => 'title',
		'page'      => 3,
	)
);
article_lookup_assert( $title_response instanceof WP_REST_Response && 200 === $title_response->status, 'title-search-success-response' );
article_lookup_assert(
	'https://api.openalex.org/works?per-page=10&page=3&search.title=Paper%20%2B%20comma%2C%20quote%22%20slash%5C%20and%20colon%3A%20%26%20end' === $GLOBALS['article_lookup_http_calls'][0]['url'],
	'title-search-url-is-exactly-once-rfc3986-encoded'
);
article_lookup_assert( 1 === count( $GLOBALS['article_lookup_http_calls'] ), 'title-search-makes-one-bounded-request' );
article_lookup_assert(
	array(
		'timeout'             => 15,
		'redirection'         => 3,
		'reject_unsafe_urls'  => true,
		'limit_response_size' => 2 * 1024 * 1024,
		'headers'             => array( 'Accept' => 'application/json' ),
	) === $GLOBALS['article_lookup_http_calls'][0]['args'],
	'title-search-preserves-http-budgets'
);

// The author's quoted phrase preserves punctuation and escapes backslash first.
$author_query = ' Doe, Jane: "Q" \\ Team ';
article_lookup_use_search_result();
$author_response = article_lookup_call(
	array(
		'query'     => $author_query,
		'search_by' => 'author',
	)
);
article_lookup_assert( $author_response instanceof WP_REST_Response, 'author-search-success-response' );
article_lookup_assert(
	'https://api.openalex.org/works?per-page=10&page=1&filter=raw_author_name.search%3A%22Doe%2C%20Jane%3A%20%5C%22Q%5C%22%20%5C%5C%20Team%22' === $GLOBALS['article_lookup_http_calls'][0]['url'],
	'author-search-uses-one-quoted-escaped-raw-byline-filter'
);
article_lookup_assert( 1 === count( $GLOBALS['article_lookup_http_calls'] ), 'author-search-has-no-retry' );

// DOI prefix removal keeps the fixed endpoint and rawurlencodes only the suffix.
$doi_query = 'https://doi.org/10.1000/a b+c/?:x';
article_lookup_set_transport( article_lookup_raw_response( article_lookup_work(), 200 ) );
$doi_response = article_lookup_call(
	array(
		'query'     => $doi_query,
		'search_by' => 'doi',
		'page'      => 9,
	)
);
article_lookup_assert( $doi_response instanceof WP_REST_Response && 200 === $doi_response->status, 'doi-search-success-response' );
article_lookup_assert(
	'https://api.openalex.org/works/https://doi.org/10.1000%2Fa%20b%2Bc%2F%3F%3Ax' === $GLOBALS['article_lookup_http_calls'][0]['url'],
	'doi-search-preserves-fixed-path-and-encodes-suffix-once'
);
article_lookup_assert( 1 === $doi_response->data['pagination']['total_pages'] && 9 === $doi_response->data['pagination']['current_page'], 'doi-search-has-single-work-pagination' );

// Current OpenAlex fields supply an additive exact DTO without HTML rewriting.
$dto_work = article_lookup_work(
	array(
		'title'            => 'Research <b>as text</b>',
		'authorships'      => array(
			array(
				'raw_author_name' => '  Doe, 李  ',
				'author'          => 'unused malformed normalized author',
			),
			array(
				'raw_author_name' => '  ',
				'author'          => array( 'display_name' => '  Jane É  ' ),
			),
			array(
				'raw_author_name' => null,
				'author'          => null,
			),
		),
		'primary_location' => array( 'source' => array( 'display_name' => 'Current Journal' ) ),
		'host_venue'       => array( 'display_name' => 'Wrong Legacy Journal' ),
		'biblio'           => array(
			'volume'     => 0,
			'issue'      => 4,
			'first_page' => '0',
			'last_page'  => 12,
		),
		'publication_year' => 0,
		'doi'              => 'https://doi.org/10.5555/example',
	)
);
article_lookup_use_search_result( 1, array( $dto_work ) );
$dto_response = article_lookup_call( array( 'query' => 'metadata' ) );
$dto          = $dto_response->data['articles'][0];
article_lookup_assert(
	array( 'openalex_id', 'title', 'author_names', 'author', 'journal', 'volume', 'issue', 'pages', 'year', 'doi' ) === array_keys( $dto ),
	'article-row-has-the-exact-additive-shape'
);
article_lookup_assert( 'https://openalex.org/W1234567890' === $dto['openalex_id'], 'article-row-keeps-required-openalex-identifier' );
article_lookup_assert( 'Research <b>as text</b>' === $dto['title'], 'article-title-remains-literal-text' );
article_lookup_assert( array( 'Doe, 李', 'Jane É' ) === $dto['author_names'], 'article-byline-preserves-comma-unicode-and-normalized-fallback' );
article_lookup_assert( 'Doe, 李, Jane É' === $dto['author'], 'article-human-byline-joins-programmatic-names' );
article_lookup_assert( 'Current Journal' === $dto['journal'], 'article-journal-uses-current-primary-location-source' );
article_lookup_assert( array( '0', '4', '0–12', 0, '10.5555/example' ) === array( $dto['volume'], $dto['issue'], $dto['pages'], $dto['year'], $dto['doi'] ), 'article-bibliography-converts-integers-preserves-zero-and-strips-known-doi-prefix' );

// Nullable fields and an empty requested page retain derived pagination.
article_lookup_use_search_result( 55, array() );
$empty_page = article_lookup_call(
	array(
		'query' => 'missing page',
		'page'  => '6',
	)
);
article_lookup_assert( $empty_page instanceof WP_REST_Response && array() === $empty_page->data['articles'], 'empty-requested-page-is-valid-success' );
article_lookup_assert(
	array(
		'total_pages'  => 6,
		'current_page' => 6,
	) === $empty_page->data['pagination'],
	'empty-page-retains-provider-count-pagination'
);

$nullable_work = article_lookup_work(
	array(
		'title'            => null,
		'authorships'      => null,
		'primary_location' => null,
		'biblio'           => null,
		'publication_year' => null,
		'doi'              => null,
	)
);
article_lookup_use_search_result( 0, array( $nullable_work ) );
$nullable_response = article_lookup_call( array( 'query' => 'nullable' ) );
article_lookup_assert(
	array( '', array(), '', '', '', '', '', '', '' ) === array_values(
		array_intersect_key(
			$nullable_response->data['articles'][0],
			array_flip( array( 'title', 'author_names', 'author', 'journal', 'volume', 'issue', 'pages', 'year', 'doi' ) )
		)
	),
	'nullable-provider-fields-map-to-empty-values'
);

article_lookup_use_search_result( 0, array() );
$zero_text = article_lookup_call( array( 'query' => '0' ) );
article_lookup_assert( $zero_text instanceof WP_REST_Response && 1 === count( $GLOBALS['article_lookup_http_calls'] ), 'string-zero-remains-a-valid-query' );

article_lookup_use_search_result( 10010, array() );
$capped_page = article_lookup_call(
	array(
		'query' => 'many',
		'page'  => 9000,
	)
);
article_lookup_assert(
	array(
		'total_pages'  => 1000,
		'current_page' => 1000,
	) === $capped_page->data['pagination'],
	'search-page-and-total-pages-cap-at-one-thousand'
);
article_lookup_assert( false !== strpos( $GLOBALS['article_lookup_http_calls'][0]['url'], '&page=1000&' ), 'clamped-page-is-sent-to-provider' );

// Search and DOI 404 are distinct: only DOI absence is a valid empty result.
article_lookup_set_transport(
	array(
		'response' => array( 'code' => 404 ),
		'body'     => 'not found from provider',
	)
);
$doi_absent = article_lookup_call(
	array(
		'query'     => '10.1000/absent',
		'search_by' => 'doi',
	)
);
article_lookup_assert( $doi_absent instanceof WP_REST_Response && array() === $doi_absent->data['articles'], 'doi-404-is-valid-absence' );
article_lookup_assert(
	array(
		'total_pages'  => 0,
		'current_page' => 1,
	) === $doi_absent->data['pagination'],
	'doi-404-has-empty-pagination'
);
article_lookup_assert( 1 === count( $GLOBALS['article_lookup_http_calls'] ), 'doi-404-does-not-retry' );

article_lookup_set_transport(
	array(
		'response' => array( 'code' => '404' ),
		'body'     => '',
	)
);
$doi_string_absent = article_lookup_call(
	array(
		'query'     => '10.1000/absent',
		'search_by' => 'doi',
	)
);
article_lookup_assert( $doi_string_absent instanceof WP_REST_Response && array() === $doi_string_absent->data['articles'], 'string-doi-404-is-valid-absence' );

article_lookup_set_transport(
	array(
		'response' => array( 'code' => 404 ),
		'body'     => 'secret absence-like body',
	)
);
article_lookup_assert_unavailable(
	article_lookup_call(
		array(
			'query'     => 'query',
			'search_by' => 'title',
		)
	),
	'search-404-is-provider-failure'
);

// Bad query types and bad page types fail before HTTP with finite messages.
$invalid_query_values   = array( 0, array( 'paper' ), (object) array( 'query' => 'paper' ) );
$invalid_query_values[] = fopen( 'php://memory', 'r' );
foreach ( $invalid_query_values as $index => $invalid_query ) {
	article_lookup_set_transport( new WP_Error( 'unexpected_transport', 'No request expected.' ) );
	article_lookup_assert_bad_request(
		article_lookup_call( array( 'query' => $invalid_query ) ),
		'Please provide a search term.',
		'invalid-query-' . $index
	);
}
fclose( $invalid_query_values[3] );

$invalid_page_values   = array( array( 1 ), (object) array( 'page' => 1 ) );
$invalid_page_values[] = fopen( 'php://memory', 'r' );
foreach ( $invalid_page_values as $index => $invalid_page ) {
	article_lookup_set_transport( new WP_Error( 'unexpected_transport', 'No request expected.' ) );
	article_lookup_assert_bad_request(
		article_lookup_call(
			array(
				'query' => 'valid query',
				'page'  => $invalid_page,
			)
		),
		'The page parameter is invalid.',
		'invalid-page-' . $index
	);
}
fclose( $invalid_page_values[2] );

article_lookup_use_search_result();
$sanitized_query = article_lookup_call(
	array(
		'query'     => '  <b>Study</b>  ',
		'search_by' => array( 'author' ),
	)
);
article_lookup_assert( $sanitized_query instanceof WP_REST_Response, 'sanitized-query-success' );
article_lookup_assert(
	'https://api.openalex.org/works?per-page=10&page=1&search.title=Study' === $GLOBALS['article_lookup_http_calls'][0]['url'],
	'unknown-search-mode-defaults-to-title-after-query-sanitization'
);

article_lookup_use_search_result();
article_lookup_call( array( 'query' => str_repeat( 'x', 205 ) ) );
$long_query_parts = array();
parse_str( (string) parse_url( $GLOBALS['article_lookup_http_calls'][0]['url'], PHP_URL_QUERY ), $long_query_parts );
article_lookup_assert( 200 === strlen( $long_query_parts['search_title'] ), 'query-is-bounded-to-two-hundred-sanitized-characters' );

article_lookup_set_transport( new WP_Error( 'unexpected_transport', 'No request expected.' ) );
$invalid_doi = article_lookup_call(
	array(
		'query'     => 'doi.org/',
		'search_by' => 'doi',
	)
);
article_lookup_assert_bad_request( $invalid_doi, 'Please provide a search term.', 'empty-doi-after-prefix-removal' );

// Raw transport, envelope, status, and JSON failures share one redacted 502.
$transport_failures = array(
	'wp-error'                  => new WP_Error( 'provider_secret', 'private provider body and URL https://secret.test/' ),
	'not-an-array-envelope'     => 'raw provider body',
	'null-envelope'             => null,
	'missing-response'          => array( 'body' => 'secret' ),
	'malformed-response'        => array(
		'response' => 'invalid',
		'body'     => 'secret',
	),
	'missing-status'            => array(
		'response' => array(),
		'body'     => 'secret',
	),
	'float-status'              => array(
		'response' => array( 'code' => 200.0 ),
		'body'     => 'secret',
	),
	'boolean-status'            => array(
		'response' => array( 'code' => true ),
		'body'     => 'secret',
	),
	'missing-body'              => array( 'response' => array( 'code' => 200 ) ),
	'non-string-body'           => array(
		'response' => array( 'code' => 200 ),
		'body'     => array( 'secret' ),
	),
	'server-status'             => array(
		'response' => array( 'code' => 503 ),
		'body'     => 'private provider details',
	),
	'unsupported-string-status' => array(
		'response' => array( 'code' => '503' ),
		'body'     => 'private provider details',
	),
	'json-error'                => array(
		'response' => array( 'code' => 200 ),
		'body'     => '{"private":"broken"',
	),
	'empty-body'                => array(
		'response' => array( 'code' => 200 ),
		'body'     => '',
	),
);
foreach ( $transport_failures as $label => $transport_failure ) {
	article_lookup_set_transport( $transport_failure );
	article_lookup_assert_unavailable( article_lookup_call( array( 'query' => 'query' ) ), 'transport-' . $label );
}

article_lookup_set_transport( null, true );
article_lookup_assert_unavailable( article_lookup_call( array( 'query' => 'query' ) ), 'throwing-http-hook' );

// Accepted string status codes follow the same strict provider-shape contract.
article_lookup_set_transport( article_lookup_raw_response( article_lookup_search_payload(), '200' ) );
$string_status = article_lookup_call( array( 'query' => 'status' ) );
article_lookup_assert( $string_status instanceof WP_REST_Response && 200 === $string_status->status, 'string-two-hundred-status-is-accepted' );

// Search roots, result bounds, counts, and every consumed row field are validated.
$malformed_search_payloads = array(
	'list-root'                 => array(),
	'scalar-root'               => 'bad',
	'missing-results'           => array( 'meta' => array( 'count' => 0 ) ),
	'object-results'            => array(
		'results' => array( 'row' => article_lookup_work() ),
		'meta'    => array( 'count' => 1 ),
	),
	'null-results'              => array(
		'results' => null,
		'meta'    => array( 'count' => 0 ),
	),
	'missing-meta'              => array( 'results' => array() ),
	'null-meta'                 => array(
		'results' => array(),
		'meta'    => null,
	),
	'missing-count'             => array(
		'results' => array(),
		'meta'    => array(),
	),
	'negative-count'            => array(
		'results' => array(),
		'meta'    => array( 'count' => -1 ),
	),
	'string-count'              => array(
		'results' => array(),
		'meta'    => array( 'count' => '1' ),
	),
	'float-count'               => array(
		'results' => array(),
		'meta'    => array( 'count' => 1.5 ),
	),
	'non-object-row'            => article_lookup_search_payload( array( 'wrong row' ), 1 ),
	'bad-openalex-id'           => article_lookup_search_payload( array( article_lookup_work( array( 'id' => 'https://elsewhere.test/W1' ) ) ), 1 ),
	'duplicate-openalex-id'     => article_lookup_search_payload( array( article_lookup_work(), article_lookup_work() ), 2 ),
	'bad-title'                 => article_lookup_search_payload( array( article_lookup_work( array( 'title' => array( 'bad' ) ) ) ), 1 ),
	'bad-authorships-container' => article_lookup_search_payload( array( article_lookup_work( array( 'authorships' => (object) array() ) ) ), 1 ),
	'bad-authorship-entry'      => article_lookup_search_payload( array( article_lookup_work( array( 'authorships' => array( 'bad entry' ) ) ) ), 1 ),
	'bad-raw-author-name'       => article_lookup_search_payload(
		array(
			article_lookup_work(
				array(
					'authorships' => array(
						array(
							'raw_author_name' => array( 'bad' ),
							'author'          => array( 'display_name' => 'Ignored' ),
						),
					),
				)
			),
		),
		1
	),
	'bad-normalized-author'     => article_lookup_search_payload(
		array(
			article_lookup_work(
				array(
					'authorships' => array(
						array(
							'raw_author_name' => ' ',
							'author'          => 'bad parent',
						),
					),
				)
			),
		),
		1
	),
	'bad-display-name'          => article_lookup_search_payload( array( article_lookup_work( array( 'authorships' => array( array( 'author' => array( 'display_name' => true ) ) ) ) ) ), 1 ),
	'bad-primary-location'      => article_lookup_search_payload(
		array( article_lookup_work( array( 'primary_location' => 'bad parent' ) ) ),
		1
	),
	'bad-primary-source'        => article_lookup_search_payload(
		array( article_lookup_work( array( 'primary_location' => array( 'source' => array() ) ) ) ),
		1
	),
	'bad-journal-name'          => article_lookup_search_payload(
		array( article_lookup_work( array( 'primary_location' => array( 'source' => array( 'display_name' => 5 ) ) ) ) ),
		1
	),
	'bad-biblio-parent'         => article_lookup_search_payload( array( article_lookup_work( array( 'biblio' => 'bad parent' ) ) ), 1 ),
	'bad-biblio-float'          => article_lookup_search_payload( array( article_lookup_work( array( 'biblio' => array( 'volume' => 1.5 ) ) ) ), 1 ),
	'bad-biblio-bool'           => article_lookup_search_payload( array( article_lookup_work( array( 'biblio' => array( 'issue' => false ) ) ) ), 1 ),
	'bad-year-string'           => article_lookup_search_payload( array( article_lookup_work( array( 'publication_year' => '2020' ) ) ), 1 ),
	'bad-year-range'            => article_lookup_search_payload( array( article_lookup_work( array( 'publication_year' => 10000 ) ) ), 1 ),
	'bad-doi'                   => article_lookup_search_payload( array( article_lookup_work( array( 'doi' => array( 'bad' ) ) ) ), 1 ),
);
foreach ( $malformed_search_payloads as $label => $payload ) {
	article_lookup_set_transport( article_lookup_raw_response( $payload ) );
	article_lookup_assert_unavailable( article_lookup_call( array( 'query' => 'malformed ' . $label ) ), 'malformed-' . $label );
}

$too_many_rows = array_fill( 0, 11, article_lookup_work() );
article_lookup_set_transport( article_lookup_raw_response( article_lookup_search_payload( $too_many_rows, 11 ) ) );
article_lookup_assert_unavailable( article_lookup_call( array( 'query' => 'too many rows' ) ), 'more-than-ten-search-rows' );

// DOI success also requires one valid work object; provider error envelopes fail.
article_lookup_set_transport( article_lookup_raw_response( array( 'error' => 'private provider failure' ) ) );
article_lookup_assert_unavailable(
	article_lookup_call(
		array(
			'query'     => '10.1000/x',
			'search_by' => 'doi',
		)
	),
	'doi-error-object-is-provider-failure'
);

article_lookup_set_transport( article_lookup_raw_response( article_lookup_work() ) );
$doi_success = article_lookup_call(
	array(
		'query'     => '10.1000/x',
		'search_by' => 'doi',
	)
);
article_lookup_assert( $doi_success instanceof WP_REST_Response && 1 === count( $doi_success->data['articles'] ), 'doi-success-has-one-validated-work' );
article_lookup_assert( 1 === $doi_success->data['pagination']['total_pages'], 'doi-success-total-pages-is-one' );

echo "OK\n";
