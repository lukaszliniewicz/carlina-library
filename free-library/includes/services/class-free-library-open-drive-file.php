<?php
/**
 * A file that Google Drive holds.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/interface-free-library-open-file.php';

/**
 * Send a range of a Drive file through one stream.
 *
 * The download route and the in-app reader judge Drive's answer and report its
 * failures a little differently, so the file is told which of the two it serves.
 */
final class Free_Library_Open_Drive_File implements Free_Library_Open_File {
	/** Bytes read at a time. */
	const PIECE_BYTES = 1048576;

	/**
	 * Drive API.
	 *
	 * @var Free_Library_Google_Drive_API
	 */
	private $api;

	/**
	 * Drive's ID of the file.
	 *
	 * @var string
	 */
	private $file_id;

	/**
	 * Size Drive gave for the file.
	 *
	 * @var int
	 */
	private $size;

	/**
	 * Whether the in-app reader is served.
	 *
	 * @var bool
	 */
	private $reader;

	/**
	 * Media type Drive gave for the file, or an empty string when it was not asked for.
	 *
	 * @var string
	 */
	private $media_type;

	/**
	 * Transient that remembers the size, or an empty string.
	 *
	 * @var string
	 */
	private $remembered;

	/**
	 * Body of Drive's answer.
	 *
	 * @var object|null
	 */
	private $body = null;

	/**
	 * Bytes of the range still to send.
	 *
	 * @var int
	 */
	private $left = 0;

	/**
	 * Name the file without opening it.
	 *
	 * @param Free_Library_Google_Drive_API $api        Authorized Drive API.
	 * @param string                        $file_id    Drive's ID of the file.
	 * @param int                           $size       Its size.
	 * @param bool                          $reader     Whether the in-app reader is served.
	 * @param string                        $media_type Its media type according to Drive.
	 * @param string                        $remembered Transient to forget when Drive's answer does not match the size.
	 */
	public function __construct( $api, string $file_id, int $size, bool $reader, string $media_type = '', string $remembered = '' ) {
		$this->api        = $api;
		$this->file_id    = $file_id;
		$this->size       = $size;
		$this->reader     = $reader;
		$this->media_type = $media_type;
		$this->remembered = $remembered;
	}

	/** Size of the whole file in bytes. */
	public function size(): int {
		return $this->size;
	}

	/** Media type according to Drive. */
	public function media_type(): string {
		return $this->media_type;
	}

	/**
	 * Open the stream of a range and check Drive's answer.
	 *
	 * @param int $start  First byte.
	 * @param int $length Number of bytes.
	 * @return WP_Error|null
	 */
	public function ready( int $start, int $length ): ?WP_Error {
		return $this->open( $start, $length, $this->reader );
	}

	/** The next piece of the range. Drive stopping short ends it, with a line in the log. */
	public function piece(): string {
		try {
			$piece = $this->read();
		} catch ( Throwable $error ) {
			// The headers are out: an error page would end up inside the file.
			$this->left = 0;
			error_log( $this->reader ? 'Free Library: Google Drive reader stream ended unexpectedly.' : 'Free Library: Google Drive stream ended unexpectedly.' );
			return '';
		}
		if ( '' === $piece && $this->left > 0 ) {
			$this->left = 0;
			error_log(
				$this->reader
					? 'Free Library: Google Drive reader stream ended before the advertised content length.'
					: 'Free Library: Google Drive stream ended before the advertised content length.'
			);
		}
		return $piece;
	}

	/**
	 * The whole file: what the stream holds must be exactly as long as Drive said.
	 *
	 * @param int $most Bytes to read at most, more than the size, so that a longer file shows.
	 *                  A download that gets this many has them back, to say that the file is too large.
	 * @return string|WP_Error
	 */
	public function whole( int $most ) {
		try {
			$refused = $this->open( 0, $this->size, true );
		} catch ( Throwable $error ) {
			return self::invalid();
		}
		if ( null !== $refused ) {
			return $refused;
		}

		$content = '';
		try {
			$content = $this->read_on();
			// The size is a bound, not proof that the stream ends there: read on to see.
			if ( 0 === $this->left && ! $this->at_end() ) {
				$this->left = $most - $this->size;
				$content   .= $this->read_on();
			}
			// Nothing more came, and the stream does not say that it is over.
			$broken = $this->left > 0 && ! $this->at_end();
		} catch ( Throwable $error ) {
			$broken = true;
		}

		if ( $broken && ! $this->reader ) {
			return self::invalid();
		}
		$length = strlen( $content );
		if ( $broken || ( $length !== $this->size && ( $this->reader || $length < $most ) ) ) {
			return new WP_Error( 'gdrive_stream_length_mismatch', __( 'Google Drive returned an unexpected content length.', 'free-library' ), array( 'status' => 502 ) );
		}
		return $content;
	}

	/** Close the stream. */
	public function close(): void {
		self::close_body( $this->body );
		$this->body = null;
		$this->left = 0;
	}

