<?php
/**
 * The authors, topics, collections and saved works of the reading-app feed.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What each group holds for the current user. Only works with a document file
 * that the catalogue shows this person count, so an empty group is not listed.
 * Download permission and course material are decided per work when a page is
 * built, so a listed group can still turn out empty.
 */
final class Free_Library_OPDS_Groups {
	/**
	 * Name of an author with something to list.
	 *
	 * @param int $id Author.
	 * @return string|WP_Error|null Null when there is nothing this person may know about.
	 */
	public static function author_name( int $id ): string|WP_Error|null {
		global $wpdb;
		$works = ( new Free_Library_Item_Read_Service() )->get_document_file_ids( array( 'bibliographic_author_ids' => array( $id ) ), 1 );
		if ( is_wp_error( $works ) || array() === $works ) {
			return is_wp_error( $works ) ? $works : null;
		}
		$table = Free_Library_Database::instance()->get_table_name( 'authors' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is fixed by Free_Library_Database.
		$name = $wpdb->get_var( $wpdb->prepare( "SELECT name FROM {$table} WHERE id = %d", $id ) );
		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'db_error', '', array( 'status' => 500 ) );
		}
		return is_string( $name ) && '' !== $name ? $name : null;
	}

	/**
	 * Content categories with works, and those above them.
	 *
	 * @return array<int,array{title:string,parent:int,direct:bool}>|WP_Error By term ID, in name order.
	 */
	public static function topics(): array|WP_Error {
		$used = ( new Free_Library_Item_Read_Service() )->get_document_file_term_ids();
		if ( is_wp_error( $used ) ) {
			return $used;
		}
		$terms = ( new Free_Library_Taxonomy_Service() )->get_public_terms_result( 'content_category' );
		if ( $terms['query_failed'] ) {
			return new WP_Error( 'db_error', '', array( 'status' => 500 ) );
		}
		$topics = array();
		foreach ( $terms['terms'] as $term ) {
			$topics[ (int) $term->id ] = array(
				'title'  => (string) $term->name,
				'parent' => (int) $term->parent,
				'direct' => in_array( (int) $term->id, $used, true ),
			);
		}
		return self::prune( $topics, static fn( array $topic ): bool => $topic['direct'] );
	}

	/**
	 * Collections this person is shown on the website, with what each one's page
	 * lists: its own works, and those of its subcollections unless it shows them
	 * as subcollections.
	 *
	 * @return array<int,array{title:string,parent:int,works:list<int>}>|WP_Error By collection ID, in title order.
	 */
	public static function collections(): array|WP_Error {
		global $wpdb;
		$db          = Free_Library_Database::instance();
		$collections = $db->get_table_name( 'collections' );
		$items       = $db->get_table_name( 'items' );
		$relations   = $db->get_table_name( 'collection_relationships' );
		$scope       = Free_Library_Policy_Service::begin_collection_discovery()->initial_predicates();
		$sql         = "SELECT c.* FROM {$collections} c WHERE " . ( $scope['where'] ? implode( ' AND ', $scope['where'] ) : '1 = 1' ) . ' ORDER BY c.title ASC, c.id ASC';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed identifiers and policy-owned predicates; values are prepared.
		$rows   = $wpdb->get_results( $scope['query_params'] ? $wpdb->prepare( $sql, $scope['query_params'] ) : $sql );
		$failed = ! empty( $wpdb->last_error );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is fixed by Free_Library_Database.
		$tree   = $wpdb->get_results( "SELECT id, parent_id FROM {$collections}" );
		$failed = $failed || ! empty( $wpdb->last_error );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifiers are fixed by Free_Library_Database.
		$held = $wpdb->get_results( "SELECT r.collection_id, r.item_id FROM {$relations} r INNER JOIN {$items} i ON i.id = r.item_id WHERE i.status = 'publish' AND i.parent_id = 0" );
		if ( ! is_array( $rows ) || ! is_array( $tree ) || ! is_array( $held ) || $failed || ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'db_error', '', array( 'status' => 500 ) );
		}

		$children = array();
		foreach ( $tree as $row ) {
			$children[ (int) $row->parent_id ][] = (int) $row->id;
		}
		$members = array();
		foreach ( $held as $row ) {
			$members[ (int) $row->collection_id ][] = (int) $row->item_id;
		}
		$choice = ( new Free_Library_Item_Read_Service() )->get_document_file_choice( array_values( array_unique( array_merge( array(), ...array_values( $members ) ) ) ) );
		if ( is_wp_error( $choice ) ) {
			return $choice;
		}

		$listed = array();
		foreach ( $rows as $row ) {
			$decision = Free_Library_Policy_Service::decide_collection_metadata_view( $row );
			if ( 'collection_metadata_query_failed' === ( $decision['reason']['code'] ?? '' ) ) {
				return new WP_Error( 'db_error', '', array( 'status' => 500 ) );
			}
			if ( empty( $decision['allowed'] ) ) {
				continue;
			}
			$id    = (int) $row->id;
			$below = array( $id => true );
			$queue = 'subcollections' === ( $row->display_mode ?? '' ) ? array() : array( $id );
			while ( $queue ) {
				foreach ( $children[ array_pop( $queue ) ] ?? array() as $child ) {
					if ( ! isset( $below[ $child ] ) ) {
						$below[ $child ] = true;
						$queue[]         = $child;
					}
				}
			}
			$own = array();
			foreach ( array_keys( $below ) as $collection ) {
				$own += array_flip( $members[ $collection ] ?? array() );
			}
			$listed[ $id ] = array(
				'title'  => (string) $row->title,
				'parent' => (int) $row->parent_id,
				// Newest first, as on the website, then the parts of works without a file of their own.
				'works'  => array_merge(
					array_values( array_filter( $choice['listed'], static fn( int $work ): bool => isset( $own[ $work ] ) ) ),
					...array_values( array_intersect_key( $choice['parts'], $own ) )
				),
			);
		}
		return self::prune( $listed, static fn( array $collection ): bool => array() !== $collection['works'] );
	}

	/**
	 * What the current user has saved in My Library and can list here, the most
	 * recently saved first.
	 *
	 * @return list<int>|WP_Error
	 */
	public static function shelf(): array|WP_Error {
		$saved = Free_Library_Bookmark_Service::read_ids( get_current_user_id() );
		if ( is_wp_error( $saved ) || array() === $saved ) {
			return $saved;
		}
		$choice = ( new Free_Library_Item_Read_Service() )->get_document_file_choice( $saved );
		if ( is_wp_error( $choice ) ) {
			return $choice;
		}
		$works = array();
		foreach ( array_reverse( $saved ) as $work ) {
			array_push( $works, ...( in_array( $work, $choice['listed'], true ) ? array( $work ) : $choice['parts'][ $work ] ?? array() ) );
		}
		// A part can be saved beside its whole.
		return array_values( array_unique( $works ) );
	}

	/**
	 * Keep the groups that hold something or have such a group below them. A
	 * group whose parent is not kept moves to the top.
	 *
	 * @template T of array{parent:int}
	 * @param array<int,T>      $groups By ID.
	 * @param callable(T): bool $holds  Whether a group itself holds something.
	 * @return array<int,T>
	 */
	private static function prune( array $groups, callable $holds ): array {
		$kept = array();
		foreach ( $groups as $id => $group ) {
			if ( ! $holds( $group ) ) {
				continue;
			}
			while ( isset( $groups[ $id ] ) && ! isset( $kept[ $id ] ) ) {
				$kept[ $id ] = true;
				$id          = $groups[ $id ]['parent'];
			}
		}
		$groups = array_intersect_key( $groups, $kept );
		foreach ( $groups as $id => $group ) {
			if ( ! isset( $groups[ $group['parent'] ] ) ) {
				$groups[ $id ]['parent'] = 0;
			}
		}
		return $groups;
	}
}
