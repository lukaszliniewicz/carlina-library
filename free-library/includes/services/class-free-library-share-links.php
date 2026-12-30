<?php
/**
 * Share links: lend one book, a collection or a bookmark list for a time, to
 * somebody without an account.
 *
 * A link is stored as the hash of its token. It opens what it names only while
 * it is open: not ended, not past its day, and its maker may still make it. Each
 * item is judged again on each use. Times in the table are UTC.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-own-works.php';
require_once dirname( __DIR__ ) . '/core/class-free-library-share-link-token.php';

/** Keeps the links and says what they open. */
final class Free_Library_Share_Links {

	const TYPES      = array( 'item', 'collection', 'list' );
	const NAME_LIMIT = 120;
	const PER_PAGE   = 50;
	/** `last_used_at` is written at most this often, in seconds. */
	const USED_EVERY = 3600;

	const STATE_OPEN    = 'open';
	const STATE_ENDED   = 'ended';
	const STATE_OVER    = 'over';
	const STATE_RESTING = 'resting';

	/**
	 * The instance of this request.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Answers by token hash, also the misses.
	 *
	 * @var array<string,object|null>
	 */
	private array $memo = array();

	/**
	 * Returns the current time as a Unix timestamp.
	 *
	 * @var callable
	 */
	private $clock;

	/**
	 * Use a clock other than the system's in tests.
	 *
	 * @param callable|null $clock Returns a Unix timestamp.
	 */
	public function __construct( ?callable $clock = null ) {
		$this->clock = $clock ?? 'time';
	}

	/** The instance of this request. */
	public static function instance(): self {
		self::$instance ??= new self();
		return self::$instance;
	}

	/**
	 * Forget what this request has learnt.
	 *
	 * @param self|null $replacement Instance to use from now on.
	 */
	public static function reset( ?self $replacement = null ): void {
		self::$instance = $replacement;
	}

	/**
	 * The open link of a token.
	 *
	 * @param mixed $token     Presented token.
	 * @param bool  $available False when the database could not say.
	 * @return object|null Row of the link.
	 */
	public function link( $token, bool &$available = true ): ?object {
		$available = true;
		if ( ! Free_Library_Share_Link_Token::is_link( $token ) ) {
			return null;
		}
		$hash = hash( 'sha256', $token );
		if ( ! array_key_exists( $hash, $this->memo ) ) {
			$row = $this->read( 'SELECT * FROM %i WHERE token_hash = %s', array( $this->table(), $hash ), $available );
			if ( $available && null !== $row && self::STATE_OPEN !== $this->state( $row, $available ) ) {
				$row = null;
			}
			if ( ! $available ) {
				return null;
			}
			$this->memo[ $hash ] = $row;
		}
		return $this->memo[ $hash ];
	}

	/**
	 * The open link with a row number, for a signed media address. Never memoised:
	 * ending a link has to end those at once.
	 *
	 * @param int  $id        Row number.
	 * @param bool $available False when the database could not say.
	 */
	public function by_id( int $id, bool &$available = true ): ?object {
		$available = true;
		$row       = $id > 0 ? $this->read( 'SELECT * FROM %i WHERE id = %d', array( $this->table(), $id ), $available ) : null;
		if ( null === $row || self::STATE_OPEN !== $this->state( $row, $available ) || ! $available ) {
			return null;
		}
		return $row;
	}

	/**
	 * Whether a link token opens one item: an open link, a published item, a link
	 * that names it, and a maker who may still share this very item.
	 *
	 * @param object $item      Item row; only its id is trusted.
	 * @param mixed  $token     Link token, or a grant from a signed media address.
	 * @param bool   $available False when the database could not say.
	 */
	public function opens_item( object $item, $token, bool &$available = true ): bool {
		$available = true;
		$link      = $token instanceof Free_Library_Share_Link_Grant
			? $this->by_id( $token->link_id, $available )
			: $this->link( $token, $available );
		$id        = self::number( $item->id ?? null );
		if ( null === $link || $id < 1 ) {
			return false;
		}
		$row = $this->item( $id, $available );
		return null !== $row && $this->opens_row( $link, $row, $available );
	}

