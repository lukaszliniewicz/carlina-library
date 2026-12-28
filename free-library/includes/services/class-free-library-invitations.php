<?php
/**
 * Invitations: let somebody make an account in the library with a link that
 * works once, within seven days.
 *
 * An invitation is stored as the hash of its token. It gives one of three roles
 * and never more, and it opens nothing once its maker is no longer an
 * administrator. Times in the table are UTC.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Account_Reach', false ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-account-reach.php';
}

/** Keeps the invitations and turns one into an account. */
final class Free_Library_Invitations {

	const OPTION = 'free_library_invitations_enabled';
	/** The request header a token arrives in, and the only place it is read from. */
	const HEADER = 'X-Free-Library-Invitation-Token';
	/** The roles an invitation can give. No filter adds to them. */
	const ROLES          = array( 'subscriber', 'contributor', 'editor' );
	const DAYS           = 7;
	const KEEP_DAYS      = 90;
	const NAME_LIMIT     = 100;
	const PER_PAGE       = 50;
	const PASSWORD_LEAST = 12;

	/** Whether this kind of site can have invitations at all, whatever its settings say. */
	public static function available(): bool {
		// Where BuddyPress or a host takes members in, the Library must not.
		return ! function_exists( 'bp_is_active' )
			&& ! function_exists( 'buddypress' )
			&& ! function_exists( 'iarf_user_is_approved' )
			&& ! is_multisite()
			&& 'iarf' !== Free_Library_Frontend_Assets::host_adapter();
	}

	/** Whether they are available and switched on. */
	public static function on(): bool {
		return self::available() && (bool) get_option( self::OPTION, false );
	}

	/**
	 * Whether an account may invite, list and end.
	 *
	 * @param int $user Account.
	 */
	public static function may_invite( int $user ): bool {
		return $user > 0 && user_can( $user, 'manage_options' ) && user_can( $user, 'create_users' );
	}

	/** What the owner called the library, or else the site. */
	public static function library_name(): string {
		$shown = Free_Library_Public_Presentation::public_projection();
		return null !== $shown ? $shown['catalogue_name'] : wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
	}

	/**
	 * The name of a role, as the screens say it.
	 *
	 * @param string $role One of ROLES.
	 */
	public static function role_label( string $role ): string {
		$labels = array(
			'subscriber'  => _x( 'Reader', 'role of an account', 'free-library' ),
			'contributor' => __( 'Contributor', 'free-library' ),
			'editor'      => __( 'Librarian', 'free-library' ),
		);
		return $labels[ $role ] ?? $role;
	}

	/**
	 * Whether a role can be given: one of the three, there on this site, and
	 * not one that somebody has let run the site.
	 *
	 * @param string $role Role.
	 */
	public static function may_give( string $role ): bool {
		$found = in_array( $role, self::ROLES, true ) ? get_role( $role ) : null;
		if ( null === $found ) {
			return false;
		}
		foreach ( array( 'manage_options', 'create_users', 'promote_users', 'edit_users', 'delete_users', 'install_plugins', 'activate_plugins', 'edit_plugins', 'install_themes', 'edit_themes' ) as $power ) {
			if ( $found->has_cap( $power ) ) {
				return false;
			}
		}
		return true;
	}

	/** Address of the page that invitations open, ending in a slash, or null without one. */
	public static function page_url(): ?string {
		$url = Free_Library_Router::invited_url();
		return null === $url ? null : trailingslashit( $url );
	}

