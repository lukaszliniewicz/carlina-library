<?php

declare(strict_types=1);

if (!defined('ABSPATH')) {
    define('ABSPATH', __DIR__ . '/');
}

$GLOBALS['free_library_capability_contract_stub_calls'] = 0;
$GLOBALS['free_library_capability_contract_stub_writes'] = 0;

function capability_contract_record_stub(bool $write = false): void {
    if ($write) {
        $GLOBALS['free_library_capability_contract_stub_writes']++;
        return;
    }

    $GLOBALS['free_library_capability_contract_stub_calls']++;
}

function add_action(...$args) { capability_contract_record_stub(); }
function add_filter(...$args) { capability_contract_record_stub(); }
function add_option(...$args) { capability_contract_record_stub(true); return true; }
function add_role(...$args) { capability_contract_record_stub(true); return null; }
function add_cap(...$args) { capability_contract_record_stub(true); }
function cache_delete(...$args) { capability_contract_record_stub(true); }
function cache_set(...$args) { capability_contract_record_stub(true); }
function current_user_can(...$args) { capability_contract_record_stub(); return false; }
function delete_option(...$args) { capability_contract_record_stub(true); return true; }
function delete_transient(...$args) { capability_contract_record_stub(true); return true; }
function get_current_user_id(...$args) { capability_contract_record_stub(); return 0; }
function get_option(...$args) { capability_contract_record_stub(); return $args[1] ?? false; }
function get_role(...$args) { capability_contract_record_stub(); return null; }
function get_transient(...$args) { capability_contract_record_stub(); return false; }
function get_user_by(...$args) { capability_contract_record_stub(); return false; }
function get_users(...$args) { capability_contract_record_stub(); return array(); }
function is_admin(...$args) { capability_contract_record_stub(); return false; }
function is_plugin_active(...$args) { capability_contract_record_stub(); return false; }
function register_activation_hook(...$args) { capability_contract_record_stub(); }
function register_deactivation_hook(...$args) { capability_contract_record_stub(); }
function register_rest_route(...$args) { capability_contract_record_stub(); return true; }
function remove_cap(...$args) { capability_contract_record_stub(true); }
function remove_role(...$args) { capability_contract_record_stub(true); }
function set_transient(...$args) { capability_contract_record_stub(true); return true; }
function update_option(...$args) { capability_contract_record_stub(true); return true; }
function update_user_meta(...$args) { capability_contract_record_stub(true); return true; }
function user_can(...$args) { capability_contract_record_stub(); return false; }
function wp_get_current_user(...$args) { capability_contract_record_stub(); return null; }
function wp_remote_get(...$args) { capability_contract_record_stub(); return false; }
function wp_remote_post(...$args) { capability_contract_record_stub(); return false; }
function wp_remote_request(...$args) { capability_contract_record_stub(); return false; }
function wp_schedule_event(...$args) { capability_contract_record_stub(true); return true; }
function wp_schedule_single_event(...$args) { capability_contract_record_stub(true); return true; }

