<?php
/** Focused explicit-principal policy coverage for catalogue import apply. */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
}

$GLOBALS['catalogue_import_policy_test'] = array(
	'users' => array(),
	'approved' => array(),
	'edit' => array(),
	'calls' => array(),
);

function get_userdata( $user_id ) {
	$users = $GLOBALS['catalogue_import_policy_test']['users'];
	return $users[ (int) $user_id ] ?? false;
}

function iarf_user_is_approved( $user_id ) {
	return ! empty( $GLOBALS['catalogue_import_policy_test']['approved'][ (int) $user_id ] );
}

function free_library_user_can_edit_item( $item_id, $params = array(), $user_id = 0 ) {
	$GLOBALS['catalogue_import_policy_test']['calls'][] = array( $item_id, $params, $user_id );
	return ! empty( $GLOBALS['catalogue_import_policy_test']['edit'][ (int) $user_id ] );
}

function get_current_user_id() {
	return 100;
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-policy-service.php';

function catalogue_import_policy_service_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function catalogue_import_policy_service_target( string $projection = 'standalone' ): array {
	return array(
		'item_id' => 42,
		'item_version_id' => 84,
		'projection_kind' => $projection,
	);
}

function catalogue_import_policy_service_assert_valid_decision( array $decision, bool $allowed ): void {
	catalogue_import_policy_service_assert( array( 'schema_version', 'allowed', 'operation', 'subject', 'principal', 'factors', 'reason', 'credential', 'cache', 'authority' ) === array_keys( $decision ), 'decision has the exact contract key order' );
	catalogue_import_policy_service_assert( $allowed === $decision['allowed'], 'decision has the expected allow state' );
	catalogue_import_policy_service_assert( array( 'code' ) === array_keys( $decision['reason'] ), 'decision reason is exact' );
	catalogue_import_policy_service_assert( ( $allowed ? 'allowed' : 'denied' ) === $decision['reason']['code'], 'decision reason matches allow state' );
	catalogue_import_policy_service_assert( null !== Free_Library_Catalogue_Import_Policy_Contract::validate_decision( $decision ), 'decision validates against the pure contract' );
	catalogue_import_policy_service_assert( Free_Library_Catalogue_Import_Policy_Contract::policy_fingerprint( $decision ) === $decision['factors']['policy_fingerprint'], 'decision fingerprint is derived exactly' );
}

$GLOBALS['catalogue_import_policy_test']['users'][9] = (object) array( 'ID' => 9 );
$GLOBALS['catalogue_import_policy_test']['users'][100] = (object) array( 'ID' => 100 );
$GLOBALS['catalogue_import_policy_test']['approved'][9] = true;
$GLOBALS['catalogue_import_policy_test']['edit'][9] = true;
$allowed = Free_Library_Policy_Service::decide_catalogue_import_apply( 9, catalogue_import_policy_service_target() );
catalogue_import_policy_service_assert_valid_decision( $allowed, true );
catalogue_import_policy_service_assert( array( array( 42, array(), 9 ) ) === $GLOBALS['catalogue_import_policy_test']['calls'], 'edit helper receives exact item, empty params, and explicit actor' );

$GLOBALS['catalogue_import_policy_test']['edit'][9] = false;
$denied = Free_Library_Policy_Service::decide_catalogue_import_apply( 9, catalogue_import_policy_service_target() );
catalogue_import_policy_service_assert_valid_decision( $denied, false );

$GLOBALS['catalogue_import_policy_test']['calls'] = array();
$GLOBALS['catalogue_import_policy_test']['edit'][7] = false;
$GLOBALS['catalogue_import_policy_test']['edit'][100] = true;
$GLOBALS['catalogue_import_policy_test']['users'][7] = (object) array( 'ID' => 7 );
$GLOBALS['catalogue_import_policy_test']['approved'][7] = true;
$mismatch = Free_Library_Policy_Service::decide_catalogue_import_apply( 7, catalogue_import_policy_service_target() );
catalogue_import_policy_service_assert_valid_decision( $mismatch, false );
catalogue_import_policy_service_assert( array( array( 42, array(), 7 ) ) === $GLOBALS['catalogue_import_policy_test']['calls'], 'ambient current actor cannot replace the explicit actor' );

$calls_before_missing_user = count( $GLOBALS['catalogue_import_policy_test']['calls'] );
$missing_user = Free_Library_Policy_Service::decide_catalogue_import_apply( 55, catalogue_import_policy_service_target() );
$GLOBALS['catalogue_import_policy_test']['users'][55] = false;
catalogue_import_policy_service_assert_valid_decision( $missing_user, false );
catalogue_import_policy_service_assert( $calls_before_missing_user === count( $GLOBALS['catalogue_import_policy_test']['calls'] ), 'missing user is denied before edit authority' );

foreach ( array( 'owned', 'ambiguous' ) as $projection ) {
	$rejected_projection = Free_Library_Policy_Service::decide_catalogue_import_apply( 9, catalogue_import_policy_service_target( $projection ) );
	catalogue_import_policy_service_assert( array() === $rejected_projection, "LMS {$projection} projection is rejected as malformed" );
}

$malformed = array(
	Free_Library_Policy_Service::decide_catalogue_import_apply( 0, catalogue_import_policy_service_target() ),
	Free_Library_Policy_Service::decide_catalogue_import_apply( 9, array( 'item_id' => 42, 'item_version_id' => 84, 'projection_kind' => 'standalone', 'extra' => true ) ),
	Free_Library_Policy_Service::decide_catalogue_import_apply( 9, array( 'item_id' => 0, 'item_version_id' => 84, 'projection_kind' => 'standalone' ) ),
);
foreach ( $malformed as $result ) {
	catalogue_import_policy_service_assert( array() === $result, 'malformed actor/target returns the fixed invalid empty result' );
}

fwrite( STDOUT, "PASS: catalogue-import-policy-service\n" );
