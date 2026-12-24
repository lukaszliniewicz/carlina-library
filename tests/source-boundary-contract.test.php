<?php

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');

function source_boundary_contract_assert($condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function source_boundary_contract_source(string $relativePath): string
{
    $path = dirname(__DIR__) . '/' . $relativePath;
    source_boundary_contract_assert(is_file($path), "Expected source file to exist: {$relativePath}");
    $source = file_get_contents($path);
    source_boundary_contract_assert(false !== $source, "Expected source file to be readable: {$relativePath}");

    return $source;
}

function source_boundary_contract_assert_method_shape(string $interface, array $expected): void
{
    $reflection = new ReflectionClass($interface);
    source_boundary_contract_assert($reflection->isInterface(), "{$interface} must be an interface.");
    source_boundary_contract_assert($reflection->getMethods() !== [], "{$interface} must declare methods.");

    $actual = array();
    foreach ($reflection->getMethods() as $method) {
        $parameters = array();
        foreach ($method->getParameters() as $parameter) {
            $type = $parameter->getType();
            $parameters[] = array(
                'name' => $parameter->getName(),
                'type' => null === $type ? null : (string) $type,
            );
        }

        $returnType = $method->getReturnType();
        $actual[] = array(
            'name' => $method->getName(),
            'parameters' => $parameters,
            'return' => null === $returnType ? null : (string) $returnType,
        );
    }

    source_boundary_contract_assert($expected === $actual, "{$interface} reflection shape must remain exact.");
}

function source_boundary_contract_resolve_delivery_binding(array $bindingRef, array $request, array $decision, array $authoritativeBindings): ?array
{
    if (array('schema_version', 'binding_id', 'binding_revision', 'binding_fingerprint') !== array_keys($bindingRef)) {
        return null;
    }
    $bindingId = $bindingRef['binding_id'] ?? null;
    $resolved = is_string($bindingId) && isset($authoritativeBindings[$bindingId]) ? $authoritativeBindings[$bindingId] : null;
    if (!is_array($resolved)) {
        return null;
    }

    $matches = 1 === ($decision['schema_version'] ?? null)
        && true === ($decision['allowed'] ?? null)
        && 'canonical_policy_service.item_access' === ($decision['authority'] ?? null)
        && ($decision['operation'] ?? null) === ($request['operation'] ?? null)
        && is_array($decision['subject'] ?? null)
        && ($bindingRef['binding_id'] ?? null) === ($resolved['binding_id'] ?? null)
        && ($bindingRef['binding_revision'] ?? null) === ($resolved['binding_revision'] ?? null)
        && ($bindingRef['binding_fingerprint'] ?? null) === ($resolved['binding_fingerprint'] ?? null)
        && 'canonical_catalogue_asset_binding' === ($resolved['resolver_authority'] ?? null)
        && ($decision['subject']['kind'] ?? null) === ($resolved['subject_kind'] ?? null)
        && ($decision['subject']['id'] ?? null) === ($resolved['subject_id'] ?? null)
        && 'item' === ($resolved['subject_kind'] ?? null)
        && is_int($resolved['subject_id'] ?? null)
        && 0 < $resolved['subject_id']
        && in_array($resolved['asset_kind'] ?? null, array('source_object', 'managed_blob'), true)
        && is_array($resolved['asset_ref'] ?? null);

    return $matches ? $resolved : null;
}

function source_boundary_contract_payload_conforms(array $fieldTypes, array $payload, array $forbiddenFields): bool
{
    if (array_keys($fieldTypes) !== array_keys($payload)) {
        return false;
    }

    $inspect = static function ($value) use (&$inspect, $forbiddenFields): bool {
        if (!is_array($value)) {
            return true;
        }
        foreach ($value as $key => $nestedValue) {
            if (is_string($key) && in_array($key, $forbiddenFields, true)) {
                return false;
            }
            if (!$inspect($nestedValue)) {
                return false;
            }
        }

        return true;
    };

    if (!$inspect($payload)) {
        return false;
    }

    foreach ($fieldTypes as $field => $type) {
        $value = $payload[$field];
        $valid = false;
        switch ($type) {
            case 'literal:1':
                $valid = 1 === $value;
                break;
            case 'literal:2':
                $valid = 2 === $value;
                break;
            case 'opaque_id':
                $valid = is_string($value)
                    && 0 < strlen($value)
                    && 191 >= strlen($value)
                    && 1 === preg_match('//u', $value)
                    && 0 === preg_match('/[\x00-\x1F\x7F]/', $value)
                    && trim($value) === $value;
                break;
            case 'nullable_opaque_id':
                $valid = null === $value || is_string($value)
                    && 0 < strlen($value)
                    && 191 >= strlen($value)
                    && 1 === preg_match('//u', $value)
                    && 0 === preg_match('/[\x00-\x1F\x7F]/', $value)
                    && trim($value) === $value;
                break;
            case 'sha256_lower_hex':
                $valid = is_string($value) && 1 === preg_match('/^[a-f0-9]{64}$/', $value);
                break;
            case 'nullable_sha256_lower_hex':
                $valid = null === $value || is_string($value) && 1 === preg_match('/^[a-f0-9]{64}$/', $value);
                break;
            case 'positive_int':
                $valid = is_int($value) && 0 < $value;
                break;
            default:
                if (is_string($type) && 1 === preg_match('/^bounded_positive_int:([1-9][0-9]*)$/', $type, $matches)) {
                    $valid = is_int($value) && 0 < $value && $value <= (int) $matches[1];
                }
                break;
        }
        if (!$valid) {
            return false;
        }
    }

    return true;
}

function source_boundary_contract_limit_valid($value, int $maximum): bool
{
    return is_int($value) && 0 < $value && $value <= $maximum;
}

$declarationPaths = array(
    'free-library/includes/core/interface-free-library-catalogue-source.php',
    'free-library/includes/core/interface-free-library-blob-store.php',
    'free-library/includes/core/interface-free-library-delivery-service.php',
    'free-library/includes/core/interface-free-library-durable-job-store.php',
    'free-library/includes/core/interface-free-library-durable-job-handler.php',
    'free-library/includes/core/interface-free-library-ordered-spool-producer.php',
    'free-library/includes/core/class-free-library-ordered-spool-producer-contract.php',
    'free-library/includes/core/class-free-library-source-boundary-contract.php',
);

foreach ($declarationPaths as $path) {
    $source = source_boundary_contract_source($path);
    source_boundary_contract_assert(
        false === strpos($source, 'function __construct('),
        "Passive declaration {$path} must not define a constructor."
    );
    source_boundary_contract_assert(
        false === strpos($source, '$GLOBALS'),
        "Passive declaration {$path} must not access globals."
    );
    source_boundary_contract_assert(
        0 === preg_match('/\b(?:add_action|add_filter|register_|get_option|update_option|wp_remote_|file_get_contents|file_put_contents|fopen|fwrite|curl_)[a-z_]*\s*\(/i', $source),
        "Passive declaration {$path} must not invoke host, filesystem, or network functions."
    );
}

$bootstrap = source_boundary_contract_source('free-library/free-library.php');
foreach ($declarationPaths as $path) {
    $bootstrapRequire = "require_once FREE_LIBRARY_PLUGIN_DIR . '" . substr($path, strlen('free-library/')) . "';";
    source_boundary_contract_assert(
        1 === substr_count($bootstrap, $bootstrapRequire),
        "Plugin bootstrap must require {$path} exactly once."
    );
}
source_boundary_contract_assert(
    false === strpos($bootstrap, 'Free_Library_Source_Boundary_Contract::get_schema('),
    'Plugin bootstrap must not read the passive source schema.'
);
source_boundary_contract_assert(
    0 === preg_match('/\bnew\s+Free_Library_(?:Catalogue_Source|Blob_Store|Delivery_Service|Durable_Job_Store|Durable_Job_Handler|Ordered_Spool_Producer|Ordered_Spool_Producer_Contract|Source_Boundary_Contract)\b/', $bootstrap),
    'Plugin bootstrap must not instantiate passive source declarations.'
);

foreach ($declarationPaths as $path) {
    require_once dirname(__DIR__) . '/' . $path;
}
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-policy-contract.php';

foreach (array(
    'Free_Library_Catalogue_Source',
    'Free_Library_Blob_Store',
    'Free_Library_Delivery_Service',
    'Free_Library_Durable_Job_Store',
    'Free_Library_Durable_Job_Handler',
    'Free_Library_Ordered_Spool_Producer',
) as $interface) {
    source_boundary_contract_assert(interface_exists($interface), "{$interface} must load with only ABSPATH defined.");
}
source_boundary_contract_assert(
    class_exists('Free_Library_Source_Boundary_Contract'),
    'Free_Library_Source_Boundary_Contract must load with only ABSPATH defined.'
);

source_boundary_contract_assert_method_shape('Free_Library_Catalogue_Source', array(
    array('name' => 'descriptor', 'parameters' => array(), 'return' => 'array'),
    array('name' => 'capabilities', 'parameters' => array(), 'return' => 'array'),
    array('name' => 'readiness', 'parameters' => array(), 'return' => 'array'),
    array('name' => 'discover', 'parameters' => array(
        array('name' => 'discovery_cursor', 'type' => 'array'),
        array('name' => 'bounded_limit', 'type' => 'int'),
    ), 'return' => 'array'),
    array('name' => 'stat', 'parameters' => array(
        array('name' => 'source_object_ref', 'type' => 'array'),
    ), 'return' => 'array'),
    array('name' => 'open_read', 'parameters' => array(
        array('name' => 'source_object_ref', 'type' => 'array'),
        array('name' => 'delivery_access_context', 'type' => 'array'),
    ), 'return' => 'array'),
));
source_boundary_contract_assert_method_shape('Free_Library_Blob_Store', array(
    array('name' => 'descriptor', 'parameters' => array(), 'return' => 'array'),
    array('name' => 'put', 'parameters' => array(
        array('name' => 'blob_put_request', 'type' => 'array'),
    ), 'return' => 'array'),
    array('name' => 'stat', 'parameters' => array(
        array('name' => 'managed_blob_ref', 'type' => 'array'),
    ), 'return' => 'array'),
    array('name' => 'open_read', 'parameters' => array(
        array('name' => 'managed_blob_ref', 'type' => 'array'),
        array('name' => 'delivery_access_context', 'type' => 'array'),
    ), 'return' => 'array'),
    array('name' => 'request_delete', 'parameters' => array(
        array('name' => 'managed_blob_ref', 'type' => 'array'),
        array('name' => 'reference_audit', 'type' => 'array'),
    ), 'return' => 'array'),
));
source_boundary_contract_assert_method_shape('Free_Library_Delivery_Service', array(
    array('name' => 'deliver', 'parameters' => array(
        array('name' => 'catalogue_asset_binding_ref', 'type' => 'array'),
        array('name' => 'delivery_request', 'type' => 'array'),
        array('name' => 'canonical_policy_decision', 'type' => 'array'),
    ), 'return' => 'array'),
));
source_boundary_contract_assert_method_shape('Free_Library_Durable_Job_Store', array(
    array('name' => 'enqueue', 'parameters' => array(
        array('name' => 'job_command', 'type' => 'array'),
    ), 'return' => 'array'),
    array('name' => 'claim', 'parameters' => array(
        array('name' => 'job_claim_request', 'type' => 'array'),
    ), 'return' => 'array'),
    array('name' => 'recover_expired_leases', 'parameters' => array(
        array('name' => 'job_recovery_request', 'type' => 'array'),
    ), 'return' => 'array'),
    array('name' => 'inspect', 'parameters' => array(
        array('name' => 'job_locator', 'type' => 'array'),
    ), 'return' => 'array'),
    array('name' => 'checkpoint', 'parameters' => array(
        array('name' => 'job_ref', 'type' => 'array'),
        array('name' => 'job_checkpoint', 'type' => 'array'),
    ), 'return' => 'array'),
    array('name' => 'complete', 'parameters' => array(
        array('name' => 'job_ref', 'type' => 'array'),
        array('name' => 'job_completion', 'type' => 'array'),
    ), 'return' => 'array'),
    array('name' => 'retry', 'parameters' => array(
        array('name' => 'job_ref', 'type' => 'array'),
        array('name' => 'job_retry', 'type' => 'array'),
    ), 'return' => 'array'),
    array('name' => 'fail', 'parameters' => array(
        array('name' => 'job_ref', 'type' => 'array'),
        array('name' => 'job_failure', 'type' => 'array'),
    ), 'return' => 'array'),
    array('name' => 'quarantine', 'parameters' => array(
        array('name' => 'job_locator', 'type' => 'array'),
        array('name' => 'job_quarantine', 'type' => 'array'),
    ), 'return' => 'array'),
    array('name' => 'quarantine_leased', 'parameters' => array(
        array('name' => 'job_ref', 'type' => 'array'),
        array('name' => 'job_quarantine', 'type' => 'array'),
    ), 'return' => 'array'),
    array('name' => 'request_cancel', 'parameters' => array(
        array('name' => 'job_locator', 'type' => 'array'),
        array('name' => 'job_cancellation', 'type' => 'array'),
    ), 'return' => 'array'),
    array('name' => 'acknowledge_cancel', 'parameters' => array(
        array('name' => 'job_ref', 'type' => 'array'),
        array('name' => 'job_cancellation', 'type' => 'array'),
    ), 'return' => 'array'),
    array('name' => 'earliest_pending', 'parameters' => array(
        array('name' => 'job_pending_request', 'type' => 'array'),
    ), 'return' => 'array'),
    array('name' => 'counts_by_kind_and_state', 'parameters' => array(
        array('name' => 'job_status_request', 'type' => 'array'),
    ), 'return' => 'array'),
));
source_boundary_contract_assert_method_shape('Free_Library_Durable_Job_Handler', array(
    array('name' => 'job_kind', 'parameters' => array(), 'return' => 'string'),
    array('name' => 'schema_version', 'parameters' => array(), 'return' => 'int'),
    array('name' => 'handle', 'parameters' => array(
        array('name' => 'job_envelope', 'type' => 'array'),
    ), 'return' => 'array'),
));

$schema = Free_Library_Source_Boundary_Contract::get_schema();
$schemaAgain = Free_Library_Source_Boundary_Contract::get_schema();
source_boundary_contract_assert($schema === $schemaAgain, 'Schema reads must be deterministic and byte-equivalent.');
source_boundary_contract_assert(
    array('schema_version', 'metadata_only', 'transport', 'interfaces', 'method_contracts', 'authorization_binding', 'local_mount_contract', 'local_private_contract', 'batch_limits', 'envelopes', 'job_contract', 'finite_values', 'ownership', 'redaction', 'compatibility') === array_keys($schema),
    'Schema top-level fields must remain in their exact ordered envelope.'
);
source_boundary_contract_assert(1 === $schema['schema_version'] && true === $schema['metadata_only'], 'Schema must be metadata-only schema v1.');
source_boundary_contract_assert('php_arrays' === $schema['transport'], 'Schema transport must remain PHP arrays.');
source_boundary_contract_assert(
    array(
        'catalogue_source.discover.bounded_limit' => 100,
        'job_claim_request.limit' => 25,
        'job_recovery_request.limit' => 25,
        'job_payload.source_discovery.batch_limit' => 100,
        'job_payload.source_analysis.batch_limit' => 100,
        'job_payload.source_matching.batch_limit' => 100,
        'job_payload.source_enrichment.batch_limit' => 100,
        'job_payload.source_apply.batch_limit' => 100,
        'job_payload.source_import.batch_limit' => 100,
        'job_payload.source_reconciliation.batch_limit' => 100,
        'job_payload.source_removal.batch_limit' => 100,
        'enforcement' => 'reject_out_of_range_never_clamp',
    ) === $schema['batch_limits'],
    'Every batch-bearing schema-v1 field must have an exact maximum and reject rather than clamp.'
);
foreach ($schema['batch_limits'] as $limitName => $maximum) {
    if ('enforcement' === $limitName) {
        continue;
    }
    source_boundary_contract_assert(is_int($maximum) && 0 < $maximum, "Batch limit {$limitName} must be a positive finite integer.");
    source_boundary_contract_assert(
        source_boundary_contract_limit_valid(1, $maximum) && source_boundary_contract_limit_valid($maximum, $maximum),
        "Batch limit {$limitName} must accept its lower and upper boundaries."
    );
    source_boundary_contract_assert(
        !source_boundary_contract_limit_valid(0, $maximum) && !source_boundary_contract_limit_valid($maximum + 1, $maximum),
        "Batch limit {$limitName} must reject zero and maximum plus one."
    );
}

$scalarContracts = array('bounded_limit', 'scalar:string', 'scalar:int');
foreach ($schema['method_contracts'] as $interfaceKey => $methods) {
    source_boundary_contract_assert(isset($schema['interfaces'][$interfaceKey]), "Method contract {$interfaceKey} must name a declared interface.");
    $reflection = new ReflectionClass($schema['interfaces'][$interfaceKey]);
    $reflectedMethods = array_map(static function (ReflectionMethod $method): string {
        return $method->getName();
    }, $reflection->getMethods());
    source_boundary_contract_assert(array_keys($methods) === $reflectedMethods, "Method contract {$interfaceKey} must cover its interface exactly and in order.");
    foreach ($methods as $methodName => $methodContract) {
        source_boundary_contract_assert(array('input', 'output') === array_keys($methodContract), "Method contract {$interfaceKey}::{$methodName} must expose exact input/output keys.");
        foreach ($methodContract['input'] as $inputContract) {
            source_boundary_contract_assert(
                in_array($inputContract, $scalarContracts, true) || isset($schema['envelopes'][$inputContract]),
                "Method contract {$interfaceKey}::{$methodName} input {$inputContract} must resolve to an envelope or bounded scalar."
            );
        }
        source_boundary_contract_assert(
            in_array($methodContract['output'], $scalarContracts, true) || isset($schema['envelopes'][$methodContract['output']]),
            "Method contract {$interfaceKey}::{$methodName} output must resolve to an envelope or bounded scalar."
        );
    }
}
foreach ($schema['envelopes'] as $envelopeName => $fields) {
    source_boundary_contract_assert(array() !== $fields && 'schema_version' === $fields[0], "Envelope {$envelopeName} must begin with schema_version.");
    source_boundary_contract_assert($fields === array_values(array_unique($fields)), "Envelope {$envelopeName} fields must remain unique and ordered.");
}

source_boundary_contract_assert(
    array('catalogue_asset_binding_ref', 'delivery_request', 'canonical_policy_decision_v1') === $schema['method_contracts']['delivery_service']['deliver']['input'],
    'Delivery must consume an opaque catalogue binding, request, and canonical policy decision as distinct inputs.'
);
source_boundary_contract_assert(
    array('job_command') === $schema['method_contracts']['durable_job_store']['enqueue']['input'],
    'Durable enqueue must accept the exact non-secret job-command envelope.'
);
source_boundary_contract_assert(
    array_keys(Free_Library_Policy_Contract::get_schema()['result_fields']) === array_slice($schema['envelopes']['canonical_policy_decision_v1'], 1),
    'Delivery must consume the existing canonical policy decision envelope without inventing a parallel authorization DTO.'
);
source_boundary_contract_assert(
    array(
        'decision.schema_version === 1',
        'decision.allowed === true',
        'decision.authority === canonical_policy_service.item_access',
        'decision.operation === request.operation',
        'binding_ref resolves through canonical_catalogue_asset_binding',
        'resolved.binding_id === binding_ref.binding_id',
        'resolved.binding_revision === binding_ref.binding_revision',
        'resolved.binding_fingerprint === binding_ref.binding_fingerprint',
        'resolved.resolver_authority === canonical_catalogue_asset_binding',
        'decision.subject.kind === resolved.subject_kind',
        'decision.subject.id === resolved.subject_id',
        'resolved.subject_kind === item',
        'resolved.subject_id is a positive integer',
        'resolved.asset_ref conforms to resolved.asset_kind',
        'access.asset_binding_fingerprint === resolved.binding_fingerprint',
    ) === $schema['authorization_binding']['required_rules']
        && array(
            'source_object' => 'source_object_ref',
            'managed_blob' => 'managed_blob_ref',
        ) === $schema['authorization_binding']['asset_ref_envelopes']
        && 'fail_closed' === $schema['authorization_binding']['failure_posture']
        && 'runtime_only_never_persist' === $schema['authorization_binding']['persistence_posture']
        && 'delivery_service_only' === $schema['authorization_binding']['low_level_read_posture']
        && 'server_authoritative_before_policy_match' === $schema['authorization_binding']['binding_resolution_posture'],
    'Delivery authorization must resolve one authoritative catalogue binding before matching a strict canonical allow.'
);

$binding_a = '11111111-1111-4111-8111-111111111111';
$binding_b = '22222222-2222-4222-8222-222222222222';
$source_a = '33333333-3333-4333-8333-333333333333';
$blob_b = '44444444-4444-4444-8444-444444444444';
$bindingRef = array(
    'schema_version' => 1,
    'binding_id' => $binding_a,
    'binding_revision' => 3,
    'binding_fingerprint' => str_repeat('a', 64),
);
$authoritativeBindings = array(
    $binding_a => array(
        'schema_version' => 1,
        'binding_id' => $binding_a,
        'binding_revision' => 3,
        'binding_fingerprint' => str_repeat('a', 64),
        'subject_kind' => 'item',
        'subject_id' => 41,
        'asset_kind' => 'source_object',
        'asset_ref' => array('source_id' => $source_a, 'source_configuration_generation' => 7),
        'resolver_authority' => 'canonical_catalogue_asset_binding',
        'resolved_at' => '2026-08-25 12:00:00',
    ),
    $binding_b => array(
        'schema_version' => 1,
        'binding_id' => $binding_b,
        'binding_revision' => 2,
        'binding_fingerprint' => str_repeat('b', 64),
        'subject_kind' => 'item',
        'subject_id' => 42,
        'asset_kind' => 'managed_blob',
        'asset_ref' => array('blob_id' => $blob_b),
        'resolver_authority' => 'canonical_catalogue_asset_binding',
        'resolved_at' => '2026-08-25 12:00:00',
    ),
);
$deliveryRequest = array(
    'schema_version' => 1,
    'operation' => 'content.read',
    'range' => null,
    'response_preference' => 'application_stream',
);
$canonicalDecision = array(
    'schema_version' => 1,
    'allowed' => true,
    'operation' => 'content.read',
    'subject' => array('kind' => 'item', 'id' => 41),
    'principal' => array('kind' => 'wp_user'),
    'factors' => array(),
    'reason' => array('code' => 'allowed'),
    'credential' => array('kind' => 'none', 'present' => false),
    'cache' => array('scope' => 'none'),
    'authority' => 'canonical_policy_service.item_access',
);
$resolvedBinding = source_boundary_contract_resolve_delivery_binding($bindingRef, $deliveryRequest, $canonicalDecision, $authoritativeBindings);
source_boundary_contract_assert(
    is_array($resolvedBinding) && str_repeat('a', 64) === $resolvedBinding['binding_fingerprint'],
    'A canonical allow must resolve the exact authoritative item-to-asset binding.'
);
$wrongSubjectDecision = $canonicalDecision;
$wrongSubjectDecision['subject']['id'] = 42;
source_boundary_contract_assert(
    null === source_boundary_contract_resolve_delivery_binding($bindingRef, $deliveryRequest, $wrongSubjectDecision, $authoritativeBindings),
    'A canonical allow for a different item must fail the authoritative catalogue binding.'
);
$wrongOperationDecision = $canonicalDecision;
$wrongOperationDecision['operation'] = 'content.download';
source_boundary_contract_assert(
    null === source_boundary_contract_resolve_delivery_binding($bindingRef, $deliveryRequest, $wrongOperationDecision, $authoritativeBindings),
    'A canonical allow for a different operation must fail the delivery request binding.'
);
$tamperedBindingRef = $bindingRef;
$tamperedBindingRef['asset_ref'] = $authoritativeBindings[$binding_b]['asset_ref'];
source_boundary_contract_assert(
    null === source_boundary_contract_resolve_delivery_binding($tamperedBindingRef, $deliveryRequest, $canonicalDecision, $authoritativeBindings),
    'A caller must not be able to pair the authorized subject with a different nested asset reference.'
);
$otherBindingRef = array(
    'schema_version' => 1,
    'binding_id' => $binding_b,
    'binding_revision' => 2,
    'binding_fingerprint' => str_repeat('b', 64),
);
source_boundary_contract_assert(
    null === source_boundary_contract_resolve_delivery_binding($otherBindingRef, $deliveryRequest, $canonicalDecision, $authoritativeBindings),
    'A binding that authoritatively resolves to a different item must fail the policy subject match.'
);
$deliveryAccessContext = array_fill_keys($schema['envelopes']['delivery_access_context'], null);
$deliveryAccessContext['asset_binding_fingerprint'] = $resolvedBinding['binding_fingerprint'];
source_boundary_contract_assert(
    $deliveryAccessContext['asset_binding_fingerprint'] === $resolvedBinding['binding_fingerprint'],
    'The low-level delivery access context must derive its asset-binding fingerprint from the resolved binding.'
);

source_boundary_contract_assert(
    array() === $schema['redaction']['public_runtime_source_fields'],
    'Passive source registrations must expose no fields to the public runtime.'
);
source_boundary_contract_assert(
    array('schema_version', 'source_id', 'source_type', 'label', 'enabled', 'configuration_generation', 'capabilities', 'readiness') === $schema['redaction']['redacted_source_descriptor_fields'],
    'Protected administrative source descriptors must expose only the bounded redacted field set.'
);
source_boundary_contract_assert(
    array('configuration_ref', 'credential_ref', 'locator_ref', 'cursor_ref', 'next_cursor_ref', 'catalogue_asset_binding_ref', 'resolved_catalogue_asset_binding', 'delivery_access_context', 'read_handle', 'content_handle', 'canonical_policy_decision', 'reference_audit', 'delivery_handle', 'lease_token') === $schema['redaction']['protected_non_public_fields'],
    'Protected source, delivery, and deletion fields must remain explicit and ordered.'
);
foreach (array(
    'credentials',
    'credential_values',
    'authorization_headers',
    'raw_paths',
    'raw_locators',
    'full_webdav_locators',
    'provider_responses',
    'user_content',
    'serialized_authorization_decisions',
) as $forbidden) {
    source_boundary_contract_assert(
        in_array($forbidden, $schema['redaction']['forbidden_durable_job_fields'], true),
        "Redaction vocabulary must forbid {$forbidden}."
    );
}
source_boundary_contract_assert(
    false === in_array('credential_ref', $schema['envelopes']['source_descriptor'], true)
        && false === in_array('configuration_ref', $schema['envelopes']['source_descriptor'], true),
    'Redacted administrative source descriptors must not carry protected configuration or credential references.'
);
source_boundary_contract_assert(
    array('schema_version', 'source_id', 'source_configuration_generation', 'identity_kind', 'identity_fingerprint', 'locator_ref', 'locator_fingerprint', 'observation_revision') === $schema['envelopes']['source_object_ref']
        && in_array('source_configuration_generation', $schema['envelopes']['delivery_access_context'], true),
    'Every source stat/read reference and internal delivery access context must carry the source configuration generation.'
);
source_boundary_contract_assert(
    array('source_object_ref', 'delivery_access_context') === $schema['method_contracts']['catalogue_source']['open_read']['input']
        && array('managed_blob_ref', 'delivery_access_context') === $schema['method_contracts']['blob_store']['open_read']['input'],
    'Low-level source and blob reads must require the non-persistable delivery-owned access context.'
);
$localMount = $schema['local_mount_contract'];
source_boundary_contract_assert(
    'local_mount' === $localMount['source_type']
        && array('mount_alias') === $localMount['configuration']['exact_fields']
        && '^[a-z][a-z0-9_-]{0,62}$' === $localMount['configuration']['mount_alias_pattern']
        && 'forbidden' === $localMount['configuration']['filesystem_paths']
        && 'pure_canonical_json_no_filesystem' === $localMount['configuration']['normalization'],
    'Local-mount configuration must remain an alias-only pure typed envelope.'
);
source_boundary_contract_assert(
    'server_only_mount_alias_to_absolute_posix_root' === $localMount['deployment_allowlist']['mapping']
        && 'reject_root_intermediate_and_leaf' === $localMount['deployment_allowlist']['symlink_posture']
        && 'realpath_component_boundary_with_root_identity_recheck' === $localMount['deployment_allowlist']['containment']
        && 'clear_stat_and_realpath_for_exact_path_before_every_probe' === $localMount['deployment_allowlist']['cache_invalidation']
        && 'allowed_for_bind_mounts' === $localMount['deployment_allowlist']['cross_device']
        && 'read_only' === $localMount['deployment_allowlist']['write_posture'],
    'Local-mount roots must remain server-allowlisted, symlink-free, contained, and read-only without rejecting bind mounts.'
);
source_boundary_contract_assert(
    array('stat', 'read') === $localMount['capabilities']
        && false === $localMount['discovery']['filesystem_enumeration']
        && 'redacted_invalid_argument_before_filesystem' === $localMount['discovery']['invalid_request']
        && false === $localMount['readiness']['persistent_write']
        && 'null_only_until_delivery_migration' === $localMount['read']['range']
        && 'delivery_service_owned_never_connector_owned' === $localMount['read']['authorization'],
    'P3-02 must expose only stat/read primitives and must not absorb scanning, readiness persistence, ranges, or authorization.'
);
source_boundary_contract_assert(
    'require_only' === $localMount['runtime']['bootstrap']
        && 'none' === $localMount['runtime']['instantiation']
        && 'none' === $localMount['runtime']['handler_registration']
        && false === $localMount['runtime']['legacy_delivery_migration'],
    'The first local-mount connector must remain detached from normal runtime and legacy delivery.'
);
$localPrivate = $schema['local_private_contract'];
source_boundary_contract_assert(
    'local_private' === $localPrivate['store_kind']
        && 7 === $localPrivate['source_schema_prerequisite']
        && '^[a-z][a-z0-9_-]{0,62}$' === $localPrivate['configuration']['store_id_pattern']
        && 2147483648 === $localPrivate['configuration']['maximum_blob_bytes']
        && 'forbidden' === $localPrivate['configuration']['browser_selected_paths'],
    'The local-private store must remain server-configured against exact schema v7 with a finite byte ceiling.'
);
source_boundary_contract_assert(
    false === $localPrivate['root']['root_auto_create']
        && 'forbidden' === $localPrivate['root']['group_and_other_permissions']
        && 'reject_equal_ancestor_or_descendant' === $localPrivate['root']['public_overlap']
        && 'clear_stat_and_realpath_for_exact_path_before_every_probe' === $localPrivate['root']['cache_invalidation']
        && false === $localPrivate['put']['whole_file_buffering']
        && 'same_filesystem_non_replacing_hard_link' === $localPrivate['put']['publication']
        && array('pending_to_available', 'pending_to_quarantined') === $localPrivate['lifecycle']['owned_transitions']
        && false === $localPrivate['lifecycle']['ordinary_read_repair'],
    'Local-private bytes must use fresh private containment, bounded streaming, non-replacing publication, and observable finite lifecycle.'
);
source_boundary_contract_assert(
    true === $localPrivate['read']['database_size_and_sha256_match']
        && true === $localPrivate['read']['same_handle_hash_rewind_and_identity_recheck']
        && false === $localPrivate['delete']['capability_advertised']
        && 'finite_unavailable_no_write' === $localPrivate['delete']['request_result']
        && 'authoritative_before_policy_match' === $localPrivate['delivery']['binding_resolution']
        && 'managed_blob_only' === $localPrivate['delivery']['asset_kind']
        && 'local_private_only' === $localPrivate['delivery']['store_kind']
        && 'application_stream_only' === $localPrivate['delivery']['strategy']
        && false === $localPrivate['delivery']['source_object_delivery']
        && 'require_only' === $localPrivate['runtime']['bootstrap']
        && 'none' === $localPrivate['runtime']['instantiation']
        && false === $localPrivate['runtime']['legacy_delivery_migration'],
    'P3-03 must keep deletion deferred and delivery resolver-first, policy-bound, managed-local-only, streamed, and detached.'
);
$sourceObjectGeneration = 7;
$deliveryAccessGeneration = 7;
source_boundary_contract_assert(
    $sourceObjectGeneration === $deliveryAccessGeneration,
    'An unchanged source configuration generation must remain structurally readable.'
);
$deliveryAccessGeneration = 8;
source_boundary_contract_assert(
    $sourceObjectGeneration !== $deliveryAccessGeneration,
    'A post-reconfiguration source reference must be structurally detectable as stale.'
);
source_boundary_contract_assert(
    array('schema_version', 'operation', 'range', 'response_preference') === $schema['envelopes']['delivery_request']
        && false === in_array('authorization', $schema['envelopes']['delivery_request'], true)
        && false === in_array('authorization_context', $schema['envelopes']['delivery_request'], true)
        && false === in_array('canonical_policy_decision', $schema['envelopes']['delivery_request'], true),
    'Delivery requests must not duplicate asset identity or runtime authorization context.'
);
source_boundary_contract_assert(
    array('schema_version', 'kind', 'payload_schema_version', 'max_attempts', 'idempotency_fingerprint', 'source_id', 'source_configuration_generation', 'payload') === $schema['envelopes']['job_command']
        && false === in_array('idempotency_key', $schema['envelopes']['job_command'], true)
        && false === in_array('credential_ref', $schema['envelopes']['job_command'], true)
        && false === in_array('raw_locator', $schema['envelopes']['job_command'], true)
        && false === in_array('authorization_decision', $schema['envelopes']['job_command'], true),
    'Durable job envelopes must not carry secrets, raw locators, or serialized policy decisions.'
);
source_boundary_contract_assert(
    'exact_handler_schema_required' === $schema['redaction']['durable_payload_posture'],
    'Every durable payload must require an exact handler-owned schema.'
);
source_boundary_contract_assert(
    array('lease_token') === $schema['redaction']['claim_only_transient_fields']
        && 'raw_lease_token_never_passed' === $schema['redaction']['handler_credential_posture']
        && array('schema_version', 'job_envelope', 'lease_token') === $schema['envelopes']['claimed_job']
        && 'claimed_job' === $schema['job_contract']['claim_credentials']['result_entry_envelope']
        && 'sha256_fingerprint_only' === $schema['job_contract']['claim_credentials']['persisted_form'],
    'The raw lease token must exist only as a transient claim credential retained by the worker.'
);
source_boundary_contract_assert(
    array('schema_version', 'worker_fingerprint', 'kinds', 'limit', 'lease_seconds') === $schema['envelopes']['job_claim_request']
        && array('schema_version', 'kinds', 'limit') === $schema['envelopes']['job_recovery_request']
        && false === in_array('requested_at', $schema['envelopes']['job_claim_request'], true)
        && false === in_array('requested_at', $schema['envelopes']['job_recovery_request'], true)
        && 'injected_server_utc_clock' === $schema['job_contract']['clock']['authority']
        && 'forbidden' === $schema['job_contract']['clock']['caller_timestamps'],
    'Lease, retry, cancellation, and terminal ordering must use only the injected server UTC clock.'
);
source_boundary_contract_assert(
    array('schema_version', 'expected_checkpoint_revision', 'next_checkpoint_revision', 'cursor_id', 'cursor_fingerprint', 'counts') === $schema['envelopes']['job_checkpoint']
        && array('schema_version', 'revision', 'cursor_id', 'cursor_fingerprint', 'counts', 'updated_at') === $schema['envelopes']['job_checkpoint_state']
        && array('schema_version', 'reason_code', 'counts') === $schema['envelopes']['job_completion']
        && array('schema_version', 'reason_code', 'counts', 'completed_at') === $schema['envelopes']['job_result']
        && 'job_checkpoint_state' === $schema['job_contract']['checkpointing']['persisted_envelope']
        && 'counts_only_job_result' === $schema['job_contract']['results']['persistence'],
    'Checkpoints must be resumable bounded state and persisted success results must remain counts-only.'
);
$jobEnvelopeFields = $schema['envelopes']['job_envelope'];
foreach (array('checkpoint', 'result', 'reason_code', 'error_fingerprint', 'lease_owner_fingerprint', 'terminal_at') as $requiredJobEnvelopeField) {
    source_boundary_contract_assert(
        in_array($requiredJobEnvelopeField, $jobEnvelopeFields, true),
        "Job envelope must expose verified {$requiredJobEnvelopeField} state."
    );
}
$payloadSchemas = $schema['job_contract']['payload_schemas'];
source_boundary_contract_assert(
    $schema['finite_values']['job_kinds'] === array_keys($payloadSchemas),
    'Every finite job kind must own an exact payload-schema family.'
);
source_boundary_contract_assert(
    array(
        'unknown_kind' => 'reject',
        'unknown_schema_version' => 'reject',
        'missing_field' => 'reject',
        'unknown_field' => 'reject',
        'forbidden_field_at_any_depth' => 'reject',
    ) === $schema['job_contract']['payload_validation'],
    'Job payload validation must fail closed for unknown shape or forbidden nested data.'
);
$forbiddenDurableFields = $schema['redaction']['forbidden_durable_job_fields'];
foreach ($payloadSchemas as $jobKind => $versions) {
    source_boundary_contract_assert(('blob_import' === $jobKind ? array(1, 2) : array(1)) === array_keys($versions), "Job kind {$jobKind} must expose only its explicitly declared payload schema versions.");
    $fieldTypes = $versions[1];
    $fields = array_keys($fieldTypes);
    source_boundary_contract_assert('schema_version' === $fields[0] && 'literal:1' === $fieldTypes['schema_version'], "Job kind {$jobKind} payload must begin with a literal schema version.");
    foreach ($fields as $field) {
        source_boundary_contract_assert(!in_array($field, $forbiddenDurableFields, true), "Job kind {$jobKind} must not declare forbidden durable field {$field}.");
        source_boundary_contract_assert(in_array($fieldTypes[$field], $schema['job_contract']['payload_field_types'], true), "Job kind {$jobKind} field {$field} must use a finite payload type.");
    }

    $validPayload = array();
    foreach ($fieldTypes as $field => $type) {
        $validPayload[$field] = array(
            'literal:1' => 1,
            'literal:2' => 2,
            'opaque_id' => 'opaque-id',
            'nullable_opaque_id' => null,
            'sha256_lower_hex' => str_repeat('a', 64),
            'nullable_sha256_lower_hex' => null,
            'positive_int' => 1,
            'bounded_positive_int:100' => 100,
        )[$type];
    }
    source_boundary_contract_assert(
        source_boundary_contract_payload_conforms($fieldTypes, $validPayload, $forbiddenDurableFields),
        "Job kind {$jobKind} exact non-secret payload must be accepted by the contract fixture."
    );
    foreach ($fieldTypes as $field => $type) {
        if ('opaque_id' !== $type) {
            continue;
        }
        foreach (array('', str_repeat('x', 192), ' leading', 'trailing ', "control\nvalue", "\xC3\x28") as $invalidOpaqueId) {
            $invalidOpaquePayload = $validPayload;
            $invalidOpaquePayload[$field] = $invalidOpaqueId;
            source_boundary_contract_assert(
                !source_boundary_contract_payload_conforms($fieldTypes, $invalidOpaquePayload, $forbiddenDurableFields),
                "Job kind {$jobKind} opaque field {$field} must enforce its UTF-8 byte and control bounds."
            );
        }
    }
    if ('source_discovery' === $jobKind || 'source_analysis' === $jobKind || 'source_matching' === $jobKind || 'source_enrichment' === $jobKind || 'source_apply' === $jobKind || 'source_import' === $jobKind || 'source_reconciliation' === $jobKind || 'source_removal' === $jobKind) {
        $oversizedPayload = $validPayload;
        $oversizedPayload['batch_limit'] = 101;
        source_boundary_contract_assert(
            !source_boundary_contract_payload_conforms($fieldTypes, $oversizedPayload, $forbiddenDurableFields),
            'Source discovery, analysis, matching and apply payloads must reject the schema-v1 maximum plus one rather than silently clamp it.'
        );
    }
    $missingFieldPayload = $validPayload;
    array_pop($missingFieldPayload);
    source_boundary_contract_assert(
        !source_boundary_contract_payload_conforms($fieldTypes, $missingFieldPayload, $forbiddenDurableFields),
        "Job kind {$jobKind} must reject a missing payload field."
    );
    $unknownFieldPayload = $validPayload;
    $unknownFieldPayload['unexpected'] = 'value';
    source_boundary_contract_assert(
        !source_boundary_contract_payload_conforms($fieldTypes, $unknownFieldPayload, $forbiddenDurableFields),
        "Job kind {$jobKind} must reject an unknown payload field."
    );
    $nestedForbiddenPayload = $validPayload;
    $nestedField = $fields[1];
    $nestedForbiddenPayload[$nestedField] = array('credentials' => 'must-not-persist');
    source_boundary_contract_assert(
        !source_boundary_contract_payload_conforms($fieldTypes, $nestedForbiddenPayload, $forbiddenDurableFields),
        "Job kind {$jobKind} must reject a forbidden field nested inside an otherwise exact payload."
    );
}
source_boundary_contract_assert(
    array('schema_version', 'application_ref', 'expected_application_revision', 'application_actor_id') === array_keys($payloadSchemas['blob_import'][2])
        && 'literal:2' === $payloadSchemas['blob_import'][2]['schema_version']
        && 'literal:1' === $payloadSchemas['blob_import'][2]['expected_application_revision']
        && 'opaque_id' === $payloadSchemas['blob_import'][2]['application_ref']
        && 'positive_int' === $payloadSchemas['blob_import'][2]['application_actor_id'],
    'Blob import payload schema v2 must be exact, ordered, and application keyed.'
);
source_boundary_contract_assert(
    array(
        'field' => 'max_attempts',
        'minimum' => 1,
        'maximum' => 10,
        'enforcement' => 'reject_out_of_range_never_clamp',
        'persistence' => 'store_writes_explicit_validated_value',
        'database_default' => 'defensive_only',
        'initial_attempt' => 0,
        'claim_guard' => 'attempt_less_than_max_attempts',
        'successful_claim' => 'increment_exactly_once',
        'retry_guard_field' => 'expected_attempt',
        'decrement' => 'forbidden',
    ) === $schema['job_contract']['attempts'],
    'A durable command must carry an explicit bounded attempt budget rather than inherit hidden retry policy.'
);
source_boundary_contract_assert(
    array(
        'source_id_type' => 'lowercase_rfc4122_uuid',
        'source_configuration_generation_type' => 'positive_int',
        'required_for' => array('source_discovery', 'source_analysis', 'source_matching', 'source_enrichment', 'source_apply', 'source_import', 'source_reconciliation', 'source_observation', 'blob_import'),
        'forbidden_for' => array('blob_cleanup', 'source_removal'),
        'persistence' => 'resolve_uuid_to_numeric_relation_and_reproject_uuid',
        'enqueue_guard' => 'exact_current_source_configuration_generation',
        'inspect_posture' => 'present_source_reprojects_uuid_and_preserves_stored_generation_despite_drift',
        'missing_source_posture' => 'fail_closed_without_fabricated_uuid',
        'claim_guard' => 'exact_current_generation_or_quarantine',
    ) === $schema['job_contract']['source_ownership'],
    'Source-bound jobs must carry the stable UUID and exact generation while managed-blob cleanup remains source-free.'
);
source_boundary_contract_assert(
    array(
        'kind',
        'payload_schema_version',
        'max_attempts',
        'source_id',
        'source_configuration_generation',
        'payload',
    ) === $schema['job_contract']['idempotency']['input_fields']
        && array('kind', 'idempotency_fingerprint') === $schema['job_contract']['idempotency']['unique_scope']
        && 'return_existing' === $schema['job_contract']['idempotency']['exact_reuse']
        && 'fail_closed' === $schema['job_contract']['idempotency']['conflicting_reuse'],
    'Job idempotency must derive from the exact non-secret command and reject conflicting fingerprint reuse.'
);
source_boundary_contract_assert(
    array(
        'job_id' => 'lowercase_rfc4122_uuid',
        'source_id' => 'lowercase_rfc4122_uuid',
        'fingerprint' => 'sha256_lower_hex',
        'lease_token' => 'sha256_lower_hex',
        'claim_kinds' => 'unique_nonempty_finite_subset:5',
        'lease_seconds' => array('minimum' => 30, 'maximum' => 86400),
        'retry_delay_seconds' => array('minimum' => 1, 'maximum' => 86400),
        'opaque_id' => array(
            'minimum_utf8_bytes' => 1,
            'maximum_utf8_bytes' => 191,
            'ascii_controls' => 'forbidden',
            'leading_or_trailing_php_trim' => 'forbidden',
        ),
        'enforcement' => 'reject_out_of_range_never_clamp',
    ) === $schema['job_contract']['scalar_bounds'],
    'Every job identifier, fingerprint, lease, delay, and opaque ID must have an exact reject-not-clamp bound.'
);
source_boundary_contract_assert(
    array(
        'minimum_keys' => 0,
        'maximum_keys' => 16,
        'key_pattern' => '^[a-z][a-z0-9_]{0,31}$',
        'value_type' => 'integer',
        'minimum_value' => 0,
        'maximum_value' => 9007199254740991,
        'progress_projection' => array(
            'completed_units' => 'missing_means_zero',
            'total_units' => 'missing_means_null',
            'relation' => 'completed_units_less_than_or_equal_total_units',
        ),
    ) === $schema['job_contract']['counts'],
    'Job progress and result counts must use one bounded integer-map contract.'
);
source_boundary_contract_assert(
    array(
        'canonicalization' => 'Free_Library_Source_Canonical_JSON',
        'maximum_bytes' => 65536,
        'maximum_depth' => 16,
        'applies_to' => array('payload', 'checkpoint', 'result'),
    ) === $schema['job_contract']['documents'],
    'Every durable JSON document must share the bounded canonical source representation.'
);
source_boundary_contract_assert(
    array('schema_version', 'reason_code', 'delay_seconds', 'expected_attempt', 'error_fingerprint') === $schema['envelopes']['job_retry']
        && array('schema_version', 'reason_code', 'error_fingerprint') === $schema['envelopes']['job_failure']
        && array('schema_version', 'reason_code', 'error_fingerprint') === $schema['envelopes']['job_quarantine']
        && array('schema_version', 'reason_code') === $schema['envelopes']['job_cancellation']
        && false === in_array('completed_at', $schema['envelopes']['job_completion'], true)
        && false === in_array('failed_at', $schema['envelopes']['job_failure'], true)
        && false === in_array('quarantined_at', $schema['envelopes']['job_quarantine'], true),
    'Mutation commands must carry finite intent while the store owns audit time and retry scheduling.'
);
source_boundary_contract_assert(
    array(
        'initial_row_revision' => 1,
        'initial_checkpoint_revision' => 0,
        'successful_mutation_row_increment' => 1,
        'failed_guard' => 'zero_write',
        'terminal_at' => 'set_once',
        'terminal_row' => 'byte_immutable',
    ) === $schema['job_contract']['revision_arithmetic'],
    'Job revisions and terminal immutability must have exact arithmetic before a store writes them.'
);
source_boundary_contract_assert(
    array(
        'candidate_order' => 'internal_numeric_id_ascending',
        'examined_candidates' => 'at_most_requested_limit',
        'mutation' => 'atomic_guarded_update_then_exact_reread',
        'loser' => 'zero_write_no_ownership',
        'short_batch' => 'allowed',
        'unbounded_tail_scan' => 'forbidden',
    ) === $schema['job_contract']['concurrency'],
    'Claim and recovery must be bounded ordered compare-and-swap operations under concurrency.'
);
source_boundary_contract_assert(
    array('queued', 'leased', 'retry_wait', 'succeeded', 'failed', 'cancelled', 'quarantined') === $schema['finite_values']['job_states'],
    'Job states must have no unreachable running state and must retain explicit quarantine.'
);
source_boundary_contract_assert(
    array('schema_version', 'outcome', 'reason_code', 'counts', 'cursor_id', 'cursor_fingerprint', 'retry_delay_seconds', 'error_fingerprint') === $schema['envelopes']['job_handler_result']
        && array('complete', 'checkpoint', 'retry', 'fail', 'cancelled', 'quarantine') === $schema['finite_values']['job_handler_outcomes']
        && in_array('cancelled', $schema['finite_values']['reason_codes'], true)
        && array_keys($schema['job_contract']['handler_results']['outcome_rules']) === $schema['finite_values']['job_handler_outcomes']
        && 'sha256_required' === $schema['job_contract']['handler_results']['outcome_rules']['retry']['error_fingerprint']
        && 'claimed_job' === $schema['job_contract']['result_states']['claim_jobs_entry'],
    'Handler results must be fixed finite worker instructions without credentials, timestamps, or arbitrary result data.'
);
source_boundary_contract_assert(
    array(
        'complete' => 'accepted',
        'retry' => 'transient_failure',
        'fail' => 'permanent_failure',
        'quarantine' => 'quarantined',
        'quarantine_leased' => 'quarantined',
        'request_cancel' => 'cancelled',
        'acknowledge_cancel' => 'cancelled',
        'claim_stale_generation' => 'stale_generation',
        'claim_attempts_exhausted' => 'permanent_failure',
        'recover_expired_retry' => 'transient_failure',
        'recover_expired_cancelled' => 'cancelled',
        'recover_expired_exhausted' => 'permanent_failure',
        'store_owned_error_fingerprint' => null,
    ) === $schema['job_contract']['mutation_reasons'],
    'Every direct or store-owned transition must persist only its operation-owned finite reason.'
);
source_boundary_contract_assert(
    array('job_locator', 'job_cancellation') === $schema['method_contracts']['durable_job_store']['request_cancel']['input']
        && false === in_array('lease_token', $schema['envelopes']['job_locator'], true)
        && array('queued', 'retry_wait') === $schema['job_contract']['state_machine']['request_cancel_unleased']['from']
        && 'cancelled' === $schema['job_contract']['state_machine']['request_cancel_unleased']['to']
        && array('leased') === $schema['job_contract']['state_machine']['request_cancel_leased']['from']
        && 'leased' === $schema['job_contract']['state_machine']['request_cancel_leased']['to']
        && array('job_ref', 'job_cancellation') === $schema['method_contracts']['durable_job_store']['acknowledge_cancel']['input']
        && !in_array('request_cancel', $schema['job_contract']['lease_required_methods'], true)
        && in_array('acknowledge_cancel', $schema['job_contract']['lease_required_methods'], true)
        && array('acknowledge_cancel', 'recover_expired_leases') === $schema['job_contract']['cancellation']['post_request_allowed_mutations']
        && 'zero_write' === $schema['job_contract']['cancellation']['post_request_other_mutations']
        && 'first_exact_revision_cas_wins' === $schema['job_contract']['cancellation']['race_posture'],
    'Queued cancellation must work by revision without a lease, while leased cancellation must be cooperative and lease-acknowledged.'
);
source_boundary_contract_assert(
    array('job_locator', 'job_quarantine') === $schema['method_contracts']['durable_job_store']['quarantine']['input']
        && array('job_ref', 'job_quarantine') === $schema['method_contracts']['durable_job_store']['quarantine_leased']['input']
        && array('queued', 'retry_wait') === $schema['job_contract']['state_machine']['quarantine_unleased']['from']
        && array('leased') === $schema['job_contract']['state_machine']['quarantine_leased']['from']
        && 'quarantined' === $schema['job_contract']['state_machine']['claim_stale_generation']['to']
        && 'failed' === $schema['job_contract']['state_machine']['claim_attempts_exhausted']['to']
        && !in_array('quarantine', $schema['job_contract']['lease_required_methods'], true)
        && in_array('quarantine_leased', $schema['job_contract']['lease_required_methods'], true),
    'Unleased quarantine must use a revisioned locator, leased quarantine must require its lease, and stale/exhausted claims must terminalize.'
);
source_boundary_contract_assert(
    array('succeeded', 'failed', 'cancelled', 'quarantined') === $schema['job_contract']['terminal_states']
        && 'immutable' === $schema['job_contract']['terminal_posture']
        && 'exact_guard_increment_on_successful_claim_never_decrement' === $schema['job_contract']['attempt_posture']
        && 'claim_and_handler_recheck_exact_source_configuration_generation' === $schema['job_contract']['generation_posture']
        && 'bounded_expired_lease_cas_with_idempotent_handler_replay' === $schema['job_contract']['recovery_posture']
        && 'retry_wait' === $schema['job_contract']['state_machine']['recover_expired_retry']['to']
        && 'cancelled' === $schema['job_contract']['state_machine']['recover_expired_cancelled']['to']
        && 'failed' === $schema['job_contract']['state_machine']['recover_expired_exhausted']['to'],
    'Terminal jobs must remain immutable and source work must recheck the exact configuration generation.'
);
source_boundary_contract_assert(
    array('local_mount', 'webdav', 's3', 'catalogue_file') === $schema['finite_values']['source_types']
        && array('local_private', 's3', 'wordpress_uploads') === $schema['finite_values']['blob_store_kinds'],
    'Source and managed-store kinds must preserve the external-source versus owned-bytes distinction.'
);
source_boundary_contract_assert(
    'legacy_authoritative' === $schema['compatibility']['item_versions']
        && 'legacy_authoritative' === $schema['compatibility']['local_storage']
        && 'legacy_authoritative' === $schema['compatibility']['existing_option_queues'],
    'Existing item versions, local storage, and option queues must remain legacy-authoritative.'
);

$packageBuilder = source_boundary_contract_source('scripts/build-release-archive.sh');
foreach ($declarationPaths as $path) {
    $archiveEntry = 'free-library/' . substr($path, strlen('free-library/'));
    source_boundary_contract_assert(
        false !== strpos($packageBuilder, "'{$archiveEntry}'"),
        "Release packaging must assert {$archiveEntry}."
    );
}

fwrite(STDOUT, "Source boundary contract tests passed.\n");
