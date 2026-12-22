<?php
/**
 * Connections to a Nextcloud or another WebDAV server that are being made.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-source-composition.php';
require_once dirname( __DIR__ ) . '/core/class-free-library-webdav-configuration-handler.php';
require_once dirname( __DIR__ ) . '/core/class-free-library-webdav-client.php';
require_once __DIR__ . '/class-free-library-nextcloud-login.php';

/**
 * Keeps a connection for twenty minutes, for the person who started it, until it becomes a source or is forgotten.
 *
 * What is kept holds a password or a login token, so it is encrypted with the
 * source-secret key and bound to the user: for anyone else it does not open,
 * and looks like one that has expired. Nothing this class answers to a screen
 * holds either.
 *
 * Methods answer `{state: ok, ...}` or `{state: error, code}`, as the source
 * service does; every code starts with `connection_`.
 */
final class Free_Library_Source_Connections {
	/** Seconds a connection is kept, which is also how long Nextcloud waits for the grant. */
	const LIFETIME = Free_Library_Nextcloud_Login::TOKEN_LIFETIME;
	/** Fewest seconds between two questions to a Nextcloud about one grant. */
	const POLL_SECONDS = 2;
	/** Most subfolders listed. */
	const FOLDER_LIMIT = 1000;
	/** Name of the transient, before the connection id. */
	const KEY = 'free_library_connection_';
	/** Kind under which the crypto binds what is kept. */
	const KIND = 'webdav_connection';

	/**
	 * Precomposed ports by name: http, egress, crypto, key, clock.
	 *
	 * @var array<string,mixed>
	 */
	private $ports;

	/**
	 * Capture optional precomposed ports.
	 *
	 * @param array<string,mixed> $ports Port overrides.
	 */
	public function __construct( array $ports = array() ) {
		$this->ports = $ports;
	}

	/**
	 * Whether this server can connect to another one.
	 *
	 * @return array{ready:bool,reason:string|null} `no_key`, `invalid_key` or `no_curl` when it cannot.
	 */
	public function readiness(): array {
		require_once dirname( __DIR__ ) . '/core/class-free-library-source-secret-key.php';
		$key    = ( $this->ports['key'] ?? new Free_Library_Source_Secret_Key() )->active_key();
		$reason = null;
		if ( 'ok' !== $key['status'] ) {
			$reason = 'not_configured' === ( $key['reason_code'] ?? null ) ? 'no_key' : 'invalid_key';
		} elseif ( ! function_exists( 'curl_init' ) || ! function_exists( 'curl_version' ) || ! ( CURL_VERSION_SSL & curl_version()['features'] ) ) {
			$reason = 'no_curl';
		}
		return array(
			'ready'  => null === $reason,
			'reason' => $reason,
		);
	}

	/**
	 * Start Nextcloud's Login Flow v2: the person grants access on the Nextcloud's own page.
	 *
	 * @param int    $user Acting user.
	 * @param string $url  Address as typed.
	 * @return array<string,mixed> `connection`: `{id, state: waiting, login_url, expires_at}`.
	 */
	public function start( int $user, string $url ): array {
		$ready = $this->readiness();
		if ( ! $ready['ready'] ) {
			return self::error( 'connection_' . $ready['reason'] );
		}
		$base    = $this->login()->base( $url );
		$refused = null === $base ? self::error( 'connection_address_invalid' ) : $this->refused_address( $base . '/' );
		if ( null !== $refused ) {
			return $refused;
		}
		$started = $this->login()->start( $url );
		if ( 'ok' !== $started['state'] ) {
			if ( 'other_origin' === ( $started['reason'] ?? null ) ) {
				return self::error( 'connection_other_address' );
			}
			// Anything that answers, but not with a login flow, is no Nextcloud.
			return self::failure( $started, 'connection_not_nextcloud', 'connection_not_nextcloud' );
		}
		$id   = bin2hex( random_bytes( 16 ) );
		$data = array(
			'state'         => 'waiting',
			'poll_endpoint' => $started['poll_endpoint'],
			'poll_token'    => $started['poll_token'],
			'polled_at'     => 0,
			'expires_at'    => $this->now() + self::LIFETIME,
		);
		if ( ! $this->keep( $user, $id, $data ) ) {
			return self::error( 'connection_not_kept' );
		}
		return self::connection(
			$id,
			'waiting',
			array(
				'login_url'  => $started['login_url'],
				'expires_at' => gmdate( 'Y-m-d\TH:i:s\Z', $data['expires_at'] ),
			)
		);
	}

