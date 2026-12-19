<?php

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );
define( 'FREE_LIBRARY_VERSION', 'feature-registry-contract-test' );

$GLOBALS['free_library_feature_registry_context_option'] = false;
$GLOBALS['free_library_feature_registry_option_values'] = array();
$GLOBALS['free_library_feature_registry_option_names'] = array();
$GLOBALS['free_library_feature_registry_option_writes'] = 0;
$GLOBALS['free_library_feature_registry_readiness_calls'] = 0;
$GLOBALS['free_library_feature_registry_readiness'] = false;
$GLOBALS['free_library_feature_registry_host_calls'] = 0;
$GLOBALS['free_library_feature_registry_host_instances'] = 0;
$GLOBALS['free_library_feature_registry_user_decision_calls'] = 0;

function get_option( $name, $default = false ) {
    $GLOBALS['free_library_feature_registry_option_names'][] = $name;

    if ( 'free_library_installation_context' === $name ) {
        return $GLOBALS['free_library_feature_registry_context_option'];
    }

    if ( array_key_exists( $name, $GLOBALS['free_library_feature_registry_option_values'] ) ) {
        return $GLOBALS['free_library_feature_registry_option_values'][ $name ];
    }

    return $default;
}

function update_option() { $GLOBALS['free_library_feature_registry_option_writes']++; return true; }
function add_option() { $GLOBALS['free_library_feature_registry_option_writes']++; return true; }
function delete_option() { $GLOBALS['free_library_feature_registry_option_writes']++; return true; }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_title( $value ) { return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( (string) $value ) ), '-' ); }
// This unit contract stubs the existing rollout gate only to control ready vs.
// requested diagnostics. Its direct option reads are locked separately below.
function free_library_localization_migration_ready() {
    $GLOBALS['free_library_feature_registry_readiness_calls']++;
    return $GLOBALS['free_library_feature_registry_readiness'];
}
function bp_is_active() { $GLOBALS['free_library_feature_registry_host_calls']++; return true; }
function iarf_user_is_approved( $user_id ) { $GLOBALS['free_library_feature_registry_host_calls']++; return true; }
function get_current_user_id() { $GLOBALS['free_library_feature_registry_user_decision_calls']++; return 1; }
function current_user_can( $capability ) { $GLOBALS['free_library_feature_registry_user_decision_calls']++; return true; }

interface IARF_Search_Provider {}

class IARF_LMS_Publication_Service {
    public function __construct() { $GLOBALS['free_library_feature_registry_host_instances']++; }
    public function get_published_snapshot( $course_id ) { return array(); }
}

class IARF_LMS_Access_Policy {
    public static function can_manage( $course, $user_id ) { $GLOBALS['free_library_feature_registry_host_calls']++; return true; }
    public static function can_view_overview( $course, $user_id ) { $GLOBALS['free_library_feature_registry_host_calls']++; return true; }
    public static function can_view_content( $course, $user_id, $is_enrolled = null ) { $GLOBALS['free_library_feature_registry_host_calls']++; return true; }
}

class IARF_LMS_Localization_Service {
    public function __construct() { $GLOBALS['free_library_feature_registry_host_instances']++; }
    public function assert_media_upload_context( $course_id, $entity_type, $entity_id, $role, $language, $timeline_group, $expected_revision ) { return array(); }
}

