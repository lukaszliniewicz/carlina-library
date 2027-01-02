<?php
/**
 * Copying one file of a source into the Library's own storage (ADR-0198).
 *
 * The version stays and its file changes place. What has been received stays in
 * a protected working folder, so that the next call goes on where this one
 * stopped. The copy counts only when it is whole, and the version names it in
 * one transaction with its link.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-document-files.php';
if ( ! class_exists( 'Free_Library_File_Store', false ) ) {
	require_once __DIR__ . '/class-free-library-file-store.php';
}
if ( ! class_exists( 'Free_Library_Version_TOC_Rebind', false ) ) {
	require_once __DIR__ . '/class-free-library-version-toc-rebind.php';
}

/**
 * One version, one call at a time.
 *
 * @phpstan-type CopyOutcome array{state:'copied'|'copying'|'busy'|'failed'|'unlinked',reason:string|null}
 */
final class Free_Library_Copy_Into_Library {
	const FOLDER = 'copying';
	/** Room that stays free on the disk. */
	const MARGIN = 524288000;
	/** Working files older than this are swept. */
	const STALE_SECONDS = 172800;

	/**
	 * Ports: store, links, files (linked files), file_store, lock, item_lock,
	 * folder, free and clock. A missing one is composed on first use.
	 *
	 * @var array<string,mixed>
	 */
	private $ports;

	/**
	 * Capture optional precomposed ports.
	 *
	 * @param array<string,mixed> $ports Port overrides.
	 */
	public function __construct( array $ports = array() ) {
		$this->ports = $ports;
	}

	/** Join the Library's daily cleanup. */
	public static function register_hooks(): void {
		add_action( 'free_library_daily_gc', array( self::class, 'daily' ), 10, 0 );
	}

	/** Sweep the working folder. */
	public static function daily(): void {
		( new self() )->sweep();
	}

	/**
	 * Delete working files that nothing has added to for two days.
	 */
	public function sweep(): void {
		$folder = $this->folder( false );
		$files  = null === $folder ? array() : glob( $folder . '*.part' );
		foreach ( is_array( $files ) ? $files : array() as $file ) {
			// A copy that goes on after a long while has not added to its file yet, but it holds the lock.
			$release = $this->lock( (int) basename( $file ) );
			if ( null === $release ) {
				continue;
			}
			clearstatcache( true, $file );
			$changed = filemtime( $file );
			if ( false !== $changed && $changed < $this->now() - self::STALE_SECONDS ) {
				wp_delete_file( $file );
			}
			$release();
		}
	}

	/**
	 * Say why a file was not copied, or a run ended early.
	 *
	 * @param string $reason Reason code.
	 */
	public static function sentence( string $reason ): string {
		$sentences = array(
			'changed'          => __( 'The file has changed at its source and waits for review.', 'free-library' ),
			'missing'          => __( 'The file is no longer at its source.', 'free-library' ),
			'unavailable'      => __( 'The source did not give the file. Try again when it answers.', 'free-library' ),
			'no_space'         => __( 'There is not enough free space on the disk.', 'free-library' ),
			'type_not_allowed' => __( 'The Library does not store files of this type.', 'free-library' ),
			'too_large'        => __( 'The file is too large to encrypt with the memory this server allows.', 'free-library' ),
			'not_whole'        => __( 'The copy did not match the file at the source.', 'free-library' ),
			'storage_failed'   => __( 'The copy could not be stored. Check the storage settings and the server’s error log.', 'free-library' ),
			'interrupted'      => __( 'The copying stopped unexpectedly. Start it again.', 'free-library' ),
		);
		return $sentences[ $reason ] ?? $sentences['storage_failed'];
	}

	/**
	 * Free bytes on the disk where copies go.
	 *
	 * @return int|null Null when it is not known.
	 */
	public function free(): ?int {
		$folder = $this->folder( false );
		if ( isset( $this->ports['free'] ) ) {
			return call_user_func( $this->ports['free'], $folder );
		}
		$path = $folder;
		if ( null === $path ) {
			// Before the first copy there is no folder yet: ask about the one above it.
			$path = ( new Free_Library_Local_Storage( false ) )->protected_root_status()['path'];
			while ( '' !== $path && ! is_dir( $path ) && dirname( $path ) !== $path ) {
				$path = dirname( $path );
			}
		}
		$free = '' !== $path && function_exists( 'disk_free_space' ) ? disk_free_space( $path ) : false;
		return false === $free ? null : (int) $free;
	}

