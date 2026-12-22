<?php
/**
 * The cover of a work that a source folder proposes.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

foreach (
	array(
		'Free_Library_Source_Composition'          => 'class-free-library-source-composition.php',
		'Free_Library_Source_Roots_Reader'         => 'class-free-library-source-roots-reader.php',
		'Free_Library_Local_Mount_Allowlist'       => 'class-free-library-local-mount-allowlist.php',
		'Free_Library_Local_Mount_Scan_Enumerator' => 'class-free-library-local-mount-scan-enumerator.php',
		'Free_Library_Source_File_Reader'          => 'class-free-library-source-file-reader.php',
	) as $free_library_class => $free_library_file
) {
	if ( ! class_exists( $free_library_class, false ) ) {
		require_once dirname( __DIR__ ) . '/core/' . $free_library_file;
	}
}
unset( $free_library_class, $free_library_file );
if ( ! class_exists( 'Free_Library_EPUB_Extractor', false ) ) {
	require_once __DIR__ . '/class-free-library-epub-extractor.php';
}

/**
 * Reads the cover a proposal names, from the source folder, when asked.
 *
 * A cover is an image file beside the book or the one inside an EPUB. Nothing
 * is kept, and no path leaves this class.
 */
final class Free_Library_Source_Cover_Service {
	/** Largest image file read. */
	const MAX_BYTES = 20971520;
	/** Most pixels of an image file. */
	const MAX_PIXELS = 40000000;

	/**
	 * Database port.
	 *
	 * @var object
	 */
	private $wpdb;

	/**
	 * Per-site WordPress table prefix.
	 *
	 * @var string
	 */
	private $table_prefix;

	/**
	 * Source registry exposing read_configuration().
	 *
	 * @var object
	 */
	private $source_registry;

	/**
	 * Returns the roots reader.
	 *
	 * @var callable
	 */
	private $roots_reader;

	/**
	 * Configure the service.
	 *
	 * @param object   $wpdb            Database port.
	 * @param string   $table_prefix    Per-site WordPress prefix.
	 * @param object   $source_registry Source registry exposing read_configuration().
	 * @param callable $roots_reader    Returns the roots reader. Called for a read, since reading the roots touches the file system.
	 */
	public function __construct( object $wpdb, string $table_prefix, object $source_registry, callable $roots_reader ) {
		$this->wpdb            = $wpdb;
		$this->table_prefix    = $table_prefix;
		$this->source_registry = $source_registry;
		$this->roots_reader    = $roots_reader;
	}

