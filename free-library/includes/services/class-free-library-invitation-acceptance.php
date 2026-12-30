<?php
/**
 * Turn an open invitation into one account, all of it or nothing.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-free-library-invitations.php';

/** One acceptance. */
final class Free_Library_Invitation_Acceptance {
	/** Tries with a name or an address that is taken, before an invitation ends. */
	const TRIES = 20;

	/** Seconds that one acceptance waits for another. */
	private const PATIENCE = 10;

	/**
	 * Make the account and mark the invitation used, in one transaction with a
	 * lock on the invitation, so that of two requests at once one makes it.
	 *
	 * @param mixed  $token    Presented token.
	 * @param string $login    User name.
	 * @param string $email    Email address.
	 * @param string $password As it was typed.
	 * @param string $display  Name to show; the user name when empty.
	 * @return int|WP_Error The account.
	 */
	public static function accept( $token, string $login, string $email, string $password, string $display ) {
		global $wpdb;
		$invitation = Free_Library_Invitations::open_by_token( $token );
		if ( is_wp_error( $invitation ) ) {
			return $invitation;
		}
		$wrong = self::wrong_fields( $login, $email, $password, $display );
		if ( $wrong ) {
			$told = username_exists( $login ) || email_exists( $email );
			return $told && self::is_guessing( (int) $invitation->id ) ? Free_Library_Invitations::error( 'closed' ) : self::refused_fields( $wrong );
		}

		$quiet = $wpdb->suppress_errors( true );
		$locked = self::take_turn();
		// The newest account so far. Without it nothing could tell the new one from others, so nothing begins.
		$last = $locked ? $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(ID) FROM %i', $wpdb->users ) ) : null; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read under the lock.
		if ( null === $last ) {
			if ( $locked ) {
				self::end_turn();
			}
			$wpdb->suppress_errors( $quiet );
			return Free_Library_Invitations::error( 'unavailable' );
		}
		$user = 0;
		$done = Free_Library_Invitations::error( 'unavailable' );
		// A hook may fail before WordPress answers with the account. Only one newer than all before it can be the one, whatever other accounts a hook touches.
		$note = static function ( $made ) use ( &$user, $last ): void {
			$user = 0 === $user && (int) $made > (int) $last ? (int) $made : $user;
		};
		add_action( 'add_user_role', $note, 0 );
		add_action( 'set_user_role', $note, 0 );
		add_action( 'user_register', $note, 0 );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A transaction of this request.
		try {
			if ( false !== $wpdb->query( 'START TRANSACTION' ) ) {
				$invitation = Free_Library_Invitations::open_by_token( $token, true );
				// The savepoint is gone when something else ended the transaction: a deadlock, a hook, a lost connection.
				if ( is_wp_error( $invitation ) ) {
					$done = $invitation;
				} elseif ( false !== $wpdb->query( 'SAVEPOINT free_library_invitation' ) ) {
					$made = wp_insert_user(
						wp_slash(
							array(
								'user_login'   => $login,
								'user_email'   => $email,
								'user_pass'    => $password,
								'display_name' => '' === $display ? $login : $display,
								'role'         => (string) $invitation->role,
							)
						)
					);
					if ( is_wp_error( $made ) ) {
						$done = self::refusal_of( $made );
					} else {
						$user = (int) $made;
						if ( self::has_only( $user, (string) $invitation->role )
							&& self::apply_reach( $user, $invitation )
							&& 1 === $wpdb->query( $wpdb->prepare( 'UPDATE %i SET used_at = %s, used_by = %d WHERE id = %d AND used_at IS NULL AND ended_at IS NULL', Free_Library_Invitations::table(), gmdate( 'Y-m-d H:i:s' ), $user, (int) $invitation->id ) )
							&& false !== $wpdb->query( 'RELEASE SAVEPOINT free_library_invitation' )
							&& false !== $wpdb->query( 'COMMIT' ) ) {
							$done = $user;
						}
					}
				}
			}
		} catch ( Throwable $error ) {
			$done = Free_Library_Invitations::error( 'unavailable' );
		}
		remove_action( 'add_user_role', $note, 0 );
		remove_action( 'set_user_role', $note, 0 );
		remove_action( 'user_register', $note, 0 );
		if ( is_wp_error( $done ) ) {
			$wpdb->query( 'ROLLBACK' );
			if ( $user > 0 ) {
				self::take_back( $user, (int) $invitation->id );
			}
		}
		self::end_turn();
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->suppress_errors( $quiet );
		return $done;
	}

