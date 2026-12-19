<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Executable regression intentionally contains its domain and CLI substitutes.
/**
 * Isolated transport regression with real private manifest bytes and reader.
 *
 * Conversion and WP-CLI substitutes prove transport behavior only; they do
 * not prove native database execution or command registration in WordPress.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

// phpcs:disable WordPress.WP.AlternativeFunctions -- Real disposable filesystem bytes are required to exercise the actual private manifest reader.
// phpcs:disable Squiz.Commenting.FunctionComment -- Bounded test-only substitutes and closures are not runtime APIs.
// phpcs:disable WordPress.Files.FileName.InvalidClassFileName,Generic.Files.OneObjectStructurePerFile,Universal.Files.SeparateFunctionsFromOO -- One isolated regression deliberately keeps its substitutes and assertions together.
// phpcs:disable WordPress.PHP.YodaConditions.NotYoda -- Exact captured fixture witnesses are compared to their observed postimages.

/** A WP-CLI exit substitute that must escape the transport unchanged. */
final class YouTube_Conversion_CLI_Halt extends RuntimeException {
	public function __construct( public int $status ) {
		parent::__construct( 'controlled-wp-cli-halt' );
	}
}

/** WordPress error substitute retaining deliberately private error material. */
final class WP_Error {
	public function __construct( private string $code, private string $message, private mixed $data = null ) {}

	public function get_error_code(): string {
		return $this->code;
	}

	public function get_error_data(): mixed {
		return $this->data;
	}
}

/** Capture finite output and intentional exit without registering a command. */
final class WP_CLI {
	/**
	 * Captured structured lines.
	 *
	 * @var list<string>
	 */
	public static array $lines = array();
	/**
	 * Captured finite exit statuses.
	 *
	 * @var list<int>
	 */
	public static array $halts = array();
	/**
	 * Number of accidental command registrations.
	 *
	 * @var int
	 */
	public static int $registrations = 0;
	/**
	 * Exact last intentional exit exception.
	 *
	 * @var YouTube_Conversion_CLI_Halt|null
	 */
	public static ?YouTube_Conversion_CLI_Halt $last_halt = null;

	public static function line( string $line ): void {
		self::$lines[] = $line;
	}

	/**
	 * Raise the controlled exit.
	 *
	 * @throws YouTube_Conversion_CLI_Halt For the controlled WP-CLI exit.
	 */
	public static function halt( int $status ): never {
		self::$halts[]   = $status;
		self::$last_halt = new YouTube_Conversion_CLI_Halt( $status );
		throw self::$last_halt;
	}

	public static function add_command( mixed ...$args ): void {
		unset( $args );
		++self::$registrations;
	}
}

/** Domain substitute; does no database, policy, provider or compensating work. */
final class Free_Library_YouTube_Conversion_Command {
	/**
	 * Exact dispatch witnesses.
	 *
	 * @var list<array{operation:string,manifest:array<mixed>,actor:int}>
	 */
	public static array $calls = array();
	/**
	 * Controlled returned value or exception.
	 *
	 * @var mixed
	 */
	public static mixed $response = null;

	public static function apply( array $manifest, int $actor ): mixed {
		return self::dispatch( 'apply', $manifest, $actor );
	}

	public static function restore( array $manifest, int $actor ): mixed {
		return self::dispatch( 'restore', $manifest, $actor );
	}

	/**
	 * Dispatch the controlled response.
	 *
	 * @throws Throwable For a controlled domain exception.
	 */
	private static function dispatch( string $operation, array $manifest, int $actor ): mixed {
		self::$calls[] = array(
			'operation' => $operation,
			'manifest'  => $manifest,
			'actor'     => $actor,
		);
		if ( self::$response instanceof Throwable ) {
			throw self::$response;
		}
		return self::$response;
	}
}

function get_current_user_id(): int {
	return $GLOBALS['yt_cli_actor'];
}

function wp_upload_dir( ?string $time = null, bool $create_dir = true ): array {
	yt_cli_assert( null === $time && false === $create_dir, 'Uploads inspection is passive.' );
	return array( 'basedir' => $GLOBALS['yt_cli_uploads'] );
}

/**
 * Encode the finite summary.
 *
 * @throws RuntimeException For controlled committed-result serialization failure.
 */
