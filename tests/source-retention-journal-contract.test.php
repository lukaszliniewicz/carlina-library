<?php
define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-retention-journal-contract.php';

function retention_journal_contract_assert( $condition, string $message ): void { if ( ! $condition ) { fwrite( STDERR, "FAIL: {$message}\n" ); exit( 1 ); } }
function retention_journal_contract_same( $expected, $actual, string $message ): void { retention_journal_contract_assert( $expected === $actual, $message ); }

$class = 'Free_Library_Source_Retention_Journal_Contract';
$binding = Free_Library_Catalogue_Asset_Binding_Contract::materialize_binding( array( 'schema_version'=>1, 'binding_id'=>'123e4567-e89b-42d3-a456-426614174000', 'binding_revision'=>2, 'item_id'=>4, 'item_version_id'=>5, 'asset_kind'=>'source_object', 'source_object_id'=>'123e4567-e89b-42d3-a456-426614174001', 'managed_blob_id'=>null, 'source_configuration_generation'=>7, 'state'=>'active' ) );
retention_journal_contract_assert( is_array( $binding ), 'Fixture binding materializes.' );
$request = array( 'schema_version'=>1, 'binding_ref'=>array( 'schema_version'=>1, 'binding_id'=>$binding['binding_id'], 'binding_revision'=>2, 'binding_fingerprint'=>$binding['binding_fingerprint'] ) );
retention_journal_contract_same( $request, $class::validate_request( $request ), 'Exact request is accepted.' );
$invalid = $request; $invalid['fact_kind'] = 'source_disabled';
retention_journal_contract_same( null, $class::validate_request( $invalid ), 'Caller fact selection is rejected.' );
$invalid = array( 'binding_ref'=>$request['binding_ref'], 'schema_version'=>1 );
retention_journal_contract_same( null, $class::validate_request( $invalid ), 'Request order is exact.' );
$case_uuid = '123e4567-e89b-42d3-a456-426614174002';
$case_ref = $class::case_ref_from_uuid( $case_uuid );
retention_journal_contract_assert( $class::valid_case_ref( $case_ref ) && $case_uuid === $class::uuid_from_case_ref( $case_ref ), 'Opaque case references round trip.' );
$case = $class::case_fingerprint( array( 'domain'=>$class::CASE_DOMAIN, 'binding_uuid'=>$binding['binding_id'], 'binding_revision'=>2, 'binding_fingerprint'=>$binding['binding_fingerprint'], 'source_object_uuid'=>$binding['source_object_id'], 'source_configuration_generation'=>7 ) );
retention_journal_contract_assert( $class::valid_fingerprint( $case ), 'Case opening fingerprint is canonical.' );
$evidence = Free_Library_Source_Retention_Review_Contract::evidence_fingerprint( array( 'schema_version'=>1, 'binding_ref'=>$request['binding_ref'], 'source_configuration_generation'=>7, 'source_object_observation_revision'=>3, 'fact_kind'=>'source_disabled' ) );
$result = array( 'schema_version'=>1, 'state'=>'ok', 'case'=>array( 'case_ref'=>$case_ref, 'revision'=>1, 'lifecycle_state'=>'open', 'fact_kind'=>'source_disabled', 'evidence_fingerprint'=>$evidence ), 'reason_code'=>'accepted' );
retention_journal_contract_assert( $class::valid_result( $result ), 'Accepted result is exact and redacted.' );
retention_journal_contract_same( true, $class::valid_result( array( 'schema_version'=>1, 'state'=>'ok', 'case'=>null, 'reason_code'=>'no_fact' ) ), 'Healthy no-fact result is exact.' );
$wrong_revision = $result; $wrong_revision['case']['revision'] = 2;
retention_journal_contract_assert( ! $class::valid_result( $wrong_revision ), 'The only current case descriptor is exact open revision one.' );
retention_journal_contract_assert( ! $class::valid_result( array( 'schema_version'=>1, 'state'=>'failed', 'case'=>null, 'reason_code'=>'not_ready' ) ), 'Failure states cannot be paired with unrelated finite reasons.' );
$v1_entity = $class::case_fingerprint( array( 'domain'=>$class::CASE_DOMAIN, 'binding_uuid'=>'123e4567-e89b-12d3-a456-426614174010', 'binding_revision'=>2, 'binding_fingerprint'=>$binding['binding_fingerprint'], 'source_object_uuid'=>'123e4567-e89b-12d3-a456-426614174011', 'source_configuration_generation'=>7 ) );
retention_journal_contract_assert( $class::valid_fingerprint( $v1_entity ), 'Persisted entity UUIDs retain the binding contract v1-v5 vocabulary.' );
$result['case']['binding_id'] = $binding['binding_id'];
retention_journal_contract_assert( ! $class::valid_result( $result ), 'Descriptors cannot expose binding identity.' );