	/**
	 * Read the cover of one proposal.
	 *
	 * @param array<string,mixed> $proposal A row of the review store.
	 * @return array{state:'ok',bytes:string,mime:string,width:int,height:int}|array{state:'none'|'unavailable'}
	 *         `none` for no cover or one that may not be shown, `unavailable` when the folder does not answer.
	 */
	public function read( array $proposal ): array {
		$cover    = $proposal['payload']['cover'] ?? null;
		$embedded = isset( $cover['embedded_in'] );
		$uuid     = $embedded ? $cover['embedded_in'] : ( $cover['object_uuid'] ?? null );
		if ( ! is_string( $uuid ) ) {
			return array( 'state' => 'none' );
		}
		// phpcs:disable WordPress.DB.PreparedSQL -- Table names are internal; the value is prepared.
		$object = $this->wpdb->get_row(
			$this->wpdb->prepare(
				"SELECT o.locator_ref, o.size_bytes, o.etag_fingerprint, o.observation_state, s.source_uuid FROM {$this->table_prefix}free_library_source_objects o INNER JOIN {$this->table_prefix}free_library_catalogue_sources s ON s.id = o.source_id WHERE o.object_uuid = %s LIMIT 1",
				$uuid
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL
		if ( ! is_array( $object ) ) {
			return array( 'state' => '' === (string) $this->wpdb->last_error ? 'none' : 'unavailable' );
		}
		if ( 'available' !== $object['observation_state'] || $object['source_uuid'] !== $proposal['source_id'] || null === $object['size_bytes'] || null === $object['etag_fingerprint'] || ( ! $embedded && (int) $object['size_bytes'] > self::MAX_BYTES ) ) {
			return array( 'state' => 'none' );
		}
		return $this->from_folder( $proposal['source_id'], (string) $object['locator_ref'], (int) $object['size_bytes'], (string) $object['etag_fingerprint'], $embedded );
	}

	/**
	 * Read the observed file from the source's folder.
	 *
	 * @param string $source_id   Source uuid.
	 * @param string $locator     Root-relative path of the file.
	 * @param int    $size        Observed size.
	 * @param string $fingerprint Observed stat fingerprint.
	 * @param bool   $embedded    Whether the cover is inside an EPUB.
	 * @return array{state:'ok',bytes:string,mime:string,width:int,height:int}|array{state:'none'|'unavailable'}
	 */
	private function from_folder( string $source_id, string $locator, int $size, string $fingerprint, bool $embedded ): array {
		$none        = array( 'state' => 'none' );
		$unavailable = array( 'state' => 'unavailable' );
		try {
			$read = $this->source_registry->read_configuration(
				array(
					'schema_version' => 1,
					'source_id'      => $source_id,
				)
			);
			if ( 'ok' !== ( $read['state'] ?? null ) ) {
				return 'source_not_found' === ( $read['reason_code'] ?? null ) ? $none : $unavailable;
			}
			$alias  = $read['configuration']['mount_alias'] ?? null;
			$folder = $read['configuration']['folder'] ?? null;
			// A file seen under an earlier configuration may lie outside the folder. A paused source is still read: pausing stops scans only.
			if ( 'local_mount' !== ( $read['source']['source_type'] ?? null ) || ! Free_Library_Source_Roots_Reader::valid_alias( $alias ) || ( null !== $folder && 0 !== strpos( $locator, $folder . '/' ) ) ) {
				return $none;
			}
			$roots = call_user_func( $this->roots_reader );
			if ( ! isset( $roots->accepted_roots()[ $alias ] ) ) {
				return $unavailable;
			}
			$allowlist = Free_Library_Source_Composition::allowlist( $roots );
			if ( 'ok' !== $allowlist->resolve_directory( $alias, $folder )['state'] ) {
				return $unavailable;
			}
			$reader = new Free_Library_Source_File_Reader( $allowlist );
			// No full hash: the list asks for many covers at once, and books are large.
			$file = $reader->read( $alias, $locator, $size, $fingerprint, false );
			if ( 'ok' !== $file['state'] ) {
				return 'read_failed' === $file['state'] ? $unavailable : $none;
			}
			$image = self::image( $file['path'], $embedded );
			// The file was opened again by name, after the proven read.
			return null !== $image && $reader->unchanged( $file['path'], $size, $fingerprint ) ? $image : $none;
		} catch ( Throwable $exception ) {
			return $unavailable;
		}
	}

	/**
	 * Take the image out of a proven file and measure it.
	 *
	 * @param string $path     Native path.
	 * @param bool   $embedded Whether the file is an EPUB.
	 * @return array{state:'ok',bytes:string,mime:string,width:int,height:int}|null
	 */
	private static function image( string $path, bool $embedded ): ?array {
		// A damaged file must not print a warning, and warnings would name its path.
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Restored before returning.
		set_error_handler(
			static function (): bool {
				return true;
			}
		);
		try {
			if ( $embedded ) {
				$bytes = Free_Library_EPUB_Extractor::read_cover( $path )['bytes'] ?? null;
			} else {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A bounded local read.
				$bytes = file_get_contents( $path, false, null, 0, self::MAX_BYTES + 1 );
			}
			if ( ! is_string( $bytes ) || strlen( $bytes ) > self::MAX_BYTES ) {
				return null;
			}
			$type    = Free_Library_EPUB_Extractor::image_type( $bytes );
			$details = null === $type ? false : getimagesizefromstring( $bytes );
			if ( false === $details || $details['mime'] !== $type['mime'] || $details[0] < 1 || $details[1] < 1 || $details[0] > intdiv( self::MAX_PIXELS, $details[1] ) ) {
				return null;
			}
			return array(
				'state'  => 'ok',
				'bytes'  => $bytes,
				'mime'   => $type['mime'],
				'width'  => $details[0],
				'height' => $details[1],
			);
		} finally {
			restore_error_handler();
		}
	}
}
