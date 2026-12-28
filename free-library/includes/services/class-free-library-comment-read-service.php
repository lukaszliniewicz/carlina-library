<?php
/**
 * Authorized comment reads and their existing response projections.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Directory_Adapter' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-directory-adapter.php';
}

if ( ! class_exists( 'Free_Library_Comment_Policy', false ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-comment-policy.php';
}

/** Read comments after the caller proves the corresponding item or operation authority. */
final class Free_Library_Comment_Read_Service {
	/**
	 * Return the complete existing tree or a finite unavailable result.
	 *
	 * @param int $item_id Authorized item identity.
	 * @return list<array<string,mixed>>|WP_Error
	 */
	public static function read( int $item_id ): array|WP_Error {
		global $wpdb;
		if ( $item_id <= 0 ) {
			return self::failure();
		}
		$read_db = $wpdb;
		try {
			$comments_table = Free_Library_Database::instance()->get_table_name( 'comments' );
			$comments       = $read_db->get_results(
				$read_db->prepare(
					"SELECT * FROM %i WHERE item_id = %d AND status IN ('approved','removed','pending','pending_again') ORDER BY date_created ASC",
					$comments_table,
					$item_id
				),
				ARRAY_A
			);
			$observed       = get_object_vars( $read_db );
			if ( $wpdb !== $read_db || ! array_key_exists( 'last_error', $observed )
				|| ! is_string( $observed['last_error'] ) || '' !== $observed['last_error'] ) {
				return self::failure();
			}
		} catch ( Throwable $read_failure ) {
			return self::failure();
		}
		if ( ! self::projectable_rows( $comments ) ) {
			return self::failure();
		}
		return self::format_tree( self::visible_rows( $comments ) );
	}

	/**
	 * Keep from the current viewer what waits for approval and is not theirs to see. A changed comment that has
	 * replies stays in the thread the way a removed one does.
	 *
	 * @param list<array<string,mixed>> $comments Admitted native rows.
	 * @return list<array<string,mixed>>
	 */
	private static function visible_rows( array $comments ): array {
		$waiting = array_filter( $comments, static fn ( array $row ): bool => Free_Library_Comment_Policy::waits( $row['status'] ?? null ) );
		if ( array() === $waiting || free_library_is_editor_or_admin() ) {
			return $comments;
		}
		$viewer  = (int) get_current_user_id();
		$waiting = array_filter( $waiting, static fn ( array $row ): bool => $viewer < 1 || (int) $row['user_id'] !== $viewer );
		if ( array() === $waiting ) {
			return $comments;
		}
		$children = array();
		foreach ( $comments as $index => $row ) {
			$children[ (int) $row['parent_id'] ][] = $index;
		}
		$shown = static function ( int $index, int $depth ) use ( &$shown, $comments, $children, $waiting ): bool {
			if ( ! isset( $waiting[ $index ] ) ) {
				return true;
			}
			if ( Free_Library_Comment_Policy::PENDING_AGAIN !== $comments[ $index ]['status'] || $depth > 50 ) {
				return false;
			}
			foreach ( $children[ (int) $comments[ $index ]['id'] ] ?? array() as $child ) {
				if ( $shown( $child, $depth + 1 ) ) {
					return true;
				}
			}
			return false;
		};
		$visible = array();
		foreach ( $comments as $index => $row ) {
			if ( ! $shown( $index, 0 ) ) {
				continue;
			}
			if ( isset( $waiting[ $index ] ) ) {
				$row = array_merge(
					$row,
					array(
						'content' => '',
						'user_id' => '0',
						'rating'  => '0',
						'status'  => 'removed',
					)
				);
			}
			$visible[] = $row;
		}
		return $visible;
	}
	/**
	 * Read one raw comment after operation-specific authority is established.
	 *
	 * A clean native absence remains distinct from every unavailable read.
	 *
	 * @param int $comment_id Authorized comment identity.
	 * @return array<string,mixed>|WP_Error|null
	 */
	public static function read_one( int $comment_id ): array|WP_Error|null {
		global $wpdb;
		if ( $comment_id <= 0 ) {
			return self::single_failure();
		}
		$read_db = $wpdb;
		try {
			$comments_table = Free_Library_Database::instance()->get_table_name( 'comments' );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table comes only from the fixed registry; the comment ID is prepared.
			$comment  = $read_db->get_row( $read_db->prepare( "SELECT * FROM {$comments_table} WHERE id = %d", $comment_id ), ARRAY_A );
			$observed = get_object_vars( $read_db );
			if ( $wpdb !== $read_db || ! array_key_exists( 'last_error', $observed )
				|| ! is_string( $observed['last_error'] ) || '' !== $observed['last_error'] ) {
				return self::single_failure();
			}
		} catch ( Throwable $read_failure ) {
			return self::single_failure();
		}
		if ( null === $comment ) {
			return null;
		}
		if ( ! self::projectable_rows( array( $comment ) ) ) {
			return self::single_failure();
		}
		return $comment;
	}

