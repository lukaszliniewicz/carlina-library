<?php

declare(strict_types=1);

/**
 * Contract tests for the passive membership compatibility seam.
 *
 * Each child process has a genuinely absent or present optional approval
 * function. This keeps PHP's function table from making the scenarios leak
 * into one another and lets the test assert the exact legacy call order.
 */

function membership_adapter_assert( $condition, $message ): void {
	if ( $condition ) {
		return;
	}

	fwrite( STDERR, "FAIL: {$message}\n" );
	exit( 1 );
}

function membership_adapter_run_child( string $scenario ): array {
	$process = proc_open(
		array( PHP_BINARY, __FILE__, '--child', $scenario ),
		array(
			0 => array( 'pipe', 'r' ),
			1 => array( 'pipe', 'w' ),
			2 => array( 'pipe', 'w' ),
		),
		$pipes,
		null,
		null,
		array( 'bypass_shell' => true )
	);
	membership_adapter_assert( is_resource( $process ), "{$scenario}: child process should start" );
	fclose( $pipes[0] );
	$stdout = stream_get_contents( $pipes[1] );
	$stderr = stream_get_contents( $pipes[2] );
	fclose( $pipes[1] );
	fclose( $pipes[2] );
	$exit_code = proc_close( $process );
	membership_adapter_assert( 0 === $exit_code, "{$scenario}: child failed: {$stdout}{$stderr}" );
	membership_adapter_assert( '' === $stderr, "{$scenario}: child wrote stderr: {$stderr}" );
	$result = json_decode( $stdout, true );
	membership_adapter_assert( is_array( $result ), "{$scenario}: child output must be JSON" );
	membership_adapter_assert( $scenario === ( $result['scenario'] ?? '' ), "{$scenario}: child scenario must round-trip" );
	return $result;
}

if ( '--child' === ( $argv[1] ?? '' ) ) {
	$scenario = (string) ( $argv[2] ?? '' );
	$known_scenarios = array(
		'bootstrap',
		'member_unauthenticated',
		'member_zero',
		'member_absent',
		'member_denied',
		'member_approved',
		'principal_zero',
		'editor_zero',
		'editor_absent',
		'editor_denied',
		'editor_approved_editor',
		'editor_approved_admin',
		'approval_exception',
	);
	if ( ! in_array( $scenario, $known_scenarios, true ) ) {
		fwrite( STDERR, "Unknown membership adapter scenario.\n" );
		exit( 2 );
	}

	define( 'ABSPATH', dirname( __DIR__ ) . DIRECTORY_SEPARATOR );
	$GLOBALS['membership_adapter'] = array(
		'logged_in'       => in_array( $scenario, array( 'member_zero', 'member_absent', 'member_denied', 'member_approved' ), true ),
		'user_id'         => in_array( $scenario, array( 'member_absent', 'member_denied', 'member_approved', 'editor_absent', 'editor_denied', 'editor_approved_editor', 'editor_approved_admin', 'approval_exception' ), true ) ? 77 : 0,
		'approved'        => in_array( $scenario, array( 'member_approved', 'editor_approved_editor', 'editor_approved_admin' ), true ),
		'capabilities'    => array(
			'edit_others_posts' => in_array( $scenario, array( 'editor_absent', 'editor_denied', 'editor_approved_editor' ), true ),
			'manage_options'    => in_array( $scenario, array( 'editor_approved_admin' ), true ),
		),
		'calls'           => array(
			'is_user_logged_in'   => 0,
			'get_current_user_id' => 0,
			'iarf_approval'       => 0,
			'current_user_can'    => 0,
			'option_writes'       => 0,
		),
		'events'          => array(),
		'throw_approval' => 'approval_exception' === $scenario,
	);

	function is_user_logged_in() {
		$GLOBALS['membership_adapter']['calls']['is_user_logged_in']++;
		$GLOBALS['membership_adapter']['events'][] = 'is_user_logged_in';
		return (bool) $GLOBALS['membership_adapter']['logged_in'];
	}

	function get_current_user_id() {
		$GLOBALS['membership_adapter']['calls']['get_current_user_id']++;
		$GLOBALS['membership_adapter']['events'][] = 'get_current_user_id';
		return (int) $GLOBALS['membership_adapter']['user_id'];
	}

	function current_user_can( $capability ) {
		$GLOBALS['membership_adapter']['calls']['current_user_can']++;
		$GLOBALS['membership_adapter']['events'][] = 'current_user_can:' . (string) $capability;
		return ! empty( $GLOBALS['membership_adapter']['capabilities'][ (string) $capability ] );
	}

	function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
		unset( $hook, $callback, $priority, $accepted_args );
	}

	function update_option( $name, $value, $autoload = null ) {
		unset( $name, $value, $autoload );
		$GLOBALS['membership_adapter']['calls']['option_writes']++;
		return true;
	}

	function add_option( $name, $value = '', $deprecated = '', $autoload = 'yes' ) {
		unset( $name, $value, $deprecated, $autoload );
		$GLOBALS['membership_adapter']['calls']['option_writes']++;
		return true;
	}

	function delete_option( $name ) {
		unset( $name );
		$GLOBALS['membership_adapter']['calls']['option_writes']++;
		return true;
	}

	$approval_scenarios = array( 'member_denied', 'member_approved', 'editor_denied', 'editor_approved_editor', 'editor_approved_admin', 'approval_exception' );
	if ( in_array( $scenario, $approval_scenarios, true ) ) {
		eval( 'function iarf_user_is_approved( $user_id ) { $GLOBALS["membership_adapter"]["calls"]["iarf_approval"]++; $GLOBALS["membership_adapter"]["events"][] = "iarf_user_is_approved:" . (string) $user_id; if ( $GLOBALS["membership_adapter"]["throw_approval"] ) { throw new RuntimeException( "legacy approval failure" ); } return $GLOBALS["membership_adapter"]["approved"]; }' );
	}

	require_once dirname( __DIR__ ) . '/free-library/includes/free-library-helpers.php';

	if ( 'bootstrap' === $scenario ) {
		$result = array( 'loaded' => class_exists( 'Free_Library_Membership_Adapter' ) );
	} elseif ( in_array( $scenario, array( 'member_unauthenticated', 'member_zero', 'member_absent', 'member_denied', 'member_approved' ), true ) ) {
		$result = array( 'value' => free_library_current_user_has_member_access() );
	} elseif ( 'principal_zero' === $scenario ) {
		$result = array( 'value' => Free_Library_Membership_Adapter::is_approved_principal( 0 ) );
	} elseif ( in_array( $scenario, array( 'editor_zero', 'editor_absent', 'editor_denied', 'editor_approved_editor', 'editor_approved_admin' ), true ) ) {
		$result = array( 'value' => free_library_is_editor_or_admin() );
	} else {
		try {
			$result = array( 'value' => Free_Library_Membership_Adapter::is_approved_principal( 77 ) );
		} catch ( Throwable $error ) {
			$result = array(
				'exception' => get_class( $error ),
				'message'    => $error->getMessage(),
			);
		}
	}

	echo json_encode(
		array(
			'scenario' => $scenario,
			'result'   => $result,
			'calls'    => $GLOBALS['membership_adapter']['calls'],
			'events'   => $GLOBALS['membership_adapter']['events'],
		),
		JSON_THROW_ON_ERROR
	);
	exit( 0 );
}

