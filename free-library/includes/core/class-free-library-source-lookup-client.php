<?php
/**
 * One lookup of a DOI or an ISBN at a public service.
 *
 * Only the identifier is sent. A DOI goes to doi.org, which answers with the
 * record of the agency that registered it; an ISBN goes through the book
 * metadata service the editor uses. Whatever comes back is checked and cut to
 * a plain record.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_File_Metadata', false ) ) {
	require_once __DIR__ . '/class-free-library-source-file-metadata.php';
}

/**
 * Ask a service and normalise its answer.
 */
final class Free_Library_Source_Lookup_Client {
	/** Where a DOI is resolved. */
	const RESOLVER = 'https://doi.org/';
	/** The record format asked for. */
	const ACCEPT = 'application/vnd.citationstyles.csl+json';
	/** Redirects followed for one DOI. */
	const MAX_REDIRECTS = 5;
	/** Largest answer taken. */
	const MAX_BYTES = 1048576;
	/** Seconds between two requests to one service. */
	const SPACING_SECONDS = 1.0;
	/** Seconds one request may take. */
	const TIMEOUT = 10;
	/** Seconds to stay away when a busy service names no time. */
	const DEFAULT_WAIT = 60;
	/** Most seconds to stay away, the longest a job can be put off. */
	const MAX_WAIT = 30 * 86400;

	/**
	 * Guarded HTTP port.
	 *
	 * @var Free_Library_Source_HTTP_Port
	 */
	private $http;

	/**
	 * Book metadata service.
	 *
	 * @var object
	 */
	private $books;

	/**
	 * Waits until a service may be asked again; called before every request.
	 *
	 * @var callable(string):void
	 */
	private $pacer;

	/**
	 * Capture the ports.
	 *
	 * @param Free_Library_Source_HTTP_Port $http  Guarded HTTP port.
	 * @param object                        $books Free_Library_Book_Metadata_Service.
	 * @param callable(string):void         $pacer Called with `doi` or `isbn` before every request.
	 */
	public function __construct( Free_Library_Source_HTTP_Port $http, object $books, callable $pacer ) {
		$this->http  = $http;
		$this->books = $books;
		$this->pacer = $pacer;
	}

	/**
	 * A pacer that leaves at least a second between two requests to one service.
	 *
	 * The first request of a process waits too: the slice before may have just asked.
	 *
	 * @param callable():float     $clock Unix seconds.
	 * @param callable(float):void $sleep Waits that many seconds.
	 * @return callable(string):void
	 */
	public static function pacer( callable $clock, callable $sleep ): callable {
		$last = array();
		return static function ( string $service ) use ( $clock, $sleep, &$last ): void {
			$left = self::SPACING_SECONDS - ( $clock() - ( $last[ $service ] ?? $clock() ) );
			if ( $left > 0 ) {
				$sleep( $left );
			}
			$last[ $service ] = $clock();
		};
	}

	/**
	 * Look one identifier up.
	 *
	 * @param string $kind       doi or isbn.
	 * @param string $identifier Normalised identifier.
	 * @return array{state:string,record:array<string,mixed>|null,provider:string,wait:int}
	 *         state is found, not_found, failed or busy; `wait` is how long to stay away, 0 when not asked to.
	 */
	public function lookup( string $kind, string $identifier ): array {
		try {
			return 'doi' === $kind ? $this->doi( $identifier ) : $this->isbn( $identifier );
		} catch ( Throwable $exception ) {
			return self::answer( 'failed', 'doi' === $kind ? 'doi' : 'openlibrary' );
		}
	}

	/**
	 * Resolve a DOI, following redirects to HTTPS addresses only.
	 *
	 * @param string $doi DOI.
	 * @return array{state:string,record:array<string,mixed>|null,provider:string,wait:int}
	 */
	private function doi( string $doi ): array {
		$url = self::RESOLVER . implode( '/', array_map( 'rawurlencode', explode( '/', $doi ) ) );
		for ( $hop = 0; $hop <= self::MAX_REDIRECTS; $hop++ ) {
			call_user_func( $this->pacer, 'doi' );
			$response = $this->http->request(
				'GET',
				$url,
				array(
					'headers'   => array( 'Accept' => self::ACCEPT ),
					'timeout'   => self::TIMEOUT,
					'max_bytes' => self::MAX_BYTES,
				)
			);
			if ( 'answered' !== ( $response['state'] ?? null ) ) {
				break;
			}
			$status = (int) $response['status'];
			if ( in_array( $status, array( 301, 302, 303, 307, 308 ), true ) ) {
				$url = self::location( $url, (string) ( $response['headers']['location'] ?? '' ) );
				if ( null === $url ) {
					break;
				}
				continue;
			}
			if ( 429 === $status || 503 === $status ) {
				return self::answer( 'busy', 'doi', null, self::wait( (string) ( $response['headers']['retry-after'] ?? '' ) ) );
			}
			// No record for this DOI, or none in a form that can be read.
			if ( 404 === $status || 406 === $status || 410 === $status ) {
				return self::answer( 'not_found', 'doi' );
			}
			$data = 200 === $status ? json_decode( (string) ( $response['body'] ?? '' ), true ) : null;
			// A record of another DOI is no answer.
			if ( ! is_array( $data ) || ! is_string( $data['DOI'] ?? null ) || 0 !== strcasecmp( $data['DOI'], $doi ) ) {
				break;
			}
			$record = self::from_csl( $data );
			return null === $record ? self::answer( 'failed', 'doi' ) : self::answer( 'found', 'doi', $record );
		}
		return self::answer( 'failed', 'doi' );
	}

