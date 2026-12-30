<?php
/**
 * The files with which a browser turns speech into text (ADR-0234).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Local_Storage', false ) ) {
	require_once __DIR__ . '/class-free-library-local-storage.php';
}
if ( ! interface_exists( 'Free_Library_Source_HTTP_Port' ) ) {
	require_once dirname( __DIR__ ) . '/core/interface-free-library-source-http-port.php';
}

/**
 * Fetches the models that an administrator chose, once and from one fixed revision, checks them against the
 * checksums below, and says where a browser finds them.
 *
 * They are public files of the TinyASR project, so they lie in the open upload folder and the web server hands them
 * out by itself. What somebody says never comes here.
 */
final class Free_Library_Speech_Models {
	/** Which packs people here can use, in the order they were fetched. */
	const OPTION = 'free_library_speech_models';

	/** Folder in the upload folder of the Library. */
	const FOLDER = 'speech-models';

	/** Where the files come from: one revision, which cannot change. */
	const SOURCE = 'https://raw.githubusercontent.com/dkaraush/tinyasr/c2e03f26442ab2e4b9e14c3919a85eede2f86d84/models/';

	/** Bytes fetched with one request, so that no server's time limit is met. */
	const PIECE_BYTES = 8388608;

	/** Room that is left on the disk. */
	const SPARE_BYTES = 134217728;

	/** Finds speech in a recording. Goes with every pack. */
	const DETECTOR = array(
		'file'   => 'silero_vad.onnx.gz',
		'bytes'  => 1936861,
		'sha256' => '4f4fd094f7d05a852d037c5c190c91fd2c0b87047f4f788da63ad7322e7fbc13',
	);

	/** One pack for each language of the Library, with the languages that are in it as well. */
	const PACKS = array(
		'en-ru-uk'          => array(
			'bytes'     => 33400935,
			'sha256'    => '5215d4e6c90b9c119f1267862d83833ba5b6ea9c28c5df4ebefe4265e26f2f53',
			'languages' => array( 'en', 'ru', 'uk' ),
		),
		'fr-de'             => array(
			'bytes'     => 32274593,
			'sha256'    => 'bad824503ae2250abab9004e36e863746e540209e01200a2294314e185a6b226',
			'languages' => array( 'de', 'fr' ),
		),
		'hi-mr-ur'          => array(
			'bytes'     => 31845599,
			'sha256'    => '5f537351717b1770462a9d5b5c073e02a8f861b7610afcf517f7b7127cff3840',
			'languages' => array( 'hi', 'mr', 'ur' ),
		),
		'hu-fi-et'          => array(
			'bytes'     => 37774766,
			'sha256'    => '1a9748a89206e1dd0d34111d36e9c26e6ce81118da9258287601adcaaebca353',
			'languages' => array( 'hu', 'fi', 'et' ),
		),
		'ja'                => array(
			'bytes'     => 38764152,
			'sha256'    => 'a45ae9ceefd835f445129186d305162ee40a2c7603b2c8bd762e4a51cbb303d7',
			'languages' => array( 'ja' ),
		),
		'nl-sv-no-da-is-af' => array(
			'bytes'     => 38278216,
			'sha256'    => 'f3953e13b986071c11fc333ae6d9ca973fc0a67e9364fb5203e4ac7082e8d234',
			'languages' => array( 'nl', 'sv', 'no', 'da', 'is', 'af' ),
		),
		'pl-cs-sk'          => array(
			'bytes'     => 31813790,
			'sha256'    => '571550b959e5214de3d8426db75cf108eda63bb532795200c32f0838fbb91849',
			'languages' => array( 'pl', 'cs', 'sk' ),
		),
	);

	/**
	 * Guarded connection to the outside.
	 *
	 * @var Free_Library_Source_HTTP_Port|null
	 */
	private $http;

	/**
	 * Storage that knows the upload folder.
	 *
	 * @var object|null
	 */
	private $storage;

	/**
	 * Packs there are.
	 *
	 * @var array<string,array{bytes:int,sha256:string,languages:list<string>}>
	 */
	private $packs;

	/**
	 * Finds speech in a recording.
	 *
	 * @var array{file:string,bytes:int,sha256:string}
	 */
	private $detector;

