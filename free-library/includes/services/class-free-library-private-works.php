<?php
/**
 * What an administrator sees of books kept private, and what can be done with it (ADR-0226).
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Own_Works', false ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-own-works.php';
}
if ( ! class_exists( 'Free_Library_Accounts', false ) ) {
	require_once __DIR__ . '/class-free-library-accounts.php';
}
if ( ! class_exists( 'Free_Library_Sharing_Service', false ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-sharing-service.php';
}

/** One list of private works, letting an administrator in, and taking over what has no account. */
final class Free_Library_Private_Works {

	const PER_PAGE      = 50;
	const MOST_PER_PAGE = 100;

	/**
	 * Private works, by title and owner, with the accounts that keep them and what has nobody.
	 *
	 * @param int                 $actor Administrator.
	 * @param array<string,mixed> $query `owner`, `search`, `page` and `per_page`.
	 * @return array{works:list<array{id:int,title:string,item_type:string,owner:array{id:int,name:string}|null,added:string,people:int,link:bool,mine:bool,open:bool,draft:bool,slug:string|null}>,total:int,per_page:int,owners:list<array{id:int,name:string,works:int}>,without_owner:array{works:int,collections:int}}|WP_Error
	 */
	public static function page( int $actor, array $query ): array|WP_Error {
		$allowed = self::allowed( $actor );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$owner = self::owner_filter( $query['owner'] ?? null );
		if ( false === $owner ) {
			return self::error( 'invalid' );
		}
		$search = isset( $query['search'] ) && is_scalar( $query['search'] ) ? trim( (string) $query['search'] ) : '';
		$page   = max( 1, (int) ( $query['page'] ?? 1 ) );
		$size   = min( self::MOST_PER_PAGE, max( 1, (int) ( $query['per_page'] ?? self::PER_PAGE ) ) );

		$where  = array( self::works_sql( 'i' ) );
		$values = array();
		if ( 0 === $owner ) {
			$where[] = '( i.author_id = 0 OR u.ID IS NULL )';
		} elseif ( is_int( $owner ) ) {
			$where[] = 'i.author_id = %d';
			$values[] = $owner;
		}
		if ( '' !== $search ) {
			$where[]  = 'i.title LIKE %s';
			$values[] = '%' . self::esc_like( $search ) . '%';
		}
		$condition = implode( ' AND ', $where );
		$from      = 'FROM %i i LEFT JOIN %i u ON u.ID = i.author_id AND i.author_id > 0';
		$tables    = array( self::table( 'items' ), self::users() );

		$total = self::value( "SELECT COUNT(*) {$from} WHERE {$condition}", array_merge( $tables, $values ) );
		if ( null === $total ) {
			return self::error( 'unavailable' );
		}
		$rows = self::work_rows( $actor, $condition, $values, $size, ( $page - 1 ) * $size );
		if ( null === $rows ) {
			return self::error( 'unavailable' );
		}

		$owners = self::owner_rows();
		if ( null === $owners ) {
			return self::error( 'unavailable' );
		}
		$without = self::without_owner();
		if ( null === $without ) {
			return self::error( 'unavailable' );
		}
		return array(
			'works'         => $rows,
			'total'         => (int) $total,
			'per_page'      => $size,
			'owners'        => $owners,
			'without_owner' => $without,
		);
	}

