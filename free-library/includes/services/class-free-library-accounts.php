<?php
/**
 * Accounts that an administrator looks after in the Library (ADR-0225).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Invitations', false ) ) {
	require_once __DIR__ . '/class-free-library-invitations.php';
}
if ( ! class_exists( 'Free_Library_Invitation_Acceptance', false ) ) {
	require_once __DIR__ . '/class-free-library-invitation-acceptance.php';
}
if ( ! class_exists( 'Free_Library_Account_Reach', false ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-account-reach.php';
}
if ( ! class_exists( 'Free_Library_Source_Owners', false ) ) {
	require_once __DIR__ . '/class-free-library-source-owners.php';
}

/** Makes accounts, changes what they may do, gives them a new password and closes them. */
final class Free_Library_Accounts {

	/** Set while an account has a password that somebody else chose. */
	const CHOOSE_META = '_free_library_choose_password';

	/** Whether accounts are looked after here: `on` or `off`, and until somebody chooses, the kind of library decides. */
	public static function are_looked_after(): bool {
		if ( ! Free_Library_Invitations::available() ) {
			return false;
		}
		$chosen = get_option( 'free_library_accounts_here', '' );
		return in_array( $chosen, array( 'on', 'off' ), true ) ? 'on' === $chosen : Free_Library_Installation_Context::is_for_own_use();
	}

	/** The rules hold wherever such accounts can be, also when the switch goes off later. */
	public static function register_hooks(): void {
		add_filter( 'authenticate', array( self::class, 'let_choose_first' ), 90 );
		add_action( 'validate_password_reset', array( self::class, 'check_chosen' ), 10, 2 );
		add_action( 'after_password_reset', array( self::class, 'has_chosen' ) );
		add_filter( 'login_message', array( self::class, 'say_why' ) );
	}

	/**
	 * Whether the request comes from a browser in which somebody logged in. Agents and other programs, which have
	 * passwords of their own, do not come near passwords and accounts.
	 *
	 * @param int|null $whose The account that has to be logged in, or null for any.
	 */
	public static function is_login_session( ?int $whose = null ): bool {
		$user = get_current_user_id();
		// The cookie itself is checked: whatever else may have said who this is could also have sent one.
		return $user > 0 && ( null === $whose || $whose === $user ) && wp_validate_auth_cookie( '', 'logged_in' ) === $user && null === rest_get_authenticated_app_password();
	}

	/**
	 * The account, when this administrator may look after it: one of the three roles or none, and nothing more.
	 *
	 * @param int $actor Administrator.
	 * @param int $user  Account.
	 * @return WP_User|WP_Error
	 */
	public static function looked_after( int $actor, int $user ) {
		if ( ! self::are_looked_after() || ! Free_Library_Invitations::may_invite( $actor ) || ! user_can( $actor, 'edit_user', $user ) ) {
			return self::error( 'forbidden' );
		}
		$account = get_userdata( $user );
		if ( ! $account instanceof WP_User ) {
			return self::error( 'not_found' );
		}
		return $actor === $user || ! self::is_ordinary( $account ) ? self::error( 'not_ordinary' ) : $account;
	}

	/**
	 * The account, when this administrator may change it now: one that is looked after, from a browser in which the
	 * administrator logged in.
	 *
	 * @param int $actor Administrator.
	 * @param int $user  Account.
	 * @return WP_User|WP_Error
	 */
	private static function changed_by( int $actor, int $user ) {
		return self::is_login_session( $actor ) ? self::looked_after( $actor, $user ) : self::error( 'session' );
	}

	/**
	 * Whether an account has one of the three roles, or none, and no right beside it.
	 *
	 * @param WP_User $account Account.
	 */
	public static function is_ordinary( WP_User $account ): bool {
		$has = array_keys( array_filter( $account->caps ) );
		return array() === $has || ( 1 === count( $has ) && Free_Library_Invitations::may_give( (string) $has[0] ) );
	}

