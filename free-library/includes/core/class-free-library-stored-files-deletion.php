<?php
/**
 * Delete for good the files that a person asked for (ADR-0199).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Nothing here chooses a file: it only carries out what a person asked for, in
 * short passes that can end anywhere. A record says what is happening to its
 * file: `going` (asked for), `leaving` (nothing uses it, and it is being
 * removed), `gone`. The database is searched first. Then, for each file, the
 * record and every row of the catalogue that names it are locked and read, so
 * that a save under way is waited for.
 *
 * A run takes the files that wait when it begins and marks them `frozen`, as
 * only those have been searched for from the first table on. A file that is
 * asked for again meanwhile loses the mark and waits for the next run.
 *
 * Not final, so that a rehearsal on a real database can hold the two moments of
 * that step.
 *
 * @phpstan-consistent-constructor
 */
class Free_Library_Stored_Files_Deletion {
	const OPTION = 'free_library_stored_files_deletion';
	const HOOK   = 'free_library_stored_files_deletion';
	// Seconds of one cron pass, and files of one run.
	const SECONDS = 20;
	const AT_ONCE = 500;
	// Seconds before a pass that failed, or waits, is tried again.
	const RETRY = 300;
	const WAIT  = 60;
	// How long a file whose removal was interrupted waits for its storage to answer.
	const STUCK = DAY_IN_SECONDS;
	// A letter, a digit, a hyphen or an underscore written as in an address, in HTML or in JSON.
	const ESCAPED = '%(2[Dd]|3[0-9]|[46][1-9A-Fa-f]|[57][0-9AFaf])|&#|u00[2-7]';

	/**
	 * Local storage.
	 *
	 * @var Free_Library_Local_Storage
	 */
	private $local;

	/**
	 * Drive client, composed on first use.
	 *
	 * @var Free_Library_Google_Drive_API|null
	 */
	private $drive;

	/**
	 * Bucket storage, composed on first use.
	 *
	 * @var Free_Library_Bucket_Storage|null
	 */
	private $bucket;

	/**
	 * State of the run being advanced.
	 *
	 * @var array<string,mixed>
	 */
	private $state = array();

	/**
	 * Compose the storages.
	 *
	 * @param Free_Library_Google_Drive_API|null $drive  Drive client; only its file details and `bin_file` are used.
	 * @param Free_Library_Bucket_Storage|null   $bucket Bucket storage.
	 */
	public function __construct( ?object $drive = null, ?object $bucket = null ) {
		$this->local  = new Free_Library_Local_Storage( false );
		$this->drive  = $drive;
		$this->bucket = $bucket;
	}

	/**
	 * Listen for the cron event, and take up daily what lost its event.
	 */
	public static function register_hooks(): void {
		add_action( 'free_library_stored_files_deletion', array( self::class, 'cron' ) );
		add_action( 'free_library_daily_gc', array( self::class, 'daily' ), 10, 0 );
	}

	/** One cron pass. */
	public static function cron(): void {
		( new static() )->pass();
	}

