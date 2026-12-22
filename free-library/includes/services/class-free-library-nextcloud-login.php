<?php
/**
 * Nextcloud Login Flow v2 and the two account calls a connection needs.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! interface_exists( 'Free_Library_Source_HTTP_Port' ) ) {
	require_once dirname( __DIR__ ) . '/core/interface-free-library-source-http-port.php';
}

/**
 * Obtains an app password without the Library ever seeing the account password.
 *
 * Failures have the states of the WebDAV client (refused, not_found, busy,
 * unreachable, malformed), some with a finite `reason`.
 */
final class Free_Library_Nextcloud_Login {
	/** Seconds a poll token is valid, as Nextcloud documents it. */
	const TOKEN_LIFETIME = 1200;

	/**
	 * Sends the requests.
	 *
	 * @var Free_Library_Source_HTTP_Port
	 */
	private $http;

	/**
	 * Store the transport.
	 *
	 * @param Free_Library_Source_HTTP_Port $http Transport.
	 */
	public function __construct( Free_Library_Source_HTTP_Port $http ) {
		$this->http = $http;
	}

	/**
	 * Begin a login at the server a person typed.
	 *
	 * @param string $url Host name or URL, with or without scheme, path or `index.php`.
	 * @return array<string,mixed> `{state: ok, login_url, poll_endpoint, poll_token, expires_at}`.
	 */
	public function start( string $url ): array {
		$base = $this->base( $url );
		if ( null === $base ) {
			return $this->result( 'malformed', 'invalid_url' );
		}
		$origin   = (string) $this->origin( $base );
		$target   = $base . '/index.php/login/v2';
		$asked_at = time();
		$answer   = $this->http->request( 'POST', $target, array( 'max_bytes' => 65536 ) );
		if ( 'answered' === $answer['state'] && in_array( $answer['status'], array( 301, 302, 307, 308 ), true ) ) {
			// Once, and only within the server that was typed.
			$location = (string) ( $answer['headers']['location'] ?? '' );
			if ( str_starts_with( $location, '/' ) && ! str_starts_with( $location, '//' ) ) {
				$location = $origin . $location;
			}
			if ( $this->origin( $location ) !== $origin ) {
				return $this->result( 'malformed', 'other_origin' );
			}
			$answer = $this->http->request( 'POST', $location, array( 'max_bytes' => 65536 ) );
		}
		$data = $this->json( $answer );
		if ( isset( $data['state'] ) ) {
			return $data;
		}
		$login = $data['json']['login'] ?? null;
		$poll  = $data['json']['poll'] ?? null;
		if ( ! is_string( $login ) || ! is_array( $poll ) || ! is_string( $poll['token'] ?? null ) || '' === $poll['token'] || ! is_string( $poll['endpoint'] ?? null ) ) {
			return $this->result( 'malformed' );
		}
		if ( $this->origin( $login ) !== $origin || $this->origin( $poll['endpoint'] ) !== $origin ) {
			return $this->result( 'malformed', 'other_origin' );
		}
		return array(
			'state'         => 'ok',
			'login_url'     => $login,
			'poll_endpoint' => $poll['endpoint'],
			'poll_token'    => $poll['token'],
			'expires_at'    => $asked_at + self::TOKEN_LIFETIME,
		);
	}

	/**
	 * Ask once whether the person has granted access.
	 *
	 * Nextcloud answers 404 both before the grant and after the token has run
	 * out, so the caller stops at the `expires_at` that start() gave.
	 *
	 * @param string $endpoint Poll endpoint from start().
	 * @param string $token Poll token from start().
	 * @return array<string,mixed> `{state: pending}` or `{state: granted, server, login, password}`.
	 */
	public function poll( string $endpoint, #[\SensitiveParameter] string $token ): array {
		$answer = $this->http->request(
			'POST',
			$endpoint,
			array(
				'headers'   => array( 'Content-Type' => 'application/x-www-form-urlencoded' ),
				'body'      => http_build_query( array( 'token' => $token ), '', '&' ),
				'max_bytes' => 65536,
			)
		);
		if ( 'answered' === $answer['state'] && 404 === $answer['status'] ) {
			return $this->result( 'pending' );
		}
		$data = $this->json( $answer );
		if ( isset( $data['state'] ) ) {
			return $data;
		}
		$server   = $data['json']['server'] ?? null;
		$login    = $data['json']['loginName'] ?? null;
		$password = $data['json']['appPassword'] ?? null;
		if ( ! is_string( $server ) || ! is_string( $login ) || '' === $login || ! is_string( $password ) || '' === $password ) {
			return $this->result( 'malformed' );
		}
		if ( null === $this->origin( $server ) || $this->origin( $server ) !== $this->origin( $endpoint ) ) {
			return $this->result( 'malformed', 'other_origin' );
		}
		return array(
			'state'    => 'granted',
			'server'   => rtrim( $server, '/' ),
			'login'    => $login,
			'password' => $password,
		);
	}

