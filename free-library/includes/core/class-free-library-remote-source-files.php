<?php
/**
 * The files of a folder on another server, in a bucket or in Google Drive (ADR-0185, ADR-0189, ADR-0229).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

foreach (
	array(
		'Free_Library_WebDAV_Client'          => 'class-free-library-webdav-client.php',
		'Free_Library_Source_File_Reader'     => 'class-free-library-source-file-reader.php',
		'Free_Library_WebDAV_Scan_Enumerator' => 'class-free-library-webdav-scan-enumerator.php',
		'Free_Library_S3_Client'              => 'class-free-library-s3-client.php',
		'Free_Library_S3_Scan_Enumerator'     => 'class-free-library-s3-scan-enumerator.php',
		'Free_Library_Drive_Client'           => 'class-free-library-drive-client.php',
		'Free_Library_Drive_Scan_Enumerator'  => 'class-free-library-drive-scan-enumerator.php',
		'Free_Library_Local_Mount_Allowlist'  => 'class-free-library-local-mount-allowlist.php',
	) as $free_library_class => $free_library_file
) {
	if ( ! class_exists( $free_library_class, false ) ) {
		require_once __DIR__ . '/' . $free_library_file;
	}
}
unset( $free_library_class, $free_library_file );
if ( ! interface_exists( 'Free_Library_Source_Files', false ) ) {
	require_once __DIR__ . '/interface-free-library-source-files.php';
}

/**
 * The port over a client of another server. A file is read into a temporary copy that
 * only the next read, release() or the end of the object removes.
 *
 * Whatever the server says that is not a clear answer about one file is
 * `unreachable`: nothing may be taken for gone or changed because of it.
 */
final class Free_Library_Remote_Source_Files implements Free_Library_Source_Files {
	/** Largest file fetched whole; of a larger one only the samples are read. */
	const MAX_FETCH_BYTES = 104857600;
	/** Bytes asked for in one request while fetching. */
	const RANGE_BYTES = 8388608;
	/** Seconds after which fetching a whole file is given up. */
	const FETCH_SECONDS = 60;
	/** Domain of the fingerprint of a file. */
	const FINGERPRINT_DOMAIN = 'carlina-library/webdav-file/v1';

	/**
	 * Client of the source's server.
	 *
	 * @var Free_Library_Remote_Source_Client
	 */
	private $client;

	/**
	 * Source UUID.
	 *
	 * @var string
	 */
	private $source_uuid;

	/**
	 * Source configuration generation.
	 *
	 * @var int
	 */
	private $generation;

	/**
	 * The source's folder below the server's root, or null for the root.
	 *
	 * @var string|null
	 */
	private $folder;

	/**
	 * Takes each answer of answers().
	 *
	 * @var callable|null
	 */
	private $report;

	/**
	 * Monotonic clock in seconds.
	 *
	 * @var callable():float
	 */
	private $clock;

	/**
	 * Folders seen since the last answers(): false for one that is gone.
	 *
	 * @var array<string,bool>
	 */
	private $folders = array();

	/**
	 * Temporary copy of the last read().
	 *
	 * @var string|null
	 */
	private $copy = null;

	/**
	 * Fingerprint of the file in the copy.
	 *
	 * @var string|null
	 */
	private $copied = null;

	/**
	 * Capture one source's place without contacting the server.
	 *
	 * @param Free_Library_Remote_Source_Client $client      Client of the source's server.
	 * @param string                            $source_uuid Source UUID, for the enumerator.
	 * @param int                               $generation  Source generation, for the enumerator.
	 * @param string|null                       $folder      The source's folder below the server's root.
	 * @param callable|null                     $report      Takes each answer of answers().
	 * @param callable|null                     $clock       Monotonic clock in seconds; null uses the system's.
	 */
	public function __construct( Free_Library_Remote_Source_Client $client, string $source_uuid, int $generation, ?string $folder, ?callable $report = null, ?callable $clock = null ) {
		$this->client      = $client;
		$this->source_uuid = $source_uuid;
		$this->generation  = $generation;
		$this->folder      = $folder;
		$this->report      = $report;
		$this->clock       = $clock ?? static function (): float {
			return hrtime( true ) / 1000000000;
		};
	}