	/** Ask for a pass when files still wait for one. Nothing is chosen here. */
	public static function daily(): void {
		try {
			if ( self::waiting() > 0 ) {
				self::schedule( time() );
			}
		} catch ( Throwable $error ) {
			error_log( 'Free Library: the deletion of stored files could not be taken up.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Operational failure with no content.
		}
	}

	/**
	 * The stored state of the latest run.
	 *
	 * @return array<string,mixed>|null Null before the first one.
	 */
	public static function state(): ?array {
		wp_cache_delete( self::OPTION, 'options' );
		$state = get_option( self::OPTION );
		return is_array( $state ) && isset( $state['phase'], $state['ids'] ) ? $state : null;
	}

	/** Whether a run is under way; no look runs meanwhile. */
	public static function running(): bool {
		$state = self::state();
		return null !== $state && 'done' !== $state['phase'];
	}

	/** How many files are still to be dealt with. */
	public static function waiting(): int {
		return (int) Free_Library_Stored_Files_Table::rows( "SELECT COUNT(*) AS files FROM %i WHERE state IN ('going', 'leaving')", Free_Library_Stored_Files_Table::name( 'stored_files' ) )[0]['files'];
	}

	/**
	 * The numbers for the screen.
	 *
	 * @return array{state:string,files:int,deleted:int,kept:list<array{reason:string,files:int}>}
	 * @throws RuntimeException When the database could not be read.
	 */
	public static function progress(): array {
		$waiting = self::waiting();
		$state   = self::state();
		$running = null !== $state && 'done' !== $state['phase'];
		if ( $running ) {
			$tally = self::tally( $state['ids'] );
		} elseif ( $waiting > 0 || null === $state ) {
			$tally = array(
				'deleted' => 0,
				'kept'    => array(),
			);
		} else {
			$tally = $state;
		}
		$kept = array();
		foreach ( $tally['kept'] as $code => $files ) {
			list( $reason, $table ) = array_pad( explode( ':', (string) $code, 2 ), 2, '' );
			$sentence               = self::sentence( $reason, $table );
			$kept[ $sentence ]      = array(
				'reason' => $sentence,
				'files'  => (int) $files,
			);
		}
		if ( $running ) {
			$doing = 'search' === $state['phase'] ? 'searching' : 'deleting';
		} else {
			// Asked for and not begun: a look may be in the way.
			$doing = $waiting > 0 ? 'searching' : 'idle';
		}
		return array(
			'state'   => $doing,
			'files'   => $waiting,
			'deleted' => (int) $tally['deleted'],
			'kept'    => array_values( $kept ),
		);
	}

	/**
	 * A sentence for why a file that was asked for stayed.
	 *
	 * @param string $reason Reason code.
	 * @param string $table  Table that names it.
	 */
	public static function sentence( string $reason, string $table = '' ): string {
		if ( 'named_elsewhere' === $reason ) {
			/* translators: %s: name of a database table. */
			return sprintf( __( 'Something else names it, in the database table %s.', 'free-library' ), $table );
		}
		if ( 'search_failed' === $reason && '' !== $table ) {
			/* translators: %s: name of a database table. */
			return sprintf( __( 'The database table %s could not be read, so nothing was deleted.', 'free-library' ), $table );
		}
		$reasons = array(
			'in_use'             => __( 'Something uses it.', 'free-library' ),
			'maybe_moved'        => Free_Library_Stored_File_Eligibility::sentence( 'maybe_moved' ),
			'search_failed'      => __( 'The database could not be searched in full, so nothing was deleted.', 'free-library' ),
			'unsearchable'       => __( 'Its name cannot be searched for.', 'free-library' ),
			'changed'            => __( 'The file on the server is not the one that was recorded.', 'free-library' ),
			'server_refused'     => __( 'The server did not let it be deleted.', 'free-library' ),
			'drive_failed'       => __( 'Google Drive could not move it to its bin.', 'free-library' ),
			'shared_folder'      => __( 'The sites of this network share the private folder, so nothing in it is deleted here.', 'free-library' ),
			'shared_bucket'      => Free_Library_Bucket_Storage::explain( 'shared_bucket' ),
			'bucket_unavailable' => Free_Library_Bucket_Storage::explain( 'bucket_unavailable' ),
			'bucket_changed'     => Free_Library_Bucket_Storage::explain( 'bucket_changed' ),
			'not_ours'           => __( 'Nothing records that the Library made this file in Google Drive, so it is never deleted there.', 'free-library' ),
		);
		return $reasons[ $reason ] ?? $reason;
	}

	/**
	 * Ask for a cron run, unless one is due no later.
	 *
	 * @param int $at When.
	 */
	public static function schedule( int $at ): void {
		$next = wp_next_scheduled( self::HOOK );
		if ( false !== $next ) {
			if ( $next <= $at ) {
				return;
			}
			wp_unschedule_event( $next, self::HOOK );
		}
		wp_schedule_single_event( $at, self::HOOK );
	}

	/**
	 * Carry out what was asked for, for a while.
	 *
	 * @param int $seconds Time to spend; at least one step is taken.
	 * @return string `done` when nothing waits, `more`, `busy` while a look or another pass runs, or `failed`.
	 */
	public function pass( int $seconds = self::SECONDS ): string {
		if ( ! Free_Library_Stored_Files_Look::lock() ) {
			self::schedule( time() + self::WAIT );
			return 'busy';
		}
		try {
			// First of all, in case this process does not live to the end.
			wp_clear_scheduled_hook( self::HOOK );
			self::schedule( time() + self::RETRY );
			$outcome = $this->advance( time() + $seconds );
		} catch ( Throwable $error ) {
			error_log( 'Free Library: the deletion of stored files stopped: ' . get_class( $error ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Operational failure with no content.
			$outcome = 'failed';
		} finally {
			Free_Library_Stored_Files_Look::unlock();
		}
		if ( 'failed' !== $outcome ) {
			wp_clear_scheduled_hook( self::HOOK );
			if ( 'done' === $outcome ) {
				// Something may have been asked for just now.
				self::daily();
			} else {
				self::schedule( time() + ( 'busy' === $outcome ? self::WAIT : 5 ) );
			}
		}
		return $outcome;
	}

	/**
	 * The pass itself, under the lock.
	 *
	 * @param int $until When to end.
	 * @return string `done`, `more`, `busy` or `failed`.
	 */
	private function advance( int $until ): string {
		// A file that was being removed when a pass ended comes first.
		$drive_failed = false;
		$locked       = false;
		foreach ( Free_Library_Stored_Files_Table::rows( 'SELECT * FROM %i WHERE state = %s ORDER BY id', Free_Library_Stored_Files_Table::name( 'stored_files' ), 'leaving' ) as $row ) {
			$outcome = $this->locked( $row, array( $this, 'resume' ) );
			if ( 'unknown' === $outcome && (string) $row['going_at'] > gmdate( 'Y-m-d H:i:s', time() - self::STUCK ) ) {
				// Whether it is still there cannot be told now: its record waits.
				return 'failed';
			}
			if ( 'unknown' === $outcome ) {
				// Its storage may be gone for good. The next look says what is true once it can be read.
				$outcome = array(
					'google_drive' => 'drive_failed',
					'bucket'       => 'bucket_unavailable',
				)[ $row['storage'] ] ?? 'server_refused';
				$this->keep( array( (int) $row['id'] ), 'leaving', $outcome );
			}
			$drive_failed = $drive_failed || 'drive_failed' === $outcome;
			$locked       = $locked || 'locked' === $outcome;
		}

		$state = self::state();
		if ( null === $state || 'done' === $state['phase'] ) {
			$look = Free_Library_Stored_Files_Look::state();
			$ids  = array_map( 'intval', array_column( Free_Library_Stored_Files_Table::rows( "SELECT id FROM %i WHERE state = 'going' AND is_folder = 0 ORDER BY id LIMIT %d", Free_Library_Stored_Files_Table::name( 'stored_files' ), self::AT_ONCE ), 'id' ) );
			if ( ! $ids ) {
				return $locked ? 'busy' : 'done';
			}
			if ( null !== $look && 'done' !== $look['phase'] ) {
				return 'busy';
			}
			$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			Free_Library_Stored_Files_Table::write( "UPDATE %i SET frozen = 1 WHERE id IN ({$marks})", Free_Library_Stored_Files_Table::name( 'stored_files' ), ...$ids );
			$state = array(
				'phase'   => 'search',
				'ids'     => $ids,
				'common'  => self::common( $ids ),
				'tables'  => null,
				'table'   => 0,
				'after'   => null,
				'deleted' => 0,
				'kept'    => array(),
			);
			$this->save( $state );
		}
		$this->state = $state;
		if ( $drive_failed ) {
			$this->abandon( 'drive_failed' );
		}

		if ( 'search' === $this->state['phase'] ) {
			$this->search( $until );
		}
		if ( 'delete' === $this->state['phase'] && ! $this->delete( $until ) ) {
			// What is left waits for somebody else's lock.
			return 'busy';
		}
		if ( 'done' !== $this->state['phase'] ) {
			return 'more';
		}
		return self::waiting() > 0 ? 'more' : 'done';
	}

	/**
	 * Which of these files have a name that another file on the server has too,
	 * such as `cover.jpg`. A mention of it may be one of the other file.
	 *
	 * @param list<int> $ids Files.
	 * @return list<int>
	 */
	private static function common( array $ids ): array {
		$files = Free_Library_Stored_Files_Table::name( 'stored_files' );
		$named = array();
		$count = array();
		$after = 0;
		do {
			$rows = Free_Library_Stored_Files_Table::rows( "SELECT id, file_key FROM %i WHERE storage IN ('server', 'bucket') AND is_folder = 0 AND id > %d ORDER BY id LIMIT 5000", $files, $after );
			foreach ( $rows as $row ) {
				$after          = (int) $row['id'];
				$name           = mb_strtolower( basename( (string) $row['file_key'] ), 'UTF-8' );
				$count[ $name ] = ( $count[ $name ] ?? 0 ) + 1;
				if ( in_array( $after, $ids, true ) ) {
					$named[ $after ] = $name;
				}
			}
		} while ( 5000 === count( $rows ) );
		return array_keys( array_filter( $named, static fn( string $name ): bool => $count[ $name ] > 1 ) );
	}

	/**
	 * Go on searching the database for the names of the files of this run.
	 *
	 * @param int $until When to end.
	 */
	private function search( int $until ): void {
		$words = array();
		foreach ( $this->rows() as $row ) {
			// A Drive file is named by its id, a server file by the last part of its reference.
			$parts  = explode( '/', (string) $row['file_key'] );
			$name   = (string) array_pop( $parts );
			$common = in_array( (int) $row['id'], $this->state['common'], true );
			$wanted = Free_Library_Stored_File_Search::wanted( (int) $row['id'], $name, $common ? (string) end( $parts ) : '' );
			if ( ! $wanted ) {
				$this->keep( array( (int) $row['id'] ), 'going', 'unsearchable' );
			}
			foreach ( $wanted as $word => $file ) {
				$words[ $word ][] = $file;
			}
		}
		$table = '';
		try {
			if ( null === $this->state['tables'] ) {
				$this->state['tables'] = Free_Library_Stored_File_Search::tables();
				$this->save( $this->state );
			}
			while ( $words && $this->state['table'] < count( $this->state['tables'] ) ) {
				$table = (string) $this->state['tables'][ $this->state['table'] ];
				$read  = Free_Library_Stored_File_Search::chunk( $table, $this->state['after'], $words );
				if ( $read['found'] ) {
					$this->keep( $read['found'], 'going', 'named_elsewhere', $table );
					foreach ( $words as $word => $files ) {
						$words[ $word ] = array_values( array_filter( $files, static fn( array $file ): bool => ! in_array( $file['id'], $read['found'], true ) ) );
					}
					$words = array_filter( $words );
				}
				$this->state['after'] = $read['after'];
				if ( null === $read['after'] ) {
					++$this->state['table'];
				}
				$this->save( $this->state );
				if ( time() >= $until && $words && $this->state['table'] < count( $this->state['tables'] ) ) {
					return;
				}
			}
		} catch ( RuntimeException $error ) {
			// Not read in full is not searched: nothing goes.
			$this->abandon( 'search_failed', $table );
			return;
		}
		$this->state['phase'] = 'delete';
		$this->save( $this->state );
	}

	/**
	 * Remove the files the search did not find.
	 *
	 * @param int $until When to end.
	 * @return bool False when all that is left is locked by somebody else.
	 */
	private function delete( int $until ): bool {
		$taken  = 0;
		$locked = 0;
		foreach ( $this->rows() as $row ) {
			if ( $taken > 0 && time() >= $until ) {
				return true;
			}
			$outcome = $this->locked( $row, array( $this, 'remove' ) );
			if ( 'locked' === $outcome ) {
				++$locked;
				continue;
			}
			++$taken;
			if ( 'drive_failed' === $outcome ) {
				// Drive that fails once is likely to go on failing.
				$this->abandon( 'drive_failed' );
				return true;
			}
		}
		if ( $locked > 0 ) {
			return $taken > 0;
		}
		$this->finish();
		return true;
	}

	/**
	 * Hold what adoption holds while it takes a Drive file on, or leave the file
	 * for later. Adoption asks Drive about its bin once it has the lock, so
	 * whoever comes second is refused.
	 *
	 * @param array<string,mixed> $row  Row.
	 * @param callable            $work What to do with it.
	 * @return string What the work answered, or `locked`.
	 */
	private function locked( array $row, callable $work ): string {
		global $wpdb;
		if ( 'google_drive' !== $row['storage'] ) {
			return $work( $row );
		}
		if ( ! class_exists( 'Free_Library_GDrive_Adoption_Service' ) ) {
			require_once dirname( __DIR__ ) . '/services/class-free-library-gdrive-adoption-service.php';
		}
		$name = Free_Library_GDrive_Adoption_Service::lock_name( (string) $row['file_key'] );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock is never cached.
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $name, 0 ) ) ) {
			return 'locked';
		}
		try {
			return $work( $row );
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock is never cached.
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
		}
	}