function wp_json_encode( mixed $value, int $flags = 0, int $depth = 512 ): string|false {
	++$GLOBALS['yt_cli_json_calls'];
	if ( 'throw' === $GLOBALS['yt_cli_json_fault'] ) {
		throw new RuntimeException( 'PRIVATE-ENCODING-DETAIL' );
	}
	if ( 'false' === $GLOBALS['yt_cli_json_fault'] ) {
		return false;
	}
	return json_encode( $value, $flags, $depth );
}

/**
 * Assert a finite fixture condition.
 *
 * @throws RuntimeException When a finite fixture assertion fails.
 */
function yt_cli_assert( bool $condition, string $message ): void {
	++$GLOBALS['yt_cli_checks'];
	if ( ! $condition ) {
		throw new RuntimeException( esc_html( $message ) );
	}
}

function esc_html( string $text ): string {
	return htmlspecialchars( $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
}

function yt_cli_witness( string $path ): array {
	clearstatcache( true, $path );
	return array( file_get_contents( $path ), array_intersect_key( lstat( $path ), array_flip( array( 'dev', 'ino', 'mode', 'uid', 'size', 'mtime', 'ctime' ) ) ) );
}

/** Remove only this allocated scratch tree, without following filesystem links. */
function yt_cli_remove( string $path ): void {
	if ( is_link( $path ) || ! is_dir( $path ) ) {
		if ( file_exists( $path ) || is_link( $path ) ) {
			yt_cli_assert( unlink( $path ), 'Owned scratch file cleanup succeeds.' );
		}
		return;
	}
	foreach ( scandir( $path ) as $entry ) {
		if ( '.' !== $entry && '..' !== $entry ) {
			yt_cli_remove( $path . DIRECTORY_SEPARATOR . $entry );
		}
	}
	yt_cli_assert( rmdir( $path ), 'Owned scratch directory cleanup succeeds.' );
}

/** One invocation proves exact output, dispatch, current actor and held input. */
function yt_cli_invoke( Free_Library_YouTube_Conversion_CLI $cli, array $args, array $flags, mixed $response, string $outcome, bool $dispatch, ?array $expected_summary = null ): void {
	++$GLOBALS['yt_cli_invocations'];
	WP_CLI::$lines                                     = array();
	WP_CLI::$halts                                     = array();
	WP_CLI::$last_halt                                 = null;
	Free_Library_YouTube_Conversion_Command::$response = $response;
	$before_calls                                      = count( Free_Library_YouTube_Conversion_Command::$calls );
	$before_json                                       = $GLOBALS['yt_cli_json_calls'];
	$input_before                                      = yt_cli_witness( $GLOBALS['yt_cli_manifest_path'] );
	$caught = null;
	ob_start();
	try {
		$cli( $args, $flags );
	} catch ( YouTube_Conversion_CLI_Halt $halt ) {
		$caught = $halt;
	} finally {
		$printed = ob_get_clean();
	}
	yt_cli_assert( '' === $printed && 1 === count( WP_CLI::$lines ) && 0 === WP_CLI::$registrations, 'Exactly one captured line and no registration or uncaptured output.' );
	$decoded   = json_decode( WP_CLI::$lines[0], true, 128, JSON_THROW_ON_ERROR );
	$operation = 1 === count( $args ) && in_array( $args[0] ?? null, array( 'apply', 'restore' ), true ) ? $args[0] : null;
	$expected  = $expected_summary ?? array(
		'schema_version' => 1,
		'family'         => 'legacy_youtube',
		'operation'      => $operation,
		'outcome'        => $outcome,
	);
	yt_cli_assert( $expected === $decoded, 'Only the exact finite summary is emitted.' );
	yt_cli_assert( $before_json + ( null !== $expected_summary || 'committed_unreported' === $outcome ? 1 : 0 ) === $GLOBALS['yt_cli_json_calls'], 'Committed output encodes once and finite failure output needs no serialization retry.' );
	yt_cli_assert( 'completed' === $outcome ? null === $caught && array() === WP_CLI::$halts : $caught === WP_CLI::$last_halt && $caught instanceof YouTube_Conversion_CLI_Halt && 1 === $caught->status && array( 1 ) === WP_CLI::$halts, 'Intentional halt escapes unchanged once with the expected exit status.' );
	$after_calls = count( Free_Library_YouTube_Conversion_Command::$calls );
	yt_cli_assert( $before_calls + ( $dispatch ? 1 : 0 ) === $after_calls, 'Dispatch count excludes invalid ingress and any compensation.' );
	if ( $dispatch ) {
		yt_cli_assert(
			array(
				'operation' => $operation,
				'manifest'  => $GLOBALS['yt_cli_manifest'],
				'actor'     => $GLOBALS['yt_cli_actor'],
			) === Free_Library_YouTube_Conversion_Command::$calls[ $before_calls ],
			'Domain receives the same explicit actor and exact held decoded input.'
		);
	}
	yt_cli_assert( $input_before === yt_cli_witness( $GLOBALS['yt_cli_manifest_path'] ), 'Original input bytes and native identity remain unchanged.' );
	foreach ( array( 'PRIVATE-FACT', 'PRIVATE-LOCATOR', 'PRIVATE-STAGE', 'PRIVATE-MESSAGE', 'PRIVATE-ENCODING-DETAIL', 'item_id', 'preimage', $GLOBALS['yt_cli_manifest_path'] ) as $secret ) {
		yt_cli_assert( ! str_contains( WP_CLI::$lines[0], $secret ), 'Private values and identifiers never reach CLI output.' );
	}
}

/** Build only the finite domain completion shape accepted by this transport. */
function yt_cli_result( string $operation, bool $replay = false, bool $cache = true ): array {
	$result = array(
		'schema_version'    => $GLOBALS['yt_cli_manifest']['schema_version'],
		'family'            => 'legacy_youtube',
		'manifest_digest'   => $GLOBALS['yt_cli_canonical_digest'],
		'replay'            => $replay,
		'committed'         => true,
		'followup_required' => ! $cache,
		'items'             => array(),
		'cache_completed'   => $cache,
	);
	if ( 'restore' === $operation ) {
		$result['operation'] = 'restore';
	}
	foreach ( $GLOBALS['yt_cli_manifest']['items'] as $index => $item ) {
		$result['items'][] = array(
			'item_id'          => $item['item_id'],
			'action'           => $item['action'],
			'content_revision' => $index + 1,
			'apply' === $operation ? 'created_version_id' : 'deleted_version_id' => in_array( $item['action'], array( 'backfill_and_project', 'backfill_and_retire' ), true ) ? $index + 1 : null,
		);
	}
	return $result;
}

function yt_cli_summary( string $operation, bool $replay = false, bool $cache = true ): array {
	return array(
		'schema_version'    => 1,
		'family'            => 'legacy_youtube',
		'operation'         => $operation,
		'outcome'           => $cache ? 'completed' : 'committed_followup_required',
		'manifest_sha256'   => $GLOBALS['yt_cli_file_hash'],
		'manifest_digest'   => $GLOBALS['yt_cli_canonical_digest'],
		'selected_count'    => count( $GLOBALS['yt_cli_manifest']['items'] ),
		'replay'            => $replay,
		'committed'         => true,
		'cache_completed'   => $cache,
		'followup_required' => ! $cache,
	);
}

$GLOBALS['yt_cli_checks']      = 0;
$GLOBALS['yt_cli_invocations'] = 0;
$GLOBALS['yt_cli_actor']       = 73;
$GLOBALS['yt_cli_json_calls']  = 0;
$GLOBALS['yt_cli_json_fault']  = '';
$yt_root                       = sys_get_temp_dir() . '/free-library-youtube-cli-' . bin2hex( random_bytes( 8 ) );
$yt_private                    = $yt_root . '/private';
$yt_wp                         = $yt_root . '/wordpress';
$yt_uploads                    = $yt_root . '/uploads';

try {
	foreach ( array( $yt_root, $yt_private, $yt_wp, $yt_uploads ) as $yt_dir ) {
		yt_cli_assert( mkdir( $yt_dir, 0700 ) && chmod( $yt_dir, 0700 ), 'Disposable directories are private.' );
	}
	yt_cli_assert( function_exists( 'posix_geteuid' ), 'Real ownership proof is available for this fixture.' );
	define( 'ABSPATH', $yt_wp . '/' );
	$GLOBALS['yt_cli_uploads'] = $yt_uploads;
	foreach ( array( 2, 1 ) as $yt_schema ) {
		$GLOBALS['yt_cli_manifest']         = array(
			'schema_version' => $yt_schema,
			'family'         => 'legacy_youtube',
			'items'          => array(
				array(
					'item_id'  => 41,
					'action'   => 'retain',
					'preimage' => 'PRIVATE-FACT',
					'locator'  => 'PRIVATE-LOCATOR',
				),
				array(
					'item_id'  => 52,
					'action'   => 1 === $yt_schema ? 'project' : 'retire',
					'preimage' => 'PRIVATE-FACT',
					'locator'  => 'PRIVATE-LOCATOR',
				),
				array(
					'item_id'  => 63,
					'action'   => 1 === $yt_schema ? 'backfill_and_project' : 'backfill_and_retire',
					'preimage' => 'PRIVATE-FACT',
					'locator'  => 'PRIVATE-LOCATOR',
				),
			),
		);
		$yt_bytes                           = json_encode( $GLOBALS['yt_cli_manifest'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR ) . "\n";
		$GLOBALS['yt_cli_manifest_path']    = $yt_private . '/manifest.json';
		$GLOBALS['yt_cli_file_hash']        = hash( 'sha256', $yt_bytes );
		$GLOBALS['yt_cli_canonical_digest'] = hash( 'sha256', json_encode( $GLOBALS['yt_cli_manifest'], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR ) );
		yt_cli_assert( $GLOBALS['yt_cli_file_hash'] !== $GLOBALS['yt_cli_canonical_digest'] && strlen( $yt_bytes ) === file_put_contents( $GLOBALS['yt_cli_manifest_path'], $yt_bytes ) && chmod( $GLOBALS['yt_cli_manifest_path'], 0600 ), 'Exact file bytes and canonical digest are distinct and private.' );
		$yt_original = yt_cli_witness( $GLOBALS['yt_cli_manifest_path'] );
		require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-youtube-conversion-cli.php';
		yt_cli_assert( 0 === WP_CLI::$registrations && ( 1 === $yt_schema || array() === Free_Library_YouTube_Conversion_Command::$calls ), 'Class loading remains passive and unregistered.' );
		$yt_cli   = new Free_Library_YouTube_Conversion_CLI();
		$yt_flags = array(
			'manifest'        => $GLOBALS['yt_cli_manifest_path'],
			'manifest-sha256' => $GLOBALS['yt_cli_file_hash'],
			'yes'             => true,
		);
		foreach ( array( 'apply', 'restore' ) as $yt_operation ) {
			foreach ( array( array( false, true ), array( true, true ), array( false, false ), array( true, false ), array( true, true ) ) as $yt_completion ) {
				yt_cli_invoke( $yt_cli, array( $yt_operation ), $yt_flags, yt_cli_result( $yt_operation, $yt_completion[0], $yt_completion[1] ), $yt_completion[1] ? 'completed' : 'committed_followup_required', true, yt_cli_summary( $yt_operation, $yt_completion[0], $yt_completion[1] ) );
			}
			foreach ( array( 'false', 'throw' ) as $yt_fault ) {
				$GLOBALS['yt_cli_json_fault'] = $yt_fault;
				yt_cli_invoke( $yt_cli, array( $yt_operation ), $yt_flags, yt_cli_result( $yt_operation ), 'committed_unreported', true );
			}
			$GLOBALS['yt_cli_json_fault'] = '';
			foreach ( array( 'not_committed', 'unknown', 'committed_drift' ) as $yt_outcome ) {
				yt_cli_invoke(
					$yt_cli,
					array( $yt_operation ),
					$yt_flags,
					new WP_Error(
						'youtube_conversion_' . $yt_operation . '_failed',
						'PRIVATE-MESSAGE',
						array(
							'stage'   => 'PRIVATE-STAGE',
							'outcome' => $yt_outcome,
						)
					),
					$yt_outcome,
					true
				);
			}
			foreach ( array(
				null,
				false,
				1,
				'PRIVATE-FACT',
				new stdClass(),
				new RuntimeException( 'PRIVATE-MESSAGE' ),
				new WP_Error(
					'wrong_code',
					'PRIVATE-MESSAGE',
					array(
						'stage'   => 'PRIVATE-STAGE',
						'outcome' => 'not_committed',
					)
				),
				new WP_Error(
					'youtube_conversion_' . $yt_operation . '_failed',
					'PRIVATE-MESSAGE',
					array(
						'stage'   => 1,
						'outcome' => 'not_committed',
					)
				),
				new WP_Error(
					'youtube_conversion_' . $yt_operation . '_failed',
					'PRIVATE-MESSAGE',
					array(
						'stage'   => 'PRIVATE-STAGE',
						'outcome' => 'completed',
					)
				),
				new WP_Error(
					'youtube_conversion_' . $yt_operation . '_failed',
					'PRIVATE-MESSAGE',
					array(
						'stage'   => 'PRIVATE-STAGE',
						'outcome' => 'not_committed',
						'private' => 'PRIVATE-FACT',
					)
				),
			) as $yt_bad_response ) {
				yt_cli_invoke( $yt_cli, array( $yt_operation ), $yt_flags, $yt_bad_response, 'unknown', true );
			}
			$yt_valid = yt_cli_result( $yt_operation );
			foreach ( array_keys( $yt_valid ) as $yt_key ) {
				$yt_bad = $yt_valid;
				unset( $yt_bad[ $yt_key ] );
				yt_cli_invoke( $yt_cli, array( $yt_operation ), $yt_flags, $yt_bad, 'unknown', true );
			}
			$yt_bad            = $yt_valid;
			$yt_bad['private'] = 'PRIVATE-FACT';
			yt_cli_invoke( $yt_cli, array( $yt_operation ), $yt_flags, $yt_bad, 'unknown', true );
			foreach ( array(
				'schema_version'    => array( (string) $yt_schema, 1 === $yt_schema ? 2 : 1 ),
				'family'            => array( 'other', null ),
				'manifest_digest'   => array( str_repeat( 'A', 64 ), str_repeat( 'a', 63 ), false ),
				'replay'            => array( 0, 'true' ),
				'committed'         => array( false, 1 ),
				'cache_completed'   => array( 1, null ),
				'followup_required' => array( 0, true ),
				'items'             => array(
					null,
					array(),
					array( $yt_valid['items'][0] ),
					array_fill( 0, 26, $yt_valid['items'][0] ),
					array( null, false, 1 ),
					array(
						1 => $yt_valid['items'][0],
						2 => $yt_valid['items'][1],
						3 => $yt_valid['items'][2],
					),
				),
			) as $yt_field => $yt_values ) {
				foreach ( $yt_values as $yt_value ) {
					$yt_bad              = $yt_valid;
					$yt_bad[ $yt_field ] = $yt_value;
					yt_cli_invoke( $yt_cli, array( $yt_operation ), $yt_flags, $yt_bad, 'unknown', true );
				}
			}
			if ( 'restore' === $yt_operation ) {
				foreach ( array( 'apply', false, null ) as $yt_wrong_operation ) {
					$yt_bad              = $yt_valid;
					$yt_bad['operation'] = $yt_wrong_operation;
					yt_cli_invoke( $yt_cli, array( $yt_operation ), $yt_flags, $yt_bad, 'unknown', true );
				}
			}
			$yt_version_key = 'apply' === $yt_operation ? 'created_version_id' : 'deleted_version_id';
			foreach ( array(
				'item_id'          => array( 0, 99, '41' ),
				'action'           => array( 'backfill_and_project', 'invalid', 1 ),
				'content_revision' => array( 0, -1, '0', false ),
				$yt_version_key    => array( 0, -1, '0', false ),
			) as $yt_field => $yt_values ) {
				foreach ( $yt_values as $yt_value ) {
					$yt_bad                          = $yt_valid;
					$yt_bad['items'][0][ $yt_field ] = $yt_value;
					yt_cli_invoke( $yt_cli, array( $yt_operation ), $yt_flags, $yt_bad, 'unknown', true );
				}
			}
			foreach ( array_keys( $yt_valid['items'][0] ) as $yt_key ) {
				$yt_bad = $yt_valid;
				unset( $yt_bad['items'][0][ $yt_key ] );
				yt_cli_invoke( $yt_cli, array( $yt_operation ), $yt_flags, $yt_bad, 'unknown', true );
			}
			$yt_bad                        = $yt_valid;
			$yt_bad['items'][0]['private'] = 'PRIVATE-FACT';
			yt_cli_invoke( $yt_cli, array( $yt_operation ), $yt_flags, $yt_bad, 'unknown', true );
			$yt_bad          = $yt_valid;
			$yt_bad['items'] = array_reverse( $yt_bad['items'] );
			yt_cli_invoke( $yt_cli, array( $yt_operation ), $yt_flags, $yt_bad, 'unknown', true );
		}

		foreach ( array(
			array(),
			array( 'apply', 'restore' ),
			array( 'APPLY' ),
			array( 'delete' ),
			array(
				0 => 'apply',
				1 => null,
			),
			array( 1 => 'apply' ),
		) as $yt_args ) {
			yt_cli_invoke( $yt_cli, $yt_args, $yt_flags, yt_cli_result( 'apply' ), 'not_committed', false );
		}
		foreach ( array_keys( $yt_flags ) as $yt_key ) {
			$yt_bad_flags = $yt_flags;
			unset( $yt_bad_flags[ $yt_key ] );
			yt_cli_invoke( $yt_cli, array( 'apply' ), $yt_bad_flags, yt_cli_result( 'apply' ), 'not_committed', false );
		}
		$yt_bad_flags          = $yt_flags;
		$yt_bad_flags['extra'] = true;
		yt_cli_invoke( $yt_cli, array( 'apply' ), $yt_bad_flags, yt_cli_result( 'apply' ), 'not_committed', false );
		foreach ( array(
			'yes'             => array( false, 1, 'true', null ),
			'manifest'        => array( null, array(), 'relative.json', $yt_private . '/absent.json' ),
			'manifest-sha256' => array( null, array(), str_repeat( '0', 64 ), strtoupper( $GLOBALS['yt_cli_file_hash'] ), $GLOBALS['yt_cli_canonical_digest'] ),
		) as $yt_field => $yt_values ) {
			foreach ( $yt_values as $yt_value ) {
				$yt_bad_flags              = $yt_flags;
				$yt_bad_flags[ $yt_field ] = $yt_value;
				yt_cli_invoke( $yt_cli, array( 'apply' ), $yt_bad_flags, yt_cli_result( 'apply' ), 'not_committed', false );
			}
		}
		foreach ( array( 0, -1 ) as $yt_actor ) {
			$GLOBALS['yt_cli_actor'] = $yt_actor;
			yt_cli_invoke( $yt_cli, array( 'apply' ), $yt_flags, yt_cli_result( 'apply' ), 'not_committed', false );
		}
		$GLOBALS['yt_cli_actor'] = 73;
		foreach ( array( '{', '[]', '{}', 'null' ) as $yt_bad_bytes ) {
			$yt_bad_path = $yt_private . '/invalid.json';
			yt_cli_assert( strlen( $yt_bad_bytes ) === file_put_contents( $yt_bad_path, $yt_bad_bytes ) && chmod( $yt_bad_path, 0600 ), 'Invalid private input is allocated.' );
			$yt_bad_flags  = array(
				'manifest'        => $yt_bad_path,
				'manifest-sha256' => hash( 'sha256', $yt_bad_bytes ),
				'yes'             => true,
			);
			$yt_bad_before = yt_cli_witness( $yt_bad_path );
			yt_cli_invoke( $yt_cli, array( 'restore' ), $yt_bad_flags, yt_cli_result( 'restore' ), 'not_committed', false );
			yt_cli_assert( $yt_bad_before === yt_cli_witness( $yt_bad_path ), 'Invalid held input remains unchanged.' );
		}
		yt_cli_assert( $yt_original === yt_cli_witness( $GLOBALS['yt_cli_manifest_path'] ) && 0 === WP_CLI::$registrations, 'Original file and unregistered class persist through every case.' );
	}
	echo 'YouTube conversion CLI isolated transport regression passed: ' . (int) $GLOBALS['yt_cli_invocations'] . " cases.\n";
} finally {
	if ( is_dir( $yt_root ) ) {
		yt_cli_remove( $yt_root );
	}
}
