<?php
/**
 * What people change in their own account, without WordPress (ADR-0225).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Accounts', false ) ) {
	require_once __DIR__ . '/class-free-library-accounts.php';
}
if ( ! class_exists( 'Free_Library_Account_Photo', false ) ) {
	require_once __DIR__ . '/class-free-library-account-photo.php';
}

/** Reads and changes the account of the person who asks. */
final class Free_Library_Own_Account {

	/** Wrong tries within the time below, after which it takes a pause. */
	const TRIES   = 10;
	const PAUSE   = 15 * MINUTE_IN_SECONDS;
	const COUNTER = 'free_library_own_password_';

	/**
	 * The account as its page shows it.
	 *
	 * @param int  $user    Account.
	 * @param bool $written Whether something was changed just now. That is done then, whatever cannot be read after it.
	 * @return array<string,mixed>|WP_Error With null for the connections when only they could not be read after a change.
	 */
	public static function read( int $user, bool $written = false ) {
		$account = get_userdata( $user );
		if ( ! $account instanceof WP_User ) {
			return Free_Library_Accounts::error( 'not_found' );
		}
		$connections = self::connections( $user );
		if ( is_wp_error( $connections ) ) {
			if ( ! $written ) {
				return $connections;
			}
			$connections = null;
		}
		return array(
			'login'       => $account->user_login,
			'name'        => $account->display_name,
			'email'       => $account->user_email,
			'photo'       => Free_Library_Account_Photo::url( $user ),
			'elsewhere'   => max( 0, count( WP_Session_Tokens::get_instance( $user )->get_all() ) - 1 ),
			'connections' => $connections,
		);
	}

	/**
	 * Change the name, the address or the password. The last two need the present password: a tablet that somebody left
	 * open must not be enough to take an account over.
	 *
	 * @param int                                                                          $user   Account.
	 * @param array{display_name?:string,email?:string,new_password?:string,password?:string} $wanted What to change.
	 * @return true|WP_Error
	 */
	public static function change( int $user, array $wanted ) {
		if ( ! Free_Library_Accounts::is_login_session( $user ) ) {
			return Free_Library_Accounts::error( 'session' );
		}
		// One after the other: many tries at once would all find that few were wrong so far.
		$turn = 'account' . $user;
		if ( ! Free_Library_Invitation_Acceptance::take_turn( $turn ) ) {
			return Free_Library_Accounts::error( 'unavailable' );
		}
		try {
			return self::change_in_turn( $user, $wanted );
		} finally {
			Free_Library_Invitation_Acceptance::end_turn( $turn );
		}
	}

	/**
	 * The change itself, while no other request changes this account.
	 *
	 * @param int                                                                          $user   Account.
	 * @param array{display_name?:string,email?:string,new_password?:string,password?:string} $wanted What to change.
	 * @return true|WP_Error
	 */
	private static function change_in_turn( int $user, array $wanted ) {
		$account = get_userdata( $user );
		if ( ! $account instanceof WP_User ) {
			return Free_Library_Accounts::error( 'not_found' );
		}
		$new   = array();
		$wrong = array();
		$moves = isset( $wanted['email'] ) && trim( $wanted['email'] ) !== $account->user_email;
		// This comes first: whether an address belongs to somebody here is not told for the asking.
		if ( $moves || isset( $wanted['new_password'] ) ) {
			$known = self::is_present_password( $account, $wanted['password'] ?? '' );
			if ( true !== $known ) {
				return $known;
			}
		}
		if ( isset( $wanted['display_name'] ) ) {
			$new['display_name'] = Free_Library_Accounts::name( $wanted['display_name'] );
			if ( '' === $new['display_name'] || mb_strlen( $new['display_name'] ) > Free_Library_Invitations::NAME_LIMIT ) {
				$wrong['display_name'] = __( 'Use between 1 and 100 characters.', 'free-library' );
			}
		}
		if ( $moves ) {
			$new['user_email'] = trim( $wanted['email'] );
			$refused           = Free_Library_Invitation_Acceptance::wrong_email( $new['user_email'], $user );
			if ( null !== $refused ) {
				$wrong['email'] = $refused;
				self::count_try( $user );
			}
		}
		if ( isset( $wanted['new_password'] ) ) {
			$new['user_pass'] = $wanted['new_password'];
			$refused          = Free_Library_Invitation_Acceptance::wrong_password( $new['user_pass'] );
			if ( null !== $refused ) {
				$wrong['new_password'] = $refused;
			}
		}
		if ( $wrong ) {
			return Free_Library_Invitation_Acceptance::refused_fields( $wrong );
		}
		return array() === $new ? true : self::write( $user, $new );
	}

	/**
	 * End every login but this one.
	 *
	 * @param int $user Account.
	 * @return true|WP_Error
	 */
	public static function log_out_elsewhere( int $user ) {
		if ( ! Free_Library_Accounts::is_login_session( $user ) ) {
			return Free_Library_Accounts::error( 'session' );
		}
		WP_Session_Tokens::get_instance( $user )->destroy_others( wp_get_session_token() );
		// WordPress does not say whether it could write that.
		wp_cache_delete( $user, 'user_meta' );
		return count( WP_Session_Tokens::get_instance( $user )->get_all() ) > 1 ? Free_Library_Accounts::error( 'unavailable' ) : true;
	}

