<?php
/**
 * Accounts that are looked after in the Library, on a real WordPress and MariaDB. Run by
 * run-invitations-rehearsal.sh, after the rehearsal that installs the site.
 *
 * An administrator and somebody they add each have a browser: everything goes over HTTP, with the
 * login form, the cookies and the nonce that a page would have.
 *
 * @package FreeLibrary
 */

$_SERVER['HTTP_HOST']       = 'wordpress';
$_SERVER['REQUEST_URI']     = '/';
$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
require '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
require_once ABSPATH . 'wp-admin/includes/file.php';

/** Stop with one message when a condition does not hold. */
function account_assert( $condition, string $message, $said = null ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}" . ( null === $said ? '' : ': ' . wp_json_encode( $said ) ) . "\n" );
		exit( 1 );
	}
}

/** A browser that keeps its cookies. */
final class Account_Browser {
	private CurlHandle $handle;

	public function __construct() {
		$this->handle = curl_init();
		curl_setopt_array( $this->handle, array( CURLOPT_COOKIEFILE => '', CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 60 ) );
	}

	/** Open a page, or send a form to it; answers the address where that ended and what was shown. */
	public function page( string $path, ?array $form = null ): array {
		curl_setopt( $this->handle, CURLOPT_HTTPHEADER, array() );
		curl_setopt( $this->handle, CURLOPT_CUSTOMREQUEST, null );
		curl_setopt( $this->handle, null === $form ? CURLOPT_HTTPGET : CURLOPT_POST, true );
		if ( null !== $form ) {
			curl_setopt( $this->handle, CURLOPT_POSTFIELDS, http_build_query( $form ) );
		}
		curl_setopt( $this->handle, CURLOPT_URL, str_starts_with( $path, 'http' ) ? $path : 'http://wordpress/' . $path );
		$shown = (string) curl_exec( $this->handle );
		return array( (string) curl_getinfo( $this->handle, CURLINFO_EFFECTIVE_URL ), $shown );
	}

	/** Log in with the form. Answers where that leads. */
	public function log_in( string $login, string $password ): array {
		$this->page( 'wp-login.php' );
		return $this->page( 'wp-login.php', array( 'log' => $login, 'pwd' => $password, 'wp-submit' => 'Log In', 'testcookie' => '1', 'redirect_to' => 'http://wordpress/' ) );
	}

	/** Whether this browser is logged in. */
	public function is_in(): bool {
		return is_array( $this->rest( 'GET', '/account' )[1] ) && '' !== $this->nonce();
	}

	/** The nonce that the pages of WordPress would carry now; empty for a stranger. */
	private function nonce(): string {
		$nonce = $this->page( 'wp-admin/admin-ajax.php?action=rest-nonce' )[1];
		return 1 === preg_match( '/^[0-9a-f]{10}$/', $nonce ) ? $nonce : '';
	}

	/** Ask a route. Answers the status and the data. */
	public function rest( string $method, string $route, $body = null, array $headers = array() ): array {
		if ( array() === $headers ) {
			$headers = array( 'X-WP-Nonce: ' . $this->nonce() );
		}
		if ( is_array( $body ) && ! isset( $body['photo'] ) ) {
			$body      = wp_json_encode( (object) $body );
			$headers[] = 'Content-Type: application/json';
		}
		curl_setopt( $this->handle, CURLOPT_HTTPGET, true );
		curl_setopt_array( $this->handle, array( CURLOPT_URL => 'http://wordpress/?rest_route=/free-library/v1' . $route, CURLOPT_HTTPHEADER => $headers ) );
		if ( null !== $body ) {
			curl_setopt( $this->handle, CURLOPT_POSTFIELDS, $body );
		}
		curl_setopt( $this->handle, CURLOPT_CUSTOMREQUEST, $method );
		$said = (string) curl_exec( $this->handle );
		curl_setopt( $this->handle, CURLOPT_CUSTOMREQUEST, null );
		return array( (int) curl_getinfo( $this->handle, CURLINFO_RESPONSE_CODE ), json_decode( $said, true ) );
	}

