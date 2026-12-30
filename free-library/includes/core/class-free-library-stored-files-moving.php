<?php
/**
 * Move stored files that a person chose to another place (ADR-0201).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A file is copied, the copy is checked, and every version that named the old
 * file names the new one in one transaction. Nothing is deleted here: the old
 * file is left unused.
 *
 * What waits is marked on the records (`moving_to`). Passes are short, one file
 * at a time, under the lock of the look and the deletion, and none moves while
 * a look is under way. A file that does not come in one pass goes on from what
 * its working file holds.
 */
final class Free_Library_Stored_Files_Moving {
	const OPTION  = 'free_library_stored_files_moving';
	const HOOK    = 'free_library_stored_files_moving';
	const FOLDER  = 'moving';
	const TARGETS = array( 'server', 'google_drive', 'bucket' );
	// Seconds of one cron pass, and seconds before a pass that waits is tried again.
	const SECONDS = 20;
	const WAIT    = 60;
	// Times a file is tried when what stands in its way may pass by itself.
	const TRIES = 3;
	/** Outcomes that may pass, and the reason that is kept when they do not. */
	const PASSING = array(
		'again'               => 'move_changed',
		'move_unavailable'    => 'move_unavailable',
		'move_storage_failed' => 'move_storage_failed',
		'move_no_drive'       => 'move_no_drive',
		'move_no_bucket'      => 'move_no_bucket',
	);
	/** Room that stays free on the disk. */
	const MARGIN = 524288000;

	/**
	 * Ports: drive, bucket, file_store, folder, free and clock. A missing one is
	 * composed on first use.
	 *
	 * @var array<string,mixed>
	 */
	private $ports;

	/**
	 * Capture optional precomposed ports.
	 *
	 * @param array<string,mixed> $ports Port overrides.
	 */
	public function __construct( array $ports = array() ) {
		$this->ports = $ports;
	}

	/** Join WP-Cron and the daily cleanup. */
	public static function register_hooks(): void {
		add_action( 'free_library_stored_files_moving', array( self::class, 'cron' ), 10, 0 );
		add_action( 'free_library_daily_gc', array( self::class, 'daily' ), 10, 0 );
	}

	/** One pass. */
	public static function cron(): void {
		( new self() )->pass();
	}

