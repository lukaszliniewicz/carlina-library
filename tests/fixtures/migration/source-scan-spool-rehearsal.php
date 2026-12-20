<?php

/**
 * Disposable real-database rehearsal for P3-04c.3b/c.3c.1's ordered scan
 * spool CAS store and read-only manifest preparation.  This fixture is
 * deliberately synthetic: it does not inspect a filesystem, call a connector,
 * start a process, or create catalogue data.
 */

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	throw new RuntimeException( 'Source-scan spool rehearsal requires disposable WP-CLI.' );
}

function free_library_source_scan_spool_rehearsal_require( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

function free_library_source_scan_spool_rehearsal_canonical_fingerprint( array $value ): string {
	$encoded = Free_Library_Source_Canonical_JSON::encode( $value );
	free_library_source_scan_spool_rehearsal_require( 'accepted' === ( $encoded['state'] ?? null ), 'Disposable spool material was not canonical.' );
	return (string) $encoded['fingerprint'];
}

function free_library_source_scan_spool_rehearsal_entry_fingerprint( string $spool_uuid, string $name ): string {
	return hash( 'sha256', Free_Library_Source_Scan_Spool_Store::ENTRY_DOMAIN . "\0" . $spool_uuid . "\0" . strlen( $name ) . "\0" . $name );
}

function free_library_source_scan_spool_rehearsal_sequence_after( string $sequence, array $entries ): string {
	foreach ( $entries as $entry ) {
		$sequence = hash( 'sha256', Free_Library_Source_Scan_Spool_Store::SEQUENCE_DOMAIN . "\0" . (string) $entry['ordinal'] . "\0" . $sequence . "\0" . $entry['entry_fingerprint'] );
	}
	return $sequence;
}

function free_library_source_scan_spool_rehearsal_success( array $result, string $message ): void {
	free_library_source_scan_spool_rehearsal_require( 'ok' === ( $result['state'] ?? null ), $message . ' (' . (string) ( $result['reason_code'] ?? 'unknown' ) . ')' );
}

global $wpdb;

$tables = Free_Library_Source_Boundary_Storage::table_names();
free_library_source_scan_spool_rehearsal_require( is_array( $tables ) && 28 === count( $tables ), 'Disposable spool rehearsal requires all twenty-eight schema-v12 tables.' );
$schema = Free_Library_Source_Boundary_Migration::verify();
free_library_source_scan_spool_rehearsal_require( is_array( $schema ) && true === ( $schema['verified'] ?? false ) && 12 === (int) ( $schema['schema_version'] ?? 0 ) && 'ready' === ( $schema['schema_state'] ?? null ), 'Disposable spool rehearsal requires exact ready schema-v12 evidence.' );
free_library_source_scan_spool_rehearsal_require( str_ends_with( $tables['source_import_applications'], '_free_library_source_import_application' ) && 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['source_import_applications']}" ), 'Disposable spool rehearsal requires the singular, empty application table.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable table name comes from the validated descriptor.
free_library_source_scan_spool_rehearsal_require( class_exists( 'Free_Library_Source_Scan_Spool_Store' ), 'The ordered spool store is not loaded by the plugin.' );

$source_uuid = '66666666-6666-4666-8666-666666666661';
$scan_ref    = 'scan_v1_spool_realdb_rehearsal';
$source_fingerprint = hash( 'sha256', 'spool-source/' . $source_uuid );
$scan_fingerprint   = hash( 'sha256', $scan_ref );
$policy_fingerprint = hash( 'sha256', 'spool-policy-v1' );
$cursor_state       = '{"schema_version":1,"frames":[]}';
$cursor_fingerprint = hash( 'sha256', $cursor_state );

// Seed only the source/session authority rows required by the detached store.
$source_inserted = $wpdb->insert(
	$tables['catalogue_sources'],
	array(
		'source_uuid'              => $source_uuid,
		'source_type'              => 'local_mount',
		'label'                    => 'Disposable spool source',
		'enabled'                  => 1,
		'configuration_ref'        => 'cfg_v1_spool_rehearsal',
		'credential_ref'           => null,
		'configuration_generation' => 1,
		'readiness_state'          => 'ready',
		'readiness_code'           => null,
		'cursor_ref'               => null,
		'cursor_fingerprint'       => null,
		'revision'                 => 1,
		'created_by'               => 9,
		'updated_by'               => 9,
		'created_at'               => '2026-08-26 12:00:00',
		'updated_at'               => '2026-08-26 12:00:00',
	)
);
free_library_source_scan_spool_rehearsal_require( 1 === $source_inserted, 'Could not seed the disposable spool source.' );
$source_id = (int) $wpdb->insert_id;
free_library_source_scan_spool_rehearsal_require( 0 < $source_id, 'Disposable spool source did not receive an id.' );

$session_inserted = $wpdb->insert(
	$tables['source_scan_sessions'],
	array(
		'scan_ref'                         => $scan_ref,
		'scan_fingerprint'                 => $scan_fingerprint,
		'source_id'                        => $source_id,
		'source_configuration_generation'  => 1,
		'traversal_contract_version'       => 1,
		'traversal_policy_fingerprint'     => $policy_fingerprint,
		'lifecycle_state'                  => 'active',
		'revision'                         => 1,
		'cursor_state'                     => $cursor_state,
		'cursor_fingerprint'               => $cursor_fingerprint,
		'examined_count'                   => 0,
		'observed_count'                   => 0,
		'finding_count'                    => 0,
		'created_by'                       => 9,
		'updated_by'                       => 9,
		'created_at'                       => '2026-08-26 12:00:00',
		'updated_at'                       => '2026-08-26 12:00:00',
		'completed_at'                     => null,
	)
);
free_library_source_scan_spool_rehearsal_require( 1 === $session_inserted, 'Could not seed the disposable scan session.' );
$session_id = (int) $wpdb->insert_id;
free_library_source_scan_spool_rehearsal_require( 0 < $session_id, 'Disposable scan session did not receive an id.' );

$uuid_values = array(
	'66666666-6666-4666-8666-666666666662',
	'66666666-6666-4666-8666-666666666663',
	'66666666-6666-4666-8666-666666666664',
	'66666666-6666-4666-8666-666666666665',
);
$store = new Free_Library_Source_Scan_Spool_Store(
	$wpdb,
	$wpdb->prefix,
	array( 'Free_Library_Source_Boundary_Migration', 'verify' ),
	static function () use ( &$uuid_values ): string {
		return (string) array_shift( $uuid_values );
	},
	static function (): string {
		return '2026-08-26 12:00:00';
	}
);

$directory_fingerprint          = hash( 'sha256', 'spool-directory/main' );
$directory_identity_fingerprint = hash( 'sha256', 'spool-directory-identity/main' );
$create = array(
	'schema_version'                 => 1,
	'scan_ref'                       => $scan_ref,
	'directory_fingerprint'          => $directory_fingerprint,
	'directory_identity_fingerprint' => $directory_identity_fingerprint,
	'producer_kind'                  => 'linux',
	'producer_contract_version'      => 1,
	'entry_quota'                    => 100,
	'byte_quota'                     => 1000,
	'actor_id'                       => 9,
);
require_once __DIR__ . '/source-scan-spool-probe-faults.php';
free_library_source_scan_spool_probe_faults(
	$wpdb,
	array( 'Free_Library_Source_Boundary_Migration', 'verify' ),
	$create
);
$created = $store->create( $create );
free_library_source_scan_spool_rehearsal_success( $created, 'Main disposable spool creation failed.' );
$main_ref = (string) $created['spool']['spool_ref'];
$main_uuid = substr( $main_ref, 9 );
free_library_source_scan_spool_rehearsal_require( 36 === strlen( $main_uuid ), 'Main disposable spool reference was malformed.' );
free_library_source_scan_spool_rehearsal_require( $created === $store->create( $create ), 'Repeated identical spool creation was not idempotent.' );
$create_conflict = $create;
$create_conflict['byte_quota'] = 999;
$conflicted = $store->create( $create_conflict );
free_library_source_scan_spool_rehearsal_require( 'conflict' === ( $conflicted['state'] ?? null ) && 'conflict' === ( $conflicted['reason_code'] ?? null ), 'Changed duplicate spool creation did not fail closed.' );

$names = array();
for ( $candidate = 1; count( $names ) < 100; ++$candidate ) {
	if ( 47 === $candidate ) {
		continue;
	}
	$names[] = "\x80" . chr( $candidate );
}
$entries = array();
foreach ( $names as $offset => $name ) {
	free_library_source_scan_spool_rehearsal_require( 2 === strlen( $name ) && false === strpos( $name, "\0" ) && false === strpos( $name, '/' ), 'Synthetic binary spool name did not meet the portable name contract.' );
	$entries[] = array(
		'ordinal'           => $offset + 1,
		'entry_name'        => $name,
		'entry_fingerprint' => free_library_source_scan_spool_rehearsal_entry_fingerprint( $main_uuid, $name ),
	);
}
$manifest_base = array(
	'domain'                         => Free_Library_Source_Scan_Spool_Store::MANIFEST_DOMAIN,
	'spool_uuid'                     => $main_uuid,
	'scan_id'                        => $session_id,
	'directory_fingerprint'          => $directory_fingerprint,
	'directory_identity_fingerprint' => $directory_identity_fingerprint,
	'producer_kind'                  => 'linux',
	'producer_contract_version'      => 1,
	'entry_quota'                    => 100,
	'byte_quota'                     => 1000,
	'expected_entry_count'            => 100,
	'expected_byte_count'             => 200,
);
$manifest_base_fingerprint = free_library_source_scan_spool_rehearsal_canonical_fingerprint( $manifest_base );
$initial_sequence           = hash( 'sha256', Free_Library_Source_Scan_Spool_Store::INITIAL_SEQUENCE_DOMAIN . "\0" . $manifest_base_fingerprint );
$first_batch                = array_slice( $entries, 0, 50 );
$second_batch               = array_slice( $entries, 50, 50 );
$first_sequence             = free_library_source_scan_spool_rehearsal_sequence_after( $initial_sequence, $first_batch );
$final_sequence             = free_library_source_scan_spool_rehearsal_sequence_after( $first_sequence, $second_batch );
$manifest_material          = $manifest_base;
$manifest_material['final_sequence_fingerprint'] = $final_sequence;
$manifest_fingerprint       = free_library_source_scan_spool_rehearsal_canonical_fingerprint( $manifest_material );

$prepare_request = array(
	'schema_version'        => 1,
	'spool_ref'             => $main_ref,
	'revision'              => 1,
	'expected_entry_count' => 100,
	'expected_byte_count'   => 200,
);
$header_before_prepare = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['source_scan_spools']} WHERE spool_uuid = %s", $main_uuid ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
$entries_before_prepare = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['source_scan_spool_entries']} WHERE spool_id = (SELECT id FROM {$tables['source_scan_spools']} WHERE spool_uuid = %s)", $main_uuid ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
$prepared = $store->prepare_manifest( $prepare_request );
free_library_source_scan_spool_rehearsal_success( $prepared, 'Main spool manifest preparation failed.' );
free_library_source_scan_spool_rehearsal_require( array( 'schema_version', 'state', 'spool', 'page', 'manifest_seed', 'reason_code' ) === array_keys( $prepared ) && $created['spool'] === $prepared['spool'] && null === $prepared['page'] && array( 'initial_sequence_fingerprint' => $initial_sequence, 'expected_entry_count' => 100, 'expected_byte_count' => 200 ) === $prepared['manifest_seed'], 'Real database manifest preparation did not preserve the exact redacted envelope and independent seed.' );
free_library_source_scan_spool_rehearsal_require( $prepared === $store->prepare_manifest( $prepare_request ), 'Repeated real-database manifest preparation was not exact.' );
$header_after_prepare = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['source_scan_spools']} WHERE spool_uuid = %s", $main_uuid ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
$entries_after_prepare = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['source_scan_spool_entries']} WHERE spool_id = (SELECT id FROM {$tables['source_scan_spools']} WHERE spool_uuid = %s)", $main_uuid ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
free_library_source_scan_spool_rehearsal_require( is_array( $header_before_prepare ) && $header_before_prepare === $header_after_prepare && $entries_before_prepare === $entries_after_prepare && 0 === $entries_after_prepare, 'Real database manifest preparation changed persistent state.' );