	/**
	 * Whether an open link opens an item row read just now.
	 *
	 * @param object $link      Row of an open link.
	 * @param object $row       Item row.
	 * @param bool   $available False when the database could not say.
	 */
	public function opens_row( object $link, object $row, bool &$available = true ): bool {
		$available = true;
		if ( 'publish' !== ( $row->status ?? null ) || ! $this->may_share( $row, (int) $link->created_by, $available ) ) {
			return false;
		}
		$id     = self::number( $row->id ?? null );
		$parent = self::number( $row->parent_id ?? null );
		$named  = $this->named( $link, $parent > 0 ? array( $id, $parent ) : array( $id ), $available );
		if ( in_array( $id, $named, true ) ) {
			return true;
		}
		if ( ! $available || $parent < 1 || ! in_array( $parent, $named, true ) ) {
			return false;
		}
		// A part comes with its whole only while the whole could be lent too.
		$whole = $this->item( $parent, $available );
		return null !== $whole && 'publish' === ( $whole->status ?? null ) && $this->may_share( $whole, (int) $link->created_by, $available );
	}

	/**
	 * Whether an account may lend this item: editors and administrators always,
	 * anybody else only a private item whose secret link they may issue. Never a
	 * course's own material.
	 *
	 * @param object $item      Item row.
	 * @param int    $user      Account.
	 * @param bool   $available False when the database could not say.
	 */
	public function may_share( object $item, int $user, bool &$available = true ): bool {
		global $wpdb;
		$available = true;
		if ( ! self::is_member( $user ) ) {
			return false;
		}
		$projection = Free_Library_LMS_Projection_Classifier::classify( $item );
		if ( in_array( $projection['kind'], array( 'owned', 'ambiguous' ), true ) ) {
			return false;
		}
		if ( free_library_is_editor_or_admin( $user ) && ! Free_Library_Own_Works::is_anothers( $item, $user ) ) {
			return true;
		}
		if ( 'private' !== ( $item->visibility ?? null ) ) {
			return false;
		}
		$wpdb->last_error = '';
		$may              = free_library_user_can_issue_item_secret_link( $item, $user );
		// A group that could not be read must not count as no group.
		$available = empty( $wpdb->last_error );
		return $may && $available;
	}

	/**
	 * Whether an account may make a link to an object.
	 *
	 * @param string $type   One of TYPES.
	 * @param int    $id     Object.
	 * @param int    $actor  Account.
	 * @param object $object Row of the item or collection; null for a list.
	 * @param bool   $available False when the database could not say.
	 */
	private function may_make( string $type, int $id, int $actor, ?object $object, bool &$available ): bool {
		if ( 'list' === $type ) {
			return $id === $actor && self::is_member( $actor );
		}
		if ( null === $object || ! self::is_member( $actor ) ) {
			return false;
		}
		if ( 'item' === $type ) {
			return 'publish' === ( $object->status ?? null ) && $this->may_share( $object, $actor, $available );
		}
		return free_library_user_can_manage_collection( $object, $actor )
			&& ( (int) ( $object->bp_group_id ?? 0 ) < 1 || free_library_is_editor_or_admin( $actor ) );
	}

	/**
	 * Whether an account sees and ends every link of an object.
	 *
	 * @param string      $type   One of TYPES.
	 * @param int         $id     Object.
	 * @param int         $actor  Account.
	 * @param object|null $object Row of the item or collection.
	 */
	private function looks_after( string $type, int $id, int $actor, ?object $object ): bool {
		if ( ! self::is_member( $actor ) ) {
			return false;
		}
		if ( 'list' !== $type && null === $object ) {
			return false;
		}
		if ( free_library_is_editor_or_admin( $actor ) && ! Free_Library_Own_Works::is_anothers( $object, $actor ) ) {
			return true;
		}
		if ( 'list' === $type ) {
			return $id === $actor;
		}
		return 'item' === $type
			? free_library_user_can_share_item( $object, $actor )
			: free_library_user_can_manage_collection( $object, $actor );
	}

