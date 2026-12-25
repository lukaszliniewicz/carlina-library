<?php
/**
 * Where new uploads are stored, and the bucket that is one of the places (ADR-0200).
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
 */
final class Free_Library_Upload_Storage {
	/**
	 * Precomposed ports by name: bucket, drive, connections.
	 *
	 * @var array<string,object>
	 */
	private $ports;

	/**
	 * Capture optional precomposed ports.
	 *
	 * @param array<string,object> $ports Port overrides.
	 */
	public function __construct( array $ports = array() ) {
		$this->ports = $ports;
	}

	/**
	 * The places, the bucket and whether one can be connected.
	 *
	 * @return array<string,mixed>
	 * @throws RuntimeException When the database could not be read.
	 */
	public function view(): array {
		$drive    = $this->drive();
		$unusable = $this->bucket()->unusable();
		$reasons  = array(
			'server'       => null,
			'google_drive' => $drive && $drive->is_authorized() ? null : __( 'Google Drive is not connected.', 'free-library' ),
			'bucket'       => '' === $unusable ? null : self::sentence( $unusable ),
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
			unset( $settings['addressing'] );
			list( $settings['files'], $settings['bytes'] ) = $this->lying_there();
		}
		return array(
			'destination' => $this->file_store()->destination(),
			'choices'     => $choices,
			'bucket'      => $settings,
			// Connecting needs what connecting a source needs.
			'connect'     => $this->connections()->readiness(),
		);
	}

	/**
	 * Choose where new uploads go. The old switch for Drive is kept in step.
	 *
	 * @param string $destination `server`, `google_drive` or `bucket`.
	 * @return true|WP_Error
	 */
	public function choose( string $destination ) {
		if ( ! in_array( $destination, array( 'server', 'google_drive', 'bucket' ), true ) ) {
			return new WP_Error( 'storage_invalid_request', __( 'The request is incomplete or a value in it is not valid. Check what you typed.', 'free-library' ), array( 'status' => 400 ) );
		}
		if ( 'bucket' === $destination ) {
			$unusable = $this->bucket()->unusable();
			if ( '' !== $unusable ) {
				return self::refusal( $unusable );
			}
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
		$asked              = $settings['region'] ?? '';
		$settings['region'] = '' === $asked ? 'us-east-1' : $asked;
		$there              = fn(): bool => $this->files_there();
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
		self::changed();
		return true;
	}

	/**
	 * Take the bucket out of the settings. Refused while files lie in it.
	 *
	 * @return true|WP_Error
	 */
	public function disconnect() {
		$files  = null;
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
				/* translators: %d: number of files. */
				$message = sprintf( _n( '%d file lies in the bucket, so it stays connected. Move or delete it first.', '%d files lie in the bucket, so it stays connected. Move or delete them first.', $files, 'free-library' ), $files );
				return new WP_Error(
					'bucket_in_use',
					$message,
					array(
						'status' => 409,
						'files'  => $files,
					)
				);
			}
			return self::refusal( (string) $result['code'] );
		}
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
		foreach ( Free_Library_Stored_Files_Table::rows( 'SELECT DISTINCT source_value FROM %i WHERE source_value LIKE %s', Free_Library_Stored_Files_Table::name( 'item_versions' ), $wpdb->esc_like( Free_Library_Bucket_Storage::SCHEME ) . '%' ) as $row ) {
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
		$first = $this->bucket()->configure( array( 'addressing' => 'path' ) + $settings, $secret, $there );
		if ( ! in_array( $first['code'] ?? '', array( 'bucket_list_failed', 'bucket_write_failed', 'bucket_read_failed', 'bucket_missing' ), true ) ) {
			return $first;
		}
		$other = $this->bucket()->configure( array( 'addressing' => 'virtual' ) + $settings, $secret, $there );
		return 'ok' === $other['state'] ? $other : $first;
	}

	/**
	 * A refusal with its sentence.
	 *
	 * @param string $code   Code of the storage.
	 * @param string $region Region the server named.
	 */
	private static function refusal( string $code, string $region = '' ): WP_Error {
		$statuses = array(
			'bucket_no_answer' => 502,
			'bucket_busy'      => 503,
			'bucket_not_kept'  => 503,
		);
		$status   = $statuses[ $code ] ?? ( str_ends_with( $code, '_invalid' ) ? 400 : 409 );
		return new WP_Error( $code, self::sentence( $code, $region ), array( 'status' => $status ) );
	}

	/**
	 * A sentence for why a bucket is not taken or cannot be used.
	 *
	 * @param string $code   Code of the storage.
	 * @param string $region Region the server named.
	 */
	public static function sentence( string $code, string $region = '' ): string {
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
			'bucket_write_failed'       => __( 'The Library could not write a trial file into the bucket. Check that the key may write there.', 'free-library' ),
			'bucket_read_failed'        => __( 'The Library could not read back its trial file. Check that the key may read the files of the bucket.', 'free-library' ),
			'bucket_range_failed'       => __( 'This storage cannot send parts of a file, or does not check whether a file has changed, so the Library cannot use it.', 'free-library' ),
			'bucket_delete_failed'      => __( 'The Library could not delete its trial file. Check that the key may delete files.', 'free-library' ),
			'bucket_public'             => __( 'This bucket hands its files to anyone who asks. Make it private, then connect it again.', 'free-library' ),
			'bucket_strangers_unknown'  => __( 'The Library could not find out whether the bucket is private. Try again; if it goes on, check the bucket’s settings.', 'free-library' ),
			'bucket_no_temporary_file'  => __( 'This server could not make a temporary file for the trial.', 'free-library' ),
			'bucket_not_kept'           => __( 'The settings could not be saved. Try again; if it goes on, check the server’s error log.', 'free-library' ),
			'bucket_in_use'             => __( 'Files lie in the present bucket, so its address, name and folder cannot be changed.', 'free-library' ),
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

	/** The service of the sources, which says what connecting needs. */
	private function connections(): object {
		if ( ! isset( $this->ports['connections'] ) ) {
			require_once __DIR__ . '/class-free-library-source-connections.php';
			$this->ports['connections'] = new Free_Library_Source_Connections();
		}
		return $this->ports['connections'];
	}
}