	/**
	 * Make an account. Until its password is known to somebody nobody can use it, and it gets its role last, so that
	 * what is left of an interrupted request can do nothing.
	 *
	 * @param int                                                                                                      $actor   Administrator.
	 * @param array{login:string,display_name:string,email:string,password:string,role:string,reach:mixed,choose:bool} $account What was entered.
	 * @return WP_User|WP_Error
	 */
	public static function create( int $actor, array $account ) {
		if ( ! self::are_looked_after() || ! Free_Library_Invitations::may_invite( $actor ) ) {
			return self::error( 'forbidden' );
		}
		if ( ! self::is_login_session( $actor ) ) {
			return self::error( 'session' );
		}
		if ( ! Free_Library_Invitations::may_give( $account['role'] ) ) {
			return self::error( 'role' );
		}
		if ( 'editor' === $account['role'] && null !== $account['reach'] ) {
			return Free_Library_Invitations::error( 'reach_role' );
		}
		$reach = Free_Library_Account_Reach::checked( $account['reach'] );
		if ( is_wp_error( $reach ) ) {
			return $reach;
		}
		// One account after the other, so that two requests at once cannot both find the same name free.
		if ( ! Free_Library_Invitation_Acceptance::take_turn() ) {
			return self::error( 'unavailable' );
		}
		try {
			return self::make( $actor, $account, $reach );
		} finally {
			Free_Library_Invitation_Acceptance::end_turn();
		}
	}

	/**
	 * Write an account whose role and reach are in order.
	 *
	 * @param int                                                                                          $actor   Administrator.
	 * @param array{login:string,display_name:string,email:string,password:string,role:string,choose:bool} $account What was entered.
	 * @param array<string,mixed>|null                                                                     $reach   What it is limited to, or null.
	 * @return WP_User|WP_Error
	 */
	private static function make( int $actor, array $account, ?array $reach ) {
		$name  = self::name( $account['display_name'] );
		$email = trim( $account['email'] );
		$wrong = Free_Library_Invitation_Acceptance::wrong_fields( $account['login'], $email, $account['password'], $name, false );
		if ( $wrong ) {
			return Free_Library_Invitation_Acceptance::refused_fields( $wrong );
		}
		// WordPress says who it is before other plugins hear of it, and one of those may break off.
		$id   = 0;
		$note = static function ( $user, $given ) use ( &$id, $account ): void {
			// Another plugin may add an account of its own on the way, or write the name of this one differently.
			$id = is_array( $given ) && ( $given['user_login'] ?? null ) === $account['login'] ? (int) $user : $id;
		};
		add_action( 'user_register', $note, 0, 2 );
		try {
			$made = wp_insert_user(
				wp_slash(
					array(
						'user_login'   => $account['login'],
						'user_email'   => $email,
						'user_pass'    => $account['password'],
						'display_name' => '' === $name ? $account['login'] : $name,
						'role'         => '',
					)
				)
			);
			if ( is_wp_error( $made ) ) {
				return Free_Library_Invitation_Acceptance::refusal_of( $made );
			}
			$id   = (int) $made;
			$user = get_userdata( $id );
			if ( $user instanceof WP_User
				&& ( null === $reach || Free_Library_Account_Reach::set( $user->ID, $reach ) )
				&& ( ! $account['choose'] || false !== update_user_meta( $user->ID, self::CHOOSE_META, time() ) ) ) {
				$user->set_role( $account['role'] );
				if ( Free_Library_Invitation_Acceptance::has_only( $user->ID, $account['role'] ) ) {
					return $user;
				}
			}
		} catch ( Throwable $error ) {
			unset( $error );
		} finally {
			remove_action( 'user_register', $note, 0 );
		}
		if ( $id > 0 ) {
			self::delete( $id, $actor );
		}
		return self::error( 'unavailable' );
	}

	/**
	 * Give an account another role. What it is limited to stays, and counts again when it is no Librarian any more.
	 *
	 * @param int    $actor Administrator.
	 * @param int    $user  Account.
	 * @param string $role  One of the three.
	 * @return WP_User|WP_Error
	 */
	public static function set_role( int $actor, int $user, string $role ) {
		$account = self::changed_by( $actor, $user );
		if ( is_wp_error( $account ) ) {
			return $account;
		}
		if ( ! Free_Library_Invitations::may_give( $role ) || ! user_can( $actor, 'promote_user', $user ) ) {
			return self::error( 'role' );
		}
		$account->set_role( $role );
		return Free_Library_Invitation_Acceptance::has_only( $user, $role ) ? $account : self::error( 'unavailable' );
	}

