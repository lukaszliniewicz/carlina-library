<?php
/**
 * Narrow compatibility adapter for optional comment activity and notification
 * events.
 *
 * Loading this class is intentionally passive. It does not construct payloads,
 * inspect the current principal, read or write the database, or infer an
 * installation identity. BuddyPress remains an optional event provider.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-free-library-activity-cleanup-proof.php';

/**
 * Forward each comment host operation without combining their authority.
 */
final class Free_Library_Comment_Events_Adapter {
	/**
	 * Resolve the actor link used by comment activity.
	 *
	 * This is deliberately separate from publication: the caller owns the
	 * exact action string and the optional provider may be absent.
	 *
	 * @param mixed $user_id WordPress principal ID.
	 * @return mixed Raw host result, or false when the host is unavailable.
	 */
	public static function get_comment_activity_actor_link( $user_id ) {
		if ( ! function_exists( 'bp_core_get_userlink' ) ) {
			return false;
		}

		return bp_core_get_userlink( $user_id );
	}

	/**
	 * Publish a comment activity event through the optional host.
	 *
	 * @param array<array-key,mixed> $payload Exact host payload assembled by the caller.
	 * @return mixed Host result, or false when the host is unavailable.
	 */
	public static function publish_comment_activity( array $payload ) {
		if ( ! function_exists( 'bp_activity_add' ) ) {
			return false;
		}

		return bp_activity_add( $payload );
	}

	/**
	 * Notify an item's owner through the optional host or neutral email.
	 *
	 * BuddyPress keeps its richer in-app notification. Without it, the owner
	 * receives one email per committed comment or review unless the shared
	 * Library email preference is off.
	 *
	 * @param array<array-key,mixed> $payload Exact host payload assembled by the caller.
	 * @return mixed Host result, a mail boolean on the neutral path, or false.
	 */
	public static function notify_comment_item_owner( array $payload ) {
		if ( function_exists( 'bp_notifications_add_notification' ) ) {
			return bp_notifications_add_notification( $payload );
		}

		return self::email_comment_item_owner( $payload );
	}

	/**
	 * Send one neutral owner email for a committed comment or review.
	 *
	 * @param array<array-key,mixed> $payload Host-shaped comment payload.
	 * @return bool Whether WordPress accepted the message.
	 */
	private static function email_comment_item_owner( array $payload ): bool {
		if ( ! function_exists( 'wp_mail' ) || ! function_exists( 'get_userdata' ) ) {
			return false;
		}
		$owner_id   = self::positive_id( $payload['user_id'] ?? null );
		$item_id    = self::positive_id( $payload['secondary_item_id'] ?? null );
		$comment_id = self::positive_id( $payload['item_id'] ?? null );
		if ( $owner_id < 1 || $item_id < 1 ) {
			return false;
		}
		$accepts_email = class_exists( 'Free_Library_Share_Notification_BP_Adapter' )
			? Free_Library_Share_Notification_BP_Adapter::email_enabled( $owner_id )
			: ( ! function_exists( 'get_user_meta' ) || in_array( get_user_meta( $owner_id, 'notification_free_library_sharing', true ), array( '', 'yes' ), true ) );
		if ( ! $accepts_email ) {
			return false;
		}
		$owner = get_userdata( $owner_id );
		if ( ! is_object( $owner ) || ! isset( $owner->user_email ) || '' === $owner->user_email ) {
			return false;
		}

		$details = self::comment_email_details( $comment_id, $item_id );
		$title   = is_array( $details ) ? $details['title'] : '';
		$type    = is_array( $details ) ? $details['type'] : 'comment';
		$excerpt = is_array( $details ) ? $details['excerpt'] : '';
		$subject = 'review' === $type
			? sprintf(
				/* translators: %s: Library item title. */
				__( 'A review was posted on “%s”', 'free-library' ),
				'' !== $title ? $title : __( 'your Library item', 'free-library' )
			)
			: sprintf(
				/* translators: %s: Library item title. */
				__( 'A comment was posted on “%s”', 'free-library' ),
				'' !== $title ? $title : __( 'your Library item', 'free-library' )
			);
		$lines   = array( $subject );
		if ( '' !== $excerpt ) {
			$lines[] = $excerpt;
		}
		$link = function_exists( 'free_library_get_item_permalink' ) ? free_library_get_item_permalink( $item_id ) : '';
		if ( '' !== $link ) {
			$lines[] = $link;
		}
		if ( class_exists( 'Free_Library_Share_Notification_BP_Adapter' ) ) {
			$unsubscribe = Free_Library_Share_Notification_BP_Adapter::unsubscribe_url( $owner_id );
			if ( '' !== $unsubscribe ) {
				$lines[] = sprintf(
					/* translators: %s: unsubscribe URL. */
					__( 'To stop receiving these emails, open %s', 'free-library' ),
					$unsubscribe
				);
			}
		}

		return true === wp_mail( $owner->user_email, $subject, implode( "\n\n", $lines ) );
	}

