<?php
/**
 * Shared database double of the folder import stores.
 *
 * It runs their prepared statements against an in-memory SQLite database.

 * @package FreeLibrary
 */

/** A wpdb double backed by SQLite, with the tables the folder import stores read. */
final class Source_Store_Fake_WPDB {
	/**
	 * Error of the last call.
	 *
	 * @var string
	 */
	public $last_error = '';
	/**
	 * SQLite database.
	 *
	 * @var SQLite3
	 */
	public $db;
	/**
	 * Text of the next write to fail.
	 *
	 * @var string
	 */
	public $fail_write = '';
	/**
	 * Text of the next read to fail.
	 *
	 * @var string
	 */
	public $fail_read = '';
	/**
	 * Number of writes still to succeed before one fails, or -1 for none.
	 *
	 * @var int
	 */
	public $fail_after = -1;
	/**
	 * Whether every write fails, as when the database is down.
	 *
	 * @var bool
	 */
	public $fail_all = false;
	/**
	 * Whether the next commit fails.
	 *
	 * @var bool
	 */
	public $fail_commit = false;
	/**
	 * Whether rollbacks fail.
	 *
	 * @var bool
	 */
	public $fail_rollback = false;
	/**
	 * Whether a failing commit or rollback throws, as mysqli can, instead of returning false.
	 *
	 * @var bool
	 */
	public $failures_throw = false;
	/**
	 * Whether a transaction is open.
	 *
	 * @var bool
	 */
	public $in_transaction = false;
	/**
	 * Number of list reads.
	 *
	 * @var int
	 */
	public $list_queries = 0;
	/**
	 * Id of the last inserted row.
	 *
	 * @var int
	 */
	public $insert_id = 0;
	/**
	 * Number of writes.
	 *
	 * @var int
	 */
	public $write_count = 0;
	/**
	 * Prepared statements by token.
	 *
	 * @var array<string,string>
	 */
	private $prepared = array();