	/**
	 * What an invitation would hold, or why it cannot be made. It writes nothing.
	 *
	 * @param int    $actor Maker.
	 * @param string $name  Who it is for.
	 * @param string $role  One of ROLES.
	 * @param string $email Where to send it; may be empty.
	 * @param mixed  $reach What the account should be limited to, or null for everything.
	 * @return array{name:string,email:string,page:string,reach:array{collections:list<int>,categories:list<int>}|null}|WP_Error
	 */
	public static function checked( int $actor, string $name, string $role, string $email, $reach = null ) {
		if ( ! self::may_invite( $actor ) ) {
			return self::error( 'forbidden' );
		}
		$name  = trim( (string) preg_replace( '/\s+/u', ' ', sanitize_text_field( $name ) ) );
		$email = trim( $email );
		if ( '' === $name || mb_strlen( $name ) > self::NAME_LIMIT ) {
			return self::error( 'name' );
		}
		if ( ! self::may_give( $role ) ) {
			return self::error( 'role' );
		}
		if ( 'editor' === $role && null !== $reach ) {
			return self::error( 'reach_role' );
		}
		$reach = Free_Library_Account_Reach::checked( $reach );
		if ( is_wp_error( $reach ) ) {
			return $reach;
		}
		if ( '' !== $email && ( strlen( $email ) > 100 || ! is_email( $email ) ) ) {
			return self::error( 'email' );
		}
		$page = self::page_url();
		if ( null === $page ) {
			return self::error( 'no_page' );
		}
		return array(
			'name'  => $name,
			'email' => $email,
			'page'  => $page,
			'reach' => $reach,
		);
	}

