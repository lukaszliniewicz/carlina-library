<?php

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['search_digest_assertions']          = 0;
$GLOBALS['search_digest_routes']              = array();
$GLOBALS['search_digest_logged_in']           = true;
$GLOBALS['search_digest_editor']              = false;
$GLOBALS['search_digest_upload_cap']          = false;
$GLOBALS['search_digest_user_query_args']     = array();
$GLOBALS['search_digest_http_calls']          = array();
$GLOBALS['search_digest_access_calls']        = array();
$GLOBALS['search_digest_policy_events']       = array();
$GLOBALS['search_digest_principal_reads']     = 0;
$GLOBALS['search_digest_last_access_item_id'] = 0;
$GLOBALS['search_digest_translations']        = array();
$search_digest_without_buddypress             = in_array( '--without-buddypress', $argv ?? array(), true );

final class WP_Error {
	private $code;
	private $data;
	/**
	 * Existing finite public message.
	 *
	 * @var string
	 */
	private $message;

	public function __construct( $code, $message = '', $data = array() ) {
		$this->code    = $code;
		$this->data    = $data;
		$this->message = $message;
	}

	public function get_error_code() {
		return $this->code;
	}

	public function get_error_data() {
		return $this->data;
	}

	/**
	 * Read the public message for redaction assertions.
	 *
	 * @return string
	 */
	public function get_error_message() {
		return $this->message;
	}
}

final class WP_REST_Response {
	public $data;
	public $status;
	public $headers = array();

	public function __construct( $data, $status = 200 ) {
		$this->data   = $data;
		$this->status = (int) $status;
	}

	public function header( $name, $value ) {
		$this->headers[ $name ] = $value;
	}
}

final class WP_REST_Server {
	const READABLE  = 'READABLE';
	const CREATABLE = 'CREATABLE';
}

final class Search_Digest_Request {
	private $params;

	public function __construct( array $params = array() ) {
		$this->params = $params;
	}

	public function get_param( $name ) {
		return $this->params[ $name ] ?? null;
	}
}

final class Free_Library_REST_API {
	public static function instance() {
		return new self();
	}

	public function get_namespace() {
		return 'free-library/v1';
	}
}

final class Free_Library_Database {
	public static function instance() {
		return new self();
	}

	public function get_table_name( $name ) {
		return 'wp_free_library_' . $name;
	}
}

final class WP_User_Query {
	private $args;

	public function __construct( array $args ) {
		$this->args                                 = $args;
		$GLOBALS['search_digest_user_query_args'][] = $args;
	}

	public function get_results() {
		return array(
			(object) array(
				'ID'           => 21,
				'display_name' => 'Visible Person',
			),
		);
	}
}

final class Search_Digest_WPDB {
	public $digest_items    = array();
	public $prepared_args   = array();
	public $get_var_queries = array();
	/**
	 * Current diagnostic, reset on each actual read.
	 *
	 * @var string
	 */
	public $last_error = '';
	/**
	 * Selected candidate-read fault.
	 *
	 * @var string
	 */
	public $candidate_fault = '';
	/**
	 * Selected label-read fault.
	 *
	 * @var string
	 */
	public $label_fault = '';
	/**
	 * Label reads in the current case.
	 *
	 * @var int
	 */
	public $label_reads = 0;
	/**
	 * Raw optional label result.
	 *
	 * @var mixed
	 */
	public $label = 'Book';

