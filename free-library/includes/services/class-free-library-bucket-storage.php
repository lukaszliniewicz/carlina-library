<?php
/**
 * The Library's own files in a bucket of S3-compatible storage (ADR-0200).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-source-composition.php';
require_once dirname( __DIR__ ) . '/core/class-free-library-source-egress.php';
require_once dirname( __DIR__ ) . '/core/class-free-library-source-canonical-json.php';
require_once dirname( __DIR__ ) . '/core/class-free-library-source-secret-key.php';
require_once dirname( __DIR__ ) . '/core/class-free-library-s3-client.php';
require_once __DIR__ . '/class-free-library-open-remote-file.php';
require_once __DIR__ . '/class-free-library-linked-file-service.php';

/**
 * Stores, reads and deletes files under `bucket://`.
 *
 * A reference is a path below the folder chosen in the bucket, under the rules of
 * protected references. The bucket is private: files are read through the Library.
 * The secret key is kept encrypted with the source-secret key, bound to the place
 * it is for, and no answer, message or log holds it. Without that key everything
 * that would reach the bucket answers `bucket_no_key`.
 *
 * Methods answer `{state: ok, ...}` or `{state: error, code}`; every code starts
 * with `bucket_`. open() alone answers as a reader's file does.
 */
final class Free_Library_Bucket_Storage {
	/** Start of a reference. */
	const SCHEME = 'bucket://';
	/** Largest reference, in bytes. */
	const MAXIMUM_REFERENCE_BYTES = 1000;
	/** S3's limit on a key, in bytes. */
	const MAXIMUM_KEY_BYTES = 1024;
	/** Largest name between two slashes, in bytes. */
	const MAXIMUM_NAME_BYTES = 255;
	/** Most numbers tried for a free name. */
	const MAXIMUM_NAMES = 1000;
	/** Start of the name of the object that configure() writes and takes away again. */
	const CHECK_PREFIX = '.carlina-check-';
	/** Name under which the crypto binds the secret, so that it opens nowhere else. */
	const SECRET_CONTEXT = 'bucket_storage';

	/**
	 * Precomposed ports by name: http, egress, key, crypto, clock, pause.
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
	 * Whether a value names a file in the bucket.
	 *
	 * @param mixed $reference Raw storage reference.
	 */
	public static function is_reference( $reference ): bool {
		return is_string( $reference ) && str_starts_with( $reference, self::SCHEME );
	}

	/**
	 * Why nothing can be stored in or read from a bucket, without asking it.
	 *
	 * @return string Code, or nothing when a bucket is set and its secret opens.
	 */
	public function unusable(): string {
		$open = $this->open_bucket();
		return 'ok' === $open['state'] ? '' : $open['code'];
	}

	/**
	 * The settings without the secret.
	 *
	 * @return array{address:string,region:string,bucket:string,folder:string,addressing:string,access_key:string}|null Null when no bucket is set.
	 */
	public function public_settings(): ?array {
		$stored = get_option( 'free_library_bucket_storage' );
		if ( ! is_array( $stored ) ) {
			return null;
		}
		$settings = array();
		foreach ( array( 'address', 'region', 'bucket', 'folder', 'addressing', 'access_key' ) as $name ) {
			if ( ! is_string( $stored[ $name ] ?? null ) ) {
				return null;
			}
			$settings[ $name ] = $stored[ $name ];
		}
		return $settings;
	}

