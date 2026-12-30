<?php
/**
 * The folders that the works of the library lie in (ADR-0223).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Owners', false ) ) {
	require_once __DIR__ . '/class-free-library-source-owners.php';
}

/**
 * Reads the library by the folders of its sources, one level at a time.
 *
 * A work is where its files are. A part, such as a volume or an issue, counts
 * as the whole it belongs to. Which works there are is what the catalogue would
 * show the person who asks; names of folders are for people who manage sources.
 */
final class Free_Library_Source_Folders {
	/** How long the name of a folder must be for a longer title to count as cut short in it. */
	const CUT_SHORT = 20;

	/** From how many on it is quicker to ask about all works than to name them. */
	const MANY = 5000;

	/**
	 * Collaborators: sources (source service), works (item read service). Callable: may.
	 *
	 * @var array<string,mixed>
	 */
	private array $ports;

	/**
	 * Take the collaborators.
	 *
	 * @param array<string,mixed> $ports Replacements for tests.
	 */
	public function __construct( array $ports = array() ) {
		$this->ports = $ports + array(
			'sources' => null,
			'works'   => null,
			'may'     => null,
		);
	}

	/**
	 * Whether there is anything to show this account, for the menu.
	 *
	 * @param int $user Account, or 0 for whoever asks.
	 */
	public static function are_there( int $user = 0 ): bool {
		global $wpdb;
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		if ( null === $tables ) {
			return false;
		}
		$user = $user > 0 ? $user : ( function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0 );
		// A library that never had a source may have no such table.
		$before = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnsupportedIdentifierPlaceholder -- The plugin's own tables, one row by their key.
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT s.source_uuid FROM %i s WHERE EXISTS ( SELECT 1 FROM %i l WHERE l.source_id = s.id )', $tables['catalogue_sources'], $tables['source_version_links'] ) );
		$wpdb->suppress_errors( $before );
		foreach ( (array) $ids as $source_uuid ) {
			if ( is_string( $source_uuid ) && '' !== $source_uuid && Free_Library_Source_Owners::is_open_to( $source_uuid, $user ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether an account may use the folders view: it looks after sources by
	 * capability, or owns a source.
	 *
	 * @param int $user Account, or 0 for whoever asks.
	 */
	public static function may_use( int $user = 0 ): bool {
		$user = $user > 0 ? $user : ( function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0 );
		if ( $user < 1 ) {
			return false;
		}
		return Free_Library_Source_Owners::is_open_to( '', $user ) || Free_Library_Source_Owners::owns_any( $user );
	}

	/**
	 * Whether this account may see the folders of a source. Another person's source is not there.
	 *
	 * @param string $source_id Source UUID.
	 * @param int    $user      Account, or 0 for whoever asks.
	 */
	public function may_see_source( string $source_id, int $user = 0 ): bool {
		$user = $user > 0 ? $user : ( function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0 );
		if ( $user < 1 ) {
			return false;
		}
		if ( Free_Library_Source_Owners::of( $source_id ) > 0 ) {
			return Free_Library_Source_Owners::is_open_to( $source_id, $user );
		}
		return $this->capability( $user );
	}

	/**
	 * Whether an account may look after everybody's sources by capability, with a test port.
	 *
	 * @param int $user Account.
	 */
	private function capability( int $user ): bool {
		if ( null !== ( $this->ports['may'] ?? null ) ) {
			return (bool) call_user_func( $this->ports['may'], $user );
		}
		return Free_Library_Source_Owners::is_open_to( '', $user );
	}

	/**
	 * Whether this account may use the folders view, with a test port.
	 *
	 * @param int $user Account.
	 */
	private function user_may_use( int $user ): bool {
		return $user > 0 && ( $this->capability( $user ) || Free_Library_Source_Owners::owns_any( $user ) );
	}

	/**
	 * The account that asks.
	 */
	private function current_user(): int {
		return function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
	}

	/** The refusal for an account that may see no folders. */
	private static function forbidden(): WP_Error {
		return new WP_Error( 'rest_forbidden', __( 'You do not have permission to manage sources.', 'free-library' ), array( 'status' => 403 ) );
	}

	/**
	 * Where to begin: the sources that have works in the library, or the folder of the
	 * only one.
	 *
	 * @return array<string,mixed>|WP_Error With `sources` and how many are `unread`, or as level().
	 */
	public function start(): array|WP_Error {
		global $wpdb;
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		if ( null === $tables ) {
			return self::unavailable();
		}
		// The tables of sources are only there where sources were set up.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Whether the plugin's own table exists.
		$there = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $tables['source_version_links'] ) ) );
		if ( null === $there && '' === (string) $wpdb->last_error ) {
			return array(
				'sources' => array(),
				'unread'  => 0,
			);
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnsupportedIdentifierPlaceholder -- The plugin's own tables.
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT s.source_uuid FROM %i l INNER JOIN %i s ON s.id = l.source_id', $tables['source_version_links'], $tables['catalogue_sources'] ) );
		if ( '' !== (string) $wpdb->last_error ) {
			return self::unavailable();
		}
		$user   = $this->current_user();
		$ids    = array_values( array_filter( array_map( 'strval', $ids ), fn( string $source_uuid ): bool => $this->may_see_source( $source_uuid, $user ) ) );
		$known  = array_filter( $this->places( $ids ), static fn( array $place ): bool => ! $place['missing'] );
		$places = array_filter( $known, static fn( array $place ): bool => null !== $place['folder'] );
		$unread = count( $known ) - count( $places );
		if ( $unread && ! $places ) {
			return self::unavailable();
		}
		if ( 1 === count( $places ) && ! $unread ) {
			return $this->level( (string) array_key_first( $places ), '' );
		}
		$works = $this->works( 's.source_uuid AS name', '1 = 1', array() );
		if ( is_wp_error( $works ) ) {
			return $works;
		}
		$sources = array();
		foreach ( array_intersect_key( $places, $works ) as $id => $place ) {
			$sources[] = array(
				'id'    => (string) $id,
				'name'  => (string) $place['label'],
				'works' => count( $works[ $id ] ),
			);
		}
		usort( $sources, static fn( array $a, array $b ): int => strnatcasecmp( $a['name'], $b['name'] ) );
		return array(
			'sources' => $sources,
			'unread'  => $unread,
		);
	}

	/**
	 * One folder: the folders in it with the number of their works, and the works that lie here, by title.
	 *
	 * A folder that holds nothing but one work and is named after it is not told
	 * as a folder: its work is told as one that lies here.
	 *
	 * @param string $source_id Source UUID.
	 * @param string $folder    Path within the source; empty for the source itself.
	 * @return array<string,mixed>|WP_Error
	 */
	public function level( string $source_id, string $folder ): array|WP_Error {
		$place = $this->place( $source_id, $folder );
		if ( is_wp_error( $place ) ) {
			return $place;
		}
		// Nothing for a file that lies here, `folder/` for one in a folder, `folder/other` for one further down.
		$rest  = 'SUBSTRING(o.locator_ref, ' . ( strlen( $place['prefix'] ) + 1 ) . ')';
		$below = "SUBSTRING({$rest}, LOCATE('/', {$rest}) + 1)";
		$in    = $this->works( "IF(LOCATE('/', {$rest}) = 0, '', IF(LOCATE('/', {$below}) = 0, CONCAT(SUBSTRING_INDEX({$rest}, '/', 1), '/'), SUBSTRING_INDEX({$rest}, '/', 2))) AS name", $place['sql'], $place['values'] );
		if ( is_wp_error( $in ) ) {
			return $in;
		}
		$all    = array_replace( array(), ...array_values( $in ) );
		$works  = $in[''] ?? array();
		$within = array();
		$deeper = array();
		unset( $in[''] );
		foreach ( $in as $name => $ids ) {
			list( $first, $second ) = explode( '/', (string) $name, 2 );
			$within[ $first ]       = ( $within[ $first ] ?? array() ) + $ids;
			if ( '' !== $second ) {
				$deeper[ $first ][ $second ] = $ids;
			}
		}
		$alone  = array_filter( array_merge( array_values( $within ), array_values( $in ) ), static fn( array $ids ): bool => 1 === count( $ids ) );
		$titles = $this->titles( array_keys( array_replace( $works, ...$alone ) ) );
		if ( is_wp_error( $titles ) ) {
			return $titles;
		}
		$is_one_work = static fn( array $ids, $name ): bool => 1 === count( $ids ) && self::is_named_after( (string) $name, $titles[ array_key_first( $ids ) ] ?? '' );
		$folders     = array();
		foreach ( $within as $name => $ids ) {
			if ( $is_one_work( $ids, $name ) ) {
				$works += $ids;
				continue;
			}
			$folders[] = array(
				'name'    => (string) $name,
				'path'    => ( '' === $folder ? '' : $folder . '/' ) . $name,
				'works'   => count( $ids ),
				'folders' => array() !== array_diff_key( $deeper[ $name ] ?? array(), array_filter( $deeper[ $name ] ?? array(), $is_one_work, ARRAY_FILTER_USE_BOTH ) ),
			);
		}
		$works = self::by_title( array_keys( $works ), $titles );
		usort( $folders, static fn( array $a, array $b ): int => strnatcasecmp( $a['name'], $b['name'] ) ? : strcmp( $a['name'], $b['name'] ) );
		return array(
			'source'  => array(
				'id'   => $source_id,
				'name' => $place['name'],
			),
			'folder'  => $folder,
			'folders' => $folders,
			'works'   => $works,
			'total'   => count( $all ),
		);
	}

	/**
	 * Works in the order of their titles.
	 *
	 * @param list<int>         $works  Works.
	 * @param array<int,string> $titles Titles by work.
	 * @return list<int>
	 */
	private static function by_title( array $works, array $titles ): array {
		$plain = array_map( 'remove_accents', $titles );
		usort( $works, static fn( int $a, int $b ): int => strnatcasecmp( $plain[ $a ] ?? '', $plain[ $b ] ?? '' ) ? : $a <=> $b );
		return $works;
	}

	/**
	 * Every work in a folder and in all folders below it, by title.
	 *
	 * @param string $source_id Source UUID.
	 * @param string $folder    Path within the source.
	 * @return array{works:list<int>}|WP_Error
	 */
	public function works_below( string $source_id, string $folder ): array|WP_Error {
		$place = $this->place( $source_id, $folder );
		$works = is_wp_error( $place ) ? $place : $this->works( "'' AS name", $place['sql'], $place['values'] );
		if ( is_wp_error( $works ) ) {
			return $works;
		}
		$works  = array_keys( $works[''] ?? array() );
		$titles = $this->titles( $works );
		return is_wp_error( $titles ) ? $titles : array( 'works' => self::by_title( $works, $titles ) );
	}

	/**
	 * Where a folder is, as a condition on the paths of files.
	 *
	 * @param string $source_id Source UUID.
	 * @param string $folder    Path within the source.
	 * @return array{name:string,prefix:string,sql:string,values:list<string>}|WP_Error
	 */
	private function place( string $source_id, string $folder ): array|WP_Error {
		if ( 1 !== preg_match( '/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/D', $source_id ) || ( '' !== $folder && ! Free_Library_Local_Mount_Allowlist::valid_locator( $folder ) ) ) {
			return new WP_Error( 'source_folders_invalid', __( 'There is no such folder.', 'free-library' ), array( 'status' => 400 ) );
		}
		$user = $this->current_user();
		if ( ! $this->user_may_use( $user ) ) {
			return self::forbidden();
		}
		if ( ! $this->may_see_source( $source_id, $user ) ) {
			return new WP_Error( 'source_folders_not_found', __( 'There is no such folder.', 'free-library' ), array( 'status' => 404 ) );
		}
		$place = $this->places( array( $source_id ) )[ $source_id ] ?? null;
		if ( null === $place || $place['missing'] ) {
			return new WP_Error( 'source_folders_not_found', __( 'There is no such folder.', 'free-library' ), array( 'status' => 404 ) );
		}
		if ( null === $place['folder'] ) {
			return self::unavailable();
		}
		$prefix = implode( '/', array_filter( array( $place['folder'], $folder ), static fn( string $part ): bool => '' !== $part ) );
		$prefix = '' === $prefix ? '' : $prefix . '/';
		return array(
			'name'   => (string) $place['label'],
			'prefix' => $prefix,
			// Paths are stored as bytes, so this compares exactly, and nothing in a name is a wildcard.
			'sql'    => 's.source_uuid = %s AND LEFT(o.locator_ref, ' . strlen( $prefix ) . ') = %s',
			'values' => array( $source_id, $prefix ),
		);
	}

	/**
	 * The names of sources and the folders they read.
	 *
	 * @param list<string> $source_ids Source UUIDs.
	 * @return array<string,array{label:string|null,folder:string|null,missing:bool}>
	 */
	private function places( array $source_ids ): array {
		return ( $this->ports['sources'] ?? new Free_Library_Source_Service() )->places( $source_ids );
	}

	/**
	 * The works that have files in some place, by a name that each file gives.
	 *
	 * The paths are read first and the works after them: to ask about each work
	 * while reading paths takes seconds in a library of many thousand.
	 *
	 * @param string       $name   Gives `name`, fixed in the code: `s` is the source, `o` the file.
	 * @param string       $where  Condition, fixed in the code.
	 * @param list<string> $values Values of the condition.
	 * @return array<array-key,array<int,true>>|WP_Error Work IDs as keys, by name.
	 */
	private function works( string $name, string $where, array $values ): array|WP_Error {
		global $wpdb;
		$user = $this->current_user();
		if ( ! $this->user_may_use( $user ) ) {
			return self::forbidden();
		}
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		if ( null === $tables ) {
			return self::unavailable();
		}
		$sql = "SELECT l.item_id, s.source_uuid AS source_uuid, {$name} FROM {$tables['source_version_links']} l INNER JOIN {$tables['catalogue_sources']} s ON s.id = l.source_id INNER JOIN {$tables['source_objects']} o ON o.id = l.source_object_id WHERE {$where}";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- The plugin's own tables; the statement is made of fixed fragments, and every value is passed to prepare().
		$files = $wpdb->get_results( $values ? $wpdb->prepare( $sql, $values ) : $sql, ARRAY_A );
		if ( ! is_array( $files ) || '' !== (string) $wpdb->last_error ) {
			return self::unavailable();
		}
		$files  = array_values( array_filter( $files, fn( array $file ): bool => $this->may_see_source( (string) ( $file['source_uuid'] ?? '' ), $user ) ) );
		$items  = array_values( array_unique( array_map( 'intval', array_column( $files, 'item_id' ) ) ) );
		$wholes = $this->wholes( $items );
		if ( is_wp_error( $wholes ) ) {
			return $wholes;
		}
		$among = array_values( array_unique( array_map( static fn( int $id ): int => $wholes[ $id ] ?? $id, $items ) ) );
		$seen  = ( $this->ports['works'] ?? new Free_Library_Item_Read_Service() )->get_catalogue_work_ids( count( $among ) > self::MANY ? null : $among );
		if ( is_wp_error( $seen ) ) {
			return $seen;
		}
		$seen  = array_fill_keys( $seen, true );
		$works = array();
		foreach ( $files as $file ) {
			$work = $wholes[ (int) $file['item_id'] ] ?? (int) $file['item_id'];
			if ( isset( $seen[ $work ] ) ) {
				$works[ $file['name'] ][ $work ] = true;
			}
		}
		return $works;
	}

	/**
	 * The works that parts belong to, such as the periodical of an issue.
	 *
	 * @param list<int> $items Items.
	 * @return array<int,int>|WP_Error By part. A work of its own is not in it.
	 */
	private function wholes( array $items ): array|WP_Error {
		global $wpdb;
		$table = Free_Library_Database::instance()->get_table_name( 'items' );
		$every = count( $items ) > self::MANY;
		$above = array();
		$ask   = $items;
		// One level at a time, or all parts of the library at once when there are many works to ask about.
		while ( $ask ) {
			$among = $every ? '' : ' AND id IN (' . implode( ',', array_fill( 0, count( $ask ), '%d' ) ) . ')';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The plugin's own table, and one placeholder for each work.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, parent_id FROM %i WHERE parent_id > 0' . $among, array( $table, ...( $every ? array() : $ask ) ) ), ARRAY_A );
			if ( ! is_array( $rows ) || '' !== (string) $wpdb->last_error ) {
				return self::unavailable();
			}
			$found  = array_map( 'intval', array_column( $rows, 'parent_id', 'id' ) );
			$above += $found;
			$ask    = $every ? array() : array_values( array_diff( array_unique( $found ), array_keys( $above ) ) );
		}
		$wholes = array();
		foreach ( $items as $item ) {
			$passed = array();
			$work   = $item;
			while ( isset( $above[ $work ] ) && ! isset( $passed[ $work ] ) ) {
				$passed[ $work ] = true;
				$work            = $above[ $work ];
			}
			if ( $work !== $item ) {
				$wholes[ $item ] = $work;
			}
		}
		return $wholes;
	}

