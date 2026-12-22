<?php
/**
 * Read-only client for S3-compatible storage.
 *
 * @package FreeLibrary
 */

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- XMLReader exposes these names.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! interface_exists( 'Free_Library_Source_HTTP_Port' ) ) {
	require_once __DIR__ . '/interface-free-library-source-http-port.php';
}
if ( ! interface_exists( 'Free_Library_Remote_Source_Client' ) ) {
	require_once __DIR__ . '/interface-free-library-remote-source-client.php';
}
if ( ! trait_exists( 'Free_Library_Remote_Source_Answers' ) ) {
	require_once __DIR__ . '/trait-free-library-remote-source-answers.php';
}
if ( ! class_exists( 'Free_Library_S3_Signer' ) ) {
	require_once __DIR__ . '/class-free-library-s3-signer.php';
}
if ( ! class_exists( 'Free_Library_Local_Mount_Allowlist' ) ) {
	require_once __DIR__ . '/class-free-library-local-mount-allowlist.php';
}

/**
 * Lists a bucket and reads byte ranges of its objects (ADR-0188).
 *
 * A path is a key, or the part of keys before a `/`, with no `/` at either end;
 * the empty path is the bucket. Answers are those of the WebDAV client, with
 * three states more: no_bucket, wrong_region (with `region` where the server
 * names it) and clock_wrong. A `refused` whose reason is `path_style` asks for
 * virtual-hosted addressing. Only a listing that came whole says `not_found`
 * of a key that HEAD did not find.
 */
final class Free_Library_S3_Client implements Free_Library_Remote_Source_Client {
	use Free_Library_Remote_Source_Answers;

	/** Most entries asked for in one page, which is also S3's own limit. */
	const PAGE_KEYS = 1000;
	/** Largest page accepted: 1,000 keys of 1,024 bytes, encoded, with room to spare. */
	const MAXIMUM_PAGE_BYTES = 8388608;
	/** Most pages of one folder before it counts as endless. */
	const MAXIMUM_PAGES = 1000;
	/** Pages without a key that are passed over in search of the next one. */
	const MAXIMUM_EMPTY_PAGES = 20;
	/** Longest wait a server can ask for, in seconds. */
	const MAXIMUM_RETRY_AFTER = 3600;
	/** Wait when a busy server names none, in seconds. */
	const DEFAULT_RETRY_AFTER = 60;
	/** Folders of the bucket in which the probe looks for a file. */
	const PROBE_FOLDERS = 5;
	/** Files on which the probe tries a range before it gives up. */
	const PROBE_FILES = 5;

	/**
	 * Origin that requests go to.
	 *
	 * @var string
	 */
	private $origin;

	/**
	 * Host header of those requests.
	 *
	 * @var string
	 */
	private $host;

	/**
	 * Path before a key, not encoded: `/bucket` in path style, empty in virtual-hosted style.
	 *
	 * @var string
	 */
	private $base;

	/**
	 * Region that requests are signed for.
	 *
	 * @var string
	 */
	private $region;

	/**
	 * Access key id.
	 *
	 * @var string
	 */
	private $access_key;

	/**
	 * Secret access key, which dumps and exports leave out.
	 *
	 * @var SensitiveParameterValue
	 */
	private $secret;

	/**
	 * Sends the requests.
	 *
	 * @var Free_Library_Source_HTTP_Port
	 */
	private $http;

	/**
	 * Unix time.
	 *
	 * @var callable
	 */
	private $clock;

	/**
	 * Store the bucket and credentials without contacting the server.
	 *
	 * @param string                        $endpoint   Origin of the server, `https://host` or `https://host:port`.
	 * @param string                        $region     Region.
	 * @param string                        $bucket     Bucket.
	 * @param string                        $addressing `path` or `virtual`.
	 * @param string                        $access_key Access key id.
	 * @param string                        $secret     Secret access key.
	 * @param Free_Library_Source_HTTP_Port $http       Transport.
	 * @param callable|null                 $clock      Returns the Unix time; null uses the system's.
	 * @throws InvalidArgumentException With the name of the first setting that is not valid.
	 */
	public function __construct( string $endpoint, string $region, string $bucket, string $addressing, string $access_key, #[\SensitiveParameter] string $secret, Free_Library_Source_HTTP_Port $http, ?callable $clock = null ) {
		$place = self::place( $endpoint, $region, $bucket, $addressing );
		if ( 1 !== preg_match( '/\A[A-Za-z0-9._~+=@-]{1,128}\z/', $access_key ) ) {
			throw new InvalidArgumentException( 'access_key' );
		}
		if ( 1 !== preg_match( '/\A[\x21-\x7e]{1,256}\z/', $secret ) ) {
			throw new InvalidArgumentException( 'secret' );
		}
		$this->host       = ( $place['virtual'] ? $bucket . '.' : '' ) . substr( $place['endpoint'], strlen( $place['scheme'] ) + 3 );
		$this->origin     = $place['scheme'] . '://' . $this->host;
		$this->base       = $place['virtual'] ? '' : '/' . $bucket;
		$this->region     = $region;
		$this->access_key = $access_key;
		$this->secret     = new SensitiveParameterValue( $secret );
		$this->http       = $http;
		$this->clock      = $clock ?? 'time';
	}

