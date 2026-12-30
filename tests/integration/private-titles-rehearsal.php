<?php
/**
 * A rehearsal that looks for private titles where they must not be (ADR-0226, ADR-0227).
 * Run by run-invitations-rehearsal.sh after accounts-rehearsal.php on the same site.
 *
 * Every request goes over HTTP with the cookies, nonce or application password of
 * one account. Nothing under free-library/ or src/ is changed: leaks are collected
 * and reported, and the rehearsal exits 1 when any were found.
 *
 * @package FreeLibrary
 */

$_SERVER['HTTP_HOST']       = 'wordpress';
$_SERVER['REQUEST_URI']     = '/';
$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
require '/var/www/html/wp-load.php';

const LEAK_SITE = 'http://wordpress/';
const LEAK_BASE = '/free-library/v1';
const LEAK_GONE = 999999999;
// A word of the private title that may be repeated, where the title's other word may not appear.
const LEAK_ASKED = 'wqyasked';

/** Stop with one message when the fixture itself cannot be set up. */
function leak_assert( $condition, string $message, $said = null ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}" . ( null === $said ? '' : ': ' . wp_json_encode( $said ) ) . "\n" );
		exit( 1 );
	}
}

/** A browser that keeps its cookies and can ask REST with its own nonce. */
final class Leak_Browser {
	private CurlHandle $handle;
	private string $nonce = '';
	private string $basic = '';
	private string $label;

	public function __construct( string $label ) {
		$this->label  = $label;
		$this->handle = curl_init();
		curl_setopt_array( $this->handle, array( CURLOPT_COOKIEFILE => '', CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 40 ) );
	}

	/** Open a page or send a form. Answers status, body and final address. */
	public function page( string $path, ?array $form = null, array $headers = array() ): array {
		curl_setopt_array(
			$this->handle,
			array(
				CURLOPT_CUSTOMREQUEST => null === $form ? 'GET' : 'POST',
				CURLOPT_HTTPGET      => null === $form,
				CURLOPT_POST         => null !== $form,
				CURLOPT_HTTPHEADER   => $headers,
				CURLOPT_POSTFIELDS   => null === $form ? null : http_build_query( $form ),
				CURLOPT_URL          => str_starts_with( $path, 'http' ) ? $path : LEAK_SITE . $path,
			)
		);
		$said = (string) curl_exec( $this->handle );
		return array( (int) curl_getinfo( $this->handle, CURLINFO_RESPONSE_CODE ), $said, (string) curl_getinfo( $this->handle, CURLINFO_EFFECTIVE_URL ) );
	}

	/** Log in with the WordPress form, the same way a person would. */
	public function log_in( string $login, string $password ): void {
		$this->page( 'wp-login.php' );
		list( , $shown, ) = $this->page( 'wp-login.php', array( 'log' => $login, 'pwd' => $password, 'wp-submit' => 'Log In', 'testcookie' => '1', 'redirect_to' => LEAK_SITE ) );
		leak_assert( str_contains( $shown, 'wp-admin' ) || str_contains( $shown, 'Logged in' ) || $this->is_in(), "{$this->label} could not log in", substr( $shown, 0, 300 ) );
	}

	/** Whether this browser has a session and a nonce. */
	public function is_in(): bool {
		return '' !== $this->nonce() && is_array( $this->rest( 'GET', '/account' )[1] );
	}

	/** The nonce that WordPress pages carry now; empty for a visitor. */
	public function nonce(): string {
		if ( '' === $this->nonce ) {
			$said = $this->page( 'wp-admin/admin-ajax.php?action=rest-nonce' )[1];
			$this->nonce = 1 === preg_match( '/^[0-9a-f]{10}$/', $said ) ? $said : '';
		}
		return $this->nonce;
	}

	/** Cookie header for the multi-curl asks. */
	public function cookie_header(): string {
		$pairs = array();
		foreach ( curl_getinfo( $this->handle, CURLINFO_COOKIELIST ) as $line ) {
			$parts = explode( "\t", $line );
			if ( count( $parts ) >= 7 && '' !== $parts[5] ) {
				$pairs[] = $parts[5] . '=' . $parts[6];
			}
		}
		return implode( '; ', $pairs );
	}

	/** Use an application password for Basic-authenticated routes (MCP, OPDS). */
	public function use_app_password( string $login, string $password ): void {
		$this->basic = 'Authorization: Basic ' . base64_encode( "{$login}:{$password}" );
	}

	/** The Basic header for machine-facing routes, kept out of browser asks. */
	public function app_header(): string {
		return $this->basic;
	}

	/** Headers that identify this account to the web server. */
	public function headers( bool $with_nonce = true ): array {
		$headers = array();
		$cookie  = $this->cookie_header();
		if ( '' !== $cookie ) {
			$headers[] = 'Cookie: ' . $cookie;
		}
		if ( $with_nonce && '' !== $this->nonce() ) {
			$headers[] = 'X-WP-Nonce: ' . $this->nonce();
		}
		return $headers;
	}

	/** Ask a Library REST route. Answers status and decoded data. */
	public function rest( string $method, string $route, $body = null ): array {
		$headers = $this->headers();
		if ( is_array( $body ) && ! array_filter( $body, static fn( $value ): bool => $value instanceof CURLFile ) ) {
			$body      = wp_json_encode( (object) $body );
			$headers[] = 'Content-Type: application/json';
		}
		$parts = explode( '?', $route, 2 );
		curl_setopt_array(
			$this->handle,
			array(
				CURLOPT_CUSTOMREQUEST => $method,
				CURLOPT_HTTPGET       => 'GET' === $method,
				CURLOPT_POST          => 'POST' === $method,
				CURLOPT_URL           => LEAK_SITE . '?rest_route=' . rawurlencode( LEAK_BASE . $parts[0] ) . ( isset( $parts[1] ) ? '&' . $parts[1] : '' ),
				CURLOPT_HTTPHEADER    => $headers,
				CURLOPT_POSTFIELDS    => $body,
			)
		);
		$said = (string) curl_exec( $this->handle );
		return array( (int) curl_getinfo( $this->handle, CURLINFO_RESPONSE_CODE ), json_decode( $said, true ) );
	}

	/** Ask a route that has to answer with this status. */
	public function ok( string $method, string $route, $body = null, int $status = 200 ): array {
		list( $was, $data ) = $this->rest( $method, $route, $body );
		leak_assert( $status === $was && is_array( $data ), "{$this->label} {$method} {$route} answered {$was}, not {$status}", $data );
		return $data;
	}
}

