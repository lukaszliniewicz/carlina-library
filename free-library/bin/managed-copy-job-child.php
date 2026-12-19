<?php
/**
 * Fixed CLI entry point for one supervised managed-copy child invocation.
 *
 * The parent runner supplies the working directory and protocol request.  No
 * argv, environment, bootstrap search, or diagnostic output is accepted here.
 *
 * @package FreeLibrary
 */

error_reporting( 0 );
@ini_set( 'display_errors', '0' );

if ( 'cli' !== PHP_SAPI ) {
	exit( 10 );
}

$working_directory = getcwd();
if ( false === $working_directory ) {
	exit( 11 );
}
$wp_load = $working_directory . '/wp-load.php';
if ( ! is_file( $wp_load ) ) {
	exit( 11 );
}
try {
	@require_once $wp_load;
} catch ( Throwable $exception ) {
	exit( 12 );
}

if ( ! defined( 'FREE_LIBRARY_PLUGIN_DIR' ) ) {
	exit( 13 );
}
$expected_child = FREE_LIBRARY_PLUGIN_DIR . 'bin/managed-copy-job-child.php';
$expected_real  = @realpath( $expected_child );
$actual_real    = @realpath( __FILE__ );
if ( ! is_string( $expected_real ) || ! is_string( $actual_real ) || $expected_real !== $actual_real ) {
	exit( 13 );
}

$composer_file = FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-managed-copy-job-child-composer.php';
if ( ! class_exists( 'Free_Library_Managed_Copy_Job_Child_Composer', false ) ) {
	@require_once $composer_file;
}
if ( ! class_exists( 'Free_Library_Managed_Copy_Job_Child_Composer', false ) ) {
	exit( 13 );
}
$protocol_file = FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-supervised-php-child-protocol.php';
$contract_file = FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-managed-copy-job-contract.php';
if ( ! class_exists( 'Free_Library_Supervised_Php_Child_Protocol', false ) ) {
	@require_once $protocol_file;
}
if ( ! class_exists( 'Free_Library_Managed_Copy_Job_Contract', false ) ) {
	@require_once $contract_file;
}
if ( ! class_exists( 'Free_Library_Supervised_Php_Child_Protocol', false ) || ! class_exists( 'Free_Library_Managed_Copy_Job_Contract', false ) ) {
	exit( 13 );
}

$payload = @stream_get_contents( STDIN, Free_Library_Supervised_Php_Child_Protocol::MAX_PAYLOAD_BYTES + 1 );
if ( false === $payload || '' === $payload || strlen( $payload ) > Free_Library_Supervised_Php_Child_Protocol::MAX_PAYLOAD_BYTES ) {
	exit( 14 );
}

$configuration_present = defined( 'FREE_LIBRARY_MANAGED_COPY_CHILD_CONFIGURATION' );
$configuration         = $configuration_present ? constant( 'FREE_LIBRARY_MANAGED_COPY_CHILD_CONFIGURATION' ) : null;
$response              = null;
if ( is_array( $configuration ) ) {
	global $wpdb;
	if ( is_object( $wpdb ) && isset( $wpdb->prefix ) && is_string( $wpdb->prefix ) ) {
		try {
			$composer = new Free_Library_Managed_Copy_Job_Child_Composer(
				$wpdb,
				$wpdb->prefix,
				$configuration,
				array( 'Free_Library_Source_Boundary_Migration', 'verify' )
			);
			$response = $composer->respond( $payload );
		} catch ( Throwable $exception ) {
			$response = null;
		}
	}
}

/*
 * A missing or lexically malformed deployment constant is a finite not-ready
 * child result after a valid protocol request.  Invalid protocol input still
 * receives no response.
 */
if ( ! is_string( $response ) ) {
	try {
		$accepted = Free_Library_Supervised_Php_Child_Protocol::accept_request( $payload );
		$envelope = 'accepted' === ( $accepted['state'] ?? null ) && is_array( $accepted['job_envelope'] ?? null )
			? Free_Library_Managed_Copy_Job_Contract::validate_job_envelope( $accepted['job_envelope'] )
			: null;
		if ( is_array( $envelope ) && is_string( $accepted['request_fingerprint'] ?? null ) ) {
			$authority      = array(
				'schema_version'                  => 1,
				'state'                           => 'unavailable',
				'application'                     => null,
				'source_id'                       => null,
				'source_configuration_generation' => null,
				'reason_code'                     => 'not_ready',
			);
			$handler_result = Free_Library_Managed_Copy_Job_Contract::from_authority_result( $authority );
			$prepared       = Free_Library_Supervised_Php_Child_Protocol::prepare_response( $accepted['request_fingerprint'], $handler_result );
			if ( 'accepted' === ( $prepared['state'] ?? null ) && is_string( $prepared['payload'] ?? null ) ) {
				$response = $prepared['payload'];
			}
		}
	} catch ( Throwable $exception ) {
		$response = null;
	}
}

if ( ! is_string( $response ) || '' === $response ) {
	exit( 15 );
}

$length = strlen( $response );
$offset = 0;
while ( $offset < $length ) {
	$written = @fwrite( STDOUT, substr( $response, $offset ) );
	if ( false === $written || 0 === $written ) {
		exit( 16 );
	}
	$offset += $written;
}
exit( 0 );
