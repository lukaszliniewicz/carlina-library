<?php
/**
 * Books that people keep for themselves in a library they share (ADR-0226).
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Answers whose a private work or collection is, and whom it was lent to.
 *
 * With the switch on, a private work is found by its owner and by the people it
 * was shared with, and by nobody else: librarians and administrators have no
 * way round that. Whoever may not see it is told that there is no such work.
 */
final class Free_Library_Own_Works {

	/** Levels at which a work is looked for among what was lent: itself, its whole, and what that is a part of. */
	const LEVELS = 3;
	/** Whose works a list can be narrowed to. */
	const WHOSE = array( 'mine', 'shared', 'everybody' );

	/** Whether people have books of their own here. A library that nobody asked goes on as before. */
	public static function are_kept(): bool {
		return 'on' === get_option( 'free_library_own_works', '' );
	}

	/**
	 * Whether an account may add books of its own: whoever may write here, and not those who only read.
	 *
	 * @param int|null $user Account; whoever asks when left out.
	 */
	public static function may_add( ?int $user = null ): bool {
		if ( ! self::are_kept() ) {
			return false;
		}
		$user = $user ?? (int) get_current_user_id();
		return $user > 0 && user_can( $user, 'edit_posts' );
	}

	/**
	 * How a new part is stored, so that whoever sees the whole sees it, and nobody else.
	 *
	 * @param int $whole Work that it is a part of.
	 * @return array{visibility:string,is_unlisted:bool,access_level:string}|WP_Error|null Null where nothing follows a whole.
	 */
	public static function as_whole( int $whole ): array|WP_Error|null {
		if ( $whole < 1 || ! self::are_kept() ) {
			return null;
		}
		global $wpdb;
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Who may see something is decided on what is stored now.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT visibility, is_unlisted, access_level FROM %i WHERE id = %d', Free_Library_Database::instance()->get_table_name( 'items' ), $whole ) );
		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'db_error', __( 'The item could not be saved.', 'free-library' ), array( 'status' => 500 ) );
		}
		return is_object( $row ) ? array(
			'visibility'   => 'private' === $row->visibility ? 'private' : 'public',
			'is_unlisted'  => ! empty( $row->is_unlisted ),
			'access_level' => '' === (string) $row->access_level ? 'default' : (string) $row->access_level,
		) : null;
	}

	/**
	 * Whether a work or a collection is somebody else's, who keeps it private. It may be lent to the account all the
	 * same. What belongs to a group, or to nobody any more, is not meant.
	 *
	 * @param mixed    $record Raw row of a work or a collection.
	 * @param int|null $user  Account, or zero for a stranger; whoever asks when left out.
	 */
	public static function is_anothers( $record, ?int $user = null ): bool {
		if ( ! self::are_kept() ) {
			return false;
		}
		$row = (array) $record;
		if ( array() === $row ) {
			return false;
		}
		// A row that was read without these two says nothing. Then it is kept from whoever asks.
		if ( ! array_key_exists( 'visibility', $row ) || ! array_key_exists( 'author_id', $row ) ) {
			return true;
		}
		$owner = (int) $row['author_id'];
		return 'private' === (string) ( $row['visibility'] ?? '' ) && $owner > 0 && $owner !== ( $user ?? (int) get_current_user_id() ) && (int) ( $row['bp_group_id'] ?? 0 ) < 1;
	}

	/**
	 * Whether the visibility of one row may change by itself. Where people keep books of their own, a work is private or
	 * not together with its parts and its files, and its owner says so. The question "Who sees it?" does all of that.
	 *
	 * @param mixed    $record Row of the work as it is stored.
	 * @param int|null $user   Account; whoever asks when left out.
	 * @return true|WP_Error
	 */
	public static function visibility_change( $record, ?int $user = null ): bool|WP_Error {
		if ( ! self::are_kept() ) {
			return true;
		}
		$row   = (array) $record;
		$whole = (int) ( $row['id'] ?? 0 );
		if ( (int) ( $row['author_id'] ?? 0 ) === ( $user ?? (int) get_current_user_id() ) && (int) ( $row['parent_id'] ?? 0 ) < 1 ) {
			global $wpdb;
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Decided on what is stored now.
			$part = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE parent_id = %d LIMIT 1', Free_Library_Database::instance()->get_table_name( 'items' ), $whole ) );
			if ( ! empty( $wpdb->last_error ) ) {
				return new WP_Error( 'db_error', __( 'The item could not be saved.', 'free-library' ), array( 'status' => 500 ) );
			}
			if ( null === $part ) {
				return true;
			}
		}
		return new WP_Error(
			'item_audience_elsewhere',
			__( 'Who sees this work is changed for all of it at once, under “Who sees it?”.', 'free-library' ),
			array(
				'status' => 409,
				'route'  => 'items/' . $whole . '/audience',
			)
		);
	}

	/**
	 * What the address of a new work or collection is made of: its title, but for a private one something that says
	 * nothing. The second of a title gets a number, which would tell of the first.
	 *
	 * @param string $title      Title as it would stand in an address.
	 * @param string $visibility `private` or `public`.
	 * @param string $kind       Word that a private one's address starts with.
	 */
	public static function address( string $title, string $visibility, string $kind ): string {
		return 'private' === $visibility && self::are_kept() ? $kind . '-' . bin2hex( random_bytes( 6 ) ) : $title;
	}

	/**
	 * SQL for the works that were lent to an account: by name, on a shelf that was, or with the whole they are a part of.
	 *
	 * A shelf lends only what its owner owns. A part goes along only with a whole of the same owner that is private too.
	 *
	 * @param string $alias Alias of the items table in the caller's query.
	 * @param int    $user  Account.
	 * @param int    $level Only for the levels above the first.
	 * @return array{sql:string,query_params:list<int>}
	 */
	public static function lent_sql( string $alias, int $user, int $level = 1 ): array {
		if ( $user < 1 ) {
			return array(
				'sql'          => '0 = 1',
				'query_params' => array(),
			);
		}
		$database = Free_Library_Database::instance();
		$access   = $database->get_table_name( 'shared_access' );
		$shelves  = $database->get_table_name( 'collections' );
		$held     = $database->get_table_name( 'collection_relationships' );
		$sql      = "EXISTS (SELECT 1 FROM {$access} lent_{$level} WHERE lent_{$level}.user_id = %d AND ((lent_{$level}.entity_type = 'item' AND lent_{$level}.entity_id = {$alias}.id)"
			. " OR (lent_{$level}.entity_type = 'collection' AND EXISTS (SELECT 1 FROM {$shelves} shelf_{$level} INNER JOIN {$held} held_{$level} ON held_{$level}.collection_id = shelf_{$level}.id"
			. " WHERE shelf_{$level}.id = lent_{$level}.entity_id AND held_{$level}.item_id = {$alias}.id AND shelf_{$level}.author_id = {$alias}.author_id AND shelf_{$level}.visibility = 'private' AND shelf_{$level}.bp_group_id = 0))))";
		$values   = array( $user );
		if ( $level < self::LEVELS ) {
			$whole = "whole_{$level}";
			$above = self::lent_sql( $whole, $user, $level + 1 );
			$items = $database->get_table_name( 'items' );
			$sql   = "({$sql} OR ({$alias}.parent_id > 0 AND EXISTS (SELECT 1 FROM {$items} {$whole} WHERE {$whole}.id = {$alias}.parent_id AND {$whole}.author_id = {$alias}.author_id AND {$whole}.visibility = 'private' AND {$above['sql']})))";
			array_push( $values, ...$above['query_params'] );
		}
		return array(
			'sql'          => $sql,
			'query_params' => $values,
		);
	}

	/**
	 * Private works that come with the shelves that somebody lent to an account.
	 *
	 * @param int $user Account.
	 * @return list<int>|null By number; null when the database could not say.
	 */
	public static function on_lent_shelves( int $user ): ?array {
		if ( $user < 1 || ! self::are_kept() ) {
			return array();
		}
		global $wpdb;
		$database         = Free_Library_Database::instance();
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Who may see something is decided on what is stored now.
		$found = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT work.id FROM %i lent
				INNER JOIN %i shelf ON shelf.id = lent.entity_id AND shelf.visibility = 'private' AND shelf.bp_group_id = 0
				INNER JOIN %i held ON held.collection_id = shelf.id
				INNER JOIN %i work ON work.id = held.item_id AND work.visibility = 'private' AND work.author_id = shelf.author_id
				WHERE lent.entity_type = 'collection' AND lent.user_id = %d ORDER BY work.id",
				$database->get_table_name( 'shared_access' ),
				$database->get_table_name( 'collections' ),
				$database->get_table_name( 'collection_relationships' ),
				$database->get_table_name( 'items' ),
				$user
			)
		);
		return empty( $wpdb->last_error ) ? array_map( 'intval', $found ) : null;
	}

	/**
	 * SQL that leaves out every private work of others, also one that was lent. For lists of what an account may change.
	 *
	 * @param string $alias Alias of the items table in the caller's query.
	 * @param int    $user  Account.
	 * @return array{sql:string,query_params:list<int>}|null Null where nothing is kept that way.
	 */
	public static function not_anothers_sql( string $alias, int $user ): ?array {
		return ! self::are_kept() ? null : array(
			'sql'          => "({$alias}.visibility <> 'private' OR {$alias}.author_id IN (0, %d))",
			'query_params' => array( $user ),
		);
	}

	/**
	 * Of all works, those that an account must not learn of. For numbers and lists that are counted in PHP.
	 *
	 * @param int $user Account.
	 * @return array<int,true> By number.
	 * @throws RuntimeException When the database could not say.
	 */
	public static function untold( int $user ): array {
		global $wpdb;
		$known = self::known_sql( 'i', $user );
		if ( null === $known ) {
			return array();
		}
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The condition is made here from fixed names and placeholders.
		$found = $wpdb->get_col( $wpdb->prepare( "SELECT i.id FROM %i i WHERE i.visibility = 'private' AND NOT {$known['sql']}", array_merge( array( Free_Library_Database::instance()->get_table_name( 'items' ) ), $known['query_params'] ) ) );
		if ( ! is_array( $found ) || ! empty( $wpdb->last_error ) ) {
			throw new RuntimeException( 'The database could not be read.' );
		}
		return array_fill_keys( array_map( 'intval', $found ), true );
	}

	/**
	 * SQL that leaves out what other people keep to themselves. For lists that ask nothing else about who may see a work.
	 *
	 * @param string   $alias Alias of the items table in the caller's query.
	 * @param int|null $user  Account; whoever asks when left out.
	 * @return array{sql:string,query_params:list<int>}|null Null where nothing is kept that way.
	 */
	public static function known_sql( string $alias, ?int $user = null ): ?array {
		if ( ! self::are_kept() ) {
			return null;
		}
		$user = $user ?? (int) get_current_user_id();
		$lent = self::lent_sql( $alias, $user );
		return array(
			'sql'          => "({$alias}.visibility <> 'private' OR {$alias}.author_id IN (0, %d) OR ({$alias}.status = 'publish' AND {$lent['sql']}))",
			'query_params' => array_merge( array( $user ), $lent['query_params'] ),
		);
	}

	/**
	 * SQL for one of three heaps: what an account keeps to itself or shares by name, what others share with it, and what
	 * is everybody's. Each work lies on one of them. The caller asks who may see a work.
	 *
	 * @param string $whose One of WHOSE.
	 * @param string $alias Alias of the items table in the caller's query.
	 * @param int    $user  Account.
	 * @return array{sql:string,query_params:list<int>}|null Null where there is no such heap.
	 */
	public static function whose_sql( string $whose, string $alias, int $user ): ?array {
		if ( ! self::are_kept() || $user < 1 || ! in_array( $whose, self::WHOSE, true ) ) {
			return null;
		}
		if ( 'everybody' === $whose ) {
			return array(
				'sql'          => "{$alias}.visibility <> 'private'",
				'query_params' => array(),
			);
		}
		return array(
			'sql'          => "({$alias}.visibility = 'private' AND {$alias}.author_id " . ( 'mine' === $whose ? '=' : '<>' ) . ' %d)',
			'query_params' => array( $user ),
		);
	}

	/**
	 * Who sees the private works of a page: told to their owner, and to whom they were lent, from whom they are.
	 *
	 * @param array<array-key,mixed> $items Raw rows of works that the account may see.
	 * @param int                    $user  Account.
	 * @return array<int,array{mine:bool,people:int,link:bool,from:string}>|null By number, without those that are nobody's or everybody's. Null when the database could not say.
	 */
	public static function kept( array $items, int $user ): ?array {
		if ( $user < 1 || ! self::are_kept() ) {
			return array();
		}
		$kept   = array();
		$chains = array();
		foreach ( $items as $item ) {
			$row   = (array) $item;
			$owner = (int) ( $row['author_id'] ?? 0 );
			if ( 'private' !== (string) ( $row['visibility'] ?? '' ) || $owner < 1 ) {
				continue;
			}
			$id          = (int) $row['id'];
			$keeper      = $owner === $user ? false : get_userdata( $owner );
			$kept[ $id ] = array(
				'mine'   => $owner === $user,
				'people' => 0,
				'link'   => false,
				'from'   => $keeper ? (string) $keeper->display_name : '',
			);
			if ( $owner === $user ) {
				$chains[ $id ] = array( $id, (int) ( $row['parent_id'] ?? 0 ) );
			}
		}
		if ( array() === $chains ) {
			return $kept;
		}

		// What was lent with a whole was lent as well.
		$database = Free_Library_Database::instance();
		$items    = $database->get_table_name( 'items' );
		for ( $level = 1; $level < self::LEVELS; $level++ ) {
			$wholes = self::rows( "SELECT id, parent_id FROM %i WHERE visibility = 'private' AND author_id = %d AND id IN (", array( $items, $user ), array_column( $chains, $level ) );
			if ( null === $wholes ) {
				return null;
			}
			$above = array_column( $wholes, 'parent_id', 'id' );
			foreach ( $chains as $id => $chain ) {
				if ( isset( $above[ $chain[ $level ] ] ) ) {
					$chains[ $id ][] = (int) $above[ $chain[ $level ] ];
				} else {
					// Somebody else's whole, or none: it lends nothing.
					$chains[ $id ][ $level ] = 0;
					$chains[ $id ][]         = 0;
				}
			}
		}
		$asked   = array_merge( ...array_values( array_map( static fn( array $chain ): array => array_slice( $chain, 0, self::LEVELS ), $chains ) ) );
		$access  = $database->get_table_name( 'shared_access' );
		$shelves = $database->get_table_name( 'collections' );
		$held    = $database->get_table_name( 'collection_relationships' );
		$links   = $database->get_table_name( 'share_links' );
		$now     = gmdate( 'Y-m-d H:i:s' );
		$answers = array(
			self::rows( "SELECT entity_id AS item, user_id AS who FROM %i WHERE entity_type = 'item' AND entity_id IN (", array( $access ), $asked ),
			self::rows( "SELECT held.item_id AS item, lent.user_id AS who FROM %i lent INNER JOIN %i shelf ON shelf.id = lent.entity_id AND shelf.author_id = %d AND shelf.visibility = 'private' AND shelf.bp_group_id = 0 INNER JOIN %i held ON held.collection_id = shelf.id WHERE lent.entity_type = 'collection' AND held.item_id IN (", array( $access, $shelves, $user, $held ), $asked ),
			self::rows( "SELECT object_id AS item, 0 AS who FROM %i WHERE object_type = 'item' AND ended_at IS NULL AND (ends_at IS NULL OR ends_at >= %s) AND object_id IN (", array( $links, $now ), $asked ),
			self::rows( "SELECT held.item_id AS item, 0 AS who FROM %i link INNER JOIN %i held ON held.collection_id = link.object_id WHERE link.object_type = 'collection' AND link.ended_at IS NULL AND (link.ends_at IS NULL OR link.ends_at >= %s) AND held.item_id IN (", array( $links, $held, $now ), $asked ),
			// Links from before links had names and an end.
			self::rows( "SELECT id AS item, 0 AS who FROM %i WHERE sharing_token <> '' AND id IN (", array( $items ), $asked ),
			self::rows( "SELECT held.item_id AS item, 0 AS who FROM %i shelf INNER JOIN %i held ON held.collection_id = shelf.id WHERE shelf.sharing_token <> '' AND shelf.author_id = %d AND held.item_id IN (", array( $shelves, $held, $user ), $asked ),
		);
		$seen    = array();
		foreach ( $answers as $rows ) {
			if ( null === $rows ) {
				return null;
			}
			foreach ( $rows as $row ) {
				$seen[ (int) $row['item'] ][ (int) $row['who'] ] = true;
			}
		}
		foreach ( $chains as $id => $chain ) {
			$who                   = array_replace( array(), ...array_map( static fn( int $one ): array => $seen[ $one ] ?? array(), array_slice( $chain, 0, self::LEVELS ) ) );
			$kept[ $id ]['link']   = isset( $who[0] );
			$kept[ $id ]['people'] = count( array_diff_key( $who, array( 0 => true, $user => true ) ) );
		}
		return $kept;
	}

	/**
	 * Read rows for a list of works.
	 *
	 * @param string           $sql    Statement up to the opening bracket of its list, fixed in the code.
	 * @param list<int|string> $values Values before the list.
	 * @param array<int,int>   $ids    Works.
	 * @return list<array<string,mixed>>|null Null when the database could not say.
	 */
	private static function rows( string $sql, array $values, array $ids ): ?array {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( $ids ) ) );
		if ( array() === $ids ) {
			return array();
		}
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- The statement is fixed in this class; every value has its placeholder.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( $values, $ids ) ), ARRAY_A );
		return is_array( $rows ) && empty( $wpdb->last_error ) ? $rows : null;
	}

	/**
	 * Whether a private work was lent to an account.
	 *
	 * @param int  $item      Work.
	 * @param int  $user      Account.
	 * @param bool $available False when the database could not say.
	 */
	public static function lends( int $item, int $user, bool &$available ): bool {
		global $wpdb;
		$available = true;
		if ( $item < 1 || $user < 1 || ! self::are_kept() ) {
			return false;
		}
		$lent             = self::lent_sql( 'i', $user );
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The condition is made above from fixed names and placeholders. A permission is read as it is now.
		$found = $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM %i i WHERE i.id = %d AND i.status = 'publish' AND i.visibility = 'private' AND {$lent['sql']}", array_merge( array( Free_Library_Database::instance()->get_table_name( 'items' ), $item ), $lent['query_params'] ) ) );
		if ( ! empty( $wpdb->last_error ) ) {
			$available = false;
			return false;
		}
		return null !== $found;
	}
}