	/**
	 * Try a bucket and keep its settings.
	 *
	 * A small object is written, read, read in part, asked for without the keys and
	 * deleted. Only a bucket that does all of this, and refuses the stranger, is kept.
	 * A new secret or key for the same place is always allowed; another address,
	 * bucket or folder is not while files lie in the present one.
	 *
	 * @param array<string,mixed> $settings    `address`, `region`, `bucket`, `folder`, `addressing` and `access_key`.
	 * @param string              $secret      Secret access key.
	 * @param callable            $files_there Says whether files lie in the bucket that is set.
	 * @return array<string,mixed> `{state: ok, settings}`; with `bucket_wrong_region` also `region` where the server names it.
	 */
	public function configure( array $settings, #[\SensitiveParameter] string $secret, callable $files_there ): array {
		if ( ! $this->has_key() ) {
			return self::error( 'bucket_no_key' );
		}
		$given = array();
		foreach ( array( 'address', 'region', 'bucket', 'folder', 'addressing', 'access_key' ) as $name ) {
			$value          = $settings[ $name ] ?? '';
			$given[ $name ] = is_string( $value ) ? $value : '';
		}
		$address = trim( $given['address'] );
		if ( '' !== $address && ! str_contains( $address, '://' ) ) {
			$address = 'https://' . $address;
		}
		try {
			$place = Free_Library_S3_Client::place( $address, $given['region'], $given['bucket'], $given['addressing'] );
		} catch ( InvalidArgumentException $exception ) {
			return self::error( self::setting_code( $exception->getMessage() ) );
		}
		$given['address'] = $place['endpoint'];
		$given['folder']  = trim( $given['folder'], '/' );
		// Room is left below the folder for names.
		if ( '' !== $given['folder'] && ( ! self::valid_path( $given['folder'] ) || strlen( $given['folder'] ) > 512 ) ) {
			return self::error( 'bucket_folder_invalid' );
		}
		$refused = $this->refused_address( $place['virtual'] ? str_replace( '//', '//' . $given['bucket'] . '.', $place['endpoint'] ) : $place['endpoint'] );
		if ( null !== $refused ) {
			return self::error( $refused );
		}
		if ( self::another_is_set( $given ) && $files_there() ) {
			return self::error( 'bucket_in_use' );
		}
		try {
			$client = $this->new_client( $given, $secret );
		} catch ( InvalidArgumentException $exception ) {
			return self::error( self::setting_code( $exception->getMessage() ) );
		}

		$failed = $this->attempt( $client, $given['folder'] );
		if ( null !== $failed ) {
			return $failed;
		}

		// Asked again: the trial takes a while, and meanwhile a bucket may have been set or a file saved.
		if ( self::another_is_set( $given ) && $files_there() ) {
			return self::error( 'bucket_in_use' );
		}

		$sealed = $this->crypto()->encrypt( $secret, ...self::binding( $given ) );
		if ( 'ok' !== $sealed['status'] ) {
			return self::error( 'bucket_not_kept' );
		}
		$value = $given + array( 'secret' => $sealed );
		update_option( 'free_library_bucket_storage', $value, false );
		return get_option( 'free_library_bucket_storage' ) === $value
			? array(
				'state'    => 'ok',
				'settings' => $given,
			)
			: self::error( 'bucket_not_kept' );
	}