	/**
	 * Connect with a login name and an app password, and try them at once.
	 *
	 * The address is taken as a WebDAV folder; where none answers there, as a
	 * Nextcloud whose folder of the account is then looked up.
	 *
	 * @param int    $user     Acting user.
	 * @param string $url      Address as typed.
	 * @param string $login    Login name.
	 * @param string $password App password.
	 * @return array<string,mixed> `connection`: `{id, state: connected, server, service}`.
	 */
	public function connect( int $user, string $url, string $login, #[\SensitiveParameter] string $password ): array {
		$ready = $this->readiness();
		if ( ! $ready['ready'] ) {
			return self::error( 'connection_' . $ready['reason'] );
		}
		if ( 1 !== preg_match( '/\A[^\x00-\x1f\x7f:]{1,255}\z/u', $login ) || 1 !== preg_match( '/\A[^\x00-\x1f\x7f]{1,1024}\z/', $password ) ) {
			return self::error( 'connection_credentials_invalid' );
		}
		$root    = self::dav_root( $url );
		$refused = null === $root ? self::error( 'connection_address_invalid' ) : $this->refused_address( $root );
		if ( null !== $refused ) {
			return $refused;
		}
		$account = array(
			'root'     => $root,
			'login'    => $login,
			'password' => $password,
			'service'  => 'webdav',
		);
		$problem = $this->try_account( $account );
		if ( in_array( $problem, array( 'connection_not_webdav', 'connection_login_refused' ), true ) ) {
			$found = $this->login()->root( (string) $this->login()->base( $url ), $login, $password );
			if ( 'ok' === $found['state'] ) {
				$account['root'] = $found['root'];
				$problem         = $this->try_account( $account );
			} elseif ( 'refused' === $found['state'] ) {
				$problem = 'connection_login_refused';
			}
		}
		if ( null !== $problem ) {
			return self::error( $problem );
		}
		$id   = bin2hex( random_bytes( 16 ) );
		$data = array(
			'state'      => 'connected',
			'expires_at' => $this->now() + self::LIFETIME,
		) + $account;
		return $this->keep( $user, $id, $data ) ? self::view( $id, $data ) : self::error( 'connection_not_kept' );
	}

	/**
	 * How far a connection is. A waiting one asks its Nextcloud, at most every two seconds.
	 *
	 * @param int    $user Acting user.
	 * @param string $id   Connection id.
	 * @return array<string,mixed> `connection`: `{id, state: waiting|connected|expired, server?, service?}`.
	 */
	public function status( int $user, string $id ): array {
		$data = $this->load( $user, $id );
		if ( null === $data ) {
			return self::connection( $id, 'expired' );
		}
		if ( 'waiting' === $data['state'] ) {
			if ( $this->now() - $data['polled_at'] < self::POLL_SECONDS ) {
				return self::connection( $id, 'waiting' );
			}
			// Written before the question, and not after an unanswered one: the grant is
			// handed out once, and a slower question must not write over it.
			$data['polled_at'] = $this->now();
			$this->keep( $user, $id, $data );
			$granted = $this->login()->poll( $data['poll_endpoint'], $data['poll_token'] );
			if ( 'pending' === $granted['state'] ) {
				return self::connection( $id, 'waiting' );
			}
			if ( 'granted' !== $granted['state'] ) {
				if ( in_array( $granted['state'], array( 'busy', 'unreachable' ), true ) ) {
					return self::failure( $granted );
				}
				delete_transient( self::KEY . $id );
				return 'other_origin' === ( $granted['reason'] ?? null ) ? self::error( 'connection_other_address' ) : self::failure( $granted, 'connection_not_nextcloud', 'connection_not_nextcloud' );
			}
			$data = array(
				'state'      => 'granted',
				'server'     => $granted['server'],
				'login'      => $granted['login'],
				'password'   => $granted['password'],
				'service'    => 'nextcloud',
				'expires_at' => $data['expires_at'],
			);
			// Given up while the server was asked: then nobody else has this password.
			$given_up = ! delete_transient( self::KEY . $id );
			// Kept before it is tried: a server that is busy just now can be tried again.
			if ( $given_up || ! $this->keep( $user, $id, $data ) ) {
				$this->login()->revoke( $data['server'], $data['login'], $data['password'] );
				return $given_up ? self::connection( $id, 'expired' ) : self::error( 'connection_not_kept' );
			}
		}
		return 'granted' === $data['state'] ? $this->finish( $user, $id, $data ) : self::view( $id, $data );
	}