	/** Ask the same many times at once. Answers every status. */
	public function at_once( int $times, string $method, string $route, array $body ): array {
		$headers  = array( 'X-WP-Nonce: ' . $this->nonce(), 'Content-Type: application/json' );
		$cookies  = (array) curl_getinfo( $this->handle, CURLINFO_COOKIELIST );
		$together = curl_multi_init();
		$handles  = array();
		for ( $nth = 0; $nth < $times; $nth++ ) {
			$handle = curl_init( 'http://wordpress/?rest_route=/free-library/v1' . $route );
			curl_setopt_array( $handle, array( CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers, CURLOPT_POSTFIELDS => (string) wp_json_encode( $body ), CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => '', CURLOPT_TIMEOUT => 60 ) );
			foreach ( $cookies as $cookie ) {
				curl_setopt( $handle, CURLOPT_COOKIELIST, $cookie );
			}
			curl_multi_add_handle( $together, $handle );
			$handles[] = $handle;
		}
		do {
			curl_multi_exec( $together, $running );
			curl_multi_select( $together, 1 );
		} while ( $running );
		return array_map( static fn( $handle ): int => (int) curl_getinfo( $handle, CURLINFO_RESPONSE_CODE ), $handles );
	}

	/** The same as rest(), which has to end with this status. */
	public function ok( string $method, string $route, $body = null, int $status = 200 ): array {
		list( $was, $data ) = $this->rest( $method, $route, $body );
		account_assert( $status === $was && is_array( $data ), "{$method} {$route} answers {$status}, not {$was}", $data );
		return $data;
	}
}

$refused = static function ( array $answer, int $status, string $code, string $message ): void {
	account_assert( $status === $answer[0] && $code === ( $answer[1]['code'] ?? '' ), $message, $answer );
};
$given     = "It's a \"first\" pass\\word";
$own       = "Anna's own \\ pass";
$administs = 'owner of the library';
wp_set_password( $administs, 1 );
$owner = new Account_Browser();
$owner->log_in( 'rehearsal_admin', $administs );
$anna = array(
	'login'        => 'anna',
	'display_name' => ' Anna <b>B</b> ',
	'email'        => '',
	'password'     => $given,
	'role'         => 'contributor',
	'reach'        => null,
	'choose'       => true,
);

// Off until the kind of library or somebody says otherwise; the switch is in the settings.
$refused( $owner->rest( 'POST', '/accounts', $anna ), 404, 'account_off', 'switched off, nobody is added' );
$refused( $owner->rest( 'GET', '/account' ), 404, 'account_off', 'nor is there a page for oneself' );
$settings = $owner->ok( 'GET', '/settings' );
account_assert( 'off' === ( $settings['values']['accounts_here'] ?? '' ), 'the settings offer the switch' );
$owner->ok( 'POST', '/settings', array( 'expected_revision' => $settings['revision'], 'changes' => array( 'accounts_here' => 'on' ) ) );

// Somebody is added, with a password that opens nothing but the page for another.
$made = $owner->ok( 'POST', '/accounts', $anna, 201 );
account_assert( array( 'anna', 'Anna B', 'contributor', true, true, null ) === array( $made['login'], $made['name'], $made['role'], $made['chooses_password'], $made['can_be_changed'], $made['photo'] ), 'an account is made', $made );
$refused( $owner->rest( 'POST', '/accounts', $anna ), 400, 'invitation_fields', 'a name that is taken' );
foreach ( array( array( 'role' => 'administrator' ), array( 'role' => 'author' ), array( 'password' => 'short' ), array( 'choose' => 1 ), array( 'login' => null ), array( 'more' => '' ) ) as $wrong ) {
	account_assert( 400 === $owner->rest( 'POST', '/accounts', $wrong + array( 'login' => 'wrong' ) + $anna )[0] && ! username_exists( 'wrong' ), 'refused', $wrong );
}
$id     = (int) $made['id'];
$reader = new Account_Browser();
list( $where, $shown ) = $reader->log_in( 'anna', $given );
account_assert( str_contains( $where, 'action=rp' ) && str_contains( $shown, 'Somebody else chose the password' ) && ! $reader->is_in(), 'the first login leads to the page for a new password', $where );
account_assert( 1 === preg_match( '/name="rp_key" value="([^"]+)"/', $shown, $key ), 'which has its key' );
$choose = static fn( string $password ) => $reader->page( 'wp-login.php?action=resetpass', array( 'pass1' => $password, 'pass2' => $password, 'rp_key' => $key[1], 'pw_weak' => 'on' ) )[1];
account_assert( str_contains( $choose( $given ), 'Choose another password' ), 'the one that was given does not do' );
account_assert( str_contains( $choose( 'too short' ), 'at least 12 characters' ), 'nor does a short one' );
$choose( $own );
$reader->log_in( 'anna', $own );
account_assert( $reader->is_in(), 'with one of their own they are in' );

