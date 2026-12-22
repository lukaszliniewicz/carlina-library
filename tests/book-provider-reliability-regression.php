<?php

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );

require_once dirname( __DIR__ ) . '/free-library/includes/free-library-language-normalization.php';

final class WP_Error {
    public function __construct(private string $code, private string $message = '', private array $data = []) {}
    public function get_error_code(): string { return $this->code; }
    public function get_error_message(): string { return $this->message; }
    public function get_error_data(): array { return $this->data; }
}

final class WP_REST_Response {
    public function __construct(private mixed $data, private int $status = 200) {}
    public function get_data(): mixed { return $this->data; }
    public function get_status(): int { return $this->status; }
}

final class WP_REST_Server {
    public const READABLE = 'READABLE';
    public const CREATABLE = 'CREATABLE';
}

final class Book_Provider_Request {
    public function __construct(private array $params = []) {}
    public function get_param(string $key): mixed { return $this->params[$key] ?? null; }
}

final class Free_Library_REST_API {
    public static function instance(): self { return new self(); }
    public function get_namespace(): string { return 'free-library/v1'; }
}

final class Free_Library_Creator_Presentation_Adapter {}

$GLOBALS['book_provider_options'] = [ 'free_library_google_api_key' => 'test-key' ];
$GLOBALS['book_provider_queue'] = [];
$GLOBALS['book_provider_calls'] = [];
$GLOBALS['book_provider_assertions'] = 0;
$GLOBALS['book_provider_logged_in'] = true;
$GLOBALS['book_provider_uploads'] = false;

function __( $value, $domain = null ): string { return (string) $value; }
function is_wp_error( $value ): bool { return $value instanceof WP_Error; }
function sanitize_text_field( $value ): string { return trim( strip_tags( (string) $value ) ); }
function rest_sanitize_boolean( $value ): bool { return in_array( $value, [ true, 1, '1', 'true' ], true ); }
function get_option( $name, $default = false ): mixed { return $GLOBALS['book_provider_options'][ $name ] ?? $default; }
function is_user_logged_in(): bool { return $GLOBALS['book_provider_logged_in']; }
function current_user_can( $capability ): bool { return $GLOBALS['book_provider_uploads']; }
function wp_kses_post( $value ): string { return (string) $value; }
function sanitize_title( $value ): string { return sanitize_text_field( $value ); }
function wp_remote_retrieve_response_code( $response ): int { return (int) ( $response['response']['code'] ?? 0 ); }
function wp_remote_retrieve_body( $response ): string { return (string) ( $response['body'] ?? '' ); }
function wp_safe_remote_get( $url, $args = [] ): mixed {
    $GLOBALS['book_provider_calls'][] = [ 'url' => $url, 'args' => $args ];
    if ( is_callable( $GLOBALS['book_provider_on_call'] ?? null ) ) {
        call_user_func( $GLOBALS['book_provider_on_call'], $args );
    }
    if ( [] === $GLOBALS['book_provider_queue'] ) {
        throw new RuntimeException( 'Book provider queue exhausted.' );
    }
    return array_shift( $GLOBALS['book_provider_queue'] );
}
$GLOBALS['book_provider_on_call'] = null;

function book_provider_assert( bool $condition, string $label ): void {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$label}\n" );
        exit( 1 );
    }
    $GLOBALS['book_provider_assertions']++;
}

function book_provider_response( int $status, string $body = '' ): array {
    return [ 'response' => [ 'code' => $status ], 'body' => $body ];
}

function book_provider_json_response( array $data, int $status = 200 ): array {
    return book_provider_response( $status, (string) json_encode( $data ) );
}

function book_provider_reset( array $responses, ?string $google_key = 'test-key' ): void {
    $GLOBALS['book_provider_queue'] = $responses;
    $GLOBALS['book_provider_calls'] = [];
    if ( null === $google_key ) {
        unset( $GLOBALS['book_provider_options']['free_library_google_api_key'] );
    } else {
        $GLOBALS['book_provider_options']['free_library_google_api_key'] = $google_key;
    }
}

function book_provider_error_is( mixed $value, string $code, int $status, ?string $provider = null ): bool {
    if ( ! $value instanceof WP_Error || $code !== $value->get_error_code() ) {
        return false;
    }
    $data = $value->get_error_data();
    return $status === (int) ( $data['status'] ?? 0 )
        && ( null === $provider || $provider === ( $data['provider'] ?? null ) );
}

function book_provider_google_book( string $title = 'Beyond Resistance', string $subtitle = 'A Book' ): array {
    return [
        'volumeInfo' => [
            'title' => $title,
            'subtitle' => $subtitle,
            'authors' => [ 'A. Writer' ],
            'publishedDate' => '1991',
            'publisher' => 'Test Press',
            'description' => 'A description.',
            'pageCount' => 120,
            'language' => 'en',
            'imageLinks' => [ 'thumbnail' => 'https://books.google.com/books/content?id=valid-cover&printsec=frontcover' ],
            'industryIdentifiers' => [
                [ 'type' => 'ISBN_10', 'identifier' => '0913552747' ],
                [ 'type' => 'ISBN_13', 'identifier' => '9780913552742' ],
            ],
        ],
    ];
}

function book_provider_google_search( array $items, int $total = 1 ): array {
    return [ 'totalItems' => $total, 'items' => $items ];
}

function book_provider_openlibrary_search( array $docs, int $total = 1 ): array {
    return [ 'numFound' => $total, 'docs' => $docs ];
}

function book_provider_openlibrary_book( string $title = 'Beyond Resistance', string $subtitle = 'A Book' ): array {
    return [
        'ISBN:0913552747' => [
            'title' => $title,
            'subtitle' => $subtitle,
            'authors' => [ [ 'name' => 'A. Writer' ] ],
            'publish_date' => '1991',
            'publishers' => [ [ 'name' => 'Test Press' ] ],
            'number_of_pages' => 120,
            'identifiers' => [ 'isbn_10' => [ '0913552747' ], 'isbn_13' => [ '9780913552742' ] ],
            'description' => 'A description.',
            'cover' => [ 'large' => 'https://covers.openlibrary.org/b/id/123-L.jpg' ],
        ],
    ];
}

require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-searches-controller.php';

$controller = new Free_Library_REST_Searches_Controller();

if ( in_array( '--emit-book-dto', $argv, true ) ) {
	$dto_names                                  = array( 'A. Writer, Coauthor', 'Łukasz Żółć', '0' );
	$google_book                                = book_provider_google_book();
	$google_book['volumeInfo']['authors']       = $dto_names;
	$google_book['volumeInfo']['publishedDate'] = '1984-05';
	$google_book['volumeInfo']['pageCount']     = 0;
	unset( $google_book['volumeInfo']['language'] );
	$search_item = $google_book;
	book_provider_reset( array( book_provider_json_response( book_provider_google_search( array( $search_item ) ) ) ) );
	$search_response = $controller->search_books(
		new Book_Provider_Request(
			array(
				'query' => 'Beyond Resistance',
				'api'   => 'google',
			)
		)
	);
	if ( ! $search_response instanceof WP_REST_Response ) {
		exit( 1 );
	}

	book_provider_reset(
		array(
			book_provider_json_response(
				array(
					'totalItems' => 1,
					'items'      => array( $google_book ),
				)
			),
		)
	);
	$import_response = $controller->import_book(
		new Book_Provider_Request(
			array(
				'isbn'   => '0913552747',
				'source' => 'google',
			)
		)
	);
	if ( ! $import_response instanceof WP_REST_Response ) {
		exit( 1 );
	}

	$payload       = array(
		'search' => $search_response->get_data(),
		'import' => $import_response->get_data(),
	);
	$json_response = book_provider_json_response( $payload );
	fwrite( STDOUT, $json_response['body'] . "\n" );
	exit( 0 );
}

book_provider_assert( array() === $GLOBALS['book_provider_calls'], 'controller-construction-does-not-call-book-provider' );

$GLOBALS['book_provider_logged_in'] = false;
book_provider_reset( array() );
$denied_import_response = $controller->import_book( new Book_Provider_Request( array( 'isbn' => '0913552747' ) ) );
book_provider_assert( book_provider_error_is( $denied_import_response, 'rest_not_logged_in', 401 ) && array() === $GLOBALS['book_provider_calls'], 'denied-import-does-not-call-book-provider' );
$GLOBALS['book_provider_logged_in'] = true;