	/**
	 * Share one private work with the administrator, leaving the people it was shared with in place.
	 *
	 * @param int $actor Administrator.
	 * @param int $work  Work.
	 * @return array{id:int,title:string,item_type:string,owner:array{id:int,name:string}|null,added:string,people:int,link:bool,mine:bool,open:bool,draft:bool,slug:string|null}|WP_Error
	 */
	public static function let_in( int $actor, int $work ): array|WP_Error {
		$allowed = self::allowed( $actor );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$item = self::item( $work );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		if ( 'private' !== (string) $item->visibility ) {
			return self::error( 'not_private' );
		}
		$group = self::rows(
			'SELECT 1 FROM %i r INNER JOIN %i c ON c.id = r.collection_id WHERE r.item_id = %d AND c.bp_group_id > 0 LIMIT 1',
			array( self::table( 'collection_relationships' ), self::table( 'collections' ), $work )
		);
		if ( null === $group ) {
			return self::error( 'unavailable' );
		}
		if ( array() !== $group ) {
			return self::error( 'group' );
		}
		// A part is lent with a whole that is private and has the same owner. Any other part is let in to by itself.
		$whole = (int) $item->parent_id < 1 ? array() : self::rows(
			"SELECT id, title FROM %i WHERE id = %d AND visibility = 'private' AND author_id = %d LIMIT 1",
			array( self::table( 'items' ), (int) $item->parent_id, (int) $item->author_id )
		);
		if ( null === $whole ) {
			return self::error( 'unavailable' );
		}
		if ( isset( $whole[0] ) ) {
			$whole_row = (array) $whole[0];
			$whole_id  = (int) ( $whole_row['id'] ?? 0 );
			$title     = (string) ( $whole_row['title'] ?? '' );
			return new WP_Error(
				'private_works_part',
				sprintf(
					/* translators: %s: title of the whole work. */
					__( 'This is a part of “%s”. Let yourself in to the whole.', 'free-library' ),
					$title
				),
				array(
					'status' => 409,
					'whole'  => array(
						'id'    => $whole_id,
						'title' => $title,
					),
				)
			);
		}
		$owner    = (int) $item->author_id;
		$account  = self::rows( 'SELECT ID FROM %i WHERE ID = %d LIMIT 1', array( self::users(), $owner ) );
		if ( null === $account ) {
			return self::error( 'unavailable' );
		}
		if ( $owner < 1 || array() === $account ) {
			return self::error( 'without_owner' );
		}
		if ( $owner === $actor ) {
			$row = self::one( $actor, $work );
			return $row;
		}
		if ( 'publish' !== (string) $item->status ) {
			return self::error( 'draft' );
		}
		$available = true;
		if ( Free_Library_Own_Works::lends( $work, $actor, $available ) ) {
			return self::one( $actor, $work );
		}
		if ( ! $available ) {
			return self::error( 'unavailable' );
		}

		// The sharing service asks whether the account that shares may share this work. Acting as the owner answers
		// that, and the person who gets the share is the administrator who asked.
		$previous = get_current_user_id();
		$failed   = false;
		$shared   = null;
		try {
			wp_set_current_user( $owner );
			$shared = Free_Library_Sharing_Service::mutate(
				'item',
				$work,
				array(
					'scope'        => 'share',
					'user_ids'     => array( $actor ),
					'token_action' => 'none',
				),
				$owner,
				false
			);
		} catch ( Throwable $error ) {
			$failed = true;
		} finally {
			wp_set_current_user( $previous );
		}
		if ( $failed || is_wp_error( $shared ) ) {
			return self::error( 'unavailable' );
		}
		return self::one( $actor, $work );
	}