	/**
	 * Capture the ports.
	 *
	 * @param Free_Library_Source_HTTP_Port|null $http     Connection to the outside; null composes the usual one.
	 * @param object|null                        $storage  Storage with guarded_folder() and get_url(); null composes the local storage.
	 * @param array<string,mixed>                $packs    Packs there are.
	 * @param array<string,mixed>                $detector What finds speech in a recording.
	 * @phpstan-param array<string,array{bytes:int,sha256:string,languages:list<string>}> $packs
	 * @phpstan-param array{file:string,bytes:int,sha256:string} $detector
	 */
	public function __construct( ?Free_Library_Source_HTTP_Port $http = null, ?object $storage = null, array $packs = self::PACKS, array $detector = self::DETECTOR ) {
		$this->http     = $http;
		$this->storage  = $storage;
		$this->packs    = $packs;
		$this->detector = $detector;
	}

	/**
	 * What a browser needs to write down what somebody says. Asks the disk only where there is something to find.
	 *
	 * @return array{detector:array{url:string,bytes:int},packs:list<array{id:string,url:string,bytes:int,languages:list<string>}>}|null Null when nobody can speak notes here.
	 */
	public function offered(): ?array {
		$chosen = $this->chosen();
		$folder = array() === $chosen ? null : $this->storage()->guarded_folder( self::FOLDER, false );
		if ( null === $folder || ! self::is_whole( $folder, $this->detector ) ) {
			return null;
		}
		$packs = array();
		foreach ( $chosen as $id ) {
			if ( self::is_whole( $folder, $this->packs[ $id ] ) ) {
				$packs[] = array(
					'id'        => $id,
					'url'       => $this->url( $this->packs[ $id ] ),
					'bytes'     => $this->packs[ $id ]['bytes'],
					'languages' => $this->packs[ $id ]['languages'],
				);
			}
		}
		return array() === $packs ? null : array(
			'detector' => array(
				'url'   => $this->url( $this->detector ),
				'bytes' => $this->detector['bytes'],
			),
			'packs'    => $packs,
		);
	}

	/**
	 * Every pack, for the settings.
	 *
	 * @return list<array{id:string,bytes:int,languages:list<string>,here:bool}>
	 */
	public function all(): array {
		$here = array_column( $this->offered()['packs'] ?? array(), 'id' );
		$all  = array();
		foreach ( $this->packs as $id => $pack ) {
			$all[] = array(
				'id'        => $id,
				'bytes'     => $pack['bytes'],
				'languages' => $pack['languages'],
				'here'      => in_array( $id, $here, true ),
			);
		}
		return $all;
	}

	/**
	 * Fetch the next piece of a pack. Whoever asks goes on asking until it is complete.
	 *
	 * @param string $id Pack.
	 * @return array{id:string,complete:bool,received_bytes:int,total_bytes:int}|WP_Error
	 */
	public function fetch( string $id ): array|WP_Error {
		$refused = $this->refused( $id );
		if ( null !== $refused ) {
			return self::error( $refused );
		}
		$folder = $this->storage()->guarded_folder( self::FOLDER, true );
		if ( null === $folder ) {
			return self::error( 'no_folder' );
		}
		$lock = self::lock( $folder );
		if ( is_wp_error( $lock ) ) {
			return $lock;
		}
		try {
			$pack  = array( 'file' => $id . '.tzf.gz' ) + $this->packs[ $id ];
			$total = $pack['bytes'] + $this->detector['bytes'];
			$done  = 0;
			foreach ( array( $this->detector, $pack ) as $file ) {
				if ( ! self::is_whole( $folder, $file ) ) {
					$got = $this->fetch_piece( $folder, $file );
					if ( is_wp_error( $got ) ) {
						return $got;
					}
					if ( $got < $file['bytes'] || $file !== $pack ) {
						return self::progress( $id, false, $done + $got, $total );
					}
				}
				$done += $file['bytes'];
			}
			$chosen = $this->chosen();
			if ( ! in_array( $id, $chosen, true ) ) {
				$chosen[] = $id;
				update_option( 'free_library_speech_models', $chosen, true );
				// The files stay, so that another try does not fetch them again.
				if ( $this->chosen() !== $chosen ) {
					return self::error( 'not_saved' );
				}
			}
			return self::progress( $id, true, $total, $total );
		} finally {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the lock file, which frees it.
			fclose( $lock );
		}
	}