	/**
	 * The WebDAV root of the account.
	 *
	 * The user id can differ from the login name, for instance with e-mail logins.
	 *
	 * @param string $server Server URL.
	 * @param string $login Login name.
	 * @param string $password App password.
	 * @return array<string,mixed> `{state: ok, root, user_id}`.
	 */
	public function root( string $server, string $login, #[\SensitiveParameter] string $password ): array {
		$server = rtrim( $server, '/' );
		$data   = $this->json( $this->ocs( 'GET', $server . '/ocs/v2.php/cloud/user?format=json', $login, $password ) );
		if ( isset( $data['state'] ) ) {
			return $data;
		}
		$id = $data['json']['ocs']['data']['id'] ?? null;
		if ( ! is_string( $id ) || '' === $id || '.' === $id || '..' === $id || str_contains( $id, '/' ) ) {
			return $this->result( 'malformed' );
		}
		return array(
			'state'   => 'ok',
			'root'    => $server . '/remote.php/dav/files/' . rawurlencode( $id ) . '/',
			'user_id' => $id,
		);
	}

	/**
	 * Delete the app password on the server.
	 *
	 * @param string $server Server URL.
	 * @param string $login Login name.
	 * @param string $password App password.
	 * @return array<string,mixed> `{state: ok}`.
	 */
	public function revoke( string $server, string $login, #[\SensitiveParameter] string $password ): array {
		$answer = $this->ocs( 'DELETE', rtrim( $server, '/' ) . '/ocs/v2.php/core/apppassword', $login, $password );
		$data   = $this->json( $answer );
		if ( isset( $data['state'] ) ) {
			return $data;
		}
		// Any page can answer 200. Only this says that the password is gone.
		return $this->result( 'ok' === ( $data['json']['ocs']['meta']['status'] ?? null ) ? 'ok' : 'malformed' );
	}

	/**
	 * Call the OCS API as the account.
	 *
	 * @param string $method HTTP method.
	 * @param string $url URL.
	 * @param string $login Login name.
	 * @param string $password App password.
	 * @return array<string,mixed> Answer of the port.
	 */
	private function ocs( string $method, string $url, string $login, #[\SensitiveParameter] string $password ): array {
		return $this->http->request(
			$method,
			$url,
			array(
				'headers'   => array(
					// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic authentication.
					'Authorization'  => 'Basic ' . base64_encode( $login . ':' . $password ),
					'OCS-APIRequest' => 'true',
					'Accept'         => 'application/json',
				),
				'max_bytes' => 262144,
			)
		);
	}

	/**
	 * The decoded body of a 200 answer, or the finite failure.
	 *
	 * @param array<string,mixed> $answer Answer of the port.
	 * @return array<string,mixed> `{json}` or `{state, ...}`.
	 */
	private function json( array $answer ): array {
		if ( 'answered' !== $answer['state'] ) {
			return $this->result( 'too_large' === $answer['reason'] ? 'malformed' : 'unreachable', $answer['reason'] );
		}
		$status = $answer['status'];
		if ( 200 !== $status ) {
			if ( 401 === $status || 403 === $status ) {
				return $this->result( 'refused' );
			}
			if ( 404 === $status ) {
				return $this->result( 'not_found' );
			}
			if ( 429 === $status || 503 === $status ) {
				return $this->result( 'busy' );
			}
			return $this->result( $status >= 500 ? 'unreachable' : 'malformed', 'status_' . $status );
		}
		$json = json_decode( (string) ( $answer['body'] ?? '' ), true, 16 );
		return is_array( $json ) ? array( 'json' => $json ) : $this->result( 'malformed' );
	}

	/**
	 * The server's base URL from what a person typed; nothing is sent.
	 *
	 * @param string $url Typed text.
	 * @return string|null Origin and installation path, without a trailing slash.
	 */
	public function base( string $url ): ?string {
		$url = trim( $url );
		if ( '' === $url ) {
			return null;
		}
		if ( ! str_contains( $url, '://' ) ) {
			$url = 'https://' . $url;
		}
		$origin = $this->origin( $url );
		if ( null === $origin ) {
			return null;
		}
		// Whatever follows the installation folder in an address copied from the browser.
		$path = (string) preg_replace( '#/(?:index\.php|remote\.php|apps|login)(?:/.*)?\z#', '', (string) wp_parse_url( $url, PHP_URL_PATH ) );
		return $origin . rtrim( $path, '/' );
	}

	/**
	 * Scheme, host and port of an HTTP URL, the default port left out.
	 *
	 * @param string $url Absolute URL.
	 * @return string|null Null when it has none or carries user info.
	 */
	private function origin( string $url ): ?string {
		if ( 1 === preg_match( '/[\x00-\x20\x7f\\\\]/', $url ) ) {
			return null;
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || ! isset( $parts['scheme'], $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return null;
		}
		$scheme = strtolower( $parts['scheme'] );
		if ( 'https' !== $scheme && 'http' !== $scheme ) {
			return null;
		}
		$port = $parts['port'] ?? null;
		return $scheme . '://' . strtolower( $parts['host'] ) . ( null === $port || ( 'https' === $scheme ? 443 : 80 ) === $port ? '' : ':' . $port );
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
