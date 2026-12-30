<?php
/**
 * Folders that were uploaded from somebody's computer (ADR-0233).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Local_Storage', false ) ) {
	require_once __DIR__ . '/class-free-library-local-storage.php';
}
if ( ! class_exists( 'Free_Library_Local_Mount_Allowlist', false ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-local-mount-allowlist.php';
}
if ( ! class_exists( 'Free_Library_Source_Roots_Reader', false ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-source-roots-reader.php';
}

/**
 * Keeps each of them in a folder of its own in the protected root, where a source reads it like any other folder of the
 * server. The root has a name that nobody can choose or configure. The sites of a network share the private folder, so
 * each has a root of its own in it.
 *
 * Beside a folder lies a note: who sends it, how much was announced, and whether all of it has come. Pieces of files lie
 * beside it too, so that a scan never meets half a file.
 */
final class Free_Library_Uploaded_Folders {
	/** Name of the root in the settings of a source. */
	const ALIAS = Free_Library_Source_Roots_Reader::UPLOADED;

	/** Folder in the protected root. */
	const FOLDER = 'uploaded-folders';

	/** Books that the Library can keep, and what describes them: metadata of calibre, and pictures that may be covers. */
	const FORMATS = array( 'epub', 'pdf', 'djvu', 'mobi', 'azw3', 'opf', 'jpg', 'jpeg', 'png', 'webp' );

	/** Most bytes of one request. WordPress holds a request in memory. */
	const PIECE_BYTES = 8388608;

	/** Files one folder may bring. */
	const MAXIMUM_FILES = 50000;

	/** Room that is left on the disk. */
	const SPARE_BYTES = 134217728;

	/** Seconds after which a folder that no source reads is deleted. */
	const LEFT_OVER = 86400;

	/**
	 * Storage that knows the protected root, once it is needed.
	 *
	 * @var object|null
	 */
	private $storage;

	/**
	 * Capture the storage.
	 *
	 * @param object|null $storage Storage with protected_folder(); null composes the local storage.
	 */
	public function __construct( ?object $storage = null ) {
		$this->storage = $storage;
	}

	/** The local storage, which looks for its folders when it is first asked. */
	private function storage(): object {
		$this->storage ??= new Free_Library_Local_Storage( false );
		return $this->storage;
	}

	/** Where the root of this site lies in the protected root. */
	private static function where(): string {
		return is_multisite() ? self::FOLDER . '/' . get_current_blog_id() : self::FOLDER;
	}

	/** The root of these folders, without a slash at its end, or null while there is none. */
	public function root(): ?string {
		$root = $this->storage()->protected_folder( self::where(), false );
		return is_string( $root ) ? rtrim( $root, '/' ) : null;
	}

	/**
	 * The folder a source reads when it is one of these.
	 *
	 * @param array<string,mixed>|null $configuration Settings of the source.
	 * @return string|null Its id.
	 */
	public static function of( ?array $configuration ): ?string {
		$id = self::ALIAS === ( $configuration['mount_alias'] ?? null ) ? ( $configuration['folder'] ?? null ) : null;
		return self::valid_id( $id ) ? $id : null;
	}

	/**
	 * Make an empty folder.
	 *
	 * @param int $user  Who will send its files.
	 * @param int $files How many are announced.
	 * @param int $bytes How large they are together.
	 * @return array{state:'ok',id:string}|array{state:'error',code:string}
	 */
	public function make( int $user, int $files, int $bytes ): array {
		if ( $user < 1 || $files < 1 || $files > self::MAXIMUM_FILES || $bytes < 1 ) {
			return self::refused( 'upload_empty' );
		}
		$root = $this->storage()->protected_folder( self::where(), true );
		if ( ! is_string( $root ) ) {
			return self::refused( 'upload_no_folder' );
		}
		if ( ! self::has_room( $root, $bytes ) ) {
			return self::refused( 'upload_no_room' );
		}
		$id   = bin2hex( random_bytes( 16 ) );
		$note = array(
			'user'  => $user,
			'files' => $files,
			'bytes' => $bytes,
			'open'  => true,
		);
		if ( null === $this->storage()->protected_folder( self::where() . '/' . $id, true ) || ! self::write( $root . $id . '.json', $note ) ) {
			$this->remove( $id );
			return self::refused( 'upload_no_folder' );
		}
		return array(
			'state' => 'ok',
			'id'    => $id,
		);
	}

