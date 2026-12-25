<?php
/**
 * Stands for the record of where files came from and keeps what it is given.
 * Declared before the writers, which then do not load the real one.
 *
 * @package FreeLibrary
 */

declare(strict_types=1);

final class Free_Library_Origins {
	/** Arguments of each call: version or item, origin and, for a file, whether again. */
	public static array $files   = array();
	public static array $details = array();
	/** Items and versions that were read. */
	public static array $reads = array();
	/** What a read answers, and whether a write fails. */
	public static ?array $answer = null;
	public static bool $fails    = false;
	/** How many agents' calls are running, and how many there were. */
	public static int $agent  = 0;
	public static int $agents = 0;

	public static function by_agent( callable $work ): mixed {
		++self::$agent;
		++self::$agents;
		try {
			return $work();
		} finally {
			--self::$agent;
		}
	}

	public static function record_file( int $version_id, array $origin, bool $again = false ): bool {
		self::$files[] = array( $version_id, $origin, $again );
		return ! self::$fails;
	}

	public static function record_details( int $item_id, array $origin ): bool {
		self::$details[] = array( $item_id, $origin );
		return ! self::$fails;
	}

	public static function of_item( int $item_id, array $version_ids ): ?array {
		self::$reads[] = array( $item_id, $version_ids );
		return self::$answer;
	}
}