	/** A copy never outlives the object that made it. */
	public function __destruct() {
		$this->release();
	}

	/**
	 * The fingerprint of a file as a listing or a stat describes it. The ETag
	 * changes with the content; size and time stand in where there is none.
	 *
	 * @param array<string,mixed> $entry Entry of the client.
	 */
	public static function fingerprint( array $entry ): string {
		return hash( 'sha256', self::FINGERPRINT_DOMAIN . "\n" . ( $entry['etag'] ?? $entry['size'] . "\n" . $entry['modified_at'] ) );
	}

	/** Whether the source's folder answers now. */
	public function answers(): string {
		$this->folders = array();
		$answer        = $this->folder_answer();
		if ( null !== $this->report ) {
			( $this->report )( $answer );
		}
		return $answer;
	}

	/**
	 * Look for one file.
	 *
	 * @param string $locator File.
	 */
	public function look( string $locator ): string {
		if ( ! Free_Library_Local_Mount_Allowlist::valid_locator( $locator ) ) {
			return 'unreachable';
		}
		// A file outside a folder that was narrowed is not looked for.
		if ( null !== $this->folder && 0 !== strpos( $locator, $this->folder . '/' ) ) {
			return 'present';
		}
		$parent = self::parent_of( $locator );
		for ( $folder = $parent; '' !== $folder; $folder = self::parent_of( $folder ) ) {
			if ( false === ( $this->folders[ $folder ] ?? null ) ) {
				return 'absent';
			}
		}
		$state = $this->client->stat_file( $locator )['state'];
		if ( 'not_found' !== $state ) {
			// Also what the server cannot open at the moment is there.
			return in_array( $state, array( 'ok', 'unreadable', 'changed' ), true ) ? 'present' : 'unreachable';
		}
		// Is the folder gone too? Then its other files need no request of their own.
		if ( '' !== $parent && $parent !== $this->folder && ! isset( $this->folders[ $parent ] ) ) {
			$state = $this->client->stat_folder( $parent )['state'];
			if ( 'ok' !== $state && 'not_found' !== $state ) {
				return 'unreachable';
			}
			$this->folders[ $parent ] = 'ok' === $state;
		}
		return 'absent';
	}

	/**
	 * Read one observed file.
	 *
	 * @param string $locator     File.
	 * @param int    $size        Observed size in bytes.
	 * @param string $fingerprint Observed fingerprint.
	 * @param bool   $hash        Whether to hash the whole file.
	 */
	public function read( string $locator, int $size, string $fingerprint, bool $hash = true ): array {
		$this->release();
		$etag = null;
		if ( 0 < $size && $size <= self::MAX_FETCH_BYTES ) {
			// The first bytes come with their ETag, so a file that is as observed needs no question before.
			$read = $this->fetch( $locator, $size, $etag, $fingerprint, $hash );
			if ( null !== $etag ) {
				return $read ?? $this->sampled( $locator, $size, $etag );
			}
			if ( null !== $read && 'read_failed' === $read['state'] ) {
				return $read;
			}
		}
		$etag = $this->observed_etag( $locator, $size, $fingerprint );
		if ( is_array( $etag ) ) {
			return $etag;
		}
		if ( $size <= self::MAX_FETCH_BYTES ) {
			$read = $this->fetch( $locator, $size, $etag, $fingerprint, $hash );
			if ( null !== $read ) {
				return $read;
			}
		}
		return $this->sampled( $locator, $size, $etag );
	}