	/**
	 * Copy a version's file, or go on copying it.
	 *
	 * @param int   $version_id Version.
	 * @param int   $actor      Who copies.
	 * @param float $deadline   When to stop reading, in Unix seconds.
	 * @return array{state:string,reason:string|null} `copied`; `copying` when there is more to do; `busy` while another call
	 *         copies this version or the database does not answer; `failed` with a reason code; `unlinked` when the version has no file in a source.
	 * @phpstan-return CopyOutcome
	 */
	public function copy( int $version_id, int $actor, float $deadline ): array {
		$release = $this->lock( $version_id );
		if ( null === $release ) {
			return self::outcome( 'busy' );
		}
		try {
			return $this->locked_copy( $version_id, $actor, $deadline );
		} catch ( Throwable $exception ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Operational failure with no content.
			error_log( 'Free Library: a file could not be copied: ' . get_class( $exception ) );
			return self::failed( 'storage_failed' );
		} finally {
			$release();
		}
	}

	/**
	 * The work of copy(), while no other call copies this version.
	 *
	 * @param int   $version_id Version.
	 * @param int   $actor      Who copies.
	 * @param float $deadline   When to stop reading.
	 * @return array{state:string,reason:string|null}
	 * @phpstan-return CopyOutcome
	 */
	private function locked_copy( int $version_id, int $actor, float $deadline ): array {
		$store   = $this->store();
		$version = null === $store ? null : $store->version( $version_id );
		$read = is_object( $version ) ? $this->links()->read_by_version( array( 'item_version_id' => $version_id ) ) : null;
		// What cannot be read just now says nothing of the file: ask again.
		if ( null === $version || ( null !== $read && 'ok' !== $read['state'] && 'not_found' !== $read['reason_code'] ) ) {
			return self::outcome( 'busy' );
		}
		$link = 'ok' === ( $read['state'] ?? null ) ? $read['link'] : null;
		if ( null !== $link && 'copied' === $link['link_mode'] ) {
			return self::outcome( 'copied' );
		}
		if ( null === $link || ! is_object( $version ) || 'source_object' !== $version->source_type || ! in_array( $version->readiness_status, array( 'ready', Free_Library_Recording_Parts::PART ), true ) ) {
			return self::outcome( 'unlinked' );
		}
		// A held file, like one that is gone or has changed, is refused here.
		$seen = $this->files()->inspect( $version );
		if ( 'ok' !== $seen['state'] ) {
			return self::failed( $seen['state'] );
		}
		$size     = (int) $seen['size'];
		$accepted = $link['accepted_evidence'];
		if ( null !== $accepted['size_bytes'] && $accepted['size_bytes'] !== $size ) {
			return self::failed( 'changed' );
		}
		$folder = $this->folder( true );
		if ( null === $folder ) {
			return self::failed( 'storage_failed' );
		}
		$partial = $folder . $version_id . '-' . substr( $seen['key'], 0, 32 ) . '.part';
		// What was received of other content of this file is of no use.
		$others = glob( $folder . $version_id . '-*.part' );
		foreach ( is_array( $others ) ? $others : array() as $other ) {
			if ( $other !== $partial ) {
				wp_delete_file( $other );
			}
		}
		clearstatcache( true, $partial );
		$have = is_file( $partial ) ? (int) filesize( $partial ) : 0;
		if ( $have > $size ) {
			wp_delete_file( $partial );
			$have = 0;
		}

		$encrypts = free_library_should_encrypt( self::type_by_name( $version ), $size, (string) $version->original_filename );
		// A private item refuses a plain file in Drive, so such a copy stays on the server.
		$provider = 'private' === $version->item_visibility && ! $encrypts && 'google_drive' === $this->file_store()->destination() ? 'local' : 'auto';
		$server   = 'local' === $provider || 'server' === $this->file_store()->destination();
		$free     = $this->free();
		if ( null !== $free && $free < $size - $have + ( $server ? $size : 0 ) + self::MARGIN ) {
			return self::failed( 'no_space' );
		}

		if ( $have < $size || ! is_file( $partial ) ) {
			$received = $this->receive( $version, $partial, $have, $size, $deadline );
			if ( null !== $received ) {
				return $received;
			}
			// There is no time left to store it in this call.
			if ( $this->now() >= $deadline ) {
				return self::outcome( 'copying' );
			}
		}

		$now = $this->files()->inspect( $version );
		if ( 'ok' !== $now['state'] || $now['key'] !== $seen['key'] ) {
			wp_delete_file( $partial );
			return self::failed( 'ok' === $now['state'] ? 'not_whole' : $now['state'] );
		}
		if ( ! self::whole( $partial, $size, $accepted ) ) {
			wp_delete_file( $partial );
			$untouched = hash_equals( Free_Library_Linked_File_Service::content_key( $link, (string) $accepted['etag_fingerprint'] ), $seen['key'] );
			return self::failed( $untouched ? 'not_whole' : 'changed' );
		}

		return $this->keep( $version, $link, $partial, $provider, $actor );
	}

