<?php
/**
 * Writes files of the Library to a Nextcloud or another WebDAV server.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/interface-free-library-storage-client.php';
require_once __DIR__ . '/class-free-library-webdav-client.php';
require_once __DIR__ . '/class-free-library-local-mount-allowlist.php';

/**
 * Reads as Free_Library_WebDAV_Client does, and writes, deletes and lists what lies below a folder (ADR-0230).
 *
 * A Nextcloud takes large files in parts, so that neither its own limits nor those of a server in front of it
 * matter; another server gets them whole. Two more reasons than when reading: `full`, when the account has no
 * room left, and `too_large`, when the server does not take a file of this size.
 */
final class Free_Library_WebDAV_Storage_Client implements Free_Library_Storage_Client {
	use Free_Library_Remote_Source_Answers;

	/** Size above which a Nextcloud gets a file in parts, and the size of a part. Its parts have at least 5 MB. */
	const PART_BYTES = 16777216;
	/** Most parts a Nextcloud takes for one file. */
	const MAXIMUM_PARTS = 10000;
	/** Times a part is sent before the file is given up. */
	const PART_ATTEMPTS = 3;
	/** Longest pause before a part is sent again, in seconds. */
	const LONGEST_PAUSE = 5;
	/** Seconds an upload may stand still. */
	const IDLE_SECONDS = 60;
	/** Seconds the server may take to put the parts together, and how often it is asked afterwards whether it has. */
	const JOINING_SECONDS = 300;
	const JOINING_LOOKS   = 6;
	/** Folders listed for one page, and files after which no other folder is begun. */
	const PAGE_FOLDERS = 20;
	const PAGE_FILES   = 1000;
	/** Longest wait a server can ask for, and the wait when it names none, in seconds. */
	const MAXIMUM_RETRY_AFTER = 3600;
	const DEFAULT_RETRY_AFTER = 60;

	/**
	 * Canonical root URL, ending in `/`.
	 *
	 * @var string
	 */
	private $root;

	/**
	 * Where a Nextcloud takes the parts of large files for this account, ending in `/`; empty for another server.
	 *
	 * @var string
	 */
	private $uploads;

	/**
	 * Basic credentials header value.
	 *
	 * @var string
	 */
	private $authorization;

	/**
	 * Sends the requests.
	 *
	 * @var Free_Library_Source_HTTP_Port
	 */
	private $http;

	/**
	 * Reads.
	 *
	 * @var Free_Library_WebDAV_Client
	 */
	private $reader;

	/**
	 * Waits the seconds it is given.
	 *
	 * @var callable
	 */
	private $pause;

	/**
	 * Folders that are there.
	 *
	 * @var array<string,true>
	 */
	private $folders = array( '' => true );

	/**
	 * Store the root and credentials without contacting the server.
	 *
	 * @param string                        $root     Origin and encoded path, ending in `/`.
	 * @param string                        $login    Login name.
	 * @param string                        $password App password.
	 * @param Free_Library_Source_HTTP_Port $http     Transport.
	 * @param callable|null                 $pause    Waits the seconds it is given; null sleeps.
	 */
	public function __construct( string $root, string $login, #[\SensitiveParameter] string $password, Free_Library_Source_HTTP_Port $http, ?callable $pause = null ) {
		$this->root    = $root;
		$this->uploads = 1 === preg_match( '~\A(.+/remote\.php/dav)/files/([^/]+)/~', $root, $found ) ? $found[1] . '/uploads/' . $found[2] . '/' : '';
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic authentication.
		$this->authorization = 'Basic ' . base64_encode( $login . ':' . $password );
		$this->http          = $http;
		$this->reader        = new Free_Library_WebDAV_Client( $root, $login, $password, $http );
		$this->pause         = $pause ?? 'sleep';
	}

	/**
	 * Read the properties of a file.
	 *
	 * @param string $path Relative path.
	 * @return array<string,mixed> `{state: ok, entry}`.
	 */
	public function stat_file( string $path ): array {
		return $this->reader->stat_file( $path );
	}

