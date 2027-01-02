<?php
/**
 * World of the tests of copying into the Library: the real link, copy, removal
 * and reconciliation stores and the real linked-file service over real files.
 * The database is SQLite, or a throwaway MySQL or MariaDB named by
 * FL_COPY_DB_HOST, FL_COPY_DB_PORT, FL_COPY_DB_NAME and FL_COPY_DB_PASSWORD
 * with the plugin's own schema of the source tables. Not a test of its own.
 *
 * @package FreeLibraryTests
 */

// phpcs:disable WordPress.Files.FileName, Squiz.Commenting, Generic.Commenting, Universal.Files, Generic.Files -- Standalone contract doubles, not shipped code.

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
define( 'ARRAY_A', 'ARRAY_A' );

final class WP_Error {
	public function __construct( public string $code = '', public string $message = '', public array $data = array() ) {}
	public function get_error_code(): string {
		return $this->code;
	}
	public function get_error_message(): string {
		return $this->message;
	}
	public function get_error_data(): array {
		return $this->data;
	}
}
function is_wp_error( mixed $value ): bool {
	return $value instanceof WP_Error;
}
function __( string $text, string $domain = '' ): string {
	return $text;
}
function get_option( string $name, mixed $fallback = false ): mixed {
	return array_key_exists( $name, $GLOBALS['copy_options'] ) ? $GLOBALS['copy_options'][ $name ] : $fallback;
}
function update_option( string $name, mixed $value, mixed $autoload = null ): bool {
	$GLOBALS['copy_options'][ $name ] = $value;
	return true;
}
function wp_cache_delete( string $key, string $group = '' ): bool {
	return true;
}
function wp_delete_file( string $path ): void {
	@unlink( $path );
}
function is_multisite(): bool {
	return false;
}
function wp_json_encode( mixed $value, int $flags = 0 ): string|false {
	return json_encode( $value, $flags );
}
function get_transient( string $key ): mixed {
	return $GLOBALS['copy_transients'][ $key ] ?? false;
}
function set_transient( string $key, mixed $value, int $ttl = 0 ): bool {
	$GLOBALS['copy_transients'][ $key ] = $value;
	return true;
}
function delete_transient( string $key ): bool {
	unset( $GLOBALS['copy_transients'][ $key ] );
	return true;
}
function sanitize_file_name( string $name ): string {
	return preg_replace( '/[^A-Za-z0-9._-]+/', '-', $name );
}
function wp_check_filetype( string $name ): array {
	return array( 'type' => str_ends_with( $name, '.pdf' ) ? 'application/pdf' : false );
}
function free_library_should_encrypt( string $type, int $size, string $name ): bool {
	return $GLOBALS['copy_encrypt'];
}
function free_library_bump_public_cache_version(): void {
	++$GLOBALS['copy_bumps'];
}
$GLOBALS['copy_options'] = array();
$GLOBALS['copy_encrypt'] = false;
$GLOBALS['copy_bumps']   = 0;

/** The table of contents owner, with the identity the real one takes a fingerprint of. */
final class Free_Library_Version_TOC_Service {
	public function readiness(): array {
		return array( 'ready' => true );
	}
	public function table_name(): string {
		return 'wp_free_library_version_tocs';
	}
	public function source_fingerprint( mixed $version ): string {
		$version = (array) $version;
		return hash( 'sha256', implode( '|', array( (int) $version['id'], (string) $version['source_type'], (string) $version['source_value'], (string) $version['source_hash'], (int) $version['is_encrypted'], (string) $version['file_type'], (string) $version['original_filename'] ) ) );
	}
}

$copy_includes = dirname( __DIR__, 2 ) . '/free-library/includes/';
foreach ( array(
	'core/class-free-library-source-canonical-json',
	'core/class-free-library-local-mount-scan-enumerator',
	'core/class-free-library-source-roots-reader',
	'core/class-free-library-source-file-reader',
	'core/class-free-library-transaction-state',
	'core/class-free-library-source-link-store',
	'core/class-free-library-source-copy-store',
	'core/class-free-library-source-copy-runs',
	'core/class-free-library-source-removal-store',
	'core/class-free-library-source-reconciliation-store',
	'core/class-free-library-source-object-analysis-store',
	'services/class-free-library-source-draft-service',
	'services/interface-free-library-open-file',
	'services/class-free-library-linked-file-service',
	'services/class-free-library-copy-into-library',
	'services/class-free-library-source-copying',
) as $copy_file ) {
	require_once $copy_includes . $copy_file . '.php';
}