	/**
	 * Preserve single-comment presentation after persistence has completed.
	 *
	 * @param array<string,mixed> $comment Checked raw comment or deleted preimage.
	 * @return array<string,mixed>
	 */
	public static function format_one( array $comment ): array {
		return self::format_row( $comment );
	}

	/**
	 * Preserve the established author, avatar, date, content and threading output.
	 *
	 * Stored content is the source of truth and is never unslashed again: REST
	 * input arrives unslashed, so stripping here would corrupt every newly
	 * written comment. Rows written before that fix keep their stored bytes.
	 *
	 * A removed placeholder keeps its date and thread position but has no
	 * author, avatar or text.
	 *
	 * @param array<string,mixed> $comment Admitted native row.
	 * @return array<string,mixed>
	 */
	private static function format_row( array $comment ): array {
		$comment['children'] = array();
		if ( Free_Library_Comment_Policy::waits( $comment['status'] ?? null ) ) {
			$comment['status'] = Free_Library_Comment_Policy::PENDING;
		}
		if ( 'removed' === ( $comment['status'] ?? '' ) ) {
			$comment['author_name']       = '';
			$comment['author_avatar_url'] = '';
			$comment['date_formatted']    = date_i18n( get_option( 'date_format' ), strtotime( $comment['date_created'] ) );
			$comment['content']           = '';
			return $comment;
		}
		$user_info              = get_userdata( $comment['user_id'] );
		$comment['author_name'] = $user_info ? $user_info->display_name : __( 'Unknown', 'free-library' );

		$avatar = get_avatar_url( $comment['user_id'] );
		$avatar = Free_Library_Directory_Adapter::preferred_avatar_url( $comment['user_id'], $avatar );

		$comment['author_avatar_url'] = $avatar;
		$comment['date_formatted']    = date_i18n( get_option( 'date_format' ), strtotime( $comment['date_created'] ) );
		$comment['content']           = wpautop( $comment['content'] );

		return $comment;
	}

	/**
	 * Admit native array rows before invoking any author or formatting callback.
	 *
	 * Preserve raw scalar IDs and all additional columns. This is not a stored
	 * value conversion; nullable legacy author/parent values retain their fallback.
	 *
	 * @param mixed $comments Observed query result.
	 * @return bool
	 * @phpstan-assert-if-true list<array<string,mixed>> $comments
	 */
	private static function projectable_rows( mixed $comments ): bool {
		if ( ! is_array( $comments ) || ! array_is_list( $comments ) ) {
			return false;
		}
		foreach ( $comments as $comment ) {
			if ( ! is_array( $comment ) ) {
				return false;
			}
			foreach ( array_keys( $comment ) as $key ) {
				if ( ! is_string( $key ) ) {
					return false;
				}
			}
			foreach ( array( 'id', 'item_id', 'user_id', 'parent_id', 'date_created', 'content' ) as $key ) {
				if ( ! array_key_exists( $key, $comment ) ) {
					return false;
				}
			}
			foreach ( array( 'id', 'item_id' ) as $key ) {
				if ( ! is_int( $comment[ $key ] ) && ! is_string( $comment[ $key ] ) ) {
					return false;
				}
			}
			foreach ( array( 'user_id', 'parent_id' ) as $key ) {
				if ( null !== $comment[ $key ] && ! is_int( $comment[ $key ] ) && ! is_string( $comment[ $key ] ) ) {
					return false;
				}
			}
			if ( ! is_string( $comment['date_created'] ) || ! is_string( $comment['content'] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Preserve the established author, avatar, date, content and threading output.
	 *
	 * @param list<array<string,mixed>> $comments Admitted native rows.
	 * @return list<array<string,mixed>>
	 */
	private static function format_tree( array $comments ): array {
		// 1. Build the associative array and format fields for all comments
		$comments_by_id = array();
		foreach ( $comments as $comment ) {
			$comments_by_id[ $comment['id'] ] = self::format_row( $comment );
		}

		// 2. Safely Build the Tree
		foreach ( $comments_by_id as $id => &$c ) {
			if ( $c['parent_id'] && isset( $comments_by_id[ $c['parent_id'] ] ) ) {
				$comments_by_id[ $c['parent_id'] ]['children'][] = &$c;
			}
		}
		unset( $c ); // CRITICAL: Destroy dangling reference to prevent JSON infinite loops.

		// 3. Extract root comments
		$threaded_comments = array();
		foreach ( $comments_by_id as $id => $c ) {
			if ( empty( $c['parent_id'] ) ) {
				$threaded_comments[] = $c;
			}
		}

		return $threaded_comments;
	}

	/**
	 * Preserve the existing singular read error without exposing diagnostics.
	 *
	 * @return WP_Error
	 */
	private static function single_failure(): WP_Error {
		return new WP_Error( 'db_error', __( 'Could not load the comment.', 'free-library' ), array( 'status' => 500 ) );
	}

	/**
	 * Keep query diagnostics and private data out of the REST failure.
	 *
	 * @return WP_Error
	 */
	private static function failure(): WP_Error {
		return new WP_Error( 'db_error', __( 'Could not load the comments.', 'free-library' ), array( 'status' => 500 ) );
	}
}