	/**
	 * Look into one observed file with a few short requests.
	 *
	 * @param string   $locator     File.
	 * @param int      $size        Observed size in bytes.
	 * @param string   $fingerprint Observed fingerprint.
	 * @param callable $look        Reads more of it.
	 */
	public function glance( string $locator, int $size, string $fingerprint, callable $look ): array {
		$this->release();
		$state = 'ok';
		$etag  = null;
		// As in read(): the first bytes come with their ETag.
		$first = 0 < $size ? $this->piece( $locator, 0, min( $size, Free_Library_Source_File_Reader::SAMPLE_BYTES ), $etag, $state ) : null;
		if ( null === $first || null === $etag || self::fingerprint( array( 'etag' => $etag ) ) !== $fingerprint ) {
			$first = null;
			$etag  = $this->observed_etag( $locator, $size, $fingerprint );
			if ( is_array( $etag ) ) {
				return $etag;
			}
		}
		$read_at = function ( int $offset, int $length ) use ( $locator, $etag, $first, &$state ): ?string {
			if ( null !== $first && 0 === $offset && strlen( $first ) === $length ) {
				return $first;
			}
			// After a refusal the rest is not asked for: it cannot make the answer whole.
			return 'ok' === $state ? $this->piece( $locator, $offset, $length, $etag, $state ) : null;
		};
		$reached = static function () use ( &$state ): string {
			return $state;
		};
		$state   = 'ok';
		$sample  = Free_Library_Source_File_Reader::sample( $read_at, $size );
		$found   = null === $sample ? null : $look( $sample['pieces'], $read_at );
		// The state is that of the last request, those that the caller made among them.
		if ( null === $sample || 'ok' !== $reached() ) {
			return $this->failed_read( $state );
		}
		return array(
			'state'              => 'ok',
			'head'               => $sample['head'],
			'size'               => $size,
			'sample_fingerprint' => $sample['fingerprint'],
			'found'              => $found,
		);
	}

	/**
	 * Whether the copy still is the observed file. It is our own, so no request is needed.
	 *
	 * @param int    $size        Observed size in bytes.
	 * @param string $fingerprint Observed fingerprint.
	 */
	public function unchanged( int $size, string $fingerprint ): bool {
		if ( null === $this->copy || $fingerprint !== $this->copied ) {
			return false;
		}
		clearstatcache( true, $this->copy );
		return is_file( $this->copy ) && filesize( $this->copy ) === $size;
	}

	/** Remove the temporary copy. */
	public function release(): void {
		if ( null !== $this->copy ) {
			self::remove( $this->copy );
		}
		$this->copy   = null;
		$this->copied = null;
	}

	/**
	 * The enumerator of a scan of this folder.
	 *
	 * @param object $scan_store Scan store.
	 */
	public function enumerator( object $scan_store ): Free_Library_Source_Scan_Enumerator {
		if ( $this->client instanceof Free_Library_S3_Client ) {
			return new Free_Library_S3_Scan_Enumerator( $this->source_uuid, $this->generation, $this->client, $scan_store, $this->folder );
		}
		if ( $this->client instanceof Free_Library_Drive_Client ) {
			return new Free_Library_Drive_Scan_Enumerator( $this->source_uuid, $this->generation, $this->client, $scan_store, $this->folder );
		}
		if ( ! $this->client instanceof Free_Library_WebDAV_Client ) {
			throw new LogicException( 'No scan for this client.' );
		}
		return new Free_Library_WebDAV_Scan_Enumerator( $this->source_uuid, $this->generation, $this->client, $scan_store, $this->folder );
	}

	/** Ask the server about the source's folder, and about the root when the folder is not there. */
	private function folder_answer(): string {
		$stat = $this->client->stat_folder( (string) $this->folder );
		if ( 'ok' === $stat['state'] ) {
			return $stat['entry']['is_folder'] ? 'ready' : 'missing';
		}
		if ( 'refused' === $stat['state'] ) {
			return 'refused';
		}
		return 'not_found' === $stat['state'] && null !== $this->folder && 'ok' === $this->client->stat_folder( '' )['state'] ? 'missing' : 'unreachable';
	}

