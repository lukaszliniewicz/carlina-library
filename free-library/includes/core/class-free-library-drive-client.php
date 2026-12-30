<?php
/**
 * Read-only client for the files of one Google Drive (ADR-0229).
 *
 * @package FreeLibrary
 */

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

/**
 * Lists folders and reads byte ranges below the root of one account's Drive.
 *
 * Drive knows files by number. It lets two of one folder share a name, and lets a name hold a `/` or something else
 * that no path can. A path here is made of the names, and such a file has its number in brackets behind its own. Of several with one name the
 * oldest goes without, so that a new copy beside it does not give it another path.
 *
 * What stands for the ETag is the MD5 that Drive keeps of a file's bytes: it changes with them and with
 * nothing else. Google's own documents and shortcuts have no bytes, and are left out. So are the folders into
 * which the library itself uploads.
 *
 * Every answer has a `state`, as for Free_Library_WebDAV_Client.
 *
 * @phpstan-type DriveFile array{id:string,name:string,mimeType:string,size:int|null,md5:string|null,modified:string,created:string,parents:list<string>,trashed:bool}
 */
final class Free_Library_Drive_Client implements Free_Library_Remote_Source_Client {
	use Free_Library_Remote_Source_Answers;

	/** Where the account is asked for. */
	const ABOUT = 'https://www.googleapis.com/drive/v3/about';
	/** Where files are asked for. */
	const FILES = 'https://www.googleapis.com/drive/v3/files';
	/** Fields of one file. */
	const FIELDS = 'id,name,mimeType,size,md5Checksum,modifiedTime,createdTime,parents,trashed';
	/** What Drive calls a folder. */
	const FOLDER = 'application/vnd.google-apps.folder';
	/** Names that cannot stand in a path. */
	const NO_PATH = '~[/\\\\\x00-\x1f\x7f]|\A\.{1,2}\z~';
	/** Files in one answer, the most that Drive gives. */
	const PAGE = 1000;
	/** Most answers for one folder. A folder with more files than a scan accepts is refused before that. */
	const MAXIMUM_PAGES = 20;
	/** Largest answer accepted, in bytes. */
	const MAXIMUM_ANSWER_BYTES = 8388608;
	/** Longest wait that is kept to, in seconds. */
	const MAXIMUM_RETRY_AFTER = 3600;
	/** Wait when Google names none, in seconds. */
	const DEFAULT_RETRY_AFTER = 60;
	/** Reasons for a 403 that ask to be left alone for a while. */
	const BUSY = array( 'rateLimitExceeded', 'userRateLimitExceeded', 'dailyLimitExceeded', 'sharingRateLimitExceeded' );
	/** Reasons for a 403 that are about the one file. */
	const FILE_ONLY = array( 'cannotDownloadFile', 'cannotDownloadAbusiveFile', 'fileNotDownloadable', 'downloadQuotaExceeded', 'insufficientFilePermissions' );

	/**
	 * Number of the folder at the top of the account's Drive.
	 *
	 * @var string
	 */
	private $root;

	/**
	 * Gives an access token, or null when Drive is not connected.
	 *
	 * @var callable():?string
	 */
	private $token;

	/**
	 * Sends the requests.
	 *
	 * @var Free_Library_Source_HTTP_Port
	 */
	private $http;

	/**
	 * Numbers of the folders that the library made for itself.
	 *
	 * @var list<string>
	 */
	private $own;

	/**
	 * Numbers of folders found while this object lives, by path.
	 *
	 * @var array<string,string>
	 */
	private $folders;

	/**
	 * Numbers of files found while this object lives, and of the folders that they lie in, by path.
	 *
	 * @var array<string,array{id:string,above:string}>
	 */
	private $files = array();

	/**
	 * Store the root without asking Google anything.
	 *
	 * @param string                        $root  Number of the folder at the top.
	 * @param callable                      $token Gives an access token, or null.
	 * @param Free_Library_Source_HTTP_Port $http  Transport.
	 * @param list<string>                  $own   Numbers of the library's own folders, which are never listed.
	 */
	public function __construct( string $root, callable $token, Free_Library_Source_HTTP_Port $http, array $own = array() ) {
		$this->root    = $root;
		$this->own     = $own;
		$this->token   = $token;
		$this->http    = $http;
		$this->folders = array( '' => $root );
	}

