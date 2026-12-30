<?php
/**
 * Bounded client for Wikimedia and Open Library people lookups (ADR-0228).
 *
 * Every address is built from checked parts; only the identifier, name or file
 * title of the person being looked up varies. Answers are cut to plain, small
 * records, and no public method ever throws.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! interface_exists( 'Free_Library_Source_HTTP_Port' ) ) {
	require_once __DIR__ . '/interface-free-library-source-http-port.php';
}

/**
 * Ask Wikidata, Commons, Wikipedia and Open Library about one person.
 */
final class Free_Library_People_Lookup_Client {
	const MAX_BYTES      = 2097152;
	const TIMEOUT        = 10;
	const SPACING_SECONDS = 1.0;
	const MAX_REDIRECTS  = 5;
	const MAX_FILES      = 7;
	const MAX_ENTITIES   = 7;
	const LICENCE        = 'CC BY-SA 4.0';
	const LICENCE_URL    = 'https://creativecommons.org/licenses/by-sa/4.0/';
	const COMMONS_PAGE   = 'https://commons.wikimedia.org/wiki/File:';
	const WIKIDATA_API   = 'https://www.wikidata.org/w/api.php';
	const COMMONS_API    = 'https://commons.wikimedia.org/w/api.php';
	const OPEN_LIBRARY   = 'https://openlibrary.org';

	/**
	 * Guarded HTTP port.
	 *
	 * @var Free_Library_Source_HTTP_Port
	 */
	private $http;

	/**
	 * Pacer called before each request with the service name.
	 *
	 * @var callable(string):void
	 */
	private $pacer;

	/**
	 * Take the HTTP port and the pacer.
	 *
	 * @param Free_Library_Source_HTTP_Port $http  Guarded HTTP port.
	 * @param callable(string):void|null    $pacer Called before every request.
	 */
	public function __construct( Free_Library_Source_HTTP_Port $http, ?callable $pacer = null ) {
		$this->http  = $http;
		$this->pacer = $pacer ?? self::pacer(
			static function (): float {
				return microtime( true );
			},
			static function ( float $seconds ): void {
				usleep( (int) ceil( $seconds * 1000000 ) );
			}
		);
	}

	/**
	 * A pacer that leaves a second between two requests to one service.
	 *
	 * @param callable():float     $clock Unix seconds.
	 * @param callable(float):void $sleep Waits that many seconds.
	 * @return callable(string):void
	 */
	public static function pacer( callable $clock, callable $sleep ): callable {
		$last = array();
		return static function ( string $service ) use ( $clock, $sleep, &$last ): void {
			$left = isset( $last[ $service ] ) ? self::SPACING_SECONDS - ( $clock() - $last[ $service ] ) : 0.0;
			if ( $left > 0 ) {
				$sleep( $left );
			}
			$last[ $service ] = $clock();
		};
	}

