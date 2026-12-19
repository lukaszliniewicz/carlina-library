<?php
/**
 * YouTube family completion used by the registered CLI command.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! class_exists( 'Free_Library_YouTube_Conversion_Apply' ) ) {
	require_once __DIR__ . '/class-free-library-youtube-conversion-apply.php';
}
if ( ! class_exists( 'Free_Library_Public_Cache_Completion' ) ) {
	require_once __DIR__ . '/class-free-library-public-cache-completion.php';
}

/** Owns only fixed cache completion after this family's returned database core. */
final class Free_Library_YouTube_Conversion_Command {
	/**
	 * Apply/replay the existing core and complete cache after its cleanup returns.
	 *
	 * @param array<mixed> $manifest Complete original reviewed ready manifest.
	 * @param int          $actor Original explicit administrator.
	 * @return array<string,mixed>|WP_Error Existing result with cache completion.
	 */
	public static function apply( array $manifest, int $actor ): array|WP_Error {
		$result = Free_Library_YouTube_Conversion_Apply::apply( $manifest, $actor );
		return $result instanceof WP_Error ? $result : self::complete( $result );
	}

	/**
	 * Restore/replay the existing core and complete cache after cleanup returns.
	 *
	 * @param array<mixed> $manifest Complete original reviewed ready manifest.
	 * @param int          $actor Original explicit administrator.
	 * @return array<string,mixed>|WP_Error Existing result with cache completion.
	 */
	public static function restore( array $manifest, int $actor ): array|WP_Error {
		$result = Free_Library_YouTube_Conversion_Apply::restore( $manifest, $actor );
		return $result instanceof WP_Error ? $result : self::complete( $result );
	}

	/**
	 * Annotate only the returned copy, leaving immutable core receipt bytes alone.
	 *
	 * @param array<string,mixed> $result Confirmed existing core success.
	 * @return array<string,mixed> Retry-safe finite completion result.
	 */
	private static function complete( array $result ): array {
		$result['cache_completed'] = Free_Library_Public_Cache_Completion::complete();
		if ( $result['cache_completed'] ) {
			$result['followup_required'] = false;
		}
		return $result;
	}
}
