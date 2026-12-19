<?php
/**
 * Optional host selection for one durable share-notification channel.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The host owns delivery when active; neutral installations keep local delivery. */
final class Free_Library_Share_Notification_Delivery {
	/**
	 * Deliver after proving current grant authority, never from a queued payload.
	 *
	 * @param int    $grant_id Exact grant incarnation.
	 * @param string $channel Fixed channel.
	 * @return 'sent'|'skipped'|'retry'|'cancelled'
	 */
	public static function deliver( int $grant_id, string $channel ): string {
		if ( ! in_array( $channel, array( 'email', 'in_app', 'push' ), true ) ) {
			return 'retry';
		}
		if ( class_exists( 'IARF_Library_Share_Notification_Gateway', false ) || class_exists( 'IARF_Plugin_Loader', false ) ) {
			if ( ! class_exists( 'IARF_Library_Share_Notification_Gateway', false ) || 1 !== IARF_Library_Share_Notification_Gateway::contract_version() ) {
				return 'retry';
			}
			return IARF_Library_Share_Notification_Gateway::deliver( $grant_id, $channel );
		}
		$context = Free_Library_Share_Notification_Access::resolve( $grant_id );
		if ( null === $context ) {
			return 'cancelled';
		}
		if ( is_wp_error( $context ) ) {
			return 'retry';
		}
		if ( 'push' === $channel ) {
			return 'skipped';
		}
		if ( 'in_app' === $channel ) {
			return Free_Library_Share_Notification_BP_Adapter::available()
				? ( self::add_in_app( $context ) ? 'sent' : 'retry' )
				: 'skipped';
		}
		$preference = Free_Library_Share_Notification_BP_Adapter::email_enabled( (int) $context['recipient_id'] );
		if ( ! $preference ) {
			return 'skipped';
		}
		$message = Free_Library_Share_Notification_Presentation::message( $context );
		if ( function_exists( 'bp_send_email' ) ) {
			return Free_Library_Share_Notification_BP_Adapter::email( $context, $message ) ? 'sent' : 'retry';
		}
		$recipient   = get_userdata( $context['recipient_id'] );
		$unsubscribe = Free_Library_Share_Notification_BP_Adapter::unsubscribe_url( (int) $context['recipient_id'] );
		$body        = $message['text'] . "\n\n" . $message['link'];
		$headers     = array();
		if ( '' !== $unsubscribe ) {
			$body     .= "\n\n" . sprintf(
				/* translators: %s: unsubscribe URL. */
				__( 'To stop receiving these emails, open %s', 'free-library' ),
				$unsubscribe
			);
			$headers[] = 'List-Unsubscribe: <' . $unsubscribe . '>';
			$headers[] = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
		}
		return $recipient && wp_mail( $recipient->user_email, $message['subject'], $body, $headers ) ? 'sent' : 'retry';
	}

	/**
	 * Use the same exact BuddyPress record for both host configurations.
	 *
	 * @param array<string,mixed> $context Current Library proof.
	 * @return bool Whether a record exists or was created.
	 */
	public static function add_in_app( array $context ): bool {
		return Free_Library_Share_Notification_BP_Adapter::add_in_app( $context );
	}
}