	/**
	 * What a request about one file that gave no bytes means for the read.
	 *
	 * @param string $state State of the client.
	 * @return array{state:'vanished'|'changed'|'read_failed'|'unreachable'}
	 */
	private function failed_read( string $state ): array {
		if ( 'changed' === $state ) {
			return array( 'state' => 'changed' );
		}
		if ( 'unreadable' === $state ) {
			return array( 'state' => 'read_failed' );
		}
		// A file is only gone from a folder that answers.
		return array( 'state' => 'not_found' === $state && 'ready' === $this->folder_answer() ? 'vanished' : 'unreachable' );
	}

	/**
	 * Ask the server for the ETag of a file, if it still is the observed one.
	 *
	 * @param string $locator     File.
	 * @param int    $size        Observed size in bytes.
	 * @param string $fingerprint Observed fingerprint.
	 * @return string|array{state:'vanished'|'changed'|'read_failed'|'unreachable'} A strong ETag, or why there is none.
	 */
	private function observed_etag( string $locator, int $size, string $fingerprint ) {
		$stat = $this->client->stat_file( $locator );
		if ( 'ok' !== $stat['state'] ) {
			return $this->failed_read( $stat['state'] );
		}
		$entry = $stat['entry'];
		if ( $entry['is_folder'] || $size !== $entry['size'] || self::fingerprint( $entry ) !== $fingerprint ) {
			return array( 'state' => 'changed' );
		}
		// Without a strong ETag the ranges of a file cannot be told to be of one version.
		return null === $entry['etag'] || ! str_starts_with( $entry['etag'], '"' ) ? array( 'state' => 'read_failed' ) : $entry['etag'];
	}

	/**
	 * A short range of one version of a file.
	 *
	 * @param string      $locator File.
	 * @param int         $offset  First byte.
	 * @param int         $length  Number of bytes.
	 * @param string|null $etag    Strong ETag of that version; when null, set to the one that came.
	 * @param string      $state   Set to the state of the client.
	 * @return string|null Exactly the bytes, or null.
	 */
	private function piece( string $locator, int $offset, int $length, ?string &$etag, string &$state ): ?string {
		if ( 0 === $length ) {
			return '';
		}
		$bytes = '';
		$got   = $this->client->read_range(
			$locator,
			$offset,
			$length,
			$etag,
			static function ( string $piece ) use ( &$bytes ): void {
				$bytes .= $piece;
			}
		);
		$state = 'ok' === $got['state'] && strlen( $bytes ) !== $length ? 'unreachable' : $got['state'];
		if ( 'ok' !== $state ) {
			return null;
		}
		$etag ??= $got['etag'] ?? null;
		return $bytes;
	}