	/**
	 * Take a pack away again, and what belongs to all of them with the last one.
	 *
	 * @param string $id Pack.
	 * @return true|WP_Error
	 */
	public function remove( string $id ): bool|WP_Error {
		$refused = $this->refused( $id );
		if ( null !== $refused ) {
			return self::error( $refused );
		}
		$folder = $this->storage()->guarded_folder( self::FOLDER, false );
		// The detector goes with the last pack, which must not be while another pack is on its way.
		$lock = null === $folder ? null : self::lock( $folder );
		if ( is_wp_error( $lock ) ) {
			return $lock;
		}
		try {
			$left = array_values( array_diff( $this->chosen(), array( $id ) ) );
			if ( array() === $left ) {
				delete_option( 'free_library_speech_models' );
			} else {
				update_option( 'free_library_speech_models', $left, true );
			}
			if ( $this->chosen() !== $left ) {
				return self::error( 'not_saved' );
			}
			return null === $folder || self::delete_files( $folder, array() === $left ? array( $this->packs[ $id ], $this->detector ) : array( $this->packs[ $id ] ) ) ? true : self::error( 'files_left' );
		} finally {
			if ( null !== $lock ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the lock file, which frees it.
				fclose( $lock );
			}
		}
	}

	/**
	 * Why the current user cannot change this pack. The routes ask as well; what writes has its own word in it.
	 *
	 * @param string $id Pack.
	 * @return string|null Finite reason, or null when nothing is in the way.
	 */
	private function refused( string $id ): ?string {
		if ( ! current_user_can( 'manage_options' ) ) {
			return 'forbidden';
		}
		return isset( $this->packs[ $id ] ) ? null : 'unknown';
	}