/** A wpdb over SQLite or over a server. Both run the same statements. */
final class Copy_WPDB {
	public string $prefix     = 'wp_';
	public string $last_error = '';
	public int $insert_id     = 0;
	/** Text of the next statement to fail. */
	public string $fail       = '';
	public bool $fail_commit  = false;
	/** The next way back fails. */
	public bool $fail_rollback = false;
	/** Whether the commit happens and the answer is lost. */
	public bool $lose_commit  = false;
	/** Whether the connection is lost before the commit, which is then repeated on a new one. */
	public bool $reconnect    = false;
	/** Part of the statement before which the connection is lost; it is then repeated on a new one, as WordPress does. */
	public string $lose_at    = '';
	public object $dbh;
	public ?SQLite3 $lite     = null;
	public ?mysqli $server    = null;
	/** @var array<string,string> */
	private array $prepared = array();
	private bool $open      = false;

	public function __construct() {
		$this->dbh = (object) array( 'thread_id' => 1 );
		$host      = getenv( 'FL_COPY_DB_HOST' );
		if ( false === $host ) {
			$this->lite = new SQLite3( ':memory:' );
			$this->lite->enableExceptions( true );
			return;
		}
		mysqli_report( MYSQLI_REPORT_OFF );
		$this->server = new mysqli( $host, 'root', (string) getenv( 'FL_COPY_DB_PASSWORD' ), (string) getenv( 'FL_COPY_DB_NAME' ), (int) getenv( 'FL_COPY_DB_PORT' ) );
		if ( $this->server->connect_errno ) {
			throw new RuntimeException( 'no database: ' . $this->server->connect_error );
		}
		$this->server->set_charset( 'utf8mb4' );
	}

	public function get_charset_collate(): string {
		return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
	}

	public function suppress_errors( bool $suppress = true ): bool {
		return false;
	}

	public function prepare( string $query, mixed ...$args ): string {
		$args  = 1 === count( $args ) && is_array( $args[0] ) ? $args[0] : $args;
		$index = 0;
		$sql   = preg_replace_callback(
			'/%[dsi]/',
			function ( array $found ) use ( $args, &$index ): string {
				$value = $args[ $index++ ];
				if ( '%i' === $found[0] ) {
					return (string) $value;
				}
				if ( '%d' === $found[0] ) {
					return (string) (int) $value;
				}
				return "'" . ( $this->server ? $this->server->real_escape_string( (string) $value ) : SQLite3::escapeString( (string) $value ) ) . "'";
			},
			$query
		);
		$token                    = 'prepared_' . count( $this->prepared );
		$this->prepared[ $token ] = $sql;
		return $token;
	}

	public function query( string $query ): int|bool {
		$sql              = $this->prepared[ $query ] ?? $query;
		$this->last_error = '';
		if ( '' !== $this->fail && str_contains( $sql, $this->fail ) ) {
			$this->fail       = '';
			$this->last_error = 'injected';
			return false;
		}
		if ( '' !== $this->lose_at && str_contains( $sql, $this->lose_at ) ) {
			$this->lose_at = '';
			$this->run( 'ROLLBACK' );
			$this->open = false;
			$this->dbh  = (object) array( 'thread_id' => $this->dbh->thread_id + 1 );
		}
		if ( $this->fail_rollback && str_starts_with( $sql, 'ROLLBACK' ) ) {
			$this->fail_rollback = false;
			$this->last_error    = 'rollback failed';
			return false;
		}
		if ( str_starts_with( $sql, 'COMMIT' ) ) {
			if ( $this->reconnect ) {
				$this->reconnect = false;
				$this->run( 'ROLLBACK' );
				$this->open = false;
				$this->dbh  = (object) array( 'thread_id' => $this->dbh->thread_id + 1 );
				return 0;
			}
			if ( $this->fail_commit ) {
				$this->fail_commit = false;
				$this->last_error  = 'commit failed';
				return false;
			}
			$this->run( $this->lite ? 'COMMIT' : $sql );
			$this->open = false;
			if ( $this->lose_commit ) {
				$this->lose_commit = false;
				$this->last_error  = 'the answer was lost';
				return false;
			}
			return 0;
		}
		if ( $this->lite ) {
			if ( str_starts_with( $sql, 'SAVEPOINT ' ) ) {
				return 0;
			}
			if ( str_starts_with( $sql, 'RELEASE SAVEPOINT ' ) ) {
				if ( $this->open ) {
					return 0;
				}
				$this->last_error = 'SAVEPOINT does not exist';
				return false;
			}
			if ( 'START TRANSACTION' === $sql ) {
				$this->open = true;
				$sql        = 'BEGIN';
			}
			if ( str_starts_with( $sql, 'ROLLBACK' ) ) {
				if ( ! $this->open ) {
					return 0;
				}
				$this->open = false;
				$sql        = 'ROLLBACK';
			}
		}
		return $this->run( $sql );
	}

