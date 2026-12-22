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
		'Free_Library_Source_Opener' => 'class-free-library-source-opener.php',
	) as $free_library_class => $free_library_file
) {
	if ( ! class_exists( $free_library_class, false ) ) {
		require_once dirname( __DIR__ ) . '/core/' . $free_library_file;
	}
}
unset( $free_library_class, $free_library_file );
if ( ! class_exists( 'Free_Library_Source_Cover_Store', false ) ) {
	require_once __DIR__ . '/class-free-library-source-cover-store.php';
}

/**
 * Reads the cover a proposal names, when asked.
 *
 * A cover is an image file beside the book, the one inside an EPUB or the first
 * page of a PDF. One kept at analysis is given out without opening the source;
 * no path leaves this class.
 */
final class Free_Library_Source_Cover_Service {
	/** Largest image file read. */
	const MAX_BYTES = Free_Library_Source_Cover_Store::MAX_BYTES;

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
	 * Opens a source's files.
	 *
	 * @var Free_Library_Source_Opener
	 */
	private $opener;

	/**
	 * Kept covers and the first pages of PDFs.
	 *
	 * @var Free_Library_Source_Cover_Store
	 */
	private $covers;

	/**
	 * Configure the service.
	 *
	 * @param object                               $wpdb            Database port.
	 * @param string                               $table_prefix    Per-site WordPress prefix.
	 * @param object                               $source_registry Source registry exposing read_configuration().
	 * @param Free_Library_Source_Opener           $opener Opens a source's files.
	 * @param Free_Library_Source_Cover_Store|null $covers Kept covers; null composes the site's own.
	 */
	public function __construct( object $wpdb, string $table_prefix, object $source_registry, Free_Library_Source_Opener $opener, ?Free_Library_Source_Cover_Store $covers = null ) {
		$this->wpdb            = $wpdb;
		$this->table_prefix    = $table_prefix;
		$this->source_registry = $source_registry;
		$this->opener          = $opener;
		$this->covers          = $covers ?? new Free_Library_Source_Cover_Store( $table_prefix );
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
				"SELECT o.locator_ref, o.size_bytes, o.etag_fingerprint, o.observation_state, s.source_uuid, a.format, a.full_hash FROM {$this->table_prefix}free_library_source_objects o INNER JOIN {$this->table_prefix}free_library_catalogue_sources s ON s.id = o.source_id LEFT JOIN {$this->table_prefix}free_library_source_object_analyses a ON a.source_object_id = o.id AND a.observation_revision = o.observation_revision AND a.state <> 'started' WHERE o.object_uuid = %s LIMIT 1",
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
		return $this->from_folder( $proposal['source_id'], $object, $embedded );
	}

	/**
	 * Give out the kept cover, or else read the observed file from the source's folder.
	 *
	 * @param string              $source_id Source uuid.
	 * @param array<string,mixed> $object    Observed object with what analysis found of it.
	 * @param bool                $embedded  Whether the cover is part of a book.
	 * @return array{state:'ok',bytes:string,mime:string,width:int,height:int}|array{state:'none'|'unavailable'}
	 */
	private function from_folder( string $source_id, array $object, bool $embedded ): array {
		$locator     = (string) $object['locator_ref'];
		$size        = (int) $object['size_bytes'];
		$fingerprint = (string) $object['etag_fingerprint'];
		$page        = $embedded && 'pdf' === $object['format'];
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
			$folder = $read['configuration']['folder'] ?? null;
			// A file seen under an earlier configuration may lie outside the folder. A paused source is still read: pausing stops scans only.
			if ( null !== $folder && ( ! is_string( $folder ) || 0 !== strpos( $locator, $folder . '/' ) ) ) {
				return $none;
			}
			$kept = $embedded && null !== $object['full_hash'] ? $this->covers->read( (string) $object['full_hash'] ) : null;
			if ( null !== $kept ) {
				return $kept;
			}
			// A PDF on another server is not fetched to draw its page each time, nor is a file that is just being read again.
			if ( $embedded && 'epub' !== $object['format'] && 'local_mount' !== ( $read['source']['source_type'] ?? null ) ) {
				return $none;
			}
			$opened = $this->opener->open( $read['source'], $read['configuration'] );
			if ( ! isset( $opened['files'] ) ) {
				// Another kind of source, or settings that make no sense, has no cover to show ever.
				return in_array( $opened['refusal'] ?? null, array( 'unsupported_source_type', 'invalid_configuration' ), true ) ? $none : $unavailable;
			}
			$files = $opened['files'];
			if ( 'ready' !== $files->answers() ) {
				return $unavailable;
			}
			// No full hash: the list asks for many covers at once, and books are large.
			$file = $files->read( $locator, $size, $fingerprint, false );
			try {
				if ( 'ok' !== $file['state'] ) {
					return in_array( $file['state'], array( 'read_failed', 'unreachable' ), true ) ? $unavailable : $none;
				}
				// Too large to fetch from another server.
				if ( null === $file['path'] ) {
					return $none;
				}
				$image = $page ? Free_Library_Source_Cover_Store::describe( $this->covers->page( $file['path'] ) ) : self::image( $file['path'], $embedded );
				// The file was opened again by name, after the proven read.
				if ( null === $image || ! $files->unchanged( $size, $fingerprint ) ) {
					return $none;
				}
				if ( $page && null !== $object['full_hash'] ) {
					$this->covers->keep( (string) $object['full_hash'], $image['bytes'] );
				}
				return $image;
			} finally {
				$files->release();
			}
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
			return Free_Library_Source_Cover_Store::describe( is_string( $bytes ) ? $bytes : null );
		} finally {
			restore_error_handler();
		}
	}
}