	/**
	 * Reset the selected fake without replacing the global database driver.
	 *
	 * @return void
	 */
	public function reset() {
		$this->digest_items    = array();
		$this->prepared_args   = array();
		$this->get_var_queries = array();
		$this->last_error      = '';
		$this->candidate_fault = '';
		$this->label_fault     = '';
		$this->label_reads     = 0;
		$this->label           = 'Book';
	}

	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$this->prepared_args[] = $args;
		$argument_index        = 0;
		return preg_replace_callback(
			'/%[ids]/',
			static function ( $placeholder ) use ( $args, &$argument_index ) {
				$argument = $args[ $argument_index++ ] ?? null;
				return '%i' === $placeholder[0] ? (string) $argument : $placeholder[0];
			},
			(string) $query
		);
	}

	public function get_results( $query ) {
		$this->last_error = '';
		if ( false !== strpos( $query, 'FROM wp_free_library_terms t' ) ) {
			++$this->label_reads;
			if ( 'throw' === $this->label_fault ) {
				throw new RuntimeException( 'Synthetic private digest diagnostic.' );
			}
			if ( 'error' === $this->label_fault ) {
				throw new Error( 'Synthetic private digest diagnostic.' );
			}
			if ( 'diagnostic' === $this->label_fault ) {
				$this->last_error = 'Synthetic private digest diagnostic.';
			}
			$rows = array();
			foreach ( $this->digest_items as $digest_item ) {
				$rows[] = (object) array(
					'item_id' => $digest_item->id,
					'name'    => $this->label,
				);
			}
			return $rows;
		}
		if ( false !== strpos( $query, 'FROM wp_free_library_items i' ) ) {
			if ( 'throw' === $this->candidate_fault ) {
				throw new RuntimeException( 'Synthetic private digest diagnostic.' );
			}
			if ( 'error' === $this->candidate_fault ) {
				throw new Error( 'Synthetic private digest diagnostic.' );
			}
			if ( 'null' === $this->candidate_fault ) {
				return null;
			}
			if ( 'diagnostic' === $this->candidate_fault ) {
				$this->last_error = 'Synthetic private digest diagnostic.';
			}
			if ( 'malformed' === $this->candidate_fault ) {
				return array( 17 );
			}
			return $this->digest_items;
		}
		return array();
	}

	public function get_var( $query ) {
		$this->last_error        = '';
		$this->get_var_queries[] = (string) $query;
		if ( false !== strpos( $query, 'SELECT t.name' ) ) {
			++$this->label_reads;
			if ( 'throw' === $this->label_fault ) {
				throw new RuntimeException( 'Synthetic private digest diagnostic.' );
			}
			if ( 'error' === $this->label_fault ) {
				throw new Error( 'Synthetic private digest diagnostic.' );
			}
			if ( 'diagnostic' === $this->label_fault || ( 'second' === $this->label_fault && 2 === $this->label_reads ) ) {
				$this->last_error = 'Synthetic private digest diagnostic.';
			}
			return $this->label;
		}
		return count( $this->digest_items );
	}
}

function register_rest_route( $namespace, $route, $handlers ) {
	foreach ( $handlers as $handler ) {
		$permission                        = is_array( $handler['permission_callback'] )
			? $handler['permission_callback'][1]
			: $handler['permission_callback'];
		$GLOBALS['search_digest_routes'][] = array(
			'namespace'  => $namespace,
			'route'      => $route,
			'method'     => $handler['methods'],
			'callback'   => $handler['callback'][1],
			'permission' => $permission,
		);
	}
}

function __( $value, $domain = null ) {
	$GLOBALS['search_digest_translations'][] = (string) $value;
	return $value; }
function is_wp_error( $value ) {
	return $value instanceof WP_Error; }
function is_user_logged_in() {
	return ! empty( $GLOBALS['search_digest_logged_in'] ); }
function free_library_is_editor_or_admin() {
	return ! empty( $GLOBALS['search_digest_editor'] ); }
function free_library_current_user_has_member_access() {
	return false; }
function current_user_can( $capability ) {
	return 'upload_files' === $capability && ! empty( $GLOBALS['search_digest_upload_cap'] ); }
function get_current_user_id() {
	++$GLOBALS['search_digest_principal_reads'];
	$GLOBALS['search_digest_policy_events'][] = array(
		'kind'    => 'principal',
		'item_id' => (int) $GLOBALS['search_digest_last_access_item_id'],
	);
	return 7;
}
function sanitize_text_field( $value ) {
	return trim( strip_tags( (string) $value ) ); }
function wp_unslash( $value ) {
	return $value; }
if ( ! function_exists( 'mb_substr' ) ) {
	function mb_substr( $value, $start, $length = null ) {
		return null === $length ? substr( (string) $value, (int) $start ) : substr( (string) $value, (int) $start, (int) $length );
	}
}
function rest_sanitize_boolean( $value ) {
	return filter_var( $value, FILTER_VALIDATE_BOOLEAN ); }
if ( ! $search_digest_without_buddypress ) {
	function bp_is_active() {
		return true;
	}
}
function bp_core_fetch_avatar( $args ) {
	return 'https://example.test/avatar/' . (int) $args['item_id']; }
function get_option( $name, $default = false ) {
	return 'free_library_google_api_key' === $name ? 'test-key' : $default; }
function free_library_normalize_language_code( $code ) {
	return strtolower( (string) $code ); }