	/**
	 * The account of a connection that is ready to be used.
	 *
	 * For the source service only: the password goes to the source's credential and nowhere else.
	 *
	 * @param int    $user Acting user.
	 * @param string $id   Connection id.
	 * @return array<string,mixed> `account`: `{root, login, password, service}`.
	 */
	public function account( int $user, string $id ): array {
		$data = $this->load( $user, $id );
		if ( null === $data ) {
			return self::error( 'connection_expired' );
		}
		if ( 'connected' !== $data['state'] ) {
			return self::error( 'connection_waiting' );
		}
		return array(
			'state'   => 'ok',
			'account' => array_intersect_key( $data, array_flip( array( 'root', 'login', 'password', 'service' ) ) ),
		);
	}

	/**
	 * Look at one folder of an account.
	 *
	 * @param array<string,mixed> $account From account().
	 * @param string|null         $folder  Folder, or null for the root.
	 * @return array<string,mixed> `folders`, names in the order people read them, and `more`.
	 */
	public function subfolders( array $account, ?string $folder ): array {
		$names  = array();
		$listed = $this->client( $account )->list_folder(
			(string) $folder,
			static function ( array $entry ) use ( &$names, $folder ): void {
				// What cannot be a locator cannot be chosen.
				if ( $entry['is_folder'] && Free_Library_Local_Mount_Allowlist::valid_locator( null === $folder ? $entry['name'] : $folder . '/' . $entry['name'] ) ) {
					$names[] = $entry['name'];
				}
			}
		);
		if ( 'ok' !== $listed['state'] ) {
			return self::failure( $listed, 'connection_folder_missing', 'connection_folder_unreadable' );
		}
		usort(
			$names,
			static function ( string $left, string $right ): int {
				$order = strnatcasecmp( $left, $right );
				return 0 === $order ? strcmp( $left, $right ) : $order;
			}
		);
		return array(
			'state'   => 'ok',
			'folders' => array_slice( $names, 0, self::FOLDER_LIMIT ),
			'more'    => count( $names ) > self::FOLDER_LIMIT,
		);
	}

	/**
	 * Whether a folder of an account is there.
	 *
	 * @param array<string,mixed> $account From account().
	 * @param string|null         $folder  Folder, or null for the root.
	 * @return array<string,mixed>
	 */
	public function folder( array $account, ?string $folder ): array {
		$found = $this->client( $account )->stat( (string) $folder );
		if ( 'ok' !== $found['state'] ) {
			return self::failure( $found, 'connection_folder_missing', 'connection_folder_unreadable' );
		}
		return $found['entry']['is_folder'] ? array( 'state' => 'ok' ) : self::error( 'connection_folder_missing' );
	}

