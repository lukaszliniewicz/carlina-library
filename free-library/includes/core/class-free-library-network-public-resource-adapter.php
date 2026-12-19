<?php
/**
 * Passive boundary for the optional integrated public-resource owner.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Preserve the current host transport without a second fallback. */
final class Free_Library_Network_Public_Resource_Adapter {
	/**
	 * Observe the current provider and its separately owned egress marker.
	 *
	 * @return 'available'|'unavailable'|'absent' Current uncached state.
	 */
	public static function state(): string {
		if ( function_exists( 'iarf_fetch_safe_public_resource' ) ) {
			return 'available';
		}
		if ( defined( 'IARF_SAFE_HTTP_EGRESS_PROXY' ) && '' !== IARF_SAFE_HTTP_EGRESS_PROXY ) {
			return 'unavailable';
		}
		return 'absent';
	}

	/**
	 * Invoke only the current integrated owner with the fixed cover bounds.
	 *
	 * @param string $url Admitted public URL.
	 * @return mixed Current provider result, including its unchanged WP_Error.
	 */
	public static function fetch( string $url ): mixed {
		if ( function_exists( 'iarf_fetch_safe_public_resource' ) ) {
			try {
				return iarf_fetch_safe_public_resource(
					$url,
					array(
						'timeout_ms'    => 15000,
						'maximum_bytes' => 8388608,
						'content_types' => array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif' ),
					)
				);
			} catch ( Throwable $error ) {
				return new WP_Error( 'safe_http_unavailable', 'Safe cover download is unavailable.', array( 'status' => 503 ) );
			}
		}
		return new WP_Error( 'safe_http_unavailable', 'Safe cover download is unavailable.', array( 'status' => 503 ) );
	}
}
