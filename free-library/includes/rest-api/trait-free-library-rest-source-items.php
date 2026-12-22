<?php
/**
 * What the REST routes over sources share when they name items and folders.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Permission, items as the person asking may see them, and folders within their source.
 */
trait Free_Library_REST_Source_Items {
	/**
	 * Items read for this request, by id.
	 *
	 * @var array<int,object|null>
	 */
	private $items = array();

	/**
	 * Require someone who looks after sources.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return true|WP_Error
	 */
	public function manage_permissions_check( $request ) {
		unset( $request );
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'rest_not_logged_in', __( 'Authentication is required.', 'free-library' ), array( 'status' => 401 ) );
		}
		if ( ! free_library_user_can_manage_sources() ) {
			return new WP_Error( 'rest_forbidden', __( 'You do not have permission to manage sources.', 'free-library' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * What a person may see of an item.
	 *
	 * @param int $item_id Item.
	 * @return array<string,mixed>|null Null when there is no such item any more.
	 */
	private function seen( int $item_id ): ?array {
		if ( ! array_key_exists( $item_id, $this->items ) ) {
			$this->items[ $item_id ] = free_library_get_item_for_permissions( $item_id );
		}
		$item = $this->items[ $item_id ];
		if ( ! $item ) {
			return null;
		}
		if ( true !== ( Free_Library_Policy_Service::decide_item_metadata_view( $item )['allowed'] ?? null ) ) {
			return array( 'hidden' => true );
		}
		return array(
			'item_id' => $item_id,
			'title'   => (string) $item->title,
			'url'     => free_library_get_item_public_url( $item ),
		);
	}

	/**
	 * An item with its status and the address of its editor, for those who may see it.
	 *
	 * @param int $item_id Item.
	 * @return array<string,mixed>|null Null when there is no such item any more.
	 */
	private function seen_to_edit( int $item_id ): ?array {
		$seen = $this->seen( $item_id );
		if ( $seen && empty( $seen['hidden'] ) ) {
			$seen += array(
				'status'   => (string) $this->items[ $item_id ]->status,
				'edit_url' => self::edit_url( $item_id ),
			);
		}
		return $seen;
	}

	/**
	 * The address of an item's editor, or nothing where the library has no page.
	 *
	 * @param int $item_id Item.
	 */
	private static function edit_url( int $item_id ): string {
		$page_id = (int) get_option( 'free_library_page_id', 0 );
		$base    = $page_id ? get_permalink( $page_id ) : false;
		return $base ? user_trailingslashit( trailingslashit( $base ) . 'edit-item/' . $item_id ) : '';
	}

	/**
	 * The path of a folder within its source, whose own folder the source's name stands for.
	 *
	 * @param string      $folder Path within the root.
	 * @param string|null $source The source's folder within the root, or null when it cannot be read.
	 */
	private static function within( string $folder, ?string $source ): ?string {
		if ( null === $source ) {
			return null;
		}
		return '' !== $source && 0 === strpos( $folder . '/', $source . '/' ) ? ltrim( substr( $folder, strlen( $source ) ), '/' ) : $folder;
	}
}
