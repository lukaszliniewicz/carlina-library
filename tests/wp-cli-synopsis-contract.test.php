<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Descriptive contract fixture follows the repository test filename convention.
/**
 * WP-CLI extracts a command synopsis from docblock lines followed by a colon
 * description. Every named option read by the two storage commands must be in
 * that extracted synopsis or WP-CLI refuses it as an unknown parameter.
 *
 * @package FreeLibraryTests
 */

declare(strict_types=1);

const WP_CLI_STORAGE_SYNOPSIS_METHODS = array( 'migrate_storage', 'reconcile_media_storage', 'catalogue_export' );

$cli_source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/class-free-library-cli.php' );
if ( false === $cli_source ) {
	fwrite( STDERR, "FAIL: could not read WP-CLI source.\n" );
	exit( 1 );
}

/**
 * Extract the long description docblock immediately before one method.
 *
 * @param string $source Class source.
 * @param string $method Method name.
 * @return array{long:string,body:string}|null Method documentation and body.
 */
function wp_cli_storage_synopsis_method( string $source, string $method ): ?array {
	$pattern = '/\/\*\*((?:(?!\*\/).)*)\*\/\s*public function ' . preg_quote( $method, '/' ) . '\s*\([^)]*\)\s*\{(?<body>.*?)\n\t\t\}/s';
	if ( 1 !== preg_match( $pattern, $source, $match ) ) {
		return null;
	}
	$lines = preg_split( '/\R/', $match[1] );
	$clean = array();
	foreach ( $lines as $line ) {
		$line = preg_replace( '/^\s*\*\s?/', '', $line );
		$clean[] = rtrim( (string) $line );
	}
	return array(
		'long' => implode( "\n", $clean ),
		'body' => $match['body'],
	);
}

/**
 * Extract option names using WP-CLI's line-before-colon synopsis rule.
 *
 * @param string $long_description Stripped docblock text.
 * @return list<string> Synopsis option names.
 */
function wp_cli_storage_synopsis_options( string $long_description ): array {
	$options = array();
	if ( preg_match_all( '/(.+?)[\r\n]+:/', $long_description, $matches ) ) {
		foreach ( $matches[1] as $line ) {
			if ( preg_match_all( '/--([a-z0-9-]+)/', $line, $option_matches ) ) {
				foreach ( $option_matches[1] as $option ) {
					$options[] = $option;
				}
			}
		}
	}
	return array_values( array_unique( $options ) );
}

/**
 * Extract option names read from $assoc_args in a command body.
 *
 * @param string $body Method body source.
 * @return list<string> Read option names.
 */
function wp_cli_storage_body_options( string $body ): array {
	$options = array();
	if ( preg_match_all( '/\$assoc_args\[\s*[\'"]([a-z0-9-]+)[\'"]\s*\]/', $body, $direct_matches ) ) {
		$options = array_merge( $options, $direct_matches[1] );
	}
	if ( preg_match_all( '/array_key_exists\(\s*[\'"]([a-z0-9-]+)[\'"]\s*,\s*\$assoc_args\s*\)/', $body, $key_matches ) ) {
		$options = array_merge( $options, $key_matches[1] );
	}
	sort( $options );
	return array_values( array_unique( $options ) );
}

$failed = false;
foreach ( WP_CLI_STORAGE_SYNOPSIS_METHODS as $method ) {
	$command = wp_cli_storage_synopsis_method( $cli_source, $method );
	if ( null === $command ) {
		fwrite( STDERR, "FAIL: could not find {$method}.\n" );
		$failed = true;
		continue;
	}
	$synopsis_options = wp_cli_storage_synopsis_options( $command['long'] );
	$body_options     = wp_cli_storage_body_options( $command['body'] );
	$missing          = array_values( array_diff( $body_options, $synopsis_options ) );
	if ( array() !== $missing ) {
		fwrite( STDERR, "FAIL: {$method} synopsis omits --" . implode( ', --', $missing ) . ".\n" );
		$failed = true;
		continue;
	}
	fwrite( STDOUT, "PASS: {$method} synopsis covers --" . implode( ', --', $body_options ) . ".\n" );
}

// WP-CLI takes these itself, also after the name of a command, so a command never gets them.
const WP_CLI_OWN_OPTIONS = array( 'path', 'url', 'ssh', 'http', 'user', 'skip-plugins', 'skip-themes', 'skip-packages', 'require', 'exec', 'context', 'debug', 'prompt', 'quiet' );
$includes = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( dirname( __DIR__ ) . '/free-library/includes', FilesystemIterator::SKIP_DOTS ) );
foreach ( $includes as $file ) {
	$source = 'php' === $file->getExtension() ? (string) file_get_contents( $file->getPathname() ) : '';
	if ( preg_match( '/^\s*\* \[?--(' . implode( '|', WP_CLI_OWN_OPTIONS ) . ')(?:=[^\n]*)?\]?\n\s*\* : /m', $source, $found ) ) {
		fwrite( STDERR, "FAIL: {$file->getFilename()} has an option --{$found[1]}, which WP-CLI keeps for itself.\n" );
		$failed = true;
	}
}

exit( $failed ? 1 : 0 );