	/**
	 * Forget a connection that was not used, and withdraw an app password made for it.
	 *
	 * @param int    $user Acting user.
	 * @param string $id   Connection id.
	 * @return array<string,mixed>
	 */
	public function discard( int $user, string $id ): array {
		$data = $this->load( $user, $id );
		// Taken by a source, or given up already: the password is not this connection's any more.
		if ( null === $data || ! delete_transient( self::KEY . $id ) ) {
			return array( 'state' => 'ok' );
		}
		if ( 'waiting' === $data['state'] ) {
			// Access may have been granted and not yet collected.
			$granted = $this->login()->poll( $data['poll_endpoint'], $data['poll_token'] );
			if ( 'granted' === $granted['state'] ) {
				$this->login()->revoke( $granted['server'], $granted['login'], $granted['password'] );
			}
		} elseif ( 'granted' === $data['state'] ) {
			$this->login()->revoke( $data['server'], $data['login'], $data['password'] );
		} elseif ( 'nextcloud' === $data['service'] ) {
			$this->revoke( $data['root'], $data['login'], $data['password'] );
		}
		return array( 'state' => 'ok' );
	}

	/**
	 * Take the account of a connection for a source, just before the source is written.
	 *
	 * The connection is gone from here on. Nobody can use it a second time, and giving it up, as a screen
	 * does that never got its answer, no longer withdraws the password that the source has.
	 *
	 * @param int    $user Acting user.
	 * @param string $id   Connection id.
	 * @return array<string,mixed> As account().
	 */
	public function take( int $user, string $id ): array {
		$held = $this->account( $user, $id );
		return 'ok' === $held['state'] && ! delete_transient( self::KEY . $id ) ? self::error( 'connection_expired' ) : $held;
	}

	/**
	 * Put back a connection whose source was not written after all.
	 *
	 * @param int                 $user    Acting user.
	 * @param string              $id      Connection id.
	 * @param array<string,mixed> $account From take().
	 */
	public function give_back( int $user, string $id, array $account ): void {
		$data = array(
			'state'      => 'connected',
			'expires_at' => $this->now() + self::LIFETIME,
		) + $account;
		$this->keep( $user, $id, $data );
	}

	/**
	 * Withdraw an app password that Login Flow v2 made. One that no longer works stays as it is.
	 *
	 * @param string $root     Files root of the account.
	 * @param string $login    Login name.
	 * @param string $password App password.
	 */
	public function revoke( string $root, string $login, #[\SensitiveParameter] string $password ): void {
		$server = strstr( $root, '/remote.php/dav/', true );
		if ( false !== $server ) {
			$this->login()->revoke( $server, $login, $password );
		}
	}

