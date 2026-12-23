<?php
/**
 * Sign-in for reading apps (ADR-0192).
 *
 * These passwords open only what calls this class: nothing else on the site
 * recognises them.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Decide whose password a reading app has sent.
 */
final class Free_Library_App_Access {
	const OPTION = 'free_library_reading_apps_enabled';
	// Wrong passwords allowed in the window, in seconds (ADR-0192, point 8).
	const WINDOW        = 600;
	const LOGIN_LIMIT   = 10;
	const ADDRESS_LIMIT = 60;

	/** Whether an administrator has turned reading apps on. */
	public static function enabled(): bool {
		return (bool) get_option( self::OPTION, false );
	}

	/**
	 * The person a password belongs to.
	 *
	 * @param string $login       User name or e-mail address the app sent.
	 * @param string $fingerprint Lower-case MD5 of the password, in hex.
	 * @param string $purpose     'catalogue' or 'position'.
	 * @return int|WP_Error User id, or an error whose data holds the status: 401,
	 *                      403 (no longer an approved member), 429 (with retry_after) or 500.
	 */
	public static function authenticate( string $login, string $fingerprint, string $purpose ) {
		if ( ! self::enabled() ) {
			return self::refused();
		}

		$login = strtolower( trim( $login ) );
		// Only the address of the connection: anything else is the client's word.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only ever hashed.
		$address = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) : '';
		// Never a name alone: a stranger could then shut a member out everywhere.
		$limits = array(
			self::failure_key( $address . "\n" . $login ) => self::LOGIN_LIMIT,
			self::failure_key( $address )                 => self::ADDRESS_LIMIT,
		);

		$retry_after = 0;
		foreach ( $limits as $key => $limit ) {
			$failures = self::failures( $key );
			if ( count( $failures ) >= $limit ) {
				$retry_after = max( $retry_after, $failures[0] + self::WINDOW - time() );
			}
		}
		if ( $retry_after > 0 ) {
			return new WP_Error(
				'reading_apps_limited',
				__( 'Too many wrong passwords. Try again later.', 'free-library' ),
				array(
					'status'      => 429,
					'retry_after' => $retry_after,
				)
			);
		}

		$row  = 1 === preg_match( '/\A[0-9a-f]{32}\z/', $fingerprint ) ? Free_Library_App_Connection_Store::find_by_fingerprint( $fingerprint ) : null;
		if ( is_wp_error( $row ) ) {
			// The database's fault is nobody's wrong password.
			return $row;
		}
		$user = $row ? get_userdata( (int) $row['user_id'] ) : false;
		if ( ! $row || ! $user || ! in_array( $login, array( strtolower( $user->user_login ), strtolower( $user->user_email ) ), true ) ) {
			foreach ( array_keys( $limits ) as $key ) {
				$failures   = self::failures( $key );
				$failures[] = time();
				set_transient( $key, $failures, self::WINDOW );
			}
			return self::refused();
		}

		if ( ! Free_Library_Membership_Adapter::is_approved_principal( $user->ID ) ) {
			return new WP_Error( 'reading_apps_not_member', __( 'This account is not an approved member.', 'free-library' ), array( 'status' => 403 ) );
		}

		Free_Library_App_Connection_Store::touch( $row, $purpose );
		return (int) $user->ID;
	}

	/**
	 * MD5 of a typed password: spaces and hyphens left out, lower case. MD5
	 * because KOReader's sync sends nothing else.
	 *
	 * @param string $password Password as typed.
	 */
	public static function fingerprint( string $password ): string {
		return md5( strtolower( str_replace( array( ' ', '-' ), '', $password ) ) );
	}

	/**
	 * User name and password of this request's Basic header. FastCGI set-ups
	 * differ in where they put it.
	 *
	 * @return array{login:string,password:string}|null
	 */
	public static function basic_credentials(): ?array {
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Credentials must arrive unaltered; they are only compared and hashed.
		if ( isset( $_SERVER['PHP_AUTH_USER'] ) ) {
			return array(
				'login'    => (string) wp_unslash( $_SERVER['PHP_AUTH_USER'] ),
				'password' => isset( $_SERVER['PHP_AUTH_PW'] ) ? (string) wp_unslash( $_SERVER['PHP_AUTH_PW'] ) : '',
			);
		}
		foreach ( array( 'HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION' ) as $name ) {
			$header = isset( $_SERVER[ $name ] ) ? (string) wp_unslash( $_SERVER[ $name ] ) : '';
			if ( 1 !== preg_match( '/\A\s*Basic\s+([A-Za-z0-9+\/]+={0,2})\s*\z/i', $header, $matches ) ) {
				continue;
			}
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- The Basic scheme is base64.
			$decoded = base64_decode( $matches[1], true );
			if ( false !== $decoded && str_contains( $decoded, ':' ) ) {
				list( $login, $password ) = explode( ':', $decoded, 2 );
				return array(
					'login'    => $login,
					'password' => $password,
				);
			}
		}
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		return null;
	}

	/**
	 * Transient name that holds a hash and nothing readable.
	 *
	 * @param string $who Address, or address and user name.
	 */
	private static function failure_key( string $who ): string {
		return 'free_library_app_fail_' . hash( 'sha256', $who );
	}

	/**
	 * Times of the wrong passwords still inside the window, oldest first.
	 *
	 * @param string $key Transient name.
	 * @return list<int>
	 */
	private static function failures( string $key ): array {
		$stored = get_transient( $key );
		$since  = time() - self::WINDOW;
		return is_array( $stored )
			? array_values( array_filter( array_map( 'intval', $stored ), static fn( int $at ): bool => $at > $since ) )
			: array();
	}

	/** The same answer for a wrong password, an unknown one and a wrong user name. */
	private static function refused(): WP_Error {
		return new WP_Error( 'reading_apps_unauthorized', __( 'The user name or password is not right.', 'free-library' ), array( 'status' => 401 ) );
	}
}
