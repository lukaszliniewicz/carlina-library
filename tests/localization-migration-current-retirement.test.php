<?php
/**
 * Regression for retiring the historical localization migration apply command.
 *
 * @package FreeLibraryTests
 */

// phpcs:ignoreFile WordPress.Files.FileName.NotHyphenatedLowercase, WordPress.Files.FileName.InvalidClassFileName -- The required dotted filename and WP_CLI double belong to this isolated executable fixture.

declare( strict_types=1 );

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- This isolated executable fixture requires separate WP_CLI and reconciliation doubles.
// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed -- This isolated executable fixture requires global WordPress function doubles.

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ );
}

if ( ! defined( 'WP_CLI' ) ) {
	define( 'WP_CLI', true );
}

$GLOBALS['localization_migration_test_options']        = array();
$GLOBALS['localization_migration_test_option_reads']   = array();
$GLOBALS['localization_migration_test_provider_calls'] = 0;
$GLOBALS['localization_migration_test_writes']         = 0;

/** WP-CLI double whose error method deliberately returns to exercise guards. */
final class WP_CLI {
	/**
	 * Captured errors.
	 *
	 * @var list<string>
	 */
	public static array $errors = array();
	/**
	 * Captured output lines.
	 *
	 * @var list<string>
	 */
	public static array $lines = array();
	/**
	 * Captured success messages.
	 *
	 * @var list<string>
	 */
	public static array $successes = array();

	/**
	 * Ignore command registration for the isolated command fixture.
	 *
	 * @param mixed ...$args Registration arguments supplied by the loaded CLI file.
	 * @return void
	 */
	public static function add_command( mixed ...$args ): void {
		unset( $args );
	}

	/**
	 * Capture a command error without exiting.
	 *
	 * @param string $message Error message.
	 * @return void
	 */
	public static function error( string $message ): void {
		self::$errors[] = $message;
	}

	/**
	 * Capture a command output line.
	 *
	 * @param string $message Output line.
	 * @return void
	 */
	public static function line( string $message ): void {
		self::$lines[] = $message;
	}

	/**
	 * Capture a command success message.
	 *
	 * @param string $message Success message.
	 * @return void
	 */
	public static function success( string $message ): void {
		self::$successes[] = $message;
	}

	/** Reset captured CLI output between invocations. */
	public static function reset(): void {
		self::$errors    = array();
		self::$lines     = array();
		self::$successes = array();
	}
}

/** Reconciliation double marking every path into the migration boundary. */
final class Free_Library_Reconciliation {
	/**
	 * Exact reconciliation dispatches.
	 *
	 * @var list<array{phase: string, check_drive: bool}>
	 */
	public static array $calls = array();

	/**
	 * Route preflight through the controlled reconciliation boundary.
	 *
	 * @param bool $check_drive Whether provider validation was requested.
	 * @return array{errors: list<mixed>, verified: bool} Controlled report.
	 */
	public static function preflight( bool $check_drive ): array {
		return self::dispatch( 'preflight', $check_drive );
	}

	/**
	 * Route apply through the controlled reconciliation boundary.
	 *
	 * @param bool $check_drive Whether provider validation was requested.
	 * @return array{errors: list<mixed>, verified: bool} Controlled report.
	 */
	public static function apply( bool $check_drive ): array {
		return self::dispatch( 'apply', $check_drive );
	}

	/**
	 * Route verify through the controlled reconciliation boundary.
	 *
	 * @param bool $check_drive Whether provider validation was requested.
	 * @return array{errors: list<mixed>, verified: bool} Controlled report.
	 */
	public static function verify( bool $check_drive ): array {
		return self::dispatch( 'verify', $check_drive );
	}

	/**
	 * Record the boundary that owns provider and persistent work.
	 *
	 * @param string $phase       Reconciliation phase.
	 * @param bool   $check_drive Whether provider validation was requested.
	 * @return array{errors: list<mixed>, verified: bool} Controlled report.
	 */
	private static function dispatch( string $phase, bool $check_drive ): array {
		self::$calls[] = array(
			'phase'       => $phase,
			'check_drive' => $check_drive,
		);
		if ( $check_drive ) {
			++$GLOBALS['localization_migration_test_provider_calls'];
		}
		if ( in_array( $phase, array( 'apply', 'verify' ), true ) ) {
			++$GLOBALS['localization_migration_test_writes'];
		}

		return array(
			'errors'   => array(),
			'verified' => true,
		);
	}
}

/**
 * Read the isolated option map and record the exact option/default pair.
 *
 * @param string $option       Option name.
 * @param mixed  $default_value Value returned when the option is absent.
 * @return mixed Stored option value or default.
 */
function get_option( string $option, mixed $default_value = false ): mixed {
	$GLOBALS['localization_migration_test_option_reads'][] = array(
		'option'  => $option,
		'default' => $default_value,
	);

	if ( array_key_exists( $option, $GLOBALS['localization_migration_test_options'] ) ) {
		return $GLOBALS['localization_migration_test_options'][ $option ];
	}

	return $default_value;
}