	/**
	 * Whether another place than this is set now, whatever this request has read of it before.
	 *
	 * @param array<string,mixed> $given Settings.
	 */
	private static function another_is_set( array $given ): bool {
		wp_cache_delete( 'free_library_bucket_storage', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$present = get_option( 'free_library_bucket_storage' );
		return is_array( $present ) && array( $present['address'] ?? null, $present['bucket'] ?? null, $present['folder'] ?? null ) !== array( $given['address'], $given['bucket'], $given['folder'] );
	}

	/**
	 * Take the bucket out of the settings. Nothing in it is touched.
	 *
	 * @param callable $files_there Says whether files lie in the bucket that is set.
	 * @return array<string,mixed> `{state: ok}`.
	 */
	public function forget( callable $files_there ): array {
		if ( ! $this->has_key() ) {
			return self::error( 'bucket_no_key' );
		}
		if ( false === get_option( 'free_library_bucket_storage' ) ) {
			return array( 'state' => 'ok' );
		}
		if ( $files_there() ) {
			return self::error( 'bucket_in_use' );
		}
		return delete_option( 'free_library_bucket_storage' ) ? array( 'state' => 'ok' ) : self::error( 'bucket_not_kept' );
	}

	/**
	 * Store a file under the wanted name, or with `-2`, `-3` and so on where it is taken.
	 *
	 * @param string $file             Readable file. It is copied, not moved.
	 * @param string $wanted_reference Reference to aim for.
	 * @param string $media_type       Media type of the content.
	 * @return array<string,mixed> `{state: ok, reference, size}`.
	 */
	public function put( string $file, string $wanted_reference, string $media_type ): array {
		$wanted = self::relative( $wanted_reference );
		if ( null === $wanted ) {
			return self::error( 'bucket_reference_invalid' );
		}
		$place = $this->place();
		$open  = $this->open_bucket();
		if ( 'ok' !== $open['state'] ) {
			return $open;
		}
		clearstatcache( true, $file );
		$size = is_file( $file ) && is_readable( $file ) ? filesize( $file ) : false;
		if ( false === $size ) {
			return self::error( 'bucket_no_file' );
		}
		$client = $open['client'];
		$slash  = strrpos( $wanted, '/' );
		$folder = false === $slash ? '' : substr( $wanted, 0, $slash + 1 );
		$name   = substr( $wanted, strlen( $folder ) );
		$dot    = strrpos( $name, '.' );
		$stem   = false === $dot || 0 === $dot ? $name : substr( $name, 0, $dot );
		$ending = substr( $name, strlen( $stem ) );
		for ( $number = 1; $number <= self::MAXIMUM_NAMES; $number++ ) {
			$suffix   = ( 1 === $number ? '' : '-' . $number ) . $ending;
			$relative = self::relative( self::SCHEME . $folder . self::shortened( $stem, strlen( $suffix ) ) . $suffix );
			$key      = null === $relative ? '' : self::key( $open['folder'], $relative );
			if ( '' === $key || strlen( $key ) > self::MAXIMUM_KEY_BYTES ) {
				return self::error( 'bucket_reference_invalid' );
			}
			$written = $client->put_file(
				$key,
				$file,
				array(
					'content_type' => $media_type,
					'if_absent'    => true,
				)
			);
			if ( 'exists' === $written['state'] ) {
				continue;
			}
			if ( 'ok' !== $written['state'] ) {
				return self::failure( $written, 'bucket_write_failed' );
			}
			$found = $client->stat_file( $key );
			if ( 'ok' === $found['state'] && $found['entry']['size'] === $size ) {
				// The bucket was changed during the upload: the reference would name a file in another one.
				if ( $this->place() !== $place ) {
					$client->delete_file( $key );
					return self::error( 'bucket_changed' );
				}
				return array(
					'state'     => 'ok',
					'reference' => self::SCHEME . $relative,
					'size'      => $size,
				);
			}
			// Written just now and not as it should be, so it does not stay.
			$client->delete_file( $key );
			return 'ok' === $found['state'] ? self::error( 'bucket_size_wrong' ) : self::failure( $found, 'bucket_read_failed' );
		}
		return self::error( 'bucket_no_free_name' );
	}

	/**
	 * A file to send to a reader, all of the version that is there now.
	 *
	 * @param string $reference Reference.
	 * @return Free_Library_Open_File|WP_Error
	 */
	public function open( string $reference ) {
		$relative = self::relative( $reference );
		$open     = null === $relative ? null : $this->open_bucket();
		if ( null === $open || 'ok' !== $open['state'] ) {
			return Free_Library_Linked_File_Service::refusal( 'unavailable' );
		}
		$key   = self::key( $open['folder'], $relative );
		$found = $open['client']->stat_file( $key );
		if ( 'ok' !== $found['state'] ) {
			return Free_Library_Linked_File_Service::refusal( 'not_found' === $found['state'] ? 'missing' : 'unavailable', $found['retry_after'] ?? 0 );
		}
		$etag = $found['entry']['etag'];
		if ( null === $etag || null === $found['entry']['size'] ) {
			return Free_Library_Linked_File_Service::refusal( 'unavailable' );
		}
		return new Free_Library_Open_Remote_File(
			$open['client'],
			$key,
			$etag,
			$found['entry']['size'],
			// Bound to the version it opened with: a changed file is not taken up.
			static fn(): array => array( 'state' => 'unavailable' )
		);
	}

	/**
	 * Some bytes of one file, fewer where it ends before.
	 *
	 * @param string $reference Reference.
	 * @param int    $offset    First byte.
	 * @param int    $length    Most bytes.
	 * @return string|WP_Error The bytes, or why not as open() says it.
	 */
	public function read( string $reference, int $offset, int $length ) {
		$file = $this->open( $reference );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		try {
			$length  = max( 0, min( $length, $file->size() - $offset ) );
			$refused = $file->ready( $offset, $length );
			if ( null !== $refused ) {
				return $refused;
			}
			$bytes = '';
			for ( $read = 0; $read < $length; $read += strlen( $piece ) ) {
				$piece = $file->piece();
				if ( '' === $piece ) {
					return Free_Library_Linked_File_Service::refusal( 'unavailable' );
				}
				$bytes .= $piece;
			}
			return $bytes;
		} finally {
			$file->close();
		}
	}

	/**
	 * Write the whole of one file to a file on the server, piece by piece.
	 *
	 * @param string $reference Reference.
	 * @param string $path      File to write over.
	 * @param int    $maximum   Largest size taken.
	 * @return int|WP_Error Bytes written; `download_too_large` (413), or why not as open() says it.
	 */
	public function download( string $reference, string $path, int $maximum = PHP_INT_MAX ) {
		$file = $this->open( $reference );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		$handle = false;
		try {
			$size = $file->size();
			if ( $size > $maximum ) {
				return new WP_Error(
					'download_too_large',
					__( 'This file is too large.', 'free-library' ),
					array(
						'status'        => 413,
						'maximum_bytes' => $maximum,
					)
				);
			}
			$refused = $file->ready( 0, $size );
			if ( null !== $refused ) {
				return $refused;
			}
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- A temporary file of the caller; the refusal is returned.
			$handle  = @fopen( $path, 'wb' );
			$written = 0;
			while ( false !== $handle && $written < $size ) {
				$piece = $file->piece();
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Streams a file that may not fit in memory.
				if ( '' === $piece || strlen( $piece ) !== fwrite( $handle, $piece ) ) {
					break;
				}
				$written += strlen( $piece );
			}
			return $written === $size && false !== $handle ? $written : Free_Library_Linked_File_Service::refusal( 'unavailable' );
		} finally {
			if ( false !== $handle ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the written file.
				fclose( $handle );
			}
			$file->close();
		}
	}

	/** The place that references name, as the database has it now. */
	private function place(): string {
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( 'free_library_bucket_storage', 'options' );
		}
		$settings = $this->public_settings();
		return null === $settings ? '' : implode( "\n", array( $settings['address'], $settings['bucket'], $settings['folder'] ) );
	}