	/**
	 * Whose Drive the connection is of, and the folder at its top.
	 *
	 * @return array<string,mixed> `{state: ok, account, root}`.
	 */
	public function account(): array {
		$about = $this->read( self::ABOUT . '?fields=' . rawurlencode( 'user(emailAddress)' ) );
		if ( 'ok' !== $about['state'] ) {
			return $about;
		}
		$root = $this->by_number( 'root' );
		if ( 'ok' !== $root['state'] ) {
			return $root;
		}
		$account = $about['body']['user']['emailAddress'] ?? null;
		return is_string( $account ) && '' !== $account ? array(
			'state'   => 'ok',
			'account' => $account,
			'root'    => $root['file']['id'],
		) : $this->result( 'malformed', 'account' );
	}

	/**
	 * A file by its path. What has the name now counts, whatever was found there before.
	 *
	 * @param string $path Relative path.
	 * @return array<string,mixed> `{state: ok, entry}`.
	 */
	public function stat_file( string $path ): array {
		$found = $this->find( $path );
		if ( isset( $this->files[ $path ] ) ) {
			// A reader asks for one range after another, and each would look through the folders again.
			set_transient( $this->memory( $path ), $this->files[ $path ], HOUR_IN_SECONDS );
		}
		return $this->described( $path, $found );
	}

	/**
	 * A folder by its path.
	 *
	 * @param string $path Relative path, empty for the root.
	 * @return array<string,mixed> `{state: ok, entry}`.
	 */
	public function stat_folder( string $path ): array {
		if ( '' !== $path ) {
			return $this->described( $path, $this->find( $path ) );
		}
		$found = $this->by_number( $this->root );
		// Another account is connected now, which knows nothing of this folder.
		if ( 'not_found' === $found['state'] ) {
			return $this->result( 'refused', 'other_account' );
		}
		return $this->described( '', $found );
	}

	/**
	 * Pass the entries of one folder to a callback.
	 *
	 * @param string   $path       Folder.
	 * @param callable $each       Receives `{path, name, is_folder, size, modified_at, etag, file_id, mount_type}`.
	 * @param int|null $most_pages Stop after this many answers, and say `more`.
	 * @return array<string,mixed> `{state: ok, entries, odd, more?}`; `odd` counts what has no file.
	 */
	public function list_folder( string $path, callable $each, ?int $most_pages = null ): array {
		$folder = $this->folder( $path );
		if ( 'ok' !== $folder['state'] ) {
			return $folder;
		}
		$listed = $this->children( $folder['id'], null, $most_pages ?? self::MAXIMUM_PAGES );
		if ( 'ok' !== $listed['state'] ) {
			return $listed;
		}
		if ( $listed['more'] && null === $most_pages ) {
			return $this->result( 'malformed', 'too_large' );
		}
		$entries = 0;
		foreach ( self::named( $listed['files'] ) as $name => $file ) {
			$name  = (string) $name;
			$below = '' === $path ? $name : $path . '/' . $name;
			$this->remember( $below, $file, $folder['id'] );
			++$entries;
			$each( self::entry( $below, $name, $file ) );
		}
		return array(
			'state'   => 'ok',
			'entries' => $entries,
			'odd'     => $listed['odd'],
		) + ( $listed['more'] ? array( 'more' => true ) : array() );
	}