	/**
	 * Give an account a new password. Whoever is logged in with the old one is not any more.
	 *
	 * @param int    $actor      Administrator.
	 * @param int    $user       Account.
	 * @param string $password   As it was typed.
	 * @param bool   $choose     Whether the person has to choose one of their own before anything else.
	 * @param bool   $disconnect Whether reading apps and assistants lose their access too.
	 * @return WP_User|WP_Error
	 */
	public static function set_password( int $actor, int $user, string $password, bool $choose, bool $disconnect ) {
		$account = self::changed_by( $actor, $user );
		if ( is_wp_error( $account ) ) {
			return $account;
		}
		$wrong = Free_Library_Invitation_Acceptance::wrong_password( $password );
		if ( null !== $wrong ) {
			return Free_Library_Invitation_Acceptance::refused_fields( array( 'password' => $wrong ) );
		}
		// The mark first: a password that somebody else knows never opens the account without it.
		if ( $choose ) {
			update_user_meta( $user, self::CHOOSE_META, time() );
			if ( ! get_user_meta( $user, self::CHOOSE_META, true ) ) {
				return self::error( 'unavailable' );
			}
		} else {
			delete_user_meta( $user, self::CHOOSE_META );
		}
		// The forms of WordPress hand over what was typed with slashes, and compare it so.
		wp_set_password( wp_slash( $password ), $user );
		WP_Session_Tokens::get_instance( $user )->destroy_all();
		if ( $disconnect && ! self::disconnect_all( $user ) ) {
			return self::error( 'still_connected' );
		}
		$account = get_userdata( $user );
		return $account instanceof WP_User ? $account : self::error( 'not_found' );
	}

	/**
	 * Close an account. Its works and collections go to whoever closes it; what it read, noted and connected goes with it.
	 *
	 * @param int $actor Administrator.
	 * @param int $user  Account.
	 * @return array{works:int,collections:int}|WP_Error How many were handed over.
	 */
	public static function close( int $actor, int $user ) {
		$account = self::changed_by( $actor, $user );
		if ( is_wp_error( $account ) ) {
			return $account;
		}
		if ( ! user_can( $actor, 'delete_user', $user ) ) {
			return self::error( 'forbidden' );
		}
		// The picture first: once the account is gone, nothing says where its file lies.
		if ( ! Free_Library_Account_Photo::remove( $user ) ) {
			return self::error( 'unavailable' );
		}
		$handed = self::hand_over( $user, $actor );
		if ( null === $handed || ! self::delete( $user, $actor ) ) {
			return self::error( 'unavailable' );
		}
		return $handed;
	}

	/**
	 * A password that somebody else chose opens one thing: the page on which its owner chooses another.
	 *
	 * @param mixed $user What came of the login so far.
	 * @return mixed
	 */
	public static function let_choose_first( $user ) {
		if ( ! $user instanceof WP_User || ! get_user_meta( $user->ID, self::CHOOSE_META, true ) ) {
			return $user;
		}
		if ( 'wp-login.php' === ( $GLOBALS['pagenow'] ?? '' ) && ! headers_sent() ) {
			// Also on a site where nobody may ask for a new password.
			add_filter( 'allow_password_reset', '__return_true', 9999 );
			$key = get_password_reset_key( $user );
			remove_filter( 'allow_password_reset', '__return_true', 9999 );
			if ( ! is_wp_error( $key ) ) {
				nocache_headers();
				wp_safe_redirect(
					add_query_arg(
						array(
							'action' => 'rp',
							'key'    => $key,
							'login'  => rawurlencode( $user->user_login ),
						),
						site_url( 'wp-login.php', 'login' )
					)
				);
				exit;
			}
		}
		return new WP_Error( 'free_library_choose_password', __( 'Log in on the page of the library first, and choose a password of your own.', 'free-library' ) );
	}

