<?php
/**
 * Bounded copy of one Commons portrait into the Library (ADR-0228).
 *
 * The two hosts of Wikimedia's pictures only, HTTPS, 8 MiB and a real image check.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! interface_exists( 'Free_Library_Source_HTTP_Port' ) ) {
	require_once dirname( __DIR__ ) . '/core/interface-free-library-source-http-port.php';
}

/** Fetch a Commons portrait for local storage. */
final class Free_Library_People_Photo_Fetcher {
	/** Where Commons keeps files, and where it makes them smaller. */
	const HOSTS         = array( 'upload.wikimedia.org', 'thumb.wikimedia.org' );
	const MAXIMUM_BYTES = 8388608;
	const CONTENT_TYPES = array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif' );

	/**
	 * Guarded HTTP port.
	 *
	 * @var Free_Library_Source_HTTP_Port
	 */
	private $http;

	/** Take the HTTP port. */
	public function __construct( Free_Library_Source_HTTP_Port $http ) {
		$this->http = $http;
	}

	/**
	 * Admit and download one admitted Commons thumbnail.
	 *
	 * @param mixed $url Thumbnail address.
	 * @return array{body:string,content_type:string}|WP_Error
	 */
	public function fetch( mixed $url ): array|WP_Error {
		if ( ! is_string( $url ) || '' === $url || strlen( $url ) > 2048 || 1 === preg_match( '/[\x00-\x20\x7f\\\\]/', $url ) ) {
			return $this->error( 'people_photo_invalid_url', 400 );
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || 'https' !== strtolower( $parts['scheme'] ?? '' ) || ! in_array( strtolower( $parts['host'] ?? '' ), self::HOSTS, true ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['fragment'] ) || ! str_starts_with( $parts['path'] ?? '', '/') ) {
			return $this->error( 'people_photo_invalid_url', 400 );
		}
		try {
			$response = $this->http->request(
				'GET',
				$url,
				array(
					'headers'    => array( 'Accept' => implode( ', ', self::CONTENT_TYPES ) ),
					'timeout'    => 15,
					'max_bytes'  => self::MAXIMUM_BYTES,
					'user_agent' => class_exists( 'Free_Library_People_Lookup_Client' ) ? Free_Library_People_Lookup_Client::user_agent() : null,
				)
			);
			if ( 'answered' !== ( $response['state'] ?? null ) || 200 !== (int) ( $response['status'] ?? 0 ) ) {
				return $this->error( 'people_photo_unavailable', 502 );
			}
			$body = (string) ( $response['body'] ?? '' );
			if ( '' === $body || strlen( $body ) > self::MAXIMUM_BYTES ) {
				return $this->error( 'people_photo_invalid', 502 );
			}
			$content_type = strtolower( trim( explode( ';', (string) ( $response['headers']['content-type'] ?? '' ), 2 )[0] ) );
			if ( ! in_array( $content_type, self::CONTENT_TYPES, true ) ) {
				return $this->error( 'people_photo_invalid_type', 415 );
			}
			$mime = function_exists( 'finfo_buffer' ) ? self::detected_mime( $body ) : $content_type;
			if ( $mime !== $content_type ) {
				return $this->error( 'people_photo_invalid_type', 415 );
			}
			if ( ! self::is_real_image( $body, $content_type ) ) {
				return $this->error( 'people_photo_invalid', 502 );
			}
			return array(
				'body'         => $body,
				'content_type' => $content_type,
			);
		} catch ( Throwable $error ) {
			return $this->error( 'people_photo_unavailable', 502 );
		}
	}

	/**
	 * Check the bytes with the same image reader the Library uses for uploads.
	 *
	 * @param string $body         Image bytes.
	 * @param string $content_type Expected MIME.
	 */
	private static function is_real_image( string $body, string $content_type ): bool {
		$temp = tempnam( sys_get_temp_dir(), 'fl_people_' );
		if ( false === $temp ) {
			return false;
		}
		try {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Bound temporary image probe, removed in finally.
			if ( strlen( $body ) !== file_put_contents( $temp, $body ) ) {
				return false;
			}
			$size = wp_getimagesize( $temp );
			return is_array( $size ) && ! empty( $size[0] ) && ! empty( $size[1] ) && $size[0] > 0 && $size[1] > 0 && $size['mime'] === $content_type;
		} finally {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Removes only the temporary image probe.
			@unlink( $temp );
		}
	}

	/**
	 * Read the real MIME of bytes without touching the filesystem.
	 *
	 * @param string $body Image bytes.
	 */
	private static function detected_mime( string $body ): string {
		$info = new finfo( FILEINFO_MIME_TYPE );
		return strtolower( trim( (string) $info->buffer( $body ) ) );
	}

	/**
	 * One finite error.
	 *
	 * @param string $code   Internal code.
	 * @param int    $status HTTP status.
	 * @return WP_Error
	 */
	private function error( string $code, int $status ): WP_Error {
		return new WP_Error( $code, __( 'The photograph could not be copied.', 'free-library' ), array( 'status' => $status ) );
	}
}
