<?php

$root    = dirname( __DIR__ );
$uploads = file_get_contents( $root . '/free-library/includes/rest-api/class-free-library-rest-uploads-controller.php' );
$lms_upload_context_source = file_get_contents( $root . '/free-library/includes/rest-api/class-free-library-upload-lms-context.php' );
$plugin  = file_get_contents( $root . '/free-library/free-library.php' );

function assert_lms_upload_contract( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
}

function lms_upload_method_source( $source, $method ) {
    $start = strpos( $source, 'function ' . $method . '(' );
    assert_lms_upload_contract( false !== $start, "{$method} is absent." );
    $open = strpos( $source, '{', $start );
    assert_lms_upload_contract( false !== $open, "{$method} body is absent." );
    $depth = 0;
    $length = strlen( $source );
    for ( $index = $open; $index < $length; $index++ ) {
        if ( '{' === $source[$index] ) $depth++;
        if ( '}' === $source[$index] ) $depth--;
        if ( 0 === $depth ) return substr( $source, $start, $index - $start + 1 );
    }
    assert_lms_upload_contract( false, "{$method} body is incomplete." );
}

$upload_context = lms_upload_method_source( $lms_upload_context_source, 'get_lms_upload_context' );

assert_lms_upload_contract( false !== strpos( $uploads, 'get_lms_upload_context' ), 'LMS upload context is not validated.' );
// Every native and delegated upload/provider entry point shares one boundary.
assert_lms_upload_contract( 8 === substr_count( $uploads, 'Free_Library_Upload_LMS_Context::get_lms_upload_context(' ), 'All native and delegated upload/provider entry points must share the one LMS preflight boundary.' );
assert_lms_upload_contract( false !== strpos( $upload_context, 'Free_Library_LMS_Authoring_Adapter::preflight_media_upload' ), 'Exact LMS entity/revision preflight does not use the authoring adapter.' );
assert_lms_upload_contract( false === strpos( $upload_context, 'IARF_LMS_Localization_Service' ) && false === strpos( $upload_context, 'IARF_LMS_Access_Policy' ) && false === strpos( $upload_context, 'iarf_lms_' ), 'Upload preflight still reaches mutable Network classes or tables directly.' );
assert_lms_upload_contract( false !== strpos( $upload_context, 'get_current_user_id()' ), 'Upload preflight does not bind the current WordPress principal explicitly.' );
assert_lms_upload_contract( false !== strpos( $lms_upload_context_source, 'lms_upload_context_error' ) && false !== strpos( $lms_upload_context_source, "case 'course_revision_conflict':" ) && false !== strpos( $lms_upload_context_source, "case 'localization_entity_not_found':" ), 'Finite LMS upload failures are not mapped to the established REST contract.' );
assert_lms_upload_contract( false !== strpos( $lms_upload_context_source, "'expected_revision' => (int) \$context['expected_revision']" ), 'Durable claim omits the checked course revision.' );
assert_lms_upload_contract( false !== strpos( $lms_upload_context_source, "'lms_upload_claim'" ), 'Staged versions are not course/entity claimed.' );
assert_lms_upload_contract( substr_count( $uploads, 'assert_staged_lms_claim' ) >= 3, 'Drive and provider completion do not retain the exact staged identity.' );
assert_lms_upload_contract( false !== strpos( $uploads, "'/provider-claim'" ) && false !== strpos( $uploads, 'claim_provider_upload' ), 'YouTube provider claim route is incomplete.' );
assert_lms_upload_contract( false !== strpos( $uploads, "'/youtube-link'" ) && false !== strpos( $uploads, 'link_youtube_video' ), 'Existing YouTube links still require an unrelated upload session.' );
assert_lms_upload_contract( false !== strpos( $uploads, "'/gdrive-adopt'" ) && false !== strpos( $uploads, 'adopt_gdrive_file' ), 'Existing Drive files have no bounded LMS adoption path.' );
// gdrive-adoption-regression.php proves unmanaged/private handoff before actual processor overrides.
$drive_entry = lms_upload_method_source( $uploads, 'adopt_gdrive_file' );
assert_lms_upload_contract( false !== strpos( $drive_entry, 'create_gdrive_adoption_service()->adopt(' ), 'The existing Drive adoption entry point does not delegate to the extracted lifecycle service.' );
$drive_entry = lms_upload_method_source( $uploads, 'get_gdrive_upload_url' );
assert_lms_upload_contract( false !== strpos( $drive_entry, 'start_drive_upload( $request, false )' ), 'Ordinary Drive initiation must retain the generic upload path.' );
$drive_start = lms_upload_method_source( $uploads, 'start_drive_upload' );
assert_lms_upload_contract( false !== strpos( $drive_start, "free_library_max_resumable_provider_upload_bytes" ) && false !== strpos( $drive_start, "4 * GB_IN_BYTES" ), 'Direct resumable Drive uploads do not retain a dedicated 4 GiB provider-transfer ceiling.' );
assert_lms_upload_contract( false === strpos( $drive_start, "free_library_max_provider_upload_bytes" ), 'Direct resumable Drive uploads still share the server-side adoption/processing ceiling.' );
// gdrive-adoption-regression.php behaviorally proves owner admission after locked lookup and capacity.
// Exact typed response identity is behaviorally exercised by youtube-link-staging-regression.php.
// lms-drive-subtitle-regression.php proves canonical WebVTT bytes and their retained claims.

