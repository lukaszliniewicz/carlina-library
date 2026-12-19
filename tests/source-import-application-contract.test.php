<?php
/**
 * Focused pure-contract coverage for one reviewed-import application intent.
 */
define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

function source_import_application_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function source_import_application_same( $expected, $actual, string $message ): void {
	source_import_application_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

function source_import_application_source(): string {
	$path   = dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-import-application-contract.php';
	$source = file_get_contents( $path );
	source_import_application_assert( false !== $source, 'application contract source must be readable' );
	return $source;
}

define( 'SOURCE_IMPORT_APPLICATION_TEST_SOURCE', source_import_application_source() );
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-import-application-contract.php';

$class = 'Free_Library_Source_Import_Application_Contract';
source_import_application_assert( class_exists( $class ), 'application contract loads with only ABSPATH defined' );
$reflection = new ReflectionClass( $class );
source_import_application_assert( $reflection->isFinal(), 'application contract is final' );
source_import_application_same( null, $reflection->getConstructor(), 'application contract has no constructor' );

$schema = $class::schema();
source_import_application_same(
	array( 'schema_version', 'source_schema_version', 'review_schema_version', 'intent', 'strategies', 'authority', 'forbidden_fields', 'fingerprint', 'runtime', 'writes' ),
	array_keys( $schema ),
	'application schema key order is stable'
);
source_import_application_same( 1, $schema['schema_version'], 'application schema version is one' );
source_import_application_same( 7, $schema['source_schema_version'], 'application contract binds the reviewed-import v7 source foundation' );
source_import_application_same( 1, $schema['review_schema_version'], 'application binds review schema one' );
source_import_application_same(
	array( 'schema_version', 'review_ref', 'review_revision', 'entry_fingerprint', 'target_item_id', 'target_item_version_id', 'strategy', 'blob_store_alias', 'actor' ),
	$schema['intent']['exact_keys'],
	'application intent exact keys are declared'
);
source_import_application_same( 1, $schema['intent']['review_revision'], 'application binds immutable review revision one' );
source_import_application_same( 'existing_item_and_version_only', $schema['intent']['target'], 'application cannot create a target' );
source_import_application_same( 'forbidden', $schema['intent']['unknown_fields'], 'unknown fields are forbidden' );
source_import_application_assert( true === $schema['strategies']['copy_to_managed_blob']['currently_executable'], 'managed copy remains currently executable' );
source_import_application_assert( true === $schema['strategies']['bind_source_object']['currently_executable'], 'direct source binding is executable only through the internal c6c composition' );
source_import_application_same( 'internally_executable', $schema['strategies']['bind_source_object']['posture'], 'direct source binding has an internal-only execution posture' );
source_import_application_same( false, $schema['strategies']['bind_source_object']['runtime_registration'], 'direct source binding does not register a runtime handler' );
source_import_application_same( false, $schema['strategies']['bind_source_object']['delivery_authority'], 'direct source binding strategy does not itself authorize delivery' );
source_import_application_same( 'required', $schema['strategies']['copy_to_managed_blob']['blob_store_alias'], 'managed copy requires a store alias' );
source_import_application_same( 'null', $schema['strategies']['bind_source_object']['blob_store_alias'], 'direct binding forbids a store alias' );
source_import_application_assert( true === $schema['authority']['intent_only'] && false === $schema['authority']['permission'] && false === $schema['authority']['policy_authority'] && false === $schema['authority']['automatic_item_creation'], 'application intent grants no authority or item creation' );
source_import_application_same( Free_Library_Source_Import_Application_Contract::APPLICATION_INTENT_DOMAIN, $schema['fingerprint']['domain'], 'application fingerprint domain is fixed' );
source_import_application_same( 'sha256_canonical_json', $schema['fingerprint']['algorithm'], 'application fingerprint uses canonical SHA-256' );
source_import_application_same( 'forbidden', $schema['fingerprint']['caller_output'], 'caller fingerprint output is forbidden' );
source_import_application_assert( false === $schema['runtime']['io'] && false === $schema['runtime']['application_execution'] && 'none' === $schema['runtime']['policy_authority'], 'application contract is inert' );
foreach ( $schema['writes'] as $surface => $allowed ) {
	source_import_application_same( false, $allowed, "application contract cannot write {$surface}" );
}

$review_ref = Free_Library_Source_Import_Review_Journal_Contract::review_ref_from_uuid( 'abcdefab-cdef-4abc-8def-abcdefabcdef' );
source_import_application_assert( is_string( $review_ref ), 'fixture review reference is valid' );
$copy = array(
	'schema_version'         => 1,
	'review_ref'             => $review_ref,
	'review_revision'        => 1,
	'entry_fingerprint'      => str_repeat( '1', 64 ),
	'target_item_id'         => 11,
	'target_item_version_id' => 21,
	'strategy'               => 'copy_to_managed_blob',
	'blob_store_alias'       => 'primary_library',
	'actor'                  => 31,
);
source_import_application_same( $copy, $class::validate_intent( $copy ), 'exact managed-copy intent is accepted unchanged' );
$copy_fingerprint = $class::intent_fingerprint( $copy );
source_import_application_assert( is_string( $copy_fingerprint ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $copy_fingerprint ), 'valid managed-copy intent has a lowercase SHA-256 fingerprint' );
source_import_application_same( '252ac9067d901f72e5f656c183084e88b4e5a8e45c71e926c58509da3040d4eb', $copy_fingerprint, 'managed-copy v1 fingerprint bytes remain stable' );
$copy_material = array( 'domain' => $class::APPLICATION_INTENT_DOMAIN ) + $copy;
$copy_encoded  = Free_Library_Source_Canonical_JSON::encode( $copy_material );
source_import_application_same( 'accepted', $copy_encoded['state'], 'independent canonical application material is accepted' );
source_import_application_same( $copy_encoded['fingerprint'], $copy_fingerprint, 'application fingerprint equals independent canonical recomputation' );
source_import_application_same( $copy_fingerprint, $class::intent_fingerprint( $copy ), 'application fingerprint is deterministic' );

$binding = $copy;
$binding['strategy']         = 'bind_source_object';
$binding['blob_store_alias'] = null;
source_import_application_same( $binding, $class::validate_intent( $binding ), 'exact direct-binding intent remains a valid declaration' );
$binding_fingerprint = $class::intent_fingerprint( $binding );
source_import_application_assert( is_string( $binding_fingerprint ) && $binding_fingerprint !== $copy_fingerprint, 'strategy and alias posture affect application identity' );
source_import_application_same( 'ce8c12dc5c285421cd37366658be800281ddbac984bfe1b1785489da409cc187', $binding_fingerprint, 'direct-binding v1 fingerprint bytes remain stable' );

$field_changes = array(
	'review_ref'             => Free_Library_Source_Import_Review_Journal_Contract::review_ref_from_uuid( 'bcdefabc-defa-4bcd-8efa-bcdefabcdefa' ),
	'entry_fingerprint'      => str_repeat( '2', 64 ),
	'target_item_id'         => 12,
	'target_item_version_id' => 22,
	'blob_store_alias'       => 'secondary_library',
	'actor'                  => 32,
);
foreach ( $field_changes as $field => $value ) {
	$changed           = $copy;
	$changed[ $field ] = $value;
	$changed_hash      = $class::intent_fingerprint( $changed );
	source_import_application_assert( is_string( $changed_hash ) && $changed_hash !== $copy_fingerprint, "application field {$field} affects fingerprint identity" );
}

$maximum = $copy;
$maximum['target_item_id']         = 9007199254740991;
$maximum['target_item_version_id'] = 9007199254740991;
$maximum['actor']                  = 9007199254740991;
source_import_application_same( $maximum, $class::validate_intent( $maximum ), 'maximum exact JSON-safe positive identifiers are accepted' );
foreach ( array( 'target_item_id', 'target_item_version_id', 'actor' ) as $field ) {
	foreach ( array( 0, -1, '1', 1.0, true, 9007199254740992 ) as $invalid_integer ) {
		$invalid           = $copy;
		$invalid[ $field ] = $invalid_integer;
		source_import_application_same( null, $class::validate_intent( $invalid ), "{$field} requires an exact bounded positive integer" );
		source_import_application_same( null, $class::intent_fingerprint( $invalid ), "invalid {$field} has no fingerprint" );
	}
}

$alias_64 = 'a' . str_repeat( '_', 63 );
$valid_alias = $copy;
$valid_alias['blob_store_alias'] = $alias_64;
source_import_application_same( $valid_alias, $class::validate_intent( $valid_alias ), '64-byte lowercase store alias is accepted' );
foreach ( array( null, '', '1store', 'Primary', 'primary-store', 'primary/store', 'primary.store', 'a' . str_repeat( '_', 64 ) ) as $invalid_alias ) {
	$invalid                     = $copy;
	$invalid['blob_store_alias'] = $invalid_alias;
	source_import_application_same( null, $class::validate_intent( $invalid ), 'managed copy rejects malformed or absent store aliases' );
}
$invalid = $binding;
$invalid['blob_store_alias'] = 'primary_library';
source_import_application_same( null, $class::validate_intent( $invalid ), 'direct binding rejects a store alias' );
$invalid = $copy;
$invalid['blob_store_alias'] = null;
source_import_application_same( null, $class::validate_intent( $invalid ), 'managed copy rejects a null store alias' );

foreach ( array(
	array( 'review_revision', 2 ),
	array( 'review_revision', '1' ),
	array( 'schema_version', 2 ),
	array( 'schema_version', '1' ),
	array( 'review_ref', strtoupper( $review_ref ) ),
	array( 'entry_fingerprint', str_repeat( 'A', 64 ) ),
	array( 'strategy', 'create_item' ),
	array( 'strategy', '' ),
) as $change ) {
	$invalid                 = $copy;
	$invalid[ $change[0] ]   = $change[1];
	source_import_application_same( null, $class::validate_intent( $invalid ), "invalid {$change[0]} is rejected" );
}

$reordered = array( 'review_ref' => $copy['review_ref'] );
foreach ( $copy as $field => $value ) {
	if ( 'review_ref' !== $field ) {
		$reordered[ $field ] = $value;
	}
}
source_import_application_same( null, $class::validate_intent( $reordered ), 'reordered application fields are rejected' );

foreach ( array_merge( $schema['forbidden_fields'], array( 'fingerprint', 'intent_fingerprint', 'unknown' ) ) as $forbidden_field ) {
	$invalid                     = $copy;
	$invalid[ $forbidden_field ] = 'injected';
	source_import_application_same( null, $class::validate_intent( $invalid ), "caller cannot inject {$forbidden_field}" );
}

$source = SOURCE_IMPORT_APPLICATION_TEST_SOURCE;
foreach ( array( 'add_action(', 'add_filter(', 'register_rest_route(', 'wp_remote_', 'wp_schedule_', 'file_get_contents(', 'file_put_contents(', 'fopen(', 'scandir(', 'curl_exec(', 'proc_open(', 'shell_exec(', 'random_bytes(', 'mysqli', 'new PDO', 'new ', '$wpdb', 'INSERT INTO', 'UPDATE ', 'DELETE FROM', 'wp_insert_post', 'wp_update_post', 'wp_delete_post' ) as $forbidden ) {
	source_import_application_assert( false === stripos( $source, $forbidden ), "application contract must not contain {$forbidden}" );
}
source_import_application_assert( false !== strpos( $source, "require_once __DIR__ . '/class-free-library-source-canonical-json.php'" ), 'application contract may require canonical JSON' );
source_import_application_assert( false !== strpos( $source, "require_once __DIR__ . '/class-free-library-source-import-review-journal-contract.php'" ), 'application contract reuses the opaque review reference boundary' );

fwrite( STDOUT, "Source import application contract tests passed.\n" );
