<?php
/**
 * Who sees a work, chosen in one step (ADR-0226).
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-own-works.php';

/**
 * Changes who sees a work, where people have books of their own.
 *
 * What the choice means is written to several columns, to the shares by name and
 * to the links, and the files of a private work must not lie in the open folder.
 * One method does all of it, for the work and for the parts of the same owner.
 */
final class Free_Library_Work_Audience {

	/** Only the owner, people whom the owner chooses, everybody with an account, everybody. */
	const CHOICES = array( 'me', 'people', 'library', 'internet' );
	/** Parts that go along with their whole, at most. */
	const PARTS = 1000;

	/**
	 * How a choice is stored with the work.
	 *
	 * What is for everybody in the library says so itself, and does not follow when the library is opened later.
	 *
	 * @param string $audience One of CHOICES.
	 * @return array{visibility:string,is_unlisted:int,access_level:string}
	 */
	public static function columns( string $audience ): array {
		$private = in_array( $audience, array( 'me', 'people' ), true );
		return array(
			'visibility'   => $private ? 'private' : 'public',
			'is_unlisted'  => $private ? 1 : 0,
			'access_level' => 'library' === $audience ? 'members_only' : 'default',
		);
	}

	/** Whether strangers find the catalogue. */
	private static function is_open(): bool {
		return 'public' === get_option( 'free_library_catalogue_visibility', 'public' );
	}

	/**
	 * Who sees a work now.
	 *
	 * @param object $item   Row of the work.
	 * @param int    $people How many people it is shared with by name.
	 * @return 'me'|'people'|'library'|'internet'
	 */
	public static function of( object $item, int $people ): string {
		if ( 'private' === ( $item->visibility ?? '' ) ) {
			return $people > 0 ? 'people' : 'me';
		}
		$level = (string) ( $item->access_level ?? '' );
		return 'members_only' === $level || ( ! self::is_open() && ! in_array( $level, array( 'public', 'public_view_private_access' ), true ) ) ? 'library' : 'internet';
	}

	/**
	 * What an account may choose for a work.
	 *
	 * Owners decide between themselves and others. What strangers read is for librarians, and in a library that strangers
	 * can read so is what members read. Of a work that is somebody else's, a librarian cannot make something private.
	 *
	 * @param object $item Row of the work.
	 * @param int    $user Account.
	 * @return list<string> Of CHOICES, in their order; empty when it may choose nothing.
	 */
	public static function choices( object $item, int $user ): array {
		if ( $user < 1 || ! Free_Library_Own_Works::are_kept() || ! free_library_user_can_edit_item( $item, array(), $user ) ) {
			return array();
		}
		return self::offered( (int) ( $item->author_id ?? 0 ) === $user, $user );
	}

	/**
	 * What whoever asks may choose for a work that they are about to add.
	 *
	 * @return list<string> Of CHOICES; empty for those who add none.
	 */
	public static function choices_for_new(): array {
		return Free_Library_Own_Works::may_add() ? self::offered( true, (int) get_current_user_id() ) : array();
	}

	/**
	 * The choices of an account for a work that it may change.
	 *
	 * @param bool $own  Whether the work is its own.
	 * @param int  $user Account.
	 * @return list<string>
	 */
	private static function offered( bool $own, int $user ): array {
		$librarian = free_library_is_editor_or_admin( $user );
		$choices   = $own ? array( 'me', 'people' ) : array();
		if ( $librarian || ! self::is_open() ) {
			$choices[] = 'library';
		}
		if ( $librarian && self::is_open() ) {
			$choices[] = 'internet';
		}
		return $choices;
	}