	/**
	 * State of a link now.
	 *
	 * @param object $row       Row of the link.
	 * @param bool   $available False when the database could not say.
	 */
	public function state( object $row, bool &$available = true ): string {
		$available = true;
		if ( null !== $row->ended_at ) {
			return self::STATE_ENDED;
		}
		if ( null !== $row->ends_at && (string) $row->ends_at < $this->now() ) {
			return self::STATE_OVER;
		}
		$maker  = (int) $row->created_by;
		$id     = (int) $row->object_id;
		$type   = (string) $row->object_type;
		$object = $this->object( $type, $id, $available );
		return $available && $this->may_make( $type, $id, $maker, $object, $available ) && $available
			? self::STATE_OPEN
			: self::STATE_RESTING;
	}

	/**
	 * The published direct members of a collection or a bookmark list, in order.
	 *
	 * @param string $type      `collection` or `list`.
	 * @param int    $id        Collection, or the account whose bookmarks they are.
	 * @param bool   $available False when the database could not say.
	 * @return list<object> Item rows.
	 */
	public function members( string $type, int $id, bool &$available = true ): array {
		global $wpdb;
		$available = true;
		$items     = self::database()->get_table_name( 'items' );
		if ( 'collection' === $type ) {
			$relations = self::database()->get_table_name( 'collection_relationships' );
			return $this->read_all(
				"SELECT i.* FROM %i r JOIN %i i ON i.id = r.item_id WHERE r.collection_id = %d AND i.status = 'publish' ORDER BY i.date_created DESC, i.id ASC",
				array( $relations, $items, $id ),
				$available
			);
		}
		$ids = $this->bookmarks( $id, $available );
		if ( ! $available || ! $ids ) {
			return array();
		}
		$rows  = $this->read_all(
			"SELECT * FROM %i WHERE status = 'publish' AND id IN (" . implode( ', ', array_fill( 0, count( $ids ), '%d' ) ) . ')',
			array_merge( array( $items ), $ids ),
			$available
		);
		$by_id = array();
		foreach ( $rows as $row ) {
			$by_id[ (int) $row->id ] = $row;
		}
		return array_values( array_filter( array_map( static fn( int $member ) => $by_id[ $member ] ?? null, $ids ) ) );
	}

	/**
	 * The members that an open link to a collection or a bookmark list opens.
	 * Being members, they are named by it.
	 *
	 * @param object $link      Row of an open link.
	 * @param bool   $available False when the database could not say.
	 * @return list<int>
	 */
	public function opened_members( object $link, bool &$available = true ): array {
		$opened = array();
		foreach ( $this->members( (string) $link->object_type, (int) $link->object_id, $available ) as $member ) {
			$answered = true;
			if ( $this->may_share( $member, (int) $link->created_by, $answered ) ) {
				$opened[] = (int) $member->id;
			}
			$available = $available && $answered;
		}
		return $opened;
	}

	/**
	 * What is wrong with the name or the last day of a link to be made, or null.
	 *
	 * @param string      $name    Whom it is for; may be empty.
	 * @param string|null $ends_on Last day, `YYYY-MM-DD` in the site's time zone; null for no end.
	 */
	public function wrong_entry( string $name, ?string $ends_on ): ?WP_Error {
		if ( mb_strlen( self::clean_name( $name ) ) > self::NAME_LIMIT ) {
			return self::error( 'invalid' );
		}
		return null !== $ends_on && null === $this->end_of_day( $ends_on ) ? self::error( 'invalid_day' ) : null;
	}

	/**
	 * A name as it is kept: plain, on one line.
	 *
	 * @param string $name Name.
	 */
	private static function clean_name( string $name ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', sanitize_text_field( $name ) ) );
	}

