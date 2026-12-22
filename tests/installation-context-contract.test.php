<?php

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );
define( 'FREE_LIBRARY_VERSION', 'installation-context-contract-test' );

$GLOBALS['free_library_installation_context_test_option'] = false;
$GLOBALS['free_library_installation_context_option_reads'] = 0;
$GLOBALS['free_library_installation_context_option_names'] = array();
$GLOBALS['free_library_installation_context_option_writes'] = 0;
$GLOBALS['free_library_installation_context_snapshot_calls'] = 0;
$GLOBALS['free_library_installation_context_membership_calls'] = 0;
$GLOBALS['free_library_installation_context_buddypress_calls'] = 0;
$GLOBALS['free_library_installation_context_lms_instances'] = 0;

function get_option( $name, $default = false ) {
    $GLOBALS['free_library_installation_context_option_names'][] = $name;

    if ( Free_Library_Installation_Context::OPTION_NAME === $name ) {
        $GLOBALS['free_library_installation_context_option_reads']++;
        return $GLOBALS['free_library_installation_context_test_option'];
    }

    return $default;
}

function update_option() { $GLOBALS['free_library_installation_context_option_writes']++; return true; }
function add_option() { $GLOBALS['free_library_installation_context_option_writes']++; return true; }
function delete_option() { $GLOBALS['free_library_installation_context_option_writes']++; return true; }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_title( $value ) { return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( (string) $value ) ), '-' ); }