function wp_safe_remote_get( $url, $args = array() ) {
	$GLOBALS['search_digest_http_calls'][] = array(
		'url'  => $url,
		'args' => $args,
	);
	return array(
		'response' => array( 'code' => 200 ),
		'body'     => json_encode(
			array(
				'totalItems' => 1,
				'items'      => array(
					array(
						'volumeInfo' => array(
							'title'               => 'Imported Book',
							'authors'             => array( 'A. Author' ),
							'publishedDate'       => '2024',
							'publisher'           => 'Publisher',
							'description'         => 'Description',
							'pageCount'           => 250,
							'language'            => 'en',
							'industryIdentifiers' => array(
								array(
									'type'       => 'ISBN_13',
									'identifier' => '9780306406157',
								),
							),
							'imageLinks'          => array( 'thumbnail' => 'https://books.example.test/cover.jpg' ),
						),
					),
				),
			)
		),
	);
}
function wp_remote_retrieve_response_code( $response ) {
	return (int) ( $response['response']['code'] ?? 0 ); }
function wp_remote_retrieve_body( $response ) {
	return (string) ( $response['body'] ?? '' ); }
function wp_kses_post( $value ) {
	return (string) $value; }
function free_library_get_item_public_url( $item ) {
	return 'https://example.test/library/item/' . (int) $item->id; }
function free_library_get_local_file_url( $path ) {
	return 'https://example.test/media/' . ltrim( (string) $path, '/' ); }
function mysql_to_rfc3339( $value ) {
	return '2026-08-13T10:00:00Z'; }
function get_gmt_from_date( $value ) {
	return (string) $value; }
function wp_timezone_string() {
	return 'Europe/Warsaw'; }
function wp_get_attachment_image_url( $id, $size ) {
	return 'https://example.test/attachment/' . (int) $id; }
function get_userdata( $id ) {
	return false; }
function get_avatar_url( $id ) {
	return ''; }

function search_digest_assert( $condition, $label ) {
	if ( ! $condition ) {
		fwrite( STDERR, 'FAIL: ' . $label . "\n" );
		exit( 1 );
	}
	++$GLOBALS['search_digest_assertions'];
}

function search_digest_error_is( $value, $code, $status ) {
	return $value instanceof WP_Error
		&& $code === $value->get_error_code()
		&& $status === (int) ( $value->get_error_data()['status'] ?? 0 );
}

function search_digest_item( $id, $accessible ) {
	return (object) array(
		'id'                  => (int) $id,
		'title'               => 'Item ' . (int) $id,
		'date_created'        => '2026-08-13 10:00:00',
		'item_author'         => 'A. Author',
		'thumbnail_path'      => null,
		'thumbnail_gdrive_id' => null,
		'thumbnail_id'        => 0,
		'description'         => 'Description ' . (int) $id,
		'is_recommendation'   => 0,
		'submission_reason'   => '',
		'author_id'           => 0,
		'visibility'          => $accessible ? 'public' : 'private',
		'access_level'        => 'default',
		'sharing_token'       => '',
		'lms_mode'            => 0,
		'extra_data'          => '',
	);
}

$GLOBALS['wpdb'] = new Search_Digest_WPDB();

require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-searches-controller.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-directory-adapter.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-policy-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-search-query.php';
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-digest-controller.php';

$searches = new Free_Library_REST_Searches_Controller();
$digest   = new Free_Library_REST_Digest_Controller();
$searches->register_routes();
$digest->register_routes();
$expected_buddypress_function = ! $search_digest_without_buddypress;
search_digest_assert(
	$expected_buddypress_function === function_exists( 'bp_is_active' ),
	'search-digest-bp-is-active-stub-matches-requested-mode'
);
$expected_routes = array(
	array( '/searches/authors', WP_REST_Server::READABLE, 'search_authors', 'check_logged_in' ),
	array( '/searches/users', WP_REST_Server::READABLE, 'search_users', 'check_logged_in' ),
	array( '/searches/items', WP_REST_Server::READABLE, 'search_items', 'check_logged_in' ),
	array( '/searches/books', WP_REST_Server::READABLE, 'search_books', 'check_logged_in' ),
	array( '/searches/books/import', WP_REST_Server::CREATABLE, 'import_book', 'check_logged_in' ),
	array( '/searches/articles', WP_REST_Server::READABLE, 'search_articles', 'check_logged_in' ),
	array( '/digest', WP_REST_Server::READABLE, 'get_digest_items', 'check_read_permissions' ),
);
$actual_routes   = array_map(
	static function ( $route ) {
		return array( $route['route'], $route['method'], $route['callback'], $route['permission'] );
	},
	$GLOBALS['search_digest_routes']
);
search_digest_assert( $expected_routes === $actual_routes, 'search-digest-registers-the-exact-seven-route-handlers' );