	/**
	 * What is known of one file.
	 *
	 * @param string $reference Reference.
	 * @return array<string,mixed> `{state: ok, size, etag, modified_at}`, or `bucket_not_found`.
	 */
	public function stat( string $reference ): array {
		$relative = self::relative( $reference );
		if ( null === $relative ) {
			return self::error( 'bucket_reference_invalid' );
		}
		$open = $this->open_bucket();
		if ( 'ok' !== $open['state'] ) {
			return $open;
		}
		$found = $open['client']->stat_file( self::key( $open['folder'], $relative ) );
		if ( 'ok' !== $found['state'] ) {
			return self::failure( $found, 'bucket_read_failed' );
		}
		return array(
			'state'       => 'ok',
			'size'        => $found['entry']['size'],
			'etag'        => $found['entry']['etag'],
			'modified_at' => $found['entry']['modified_at'],
		);
	}

	/**
	 * Delete one file. One that is not there counts as deleted.
	 *
	 * @param string $reference Reference.
	 * @return array<string,mixed> `{state: ok}`.
	 */
	public function delete( string $reference ): array {
		$relative = self::relative( $reference );
		if ( null === $relative ) {
			return self::error( 'bucket_reference_invalid' );
		}
		$open = $this->open_bucket();
		if ( 'ok' !== $open['state'] ) {
			return $open;
		}
		$deleted = $open['client']->delete_file( self::key( $open['folder'], $relative ) );
		return 'ok' === $deleted['state'] ? $deleted : self::failure( $deleted, 'bucket_delete_failed' );
	}