// A transient Google failure retries once, preserves the safe transport
// options, and succeeds without exposing the upstream response.
book_provider_reset( [
    book_provider_response( 503, 'private upstream detail' ),
    book_provider_json_response( book_provider_google_search( [ book_provider_google_book() ] ) ),
] );
$response = $controller->search_books( new Book_Provider_Request( [ 'query' => 'Beyond Resistance', 'api' => 'google' ] ) );
book_provider_assert( $response instanceof WP_REST_Response && 200 === $response->get_status(), 'google-transient-retry-returns-success' );
book_provider_assert( 2 === count( $GLOBALS['book_provider_calls'] ), 'google-transient-retry-is-bounded-to-two-attempts' );
book_provider_assert( 4 === $GLOBALS['book_provider_calls'][0]['args']['timeout'], 'book-timeout-is-four-seconds' );
book_provider_assert( 3 === $GLOBALS['book_provider_calls'][0]['args']['redirection'], 'book-redirects-are-bounded' );
book_provider_assert( true === $GLOBALS['book_provider_calls'][0]['args']['reject_unsafe_urls'], 'book-unsafe-url-rejection-remains-enabled' );
book_provider_assert( 2 * 1024 * 1024 === $GLOBALS['book_provider_calls'][0]['args']['limit_response_size'], 'book-response-size-is-two-megabytes' );
book_provider_assert( 'application/json' === $GLOBALS['book_provider_calls'][0]['args']['headers']['Accept'], 'book-requests-accept-json' );
book_provider_assert( 'google' === $response->get_data()['provider'] && 'google' === $response->get_data()['books'][0]['provider'], 'google-provider-is-pinned-in-envelope-and-book' );
book_provider_assert( 'https://books.google.com/books?vid=ISBN9780913552742' === $response->get_data()['books'][0]['infoLink'], 'google-search-builds-google-books-isbn-link-preferring-isbn-13' );

$google_invalid_isbn13 = book_provider_google_book();
$google_invalid_isbn13['volumeInfo']['industryIdentifiers'][1]['identifier'] = '9780913552743';
book_provider_reset( [ book_provider_json_response( book_provider_google_search( [ $google_invalid_isbn13 ] ) ) ] );
$response = $controller->search_books( new Book_Provider_Request( [ 'query' => 'Beyond Resistance', 'api' => 'google' ] ) );
book_provider_assert( 'https://books.google.com/books?vid=ISBN0913552747' === $response->get_data()['books'][0]['infoLink'], 'google-search-link-falls-back-to-checksum-valid-isbn-10' );

// Automatic search falls back after Google's two attempts and returns the
// successful secondary provider.
book_provider_reset( [
    book_provider_response( 503 ), book_provider_response( 503 ),
    book_provider_json_response( book_provider_openlibrary_search( [ [ 'title' => 'Beyond Resistance', 'subtitle' => 'An Account', 'isbn' => [ '0913552747' ] ] ] ) ),
] );
$response = $controller->search_books( new Book_Provider_Request( [ 'query' => 'Beyond Resistance' ] ) );
book_provider_assert( $response instanceof WP_REST_Response && 'openlibrary' === $response->get_data()['provider'], 'auto-fallback-uses-openlibrary-after-google-failure' );
book_provider_assert( 3 === count( $GLOBALS['book_provider_calls'] ), 'auto-fallback-does-not-exceed-provider-attempt-bounds' );
book_provider_assert( 'Beyond Resistance: An Account' === $response->get_data()['books'][0]['title'], 'openlibrary-search-preserves-subtitle' );

// Explicit Google errors never silently fall through to Open Library, and a
// 429 is never retried.
book_provider_reset( [ book_provider_response( 503 ), book_provider_response( 503 ) ] );
$error = $controller->search_books( new Book_Provider_Request( [ 'query' => 'x', 'api' => 'google' ] ) );
book_provider_assert( book_provider_error_is( $error, 'book_provider_unavailable', 503, 'google' ), 'explicit-google-failure-is-returned' );
book_provider_assert( 2 === count( $GLOBALS['book_provider_calls'] ), 'explicit-google-failure-does-not-call-openlibrary' );
book_provider_assert( ! str_contains( $error->get_error_message(), 'private' ), 'provider-error-does-not-expose-upstream-text' );
book_provider_reset( [ book_provider_response( 429 ) ] );
$error = $controller->search_books( new Book_Provider_Request( [ 'query' => 'x', 'api' => 'google' ] ) );
book_provider_assert( book_provider_error_is( $error, 'book_provider_unavailable', 503, 'google' ) && 1 === count( $GLOBALS['book_provider_calls'] ), '429-is-not-retried' );

// A neutral installation skips unconfigured Google in auto mode, including
// later pages, so a genuine Open Library empty remains a 200 empty result.
book_provider_reset( [ book_provider_json_response( book_provider_openlibrary_search( [], 0 ) ) ], null );
$response = $controller->search_books( new Book_Provider_Request( [ 'query' => 'x', 'page' => 2 ] ) );
book_provider_assert( $response instanceof WP_REST_Response && 200 === $response->get_status() && 'openlibrary' === $response->get_data()['provider'], 'auto-missing-google-key-uses-openlibrary' );
book_provider_assert( [] === $response->get_data()['books'], 'auto-missing-google-key-ol-empty-is-genuine-empty' );
book_provider_assert( 1 === count( $GLOBALS['book_provider_calls'] ), 'auto-missing-google-key-skips-google' );

// Malformed JSON and provider schemas are errors, never valid empty pages.
book_provider_reset( [ book_provider_response( 200, '[]' ) ] );
$error = $controller->search_books( new Book_Provider_Request( [ 'query' => 'x', 'api' => 'google' ] ) );
book_provider_assert( book_provider_error_is( $error, 'book_provider_invalid_response', 502, 'google' ), 'non-object-json-is-invalid' );
book_provider_reset( [ book_provider_json_response( [ 'items' => [] ] ) ] );
$error = $controller->search_books( new Book_Provider_Request( [ 'query' => 'x', 'api' => 'google' ] ) );
book_provider_assert( book_provider_error_is( $error, 'book_provider_invalid_response', 502, 'google' ), 'missing-google-total-is-invalid' );
book_provider_reset( [ book_provider_json_response( [ 'totalItems' => 1 ] ) ] );
$error = $controller->search_books( new Book_Provider_Request( [ 'query' => 'x', 'api' => 'google' ] ) );
book_provider_assert( book_provider_error_is( $error, 'book_provider_invalid_response', 502, 'google' ) && 1 === count( $GLOBALS['book_provider_calls'] ), 'google-positive-total-without-items-remains-invalid' );
book_provider_reset( [ book_provider_json_response( [ 'numFound' => 0 ] ) ] );
$error = $controller->search_books( new Book_Provider_Request( [ 'query' => 'x', 'api' => 'openlibrary' ] ) );
book_provider_assert( book_provider_error_is( $error, 'book_provider_invalid_response', 502, 'openlibrary' ), 'missing-openlibrary-docs-is-invalid' );

// Auto only returns an empty page when both providers genuinely return no
// books; either provider failure remains visible.
$empty_google = book_provider_json_response( book_provider_google_search( [], 0 ) );
$empty_ol = book_provider_json_response( book_provider_openlibrary_search( [], 0 ) );
book_provider_reset( [ book_provider_response( 503 ), book_provider_response( 503 ), $empty_ol ] );
$error = $controller->search_books( new Book_Provider_Request( [ 'query' => 'x' ] ) );
book_provider_assert( book_provider_error_is( $error, 'book_provider_unavailable', 503, 'google' ), 'google-error-is-preserved-over-secondary-empty' );
book_provider_reset( [ $empty_google, book_provider_response( 503 ), book_provider_response( 503 ) ] );
$error = $controller->search_books( new Book_Provider_Request( [ 'query' => 'x' ] ) );
book_provider_assert( book_provider_error_is( $error, 'book_provider_unavailable', 503, 'openlibrary' ), 'secondary-error-is-returned-after-primary-empty' );
book_provider_reset( [ $empty_google, $empty_ol ] );
$response = $controller->search_books( new Book_Provider_Request( [ 'query' => 'x' ] ) );
book_provider_assert( $response instanceof WP_REST_Response && 200 === $response->get_status() && [] === $response->get_data()['books'], 'both-provider-empties-return-200-empty' );

// A later page remains pinned to Google and accepts its documented no-items
// pagination response. Explicit Open Library remains single-provider.
book_provider_reset( [ book_provider_json_response( [ 'totalItems' => 21 ] ) ] );
$response = $controller->search_books( new Book_Provider_Request( [ 'query' => 'x', 'api' => 'auto', 'page' => 2 ] ) );
book_provider_assert( $response instanceof WP_REST_Response && 'google' === $response->get_data()['provider'] && 3 === $response->get_data()['pagination']['total_pages'], 'auto-later-page-stays-on-google' );
book_provider_reset( [ book_provider_json_response( book_provider_openlibrary_search( [ [ 'title' => 'Beyond Resistance', 'isbn' => [ '0913552747' ] ] ] ) ) ] );
$response = $controller->search_books( new Book_Provider_Request( [ 'query' => 'x', 'api' => 'openlibrary' ] ) );
book_provider_assert( $response instanceof WP_REST_Response && 'openlibrary' === $response->get_data()['provider'] && 1 === count( $GLOBALS['book_provider_calls'] ), 'explicit-openlibrary-is-single-provider' );
book_provider_assert( 'https://openlibrary.org/isbn/0913552747' === $response->get_data()['books'][0]['infoLink'], 'openlibrary-search-builds-isbn-link' );

