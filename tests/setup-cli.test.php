<?php
/**
 * Contract coverage for `wp free-library setup`: what reaches the setup routine,
 * what is printed and when the command ends with exit status 1.
 *
 * The routine has its own test.
 *
 * @package FreeLibraryTests
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

/** WP-CLI's error() ends the command with exit status 1. */
final class Setup_CLI_Test_Error extends RuntimeException {}

final class WP_CLI {
	/** @var list<string> */
	public static array $lines = array();
	/** @var list<string> */
	public static array $successes = array();

	public static function line( string $message ): void {
		self::$lines[] = $message;
	}
	public static function success( string $message ): void {
		self::$successes[] = $message;
	}
	public static function error( string $message ): void {
		throw new Setup_CLI_Test_Error( $message );
	}
}

final class WP_Error {
	public function __construct( private string $code, private string $message, private array $data = array() ) {}
	public function get_error_code(): string {
		return $this->code;
	}
	public function get_error_message(): string {
		return $this->message;
	}
	public function get_error_data(): array {
		return $this->data;
	}
}
function is_wp_error( mixed $value ): bool {
	return $value instanceof WP_Error;
}
function __( string $text ): string {
	return $text;
}
function wp_json_encode( mixed $value, int $flags = 0 ): string|false {
	return json_encode( $value, $flags );
}
function get_current_user_id(): int {
	return 7;
}

/** Stands in for the routine. */
final class Free_Library_Setup_Run {
	/** @var list<array{string,array<string,mixed>,int}> */
	public static array $calls      = array();
	public static ?WP_Error $refuse = null;

	public static function status(): array|WP_Error {
		self::$calls[] = array( 'status', array(), 0 );
		return self::$refuse ?? array(
			'status'  => 'open',
			'choices' => array( 'roles' => array( 'x' ) ),
		);
	}
	public static function check( array $answers, int $actor ): array|WP_Error {
		self::$calls[] = array( 'check', $answers, $actor );
		return self::$refuse ?? $answers;
	}
	public static function run( array $answers, int $actor ): array|WP_Error {
		self::$calls[] = array( 'run', $answers, $actor );
		return self::$refuse ?? array( 'status' => 'finished' );
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-setup-cli.php';

function setup_cli_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

/**
 * Run the command; the reason it ended with, or an empty string.
 *
 * @param array<string,mixed> $assoc What WP-CLI passes on.
 * @param list<string>        $argv  The command line.
 */
function setup_cli( array $assoc, array $argv = array() ): string {
	Free_Library_Setup_Run::$calls = array();
	WP_CLI::$lines                 = array();
	WP_CLI::$successes             = array();
	$GLOBALS['argv']               = $argv;
	try {
		( new Free_Library_Setup_CLI() )( array(), $assoc );
	} catch ( Setup_CLI_Test_Error $error ) {
		return $error->getMessage();
	}
	return '';
}

setup_cli_assert( '' === setup_cli( array() ) && 'status' === Free_Library_Setup_Run::$calls[0][0] && str_contains( WP_CLI::$lines[0], '"status": "open"' ), 'Without a type it says where the setup stands.' );
setup_cli_assert( array() !== WP_CLI::$lines && ! str_contains( WP_CLI::$lines[0], '"roles"' ) && array() === WP_CLI::$successes, 'The long list of roles is left out.' );

$assoc = array(
	'type' => 'organization_library',
	'name' => 'Library',
	'page' => '12',
	'role' => 'members:subscriber',
);
$argv  = array( 'wp', 'free-library', 'setup', '--role=managers:editor', '--role=members:subscriber' );
setup_cli_assert( '' === setup_cli( $assoc, $argv ), 'A run succeeds.' );
setup_cli_assert(
	array(
		'run',
		array(
			'type'  => 'organization_library',
			'name'  => 'Library',
			'page'  => 12,
			'roles' => array(
				'managers' => 'editor',
				'members'  => 'subscriber',
			),
		),
		7,
	) === Free_Library_Setup_Run::$calls[0] && array( 'The library is set up.' ) === WP_CLI::$successes,
	'Every repeated role arrives, and the page as a number: ' . var_export( Free_Library_Setup_Run::$calls, true )
);
setup_cli( $assoc, array( 'phpunit', '--role=owner:editor' ) );
setup_cli_assert( array( 'members' => 'subscriber' ) === Free_Library_Setup_Run::$calls[0][1]['roles'], 'Another command line is not read.' );
setup_cli( array( 'page' => 'new' ) + $assoc );
setup_cli_assert( 'new' === Free_Library_Setup_Run::$calls[0][1]['page'], '"new" stays.' );
foreach ( array( 'members', 'members:', 'a:b:c' ) as $wrong ) {
	setup_cli_assert( '' !== setup_cli( array( 'role' => $wrong ) + $assoc ) && array() === Free_Library_Setup_Run::$calls, "--role={$wrong} is refused." );
}
setup_cli_assert( '' !== setup_cli( $assoc, array( '--role=members:editor', '--role=members:subscriber' ) ) && array() === Free_Library_Setup_Run::$calls, 'An assignment given twice is refused.' );

setup_cli_assert( '' === setup_cli( array( 'dry-run' => true, 'type' => 'personal_vault', 'name' => 'Books' ) ) && 'check' === Free_Library_Setup_Run::$calls[0][0] && 1 === count( Free_Library_Setup_Run::$calls ), '--dry-run only checks.' );
setup_cli_assert( str_contains( WP_CLI::$lines[0], '"name": "Books"' ) && array() === WP_CLI::$successes, 'and shows the answers.' );
$cli_source = (string) file_get_contents( dirname( __DIR__ ) . '/free-library/includes/class-free-library-setup-cli.php' );
setup_cli_assert( str_contains( $cli_source, 'personal_vault, private_circle, family_library, personal_publisher or organization_library' ) && str_contains( $cli_source, 'personal_vault, private_circle and family_library' ), 'The command help lists the family kind and its optional summary.' );
setup_cli_assert( '' === setup_cli( array( 'dry-run' => true, 'type' => 'family_library', 'name' => 'Home' ) ) && 'check' === Free_Library_Setup_Run::$calls[0][0] && 'family_library' === Free_Library_Setup_Run::$calls[0][1]['type'], 'A family may be checked without an audience or summary.' );
setup_cli_assert( '' !== setup_cli( array( 'name' => 'Books' ) ) && array() === Free_Library_Setup_Run::$calls, 'Answers without a type are refused.' );
setup_cli_assert( '' !== setup_cli( array( 'type' => 'x', 'other' => 'y' ) ) && array() === Free_Library_Setup_Run::$calls, 'An unknown option is refused.' );

Free_Library_Setup_Run::$refuse = new WP_Error( 'free_library_setup_invalid_answer', 'No such role.', array( 'field' => 'roles' ) );
foreach ( array( array(), array( 'dry-run' => true ) ) as $more ) {
	setup_cli_assert( '--role: No such role. (free_library_setup_invalid_answer)' === setup_cli( $assoc + $more ) && array() === WP_CLI::$successes, 'A refusal ends the command with its reason.' );
}
Free_Library_Setup_Run::$refuse = new WP_Error( 'free_library_setup_finished', 'Set up already.' );
setup_cli_assert( 'Set up already. (free_library_setup_finished)' === setup_cli( $assoc ), 'A finished library is refused.' );

fwrite( STDOUT, "Setup CLI tests passed.\n" );
