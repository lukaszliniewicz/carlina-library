<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase,WordPress.Files.FileName.InvalidClassFileName -- Standalone command fixture uses production ABI names and the focused runner filename.
/**
 * Periodical maintenance transport completion with passive backend reports.
 *
 * @package FreeLibrary\Tests
 */

// phpcs:disable WordPress.Files.FileName.InvalidClassFileName,Universal.Files.SeparateFunctionsFromOO.Mixed,Generic.Files.OneObjectStructurePerFile.MultipleFound -- Standalone finite doubles preserve the native ABI.
define( 'ABSPATH', __DIR__ . '/' );
define( 'WP_CLI', true );

/** Fixed CLI termination signal. */
class Free_Library_Periodical_CLI_Failure extends RuntimeException {}

/** Fixed passive error report. */
class WP_Error {
	/**
	 * Fixed diagnostic.
	 *
	 * @var string
	 */
	private string $message;

	/**
	 * Construct the passive report.
	 *
	 * @param string $code Fixed code.
	 * @param string $message Fixed diagnostic.
	 */
	public function __construct( string $code, string $message ) {
		$this->message = $message;
	}

	/**
	 * Read the fixed diagnostic.
	 *
	 * @return string
	 */
	public function get_error_message(): string {
		return $this->message;
	}
}

/** Passive CLI output and termination observer. */
class WP_CLI {
	/**
	 * Structured reports.
	 *
	 * @var list<string>
	 */
	public static array $lines = array();
	/**
	 * Positive completion messages.
	 *
	 * @var list<string>
	 */
	public static array $successes = array();

	/**
	 * Ignore registration of the passive command declarations.
	 *
	 * @param string $name Command name.
	 * @param string $handler Handler name.
	 * @return void
	 */
	public static function add_command( string $name, string $handler ): void {}

	/**
	 * Record one structured report.
	 *
	 * @param string $line JSON report.
	 * @return void
	 */
	public static function line( string $line ): void {
		self::$lines[] = $line;
	}

	/**
	 * Record positive completion.
	 *
	 * @param string $message Fixed output.
	 * @return void
	 */
	public static function success( string $message ): void {
		self::$successes[] = $message;
	}

	/**
	 * Model native command termination.
	 *
	 * @param string $message Fixed diagnostic.
	 * @return never
	 * @throws Free_Library_Periodical_CLI_Failure Expected command termination.
	 */
	public static function error( string $message ): never {
		throw new Free_Library_Periodical_CLI_Failure( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Fixed CLI test termination; no browser output.
	}
}

/** Passive backend result and mutation-attempt observer. */
class Free_Library_Periodical_Cover_Collage {
	/**
	 * Fixed enqueue report.
	 *
	 * @var mixed
	 */
	public static mixed $enqueue;
	/**
	 * Fixed audit report.
	 *
	 * @var mixed
	 */
	public static mixed $audit;
	/**
	 * Fixed processing report.
	 *
	 * @var array
	 */
	public static array $processing;
	/**
	 * Explicit enqueue attempts.
	 *
	 * @var int
	 */
	public static int $enqueue_calls = 0;
	/**
	 * Explicit process bounds.
	 *
	 * @var list<array{int,int}>
	 */
	public static array $process_calls = array();

	/**
	 * Return the fixed enqueue result.
	 *
	 * @return mixed
	 */
	public static function queue_all_periodicals(): mixed {
		++self::$enqueue_calls;
		return self::$enqueue;
	}

	/**
	 * Return the fixed processing result.
	 *
	 * @param int $limit Requested item bound.
	 * @param int $budget Requested time bound.
	 * @return array
	 */
	public static function process_queue( int $limit, int $budget ): array {
		self::$process_calls[] = array( $limit, $budget );
		return self::$processing;
	}