	/**
	 * The titles of works.
	 *
	 * @param list<int> $ids Works.
	 * @return array<int,string>|WP_Error
	 */
	private function titles( array $ids ): array|WP_Error {
		global $wpdb;
		$table  = Free_Library_Database::instance()->get_table_name( 'items' );
		$titles = array();
		foreach ( array_chunk( $ids, self::MANY ) as $some ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The plugin's own table, and one placeholder for each work.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, title FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $some ), '%d' ) ) . ')', array( $table, ...$some ) ), ARRAY_A );
			if ( ! is_array( $rows ) || '' !== (string) $wpdb->last_error ) {
				return self::unavailable();
			}
			$titles += array_map( array( Free_Library_Stored_Text::class, 'read' ), array_column( $rows, 'title', 'id' ) );
		}
		return $titles;
	}

	/**
	 * Whether a folder is named after the one work in it, as Calibre and many people do.
	 *
	 * @param string $folder Name of the folder.
	 * @param string $title  Title of the work.
	 */
	private static function is_named_after( string $folder, string $title ): bool {
		$words = static fn( string $text ): string => trim( (string) preg_replace( '/[^\p{L}\p{N}]+/u', ' ', mb_strtolower( remove_accents( $text ) ) ) );
		$name  = $words( $folder );
		$main  = $words( (string) preg_replace( '/(?:: | [-–—(\[]).*$/us', '', $title ) );
		if ( '' === $name || '' === $main ) {
			return false;
		}
		if ( str_contains( " {$name} ", " {$main} " ) ) {
			return true;
		}
		// Calibre cuts long titles short and adds a number.
		$short = $words( (string) preg_replace( '/ \(\d+\)$/D', '', $folder ) );
		return mb_strlen( $short ) >= self::CUT_SHORT && str_starts_with( $words( $title ), $short );
	}

	/** The answer when the database gives none. */
	private static function unavailable(): WP_Error {
		return new WP_Error( 'source_folders_unavailable', __( 'The folders could not be read. Please try again.', 'free-library' ), array( 'status' => 503 ) );
	}
}