	/**
	 * User agent from the plugin header: name, version and project address.
	 *
	 * Never includes the site's own address.
	 *
	 * @return string Bounded user agent.
	 */
	public static function user_agent(): string {
		static $agent = null;
		if ( is_string( $agent ) ) {
			return $agent;
		}
		$file = dirname( __DIR__, 2 ) . '/free-library.php';
		$name = 'Carlina Library';
		$ver  = '0';
		$uri  = 'https://github.com/lukaszliniewicz/carlina-library';
		if ( is_file( $file ) && is_readable( $file ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads only the local plugin header.
			$head = (string) file_get_contents( $file, false, null, 0, 4096 );
			foreach ( array( 'Plugin Name' => &$name, 'Version' => &$ver, 'Plugin URI' => &$uri ) as $header => &$value ) {
				if ( 1 === preg_match( '/^[ \t\*\/]*' . preg_quote( $header, '/' ) . ':[ \t]*(.+?)\s*$/mi', $head, $found ) ) {
					$value = trim( $found[1] );
				}
			}
			unset( $value );
		}
		$agent = self::plain( $name . '/' . $ver . ' (' . $uri . ')', 200 );
		return $agent;
	}

	/**
	 * Authors of a book by ISBN through Open Library's author records.
	 *
	 * @param string $isbn ISBN.
	 * @return array{state:string,authors:list<array{name:string,wikidata:string}>,wait:int}
	 */
	public function by_isbn( string $isbn ): array {
		$isbn = strtoupper( preg_replace( '/[^0-9Xx]/', '', $isbn ) ?? '' );
		if ( ! in_array( strlen( $isbn ), array( 10, 13 ), true ) || ( 13 === strlen( $isbn ) && ! ctype_digit( $isbn ) ) ) {
			return self::answer( 'not_found', 'authors', array(), 'openlibrary' );
		}
		try {
			$book = $this->openlibrary_json( self::OPEN_LIBRARY . '/isbn/' . $isbn . '.json' );
			if ( 'answered' !== $book['state'] ) {
				return self::from_failure( $book, 'openlibrary', 'authors' );
			}
			if ( 404 === $book['status'] || 410 === $book['status'] ) {
				return self::answer( 'not_found', 'authors', array(), 'openlibrary' );
			}
			$data = 200 === $book['status'] ? json_decode( (string) $book['body'], true ) : null;
			if ( ! is_array( $data ) ) {
				return self::answer( 'failed', 'authors', array(), 'openlibrary' );
			}
			$keys = self::author_keys( $data['authors'] ?? null );
			if ( array() === $keys && is_array( $data['works'][0] ?? null ) ) {
				$work_key = $data['works'][0]['key'] ?? '';
				if ( is_string( $work_key ) && 1 === preg_match( '#^/works/OL[0-9]+W$#D', $work_key ) ) {
					$work = $this->openlibrary_json( self::OPEN_LIBRARY . $work_key . '.json' );
					if ( ! self::has_answered( $work ) ) {
						return self::from_failure( $work, 'openlibrary', 'authors' );
					}
					if ( 200 === $work['status'] ) {
						$work_data = json_decode( (string) ( $work['body'] ?? '' ), true );
						if ( is_array( $work_data ) ) {
							$keys = self::author_keys( $work_data['authors'] ?? null );
						}
					}
				}
			}
			$authors = array();
			foreach ( array_slice( $keys, 0, 3 ) as $key ) {
				$record = $this->openlibrary_json( self::OPEN_LIBRARY . $key . '.json' );
				if ( ! self::has_answered( $record ) ) {
					return self::from_failure( $record, 'openlibrary', 'authors' );
				}
				if ( 200 !== $record['status'] ) {
					continue;
				}
				$person = json_decode( (string) ( $record['body'] ?? '' ), true );
				if ( ! is_array( $person ) ) {
					continue;
				}
				$name     = self::plain( $person['name'] ?? '', 200 );
				$wikidata = $person['remote_ids']['wikidata'] ?? '';
				if ( '' !== $name && is_string( $wikidata ) && 1 === preg_match( '/^Q[1-9][0-9]{0,62}$/D', $wikidata ) ) {
					$authors[] = array(
						'name'     => $name,
						'wikidata' => $wikidata,
					);
				}
			}
			return self::answer( array() === $authors ? 'not_found' : 'found', 'authors', $authors, 'openlibrary' );
		} catch ( Throwable $error ) {
			return self::answer( 'failed', 'authors', array(), 'openlibrary' );
		}
	}

	/**
	 * Search Wikidata entities by name (wbsearchentities, limit 7, type item).
	 *
	 * @param string $name Name.
	 * @param string $lang Library language code.
	 * @return array{state:string,results:list<array{wikidata:string,label:string,description:string}>,wait:int}
	 */
	public function by_name( string $name, string $lang ): array {
		$name = self::plain( $name, 200 );
		$lang = self::language( $lang );
		if ( '' === $name || '' === $lang ) {
			return self::answer( 'not_found', 'results', array(), 'wikidata' );
		}
		$url = self::WIKIDATA_API . '?' . http_build_query(
			array(
				'action'   => 'wbsearchentities',
				'search'   => $name,
				'language' => $lang,
				'type'     => 'item',
				'limit'    => 7,
				'format'   => 'json',
			)
		);
		$answer = $this->json( $url, 'wikidata' );
		if ( 'answered' !== $answer['state'] ) {
			return self::from_failure( $answer, 'wikidata', 'results' );
		}
		$data = 200 === $answer['status'] ? json_decode( (string) $answer['body'], true ) : null;
		if ( ! is_array( $data ) ) {
			return self::answer( 'failed', 'results', array(), 'wikidata' );
		}
		$results = array();
		foreach ( is_array( $data['search'] ?? null ) ? array_slice( $data['search'], 0, 7 ) : array() as $hit ) {
			if ( ! is_array( $hit ) ) {
				continue;
			}
			$id = $hit['id'] ?? '';
			if ( ! is_string( $id ) || 1 !== preg_match( '/^Q[1-9][0-9]{0,62}$/D', $id ) ) {
				continue;
			}
			$results[] = array(
				'wikidata'    => $id,
				'label'       => self::plain( $hit['label'] ?? '', 200 ),
				'description' => self::plain( $hit['description'] ?? '', 300 ),
			);
		}
		return self::answer( array() === $results ? 'not_found' : 'found', 'results', $results, 'wikidata' );
	}

	/**
	 * Read human entities (P31 = Q5) with dates, occupations, picture and pages.
	 *
	 * @param list<string> $ids  Wikidata QIDs, at most seven.
	 * @param string       $lang Library language code.
	 * @return array{state:string,entities:list<array<string,mixed>>,wait:int}
	 */
	public function entities( array $ids, string $lang ): array {
		$ids = array_values( array_unique( array_filter( array_map( 'strval', $ids ), static fn( string $id ): bool => 1 === preg_match( '/^Q[1-9][0-9]{0,62}$/D', $id ) ) ) );
		$ids = array_slice( $ids, 0, self::MAX_ENTITIES );
		$lang = self::language( $lang );
		if ( array() === $ids || '' === $lang ) {
			return self::answer( 'not_found', 'entities', array(), 'wikidata' );
		}
		try {
			$base   = array(
				'action'    => 'wbgetentities',
				'ids'       => implode( '|', $ids ),
				'props'     => 'labels|descriptions|claims|sitelinks|sitelinks/urls',
				'languages' => $lang . '|en',
				'format'    => 'json',
			);
			$answer = $this->json( self::WIKIDATA_API . '?' . http_build_query( $base ), 'wikidata' );
			if ( 'answered' !== $answer['state'] ) {
				return self::from_failure( $answer, 'wikidata', 'entities' );
			}
			$data = 200 === $answer['status'] ? json_decode( (string) $answer['body'], true ) : null;
			if ( ! is_array( $data ) || ! is_array( $data['entities'] ?? null ) ) {
				return self::answer( 'failed', 'entities', array(), 'wikidata' );
			}
			$occupation_ids = array();
			$occupation_qids = array();
			$entities       = array();
			foreach ( $ids as $id ) {
				$entity = $data['entities'][ $id ] ?? null;
				if ( ! is_array( $entity ) || ! self::is_human( $entity['claims']['P31'] ?? null ) ) {
					continue;
				}
				$label       = self::pick_term( $entity['labels'] ?? null, $lang ) ?: self::pick_term( $entity['labels'] ?? null, 'en' );
				$description = self::pick_term( $entity['descriptions'] ?? null, $lang ) ?: self::pick_term( $entity['descriptions'] ?? null, 'en' );
				$sitelinks   = is_array( $entity['sitelinks'] ?? null ) ? $entity['sitelinks'] : array();
				$local_lang  = 'nb' === $lang ? 'no' : $lang;
				$local       = self::sitelink( $sitelinks, $local_lang . 'wiki' );
				$english     = self::sitelink( $sitelinks, 'enwiki' );
				$page        = $local['page'] ?? $english['page'] ?? '';
				$lang_used   = null !== $local ? $local_lang : ( null !== $english ? 'en' : '' );
				$title       = $local['title'] ?? $english['title'] ?? '';
				$occupation_qids[ $id ] = array_slice( self::claims( $entity['claims']['P106'] ?? null ), 0, 3 );
				foreach ( $occupation_qids[ $id ] as $occupation ) {
					$occupation_ids[ $occupation ] = true;
				}
				$entities[] = array(
					'wikidata'    => $id,
					'label'       => $label,
					'description' => $description,
					'born'        => self::date_of( $entity['claims']['P569'] ?? null ),
					'died'        => self::date_of( $entity['claims']['P570'] ?? null ),
					'occupations' => array(),
					'picture'     => self::file_of( $entity['claims']['P18'] ?? null ),
					'page'        => $page,
					'page_lang'   => $lang_used,
					'title'       => $title,
					'page_en'     => $english['page'] ?? '',
					'title_en'    => $english['title'] ?? '',
				);
			}
			if ( array() !== $occupation_ids && array() !== $entities ) {
				$occupation_labels = $this->occupation_labels( array_keys( $occupation_ids ), $lang );
				if ( is_int( $occupation_labels ) ) {
					return self::from_failure(
						array(
							'status' => 429,
							'wait'   => $occupation_labels,
						),
						'wikidata',
						'entities'
					);
				}
				foreach ( $entities as &$entity ) {
					foreach ( $occupation_qids[ (string) $entity['wikidata'] ] ?? array() as $occupation ) {
						if ( isset( $occupation_labels[ $occupation ] ) ) {
							$entity['occupations'][] = $occupation_labels[ $occupation ];
						}
					}
				}
				unset( $entity );
			}
			return self::answer( array() === $entities ? 'not_found' : 'found', 'entities', $entities, 'wikidata' );
		} catch ( Throwable $error ) {
			return self::answer( 'failed', 'entities', array(), 'wikidata' );
		}
	}

	/**
	 * Commons imageinfo for several files in one request, at a standard width.
	 *
	 * @param list<string> $files File names, at most seven.
	 * @param int          $width Standard Commons thumbnail width.
	 * @return array{state:string,pictures:array<string,array<string,string>>,wait:int}
	 */
	public function pictures( array $files, int $width = 250 ): array {
		$files = array_values( array_unique( array_filter( array_map( 'strval', $files ), static fn( string $file ): bool => '' !== trim( $file ) && strlen( $file ) <= 240 && ! str_contains( $file, '|' ) ) ) );
		$files = array_slice( $files, 0, self::MAX_FILES );
		if ( array() === $files ) {
			return self::answer( 'not_found', 'pictures', array(), 'commons' );
		}
		return $this->image_info( $files, $width );
	}

	/**
	 * Commons imageinfo for one file at 500 pixels, for copying locally.
	 *
	 * @param string $file File name.
	 * @return array{state:string,picture:array<string,string>|null,wait:int}
	 */
	public function picture( string $file ): array {
		$answer = $this->image_info( array( $file ), 500 );
		$picture = $answer['pictures'][ $file ] ?? null;
		return array(
			'state'   => null === $picture ? ( 'busy' === $answer['state'] ? 'busy' : 'not_found' ) : 'found',
			'picture' => $picture,
			'wait'    => $answer['wait'],
		);
	}

	/**
	 * First paragraph of a Wikipedia article, unchanged, with its revision.
	 *
	 * @param string $lang  Wikipedia language code.
	 * @param string $title Article title.
	 * @return array{state:string,bio:array{text:string,lang:string,page:string,revision:int}|null,wait:int}
	 */
	public function first_lines( string $lang, string $title ): array {
		$lang  = self::language( $lang );
		$title = trim( str_replace( ' ', '_', $title ) );
		if ( '' === $lang || '' === $title || strlen( $title ) > 256 || str_contains( $title, '/' ) || str_contains( $title, '#' ) || str_contains( $title, '?' ) ) {
			return self::answer( 'not_found', 'bio', null, $lang ?: 'wikipedia' );
		}
		$url    = 'https://' . $lang . '.wikipedia.org/api/rest_v1/page/summary/' . rawurlencode( $title );
		$answer = $this->json( $url, 'wikipedia' );
		if ( 'answered' !== $answer['state'] ) {
			return self::from_failure( $answer, 'wikipedia', 'bio' );
		}
		if ( $answer['status'] >= 500 ) {
			return self::answer( 'failed', 'bio', null, 'wikipedia' );
		}
		$data = 200 === $answer['status'] ? json_decode( (string) $answer['body'], true ) : null;
		if ( ! is_array( $data ) || 'standard' !== ( $data['type'] ?? null ) ) {
			return self::answer( 'not_found', 'bio', null, 'wikipedia' );
		}
		$text = self::plain( $data['extract'] ?? '', 4000 );
		$page = self::safe_url( $data['content_urls']['desktop']['page'] ?? '' );
		if ( '' === $text || '' === $page ) {
			return self::answer( 'not_found', 'bio', null, 'wikipedia' );
		}
		return self::answer(
			'found',
			'bio',
			array(
				'text'     => $text,
				'lang'     => $lang,
				'page'     => $page,
				'revision' => is_numeric( $data['revision'] ?? null ) ? (int) $data['revision'] : 0,
			),
			'wikipedia'
		);
	}

	/**
	 * Commons imageinfo for one batch of files.
	 *
	 * @param list<string> $files File names.
	 * @param int          $width Thumbnail width.
	 * @return array{state:string,pictures:array<string,array<string,string>>,wait:int}
	 */
	private function image_info( array $files, int $width ): array {
		$titles = array_map( static fn( string $file ): string => 'File:' . $file, $files );
		$url    = self::COMMONS_API . '?' . http_build_query(
			array(
				'action'          => 'query',
				'titles'          => implode( '|', $titles ),
				'prop'            => 'imageinfo',
				'iiprop'          => 'url|mime|extmetadata',
				'iiurlwidth'      => $width,
				'format'          => 'json',
				'formatversion'   => 2,
			)
		);
		try {
			$answer = $this->json( $url, 'commons' );
			if ( 'answered' !== $answer['state'] ) {
				return self::from_failure( $answer, 'commons', 'pictures', array() );
			}
			$data = 200 === $answer['status'] ? json_decode( (string) $answer['body'], true ) : null;
			if ( ! is_array( $data ) || ! is_array( $data['query']['pages'] ?? null ) ) {
				return self::answer( 'failed', 'pictures', array(), 'commons' );
			}
			// Commons writes names its own way, with spaces for underscores, and says so. Whoever asked finds the picture under their own.
			$asked = array();
			foreach ( is_array( $data['query']['normalized'] ?? null ) ? $data['query']['normalized'] : array() as $change ) {
				if ( is_string( $change['from'] ?? null ) && is_string( $change['to'] ?? null ) ) {
					$asked[ $change['to'] ] = substr( empty( $change['fromencoded'] ) ? $change['from'] : rawurldecode( $change['from'] ), 5 );
				}
			}
			$pictures = array();
			foreach ( $data['query']['pages'] as $page ) {
				if ( ! is_array( $page ) || ! empty( $page['missing'] ) || ! is_string( $page['title'] ?? null ) || ! str_starts_with( $page['title'], 'File:' ) ) {
					continue;
				}
				$info = $page['imageinfo'][0] ?? null;
				if ( ! is_array( $info ) ) {
					continue;
				}
				$meta    = is_array( $info['extmetadata'] ?? null ) ? $info['extmetadata'] : array();
				$by      = self::plain( $meta['Attribution']['value'] ?? ( $meta['Artist']['value'] ?? '' ), 300 );
				$licence = self::plain( $meta['LicenseShortName']['value'] ?? '', 120 );
				$url_out = (string) preg_replace( '#^http://#', 'https://', self::safe_url( $meta['LicenseUrl']['value'] ?? '' ) );
				$thumb   = self::safe_url( $info['thumburl'] ?? ( $info['url'] ?? '' ) );
				$origin  = self::safe_url( $info['descriptionurl'] ?? ( self::COMMONS_PAGE . rawurlencode( substr( $page['title'], 5 ) ) ) );
				// What is in the public domain often has no address for that, and old portraits no known maker. Without a licence there is no picture.
				if ( '' === $licence || '' === $thumb ) {
					continue;
				}
				$pictures[ $asked[ $page['title'] ] ?? substr( $page['title'], 5 ) ] = array(
					'thumb'       => $thumb,
					'url'         => self::safe_url( $info['url'] ?? '' ),
					'by'          => $by,
					'licence'     => $licence,
					'licence_url' => $url_out,
					'page'        => '' !== $origin ? $origin : self::COMMONS_PAGE . rawurlencode( substr( $page['title'], 5 ) ),
					'mime'        => self::plain( $info['mime'] ?? '', 60 ),
				);
			}
			return self::answer( array() === $pictures ? 'not_found' : 'found', 'pictures', $pictures, 'commons' );
		} catch ( Throwable $error ) {
			return self::answer( 'failed', 'pictures', array(), 'commons' );
		}
	}

	/**
	 * Occupation labels in one second Wikidata call.
	 *
	 * @param list<string> $ids  Occupation QIDs, up to three for each person.
	 * @param string       $lang Library language code.
	 * @return array<string,string>|int Labels by QID, none when they cannot be had, or the seconds that Wikidata asks to wait.
	 */
	private function occupation_labels( array $ids, string $lang ): array|int {
		$ids = array_slice( array_values( array_unique( $ids ) ), 0, 3 * self::MAX_ENTITIES );
		$url = self::WIKIDATA_API . '?' . http_build_query(
			array(
				'action'    => 'wbgetentities',
				'ids'       => implode( '|', $ids ),
				'props'     => 'labels',
				'languages' => $lang . '|en',
				'format'    => 'json',
			)
		);
		$answer = $this->json( $url, 'wikidata' );
		if ( 'busy' === $answer['state'] ) {
			return (int) $answer['wait'];
		}
		if ( 'answered' !== $answer['state'] || 200 !== ( $answer['status'] ?? null ) ) {
			return array();
		}
		$data = json_decode( (string) $answer['body'], true );
		$labels = array();
		foreach ( $ids as $id ) {
			$label = self::pick_term( $data['entities'][ $id ]['labels'] ?? null, $lang ) ?: self::pick_term( $data['entities'][ $id ]['labels'] ?? null, 'en' );
			if ( '' !== $label ) {
				$labels[ $id ] = $label;
			}
		}
		return $labels;
	}

	/**
	 * One bounded JSON request on the guarded port.
	 *
	 * @param string $url     Checked absolute URL.
	 * @param string $service Pacing service name.
	 * @return array<string,mixed> Finite HTTP answer.
	 */
	private function json( string $url, string $service ): array {
		try {
			if ( ! self::admitted( $url ) ) {
				return array( 'state' => 'failed', 'reason' => 'refused_address' );
			}
			$agent = self::user_agent();
			call_user_func( $this->pacer, $service );
			$response = $this->http->request(
				'GET',
				$url,
				array(
					'headers'    => array(
						'Accept'     => 'application/json',
						'User-Agent' => $agent,
					),
					'user_agent' => $agent,
					'timeout'    => self::TIMEOUT,
					'max_bytes'  => self::MAX_BYTES,
				)
			);
			if ( 'answered' !== ( $response['state'] ?? null ) ) {
				return array( 'state' => 'failed', 'reason' => 'unreachable' );
			}
			$status = (int) ( $response['status'] ?? 0 );
			if ( 429 === $status || 503 === $status ) {
				return array(
					'state'  => 'busy',
					'status' => $status,
					'wait'   => self::wait( (string) ( $response['headers']['retry-after'] ?? ( $response['headers']['Retry-After'] ?? '' ) ) ),
				);
			}
			return $response;
		} catch ( Throwable $error ) {
			return array( 'state' => 'failed', 'reason' => 'unreachable' );
		}
	}

	/**
	 * Open Library JSON with at most five HTTPS redirects inside openlibrary.org.
	 *
	 * @param string $url Checked absolute URL.
	 * @return array<string,mixed> Finite HTTP answer.
	 */
	private function openlibrary_json( string $url ): array {
		for ( $hop = 0; $hop <= self::MAX_REDIRECTS; $hop++ ) {
			$response = $this->json( $url, 'openlibrary' );
			if ( 'answered' !== ( $response['state'] ?? null ) ) {
				return $response;
			}
			$status = (int) ( $response['status'] ?? 0 );
			if ( in_array( $status, array( 301, 302, 303, 307, 308 ), true ) ) {
				$location = (string) ( $response['headers']['location'] ?? ( $response['headers']['Location'] ?? '' ) );
				if ( str_starts_with( $location, '/' ) && ! str_starts_with( $location, '//' ) ) {
					$location = self::OPEN_LIBRARY . $location;
				}
				if ( ! str_starts_with( $location, 'https://' ) || ! self::admitted( $location ) ) {
					return array( 'state' => 'failed', 'reason' => 'refused_address' );
				}
				$url = $location;
				continue;
			}
			return $response;
		}
		return array( 'state' => 'failed', 'reason' => 'too_many_redirects' );
	}

	/**
	 * Whether a service said something about what was asked: here it is, or it is not there.
	 *
	 * @param array<string,mixed> $answer Finite HTTP answer.
	 */
	private static function has_answered( array $answer ): bool {
		return 'answered' === ( $answer['state'] ?? null ) && in_array( $answer['status'] ?? null, array( 200, 404, 410 ), true );
	}

	/**
	 * Build one client result.
	 *
	 * @param string $state   found, not_found, busy or failed.
	 * @param string $key     Named answer field: authors, results, entities, pictures or bio.
	 * @param mixed  $payload Answer payload.
	 * @param string $service Service name for an explanatory wait.
	 * @return array<string,mixed>
	 */
	private static function answer( string $state, string $key, $payload, string $service ): array {
		return array(
			'state' => $state,
			$key    => $payload,
			'wait'  => 0,
		) + ( 'busy' === $state ? array( 'service' => $service ) : array() );
	}

	/**
	 * Turn a failed HTTP answer into the client's answer shape.
	 *
	 * @param array<string,mixed> $response HTTP answer.
	 * @param string              $service  Service name.
	 * @param string              $key      Named answer field.
	 * @param mixed               $empty    Empty payload.
	 * @return array<string,mixed>
	 */
	private static function from_failure( array $response, string $service, string $key, $empty = array() ): array {
		if ( 429 === ( $response['status'] ?? null ) || 503 === ( $response['status'] ?? null ) ) {
			return array(
				'state' => 'busy',
				$key    => $empty,
				'wait'  => max( 1, (int) ( $response['wait'] ?? 60 ) ),
			);
		}
		return self::answer( 'failed', $key, $empty, $service );
	}

	/**
	 * Seconds that Retry-After asks for.
	 *
	 * @param string $header Seconds or a date.
	 */
	public static function wait( string $header ): int {
		if ( 1 === preg_match( '/^[0-9]{1,9}$/D', trim( $header ) ) ) {
			$seconds = (int) trim( $header );
		} else {
			$time    = '' === trim( $header ) ? false : strtotime( $header );
			$seconds = false === $time ? 60 : $time - time();
		}
		return max( 1, min( 2592000, $seconds ) );
	}

	/**
	 * Whether a URL stays on the admitted hosts and HTTPS.
	 *
	 * @param string $url Absolute URL.
	 */
	private static function admitted( string $url ): bool {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || 'https' !== strtolower( $parts['scheme'] ?? '' ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['fragment'] ) ) {
			return false;
		}
		$host = strtolower( $parts['host'] ?? '' );
		if ( in_array( $host, array( 'www.wikidata.org', 'commons.wikimedia.org', 'upload.wikimedia.org', 'openlibrary.org' ), true ) ) {
			return true;
		}
		if ( str_ends_with( $host, '.wikipedia.org' ) ) {
			$label = substr( $host, 0, -strlen( '.wikipedia.org' ) );
			return 1 === preg_match( '/^[a-z-]{2,12}$/D', $label ) && ! str_starts_with( $label, '-' ) && ! str_ends_with( $label, '-' );
		}
		return false;
	}

