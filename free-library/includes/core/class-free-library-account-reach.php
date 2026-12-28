<?php
/**
 * What one account sees of a library that is for members (ADR-0220).
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps and answers which collections and categories an account is limited to.
 *
 * A limit only ever takes away. It never opens a work, a collection or a file
 * that the account would not see without it, and it leaves alone what anybody
 * sees without an account. Editors and administrators have none: whoever asks
 * here has looked at that first.
 */
final class Free_Library_Account_Reach {

	/** Metadata of an account. An account without it sees everything. */
	const KEY = '_free_library_reach';
	/** Collections and categories that can be chosen, each. */
	const MOST = 500;
	/** Levels of collections or categories that are followed downwards. */
	const DEPTH = 256;
	/**
	 * How many levels a work and its parts are followed upwards: a work, its part, the part of that, and so on.
	 */
	const PARTS = 8;

	/**
	 * Numbers with everything beneath them, by kind and question, for this request.
	 *
	 * @var array<string,list<int>>
	 */
	private static $beneath = array();
	/**
	 * Collections that librarians shared with an account, by account, for this request.
	 *
	 * @var array<int,list<int>>
	 */
	private static $given = array();
	/**
	 * Whether something that a limit consists of could not be read since this was last reset.
	 *
	 * @var bool
	 */
	private static $unread = false;

	/**
	 * What an account is limited to, as it was chosen.
	 *
	 * WordPress reads all metadata of an account at once, its sessions with it,
	 * so nobody is logged in where this could not be read.
	 *
	 * @param int $user Account.
	 * @return array{collections:list<int>,categories:list<int>}|null Null for everything. What cannot be understood is nothing.
	 */
	public static function of( int $user ): ?array {
		if ( $user < 1 || ! function_exists( 'get_user_meta' ) ) {
			return null;
		}
		$kept = get_user_meta( $user, self::KEY, false );
		if ( ! is_array( $kept ) || array() === $kept ) {
			return null;
		}
		$reach = 1 === count( $kept ) ? self::shaped( reset( $kept ) ) : null;
		return $reach ?? array(
			'collections' => array(),
			'categories'  => array(),
		);
	}

	/**
	 * Whether an account is limited.
	 *
	 * @param int $user Account, or zero for the one that asks now.
	 */
	public static function is_limited( int $user = 0 ): bool {
		return null !== self::of( $user > 0 ? $user : (int) get_current_user_id() ) && ! free_library_is_editor_or_admin( $user );
	}

	/**
	 * Keep the limit of an account, or let it see everything again. Whoever
	 * calls this has asked whether that may be: Free_Library_Invitations does,
	 * for the screen and for an invitation that is accepted.
	 *
	 * @param int                                                    $user  Account.
	 * @param array{collections:list<int>,categories:list<int>}|null $reach Null for everything.
	 * @return bool Whether it is so now.
	 */
	public static function set( int $user, ?array $reach ): bool {
		if ( $user < 1 ) {
			return false;
		}
		if ( null === $reach ) {
			delete_user_meta( $user, self::KEY );
		} else {
			update_user_meta( $user, self::KEY, $reach );
		}
		self::$beneath = array();
		self::$given   = array();
		return self::of( $user ) === $reach;
	}

	/**
	 * A choice in its one form, or null when it is none.
	 *
	 * @param mixed $value Choice as it was sent or kept.
	 * @return array{collections:list<int>,categories:list<int>}|null
	 */
	public static function shaped( $value ): ?array {
		if ( ! is_array( $value ) || 2 !== count( $value ) || ! isset( $value['collections'], $value['categories'] ) ) {
			return null;
		}
		$shaped = array();
		foreach ( array( 'collections', 'categories' ) as $kind ) {
			$numbers = $value[ $kind ];
			if ( ! is_array( $numbers ) || ! array_is_list( $numbers ) || count( $numbers ) > self::MOST ) {
				return null;
			}
			foreach ( $numbers as $number ) {
				if ( ! is_int( $number ) || $number < 1 ) {
					return null;
				}
			}
			$numbers = array_values( array_unique( $numbers ) );
			sort( $numbers );
			$shaped[ $kind ] = $numbers;
		}
		return $shaped;
	}