	/**
	 * Make a link. The token is answered here and never again.
	 *
	 * @param int         $actor   Maker.
	 * @param string      $type    One of TYPES.
	 * @param int         $id      Object.
	 * @param string      $name    Whom it is for; may be empty.
	 * @param string|null $ends_on Last day, `YYYY-MM-DD` in the site's time zone; null for no end.
	 * @return array{link:object,token:string}|WP_Error
	 */
	public function create( int $actor, string $type, int $id, string $name, ?string $ends_on ) {
		global $wpdb;
		if ( ! in_array( $type, self::TYPES, true ) || $id < 1 ) {
			return self::error( 'invalid' );
		}
		$wrong = $this->wrong_entry( $name, null );
		if ( null !== $wrong ) {
			return $wrong;
		}
		// Reckoned once: at midnight the same day may be too early a moment later.
		$ends_at = null === $ends_on ? null : $this->end_of_day( $ends_on );
		if ( null !== $ends_on && null === $ends_at ) {
			return self::error( 'invalid_day' );
		}
		$available = true;
		$object    = $this->object( $type, $id, $available );
		$may       = $available && $this->may_make( $type, $id, $actor, $object, $available );
		if ( ! $available ) {
			return self::error( 'unavailable' );
		}
		if ( ! $may ) {
			return self::error( $this->looks_after( $type, $id, $actor, $object ) ? 'forbidden' : 'not_found' );
		}
		$token = Free_Library_Share_Link_Token::generate();
		$uuid  = wp_generate_uuid4();
		$row   = array(
			'link_uuid'   => $uuid,
			'object_type' => $type,
			'object_id'   => $id,
			'token_hash'  => hash( 'sha256', $token ),
			'name'        => self::clean_name( $name ),
			'created_by'  => $actor,
			'created_at'  => $this->now(),
			'ends_at'     => $ends_at,
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One new row of the plugin's own table.
		if ( 1 !== $wpdb->insert( $this->table(), $row ) ) {
			return self::error( 'unavailable' );
		}
		$this->memo = array();
		$made       = $this->by_uuid( $uuid, $available );
		return null === $made ? self::error( 'unavailable' ) : array(
			'link'  => $made,
			'token' => $token,
		);
	}

	/**
	 * The links of one object, as far as the account may see them.
	 *
	 * @param int    $actor Account.
	 * @param string $type  One of TYPES.
	 * @param int    $id    Object.
	 * @return array{links:list<object>,earlier:bool,may_create:bool,visible:array{shown:int,of:int}|null}|WP_Error
	 */
	public function of_object( int $actor, string $type, int $id ) {
		if ( ! in_array( $type, self::TYPES, true ) || $id < 1 ) {
			return self::error( 'invalid' );
		}
		$available = true;
		$object    = $this->object( $type, $id, $available );
		if ( ! $available ) {
			return self::error( 'unavailable' );
		}
		$all   = $this->looks_after( $type, $id, $actor, $object );
		$links = $this->read_all(
			'SELECT * FROM %i WHERE object_type = %s AND object_id = %d' . ( $all ? '' : ' AND created_by = %d' ) . ' ORDER BY created_at DESC, id DESC',
			$all ? array( $this->table(), $type, $id ) : array( $this->table(), $type, $id, $actor ),
			$available
		);
		if ( ! $available ) {
			return self::error( 'unavailable' );
		}
		if ( ! $all && ! $links ) {
			return self::error( 'not_found' );
		}
		$may     = $this->may_make( $type, $id, $actor, $object, $available );
		$earlier = $all && $this->earlier_token( $type, $id, $object, $available );
		$visible = null;
		if ( 'item' !== $type && $all ) {
			$members = $this->members( $type, $id, $available );
			$shown   = 0;
			foreach ( $members as $member ) {
				$answered = true;
				$shown   += $this->may_share( $member, $actor, $answered ) ? 1 : 0;
				$available = $available && $answered;
			}
			$visible = array(
				'shown' => $shown,
				'of'    => count( $members ),
			);
		}
		if ( ! $available ) {
			return self::error( 'unavailable' );
		}
		return array(
			'links'      => $links,
			'earlier'    => $earlier,
			'may_create' => $may,
			'visible'    => $visible,
		);
	}

	/**
	 * Every link for editors and administrators, their own for everybody else.
	 *
	 * @param int  $actor     Account.
	 * @param int  $page      Page, from 1.
	 * @param bool $open_only Leave out all but the open ones.
	 * @return array{links:list<object>,total:int,page:int,per_page:int,earlier:array{items:int,collections:int,lists:int}|null}|WP_Error
	 */
	public function all( int $actor, int $page, bool $open_only = false ) {
		global $wpdb;
		$page      = max( 1, $page );
		$editor    = self::is_member( $actor ) && free_library_is_editor_or_admin( $actor );
		$where     = $editor ? '1 = 1' : 'created_by = %d';
		$values    = $editor ? array( $this->table() ) : array( $this->table(), $actor );
		$private   = $editor && Free_Library_Own_Works::are_kept();
		if ( $private ) {
			// Whoever lends a book of their own tells nobody else of it (ADR-0226).
			$where    = "(created_by = %d OR (object_type <> 'list' AND NOT EXISTS (SELECT 1 FROM %i kept_item WHERE object_type = 'item' AND kept_item.id = object_id AND kept_item.visibility = 'private' AND kept_item.author_id NOT IN (0, %d)) AND NOT EXISTS (SELECT 1 FROM %i kept_shelf WHERE object_type = 'collection' AND kept_shelf.id = object_id AND kept_shelf.visibility = 'private' AND kept_shelf.bp_group_id = 0 AND kept_shelf.author_id NOT IN (0, %d))))";
			$values[] = $actor;
			array_push( $values, self::database()->get_table_name( 'items' ), $actor, self::database()->get_table_name( 'collections' ), $actor );
		}
		$available = true;
		$offset    = ( $page - 1 ) * self::PER_PAGE;
		if ( $open_only ) {
			// Whether a maker may still do it cannot be asked in SQL.
			$rows = $this->read_all(
				"SELECT * FROM %i WHERE {$where} AND ended_at IS NULL AND (ends_at IS NULL OR ends_at >= %s) ORDER BY created_at DESC, id DESC",
				array_merge( $values, array( $this->now() ) ),
				$available
			);
			$open = array();
			foreach ( $rows as $row ) {
				$answered = true;
				if ( self::STATE_OPEN === $this->state( $row, $answered ) ) {
					$open[] = $row;
				}
				$available = $available && $answered;
			}
			$total = count( $open );
			$links = array_slice( $open, $offset, self::PER_PAGE );
		} else {
			$counted = $this->read( "SELECT COUNT(*) AS total FROM %i WHERE {$where}", $values, $available );
			$total   = null === $counted ? 0 : (int) $counted->total;
			$links   = $available ? $this->read_all(
				"SELECT * FROM %i WHERE {$where} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d",
				array_merge( $values, array( self::PER_PAGE, $offset ) ),
				$available
			) : array();
		}
		$earlier = null;
		if ( $editor && ! $private && $available ) {
			$counted = $this->read(
				"SELECT (SELECT COUNT(*) FROM %i WHERE sharing_token IS NOT NULL AND sharing_token <> '') AS items, (SELECT COUNT(*) FROM %i WHERE sharing_token IS NOT NULL AND sharing_token <> '') AS collections, (SELECT COUNT(DISTINCT user_id) FROM %i WHERE meta_key = '_free_library_profile_sharing_token' AND meta_value <> '') AS lists",
				array( self::database()->get_table_name( 'items' ), self::database()->get_table_name( 'collections' ), $wpdb->usermeta ),
				$available
			);
			$earlier = null === $counted ? null : array(
				'items'       => (int) $counted->items,
				'collections' => (int) $counted->collections,
				'lists'       => (int) $counted->lists,
			);
		}
		if ( ! $available ) {
			return self::error( 'unavailable' );
		}
		return array(
			'links'    => $links,
			'total'    => $total,
			'page'     => $page,
			'per_page' => self::PER_PAGE,
			'earlier'  => $earlier,
		);
	}

	/**
	 * One link, for whoever may see and end it. Others are answered as if there
	 * were none.
	 *
	 * @param int    $actor Account.
	 * @param string $uuid  Link.
	 * @return object|WP_Error Row of the link.
	 */
	public function seen( int $actor, string $uuid ) {
		$available = true;
		$row       = $this->by_uuid( $uuid, $available );
		if ( ! $available ) {
			return self::error( 'unavailable' );
		}
		if ( null === $row ) {
			return self::error( 'not_found' );
		}
		$type   = (string) $row->object_type;
		$object = $this->object( $type, (int) $row->object_id, $available );
		$mine   = self::is_member( $actor ) && ( (int) $row->created_by === $actor || ( free_library_is_editor_or_admin( $actor ) && ! Free_Library_Own_Works::is_anothers( $object, $actor ) ) );
		return $mine || $this->looks_after( $type, (int) $row->object_id, $actor, $object ) ? $row : self::error( 'not_found' );
	}

	/**
	 * End one link. Ending one that has ended is not an error.
	 *
	 * @param int    $actor Account.
	 * @param string $uuid  Link.
	 * @return object|WP_Error Row of the link as it is now.
	 */
	public function end( int $actor, string $uuid ) {
		global $wpdb;
		$row = $this->seen( $actor, $uuid );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		$available = true;
		if ( null === $row->ended_at ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A link ends at once, so nothing of it is cached.
			$ended = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET ended_at = %s, ended_by = %d WHERE id = %d AND ended_at IS NULL', $this->table(), $this->now(), $actor, (int) $row->id ) );
			if ( false === $ended ) {
				return self::error( 'unavailable' );
			}
			$this->memo = array();
			$row        = $this->by_uuid( $uuid, $available );
		}
		return null === $row ? self::error( 'unavailable' ) : $row;
	}

	/**
	 * Remove the earlier link of an object, the one without end kept beside it.
	 *
	 * @param int    $actor Account.
	 * @param string $type  One of TYPES.
	 * @param int    $id    Object.
	 * @return bool|WP_Error Whether there was one.
	 */
	public function end_earlier( int $actor, string $type, int $id ) {
		global $wpdb;
		if ( ! in_array( $type, self::TYPES, true ) || $id < 1 ) {
			return self::error( 'invalid' );
		}
		$available = true;
		$object    = $this->object( $type, $id, $available );
		if ( ! $available ) {
			return self::error( 'unavailable' );
		}
		if ( ! $this->looks_after( $type, $id, $actor, $object ) ) {
			return self::error( 'not_found' );
		}
		if ( ! $this->earlier_token( $type, $id, $object, $available ) ) {
			return $available ? false : self::error( 'unavailable' );
		}
		if ( 'list' === $type ) {
			return delete_user_meta( $id, '_free_library_profile_sharing_token' ) ? true : self::error( 'unavailable' );
		}
		// One that was made anew in the meantime is not the one that was to go.
		$table = self::database()->get_table_name( 'item' === $type ? 'items' : 'collections' );
		$sql   = 'item' === $type
			? 'UPDATE %i SET sharing_token = NULL, date_modified = %s, content_revision = content_revision + 1 WHERE id = %d AND sharing_token = %s'
			: 'UPDATE %i SET sharing_token = NULL, date_modified = %s WHERE id = %d AND sharing_token = %s';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- One of two fixed statements; the watched table write moves the public cache generation.
		return false === $wpdb->query( $wpdb->prepare( $sql, $table, current_time( 'mysql' ), $id, (string) ( $object->sharing_token ?? '' ) ) ) ? self::error( 'unavailable' ) : true;
	}

	/**
	 * Note that a link was used, at most once an hour. It never fails a request.
	 *
	 * @param object $row Row of the link.
	 */
	public function used( object $row ): void {
		global $wpdb;
		$before = gmdate( 'Y-m-d H:i:s', ( $this->clock )() - self::USED_EVERY );
		if ( null !== $row->last_used_at && (string) $row->last_used_at > $before ) {
			return;
		}
		$quiet = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A rare write to one row.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET last_used_at = %s WHERE id = %d', $this->table(), $this->now(), (int) $row->id ) );
		$wpdb->suppress_errors( $quiet );
		$wpdb->last_error = '';
	}

	/**
	 * Name what a link is to: the item's or collection's title, or whose list it is.
	 *
	 * @param object $row       Row of the link.
	 * @param bool   $available False when the database could not say.
	 */
	public function title( object $row, bool &$available = true ): string {
		$available = true;
		if ( 'list' === $row->object_type ) {
			$owner = get_userdata( (int) $row->object_id );
			return is_object( $owner ) ? (string) $owner->display_name : '';
		}
		$object = $this->object( (string) $row->object_type, (int) $row->object_id, $available );
		return null === $object ? '' : wp_strip_all_tags( html_entity_decode( stripslashes( (string) $object->title ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * The row of the item or collection a link is to; null for a list.
	 *
	 * @param string $type      One of TYPES.
	 * @param int    $id        Object.
	 * @param bool   $available False when the database could not say.
	 */
	public function object( string $type, int $id, bool &$available = true ): ?object {
		$available = true;
		if ( 'item' === $type ) {
			return $this->item( $id, $available );
		}
		if ( 'collection' === $type ) {
			return $this->read( 'SELECT * FROM %i WHERE id = %d', array( self::database()->get_table_name( 'collections' ), $id ), $available );
		}
		return null;
	}

	/**
	 * Delete the links of an account that is gone: those it made and those to its list.
	 *
	 * @param int $user Account.
	 */
	public static function delete_of_user( int $user ): void {
		global $wpdb;
		if ( $user < 1 ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Removal of one account's rows.
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE created_by = %d OR (object_type = 'list' AND object_id = %d)", self::database()->get_table_name( 'share_links' ), $user, $user ) );
		self::$instance = null;
	}

	/**
	 * Delete the links to items or collections that are gone. Best effort after
	 * their deletion: a link to nothing opens nothing.
	 *
	 * @param string $type `item` or `collection`.
	 * @param int[]  $ids  Deleted identities.
	 */
	public static function delete_of_objects( string $type, array $ids ): void {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( ! $ids ) {
			return;
		}
		$quiet = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- A generated %d list; removal of rows.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE object_type = %s AND object_id IN (' . implode( ', ', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( self::database()->get_table_name( 'share_links' ), $type ), $ids ) ) );
		$wpdb->suppress_errors( $quiet );
		$wpdb->last_error = '';
		self::$instance   = null;
	}

	/**
	 * Read one link by its public identifier.
	 *
	 * @param string $uuid      Identifier.
	 * @param bool   $available False when the database could not say.
	 */
	private function by_uuid( string $uuid, bool &$available ): ?object {
		return $this->read( 'SELECT * FROM %i WHERE link_uuid = %s', array( $this->table(), $uuid ), $available );
	}

	/**
	 * Which of some items a link names, directly.
	 *
	 * @param object    $link      Row of the link.
	 * @param list<int> $ids       Items asked about.
	 * @param bool      $available False when the database could not say.
	 * @return list<int>
	 */
	private function named( object $link, array $ids, bool &$available ): array {
		$object = (int) $link->object_id;
		if ( 'item' === $link->object_type ) {
			return array_values( array_intersect( $ids, array( $object ) ) );
		}
		if ( 'collection' === $link->object_type ) {
			$rows = $this->read_all(
				'SELECT item_id FROM %i WHERE collection_id = %d AND item_id IN (' . implode( ', ', array_fill( 0, count( $ids ), '%d' ) ) . ')',
				array_merge( array( self::database()->get_table_name( 'collection_relationships' ), $object ), $ids ),
				$available
			);
			return array_map( static fn( object $row ): int => (int) $row->item_id, $rows );
		}
		return array_values( array_intersect( $ids, $this->bookmarks( $object, $available ) ) );
	}

	/**
	 * The bookmarks of an account.
	 *
	 * @param int  $user      Account.
	 * @param bool $available False when they could not be read.
	 * @return list<int>
	 */
	private function bookmarks( int $user, bool &$available ): array {
		$ids       = Free_Library_Bookmark_Service::read_ids( $user );
		$available = ! is_wp_error( $ids );
		return is_wp_error( $ids ) ? array() : array_values( array_map( 'intval', $ids ) );
	}

	/**
	 * Whether the object still has a link from before share links.
	 *
	 * @param string      $type      One of TYPES.
	 * @param int         $id        Object.
	 * @param object|null $object    Row of the item or collection.
	 * @param bool        $available False when the database could not say.
	 */
	private function earlier_token( string $type, int $id, ?object $object, bool &$available ): bool {
		if ( 'list' === $type ) {
			return '' !== (string) get_user_meta( $id, '_free_library_profile_sharing_token', true );
		}
		return null !== $object && '' !== (string) ( $object->sharing_token ?? '' );
	}

	/**
	 * Read an item row.
	 *
	 * @param int  $id        Item.
	 * @param bool $available False when the database could not say.
	 */
	private function item( int $id, bool &$available ): ?object {
		return $this->read( 'SELECT * FROM %i WHERE id = %d', array( self::database()->get_table_name( 'items' ), $id ), $available );
	}

	/**
	 * Read one row. A failure is told apart from an absent row.
	 *
	 * @param string      $sql       Statement with placeholders.
	 * @param list<mixed> $values    Values of the placeholders.
	 * @param bool        $available False when the database could not say.
	 */
	private function read( string $sql, array $values, bool &$available ): ?object {
		return $this->read_all( $sql, $values, $available )[0] ?? null;
	}

	/**
	 * Read rows. A failure is told apart from no rows.
	 *
	 * @param string      $sql       Statement with placeholders.
	 * @param list<mixed> $values    Values of the placeholders.
	 * @param bool        $available False when the database could not say.
	 * @return list<object>
	 */
	private function read_all( string $sql, array $values, bool &$available ): array {
		global $wpdb;
		$quiet            = $wpdb->suppress_errors( true );
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Fixed statements of this class, prepared here; authority is never cached.
		$rows      = $wpdb->get_results( $wpdb->prepare( $sql, $values ) );
		$available = is_array( $rows ) && empty( $wpdb->last_error );
		$wpdb->suppress_errors( $quiet );
		return $available ? array_values( $rows ) : array();
	}

	/**
	 * The last second of a day of the site, in UTC, or null when the day is not one a link may end on.
	 *
	 * @param string $day `YYYY-MM-DD`, tomorrow to ten years ahead.
	 */
	private function end_of_day( string $day ): ?string {
		$zone = wp_timezone();
		$date = 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $day ) ? DateTimeImmutable::createFromFormat( '!Y-m-d', $day, $zone ) : false;
		if ( false === $date || $date->format( 'Y-m-d' ) !== $day ) {
			return null;
		}
		$today = ( new DateTimeImmutable( '@' . ( $this->clock )() ) )->setTimezone( $zone );
		if ( $day <= $today->format( 'Y-m-d' ) || $day > $today->modify( '+10 years' )->format( 'Y-m-d' ) ) {
			return null;
		}
		return $date->setTime( 23, 59, 59 )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}

	/** The day a link ends when none is chosen: a month from today, in the site's time zone. */
	public function default_day(): string {
		$today = ( new DateTimeImmutable( '@' . ( $this->clock )() ) )->setTimezone( wp_timezone() );
		// A month after 31 January is the last day of February.
		return min( $today->modify( '+1 month' )->format( 'Y-m-d' ), $today->modify( 'last day of next month' )->format( 'Y-m-d' ) );
	}

	/** Now, as the table keeps it. */
	private function now(): string {
		return gmdate( 'Y-m-d H:i:s', ( $this->clock )() );
	}

	/** Name of the table. */
	private function table(): string {
		return (string) self::database()->get_table_name( 'share_links' );
	}

	/** The plugin's table names. */
	private static function database(): Free_Library_Database {
		return Free_Library_Database::instance();
	}

	/**
	 * Whether an account exists and is an approved member.
	 *
	 * @param int $user Account.
	 */
	private static function is_member( int $user ): bool {
		return $user > 0 && is_object( get_userdata( $user ) ) && Free_Library_Membership_Adapter::is_approved_principal( $user );
	}

	/**
	 * A positive row number, or 0.
	 *
	 * @param mixed $value Candidate.
	 */
	private static function number( $value ): int {
		return is_int( $value ) || ( is_string( $value ) && ctype_digit( $value ) ) ? (int) $value : 0;
	}

	/**
	 * A refusal in words.
	 *
	 * @param string $code Short name.
	 */
	public static function error( string $code ): WP_Error {
		$known = array(
			'invalid'     => array( 400, __( 'The request is incomplete or a value in it is not valid.', 'free-library' ) ),
			'invalid_day' => array( 400, __( 'Choose a last day from tomorrow to ten years ahead.', 'free-library' ) ),
			'forbidden'   => array( 403, __( 'You do not have permission to make a link to this.', 'free-library' ) ),
			'not_found'   => array( 404, __( 'This link or what it names does not exist.', 'free-library' ) ),
			'no_page'     => array( 409, __( 'Links need a published page for the catalogue and readable addresses (Settings > Permalinks).', 'free-library' ) ),
			'closed'      => array( 404, __( 'This link does not open anything any more. Ask the person who sent it.', 'free-library' ) ),
			'unavailable' => array( 503, __( 'The links could not be read or changed just now. Try again in a moment.', 'free-library' ) ),
		);
		list( $status, $message ) = $known[ $code ] ?? $known['unavailable'];
		return new WP_Error( 'share_link_' . $code, $message, array( 'status' => $status ) );
	}
}
