<?php
/**
 * Catalogue files that wait to be imported.
 *
 * Each lies in the protected media root under a random name, with a small note
 * beside it of who uploaded it, when, and what it was called. The name a person
 * gave is only ever shown, never used as a path.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Catalogue_File', false ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-catalogue-file.php';
}

/**
 * Take, read and delete uploaded catalogue files.
 */
final class Free_Library_Catalogue_Uploads {
	/** How long a file waits for somebody to go on with it. */
	const KEEP_SECONDS = 86400;

	/**
	 * Storage that knows the protected root, composed on first use: the job runner makes this class on every pass.
	 *
	 * @var object|null
	 */
	private $storage;

	/**
	 * Moves an upload of this request to its place; false when the file is none.
	 *
	 * @var callable
	 */
	private $move;

	/**
	 * Capture the ports.
	 *
	 * @param object|null   $storage Storage with protected_folder(); null composes the local storage.
	 * @param callable|null $move    Takes the temporary path and the destination; null takes HTTP uploads only.
	 */
	public function __construct( ?object $storage = null, ?callable $move = null ) {
		$this->storage = $storage;
		$this->move    = $move ?? static function ( string $from, string $to ): bool {
			// phpcs:ignore Generic.PHP.ForbiddenFunctions.Found -- Only a file that came with this request may be taken.
			return is_uploaded_file( $from ) && move_uploaded_file( $from, $to );
		};
	}

	/**
	 * Take one uploaded file.
	 *
	 * @param mixed $file One entry of $_FILES.
	 * @param int   $user Who uploads it.
	 * @return array<string,mixed> `state` ok with `upload`; or error with a `code`.
	 */
	public function accept( $file, int $user ): array {
		$error = is_array( $file ) && is_int( $file['error'] ?? null ) ? $file['error'] : UPLOAD_ERR_NO_FILE;
		if ( UPLOAD_ERR_INI_SIZE === $error || UPLOAD_ERR_FORM_SIZE === $error ) {
			return self::error( 'file_too_large' );
		}
		if ( UPLOAD_ERR_NO_FILE === $error ) {
			return self::error( 'file_missing' );
		}
		if ( UPLOAD_ERR_OK !== $error || ! is_string( $file['tmp_name'] ?? null ) ) {
			return self::error( 'file_unreadable' );
		}
		$folder = $this->folder( true );
		$upload = bin2hex( random_bytes( 16 ) );
		if ( null === $folder ) {
			return self::error( 'no_private_folder' );
		}
		if ( ! call_user_func( $this->move, $file['tmp_name'], $folder . $upload ) ) {
			return self::error( 'file_unreadable' );
		}
		// phpcs:disable WordPress.PHP.NoSilencedErrors.Discouraged -- A file that cannot be read is a finite refusal.
		@chmod( $folder . $upload, 0600 );
		$size = (int) @filesize( $folder . $upload );
		if ( $size > Free_Library_Catalogue_File::MAX_BYTES ) {
			$this->delete( $upload );
			return self::error( 'file_too_large' );
		}
		$hash = (string) @hash_file( 'sha256', $folder . $upload );
		$meta = array(
			'user'   => $user,
			'name'   => self::clean_name( $file['name'] ?? '' ),
			'size'   => $size,
			'sha256' => $hash,
			'time'   => time(),
		);
		// phpcs:enable WordPress.PHP.NoSilencedErrors.Discouraged
		if ( 0 === $size ) {
			$this->delete( $upload );
			return self::error( 'format_unknown' );
		}
		if ( '' === $hash || ! $this->write( $upload, $meta ) ) {
			$this->delete( $upload );
			return self::error( 'file_unreadable' );
		}
		return array(
			'state'  => 'ok',
			'upload' => $upload,
		);
	}

	/**
	 * What is noted of an upload, for whoever uploaded it and while nothing was made of it.
	 *
	 * @param string $upload Name.
	 * @param int    $user   Who asks.
	 * @return array{user:int,name:string,size:int,sha256:string,time:int}|null
	 */
	public function mine( string $upload, int $user ): ?array {
		$meta = $this->note( $upload );
		return null !== $meta && $meta['user'] === $user && ! isset( $meta['source'] ) && null !== $this->bytes( $upload ) ? $meta : null;
	}

