<?php
/**
 * Client for S3-compatible storage.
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
 * Lists a bucket and reads byte ranges of its objects (ADR-0188), and writes
 * and deletes single objects for the Library's own bucket (ADR-0200).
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
	/** A file up to this size is written in one request, a larger one in parts of at least this size. */
	const PART_BYTES = 16777216;
	/** S3's limit on the parts of one object. */
	const MAXIMUM_PARTS = 10000;
	/** Times one part is sent before the upload is given up. */
	const PART_ATTEMPTS = 3;
	/** Longest wait before a part is sent again, in seconds. */
	const LONGEST_PAUSE = 5;
	/** Seconds an upload may stand still. */
	const IDLE_SECONDS = 60;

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
	 * Waits the given number of seconds.
	 *
	 * @var callable
	 */
	private $pause;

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
	 * @param callable|null                 $pause      Waits the seconds it is given; null sleeps.
	 * @throws InvalidArgumentException With the name of the first setting that is not valid.
	 */
	public function __construct( string $endpoint, string $region, string $bucket, string $addressing, string $access_key, #[\SensitiveParameter] string $secret, Free_Library_Source_HTTP_Port $http, ?callable $clock = null, ?callable $pause = null ) {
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
		$this->pause      = $pause ?? 'sleep';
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
	 * Write one file as an object.
	 *
	 * With `if_absent` an object that is there is left alone and the answer is
	 * `exists`. The key is asked about first, because some servers ignore the
	 * condition, and `If-None-Match: *` then holds between that question and the
	 * writing where the server knows it.
	 *
	 * An answer that was lost after the server had the whole file can leave that
	 * object behind, although the answer here is a failure.
	 *
	 * @param string              $path    Key.
	 * @param string              $file    File to send.
	 * @param array<string,mixed> $options `content_type` and `if_absent`.
	 * @return array<string,mixed> `{state: ok, size, etag}`, with a null ETag where the server sent none.
	 */
	public function put_file( string $path, string $file, array $options = array() ): array {
		$type = (string) ( $options['content_type'] ?? 'application/octet-stream' );
		if ( '' === $path || ! $this->valid_path( $path ) || 1 !== preg_match( '/\A[\x20-\x7e]{1,255}\z/', $type ) ) {
			return $this->result( 'malformed', 'invalid_request' );
		}
		clearstatcache( true, $file );
		$size = is_file( $file ) && is_readable( $file ) ? filesize( $file ) : false;
		if ( false === $size ) {
			return $this->result( 'malformed', 'no_file' );
		}
		$if_absent = ! empty( $options['if_absent'] );
		if ( $if_absent ) {
			$there = $this->absent( $path );
			if ( null !== $there ) {
				return $there;
			}
		}
		return $size > self::PART_BYTES
			? $this->put_parts( $path, $file, $size, $type, $if_absent )
			: $this->put_whole( $path, $file, $size, $type, $if_absent );
	}

	/**
	 * Delete an object. One that is not there counts as deleted.
	 *
	 * A bucket that keeps versions keeps the file and hides it.
	 *
	 * @param string $path Key.
	 * @return array<string,mixed> `{state: ok}`.
	 */
	public function delete_file( string $path ): array {
		if ( '' === $path || ! $this->valid_path( $path ) ) {
			return $this->result( 'malformed', 'invalid_path' );
		}
		$answer = $this->send( 'DELETE', $this->base . '/' . $path, array(), array(), array( 'timeout' => 30 ) );
		if ( 'answered' !== $answer['state'] ) {
			return $this->transport_failure( $answer );
		}
		if ( 200 === $answer['status'] || 204 === $answer['status'] ) {
			return array( 'state' => 'ok' );
		}
		$result = $this->error_result( $answer, (string) ( $answer['body'] ?? '' ) );
		// A bucket that is not there says nothing of the object.
		return 404 === $answer['status'] && 'no_bucket' !== $result['state'] ? array( 'state' => 'ok' ) : $result;
	}

	/**
	 * Whether somebody without the keys is handed an object. Only one that is there can answer.
	 *
	 * @param string $path Key.
	 * @return bool|null True when it is handed out, false when refused, null when nobody can say.
	 */
	public function open_to_strangers( string $path ): ?bool {
		if ( '' === $path || ! $this->valid_path( $path ) ) {
			return null;
		}
		$answer = $this->http->request(
			'GET',
			$this->origin . Free_Library_S3_Signer::encode_path( $this->base . '/' . $path ),
			array(
				'headers'   => array(
					'range'           => 'bytes=0-0',
					'Accept-Encoding' => 'identity',
				),
				'timeout'   => 30,
				'max_bytes' => 65536,
				'stop_on'   => array( 200, 206 ),
			)
		);
		if ( 'answered' !== $answer['state'] ) {
			return null;
		}
		$status = $answer['status'];
		// 416 is said of an object that was looked at: an empty one.
		if ( 200 === $status || 206 === $status || 416 === $status ) {
			return true;
		}
		// Some storage answers a request without a signature as a bad one. One that took too long says nothing about it.
		$body = (string) ( $answer['body'] ?? '' );
		if ( 401 === $status || 403 === $status || ( 400 === $status && str_contains( $body, '<Error>' ) && ! str_contains( $body, 'RequestTimeout' ) ) ) {
			return false;
		}
		return null;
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
	 * Why a key may not be written to as a new one.
	 *
	 * @param string $path Key.
	 * @return array<string,mixed>|null `{state: exists}`, another answer that was not ok, or null when the key is free.
	 */
	private function absent( string $path ): ?array {
		$found = $this->stat_file( $path );
		if ( 'ok' === $found['state'] ) {
			return $this->result( 'exists' );
		}
		return 'not_found' === $found['state'] ? null : $found;
	}

	/**
	 * Whether an answer may mean that the server does not know `If-None-Match` on writes.
	 *
	 * Such servers answer 501, or 400. The key is then asked about again and
	 * written without the header, which leaves a short moment in which another
	 * writer of the same key would be overwritten.
	 *
	 * @param array<string,mixed> $answer Answer of the port.
	 */
	private function condition_unknown( array $answer ): bool {
		if ( 'answered' !== $answer['state'] ) {
			return false;
		}
		return 501 === $answer['status'] || ( 400 === $answer['status'] && 'malformed' === $this->error_result( $answer, (string) ( $answer['body'] ?? '' ) )['state'] );
	}

	/**
	 * What the answer to a write that did not succeed means.
	 *
	 * @param array<string,mixed> $answer Answer of the port.
	 * @return array<string,mixed>
	 */
	private function write_failure( array $answer ): array {
		if ( 'answered' !== $answer['state'] ) {
			return $this->transport_failure( $answer );
		}
		if ( 412 === $answer['status'] ) {
			return $this->result( 'exists' );
		}
		// Somebody else is writing this key.
		if ( 409 === $answer['status'] ) {
			return $this->busy( $answer );
		}
		$result = $this->error_result( $answer, (string) ( $answer['body'] ?? '' ) );
		// A write has no key to miss.
		return 'not_found' === $result['state'] ? $this->result( 'malformed', 'status_404' ) : $result;
	}

	/**
	 * Write a small file in one request.
	 *
	 * @param string $path      Key.
	 * @param string $file      File.
	 * @param int    $size      Its size.
	 * @param string $type      Media type.
	 * @param bool   $if_absent Whether only a new object may be made.
	 * @return array<string,mixed>
	 */
	private function put_whole( string $path, string $file, int $size, string $type, bool $if_absent ): array {
		$hash = hash_file( 'sha256', $file );
		if ( false === $hash ) {
			return $this->result( 'malformed', 'no_file' );
		}
		$send = function ( bool $conditional ) use ( $path, $file, $size, $type, $hash ): array {
			return $this->send(
				'PUT',
				$this->base . '/' . $path,
				array(),
				array( 'content-type' => $type ) + ( $conditional ? array( 'if-none-match' => '*' ) : array() ),
				array(
					'body_file'   => $file,
					'body_offset' => 0,
					'body_length' => $size,
					'timeout'     => self::IDLE_SECONDS,
					'max_bytes'   => 65536,
				),
				$hash
			);
		};
		$this->more_time();
		$answer = $send( $if_absent );
		if ( $if_absent && $this->condition_unknown( $answer ) ) {
			$there = $this->absent( $path );
			if ( null !== $there ) {
				return $there;
			}
			$answer = $send( false );
		}
		if ( 'answered' !== $answer['state'] || 200 !== $answer['status'] ) {
			return $this->write_failure( $answer );
		}
		return array(
			'state' => 'ok',
			'size'  => $size,
			'etag'  => $answer['headers']['etag'] ?? null,
		);
	}

	/**
	 * Write a large file in parts. The parts are given up after any failure, so that no object comes of them.
	 *
	 * @param string $path      Key.
	 * @param string $file      File.
	 * @param int    $size      Its size.
	 * @param string $type      Media type.
	 * @param bool   $if_absent Whether only a new object may be made.
	 * @return array<string,mixed>
	 */
	private function put_parts( string $path, string $file, int $size, string $type, bool $if_absent ): array {
		$key    = $this->base . '/' . $path;
		$answer = $this->send(
			'POST',
			$key,
			array( 'uploads' => '' ),
			array( 'content-type' => $type ),
			array(
				'body'      => '',
				'timeout'   => 60,
				'max_bytes' => 65536,
			)
		);
		if ( 'answered' !== $answer['state'] || 200 !== $answer['status'] ) {
			return $this->write_failure( $answer );
		}
		if ( 1 !== preg_match( '~<UploadId>([^<]{1,2048})</UploadId>~', (string) ( $answer['body'] ?? '' ), $found ) ) {
			return $this->result( 'malformed', 'no_upload_id' );
		}
		$upload = html_entity_decode( $found[1], ENT_QUOTES | ENT_XML1, 'UTF-8' );
		$done   = false;
		try {
			$length = max( self::PART_BYTES, (int) ceil( $size / self::MAXIMUM_PARTS ) );
			$parts  = '';
			for ( $number = 1, $offset = 0; $offset < $size; $number++, $offset += $length ) {
				$part = $this->put_part( $key, $upload, $number, $file, $offset, min( $length, $size - $offset ) );
				if ( 'ok' !== $part['state'] ) {
					return $part;
				}
				$parts .= '<Part><PartNumber>' . $number . '</PartNumber><ETag>' . htmlspecialchars( $part['etag'], ENT_QUOTES | ENT_XML1, 'UTF-8' ) . '</ETag></Part>';
			}
			$result = $this->complete( $path, $upload, '<CompleteMultipartUpload>' . $parts . '</CompleteMultipartUpload>', $if_absent );
			if ( 'ok' !== $result['state'] ) {
				return $result;
			}
			$done = true;
			return array(
				'state' => 'ok',
				'size'  => $size,
				'etag'  => $result['etag'],
			);
		} finally {
			if ( ! $done ) {
				// Nothing more can be done where this fails too; parts alone are no object.
				$this->send( 'DELETE', $key, array( 'uploadId' => $upload ), array(), array( 'timeout' => 30 ) );
			}
		}
	}

	/**
	 * Send one part, again where the reason may pass.
	 *
	 * @param string $key    Path from the origin.
	 * @param string $upload Upload id.
	 * @param int    $number Number of the part, from 1.
	 * @param string $file   File.
	 * @param int    $offset First byte of the part.
	 * @param int    $length Its size.
	 * @return array<string,mixed> `{state: ok, etag}`.
	 */
	private function put_part( string $key, string $upload, int $number, string $file, int $offset, int $length ): array {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Reads the caller's file piece by piece.
		$stream = fopen( $file, 'rb' );
		if ( false === $stream ) {
			return $this->result( 'malformed', 'no_file' );
		}
		$context = hash_init( 'sha256' );
		$read    = 0 === fseek( $stream, $offset ) ? hash_update_stream( $context, $stream, $length ) : 0;
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the stream opened above.
		fclose( $stream );
		if ( $read !== $length ) {
			return $this->result( 'malformed', 'no_file' );
		}
		$hash = hash_final( $context );
		for ( $attempt = 1; ; $attempt++ ) {
			$this->more_time();
			$answer = $this->send(
				'PUT',
				$key,
				array(
					'partNumber' => (string) $number,
					'uploadId'   => $upload,
				),
				array(),
				array(
					'body_file'   => $file,
					'body_offset' => $offset,
					'body_length' => $length,
					'timeout'     => self::IDLE_SECONDS,
					'max_bytes'   => 65536,
				),
				$hash
			);
			$etag   = 'answered' === $answer['state'] && 200 === $answer['status'] ? (string) ( $answer['headers']['etag'] ?? '' ) : '';
			if ( '' !== $etag ) {
				return array(
					'state' => 'ok',
					'etag'  => $etag,
				);
			}
			if ( 'answered' === $answer['state'] && 200 === $answer['status'] ) {
				return $this->result( 'malformed', 'no_etag' );
			}
			if ( $attempt >= self::PART_ATTEMPTS || ! $this->may_pass( $answer ) ) {
				return $this->write_failure( $answer );
			}
			$wait = (int) ( $answer['headers']['retry-after'] ?? $attempt );
			( $this->pause )( max( 1, min( self::LONGEST_PAUSE, $wait ) ) );
		}
	}

	/**
	 * Whether the same request may succeed a moment later.
	 *
	 * @param array<string,mixed> $answer Answer of the port that was not a success.
	 */
	private function may_pass( array $answer ): bool {
		if ( 'answered' !== $answer['state'] ) {
			return 'unreachable' === $answer['reason'] || 'timed_out' === $answer['reason'];
		}
		return in_array( $answer['status'], array( 408, 429, 500, 502, 503, 504 ), true )
			|| ( 400 === $answer['status'] && str_contains( (string) ( $answer['body'] ?? '' ), '<Code>RequestTimeout</Code>' ) );
	}

	/**
	 * Make the object of the parts.
	 *
	 * @param string $path      Key.
	 * @param string $upload    Upload id.
	 * @param string $body      List of the parts.
	 * @param bool   $if_absent Whether only a new object may be made.
	 * @return array<string,mixed> `{state: ok, etag}`.
	 */
	private function complete( string $path, string $upload, string $body, bool $if_absent ): array {
		$send = function ( bool $conditional ) use ( $path, $upload, $body ): array {
			$this->more_time();
			return $this->send(
				'POST',
				$this->base . '/' . $path,
				array( 'uploadId' => $upload ),
				array( 'content-type' => 'application/xml' ) + ( $conditional ? array( 'if-none-match' => '*' ) : array() ),
				array(
					'body'      => $body,
					// Putting a large object together takes the server a while.
					'timeout'   => 300,
					'max_bytes' => 65536,
				),
				hash( 'sha256', $body )
			);
		};
		// The upload took a while, so the key is asked about again.
		if ( $if_absent ) {
			$there = $this->absent( $path );
			if ( null !== $there ) {
				return $there;
			}
		}
		$answer = $send( $if_absent );
		if ( $if_absent && $this->condition_unknown( $answer ) ) {
			$there = $this->absent( $path );
			if ( null !== $there ) {
				return $there;
			}
			$answer = $send( false );
		}
		if ( 'answered' !== $answer['state'] || 200 !== $answer['status'] ) {
			return $this->write_failure( $answer );
		}
		// S3 can send 200 first and the error in the body.
		$said = (string) ( $answer['body'] ?? '' );
		if ( str_contains( $said, '<Error>' ) ) {
			$code = 1 === preg_match( '~<Code>([A-Za-z0-9]{1,64})</Code>~', $said, $found ) ? $found[1] : '';
			if ( 'PreconditionFailed' === $code ) {
				return $this->result( 'exists' );
			}
			return 'SlowDown' === $code ? $this->busy( $answer ) : $this->result( 'unreachable', 'not_completed' );
		}
		if ( ! str_contains( $said, '<CompleteMultipartUploadResult' ) ) {
			return $this->result( 'malformed', 'not_completed' );
		}
		return array(
			'state' => 'ok',
			'etag'  => 1 === preg_match( '~<ETag>([^<]{1,256})</ETag>~', $said, $found ) ? html_entity_decode( $found[1], ENT_QUOTES | ENT_XML1, 'UTF-8' ) : null,
		);
	}

	/** An upload of many parts may take longer than a request is given. */
	private function more_time(): void {
		// A host may have disabled the function, and calling it then is an Error that @ does not hold back.
		if ( function_exists( 'set_time_limit' ) ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A long upload must not run out of time.
			@set_time_limit( 900 );
		}
	}

	/**
	 * Sign and send one request.
	 *
	 * @param string               $method  HTTP method.
	 * @param string               $path    Path from the origin, not encoded.
	 * @param array<string,string> $query   Query values by name.
	 * @param array<string,string> $headers Headers to sign besides S3's own.
	 * @param array<string,mixed>  $options Other options of the port.
	 * @param string               $body_hash SHA-256 of the body in hex.
	 * @return array<string,mixed> Answer of the port.
	 */
	private function send( string $method, string $path, array $query, array $headers, array $options, string $body_hash = Free_Library_S3_Signer::EMPTY_BODY ): array {
		$path    = Free_Library_S3_Signer::encode_path( $path );
		$query   = Free_Library_S3_Signer::encode_query( $query );
		$headers = Free_Library_S3_Signer::headers( $method, $this->host, $path, $query, $headers, $this->access_key, $this->secret, $this->region, (int) ( $this->clock )(), $body_hash );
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