$declared = $store->declare_manifest(
	array(
		'schema_version'              => 1,
		'spool_ref'                  => $main_ref,
		'revision'                   => 1,
		'expected_entry_count'       => 100,
		'expected_byte_count'         => 200,
		'final_sequence_fingerprint' => $final_sequence,
		'actor_id'                   => 9,
	)
);
free_library_source_scan_spool_rehearsal_success( $declared, 'Main spool manifest declaration failed.' );
$manifest_revision = (int) $declared['spool']['revision'];
free_library_source_scan_spool_rehearsal_require( $declared === $store->declare_manifest(
	array(
		'schema_version'              => 1,
		'spool_ref'                  => $main_ref,
		'revision'                   => 1,
		'expected_entry_count'       => 100,
		'expected_byte_count'         => 200,
		'final_sequence_fingerprint' => $final_sequence,
		'actor_id'                   => 9,
	)
), 'Repeated manifest declaration was not idempotent.' );

$stale_append = array(
	'schema_version'          => 1,
	'spool_ref'               => $main_ref,
	'revision'                => $manifest_revision,
	'manifest_fingerprint'    => $manifest_fingerprint,
	'persisted_entry_count'   => 1,
	'persisted_byte_count'    => 2,
	'sequence_fingerprint'    => $initial_sequence,
	'entries'                 => $first_batch,
	'actor_id'                => 9,
);
$stale_before_entries = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['source_scan_spool_entries']} WHERE spool_id = (SELECT id FROM {$tables['source_scan_spools']} WHERE spool_uuid = %s)", $main_uuid ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
$stale_before_revision = (int) $wpdb->get_var( $wpdb->prepare( "SELECT revision FROM {$tables['source_scan_spools']} WHERE spool_uuid = %s", $main_uuid ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
$stale_result = $store->append_ordered_batch( $stale_append );
free_library_source_scan_spool_rehearsal_require( 'conflict' === ( $stale_result['state'] ?? null ) && $stale_before_entries === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['source_scan_spool_entries']} WHERE spool_id = (SELECT id FROM {$tables['source_scan_spools']} WHERE spool_uuid = %s)", $main_uuid ) ) && $stale_before_revision === (int) $wpdb->get_var( $wpdb->prepare( "SELECT revision FROM {$tables['source_scan_spools']} WHERE spool_uuid = %s", $main_uuid ) ), 'Stale append precondition did not remain an exact zero-row CAS failure.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.

$append_first = $store->append_ordered_batch(
	array(
		'schema_version'        => 1,
		'spool_ref'             => $main_ref,
		'revision'              => $manifest_revision,
		'manifest_fingerprint'  => $manifest_fingerprint,
		'persisted_entry_count' => 0,
		'persisted_byte_count'  => 0,
		'sequence_fingerprint'  => $initial_sequence,
		'entries'               => $first_batch,
		'actor_id'              => 9,
	)
);
free_library_source_scan_spool_rehearsal_success( $append_first, 'First 50-entry spool batch failed.' );
free_library_source_scan_spool_rehearsal_require( $append_first === $store->append_ordered_batch(
	array(
		'schema_version'        => 1,
		'spool_ref'             => $main_ref,
		'revision'              => $manifest_revision,
		'manifest_fingerprint'  => $manifest_fingerprint,
		'persisted_entry_count' => 0,
		'persisted_byte_count'  => 0,
		'sequence_fingerprint'  => $initial_sequence,
		'entries'               => $first_batch,
		'actor_id'              => 9,
	)
), 'First spool batch replay was not exact.' );
$append_second = $store->append_ordered_batch(
	array(
		'schema_version'        => 1,
		'spool_ref'             => $main_ref,
		'revision'              => (int) $append_first['spool']['revision'],
		'manifest_fingerprint'  => $manifest_fingerprint,
		'persisted_entry_count' => 50,
		'persisted_byte_count'  => 100,
		'sequence_fingerprint'  => $first_sequence,
		'entries'               => $second_batch,
		'actor_id'              => 9,
	)
);
free_library_source_scan_spool_rehearsal_success( $append_second, 'Second 50-entry spool batch failed.' );
$readback = $wpdb->get_results( $wpdb->prepare( "SELECT ordinal, entry_name, entry_fingerprint FROM {$tables['source_scan_spool_entries']} WHERE spool_id = (SELECT id FROM {$tables['source_scan_spools']} WHERE spool_uuid = %s) ORDER BY ordinal ASC", $main_uuid ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
free_library_source_scan_spool_rehearsal_require( is_array( $readback ) && 100 === count( $readback ), 'Real database did not retain all 100 spool entries.' );
foreach ( $readback as $offset => $row ) {
	free_library_source_scan_spool_rehearsal_require( (string) ( $offset + 1 ) === (string) $row['ordinal'] && $entries[ $offset ]['entry_name'] === $row['entry_name'] && $entries[ $offset ]['entry_fingerprint'] === $row['entry_fingerprint'], 'Binary-safe spool entry readback was not exact.' );
}

$ready = $store->mark_ready(
	array(
		'schema_version'              => 1,
		'spool_ref'                  => $main_ref,
		'revision'                   => (int) $append_second['spool']['revision'],
		'manifest_fingerprint'       => $manifest_fingerprint,
		'final_sequence_fingerprint' => $final_sequence,
		'actor_id'                   => 9,
	)
);
free_library_source_scan_spool_rehearsal_success( $ready, 'Main spool ready transition failed.' );
free_library_source_scan_spool_rehearsal_require( $ready === $store->mark_ready(
	array(
		'schema_version'              => 1,
		'spool_ref'                  => $main_ref,
		'revision'                   => (int) $append_second['spool']['revision'],
		'manifest_fingerprint'       => $manifest_fingerprint,
		'final_sequence_fingerprint' => $final_sequence,
		'actor_id'                   => 9,
	)
), 'Ready transition replay was not exact.' );
$ready_revision = (int) $ready['spool']['revision'];
for ( $after = 0; $after < 100; $after += 25 ) {
	$page = $store->load_page(
		array(
			'schema_version'        => 1,
			'spool_ref'             => $main_ref,
			'revision'              => $ready_revision,
			'manifest_fingerprint'  => $manifest_fingerprint,
			'after_ordinal'         => $after,
			'limit'                 => 25,
		)
	);
	free_library_source_scan_spool_rehearsal_success( $page, 'Ordered spool page read failed.' );
	free_library_source_scan_spool_rehearsal_require( 25 === count( $page['page']['entries'] ) && ( $after + 25 === (int) $page['page']['next_after_ordinal'] ) && ( $after + 25 === 100 ? true === $page['page']['complete'] : false === $page['page']['complete'] ), 'Ordered spool page sequence was not exact.' );
}

// Zero-entry manifests are valid and still carry a terminal audit header.
$zero_create = $create;
$zero_create['directory_fingerprint'] = hash( 'sha256', 'spool-directory/zero' );
$zero_create['directory_identity_fingerprint'] = hash( 'sha256', 'spool-directory-identity/zero' );
$zero_create['entry_quota'] = 1;
$zero_create['byte_quota'] = 1;
$zero_created = $store->create( $zero_create );
free_library_source_scan_spool_rehearsal_success( $zero_created, 'Zero-entry spool creation failed.' );
$zero_ref = (string) $zero_created['spool']['spool_ref'];
$zero_uuid = substr( $zero_ref, 9 );
$zero_base = array(
	'domain'                         => Free_Library_Source_Scan_Spool_Store::MANIFEST_DOMAIN,
	'spool_uuid'                     => $zero_uuid,
	'scan_id'                        => $session_id,
	'directory_fingerprint'          => $zero_create['directory_fingerprint'],
	'directory_identity_fingerprint' => $zero_create['directory_identity_fingerprint'],
	'producer_kind'                  => 'linux',
	'producer_contract_version'      => 1,
	'entry_quota'                    => 1,
	'byte_quota'                     => 1,
	'expected_entry_count'            => 0,
	'expected_byte_count'             => 0,
);
$zero_initial = hash( 'sha256', Free_Library_Source_Scan_Spool_Store::INITIAL_SEQUENCE_DOMAIN . "\0" . free_library_source_scan_spool_rehearsal_canonical_fingerprint( $zero_base ) );
$zero_manifest_material = $zero_base;
$zero_manifest_material['final_sequence_fingerprint'] = $zero_initial;
$zero_manifest = free_library_source_scan_spool_rehearsal_canonical_fingerprint( $zero_manifest_material );
$zero_prepared = $store->prepare_manifest( array( 'schema_version' => 1, 'spool_ref' => $zero_ref, 'revision' => 1, 'expected_entry_count' => 0, 'expected_byte_count' => 0 ) );
free_library_source_scan_spool_rehearsal_require( 'ok' === ( $zero_prepared['state'] ?? null ) && $zero_initial === ( $zero_prepared['manifest_seed']['initial_sequence_fingerprint'] ?? null ) && 0 === ( $zero_prepared['manifest_seed']['expected_entry_count'] ?? null ) && 0 === ( $zero_prepared['manifest_seed']['expected_byte_count'] ?? null ), 'Real database zero-entry manifest preparation was not exact.' );
$zero_declared = $store->declare_manifest( array( 'schema_version' => 1, 'spool_ref' => $zero_ref, 'revision' => 1, 'expected_entry_count' => 0, 'expected_byte_count' => 0, 'final_sequence_fingerprint' => $zero_initial, 'actor_id' => 9 ) );
free_library_source_scan_spool_rehearsal_success( $zero_declared, 'Zero-entry manifest declaration failed.' );
$zero_ready = $store->mark_ready( array( 'schema_version' => 1, 'spool_ref' => $zero_ref, 'revision' => 2, 'manifest_fingerprint' => $zero_manifest, 'final_sequence_fingerprint' => $zero_initial, 'actor_id' => 9 ) );
free_library_source_scan_spool_rehearsal_success( $zero_ready, 'Zero-entry ready transition failed.' );
$zero_page = $store->load_page( array( 'schema_version' => 1, 'spool_ref' => $zero_ref, 'revision' => 3, 'manifest_fingerprint' => $zero_manifest, 'after_ordinal' => 0, 'limit' => 100 ) );
free_library_source_scan_spool_rehearsal_success( $zero_page, 'Zero-entry page read failed.' );
free_library_source_scan_spool_rehearsal_require( 0 === count( $zero_page['page']['entries'] ) && true === $zero_page['page']['complete'], 'Zero-entry spool did not report a complete empty page.' );

// Keep a building and a declared-but-partial spool for drift and cleanup.
$building_create = $create;
$building_create['directory_fingerprint'] = hash( 'sha256', 'spool-directory/building' );
$building_create['directory_identity_fingerprint'] = hash( 'sha256', 'spool-directory-identity/building' );
$building_created = $store->create( $building_create );
free_library_source_scan_spool_rehearsal_success( $building_created, 'Building spool creation failed.' );
$building_ref = (string) $building_created['spool']['spool_ref'];
$partial_create = $create;
$partial_create['directory_fingerprint'] = hash( 'sha256', 'spool-directory/partial' );
$partial_create['directory_identity_fingerprint'] = hash( 'sha256', 'spool-directory-identity/partial' );
$partial_created = $store->create( $partial_create );
free_library_source_scan_spool_rehearsal_success( $partial_created, 'Partial spool creation failed.' );
$partial_ref = (string) $partial_created['spool']['spool_ref'];
$partial_uuid = substr( $partial_ref, 9 );
$partial_final = hash( 'sha256', 'disposable-partial-final-sequence' );
$partial_base = array(
	'domain'                         => Free_Library_Source_Scan_Spool_Store::MANIFEST_DOMAIN,
	'spool_uuid'                     => $partial_uuid,
	'scan_id'                        => $session_id,
	'directory_fingerprint'          => $partial_create['directory_fingerprint'],
	'directory_identity_fingerprint' => $partial_create['directory_identity_fingerprint'],
	'producer_kind'                  => 'linux',
	'producer_contract_version'      => 1,
	'entry_quota'                    => 100,
	'byte_quota'                     => 1000,
	'expected_entry_count'            => 1,
	'expected_byte_count'             => 2,
);
$partial_manifest_material = $partial_base;
$partial_manifest_material['final_sequence_fingerprint'] = $partial_final;
$partial_manifest = free_library_source_scan_spool_rehearsal_canonical_fingerprint( $partial_manifest_material );
$partial_declared = $store->declare_manifest( array( 'schema_version' => 1, 'spool_ref' => $partial_ref, 'revision' => 1, 'expected_entry_count' => 1, 'expected_byte_count' => 2, 'final_sequence_fingerprint' => $partial_final, 'actor_id' => 9 ) );
free_library_source_scan_spool_rehearsal_success( $partial_declared, 'Partial spool manifest declaration failed.' );

$session_drift = $wpdb->query( $wpdb->prepare( "UPDATE {$tables['source_scan_sessions']} SET lifecycle_state = 'completed' WHERE id = %d", $session_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
free_library_source_scan_spool_rehearsal_require( 1 === $session_drift, 'Could not stage disposable session drift.' );
$session_blocked = $store->load_page( array( 'schema_version' => 1, 'spool_ref' => $main_ref, 'revision' => $ready_revision, 'manifest_fingerprint' => $manifest_fingerprint, 'after_ordinal' => 0, 'limit' => 1 ) );
free_library_source_scan_spool_rehearsal_require( 'conflict' === ( $session_blocked['state'] ?? null ), 'Session drift did not block spool page authority.' );
$session_restored = $wpdb->query( $wpdb->prepare( "UPDATE {$tables['source_scan_sessions']} SET lifecycle_state = 'active' WHERE id = %d", $session_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
free_library_source_scan_spool_rehearsal_require( 1 === $session_restored, 'Could not restore disposable session authority.' );
$source_drift = $wpdb->query( $wpdb->prepare( "UPDATE {$tables['catalogue_sources']} SET configuration_generation = 2 WHERE id = %d", $source_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
free_library_source_scan_spool_rehearsal_require( 1 === $source_drift, 'Could not stage disposable source-generation drift.' );
$source_blocked = $store->load_page( array( 'schema_version' => 1, 'spool_ref' => $main_ref, 'revision' => $ready_revision, 'manifest_fingerprint' => $manifest_fingerprint, 'after_ordinal' => 0, 'limit' => 1 ) );
free_library_source_scan_spool_rehearsal_require( 'conflict' === ( $source_blocked['state'] ?? null ), 'Source-generation drift did not block spool page authority.' );
$prepare_authority_blocked = $store->prepare_manifest( array( 'schema_version' => 1, 'spool_ref' => $building_ref, 'revision' => 1, 'expected_entry_count' => 0, 'expected_byte_count' => 0 ) );
free_library_source_scan_spool_rehearsal_require( 'conflict' === ( $prepare_authority_blocked['state'] ?? null ) && 'conflict' === ( $prepare_authority_blocked['reason_code'] ?? null ), 'Source-generation drift did not block read-only manifest preparation authority.' );
$authority_blocked = $store->declare_manifest( array( 'schema_version' => 1, 'spool_ref' => $building_ref, 'revision' => 1, 'expected_entry_count' => 0, 'expected_byte_count' => 0, 'final_sequence_fingerprint' => hash( 'sha256', 'invalid-for-building-authority-probe' ), 'actor_id' => 9 ) );
free_library_source_scan_spool_rehearsal_require( 'conflict' === ( $authority_blocked['state'] ?? null ), 'Source-generation drift did not block producer authority.' );

$main_terminal = $store->terminalize( array( 'schema_version' => 1, 'spool_ref' => $main_ref, 'revision' => $ready_revision, 'actor_id' => 9 ) );
free_library_source_scan_spool_rehearsal_success( $main_terminal, 'Main spool terminalization failed under source drift.' );
$main_purging_revision = (int) $main_terminal['spool']['revision'];
$building_terminal = $store->terminalize( array( 'schema_version' => 1, 'spool_ref' => $building_ref, 'revision' => 1, 'actor_id' => 9 ) );
free_library_source_scan_spool_rehearsal_success( $building_terminal, 'Building spool terminalization failed under source drift.' );
$partial_terminal = $store->terminalize( array( 'schema_version' => 1, 'spool_ref' => $partial_ref, 'revision' => 2, 'actor_id' => 9 ) );
free_library_source_scan_spool_rehearsal_success( $partial_terminal, 'Partial spool terminalization failed under source drift.' );
$zero_terminal = $store->terminalize( array( 'schema_version' => 1, 'spool_ref' => $zero_ref, 'revision' => 3, 'actor_id' => 9 ) );
free_library_source_scan_spool_rehearsal_success( $zero_terminal, 'Zero-entry spool terminalization failed under source drift.' );

// Exercise bounded multi-batch cleanup, exact replay, empty cleanup, and the
// final invariant: all entries are gone while immutable/audit headers remain.
$main_plan_one = $store->prepare_cleanup( array( 'schema_version' => 1, 'spool_ref' => $main_ref, 'revision' => $main_purging_revision, 'limit' => 37 ) );
free_library_source_scan_spool_rehearsal_success( $main_plan_one, 'First bounded cleanup plan failed.' );
free_library_source_scan_spool_rehearsal_require( 37 === (int) $main_plan_one['page']['entry_count'] && 1 === (int) $main_plan_one['page']['first_ordinal'] && 37 === (int) $main_plan_one['page']['last_ordinal'], 'First cleanup plan was not the exact ordered prefix.' );
$main_cleanup_one_request = array( 'schema_version' => 1, 'spool_ref' => $main_ref, 'revision' => $main_purging_revision, 'cleanup_plan' => $main_plan_one['page'], 'actor_id' => 9 );
$main_cleanup_one = $store->cleanup( $main_cleanup_one_request );
free_library_source_scan_spool_rehearsal_success( $main_cleanup_one, 'First bounded cleanup batch failed.' );
free_library_source_scan_spool_rehearsal_require( $main_cleanup_one === $store->cleanup( $main_cleanup_one_request ), 'First cleanup replay was not exact.' );
$main_plan_two = $store->prepare_cleanup( array( 'schema_version' => 1, 'spool_ref' => $main_ref, 'revision' => $main_purging_revision + 1, 'limit' => 37 ) );
free_library_source_scan_spool_rehearsal_require( 'ok' === ( $main_plan_two['state'] ?? null ) && 38 === (int) $main_plan_two['page']['first_ordinal'] && 74 === (int) $main_plan_two['page']['last_ordinal'], 'Second cleanup plan was not the exact ordered prefix.' );
$main_cleanup_two = $store->cleanup( array( 'schema_version' => 1, 'spool_ref' => $main_ref, 'revision' => $main_purging_revision + 1, 'cleanup_plan' => $main_plan_two['page'], 'actor_id' => 9 ) );
free_library_source_scan_spool_rehearsal_success( $main_cleanup_two, 'Second bounded cleanup batch failed.' );
$main_plan_three = $store->prepare_cleanup( array( 'schema_version' => 1, 'spool_ref' => $main_ref, 'revision' => $main_purging_revision + 2, 'limit' => 100 ) );
free_library_source_scan_spool_rehearsal_require( 'ok' === ( $main_plan_three['state'] ?? null ) && 26 === (int) $main_plan_three['page']['entry_count'] && 75 === (int) $main_plan_three['page']['first_ordinal'] && 100 === (int) $main_plan_three['page']['last_ordinal'], 'Final cleanup plan did not cover the remaining entries.' );
$main_cleanup_three_request = array( 'schema_version' => 1, 'spool_ref' => $main_ref, 'revision' => $main_purging_revision + 2, 'cleanup_plan' => $main_plan_three['page'], 'actor_id' => 9 );
$main_cleanup_three = $store->cleanup( $main_cleanup_three_request );
free_library_source_scan_spool_rehearsal_success( $main_cleanup_three, 'Final bounded cleanup batch failed.' );
free_library_source_scan_spool_rehearsal_require( $main_cleanup_three === $store->cleanup( $main_cleanup_three_request ), 'Final cleanup replay was not exact.' );

$empty_cleanup_cases = array(
	array( 'ref' => $zero_ref, 'revision' => 4 ),
	array( 'ref' => $building_ref, 'revision' => 2 ),
	array( 'ref' => $partial_ref, 'revision' => 3 ),
);
foreach ( $empty_cleanup_cases as $case ) {
	$plan = $store->prepare_cleanup( array( 'schema_version' => 1, 'spool_ref' => $case['ref'], 'revision' => $case['revision'], 'limit' => 100 ) );
	free_library_source_scan_spool_rehearsal_success( $plan, 'Empty/partial cleanup plan failed.' );
	free_library_source_scan_spool_rehearsal_require( 0 === (int) $plan['page']['entry_count'] && null === $plan['page']['first_ordinal'] && null === $plan['page']['last_ordinal'], 'Empty/partial cleanup plan was not empty.' );
	$request = array( 'schema_version' => 1, 'spool_ref' => $case['ref'], 'revision' => $case['revision'], 'cleanup_plan' => $plan['page'], 'actor_id' => 9 );
	$cleaned = $store->cleanup( $request );
	free_library_source_scan_spool_rehearsal_success( $cleaned, 'Empty/partial cleanup failed.' );
	free_library_source_scan_spool_rehearsal_require( $cleaned === $store->cleanup( $request ), 'Empty/partial cleanup replay was not exact.' );
}

$source_restored = $wpdb->query( $wpdb->prepare( "UPDATE {$tables['catalogue_sources']} SET configuration_generation = 1 WHERE id = %d", $source_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
free_library_source_scan_spool_rehearsal_require( 1 === $source_restored, 'Could not restore disposable source generation.' );
$headers = $wpdb->get_results( $wpdb->prepare( "SELECT lifecycle_state, expected_entry_count, persisted_entry_count, manifest_fingerprint FROM {$tables['source_scan_spools']} WHERE scan_id = %d ORDER BY id ASC", $session_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
$entries_remaining = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['source_scan_spool_entries']} WHERE spool_id IN (SELECT id FROM {$tables['source_scan_spools']} WHERE scan_id = %d)", $session_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
free_library_source_scan_spool_rehearsal_require( is_array( $headers ) && 4 === count( $headers ) && 0 === $entries_remaining, 'Spool cleanup did not leave four audit headers and zero entry rows.' );
foreach ( $headers as $offset => $header ) {
	$manifest_retained = 2 !== $offset;
	free_library_source_scan_spool_rehearsal_require( 'purged' === $header['lifecycle_state'] && 0 === (int) $header['persisted_entry_count'] && $manifest_retained === ( null !== $header['manifest_fingerprint'] ), 'Purged spool header lost its audit state.' );
}

WP_CLI::log( 'Concrete source-scan spool real-database rehearsal passed (read-only manifest seed, 100 binary-safe entries, drift guards, replayed cleanup, headers=4, entries=0).' );