	/**
	 * Return the fixed audit result.
	 *
	 * @return mixed
	 */
	public static function audit_all_periodicals(): mixed {
		return self::$audit;
	}
}

/**
 * Admit the finite error double.
 *
 * @param mixed $value Raw report.
 * @return bool
 */
function is_wp_error( mixed $value ): bool {
	return $value instanceof WP_Error;
}

/**
 * Normalize the synthetic command phase.
 *
 * @param string $value Fixed phase.
 * @return string
 */
function sanitize_key( string $value ): string {
	return strtolower( $value );
}

/**
 * Encode only fixed synthetic reports.
 *
 * @param mixed $value Fixed report.
 * @param int   $flags Native JSON flags.
 * @return string|false
 */
function wp_json_encode( mixed $value, int $flags = 0 ): string|false {
	return json_encode( $value, $flags ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Standalone WordPress double.
}

/**
 * Execute one fixed transport case and observe its actual completion.
 *
 * @param string              $phase Requested phase.
 * @param array<string,mixed> $flags Fixed options.
 * @param bool                $fails Expected failure.
 * @param int                 $reports Expected structured reports.
 * @return void
 * @throws RuntimeException Failed behavioral assertion.
 */
function free_library_periodical_cli_case( string $phase, array $flags, bool $fails, int $reports = 1 ): void {
	WP_CLI::$lines     = array();
	WP_CLI::$successes = array();
	$failed            = false;
	try {
		( new Free_Library_CLI() )->periodical_cover_collages( array( $phase ), $flags );
	} catch ( Free_Library_Periodical_CLI_Failure $error ) {
		$failed = true;
	}
	if ( $failed !== $fails || count( WP_CLI::$successes ) !== ( $fails ? 0 : 1 ) || count( WP_CLI::$lines ) !== $reports ) {
		throw new RuntimeException( 'Periodical CLI completion disagrees with its fixed backend result.' );
	}
	foreach ( WP_CLI::$lines as $line ) {
		if ( ! is_array( json_decode( $line, true, 512, JSON_THROW_ON_ERROR ) ) ) {
			throw new RuntimeException( 'The partial report must remain readable JSON.' );
		}
	}
}

require dirname( __DIR__ ) . '/free-library/includes/class-free-library-cli.php';

$healthy_audit                                     = array(
	'periodicals' => 1,
	'counts'      => array(
		'current' => 1,
		'missing' => 0,
		'stale'   => 0,
		'manual'  => 0,
		'empty'   => 0,
		'error'   => 0,
	),
	'queue'       => array(
		'total'       => 0,
		'processable' => 0,
		'terminal'    => 0,
		'invalid'     => 0,
	),
	'parents'     => array(),
);
Free_Library_Periodical_Cover_Collage::$audit      = $healthy_audit;
Free_Library_Periodical_Cover_Collage::$enqueue    = array(
	'periodicals' => 1,
	'queued'      => 1,
	'errors'      => array(),
);
Free_Library_Periodical_Cover_Collage::$processing = array(
	'processed'       => 1,
	'success'         => 1,
	'failed'          => 0,
	'skipped'         => 0,
	'remaining'       => 0,
	'terminal'        => 0,
	'locked'          => false,
	'time_budget_hit' => false,
);
foreach ( array( 'preflight', 'verify' ) as $phase ) {
	free_library_periodical_cli_case( $phase, array(), false );
}
free_library_periodical_cli_case( 'apply', array( 'yes' => true ), false );
free_library_periodical_cli_case(
	'apply',
	array(
		'yes'         => true,
		'process'     => true,
		'limit'       => 1000,
		'time-budget' => 1000,
	),
	false
);
if ( array( array( 100, 300 ) ) !== Free_Library_Periodical_Cover_Collage::$process_calls ) {
	throw new RuntimeException( 'Explicit processing must retain its transport bounds.' );
}
$enqueue_before = Free_Library_Periodical_Cover_Collage::$enqueue_calls;
free_library_periodical_cli_case( 'apply', array(), true, 0 );
free_library_periodical_cli_case( 'verify', array( 'process' => true ), true, 0 );
free_library_periodical_cli_case( 'preflight', array( 'limit' => 1 ), true, 0 );
if ( Free_Library_Periodical_Cover_Collage::$enqueue_calls !== $enqueue_before ) {
	throw new RuntimeException( 'Refused transport input must not enqueue work.' );
}

Free_Library_Periodical_Cover_Collage::$enqueue['errors'] = array(
	array(
		'parent_id' => 7,
		'code'      => 'periodical_cover_queue_exception',
	),
);
free_library_periodical_cli_case( 'apply', array( 'yes' => true ), true );
Free_Library_Periodical_Cover_Collage::$enqueue['errors'] = array();
Free_Library_Periodical_Cover_Collage::$audit             = new WP_Error( 'periodical_cover_parent_query_failed', 'Fixed audit failure.' );
free_library_periodical_cli_case( 'apply', array( 'yes' => true ), true );
free_library_periodical_cli_case( 'preflight', array(), true, 0 );

foreach ( array( 'invalid', 'terminal' ) as $blocked_field ) {
	Free_Library_Periodical_Cover_Collage::$audit                            = $healthy_audit;
	Free_Library_Periodical_Cover_Collage::$audit['queue'][ $blocked_field ] = 1;
	foreach ( array( 'preflight', 'verify', 'apply' ) as $phase ) {
		free_library_periodical_cli_case( $phase, 'apply' === $phase ? array( 'yes' => true ) : array(), true );
	}
}
Free_Library_Periodical_Cover_Collage::$audit = $healthy_audit;
foreach ( array( 'failed', 'locked' ) as $failure_field ) {
	$before = Free_Library_Periodical_Cover_Collage::$processing;
	Free_Library_Periodical_Cover_Collage::$processing[ $failure_field ] = 'locked' === $failure_field ? true : 1;
	free_library_periodical_cli_case(
		'apply',
		array(
			'yes'     => true,
			'process' => true,
		),
		true
	);
	Free_Library_Periodical_Cover_Collage::$processing = $before;
}
foreach ( array( 'missing', 'stale', 'error' ) as $failed_count ) {
	Free_Library_Periodical_Cover_Collage::$audit                            = $healthy_audit;
	Free_Library_Periodical_Cover_Collage::$audit['counts'][ $failed_count ] = 1;
	free_library_periodical_cli_case( 'verify', array(), true );
}
Free_Library_Periodical_Cover_Collage::$audit                         = $healthy_audit;
Free_Library_Periodical_Cover_Collage::$processing['remaining']       = 5;
Free_Library_Periodical_Cover_Collage::$processing['time_budget_hit'] = true;
free_library_periodical_cli_case(
	'apply',
	array(
		'yes'     => true,
		'process' => true,
	),
	false
);

fwrite( STDOUT, "Periodical CLI completion tests passed.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Fixed standalone result.