	/**
	 * Read bytes of the version of a file that has the given ETag, or of any version.
	 *
	 * Drive sends no ETag with the bytes. So the file is looked at after them: they are of the version that is there then.
	 *
	 * @param string      $path   File.
	 * @param int         $offset First byte.
	 * @param int         $length Number of bytes, within the file.
	 * @param string|null $etag   MD5 in quotes, or null to learn it with the bytes.
	 * @param callable    $write  Receives the bytes in pieces.
	 * @return array<string,mixed> `{state: ok, bytes, etag}`.
	 */
	public function read_range( string $path, int $offset, int $length, ?string $etag, callable $write ): array {
		if ( '' === $path || $offset < 0 || $length < 1 || $length > PHP_INT_MAX - $offset ) {
			return $this->result( 'malformed', 'invalid_request' );
		}
		$place = $this->files[ $path ] ?? get_transient( $this->memory( $path ) );
		if ( ! is_array( $place ) || ! is_string( $place['id'] ?? null ) || ! is_string( $place['above'] ?? null ) ) {
			$found = $this->find( $path );
			if ( 'ok' !== $found['state'] ) {
				return $found;
			}
			$place = $this->files[ $path ] ?? null;
			if ( null === $place ) {
				return $this->result( 'not_found', 'folder' );
			}
		}
		$into = $this->temporary_file( 'cl-drive' );
		if ( null === $into ) {
			return $this->result( 'unreachable', 'temporary_file' );
		}
		try {
			$answer = $this->ask(
				self::FILES . '/' . rawurlencode( $place['id'] ) . '?alt=media',
				array(
					'headers'   => array(
						'Range'           => 'bytes=' . $offset . '-' . ( $offset + $length - 1 ),
						'Accept-Encoding' => 'identity',
					),
					'timeout'   => 60,
					'max_bytes' => max( $length, 65536 ),
					'to_file'   => $into,
					'stop_on'   => array( 200 ),
				)
			);
			if ( null === $answer ) {
				return $this->result( 'refused', 'not_connected' );
			}
			if ( 'answered' !== $answer['state'] ) {
				return $this->transport_failure( $answer );
			}
			if ( 416 === $answer['status'] ) {
				return $this->result( 'changed', 'range' );
			}
			if ( 200 === $answer['status'] ) {
				return $this->result( 'malformed', 'range_ignored' );
			}
			if ( 404 === $answer['status'] ) {
				return $this->misplaced( $path );
			}
			if ( 206 !== $answer['status'] ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads back our own temporary file, which the request bounded.
				return $this->failure( $answer, (string) file_get_contents( $into, false, null, 0, 65536 ) );
			}
			if ( ! in_array( strtolower( $answer['headers']['content-encoding'] ?? 'identity' ), array( '', 'identity' ), true ) ) {
				return $this->result( 'malformed', 'encoded' );
			}
			$now = $this->still( $path, $place );
			if ( 'ok' !== $now['state'] ) {
				return $now;
			}
			$answer['headers']['etag'] = (string) self::etag( $now['file'] );
			return $this->deliver_range( $answer, $into, $offset, $length, $length, $etag, $write );
		} finally {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Removes our own temporary file.
			unlink( $into );
		}
	}

	/**
	 * Whether the file that was found at a path is still there, and what it is like now.
	 *
	 * @param string                         $path  File.
	 * @param array{id:string,above:string} $place Its number, and that of its folder.
	 * @return array<string,mixed> `{state: ok, file}`, or `changed` when something else has its place.
	 */
	private function still( string $path, array $place ): array {
		$now = $this->by_number( $place['id'] );
		if ( 'ok' !== $now['state'] && 'not_found' !== $now['state'] ) {
			return $now;
		}
		if ( 'ok' === $now['state'] && ! $now['file']['trashed'] && null !== $now['file']['md5'] && in_array( $place['above'], $now['file']['parents'], true )
			&& in_array( self::last( $path ), array( $now['file']['name'], self::marked( $now['file'] ) ), true ) ) {
			return $now;
		}
		return $this->misplaced( $path );
	}

	/**
	 * Forget where a file was. Whoever asked for it looks for it again.
	 *
	 * @param string $path File.
	 * @return array<string,mixed> `changed`.
	 */
	private function misplaced( string $path ): array {
		unset( $this->files[ $path ] );
		delete_transient( $this->memory( $path ) );
		return $this->result( 'changed', 'place' );
	}

	/**
	 * Name of the transient that knows the number of a file.
	 *
	 * @param string $path File.
	 */
	private function memory( string $path ): string {
		return 'free_library_drive_place_' . md5( $this->root . "\n" . $path );
	}

	/**
	 * The number of a folder. One that was found is not looked for again while this object lives.
	 *
	 * @param string $path Folder, empty for the root.
	 * @return array<string,mixed> `{state: ok, id}`.
	 */
	private function folder( string $path ): array {
		if ( ! isset( $this->folders[ $path ] ) ) {
			$found = $this->find( $path );
			if ( 'ok' !== $found['state'] ) {
				return $found;
			}
			if ( self::FOLDER !== $found['file']['mimeType'] ) {
				return $this->result( 'not_found' );
			}
		}
		return array(
			'state' => 'ok',
			'id'    => $this->folders[ $path ],
		);
	}