	/**
	 * Read the properties of a folder.
	 *
	 * @param string $path Relative path.
	 * @return array<string,mixed> `{state: ok, entry}`.
	 */
	public function stat_folder( string $path ): array {
		return $this->reader->stat_folder( $path );
	}

	/**
	 * Pass the entries of one folder to a callback.
	 *
	 * @param string   $path       Folder.
	 * @param callable $each       Receives an entry.
	 * @param int|null $most_pages Not used: a folder comes in one answer.
	 * @return array<string,mixed>
	 */
	public function list_folder( string $path, callable $each, ?int $most_pages = null ): array {
		return $this->reader->list_folder( $path, $each, $most_pages );
	}

	/**
	 * Read bytes of a file.
	 *
	 * @param string      $path   File.
	 * @param int         $offset First byte.
	 * @param int         $length Number of bytes, within the file.
	 * @param string|null $etag   Strong ETag, or null to learn it with the bytes.
	 * @param callable    $write  Receives the bytes in pieces.
	 * @return array<string,mixed>
	 */
	public function read_range( string $path, int $offset, int $length, ?string $etag, callable $write ): array {
		return $this->reader->read_range( $path, $offset, $length, $etag, $write );
	}

	/**
	 * Write one file, and the folders above it where they are missing.
	 *
	 * With `if_absent` a file that is there is left alone and the answer is `exists`. The server is asked first,
	 * because some do not look at the condition, which then holds between that question and the writing.
	 *
	 * @param string              $path    Path.
	 * @param string              $file    File to send.
	 * @param array<string,mixed> $options `content_type` and `if_absent`.
	 * @return array<string,mixed> `{state: ok, size, etag}`, with a null ETag where the server sent none.
	 */
	public function put_file( string $path, string $file, array $options = array() ): array {
		$type = (string) ( $options['content_type'] ?? 'application/octet-stream' );
		if ( ! Free_Library_Local_Mount_Allowlist::valid_locator( $path ) || 1 !== preg_match( '/\A[\x20-\x7e]{1,255}\z/', $type ) ) {
			return $this->result( 'malformed', 'invalid_request' );
		}
		clearstatcache( true, $file );
		$size = is_file( $file ) && is_readable( $file ) ? filesize( $file ) : false;
		if ( false === $size ) {
			return $this->result( 'malformed', 'no_file' );
		}
		$if_absent = ! empty( $options['if_absent'] );
		if ( $if_absent ) {
			$there = $this->reader->stat_file( $path );
			if ( 'not_found' !== $there['state'] ) {
				return 'ok' === $there['state'] ? $this->result( 'exists' ) : $there;
			}
		}
		$refused = $this->folder_of( $path, (string) ( $options['within'] ?? '' ) );
		if ( null !== $refused ) {
			return $refused;
		}
		return $size > self::PART_BYTES && '' !== $this->uploads
			? $this->put_parts( $path, $file, $size, $type, $if_absent )
			: $this->put_whole( $path, $file, $size, $type, $if_absent );
	}

	/**
	 * Delete a file. One that is not there counts as deleted. A Nextcloud moves it to the deleted files of the account.
	 *
	 * It is looked at first: where somebody has put a folder under this name, all that lies in it would go with it.
	 *
	 * @param string $path Path.
	 * @return array<string,mixed> `{state: ok}`.
	 */
	public function delete_file( string $path ): array {
		if ( ! Free_Library_Local_Mount_Allowlist::valid_locator( $path ) ) {
			return $this->result( 'malformed', 'invalid_path' );
		}
		$there = $this->reader->stat_file( $path );
		if ( 'not_found' === $there['state'] ) {
			return array( 'state' => 'ok' );
		}
		if ( 'ok' !== $there['state'] || $there['entry']['is_folder'] ) {
			return 'ok' === $there['state'] ? $this->result( 'unreadable', 'folder' ) : $there;
		}
		$answer = $this->send( 'DELETE', $this->url( $path ), array(), array( 'timeout' => self::IDLE_SECONDS ) );
		if ( 'answered' !== $answer['state'] ) {
			return $this->transport_failure( $answer );
		}
		return in_array( $answer['status'], array( 200, 204, 404, 410 ), true ) ? array( 'state' => 'ok' ) : $this->status_result( $answer );
	}

