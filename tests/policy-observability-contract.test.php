<?php
/**
 * Contract checks for the pure policy-observability summarizer.
 */
define( 'ABSPATH', __DIR__ );

$GLOBALS['free_library_policy_observability_calls'] = array();

function fl_policy_observability_record_call( $name ) {
    $GLOBALS['free_library_policy_observability_calls'][] = (string) $name;
}

function get_option( ...$args ) {
    fl_policy_observability_record_call( 'get_option' );
    return false;
}

function update_option( ...$args ) {
    fl_policy_observability_record_call( 'update_option' );
    return false;
}

function get_transient( ...$args ) {
    fl_policy_observability_record_call( 'get_transient' );
    return false;
}

function set_transient( ...$args ) {
    fl_policy_observability_record_call( 'set_transient' );
    return false;
}

function delete_transient( ...$args ) {
    fl_policy_observability_record_call( 'delete_transient' );
    return false;
}

function current_user( ...$args ) {
    fl_policy_observability_record_call( 'current_user' );
    return null;
}

function current_user_can( ...$args ) {
    fl_policy_observability_record_call( 'current_user_can' );
    return false;
}

function do_action( ...$args ) {
    fl_policy_observability_record_call( 'do_action' );
}

function add_action( ...$args ) {
    fl_policy_observability_record_call( 'add_action' );
}

function add_filter( ...$args ) {
    fl_policy_observability_record_call( 'add_filter' );
}

function register_rest_route( ...$args ) {
    fl_policy_observability_record_call( 'register_rest_route' );
    return false;
}

function wp_remote_get( ...$args ) {
    fl_policy_observability_record_call( 'wp_remote_get' );
    return false;
}

function policy_observability_assert( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
}

