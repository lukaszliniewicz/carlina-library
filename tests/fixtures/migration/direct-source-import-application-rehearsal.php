<?php

/**
 * Disposable real-database rehearsal for direct source-object application.
 *
 * This fixture deliberately stops at the SQL/application boundary. It seeds
 * one complete reviewed source observation, runs the real application journal
 * and direct-proof store on the same WPDB connection, and never resolves a
 * registry, stats a source path, or opens source bytes.
 */

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	throw new RuntimeException( 'Direct source-import application rehearsal requires disposable WP-CLI.' );
}

function free_library_direct_source_import_application_rehearsal_require( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

/** @param array<string,mixed> $value */
function free_library_direct_source_import_application_rehearsal_fingerprint( array $value ): string {
	$encoded = Free_Library_Source_Canonical_JSON::encode( $value );
	free_library_direct_source_import_application_rehearsal_require( 'accepted' === ( $encoded['state'] ?? null ) && is_string( $encoded['fingerprint'] ?? null ), 'Rehearsal material was not canonical.' );
	return (string) $encoded['fingerprint'];
}

/**
 * Build one canonical source object preimage.
 *
 * @return array{row:array<string,mixed>,entry_fingerprint:string,evidence_fingerprint:string}
 */
function free_library_direct_source_import_application_rehearsal_object( string $source_uuid, string $object_uuid, string $locator, int $size, string $etag, string $timestamp ): array {
	$identity = array(
		'identity_kind'  => 'source_locator',
		'locator_ref'    => $locator,
		'schema_version' => 1,
		'source_id'      => $source_uuid,
	);
	$identity_fingerprint = free_library_direct_source_import_application_rehearsal_fingerprint( $identity );
	$evidence             = array(
		'source_uuid'                     => $source_uuid,
		'source_configuration_generation' => 1,
		'identity_kind'                   => 'source_locator',
		'identity_fingerprint'            => $identity_fingerprint,
		'source_locator'                  => $locator,
		'locator_fingerprint'             => hash( 'sha256', $locator ),
		'availability'                    => 'available',
		'display_name'                    => basename( $locator ),
		'media_type'                      => 'application/pdf',
		'size_bytes'                      => $size,
		'modified_at'                     => null,
		'etag_fingerprint'                => $etag,
		'checksum_algorithm'              => null,
		'checksum_fingerprint'            => null,
	);
	return array(
		'row' => array(
			'object_uuid'                     => $object_uuid,
			'source_id'                       => null,
			'source_configuration_generation' => 1,
			'identity_kind'                   => 'source_locator',
			'identity_fingerprint'            => $identity_fingerprint,
			'locator_ref'                     => $locator,
			'locator_fingerprint'              => hash( 'sha256', $locator ),
			'observation_revision'             => 1,
			'observation_state'                => 'available',
			'display_name'                    => basename( $locator ),
			'media_type'                      => 'application/pdf',
			'size_bytes'                      => $size,
			'modified_at'                     => null,
			'etag_fingerprint'                => $etag,
			'checksum_algorithm'              => null,
			'checksum_fingerprint'            => null,
			'first_observed_at'               => $timestamp,
			'last_observed_at'                => $timestamp,
			'created_at'                      => $timestamp,
			'updated_at'                      => $timestamp,
		),
		'entry_fingerprint'    => hash( 'sha256', "free-library/source-scan-entry/v1\0{$object_uuid}" ),
		'evidence_fingerprint' => free_library_direct_source_import_application_rehearsal_fingerprint( $evidence ),
	);
}

/** @return array<string,mixed> */
function free_library_direct_source_import_application_rehearsal_policy( int $actor, int $item, int $version, string $kind ): array {
	$decision = array(
		'schema_version' => 1,
		'allowed'       => true,
		'operation'     => Free_Library_Catalogue_Import_Policy_Contract::OPERATION,
		'subject'       => array( 'kind' => 'item_version', 'item_id' => $item, 'item_version_id' => $version ),
		'principal'     => array( 'kind' => 'wp_user', 'user_id' => $actor ),
		'factors'       => array( 'projection_kind' => $kind, 'policy_fingerprint' => str_repeat( '0', 64 ) ),
		'reason'        => array( 'code' => 'allowed' ),
		'credential'    => array( 'kind' => 'none' ),
		'cache'         => array( 'cacheable' => false ),
		'authority'     => Free_Library_Catalogue_Import_Policy_Contract::AUTHORITY,
	);
	$decision['factors']['policy_fingerprint'] = Free_Library_Catalogue_Import_Policy_Contract::policy_fingerprint( $decision );
	free_library_direct_source_import_application_rehearsal_require( is_string( $decision['factors']['policy_fingerprint'] ), 'Rehearsal policy fingerprint was not derived.' );
	free_library_direct_source_import_application_rehearsal_require( null !== Free_Library_Catalogue_Import_Policy_Contract::validate_decision( $decision ), 'Rehearsal policy decision was not canonical.' );
	return $decision;
}

/** @return array{item_id:int,version_id:int} */
function free_library_direct_source_import_application_rehearsal_target( wpdb $wpdb, string $items, string $versions, string $slug, string $timestamp ): array {
	free_library_direct_source_import_application_rehearsal_require( 1 === $wpdb->insert( $items, array(
		'parent_id'     => 0,
		'title'         => 'Disposable direct application target',
		'slug'          => $slug,
		'author_id'     => 1,
		'status'        => 'publish',
		'date_created'  => $timestamp,
		'date_modified' => $timestamp,
		'lms_mode'      => 0,
		'extra_data'    => null,
	) ), "Could not seed target item {$slug}." );
	$item_id = (int) $wpdb->insert_id;
	free_library_direct_source_import_application_rehearsal_require( 0 < $item_id, "Target item {$slug} did not receive an id." );
	free_library_direct_source_import_application_rehearsal_require( 1 === $wpdb->insert( $versions, array(
		'item_id'          => $item_id,
		'file_type'        => 'pdf',
		'readiness_status' => 'ready',
	) ), "Could not seed target version {$slug}." );
	$version_id = (int) $wpdb->insert_id;
	free_library_direct_source_import_application_rehearsal_require( 0 < $version_id, "Target version {$slug} did not receive an id." );
	return array( 'item_id' => $item_id, 'version_id' => $version_id );
}

/** @return array<string,mixed>|null */
function free_library_direct_source_import_application_rehearsal_proof( wpdb $wpdb, string $table, string $binding_uuid ): ?array {
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, binding_uuid, proof_contract_version, binding_revision, binding_fingerprint, source_object_uuid, source_configuration_generation, source_object_observation_revision, expected_size_bytes, expected_etag_fingerprint, admission_fingerprint, proof_fingerprint, created_by, created_at FROM {$table} WHERE binding_uuid = %s LIMIT 1", $binding_uuid ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is from the verified descriptor.
	return is_array( $row ) ? $row : null;
}

/** @param array<string,mixed> $row */
function free_library_direct_source_import_application_rehearsal_restore_proof( wpdb $wpdb, string $table, array $row ): void {
	free_library_direct_source_import_application_rehearsal_require( 1 === $wpdb->insert( $table, array(
		'binding_uuid'                         => $row['binding_uuid'],
		'proof_contract_version'               => $row['proof_contract_version'],
		'binding_revision'                     => $row['binding_revision'],
		'binding_fingerprint'                  => $row['binding_fingerprint'],
		'source_object_uuid'                   => $row['source_object_uuid'],
		'source_configuration_generation'      => $row['source_configuration_generation'],
		'source_object_observation_revision'   => $row['source_object_observation_revision'],
		'expected_size_bytes'                  => $row['expected_size_bytes'],
		'expected_etag_fingerprint'            => $row['expected_etag_fingerprint'],
		'admission_fingerprint'                => $row['admission_fingerprint'],
		'proof_fingerprint'                    => $row['proof_fingerprint'],
		'created_by'                           => $row['created_by'],
		'created_at'                           => $row['created_at'],
	) ), 'Could not restore the exact proof snapshot for the tamper test.' );
}

function rehearse_direct_source_import_application(): void {
	global $wpdb;

	$tables = Free_Library_Source_Boundary_Storage::table_names();
	free_library_direct_source_import_application_rehearsal_require( is_array( $tables ) && 28 === count( $tables ), 'Direct application rehearsal requires the exact twenty-eight-table descriptor.' );
	$schema = Free_Library_Source_Boundary_Migration::verify();
	free_library_direct_source_import_application_rehearsal_require( is_array( $schema ) && true === ( $schema['verified'] ?? false ) && 12 === (int) ( $schema['schema_version'] ?? 0 ) && 'ready' === ( $schema['schema_state'] ?? null ), 'Direct application rehearsal requires verified schema-v12 readiness.' );
	free_library_direct_source_import_application_rehearsal_require( class_exists( 'Free_Library_Source_Import_Application_Journal' ) && class_exists( 'Free_Library_Direct_Source_Delivery_Proof_Store' ), 'Packaged direct application classes are not loaded.' );

	$timestamp       = '2026-08-28 14:00:00';
	$actor           = 1;
	$source_uuid     = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa1';
	$object_uuid     = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa2';
	$analysis_uuid   = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa3';
	$review_uuid     = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa4';
	$app_uuid        = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa5';
	$binding_uuid    = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa6';
	$config_ref      = 'cfg_v1_direct_app_rehearsal';
	$scan_ref        = 'scan_v1_direct_app_realdb_20260828';
	$scan_fingerprint = hash( 'sha256', $scan_ref );
	$analysis_policy = hash( 'sha256', 'direct-application-analysis-policy-v1' );
	$locator         = 'direct-application/reader.pdf';
	$size            = 42;
	$etag            = hash( 'sha256', 'direct-application-etag-v1' );

	$payload = Free_Library_Source_Canonical_JSON::encode( array( 'mount_alias' => 'direct-application-rehearsal' ) );
	free_library_direct_source_import_application_rehearsal_require( 'accepted' === ( $payload['state'] ?? null ), 'Source configuration payload was not canonical.' );
	free_library_direct_source_import_application_rehearsal_require( 1 === $wpdb->insert( $tables['source_configurations'], array(
		'configuration_ref'            => $config_ref,
		'source_uuid'                  => $source_uuid,
		'source_type'                 => 'local_mount',
		'configuration_schema_version' => 1,
		'configuration_generation'     => 1,
		'payload'                      => $payload['payload'],
		'payload_fingerprint'          => $payload['fingerprint'],
		'created_by'                   => $actor,
		'created_at'                   => $timestamp,
	) ), 'Could not seed source configuration.' );

	free_library_direct_source_import_application_rehearsal_require( 1 === $wpdb->insert( $tables['catalogue_sources'], array(
		'source_uuid'              => $source_uuid,
		'source_type'              => 'local_mount',
		'label'                    => 'Disposable direct application source',
		'enabled'                  => 1,
		'configuration_ref'        => $config_ref,
		'credential_ref'           => null,
		'configuration_generation' => 1,
		'readiness_state'          => 'ready',
		'readiness_code'           => null,
		'cursor_ref'               => null,
		'cursor_fingerprint'       => null,
		'revision'                 => 1,
		'created_by'               => $actor,
		'updated_by'               => $actor,
		'created_at'               => $timestamp,
		'updated_at'               => $timestamp,
	) ), 'Could not seed source registration.' );
	$source_id = (int) $wpdb->insert_id;
	free_library_direct_source_import_application_rehearsal_require( 0 < $source_id, 'Source registration did not receive an id.' );

	$cursor = Free_Library_Source_Canonical_JSON::encode( array( 'schema_version' => 1, 'ordering' => 'bytewise-v1', 'frames' => array() ) );
	free_library_direct_source_import_application_rehearsal_require( 'accepted' === ( $cursor['state'] ?? null ), 'Completed scan cursor was not canonical.' );
	free_library_direct_source_import_application_rehearsal_require( 1 === $wpdb->insert( $tables['source_scan_sessions'], array(
		'scan_ref'                        => $scan_ref,
		'scan_fingerprint'                => $scan_fingerprint,
		'source_id'                       => $source_id,
		'source_configuration_generation' => 1,
		'traversal_contract_version'      => 1,
		'traversal_policy_fingerprint'    => hash( 'sha256', 'direct-application-traversal-policy-v1' ),
		'lifecycle_state'                 => 'completed',
		'revision'                        => 3,
		'cursor_state'                    => $cursor['payload'],
		'cursor_fingerprint'              => $cursor['fingerprint'],
		'examined_count'                  => 1,
		'observed_count'                  => 1,
		'finding_count'                   => 0,
		'created_by'                      => $actor,
		'updated_by'                      => $actor,
		'created_at'                      => $timestamp,
		'updated_at'                      => $timestamp,
		'completed_at'                    => $timestamp,
	) ), 'Could not seed completed scan session.' );
	$scan_id = (int) $wpdb->insert_id;
	free_library_direct_source_import_application_rehearsal_require( 0 < $scan_id, 'Completed scan session did not receive an id.' );

	$object = free_library_direct_source_import_application_rehearsal_object( $source_uuid, $object_uuid, $locator, $size, $etag, $timestamp );
	$object_row = $object['row'];
	$object_row['source_id'] = $source_id;
	free_library_direct_source_import_application_rehearsal_require( 1 === $wpdb->insert( $tables['source_objects'], $object_row ), 'Could not seed source object.' );
	$object_id = (int) $wpdb->insert_id;
	free_library_direct_source_import_application_rehearsal_require( 0 < $object_id, 'Source object did not receive an id.' );
	free_library_direct_source_import_application_rehearsal_require( 1 === $wpdb->insert( $tables['source_scan_entries'], array(
		'scan_id'                         => $scan_id,
		'entry_fingerprint'               => $object['entry_fingerprint'],
		'source_object_id'                => $object_id,
		'source_object_observation_revision' => 1,
		'entry_state'                     => 'observed',
		'evidence_fingerprint'            => $object['evidence_fingerprint'],
		'reason_code'                     => null,
		'created_at'                      => $timestamp,
	) ), 'Could not seed observed scan entry.' );
	$scan_entry_id = (int) $wpdb->insert_id;

	$analysis_document = array(
		'analysis_state'                  => 'complete',
		'reason_code'                     => 'accepted',
		'detected_media_type'             => 'application/pdf',
		'classifier_kind'                 => 'signature',
		'classifier_version'              => 1,
		'sniffed_bytes'                  => $size,
		'hashed_bytes'                    => $size,
		'metadata_status'                 => 'not_attempted',
		'content_fingerprint_kind'        => 'hmac_sha256_installation_v1',
		'content_fingerprint_key_version' => 1,
		'content_fingerprint'             => hash( 'sha256', 'direct-application-blinded-content-v1' ),
	);
	$analysis_store = new Free_Library_Source_Scan_Analysis_Store( $wpdb, $wpdb->prefix, array( 'Free_Library_Source_Boundary_Migration', 'verify' ), static function () use ( $analysis_uuid ): string { return $analysis_uuid; }, static function () use ( $timestamp ): string { return $timestamp; } );
	$analysis_result = $analysis_store->record( array(
		'schema_version'                 => 1,
		'scan_ref'                       => $scan_ref,
		'entry_fingerprint'              => $object['entry_fingerprint'],
		'analysis_contract_version'      => 1,
		'analysis_policy_fingerprint'    => $analysis_policy,
		'analysis'                       => $analysis_document,
		'actor'                          => $actor,
	) );
	free_library_direct_source_import_application_rehearsal_require( 'ok' === ( $analysis_result['state'] ?? null ), 'Could not persist source analysis evidence: ' . serialize( $analysis_result ) );

	$review_journal = new Free_Library_Source_Import_Review_Journal( $wpdb, $wpdb->prefix, array( 'Free_Library_Source_Boundary_Migration', 'verify' ), static function () use ( $review_uuid ): string { return $review_uuid; }, static function () use ( $timestamp ): string { return $timestamp; } );
	$review_intent = array(
		'schema_version'                 => 1,
		'scan_ref'                       => $scan_ref,
		'analysis_contract_version'      => 1,
		'analysis_policy_fingerprint'    => $analysis_policy,
		'entries'                        => array( array( 'entry_fingerprint' => $object['entry_fingerprint'], 'disposition' => 'eligible_for_import', 'import_strategy' => 'bind_source_object' ) ),
		'actor'                          => $actor,
	);
	$review_result = $review_journal->create( $review_intent );
	free_library_direct_source_import_application_rehearsal_require( 'ok' === ( $review_result['state'] ?? null ) && is_array( $review_result['review'] ?? null ), 'Could not create reviewed direct source evidence: ' . serialize( $review_result ) );
	$review_ref = $review_result['review']['review_ref'] ?? null;
	free_library_direct_source_import_application_rehearsal_require( is_string( $review_ref ), 'Reviewed direct source evidence did not expose its opaque reference.' );

	$target = free_library_direct_source_import_application_rehearsal_target( $wpdb, $wpdb->prefix . 'free_library_items', $wpdb->prefix . 'free_library_item_versions', 'direct-application-target', $timestamp );
	$admission = Free_Library_Direct_Source_Admission_Contract::materialize_admission( array(
		'schema_version'                  => 1,
		'source_uuid'                     => $source_uuid,
		'source_type'                     => 'local_mount',
		'source_configuration_generation' => 1,
		'ownership_model'                 => 'externally_owned',
		'retention_responsibility'        => 'operator_retained',
		'read_only'                       => true,
		'direct_delivery'                => true,
		'library_delete_authority'        => false,
	) );
	free_library_direct_source_import_application_rehearsal_require( is_array( $admission ), 'Direct source admission was not canonical.' );

	$proof_store = new Free_Library_Direct_Source_Delivery_Proof_Store( $wpdb, $wpdb->prefix, array( 'Free_Library_Source_Boundary_Migration', 'verify' ), static function () use ( $timestamp ): string { return $timestamp; } );
	$application_uuids = array( $app_uuid, $binding_uuid );
	$policy_calls = 0;
	$policy = static function ( $authenticated_actor, array $subject ) use ( &$policy_calls ): array {
		$policy_calls++;
		return free_library_direct_source_import_application_rehearsal_policy( (int) $authenticated_actor, (int) $subject['item_id'], (int) $subject['item_version_id'], (string) $subject['projection_kind'] );
	};
	$application = new Free_Library_Source_Import_Application_Journal( $wpdb, $wpdb->prefix, array( 'Free_Library_Source_Boundary_Migration', 'verify' ), $review_journal, new Free_Library_Blob_Store_Registry(), $policy, static function () use ( &$application_uuids ): string { return (string) array_shift( $application_uuids ); }, static function () use ( $timestamp ): string { return $timestamp; }, $proof_store );
	$intent = array(
		'schema_version'         => 1,
		'review_ref'             => $review_ref,
		'review_revision'        => 1,
		'entry_fingerprint'      => $object['entry_fingerprint'],
		'target_item_id'         => $target['item_id'],
		'target_item_version_id' => $target['version_id'],
		'strategy'               => Free_Library_Source_Import_Application_Contract::BIND_SOURCE_OBJECT,
		'blob_store_alias'       => null,
		'actor'                  => $actor,
	);
	$prepare_command = array( 'schema_version' => 1, 'intent' => $intent, 'admission' => $admission );
	$before_applications = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['source_import_applications']}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is from the verified descriptor.
	$before_bindings = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['catalogue_asset_bindings']}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is from the verified descriptor.
	$before_proofs = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['direct_source_delivery_proofs']}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is from the verified descriptor.
	$prepared = $application->prepare_direct( $prepare_command, $actor );
	free_library_direct_source_import_application_rehearsal_require( 'ok' === ( $prepared['state'] ?? null ) && 'accepted' === ( $prepared['reason_code'] ?? null ), 'Direct application was not prepared: ' . serialize( $prepared ) );
	$prepared_descriptor = $prepared['application'] ?? null;
	free_library_direct_source_import_application_rehearsal_require( Free_Library_Source_Import_Application_Journal_Contract::valid_descriptor( $prepared_descriptor ) && 'prepared' === $prepared_descriptor['lifecycle_state'] && 1 === $prepared_descriptor['revision'], 'Prepared direct application descriptor was not exact.' );
	free_library_direct_source_import_application_rehearsal_require( $before_applications + 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['source_import_applications']}" ) && $before_bindings === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['catalogue_asset_bindings']}" ) && $before_proofs === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['direct_source_delivery_proofs']}" ), 'Direct preparation changed binding or proof state.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixture table names are from the verified descriptor.

	$application_ref = (string) $prepared_descriptor['application_ref'];
	$probe_command = array( 'schema_version' => 1, 'application_ref' => $application_ref, 'expected_revision' => 1, 'admission' => $admission );
	$probe = $application->load_direct_probe_authority( $probe_command, $actor );
	free_library_direct_source_import_application_rehearsal_require( 'ok' === ( $probe['state'] ?? null ) && 'accepted' === ( $probe['reason_code'] ?? null ) && is_array( $probe['authority'] ?? null ), 'Prepared direct application authority probe failed: ' . serialize( $probe ) );
	$probe_authority = $probe['authority'];
	$receipt = array(
		'schema_version'                     => 1,
		'application_ref'                    => $application_ref,
		'expected_revision'                  => 1,
		'source_uuid'                        => $probe_authority['source_uuid'],
		'source_object_id'                   => $probe_authority['source_object_id'],
		'source_configuration_generation'    => $probe_authority['source_configuration_generation'],
		'source_object_observation_revision' => $probe_authority['source_object_observation_revision'],
		'expected_size_bytes'                => $probe_authority['expected_size_bytes'],
		'expected_etag_fingerprint'          => $probe_authority['expected_etag_fingerprint'],
		'admission'                          => $admission,
	);
	$finalized = $application->finalize_direct_binding( $receipt, $actor );
	free_library_direct_source_import_application_rehearsal_require( 'ok' === ( $finalized['state'] ?? null ) && 'accepted' === ( $finalized['reason_code'] ?? null ), 'Direct application finalization failed: ' . serialize( $finalized ) );
	$finalized_descriptor = $finalized['application'] ?? null;
	free_library_direct_source_import_application_rehearsal_require( Free_Library_Source_Import_Application_Journal_Contract::valid_descriptor( $finalized_descriptor ) && 'applied' === $finalized_descriptor['lifecycle_state'] && 2 === $finalized_descriptor['revision'], 'Applied direct application descriptor was not exact.' );
	free_library_direct_source_import_application_rehearsal_require( $before_applications + 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['source_import_applications']}" ) && $before_bindings + 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['catalogue_asset_bindings']}" ) && $before_proofs + 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['direct_source_delivery_proofs']}" ), 'Direct finalization did not create exactly one application, binding, and proof.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixture table names are from the verified descriptor.
	$persisted_binding = $wpdb->get_row( $wpdb->prepare( "SELECT binding_uuid, item_id, item_version_id, asset_kind, source_object_uuid, managed_blob_uuid, source_configuration_generation, binding_revision, binding_fingerprint, state, created_by, updated_by, created_at, updated_at FROM {$tables['catalogue_asset_bindings']} WHERE item_id = %d AND item_version_id = %d LIMIT 1", $target['item_id'], $target['version_id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is from the verified descriptor.
	free_library_direct_source_import_application_rehearsal_require( is_array( $persisted_binding ) && $binding_uuid === $persisted_binding['binding_uuid'], 'Direct finalization did not persist its canonical binding.' );
	$persisted_binding_uuid = (string) $persisted_binding['binding_uuid'];
	$persisted_proof = free_library_direct_source_import_application_rehearsal_proof( $wpdb, $tables['direct_source_delivery_proofs'], $persisted_binding_uuid );
	free_library_direct_source_import_application_rehearsal_require( is_array( $persisted_proof ), 'Direct finalization did not persist its canonical proof relation.' );

	$applied_probe = $application->load_direct_probe_authority( $probe_command, $actor );
	free_library_direct_source_import_application_rehearsal_require( 'ok' === ( $applied_probe['state'] ?? null ) && 'accepted' === ( $applied_probe['reason_code'] ?? null ) && is_array( $applied_probe['authority'] ?? null ), 'Applied direct application authority replay probe failed: ' . serialize( $applied_probe ) );
	$application_replay = $application->prepare_direct( $prepare_command, $actor );
	$probe_replay = $application->load_direct_probe_authority( $probe_command, $actor );
	$finalize_replay = $application->finalize_direct_binding( $receipt, $actor );
	free_library_direct_source_import_application_rehearsal_require( $application_replay === $finalized && $probe_replay === $applied_probe && $finalize_replay === $finalized, 'Exact direct prepare/probe/finalize replay was not byte-equivalent.' );
	free_library_direct_source_import_application_rehearsal_require( $before_applications + 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['source_import_applications']}" ) && $before_bindings + 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['catalogue_asset_bindings']}" ) && $before_proofs + 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['direct_source_delivery_proofs']}" ), 'Exact direct replay performed an unexpected write.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixture table names are from the verified descriptor.
	free_library_direct_source_import_application_rehearsal_require( $persisted_binding === $wpdb->get_row( $wpdb->prepare( "SELECT binding_uuid, item_id, item_version_id, asset_kind, source_object_uuid, managed_blob_uuid, source_configuration_generation, binding_revision, binding_fingerprint, state, created_by, updated_by, created_at, updated_at FROM {$tables['catalogue_asset_bindings']} WHERE binding_uuid = %s LIMIT 1", $persisted_binding_uuid ), ARRAY_A ) && $persisted_proof === free_library_direct_source_import_application_rehearsal_proof( $wpdb, $tables['direct_source_delivery_proofs'], $persisted_binding_uuid ), 'Exact direct replay changed canonical persisted rows.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names are from the verified descriptor.

	$missing_deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$tables['direct_source_delivery_proofs']} WHERE binding_uuid = %s", $persisted_binding_uuid ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is from the verified descriptor.
	free_library_direct_source_import_application_rehearsal_require( 1 === $missing_deleted && 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['direct_source_delivery_proofs']}" ), 'Could not stage the missing-proof replay case.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixture table name is from the verified descriptor.
	$missing_proof = $application->prepare_direct( $prepare_command, $actor );
	free_library_direct_source_import_application_rehearsal_require( 'conflict' === ( $missing_proof['state'] ?? null ) && 'conflict' === ( $missing_proof['reason_code'] ?? null ), 'Applied replay backfilled or ignored a missing proof.' );
	free_library_direct_source_import_application_rehearsal_require( $before_applications + 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['source_import_applications']}" ) && $before_bindings + 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['catalogue_asset_bindings']}" ), 'Missing-proof replay changed application or binding state.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixture table names are from the verified descriptor.
	free_library_direct_source_import_application_rehearsal_restore_proof( $wpdb, $tables['direct_source_delivery_proofs'], $persisted_proof );

	$proof_tampered = $wpdb->query( $wpdb->prepare( "UPDATE {$tables['direct_source_delivery_proofs']} SET proof_fingerprint = %s WHERE binding_uuid = %s", str_repeat( '0', 64 ), $persisted_binding_uuid ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is from the verified descriptor.
	free_library_direct_source_import_application_rehearsal_require( 1 === $proof_tampered, 'Could not stage the tampered-proof replay case.' );
	$tampered_proof = $application->finalize_direct_binding( $receipt, $actor );
	free_library_direct_source_import_application_rehearsal_require( 'conflict' === ( $tampered_proof['state'] ?? null ) && 'conflict' === ( $tampered_proof['reason_code'] ?? null ), 'Applied finalization accepted a tampered proof.' );
	free_library_direct_source_import_application_rehearsal_require( $before_applications + 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['source_import_applications']}" ) && $before_bindings + 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['catalogue_asset_bindings']}" ), 'Tampered-proof replay changed application or binding state.' );
	$tampered_deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$tables['direct_source_delivery_proofs']} WHERE binding_uuid = %s", $persisted_binding_uuid ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is from the verified descriptor.
	free_library_direct_source_import_application_rehearsal_require( 1 === $tampered_deleted, 'Could not clear the tampered proof snapshot.' );
	free_library_direct_source_import_application_rehearsal_restore_proof( $wpdb, $tables['direct_source_delivery_proofs'], $persisted_proof );

	free_library_direct_source_import_application_rehearsal_require( 3 <= $policy_calls, 'Direct application replay did not exercise the explicit policy boundary.' );
	WP_CLI::log( 'Concrete direct source-import application real-database rehearsal passed (schema-v12 operational readiness with retained review/analysis authority, prepared-to-applied binding and proof, exact zero-write replay, missing/tampered proof fail-closed recovery, and shared WPDB composition).' );
}

rehearse_direct_source_import_application();