// ISBN prefixes, separators, uppercase X, and all-search detection use one
// canonical provider query; malformed explicit ISBN input remains 400.
book_provider_reset( [ book_provider_json_response( book_provider_google_search( [ book_provider_google_book() ] ) ) ] );
$controller->search_books( new Book_Provider_Request( [ 'query' => 'ISBN-10: 0-913552-74-7', 'search_by' => 'isbn', 'api' => 'google' ] ) );
book_provider_assert( str_contains( $GLOBALS['book_provider_calls'][0]['url'], 'isbn%3A0913552747' ), 'isbn-10-prefix-and-hyphens-are-normalized' );
book_provider_reset( [ book_provider_json_response( book_provider_google_search( [ book_provider_google_book() ] ) ) ] );
$controller->search_books( new Book_Provider_Request( [ 'query' => '978 0 913552 74 2', 'search_by' => 'all', 'api' => 'google' ] ) );
book_provider_assert( str_contains( $GLOBALS['book_provider_calls'][0]['url'], 'isbn%3A9780913552742' ), 'all-search-detects-isbn-13-with-spaces' );
book_provider_reset( [ book_provider_json_response( book_provider_google_search( [ book_provider_google_book() ] ) ) ] );
$controller->search_books( new Book_Provider_Request( [ 'query' => '091355274X', 'search_by' => 'all', 'api' => 'google' ] ) );
book_provider_assert( str_contains( $GLOBALS['book_provider_calls'][0]['url'], 'isbn%3A091355274X' ), 'all-search-preserves-uppercase-x-in-ordinary-valid-isbn-query' );
book_provider_reset( [] );
$error = $controller->search_books( new Book_Provider_Request( [ 'query' => 'ISBN-13: nope', 'search_by' => 'isbn', 'api' => 'google' ] ) );
book_provider_assert( book_provider_error_is( $error, 'bad_request', 400 ), 'invalid-explicit-isbn-is-bad-request' );

// Fetch uses the same helper and preserves subtitles/provider identity.
book_provider_reset( [ book_provider_json_response( [ 'totalItems' => 1, 'items' => [ book_provider_google_book( 'Beyond Resistance', 'A Field Account' ) ] ] ) ] );
$response = $controller->import_book( new Book_Provider_Request( [ 'isbn' => 'ISBN-10: 0-913552-74-7', 'source' => 'google' ] ) );
book_provider_assert( $response instanceof WP_REST_Response && 'Beyond Resistance: A Field Account' === $response->get_data()['data']['title'], 'google-fetch-preserves-subtitle' );
book_provider_assert( 'google' === $response->get_data()['data']['provider'], 'google-fetch-exposes-provider' );
book_provider_assert( 'https://books.google.com/books?vid=ISBN9780913552742' === $response->get_data()['data']['infoLink'] && 1 === count( $GLOBALS['book_provider_calls'] ), 'google-import-builds-link-without-enrichment-request' );
book_provider_reset( [ book_provider_json_response( book_provider_openlibrary_book( 'Beyond Resistance: A Book', 'A Book' ) ) ] );
$response = $controller->import_book( new Book_Provider_Request( [ 'isbn' => '0913552747', 'source' => 'openlibrary' ] ) );
book_provider_assert( $response instanceof WP_REST_Response && 'Beyond Resistance: A Book' === $response->get_data()['data']['title'], 'openlibrary-fetch-does-not-duplicate-subtitle' );
book_provider_assert( str_contains( $GLOBALS['book_provider_calls'][0]['url'], 'fields=' ) || str_contains( $GLOBALS['book_provider_calls'][0]['url'], 'api/books' ), 'openlibrary-fetch-uses-book-endpoint' );
book_provider_assert( 'https://openlibrary.org/isbn/9780913552742' === $response->get_data()['data']['infoLink'] && 1 === count( $GLOBALS['book_provider_calls'] ), 'openlibrary-import-builds-fallback-link-without-enrichment-request' );

// Fetch failures stay distinct from genuine not-found and import fallback
// keeps the primary error when the secondary provider genuinely misses.
book_provider_reset( [ book_provider_response( 503 ), book_provider_response( 503 ), book_provider_response( 200, '{}' ) ] );
$error = $controller->import_book( new Book_Provider_Request( [ 'isbn' => '0913552747', 'source' => 'google' ] ) );
book_provider_assert( book_provider_error_is( $error, 'book_provider_unavailable', 503, 'google' ), 'fetch-503-is-not-translated-to-not-found' );
book_provider_reset( [ book_provider_response( 503 ), book_provider_response( 503 ), book_provider_response( 503 ), book_provider_response( 503 ) ] );
$error = $controller->import_book( new Book_Provider_Request( [ 'isbn' => '0913552747', 'source' => 'google' ] ) );
book_provider_assert( book_provider_error_is( $error, 'book_provider_unavailable', 503, 'google' ), 'dual-provider-failure-preserves-initial-error' );
book_provider_reset( [ book_provider_json_response( [ 'totalItems' => 0, 'items' => [] ] ), book_provider_response( 200, '{}' ) ] );
$error = $controller->import_book( new Book_Provider_Request( [ 'isbn' => '0913552747', 'source' => 'google' ] ) );
book_provider_assert( book_provider_error_is( $error, 'not_found', 404 ), 'both-fetch-not-found-results-remain-404' );

// A successful but incomplete primary remains usable when optional secondary
// enrichment fails.
$incomplete = book_provider_google_book();
$incomplete['volumeInfo']['publisher'] = '';
$incomplete['volumeInfo']['pageCount'] = 0;
$incomplete['volumeInfo']['publishedDate'] = '';
$incomplete['volumeInfo']['authors'] = [];
book_provider_reset( [
    book_provider_json_response( [ 'totalItems' => 1, 'items' => [ $incomplete ] ] ),
    book_provider_response( 503 ), book_provider_response( 503 ),
] );
$response = $controller->import_book( new Book_Provider_Request( [ 'isbn' => '0913552747', 'source' => 'google' ] ) );
book_provider_assert( $response instanceof WP_REST_Response && 'google' === $response->get_data()['data']['provider'], 'incomplete-primary-success-survives-secondary-failure' );

// Timeouts retry once and fall back; malformed optional Google metadata must
// never crash PHP, and neutral imports need no configured Google account.
book_provider_reset( [ new WP_Error( 'http_request_failed', 'secret timeout detail' ), new WP_Error( 'http_request_failed' ), $empty_ol ] );
$error = $controller->search_books( new Book_Provider_Request( [ 'query' => 'Beyond Resistance' ] ) );
book_provider_assert( book_provider_error_is( $error, 'book_provider_unavailable', 503 ) && 3 === count( $GLOBALS['book_provider_calls'] ), 'transport-timeout-retries-once-and-preserves-failure' );

// One deadline covers the whole lookup chain instead of each provider call
// retrying with its own timeout.
final class Book_Provider_Clock_Service extends Free_Library_Book_Metadata_Service {
    public float $now = 1000.0;
    protected function provider_now(): float { return $this->now; }
}
$clock_service = new Book_Provider_Clock_Service();
$GLOBALS['book_provider_on_call'] = static function () use ( $clock_service ) { $clock_service->now += 21.0; };
book_provider_reset( [ book_provider_response( 503 ), book_provider_json_response( book_provider_openlibrary_book() ) ] );
$exhausted = $clock_service->lookup_by_isbn( '0913552747', 'openlibrary' );
book_provider_assert( book_provider_error_is( $exhausted, 'book_provider_unavailable', 503 ) && 1 === count( $GLOBALS['book_provider_calls'] ), 'an exhausted shared budget stops the retry chain before another provider call' );

