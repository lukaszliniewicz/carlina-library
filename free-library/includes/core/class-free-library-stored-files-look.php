<?php
/**
 * The look for stored files (ADR-0197): walk the storages, read the catalogue,
 * then say what is used, not used, missing or in the trash.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A look runs in short passes, each of small steps, so that it can end anywhere
 * and be taken up again. Nothing here changes a stored file.
 */
final class Free_Library_Stored_Files_Look {
	const OPTION = 'free_library_stored_files_look';
	const HOOK   = 'free_library_stored_files_look';
	// Seconds of one cron pass, and Drive files asked for one by one in it.
	const SECONDS   = 20;
	const QUESTIONS = 100;
	// Server folders listed in one step, Drive folders in one query, files checked in one step.
	const SERVER_FOLDERS = 20;
	const FOLDERS        = 40;
	const CHECKED        = 100;
	// Seconds before a pass that failed is tried again.
	const RETRY = 300;
	// Folders the Library clears itself.
	const WORKING = array( 'temp', 'reading-app-covers', 'imports', 'source-covers', 'copying', 'moving', 'sent-files', 'uploaded-folders', 'speech-models' );
	// Roles that are a use; `trash` has a standing of its own.
	const LIVE         = array( 'file', 'cover', 'photo', 'subtitle_archive', 'course', 'earlier_cover', 'other' );
	const GUARDS       = array( 'index.php', 'index.html', 'web.config' );
	// Clean-up reasons under which only files that the Library had just made were queued.
	const MADE         = array( 'auxiliary_cover_upload', 'subtitle_archive_canonical', 'subtitle_archive_original' );
	// Days a deleted file stays in the list.
	const DELETED_DAYS = 90;
	const DRIVE_FOLDER = 'application/vnd.google-apps.folder';
	const SERVER_KEYS  = array( 'free-library/', 'protected-local://' );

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
	 * State of the look being advanced.
	 *
	 * @var array<string,mixed>
	 */
	private $state = array();

	/**
	 * Drive files asked for in this pass.
	 *
	 * @var int
	 */
	private $questions = 0;

	/**
	 * When this pass should end.
	 *
	 * @var int
	 */
	private $until = 0;

	/**
	 * Compose the storages.
	 *
	 * @param Free_Library_Google_Drive_API|null $drive  Drive client; only its listing, file details and authorisation are used.
	 * @param Free_Library_Bucket_Storage|null   $bucket Bucket storage.
	 */
	public function __construct( ?object $drive = null, ?object $bucket = null ) {
		$this->local  = new Free_Library_Local_Storage( false );
		$this->drive  = $drive;
		$this->bucket = $bucket;
	}

	/**
	 * Listen for the cron event and the daily cleanup.
	 */
	public static function register_hooks(): void {
		add_action( 'free_library_stored_files_look', array( self::class, 'cron' ) );
		add_action( 'free_library_daily_gc', array( self::class, 'daily' ), 10, 0 );
	}

	/** One cron pass. */
	public static function cron(): void {
		( new self() )->pass();
	}

