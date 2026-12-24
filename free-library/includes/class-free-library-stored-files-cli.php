<?php
/**
 * WP-CLI commands for the list of stored files (ADR-0197).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Look for stored files and say what was found. Nothing is changed or deleted.
 */
final class Free_Library_Stored_Files_CLI {
	/** Seconds to wait for another pass, and how often. */
	const WAIT  = 5;
	const WAITS = 60;

	/**
	 * Look through the storages until finished.
	 *
	 * ## OPTIONS
	 *
	 * [--start]
	 * : Start a new look, unless one is under way.
	 *
	 * ## EXAMPLES
	 *
	 *     wp free-library files look --start
	 *
	 * @param array<int,string>   $args       Positional arguments, which must be empty.
	 * @param array<string,mixed> $assoc_args Named arguments.
	 * @return void
	 */
	public function look( $args, $assoc_args ): void {
		if ( array() !== $args || array() !== array_diff( array_keys( $assoc_args ), array( 'start' ) ) ) {
			WP_CLI::error( 'Usage: wp free-library files look [--start].' );
			return;
		}
		$look = new Free_Library_Stored_Files_Look();
		if ( isset( $assoc_args['start'] ) || null === Free_Library_Stored_Files_Look::state() ) {
			try {
				if ( ! $look->request() ) {
					WP_CLI::error( 'Another pass is running. Try again in a minute.' );
					return;
				}
			} catch ( RuntimeException $error ) {
				WP_CLI::error( $error->getMessage() );
				return;
			}
		}
		for ( $waited = 0; $waited < self::WAITS; ) {
			$outcome = $look->pass();
			if ( 'done' === $outcome ) {
				WP_CLI::success( 'The look is finished.' );
				return;
			}
			if ( 'busy' === $outcome ) {
				++$waited;
				sleep( self::WAIT );
			} elseif ( 'more' !== $outcome ) {
				break;
			}
		}
		WP_CLI::error( 'The look did not finish. Another pass may be running, or the database could not be used; see the error log.' );
	}

	/**
	 * Print the numbers of the latest look.
	 *
	 * ## EXAMPLES
	 *
	 *     wp free-library files summary
	 *
	 * @param array<int,string>   $args       Positional arguments, which must be empty.
	 * @param array<string,mixed> $assoc_args Named arguments, which must be empty.
	 * @return void
	 */
	public function summary( $args, $assoc_args ): void {
		if ( array() !== $args || array() !== $assoc_args ) {
			WP_CLI::error( 'Usage: wp free-library files summary.' );
			return;
		}
		try {
			$summary = ( new Free_Library_Stored_Files() )->summary();
		} catch ( RuntimeException $error ) {
			WP_CLI::error( $error->getMessage() );
			return;
		}
		WP_CLI::line( (string) wp_json_encode( $summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
	}
}
