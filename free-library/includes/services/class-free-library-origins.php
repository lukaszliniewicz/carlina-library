<?php
/**
 * Where a file came from (ADR-0204).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One row for each arrival of a file, one for the details of an item that was
 * made from a source or a list, and one for each time details were taken from a
 * lookup later (ADR-0222). A row is written once and nothing changes it; it
 * is swept after its version or item has gone. What arrived before the records
 * were kept is looked up once, in the background, and marked as found later.
 */
final class Free_Library_Origins {
	const HOOK = 'free_library_origins';
	// Versions whose file is gone, so that each is asked about once.
	const UNANSWERED = 'free_library_origins_unanswered';
	// Files of one kind of storage in one run, seconds of work, ids remembered,
	// and refusals in a row after which a run leaves Google Drive alone.
	const BATCH      = 25;
	const SECONDS    = 20;
	const REMEMBERED = 5000;
	const REFUSALS   = 3;
	const ROUTES     = array( '', 'upload', 'agent', 'drive', 'source', 'list', 'lookup' );

	/**
	 * Whether files that arrive now are brought by an agent.
	 *
	 * @var bool
	 */
	private static bool $agent = false;

	/**
	 * Whether Google Drive refused again and again in this run.
	 *
	 * @var bool
	 */
	private bool $drive_refused = false;

	/**
	 * Run something on behalf of an agent; files that arrive meanwhile get the
	 * route `agent`. Nested calls and exceptions leave the mark as it was.
	 *
	 * @param callable $work What to run.
	 * @return mixed What it returns.
	 */
	public static function by_agent( callable $work ): mixed {
		$before      = self::$agent;
		self::$agent = true;
		try {
			return $work();
		} finally {
			self::$agent = $before;
		}
	}

	/**
	 * Keep where a file came from. A version that has a record keeps it and
	 * nothing is written, unless $again. An arrival may still follow what was
	 * only found later. Joins the caller's transaction if there is one.
	 *
	 * @param int                 $version_id Version the file became.
	 * @param array<string,mixed> $origin     Route, name, and as far as known place, user_id, size_bytes, content_hash, facts, found_later.
	 * @param bool                $again      Whether another arrival is added to a version that has a record.
	 * @return bool False when nothing could be written.
	 */
	public static function record_file( int $version_id, array $origin, bool $again = false ): bool {
		if ( self::$agent && 'upload' === ( $origin['route'] ?? '' ) ) {
			$origin['route'] = 'agent';
		}
		return self::write( 'version_id', $version_id, $origin, $again );
	}

	/**
	 * Keep where the details of an item came from when it was made. One per item.
	 *
	 * @param int                 $item_id Item.
	 * @param array<string,mixed> $origin  Route (`source` or `list`), place, name, user_id, facts (fields, lookups, marks).
	 * @return bool False when nothing could be written.
	 */
	public static function record_details( int $item_id, array $origin ): bool {
		return self::write( 'item_id', $item_id, $origin, false );
	}

	/**
	 * Keep that somebody took details from a catalogue on the web. As often as it happens.
	 *
	 * @param int                 $item_id Item.
	 * @param array<string,mixed> $facts   Fields, lookups, and for each field its provider and the mark of the value saved.
	 * @return bool False when nothing could be written.
	 */
	public static function record_taken( int $item_id, array $facts ): bool {
		return self::write(
			'item_id',
			$item_id,
			array(
				'route' => 'lookup',
				'facts' => $facts,
			),
			true
		);
	}