	/**
	 * Have the folder alone: one change at a time for the whole library, since two would write into the same file.
	 *
	 * @param string $folder Folder, ending in a slash.
	 * @return resource|WP_Error Closing it frees the folder.
	 */
	private static function lock( string $folder ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Lock file in the Library's own folder.
		$lock = fopen( $folder . 'lock', 'c' );
		if ( false === $lock ) {
			return self::error( 'no_folder' );
		}
		if ( ! flock( $lock, LOCK_EX | LOCK_NB ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the lock file opened above.
			fclose( $lock );
			return self::error( 'busy' );
		}
		return $lock;
	}

	/**
	 * Delete files, whole or half, and look whether they are gone.
	 *
	 * @param string                    $folder Folder, ending in a slash.
	 * @param list<array<string,mixed>> $files  What they are.
	 * @phpstan-param list<array{sha256:string,...}> $files
	 */
	private static function delete_files( string $folder, array $files ): bool {
		$gone = true;
		foreach ( $files as $file ) {
			foreach ( array( '', '.part' ) as $ending ) {
				$path = $folder . self::name( $file ) . $ending;
				if ( is_file( $path ) ) {
					wp_delete_file( $path );
					clearstatcache( true, $path );
					$gone = $gone && ! is_file( $path );
				}
			}
		}
		return $gone;
	}

	/**
	 * Fetch the next piece of one file, and check the file once it is whole.
	 *
	 * @param string              $folder Folder, ending in a slash.
	 * @param array<string,mixed> $file   What is fetched.
	 * @phpstan-param array{file:string,bytes:int,sha256:string,...} $file
	 * @return int|WP_Error Bytes that are here now.
	 */
	private function fetch_piece( string $folder, array $file ): int|WP_Error {
		$path = $folder . self::name( $file );
		$part = $path . '.part';
		clearstatcache( true, $part );
		$here = is_file( $part ) ? (int) filesize( $part ) : 0;
		if ( $here >= $file['bytes'] ) {
			wp_delete_file( $part );
			$here = 0;
		}
		$free = function_exists( 'disk_free_space' ) ? @disk_free_space( $folder ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Some hosts forbid it, and then there is nothing to say.
		if ( false !== $free && $free < $file['bytes'] - $here + self::SPARE_BYTES ) {
			return self::error( 'no_room' );
		}
		$last   = min( $here + self::PIECE_BYTES, $file['bytes'] ) - 1;
		$answer = $this->http()->request(
			'GET',
			self::SOURCE . $file['file'],
			array(
				'headers'   => array( 'Range' => "bytes={$here}-{$last}" ),
				'timeout'   => 60,
				'max_bytes' => self::PIECE_BYTES,
			)
		);
		$bytes  = (string) ( $answer['body'] ?? '' );
		if ( 'answered' !== $answer['state'] || 206 !== $answer['status'] || "bytes {$here}-{$last}/{$file['bytes']}" !== ( $answer['headers']['content-range'] ?? '' ) || strlen( $bytes ) !== $last - $here + 1 ) {
			return self::error( 'not_reached' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Adds a piece to the Library's own file.
		if ( strlen( $bytes ) !== file_put_contents( $part, $bytes, 0 === $here ? 0 : FILE_APPEND ) ) {
			wp_delete_file( $part );
			return self::error( 'no_folder' );
		}
		$here = $last + 1;
		if ( $here < $file['bytes'] ) {
			return $here;
		}
		if ( ! hash_equals( $file['sha256'], (string) hash_file( 'sha256', $part ) ) ) {
			wp_delete_file( $part );
			return self::error( 'wrong' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Within one folder, so that nobody meets half a file.
		return rename( $part, $path ) ? $here : self::error( 'no_folder' );
	}

	/**
	 * Packs that somebody chose and this version knows.
	 *
	 * @return list<string>
	 */
	private function chosen(): array {
		$kept = get_option( 'free_library_speech_models', array() );
		return is_array( $kept ) ? array_values( array_filter( $kept, fn( $id ): bool => is_string( $id ) && isset( $this->packs[ $id ] ) ) ) : array();
	}

	/**
	 * The name of a file here. It carries the checksum, so another revision is another address, and an ending that no
	 * server takes for compressed text, which it would unpack on the way.
	 *
	 * @param array<string,mixed> $file What it is.
	 * @phpstan-param array{sha256:string,...} $file
	 */
	private static function name( array $file ): string {
		return substr( $file['sha256'], 0, 24 ) . '.bin';
	}

	/**
	 * Whether a file is here and complete. Its content was checked before it got its name.
	 *
	 * @param string              $folder Folder, ending in a slash.
	 * @param array<string,mixed> $file   What it is.
	 * @phpstan-param array{sha256:string,bytes:int,...} $file
	 * @phpstan-impure
	 */
	private static function is_whole( string $folder, array $file ): bool {
		$path = $folder . self::name( $file );
		clearstatcache( true, $path );
		return is_file( $path ) && filesize( $path ) === $file['bytes'];
	}

	/**
	 * The address of a file here.
	 *
	 * @param array<string,mixed> $file What it is.
	 * @phpstan-param array{sha256:string,...} $file
	 */
	private function url( array $file ): string {
		return set_url_scheme( (string) $this->storage()->get_url( 'free-library/' . self::FOLDER . '/' . self::name( $file ) ) );
	}

	/**
	 * How far a pack is.
	 *
	 * @param string $id       Pack.
	 * @param bool   $complete Whether people can use it.
	 * @param int    $received Bytes that are here.
	 * @param int    $total    Bytes there will be.
	 * @return array{id:string,complete:bool,received_bytes:int,total_bytes:int}
	 */
	private static function progress( string $id, bool $complete, int $received, int $total ): array {
		return array(
			'id'             => $id,
			'complete'       => $complete,
			'received_bytes' => $received,
			'total_bytes'    => $total,
		);
	}

	/** Connection to the outside, composed on first use. */
	private function http(): Free_Library_Source_HTTP_Port {
		if ( null === $this->http ) {
			require_once dirname( __DIR__ ) . '/core/class-free-library-source-composition.php';
			$this->http = Free_Library_Source_Composition::http();
		}
		return $this->http;
	}

	/** Storage, composed on first use. */
	private function storage(): object {
		$this->storage ??= new Free_Library_Local_Storage( false );
		return $this->storage;
	}

	/**
	 * What went wrong, in words for an administrator.
	 *
	 * @param string $reason Finite reason.
	 */
	private static function error( string $reason ): WP_Error {
		$known                    = array(
			'forbidden'   => array( 403, __( 'Only an administrator can change this.', 'free-library' ) ),
			'unknown'     => array( 404, __( 'There is no such language pack.', 'free-library' ) ),
			'busy'        => array( 409, __( 'Another language pack is being fetched. Try again when it is there.', 'free-library' ) ),
			'not_saved'   => array( 500, __( 'The choice could not be saved. Try again.', 'free-library' ) ),
			'files_left'  => array( 500, __( 'Nobody can use it any more, but its files could not be deleted from the upload folder.', 'free-library' ) ),
			'no_folder'   => array( 500, __( 'The language pack could not be written to the upload folder.', 'free-library' ) ),
			'no_room'     => array( 507, __( 'There is not enough room on the server for this language pack.', 'free-library' ) ),
			'not_reached' => array( 502, __( 'The language pack could not be fetched from GitHub. Try again later; what is here already is kept.', 'free-library' ) ),
			'wrong'       => array( 502, __( 'What came from GitHub is not the language pack this library expects, so it was thrown away. Try again.', 'free-library' ) ),
		);
		list( $status, $message ) = $known[ $reason ];
		return new WP_Error( 'speech_model_' . $reason, $message, array( 'status' => $status ) );
	}
}