	/**
	 * Pass one page of the files to a callback.
	 *
	 * Asked again with `next` until it is null. Nothing is passed unless the state is ok.
	 *
	 * @param callable    $each   Receives `{reference, size, modified_at, etag}`.
	 * @param string|null $cursor `next` of the page before, or null to begin.
	 * @return array<string,mixed> `{state: ok, next, odd}`; `odd` counts keys that no reference can name.
	 */
	public function each_file( callable $each, ?string $cursor = null ): array {
		$open = $this->open_bucket();
		if ( 'ok' !== $open['state'] ) {
			return $open;
		}
		$skip   = '' === $open['folder'] ? 0 : strlen( $open['folder'] ) + 1;
		$odd    = 0;
		$listed = $open['client']->list_page(
			$open['folder'],
			static function ( array $entry ) use ( $each, $skip, &$odd ): void {
				$reference = self::SCHEME . substr( $entry['path'], $skip );
				if ( null === self::relative( $reference ) ) {
					++$odd;
					return;
				}
				$each(
					array(
						'reference'   => $reference,
						'size'        => $entry['size'],
						'modified_at' => $entry['modified_at'],
						'etag'        => $entry['etag'],
					)
				);
			},
			null === $cursor ? null : array( 'after' => $cursor )
		);
		if ( 'ok' !== $listed['state'] ) {
			return self::failure( $listed, 'bucket_list_failed' );
		}
		return array(
			'state' => 'ok',
			'next'  => $listed['next']['after'] ?? null,
			'odd'   => $odd + $listed['odd'],
		);
	}