	/**
	 * Look for what has a path now.
	 *
	 * @param string $path File or folder.
	 * @return array<string,mixed> `{state: ok, file}`.
	 */
	private function find( string $path ): array {
		$name = self::last( $path );
		if ( '' === $path || '' === $name ) {
			return $this->result( 'malformed', 'invalid_path' );
		}
		$above = $this->folder( self::above( $path ) );
		if ( 'ok' !== $above['state'] ) {
			return $above;
		}
		unset( $this->files[ $path ], $this->folders[ $path ] );
		if ( 1 === preg_match( '/ \[([A-Za-z0-9_-]{20,100})\](?:\.[A-Za-z0-9]{1,8})?\z/', $name, $mark ) ) {
			$found = $this->by_number( $mark[1] );
			if ( 'ok' !== $found['state'] && 'not_found' !== $found['state'] ) {
				return $found;
			}
			if ( 'ok' === $found['state'] && ! $found['file']['trashed'] && in_array( $above['id'], $found['file']['parents'], true ) && self::marked( $found['file'] ) === $name && $this->counts( $found['file'] ) ) {
				$this->remember( $path, $found['file'], $above['id'] );
				return $found;
			}
		}
		$listed = $this->children( $above['id'], $name, self::MAXIMUM_PAGES );
		if ( 'ok' !== $listed['state'] ) {
			return $listed;
		}
		$file = self::named( $listed['files'] )[ $name ] ?? null;
		if ( null === $file ) {
			return $this->result( 'not_found' );
		}
		$this->remember( $path, $file, $above['id'] );
		return array(
			'state' => 'ok',
			'file'  => $file,
		);
	}

	/**
	 * Keep the number of what has a path.
	 *
	 * @param string    $path  Path.
	 * @param DriveFile $file  What is there.
	 * @param string    $above Number of the folder it lies in.
	 */
	private function remember( string $path, array $file, string $above ): void {
		if ( self::FOLDER === $file['mimeType'] ) {
			$this->folders[ $path ] = $file['id'];
		} else {
			$this->files[ $path ] = array(
				'id'    => $file['id'],
				'above' => $above,
			);
		}
	}

	/**
	 * What lies directly in a folder.
	 *
	 * @param string      $folder Number of the folder.
	 * @param string|null $name   Only what has this name.
	 * @param int         $most   Most answers to ask for.
	 * @return array<string,mixed> `{state: ok, files, odd, more}`, only files with bytes and folders.
	 */
	private function children( string $folder, ?string $name, int $most ): array {
		$files = array();
		$odd   = 0;
		$next  = '';
		$query = "'" . self::escaped( $folder ) . "' in parents and trashed = false" . ( null === $name ? '' : " and name = '" . self::escaped( $name ) . "'" );
		for ( $page = 0; $page < $most; $page++ ) {
			$answer = $this->read(
				self::FILES . '?' . http_build_query(
					array(
						'q'        => $query,
						'fields'   => 'nextPageToken,files(' . self::FIELDS . ')',
						'pageSize' => self::PAGE,
						'spaces'   => 'drive',
						// So that a screen for choosing a folder sees them all, however many files lie beside them.
						'orderBy'  => 'folder',
					) + ( '' === $next ? array() : array( 'pageToken' => $next ) ),
					'',
					'&',
					PHP_QUERY_RFC3986
				)
			);
			if ( 'not_found' === $answer['state'] && $folder === $this->root ) {
				return $this->result( 'refused', 'other_account' );
			}
			if ( 'ok' !== $answer['state'] ) {
				return $answer;
			}
			if ( ! is_array( $answer['body']['files'] ?? null ) ) {
				return $this->result( 'malformed', 'files' );
			}
			foreach ( $answer['body']['files'] as $raw ) {
				$file = self::file( $raw );
				if ( null === $file ) {
					return $this->result( 'malformed', 'file' );
				}
				if ( ! $this->counts( $file ) ) {
					++$odd;
				} elseif ( null === $name || $name === $file['name'] ) {
					// Google finds names without regard to capitals.
					$files[] = $file;
				}
			}
			$next = $answer['body']['nextPageToken'] ?? '';
			if ( ! is_string( $next ) || '' === $next ) {
				$next = '';
				break;
			}
		}
		return array(
			'state' => 'ok',
			'files' => $files,
			'odd'   => $odd,
			'more'  => '' !== $next,
		);
	}