	/**
	 * What the form shows: who sees the work, what may be chosen, with whom it is shared, and on which shelves of its owner
	 * that others can open it stands.
	 *
	 * @param int $id   Work.
	 * @param int $user Account.
	 * @return array{audience:string,choices:list<string>,people:list<array{id:int,name:string}>,shelves:list<array{id:int,title:string,people:int,link:bool}>,parts:int,revision:int,kept:array{mine:bool,people:int,link:bool,from:string}|null}|WP_Error
	 */
	public static function look( int $id, int $user ): array|WP_Error {
		$item = self::work( $id, $user );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		$parts   = self::parts( $item );
		$people  = self::people( $id );
		$shelves = 'private' === $item->visibility ? self::shelves( $item ) : array();
		$kept    = Free_Library_Own_Works::kept( array( $item ), $user );
		if ( null === $parts || null === $people || null === $shelves || null === $kept ) {
			return self::error( 'unavailable' );
		}
		return array(
			'audience' => self::of( $item, count( $people ) ),
			'choices'  => self::choices( $item, $user ),
			'people'   => $people,
			'shelves'  => $shelves,
			'parts'    => count( $parts ),
			'revision' => (int) ( $item->content_revision ?? 0 ),
			'kept'     => $kept[ $id ] ?? null,
		);
	}

	/**
	 * Change who sees a work and its parts.
	 *
	 * Files go to the closed folder first, which hurts nobody if the rest does not follow. Then everything that is stored
	 * with the works changes at once or not at all. "Only me" ends shares and links. People are added last, so that a
	 * failure leaves a work with fewer readers, never with more.
	 *
	 * @param int       $id       Work.
	 * @param string    $audience One of CHOICES.
	 * @param list<int> $people   Accounts, for `people`; the ones named here replace those before.
	 * @param int       $user     Account that asks.
	 * @return array<string,mixed>|WP_Error As look(), or why not.
	 */
	public static function change( int $id, string $audience, array $people, int $user ): array|WP_Error {
		$item = self::work( $id, $user );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		if ( ! in_array( $audience, self::choices( $item, $user ), true ) ) {
			return self::error( 'not_offered' );
		}
		$people = self::readers( $people, $user );
		if ( 'people' === $audience && ( null === $people || array() === $people ) ) {
			return self::error( null === $people ? 'nobody' : 'choose_people' );
		}
		$parts = self::parts( $item );
		if ( null === $parts ) {
			return self::error( 'unavailable' );
		}
		if ( count( $parts ) > self::PARTS ) {
			return self::error( 'too_many' );
		}
		$ids    = array_merge( array( $id ), $parts );
		$closed = self::close_files( $ids, 'internet' === $audience ? '' : $audience );
		if ( is_wp_error( $closed ) ) {
			return $closed;
		}
		$stored = self::store( $item, $ids, $audience, $user );
		if ( is_wp_error( $stored ) ) {
			return $stored;
		}
		if ( function_exists( 'free_library_bump_public_cache_version' ) ) {
			free_library_bump_public_cache_version();
		}
		if ( 'people' === $audience ) {
			$shared = self::share( $id, $people, $user );
			if ( is_wp_error( $shared ) ) {
				return $shared;
			}
		}
		return self::look( $id, $user );
	}