	/**
	 * Remove one file that the search did not find.
	 *
	 * @param array<string,mixed> $row Row in state `going`.
	 * @return string `gone`, `kept` or `drive_failed`.
	 */
	private function remove( array $row ): string {
		if ( ! $this->claim( $row, 'going' ) ) {
			return 'kept';
		}
		return $this->discard( $row );
	}

	/**
	 * Take up a removal that was interrupted. Since then the name may have been
	 * taken by a new file, or the old one taken into use, so both are asked
	 * again.
	 *
	 * @param array<string,mixed> $row Row in state `leaving`.
	 * @return string `gone`, `kept`, `drive_failed` or `unknown`.
	 */
	private function resume( array $row ): string {
		$there = $this->there( $row );
		if ( 'unknown' === $there ) {
			return $there;
		}
		if ( 'absent' === $there ) {
			$this->gone( (int) $row['id'] );
			return 'gone';
		}
		return $this->claim( $row, 'leaving' ) ? $this->discard( $row ) : 'kept';
	}

	/**
	 * In one transaction, make sure that nothing uses the file, and say that it
	 * is leaving. The reads lock: they wait for a save that is under way and see
	 * what it wrote, and hold off others until the answer is stored.
	 *
	 * @param array<string,mixed> $row  Row.
	 * @param string              $from State it is in.
	 * @return bool Whether it may go now.
	 */
	private function claim( array $row, string $from ): bool {
		$columns = array();
		foreach ( array_keys( Free_Library_Stored_File_Uses::TABLES ) as $table ) {
			$columns[ $table ] = Free_Library_Stored_File_Search::columns( Free_Library_Stored_Files_Table::name( $table ) )['text'];
		}
		$claimed = false;
		$this->before_reading( $row );
		Free_Library_Stored_Files_Table::together(
			function () use ( $row, $from, $columns, &$claimed ): void {
				$files = Free_Library_Stored_Files_Table::name( 'stored_files' );
				$now   = Free_Library_Stored_Files_Table::rows( 'SELECT * FROM %i WHERE id = %d AND state = %s FOR UPDATE', $files, (int) $row['id'], $from );
				if ( ! $now ) {
					return;
				}
				// Asked for anew since the search: it has not been searched for.
				if ( 'going' === $from && ! $now[0]['frozen'] ) {
					return;
				}
				if ( is_multisite() && ( 'bucket' === $now[0]['storage'] || ( 'server' === $now[0]['storage'] && Free_Library_Local_Storage::is_protected_reference( (string) $now[0]['file_key'] ) ) ) ) {
					$this->keep( array( (int) $row['id'] ), $from, 'bucket' === $now[0]['storage'] ? 'shared_bucket' : 'shared_folder' );
					return;
				}
				// Asked again of the record itself, whoever set the state.
				if ( ! in_array( $now[0]['storage'], array( 'server', 'bucket' ), true ) && ( 'google_drive' !== $now[0]['storage'] || 'library' !== $now[0]['origin'] ) ) {
					$this->keep( array( (int) $row['id'] ), $from, 'not_ours' );
					return;
				}
				if ( array() !== Free_Library_Stored_File_Eligibility::missed( $now ) ) {
					$this->keep( array( (int) $row['id'] ), $from, 'maybe_moved' );
					return;
				}
				$used = $this->used( $now[0], $columns );
				$this->after_reading( $now[0] );
				if ( $used ) {
					$this->keep( array( (int) $row['id'] ), $from, 'in_use' );
					return;
				}
				Free_Library_Stored_Files_Table::write( "UPDATE %i SET state = 'leaving' WHERE id = %d", $files, (int) $row['id'] );
				$claimed = true;
			}
		);
		return $claimed;
	}