	private function run( string $sql ): int|bool {
		$sql = str_replace( 'CONNECTION_ID()', (string) $this->dbh->thread_id, $sql );
		if ( $this->lite ) {
			$this->lite->exec( str_replace( ' FOR UPDATE', '', $sql ) );
			$this->insert_id = $this->lite->lastInsertRowID();
			return $this->lite->changes();
		}
		$result = $this->server->query( $sql );
		if ( false === $result ) {
			$this->last_error = $this->server->error;
			return false;
		}
		if ( $result instanceof mysqli_result ) {
			$result->free();
		}
		$this->insert_id = (int) $this->server->insert_id;
		return max( 0, $this->server->affected_rows );
	}

	public function exec( string $sql ): void {
		if ( false === $this->run( $sql ) ) {
			throw new RuntimeException( $this->last_error . ' in ' . $sql );
		}
	}

	/** @return list<array<string,string|null>>|null */
	private function select( string $query ): ?array {
		$sql              = $this->prepared[ $query ] ?? $query;
		$this->last_error = '';
		if ( '' !== $this->fail && str_contains( $sql, $this->fail ) ) {
			$this->fail       = '';
			$this->last_error = 'injected';
			return null;
		}
		$rows = array();
		if ( $this->lite ) {
			$result = $this->lite->query( str_replace( ' FOR UPDATE', '', $sql ) );
			for ( $row = $result->fetchArray( SQLITE3_ASSOC ); false !== $row; $row = $result->fetchArray( SQLITE3_ASSOC ) ) {
				$rows[] = array_map( static fn( $value ) => null === $value ? null : (string) $value, $row );
			}
			return $rows;
		}
		$result = $this->server->query( $sql );
		if ( false === $result ) {
			$this->last_error = $this->server->error;
			return null;
		}
		for ( $row = $result->fetch_assoc(); null !== $row; $row = $result->fetch_assoc() ) {
			$rows[] = array_map( static fn( $value ) => null === $value ? null : (string) $value, $row );
		}
		return $rows;
	}

	public function get_row( string $query, string $format = 'OBJECT' ): mixed {
		if ( 'SHOW ERRORS LIMIT 1' === $query && $this->lite ) {
			$this->last_error = '';
			return array( 'Code' => 1305 );
		}
		$rows = $this->select( $query );
		if ( empty( $rows ) ) {
			return null;
		}
		return 'ARRAY_A' === $format ? $rows[0] : (object) $rows[0];
	}

	public function get_results( string $query, string $format = 'OBJECT' ): ?array {
		return $this->select( $query );
	}

	public function get_var( string $query ): ?string {
		$rows = $this->select( $query );
		return empty( $rows ) ? null : reset( $rows[0] );
	}

	public function update( string $table, array $data, array $where ): int|false {
		$set = array();
		foreach ( $data as $column => $value ) {
			$set[] = $this->prepared[ $this->prepare( "{$column} = %s", $value ) ];
		}
		$match = array();
		foreach ( $where as $column => $value ) {
			$match[] = $this->prepared[ $this->prepare( "{$column} = %d", $value ) ];
		}
		$done = $this->query( 'UPDATE ' . $table . ' SET ' . implode( ', ', $set ) . ' WHERE ' . implode( ' AND ', $match ) );
		return false === $done ? false : (int) $done;
	}
}

