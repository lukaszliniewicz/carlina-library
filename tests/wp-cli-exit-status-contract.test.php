<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Descriptive contract fixture follows the repository test filename convention.
/**
 * Storage maintenance commands must exit non-zero when their report holds
 * failures, while retained cleanup intent stays a warning so deferred source
 * deletion does not make every run fail.
 *
 * @package FreeLibraryTests
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );
define( 'WP_CLI', true );
define( 'FREE_LIBRARY_PLUGIN_DIR', dirname( __DIR__ ) . '/free-library/' );

/**
 * Raised by the fixture's WP_CLI::error() to model its terminating exit.
 */
final class WP_CLI_Exit extends RuntimeException {}

/**
 * Record WP-CLI output without ending the process.
 */
final class WP_CLI {
	/**
	 * Error messages requested by commands.
	 *
	 * @var list<string>
	 */
	public static $errors = array();
	/**
	 * Warning messages requested by commands.
	 *
	 * @var list<string>
	 */
	public static $warnings = array();
	/**
	 * Success messages requested by commands.
	 *
	 * @var list<string>
	 */
	public static $successes = array();

	/**
	 * Record a registered command.
	 *
	 * @param string $name    Command name.
	 * @param mixed  $handler Handler.
	 * @return void
	 */
	public static function add_command( $name, $handler ) {
		unset( $name, $handler );
	}
	/**
	 * Discard informational output.
	 *
	 * @param mixed $message Message.
	 * @return void
	 */
	public static function line( $message = '' ) {
		unset( $message );
	}
	/**
	 * Discard log output.
	 *
	 * @param mixed $message Message.
	 * @return void
	 */
	public static function log( $message = '' ) {
		unset( $message );
	}
	/**
	 * Record success output.
	 *
	 * @param mixed $message Message.
	 * @return void
	 */
	public static function success( $message = '' ) {
		self::$successes[] = (string) $message;
	}
	/**
	 * Record warning output.
	 *
	 * @param mixed $message Message.
	 * @return void
	 */
	public static function warning( $message = '' ) {
		self::$warnings[] = (string) $message;
	}
	/**
	 * Record an error and model WP-CLI's terminating exit.
	 *
	 * @param mixed $message Message.
	 * @return never
	 * @throws WP_CLI_Exit Always.
	 */
	public static function error( $message = '' ) {
		self::$errors[] = (string) $message;
		throw new WP_CLI_Exit( (string) $message );
	}
}

