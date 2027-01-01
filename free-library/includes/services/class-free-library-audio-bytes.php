<?php
/**
 * Bytes of a recording, read piece by piece and never past a ceiling.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A window onto a stored file or onto a string. The file is somebody else's
 * data, so each request is checked against its size, and reading it may only
 * cost so many requests to the storage and so much memory.
 */
final class Free_Library_Audio_Bytes {
	/** Requests to the storage for one file. */
	const MAX_READS = 40;
	/** Bytes read from one file, all requests together. */
	const MAX_BYTES = 2097152;
	/** Bytes asked for at least, so that neighbouring headers cost one request. */
	const WINDOW = 16384;

	/**
	 * The stored file, or null for a string.
	 *
	 * @var Free_Library_Open_File|null
	 */
	private $file;

	/**
	 * Size of the whole.
	 *
	 * @var int
	 */
	private $size;

	/**
	 * Bytes in hand.
	 *
	 * @var string
	 */
	private $held;

	/**
	 * Where the bytes in hand begin.
	 *
	 * @var int
	 */
	private $held_at = 0;

	/**
	 * Requests made.
	 *
	 * @var int
	 */
	private $reads = 0;

	/**
	 * Bytes asked for.
	 *
	 * @var int
	 */
	private $read = 0;

	/**
	 * Whether the storage did not deliver, which says nothing about the file.
	 *
	 * @var bool
	 */
	private $failed = false;

	/**
	 * Gives the bytes at an offset and of a length, or null, where the file is not opened by the Library's storage.
	 *
	 * @var (callable(int,int):?string)|null
	 */
	private $reader = null;

	/**
	 * Pieces that somebody has read before, by where they begin.
	 *
	 * @var array<int,string>
	 */
	private $known = array();

	/**
	 * Bytes that may be read, all requests together.
	 *
	 * @var int
	 */
	private $limit = self::MAX_BYTES;

	/**
	 * Use of_file(), of_reader() or of_string().
	 *
	 * @param Free_Library_Open_File|null $file Stored file.
	 * @param string                      $held Whole content where there is no file.
	 * @param int                         $size Size of the whole.
	 */
	private function __construct( ?Free_Library_Open_File $file, string $held, int $size ) {
		$this->file = $file;
		$this->held = $held;
		$this->size = $size;
	}

	/**
	 * Read a stored file. The caller closes it.
	 *
	 * @param Free_Library_Open_File $file Stored file.
	 */
	public static function of_file( Free_Library_Open_File $file ): self {
		return new self( $file, '', $file->size() );
	}

	/**
	 * Read bytes that are already in memory.
	 *
	 * @param string $content Content.
	 */
	public static function of_string( string $content ): self {
		return new self( null, $content, strlen( $content ) );
	}

	/**
	 * Read a file that somebody else holds open.
	 *
	 * @param callable          $read_at Gives exactly the bytes at an offset and of a length, or null.
	 * @param int               $size    Size of the file.
	 * @param array<int,string> $known   Pieces already read, by where they begin.
	 * @param int               $limit   Bytes that may be read. With more of them, more requests may be made.
	 * @phpstan-param callable(int,int):?string $read_at
	 */
	public static function of_reader( callable $read_at, int $size, array $known = array(), int $limit = self::MAX_BYTES ): self {
		$bytes         = new self( null, '', $size );
		$bytes->reader = $read_at;
		$bytes->known  = $known;
		$bytes->limit  = $limit;
		return $bytes;
	}

	/** Size of the whole in bytes. */
	public function size(): int {
		return $this->size;
	}

	/** Whether the storage did not deliver what was asked for. */
	public function failed(): bool {
		return $this->failed;
	}

	/**
	 * Exactly the bytes asked for.
	 *
	 * @param int $start  First byte.
	 * @param int $length Number of bytes.
	 * @throws RuntimeException When they are not within the file, cost too much or do not arrive.
	 */
	public function get( int $start, int $length ): string {
		if ( $start < 0 || $length < 0 || $length > $this->size - $start ) {
			throw new RuntimeException( 'Outside the file.' );
		}
		foreach ( $this->known as $from => $piece ) {
			if ( $start >= $from && $start + $length <= $from + strlen( $piece ) ) {
				return substr( $piece, $start - $from, $length );
			}
		}
		if ( $start < $this->held_at || $start + $length > $this->held_at + strlen( $this->held ) ) {
			$this->fetch( $start, $length );
		}
		return substr( $this->held, $start - $this->held_at, $length );
	}

	/**
	 * One or more bytes as an unsigned number, the most significant first.
	 *
	 * @param int $start  First byte.
	 * @param int $length Number of bytes, up to eight.
	 * @throws RuntimeException As get() does, and for a number too large for PHP.
	 */
	public function number( int $start, int $length ): int {
		$value = 0;
		foreach ( str_split( $this->get( $start, $length ) ) as $byte ) {
			if ( $value > ( PHP_INT_MAX >> 8 ) ) {
				throw new RuntimeException( 'Number too large.' );
			}
			$value = ( $value << 8 ) | ord( $byte );
		}
		return $value;
	}

	/**
	 * Ask the storage for a range that holds the one wanted.
	 *
	 * @param int $start  First byte.
	 * @param int $length Number of bytes.
	 * @throws RuntimeException When a ceiling is reached or the storage fails.
	 */
	private function fetch( int $start, int $length ): void {
		$asked = min( max( $length, self::WINDOW ), $this->size - $start );
		++$this->reads;
		$this->read += $asked;
		if ( ( null === $this->file && null === $this->reader ) || $this->reads > max( self::MAX_READS, intdiv( $this->limit, self::WINDOW ) ) || $this->read > $this->limit ) {
			throw new RuntimeException( 'Too much to read.' );
		}
		$this->held    = '';
		$this->held_at = $start;
		if ( null !== $this->reader ) {
			$this->failed = true;
			$this->held   = (string) ( $this->reader )( $start, $asked );
			$this->failed = strlen( $this->held ) < $asked;
			if ( $this->failed ) {
				throw new RuntimeException( 'The storage did not deliver.' );
			}
			return;
		}
		// Until everything has arrived, a throw from the storage is a failure of it too.
		$this->failed = true;
		$refused      = $this->file->ready( $start, $asked );
		while ( null === $refused && strlen( $this->held ) < $asked ) {
			$piece = $this->file->piece();
			if ( '' === $piece ) {
				break;
			}
			$this->held .= $piece;
		}
		$this->failed = strlen( $this->held ) < $asked;
		if ( $this->failed ) {
			throw new RuntimeException( 'The storage did not deliver.' );
		}
	}
}