function feature_registry_assert( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-installation-context.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-feature-registry.php';

function feature_registry_snapshot( $context = false, array $options = array(), $readiness = false ) {
    $GLOBALS['free_library_feature_registry_context_option'] = $context;
    $GLOBALS['free_library_feature_registry_option_values'] = $options;
    $GLOBALS['free_library_feature_registry_readiness'] = $readiness;

    $reads_before = count( $GLOBALS['free_library_feature_registry_option_names'] );
    $readiness_calls_before = $GLOBALS['free_library_feature_registry_readiness_calls'];
    $snapshot = Free_Library_Feature_Registry::get_diagnostic_snapshot();
    $reads_after = count( $GLOBALS['free_library_feature_registry_option_names'] );

    // The rollout gate is stubbed in this test. This boundary therefore covers
    // only the registry's direct reads, not the gate's rollout-state reads.
    $expected_direct_registry_option_reads = array(
        Free_Library_Installation_Context::OPTION_NAME,
        'free_library_localization_enabled',
        'free_library_variant_player_enabled',
        'free_library_video_stream_provider',
        'free_library_video_archive_provider',
        'free_library_catalogue_visibility',
        'free_library_access_visibility',
    );
    feature_registry_assert(
        $reads_before + count( $expected_direct_registry_option_reads ) === $reads_after,
        'A diagnostic snapshot must directly read the installation context once and exactly the six permitted feature options.'
    );
    feature_registry_assert(
        $expected_direct_registry_option_reads === array_slice( $GLOBALS['free_library_feature_registry_option_names'], $reads_before ),
        'The registry itself must not directly read a secret, identity, ownership, sharing, rollout-state, or other unlisted option.'
    );
    feature_registry_assert(
        $readiness_calls_before + 1 === $GLOBALS['free_library_feature_registry_readiness_calls'],
        'The existing localization readiness gate must be called exactly once per diagnostic snapshot.'
    );

    return $snapshot;
}

function feature_registry_assert_real_readiness_gate_option_boundary() {
    $helpers_source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/free-library-helpers.php' );
    feature_registry_assert( false !== $helpers_source, 'The real localization readiness helper source must be available for its option-boundary contract.' );

    $function_start = strpos( $helpers_source, 'function free_library_localization_migration_ready()' );
	$function_end = strpos( $helpers_source, 'function free_library_localization_feature_enabled()', $function_start );
    feature_registry_assert( false !== $function_start && false !== $function_end, 'The real localization readiness helper must remain separately identifiable.' );

	$gate_source = substr( $helpers_source, $function_start, $function_end - $function_start );
    preg_match_all( "/get_option\\s*\\(\\s*'([^']+)'/", $gate_source, $option_matches );
    $real_rollout_option_reads = $option_matches[1];

    feature_registry_assert(
        array( 'free_library_localization_migration_pending', 'free_library_version' ) === $real_rollout_option_reads,
        'The real readiness gate may read only its pending-state and applied-version rollout options; update this separate boundary intentionally if the helper changes.'
    );
    // The ordered option census above covers source ordering. The actual pending
    // short circuit is exercised by localization-feature-gates.test.php.
}

feature_registry_assert_real_readiness_gate_option_boundary();

$missing = feature_registry_snapshot();
feature_registry_assert( 1 === $missing['schema_version'], 'The snapshot must expose schema version 1.' );
feature_registry_assert( true === $missing['diagnostic_only'], 'The registry must declare itself diagnostic-only.' );
feature_registry_assert( 'legacy' === $missing['configuration_source'], 'Missing context must report the legacy configuration source.' );
feature_registry_assert( 'legacy' === $missing['installation']['setup_status'], 'Missing context must retain the legacy setup state.' );
feature_registry_assert( 'legacy' === $missing['installation']['compatibility_profile'], 'Missing context must retain the legacy compatibility profile.' );
feature_registry_assert( ! array_key_exists( 'identity', $missing ), 'Diagnostic snapshots must not contain installation identity data.' );
feature_registry_assert( false === $missing['features']['localization']['configured'], 'Missing feature options must be distinguishable from an explicit false value.' );
feature_registry_assert( false === $missing['features']['localization']['requested'], 'Missing localization options must retain the current false default.' );
feature_registry_assert( false === $missing['features']['localization']['ready'], 'The current readiness gate must be represented directly.' );
feature_registry_assert( false === $missing['features']['localization']['effective'], 'A missing localization option must not be effective.' );
feature_registry_assert( false === $missing['features']['variant_player']['configured'], 'Missing variant-player options must be distinguishable from an explicit false value.' );
feature_registry_assert( 'youtube' === $missing['video_providers']['stream']['legacy_default'], 'Missing stream provider options must retain the youtube legacy default.' );
feature_registry_assert( true === $missing['video_providers']['stream']['valid'], 'A missing stream provider must be valid through its legacy default.' );
feature_registry_assert( null === $missing['video_providers']['stream']['observed'], 'A missing stream provider must not be reported as a stored value.' );
feature_registry_assert( 'google_drive' === $missing['video_providers']['archive']['legacy_default'], 'Missing archive provider options must retain the Google Drive legacy default.' );
feature_registry_assert( 'public' === $missing['visibility']['catalogue']['legacy_default'], 'Missing catalogue visibility must retain the public legacy default.' );
feature_registry_assert( 'public' === $missing['visibility']['access']['legacy_default'], 'Missing access visibility must retain the public legacy default.' );
feature_registry_assert( true === $missing['video_providers']['archive']['valid'], 'A missing archive provider must be valid through its legacy default.' );
feature_registry_assert( true === $missing['visibility']['catalogue']['valid'], 'A missing catalogue visibility must be valid through its legacy default.' );
feature_registry_assert( true === $missing['visibility']['access']['valid'], 'A missing access visibility must be valid through its legacy default.' );

$malformed = feature_registry_snapshot( array( 'schema_version' => 'wrong', 'setup_status' => 'configured' ) );
feature_registry_assert( 'legacy' === $malformed['configuration_source'], 'Malformed installation context must remain legacy.' );
$wrong_schema = feature_registry_snapshot( array( 'schema_version' => 2, 'setup_status' => 'unconfigured', 'compatibility_profile' => 'neutral' ) );
feature_registry_assert( 'legacy' === $wrong_schema['configuration_source'], 'Wrong-schema installation context must remain legacy.' );

$neutral = feature_registry_snapshot( array(
    'schema_version' => 1,
    'setup_status' => 'unconfigured',
    'compatibility_profile' => 'neutral',
) );
feature_registry_assert( 'explicit' === $neutral['configuration_source'], 'A valid neutral context must report an explicit configuration source.' );
feature_registry_assert( 'unconfigured' === $neutral['installation']['setup_status'], 'The registry must reuse normalized setup state from the installation context.' );
feature_registry_assert( 'neutral' === $neutral['installation']['compatibility_profile'], 'The registry must reuse the explicit neutral profile.' );

$iarf = feature_registry_snapshot( array(
    'schema_version' => 1,
    'setup_status' => 'configured',
    'identity' => array( 'kind' => 'organization', 'name' => 'IARF', 'slug' => 'iarf' ),
    'compatibility_profile' => 'iarf',
) );
feature_registry_assert( 'explicit' === $iarf['configuration_source'], 'A valid organisation context must report an explicit configuration source.' );
feature_registry_assert( 'configured' === $iarf['installation']['setup_status'], 'The registry must retain a configured setup state.' );
feature_registry_assert( 'iarf' === $iarf['installation']['compatibility_profile'], 'The registry must retain an explicit organisation profile.' );
feature_registry_assert( ! array_key_exists( 'identity', $iarf ), 'Configured identity must not be copied into diagnostic output.' );

$not_ready = feature_registry_snapshot(
    false,
    array(
        'free_library_localization_enabled' => true,
        'free_library_variant_player_enabled' => '1',
    ),
    false
);
feature_registry_assert( true === $not_ready['features']['localization']['configured'], 'Explicit localization options must be reported as configured.' );
feature_registry_assert( true === $not_ready['features']['localization']['requested'], 'Truthy localization options must be requested.' );
feature_registry_assert( false === $not_ready['features']['localization']['ready'], 'Readiness must remain separate from option requests.' );
feature_registry_assert( false === $not_ready['features']['localization']['effective'], 'Localization must remain ineffective before migration readiness.' );
feature_registry_assert( true === $not_ready['features']['variant_player']['requested'], 'Truthy variant-player options must be requested.' );
feature_registry_assert( false === $not_ready['features']['variant_player']['effective'], 'Variant player must remain ineffective before migration readiness.' );

$ready = feature_registry_snapshot(
    false,
    array(
        'free_library_localization_enabled' => true,
        'free_library_variant_player_enabled' => false,
    ),
    true
);
feature_registry_assert( true === $ready['features']['localization']['effective'], 'Localization must be effective only when requested and ready.' );
feature_registry_assert( true === $ready['features']['variant_player']['ready'], 'The readiness result must apply to variant-player diagnostics.' );
feature_registry_assert( false === $ready['features']['variant_player']['requested'], 'Explicit false variant-player options must remain unrequested.' );
feature_registry_assert( false === $ready['features']['variant_player']['effective'], 'A ready but unrequested variant player must remain ineffective.' );

$valid = feature_registry_snapshot(
    false,
    array(
        'free_library_video_stream_provider' => 'original_file',
        'free_library_video_archive_provider' => 'local',
        'free_library_catalogue_visibility' => 'members_only',
        'free_library_access_visibility' => 'public',
    ),
    true
);
feature_registry_assert( true === $valid['video_providers']['stream']['valid'], 'The original-file stream provider must be recognized as valid.' );
feature_registry_assert( true === $valid['video_providers']['archive']['valid'], 'The local archive provider must be recognized as valid.' );
feature_registry_assert( true === $valid['visibility']['catalogue']['valid'], 'Members-only catalogue visibility must be recognized as valid.' );
feature_registry_assert( true === $valid['visibility']['access']['valid'], 'Public access visibility must be recognized as valid.' );

$invalid = feature_registry_snapshot(
    false,
    array(
        'free_library_video_stream_provider' => ' YouTube ',
        'free_library_video_archive_provider' => array( 'google_drive' ),
        'free_library_catalogue_visibility' => 'PUBLIC',
        'free_library_access_visibility' => (object) array( 'visibility' => 'members_only' ),
    ),
    true
);
feature_registry_assert( true === $invalid['video_providers']['stream']['configured'], 'Stored stream provider values must be marked configured.' );
feature_registry_assert( ' YouTube ' === $invalid['video_providers']['stream']['observed'], 'Scalar provider values must be reported without normalization.' );
feature_registry_assert( false === $invalid['video_providers']['stream']['valid'], 'Unsupported stream provider values must be reported invalid.' );
feature_registry_assert( null === $invalid['video_providers']['archive']['observed'], 'Non-scalar archive provider values must be reported as null.' );
feature_registry_assert( false === $invalid['video_providers']['archive']['valid'], 'Non-scalar archive provider values must be reported invalid.' );
feature_registry_assert( 'PUBLIC' === $invalid['visibility']['catalogue']['observed'], 'Scalar visibility values must be reported without normalization.' );
feature_registry_assert( false === $invalid['visibility']['catalogue']['valid'], 'Unsupported catalogue visibility values must be reported invalid.' );
feature_registry_assert( null === $invalid['visibility']['access']['observed'], 'Non-scalar access visibility values must be reported as null.' );
feature_registry_assert( false === $invalid['visibility']['access']['valid'], 'Non-scalar access visibility values must be reported invalid.' );

feature_registry_assert( true === $missing['integrations']['detected']['buddypress'], 'Integration diagnostics must retain the detected BuddyPress contract.' );
feature_registry_assert( true === $missing['integrations']['detected']['iarf_network']['available'], 'Integration diagnostics must retain detected Network detail.' );
feature_registry_assert( true === $missing['integrations']['detected']['lms']['available'], 'Integration diagnostics must retain detected LMS detail.' );
feature_registry_assert( 'unspecified' === $missing['integrations']['operator_intent'], 'Detected integrations must not imply operator intent.' );
feature_registry_assert( 0 === $GLOBALS['free_library_feature_registry_host_calls'], 'Diagnostic detection must not invoke optional host integrations.' );
feature_registry_assert( 0 === $GLOBALS['free_library_feature_registry_host_instances'], 'Diagnostic detection must not instantiate optional host services.' );
feature_registry_assert( 0 === $GLOBALS['free_library_feature_registry_user_decision_calls'], 'Diagnostic output must not make user or authorization decisions.' );
feature_registry_assert( 0 === $GLOBALS['free_library_feature_registry_option_writes'], 'Diagnostic snapshots must never write options.' );

$allowed_direct_registry_option_names = array(
    'free_library_installation_context',
    'free_library_localization_enabled',
    'free_library_variant_player_enabled',
    'free_library_video_stream_provider',
    'free_library_video_archive_provider',
    'free_library_catalogue_visibility',
    'free_library_access_visibility',
);
feature_registry_assert(
    $allowed_direct_registry_option_names === array_values( array_unique( $GLOBALS['free_library_feature_registry_option_names'] ) ),
    'With the readiness gate stubbed, only the installation context and exact direct feature-registry whitelist may be read.'
);

fwrite( STDOUT, "Feature registry contract tests passed.\n" );
