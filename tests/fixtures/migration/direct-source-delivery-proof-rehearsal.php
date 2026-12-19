<?php
/**
 * Disposable real-database rehearsal for P3-05c.6b direct-source proof.
 *
 * This fixture is intentionally small and self-contained.  It is run only
 * after the packaged plugin has been activated and the exact v9 source
 * boundary has been applied and verified in a disposable database.
 */

if ( ! defined( 'ABSPATH' ) ) {

	require_once '/var/www/html/wp-load.php';
}

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	throw new RuntimeException( 'Direct-source proof rehearsal requires disposable WP-CLI.' );
}

/**
 * Require one finite rehearsal assertion.
 *
 * @param bool   $condition Assertion value.
 * @param string $message   Bounded assertion label.
 */
function free_library_direct_source_proof_rehearsal_require( bool $condition, string $message ): void {
	if ( ! $condition ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Disposable CLI assertion text is a fixed fixture label.
		throw new RuntimeException( $message );
	}
}

/**
 * Seed one legacy catalogue target and return its identifiers.
 *
 * @return array{item_id:int,version_id:int}
 */
function free_library_direct_source_proof_rehearsal_target( wpdb $wpdb, string $items_table, string $versions_table, string $slug, string $timestamp ): array {
	free_library_direct_source_proof_rehearsal_require(
		1 === $wpdb->insert(
			$items_table,
			array(
				'title'        => 'Disposable direct-source proof target',
				'slug'         => $slug,
				'author_id'    => 1,
				'status'       => 'publish',
				'date_created' => $timestamp,
				'date_modified' => $timestamp,
			)
		),
		'Disposable catalogue item could not be seeded.'
	);
	$item_id = (int) $wpdb->insert_id;
	free_library_direct_source_proof_rehearsal_require( 0 < $item_id, 'Disposable catalogue item did not receive an id.' );

	free_library_direct_source_proof_rehearsal_require(
		1 === $wpdb->insert(
			$versions_table,
			array(
				'item_id'          => $item_id,
				'author_id'        => 1,
				'file_type'        => 'pdf',
				'source_type'      => 'local_file',
				'source_value'     => 'direct-proof-rehearsal',
				'variant_label'    => 'direct-source-proof',
				'readiness_status' => 'ready',
				'date_created'     => $timestamp,
			)
		),
		'Disposable catalogue version could not be seeded.'
	);
	$version_id = (int) $wpdb->insert_id;
	free_library_direct_source_proof_rehearsal_require( 0 < $version_id, 'Disposable catalogue version did not receive an id.' );

	return array(
		'item_id'    => $item_id,
		'version_id' => $version_id,
	);
}

/**
 * Insert one exact persisted binding.
 *
 * @param array<string,mixed> $binding Complete v1 binding.
 */
function free_library_direct_source_proof_rehearsal_insert_binding( wpdb $wpdb, string $table, array $binding, string $timestamp ): void {
	$inserted = $wpdb->insert(
		$table,
		array(
			'binding_uuid'                  => $binding['binding_id'],
			'item_id'                       => $binding['item_id'],
			'item_version_id'               => $binding['item_version_id'],
			'asset_kind'                    => $binding['asset_kind'],
			'source_object_uuid'            => $binding['source_object_id'],
			'managed_blob_uuid'             => $binding['managed_blob_id'],
			'source_configuration_generation' => $binding['source_configuration_generation'],
			'binding_revision'              => $binding['binding_revision'],
			'binding_fingerprint'           => $binding['binding_fingerprint'],
			'state'                         => $binding['state'],
			'created_by'                    => 1,
			'updated_by'                    => 1,
			'created_at'                    => $timestamp,
			'updated_at'                    => $timestamp,
		)
	);
	free_library_direct_source_proof_rehearsal_require( 1 === $inserted, 'Disposable catalogue binding could not be seeded.' );
}

/**
 * Read the proof row using a stable, exact key order.
 *
 * @return array<string,mixed>|null
 */