	/**
	 * A choice that somebody sends, or why it cannot be kept.
	 *
	 * @param mixed $value Choice, or null for everything.
	 * @return array{collections:list<int>,categories:list<int>}|null|WP_Error
	 */
	public static function checked( $value ) {
		if ( null === $value ) {
			return null;
		}
		$reach = self::shaped( $value );
		if ( null === $reach ) {
			return new WP_Error( 'free_library_reach_invalid', __( 'Name the collections and categories by their numbers.', 'free-library' ), array( 'status' => 400 ) );
		}
		$names = self::names( $reach );
		if ( null === $names ) {
			return new WP_Error( 'free_library_reach_unavailable', __( 'The collections and categories could not be read. Try again.', 'free-library' ), array( 'status' => 503 ) );
		}
		if ( count( $names['collections'] ) !== count( $reach['collections'] ) || count( $names['categories'] ) !== count( $reach['categories'] ) ) {
			return new WP_Error( 'free_library_reach_gone', __( 'A collection or category is no longer there. Choose again.', 'free-library' ), array( 'status' => 400 ) );
		}
		return $reach;
	}

	/**
	 * The names of what was chosen, for whoever looks after the accounts.
	 *
	 * @param array{collections:list<int>,categories:list<int>} $reach Choice.
	 * @return array{collections:array<int,string>,categories:array<int,string>}|null By number, without what is gone. Null when the database did not answer.
	 */
	public static function names( array $reach ): ?array {
		global $wpdb;
		$names = array(
			'collections' => array(),
			'categories'  => array(),
		);
		foreach ( self::tables() as $kind => $table ) {
			if ( array() === $reach[ $kind ] ) {
				continue;
			}
			$places = implode( ',', array_fill( 0, count( $reach[ $kind ] ), '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Fixed names of columns and generated placeholders.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT {$table['id']} AS id, {$table['name']} AS name FROM %i WHERE {$table['id']} IN ({$places}){$table['only']}", array_merge( array( $table['table'] ), $reach[ $kind ] ) ) );
			if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
				return null;
			}
			foreach ( $rows as $row ) {
				$names[ $kind ][ (int) $row->id ] = (string) $row->name;
			}
		}
		return $names;
	}

	/**
	 * The chosen collections or categories with everything beneath them.
	 *
	 * @param int    $user Account.
	 * @param string $kind `collections` or `categories`.
	 * @return list<int>|null Null for an account that sees everything.
	 */
	public static function chosen( int $user, string $kind ): ?array {
		$reach = self::of( $user );
		return null === $reach ? null : self::with_beneath( $kind, $reach[ $kind ] );
	}

	/**
	 * SQL for the works within reach of an account.
	 *
	 * The caller asks for visibility as before; this stands beside it. A work
	 * that is not public opens only to people who were named for it, so it needs
	 * no choice. A part goes with its whole, also a part of a part. Whoever uses
	 * the condition asks was_unread() first: it may lack something. A work can be
	 * shared by its owner and by librarians. Anybody can put works on a shelf of
	 * their own and share that, so only a librarian's counts here.
	 *
	 * @param string       $alias Alias of the items table in the caller's query.
	 * @param int          $user  Account.
	 * @param list<string> $open  Access levels which anybody sees without an account.
	 * @return array{sql:string,query_params:list<int>}|null Null for an account that sees everything.
	 */
	public static function works_sql( string $alias, int $user, array $open ): ?array {
		self::$unread = false;
		$reach        = self::of( $user );
		if ( null === $reach ) {
			return null;
		}
		$database = Free_Library_Database::instance();
		$items    = $database->get_table_name( 'items' );
		$either   = array( "{$alias}.visibility <> 'public'", "{$alias}.author_id = %d" );
		$values   = array( $user );
		if ( array() !== $open ) {
			$either[] = "COALESCE({$alias}.access_level, '') IN ('" . implode( "','", array_map( 'esc_sql', $open ) ) . "')";
		}
		$sources = array(
			array( 'SELECT entity_id FROM ' . $database->get_table_name( 'shared_access' ) . " WHERE entity_type = 'item' AND user_id = %d", array( $user ) ),
		);
		$shelves = array_values( array_unique( array_merge( self::with_beneath( 'collections', $reach['collections'] ), self::given( $user ) ) ) );
		foreach ( array(
			array( 'collection_relationships', 'collection_id', $shelves ),
			array( 'term_relationships', 'term_id', self::with_beneath( 'categories', $reach['categories'] ) ),
		) as list( $table, $column, $numbers ) ) {
			if ( array() !== $numbers ) {
				$sources[] = array( 'SELECT item_id FROM ' . $database->get_table_name( $table ) . " WHERE {$column} IN (" . implode( ',', array_fill( 0, count( $numbers ), '%d' ) ) . ')', $numbers );
			}
		}
		// The work, then for a part what it is a part of, and so on.
		$holders = array( "{$alias}.parent_id" );
		$chain   = "{$items} reach_1";
		for ( $level = 1; $level <= self::PARTS - 2; $level++ ) {
			$holders[] = "(SELECT reach_{$level}.parent_id FROM {$chain} WHERE reach_1.id = {$alias}.parent_id)";
			$chain    .= " INNER JOIN {$items} reach_" . ( $level + 1 ) . ' ON reach_' . ( $level + 1 ) . ".id = reach_{$level}.parent_id";
		}
		$asked = array();
		foreach ( array_merge( array( "{$alias}.id" ), $holders ) as $place => $work ) {
			$asked[ $place ] = array();
			foreach ( $sources as list( $source, $numbers ) ) {
				$asked[ $place ][] = "{$work} IN ({$source})";
				array_push( $values, ...$numbers );
			}
		}
		// The next level is asked only where there is one, or each work would pay for all of them.
		$above = '';
		foreach ( array_reverse( $holders, true ) as $place => $work ) {
			$above = " OR ({$work} > 0 AND (" . implode( ' OR ', $asked[ $place + 1 ] ) . $above . '))';
		}
		return array(
			'sql'          => '(' . implode( ' OR ', array_merge( $either, $asked[0] ) ) . $above . ')',
			'query_params' => $values,
		);
	}

	/**
	 * Whether a work that is not private is within reach of an account. Private
	 * ones open to the people who were named for them, which the caller asks.
	 *
	 * @param int  $item      Work.
	 * @param int  $user      Account.
	 * @param bool $available False when the database could not say.
	 */
	public static function opens( int $item, int $user, bool &$available ): bool {
		global $wpdb;
		$available = true;
		$works     = self::works_sql( 'i', $user, array() );
		if ( null === $works ) {
			return true;
		}
		if ( self::was_unread() ) {
			$available = false;
			return false;
		}
		if ( $item < 1 ) {
			return false;
		}
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The condition is made above from fixed names and placeholders. A permission is read as it is now.
		$found = $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM %i i WHERE i.id = %d AND i.visibility = 'public' AND {$works['sql']}", array_merge( array( Free_Library_Database::instance()->get_table_name( 'items' ), $item ), $works['query_params'] ) ) );
		if ( ! empty( $wpdb->last_error ) ) {
			$available = false;
			return false;
		}
		return null !== $found;
	}

	/**
	 * Whether something that a limit consists of could not be read when the last
	 * condition was made. A list must not look empty for that.
	 *
	 * @phpstan-impure
	 */
	public static function was_unread(): bool {
		return self::$unread;
	}

	/**
	 * SQL for the public collections whose names an account reads: those that
	 * anybody reads, and the chosen ones.
	 *
	 * @param string $alias Alias of the collections table in the caller's query.
	 * @param int    $user  Account.
	 * @return array{sql:string,query_params:list<int>}|null Null for an account that sees everything.
	 */
	public static function collections_sql( string $alias, int $user ): ?array {
		self::$unread = false;
		$chosen       = self::chosen( $user, 'collections' );
		if ( null === $chosen ) {
			return null;
		}
		$open = free_library_open_collections_sql( $alias );
		return array(
			'sql'          => array() === $chosen ? $open : "({$open} OR ({$alias}.visibility = 'public' AND {$alias}.id IN (" . implode( ',', array_fill( 0, count( $chosen ), '%d' ) ) . ')))',
			'query_params' => $chosen,
		);
	}

	/**
	 * Whether an account reads the name of this public collection.
	 *
	 * @param int $collection Collection that is marked public.
	 * @param int $user       Account.
	 * @return bool|null Null when the database did not answer.
	 */
	public static function names_collection( int $collection, int $user ): ?bool {
		self::$unread = false;
		$chosen       = self::chosen( $user, 'collections' );
		if ( null === $chosen || in_array( $collection, $chosen, true ) ) {
			return true;
		}
		if ( self::was_unread() ) {
			return null;
		}
		// Where this is loaded without the helpers, nothing is told.
		return function_exists( 'free_library_collection_is_open' ) ? free_library_collection_is_open( $collection ) : false;
	}

	/**
	 * Of these collections, those that an account may know of, by whatever way it lists them.
	 *
	 * @param list<int> $collections Numbers that somebody asked for.
	 * @return list<int>|null All of them for an account without a limit. Null when the database did not answer.
	 */
	public static function told( array $collections ): ?array {
		global $wpdb;
		if ( array() === $collections || ! self::is_limited() ) {
			return $collections;
		}
		$scope = Free_Library_Policy_Service::begin_collection_discovery();
		if ( ! $scope->is_valid() ) {
			return null;
		}
		$listed = $scope->initial_predicates();
		$places = implode( ',', array_fill( 0, count( $collections ), '%d' ) );
		$where  = implode( ' AND ', array_merge( array( "c.id IN ({$places})" ), $listed['where'] ) );

		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The condition is the policy's own; its values are prepared here.
		$found = $wpdb->get_col( $wpdb->prepare( "SELECT c.id FROM %i c WHERE {$where}", array_merge( array( Free_Library_Database::instance()->get_table_name( 'collections' ) ), $collections, $listed['query_params'] ) ) );
		if ( ! is_array( $found ) || ! empty( $wpdb->last_error ) ) {
			return null;
		}
		// Zero is no collection: a question about none that is told finds nothing.
		return array() !== $found ? array_values( array_map( 'intval', $found ) ) : array( 0 );
	}

	/**
	 * Collections of librarians that were shared with an account.
	 *
	 * @param int $user Account.
	 * @return list<int>
	 */
	private static function given( int $user ): array {
		global $wpdb;
		if ( ! isset( self::$given[ $user ] ) ) {
			$database = Free_Library_Database::instance();
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A permission is read as it is now, once in a request.
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT c.id, c.author_id FROM %i c INNER JOIN %i g ON g.entity_id = c.id WHERE g.entity_type = 'collection' AND g.user_id = %d", $database->get_table_name( 'collections' ), $database->get_table_name( 'shared_access' ), $user ) );
			$given = array();
			if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
				self::$unread = true;
				return $given;
			}
			foreach ( $rows as $row ) {
				if ( (int) $row->author_id > 0 && free_library_is_editor_or_admin( (int) $row->author_id ) ) {
					$given[] = (int) $row->id;
				}
			}
			self::$given[ $user ] = $given;
		}
		return self::$given[ $user ];
	}