	/**
	 * Make an invitation, and mail it when an address is given. The token is
	 * answered here and never again.
	 *
	 * @param int    $actor Maker.
	 * @param string $name  Who it is for.
	 * @param string $role  One of ROLES.
	 * @param string $email Where to send it; may be empty.
	 * @param mixed  $reach What the account should be limited to, or null for everything.
	 * @return array{row:object,token:string,url:string}|WP_Error
	 */
	public static function create( int $actor, string $name, string $role, string $email, $reach = null ) {
		global $wpdb;
		$checked = self::checked( $actor, $name, $role, $email, $reach );
		if ( is_wp_error( $checked ) ) {
			return $checked;
		}
		self::purge();
		$token = 'fi_' . rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- A random token in the URL-safe alphabet.
		$row   = array(
			'token_hash' => hash( 'sha256', $token ),
			'name'       => $checked['name'],
			'email'      => $checked['email'],
			'role'       => $role,
			'reach'      => null === $checked['reach'] ? null : wp_json_encode( $checked['reach'] ),
			'created_by' => $actor,
			'created_at' => gmdate( 'Y-m-d H:i:s' ),
			'expires_at' => gmdate( 'Y-m-d H:i:s', time() + self::DAYS * DAY_IN_SECONDS ),
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One new row of the plugin's own table.
		if ( 1 !== $wpdb->insert( self::table(), $row ) ) {
			return self::error( 'unavailable' );
		}
		$id   = (int) $wpdb->insert_id;
		$url  = $checked['page'] . '#' . $token;
		$sent = 'none';
		if ( '' !== $checked['email'] ) {
			$sent = self::mail( $checked['email'], $checked['name'], $url, $row['expires_at'] ) ? 'sent' : 'failed';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- What came of the mail.
			$wpdb->update( self::table(), array( 'mail' => $sent ), array( 'id' => $id ) );
		}
		// Said from what is known here: the invitation stands, whatever a further read or write does.
		return array(
			'row'   => (object) ( $row + array(
				'id'       => $id,
				'used_at'  => null,
				'used_by'  => null,
				'ended_at' => null,
				'ended_by' => null,
				'mail'     => $sent,
			) ),
			'token' => $token,
			'url'   => $url,
		);
	}

	/**
	 * Every invitation, newest first.
	 *
	 * @param int $page     Page, from 1.
	 * @param int $per_page From 1 to 100.
	 * @return array{rows:list<object>,total:int,page:int,per_page:int,mail_works:bool|null}|WP_Error
	 */
	public static function all( int $page, int $per_page = self::PER_PAGE ) {
		global $wpdb;
		$page     = max( 1, $page );
		$per_page = max( 1, min( 100, $per_page ) );
		$table    = self::table();
		self::purge();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Administrators read the current state of a small table.
		$total = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
		$rows  = null === $total ? null : $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', $table, $per_page, ( $page - 1 ) * $per_page ) );
		// Each query forgets the error of the one before.
		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
			return self::error( 'unavailable' );
		}
		$mail = $wpdb->get_var( $wpdb->prepare( "SELECT mail FROM %i WHERE mail <> 'none' ORDER BY id DESC LIMIT 1", $table ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( ! empty( $wpdb->last_error ) ) {
			return self::error( 'unavailable' );
		}
		return array(
			'rows'       => array_values( $rows ),
			'total'      => (int) $total,
			'page'       => $page,
			'per_page'   => $per_page,
			'mail_works' => null === $mail ? null : 'sent' === $mail,
		);
	}

	/**
	 * End an invitation. Ending one that has ended is not an error.
	 *
	 * @param int $actor Administrator.
	 * @param int $id    Invitation.
	 * @return object|WP_Error Its row as it is now.
	 */
	public static function end( int $actor, int $id ) {
		global $wpdb;
		if ( ! self::may_invite( $actor ) ) {
			return self::error( 'forbidden' );
		}
		// An acceptance that runs now holds the row, so this waits and then sees it.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- It ends at once.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET ended_at = %s, ended_by = %d WHERE id = %d AND used_at IS NULL AND ended_at IS NULL', self::table(), gmdate( 'Y-m-d H:i:s' ), $actor, $id ) );
		$row = self::row( $id );
		if ( null === $row ) {
			return self::error( 'not_found' );
		}
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( null !== $row->used_at ) {
			return self::error( 'used' );
		}
		return null === $row->ended_at ? self::error( 'unavailable' ) : $row;
	}

	/**
	 * State of an invitation: `open`, `used`, `ended`, `over` or `resting`.
	 *
	 * @param object $row Row.
	 */
	public static function state( object $row ): string {
		if ( null !== $row->used_at ) {
			return 'used';
		}
		if ( null !== $row->ended_at ) {
			return 'ended';
		}
		if ( (string) $row->expires_at < gmdate( 'Y-m-d H:i:s' ) ) {
			return 'over';
		}
		return self::may_invite( (int) $row->created_by ) && self::may_give( (string) $row->role ) ? 'open' : 'resting';
	}

	/**
	 * The open invitation of a token. Every other token is answered alike.
	 *
	 * @param mixed $token Presented token.
	 * @param bool  $lock  Hold the row until the transaction ends.
	 * @return object|WP_Error
	 */
	public static function open_by_token( $token, bool $lock = false ) {
		global $wpdb;
		if ( ! self::on() || ! is_string( $token ) || 1 !== preg_match( '/^fi_[A-Za-z0-9_-]{43}$/D', $token ) ) {
			return self::error( 'closed' );
		}
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- One of two fixed statements; authority is never cached.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE token_hash = %s' . ( $lock ? ' FOR UPDATE' : '' ), self::table(), hash( 'sha256', $token ) ) );
		if ( ! empty( $wpdb->last_error ) ) {
			return self::error( 'unavailable' );
		}
		return is_object( $row ) && 'open' === self::state( $row ) ? $row : self::error( 'closed' );
	}

	/**
	 * Delete what was used or ended, or ran out, ninety days ago.
	 */
	public static function purge(): void {
		global $wpdb;
		$before = gmdate( 'Y-m-d H:i:s', time() - self::KEEP_DAYS * DAY_IN_SECONDS );
		$quiet  = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Removal of old rows.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE used_at < %s OR ended_at < %s OR ( used_at IS NULL AND ended_at IS NULL AND expires_at < %s )', self::table(), $before, $before, $before ) );
		$wpdb->suppress_errors( $quiet );
		$wpdb->last_error = '';
	}

	/**
	 * Delete what names an account that is gone: what it made and what made it.
	 *
	 * @param int $user Account.
	 */
	public static function delete_of_user( int $user ): void {
		global $wpdb;
		if ( $user > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Removal of one account's rows.
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_by = %d OR used_by = %d', self::table(), $user, $user ) );
		}
	}

	/** Name of the table. */
	public static function table(): string {
		return (string) Free_Library_Database::instance()->get_table_name( 'invitations' );
	}

	/**
	 * A choice kept with an invitation, as the routes present it. What cannot
	 * be read is a limit to nothing, never everything.
	 *
	 * @param mixed $stored Stored JSON, or null for everything.
	 * @return array{collections:list<int>,categories:list<int>}|null
	 */
	public static function stored_reach( $stored ): ?array {
		if ( null === $stored ) {
			return null;
		}
		$reach = Free_Library_Account_Reach::shaped( json_decode( (string) $stored, true ) );
		return $reach ?? array(
			'collections' => array(),
			'categories'  => array(),
		);
	}

	/**
	 * A reach as the routes present it, with names sorted by name.
	 *
	 * @param array{collections:list<int>,categories:list<int>}|null $reach   Choice, or null for everything.
	 * @param bool                                                   $written Whether something was just written. Then the answer comes
	 *                                                                        also when the names cannot be read, with numbers in their place.
	 * @return array{collections:list<array{id:int,name:string}>,categories:list<array{id:int,name:string}>}|null|WP_Error
	 */
	public static function present_reach( ?array $reach, bool $written = false ) {
		if ( null === $reach ) {
			return null;
		}
		$names = Free_Library_Account_Reach::names( $reach );
		if ( null === $names && $written ) {
			$numbered = static fn( array $numbers ): array => array_combine( $numbers, array_map( static fn( $number ) => '#' . $number, $numbers ) );
			$names    = array(
				'collections' => $numbered( $reach['collections'] ),
				'categories'  => $numbered( $reach['categories'] ),
			);
		}
		if ( null === $names ) {
			return new WP_Error( 'free_library_reach_unavailable', __( 'The collections and categories could not be read. Try again.', 'free-library' ), array( 'status' => 503 ) );
		}
		$shown = array();
		foreach ( array( 'collections', 'categories' ) as $kind ) {
			$items = array();
			foreach ( $names[ $kind ] as $id => $name ) {
				$items[] = array(
					'id'   => (int) $id,
					'name' => (string) $name,
				);
			}
			usort(
				$items,
				static function ( array $left, array $right ): int {
					$by_name = strcasecmp( $left['name'], $right['name'] );
					return 0 !== $by_name ? $by_name : $left['id'] <=> $right['id'];
				}
			);
			$shown[ $kind ] = $items;
		}
		return $shown;
	}

	/**
	 * A refusal in words.
	 *
	 * @param string $code Short name.
	 */
	public static function error( string $code ): WP_Error {
		$known = array(
			'forbidden'   => array( 403, __( 'Only administrators can invite people.', 'free-library' ) ),
			'invalid'     => array( 400, __( 'The request is incomplete or a value in it is not valid.', 'free-library' ) ),
			'name'        => array( 400, __( 'Say who the invitation is for, in up to 100 characters.', 'free-library' ) ),
			'role'        => array( 400, __( 'An invitation can make a Reader, a Contributor or a Librarian.', 'free-library' ) ),
			'reach_role'  => array( 400, __( 'Librarians always see everything.', 'free-library' ) ),
			'email'       => array( 400, __( 'This is not an email address.', 'free-library' ) ),
			'no_page'     => array( 409, __( 'Invitations need a published page for the catalogue and readable addresses (Settings > Permalinks).', 'free-library' ) ),
			'not_found'   => array( 404, __( 'There is no such invitation.', 'free-library' ) ),
			'used'        => array( 409, __( 'This invitation has been used. Its account is managed with the other accounts.', 'free-library' ) ),
			'closed'      => array( 410, __( 'This invitation does not work any more. Ask the person who sent it.', 'free-library' ) ),
			'logged_in'   => array( 409, __( 'You are logged in already. Log out to use an invitation.', 'free-library' ) ),
			'fields'      => array( 400, __( 'Some of what you entered cannot be used.', 'free-library' ) ),
			'off'         => array( 404, __( 'Invitations are switched off.', 'free-library' ) ),
			'unavailable' => array( 503, __( 'This could not be done just now. Try again in a moment.', 'free-library' ) ),
		);
		list( $status, $message ) = $known[ $code ] ?? $known['unavailable'];
		return new WP_Error( 'invitation_' . $code, $message, array( 'status' => $status ) );
	}

	/**
	 * Choose what an account sees.
	 *
	 * @param int   $actor Administrator who chooses.
	 * @param int   $user  Account.
	 * @param mixed $sent  Choice as it was sent, or null for everything.
	 * @return WP_User|WP_Error The account.
	 */
	public static function limit_account( int $actor, int $user, $sent ) {
		if ( ! self::may_invite( $actor ) || ! user_can( $actor, 'edit_users' ) || ! user_can( $actor, 'edit_user', $user ) ) {
			return self::error( 'forbidden' );
		}
		$account = get_userdata( $user );
		if ( ! is_object( $account ) ) {
			return new WP_Error( 'free_library_account_not_found', __( 'This account is no longer there.', 'free-library' ), array( 'status' => 404 ) );
		}
		if ( null !== $sent && ( user_can( $user, 'edit_others_posts' ) || user_can( $user, 'manage_options' ) ) ) {
			return new WP_Error( 'free_library_reach_role', __( 'Librarians and administrators always see everything.', 'free-library' ), array( 'status' => 409 ) );
		}
		$reach = Free_Library_Account_Reach::checked( $sent );
		if ( is_wp_error( $reach ) ) {
			return $reach;
		}
		if ( ! Free_Library_Account_Reach::set( $user, $reach ) ) {
			return new WP_Error( 'free_library_reach_unavailable', __( 'The collections and categories could not be read. Try again.', 'free-library' ), array( 'status' => 503 ) );
		}
		return $account;
	}

	/**
	 * One row by its number; null when there is none. It asks nobody who reads.
	 *
	 * @param int $id Invitation.
	 * @return object|WP_Error|null
	 */
	public static function row( int $id ) {
		global $wpdb;
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Current state of one row.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $id ) );
		if ( ! empty( $wpdb->last_error ) ) {
			return self::error( 'unavailable' );
		}
		return is_object( $row ) ? $row : null;
	}

