<?php
/**
 * Plugin Name: Library site
 * Description: What a site that runs from the Carlina Library image needs beyond the plugin and the theme: its first owner, closed doors, and no calls to WordPress.org.
 *
 * @package Carlina_Library_Container
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const LIBRARY_SITE_OWNER_CODE = '/var/lib/library/owner-code';

/** Whether somebody has taken over the library with the code from the log. */
function library_site_has_owner(): bool {
	return (bool) get_option( 'library_site_has_owner' );
}

/**
 * Whether visitors who are not logged in may see the catalogue.
 *
 * Never before the setup is finished: until then the audience is WordPress's
 * and the plugin's default, which nobody chose.
 */
function library_site_is_public(): bool {
	return class_exists( 'Free_Library_Installation_Context' )
		&& ! Free_Library_Installation_Context::is_setup_offered()
		&& 'public' === get_option( 'free_library_catalogue_visibility', 'public' );
}

/** Answer the health check, and keep everybody out until there is an owner. */
function library_site_front_door(): void {
	if ( wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only says that the site runs.
	if ( isset( $_GET['library-health'] ) ) {
		// Twice a minute, also when nobody opens a page: then the key of an earlier day ends on time.
		$closed = library_site_set_doors();
		nocache_headers();
		status_header( $closed ? 200 : 503 );
		header( 'Content-Type: text/plain' );
		echo $closed ? 'ok' : 'The list for the uploads cannot be changed.';
		exit;
	}
	if ( ! library_site_has_owner() ) {
		library_site_owner_page();
		exit;
	}
}
add_action( 'init', 'library_site_front_door', 0 );

/** Show the form that makes the first owner, and take what it sends. */
function library_site_owner_page(): void {
	// phpcs:disable WordPress.Security.NonceVerification -- The code from the log is stronger than a nonce, and nobody is logged in.
	$text   = static fn( string $name ): string => isset( $_REQUEST[ $name ] ) && is_string( $_REQUEST[ $name ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ $name ] ) ) : '';
	$code   = $text( 'owner' );
	$known  = is_readable( LIBRARY_SITE_OWNER_CODE ) ? trim( (string) file_get_contents( LIBRARY_SITE_OWNER_CODE ) ) : '';
	$valid  = '' !== $known && hash_equals( $known, $code );
	$errors = array();
	if ( $valid && 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		$password = isset( $_POST['password'] ) && is_string( $_POST['password'] ) ? wp_unslash( $_POST['password'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- A password is kept as it was typed.
		$result   = library_site_make_owner( sanitize_user( $text( 'login' ), true ), sanitize_email( $text( 'email' ) ), $password );
		if ( ! is_wp_error( $result ) ) {
			wp_set_auth_cookie( $result, true );
			wp_safe_redirect( home_url( '/?free_library_manage=1&tab=settings&section=setup' ) );
			return;
		}
		$errors = $result->get_error_messages();
	}
	// phpcs:enable WordPress.Security.NonceVerification
	nocache_headers();
	status_header( $valid ? 200 : 503 );
	header( 'Content-Type: text/html; charset=utf-8' );
	header( 'Referrer-Policy: no-referrer' );
	$styles = array( includes_url( 'css/buttons.min.css' ), admin_url( 'css/forms.min.css' ), admin_url( 'css/login.min.css' ), get_theme_file_uri( 'assets/login.css' ) );
	?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Library</title>
	<?php foreach ( $styles as $style ) : ?>
<link rel="stylesheet" href="<?php echo esc_url( $style ); ?>"><?php // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- A page before there is a site. ?>
	<?php endforeach; ?>
</head>
<body class="login wp-core-ui">
<div id="login">
	<?php if ( ! $valid ) : ?>
	<h1><a href="<?php echo esc_url( home_url( '/' ) ); ?>">This library has no owner yet</a></h1>
	<div class="message">
		<p>To become its owner, open the address that the log shows. This command shows the log:</p>
		<p><code>docker compose logs library</code></p>
	</div>
	<?php else : ?>
	<h1><a href="<?php echo esc_url( home_url( '/' ) ); ?>">Become the owner of this library</a></h1>
		<?php foreach ( $errors as $message ) : ?>
	<div class="notice notice-error" role="alert"><p><?php echo esc_html( $message ); ?></p></div>
	<?php endforeach; ?>
	<form method="post" action="<?php echo esc_url( home_url( '/' ) ); ?>">
		<input type="hidden" name="owner" value="<?php echo esc_attr( $code ); ?>">
		<p><label for="login_name">User name</label>
		<input class="input" id="login_name" name="login" type="text" autocomplete="username" autocapitalize="off" required value="<?php echo esc_attr( $text( 'login' ) ); ?>"></p>
		<p><label for="email">E-mail address</label>
		<input class="input" id="email" name="email" type="email" autocomplete="email" required value="<?php echo esc_attr( $text( 'email' ) ); ?>"></p>
		<p><label for="password">Password, at least 12 characters</label>
		<input class="input" id="password" name="password" type="password" autocomplete="new-password" minlength="12" required></p>
		<p class="submit"><button class="button button-primary button-large">Continue to the setup</button></p>
	</form>
	<?php endif; ?>
</div>
</body>
</html>
	<?php
}

/**
 * Make the owner and remove the account that WordPress's installation wanted.
 *
 * @param string $login    User name.
 * @param string $email    E-mail address.
 * @param string $password Password as it was typed.
 * @return int|WP_Error User id of the owner.
 */
function library_site_make_owner( string $login, string $email, string $password ) {
	if ( '' === $login || 'library-setup' === $login ) {
		return new WP_Error( 'login', 'Choose a user name of plain letters and digits.' );
	}
	if ( ! is_email( $email ) ) {
		return new WP_Error( 'email', 'This is not an e-mail address.' );
	}
	if ( mb_strlen( $password ) < 12 ) {
		return new WP_Error( 'password', 'The password is too short.' );
	}
	// Of two requests at once, only one inserts the row. add_option() would let both pass.
	// The transaction keeps a request that breaks off from leaving a library that has an owner nobody can log in as.
	global $wpdb;
	$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WordPress has no function for it.
	$claimed = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES ('library_site_has_owner', %s, 'on')", (string) time() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- See above; the cache is emptied below.
	wp_cache_delete( 'alloptions', 'options' );
	wp_cache_delete( 'notoptions', 'options' );
	if ( 1 !== $claimed ) {
		$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- As above.
		return new WP_Error( 'owner', 'This library has an owner already.' );
	}
	$owner = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_email'   => $email,
			// WordPress's login compares what was typed with its quotes slashed, and never tells.
			'user_pass'    => wp_slash( $password ),
			'display_name' => $login,
			'role'         => 'administrator',
		)
	);
	if ( is_wp_error( $owner ) ) {
		$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- As above.
		wp_cache_delete( 'alloptions', 'options' );
		return $owner;
	}
	$setup = get_user_by( 'login', 'library-setup' );
	if ( $setup instanceof WP_User ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $setup->ID, $owner );
	}
	update_option( 'admin_email', $email );
	$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- As above.
	wp_delete_file( LIBRARY_SITE_OWNER_CODE );
	return $owner;
}

