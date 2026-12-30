<?php
/**
 * Files that an agent sends to an address made for one file (ADR-0232).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Local_Storage', false ) ) {
	require_once __DIR__ . '/class-free-library-local-storage.php';
}

/**
 * Hands out the address, collects the bytes in a folder that is not served, and gives the whole file to the ordinary
 * upload, as the person the agent works for. So the formats, the checks and the place of the file are those of the form.
 *
 * Beside the pieces lies a note: who, name, size, until when, and by what the caller was known. Of the key only a hash.
 */
final class Free_Library_Sent_Files {
	/** Folder in the protected root. */
	const FOLDER = 'sent-files';

	/** Event that deletes what belongs to addresses that are over. */
	const HOOK = 'free_library_sent_files';

	/** Most bytes of one request. WordPress holds a request in memory. */
	const PIECE_BYTES = 8388608;

	/** Seconds an address lasts. */
	const LIFETIME = 3600;

	/** Files that may wait for one person at a time. */
	const MAXIMUM_WAITING = 20;

	/** Room that is left on the disk. */
	const SPARE_BYTES = 134217728;

	/** What an OAuth connection must allow. */
	const SCOPES = array( 'library.read', 'library.content.write', 'library.import' );

	/**
	 * Storage that knows the protected root.
	 *
	 * @var object|null
	 */
	private $storage;

	/**
	 * Takes the whole file as the ordinary upload does.
	 *
	 * @var callable(string,string,int,bool):(array<string,mixed>|WP_Error)
	 */
	private $upload;

	/**
	 * Says whether the current user may upload files, as the form asks.
	 *
	 * @var callable():bool
	 */
	private $may_send;

	/**
	 * Capture the ports.
	 *
	 * @param object|null   $storage Storage with protected_folder(); null composes the local storage.
	 * @param callable|null $upload  Takes the path, the name, the most bytes and whether to choose a cover; null is the ordinary upload.
	 * @param callable|null $may     Says whether the current user may upload; null asks the ordinary upload.
	 */
	public function __construct( ?object $storage = null, ?callable $upload = null, ?callable $may = null ) {
		$this->storage  = $storage;
		$this->may_send = $may ?? static fn(): bool => ( new Free_Library_REST_Uploads_Controller() )->may_send_files();
		$this->upload   = $upload ?? static fn( string $path, string $name, int $limit, bool $cover ) => ( new Free_Library_REST_Uploads_Controller() )->stage_sent_file( $path, $name, $limit, $cover );
	}

	/**
	 * Make an address for one file.
	 *
	 * @param int    $user   Person the file comes from.
	 * @param string $name   File name.
	 * @param int    $size   Its bytes.
	 * @param string $sha256 Hash of its content, or an empty string.
	 * @param bool   $cover  Whether the first page becomes the cover.
	 * @return array<string,mixed>|WP_Error
	 */
	public function expect( int $user, string $name, int $size, string $sha256, bool $cover ) {
		$name  = trim( (string) preg_replace( '~[\p{C}/\\\\]+~u', ' ', $name ) );
		$dot   = strrpos( $name, '.' );
		$known = Free_Library_Local_Storage::allowed_extensions();
		if ( '' === $name || strlen( $name ) > 200 || false === $dot || ! in_array( strtolower( substr( $name, $dot + 1 ) ), $known, true ) ) {
			return self::error( 'name' );
		}
		if ( $size < 1 || ( '' !== $sha256 && 1 !== preg_match( '/\A[0-9a-f]{64}\z/', $sha256 ) ) ) {
			return self::error( 'request' );
		}
		if ( $size > self::most() ) {
			return self::error( 'too_large' );
		}
		$proof = self::proof( $user );
		if ( null === $proof ) {
			return self::error( 'refused' );
		}
		$this->sweep();
		$folder = $this->folder( true );
		if ( null === $folder ) {
			return self::error( 'no_folder' );
		}
		if ( $this->waiting( $folder, $user ) >= self::MAXIMUM_WAITING ) {
			return self::error( 'too_many' );
		}
		// For the file, for its copy while it is stored, and for all that others were promised.
		if ( ! self::has_room( $folder, 2 * $size + $this->still_to_come( $folder ) ) ) {
			return self::error( 'no_room' );
		}
		$id   = bin2hex( random_bytes( 16 ) );
		$key  = bin2hex( random_bytes( 32 ) );
		$note = array(
			'user'    => $user,
			'name'    => $name,
			'size'    => $size,
			'sha256'  => $sha256,
			'cover'   => $cover,
			'expires' => min( time() + self::LIFETIME, $proof['exp'] ?? PHP_INT_MAX ),
			'key'     => hash( 'sha256', $key ),
			'proof'   => $proof,
			'file'    => null,
		);
		if ( ! $this->write( $folder . $id, $note ) ) {
			return self::error( 'no_folder' );
		}
		self::sweep_after( $note['expires'] );
		return array(
			'upload_url'          => add_query_arg( 'upload_cap', $key, rest_url( 'free-library/v1/uploads/sent-files/' . $id ) ),
			'upload_method'       => 'PUT',
			'upload_headers'      => array( 'Content-Type' => 'application/octet-stream' ),
			'maximum_piece_bytes' => self::piece_bytes(),
			'expires_at'          => $note['expires'],
			'file_name'           => $name,
			'file_size'           => $size,
		);
	}

