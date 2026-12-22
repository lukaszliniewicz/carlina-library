<?php
/**
 * One outbound request of a source connector.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Sends one request; implemented by Free_Library_Source_HTTP. */
interface Free_Library_Source_HTTP_Port {
	/**
	 * Send one request and follow nothing.
	 *
	 * Options: `headers`, `body`, `timeout` (seconds), `max_bytes` of the answer
	 * body, `to_file` (path the body is written to instead) and `stop_on` (status
	 * codes whose body is not to be received).
	 *
	 * @param string              $method HTTP method.
	 * @param string              $url Absolute URL.
	 * @param array<string,mixed> $options See above.
	 * @return array<string,mixed> `{state: answered, status, headers, body|file}` or
	 *                             `{state: failed, reason}` with refused_address, unreachable,
	 *                             timed_out, too_large or no_pinning.
	 */
	public function request( string $method, string $url, array $options = array() ): array;
}