	/**
	 * Withdraw the password that a reading app or an assistant has.
	 *
	 * @param int    $user Account.
	 * @param string $kind `app` for a reading app, `password` for an application password of WordPress.
	 * @param string $id   Its number or name.
	 * @return true|WP_Error
	 */
	public static function disconnect( int $user, string $kind, string $id ) {
		if ( ! Free_Library_Accounts::is_login_session( $user ) ) {
			return Free_Library_Accounts::error( 'session' );
		}
		$done = 'app' === $kind
			? Free_Library_App_Connection_Store::revoke( $user, (int) $id )
			: WP_Application_Passwords::delete_application_password( $user, $id );
		// Whatever is not there any more is disconnected.
		return is_wp_error( $done ) && 'application_password_not_found' !== $done->get_error_code() ? Free_Library_Accounts::error( 'unavailable' ) : true;
	}

	/**
	 * The programs that have a password of their own, and so go on when that of the account changes.
	 *
	 * @param int $user Account.
	 * @return list<array{kind:string,id:string,name:string,created:string|null,last_used:string|null}>|WP_Error
	 */
	private static function connections( int $user ) {
		$apps = Free_Library_App_Connection_Store::for_user( $user );
		if ( is_wp_error( $apps ) ) {
			return $apps;
		}
		$connections = array();
		foreach ( $apps as $app ) {
			$connections[] = array(
				'kind'      => 'app',
				'id'        => (string) $app['id'],
				'name'      => (string) $app['name'],
				'created'   => self::time( strtotime( $app['created_at'] . ' UTC' ) ),
				'last_used' => self::time( empty( $app['last_used_at'] ) ? 0 : strtotime( $app['last_used_at'] . ' UTC' ) ),
			);
		}
		foreach ( WP_Application_Passwords::get_user_application_passwords( $user ) as $password ) {
			$connections[] = array(
				'kind'      => 'password',
				'id'        => (string) $password['uuid'],
				'name'      => (string) $password['name'],
				'created'   => self::time( $password['created'] ),
				'last_used' => self::time( $password['last_used'] ?? 0 ),
			);
		}
		return $connections;
	}

	/**
	 * A time as the routes answer it, or null.
	 *
	 * @param mixed $time Seconds.
	 */
	private static function time( $time ): ?string {
		return is_numeric( $time ) && $time > 0 ? gmdate( 'Y-m-d\TH:i:s\Z', (int) $time ) : null;
	}

	/**
	 * Whether somebody knows the present password. After many wrong ones nobody is asked for a while.
	 *
	 * @param WP_User $account Account.
	 * @param string  $typed   Password as it was typed.
	 * @return true|WP_Error
	 */
	private static function is_present_password( WP_User $account, string $typed ) {
		if ( (int) get_transient( self::COUNTER . $account->ID ) >= self::TRIES ) {
			return new WP_Error( 'account_tries', __( 'That was wrong ten times. Try again in a quarter of an hour.', 'free-library' ), array( 'status' => 429 ) );
		}
		// The login form of WordPress compares what was typed with slashes, and so was it stored.
		if ( '' !== $typed && wp_check_password( wp_slash( trim( $typed ) ), $account->user_pass, $account->ID ) ) {
			return true;
		}
		self::count_try( $account->ID );
		return Free_Library_Invitation_Acceptance::refused_fields( array( 'password' => __( 'This is not your present password.', 'free-library' ) ) );
	}

	/**
	 * Count a wrong password, or an address that is refused.
	 *
	 * @param int $user Account.
	 */
	private static function count_try( int $user ): void {
		set_transient( self::COUNTER . $user, (int) get_transient( self::COUNTER . $user ) + 1, self::PAUSE );
	}

	/**
	 * Write the changes. A new password ends all logins, and WordPress begins a new one here.
	 *
	 * @param int                  $user Account.
	 * @param array<string,string> $changes Fields of WordPress.
	 * @return true|WP_Error
	 */
	private static function write( int $user, array $changes ) {
		$here = '';
		$note = static function ( $cookie, $expire, $expiration, $whose, $scheme, $token ) use ( &$here, $user ): void {
			unset( $cookie, $expire, $expiration, $scheme );
			$here = (int) $whose === $user ? (string) $token : $here;
		};
		add_action( 'set_logged_in_cookie', $note, 10, 6 );
		$written = wp_update_user( wp_slash( array( 'ID' => $user ) + $changes ) );
		remove_action( 'set_logged_in_cookie', $note, 10 );
		if ( is_wp_error( $written ) ) {
			return Free_Library_Invitation_Acceptance::refusal_of( $written );
		}
		if ( isset( $changes['user_pass'] ) && '' !== $here ) {
			WP_Session_Tokens::get_instance( $user )->destroy_others( $here );
		}
		return true;
	}
}
