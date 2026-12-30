<?php

declare(strict_types=1);

if (!defined('ABSPATH')) {
    define('ABSPATH', __DIR__ . '/');
}

$GLOBALS['free_library_exposure_preview_calls'] = 0;
$GLOBALS['free_library_exposure_preview_writes'] = 0;

function exposure_preview_host_call(...$args): void {
    $GLOBALS['free_library_exposure_preview_calls']++;
}

function exposure_preview_host_write(...$args): void {
    $GLOBALS['free_library_exposure_preview_writes']++;
}

function get_option(...$args) { exposure_preview_host_call(...$args); return false; }
function update_option(...$args) { exposure_preview_host_write(...$args); return true; }
function add_action(...$args) { exposure_preview_host_call(...$args); }
function add_filter(...$args) { exposure_preview_host_call(...$args); }
function register_rest_route(...$args) { exposure_preview_host_call(...$args); return true; }

function exposure_preview_assert($condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function exposure_preview_source(string $relative_path): string {
    $path = dirname(__DIR__) . '/' . $relative_path;
    exposure_preview_assert(is_file($path), "Expected source file to exist: {$relative_path}");
    $source = file_get_contents($path);
    exposure_preview_assert(false !== $source, "Expected source file to be readable: {$relative_path}");
    return $source;
}

$source = exposure_preview_source('free-library/includes/core/class-free-library-exposure-preview.php');
$bootstrap = exposure_preview_source('free-library/free-library.php');

exposure_preview_assert(
    1 === substr_count($bootstrap, "require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-exposure-preview.php';"),
    'The exposure preview must be required exactly once by the plugin bootstrap.'
);
exposure_preview_assert(false === strpos($bootstrap, 'Free_Library_Exposure_Preview::preview('), 'The plugin bootstrap must not invoke the exposure preview.');
exposure_preview_assert(false !== strpos($source, 'final class Free_Library_Exposure_Preview'), 'The exposure preview must be final.');
exposure_preview_assert(1 === substr_count($source, 'public static function preview('), 'The exposure preview must expose one public preview method.');
exposure_preview_assert(false === strpos($source, 'function __construct('), 'The exposure preview must not define a constructor.');

foreach (array(
    'add_action', 'add_filter', 'add_option', 'cache_delete', 'cache_set',
    'current_user_can', 'delete_option', 'error_log', 'file_get_contents',
    'file_put_contents', 'get_current_user_id', 'get_option', 'get_role',
    'get_users', 'is_admin', 'is_plugin_active', 'register_rest_route',
    'update_option', 'update_user_meta', 'wp_get_current_user', 'wp_remote_get',
    'wp_remote_post', 'wp_remote_request', 'wp_schedule_event', 'wpdb',
    '$_SERVER', 'gethostname', 'php_uname', 'curl_', 'fopen', 'scandir', 'unlink',
) as $forbidden_token) {
    exposure_preview_assert(false === strpos($source, $forbidden_token), "The exposure preview must not use {$forbidden_token}.");
}
exposure_preview_assert(false === strpos($source, 'personal_mode'), 'The exposure preview must not introduce a scattered runtime mode.');
exposure_preview_assert(false === strpos($source, 'iarf_mode'), 'The exposure preview must not introduce a scattered runtime mode.');

require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-preset-contract.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-exposure-preview.php';

$fixed = Free_Library_Exposure_Preview::preview(array('preset_id' => 'personal_vault', 'exposure_choices' => array()));
exposure_preview_assert(0 === $GLOBALS['free_library_exposure_preview_calls'], 'A fixed preview must not call a host boundary.');
exposure_preview_assert(0 === $GLOBALS['free_library_exposure_preview_writes'], 'A fixed preview must not write through a host boundary.');
exposure_preview_assert(array_keys($fixed) === array(
    'schema_version', 'preset_contract_schema_version', 'preview_only', 'preview_ready',
    'apply_ready', 'preset_id', 'exposure_target', 'cards', 'posture', 'reason_codes',
), 'The valid preview envelope key order must remain stable.');
exposure_preview_assert(1 === $fixed['schema_version'], 'The preview schema version must be one.');
exposure_preview_assert(1 === $fixed['preset_contract_schema_version'], 'The preview must identify the preset schema version.');
exposure_preview_assert(true === $fixed['preview_only'], 'The preview must advertise its non-applied posture.');
exposure_preview_assert(true === $fixed['preview_ready'], 'The valid fixed preview must be ready for display.');
exposure_preview_assert(false === $fixed['apply_ready'], 'The pure preview must never be apply-ready.');
exposure_preview_assert('personal_vault' === $fixed['preset_id'], 'A valid preview may return only the known preset identifier.');
exposure_preview_assert(array('kind' => 'explicit_default', 'catalogue_visibility' => 'members_only', 'access_visibility' => 'members_only') === $fixed['exposure_target'], 'Personal Vault must expose both members-only targets.');
exposure_preview_assert(array() === $fixed['reason_codes'], 'A valid preview has no failure reason.');
exposure_preview_assert(array_keys($fixed['posture']) === array('applied', 'persisted', 'policy_decision', 'legacy_policy_authoritative'), 'The preview posture key order must remain stable.');
exposure_preview_assert(false === $fixed['posture']['applied'] && false === $fixed['posture']['persisted'] && false === $fixed['posture']['policy_decision'], 'A preview must not claim application, persistence, or policy evaluation.');
exposure_preview_assert(true === $fixed['posture']['legacy_policy_authoritative'], 'Legacy policy remains authoritative during preview.');

$cards = $fixed['cards'];
exposure_preview_assert(5 === count($cards), 'A valid preview must contain exactly five cards.');
exposure_preview_assert(array_column($cards, 'dimension') === array('discovery', 'content_read', 'content_download', 'interaction', 'indexability'), 'Preview cards must have the exact stable order.');
foreach ($cards as $card) {
    exposure_preview_assert(array_keys($card) === array('dimension', 'intent', 'legacy_setting_effect', 'effective_status', 'requires', 'deferred_reason'), 'Preview card keys must remain stable.');
    exposure_preview_assert('conditional' === $card['effective_status'], 'Every preview card must remain conditional.');
    exposure_preview_assert(is_array($card['requires']) && 0 < count($card['requires']), 'Every preview card must name bounded requirements.');
    exposure_preview_assert(is_string($card['deferred_reason']) && '' !== $card['deferred_reason'], 'Every preview card must name a stable caveat.');
}
exposure_preview_assert('annotation_and_comment_authority_is_deferred' === $cards[3]['deferred_reason'], 'Interaction must remain explicitly deferred.');
exposure_preview_assert('none' === $cards[3]['legacy_setting_effect'], 'Interaction has no global legacy setting target.');
exposure_preview_assert('catalogue_visibility' === $cards[4]['legacy_setting_effect'], 'Indexability must acknowledge its catalogue default input without inventing access-setting authority.');
exposure_preview_assert('members_only_catalogue_discovery_default' === $cards[0]['intent'], 'Personal Vault discovery intent must describe its restricted default.');
exposure_preview_assert('members_only_content_default' === $cards[1]['intent'], 'Personal Vault content intent must describe its restricted default.');
exposure_preview_assert('restricted_indexing_default' === $cards[4]['intent'], 'Personal Vault indexing intent must describe its restricted default.');
exposure_preview_assert(in_array('ownership_grant_or_token', $cards[1]['requires'], true), 'Content preview must retain owner, grant, and token authority.');
exposure_preview_assert(in_array('membership_or_group', $cards[1]['requires'], true), 'Content preview must retain membership and group authority.');
foreach (array_slice($cards, 0, 4) as $card) {
    exposure_preview_assert(in_array('lms_projection_authority', $card['requires'], true), 'Actor-sensitive operation cards must retain LMS projection authority.');
}
exposure_preview_assert(in_array('lms_projection_classification', $cards[4]['requires'], true), 'Anonymous indexing must retain LMS projection classification without claiming a gateway authorization call.');

$publisher = Free_Library_Exposure_Preview::preview(array('preset_id' => 'personal_publisher', 'exposure_choices' => array()));
exposure_preview_assert(array('kind' => 'explicit_default', 'catalogue_visibility' => 'public', 'access_visibility' => 'public') === $publisher['exposure_target'], 'Personal Publisher must expose both public targets.');
exposure_preview_assert('public_catalogue_discovery_default' === $publisher['cards'][0]['intent'], 'Publisher discovery intent must describe its public default.');
exposure_preview_assert('public_content_default' === $publisher['cards'][1]['intent'], 'Publisher content intent must describe its public default.');
exposure_preview_assert('public_indexing_default' === $publisher['cards'][4]['intent'], 'Publisher indexing intent must describe its public default.');

$family = Free_Library_Exposure_Preview::preview(array('preset_id' => 'family_library', 'exposure_choices' => array()));
exposure_preview_assert(true === $family['preview_ready'], 'Family Library is fixed and needs no exposure choices.');
exposure_preview_assert(array('kind' => 'explicit_default', 'catalogue_visibility' => 'members_only', 'access_visibility' => 'members_only') === $family['exposure_target'], 'Family Library fixes both exposure targets at members only.');
exposure_preview_assert('members_only_catalogue_discovery_default' === $family['cards'][0]['intent'] && 'members_only_content_default' === $family['cards'][1]['intent'] && 'restricted_indexing_default' === $family['cards'][4]['intent'], 'Family Library uses the members-only exposure explanation.');

$circle = Free_Library_Exposure_Preview::preview(array(
    'preset_id' => 'private_circle',
    'exposure_choices' => array('catalogue_visibility' => 'public', 'access_visibility' => 'members_only'),
));
exposure_preview_assert(true === $circle['preview_ready'], 'Choice-required presets become previewable only with explicit valid choices.');
exposure_preview_assert(array('kind' => 'explicit_choice', 'catalogue_visibility' => 'public', 'access_visibility' => 'members_only') === $circle['exposure_target'], 'Choice-required previews must preserve both explicit targets.');
exposure_preview_assert('members_only_content_default' === $circle['cards'][1]['intent'], 'Public discovery plus members-only access must not claim public content.');
exposure_preview_assert('catalogue_visibility_and_access_visibility' === $circle['cards'][1]['legacy_setting_effect'], 'Content preview must acknowledge both legacy gates.');
exposure_preview_assert('public_indexing_default' === $circle['cards'][4]['intent'], 'Public catalogue intent must remain indexable by default even when access is members-only.');

$circle_reordered = Free_Library_Exposure_Preview::preview(array(
    'exposure_choices' => array('access_visibility' => 'members_only', 'catalogue_visibility' => 'public'),
    'preset_id' => 'private_circle',
));
exposure_preview_assert($circle === $circle_reordered, 'Equivalent JSON property order must not change or invalidate a preview.');

$catalogue_restricted_content_public = Free_Library_Exposure_Preview::preview(array(
    'preset_id' => 'private_circle',
    'exposure_choices' => array('catalogue_visibility' => 'members_only', 'access_visibility' => 'public'),
));
exposure_preview_assert('members_only_content_default' === $catalogue_restricted_content_public['cards'][1]['intent'], 'A members-only catalogue must retain the anonymous content gate even when access defaults public.');
exposure_preview_assert('restricted_indexing_default' === $catalogue_restricted_content_public['cards'][4]['intent'], 'Indexing intent must follow catalogue visibility, not access visibility.');

$organization = Free_Library_Exposure_Preview::preview(array(
    'preset_id' => 'organization_library',
    'exposure_choices' => array('catalogue_visibility' => 'members_only', 'access_visibility' => 'public'),
));
exposure_preview_assert(true === $organization['preview_ready'], 'Organization choices must remain explicit and allowlisted.');

$iarf = Free_Library_Exposure_Preview::preview(array('preset_id' => 'iarf_organization', 'exposure_choices' => array()));
exposure_preview_assert(array('kind' => 'preserve_current', 'catalogue_visibility' => null, 'access_visibility' => null) === $iarf['exposure_target'], 'The organisation profile must preserve current exposure without a target value.');
exposure_preview_assert('preserve_current' === $iarf['cards'][0]['legacy_setting_effect'], 'Organisation discovery must retain current settings.');
exposure_preview_assert('preserve_current' === $iarf['cards'][4]['legacy_setting_effect'], 'Organisation indexing must retain current settings.');

$invalid_requests = array(
    array('request' => array(), 'reason' => 'invalid_request_shape'),
    array('request' => array('preset_id' => 'personal_vault', 'exposure_choices' => array(), 'secret' => 'do-not-echo'), 'reason' => 'invalid_request_shape'),
    array('request' => array('preset_id' => 'unknown', 'exposure_choices' => array()), 'reason' => 'unknown_preset'),
    array('request' => array('preset_id' => 'personal_vault', 'exposure_choices' => array('catalogue_visibility' => 'public')), 'reason' => 'unexpected_exposure_choice'),
    array('request' => array('preset_id' => 'personal_vault', 'exposure_choices' => array('catalogue_visibility' => 'public', 'secret' => 'do-not-echo')), 'reason' => 'unexpected_exposure_choice'),
    array('request' => array('preset_id' => 'private_circle', 'exposure_choices' => array()), 'reason' => 'missing_or_extra_exposure_choice'),
    array('request' => array('preset_id' => 'family_library', 'exposure_choices' => array('catalogue_visibility' => 'public', 'access_visibility' => 'public')), 'reason' => 'unexpected_exposure_choice'),
    array('request' => array('preset_id' => 'private_circle', 'exposure_choices' => array('catalogue_visibility' => 'secret', 'access_visibility' => 'public')), 'reason' => 'invalid_exposure_choice'),
    array('request' => array('preset_id' => 'iarf_organization', 'exposure_choices' => array('catalogue_visibility' => 'public', 'access_visibility' => 'public')), 'reason' => 'unexpected_exposure_choice'),
    array('request' => array('preset_id' => 'personal_vault', 'exposure_choices' => array('credential' => 'secret')), 'reason' => 'unexpected_exposure_choice'),
);
foreach ($invalid_requests as $case) {
    $result = Free_Library_Exposure_Preview::preview($case['request']);
    exposure_preview_assert(false === $result['preview_ready'], 'Malformed input must fail closed.');
    exposure_preview_assert(array($case['reason']) === $result['reason_codes'], 'Malformed input must return its bounded reason code.');
    exposure_preview_assert(null === $result['preset_id'], 'Malformed input must not echo arbitrary preset input.');
    exposure_preview_assert(array() === $result['cards'], 'Malformed input must not fabricate exposure cards.');
    exposure_preview_assert(false === $result['posture']['applied'] && false === $result['posture']['persisted'] && false === $result['posture']['policy_decision'], 'Malformed input must remain non-applied and non-authorizing.');
}

$secret_preview = Free_Library_Exposure_Preview::preview(array(
    'preset_id' => 'bearer-token-secret',
    'exposure_choices' => array('credential' => 'do-not-echo'),
));
$secret_serialized = serialize($secret_preview);
exposure_preview_assert(false === strpos($secret_serialized, 'bearer-token-secret'), 'Unknown preset input must not be echoed.');
exposure_preview_assert(false === strpos($secret_serialized, 'do-not-echo'), 'Arbitrary choice input must not be echoed.');

$request = array('preset_id' => 'private_circle', 'exposure_choices' => array('catalogue_visibility' => 'public', 'access_visibility' => 'members_only'));
$request_copy = $request;
Free_Library_Exposure_Preview::preview($request);
exposure_preview_assert($request === $request_copy, 'Preview input must remain immutable.');
exposure_preview_assert(0 === $GLOBALS['free_library_exposure_preview_calls'], 'All preview calls must remain host-independent.');
exposure_preview_assert(0 === $GLOBALS['free_library_exposure_preview_writes'], 'All preview calls must remain write-free.');

fwrite(STDOUT, "PASS: exposure preview contract\n");