// One's own account.
$mine = $reader->ok( 'GET', '/account' );
account_assert( array( 'anna', 'Anna B', '', null, 0, array() ) === array( $mine['login'], $mine['name'], $mine['email'], $mine['photo'], $mine['elsewhere'], $mine['connections'] ), 'the page of the account', $mine );
account_assert( "Anna O'Neil" === $reader->ok( 'PUT', '/account', array( 'display_name' => "Anna O'Neil" ) )['name'], 'another name' );
$refused( $reader->rest( 'PUT', '/account', array( 'email' => 'anna@example.invalid' ) ), 400, 'invitation_fields', 'another address needs the password' );
$answer = $reader->rest( 'PUT', '/account', array( 'email' => 'admin@example.invalid', 'password' => $own ) );
account_assert( 400 === $answer[0] && array( 'email' ) === array_keys( $answer[1]['data']['fields'] ), 'an address belongs to one account', $answer );
$answer = $reader->rest( 'PUT', '/account', array( 'display_name' => '', 'email' => 'admin@example.invalid' ) );
account_assert( 400 === $answer[0] && array( 'password' ) === array_keys( $answer[1]['data']['fields'] ), 'without the password nobody learns whose address it is', $answer );
account_assert( 'anna@example.invalid' === $reader->ok( 'PUT', '/account', array( 'email' => 'anna@example.invalid', 'password' => $own ) )['email'], 'another address' );
$second = new Account_Browser();
$second->log_in( 'anna', $own );
account_assert( 1 === $reader->ok( 'GET', '/account' )['elsewhere'], 'another browser is counted' );
$own = "New 'one' \\ here";
$refused( $reader->rest( 'PUT', '/account', array( 'new_password' => $own, 'password' => 'not this one' ) ), 400, 'invitation_fields', 'a new password needs the present one' );
$reader->ok( 'PUT', '/account', array( 'new_password' => $own, 'password' => "Anna's own \\ pass" ) );
account_assert( $reader->is_in() && ! $second->is_in(), 'after a new password one stays in here, and nowhere else' );
$second->log_in( 'anna', $own );
account_assert( $second->is_in(), 'the new one opens the door' );
$reader->ok( 'DELETE', '/account/logins' );
account_assert( $reader->is_in() && ! $second->is_in(), 'and one can log out elsewhere' );

// A picture: square, small, and without the place that a camera wrote into it.
// This runs as root and has made the folder; the web server has to write there, as on a site.
$uploads = wp_upload_dir()['basedir'];
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $uploads, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST ) as $made_here ) {
	chown( $made_here->getPathname(), 'www-data' );
}
chown( $uploads, 'www-data' );
$file    = wp_tempnam( 'photo.jpg' );
$picture = imagecreatetruecolor( 900, 600 );
imagefill( $picture, 0, 0, (int) imagecolorallocate( $picture, 200, 80, 40 ) );
imagejpeg( $picture, $file );
$plain = (string) file_get_contents( $file );
file_put_contents( $file, substr( $plain, 0, 2 ) . "\xFF\xE1" . pack( 'n', 2 + 6 + 14 ) . "Exif\0\0" . "MM\0*\0\0\0\x08" . 'GPSwas' . substr( $plain, 2 ) );
$photo = $reader->ok( 'POST', '/account/photo', array( 'photo' => new CURLFile( $file, 'image/jpeg', 'me.jpg' ) ) )['photo'];
$kept  = wp_get_upload_dir()['basedir'] . '/' . get_user_meta( $id, '_free_library_photo', true );
account_assert( is_file( $kept ) && array( 384, 384 ) === array_slice( (array) getimagesize( $kept ), 0, 2 ) && ! str_contains( (string) file_get_contents( $kept ), 'GPSwas' ), 'the picture is made anew', $photo );
account_assert( get_avatar_url( $id ) === $photo && get_avatar_url( 'anna@example.invalid' ) === $photo && str_contains( (string) wp_json_encode( Free_Library_Privacy_Service::export_profile( 'anna@example.invalid', 1 ) ), basename( $photo ) ), 'it is their avatar, and part of an export' );
file_put_contents( $file, '<svg xmlns="http://www.w3.org/2000/svg"/>' );
$refused( $reader->rest( 'POST', '/account/photo', array( 'photo' => new CURLFile( $file, 'image/jpeg', 'me.jpg' ) ) ), 400, 'account_picture', 'other files are no pictures' );
account_assert( is_file( $kept ), 'and leave the present one' );
// Many frames under a head that names one pixel: a small file that would take gigabytes of memory.
$frames = new Imagick();
for ( $frame = 0; $frame < 8; $frame++ ) {
	$frames->newImage( 2000, 2000, $frame % 2 ? 'red' : 'blue', 'gif' );
}
$animation = $frames->getImagesBlob();
file_put_contents( $file, substr( $animation, 0, 6 ) . "\x01\0\x01\0" . substr( $animation, 10 ) );
$refused( $reader->rest( 'POST', '/account/photo', array( 'photo' => new CURLFile( $file, 'image/gif', 'me.gif' ) ) ), 400, 'account_picture', 'every frame counts' );
unlink( $file );