/** Where copies are kept, in place of the server's folders and Drive. */
final class Copy_File_Store {
	/** @var array<string,array<string,mixed>> Kept files by value. */
	public array $kept = array();
	public int $discarded = 0;
	public string $to     = 'server';
	public ?WP_Error $refuse = null;
	/** Whether the disk confirms what is written; null when it is not asked. */
	public ?bool $written = null;
	/** @var callable|null Runs once the file is stored, before anything names it. */
	public $after_put = null;
	private int $next    = 0;

	public function destination(): string {
		return $this->to;
	}

	public function put( string $path, string $name, string $type, bool $private, string $provider = 'auto', bool $keep_failed = false ): array|WP_Error {
		if ( $this->refuse ) {
			return $this->refuse;
		}
		$drive     = 'local' !== $provider && 'google_drive' === $this->to;
		$encrypted = $GLOBALS['copy_encrypt'];
		$value     = ( $drive ? 'drive-' : 'protected-local://copy-' ) . ( ++$this->next );
		$content   = (string) file_get_contents( $path );
		$this->kept[ $value ] = array(
			'content' => $content,
			'private' => $private,
			'name'    => $name,
		);
		if ( $this->after_put ) {
			$run             = $this->after_put;
			$this->after_put = null;
			$run();
		}
		return array(
			'source_type'  => $drive ? 'google_drive' : 'local_file',
			'source_value' => $value,
			'is_encrypted' => $encrypted,
			'name'         => $name . ( $encrypted ? '.enc' : '' ),
			'size'         => strlen( $content ),
		) + ( null === $this->written ? array() : array( 'written_through' => $this->written ) );
	}

	public function discard( array $stored ): bool {
		unset( $this->kept[ $stored['source_value'] ] );
		++$this->discarded;
		return true;
	}
}

/** The linked files as they are, with what a test makes of the next reads. */
final class Copy_Files {
	/** Bytes of a piece. */
	public int $piece = 1048576;
	/** Bytes after which the file gives no more, or -1. */
	public int $gives = -1;
	/** What is read instead of the file, or null. */
	public ?string $reads = null;
	public int $opened = 0;
	/** @var int[] Offsets asked for. */
	public array $from = array();
	/** Called once, after a file was looked for. */
	public ?Closure $meanwhile = null;

	public function __construct( public Free_Library_Linked_File_Service $real ) {}

	private function looked( array $found ): array {
		$meanwhile       = $this->meanwhile;
		$this->meanwhile = null;
		if ( null !== $meanwhile ) {
			$meanwhile();
		}
		return $found;
	}

	/** @var list<string> Links whose original was let go. */
	public array $let_go = array();

	public function let_go( array $link ): void {
		$this->let_go[] = $link['link_uuid'];
		$this->real->let_go( $link );
	}

	public function inspect( object $version ): array {
		return $this->looked( $this->real->inspect( $version ) );
	}

	public function open( object $version ): array {
		++$this->opened;
		$opened = $this->looked( $this->real->open( $version ) );
		if ( null === $opened['file'] ) {
			return $opened;
		}
		$opened['file']->close();
		$content       = $this->reads ?? (string) file_get_contents( $GLOBALS['copy_world']->path( (int) $version->id ) );
		$opened['file'] = new Copy_Open_File( $this, $content );
		return $opened;
	}
}

final class Copy_Open_File implements Free_Library_Open_File {
	private int $at   = 0;
	private int $left = 0;
	private int $given = 0;

	public function __construct( private Copy_Files $files, private string $content ) {}

	public function size(): int {
		return strlen( $this->content );
	}

	public function ready( int $start, int $length ): ?WP_Error {
		$this->files->from[] = $start;
		$this->at            = $start;
		$this->left          = $length;
		return null;
	}

