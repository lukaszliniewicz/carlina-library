<?php
/**
 * Connections to a Nextcloud, another WebDAV server, a bucket or Google Drive that are being made.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-source-composition.php';
require_once dirname( __DIR__ ) . '/core/class-free-library-webdav-configuration-handler.php';
require_once dirname( __DIR__ ) . '/core/class-free-library-webdav-client.php';
require_once dirname( __DIR__ ) . '/core/class-free-library-s3-configuration-handler.php';
require_once dirname( __DIR__ ) . '/core/class-free-library-s3-client.php';
require_once dirname( __DIR__ ) . '/core/class-free-library-drive-configuration-handler.php';
require_once __DIR__ . '/class-free-library-nextcloud-login.php';

/**
 * Keeps a connection for twenty minutes, for the person who started it, until it becomes a source or is forgotten.
 *
 * What is kept holds a password, a secret key or a login token, so it is encrypted with the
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
	/** Most pages of a bucket's listing read for one folder, so that many files do not hold up the screen. */
	const FOLDER_PAGES = 5;
	/** Hosts whose name says the region (ADR-0189). */
	const REGION_HOSTS = array(
		'/\As3\.([a-z0-9-]+)\.(?:amazonaws\.com|backblazeb2\.com|wasabisys\.com|scw\.cloud)\z/',
		'/\A([a-z0-9]+)\.your-objectstorage\.com\z/',
	);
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
	 * Connect a bucket with an access key, and try it at once.
	 *
	 * Region and addressing are found out: nobody is asked what the address or an answer of the storage says.
	 *
	 * @param int    $user       Acting user.
	 * @param string $url        Address as typed; the bucket may be in front of the host or after it.
	 * @param string $bucket     Bucket.
	 * @param string $access_key Access key id.
	 * @param string $secret     Secret access key.
	 * @param string $region     Region, or empty to find it out.
	 * @return array<string,mixed> `connection`: `{id, state: connected, server, service: s3, bucket}`.
	 */
	public function connect_bucket( int $user, string $url, string $bucket, #[\SensitiveParameter] string $access_key, #[\SensitiveParameter] string $secret, string $region = '' ): array {
		$ready = $this->readiness();
		if ( ! $ready['ready'] ) {
			return self::error( 'connection_' . $ready['reason'] );
		}
		if ( 1 !== preg_match( '/\A[A-Za-z0-9._~+=@-]{1,128}\z/', $access_key ) || 1 !== preg_match( '/\A[\x21-\x7e]{1,256}\z/', $secret ) ) {
			return self::error( 'connection_keys_invalid' );
		}
		if ( '' !== $region && 1 !== preg_match( '/\A[A-Za-z0-9_-]{1,64}\z/', $region ) ) {
			return self::error( 'connection_region_invalid' );
		}
		try {
			Free_Library_S3_Client::place( 'https://storage.invalid', 'us-east-1', $bucket, 'path' );
		} catch ( InvalidArgumentException $exception ) {
			return self::error( 'connection_bucket_name_invalid' );
		}
		$endpoint = self::endpoint( $url, $bucket );
		if ( null === $endpoint ) {
			return self::error( 'connection_bucket_address_invalid' );
		}
		$refused = $this->refused_address( $endpoint . '/' );
		if ( null !== $refused ) {
			return $refused;
		}
		$host = (string) wp_parse_url( $endpoint, PHP_URL_HOST );
		foreach ( '' === $region ? self::REGION_HOSTS : array() as $pattern ) {
			if ( 1 === preg_match( $pattern, $host, $found ) ) {
				$region = $found[1];
				break;
			}
		}
		$account = array(
			'service'    => 's3',
			'endpoint'   => $endpoint,
			'region'     => '' === $region ? 'us-east-1' : $region,
			'bucket'     => $bucket,
			'addressing' => 'path',
			'access_key' => $access_key,
			'secret'     => $secret,
		);

		list( $account, $problem ) = $this->try_addressings( $account );
		if ( 'wrong_region' === ( $problem['state'] ?? null ) && isset( $problem['region'] ) ) {
			$account['region']     = $problem['region'];
			$account['addressing'] = 'path';
			// Amazon answers a bucket only at the address of its own region.
			$account['endpoint'] = (string) preg_replace( '~//s3(\.[a-z0-9-]+)?\.amazonaws\.com(?=:|\z)~', '//s3.' . $problem['region'] . '.amazonaws.com', $account['endpoint'] );
			$refused             = $this->refused_address( $account['endpoint'] . '/' );
			if ( null !== $refused ) {
				return $refused;
			}
			list( $account, $problem ) = $this->try_addressings( $account );
		}
		if ( null !== $problem ) {
			return self::error( self::bucket_code( $problem ) );
		}
		$id   = bin2hex( random_bytes( 16 ) );
		$data = array(
			'state'      => 'connected',
			'expires_at' => $this->now() + self::LIFETIME,
		) + $account;
		return $this->keep( $user, $id, $data ) ? self::view( $id, $data ) : self::error( 'connection_not_kept' );
	}

	/**
	 * Use the Google Drive that the library is connected to. Nothing is asked of the person: that connection is made in the settings.
	 *
	 * @param int $user Acting user.
	 * @return array<string,mixed> `connection`: `{id, state: connected, server, service: gdrive, account}`.
	 */
	public function connect_drive( int $user ): array {
		$ready = $this->readiness();
		if ( ! $ready['ready'] ) {
			return self::error( 'connection_' . $ready['reason'] );
		}
		$found = Free_Library_Source_Composition::drive_client( 'root', $this->http() )->account();
		if ( 'ok' !== $found['state'] ) {
			return self::drive_failure( $found );
		}
		$id   = bin2hex( random_bytes( 16 ) );
		$data = array(
			'state'      => 'connected',
			'expires_at' => $this->now() + self::LIFETIME,
			'service'    => 'gdrive',
			'account'    => $found['account'],
			'root'       => $found['root'],
		);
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
	 * For the source service only: the password or the secret goes to the source's credential and nowhere else.
	 *
	 * @param int    $user Acting user.
	 * @param string $id   Connection id.
	 * @return array<string,mixed> `account`: `{root, login, password, service}`, or for a bucket
	 *                             `{service: s3, endpoint, region, bucket, addressing, access_key, secret}`,
	 *                             or for Google Drive `{service: gdrive, account, root}`.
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
			'account' => array_diff_key( $data, array_flip( array( 'state', 'expires_at' ) ) ),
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
			},
			self::FOLDER_PAGES
		);
		if ( 'ok' !== $listed['state'] ) {
			return self::folder_failure( $account, $listed );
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
			'more'    => count( $names ) > self::FOLDER_LIMIT || ! empty( $listed['more'] ),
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
		$found = $this->client( $account )->stat_folder( (string) $folder );
		if ( 'ok' !== $found['state'] ) {
			return self::folder_failure( $account, $found );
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
	 * @return bool Whether the server confirmed it.
	 */
	public function revoke( string $root, string $login, #[\SensitiveParameter] string $password ): bool {
		$server = strstr( $root, '/remote.php/dav/', true );
		return false !== $server && 'ok' === ( $this->login()->revoke( $server, $login, $password )['state'] ?? null );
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
			'connection_no_key'              => array( 409, __( 'Connecting needs a key to encrypt the stored password or key. Define CARLINA_LIBRARY_SECRETS_KEY in wp-config.php: 32 random bytes in base64, as “openssl rand -base64 32” prints them.', 'free-library' ) ),
			'connection_invalid_key'         => array( 409, __( 'CARLINA_LIBRARY_SECRETS_KEY in wp-config.php is not a usable key. Replace it with 32 random bytes in base64, as “openssl rand -base64 32” prints them.', 'free-library' ) ),
			'connection_no_curl'             => array( 409, __( 'Connecting needs the cURL extension of PHP with TLS support. Ask whoever runs the server to enable it.', 'free-library' ) ),
			'connection_address_invalid'     => array( 400, __( 'This address is not understood. Give it as it appears in the browser, such as https://cloud.example.org.', 'free-library' ) ),
			'connection_not_https'           => array( 400, __( 'The password or key would travel unprotected. Give an address that begins with https://.', 'free-library' ) ),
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
			'connection_drive_off'           => array( 409, __( 'The library is not connected to Google Drive. Connect it in the settings, under “Google account”, and come back.', 'free-library' ) ),
			'connection_drive_refused'       => array( 409, __( 'Google does not let the library look into this Drive. Connect it again in the settings, under “Google account”.', 'free-library' ) ),
			'connection_bucket_incomplete'      => array( 400, __( 'Give the address of the storage, the name of the bucket, the access key and the secret.', 'free-library' ) ),
			'connection_bucket_address_invalid' => array( 400, __( 'This address is not understood. Give the address of the storage as your provider names it, such as https://s3.eu-central-1.amazonaws.com, with nothing after it but the bucket.', 'free-library' ) ),
			'connection_bucket_name_invalid'    => array( 400, __( 'This is not the name of a bucket. Give it as your provider shows it: small letters, digits, dots and hyphens.', 'free-library' ) ),
			'connection_keys_invalid'           => array( 400, __( 'The access key or the secret cannot be used. Copy both as your provider shows them, without spaces.', 'free-library' ) ),
			'connection_region_invalid'         => array( 400, __( 'This is not the name of a region. Give it as your provider names it, such as eu-central-1, or leave it out.', 'free-library' ) ),
			'connection_key_unknown'            => array( 409, __( 'The storage does not know this access key. Check it, or make a new key.', 'free-library' ) ),
			'connection_secret_wrong'           => array( 409, __( 'The secret does not belong to this access key. Copy it again, or make a new key.', 'free-library' ) ),
			'connection_list_denied'            => array( 409, __( 'This key may not list the files of the bucket. Allow it to list the bucket and to read its files.', 'free-library' ) ),
			'connection_read_denied'            => array( 409, __( 'This key may list the files of the bucket but not read them. Allow it to read them as well.', 'free-library' ) ),
			'connection_key_refused'            => array( 409, __( 'The storage refused this key. Check that it is active and may list the bucket and read its files.', 'free-library' ) ),
			'connection_no_bucket'              => array( 404, __( 'There is no bucket of this name at this address. Check the name and the address.', 'free-library' ) ),
			'connection_wrong_region'           => array( 409, __( 'The bucket is in another region than the one asked. Give its region as your provider names it.', 'free-library' ) ),
			'connection_clock_wrong'            => array( 409, __( 'The storage refuses requests because the clock of this server is wrong. Ask whoever runs the server to set it, then try again.', 'free-library' ) ),
			'connection_not_s3'                 => array( 409, __( 'This address does not answer as S3 storage does. Give the address of the S3 service, which your provider’s documentation names.', 'free-library' ) ),
			'connection_bucket_no_ranges'       => array( 409, __( 'This storage cannot send parts of a file, or does not check whether a file has changed, so the library cannot read from it. Use storage that supports byte ranges and If-Match.', 'free-library' ) ),
			'connection_other_bucket'           => array( 409, __( 'This is another storage or bucket. Give a key for the same one as before, or add it as a new source.', 'free-library' ) ),
			'credential_missing'             => array( 409, __( 'The password or key of this source can no longer be used. Connect the source again.', 'free-library' ) ),
			'key_unavailable'                => array( 409, __( 'The key that protects the stored password or key is missing or has changed. Restore CARLINA_LIBRARY_SECRETS_KEY in wp-config.php, or connect the source again.', 'free-library' ) ),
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
		$client = new Free_Library_WebDAV_Client( $account['root'], $account['login'], $account['password'], $this->http() );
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
	 * Try a bucket with the bucket in the path, and in front of the host where only that may help.
	 *
	 * @param array<string,string> $account Account with path addressing.
	 * @return array{0:array<string,string>,1:array<string,mixed>|null} The account as it was answered, and what kept it
	 *                                                                 from being used: an answer of the client, or null.
	 */
	private function try_addressings( array $account ): array {
		$path = $this->try_bucket( $account );
		// A key or secret that is wrong, or may not read, is so however it is asked.
		if ( 'refused' !== ( $path['state'] ?? null ) || in_array( $path['reason'] ?? null, array( 'access_key', 'signature', 'read_denied' ), true ) ) {
			return array( $account, $path );
		}
		$virtual = array( 'addressing' => 'virtual' ) + $account;
		try {
			Free_Library_S3_Client::place( $virtual['endpoint'], $virtual['region'], $virtual['bucket'], 'virtual' );
		} catch ( InvalidArgumentException $exception ) {
			return array( $account, $path );
		}
		if ( null !== $this->refused_address( str_replace( '//', '//' . $virtual['bucket'] . '.', $virtual['endpoint'] ) . '/' ) ) {
			return array( $account, $path );
		}
		$other = $this->try_bucket( $virtual );
		// Where the second way fails too, what the first one said stands, unless it only asked for the second.
		return null === $other || 'refused' === $other['state'] || 'path_style' === ( $path['reason'] ?? null ) ? array( $virtual, $other ) : array( $account, $path );
	}

	/**
	 * Whether a scan and a reader can rely on a bucket.
	 *
	 * @param array<string,string> $account Account.
	 * @return array<string,mixed>|null Answer of the client, `{state: no_ranges}`, or null when it serves.
	 */
	private function try_bucket( array $account ): ?array {
		$found = $this->bucket( $account )->probe();
		if ( 'ok' !== $found['state'] ) {
			return $found;
		}
		// Null says that there was no file to try.
		return false === $found['ranges'] || false === $found['conditional'] ? array( 'state' => 'no_ranges' ) : null;
	}

	/**
	 * The code for what a bucket answered.
	 *
	 * @param array<string,mixed> $result Answer that was not ok.
	 */
	private static function bucket_code( array $result ): string {
		if ( 'refused' === $result['state'] ) {
			$reasons = array(
				'access_key'    => 'connection_key_unknown',
				'signature'     => 'connection_secret_wrong',
				'access_denied' => 'connection_list_denied',
				'read_denied'   => 'connection_read_denied',
			);
			return $reasons[ $result['reason'] ?? '' ] ?? 'connection_key_refused';
		}
		$codes = array(
			'no_ranges'    => 'connection_bucket_no_ranges',
			'no_bucket'    => 'connection_no_bucket',
			'wrong_region' => 'connection_wrong_region',
			'clock_wrong'  => 'connection_clock_wrong',
			'busy'         => 'connection_busy',
			'unreachable'  => 'connection_no_answer',
		);
		return $codes[ $result['state'] ] ?? 'connection_not_s3';
	}

	/**
	 * The error of a folder that could not be looked at.
	 *
	 * @param array<string,mixed> $account Account.
	 * @param array<string,mixed> $result  Answer that was not ok.
	 * @return array{state:'error',code:string}
	 */
	private static function folder_failure( array $account, array $result ): array {
		if ( 'gdrive' === $account['service'] ) {
			return self::drive_failure( $result );
		}
		if ( 's3' !== $account['service'] ) {
			return self::failure( $result, 'connection_folder_missing', 'connection_folder_unreadable' );
		}
		return self::error( 'not_found' === $result['state'] ? 'connection_folder_missing' : self::bucket_code( $result ) );
	}

	/**
	 * The error of an answer of Google Drive that was not ok.
	 *
	 * @param array<string,mixed> $result Answer.
	 * @return array{state:'error',code:string}
	 */
	private static function drive_failure( array $result ): array {
		if ( 'refused' === $result['state'] ) {
			return self::error( 'not_connected' === ( $result['reason'] ?? null ) ? 'connection_drive_off' : 'connection_drive_refused' );
		}
		return self::failure( $result, 'connection_folder_missing', 'connection_no_answer' );
	}

	/**
	 * The origin of a bucket's storage from what a person typed, without the bucket.
	 *
	 * @param string $url    Typed address.
	 * @param string $bucket Bucket, which may stand in front of the host or as the path.
	 * @return string|null Null when it is no such address.
	 */
	private static function endpoint( string $url, string $bucket ): ?string {
		$url = trim( $url );
		if ( '' !== $url && ! str_contains( $url, '://' ) ) {
			$url = 'https://' . $url;
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || ! isset( $parts['scheme'], $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || str_contains( $url, '?' ) || str_contains( $url, '#' ) || ! in_array( trim( $parts['path'] ?? '', '/' ), array( '', $bucket ), true ) ) {
			return null;
		}
		$host = strtolower( $parts['host'] );
		// Two dots must remain, so that s3.example.org stays whole for a bucket named s3. An address that has the bucket
		// as its path does not have it in front too.
		if ( '' === trim( $parts['path'] ?? '', '/' ) && str_starts_with( $host, $bucket . '.' ) && substr_count( substr( $host, strlen( $bucket ) + 1 ), '.' ) >= 2 ) {
			$host = substr( $host, strlen( $bucket ) + 1 );
		}
		try {
			return Free_Library_S3_Client::place( $parts['scheme'] . '://' . $host . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' ), 'us-east-1', $bucket, 'path' )['endpoint'];
		} catch ( InvalidArgumentException $exception ) {
			return null;
		}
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
		if ( 'gdrive' === $data['service'] ) {
			return self::connection(
				$id,
				'connected',
				array(
					'server'  => Free_Library_Drive_Configuration_Handler::SERVER,
					'service' => 'gdrive',
					'account' => $data['account'],
				)
			);
		}
		$bucket = 's3' === $data['service'];
		return self::connection(
			$id,
			'connected',
			array(
				'server'  => $bucket ? Free_Library_S3_Configuration_Handler::server( $data ) : Free_Library_WebDAV_Configuration_Handler::server( $data ),
				'service' => $data['service'],
			) + ( $bucket ? array( 'bucket' => $data['bucket'] ) : array() )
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
	 * @param array<string,mixed> $account Account of any kind.
	 */
	private function client( array $account ): Free_Library_Remote_Source_Client {
		if ( 's3' === ( $account['service'] ?? null ) ) {
			return $this->bucket( $account );
		}
		if ( 'gdrive' === ( $account['service'] ?? null ) ) {
			return Free_Library_Source_Composition::drive_client( $account['root'], $this->http() );
		}
		return new Free_Library_WebDAV_Client( $account['root'], $account['login'], $account['password'], $this->http() );
	}

	/**
	 * The client of a bucket's account.
	 *
	 * @param array<string,mixed> $account Account of a bucket.
	 */
	private function bucket( array $account ): Free_Library_S3_Client {
		return new Free_Library_S3_Client( $account['endpoint'], $account['region'], $account['bucket'], $account['addressing'], $account['access_key'], $account['secret'], $this->http() );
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
