<?php
/**
 * The files of a folder on this server.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

foreach (
	array(
		'Free_Library_Local_Mount_Scan_Enumerator' => 'class-free-library-local-mount-scan-enumerator.php',
		'Free_Library_Source_File_Reader'          => 'class-free-library-source-file-reader.php',
		'Free_Library_Source_File_Presence'        => 'class-free-library-source-file-presence.php',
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
 * The port over the allowlist, the proven reader, the presence check and the
 * enumerator of server folders.
 */
final class Free_Library_Local_Source_Files implements Free_Library_Source_Files {
	/**
	 * Containment boundary of the accepted roots.
	 *
	 * @var Free_Library_Local_Mount_Allowlist
	 */
	private $allowlist;

	/**
	 * Root alias.
	 *
	 * @var string
	 */
	private $alias;

	/**
	 * The source's folder within the root, or null for the root.
	 *
	 * @var string|null
	 */
	private $folder;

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
	 * Looks for files.
	 *
	 * @var Free_Library_Source_File_Presence
	 */
	private $presence;

	/**
	 * Reads files.
	 *
	 * @var Free_Library_Source_File_Reader
	 */
	private $reader;

	/**
	 * Path of the last read(), until it is released.
	 *
	 * @var string|null
	 */
	private $path = null;

	/**
	 * Capture one source's place.
	 *
	 * @param Free_Library_Local_Mount_Allowlist $allowlist   Containment boundary.
	 * @param string                             $alias       Root alias.
	 * @param string|null                        $folder      The source's folder within the root.
	 * @param string                             $source_uuid Source UUID, for the enumerator.
	 * @param int                                $generation  Source generation, for the enumerator.
	 */
	public function __construct( Free_Library_Local_Mount_Allowlist $allowlist, string $alias, ?string $folder, string $source_uuid, int $generation ) {
		$this->allowlist   = $allowlist;
		$this->alias       = $alias;
		$this->folder      = $folder;
		$this->source_uuid = $source_uuid;
		$this->generation  = $generation;
		$this->presence    = new Free_Library_Source_File_Presence( $allowlist, $alias, $folder );
		$this->reader      = new Free_Library_Source_File_Reader( $allowlist );
	}

	/** A folder that does not answer may be a disk that is away for a while, so it is never `missing`. */
	public function answers(): string {
		return $this->presence->answers() ? 'ready' : 'unreachable';
	}

	/**
	 * Look for one file.
	 *
	 * @param string $locator File.
	 */
	public function look( string $locator ): string {
		return $this->presence->look( $locator );
	}

	/**
	 * Read one observed file.
	 *
	 * @param string $locator     File.
	 * @param int    $size        Observed size in bytes.
	 * @param string $fingerprint Observed stat fingerprint.
	 * @param bool   $hash        Whether to hash the whole file.
	 */
	public function read( string $locator, int $size, string $fingerprint, bool $hash = true ): array {
		$this->release();
		$read = $this->reader->read( $this->alias, $locator, $size, $fingerprint, $hash );
		if ( 'ok' === $read['state'] ) {
			$this->path = $read['path'];
		}
		return $read;
	}

	/**
	 * Look into one observed file without hashing it.
	 *
	 * @param string   $locator     File.
	 * @param int      $size        Observed size in bytes.
	 * @param string   $fingerprint Observed stat fingerprint.
	 * @param callable $look        Reads more of it.
	 */
	public function glance( string $locator, int $size, string $fingerprint, callable $look ): array {
		$this->release();
		$read = $this->reader->read( $this->alias, $locator, $size, $fingerprint, false, $look );
		if ( 'ok' !== $read['state'] ) {
			return $read;
		}
		return array(
			'state'              => 'ok',
			'head'               => $read['head'],
			'size'               => $read['size'],
			'sample_fingerprint' => $read['sample_fingerprint'],
			'found'              => $read['found'],
		);
	}

	/**
	 * Whether the path of the last read() still holds the observed file.
	 *
	 * @param int    $size        Observed size in bytes.
	 * @param string $fingerprint Observed stat fingerprint.
	 */
	public function unchanged( int $size, string $fingerprint ): bool {
		return null !== $this->path && $this->reader->unchanged( $this->path, $size, $fingerprint );
	}

	/** The file is read where it lies, so there is no copy to remove. */
	public function release(): void {
		$this->path = null;
	}

	/**
	 * The enumerator of a scan of this folder.
	 *
	 * @param object $scan_store Scan store.
	 */
	public function enumerator( object $scan_store ): Free_Library_Source_Scan_Enumerator {
		return new Free_Library_Local_Mount_Scan_Enumerator( $this->source_uuid, $this->generation, $this->alias, $this->allowlist, $scan_store, array(), $this->folder );
	}
}