$clock_service->now = 2000.0;
$GLOBALS['book_provider_on_call'] = static function () use ( $clock_service ) { $clock_service->now += 18.0; };
book_provider_reset( [ book_provider_response( 503 ), book_provider_response( 503 ) ] );
$clock_service->search( 'Beyond Resistance', 'title', 'openlibrary', 1, false );
book_provider_assert( 2 === count( $GLOBALS['book_provider_calls'] ) && 8 === $GLOBALS['book_provider_calls'][0]['args']['timeout'] && 2 === $GLOBALS['book_provider_calls'][1]['args']['timeout'], 'a retry timeout shrinks to the remaining shared budget' );
$GLOBALS['book_provider_on_call'] = null;
$paced_service = new Book_Provider_Clock_Service();
$paced_service->set_pacer( static function () use ( $paced_service ) { $paced_service->now += 17.0; } );
book_provider_reset( [ book_provider_response( 503 ), book_provider_json_response( book_provider_openlibrary_book() ) ] );
$paced_service->lookup_by_isbn( '0913552747', 'openlibrary' );
book_provider_assert( 1 === count( $GLOBALS['book_provider_calls'] ) && 3 === $GLOBALS['book_provider_calls'][0]['args']['timeout'], 'a wait before a request comes out of the shared budget' );
$malformed = book_provider_google_book();
$malformed['volumeInfo']['authors'] = 'not-an-array';
book_provider_reset( [ book_provider_json_response( [ 'totalItems' => 1, 'items' => [ $malformed ] ] ), book_provider_response( 200, '{}' ) ] );
$error = $controller->import_book( new Book_Provider_Request( [ 'isbn' => '0913552747' ] ) );
book_provider_assert( book_provider_error_is( $error, 'book_provider_invalid_response', 502 ), 'malformed-author-metadata-cannot-crash-import' );
book_provider_reset( [ book_provider_response( 200, '{}' ) ], null );
$error = $controller->import_book( new Book_Provider_Request( [ 'isbn' => '0913552747', 'source' => 'openlibrary' ] ) );
book_provider_assert( book_provider_error_is( $error, 'not_found', 404 ) && 1 === count( $GLOBALS['book_provider_calls'] ), 'neutral-import-genuine-miss-does-not-require-google' );
book_provider_reset( [ book_provider_response( 200, '{broken' ) ] );
$error = $controller->search_books( new Book_Provider_Request( [ 'query' => 'x', 'api' => 'google' ] ) );
book_provider_assert( book_provider_error_is( $error, 'book_provider_invalid_response', 502 ), 'invalid-json-is-not-empty-success' );

// A sparse Google result is enriched from Open Library when author,
// description, and cover are absent. The primary provider and requested ISBN
// remain authoritative, while the Open Library cover replaces Google's
// placeholder thumbnail.
$google_sparse = book_provider_google_book();
$google_sparse['volumeInfo']['authors'] = [];
$google_sparse['volumeInfo']['description'] = '';
$google_sparse['volumeInfo']['imageLinks'] = [ 'thumbnail' => 'https://books.google.com/books/content/no_cover_thumb.gif' ];
$ol_enriched = book_provider_openlibrary_book();
$ol_enriched['ISBN:0913552747']['description'] = 'Open Library description.';
$ol_enriched['ISBN:0913552747']['cover'] = [ 'large' => 'https://covers.openlibrary.org/b/id/900-L.jpg' ];
$ol_enriched['ISBN:0913552747']['url'] = 'https://openlibrary.org/books/OL27739983M';
book_provider_reset( [
    book_provider_json_response( [ 'totalItems' => 1, 'items' => [ $google_sparse ] ] ),
    book_provider_json_response( $ol_enriched ),
] );
$response = $controller->import_book( new Book_Provider_Request( [ 'isbn' => '0913552747', 'source' => 'google' ] ) );
$data = $response->get_data()['data'];
book_provider_assert( $response instanceof WP_REST_Response && 'google' === $data['provider'], 'sparse-google-keeps-primary-provider' );
book_provider_assert( '9780913552742' === $data['isbn'], 'sparse-google-keeps-equivalent-canonical-isbn' );
book_provider_assert( array( 'A. Writer' ) === $data['author_names'] && 'A. Writer' === $data['author'] && 'Open Library description.' === $data['description'], 'sparse-google-enriches-author-and-description' );
book_provider_assert( 'https://covers.openlibrary.org/b/id/900-L.jpg' === $data['thumbnail_url'], 'sparse-google-prefers-openlibrary-cover' );
book_provider_assert( 'https://openlibrary.org/books/OL27739983M' === $data['infoLink'], 'sparse-google-prefers-openlibrary-info-link' );
book_provider_assert( 2 === count( $GLOBALS['book_provider_calls'] ), 'sparse-google-enrichment-is-one-secondary-read' );

// Either missing description or missing cover independently triggers the
// secondary provider, while complete primary fields stay untouched.
$google_desc_only = book_provider_google_book();
$google_desc_only['volumeInfo']['description'] = '';
$ol_desc_only = book_provider_openlibrary_book();
$ol_desc_only['ISBN:0913552747']['description'] = 'Secondary description.';
book_provider_reset( [
    book_provider_json_response( [ 'totalItems' => 1, 'items' => [ $google_desc_only ] ] ),
    book_provider_json_response( $ol_desc_only ),
] );
$response = $controller->import_book( new Book_Provider_Request( [ 'isbn' => '0913552747', 'source' => 'google' ] ) );
book_provider_assert( 'Secondary description.' === $response->get_data()['data']['description'], 'description-only-gap-triggers-enrichment' );
book_provider_assert( 2 === count( $GLOBALS['book_provider_calls'] ), 'description-only-gap-makes-secondary-call' );

$google_cover_only = book_provider_google_book();
unset( $google_cover_only['volumeInfo']['imageLinks'] );
$ol_cover_only = book_provider_openlibrary_book();
$ol_cover_only['ISBN:0913552747']['cover'] = [ 'large' => 'https://covers.openlibrary.org/b/id/901-L.jpg' ];
book_provider_reset( [
    book_provider_json_response( [ 'totalItems' => 1, 'items' => [ $google_cover_only ] ] ),
    book_provider_json_response( $ol_cover_only ),
] );
$response = $controller->import_book( new Book_Provider_Request( [ 'isbn' => '0913552747', 'source' => 'google' ] ) );
book_provider_assert( 'https://covers.openlibrary.org/b/id/901-L.jpg' === $response->get_data()['data']['thumbnail_url'], 'cover-only-gap-triggers-enrichment' );
book_provider_assert( 2 === count( $GLOBALS['book_provider_calls'] ), 'cover-only-gap-makes-secondary-call' );

// Open Library's edition and work descriptions accept both documented JSON
// shapes. Positive cover IDs can fill a missing thumbnail without any author
// follow-up request.
$ol_sparse = book_provider_openlibrary_book();
$ol_sparse['ISBN:0913552747']['description'] = '';
$ol_sparse['ISBN:0913552747']['cover'] = [];
$ol_sparse['ISBN:0913552747']['identifiers']['openlibrary'] = [ 'OL27739983M' ];
book_provider_reset( [
    book_provider_json_response( $ol_sparse ),
    book_provider_json_response( [ 'description' => 'Edition description.', 'covers' => [ 777 ], 'works' => [] ] ),
], null );
$response = $controller->import_book( new Book_Provider_Request( [ 'isbn' => '0913552747', 'source' => 'openlibrary' ] ) );
$data = $response->get_data()['data'];
book_provider_assert( 'Edition description.' === $data['description'], 'openlibrary-edition-string-description' );
book_provider_assert( 'https://covers.openlibrary.org/b/id/777-L.jpg' === $data['thumbnail_url'], 'openlibrary-edition-cover-id-fills-thumbnail' );
book_provider_assert( 2 === count( $GLOBALS['book_provider_calls'] ), 'openlibrary-edition-read-is-bounded' );

$ol_sparse['ISBN:0913552747']['description'] = '';
$ol_sparse['ISBN:0913552747']['cover'] = [];
book_provider_reset( [
    book_provider_json_response( $ol_sparse ),
    book_provider_json_response( [ 'description' => [ 'value' => 'Edition object description.' ], 'covers' => [ 778 ], 'works' => [] ] ),
], null );
$response = $controller->import_book( new Book_Provider_Request( [ 'isbn' => '0913552747', 'source' => 'openlibrary' ] ) );
$data = $response->get_data()['data'];
book_provider_assert( 'Edition object description.' === $data['description'], 'openlibrary-edition-value-description' );
book_provider_assert( 'https://covers.openlibrary.org/b/id/778-L.jpg' === $data['thumbnail_url'], 'openlibrary-edition-value-cover-id' );

$ol_sparse['ISBN:0913552747']['description'] = '';
$ol_sparse['ISBN:0913552747']['cover'] = [];
book_provider_reset( [
    book_provider_json_response( $ol_sparse ),
    book_provider_json_response( [ 'description' => '', 'covers' => [ 0 ], 'works' => [ [ 'key' => '/works/OL20306537W' ] ] ] ),
    book_provider_json_response( [ 'description' => [ 'value' => 'Work description.' ], 'covers' => [ 779 ] ] ),
], null );
$response = $controller->import_book( new Book_Provider_Request( [ 'isbn' => '0913552747', 'source' => 'openlibrary' ] ) );
$data = $response->get_data()['data'];
book_provider_assert( 'Work description.' === $data['description'], 'openlibrary-work-value-description' );
book_provider_assert( 'https://covers.openlibrary.org/b/id/779-L.jpg' === $data['thumbnail_url'], 'openlibrary-work-cover-id-fills-thumbnail' );
book_provider_assert( 3 === count( $GLOBALS['book_provider_calls'] ), 'openlibrary-work-followup-is-bounded' );