	/**
	 * Create the tables.
	 */
	public function __construct() {
		$this->db = new SQLite3( ':memory:' );
		$this->db->enableExceptions( true );
		// LIKE as the site's collation reads it: neither case nor accents count.
		$this->db->createFunction( 'like', array( self::class, 'like' ), 3 );
		// The named lock of MariaDB, which one process always gets.
		$this->db->createFunction( 'GET_LOCK', static fn(): int => 1, 2 );
		$this->db->createFunction( 'RELEASE_LOCK', static fn(): int => 1, 1 );
		$this->db->exec(
			'CREATE TABLE wp_free_library_catalogue_sources (id INTEGER PRIMARY KEY, source_uuid TEXT, configuration_generation INTEGER, lookups INTEGER NOT NULL DEFAULT 0, source_type TEXT NOT NULL DEFAULT \'local_mount\', enabled INTEGER NOT NULL DEFAULT 1, readiness_state TEXT NOT NULL DEFAULT \'ready\', readiness_code TEXT, configuration_ref TEXT, revision INTEGER NOT NULL DEFAULT 1, updated_by INTEGER, updated_at TEXT, label TEXT NOT NULL DEFAULT \'\');
			CREATE TABLE wp_free_library_source_configurations (source_uuid TEXT, configuration_ref TEXT, configuration_generation INTEGER, payload TEXT);
			CREATE TABLE wp_free_library_source_lookups (id INTEGER PRIMARY KEY AUTOINCREMENT, identifier_kind TEXT, identifier TEXT, state TEXT, record TEXT, provider TEXT, attempts INTEGER, looked_up_at TEXT, try_again_at TEXT, UNIQUE (identifier_kind, identifier));
			CREATE TABLE wp_free_library_source_scan_sessions (id INTEGER PRIMARY KEY, scan_fingerprint TEXT, source_id INTEGER, source_configuration_generation INTEGER, lifecycle_state TEXT);
			CREATE TABLE wp_free_library_source_objects (id INTEGER PRIMARY KEY, object_uuid TEXT, source_id INTEGER, locator_ref TEXT, locator_fingerprint TEXT, observation_revision INTEGER, observation_state TEXT, size_bytes INTEGER, etag_fingerprint TEXT, sample_fingerprint TEXT, modified_at TEXT);
			CREATE TABLE wp_free_library_source_object_analyses (id INTEGER PRIMARY KEY AUTOINCREMENT, source_object_id INTEGER UNIQUE, source_id INTEGER, observation_revision INTEGER, analyser_version INTEGER, state TEXT, reason_code TEXT, attempts INTEGER, scan_id INTEGER, format TEXT, size_bytes INTEGER, sample_fingerprint TEXT, full_hash TEXT, metadata TEXT, metadata_fingerprint TEXT, folder_fingerprint TEXT NOT NULL, needs_grouping INTEGER NOT NULL DEFAULT 1, created_at TEXT, updated_at TEXT);
			CREATE TABLE wp_free_library_source_proposals (id INTEGER PRIMARY KEY AUTOINCREMENT, proposal_uuid TEXT UNIQUE, source_id INTEGER, proposal_kind TEXT, proposal_state TEXT, revision INTEGER, payload TEXT, payload_fingerprint TEXT, first_scan_id INTEGER, last_scan_id INTEGER, decided_by INTEGER, decided_at TEXT, created_at TEXT, updated_at TEXT);
			CREATE TABLE wp_free_library_source_proposal_objects (id INTEGER PRIMARY KEY AUTOINCREMENT, proposal_id INTEGER, source_object_id INTEGER, object_role TEXT, created_at TEXT, UNIQUE (proposal_id, source_object_id));
			CREATE TABLE wp_free_library_check_runs (id INTEGER PRIMARY KEY AUTOINCREMENT, run_key TEXT UNIQUE, owner_user_id INTEGER, source_uuid TEXT, filter TEXT, state TEXT, created_at TEXT, updated_at TEXT);
			CREATE TABLE wp_free_library_check_works (id INTEGER PRIMARY KEY AUTOINCREMENT, run_id INTEGER, proposal_uuid TEXT, state TEXT, token_hash TEXT, out_until TEXT, answer TEXT, updated_at TEXT, UNIQUE (run_id, proposal_uuid));
			CREATE TABLE wp_free_library_source_ignores (id INTEGER PRIMARY KEY AUTOINCREMENT, source_id INTEGER, locator_fingerprint TEXT, actor_id INTEGER, created_at TEXT, UNIQUE (source_id, locator_fingerprint));
			CREATE TABLE wp_free_library_source_apply_reservations (id INTEGER PRIMARY KEY AUTOINCREMENT, proposal_id INTEGER UNIQUE, proposal_revision INTEGER, creation_key TEXT UNIQUE, reservation_state TEXT, item_id INTEGER, progress TEXT, actor_id INTEGER, revision INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT);
			CREATE TABLE wp_free_library_source_links (id INTEGER PRIMARY KEY AUTOINCREMENT, item_version_id INTEGER UNIQUE, source_object_id INTEGER, link_state TEXT);
			CREATE TABLE wp_free_library_item_versions (id INTEGER PRIMARY KEY, item_id INTEGER);
			CREATE TABLE wp_free_library_terms (term_id INTEGER PRIMARY KEY, taxonomy TEXT, slug TEXT);
			INSERT INTO wp_free_library_terms (taxonomy, slug) VALUES ("type", "audiobook");
			CREATE TABLE wp_free_library_recording_parts (id INTEGER PRIMARY KEY AUTOINCREMENT, recording_id INTEGER, version_id INTEGER UNIQUE, position INTEGER, duration DECIMAL(12,3), title TEXT, chapters TEXT);
			CREATE TABLE wp_free_library_items (id INTEGER PRIMARY KEY, title TEXT, identifier_1 TEXT, identifier_2 TEXT, status TEXT);
			CREATE TABLE wp_free_library_authors (id INTEGER PRIMARY KEY, name TEXT);
			CREATE TABLE wp_free_library_item_author_relationships (id INTEGER PRIMARY KEY AUTOINCREMENT, item_id INTEGER, author_id INTEGER, display_name TEXT)'
		);
	}

	/**
	 * The LIKE of the site's collation, near enough for the letters the tests use.
	 *
	 * @param string $pattern Pattern.
	 * @param string $value   Value.
	 * @param string $escape  Escape character.
	 */
	public static function like( $pattern, $value, $escape ): int {
		$fold  = static function ( string $text ): string {
			return strtr( mb_strtolower( preg_replace( '/\p{Mn}+/u', '', Normalizer::normalize( $text, Normalizer::FORM_D ) ), 'UTF-8' ), array( 'ł' => 'l' ) );
		};
		$regex = '';
		$chars = mb_str_split( $fold( (string) $pattern ) );
		for ( $index = 0, $count = count( $chars ); $index < $count; $index++ ) {
			$char = $chars[ $index ];
			if ( $char === $escape ) {
				$regex .= preg_quote( $chars[ ++$index ], '/' );
			} else {
				$regex .= '%' === $char ? '.*' : ( '_' === $char ? '.' : preg_quote( $char, '/' ) );
			}
		}
		return preg_match( '/^' . $regex . '$/su', $fold( (string) $value ) );
	}

