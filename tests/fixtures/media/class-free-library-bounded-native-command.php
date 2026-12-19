<?php
/**
 * Recording native-command double for the cover lifecycle fixture.
 *
 * @package FreeLibraryTests
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Records native caller arguments and returns fixture-controlled outcomes.
 */
final class Free_Library_Bounded_Native_Command {

	/**
	 * Recorded caller arguments.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	public static array $calls = array();

	/**
	 * Fixture-owned response callback.
	 *
	 * @var mixed
	 */
	public static mixed $handler = null;

	/**
	 * Record one command and return the fixture response.
	 *
	 * @param array<array-key,mixed> $command Fixed caller arguments.
	 * @param int                    $timeout_ms Caller deadline.
	 * @param int                    $stderr_limit Caller stderr bound.
	 * @param int                    $stdout_limit Caller stdout bound.
	 * @return array{exit_code:int,stdout:string,stderr:string}|null Fixture response.
	 */
	public static function run( array $command, int $timeout_ms, int $stderr_limit, int $stdout_limit = 65536 ): ?array {
		self::$calls[] = array(
			'command'      => $command,
			'timeout_ms'   => $timeout_ms,
			'stderr_limit' => $stderr_limit,
			'stdout_limit' => $stdout_limit,
		);
		$handler       = self::$handler;
		return is_callable( $handler ) ? $handler( $command ) : null;
	}
}