	/**
	 * Fetch the whole file into a temporary copy.
	 *
	 * @param string      $locator     File.
	 * @param int         $size        Size in bytes.
	 * @param string|null $etag   Strong ETag of the observed version. When null it is taken from the first bytes, if they are
	 *                            of that version; if it stays null, only `read_failed` says something of the file.
	 * @param string      $fingerprint Observed fingerprint.
	 * @param bool        $hash        Whether to hash the whole file.
	 * @return array<string,mixed>|null Result of read(), or null when the time ran out.
	 */
	private function fetch( string $locator, int $size, ?string &$etag, string $fingerprint, bool $hash ): ?array {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_tempnam -- wp_tempnam() is only loaded in wp-admin.
		$copy = tempnam( function_exists( 'get_temp_dir' ) ? get_temp_dir() : sys_get_temp_dir(), 'cl-file' );
		if ( false === $copy ) {
			return array( 'state' => 'unreachable' );
		}
		$this->copy = $copy;
		// A fatal error or a time limit skips destructors, but not this.
		register_shutdown_function(
			static function () use ( $copy ): void {
				self::remove( $copy );
			}
		);
		$done = false;
		try {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Our own temporary file.
			chmod( $copy, 0600 );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Writes our own temporary file.
			$file = fopen( $copy, 'wb' );
			if ( false === $file ) {
				return array( 'state' => 'unreachable' );
			}
			$deadline = ( $this->clock )() + self::FETCH_SECONDS;
			$write    = static function ( string $piece ) use ( $file ): void {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Writes our own temporary file; its size is checked below.
				fwrite( $file, $piece );
			};
			try {
				for ( $offset = 0; $offset < $size; $offset += self::RANGE_BYTES ) {
					if ( ( $this->clock )() >= $deadline ) {
						return null;
					}
					$got = $this->client->read_range( $locator, $offset, min( self::RANGE_BYTES, $size - $offset ), $etag, $write );
					if ( null === $etag ) {
						if ( 'ok' !== $got['state'] || self::fingerprint( array( 'etag' => $got['etag'] ) ) !== $fingerprint ) {
							return array( 'state' => 'unreadable' === $got['state'] ? 'read_failed' : 'unreachable' );
						}
						$etag = $got['etag'];
					}
					if ( 'ok' !== $got['state'] ) {
						return $this->failed_read( $got['state'] );
					}
				}
			} finally {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the stream opened above.
				fclose( $file );
			}
			clearstatcache( true, $copy );
			$sample = filesize( $copy ) !== $size ? null : Free_Library_Source_File_Reader::sample(
				static function ( int $offset, int $length ) use ( $copy ): ?string {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads our own temporary file.
					$piece = file_get_contents( $copy, false, null, $offset, $length );
					return is_string( $piece ) && strlen( $piece ) === $length ? $piece : null;
				},
				$size
			);
			$full   = null !== $sample && $hash ? hash_file( 'xxh128', $copy ) : null;
			// A copy that is short is the fault of this server's disk, not of the file.
			if ( null === $sample || false === $full ) {
				return array( 'state' => 'unreachable' );
			}
			$done         = true;
			$this->copied = $fingerprint;
			return self::read_result( $copy, $sample, $size, $full );
		} finally {
			if ( ! $done ) {
				$this->release();
			}
		}
	}

	/**
	 * Read only the samples of a file that is not fetched.
	 *
	 * @param string $locator File.
	 * @param int    $size    Size in bytes.
	 * @param string $etag    Strong ETag of the observed version.
	 * @return array<string,mixed> Result of read().
	 */
	private function sampled( string $locator, int $size, string $etag ): array {
		$state  = 'unreachable';
		$sample = Free_Library_Source_File_Reader::sample(
			function ( int $offset, int $length ) use ( $locator, $etag, &$state ): ?string {
				return $this->piece( $locator, $offset, $length, $etag, $state );
			},
			$size
		);
		return null === $sample ? $this->failed_read( $state ) : self::read_result( null, $sample, $size, null );
	}

	/**
	 * A successful read().
	 *
	 * @param string|null                           $path   Temporary copy.
	 * @param array{head:string,fingerprint:string} $sample Head and sample fingerprint.
	 * @param int                                   $size   Size in bytes.
	 * @param string|null                           $full   Hash of the whole file.
	 * @return array{state:'ok',path:string|null,head:string,size:int,sample_fingerprint:string,full_hash:string|null}
	 */
	private static function read_result( ?string $path, array $sample, int $size, ?string $full ): array {
		return array(
			'state'              => 'ok',
			'path'               => $path,
			'head'               => $sample['head'],
			'size'               => $size,
			'sample_fingerprint' => $sample['fingerprint'],
			'full_hash'          => $full,
		);
	}

	/**
	 * The folder part of a locator, empty for the root.
	 *
	 * @param string $locator Locator.
	 */
	private static function parent_of( string $locator ): string {
		$slash = strrpos( $locator, '/' );
		return false === $slash ? '' : substr( $locator, 0, $slash );
	}

	/**
	 * Delete a temporary file if it is there.
	 *
	 * @param string $path File.
	 */
	private static function remove( string $path ): void {
		clearstatcache( true, $path );
		if ( is_file( $path ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Removes our own temporary file.
			unlink( $path );
		}
	}
}