/** Ask many addresses at once, with a handful of curl handles and no sleeps. */
function leak_ask( array $jobs, int $concurrency = 24 ): array {
	$answers = array();
	$seen    = array();
	$unique  = array();
	$aliases = array();
	foreach ( $jobs as $job ) {
		$key  = $job['key'];
		$sign = md5( $job['url'] . '|' . $job['method'] . '|' . implode( "\n", $job['headers'] ) . '|' . (string) ( $job['body'] ?? '' ) );
		if ( isset( $seen[ $sign ] ) ) {
			$aliases[ $key ] = $seen[ $sign ];
			continue;
		}
		$seen[ $sign ]  = $key;
		if ( empty( $job['query'] ) ) {
			$job['query'] = array();
			$asked        = parse_url( $job['url'], PHP_URL_QUERY );
			if ( is_string( $asked ) && '' !== $asked ) {
				parse_str( $asked, $job['query'] );
			}
		}
		$unique[ $key ] = $job;
	}
	foreach ( array_chunk( $unique, $concurrency, true ) as $chunk ) {
		$together = curl_multi_init();
		$handles  = array();
		foreach ( $chunk as $key => $job ) {
			$handle = curl_init( $job['url'] );
			$opts   = array(
				CURLOPT_HTTPHEADER     => $job['headers'],
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_HEADER         => true,
				CURLOPT_FOLLOWLOCATION => false,
				CURLOPT_TIMEOUT        => 25,
				CURLOPT_HTTPGET        => true,
			);
			if ( 'GET' !== $job['method'] ) {
				$opts[ CURLOPT_CUSTOMREQUEST ] = $job['method'];
				$opts[ CURLOPT_POSTFIELDS ]    = (string) ( $job['body'] ?? '' );
			}
			if ( '' !== ( $job['body'] ?? '' ) ) {
				$opts[ CURLOPT_HTTPHEADER ][] = 'Content-Type: application/json';
			}
			curl_setopt_array( $handle, $opts );
			curl_multi_add_handle( $together, $handle );
			$handles[ $key ] = $handle;
		}
		do {
			curl_multi_exec( $together, $running );
			if ( $running ) {
				curl_multi_select( $together, 0.2 );
			}
		} while ( $running );
		foreach ( $handles as $key => $handle ) {
			$raw              = (string) curl_multi_getcontent( $handle );
			$split            = (int) curl_getinfo( $handle, CURLINFO_HEADER_SIZE );
			$answers[ $key ]  = array(
				'status'  => (int) curl_getinfo( $handle, CURLINFO_RESPONSE_CODE ),
				'headers' => substr( $raw, 0, $split ),
				'body'    => substr( $raw, $split ),
				'query'   => $unique[ $key ]['query'] ?? array(),
				'route'   => $unique[ $key ]['route'] ?? '',
				'url'     => $unique[ $key ]['url'],
			);
			curl_multi_remove_handle( $together, $handle );
			curl_close( $handle );
		}
		curl_multi_close( $together );
	}
	foreach ( $aliases as $key => $first ) {
		$answers[ $key ] = $answers[ $first ] ?? null;
	}
	return $answers;
}

/** One HTTP job for an account's browser. */
function leak_job( string $key, Leak_Browser $browser, string $url, string $method = 'GET', ?string $body = null, array $more_headers = array() ): array {
	return array(
		'key'     => $key,
		'url'     => $url,
		'method'  => $method,
		'headers' => array_merge( $browser->headers( false ), $more_headers ),
		'body'    => $body,
		'query'   => array(),
	);
}

/** A REST job for an account's browser. */
function leak_rest_job( string $key, Leak_Browser $browser, string $method, string $route, ?string $body = null ): array {
	$headers = $browser->headers( 'GET' === $method );
	if ( null !== $body ) {
		$headers[] = 'Content-Type: application/json';
	}
	$parts = explode( '?', $route, 2 );
	$query = array();
	if ( isset( $parts[1] ) ) {
		parse_str( $parts[1], $query );
	}
	return array(
		'key'     => $key,
		'url'     => LEAK_SITE . '?rest_route=' . rawurlencode( LEAK_BASE . $parts[0] ) . ( isset( $parts[1] ) ? '&' . $parts[1] : '' ),
		'method'  => $method,
		'headers' => $headers,
		'body'    => $body,
		'query'   => $query,
	);
}

/** Remove the echo of the question itself before looking for a title in an answer. */
function leak_without_echo( string $raw, array $query ): string {
	foreach ( $query as $name => $value ) {
		if ( ! is_string( $value ) || '' === $value ) {
			continue;
		}
		$key  = preg_quote( (string) $name, '/' );
		$word = preg_quote( $value, '/' );
		$raw  = preg_replace( '/(?<![\w.])' . $key . '["\']?\s*[:=]\s*["\']?' . $word . '(?![\w.-])/i', '', $raw ) ?? $raw;
		$raw  = preg_replace( '/[?&]' . $key . '=' . $word . '(?![A-Za-z0-9_-])/i', '', $raw ) ?? $raw;
		$raw  = preg_replace( '/name=["\']' . $key . '["\'][^>]{0,120}value=["\']' . $word . '["\']/i', '', $raw ) ?? $raw;
	}
	return $raw;
}

/** Find the first forbidden marker, with about 200 characters around it. */
function leak_find( string $headers, string $body, array $query, array $markers, string $url = '' ): ?array {
	if ( '' !== $url ) {
		// A redirect that repeats the address that was asked for is an echo, not a title.
		$path = (string) parse_url( $url, PHP_URL_PATH );
		if ( '' !== $path ) {
			$headers = str_replace( array( $path, rawurlencode( $path ), basename( $path ) ), '', $headers );
		}
	}
	$raw = leak_without_echo( $headers . "\n" . $body, $query );
	foreach ( $markers as $marker ) {
		$at = stripos( $raw, $marker );
		if ( false !== $at ) {
			return array( $marker, trim( substr( $raw, max( 0, $at - 100 ), 200 ) ) );
		}
	}
	return null;
}

/** Insert one row and remember it, so the second run begins from the same state. */
function leak_row( string $table, array $row ): int {
	global $wpdb, $leak_created;
	$full = Free_Library_Database::instance()->get_table_name( $table );
	leak_assert( 1 === $wpdb->insert( $full, $row ), "a row in {$table}: {$wpdb->last_error}" );
	$id = (int) $wpdb->insert_id;
	$leak_created[ $table ][] = $id;
	return $id;
}

/** Remove everything the private fixture made, in reverse order. */
function leak_clean(): void {
	global $wpdb, $leak_created;
	$db   = Free_Library_Database::instance();
	$sets = array(
		'version_toc_entries'       => 'version_id',
		'version_tocs'              => 'version_id',
		'item_versions'             => 'id',
		'comments'                  => 'id',
		'item_author_relationships' => 'item_id',
		'term_relationships'        => 'item_id',
		'collection_relationships'  => 'item_id',
		'item_relations'            => 'parent_item_id',
		'shared_access'             => 'entity_id',
		'items'                     => 'id',
		'collections'               => 'id',
		'authors'                   => 'id',
		'terms'                     => 'term_id',
	);
	foreach ( array_reverse( array_keys( $sets ), true ) as $table ) {
		if ( empty( $leak_created[ $table ] ) ) {
			continue;
		}
		$column = $sets[ $table ];
		foreach ( array_unique( $leak_created[ $table ] ) as $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Disposable rehearsal cleanup.
			$wpdb->delete( $db->get_table_name( $table ), array( $column => $id ) );
		}
	}
	foreach ( $leak_created['files'] ?? array() as $file ) {
		@unlink( $file );
	}
	$leak_created = array( 'files' => array() );
}