assert_lms_upload_contract( false !== strpos( $plugin, 'has_recoverable_lms_upload_claim' ) && false !== strpos( $plugin, '7 * DAY_IN_SECONDS' ), 'Interrupted claims do not have a bounded recovery grace period.' );
$claim_start = strpos( $plugin, 'private function has_recoverable_lms_upload_claim' );
// The method ends where the next class member begins (the upgrade lock helper follows it).
$claim_end = false === $claim_start ? false : strpos( $plugin, "\n\tprivate function ", $claim_start + 1 );
if ( false === $claim_end ) {
	$claim_end = false === $claim_start ? false : strpos( $plugin, 'public function upgrade_check', $claim_start );
}
assert_lms_upload_contract( false !== $claim_start && false !== $claim_end, 'Recoverable claim method boundaries are present.' );
$claim_method = substr( $plugin, $claim_start, $claim_end - $claim_start );
assert_lms_upload_contract( false !== strpos( $claim_method, 'Free_Library_LMS_Authoring_Adapter::validate_recoverable_upload_claim' ), 'Recoverable claims use the authoring adapter.' );
assert_lms_upload_contract( false === strpos( $claim_method, '$wpdb' ) && false === strpos( $claim_method, 'iarf_lms_' ), 'Recoverable claim validation no longer reads Network tables locally.' );
assert_lms_upload_contract( false !== strpos( $plugin, 'assert_versions_deletable' ), 'GC does not consult working/published LMS references.' );
assert_lms_upload_contract( false !== strpos( $plugin, "SELECT id, source_type, source_value, provider_managed, source_metadata" ), 'GC cannot read durable claim metadata.' );
$gc_start = strpos( $plugin, 'public function run_garbage_collection' );
$gc_end = strpos( $plugin, 'public function handle_pending_media_deletions', $gc_start );
$gc_method = substr( $plugin, $gc_start, $gc_end - $gc_start );
$reference_guard_position = strpos( $gc_method, 'assert_versions_deletable' );
$claim_guard_position = strpos( $gc_method, 'has_recoverable_lms_upload_claim' );
$delete_position = strpos( $gc_method, 'delete_versions', $claim_guard_position );
assert_lms_upload_contract( false !== $reference_guard_position && false !== $claim_guard_position && false !== $delete_position && $reference_guard_position < $claim_guard_position && $claim_guard_position < $delete_position, 'GC proves references and recoverable claims before orphan deletion.' );
assert_lms_upload_contract( 1 === preg_match( "/'provider_ownership'\\s*=>\\s*'unverified_non_managed'/", $uploads ) && 1 === preg_match( "/'provider_managed'\\s*=>\\s*0\\b/", $uploads ), 'Unverified YouTube IDs are treated as deletion-owned.' );
assert_lms_upload_contract( false !== strpos( $uploads, "'provider_ownership' => 'external_link'" ), 'Existing YouTube links are not marked as external non-owned media.' );