	/**
	 * What a person is told about a refusal, for the screen and the command line alike.
	 *
	 * @param string $code Code of this class or of a connected source.
	 * @return array{status:int,message:string}|null Null for a code that is not explained here.
	 */
	public static function explain( string $code ): ?array {
		$sentences = array(
			'connection_incomplete'          => array( 400, __( 'Give the address of the server. For a server other than a Nextcloud, give the login name and an app password as well.', 'free-library' ) ),
			'connection_no_key'              => array( 409, __( 'Connecting needs a key for the password. Define CARLINA_LIBRARY_SECRETS_KEY in wp-config.php: 32 random bytes in base64, as “openssl rand -base64 32” prints them.', 'free-library' ) ),
			'connection_invalid_key'         => array( 409, __( 'CARLINA_LIBRARY_SECRETS_KEY in wp-config.php is not a usable key. Replace it with 32 random bytes in base64, as “openssl rand -base64 32” prints them.', 'free-library' ) ),
			'connection_no_curl'             => array( 409, __( 'Connecting needs the cURL extension of PHP with TLS support. Ask whoever runs the server to enable it.', 'free-library' ) ),
			'connection_address_invalid'     => array( 400, __( 'This address is not understood. Give it as it appears in the browser, such as https://cloud.example.org.', 'free-library' ) ),
			'connection_not_https'           => array( 400, __( 'The password would travel unprotected. Give an address that begins with https://.', 'free-library' ) ),
			'connection_private_address'     => array( 409, __( 'This address is on a private network. To allow it, add its host name to CARLINA_LIBRARY_ALLOWED_HOSTS in wp-config.php.', 'free-library' ) ),
			'connection_no_answer'           => array( 502, __( 'The server did not answer. Check the address and that the server is up, then try again.', 'free-library' ) ),
			'connection_busy'                => array( 503, __( 'The server is busy or under maintenance. Try again in a few minutes.', 'free-library' ) ),
			'connection_not_nextcloud'       => array( 409, __( 'No Nextcloud answers at this address. For another server, give its WebDAV address with a login name and an app password.', 'free-library' ) ),
			'connection_other_address'       => array( 409, __( 'The server sends the login to another address. Type the address it uses itself, as shown in the browser after you sign in.', 'free-library' ) ),
			'connection_not_webdav'          => array( 409, __( 'No WebDAV folder answers at this address. Copy the WebDAV address from the server’s settings or its documentation.', 'free-library' ) ),
			'connection_credentials_invalid' => array( 400, __( 'The login name or password cannot be used. A login name has no colon; copy both as the server shows them.', 'free-library' ) ),
			'connection_login_refused'       => array( 409, __( 'The server did not accept the login. Check the login name, make a new app password and connect again.', 'free-library' ) ),
			'connection_no_ranges'           => array( 409, __( 'This server cannot send parts of a file, or cannot say whether a file has changed, so the library cannot read from it. Ask its administrator to allow byte ranges and ETags.', 'free-library' ) ),
			'connection_expired'             => array( 410, __( 'The connection has expired. Connect again.', 'free-library' ) ),
			'connection_waiting'             => array( 409, __( 'Access has not been granted yet. Finish signing in on the server’s page first.', 'free-library' ) ),
			'connection_not_kept'            => array( 503, __( 'The connection could not be kept. Connect again; if it goes on, check the server’s error log.', 'free-library' ) ),
			'connection_folder_missing'      => array( 404, __( 'This folder is not on the server. Choose another.', 'free-library' ) ),
			'connection_folder_unreadable'   => array( 409, __( 'The server cannot show this folder. Check that the account may open it, or choose another.', 'free-library' ) ),
			'connection_other_account'       => array( 409, __( 'This is another server or account. Connect with the same one as before, or add it as a new source.', 'free-library' ) ),
			'credential_missing'             => array( 409, __( 'The password of this source can no longer be used. Connect the source again.', 'free-library' ) ),
			'key_unavailable'                => array( 409, __( 'The key that protects the password is missing or has changed. Restore CARLINA_LIBRARY_SECRETS_KEY in wp-config.php, or connect the source again.', 'free-library' ) ),
		);
		return isset( $sentences[ $code ] ) ? array(
			'status'  => $sentences[ $code ][0],
			'message' => $sentences[ $code ][1],
		) : null;
	}

	/**
	 * Find the folder of a granted account, try it and keep it as connected.
	 *
	 * A server that cannot serve the Library loses the password again.
	 *
	 * @param int                 $user Acting user.
	 * @param string              $id   Connection id.
	 * @param array<string,mixed> $data What was granted.
	 * @return array<string,mixed>
	 */
	private function finish( int $user, string $id, array $data ): array {
		$found   = $this->login()->root( $data['server'], $data['login'], $data['password'] );
		$account = array(
			'root'     => $found['root'] ?? '',
			'login'    => $data['login'],
			'password' => $data['password'],
			'service'  => $data['service'],
		);
		$problem = 'ok' === $found['state'] ? $this->try_account( $account ) : self::failure( $found, 'connection_not_nextcloud', 'connection_not_nextcloud' )['code'];
		if ( 'connection_busy' === $problem || 'connection_no_answer' === $problem ) {
			return self::error( $problem );
		}
		if ( null !== $problem ) {
			delete_transient( self::KEY . $id );
			$this->login()->revoke( $data['server'], $data['login'], $data['password'] );
			return self::error( $problem );
		}
		$connected = array(
			'state'      => 'connected',
			'expires_at' => $data['expires_at'],
		) + $account;
		return $this->keep( $user, $id, $connected ) ? self::view( $id, $connected ) : self::error( 'connection_not_kept' );
	}