	/**
	 * Called before the transaction that claims a file. For rehearsals.
	 *
	 * @param array<string,mixed> $row Row.
	 */
	protected function before_reading( array $row ): void {
		unset( $row );
	}

	/**
	 * Called in that transaction, with the catalogue read and locked. For rehearsals.
	 *
	 * @param array<string,mixed> $row Row.
	 */
	protected function after_reading( array $row ): void {
		unset( $row );
	}

	/**
	 * Whether the catalogue uses the file. Its rows are narrowed by the plain
	 * parts of the name, which hardly anything escapes, and then read as the
	 * look reads them. An address in which plain characters are escaped all the
	 * same is read, too.
	 *
	 * @param array<string,mixed>         $file    Stored file row.
	 * @param array<string,list<string>>  $columns Text columns by table.
	 */
	private function used( array $file, array $columns ): bool {
		global $wpdb;
		$key   = (string) $file['file_key'];
		$parts = explode( '/', $key );
		$runs  = preg_split( '/[^A-Za-z0-9_-]+/', (string) end( $parts ), -1, PREG_SPLIT_NO_EMPTY );
		// On the server and in the bucket a file has a name; in Drive it has an id.
		$named = 'google_drive' !== $file['storage'];
		$runs  = $named && is_array( $runs ) && $runs ? $runs : ( $named ? array() : array( $key ) );

		$references = new Free_Library_Stored_File_References();
		foreach ( $columns as $table => $text ) {
			$either = array();
			$args   = array( Free_Library_Stored_Files_Table::name( $table ) );
			foreach ( $text as $column ) {
				$all = array();
				foreach ( $runs as $run ) {
					$all[] = '%i LIKE %s';
					array_push( $args, $column, '%' . $wpdb->esc_like( $run ) . '%' );
				}
				$either[] = $all ? '(' . implode( ' AND ', $all ) . ')' : '1 = 1';
				if ( $all && 'google_drive' !== $file['storage'] ) {
					$either[] = '(%i LIKE %s AND %i REGEXP %s)';
					array_push( $args, $column, 'bucket' === $file['storage'] ? '%bucket%' : '%free-library%', $column, self::ESCAPED );
				}
			}
			if ( ! $either ) {
				continue;
			}
			foreach ( Free_Library_Stored_Files_Table::rows( 'SELECT * FROM %i WHERE ' . implode( ' OR ', $either ) . ' LOCK IN SHARE MODE', ...$args ) as $row ) {
				foreach ( $references->of_row( $table, $row ) as $found ) {
					if ( $found['storage'] !== $file['storage'] || 0 !== strcasecmp( $found['key'], $key ) || 'original' === $found['role'] ) {
						continue;
					}
					if ( 'item_versions' !== $table || 'pending_delete' !== $row['readiness_status'] ) {
						return true;
					}
				}
			}
		}
		return false;
	}