	/**
	 * Whether a request may go on: the address is good, so is what the caller was known by when it was made, and the person
	 * may still upload.
	 *
	 * @param string $id  Id of the address.
	 * @param string $key Its key.
	 * @return array<string,mixed>|WP_Error The note.
	 */
	public function may( string $id, #[\SensitiveParameter] string $key ) {
		$folder = 1 === preg_match( '/\A[0-9a-f]{32}\z/', $id ) ? $this->folder( false ) : null;
		$note   = null === $folder ? null : self::read( $folder . $id );
		if ( null === $note || ! hash_equals( $note['key'], hash( 'sha256', $key ) ) || $note['expires'] <= time() ) {
			return self::error( 'gone' );
		}
		return self::still_known( $note['user'], $note['proof'] ) && self::as_person( $note['user'], $this->may_send ) ? $note : self::error( 'refused' );
	}

	/**
	 * Take bytes. With the last of them the file becomes one that waits to be used in an item.
	 *
	 * @param string $id    Id of the address.
	 * @param string $key   Its key.
	 * @param string $range Content-Range, or an empty string for the whole file.
	 * @param string $bytes Body of the request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function take( string $id, #[\SensitiveParameter] string $key, string $range, string $bytes ) {
		$note = $this->may( $id, $key );
		if ( is_wp_error( $note ) ) {
			return $note;
		}
		$from = self::beginning( $range, strlen( $bytes ), $note['size'] );
		if ( null === $from ) {
			return self::error( strlen( $bytes ) > self::piece_bytes() ? 'piece_too_large' : 'range' );
		}
		$path   = $this->folder( false ) . $id;
		$handle = fopen( $path . '.part', 'c+b' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- A file of the Library's own.
		if ( false === $handle ) {
			return self::error( 'no_folder' );
		}
		try {
			if ( ! flock( $handle, LOCK_EX | LOCK_NB ) ) {
				return self::error( 'busy' );
			}
			// Read again under the lock: another request may have brought the file to its end.
			$note = self::read( $path );
			if ( null === $note ) {
				return self::error( 'gone' );
			}
			if ( null !== $note['file'] ) {
				return self::complete( $note['file'] );
			}
			if ( '' === $range ) {
				// The whole file takes the place of what came before, which may have been another one.
				ftruncate( $handle, 0 );
			}
			$here = (int) ( fstat( $handle )['size'] ?? 0 );
			if ( $from > $here ) {
				return self::so_far( $here, 409 );
			}
			if ( '' !== $bytes && $from + strlen( $bytes ) > $here ) {
				if ( ! self::has_room( dirname( $path ), strlen( $bytes ) ) || ! self::put( $handle, $from, $bytes ) ) {
					return self::error( 'no_room' );
				}
				$here = $from + strlen( $bytes );
			}
			return $here < $note['size'] ? self::so_far( $here, 202 ) : $this->finish( $path, $handle, $note );
		} finally {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the file opened above.
		}
	}

	/**
	 * The Library is switched off: nothing that waits will be asked for, and nobody would clean up.
	 *
	 * @param bool $everywhere Whether that is so for all sites of a network.
	 */
	public static function switched_off( bool $everywhere = false ): void {
		$sites = $everywhere && is_multisite() ? get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		) : array( null );
		foreach ( $sites as $site ) {
			if ( null !== $site ) {
				switch_to_blog( $site );
			}
			wp_clear_scheduled_hook( self::HOOK );
			( new self() )->sweep( true );
			if ( null !== $site ) {
				restore_current_blog();
			}
		}
	}

	/**
	 * Do something as a person, and then be who one was.
	 *
	 * @param int      $user Person.
	 * @param callable $work What to do.
	 */
	private static function as_person( int $user, callable $work ): mixed {
		$before = get_current_user_id();
		wp_set_current_user( $user );
		try {
			return $work();
		} finally {
			wp_set_current_user( $before );
		}
	}

	/**
	 * Delete what belongs to addresses that are no longer good, and look again when the next one is over.
	 *
	 * @param bool $all Whether to delete the others as well.
	 */
	public function sweep( bool $all = false ): void {
		$folder = $this->folder( false );
		$ids    = array();
		foreach ( null === $folder ? array() : (array) scandir( $folder ) as $entry ) {
			if ( 1 === preg_match( '/\A([0-9a-f]{32})\.(?:part|json|new)\z/', (string) $entry, $found ) ) {
				$ids[ $found[1] ][] = $folder . $entry;
			}
		}
		$over = array();
		foreach ( $ids as $id => $paths ) {
			$note = self::read( $folder . $id );
			// What has no note was left over, unless it has only just been begun.
			$until = null === $note ? max( array_map( 'filemtime', $paths ) ) + self::LIFETIME : $note['expires'];
			if ( ( $all || $until <= time() ) && ! self::is_busy( $folder . $id . '.part' ) ) {
				array_map( 'wp_delete_file', $paths );
			} else {
				$over[] = max( $until, time() );
			}
		}
		if ( array() !== $over && ! $all ) {
			self::sweep_after( min( $over ) );
		}
	}

	/**
	 * Have this looked at a little after a time, unless that will happen before.
	 *
	 * @param int $time Time.
	 */
	private static function sweep_after( int $time ): void {
		$next = wp_next_scheduled( self::HOOK );
		if ( false === $next || $next > $time + 2 * MINUTE_IN_SECONDS ) {
			wp_schedule_single_event( $time + MINUTE_IN_SECONDS, self::HOOK );
		}
	}

	/**
	 * Whether a request is at work on a file: one that is being stored may outlast its address.
	 *
	 * @param string $path The file.
	 */
	private static function is_busy( string $path ): bool {
		// phpcs:disable WordPress.WP.AlternativeFunctions -- A file of the Library's own.
		$handle = is_file( $path ) ? fopen( $path, 'r+b' ) : false;
		if ( false === $handle ) {
			return false;
		}
		$free = flock( $handle, LOCK_EX | LOCK_NB );
		fclose( $handle );
		// phpcs:enable WordPress.WP.AlternativeFunctions
		return ! $free;
	}

	/**
	 * Whether an address is one of these on this site.
	 *
	 * @param mixed $url Address.
	 */
	public static function is_own_address( mixed $url ): bool {
		if ( ! is_string( $url ) || 1 !== preg_match( '~/uploads/sent-files/([0-9a-f]{32})(?=[?&])~', rawurldecode( $url ), $found )
			|| 1 !== preg_match( '/[?&]upload_cap=([0-9a-f]{64})\z/', $url, $key ) ) {
			return false;
		}
		return add_query_arg( 'upload_cap', $key[1], rest_url( 'free-library/v1/uploads/sent-files/' . $found[1] ) ) === $url;
	}

	/** Most bytes of one file. */
	public static function most(): int {
		return max( 1, (int) apply_filters( 'free_library_max_sent_file_bytes', 2 * 1024 * 1024 * 1024 ) );
	}

	/** Most bytes of one request here: what the server takes, and no more than fits into memory. */
	private static function piece_bytes(): int {
		$server = (int) wp_max_upload_size();
		return $server > 0 ? min( self::PIECE_BYTES, $server ) : self::PIECE_BYTES;
	}

	/**
	 * Hand the whole file to the ordinary upload.
	 *
	 * @param string              $path   Path without its ending.
	 * @param resource            $handle The file, locked.
	 * @param array<string,mixed> $note   Its note.
	 * @return WP_REST_Response|WP_Error
	 */
	private function finish( string $path, $handle, array $note ) {
		// The place may be far away, and somebody in between may stop waiting. The answer is kept for when it is asked for again.
		ignore_user_abort( true );
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 );
		}
		if ( '' !== $note['sha256'] && ! hash_equals( $note['sha256'], (string) hash_file( 'sha256', $path . '.part' ) ) ) {
			ftruncate( $handle, 0 );
			return self::error( 'differs' );
		}
		$answer = self::as_person( $note['user'], fn() => Free_Library_Origins::by_agent( fn() => ( $this->upload )( $path . '.part', $note['name'], self::most(), $note['cover'] ) ) );
		if ( is_wp_error( $answer ) ) {
			$data = $answer->get_error_data();
			if ( (int) ( is_array( $data ) ? ( $data['status'] ?? 500 ) : 500 ) < 500 ) {
				// It will not be taken the next time either.
				ftruncate( $handle, 0 );
			}
			return $answer;
		}
		$note['file'] = $answer;
		if ( ! $this->write( $path, $note ) ) {
			// Without the answer a further request would store the file once more. So the address is over.
			wp_delete_file( $path . '.json' );
		}
		ftruncate( $handle, 0 );
		return self::complete( $answer );
	}

	/**
	 * The answer to the last piece, and to every request after it.
	 *
	 * @param array<string,mixed> $file What the ordinary upload said.
	 */
	private static function complete( array $file ): WP_REST_Response {
		return new WP_REST_Response( array( 'complete' => true ) + $file, 201 );
	}

	/**
	 * How much has arrived.
	 *
	 * @param int $here   Bytes.
	 * @param int $status HTTP status.
	 */
	private static function so_far( int $here, int $status ): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'complete'       => false,
				'received_bytes' => $here,
			),
			$status
		);
	}

	/**
	 * Where the bytes of a request belong.
	 *
	 * @param string $range Content-Range, or an empty string for the whole file.
	 * @param int    $came  Bytes that came.
	 * @param int    $size  Size of the file.
	 * @return int|null First byte, or null when the request does not fit the file.
	 */
	private static function beginning( string $range, int $came, int $size ): ?int {
		if ( $came > self::piece_bytes() ) {
			return null;
		}
		if ( '' === $range ) {
			return $came === $size ? 0 : null;
		}
		if ( 'bytes */' . $size === $range ) {
			return 0 === $came ? 0 : null;
		}
		if ( 1 !== preg_match( '~\Abytes ([0-9]{1,15})-([0-9]{1,15})/([0-9]{1,15})\z~', $range, $found ) ) {
			return null;
		}
		list( , $from, $to, $all ) = array_map( 'intval', $found );
		return $all === $size && $to < $size && $came === $to - $from + 1 && $came > 0 ? $from : null;
	}

	/**
	 * Write a piece at its place.
	 *
	 * @param resource $handle File.
	 * @param int      $from   First byte.
	 * @param string   $bytes  The piece.
	 */
	private static function put( $handle, int $from, string $bytes ): bool {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.PHP.NoSilencedErrors.Discouraged -- A file of the Library's own; a full disk is answered.
		if ( 0 === fseek( $handle, $from ) && strlen( $bytes ) === @fwrite( $handle, $bytes ) && fflush( $handle ) ) {
			return true;
		}
		// Half a piece is none.
		ftruncate( $handle, $from );
		return false;
	}

	/**
	 * By what the caller is known now, so that a file is refused once that is withdrawn.
	 *
	 * @param int $user Person.
	 * @return array{exp?:int,oauth?:array{id:string,exp:int,binding:string},password?:string}|null
	 */
	private static function proof( int $user ): ?array {
		if ( ! Free_Library_MCP_Connect_Adapter::account_eligible( $user ) ) {
			return null;
		}
		try {
			$oauth = Free_Library_OAuth_Context::capture( self::SCOPES );
		} catch ( Throwable $error ) {
			return null;
		}
		if ( null !== $oauth ) {
			return array(
				'exp'   => $oauth['exp'],
				'oauth' => $oauth,
			);
		}
		$password = rest_get_authenticated_app_password();
		return is_string( $password ) && '' !== $password ? array( 'password' => $password ) : null;
	}

	/**
	 * Whether that is still good.
	 *
	 * @param int                 $user  Person.
	 * @param array<string,mixed> $proof From proof().
	 */
	private static function still_known( int $user, array $proof ): bool {
		if ( ! Free_Library_MCP_Connect_Adapter::account_eligible( $user ) ) {
			return false;
		}
		return isset( $proof['oauth'] )
			? Free_Library_OAuth_Context::verify( $proof['oauth'], $user, self::SCOPES )
			: wp_is_application_passwords_available_for_user( $user ) && null !== WP_Application_Passwords::get_user_application_password( $user, (string) ( $proof['password'] ?? '' ) );
	}

	/**
	 * How many files of a person wait.
	 *
	 * @param string $folder Folder.
	 * @param int    $user   Person.
	 */
	private function waiting( string $folder, int $user ): int {
		$waiting = 0;
		foreach ( (array) glob( $folder . '*.json' ) as $path ) {
			$note     = self::read( substr( (string) $path, 0, -5 ) );
			$waiting += null !== $note && $note['user'] === $user && null === $note['file'] ? 1 : 0;
		}
		return $waiting;
	}

	/**
	 * Bytes that were announced and have not arrived, of everybody.
	 *
	 * @param string $folder Folder.
	 */
	private function still_to_come( string $folder ): int {
		$bytes = 0;
		foreach ( (array) glob( $folder . '*.json' ) as $path ) {
			$path = substr( (string) $path, 0, -5 );
			$note = self::read( $path );
			if ( null !== $note && null === $note['file'] ) {
				$bytes += max( 0, $note['size'] - ( is_file( $path . '.part' ) ? (int) filesize( $path . '.part' ) : 0 ) );
			}
		}
		return $bytes;
	}

	/**
	 * Whether the disk has room for so much, and some to spare.
	 *
	 * @param string $folder Folder.
	 * @param int    $bytes  How much.
	 */
	private static function has_room( string $folder, int $bytes ): bool {
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Some hosts do not say; then it is found out while writing.
		$free = function_exists( 'disk_free_space' ) ? @disk_free_space( $folder ) : false;
		return false === $free || $free >= $bytes + self::SPARE_BYTES;
	}

	/**
	 * The folder of the pieces.
	 *
	 * @param bool $create Whether to make it.
	 */
	private function folder( bool $create ): ?string {
		$this->storage ??= new Free_Library_Local_Storage();
		// The sites of a network share the root, and an address is good for one of them.
		return $this->storage->protected_folder( is_multisite() ? self::FOLDER . '/' . get_current_blog_id() : self::FOLDER, $create );
	}

	/**
	 * Read a note.
	 *
	 * @param string $path Path without its ending.
	 * @return array<string,mixed>|null
	 */
	private static function read( string $path ): ?array {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file of the Library's own.
		$note = is_file( $path . '.json' ) ? json_decode( (string) file_get_contents( $path . '.json' ), true ) : null;
		return is_array( $note ) && is_int( $note['user'] ?? null ) && is_string( $note['name'] ?? null ) && is_int( $note['size'] ?? null ) && is_string( $note['sha256'] ?? null )
			&& is_int( $note['expires'] ?? null ) && is_string( $note['key'] ?? null ) && is_array( $note['proof'] ?? null ) && array_key_exists( 'file', $note ) ? $note : null;
	}

	/**
	 * Write a note, whole or not at all.
	 *
	 * @param string              $path Path without its ending.
	 * @param array<string,mixed> $note Note.
	 */
	private function write( string $path, array $note ): bool {
		$text = wp_json_encode( $note );
		// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors.Discouraged -- A file of the Library's own; a full disk is answered.
		return is_string( $text ) && strlen( $text ) === @file_put_contents( $path . '.new', $text ) && @chmod( $path . '.new', 0600 ) && @rename( $path . '.new', $path . '.json' );
		// phpcs:enable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors.Discouraged
	}

	/**
	 * A refusal an agent can act on.
	 *
	 * @param string $why Reason.
	 */
	private static function error( string $why ): WP_Error {
		$reasons = array(
			'name'            => array( 400, 'Give the file name with an ending of a format that the library takes, such as .pdf or .epub.' ),
			'request'         => array( 400, 'Give file_size in bytes, and sha256 as 64 lowercase hexadecimal digits if at all.' ),
			'too_large'       => array( 413, 'The file is larger than the library takes.' ),
			'refused'         => array( 403, 'This connection may not upload files, or it was withdrawn.' ),
			'no_folder'       => array( 503, 'The server has no private folder that it can write to. Ask whoever runs it.' ),
			'no_room'         => array( 507, 'The server has too little room for this file.' ),
			'too_many'        => array( 429, 'Too many files are on their way. Finish those first, or wait until their addresses are over (expires_at).' ),
			'gone'            => array( 410, 'This address is not good any more. Ask for a new one.' ),
			'range'           => array( 400, 'The body does not fit the file. Send all of it, or a piece with Content-Range: bytes first-last/size.' ),
			'piece_too_large' => array( 413, 'Send the file in smaller pieces, with Content-Range: bytes first-last/size. maximum_piece_bytes says how large they may be.' ),
			'busy'            => array( 409, 'The file is being stored, or another piece is being written. Ask again in a few seconds with an empty body and Content-Range: bytes */size.' ),
			'differs'         => array( 422, 'The file that arrived has another sha256 than was announced. Send it again from the beginning.' ),
		);
		return new WP_Error( 'free_library_sent_file_' . $why, $reasons[ $why ][1], array( 'status' => $reasons[ $why ][0] ) );
	}
}