// Optional edition/work failures preserve the successful bibkeys metadata,
// and malformed or external work keys never become outbound request URLs.
$ol_sparse['ISBN:0913552747']['identifiers']['openlibrary'] = [ 'OL27739983M' ];
book_provider_reset( [ book_provider_json_response( $ol_sparse ), book_provider_response( 503 ), book_provider_response( 503 ) ], null );
$response = $controller->import_book( new Book_Provider_Request( [ 'isbn' => '0913552747', 'source' => 'openlibrary' ] ) );
$data = $response->get_data()['data'];
book_provider_assert( $response instanceof WP_REST_Response && 'Beyond Resistance: A Book' === $data['title'] && 'A. Writer' === $data['author'], 'edition-failure-retains-bibkeys-metadata' );
book_provider_assert( '' === $data['description'] && '' === $data['thumbnail_url'] && 3 === count( $GLOBALS['book_provider_calls'] ), 'edition-failure-does-not-corrupt-result' );
book_provider_assert( 'https://openlibrary.org/books/OL27739983M' === $data['infoLink'], 'edition-failure-retains-validated-info-link' );
book_provider_assert( 8 === $GLOBALS['book_provider_calls'][1]['args']['timeout'] && 4 === $GLOBALS['book_provider_calls'][2]['args']['timeout'], 'openlibrary-first-attempt-eight-seconds-retry-four' );

$ol_sparse['ISBN:0913552747']['description'] = '';
$ol_sparse['ISBN:0913552747']['cover'] = [];
book_provider_reset( [
    book_provider_json_response( $ol_sparse ),
    book_provider_json_response( [ 'description' => '', 'works' => [ [ 'key' => '/works/OL20306537W' ] ] ] ),
    book_provider_response( 503 ), book_provider_response( 503 ),
], null );
$response = $controller->import_book( new Book_Provider_Request( [ 'isbn' => '0913552747', 'source' => 'openlibrary' ] ) );
$data = $response->get_data()['data'];
book_provider_assert( 'Beyond Resistance: A Book' === $data['title'] && 'A. Writer' === $data['author'] && '' === $data['description'], 'work-failure-retains-bibkeys-metadata' );
book_provider_assert( 4 === count( $GLOBALS['book_provider_calls'] ), 'work-failure-retries-only-work-read' );

$ol_sparse['ISBN:0913552747']['description'] = '';
$ol_sparse['ISBN:0913552747']['cover'] = [];
book_provider_reset( [
    book_provider_json_response( $ol_sparse ),
    book_provider_json_response( [ 'description' => '', 'works' => [ [ 'key' => 'https://evil.example/works/OL20306537W' ], [ 'key' => 'malformed' ] ] ] ),
], null );
$response = $controller->import_book( new Book_Provider_Request( [ 'isbn' => '0913552747', 'source' => 'openlibrary' ] ) );
book_provider_assert( '' === $response->get_data()['data']['description'] && 2 === count( $GLOBALS['book_provider_calls'] ), 'malformed-external-work-key-makes-no-request' );

$ol_sparse['ISBN:0913552747']['description'] = '';
$ol_sparse['ISBN:0913552747']['cover'] = [];
book_provider_reset( [
    book_provider_json_response( $ol_sparse ),
    book_provider_json_response( [ 'isbn_13' => [ '9780306406157' ], 'description' => 'Contradictory edition.' ] ),
], null );
$response = $controller->import_book( new Book_Provider_Request( [ 'isbn' => '0913552747', 'source' => 'openlibrary' ] ) );
$data = $response->get_data()['data'];
book_provider_assert( '' === $data['description'] && '' === $data['thumbnail_url'] && 2 === count( $GLOBALS['book_provider_calls'] ), 'mismatched-edition-identifiers-block-enrichment' );
book_provider_assert( 'https://openlibrary.org/isbn/9780913552742' === $data['infoLink'], 'contradicted-edition-link-falls-back-to-matched-isbn' );

$ol_verified_edition = book_provider_openlibrary_book();
$ol_verified_edition['ISBN:0913552747']['url'] = 'https://openlibrary.org/books/OL27739983M';
book_provider_reset( [ book_provider_json_response( $ol_verified_edition ) ], null );
$response = $controller->import_book( new Book_Provider_Request( [ 'isbn' => '0913552747', 'source' => 'openlibrary' ] ) );
book_provider_assert( 'https://openlibrary.org/books/OL27739983M' === $response->get_data()['data']['infoLink'] && 1 === count( $GLOBALS['book_provider_calls'] ), 'openlibrary-import-prefers-validated-edition-link' );

$ol_malicious_edition = book_provider_openlibrary_book();
$ol_malicious_edition['ISBN:0913552747']['url'] = 'https://evil.example/books/OL27739983M';
book_provider_reset( [ book_provider_json_response( $ol_malicious_edition ) ], null );
$response = $controller->import_book( new Book_Provider_Request( [ 'isbn' => '0913552747', 'source' => 'openlibrary' ] ) );
book_provider_assert( 'https://openlibrary.org/isbn/9780913552742' === $response->get_data()['data']['infoLink'], 'malicious-openlibrary-edition-link-falls-back-to-isbn' );

$ol_unvalidated_edition = book_provider_openlibrary_book();
$ol_unvalidated_edition['ISBN:0913552747']['url'] = '/books/OL27739983';
book_provider_reset( [ book_provider_json_response( $ol_unvalidated_edition ) ], null );
$response = $controller->import_book( new Book_Provider_Request( [ 'isbn' => '0913552747', 'source' => 'openlibrary' ] ) );
book_provider_assert( 'https://openlibrary.org/isbn/9780913552742' === $response->get_data()['data']['infoLink'], 'unvalidated-openlibrary-edition-link-falls-back-to-isbn' );

// Google selects the first matching edition, searches past a mismatched first
// result, and accepts equivalent ISBN-10/ISBN-13 identities.
$google_wrong = book_provider_google_book( 'Wrong Edition' );
$google_wrong['volumeInfo']['industryIdentifiers'] = [ [ 'type' => 'ISBN_13', 'identifier' => '9780306406157' ] ];
$google_right = book_provider_google_book( 'Right Edition' );
book_provider_reset( [ book_provider_json_response( [ 'totalItems' => 2, 'items' => [ $google_wrong, $google_right ] ] ) ] );
$response = $controller->import_book( new Book_Provider_Request( [ 'isbn' => '0913552747', 'source' => 'google' ] ) );
book_provider_assert( 'Right Edition: A Book' === $response->get_data()['data']['title'], 'google-skips-first-mismatched-edition' );

$google_only_13 = book_provider_google_book( 'ISBN-13 Match' );
unset( $google_only_13['volumeInfo']['industryIdentifiers'][0] );
book_provider_reset( [ book_provider_json_response( [ 'totalItems' => 1, 'items' => [ $google_only_13 ] ] ) ] );
$response = $controller->import_book( new Book_Provider_Request( [ 'isbn' => '0913552747', 'source' => 'google' ] ) );
book_provider_assert( $response instanceof WP_REST_Response && '9780913552742' === $response->get_data()['data']['isbn'], 'google-accepts-isbn-10-request-with-isbn-13' );

$google_only_10 = book_provider_google_book( 'ISBN-10 Match' );
unset( $google_only_10['volumeInfo']['industryIdentifiers'][1] );
book_provider_reset( [ book_provider_json_response( [ 'totalItems' => 1, 'items' => [ $google_only_10 ] ] ) ] );
$response = $controller->import_book( new Book_Provider_Request( [ 'isbn' => '9780913552742', 'source' => 'google' ] ) );
book_provider_assert( $response instanceof WP_REST_Response && '0913552747' === $response->get_data()['data']['isbn'], 'google-accepts-isbn-13-request-with-isbn-10' );

$google_mismatch = book_provider_google_book( 'Mismatched Edition' );
$google_mismatch['volumeInfo']['industryIdentifiers'] = [ [ 'type' => 'ISBN_13', 'identifier' => '9780306406157' ] ];
book_provider_reset( [
    book_provider_json_response( [ 'totalItems' => 1, 'items' => [ $google_mismatch ] ] ),
    book_provider_response( 200, '{}' ),
] );
$error = $controller->import_book( new Book_Provider_Request( [ 'isbn' => '0913552747', 'source' => 'google' ] ) );
book_provider_assert( book_provider_error_is( $error, 'not_found', 404, 'openlibrary' ), 'all-google-mismatches-are-rejected' );