	/**
	 * Ask Drive for a range and take its stream if the answer is the one asked for.
	 *
	 * @param int  $start  First byte.
	 * @param int  $length Number of bytes.
	 * @param bool $exact  Whether Drive must say how long its answer is.
	 * @return WP_Error|null
	 */
	private function open( int $start, int $length, bool $exact ): ?WP_Error {
		$ranged   = 0 !== $start || $length !== $this->size;
		$response = $this->api->open_file_stream(
			$this->file_id,
			$ranged ? $start : null,
			$ranged ? $start + $length - 1 : null
		);
		$refused  = $this->judge( $response, $start, $length, $ranged, $exact );
		if ( null !== $refused ) {
			// A replaced Drive file may no longer match the remembered size.
			if ( '' !== $this->remembered ) {
				delete_transient( $this->remembered );
			}
			self::close_body( is_array( $response ) ? ( $response['stream'] ?? null ) : null );
			return $refused;
		}
		// A second range of the same file takes the place of the first.
		self::close_body( $this->body );
		$this->body = $response['stream'];
		$this->left = $length;
		return null;
	}

	/**
	 * Why Drive's answer cannot be sent, or null.
	 *
	 * @param mixed $response Answer of the Drive API.
	 * @param int   $start    First byte asked for.
	 * @param int   $length   Number of bytes asked for.
	 * @param bool  $ranged   Whether part of the file was asked for.
	 * @param bool  $exact    Whether Drive must say how long its answer is.
	 */
	private function judge( $response, int $start, int $length, bool $ranged, bool $exact ): ?WP_Error {
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		if ( ! is_array( $response ) || ! isset( $response['stream'] ) || ! is_object( $response['stream'] )
			|| ! method_exists( $response['stream'], 'read' ) || ! method_exists( $response['stream'], 'eof' ) ) {
			return self::invalid();
		}
		if ( ( $ranged ? 206 : 200 ) !== (int) ( $response['status'] ?? 0 ) ) {
			return new WP_Error( 'gdrive_stream_status_mismatch', __( 'Google Drive returned an unexpected response status.', 'free-library' ), array( 'status' => 502 ) );
		}
		$reported = (int) ( $response['content_length'] ?? 0 );
		if ( $reported !== $length && ( $exact || $reported > 0 ) ) {
			return new WP_Error( 'gdrive_stream_length_mismatch', __( 'Google Drive returned an unexpected content length.', 'free-library' ), array( 'status' => 502 ) );
		}

		$range = trim( (string) ( $response['content_range'] ?? '' ) );
		if ( $ranged ) {
			$matches_range = preg_match( '/^bytes\s+(\d+)-(\d+)\/(\d+)$/i', $range, $matches )
				&& (int) $matches[1] === $start
				&& (int) $matches[2] === $start + $length - 1
				&& (int) $matches[3] === $this->size;
		} else {
			$matches_range = '' === $range || ! $this->reader;
		}
		return $matches_range ? null : new WP_Error( 'gdrive_content_range_mismatch', __( 'Google Drive returned an unexpected byte range.', 'free-library' ), array( 'status' => 502 ) );
	}

	/** Read the range for as long as the stream gives it. */
	private function read_on(): string {
		$content = '';
		$piece   = $this->read();
		while ( '' !== $piece ) {
			$content .= $piece;
			$piece    = $this->read();
		}
		return $content;
	}

	/**
	 * Read what comes next of the range.
	 *
	 * @return string Empty when the range is complete or Drive gives no more.
	 * @phpstan-impure
	 */
	private function read(): string {
		if ( $this->left <= 0 || null === $this->body || $this->at_end() ) {
			return '';
		}
		if ( function_exists( 'set_time_limit' ) ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Some hosts forbid it; a long download must not run out of time.
			@set_time_limit( 60 );
		}
		$most  = min( self::PIECE_BYTES, $this->left );
		$piece = $this->body->read( $most );
		// The reader's route cuts off a stream that hands out more than it was asked for.
		if ( ! is_string( $piece ) || ( $this->reader && strlen( $piece ) > $most ) ) {
			return '';
		}
		$this->left -= strlen( $piece );
		return $piece;
	}

	/**
	 * Whether the stream says it has ended. The answer changes as it is read.
	 *
	 * @phpstan-impure
	 */
	private function at_end(): bool {
		return (bool) $this->body->eof();
	}

	/**
	 * Close the body of an answer, where it can be closed.
	 *
	 * @param mixed $body Body of an answer.
	 */
	private static function close_body( $body ): void {
		if ( is_object( $body ) && method_exists( $body, 'close' ) ) {
			try {
				$body->close();
			} catch ( Throwable $error ) {
				// What has been sent or refused stands.
				unset( $error );
			}
		}
	}

	/** The refusal for an answer that is no usable stream. */
	private static function invalid(): WP_Error {
		return new WP_Error( 'gdrive_stream_invalid', __( 'Google Drive returned an invalid streaming response.', 'free-library' ), array( 'status' => 502 ) );
	}
}