	/**
	 * What is known of a folder without looking into it. Another request may change it at any time.
	 *
	 * @phpstan-impure
	 * @param string $id Folder.
	 * @return array{user:int,files:int,bytes:int,open:bool}|null
	 */
	public function note( string $id ): ?array {
		$root = $this->root();
		$path = null === $root || ! self::valid_id( $id ) ? null : $root . '/' . $id . '.json';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file of the Library's own.
		$note = null !== $path && is_file( $path ) ? json_decode( (string) file_get_contents( $path ), true ) : null;
		if ( ! is_array( $note ) || ! is_int( $note['user'] ?? null ) || ! is_int( $note['files'] ?? null ) || ! is_int( $note['bytes'] ?? null ) || ! is_bool( $note['open'] ?? null ) ) {
			return null;
		}
		return array(
			'user'  => $note['user'],
			'files' => $note['files'],
			'bytes' => $note['bytes'],
			'open'  => $note['open'],
		);
	}

	/**
	 * Whether a name is that of an uploaded folder, for whoever knows no more than the name. In doubt it is.
	 *
	 * @param string $name First folder on the way to a file.
	 */
	public function may_be_one( string $name ): bool {
		$root = $this->root();
		return self::valid_id( $name ) && ( null === $root || is_dir( $root . '/' . $name ) );
	}