$expected = array(
	'bootstrap' => array(
		'result' => array( 'loaded' => true ),
		'calls'  => array( 'is_user_logged_in' => 0, 'get_current_user_id' => 0, 'iarf_approval' => 0, 'current_user_can' => 0, 'option_writes' => 0 ),
		'events' => array(),
	),
	'member_unauthenticated' => array(
		'result' => array( 'value' => false ),
		'calls'  => array( 'is_user_logged_in' => 1, 'get_current_user_id' => 0, 'iarf_approval' => 0, 'current_user_can' => 0, 'option_writes' => 0 ),
		'events' => array( 'is_user_logged_in' ),
	),
	'member_zero' => array(
		'result' => array( 'value' => false ),
		'calls'  => array( 'is_user_logged_in' => 1, 'get_current_user_id' => 1, 'iarf_approval' => 0, 'current_user_can' => 0, 'option_writes' => 0 ),
		'events' => array( 'is_user_logged_in', 'get_current_user_id' ),
	),
	'member_absent' => array(
		'result' => array( 'value' => true ),
		'calls'  => array( 'is_user_logged_in' => 1, 'get_current_user_id' => 1, 'iarf_approval' => 0, 'current_user_can' => 0, 'option_writes' => 0 ),
		'events' => array( 'is_user_logged_in', 'get_current_user_id' ),
	),
	'member_denied' => array(
		'result' => array( 'value' => false ),
		'calls'  => array( 'is_user_logged_in' => 1, 'get_current_user_id' => 1, 'iarf_approval' => 1, 'current_user_can' => 0, 'option_writes' => 0 ),
		'events' => array( 'is_user_logged_in', 'get_current_user_id', 'iarf_user_is_approved:77' ),
	),
	'member_approved' => array(
		'result' => array( 'value' => true ),
		'calls'  => array( 'is_user_logged_in' => 1, 'get_current_user_id' => 1, 'iarf_approval' => 1, 'current_user_can' => 0, 'option_writes' => 0 ),
		'events' => array( 'is_user_logged_in', 'get_current_user_id', 'iarf_user_is_approved:77' ),
	),
	'principal_zero' => array(
		'result' => array( 'value' => false ),
		'calls'  => array( 'is_user_logged_in' => 0, 'get_current_user_id' => 0, 'iarf_approval' => 0, 'current_user_can' => 0, 'option_writes' => 0 ),
		'events' => array(),
	),
	'editor_zero' => array(
		'result' => array( 'value' => false ),
		'calls'  => array( 'is_user_logged_in' => 0, 'get_current_user_id' => 1, 'iarf_approval' => 0, 'current_user_can' => 2, 'option_writes' => 0 ),
		'events' => array( 'get_current_user_id', 'current_user_can:edit_others_posts', 'current_user_can:manage_options' ),
	),
	'editor_absent' => array(
		'result' => array( 'value' => true ),
		'calls'  => array( 'is_user_logged_in' => 0, 'get_current_user_id' => 1, 'iarf_approval' => 0, 'current_user_can' => 1, 'option_writes' => 0 ),
		'events' => array( 'get_current_user_id', 'current_user_can:edit_others_posts' ),
	),
	'editor_denied' => array(
		'result' => array( 'value' => false ),
		'calls'  => array( 'is_user_logged_in' => 0, 'get_current_user_id' => 1, 'iarf_approval' => 1, 'current_user_can' => 0, 'option_writes' => 0 ),
		'events' => array( 'get_current_user_id', 'iarf_user_is_approved:77' ),
	),
	'editor_approved_editor' => array(
		'result' => array( 'value' => true ),
		'calls'  => array( 'is_user_logged_in' => 0, 'get_current_user_id' => 1, 'iarf_approval' => 1, 'current_user_can' => 1, 'option_writes' => 0 ),
		'events' => array( 'get_current_user_id', 'iarf_user_is_approved:77', 'current_user_can:edit_others_posts' ),
	),
	'editor_approved_admin' => array(
		'result' => array( 'value' => true ),
		'calls'  => array( 'is_user_logged_in' => 0, 'get_current_user_id' => 1, 'iarf_approval' => 1, 'current_user_can' => 2, 'option_writes' => 0 ),
		'events' => array( 'get_current_user_id', 'iarf_user_is_approved:77', 'current_user_can:edit_others_posts', 'current_user_can:manage_options' ),
	),
	'approval_exception' => array(
		'result' => array( 'exception' => 'RuntimeException', 'message' => 'legacy approval failure' ),
		'calls'  => array( 'is_user_logged_in' => 0, 'get_current_user_id' => 0, 'iarf_approval' => 1, 'current_user_can' => 0, 'option_writes' => 0 ),
		'events' => array( 'iarf_user_is_approved:77' ),
	),
);