$ol_mismatch = book_provider_openlibrary_book();
$ol_mismatch['ISBN:0913552747']['identifiers'] = [ 'isbn_13' => [ '9780306406157' ] ];
book_provider_reset( [ book_provider_json_response( $ol_mismatch ) ], null );
$error = $controller->import_book( new Book_Provider_Request( [ 'isbn' => '0913552747', 'source' => 'openlibrary' ] ) );
book_provider_assert( book_provider_error_is( $error, 'not_found', 404, 'openlibrary' ), 'mismatched-openlibrary-identifiers-are-rejected' );

// These focused cases share one synthetic edition and their request setup.
$search_metadata = static function ( $provider, $query = 'x' ) use ( $controller ) {
	return $controller->search_books(
		new Book_Provider_Request(
			array(
				'query' => $query,
				'api'   => $provider,
			)
		)
	);
};
$import_metadata = static function ( $provider ) use ( $controller ) {
	return $controller->import_book(
		new Book_Provider_Request(
			array(
				'isbn'   => '0913552747',
				'source' => $provider,
			)
		)
	);
};

// Provider author names remain an ordered list; the compatibility author
// value is always derived from that same list without splitting punctuation.
$metadata_names                             = array( 'A. Writer, Coauthor', 'Łukasz Żółć', '0' );
$google_card                                = book_provider_google_book();
$google_card['volumeInfo']['authors']       = $metadata_names;
$google_card['volumeInfo']['publishedDate'] = '1984-05';
book_provider_reset( array( book_provider_json_response( book_provider_google_search( array( $google_card ) ) ) ) );
$response = $search_metadata( 'google', 'Beyond Resistance' );
$card     = $response->get_data()['books'][0];
book_provider_assert( $metadata_names === $card['author_names'] && 'A. Writer, Coauthor, Łukasz Żółć, 0' === $card['author'], 'google-search-preserves-ordered-author-name-boundaries' );
book_provider_assert( '1984-05' === $card['publication_date'] && '1984' === $card['year'], 'google-search-preserves-publication-date-precision' );

$openlibrary_card                            = array(
	'title'              => 'Open Library title',
	'author_name'        => $metadata_names,
	'first_publish_year' => 0,
	'isbn'               => array( '0913552747' ),
);
$openlibrary_zero_year                       = $openlibrary_card;
$openlibrary_zero_year['first_publish_year'] = '0';
book_provider_reset( array( book_provider_json_response( book_provider_openlibrary_search( array( $openlibrary_card, $openlibrary_zero_year ), 2 ) ) ), null );
$response = $search_metadata( 'openlibrary', 'Open Library title' );
$cards    = $response->get_data()['books'];
book_provider_assert( $metadata_names === $cards[0]['author_names'] && 'A. Writer, Coauthor, Łukasz Żółć, 0' === $cards[0]['author'], 'openlibrary-search-preserves-ordered-author-name-boundaries' );
book_provider_assert( 0 === $cards[0]['year'] && '0' === $cards[0]['publication_date'] && '0' === $cards[1]['year'] && '0' === $cards[1]['publication_date'], 'openlibrary-search-preserves-zero-year-types' );

$google_detail                                = book_provider_google_book();
$google_detail['volumeInfo']['authors']       = $metadata_names;
$google_detail['volumeInfo']['publishedDate'] = '1984-05';
$google_detail['volumeInfo']['pageCount']     = 0;
book_provider_reset(
	array(
		book_provider_json_response(
			array(
				'totalItems' => 1,
				'items'      => array( $google_detail ),
			)
		),
	)
);
$response = $import_metadata( 'google' );
$data     = $response->get_data()['data'];
book_provider_assert( $metadata_names === $data['author_names'] && 'A. Writer, Coauthor, Łukasz Żółć, 0' === $data['author'], 'google-detail-preserves-ordered-author-name-boundaries' );
book_provider_assert( '1984-05' === $data['publication_date'] && 0 === $data['page_count'], 'google-detail-preserves-month-precision-and-zero-pages' );

$openlibrary_detail                                       = book_provider_openlibrary_book();
$openlibrary_detail['ISBN:0913552747']['authors']         = array_map(
	static function ( $name ) {
		return array( 'name' => $name );
	},
	$metadata_names
);
$openlibrary_detail['ISBN:0913552747']['publish_date']    = '1984-05';
$openlibrary_detail['ISBN:0913552747']['number_of_pages'] = 0;
book_provider_reset( array( book_provider_json_response( $openlibrary_detail ) ), null );
$response = $import_metadata( 'openlibrary' );
$data     = $response->get_data()['data'];
book_provider_assert( $metadata_names === $data['author_names'] && 'A. Writer, Coauthor, Łukasz Żółć, 0' === $data['author'], 'openlibrary-detail-preserves-ordered-author-name-boundaries' );
book_provider_assert( '1984-05' === $data['publication_date'] && 0 === $data['page_count'] && '' === $data['language'], 'openlibrary-detail-preserves-month-precision-zero-pages-and-unknown-language' );

// Missing author lists remain empty. Supplied malformed lists, names or detail
// author objects fail the provider response rather than returning partial data.
$google_missing_authors = book_provider_google_book();
unset( $google_missing_authors['volumeInfo']['authors'] );
book_provider_reset( array( book_provider_json_response( book_provider_google_search( array( $google_missing_authors ) ) ) ) );
$response = $search_metadata( 'google' );
book_provider_assert( array() === $response->get_data()['books'][0]['author_names'] && '' === $response->get_data()['books'][0]['author'], 'google-search-missing-authors-is-empty' );

$google_missing_search_date = book_provider_google_book();
unset( $google_missing_search_date['volumeInfo']['publishedDate'] );
book_provider_reset( array( book_provider_json_response( book_provider_google_search( array( $google_missing_search_date ) ) ) ) );
$response = $search_metadata( 'google' );
book_provider_assert( '' === $response->get_data()['books'][0]['publication_date'] && '' === $response->get_data()['books'][0]['year'], 'google-search-missing-date-is-empty' );

$openlibrary_missing_authors                = $openlibrary_card;
$openlibrary_missing_authors['author_name'] = null;
book_provider_reset( array( book_provider_json_response( book_provider_openlibrary_search( array( $openlibrary_missing_authors ) ) ) ), null );
$response = $search_metadata( 'openlibrary' );
book_provider_assert( array() === $response->get_data()['books'][0]['author_names'] && '' === $response->get_data()['books'][0]['author'], 'openlibrary-search-null-authors-is-empty' );

$openlibrary_missing_year = $openlibrary_card;
unset( $openlibrary_missing_year['first_publish_year'] );
book_provider_reset( array( book_provider_json_response( book_provider_openlibrary_search( array( $openlibrary_missing_year ) ) ) ), null );
$response = $search_metadata( 'openlibrary' );
book_provider_assert( '' === $response->get_data()['books'][0]['publication_date'] && '' === $response->get_data()['books'][0]['year'], 'openlibrary-search-missing-year-is-empty' );

$google_bad_authors                          = book_provider_google_book();
$google_bad_authors['volumeInfo']['authors'] = 'not-a-list';
book_provider_reset( array( book_provider_json_response( book_provider_google_search( array( book_provider_google_book(), $google_bad_authors ), 2 ) ) ) );
$metadata_error = $search_metadata( 'google' );
book_provider_assert( book_provider_error_is( $metadata_error, 'book_provider_invalid_response', 502, 'google' ), 'google-malformed-later-author-list-refuses-whole-page' );

$google_bad_author_element                          = book_provider_google_book();
$google_bad_author_element['volumeInfo']['authors'] = array( 'A. Writer', 7 );
book_provider_reset( array( book_provider_json_response( book_provider_google_search( array( $google_bad_author_element ) ) ) ) );
$metadata_error = $search_metadata( 'google' );
book_provider_assert( book_provider_error_is( $metadata_error, 'book_provider_invalid_response', 502, 'google' ), 'google-non-string-author-refuses-search' );

$google_empty_author                          = book_provider_google_book();
$google_empty_author['volumeInfo']['authors'] = array( '   ' );
book_provider_reset( array( book_provider_json_response( book_provider_google_search( array( $google_empty_author ) ) ) ) );
$metadata_error = $search_metadata( 'google' );
book_provider_assert( book_provider_error_is( $metadata_error, 'book_provider_invalid_response', 502, 'google' ), 'google-empty-after-sanitization-author-is-invalid' );

