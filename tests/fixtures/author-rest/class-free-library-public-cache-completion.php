<?php
/**
 * Controlled fixed cache-completion result for author REST boundary tests.
 *
 * @package FreeLibraryTests
 */

/**
 * Control only the author's invocation of the separately tested cache proof.
 */
final class Free_Library_Public_Cache_Completion {
	/**
	 * Actual completion calls, independent of the retained raw-bump counter.
	 *
	 * @var int
	 */
	public static int $calls = 0;
	/**
	 * Selected finite callback outcome.
	 *
	 * @var mixed
	 */
	public static mixed $result = true;
	/**
	 * Selected throw, diagnostic or captured-driver fault.
	 *
	 * @var string
	 */
	public static string $fault_mode = '';

	/**
	 * Observe the exact existing cache-completion call without copying its proof.
	 *
	 * @return mixed Controlled acknowledgment.
	 * @throws RuntimeException For the selected callback failure.
	 */
	public static function complete() {
		++self::$calls;
		if ( 'throw' === self::$fault_mode ) {
			throw new RuntimeException( 'private cache completion detail' );
		}
		if ( 'global' === self::$fault_mode ) {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulate lost captured-driver ownership during this fixed completion call.
			$GLOBALS['wpdb'] = new Author_Boundary_WPDB();
		}
		if ( 'error' === self::$fault_mode ) {
			$GLOBALS['wpdb']->last_error = 'private cache completion diagnostic';
		}
		if ( 'malformed_error' === self::$fault_mode ) {
			$GLOBALS['wpdb']->last_error = array( 'private malformed cache diagnostic' );
		}
		if ( true === self::$result ) {
			free_library_bump_public_cache_version();
		}
		return self::$result;
	}
}