	public function piece(): string {
		$length = min( $this->files->piece, $this->left );
		if ( $this->files->gives >= 0 ) {
			$length = min( $length, $this->files->gives - $this->given );
		}
		$piece        = $length > 0 ? substr( $this->content, $this->at, $length ) : '';
		$this->at    += strlen( $piece );
		$this->left  -= strlen( $piece );
		$this->given += strlen( $piece );
		return $piece;
	}

	public function close(): void {}
}

final class Copy_World {
	const SOURCE      = '11111111-1111-4111-8111-111111111111';
	const OTHER       = '22222222-2222-4222-8222-222222222222';
	const ACTOR       = 7;
	const SCHEMA      = 'wp_free_library_';

	public Copy_WPDB $db;
	public string $base;
	public Free_Library_Source_Link_Store $links;
	public Free_Library_Source_Copy_Store $store;
	public Free_Library_Source_Removal_Store $removal;
	public Copy_File_Store $files_kept;
	public Copy_Files $files;
	public float $now = 1000.0;
	public ?int $free = null;
	public bool $locked = false;
	public bool $item_locked = false;
	public int $item_locks = 0;

	public function __construct() {
		$this->base = realpath( sys_get_temp_dir() ) . '/fl-copy-' . bin2hex( random_bytes( 6 ) );
		mkdir( $this->base . '/root/shelf', 0700, true );
		mkdir( $this->base . '/copying', 0700, true );
		$base = $this->base;
		register_shutdown_function(
			static function () use ( $base ): void {
				exec( 'rm -rf ' . escapeshellarg( $base ) );
			}
		);
		$GLOBALS['copy_options'] = array();
		$GLOBALS['copy_transients'] = array();
		$GLOBALS['copy_encrypt'] = false;
		$GLOBALS['copy_bumps']   = 0;
		$GLOBALS['wpdb']         = $this->db = new Copy_WPDB();
		$GLOBALS['copy_world']   = $this;
		$this->tables();
		$verify      = static fn(): array => array(
			'verified' => true,
			'phase' => 'verify',
			'schema_version' => 14,
			'target_schema_version' => 14,
			'status' => 'verified',
			'phase_state' => 'verified',
			'schema_state' => 'ready',
			'marker_state' => 'valid',
			'marker_status' => 'ready',
			'marker_schema_version' => 14,
			'writes' => array( 'tables' => array(), 'options' => array() ),
			'errors' => array(),
		);
		$this->links      = new Free_Library_Source_Link_Store( $this->db, 'wp_', $verify );
		$this->store      = new Free_Library_Source_Copy_Store( $this->db, 'wp_', $verify );
		$this->removal    = new Free_Library_Source_Removal_Store( $this->db, 'wp_', $verify );
		$this->files_kept = new Copy_File_Store();
		$this->files      = new Copy_Files(
			new Free_Library_Linked_File_Service(
				array(
					'link_store'      => $this->links,
					'source_registry' => $this,
					'roots_reader'    => new Free_Library_Source_Roots_Reader( array( 'books' => $this->base . '/root' ) ),
					'item'            => fn( int $id ) => $this->db->get_row( $this->db->prepare( 'SELECT * FROM wp_free_library_items WHERE id = %d', $id ) ),
				)
			)
		);
		$this->verify = $verify;
	}

	/** @var callable */
	public $verify;

	public bool $leaving = false;

	/** @var array<string,string> Where the source is. */
	public array $place = array(
		'mount_alias' => 'books',
		'folder'      => 'shelf',
	);

	public function read_configuration( array $command ): array {
		return array(
			'state'         => 'ok',
			'source'        => array(
				'source_type' => 'local_mount',
				'enabled'     => true,
				'readiness'   => $this->leaving ? array( 'state' => 'quarantined' ) : array(),
			),
			'configuration' => $this->place,
		);
	}