	/**
	 * Judge where a bucket is, for the client and for a source's configuration alike.
	 *
	 * @param string $endpoint   Origin of the server, `https://host` or `https://host:port`.
	 * @param string $region     Region.
	 * @param string $bucket     Bucket.
	 * @param string $addressing `path` or `virtual`.
	 * @return array{endpoint:string,scheme:string,virtual:bool} The origin written one way, its scheme and the addressing.
	 * @throws InvalidArgumentException With the name of the first setting that is not valid.
	 */
	public static function place( string $endpoint, string $region, string $bucket, string $addressing ): array {
		// Plain HTTP is for the egress rules to judge.
		if ( 1 !== preg_match( '~\A(https?)://(\[[0-9a-f:.]+\]|[a-z0-9_-]+(?:\.[a-z0-9_-]+)*)(?::([1-9][0-9]{0,4}))?/?\z~i', $endpoint, $parts ) || (int) ( $parts[3] ?? 0 ) > 65535 ) {
			throw new InvalidArgumentException( 'endpoint' );
		}
		$scheme = strtolower( $parts[1] );
		$host   = strtolower( $parts[2] );
		if ( '[' === $host[0] ) {
			// The transport shortens an IPv6 address, and what is signed has to match.
			$packed = filter_var( substr( $host, 1, -1 ), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ? inet_pton( substr( $host, 1, -1 ) ) : false;
			if ( false === $packed ) {
				throw new InvalidArgumentException( 'endpoint' );
			}
			$host = '[' . inet_ntop( $packed ) . ']';
		}
		if ( 1 !== preg_match( '/\A[A-Za-z0-9_-]{1,64}\z/', $region ) ) {
			throw new InvalidArgumentException( 'region' );
		}
		if ( 1 !== preg_match( '/\A[a-z0-9][a-z0-9.-]{1,61}[a-z0-9]\z/', $bucket ) || str_contains( $bucket, '..' ) || str_starts_with( $bucket, 'xn--' ) || false !== filter_var( $bucket, FILTER_VALIDATE_IP ) ) {
			throw new InvalidArgumentException( 'bucket' );
		}
		$virtual = 'virtual' === $addressing;
		// A bucket cannot be a name below an address, and a dot in it would leave the server's certificate behind.
		if ( ( ! $virtual && 'path' !== $addressing ) || ( $virtual && ( '[' === $host[0] || false !== filter_var( $host, FILTER_VALIDATE_IP ) || ( 'https' === $scheme && str_contains( $bucket, '.' ) ) ) ) ) {
			throw new InvalidArgumentException( 'addressing' );
		}
		$port = (int) ( $parts[3] ?? 0 );
		return array(
			'endpoint' => $scheme . '://' . $host . ( 0 === $port || ( 'https' === $scheme ? 443 : 80 ) === $port ? '' : ':' . $port ),
			'scheme'   => $scheme,
			'virtual'  => $virtual,
		);
	}

	/**
	 * Read the properties of one object or folder.
	 *
	 * A folder is a prefix that some key lies below. It has no size, time or tag.
	 *
	 * @param string $path Relative path.
	 * @return array<string,mixed> `{state: ok, entry}`.
	 */
	public function stat( string $path ): array {
		if ( ! $this->valid_path( $path ) ) {
			return $this->result( 'malformed', 'invalid_path' );
		}
		if ( '' === $path ) {
			return $this->stat_folder( '' );
		}
		$answer = $this->send( 'HEAD', $this->base . '/' . $path, array(), array(), array( 'timeout' => 30 ) );
		if ( 'answered' !== $answer['state'] ) {
			return $this->transport_failure( $answer );
		}
		$status = $answer['status'];
		if ( 200 === $status ) {
			$size = $answer['headers']['content-length'] ?? '';
			return 1 === preg_match( '/\A\d{1,18}\z/', $size )
				? $this->found( $this->entry( $path, false, (int) $size, $answer['headers']['last-modified'] ?? null, $answer['headers']['etag'] ?? null ) )
				: $this->result( 'malformed', 'no_size' );
		}
		if ( 429 === $status || $status >= 500 ) {
			return $this->error_result( $answer, '' );
		}
		// HEAD has no body to say why, so a listing is asked: of the folder of that name, or of the key itself.
		if ( 404 === $status ) {
			return $this->stat_folder( $path );
		}
		$page = $this->page( $path, false, array(), 1 );
		if ( 'ok' !== $page['state'] ) {
			return $page;
		}
		// An account that may list is refused this one object only.
		return 403 === $status ? $this->result( 'unreadable', 'access_denied' ) : $this->error_result( $answer, '' );
	}

	/**
	 * A file: a key. A folder of the same name is not it, and is not found.
	 *
	 * @param string $path Key.
	 * @return array<string,mixed> `{state: ok, entry}`.
	 */
	public function stat_file( string $path ): array {
		$stat = $this->stat( $path );
		return 'ok' === $stat['state'] && $stat['entry']['is_folder'] ? $this->result( 'not_found' ) : $stat;
	}

	/**
	 * A folder: a prefix that some key lies below, whether or not a key has its name.
	 *
	 * @param string $path Folder, empty for the bucket.
	 * @return array<string,mixed> `{state: ok, entry}`.
	 */
	public function stat_folder( string $path ): array {
		if ( ! $this->valid_path( $path ) ) {
			return $this->result( 'malformed', 'invalid_path' );
		}
		$page = $this->page( '' === $path ? '' : $path . '/', false, array(), 1 );
		if ( 'ok' !== $page['state'] ) {
			return $page;
		}
		if ( '' === $path || array() !== $page['files'] ) {
			return $this->found( $this->entry( $path, true ) );
		}
		// Cut short before any key, it says neither that the folder is there nor that it is not.
		return $page['truncated'] ? $this->result( 'malformed', 'truncated' ) : $this->result( 'not_found' );
	}

	/**
	 * Pass every entry of a folder, one at a time, to a callback.
	 *
	 * An answer other than ok can follow entries already passed: they are true
	 * but the listing is incomplete. A folder without any key is not there.
	 *
	 * @param string   $path       Folder.
	 * @param callable $each       Receives `{path, name, is_folder, size, modified_at, etag, file_id, mount_type}`.
	 * @param int|null $most_pages Stop after this many pages and say `more`; null reads them all.
	 * @return array<string,mixed> `{state: ok, entries, odd, more?}`.
	 */
	public function list_folder( string $path, callable $each, ?int $most_pages = null ): array {
		if ( ! $this->valid_path( $path ) ) {
			return $this->result( 'malformed', 'invalid_path' );
		}
		$prefix  = '' === $path ? '' : $path . '/';
		$entries = 0;
		$odd     = 0;
		$seen    = false;
		$token   = null;
		$last    = array(
			'files'    => '',
			'prefixes' => '',
		);
		for ( $pages = 0; $pages < self::MAXIMUM_PAGES; $pages++ ) {
			$page = $this->page( $prefix, true, null === $token ? array() : array( 'continuation-token' => $token ), self::PAGE_KEYS );
			if ( 'ok' !== $page['state'] ) {
				return $page;
			}
			// The page is judged as a whole before any of it is passed on.
			foreach ( array( 'files', 'prefixes' ) as $kind ) {
				foreach ( $page[ $kind ] as $item ) {
					// Sorted as the protocol has it, so a page served again shows.
					if ( strcmp( $item['key'], $last[ $kind ] ) <= 0 ) {
						return $this->result( 'malformed', 'unordered' );
					}
					$last[ $kind ] = $item['key'];
					$seen          = true;
				}
			}
			foreach ( $page['files'] as $item ) {
				if ( str_contains( substr( $item['key'], strlen( $prefix ), -1 ), '/' ) ) {
					return $this->result( 'malformed', 'delimiter_ignored' );
				}
			}
			foreach ( $page['files'] as $item ) {
				$key = $item['key'];
				// The marker of a folder made by hand, this one's own.
				if ( str_ends_with( $key, '/' ) && 0 === $item['size'] ) {
					continue;
				}
				if ( ! Free_Library_Local_Mount_Allowlist::valid_locator( $key ) ) {
					++$odd;
					continue;
				}
				++$entries;
				$each( $this->entry( $key, false, $item['size'], $item['modified'], $item['etag'] ) );
			}
			foreach ( $page['prefixes'] as $item ) {
				$folder = substr( $item['key'], 0, -1 );
				if ( str_contains( substr( $folder, strlen( $prefix ) ), '/' ) || ! Free_Library_Local_Mount_Allowlist::valid_locator( $folder ) ) {
					++$odd;
					continue;
				}
				++$entries;
				$each( $this->entry( $folder, true ) );
			}
			if ( null === $page['token'] ) {
				if ( $page['truncated'] ) {
					return $this->result( 'malformed', 'truncated' );
				}
				return $seen || '' === $path ? array(
					'state'   => 'ok',
					'entries' => $entries,
					'odd'     => $odd,
				) : $this->result( 'not_found' );
			}
			if ( $token === $page['token'] ) {
				break;
			}
			$token = $page['token'];
			if ( null !== $most_pages && $pages + 1 >= $most_pages ) {
				return array(
					'state'   => 'ok',
					'entries' => $entries,
					'odd'     => $odd,
					'more'    => true,
				);
			}
		}
		return $this->result( 'malformed', 'endless' );
	}

	/**
	 * Pass one page of the files below a folder, at any depth, to a callback.
	 *
	 * Asked again with `next` until it is null. `next` is the last key seen, so
	 * it stays good however long the caller waits and every page moves it on:
	 * pages without any key are passed over here, up to a limit.
	 *
	 * @param string                    $path     Folder.
	 * @param callable                  $each     As for list_folder(); only files are passed.
	 * @param array<string,string>|null $from     `next` of the page before, or null to begin.
	 * @param callable|null             $each_odd Receives each key that cannot be a path, in its place among the others.
	 * @return array<string,mixed> `{state: ok, entries, odd, next}`. Nothing is passed unless the state is ok.
	 */
	public function list_page( string $path, callable $each, ?array $from = null, ?callable $each_odd = null ): array {
		if ( ! $this->valid_path( $path ) ) {
			return $this->result( 'malformed', 'invalid_path' );
		}
		$prefix = '' === $path ? '' : $path . '/';
		$after  = (string) ( $from['after'] ?? '' );
		$query  = '' === $after ? array() : array( 'start-after' => $after );
		$token  = null;
		for ( $empty = 0; ; $empty++ ) {
			$page = $this->page( $prefix, false, $query, self::PAGE_KEYS );
			if ( 'ok' !== $page['state'] ) {
				return $page;
			}
			if ( array() !== $page['files'] || ! $page['truncated'] ) {
				break;
			}
			if ( null === $page['token'] || $page['token'] === $token ) {
				return $this->result( 'malformed', 'truncated' );
			}
			if ( self::MAXIMUM_EMPTY_PAGES === $empty ) {
				return $this->result( 'malformed', 'endless' );
			}
			$token = $page['token'];
			$query = array( 'continuation-token' => $token );
		}
		// Judged as a whole first: a key out of order would make `next` skip others.
		$last = $after;
		foreach ( $page['files'] as $item ) {
			if ( strcmp( $item['key'], $last ) <= 0 ) {
				return $this->result( 'malformed', 'unordered' );
			}
			$last = $item['key'];
		}
		$entries = 0;
		$odd     = 0;
		foreach ( $page['files'] as $item ) {
			$key = $item['key'];
			// A folder made by hand is an empty key that ends in a slash, and not a file.
			if ( str_ends_with( $key, '/' ) && 0 === $item['size'] ) {
				continue;
			}
			if ( ! Free_Library_Local_Mount_Allowlist::valid_locator( $key ) ) {
				++$odd;
				if ( null !== $each_odd ) {
					$each_odd( $key );
				}
				continue;
			}
			++$entries;
			$each( $this->entry( $key, false, $item['size'], $item['modified'], $item['etag'] ) );
		}
		return array(
			'state'   => 'ok',
			'entries' => $entries,
			'odd'     => $odd,
			'next'    => $page['truncated'] ? array( 'after' => $last ) : null,
		);
	}

	/**
	 * Read bytes of the version of an object that has the given ETag, or of any version.
	 *
	 * Nothing is passed to the callback unless the whole range arrived as asked.
	 *
	 * @param string      $path   Key.
	 * @param int         $offset First byte.
	 * @param int         $length Number of bytes, within the object.
	 * @param string|null $etag   Strong ETag as the server sent it, or null to learn it with the bytes.
	 * @param callable    $write  Receives the bytes in pieces.
	 * @return array<string,mixed> `{state: ok, bytes, etag}`.
	 */
	public function read_range( string $path, int $offset, int $length, ?string $etag, callable $write ): array {
		if ( ! $this->valid_path( $path ) || '' === $path || $offset < 0 || $length < 1 || $length > PHP_INT_MAX - $offset ) {
			return $this->result( 'malformed', 'invalid_request' );
		}
		// If-Match compares strongly (RFC 9110, 13.1.1), so a weak tag can condition nothing.
		if ( null !== $etag && ! self::strong( $etag ) ) {
			return $this->result( 'malformed', 'weak_etag' );
		}
		$file = $this->temporary_file( 'cl-s3' );
		if ( null === $file ) {
			return $this->result( 'unreachable', 'temporary_file' );
		}
		try {
			$answer = $this->send(
				'GET',
				$this->base . '/' . $path,
				array(),
				array( 'range' => 'bytes=' . $offset . '-' . ( $offset + $length - 1 ) ) + ( null === $etag ? array() : array( 'if-match' => $etag ) ),
				array(
					'timeout'   => 60,
					'max_bytes' => max( $length, 65536 ),
					'to_file'   => $file,
					'stop_on'   => array( 200 ),
				)
			);
			if ( 'answered' !== $answer['state'] ) {
				return $this->transport_failure( $answer );
			}
			$status = $answer['status'];
			if ( 412 === $status || 416 === $status ) {
				return $this->result( 'changed', 412 === $status ? 'precondition' : 'range' );
			}
			if ( 200 === $status ) {
				return $this->result( 'malformed', 'range_ignored' );
			}
			// A stored Content-Encoding is the object's own: S3 sends the bytes as they are, and their number is checked.
			if ( 206 === $status ) {
				return $this->deliver_range( $answer, $file, $offset, $length, $length, $etag, $write );
			}
			$result = $this->error_result( $answer, $this->beginning_of( $file ) );
			if ( 'refused' !== $result['state'] || 'access_denied' !== ( $result['reason'] ?? null ) ) {
				return $result;
			}
			$page = $this->page( $path, false, array(), 1 );
			return 'ok' === $page['state'] ? $this->result( 'unreadable', 'access_denied' ) : $page;
		} finally {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Removes our own temporary file.
			unlink( $file );
		}
	}

	/**
	 * Find out what a scan of this bucket can rely on.
	 *
	 * `ranges` and `conditional` are null when there was no file to try them on:
	 * none was found, or those found are archived.
	 *
	 * @return array<string,mixed> `{state: ok, file_ids, folder_etags, mount_types, ranges, conditional}`.
	 */
	public function probe(): array {
		$page = $this->page( '', true, array(), self::PAGE_KEYS );
		if ( 'ok' !== $page['state'] ) {
			return $page;
		}
		$files = array();
		$find  = static function ( array $items ) use ( &$files ): void {
			foreach ( $items as $item ) {
				if ( count( $files ) < self::PROBE_FILES && $item['size'] > 0 && null !== $item['etag'] && str_starts_with( $item['etag'], '"' ) && Free_Library_Local_Mount_Allowlist::valid_locator( $item['key'] ) ) {
					$files[] = $item;
				}
			}
		};
		$find( $page['files'] );
		foreach ( array_slice( $page['prefixes'], 0, self::PROBE_FOLDERS ) as $folder ) {
			if ( count( $files ) >= self::PROBE_FILES ) {
				break;
			}
			// A folder that cannot be listed only means looking in the next.
			$below = $this->page( $folder['key'], true, array(), self::PAGE_KEYS );
			$find( 'ok' === $below['state'] ? $below['files'] : array() );
		}
		if ( array() === $files ) {
			// The books may lie deeper, so the first keys of any depth.
			$deep = $this->page( '', false, array(), self::PAGE_KEYS );
			$find( 'ok' === $deep['state'] ? $deep['files'] : array() );
		}

		$ranges      = null;
		$conditional = null;
		$denied      = 0;
		$discard     = static function (): void {};
		foreach ( $files as $file ) {
			$length = min( 2, $file['size'] );
			$read   = $this->read_range( $file['key'], 0, $length, $file['etag'], $discard );
			if ( 'unreadable' === $read['state'] ) {
				$denied += 'access_denied' === ( $read['reason'] ?? null ) ? 1 : 0;
				continue;
			}
			$wrong = in_array( $read['state'], array( 'ok', 'malformed' ), true ) ? $this->read_range( $file['key'], 0, $length, '"carlina-probe"' === $file['etag'] ? '"carlina-probe-2"' : '"carlina-probe"', $discard ) : $read;
			foreach ( array( $read, $wrong ) as $attempt ) {
				if ( ! in_array( $attempt['state'], array( 'ok', 'malformed', 'changed' ), true ) ) {
					return $attempt;
				}
			}
			$ranges = 'ok' === $read['state'];
			// A server that sends the file all the same has not looked at the condition, and one
			// whose GET disagrees with its own listing can condition nothing.
			$conditional = 'changed' !== $read['state'] && 'precondition' === ( $wrong['reason'] ?? null );
			break;
		}
		// A key that may list and may read none of the files is of no use.
		if ( 0 < $denied && count( $files ) === $denied ) {
			return $this->result( 'refused', 'read_denied' );
		}

		return array(
			'state'        => 'ok',
			'file_ids'     => false,
			'folder_etags' => false,
			'mount_types'  => false,
			'ranges'       => $ranges,
			'conditional'  => $conditional,
		);
	}

	/**
	 * Sign and send one request.
	 *
	 * @param string               $method  HTTP method.
	 * @param string               $path    Path from the origin, not encoded.
	 * @param array<string,string> $query   Query values by name.
	 * @param array<string,string> $headers Headers to sign besides S3's own.
	 * @param array<string,mixed>  $options Other options of the port.
	 * @return array<string,mixed> Answer of the port.
	 */
	private function send( string $method, string $path, array $query, array $headers, array $options ): array {
		$path    = Free_Library_S3_Signer::encode_path( $path );
		$query   = Free_Library_S3_Signer::encode_query( $query );
		$headers = Free_Library_S3_Signer::headers( $method, $this->host, $path, $query, $headers, $this->access_key, $this->secret, $this->region, (int) ( $this->clock )() );
		return $this->http->request(
			$method,
			$this->origin . $path . ( '' === $query ? '' : '?' . $query ),
			array( 'headers' => $headers + array( 'Accept-Encoding' => 'identity' ) ) + $options
		);
	}

	/**
	 * Fetch one page of ListObjectsV2.
	 *
	 * @param string               $prefix  Start of the keys.
	 * @param bool                 $level   Whether to stop at the next `/`.
	 * @param array<string,string> $from    `start-after` or `continuation-token`.
	 * @param int                  $maximum Most keys.
	 * @return array<string,mixed> `{state: ok, files, prefixes, truncated, token}`.
	 */
	private function page( string $prefix, bool $level, array $from, int $maximum ): array {
		$file = $this->temporary_file( 'cl-s3' );
		if ( null === $file ) {
			return $this->result( 'unreachable', 'temporary_file' );
		}
		try {
			$answer = $this->send(
				'GET',
				'' === $this->base ? '/' : $this->base,
				array(
					'list-type'     => '2',
					'encoding-type' => 'url',
					'max-keys'      => (string) $maximum,
					'prefix'        => $prefix,
				) + ( $level ? array( 'delimiter' => '/' ) : array() ) + $from,
				array(),
				array(
					'timeout'   => 60,
					'max_bytes' => self::MAXIMUM_PAGE_BYTES,
					'to_file'   => $file,
				)
			);
			if ( 'answered' !== $answer['state'] ) {
				return $this->transport_failure( $answer );
			}
			if ( 200 !== $answer['status'] ) {
				$result = $this->error_result( $answer, $this->beginning_of( $file ) );
				// A listing has no key to miss, so this cannot be read as something gone.
				return 'not_found' === $result['state'] ? $this->result( 'malformed', 'status_404' ) : $result;
			}
			$page = $this->read_page( $file );
			if ( null === $page ) {
				return $this->result( 'malformed', 'bad_listing' );
			}
			foreach ( array_merge( $page['files'], $page['prefixes'] ) as $item ) {
				if ( ! str_starts_with( $item['key'], $prefix ) ) {
					return $this->result( 'malformed', 'prefix_ignored' );
				}
			}
			// A folder is told by its slash, which is taken off later.
			foreach ( $page['prefixes'] as $item ) {
				if ( ! $level || ! str_ends_with( $item['key'], '/' ) ) {
					return $this->result( 'malformed', 'bad_listing' );
				}
			}
			return $page;
		} finally {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Removes our own temporary file.
			unlink( $file );
		}
	}

	/**
	 * Stream a ListBucketResult.
	 *
	 * Nothing of a document that is not whole is kept. A document type
	 * declaration ends the reading, so there are no entities to expand or fetch.
	 *
	 * @param string $file Body.
	 * @return array{state:'ok',files:list<array{key:string,size:int|null,modified:string|null,etag:string|null}>,prefixes:list<array{key:string}>,truncated:bool,token:string|null}|null
	 */
	private function read_page( string $file ): ?array {
		if ( ! class_exists( 'XMLReader' ) || ! class_exists( 'DOMDocument' ) ) {
			return null;
		}
		$top      = array();
		$files    = array();
		$prefixes = array();
		$reader   = new XMLReader();
		$previous = libxml_use_internal_errors( true );
		libxml_clear_errors();
		try {
			if ( ! $reader->open( $file, null, LIBXML_NONET | LIBXML_COMPACT ) ) {
				return null;
			}
			$root_seen = false;
			$more      = $reader->read();
			while ( $more ) {
				if ( XMLReader::DOC_TYPE === $reader->nodeType ) {
					return null;
				}
				if ( XMLReader::ELEMENT !== $reader->nodeType ) {
					$more = $reader->read();
					continue;
				}
				if ( ! $root_seen ) {
					if ( 'ListBucketResult' !== $reader->localName ) {
						return null;
					}
					$root_seen = true;
					$more      = $reader->read();
					continue;
				}
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Truncated XML warns here; the return value says so.
				$node = @$reader->expand( new DOMDocument() );
				if ( ! $node instanceof DOMElement ) {
					return null;
				}
				$fields = array();
				for ( $child = $node->firstChild; null !== $child; $child = $child->nextSibling ) {
					if ( $child instanceof DOMElement ) {
						$fields[ $child->localName ] = $child->textContent;
					}
				}
				if ( 'Contents' === $node->localName ) {
					$files[] = $fields;
				} elseif ( 'CommonPrefixes' === $node->localName ) {
					$prefixes[] = $fields;
				} elseif ( isset( $top[ $node->localName ] ) ) {
					// Two answers to one question, such as whether the list goes on.
					return null;
				} else {
					$top[ $node->localName ] = trim( $node->textContent );
				}
				$more = $reader->next();
			}
			$error = libxml_get_last_error();
			if ( ! $root_seen || ( false !== $error && $error->level >= LIBXML_ERR_ERROR ) ) {
				return null;
			}
		} finally {
			$reader->close();
			libxml_clear_errors();
			libxml_use_internal_errors( $previous );
		}

		// Without this the end of the list would be a guess.
		$truncated = $top['IsTruncated'] ?? '';
		if ( 'true' !== $truncated && 'false' !== $truncated ) {
			return null;
		}
		// More announced than sent. Some servers leave the prefixes out of the count, so fewer says nothing.
		if ( (int) ( $top['KeyCount'] ?? 0 ) > count( $files ) + count( $prefixes ) ) {
			return null;
		}
		// A server that did not encode says nothing about it.
		$decode = 'url' === ( $top['EncodingType'] ?? '' ) ? 'urldecode' : 'strval';
		$page   = array(
			'state'     => 'ok',
			'files'     => array(),
			'prefixes'  => array(),
			'truncated' => 'true' === $truncated,
			'token'     => 'true' === $truncated && '' !== ( $top['NextContinuationToken'] ?? '' ) ? $top['NextContinuationToken'] : null,
		);
		foreach ( $files as $fields ) {
			if ( '' === ( $fields['Key'] ?? '' ) ) {
				return null;
			}
			$size            = $fields['Size'] ?? '';
			$page['files'][] = array(
				'key'      => $decode( $fields['Key'] ),
				'size'     => 1 === preg_match( '/\A\d{1,18}\z/', $size ) ? (int) $size : null,
				'modified' => $fields['LastModified'] ?? null,
				'etag'     => $fields['ETag'] ?? null,
			);
		}
		foreach ( $prefixes as $fields ) {
			if ( '' === ( $fields['Prefix'] ?? '' ) ) {
				return null;
			}
			$page['prefixes'][] = array( 'key' => $decode( $fields['Prefix'] ) );
		}
		return $page;
	}

	/**
	 * State for an answer that is not the one asked for.
	 *
	 * Only finite words are taken from the server: its messages can quote the request.
	 *
	 * @param array<string,mixed> $answer Answer of the port.
	 * @param string              $body   Start of its body, empty for HEAD.
	 * @return array<string,mixed>
	 */
	private function error_result( array $answer, string $body ): array {
		$status = $answer['status'];
		$code   = 1 === preg_match( '/<Error>.*?<Code>([A-Za-z0-9]{1,64})<\/Code>/s', $body, $match ) ? $match[1] : '';
		if ( 'RequestTimeTooSkewed' === $code ) {
			return $this->result( 'clock_wrong' );
		}
		$region = (string) ( $answer['headers']['x-amz-bucket-region'] ?? '' );
		if ( '' === $region && 1 === preg_match( '/<Error>.*?<Region>([^<]*)<\/Region>/s', $body, $match ) ) {
			$region = $match[1];
		}
		$region = 1 === preg_match( '/\A[A-Za-z0-9_-]{1,64}\z/', $region ) && $region !== $this->region ? $region : '';
		if ( 301 === $status || ( 400 === $status && ( '' !== $region || 'AuthorizationHeaderMalformed' === $code ) ) ) {
			return $this->result( 'wrong_region' ) + ( '' === $region ? array() : array( 'region' => $region ) );
		}
		if ( 404 === $status && 'NoSuchBucket' === $code ) {
			return $this->result( 'no_bucket' );
		}
		if ( 404 === $status && 'NoSuchKey' === $code ) {
			return $this->result( 'not_found' );
		}
		if ( 401 === $status || 403 === $status ) {
			// What Alibaba's and Tencent's storage answer to a request with the bucket in the path (ADR-0189).
			if ( 'SecondLevelDomainForbidden' === $code || 'PathStyleDomainForbidden' === $code ) {
				return $this->result( 'refused', 'path_style' );
			}
			// Archived: there, and not to be read until it is restored.
			if ( 'InvalidObjectState' === $code ) {
				return $this->result( 'unreadable', 'archived' );
			}
			$reasons = array(
				'AccessDenied'          => 'access_denied',
				'InvalidAccessKeyId'    => 'access_key',
				'SignatureDoesNotMatch' => 'signature',
			);
			return $this->result( 'refused', $reasons[ $code ] ?? null );
		}
		if ( 429 === $status || 503 === $status ) {
			return $this->busy( $answer );
		}
		return $this->result( $status >= 500 ? 'unreachable' : 'malformed', 'status_' . $status );
	}

	/**
	 * The start of an answer's body, where an error says its code.
	 *
	 * @param string $file Body.
	 */
	private function beginning_of( string $file ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads back our own temporary file.
		return (string) file_get_contents( $file, false, null, 0, 65536 );
	}

	/**
	 * Whether a relative path can name something in the bucket.
	 *
	 * @param string $path Candidate.
	 */
	private function valid_path( string $path ): bool {
		return '' === $path || Free_Library_Local_Mount_Allowlist::valid_locator( $path );
	}

	/**
	 * An entry, in the shape of the WebDAV client.
	 *
	 * @param string      $path      Key, or folder without its slash.
	 * @param bool        $is_folder Whether it is a folder.
	 * @param int|null    $size      Size.
	 * @param string|null $modified  Time as a listing or a header gives it.
	 * @param string|null $etag      ETag as sent.
	 * @return array<string,mixed>
	 */
	private function entry( string $path, bool $is_folder, ?int $size = null, ?string $modified = null, ?string $etag = null ): array {
		$time  = null === $modified || '' === $modified ? false : strtotime( $modified );
		$slash = strrpos( $path, '/' );
		return array(
			'path'        => $path,
			'name'        => false === $slash ? $path : substr( $path, $slash + 1 ),
			'is_folder'   => $is_folder,
			'size'        => $size,
			'modified_at' => false === $time ? null : gmdate( 'Y-m-d H:i:s', $time ),
			'etag'        => '' === $etag ? null : $etag,
			'file_id'     => null,
			'mount_type'  => null,
		);
	}

	/**
	 * A successful stat().
	 *
	 * @param array<string,mixed> $entry Entry.
	 * @return array<string,mixed>
	 */
	private function found( array $entry ): array {
		return array(
			'state' => 'ok',
			'entry' => $entry,
		);
	}
}
