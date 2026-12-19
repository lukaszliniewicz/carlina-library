<?php
/**
 * Fixture double for localization command transaction state.
 *
 * @package FreeLibrary\Tests
 */

declare( strict_types=1 );

/**
 * Configurable transaction state for localization command tests.
 */
final class Free_Library_Transaction_State {
	/**
	 * Configured transaction state; null represents an unknown state.
	 *
	 * @var bool|null
	 */
	public static ?bool $active = false;

	/**
	 * Number of transaction-state checks made by the service.
	 *
	 * @var int
	 */
	public static int $checks = 0;

	/**
	 * Last database connection passed to the state check.
	 *
	 * @var object|null
	 */
	public static ?object $last_database = null;

	/**
	 * Return the fixture-controlled transaction state.
	 *
	 * @param object $database Database connection supplied by the service.
	 * @return bool|null Whether a transaction is active, or null when unknown.
	 */
	public static function is_active( $database ): ?bool {
		++self::$checks;
		self::$last_database = $database;

		return self::$active;
	}
}
