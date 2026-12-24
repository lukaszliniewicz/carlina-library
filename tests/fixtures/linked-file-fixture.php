<?php
/**
 * Shared fixture for linked-file tests: real roots and files, with the link,
 * the source and the item held in memory. Not a test of its own.
 *
 * @package FreeLibraryTests
 */

// phpcs:disable WordPress.Files.FileName, Squiz.Commenting, Generic.Commenting, Universal.Files, Generic.Files -- Standalone contract doubles, not shipped code.

require_once dirname( __DIR__, 2 ) . '/free-library/includes/core/class-free-library-source-canonical-json.php';
require_once dirname( __DIR__, 2 ) . '/free-library/includes/core/class-free-library-local-mount-scan-enumerator.php';
require_once dirname( __DIR__, 2 ) . '/free-library/includes/core/class-free-library-source-roots-reader.php';
require_once dirname( __DIR__, 2 ) . '/free-library/includes/services/class-free-library-linked-file-service.php';
require_once dirname( __DIR__, 2 ) . '/free-library/includes/services/interface-free-library-open-file.php';

const LINKED_UUID = '00000000-0000-4000-8000-0000000000aa';

/** In-memory answers for everything the service looks up. */
final class Linked_Fixture {
	/** @var string Temporary directory holding the root. */
	public $base;
	/** @var string The configured root. */
	public $root;
	/** @var array<string,mixed> Link as the store normalises it. */
	public $link;
	/** @var string Object locator. */
	public $locator = 'shelf/book.pdf';
	/** @var array<string,mixed> Source configuration. */
	public $configuration = array(
		'mount_alias' => 'books',
		'folder'      => 'shelf',
	);
	/** @var object|null The item. */
	public $item;
	/** @var int Times the link was read. */
	public $link_reads = 0;
	/** @var bool Whether an unknown link cannot be read at all. */
	public $unreadable = false;

	public function __construct( string $content = "%PDF-1.7 accepted content\n" ) {
		$this->base = realpath( sys_get_temp_dir() ) . '/fl-linked-' . bin2hex( random_bytes( 6 ) );
		$this->root = $this->base . '/root';
		mkdir( $this->root . '/shelf', 0700, true );
		$this->item = (object) array(
			'status'     => 'publish',
			'visibility' => 'public',
		);
		$this->write( $content );
		$this->accept();
		$base = $this->base;
		register_shutdown_function(
			static function () use ( $base ): void {
				self::remove( $base );
			}
		);
	}

	public static function remove( string $path ): void {
		if ( is_link( $path ) || is_file( $path ) ) {
			unlink( $path );
		} elseif ( is_dir( $path ) ) {
			foreach ( array_diff( scandir( $path ), array( '.', '..' ) ) as $name ) {
				self::remove( $path . '/' . $name );
			}
			rmdir( $path );
		}
	}

	public function path(): string {
		return $this->root . '/' . $this->locator;
	}

	public function write( string $content, int $mtime = 1700000000 ): void {
		file_put_contents( $this->path(), $content );
		touch( $this->path(), $mtime );
		clearstatcache();
	}

	/** Accept the file as it is now. */
	public function accept( bool $full_hash = true ): void {
		$content    = (string) file_get_contents( $this->path() );
		$this->link = array(
			'link_uuid'         => LINKED_UUID,
			'item_version_id'   => 111,
			'link_state'        => 'current',
			'revision'          => 1,
			'accepted_evidence' => array(
				'size_bytes'         => strlen( $content ),
				'etag_fingerprint'   => Free_Library_Local_Mount_Scan_Enumerator::stat_fingerprint( lstat( $this->path() ) ),
				'sample_fingerprint' => hash( 'xxh128', strlen( $content ) . "\0" . $content ),
				'full_hash'          => $full_hash ? hash( 'xxh128', $content ) : null,
			),
		);
	}

	public function version(): object {
		return (object) array(
			'id'           => 111,
			'item_id'      => 41,
			'source_type'  => 'source_object',
			'source_value' => LINKED_UUID,
		);
	}

	public function service(): Free_Library_Linked_File_Service {
		return new Free_Library_Linked_File_Service(
			array(
				'link_store'      => $this,
				'source_registry' => $this,
				'roots_reader'    => new Free_Library_Source_Roots_Reader( array( 'books' => $this->root ) ),
				'item'            => function () {
					return $this->item;
				},
			)
		);
	}

	public function read_location( array $command ): array {
		++$this->link_reads;
		return LINKED_UUID === $command['link_uuid']
			? array(
				'state'       => 'ok',
				'link'        => $this->link,
				'locator'     => $this->locator,
				'source_uuid' => '00000000-0000-4000-8000-0000000000bb',
			)
			: array(
				'state'       => $this->unreadable ? 'unavailable' : 'failed',
				'reason_code' => $this->unreadable ? 'transient_failure' : 'not_found',
			);
	}

	public function read_configuration( array $command ): array {
		return array(
			'state'         => 'ok',
			'source'        => array(
				'source_type' => 'local_mount',
				'enabled'     => false,
			),
			'configuration' => $this->configuration,
		);
	}
}

/** A linked-file service whose file cannot make its first piece ready, as when a source goes away. */
final class Linked_Refusing_File implements Free_Library_Open_File {
	/** @var array{0:int,1:int}|null The range asked for. */
	public $asked;
	/** @var bool */
	public $closed = false;

	public function open( object $version ): array {
		return array(
			'state'       => 'ok',
			'file'        => $this,
			'size'        => 26,
			'retry_after' => 0,
		);
	}

	public function size(): int {
		return 26;
	}

	public function ready( int $start, int $length ): ?WP_Error {
		$this->asked = array( $start, $length );
		return Free_Library_Linked_File_Service::refusal( 'unavailable' );
	}

	public function piece(): string {
		return 'never';
	}

	public function close(): void {
		$this->closed = true;
	}
}
