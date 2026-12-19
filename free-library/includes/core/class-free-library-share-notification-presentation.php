<?php
/**
 * Recipient-scoped presentation for named Library sharing.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Keeps email, push and BuddyPress wording on the same access-checked source. */
final class Free_Library_Share_Notification_Presentation {
	/**
	 * Render only canonical metadata admitted for this recipient.
	 *
	 * @param array<string,mixed> $context Current Library access proof.
	 * @return array{subject:string,text:string,html:string,link:string,heading:string}
	 */
	public static function message( array $context ): array {
		$switched = function_exists( 'switch_to_user_locale' ) && switch_to_user_locale( (int) $context['recipient_id'] );
		try {
			$sender = get_userdata( (int) $context['sender_id'] );
			$name   = $sender ? sanitize_text_field( $sender->display_name ) : __( 'Someone', 'free-library' );
			$title  = sanitize_text_field( $context['title'] );
			$text   = 'collection' === $context['entity_type']
				? sprintf( /* translators: 1: sender name, 2: collection title. */ __( '%1$s shared the collection “%2$s” with you.', 'free-library' ), $name, $title )
				: sprintf( /* translators: 1: sender name, 2: item title. */ __( '%1$s shared “%2$s” with you.', 'free-library' ), $name, $title );
			return array(
				'subject' => $text,
				'text'    => $text,
				'html'    => '<p>' . esc_html( $text ) . '</p><p>' . esc_html__( 'Sign in with your account to open it. Access follows the resource’s current settings.', 'free-library' ) . '</p>',
				'link'    => $context['url'],
				'heading' => __( 'Shared with you', 'free-library' ),
			);
		} finally {
			if ( $switched ) {
				restore_previous_locale();
			}
		}
	}

	/**
	 * Format a stored notification only for its current named recipient.
	 *
	 * @param int    $grant_id Exact grant incarnation.
	 * @param string $format BuddyPress output mode.
	 * @return array{text:string,link:string}|string
	 */
	public static function format( int $grant_id, string $format ): array|string {
		$context = Free_Library_Share_Notification_Access::resolve( $grant_id );
		$text    = __( 'Shared Library resource', 'free-library' );
		$base    = free_library_get_catalogue_url();
		$url     = '' !== $base ? trailingslashit( $base ) . 'my-library/' : home_url( '/' );
		if ( is_array( $context ) && get_current_user_id() === $context['recipient_id'] ) {
			$message = self::message( $context );
			$text    = $message['text'];
			$url     = $message['link'];
		}
		return 'string' === $format
			? '<a href="' . esc_url( $url ) . '">' . esc_html( $text ) . '</a>'
			: array(
				'text' => $text,
				'link' => $url,
			);
	}
}