	/** Take up what still waits, or clear up after it. Nothing is chosen here. */
	public static function daily(): void {
		try {
			if ( self::waiting() > 0 ) {
				self::schedule( time() );
			} else {
				( new self() )->sweep();
			}
		} catch ( Throwable $error ) {
			error_log( 'Free Library: the moving of stored files could not be taken up.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Operational failure with no content.
		}
	}

	/** How many files wait to be moved. */
	public static function waiting(): int {
		return (int) Free_Library_Stored_Files_Table::rows( "SELECT COUNT(*) AS files FROM %i WHERE moving_to <> ''", Free_Library_Stored_Files_Table::name( 'stored_files' ) )[0]['files'];
	}

	/**
	 * The condition on a record `f` whose file may be moved: every use of it is
	 * the file of a version that is not a subtitle.
	 *
	 * @return array{0:string,1:list<string>} Condition and its values.
	 */
	public static function movable(): array {
		$uses = Free_Library_Stored_Files_Table::name( 'stored_file_uses' );
		return array(
			"f.is_folder = 0 AND f.state = 'present' AND f.standing <> 'working' AND f.storage <> 'media_library'"
			. " AND f.id IN (SELECT file_id FROM %i WHERE role IN ('file', 'trash') AND version_id > 0)"
			. " AND f.id NOT IN (SELECT file_id FROM %i WHERE role NOT IN ('file', 'trash', 'original', 'leaving'))"
			. " AND f.id NOT IN (SELECT u.file_id FROM %i u INNER JOIN %i v ON v.id = u.version_id WHERE u.role IN ('file', 'trash') AND v.version_role = 'subtitle')",
			array( $uses, $uses, $uses, Free_Library_Stored_Files_Table::name( 'item_versions' ) ),
		);
	}

	/**
	 * Mark files to be moved. They are copied by the passes.
	 *
	 * @param list<int> $ids   Files.
	 * @param string    $to    One of TARGETS.
	 * @param int       $actor Who asks.
	 * @return array{accepted:int,refused:list<array{reason:string,files:int}>}
	 * @throws RuntimeException When the database could not be read or written.
	 */
	public function request( array $ids, string $to, int $actor ): array {
		$ids     = array_values( array_unique( array_map( 'intval', $ids ) ) );
		$refused = array();
		$usable  = $this->unusable( $to );
		if ( '' !== $usable ) {
			$refused[ $usable ] = count( $ids );
			$ids                = array();
		}
		// The counts are of what has been asked for since nothing last waited.
		$fresh    = 0 === self::waiting();
		$files    = Free_Library_Stored_Files_Table::name( 'stored_files' );
		$accepted = 0;
		foreach ( array_chunk( $ids, Free_Library_Stored_Files_Table::CHUNK ) as $chunk ) {
			$marks                  = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			$rows                   = Free_Library_Stored_Files_Table::rows( "SELECT * FROM %i WHERE id IN ({$marks})", $files, ...$chunk );
			list( $movable, $args ) = self::movable();
			$may                    = array_map( 'intval', array_column( Free_Library_Stored_Files_Table::rows( "SELECT f.id FROM %i f WHERE f.id IN ({$marks}) AND {$movable}", $files, ...array_merge( $chunk, $args ) ), 'id' ) );
			$used                   = array_map( 'intval', array_column( Free_Library_Stored_Files_Table::rows( "SELECT DISTINCT file_id FROM %i WHERE file_id IN ({$marks}) AND role NOT IN ('original', 'leaving')", Free_Library_Stored_Files_Table::name( 'stored_file_uses' ), ...$chunk ), 'file_id' ) );
			$take                   = array();
			foreach ( $rows as $row ) {
				$id  = (int) $row['id'];
				$why = '';
				if ( '' !== $row['moving_to'] ) {
					$why = 'moving';
				} elseif ( 'media_library' === $row['storage'] ) {
					$why = 'move_media';
				} elseif ( 'present' !== $row['state'] ) {
					$why = in_array( $row['state'], array( 'going', 'leaving' ), true ) ? 'going' : 'move_not_there';
				} elseif ( ! in_array( $id, $may, true ) ) {
					$why = in_array( $id, $used, true ) ? 'move_other_use' : 'move_unused';
				} elseif ( $row['storage'] === $to && 'server' !== $to ) {
					// On the server a file may still have to change folder; the pass tells.
					$why = 'move_there';
				}
				if ( '' === $why ) {
					$take[] = $id;
				} else {
					$refused[ $why ] = ( $refused[ $why ] ?? 0 ) + 1;
				}
			}
			if ( count( $rows ) < count( $chunk ) ) {
				$refused['unknown'] = ( $refused['unknown'] ?? 0 ) + count( $chunk ) - count( $rows );
			}
			if ( $take ) {
				$marks     = implode( ',', array_fill( 0, count( $take ), '%d' ) );
				$accepted += Free_Library_Stored_Files_Table::write( "UPDATE %i SET moving_to = %s, moving_by = %d, reason = '', reason_table = '' WHERE id IN ({$marks}) AND state = 'present' AND moving_to = ''", $files, $to, $actor, ...$take );
			}
		}
		if ( $accepted > 0 ) {
			if ( $fresh ) {
				$this->save(
					array(
						'moved' => 0,
						'kept'  => array(),
						'tries'   => array(),
						'storing' => array(),
					)
				);
			}
			self::schedule( time() );
		}
		return array(
			'accepted' => $accepted,
			'refused'  => self::sentences( $refused ),
		);
	}

	/**
	 * The files of one place of the list that can be moved, for a request that names the place.
	 *
	 * @param string $place One of Free_Library_Stored_Files::PLACES.
	 * @return list<int>
	 * @throws RuntimeException When the database could not be read.
	 */
	public static function in_place( string $place ): array {
		$server                 = 0 === strpos( $place, 'server_' );
		$visibility             = $server ? substr( $place, strlen( 'server_' ) ) : '';
		list( $movable, $args ) = self::movable();
		$rows                   = Free_Library_Stored_Files_Table::rows(
			"SELECT f.id FROM %i f WHERE f.storage = %s AND (%s = '' OR f.visibility = %s) AND {$movable} ORDER BY f.id",
			Free_Library_Stored_Files_Table::name( 'stored_files' ),
			$server ? 'server' : Free_Library_Bucket_Storage::meant( $place ),
			$visibility,
			$visibility,
			...$args
		);
		return array_map( 'intval', array_column( $rows, 'id' ) );
	}

	/**
	 * Let go of everything that waits. What has been moved stays moved.
	 *
	 * @throws RuntimeException When the database could not be written.
	 */
	public function stop(): void {
		Free_Library_Stored_Files_Table::write( "UPDATE %i SET moving_to = '', moving_by = 0 WHERE moving_to <> ''", Free_Library_Stored_Files_Table::name( 'stored_files' ) );
		wp_clear_scheduled_hook( self::HOOK );
		$this->sweep();
	}

	/** Delete the working files when nothing waits. A pass under way clears up after itself. */
	private function sweep(): void {
		if ( null === $this->folder( false ) || ! Free_Library_Stored_Files_Look::lock() ) {
			return;
		}
		try {
			if ( 0 === self::waiting() ) {
				$this->clear( 0, '' );
			}
		} finally {
			Free_Library_Stored_Files_Look::unlock();
		}
	}

	/**
	 * The numbers for the screen.
	 *
	 * @return array{state:string,to:string|null,files:int,moved:int,kept:list<array{reason:string,files:int}>}
	 * @throws RuntimeException When the database could not be read.
	 */
	public static function progress(): array {
		$next  = Free_Library_Stored_Files_Table::rows( "SELECT moving_to FROM %i WHERE moving_to <> '' ORDER BY id LIMIT 1", Free_Library_Stored_Files_Table::name( 'stored_files' ) );
		$state = self::state();
		return array(
			'state' => $next ? 'moving' : 'idle',
			'to'    => $next ? Free_Library_Bucket_Storage::told( (string) $next[0]['moving_to'] ) : null,
			'files' => $next ? self::waiting() : 0,
			'moved' => $state['moved'],
			'kept'  => self::sentences( $state['kept'] ),
		);
	}

	/**
	 * Move what waits, for a while.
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
			self::schedule( time() + Free_Library_Stored_Files_Deletion::RETRY );
			$outcome = $this->advance( $this->now() + $seconds );
			if ( 0 === self::waiting() ) {
				// Stopped during this pass, perhaps, with a file half done.
				$this->clear( 0, '' );
				$outcome = 'done';
			}
		} catch ( Throwable $error ) {
			error_log( 'Free Library: the moving of stored files stopped: ' . get_class( $error ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Operational failure with no content.
			$outcome = 'failed';
		} finally {
			Free_Library_Stored_Files_Look::unlock();
		}
		if ( 'failed' !== $outcome ) {
			wp_clear_scheduled_hook( self::HOOK );
			if ( 'done' !== $outcome ) {
				self::schedule( time() + ( 'busy' === $outcome ? self::WAIT : 5 ) );
			} else {
				// Something may have been asked for just now.
				self::daily();
			}
		}
		return $outcome;
	}

	/**
	 * The pass itself, under the lock.
	 *
	 * @param float $until When to end.
	 * @return string `done`, `more` or `busy`.
	 */
	private function advance( float $until ): string {
		$look = Free_Library_Stored_Files_Look::state();
		do {
			$rows = Free_Library_Stored_Files_Table::rows( "SELECT * FROM %i WHERE moving_to <> '' ORDER BY id LIMIT 1", Free_Library_Stored_Files_Table::name( 'stored_files' ) );
			if ( ! $rows ) {
				return 'done';
			}
			// A walk must not meet names that are changing.
			if ( null !== $look && 'done' !== $look['phase'] ) {
				return 'busy';
			}
			$row     = $rows[0];
			$outcome = $this->move( $row, $until, (int) ( $look['look'] ?? 0 ) );
			$state   = self::state();
			if ( 'more' === $outcome ) {
				// It goes forward, so what stood in its way before is over.
				if ( $state['tries'] ) {
					$state['tries'] = array();
					$this->save( $state );
				}
				return 'more';
			}
			if ( isset( self::PASSING[ $outcome ] ) ) {
				$tries          = 1 + (int) ( $state['tries'][ $row['id'] ] ?? 0 );
				$state['tries'] = array( $row['id'] => $tries );
				$this->save( $state );
				if ( $tries < self::TRIES ) {
					return 'busy';
				}
				$outcome = self::PASSING[ $outcome ];
			}
			if ( 'moved' === $outcome ) {
				++$state['moved'];
			} elseif ( 'stopped' !== $outcome ) {
				Free_Library_Stored_Files_Table::write( "UPDATE %i SET moving_to = '', moving_by = 0 WHERE id = %d AND moving_to = %s", Free_Library_Stored_Files_Table::name( 'stored_files' ), (int) $row['id'], (string) $row['moving_to'] );
				$state['kept'][ $outcome ] = ( $state['kept'][ $outcome ] ?? 0 ) + 1;
			}
			$this->save( $state );
			$this->clear( (int) $row['id'], '' );
		} while ( $this->now() < $until );
		return self::waiting() > 0 ? 'more' : 'done';
	}

	/**
	 * Copy one file and switch its versions to the copy, or go on doing so.
	 *
	 * @param array<string,mixed> $row   Record of the file.
	 * @param float               $until When to stop reading.
	 * @param int                 $look  Number of the latest look.
	 * @return string `moved`, `more`, `again`, `stopped`, or why the file stays.
	 */
	private function move( array $row, float $until, int $look ): string {
		$id       = (int) $row['id'];
		$to       = (string) $row['moving_to'];
		$versions = $this->naming( $row );
		list( $movable, $args ) = self::movable();
		if ( ! $versions || ! Free_Library_Stored_Files_Table::rows( "SELECT f.id FROM %i f WHERE f.id = %d AND {$movable}", Free_Library_Stored_Files_Table::name( 'stored_files' ), $id, ...$args ) ) {
			return $versions ? 'move_other_use' : 'move_unused';
		}
		foreach ( $versions as $version ) {
			if ( 'subtitle' === $version['version_role'] ) {
				return 'move_other_use';
			}
		}
		$unusable = $this->unusable( $to );
		if ( '' !== $unusable ) {
			return $unusable;
		}
		$version   = (object) $versions[0];
		$name      = self::name( $version );
		$encrypted = (bool) $version->is_encrypted;
		$openness  = $this->openness( $versions );
		$closed    = $openness['closed'];
		$before    = $this->source( $version );
		if ( is_string( $before ) ) {
			return $before;
		}
		$size    = $before['size'];
		$type    = wp_check_filetype( $name )['type'];
		$type    = $type ? (string) $type : 'application/octet-stream';
		$encrypt = 'bucket' !== $to && free_library_should_encrypt( $type, $size, $name );
		if ( 'google_drive' === $to && $openness['private'] && ! $encrypt ) {
			return 'move_private_drive';
		}
		if ( 'server' === $to && 'server' === $row['storage'] && ( $closed ? 'private' : 'public' ) === $row['visibility'] && $encrypt === $encrypted ) {
			return 'move_there';
		}

		// A plain file on this server is stored from where it is.
		$whole = null !== $before['path'] && ! $encrypted ? $before['path'] : null;
		$part  = null;
		$free  = $this->free();
		if ( null !== $whole ) {
			$need = 'server' === $to ? $size : 0;
		} else {
			$folder = $this->folder( true );
			if ( null === $folder ) {
				return 'move_storage_failed';
			}
			$part = $folder . $id . '-' . substr( hash( 'sha256', $before['signature'] ), 0, 32 ) . '.part';
			// What was received of other content of this file is of no use.
			$this->clear( $id, $part );
			clearstatcache( true, $part );
			$have = is_file( $part ) ? (int) filesize( $part ) : 0;
			if ( $have > $size ) {
				wp_delete_file( $part );
				$have = 0;
			}
			$need = $size - $have + ( $encrypted ? $size : 0 ) + ( 'server' === $to ? $size : 0 );
		}
		if ( null !== $free && $need > 0 && $free < $need + self::MARGIN ) {
			return 'move_no_space';
		}
		if ( null !== $part ) {
			$received = $this->receive( $version, $part, $size, $until );
			if ( null !== $received ) {
				return $received;
			}
			if ( $this->source_signature( $version ) !== $before['signature'] ) {
				return 'move_changed';
			}
			if ( null !== $before['md5'] && ! hash_equals( $before['md5'], (string) md5_file( $part ) ) ) {
				return 'move_not_whole';
			}
			$whole = $part;
			if ( $encrypted ) {
				$whole = $this->decrypted( $part );
				if ( null === $whole ) {
					return 'move_unreadable';
				}
			}
		}

		if ( function_exists( 'set_time_limit' ) ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Some hosts forbid it.
			@set_time_limit( 300 );
		}
		$hash = (string) hash_file( 'sha256', $whole );
		// Storing cannot go on where it stopped: a file whose process keeps dying there is given up.
		$state = self::state();
		$times = 1 + (int) ( $state['storing'][ $id ] ?? 0 );
		if ( $times > self::TRIES ) {
			return 'move_interrupted';
		}
		$state['storing'] = array( $id => $times );
		$this->save( $state );
		$stored           = $this->file_store()->put( $whole, $name, $type, $closed, 'server' === $to ? 'local' : $to, false, true );
		$state['storing'] = array();
		$this->save( $state );
		if ( is_wp_error( $stored ) ) {
			return array(
				'unsupported_file_type'       => 'move_type',
				'upload_encryption_too_large' => 'move_too_large',
			)[ $stored->get_error_code() ] ?? 'move_storage_failed';
		}
		$switched = 'failed';
		try {
			$kept = $this->check( $stored, $whole, $hash );
			if ( null === $kept ) {
				$switched = 'move_not_whole';
			} elseif ( $this->source_signature( $version ) !== $before['signature'] ) {
				$switched = 'move_changed';
			} else {
				$switched = $this->switch_versions( $row, $versions, $stored, $kept, $openness, $look );
			}
		} finally {
			// What a commit that cannot be told may name is not taken back.
			if ( 'moved' !== $switched && 'unknown' !== $switched ) {
				$this->file_store()->discard( $stored );
			}
		}
		if ( 'moved' === $switched ) {
			free_library_bump_public_cache_version();
		}
		return 'unknown' === $switched ? 'move_unknown' : $switched;
	}

	/**
	 * The versions whose file this is, the trashed ones too, in the order of
	 * their ids. A version may write a public path without `free-library/`.
	 *
	 * @param array<string,mixed> $row  Record of the file.
	 * @param bool                $lock Whether to lock the rows.
	 * @return list<array<string,mixed>>
	 */
	private function naming( array $row, bool $lock = false ): array {
		$key   = (string) $row['file_key'];
		$short = 'server' === $row['storage'] && str_starts_with( $key, 'free-library/' ) ? substr( $key, strlen( 'free-library/' ) ) : $key;
		$rows  = Free_Library_Stored_Files_Table::rows(
			"SELECT * FROM %i WHERE (source_value IN (%s, %s) OR id IN (SELECT version_id FROM %i WHERE file_id = %d AND role IN ('file', 'trash'))) AND readiness_status <> 'pending_delete' ORDER BY id" . ( $lock ? ' FOR UPDATE' : '' ),
			Free_Library_Stored_Files_Table::name( 'item_versions' ),
			$key,
			$short,
			Free_Library_Stored_Files_Table::name( 'stored_file_uses' ),
			(int) $row['id']
		);
		$references = new Free_Library_Stored_File_References();
		return array_values(
			array_filter(
				$rows,
				static function ( array $version ) use ( $references, $row, $key ): bool {
					foreach ( $references->of_row( 'item_versions', $version ) as $found ) {
						if ( 'file' === $found['role'] && $found['storage'] === $row['storage'] && $found['key'] === $key ) {
							return true;
						}
					}
					return false;
				}
			)
		);
	}

	/**
	 * Who may read the file. One that anybody may read lies in the open folder
	 * of the server, or in Drive for whoever has the link. Any other is handed
	 * out by the Library alone: an item may be seen by everybody and its file be
	 * read by members only.
	 *
	 * @param list<array<string,mixed>> $versions Versions.
	 * @return array{private:bool,closed:bool} Whether an item that names it is private, and whether one of them does not let a visitor read it.
	 */
	private function openness( array $versions ): array {
		$items  = array_values( array_unique( array_map( 'intval', array_column( $versions, 'item_id' ) ) ) );
		$marks  = implode( ',', array_fill( 0, count( $items ), '%d' ) );
		$public = 0;
		$open   = 0;
		foreach ( Free_Library_Stored_Files_Table::rows( "SELECT * FROM %i WHERE id IN ({$marks})", Free_Library_Stored_Files_Table::name( 'items' ), ...$items ) as $row ) {
			if ( 'public' !== $row['visibility'] ) {
				continue;
			}
			++$public;
			$item = (object) $row;
			if ( Free_Library_Policy_Service::allows_publication_state( $item, 0 ) && true === Free_Library_Policy_Service::decide_item_content_read( $item, '', 0 )['allowed'] ) {
				++$open;
			}
		}
		return array(
			'private' => $public < count( $items ),
			'closed'  => $open < count( $items ),
		);
	}

	/**
	 * The file as it is now where it is.
	 *
	 * @param object $version Version.
	 * @return array{size:int,signature:string,md5:string|null,path:string|null}|string Or why it cannot be moved.
	 */
	private function source( object $version ) {
		if ( 'google_drive' === $version->source_type ) {
			$not_found = false;
			$file      = $this->drive()->get_file_details( (string) $version->source_value, 'id,size,md5Checksum,modifiedTime,trashed', $not_found );
			if ( is_wp_error( $file ) || $file->getTrashed() ) {
				return ! is_wp_error( $file ) || true === $not_found ? 'move_missing' : 'move_unavailable';
			}
			$md5 = (string) $file->getMd5Checksum();
			return array(
				'size'      => (int) $file->getSize(),
				'signature' => $file->getSize() . '|' . ( '' === $md5 ? $file->getModifiedTime() : $md5 ),
				'md5'       => '' === $md5 ? null : $md5,
				'path'      => null,
			);
		}
		if ( Free_Library_Local_Storage::is_bucket_reference( (string) $version->source_value ) ) {
			$found = $this->bucket()->stat( (string) $version->source_value );
			if ( 'ok' !== $found['state'] ) {
				return 'bucket_not_found' === $found['code'] ? 'move_missing' : 'move_unavailable';
			}
			return array(
				'size'      => (int) $found['size'],
				'signature' => $found['size'] . '|' . $found['etag'],
				'md5'       => null,
				'path'      => null,
			);
		}
		$path = ( new Free_Library_Stored_File() )->server_path( (string) $version->source_value );
		if ( is_wp_error( $path ) ) {
			return 'move_missing';
		}
		clearstatcache( true, $path );
		return array(
			'size'      => (int) filesize( $path ),
			'signature' => filesize( $path ) . '|' . filemtime( $path ),
			'md5'       => null,
			'path'      => $path,
		);
	}

	/**
	 * What tells one content of the file from another.
	 *
	 * @param object $version Version.
	 */
	private function source_signature( object $version ): ?string {
		$now = $this->source( $version );
		return is_string( $now ) ? null : $now['signature'];
	}

	/**
	 * Add to the working file until it is whole, the time is up or no more comes.
	 *
	 * @param object $version Version.
	 * @param string $part    Working file.
	 * @param int    $size    Bytes of the file.
	 * @param float  $until   When to stop.
	 * @return string|null `more` or why not; null when the file is all there.
	 */
	private function receive( object $version, string $part, int $size, float $until ): ?string {
		clearstatcache( true, $part );
		$have = is_file( $part ) ? (int) filesize( $part ) : 0;
		if ( $have >= $size && is_file( $part ) ) {
			return null;
		}
		$file = 'google_drive' === $version->source_type
			? new Free_Library_Open_Drive_File( $this->drive(), (string) $version->source_value, $size, false )
			: ( new Free_Library_Stored_File( false, null, $this->bucket() ) )->open( $version );
		if ( is_wp_error( $file ) ) {
			return 'move_unavailable';
		}
		$before = $have;
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.PHP.NoSilencedErrors.Discouraged -- A large file of the Library's own, written in pieces.
		$handle = @fopen( $part, 'ab' );
		try {
			if ( false === $handle ) {
				return 'move_storage_failed';
			}
			if ( $have < $size && null !== $file->ready( $have, $size - $have ) ) {
				return 'move_unavailable';
			}
			while ( $have < $size ) {
				$piece = $file->piece();
				if ( '' === $piece ) {
					break;
				}
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.PHP.NoSilencedErrors.Discouraged -- Checked below.
				if ( @fwrite( $handle, $piece ) !== strlen( $piece ) ) {
					return 'move_storage_failed';
				}
				$have += strlen( $piece );
				if ( $this->now() >= $until ) {
					break;
				}
			}
		} finally {
			$file->close();
			if ( is_resource( $handle ) ) {
				fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the working file.
			}
		}
		if ( $have >= $size ) {
			// Storing it is left to a pass of its own when this one is over.
			return $this->now() >= $until ? 'more' : null;
		}
		return $have > $before ? 'more' : 'move_unavailable';
	}

	/**
	 * The plain content of an encrypted working file, beside it. It is held in
	 * memory whole, as the readers hold it.
	 *
	 * @param string $part Encrypted file.
	 */
	private function decrypted( string $part ): ?string {
		$limit = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
		if ( $limit > 0 && (int) filesize( $part ) > intdiv( $limit, 4 ) ) {
			return null;
		}
		/**
		 * The helper is replaceable, so what it returns is checked.
		 *
		 * @var mixed $content
		 */
		$content = free_library_decrypt( (string) file_get_contents( $part ) );
		$plain   = substr( $part, 0, -strlen( '.part' ) ) . '.plain';
		return is_string( $content ) && file_put_contents( $plain, $content ) === strlen( $content ) ? $plain : null;
	}

	/**
	 * Compare what was stored with what was read, as far as the place can tell.
	 *
	 * @param array<string,mixed> $stored Answer of the file store.
	 * @param string              $whole  File that was stored.
	 * @param string              $hash   Its SHA-256.
	 * @return array{storage:string,size:int,modified_at:string|null}|null What is there, or null when it is not the same.
	 */
	private function check( array $stored, string $whole, string $hash ): ?array {
		$key      = (string) $stored['source_value'];
		$size     = (int) $stored['size'];
		$plain    = ! $stored['is_encrypted'];
		$modified = null;
		if ( 'google_drive' === $stored['source_type'] ) {
			$file = $this->drive()->get_file_details( $key, 'id,size,md5Checksum,modifiedTime' );
			$md5  = is_wp_error( $file ) ? '' : (string) $file->getMd5Checksum();
			if ( is_wp_error( $file ) || (int) $file->getSize() !== $size || ( $plain && '' !== $md5 && ! hash_equals( (string) md5_file( $whole ), $md5 ) ) ) {
				return null;
			}
			$time    = strtotime( (string) $file->getModifiedTime() );
			$storage = 'google_drive';
		} elseif ( Free_Library_Local_Storage::is_bucket_reference( $key ) ) {
			// The storage has seen to the content.
			$found = $this->bucket()->stat( $key );
			if ( 'ok' !== $found['state'] || (int) $found['size'] !== $size ) {
				return null;
			}
			$time     = false;
			$modified = $found['modified_at'];
			$storage  = 'bucket';
		} else {
			$path = ( new Free_Library_Stored_File() )->server_path( $key );
			if ( is_wp_error( $path ) || (int) filesize( $path ) !== $size || ( $plain && hash_file( 'sha256', $path ) !== $hash ) ) {
				return null;
			}
			$time    = filemtime( $path );
			$storage = 'server';
		}
		if ( $plain && (int) filesize( $whole ) !== $size ) {
			return null;
		}
		return array(
			'storage'     => $storage,
			'size'        => $size,
			'modified_at' => false === $time ? $modified : gmdate( 'Y-m-d H:i:s', $time ),
		);
	}

	/**
	 * In one transaction, make every version that names the old file name the
	 * new one, and record both.
	 *
	 * @param array<string,mixed>       $row      Record of the old file.
	 * @param list<array<string,mixed>> $versions Versions as they were when the file was read.
	 * @param array<string,mixed>       $stored   Answer of the file store.
	 * @param array<string,mixed>       $kept     What check() found.
	 * @param array<string,bool>        $openness What openness() found.
	 * @param int                       $look     Number of the latest look.
	 * @return string `moved`, `again`, `stopped`, `move_storage_failed` or `unknown`.
	 */
	private function switch_versions( array $row, array $versions, array $stored, array $kept, array $openness, int $look ): string {
		if ( ! class_exists( 'Free_Library_Source_Copy_Store', false ) ) {
			require_once __DIR__ . '/class-free-library-source-copy-store.php';
		}
		$items = array_values( array_unique( array_map( 'intval', array_column( $versions, 'item_id' ) ) ) );
		sort( $items );
		$held = array();
		try {
			foreach ( $items as $item ) {
				if ( $item > 0 && true !== Free_Library_Media_Storage_Migration::acquire_item_storage_lock( $item ) ) {
					return 'again';
				}
				$held[] = $item;
			}
			$outcome = 'again';
			Free_Library_Stored_Files_Table::together(
				function ( int $connection ) use ( $row, $versions, $stored, $kept, $openness, $look, $items, &$outcome ): void {
					$files = Free_Library_Stored_Files_Table::name( 'stored_files' );
					$now   = Free_Library_Stored_Files_Table::rows( "SELECT * FROM %i WHERE id = %d AND state = 'present' AND moving_to = %s FOR UPDATE", $files, (int) $row['id'], (string) $row['moving_to'] );
					if ( ! $now ) {
						$outcome = 'stopped';
						return;
					}
					$marks = implode( ',', array_fill( 0, count( $items ), '%d' ) );
					Free_Library_Stored_Files_Table::rows( "SELECT id FROM %i WHERE id IN ({$marks}) ORDER BY id FOR UPDATE", Free_Library_Stored_Files_Table::name( 'items' ), ...$items );
					// The same versions, each as it was, and items that are as open as they were.
					if ( $this->naming( $row, true ) !== $versions || $this->openness( $versions ) !== $openness ) {
						return;
					}
					$this->rename( $versions, $stored, $openness['closed'], $connection );
					$this->record( $row, $versions, $stored, $kept, $openness['closed'], $look, $connection );
					$outcome = 'moved';
				}
			);
			return $outcome;
		} catch ( Throwable $error ) {
			// A commit that fails may still have been made: the versions say, once no other connection holds them.
			try {
				$marks = implode( ',', array_fill( 0, count( $versions ), '%d' ) );
				$now   = Free_Library_Stored_Files_Table::rows( "SELECT source_value FROM %i WHERE id IN ({$marks}) LOCK IN SHARE MODE", Free_Library_Stored_Files_Table::name( 'item_versions' ), ...array_map( 'intval', array_column( $versions, 'id' ) ) );
			} catch ( Throwable $unread ) {
				return 'unknown';
			}
			return in_array( $stored['source_value'], array_column( $now, 'source_value' ), true ) ? 'moved' : 'move_storage_failed';
		} finally {
			foreach ( $held as $item ) {
				if ( $item > 0 ) {
					Free_Library_Media_Storage_Migration::release_item_storage_lock( $item );
				}
			}
		}
	}

	/**
	 * Write the new file into the locked versions, as a copy from a source does.
	 * Only on this connection: on a new one the rows are not locked any more.
	 *
	 * @param list<array<string,mixed>> $versions   Versions.
	 * @param array<string,mixed>       $stored     New file.
	 * @param bool                      $private    Whether it is private.
	 * @param int                       $connection Number of the connection.
	 * @throws RuntimeException When one could not be written.
	 */
	private function rename( array $versions, array $stored, bool $private, int $connection ): void {
		$table = Free_Library_Stored_Files_Table::name( 'item_versions' );
		foreach ( $versions as $version ) {
			$changes = Free_Library_Source_Copy_Store::file_changes( $version, $stored, $private );
			$set     = array();
			foreach ( $changes as $column => $value ) {
				$set[] = $column . ( is_int( $value ) ? ' = %d' : ' = %s' );
			}
			$written = Free_Library_Stored_Files_Table::write( 'UPDATE %i SET ' . implode( ', ', $set ) . ' WHERE id = %d AND CONNECTION_ID() = %d', $table, ...array_merge( array_values( $changes ), array( (int) $version['id'], $connection ) ) );
			if ( 1 !== $written || is_wp_error( Free_Library_Version_TOC_Rebind::locked( (object) $version, $changes, $connection ) ) ) {
				throw new RuntimeException( 'A version could not be switched.' );
			}
		}
	}

	/**
	 * Record the new file with the uses of the switched versions, and the old
	 * one as moved. A look that is over keeps both as they are written here.
	 *
	 * @param array<string,mixed>       $row        Old record.
	 * @param list<array<string,mixed>> $versions   Versions.
	 * @param array<string,mixed>       $stored     New file.
	 * @param array<string,mixed>       $kept       What is there.
	 * @param bool                      $private    Whether it is private.
	 * @param int                       $look       Number of the latest look.
	 * @param int                       $connection Number of the connection.
	 * @throws RuntimeException When it is not the connection of the transaction any more.
	 */
	private function record( array $row, array $versions, array $stored, array $kept, bool $private, int $look, int $connection ): void {
		$files    = Free_Library_Stored_Files_Table::name( 'stored_files' );
		$uses     = Free_Library_Stored_Files_Table::name( 'stored_file_uses' );
		$key      = (string) $stored['source_value'];
		$relative = 'google_drive' === $kept['storage'] ? (string) $stored['name'] : (string) preg_replace( '#^(?:protected-local://|bucket://|free-library/)#', '', $key );
		$slash    = strrpos( $relative, '/' );
		$values   = array(
			'name'        => false === $slash ? $relative : substr( $relative, $slash + 1 ),
			'folder'      => false === $slash ? '' : substr( $relative, 0, $slash ),
			'size_bytes'  => $kept['size'],
			'visibility'  => $private || 'bucket' === $kept['storage'] ? 'private' : 'public',
			'modified_at' => $kept['modified_at'],
			'standing'    => 'used',
			'origin'      => 'library',
			'seen_look'   => $look,
			'listed_look' => $look,
			'checked_at'  => gmdate( 'Y-m-d H:i:s' ),
		);
		if ( 'google_drive' === $kept['storage'] ) {
			// Its folder is named by the next look.
			$values['folder'] = '';
		}
		Free_Library_Stored_Files_Table::save_files( array( Free_Library_Stored_Files_Table::file( $kept['storage'], $key, $values ) ), array_merge( array_keys( $values ), array( 'state' ) ) );
		$new   = Free_Library_Stored_Files_Table::ids( $kept['storage'], array( $key ) )[ $key ];
		$marks = implode( ',', array_fill( 0, count( $versions ), '%d' ) );
		$ids   = array_map( 'intval', array_column( $versions, 'id' ) );
		Free_Library_Stored_Files_Table::write( "UPDATE %i SET file_id = %d, look = %d WHERE file_id = %d AND role IN ('file', 'trash') AND version_id IN ({$marks}) AND CONNECTION_ID() = %d", $uses, $new, $look, (int) $row['id'], ...array_merge( $ids, array( $connection ) ) );
		Free_Library_Stored_Files_Table::write( "UPDATE %i SET standing = 'trash' WHERE id = %d AND id NOT IN (SELECT file_id FROM %i WHERE role = 'file')", $files, $new, $uses );
		$ended = Free_Library_Stored_Files_Table::write( "UPDATE %i SET moving_to = '', moving_by = 0, reason = 'moved', reason_table = '', standing = CASE WHEN id IN (SELECT file_id FROM %i WHERE role NOT IN ('original', 'leaving')) THEN 'used' ELSE 'unused' END WHERE id = %d AND CONNECTION_ID() = %d", $files, $uses, (int) $row['id'], $connection );
		if ( 1 !== $ended ) {
			throw new RuntimeException( 'The connection was lost.' );
		}
	}

	/**
	 * Why nothing can be moved to a place just now, or nothing.
	 *
	 * @param string $to Place.
	 */
	private function unusable( string $to ): string {
		if ( 'google_drive' === $to && ! $this->drive()->is_authorized() ) {
			return 'move_no_drive';
		}
		return 'bucket' === $to && '' !== $this->bucket()->unusable() ? 'move_no_bucket' : '';
	}

	/**
	 * The name the copy is stored under.
	 *
	 * @param object $version Version.
	 */
	private static function name( object $version ): string {
		// An upload that was encrypted on its way has the name of the encrypted file.
		$name = (string) preg_replace( '/\.enc$/i', '', (string) $version->original_filename );
		if ( '' === $name ) {
			$name = 'file-' . $version->id;
		}
		if ( '' === pathinfo( $name, PATHINFO_EXTENSION ) ) {
			$name .= '.' . strtolower( (string) $version->file_type );
		}
		return sanitize_file_name( $name );
	}

	/**
	 * Delete the working files of a record, but one.
	 *
	 * @param int    $id   Record, or 0 for those of every record.
	 * @param string $keep Working file to leave.
	 */
	private function clear( int $id, string $keep ): void {
		$folder = $this->folder( false );
		$found  = null === $folder ? array() : glob( $folder . ( $id > 0 ? $id : '*' ) . '-*' );
		foreach ( is_array( $found ) ? $found : array() as $file ) {
			if ( $file !== $keep ) {
				wp_delete_file( $file );
			}
		}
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
	 * What has come of the files asked for since nothing last waited.
	 *
	 * @return array{moved:int,kept:array<string,int>,tries:array<int,int>,storing?:array<int,int>}
	 */
	private static function state(): array {
		wp_cache_delete( self::OPTION, 'options' );
		$state = get_option( self::OPTION );
		return is_array( $state ) && isset( $state['moved'], $state['kept'], $state['tries'] ) ? $state : array(
			'moved' => 0,
			'kept'  => array(),
			'tries'   => array(),
			'storing' => array(),
		);
	}

	/**
	 * Store the state.
	 *
	 * @param array<string,mixed> $state State.
	 */
	private function save( array $state ): void {
		update_option( self::OPTION, $state, false );
	}

	/**
	 * Counts by reason as sentences.
	 *
	 * @param array<string,int> $counts Files by reason code.
	 * @return list<array{reason:string,files:int}>
	 */
	private static function sentences( array $counts ): array {
		$list = array();
		foreach ( $counts as $code => $files ) {
			$list[] = array(
				'reason' => Free_Library_Stored_File_Eligibility::sentence( (string) $code ),
				'files'  => (int) $files,
			);
		}
		return $list;
	}

	/** The working folder, ending in a slash. */
	private function folder( bool $create ): ?string {
		if ( isset( $this->ports['folder'] ) ) {
			return call_user_func( $this->ports['folder'], $create );
		}
		// The sites of a network share the private folder, and each clears up its own files.
		$folder = is_multisite() ? self::FOLDER . '/' . get_current_blog_id() : self::FOLDER;
		return ( new Free_Library_Local_Storage( false ) )->protected_folder( $folder, $create );
	}

	/** Free bytes on the disk, or null when that is not known. */
	private function free(): ?int {
		if ( isset( $this->ports['free'] ) ) {
			return call_user_func( $this->ports['free'] );
		}
		$path = $this->folder( true );
		$free = null !== $path && function_exists( 'disk_free_space' ) ? disk_free_space( $path ) : false;
		return false === $free ? null : (int) $free;
	}

	/** Now, in Unix seconds. */
	private function now(): float {
		return isset( $this->ports['clock'] ) ? (float) call_user_func( $this->ports['clock'] ) : microtime( true );
	}

	/**
	 * The Drive client.
	 *
	 * @return Free_Library_Google_Drive_API
	 */
	private function drive(): object {
		$this->ports['drive'] ??= Free_Library_Google_Drive_API::instance();
		return $this->ports['drive'];
	}

	/** The bucket storage. */
	private function bucket(): Free_Library_Bucket_Storage {
		$this->ports['bucket'] ??= new Free_Library_Bucket_Storage();
		return $this->ports['bucket'];
	}

	/** Where files are stored. */
	private function file_store(): Free_Library_File_Store {
		if ( ! class_exists( 'Free_Library_File_Store', false ) ) {
			require_once dirname( __DIR__ ) . '/services/class-free-library-file-store.php';
		}
		$this->ports['file_store'] ??= new Free_Library_File_Store( $this->drive(), $this->bucket() );
		return $this->ports['file_store'];
	}
}