/**
 * Count any direct option write attempted by the command.
 *
 * @param string $option   Option name.
 * @param mixed  $value    Option value.
 * @param mixed  $autoload Autoload setting.
 * @return bool Always true for this isolated fixture.
 */
function update_option( string $option, mixed $value, mixed $autoload = null ): bool {
	unset( $option, $value, $autoload );
	++$GLOBALS['localization_migration_test_writes'];
	return true;
}

/**
 * Count any direct option insertion attempted by the command.
 *
 * @param string $option     Option name.
 * @param mixed  $value      Option value.
 * @param string $deprecated Unused compatibility argument.
 * @param mixed  $autoload   Autoload setting.
 * @return bool Always true for this isolated fixture.
 */
function add_option( string $option, mixed $value = '', string $deprecated = '', mixed $autoload = null ): bool {
	unset( $option, $value, $deprecated, $autoload );
	++$GLOBALS['localization_migration_test_writes'];
	return true;
}

/**
 * Count any direct option deletion attempted by the command.
 *
 * @param string $option Option name.
 * @return bool Always true for this isolated fixture.
 */
function delete_option( string $option ): bool {
	unset( $option );
	++$GLOBALS['localization_migration_test_writes'];
	return true;
}

/**
 * Normalize the bounded phase string used by this fixture.
 *
 * @param string $key Key to normalize.
 * @return string Normalized key.
 */
function sanitize_key( string $key ): string {
	return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', $key ) ?? '' );
}

/**
 * Return a finite report encoding for the isolated CLI output.
 *
 * @param mixed $value Report value.
 * @param int   $flags Encoding flags, unused by this fixture.
 * @param int   $depth Encoding depth, unused by this fixture.
 * @return string|false Controlled JSON representation.
 */
function wp_json_encode( mixed $value, int $flags = 0, int $depth = 512 ): string|false {
	unset( $value, $flags, $depth );
	return '{}';
}

require_once __DIR__ . '/../free-library/includes/class-free-library-cli.php';

/**
 * Assert one exact fixture invariant.
 *
 * @param bool   $condition Whether the invariant holds.
 * @param string $message   Local fixture diagnostic.
 * @return void
 * @throws RuntimeException When the invariant fails.
 */
function localization_migration_test_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		unset( $message );
		throw new RuntimeException( 'Localization migration regression assertion failed.' );
	}
}

/**
 * Reset the isolated doubles and invoke the actual public WP-CLI method.
 *
 * @param array<int, string>   $args                 Positional command arguments.
 * @param array<string, mixed> $assoc_args          Named command arguments.
 * @param mixed                $version              Stored version value.
 * @param bool                 $version_option_exists Whether the stored marker exists.
 * @return array{calls: array<mixed>, errors: array<mixed>, lines: array<mixed>, successes: array<mixed>, option_reads: array<mixed>, provider_calls: int, writes: int} Captured effects.
 */
function localization_migration_test_invoke(
	array $args,
	array $assoc_args,
	mixed $version,
	bool $version_option_exists = true
): array {
	WP_CLI::reset();
	Free_Library_Reconciliation::$calls                    = array();
	$GLOBALS['localization_migration_test_options']        = $version_option_exists ? array( 'free_library_version' => $version ) : array();
	$GLOBALS['localization_migration_test_option_reads']   = array();
	$GLOBALS['localization_migration_test_provider_calls'] = 0;
	$GLOBALS['localization_migration_test_writes']         = 0;

	$cli = new Free_Library_CLI();
	$cli->localization_migration( $args, $assoc_args );

	return array(
		'calls'          => Free_Library_Reconciliation::$calls,
		'errors'         => WP_CLI::$errors,
		'lines'          => WP_CLI::$lines,
		'successes'      => WP_CLI::$successes,
		'option_reads'   => $GLOBALS['localization_migration_test_option_reads'],
		'provider_calls' => $GLOBALS['localization_migration_test_provider_calls'],
		'writes'         => $GLOBALS['localization_migration_test_writes'],
	);
}

/**
 * Assert a returned WP-CLI error stops before any provider or write boundary.
 *
 * @param array<string, mixed> $result              Captured invocation effects.
 * @param string               $label               Case label for fixture assertions.
 * @param bool                 $expect_version_read Whether the marker must have been read.
 * @return void
 */
function localization_migration_test_assert_refused( array $result, string $label, bool $expect_version_read ): void {
	localization_migration_test_assert( 1 === count( $result['errors'] ), $label . ': exactly one WP-CLI error is reported.' );
	localization_migration_test_assert( array() === $result['calls'], $label . ': reconciliation is not called.' );
	localization_migration_test_assert( array() === $result['lines'] && array() === $result['successes'], $label . ': success output is not emitted after a returning error.' );
	localization_migration_test_assert( 0 === $result['provider_calls'], $label . ': no provider work occurs.' );
	localization_migration_test_assert( 0 === $result['writes'], $label . ': no persistent writes occur.' );
	$expected_reads = $expect_version_read
		? array(
			array(
				'option'  => 'free_library_version',
				'default' => false,
			),
		)
		: array();
	localization_migration_test_assert( $expected_reads === $result['option_reads'], $label . ': option access matches the apply ordering.' );
}