function installation_context_assert( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-installation-context.php';

function installation_context_current( $option ) {
    $GLOBALS['free_library_installation_context_test_option'] = $option;
    $reads_before = count( $GLOBALS['free_library_installation_context_option_names'] );
    $current = Free_Library_Installation_Context::get_current();
    $reads_after = count( $GLOBALS['free_library_installation_context_option_names'] );

    installation_context_assert( $reads_before + 1 === $reads_after, 'Each context snapshot must read exactly one option.' );
    installation_context_assert(
        array( Free_Library_Installation_Context::OPTION_NAME ) === array_slice( $GLOBALS['free_library_installation_context_option_names'], $reads_before ),
        'Each context snapshot must read only the installation context option.'
    );
    $GLOBALS['free_library_installation_context_snapshot_calls']++;

    return $current;
}

function installation_context_public_runtime( $option ) {
    $GLOBALS['free_library_installation_context_test_option'] = $option;
    $reads_before = count( $GLOBALS['free_library_installation_context_option_names'] );
    $runtime = Free_Library_Installation_Context::get_public_runtime();
    $reads_after = count( $GLOBALS['free_library_installation_context_option_names'] );

    installation_context_assert( $reads_before + 1 === $reads_after, 'Each public runtime projection must read exactly one option.' );
    installation_context_assert(
        array( Free_Library_Installation_Context::OPTION_NAME ) === array_slice( $GLOBALS['free_library_installation_context_option_names'], $reads_before ),
        'Each public runtime projection must read only the installation context option.'
    );
    $GLOBALS['free_library_installation_context_snapshot_calls']++;

    return $runtime;
}

function installation_context_assert_option_reads() {
    installation_context_assert(
        $GLOBALS['free_library_installation_context_snapshot_calls'] === $GLOBALS['free_library_installation_context_option_reads'],
        'Each get_current() call must perform exactly one installation context option read.'
    );
    installation_context_assert(
        array( Free_Library_Installation_Context::OPTION_NAME ) === array_values( array_unique( $GLOBALS['free_library_installation_context_option_names'] ) ),
        'Installation context must not read any other option.'
    );
}

function installation_context_run_negative_contract_test( $scenario ) {
    $command = escapeshellarg( PHP_BINARY )
        . ' ' . escapeshellarg( __FILE__ )
        . ' --contract-negative ' . escapeshellarg( $scenario );
    $process = proc_open( $command, array( 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes );
    installation_context_assert( is_resource( $process ), 'Negative contract test process should start.' );

    $stdout = stream_get_contents( $pipes[1] );
    $stderr = stream_get_contents( $pipes[2] );
    fclose( $pipes[1] );
    fclose( $pipes[2] );
    $exit_code = proc_close( $process );

    installation_context_assert( 0 === $exit_code, "Negative {$scenario} contract test failed: {$stdout}{$stderr}" );
}

if ( '--contract-negative' === ( $argv[1] ?? '' ) ) {
    $scenario = (string) ( $argv[2] ?? '' );
    eval( 'function bp_is_active() { $GLOBALS["free_library_installation_context_buddypress_calls"]++; return true; }' );
    eval( 'interface IARF_Search_Provider {}' );
    eval( 'function iarf_user_is_approved( $user_id ) { $GLOBALS["free_library_installation_context_membership_calls"]++; return true; }' );

    if ( 'non-public' === $scenario ) {
        eval( 'class IARF_LMS_Publication_Service { public function __construct() { $GLOBALS["free_library_installation_context_lms_instances"]++; } private function get_published_snapshot( $course_id ) { return array(); } }' );
        eval( 'class IARF_LMS_Access_Policy { public static function can_manage( $course, $user_id ) { return false; } public static function can_view_overview( $course, $user_id ) { return false; } public static function can_view_content( $course, $user_id, $is_enrolled = null ) { return false; } }' );
        eval( 'class IARF_LMS_Localization_Service { public function __construct() { $GLOBALS["free_library_installation_context_lms_instances"]++; } protected function assert_media_upload_context( $course_id, $entity_type, $entity_id, $role, $language, $timeline_group, $expected_revision ) { return array(); } }' );
    } elseif ( 'non-static' === $scenario ) {
        eval( 'class IARF_LMS_Publication_Service { public function __construct() { $GLOBALS["free_library_installation_context_lms_instances"]++; } public function get_published_snapshot( $course_id ) { return array(); } }' );
        eval( 'class IARF_LMS_Access_Policy { public function can_manage( $course, $user_id ) { return false; } public static function can_view_overview( $course, $user_id ) { return false; } public static function can_view_content( $course, $user_id, $is_enrolled = null ) { return false; } }' );
        eval( 'class IARF_LMS_Localization_Service { public function __construct() { $GLOBALS["free_library_installation_context_lms_instances"]++; } public function assert_media_upload_context( $course_id, $entity_type, $entity_id, $role, $language, $timeline_group, $expected_revision ) { return array(); } }' );
    } elseif ( 'magic-static' === $scenario ) {
        eval( 'class IARF_LMS_Publication_Service { public function __construct() { $GLOBALS["free_library_installation_context_lms_instances"]++; } public function get_published_snapshot( $course_id ) { return array(); } }' );
        eval( 'class IARF_LMS_Access_Policy { public static function __callStatic( $name, $arguments ) { $GLOBALS["free_library_installation_context_membership_calls"]++; return false; } }' );
        eval( 'class IARF_LMS_Localization_Service { public function __construct() { $GLOBALS["free_library_installation_context_lms_instances"]++; } public function assert_media_upload_context( $course_id, $entity_type, $entity_id, $role, $language, $timeline_group, $expected_revision ) { return array(); } }' );
    } else {
        fwrite( STDERR, "Unknown negative contract scenario.\n" );
        exit( 2 );
    }

    $lms = installation_context_current( false )['detected_integrations']['lms'];
    if ( 'non-public' === $scenario ) {
        installation_context_assert( false === $lms['publication_contract'], 'Non-public publication methods must not satisfy the contract.' );
        installation_context_assert( false === $lms['localization_contract'], 'Non-public localization methods must not satisfy the contract.' );
    } else {
        installation_context_assert( false === $lms['access_policy_contract'], 'Non-static or magic LMS policy methods must not satisfy the static contract.' );
    }
    installation_context_assert( false === $lms['available'], 'A partial LMS contract must not report full availability.' );
    installation_context_assert( 0 === $GLOBALS['free_library_installation_context_membership_calls'], 'Contract detection must not call magic or membership methods.' );
    installation_context_assert( 0 === $GLOBALS['free_library_installation_context_buddypress_calls'], 'Contract detection must not call BuddyPress.' );
    installation_context_assert( 0 === $GLOBALS['free_library_installation_context_lms_instances'], 'Contract detection must not instantiate LMS services.' );
    installation_context_assert( 0 === $GLOBALS['free_library_installation_context_option_writes'], 'Contract detection must not write options.' );
    installation_context_assert_option_reads();
    fwrite( STDOUT, "Negative installation context {$scenario} contract test passed.\n" );
    exit( 0 );
}

$missing = installation_context_current( false );
installation_context_assert( 1 === $missing['schema_version'], 'Missing option must return the current schema version.' );
installation_context_assert( 'legacy' === $missing['setup_status'], 'Missing option must remain legacy-compatible.' );
installation_context_assert( array( 'kind' => null, 'name' => '', 'slug' => '' ) === $missing['identity'], 'Legacy state must not infer an installation identity.' );
installation_context_assert( 'legacy' === $missing['compatibility_profile'], 'Missing option must retain the legacy profile.' );
installation_context_assert( 'installation-context-contract-test' === $missing['plugin_version'], 'The snapshot must expose the current plugin version.' );
installation_context_assert( false === $missing['detected_integrations']['buddypress'], 'BuddyPress must be absent before its contract is loaded.' );
installation_context_assert( false === $missing['detected_integrations']['iarf_network']['available'], 'Network availability must require both detected Network contracts.' );
installation_context_assert( false === $missing['detected_integrations']['lms']['available'], 'LMS availability must require all detected LMS contracts.' );

$malformed = installation_context_current( array( 'schema_version' => 'not-a-version', 'setup_status' => 'configured' ) );
installation_context_assert( 'legacy' === $malformed['setup_status'], 'Malformed options must fall back to the legacy state.' );

$unconfigured = installation_context_current( array(
    'schema_version' => '1',
    'setup_status' => 'unconfigured',
    'identity' => array( 'kind' => 'organization', 'name' => 'Ignored while unconfigured', 'slug' => 'ignored' ),
    'compatibility_profile' => 'neutral',
) );
installation_context_assert( 'unconfigured' === $unconfigured['setup_status'], 'A valid unconfigured option must remain unconfigured.' );
installation_context_assert( array( 'kind' => null, 'name' => '', 'slug' => '' ) === $unconfigured['identity'], 'Unconfigured state must not expose an identity.' );
installation_context_assert( 'neutral' === $unconfigured['compatibility_profile'], 'An explicit neutral profile must be preserved without inferring integrations.' );

$personal = installation_context_current( array(
    'schema_version' => 1,
    'setup_status' => 'configured',
    'identity' => array( 'kind' => 'personal', 'name' => '  <b>Jane Doe</b>  ', 'slug' => 'Jane Doe Library!' ),
    'compatibility_profile' => 'neutral',
) );
installation_context_assert( 'configured' === $personal['setup_status'], 'A personal identity with a name must configure successfully.' );
installation_context_assert( 'personal' === $personal['identity']['kind'], 'Personal identity kind must normalize exactly.' );
installation_context_assert( 'Jane Doe' === $personal['identity']['name'], 'Identity names must be sanitized.' );
installation_context_assert( 'jane-doe-library' === $personal['identity']['slug'], 'Identity slugs must be normalized.' );

$public_personal = installation_context_public_runtime( array(
    'schema_version' => 1,
    'setup_status' => 'configured',
    'identity' => array( 'kind' => 'personal', 'name' => 'Private Person', 'slug' => 'private-person' ),
    'compatibility_profile' => 'neutral',
) );
installation_context_assert( 'configured' === $public_personal['setup_status'], 'Public runtime projection must preserve setup state.' );
installation_context_assert( ! array_key_exists( 'identity', $public_personal ), 'Public runtime projection must not expose personal identity data.' );

$organization = installation_context_current( array(
    'schema_version' => 1,
    'setup_status' => 'configured',
    'identity' => array( 'kind' => 'organization', 'name' => 'International Association for Religious Freedom', 'slug' => 'iarf' ),
    'compatibility_profile' => 'iarf',
) );
installation_context_assert( 'configured' === $organization['setup_status'], 'An organization identity with a name must configure successfully.' );
installation_context_assert( 'organization' === $organization['identity']['kind'], 'Organization identity kind must normalize exactly.' );
installation_context_assert( 'iarf' === $organization['compatibility_profile'], 'The organisation profile must require explicit stored configuration.' );

$invalid_configured = installation_context_current( array(
    'schema_version' => 1,
    'setup_status' => 'configured',
    'identity' => array( 'kind' => 'collective', 'name' => array( 'not', 'a', 'name' ), 'slug' => array( 'not-a-slug' ) ),
    'compatibility_profile' => 'neutral',
) );
installation_context_assert( 'unconfigured' === $invalid_configured['setup_status'], 'Configured state without a valid identity must normalize conservatively.' );
installation_context_assert( array( 'kind' => null, 'name' => '', 'slug' => '' ) === $invalid_configured['identity'], 'Invalid configured identity fields must not leak into normalized state.' );
installation_context_assert( 'neutral' === $invalid_configured['compatibility_profile'], 'An explicit compatibility profile remains distinct from identity validation.' );

installation_context_run_negative_contract_test( 'non-public' );
installation_context_run_negative_contract_test( 'non-static' );
installation_context_run_negative_contract_test( 'magic-static' );

eval( 'function bp_is_active() { $GLOBALS["free_library_installation_context_buddypress_calls"]++; return true; }' );
eval( 'interface IARF_Search_Provider {}' );
$network_without_approval = installation_context_current( false )['detected_integrations'];
installation_context_assert( true === $network_without_approval['buddypress'], 'BuddyPress presence must be detected independently.' );
installation_context_assert( true === $network_without_approval['iarf_network']['search_provider_contract'], 'Network search contract must be detected independently.' );
installation_context_assert( false === $network_without_approval['iarf_network']['membership_approval'], 'Network approval detection must not depend on its search contract.' );
installation_context_assert( false === $network_without_approval['iarf_network']['available'], 'Network composite availability must require both contracts.' );

eval( 'function iarf_user_is_approved( $user_id ) { $GLOBALS["free_library_installation_context_membership_calls"]++; return true; }' );
$network_detected = installation_context_current( false )['detected_integrations'];
installation_context_assert( true === $network_detected['iarf_network']['membership_approval'], 'Network membership approval contract must be detected independently.' );
installation_context_assert( true === $network_detected['iarf_network']['available'], 'Network composite availability must report both detected contracts.' );

eval( 'class IARF_LMS_Publication_Service { public function __construct() { $GLOBALS["free_library_installation_context_lms_instances"]++; } public function get_published_snapshot( $course_id ) { return array(); } }' );
$publication_only = installation_context_current( false )['detected_integrations']['lms'];
installation_context_assert( true === $publication_only['publication_contract'], 'LMS publication contract must be detected independently.' );
installation_context_assert( false === $publication_only['access_policy_contract'], 'LMS publication detection must not imply the access policy.' );
installation_context_assert( false === $publication_only['publication_access_available'], 'Publication/access composite must require both contracts.' );

eval( 'class IARF_LMS_Access_Policy { public static function can_manage( $course, $user_id ) { return false; } public static function can_view_overview( $course, $user_id ) { return false; } public static function can_view_content( $course, $user_id, $is_enrolled = null ) { return false; } }' );
$publication_access = installation_context_current( false )['detected_integrations']['lms'];
installation_context_assert( true === $publication_access['access_policy_contract'], 'LMS access policy contract must be detected independently.' );
installation_context_assert( true === $publication_access['publication_access_available'], 'Publication/access composite must report availability.' );
installation_context_assert( false === $publication_access['media_upload_available'], 'Media-upload composite must require the localization contract.' );

eval( 'class IARF_LMS_Localization_Service { public function __construct() { $GLOBALS["free_library_installation_context_lms_instances"]++; } public function assert_media_upload_context( $course_id, $entity_type, $entity_id, $role, $language, $timeline_group, $expected_revision ) { return array(); } }' );
$detected = installation_context_current( false )['detected_integrations']['lms'];
installation_context_assert( true === $detected['localization_contract'], 'LMS localization contract must be detected independently.' );
installation_context_assert( true === $detected['media_upload_available'], 'Media-upload composite must report availability.' );
installation_context_assert( true === $detected['available'], 'Full LMS availability must require all contracts.' );
installation_context_assert( 0 === $GLOBALS['free_library_installation_context_membership_calls'], 'Integration detection must not call the membership approval service.' );
installation_context_assert( 0 === $GLOBALS['free_library_installation_context_buddypress_calls'], 'Integration detection must not call BuddyPress.' );
installation_context_assert( 0 === $GLOBALS['free_library_installation_context_lms_instances'], 'Integration detection must not instantiate LMS services.' );
installation_context_assert( 0 === $GLOBALS['free_library_installation_context_option_writes'], 'Installation context reads must never write an option.' );
installation_context_assert_option_reads();

// A new site reads like an old one until it is set up. Only the marker of its activation tells them apart.
eval( 'final class Free_Library_Installation_Lifecycle { public static function has_valid_marker() { $GLOBALS["free_library_installation_context_marker_reads"]++; return $GLOBALS["free_library_installation_context_marker"]; } }' );
$GLOBALS['free_library_installation_context_marker_reads'] = 0;
$configured = array( 'schema_version' => 1, 'setup_status' => 'configured', 'compatibility_profile' => 'neutral', 'identity' => array( 'kind' => 'personal', 'name' => 'Mine', 'slug' => '' ) );
foreach (
    array(
        'a new site is offered its setup'            => array( false, true, true ),
        'an old site is not'                         => array( false, false, false ),
        'a new site that is set up is not'           => array( $configured, true, false ),
        'a site stored as unconfigured is'           => array( array( 'schema_version' => 1, 'setup_status' => 'unconfigured' ), false, true ),
        'one that keeps the settings of a host is not' => array( array( 'schema_version' => 1, 'setup_status' => 'unconfigured', 'compatibility_profile' => 'iarf' ), false, false ),
    ) as $case => list( $option, $marker, $offered )
) {
    $GLOBALS['free_library_installation_context_test_option'] = $option;
    $GLOBALS['free_library_installation_context_marker'] = $marker;
    installation_context_assert( $offered === Free_Library_Installation_Context::is_setup_offered(), 'Setup offer: ' . $case . '.' );
    installation_context_assert( ( $offered || $configured === $option ) === Free_Library_Installation_Context::is_guided_setup_available(), 'Guided setup: ' . $case . '.' );
}
$GLOBALS['free_library_installation_context_test_option'] = array( 'compatibility_profile' => 'iarf' ) + $configured;
installation_context_assert( false === Free_Library_Installation_Context::is_guided_setup_available(), 'Guided setup: not with the settings of a host.' );
installation_context_assert( 4 === $GLOBALS['free_library_installation_context_marker_reads'], 'The marker is read only where the status leaves it open.' );
$GLOBALS['free_library_installation_context_test_option'] = false;
$GLOBALS['free_library_installation_context_marker'] = true;
eval( 'function is_multisite() { return true; }' );
installation_context_assert( false === Free_Library_Installation_Context::is_setup_offered(), 'Setup offer: a site of a network is not offered it.' );
foreach ( array( false, $configured ) as $option ) {
    $GLOBALS['free_library_installation_context_test_option'] = $option;
    installation_context_assert( false === Free_Library_Installation_Context::is_guided_setup_available(), 'Guided setup: not on a site of a network.' );
}

fwrite( STDOUT, "Installation context contract tests passed.\n" );