	/**
	 * Remove a claimed file from its storage, and record what came of it.
	 *
	 * @param array<string,mixed> $row Row in state `leaving`.
	 * @return string `gone`, `kept` or `drive_failed`.
	 */
	private function discard( array $row ): string {
		if ( 'google_drive' === $row['storage'] ) {
			// Into Drive's bin, which keeps it for thirty days; never past it. When only the answer was lost, it is there.
			$reason = is_wp_error( $this->drive()->bin_file( (string) $row['file_key'] ) ) && 'absent' !== $this->there( $row ) ? 'drive_failed' : '';
		} elseif ( 'bucket' === $row['storage'] ) {
			$reason = $this->delete_bucket_file( $row );
		} else {
			$reason = $this->delete_server_file( $row );
		}
		if ( '' === $reason ) {
			$this->gone( (int) $row['id'] );
			return 'gone';
		}
		$this->keep( array( (int) $row['id'] ), 'leaving', $reason );
		return 'drive_failed' === $reason ? $reason : 'kept';
	}

	/**
	 * Delete a server file, when it is still the one that was recorded.
	 *
	 * @param array<string,mixed> $row Row.
	 * @return string Why not, or nothing when it is deleted.
	 */
	private function delete_server_file( array $row ): string {
		list( $path, $found ) = $this->server_file( (string) $row['file_key'] );
		if ( 'unknown' === $found ) {
			return 'server_refused';
		}
		if ( 'file' !== $found || null === $row['size_bytes'] || (int) filesize( $path ) !== (int) $row['size_bytes']
			|| ( null !== $row['modified_at'] && gmdate( 'Y-m-d H:i:s', (int) filemtime( $path ) ) !== $row['modified_at'] ) ) {
			return 'changed';
		}
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- The answer is needed, and it is recorded.
		return @unlink( $path ) ? '' : 'server_refused';
	}