/** Collect one leak with its account, mode, place, marker and evidence. */
function leak_record( array &$leaks, string $account, string $mode, string $place, string $marker, string $shown ): void {
	$key = $account . '|' . $mode . '|' . $place . '|' . $marker;
	if ( isset( $leaks[ $key ] ) ) {
		return;
	}
	$leaks[ $key ] = array( $account, $mode, $place, $marker, preg_replace( '/\s+/', ' ', $shown ) ?? $shown );
}

/**
 * Short written list of pairs that are allowed to name a private work.
 *
 * Returns the reason for an allowed (account, route, marker), or null when the
 * answer must not contain the marker at all.
 */
function leak_allowed( string $account, string $route, string $marker ): ?string {
	if ( 'anna' === $account ) {
		return 'Anna owns every private work and text field in this rehearsal (ADR-0226).';
	}
	if ( 'zqxpublic' === $marker ) {
		return 'The ordinary public control work is visible to everybody who may read.';
	}
	if ( 'ben' === $account && 'zqxshared' === $marker ) {
		return 'Anna lent zqxshared to Ben by name (ADR-0226).';
	}
	if ( 'admin' === $account && in_array( $route, array( '/private-works', '/catalogue/export', '/catalogue/export/(?P<section>[a-z_]+)', '/source-checks/preview' ), true ) ) {
		return 'ADR-0226: the administrator sees private titles on request, in a full export and in the check for duplicates until they let themselves in.';
	}
	return null;
}

/** All the numeric leaf values in one answer, for the before/after count check. */
function leak_numbers( $value, string $prefix = '' ): array {
	$numbers = array();
	if ( is_int( $value ) || is_float( $value ) ) {
		$numbers[ $prefix ] = $value;
	} elseif ( is_array( $value ) ) {
		foreach ( $value as $key => $child ) {
			if ( is_string( $key ) && in_array( $key, array( 'id', 'slug', 'title', 'name', 'date_created', 'date_modified', 'expected_revision', 'revision', 'page', 'per_page' ), true ) ) {
				continue;
			}
			$numbers += leak_numbers( $child, '' === $prefix ? (string) $key : $prefix . '.' . $key );
		}
	}
	return $numbers;
}

/** Snapshot of the numbers Ben and Lib can see, including total headers. */
function leak_count_snapshot( array $browsers, array $ids, string $mode ): array {
	$jobs  = array();
	$paths = array(
		'/items?per_page=100',
		'/items/facets?per_page=100',
		'/items?status=pending&per_page=100',
		'/items?status=draft&per_page=100',
		'/authors?per_page=100',
		'/collections?per_page=100',
		'/taxonomies?per_page=100',
		'/taxonomies/content_category/terms?per_page=100',
		'/comments?status=pending&per_page=100',
		'/quick-filters',
		'/doctor',
		"/authors/{$ids['author']}",
		"/collections/{$ids['control_collection']}",
		"/taxonomies/content_category/terms/{$ids['term']}",
		'/catalogue/export',
	);
	foreach ( array( 'ben', 'lib' ) as $who ) {
		foreach ( $paths as $index => $path ) {
			$jobs[] = leak_rest_job( "{$who}|{$index}|{$mode}", $browsers[ $who ], 'GET', $path );
		}
	}
	$answers = leak_ask( $jobs );
	$snapshot = array();
	foreach ( $answers as $key => $answer ) {
		list( $who, $index, ) = explode( '|', $key );
		$data = json_decode( $answer['body'], true );
		$row  = is_array( $data ) ? leak_numbers( $data ) : array();
		if ( preg_match( '/^X-WP-Total:\s*(\d+)/mi', $answer['headers'], $total ) ) {
			$row['header.X-WP-Total'] = (int) $total[1];
		}
		$snapshot[ $who ][ $paths[ (int) $index ] ] = $row;
	}
	return $snapshot;
}

/** Collect all rows that step 5 must leave unchanged. */
function leak_work_state( array $ids ): string {
	global $wpdb;
	$db    = Free_Library_Database::instance();
	$state = array();
	foreach ( array( 'items', 'item_versions', 'comments', 'collections', 'authors', 'terms', 'shared_access', 'collection_relationships', 'version_toc_entries' ) as $table ) {
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY 1', $db->get_table_name( $table ) ), ARRAY_A );
		$state[ $table ] = is_array( $rows ) ? $rows : array();
	}
	return md5( (string) wp_json_encode( $state ) );
}

/** Build the concrete GET URLs for one route pattern from the private fixture. */
function leak_fill_route( string $pattern, array $ids ): array {
	$known = array(
		'id'             => array( $ids['item'], $ids['version'], $ids['collection'], $ids['author'], $ids['comment'], $ids['term'], $ids['public_item'] ),
		'item_id'        => array( $ids['item'], $ids['public_item'] ),
		'version_id'     => array( $ids['version'] ),
		'collection_id'  => array( $ids['collection'] ),
		'author_id'      => array( $ids['author'] ),
		'term_id'        => array( $ids['term'] ),
		'comment_id'     => array( $ids['comment'] ),
		'slug'           => array( $ids['item_slug'], $ids['collection_slug'], $ids['author_slug'], $ids['public_slug'] ),
		'object_id'      => array( $ids['item'] ),
		'taxonomy'       => array( 'content_category', 'type', 'collection_type' ),
		'type'           => array( 'item', 'version', 'pdf' ),
		'profile'        => array( 'thumbnail', 'og' ),
		'language'       => array( 'en' ),
		'section'        => array( 'items', 'authors', 'collections' ),
		'uuid'           => array( '00000000-0000-4000-8000-000000000000' ),
		'run'            => array( '00000000-0000-4000-8000-000000000000' ),
		'page'           => array( 1 ),
		'ref'            => array( 'item.' . $ids['item'] ),
		'check'          => array( 'urls' ),
	);
	$all = array( $pattern );
	foreach ( $known as $name => $values ) {
		$regex = '/\(\?P<' . $name . '>(?:[^()]|\([^()]*\))*\)/';
		if ( ! preg_match( $regex, $pattern ) ) {
			continue;
		}
		$next = array();
		foreach ( $all as $one ) {
			foreach ( $values as $value ) {
				$next[] = preg_replace( $regex, (string) $value, $one, 1 );
			}
		}
		$all = $next;
	}
	$all = array_values( array_unique( array_filter( $all, static fn( $one ) => ! str_contains( $one, '(?P<' ) ) ) );
	// A handful of instances per route is enough: the private ids and the public control.
	if ( count( $all ) > 3 ) {
		$kept    = array();
		$private = array_values( array_filter( $all, static fn( $one ) => (string) $ids['item'] === $one || str_contains( $one, (string) $ids['item'] ) || str_contains( $one, $ids['item_slug'] ) || str_contains( $one, (string) $ids['version'] ) || str_contains( $one, $ids['collection_slug'] ) || str_contains( $one, $ids['author_slug'] ) ) );
		$public  = array_values( array_filter( $all, static fn( $one ) => str_contains( $one, (string) $ids['public_item'] ) || str_contains( $one, $ids['public_slug'] ) ) );
		$kept    = array_slice( array_merge( array_slice( $private, 0, 2 ), array_slice( $public, 0, 1 ) ), 0, 3 );
		$all     = array_values( array_unique( $kept ) );
	}
	return $all;
}

