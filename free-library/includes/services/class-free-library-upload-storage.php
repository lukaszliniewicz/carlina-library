<?php
/**
 * Where new uploads are stored, and the bucket or the Nextcloud that is one of the places (ADR-0200, ADR-0230).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-free-library-bucket-storage.php';
require_once __DIR__ . '/class-free-library-file-store.php';

/**
 * What the screen for storage reads and asks. The answers name the bucket, so
 * the callers are for administrators. No answer holds the secret.
 *
 * There is one place outside this server besides Google Drive. Its files are
 * told apart by no more than that, so `bucket` stands for it in what is stored,
 * and only here is it `bucket` or `nextcloud`.
 */
final class Free_Library_Upload_Storage {
	/**
	 * Precomposed ports by name: bucket, drive, connections, sources.
	 *
	 * @var array<string,object>
	 */
	private $ports;

	/**
	 * What became of the app password of a Nextcloud that was let go: `withdrawn`, or `left` when the server did not
	 * confirm it. Null when there was none to withdraw.
	 *
	 * @var string|null
	 */
	private ?string $app_password = null;

	/**
	 * Capture optional precomposed ports.
	 *
	 * @param array<string,object> $ports Port overrides.
	 */
	public function __construct( array $ports = array() ) {
		$this->ports = $ports;
	}

	/** What became of the app password that the last change let go: `withdrawn`, `left` or null. */
	public function app_password(): ?string {
		return $this->app_password;
	}

	/**
	 * Withdraw the app password of a Nextcloud that is not used any more.
	 *
	 * @param array{root:string,login:string,password:string}|null $login As Free_Library_Bucket_Storage::login() gave it.
	 */
	private function let_go( #[\SensitiveParameter] ?array $login ): void {
		if ( null === $login ) {
			return;
		}
		try {
			$withdrawn = $this->connections()->revoke( $login['root'], $login['login'], $login['password'] );
		} catch ( Throwable $exception ) {
			$withdrawn = false;
		}
		$this->app_password = $withdrawn ? 'withdrawn' : 'left';
	}

	/**
	 * The places, the one elsewhere and whether one can be connected.
	 *
	 * @return array<string,mixed>
	 * @throws RuntimeException When the database could not be read.
	 */
	public function view(): array {
		$drive   = $this->drive();
		$kind    = $this->bucket()->kind();
		$reasons = array(
			'server'       => null,
			'google_drive' => $drive && $drive->is_authorized() ? null : __( 'Google Drive is not connected.', 'free-library' ),
			'bucket'       => $this->why_not( 'bucket' ),
			'nextcloud'    => $this->why_not( 'nextcloud' ),
		);
		$choices  = array();
		foreach ( $reasons as $id => $why_not ) {
			$choices[] = array(
				'id'      => $id,
				'usable'  => null === $why_not,
				'why_not' => $why_not,
			);
		}
		$settings = $this->bucket()->public_settings();
		if ( null !== $settings ) {
			unset( $settings['addressing'], $settings['kind'] );
			list( $settings['files'], $settings['bytes'] ) = $this->lying_there();
		}
		$destination = $this->file_store()->destination();
		return array(
			'destination' => 'bucket' === $destination ? $kind : $destination,
			'choices'     => $choices,
			'bucket'      => 'bucket' === $kind ? $settings : null,
			'nextcloud'   => 'nextcloud' === $kind ? $settings : null,
			// Connecting needs what connecting a source needs.
			'connect'     => $this->connections()->readiness(),
		);
	}

	/**
	 * Why new files cannot go to a bucket or a Nextcloud.
	 *
	 * @param 'bucket'|'nextcloud' $place Place.
	 */
	private function why_not( string $place ): ?string {
		$kind = $this->bucket()->kind();
		if ( '' !== $kind && $place !== $kind ) {
			return 'nextcloud' === $place
				? __( 'The library uses either a bucket or a Nextcloud, and a bucket is connected.', 'free-library' )
				: __( 'The library uses either a bucket or a Nextcloud, and a Nextcloud is connected.', 'free-library' );
		}
		$unusable = $this->bucket()->unusable();
		return '' === $unusable ? null : self::sentence( $unusable, '', $place );
	}