	/**
	 * Pass the files of the next folders to a callback, a folder before those in it and all in the order of their names.
	 *
	 * `next` names the last folder that was read. The way on is found from it alone, so it stays good however long
	 * the caller waits, and whatever is made or taken away in the meantime.
	 *
	 * @param string                    $path     Folder.
	 * @param callable                  $each     As for list_folder(); only files are passed.
	 * @param array<string,string>|null $from     `next` of the page before, or null to begin.
	 * @param callable|null             $each_odd Receives each name that cannot be a path.
	 * @return array<string,mixed> `{state: ok, entries, odd, next}`. Nothing is passed unless the state is ok.
	 */
	public function list_page( string $path, callable $each, ?array $from = null, ?callable $each_odd = null ): array {
		$after   = $from['after'] ?? null;
		$waiting = array( $path );
		if ( null !== $after ) {
			$waiting = $this->still_after( $path, $after );
			if ( ! array_is_list( $waiting ) ) {
				return $waiting;
			}
		}
		$files = array();
		$odd   = array();
		$total = 0;
		for ( $listed = 0; array() !== $waiting && $listed < self::PAGE_FOLDERS && count( $files ) < self::PAGE_FILES; $listed++ ) {
			$folder = array_pop( $waiting );
			$inside = $this->look_into( $folder );
			if ( 'not_found' === $inside['state'] && $folder !== $path ) {
				continue; // Taken away since the folder above was read.
			}
			if ( 'ok' !== $inside['state'] ) {
				return $inside;
			}
			array_push( $files, ...$inside['files'] );
			array_push( $odd, ...$inside['names'] );
			array_push( $waiting, ...array_reverse( $inside['folders'] ) );
			$total += $inside['odd'];
			$after  = $folder;
		}
		foreach ( $files as $file ) {
			$each( $file );
		}
		foreach ( null === $each_odd ? array() : $odd as $name ) {
			$each_odd( $name );
		}
		return array(
			'state'   => 'ok',
			'entries' => count( $files ),
			'odd'     => count( $odd ) + $total,
			'next'    => array() === $waiting || null === $after ? null : array( 'after' => $after ),
		);
	}

