<?php
/**
 * One proven read of an observed source file.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads a file that a scan observed and proves, before and after, that it is
 * still the file observed.
 */
final class Free_Library_Source_File_Reader {
	/** Bytes kept for format detection, and the size of each sample. */
	const SAMPLE_BYTES = 65536;
	/** Bytes read at a time while hashing. */
	const CHUNK_BYTES = 1048576;
	/** Seconds after which the full hash is abandoned. */
	const HASH_SECONDS = 60;

	/**
	 * Containment boundary of the source's mount.
	 *
	 * @var Free_Library_Local_Mount_Allowlist
	 */
	private $allowlist;

	/**
	 * Monotonic clock in seconds.
	 *
	 * @var callable():float
	 */
	private $clock;

	/**
	 * Set up the reader.
	 *
	 * @param Free_Library_Local_Mount_Allowlist $allowlist Containment boundary.
	 * @param callable|null                      $clock     Monotonic clock in seconds; null uses the system's.
	 */
	public function __construct( Free_Library_Local_Mount_Allowlist $allowlist, ?callable $clock = null ) {
		$this->allowlist = $allowlist;
		$this->clock     = $clock ?? static function (): float {
			return hrtime( true ) / 1000000000;
		};
	}

	/**
	 * Read one observed file.
	 *
	 * The returned path is for trusted in-process use only.
	 *
	 * @param string $alias            Mount alias.
	 * @param string $locator          Root-relative file locator.
	 * @param int    $size             Observed size in bytes.
	 * @param string $stat_fingerprint Observed stat fingerprint.
	 * @param bool   $hash             Whether to hash the whole file; without it `full_hash` is null.
	 * @param callable|null $look      Reads more of the file while it is open, as Free_Library_Source_Files::glance() says. Its answer is `found`.
	 * @phpstan-param (callable(array<int,string>,callable(int,int):?string):mixed)|null $look
	 * @return array{state:'ok',path:string,head:string,size:int,sample_fingerprint:string,full_hash:string|null,found:mixed}|array{state:'vanished'|'changed'|'read_failed'}
	 */
	public function read( string $alias, string $locator, int $size, string $stat_fingerprint, bool $hash = true, ?callable $look = null ): array {
		$directory = strrpos( $locator, '/' );
		if ( $this->allowlist->in_nextcloud_data_directory( $alias, false === $directory ? null : substr( $locator, 0, $directory ) ) ) {
			return array( 'state' => 'read_failed' );
		}
		$resolved = $this->allowlist->resolve_file( $alias, $locator );
		if ( 'ok' !== $resolved['state'] ) {
			if ( 'not_found' === $resolved['reason_code'] ) {
				return array( 'state' => 'vanished' );
			}
			return array( 'state' => 'conflict' === $resolved['state'] ? 'changed' : 'read_failed' );
		}
		$path = $resolved['path'];

		// Without n (non-blocking), a named pipe swapped in since the check would hold the open for ever.
		// phpcs:disable WordPress.PHP.NoSilencedErrors.Discouraged -- A file may vanish at any moment, and warnings would disclose its path.
		$handle = @fopen( $path, 'rbn' );
		// phpcs:enable WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $handle ) {
			return $this->after_failure( $alias, $locator );
		}
		try {
			if ( ! self::is_observed( fstat( $handle ), $size, $stat_fingerprint ) ) {
				return array( 'state' => 'changed' );
			}
			$broken  = false;
			$read_at = static function ( int $offset, int $length ) use ( $handle, &$broken ): ?string {
				$piece  = self::read_at( $handle, $offset, $length );
				$broken = $broken || null === $piece;
				return $piece;
			};
			$sample  = self::sample( $read_at, $size );
			$full    = null === $sample || ! $hash ? null : $this->full_hash( $handle, $size );
			$found   = null === $sample || null === $look ? null : $look( $sample['pieces'], $read_at );
			// Whoever looked into the file cannot tell one that is damaged from a disk that gave nothing.
			if ( null === $sample || false === $full || $broken ) {
				// A file cut short while being read has changed; anything else is a failed read.
				clearstatcache( true, $path );
				return self::is_observed( fstat( $handle ), $size, $stat_fingerprint ) ? $this->after_failure( $alias, $locator ) : array( 'state' => 'changed' );
			}
			clearstatcache( true, $path );
			if ( ! self::is_observed( fstat( $handle ), $size, $stat_fingerprint ) ) {
				return array( 'state' => 'changed' );
			}
		} finally {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the read-only source handle.
		}

		// The handle keeps the old file open: the name must still lead to it.
		$after = $this->allowlist->resolve_file( $alias, $locator );
		if ( 'ok' !== $after['state'] ) {
			return array( 'state' => 'not_found' === $after['reason_code'] ? 'vanished' : 'changed' );
		}
		if ( $after['path'] !== $path || ! self::is_observed( $after['leaf_stat'], $size, $stat_fingerprint ) ) {
			return array( 'state' => 'changed' );
		}