	/**
	 * Ask the book metadata service for an ISBN.
	 *
	 * @param string $isbn ISBN.
	 * @return array{state:string,record:array<string,mixed>|null,provider:string,wait:int}
	 */
	private function isbn( string $isbn ): array {
		$this->books->set_pacer(
			function (): void {
				call_user_func( $this->pacer, 'isbn' );
			}
		);
		$result    = $this->books->lookup_identity_by_isbn( $isbn );
		$throttled = $this->books->throttled();
		$wait      = null === $throttled ? 0 : self::wait( (string) $throttled['retry_after'] );
		if ( is_array( $result ) ) {
			$record   = self::record(
				array(
					'title'     => $result['title'] ?? null,
					'subtitle'  => $result['subtitle'] ?? null,
					'authors'   => $result['author_names'] ?? null,
					'published' => self::written_date( $result['publication_date'] ?? null ),
					'language'  => $result['language'] ?? null,
					'publisher' => $result['publisher'] ?? null,
					'type'      => 'book',
				)
			);
			$provider = 'google' === ( $result['provider'] ?? null ) ? 'google' : 'openlibrary';
			return null === $record ? self::answer( 'failed', $provider, null, $wait ) : self::answer( 'found', $provider, $record, $wait );
		}
		if ( $wait > 0 ) {
			return self::answer( 'busy', 'openlibrary', null, $wait );
		}
		return self::answer( is_wp_error( $result ) && 'not_found' === $result->get_error_code() ? 'not_found' : 'failed', 'openlibrary' );
	}