if ( ! function_exists( 'wp_json_encode' ) ) {
	/**
	 * Encode fixture data as JSON.
	 *
	 * @param mixed $data    Data.
	 * @param int   $options Encoding options.
	 * @param int   $depth   Maximum depth.
	 * @return string|false JSON or failure.
	 */
	function wp_json_encode( $data, $options = 0, $depth = 512 ) {
		return json_encode( $data, $options, $depth );
	}
}
if ( ! function_exists( '__' ) ) {
	/**
	 * Return the fixture text unchanged.
	 *
	 * @param string      $text   Text.
	 * @param string|null $domain Domain.
	 * @return string Text.
	 */
	function __( $text, $domain = null ) {
		unset( $domain );
		return (string) $text;
	}
}
if ( ! function_exists( 'is_wp_error' ) ) {
	/**
	 * Identify fixture error values.
	 *
	 * @param mixed $value Candidate value.
	 * @return bool Whether the value is a WP_Error.
	 */
	function is_wp_error( $value ) {
		return $value instanceof WP_Error;
	}
}
if ( ! class_exists( 'WP_Error', false ) ) {
	/**
	 * Minimal WordPress error value.
	 */
	final class WP_Error {
		/**
		 * Error code.
		 *
		 * @var string
		 */
		private $code;
		/**
		 * Error message.
		 *
		 * @var string
		 */
		private $message;

		/**
		 * Create one error.
		 *
		 * @param string $code    Code.
		 * @param string $message Message.
		 */
		public function __construct( $code = '', $message = '' ) {
			$this->code    = (string) $code;
			$this->message = (string) $message;
		}

		/**
		 * Return the error code.
		 *
		 * @return string Code.
		 */
		public function get_error_code() {
			return $this->code;
		}

		/**
		 * Return the error message.
		 *
		 * @return string Message.
		 */
		public function get_error_message() {
			return $this->message;
		}
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	/**
	 * Lower-case a key that is already clean.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	function sanitize_key( $key ) {
		return strtolower( (string) $key );
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-cli.php';

/**
 * Controlled storage migration service.
 */
final class Free_Library_Migration_Storage {
	/**
	 * Report returned by both entry points.
	 *
	 * @var array<string,mixed>
	 */
	public static $report = array();

	/**
	 * Return the controlled cleanup report.
	 *
	 * @param array<int,int> $ids Attachment IDs.
	 * @param bool           $dry_run Dry run.
	 * @param bool           $delete_source Cleanup request.
	 * @param bool           $offline_confirmed Compatibility flag.
	 * @return array<string,mixed> Report.
	 */
	public static function retry_attachment_cleanup( $ids, $dry_run, $delete_source, $offline_confirmed ) {
		unset( $ids, $dry_run, $delete_source, $offline_confirmed );
		return self::$report;
	}

	/**
	 * Return the controlled migration report.
	 *
	 * @param bool $dry_run Dry run.
	 * @param bool $delete_source Cleanup request.
	 * @param bool $offline_confirmed Compatibility flag.
	 * @return array<string,mixed> Report.
	 */
	public static function migrate_all_media_to_custom_storage( $dry_run, $delete_source, $offline_confirmed ) {
		unset( $dry_run, $delete_source, $offline_confirmed );
		return self::$report;
	}
}

/**
 * Controlled cover backfill service.
 */
final class Free_Library_Migration {
	/**
	 * Backfill result.
	 *
	 * @var array<string,mixed>
	 */
	public static $results = array();

	/**
	 * Return the controlled backfill result.
	 *
	 * @param bool $dry_run Dry run.
	 * @param bool $regenerate Regenerate flag.
	 * @param bool $delete_source Cleanup request.
	 * @param bool $offline_confirmed Compatibility flag.
	 * @return array<string,mixed> Result.
	 */
	public static function migrate_and_generate_thumbnails( $dry_run, $regenerate, $delete_source, $offline_confirmed ) {
		unset( $dry_run, $regenerate, $delete_source, $offline_confirmed );
		return self::$results;
	}
}

/**
 * Controlled media storage scanner.
 */
final class Free_Library_Media_Storage_Migration {
	/**
	 * Scan result.
	 *
	 * @var array<string,mixed>
	 */
	public static $results = array();

	/**
	 * Return the controlled scan result.
	 *
	 * @param int  $cursor Cursor.
	 * @param int  $limit Limit.
	 * @param bool $dry_run Dry run.
	 * @param bool $delete_source Cleanup request.
	 * @param bool $sync_external External sync.
	 * @return array<string,mixed> Result.
	 */
	public static function scan( $cursor, $limit, $dry_run, $delete_source, $sync_external ) {
		unset( $cursor, $limit, $dry_run, $delete_source, $sync_external );
		return self::$results;
	}
}

/**
 * Controlled source schema upgrade.
 */
final class Free_Library_Source_Boundary_Migration {
	/**
	 * Status of the upgrade.
	 *
	 * @var string
	 */
	public static $status = '';

	/**
	 * Return the controlled upgrade report.
	 *
	 * @param bool $confirmed Operator confirmation.
	 * @return array<string,mixed> Report.
	 */
	public static function apply( $confirmed ) {
		unset( $confirmed );
		return array( 'status' => self::$status );
	}
}

/**
 * Controlled background worker trigger.
 */
final class Free_Library_Durable_Job_Runner_Trigger {
	/**
	 * Number of runner passes booked.
	 *
	 * @var int
	 */
	public static $booked = 0;
	/**
	 * Whether booking works.
	 *
	 * @var bool
	 */
	public static $works = true;

	/**
	 * Return the trigger.
	 *
	 * @return self
	 */
	public static function production() {
		return new self();
	}

	/**
	 * Book a runner pass.
	 *
	 * @return bool Whether it was booked.
	 */
	public function arm_fallback() {
		++self::$booked;
		return self::$works;
	}
}

/**
 * Run one command and classify how it finished.
 *
 * @param callable $command Command to run.
 * @return string 'error', 'warning' or 'success'.
 */
function wp_cli_exit_probe( callable $command ): string {
	WP_CLI::$errors    = array();
	WP_CLI::$warnings  = array();
	WP_CLI::$successes = array();
	try {
		$command();
	} catch ( WP_CLI_Exit $exit ) {
		unset( $exit );
		return 'error';
	}
	return array() !== WP_CLI::$warnings ? 'warning' : 'success';
}

$cli = new Free_Library_CLI();

Free_Library_Migration_Storage::$report = array( 'failed' => array( 'code' ), 'cleanup_pending' => array() );
if ( 'error' !== wp_cli_exit_probe( static fn() => $cli->migrate_storage( array(), array() ) )
	|| 'error' !== wp_cli_exit_probe( static fn() => $cli->migrate_storage( array(), array( 'retry-cleanup' => '5' ) ) ) ) {
	fwrite( STDERR, "FAIL: a failed migration report must exit non-zero.\n" );
	exit( 1 );
}

Free_Library_Migration_Storage::$report = array( 'failed' => array(), 'cleanup_pending' => array( 'code' ) );
if ( 'warning' !== wp_cli_exit_probe( static fn() => $cli->migrate_storage( array(), array() ) )
	|| 'warning' !== wp_cli_exit_probe( static fn() => $cli->migrate_storage( array(), array( 'retry-cleanup' => '5' ) ) ) ) {
	fwrite( STDERR, "FAIL: retained cleanup intent must stay a warning.\n" );
	exit( 1 );
}

Free_Library_Migration::$results = array( 'failed' => array( 'code' ), 'cleanup_pending' => array(), 'success' => 0, 'skipped' => 0 );
if ( 'error' !== wp_cli_exit_probe( static fn() => $cli->generate_thumbnails( array(), array() ) ) ) {
	fwrite( STDERR, "FAIL: a failed cover backfill must exit non-zero.\n" );
	exit( 1 );
}
Free_Library_Migration::$results = array( 'failed' => array(), 'cleanup_pending' => array( 'code' ), 'success' => 0, 'skipped' => 0 );
if ( 'warning' !== wp_cli_exit_probe( static fn() => $cli->generate_thumbnails( array(), array() ) ) ) {
	fwrite( STDERR, "FAIL: pending provider cleanup must stay a warning.\n" );
	exit( 1 );
}

Free_Library_Media_Storage_Migration::$results = array( 'failed' => array( 'code' ) );
if ( 'error' !== wp_cli_exit_probe( static fn() => $cli->reconcile_media_storage( array(), array() ) ) ) {
	fwrite( STDERR, "FAIL: a failed reconciliation must exit non-zero.\n" );
	exit( 1 );
}

$apply_schema = static fn() => $cli->source_schema( array( 'apply' ), array( 'yes' => true ) );
foreach ( array( 'applied', 'already_ready' ) as $schema_status ) {
	Free_Library_Durable_Job_Runner_Trigger::$booked = 0;
	Free_Library_Source_Boundary_Migration::$status  = $schema_status;
	if ( 'success' !== wp_cli_exit_probe( $apply_schema ) || 1 !== Free_Library_Durable_Job_Runner_Trigger::$booked ) {
		fwrite( STDERR, "FAIL: a ready source schema ({$schema_status}) must book one runner pass.\n" );
		exit( 1 );
	}
}
Free_Library_Durable_Job_Runner_Trigger::$works = false;
if ( 'warning' !== wp_cli_exit_probe( $apply_schema ) || array() === WP_CLI::$successes ) {
	fwrite( STDERR, "FAIL: an upgrade whose runner pass cannot be booked must succeed with a warning.\n" );
	exit( 1 );
}
Free_Library_Durable_Job_Runner_Trigger::$booked = 0;
Free_Library_Source_Boundary_Migration::$status  = 'repair_required';
if ( 'error' !== wp_cli_exit_probe( $apply_schema ) || 0 !== Free_Library_Durable_Job_Runner_Trigger::$booked ) {
	fwrite( STDERR, "FAIL: a failed source schema upgrade must exit non-zero and book nothing.\n" );
	exit( 1 );
}

fwrite( STDOUT, "WP-CLI storage exit statuses distinguish failures from deferred cleanup.\n" );