	/**
	 * Read bounded comment metadata for the neutral email.
	 *
	 * @param int $comment_id Comment ID, when the caller supplied one.
	 * @param int $item_id Item ID.
	 * @return array{title:string,type:string,excerpt:string}|null
	 */
	private static function comment_email_details( int $comment_id, int $item_id ): ?array {
		if ( $comment_id < 1 || ! class_exists( 'Free_Library_Database' ) ) {
			return null;
		}
		global $wpdb;
		if ( ! is_object( $wpdb ) ) {
			return null;
		}
		try {
			$database       = Free_Library_Database::instance();
			$comments_table = $database->get_table_name( 'comments' );
			$items_table    = $database->get_table_name( 'items' );
			if ( ! is_string( $comments_table ) || '' === $comments_table || ! is_string( $items_table ) || '' === $items_table ) {
				return null;
			}
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is fixed by Free_Library_Database and the comment ID is prepared.
			$comment = $wpdb->get_row( $wpdb->prepare( "SELECT type, status, content FROM {$comments_table} WHERE id = %d LIMIT 1", $comment_id ) );
			if ( ! empty( $wpdb->last_error ) || ! is_object( $comment ) ) {
				return null;
			}
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is fixed by Free_Library_Database and the item ID is prepared.
			$item = $wpdb->get_row( $wpdb->prepare( "SELECT title FROM {$items_table} WHERE id = %d LIMIT 1", $item_id ) );
			if ( ! empty( $wpdb->last_error ) || ! is_object( $item ) ) {
				return null;
			}
			$type    = is_string( $comment->type ?? null ) ? $comment->type : 'comment';
			// Changed since, it waits again, and only its author and the editors may read it.
			$content = 'approved' === ( $comment->status ?? null ) && is_string( $comment->content ?? null ) ? $comment->content : '';
			$title   = is_string( $item->title ?? null ) ? $item->title : '';
			return array(
				'title'   => self::short_text( $title, 120 ),
				'type'    => 'review' === $type ? 'review' : 'comment',
				'excerpt' => self::short_text( wp_strip_all_tags( $content ), 280 ),
			);
		} catch ( Throwable $error ) {
			return null;
		}
	}

	/**
	 * Cut a display string in characters and drop control characters.
	 *
	 * @param string $value Raw display value.
	 * @param int    $limit Maximum characters.
	 * @return string
	 */
	private static function short_text( string $value, int $limit ): string {
		$cleaned = preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $value );
		if ( is_string( $cleaned ) ) {
			$value = $cleaned;
		}
		$value = trim( $value );
		if ( $limit > 0 && function_exists( 'mb_strlen' ) && mb_strlen( $value, 'UTF-8' ) > $limit ) {
			$value = rtrim( mb_substr( $value, 0, $limit, 'UTF-8' ) ) . '…';
		}
		return $value;
	}

	/**
	 * Admit a positive native or decimal identity without coercion.
	 *
	 * @param mixed $value Raw identity.
	 * @return int Positive ID, or zero.
	 */
	private static function positive_id( $value ): int {
		if ( is_int( $value ) ) {
			return $value > 0 ? $value : 0;
		}
		if ( is_string( $value ) && 1 === preg_match( '/\A[1-9][0-9]{0,17}\z/', $value ) ) {
			return (int) $value;
		}
		return 0;
	}

	/**
	 * Remove activity for a deleted comment through the optional host.
	 *
	 * This is deliberately distinct from publishing comment activity. The
	 * caller owns the post-commit deletion lifecycle and exact host criteria.
	 *
	 * @param array<array-key,mixed> $criteria Exact host criteria assembled by the caller.
	 * @return bool Whether matching comment activity is proven absent.
	 */
	public static function remove_deleted_comment_activity( array $criteria ) {
		return Free_Library_Activity_Cleanup_Proof::remove_comment_activity( $criteria );
	}
}