$openlibrary_bad_authors                = $openlibrary_card;
$openlibrary_bad_authors['author_name'] = 'not-a-list';
book_provider_reset( array( book_provider_json_response( book_provider_openlibrary_search( array( $openlibrary_bad_authors ) ) ) ), null );
$metadata_error = $search_metadata( 'openlibrary' );
book_provider_assert( book_provider_error_is( $metadata_error, 'book_provider_invalid_response', 502, 'openlibrary' ), 'openlibrary-malformed-author-list-refuses-search' );

$openlibrary_bad_author_element                = $openlibrary_card;
$openlibrary_bad_author_element['author_name'] = array( 7 );
book_provider_reset( array( book_provider_json_response( book_provider_openlibrary_search( array( $openlibrary_bad_author_element ) ) ) ), null );
$metadata_error = $search_metadata( 'openlibrary' );
book_provider_assert( book_provider_error_is( $metadata_error, 'book_provider_invalid_response', 502, 'openlibrary' ), 'openlibrary-non-string-author-refuses-search' );

$openlibrary_bad_isbn_element         = $openlibrary_card;
$openlibrary_bad_isbn_element['isbn'] = array( array( '0913552747' ) );
book_provider_reset( array( book_provider_json_response( book_provider_openlibrary_search( array( $openlibrary_bad_isbn_element ) ) ) ), null );
$metadata_error = $search_metadata( 'openlibrary' );
book_provider_assert( book_provider_error_is( $metadata_error, 'book_provider_invalid_response', 502, 'openlibrary' ), 'openlibrary-non-scalar-isbn-element-refuses-search' );

$openlibrary_bad_cover            = $openlibrary_card;
$openlibrary_bad_cover['cover_i'] = array( 123 );
book_provider_reset( array( book_provider_json_response( book_provider_openlibrary_search( array( $openlibrary_bad_cover ) ) ) ), null );
$metadata_error = $search_metadata( 'openlibrary' );
book_provider_assert( book_provider_error_is( $metadata_error, 'book_provider_invalid_response', 502, 'openlibrary' ), 'openlibrary-non-int-cover-refuses-search' );

$google_http_thumb                                              = book_provider_google_book();
$google_http_thumb['volumeInfo']['imageLinks']['smallThumbnail'] = 'http://books.google.com/books/content?id=x';
book_provider_reset( array( book_provider_json_response( book_provider_google_search( array( $google_http_thumb ) ) ) ) );
$metadata_error = $search_metadata( 'google' );
book_provider_assert( book_provider_error_is( $metadata_error, 'book_provider_invalid_response', 502, 'google' ), 'google-search-http-thumbnail-is-refused' );

$google_array_thumb                                              = book_provider_google_book();
$google_array_thumb['volumeInfo']['imageLinks']['smallThumbnail'] = array( 'https://books.google.com/x.jpg' );
book_provider_reset( array( book_provider_json_response( book_provider_google_search( array( $google_array_thumb ) ) ) ) );
$metadata_error = $search_metadata( 'google' );
book_provider_assert( book_provider_error_is( $metadata_error, 'book_provider_invalid_response', 502, 'google' ), 'google-search-non-string-thumbnail-refuses-search' );

$google_https_thumb                                              = book_provider_google_book();
$google_https_thumb['volumeInfo']['imageLinks']['smallThumbnail'] = 'https://books.google.com/books/content?id=valid-cover';
book_provider_reset( array( book_provider_json_response( book_provider_google_search( array( $google_https_thumb ) ) ) ) );
$response = $search_metadata( 'google' );
book_provider_assert( 'https://books.google.com/books/content?id=valid-cover' === $response->get_data()['books'][0]['thumbnail_url'], 'google-search-https-thumbnail-is-retained' );

$google_bad_detail_author                          = book_provider_google_book();
$google_bad_detail_author['volumeInfo']['authors'] = array( 7 );
book_provider_reset(
	array(
		book_provider_json_response(
			array(
				'totalItems' => 1,
				'items'      => array( $google_bad_detail_author ),
			)
		),
		book_provider_response( 200, '{}' ),
	)
);
$metadata_error = $import_metadata( 'google' );
book_provider_assert( book_provider_error_is( $metadata_error, 'book_provider_invalid_response', 502, 'google' ), 'google-non-string-detail-author-is-invalid' );

$openlibrary_bad_detail_author                               = book_provider_openlibrary_book();
$openlibrary_bad_detail_author['ISBN:0913552747']['authors'] = array( array( 'name' => array( 'invalid' ) ) );
book_provider_reset( array( book_provider_json_response( $openlibrary_bad_detail_author ) ), null );
$metadata_error = $import_metadata( 'openlibrary' );
book_provider_assert( book_provider_error_is( $metadata_error, 'book_provider_invalid_response', 502, 'openlibrary' ), 'openlibrary-malformed-detail-author-name-is-invalid' );

$openlibrary_bad_detail_object                               = book_provider_openlibrary_book();
$openlibrary_bad_detail_object['ISBN:0913552747']['authors'] = array( 'invalid' );
book_provider_reset( array( book_provider_json_response( $openlibrary_bad_detail_object ) ), null );
$metadata_error = $import_metadata( 'openlibrary' );
book_provider_assert( book_provider_error_is( $metadata_error, 'book_provider_invalid_response', 502, 'openlibrary' ), 'openlibrary-non-object-detail-author-is-invalid' );

$openlibrary_missing_detail_authors = book_provider_openlibrary_book();
unset( $openlibrary_missing_detail_authors['ISBN:0913552747']['authors'] );
book_provider_reset( array( book_provider_json_response( $openlibrary_missing_detail_authors ) ), null );
$response = $import_metadata( 'openlibrary' );
book_provider_assert( array() === $response->get_data()['data']['author_names'] && '' === $response->get_data()['data']['author'], 'openlibrary-detail-missing-authors-is-empty' );

$google_missing_detail_authors = book_provider_google_book();
unset( $google_missing_detail_authors['volumeInfo']['authors'] );
book_provider_reset(
	array(
		book_provider_json_response(
			array(
				'totalItems' => 1,
				'items'      => array( $google_missing_detail_authors ),
			)
		),
		book_provider_response( 503 ),
		book_provider_response( 503 ),
	)
);
$response = $import_metadata( 'google' );
book_provider_assert( array() === $response->get_data()['data']['author_names'] && '' === $response->get_data()['data']['author'], 'google-detail-missing-authors-is-empty-after-fallback-failure' );

// Dates remain the sanitized provider text, including precision and human
// forms; invalid supplied types remain provider errors.
foreach ( array( '1984', '1984-05', '1984-05-06', 'April 1, 2020' ) as $date ) {
	$google_date_book                                = book_provider_google_book();
	$google_date_book['volumeInfo']['publishedDate'] = $date;
	book_provider_reset(
		array(
			book_provider_json_response(
				array(
					'totalItems' => 1,
					'items'      => array( $google_date_book ),
				)
			),
		)
	);
	$response = $import_metadata( 'google' );
	book_provider_assert( $date === $response->get_data()['data']['publication_date'] && 1 === count( $GLOBALS['book_provider_calls'] ), 'google-detail-date-text-is-preserved-' . $date );

	$openlibrary_date_book                                    = book_provider_openlibrary_book();
	$openlibrary_date_book['ISBN:0913552747']['publish_date'] = $date;
	book_provider_reset( array( book_provider_json_response( $openlibrary_date_book ) ), null );
	$response = $import_metadata( 'openlibrary' );
	book_provider_assert( $date === $response->get_data()['data']['publication_date'] && 1 === count( $GLOBALS['book_provider_calls'] ), 'openlibrary-detail-date-text-is-preserved-' . $date );
}

$google_missing_date = book_provider_google_book();
unset( $google_missing_date['volumeInfo']['publishedDate'] );
book_provider_reset(
	array(
		book_provider_json_response(
			array(
				'totalItems' => 1,
				'items'      => array( $google_missing_date ),
			)
		),
		book_provider_response( 503 ),
		book_provider_response( 503 ),
	)
);
$response = $import_metadata( 'google' );
book_provider_assert( '' === $response->get_data()['data']['publication_date'] && 3 === count( $GLOBALS['book_provider_calls'] ), 'google-missing-date-stays-empty-after-bounded-fallback-failure' );

$openlibrary_missing_date                                    = book_provider_openlibrary_book();
$openlibrary_missing_date['ISBN:0913552747']['publish_date'] = null;
book_provider_reset( array( book_provider_json_response( $openlibrary_missing_date ) ), null );
$response = $import_metadata( 'openlibrary' );
book_provider_assert( '' === $response->get_data()['data']['publication_date'], 'openlibrary-null-date-is-empty' );