	/**
	 * Choose where new uploads go. The old switch for Drive is kept in step.
	 *
	 * @param string $destination `server`, `google_drive`, `bucket` or `nextcloud`.
	 * @return true|WP_Error
	 */
	public function choose( string $destination ) {
		if ( ! in_array( $destination, array( 'server', 'google_drive', 'bucket', 'nextcloud' ), true ) ) {
			return new WP_Error( 'storage_invalid_request', __( 'The request is incomplete or a value in it is not valid. Check what you typed.', 'free-library' ), array( 'status' => 400 ) );
		}
		if ( 'bucket' === $destination || 'nextcloud' === $destination ) {
			$unusable = $this->bucket()->kind() === $destination ? $this->bucket()->unusable() : 'bucket_not_set';
			if ( '' !== $unusable ) {
				return self::refusal( $unusable, '', $destination );
			}
			$destination = 'bucket';
		}
		$drive = $this->drive();
		if ( 'google_drive' === $destination && ! ( $drive && $drive->is_authorized() ) ) {
			return new WP_Error( 'storage_drive_not_connected', __( 'Google Drive is not connected.', 'free-library' ), array( 'status' => 409 ) );
		}
		update_option( 'free_library_upload_storage', $destination );
		update_option( 'free_library_gdrive_only_uploads', 'google_drive' === $destination ? '1' : '0' );
		self::changed();
		if ( get_option( 'free_library_upload_storage' ) !== $destination || (bool) get_option( 'free_library_gdrive_only_uploads' ) !== ( 'google_drive' === $destination ) ) {
			return new WP_Error( 'storage_not_saved', __( 'Settings could not be saved completely. Reload and try again.', 'free-library' ), array( 'status' => 500 ) );
		}
		return true;
	}

	/**
	 * Try a bucket and keep it. The region and the way of addressing are found out.
	 *
	 * @param array<string,string> $settings `address`, `region`, `bucket`, `folder` and `access_key`.
	 * @param string               $secret   Secret access key.
	 * @return true|WP_Error
	 */
	public function connect( array $settings, #[\SensitiveParameter] string $secret ) {
		$this->app_password = null;
		$asked              = $settings['region'] ?? '';
		$settings['region'] = '' === $asked ? 'us-east-1' : $asked;
		$there              = fn(): bool => $this->files_there();
		$before             = $this->bucket()->login();
		$result             = $this->try_both( $settings, $secret, $there );
		if ( '' === $asked && 'bucket_wrong_region' === ( $result['code'] ?? '' ) && isset( $result['region'] ) ) {
			$settings['region'] = $result['region'];
			// Amazon answers a bucket only at the address of its own region.
			$settings['address'] = (string) preg_replace( '~(^|//)s3(\.[a-z0-9-]+)?\.amazonaws\.com(?=:|/|\z)~', '${1}s3.' . $result['region'] . '.amazonaws.com', trim( (string) ( $settings['address'] ?? '' ) ) );
			$result              = $this->try_both( $settings, $secret, $there );
		}
		if ( 'ok' !== $result['state'] ) {
			return self::refusal( (string) $result['code'], (string) ( $result['region'] ?? '' ) );
		}
		// A page that was left open can put a bucket in the place of an empty Nextcloud.
		$this->let_go( $before );
		self::changed();
		return true;
	}

	/**
	 * Try a folder in a Nextcloud and keep it. The connection is made as for a source.
	 *
	 * @param int         $user       Acting user.
	 * @param string      $connection Id of a connection of theirs.
	 * @param string|null $folder     Folder in which the Library makes its own; null for a new password to the present one.
	 * @return true|WP_Error
	 */
	public function connect_nextcloud( int $user, string $connection, ?string $folder ) {
		$this->app_password = null;
		// Taken before it is tried: the password is the storage's from here on, and giving up the connection does not withdraw it any more.
		$held    = $this->connections()->take( $user, $connection );
		$account = $held['account'] ?? array();
		if ( 'ok' !== $held['state'] ) {
			return $this->connection_refusal( (string) $held['code'] );
		}
		if ( ! isset( $account['root'], $account['login'], $account['password'], $account['service'] ) ) {
			$this->connections()->give_back( $user, $connection, $account );
			return $this->connection_refusal( 'connection_not_nextcloud' );
		}
		$before = $this->bucket()->login();
		$result = $this->bucket()->configure_nextcloud( $account, $folder, fn(): bool => $this->files_there(), fn( array $given ): ?string => $this->why_not_there( $given ) );
		if ( 'ok' !== $result['state'] ) {
			$this->connections()->give_back( $user, $connection, $account );
			return self::refusal( (string) $result['code'], '', 'nextcloud' );
		}
		if ( null !== $before && $before['password'] !== $account['password'] ) {
			$this->let_go( $before );
		}
		self::changed();
		return true;
	}