// Programs have passwords of their own. They show on the page, and come near neither this nor other accounts.
file_put_contents(
	WP_CONTENT_DIR . '/mu-plugins/rehearsal-tokens.php',
	"<?php\nadd_filter( 'determine_current_user', fn( \$user ) => 'Bearer rehearsal' === ( \$_SERVER['HTTP_X_REHEARSAL'] ?? '' ) ? 1 : \$user, 30 );\n"
);
$bearer = array( 'X-Rehearsal: Bearer rehearsal', 'Cookie: ' . LOGGED_IN_COOKIE . '=x|1|forged|x' );
account_assert( 200 === ( new Account_Browser() )->rest( 'GET', '/accounts', null, $bearer )[0], 'another plugin may say who this is' );
$refused( ( new Account_Browser() )->rest( 'POST', '/accounts', array( 'login' => 'bytoken' ) + $anna, $bearer ), 403, 'account_session', 'a cookie that was made up is no login' );
unlink( WP_CONTENT_DIR . '/mu-plugins/rehearsal-tokens.php' );
$app   = WP_Application_Passwords::create_new_application_password( 1, array( 'name' => 'An assistant' ) )[0];
$basic = array( 'Authorization: Basic ' . base64_encode( "rehearsal_admin:{$app}" ) );
$agent = new Account_Browser();
list( $status, $list ) = $agent->rest( 'GET', '/accounts', null, $basic );
account_assert( 200 === $status && array( false ) === array_values( array_unique( array_column( $list['accounts'], 'can_be_changed' ) ) ), 'a program of an administrator may read who is there, and changes nobody', $list );
account_assert( in_array( true, array_column( $owner->ok( 'GET', '/accounts' )['accounts'], 'can_be_changed' ), true ), 'which the administrator can' );
foreach ( array( array( 'POST', '/accounts', array( 'login' => 'byagent' ) + $anna ), array( 'PUT', "/accounts/{$id}/role", array( 'role' => 'editor' ) ), array( 'PUT', "/accounts/{$id}/password", array( 'password' => 'set by an assistant', 'choose' => false, 'disconnect' => false ) ), array( 'DELETE', "/accounts/{$id}", null ), array( 'GET', '/account', null ), array( 'PUT', '/account', array( 'display_name' => 'Agent' ) ) ) as list( $method, $route, $body ) ) {
	$refused( $agent->rest( $method, $route, $body, $basic ), 403, 'account_session', "no program does this: {$method} {$route}" );
}
$theirs = WP_Application_Passwords::create_new_application_password( $id, array( 'name' => 'My assistant' ) )[1]['uuid'];
WP_Application_Passwords::create_new_application_password( $id, array( 'name' => 'Another' ) );
account_assert( array( 'My assistant', 'Another' ) === array_column( $reader->ok( 'GET', '/account' )['connections'], 'name' ), 'what is connected is shown' );
account_assert( array( 'Another' ) === array_column( $reader->ok( 'DELETE', "/account/connections/password/{$theirs}" )['connections'], 'name' ), 'and can be disconnected' );

// What an administrator changes, and nobody else.
account_assert( 403 === $reader->rest( 'PUT', "/accounts/{$id}/role", array( 'role' => 'editor' ) )[0], 'nobody gives themselves a role' );
account_assert( 'editor' === $owner->ok( 'PUT', "/accounts/{$id}/role", array( 'role' => 'editor' ) )['role'], 'another role' );
account_assert( 403 === $reader->rest( 'POST', '/accounts', array( 'login' => 'more' ) + $anna )[0], 'a librarian adds nobody' );
account_assert( 400 === $owner->rest( 'PUT', "/accounts/{$id}/role", array( 'role' => 'administrator' ) )[0], 'never the role of an administrator' );
$other = wp_insert_user( array( 'user_login' => 'second_admin', 'user_pass' => wp_generate_password( 24 ), 'role' => 'administrator' ) );
foreach ( array( 1, $other ) as $untouchable ) {
	$refused( $owner->rest( 'PUT', "/accounts/{$untouchable}/role", array( 'role' => 'subscriber' ) ), 409, 'account_not_ordinary', 'neither oneself nor another administrator' );
	$refused( $owner->rest( 'PUT', "/accounts/{$untouchable}/password", array( 'password' => 'a password for them', 'choose' => false, 'disconnect' => false ) ), 409, 'account_not_ordinary', 'not their password either' );
	$refused( $owner->rest( 'DELETE', "/accounts/{$untouchable}" ), 409, 'account_not_ordinary', 'and they are not closed' );
}
$special = new WP_User( $id );
$special->add_cap( 'manage_options' );
$refused( $owner->rest( 'PUT', "/accounts/{$id}/role", array( 'role' => 'subscriber' ) ), 409, 'account_not_ordinary', 'nor is an account with a right of its own' );
$special->remove_cap( 'manage_options' );
$owner->ok( 'PUT', "/accounts/{$id}/password", array( 'password' => 'given by the owner', 'choose' => false, 'disconnect' => true ) );
wp_cache_flush();
account_assert( ! $reader->is_in() && array() === WP_Application_Passwords::get_user_application_passwords( $id ), 'a new password ends logins, and programs are disconnected when asked' );
$reader->log_in( 'anna', 'given by the owner' );
account_assert( $reader->is_in(), 'without having to choose, it is theirs' );