	/**
	 * Wait until no other request makes an account. WordPress looks for a taken name before it writes, and nothing in
	 * its tables forbids a second one, so one comes after the other.
	 *
	 * @param string $what What is done in turns, in a few letters.
	 * @return bool Whether it is this request's turn.
	 */
	public static function take_turn( string $what = 'accept' ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock of this connection.
		return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::turn( $what ), self::PATIENCE ) );
	}

	/**
	 * Let the next request go on.
	 *
	 * @param string $what As it was given to take_turn().
	 */
	public static function end_turn( string $what = 'accept' ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock of this connection.
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::turn( $what ) ) );
	}

	/**
	 * Name of the lock, which other sites on the same database server do not share.
	 *
	 * @param string $what What is done in turns.
	 */
	private static function turn( string $what ): string {
		global $wpdb;
		return 'free_library_' . $what . '_' . substr( hash( 'sha256', ( defined( 'DB_NAME' ) ? (string) DB_NAME : '' ) . '|' . $wpdb->prefix ), 0, 32 );
	}

	/**
	 * Count a try that told of an account. Whoever goes on trying names and
	 * addresses wants to know who is here, so the invitation ends.
	 *
	 * @param int $invitation Invitation.
	 */
	private static function is_guessing( int $invitation ): bool {
		global $wpdb;
		$table = Free_Library_Invitations::table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The database gives each try its number, so that many at once count as many.
		if ( ! $wpdb->query( $wpdb->prepare( 'UPDATE %i SET tries = LAST_INSERT_ID(tries + 1) WHERE id = %d AND used_at IS NULL AND ended_at IS NULL', $table, $invitation ) ) ) {
			return true;
		}
		if ( (int) $wpdb->get_var( 'SELECT LAST_INSERT_ID()' ) < self::TRIES ) {
			return false;
		}
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET ended_at = %s WHERE id = %d AND used_at IS NULL AND ended_at IS NULL', $table, gmdate( 'Y-m-d H:i:s' ), $invitation ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return true;
	}

	/**
	 * Leave nothing of an account that was not to be: a rollback does not reach
	 * a cache, nor what was written after the transaction had been ended.
	 *
	 * @param int $user       Account.
	 * @param int $invitation Invitation.
	 */
	private static function take_back( int $user, int $invitation ): void {
		global $wpdb;
		clean_user_cache( $user );
		wp_cache_delete( $user, 'user_meta' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Removal of what this request wrote.
		// The mark first: deleting an account deletes the invitations that name it.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET used_at = NULL, used_by = NULL WHERE id = %d AND used_by = %d', Free_Library_Invitations::table(), $invitation, $user ) );
		if ( $wpdb->get_var( $wpdb->prepare( 'SELECT ID FROM %i WHERE ID = %d', $wpdb->users, $user ) ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
			wp_delete_user( $user );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Limit the new account to what its invitation says, or refuse it when that
	 * cannot be read, also where the column is not there yet. An account never
	 * sees more than its invitation says.
	 *
	 * @param int    $user       New account.
	 * @param object $invitation Invitation.
	 */
	private static function apply_reach( int $user, object $invitation ): bool {
		if ( ! property_exists( $invitation, 'reach' ) ) {
			return false;
		}
		$stored = $invitation->reach;
		if ( null === $stored ) {
			return true;
		}
		if ( 'editor' === (string) ( $invitation->role ?? '' ) ) {
			return false;
		}
		$reach = Free_Library_Account_Reach::shaped( json_decode( (string) $stored, true ) );
		return null !== $reach && Free_Library_Account_Reach::set( $user, $reach );
	}

	/**
	 * Whether the database holds this account with this role and no other,
	 * whatever a hook did while it was made.
	 *
	 * @param int    $user Account.
	 * @param string $role Role.
	 */
	public static function has_only( int $user, string $role ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- What the transaction wrote, not what a cache says.
		$stored = $wpdb->get_var( $wpdb->prepare( 'SELECT m.meta_value FROM %i u JOIN %i m ON m.user_id = u.ID WHERE u.ID = %d AND m.meta_key = %s', $wpdb->users, $wpdb->usermeta, $user, $wpdb->get_blog_prefix() . 'capabilities' ) );
		$roles  = is_string( $stored ) ? maybe_unserialize( $stored ) : null;
		return is_array( $roles ) && array( $role ) === array_keys( array_filter( $roles ) );
	}

	/**
	 * Every rule that the entries break.
	 *
	 * @param string $login    User name.
	 * @param string $email    Email address.
	 * @param string $password Password.
	 * @param string $display  Name to show.
	 * @param bool   $mailed   Whether an email address is needed.
	 * @return array<string,string> Message by field.
	 */
	public static function wrong_fields( string $login, string $email, string $password, string $display, bool $mailed = true ): array {
		$wrong = array();
		if ( 1 !== preg_match( '/^[A-Za-z0-9._-]{1,60}$/D', $login ) ) {
			$wrong['login'] = __( 'Use up to 60 plain letters, digits, hyphens, underscores or full stops.', 'free-library' );
		} elseif ( username_exists( $login ) ) {
			$wrong['login'] = __( 'This user name is taken.', 'free-library' );
		}
		$refused = '' === $email && ! $mailed ? null : self::wrong_email( $email );
		if ( null !== $refused ) {
			$wrong['email'] = $refused;
		}
		$refused = self::wrong_password( $password );
		if ( null !== $refused ) {
			$wrong['password'] = $refused;
		}
		if ( mb_strlen( $display ) > Free_Library_Invitations::NAME_LIMIT ) {
			$wrong['display_name'] = __( 'Use up to 100 characters.', 'free-library' );
		}
		return $wrong;
	}

	/**
	 * What is wrong with an email address, or null.
	 *
	 * @param string $email Address.
	 * @param int    $owner Account that may have it already.
	 */
	public static function wrong_email( string $email, int $owner = 0 ): ?string {
		if ( strlen( $email ) > 100 || ! is_email( $email ) ) {
			return __( 'This is not an email address.', 'free-library' );
		}
		return in_array( (int) email_exists( $email ), array( 0, $owner ), true ) ? null : __( 'There is an account with this address already.', 'free-library' );
	}

	/**
	 * What is wrong with a new password, or null.
	 *
	 * @param string $password As it was typed.
	 */
	public static function wrong_password( string $password ): ?string {
		// WordPress ignores spaces at both ends of a password, so they do not count.
		if ( mb_strlen( trim( $password ) ) < Free_Library_Invitations::PASSWORD_LEAST ) {
			return __( 'Use at least 12 characters.', 'free-library' );
		}
		return strlen( $password ) > 4000 ? __( 'This password is too long.', 'free-library' ) : null;
	}

	/**
	 * The refusal that names every field.
	 *
	 * @param array<string,string> $fields Message by field.
	 */
	public static function refused_fields( array $fields ): WP_Error {
		return new WP_Error(
			'invitation_fields',
			Free_Library_Invitations::error( 'fields' )->get_error_message(),
			array(
				'status' => 400,
				'fields' => $fields,
			)
		);
	}

	/**
	 * What WordPress refused, said for the field.
	 *
	 * @param WP_Error $refused From wp_insert_user().
	 */
	public static function refusal_of( WP_Error $refused ): WP_Error {
		$fields = array(
			'existing_user_login' => array( 'login', __( 'This user name is taken.', 'free-library' ) ),
			'invalid_username'    => array( 'login', __( 'This user name cannot be used.', 'free-library' ) ),
			'existing_user_email' => array( 'email', __( 'There is an account with this address already.', 'free-library' ) ),
		);
		$known  = $fields[ (string) $refused->get_error_code() ] ?? null;
		return null === $known ? Free_Library_Invitations::error( 'unavailable' ) : self::refused_fields( array( $known[0] => $known[1] ) );
	}
}
