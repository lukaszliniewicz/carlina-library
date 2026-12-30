<?php
/**
 * WP-CLI commands for the list of stored files (ADR-0197, ADR-0199).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Look for stored files, say what was found, and delete or set aside what a person names.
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

	/**
	 * Delete stored files for good.
	 *
	 * ## OPTIONS
	 *
	 * <id>...
	 * : Ids from the list of stored files.
	 *
	 * [--yes]
	 * : Do not ask.
	 *
	 * ## EXAMPLES
	 *
	 *     wp free-library files delete 12 13 --user=1
	 *
	 * Removing the versions of files in the file trash needs `--user`.
	 *
	 * @param array<int,string>   $args       File ids.
	 * @param array<string,mixed> $assoc_args Named arguments.
	 * @return void
	 */
	public function delete( $args, $assoc_args ): void {
		$ids = self::ids( $args );
		if ( ! $ids || array() !== array_diff( array_keys( $assoc_args ), array( 'yes' ) ) ) {
			WP_CLI::error( 'Usage: wp free-library files delete <id>... [--yes].' );
			return;
		}
		try {
			$service = new Free_Library_Stored_Files();
			$chosen  = $service->choose( $ids );
			foreach ( $chosen['refused'] as $reason => $files ) {
				WP_CLI::warning( "{$files} left alone. {$reason}" );
			}
			if ( ! $chosen['rows'] ) {
				WP_CLI::error( 'None of these files may be deleted.' );
				return;
			}
			$places    = array();
			$elsewhere = ( new Free_Library_Bucket_Storage() )->public_settings();
			// Another WebDAV server may delete for good.
			$elsewhere = array(
				'nextcloud' => 'the Nextcloud (into its bin)',
				'webdav'    => 'the WebDAV server (which may have no bin)',
			)[ $elsewhere['service'] ?? '' ] ?? 'the bucket (which has no bin)';
			foreach ( $chosen['rows'] as $row ) {
				$place = 'server, ' . $row['visibility'];
				$place = array(
					'google_drive' => 'Google Drive (into its bin)',
					'bucket'       => $elsewhere,
				)[ $row['storage'] ] ?? 'the ' . $place;
				$places[ $place ] = ( $places[ $place ] ?? 0 ) + 1;
			}
			$where = array();
			foreach ( $places as $place => $files ) {
				$where[] = "{$files} on {$place}";
			}
			WP_CLI::confirm( sprintf( 'Delete %s (%d bytes) for good: %s?', 1 === count( $chosen['rows'] ) ? '1 file' : count( $chosen['rows'] ) . ' files', array_sum( array_column( $chosen['rows'], 'size_bytes' ) ), implode( '; ', $where ) ), $assoc_args );
			$answer = $service->delete( array_keys( $chosen['rows'] ), get_current_user_id() );
		} catch ( RuntimeException $error ) {
			WP_CLI::error( $error->getMessage() );
			return;
		}
		foreach ( $answer['refused'] as $refused ) {
			WP_CLI::warning( "{$refused['files']} left alone. {$refused['reason']}" );
		}
		if ( $answer['accepted'] > 0 ) {
			$this->deletions( array(), array() );
		}
	}

	/**
	 * Move stored files to another place.
	 *
	 * ## OPTIONS
	 *
	 * [<id>...]
	 * : Ids from the list of stored files.
	 *
	 * [--place=<place>]
	 * : Every file of one place instead: server_public, server_private, google_drive or bucket.
	 *
	 * --to=<destination>
	 * : server, google_drive or bucket.
	 *
	 * ## EXAMPLES
	 *
	 *     wp free-library files move 12 13 --to=bucket
	 *     wp free-library files move --place=google_drive --to=server
	 *
	 * @param array<int,string>   $args       File ids.
	 * @param array<string,mixed> $assoc_args Named arguments.
	 * @return void
	 */
	public function move( $args, $assoc_args ): void {
		$ids   = self::ids( $args );
		$place = $assoc_args['place'] ?? null;
		$to    = $assoc_args['to'] ?? '';
		$named = null === $place ? (bool) $ids : array() === $args && in_array( $place, Free_Library_Stored_Files::PLACES, true );
		if ( ! $named || ! in_array( $to, array( ...Free_Library_Stored_Files_Moving::TARGETS, 'nextcloud' ), true ) || array() !== array_diff( array_keys( $assoc_args ), array( 'to', 'place' ) ) ) {
			WP_CLI::error( 'Usage: wp free-library files move <id>... --to=<destination>, or --place=<place> in place of the ids.' );
			return;
		}
		try {
			$answer = ( new Free_Library_Stored_Files_Moving() )->request( null === $place ? $ids : Free_Library_Stored_Files_Moving::in_place( (string) $place ), Free_Library_Bucket_Storage::meant( (string) $to ), get_current_user_id() );
		} catch ( RuntimeException $error ) {
			WP_CLI::error( $error->getMessage() );
			return;
		}
		foreach ( $answer['refused'] as $refused ) {
			WP_CLI::warning( "{$refused['files']} left where they are. {$refused['reason']}" );
		}
		if ( $answer['accepted'] > 0 ) {
			$this->moves( array(), array() );
		}
	}

	/**
	 * Carry out the moves that were asked for, until finished, or stop them.
	 *
	 * ## OPTIONS
	 *
	 * [--stop]
	 * : Let go of what waits.
	 *
	 * ## EXAMPLES
	 *
	 *     wp free-library files moves
	 *
	 * @param array<int,string>   $args       Positional arguments, which must be empty.
	 * @param array<string,mixed> $assoc_args Named arguments.
	 * @return void
	 */
	public function moves( $args, $assoc_args ): void {
		if ( array() !== $args || array() !== array_diff( array_keys( $assoc_args ), array( 'stop' ) ) ) {
			WP_CLI::error( 'Usage: wp free-library files moves [--stop].' );
			return;
		}
		$moving = new Free_Library_Stored_Files_Moving();
		try {
			if ( isset( $assoc_args['stop'] ) ) {
				$moving->stop();
				WP_CLI::success( 'Nothing waits to be moved.' );
				return;
			}
			$waited = 0;
			while ( $waited <= self::WAITS ) {
				$outcome = $moving->pass();
				if ( 'busy' === $outcome ) {
					++$waited;
					sleep( self::WAIT );
				} elseif ( 'more' !== $outcome ) {
					break;
				}
			}
			$progress = Free_Library_Stored_Files_Moving::progress();
		} catch ( RuntimeException $error ) {
			WP_CLI::error( $error->getMessage() );
			return;
		}
		foreach ( $progress['kept'] as $kept ) {
			WP_CLI::warning( "{$kept['files']} left where they are. {$kept['reason']}" );
		}
		if ( $progress['files'] > 0 ) {
			WP_CLI::error( "The moving did not finish: {$progress['files']} files wait. A look or another pass may be running; see the error log." );
			return;
		}
		WP_CLI::success( "{$progress['moved']} files moved. The old ones are listed as not used." );
	}

	/**
	 * Set unused Google Drive files aside, or bring them back.
	 *
	 * ## OPTIONS
	 *
	 * <id>...
	 * : Ids from the list of stored files.
	 *
	 * [--back]
	 * : Bring them back.
	 *
	 * @param array<int,string>   $args       File ids.
	 * @param array<string,mixed> $assoc_args Named arguments.
	 * @return void
	 */
	public function aside( $args, $assoc_args ): void {
		$ids = self::ids( $args );
		if ( ! $ids || array() !== array_diff( array_keys( $assoc_args ), array( 'back' ) ) ) {
			WP_CLI::error( 'Usage: wp free-library files aside <id>... [--back].' );
			return;
		}
		try {
			$changed = ( new Free_Library_Stored_Files() )->set_aside( $ids, ! isset( $assoc_args['back'] ) );
		} catch ( RuntimeException $error ) {
			WP_CLI::error( $error->getMessage() );
			return;
		}
		WP_CLI::success( 1 === $changed ? '1 file changed.' : "{$changed} files changed." );
	}

	/**
	 * Carry out the deletions that were asked for, until finished.
	 *
	 * ## EXAMPLES
	 *
	 *     wp free-library files deletions
	 *
	 * @param array<int,string>   $args       Positional arguments, which must be empty.
	 * @param array<string,mixed> $assoc_args Named arguments, which must be empty.
	 * @return void
	 */
	public function deletions( $args, $assoc_args ): void {
		if ( array() !== $args || array() !== $assoc_args ) {
			WP_CLI::error( 'Usage: wp free-library files deletions.' );
			return;
		}
		$deletion = new Free_Library_Stored_Files_Deletion();
		for ( $waited = 0; $waited < self::WAITS; ) {
			$outcome = $deletion->pass();
			if ( 'done' === $outcome ) {
				try {
					$progress = Free_Library_Stored_Files_Deletion::progress();
				} catch ( RuntimeException $error ) {
					WP_CLI::error( $error->getMessage() );
					return;
				}
				foreach ( $progress['kept'] as $kept ) {
					WP_CLI::warning( "{$kept['files']} kept. {$kept['reason']}" );
				}
				WP_CLI::success( "Nothing waits. Deleted in the last run: {$progress['deleted']}." );
				return;
			}
			if ( 'busy' === $outcome ) {
				++$waited;
				sleep( self::WAIT );
			} elseif ( 'more' !== $outcome ) {
				break;
			}
		}
		WP_CLI::error( 'The deletions did not finish. A look or another pass may be running, or a storage could not be used; see the error log.' );
	}

	/**
	 * Positive whole numbers, or nothing when one is not.
	 *
	 * @param array<int,string> $args Positional arguments.
	 * @return list<int>
	 */
	private static function ids( array $args ): array {
		$ids = array();
		foreach ( $args as $arg ) {
			if ( 1 !== preg_match( '/^[1-9][0-9]{0,8}$/D', (string) $arg ) ) {
				return array();
			}
			$ids[] = (int) $arg;
		}
		return $ids;
	}
}