	/**
	 * The next address of a redirect, or null when it may not be followed.
	 *
	 * @param string $from     Address asked.
	 * @param string $location Location header.
	 */
	private static function location( string $from, string $location ): ?string {
		if ( str_starts_with( $location, '/' ) && ! str_starts_with( $location, '//' ) ) {
			$parts    = wp_parse_url( $from );
			$location = 'https://' . ( $parts['host'] ?? '' ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' ) . $location;
		}
		return str_starts_with( $location, 'https://' ) ? $location : null;
	}

	/**
	 * Seconds that a Retry-After header asks for.
	 *
	 * @param string $header Seconds or a date.
	 */
	public static function wait( string $header ): int {
		if ( 1 === preg_match( '/^[0-9]{1,9}$/D', $header ) ) {
			$seconds = (int) $header;
		} else {
			$time    = '' === $header ? false : strtotime( $header );
			$seconds = false === $time ? self::DEFAULT_WAIT : $time - time();
		}
		return max( 1, min( self::MAX_WAIT, $seconds ) );
	}

	/**
	 * Read a CSL JSON record, as Crossref and DataCite send it.
	 *
	 * @param array<array-key,mixed> $data Decoded answer.
	 * @return array<string,mixed>|null Null without a title.
	 */
	private static function from_csl( array $data ): ?array {
		$first   = static fn( $value ) => is_array( $value ) ? reset( $value ) : $value;
		$authors = array();
		foreach ( is_array( $data['author'] ?? null ) ? $data['author'] : array() as $author ) {
			if ( ! is_array( $author ) ) {
				continue;
			}
			$name = is_string( $author['literal'] ?? null ) ? $author['literal'] : ( is_string( $author['name'] ?? null ) ? $author['name'] : '' );
			if ( is_string( $author['family'] ?? null ) ) {
				$name = trim( ( is_string( $author['given'] ?? null ) ? $author['given'] . ' ' : '' ) . $author['family'] );
			}
			$authors[] = $name;
		}
		$parts = $data['issued']['date-parts'][0] ?? null;
		$date  = '';
		if ( is_array( $parts ) && is_numeric( $parts[0] ?? null ) && (int) $parts[0] >= 1000 && (int) $parts[0] <= 2999 ) {
			$date = (string) (int) $parts[0];
			foreach ( array(
				1 => 12,
				2 => 31,
			) as $index => $most ) {
				if ( ! is_numeric( $parts[ $index ] ?? null ) || (int) $parts[ $index ] < 1 || (int) $parts[ $index ] > $most ) {
					break;
				}
				$date .= sprintf( '-%02d', (int) $parts[ $index ] );
			}
		}
		return self::record(
			array(
				'title'     => $first( $data['title'] ?? null ),
				'subtitle'  => $first( $data['subtitle'] ?? null ),
				'authors'   => $authors,
				'published' => $date,
				'language'  => $data['language'] ?? null,
				'publisher' => $data['publisher'] ?? null,
				'container' => $first( $data['container-title'] ?? null ),
				'type'      => $data['type'] ?? null,
			)
		);
	}

	/**
	 * A date as a book catalogue writes it ("3 January 2017", "Jan 2017", "1988"), as YYYY, YYYY-MM or YYYY-MM-DD.
	 *
	 * @param mixed $value Written date.
	 */
	private static function written_date( $value ): string {
		$text = is_string( $value ) ? trim( $value ) : '';
		if ( 1 === preg_match( '/^[12][0-9]{3}(-(0[1-9]|1[0-2])(-(0[1-9]|[12][0-9]|3[01]))?)?$/D', $text ) ) {
			return $text;
		}
		$month = '(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*\.?';
		$year  = '([12][0-9]{3})';
		foreach ( array(
			"/^([0-9]{1,2}) {$month} {$year}$/i"  => array( 3, 2, 1 ),
			"/^{$month} ([0-9]{1,2}), {$year}$/i" => array( 3, 1, 2 ),
			"/^{$month},? {$year}$/i"             => array( 2, 1 ),
		) as $pattern => $order ) {
			if ( 1 !== preg_match( $pattern, $text, $parts ) ) {
				continue;
			}
			$number = (int) gmdate( 'n', (int) strtotime( '1 ' . $parts[ $order[1] ] . ' 2000' ) );
			$date   = sprintf( '%s-%02d', $parts[ $order[0] ], $number );
			return isset( $order[2] ) && checkdate( $number, (int) $parts[ $order[2] ], (int) $parts[ $order[0] ] ) ? $date . sprintf( '-%02d', (int) $parts[ $order[2] ] ) : $date;
		}
		// Anything else: its year, when it names only one.
		return 1 === preg_match_all( '/(?<![0-9])(?:1[5-9]|20)[0-9]{2}(?![0-9])/', $text, $years ) ? $years[0][0] : '';
	}

	/**
	 * Cut an answer to a plain, bounded record.
	 *
	 * @param array<string,mixed> $data Values of the answer.
	 * @return array<string,mixed>|null Null without a title.
	 */
	private static function record( array $data ): ?array {
		$text    = static function ( $value, int $length = 500 ): string {
			if ( ! is_string( $value ) ) {
				return '';
			}
			// Titles from journals carry markup.
			$value = wp_strip_all_tags( html_entity_decode( substr( $value, 0, $length * 8 ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
			return Free_Library_Source_File_Metadata::clean( $value, $length );
		};
		$authors = array();
		foreach ( is_array( $data['authors'] ?? null ) ? array_slice( $data['authors'], 0, 50 ) : array() as $name ) {
			$name = $text( $name, 200 );
			if ( '' !== $name ) {
				$authors[] = $name;
			}
		}
		$language = $text( $data['language'] ?? null, 35 );
		$language = '' === $language ? '' : (string) free_library_normalize_language_code( $language, 'und' );
		$record   = array(
			'title'     => $text( $data['title'] ?? null ),
			'subtitle'  => $text( $data['subtitle'] ?? null ),
			'authors'   => $authors,
			'published' => $text( $data['published'] ?? null, 10 ),
			'language'  => 1 === preg_match( '/^(?!und)[a-z]{2,3}(-[A-Za-z0-9]{2,8})*$/D', $language ) ? $language : '',
			'publisher' => $text( $data['publisher'] ?? null, 300 ),
			'container' => $text( $data['container'] ?? null, 300 ),
			'type'      => $text( $data['type'] ?? null, 50 ),
		);
		return '' === $record['title'] ? null : $record;
	}

	/**
	 * Build one answer.
	 *
	 * @param string                   $state    found, not_found, failed or busy.
	 * @param string                   $provider doi, openlibrary or google.
	 * @param array<string,mixed>|null $record   Record of a found answer.
	 * @param int                      $wait     Seconds to stay away.
	 * @return array{state:string,record:array<string,mixed>|null,provider:string,wait:int}
	 */
	private static function answer( string $state, string $provider, ?array $record = null, int $wait = 0 ): array {
		return array(
			'state'    => $state,
			'record'   => $record,
			'provider' => $provider,
			'wait'     => $wait,
		);
	}
}