	/**
	 * Delete a file in the bucket, when it is still the one that was recorded.
	 * One that is not there is gone; one that cannot be asked about stays.
	 *
	 * @param array<string,mixed> $row Row.
	 * @return string Why not, or nothing when it is deleted.
	 */
	private function delete_bucket_file( array $row ): string {
		$key   = (string) $row['file_key'];
		$found = $this->bucket()->stat( $key );
		if ( 'ok' !== $found['state'] ) {
			return 'bucket_not_found' === $found['code'] ? '' : 'bucket_unavailable';
		}
		// Listings and single questions may round the time of change differently. A file that has none cannot be told from another one.
		if ( null === $row['size_bytes'] || $found['size'] !== (int) $row['size_bytes'] || null === $row['modified_at'] || null === $found['modified_at']
			|| abs( strtotime( $found['modified_at'] . ' UTC' ) - strtotime( $row['modified_at'] . ' UTC' ) ) > 1 ) {
			return 'bucket_changed';
		}
		return 'ok' === $this->bucket()->delete( $key )['state'] ? '' : 'bucket_unavailable';
	}

	/** The bucket storage. */
	private function bucket(): Free_Library_Bucket_Storage {
		$this->bucket ??= new Free_Library_Bucket_Storage();
		return $this->bucket;
	}