	private function tables(): void {
		$names = array( 'catalogue_sources', 'source_objects', 'source_object_analyses', 'source_links', 'source_link_events', 'source_proposals', 'source_apply_reservations', 'source_scan_sessions', 'items', 'item_versions', 'version_tocs' );
		foreach ( $names as $name ) {
			$this->db->exec( 'DROP TABLE IF EXISTS ' . self::SCHEMA . $name );
		}
		$server = null !== $this->db->server;
		$id     = $server ? 'id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'id INTEGER PRIMARY KEY AUTOINCREMENT';
		$end    = $server ? ' ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci' : '';
		$this->db->exec( "CREATE TABLE wp_free_library_items ({$id}, parent_id BIGINT NOT NULL DEFAULT 0, title VARCHAR(191), status VARCHAR(20), visibility VARCHAR(20), identifier_1 VARCHAR(191), identifier_2 VARCHAR(191), content_revision BIGINT NOT NULL DEFAULT 1, extra_data TEXT){$end}" );
		$this->db->exec( "CREATE TABLE wp_free_library_item_versions ({$id}, item_id BIGINT NOT NULL, file_type VARCHAR(20), source_type VARCHAR(32), source_value VARCHAR(255), source_hash VARCHAR(64), is_encrypted INT NOT NULL DEFAULT 0, provider_managed INT NOT NULL DEFAULT 0, original_filename VARCHAR(255), readiness_status VARCHAR(24), version_role VARCHAR(24), language_code VARCHAR(16), source_metadata TEXT){$end}" );
		$this->db->exec( "CREATE TABLE wp_free_library_version_tocs (version_id BIGINT NOT NULL PRIMARY KEY, draft_json TEXT, draft_content_hash VARCHAR(64), draft_source_fingerprint VARCHAR(64), published_json TEXT, published_content_hash VARCHAR(64), published_source_fingerprint VARCHAR(64)){$end}" );
		if ( $server ) {
			require_once dirname( __DIR__, 2 ) . '/free-library/includes/core/class-free-library-source-boundary-storage.php';
			$sql = Free_Library_Source_Boundary_Storage::schema_sql();
			foreach ( array_slice( $names, 0, 8 ) as $name ) {
				$this->db->exec( rtrim( $sql[ 'source_links' === $name ? 'source_version_links' : $name ], ';' ) );
			}
			return;
		}
		$this->db->exec( "CREATE TABLE wp_free_library_catalogue_sources ({$id}, source_uuid TEXT, source_type TEXT, readiness_state TEXT)" );
		$this->db->exec( "CREATE TABLE wp_free_library_source_objects ({$id}, object_uuid TEXT, source_id INTEGER, locator_ref TEXT, locator_fingerprint TEXT, observation_revision INTEGER, observation_state TEXT, size_bytes INTEGER, etag_fingerprint TEXT, display_name TEXT, last_observed_at TEXT)" );
		$this->db->exec( "CREATE TABLE wp_free_library_source_object_analyses ({$id}, source_object_id INTEGER, source_id INTEGER, observation_revision INTEGER, analyser_version INTEGER, state TEXT, reason_code TEXT, size_bytes INTEGER, sample_fingerprint TEXT, full_hash TEXT, format TEXT, metadata TEXT)" );
		$this->db->exec( "CREATE TABLE wp_free_library_source_links ({$id}, link_uuid TEXT UNIQUE, item_id INTEGER, item_version_id INTEGER UNIQUE, source_id INTEGER, source_object_id INTEGER, link_mode TEXT, link_state TEXT, accepted_observation_revision INTEGER, accepted_size_bytes INTEGER, accepted_etag_fingerprint TEXT, accepted_sample_fingerprint TEXT, accepted_full_hash TEXT, revision INTEGER, created_by INTEGER, updated_by INTEGER, created_at TEXT, updated_at TEXT)" );
		$this->db->exec( "CREATE TABLE wp_free_library_source_link_events ({$id}, link_id INTEGER, link_revision INTEGER, event_kind TEXT, from_object_id INTEGER, to_object_id INTEGER, evidence_fingerprint TEXT, reason_code TEXT, scan_id INTEGER, actor_id INTEGER, created_at TEXT, UNIQUE (link_id, link_revision))" );
		$this->db->exec( "CREATE TABLE wp_free_library_source_proposals ({$id}, source_id INTEGER, proposal_state TEXT, proposal_uuid TEXT)" );
		$this->db->exec( "CREATE TABLE wp_free_library_source_apply_reservations ({$id}, proposal_id INTEGER, reservation_state TEXT, item_id INTEGER, progress TEXT)" );
		$this->db->exec( "CREATE TABLE wp_free_library_source_scan_sessions ({$id}, source_id INTEGER, lifecycle_state TEXT, created_at TEXT, completed_at TEXT)" );
	}