function free_library_direct_source_proof_rehearsal_read_proof( wpdb $wpdb, string $table, string $binding_id ): ?array {
	$sql = "SELECT id, binding_uuid, proof_contract_version, binding_revision, binding_fingerprint, source_object_uuid, source_configuration_generation, source_object_observation_revision, expected_size_bytes, expected_etag_fingerprint, admission_fingerprint, proof_fingerprint, created_by, created_at FROM {$table} WHERE binding_uuid = %s LIMIT 1"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable table name comes from the validated source-boundary descriptor.
	$row = $wpdb->get_row(
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Identifier-validated SQL is prepared immediately here with the binding UUID.
		$wpdb->prepare(
			$sql, // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Identifier-validated SQL is prepared immediately here with the binding UUID.
			$binding_id
		),
		ARRAY_A
	);
	return is_array( $row ) ? $row : null;
}

/**
 * Run the direct-source proof rehearsal.
 */
function rehearse_direct_source_delivery_proof(): void {
	global $wpdb;

	$tables = Free_Library_Source_Boundary_Storage::table_names();
	free_library_direct_source_proof_rehearsal_require( is_array( $tables ) && 21 === count( $tables ), 'Direct-source proof rehearsal requires the exact twenty-one-table descriptor.' );
	$schema = Free_Library_Source_Boundary_Migration::verify();
	free_library_direct_source_proof_rehearsal_require(
		is_array( $schema )
		&& true === ( $schema['verified'] ?? false )
		&& 11 === (int) ( $schema['schema_version'] ?? 0 )
		&& 'ready' === ( $schema['schema_state'] ?? null ),
		'Direct-source proof rehearsal requires verified schema-v11 readiness.'
	);

	$database       = Free_Library_Database::instance();
	$items_table    = $database->get_table_name( 'items' );
	$versions_table = $database->get_table_name( 'item_versions' );
	free_library_direct_source_proof_rehearsal_require( is_string( $items_table ) && is_string( $versions_table ), 'Legacy catalogue table names are unavailable.' );

	$timestamp  = '2026-08-28 12:00:00';
	$source_id  = '99999999-9999-4999-8999-999999999901';
	$object_id  = '99999999-9999-4999-8999-999999999902';
	$proof_bind = '99999999-9999-4999-8999-999999999903';
	$legacy_bind = '99999999-9999-4999-8999-999999999904';
	$config_ref = 'cfg_v1_direct_proof_rehearsal';
	$generation = 1;
	$actor      = 1;
	$size       = 42;
	$etag       = hash( 'sha256', 'direct-source-proof-etag' );

	$existing_source = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['catalogue_sources']} WHERE source_uuid = %s", $source_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable table name comes from the validated descriptor.
	$existing_object = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['source_objects']} WHERE object_uuid = %s", $object_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable table name comes from the validated descriptor.
	$existing_config = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['source_configurations']} WHERE configuration_ref = %s", $config_ref ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable table name comes from the validated descriptor.
	$existing_bindings = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['catalogue_asset_bindings']} WHERE binding_uuid IN (%s, %s)", $proof_bind, $legacy_bind ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable table name comes from the validated descriptor.
	free_library_direct_source_proof_rehearsal_require( 0 === (int) $existing_source && 0 === (int) $existing_object && 0 === (int) $existing_config && 0 === (int) $existing_bindings, 'Disposable direct-source proof identifiers were already present.' );

	$config_payload = Free_Library_Source_Canonical_JSON::encode( array( 'mount_alias' => 'direct-proof-rehearsal' ) );
	free_library_direct_source_proof_rehearsal_require( 'accepted' === ( $config_payload['state'] ?? null ), 'Disposable source configuration was not canonical.' );
	free_library_direct_source_proof_rehearsal_require(
		1 === $wpdb->insert(
			$tables['source_configurations'],
			array(
				'configuration_ref'           => $config_ref,
				'source_uuid'                 => $source_id,
				'source_type'                 => 'local_mount',
				'configuration_schema_version' => 1,
				'configuration_generation'     => $generation,
				'payload'                     => $config_payload['payload'],
				'payload_fingerprint'         => $config_payload['fingerprint'],
				'created_by'                  => $actor,
				'created_at'                  => $timestamp,
			)
		),
		'Disposable source configuration could not be seeded.'
	);

	free_library_direct_source_proof_rehearsal_require(
		1 === $wpdb->insert(
			$tables['catalogue_sources'],
			array(
				'source_uuid'              => $source_id,
				'source_type'              => 'local_mount',
				'label'                    => 'Disposable direct-source proof source',
				'enabled'                  => 1,
				'configuration_ref'        => $config_ref,
				'credential_ref'           => null,
				'configuration_generation' => $generation,
				'readiness_state'          => 'ready',
				'readiness_code'           => null,
				'cursor_ref'               => null,
				'cursor_fingerprint'       => null,
				'revision'                 => 1,
				'created_by'               => $actor,
				'updated_by'               => $actor,
				'created_at'               => $timestamp,
				'updated_at'               => $timestamp,
			)
		),
		'Disposable source could not be seeded.'
	);
	$source_numeric_id = (int) $wpdb->insert_id;
	free_library_direct_source_proof_rehearsal_require( 0 < $source_numeric_id, 'Disposable source did not receive an id.' );

	free_library_direct_source_proof_rehearsal_require(
		1 === $wpdb->insert(
			$tables['source_objects'],
			array(
				'object_uuid'                    => $object_id,
				'source_id'                      => $source_numeric_id,
				'source_configuration_generation' => $generation,
				'identity_kind'                  => 'source_locator',
				'identity_fingerprint'           => hash( 'sha256', 'direct-source-proof-identity' ),
				'locator_ref'                    => 'loc_v1_direct_source_proof_rehearsal',
				'locator_fingerprint'            => hash( 'sha256', 'direct-source-proof-locator' ),
				'observation_revision'            => 1,
				'observation_state'               => 'available',
				'display_name'                   => 'Disposable direct-source proof object',
				'media_type'                     => 'application/pdf',
				'size_bytes'                     => $size,
				'modified_at'                    => null,
				'etag_fingerprint'               => $etag,
				'checksum_algorithm'             => null,
				'checksum_fingerprint'           => null,
				'first_observed_at'               => $timestamp,
				'last_observed_at'                => $timestamp,
				'created_at'                     => $timestamp,
				'updated_at'                     => $timestamp,
			)
		),
		'Disposable source object could not be seeded.'
	);

	$proof_target  = free_library_direct_source_proof_rehearsal_target( $wpdb, $items_table, $versions_table, 'direct-source-proof-target', $timestamp );
	$legacy_target = free_library_direct_source_proof_rehearsal_target( $wpdb, $items_table, $versions_table, 'direct-source-proof-legacy-target', $timestamp );
	$binding_material = array(
		'schema_version'                  => 1,
		'binding_id'                      => $proof_bind,
		'binding_revision'                => 1,
		'item_id'                         => $proof_target['item_id'],
		'item_version_id'                 => $proof_target['version_id'],
		'asset_kind'                      => 'source_object',
		'source_object_id'                => $object_id,
		'managed_blob_id'                 => null,
		'source_configuration_generation' => $generation,
		'state'                           => 'active',
	);
	$legacy_binding_material = $binding_material;
	$legacy_binding_material['binding_id'] = $legacy_bind;
	$legacy_binding_material['item_id'] = $legacy_target['item_id'];
	$legacy_binding_material['item_version_id'] = $legacy_target['version_id'];
	$proof_binding = Free_Library_Catalogue_Asset_Binding_Contract::materialize_binding( $binding_material );
	$legacy_binding = Free_Library_Catalogue_Asset_Binding_Contract::materialize_binding( $legacy_binding_material );
	free_library_direct_source_proof_rehearsal_require( is_array( $proof_binding ) && is_array( $legacy_binding ), 'Disposable binding material was not accepted.' );
	free_library_direct_source_proof_rehearsal_insert_binding( $wpdb, $tables['catalogue_asset_bindings'], $proof_binding, $timestamp );
	free_library_direct_source_proof_rehearsal_insert_binding( $wpdb, $tables['catalogue_asset_bindings'], $legacy_binding, $timestamp );

	$admission_material = array(
		'schema_version'                  => 1,
		'source_uuid'                     => $source_id,
		'source_type'                     => 'local_mount',
		'source_configuration_generation' => $generation,
		'ownership_model'                 => 'externally_owned',
		'retention_responsibility'        => 'operator_retained',
		'read_only'                       => true,
		'direct_delivery'                => true,
		'library_delete_authority'        => false,
	);
	$admission = Free_Library_Direct_Source_Admission_Contract::materialize_admission( $admission_material );
	free_library_direct_source_proof_rehearsal_require( is_array( $admission ), 'Disposable direct-source admission was not canonical.' );

	$store = new Free_Library_Direct_Source_Delivery_Proof_Store(
		$wpdb,
		$wpdb->prefix,
		array( 'Free_Library_Source_Boundary_Migration', 'verify' ),
		static function (): string {
			return '2026-08-28 12:01:00';
		}
	);
	$command = array(
		'schema_version'                    => 1,
		'binding_id'                        => $proof_bind,
		'binding_revision'                  => 1,
		'binding_fingerprint'               => $proof_binding['binding_fingerprint'],
		'source_object_id'                  => $object_id,
		'source_configuration_generation'   => $generation,
		'source_object_observation_revision' => 1,
		'expected_size_bytes'               => $size,
		'expected_etag_fingerprint'         => $etag,
		'admission'                         => $admission,
		'actor_id'                          => $actor,
	);

	$proof_count_before = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['direct_source_delivery_proofs']}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable table name comes from the validated descriptor.
	free_library_direct_source_proof_rehearsal_require( false !== $wpdb->query( 'START TRANSACTION' ), 'Caller transaction could not be started.' );
	$recorded = $store->record( $command );
	free_library_direct_source_proof_rehearsal_require( 'ok' === ( $recorded['state'] ?? null ) && 'accepted' === ( $recorded['reason_code'] ?? null ), 'Direct-source proof was not recorded.' );
	free_library_direct_source_proof_rehearsal_require( $proof_count_before + 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['direct_source_delivery_proofs']}" ), 'Direct-source proof row count was not incremented once.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable table name comes from the validated descriptor.
	free_library_direct_source_proof_rehearsal_require( false !== $wpdb->query( 'SAVEPOINT direct_source_proof_rehearsal_after_record' ) && false !== $wpdb->query( 'RELEASE SAVEPOINT direct_source_proof_rehearsal_after_record' ), 'Proof store did not preserve the caller transaction.' );

	$proof_row = free_library_direct_source_proof_rehearsal_read_proof( $wpdb, $tables['direct_source_delivery_proofs'], $proof_bind );
	free_library_direct_source_proof_rehearsal_require( is_array( $proof_row ), 'Persisted direct-source proof row was unavailable.' );
	$replayed = $store->record( $command );
	free_library_direct_source_proof_rehearsal_require( $replayed === $recorded, 'Exact direct-source proof replay was not byte-equivalent.' );
	free_library_direct_source_proof_rehearsal_require( $proof_row === free_library_direct_source_proof_rehearsal_read_proof( $wpdb, $tables['direct_source_delivery_proofs'], $proof_bind ), 'Exact proof replay changed the persisted row.' );

	$actor_drift = $command;
	$actor_drift['actor_id'] = 2;
	$evidence_drift = $command;
	$evidence_drift['expected_size_bytes'] = $size + 1;
	$admission_drift_material = $admission_material;
	$admission_drift_material['source_uuid'] = '99999999-9999-4999-8999-999999999905';
	$admission_drift = Free_Library_Direct_Source_Admission_Contract::materialize_admission( $admission_drift_material );
	free_library_direct_source_proof_rehearsal_require( is_array( $admission_drift ), 'Disposable admission-drift evidence was not canonical.' );
	$admission_drift_command = $command;
	$admission_drift_command['admission'] = $admission_drift;
	foreach ( array( $actor_drift, $evidence_drift, $admission_drift_command ) as $drift_command ) {
		$drift_result = $store->record( $drift_command );
		free_library_direct_source_proof_rehearsal_require( 'conflict' === ( $drift_result['state'] ?? null ) && 'conflict' === ( $drift_result['reason_code'] ?? null ), 'Direct-source proof drift did not fail closed.' );
		free_library_direct_source_proof_rehearsal_require( $proof_count_before + 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['direct_source_delivery_proofs']}" ), 'Direct-source proof drift performed an extra write.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable table name comes from the validated descriptor.
		free_library_direct_source_proof_rehearsal_require( $proof_row === free_library_direct_source_proof_rehearsal_read_proof( $wpdb, $tables['direct_source_delivery_proofs'], $proof_bind ), 'Direct-source proof drift changed immutable evidence.' );
	}
	free_library_direct_source_proof_rehearsal_require( false !== $wpdb->query( 'COMMIT' ), 'Caller transaction could not be committed.' );
	free_library_direct_source_proof_rehearsal_require( $proof_count_before + 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['direct_source_delivery_proofs']}" ), 'Committed proof row count was not exact.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable table name comes from the validated descriptor.
	free_library_direct_source_proof_rehearsal_require( $proof_row === free_library_direct_source_proof_rehearsal_read_proof( $wpdb, $tables['direct_source_delivery_proofs'], $proof_bind ), 'Committed direct-source proof row changed.' );

	$resolver = new Free_Library_Catalogue_Asset_Resolver( static function (): string {
		return '2026-08-28 12:02:00';
	} );
	$proof_ref = array(
		'schema_version'      => 1,
		'binding_id'          => $proof_bind,
		'binding_revision'    => 1,
		'binding_fingerprint' => $proof_binding['binding_fingerprint'],
	);
	$resolved = $resolver->resolve_direct_source_delivery( $proof_ref );
	free_library_direct_source_proof_rehearsal_require( 'ok' === ( $resolved['state'] ?? null ) && 'accepted' === ( $resolved['reason_code'] ?? null ), 'Direct-source proof resolver did not accept the committed proof.' );
	free_library_direct_source_proof_rehearsal_require( $proof_bind === ( $resolved['target']['binding_id'] ?? null ) && 'source_object' === ( $resolved['target']['asset_kind'] ?? null ), 'Direct-source resolver target was not the exact source binding.' );

	$legacy_ref = array(
		'schema_version'      => 1,
		'binding_id'          => $legacy_bind,
		'binding_revision'    => 1,
		'binding_fingerprint' => $legacy_binding['binding_fingerprint'],
	);
	$legacy_resolved = $resolver->resolve( $legacy_ref );
	free_library_direct_source_proof_rehearsal_require( 'ok' === ( $legacy_resolved['state'] ?? null ) && 'source_object' === ( $legacy_resolved['binding']['asset_kind'] ?? null ), 'Legacy source binding lost ordinary resolution.' );
	$legacy_direct = $resolver->resolve_direct_source_delivery( $legacy_ref );
	free_library_direct_source_proof_rehearsal_require( 'failed' === ( $legacy_direct['state'] ?? null ) && 'not_found' === ( $legacy_direct['reason_code'] ?? null ) && null === ( $legacy_direct['target'] ?? null ), 'Legacy source binding incorrectly gained direct delivery authority.' );
	free_library_direct_source_proof_rehearsal_require( $proof_count_before + 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['direct_source_delivery_proofs']}" ), 'Read-only proof resolution performed a write.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable table name comes from the validated descriptor.

	WP_CLI::log( 'Concrete direct-source delivery proof real-database rehearsal passed (v11 operational readiness, exact admission, caller transaction, immutable replay, drift conflicts, resolver acceptance, legacy compatibility, and zero extra writes).' );
}

rehearse_direct_source_delivery_proof();