	/**
	 * What the service of connections says of a code.
	 *
	 * @param string $code Code of that service.
	 */
	private function connection_refusal( string $code ): WP_Error {
		$said = Free_Library_Source_Connections::explain( $code ) ?? array(
			'status'  => 409,
			'message' => __( 'The connection has expired. Connect again.', 'free-library' ),
		);
		return new WP_Error( $code, $said['message'], array( 'status' => $said['status'] ) );
	}

	/**
	 * Take the bucket or the Nextcloud out of the settings. Refused while files lie in it.
	 *
	 * @return true|WP_Error
	 */
	public function disconnect() {
		$this->app_password = null;

		$files  = null;
		$kind   = $this->bucket()->kind();
		$login  = $this->bucket()->login();
		$result = $this->bucket()->forget(
			function () use ( &$files ): bool {
				try {
					$files = $this->lying_there()[0];
				} catch ( RuntimeException $error ) {
					return true;
				}
				return $files > 0;
			}
		);
		if ( 'ok' !== $result['state'] ) {
			if ( 'bucket_in_use' === $result['code'] && null !== $files ) {
				$message = 'nextcloud' === $kind
					/* translators: %d: number of files. */
					? sprintf( _n( '%d file lies in the Nextcloud, so it stays connected. Move or delete it first.', '%d files lie in the Nextcloud, so it stays connected. Move or delete them first.', $files, 'free-library' ), $files )
					/* translators: %d: number of files. */
					: sprintf( _n( '%d file lies in the bucket, so it stays connected. Move or delete it first.', '%d files lie in the bucket, so it stays connected. Move or delete them first.', $files, 'free-library' ), $files );
				return new WP_Error(
					'bucket_in_use',
					$message,
					array(
						'status' => 409,
						'files'  => $files,
					)
				);
			}
			return self::refusal( (string) $result['code'], '', 'nextcloud' === $kind ? 'nextcloud' : 'bucket' );
		}
		$this->let_go( $login );
		if ( 'bucket' === Free_Library_File_Store::chosen() ) {
			delete_option( 'free_library_upload_storage' );
		}
		self::changed();
		return true;
	}

	/** Whether files lie in the bucket. When that cannot be told, they do. */
	private function files_there(): bool {
		try {
			return $this->lying_there()[0] > 0;
		} catch ( RuntimeException $error ) {
			return true;
		}
	}

	/**
	 * The files of the bucket: those the last look saw, and those that versions
	 * name, uploads that nobody has saved included.
	 *
	 * @return array{0:int,1:int} Number, and the bytes of those whose size is known.
	 * @throws RuntimeException When the database could not be read.
	 */
	private function lying_there(): array {
		global $wpdb;
		$files = array();
		$gone  = array();
		foreach ( Free_Library_Stored_Files_Table::rows( "SELECT file_key, size_bytes, state FROM %i WHERE storage = 'bucket' AND is_folder = 0", Free_Library_Stored_Files_Table::name( 'stored_files' ) ) as $row ) {
			if ( in_array( $row['state'], array( 'present', 'going', 'leaving' ), true ) ) {
				$files[ (string) $row['file_key'] ] = (int) $row['size_bytes'];
			} else {
				$gone[ (string) $row['file_key'] ] = true;
			}
		}
		foreach ( Free_Library_Stored_Files_Table::rows( 'SELECT source_value FROM %i WHERE source_value LIKE %s', Free_Library_Stored_Files_Table::name( 'item_versions' ), $wpdb->esc_like( Free_Library_Bucket_Storage::SCHEME ) . '%' ) as $row ) {
			$key = (string) $row['source_value'];
			if ( ! isset( $gone[ $key ] ) ) {
				$files[ $key ] = $files[ $key ] ?? 0;
			}
		}
		return array( count( $files ), array_sum( $files ) );
	}