	/**
	 * Where a server reference leads, without following any link.
	 *
	 * @param string $key Reference.
	 * @return array{0:string,1:string} Path, and `file`, `absent`, `other` or `unknown` when it cannot be told.
	 */
	private function server_file( string $key ): array {
		$private = Free_Library_Local_Storage::is_protected_reference( $key );
		$prefix  = $private ? Free_Library_Local_Storage::PROTECTED_SCHEME : 'free-library/';
		$parts   = explode( '/', substr( $key, strlen( $prefix ) ) );
		if ( 0 !== strpos( $key, $prefix ) || array_intersect( $parts, array( '', '.', '..' ) ) || false !== strpos( $key, '\\' ) || false !== strpos( $key, "\0" ) ) {
			return array( '', 'other' );
		}
		if ( $private ) {
			$status = $this->local->protected_root_status();
			$root   = $status['ready'] ? $status['path'] : '';
		} else {
			$root = trailingslashit( (string) wp_upload_dir( null, false )['basedir'] ) . 'free-library';
		}
		clearstatcache();
		$real = '' !== $root && is_dir( $root ) ? realpath( $root ) : false;
		if ( false === $real ) {
			return array( '', 'unknown' );
		}
		$path = $real;
		foreach ( $parts as $index => $part ) {
			if ( ! is_readable( $path ) || ! is_executable( $path ) ) {
				return array( '', 'unknown' );
			}
			$path .= '/' . $part;
			if ( is_link( $path ) ) {
				return array( $path, 'other' );
			}
			if ( ! file_exists( $path ) ) {
				return array( $path, 'absent' );
			}
			if ( count( $parts ) - 1 === $index ) {
				return array( $path, is_file( $path ) ? 'file' : 'other' );
			}
			if ( ! is_dir( $path ) ) {
				return array( $path, 'other' );
			}
		}
		return array( '', 'other' );
	}

	/**
	 * Whether the file of an interrupted removal is still there.
	 *
	 * @param array<string,mixed> $row Row.
	 * @return string `there`, `absent` or `unknown`.
	 */
	private function there( array $row ): string {
		if ( 'bucket' === $row['storage'] ) {
			$found = $this->bucket()->stat( (string) $row['file_key'] );
			if ( 'ok' === $found['state'] ) {
				return 'there';
			}
			return 'bucket_not_found' === $found['code'] ? 'absent' : 'unknown';
		}
		if ( 'google_drive' !== $row['storage'] ) {
			$found = $this->server_file( (string) $row['file_key'] )[1];
			return 'absent' === $found || 'unknown' === $found ? $found : 'there';
		}
		$not_found = false;
		$file      = $this->drive()->get_file_details( (string) $row['file_key'], 'id,trashed', $not_found );
		if ( is_wp_error( $file ) ) {
			return true === $not_found ? 'absent' : 'unknown';
		}
		return $file->getTrashed() ? 'absent' : 'there';
	}

	/**
	 * The Drive client.
	 *
	 * @return Free_Library_Google_Drive_API
	 */
	private function drive(): object {
		$this->drive ??= Free_Library_Google_Drive_API::instance();
		return $this->drive;
	}