function policy_observability_source( $relative_path ) {
    $path = dirname( __DIR__ ) . '/' . $relative_path;
    policy_observability_assert( is_file( $path ), "Expected source file: {$relative_path}" );
    $source = file_get_contents( $path );
    policy_observability_assert( false !== $source, "Expected readable source file: {$relative_path}" );
    return $source;
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-policy-observability.php';
$without_contract = Free_Library_Policy_Observability::summarize(
	array(
		'operation'  => 'synthetic-operation',
		'reason'     => array( 'code' => 'synthetic-reason' ),
		'credential' => array(
			'kind'    => 'synthetic-credential',
			'present' => true,
		),
	)
);
policy_observability_assert(
	! class_exists( 'Free_Library_Policy_Contract', false )
	&& true === $without_contract['diagnostic_only']
	&& 'unknown' === $without_contract['operation']
	&& 'unknown' === $without_contract['reason']['code']
	&& 'unknown' === $without_contract['credential']['kind']
	&& array() === $GLOBALS['free_library_policy_observability_calls'],
	'An absent metadata contract must retain bounded diagnostics without loading host state.'
);
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-policy-contract.php';

$source = policy_observability_source( 'free-library/includes/core/class-free-library-policy-observability.php' );
policy_observability_assert( false !== strpos( $source, 'final class Free_Library_Policy_Observability' ), 'The summarizer must be final.' );
policy_observability_assert( 1 === substr_count( $source, 'const SCHEMA_VERSION = 1;' ), 'The schema version must be declared once.' );
policy_observability_assert( 1 === substr_count( $source, 'public static function summarize(' ), 'The summarizer must expose one public method.' );
foreach ( array( 'get_option', 'update_option', 'get_transient', 'set_transient', 'delete_transient', 'current_user', 'current_user_can', 'error_log', 'do_action', 'add_action', 'add_filter', 'register_rest_route', 'wp_remote_', 'provider', 'integration' ) as $forbidden ) {
    policy_observability_assert( false === stripos( $source, $forbidden ), "The summarizer must not contain {$forbidden}." );
}
policy_observability_assert( 1 === substr_count( $source, 'Free_Library_Policy_Contract::get_schema()' ), 'The summarizer may read the policy metadata contract exactly once.' );

$plugin_source = policy_observability_source( 'free-library/free-library.php' );
policy_observability_assert( false !== strpos( $plugin_source, "class-free-library-policy-observability.php" ), 'Bootstrap must load the summarizer.' );
policy_observability_assert( false === strpos( $plugin_source, 'Free_Library_Policy_Observability::summarize(' ), 'Bootstrap must not invoke the summarizer.' );

$decision = array(
    'schema_version' => 1,
    'allowed' => true,
    'operation' => 'metadata.view',
    'subject' => array( 'kind' => 'item', 'id' => 501 ),
    'principal' => array( 'kind' => 'wp_user', 'id' => 101 ),
    'factors' => array(
        'legacy_access_type' => 'view',
        'projection_kind' => 'standalone',
        'visibility' => 'public',
        'access_level' => 'default',
        'credential_present' => true,
        'extra' => 'must not survive',
    ),
    'reason' => array( 'code' => 'legacy_item_metadata_allowed' ),
    'credential' => array( 'kind' => 'share_token', 'present' => true ),
    'cache' => array( 'scope' => 'none' ),
    'authority' => 'canonical_policy_service.item_access',
);
$before = serialize( $decision );
$summary = Free_Library_Policy_Observability::summarize( $decision );
policy_observability_assert( $before === serialize( $decision ), 'The input envelope must remain immutable.' );
policy_observability_assert(
    array( 'schema_version', 'diagnostic_only', 'operation', 'outcome', 'subject', 'principal', 'factors', 'reason', 'credential', 'cache', 'authority' ) === array_keys( $summary ),
    'Top-level key order must be stable.'
);
policy_observability_assert(
    array(
        'schema_version' => 1,
        'diagnostic_only' => true,
        'operation' => 'metadata.view',
        'outcome' => 'allowed',
        'subject' => array( 'kind' => 'item' ),
        'principal' => array( 'kind' => 'wp_user' ),
        'factors' => array(
            'legacy_access_type' => 'view',
            'projection_kind' => 'standalone',
            'visibility' => 'public',
            'access_level' => 'default',
            'credential_present' => true,
        ),
        'reason' => array( 'code' => 'legacy_item_metadata_allowed' ),
        'credential' => array( 'kind' => 'share_token', 'present' => true ),
        'cache' => array( 'scope' => 'none' ),
        'authority' => 'canonical_policy_service.item_access',
    ) === $summary,
    'A valid policy envelope must produce the exact redacted summary.'
);
policy_observability_assert( array( 'kind' ) === array_keys( $summary['subject'] ), 'Subject identifiers must not be emitted.' );
policy_observability_assert( array( 'kind' ) === array_keys( $summary['principal'] ), 'Principal identifiers must not be emitted.' );
policy_observability_assert( array( 'code' ) === array_keys( $summary['reason'] ), 'Reason key order must be stable.' );
policy_observability_assert( array( 'kind', 'present' ) === array_keys( $summary['credential'] ), 'Credential key order must be stable.' );
policy_observability_assert( array( 'scope' ) === array_keys( $summary['cache'] ), 'Cache key order must be stable.' );

$denied = $decision;
$denied['allowed'] = false;
$denied['reason']['code'] = 'legacy_item_metadata_denied';
policy_observability_assert( 'denied' === Free_Library_Policy_Observability::summarize( $denied )['outcome'], 'False allowed must produce denied.' );
$malformed = $decision;
$malformed['allowed'] = 'false';
policy_observability_assert( 'unknown' === Free_Library_Policy_Observability::summarize( $malformed )['outcome'], 'Truthy strings must not become outcomes.' );

$operation_reasons = array(
	'metadata.view' => array( 'legacy_item_metadata_allowed', 'legacy_item_metadata_denied', 'view' ),
	'discover' => array( 'legacy_item_discover_allowed', 'legacy_item_discover_denied', 'view' ),
	'content.read' => array( 'legacy_item_content_read_allowed', 'legacy_item_content_read_denied', 'download' ),
	'content.download' => array( 'legacy_item_content_download_allowed', 'legacy_item_content_download_denied', 'download' ),
);
$expected_reason_codes = array();
foreach ( $operation_reasons as $operation => $reason_profile ) {
	list( $allowed_reason, $denied_reason, $legacy_access_type ) = $reason_profile;
	foreach ( array( true => $allowed_reason, false => $denied_reason ) as $allowed => $reason_code ) {
		$operation_decision = $decision;
		$operation_decision['allowed'] = (bool) $allowed;
		$operation_decision['operation'] = $operation;
		$operation_decision['factors']['legacy_access_type'] = $legacy_access_type;
		$operation_decision['reason']['code'] = $reason_code;
		$operation_summary = Free_Library_Policy_Observability::summarize( $operation_decision );
		policy_observability_assert( $operation === $operation_summary['operation'], "{$operation}: operation must remain observable." );
		policy_observability_assert( $reason_code === $operation_summary['reason']['code'], "{$reason_code}: reason must remain observable." );
		policy_observability_assert( $legacy_access_type === $operation_summary['factors']['legacy_access_type'], "{$operation}: legacy factor must remain observable." );
		policy_observability_assert( ( $allowed ? 'allowed' : 'denied' ) === $operation_summary['outcome'], "{$operation}: outcome must match the strict boolean." );
		$expected_reason_codes[] = $reason_code;
	}
}
$unavailable                   = $denied;
$unavailable['reason']['code'] = 'legacy_item_metadata_unavailable';
$unavailable_summary           = Free_Library_Policy_Observability::summarize( $unavailable );
policy_observability_assert(
	'denied' === $unavailable_summary['outcome']
		&& 'legacy_item_metadata_unavailable' === $unavailable_summary['reason']['code'],
	'Unavailable native policy evidence remains denied with a redacted finite diagnostic.'
);
$expected_reason_codes[] = 'legacy_item_metadata_unavailable';

$index_reason_codes = array(
	'item_index_allowed',
	'item_index_invalid_item',
	'item_index_not_published',
	'item_index_not_public',
	'item_index_unlisted',
	'item_index_lms_owned',
	'item_index_lms_ambiguous',
	'item_index_members_only',
	'item_index_catalogue_not_public',
	'item_index_query_failed',
	'item_index_no_public_type',
);
foreach ( $index_reason_codes as $reason_code ) {
	$index_decision = $decision;
	$index_decision['allowed'] = 'item_index_allowed' === $reason_code;
	$index_decision['operation'] = 'index';
	$index_decision['principal'] = array( 'kind' => 'anonymous' );
	$index_decision['factors']['legacy_access_type'] = 'index';
	$index_decision['factors']['credential_present'] = false;
	$index_decision['reason']['code'] = $reason_code;
	$index_decision['credential'] = array( 'kind' => 'none', 'present' => false );
	$index_decision['authority'] = 'canonical_policy_service.item_index';
	$index_summary = Free_Library_Policy_Observability::summarize( $index_decision );
	policy_observability_assert( 'index' === $index_summary['operation'], "{$reason_code}: index operation must remain observable." );
	policy_observability_assert( 'index' === $index_summary['factors']['legacy_access_type'], "{$reason_code}: index factor must remain observable." );
	policy_observability_assert( $reason_code === $index_summary['reason']['code'], "{$reason_code}: index reason must remain observable." );
	policy_observability_assert( 'canonical_policy_service.item_index' === $index_summary['authority'], "{$reason_code}: index authority must remain observable." );
	$expected_reason_codes[] = $reason_code;
}
sort( $expected_reason_codes, SORT_STRING );
$policy_service_source = policy_observability_source( 'free-library/includes/core/class-free-library-policy-service.php' );
preg_match_all( '/legacy_item_(?:metadata|discover|content_read|content_download)_(?:allowed|denied|unavailable)/', $policy_service_source, $service_reason_matches );
preg_match_all( '/item_index_(?:allowed|invalid_item|not_published|not_public|unlisted|lms_owned|lms_ambiguous|members_only|catalogue_not_public|query_failed|no_public_type)/', $policy_service_source, $index_reason_matches );
$service_reason_codes = array_values( array_unique( array_merge( $service_reason_matches[0], $index_reason_matches[0] ) ) );
sort( $service_reason_codes, SORT_STRING );
policy_observability_assert( $expected_reason_codes === $service_reason_codes, 'The service and observability reason vocabularies must change together.' );

$malformed_fields = array(
    'operation' => 'metadata.view\0secret',
    'subject' => array( 'kind' => 'person', 'id' => 7 ),
    'principal' => array( 'kind' => 'administrator', 'id' => 8 ),
    'factors' => array(
        'legacy_access_type' => 'raw',
        'projection_kind' => 'provider',
        'visibility' => 'internal',
        'access_level' => 'secret',
        'credential_present' => 'yes',
    ),
    'reason' => array( 'code' => 'raw-reason' ),
    'credential' => array( 'kind' => 'raw-token', 'present' => 'yes' ),
    'cache' => array( 'scope' => 'persistent' ),
    'authority' => 'raw-authority',
);
$fallback = Free_Library_Policy_Observability::summarize( $malformed_fields );
policy_observability_assert( 'unknown' === $fallback['operation'], 'Unknown operations must be bounded.' );
policy_observability_assert( 'unknown' === $fallback['subject']['kind'], 'Unknown subjects must be bounded.' );
policy_observability_assert( 'unknown' === $fallback['principal']['kind'], 'Unknown principals must be bounded.' );
policy_observability_assert( 'unknown' === $fallback['reason']['code'], 'Unknown reasons must be bounded.' );
policy_observability_assert( 'unknown' === $fallback['credential']['kind'], 'Unknown credentials must be bounded.' );
policy_observability_assert( false === $fallback['credential']['present'], 'Malformed credential presence must fall back to false.' );
policy_observability_assert( false === $fallback['factors']['credential_present'], 'Malformed factor presence must fall back to false.' );
policy_observability_assert( 'unknown' === $fallback['cache']['scope'], 'Unknown cache scopes must be bounded.' );
policy_observability_assert( 'unknown' === $fallback['authority'], 'Unknown authorities must be bounded.' );
foreach ( array( 'legacy_access_type', 'projection_kind', 'visibility', 'access_level' ) as $factor ) {
    policy_observability_assert( 'unknown' === $fallback['factors'][ $factor ], "Unknown {$factor} values must be bounded." );
}

$legacy_projection = array_replace_recursive(
	$decision,
	array(
		'factors' => array(
			'projection_kind' => 'legacy_owned',
		),
	)
);
policy_observability_assert( 'unknown' === Free_Library_Policy_Observability::summarize( $legacy_projection )['factors']['projection_kind'], 'Retired legacy_owned projection values must be redacted as unknown.' );

$hostile = array(
    'allowed' => true,
    'operation' => 'discover',
    'subject' => array( 'kind' => 'item', 'id' => 42, 'name' => 'subject-name' ),
    'principal' => array( 'kind' => 'anonymous', 'user_id' => 99, 'name' => 'principal-name' ),
    'factors' => array(
        'legacy_access_type' => 'download',
        'projection_kind' => 'linked',
        'visibility' => 'private',
        'access_level' => 'members_only',
        'credential_present' => false,
        'raw_token' => 'TOKEN-DO-NOT-LEAK',
        'selected_text' => 'PRIVATE-SELECTED-TEXT',
        'provider_path' => '/private/provider/path',
    ),
    'reason' => array( 'code' => 'legacy_item_discover_allowed', 'exception' => 'PRIVATE-EXCEPTION' ),
    'credential' => array( 'kind' => 'share_token', 'present' => false, 'token' => 'TOKEN-DO-NOT-LEAK' ),
    'cache' => array( 'scope' => 'none', 'key' => 'private-cache-key' ),
    'authority' => 'canonical_policy_service.item_access',
    'identity' => array( 'name' => 'private-identity' ),
    'lms' => array( 'course_id' => 77, 'payload' => 'private-lms-payload' ),
    'notes' => 'private notes',
);
$serialized_hostile_summary = serialize( Free_Library_Policy_Observability::summarize( $hostile ) );
foreach ( array( 'TOKEN-DO-NOT-LEAK', 'PRIVATE-SELECTED-TEXT', '/private/provider/path', 'PRIVATE-EXCEPTION', 'private-cache-key', 'private-identity', 'private-lms-payload', 'private notes' ) as $secret ) {
    policy_observability_assert( false === strpos( $serialized_hostile_summary, $secret ), 'Hostile envelope content must not be serialized into diagnostics.' );
}
policy_observability_assert( Free_Library_Policy_Observability::summarize( $hostile ) === Free_Library_Policy_Observability::summarize( $hostile ), 'Summaries must be deterministic.' );

$empty = Free_Library_Policy_Observability::summarize( null );
policy_observability_assert( 'unknown' === $empty['operation'] && 'unknown' === $empty['outcome'], 'Non-array input must normalize safely.' );
policy_observability_assert( array( 'kind' => 'unknown' ) === $empty['subject'], 'Missing subject must be redacted.' );
policy_observability_assert( array( 'kind' => 'unknown' ) === $empty['principal'], 'Missing principal must be redacted.' );
policy_observability_assert( false === $empty['factors']['credential_present'] && false === $empty['credential']['present'], 'Missing booleans must be false.' );
policy_observability_assert( array() === $GLOBALS['free_library_policy_observability_calls'], 'The summarizer must not invoke host, persistence, or integration functions.' );

fwrite( STDOUT, "Policy observability contract tests passed.\n" );