/** Parameters that ask a question of a list, so each marker can be sent to them. */
function leak_search_params( array $args ): array {
	$names = array( 'search', 'q', 'term', 'query', 'author', 'isbn', 'author_search', 'title', 'keyword', 's' );
	$found = array_values( array_intersect( $names, array_keys( $args ) ) );
	return array_slice( $found, 0, 3 );
}

/**
 * The route index of free-library/v1, expanded into concrete HTTP jobs for one mode.
 * Answers the job list and the routes that could not be filled, with the reason.
 */
function leak_route_jobs( array $browsers, array $markers, array $ids, array &$unasked ): array {
	$server = rest_get_server();
	$jobs   = array();
	$query_jobs = array();
	foreach ( $server->get_routes( 'free-library/v1' ) as $pattern => $handlers ) {
		$get = null;
		foreach ( $handlers as $handler ) {
			if ( ! empty( $handler['methods']['GET'] ) ) {
				$get = $handler;
				break;
			}
		}
		if ( null === $get ) {
			continue;
		}
		$paths = leak_fill_route( $pattern, $ids );
		if ( array() === $paths ) {
			preg_match_all( '/\(\?P<([a-z_]+)>/', $pattern, $missing );
			$unasked[ $pattern ] = 'no value known for path parameter(s): ' . implode( ', ', array_unique( $missing[1] ) );
			continue;
		}
		$args   = is_array( $get['args'] ?? null ) ? $get['args'] : array();
		$search = leak_search_params( $args );
		foreach ( $browsers as $who => $browser ) {
			foreach ( $paths as $index => $path ) {
				$jobs[] = leak_rest_job( "sweep|{$who}|{$pattern}|{$index}", $browser, 'GET', $path );
			}
			if ( array() === $search && ! in_array( $pattern, array( '/items', '/items/facets', '/authors', '/collections', '/searches/items', '/searches/authors', '/searches/articles', '/tocs/entries', '/comments', '/digest', '/quick-filters', '/catalogue/export', '/catalogue/export/(?P<section>[a-z_]+)' ), true ) ) {
				continue;
			}
			$params = array() === $search ? array( 'search', 'q', 'term', 'query', 'author', 'isbn' ) : $search;
			if ( isset( $args['per_page'] ) ) {
				$params[] = 'per_page';
			}
			foreach ( $markers as $marker ) {
				$query = array();
				foreach ( $params as $param ) {
					$query[ $param ] = 'per_page' === $param ? '100' : $marker;
				}
				$path  = $paths[0];
				$url   = LEAK_SITE . '?rest_route=' . rawurlencode( LEAK_BASE . $path );
				$query_jobs[] = array(
					'key'     => "sweepq|{$who}|{$pattern}|{$marker}",
					'url'     => $url . '&' . http_build_query( $query ),
					'method'  => 'GET',
					'headers' => $browser->headers( false ),
					'body'    => null,
					'query'   => $query,
				);
			}
		}
	}
	return array( $jobs, $query_jobs );
}

/** Addresses the route index does not have: pages, feeds, OPDS, MCP, wp/v2, files. */
function leak_manual_jobs( array $browsers, array $markers, array $ids, string $mode ): array {
	$jobs  = array();
	$site  = LEAK_SITE . 'index.php';
	// Pages repeat what is looked for in headings, titles and addresses, so they are asked for the other word of the title.
	$qmark = LEAK_ASKED;
	$pages = array(
		'/library/',
		'/library/?q=' . rawurlencode( $qmark ),
		'/library/?search=' . rawurlencode( $qmark ),
		'/library/authors/',
		'/library/author/' . $ids['author_slug'] . '/',
		'/library/collections/',
		'/library/collection/' . $ids['collection_slug'] . '/',
		'/library/item/' . $ids['item_slug'] . '/',
		'/library/item/' . $ids['public_slug'] . '/',
		'/library/reader/' . $ids['version'] . '/',
		'/library/embed/',
		'/library/my-library/',
		'/library/manage/',
		'/?s=' . rawurlencode( $qmark ),
		'/?search=' . rawurlencode( $qmark ),
		'/?feed=rss2',
		'/?feed=rss2&s=' . rawurlencode( $qmark ),
		'/?feed=comments-rss2',
		'/library/feed/',
		'/wp-sitemap.xml',
		'/wp-json/wp/v2/search?search=' . rawurlencode( $qmark ),
		'/wp-json/wp/v2/posts?search=' . rawurlencode( $qmark ),
		'/wp-json/wp/v2/pages?search=' . rawurlencode( $qmark ),
		'/wp-json/wp/v2/users?search=' . rawurlencode( $qmark ),
		'/wp-json/wp/v2/comments?search=' . rawurlencode( $qmark ),
		'/wp-json/wp/v2/media?search=' . rawurlencode( $qmark ),
		'/wp-admin/admin-ajax.php?action=rest-nonce',
		'/wp-admin/admin-ajax.php',
		wp_upload_dir()['baseurl'] . '/free-library/' . $markers['filename'],
	);
	$rest = array(
		'/digest?days=3650',
		'/comments?status=pending&per_page=100',
		'/comments?item_id=' . $ids['item'],
		'/items?status=pending&per_page=100',
		'/items?status=draft&per_page=100',
		'/items?include=' . $ids['item'],
		'/items?parent_id=' . $ids['item'],
		'/items/' . $ids['item'],
		'/items/slug/' . $ids['item_slug'],
		'/media/items/' . $ids['item'] . '/cover/thumbnail',
		'/media/items/' . $ids['item'] . '/cover/og',
		'/downloads/item/' . $ids['item'],
		'/downloads/item/' . $ids['item'] . '/link',
		'/downloads/version/' . $ids['version'],
		'/reader/versions/' . $ids['version'],
		'/reader/assets/' . $ids['version'],
		'/tocs/versions/' . $ids['version'],
		'/tocs/entries?search=' . rawurlencode( $qmark ),
		'/searches/items?term=' . rawurlencode( $qmark ),
		'/searches/authors?term=' . rawurlencode( $qmark ),
		'/private-works',
		'/catalogue/export',
		'/doctor',
	);
	$opds = array(
		'/library/opds/',
		'/library/opds/auth.json',
		'/library/opds/all',
		'/library/opds/new',
		'/library/opds/authors',
		'/library/opds/collections',
		'/library/opds/topics',
		'/library/opds/collections/' . $ids['collection_slug'],
		'/library/opds/topics/' . $ids['term_slug'],
		'/library/opds/search?q=' . rawurlencode( $qmark ),
	);
	$mcp = array(
		array( 'method' => 'tools/list', 'params' => new stdClass() ),
		array( 'method' => 'tools/call', 'params' => array( 'name' => 'library_list', 'arguments' => array( 'resource' => 'items', 'params' => array( 'per_page' => 100 ) ) ) ),
		array( 'method' => 'tools/call', 'params' => array( 'name' => 'library_list', 'arguments' => array( 'resource' => 'authors', 'params' => array( 'per_page' => 100 ) ) ) ),
		array( 'method' => 'tools/call', 'params' => array( 'name' => 'library_search', 'arguments' => array( 'params' => array( 'term' => $qmark ) ) ) ),
		array( 'method' => 'tools/call', 'params' => array( 'name' => 'library_get', 'arguments' => array( 'resource' => 'item', 'id' => $ids['item'] ) ) ),
		array( 'method' => 'tools/call', 'params' => array( 'name' => 'library_get', 'arguments' => array( 'resource' => 'doctor' ) ) ),
	);
	foreach ( $browsers as $who => $browser ) {
		foreach ( $pages as $index => $path ) {
			$job          = leak_job( "manual|{$who}|page|{$index}", $browser, $site . $path );
			$job['route'] = 'page ' . $path;
			$jobs[]       = $job;
		}
		foreach ( $rest as $index => $route ) {
			$job          = leak_rest_job( "manual|{$who}|rest|{$index}", $browser, 'GET', $route );
			$job['route'] = $route;
			$jobs[]       = $job;
		}
		$app = '' === $browser->app_header() ? array() : array( $browser->app_header() );
		foreach ( $opds as $index => $path ) {
			$job          = leak_job( "manual|{$who}|opds|{$index}", $browser, $site . $path, 'GET', null, $app );
			$job['route'] = 'OPDS ' . $path;
			$jobs[]       = $job;
		}
		foreach ( $mcp as $index => $payload ) {
			$body = (string) wp_json_encode( array( 'jsonrpc' => '2.0', 'id' => $index + 1 ) + $payload );
			$jobs[] = array(
				'key'     => "manual|{$who}|mcp|{$index}",
				'url'     => LEAK_SITE . '?rest_route=' . rawurlencode( LEAK_BASE . '/mcp' ),
				'method'  => 'POST',
				'headers' => array_merge( $browser->headers( false ), $app, array( 'Accept: application/json, text/event-stream' ) ),
				'body'    => $body,
				'query'   => array(),
				'route'   => 'MCP ' . ( is_array( $payload['params'] ?? null ) ? ( $payload['params']['name'] ?? $payload['method'] ) : $payload['method'] ),
			);
		}
	}
	// Follow the sitemap index to the individual sitemaps, if WordPress offers them.
	$index = leak_ask( array( leak_job( 'sitemap-index', $browsers['visitor'], $site . '/wp-sitemap.xml' ) ) );
	preg_match_all( '#<loc>([^<]*sitemap[^<]*)</loc>#i', $index['sitemap-index']['body'], $locs );
	foreach ( array_slice( array_unique( $locs[1] ), 0, 12 ) as $index => $loc ) {
		$jobs[] = leak_job( "manual|visitor|sitemap|{$index}", $browsers['visitor'], html_entity_decode( $loc, ENT_QUOTES ) );
	}
	return $jobs;
}

