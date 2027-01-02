<?php
/**
 * Chapters and duration of a recording, from the file itself (ADR-0210).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-free-library-stored-file.php';
require_once __DIR__ . '/class-free-library-audio-mp3.php';
require_once __DIR__ . '/class-free-library-audio-mp4.php';
require_once __DIR__ . '/class-free-library-audio-ogg.php';

/**
 * Read them wherever the file is stored and remember them for the same bytes.
 * Any trouble means no chapters: it never stops somebody from listening.
 */
final class Free_Library_Audio_Chapters {
	/** Formats whose files say how long they are, and who reads them. */
	const PARSERS      = array(
		'mp3'  => Free_Library_Audio_MP3::class,
		'm4a'  => Free_Library_Audio_MP4::class,
		'm4b'  => Free_Library_Audio_MP4::class,
		'ogg'  => Free_Library_Audio_Ogg::class,
		'oga'  => Free_Library_Audio_Ogg::class,
		'opus' => Free_Library_Audio_Ogg::class,
	);
	const MAX_CHAPTERS = 1000;
	const MAX_TITLE    = 300;
	/** Seconds an answer about a file is remembered. */
	const TTL = 2592000;
	/** The same for a file in Google Drive, which can be exchanged there without the Library's knowledge. */
	const DRIVE_TTL = 86400;
	/** Seconds after which a storage that did not deliver is asked again. */
	const FAILED_TTL = 600;

	/**
	 * Opens a version's file.
	 *
	 * @var callable
	 */
	private $open;

	/**
	 * Read through the storage of the in-app reader.
	 *
	 * @param callable|null $open Given a version row, returns a Free_Library_Open_File or a WP_Error.
	 */
	public function __construct( ?callable $open = null ) {
		$this->open = $open ?? static fn( object $version ) => ( new Free_Library_Stored_File( true ) )->open( $version );
	}

	/**
	 * What a recording says of itself.
	 *
	 * @param object $version     Version row.
	 * @param string $fingerprint Changes when the file's bytes do.
	 * @return array{duration:float|null,chapters:list<array{start:float,title:string}>}
	 */
	public function read( object $version, string $fingerprint ): array {
		$none    = array(
			'duration' => null,
			'chapters' => array(),
		);
		$format  = free_library_audio_format_for_version( $version );
		if ( ! isset( self::PARSERS[ $format ] ) ) {
			return $none;
		}
		$remembered = 'free_library_chapters_' . substr( hash( 'sha256', (int) $version->id . ':' . $fingerprint ), 0, 32 );
		$cached     = get_transient( $remembered );
		if ( is_array( $cached ) && array_key_exists( 'duration', $cached ) && isset( $cached['chapters'] ) && is_array( $cached['chapters'] ) ) {
			return $cached;
		}

		$found = $none;
		$ttl   = 'google_drive' === ( $version->source_type ?? '' ) ? self::DRIVE_TTL : self::TTL;
		$file  = null;
		$bytes = null;
		try {
			$file = call_user_func( $this->open, $version );
			if ( is_wp_error( $file ) ) {
				$ttl = self::FAILED_TTL;
			} else {
				$bytes  = Free_Library_Audio_Bytes::of_file( $file );
				$parser = self::PARSERS[ $format ];
				$parsed = ( new $parser( $bytes ) )->read( self::MAX_CHAPTERS );
				$found  = self::admitted( $parsed['duration'], $parsed['chapters'] );
			}
		} catch ( Throwable $error ) {
			// A file that is not what it says keeps having no chapters; a storage
			// that failed, or threw, may answer next time.
			if ( null === $bytes || $bytes->failed() || ! $error instanceof RuntimeException ) {
				$ttl = self::FAILED_TTL;
			}
		} finally {
			if ( $file instanceof Free_Library_Open_File ) {
				$file->close();
			}
		}
		set_transient( $remembered, $found, $ttl );
		return $found;
	}

	/**
	 * Keep the starts that go forwards and lie within the recording, and clean
	 * the titles.
	 *
	 * @param float|null                            $duration Seconds.
	 * @param list<array{start:float,title:string}> $chapters As read.
	 * @return array{duration:float|null,chapters:list<array{start:float,title:string}>}
	 */
	public static function admitted( ?float $duration, array $chapters ): array {
		$kept = array();
		$last = 0.0;
		foreach ( $chapters as $chapter ) {
			$start = (float) $chapter['start'];
			if ( $start < $last || ( null !== $duration && $start >= $duration ) ) {
				continue;
			}
			$last   = $start;
			$title  = (string) preg_replace( '/[\x{0}-\x{1F}\x{7F}-\x{9F}]+/u', ' ', mb_scrub( $chapter['title'], 'UTF-8' ) );
			$kept[] = array(
				'start' => round( $start, 3 ),
				'title' => trim( mb_substr( trim( $title ), 0, self::MAX_TITLE ) ),
			);
			if ( count( $kept ) >= self::MAX_CHAPTERS ) {
				break;
			}
		}
		return array(
			'duration' => null === $duration ? null : round( $duration, 3 ),
			'chapters' => $kept,
		);
	}
}