/*
 * Closed doors. A library that is not public shows visitors the login page and
 * nothing else. Reading apps bring a password of their own and are answered
 * before this (`parse_request`).
 */
add_action(
	'template_redirect',
	static function (): void {
		if ( is_user_logged_in() || is_robots() || is_favicon() ) {
			return;
		}
		if ( ! library_site_is_public() ) {
			nocache_headers();
			auth_redirect();
		}
		if ( is_author() ) {
			// WordPress would answer /?author=1 with the person's user name.
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}
	},
	-10
);

/*
 * Covers and other uploads. The web server gives them out by itself, without asking WordPress, so it can only
 * compare: somebody who is logged in carries the key of the day in a cookie, and the file `doors` lists the keys
 * that open. The key of the day before still does, for pages that stay open over midnight. For a public library
 * the file says `public` instead. A visitor with a link gets addresses of the Library's own, which ask who may see
 * a picture.
 */
const LIBRARY_SITE_DOORS = '/var/lib/library/doors';
// The start script names it after the address, and Apache looks for the same name.
define( 'LIBRARY_SITE_KEY_COOKIE', (string) getenv( 'LIBRARY_PICTURES' ) );

/**
 * The key that opens the uploads on a day.
 *
 * @param int $day Days since 1970.
 */
function library_site_day_key( int $day ): string {
	return hash_hmac( 'sha256', "uploads of day {$day}", wp_salt( 'logged_in' ) );
}

/** Whether this person's browser has, or gets, the key of the day. A program with a password of its own does not. */
function library_site_has_day_key(): bool {
	return (bool) wp_validate_auth_cookie( '', 'logged_in' );
}

/** What the web server's list has to say today. */
function library_site_doors(): string {
	$today = intdiv( time(), DAY_IN_SECONDS );
	return library_site_is_public() ? "public open\n" : library_site_day_key( $today - 1 ) . " open\n" . library_site_day_key( $today ) . " open\n";
}