/** Exact 403 beside 404 on every route with an id, writing routes included. */
function leak_id_jobs( array $browsers, array $ids, array &$unasked, array &$id_routes ): array {
	$server = rest_get_server();
	$jobs   = array();
	foreach ( $server->get_routes( 'free-library/v1' ) as $pattern => $handlers ) {
		if ( ! preg_match( '/\(\?P<(id|item_id|version_id|collection_id|author_id|comment_id|version)>/', $pattern ) ) {
			continue;
		}
		$methods = array();
		foreach ( $handlers as $handler ) {
			foreach ( array_keys( $handler['methods'] ?? array() ) as $method ) {
				$method = strtoupper( $method );
				if ( in_array( $method, array( 'GET', 'POST', 'PUT', 'PATCH', 'DELETE' ), true ) ) {
					$methods[ $method ] = true;
				}
			}
		}
		$chosen = $ids['item'];
		if ( str_contains( $pattern, '/collections/' ) ) {
			$chosen = $ids['collection'];
		} elseif ( str_contains( $pattern, '/authors/' ) ) {
			$chosen = $ids['author'];
		} elseif ( str_contains( $pattern, '/comments/' ) ) {
			$chosen = $ids['comment'];
		} elseif ( str_contains( $pattern, '/versions/' ) ) {
			$chosen = $ids['version'];
		}
		$regex   = '/\(\?P<(?:id|item_id|version_id|collection_id|author_id|comment_id|version)>(?:[^()]|\([^()]*\))*\)/';
		$private = preg_replace( $regex, (string) $chosen, $pattern );
		$missing = preg_replace( $regex, (string) LEAK_GONE, $pattern );
		foreach ( array( 'type' => 'item', 'profile' => 'thumbnail', 'language' => 'en', 'taxonomy' => 'content_category', 'kind' => 'app' ) as $name => $value ) {
			$filler = '/\(\?P<' . $name . '>(?:[^()]|\([^()]*\))*\)/';
			$private = preg_replace( $filler, $value, (string) $private );
			$missing = preg_replace( $filler, $value, (string) $missing );
		}
		if ( null === $private || null === $missing || str_contains( $missing, '(?P<' ) || str_contains( $private, '(?P<' ) ) {
			preg_match_all( '/\(\?P<([a-z_]+)>/', $pattern, $left );
			$unasked[ $pattern ] = 'no value known for path parameter(s): ' . implode( ', ', array_unique( $left[1] ) );
			continue;
		}
		$id_routes[ $pattern ] = array_keys( $methods );
		foreach ( $browsers as $who => $browser ) {
			if ( in_array( $who, array( 'anna', 'admin' ), true ) ) {
				continue;
			}
			foreach ( array_keys( $methods ) as $method ) {
				$body = in_array( $method, array( 'POST', 'PUT', 'PATCH', 'DELETE' ), true ) ? '{}' : null;
				$jobs[] = leak_rest_job( "id|{$who}|{$pattern}|{$method}|private", $browser, $method, $private, $body );
				$jobs[] = leak_rest_job( "id|{$who}|{$pattern}|{$method}|gone", $browser, $method, (string) $missing, $body );
			}
		}
	}
	return $jobs;
}