	/** Insert a row with every column the server's schema asks for. */
	public function insert( string $table, array $row ): int {
		if ( null !== $this->db->server ) {
			foreach ( $this->db->get_results( "SHOW COLUMNS FROM wp_free_library_{$table}" ) as $column ) {
				if ( array_key_exists( $column['Field'], $row ) || 'NO' !== $column['Null'] || null !== $column['Default'] || 'auto_increment' === $column['Extra'] ) {
					continue;
				}
				$type                     = $column['Type'];
				$row[ $column['Field'] ]  = str_contains( $type, 'datetime' ) ? '2026-01-01 00:00:00' : ( str_contains( $type, 'int' ) ? 0 : bin2hex( random_bytes( 8 ) ) );
			}
		}
		$columns = implode( ', ', array_keys( $row ) );
		$values  = implode( ', ', array_map( fn( $value ) => null === $value ? 'NULL' : ( is_int( $value ) ? (string) $value : "'" . ( $this->db->server ? $this->db->server->real_escape_string( $value ) : SQLite3::escapeString( $value ) ) . "'" ), $row ) );
		$this->db->exec( "INSERT INTO wp_free_library_{$table} ({$columns}) VALUES ({$values})" );
		return $this->db->insert_id;
	}

	public function source( int $id = 1, string $uuid = self::SOURCE ): void {
		$this->insert(
			'catalogue_sources',
			array(
				'id'              => $id,
				'source_uuid'     => $uuid,
				'source_type'     => 'local_mount',
				'readiness_state' => 'ready',
			)
		);
	}

	public function path( int $version ): string {
		return $this->base . '/root/shelf/book-' . $version . '.pdf';
	}

	public function write( int $version, string $content, int $mtime = 1700000000 ): void {
		file_put_contents( $this->path( $version ), $content );
		touch( $this->path( $version ), $mtime );
		clearstatcache();
	}

	/**
	 * A linked file of an item, as a draft made from a source leaves it. `full_hash` may be true, false (nobody
	 * hashed it) or 'sample', as for a recording, whose sample stands in for the hash.
	 *
	 * @return int The version id, which is also the item id unless one is given.
	 */
	public function file( int $version, array $with = array() ): int {
		$with   += array(
			'item'       => $version,
			'source'     => 1,
			'content'    => '%PDF-1.7 file ' . $version . ' ' . str_repeat( 'x', 100 ),
			'full_hash'  => true,
			'state'      => 'current',
			'status'     => 'publish',
			'visibility' => 'public',
		);
		$content = $with['content'];
		$this->write( $version, $content );
		if ( null === $this->db->get_var( 'SELECT id FROM wp_free_library_items WHERE id = ' . $with['item'] ) ) {
			$this->insert(
				'items',
				array(
					'id'         => $with['item'],
					'title'      => 'Book ' . $version,
					'status'     => $with['status'],
					'visibility' => $with['visibility'],
					'extra_data' => '',
				)
			);
		}
		$uuid = sprintf( '00000000-0000-4000-8000-%012d', $version );
		$this->insert(
			'item_versions',
			array(
				'id'                => $version,
				'item_id'           => $with['item'],
				'file_type'         => 'pdf',
				'source_type'       => 'source_object',
				'source_value'      => $uuid,
				'source_hash'       => hash( 'sha256', 'source_object:' . $uuid ),
				'original_filename' => 'book-' . $version . '.pdf',
				'readiness_status'  => 'ready',
				'version_role'      => 'main',
				'language_code'     => 'en',
				'source_metadata'   => '{"kept":true}',
			)
		);
		$etag = Free_Library_Local_Mount_Scan_Enumerator::stat_fingerprint( lstat( $this->path( $version ) ) );
		$this->insert(
			'source_objects',
			array(
				'id'                   => $version,
				'object_uuid'          => sprintf( '10000000-0000-4000-8000-%012d', $version ),
				'source_id'            => $with['source'],
				'locator_ref'          => 'shelf/book-' . $version . '.pdf',
				'locator_fingerprint'  => hash( 'sha256', 'shelf/book-' . $version . '.pdf' ),
				'observation_revision' => 1,
				'observation_state'    => 'available',
				'display_name'         => 'book-' . $version . '.pdf',
				'last_observed_at'     => '2026-01-03 00:00:00',
				'size_bytes'           => strlen( $content ),
				'etag_fingerprint'     => $etag,
			)
		);
		$sample = Free_Library_Source_File_Reader::sample( static fn( int $at, int $length ): string => substr( $content, $at, $length ), strlen( $content ) )['fingerprint'];
		$this->insert(
			'source_links',
			array(
				'link_uuid'                     => $uuid,
				'item_id'                       => $with['item'],
				'item_version_id'               => $version,
				'source_id'                     => $with['source'],
				'source_object_id'              => $version,
				'link_mode'                     => 'in_place',
				'link_state'                    => $with['state'],
				'accepted_observation_revision' => 1,
				'accepted_size_bytes'           => strlen( $content ),
				'accepted_etag_fingerprint'     => $etag,
				'accepted_sample_fingerprint'   => $sample,
				'accepted_full_hash'            => 'sample' === $with['full_hash'] ? $sample : ( $with['full_hash'] ? hash( 'xxh128', $content ) : null ),
				'revision'                      => 1,
				'created_by'                    => self::ACTOR,
				'updated_by'                    => self::ACTOR,
				'created_at'                    => '2026-01-01 00:00:00',
				'updated_at'                    => '2026-01-01 00:00:00',
			)
		);
		return $version;
	}