	/**
	 * What has a number.
	 *
	 * @param string $number Number of a file or folder.
	 * @return array<string,mixed> `{state: ok, file}`.
	 */
	private function by_number( string $number ): array {
		$answer = $this->read( self::FILES . '/' . rawurlencode( $number ) . '?fields=' . rawurlencode( self::FIELDS ) );
		if ( 'ok' !== $answer['state'] ) {
			return $answer;
		}
		$file = self::file( $answer['body'] );
		return null === $file ? $this->result( 'malformed', 'file' ) : array(
			'state' => 'ok',
			'file'  => $file,
		);
	}

	/**
	 * Read one answer in JSON.
	 *
	 * @param string $url Address.
	 * @return array<string,mixed> `{state: ok, body}`.
	 */
	private function read( string $url ): array {
		$answer = $this->ask(
			$url,
			array(
				'headers'   => array( 'Accept' => 'application/json' ),
				'timeout'   => 60,
				'max_bytes' => self::MAXIMUM_ANSWER_BYTES,
			)
		);
		if ( null === $answer ) {
			return $this->result( 'refused', 'not_connected' );
		}
		if ( 'answered' !== $answer['state'] ) {
			return $this->transport_failure( $answer );
		}
		if ( 200 !== $answer['status'] ) {
			return $this->failure( $answer, (string) $answer['body'] );
		}
		$body = json_decode( (string) $answer['body'], true );
		return is_array( $body ) ? array(
			'state' => 'ok',
			'body'  => $body,
		) : $this->result( 'malformed', 'json' );
	}

	/**
	 * Send one request with the token of the connected account.
	 *
	 * @param string              $url     Address.
	 * @param array<string,mixed> $options Options of the port.
	 * @return array<string,mixed>|null Its answer, or null without a token.
	 */
	private function ask( string $url, array $options ): ?array {
		$token = ( $this->token )();
		if ( ! is_string( $token ) || '' === $token ) {
			return null;
		}
		$options['headers']['Authorization'] = 'Bearer ' . $token;
		return $this->http->request( 'GET', $url, $options );
	}

	/**
	 * State for an answer that is no success. Google says 403 for a limit, for one file and for the whole account.
	 *
	 * @param array<string,mixed> $answer Answer of the port.
	 * @param string              $body   Its body.
	 * @return array<string,mixed>
	 */
	private function failure( array $answer, string $body ): array {
		$status = (int) $answer['status'];
		$said   = json_decode( $body, true );
		$reason = is_array( $said ) ? ( $said['error']['errors'][0]['reason'] ?? null ) : null;
		if ( 429 === $status || 503 === $status || ( 403 === $status && in_array( $reason, self::BUSY, true ) ) ) {
			return $this->busy( $answer );
		}
		if ( 403 === $status && in_array( $reason, self::FILE_ONLY, true ) ) {
			return $this->result( 'unreadable', 'status_403' );
		}
		if ( 401 === $status || 403 === $status ) {
			return $this->result( 'refused' );
		}
		if ( 404 === $status ) {
			return $this->result( 'not_found' );
		}
		return $this->result( $status >= 500 ? 'unreachable' : 'malformed', 'status_' . $status );
	}

	/**
	 * An answer about one file in the words of the interface.
	 *
	 * @param string              $path  Its path.
	 * @param array<string,mixed> $found From find() or by_number().
	 * @return array<string,mixed> `{state: ok, entry}`.
	 */
	private function described( string $path, array $found ): array {
		return 'ok' !== $found['state'] ? $found : array(
			'state' => 'ok',
			'entry' => self::entry( $path, self::last( $path ), $found['file'] ),
		);
	}

	/**
	 * A file as the enumerators and readers take it.
	 *
	 * @param string    $path Its path.
	 * @param string    $name Last part of it.
	 * @param DriveFile $file What Drive says.
	 * @return array{path:string,name:string,is_folder:bool,size:int|null,modified_at:string|null,etag:string|null,file_id:string,mount_type:null}
	 */
	private static function entry( string $path, string $name, array $file ): array {
		$time = strtotime( $file['modified'] );
		return array(
			'path'        => $path,
			'name'        => $name,
			'is_folder'   => self::FOLDER === $file['mimeType'],
			'size'        => $file['size'],
			'modified_at' => false === $time ? null : gmdate( 'Y-m-d H:i:s', $time ),
			'etag'        => self::etag( $file ),
			'file_id'     => $file['id'],
			'mount_type'  => null,
		);
	}