	/**
	 * Whether a scan and a reader can rely on an account's server.
	 *
	 * @param array<string,mixed> $account `{root, login, password}`.
	 * @return string|null Error code, or null when it serves.
	 */
	private function try_account( array $account ): ?string {
		$client = $this->client( $account );
		$found  = $client->stat( '' );
		if ( 'ok' === $found['state'] ) {
			if ( ! $found['entry']['is_folder'] ) {
				return 'connection_not_webdav';
			}
			$found = $client->probe();
		}
		if ( 'ok' !== $found['state'] ) {
			return self::failure( $found, 'connection_not_webdav', 'connection_not_webdav' )['code'];
		}
		// Null says that there was no file to try.
		return false === $found['ranges'] || false === $found['conditional'] ? 'connection_no_ranges' : null;
	}

	/**
	 * Say why an address may not be asked, since the transport only says that it may not.
	 *
	 * @param string $url URL about to be requested.
	 * @return array<string,mixed>|null Error, or null when it may.
	 */
	private function refused_address( string $url ): ?array {
		require_once dirname( __DIR__ ) . '/core/class-free-library-source-egress.php';
		$admitted = ( $this->ports['egress'] ?? new Free_Library_Source_Egress() )->admit( $url );
		if ( 'ok' === $admitted['state'] ) {
			return null;
		}
		$codes = array(
			'insecure_scheme'    => 'connection_not_https',
			'private_address'    => 'connection_private_address',
			'link_local_address' => 'connection_private_address',
			'unresolved'         => 'connection_no_answer',
		);
		return self::error( $codes[ $admitted['reason'] ] ?? 'connection_address_invalid' );
	}

	/**
	 * The root URL of a WebDAV folder from what a person typed.
	 *
	 * @param string $url Typed address.
	 * @return string|null Scheme, host, port and encoded path ending in `/`; null when it is no such address.
	 */
	private static function dav_root( string $url ): ?string {
		$url = trim( $url );
		if ( '' !== $url && ! str_contains( $url, '://' ) ) {
			$url = 'https://' . $url;
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || ! isset( $parts['scheme'], $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) ) {
			return null;
		}
		$scheme = strtolower( $parts['scheme'] );
		if ( 'https' !== $scheme && 'http' !== $scheme ) {
			return null;
		}
		$port = $parts['port'] ?? null;
		// An address copied from a file manager may hold spaces and accents as they are.
		$path = (string) preg_replace_callback( "/[^A-Za-z0-9\-._~!$&'()*+,;=:@\/%]+/", static fn( array $found ): string => rawurlencode( $found[0] ), $parts['path'] ?? '' );
		return $scheme . '://' . strtolower( $parts['host'] ) . ( null === $port || ( 'https' === $scheme ? 443 : 80 ) === $port ? '' : ':' . $port ) . rtrim( $path, '/' ) . '/';
	}

	/**
	 * Encrypt and keep a connection until it expires.
	 *
	 * @param int                 $user Its owner.
	 * @param string              $id   Connection id.
	 * @param array<string,mixed> $data What to keep.
	 */
	private function keep( int $user, string $id, #[\SensitiveParameter] array $data ): bool {
		$sealed = $this->crypto()->encrypt( (string) wp_json_encode( $data ), ...self::binding( $user, $id ) );
		return 'ok' === $sealed['status'] && set_transient( self::KEY . $id, $sealed, max( 1, $data['expires_at'] - $this->now() ) );
	}

	/**
	 * Open a connection of this user.
	 *
	 * @param int    $user Acting user.
	 * @param string $id   Connection id.
	 * @return array<string,mixed>|null Null when it is unknown, expired or someone else's.
	 */
	private function load( int $user, string $id ): ?array {
		if ( $user < 1 || 1 !== preg_match( '/\A[0-9a-f]{32}\z/', $id ) ) {
			return null;
		}
		$sealed = get_transient( self::KEY . $id );
		if ( ! is_array( $sealed ) ) {
			return null;
		}
		$opened = $this->crypto()->decrypt( $sealed, ...self::binding( $user, $id ) );
		$data   = 'ok' === $opened['status'] ? json_decode( $opened['plaintext'], true ) : null;
		return is_array( $data ) && $data['expires_at'] > $this->now() ? $data : null;
	}

