<?php
/**
 * What the plugin says, and that it stops, where WordPress is too old or PHP lacks mbstring.
 *
 * Each case is a PHP of its own, because the extension cannot be taken away from this one.
 *
 * @package FreeLibrary
 */

// phpcs:ignoreFile -- Isolated plugin start double.

declare(strict_types=1);

$checks = 0;
/** Start the plugin in a new PHP and return what an administrator reads, first in the notice and then when activating it. */
function plugin_start( string $wordpress, string $without = '', string $may = 'activate_plugins' ): string {
	$code = <<<'PHP'
		define( 'ABSPATH', '/' );
		$wp_version = $argv[1];
		$notices    = array();
		function add_action( string $hook, callable $run ): void { $GLOBALS['notices'][ $hook ] = $run; }
		function current_user_can( string $right ): bool { return $right === $GLOBALS['argv'][3]; }
		function esc_html( string $text ): string { return $text; }
		function __( string $text ): string { return $text; }
		function register_activation_hook( string $file, callable $run ): void { $GLOBALS['activate'] = $run; }
		function wp_die( string $text ): void { echo ' Refused: ' . $text; }
		function plugin_dir_path(): string { throw new Exception( 'The plugin went on.' ); }
		try { require $argv[2]; } catch ( Exception $error ) { echo $error->getMessage(); }
		if ( isset( $notices['admin_notices'], $notices['network_admin_notices'] ) ) { $notices['admin_notices'](); $activate(); }
		PHP;
	// A cache of compiled code would remember the function from the case before.
	return trim( strip_tags( (string) shell_exec( implode( ' ', array_map( 'escapeshellarg', array( PHP_BINARY, '-d', 'opcache.enable_cli=0', '-d', 'disable_functions=' . $without, '-r', $code, $wordpress, dirname( __DIR__ ) . '/free-library/free-library.php', $may ) ) ) ) ) );
}
foreach (
	array(
		array( '6.9', '', 'The plugin went on.' ),
		array( '6.8.3', '', 'Carlina Library requires WordPress 6.9 or later. This site runs WordPress 6.8.3, so Carlina Library is inactive until WordPress is updated.' ),
		array( '7.2', 'mb_convert_case', 'Carlina Library stays inactive because PHP on this server lacks the mbstring extension. Your web host can switch it on.' ),
		array( '6.8.3', 'mb_convert_case', 'Carlina Library requires WordPress 6.9 or later. This site runs WordPress 6.8.3, so Carlina Library is inactive until WordPress is updated.' ),
	) as list( $wordpress, $without, $expected )
) {
	$said = plugin_start( $wordpress, $without );
	if ( 'The plugin went on.' !== $expected ) {
		$expected = "{$expected} Refused: {$expected}";
	}
	if ( $expected !== $said ) {
		throw new RuntimeException( "WordPress {$wordpress}, without '{$without}': expected '{$expected}', got '{$said}'." );
	}
	++$checks;
}
$refused = plugin_start( '7.2', 'mb_convert_case', 'read' );
$header  = (string) file_get_contents( dirname( __DIR__ ) . '/free-library/free-library.php' );
foreach (
	array(
		'only who may activate plugins reads the notice' => str_starts_with( $refused, 'Refused: ' ),
		'the header names the WordPress it needs'        => 1 === preg_match( '/^ \* Requires at least: 6\.9$/m', $header ),
		'the header names the PHP it needs'              => 1 === preg_match( '/^ \* Requires PHP: 8\.2$/m', $header ),
	) as $what => $holds
) {
	if ( ! $holds ) {
		throw new RuntimeException( "Not so: {$what}." );
	}
	++$checks;
}
echo "Plugin requirements: {$checks} checks passed.\n";