if ( ! defined( 'DAY_IN_SECONDS' ) ) define( 'DAY_IN_SECONDS', 86400 );
if ( ! function_exists( 'sanitize_key' ) ) {
    function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', (string) $value ) ); }
}
class Free_Library_LMS_Authoring_Adapter {
    public static $result = [];
    public static $calls = [];
    public static $throw = false;
    public static function validate_recoverable_upload_claim( $claim ) {
        self::$calls[] = $claim;
        if ( self::$throw ) throw new RuntimeException( 'synthetic claim lookup failure' );
        return self::$result;
    }
}
$public_claim_method = preg_replace( '/^\s*private function/', 'public function', $claim_method );
eval( 'class Free_Library_LMS_Claim_Harness {' . $public_claim_method . '}' );
$claim_harness = new Free_Library_LMS_Claim_Harness();
$claim_metadata = [ 'lms_upload_claim' => [
    'course_id' => '041',
    'entity_id' => 31,
    'entity_type' => 'attachment',
    'claimed_at_gmt' => gmdate( 'Y-m-d H:i:s', time() - 3600 ),
] ];
$claim_envelope = static function( $decision, $reason ) {
    return [
        'decision' => $decision,
        'reason' => $reason,
        'contract_version' => 1,
        'course_id' => 41,
        'entity_id' => 31,
        'entity_type' => 'attachment',
        'source' => 'gateway',
    ];
};
Free_Library_LMS_Authoring_Adapter::$result = $claim_envelope( 'valid', 'claim_linked' );
assert_lms_upload_contract( true === $claim_harness->has_recoverable_lms_upload_claim( $claim_metadata ), 'A linked in-window claim is retained.' );
assert_lms_upload_contract( [ [ 'course_id' => 41, 'entity_id' => 31, 'entity_type' => 'attachment' ] ] === Free_Library_LMS_Authoring_Adapter::$calls, 'Claim validation passes only the canonical identity projection and retains numeric-string compatibility.' );
Free_Library_LMS_Authoring_Adapter::$result = $claim_envelope( 'invalid', 'claim_unlinked' );
assert_lms_upload_contract( false === $claim_harness->has_recoverable_lms_upload_claim( $claim_metadata ), 'An unlinked in-window claim is eligible for ordinary cleanup.' );
Free_Library_LMS_Authoring_Adapter::$result = $claim_envelope( 'unavailable', 'degraded' );
assert_lms_upload_contract( true === $claim_harness->has_recoverable_lms_upload_claim( $claim_metadata ), 'Unavailable claim authority retains the orphan fail closed.' );
Free_Library_LMS_Authoring_Adapter::$result = [ 'decision' => 'valid' ];
assert_lms_upload_contract( true === $claim_harness->has_recoverable_lms_upload_claim( $claim_metadata ), 'Malformed claim authority retains the orphan fail closed.' );
Free_Library_LMS_Authoring_Adapter::$throw = true;
assert_lms_upload_contract( true === $claim_harness->has_recoverable_lms_upload_claim( $claim_metadata ), 'Throwing claim authority retains the orphan fail closed.' );
Free_Library_LMS_Authoring_Adapter::$throw = false;
$calls_before_expiry = count( Free_Library_LMS_Authoring_Adapter::$calls );
$expired_metadata = $claim_metadata;
$expired_metadata['lms_upload_claim']['claimed_at_gmt'] = gmdate( 'Y-m-d H:i:s', time() - 8 * DAY_IN_SECONDS );
assert_lms_upload_contract( false === $claim_harness->has_recoverable_lms_upload_claim( $expired_metadata ) && $calls_before_expiry === count( Free_Library_LMS_Authoring_Adapter::$calls ), 'Expired claims do not contact optional authority and do not retain an orphan.' );
$future_metadata = $claim_metadata;
$future_metadata['lms_upload_claim']['claimed_at_gmt'] = gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS );
assert_lms_upload_contract( false === $claim_harness->has_recoverable_lms_upload_claim( $future_metadata ) && $calls_before_expiry === count( Free_Library_LMS_Authoring_Adapter::$calls ), 'Future-dated claims cannot extend the bounded recovery window or contact optional authority.' );
assert_lms_upload_contract( false === $claim_harness->has_recoverable_lms_upload_claim( '{malformed' ), 'Malformed claim metadata is not treated as recoverable ownership.' );

echo "Library LMS upload lifecycle contract test passed.\n";
