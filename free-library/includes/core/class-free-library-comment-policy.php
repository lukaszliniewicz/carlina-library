<?php
/**
 * Who may write a comment, and whether it waits for approval.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The one owner of the comments setting's rule.
 *
 * A comment that waits is stored as `pending` when it has never been approved, so its notices are still to be sent,
 * and as `pending_again` when an approved one was changed. Readers see both as `pending`, and every query that asks
 * for `approved` leaves both out.
 */
final class Free_Library_Comment_Policy {
	const MODES  = array( 'open', 'approval', 'off' );

	const APPROVED      = 'approved';
	const PENDING       = 'pending';
	const PENDING_AGAIN = 'pending_again';

	/**
	 * The setting. A missing or unknown value leaves comments open.
	 *
	 * @return string
	 */
	public static function mode(): string {
		$mode = get_option( 'free_library_comments', 'open' );
		return is_string( $mode ) && in_array( $mode, self::MODES, true ) ? $mode : 'open';
	}

	/**
	 * The status of a new comment, or the refusal to take it.
	 *
	 * @param bool $moderator Whether the author is an editor or administrator.
	 * @return string|WP_Error
	 */
	public static function new_status( bool $moderator ): string|WP_Error {
		$mode = self::mode();
		if ( 'off' === $mode ) {
			return self::off();
		}
		return 'approval' === $mode && ! $moderator ? self::PENDING : self::APPROVED;
	}

	/**
	 * The status of a comment once it has been changed, or the refusal to change it.
	 *
	 * @param string $status    Stored status before the change.
	 * @param bool   $moderator Whether the person changing it is an editor or administrator.
	 * @return string|WP_Error
	 */
	public static function changed_status( string $status, bool $moderator ): string|WP_Error {
		$mode = self::mode();
		if ( 'off' === $mode ) {
			return self::off();
		}
		return 'approval' === $mode && ! $moderator && self::APPROVED === $status ? self::PENDING_AGAIN : $status;
	}

	/**
	 * Whether a stored status waits for approval.
	 *
	 * @param mixed $status Stored status.
	 * @return bool
	 */
	public static function waits( mixed $status ): bool {
		return self::PENDING === $status || self::PENDING_AGAIN === $status;
	}

	/**
	 * A short name for what a comment says now. An approval names it, so that only what was read is approved.
	 *
	 * @param array<string,mixed>|object $comment Stored comment.
	 * @return string
	 */
	public static function version( array|object $comment ): string {
		$row = (array) $comment;
		return substr( hash( 'sha256', $row['type'] . '|' . (int) $row['rating'] . '|' . $row['content'] ), 0, 16 );
	}

	/**
	 * The refusal while comments are switched off.
	 *
	 * @return WP_Error
	 */
	private static function off(): WP_Error {
		return new WP_Error( 'comments_off', __( 'Comments are switched off in this library.', 'free-library' ), array( 'status' => 403 ) );
	}
}
