<?php
/**
 * What the clients of remote sources make of an answer.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared by the WebDAV and S3 clients. The using class names
 * DEFAULT_RETRY_AFTER and MAXIMUM_RETRY_AFTER.
 */
trait Free_Library_Remote_Source_Answers {
	/**
	 * Judge a 206 and pass its bytes on. Nothing is passed unless the whole range arrived as asked.
	 *
	 * @param array<string,mixed> $answer Answer of the port.
	 * @param string              $file   Its body.
	 * @param int                 $offset First byte.
	 * @param int                 $length Number of bytes wanted.
	 * @param int                 $asked  Number of bytes asked for, at least as many.
	 * @param string|null         $etag   Strong ETag of the wanted version, or null for any.
	 * @param callable            $write  Receives the bytes in pieces.
	 * @return array<string,mixed> `{state: ok, bytes, etag}`.
	 */
	private function deliver_range( array $answer, string $file, int $offset, int $length, int $asked, ?string $etag, callable $write ): array {
		$sent = $answer['headers']['etag'] ?? null;
		if ( null === $sent ) {
			return $this->result( 'malformed', 'no_etag' );
		}
		if ( null !== $etag && $sent !== $etag ) {
			return $this->result( 'changed', 'etag' );
		}
		if ( ! self::strong( $sent ) ) {
			return $this->result( 'malformed', 'weak_etag' );
		}
		$got = $asked;
		if ( 1 !== preg_match( '/\Abytes (\d+)-(\d+)\/(\d+|\*)\z/', $answer['headers']['content-range'] ?? '', $range ) || (string) $offset !== $range[1] ) {
			return $this->result( 'malformed', 'bad_range' );
		}
		// A one-byte file answers the two-byte request with its one byte.
		if ( $asked > $length && '0' === $range[2] && '1' === $range[3] ) {
			$got = 1;
		}
		clearstatcache( true, $file );
		if ( (string) ( $offset + $got - 1 ) !== $range[2] || filesize( $file ) !== $got ) {
			return $this->result( 'malformed', 'bad_range' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Reads back our own temporary file.
		$stream = fopen( $file, 'rb' );
		if ( false === $stream ) {
			return $this->result( 'unreachable', 'temporary_file' );
		}
		$left = $length;
		while ( $left > 0 ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Reads back our own temporary file.
			$piece = fread( $stream, min( $left, 1048576 ) );
			if ( false === $piece || '' === $piece ) {
				break;
			}
			$left -= strlen( $piece );
			$write( $piece );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the stream opened above.
		fclose( $stream );
		return 0 === $left ? array(
			'state' => 'ok',
			'bytes' => $length,
			'etag'  => $sent,
		) : $this->result( 'unreachable', 'temporary_file' );
	}

	/**
	 * State of a server that asks to be left alone for a while.
	 *
	 * @param array<string,mixed> $answer Answer of the port.
	 * @return array<string,mixed>
	 */
	private function busy( array $answer ): array {
		// Seconds or a date (RFC 9110, 10.2.3).
		$after = trim( (string) ( $answer['headers']['retry-after'] ?? '' ) );
		if ( 1 === preg_match( '/\A\d+\z/', $after ) ) {
			$seconds = (int) $after;
		} else {
			$time    = '' === $after ? false : strtotime( $after );
			$seconds = false === $time ? self::DEFAULT_RETRY_AFTER : max( 0, $time - time() );
		}
		return $this->result( 'busy' ) + array( 'retry_after' => min( $seconds, self::MAXIMUM_RETRY_AFTER ) );
	}

	/**
	 * A new private file for an answer.
	 *
	 * @param string $prefix Start of its name.
	 * @return string|null
	 */
	private function temporary_file( string $prefix ): ?string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_tempnam -- wp_tempnam() is only loaded in wp-admin.
		$file = tempnam( function_exists( 'get_temp_dir' ) ? get_temp_dir() : sys_get_temp_dir(), $prefix );
		return false === $file ? null : $file;
	}

	/**
	 * Whether an ETag stands for exactly these bytes.
	 *
	 * @param string $etag ETag as the server sent it.
	 */
	private static function strong( string $etag ): bool {
		return 1 === preg_match( '/\A"[\x21\x23-\x7e\x80-\xff]*"\z/', $etag );
	}

	/**
	 * State for a request that got no answer.
	 *
	 * @param array<string,mixed> $answer Failed answer of the port.
	 * @return array<string,mixed>
	 */
	private function transport_failure( array $answer ): array {
		return $this->result( 'too_large' === $answer['reason'] ? 'malformed' : 'unreachable', $answer['reason'] );
	}

	/**
	 * Build a finite result.
	 *
	 * @param string      $state State.
	 * @param string|null $reason Optional reason.
	 * @return array<string,string>
	 */
	private function result( string $state, ?string $reason = null ): array {
		return array( 'state' => $state ) + ( null === $reason ? array() : array( 'reason' => $reason ) );
	}
}