	/**
	 * Hold a chosen password to the Library's rules where it follows one that somebody else knows.
	 *
	 * @param mixed $errors Errors so far.
	 * @param mixed $user   Account, or an error when the link does not work.
	 */
	public static function check_chosen( $errors, $user ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- WordPress has checked the key of the form; a password stays as it was typed.
		$typed = $_POST['pass1'] ?? null;
		if ( ! $errors instanceof WP_Error || ! $user instanceof WP_User || ! is_string( $typed ) || '' === $typed || ! get_user_meta( $user->ID, self::CHOOSE_META, true ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- As above.
		$wrong = Free_Library_Invitation_Acceptance::wrong_password( wp_unslash( $_POST['pass1'] ) );
		if ( null !== $wrong ) {
			$errors->add( 'free_library_password', esc_html( $wrong ) );
		} elseif ( wp_check_password( $typed, $user->user_pass, $user->ID ) ) {
			$errors->add( 'free_library_password', esc_html__( 'Choose another password than the one you were given.', 'free-library' ) );
		}
	}

	/**
	 * The person has a password of their own.
	 *
	 * @param mixed $user Account.
	 */
	public static function has_chosen( $user ): void {
		if ( $user instanceof WP_User ) {
			delete_user_meta( $user->ID, self::CHOOSE_META );
		}
	}

	/**
	 * Say why the page for a new password comes at the first login.
	 *
	 * @param mixed $message Message above the form.
	 * @return mixed
	 */
	public static function say_why( $message ) {
		$cookie = wp_unslash( $_COOKIE[ 'wp-resetpass-' . COOKIEHASH ] ?? null ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only compared, as WordPress does on this page.
		$action = $_REQUEST['action'] ?? null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Compared with two fixed words.
		if ( ! is_string( $cookie ) || ! in_array( $action, array( 'rp', 'resetpass' ), true ) ) {
			return $message;
		}
		$user = get_user_by( 'login', explode( ':', $cookie, 2 )[0] );
		if ( ! $user instanceof WP_User || ! get_user_meta( $user->ID, self::CHOOSE_META, true ) ) {
			return $message;
		}
		return '<p class="message">' . esc_html__( 'Somebody else chose the password you came in with. Choose one that only you know, then log in with it.', 'free-library' ) . '</p>';
	}

	/**
	 * What an account can be called: one line without tags.
	 *
	 * @param string $name As it was typed.
	 */
	public static function name( string $name ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', sanitize_text_field( $name ) ) );
	}

	/**
	 * Withdraw every password that programs of this account have.
	 *
	 * @param int $user Account.
	 */
	public static function disconnect_all( int $user ): bool {
		if ( is_wp_error( WP_Application_Passwords::delete_all_application_passwords( $user ) ) ) {
			return false;
		}
		$apps = Free_Library_App_Connection_Store::for_user( $user );
		if ( is_wp_error( $apps ) ) {
			return false;
		}
		foreach ( $apps as $app ) {
			// Not there any more is as good as withdrawn.
			if ( is_wp_error( Free_Library_App_Connection_Store::revoke( $user, (int) $app['id'] ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Take private works off private shelves that are lent when their owners change, so that nobody is lent a work
	 * that its owner did not lend.
	 *
	 * @param list<int> $owners     Accounts between which shelves or works move.
	 * @param int|null  $connection Number of the connection to the database in which it must happen, or null for any.
	 */
	public static function separate_lent_shelves( array $owners, ?int $connection = null ): bool {
		global $wpdb;
		$owners = array_values( array_unique( array_map( 'intval', $owners ) ) );
		if ( count( $owners ) < 2 ) {
			return true;
		}
		$database = Free_Library_Database::instance();
		$places   = implode( ', ', array_fill( 0, count( $owners ), '%d' ) );
		$wpdb->last_error = '';
		// A private shelf that is lent opens the private works on it that belong to its owner. Works that come from
		// another of these accounts come off it first, or they would open to people to whom nobody lent them.
		$sql = "DELETE lies FROM %i lies INNER JOIN %i shelf ON shelf.id = lies.collection_id INNER JOIN %i work ON work.id = lies.item_id\n"
			. "WHERE shelf.visibility = 'private' AND work.visibility = 'private' AND shelf.author_id <> work.author_id\n"
			. 'AND shelf.author_id IN (' . $places . ') AND work.author_id IN (' . $places . ")\n"
			. "AND ( COALESCE( shelf.sharing_token, '' ) <> '' OR EXISTS ( SELECT 1 FROM %i lent WHERE lent.entity_type = 'collection' AND lent.entity_id = shelf.id )\n"
			. "OR EXISTS ( SELECT 1 FROM %i link WHERE link.object_type = 'collection' AND link.object_id = shelf.id AND link.ended_at IS NULL ) )"
			. ( null === $connection ? '' : "\nAND CONNECTION_ID() = %d" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One write to the plugin's own tables.
		$apart = $wpdb->query(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed statement, with one placeholder for each owner in both lists.
				$sql,
				array_merge(
					array(
						$database->get_table_name( 'collection_relationships' ),
						$database->get_table_name( 'collections' ),
						$database->get_table_name( 'items' ),
					),
					$owners,
					$owners,
					array( $database->get_table_name( 'shared_access' ), $database->get_table_name( 'share_links' ) ),
					null === $connection ? array() : array( $connection )
				)
			)
		);
		return false !== $apart && empty( $wpdb->last_error );
	}

	/**
	 * Give what an account owns to another, all of it or nothing. Null when the database refused.
	 *
	 * @param int $from Account that closes.
	 * @param int $to   Its heir.
	 * @return array{works:int,collections:int}|null
	 */
	private static function hand_over( int $from, int $to ): ?array {
		global $wpdb;
		$handed = null;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A transaction of this request.
		// WordPress connects again by itself when the connection is lost, and what was not committed is gone. The steps below name this one.
		$connection = (int) $wpdb->get_var( 'SELECT CONNECTION_ID()' );
		if ( $connection < 1 || false === $wpdb->query( 'START TRANSACTION' ) ) {
			return null;
		}
		try {
			// Whoever shares a shelf locks it too, so nothing is lent between the steps below.
			$wpdb->last_error = '';
			$wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE author_id IN ( %d, %d ) ORDER BY id FOR UPDATE', Free_Library_Database::instance()->get_table_name( 'collections' ), $from, $to ) );
			$handed = empty( $wpdb->last_error ) ? self::move_to_heir( $from, $to, $connection ) : null;
			if ( null !== $handed && false === $wpdb->query( 'COMMIT' ) ) {
				$handed = null;
			}
		} finally {
			if ( null === $handed ) {
				$wpdb->query( 'ROLLBACK' );
			}
		}
		// The account goes after this, so it counts what the tables say, and not what the commit answered.
		foreach ( array( 'items', 'collections' ) as $table ) {
			if ( '0' !== $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE author_id = %d', Free_Library_Database::instance()->get_table_name( $table ), $from ) ) ) {
				$handed = null;
			}
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( null === $handed ) {
			return null;
		}
		if ( function_exists( 'free_library_bump_public_cache_version' ) ) {
			free_library_bump_public_cache_version();
		}
		// Sources are named in an option. When that cannot be written the account stays, and closing it again goes on from here.
		return Free_Library_Source_Owners::hand_over( $from, $to ) ? $handed : null;
	}

	/**
	 * The steps of handing over, within the transaction above.
	 *
	 * @param int $from       Account that closes.
	 * @param int $to         Its heir.
	 * @param int $connection Number of the connection in which the transaction began.
	 * @return array{works:int,collections:int}|null
	 */
	private static function move_to_heir( int $from, int $to, int $connection ): ?array {
		global $wpdb;
		$database = Free_Library_Database::instance();
		// Addresses with a secret in them, from before there were links that can be ended one by one, end with the account that gave them.
		foreach ( array(
			'items'       => 'UPDATE %i SET sharing_token = NULL, content_revision = content_revision + 1 WHERE author_id = %d AND sharing_token IS NOT NULL AND CONNECTION_ID() = %d',
			'collections' => 'UPDATE %i SET sharing_token = NULL WHERE author_id = %d AND sharing_token IS NOT NULL AND CONNECTION_ID() = %d',
		) as $table => $sql ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- One of the two fixed statements above.
			if ( false === $wpdb->query( $wpdb->prepare( $sql, $database->get_table_name( $table ), $from, $connection ) ) ) {
				return null;
			}
		}
		if ( ! self::separate_lent_shelves( array( $from, $to ), $connection ) ) {
			return null;
		}
		$handed = array();
		foreach ( array(
			'works'       => 'items',
			'collections' => 'collections',
		) as $what => $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One write to the plugin's own table.
			$changed = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET author_id = %d WHERE author_id = %d AND CONNECTION_ID() = %d', $database->get_table_name( $table ), $to, $from, $connection ) );
			if ( false === $changed ) {
				return null;
			}
			$handed[ $what ] = (int) $changed;
		}
		return $handed;
	}

	/**
	 * Delete an account with WordPress, whose hooks clear up behind it.
	 *
	 * @param int $user Account.
	 * @param int $heir Who gets what WordPress itself keeps of it.
	 */
	private static function delete( int $user, int $heir ): bool {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		return (bool) wp_delete_user( $user, $heir );
	}

	/**
	 * A refusal in words.
	 *
	 * @param string $code Short name.
	 */
	public static function error( string $code ): WP_Error {
		$known = array(
			'forbidden'       => array( 403, __( 'Only administrators can look after accounts.', 'free-library' ) ),
			'session'         => array( 403, __( 'Accounts and passwords are changed in a browser in which you are logged in.', 'free-library' ) ),
			'off'             => array( 404, __( 'Accounts are not looked after in this library.', 'free-library' ) ),
			'invalid'         => array( 400, __( 'The request is incomplete or a value in it is not valid.', 'free-library' ) ),
			'role'            => array( 400, __( 'An account can be a Reader, a Contributor or a Librarian.', 'free-library' ) ),
			'not_found'       => array( 404, __( 'This account is no longer there.', 'free-library' ) ),
			'not_ordinary'    => array( 409, __( 'You change your own account under "My account", and those of administrators in WordPress.', 'free-library' ) ),
			'still_connected' => array( 503, __( 'The password is new, but not all reading apps and assistants could be disconnected. Try again.', 'free-library' ) ),
			'unavailable'     => array( 503, __( 'This could not be done just now. Try again in a moment.', 'free-library' ) ),
		);
		list( $status, $message ) = $known[ $code ] ?? $known['unavailable'];
		return new WP_Error( 'account_' . $code, $message, array( 'status' => $status ) );
	}
}