	/**
	 * The files that are there, whole.
	 *
	 * @param string $id Folder.
	 * @return array<array-key,int>|null Bytes by path, or null when there is no such folder.
	 */
	public function files( string $id ): ?array {
		$folder = $this->folder( $id );
		if ( null === $folder ) {
			return null;
		}
		$files = array();
		$tree  = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $folder, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $tree as $file ) {
			if ( $file instanceof SplFileInfo && $file->isFile() && ! $file->isLink() ) {
				$files[ substr( $file->getPathname(), strlen( $folder ) + 1 ) ] = (int) $file->getSize();
			}
		}
		return $files;
	}

	/**
	 * Take bytes of a file.
	 *
	 * Pieces of two senders, such as two windows, are never put together: each sender's lie apart, and the file is the one
	 * that was whole last.
	 *
	 * @param string $id     Folder.
	 * @param string $path   Path of the file in it.
	 * @param int    $size   Bytes of the whole file.
	 * @param int    $from   Where these begin.
	 * @param string $bytes  The bytes.
	 * @param string $sender What the sender calls itself.
	 * @return array{state:'ok',received:int,complete:bool}|array{state:'error',code:string}
	 */
	public function take( string $id, string $path, int $size, int $from, string $bytes, string $sender ): array {
		$folder = $this->folder( $id );
		$note   = null === $folder ? null : $this->note( $id );
		if ( null === $folder || null === $note || ! $note['open'] ) {
			return self::refused( 'upload_closed' );
		}
		if ( ! self::may_be_named( $id, $path ) ) {
			return self::refused( 'upload_name' );
		}
		$came = strlen( $bytes );
		if ( $size < 1 || $from < 0 || $came < 1 || $from + $came > $size || $came > self::PIECE_BYTES || 1 !== preg_match( '/\A[0-9a-f]{16,64}\z/', $sender ) ) {
			return self::refused( 'upload_piece' );
		}
		$target = $folder . '/' . $path;
		clearstatcache( true, $target );
		if ( is_file( $target ) && filesize( $target ) === $size ) {
			return self::received( $size, true );
		}
		$pieces = $this->storage()->protected_folder( self::where() . '/' . $id . '.parts', true );
		$part   = $pieces . hash( 'sha256', $sender . '/' . $size . '/' . $path ) . '.part';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.PHP.NoSilencedErrors.Discouraged -- A file of the Library's own, written in pieces.
		$handle = null === $pieces ? false : @fopen( $part, 'c+b' );
		if ( false === $handle ) {
			return self::refused( 'upload_no_folder' );
		}
		try {
			if ( ! flock( $handle, LOCK_EX | LOCK_NB ) ) {
				return self::refused( 'upload_busy' );
			}
			$held = fstat( $handle );
			clearstatcache( true, $part );
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- One that is gone is no longer this one.
			if ( false === $held || @fileinode( $part ) !== $held['ino'] ) {
				// Another request finished the file while this one waited for the lock. It is in its place now, and not to be cut.
				return self::refused( 'upload_busy' );
			}
			$here = (int) $held['size'];
			// A piece that is begun again replaces what came after its beginning; one that leaves a gap cannot be used.
			if ( $from > $here ) {
				return self::received( $here, false );
			}
			// Room was asked for when the upload began, but others write to the disk as well.
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Some hosts do not say; then it is found out while writing.
			$free = function_exists( 'disk_free_space' ) ? @disk_free_space( $folder ) : false;
			if ( ( false !== $free && $free < $came + self::SPARE_BYTES ) || ! ftruncate( $handle, $from ) || 0 !== fseek( $handle, $from ) || ! self::put( $handle, $bytes ) ) {
				ftruncate( $handle, $from );
				return self::refused( 'upload_no_room' );
			}
			if ( $from + $came < $size ) {
				return self::received( $from + $came, false );
			}
			// Another window may have finished the upload meanwhile. What came later would never be looked at.
			$note = $this->note( $id );
			if ( null === $note || ! $note['open'] ) {
				return self::refused( 'upload_closed' );
			}
			return $this->place( $part, $folder, $path ) ? self::received( $size, true ) : self::refused( 'upload_name' );
		} finally {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the file opened above.
		}
	}

	/**
	 * Say that nothing more will come.
	 *
	 * @param string $id Folder.
	 * @return bool False when there is no such folder, or nothing in it.
	 */
	public function close( string $id ): bool {
		$note = $this->note( $id );
		$root = $this->root();
		if ( null === $note || null === $root || array() === ( $this->files( $id ) ?? array() ) ) {
			return false;
		}
		$note['open'] = false;
		if ( ! self::write( $root . '/' . $id . '.json', $note ) ) {
			return false;
		}
		self::delete_tree( $root . '/' . $id . '.parts' );
		return true;
	}

	/**
	 * Delete a file that the Library has made its own, and the folders it leaves empty.
	 *
	 * @param string $locator Path of the file under the root, as a source names it.
	 */
	public function let_go( string $locator ): void {
		$root  = $this->root();
		$slash = strpos( $locator, '/' );
		$id    = false === $slash ? '' : substr( $locator, 0, $slash );
		if ( null === $root || ! self::valid_id( $id ) || ! Free_Library_Local_Mount_Allowlist::valid_locator( $locator ) || null === $this->folder( $id ) ) {
			return;
		}
		$path = $root . '/' . $locator;
		if ( self::linked( $root, $locator ) || ! is_file( $path ) ) {
			return;
		}
		wp_delete_file( $path );
		// The folder itself stays: a source without its folder would look broken.
		for ( $folder = dirname( $path ); strlen( $folder ) > strlen( $root . '/' . $id ); $folder = dirname( $folder ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.PHP.NoSilencedErrors.Discouraged -- Folders of the Library's own; one that is not empty stays.
			if ( ! @rmdir( $folder ) ) {
				break;
			}
		}
	}

	/**
	 * Delete a folder with everything in it.
	 *
	 * @param string $id Folder.
	 */
	public function remove( string $id ): void {
		$root = $this->root();
		if ( null === $root || ! self::valid_id( $id ) ) {
			return;
		}
		self::delete_tree( $root . '/' . $id );
		self::delete_tree( $root . '/' . $id . '.parts' );
		wp_delete_file( $root . '/' . $id . '.json' );
	}

	/**
	 * Delete the folders that no source reads.
	 *
	 * @param list<string> $read Folders that sources read.
	 */
	public function sweep( array $read ): void {
		$root = $this->root();
		foreach ( null === $root ? array() : (array) scandir( $root ) as $entry ) {
			$id = 1 === preg_match( '/\A([0-9a-f]{32})(?:\.parts|\.json|\.json\.new)?\z/', (string) $entry, $found ) ? $found[1] : '';
			$path = $root . '/' . $entry;
			// Its other parts may have gone with the first.
			if ( '' !== $id && ! in_array( $id, $read, true ) && file_exists( $path ) && (int) filemtime( $path ) < time() - self::LEFT_OVER ) {
				$this->remove( $id );
			}
		}
	}

	/** Most bytes of one request here: what the server takes, and no more than fits into memory. */
	public static function piece_bytes(): int {
		$server = (int) wp_max_upload_size();
		return $server > 0 ? min( self::PIECE_BYTES, $server ) : self::PIECE_BYTES;
	}

	/**
	 * Whether a value is the id of a folder.
	 *
	 * @param mixed $id Value.
	 * @phpstan-assert-if-true =string $id
	 */
	private static function valid_id( mixed $id ): bool {
		return is_string( $id ) && 1 === preg_match( '/\A[0-9a-f]{32}\z/', $id );
	}

	/**
	 * Whether a file may have this path: one that a source can name, of a format that a scan makes something of.
	 *
	 * @param string $id   Folder.
	 * @param string $path Path in it.
	 */
	private static function may_be_named( string $id, string $path ): bool {
		return Free_Library_Local_Mount_Allowlist::valid_locator( $id . '/' . $path ) && in_array( strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ), self::FORMATS, true );
	}

	/**
	 * The path of a folder that is there.
	 *
	 * @param string $id Folder.
	 */
	private function folder( string $id ): ?string {
		$folder = self::valid_id( $id ) ? $this->storage()->protected_folder( self::where() . '/' . $id, false ) : null;
		return is_string( $folder ) ? rtrim( $folder, '/' ) : null;
	}

	/**
	 * Move a whole file to its place.
	 *
	 * @param string $part   Where it was collected.
	 * @param string $folder Its folder.
	 * @param string $path   Its path in that.
	 */
	private function place( string $part, string $folder, string $path ): bool {
		$parent = dirname( $path );
		if ( '.' !== $parent && null === $this->storage()->protected_folder( self::where() . '/' . basename( $folder ) . '/' . $parent, true ) ) {
			return false;
		}
		$target = $folder . '/' . $path;
		if ( is_link( $target ) || is_dir( $target ) ) {
			return false;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors.Discouraged -- Files of the Library's own on one disk; a failure is answered.
		return @chmod( $part, 0600 ) && @rename( $part, $target );
	}

	/**
	 * Whether a link lies on the way to a file.
	 *
	 * @param string $root    Root.
	 * @param string $locator Path under it.
	 */
	private static function linked( string $root, string $locator ): bool {
		foreach ( explode( '/', $locator ) as $level ) {
			$root .= '/' . $level;
			if ( is_link( $root ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Write bytes where the file stands.
	 *
	 * @param resource $handle File.
	 * @param string   $bytes  Bytes.
	 */
	private static function put( $handle, string $bytes ): bool {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.PHP.NoSilencedErrors.Discouraged -- A file of the Library's own; a full disk is answered.
		return strlen( $bytes ) === @fwrite( $handle, $bytes ) && fflush( $handle );
	}

	/**
	 * Write a note, whole or not at all.
	 *
	 * @param string              $path Path.
	 * @param array<string,mixed> $note Note.
	 */
	private static function write( string $path, array $note ): bool {
		$text = wp_json_encode( $note );
		// phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors.Discouraged -- A file of the Library's own; a full disk is answered.
		return is_string( $text ) && strlen( $text ) === @file_put_contents( $path . '.new', $text ) && @chmod( $path . '.new', 0600 ) && @rename( $path . '.new', $path );
	}

	/**
	 * Delete a folder of these with what is in it. Links are deleted and not followed.
	 *
	 * @param string $folder Path.
	 */
	private static function delete_tree( string $folder ): void {
		if ( is_link( $folder ) || ! is_dir( $folder ) ) {
			return;
		}
		$tree = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $folder, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $tree as $entry ) {
			if ( ! $entry instanceof SplFileInfo ) {
				continue;
			}
			if ( $entry->isDir() && ! $entry->isLink() ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.PHP.NoSilencedErrors.Discouraged -- Folders of the Library's own.
				@rmdir( $entry->getPathname() );
			} else {
				wp_delete_file( $entry->getPathname() );
			}
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.PHP.NoSilencedErrors.Discouraged -- A folder of the Library's own.
		@rmdir( $folder );
	}

	/**
	 * Whether the disk has room for the files, and some to spare.
	 *
	 * @param string $folder Folder on it.
	 * @param int    $bytes  Bytes to come.
	 */
	private static function has_room( string $folder, int $bytes ): bool {
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Some hosts do not say; then it is found out while writing.
		$free = function_exists( 'disk_free_space' ) ? @disk_free_space( $folder ) : false;
		return false === $free || $free >= $bytes + self::SPARE_BYTES;
	}

	/**
	 * How much of a file is here.
	 *
	 * @param int  $bytes    Bytes.
	 * @param bool $complete Whether that is all of it.
	 * @return array{state:'ok',received:int,complete:bool}
	 */
	private static function received( int $bytes, bool $complete ): array {
		return array(
			'state'    => 'ok',
			'received' => $bytes,
			'complete' => $complete,
		);
	}

	/**
	 * A refusal.
	 *
	 * @param string $code Reason.
	 * @return array{state:'error',code:string}
	 */
	private static function refused( string $code ): array {
		return array(
			'state' => 'error',
			'code'  => $code,
		);
	}
}