	/**
	 * The work itself, when the account may change who sees it.
	 *
	 * @param int $id   Work.
	 * @param int $user Account.
	 */
	private static function work( int $id, int $user ): object {
		if ( ! Free_Library_Own_Works::are_kept() ) {
			return self::error( 'off' );
		}
		global $wpdb;
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Who may see something is decided on what is stored now.
		$item = $id > 0 ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table( 'items' ), $id ) ) : null;
		if ( ! empty( $wpdb->last_error ) ) {
			return self::error( 'unavailable' );
		}
		if ( ! is_object( $item ) || ! free_library_user_can_edit_item( $item, array(), $user ) ) {
			return self::error( 'not_found' );
		}
		if ( ! empty( $item->lms_mode ) || ! empty( $item->is_recommendation ) || array() !== free_library_get_item_group_ids( $id ) ) {
			return self::error( 'looked_after_elsewhere' );
		}
		if ( 'publish' !== $item->status ) {
			return self::error( 'not_published' );
		}
		if ( (int) $item->parent_id > 0 ) {
			return self::error( 'part' );
		}
		return $item;
	}

	/**
	 * Parts of a work that belong to its owner, and their parts, down to eight levels.
	 *
	 * @param object $item Row of the whole.
	 * @return list<int>|null Null when the database could not say.
	 */
	private static function parts( object $item ): ?array {
		global $wpdb;
		$found = array();
		$level = array( (int) $item->id );
		for ( $depth = 0; $depth < 8 && array() !== $level && count( $found ) <= self::PARTS; ++$depth ) {
			$wpdb->last_error = '';
			$places           = implode( ', ', array_fill( 0, count( $level ), '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- One placeholder for each number.
			$rows = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE parent_id IN ({$places}) AND author_id = %d ORDER BY id", array_merge( array( self::table( 'items' ) ), $level, array( (int) $item->author_id ) ) ) );
			if ( ! empty( $wpdb->last_error ) ) {
				return null;
			}
			$level = array_values( array_diff( array_map( 'intval', $rows ), $found, array( (int) $item->id ) ) );
			$found = array_merge( $found, $level );
		}
		return $found;
	}

	/**
	 * People a work is shared with by name.
	 *
	 * @param int $id Work.
	 * @return list<array{id:int,name:string}>|null Null when the database could not say.
	 */
	private static function people( int $id ): ?array {
		global $wpdb;
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table, read as it is now.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT u.ID AS id, u.display_name AS name FROM %i s INNER JOIN %i u ON u.ID = s.user_id WHERE s.entity_type = 'item' AND s.entity_id = %d ORDER BY u.display_name, u.ID", self::table( 'shared_access' ), $wpdb->users, $id ) );
		return empty( $wpdb->last_error ) && is_array( $rows ) ? array_map(
			static fn( object $row ): array => array(
				'id'   => (int) $row->id,
				'name' => (string) $row->name,
			),
			array_values( $rows )
		) : null;
	}

	/**
	 * Private shelves of the owner on which the work stands and which others can open.
	 *
	 * @param object $item Row of the work.
	 * @return list<array{id:int,title:string,people:int,link:bool}>|null Null when the database could not say.
	 */
	private static function shelves( object $item ): ?array {
		global $wpdb;
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own tables, read as they are now.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT c.id, c.title,
				(SELECT COUNT(*) FROM %i s WHERE s.entity_type = 'collection' AND s.entity_id = c.id) AS people,
				( ( c.sharing_token IS NOT NULL AND c.sharing_token <> '' ) OR EXISTS ( SELECT 1 FROM %i l WHERE l.object_type = 'collection' AND l.object_id = c.id AND l.ended_at IS NULL AND ( l.ends_at IS NULL OR l.ends_at >= %s ) ) ) AS link
				FROM %i c INNER JOIN %i r ON r.collection_id = c.id
				WHERE r.item_id = %d AND c.author_id = %d AND c.visibility = 'private' AND c.bp_group_id = 0 ORDER BY c.title, c.id",
				self::table( 'shared_access' ),
				self::table( 'share_links' ),
				gmdate( 'Y-m-d H:i:s' ),
				self::table( 'collections' ),
				self::table( 'collection_relationships' ),
				(int) $item->id,
				(int) $item->author_id
			)
		);
		if ( ! empty( $wpdb->last_error ) || ! is_array( $rows ) ) {
			return null;
		}
		$shelves = array();
		foreach ( $rows as $row ) {
			if ( (int) $row->people > 0 || (int) $row->link > 0 ) {
				$shelves[] = array(
					'id'     => (int) $row->id,
					'title'  => (string) $row->title,
					'people' => (int) $row->people,
					'link'   => (int) $row->link > 0,
				);
			}
		}
		return $shelves;
	}

	/**
	 * Accounts that a work can be shared with, each once.
	 *
	 * @param array<array-key,mixed> $people Numbers as they came.
	 * @param int                    $user   Who shares, and is not among them.
	 * @return list<int>|null Null when one of them is no account that reads here.
	 */
	private static function readers( array $people, int $user ): ?array {
		$known = array();
		foreach ( $people as $id ) {
			$id = is_int( $id ) ? $id : 0;
			if ( $id < 1 || count( $known ) > 200 || ! get_userdata( $id ) ) {
				return null;
			}
			if ( $id !== $user ) {
				$known[ $id ] = $id;
			}
		}
		sort( $known, SORT_NUMERIC );
		return $known;
	}

	/**
	 * Bring files and covers out of the open folder, before a work is no longer for everybody.
	 *
	 * @param list<int> $ids      Works.
	 * @param string    $audience Who will see them; empty when files may stay where they are.
	 */
	private static function close_files( array $ids, string $audience ): true|WP_Error {
		if ( '' === $audience ) {
			return true;
		}
		foreach ( $ids as $id ) {
			if ( true === self::files_are_closed( $id, $audience ) ) {
				continue;
			}
			$moved = Free_Library_Media_Storage_Migration::reconcile_item( $id, false, false, false, 'private' );
			if ( is_wp_error( $moved ) ) {
				return $moved;
			}
			$closed = self::files_are_closed( $id, $audience );
			if ( is_wp_error( $closed ) ) {
				return $closed;
			}
		}
		return true;
	}

	/**
	 * Whether nothing of a work can be opened by its address alone. For a work that all members read, that is asked of its
	 * covers only: its files have rules of their own (ADR-0202).
	 *
	 * @param int    $id       Work.
	 * @param string $audience Who will see it.
	 * @phpstan-impure
	 */
	private static function files_are_closed( int $id, string $audience ): true|WP_Error {
		$closed = Free_Library_Media_Storage_Migration::assert_private_transition_safe( $id );
		if ( true === $closed || 'library' !== $audience ) {
			return $closed;
		}
		$data   = $closed->get_error_data();
		$covers = array_filter( (array) ( is_array( $data ) ? $data['blockers'] ?? array( 'unknown' ) : array( 'unknown' ) ), static fn( $blocker ): bool => ! is_array( $blocker ) || 'version' !== ( $blocker['scope'] ?? '' ) );
		return array() === $covers ? true : $closed;
	}

	/**
	 * Store the choice with the work and its parts, in one transaction.
	 *
	 * @param object    $item     Row of the work as it was read.
	 * @param list<int> $ids      The work and its parts.
	 * @param string    $audience One of CHOICES.
	 * @param int       $user     Account that asks.
	 */
	private static function store( object $item, array $ids, string $audience, int $user ): true|WP_Error {
		global $wpdb;
		if ( false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
			return self::error( 'unavailable' );
		}
		$places  = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		$columns = self::columns( $audience );
		$items   = self::table( 'items' );
		$run     = static function ( string $sql, array $values ) use ( $wpdb ): bool {
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Fixed statements of this method, with one placeholder for each value.
			return false !== $wpdb->query( array() === $values ? $sql : $wpdb->prepare( $sql, $values ) ) && empty( $wpdb->last_error );
		};
		if ( ! $run( 'START TRANSACTION', array() ) ) {
			return self::error( 'unavailable' );
		}
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- One placeholder for each number; the rows are held until the end.
		$held  = $wpdb->get_results( $wpdb->prepare( "SELECT id, author_id, status, visibility FROM %i WHERE id IN ({$places}) ORDER BY id FOR UPDATE", array_merge( array( $items ), $ids ) ) );
		$same  = empty( $wpdb->last_error ) && is_array( $held ) && count( $held ) === count( $ids );
		$other = array_filter( (array) $held, static fn( $row ): bool => (int) $row->author_id !== (int) $item->author_id || ( (int) $row->id === (int) $item->id && ( $row->status !== $item->status || $row->visibility !== $item->visibility ) ) );
		if ( ! $same || array() !== $other ) {
			$run( 'ROLLBACK AND NO CHAIN NO RELEASE', array() );
			return self::error( $same ? 'changed_meanwhile' : 'unavailable' );
		}
		$done = $run(
			"UPDATE %i SET visibility = %s, is_unlisted = %d, access_level = %s, date_modified = %s, content_revision = content_revision + 1 WHERE id IN ({$places})",
			array_merge( array( $items, $columns['visibility'], $columns['is_unlisted'], $columns['access_level'], current_time( 'mysql' ) ), $ids )
		);
		// Kept to oneself, nobody else has any of it. Lent to people, they are chosen for the whole: whoever once got a
		// part by itself is not among them.
		$back = match ( $audience ) {
			'me'     => $ids,
			'people' => array_values( array_diff( $ids, array( (int) $item->id ) ) ),
			default  => array(),
		};
		if ( $done && array() !== $back ) {
			$places = implode( ', ', array_fill( 0, count( $back ), '%d' ) );
			$done   = $run( "UPDATE %i SET sharing_token = NULL WHERE id IN ({$places})", array_merge( array( $items ), $back ) )
				&& $run( "DELETE FROM %i WHERE entity_type = 'item' AND entity_id IN ({$places})", array_merge( array( self::table( 'shared_access' ) ), $back ) )
				&& $run( "UPDATE %i SET ended_at = %s, ended_by = %d WHERE object_type = 'item' AND ended_at IS NULL AND object_id IN ({$places})", array_merge( array( self::table( 'share_links' ), gmdate( 'Y-m-d H:i:s' ), $user ), $back ) );
		}
		// A file that was added between the look at the files and now would lie open.
		foreach ( $done && 'private' === $columns['visibility'] ? $ids : array() as $id ) {
			if ( true !== self::files_are_closed( $id, $audience ) ) {
				$run( 'ROLLBACK AND NO CHAIN NO RELEASE', array() );
				return self::error( 'changed_meanwhile' );
			}
		}
		if ( ! $done || ! $run( 'COMMIT AND NO CHAIN NO RELEASE', array() ) ) {
			$run( 'ROLLBACK AND NO CHAIN NO RELEASE', array() );
			return self::error( 'unavailable' );
		}
		return true;
	}

	/**
	 * Make the people of a work those who were chosen. Who is new is told, as with any other share.
	 *
	 * @param int       $id     Work.
	 * @param list<int> $people Accounts.
	 * @param int       $user   Who shares.
	 */
	private static function share( int $id, array $people, int $user ): true|WP_Error {
		$before = self::people( $id );
		if ( null === $before ) {
			return self::error( 'unavailable' );
		}
		foreach ( array_diff( array_column( $before, 'id' ), $people ) as $gone ) {
			$ended = Free_Library_Sharing_Service::mutate(
				'item',
				$id,
				array(
					'scope'   => 'user',
					'user_id' => $gone,
				),
				$user
			);
			if ( is_wp_error( $ended ) ) {
				return $ended;
			}
		}
		$shared = Free_Library_Sharing_Service::mutate(
			'item',
			$id,
			array(
				'scope'        => 'share',
				'user_ids'     => $people,
				'token_action' => 'none',
			),
			$user
		);
		return is_wp_error( $shared ) ? $shared : true;
	}

	/**
	 * Name of one of the plugin's tables.
	 *
	 * @param string $name Short name.
	 */
	private static function table( string $name ): string {
		return Free_Library_Database::instance()->get_table_name( $name );
	}

	/**
	 * Why something was refused.
	 *
	 * @param string $code What happened.
	 */
	private static function error( string $code ): WP_Error {
		$words = array(
			'off'                    => array( 409, __( 'People have no books of their own in this library.', 'free-library' ) ),
			'not_found'              => array( 404, __( 'Item not found.', 'free-library' ) ),
			'looked_after_elsewhere' => array( 409, __( 'Who sees this item is decided by the group, the course or the recommendation it belongs to.', 'free-library' ) ),
			'not_published'          => array( 409, __( 'Publish this item first.', 'free-library' ) ),
			'part'                   => array( 409, __( 'This is a part of another item. Choose who sees the whole.', 'free-library' ) ),
			'not_offered'            => array( 403, __( 'You cannot choose this for this item.', 'free-library' ) ),
			'choose_people'          => array( 400, __( 'Choose at least one person.', 'free-library' ) ),
			'nobody'                 => array( 400, __( 'One of these people has no account here.', 'free-library' ) ),
			'too_many'               => array( 409, __( 'This item has too many parts to change them in one go.', 'free-library' ) ),
			'changed_meanwhile'      => array( 409, __( 'This item was changed in the meantime. Look at it again, then choose.', 'free-library' ) ),
			'unavailable'            => array( 503, __( 'The database could not say. Please try again.', 'free-library' ) ),
		);
		return new WP_Error( 'audience_' . $code, $words[ $code ][1], array( 'status' => $words[ $code ][0] ) );
	}
}