	/**
	 * Try the bucket in the path, and in front of the host where only that may help.
	 *
	 * @param array<string,string> $settings Settings without the addressing.
	 * @param string               $secret   Secret access key.
	 * @param callable             $there    Says whether files lie in the bucket that is set.
	 * @return array<string,mixed> Answer of the storage.
	 */
	private function try_both( array $settings, #[\SensitiveParameter] string $secret, callable $there ): array {
		$first = $this->bucket()->configure( array( 'addressing' => 'path' ) + $settings, $secret, $there, fn( array $given ): ?string => $this->why_not_there( $given ) );
		if ( ! in_array( $first['code'] ?? '', array( 'bucket_list_failed', 'bucket_write_failed', 'bucket_read_failed', 'bucket_missing' ), true ) ) {
			return $first;
		}
		$other = $this->bucket()->configure( array( 'addressing' => 'virtual' ) + $settings, $secret, $there, fn( array $given ): ?string => $this->why_not_there( $given ) );
		return 'ok' === $other['state'] ? $other : $first;
	}

	/**
	 * Why the Library cannot keep its files in a new place: a source would find them there a second time.
	 *
	 * @param array<string,string> $given Settings of the place.
	 * @return string|null Code, or null when no source is in the way.
	 */
	private function why_not_there( array $given ): ?string {
		$place = Free_Library_Bucket_Storage::as_source( $given );
		$found = $this->sources()->source_at( $place['type'], $place['configuration'] );
		if ( 'ok' !== $found['state'] ) {
			return 'bucket_sources_unknown';
		}
		return null === $found['label'] ? null : 'bucket_in_source';
	}

	/**
	 * A refusal with its sentence.
	 *
	 * @param string $code   Code of the storage.
	 * @param string $region Region the server named.
	 * @param string $place  `bucket` or `nextcloud`.
	 */
	private static function refusal( string $code, string $region = '', string $place = 'bucket' ): WP_Error {
		$statuses = array(
			'bucket_no_answer' => 502,
			'bucket_busy'      => 503,
			'bucket_not_kept'  => 503,
		);
		$status   = $statuses[ $code ] ?? ( str_ends_with( $code, '_invalid' ) ? 400 : 409 );
		return new WP_Error( $code, self::sentence( $code, $region, $place ), array( 'status' => $status ) );
	}

	/**
	 * A sentence for why a Nextcloud is not taken or cannot be used.
	 *
	 * @param string $code Code of the storage.
	 */
	private static function nextcloud_sentence( string $code ): string {
		$reasons = array(
			'bucket_no_key'            => __( 'A Nextcloud needs a key to encrypt its password. Define CARLINA_LIBRARY_SECRETS_KEY in wp-config.php.', 'free-library' ),
			'bucket_not_set'           => __( 'No Nextcloud is connected.', 'free-library' ),
			'bucket_secret_unreadable' => __( 'The stored password for the Nextcloud can no longer be read. Restore CARLINA_LIBRARY_SECRETS_KEY in wp-config.php, or connect it again.', 'free-library' ),
			'bucket_address_invalid'   => __( 'This address is not understood. Give it as it appears in the browser, such as https://cloud.example.org.', 'free-library' ),
			'bucket_not_https'         => __( 'The password would travel unprotected. Give an address that begins with https://.', 'free-library' ),
			'bucket_private_address'   => __( 'This address is on a private network. To allow it, add its host name to CARLINA_LIBRARY_ALLOWED_HOSTS in wp-config.php.', 'free-library' ),
			'bucket_folder_invalid'    => __( 'This folder name cannot be used.', 'free-library' ),
			'bucket_login'             => __( 'The server did not accept the login. Connect it again.', 'free-library' ),
			'bucket_full'              => __( 'There is no room left in this account. Make room, or have its limit raised.', 'free-library' ),
			'bucket_too_large'         => __( 'The server does not take a file of this size. Ask its administrator to raise the limit for uploads.', 'free-library' ),
			'bucket_busy'              => __( 'The server is busy or under maintenance. Try again in a few minutes.', 'free-library' ),
			'bucket_no_answer'         => __( 'The server did not answer. Check that it is up, then try again.', 'free-library' ),
			'bucket_no_pinning'        => __( 'Connecting needs the cURL extension of PHP with TLS support. Ask whoever runs the server to enable it.', 'free-library' ),
			'bucket_not_found'         => __( 'This folder is not on the server. Choose another.', 'free-library' ),
			'bucket_list_failed'       => __( 'The library may not see what is in this folder. Choose another, or change its permissions.', 'free-library' ),
			'bucket_write_failed'      => __( 'The library could not write a trial file into this folder. Choose one in which the account may make files.', 'free-library' ),
			'bucket_size_wrong'        => __( 'The server did not keep the whole file. Try again; if it goes on, ask its administrator.', 'free-library' ),
			'bucket_read_failed'       => __( 'The library could not read back its trial file. Try again; if it goes on, ask the server’s administrator.', 'free-library' ),
			'bucket_range_failed'      => __( 'This server cannot send parts of a file, or does not check whether a file has changed, so the library cannot use it.', 'free-library' ),
			'bucket_delete_failed'     => __( 'The library could not delete its trial file. Choose a folder in which the account may delete files.', 'free-library' ),
			'bucket_public'            => __( 'This server hands the file to anyone who asks. Choose a folder that is not open to everybody.', 'free-library' ),
			'bucket_strangers_unknown' => __( 'The library could not find out whether the folder is private. Try again.', 'free-library' ),
			'bucket_no_temporary_file' => __( 'This server could not make a temporary file for the trial.', 'free-library' ),
			'bucket_not_kept'          => __( 'The settings could not be saved. Try again; if it goes on, check the server’s error log.', 'free-library' ),
			'bucket_in_use'            => __( 'Files of the library lie in the present place, so another cannot be set. Move them to this server first.', 'free-library' ),
			'bucket_not_empty'         => __( 'There are files in the folder “Carlina Library” here that this library does not know, perhaps those of another one. Choose another folder, so that neither can delete the files of the other.', 'free-library' ),
			'bucket_in_source'         => __( 'A source reads this folder, and would find the library’s own files there a second time. Choose a folder outside that source.', 'free-library' ),
			'bucket_sources_unknown'   => __( 'The sources could not be read, so it is not certain that none of them reads this folder. Try again.', 'free-library' ),
		);
		return $reasons[ $code ] ?? __( 'The Nextcloud could not be used. Try again; if it goes on, check the server’s error log.', 'free-library' );
	}

