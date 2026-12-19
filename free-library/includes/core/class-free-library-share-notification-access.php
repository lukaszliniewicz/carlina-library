<?php
/**
 * Fresh explicit-recipient access resolution for share notifications.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Resolve only the current exact grant, canonical metadata and safe permalink. */
final class Free_Library_Share_Notification_Access {
	/**
	 * Revalidate an invitation without principal impersonation or bearer secrets.
	 *
	 * @param int $grant_id Exact grant incarnation.
	 * @return array{grant_id:int,entity_type:string,entity_id:int,recipient_id:int,sender_id:int,title:string,url:string}|WP_Error|null
	 */
	public static function resolve( int $grant_id ): array|WP_Error|null {
		$db = $GLOBALS['wpdb'] ?? null;
		if ( $grant_id <= 0 || ! $db instanceof wpdb ) {
			return Free_Library_Share_Notification_Store::unavailable();
		}
		$result = Free_Library_Share_Notification_Store::checked(
			$db,
			static function () use ( $db, $grant_id ) {
				$database = Free_Library_Database::instance();
				$outbox   = $database->get_table_name( 'share_notifications' );
				$grants   = $database->get_table_name( 'shared_access' );
				if ( ! is_string( $outbox ) || '' === $outbox || ! is_string( $grants ) || '' === $grants || ! Free_Library_Share_Notification_Store::clean( $db ) ) {
					return Free_Library_Share_Notification_Store::unavailable();
				}
				$sql = $db->prepare( 'SELECT g.id, g.entity_type, g.entity_id, g.user_id, n.sender_id FROM %i g INNER JOIN %i n ON n.id = g.id WHERE g.id = %d LIMIT 2', $grants, $outbox, $grant_id );
				if ( ! is_string( $sql ) || ! Free_Library_Share_Notification_Store::clean( $db ) ) {
					return Free_Library_Share_Notification_Store::unavailable();
				}
				$rows = Free_Library_Share_Notification_Store::checked( $db, static fn() => $db->get_results( $sql, ARRAY_A ) );
				if ( ! Free_Library_Share_Notification_Store::clean( $db ) || ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) > 1 ) {
					return Free_Library_Share_Notification_Store::unavailable();
				}
				if ( array() === $rows ) {
					return null;
				}
				$row = $rows[0];
				if ( ! is_array( $row ) || 5 !== count( $row ) || Free_Library_Share_Notification_Store::positive_id( $row['id'] ?? null ) !== $grant_id || ! in_array( $row['entity_type'] ?? null, array( 'item', 'collection' ), true ) ) {
					return Free_Library_Share_Notification_Store::unavailable();
				}
				$entity_id    = Free_Library_Share_Notification_Store::positive_id( $row['entity_id'] ?? null );
				$recipient_id = Free_Library_Share_Notification_Store::positive_id( $row['user_id'] ?? null );
				$sender_id    = Free_Library_Share_Notification_Store::positive_id( $row['sender_id'] ?? null );
				if ( false === $entity_id || false === $recipient_id || false === $sender_id ) {
					return Free_Library_Share_Notification_Store::unavailable();
				}
				if ( $recipient_id === $sender_id ) {
					return null;
				}
				$user = Free_Library_Share_Notification_Store::checked( $db, static fn() => get_userdata( $recipient_id ) );
				if ( ! Free_Library_Share_Notification_Store::clean( $db ) ) {
					return Free_Library_Share_Notification_Store::unavailable();
				}
				if ( false === $user ) {
					return null;
				}
				if ( ! $user instanceof WP_User || Free_Library_Share_Notification_Store::positive_id( $user->ID ) !== $recipient_id ) {
					return Free_Library_Share_Notification_Store::unavailable();
				}
				foreach ( array( 'spam', 'deleted', 'user_status' ) as $field ) {
					if ( isset( $user->$field ) && ! in_array( $user->$field, array( 0, '0', false, '' ), true ) ) {
						return null;
					}
				}
				$table = $database->get_table_name( 'item' === $row['entity_type'] ? 'items' : 'collections' );
				if ( ! is_string( $table ) || '' === $table || ! Free_Library_Share_Notification_Store::clean( $db ) ) {
					return Free_Library_Share_Notification_Store::unavailable();
				}
				$sql = $db->prepare( 'SELECT * FROM %i WHERE id = %d LIMIT 2', $table, $entity_id );
				if ( ! is_string( $sql ) || ! Free_Library_Share_Notification_Store::clean( $db ) ) {
					return Free_Library_Share_Notification_Store::unavailable();
				}
				$entities = Free_Library_Share_Notification_Store::checked( $db, static fn() => $db->get_results( $sql, ARRAY_A ) );
				if ( ! Free_Library_Share_Notification_Store::clean( $db ) || ! is_array( $entities ) || ! array_is_list( $entities ) || count( $entities ) > 1 ) {
					return Free_Library_Share_Notification_Store::unavailable();
				}
				if ( array() === $entities ) {
					return null;
				}
				$entity = $entities[0];
				if ( ! is_array( $entity ) || Free_Library_Share_Notification_Store::positive_id( $entity['id'] ?? null ) !== $entity_id || ! is_string( $entity['title'] ?? null ) || ! is_string( $entity['slug'] ?? null ) || '' === $entity['slug'] ) {
					return Free_Library_Share_Notification_Store::unavailable();
				}
				$decision = Free_Library_Share_Notification_Store::checked( $db, static fn() => 'item' === $row['entity_type'] ? Free_Library_Policy_Service::decide_item_metadata_view( (object) $entity, '', $recipient_id ) : Free_Library_Policy_Service::decide_collection_metadata_view( (object) $entity, '', array( 'principal_id' => $recipient_id ) ) );
				if ( ! Free_Library_Share_Notification_Store::clean( $db ) || ! is_array( $decision ) || ! is_bool( $decision['allowed'] ?? null ) ) {
					return Free_Library_Share_Notification_Store::unavailable();
				}
				// Unavailable evidence is retryable; only a real denial cancels.
				if ( in_array( ( $decision['reason']['code'] ?? null ), array( 'collection_metadata_query_failed', 'legacy_item_metadata_unavailable' ), true ) ) {
					return Free_Library_Share_Notification_Store::unavailable();
				}
				if ( true !== $decision['allowed'] ) {
					return null;
				}
				$url  = 'item' === $row['entity_type'] ? free_library_get_item_permalink_from_slug( $entity['slug'] ) : free_library_get_collection_permalink( $entity['slug'] );
				$home = home_url( '/' );
				if ( ! Free_Library_Share_Notification_Store::clean( $db ) || ! self::safe_url( $url, $home ) ) {
					return Free_Library_Share_Notification_Store::unavailable();
				}
				// Reprove the exact incarnation after all dependency callbacks.
				$proof = $db->prepare( 'SELECT id, entity_type, entity_id, user_id FROM %i WHERE id = %d LIMIT 2', $grants, $grant_id );
				if ( ! is_string( $proof ) || ! Free_Library_Share_Notification_Store::clean( $db ) ) {
					return Free_Library_Share_Notification_Store::unavailable();
				}
				$current = Free_Library_Share_Notification_Store::checked( $db, static fn() => $db->get_results( $proof, ARRAY_A ) );
				if ( ! Free_Library_Share_Notification_Store::clean( $db ) || ! is_array( $current ) || ! array_is_list( $current ) || count( $current ) > 1 ) {
					return Free_Library_Share_Notification_Store::unavailable();
				}
				if ( array() === $current ) {
					return null;
				}
				if ( ! is_array( $current[0] ) || 4 !== count( $current[0] ) || Free_Library_Share_Notification_Store::positive_id( $current[0]['id'] ?? null ) !== $grant_id || ( $current[0]['entity_type'] ?? null ) !== $row['entity_type'] || Free_Library_Share_Notification_Store::positive_id( $current[0]['entity_id'] ?? null ) !== $entity_id || Free_Library_Share_Notification_Store::positive_id( $current[0]['user_id'] ?? null ) !== $recipient_id ) {
					return Free_Library_Share_Notification_Store::unavailable();
				}
				return array(
					'grant_id'     => $grant_id,
					'entity_type'  => $row['entity_type'],
					'entity_id'    => $entity_id,
					'recipient_id' => $recipient_id,
					'sender_id'    => $sender_id,
					'title'        => $entity['title'],
					'url'          => $url,
				);
			}
		);
		return is_array( $result ) || null === $result || is_wp_error( $result ) ? $result : Free_Library_Share_Notification_Store::unavailable();
	}

	/**
	 * Permit only absolute same-origin HTTP(S) canonical links without credentials.
	 *
	 * @param mixed $url Canonical URL.
	 * @param mixed $home Current installation URL.
	 * @return bool
	 */
	private static function safe_url( mixed $url, mixed $home ): bool {
		if ( ! is_string( $url ) || ! is_string( $home ) || false === filter_var( $url, FILTER_VALIDATE_URL ) || preg_match( '/[\x00-\x20\\\\]/', $url ) ) {
			return false;
		}
		$parts  = wp_parse_url( $url );
		$origin = wp_parse_url( $home );
		if ( ! is_array( $parts ) || ! is_array( $origin ) || ! in_array( $parts['scheme'] ?? '', array( 'https', 'http' ), true ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) ) {
			return false;
		}
		return strtolower( $parts['host'] ?? '' ) === strtolower( $origin['host'] ?? '' ) && ( $origin['scheme'] ?? '' ) === $parts['scheme'] && ( $parts['port'] ?? ( 'https' === $parts['scheme'] ? 443 : 80 ) ) === ( $origin['port'] ?? ( 'https' === $origin['scheme'] ? 443 : 80 ) );
	}
}