	/**
	 * Every record of an item's details, the newest first.
	 *
	 * @param int $item_id Item.
	 * @return list<array<string,mixed>>|null Null when they could not be read.
	 */
	public static function of_details( int $item_id ): ?array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnsupportedIdentifierPlaceholder -- The plugin's own table, read for an editor.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE item_id = %d ORDER BY id DESC', self::table( 'origins' ), $item_id ), ARRAY_A );
		return is_array( $rows ) && '' === (string) $wpdb->last_error ? array_map( array( self::class, 'answer' ), array_values( $rows ) ) : null;
	}

	/**
	 * The newest record of each version and the one of the item, as the editor's
	 * read shows them.
	 *
	 * @param int        $item_id     Item.
	 * @param array<int> $version_ids Its versions.
	 * @return array{details:?array<string,mixed>,files:array<int,array<string,mixed>>}|null Null when they could not be read.
	 */
	public static function of_item( int $item_id, array $version_ids ): ?array {
		global $wpdb;
		try {
			$ids   = array_values( array_map( 'intval', $version_ids ) );
			$where = 'item_id = %d' . ( $ids ? ' OR version_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')' : '' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Placeholders only, over the plugin's own table.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE {$where} ORDER BY id", self::table( 'origins' ), $item_id, ...$ids ), ARRAY_A );
			if ( ! is_array( $rows ) || '' !== (string) $wpdb->last_error ) {
				return null;
			}
			$found = array(
				'details' => null,
				'files'   => array(),
			);
			foreach ( $rows as $row ) {
				if ( null === $row['version_id'] ) {
					// What was taken from a lookup later is told where each detail is (ADR-0222).
					$found['details'] = 'lookup' === $row['route'] ? $found['details'] : self::answer( $row );
				} else {
					$found['files'][ (int) $row['version_id'] ] = self::answer( $row );
				}
			}
			return $found;
		} catch ( Throwable $error ) {
			return null;
		}
	}

	/**
	 * Listen for the cron event and the daily housekeeping.
	 */
	public static function register_hooks(): void {
		add_action( 'free_library_origins', array( self::class, 'run' ), 10, 0 );
		add_action( 'free_library_daily_gc', array( self::class, 'run' ), 10, 0 );
	}

	/** Whether the table is there. */
	public static function exists(): bool {
		global $wpdb;
		$table = self::table( 'origins' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Asked once in an upgrade.
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * Ask for a run, unless one is waiting.
	 *
	 * @param int $after Seconds from now.
	 */
	public static function schedule( int $after = MINUTE_IN_SECONDS ): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time() + $after, self::HOOK );
		}
	}

	/**
	 * Sweep the records of what is gone, look back at a batch of older files, and
	 * come back while some are left and the last run got somewhere. When Google
	 * Drive refuses, the next run waits for an hour.
	 */
	public static function run(): void {
		try {
			self::sweep();
			$look   = new self();
			$result = $look->look_back( self::BATCH );
			if ( ! is_wp_error( $result ) && $result['done'] > 0 && $result['left'] > 0 ) {
				self::schedule( $look->drive_refused ? HOUR_IN_SECONDS : MINUTE_IN_SECONDS );
			}
		} catch ( Throwable $error ) {
			self::log( 'the run failed: ' . get_class( $error ) );
		}
	}

	/**
	 * Record what is known of files that came before there were records: those
	 * that are ready, on Google Drive or on this server, older than an hour and
	 * without a record, oldest first. A file that is gone is not asked about again.
	 *
	 * @param int $limit Most files to handle.
	 * @return array{done:int,left:int}|WP_Error
	 */
	public function look_back( int $limit = 25 ): array|WP_Error {
		$until      = time() + self::SECONDS;
		$stored     = get_option( 'free_library_origins_unanswered', array() );
		$unanswered = is_array( $stored ) ? array_values( array_map( 'intval', $stored ) ) : array();
		$drive      = null;
		if ( class_exists( 'Free_Library_Google_Drive_API' ) ) {
			$api   = Free_Library_Google_Drive_API::instance();
			$drive = $api->is_authorized() ? $api : null;
		}

		// A batch of each kind, so that Drive files cannot hold back the others.
		$total = 0;
		$next  = array();
		foreach ( array( 'google_drive', 'local_file' ) as $kind ) {
			$count = $this->unrecorded( $kind, $unanswered, 0 );
			$rows  = 'google_drive' === $kind && ! $drive ? array() : $this->unrecorded( $kind, $unanswered, max( 0, $limit ) );
			if ( null === $count || null === $rows ) {
				return $this->unavailable();
			}
			$total += (int) $count[0]['total'];
			foreach ( $rows as $row ) {
				$next[ (int) $row['id'] ] = $row;
			}
		}
		ksort( $next );

		$done    = 0;
		$failed  = 0;
		$refused = 0;
		$asked   = array();
		foreach ( $next as $id => $version ) {
			if ( $done >= $limit || time() >= $until ) {
				break;
			}
			if ( 'google_drive' === $version['source_type'] ) {
				if ( ! $drive ) {
					continue;
				}
				$file_id = (string) $version['source_value'];
				// Several versions may hold one file.
				if ( ! array_key_exists( $file_id, $asked ) ) {
					$asked[ $file_id ] = $this->from_drive( $drive, $file_id );
					$refused           = is_wp_error( $asked[ $file_id ] ) ? $refused + 1 : 0;
				}
				$origin = $asked[ $file_id ];
				if ( is_wp_error( $origin ) ) {
					// One file may always be refused. After a few it is Google Drive that does not answer.
					if ( $refused >= self::REFUSALS ) {
						$drive               = null;
						$this->drive_refused = true;
						self::log( 'Google Drive did not answer; older files there wait for a later run.' );
					}
					continue;
				}
				if ( null !== $origin && 1 === (int) $version['is_encrypted'] ) {
					$origin = self::as_stored( $origin );
				}
			} else {
				$origin = $this->from_server( (string) $version['source_value'], 1 === (int) $version['is_encrypted'] );
				if ( false === $origin ) {
					// It is there and cannot be read today. A later run tries again.
					continue;
				}
			}
			if ( null === $origin ) {
				// With the list full, forgetting one to remember another gets nowhere.
				$done += count( $unanswered ) < self::REMEMBERED ? 1 : 0;

				$unanswered[] = $id;
				continue;
			}
			if ( self::record_file( $id, $origin + array( 'found_later' => true, 'user_id' => 0 ) ) ) {
				++$done;
			} else {
				++$failed;
			}
		}
		$unanswered = array_slice( $unanswered, -self::REMEMBERED );
		if ( $unanswered !== $stored && ( $unanswered || false !== get_option( self::UNANSWERED, false ) ) ) {
			update_option( self::UNANSWERED, $unanswered, false );
		}
		return 0 === $done && $failed > 0 ? $this->unavailable() : array(
			'done' => $done,
			'left' => max( 0, $total - $done ),
		);
	}

	/**
	 * Drop the records of versions and items that are gone, and forget those
	 * versions.
	 */
	private static function sweep(): void {
		global $wpdb;
		$origins  = self::table( 'origins' );
		$versions = self::table( 'item_versions' );
		// Read first: a statement that writes and names the versions or items
		// would discard the public cache although no page changes.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own tables.
		$gone = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE ( version_id IS NOT NULL AND version_id NOT IN (SELECT id FROM %i) ) OR ( item_id IS NOT NULL AND item_id NOT IN (SELECT id FROM %i) ) LIMIT 500', $origins, $versions, self::table( 'items' ) ) );
		if ( '' === (string) $wpdb->last_error && $gone ) {
			$marks = implode( ',', array_fill( 0, count( $gone ), '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Placeholders only, over the plugin's own table.
			$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id IN ({$marks})", $origins, ...$gone ) );
		}

		$unanswered = get_option( self::UNANSWERED, array() );
		if ( ! is_array( $unanswered ) || ! $unanswered ) {
			return;
		}
		$marks = implode( ',', array_fill( 0, count( $unanswered ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Placeholders only, over the plugin's own table.
		$there = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE id IN ({$marks})", $versions, ...array_values( $unanswered ) ) );
		if ( '' === (string) $wpdb->last_error && count( $there ) < count( $unanswered ) ) {
			update_option( self::UNANSWERED, array_values( array_map( 'intval', $there ) ), false );
		}
	}

	/**
	 * Versions of one kind of storage that have no record, or how many there are.
	 *
	 * @param string    $kind       Source type.
	 * @param list<int> $unanswered Versions not to be asked about.
	 * @param int       $limit      Most rows, or 0 for their number.
	 * @return list<array<string,mixed>>|null Null when they could not be read.
	 */
	private function unrecorded( string $kind, array $unanswered, int $limit ): ?array {
		global $wpdb;
		$sql    = 'SELECT ' . ( $limit ? 'v.id, v.source_type, v.source_value, v.is_encrypted' : 'COUNT(*) AS total' )
			. ' FROM %i v LEFT JOIN %i o ON o.version_id = v.id WHERE o.id IS NULL AND v.readiness_status = %s'
			. ' AND v.source_type = %s AND v.source_value NOT LIKE %s AND v.date_created < %s';
		$values = array(
			self::table( 'item_versions' ),
			self::table( 'origins' ),
			'ready',
			$kind,
			// Files in a bucket get no look.
			$wpdb->esc_like( 'bucket://' ) . '%',
			// Versions are dated in the site's time.
			wp_date( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ),
		);
		if ( $unanswered ) {
			$sql .= ' AND v.id NOT IN (' . implode( ',', array_fill( 0, count( $unanswered ), '%d' ) ) . ')';
			array_push( $values, ...$unanswered );
		}
		if ( $limit ) {
			$sql     .= ' ORDER BY v.id LIMIT %d';
			$values[] = $limit;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Fixed clauses and typed placeholders over the plugin's own tables.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$values ), ARRAY_A );
		return is_array( $rows ) && '' === (string) $wpdb->last_error ? $rows : null;
	}

	/**
	 * What Google Drive remembers about a file.
	 *
	 * @param Free_Library_Google_Drive_API $api     Authorized Drive API.
	 * @param string                        $file_id Drive's ID of the file.
	 * @return array<string,mixed>|WP_Error|null Null when the file is gone, an error when Drive did not answer.
	 */
	private function from_drive( $api, string $file_id ): array|WP_Error|null {
		$gone = false;
		$file = $api->get_file_details( $file_id, 'id,name,mimeType,size,trashed,originalFilename,createdTime,md5Checksum,sha256Checksum', $gone );
		if ( $gone ) {
			return null;
		}
		if ( is_wp_error( $file ) || ! is_object( $file ) ) {
			return $this->unavailable();
		}
		if ( $file->getTrashed() ) {
			return null;
		}
		$sha = (string) $file->getSha256Checksum();
		return array(
			'route'        => '',
			'name'         => (string) $file->getOriginalFilename(),
			'size_bytes'   => $file->getSize(),
			'content_hash' => '' === $sha ? null : 'sha256:' . strtolower( $sha ),
			'facts'        => array(
				'drive' => array(
					'name'        => (string) $file->getName(),
					'uploaded_as' => (string) $file->getOriginalFilename(),
					'created'     => (string) $file->getCreatedTime(),
					'md5'         => (string) $file->getMd5Checksum(),
					'type'        => (string) $file->getMimeType(),
				),
			),
		);
	}

	/**
	 * Drive holds an encrypted file: its size and hash are not those of what came.
	 *
	 * @param array<string,mixed> $origin Origin as Drive's facts give it.
	 * @return array<string,mixed>
	 */
	private static function as_stored( array $origin ): array {
		$origin['name']                 = (string) preg_replace( '/\.enc$/', '', (string) $origin['name'] );
		$origin['facts']['stored_hash'] = $origin['content_hash'];
		unset( $origin['content_hash'], $origin['size_bytes'] );
		return $origin;
	}

	/**
	 * What can be said about a file on this server. Its name is not known.
	 *
	 * @param string $reference Stored reference.
	 * @param bool   $encrypted Whether it is stored encrypted.
	 * @return array<string,mixed>|false|null Null when the file is not there, false when it cannot be read.
	 */
	private function from_server( string $reference, bool $encrypted ): array|false|null {
		$path = ( new Free_Library_Local_Storage( false ) )->get_path( $reference );
		if ( ! $path || ! is_file( $path ) ) {
			return null;
		}
		$hash = is_readable( $path ) ? hash_file( 'sha256', $path ) : false;
		if ( false === $hash ) {
			return false;
		}
		return $encrypted
			? array( 'route' => '', 'name' => '', 'facts' => array( 'stored_hash' => 'sha256:' . $hash ) )
			: array( 'route' => '', 'name' => '', 'size_bytes' => filesize( $path ), 'content_hash' => 'sha256:' . $hash );
	}

	/**
	 * Insert a row. The check for an earlier one and the insert are one statement.
	 *
	 * @param 'version_id'|'item_id' $column What the row is about.
	 * @param int                    $id     Version or item.
	 * @param array<string,mixed>    $origin Origin as the caller knows it.
	 * @param bool                   $again  Whether a row may follow an earlier one.
	 */
	private static function write( string $column, int $id, array $origin, bool $again ): bool {
		global $wpdb;
		try {
			if ( $id < 1 ) {
				return false;
			}
			$route = $origin['route'] ?? '';
			if ( ! in_array( $route, self::ROUTES, true ) ) {
				self::log( 'an unknown route was left out' );
				$route = '';
			}
			$size = $origin['size_bytes'] ?? null;
			if ( null !== $size && ! ( is_int( $size ) && $size >= 0 ) && ! ( is_string( $size ) && ctype_digit( $size ) ) ) {
				self::log( 'an invalid size was left out' );
				$size = null;
			}
			$hash = $origin['content_hash'] ?? null;
			if ( null !== $hash && ! self::is_hash( $hash ) ) {
				self::log( 'an invalid hash was left out' );
				$hash = null;
			}
			$facts = self::facts( $origin['facts'] ?? array() );
			$row   = array(
				$column        => $id,
				'route'        => $route,
				'place'        => self::text( $origin['place'] ?? '', 255 ),
				'name'         => self::text( $origin['name'] ?? '', 512 ),
				'user_id'      => (int) ( $origin['user_id'] ?? get_current_user_id() ),
				'arrived_at'   => gmdate( 'Y-m-d H:i:s' ),
				'size_bytes'   => null === $size ? null : (int) $size,
				'content_hash' => $hash,
				'facts'        => $facts ? wp_json_encode( $facts, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE ) : null,
				'found_later'  => empty( $origin['found_later'] ) ? 0 : 1,
			);

			$table  = self::table( 'origins' );
			$values = array( $table );
			$marks  = array();
			foreach ( $row as $value ) {
				if ( null === $value ) {
					$marks[] = 'NULL';
					continue;
				}
				$marks[]  = is_int( $value ) ? '%d' : '%s';
				$values[] = $value;
			}
			$sql = 'INSERT INTO %i (' . implode( ', ', array_keys( $row ) ) . ') SELECT ' . implode( ', ', $marks );
			if ( ! $again ) {
				$sql .= " FROM (SELECT 1 AS one) AS arrival WHERE NOT EXISTS (SELECT 1 FROM %i WHERE {$column} = %d"
					. ( $row['found_later'] ? ')' : ' AND found_later = 0)' );
				array_push( $values, $table, $id );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Fixed column names and typed placeholders over the plugin's own table.
			return false !== $wpdb->query( $wpdb->prepare( $sql, $values ) );
		} catch ( Throwable $error ) {
			self::log( 'a record could not be written: ' . get_class( $error ) );
			return false;
		}
	}

	/**
	 * A name as it came: without control characters and cut to fit, else as it is.
	 *
	 * @param mixed $value  Text.
	 * @param int   $length Most characters.
	 */
	private static function text( mixed $value, int $length ): string {
		$value = is_scalar( $value ) ? (string) $value : '';
		$value = function_exists( 'mb_scrub' ) ? mb_scrub( $value, 'UTF-8' ) : wp_check_invalid_utf8( $value, true );
		return mb_substr( (string) preg_replace( '/\p{Cc}+/u', '', $value ), 0, $length, 'UTF-8' );
	}

	/**
	 * Whether this is a hash that names its method.
	 *
	 * @param mixed $value Value.
	 */
	private static function is_hash( mixed $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^(?:sha256:[0-9a-f]{64}|xxh128:[0-9a-f]{32})$/D', $value );
	}

	/**
	 * The facts that may be kept. What is empty is left out; what is wrong is
	 * left out and logged.
	 *
	 * @param mixed $facts Facts as the caller gives them.
	 * @return array<string,mixed>
	 */
	private static function facts( mixed $facts ): array {
		$kept = array();
		foreach ( is_array( $facts ) ? $facts : array() as $key => $value ) {
			if ( 'drive' === $key && is_array( $value ) ) {
				$known = array_intersect_key( $value, array_flip( array( 'name', 'uploaded_as', 'created', 'md5', 'type' ) ) );
				$value = array_filter( $known, static fn( $part ): bool => is_string( $part ) && '' !== $part );
			}
			if ( null === $value || '' === $value || array() === $value ) {
				continue;
			}
			$valid = match ( $key ) {
				'drive'              => is_array( $value ),
				'folder', 'modified' => is_string( $value ),
				'fields', 'providers', 'marks' => is_array( $value ) && $value === array_filter( $value, 'is_string' ),
				'lookups'            => is_array( $value ) && array_is_list( $value )
					&& $value === array_filter( $value, static fn( $lookup ): bool => isset( $lookup['provider'], $lookup['at'] ) && is_string( $lookup['provider'] ) && is_string( $lookup['at'] ) ),
				'stored_hash'        => self::is_hash( $value ),
				default              => false,
			};
			if ( $valid ) {
				$kept[ $key ] = $value;
			} else {
				self::log( 'a fact was left out: ' . sanitize_key( (string) $key ) );
			}
		}
		return $kept;
	}

	/**
	 * A row as the editor's read shows it.
	 *
	 * @param array<string,mixed> $row Row.
	 * @return array<string,mixed>
	 */
	private static function answer( array $row ): array {
		$by = null;
		if ( (int) $row['user_id'] > 0 ) {
			$user = get_userdata( (int) $row['user_id'] );
			$by   = array(
				'id'   => (int) $row['user_id'],
				'name' => $user ? (string) $user->display_name : '',
			);
		}
		$record = array(
			'route'       => (string) $row['route'],
			'place'       => (string) $row['place'],
			'name'        => (string) $row['name'],
			'by'          => $by,
			'at'          => str_replace( ' ', 'T', (string) $row['arrived_at'] ) . 'Z',
			'found_later' => (bool) (int) $row['found_later'],
		);
		if ( null !== $row['size_bytes'] ) {
			$record['size'] = (int) $row['size_bytes'];
		}
		if ( null !== $row['content_hash'] ) {
			$record['content_hash'] = (string) $row['content_hash'];
		}
		$facts = json_decode( (string) $row['facts'], true );
		return $record + ( is_array( $facts ) ? $facts : array() );
	}

	/**
	 * One of the plugin's tables.
	 *
	 * @param string $name Logical name.
	 */
	private static function table( string $name ): string {
		return (string) Free_Library_Database::instance()->get_table_name( $name );
	}

	/**
	 * Note what went wrong, without names or contents.
	 *
	 * @param string $what What.
	 */
	private static function log( string $what ): void {
		error_log( 'Free Library origins: ' . $what ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Operational failure with no content.
	}

	/**
	 * A failed read or write.
	 */
	private function unavailable(): WP_Error {
		return new WP_Error( 'origins_unavailable', __( 'The records of where files came from are temporarily unavailable.', 'free-library' ), array( 'status' => 503 ) );
	}
}
