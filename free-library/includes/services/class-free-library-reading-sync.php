<?php
/**
 * KOReader's reading-position sync, below `<catalogue>/sync/` (ADR-0193).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Answers the protocol of koreader-sync-server before WordPress runs its own
 * query. KOReader waits two to five seconds, so nothing here reads a file.
 */
final class Free_Library_Reading_Sync {
	// Most of a request body that is read; a place takes about a kilobyte.
	const BODY_LIMIT = 65536;

	/**
	 * Listen for the sync rewrite rule.
	 */
	public static function register_hooks(): void {
		add_action( 'parse_request', array( self::class, 'parse_request' ) );
	}

	/**
	 * Send the answer for a sync address and stop, or leave the request alone.
	 *
	 * @param mixed $wp Current WordPress environment.
	 */
	public static function parse_request( $wp ): void {
		$page_id = (int) get_option( 'free_library_page_id', 0 );
		$slug    = $page_id ? (string) get_post_field( 'post_name', $page_id ) : '';
		if ( '' === $slug || ! is_object( $wp ) || Free_Library_Router::sync_rule( $slug ) !== ( $wp->matched_rule ?? '' ) ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Credentials are only compared and hashed.
		$response = ( new self() )->respond(
			(string) ( $wp->query_vars[ FREE_LIBRARY_PREFIX . '_sync' ] ?? '' ),
			isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'get',
			isset( $_SERVER['HTTP_X_AUTH_USER'] ) ? (string) wp_unslash( $_SERVER['HTTP_X_AUTH_USER'] ) : '',
			isset( $_SERVER['HTTP_X_AUTH_KEY'] ) ? (string) wp_unslash( $_SERVER['HTTP_X_AUTH_KEY'] ) : '',
			(string) file_get_contents( 'php://input', false, null, 0, self::BODY_LIMIT )
		);
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( null === $response ) {
			// WordPress sends its own 404 from the `error` query variable.
			$wp->query_vars = array( 'error' => '404' );
			return;
		}

		while ( ob_get_level() > 0 && ob_end_clean() ) {
			continue;
		}
		status_header( $response['status'] );
		foreach ( $response['headers'] as $name => $value ) {
			header( $name . ': ' . $value );
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON from wp_json_encode, sent as application/json.
		echo $response['body'];
		exit;
	}

	/**
	 * Decide the answer to one request.
	 *
	 * @param string $path   Path below `sync`.
	 * @param string $method Request method.
	 * @param string $login  The x-auth-user header.
	 * @param string $key    The x-auth-key header: MD5 of the app password.
	 * @param string $body   Request body.
	 * @return array{status:int,headers:array<string,string>,body:string}|null Null when there is nothing at this address.
	 */
	public function respond( string $path, string $method, string $login, string $key, string $body ): ?array {
		if ( ! Free_Library_App_Access::enabled() ) {
			return null;
		}
		$path     = trim( $path, '/' );
		$method   = strtoupper( $method );
		$document = null;
		if ( str_starts_with( $path, 'syncs/progress/' ) ) {
			$document = substr( $path, strlen( 'syncs/progress/' ) );
			$allowed  = 'GET';
		} else {
			$allowed = array(
				'healthcheck'    => 'GET',
				'users/create'   => 'POST',
				'users/auth'     => 'GET',
				'syncs/progress' => 'PUT',
			)[ $path ] ?? null;
		}
		if ( null === $allowed ) {
			return null;
		}
		if ( $method !== $allowed ) {
			return self::answer( 405, array( 'message' => 'Method not allowed' ), array( 'Allow' => $allowed ) );
		}
		if ( 'healthcheck' === $path ) {
			return self::answer( 200, array( 'state' => 'OK' ) );
		}
		if ( 'users/create' === $path ) {
			return self::error( 402, 2005, __( 'Accounts are made on the library\'s website. Sign in with your user name and an app password from My Library.', 'free-library' ) );
		}

		$user = '' === $login || '' === $key
			? new WP_Error( 'reading_apps_unauthorized', '', array( 'status' => 401 ) )
			: Free_Library_App_Access::authenticate( $login, strtolower( $key ), 'position' );
		if ( is_wp_error( $user ) ) {
			$data = (array) $user->get_error_data();
			if ( 429 === ( $data['status'] ?? 0 ) ) {
				return self::error( 429, 2001, $user->get_error_message(), array( 'Retry-After' => (string) max( 1, (int) ( $data['retry_after'] ?? 600 ) ) ) );
			}
			return self::error( (int) ( $data['status'] ?? 401 ), 2001, 'Unauthorized' );
		}
		// The rights to read are those of the password's owner, whatever cookie came along.
		wp_set_current_user( $user );

		if ( 'users/auth' === $path ) {
			return self::answer( 200, array( 'authorized' => 'OK' ) );
		}
		return null === $document ? self::put( $user, $body ) : self::get( $user, $document );
	}

	/**
	 * The later of the app's place and the Library's, or an empty object.
	 *
	 * @param int    $user_id  Owner.
	 * @param string $document Fingerprint from the address.
	 * @return array{status:int,headers:array<string,string>,body:string}
	 */
	private static function get( int $user_id, string $document ): array {
		global $wpdb;
		if ( ! self::is_document( $document ) ) {
			return self::error( 403, 2004, "Field 'document' not provided." );
		}
		$app    = Free_Library_App_Positions::find( $user_id, strtolower( $document ) );
		$failed = ! empty( $wpdb->last_error );
		$place  = $failed ? null : Free_Library_App_Positions::library_place( $user_id, strtolower( $document ), $app );
		// An app must not take a failed lookup for "nowhere yet", nor get the older of two places.
		if ( $failed || ( null === $place && ! empty( $wpdb->last_error ) ) ) {
			return self::error( 502, 2000, __( 'Could not load reading progress.', 'free-library' ) );
		}
		$place = $place ?? $app;
		if ( null === $place ) {
			return self::answer( 200, new stdClass() );
		}
		return self::answer(
			200,
			array(
				'document'   => $document,
				'percentage' => $place['percentage'],
				'progress'   => $place['progress'],
				'device'     => $place['device'],
				'device_id'  => $place['device_id'],
				'timestamp'  => $place['updated_at'],
			)
		);
	}

	/**
	 * Keep a place.
	 *
	 * @param int    $user_id Owner.
	 * @param string $body    JSON.
	 * @return array{status:int,headers:array<string,string>,body:string}
	 */
	private static function put( int $user_id, string $body ): array {
		$sent     = json_decode( $body, true );
		$document = is_array( $sent ) ? ( $sent['document'] ?? null ) : null;
		if ( ! is_string( $document ) || ! self::is_document( $document ) ) {
			return self::error( 403, 2004, "Field 'document' not provided." );
		}
		// KOReader sends a PDF's page as a number.
		$progress   = is_int( $sent['progress'] ?? null ) ? (string) $sent['progress'] : ( $sent['progress'] ?? null );
		$percentage = $sent['percentage'] ?? null;
		$device     = is_string( $sent['device'] ?? null ) ? sanitize_text_field( $sent['device'] ) : '';
		$device_id  = is_string( $sent['device_id'] ?? '' ) ? sanitize_text_field( (string) ( $sent['device_id'] ?? '' ) ) : '';
		if ( ! is_string( $progress ) || '' === $progress || mb_strlen( $progress ) > Free_Library_App_Positions::PROGRESS_LENGTH
			|| ! is_numeric( $percentage ) || $percentage < 0 || $percentage > 1 || '' === $device ) {
			return self::error( 403, 2003, 'Invalid request' );
		}
		$saved = Free_Library_App_Positions::save(
			$user_id,
			strtolower( $document ),
			array(
				'progress'   => $progress,
				'percentage' => (float) $percentage,
				'device'     => $device,
				'device_id'  => $device_id,
			)
		);
		if ( is_wp_error( $saved ) ) {
			return self::error( 502, 2000, $saved->get_error_message() );
		}
		return self::answer(
			200,
			array(
				'document'  => $document,
				'timestamp' => $saved,
			)
		);
	}

	/**
	 * A fingerprint, or KOReader's MD5 of a file name.
	 *
	 * @param string $document Sent value.
	 */
	private static function is_document( string $document ): bool {
		return 1 === preg_match( '/\A[0-9a-fA-F]{32}\z/', $document );
	}

	/**
	 * An error in the protocol's shape.
	 *
	 * @param int                  $status  Status code.
	 * @param int                  $code    Protocol's error number.
	 * @param string               $message Text KOReader may show.
	 * @param array<string,string> $headers Further headers.
	 * @return array{status:int,headers:array<string,string>,body:string}
	 */
	private static function error( int $status, int $code, string $message, array $headers = array() ): array {
		return self::answer(
			$status,
			array(
				'code'    => $code,
				'message' => $message,
			),
			$headers
		);
	}

	/**
	 * A JSON answer that no cache keeps.
	 *
	 * @param int                  $status  Status code.
	 * @param mixed                $data    Body.
	 * @param array<string,string> $headers Further headers.
	 * @return array{status:int,headers:array<string,string>,body:string}
	 */
	private static function answer( int $status, $data, array $headers = array() ): array {
		$body = (string) wp_json_encode( $data );
		return array(
			'status'  => $status,
			'headers' => $headers + array(
				'Content-Type'   => 'application/json; charset=UTF-8',
				'Content-Length' => (string) strlen( $body ),
				'Cache-Control'  => 'private, no-store',
				'X-Robots-Tag'   => 'noindex',
			),
			'body'    => $body,
		);
	}
}