	/**
	 * Whether somebody without the login is handed a file.
	 *
	 * @param string $path Path.
	 * @return bool|null True when it is handed out, false when refused, null when nobody can say.
	 */
	public function open_to_strangers( string $path ): ?bool {
		if ( ! Free_Library_Local_Mount_Allowlist::valid_locator( $path ) ) {
			return null;
		}
		$answer = $this->http->request(
			'GET',
			$this->url( $path ),
			array(
				'headers'   => array(
					'Range'           => 'bytes=0-0',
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
		if ( in_array( $answer['status'], array( 200, 206, 416 ), true ) ) {
			return true;
		}
		// Some send a stranger to the page for logging in.
		return in_array( $answer['status'], array( 401, 403, 302, 303 ), true ) ? false : null;
	}

	/**
	 * What lies directly in a folder.
	 *
	 * @param string $folder Folder.
	 * @return array<string,mixed> `{state: ok, files, folders, names, odd}`: entries, paths in the order of their
	 *                             names, names that cannot be a path, and how many the reader could not make out.
	 */
	private function look_into( string $folder ): array {
		$files   = array();
		$folders = array();
		$names   = array();
		$listed  = $this->reader->list_folder(
			$folder,
			static function ( array $entry ) use ( &$files, &$folders, &$names ): void {
				if ( ! Free_Library_Local_Mount_Allowlist::valid_locator( $entry['path'] ) ) {
					$names[] = $entry['path'];
				} elseif ( $entry['is_folder'] ) {
					$folders[] = $entry['path'];
				} else {
					$files[] = $entry;
				}
			}
		);
		if ( 'ok' !== $listed['state'] ) {
			return $listed;
		}
		sort( $folders, SORT_STRING );
		return array(
			'state'   => 'ok',
			'files'   => $files,
			'folders' => $folders,
			'names'   => $names,
			'odd'     => $listed['odd'],
		);
	}

	/**
	 * The folders that come after one that was read, the next of them last.
	 *
	 * @param string $path  Folder that is listed.
	 * @param string $after The last folder that was read, in it or itself.
	 * @return list<string>|array<string,mixed> Paths, or the answer of a server that did not say.
	 */
	private function still_after( string $path, string $after ): array {
		$below   = $after === $path ? '' : substr( $after, '' === $path ? 0 : strlen( $path ) + 1 );
		$waiting = array();
		$at      = $path;
		foreach ( '' === $below ? array() : explode( '/', $below ) as $name ) {
			$next   = '' === $at ? $name : $at . '/' . $name;
			$inside = $this->look_into( $at );
			if ( 'not_found' === $inside['state'] ) {
				return $waiting;
			}
			if ( 'ok' !== $inside['state'] ) {
				return $inside;
			}
			array_push( $waiting, ...array_reverse( array_filter( $inside['folders'], static fn( string $folder ): bool => strcmp( $folder, $next ) > 0 ) ) );
			$at = $next;
		}
		$inside = $this->look_into( $at );
		if ( 'ok' !== $inside['state'] ) {
			return 'not_found' === $inside['state'] ? $waiting : $inside;
		}
		array_push( $waiting, ...array_reverse( $inside['folders'] ) );
		return $waiting;
	}

	/**
	 * Make the folder of a file where it is missing, and those above it.
	 *
	 * @param string $path   File or folder.
	 * @param string $within Folder that has to be there, or empty.
	 * @return array<string,mixed>|null Why it is not there, or null when it is.
	 */
	private function folder_of( string $path, string $within ): ?array {
		$slash  = strrpos( $path, '/' );
		$folder = false === $slash ? '' : substr( $path, 0, $slash );
		if ( isset( $this->folders[ $folder ] ) ) {
			return null;
		}
		$found = $this->reader->stat_folder( $folder );
		if ( 'not_found' === $found['state'] ) {
			if ( '' !== $within && str_starts_with( $within . '/', $folder . '/' ) ) {
				return $this->result( 'refused', 'folder_gone' );
			}
			$refused = $this->folder_of( $folder, $within );
			if ( null !== $refused ) {
				return $refused;
			}
			$answer = $this->send( 'MKCOL', $this->url( $folder ) . '/', array(), array( 'timeout' => 30 ) );
			if ( 'answered' !== $answer['state'] ) {
				return $this->transport_failure( $answer );
			}
			// 405: somebody else has made it in the meantime.
			if ( 201 !== $answer['status'] && 405 !== $answer['status'] ) {
				return $this->status_result( $answer );
			}
		} elseif ( 'ok' !== $found['state'] ) {
			return $found;
		} elseif ( ! $found['entry']['is_folder'] ) {
			return $this->result( 'refused', 'not_a_folder' );
		}
		$this->folders[ $folder ] = true;
		return null;
	}

	/**
	 * Write a file in one request.
	 *
	 * @param string $path      Path.
	 * @param string $file      File.
	 * @param int    $size      Its size.
	 * @param string $type      Media type.
	 * @param bool   $if_absent Whether only a new file may be made.
	 * @return array<string,mixed>
	 */
	private function put_whole( string $path, string $file, int $size, string $type, bool $if_absent ): array {
		$this->more_time();
		$answer = $this->send(
			'PUT',
			$this->url( $path ),
			array( 'Content-Type' => $type ) + ( $if_absent ? array( 'If-None-Match' => '*' ) : array() ),
			array(
				'body_file'   => $file,
				'body_offset' => 0,
				'body_length' => $size,
				'timeout'     => self::IDLE_SECONDS,
			)
		);
		return $this->written( $answer, $size, $if_absent );
	}

	/**
	 * Write a large file to a Nextcloud in parts, which it then puts together under the name of the file.
	 *
	 * The parts are given up after any failure, so that no file comes of them.
	 *
	 * @param string $path      Path.
	 * @param string $file      File.
	 * @param int    $size      Its size.
	 * @param string $type      Media type.
	 * @param bool   $if_absent Whether only a new file may be made.
	 * @return array<string,mixed>
	 */
	private function put_parts( string $path, string $file, int $size, string $type, bool $if_absent ): array {
		$folder  = $this->uploads . 'carlina-' . bin2hex( random_bytes( 16 ) );
		$headers = array(
			'Destination'     => $this->url( $path ),
			'OC-Total-Length' => (string) $size,
		);
		$answer  = $this->send( 'MKCOL', $folder, $headers, array( 'timeout' => 30 ) );
		if ( 'answered' !== $answer['state'] ) {
			return $this->transport_failure( $answer );
		}
		if ( 201 !== $answer['status'] ) {
			// An old Nextcloud, or one that does not take parts.
			return in_array( $answer['status'], array( 404, 405, 501 ), true ) ? $this->put_whole( $path, $file, $size, $type, $if_absent ) : $this->status_result( $answer );
		}
		$done = false;
		try {
			$length = max( self::PART_BYTES, (int) ceil( $size / self::MAXIMUM_PARTS ) );
			for ( $number = 1, $offset = 0; $offset < $size; $number++, $offset += $length ) {
				$part = $this->put_part( $folder . sprintf( '/%05d', $number ), $headers, $file, $offset, min( $length, $size - $offset ) );
				if ( null !== $part ) {
					return $part;
				}
			}
			$result = $this->join( $folder, $path, $headers + array( 'Content-Type' => $type ), $size, $if_absent );
			$done   = 'ok' === $result['state'];
			return $result;
		} finally {
			if ( ! $done ) {
				// Where this fails too, the Nextcloud clears unfinished uploads by itself after a day.
				$this->send( 'DELETE', $folder, array(), array( 'timeout' => 30 ) );
			}
		}
	}

	/**
	 * Send one part, again where the reason may pass.
	 *
	 * @param string               $url     Address of the part.
	 * @param array<string,string> $headers Headers of the upload.
	 * @param string               $file    File.
	 * @param int                  $offset  First byte of the part.
	 * @param int                  $length  Its size.
	 * @return array<string,mixed>|null Why it was not taken, or null when it was.
	 */
	private function put_part( string $url, array $headers, string $file, int $offset, int $length ): ?array {
		for ( $attempt = 1; ; $attempt++ ) {
			$this->more_time();
			$answer = $this->send(
				'PUT',
				$url,
				$headers + array( 'Content-Type' => 'application/octet-stream' ),
				array(
					'body_file'   => $file,
					'body_offset' => $offset,
					'body_length' => $length,
					'timeout'     => self::IDLE_SECONDS,
				)
			);
			$result = $this->written( $answer, $length, false );
			if ( 'ok' === $result['state'] ) {
				return null;
			}
			if ( self::PART_ATTEMPTS === $attempt || ! in_array( $result['state'], array( 'busy', 'unreachable' ), true ) ) {
				return $result;
			}
			( $this->pause )( min( self::LONGEST_PAUSE, max( 1, (int) ( $result['retry_after'] ?? $attempt ) ) ) );
		}
	}

	/**
	 * Have the parts put together under the name of the file.
	 *
	 * A server in front of the Nextcloud can give up waiting while it goes on, so afterwards the file is looked for.
	 *
	 * @param string               $folder    Folder of the parts.
	 * @param string               $path      Path.
	 * @param array<string,string> $headers   Headers of the upload.
	 * @param int                  $size      Size of the file.
	 * @param bool                 $if_absent Whether only a new file may be made.
	 * @return array<string,mixed>
	 */
	private function join( string $folder, string $path, array $headers, int $size, bool $if_absent ): array {
		$this->more_time();
		$answer = $this->send( 'MOVE', $folder . '/.file', $headers + array( 'Overwrite' => $if_absent ? 'F' : 'T' ), array( 'timeout' => self::JOINING_SECONDS ) );
		$late   = 'answered' === $answer['state'] ? in_array( $answer['status'], array( 502, 504, 524 ), true ) : 'timed_out' === ( $answer['reason'] ?? '' );
		for ( $look = 0; $late && $look < self::JOINING_LOOKS; $look++ ) {
			( $this->pause )( self::LONGEST_PAUSE );
			$found = $this->reader->stat_file( $path );
			if ( 'ok' === $found['state'] && $found['entry']['size'] === $size ) {
				return array(
					'state' => 'ok',
					'size'  => $size,
					'etag'  => $found['entry']['etag'],
				);
			}
		}
		return $this->written( $answer, $size, $if_absent );
	}

	/**
	 * What the answer to a writing says.
	 *
	 * @param array<string,mixed> $answer    Answer of the port.
	 * @param int                 $size      Bytes sent.
	 * @param bool                $if_absent Whether only a new file was to be made.
	 * @return array<string,mixed>
	 */
	private function written( array $answer, int $size, bool $if_absent ): array {
		if ( 'answered' !== $answer['state'] ) {
			return $this->transport_failure( $answer );
		}
		if ( in_array( $answer['status'], array( 200, 201, 204 ), true ) ) {
			return array(
				'state' => 'ok',
				'size'  => $size,
				'etag'  => $answer['headers']['oc-etag'] ?? $answer['headers']['etag'] ?? null,
			);
		}
		return 412 === $answer['status'] && $if_absent ? $this->result( 'exists' ) : $this->status_result( $answer );
	}

	/**
	 * State for a status that is not what was wanted.
	 *
	 * @param array<string,mixed> $answer Answer of the port.
	 * @return array<string,mixed>
	 */
	private function status_result( array $answer ): array {
		$status = $answer['status'];
		if ( 401 === $status || 403 === $status ) {
			return $this->result( 'refused', 401 === $status ? 'login' : null );
		}
		if ( 404 === $status || 409 === $status || 410 === $status ) {
			return $this->result( 'not_found' );
		}
		if ( 413 === $status || 507 === $status ) {
			return $this->result( 'refused', 507 === $status ? 'full' : 'too_large' );
		}
		if ( in_array( $status, array( 423, 429, 503 ), true ) ) {
			return $this->busy( $answer );
		}
		return $this->result( $status >= 500 ? 'unreachable' : 'malformed', 'status_' . $status );
	}

	/**
	 * Send one request with the login.
	 *
	 * @param string               $method  Method.
	 * @param string               $url     Address.
	 * @param array<string,string> $headers Headers.
	 * @param array<string,mixed>  $options Options of the port.
	 * @return array<string,mixed> Answer of the port.
	 */
	private function send( string $method, string $url, array $headers, array $options ): array {
		return $this->http->request( $method, $url, array( 'headers' => array( 'Authorization' => $this->authorization ) + $headers ) + $options + array( 'max_bytes' => 65536 ) );
	}

	/**
	 * Encoded URL of a relative path.
	 *
	 * @param string $path Valid relative path.
	 */
	private function url( string $path ): string {
		return $this->root . implode( '/', array_map( 'rawurlencode', explode( '/', $path ) ) );
	}

	/** Give a long upload the time it takes, where the server allows that. */
	private function more_time(): void {
		if ( function_exists( 'set_time_limit' ) ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- Some hosts forbid it.
			@set_time_limit( 300 );
		}
	}
}