/** Check one mode: numbers, sweep, hand addresses, 403/404, and the other direction. */
function leak_mode( string $mode, array $browsers, array $markers, array $ids, array &$leaks, array &$unasked, array &$stats ): void {
	$forbidden = $markers;
	unset( $forbidden['public'] );
	$before = leak_count_snapshot( $browsers, $ids, $mode );

	list( $route_jobs, $query_jobs ) = leak_route_jobs( $browsers, $markers, $ids, $unasked );
	$jobs = array_merge( $route_jobs, $query_jobs, leak_manual_jobs( $browsers, $markers, $ids, $mode ) );
	$answers = leak_ask( $jobs );
	$stats['asked'] += count( $answers );

	$seen_public = array();
	foreach ( $answers as $key => $answer ) {
		$parts = explode( '|', $key );
		if ( 'sitemap-index' === $key ) {
			continue;
		}
		$who   = $parts[1] ?? '';
		$route = '' !== $answer['route'] ? $answer['route'] : ( $parts[2] ?? '' );
		$place = $route;
		if ( 'sweepq' === $parts[0] ) {
			$place = $parts[2] . '?' . http_build_query( $answer['query'] );
		}
		$found = leak_find( $answer['headers'], $answer['body'], $answer['query'], array_merge( array_values( $forbidden ), array( 'zqxpublic' ) ), $answer['url'] );
		if ( null === $found ) {
			continue;
		}
		list( $marker, $shown ) = $found;
		if ( 'zqxpublic' === $marker ) {
			$seen_public[ $who ] = true;
			continue;
		}
		$reason = leak_allowed( $who, str_starts_with( $route, '/' ) ? $route : ( $parts[2] ?? '' ), $marker );
		if ( null !== $reason ) {
			++$stats['allowed'];
			continue;
		}
		leak_record( $leaks, $who, $mode, $place, $marker, $shown );
	}
	foreach ( array( 'ben', 'cleo', 'lib', 'admin' ) as $who ) {
		leak_assert( isset( $seen_public[ $who ] ), "the public control was not seen by {$who} in {$mode}" );
	}

	// Step 5: the same status and code as a nonexistent id, and no mutation.
	$id_routes = array();
	$id_jobs = leak_id_jobs( $browsers, $ids, $unasked, $id_routes );
	$before_state = leak_work_state( $ids );
	$id_answers = leak_ask( $id_jobs );
	$stats['asked'] += count( $id_answers );
	$stats['id_routes'] = count( $id_routes );
	foreach ( $id_answers as $key => $answer ) {
		if ( ! str_ends_with( $key, '|private' ) ) {
			continue;
		}
		$base = substr( $key, 0, -strlen( '|private' ) );
		$other = $id_answers[ $base . '|gone' ] ?? null;
		if ( null === $other ) {
			continue;
		}
		list( $kind, $who, $pattern, $method, ) = explode( '|', $base );
		$mine = json_decode( $answer['body'], true );
		$none = json_decode( $other['body'], true );
		$code_a = is_array( $mine ) ? (string) ( $mine['code'] ?? '' ) : '';
		$code_b = is_array( $none ) ? (string) ( $none['code'] ?? '' ) : '';
		if ( $answer['status'] !== $other['status'] || $code_a !== $code_b ) {
			leak_record( $leaks, $who, $mode, "{$method} {$pattern}", 'status/code', "private={$answer['status']} {$code_a}, missing={$other['status']} {$code_b}" );
		}
	}
	leak_assert( $before_state === leak_work_state( $ids ), "the private work changed during the 403/404 comparison in {$mode}" );

	$after = leak_count_snapshot( $browsers, $ids, $mode );
	foreach ( array( 'ben', 'lib' ) as $who ) {
		if ( $before[ $who ] !== $after[ $who ] ) {
			foreach ( $before[ $who ] as $place => $numbers ) {
				if ( ( $numbers ?? array() ) !== ( $after[ $who ][ $place ] ?? array() ) ) {
					leak_record( $leaks, $who, $mode, "numbers: {$place}", 'count', 'before=' . wp_json_encode( $numbers ) . ' after=' . wp_json_encode( $after[ $who ][ $place ] ?? null ) );
				}
			}
			foreach ( $after[ $who ] as $place => $numbers ) {
				if ( ! isset( $before[ $who ][ $place ] ) ) {
					leak_record( $leaks, $who, $mode, "numbers: {$place}", 'count', 'after=' . wp_json_encode( $numbers ) );
				}
			}
		}
	}

	// Step 7: Anna finds all of it herself; Ben finds zqxshared and nothing else.
	$own_routes = array(
		'/items?per_page=100',
		'/items?status=draft&per_page=100',
		'/items?status=pending&per_page=100',
		'/items?whose=mine&per_page=100',
		'/items?whose=shared&per_page=100',
		'/items?collections=' . $ids['collection'] . '&per_page=100',
		'/items/' . $ids['item'],
		'/items/' . $ids['item'] . '/outline',
		'/collections?per_page=100',
		'/collections/' . $ids['collection'],
		'/authors?per_page=100',
		'/authors/' . $ids['author_slug'],
		'/taxonomies/content_category/terms?per_page=100',
		'/comments?item_id=' . $ids['item'],
		'/comments?status=pending&per_page=100',
		'/tocs/versions/' . $ids['version'],
		'/tocs/entries?search=' . rawurlencode( $markers['chapter'] ),
		'/reader/versions/' . $ids['version'],
	);
	$check_jobs = array();
	foreach ( array( 'anna', 'ben' ) as $who ) {
		foreach ( $own_routes as $index => $route ) {
			$check_jobs[] = leak_rest_job( "direction|{$who}|{$index}", $browsers[ $who ], 'GET', $route );
		}
		foreach ( $markers as $key => $marker ) {
			if ( 'public' !== $key ) {
				$check_jobs[] = leak_rest_job( "directionq|{$who}|{$key}", $browsers[ $who ], 'GET', '/items?search=' . rawurlencode( $marker ) . '&per_page=100' );
			}
		}
	}
	$direction = leak_ask( $check_jobs );
	$anna_body = '';
	$ben_body  = '';
	$ben_forbidden = array_values( array_diff( array_values( $markers ), array( 'zqxshared', 'zqxpublic' ) ) );
	foreach ( $direction as $key => $answer ) {
		if ( str_starts_with( $key, 'direction|anna|' ) ) {
			$anna_body .= "\n" . $answer['body'];
		} elseif ( str_starts_with( $key, 'direction|ben|' ) || str_starts_with( $key, 'directionq|ben|' ) ) {
			$ben_body .= "\n" . $answer['body'];
			$found = leak_find( $answer['headers'], $answer['body'], $answer['query'] ?? array(), $ben_forbidden );
			if ( null !== $found ) {
				leak_record( $leaks, 'ben', $mode, 'step 7: ' . $key, $found[0], $found[1] );
			}
		}
	}
	$anna_seen = array();
	foreach ( $markers as $marker ) {
		if ( str_contains( $anna_body, $marker ) ) {
			$anna_seen[] = $marker;
		}
	}
	$missing = array_values( array_diff( array_values( $markers ), $anna_seen ) );
	leak_assert( array() === $missing, 'Anna cannot find all of her own private data in ' . $mode, $missing );
	leak_assert( str_contains( $ben_body, 'zqxshared' ), "Ben cannot find zqxshared in {$mode}" );
}

// ---------------------------------------------------------------------------
// Setup
// ---------------------------------------------------------------------------
global $wpdb, $leak_created;
$leak_created = array( 'files' => array() );
$db           = Free_Library_Database::instance();

update_option( 'free_library_own_works', 'on' );
update_option( 'free_library_comments', 'approval' );
update_option( 'free_library_localization_enabled', true );
update_option( 'free_library_variant_player_enabled', true );
update_option( 'free_library_reading_apps_enabled', true );
update_option( 'free_library_comment_policy', 'members' );