	/**
	 * Record a file as deleted.
	 *
	 * @param int $id Row.
	 */
	private function gone( int $id ): void {
		Free_Library_Stored_Files_Table::write( "UPDATE %i SET state = 'gone', standing = 'deleted', gone_at = %s, reason = '', reason_table = '' WHERE id = %d", Free_Library_Stored_Files_Table::name( 'stored_files' ), gmdate( 'Y-m-d H:i:s' ), $id );
	}

	/**
	 * Take files out of the deletion, saying why.
	 *
	 * @param list<int> $ids    Rows.
	 * @param string    $from   State they are in.
	 * @param string    $reason Reason code.
	 * @param string    $table  Table that names them.
	 */
	private function keep( array $ids, string $from, string $reason, string $table = '' ): void {
		$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		Free_Library_Stored_Files_Table::write( "UPDATE %i SET state = 'present', reason = %s, reason_table = %s WHERE state = %s AND id IN ({$marks})", Free_Library_Stored_Files_Table::name( 'stored_files' ), $reason, mb_substr( $table, 0, 64 ), $from, ...$ids );
	}

	/**
	 * The files of this run that still wait.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function rows(): array {
		$ids   = $this->state['ids'];
		$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		return Free_Library_Stored_Files_Table::rows( "SELECT * FROM %i WHERE state = 'going' AND frozen = 1 AND id IN ({$marks}) ORDER BY id", Free_Library_Stored_Files_Table::name( 'stored_files' ), ...$ids );
	}

	/**
	 * End a run that cannot go on: its files that wait stay. One asked for since
	 * it began is left to the next run.
	 *
	 * @param string $reason Reason code.
	 * @param string $table  Table it is about.
	 */
	private function abandon( string $reason, string $table = '' ): void {
		$ids = array_map( 'intval', array_column( $this->rows(), 'id' ) );
		if ( $ids ) {
			$this->keep( $ids, 'going', $reason, $table );
		}
		$this->finish();
	}

	/** End the run, noting what became of its files. */
	private function finish(): void {
		$this->state = array_merge(
			$this->state,
			self::tally( $this->state['ids'] ),
			array(
				'phase'  => 'done',
				'common' => array(),
				'tables' => null,
				'after'  => null,
			)
		);
		$this->save( $this->state );
		if ( $this->state['deleted'] > 0 ) {
			self::hand_on();
		}
	}

	/** Versions that were removed before their files wait for the files to be gone, and are looked at again now. */
	private static function hand_on(): void {
		if ( ! wp_next_scheduled( 'free_library_finalize_media_deletions' )
			&& Free_Library_Stored_Files_Table::rows( "SELECT id FROM %i WHERE item_id = 0 AND readiness_status = 'pending_delete' LIMIT 1", Free_Library_Stored_Files_Table::name( 'item_versions' ) ) ) {
			wp_schedule_single_event( time(), 'free_library_finalize_media_deletions' );
		}
	}

	/**
	 * What the records say of the files of a run, so that a pass that was cut
	 * short loses no count.
	 *
	 * @param list<int> $ids Files of the run.
	 * @return array{deleted:int,kept:array<string,int>} Kept by reason code, with the table after a colon.
	 */
	private static function tally( array $ids ): array {
		$tally = array(
			'deleted' => 0,
			'kept'    => array(),
		);
		$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		foreach ( Free_Library_Stored_Files_Table::rows( "SELECT state, reason, reason_table, COUNT(*) AS files FROM %i WHERE id IN ({$marks}) GROUP BY state, reason, reason_table", Free_Library_Stored_Files_Table::name( 'stored_files' ), ...$ids ) as $row ) {
			if ( 'gone' === $row['state'] ) {
				$tally['deleted'] += (int) $row['files'];
			} elseif ( '' !== $row['reason'] && 'going' !== $row['state'] && 'leaving' !== $row['state'] ) {
				$code                   = $row['reason'] . ( '' === $row['reason_table'] ? '' : ':' . $row['reason_table'] );
				$tally['kept'][ $code ] = ( $tally['kept'][ $code ] ?? 0 ) + (int) $row['files'];
			}
		}
		return $tally;
	}

	/**
	 * Store the state.
	 *
	 * @param array<string,mixed> $state State.
	 * @throws RuntimeException When it was not stored.
	 */
	private function save( array $state ): void {
		// What was there already is refused too, and is as good as stored.
		if ( ! update_option( self::OPTION, $state, false ) && self::state() !== $state ) {
			throw new RuntimeException( 'The state of the deletion could not be stored.' );
		}
	}
}