	/**
	 * Give private works, their parts and private shelves whose account is gone to an account that may add books.
	 *
	 * @param int $actor Administrator.
	 * @param int $to    Account that receives them.
	 * @return array{works:int,collections:int}|WP_Error How many were moved.
	 */
	public static function take_over( int $actor, int $to ): array|WP_Error {
		$allowed = self::allowed( $actor );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$account = $to > 0 ? self::rows( 'SELECT ID FROM %i WHERE ID = %d LIMIT 1', array( self::users(), $to ) ) : array();
		if ( null === $account ) {
			return self::error( 'unavailable' );
		}
		if ( $to < 1 || array() === $account || ! Free_Library_Own_Works::may_add( $to ) ) {
			return self::error( 'recipient' );
		}

		$gone_items = self::column(
			'SELECT DISTINCT i.author_id FROM %i i LEFT JOIN %i u ON u.ID = i.author_id AND i.author_id > 0 WHERE ' . self::works_sql( 'i' ) . ' AND ( i.author_id = 0 OR u.ID IS NULL )',
			array( self::table( 'items' ), self::users() )
		);
		$gone_shelves = self::column(
			"SELECT DISTINCT c.author_id FROM %i c LEFT JOIN %i u ON u.ID = c.author_id AND c.author_id > 0 WHERE c.visibility = 'private' AND c.bp_group_id = 0 AND ( c.author_id = 0 OR u.ID IS NULL )",
			array( self::table( 'collections' ), self::users() )
		);
		if ( null === $gone_items || null === $gone_shelves ) {
			return self::error( 'unavailable' );
		}
		$gone = array_values( array_unique( array_map( 'intval', array_merge( $gone_items, $gone_shelves ) ) ) );
		if ( array() === $gone ) {
			self::bump();
			return array(
				'works'       => 0,
				'collections' => 0,
			);
		}

		$owners = array_values( array_unique( array_merge( $gone, array( $to ) ) ) );
		if ( ! Free_Library_Accounts::separate_lent_shelves( $owners ) ) {
			return self::error( 'unavailable' );
		}
		$work_ids = self::take_over_works( $gone );
		if ( null === $work_ids ) {
			return self::error( 'unavailable' );
		}
		$places = implode( ', ', array_fill( 0, count( $gone ), '%d' ) );
		$shelf_ids = self::column(
			"SELECT c.id FROM %i c WHERE c.visibility = 'private' AND c.bp_group_id = 0 AND c.author_id IN ({$places}) ORDER BY c.id",
			array_merge( array( self::table( 'collections' ) ), $gone )
		);
		if ( null === $shelf_ids ) {
			return self::error( 'unavailable' );
		}
		if ( array() !== $work_ids ) {
			$moved = self::execute(
				'UPDATE %i SET author_id = %d WHERE id IN (' . implode( ', ', array_fill( 0, count( $work_ids ), '%d' ) ) . ')',
				array_merge( array( self::table( 'items' ), $to ), $work_ids )
			);
			if ( ! $moved ) {
				return self::error( 'unavailable' );
			}
		}
		if ( array() !== $shelf_ids ) {
			$moved = self::execute(
				'UPDATE %i SET author_id = %d WHERE id IN (' . implode( ', ', array_fill( 0, count( $shelf_ids ), '%d' ) ) . ')',
				array_merge( array( self::table( 'collections' ), $to ), $shelf_ids )
			);
			if ( ! $moved ) {
				return self::error( 'unavailable' );
			}
		}
		self::bump();
		return array(
			'works'       => count( $work_ids ),
			'collections' => count( $shelf_ids ),
		);
	}

	/**
	 * Whether the switch is on and the actor is an administrator.
	 *
	 * @param int $actor Account.
	 */
	private static function allowed( int $actor ): true|WP_Error {
		if ( ! Free_Library_Own_Works::are_kept() ) {
			return self::error( 'off' );
		}
		if ( $actor < 1 || ! user_can( $actor, 'manage_options' ) ) {
			return self::error( 'forbidden' );
		}
		return true;
	}

	/**
	 * What the `owner` query asks for: all, nobody's, or one account.
	 *
	 * @param mixed $owner Value as it came.
	 * @return int|null|false Null for all, an account number (0 for nobody's), false when it is not a number.
	 */
	private static function owner_filter( mixed $owner ): int|null|false {
		if ( null === $owner ) {
			return null;
		}
		if ( is_int( $owner ) ) {
			return $owner >= 0 ? $owner : false;
		}
		if ( is_string( $owner ) && 1 === preg_match( '/^(0|[1-9][0-9]*)$/D', $owner ) ) {
			return (int) $owner;
		}
		return false;
	}

