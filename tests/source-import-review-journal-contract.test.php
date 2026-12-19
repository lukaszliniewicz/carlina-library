<?php
/**
 * Focused pure-contract coverage for the protected reviewed-import journal.
 */
define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

function source_import_review_journal_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function source_import_review_journal_same( $expected, $actual, string $message ): void {
	source_import_review_journal_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

function source_import_review_journal_source(): string {
	$path = dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-import-review-journal-contract.php';
	$source = file_get_contents( $path );
	source_import_review_journal_assert( false !== $source, 'journal contract source must be readable' );
	return $source;
}

define( 'SOURCE_IMPORT_REVIEW_JOURNAL_TEST_SOURCE', source_import_review_journal_source() );
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-import-review-journal-contract.php';

$class = 'Free_Library_Source_Import_Review_Journal_Contract';
source_import_review_journal_assert( class_exists( $class ), 'journal contract must load with only ABSPATH defined' );
$reflection = new ReflectionClass( $class );
source_import_review_journal_assert( $reflection->isFinal(), 'journal contract must be final' );
source_import_review_journal_same( null, $reflection->getConstructor(), 'journal contract must not declare a constructor' );

$schema = $class::schema();
source_import_review_journal_same(
	array( 'schema_version', 'source_schema_version', 'review_reference', 'lifecycle', 'dynamic_statuses', 'result', 'limits', 'fingerprints', 'redaction', 'forbidden_authority', 'forbidden_output', 'runtime' ),
	array_keys( $schema ),
	'journal schema key order must remain stable'
);
source_import_review_journal_same( 1, $schema['schema_version'], 'journal schema version is one' );
source_import_review_journal_same( 7, $schema['source_schema_version'], 'journal targets source schema seven' );
source_import_review_journal_same( 'import_review_v1_', $schema['review_reference']['prefix'], 'review reference prefix is versioned' );
source_import_review_journal_same( 'lowercase_rfc4122_v4', $schema['review_reference']['uuid'], 'review reference UUID is lowercase RFC-4122 v4' );
source_import_review_journal_same( array( 'reviewed' ), $schema['lifecycle']['states'], 'journal has one immutable lifecycle state' );
source_import_review_journal_same( 1, $schema['lifecycle']['revision'], 'journal revision is one' );
source_import_review_journal_same( array( 'current', 'incomplete', 'stale', 'duplicate_review_required', 'unsupported_analysis' ), $schema['dynamic_statuses'], 'dynamic review status vocabulary is exact' );
source_import_review_journal_same( array( 'schema_version', 'state', 'review_status', 'review', 'reason_code' ), $schema['result']['exact_keys'], 'journal result envelope is exact' );
source_import_review_journal_same( array( 'incomplete', 'unsupported_analysis' ), $schema['result']['no_persist_outcomes'], 'non-persisting review outcomes remain distinguishable' );
source_import_review_journal_same( null, $schema['result']['no_persist_review'], 'non-persisting outcomes carry no fabricated review descriptor' );
source_import_review_journal_same( 100, $schema['limits']['entries_maximum'], 'journal entry limit is one hundred' );
source_import_review_journal_same( 'sha256_canonical_json', $schema['fingerprints']['algorithm'], 'journal fingerprints use canonical SHA-256' );
source_import_review_journal_same( Free_Library_Source_Import_Review_Journal_Contract::ENTRY_SNAPSHOT_DOMAIN, $schema['fingerprints']['entry_domain'], 'entry snapshot domain is declared' );
source_import_review_journal_same( Free_Library_Source_Import_Review_Journal_Contract::REVIEW_SNAPSHOT_DOMAIN, $schema['fingerprints']['review_domain'], 'review snapshot domain is declared' );
source_import_review_journal_same( 'forbidden', $schema['fingerprints']['caller_output'], 'fingerprint output is internal-only' );
source_import_review_journal_same( 'redacted', $schema['redaction']['output'], 'journal output is redacted' );
foreach ( array( 'path', 'locator', 'display_name', 'content_digest', 'duplicate_counterpart', 'snapshot_fingerprint', 'entry_snapshot_fingerprint', 'source_uuid', 'analysis_uuid', 'analysis_id' ) as $field ) {
	source_import_review_journal_assert( in_array( $field, $schema['redaction']['forbidden_fields'], true ), "{$field} must be redacted" );
}
foreach ( array( 'policy_decision', 'import_permission', 'catalogue_target', 'item', 'version', 'binding', 'blob', 'job', 'source_bytes', 'filesystem', 'network', 'provider' ) as $authority ) {
	source_import_review_journal_assert( in_array( $authority, $schema['forbidden_authority'], true ), "{$authority} must not be journal authority" );
}
foreach ( array( 'paths', 'locators', 'labels', 'content_digests', 'candidate_counterparts', 'database_ids', 'analysis_identity', 'source_identity' ) as $output ) {
	source_import_review_journal_assert( in_array( $output, $schema['forbidden_output'], true ), "{$output} must not be journal output" );
}
source_import_review_journal_assert( false === $schema['runtime']['io'] && 'none' === $schema['runtime']['policy_authority'] && false === $schema['runtime']['import_execution'], 'journal contract must advertise a pure inert runtime posture' );

$uuid = 'abcdefab-cdef-4abc-8def-abcdefabcdef';
$review_ref = Free_Library_Source_Import_Review_Journal_Contract::review_ref_from_uuid( $uuid );
source_import_review_journal_same( 'import_review_v1_' . $uuid, $review_ref, 'valid UUID maps to exact review reference' );
source_import_review_journal_same( $uuid, Free_Library_Source_Import_Review_Journal_Contract::uuid_from_review_ref( $review_ref ), 'review reference extracts exact UUID' );
source_import_review_journal_assert( Free_Library_Source_Import_Review_Journal_Contract::valid_review_ref( $review_ref ), 'generated reference is valid' );
source_import_review_journal_assert( Free_Library_Source_Import_Review_Journal_Contract::valid_uuid( $uuid ), 'lowercase v4 UUID is valid' );
foreach ( array(
	'11111111-1111-4111-8111-11111111111A',
	'11111111-1111-5111-8111-111111111111',
	'11111111-1111-4111-7111-111111111111',
	'11111111-1111-4111-c111-111111111111',
	'11111111111141118111111111111111',
	'not-a-uuid',
	17,
) as $invalid_uuid ) {
	source_import_review_journal_same( null, Free_Library_Source_Import_Review_Journal_Contract::review_ref_from_uuid( $invalid_uuid ), 'invalid UUID cannot produce a review reference' );
	source_import_review_journal_assert( ! Free_Library_Source_Import_Review_Journal_Contract::valid_uuid( $invalid_uuid ), 'invalid UUID is rejected exactly' );
}
foreach ( array( $review_ref . 'x', strtoupper( $review_ref ), 'import_review_v2_' . $uuid, 'import_review_v1_' . strtoupper( $uuid ), 'import_review_v1_' . substr( $uuid, 0, -1 ), '', null, 1 ) as $invalid_ref ) {
	source_import_review_journal_same( null, Free_Library_Source_Import_Review_Journal_Contract::uuid_from_review_ref( $invalid_ref ), 'invalid review reference cannot be extracted or normalized' );
	source_import_review_journal_assert( ! Free_Library_Source_Import_Review_Journal_Contract::valid_review_ref( $invalid_ref ), 'invalid review reference is rejected' );
}

$inspect = array( 'schema_version' => 1, 'review_ref' => $review_ref );
source_import_review_journal_same( $inspect, Free_Library_Source_Import_Review_Journal_Contract::validate_inspect_request( $inspect ), 'exact inspect request is accepted unchanged' );
foreach ( array(
	array( 'review_ref' => $review_ref, 'schema_version' => 1 ),
	array( 'schema_version' => 2, 'review_ref' => $review_ref ),
	array( 'schema_version' => '1', 'review_ref' => $review_ref ),
	array( 'schema_version' => 1, 'review_ref' => strtoupper( $review_ref ) ),
	array( 'schema_version' => 1, 'review_ref' => $review_ref, 'extra' => true ),
	array( 'schema_version' => 1 ),
) as $invalid_request ) {
	source_import_review_journal_same( null, Free_Library_Source_Import_Review_Journal_Contract::validate_inspect_request( $invalid_request ), 'inspect request must have exact versioned shape' );
}

$entry = array(
	'domain'                              => Free_Library_Source_Import_Review_Journal_Contract::ENTRY_SNAPSHOT_DOMAIN,
	'ordinal'                             => 1,
	'scan_ref'                            => 'scan_v1_review_01',
	'source_uuid'                         => 'bcdefabc-defa-4bcd-8efa-bcdefabcdefa',
	'source_configuration_generation'     => 1,
	'scan_entry_id'                      => 11,
	'entry_fingerprint'                  => str_repeat( '1', 64 ),
	'source_object_id'                   => 21,
	'source_object_uuid'                 => 'cdefabcd-efab-4cde-8fab-cdefabcdefab',
	'source_object_observation_revision' => 2,
	'entry_evidence_fingerprint'         => str_repeat( '2', 64 ),
	'analysis_id'                        => 31,
	'analysis_uuid'                      => 'defabcde-fabc-4def-8abc-defabcdefabc',
	'analysis_evidence_fingerprint'      => str_repeat( '3', 64 ),
	'analysis_contract_version'           => 1,
	'analysis_policy_fingerprint'        => str_repeat( '4', 64 ),
	'disposition'                        => 'eligible_for_import',
	'import_strategy'                    => 'bind_source_object',
);
$entry_fingerprint = Free_Library_Source_Import_Review_Journal_Contract::entry_snapshot_fingerprint( $entry );
source_import_review_journal_assert( is_string( $entry_fingerprint ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $entry_fingerprint ), 'valid entry snapshot has lowercase SHA-256 fingerprint' );
$entry_encoded = Free_Library_Source_Canonical_JSON::encode( $entry );
source_import_review_journal_same( $entry_encoded['fingerprint'], $entry_fingerprint, 'entry fingerprint equals independent canonical recomputation' );
source_import_review_journal_same( $entry_fingerprint, Free_Library_Source_Import_Review_Journal_Contract::entry_snapshot_fingerprint( $entry ), 'entry fingerprint is deterministic' );

$entry_two = $entry;
$entry_two['ordinal'] = 2;
$entry_two['scan_entry_id'] = 12;
$entry_two['entry_fingerprint'] = str_repeat( '5', 64 );
$entry_two['source_object_id'] = 22;
$entry_two['source_object_uuid'] = 'efabcdef-abcd-4efa-8bcd-efabcdefabcd';
$entry_two['analysis_id'] = 32;
$entry_two['analysis_uuid'] = 'fabcedef-abcd-4fab-8cde-fabcedefabcd';
$entry_two['entry_evidence_fingerprint'] = str_repeat( '6', 64 );
$entry_two['analysis_evidence_fingerprint'] = str_repeat( '7', 64 );
$entry_two_fingerprint = Free_Library_Source_Import_Review_Journal_Contract::entry_snapshot_fingerprint( $entry_two );
source_import_review_journal_assert( is_string( $entry_two_fingerprint ) && $entry_two_fingerprint !== $entry_fingerprint, 'distinct entry snapshot has distinct fingerprint' );

$snapshot = array(
	'domain'                          => Free_Library_Source_Import_Review_Journal_Contract::REVIEW_SNAPSHOT_DOMAIN,
	'intent_fingerprint'               => str_repeat( '8', 64 ),
	'scan_id'                         => 41,
	'scan_ref'                        => 'scan_v1_review_01',
	'scan_fingerprint'                => str_repeat( '9', 64 ),
	'source_id'                       => 51,
	'source_uuid'                     => $entry['source_uuid'],
	'source_configuration_generation' => 1,
	'analysis_contract_version'        => 1,
	'analysis_policy_fingerprint'     => $entry['analysis_policy_fingerprint'],
	'entry_snapshot_fingerprints'      => array( $entry_fingerprint, $entry_two_fingerprint ),
);
$snapshot_fingerprint = Free_Library_Source_Import_Review_Journal_Contract::snapshot_fingerprint( $snapshot );
source_import_review_journal_assert( is_string( $snapshot_fingerprint ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $snapshot_fingerprint ), 'valid review snapshot has lowercase SHA-256 fingerprint' );
$snapshot_encoded = Free_Library_Source_Canonical_JSON::encode( $snapshot );
source_import_review_journal_same( $snapshot_encoded['fingerprint'], $snapshot_fingerprint, 'review fingerprint equals independent canonical recomputation' );
source_import_review_journal_same( $snapshot_fingerprint, Free_Library_Source_Import_Review_Journal_Contract::snapshot_fingerprint( $snapshot ), 'review fingerprint is deterministic' );

$entry_changes = array(
	'ordinal'                             => 2,
	'scan_ref'                            => 'scan_v1_review_02',
	'source_uuid'                         => 'abcdefab-cdef-4abc-8def-abcdefabcdef',
	'source_configuration_generation'     => 2,
	'scan_entry_id'                      => 12,
	'entry_fingerprint'                  => str_repeat( 'a', 64 ),
	'source_object_id'                   => 22,
	'source_object_uuid'                 => 'bcdefabc-defa-4bcd-8efa-bcdefabcdefa',
	'source_object_observation_revision' => 3,
	'entry_evidence_fingerprint'         => str_repeat( 'b', 64 ),
	'analysis_id'                        => 32,
	'analysis_uuid'                      => 'cdefabcd-efab-4cde-8fab-cdefabcdefab',
	'analysis_evidence_fingerprint'      => str_repeat( 'c', 64 ),
	'analysis_policy_fingerprint'        => str_repeat( 'd', 64 ),
	'disposition'                        => 'defer',
	'import_strategy'                    => 'copy_to_managed_blob',
);
foreach ( $entry_changes as $field => $value ) {
	$changed = $entry;
	$changed[ $field ] = $value;
	if ( 'disposition' === $field ) {
		$changed['import_strategy'] = null;
	}
	$changed_fingerprint = Free_Library_Source_Import_Review_Journal_Contract::entry_snapshot_fingerprint( $changed );
	source_import_review_journal_assert( null !== $changed_fingerprint && $changed_fingerprint !== $entry_fingerprint, "entry field {$field} must affect the fingerprint" );
}

$snapshot_changes = array(
	'intent_fingerprint'               => str_repeat( 'a', 64 ),
	'scan_id'                          => 42,
	'scan_ref'                         => 'scan_v1_review_02',
	'scan_fingerprint'                 => str_repeat( 'b', 64 ),
	'source_id'                        => 52,
	'source_uuid'                      => 'abcdefab-cdef-4abc-8def-abcdefabcdef',
	'source_configuration_generation'  => 2,
	'analysis_policy_fingerprint'      => str_repeat( 'c', 64 ),
	'entry_snapshot_fingerprints'       => array( $entry_two_fingerprint, $entry_fingerprint ),
);
foreach ( $snapshot_changes as $field => $value ) {
	$changed = $snapshot;
	$changed[ $field ] = $value;
	$changed_fingerprint = Free_Library_Source_Import_Review_Journal_Contract::snapshot_fingerprint( $changed );
	source_import_review_journal_assert( null !== $changed_fingerprint && $changed_fingerprint !== $snapshot_fingerprint, "review field {$field} must affect the fingerprint" );
}

foreach ( array( 'domain', 'unknown', 'entry_snapshot_fingerprint' ) as $extra ) {
	$invalid = $entry;
	$invalid[ $extra ] = 'injected';
	source_import_review_journal_same( null, Free_Library_Source_Import_Review_Journal_Contract::entry_snapshot_fingerprint( $invalid ), 'entry output/unknown fields are rejected' );
}
$invalid = $entry;
$invalid['ordinal'] = 0;
source_import_review_journal_same( null, Free_Library_Source_Import_Review_Journal_Contract::entry_snapshot_fingerprint( $invalid ), 'entry ordinal zero is rejected' );
$invalid = $entry;
$invalid['ordinal'] = 101;
source_import_review_journal_same( null, Free_Library_Source_Import_Review_Journal_Contract::entry_snapshot_fingerprint( $invalid ), 'entry ordinal above the limit is rejected' );
foreach ( array( '1', 1.0, true, -1, 0 ) as $invalid_int ) {
	foreach ( array( 'source_configuration_generation', 'scan_entry_id', 'source_object_id', 'source_object_observation_revision', 'analysis_id' ) as $field ) {
		$invalid = $entry;
		$invalid[ $field ] = $invalid_int;
		source_import_review_journal_same( null, Free_Library_Source_Import_Review_Journal_Contract::entry_snapshot_fingerprint( $invalid ), "entry {$field} must be a positive integer" );
	}
}
foreach ( array( 'source_uuid', 'source_object_uuid', 'analysis_uuid' ) as $field ) {
	$invalid = $entry;
	$invalid[ $field ] = strtoupper( $entry[ $field ] );
	source_import_review_journal_same( null, Free_Library_Source_Import_Review_Journal_Contract::entry_snapshot_fingerprint( $invalid ), "entry {$field} must remain lowercase" );
}
foreach ( array( 'defer', 'unsupported', 'eligible_for_import' ) as $disposition ) {
	$invalid = $entry;
	$invalid['disposition'] = $disposition;
	$invalid['import_strategy'] = 'bind_source_object';
	if ( 'eligible_for_import' === $disposition ) {
		continue;
	}
	source_import_review_journal_same( null, Free_Library_Source_Import_Review_Journal_Contract::entry_snapshot_fingerprint( $invalid ), 'deferred/unknown disposition cannot carry a strategy' );
}
$invalid = $entry;
$invalid['disposition'] = 'defer';
$invalid['import_strategy'] = null;
source_import_review_journal_assert( null !== Free_Library_Source_Import_Review_Journal_Contract::entry_snapshot_fingerprint( $invalid ), 'defer disposition with null strategy is accepted' );
$invalid = $entry;
$invalid['import_strategy'] = 'create_item';
source_import_review_journal_same( null, Free_Library_Source_Import_Review_Journal_Contract::entry_snapshot_fingerprint( $invalid ), 'unknown import strategy is rejected' );
$invalid = $entry;
$reordered = array( 'ordinal' => $invalid['ordinal'] );
foreach ( array_keys( $entry ) as $field ) {
	if ( 'ordinal' !== $field ) {
		$reordered[ $field ] = $entry[ $field ];
	}
}
source_import_review_journal_same( null, Free_Library_Source_Import_Review_Journal_Contract::entry_snapshot_fingerprint( $reordered ), 'reordered entry fields are rejected' );

$invalid = $snapshot;
$invalid['entry_snapshot_fingerprints'] = array();
source_import_review_journal_same( null, Free_Library_Source_Import_Review_Journal_Contract::snapshot_fingerprint( $invalid ), 'empty snapshot entry list is rejected' );
$invalid['entry_snapshot_fingerprints'] = array( 'first' => $entry_fingerprint );
source_import_review_journal_same( null, Free_Library_Source_Import_Review_Journal_Contract::snapshot_fingerprint( $invalid ), 'associative snapshot entry list is rejected' );
$invalid['entry_snapshot_fingerprints'] = array( $entry_fingerprint, $entry_fingerprint );
source_import_review_journal_same( null, Free_Library_Source_Import_Review_Journal_Contract::snapshot_fingerprint( $invalid ), 'duplicate snapshot entry fingerprints are rejected' );
$invalid['entry_snapshot_fingerprints'] = array( $entry_fingerprint );
for ( $index = 1; $index < 100; $index++ ) {
	$invalid['entry_snapshot_fingerprints'][] = str_pad( dechex( $index ), 64, '0', STR_PAD_LEFT );
}
source_import_review_journal_assert( null !== Free_Library_Source_Import_Review_Journal_Contract::snapshot_fingerprint( $invalid ), 'one hundred snapshot entries are accepted' );
$invalid['entry_snapshot_fingerprints'][] = str_repeat( 'e', 64 );
source_import_review_journal_same( null, Free_Library_Source_Import_Review_Journal_Contract::snapshot_fingerprint( $invalid ), 'one hundred and one snapshot entries are rejected' );
$invalid = $snapshot;
$invalid['analysis_contract_version'] = 2;
source_import_review_journal_same( null, Free_Library_Source_Import_Review_Journal_Contract::snapshot_fingerprint( $invalid ), 'unknown analysis contract version is rejected' );
$invalid = $snapshot;
$invalid = array( 'scan_id' => $snapshot['scan_id'] ) + $snapshot;
source_import_review_journal_same( null, Free_Library_Source_Import_Review_Journal_Contract::snapshot_fingerprint( $invalid ), 'reordered review fields are rejected' );

$source = SOURCE_IMPORT_REVIEW_JOURNAL_TEST_SOURCE;
foreach ( array( 'add_action(', 'add_filter(', 'register_rest_route(', 'wp_remote_', 'wp_schedule_', 'file_get_contents(', 'file_put_contents(', 'fopen(', 'scandir(', 'curl_exec(', 'proc_open(', 'shell_exec(', 'random_bytes(', 'mysqli', 'new PDO', 'new ', '$wpdb', 'INSERT INTO', 'UPDATE ', 'DELETE FROM', 'wp_insert_post', 'wp_update_post', 'wp_delete_post' ) as $forbidden ) {
	source_import_review_journal_assert( false === stripos( $source, $forbidden ), "journal contract must not contain {$forbidden}" );
}
source_import_review_journal_assert( false !== strpos( $source, "require_once __DIR__ . '/class-free-library-source-canonical-json.php'" ), 'journal contract may require canonical JSON as its serialization dependency' );

fwrite( STDOUT, "Source import review journal contract tests passed.\n" );