$GLOBALS['search_digest_editor']          = false;
$GLOBALS['search_digest_user_query_args'] = array();
$response                                 = $searches->search_users( new Search_Digest_Request( array( 'term' => 'person@example.test' ) ) );
search_digest_assert( $response instanceof WP_REST_Response && 1 === count( $response->data ), 'search-digest-member-user-search-retains-public-facing-results' );
search_digest_assert( array( 'user_nicename', 'display_name' ) === $GLOBALS['search_digest_user_query_args'][0]['search_columns'], 'search-digest-member-user-search-excludes-login-and-email-columns' );
search_digest_assert( ! isset( $response->data[0]['email'], $response->data[0]['user_login'] ), 'search-digest-user-results-expose-no-login-or-email-field' );

$GLOBALS['search_digest_editor'] = true;
$searches->search_users( new Search_Digest_Request( array( 'term' => 'person@example.test' ) ) );
search_digest_assert( in_array( 'user_email', $GLOBALS['search_digest_user_query_args'][1]['search_columns'], true ), 'search-digest-editor-user-search-retains-email-assisted-administration' );

$GLOBALS['search_digest_logged_in']  = false;
$GLOBALS['search_digest_http_calls'] = array();
$response                            = $searches->import_book( new Search_Digest_Request( array( 'isbn' => '9780306406157' ) ) );
search_digest_assert( search_digest_error_is( $response, 'rest_not_logged_in', 401 ), 'search-digest-direct-book-import-rechecks-authentication' );
search_digest_assert( array() === $GLOBALS['search_digest_http_calls'], 'search-digest-import-authentication-precedes-provider-I/O' );

$GLOBALS['search_digest_logged_in'] = true;
$response                           = $searches->import_book( new Search_Digest_Request( array( 'isbn' => 'not-an-isbn' ) ) );
search_digest_assert( search_digest_error_is( $response, 'bad_request', 400 ), 'search-digest-rejects-a-malformed-isbn-before-provider-I/O' );
search_digest_assert( array() === $GLOBALS['search_digest_http_calls'], 'search-digest-invalid-isbn-has-no-provider-side-effect' );

$response = $searches->import_book( new Search_Digest_Request( array( 'isbn' => 'private9780306406157' ) ) );
search_digest_assert( search_digest_error_is( $response, 'bad_request', 400 ) && array() === $GLOBALS['search_digest_http_calls'], 'search-digest-isbn-normalization-does-not-strip-arbitrary-text-into-a-provider-query' );

$GLOBALS['search_digest_upload_cap'] = false;
$response                            = $searches->import_book(
	new Search_Digest_Request(
		array(
			'isbn'   => '978-0-306-40615-7',
			'source' => 'unexpected',
		)
	)
);
search_digest_assert( $response instanceof WP_REST_Response && 200 === $response->status, 'search-digest-valid-book-metadata-import-retains-response-contract' );
search_digest_assert( 0 === $response->data['data']['thumbnail_id'] && 'https://books.example.test/cover.jpg' === $response->data['data']['thumbnail_url'], 'search-digest-no-upload-capability-retains-remote-preview-without-attachment-write' );
search_digest_assert( false !== strpos( $GLOBALS['search_digest_http_calls'][0]['url'], 'googleapis.com' ), 'search-digest-unknown-source-falls-back-to-the-declared-default-provider' );

$external = new ReflectionMethod( Free_Library_REST_Searches_Controller::class, 'external_json_get' );
$external->invoke( $searches, 'https://api.openalex.org/works' );
$http_args = $GLOBALS['search_digest_http_calls'][ count( $GLOBALS['search_digest_http_calls'] ) - 1 ]['args'];
search_digest_assert( 2 * 1024 * 1024 === $http_args['limit_response_size'], 'search-digest-provider-json-has-an-explicit-two-megabyte-budget' );
search_digest_assert( true === $http_args['reject_unsafe_urls'] && 3 === $http_args['redirection'], 'search-digest-provider-json-enforces-safe-redirect-validation' );