		return array(
			'state'              => 'ok',
			'path'               => $path,
			'head'               => $sample['head'],
			'size'               => $size,
			'sample_fingerprint' => $sample['fingerprint'],
			'full_hash'          => $full,
			'found'              => $found,
		);
	}

	/**
	 * Say whether a path read earlier still holds the observed file, for a
	 * caller that went on to read it by name.
	 *
	 * @param string $path             Path that read() returned.
	 * @param int    $size             Observed size in bytes.
	 * @param string $stat_fingerprint Observed stat fingerprint.
	 * @return bool
	 */
	public function unchanged( string $path, int $size, string $stat_fingerprint ): bool {
		clearstatcache( true, $path );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- The file may be gone, and a warning would disclose its path.
		return self::is_observed( @lstat( $path ), $size, $stat_fingerprint );
	}

	/**
	 * Compare native stat data with the observation.
	 *
	 * @param mixed  $stat             Native stat result.
	 * @param int    $size             Observed size in bytes.
	 * @param string $stat_fingerprint Observed stat fingerprint.
	 * @return bool
	 * @phpstan-impure The same open handle may answer differently later.
	 */
	private static function is_observed( $stat, int $size, string $stat_fingerprint ): bool {
		if ( ! is_array( $stat ) ) {
			return false;
		}
		$current = Free_Library_Local_Mount_Scan_Enumerator::stat_fingerprint( $stat );
		return null !== $current && $size === $stat['size'] && hash_equals( $stat_fingerprint, $current );
	}

	/**
	 * Say why a read failed, by looking again.
	 *
	 * @param string $alias   Mount alias.
	 * @param string $locator Root-relative file locator.
	 * @return array{state:'vanished'|'read_failed'}
	 */
	private function after_failure( string $alias, string $locator ): array {
		$again = $this->allowlist->resolve_file( $alias, $locator );
		return array( 'state' => 'ok' !== $again['state'] && 'not_found' === $again['reason_code'] ? 'vanished' : 'read_failed' );
	}

	/**
	 * Read the head and fingerprint the size with the first, middle and last samples.
	 *
	 * A file on another server is sampled the same way, so that one content has
	 * one fingerprint wherever it lies.
	 *
	 * @param callable $read_at Gives exactly the bytes at an offset and length, or null.
	 * @param int      $size    File size.
	 * @return array{head:string,fingerprint:string,pieces:array<int,string>}|null With what was read, by where it begins. Null on a short or failed read.
	 */
	public static function sample( callable $read_at, int $size ): ?array {
		$ranges  = $size <= 3 * self::SAMPLE_BYTES
			? array( array( 0, $size ) )
			: array(
				array( 0, self::SAMPLE_BYTES ),
				array( intdiv( $size - self::SAMPLE_BYTES, 2 ), self::SAMPLE_BYTES ),
				array( $size - self::SAMPLE_BYTES, self::SAMPLE_BYTES ),
			);
		$pieces  = array();
		foreach ( $ranges as list( $offset, $length ) ) {
			$piece = $read_at( $offset, $length );
			if ( null === $piece ) {
				return null;
			}
			$pieces[ $offset ] = $piece;
		}
		$content = implode( '', $pieces );
		return array(
			'head'        => substr( $content, 0, self::SAMPLE_BYTES ),
			'fingerprint' => hash( 'xxh128', $size . "\0" . $content ),
			'pieces'      => $pieces,
		);
	}

	/**
	 * Read exactly the requested bytes.
	 *
	 * @param resource $handle Open source file.
	 * @param int      $offset Start offset.
	 * @param int      $length Bytes wanted.
	 * @return string|null
	 */
	private static function read_at( $handle, int $offset, int $length ): ?string {
		if ( 0 !== fseek( $handle, $offset ) ) {
			return null;
		}
		$content = '';
		while ( strlen( $content ) < $length ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Bounded read; a failing mount must not warn with its path.
			$chunk = @fread( $handle, $length - strlen( $content ) );
			if ( ! is_string( $chunk ) || '' === $chunk ) {
				return null;
			}
			$content .= $chunk;
		}
		return $content;
	}

	/**
	 * Hash the whole file, giving up at the deadline.
	 *
	 * @param resource $handle Open source file.
	 * @param int      $size   File size.
	 * @return string|false|null The hash, null after the deadline, false on a failed read.
	 */
	private function full_hash( $handle, int $size ) {
		$deadline = ( $this->clock )() + self::HASH_SECONDS;
		$context  = hash_init( 'xxh128' );
		for ( $offset = 0; $offset < $size; $offset += self::CHUNK_BYTES ) {
			if ( ( $this->clock )() >= $deadline ) {
				return null;
			}
			$chunk = self::read_at( $handle, $offset, min( self::CHUNK_BYTES, $size - $offset ) );
			if ( null === $chunk ) {
				return false;
			}
			hash_update( $context, $chunk );
		}
		return hash_final( $context );
	}
}