	/** Start the day's look, or take up one that stopped. */
	public static function daily(): void {
		try {
			( new self() )->request();
		} catch ( RuntimeException $error ) {
			// The rest of the daily cleanup goes on.
			error_log( 'Free Library: the look for stored files could not be started.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Operational failure with no content.
		}
	}

	/**
	 * The stored state of the latest look.
	 *
	 * @return array<string,mixed>|null Null before the first one.
	 */
	public static function state(): ?array {
		$state = get_option( self::OPTION );
		return is_array( $state ) && isset( $state['look'], $state['phase'] ) ? $state : null;
	}

	/**
	 * Start a look unless one is under way, and ask for a cron run.
	 *
	 * @return bool False while another pass runs, which may be ending the look before.
	 * @throws RuntimeException When the new look could not be stored.
	 */
	public function request(): bool {
		$free = self::lock();
		if ( $free ) {
			try {
				$last = $this->fresh_state();
				if ( null === $last || 'done' === $last['phase'] ) {
					$this->save(
						array(
							'look'        => 1 + (int) ( $last['look'] ?? 0 ),
							'phase'       => 'server',
							'cursor'      => array(),
							'started_at'  => gmdate( 'Y-m-d H:i:s' ),
							'finished_at' => $last['finished_at'] ?? null,
							'files'       => 0,
							'problems'    => array(),
							'drive'       => 'not_read',
							'bucket'      => 'not_read',
						)
					);
				}
			} finally {
				self::unlock();
			}
		}
		self::schedule( time() );
		return $free;
	}

	/**
	 * Advance the look for a while.
	 *
	 * @param int $seconds Time to spend; at least one step is taken.
	 * @return string `never`, `done`, `more`, `busy` while another pass or a deletion runs, or `failed`.
	 */
	public function pass( int $seconds = self::SECONDS ): string {
		if ( ! self::lock() ) {
			// A deletion may hold it, which does not take this up when it ends.
			self::schedule( time() + Free_Library_Stored_Files_Deletion::WAIT );
			return 'busy';
		}
		$outcome = 'more';
		try {
			$state = $this->fresh_state();
			if ( null === $state ) {
				return 'never';
			}
			if ( 'done' === $state['phase'] ) {
				return 'done';
			}
			// A walk must not meet files that are being removed.
			if ( Free_Library_Stored_Files_Deletion::running() ) {
				self::schedule( time() + Free_Library_Stored_Files_Deletion::WAIT );
				return 'busy';
			}
			$this->state     = $state;
			$this->questions = 0;
			$this->until     = time() + $seconds;
			do {
				$go_on = $this->step();
				$this->save( $this->state );
			} while ( $go_on && time() < $this->until );
			// Once a pass: counting is a scan.
			if ( 'done' !== $this->state['phase'] ) {
				$this->state['files'] = $this->count( 'seen_look = %d', (int) $this->state['look'] );
				$this->save( $this->state );
			}
			$outcome = 'done' === $this->state['phase'] ? 'done' : 'more';
		} catch ( Throwable $error ) {
			error_log( 'Free Library: the look for stored files stopped: ' . get_class( $error ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Operational failure with no content.
			$outcome = 'failed';
		} finally {
			self::unlock();
		}
		if ( 'done' !== $outcome ) {
			self::schedule( time() + ( 'failed' === $outcome ? self::RETRY : 5 ) );
		}
		return $outcome;
	}

	/**
	 * Ask for a cron run, unless one is due no later.
	 *
	 * @param int $at When.
	 */
	private static function schedule( int $at ): void {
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
	 * Take one step of the current phase.
	 *
	 * @return bool Whether this pass may take another.
	 */
	private function step(): bool {
		switch ( $this->state['phase'] ) {
			case 'server':
				$this->walk_server();
				break;
			case 'google_drive':
				$this->walk_drive();
				break;
			case 'bucket':
				$this->walk_bucket();
				break;
			case 'uses':
				$next = ( new Free_Library_Stored_File_Uses() )->read( (int) $this->state['look'], (array) $this->state['cursor'] );
				if ( null === $next ) {
					$this->enter( 'check' );
				} else {
					$this->state['cursor'] = $next;
				}
				break;
			case 'check':
				$this->check();
				break;
			default:
				$this->finish();
				return false;
		}
		return $this->questions < self::QUESTIONS;
	}

	/**
	 * Go on to another phase.
	 *
	 * @param string $phase Phase.
	 */
	private function enter( string $phase ): void {
		$this->state['phase']  = $phase;
		$this->state['cursor'] = array();
	}

	/**
	 * Note that something could not be read.
	 *
	 * @param string $storage Storage.
	 * @param string $reason  Reason code.
	 */
	private function problem( string $storage, string $reason ): void {
		$problem = array(
			'storage' => $storage,
			'reason'  => $reason,
		);
		if ( ! in_array( $problem, $this->state['problems'], true ) ) {
			$this->state['problems'][] = $problem;
		}
	}

	/** Whether everything on the server could be read so far. */
	private function server_read(): bool {
		foreach ( $this->state['problems'] as $problem ) {
			if ( 'server' === $problem['storage'] && 'name' !== $problem['reason'] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The folder of a server root. The protected one is checked as the Library
	 * checks it, so that a wrong setting never has a whole site walked.
	 *
	 * @param string $prefix How its references begin.
	 * @return string|null Path ending in a slash, or null when there is none to read.
	 */
	private function root( string $prefix ): ?string {
		if ( 'free-library/' === $prefix ) {
			$path = trailingslashit( (string) wp_upload_dir( null, false )['basedir'] ) . 'free-library';
		} else {
			$status = $this->local->protected_root_status();
			// Nothing stored there yet is no fault; whoever needs a file from it says so.
			$path = $status['ready'] ? $status['path'] : '';
		}
		return '' !== $path && is_dir( $path ) ? trailingslashit( $path ) : null;
	}

	/**
	 * List one folder of the server; the first step records the roots.
	 */
	private function walk_server(): void {
		$look = (int) $this->state['look'];
		if ( empty( $this->state['cursor']['seeded'] ) ) {
			$rows = array();
			foreach ( self::SERVER_KEYS as $prefix ) {
				$private = 'free-library/' !== $prefix;
				// Other sites of a network keep their private files in the same folder.
				if ( $private && is_multisite() ) {
					continue;
				}
				if ( null !== $this->root( $prefix ) ) {
					$rows[] = Free_Library_Stored_Files_Table::file(
						'server',
						$prefix,
						array(
							'is_folder' => 1,
							'seen_look' => $look,
						)
					);
				} elseif ( $this->count( 'storage = %s AND visibility = %s', 'server', $private ? 'private' : 'public' ) > 0 ) {
					// Files were there before: a folder that is away is not an empty one.
					$this->problem( 'server', 'root_unavailable' );
				}
			}
			Free_Library_Stored_Files_Table::save_files( $rows, array( 'seen_look' ) );
			$this->state['cursor'] = array( 'seeded' => true );
			return;
		}
		$folders = $this->unlisted( 'server', self::SERVER_FOLDERS );
		if ( ! $folders ) {
			$this->enter( 'google_drive' );
			return;
		}
		$rows = array();
		foreach ( $folders as $folder ) {
			$rows = $this->list_folder( (string) $folder['file_key'], $rows );
		}
		$this->record( $rows );
		$this->listed( array_map( 'intval', array_column( $folders, 'id' ) ) );
	}

	/**
	 * Add what lies in a folder of the server to the rows to record. An item has a
	 * folder of its own, so a write for each would take most of the time.
	 *
	 * @param string                    $key  Folder reference, ending in a slash.
	 * @param list<array<string,mixed>> $rows Rows so far.
	 * @return list<array<string,mixed>> Rows not recorded yet.
	 */
	private function list_folder( string $key, array $rows ): array {
		$prefix   = Free_Library_Local_Storage::is_protected_reference( $key ) ? self::SERVER_KEYS[1] : self::SERVER_KEYS[0];
		$relative = substr( $key, strlen( $prefix ) );
		$root     = $this->root( $prefix );
		$path     = null === $root ? '' : $root . $relative;
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A folder that cannot be opened is reported as a problem.
		$handle = '' !== $path && is_readable( $path ) && is_executable( $path ) ? @opendir( $path ) : false;
		if ( false === $handle ) {
			$this->problem( 'server', 'unreadable' );
			return $rows;
		}
		while ( false !== ( $name = readdir( $handle ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- The directory idiom.
			if ( '.' === $name[0] || ( '' === $relative && in_array( strtolower( $name ), self::GUARDS, true ) ) || 'index.php' === $name || is_link( $path . $name ) ) {
				continue;
			}
			$folder = is_dir( $path . $name );
			if ( ! $folder && ! is_file( $path . $name ) ) {
				continue;
			}
			// The database takes UTF-8 only; the Library writes no other names.
			if ( 1 !== preg_match( '//u', $name ) ) {
				$this->problem( 'server', 'name' );
				continue;
			}
			$rows[] = Free_Library_Stored_Files_Table::file(
				'server',
				$prefix . $relative . $name . ( $folder ? '/' : '' ),
				array(
					'is_folder'   => $folder ? 1 : 0,
					'name'        => $name,
					'folder'      => rtrim( $relative, '/' ),
					'size_bytes'  => $folder ? null : (int) filesize( $path . $name ),
					'visibility'  => self::SERVER_KEYS[0] === $prefix ? 'public' : 'private',
					'modified_at' => $folder ? null : gmdate( 'Y-m-d H:i:s', (int) filemtime( $path . $name ) ),
					'seen_look'   => (int) $this->state['look'],
					'checked_at'  => gmdate( 'Y-m-d H:i:s' ),
				)
			);
			if ( count( $rows ) >= Free_Library_Stored_Files_Table::CHUNK ) {
				$this->record( $rows );
				$rows = array();
			}
		}
		closedir( $handle );
		return $rows;
	}

	/**
	 * Record files a walk has seen.
	 *
	 * @param list<array<string,mixed>> $rows Rows.
	 */
	private function record( array $rows ): void {
		Free_Library_Stored_Files_Table::save_files( $rows, array( 'is_folder', 'name', 'folder', 'size_bytes', 'visibility', 'modified_at', 'state', 'seen_look', 'checked_at' ) );
	}

	/**
	 * Folders this look has found and not yet listed.
	 *
	 * @param string $storage Storage.
	 * @param int    $limit   Most to answer.
	 * @return list<array<string,mixed>>
	 */
	private function unlisted( string $storage, int $limit ): array {
		return Free_Library_Stored_Files_Table::rows(
			'SELECT id, file_key, name FROM %i WHERE is_folder = 1 AND storage = %s AND seen_look = %d AND listed_look < %d LIMIT %d',
			Free_Library_Stored_Files_Table::name( 'stored_files' ),
			$storage,
			(int) $this->state['look'],
			(int) $this->state['look'],
			$limit
		);
	}

	/**
	 * Note folders as listed.
	 *
	 * @param list<int> $ids Rows.
	 */
	private function listed( array $ids ): void {
		if ( $ids ) {
			$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			Free_Library_Stored_Files_Table::write( "UPDATE %i SET listed_look = %d WHERE id IN ({$marks})", Free_Library_Stored_Files_Table::name( 'stored_files' ), (int) $this->state['look'], ...$ids );
		}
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
	 * List one page of the Library's Drive folders; the first step records them.
	 */
	private function walk_drive(): void {
		$look = (int) $this->state['look'];
		if ( ! $this->drive()->is_authorized() ) {
			$this->after_drive();
			return;
		}
		$cursor = (array) $this->state['cursor'];
		if ( empty( $cursor['seeded'] ) ) {
			if ( ! $this->find_drive_folders() ) {
				$this->after_drive();
				return;
			}
			// Nothing outside these folders is ever listed.
			$rows = array();
			foreach ( self::drive_folders() as $name => $folder_id ) {
				if ( '' !== $folder_id ) {
					$rows[] = Free_Library_Stored_Files_Table::file(
						'google_drive',
						$folder_id,
						array(
							'is_folder' => 1,
							'name'      => (string) $name,
							'seen_look' => $look,
						)
					);
				}
			}
			Free_Library_Stored_Files_Table::save_files( $rows, array( 'is_folder', 'name', 'seen_look' ) );
			$this->state['cursor'] = array( 'seeded' => true );
			return;
		}
		if ( empty( $cursor['batch'] ) ) {
			$folders = $this->unlisted( 'google_drive', self::FOLDERS );
			if ( ! $folders ) {
				$this->state['drive'] = in_array( 'drive_folder', array_column( $this->state['problems'], 'reason' ), true ) ? 'not_read' : 'read';
				$this->after_drive();
				return;
			}
			$cursor['batch'] = array_column( $folders, 'name', 'file_key' );
			$cursor['page']  = '';
		}
		$ids    = array_map( 'strval', array_keys( $cursor['batch'] ) );
		$answer = $this->drive()->list_folder_contents( $ids, (string) $cursor['page'] );
		if ( is_wp_error( $answer ) ) {
			$this->state['drive'] = 'failed';
			$this->problem( 'google_drive', 'drive_failed' );
			$this->after_drive();
			return;
		}
		$rows = array();
		foreach ( $answer['files'] as $file ) {
			$folder = self::DRIVE_FOLDER === $file['mimeType'];
			$parent = array_values( array_intersect( (array) $file['parents'], $ids ) )[0] ?? '';
			$rows[] = Free_Library_Stored_Files_Table::file(
				'google_drive',
				(string) $file['id'],
				array(
					'is_folder' => $folder ? 1 : 0,
					'folder'    => (string) ( $cursor['batch'][ $parent ] ?? '' ),
					'seen_look' => $look,
				) + self::drive_facts( $file )
			);
		}
		$this->record( $rows );
		$cursor['page'] = (string) $answer['next'];
		if ( '' === $cursor['page'] ) {
			$this->listed( array_column( Free_Library_Stored_Files_Table::rows( 'SELECT id FROM %i WHERE storage = %s AND is_folder = 1 AND file_key IN (' . implode( ',', array_fill( 0, count( $ids ), '%s' ) ) . ')', Free_Library_Stored_Files_Table::name( 'stored_files' ), 'google_drive', ...$ids ), 'id' ) );
			unset( $cursor['batch'], $cursor['page'] );
		}
		$this->state['cursor'] = $cursor;
	}

	/**
	 * Go on from Drive: to the bucket, where there is one or files should be in
	 * one. Otherwise there is nothing to read, and what was missing from a bucket
	 * that was disconnected is forgotten once nothing names it.
	 */
	private function after_drive(): void {
		if ( false !== get_option( 'free_library_bucket_storage' ) || $this->count( "storage = %s AND state <> 'missing'", 'bucket' ) > 0 ) {
			$this->enter( 'bucket' );
			return;
		}
		$this->state['bucket'] = 'read';
		$this->enter( 'uses' );
	}

	/**
	 * List one page of the bucket. The sites of a network may share it, so it is
	 * not searched there, and nothing in it is called missing.
	 */
	private function walk_bucket(): void {
		if ( is_multisite() ) {
			$this->state['bucket'] = 'not_read';
			$this->enter( 'uses' );
			return;
		}
		$look   = (int) $this->state['look'];
		$cursor = (array) $this->state['cursor'];
		$rows   = array();
		$odd    = false;
		$answer = $this->bucket()->each_file(
			static function ( array $file ) use ( &$rows, &$odd, $look ): void {
				$relative = substr( $file['reference'], strlen( Free_Library_Local_Storage::BUCKET_SCHEME ) );
				$slash    = strrpos( $relative, '/' );
				$name     = false === $slash ? $relative : substr( $relative, $slash + 1 );
				// Trial objects of the settings are not files of the Library.
				if ( str_starts_with( $name, Free_Library_Bucket_Storage::CHECK_PREFIX ) ) {
					return;
				}
				if ( mb_strlen( $name ) > 255 ) {
					$odd = true;
					return;
				}
				$rows[] = Free_Library_Stored_Files_Table::file(
					'bucket',
					$file['reference'],
					array(
						'name'        => $name,
						'folder'      => false === $slash ? '' : substr( $relative, 0, $slash ),
						'size_bytes'  => $file['size'],
						'visibility'  => 'private',
						'modified_at' => $file['modified_at'],
						'seen_look'   => $look,
						'checked_at'  => gmdate( 'Y-m-d H:i:s' ),
					)
				);
			},
			isset( $cursor['after'] ) ? (string) $cursor['after'] : null
		);
		if ( 'ok' !== $answer['state'] ) {
			$this->state['bucket'] = 'failed';
			$this->problem( 'bucket', 'bucket_failed' );
			$this->enter( 'uses' );
			return;
		}
		foreach ( array_chunk( $rows, Free_Library_Stored_Files_Table::CHUNK ) as $chunk ) {
			$this->record( $chunk );
		}
		if ( $odd || $answer['odd'] > 0 ) {
			$this->problem( 'bucket', 'bucket_name' );
		}
		if ( null === $answer['next'] ) {
			$this->state['bucket'] = 'read';
			$this->enter( 'uses' );
			return;
		}
		$this->state['cursor'] = array( 'after' => $answer['next'] );
	}

	/** The bucket storage. */
	private function bucket(): Free_Library_Bucket_Storage {
		$this->bucket ??= new Free_Library_Bucket_Storage();
		return $this->bucket;
	}

	/**
	 * The Library's own Drive folders.
	 *
	 * @return array<string,string> Folder id, or nothing, by name; the main one has none.
	 */
	private static function drive_folders(): array {
		return array(
			'' => (string) get_option( 'free_library_google_drive_folder_id', '' ),
			Free_Library_Google_Drive_API::SUBTITLE_ARCHIVE_FOLDER_NAME => (string) get_option( Free_Library_Google_Drive_API::SUBTITLE_ARCHIVE_FOLDER_OPTION, '' ),
			Free_Library_Google_Drive_API::RESOURCE_ARCHIVE_FOLDER_NAME => (string) get_option( Free_Library_Google_Drive_API::RESOURCE_ARCHIVE_FOLDER_OPTION, '' ),
			Free_Library_Google_Drive_API::UPLOAD_FOLDER_NAME => (string) get_option( Free_Library_Google_Drive_API::UPLOAD_FOLDER_OPTION, '' ),
		);
	}

	/** Whether an earlier look read the main Drive folder. The archives have a name each. */
	private static function had_main_folder(): bool {
		return array() !== Free_Library_Stored_Files_Table::rows( 'SELECT id FROM %i WHERE storage = %s AND is_folder = 1 AND name = %s LIMIT 1', Free_Library_Stored_Files_Table::name( 'stored_files' ), 'google_drive', '' );
	}

	/**
	 * Ask whether the Drive folders are there. Drive lists a folder that is gone,
	 * or in the bin, as an empty one.
	 *
	 * @return bool Whether Drive answered.
	 */
	private function find_drive_folders(): bool {
		foreach ( self::drive_folders() as $name => $folder_id ) {
			if ( '' === $folder_id ) {
				if ( '' === $name && self::had_main_folder() ) {
					$this->problem( 'google_drive', 'drive_folder' );
				}
				continue;
			}
			$not_found = false;
			$folder    = $this->drive()->get_file_details( $folder_id, 'id,trashed', $not_found );
			if ( is_wp_error( $folder ) && true !== $not_found ) {
				$this->state['drive'] = 'failed';
				$this->problem( 'google_drive', 'drive_failed' );
				return false;
			}
			if ( is_wp_error( $folder ) || $folder->getTrashed() ) {
				$this->problem( 'google_drive', 'drive_folder' );
			}
		}
		return true;
	}

	/**
	 * What Drive says of a file, as columns.
	 *
	 * @param array<string,mixed> $file Name, size, modified time and permission ids.
	 * @return array<string,mixed>
	 */
	private static function drive_facts( array $file ): array {
		$modified = strtotime( (string) ( $file['modifiedTime'] ?? '' ) );
		return array(
			'name'        => (string) ( $file['name'] ?? '' ),
			'size_bytes'  => isset( $file['size'] ) ? (int) $file['size'] : null,
			'visibility'  => in_array( 'anyoneWithLink', (array) ( $file['permissionIds'] ?? array() ), true ) ? 'public' : 'private',
			'modified_at' => false === $modified ? null : gmdate( 'Y-m-d H:i:s', $modified ),
			'checked_at'  => gmdate( 'Y-m-d H:i:s' ),
		);
	}

	/**
	 * Ask for files that are named and that no walk has seen.
	 */
	private function check(): void {
		$look = (int) $this->state['look'];
		$rows = Free_Library_Stored_Files_Table::rows(
			'SELECT f.* FROM %i f WHERE f.is_folder = 0 AND f.seen_look < %d AND f.id > %d AND EXISTS (SELECT 1 FROM %i u WHERE u.file_id = f.id AND u.look = %d) ORDER BY f.id LIMIT %d',
			Free_Library_Stored_Files_Table::name( 'stored_files' ),
			$look,
			(int) ( $this->state['cursor']['id'] ?? 0 ),
			Free_Library_Stored_Files_Table::name( 'stored_file_uses' ),
			$look,
			self::CHECKED
		);
		if ( ! $rows ) {
			$this->enter( 'finish' );
			return;
		}
		$there = array();
		$gone  = array();
		$last  = 0;
		foreach ( $rows as $row ) {
			// Drive and the bucket answer one question at a time, and not always quickly.
			if ( in_array( $row['storage'], array( 'google_drive', 'bucket' ), true ) && ( $this->questions >= self::QUESTIONS || ( $last > 0 && time() >= $this->until ) ) ) {
				break;
			}
			$last = (int) $row['id'];
			if ( 'gone' === $row['state'] && 'bucket' === $row['storage'] ) {
				// The walk would have met it, and there may be no bucket any more.
				continue;
			}
			$facts = $this->ask( (string) $row['storage'], (string) $row['file_key'] );
			if ( null === $facts ) {
				continue;
			}
			// A deleted file stays so, unless a file is there again under its name.
			if ( 'gone' === $row['state'] && 'present' !== $facts['state'] ) {
				continue;
			}
			$found            = 'missing' !== $facts['state'];
			$row              = array_merge( $row, $facts, array( 'checked_at' => gmdate( 'Y-m-d H:i:s' ) ) );
			$row['seen_look'] = $found ? $look : $row['seen_look'];
			$row              = array_intersect_key( $row, Free_Library_Stored_Files_Table::FILE );
			if ( $found ) {
				$there[] = $row;
			} else {
				$gone[] = $row;
			}
		}
		Free_Library_Stored_Files_Table::save_files( $there, array( 'name', 'size_bytes', 'visibility', 'modified_at', 'state', 'seen_look', 'checked_at' ) );
		Free_Library_Stored_Files_Table::save_files( $gone, array( 'state', 'checked_at' ) );
		if ( $last > 0 ) {
			$this->state['cursor'] = array( 'id' => $last );
		}
	}

	/**
	 * Ask a storage for one file.
	 *
	 * @param string $storage Storage.
	 * @param string $key     Key.
	 * @return array<string,mixed>|null Columns to renew, or null when the storage gave no answer.
	 */
	private function ask( string $storage, string $key ): ?array {
		if ( 'google_drive' === $storage ) {
			return $this->ask_drive( $key );
		}
		if ( 'bucket' === $storage ) {
			return $this->ask_bucket( $key );
		}
		if ( 'media_library' === $storage ) {
			$post = get_post( (int) $key );
			$path = $post && 'attachment' === $post->post_type ? (string) get_attached_file( (int) $key ) : '';
			return $this->file_facts( $path, true );
		}
		$prefix = Free_Library_Local_Storage::is_protected_reference( $key ) ? self::SERVER_KEYS[1] : self::SERVER_KEYS[0];
		if ( null === $this->root( $prefix ) ) {
			$this->problem( 'server', 'root_unavailable' );
			return null;
		}
		$path = $this->local->get_readable_path( $key );
		return is_string( $path ) ? $this->file_facts( $path, false ) : null;
	}

	/**
	 * Ask the bucket for one file. A file is missing only after the whole bucket
	 * was listed and it is not there; a bucket that fails says nothing.
	 *
	 * @param string $reference Reference.
	 * @return array<string,mixed>|null
	 */
	private function ask_bucket( string $reference ): ?array {
		if ( 'failed' === ( $this->state['bucket'] ?? '' ) ) {
			return null;
		}
		++$this->questions;
		$found = $this->bucket()->stat( $reference );
		if ( 'ok' === $found['state'] ) {
			return array(
				'state'       => 'present',
				'size_bytes'  => $found['size'],
				'modified_at' => $found['modified_at'],
			);
		}
		if ( 'bucket_not_found' === $found['code'] || 'bucket_reference_invalid' === $found['code'] ) {
			return 'read' === ( $this->state['bucket'] ?? '' ) ? array( 'state' => 'missing' ) : null;
		}
		$this->state['bucket'] = 'failed';
		$this->problem( 'bucket', 'bucket_failed' );
		return null;
	}

	/**
	 * What the server says of a file. It is missing only when everything could be read.
	 *
	 * @param string $path  Path, or nothing for no file.
	 * @param bool   $media Whether it is an attachment's.
	 * @return array<string,mixed>|null
	 */
	private function file_facts( string $path, bool $media ): ?array {
		if ( '' === $path || ! is_file( $path ) ) {
			if ( ! $media ) {
				return $this->server_read() ? array( 'state' => 'missing' ) : null;
			}
			// The walk has not been in the media folders, so whether they can be opened is found out here.
			if ( self::absent( $path ) ) {
				return array( 'state' => 'missing' );
			}
			$this->problem( 'media_library', 'media_unreadable' );
			return null;
		}
		$facts = array(
			'state'       => 'present',
			'size_bytes'  => (int) filesize( $path ),
			'modified_at' => gmdate( 'Y-m-d H:i:s', (int) filemtime( $path ) ),
		);
		return $media ? $facts + array( 'name' => mb_substr( wp_basename( $path ), 0, 255 ) ) : $facts;
	}

	/**
	 * Whether a file that PHP does not see is really not there, rather than in a
	 * folder that may not be opened.
	 *
	 * @param string $path Path, or nothing for no file.
	 */
	private static function absent( string $path ): bool {
		if ( '' === $path ) {
			return true;
		}
		do {
			$path = dirname( $path );
		} while ( ! is_dir( $path ) && dirname( $path ) !== $path );
		return is_dir( $path ) && is_executable( $path );
	}

	/**
	 * Ask Drive for one file. After one failure nothing more is asked in this look.
	 *
	 * @param string $file_id File.
	 * @return array<string,mixed>|null
	 */
	private function ask_drive( string $file_id ): ?array {
		if ( 'failed' === $this->state['drive'] ) {
			return null;
		}
		if ( ! $this->drive()->is_authorized() ) {
			$this->problem( 'google_drive', 'drive_not_connected' );
			return null;
		}
		++$this->questions;
		$not_found = false;
		$file      = $this->drive()->get_file_details( $file_id, 'id,name,size,modifiedTime,permissionIds,trashed', $not_found );
		if ( is_wp_error( $file ) ) {
			if ( true === $not_found ) {
				return array( 'state' => 'missing' );
			}
			$this->state['drive'] = 'failed';
			$this->problem( 'google_drive', 'drive_failed' );
			return null;
		}
		$facts = self::drive_facts(
			array(
				'name'          => $file->getName(),
				'size'          => $file->getSize(),
				'modifiedTime'  => $file->getModifiedTime(),
				'permissionIds' => $file->getPermissionIds(),
			)
		);
		unset( $facts['checked_at'] );
		$facts['name']  = mb_substr( $facts['name'], 0, 255 );
		$facts['state'] = $file->getTrashed() ? 'binned' : 'present';
		return $facts;
	}

	/**
	 * End the look. Whoever reads the list meanwhile sees it before or after this.
	 */
	private function finish(): void {
		Free_Library_Stored_Files_Table::together( array( $this, 'settle' ) );
		$this->enter( 'done' );
		$this->state['finished_at'] = gmdate( 'Y-m-d H:i:s' );
		$this->state['files']       = $this->count( '1 = 1' );
	}

	/**
	 * Forget what is neither there nor named, and say where each file stands.
	 */
	public function settle(): void {
		$look  = (int) $this->state['look'];
		$files = Free_Library_Stored_Files_Table::name( 'stored_files' );
		$uses  = Free_Library_Stored_Files_Table::name( 'stored_file_uses' );
		Free_Library_Stored_Files_Table::write( 'DELETE FROM %i WHERE look < %d', $uses, $look );

		// Attachments are never walked; the other storages only count when read in full.
		$read = array( 'media_library' );
		if ( $this->server_read() ) {
			$read[] = 'server';
		}
		if ( 'read' === $this->state['drive'] ) {
			$read[] = 'google_drive';
		}
		if ( 'read' === ( $this->state['bucket'] ?? '' ) ) {
			$read[] = 'bucket';
		}
		$marks = implode( ',', array_fill( 0, count( $read ), '%s' ) );
		// A file made while the look ran was not walked: who made it is kept for a day.
		$day = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
		// The walk has found a file under the name of a deleted one: it is a new file.
		Free_Library_Stored_Files_Table::write(
			"UPDATE %i SET origin = CASE WHEN storage IN ('server', 'bucket') THEN '' ELSE origin END, first_seen_at = %s, gone_at = NULL, going_by = 0, going_at = NULL, reason = '', reason_table = '', is_aside = 0 WHERE state <> 'gone' AND standing = 'deleted'",
			$files,
			gmdate( 'Y-m-d H:i:s' )
		);
		Free_Library_Stored_Files_Table::write( "DELETE FROM %i WHERE seen_look < %d AND storage IN ({$marks}) AND id NOT IN (SELECT file_id FROM %i) AND (origin = '' OR first_seen_at < %s) AND state NOT IN ('going', 'leaving', 'gone')", $files, $look, ...array_merge( $read, array( $uses, $day ) ) );
		Free_Library_Stored_Files_Table::write( "DELETE FROM %i WHERE state = 'gone' AND gone_at < %s AND id NOT IN (SELECT file_id FROM %i)", $files, gmdate( 'Y-m-d H:i:s', time() - self::DELETED_DAYS * DAY_IN_SECONDS ), $uses );
		$this->note_proven_origins();

		$working = array();
		$args    = array( 'server' );
		foreach ( self::WORKING as $folder ) {
			$working[] = 'folder = %s OR folder LIKE %s';
			array_push( $args, $folder, $folder . '/%' );
		}
		$live = implode( ',', array_fill( 0, count( self::LIVE ), '%s' ) );
		Free_Library_Stored_Files_Table::write(
			'UPDATE %i SET standing = CASE'
			. ' WHEN storage = %s AND (' . implode( ' OR ', $working ) . ") THEN 'working'"
			. " WHEN id IN (SELECT file_id FROM %i WHERE role IN ({$live})) THEN 'used'"
			. " WHEN id IN (SELECT file_id FROM %i WHERE role = %s) THEN 'trash'"
			. " WHEN is_aside = 1 THEN 'aside'"
			// A file changed long ago is not a fresh upload, however new it is to the list.
			. " WHEN first_seen_at > %s AND (modified_at IS NULL OR modified_at > %s) THEN 'new'"
			. " ELSE 'unused' END WHERE is_folder = 0 AND state NOT IN ('going', 'leaving', 'gone')",
			$files,
			...array_merge( $args, array( $uses ), self::LIVE, array( $uses, 'trash', $day, $day ) )
		);
	}

	/**
	 * Take over what the clean-up queue proves about files of before: who made
	 * them is noted since ADR-0199. A replaced original proves nothing, as it may
	 * have been somebody's own file.
	 */
	private function note_proven_origins(): void {
		$queue = get_option( Free_Library_External_Media_Cleanup::QUEUE_OPTION, array() );
		$made  = array();
		foreach ( is_array( $queue ) ? $queue : array() as $key => $entry ) {
			if ( is_array( $entry ) && 'google_drive' === ( $entry['provider'] ?? '' ) && in_array( $entry['reason'] ?? '', self::MADE, true ) ) {
				$made[] = hash( 'sha256', (string) ( $entry['source_value'] ?? $key ) );
			}
		}
		foreach ( array_chunk( $made, Free_Library_Stored_Files_Table::CHUNK ) as $hashes ) {
			$marks = implode( ',', array_fill( 0, count( $hashes ), '%s' ) );
			Free_Library_Stored_Files_Table::write( "UPDATE %i SET origin = 'library' WHERE storage = 'google_drive' AND origin = '' AND key_hash IN ({$marks})", Free_Library_Stored_Files_Table::name( 'stored_files' ), ...$hashes );
		}
	}

	/**
	 * How many files there are.
	 *
	 * @param string $where   Fixed condition.
	 * @param mixed  ...$args Its values.
	 */
	private function count( string $where, ...$args ): int {
		return (int) Free_Library_Stored_Files_Table::rows( "SELECT COUNT(*) AS files FROM %i WHERE is_folder = 0 AND state <> 'gone' AND {$where}", Free_Library_Stored_Files_Table::name( 'stored_files' ), ...$args )[0]['files'];
	}

	/**
	 * The state as the database has it now, not as this process read it earlier.
	 *
	 * @return array<string,mixed>|null
	 */
	private function fresh_state(): ?array {
		wp_cache_delete( self::OPTION, 'options' );
		return self::state();
	}

	/**
	 * Store the state.
	 *
	 * @param array<string,mixed> $state State.
	 * @throws RuntimeException When it was not stored.
	 */
	private function save( array $state ): void {
		// What was there already is refused too, and is as good as stored.
		if ( ! update_option( self::OPTION, $state, false ) && $this->fresh_state() !== $state ) {
			throw new RuntimeException( 'The state of the look could not be stored.' );
		}
	}

	/** Take the lock that keeps two passes apart, those of a deletion too. */
	public static function lock(): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock is never cached.
		return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', Free_Library_External_Media_Cleanup::scoped_lock_name( 'free_library_stored_files' ), 0 ) );
	}

	/** Give the lock back. */
	public static function unlock(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock is never cached.
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', Free_Library_External_Media_Cleanup::scoped_lock_name( 'free_library_stored_files' ) ) );
	}
}
