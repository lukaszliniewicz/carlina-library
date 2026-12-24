<?php
/**
 * What a reading app calls each of the Library's documents (ADR-0193).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Work out KOReader's fingerprint of stored EPUB and PDF files. Never while an
 * app waits: after a file has been sent, or from WordPress cron.
 */
final class Free_Library_Document_Fingerprints {
	const HOOK = 'free_library_document_fingerprints';
	// Files and seconds in one cron run.
	const BATCH   = 25;
	const SECONDS = 20;
	// A file that could not be read is left alone this long, in seconds.
	const RETRY = 86400;
	// The two marks of a failed read. A delivery may read what a cron run could
	// not, so it passes over the run's mark and leaves only its own alone.
	const FAILED          = '';
	const FAILED_DELIVERY = '-';
	// KOReader's util.partialMD5: up to twelve samples of 1,024 bytes.
	const OFFSETS = array( 0, 1024, 4096, 16384, 65536, 262144, 1048576, 4194304, 16777216, 67108864, 268435456, 1073741824 );
	const SAMPLE  = 1024;
	const FORMATS = array( 'epub', 'pdf' );
	// Files the Library sends itself; a `source_object` one is linked and stays in its source.
	const SOURCE_TYPES = array( 'local_file', 'media_library_id', 'google_drive', 'source_object' );
	// After a source has failed and only its files are left, in seconds.
	const SOURCE_PAUSE = 3600;
	// What of a version changes whenever its file, or whether it is one to recognise, may have changed.
	const VERSION_STATE = 'v.item_id, v.file_type, v.source_type, v.source_value, v.is_encrypted, v.readiness_status, v.version_role, v.source_metadata';
	// The same for a linked file: what was accepted and what the last scan saw.
	const LINK_STATE = 'l.revision, l.link_state, l.accepted_size_bytes, l.accepted_etag_fingerprint, o.size_bytes, o.modified_at, o.etag_fingerprint';

	/**
	 * Versions delivered by this request.
	 *
	 * @var array<int,int>
	 */
	private static array $delivered = array();

	/**
	 * Listen for the cron event and for the reasons to schedule it.
	 */
	public static function register_hooks(): void {
		add_action( 'free_library_document_fingerprints', array( self::class, 'run' ) );
		add_action( 'free_library_daily_gc', array( self::class, 'schedule' ), 10, 0 );
		add_action( 'add_option_free_library_reading_apps_enabled', array( self::class, 'schedule' ), 10, 0 );
		add_action( 'update_option_free_library_reading_apps_enabled', array( self::class, 'schedule' ), 10, 0 );
	}

	/**
	 * Ask for a cron run, unless one is due no later.
	 *
	 * @param int $at When; a minute from now if zero.
	 */
	public static function schedule( int $at = 0 ): void {
		if ( ! Free_Library_App_Access::enabled() ) {
			return;
		}
		$at   = $at > 0 ? $at : time() + 60;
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
	 * Recognise what is missing or stale, a few files at a time.
	 */
	public static function run(): void {
		global $wpdb;
		if ( ! Free_Library_App_Access::enabled() ) {
			return;
		}
		$deadline = time() + self::SECONDS;
		// Rows of versions that are gone, or that have moved out of the Library's keeping.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own tables.
		$wpdb->query(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The source types are spread into four of the six.
				'DELETE f FROM %i f LEFT JOIN %i v ON v.id = f.version_id WHERE v.id IS NULL OR v.source_type NOT IN (%s, %s, %s, %s)',
				self::table( 'document_fingerprints' ),
				self::table( 'item_versions' ),
				...self::SOURCE_TYPES
			)
		);
		// One failed read of a linked file stands for its whole source until the next run.
		$failed_sources = array();
		for ( $done = 0; $done < self::BATCH && time() < $deadline; $done++ ) {
			$next = self::waiting( $failed_sources );
			if ( null === $next ) {
				break;
			}
			if ( ! self::ensure( $next['version_id'] ) && $next['source_id'] > 0 ) {
				$failed_sources[] = $next['source_id'];
			}
		}

		if ( null !== self::waiting( $failed_sources ) ) {
			self::schedule();
			return;
		}
		if ( array() !== $failed_sources && null !== self::waiting() ) {
			self::schedule( time() + self::SOURCE_PAUSE );
			return;
		}
		$source = self::source_sql();
		// A failure for a file that can no longer be read is not tried again, so it asks for no run.
		$sql = 'SELECT MIN(f.made_at) FROM %i f INNER JOIN %i v ON v.id = f.version_id' . $source['joins'] . ' WHERE f.fingerprint IN (%s, %s) AND ' . $source['readable'];
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Fixed clauses and typed placeholders over the plugin's own tables.
		$failed = $wpdb->get_var( $wpdb->prepare( $sql, self::table( 'document_fingerprints' ), self::table( 'item_versions' ), self::FAILED, self::FAILED_DELIVERY ) );
		if ( null !== $failed ) {
			self::schedule( max( time() + 60, (int) $failed + self::RETRY ) );
		}
	}