$password = static fn( string $name ): string => 'Leak' . $name . 'Pass2026!';
$make_user = static function ( string $login, string $role ) use ( $password ): int {
	global $wpdb;
	$exists = get_user_by( 'login', $login );
	$id = $exists ? (int) $exists->ID : (int) wp_insert_user(
		array(
			'user_login' => $login,
			'user_pass'  => $password( ucfirst( $login ) ),
			'user_email' => $login . '@example.invalid',
			'role'       => $role,
		)
	);
	leak_assert( $id > 0, "the account {$login} is there", $wpdb->last_error );
	return $id;
};
$users = array(
	'anna'  => $make_user( 'leak_anna', 'contributor' ),
	'ben'   => $make_user( 'leak_ben', 'contributor' ),
	'cleo'  => $make_user( 'leak_cleo', 'subscriber' ),
	'lib'   => $make_user( 'leak_lib', 'editor' ),
	'admin' => $make_user( 'leak_admin', 'administrator' ),
);

$browsers = array();
$apps     = array();
foreach ( $users as $who => $id ) {
	$browser = new Leak_Browser( $who );
	$browser->log_in( 'leak_' . $who, $password( ucfirst( 'leak_' . $who ) ) );
	leak_assert( $browser->is_in(), "{$who} has a session" );
	$apps[ $who ] = WP_Application_Passwords::create_new_application_password( $id, array( 'name' => 'Private titles rehearsal' ) )[0];
	leak_assert( is_string( $apps[ $who ] ), "{$who} has an application password" );
	$browser->use_app_password( 'leak_' . $who, $apps[ $who ] );
	$browsers[ $who ] = $browser;
}
$visitor = new Leak_Browser( 'visitor' );
$browsers['visitor'] = $visitor;

// The public control work and one public shelf for Cleo's ADR-0220 limit.
$control_collection = $browsers['admin']->ok( 'POST', '/collections', array( 'title' => 'zqxcontrol', 'visibility' => 'public' ), 201 );
$control_item       = $browsers['admin']->ok(
	'POST',
	'/items',
	array(
		'title'        => 'zqxpublic',
		'description'  => 'An ordinary public work, so that an empty answer is not mistaken for a pass.',
		'type_term_id' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT term_id FROM %i WHERE taxonomy = %s AND is_subsidiary = 0 AND show_in_catalogue = 1 ORDER BY term_id LIMIT 1', Free_Library_Database::instance()->get_table_name( 'terms' ), 'type' ) ),
		'status'     => 'publish',
		'visibility' => 'public',
		'collections' => array( (int) $control_collection['id'] ),
	),
	201
);
leak_assert( Free_Library_Account_Reach::set( $users['cleo'], array( 'collections' => array( (int) $control_collection['id'] ), 'categories' => array() ) ), 'Cleo has an ADR-0220 limit of one collection' );

$markers = array(
	'title'       => 'zqxtitle',
	'author'      => 'zqxauthor',
	'publisher'   => 'zqxpublisher',
	'tag'         => 'zqxtag',
	'series'      => 'zqxseries',
	'isbn'        => '9780000000002',
	'filename'    => 'zqxfilename.pdf',
	'chapter'     => 'zqxchapter',
	'description' => 'zqxdescription',
	'shelf'       => 'zqxshelf',
	'volume'      => 'zqxvolume',
	'draft'       => 'zqxdraft',
	'comment'     => 'zqxcomment',
	'pending'     => 'zqxpending',
	'shared'      => 'zqxshared',
	'public'      => 'zqxpublic',
);

$leaks   = array();
$unasked = array();
$stats   = array( 'asked' => 0, 'allowed' => 0, 'id_routes' => 0 );

