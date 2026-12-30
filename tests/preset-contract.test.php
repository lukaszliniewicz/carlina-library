<?php

declare(strict_types=1);

if (!defined('ABSPATH')) {
    define('ABSPATH', __DIR__ . '/');
}

$GLOBALS['free_library_preset_contract_calls'] = 0;
$GLOBALS['free_library_preset_contract_writes'] = 0;

function preset_contract_host_call(...$args): void {
    $GLOBALS['free_library_preset_contract_calls']++;
}

function preset_contract_host_write(...$args): void {
    $GLOBALS['free_library_preset_contract_writes']++;
}

function get_option(...$args) { preset_contract_host_call(...$args); return false; }
function update_option(...$args) { preset_contract_host_write(...$args); return true; }
function add_action(...$args) { preset_contract_host_call(...$args); }
function add_filter(...$args) { preset_contract_host_call(...$args); }
function register_rest_route(...$args) { preset_contract_host_call(...$args); return true; }

function preset_contract_assert($condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function preset_contract_source(string $relative_path): string {
    $path = dirname(__DIR__) . '/' . $relative_path;
    preset_contract_assert(is_file($path), "Expected source file to exist: {$relative_path}");
    $source = file_get_contents($path);
    preset_contract_assert(false !== $source, "Expected source file to be readable: {$relative_path}");
    return $source;
}

$source = preset_contract_source('free-library/includes/core/class-free-library-preset-contract.php');
$bootstrap = preset_contract_source('free-library/free-library.php');
$capability_source = preset_contract_source('free-library/includes/core/class-free-library-capability-contract.php');

preset_contract_assert(
    1 === substr_count($bootstrap, "require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-preset-contract.php';"),
    'The preset contract must be required exactly once by the plugin bootstrap.'
);
preset_contract_assert(
    false === strpos($bootstrap, 'Free_Library_Preset_Contract::get_schema('),
    'The plugin bootstrap must not invoke the preset contract.'
);
preset_contract_assert(false !== strpos($source, 'final class Free_Library_Preset_Contract'), 'The preset contract must be final.');
preset_contract_assert(1 === substr_count($source, 'public static function get_schema('), 'The preset contract must expose one public schema method.');
preset_contract_assert(false === strpos($source, 'function __construct('), 'The preset contract must not define a constructor.');

foreach (array(
    'add_action', 'add_filter', 'add_option', 'cache_delete', 'cache_set',
    'current_user_can', 'delete_option', 'error_log', 'file_get_contents',
    'file_put_contents', 'get_current_user_id', 'get_option', 'get_role',
    'get_users', 'is_admin', 'is_plugin_active', 'register_rest_route',
    'update_option', 'update_user_meta', 'wp_get_current_user', 'wp_remote_get',
    'wp_remote_post', 'wp_remote_request', 'wp_schedule_event', 'wpdb',
    '$_SERVER', 'gethostname', 'php_uname', 'curl_', 'fopen', 'scandir', 'unlink',
) as $forbidden_token) {
    preset_contract_assert(false === strpos($source, $forbidden_token), "The preset contract must not use {$forbidden_token}.");
}
preset_contract_assert(false === strpos($source, 'personal_mode'), 'Preset identifiers must not become a scattered runtime mode.');
preset_contract_assert(false === strpos($source, 'iarf_mode'), 'Organisation identity must not become a scattered runtime mode.');
preset_contract_assert(false !== strpos($source, "if ( ! defined( 'ABSPATH' ) )"), 'The direct-access guard must remain present.');

require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-capability-contract.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-preset-contract.php';

$schema = Free_Library_Preset_Contract::get_schema();
preset_contract_assert(0 === $GLOBALS['free_library_preset_contract_calls'], 'Reading the schema must not call a host boundary.');
preset_contract_assert(0 === $GLOBALS['free_library_preset_contract_writes'], 'Reading the schema must not write through a host boundary.');

preset_contract_assert(array_keys($schema) === array('schema_version', 'metadata_only', 'application_posture', 'preset_ids', 'presets'), 'The preset schema key order must remain stable.');
preset_contract_assert(1 === $schema['schema_version'], 'The preset schema version must be one.');
preset_contract_assert(true === $schema['metadata_only'], 'The preset schema must be metadata-only.');
preset_contract_assert('preview_only' === $schema['application_posture'], 'The preset schema must be preview-only.');
preset_contract_assert($schema['preset_ids'] === array('personal_vault', 'private_circle', 'family_library', 'personal_publisher', 'organization_library', 'iarf_organization'), 'Preset identifiers must have the exact stable order.');
preset_contract_assert(array_keys($schema['presets']) === $schema['preset_ids'], 'Preset descriptors must use the exact stable order.');
preset_contract_assert(
    '1e02b1bcb0e1b42b3689579e8e1b8ad1ae61da2f7de90327f89b53311d3daeab' === hash('sha256', serialize($schema)),
    'Every ordered preset descriptor field must change only through an intentional schema-contract update.'
);

$descriptor_keys = array(
    'preset_id', 'label', 'identity_kind', 'compatibility_profile', 'application_posture', 'accounts',
    'collaboration', 'configuration_intent', 'exposure_intent',
    'role_template_intent', 'deferred_capabilities', 'deferred_features',
);
$capability_schema = Free_Library_Capability_Contract::get_schema();
$template_names = array_keys($capability_schema['role_templates']);
foreach ($schema['presets'] as $preset_id => $descriptor) {
    preset_contract_assert(array_keys($descriptor) === $descriptor_keys, "{$preset_id} descriptor keys must remain stable.");
    preset_contract_assert($preset_id === $descriptor['preset_id'], "{$preset_id} must identify itself without aliases.");
    preset_contract_assert(in_array($descriptor['identity_kind'], array('personal', 'organization'), true), "{$preset_id} identity kind must be bounded.");
    preset_contract_assert(in_array($descriptor['compatibility_profile'], array('neutral', 'iarf'), true), "{$preset_id} compatibility profile must be bounded.");
    preset_contract_assert('preview_only' === $descriptor['application_posture'], "{$preset_id} must remain preview-only.");
    preset_contract_assert(in_array($descriptor['exposure_intent']['kind'], array('explicit_default', 'choice_required', 'preserve_current'), true), "{$preset_id} exposure intent must be bounded.");
    preset_contract_assert(in_array($descriptor['role_template_intent']['posture'], array('future_adoption_target', 'preserve_current'), true), "{$preset_id} role intent posture must be bounded.");
    foreach ($descriptor['role_template_intent']['templates'] as $template) {
        preset_contract_assert(in_array($template, $template_names, true), "{$preset_id} role intent must reference an ADR-0008 template key.");
    }
    foreach ($descriptor['deferred_capabilities'] as $capability) {
        preset_contract_assert(in_array($capability, $capability_schema['capabilities'], true), "{$preset_id} deferred capabilities must use the capability vocabulary.");
    }
}

preset_contract_assert('personal' === $schema['presets']['personal_vault']['identity_kind'], 'Personal Vault retains personal identity intent.');
preset_contract_assert('neutral' === $schema['presets']['personal_vault']['compatibility_profile'], 'Personal Vault retains neutral compatibility intent.');
preset_contract_assert('single_owner' === $schema['presets']['personal_vault']['accounts']['model'], 'Personal Vault has one owner.');
preset_contract_assert('members_only' === $schema['presets']['personal_vault']['exposure_intent']['catalogue_visibility'], 'Personal Vault catalogue is members-only by default.');
preset_contract_assert('members_only' === $schema['presets']['personal_vault']['exposure_intent']['access_visibility'], 'Personal Vault access is members-only by default.');
preset_contract_assert('administrator' === $schema['presets']['personal_vault']['role_template_intent']['templates']['owner'], 'Personal Vault administrator intent uses the ADR-0008 key.');
preset_contract_assert('public' === $schema['presets']['personal_publisher']['exposure_intent']['catalogue_visibility'], 'Personal Publisher catalogue is public by default.');
preset_contract_assert('public' === $schema['presets']['personal_publisher']['exposure_intent']['access_visibility'], 'Personal Publisher access is public by default.');
preset_contract_assert('choice_required' === $schema['presets']['private_circle']['exposure_intent']['kind'], 'Private Circle requires explicit exposure choices.');
$family = $schema['presets']['family_library'];
preset_contract_assert('Family Library' === $family['label'] && 'personal' === $family['identity_kind'] && 'neutral' === $family['compatibility_profile'], 'Family Library is a neutral personal preset.');
preset_contract_assert(array('kind' => 'explicit_default', 'catalogue_visibility' => 'members_only', 'access_visibility' => 'members_only') === $family['configuration_intent'] && array('kind' => 'explicit_default', 'catalogue_visibility' => 'members_only', 'access_visibility' => 'members_only') === $family['exposure_intent'], 'Family Library has fixed members-only exposure.');
$family_private_circle = $family;
unset($family_private_circle['preset_id'], $family_private_circle['label'], $family_private_circle['configuration_intent'], $family_private_circle['exposure_intent']);
$circle_private_circle = $schema['presets']['private_circle'];
unset($circle_private_circle['preset_id'], $circle_private_circle['label'], $circle_private_circle['configuration_intent'], $circle_private_circle['exposure_intent']);
preset_contract_assert($family_private_circle === $circle_private_circle, 'Family Library keeps the accounts, collaboration, roles and deferred features of Private Circle.');
preset_contract_assert('choice_required' === $schema['presets']['organization_library']['exposure_intent']['kind'], 'Organization Library requires explicit exposure choices.');
preset_contract_assert('preserve_current' === $schema['presets']['iarf_organization']['exposure_intent']['kind'], 'The organisation preset preserves current exposure.');
preset_contract_assert('iarf' === $schema['presets']['iarf_organization']['compatibility_profile'], 'The organisation preset retains its compatibility profile.');
preset_contract_assert(array() === $schema['presets']['iarf_organization']['role_template_intent']['templates'], 'The organisation preset does not infer role templates.');

$schema_again = Free_Library_Preset_Contract::get_schema();
preset_contract_assert($schema === $schema_again, 'Repeated schema reads must be deterministic.');
preset_contract_assert(false !== strpos($capability_source, "'administrator' => array("), 'The capability contract must retain the administrator template key.');

fwrite(STDOUT, "PASS: preset contract\n");