	/**
	 * Note that a file is being sent, to recognise it once the response is out.
	 *
	 * @param int $version_id Version.
	 */
	public static function after_delivery( int $version_id ): void {
		if ( $version_id < 1 || ! Free_Library_App_Access::enabled() ) {
			return;
		}
		if ( array() === self::$delivered ) {
			add_action( 'shutdown', array( self::class, 'after_response' ) );
		}
		self::$delivered[ $version_id ] = $version_id;
	}

	/**
	 * Recognise what this request has sent. Nothing here can reach the answer.
	 */
	public static function after_response(): void {
		$delivered       = self::$delivered;
		self::$delivered = array();
		// A refused request has sent no file.
		if ( (int) http_response_code() >= 400 ) {
			return;
		}
		ignore_user_abort( true );
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		}
		foreach ( $delivered as $version_id ) {
			self::ensure( $version_id, true );
		}
	}

	/**
	 * Store the fingerprint of one version, if it is missing or stale.
	 *
	 * @param int  $version_id Version.
	 * @param bool $delivery   Whether the file has just been sent.
	 * @return bool False when the file was tried and could not be read, or its fingerprint not stored.
	 */
	public static function ensure( int $version_id, bool $delivery = false ): bool {
		global $wpdb;
		if ( ! Free_Library_App_Access::enabled() ) {
			return true;
		}
		try {
			$source = self::source_sql();
			$sql    = 'SELECT v.*, ' . $source['readable'] . ' AS readable, ' . $source['hash'] . ' AS current_hash, f.source_hash AS known_hash, f.fingerprint, f.made_at FROM %i v LEFT JOIN %i f ON f.version_id = v.id' . $source['joins'] . ' WHERE v.id = %d';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Fixed clauses and typed placeholders over the plugin's own tables.
			$version = $wpdb->get_row( $wpdb->prepare( $sql, self::table( 'item_versions' ), self::table( 'document_fingerprints' ), $version_id ) );
			// A file whose source was removed keeps what was made of it.
			if ( ! is_object( $version ) || ! $version->readable ) {
				return true;
			}
			// No fingerprint at all is a file that is not one to recognise.
			$left = self::FAILED_DELIVERY === $version->fingerprint || ( ! $delivery && self::FAILED === $version->fingerprint )
				? (int) $version->made_at > time() - self::RETRY
				: self::FAILED !== $version->fingerprint;
			if ( $version->known_hash === $version->current_hash && $left && ! self::rewritten( $version ) ) {
				return true;
			}
			$format = Free_Library_Document_Files::format_of( (string) $version->file_type, (string) $version->original_filename );
			if ( (int) $version->item_id < 1 || ! in_array( $format, self::FORMATS, true )
				|| ! in_array( $version->source_type, self::SOURCE_TYPES, true )
				|| ! Free_Library_Document_Files::is_offered( (array) $version ) ) {
				self::store( $version_id, null, (string) $version->current_hash );
				return true;
			}
			// Marked as failed first: a run that dies on this file must not start with it again.
			if ( ! self::store( $version_id, $delivery ? self::FAILED_DELIVERY : self::FAILED, (string) $version->current_hash ) ) {
				return false;
			}
			$fingerprint = self::of_version( $version );
			if ( '' !== $fingerprint ) {
				return self::store( $version_id, $fingerprint, (string) $version->current_hash );
			}
		} catch ( Throwable $error ) {
			error_log( 'Free Library: a document could not be recognised: ' . get_class( $error ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Operational failure with no content.
		}
		return false;
	}

	/**
	 * The fingerprint of a file on disk.
	 *
	 * @param string $path File.
	 * @return string MD5 in hex, or an empty string when the file cannot be read.
	 */
	public static function of_file( string $path ): string {
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return '';
		}
		$handle = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Twelve small samples of a possibly large file.
		if ( ! $handle ) {
			return '';
		}
		$fingerprint = self::sample(
			(int) filesize( $path ),
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- As above.
			static fn( int $offset, int $length ) => 0 === fseek( $handle, $offset ) ? fread( $handle, max( 1, $length ) ) : false
		);
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- As above.
		return $fingerprint;
	}

	/**
	 * MD5 over KOReader's samples; a sample past the end is left out.
	 *
	 * @param int                               $size Size of the file.
	 * @param callable(int,int):(string|false) $read Bytes at an offset.
	 * @return string MD5 in hex, or an empty string after a failed read.
	 */
	private static function sample( int $size, callable $read ): string {
		$hash  = hash_init( 'md5' );
		$until = time() + self::SECONDS;
		foreach ( self::OFFSETS as $offset ) {
			if ( $offset >= $size ) {
				break;
			}
			// A source this slow must not hold the run.
			if ( time() > $until ) {
				return '';
			}
			$length = min( self::SAMPLE, $size - $offset );
			$bytes  = $read( $offset, $length );
			if ( ! is_string( $bytes ) || strlen( $bytes ) !== $length ) {
				return '';
			}
			hash_update( $hash, $bytes );
		}
		return hash_final( $hash );
	}

	/**
	 * Read a stored version as it is sent out.
	 *
	 * @param object $version Version row.
	 * @return string Fingerprint, or an empty string when the file cannot be read.
	 */
	private static function of_version( object $version ): string {
		if ( 'source_object' === $version->source_type ) {
			return self::of_linked( $version );
		}
		if ( 1 === (int) $version->is_encrypted ) {
			$content = ( new Free_Library_REST_Downloads_Controller() )->decrypted_document( $version );
			return is_string( $content )
				? self::sample( strlen( $content ), static fn( int $offset, int $length ): string => substr( $content, $offset, $length ) )
				: '';
		}
		if ( 'google_drive' === $version->source_type ) {
			return self::of_drive( (string) $version->source_value );
		}
		if ( 'local_file' === $version->source_type && str_starts_with( (string) $version->source_value, 'bucket://' ) ) {
			return self::of_bucket( (string) $version->source_value );
		}
		$path = self::local_path( $version );
		return '' === $path ? '' : self::of_file( $path );
	}

	/**
	 * Sample a file in the bucket by byte ranges, without fetching the whole of it.
	 *
	 * @param string $reference Reference.
	 */
	private static function of_bucket( string $reference ): string {
		$file = ( new Free_Library_Bucket_Storage() )->open( $reference );
		if ( is_wp_error( $file ) ) {
			return '';
		}
		try {
			return self::sample( $file->size(), static fn( int $offset, int $length ) => self::range_of( $file, $offset, $length ) );
		} finally {
			$file->close();
		}
	}

	/**
	 * A range of an open file.
	 *
	 * @param Free_Library_Open_File $file   File.
	 * @param int                    $offset First byte.
	 * @param int                    $length Number of bytes.
	 * @return string|false
	 */
	private static function range_of( Free_Library_Open_File $file, int $offset, int $length ) {
		if ( null !== $file->ready( $offset, $length ) ) {
			return false;
		}
		$bytes = '';
		while ( strlen( $bytes ) < $length ) {
			$piece = $file->piece();
			if ( '' === $piece ) {
				break;
			}
			$bytes .= $piece;
		}
		return $bytes;
	}

	/**
	 * Where a file on this server lies.
	 *
	 * @param object $version Version row.
	 * @return string Path, or an empty string for a file kept elsewhere.
	 */
	private static function local_path( object $version ): string {
		if ( 'media_library_id' === $version->source_type ) {
			return (string) get_attached_file( (int) $version->source_value );
		}
		return 'local_file' === $version->source_type ? (string) ( new Free_Library_Local_Storage( false ) )->get_path( $version->source_value ) : '';
	}

	/**
	 * Whether a recognised file was written again in its place since. The
	 * database knows nothing of that.
	 *
	 * @param object $version Version row with its fingerprint's made_at.
	 */
	private static function rewritten( object $version ): bool {
		if ( empty( $version->fingerprint ) || self::FAILED_DELIVERY === $version->fingerprint ) {
			return false;
		}
		$path = self::local_path( $version );
		return '' !== $path && is_file( $path ) && (int) filemtime( $path ) > (int) $version->made_at;
	}

	/**
	 * Sample a linked file through the service that sends it, with the same
	 * checks. Only the samples are asked of the source.
	 *
	 * @param object $version Version row.
	 */
	private static function of_linked( object $version ): string {
		$opened = ( new Free_Library_Linked_File_Service() )->open( $version );
		if ( 'ok' !== $opened['state'] ) {
			return '';
		}
		$file = $opened['file'];
		try {
			return self::sample( $opened['size'], static fn( int $offset, int $length ) => self::range_of( $file, $offset, $length ) );
		} finally {
			$file->close();
		}
	}

	/**
	 * Sample a Drive file by byte ranges, without fetching the whole of it.
	 *
	 * @param string $file_id Drive file.
	 */
	private static function of_drive( string $file_id ): string {
		$api = Free_Library_Google_Drive_API::instance();
		if ( ! $api->is_authorized() ) {
			return '';
		}
		$details = $api->get_file_details( $file_id, 'size' );
		if ( is_wp_error( $details ) || ! is_object( $details ) || ! method_exists( $details, 'getSize' ) || (int) $details->getSize() < 1 ) {
			return '';
		}
		return self::sample(
			(int) $details->getSize(),
			static function ( int $offset, int $length ) use ( $api, $file_id ) {
				$download = $api->open_file_stream( $file_id, $offset, $offset + $length - 1 );
				if ( is_wp_error( $download ) || empty( $download['stream'] ) ) {
					return false;
				}
				$bytes = '';
				while ( strlen( $bytes ) < $length && ! $download['stream']->eof() ) {
					$piece = $download['stream']->read( $length - strlen( $bytes ) );
					if ( '' === $piece ) {
						break;
					}
					$bytes .= $piece;
				}
				return $bytes;
			}
		);
	}

	/**
	 * The next version that has no fingerprint yet, or a stale one.
	 *
	 * @param list<int> $except Sources to pass over.
	 * @return array{version_id:int,source_id:int}|null Source 0 for a file that is not linked.
	 */
	private static function waiting( array $except = array() ): ?array {
		global $wpdb;
		$source = self::source_sql();
		$format = Free_Library_Document_Files::sql_format_predicate( 'v' );
		$sql    = 'SELECT v.id, ' . $source['id'] . ' AS source_id FROM %i v LEFT JOIN %i f ON f.version_id = v.id' . $source['joins']
			. ' WHERE v.item_id > 0 AND v.source_type IN (%s, %s, %s, %s) AND ' . $source['readable'] . ' AND ' . $format['sql']
			. ' AND (f.version_id IS NULL OR f.source_hash <> ' . $source['hash'] . ' OR (f.fingerprint IN (%s, %s) AND f.made_at <= %d))'
			. ( array() === $except ? '' : ' AND COALESCE(' . $source['id'] . ', 0) NOT IN (' . implode( ',', array_fill( 0, count( $except ), '%d' ) ) . ')' )
			. ' ORDER BY v.id LIMIT 1';
		$values = array_merge(
			array( self::table( 'item_versions' ), self::table( 'document_fingerprints' ) ),
			self::SOURCE_TYPES,
			$format['query_params'],
			array( self::FAILED, self::FAILED_DELIVERY, time() - self::RETRY ),
			$except
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Fixed clauses and typed placeholders over the plugin's own tables.
		$row = $wpdb->get_row( $wpdb->prepare( $sql, ...$values ) );
		return is_object( $row ) ? array(
			'version_id' => (int) $row->id,
			'source_id'  => (int) $row->source_id,
		) : null;
	}

	/**
	 * For a query over fingerprints `f` and versions `v`: only fingerprints made
	 * from the file as it is now. The rest wait to be made again. A file whose
	 * source was removed cannot be made again, and an app may still hold it, so
	 * its fingerprint stands.
	 *
	 * @return array{joins:string,where:string}
	 */
	public static function current_sql(): array {
		$source = self::source_sql();
		return array(
			'joins' => $source['joins'],
			'where' => '( f.source_hash = ' . $source['hash'] . ' OR NOT ' . $source['readable'] . ' )',
		);
	}

	/**
	 * What the queries add for linked files, where the source tables exist.
	 *
	 * @return array{joins:string,hash:string,id:string,readable:string} `readable` is false for a linked file whose source is gone or going.
	 */
	private static function source_sql(): array {
		global $wpdb;
		$links  = $wpdb->prefix . 'free_library_source_links';
		$linked = false !== get_option( Free_Library_Source_Boundary_Migration::OPTION_NAME, false )
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A schema probe.
			&& null !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $links ) ) );
		if ( ! $linked ) {
			return array(
				'joins'    => '',
				'hash'     => 'SHA2(CONCAT_WS(\'|\', ' . self::VERSION_STATE . '), 256)',
				'id'       => '0',
				'readable' => '1 = 1',
			);
		}
		// Joined by number: the two tables' collations need not agree.
		return array(
			'joins'    => $wpdb->prepare( " LEFT JOIN %i l ON v.source_type = 'source_object' AND l.item_version_id = v.id LEFT JOIN %i o ON o.id = l.source_object_id LEFT JOIN %i s ON s.id = l.source_id", $links, $wpdb->prefix . 'free_library_source_objects', $wpdb->prefix . 'free_library_catalogue_sources' ),
			'hash'     => 'SHA2(CONCAT_WS(\'|\', ' . self::VERSION_STATE . ', ' . self::LINK_STATE . '), 256)',
			'id'       => 'l.source_id',
			'readable' => "( v.source_type <> 'source_object' OR COALESCE( s.readiness_state, 'quarantined' ) <> 'quarantined' )",
		);
	}

	/**
	 * Write one version's row.
	 *
	 * @param int         $version_id  Version.
	 * @param string|null $fingerprint MD5, a failure mark, or null where there is nothing to recognise.
	 * @param string      $source_hash What the row was made from.
	 * @return bool Whether it was written.
	 */
	private static function store( int $version_id, ?string $fingerprint, string $source_hash ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
		return false !== $wpdb->replace(
			self::table( 'document_fingerprints' ),
			array(
				'version_id'  => $version_id,
				'fingerprint' => $fingerprint,
				'source_hash' => $source_hash,
				'made_at'     => time(),
			),
			array( '%d', '%s', '%s', '%d' )
		);
	}

	/**
	 * One of the plugin's tables.
	 *
	 * @param string $name Logical name.
	 */
	private static function table( string $name ): string {
		return (string) Free_Library_Database::instance()->get_table_name( $name );
	}
}