	/**
	 * Add to the working file until it has the size, the time is up or the source gives no more.
	 *
	 * @param object $version  Version.
	 * @param string $partial  Working file.
	 * @param int    $have     Bytes it has.
	 * @param int    $size     Bytes of the file.
	 * @param float  $deadline When to stop.
	 * @return array{state:string,reason:string|null}|null Null when the file is all there.
	 * @phpstan-return CopyOutcome|null
	 */
	private function receive( object $version, string $partial, int $have, int $size, float $deadline ): ?array {
		$opened = $this->files()->open( $version );
		$file   = $opened['file'];
		if ( null === $file ) {
			return self::failed( $opened['state'] );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.PHP.NoSilencedErrors.Discouraged -- A large file of the Library's own, written in pieces.
		$handle = @fopen( $partial, 'ab' );
		$before = $have;
		try {
			if ( false === $handle ) {
				return self::failed( 'storage_failed' );
			}
			if ( $have < $size && null !== $file->ready( $have, $size - $have ) ) {
				return self::failed( 'unavailable' );
			}
			while ( $have < $size ) {
				if ( function_exists( 'set_time_limit' ) ) {
					// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Some hosts forbid it.
					@set_time_limit( 120 );
				}
				$piece = $file->piece();
				if ( '' === $piece ) {
					break;
				}
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.PHP.NoSilencedErrors.Discouraged -- Checked below.
				if ( @fwrite( $handle, $piece ) !== strlen( $piece ) ) {
					return self::failed( 'storage_failed' );
				}
				$have += strlen( $piece );
				if ( $this->now() >= $deadline ) {
					break;
				}
			}
		} finally {
			$file->close();
			if ( is_resource( $handle ) ) {
				fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the working file.
			}
		}
		if ( $have >= $size ) {
			return null;
		}
		// A source that gave something is asked for the rest next time.
		return $have > $before ? self::outcome( 'copying' ) : self::failed( 'unavailable' );
	}

	/**
	 * Whether the working file is what the Library knew of the file.
	 *
	 * @param string              $path     Working file.
	 * @param int                 $size     Bytes it should have.
	 * @param array<string,mixed> $accepted Accepted evidence of the link.
	 */
	private static function whole( string $path, int $size, array $accepted ): bool {
		clearstatcache( true, $path );
		if ( filesize( $path ) !== $size ) {
			return false;
		}
		if ( null === $accepted['full_hash'] && null === $accepted['sample_fingerprint'] ) {
			return true;
		}
		$by_samples = Free_Library_Source_Link_Store::by_samples( $accepted );
		$content = array(
			'size_bytes'         => $accepted['size_bytes'],
			'full_hash'          => $by_samples ? null : hash_file( 'xxh128', $path ),
			'sample_fingerprint' => null,
		);
		if ( $by_samples ) {
			$sample                        = Free_Library_Source_File_Reader::sample(
				static function ( int $offset, int $length ) use ( $path ): ?string {
					$bytes = 0 === $length ? '' : file_get_contents( $path, false, null, $offset, $length );
					return is_string( $bytes ) && strlen( $bytes ) === $length ? $bytes : null;
				},
				$size
			);
			$content['sample_fingerprint'] = $sample['fingerprint'] ?? null;
		}
		return Free_Library_Source_Link_Store::same_content( $content, $accepted );
	}

	/**
	 * Store the finished copy and make the version name it.
	 *
	 * @param object              $version  Version.
	 * @param array<string,mixed> $link     Its link, as copied.
	 * @param string              $partial  Working file.
	 * @param string              $provider Where to store.
	 * @param int                 $actor    Who copies.
	 * @return array{state:string,reason:string|null}
	 * @phpstan-return CopyOutcome
	 */
	private function keep( object $version, array $link, string $partial, string $provider, int $actor ): array {
		if ( function_exists( 'set_time_limit' ) ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Some hosts forbid it.
			@set_time_limit( 300 );
		}
		$name = (string) $version->original_filename;
		if ( '' === $name ) {
			$name = 'file-' . $version->id;
		}
		if ( '' === pathinfo( $name, PATHINFO_EXTENSION ) ) {
			$name .= '.' . strtolower( (string) $version->file_type );
		}
		$type   = Free_Library_Document_Files::detected_type( $partial );
		$stored = $this->file_store()->put( $partial, sanitize_file_name( $name ), '' === $type ? self::type_by_name( $version ) : $type, true, $provider, false, true );
		if ( is_wp_error( $stored ) ) {
			$reason = array(
				'unsupported_file_type'       => 'type_not_allowed',
				'upload_encryption_too_large' => 'too_large',
			)[ $stored->get_error_code() ] ?? 'storage_failed';
			if ( 'storage_failed' !== $reason ) {
				wp_delete_file( $partial );
			}
			return self::failed( $reason );
		}

		$unlock  = $this->item_lock( (int) $version->item_id );
		$outcome = 'changed';
		try {
			if ( null !== $unlock ) {
				$outcome = $this->store()->switch_file( $link, $stored, $actor, $this->links() );
			}
		} finally {
			if ( 'ok' !== $outcome && 'unknown' !== $outcome ) {
				$this->file_store()->discard( $stored );
			}
			if ( null !== $unlock ) {
				$unlock();
			}
		}
		if ( 'ok' === $outcome ) {
			wp_delete_file( $partial );
			free_library_bump_public_cache_version();
			if ( $stored['written_through'] ?? true ) {
				// Otherwise the original of an uploaded folder stays until its source is removed.
				$this->files()->let_go( $link );
			}
			return self::outcome( 'copied' );
		}
		// The next call reads the version and its link anew.
		return 'changed' === $outcome ? self::outcome( 'copying' ) : self::failed( 'storage_failed' );
	}

	/**
	 * The media type a file name stands for, before the file is here.
	 *
	 * @param object $version Version.
	 */
	private static function type_by_name( object $version ): string {
		$known = wp_check_filetype( (string) $version->original_filename );
		return (string) ( $known['type'] ? $known['type'] : 'application/octet-stream' );
	}

	/**
	 * The working folder, ending in a slash.
	 *
	 * @param bool $create Whether to make it.
	 */
	private function folder( bool $create ): ?string {
		if ( isset( $this->ports['folder'] ) ) {
			return call_user_func( $this->ports['folder'], $create );
		}
		return ( new Free_Library_Local_Storage( false ) )->protected_folder( self::FOLDER, $create );
	}

	/** Now, in Unix seconds. */
	private function now(): float {
		return isset( $this->ports['clock'] ) ? (float) call_user_func( $this->ports['clock'] ) : microtime( true );
	}

	/**
	 * Keep other calls off a version.
	 *
	 * @param int $version_id Version.
	 * @return callable|null Releases the lock; null when another call has it.
	 */
	private function lock( int $version_id ): ?callable {
		if ( isset( $this->ports['lock'] ) ) {
			return call_user_func( $this->ports['lock'], $version_id );
		}
		global $wpdb;
		// GET_LOCK names are server-wide: database and prefix scope this one.
		$name = 'free_library_copy_' . substr( hash( 'sha256', ( defined( 'DB_NAME' ) ? (string) DB_NAME : '' ) . '|' . $wpdb->prefix ), 0, 16 ) . '_' . $version_id;
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $name ) ) ) {
			return null;
		}
		return static function () use ( $wpdb, $name ): void {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
		};
	}

	/**
	 * Take the storage lock of an item, as a takeover does.
	 *
	 * @param int $item_id Item.
	 */
	private function item_lock( int $item_id ): ?callable {
		if ( isset( $this->ports['item_lock'] ) ) {
			return call_user_func( $this->ports['item_lock'], $item_id );
		}
		if ( true !== Free_Library_Media_Storage_Migration::acquire_item_storage_lock( $item_id ) ) {
			return null;
		}
		return static function () use ( $item_id ): void {
			Free_Library_Media_Storage_Migration::release_item_storage_lock( $item_id );
		};
	}

	/** The copy store. */
	private function store(): ?object {
		$this->ports['store'] ??= Free_Library_Source_Composition::copy_store();
		return $this->ports['store'];
	}

	/** The link store. */
	private function links(): object {
		$this->ports['links'] ??= Free_Library_Source_Composition::link_store();
		return $this->ports['links'];
	}

	/** The service that reads files in their sources. */
	private function files(): object {
		$this->ports['files'] ??= new Free_Library_Linked_File_Service();
		return $this->ports['files'];
	}

	/** Where files are stored. */
	private function file_store(): object {
		$this->ports['file_store'] ??= new Free_Library_File_Store();
		return $this->ports['file_store'];
	}

	/**
	 * An outcome without a failure.
	 *
	 * @param 'copied'|'copying'|'busy'|'unlinked' $state State.
	 * @return array{state:'copied'|'copying'|'busy'|'unlinked',reason:null}
	 */
	private static function outcome( string $state ): array {
		return array(
			'state'  => $state,
			'reason' => null,
		);
	}

	/**
	 * A failed copy.
	 *
	 * @param string $reason Reason code.
	 * @return array{state:'failed',reason:string}
	 */
	private static function failed( string $reason ): array {
		return array(
			'state'  => 'failed',
			'reason' => $reason,
		);
	}
}
