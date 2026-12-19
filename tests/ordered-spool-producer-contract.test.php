<?php

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/fake-wordpress/');

function ordered_spool_producer_assert(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$interfacePath = dirname(__DIR__) . '/free-library/includes/core/interface-free-library-ordered-spool-producer.php';
$interfaceSource = file_get_contents($interfacePath);
ordered_spool_producer_assert(false !== $interfaceSource, 'The ordered-spool producer interface must be readable.');
ordered_spool_producer_assert(false === strpos($interfaceSource, 'function __construct('), 'The ordered-spool producer declaration must not define a constructor.');
ordered_spool_producer_assert(false === strpos($interfaceSource, '$GLOBALS'), 'The ordered-spool producer declaration must not access globals.');
ordered_spool_producer_assert(
    0 === preg_match('/\b(?:add_action|add_filter|register_|get_option|update_option|wp_remote_|file_get_contents|file_put_contents|fopen|fwrite|curl_|proc_open|shell_exec|exec\s*\()\b/i', $interfaceSource),
    'The ordered-spool producer declaration must not invoke host, filesystem, process, or network functions.'
);

require_once $interfacePath;
ordered_spool_producer_assert(interface_exists('Free_Library_Ordered_Spool_Producer'), 'The ordered-spool producer interface must load with only ABSPATH defined.');

$contractPath = dirname(__DIR__) . '/free-library/includes/core/class-free-library-ordered-spool-producer-contract.php';
$contractSource = file_get_contents($contractPath);
ordered_spool_producer_assert(false !== $contractSource, 'The ordered-spool producer contract must be readable.');
ordered_spool_producer_assert(false === strpos($contractSource, 'function __construct('), 'The ordered-spool producer contract must not define a constructor.');
ordered_spool_producer_assert(false === strpos($contractSource, '$GLOBALS'), 'The ordered-spool producer contract must not access globals.');
ordered_spool_producer_assert(
    0 === preg_match('/\b(?:add_action|add_filter|register_|get_option|update_option|wp_remote_|file_get_contents|file_put_contents|fopen|fwrite|curl_|proc_open|shell_exec|exec\s*\()\b/i', $contractSource),
    'The ordered-spool producer contract must not invoke host, filesystem, process, or network functions.'
);
require_once $contractPath;
ordered_spool_producer_assert(class_exists('Free_Library_Ordered_Spool_Producer_Contract'), 'The ordered-spool producer contract must load with only ABSPATH defined.');
$contractReflection = new ReflectionClass('Free_Library_Ordered_Spool_Producer_Contract');
ordered_spool_producer_assert($contractReflection->isFinal() && null === $contractReflection->getConstructor(), 'The ordered-spool producer contract must remain final and constructor-free.');
$publicContractMethods = array();
foreach ($contractReflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    $publicContractMethods[] = $method->getName();
    ordered_spool_producer_assert($method->isStatic(), 'Producer contract validators must be pure static methods.');
}
sort($publicContractMethods);
ordered_spool_producer_assert(array('validate_advance_command', 'validate_descriptor', 'validate_release_command', 'validate_result') === $publicContractMethods, 'The producer contract must expose only its four pure validators.');
ordered_spool_producer_assert(1 === $contractReflection->getConstant('SCHEMA_VERSION') && 1 === $contractReflection->getConstant('PRODUCER_CONTRACT_VERSION') && 10 === $contractReflection->getConstant('MAX_STEP_LIMIT'), 'The producer contract must expose its schema and bounded step constants.');

$fingerprint = str_repeat('a', 64);
$producerDescriptor = array('producer_kind' => 'linux_sqlite_find', 'producer_contract_version' => 1);
$spoolDescriptor = array(
    'spool_ref' => 'spool_v1_11111111-1111-4111-8111-111111111111',
    'directory_fingerprint' => $fingerprint,
    'directory_identity_fingerprint' => $fingerprint,
    'producer_kind' => 'linux_sqlite_find',
    'producer_contract_version' => 1,
    'lifecycle_state' => 'building',
    'revision' => 1,
    'entry_quota' => 10,
    'byte_quota' => 100,
    'expected_entry_count' => null,
    'expected_byte_count' => null,
    'manifest_fingerprint' => null,
    'sequence_fingerprint' => null,
    'persisted_entry_count' => 0,
    'persisted_byte_count' => 0,
    'created_by' => 9,
    'updated_by' => 9,
    'created_at' => '2026-08-26 12:00:00',
    'updated_at' => '2026-08-26 12:00:00',
    'ready_at' => null,
    'terminal_at' => null,
);
$progress = array(
    'stage' => 'listing',
    'revision' => 1,
    'state_fingerprint' => $fingerprint,
    'entry_count' => 0,
    'byte_count' => 0,
    'next_ordinal' => 1,
    'spool_revision' => 1,
    'created_at' => '2026-08-26 12:00:00',
    'updated_at' => '2026-08-26 12:00:00',
);
$validResult = array('schema_version' => 1, 'state' => 'progress', 'producer' => $producerDescriptor, 'spool' => $spoolDescriptor, 'progress' => $progress, 'reason_code' => 'accepted');
$initialAdvance = array('schema_version' => 1, 'scan_ref' => 'scan_v1_abcdefgh', 'spool_ref' => null, 'producer_revision' => null, 'producer_fingerprint' => null, 'directory_locator' => null, 'entry_quota' => 10, 'byte_quota' => 100, 'step_limit' => 5, 'actor_id' => 9);
$resumeAdvance = $initialAdvance;
$resumeAdvance['spool_ref'] = $spoolDescriptor['spool_ref'];
$resumeAdvance['producer_revision'] = 2;
$resumeAdvance['producer_fingerprint'] = $fingerprint;
$releaseCommand = array('schema_version' => 1, 'spool_ref' => $spoolDescriptor['spool_ref'], 'producer_revision' => 2, 'producer_fingerprint' => $fingerprint, 'actor_id' => 9);

ordered_spool_producer_assert(Free_Library_Ordered_Spool_Producer_Contract::validate_descriptor($producerDescriptor), 'A valid producer descriptor must be accepted.');
$invalidDescriptor = $producerDescriptor;
$invalidDescriptor['raw_name'] = 'secret.pdf';
ordered_spool_producer_assert(false === Free_Library_Ordered_Spool_Producer_Contract::validate_descriptor($invalidDescriptor), 'Producer descriptors must reject extra/raw fields.');
$invalidDescriptor = $producerDescriptor;
$invalidDescriptor['producer_contract_version'] = '1';
ordered_spool_producer_assert(false === Free_Library_Ordered_Spool_Producer_Contract::validate_descriptor($invalidDescriptor), 'Producer contract versions must be exact integers.');
ordered_spool_producer_assert(Free_Library_Ordered_Spool_Producer_Contract::validate_advance_command($initialAdvance) && Free_Library_Ordered_Spool_Producer_Contract::validate_advance_command($resumeAdvance), 'Initial and complete resume advance tuples must be accepted.');
$partialResume = $initialAdvance;
$partialResume['spool_ref'] = $spoolDescriptor['spool_ref'];
ordered_spool_producer_assert(false === Free_Library_Ordered_Spool_Producer_Contract::validate_advance_command($partialResume), 'Advance must reject a partially populated resume tuple.');
$invalidAdvance = $initialAdvance;
$invalidAdvance['unexpected'] = true;
ordered_spool_producer_assert(false === Free_Library_Ordered_Spool_Producer_Contract::validate_advance_command($invalidAdvance), 'Advance must reject unknown fields.');
$invalidAdvance = $initialAdvance;
$invalidAdvance['directory_locator'] = '../outside';
ordered_spool_producer_assert(false === Free_Library_Ordered_Spool_Producer_Contract::validate_advance_command($invalidAdvance), 'Advance must reject traversal locators.');
$invalidAdvance['directory_locator'] = '/absolute';
ordered_spool_producer_assert(false === Free_Library_Ordered_Spool_Producer_Contract::validate_advance_command($invalidAdvance), 'Advance must reject absolute locators.');
$invalidAdvance['directory_locator'] = 'safe//empty';
ordered_spool_producer_assert(false === Free_Library_Ordered_Spool_Producer_Contract::validate_advance_command($invalidAdvance), 'Advance must reject empty locator components.');
$invalidAdvance['directory_locator'] = "bad\x01name";
ordered_spool_producer_assert(false === Free_Library_Ordered_Spool_Producer_Contract::validate_advance_command($invalidAdvance), 'Advance must reject control bytes in locators.');
$invalidAdvance['directory_locator'] = str_repeat('x', 256);
ordered_spool_producer_assert(false === Free_Library_Ordered_Spool_Producer_Contract::validate_advance_command($invalidAdvance), 'Advance must reject overlong locator components.');
$invalidAdvance = $initialAdvance;
$invalidAdvance['step_limit'] = 11;
ordered_spool_producer_assert(false === Free_Library_Ordered_Spool_Producer_Contract::validate_advance_command($invalidAdvance), 'Advance must enforce the 1-10 step bound.');
$invalidAdvance['entry_quota'] = Free_Library_Ordered_Spool_Producer_Contract::MAX_COUNT + 1;
ordered_spool_producer_assert(false === Free_Library_Ordered_Spool_Producer_Contract::validate_advance_command($invalidAdvance), 'Advance must reject out-of-range quotas.');
ordered_spool_producer_assert(Free_Library_Ordered_Spool_Producer_Contract::validate_release_command($releaseCommand), 'A valid release command must be accepted.');
$invalidRelease = $releaseCommand;
$invalidRelease['producer_fingerprint'] = null;
ordered_spool_producer_assert(false === Free_Library_Ordered_Spool_Producer_Contract::validate_release_command($invalidRelease), 'Release must require its complete producer tuple.');
$invalidRelease['producer_fingerprint'] = $fingerprint;
$invalidRelease['path'] = '/tmp/private.sqlite';
ordered_spool_producer_assert(false === Free_Library_Ordered_Spool_Producer_Contract::validate_release_command($invalidRelease), 'Release must reject unknown/path fields.');

ordered_spool_producer_assert(21 === count($spoolDescriptor) && Free_Library_Ordered_Spool_Producer_Contract::validate_result($validResult), 'A valid result must preserve the exact 21-key spool descriptor and result envelope.');
$invalidResult = $validResult;
$invalidResult['raw_name'] = 'secret.pdf';
ordered_spool_producer_assert(false === Free_Library_Ordered_Spool_Producer_Contract::validate_result($invalidResult), 'Results must reject top-level raw-name fields.');
$invalidResult = $validResult;
$invalidResult['progress']['path'] = '/tmp/private.sqlite';
ordered_spool_producer_assert(false === Free_Library_Ordered_Spool_Producer_Contract::validate_result($invalidResult), 'Progress must reject path fields.');
$invalidResult = $validResult;
$invalidResult['progress']['entry_count'] = '0';
ordered_spool_producer_assert(false === Free_Library_Ordered_Spool_Producer_Contract::validate_result($invalidResult), 'Progress must reject string counts.');
$invalidResult = $validResult;
$invalidResult['spool']['persisted_entry_count'] = -1;
ordered_spool_producer_assert(false === Free_Library_Ordered_Spool_Producer_Contract::validate_result($invalidResult), 'Spool descriptors must reject malformed counts.');
$invalidResult = $validResult;
$invalidResult['state'] = 'ready';
$invalidResult['reason_code'] = 'conflict';
ordered_spool_producer_assert(false === Free_Library_Ordered_Spool_Producer_Contract::validate_result($invalidResult), 'Ready results must require the accepted reason.');
$invalidResult = $validResult;
$invalidResult['state'] = 'conflict';
$invalidResult['reason_code'] = 'timeout';
ordered_spool_producer_assert(false === Free_Library_Ordered_Spool_Producer_Contract::validate_result($invalidResult), 'Conflict results must require the conflict reason.');
$invalidResult = $validResult;
$invalidResult['state'] = 'failed';
$invalidResult['reason_code'] = 'accepted';
ordered_spool_producer_assert(false === Free_Library_Ordered_Spool_Producer_Contract::validate_result($invalidResult), 'Failed results must not claim acceptance.');
$invalidResult = $validResult;
$invalidResult['reason_code'] = 'made_up';
ordered_spool_producer_assert(false === Free_Library_Ordered_Spool_Producer_Contract::validate_result($invalidResult), 'Results must reject unknown reason codes.');
$invalidResult = $validResult;
$invalidResult['progress']['stage'] = 'raw_names';
ordered_spool_producer_assert(false === Free_Library_Ordered_Spool_Producer_Contract::validate_result($invalidResult), 'Progress must reject unknown/private stages.');
$invalidResult = $validResult;
$invalidResult['spool']['entry_name'] = 'secret.pdf';
ordered_spool_producer_assert(false === Free_Library_Ordered_Spool_Producer_Contract::validate_result($invalidResult), 'Spool descriptors must reject raw entry names.');
$failureResult = array('schema_version' => 1, 'state' => 'unavailable', 'producer' => null, 'spool' => null, 'progress' => null, 'reason_code' => 'unsupported_environment');
ordered_spool_producer_assert(Free_Library_Ordered_Spool_Producer_Contract::validate_result($failureResult), 'Unavailable results must accept finite non-accepted reasons.');

$reflection = new ReflectionClass('Free_Library_Ordered_Spool_Producer');
ordered_spool_producer_assert($reflection->isInterface(), 'The ordered-spool producer boundary must remain an interface.');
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

ordered_spool_producer_assert(
    array(
        array('name' => 'descriptor', 'parameters' => array(), 'return' => 'array'),
        array('name' => 'readiness', 'parameters' => array(), 'return' => 'array'),
        array('name' => 'advance', 'parameters' => array(array('name' => 'command', 'type' => 'array')), 'return' => 'array'),
        array('name' => 'release', 'parameters' => array(array('name' => 'command', 'type' => 'array')), 'return' => 'array'),
    ) === $actual,
    'The ordered-spool producer method shape must remain exactly four array-returning methods.'
);

$bootstrap = file_get_contents(dirname(__DIR__) . '/free-library/free-library.php');
ordered_spool_producer_assert(false !== $bootstrap, 'The plugin bootstrap must be readable.');
$bootstrapRequire = "require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/interface-free-library-ordered-spool-producer.php';";
ordered_spool_producer_assert(1 === substr_count($bootstrap, $bootstrapRequire), 'The plugin bootstrap must require the producer interface exactly once.');
ordered_spool_producer_assert(1 === substr_count($bootstrap, "require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-ordered-spool-producer-contract.php';"), 'The plugin bootstrap must require the producer contract exactly once.');
ordered_spool_producer_assert(0 === preg_match('/\bnew\s+Free_Library_Ordered_Spool_Producer\b/', $bootstrap), 'The plugin bootstrap must not instantiate the producer interface.');
ordered_spool_producer_assert(0 === preg_match('/\bnew\s+Free_Library_Ordered_Spool_Producer_Contract\b/', $bootstrap), 'The plugin bootstrap must not instantiate the producer contract.');

fwrite(STDOUT, "Ordered spool producer interface contract tests passed.\n");
