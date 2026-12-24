<?php
/**
 * A file that stays on another server (ADR-0185).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/interface-free-library-open-file.php';

/**
 * Send a range of a file as ranges of the source, all of the version that was judged.
 */
final class Free_Library_Open_Remote_File implements Free_Library_Open_File {
	/** Largest first piece: the reader waits for it before anything is sent. */
	const FIRST_BYTES = 1048576;
	/** Largest later piece. */
	const PIECE_BYTES = 4194304;

	/**
	 * Client of the source.
	 *
	 * @var Free_Library_Remote_Source_Client
	 */
	private $client;

	/**
	 * Path below the source's root.
	 *
	 * @var string
	 */
	private $path;

	/**
	 * ETag of the version that may be sent.
	 *
	 * @var string
	 */
	private $etag;

	/**
	 * Size of that version.
	 *
	 * @var int
	 */
	private $size;

	/**
	 * Judges the file anew, without what was remembered.
	 *
	 * @var callable
	 */
	private $look_again;

	/**
	 * First byte not yet fetched.
	 *
	 * @var int
	 */
	private $next = 0;

	/**
	 * Bytes not yet fetched.
	 *
	 * @var int
	 */
	private $left = 0;

	/**
	 * Fetched and not yet handed out.
	 *
	 * @var string
	 */
	private $fetched = '';

	/**
	 * Name the version to send without contacting the server.
	 *
	 * @param Free_Library_Remote_Source_Client $client     Client of the source.
	 * @param string                            $path       File.
	 * @param string                            $etag       ETag of the judged version.
	 * @param int                               $size       Its size.
	 * @param callable                          $look_again Returns the judgement as the linked-file service makes it: `state`, and `etag`, `locator`, `size` or `retry_after`.
	 */
	public function __construct( Free_Library_Remote_Source_Client $client, string $path, string $etag, int $size, callable $look_again ) {
		$this->client     = $client;
		$this->path       = $path;
		$this->etag       = $etag;
		$this->size       = $size;
		$this->look_again = $look_again;
	}

	/** Size of the whole file in bytes. */
	public function size(): int {
		return $this->size;
	}

	/**
	 * Fetch the first piece of a range.
	 *
	 * @param int $start  First byte.
	 * @param int $length Number of bytes.
	 * @return WP_Error|null
	 */
	public function ready( int $start, int $length ): ?WP_Error {
		$this->next = $start;
		$this->left = $length;
		if ( 0 === $length ) {
			return null;
		}
		$read = $this->fetch( self::FIRST_BYTES );
		// The file moved since it was judged, so it is judged once more while nothing has been sent.
		if ( 'changed' === $read['state'] || 'not_found' === $read['state'] ) {
			$found = call_user_func( $this->look_again );
			if ( 'ok' !== $found['state'] ) {
				return Free_Library_Linked_File_Service::refusal( $found['state'], $found['retry_after'] ?? 0 );
			}
			// The range was worked out for the old size; the reader's next request gets the new one.
			if ( $found['size'] !== $this->size ) {
				return Free_Library_Linked_File_Service::refusal( 'unavailable' );
			}
			$this->etag = $found['etag'];
			$this->path = $found['locator'];
			$read       = $this->fetch( self::FIRST_BYTES );
		}
		return 'ok' === $read['state'] ? null : Free_Library_Linked_File_Service::refusal( 'unavailable', $read['retry_after'] ?? 0 );
	}

	/** The next piece of the range. A piece that cannot be fetched ends it. */
	public function piece(): string {
		if ( '' === $this->fetched && $this->left > 0 && 'ok' !== $this->fetch( self::PIECE_BYTES )['state'] ) {
			$this->left = 0;
		}
		$piece         = $this->fetched;
		$this->fetched = '';
		return $piece;
	}

	/** Nothing is held open. */
	public function close(): void {
		$this->fetched = '';
		$this->left    = 0;
	}

	/**
	 * Ask the source for the next bytes of the range.
	 *
	 * @param int $most Largest piece.
	 * @return array<string,mixed> Answer of the client.
	 */
	private function fetch( int $most ): array {
		// A host may have disabled the function, and calling it then is an Error that @ does not hold back.
		if ( function_exists( 'set_time_limit' ) ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A long download must not run out of time.
			@set_time_limit( 90 );
		}
		$length        = min( $most, $this->left );
		$this->fetched = '';
		$read          = $this->client->read_range(
			$this->path,
			$this->next,
			$length,
			$this->etag,
			function ( string $bytes ): void {
				$this->fetched .= $bytes;
			}
		);
		if ( 'ok' === $read['state'] ) {
			$this->next += $length;
			$this->left -= $length;
		}
		return $read;
	}
}