	/**
	 * As wpdb.
	 *
	 * @param bool $suppress Ignored.
	 */
	public function suppress_errors( $suppress = true ) {
		return false;
	}

	/**
	 * Fill the placeholders and return a token.
	 *
	 * @param string $query Statement.
	 * @param mixed  ...$args Values, or one array of them.
	 */
	public function prepare( $query, ...$args ) {
		// As wpdb, which logs a notice for a statement that has nothing to fill.
		if ( false === strpos( $query, '%' ) ) {
			throw new LogicException( 'prepare() was given a statement without placeholders.' );
		}
		$args                     = 1 === count( $args ) && is_array( $args[0] ) ? $args[0] : $args;
		$index                    = 0;
		$sql                      = preg_replace_callback(
			'/%[dsi]/',
			static function ( array $found ) use ( $args, &$index ) {
				$value = $args[ $index++ ];
				if ( '%i' === $found[0] ) {
					return (string) $value;
				}
				return '%d' === $found[0] ? (string) (int) $value : "'" . SQLite3::escapeString( (string) $value ) . "'";
			},
			$query
		);
		$token                    = 'prepared_' . count( $this->prepared );
		$this->prepared[ $token ] = $sql;
		return $token;
	}

	/**
	 * Run a write or a transaction control.
	 *
	 * @param string $query Token or control statement.
	 * @throws RuntimeException When a failure is set to throw.
	 */
	public function query( $query ) {
		if ( 0 === strpos( $query, 'SAVEPOINT ' ) ) {
			return 0;
		}
		if ( 0 === strpos( $query, 'RELEASE SAVEPOINT ' ) ) {
			if ( $this->in_transaction ) {
				return 0;
			}
			$this->last_error = 'SAVEPOINT does not exist';
			return false;
		}
		if ( 'START TRANSACTION' === $query ) {
			$this->db->exec( 'BEGIN' );
			$this->in_transaction = true;
			return 0;
		}
		if ( 'COMMIT AND NO CHAIN NO RELEASE' === $query ) {
			if ( $this->fail_commit ) {
				$this->fail_commit = false;
				if ( $this->failures_throw ) {
					throw new RuntimeException( 'commit failed' );
				}
				$this->last_error = 'commit failed';
				return false;
			}
			$this->db->exec( 'COMMIT' );
			$this->in_transaction = false;
			return 0;
		}
		if ( 'ROLLBACK AND NO CHAIN NO RELEASE' === $query ) {
			if ( $this->fail_rollback ) {
				if ( $this->failures_throw ) {
					throw new RuntimeException( 'rollback failed' );
				}
				$this->last_error = 'rollback failed';
				return false;
			}
			$this->db->exec( 'ROLLBACK' );
			$this->in_transaction = false;
			return 0;
		}
		$sql = $this->prepared[ $query ];
		if ( '' !== $this->fail_write && false !== strpos( $sql, $this->fail_write ) ) {
			$this->fail_write = '';
			return false;
		}
		if ( 0 === $this->fail_after-- || $this->fail_all ) {
			return false;
		}
		// MySQL reports no affected row when a value does not change.
		if ( preg_match( "/^UPDATE wp_free_library_source_objects SET sample_fingerprint = '([0-9a-f]+)' WHERE id = (\\d+)/", $sql, $match ) && $this->db->querySingle( 'SELECT sample_fingerprint FROM wp_free_library_source_objects WHERE id = ' . $match[2] ) === $match[1] ) {
			return 0;
		}
		$this->db->exec( $sql );
		$this->insert_id = $this->db->lastInsertRowID();
		++$this->write_count;
		return $this->db->changes();
	}

	/**
	 * First row of a read.
	 *
	 * @param string $query Token.
	 * @param string $format Ignored.
	 */
	public function get_row( $query, $format = 'ARRAY_A' ) {
		if ( 'SHOW ERRORS LIMIT 1' === $query ) {
			$this->last_error = '';
			return array( 'Code' => 1305 );
		}
		$rows = $this->select( $query );
		return $rows[0] ?? null;
	}