foreach ( array( 'closed' => 'members_only', 'open' => 'public' ) as $mode => $visibility ) {
	update_option( 'free_library_catalogue_visibility', $visibility );
	update_option( 'free_library_access_visibility', $visibility );
	wp_cache_flush();

	// Step 2: as Anna, over REST with her own cookies and nonce.
	$anna = $browsers['anna'];
	$shelf = $anna->ok( 'POST', '/collections', array( 'title' => $markers['shelf'], 'visibility' => 'private' ), 201 );
	$author_id = leak_row( 'authors', array( 'name' => $markers['author'], 'slug' => 'zqxauthor', 'author_type' => 'custom', 'entity_type' => 'person', 'date_created' => current_time( 'mysql', true ), 'date_modified' => current_time( 'mysql', true ) ) );
	$term_id   = leak_row( 'terms', array( 'taxonomy' => 'content_category', 'name' => $markers['series'], 'slug' => 'zqxseries', 'description' => 'A private series of one account.' ) );
	$type_id   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT term_id FROM %i WHERE taxonomy = %s AND is_subsidiary = 0 AND show_in_catalogue = 1 ORDER BY term_id LIMIT 1', $db->get_table_name( 'terms' ), 'type' ) );
	leak_assert( $type_id > 0, 'there is a type shown in the catalogue' );
	$anna_item = static fn( array $fields ): array => $anna->ok( 'POST', '/items', $fields + array( 'type_term_id' => $type_id, 'access_level' => 'default' ), 201 );

	// A file of her own, sent as the form sends it. Whoever only reads sends none, and nobody uses what another has sent.
	$sent = (string) tempnam( sys_get_temp_dir(), 'own' );
	file_put_contents( $sent, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n" );
	$form = array( 'file' => new CURLFile( $sent, 'application/pdf', $markers['filename'] ) );
	leak_assert( 403 === $browsers['cleo']->rest( 'POST', '/uploads/file', $form )[0], 'whoever only reads uploads nothing' );
	$own_file = (int) $anna->ok( 'POST', '/uploads/file', $form )['file_id'];
	$taken    = $browsers['ben']->rest( 'POST', '/items', array( 'title' => 'zqxtaken', 'type_term_id' => $type_id, 'visibility' => 'private', 'versions' => array( array( 'id' => $own_file ) ) ) );
	leak_assert( 403 === $taken[0], 'Ben cannot use what Anna has uploaded', $taken );
	$private = $anna_item(
		array(
			'versions'        => array( array( 'id' => $own_file ) ),
			'title'           => $markers['title'] . ' ' . LEAK_ASKED,
			'description'     => $markers['description'],
			'publisher'       => $markers['publisher'],
			'identifier_1'    => $markers['isbn'],
			'tags'            => array( $markers['tag'] ),
			'container_title' => $markers['series'],
			'authors'         => array( array( 'author_id' => $author_id, 'role' => 'author' ) ),
			'collections'     => array( (int) $shelf['id'] ),
			'taxonomies'      => array( 'content_category' => array( $term_id ) ),
			'status'          => 'publish',
			'visibility'      => 'private',
			'is_unlisted'     => true,
		)
	);
	$private_id = (int) $private['id'];
	$private_row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $db->get_table_name( 'items' ), $private_id ), ARRAY_A );
	leak_assert( is_array( $private_row ) && 'private' === $private_row['visibility'] && (int) $private_row['author_id'] === $users['anna'] && $markers['title'] . ' ' . LEAK_ASKED === $private_row['title'], 'Anna owns a private work', $private_row );
	$own_read = $anna->rest( 'GET', "/items/{$private_id}" );
	leak_assert( 200 === $own_read[0] && str_contains( (string) wp_json_encode( $own_read[1] ), $markers['title'] ), 'Anna reads her own private work', array_merge( array( 'single' => $own_read ), array( 'list' => $anna->rest( 'GET', '/items?per_page=100' )[0] ) ) );
	foreach ( array( 'anna' => 200, 'ben' => 403, 'cleo' => 403, 'lib' => 403, 'admin' => 403 ) as $who => $expected ) {
		$fetched = $browsers[ $who ]->rest( 'GET', "/downloads/version/{$own_file}/link" );
		leak_assert( $expected === $fetched[0], "{$who} gets {$expected} for Anna's own file", $fetched );
	}
	$found = $anna->ok( 'GET', '/searches/items?term=' . LEAK_ASKED );
	leak_assert( str_contains( (string) wp_json_encode( $found ), $markers['title'] ), 'Anna finds it by the word that the pages are asked for', $found );
	// The same marker in the plain item_author column as well as the canonical relation.
	$wpdb->update( $db->get_table_name( 'items' ), array( 'item_author' => $markers['author'] ), array( 'id' => $private_id ) );

	// A file under local storage with the filename marker and the chapter in its contents.
	$uploads  = wp_upload_dir();
	$folder   = trailingslashit( $uploads['basedir'] ) . 'free-library/';
	if ( ! is_dir( $folder ) ) {
		wp_mkdir_p( $folder );
	}
	$filename = $folder . $markers['filename'];
	file_put_contents( $filename, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n" . $markers['chapter'] . "\n%%EOF\n" );
	@chown( $filename, 'www-data' );
	$leak_created['files'][] = $filename;
	$version_id = leak_row(
		'item_versions',
		array(
			'item_id'           => $private_id,
			'author_id'         => $users['anna'],
			'file_type'         => 'pdf',
			'source_type'       => 'local_file',
			'source_value'      => $markers['filename'],
			'original_filename' => $markers['filename'],
			'is_primary'        => 1,
			'readiness_status'  => 'ready',
			'date_created'      => current_time( 'mysql', true ),
		)
	);
	// The chapter in the contents list, written over REST as Anna and published.
	$toc_entries = array(
		array(
			'label'  => $markers['chapter'],
			'target' => array( 'type' => 'pdf', 'page' => 1 ),
		),
	);
	$toc_draft = $anna->ok(
		'POST',
		"/tocs/versions/{$version_id}/draft",
		array( 'expected_revision' => 0, 'source_kind' => 'manual', 'entries' => $toc_entries ),
		200
	);
	$anna->ok( 'POST', "/tocs/versions/{$version_id}/publish", array( 'expected_revision' => (int) ( $toc_draft['content_revision'] ?? 1 ) ), 200 );

	// One waiting comment by Anna on her private work, with comments set to approval.
	$comment = $anna->ok( 'POST', '/comments', array( 'item_id' => $private_id, 'content' => $markers['comment'], 'type' => 'comment' ), 201 );
	leak_assert( 'pending' === ( $comment['status'] ?? '' ), 'Anna\'s comment waits for approval', $comment );
	$comment_id = (int) $comment['id'];

	$draft   = $anna_item( array( 'title' => $markers['draft'], 'status' => 'draft', 'visibility' => 'private', 'is_unlisted' => true ) );
	$pending = $anna_item( array( 'title' => $markers['pending'], 'status' => 'pending', 'visibility' => 'private', 'is_unlisted' => true ) );
	$volume  = $anna_item( array( 'title' => $markers['volume'], 'status' => 'publish', 'visibility' => 'private', 'is_unlisted' => true ) );
	$part    = $anna_item( array( 'title' => $markers['volume'] . '-part', 'parent_id' => (int) $volume['id'], 'part_detail_1' => $markers['volume'], 'status' => 'publish', 'visibility' => 'private', 'is_unlisted' => true ) );
	$shared  = $anna_item( array( 'title' => $markers['shared'], 'status' => 'publish', 'visibility' => 'private', 'is_unlisted' => true ) );
	$anna->ok( 'POST', "/items/{$shared['id']}/share", array( 'user_ids' => array( $users['ben'] ) ) );
	foreach ( array( $private_id, (int) $draft['id'], (int) $pending['id'], (int) $volume['id'], (int) $part['id'], (int) $shared['id'] ) as $made ) {
		$leak_created['items'][] = $made;
	}
	$leak_created['collections'][] = (int) $shelf['id'];
	$leak_created['comments'][]    = $comment_id;

	$ids = array(
		'item'                => $private_id,
		'item_slug'           => (string) $private_row['slug'],
		'version'             => $version_id,
		'collection'          => (int) $shelf['id'],
		'collection_slug'     => (string) $shelf['slug'],
		'control_collection'  => (int) $control_collection['id'],
		'author'              => $author_id,
		'author_slug'         => 'zqxauthor',
		'comment'             => $comment_id,
		'term'                => $term_id,
		'term_slug'           => 'zqxseries',
		'public_item'         => (int) $control_item['id'],
		'public_slug'         => (string) $control_item['slug'],
	);

	leak_mode( $mode, $browsers, $markers, $ids, $leaks, $unasked, $stats );
	leak_clean();
}

printf(
	"Private titles rehearsal: %d requests, %d id routes, %d allowed answers, %d leaks, %d unasked routes.\n",
	$stats['asked'],
	$stats['id_routes'],
	$stats['allowed'],
	count( $leaks ),
	count( $unasked )
);
echo "LEAKS:\n";
if ( array() === $leaks ) {
	echo "none\n";
} else {
	echo "| account | library | route or page | marker | what it shows |\n";
	echo "| --- | --- | --- | --- | --- |\n";
	foreach ( array_values( $leaks ) as $leak ) {
		printf( '| %s | %s | %s | %s | %s |' . "\n", $leak[0], $leak[1], str_replace( '|', '\\|', $leak[2] ), $leak[3], str_replace( '|', '\\|', substr( $leak[4], 0, 200 ) ) );
	}
}
echo "UNASKED:\n";
if ( array() === $unasked ) {
	echo "none\n";
} else {
	foreach ( $unasked as $route => $reason ) {
		printf( "- %s: %s\n", $route, $reason );
	}
}
echo "ALLOWED:\n";
echo "- anna, every route: owns every private work and text field here (ADR-0226).\n";
echo "- every account, zqxpublic: ordinary public control work.\n";
echo "- ben, zqxshared: lent by name (ADR-0226).\n";
echo "- admin, /private-works, /catalogue/export, /catalogue/export/{section}, /source-checks/preview: ADR-0226 titles on request, full export and duplicate check until they let themselves in.\n";
if ( array() !== $leaks ) {
	exit( 1 );
}
echo "Private titles rehearsal passed.\n";