/** Whether the web server's list says this. */
function library_site_doors_are( string $doors ): bool {
	clearstatcache( true, LIBRARY_SITE_DOORS );
	return is_readable( LIBRARY_SITE_DOORS ) && file_get_contents( LIBRARY_SITE_DOORS ) === $doors;
}

/**
 * Bring the web server's list up to date. When that fails, the uploads are closed.
 *
 * @return bool False when an old list could not be taken away either.
 */
function library_site_set_doors(): bool {
	if ( library_site_doors_are( library_site_doors() ) ) {
		return true;
	}
	// One at a time, and by what the database says now: a request that began before the library was closed must not open it again.
	$turn = @fopen( LIBRARY_SITE_DOORS . '.turn', 'c' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- What follows closes the uploads.
	if ( $turn && flock( $turn, LOCK_EX ) ) {
		wp_cache_flush();
		$doors = library_site_doors();
		$new   = LIBRARY_SITE_DOORS . '.new';
		if ( library_site_doors_are( $doors ) || ( strlen( $doors ) === @file_put_contents( $new, $doors ) && @rename( $new, LIBRARY_SITE_DOORS ) ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- As above.
			fclose( $turn );
			return true;
		}
	}
	// Without the right list, none: in a folder that takes no changes the file itself may still do.
	$closed = @unlink( LIBRARY_SITE_DOORS ) || 0 === @file_put_contents( LIBRARY_SITE_DOORS, '' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- The answer counts.
	error_log( $closed ? 'The list for the uploads could not be written, so covers cannot be seen.' : 'The list for the uploads can be neither written nor removed. Until /var/lib/library takes changes, uploads may be open that should be closed.' );
	return $closed;
}

/**
 * Give the browser of this person a key, or take it away.
 *
 * @param string $key Empty to take it away.
 */
function library_site_send_day_key( string $key ): void {
	if ( '' === LIBRARY_SITE_KEY_COOKIE ) {
		return; // A command, not a browser.
	}
	setcookie(
		LIBRARY_SITE_KEY_COOKIE,
		$key,
		array(
			'expires'  => '' === $key ? 1 : 0,
			'path'     => '/',
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		)
	);
}

add_action(
	'init',
	static function (): void {
		if ( wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}
		library_site_set_doors();
		if ( ! library_site_is_public() && library_site_has_day_key() ) {
			$key = library_site_day_key( intdiv( time(), DAY_IN_SECONDS ) );
			if ( ( $_COOKIE[ LIBRARY_SITE_KEY_COOKIE ] ?? '' ) !== $key ) {
				library_site_send_day_key( $key );
			}
		}
	},
	1
);
add_action( 'update_option_free_library_catalogue_visibility', 'library_site_set_doors', 10, 0 );
add_action( 'clear_auth_cookie', static fn() => library_site_send_day_key( '' ) );
add_filter( 'free_library_uploads_closed', static fn(): bool => ! library_site_is_public() && ! library_site_has_day_key() );

// The login page of a closed library does not say whose it is, and has no way to a library that would only lead back.
add_action(
	'login_init',
	static function (): void {
		if ( ! is_user_logged_in() && ! library_site_is_public() ) {
			add_filter( 'pre_option_blogname', static fn(): string => 'Library' );
			add_filter( 'login_site_html_link', '__return_empty_string' );
		}
	}
);
// WordPress asks its own servers for the names of languages, which this site does not, so the choice would show bare codes.
add_filter( 'login_display_language_dropdown', '__return_false' );

/*
 * The login page does not tell which accounts exist.
 */
add_filter(
	'wp_login_errors',
	static function ( WP_Error $errors ): WP_Error {
		$telling = array( 'invalid_username', 'invalid_email', 'incorrect_password' );
		if ( array_intersect( $telling, $errors->get_error_codes() ) ) {
			array_map( array( $errors, 'remove' ), $telling );
			$errors->add( 'library_site_login', __( '<strong>Error:</strong> Invalid username, email address or incorrect password.' ) ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- WordPress's own sentence, translated.
		}
		return $errors;
	}
);
/*
 * Mail goes to the server of the settings, always encrypted. Without one nothing
 * is sent, and there is no forgotten password to ask for: `library password
 * <name>` sets a new one.
 */

/** Where the host's password file is mounted. It is read when mail is sent and kept nowhere else. */
const LIBRARY_SITE_MAIL_PASSWORD = '/run/library-mail-password';

/**
 * The mail server of the settings.
 *
 * @return array{string,int}|null Host and port.
 */
function library_site_mail_server(): ?array {
	$server = getenv( 'LIBRARY_MAIL_SERVER' );
	return is_string( $server ) && 1 === preg_match( '/^(.+):([0-9]{1,5})$/D', trim( $server ), $parts ) ? array( $parts[1], (int) $parts[2] ) : null;
}

/** The password of the mail account, without the line end an editor leaves. */
function library_site_mail_password(): string {
	return is_readable( LIBRARY_SITE_MAIL_PASSWORD ) ? rtrim( (string) file_get_contents( LIBRARY_SITE_MAIL_PASSWORD ), "\r\n" ) : '';
}

/**
 * Send through the server of the settings: port 465 is encrypted from the
 * start, any other has to offer STARTTLS.
 *
 * @param PHPMailer\PHPMailer\PHPMailer $mail The message about to be sent.
 */
function library_site_mail_transport( $mail ): void {
	$server = library_site_mail_server();
	if ( null === $server ) {
		return;
	}
	$mail->isSMTP();
	list( $mail->Host, $mail->Port ) = $server;
	$mail->SMTPSecure                = 465 === $server[1] ? 'ssl' : 'tls';
	$mail->Username                  = (string) getenv( 'LIBRARY_MAIL_USER' );
	$mail->SMTPAuth                  = '' !== $mail->Username;
	$mail->Password                  = $mail->SMTPAuth ? library_site_mail_password() : '';
	$mail->Timeout                   = 20;
	// A mail server at home may have a certificate of the owner's own authority.
	$authorities = '/var/lib/library/authorities.crt';
	if ( is_file( $authorities ) ) {
		$mail->SMTPOptions = array( 'ssl' => array( 'cafile' => $authorities ) );
	}
}

/**
 * Send a message to try the settings, and print what the server answered.
 *
 * @param string $to Address.
 * @return int 0 when the server took it.
 */
function library_site_mail_test( string $to ): int {
	if ( null === library_site_mail_server() ) {
		echo "No mail server is set. Set LIBRARY_MAIL_SERVER in .env, as host:port.\n";
		return 1;
	}
	$user     = (string) getenv( 'LIBRARY_MAIL_USER' );
	$password = library_site_mail_password();
	if ( '' !== $user && '' === $password ) {
		echo "There is no password. LIBRARY_MAIL_PASSWORD_FILE has to name a file that the user number 33 can read.\n";
		return 1;
	}
	$secrets = '' === $password ? array() : array( $password, base64_encode( $password ), base64_encode( "\0{$user}\0{$password}" ) );
	$said    = static function ( string $text ) use ( $secrets ): void {
		echo str_replace( $secrets, '(hidden)', trim( $text ) ), "\n";
	};
	add_action(
		'phpmailer_init',
		static function ( $mail ) use ( $said ): void {
			$mail->SMTPDebug   = 2;
			$mail->Debugoutput = static function ( string $line ) use ( $said ): void {
				// Only the server's side: what is sent to it holds the password.
				if ( str_starts_with( $line, 'SERVER -> CLIENT:' ) || str_starts_with( $line, 'SMTP ERROR:' ) ) {
					$said( $line );
				}
			};
		},
		20
	);
	add_action(
		'wp_mail_failed',
		static function ( WP_Error $error ) use ( $said ): void {
			$said( $error->get_error_message() );
		}
	);
	$sent = wp_mail( $to, 'A test from your library', "If you can read this, your library can send mail.\n" );
	echo $sent ? "The server took the message.\n" : "The message was not sent.\n";
	return $sent ? 0 : 1;
}

if ( null === library_site_mail_server() ) {
	add_filter( 'pre_wp_mail', '__return_false' );
	add_filter( 'lost_password_html_link', '__return_empty_string' );
	foreach ( array( 'lostpassword', 'retrievepassword' ) as $library_site_form ) {
		add_action(
			"login_form_{$library_site_form}",
			static function (): void {
				wp_safe_redirect( wp_login_url() );
				exit;
			}
		);
	}
	unset( $library_site_form );
} else {
	add_action( 'phpmailer_init', 'library_site_mail_transport' );
	add_filter(
		'wp_mail_from',
		static function ( string $from ): string {
			foreach ( array( 'LIBRARY_MAIL_FROM', 'LIBRARY_MAIL_USER' ) as $name ) {
				$address = (string) getenv( $name );
				if ( is_email( $address ) ) {
					return $address;
				}
			}
			return $from;
		}
	);
	add_filter( 'wp_mail_from_name', static fn(): string => class_exists( 'Free_Library_Invitations' ) ? Free_Library_Invitations::library_name() : 'Library' );
	// The form for a forgotten password has one answer, whoever is asked for and whatever became of the mail.
	foreach ( array( 'lostpassword', 'retrievepassword' ) as $library_site_form ) {
		add_action(
			"login_form_{$library_site_form}",
			static function (): void {
				$asked = 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && is_string( $_POST['user_login'] ?? null ) ? trim( $_POST['user_login'] ) : '';
				if ( '' === $asked ) {
					return;
				}
				$sent = retrieve_password();
				if ( is_wp_error( $sent ) && 'retrieve_password_email_failure' === $sent->get_error_code() ) {
					error_log( 'A mail for a forgotten password could not be sent. "library mail <address>" shows why.' );
				}
				wp_safe_redirect( add_query_arg( 'checkemail', 'confirm', wp_login_url() ) );
				exit;
			}
		);
	}
	unset( $library_site_form );
}

/**
 * Leave WordPress's own REST addresses to people who are logged in.
 *
 * The Library's addresses decide for themselves, by its audience and by keys. In a closed library only those answer a
 * visitor that a link, an invitation or an address with a key of its own leads to. The others would refuse every
 * book, but tell the names of collections and categories.
 *
 * @param mixed $result Result of the authentication so far.
 * @return mixed
 */
function library_site_guard_rest( $result ) {
	// For a visitor WordPress has answered `true` here: nothing was wrong with the login, since there was none.
	if ( is_wp_error( $result ) || is_user_logged_in() ) {
		return $result;
	}
	$route = isset( $GLOBALS['wp']->query_vars['rest_route'] ) ? (string) $GLOBALS['wp']->query_vars['rest_route'] : '';
	$open  = library_site_is_public() ? '#^/free-library/#' : '#^/free-library/v1/(?:shared|invitation|items|media|reader|downloads|uploads/sent-files)(?:/|$)#';
	return 1 === preg_match( $open, $route ) ? $result : new WP_Error( 'rest_not_logged_in', 'Please log in.', array( 'status' => 401 ) );
}
add_filter( 'rest_authentication_errors', 'library_site_guard_rest', 1000 );

add_filter( 'xmlrpc_enabled', '__return_false' );
add_filter( 'wp_sitemaps_add_provider', static fn( $provider, $name ) => 'users' === $name ? false : $provider, 10, 2 );
remove_action( 'wp_head', 'rsd_link' );
remove_action( 'wp_head', 'wp_generator' );

/*
 * Nothing leaves this machine that the owner did not connect. Updates come as a
 * new image, so WordPress has nothing to ask WordPress.org.
 */
add_filter(
	'pre_http_request',
	static function ( $response, $arguments, $url ) {
		$host = strtolower( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) );
		return 'wordpress.org' === $host || str_ends_with( $host, '.wordpress.org' )
			? new WP_Error( 'library_site_offline', 'This site does not call WordPress.org.' )
			: $response;
	},
	10,
	3
);
// WordPress trusts its own list of certificate authorities. The start script makes one with the owner's authority in it.
add_filter(
	'http_request_args',
	static function ( array $arguments ): array {
		$list = '/var/lib/library/authorities.crt';
		if ( is_file( $list ) && ABSPATH . WPINC . '/certificates/ca-bundle.crt' === ( $arguments['sslcertificates'] ?? '' ) ) {
			$arguments['sslcertificates'] = $list;
		}
		return $arguments;
	}
);
add_filter( 'free_library_update_check', '__return_false' );
foreach ( array( 'update_core', 'update_plugins', 'update_themes' ) as $library_site_transient ) {
	add_filter(
		"pre_site_transient_{$library_site_transient}",
		static fn(): object => (object) array(
			'last_checked'    => time(),
			'version_checked' => get_bloginfo( 'version' ),
			'updates'         => array(),
			'response'        => array(),
			'no_update'       => array(),
			'translations'    => array(),
			'checked'         => array(),
		)
	);
}
unset( $library_site_transient );
remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
remove_action( 'wp_print_styles', 'print_emoji_styles' );
remove_action( 'admin_print_styles', 'print_emoji_styles' );
add_filter( 'emoji_svg_url', '__return_false' );
add_action(
	'wp_dashboard_setup',
	static function (): void {
		remove_meta_box( 'dashboard_primary', 'dashboard', 'side' );
	}
);