foreach ( $expected as $scenario => $contract ) {
	$actual = membership_adapter_run_child( $scenario );
	membership_adapter_assert( $contract['result'] === $actual['result'], "{$scenario}: result shape or value changed" );
	membership_adapter_assert( $contract['calls'] === $actual['calls'], "{$scenario}: host call counts changed" );
	membership_adapter_assert( $contract['events'] === $actual['events'], "{$scenario}: host call order changed" );
}

$plugin_source = file_get_contents( dirname( __DIR__ ) . '/free-library/free-library.php' );
$helper_source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/free-library-helpers.php' );
$adapter_source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-membership-adapter.php' );

$permission_source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/free-library-permissions.php' );
membership_adapter_assert( false !== $plugin_source && false !== $helper_source && false !== $adapter_source && false !== $permission_source, 'membership adapter source files must be readable' );
membership_adapter_assert( strpos( $plugin_source, 'class-free-library-membership-adapter.php' ) < strpos( $plugin_source, 'includes/free-library-helpers.php' ), 'Production bootstrap must load the adapter before helpers.' );
membership_adapter_assert( false !== strpos( $helper_source, 'class-free-library-membership-adapter.php' ), 'Direct helper loads must require the adapter.' );
membership_adapter_assert( false !== strpos( $permission_source, 'Free_Library_Membership_Adapter::current_user_has_member_access' ), 'Member helper must delegate to the adapter.' );
membership_adapter_assert( false !== strpos( $permission_source, 'Free_Library_Membership_Adapter::is_approved_principal' ), 'Editor approval must delegate to the adapter.' );
membership_adapter_assert( false !== strpos( $adapter_source, 'final class Free_Library_Membership_Adapter' ), 'Adapter must remain a final class.' );

fwrite( STDOUT, "Membership adapter contract tests passed.\n" );