$review_intent = array(
	'schema_version'       => 1,
	'binding_ref'          => $request['binding_ref'],
	'evidence_fingerprint' => $evidence,
	'disposition'          => 'retain',
	'actor'                => 17,
);
$review_fingerprint = Free_Library_Source_Retention_Review_Contract::review_intent_fingerprint( $review_intent );
$review_descriptor = array(
	'case_ref'                 => $case_ref,
	'revision'                 => 1,
	'lifecycle_state'          => 'open',
	'evidence_fingerprint'     => $evidence,
	'disposition'              => 'retain',
	'review_intent_fingerprint' => $review_fingerprint,
);
$review_result = array( 'schema_version' => 1, 'state' => 'ok', 'review' => $review_descriptor, 'reason_code' => 'accepted' );
retention_journal_contract_same( array( 'case_ref', 'revision', 'lifecycle_state', 'evidence_fingerprint', 'disposition', 'review_intent_fingerprint' ), $class::review_descriptor_keys(), 'Review descriptor keys retain exact order.' );
retention_journal_contract_same( array( 'schema_version', 'state', 'review', 'reason_code' ), $class::review_result_keys(), 'Review result keys retain exact order.' );
retention_journal_contract_assert( $class::valid_review_result( $review_result ), 'Accepted review result is exact and redacted.' );
foreach ( array( array( 'failed', 'invalid_request' ), array( 'failed', 'not_found' ), array( 'conflict', 'conflict' ), array( 'unavailable', 'not_ready' ), array( 'unavailable', 'transient_failure' ) ) as $failure ) {
	retention_journal_contract_assert( $class::valid_review_result( array( 'schema_version' => 1, 'state' => $failure[0], 'review' => null, 'reason_code' => $failure[1] ) ), 'Finite review failure arm is valid.' );
}
retention_journal_contract_assert( ! $class::valid_review_result( array( 'schema_version' => 1, 'state' => 'ok', 'review' => null, 'reason_code' => 'no_fact' ) ), 'Review results reject the fact-only no_fact reason.' );
$review_bad = $review_result;
$review_bad['review']['actor_id'] = 17;
retention_journal_contract_assert( ! $class::valid_review_result( $review_bad ), 'Review descriptor rejects actor leakage.' );
$review_bad = $review_result;
$review_bad['review']['disposition'] = 'delete';
retention_journal_contract_assert( ! $class::valid_review_result( $review_bad ), 'Review descriptor rejects destructive dispositions.' );
$review_bad = $review_result;
$review_bad['review'] = array( 'revision' => 1 ) + $review_descriptor;
retention_journal_contract_assert( ! $class::valid_review_result( $review_bad ), 'Review descriptor rejects reordered keys.' );
$review_bad = $review_result;
$review_bad['review']['path'] = '/private/book.pdf';
retention_journal_contract_assert( ! $class::valid_review_result( $review_bad ), 'Review descriptor rejects path leakage.' );
$review_bad = $review_result;
$review_bad['reason_code'] = 'no_fact';
retention_journal_contract_assert( ! $class::valid_review_result( $review_bad ), 'Review result rejects no_fact in every arm.' );
$review_schema = $class::schema();
retention_journal_contract_same( $class::review_result_keys(), $review_schema['review_result']['exact_keys'], 'Schema exposes review result keys.' );
retention_journal_contract_same( $class::review_descriptor_keys(), $review_schema['review_descriptor']['exact_keys'], 'Schema exposes review descriptor keys.' );
retention_journal_contract_same( true, $review_schema['authority']['review_write'], 'Journal authority exposes review append only.' );
foreach ( $review_schema['authority'] as $name => $authority ) {
	if ( ! in_array( $name, array( 'case_write', 'evidence_write', 'review_write' ), true ) ) {
		retention_journal_contract_same( false, $authority, "Journal authority {$name} remains false." );
	}
}
retention_journal_contract_same( array( 'object_not_found' ), $class::PROVIDER_FACT_KINDS, 'Provider fact vocabulary remains separate.' );
retention_journal_contract_same( array_merge( $class::DATABASE_FACT_KINDS, array( 'object_not_found' ) ), $class::all_fact_kinds(), 'All-facts vocabulary is the additive union.' );
$provider_result = $result;
$provider_result['case'] = $result['case'];
$provider_result['case']['binding_id'] = null;
unset( $provider_result['case']['binding_id'] );
$provider_result['case']['fact_kind'] = 'object_not_found';
retention_journal_contract_assert( $class::valid_result( $provider_result ), 'Provider descriptors are accepted by the union.' );
retention_journal_contract_assert( ! in_array( 'object_not_found', $class::DATABASE_FACT_KINDS, true ), 'Provider fact does not broaden database precedence.' );
echo "source-retention-journal-contract: ok\n";