	/**
	 * A sentence for why a bucket or a Nextcloud is not taken or cannot be used.
	 *
	 * @param string $code   Code of the storage.
	 * @param string $region Region the server named.
	 * @param string $place  `bucket` or `nextcloud`.
	 */
	public static function sentence( string $code, string $region = '', string $place = 'bucket' ): string {
		if ( 'nextcloud' === $place ) {
			return self::nextcloud_sentence( $code );
		}
		if ( 'bucket_wrong_region' === $code && '' !== $region ) {
			/* translators: %s: name of a region. */
			return sprintf( __( 'The bucket is in the region %s. Give that region.', 'free-library' ), $region );
		}
		$reasons = array(
			'bucket_no_key'             => __( 'A bucket needs a key to encrypt its secret. Define CARLINA_LIBRARY_SECRETS_KEY in wp-config.php.', 'free-library' ),
			'bucket_not_set'            => __( 'No bucket is connected.', 'free-library' ),
			'bucket_secret_unreadable'  => __( 'The stored secret of the bucket can no longer be read. Restore CARLINA_LIBRARY_SECRETS_KEY in wp-config.php, or connect the bucket again.', 'free-library' ),
			'bucket_address_invalid'    => __( 'This address is not understood. Give the address of the storage as your provider names it, such as https://s3.eu-central-1.amazonaws.com.', 'free-library' ),
			'bucket_not_https'          => __( 'The key would travel unprotected. Give an address that begins with https://.', 'free-library' ),
			'bucket_private_address'    => __( 'This address is on a private network. To allow it, add its host name to CARLINA_LIBRARY_ALLOWED_HOSTS in wp-config.php.', 'free-library' ),
			'bucket_region_invalid'     => __( 'This is not the name of a region. Give it as your provider names it, such as eu-central-1, or leave it out.', 'free-library' ),
			'bucket_name_invalid'       => __( 'This is not the name of a bucket. Give it as your provider shows it: small letters, digits, dots and hyphens.', 'free-library' ),
			'bucket_addressing_invalid' => __( 'The bucket cannot be addressed at this address. Check the address and the name.', 'free-library' ),
			'bucket_folder_invalid'     => __( 'This folder name cannot be used.', 'free-library' ),
			'bucket_keys_invalid'       => __( 'The access key or the secret cannot be used. Copy both as your provider shows them, without spaces.', 'free-library' ),
			'bucket_key_unknown'        => __( 'The storage does not know this access key. Check it, or make a new key.', 'free-library' ),
			'bucket_secret_wrong'       => __( 'The secret does not belong to this access key. Copy it again, or make a new key.', 'free-library' ),
			'bucket_wrong_region'       => __( 'The bucket is in another region than the one asked. Give its region as your provider names it.', 'free-library' ),
			'bucket_missing'            => __( 'There is no bucket of this name at this address. Check the name and the address.', 'free-library' ),
			'bucket_clock_wrong'        => __( 'The storage refuses requests because the clock of this server is wrong. Ask whoever runs the server to set it, then try again.', 'free-library' ),
			'bucket_busy'               => __( 'The storage is busy. Try again in a few minutes.', 'free-library' ),
			'bucket_no_answer'          => __( 'The storage did not answer. Check the address and try again.', 'free-library' ),
			'bucket_no_pinning'         => __( 'Connecting needs the cURL extension of PHP with TLS support. Ask whoever runs the server to enable it.', 'free-library' ),
			'bucket_list_failed'        => __( 'This key may not list the files of the bucket. Allow it to list the bucket and to read, write and delete its files.', 'free-library' ),
			'bucket_write_failed'       => __( 'The library could not write a trial file into the bucket. Check that the key may write there.', 'free-library' ),
			'bucket_read_failed'        => __( 'The library could not read back its trial file. Check that the key may read the files of the bucket.', 'free-library' ),
			'bucket_range_failed'       => __( 'This storage cannot send parts of a file, or does not check whether a file has changed, so the library cannot use it.', 'free-library' ),
			'bucket_delete_failed'      => __( 'The library could not delete its trial file. Check that the key may delete files.', 'free-library' ),
			'bucket_public'             => __( 'This bucket hands its files to anyone who asks. Make it private, then connect it again.', 'free-library' ),
			'bucket_strangers_unknown'  => __( 'The library could not find out whether the bucket is private. Try again; if it goes on, check the bucket’s settings.', 'free-library' ),
			'bucket_no_temporary_file'  => __( 'This server could not make a temporary file for the trial.', 'free-library' ),
			'bucket_not_kept'           => __( 'The settings could not be saved. Try again; if it goes on, check the server’s error log.', 'free-library' ),
			'bucket_in_use'             => __( 'Files of the library lie in the present place, so another cannot be set. Move them to this server first.', 'free-library' ),
			'bucket_not_empty'          => __( 'There are files here that this library does not know, perhaps those of another one. Give a folder of its own, so that neither can delete the files of the other.', 'free-library' ),
			'bucket_in_source'          => __( 'A source reads this folder, and would find the library’s own files there a second time. Choose a folder outside that source.', 'free-library' ),
			'bucket_sources_unknown'    => __( 'The sources could not be read, so it is not certain that none of them reads this folder. Try again.', 'free-library' ),
		);
		return $reasons[ $code ] ?? __( 'The bucket could not be used. Try again; if it goes on, check the server’s error log.', 'free-library' );
	}