$google_invalid_date                                = book_provider_google_book();
$google_invalid_date['volumeInfo']['publishedDate'] = 1984;
book_provider_reset(
	array(
		book_provider_json_response(
			array(
				'totalItems' => 1,
				'items'      => array( $google_invalid_date ),
			)
		),
		book_provider_response( 503 ),
		book_provider_response( 503 ),
	)
);
$metadata_error = $import_metadata( 'google' );
book_provider_assert( book_provider_error_is( $metadata_error, 'book_provider_invalid_response', 502, 'google' ), 'google-non-string-date-is-invalid' );

$openlibrary_invalid_date                                    = book_provider_openlibrary_book();
$openlibrary_invalid_date['ISBN:0913552747']['publish_date'] = array( '1984' );
book_provider_reset( array( book_provider_json_response( $openlibrary_invalid_date ) ), null );
$metadata_error = $import_metadata( 'openlibrary' );
book_provider_assert( book_provider_error_is( $metadata_error, 'book_provider_invalid_response', 502, 'openlibrary' ), 'openlibrary-non-string-date-is-invalid' );

$google_invalid_search_date                                = book_provider_google_book();
$google_invalid_search_date['volumeInfo']['publishedDate'] = false;
book_provider_reset( array( book_provider_json_response( book_provider_google_search( array( $google_invalid_search_date ) ) ) ) );
$metadata_error = $search_metadata( 'google' );
book_provider_assert( book_provider_error_is( $metadata_error, 'book_provider_invalid_response', 502, 'google' ), 'google-search-non-string-date-is-invalid' );

$openlibrary_invalid_search_year                       = $openlibrary_card;
$openlibrary_invalid_search_year['first_publish_year'] = 2020.5;
book_provider_reset( array( book_provider_json_response( book_provider_openlibrary_search( array( $openlibrary_invalid_search_year ) ) ) ), null );
$metadata_error = $search_metadata( 'openlibrary' );
book_provider_assert( book_provider_error_is( $metadata_error, 'book_provider_invalid_response', 502, 'openlibrary' ), 'openlibrary-search-non-integer-year-is-invalid' );

// Google language normalization uses the real helper; absent, unknown and
// invalid values stay blank while valid script/region tags are retained.
$language_cases = array(
	array( 'und', '' ),
	array( '', '' ),
	array( 'invalid language value', '' ),
	array( 'zh-hant-tw', 'zh-Hant-TW' ),
	array( array( 'invalid' ), '' ),
);
foreach ( $language_cases as $language_case ) {
	$google_language_book                           = book_provider_google_book();
	$google_language_book['volumeInfo']['language'] = $language_case[0];
	book_provider_reset(
		array(
			book_provider_json_response(
				array(
					'totalItems' => 1,
					'items'      => array( $google_language_book ),
				)
			),
		)
	);
	$response = $import_metadata( 'google' );
	book_provider_assert( $language_case[1] === $response->get_data()['data']['language'] && 1 === count( $GLOBALS['book_provider_calls'] ), 'google-language-normalizes-without-extra-read-' . ( is_string( $language_case[0] ) ? $language_case[0] : 'array' ) );
}

$google_absent_language = book_provider_google_book();
unset( $google_absent_language['volumeInfo']['language'] );
book_provider_reset(
	array(
		book_provider_json_response(
			array(
				'totalItems' => 1,
				'items'      => array( $google_absent_language ),
			)
		),
	)
);
$response = $import_metadata( 'google' );
book_provider_assert( '' === $response->get_data()['data']['language'] && 1 === count( $GLOBALS['book_provider_calls'] ), 'google-absent-language-stays-unknown-without-extra-read' );

// Zero pages are populated values for both primaries and enrichments.
$google_zero_pages                            = book_provider_google_book();
$google_zero_pages['volumeInfo']['pageCount'] = 0;
book_provider_reset(
	array(
		book_provider_json_response(
			array(
				'totalItems' => 1,
				'items'      => array( $google_zero_pages ),
			)
		),
	)
);
$response = $import_metadata( 'google' );
book_provider_assert( 0 === $response->get_data()['data']['page_count'] && 1 === count( $GLOBALS['book_provider_calls'] ), 'google-zero-pages-is-populated-without-extra-read' );

$openlibrary_zero_pages                                       = book_provider_openlibrary_book();
$openlibrary_zero_pages['ISBN:0913552747']['number_of_pages'] = 0;
book_provider_reset( array( book_provider_json_response( $openlibrary_zero_pages ) ), null );
$response = $import_metadata( 'openlibrary' );
book_provider_assert( 0 === $response->get_data()['data']['page_count'] && 1 === count( $GLOBALS['book_provider_calls'] ), 'openlibrary-zero-pages-is-populated-without-extra-read' );

$google_missing_pages = book_provider_google_book();
unset( $google_missing_pages['volumeInfo']['pageCount'] );
$openlibrary_zero_pages                                       = book_provider_openlibrary_book();
$openlibrary_zero_pages['ISBN:0913552747']['number_of_pages'] = 0;
book_provider_reset(
	array(
		book_provider_json_response(
			array(
				'totalItems' => 1,
				'items'      => array( $google_missing_pages ),
			)
		),
		book_provider_json_response( $openlibrary_zero_pages ),
	)
);
$response = $import_metadata( 'google' );
book_provider_assert( 0 === $response->get_data()['data']['page_count'] && 2 === count( $GLOBALS['book_provider_calls'] ), 'openlibrary-zero-pages-merge-from-secondary' );

$openlibrary_missing_pages = book_provider_openlibrary_book();
unset( $openlibrary_missing_pages['ISBN:0913552747']['number_of_pages'] );
$google_zero_pages                            = book_provider_google_book();
$google_zero_pages['volumeInfo']['pageCount'] = 0;
book_provider_reset(
	array(
		book_provider_json_response( $openlibrary_missing_pages ),
		book_provider_json_response(
			array(
				'totalItems' => 1,
				'items'      => array( $google_zero_pages ),
			)
		),
	)
);
$response = $import_metadata( 'openlibrary' );
book_provider_assert( 0 === $response->get_data()['data']['page_count'] && 2 === count( $GLOBALS['book_provider_calls'] ), 'google-zero-pages-merge-from-secondary' );

$google_zero_enriched                              = book_provider_google_book();
$google_zero_enriched['volumeInfo']['pageCount']   = 0;
$google_zero_enriched['volumeInfo']['description'] = '';
book_provider_reset(
	array(
		book_provider_json_response(
			array(
				'totalItems' => 1,
				'items'      => array( $google_zero_enriched ),
			)
		),
		book_provider_json_response( book_provider_openlibrary_book() ),
	)
);
$response = $import_metadata( 'google' );
book_provider_assert( 0 === $response->get_data()['data']['page_count'] && 2 === count( $GLOBALS['book_provider_calls'] ), 'google-primary-zero-pages-survive-other-field-enrichment' );

$openlibrary_zero_enriched                                       = book_provider_openlibrary_book();
$openlibrary_zero_enriched['ISBN:0913552747']['number_of_pages'] = 0;
$openlibrary_zero_enriched['ISBN:0913552747']['description']     = '';
book_provider_reset(
	array(
		book_provider_json_response( $openlibrary_zero_enriched ),
		book_provider_json_response(
			array(
				'totalItems' => 1,
				'items'      => array( book_provider_google_book() ),
			)
		),
	)
);
$response = $import_metadata( 'openlibrary' );
book_provider_assert( 0 === $response->get_data()['data']['page_count'] && 2 === count( $GLOBALS['book_provider_calls'] ), 'openlibrary-primary-zero-pages-survive-other-field-enrichment' );

// Both providers leave a nonnumeric optional extent unknown instead of
// casting a container or label into an invented page count.
$google_invalid_pages                            = book_provider_google_book();
$google_invalid_pages['volumeInfo']['pageCount'] = array( 'invalid' );
book_provider_reset(
	array(
		book_provider_json_response( book_provider_google_search( array( $google_invalid_pages ) ) ),
		book_provider_response( 503 ),
		book_provider_response( 503 ),
	)
);
$response = $import_metadata( 'google' );
book_provider_assert( '' === $response->get_data()['data']['page_count'], 'google-nonnumeric-page-count-stays-unknown' );
$openlibrary_invalid_pages                                       = book_provider_openlibrary_book();
$openlibrary_invalid_pages['ISBN:0913552747']['number_of_pages'] = array( 'invalid' );
book_provider_reset( array( book_provider_json_response( $openlibrary_invalid_pages ) ), null );
$response = $import_metadata( 'openlibrary' );
book_provider_assert( '' === $response->get_data()['data']['page_count'], 'openlibrary-nonnumeric-page-count-stays-unknown' );

printf( "OK: %d assertions\n", $GLOBALS['book_provider_assertions'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed CLI regression count; this fixture is not rendered.