	/**
	 * Send the invitation in the site's language.
	 *
	 * @param string $email   Address.
	 * @param string $name    Who it is for.
	 * @param string $url     The invitation.
	 * @param string $expires Its end, UTC.
	 */
	private static function mail( string $email, string $name, string $url, string $expires ): bool {
		$switched = switch_to_locale( get_locale() );
		$library  = self::library_name();
		/* translators: %s: name of the library. */
		$subject = sprintf( __( 'An invitation to %s', 'free-library' ), $library );
		$body    = implode(
			"\n\n",
			array(
				/* translators: %s: the name of the person invited. */
				sprintf( __( 'Hello %s,', 'free-library' ), $name ),
				/* translators: %s: name of the library. */
				sprintf( __( 'you are invited to %s. Open this address to make your account:', 'free-library' ), $library ),
				$url,
				/* translators: %s: a date. */
				sprintf( __( 'The link works once, until %s.', 'free-library' ), wp_date( (string) get_option( 'date_format' ), (int) strtotime( $expires . ' UTC' ) ) ),
			)
		);
		try {
			$sent = wp_mail( $email, $subject, $body . "\n" );
		} catch ( Throwable $error ) {
			$sent = false;
		}
		if ( $switched ) {
			restore_previous_locale();
		}
		return $sent;
	}
}
