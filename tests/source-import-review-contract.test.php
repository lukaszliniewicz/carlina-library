<?php
/**
 * Focused pure-contract coverage for reviewed source-import intent.
 */
define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

function source_import_review_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function source_import_review_same( $expected, $actual, string $message ): void {
	source_import_review_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

function source_import_review_source(): string {
	$path = dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-import-review-contract.php';
	$source = file_get_contents( $path );
	source_import_review_assert( false !== $source, 'review contract source must be readable' );
	return $source;
}

define( 'SOURCE_IMPORT_REVIEW_TEST_SOURCE', source_import_review_source() );
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-import-review-contract.php';

source_import_review_assert( class_exists( 'Free_Library_Source_Import_Review_Contract' ), 'review contract must load with only ABSPATH defined' );
$reflection = new ReflectionClass( 'Free_Library_Source_Import_Review_Contract' );
source_import_review_assert( $reflection->isFinal(), 'review contract must be final' );
source_import_review_same( null, $reflection->getConstructor(), 'review contract must not declare a constructor' );

$schema = Free_Library_Source_Import_Review_Contract::schema();
source_import_review_same(
	array( 'schema_version', 'source_schema_version', 'analysis_contract_version', 'metadata_only', 'runtime', 'intent', 'dispositions', 'duplicate_evidence', 'analysis_eligibility', 'fingerprint', 'later_store_outcomes', 'writes' ),
	array_keys( $schema ),
	'schema key order must remain stable'
);
source_import_review_same( 1, $schema['schema_version'], 'schema version is one' );
source_import_review_same( 7, $schema['source_schema_version'], 'review contract targets source schema seven' );
source_import_review_same( 100, $schema['intent']['entry_limit'], 'review entry limit is one hundred' );
source_import_review_same( array( 'entry_fingerprint', 'disposition', 'import_strategy' ), $schema['intent']['entry_exact_keys'], 'entry shape is exact' );
source_import_review_same( array( 'current', 'incomplete', 'stale', 'duplicate_review_required', 'unsupported_analysis', 'conflict', 'unavailable' ), $schema['later_store_outcomes'], 'later outcome vocabulary is finite' );
source_import_review_assert( true === $schema['metadata_only'] && false === $schema['runtime']['io'], 'schema must advertise an inert no-I/O posture' );
source_import_review_assert( false === $schema['duplicate_evidence']['equivalence'] && false === $schema['duplicate_evidence']['automatic_merge'] && false === $schema['duplicate_evidence']['blocking'] && false === $schema['duplicate_evidence']['selection'], 'duplicate evidence must never become import authority' );
source_import_review_same( 'manually_eligible_no_duplicate_automation', $schema['analysis_eligibility']['partial_pdf_hash_deferred'], 'deferred PDF hash remains manually eligible without duplicate automation' );
source_import_review_same( 'manually_eligible', $schema['analysis_eligibility']['complete_pdf_accepted'], 'complete PDF is manually eligible' );
source_import_review_same( 'unsupported_until_later_analyzer_version', $schema['analysis_eligibility']['epub_zip_unknown'], 'EPUB/ZIP/unknown analysis remains unsupported' );
foreach ( $schema['writes'] as $write ) {
	source_import_review_assert( false === $write, 'review contract must declare no import-side writes' );
}

$entry_one = array( 'entry_fingerprint' => str_repeat( '1', 64 ), 'disposition' => 'defer', 'import_strategy' => null );
$entry_two = array( 'entry_fingerprint' => str_repeat( '2', 64 ), 'disposition' => 'eligible_for_import', 'import_strategy' => 'bind_source_object' );
$intent = array(
	'schema_version'            => 1,
	'scan_ref'                 => 'scan_v1_review_one',
	'analysis_contract_version' => 1,
	'analysis_policy_fingerprint' => str_repeat( 'a', 64 ),
	'entries'                  => array( $entry_one, $entry_two ),
	'actor'                    => 17,
);
$validated = Free_Library_Source_Import_Review_Contract::validate_intent( $intent );
source_import_review_same( $intent, $validated, 'positive mixed review intent is accepted without normalization' );
$fingerprint = Free_Library_Source_Import_Review_Contract::intent_fingerprint( $intent );
source_import_review_assert( is_string( $fingerprint ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $fingerprint ), 'accepted intent has a lowercase SHA-256 fingerprint' );

$material = array(
	'domain'                    => Free_Library_Source_Import_Review_Contract::REVIEW_INTENT_DOMAIN,
	'schema_version'            => 1,
	'scan_ref'                 => 'scan_v1_review_one',
	'analysis_contract_version' => 1,
	'analysis_policy_fingerprint' => str_repeat( 'a', 64 ),
	'entries'                  => array( $entry_one, $entry_two ),
	'actor'                    => 17,
);
$encoded = Free_Library_Source_Canonical_JSON::encode( $material );
source_import_review_same( 'accepted', $encoded['state'], 'known fingerprint material must be canonical JSON' );
source_import_review_same( $encoded['fingerprint'], $fingerprint, 'intent fingerprint must equal independent canonical recomputation' );
source_import_review_same( $fingerprint, Free_Library_Source_Import_Review_Contract::intent_fingerprint( $intent ), 'intent fingerprint must be deterministic' );

$changed = $intent;
$changed['scan_ref'] = 'scan_v1_review_two';
source_import_review_assert( $fingerprint !== Free_Library_Source_Import_Review_Contract::intent_fingerprint( $changed ), 'scan reference must affect intent fingerprint' );
$changed = $intent;
$changed['analysis_policy_fingerprint'] = str_repeat( 'b', 64 );
source_import_review_assert( $fingerprint !== Free_Library_Source_Import_Review_Contract::intent_fingerprint( $changed ), 'analysis policy must affect intent fingerprint' );
$changed = $intent;
$changed['entries'][1]['entry_fingerprint'] = str_repeat( '3', 64 );
source_import_review_assert( $fingerprint !== Free_Library_Source_Import_Review_Contract::intent_fingerprint( $changed ), 'entry identity must affect intent fingerprint' );
$changed = $intent;
$changed['entries'][1]['import_strategy'] = 'copy_to_managed_blob';
source_import_review_assert( $fingerprint !== Free_Library_Source_Import_Review_Contract::intent_fingerprint( $changed ), 'import strategy must affect intent fingerprint' );
$changed = $intent;
$changed['entries'][0]['disposition'] = 'eligible_for_import';
$changed['entries'][0]['import_strategy'] = 'copy_to_managed_blob';
source_import_review_assert( $fingerprint !== Free_Library_Source_Import_Review_Contract::intent_fingerprint( $changed ), 'disposition must affect intent fingerprint' );
$changed = $intent;
$changed['actor'] = 18;
source_import_review_assert( $fingerprint !== Free_Library_Source_Import_Review_Contract::intent_fingerprint( $changed ), 'actor must affect intent fingerprint' );
$with_output = $intent;
$with_output['intent_fingerprint'] = $fingerprint;
source_import_review_same( null, Free_Library_Source_Import_Review_Contract::validate_intent( $with_output ), 'caller-supplied output fingerprint is forbidden' );

$invalid = array(
	'schema_version'            => 2,
	'scan_ref'                 => $intent['scan_ref'],
	'analysis_contract_version' => 1,
	'analysis_policy_fingerprint' => $intent['analysis_policy_fingerprint'],
	'entries'                  => $intent['entries'],
	'actor'                    => 17,
);
source_import_review_same( null, Free_Library_Source_Import_Review_Contract::validate_intent( $invalid ), 'invalid schema version is rejected' );
$invalid = $intent;
$invalid['analysis_contract_version'] = 2;
source_import_review_same( null, Free_Library_Source_Import_Review_Contract::validate_intent( $invalid ), 'invalid analysis contract version is rejected' );
$invalid = $intent;
$invalid['scan_ref'] = 'scan_v2_review_one';
source_import_review_same( null, Free_Library_Source_Import_Review_Contract::validate_intent( $invalid ), 'invalid scan reference is rejected' );
$invalid = $intent;
$invalid['analysis_policy_fingerprint'] = strtoupper( $invalid['analysis_policy_fingerprint'] );
source_import_review_same( null, Free_Library_Source_Import_Review_Contract::validate_intent( $invalid ), 'uppercase analysis policy fingerprint is rejected' );
foreach ( array( 0, -1, '17', 17.0, true ) as $actor ) {
	$invalid = $intent;
	$invalid['actor'] = $actor;
	source_import_review_same( null, Free_Library_Source_Import_Review_Contract::validate_intent( $invalid ), 'actor must be a positive integer' );
}

$invalid = $intent;
$invalid['entries'] = array();
source_import_review_same( null, Free_Library_Source_Import_Review_Contract::validate_intent( $invalid ), 'empty entry batches are rejected' );
$invalid = $intent;
$invalid['entries'] = array( 'first' => $entry_one );
source_import_review_same( null, Free_Library_Source_Import_Review_Contract::validate_intent( $invalid ), 'associative entry collections are rejected' );
$invalid = $intent;
$invalid['entries'] = array( $entry_two, $entry_one );
source_import_review_same( null, Free_Library_Source_Import_Review_Contract::validate_intent( $invalid ), 'nonascending entry fingerprints are rejected' );
$invalid = $intent;
$invalid['entries'] = array( $entry_one, $entry_one );
source_import_review_same( null, Free_Library_Source_Import_Review_Contract::validate_intent( $invalid ), 'duplicate entry fingerprints are rejected' );
$invalid = $intent;
$invalid['entries'][0]['disposition'] = 'eligible_for_import';
source_import_review_same( null, Free_Library_Source_Import_Review_Contract::validate_intent( $invalid ), 'eligible disposition requires an import strategy' );
$invalid = $intent;
$invalid['entries'][1]['import_strategy'] = null;
source_import_review_same( null, Free_Library_Source_Import_Review_Contract::validate_intent( $invalid ), 'eligible disposition rejects null strategy' );
$invalid = $intent;
$invalid['entries'][0]['import_strategy'] = 'bind_source_object';
source_import_review_same( null, Free_Library_Source_Import_Review_Contract::validate_intent( $invalid ), 'defer disposition rejects an import strategy' );
$invalid = $intent;
$invalid['entries'][1]['import_strategy'] = 'create_item';
source_import_review_same( null, Free_Library_Source_Import_Review_Contract::validate_intent( $invalid ), 'unknown import strategy is rejected' );

$invalid = $intent;
$invalid['entries'][0]['locator'] = 'private/book.pdf';
source_import_review_same( null, Free_Library_Source_Import_Review_Contract::validate_intent( $invalid ), 'locator injection is rejected by the exact entry shape' );
foreach ( array( 'path', 'object_id', 'media_type', 'content_fingerprint', 'candidate_uuid' ) as $forbidden ) {
	$invalid = $intent;
	$invalid[ $forbidden ] = 'injected';
	source_import_review_same( null, Free_Library_Source_Import_Review_Contract::validate_intent( $invalid ), "{$forbidden} injection is rejected by the exact top-level shape" );
}
$invalid = $intent;
$reordered = $entry_one;
$reordered = array( 'disposition' => $reordered['disposition'], 'entry_fingerprint' => $reordered['entry_fingerprint'], 'import_strategy' => $reordered['import_strategy'] );
$invalid['entries'] = array( $reordered, $entry_two );
source_import_review_same( null, Free_Library_Source_Import_Review_Contract::validate_intent( $invalid ), 'reordered entry fields are rejected' );
$invalid = $intent;
$invalid = array( 'scan_ref' => $invalid['scan_ref'], 'schema_version' => 1, 'analysis_contract_version' => 1, 'analysis_policy_fingerprint' => str_repeat( 'a', 64 ), 'entries' => $intent['entries'], 'actor' => 17 );
source_import_review_same( null, Free_Library_Source_Import_Review_Contract::validate_intent( $invalid ), 'reordered top-level fields are rejected' );

$over_limit = array();
for ( $index = 0; $index < 101; $index++ ) {
	$over_limit[] = array( 'entry_fingerprint' => str_pad( dechex( $index + 1 ), 64, '0', STR_PAD_LEFT ), 'disposition' => 'defer', 'import_strategy' => null );
}
$invalid = $intent;
$invalid['entries'] = $over_limit;
source_import_review_same( null, Free_Library_Source_Import_Review_Contract::validate_intent( $invalid ), 'entry limit is enforced without clamping' );

$source = SOURCE_IMPORT_REVIEW_TEST_SOURCE;
foreach ( array( 'add_action(', 'add_filter(', 'register_rest_route(', 'wp_remote_', 'wp_schedule_', 'file_get_contents(', 'file_put_contents(', 'fopen(', 'scandir(', 'curl_exec(', 'proc_open(', 'shell_exec(', 'mysqli', 'new PDO', '$wpdb', 'INSERT INTO', 'UPDATE ', 'DELETE FROM', 'wp_insert_post', 'wp_update_post', 'wp_delete_post' ) as $forbidden ) {
	source_import_review_assert( false === stripos( $source, $forbidden ), "review contract must not contain {$forbidden}" );
}
source_import_review_assert( false !== strpos( $source, 'require_once __DIR__ . \'/class-free-library-source-canonical-json.php\'' ), 'review contract may require canonical JSON only as its serialization dependency' );

fwrite( STDOUT, "Source import review contract tests passed.\n" );