	/** What the public pages were told about storage may have changed. */
	private static function changed(): void {
		if ( function_exists( 'free_library_bump_public_cache_version' ) ) {
			free_library_bump_public_cache_version();
		}
	}

	/** The bucket storage. */
	private function bucket(): object {
		$this->ports['bucket'] ??= new Free_Library_Bucket_Storage();
		return $this->ports['bucket'];
	}

	/** The store, which knows where uploads go. */
	private function file_store(): Free_Library_File_Store {
		return new Free_Library_File_Store( $this->drive(), $this->bucket() );
	}

	/** The Drive client, when the plugin has one. */
	private function drive(): ?object {
		if ( ! isset( $this->ports['drive'] ) && class_exists( 'Free_Library_Google_Drive_API' ) ) {
			$this->ports['drive'] = Free_Library_Google_Drive_API::instance();
		}
		return $this->ports['drive'] ?? null;
	}

	/** Resolve the service of the sources, which knows what each one reads. */
	private function sources(): object {
		if ( ! isset( $this->ports['sources'] ) ) {
			require_once __DIR__ . '/class-free-library-source-service.php';
			$this->ports['sources'] = new Free_Library_Source_Service();
		}
		return $this->ports['sources'];
	}

	/** Resolve the service that connects to other servers, and says what that needs. */
	private function connections(): object {
		if ( ! isset( $this->ports['connections'] ) ) {
			require_once __DIR__ . '/class-free-library-source-connections.php';
			$this->ports['connections'] = new Free_Library_Source_Connections();
		}
		return $this->ports['connections'];
	}
}