	/** An applied work of the review that made a draft nobody has edited. */
	public function draft( int $item, array $versions ): void {
		$this->insert(
			'source_proposals',
			array(
				'id'             => $item,
				'source_id'      => 1,
				'proposal_state' => 'applied',
				'proposal_uuid'  => sprintf( '20000000-0000-4000-8000-%012d', $item ),
			)
		);
		$this->insert(
			'source_apply_reservations',
			array(
				'proposal_id'       => $item,
				'reservation_state' => 'applied',
				'item_id'           => $item,
				'progress'          => json_encode(
					array(
						'item_fingerprint' => 'x',
						'content_revision' => 1,
						'version_ids'      => $versions,
					)
				),
			)
		);
	}

	public function link( int $version ): array {
		return $this->links->read_by_version( array( 'item_version_id' => $version ) )['link'];
	}

	public function version( int $version ): array {
		return $this->db->get_row( 'SELECT * FROM wp_free_library_item_versions WHERE id = ' . $version, 'ARRAY_A' );
	}

	public function events( int $version ): array {
		return array_column( $this->db->get_results( "SELECT e.event_kind FROM wp_free_library_source_link_events e INNER JOIN wp_free_library_source_links l ON l.id = e.link_id WHERE l.item_version_id = {$version} ORDER BY e.id" ), 'event_kind' );
	}

	public function copier( array $ports = array() ): Free_Library_Copy_Into_Library {
		return new Free_Library_Copy_Into_Library(
			$ports + array(
				'store'      => $this->store,
				'links'      => $this->links,
				'files'      => $this->files,
				'file_store' => $this->files_kept,
				'folder'     => fn() => $this->base . '/copying/',
				'free'       => fn() => $this->free,
				'clock'      => fn() => $this->now,
				'lock'       => fn() => $this->locked ? null : static function (): void {},
				'item_lock'  => function () {
					if ( $this->item_locked ) {
						return null;
					}
					++$this->item_locks;
					return function (): void {
						--$this->item_locks;
					};
				},
			)
		);
	}

	/** @return string[] Names of the working files. */
	public function partials(): array {
		return array_map( 'basename', glob( $this->base . '/copying/*.part' ) );
	}
}

$GLOBALS['copy_checks'] = 0;
function copy_check( bool $passes, string $label ): void {
	++$GLOBALS['copy_checks'];
	if ( ! $passes ) {
		$at = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 1 )[0]['line'];
		fwrite( STDERR, "FAIL: {$label} (line {$at})\n" );
		exit( 1 );
	}
}