	/**
	 * Write, read, ask as a stranger and delete one object.
	 *
	 * @param Free_Library_S3_Client $client Client of the bucket.
	 * @param string                 $folder Folder in it.
	 * @return array<string,mixed>|null Error, or null when the bucket serves.
	 */
	private function attempt( Free_Library_S3_Client $client, string $folder ): ?array {
		$key   = self::key( $folder, self::CHECK_PREFIX . bin2hex( random_bytes( 16 ) ) );
		$bytes = random_bytes( 64 );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_tempnam -- wp_tempnam() is only loaded in wp-admin.
		$file = tempnam( function_exists( 'get_temp_dir' ) ? get_temp_dir() : sys_get_temp_dir(), 'cl-bucket' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Our own temporary file.
		if ( false === $file || strlen( $bytes ) !== file_put_contents( $file, $bytes ) ) {
			return self::error( 'bucket_no_temporary_file' );
		}
		$ours = false;
		try {
			// Free names and the daily look both need the listing.
			$listed = $client->list_page( $folder, static function (): void {} );
			if ( 'ok' !== $listed['state'] ) {
				return self::failure( $listed, 'bucket_list_failed' );
			}
			$written = $client->put_file( $key, $file, array( 'if_absent' => true ) );
			// The name is new and random, so whatever now has it came from here, even after a lost answer.
			$ours = 'exists' !== $written['state'];
			if ( 'ok' !== $written['state'] ) {
				return self::failure( $written, 'bucket_write_failed' );
			}
			$read  = '';
			$take  = static function ( string $piece ) use ( &$read ): void {
				$read .= $piece;
			};
			$whole = $client->read_range( $key, 0, strlen( $bytes ), null, $take );
			if ( 'ok' !== $whole['state'] || $read !== $bytes ) {
				return self::failure( $whole, 'bucket_read_failed' );
			}
			$read = '';
			$part = $client->read_range( $key, 5, 10, $whole['etag'], $take );
			if ( 'ok' !== $part['state'] || substr( $bytes, 5, 10 ) !== $read ) {
				return self::failure( $part, 'bucket_range_failed' );
			}
			$open = $client->open_to_strangers( $key );
			if ( false !== $open ) {
				return self::error( true === $open ? 'bucket_public' : 'bucket_strangers_unknown' );
			}
			$deleted = $client->delete_file( $key );
			if ( 'ok' !== $deleted['state'] ) {
				return self::failure( $deleted, 'bucket_delete_failed' );
			}
			$ours = false;
			return null;
		} finally {
			if ( $ours ) {
				$client->delete_file( $key );
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Removes our own temporary file.
			unlink( $file );
		}
	}

	/**
	 * The client of the bucket that is set.
	 *
	 * @return array<string,mixed> `{state: ok, client, folder}` or an error.
	 */
	private function open_bucket(): array {
		if ( ! $this->has_key() ) {
			return self::error( 'bucket_no_key' );
		}
		$settings = $this->public_settings();
		$stored   = get_option( 'free_library_bucket_storage' );
		if ( null === $settings || ! is_array( $stored ) ) {
			return self::error( 'bucket_not_set' );
		}
		$opened = is_array( $stored['secret'] ?? null ) ? $this->crypto()->decrypt( $stored['secret'], ...self::binding( $settings ) ) : array( 'status' => 'error' );
		if ( 'ok' !== $opened['status'] ) {
			return self::error( 'bucket_secret_unreadable' );
		}
		try {
			$client = $this->new_client( $settings, $opened['plaintext'] );
		} catch ( InvalidArgumentException $exception ) {
			return self::error( self::setting_code( $exception->getMessage() ) );
		}
		return array(
			'state'  => 'ok',
			'client' => $client,
			'folder' => $settings['folder'],
		);
	}

	/**
	 * A client for settings and their secret.
	 *
	 * @param array<string,string> $settings Settings with a normalised address.
	 * @param string               $secret   Secret access key.
	 * @throws InvalidArgumentException With the name of the first setting that is not valid.
	 */
	private function new_client( array $settings, #[\SensitiveParameter] string $secret ): Free_Library_S3_Client {
		return new Free_Library_S3_Client(
			$settings['address'],
			$settings['region'],
			$settings['bucket'],
			$settings['addressing'],
			$settings['access_key'],
			$secret,
			$this->ports['http'] ?? Free_Library_Source_Composition::http(),
			$this->ports['clock'] ?? null,
			$this->ports['pause'] ?? null
		);
	}

	/** Whether the source-secret key is set. */
	private function has_key(): bool {
		return 'ok' === $this->secret_key()->active_key()['status'];
	}

	/** The key from wp-config.php. */
	private function secret_key(): Free_Library_Source_Secret_Key_Provider {
		return $this->ports['key'] ?? new Free_Library_Source_Secret_Key();
	}

	/** Encryption with that key. */
	private function crypto(): Free_Library_Source_Secret_Crypto {
		return $this->ports['crypto'] ?? Free_Library_Source_Composition::secret_crypto();
	}

	/**
	 * What the encrypted secret is bound to: this use, and the place and key id it belongs to.
	 *
	 * @param array<string,string> $settings Settings.
	 * @return array{0:string,1:string,2:string,3:string} Scope, UUID, reference and kind, in the shapes the crypto takes.
	 */
	private static function binding( array $settings ): array {
		$hex  = substr( hash( 'sha256', implode( "\n", array( $settings['address'], $settings['bucket'], $settings['addressing'], $settings['access_key'] ) ) ), 0, 32 );
		$uuid = substr_replace( substr_replace( $hex, '4', 12, 1 ), '8', 16, 1 );
		return array(
			self::SECRET_CONTEXT,
			(string) preg_replace( '/\A(.{8})(.{4})(.{4})(.{4})(.{12})\z/', '$1-$2-$3-$4-$5', $uuid ),
			'sec_v1_' . $hex,
			self::SECRET_CONTEXT,
		);
	}

	/**
	 * Say why an address may not be asked, since the transport only says that it may not.
	 *
	 * @param string $url Origin that requests would go to.
	 * @return string|null Error code, or null when it may.
	 */
	private function refused_address( string $url ): ?string {
		$admitted = ( $this->ports['egress'] ?? new Free_Library_Source_Egress() )->admit( $url . '/' );
		if ( 'ok' === $admitted['state'] ) {
			return null;
		}
		$codes = array(
			'insecure_scheme'    => 'bucket_not_https',
			'private_address'    => 'bucket_private_address',
			'link_local_address' => 'bucket_private_address',
			'unresolved'         => 'bucket_no_answer',
		);
		return $codes[ $admitted['reason'] ] ?? 'bucket_address_invalid';
	}

	/**
	 * The path of a reference below the folder, under the rules of protected references.
	 *
	 * @param string $reference Reference.
	 * @return string|null Null when it is not one.
	 */
	private static function relative( string $reference ): ?string {
		if ( ! self::is_reference( $reference ) || strlen( $reference ) > self::MAXIMUM_REFERENCE_BYTES ) {
			return null;
		}
		$relative = substr( $reference, strlen( self::SCHEME ) );
		return self::valid_path( $relative ) ? $relative : null;
	}

	/**
	 * Whether a path has no `..`, control character, backslash or empty part, and is valid UTF-8.
	 *
	 * @param string $path Path.
	 */
	private static function valid_path( string $path ): bool {
		return ! str_contains( $path, '..' ) && Free_Library_Local_Mount_Allowlist::valid_locator( $path );
	}

	/**
	 * A name without as many whole characters from its end as make room for what follows it.
	 *
	 * @param string $stem   Name without its ending.
	 * @param int    $suffix Bytes that follow it.
	 */
	private static function shortened( string $stem, int $suffix ): string {
		$length = strlen( $stem );
		while ( $length > 0 && $length + $suffix > self::MAXIMUM_NAME_BYTES ) {
			$stem   = (string) preg_replace( '/.\z/su', '', $stem );
			$length = strlen( $stem );
		}
		return $stem;
	}

	/**
	 * The key of a path.
	 *
	 * @param string $folder   Folder, or empty.
	 * @param string $relative Path below it.
	 */
	private static function key( string $folder, string $relative ): string {
		return '' === $folder ? $relative : $folder . '/' . $relative;
	}

	/**
	 * The code for a setting that the client does not take.
	 *
	 * @param string $setting Name of the setting.
	 */
	private static function setting_code( string $setting ): string {
		$codes = array(
			'endpoint'   => 'bucket_address_invalid',
			'region'     => 'bucket_region_invalid',
			'bucket'     => 'bucket_name_invalid',
			'addressing' => 'bucket_addressing_invalid',
		);
		return $codes[ $setting ] ?? 'bucket_keys_invalid';
	}

	/**
	 * The error for an answer of the client.
	 *
	 * @param array<string,mixed> $result Answer that was not what was wanted.
	 * @param string              $step   Code where the answer says nothing more particular.
	 * @return array<string,mixed>
	 */
	private static function failure( array $result, string $step ): array {
		$reason = $result['reason'] ?? '';
		$codes  = array(
			'no_bucket'    => 'bucket_missing',
			'wrong_region' => 'bucket_wrong_region',
			'clock_wrong'  => 'bucket_clock_wrong',
			'busy'         => 'bucket_busy',
			'not_found'    => 'bucket_not_found',
			'unreachable'  => 'bucket_no_answer',
		);
		$code   = $codes[ $result['state'] ] ?? $step;
		if ( 'refused' === $result['state'] && 'access_key' === $reason ) {
			$code = 'bucket_key_unknown';
		} elseif ( 'refused' === $result['state'] && 'signature' === $reason ) {
			$code = 'bucket_secret_wrong';
		} elseif ( 'no_pinning' === $reason ) {
			$code = 'bucket_no_pinning';
		}
		return self::error( $code ) + ( isset( $result['region'] ) ? array( 'region' => $result['region'] ) : array() );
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
}