	/**
	 * The works of one list or one page, as the routes answer them.
	 *
	 * @param int                 $actor  Administrator.
	 * @param string              $where  Condition on items.
	 * @param list<int|string>    $values Values of the condition.
	 * @param int                 $limit  Page size.
	 * @param int                 $offset Offset.
	 * @return list<array{id:int,title:string,item_type:string,owner:array{id:int,name:string}|null,added:string,people:int,link:bool,mine:bool,open:bool,draft:bool,slug:string|null}>|null Null when the database could not say.
	 */
	private static function work_rows( int $actor, string $where, array $values, int $limit, int $offset ): ?array {
		global $wpdb;
		$database = Free_Library_Database::instance();
		$lent     = Free_Library_Own_Works::lent_sql( 'i', $actor );
		$now      = gmdate( 'Y-m-d H:i:s' );
		$select   = "SELECT i.id, i.title, i.slug, i.status, i.date_created, i.author_id, u.ID AS owner_id, u.display_name AS owner_name,
			( SELECT t.slug FROM %i tr INNER JOIN %i t ON t.term_id = tr.term_id WHERE tr.item_id = i.id AND t.taxonomy = 'type' ORDER BY t.term_id ASC LIMIT 1 ) AS item_type,
			( SELECT COUNT( DISTINCT sa.user_id ) FROM %i sa INNER JOIN %i su ON su.ID = sa.user_id WHERE sa.entity_type = 'item' AND sa.entity_id = i.id ) AS people,
			( CASE WHEN ( i.sharing_token IS NOT NULL AND i.sharing_token <> '' )
				OR EXISTS ( SELECT 1 FROM %i l WHERE l.object_type = 'item' AND l.object_id = i.id AND l.ended_at IS NULL AND ( l.ends_at IS NULL OR l.ends_at >= %s ) )
				OR EXISTS ( SELECT 1 FROM %i sl INNER JOIN %i sc ON sc.id = sl.object_id INNER JOIN %i sr ON sr.collection_id = sc.id WHERE sl.object_type = 'collection' AND sl.ended_at IS NULL AND ( sl.ends_at IS NULL OR sl.ends_at >= %s ) AND sr.item_id = i.id AND sc.author_id = i.author_id AND sc.visibility = 'private' AND sc.bp_group_id = 0 )
				THEN 1 ELSE 0 END ) AS link_now,
			( i.author_id = %d OR i.author_id = 0 OR ( i.status = 'publish' AND {$lent['sql']} ) ) AS open_now
			FROM %i i LEFT JOIN %i u ON u.ID = i.author_id AND i.author_id > 0
			WHERE {$where} ORDER BY i.title ASC, i.id ASC LIMIT %d OFFSET %d";
		$params = array_merge(
			array(
				$database->get_table_name( 'term_relationships' ),
				$database->get_table_name( 'terms' ),
				$database->get_table_name( 'shared_access' ),
				$database->get_table_name( 'items' ),
				$database->get_table_name( 'share_links' ),
				$now,
				$database->get_table_name( 'share_links' ),
				$database->get_table_name( 'collections' ),
				$database->get_table_name( 'collection_relationships' ),
				$now,
				$actor,
			),
			$lent['query_params'],
			array( $database->get_table_name( 'items' ), self::users() ),
			$values,
			array( $limit, $offset )
		);
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- One bounded statement with a placeholder for every value.
		$rows = $wpdb->get_results( $wpdb->prepare( $select, $params ), ARRAY_A );
		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
			return null;
		}
		$works = array();
		foreach ( $rows as $raw ) {
			$row      = (array) $raw;
			$owner_id = (int) ( $row['owner_id'] ?? 0 );
			$open     = ! empty( $row['open_now'] );
			$works[]  = array(
				'id'        => (int) ( $row['id'] ?? 0 ),
				'title'     => (string) ( $row['title'] ?? '' ),
				'item_type' => (string) ( $row['item_type'] ?? '' ),
				'owner'     => $owner_id > 0 ? array(
					'id'   => $owner_id,
					'name' => (string) ( $row['owner_name'] ?? '' ),
				) : null,
				'added'     => self::iso_utc( (string) ( $row['date_created'] ?? '' ) ),
				'people'    => (int) ( $row['people'] ?? 0 ),
				'link'      => ! empty( $row['link_now'] ),
				'mine'      => (int) ( $row['author_id'] ?? 0 ) === $actor,
				'open'      => $open,
				'draft'     => 'publish' !== (string) ( $row['status'] ?? '' ),
				'slug'      => $open ? (string) ( $row['slug'] ?? '' ) : null,
			);
		}
		return $works;
	}

	/**
	 * One work as the routes answer it.
	 *
	 * @param int $actor Administrator.
	 * @param int $work  Work.
	 * @return array{id:int,title:string,item_type:string,owner:array{id:int,name:string}|null,added:string,people:int,link:bool,mine:bool,open:bool,draft:bool,slug:string|null}|WP_Error
	 */
	private static function one( int $actor, int $work ): array|WP_Error {
		$rows = self::work_rows( $actor, 'i.id = %d', array( $work ), 1, 0 );
		if ( null === $rows ) {
			return self::error( 'unavailable' );
		}
		if ( array() === $rows ) {
			return self::error( 'not_found' );
		}
		return $rows[0];
	}

	/**
	 * One item row, when it exists.
	 *
	 * @param int $work Work.
	 * @return object
	 */
	private static function item( int $work ): object {
		global $wpdb;
		if ( $work < 1 ) {
			return self::error( 'not_found' );
		}
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The state of the work as it is now.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, parent_id, author_id, visibility, status FROM %i WHERE id = %d LIMIT 1', self::table( 'items' ), $work ) );
		if ( ! empty( $wpdb->last_error ) ) {
			return self::error( 'unavailable' );
		}
		return is_object( $row ) && 'trash' !== (string) $row->status ? $row : self::error( 'not_found' );
	}

	/**
	 * Accounts that keep private works, with how many.
	 *
	 * @return list<array{id:int,name:string,works:int}>|null Null when the database could not say.
	 */
	private static function owner_rows(): ?array {
		$rows = self::rows(
			'SELECT u.ID AS id, u.display_name AS name, COUNT(*) AS works FROM %i i INNER JOIN %i u ON u.ID = i.author_id WHERE ' . self::works_sql( 'i' ) . ' AND i.author_id > 0 GROUP BY u.ID, u.display_name ORDER BY u.display_name ASC, u.ID ASC',
			array( self::table( 'items' ), self::users() )
		);
		if ( null === $rows ) {
			return null;
		}
		$owners = array();
		foreach ( $rows as $raw ) {
			$row      = (array) $raw;
			$owners[] = array(
				'id'    => (int) ( $row['id'] ?? 0 ),
				'name'  => (string) ( $row['name'] ?? '' ),
				'works' => (int) ( $row['works'] ?? 0 ),
			);
		}
		return $owners;
	}

	/**
	 * Private works and private shelves whose account is gone.
	 *
	 * @return array{works:int,collections:int}|null Null when the database could not say.
	 */
	private static function without_owner(): ?array {
		$works = self::value(
			'SELECT COUNT(*) FROM %i i LEFT JOIN %i u ON u.ID = i.author_id AND i.author_id > 0 WHERE ' . self::works_sql( 'i' ) . ' AND ( i.author_id = 0 OR u.ID IS NULL )',
			array( self::table( 'items' ), self::users() )
		);
		$shelves = self::value(
			"SELECT COUNT(*) FROM %i c LEFT JOIN %i u ON u.ID = c.author_id AND c.author_id > 0 WHERE c.visibility = 'private' AND c.bp_group_id = 0 AND ( c.author_id = 0 OR u.ID IS NULL )",
			array( self::table( 'collections' ), self::users() )
		);
		if ( null === $works || null === $shelves ) {
			return null;
		}
		return array(
			'works'       => (int) $works,
			'collections' => (int) $shelves,
		);
	}

	/**
	 * Private works of the owners that are gone, with the parts that belong to the same owner.
	 *
	 * @param list<int> $owners Accounts that are gone.
	 * @return list<int>|null Null when the database could not say.
	 */
	private static function take_over_works( array $owners ): ?array {
		$places = implode( ', ', array_fill( 0, count( $owners ), '%d' ) );
		$rows   = self::rows(
			"SELECT i.id, i.parent_id, i.author_id, i.visibility, i.status,
			EXISTS ( SELECT 1 FROM %i gr INNER JOIN %i gc ON gc.id = gr.collection_id WHERE gr.item_id = i.id AND gc.bp_group_id > 0 ) AS in_group
			FROM %i i WHERE i.author_id IN ({$places}) ORDER BY i.id ASC",
			array_merge( array( self::table( 'collection_relationships' ), self::table( 'collections' ), self::table( 'items' ) ), $owners )
		);
		if ( null === $rows ) {
			return null;
		}
		$items = array();
		foreach ( $rows as $raw ) {
			$row = (array) $raw;
			$id  = (int) ( $row['id'] ?? 0 );
			if ( $id < 1 ) {
				continue;
			}
			$items[ $id ] = array(
				'id'         => $id,
				'parent_id'  => (int) ( $row['parent_id'] ?? 0 ),
				'author_id'  => (int) ( $row['author_id'] ?? 0 ),
				'visibility' => (string) ( $row['visibility'] ?? '' ),
				'status'     => (string) ( $row['status'] ?? '' ),
				'in_group'   => ! empty( $row['in_group'] ),
			);
		}
		$children = array();
		foreach ( $items as $id => $item ) {
			if ( $item['parent_id'] > 0 ) {
				$children[ $item['parent_id'] ][] = $id;
			}
		}
		$queue = array();
		foreach ( $items as $id => $item ) {
			if ( 'private' === $item['visibility'] && 'trash' !== $item['status'] && ! $item['in_group'] && ! self::is_part( $id, $items ) ) {
				$queue[] = $id;
			}
		}
		$move = array();
		while ( array() !== $queue ) {
			$id = (int) array_pop( $queue );
			if ( isset( $move[ $id ] ) ) {
				continue;
			}
			$move[ $id ] = true;
			foreach ( $children[ $id ] ?? array() as $child ) {
				if ( $items[ $child ]['author_id'] === $items[ $id ]['author_id'] && ! isset( $move[ $child ] ) ) {
					$queue[] = $child;
				}
			}
		}
		$ids = array_map( 'intval', array_keys( $move ) );
		sort( $ids, SORT_NUMERIC );
		return $ids;
	}

	/**
	 * Whether a private work is a part of a private whole of the same owner.
	 *
	 * @param int                                   $id    Work.
	 * @param array<int,array{id:int,parent_id:int,author_id:int,visibility:string,status:string,in_group:bool}> $items Rows by number.
	 */
	private static function is_part( int $id, array $items ): bool {
		$author = $items[ $id ]['author_id'];
		$parent = $items[ $id ]['parent_id'];
		$seen   = array( $id => true );
		$levels = 0;
		while ( $parent > 0 && isset( $items[ $parent ] ) && ! isset( $seen[ $parent ] ) && $levels < Free_Library_Own_Works::LEVELS + 1 ) {
			$above = $items[ $parent ];
			if ( $above['author_id'] !== $author ) {
				break;
			}
			if ( 'private' === $above['visibility'] && 'trash' !== $above['status'] ) {
				return true;
			}
			$seen[ $parent ] = true;
			$parent          = $above['parent_id'];
			++$levels;
		}
		return false;
	}

	/**
	 * SQL for private works of this list: private, outside every group, and not a part of a private whole of the same owner.
	 *
	 * @param string $alias Alias of the items table.
	 */
	private static function works_sql( string $alias ): string {
		$database = Free_Library_Database::instance();
		$rel      = $database->get_table_name( 'collection_relationships' );
		$shelves  = $database->get_table_name( 'collections' );
		$group    = "NOT EXISTS ( SELECT 1 FROM {$rel} gr INNER JOIN {$shelves} gc ON gc.id = gr.collection_id WHERE gr.item_id = {$alias}.id AND gc.bp_group_id > 0 )";
		$whole    = self::whole_above_sql( $alias, 1 );
		return "{$alias}.visibility = 'private' AND {$alias}.status <> 'trash' AND {$group} AND NOT ({$whole})";
	}

	/**
	 * SQL for a work that is a part of a private whole of the same owner, walking parents as lent_sql() does.
	 *
	 * @param string $alias Alias of the child table.
	 * @param int    $level Level of the parent.
	 */
	private static function whole_above_sql( string $alias, int $level ): string {
		$items = self::table( 'items' );
		$whole = "whole_{$level}";
		$above = $level < Free_Library_Own_Works::LEVELS ? ' OR (' . self::whole_above_sql( $whole, $level + 1 ) . ')' : '';
		return "({$alias}.parent_id > 0 AND EXISTS ( SELECT 1 FROM {$items} {$whole} WHERE {$whole}.id = {$alias}.parent_id AND {$whole}.author_id = {$alias}.author_id AND {$whole}.status <> 'trash' AND ( {$whole}.visibility = 'private'{$above} ) ))";
	}

	/**
	 * Make a title safe inside LIKE.
	 *
	 * @param string $text Text as it was typed.
	 */
	private static function esc_like( string $text ): string {
		global $wpdb;
		if ( is_object( $wpdb ) && method_exists( $wpdb, 'esc_like' ) ) {
			return (string) $wpdb->esc_like( $text );
		}
		return addcslashes( $text, '_%\\' );
	}

	/**
	 * A stored local time as an ISO date in UTC.
	 *
	 * @param string $stored `Y-m-d H:i:s`, as WordPress stored it.
	 */
	private static function iso_utc( string $stored ): string {
		if ( '' === $stored || str_starts_with( $stored, '0000' ) ) {
			return '';
		}
		if ( function_exists( 'get_gmt_from_date' ) ) {
			$gmt = (string) get_gmt_from_date( $stored, 'Y-m-d\TH:i:s\Z' );
			if ( '' !== $gmt ) {
				return $gmt;
			}
		}
		return str_replace( ' ', 'T', $stored ) . 'Z';
	}

	/**
	 * Read rows of a prepared statement.
	 *
	 * @param string           $sql    Statement.
	 * @param list<int|string> $values Values.
	 * @return list<array<string,mixed>>|null Null when the database could not say.
	 */
	private static function rows( string $sql, array $values ): ?array {
		global $wpdb;
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- The statement is fixed in this class, with one placeholder for every value.
		$rows = $wpdb->get_results( empty( $values ) ? $sql : $wpdb->prepare( $sql, $values ), ARRAY_A );
		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
			return null;
		}
		$found = array();
		foreach ( $rows as $row ) {
			$found[] = (array) $row;
		}
		return $found;
	}

	/**
	 * One value of a prepared statement.
	 *
	 * @param string           $sql    Statement.
	 * @param list<int|string> $values Values.
	 */
	private static function value( string $sql, array $values ): ?string {
		global $wpdb;
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- The statement is fixed in this class, with one placeholder for every value.
		$found = $wpdb->get_var( empty( $values ) ? $sql : $wpdb->prepare( $sql, $values ) );
		if ( ! is_scalar( $found ) || ! empty( $wpdb->last_error ) ) {
			return null;
		}
		return (string) $found;
	}

	/**
	 * Numbers of a prepared statement.
	 *
	 * @param string           $sql    Statement.
	 * @param list<int|string> $values Values.
	 * @return list<int>|null Null when the database could not say.
	 */
	private static function column( string $sql, array $values ): ?array {
		global $wpdb;
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- The statement is fixed in this class, with one placeholder for every value.
		$found = $wpdb->get_col( empty( $values ) ? $sql : $wpdb->prepare( $sql, $values ) );
		if ( ! is_array( $found ) || ! empty( $wpdb->last_error ) ) {
			return null;
		}
		return array_map( 'intval', $found );
	}

	/**
	 * Write a prepared statement.
	 *
	 * @param string           $sql    Statement.
	 * @param list<int|string> $values Values.
	 */
	private static function execute( string $sql, array $values ): bool {
		global $wpdb;
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- The statement is fixed in this class, with one placeholder for every value.
		$written = $wpdb->query( empty( $values ) ? $sql : $wpdb->prepare( $sql, $values ) );
		return false !== $written && empty( $wpdb->last_error );
	}

	/** Name of one of the plugin's tables. */
	private static function table( string $name ): string {
		return Free_Library_Database::instance()->get_table_name( $name );
	}

	/** WordPress accounts table. */
	private static function users(): string {
		global $wpdb;
		return (string) $wpdb->users;
	}

	/** Drop cached copies of what moved, as closing an account does. */
	private static function bump(): void {
		if ( function_exists( 'free_library_bump_public_cache_version' ) ) {
			free_library_bump_public_cache_version();
		}
	}

	/**
	 * Why something was refused.
	 *
	 * @param string $code What happened.
	 */
	public static function error( string $code ): WP_Error {
		$known = array(
			'off'           => array( 409, __( 'People have no books of their own in this library.', 'free-library' ) ),
			'forbidden'     => array( 403, __( 'Only administrators can look after what is kept private.', 'free-library' ) ),
			'unavailable'   => array( 503, __( 'The database could not say. Please try again.', 'free-library' ) ),
			'invalid'       => array( 400, __( 'The request is incomplete or a value in it is not valid.', 'free-library' ) ),
			'not_found'     => array( 404, __( 'Item not found.', 'free-library' ) ),
			'not_private'   => array( 409, __( 'This item is not kept private.', 'free-library' ) ),
			'draft'         => array( 409, __( 'This is a draft, which only its owner can open.', 'free-library' ) ),
			'group'         => array( 409, __( 'This item belongs to a group.', 'free-library' ) ),
			'without_owner' => array( 409, __( 'This item has no account, so give it to one first.', 'free-library' ) ),
			'recipient'     => array( 400, __( 'Choose an account that may keep books of its own.', 'free-library' ) ),
		);
		list( $status, $message ) = $known[ $code ] ?? $known['unavailable'];
		return new WP_Error( 'private_works_' . $code, $message, array( 'status' => $status ) );
	}
}