	/**
	 * The note of an upload.
	 *
	 * @param string $upload Name.
	 * @return array{user:int,name:string,size:int,sha256:string,time:int,source?:string}|null
	 */
	public function note( string $upload ): ?array {
		$path = $this->path( $upload, '.json' );
		if ( null === $path || ! is_file( $path ) ) {
			return null;
		}
		$meta = json_decode( (string) file_get_contents( $path ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file of the Library's own.
		return is_array( $meta ) && is_int( $meta['user'] ?? null ) && is_string( $meta['name'] ?? null ) && is_int( $meta['size'] ?? null ) && is_string( $meta['sha256'] ?? null ) && is_int( $meta['time'] ?? null ) ? $meta : null;
	}

	/**
	 * Note that a source was made of an upload, so that it is no longer one to go on with.
	 *
	 * @param string $upload Name.
	 * @param string $source Source uuid.
	 */
	public function taken( string $upload, string $source ): void {
		$meta = $this->note( $upload );
		if ( null !== $meta ) {
			$this->write( $upload, array( 'source' => $source ) + $meta );
		}
	}

	/**
	 * The content of a waiting file.
	 *
	 * @param string $upload Name.
	 * @return string|null
	 */
	public function bytes( string $upload ): ?string {
		$path = $this->path( $upload, '' );
		if ( null === $path || ! is_file( $path ) || is_link( $path ) ) {
			return null;
		}
		$bytes = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file of the Library's own.
		return false === $bytes ? null : $bytes;
	}

	/**
	 * Keep a waiting file for another day, since somebody is going on with it.
	 *
	 * @param string $upload Name.
	 */
	public function keep( string $upload ): void {
		$path = $this->path( $upload, '' );
		if ( null !== $path && is_file( $path ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch, WordPress.PHP.NoSilencedErrors.Discouraged -- A file of the Library's own; without it the day only counts from the upload.
			@touch( $path );
		}
	}

	/**
	 * Delete a file and its note. One that is gone already is fine.
	 *
	 * @param string $upload Name.
	 */
	public function delete( string $upload ): void {
		foreach ( array( '', '.json', '.new' ) as $suffix ) {
			$path = $this->path( $upload, $suffix );
			if ( null !== $path && is_file( $path ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged -- A file of the Library's own; the daily clean-up tries again.
				@unlink( $path );
			}
		}
	}

	/**
	 * The files that wait, with when each was last written or gone on with.
	 *
	 * @return array<string,int> Time by name.
	 */
	public function waiting(): array {
		$folder  = $this->folder( false );
		$waiting = array();
		foreach ( null === $folder ? array() : (array) scandir( $folder ) as $entry ) {
			if ( preg_match( '/^([0-9a-f]{32})(?:\.json|\.new)?$/D', (string) $entry, $found ) ) {
				$time                 = (int) filemtime( $folder . $entry );
				$waiting[ $found[1] ] = max( $time, $waiting[ $found[1] ] ?? 0 );
			}
		}
		return $waiting;
	}

	/**
	 * The name of a file as it may be shown: no path, no control characters.
	 *
	 * @param mixed $name Name the browser sent.
	 */
	public static function clean_name( $name ): string {
		$name = is_string( $name ) && 1 === preg_match( '//u', $name ) ? $name : '';
		$name = (string) preg_replace( '~^.*[/\\\\]~su', '', $name );
		$name = trim( (string) preg_replace( '/[\p{C}]+/u', '', $name ) );
		return '' === $name ? 'catalogue.csv' : mb_substr( $name, 0, 200, 'UTF-8' );
	}

	/**
	 * Write the note of an upload.
	 *
	 * @param string              $upload Name.
	 * @param array<string,mixed> $meta   Note.
	 */
	private function write( string $upload, array $meta ): bool {
		$path = $this->path( $upload, '.json' );
		$new  = $this->path( $upload, '.new' );
		$note = (string) json_encode( $meta ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Read by this class only.
		if ( null === $path || null === $new || '' === $note ) {
			return false;
		}
		// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors.Discouraged -- A local file of the Library's own.
		// On a full disk the note that is there stays whole.
		$written = strlen( $note ) === @file_put_contents( $new, $note ) && @chmod( $new, 0600 ) && @rename( $new, $path );
		if ( ! $written && is_file( $new ) ) {
			@unlink( $new );
		}
		// phpcs:enable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors.Discouraged
		return $written;
	}

	/**
	 * The path of an upload's file, when the name is one and the folder is there.
	 *
	 * @param string $upload Name.
	 * @param string $suffix Nothing for the file, `.json` for its note, `.new` for one that is being written.
	 */
	private function path( string $upload, string $suffix ): ?string {
		$folder = 1 === preg_match( '/^[0-9a-f]{32}$/D', $upload ) ? $this->folder( false ) : null;
		return null === $folder ? null : $folder . $upload . $suffix;
	}

	/**
	 * The folder of this site's files. The protected root may be shared by the sites of a network.
	 *
	 * @param bool $create Whether to make it.
	 */
	private function folder( bool $create ): ?string {
		if ( null === $this->storage ) {
			require_once __DIR__ . '/class-free-library-local-storage.php';
			$this->storage = new Free_Library_Local_Storage( false );
		}
		return $this->storage->protected_folder( is_multisite() ? 'imports/' . get_current_blog_id() : 'imports', $create );
	}

	/**
	 * A refusal.
	 *
	 * @param string $code Fixed code.
	 * @return array{state:'error',code:string}
	 */
	private static function error( string $code ): array {
		return array(
			'state' => 'error',
			'code'  => $code,
		);
	}
}
