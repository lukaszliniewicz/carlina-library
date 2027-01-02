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
		'Free_Library_Source_Opener'             => 'class-free-library-source-opener.php',
		'Free_Library_Source_Recording_Grouper'  => 'class-free-library-source-recording-grouper.php',
		'Free_Library_Source_Recording_Metadata' => 'class-free-library-source-recording-metadata.php',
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
 * A cover is an image file beside the book, the one inside an EPUB or a recording,
 * or the first page of a PDF. One kept at analysis is given out without opening the source;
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

	/** Most pages of a PDF that are drawn for a check run. */
	const PICTURE_PAGES = 8;
	/** Longest side of such a picture. */
	const PICTURE_SIDE = 1200;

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
		$object = $this->observed( $proposal['source_id'], $uuid );
		if ( isset( $object['state'] ) ) {
			return $object;
		}
		if ( ! $embedded && (int) $object['size_bytes'] > self::MAX_BYTES ) {
			return array( 'state' => 'none' );
		}
		return $this->from_folder( $proposal['source_id'], $object, $embedded );
	}

	/**
	 * A page of the work's PDF as a picture. A work without a PDF has its cover
	 * as page one.
	 *
	 * Unlike a cover, a page is drawn from a file on another server too, fetched
	 * within the limit a scan uses.
	 *
	 * @param array<string,mixed> $proposal A row of the review store.
	 * @param int                 $page     Page, from 1 to PICTURE_PAGES.
	 * @return array{state:'ok',bytes:string,mime:string,width:int,height:int}|array{state:'none'|'unavailable'}
	 */
	public function page( array $proposal, int $page ): array {
		$none = array( 'state' => 'none' );
		if ( $page < 1 || $page > self::PICTURE_PAGES ) {
			return $none;
		}
		foreach ( $proposal['payload']['files'] as $file ) {
			if ( 'pdf' !== $file['format'] ) {
				continue;
			}
			$object = $this->observed( $proposal['source_id'], (string) $file['object_uuid'] );
			if ( isset( $object['state'] ) ) {
				return $object;
			}
			$read = $this->configured( $proposal['source_id'], (string) $object['locator_ref'] );
			return isset( $read['state'] ) ? $read : $this->from_file(
				$read,
				$object,
				static fn( string $path ): ?array => Free_Library_Source_Cover_Store::describe( Free_Library_Poppler_PDF_Renderer::picture( $path, $page, self::PICTURE_SIDE ) )
			);
		}
		return 1 === $page ? $this->read( $proposal ) : $none;
	}

	/**
	 * The observed object of a file, when it is one that may be read.
	 *
	 * @param string $source_id Source uuid of the proposal.
	 * @param string $uuid      File.
	 * @return array<string,mixed> The object with what analysis found of it, or a `state` that refuses.
	 */
	private function observed( string $source_id, string $uuid ): array {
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
		return 'available' !== $object['observation_state'] || $object['source_uuid'] !== $source_id || null === $object['size_bytes'] || null === $object['etag_fingerprint']
			? array( 'state' => 'none' )
			: $object;
	}

	/**
	 * The settings of a source, when the file lies in its folder.
	 *
	 * @param string $source_id Source uuid.
	 * @param string $locator   Path of the file within the source.
	 * @return array<string,mixed> `source` and `configuration`, or a `state` that refuses.
	 */
	private function configured( string $source_id, string $locator ): array {
		try {
			$read = $this->source_registry->read_configuration(
				array(
					'schema_version' => 1,
					'source_id'      => $source_id,
				)
			);
		} catch ( Throwable $exception ) {
			return array( 'state' => 'unavailable' );
		}
		if ( 'ok' !== ( $read['state'] ?? null ) ) {
			return array( 'state' => 'source_not_found' === ( $read['reason_code'] ?? null ) ? 'none' : 'unavailable' );
		}
		$folder = $read['configuration']['folder'] ?? null;
		// A file seen under an earlier configuration may lie outside the folder. A paused source is still read: pausing stops scans only.
		if ( null !== $folder && ( ! is_string( $folder ) || 0 !== strpos( $locator, $folder . '/' ) ) ) {
			return array( 'state' => 'none' );
		}
		return array(
			'source'        => $read['source'],
			'configuration' => $read['configuration'],
		);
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
		$page = $embedded && 'pdf' === $object['format'];
		$read = $this->configured( $source_id, (string) $object['locator_ref'] );
		if ( isset( $read['state'] ) ) {
			return $read;
		}
		$kept = $embedded && null !== $object['full_hash'] ? $this->covers->read( (string) $object['full_hash'] ) : null;
		if ( null !== $kept ) {
			return $kept;
		}
		if ( $embedded && Free_Library_Source_Recording_Grouper::is_recording( $object ) ) {
			return $this->from_recording( $read, $object );
		}
		// A PDF on another server is not fetched to draw its page each time, nor is a file that is just being read again.
		if ( $embedded && ! in_array( $object['format'], array( 'epub', 'mobi', 'azw3' ), true ) && 'local_mount' !== ( $read['source']['source_type'] ?? null ) ) {
			return array( 'state' => 'none' );
		}
		$image = $this->from_file(
			$read,
			$object,
			fn( string $path ): ?array => $page ? Free_Library_Source_Cover_Store::describe( $this->covers->page( $path ) ) : self::image( $path, $embedded )
		);
		if ( 'ok' === $image['state'] && $page && null !== $object['full_hash'] ) {
			$this->covers->keep( (string) $object['full_hash'], $image['bytes'] );
		}
		return $image;
	}

	/**
	 * Take the picture out of a recording, by short reads also on another server, and keep it.
	 *
	 * @param array<string,mixed> $read   Settings of the source.
	 * @param array<string,mixed> $object Observed object.
	 * @return array{state:'ok',bytes:string,mime:string,width:int,height:int}|array{state:'none'|'unavailable'}
	 */
	private function from_recording( array $read, array $object ): array {
		return $this->with_files(
			$read,
			function ( Free_Library_Source_Files $files ) use ( $object ): array {
				$size = (int) $object['size_bytes'];
				$file = $files->glance(
					(string) $object['locator_ref'],
					$size,
					(string) $object['etag_fingerprint'],
					static fn( array $pieces, callable $read_at ): ?string => Free_Library_Source_Recording_Metadata::picture( (string) $object['format'], $size, $pieces, $read_at )
				);
				if ( 'ok' !== $file['state'] ) {
					return array( 'state' => in_array( $file['state'], array( 'read_failed', 'unreachable' ), true ) ? 'unavailable' : 'none' );
				}
				$image = self::quietly( static fn(): ?array => Free_Library_Source_Cover_Store::describe( $file['found'] ) );
				if ( null !== $image && $file['sample_fingerprint'] === $object['full_hash'] ) {
					$this->covers->keep( $file['sample_fingerprint'], $image['bytes'] );
				}
				return $image ?? array( 'state' => 'none' );
			}
		);
	}

	/**
	 * Open the source, prove the file and make an image of it.
	 *
	 * @param array<string,mixed> $read   Settings of the source.
	 * @param array<string,mixed> $object Observed object.
	 * @param callable            $make   Takes the native path and returns an image, or null.
	 * @return array{state:'ok',bytes:string,mime:string,width:int,height:int}|array{state:'none'|'unavailable'}
	 */
	private function from_file( array $read, array $object, callable $make ): array {
		return $this->with_files(
			$read,
			static function ( Free_Library_Source_Files $files ) use ( $object, $make ): array {
				$size        = (int) $object['size_bytes'];
				$fingerprint = (string) $object['etag_fingerprint'];
				$none        = array( 'state' => 'none' );
				// No full hash: the list asks for many covers at once, and books are large.
				$file = $files->read( (string) $object['locator_ref'], $size, $fingerprint, false );
				try {
					if ( 'ok' !== $file['state'] ) {
						return in_array( $file['state'], array( 'read_failed', 'unreachable' ), true ) ? array( 'state' => 'unavailable' ) : $none;
					}
					// Too large to fetch from another server.
					if ( null === $file['path'] ) {
						return $none;
					}
					$image = $make( $file['path'] );
					// The file was opened again by name, after the proven read.
					return null === $image || ! $files->unchanged( $size, $fingerprint ) ? $none : $image;
				} finally {
					$files->release();
				}
			}
		);
	}

	/**
	 * Open a source that answers and take an image from it.
	 *
	 * @param array<string,mixed> $read Settings of the source.
	 * @param callable            $take Takes the files of the source and returns an image, or why there is none.
	 * @phpstan-param callable(Free_Library_Source_Files):(array{state:'ok',bytes:string,mime:string,width:int,height:int}|array{state:'none'|'unavailable'}) $take
	 * @return array{state:'ok',bytes:string,mime:string,width:int,height:int}|array{state:'none'|'unavailable'}
	 */
	private function with_files( array $read, callable $take ): array {
		try {
			$opened = $this->opener->open( $read['source'], $read['configuration'] );
			if ( ! isset( $opened['files'] ) ) {
				// Another kind of source, or settings that make no sense, has no image to show ever.
				return array( 'state' => in_array( $opened['refusal'] ?? null, array( 'unsupported_source_type', 'invalid_configuration' ), true ) ? 'none' : 'unavailable' );
			}
			return 'ready' === $opened['files']->answers() ? $take( $opened['files'] ) : array( 'state' => 'unavailable' );
		} catch ( Throwable $exception ) {
			return array( 'state' => 'unavailable' );
		}
	}

	/**
	 * Take the image out of a proven file and measure it.
	 *
	 * @param string $path     Native path.
	 * @param bool   $embedded Whether the file is an e-book.
	 * @return array{state:'ok',bytes:string,mime:string,width:int,height:int}|null
	 */
	private static function image( string $path, bool $embedded ): ?array {
		return self::quietly(
			static function () use ( $path, $embedded ): ?array {
				if ( $embedded ) {
					$bytes = Free_Library_Source_Cover_Store::inside( $path );
				} else {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A bounded local read.
					$bytes = file_get_contents( $path, false, null, 0, self::MAX_BYTES + 1 );
				}
				return Free_Library_Source_Cover_Store::describe( is_string( $bytes ) ? $bytes : null );
			}
		);
	}

	/**
	 * Look at bytes without a warning: a damaged file must not print one, and it would name its path.
	 *
	 * @param callable $step What to do.
	 * @phpstan-param callable():(array{state:'ok',bytes:string,mime:string,width:int,height:int}|null) $step
	 * @return array{state:'ok',bytes:string,mime:string,width:int,height:int}|null
	 */
	private static function quietly( callable $step ): ?array {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Restored before returning.
		set_error_handler( static fn(): bool => true );
		try {
			return $step();
		} finally {
			restore_error_handler();
		}
	}
}