	/**
	 * Follow collections or categories downwards, from those that are still there.
	 *
	 * @param string    $kind    `collections` or `categories`.
	 * @param list<int> $numbers Where to begin.
	 * @return list<int> Those and everything beneath. What the database does not confirm is left out.
	 */
	private static function with_beneath( string $kind, array $numbers ): array {
		global $wpdb;
		if ( array() === $numbers ) {
			return array();
		}
		$question = $kind . ':' . implode( ',', $numbers );
		if ( isset( self::$beneath[ $question ] ) ) {
			return self::$beneath[ $question ];
		}
		$table  = self::tables()[ $kind ];
		$all    = array();
		$next   = $numbers;
		$column = $table['id'];
		for ( $level = 0; $level <= self::DEPTH && array() !== $next; $level++ ) {
			$places = implode( ',', array_fill( 0, count( $next ), '%d' ) );

			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Fixed names of columns and generated placeholders.
			$found = $wpdb->get_col( $wpdb->prepare( "SELECT {$table['id']} FROM %i WHERE {$column} IN ({$places}){$table['only']}", array_merge( array( $table['table'] ), $next ) ) );
			if ( ! is_array( $found ) || ! empty( $wpdb->last_error ) ) {
				self::$unread = true;
				return array();
			}
			$next   = array();
			$column = $table['parent'];
			foreach ( $found as $number ) {
				if ( ! isset( $all[ (int) $number ] ) ) {
					$all[ (int) $number ] = true;
					$next[]               = (int) $number;
				}
			}
		}
		self::$beneath[ $question ] = array_keys( $all );
		return self::$beneath[ $question ];
	}

	/**
	 * Where collections and categories are kept.
	 *
	 * @return array{collections:array{table:string,id:string,name:string,parent:string,only:string},categories:array{table:string,id:string,name:string,parent:string,only:string}}
	 */
	private static function tables(): array {
		$database = Free_Library_Database::instance();
		return array(
			'collections' => array(
				'table'  => (string) $database->get_table_name( 'collections' ),
				'id'     => 'id',
				'name'   => 'title',
				'parent' => 'parent_id',
				'only'   => '',
			),
			'categories'  => array(
				'table'  => (string) $database->get_table_name( 'terms' ),
				'id'     => 'term_id',
				'name'   => 'name',
				'parent' => 'parent',
				'only'   => " AND taxonomy = 'content_category'",
			),
		);
	}
}
