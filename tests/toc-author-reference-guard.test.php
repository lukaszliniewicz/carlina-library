<?php

declare( strict_types=1 );

define( 'ABSPATH', dirname( __DIR__ ) . DIRECTORY_SEPARATOR );
define( 'ARRAY_A', 'ARRAY_A' );

final class WP_Error {
	private $code;
	private $message;
	private $data;
	public function __construct( string $code, string $message, array $data = array() ) { $this->code = $code; $this->message = $message; $this->data = $data; }
	public function get_error_code(): string { return $this->code; }
	public function get_error_message(): string { return $this->message; }
	public function get_error_data(): array { return $this->data; }
}

function is_wp_error( $value ): bool { return $value instanceof WP_Error; }
function __( string $message, string $domain = '' ): string { unset( $domain ); return $message; }
function wp_json_encode( $value, int $flags = 0 ) { return json_encode( $value, $flags ); }
function sanitize_key( string $value ): string { return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', $value ) ); }

function toc_guard_assert( bool $condition, string $message ): void {
	if ( $condition ) return;
	fwrite( STDERR, "FAIL: {$message}\n" );
	exit( 1 );
}

function toc_guard_canonical_snapshot( array $entries ): array {
	$service = new Free_Library_Version_TOC_Service();
	$canonical = $service->canonicalize_entries( $entries );
	toc_guard_assert( is_array( $canonical ), 'Fixture must use the production TOC canonicalizer.' );
	$json = wp_json_encode( $canonical, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	toc_guard_assert( is_string( $json ), 'Fixture canonical JSON must encode.' );
	return array( 'json' => $json, 'hash' => hash( 'sha256', $json ) );
}

function toc_guard_entry( string $id, ?int $author_id, array $children = array() ): array {
	$contributor = null === $author_id
		? array( 'name' => 'Display only', 'role' => 'author' )
		: array( 'name' => 'Canonical author', 'role' => 'author', 'author_id' => $author_id );
	return array(
		'id' => 'toc_' . substr( hash( 'sha256', $id ), 0, 24 ),
		'label' => 'Chapter ' . $id,
		'contributors' => array( $contributor ),
		'target' => array( 'type' => 'pdf', 'page' => 1 ),
		'children' => $children,
	);
}

final class TOC_Author_Reference_Guard_DB {
	public $prefix = 'wp_';
	public $last_error = '';
	public $transaction_mode = 'active';
	public $last_show_error = 1305;
	public $savepoints = array();
	public $events = array();
	public $read_events = array();
	public $table_exists = array();
	public $engines = array();
	public $index_rows = array();
	public $toc_rows = array();
	public $fail_stage = '';
	public $throw_stage = '';
	public $missing_column_table = '';
	public $missing_table = '';
	public $count_override = null;
	public $count_override_set = false;
	public $count_query = '';
	public $high_water_override = null;
	public $high_water_override_set = false;
	public $minimum_override = null;
	public $minimum_override_set = false;
	public $page_mode = '';
	public $insert_after_page_one = false;
	public $page_requests = array();
	public $page_sql = array();
	public $oversized_transferred = false;
	public $app_writes = 0;

	/**
	 * Native metadata from the two finite relation-schema query branches.
	 *
	 * @var list<stdClass>
	 */
	public array $last_result = array();

	public function __construct() {
		$tables = array( 'wp_free_library_authors', 'wp_free_library_version_tocs', 'wp_free_library_version_toc_authors' );
		$this->table_exists = array_fill_keys( $tables, true );
		$this->engines = array_fill_keys( $tables, 'InnoDB' );
	}

	public function prepare( string $query, ...$args ): string {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) $args = $args[0];
		return preg_replace_callback( '/%[dfsi]/', static function ( $match ) use ( &$args ) {
			$value = array_shift( $args );
			if ( 'd' === substr( $match[0], 1 ) ) return (string) (int) $value;
			if ( 'f' === substr( $match[0], 1 ) ) return (string) (float) $value;
			if ( 'i' === substr( $match[0], 1 ) ) return '`' . str_replace( '`', '``', (string) $value ) . '`';
			return "'" . addslashes( (string) $value ) . "'";
		}, $query );
	}

	public function esc_like( string $value ): string { return addcslashes( $value, '_%\\' ); }
	public function suppress_errors( $suppress = null ) { unset( $suppress ); return false; }

	public function query( string $query ) {
		$this->events[]   = $query;
		$this->last_error = '';
		$normalized       = str_replace( array( '`', '\\' ), '', $query );
		if ( str_starts_with( $normalized, 'SHOW TABLES LIKE ' ) && ( str_contains( $normalized, 'version_toc_authors' ) || str_contains( $normalized, 'version_tocs' ) ) ) {
			$table = $this->get_var( $query );
			if ( '' !== $this->last_error ) {
				return false;
			}
			$this->last_result = null === $table ? array() : array( (object) array( 'table' => $table ) );
			return count( $this->last_result );
		}
		if ( str_starts_with( $normalized, 'SHOW COLUMNS FROM ' ) && ( str_contains( $normalized, 'version_toc_authors' ) || str_contains( $normalized, 'version_tocs' ) ) ) {
			$rows = $this->get_results( $query );
			if ( '' !== $this->last_error || ! is_array( $rows ) ) {
				return false;
			}
			$this->last_result = $rows;
			return count( $rows );
		}
		if ( str_starts_with( $normalized, 'SHOW INDEX FROM ' ) && str_contains( $normalized, 'version_tocs' ) ) {
			$rows = $this->get_results( $query );
			if ( '' !== $this->last_error || ! is_array( $rows ) ) {
				return false;
			}
			$this->last_result = $rows;
			return count( $rows );
		}
		if ( preg_match( '/^SAVEPOINT (free_library_command_guard_[a-f0-9]{32})$/', $query, $match ) ) {
			if ( 'active' !== $this->transaction_mode ) {
				$this->last_error = 'transaction probe unavailable';
				$this->last_show_error = 'idle' === $this->transaction_mode ? 1305 : 999;
				return false;
			}
			$this->savepoints[ $match[1] ] = true;
			return 0;
		}
		if ( preg_match( '/^RELEASE SAVEPOINT (free_library_command_guard_[a-f0-9]{32})$/', $query, $match ) ) {
			if ( empty( $this->savepoints[ $match[1] ] ) ) { $this->last_error = 'unknown savepoint'; return false; }
			unset( $this->savepoints[ $match[1] ] );
			return 0;
		}
		if ( preg_match( '/^(START TRANSACTION|COMMIT|ROLLBACK)\b/i', $query ) || preg_match( '/^(CREATE|ALTER|DROP|INSERT|UPDATE|DELETE)\b/i', $query ) ) $this->app_writes++;
		return 0;
	}

	public function get_row( string $query, $output = null ) {
		unset( $output );
		if ( 'SHOW ERRORS LIMIT 1' === $query ) return array( 'Code' => $this->last_show_error );
		$this->last_error = 'unexpected row query';
		return null;
	}

	public function get_var( string $query ) {
		$this->last_error = '';
		if ( preg_match( "/^SHOW TABLES LIKE '([^']+)'$/i", $query, $match ) ) {
			$table = str_replace( '\\', '', stripslashes( $match[1] ) );
			$this->read_events[] = 'schema-table:' . $table;
			if ( in_array( $this->throw_stage, array( 'schema', 'schema-table' ), true ) ) throw new RuntimeException( 'secret schema diagnostic' );
			if ( in_array( $this->fail_stage, array( 'schema', 'schema-table' ), true ) ) { $this->last_error = 'secret schema diagnostic'; return null; }
			if ( $table === $this->missing_table ) return null;
			return isset( $this->table_exists[ $table ] ) ? $table : null;
		}
		if ( false !== strpos( $query, 'information_schema.TABLES' ) ) {
			preg_match( "/TABLE_NAME = '([^']+)'/", $query, $match );
			$table = stripslashes( $match[1] ?? '' );
			$this->read_events[] = 'engine:' . $table;
			if ( 'engine' === $this->throw_stage ) throw new RuntimeException( 'secret engine diagnostic' );
			if ( 'engine' === $this->fail_stage ) { $this->last_error = 'secret engine diagnostic'; return null; }
			return $this->engines[ $table ] ?? null;
		}
		if ( preg_match( '/^SELECT COUNT\(\*\) FROM `([^`]+)` WHERE author_id IN \(([^)]*)\)(.*)$/i', $query, $match ) ) {
			$this->read_events[] = 'count';
			$this->count_query = $query;
			if ( 'count' === $this->throw_stage ) throw new RuntimeException( 'secret count diagnostic' );
			if ( 'count' === $this->fail_stage ) { $this->last_error = 'secret count diagnostic'; return null; }
			if ( $this->count_override_set ) return $this->count_override;
			preg_match_all( '/\d+/', $match[2], $id_matches );
			$ids = array_map( 'intval', $id_matches[0] );
			$all_states = false === strpos( $match[3], "entry_state IN ('draft', 'published')" );
			$count = 0;
			foreach ( $this->index_rows as $row ) {
				if ( ! in_array( (int) $row['author_id'], $ids, true ) ) continue;
				if ( ! $all_states && ! in_array( $row['entry_state'], array( 'draft', 'published' ), true ) ) continue;
				$count++;
			}
			return (string) $count;
		}
		if ( preg_match( '/^SELECT MAX\(version_id\) FROM `([^`]+)`$/i', $query ) ) {
			$this->read_events[] = 'high-water';
			if ( 'high-water' === $this->throw_stage ) throw new RuntimeException( 'secret high-water diagnostic' );
			if ( 'high-water' === $this->fail_stage ) { $this->last_error = 'secret high-water diagnostic'; return null; }
			if ( $this->high_water_override_set ) return $this->high_water_override;
			if ( empty( $this->toc_rows ) ) return null;
			return (string) max( array_keys( $this->toc_rows ) );
		}
		if ( preg_match( '/^SELECT MIN\(version_id\) FROM `([^`]+)`$/i', $query ) ) {
			$this->read_events[] = 'minimum';
			if ( 'minimum' === $this->throw_stage ) throw new RuntimeException( 'secret minimum diagnostic' );
			if ( 'minimum' === $this->fail_stage ) { $this->last_error = 'secret minimum diagnostic'; return null; }
			if ( $this->minimum_override_set ) return $this->minimum_override;
			if ( empty( $this->toc_rows ) ) return null;
			return (string) min( array_keys( $this->toc_rows ) );
		}
		$this->last_error = 'unexpected variable query';
		return null;
	}

	public function get_results( string $query ) {
		$this->last_error = '';
		if ( preg_match( '/^SHOW COLUMNS FROM `?([a-z0-9_]+)`?$/i', $query, $match ) ) {
			$table = $match[1];
			$this->read_events[] = 'schema-columns:' . $table;
			if ( in_array( $this->throw_stage, array( 'schema', 'schema-columns' ), true ) ) throw new RuntimeException( 'secret schema diagnostic' );
			if ( in_array( $this->fail_stage, array( 'schema', 'schema-columns' ), true ) ) { $this->last_error = 'secret schema diagnostic'; return null; }
			$columns = 'wp_free_library_version_tocs' === $table
				? array( 'version_id', 'content_revision', 'draft_json', 'draft_source_kind', 'draft_source_fingerprint', 'draft_content_hash', 'draft_warnings_json', 'draft_updated_by', 'draft_updated_at', 'published_json', 'published_source_kind', 'published_source_fingerprint', 'published_content_hash', 'published_by', 'published_at', 'date_created', 'date_modified' )
				: array( 'id', 'version_id', 'toc_entry_id', 'author_id', 'author_role', 'entry_state', 'display_name', 'date_created', 'date_modified' );
			if ( $table === $this->missing_column_table ) array_pop( $columns );
			return array_map( static function ( $field ) { return (object) array( 'Field' => $field ); }, $columns );
		}
		if ( preg_match( "/^SHOW INDEX FROM `?([a-z0-9_]+)`? WHERE Key_name = 'PRIMARY'$/i", $query, $match ) ) {
			$this->read_events[] = 'schema-index:' . $match[1];
			if ( in_array( $this->throw_stage, array( 'schema', 'schema-index' ), true ) ) throw new RuntimeException( 'secret schema diagnostic' );
			if ( in_array( $this->fail_stage, array( 'schema', 'schema-index' ), true ) ) { $this->last_error = 'secret schema diagnostic'; return null; }
			return array( (object) array( 'Non_unique' => 0, 'Column_name' => 'version_id' ) );
		}
		if ( 0 === strpos( $query, 'SELECT version_id, draft_content_hash,' ) ) return $this->page_results( $query );
		$this->last_error = 'unexpected result query';
		return null;
	}

	public function insert( $table, $data, $formats = array() ) { unset( $table, $data, $formats ); $this->app_writes++; return false; }
	public function update( $table, $data, $where, $formats = array() ) { unset( $table, $data, $where, $formats ); $this->app_writes++; return false; }
	public function delete( $table, $where, $formats = array() ) { unset( $table, $where, $formats ); $this->app_writes++; return false; }

	public function seed_toc_row( int $version_id, ?array $draft, ?array $published ): void {
		$this->toc_rows[ $version_id ] = (object) array(
			'version_id' => $version_id,
			'_draft_json' => null === $draft ? null : $draft['json'],
			'draft_content_hash' => null === $draft ? null : $draft['hash'],
			'_published_json' => null === $published ? null : $published['json'],
			'published_content_hash' => null === $published ? null : $published['hash'],
		);
	}

	private function page_results( string $query ): array {
		$this->page_sql[] = $query;
		if ( 'page' === $this->throw_stage ) throw new RuntimeException( 'secret page diagnostic' );
		if ( 'page' === $this->fail_stage ) { $this->last_error = 'secret page diagnostic'; return array(); }
		if ( ! preg_match( '/FROM `([^`]+)` WHERE version_id > (\d+) AND version_id <= (\d+) ORDER BY version_id ASC LIMIT (\d+)/i', $query, $match ) ) {
			$this->last_error = 'malformed page query';
			return array();
		}
		$cursor = (int) $match[2];
		$high_water = (int) $match[3];
		$limit = (int) $match[4];
		$this->page_requests[] = array( $cursor, $high_water, $limit );
		$has_size_projection = false !== strpos( $query, 'CASE WHEN OCTET_LENGTH(draft_json) <= ' . Free_Library_Version_TOC_Service::MAX_JSON_BYTES . ' THEN draft_json ELSE NULL END' )
			&& false !== strpos( $query, 'CASE WHEN OCTET_LENGTH(published_json) <= ' . Free_Library_Version_TOC_Service::MAX_JSON_BYTES . ' THEN published_json ELSE NULL END' );
		if ( $this->insert_after_page_one && $cursor > 0 && ! isset( $this->toc_rows[ 10 ] ) ) {
			$this->seed_toc_row( 10, toc_guard_canonical_snapshot( array( toc_guard_entry( 'later', 7 ) ) ), null );
		}
		$source = array_values( array_filter( $this->toc_rows, static function ( $row ) use ( $cursor, $high_water ) { return (int) $row->version_id > $cursor && (int) $row->version_id <= $high_water; } ) );
		usort( $source, static function ( $left, $right ) { return (int) $left->version_id <=> (int) $right->version_id; } );
		if ( 'duplicate_cursor' === $this->page_mode && $cursor > 0 ) return array( $this->project_row( $this->toc_rows[ $cursor ] ?? $this->seed_projection( $cursor ), $has_size_projection ) );
		if ( 'zero_page_id' === $this->page_mode ) return array( $this->project_row( $this->seed_projection( 0 ), $has_size_projection ) );
		if ( 'malformed_page_id' === $this->page_mode ) {
			$malformed = $this->project_row( $this->seed_projection( 1 ), $has_size_projection );
			$malformed->version_id = 'not-a-version';
			return array( $malformed );
		}
		if ( 'out_of_bound' === $this->page_mode ) return array( $this->project_row( $this->seed_projection( $high_water + 1 ), $has_size_projection ) );
		if ( 'overflow_page' === $this->page_mode ) {
			$many = array();
			for ( $id = 1; $id <= self::page_limit_plus_one(); $id++ ) $many[] = $this->project_row( $this->seed_projection( $id ), $has_size_projection );
			return $many;
		}
		$source = array_slice( $source, 0, min( $limit, Free_Library_TOC_Author_Reference_Guard::PAGE_SIZE ) );
		return array_map( function ( $row ) use ( $has_size_projection ) { return $this->project_row( $row, $has_size_projection ); }, $source );
	}

	private function project_row( $source, bool $has_size_projection ): object {
		$row = (object) array( 'version_id' => $source->version_id );
		foreach ( array( 'draft', 'published' ) as $state ) {
			$raw = $source->{'_' . $state . '_json'};
			$hash = $source->{$state . '_content_hash'};
			$bytes = null === $raw ? null : strlen( $raw );
			$projected_json = null === $raw ? null : ( $bytes <= Free_Library_Version_TOC_Service::MAX_JSON_BYTES ? $raw : null );
			if ( null !== $raw && $bytes > Free_Library_Version_TOC_Service::MAX_JSON_BYTES && ! $has_size_projection ) $projected_json = $raw;
			if ( null !== $raw && $bytes > Free_Library_Version_TOC_Service::MAX_JSON_BYTES && null !== $projected_json ) $this->oversized_transferred = true;
			$row->{$state . '_content_hash'} = $hash;
			$row->{$state . '_bytes'} = $bytes;
			$row->{$state . '_json'} = $projected_json;
		}
		return $row;
	}

	private function seed_projection( int $version_id ): object {
		return (object) array( 'version_id' => $version_id, '_draft_json' => null, 'draft_content_hash' => null, '_published_json' => null, 'published_content_hash' => null );
	}

	private static function page_limit_plus_one(): int { return Free_Library_TOC_Author_Reference_Guard::PAGE_SIZE + 1; }
}

require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-database.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-version-toc-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-toc-author-reference-guard.php';

function toc_guard_run( callable $configure, array $author_ids = array( 7 ), bool $all_index_states = false ): array {
	$db = new TOC_Author_Reference_Guard_DB();
	$GLOBALS['wpdb'] = $db;
	$configure( $db );
	$guard = new Free_Library_TOC_Author_Reference_Guard();
	$result = $guard->has_references( $author_ids, $all_index_states );
	$is_error = is_wp_error( $result );
	return array(
		'db' => $db,
		'kind' => $is_error ? 'error' : ( true === $result ? 'true' : ( false === $result ? 'false' : 'invalid' ) ),
		'error_code' => $is_error ? $result->get_error_code() : '',
		'error_message' => $is_error ? $result->get_error_message() : '',
		'error_data' => $is_error ? $result->get_error_data() : array(),
	);
}

function toc_guard_expect( string $name, callable $configure, string $expected, array $author_ids = array( 7 ), bool $all_index_states = false ): array {
	$actual = toc_guard_run( $configure, $author_ids, $all_index_states );
	$db = $actual['db'];
	toc_guard_assert( $expected === $actual['kind'], $name . ': expected ' . $expected . ', got ' . $actual['kind'] . '; code=' . $actual['error_code'] . '; reads=' . json_encode( $db->read_events ) . '; events=' . json_encode( $db->events ) );
	toc_guard_assert( 0 === $db->app_writes, $name . ': guard must not write application data or end a transaction' );
	foreach ( $db->events as $event ) toc_guard_assert( ! preg_match( '/^(START TRANSACTION|COMMIT|ROLLBACK)\b/i', $event ), $name . ': guard changed caller transaction ownership' );
	if ( 'error' === $expected ) {
		toc_guard_assert( 'toc_author_reference_unavailable' === $actual['error_code'], $name . ': error code must be stable and safe' );
		toc_guard_assert( 'The author references could not be checked safely.' === $actual['error_message'], $name . ': error message must be generic and redacted' );
		toc_guard_assert( array( 'status' => 503 ) === $actual['error_data'], $name . ': error data must contain only the safe status' );
	}
	return $actual;
}

$target_snapshot = toc_guard_canonical_snapshot( array( toc_guard_entry( 'a', 7 ) ) );
$nested_snapshot = toc_guard_canonical_snapshot( array( toc_guard_entry( 'root', null, array( toc_guard_entry( 'nested', 7 ) ) ) ) );
$display_only_snapshot = toc_guard_canonical_snapshot( array( toc_guard_entry( 'display', null ) ) );
$empty_snapshot = toc_guard_canonical_snapshot( array() );

$indexed = toc_guard_expect( 'indexed_positive', static function ( $db ) {
	$db->index_rows[] = array( 'author_id' => 7, 'entry_state' => 'draft' );
	$db->index_rows[] = array( 'author_id' => 7, 'entry_state' => 'published' );
	$db->seed_toc_row( 10, array( 'json' => '{', 'hash' => 'bad' ), null );
}, 'true' );
toc_guard_assert( 0 === count( $indexed['db']->page_sql ), 'A positive normalized-index count must short-circuit corrupt canonical storage.' );
toc_guard_expect( 'indexed_multiple_ids', static function ( $db ) { $db->index_rows[] = array( 'author_id' => 42, 'entry_state' => 'published' ); }, 'true', array( 7, 42 ) );
toc_guard_expect( 'maximum_valid_id_list', static function ( $db ) {}, 'false', range( 1, 100 ) );

$default_states = toc_guard_expect( 'default_states_ignore_archived', static function ( $db ) {
	$db->index_rows[] = array( 'author_id' => 7, 'entry_state' => 'archived' );
}, 'false' );
toc_guard_assert( false !== strpos( $default_states['db']->count_query, "entry_state IN ('draft', 'published')" ), 'Default index reads include draft and published states.' );

$all_states = toc_guard_expect( 'all_states_include_archived', static function ( $db ) {
	$db->index_rows[] = array( 'author_id' => 7, 'entry_state' => 'archived' );
}, 'true', array( 7 ), true );
toc_guard_assert( false === strpos( $all_states['db']->count_query, 'entry_state IN' ), 'Delete mode counts all index states.' );

toc_guard_expect( 'nested_draft_reference', static function ( $db ) use ( $nested_snapshot ) { $db->seed_toc_row( 10, $nested_snapshot, null ); }, 'true' );
toc_guard_expect( 'published_reference', static function ( $db ) use ( $target_snapshot ) { $db->seed_toc_row( 11, null, $target_snapshot ); }, 'true' );
$empty_table = toc_guard_expect( 'no_index_or_canonical_rows', static function ( $db ) {}, 'false' );
toc_guard_assert( ! in_array( 'minimum', $empty_table['db']->read_events, true ), 'A NULL MAX proves an empty table without a MIN query.' );
toc_guard_expect( 'display_only_empty_and_absent_are_not_references', static function ( $db ) use ( $display_only_snapshot, $empty_snapshot ) {
	$db->seed_toc_row( 15, $display_only_snapshot, $empty_snapshot );
	$db->seed_toc_row( 16, null, array( 'json' => '', 'hash' => '' ) );
}, 'false' );

$stale_orphan = toc_guard_expect( 'stale_orphan_snapshot_reference', static function ( $db ) use ( $target_snapshot ) { $db->seed_toc_row( 900, $target_snapshot, null ); }, 'true' );
toc_guard_assert( ! in_array( 'version', $stale_orphan['db']->read_events, true ), 'Snapshot verification must not load version/source state.' );

$invalid_ids = array(
	'empty_ids' => array(),
	'duplicate_ids' => array( 7, 7 ),
	'string_id' => array( '7' ),
	'zero_id' => array( 0 ),
	'non_list_ids' => array( 1 => 7 ),
	'over_limit_ids' => range( 1, 101 ),
);
foreach ( $invalid_ids as $name => $ids ) {
	$actual = toc_guard_expect( $name, static function ( $db ) {}, 'error', $ids );
	toc_guard_assert( array() === $actual['db']->read_events, $name . ': malformed IDs must fail before database probes' );
}

foreach ( array( 'idle', 'unknown' ) as $mode ) {
	toc_guard_expect( $mode . '_transaction', static function ( $db ) use ( $mode ) { $db->transaction_mode = $mode; }, 'error' );
}

toc_guard_expect( 'missing_canonical_storage_is_unavailable', static function ( $db ) { $db->missing_table = 'wp_free_library_version_tocs'; }, 'error' );
toc_guard_expect( 'partial_relation_schema_is_unavailable', static function ( $db ) { $db->missing_column_table = 'wp_free_library_version_toc_authors'; }, 'error' );
toc_guard_expect( 'schema_probe_error_is_unavailable', static function ( $db ) { $db->fail_stage = 'schema'; }, 'error' );
toc_guard_expect( 'schema_probe_exception_is_unavailable', static function ( $db ) { $db->throw_stage = 'schema'; }, 'error' );
toc_guard_expect( 'nontransactional_table_is_unavailable', static function ( $db ) { $db->engines['wp_free_library_version_tocs'] = 'MyISAM'; }, 'error' );
toc_guard_expect( 'engine_probe_error_is_unavailable', static function ( $db ) { $db->fail_stage = 'engine'; }, 'error' );

foreach ( array( 'fail', 'throw' ) as $mode ) {
	foreach ( array( 'count', 'high-water', 'minimum', 'page' ) as $stage ) {
		$configure = static function ( $db ) use ( $mode, $stage ) {
			$property = 'throw' === $mode ? 'throw_stage' : 'fail_stage';
			$db->{$property} = $stage;
			if ( in_array( $stage, array( 'minimum', 'page' ), true ) ) $db->seed_toc_row( 1, null, null );
		};
		toc_guard_expect( $mode . '_' . str_replace( '-', '_', $stage ), $configure, 'error' );
	}
}

toc_guard_expect( 'malformed_index_count', static function ( $db ) { $db->count_override_set = true; $db->count_override = 'secret-count'; }, 'error' );
toc_guard_expect( 'malformed_high_water', static function ( $db ) { $db->high_water_override_set = true; $db->high_water_override = 'not-a-version'; }, 'error' );
toc_guard_expect( 'zero_high_water_is_corrupt', static function ( $db ) { $db->seed_toc_row( 0, null, null ); }, 'error' );
toc_guard_expect( 'zero_minimum_with_positive_high_water_is_corrupt', static function ( $db ) { $db->seed_toc_row( 0, null, null ); $db->seed_toc_row( 5, null, null ); }, 'error' );
toc_guard_expect( 'malformed_minimum', static function ( $db ) { $db->seed_toc_row( 1, null, null ); $db->minimum_override_set = true; $db->minimum_override = 'not-a-version'; }, 'error' );

$bad_json = array( 'json' => '{', 'hash' => hash( 'sha256', '{' ) );
toc_guard_expect( 'malformed_json', static function ( $db ) use ( $bad_json ) { $db->seed_toc_row( 1, $bad_json, null ); }, 'error' );
$bad_hash = $target_snapshot;
$bad_hash['hash'] = str_repeat( '0', 64 );
toc_guard_expect( 'hash_mismatch', static function ( $db ) use ( $bad_hash ) { $db->seed_toc_row( 1, $bad_hash, null ); }, 'error' );
$noncanonical_json = array( 'json' => "\n" . $target_snapshot['json'], 'hash' => hash( 'sha256', "\n" . $target_snapshot['json'] ) );
toc_guard_expect( 'noncanonical_json', static function ( $db ) use ( $noncanonical_json ) { $db->seed_toc_row( 1, $noncanonical_json, null ); }, 'error' );

$oversized_raw = str_repeat( 'x', Free_Library_Version_TOC_Service::MAX_JSON_BYTES + 1 );
$oversized = array( 'json' => $oversized_raw, 'hash' => hash( 'sha256', $oversized_raw ) );
$oversize_result = toc_guard_expect( 'oversized_json_is_not_transferred', static function ( $db ) use ( $oversized ) { $db->seed_toc_row( 1, $oversized, null ); }, 'error' );
toc_guard_assert( false === $oversize_result['db']->oversized_transferred, 'Oversized JSON must be nulled by the SQL CASE before transfer.' );
toc_guard_assert( false !== strpos( $oversize_result['db']->page_sql[0] ?? '', 'CASE WHEN OCTET_LENGTH(draft_json) <=' ), 'Page query must guard draft JSON transfer by byte length.' );

toc_guard_expect( 'inconsistent_absence_fails_closed', static function ( $db ) {
	$db->seed_toc_row( 1, null, null );
	$db->toc_rows[1]->draft_content_hash = str_repeat( 'a', 64 );
}, 'error' );
toc_guard_expect( 'byte_length_mismatch_fails_closed', static function ( $db ) use ( $target_snapshot ) {
	$db->seed_toc_row( 1, $target_snapshot, null );
	$db->toc_rows[1]->_draft_json = '[]';
}, 'error' );

$pagination = toc_guard_expect( 'second_page_reference_and_high_water', static function ( $db ) use ( $target_snapshot ) {
	for ( $version_id = 1; $version_id <= 8; $version_id++ ) $db->seed_toc_row( $version_id, null, null );
	$db->seed_toc_row( 9, null, $target_snapshot );
}, 'true' );
toc_guard_assert( array( array( 0, 9, 8 ), array( 8, 9, 8 ) ) === $pagination['db']->page_requests, 'Second-page scan must progress by keyset under the fixed high-water mark.' );
foreach ( $pagination['db']->page_sql as $query ) toc_guard_assert( false === stripos( $query, 'FOR UPDATE' ), 'Canonical TOC scans must not lock TOC rows.' );

$high_water_bound = toc_guard_expect( 'fixed_high_water_ignores_later_insert', static function ( $db ) {
	for ( $version_id = 1; $version_id <= 9; $version_id++ ) $db->seed_toc_row( $version_id, null, null );
	$db->insert_after_page_one = true;
}, 'false' );
toc_guard_assert( array( array( 0, 9, 8 ), array( 8, 9, 8 ) ) === $high_water_bound['db']->page_requests, 'Scan must retain its first MAX(version_id) high-water mark.' );

foreach ( array( 'duplicate_cursor', 'zero_page_id', 'malformed_page_id', 'out_of_bound', 'overflow_page' ) as $mode ) {
	$actual = toc_guard_expect( 'malformed_' . $mode, static function ( $db ) use ( $mode ) {
		for ( $version_id = 1; $version_id <= 9; $version_id++ ) $db->seed_toc_row( $version_id, null, null );
		$db->page_mode = $mode;
	}, 'error' );
	if ( 'duplicate_cursor' === $mode ) toc_guard_assert( 2 === count( $actual['db']->page_requests ), 'Strict progress case must reach the repeated second-page row.' );
}

$empty_canonical = toc_guard_expect( 'empty_array_snapshot_is_valid', static function ( $db ) use ( $empty_snapshot ) { $db->seed_toc_row( 1, $empty_snapshot, null ); }, 'false' );
toc_guard_assert( 1 === count( $empty_canonical['db']->page_sql ), 'A valid empty canonical array is checked once and proves no reference.' );

require_once __DIR__ . '/integration/toc-author-guard-races.php';
$race_diagnostic = editorial_rehearsal_toc_author_race_diagnostic( 0, 1, array( 'error_code' => 'editorial_rehearsal_child_failed', 'error_stage' => 'lock_wait', 'lock_observation' => 'timeout' ), "fixture private diagnostic" );
toc_guard_assert( false !== strpos( $race_diagnostic, 'lock_observation=timeout' ) && false === strpos( $race_diagnostic, 'fixture private' ), 'Finite race diagnostics retain the observation reason without raw stderr.' );
$race_diagnostic = editorial_rehearsal_toc_author_race_diagnostic( 1, 1, array( 'error_code' => 'fixture private', 'error_stage' => 'fixture private', 'lock_observation' => 'fixture private' ), '' );
toc_guard_assert( false !== strpos( $race_diagnostic, 'error_code=other' ) && false !== strpos( $race_diagnostic, 'error_stage=unavailable' ) && false !== strpos( $race_diagnostic, 'lock_observation=unavailable' ) && false === strpos( $race_diagnostic, 'fixture private' ), 'Race diagnostics reject unlisted child fields.' );

echo "TOC author reference guard regression passed.\n";