function capability_contract_assert($condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function capability_contract_source(string $relative_path): string {
    $path = dirname(__DIR__) . '/' . $relative_path;
    capability_contract_assert(is_file($path), "Expected source file to exist: {$relative_path}");

    $source = file_get_contents($path);
    capability_contract_assert(false !== $source, "Expected source file to be readable: {$relative_path}");

    return $source;
}

function capability_contract_expected_schema(): array {
    $capabilities = array(
        'free_library_manage_installation',
        'free_library_manage_catalogue',
        'free_library_manage_members',
        'free_library_manage_workspaces',
        'free_library_manage_sources',
        'free_library_create_items',
        'free_library_edit_own_items',
        'free_library_edit_others_items',
        'free_library_delete_own_items',
        'free_library_delete_others_items',
        'free_library_publish_items',
        'free_library_view_private_items',
        'free_library_share_items',
        'free_library_moderate',
        'free_library_annotate',
        'free_library_comment',
    );

    return array(
        'schema_version' => 1,
        'metadata_only' => true,
        'capabilities' => $capabilities,
        'role_templates' => array(
            'administrator' => $capabilities,
            'manager' => array_slice($capabilities, 1),
            'editor' => array(
                'free_library_create_items',
                'free_library_edit_own_items',
                'free_library_edit_others_items',
                'free_library_delete_own_items',
                'free_library_delete_others_items',
                'free_library_publish_items',
                'free_library_view_private_items',
                'free_library_share_items',
                'free_library_moderate',
                'free_library_annotate',
                'free_library_comment',
            ),
            'contributor' => array(
                'free_library_create_items',
                'free_library_edit_own_items',
                'free_library_delete_own_items',
                'free_library_share_items',
                'free_library_annotate',
                'free_library_comment',
            ),
            'member' => array(
                'free_library_annotate',
                'free_library_comment',
            ),
        ),
        'legacy_authorities' => array(
            'wordpress_administrator' => array(
                'kind' => 'wordpress_capability',
                'factor' => 'manage_options',
                'posture' => 'legacy_authoritative',
            ),
            'wordpress_editor' => array(
                'kind' => 'wordpress_capability',
                'factor' => 'edit_others_posts',
                'posture' => 'legacy_authoritative',
            ),
            'wordpress_uploader' => array(
                'kind' => 'wordpress_capability',
                'factor' => 'upload_files',
                'posture' => 'legacy_authoritative',
            ),
            'member_access' => array(
                'kind' => 'wordpress_authentication_with_optional_iarf_approval',
                'factor' => 'free_library_current_user_has_member_access',
                'posture' => 'legacy_authoritative',
            ),
            'workspace_management' => array(
                'kind' => 'optional_buddypress_group_authority',
                'factor' => 'group_admin_or_moderator',
                'posture' => 'legacy_authoritative',
            ),
            'lms_projection' => array(
                'kind' => 'external_gateway',
                'factor' => 'iarf_lms_library_gateway_v1',
                'posture' => 'external_authoritative',
            ),
        ),
        'assignment' => array(
            'runtime_registration' => false,
            'activation_assignment' => false,
            'upgrade_assignment' => false,
            'identity_driven' => false,
            'integration_detection_driven' => false,
            'legacy_checks_authoritative' => true,
            'authority' => 'future_explicit_adoption',
        ),
    );
}

$source = capability_contract_source('free-library/includes/core/class-free-library-capability-contract.php');
$bootstrap = capability_contract_source('free-library/free-library.php');

capability_contract_assert(
    1 === substr_count($bootstrap, "require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-capability-contract.php';"),
    'The capability contract must be required exactly once by the plugin bootstrap.'
);
capability_contract_assert(
    false === strpos($bootstrap, 'Free_Library_Capability_Contract::get_schema('),
    'The plugin bootstrap must not invoke the metadata contract.'
);
capability_contract_assert(
    false !== strpos($source, 'final class Free_Library_Capability_Contract'),
    'The capability contract must be final.'
);
capability_contract_assert(
    1 === substr_count($source, 'public static function get_schema('),
    'The capability contract must expose exactly one public static schema method.'
);
capability_contract_assert(false === strpos($source, 'function __construct('), 'The capability contract must not define a constructor.');
capability_contract_assert(1 === substr_count($source, 'const SCHEMA_VERSION = 1;'), 'The schema version must be declared exactly once.');

$forbidden_invocations = array(
    'add_action',
    'add_filter',
    'add_option',
    'add_role',
    'add_cap',
    'cache_delete',
    'cache_set',
    'current_user_can',
    'delete_option',
    'delete_transient',
    'error_log',
    'file_get_contents',
    'file_put_contents',
    'flush_rewrite_rules',
    'get_current_user_id',
    'get_option',
    'get_role',
    'get_transient',
    'get_user_by',
    'get_users',
    'is_admin',
    'is_plugin_active',
    'register_activation_hook',
    'register_deactivation_hook',
    'register_rest_route',
    'remove_cap',
    'remove_role',
    'set_transient',
    'update_option',
    'update_user_meta',
    'user_can',
    'wp_get_current_user',
    'wp_remote_get',
    'wp_remote_post',
    'wp_remote_request',
    'wp_schedule_event',
    'wp_schedule_single_event',
);
foreach ($forbidden_invocations as $function_name) {
    capability_contract_assert(
        1 !== preg_match('/\\b' . preg_quote($function_name, '/') . '\\s*\\(/', $source),
        "The capability contract must not invoke {$function_name}()."
    );
}

foreach (array('class_exists', 'function_exists', 'interface_exists', 'gethostname', 'php_uname', '$_SERVER', '$wpdb', 'curl_', 'fopen', 'fwrite', 'scandir', 'unlink') as $forbidden_token) {
    capability_contract_assert(false === strpos($source, $forbidden_token), "The capability contract must not inspect or use {$forbidden_token}.");
}

capability_contract_assert(false !== strpos($source, "if ( ! defined( 'ABSPATH' ) )"), 'The capability contract must retain the direct-access guard.');
capability_contract_assert(0 === preg_match('/const\\s+FREE_LIBRARY_[A-Z0-9_]+\\s*=/', $source), 'The vocabulary must not be duplicated as per-capability constants.');

// Counted no-op stubs make this assertion explicit: loading and reading this
// contract must not call or write through any host/runtime boundary.
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-capability-contract.php';
$schema = Free_Library_Capability_Contract::get_schema();
capability_contract_assert(0 === $GLOBALS['free_library_capability_contract_stub_calls'], 'Reading the schema must not call a runtime stub.');
capability_contract_assert(0 === $GLOBALS['free_library_capability_contract_stub_writes'], 'Reading the schema must not write through a runtime stub.');

$expected = capability_contract_expected_schema();
capability_contract_assert($expected === $schema, 'The capability schema must match the exact ordered contract.');
capability_contract_assert(array_keys($schema) === array_keys($expected), 'The top-level schema key order must remain stable.');

$capabilities = $schema['capabilities'];
capability_contract_assert(count($capabilities) === count(array_unique($capabilities)), 'Capability names must not be duplicated.');
capability_contract_assert(array_keys($capabilities) === range(0, count($capabilities) - 1), 'Capabilities must use a contiguous ordered list.');

foreach ($schema['role_templates'] as $template_name => $template) {
    capability_contract_assert(count($template) === count(array_unique($template)), "The {$template_name} template must not duplicate capabilities.");
    foreach ($template as $capability) {
        capability_contract_assert(in_array($capability, $capabilities, true), "The {$template_name} template contains an unknown capability.");
    }
}
capability_contract_assert($schema['role_templates']['administrator'] === $capabilities, 'Administrator must contain every capability in order.');
capability_contract_assert($schema['role_templates']['manager'] === array_slice($capabilities, 1), 'Manager must exclude only installation management.');

$schema_again = Free_Library_Capability_Contract::get_schema();
capability_contract_assert($schema === $schema_again, 'Repeated schema reads must be deterministic.');

fwrite(STDOUT, "PASS: capability contract\n");