	/**
	 * What the encryption is bound to: the owner and the connection, in the shapes the crypto takes.
	 *
	 * @param int    $user Owner.
	 * @param string $id   Connection id.
	 * @return array{0:string,1:string,2:string,3:string} Scope, UUID, reference and kind.
	 */
	private static function binding( int $user, string $id ): array {
		$uuid = substr_replace( substr_replace( $id, '4', 12, 1 ), '8', 16, 1 );
		return array(
			'user_' . $user,
			(string) preg_replace( '/\A(.{8})(.{4})(.{4})(.{4})(.{12})\z/', '$1-$2-$3-$4-$5', $uuid ),
			'sec_v1_' . $id,
			self::KIND,
		);
	}

	/**
	 * What a screen may know of a connection that is made.
	 *
	 * @param string              $id   Connection id.
	 * @param array<string,mixed> $data Connected data.
	 * @return array<string,mixed>
	 */
	private static function view( string $id, array $data ): array {
		return self::connection(
			$id,
			'connected',
			array(
				'server'  => Free_Library_WebDAV_Configuration_Handler::server( $data ),
				'service' => $data['service'],
			)
		);
	}

	/**
	 * Build the answer about one connection.
	 *
	 * @param string              $id     Connection id.
	 * @param string              $state  waiting, connected or expired.
	 * @param array<string,mixed> $fields Further fields.
	 * @return array<string,mixed>
	 */
	private static function connection( string $id, string $state, array $fields = array() ): array {
		return array(
			'state'      => 'ok',
			'connection' => array(
				'id'    => $id,
				'state' => $state,
			) + $fields,
		);
	}

	/**
	 * The error of a client or login answer that was not ok.
	 *
	 * @param array<string,mixed> $result     Answer.
	 * @param string              $not_found  Code where the thing asked for is not there.
	 * @param string              $unexpected Code where the server answered something else.
	 * @return array{state:'error',code:string}
	 */
	private static function failure( array $result, string $not_found = 'connection_no_answer', string $unexpected = 'connection_no_answer' ): array {
		$codes = array(
			'refused'     => 'connection_login_refused',
			'busy'        => 'connection_busy',
			'unreachable' => 'connection_no_answer',
			'not_found'   => $not_found,
		);
		return self::error( $codes[ $result['state'] ] ?? $unexpected );
	}

	/**
	 * Build an error.
	 *
	 * @param string $code Fixed code.
	 * @return array{state:'error',code:string}
	 */
	private static function error( string $code ): array {
		return array(
			'state' => 'error',
			'code'  => $code,
		);
	}

	/**
	 * The client of an account.
	 *
	 * @param array<string,mixed> $account `{root, login, password}`.
	 */
	private function client( array $account ): Free_Library_WebDAV_Client {
		return new Free_Library_WebDAV_Client( $account['root'], $account['login'], $account['password'], $this->http() );
	}

	/** Nextcloud's login and account calls. */
	private function login(): Free_Library_Nextcloud_Login {
		return new Free_Library_Nextcloud_Login( $this->http() );
	}

	/** Resolve the transport port. */
	private function http(): Free_Library_Source_HTTP_Port {
		$this->ports['http'] ??= Free_Library_Source_Composition::http();
		return $this->ports['http'];
	}

	/** Resolve the crypto port. */
	private function crypto(): Free_Library_Source_Secret_Crypto {
		$this->ports['crypto'] ??= Free_Library_Source_Composition::secret_crypto();
		return $this->ports['crypto'];
	}

	/** Unix seconds. */
	private function now(): int {
		return (int) call_user_func( $this->ports['clock'] ?? 'time' );
	}
}
