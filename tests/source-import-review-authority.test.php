<?php
/**
 * Focused acceptance coverage for the internal transaction-scoped reviewed
 * entry authority. Reuse the journal fixture because the seam must prove the
 * same persisted immutable facts as public inspection, not a parallel model.
 */
require_once __DIR__ . '/source-import-review-journal.test.php';

source_import_journal_assert( class_exists( 'Free_Library_Source_Import_Review_Authority_Contract' ), 'review authority contract loads through journal declaration' );

/** @param array<string,mixed> $value */
function source_import_authority_assert_private_shape( array $value, string $message ): void {
	source_import_journal_same(
		array( 'schema_version', 'state', 'authority', 'reason_code' ),
		array_keys( $value ),
		$message . ' has exact envelope keys'
	);
	if ( 'ok' === $value['state'] ) {
		source_import_journal_assert( is_array( $value['authority'] ), $message . ' has authority' );
		source_import_journal_same(
			array( 'review_id', 'review_entry_id', 'review_ref', 'review_revision', 'review_snapshot_fingerprint', 'review_created_by', 'scan_id', 'source_id', 'source_uuid', 'source_configuration_generation', 'scan_entry_id', 'entry_fingerprint', 'source_object_id', 'source_object_uuid', 'source_object_observation_revision', 'entry_evidence_fingerprint', 'analysis_id', 'analysis_uuid', 'analysis_evidence_fingerprint', 'analysis_contract_version', 'analysis_policy_fingerprint', 'analysis_state', 'analysis_reason_code', 'detected_media_type', 'disposition', 'import_strategy', 'entry_snapshot_fingerprint' ),
			array_keys( $value['authority'] ),
			$message . ' has exact authority keys'
		);
		$keys = array();
		source_import_journal_collect_keys( $value, $keys );
		foreach ( array( 'path', 'locator', 'locator_ref', 'display_name', 'content_fingerprint', 'content_digest', 'duplicate_counterpart' ) as $forbidden ) {
			source_import_journal_assert( ! in_array( $forbidden, $keys, true ), $message . ' redacts ' . $forbidden );
		}
	}
	source_import_journal_assert( Free_Library_Source_Import_Review_Authority_Contract::valid_result( $value ), $message . ' validates as exact contract result' );
}

/** @param array<string,mixed> $created @param array<string,mixed> $entry */
function source_import_authority_request( array $created, array $entry, string $strategy = 'bind_source_object' ): array {
	return array(
		'schema_version' => 1,
		'review_ref' => $created['review']['review_ref'],
		'review_revision' => 1,
		'entry_fingerprint' => $entry['entry_fingerprint'],
		'import_strategy' => $strategy,
	);
}

/* Pure validation must not touch the database. */
$authority_guard = new Source_Import_Journal_Guard_WPDB();
$authority_schema_ready = true;
$authority_guard_journal = source_import_journal_new( $authority_guard, $authority_schema_ready, array() );
$invalid_authority = $authority_guard_journal->load_for_application( array() );
source_import_journal_same( 'invalid_request', $invalid_authority['reason_code'], 'invalid authority request fails before database work' );
source_import_journal_same( 0, $authority_guard->calls, 'invalid authority request does not probe the connection' );

/* A valid request without a caller transaction fails immediately after the
 * bounded probe; no schema or authority read can escape into autocommit. */
$probe_guard = new Source_Import_Journal_Guard_WPDB();
$probe_schema_ready = true;
$probe_journal = source_import_journal_new( $probe_guard, $probe_schema_ready, array() );
$outside = $probe_journal->load_for_application( array( 'schema_version' => 1, 'review_ref' => 'import_review_v1_11111111-1111-4111-8111-111111111111', 'review_revision' => 1, 'entry_fingerprint' => str_repeat( 'a', 64 ), 'import_strategy' => 'bind_source_object' ) );
source_import_journal_same( 'unavailable', $outside['state'], 'authority requires a caller-owned transaction' );
source_import_journal_same( 'transient_failure', $outside['reason_code'], 'outside transaction is a finite unavailable result' );
source_import_journal_same( 3, $probe_guard->calls, 'outside transaction performs only suppress/probe/restore calls' );
source_import_authority_assert_private_shape( $outside, 'outside transaction result' );

/* Authenticate and lock a current eligible reviewed entry. */
$fixture = source_import_journal_fixture( array( array( 'import_strategy' => 'bind_source_object' ) ) );
$db = $fixture['db'];
$authority_schema_ready = true;
$journal = source_import_journal_new( $db, $authority_schema_ready, array( '10101010-1010-4010-8010-101010101010' ) );
$intent = source_import_journal_intent( $fixture['scan_ref'], $fixture['entries'], $fixture['policy'] );
$created = $journal->create( $intent );
source_import_journal_same( 'ok', $created['state'], 'fixture review is created' );
$db->in_transaction = true;
$before_begin = $db->begin_count;
$before_commit = $db->commit_count;
$before_rollback = $db->rollback_count;
$result = $journal->load_for_application( source_import_authority_request( $created, $fixture['entries'][0] ) );
source_import_journal_same( 'ok', $result['state'], 'eligible matching entry loads under caller transaction' );
source_import_journal_same( 'accepted', $result['reason_code'], 'eligible matching entry accepted' );
source_import_journal_same( 'eligible_for_import', $result['authority']['disposition'], 'authority retains private disposition' );
source_import_journal_same( 'bind_source_object', $result['authority']['import_strategy'], 'authority retains selected strategy' );
source_import_journal_same( $before_begin, $db->begin_count, 'loader never starts a transaction' );
source_import_journal_same( $before_commit, $db->commit_count, 'loader never commits caller transaction' );
source_import_journal_same( $before_rollback, $db->rollback_count, 'loader never rolls back caller transaction' );
source_import_journal_same( true, $db->in_transaction, 'caller transaction remains open' );
source_import_authority_assert_private_shape( $result, 'accepted authority result' );