$current_versions = array( '1.7.0', '1.7.100', '2.0.0' );
foreach ( $current_versions as $version ) {
	$result = localization_migration_test_invoke(
		array( 'apply' ),
		array(
			'yes'         => true,
			'check-drive' => true,
		),
		$version
	);
	localization_migration_test_assert_refused( $result, 'Current version ' . $version, true );
	localization_migration_test_assert( false !== strpos( $result['errors'][0], 'scoped maintenance commands' ), 'Current version refusal directs remaining work to scoped maintenance.' );
}

$invalid_versions = array(
	array(
		'label'  => 'missing',
		'exists' => false,
		'value'  => false,
	),
	array(
		'label'  => 'malformed short version',
		'exists' => true,
		'value'  => '1.7',
	),
	array(
		'label'  => 'malformed suffix',
		'exists' => true,
		'value'  => '1.7.0-beta',
	),
	array(
		'label'  => 'non-string version',
		'exists' => true,
		'value'  => array( '1.6.9' ),
	),
	array(
		'label'  => 'oversized version',
		'exists' => true,
		'value'  => str_repeat( '9', 30 ) . '.0.0',
	),
	array(
		'label'  => 'leading-zero version',
		'exists' => true,
		'value'  => '01.6.9',
	),
);
foreach ( $invalid_versions as $invalid_version ) {
	$result = localization_migration_test_invoke(
		array( 'apply' ),
		array(
			'yes'         => true,
			'check-drive' => true,
		),
		$invalid_version['value'],
		$invalid_version['exists']
	);
	localization_migration_test_assert_refused( $result, $invalid_version['label'], true );
}

$without_confirmation = localization_migration_test_invoke( array( 'apply' ), array( 'check-drive' => true ), '1.6.9' );
localization_migration_test_assert_refused( $without_confirmation, 'Apply without --yes', false );

$older_versions = array( '1.6.9', '1.0.0' );
foreach ( $older_versions as $version ) {
	$result = localization_migration_test_invoke(
		array( 'apply' ),
		array(
			'yes'         => true,
			'check-drive' => true,
		),
		$version
	);
	localization_migration_test_assert(
		array(
			array(
				'phase'       => 'apply',
				'check_drive' => true,
			),
		) === $result['calls'],
		'Older version ' . $version . ' reaches apply with check-drive enabled.'
	);
	localization_migration_test_assert( array() === $result['errors'] && 1 === count( $result['successes'] ), 'Older version ' . $version . ' completes the existing apply dispatch.' );
	localization_migration_test_assert( 1 === $result['provider_calls'] && 1 === $result['writes'], 'Older version ' . $version . ' reaches only the modeled reconciliation side-effect boundary.' );
	localization_migration_test_assert(
		array(
			array(
				'option'  => 'free_library_version',
				'default' => false,
			),
		) === $result['option_reads'],
		'Older version ' . $version . ' reads the stored marker with the required default.'
	);
}

$older_without_drive_check = localization_migration_test_invoke( array( 'apply' ), array( 'yes' => true ), '1.6.9' );
	localization_migration_test_assert(
		array(
			array(
				'phase'       => 'apply',
				'check_drive' => false,
			),
		) === $older_without_drive_check['calls'],
		'Older apply preserves a false check-drive value when the flag is absent.'
	);

	foreach ( array( 'preflight', 'verify' ) as $phase ) {
		foreach (
		array(
			array(
				'exists' => true,
				'value'  => '1.7.0',
			),
			array(
				'exists' => false,
				'value'  => false,
			),
		) as $version_case
		) {
			$result = localization_migration_test_invoke(
				array( $phase ),
				array( 'check-drive' => true ),
				$version_case['value'],
				$version_case['exists']
			);
			localization_migration_test_assert(
				array(
					array(
						'phase'       => $phase,
						'check_drive' => true,
					),
				) === $result['calls'],
				$phase . ' dispatch remains unchanged for current and missing versions.'
			);
			localization_migration_test_assert( array() === $result['option_reads'], $phase . ' does not read the stored version.' );
			localization_migration_test_assert( array() === $result['errors'] && 1 === count( $result['successes'] ), $phase . ' retains its owning dispatch result.' );
		}
	}

	$unknown_phase = localization_migration_test_invoke( array( 'unknown' ), array( 'yes' => true ), '1.6.9' );
	localization_migration_test_assert_refused( $unknown_phase, 'Unknown phase', false );

	echo "localization migration current retirement regression passed\n";