	/**
	 * The language itself, without region or script: Wikipedia and Wikidata have one place for each.
	 *
	 * @param string $lang Language code.
	 */
	private static function language( string $lang ): string {
		$lang = strtolower( (string) strtok( trim( $lang ), '-_' ) );
		return 1 === preg_match( '/^[a-z]{2,3}$/D', $lang ) ? $lang : '';
	}

	/**
	 * Plain, bounded, single-line text from an HTML metadata value.
	 *
	 * @param mixed $value Raw value.
	 * @param int   $limit Character limit.
	 */
	private static function plain( $value, int $limit = 300 ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$text = html_entity_decode( wp_strip_all_tags( $value ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = (string) preg_replace( '/[\s\x{00A0}]+/u', ' ', $text );
		return trim( mb_substr( $text, 0, $limit, 'UTF-8' ) );
	}

	/**
	 * Admit an HTTP(S) link for display, never for fetching.
	 *
	 * @param mixed $value Raw URL.
	 */
	private static function safe_url( $value ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = trim( html_entity_decode( wp_strip_all_tags( $value ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		if ( '' === $value || strlen( $value ) > 2048 || 1 === preg_match( '/[\x00-\x20\x7f]/', $value ) ) {
			return '';
		}
		$parts = wp_parse_url( $value );
		if ( ! is_array( $parts ) || ! in_array( strtolower( $parts['scheme'] ?? '' ), array( 'http', 'https' ), true ) || '' === ( $parts['host'] ?? '' ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return '';
		}
		return $value;
	}

	/**
	 * Author keys from an Open Library record.
	 *
	 * @param mixed $authors Raw authors list.
	 * @return list<string>
	 */
	private static function author_keys( $authors ): array {
		$keys = array();
		foreach ( is_array( $authors ) ? $authors : array() as $author ) {
			$key = is_array( $author ) ? ( $author['key'] ?? ( $author['author']['key'] ?? '' ) ) : '';
			if ( is_string( $key ) && 1 === preg_match( '#^/authors/OL[0-9]+A$#D', $key ) ) {
				$keys[] = $key;
			}
		}
		return array_values( array_unique( $keys ) );
	}

	/**
	 * Whether the P31 claims say the entity is a human.
	 *
	 * @param mixed $claims P31 claims.
	 */
	private static function is_human( $claims ): bool {
		foreach ( self::claims( $claims ) as $id ) {
			if ( 'Q5' === $id ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * What still counts, with what Wikidata prefers first.
	 *
	 * @param mixed $claims Claims list.
	 * @return list<array<string,mixed>>
	 */
	private static function valid( $claims ): array {
		$ranks = array(
			'preferred' => array(),
			'normal'    => array(),
		);
		foreach ( is_array( $claims ) ? $claims : array() as $claim ) {
			$rank = is_array( $claim ) ? ( $claim['rank'] ?? 'normal' ) : '';
			if ( isset( $ranks[ $rank ] ) ) {
				$ranks[ $rank ][] = $claim;
			}
		}
		return array_merge( $ranks['preferred'], $ranks['normal'] );
	}

	/**
	 * Main values of Wikidata snak claims.
	 *
	 * @param mixed $claims Claims list.
	 * @return list<string>
	 */
	private static function claims( $claims ): array {
		$values = array();
		foreach ( self::valid( $claims ) as $claim ) {
			$id = $claim['mainsnak']['datavalue']['value']['id'] ?? '';
			if ( is_string( $id ) && '' !== $id ) {
				$values[] = $id;
			}
		}
		return $values;
	}

	/**
	 * Read one date as far as it is known: a day, a month or a year. A century, or a year before Christ, says nothing here.
	 *
	 * @param mixed $claims P569 or P570 claims.
	 */
	private static function date_of( $claims ): string {
		$value = self::valid( $claims )[0]['mainsnak']['datavalue']['value'] ?? null;
		if ( ! is_array( $value ) || 1 !== preg_match( '/^\+0*([0-9]{1,4})-([0-9]{2})-([0-9]{2})T/', (string) ( $value['time'] ?? '' ), $found ) || (int) $found[1] < 1 ) {
			return '';
		}
		$precision = (int) ( $value['precision'] ?? 0 );
		$date      = str_pad( $found[1], 4, '0', STR_PAD_LEFT );
		if ( $precision < 9 ) {
			return '';
		}
		if ( $precision > 9 && '00' !== $found[2] ) {
			$date .= '-' . $found[2] . ( $precision > 10 && '00' !== $found[3] ? '-' . $found[3] : '' );
		}
		return $date;
	}

	/**
	 * Read the P18 Commons file name.
	 *
	 * @param mixed $claims P18 claims.
	 */
	private static function file_of( $claims ): string {
		$file = self::valid( $claims )[0]['mainsnak']['datavalue']['value'] ?? '';
		return is_string( $file ) ? self::plain( $file, 240 ) : '';
	}

	/**
	 * Pick the label or description in a language, falling back to English.
	 *
	 * @param mixed  $terms Terms map.
	 * @param string $lang  Language code.
	 */
	private static function pick_term( $terms, string $lang ): string {
		return isset( $terms[ $lang ]['value'] ) ? self::plain( $terms[ $lang ]['value'], 300 ) : '';
	}

	/**
	 * Read one Wikipedia sitelink.
	 *
	 * @param array<string,mixed> $sitelinks Sitelinks map.
	 * @param string              $key       Sitelink key.
	 * @return array{page:string,title:string}|null
	 */
	private static function sitelink( array $sitelinks, string $key ): ?array {
		$link = $sitelinks[ $key ] ?? null;
		if ( ! is_array( $link ) ) {
			return null;
		}
		$page  = self::safe_url( $link['url'] ?? '' );
		$title = self::plain( $link['title'] ?? '', 256 );
		return '' !== $page && '' !== $title ? array( 'page' => $page, 'title' => $title ) : null;
	}
}