// After ten wrong passwords nobody is asked for a while. Those of the steps above count too, so begin anew.
delete_transient( Free_Library_Own_Account::COUNTER . $id );
for ( $try = 1; $try <= 10; $try++ ) {
	$refused( $reader->rest( 'PUT', '/account', array( 'new_password' => 'something new here', 'password' => "wrong {$try}" ) ), 400, 'invitation_fields', "wrong try {$try}" );
}
$refused( $reader->rest( 'PUT', '/account', array( 'new_password' => 'something new here', 'password' => 'given by the owner' ) ), 429, 'account_tries', 'then not even the right one' );

// Many tries at once count as many.
delete_transient( Free_Library_Own_Account::COUNTER . $id );
$codes = $reader->at_once( 14, 'PUT', '/account', array( 'new_password' => 'something new here', 'password' => 'wrong at once' ) );
sort( $codes );
account_assert( array_merge( array_fill( 0, 10, 400 ), array_fill( 0, 4, 429 ) ) === $codes, 'ten tries, however many come at once', $codes );

// What breaks off on the way leaves nothing behind, and what the database does not take is not said to be done.
$breaker = WP_CONTENT_DIR . '/mu-plugins/rehearsal-breaks.php';
register_shutdown_function(
	static function () use ( $breaker ): void {
		delete_option( 'rehearsal_breaks' );
		is_file( $breaker ) && unlink( $breaker );
	}
);
$written = file_put_contents(
	$breaker,
	'<?php
add_action( "user_register", function ( $user ) {
	if ( "nested" === get_option( "rehearsal_breaks" ) && "halfway" === get_userdata( $user )->user_login ) {
		wp_insert_user( array( "user_login" => "of-a-plugin", "user_pass" => wp_generate_password() ) );
		throw new RuntimeException( "Another plugin" );
	}
}, 5 );
add_action( "user_register", function () { if ( "register" === get_option( "rehearsal_breaks" ) ) { throw new RuntimeException( "Another plugin" ); } } );
add_filter( "query", function ( $sql ) {
	$breaks = array( "role" => "/^\\s*UPDATE .*usermeta.*_capabilities/s", "mark" => "/^\\s*INSERT .*usermeta.*choose_password/s", "logins" => "/^\\s*(UPDATE|DELETE) .*usermeta.*session_tokens/s" );
	$what   = $breaks[ $GLOBALS["rehearsal_breaks"] ?? "" ] ?? null;
	$lost   = array( "lost" => "/^\\s*UPDATE .*items. SET author_id/s", "lost-early" => "/^\\s*UPDATE .*items. SET sharing_token/s", "lost-late" => "/^COMMIT$/" )[ $GLOBALS["rehearsal_breaks"] ?? "" ] ?? null;
	if ( $lost && preg_match( $lost, $sql ) ) {
		mysqli_query( $GLOBALS["wpdb"]->dbh, "KILL " . mysqli_thread_id( $GLOBALS["wpdb"]->dbh ) );
	}
	return $what && preg_match( $what, $sql ) ? "SELECT * FROM a_table_that_is_not_there" : $sql;
} );
add_action( "rest_api_init", function () { $GLOBALS["rehearsal_breaks"] = get_option( "rehearsal_breaks" ); } );
add_filter( "upload_dir", function ( $place ) { return "uploads" === ( $GLOBALS["rehearsal_breaks"] ?? "" ) ? array( "error" => "Full", "path" => "/proc/full" ) + $place : $place; } );
'
);
account_assert( false !== $written, 'the part that breaks things could be written' );
$breaks = static function ( string $what ): void { update_option( 'rehearsal_breaks', $what ); };
$breaks( 'register' );
$refused( $owner->rest( 'POST', '/accounts', array( 'login' => 'halfway' ) + $anna ), 503, 'account_unavailable', 'another plugin breaks off' );
clean_user_cache( 0 );
wp_cache_flush();
account_assert( ! username_exists( 'halfway' ), 'and nobody is left behind' );
$breaks( 'nested' );
$refused( $owner->rest( 'POST', '/accounts', array( 'login' => 'halfway' ) + $anna ), 503, 'account_unavailable', 'another plugin adds an account and breaks off' );
wp_cache_flush();
account_assert( ! username_exists( 'halfway' ) && username_exists( 'of-a-plugin' ), 'and only the one that was asked for goes' );
wp_delete_user( username_exists( 'of-a-plugin' ) );
$breaks( 'role' );
$refused( $owner->rest( 'PUT', "/accounts/{$id}/role", array( 'role' => 'subscriber' ) ), 503, 'account_unavailable', 'a role that was not written' );
$breaks( 'mark' );
$refused( $owner->rest( 'PUT', "/accounts/{$id}/password", array( 'password' => 'known to somebody else', 'choose' => true, 'disconnect' => false ) ), 503, 'account_unavailable', 'no password without its mark' );
account_assert( $reader->is_in(), 'and the old one stays' );
$second->log_in( 'anna', 'given by the owner' );
$breaks( 'logins' );
$refused( $reader->rest( 'DELETE', '/account/logins' ), 503, 'account_unavailable', 'a login elsewhere that is still there' );
$breaks( 'uploads' );
$refused( $owner->rest( 'DELETE', "/accounts/{$id}" ), 503, 'account_unavailable', 'an account stays while its picture cannot go' );
$full = static fn( $place ) => array( 'error' => 'Full', 'path' => '/proc/full' ) + $place;
add_filter( 'upload_dir', $full );
$erased = Free_Library_Privacy_Service::erase_profile( 'anna@example.invalid' );
remove_filter( 'upload_dir', $full );
account_assert( is_wp_error( $erased ), 'an erasure does not say that it is done either', $erased );
$breaks( '' );
wp_cache_flush();
account_assert( is_file( $kept ) && get_userdata( $id ) instanceof WP_User, 'and nothing of it is gone' );

