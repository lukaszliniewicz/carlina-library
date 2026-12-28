<?php
/**
 * Analysis-only symbols for the narrow CLI transport; never load at runtime.
 *
 * Signatures follow WP-CLI 2.12.0 class-wp-cli.php. Scan without executing.
 *
 * @package FreeLibrary
 */

/** WP-CLI methods used by analyzed transport and disposable fixtures. */
class WP_CLI {
	/**
	 * Register a command using WP-CLI's class, object or callable contract.
	 *
	 * @param string                 $name Command name.
	 * @param callable|object|string $callable Command implementation.
	 * @param array<string,mixed>    $args Registration metadata.
	 * @return bool Whether registration completed rather than being deferred.
	 */
	public static function add_command( $name, $callable, $args = array() ) {
		unset( $name, $callable, $args );
		return true;
	}

	/**
	 * Ask before going on; `--yes` among the arguments answers.
	 *
	 * @param string              $question   Question.
	 * @param array<string,mixed> $assoc_args Named arguments of the command.
	 * @return void
	 */
	public static function confirm( $question, $assoc_args = array() ) {
		unset( $question, $assoc_args );
	}

	/**
	 * Run a program of the system.
	 *
	 * @param string $command         Command line, its arguments already quoted.
	 * @param bool   $exit_on_error   Whether a failure ends this command too.
	 * @param bool   $return_detailed Whether to return the output and not only the status.
	 * @return ($return_detailed is true ? object{return_code:int,stdout:string,stderr:string} : int)
	 */
	public static function launch( $command, $exit_on_error = true, $return_detailed = false ) {
		unset( $command, $exit_on_error );
		return $return_detailed ? (object) array(
			'return_code' => 0,
			'stdout'      => '',
			'stderr'      => '',
		) : 0;
	}

	/**
	 * Run a WP-CLI command, in this process or another. Only the detailed form is used here.
	 *
	 * @param string              $command Command without `wp`.
	 * @param array<string,mixed> $options Options; `return` is `all`.
	 * @return object{return_code:int,stdout:string,stderr:string}
	 */
	public static function runcommand( $command, $options = array() ) {
		unset( $command, $options );
		return (object) array(
			'return_code' => 0,
			'stdout'      => '',
			'stderr'      => '',
		);
	}

	/**
	 * Print one success message.
	 *
	 * @param string $message Message to write to STDOUT.
	 * @return void
	 */
	public static function success( $message ) {
		unset( $message );
	}

	/**
	 * Print an informational message unless output is quiet.
	 *
	 * @param string $message Message to write to STDOUT.
	 * @return void
	 */
	public static function log( $message ) {
		unset( $message );
	}

	/**
	 * Print a warning without halting execution.
	 *
	 * @param string|WP_Error|Exception|Throwable $message Message to write to STDERR.
	 * @return void
	 */
	public static function warning( $message ) {
		unset( $message );
	}

	/**
	 * Print one unprefixed output line.
	 *
	 * @param string $message Output bytes.
	 * @return void
	 */
	public static function line( $message = '' ) {
		unset( $message );
	}

	/**
	 * Report an error, optionally halting execution.
	 *
	 * @param string|WP_Error|Exception|Throwable $message Error message.
	 * @param bool|int                            $exit Exit behavior.
	 * @return null
	 */
	public static function error( $message, $exit = true ) {
		unset( $message, $exit );
		return null;
	}

	/**
	 * Stop execution with the requested status.
	 *
	 * @param int $return_code Process status.
	 * @return never
	 * @throws RuntimeException Analysis-only body; this file is not executed.
	 */
	public static function halt( $return_code ) {
		unset( $return_code );
		throw new RuntimeException();
	}
}