$GLOBALS['wpdb']->digest_items   = array(
	search_digest_item( 31, true ),
	search_digest_item( 32, false ),
);
$GLOBALS['search_digest_editor'] = false;
$policy_allowed                  = Free_Library_Policy_Service::decide_item_discover( search_digest_item( 41, true ) );
$policy_denied                   = Free_Library_Policy_Service::decide_item_discover( search_digest_item( 42, false ) );
search_digest_assert( true === $policy_allowed['allowed'] && false === $policy_denied['allowed'], 'search-digest-directly-loads-discovery-policy-with-exact-allowed-denied-decisions' );
$GLOBALS['wpdb']->prepared_args               = array();
$GLOBALS['wpdb']->get_var_queries             = array();
$GLOBALS['search_digest_access_calls']        = array();
$GLOBALS['search_digest_policy_events']       = array();
$GLOBALS['search_digest_principal_reads']     = 0;
$GLOBALS['search_digest_last_access_item_id'] = 0;
$response                                     = $digest->get_digest_items(
	new Search_Digest_Request(
		array(
			'page'     => 1,
			'per_page' => 20,
		)
	)
);
search_digest_assert( $response instanceof WP_REST_Response && array( 31 ) === array_column( $response->data, 'id' ), 'search-digest-policy-filters-inaccessible-digest-items' );
search_digest_assert( '1' === $response->headers['X-WP-Total'] && '1' === $response->headers['X-WP-TotalPages'], 'search-digest-string-headers-do-not-leak-hidden-candidate-cardinality' );
search_digest_assert(
	array( 'wp_free_library_items', 'wp_free_library_term_relationships', 'wp_free_library_terms', 20, 0 ) === ( $GLOBALS['wpdb']->prepared_args[0] ?? null ),
	'search-digest-binds-fixed-tables-and-applies-sql-candidate-pagination-before-policy-filtering'
);
search_digest_assert( 4 === $GLOBALS['search_digest_principal_reads'], 'search-digest-evaluates canonical discovery and its envelope once per candidate' );
search_digest_assert(
	array(
		array(
			'kind'    => 'principal',
			'item_id' => 0,
		),
		array(
			'kind'    => 'principal',
			'item_id' => 0,
		),
		array(
			'kind'    => 'principal',
			'item_id' => 0,
		),
		array(
			'kind'    => 'principal',
			'item_id' => 0,
		),
	) === $GLOBALS['search_digest_policy_events'],
	'search-digest-discovery-policy-retains-a-bounded-principal-only trace'
);
search_digest_assert(
	array( 'id', 'title', 'type', 'permalink', 'date_created', 'author_text', 'thumbnail_url', 'description', 'is_recommendation' ) === array_keys( $response->data[0] ),
	'search-digest-retains-the-public-card-response-shape'
);
search_digest_assert(
	array() === array_values(
		array_filter(
			$GLOBALS['wpdb']->get_var_queries,
			static function ( $query ) {
				return false !== strpos( $query, 'COUNT(*)' );
			}
		)
	),
	'search-digest-does-not-compute-and-discard-a-hidden-candidate-count'
);

$response = $digest->get_digest_items(
	new Search_Digest_Request(
		array(
			'page'     => 1,
			'per_page' => 20,
			'after'    => 'definitely-not-a-date',
		)
	)
);
search_digest_assert( search_digest_error_is( $response, 'bad_request', 400 ), 'search-digest-invalid-after-date-returns-a-client-error' );

$before_invalid_date = count( $GLOBALS['wpdb']->prepared_args );
$response            = $digest->get_digest_items( new Search_Digest_Request( array( 'after' => array( 'invalid' ) ) ) );
search_digest_assert( search_digest_error_is( $response, 'bad_request', 400 ) && count( $GLOBALS['wpdb']->prepared_args ) === $before_invalid_date, 'search-digest-nontext-date-refuses-before-sql' );

foreach ( array( 'diagnostic', 'null', 'throw', 'error', 'malformed' ) as $fault ) {
	$GLOBALS['wpdb']->reset();
	$GLOBALS['wpdb']->digest_items    = array( search_digest_item( 31, true ) );
	$GLOBALS['wpdb']->candidate_fault = $fault;
	$response                         = $digest->get_digest_items(
		new Search_Digest_Request(
			array(
				'page'     => 1,
				'per_page' => 20,
			)
		)
	);
	search_digest_assert( search_digest_error_is( $response, 'db_error', 500 ) && 'The digest could not be loaded.' === $response->get_error_message(), 'search-digest-candidate-failure-is-finite-and-redacted-' . $fault );
	search_digest_assert( array() === $GLOBALS['wpdb']->get_var_queries, 'search-digest-candidate-failure-stops-before-enrichment-' . $fault );
}

