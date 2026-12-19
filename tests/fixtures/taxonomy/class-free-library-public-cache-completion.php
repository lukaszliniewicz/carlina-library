<?php
/**
 * Minimal invocation control for taxonomy write-cache completion tests.
 *
 * @package FreeLibraryTests
 */

/** Keep completion effects observable without loading the production cache helper. */
final class Free_Library_Public_Cache_Completion {

	/** Number of completion attempts.
	 *
	 * @var int
	 */
	public static $calls = 0;

	/** Database owners passed to completion.
	 *
	 * @var array<int, object>
	 */
	public static $drivers = array();

	/** Configured result returned by completion.
	 *
	 * @var mixed
	 */
	public static $result = true;

	/** Whether completion throws.
	 *
	 * @var bool
	 */
	public static $throws = false;

	/** Reset only this fake helper's observable state.
	 *
	 * @return void
	 */
	public static function reset() {
		self::$calls   = 0;
		self::$drivers = array();
		self::$result  = true;
		self::$throws  = false;
	}

	/** Return the controlled completion result after one callback attempt.
	 *
	 * @return mixed Configured completion result.
	 * @throws RuntimeException When configured to simulate unavailable completion.
	 */
	public static function complete() {
		++self::$calls;
		self::$drivers[] = $GLOBALS['wpdb'];
		if ( self::$throws ) {
			throw new RuntimeException( 'Synthetic cache completion failure.' );
		}
		if ( true === self::$result ) {
			free_library_bump_public_cache_version();
		}
		return self::$result;
	}
}