	/**
	 * The MD5 of a file's bytes, written as an ETag.
	 *
	 * @param DriveFile $file What Drive says.
	 */
	private static function etag( array $file ): ?string {
		return null === $file['md5'] ? null : '"' . $file['md5'] . '"';
	}

	/**
	 * Whether something is a folder, or has bytes of its own.
	 *
	 * @param DriveFile $file What Drive says.
	 */
	private function counts( array $file ): bool {
		return self::FOLDER === $file['mimeType'] ? ! in_array( $file['id'], $this->own, true ) : ( null !== $file['md5'] && null !== $file['size'] );
	}

	/**
	 * Files of one folder by the last part of their paths, no two alike.
	 *
	 * @param list<DriveFile> $files Files.
	 * @return array<array-key,DriveFile> PHP turns a name of digits into a number.
	 */
	private static function named( array $files ): array {
		usort( $files, static fn( array $left, array $right ): int => array( $left['created'], $left['id'] ) <=> array( $right['created'], $right['id'] ) );
		$named = array();
		foreach ( $files as $file ) {
			$plain         = $file['name'];
			$own           = isset( $named[ $plain ] ) || 1 === preg_match( self::NO_PATH, $plain ) ? self::marked( $file ) : $plain;
			$named[ $own ] = $file;
		}
		return $named;
	}

	/**
	 * A name with the file's number, for one that another file has too, or that cannot stand in a path.
	 *
	 * @param DriveFile $file File.
	 */
	private static function marked( array $file ): string {
		$name = (string) preg_replace( '~[/\\\\\x00-\x1f\x7f]~', '_', $file['name'] );
		$end  = self::FOLDER !== $file['mimeType'] && 1 === preg_match( '/\.[A-Za-z0-9]{1,8}\z/', $name, $found ) ? $found[0] : '';
		return substr( $name, 0, strlen( $name ) - strlen( $end ) ) . ' [' . $file['id'] . ']' . $end;
	}

	/**
	 * The last part of a path. PHP's basename() loses characters where the server's locale does not know them.
	 *
	 * @param string $path Path.
	 */
	private static function last( string $path ): string {
		$slash = strrpos( $path, '/' );
		return false === $slash ? $path : substr( $path, $slash + 1 );
	}

	/**
	 * The folder a path lies in.
	 *
	 * @param string $path Path.
	 */
	private static function above( string $path ): string {
		$slash = strrpos( $path, '/' );
		return false === $slash ? '' : substr( $path, 0, $slash );
	}

	/**
	 * A text inside the quotes of a question to Drive.
	 *
	 * @param string $text Name or number.
	 */
	private static function escaped( string $text ): string {
		return str_replace( array( '\\', "'" ), array( '\\\\', "\\'" ), $text );
	}

	/**
	 * Admit what Drive says of one file.
	 *
	 * @param mixed $raw Decoded answer.
	 * @return DriveFile|null
	 */
	private static function file( $raw ): ?array {
		if ( ! is_array( $raw ) || ! is_string( $raw['id'] ?? null ) || '' === $raw['id'] || ! is_string( $raw['name'] ?? null ) || ! is_string( $raw['mimeType'] ?? null ) ) {
			return null;
		}
		$size = $raw['size'] ?? null;
		$md5  = $raw['md5Checksum'] ?? null;
		return array(
			'id'       => $raw['id'],
			'name'     => $raw['name'],
			'mimeType' => $raw['mimeType'],
			'size'     => is_string( $size ) && 1 === preg_match( '/\A\d{1,16}\z/', $size ) ? (int) $size : null,
			'md5'      => is_string( $md5 ) && 1 === preg_match( '/\A[0-9a-f]{32}\z/', $md5 ) ? $md5 : null,
			'modified' => is_string( $raw['modifiedTime'] ?? null ) ? $raw['modifiedTime'] : '',
			'created'  => is_string( $raw['createdTime'] ?? null ) ? $raw['createdTime'] : '',
			'parents'  => array_values( array_filter( is_array( $raw['parents'] ?? null ) ? $raw['parents'] : array(), 'is_string' ) ),
			'trashed'  => true === ( $raw['trashed'] ?? null ),
		);
	}
}