foreach ( array( 'diagnostic', 'throw', 'error', 'malformed' ) as $fault ) {
	$GLOBALS['wpdb']->reset();
	$GLOBALS['wpdb']->digest_items = array( search_digest_item( 31, true ), search_digest_item( 33, true ) );
	$GLOBALS['wpdb']->label_fault  = $fault;
	if ( 'malformed' === $fault ) {
		$GLOBALS['wpdb']->label = array( 'Book' );
	}
	$response = $digest->get_digest_items(
		new Search_Digest_Request(
			array(
				'page'     => 1,
				'per_page' => 20,
			)
		)
	);
	search_digest_assert( search_digest_error_is( $response, 'db_error', 500 ) && 'The digest could not be loaded.' === $response->get_error_message(), 'search-digest-label-failure-refuses-whole-page-without-private-diagnostics-' . $fault );
	search_digest_assert( 1 === $GLOBALS['wpdb']->label_reads, 'search-digest-label-failure-stops-at-the-one-page-read-' . $fault );
}

$GLOBALS['wpdb']->reset();
$response = $digest->get_digest_items(
	new Search_Digest_Request(
		array(
			'page'     => 1,
			'per_page' => 20,
		)
	)
);
search_digest_assert(
	$response instanceof WP_REST_Response && array() === $response->data && array(
		'X-WP-Total'      => '0',
		'X-WP-TotalPages' => '0',
	) === $response->headers,
	'search-digest-valid-empty-page-remains-successful'
);
$GLOBALS['wpdb']->digest_items = array( search_digest_item( 31, true ) );
$GLOBALS['wpdb']->label        = null;
$response                      = $digest->get_digest_items(
	new Search_Digest_Request(
		array(
			'page'     => 1,
			'per_page' => 20,
		)
	)
);
search_digest_assert( $response instanceof WP_REST_Response && 'Resource' === $response->data[0]['type'], 'search-digest-valid-absent-label-retains-resource-fallback' );
search_digest_assert( in_array( 'Resource', $GLOBALS['search_digest_translations'], true ), 'search-digest-translates-the-resource-fallback' );

$GLOBALS['search_digest_translations'] = array();
$invalid_parse                        = Free_Library_Search_Query::parse( array() );
search_digest_assert( search_digest_error_is( $invalid_parse, 'search_invalid_query', 400 ) && in_array( 'Search input must be text.', $GLOBALS['search_digest_translations'], true ), 'search-digest-translates-parser-validation-messages' );

$GLOBALS['wpdb']->reset();
$nullable_item             = search_digest_item( 35, true );
$nullable_item->item_author = null;
$nullable_item->description = null;
$GLOBALS['wpdb']->digest_items = array( $nullable_item );
$deprecations                 = array();
set_error_handler(
	static function ( $errno, $errstr ) use ( &$deprecations ) {
		unset( $errno );
		$deprecations[] = (string) $errstr;
		return true;
	},
	E_DEPRECATED | E_USER_DEPRECATED
);
$response = $digest->get_digest_items(
	new Search_Digest_Request(
		array(
			'page'     => 1,
			'per_page' => 20,
		)
	)
);
restore_error_handler();
search_digest_assert( $response instanceof WP_REST_Response && '' === $response->data[0]['author_text'] && '' === $response->data[0]['description'], 'search-digest-nullable-fields-project-as-empty-text' );
search_digest_assert( array() === $deprecations, 'search-digest-nullable-fields-are-cast-before-string-functions' );

$GLOBALS['wpdb']->reset();
$GLOBALS['wpdb']->digest_items = array( search_digest_item( 31, true ), search_digest_item( 33, true ) );
$response                     = $digest->get_digest_items(
	new Search_Digest_Request(
		array(
			'page'     => 1,
			'per_page' => 20,
		)
	)
);
search_digest_assert( $response instanceof WP_REST_Response && array( 'Book', 'Book' ) === array_column( $response->data, 'type' ), 'search-digest-keeps-each-visible-card-label' );
search_digest_assert( 1 === $GLOBALS['wpdb']->label_reads, 'search-digest-reads-the-page-type-labels-in-one-query' );

echo 'Search and digest boundary regression tests passed (' . (int) $GLOBALS['search_digest_assertions'] . " assertions).\n";
