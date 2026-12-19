<?php
/**
 * Fixture double for public-cache completion.
 *
 * @package FreeLibrary\Tests
 */

declare( strict_types=1 );

/**
 * Configurable cache completion acknowledgement for boundary fixtures.
 */
final class Free_Library_Public_Cache_Completion {
	/**
	 * Whether the fixture acknowledges cache completion.
	 *
	 * @var bool
	 */
	public static bool $success = true;
	/**
	 * Whether completion throws before invalidating the cache.
	 *
	 * @var bool
	 */
	public static bool $throws = false;

	/**
	 * Number of cache-completion attempts made by a caller.
	 *
	 * @var int
	 */
	public static int $attempts = 0;

	/**
	 * Complete cache invalidation or return the configured failure.
	 *
	 * @return bool Whether cache invalidation was acknowledged.
	 * @throws RuntimeException For an injected completion exception.
	 */
	public static function complete(): bool {
		++self::$attempts;
		if ( self::$throws ) {
			throw new RuntimeException( 'Private cache completion failure.' );
		}
		if ( ! self::$success ) {
			return false;
		}

		free_library_bump_public_cache_version();

		return true;
	}
}