$locked = array( 'source_import_reviews', 'source_import_entries', 'source_scan_sessions', 'catalogue_sources', 'source_scan_entries', 'source_objects', 'source_scan_analyses' );
foreach ( $locked as $table ) {
	$found = false;
	foreach ( $db->prepared_queries as $prepared ) {
		if ( false !== strpos( $prepared['sql'], $table ) && false !== strpos( $prepared['sql'], 'FOR UPDATE' ) ) {
			$found = true;
			break;
		}
	}
	source_import_journal_assert( $found, $table . ' is locked by trusted authority reproof' );
}

/* A selected stored entry must be eligible and use the exact strategy. */
$mismatch = $journal->load_for_application( source_import_authority_request( $created, $fixture['entries'][0], 'copy_to_managed_blob' ) );
source_import_journal_same( 'conflict', $mismatch['state'], 'strategy mismatch is conflict' );
source_import_authority_assert_private_shape( $mismatch, 'strategy mismatch result' );
$db->review_entries[1]['disposition'] = 'defer';
$db->review_entries[1]['import_strategy'] = null;
$deferred = $journal->load_for_application( source_import_authority_request( $created, $fixture['entries'][0] ) );
source_import_journal_same( 'unavailable', $deferred['state'], 'forged deferred stored snapshot is unavailable before classification' );
source_import_authority_assert_private_shape( $deferred, 'forged deferred snapshot result' );

/* Missing/corrupt immutable facts must fail closed before stale/current
 * classification. Current-object drift, in contrast, is an authenticated
 * authority conflict. */
$drift_fixture = source_import_journal_fixture( array( array() ) );
$drift_db = $drift_fixture['db'];
$drift_ready = true;
$drift_journal = source_import_journal_new( $drift_db, $drift_ready, array( '20202020-2020-4020-8020-202020202020' ) );
$drift_created = $drift_journal->create( source_import_journal_intent( $drift_fixture['scan_ref'], $drift_fixture['entries'], $drift_fixture['policy'] ) );
$drift_db->in_transaction = true;
$drift_db->objects[11]['observation_revision'] = 2;
$drift = $drift_journal->load_for_application( source_import_authority_request( $drift_created, $drift_fixture['entries'][0] ) );
source_import_journal_same( 'conflict', $drift['state'], 'authenticated object drift conflicts' );
source_import_authority_assert_private_shape( $drift, 'object drift result' );

$source_drift_fixture = source_import_journal_fixture( array( array() ) );
$source_drift_db = $source_drift_fixture['db'];
$source_drift_ready = true;
$source_drift_journal = source_import_journal_new( $source_drift_db, $source_drift_ready, array( '21212121-2121-4121-8121-212121212121' ) );
$source_drift_created = $source_drift_journal->create( source_import_journal_intent( $source_drift_fixture['scan_ref'], $source_drift_fixture['entries'], $source_drift_fixture['policy'] ) );
$source_drift_db->in_transaction = true;
$source_drift_db->sources[0]['enabled'] = 0;
$source_drift = $source_drift_journal->load_for_application( source_import_authority_request( $source_drift_created, $source_drift_fixture['entries'][0] ) );
source_import_journal_same( 'conflict', $source_drift['state'], 'authenticated source drift conflicts' );
source_import_authority_assert_private_shape( $source_drift, 'source drift result' );

$analysis_drift_fixture = source_import_journal_fixture( array( array() ) );
$analysis_drift_db = $analysis_drift_fixture['db'];
$analysis_drift_ready = true;
$analysis_drift_journal = source_import_journal_new( $analysis_drift_db, $analysis_drift_ready, array( '22222222-2222-4222-8222-222222222222' ) );
$analysis_drift_created = $analysis_drift_journal->create( source_import_journal_intent( $analysis_drift_fixture['scan_ref'], $analysis_drift_fixture['entries'], $analysis_drift_fixture['policy'] ) );
$analysis_drift_db->in_transaction = true;
$analysis_drift_db->analyses[0]['evidence_fingerprint'] = str_repeat( 'd', 64 );
$analysis_drift = $analysis_drift_journal->load_for_application( source_import_authority_request( $analysis_drift_created, $analysis_drift_fixture['entries'][0] ) );
source_import_journal_same( 'conflict', $analysis_drift['state'], 'authenticated analysis drift conflicts' );
source_import_authority_assert_private_shape( $analysis_drift, 'analysis drift result' );

$missing_fixture = source_import_journal_fixture( array( array() ) );
$missing_db = $missing_fixture['db'];
$missing_ready = true;
$missing_journal = source_import_journal_new( $missing_db, $missing_ready, array( '30303030-3030-4030-8030-303030303030' ) );
$missing_created = $missing_journal->create( source_import_journal_intent( $missing_fixture['scan_ref'], $missing_fixture['entries'], $missing_fixture['policy'] ) );
$missing_db->in_transaction = true;
$missing_db->review_entries = array();
$missing = $missing_journal->load_for_application( source_import_authority_request( $missing_created, $missing_fixture['entries'][0] ) );
source_import_journal_same( 'unavailable', $missing['state'], 'missing stored entry fails snapshot authentication closed' );
source_import_authority_assert_private_shape( $missing, 'missing stored entry result' );

fwrite( STDOUT, "source import review authority tests passed\n" );