	/**
	 * All rows of a read.
	 *
	 * @param string $query Token.
	 * @param string $format Ignored.
	 */
	public function get_results( $query, $format = 'ARRAY_A' ) {
		++$this->list_queries;
		return $this->select( $query );
	}

	/**
	 * First column of a read.
	 *
	 * @param string $query Token.
	 */
	public function get_col( $query ) {
		if ( $this->fail_all ) {
			$this->last_error = 'gone';
			return array();
		}
		return array_map( static fn( array $row ) => reset( $row ), $this->select( $query ) );
	}

	/**
	 * Run a prepared read, with every cell as text.
	 *
	 * @param string $query Token.
	 */
	private function select( string $query ): array {
		if ( '' !== $this->fail_read && false !== strpos( $this->prepared[ $query ] ?? $query, $this->fail_read ) ) {
			$this->fail_read  = '';
			$this->last_error = 'read failed';
			return array();
		}
		$sql    = preg_replace( "/^SHOW TABLES LIKE ('.*')$/", "SELECT name FROM sqlite_master WHERE type = 'table' AND name LIKE $1 ESCAPE '\\'", $this->prepared[ $query ] ?? $query );
		$result = $this->db->query( str_replace( ' FOR UPDATE', '', $sql ) );
		$rows   = array();
		while ( true ) {
			$row = $result->fetchArray( SQLITE3_ASSOC );
			if ( false === $row ) {
				return $rows;
			}
			$rows[] = array_map(
				static function ( $value ) {
					return null === $value ? null : (string) $value;
				},
				$row
			);
		}
	}

	/**
	 * Add a source.
	 *
	 * @param int    $id Id.
	 * @param string $uuid Uuid.
	 * @param int    $generation Configuration generation.
	 */
	public function add_source( int $id = 1, string $uuid = '11111111-1111-4111-8111-111111111111', int $generation = 1 ): void {
		$this->db->exec( "INSERT INTO wp_free_library_catalogue_sources (id, source_uuid, configuration_generation) VALUES ({$id}, '{$uuid}', {$generation})" );
	}

	/**
	 * Add a scan and return its reference.
	 *
	 * @param int    $id Id.
	 * @param string $state Lifecycle state.
	 * @param int    $source Source id.
	 * @param int    $generation Configuration generation.
	 */
	public function add_scan( int $id, string $state = 'completed', int $source = 1, int $generation = 1 ): string {
		$scan_ref = 'scan_v1_analysis_' . str_pad( (string) $id, 4, '0', STR_PAD_LEFT );
		$this->db->exec( "INSERT INTO wp_free_library_source_scan_sessions VALUES ({$id}, '" . hash( 'sha256', $scan_ref ) . "', {$source}, {$generation}, '{$state}')" );
		return $scan_ref;
	}

	/**
	 * Add a source object.
	 *
	 * @param int    $id Id.
	 * @param string $locator Path.
	 * @param int    $revision Observation revision.
	 * @param string $state Observation state.
	 * @param int    $source Source id.
	 */
	public function add_object( int $id, string $locator, int $revision = 1, string $state = 'available', int $source = 1 ): void {
		$uuid = sprintf( '00000000-0000-4000-8000-%012d', $id );
		$this->db->exec( "INSERT INTO wp_free_library_source_objects VALUES ({$id}, '{$uuid}', {$source}, '{$locator}', '" . hash( 'sha256', $locator ) . "', {$revision}, '{$state}', 100, '" . str_repeat( 'e', 64 ) . "', NULL, NULL)" );
	}

	/**
	 * Run SQL directly.
	 *
	 * @param string $sql Statement.
	 */
	public function exec( string $sql ): void {
		$this->db->exec( $sql );
	}

	/**
	 * The analysis row of an object.
	 *
	 * @param int $object_id Object id.
	 */
	public function analysis( int $object_id ): ?array {
		$row = $this->db->querySingle( "SELECT * FROM wp_free_library_source_object_analyses WHERE source_object_id = {$object_id}", true );
		return array() === $row ? null : $row;
	}

	/**
	 * The sample fingerprint of an object.
	 *
	 * @param int $object_id Object id.
	 */
	public function object_sample( int $object_id ): ?string {
		return $this->db->querySingle( "SELECT sample_fingerprint FROM wp_free_library_source_objects WHERE id = {$object_id}" );
	}
}