// Closing hands over what others need and takes the rest away.
global $wpdb;
$database = Free_Library_Database::instance();
$row      = static function ( string $table, array $row ) use ( $wpdb, $database ): int {
	account_assert( 1 === $wpdb->insert( $database->get_table_name( $table ), $row ), "a row in {$table}", $wpdb->last_error );
	return (int) $wpdb->insert_id;
};
// Two private shelves of Anna with a private work of the administrator on each: one is lent, the other is not.
$secret = $row( 'items', array( 'title' => 'Of the owner', 'slug' => 'of-the-owner', 'status' => 'publish', 'visibility' => 'private', 'author_id' => 1 ) );
$lent   = $row( 'collections', array( 'title' => 'Lent', 'slug' => 'lent', 'visibility' => 'private', 'author_id' => $id ) );
$kept_shelf = $row( 'collections', array( 'title' => 'Kept', 'slug' => 'kept', 'visibility' => 'private', 'author_id' => $id ) );
$row( 'shared_access', array( 'entity_type' => 'collection', 'entity_id' => $lent, 'user_id' => $other ) );
foreach ( array( $lent, $kept_shelf ) as $shelf ) {
	$row( 'collection_relationships', array( 'collection_id' => $shelf, 'item_id' => $secret ) );
}
$linked = $row( 'collections', array( 'title' => 'Linked', 'slug' => 'linked', 'visibility' => 'private', 'author_id' => $id ) );
$row( 'share_links', array( 'link_uuid' => wp_generate_uuid4(), 'object_type' => 'collection', 'object_id' => $linked, 'token_hash' => str_repeat( 'b', 64 ), 'created_by' => $other, 'created_at' => '2026-01-01 00:00:00' ) );
$row( 'collection_relationships', array( 'collection_id' => $linked, 'item_id' => $secret ) );
foreach ( array( 'items' => array( 'title' => 'By Anna', 'slug' => 'by-anna', 'status' => 'publish', 'sharing_token' => str_repeat( 'c', 32 ), 'content_revision' => 3 ), 'collections' => array( 'title' => 'Shelf of Anna', 'slug' => 'shelf-of-anna', 'sharing_token' => str_repeat( 'd', 32 ) ) ) as $table => $of_anna ) {
	account_assert( 1 === $wpdb->insert( $database->get_table_name( $table ), $of_anna + array( 'author_id' => $id ) ), "a row in {$table}", $wpdb->last_error );
}
// The connection to the database is lost on the way: before the first step, in the middle and at the very end.
foreach ( array( 'lost-early', 'lost', 'lost-late' ) as $when ) {
	$breaks( $when );
	$refused( $owner->rest( 'DELETE', "/accounts/{$id}" ), 503, 'account_unavailable', "a connection that is {$when}" );
	clean_user_cache( $id );
	$left = array();
	foreach ( array( 'items', 'collections' ) as $table ) {
		$left[] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE author_id = %d', $database->get_table_name( $table ), $id ) );
	}
	$left[] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $database->get_table_name( 'collection_relationships' ), $secret ) );
	$left[] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(sharing_token) FROM %i WHERE author_id = %d', $database->get_table_name( 'items' ), $id ) );
	account_assert( get_userdata( $id ) instanceof WP_User && array( 1, 4, 3, 1 ) === $left, "{$when}: the account stays, and everything with it", $left );
}
$breaks( '' );
wp_cache_flush();
account_assert( array( 'works' => 1, 'collections' => 4 ) === $owner->ok( 'DELETE', "/accounts/{$id}" ), 'what they added is handed over' );
$lies = $wpdb->get_col( $wpdb->prepare( 'SELECT collection_id FROM %i WHERE item_id = %d', $database->get_table_name( 'collection_relationships' ), $secret ) );
account_assert( array( $kept_shelf ) === array_map( 'intval', $lies ), 'a private work of the heir comes off a shelf that is lent or has a link', $lies );
$by_anna = $wpdb->get_row( $wpdb->prepare( 'SELECT author_id, sharing_token, content_revision FROM %i WHERE slug = %s', $database->get_table_name( 'items' ), 'by-anna' ), ARRAY_A );
account_assert( array( 'author_id' => '1', 'sharing_token' => null, 'content_revision' => '4' ) === $by_anna && null === $wpdb->get_var( $wpdb->prepare( 'SELECT sharing_token FROM %i WHERE slug = %s', $database->get_table_name( 'collections' ), 'shelf-of-anna' ) ), 'an old address with a secret in it opens nothing any more', $by_anna );
clean_user_cache( $id );
clearstatcache();
account_assert( ! get_userdata( $id ) && ! is_file( $kept ) && 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE author_id = %d', $database->get_table_name( 'items' ), $id ) ), 'account and picture are gone' );
$refused( $owner->rest( 'DELETE', "/accounts/{$id}" ), 404, 'account_not_found', 'an account that is gone' );

// Books kept private: the list, letting oneself in, and giving what is left behind to an account.
update_option( 'free_library_own_works', 'on' );
$neighbour     = wp_insert_user( array( 'user_login' => 'rehearsal_neighbour', 'user_pass' => wp_generate_password( 24 ), 'role' => 'contributor' ) );
$gone_owner    = wp_insert_user( array( 'user_login' => 'rehearsal_gone', 'user_pass' => wp_generate_password( 24 ), 'role' => 'contributor' ) );
$kept_by_other = $row( 'items', array( 'title' => 'Kept by the neighbour', 'slug' => 'kept-by-neighbour', 'status' => 'publish', 'visibility' => 'private', 'author_id' => $neighbour ) );
$orphan        = $row( 'items', array( 'title' => 'Left behind', 'slug' => 'left-behind', 'status' => 'publish', 'visibility' => 'private', 'author_id' => $gone_owner ) );
$orphan_part   = $row( 'items', array( 'title' => 'Left behind part', 'slug' => 'left-behind-part', 'status' => 'publish', 'visibility' => 'private', 'author_id' => $gone_owner, 'parent_id' => $orphan ) );
$orphan_shelf  = $row( 'collections', array( 'title' => 'Left shelf', 'slug' => 'left-shelf', 'visibility' => 'private', 'author_id' => $gone_owner ) );
$mine_on_shelf = $row( 'items', array( 'title' => 'Mine on a lent shelf', 'slug' => 'mine-on-shelf', 'status' => 'publish', 'visibility' => 'private', 'author_id' => 1 ) );
$row( 'shared_access', array( 'entity_type' => 'collection', 'entity_id' => $orphan_shelf, 'user_id' => $neighbour ) );
$row( 'collection_relationships', array( 'collection_id' => $orphan_shelf, 'item_id' => $mine_on_shelf ) );
wp_delete_user( $gone_owner );
$private = $owner->ok( 'GET', '/private-works' );
$titles  = array_column( $private['works'], 'title' );
account_assert( in_array( 'Kept by the neighbour', $titles, true ) && in_array( 'Left behind', $titles, true ) && ! in_array( 'Left behind part', $titles, true ), 'the private list names works and not parts', $titles );
account_assert( $private['without_owner']['works'] >= 1 && $private['without_owner']['collections'] >= 1, 'what has no account is counted', $private['without_owner'] );
// Whoever stands only on such a work is nobody to the administrator: not to read, change, name, merge or delete.
$unseen = $row( 'authors', array( 'name' => 'Unseen Writer', 'slug' => 'unseen-writer', 'author_type' => 'custom' ) );
$known  = $row( 'authors', array( 'name' => 'Known Writer', 'slug' => 'known-writer', 'author_type' => 'custom' ) );
$row( 'item_author_relationships', array( 'item_id' => $kept_by_other, 'author_id' => $unseen, 'author_role' => 'author' ) );
$about = static fn( int $id, string $slug ): array => array(
	'read'       => $owner->rest( 'GET', "/authors/{$slug}" ),
	'change'     => $owner->rest( 'PUT', "/authors/{$slug}", array( 'name' => 'Unseen Writer', 'bio' => 'Who is this?' ) ),
	'name'       => $owner->rest( 'POST', "/authors/{$slug}/aliases", array( 'expected_user_id' => 1, 'author_id' => $id, 'alias' => 'Another name' ) ),
	'merge'      => $owner->rest( 'POST', '/authors/merge', array( 'primary_id' => $id, 'merge_ids' => array( $known ), 'dry_run' => true ) ),
	'merge into' => $owner->rest( 'POST', '/authors/merge', array( 'primary_id' => $known, 'merge_ids' => array( $id ), 'dry_run' => true ) ),
	'delete'     => $owner->rest( 'DELETE', "/authors/{$slug}" ),
);
$said = $about( $unseen, 'unseen-writer' );
account_assert( $said === $about( 999999, 'nothing-here' ), 'whoever stands only on somebody\'s private work is nobody', $said );
account_assert( array( 404, 404, 404, 404, 409, 404 ) === array_column( $said, 0 ), 'and is not found', $said );
$change = $owner->rest( 'PUT', '/authors/known-writer', array( 'name' => 'Known Writer', 'bio' => 'Known.' ) );
account_assert( 200 === $change[0], 'others are changed as before', $change );
$let = $owner->ok( 'POST', "/private-works/{$kept_by_other}/access" );
account_assert( 200 === $owner->rest( 'GET', '/authors/unseen-writer' )[0] && 200 === $owner->rest( 'PUT', '/authors/unseen-writer', array( 'name' => 'Unseen Writer', 'bio' => 'Somebody.' ) )[0], 'whoever reads the work knows its author' );
account_assert( true === $let['open'] && 'kept-by-neighbour' === $let['slug'], 'the administrator lets themselves in', $let );
$audience = Free_Library_Work_Audience::look( $kept_by_other, $neighbour );
account_assert( in_array( (int) $neighbour, array_column( $audience['people'], 'id' ), true ) === false && in_array( get_userdata( 1 )->display_name, array_column( $audience['people'], 'name' ), true ), 'the owner sees the administrator among the readers', $audience );
account_assert( count( $audience['people'] ) >= 1, 'the people who were there stay', $audience );
$taken = $owner->ok( 'POST', '/private-works/owner', array( 'to' => 1 ) );
account_assert( $taken['works'] >= 2 && $taken['collections'] >= 1, 'what an account left behind is given to another', $taken );
account_assert( 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT author_id FROM %i WHERE id = %d', $database->get_table_name( 'items' ), $orphan_part ) ), 'parts go with their whole' );
account_assert( 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE collection_id = %d AND item_id = %d', $database->get_table_name( 'collection_relationships' ), $orphan_shelf, $mine_on_shelf ) ), 'a lent shelf does not open the heir\'s own work to its readers' );
$refused( $agent->rest( 'GET', '/private-works', null, $basic ), 403, 'account_session', 'no program reads what is kept private' );

// Where BuddyPress keeps the accounts there is none of this.
touch( WP_CONTENT_DIR . '/rehearsal-buddypress' );
account_assert( array( 404, 404 ) === array( $owner->rest( 'GET', '/account' )[0], $owner->rest( 'POST', '/accounts', $anna )[0] ), 'BuddyPress: no route' );
unlink( WP_CONTENT_DIR . '/rehearsal-buddypress' );
wp_delete_user( $other );
echo "Accounts rehearsal passed.\n";
