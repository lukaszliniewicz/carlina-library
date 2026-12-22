<?php
/**
 * Canonical, passive schema description and read-only inspection for the
 * Phase 3 source boundary tables.
 *
 * This class deliberately has no constructor and never creates, repairs, or
 * caches schema state.  The separate migration owner is the only caller that
 * may invoke the DDL returned by schema_sql().
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Addressable storage-schema descriptors and passive structural inspection.
 */
final class Free_Library_Source_Boundary_Storage {
	const LEGACY_SCHEMA_VERSION = 1;
	const V8_SCHEMA_VERSION     = 8;
	const V9_SCHEMA_VERSION     = 9;
	const V10_SCHEMA_VERSION    = 10;
	const V11_SCHEMA_VERSION    = 11;
	const V12_SCHEMA_VERSION    = 12;
	const V13_SCHEMA_VERSION    = 13;
	const SCHEMA_VERSION        = 14;
	const TABLE_PREFIX_SUFFIX   = 'free_library_';

	/**
	 * Return the thirty current logical table names using the per-site prefix.
	 *
	 * @return array<string,string>|null Null means the database boundary is unavailable or the configured prefix is not a safe identifier.
	 */
	public static function table_names() {
		global $wpdb;

		if ( ! is_object( $wpdb ) || ! isset( $wpdb->prefix ) || ! is_string( $wpdb->prefix ) || ! self::valid_identifier( $wpdb->prefix ) ) {
			return null;
		}

		$prefix = $wpdb->prefix . self::TABLE_PREFIX_SUFFIX;
		$tables = array(
			'catalogue_sources'                => $prefix . 'catalogue_sources',
			'source_objects'                   => $prefix . 'source_objects',
			'managed_blobs'                    => $prefix . 'managed_blobs',
			'durable_jobs'                     => $prefix . 'durable_jobs',
			'source_configurations'            => $prefix . 'source_configurations',
			'source_secrets'                   => $prefix . 'source_secrets',
			'catalogue_asset_bindings'         => $prefix . 'catalogue_asset_bindings',
			'source_scan_sessions'             => $prefix . 'source_scan_sessions',
			'source_scan_entries'              => $prefix . 'source_scan_entries',
			'source_scan_spools'               => $prefix . 'source_scan_spools',
			'source_scan_spool_entries'        => $prefix . 'source_scan_spool_entries',
			'source_scan_entry_analyses'       => $prefix . 'source_scan_analyses',
			'source_scan_duplicate_candidates' => $prefix . 'source_scan_duplicates',
			'source_import_reviews'            => $prefix . 'source_import_reviews',
			// Keep this physical suffix short enough for a 26-byte WordPress
			// table prefix while retaining the longer logical relation name.
			'source_import_review_entries'     => $prefix . 'source_import_entries',
			// Keep this physical suffix short enough for the supported
			// WordPress prefix while retaining the logical plural relation.
			'source_import_applications'       => $prefix . 'source_import_application',
			// Keep the physical suffix within the MySQL/MariaDB identifier
			// limit for the supported twenty-six-byte WordPress prefix.
			'direct_source_delivery_proofs'    => $prefix . 'direct_source_proof',
			'source_retention_cases'           => $prefix . 'source_retention_cases',
			// This intentionally reaches the MySQL/MariaDB 64-byte identifier
			// limit with the supported twenty-six-byte WordPress prefix.
			'source_retention_evidence'        => $prefix . 'source_retention_evidence',
			'source_retention_reviews'         => $prefix . 'source_retention_reviews',
			// Keep the physical suffix bounded under MySQL/MariaDB's
			// identifier limit with the supported WordPress prefix.
			'managed_blob_cleanup_requests'    => $prefix . 'blob_cleanup_requests',
			'source_version_links'            => $prefix . 'source_links',
			'source_link_events'              => $prefix . 'source_link_events',
			'source_folders'                  => $prefix . 'source_folders',
			'source_proposals'                => $prefix . 'source_proposals',
			'source_proposal_objects'         => $prefix . 'source_proposal_objects',
			// This reaches the 64-byte identifier limit with the supported
			// twenty-six-byte WordPress prefix.
			'source_apply_reservations'       => $prefix . 'source_apply_reservations',
			'source_ignores'                  => $prefix . 'source_ignores',
			'source_object_analyses'          => $prefix . 'source_object_analyses',
			'source_lookups'                  => $prefix . 'source_lookups',
		);
		foreach ( $tables as $table ) {
			if ( 64 < strlen( $table ) ) {
				return null;
			}
		}
		return $tables;
	}

	/**
	 * Return the source-boundary schema descriptor in canonical order.
	 *
	 * @param int|null $version Addressable storage-schema version; null selects the current descriptor.
	 * @return array<string,mixed>
	 */
	public static function schema_descriptor( ?int $version = null ) {
		$version = null === $version ? self::SCHEMA_VERSION : (int) $version;
		if ( ! in_array( $version, array( self::LEGACY_SCHEMA_VERSION, 2, 3, 4, 5, 6, 7, self::V8_SCHEMA_VERSION, self::V9_SCHEMA_VERSION, self::V10_SCHEMA_VERSION, self::V11_SCHEMA_VERSION, self::V12_SCHEMA_VERSION, self::V13_SCHEMA_VERSION, self::SCHEMA_VERSION ), true ) ) {
			return array(
				'schema_version' => $version,
				'engine'         => 'InnoDB',
				'tables'         => array(),
			);
		}

		$descriptor = array(
			'schema_version' => $version,
			'engine'         => 'InnoDB',
			'tables'         => array(
				'catalogue_sources' => array(
					'columns' => array(
						'id'                       => array(
							'type'    => 'bigint unsigned',
							'null'    => 'NO',
							'key'     => 'PRI',
							'default' => null,
							'extra'   => 'auto_increment',
						),
						'source_uuid'              => array(
							'type'    => 'char(36)',
							'null'    => 'NO',
							'key'     => 'UNI',
							'default' => null,
							'extra'   => '',
						),
						'source_type'              => array(
							'type'    => 'varchar(32)',
							'null'    => 'NO',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'label'                    => array(
							'type'    => 'varchar(191)',
							'null'    => 'NO',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'enabled'                  => array(
							'type'    => 'tinyint unsigned',
							'null'    => 'NO',
							'key'     => '',
							'default' => '0',
							'extra'   => '',
						),
						'configuration_ref'        => array(
							'type'    => 'varchar(191)',
							'null'    => 'NO',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'credential_ref'           => array(
							'type'    => 'varchar(191)',
							'null'    => 'YES',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'configuration_generation' => array(
							'type'    => 'bigint unsigned',
							'null'    => 'NO',
							'key'     => '',
							'default' => '1',
							'extra'   => '',
						),
						'readiness_state'          => array(
							'type'    => 'varchar(24)',
							'null'    => 'NO',
							'key'     => '',
							'default' => 'disabled',
							'extra'   => '',
						),
						'readiness_code'           => array(
							'type'    => 'varchar(64)',
							'null'    => 'YES',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'cursor_ref'               => array(
							'type'    => 'varchar(191)',
							'null'    => 'YES',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'cursor_fingerprint'       => array(
							'type'    => 'char(64)',
							'null'    => 'YES',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'revision'                 => array(
							'type'    => 'bigint unsigned',
							'null'    => 'NO',
							'key'     => '',
							'default' => '1',
							'extra'   => '',
						),
						'created_by'               => array(
							'type'    => 'bigint unsigned',
							'null'    => 'YES',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'updated_by'               => array(
							'type'    => 'bigint unsigned',
							'null'    => 'YES',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'created_at'               => array(
							'type'    => 'datetime',
							'null'    => 'NO',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'updated_at'               => array(
							'type'    => 'datetime',
							'null'    => 'NO',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
					),
					'indexes' => array(
						'PRIMARY'           => array(
							'unique'  => true,
							'columns' => array( 'id' ),
						),
						'source_uuid'       => array(
							'unique'  => true,
							'columns' => array( 'source_uuid' ),
						),
						'enabled_readiness' => array(
							'unique'  => false,
							'columns' => array( 'enabled', 'readiness_state', 'id' ),
						),
					),
				),
				'source_objects'    => array(
					'columns' => array(
						'id'                              => array(
							'type'    => 'bigint unsigned',
							'null'    => 'NO',
							'key'     => 'PRI',
							'default' => null,
							'extra'   => 'auto_increment',
						),
						'object_uuid'                     => array(
							'type'    => 'char(36)',
							'null'    => 'NO',
							'key'     => 'UNI',
							'default' => null,
							'extra'   => '',
						),
						'source_id'                       => array(
							'type'    => 'bigint unsigned',
							'null'    => 'NO',
							'key'     => 'MUL',
							'default' => null,
							'extra'   => '',
						),
						'source_configuration_generation' => array(
							'type'    => 'bigint unsigned',
							'null'    => 'NO',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'identity_kind'                   => array(
							'type'    => 'varchar(32)',
							'null'    => 'NO',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'identity_fingerprint'            => array(
							'type'    => 'char(64)',
							'null'    => 'NO',
							'key'     => 'MUL',
							'default' => null,
							'extra'   => '',
						),
						'locator_ref'                     => array(
							'type'    => 'varchar(191)',
							'null'    => 'NO',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'locator_fingerprint'             => array(
							'type'    => 'char(64)',
							'null'    => 'NO',
							'key'     => 'MUL',
							'default' => null,
							'extra'   => '',
						),
						'observation_revision'            => array(
							'type'    => 'bigint unsigned',
							'null'    => 'NO',
							'key'     => '',
							'default' => '1',
							'extra'   => '',
						),
						'observation_state'               => array(
							'type'    => 'varchar(24)',
							'null'    => 'NO',
							'key'     => '',
							'default' => 'unavailable',
							'extra'   => '',
						),
						'display_name'                    => array(
							'type'    => 'varchar(191)',
							'null'    => 'NO',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'media_type'                      => array(
							'type'    => 'varchar(191)',
							'null'    => 'YES',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'size_bytes'                      => array(
							'type'    => 'bigint unsigned',
							'null'    => 'YES',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'modified_at'                     => array(
							'type'    => 'datetime',
							'null'    => 'YES',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'etag_fingerprint'                => array(
							'type'    => 'char(64)',
							'null'    => 'YES',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'checksum_algorithm'              => array(
							'type'    => 'varchar(32)',
							'null'    => 'YES',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'checksum_fingerprint'            => array(
							'type'    => 'char(64)',
							'null'    => 'YES',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'first_observed_at'               => array(
							'type'    => 'datetime',
							'null'    => 'NO',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'last_observed_at'                => array(
							'type'    => 'datetime',
							'null'    => 'NO',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'created_at'                      => array(
							'type'    => 'datetime',
							'null'    => 'NO',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'updated_at'                      => array(
							'type'    => 'datetime',
							'null'    => 'NO',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
					),
					'indexes' => array(
						'PRIMARY'            => array(
							'unique'  => true,
							'columns' => array( 'id' ),
						),
						'object_uuid'        => array(
							'unique'  => true,
							'columns' => array( 'object_uuid' ),
						),
						'source_identity'    => array(
							'unique'  => true,
							'columns' => array( 'source_id', 'identity_kind', 'identity_fingerprint' ),
						),
						'source_observation' => array(
							'unique'  => false,
							'columns' => array( 'source_id', 'observation_state', 'id' ),
						),
						'source_locator'     => array(
							'unique'  => false,
							'columns' => array( 'source_id', 'locator_fingerprint' ),
						),
					),
				),
				'managed_blobs'     => array(
					'columns' => array(
						'id'                     => array(
							'type'    => 'bigint unsigned',
							'null'    => 'NO',
							'key'     => 'PRI',
							'default' => null,
							'extra'   => 'auto_increment',
						),
						'blob_uuid'              => array(
							'type'    => 'char(36)',
							'null'    => 'NO',
							'key'     => 'UNI',
							'default' => null,
							'extra'   => '',
						),
						'store_kind'             => array(
							'type'    => 'varchar(32)',
							'null'    => 'NO',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'store_ref'              => array(
							'type'    => 'varchar(191)',
							'null'    => 'NO',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'store_ref_fingerprint'  => array(
							'type'    => 'char(64)',
							'null'    => 'NO',
							'key'     => 'MUL',
							'default' => null,
							'extra'   => '',
						),
						'object_ref'             => array(
							'type'    => 'varchar(191)',
							'null'    => 'NO',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'object_ref_fingerprint' => array(
							'type'    => 'char(64)',
							'null'    => 'NO',
							'key'     => 'MUL',
							'default' => null,
							'extra'   => '',
						),
						'integrity_algorithm'    => array(
							'type'    => 'varchar(32)',
							'null'    => 'NO',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'integrity_fingerprint'  => array(
							'type'    => 'char(64)',
							'null'    => 'NO',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'size_bytes'             => array(
							'type'    => 'bigint unsigned',
							'null'    => 'NO',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'media_type'             => array(
							'type'    => 'varchar(191)',
							'null'    => 'YES',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'lifecycle_state'        => array(
							'type'    => 'varchar(24)',
							'null'    => 'NO',
							'key'     => 'MUL',
							'default' => 'pending',
							'extra'   => '',
						),
						'revision'               => array(
							'type'    => 'bigint unsigned',
							'null'    => 'NO',
							'key'     => '',
							'default' => '1',
							'extra'   => '',
						),
						'created_by'             => array(
							'type'    => 'bigint unsigned',
							'null'    => 'YES',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'updated_by'             => array(
							'type'    => 'bigint unsigned',
							'null'    => 'YES',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'created_at'             => array(
							'type'    => 'datetime',
							'null'    => 'NO',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'updated_at'             => array(
							'type'    => 'datetime',
							'null'    => 'NO',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
					),
					'indexes' => array(
						'PRIMARY'      => array(
							'unique'  => true,
							'columns' => array( 'id' ),
						),
						'blob_uuid'    => array(
							'unique'  => true,
							'columns' => array( 'blob_uuid' ),
						),
						'store_object' => array(
							'unique'  => true,
							'columns' => array( 'store_ref_fingerprint', 'object_ref_fingerprint' ),
						),
						'lifecycle'    => array(
							'unique'  => false,
							'columns' => array( 'lifecycle_state', 'id' ),
						),
					),
				),
				'durable_jobs'      => array(
					'columns' => array(
						'id'                              => array(
							'type'    => 'bigint unsigned',
							'null'    => 'NO',
							'key'     => 'PRI',
							'default' => null,
							'extra'   => 'auto_increment',
						),
						'job_uuid'                        => array(
							'type'    => 'char(36)',
							'null'    => 'NO',
							'key'     => 'UNI',
							'default' => null,
							'extra'   => '',
						),
						'job_kind'                        => array(
							'type'    => 'varchar(64)',
							'null'    => 'NO',
							'key'     => 'MUL',
							'default' => null,
							'extra'   => '',
						),
						'payload_schema_version'          => array(
							'type'    => 'smallint unsigned',
							'null'    => 'NO',
							'key'     => '',
							'default' => '1',
							'extra'   => '',
						),
						'idempotency_fingerprint'         => array(
							'type'    => 'char(64)',
							'null'    => 'NO',
							'key'     => 'MUL',
							'default' => null,
							'extra'   => '',
						),
						'source_id'                       => array(
							'type'    => 'bigint unsigned',
							'null'    => 'YES',
							'key'     => 'MUL',
							'default' => null,
							'extra'   => '',
						),
						'source_configuration_generation' => array(
							'type'    => 'bigint unsigned',
							'null'    => 'YES',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'state'                           => array(
							'type'    => 'varchar(24)',
							'null'    => 'NO',
							'key'     => 'MUL',
							'default' => 'queued',
							'extra'   => '',
						),
						'revision'                        => array(
							'type'    => 'bigint unsigned',
							'null'    => 'NO',
							'key'     => '',
							'default' => '1',
							'extra'   => '',
						),
						'attempt'                         => array(
							'type'    => 'smallint unsigned',
							'null'    => 'NO',
							'key'     => '',
							'default' => '0',
							'extra'   => '',
						),
						'max_attempts'                    => array(
							'type'    => 'smallint unsigned',
							'null'    => 'NO',
							'key'     => '',
							'default' => '1',
							'extra'   => '',
						),
						'checkpoint_revision'             => array(
							'type'    => 'bigint unsigned',
							'null'    => 'NO',
							'key'     => '',
							'default' => '0',
							'extra'   => '',
						),
						'checkpoint_fingerprint'          => array(
							'type'    => 'char(64)',
							'null'    => 'YES',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'completed_units'                 => array(
							'type'    => 'bigint unsigned',
							'null'    => 'NO',
							'key'     => '',
							'default' => '0',
							'extra'   => '',
						),
						'total_units'                     => array(
							'type'    => 'bigint unsigned',
							'null'    => 'YES',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'available_at'                    => array(
							'type'    => 'datetime',
							'null'    => 'NO',
							'key'     => 'MUL',
							'default' => null,
							'extra'   => '',
						),
						'lease_owner_fingerprint'         => array(
							'type'    => 'char(64)',
							'null'    => 'YES',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'lease_token_fingerprint'         => array(
							'type'    => 'char(64)',
							'null'    => 'YES',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'lease_expires_at'                => array(
							'type'    => 'datetime',
							'null'    => 'YES',
							'key'     => 'MUL',
							'default' => null,
							'extra'   => '',
						),
						'cancel_requested_at'             => array(
							'type'    => 'datetime',
							'null'    => 'YES',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'payload'                         => array(
							'type'    => 'longtext',
							'null'    => 'NO',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'checkpoint'                      => array(
							'type'    => 'longtext',
							'null'    => 'YES',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'result'                          => array(
							'type'    => 'longtext',
							'null'    => 'YES',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'reason_code'                     => array(
							'type'    => 'varchar(64)',
							'null'    => 'YES',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'error_fingerprint'               => array(
							'type'    => 'char(64)',
							'null'    => 'YES',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'created_at'                      => array(
							'type'    => 'datetime',
							'null'    => 'NO',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'updated_at'                      => array(
							'type'    => 'datetime',
							'null'    => 'NO',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
						'terminal_at'                     => array(
							'type'    => 'datetime',
							'null'    => 'YES',
							'key'     => '',
							'default' => null,
							'extra'   => '',
						),
					),
					'indexes' => array(
						'PRIMARY'           => array(
							'unique'  => true,
							'columns' => array( 'id' ),
						),
						'job_uuid'          => array(
							'unique'  => true,
							'columns' => array( 'job_uuid' ),
						),
						'job_idempotency'   => array(
							'unique'  => true,
							'columns' => array( 'job_kind', 'idempotency_fingerprint' ),
						),
						'state_available'   => array(
							'unique'  => false,
							'columns' => array( 'state', 'available_at', 'id' ),
						),
						'source_generation' => array(
							'unique'  => false,
							'columns' => array( 'source_id', 'source_configuration_generation', 'state', 'id' ),
						),
						'lease_expiry'      => array(
							'unique'  => false,
							'columns' => array( 'state', 'lease_expires_at', 'id' ),
						),
					),
				),
			),
		);

		if ( 2 <= $version ) {
			$descriptor['tables']['source_configurations']    = array(
				'columns' => array(
					'id'                           => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'PRI',
						'default' => null,
						'extra'   => 'auto_increment',
					),
					'configuration_ref'            => array(
						'type'    => 'varchar(64)',
						'null'    => 'NO',
						'key'     => 'UNI',
						'default' => null,
						'extra'   => '',
					),
					'source_uuid'                  => array(
						'type'    => 'char(36)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'source_type'                  => array(
						'type'    => 'varchar(32)',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'configuration_schema_version' => array(
						'type'    => 'smallint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => '1',
						'extra'   => '',
					),
					'configuration_generation'     => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'UNI',
						'default' => null,
						'extra'   => '',
					),
					'payload'                      => array(
						'type'    => 'longtext',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'payload_fingerprint'          => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'created_by'                   => array(
						'type'    => 'bigint unsigned',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'created_at'                   => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
				),
				'indexes' => array(
					'PRIMARY'           => array(
						'unique'  => true,
						'columns' => array( 'id' ),
					),
					'configuration_ref' => array(
						'unique'  => true,
						'columns' => array( 'configuration_ref' ),
					),
					'source_generation' => array(
						'unique'  => true,
						'columns' => array( 'source_uuid', 'configuration_generation' ),
					),
					'type_generation'   => array(
						'unique'  => false,
						'columns' => array( 'source_type', 'configuration_generation', 'id' ),
					),
				),
			);
			$descriptor['tables']['source_secrets']           = array(
				'columns' => array(
					'id'                      => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'PRI',
						'default' => null,
						'extra'   => 'auto_increment',
					),
					'secret_ref'              => array(
						'type'    => 'varchar(64)',
						'null'    => 'NO',
						'key'     => 'UNI',
						'default' => null,
						'extra'   => '',
					),
					'source_uuid'             => array(
						'type'    => 'char(36)',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'secret_kind'             => array(
						'type'    => 'varchar(32)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'envelope_schema_version' => array(
						'type'    => 'smallint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => '1',
						'extra'   => '',
					),
					'algorithm'               => array(
						'type'    => 'varchar(32)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'key_id'                  => array(
						'type'    => 'varchar(64)',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'nonce'                   => array(
						'type'    => 'char(32)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'ciphertext'              => array(
						'type'    => 'longtext',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'state'                   => array(
						'type'    => 'varchar(24)',
						'null'    => 'NO',
						'key'     => '',
						'default' => 'active',
						'extra'   => '',
					),
					'revision'                => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => '1',
						'extra'   => '',
					),
					'created_by'              => array(
						'type'    => 'bigint unsigned',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'updated_by'              => array(
						'type'    => 'bigint unsigned',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'created_at'              => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'updated_at'              => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
				),
				'indexes' => array(
					'PRIMARY'      => array(
						'unique'  => true,
						'columns' => array( 'id' ),
					),
					'secret_ref'   => array(
						'unique'  => true,
						'columns' => array( 'secret_ref' ),
					),
					'source_state' => array(
						'unique'  => false,
						'columns' => array( 'source_uuid', 'state', 'id' ),
					),
					'key_state'    => array(
						'unique'  => false,
						'columns' => array( 'key_id', 'state', 'id' ),
					),
				),
			);
			$descriptor['tables']['catalogue_asset_bindings'] = array(
				'columns' => array(
					'id'                              => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'PRI',
						'default' => null,
						'extra'   => 'auto_increment',
					),
					'binding_uuid'                    => array(
						'type'    => 'char(36)',
						'null'    => 'NO',
						'key'     => 'UNI',
						'default' => null,
						'extra'   => '',
					),
					'item_id'                         => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'item_version_id'                 => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'UNI',
						'default' => null,
						'extra'   => '',
					),
					'asset_kind'                      => array(
						'type'    => 'varchar(24)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'source_object_uuid'              => array(
						'type'    => 'char(36)',
						'null'    => 'YES',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'managed_blob_uuid'               => array(
						'type'    => 'char(36)',
						'null'    => 'YES',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'source_configuration_generation' => array(
						'type'    => 'bigint unsigned',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'binding_revision'                => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => '1',
						'extra'   => '',
					),
					'binding_fingerprint'             => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'state'                           => array(
						'type'    => 'varchar(24)',
						'null'    => 'NO',
						'key'     => '',
						'default' => 'active',
						'extra'   => '',
					),
					'created_by'                      => array(
						'type'    => 'bigint unsigned',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'updated_by'                      => array(
						'type'    => 'bigint unsigned',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'created_at'                      => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'updated_at'                      => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
				),
				'indexes' => array(
					'PRIMARY'       => array(
						'unique'  => true,
						'columns' => array( 'id' ),
					),
					'binding_uuid'  => array(
						'unique'  => true,
						'columns' => array( 'binding_uuid' ),
					),
					'item_version'  => array(
						'unique'  => true,
						'columns' => array( 'item_version_id' ),
					),
					'item_state'    => array(
						'unique'  => false,
						'columns' => array( 'item_id', 'state', 'id' ),
					),
					'source_target' => array(
						'unique'  => false,
						'columns' => array( 'source_object_uuid', 'state', 'id' ),
					),
					'blob_target'   => array(
						'unique'  => false,
						'columns' => array( 'managed_blob_uuid', 'state', 'id' ),
					),
				),
			);
		}

		if ( 3 <= $version ) {
			$descriptor['tables']['source_objects']['columns']['locator_ref']['type']  = 'varbinary(4096)';
			$descriptor['tables']['source_objects']['columns']['display_name']['type'] = 'varbinary(764)';
			$descriptor['tables']['source_scan_sessions']                              = array(
				'columns' => array(
					'id'                              => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'PRI',
						'default' => null,
						'extra'   => 'auto_increment',
					),
					'scan_ref'                        => array(
						'type'    => 'varchar(191)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'scan_fingerprint'                => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => 'UNI',
						'default' => null,
						'extra'   => '',
					),
					'source_id'                       => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'source_configuration_generation' => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'traversal_contract_version'      => array(
						'type'    => 'smallint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => '1',
						'extra'   => '',
					),
					'traversal_policy_fingerprint'    => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'lifecycle_state'                 => array(
						'type'    => 'varchar(24)',
						'null'    => 'NO',
						'key'     => '',
						'default' => 'prepared',
						'extra'   => '',
					),
					'revision'                        => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => '1',
						'extra'   => '',
					),
					'cursor_state'                    => array(
						'type'    => 'longtext',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'cursor_fingerprint'              => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'examined_count'                  => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => '0',
						'extra'   => '',
					),
					'observed_count'                  => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => '0',
						'extra'   => '',
					),
					'finding_count'                   => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => '0',
						'extra'   => '',
					),
					'created_by'                      => array(
						'type'    => 'bigint unsigned',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'updated_by'                      => array(
						'type'    => 'bigint unsigned',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'created_at'                      => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'updated_at'                      => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'completed_at'                    => array(
						'type'    => 'datetime',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
				),
				'indexes' => array(
					'PRIMARY'          => array(
						'unique'  => true,
						'columns' => array( 'id' ),
					),
					'scan_fingerprint' => array(
						'unique'  => true,
						'columns' => array( 'scan_fingerprint' ),
					),
					'source_state'     => array(
						'unique'  => false,
						'columns' => array( 'source_id', 'lifecycle_state', 'id' ),
					),
				),
			);
			$descriptor['tables']['source_scan_entries']                               = array(
				'columns' => array(
					'id'                                 => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'PRI',
						'default' => null,
						'extra'   => 'auto_increment',
					),
					'scan_id'                            => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'source_object_id'                   => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'source_object_observation_revision' => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'entry_state'                        => array(
						'type'    => 'varchar(24)',
						'null'    => 'NO',
						'key'     => '',
						'default' => 'observed',
						'extra'   => '',
					),
					'evidence_fingerprint'               => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'reason_code'                        => array(
						'type'    => 'varchar(64)',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'created_at'                         => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
				),
				'indexes' => array(
					'PRIMARY'     => array(
						'unique'  => true,
						'columns' => array( 'id' ),
					),
					'scan_object' => array(
						'unique'  => true,
						'columns' => array( 'scan_id', 'source_object_id' ),
					),
					'object_scan' => array(
						'unique'  => false,
						'columns' => array( 'source_object_id', 'scan_id' ),
					),
				),
			);
		}

		if ( 4 <= $version ) {
			$descriptor['tables']['source_scan_entries'] = array(
				'columns' => array(
					'id'                                 => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'PRI',
						'default' => null,
						'extra'   => 'auto_increment',
					),
					'scan_id'                            => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'entry_fingerprint'                  => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'source_object_id'                   => array(
						'type'    => 'bigint unsigned',
						'null'    => 'YES',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'source_object_observation_revision' => array(
						'type'    => 'bigint unsigned',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'entry_state'                        => array(
						'type'    => 'varchar(24)',
						'null'    => 'NO',
						'key'     => '',
						'default' => 'observed',
						'extra'   => '',
					),
					'evidence_fingerprint'               => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'reason_code'                        => array(
						'type'    => 'varchar(64)',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'created_at'                         => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
				),
				'indexes' => array(
					'PRIMARY'     => array(
						'unique'  => true,
						'columns' => array( 'id' ),
					),
					'scan_object' => array(
						'unique'  => true,
						'columns' => array( 'scan_id', 'source_object_id' ),
					),
					'object_scan' => array(
						'unique'  => false,
						'columns' => array( 'source_object_id', 'scan_id' ),
					),
					'scan_entry'  => array(
						'unique'  => true,
						'columns' => array( 'scan_id', 'entry_fingerprint' ),
					),
				),
			);
		}

		if ( 5 <= $version ) {
			$descriptor['tables']['source_scan_spools']        = array(
				'columns' => array(
					'id'                             => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'PRI',
						'default' => null,
						'extra'   => 'auto_increment',
					),
					'spool_uuid'                     => array(
						'type'    => 'char(36)',
						'null'    => 'NO',
						'key'     => 'UNI',
						'default' => null,
						'extra'   => '',
					),
					'scan_id'                        => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'directory_fingerprint'          => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'directory_identity_fingerprint' => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'producer_kind'                  => array(
						'type'    => 'varchar(32)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'producer_contract_version'      => array(
						'type'    => 'smallint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => '1',
						'extra'   => '',
					),
					'producer_state_fingerprint'     => array(
						'type'    => 'char(64)',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'manifest_fingerprint'           => array(
						'type'    => 'char(64)',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'lifecycle_state'                => array(
						'type'    => 'varchar(24)',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => 'building',
						'extra'   => '',
					),
					'revision'                       => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => '1',
						'extra'   => '',
					),
					'entry_quota'                    => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'byte_quota'                     => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'expected_entry_count'           => array(
						'type'    => 'bigint unsigned',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'expected_byte_count'            => array(
						'type'    => 'bigint unsigned',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'persisted_entry_count'          => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => '0',
						'extra'   => '',
					),
					'persisted_byte_count'           => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => '0',
						'extra'   => '',
					),
					'created_by'                     => array(
						'type'    => 'bigint unsigned',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'updated_by'                     => array(
						'type'    => 'bigint unsigned',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'created_at'                     => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'updated_at'                     => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'ready_at'                       => array(
						'type'    => 'datetime',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'terminal_at'                    => array(
						'type'    => 'datetime',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
				),
				'indexes' => array(
					'PRIMARY'           => array(
						'unique'  => true,
						'columns' => array( 'id' ),
					),
					'spool_uuid'        => array(
						'unique'  => true,
						'columns' => array( 'spool_uuid' ),
					),
					'scan_directory'    => array(
						'unique'  => true,
						'columns' => array( 'scan_id', 'directory_fingerprint' ),
					),
					'scan_state'        => array(
						'unique'  => false,
						'columns' => array( 'scan_id', 'lifecycle_state', 'id' ),
					),
					'lifecycle_updated' => array(
						'unique'  => false,
						'columns' => array( 'lifecycle_state', 'updated_at', 'id' ),
					),
				),
			);
			$descriptor['tables']['source_scan_spool_entries'] = array(
				'columns' => array(
					'id'                => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'PRI',
						'default' => null,
						'extra'   => 'auto_increment',
					),
					'spool_id'          => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'ordinal'           => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'entry_name'        => array(
						'type'    => 'varbinary(4096)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'entry_fingerprint' => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'created_at'        => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
				),
				'indexes' => array(
					'PRIMARY'       => array(
						'unique'  => true,
						'columns' => array( 'id' ),
					),
					'spool_ordinal' => array(
						'unique'  => true,
						'columns' => array( 'spool_id', 'ordinal' ),
					),
					'spool_entry'   => array(
						'unique'  => true,
						'columns' => array( 'spool_id', 'entry_fingerprint' ),
					),
				),
			);
		}

		if ( 6 <= $version ) {
			$descriptor['tables']['source_scan_entry_analyses']       = array(
				'columns' => array(
					'id'                                 => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'PRI',
						'default' => null,
						'extra'   => 'auto_increment',
					),
					'analysis_uuid'                      => array(
						'type'    => 'char(36)',
						'null'    => 'NO',
						'key'     => 'UNI',
						'default' => null,
						'extra'   => '',
					),
					'scan_id'                            => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'scan_entry_id'                      => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'source_object_id'                   => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'source_object_observation_revision' => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'source_configuration_generation'    => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'entry_fingerprint'                  => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'entry_evidence_fingerprint'         => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'analysis_contract_version'          => array(
						'type'    => 'smallint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => '1',
						'extra'   => '',
					),
					'analysis_policy_fingerprint'        => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'analysis_state'                     => array(
						'type'    => 'varchar(24)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'reason_code'                        => array(
						'type'    => 'varchar(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'detected_media_type'                => array(
						'type'    => 'varchar(191)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'classifier_kind'                    => array(
						'type'    => 'varchar(32)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'classifier_version'                 => array(
						'type'    => 'smallint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => '1',
						'extra'   => '',
					),
					'sniffed_bytes'                      => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => '0',
						'extra'   => '',
					),
					'hashed_bytes'                       => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => '0',
						'extra'   => '',
					),
					'metadata_status'                    => array(
						'type'    => 'varchar(24)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'content_fingerprint_kind'           => array(
						'type'    => 'varchar(32)',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'content_fingerprint_key_version'    => array(
						'type'    => 'bigint unsigned',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'content_fingerprint'                => array(
						'type'    => 'char(64)',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'evidence_fingerprint'               => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'created_by'                         => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'created_at'                         => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
				),
				'indexes' => array(
					'PRIMARY'           => array(
						'unique'  => true,
						'columns' => array( 'id' ),
					),
					'analysis_uuid'     => array(
						'unique'  => true,
						'columns' => array( 'analysis_uuid' ),
					),
					'entry_contract'    => array(
						'unique'  => true,
						'columns' => array( 'scan_entry_id', 'analysis_contract_version', 'analysis_policy_fingerprint' ),
					),
					'scan_state'        => array(
						'unique'  => false,
						'columns' => array( 'scan_id', 'analysis_state', 'id' ),
					),
					'object_revision'   => array(
						'unique'  => false,
						'columns' => array( 'source_object_id', 'source_object_observation_revision', 'id' ),
					),
					'content_candidate' => array(
						'unique'  => false,
						'columns' => array( 'scan_id', 'content_fingerprint_kind', 'content_fingerprint_key_version', 'content_fingerprint', 'id' ),
					),
				),
			);
			$descriptor['tables']['source_scan_duplicate_candidates'] = array(
				'columns' => array(
					'id'                   => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'PRI',
						'default' => null,
						'extra'   => 'auto_increment',
					),
					'candidate_uuid'       => array(
						'type'    => 'char(36)',
						'null'    => 'NO',
						'key'     => 'UNI',
						'default' => null,
						'extra'   => '',
					),
					'scan_id'              => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'left_analysis_id'     => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'right_analysis_id'    => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'basis_kind'           => array(
						'type'    => 'varchar(32)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'basis_fingerprint'    => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'evidence_fingerprint' => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'created_by'           => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'created_at'           => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
				),
				'indexes' => array(
					'PRIMARY'        => array(
						'unique'  => true,
						'columns' => array( 'id' ),
					),
					'candidate_uuid' => array(
						'unique'  => true,
						'columns' => array( 'candidate_uuid' ),
					),
					'scan_pair'      => array(
						'unique'  => true,
						'columns' => array( 'scan_id', 'left_analysis_id', 'right_analysis_id', 'basis_kind' ),
					),
					'left_analysis'  => array(
						'unique'  => false,
						'columns' => array( 'left_analysis_id', 'scan_id' ),
					),
					'right_analysis' => array(
						'unique'  => false,
						'columns' => array( 'right_analysis_id', 'scan_id' ),
					),
				),
			);
		}

		if ( 7 <= $version ) {
			$descriptor['tables']['source_import_reviews']        = array(
				'columns' => array(
					'id'                              => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'PRI',
						'default' => null,
						'extra'   => 'auto_increment',
					),
					'review_uuid'                     => array(
						'type'    => 'char(36)',
						'null'    => 'NO',
						'key'     => 'UNI',
						'default' => null,
						'extra'   => '',
					),
					'intent_fingerprint'              => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'snapshot_fingerprint'            => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => 'UNI',
						'default' => null,
						'extra'   => '',
					),
					'scan_id'                         => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'scan_ref'                        => array(
						'type'    => 'varchar(191)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'scan_fingerprint'                => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'source_id'                       => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'source_configuration_generation' => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'analysis_contract_version'       => array(
						'type'    => 'smallint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'analysis_policy_fingerprint'     => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'lifecycle_state'                 => array(
						'type'    => 'varchar(24)',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => 'reviewed',
						'extra'   => '',
					),
					'revision'                        => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => '1',
						'extra'   => '',
					),
					'entry_count'                     => array(
						'type'    => 'smallint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'created_by'                      => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'updated_by'                      => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'created_at'                      => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'updated_at'                      => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
				),
				'indexes' => array(
					'PRIMARY'              => array(
						'unique'  => true,
						'columns' => array( 'id' ),
					),
					'review_uuid'          => array(
						'unique'  => true,
						'columns' => array( 'review_uuid' ),
					),
					'snapshot_fingerprint' => array(
						'unique'  => true,
						'columns' => array( 'snapshot_fingerprint' ),
					),
					'intent_scan'          => array(
						'unique'  => false,
						'columns' => array( 'scan_id', 'intent_fingerprint', 'id' ),
					),
					'scan_state'           => array(
						'unique'  => false,
						'columns' => array( 'scan_id', 'lifecycle_state', 'id' ),
					),
					'source_state'         => array(
						'unique'  => false,
						'columns' => array( 'source_id', 'source_configuration_generation', 'lifecycle_state', 'id' ),
					),
				),
			);
			$descriptor['tables']['source_import_review_entries'] = array(
				'columns' => array(
					'id'                                 => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'PRI',
						'default' => null,
						'extra'   => 'auto_increment',
					),
					'review_id'                          => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'ordinal'                            => array(
						'type'    => 'smallint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'scan_entry_id'                      => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'entry_fingerprint'                  => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'source_object_id'                   => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'source_object_observation_revision' => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'entry_evidence_fingerprint'         => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'analysis_id'                        => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'analysis_uuid'                      => array(
						'type'    => 'char(36)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'analysis_evidence_fingerprint'      => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'disposition'                        => array(
						'type'    => 'varchar(24)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'import_strategy'                    => array(
						'type'    => 'varchar(32)',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'entry_snapshot_fingerprint'         => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'created_at'                         => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
				),
				'indexes' => array(
					'PRIMARY'         => array(
						'unique'  => true,
						'columns' => array( 'id' ),
					),
					'review_ordinal'  => array(
						'unique'  => true,
						'columns' => array( 'review_id', 'ordinal' ),
					),
					'review_entry'    => array(
						'unique'  => true,
						'columns' => array( 'review_id', 'entry_fingerprint' ),
					),
					'review_analysis' => array(
						'unique'  => true,
						'columns' => array( 'review_id', 'analysis_id' ),
					),
					'analysis_review' => array(
						'unique'  => false,
						'columns' => array( 'analysis_id', 'review_id' ),
					),
				),
			);
		}

		if ( 8 <= $version ) {
			$descriptor['tables']['source_import_applications'] = array(
				'columns' => array(
					'id'                         => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'PRI',
						'default' => null,
						'extra'   => 'auto_increment',
					),
					'application_uuid'           => array(
						'type'    => 'char(36)',
						'null'    => 'NO',
						'key'     => 'UNI',
						'default' => null,
						'extra'   => '',
					),
					'application_fingerprint'    => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => 'UNI',
						'default' => null,
						'extra'   => '',
					),
					'review_id'                  => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'review_entry_id'            => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'target_item_id'             => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'target_item_version_id'     => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'actor_id'                   => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'strategy'                   => array(
						'type'    => 'varchar(32)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'blob_store_alias'           => array(
						'type'    => 'varchar(64)',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'store_kind'                 => array(
						'type'    => 'varchar(32)',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'store_identity_fingerprint' => array(
						'type'    => 'char(64)',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'lifecycle_state'            => array(
						'type'    => 'varchar(24)',
						'null'    => 'NO',
						'key'     => '',
						'default' => 'prepared',
						'extra'   => '',
					),
					'revision'                   => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => '1',
						'extra'   => '',
					),
					'managed_blob_uuid'          => array(
						'type'    => 'char(36)',
						'null'    => 'YES',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'binding_uuid'               => array(
						'type'    => 'char(36)',
						'null'    => 'YES',
						'key'     => 'UNI',
						'default' => null,
						'extra'   => '',
					),
					'recovery_state'             => array(
						'type'    => 'varchar(24)',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => 'none',
						'extra'   => '',
					),
					'reason_code'                => array(
						'type'    => 'varchar(64)',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'created_at'                 => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'updated_at'                 => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'prepared_at'                => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'blob_ready_at'              => array(
						'type'    => 'datetime',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'applied_at'                 => array(
						'type'    => 'datetime',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
				),
				'indexes' => array(
					'PRIMARY'                 => array(
						'unique'  => true,
						'columns' => array( 'id' ),
					),
					'application_uuid'        => array(
						'unique'  => true,
						'columns' => array( 'application_uuid' ),
					),
					'application_fingerprint' => array(
						'unique'  => true,
						'columns' => array( 'application_fingerprint' ),
					),
					'binding_uuid'            => array(
						'unique'  => true,
						'columns' => array( 'binding_uuid' ),
					),
					'review_entry_state'      => array(
						'unique'  => false,
						'columns' => array( 'review_id', 'review_entry_id', 'lifecycle_state', 'id' ),
					),
					'target_state'            => array(
						'unique'  => false,
						'columns' => array( 'target_item_version_id', 'lifecycle_state', 'id' ),
					),
					'blob_state'              => array(
						'unique'  => false,
						'columns' => array( 'managed_blob_uuid', 'lifecycle_state', 'id' ),
					),
					'recovery_state'          => array(
						'unique'  => false,
						'columns' => array( 'recovery_state', 'updated_at', 'id' ),
					),
				),
			);
		}

		if ( 9 <= $version ) {
			$descriptor['tables']['direct_source_delivery_proofs'] = array(
				'columns' => array(
					'id'                                 => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'PRI',
						'default' => null,
						'extra'   => 'auto_increment',
					),
					'binding_uuid'                       => array(
						'type'    => 'char(36)',
						'null'    => 'NO',
						'key'     => 'UNI',
						'default' => null,
						'extra'   => '',
					),
					'proof_contract_version'             => array(
						'type'    => 'smallint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => '1',
						'extra'   => '',
					),
					'binding_revision'                   => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'binding_fingerprint'                => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'source_object_uuid'                 => array(
						'type'    => 'char(36)',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'source_configuration_generation'    => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'source_object_observation_revision' => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'expected_size_bytes'                => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'expected_etag_fingerprint'          => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'admission_fingerprint'              => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'proof_fingerprint'                  => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => 'UNI',
						'default' => null,
						'extra'   => '',
					),
					'created_by'                         => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'created_at'                         => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
				),
				'indexes' => array(
					'PRIMARY'            => array(
						'unique'  => true,
						'columns' => array( 'id' ),
					),
					'binding_uuid'       => array(
						'unique'  => true,
						'columns' => array( 'binding_uuid' ),
					),
					'proof_fingerprint'  => array(
						'unique'  => true,
						'columns' => array( 'proof_fingerprint' ),
					),
					'source_observation' => array(
						'unique'  => false,
						'columns' => array( 'source_object_uuid', 'source_configuration_generation', 'source_object_observation_revision', 'id' ),
					),
				),
			);
		}

		if ( self::V10_SCHEMA_VERSION <= $version ) {
			$descriptor['tables']['source_retention_cases']    = array(
				'columns' => array(
					'id'                                  => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'PRI',
						'default' => null,
						'extra'   => 'auto_increment',
					),
					'case_uuid'                           => array(
						'type'    => 'char(36)',
						'null'    => 'NO',
						'key'     => 'UNI',
						'default' => null,
						'extra'   => '',
					),
					'case_fingerprint'                    => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => 'UNI',
						'default' => null,
						'extra'   => '',
					),
					'binding_uuid'                        => array(
						'type'    => 'char(36)',
						'null'    => 'NO',
						'key'     => 'UNI',
						'default' => null,
						'extra'   => '',
					),
					'source_object_uuid'                  => array(
						'type'    => 'char(36)',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'source_configuration_generation'     => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'opening_binding_revision'            => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'opening_binding_fingerprint'         => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'lifecycle_state'                     => array(
						'type'    => 'varchar(24)',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => 'open',
						'extra'   => '',
					),
					'revision'                            => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => '1',
						'extra'   => '',
					),
					'quarantine_review_fingerprint'       => array(
						'type'    => 'char(64)',
						'null'    => 'YES',
						'key'     => 'UNI',
						'default' => null,
						'extra'   => '',
					),
					'quarantine_policy_fingerprint'       => array(
						'type'    => 'char(64)',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'quarantine_confirmation_fingerprint' => array(
						'type'    => 'char(64)',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'quarantined_binding_revision'        => array(
						'type'    => 'bigint unsigned',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'quarantined_binding_fingerprint'     => array(
						'type'    => 'char(64)',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'created_at'                          => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'updated_at'                          => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'quarantined_at'                      => array(
						'type'    => 'datetime',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
				),
				'indexes' => array(
					'PRIMARY'                       => array(
						'unique'  => true,
						'columns' => array( 'id' ),
					),
					'case_uuid'                     => array(
						'unique'  => true,
						'columns' => array( 'case_uuid' ),
					),
					'case_fingerprint'              => array(
						'unique'  => true,
						'columns' => array( 'case_fingerprint' ),
					),
					'binding_uuid'                  => array(
						'unique'  => true,
						'columns' => array( 'binding_uuid' ),
					),
					'quarantine_review_fingerprint' => array(
						'unique'  => true,
						'columns' => array( 'quarantine_review_fingerprint' ),
					),
					'source_lifecycle'              => array(
						'unique'  => false,
						'columns' => array( 'source_object_uuid', 'lifecycle_state', 'id' ),
					),
					'lifecycle_updated'             => array(
						'unique'  => false,
						'columns' => array( 'lifecycle_state', 'updated_at', 'id' ),
					),
				),
			);
			$descriptor['tables']['source_retention_evidence'] = array(
				'columns' => array(
					'id'                                 => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'PRI',
						'default' => null,
						'extra'   => 'auto_increment',
					),
					'case_id'                            => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'binding_uuid'                       => array(
						'type'    => 'char(36)',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'source_object_uuid'                 => array(
						'type'    => 'char(36)',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'binding_revision'                   => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'binding_fingerprint'                => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'source_configuration_generation'    => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'source_object_observation_revision' => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'fact_kind'                          => array(
						'type'    => 'varchar(32)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'evidence_fingerprint'               => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => 'UNI',
						'default' => null,
						'extra'   => '',
					),
					'created_at'                         => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
				),
				'indexes' => array(
					'PRIMARY'              => array(
						'unique'  => true,
						'columns' => array( 'id' ),
					),
					'evidence_fingerprint' => array(
						'unique'  => true,
						'columns' => array( 'evidence_fingerprint' ),
					),
					'case_evidence'        => array(
						'unique'  => false,
						'columns' => array( 'case_id', 'id' ),
					),
					'binding_revision'     => array(
						'unique'  => false,
						'columns' => array( 'binding_uuid', 'binding_revision', 'id' ),
					),
					'source_observation'   => array(
						'unique'  => false,
						'columns' => array( 'source_object_uuid', 'source_configuration_generation', 'source_object_observation_revision', 'id' ),
					),
				),
			);
			$descriptor['tables']['source_retention_reviews']  = array(
				'columns' => array(
					'id'                        => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'PRI',
						'default' => null,
						'extra'   => 'auto_increment',
					),
					'case_id'                   => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'evidence_id'               => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'binding_uuid'              => array(
						'type'    => 'char(36)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'binding_revision'          => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'binding_fingerprint'       => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'evidence_fingerprint'      => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'disposition'               => array(
						'type'    => 'varchar(32)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'actor_id'                  => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'review_intent_fingerprint' => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => 'UNI',
						'default' => null,
						'extra'   => '',
					),
					'created_at'                => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
				),
				'indexes' => array(
					'PRIMARY'                   => array(
						'unique'  => true,
						'columns' => array( 'id' ),
					),
					'review_intent_fingerprint' => array(
						'unique'  => true,
						'columns' => array( 'review_intent_fingerprint' ),
					),
					'case_review'               => array(
						'unique'  => false,
						'columns' => array( 'case_id', 'id' ),
					),
					'evidence_review'           => array(
						'unique'  => false,
						'columns' => array( 'evidence_id', 'id' ),
					),
					'actor_created'             => array(
						'unique'  => false,
						'columns' => array( 'actor_id', 'created_at', 'id' ),
					),
				),
			);
		}

		if ( self::V11_SCHEMA_VERSION <= $version ) {
			$descriptor['tables']['managed_blob_cleanup_requests'] = array(
				'columns' => array(
					'id'                          => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'PRI',
						'default' => null,
						'extra'   => 'auto_increment',
					),
					'request_uuid'                => array(
						'type'    => 'char(36)',
						'null'    => 'NO',
						'key'     => 'UNI',
						'default' => null,
						'extra'   => '',
					),
					'request_intent_fingerprint'  => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => 'UNI',
						'default' => null,
						'extra'   => '',
					),
					'request_fingerprint'         => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => 'UNI',
						'default' => null,
						'extra'   => '',
					),
					'blob_uuid'                   => array(
						'type'    => 'char(36)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'blob_revision'               => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'blob_snapshot_fingerprint'   => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'store_kind'                  => array(
						'type'    => 'varchar(32)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'store_ref_fingerprint'       => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'object_ref_fingerprint'      => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'integrity_algorithm'         => array(
						'type'    => 'varchar(32)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'integrity_fingerprint'       => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'size_bytes'                  => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'media_type'                  => array(
						'type'    => 'varchar(191)',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'blob_lifecycle_state'        => array(
						'type'    => 'varchar(24)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'binding_reference_count'     => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'application_reference_count' => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'cleanup_job_reference_count' => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'reference_audit_fingerprint' => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => 'UNI',
						'default' => null,
						'extra'   => '',
					),
					'actor_id'                    => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'lifecycle_state'             => array(
						'type'    => 'varchar(24)',
						'null'    => 'NO',
						'key'     => '',
						'default' => 'requested',
						'extra'   => '',
					),
					'revision'                    => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => '1',
						'extra'   => '',
					),
					'created_at'                  => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'updated_at'                  => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
				),
				'indexes' => array(
					'PRIMARY'                     => array(
						'unique'  => true,
						'columns' => array( 'id' ),
					),
					'request_uuid'                => array(
						'unique'  => true,
						'columns' => array( 'request_uuid' ),
					),
					'request_intent_fingerprint'  => array(
						'unique'  => true,
						'columns' => array( 'request_intent_fingerprint' ),
					),
					'request_fingerprint'         => array(
						'unique'  => true,
						'columns' => array( 'request_fingerprint' ),
					),
					'blob_revision'               => array(
						'unique'  => true,
						'columns' => array( 'blob_uuid', 'blob_revision' ),
					),
					'reference_audit_fingerprint' => array(
						'unique'  => true,
						'columns' => array( 'reference_audit_fingerprint' ),
					),
					'actor_created'               => array(
						'unique'  => false,
						'columns' => array( 'actor_id', 'created_at', 'id' ),
					),
					'lifecycle_created'           => array(
						'unique'  => false,
						'columns' => array( 'lifecycle_state', 'created_at', 'id' ),
					),
				),
			);
		}

		if ( self::V12_SCHEMA_VERSION <= $version ) {
			$descriptor['tables']['source_objects']['columns']['provider_file_id'] = array(
				'type'    => 'varchar(191)',
				'null'    => 'YES',
				'key'     => 'MUL',
				'default' => null,
				'extra'   => '',
			);
			$descriptor['tables']['source_objects']['columns']['local_identity'] = array(
				'type'    => 'varchar(64)',
				'null'    => 'YES',
				'key'     => 'MUL',
				'default' => null,
				'extra'   => '',
			);
			$descriptor['tables']['source_objects']['columns']['sample_fingerprint'] = array(
				'type'    => 'char(32)',
				'null'    => 'YES',
				'key'     => '',
				'default' => null,
				'extra'   => '',
			);
			$descriptor['tables']['source_objects']['indexes']['source_provider_file'] = array(
				'unique'  => false,
				'columns' => array( 'source_id', 'provider_file_id' ),
			);
			$descriptor['tables']['source_objects']['indexes']['source_local_identity'] = array(
				'unique'  => false,
				'columns' => array( 'source_id', 'local_identity' ),
			);
			$descriptor['tables']['source_objects']['indexes']['source_size_sample'] = array(
				'unique'  => false,
				'columns' => array( 'source_id', 'size_bytes', 'sample_fingerprint' ),
			);
			$descriptor['tables']['source_scan_sessions']['columns']['active_source_id'] = array(
				'type'    => 'bigint unsigned',
				'null'    => 'YES',
				'key'     => 'UNI',
				'default' => null,
				'extra'   => '',
			);
			$descriptor['tables']['source_scan_sessions']['indexes']['active_source'] = array(
				'unique'  => true,
				'columns' => array( 'active_source_id' ),
			);
			$descriptor['tables']['source_version_links'] = array(
				'columns' => array(
					'id'                          => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'PRI',
						'default' => null,
						'extra'   => 'auto_increment',
					),
					'link_uuid'                   => array(
						'type'    => 'char(36)',
						'null'    => 'NO',
						'key'     => 'UNI',
						'default' => null,
						'extra'   => '',
					),
					'item_id'                     => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'item_version_id'             => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'UNI',
						'default' => null,
						'extra'   => '',
					),
					'source_id'                   => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'source_object_id'            => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'link_mode'                   => array(
						'type'    => 'varchar(16)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'link_state'                  => array(
						'type'    => 'varchar(24)',
						'null'    => 'NO',
						'key'     => '',
						'default' => 'current',
						'extra'   => '',
					),
					'accepted_observation_revision' => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'accepted_size_bytes'         => array(
						'type'    => 'bigint unsigned',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'accepted_etag_fingerprint'   => array(
						'type'    => 'char(64)',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'accepted_sample_fingerprint' => array(
						'type'    => 'char(32)',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'accepted_full_hash'          => array(
						'type'    => 'char(32)',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'revision'                    => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => '1',
						'extra'   => '',
					),
					'created_by'                  => array(
						'type'    => 'bigint unsigned',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'updated_by'                  => array(
						'type'    => 'bigint unsigned',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'created_at'                  => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'updated_at'                  => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
				),
				'indexes' => array(
					'PRIMARY'     => array(
						'unique'  => true,
						'columns' => array( 'id' ),
					),
					'link_uuid'   => array(
						'unique'  => true,
						'columns' => array( 'link_uuid' ),
					),
					'item_version' => array(
						'unique'  => true,
						'columns' => array( 'item_version_id' ),
					),
					'object_state' => array(
						'unique'  => false,
						'columns' => array( 'source_object_id', 'link_state', 'id' ),
					),
					'source_state' => array(
						'unique'  => false,
						'columns' => array( 'source_id', 'link_state', 'id' ),
					),
					'item_links'  => array(
						'unique'  => false,
						'columns' => array( 'item_id', 'id' ),
					),
				),
			);
			$descriptor['tables']['source_link_events'] = array(
				'columns' => array(
					'id'                   => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'PRI',
						'default' => null,
						'extra'   => 'auto_increment',
					),
					'link_id'              => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'link_revision'        => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'event_kind'           => array(
						'type'    => 'varchar(24)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'from_object_id'       => array(
						'type'    => 'bigint unsigned',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'to_object_id'         => array(
						'type'    => 'bigint unsigned',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'evidence_fingerprint' => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'reason_code'          => array(
						'type'    => 'varchar(64)',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'scan_id'              => array(
						'type'    => 'bigint unsigned',
						'null'    => 'YES',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'actor_id'             => array(
						'type'    => 'bigint unsigned',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'created_at'           => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
				),
				'indexes' => array(
					'PRIMARY'       => array(
						'unique'  => true,
						'columns' => array( 'id' ),
					),
					'link_revision' => array(
						'unique'  => true,
						'columns' => array( 'link_id', 'link_revision' ),
					),
					'scan_events'   => array(
						'unique'  => false,
						'columns' => array( 'scan_id', 'id' ),
					),
				),
			);
			$descriptor['tables']['source_folders'] = array(
				'columns' => array(
					'id'                              => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'PRI',
						'default' => null,
						'extra'   => 'auto_increment',
					),
					'source_id'                       => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'source_configuration_generation' => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'locator_ref'                     => array(
						'type'    => 'varbinary(4096)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'locator_fingerprint'             => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'parent_folder_id'                => array(
						'type'    => 'bigint unsigned',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'folder_state'                    => array(
						'type'    => 'varchar(24)',
						'null'    => 'NO',
						'key'     => '',
						'default' => 'present',
						'extra'   => '',
					),
					'change_tag_fingerprint'           => array(
						'type'    => 'char(64)',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'staged_change_tag_fingerprint'    => array(
						'type'    => 'char(64)',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'staged_scan_id'                  => array(
						'type'    => 'bigint unsigned',
						'null'    => 'YES',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'mount_kind'                      => array(
						'type'    => 'varchar(24)',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'contains_unreliable_mount'       => array(
						'type'    => 'tinyint',
						'null'    => 'NO',
						'key'     => '',
						'default' => '0',
						'extra'   => '',
					),
					'last_listed_scan_id'              => array(
						'type'    => 'bigint unsigned',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'revision'                        => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => '1',
						'extra'   => '',
					),
					'created_at'                      => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'updated_at'                      => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
				),
				'indexes' => array(
					'PRIMARY'     => array(
						'unique'  => true,
						'columns' => array( 'id' ),
					),
					'source_locator' => array(
						'unique'  => true,
						'columns' => array( 'source_id', 'locator_fingerprint' ),
					),
					'source_parent'  => array(
						'unique'  => false,
						'columns' => array( 'source_id', 'parent_folder_id', 'id' ),
					),
					'staged_scan'    => array(
						'unique'  => false,
						'columns' => array( 'staged_scan_id', 'id' ),
					),
				),
			);
			$descriptor['tables']['source_proposals'] = array(
				'columns' => array(
					'id'                  => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'PRI',
						'default' => null,
						'extra'   => 'auto_increment',
					),
					'proposal_uuid'       => array(
						'type'    => 'char(36)',
						'null'    => 'NO',
						'key'     => 'UNI',
						'default' => null,
						'extra'   => '',
					),
					'source_id'           => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'proposal_kind'       => array(
						'type'    => 'varchar(32)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'proposal_state'      => array(
						'type'    => 'varchar(24)',
						'null'    => 'NO',
						'key'     => '',
						'default' => 'open',
						'extra'   => '',
					),
					'revision'            => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => '1',
						'extra'   => '',
					),
					'payload'             => array(
						'type'    => 'longtext',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'payload_fingerprint' => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'first_scan_id'       => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'last_scan_id'        => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'decided_by'          => array(
						'type'    => 'bigint unsigned',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'decided_at'          => array(
						'type'    => 'datetime',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'created_at'          => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'updated_at'          => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
				),
				'indexes' => array(
					'PRIMARY'           => array(
						'unique'  => true,
						'columns' => array( 'id' ),
					),
					'proposal_uuid'     => array(
						'unique'  => true,
						'columns' => array( 'proposal_uuid' ),
					),
					'source_state_kind' => array(
						'unique'  => false,
						'columns' => array( 'source_id', 'proposal_state', 'proposal_kind', 'id' ),
					),
					'last_scan'         => array(
						'unique'  => false,
						'columns' => array( 'last_scan_id', 'id' ),
					),
				),
			);
			$descriptor['tables']['source_proposal_objects'] = array(
				'columns' => array(
					'id'               => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'PRI',
						'default' => null,
						'extra'   => 'auto_increment',
					),
					'proposal_id'      => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'source_object_id' => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'object_role'      => array(
						'type'    => 'varchar(24)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'created_at'       => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
				),
				'indexes' => array(
					'PRIMARY'           => array(
						'unique'  => true,
						'columns' => array( 'id' ),
					),
					'proposal_object'   => array(
						'unique'  => true,
						'columns' => array( 'proposal_id', 'source_object_id' ),
					),
					'object_proposals'  => array(
						'unique'  => false,
						'columns' => array( 'source_object_id', 'proposal_id' ),
					),
				),
			);
			$descriptor['tables']['source_apply_reservations'] = array(
				'columns' => array(
					'id'                  => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'PRI',
						'default' => null,
						'extra'   => 'auto_increment',
					),
					'proposal_id'         => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'UNI',
						'default' => null,
						'extra'   => '',
					),
					'proposal_revision'   => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'creation_key'        => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => 'UNI',
						'default' => null,
						'extra'   => '',
					),
					'reservation_state'   => array(
						'type'    => 'varchar(24)',
						'null'    => 'NO',
						'key'     => '',
						'default' => 'reserved',
						'extra'   => '',
					),
					'item_id'             => array(
						'type'    => 'bigint unsigned',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'progress'            => array(
						'type'    => 'longtext',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'actor_id'            => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'revision'            => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => '1',
						'extra'   => '',
					),
					'created_at'          => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'updated_at'          => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
				),
				'indexes' => array(
					'PRIMARY'      => array(
						'unique'  => true,
						'columns' => array( 'id' ),
					),
					'proposal_id'  => array(
						'unique'  => true,
						'columns' => array( 'proposal_id' ),
					),
					'creation_key' => array(
						'unique'  => true,
						'columns' => array( 'creation_key' ),
					),
				),
			);
			$descriptor['tables']['source_ignores'] = array(
				'columns' => array(
					'id'                  => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'PRI',
						'default' => null,
						'extra'   => 'auto_increment',
					),
					'source_id'           => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'locator_fingerprint' => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'actor_id'            => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'created_at'          => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
				),
				'indexes' => array(
					'PRIMARY'        => array(
						'unique'  => true,
						'columns' => array( 'id' ),
					),
					'source_locator' => array(
						'unique'  => true,
						'columns' => array( 'source_id', 'locator_fingerprint' ),
					),
				),
			);
		}

		if ( self::V13_SCHEMA_VERSION <= $version ) {
			$descriptor['tables']['source_object_analyses'] = array(
				'columns' => array(
					'id'                   => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'PRI',
						'default' => null,
						'extra'   => 'auto_increment',
					),
					'source_object_id'     => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'UNI',
						'default' => null,
						'extra'   => '',
					),
					'source_id'            => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'observation_revision' => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'analyser_version'     => array(
						'type'    => 'int unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'state'                => array(
						'type'    => 'varchar(24)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'reason_code'          => array(
						'type'    => 'varchar(64)',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'attempts'             => array(
						'type'    => 'int unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'scan_id'              => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'format'               => array(
						'type'    => 'varchar(32)',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'size_bytes'           => array(
						'type'    => 'bigint unsigned',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'sample_fingerprint'   => array(
						'type'    => 'char(32)',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'full_hash'            => array(
						'type'    => 'char(32)',
						'null'    => 'YES',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'metadata'             => array(
						'type'    => 'longtext',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'metadata_fingerprint' => array(
						'type'    => 'char(64)',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'folder_fingerprint'   => array(
						'type'    => 'char(64)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'needs_grouping'       => array(
						'type'    => 'tinyint',
						'null'    => 'NO',
						'key'     => '',
						'default' => '1',
						'extra'   => '',
					),
					'created_at'           => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'updated_at'           => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
				),
				'indexes' => array(
					'PRIMARY'         => array(
						'unique'  => true,
						'columns' => array( 'id' ),
					),
					'source_object'   => array(
						'unique'  => true,
						'columns' => array( 'source_object_id' ),
					),
					'source_state'    => array(
						'unique'  => false,
						'columns' => array( 'source_id', 'state', 'id' ),
					),
					'full_hash'       => array(
						'unique'  => false,
						'columns' => array( 'full_hash' ),
					),
					'source_folder'   => array(
						'unique'  => false,
						'columns' => array( 'source_id', 'folder_fingerprint' ),
					),
					'source_grouping' => array(
						'unique'  => false,
						'columns' => array( 'source_id', 'needs_grouping', 'folder_fingerprint' ),
					),
				),
			);
		}

		if ( self::SCHEMA_VERSION <= $version ) {
			$descriptor['tables']['catalogue_sources']['columns']['lookups'] = array(
				'type'    => 'tinyint unsigned',
				'null'    => 'NO',
				'key'     => '',
				'default' => '0',
				'extra'   => '',
			);
			$descriptor['tables']['source_lookups']                        = array(
				'columns' => array(
					'id'              => array(
						'type'    => 'bigint unsigned',
						'null'    => 'NO',
						'key'     => 'PRI',
						'default' => null,
						'extra'   => 'auto_increment',
					),
					'identifier_kind' => array(
						'type'    => 'varchar(8)',
						'null'    => 'NO',
						'key'     => 'MUL',
						'default' => null,
						'extra'   => '',
					),
					'identifier'      => array(
						'type'    => 'varchar(191)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'state'           => array(
						'type'    => 'varchar(24)',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'record'          => array(
						'type'    => 'longtext',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'provider'        => array(
						'type'    => 'varchar(32)',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'attempts'        => array(
						'type'    => 'int unsigned',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'looked_up_at'    => array(
						'type'    => 'datetime',
						'null'    => 'NO',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
					'try_again_at'    => array(
						'type'    => 'datetime',
						'null'    => 'YES',
						'key'     => '',
						'default' => null,
						'extra'   => '',
					),
				),
				'indexes' => array(
					'PRIMARY'    => array(
						'unique'  => true,
						'columns' => array( 'id' ),
					),
					'identifier' => array(
						'unique'  => true,
						'columns' => array( 'identifier_kind', 'identifier' ),
					),
				),
			);
		}

		return $descriptor;
	}

	/**
	 * Inspect one addressable source-boundary schema version. Existing legacy
	 * Free Library tables are intentionally outside these scoped families.
	 *
	 * @param int|null $version Null selects the current schema version.
	 * @return array<string,mixed>
	 */
	public static function inspect( ?int $version = null ) {
		global $wpdb;

		$tables = self::table_names();
		if ( null === $tables || ! is_object( $wpdb ) ) {
			return self::unavailable_report( 'wpdb_unavailable' );
		}

		$schema  = self::schema_descriptor( $version );
		$version = $schema['schema_version'];
		if ( empty( $schema['tables'] ) ) {
			return self::unavailable_report( 'unsupported_schema_version' );
		}
		$report              = array(
			'schema_version' => $version,
			'schema_state'   => 'absent',
			'tables'         => array(),
			'extra_tables'   => array(),
			'errors'         => array(),
		);
		$seen_tables         = array();
		$physical_to_logical = array_flip( $tables );

		foreach ( array( 'catalogue_', 'source_', 'managed_', 'durable_', 'direct_', 'blob_' ) as $family ) {
			$prefix = self::prefix_for_family( $wpdb, $family );
			if ( null === $prefix ) {
				$report['errors'][] = 'table_probe_failed';
				continue;
			}
			$rows = self::read_results( $wpdb, self::prepare( $wpdb, 'SHOW TABLES LIKE %s', $prefix . '%' ) );
			if ( null === $rows ) {
				$report['errors'][] = 'table_probe_failed';
				continue;
			}
			foreach ( $rows as $row ) {
				$name = self::row_first_value( $row );
				if ( '' === $name || 0 !== strpos( $name, $prefix ) ) {
					continue;
				}
				if ( ! isset( $physical_to_logical[ $name ] ) ) {
					$report['extra_tables'][] = substr( $name, strlen( $wpdb->prefix . self::TABLE_PREFIX_SUFFIX ) );
					continue;
				}
				$seen_tables[ $physical_to_logical[ $name ] ] = true;
			}
		}

		foreach ( $seen_tables as $logical => $_present ) {
			if ( ! isset( $schema['tables'][ $logical ] ) ) {
				$report['extra_tables'][] = $logical;
			}
		}
		$report['extra_tables'] = array_values( array_unique( $report['extra_tables'] ) );
		sort( $report['extra_tables'] );

		$ready_count = 0;
		foreach ( $schema['tables'] as $logical => $_expected_table ) {
			$table        = $tables[ $logical ];
			$expected     = $schema['tables'][ $logical ];
			$table_report = array(
				'state'              => 'missing',
				'missing_columns'    => array(),
				'extra_columns'      => array(),
				'mismatched_columns' => array(),
				'missing_indexes'    => array(),
				'extra_indexes'      => array(),
				'mismatched_indexes' => array(),
				'engine'             => 'unknown',
			);
			if ( ! isset( $seen_tables[ $logical ] ) ) {
				$report['tables'][ $logical ] = $table_report;
				continue;
			}

			$columns = self::read_results( $wpdb, "SHOW COLUMNS FROM {$table}" );
			$indexes = self::read_results( $wpdb, "SHOW INDEX FROM {$table}" );
			$engine  = self::read_engine( $wpdb, $table );
			if ( null === $columns || null === $indexes || null === $engine ) {
				$table_report['state']        = 'unavailable';
				$report['errors'][]           = null === $columns ? 'column_probe_failed' : ( null === $indexes ? 'index_probe_failed' : 'engine_probe_failed' );
				$report['tables'][ $logical ] = $table_report;
				continue;
			}

			$actual_columns = array();
			foreach ( $columns as $row ) {
				$field           = self::row_value( $row, 'Field' );
				$default_present = false;
				$default         = self::row_raw_value( $row, 'Default', $default_present );
				if ( '' === $field || ! $default_present ) {
					$table_report['state'] = 'unavailable';
					$report['errors'][]    = 'column_probe_failed';
					continue 2;
				}
				$actual_columns[ $field ] = array(
					'type'    => self::normalize_type( self::row_value( $row, 'Type' ) ),
					'null'    => strtoupper( self::row_value( $row, 'Null' ) ),
					'key'     => strtoupper( self::row_value( $row, 'Key' ) ),
					'default' => self::normalize_default( $default ),
					'extra'   => strtolower( self::row_value( $row, 'Extra' ) ),
				);
			}
			$expected_columns                = $expected['columns'];
			$actual_names                    = array_keys( $actual_columns );
			$expected_names                  = array_keys( $expected_columns );
			$table_report['missing_columns'] = array_values( array_diff( $expected_names, $actual_names ) );
			$table_report['extra_columns']   = array_values( array_diff( $actual_names, $expected_names ) );
			foreach ( $expected_columns as $column => $definition ) {
				// SHOW COLUMNS exposes Key only as a derived convenience and
				// engines differ on whether trailing composite-key columns
				// receive MUL.  SHOW INDEX below is the authoritative,
				// exact index contract, so do not treat this derived field as
				// an independent column mismatch.
				$actual_definition = isset( $actual_columns[ $column ] ) ? $actual_columns[ $column ] : null;
				if ( is_array( $actual_definition ) ) {
					unset( $actual_definition['key'], $definition['key'] );
				}
				if ( null !== $actual_definition && $actual_definition !== $definition ) {
					$table_report['mismatched_columns'][] = $column;
				}
			}
			if ( $actual_names !== $expected_names ) {
				$table_report['mismatched_columns'][] = 'column_order';
			}

			$actual_indexes = self::normalize_indexes( $indexes );
			if ( null === $actual_indexes ) {
				$table_report['state']        = 'unavailable';
				$report['errors'][]           = 'index_probe_failed';
				$report['tables'][ $logical ] = $table_report;
				continue;
			}
			$expected_indexes                = $expected['indexes'];
			$table_report['missing_indexes'] = array_values( array_diff( array_keys( $expected_indexes ), array_keys( $actual_indexes ) ) );
			$table_report['extra_indexes']   = array_values( array_diff( array_keys( $actual_indexes ), array_keys( $expected_indexes ) ) );
			foreach ( $expected_indexes as $index => $definition ) {
				if ( isset( $actual_indexes[ $index ] ) && $actual_indexes[ $index ] !== $definition ) {
					$table_report['mismatched_indexes'][] = $index;
				}
			}

			$table_report['engine'] = strtolower( (string) $engine );
			$issues                 = array_merge( $table_report['missing_columns'], $table_report['extra_columns'], $table_report['mismatched_columns'], $table_report['missing_indexes'], $table_report['extra_indexes'], $table_report['mismatched_indexes'] );
			$table_report['state']  = ( 'innodb' === $table_report['engine'] && array() === $issues ) ? 'ready' : 'mismatch';
			if ( 'ready' === $table_report['state'] ) {
				++$ready_count;
			}
			$report['tables'][ $logical ] = $table_report;
		}

		$report['errors'] = array_values( array_unique( $report['errors'] ) );
		if ( array() !== $report['errors'] || 0 < count(
			array_filter(
				$report['tables'],
				static function ( $table ) {
					return 'unavailable' === $table['state']; }
			)
		) ) {
			$report['schema_state'] = 'unavailable';
		} elseif ( count( $schema['tables'] ) === $ready_count && array() === $report['extra_tables'] ) {
			$report['schema_state'] = 'ready';
		} elseif ( 0 === $ready_count && 0 === count(
			array_filter(
				$report['tables'],
				static function ( $table ) {
					return 'mismatch' === $table['state'] || 'ready' === $table['state']; }
			)
		) && array() === $report['extra_tables'] ) {
			$report['schema_state'] = 'absent';
		} else {
			$report['schema_state'] = 'partial';
		}

		return $report;
	}

	/**
	 * Build canonical dbDelta statements for one addressable schema version.
	 * This is the only method that reads the charset/collation; it is called
	 * only by explicit apply or an offline rehearsal fixture.
	 *
	 * @param int|null $version Null selects the current schema version.
	 * @return array<string,string>|null
	 */
	public static function schema_sql( ?int $version = null ) {
		global $wpdb;

		$tables = self::table_names();
		if ( null === $tables || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_charset_collate' ) ) {
			return null;
		}
		$version = null === $version ? self::SCHEMA_VERSION : (int) $version;
		if ( ! in_array( $version, array( self::LEGACY_SCHEMA_VERSION, 2, 3, 4, 5, 6, 7, self::V8_SCHEMA_VERSION, self::V9_SCHEMA_VERSION, self::V10_SCHEMA_VERSION, self::V11_SCHEMA_VERSION, self::V12_SCHEMA_VERSION, self::V13_SCHEMA_VERSION, self::SCHEMA_VERSION ), true ) ) {
			return null;
		}
		$charset                  = (string) $wpdb->get_charset_collate();
		$sql                      = array();
		$sql['catalogue_sources'] = "CREATE TABLE {$tables['catalogue_sources']} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            source_uuid CHAR(36) NOT NULL,\n            source_type VARCHAR(32) NOT NULL,\n            label VARCHAR(191) NOT NULL,\n            enabled TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,\n            configuration_ref VARCHAR(191) NOT NULL,\n            credential_ref VARCHAR(191) DEFAULT NULL,\n            configuration_generation BIGINT UNSIGNED NOT NULL DEFAULT 1,\n            readiness_state VARCHAR(24) NOT NULL DEFAULT 'disabled',\n            readiness_code VARCHAR(64) DEFAULT NULL,\n            cursor_ref VARCHAR(191) DEFAULT NULL,\n            cursor_fingerprint CHAR(64) DEFAULT NULL,\n            revision BIGINT UNSIGNED NOT NULL DEFAULT 1,\n            created_by BIGINT UNSIGNED DEFAULT NULL,\n            updated_by BIGINT UNSIGNED DEFAULT NULL,\n            created_at DATETIME NOT NULL,\n            updated_at DATETIME NOT NULL,\n            PRIMARY KEY (id),\n            UNIQUE KEY source_uuid (source_uuid),\n            KEY enabled_readiness (enabled, readiness_state, id)\n        ) ENGINE=InnoDB {$charset};";
		$sql['source_objects']    = "CREATE TABLE {$tables['source_objects']} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            object_uuid CHAR(36) NOT NULL,\n            source_id BIGINT UNSIGNED NOT NULL,\n            source_configuration_generation BIGINT UNSIGNED NOT NULL,\n            identity_kind VARCHAR(32) NOT NULL,\n            identity_fingerprint CHAR(64) NOT NULL,\n            locator_ref VARCHAR(191) NOT NULL,\n            locator_fingerprint CHAR(64) NOT NULL,\n            observation_revision BIGINT UNSIGNED NOT NULL DEFAULT 1,\n            observation_state VARCHAR(24) NOT NULL DEFAULT 'unavailable',\n            display_name VARCHAR(191) NOT NULL,\n            media_type VARCHAR(191) DEFAULT NULL,\n            size_bytes BIGINT UNSIGNED DEFAULT NULL,\n            modified_at DATETIME DEFAULT NULL,\n            etag_fingerprint CHAR(64) DEFAULT NULL,\n            checksum_algorithm VARCHAR(32) DEFAULT NULL,\n            checksum_fingerprint CHAR(64) DEFAULT NULL,\n            first_observed_at DATETIME NOT NULL,\n            last_observed_at DATETIME NOT NULL,\n            created_at DATETIME NOT NULL,\n            updated_at DATETIME NOT NULL,\n            PRIMARY KEY (id),\n            UNIQUE KEY object_uuid (object_uuid),\n            UNIQUE KEY source_identity (source_id, identity_kind, identity_fingerprint),\n            KEY source_observation (source_id, observation_state, id),\n            KEY source_locator (source_id, locator_fingerprint)\n        ) ENGINE=InnoDB {$charset};";
		$sql['managed_blobs']     = "CREATE TABLE {$tables['managed_blobs']} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            blob_uuid CHAR(36) NOT NULL,\n            store_kind VARCHAR(32) NOT NULL,\n            store_ref VARCHAR(191) NOT NULL,\n            store_ref_fingerprint CHAR(64) NOT NULL,\n            object_ref VARCHAR(191) NOT NULL,\n            object_ref_fingerprint CHAR(64) NOT NULL,\n            integrity_algorithm VARCHAR(32) NOT NULL,\n            integrity_fingerprint CHAR(64) NOT NULL,\n            size_bytes BIGINT UNSIGNED NOT NULL,\n            media_type VARCHAR(191) DEFAULT NULL,\n            lifecycle_state VARCHAR(24) NOT NULL DEFAULT 'pending',\n            revision BIGINT UNSIGNED NOT NULL DEFAULT 1,\n            created_by BIGINT UNSIGNED DEFAULT NULL,\n            updated_by BIGINT UNSIGNED DEFAULT NULL,\n            created_at DATETIME NOT NULL,\n            updated_at DATETIME NOT NULL,\n            PRIMARY KEY (id),\n            UNIQUE KEY blob_uuid (blob_uuid),\n            UNIQUE KEY store_object (store_ref_fingerprint, object_ref_fingerprint),\n            KEY lifecycle (lifecycle_state, id)\n        ) ENGINE=InnoDB {$charset};";
		$sql['durable_jobs']      = "CREATE TABLE {$tables['durable_jobs']} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            job_uuid CHAR(36) NOT NULL,\n            job_kind VARCHAR(64) NOT NULL,\n            payload_schema_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,\n            idempotency_fingerprint CHAR(64) NOT NULL,\n            source_id BIGINT UNSIGNED DEFAULT NULL,\n            source_configuration_generation BIGINT UNSIGNED DEFAULT NULL,\n            state VARCHAR(24) NOT NULL DEFAULT 'queued',\n            revision BIGINT UNSIGNED NOT NULL DEFAULT 1,\n            attempt SMALLINT UNSIGNED NOT NULL DEFAULT 0,\n            max_attempts SMALLINT UNSIGNED NOT NULL DEFAULT 1,\n            checkpoint_revision BIGINT UNSIGNED NOT NULL DEFAULT 0,\n            checkpoint_fingerprint CHAR(64) DEFAULT NULL,\n            completed_units BIGINT UNSIGNED NOT NULL DEFAULT 0,\n            total_units BIGINT UNSIGNED DEFAULT NULL,\n            available_at DATETIME NOT NULL,\n            lease_owner_fingerprint CHAR(64) DEFAULT NULL,\n            lease_token_fingerprint CHAR(64) DEFAULT NULL,\n            lease_expires_at DATETIME DEFAULT NULL,\n            cancel_requested_at DATETIME DEFAULT NULL,\n            payload LONGTEXT NOT NULL,\n            checkpoint LONGTEXT DEFAULT NULL,\n            result LONGTEXT DEFAULT NULL,\n            reason_code VARCHAR(64) DEFAULT NULL,\n            error_fingerprint CHAR(64) DEFAULT NULL,\n            created_at DATETIME NOT NULL,\n            updated_at DATETIME NOT NULL,\n            terminal_at DATETIME DEFAULT NULL,\n            PRIMARY KEY (id),\n            UNIQUE KEY job_uuid (job_uuid),\n            UNIQUE KEY job_idempotency (job_kind, idempotency_fingerprint),\n            KEY state_available (state, available_at, id),\n            KEY source_generation (source_id, source_configuration_generation, state, id),\n            KEY lease_expiry (state, lease_expires_at, id)\n        ) ENGINE=InnoDB {$charset};";

		if ( 2 <= $version ) {
			$sql['source_configurations']    = "CREATE TABLE {$tables['source_configurations']} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            configuration_ref VARCHAR(64) NOT NULL,\n            source_uuid CHAR(36) NOT NULL,\n            source_type VARCHAR(32) NOT NULL,\n            configuration_schema_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,\n            configuration_generation BIGINT UNSIGNED NOT NULL,\n            payload LONGTEXT NOT NULL,\n            payload_fingerprint CHAR(64) NOT NULL,\n            created_by BIGINT UNSIGNED DEFAULT NULL,\n            created_at DATETIME NOT NULL,\n            PRIMARY KEY (id),\n            UNIQUE KEY configuration_ref (configuration_ref),\n            UNIQUE KEY source_generation (source_uuid, configuration_generation),\n            KEY type_generation (source_type, configuration_generation, id)\n        ) ENGINE=InnoDB {$charset};";
			$sql['source_secrets']           = "CREATE TABLE {$tables['source_secrets']} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            secret_ref VARCHAR(64) NOT NULL,\n            source_uuid CHAR(36) NOT NULL,\n            secret_kind VARCHAR(32) NOT NULL,\n            envelope_schema_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,\n            algorithm VARCHAR(32) NOT NULL,\n            key_id VARCHAR(64) NOT NULL,\n            nonce CHAR(32) NOT NULL,\n            ciphertext LONGTEXT NOT NULL,\n            state VARCHAR(24) NOT NULL DEFAULT 'active',\n            revision BIGINT UNSIGNED NOT NULL DEFAULT 1,\n            created_by BIGINT UNSIGNED DEFAULT NULL,\n            updated_by BIGINT UNSIGNED DEFAULT NULL,\n            created_at DATETIME NOT NULL,\n            updated_at DATETIME NOT NULL,\n            PRIMARY KEY (id),\n            UNIQUE KEY secret_ref (secret_ref),\n            KEY source_state (source_uuid, state, id),\n            KEY key_state (key_id, state, id)\n        ) ENGINE=InnoDB {$charset};";
			$sql['catalogue_asset_bindings'] = "CREATE TABLE {$tables['catalogue_asset_bindings']} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            binding_uuid CHAR(36) NOT NULL,\n            item_id BIGINT UNSIGNED NOT NULL,\n            item_version_id BIGINT UNSIGNED NOT NULL,\n            asset_kind VARCHAR(24) NOT NULL,\n            source_object_uuid CHAR(36) DEFAULT NULL,\n            managed_blob_uuid CHAR(36) DEFAULT NULL,\n            source_configuration_generation BIGINT UNSIGNED DEFAULT NULL,\n            binding_revision BIGINT UNSIGNED NOT NULL DEFAULT 1,\n            binding_fingerprint CHAR(64) NOT NULL,\n            state VARCHAR(24) NOT NULL DEFAULT 'active',\n            created_by BIGINT UNSIGNED DEFAULT NULL,\n            updated_by BIGINT UNSIGNED DEFAULT NULL,\n            created_at DATETIME NOT NULL,\n            updated_at DATETIME NOT NULL,\n            PRIMARY KEY (id),\n            UNIQUE KEY binding_uuid (binding_uuid),\n            UNIQUE KEY item_version (item_version_id),\n            KEY item_state (item_id, state, id),\n            KEY source_target (source_object_uuid, state, id),\n            KEY blob_target (managed_blob_uuid, state, id)\n        ) ENGINE=InnoDB {$charset};";
		}

		if ( 3 <= $version ) {
			$sql['source_objects']       = str_replace(
				array( 'locator_ref VARCHAR(191)', 'display_name VARCHAR(191)' ),
				array( 'locator_ref VARBINARY(4096)', 'display_name VARBINARY(764)' ),
				$sql['source_objects']
			);
			$sql['source_scan_sessions'] = "CREATE TABLE {$tables['source_scan_sessions']} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            scan_ref VARCHAR(191) NOT NULL,\n            scan_fingerprint CHAR(64) NOT NULL,\n            source_id BIGINT UNSIGNED NOT NULL,\n            source_configuration_generation BIGINT UNSIGNED NOT NULL,\n            traversal_contract_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,\n            traversal_policy_fingerprint CHAR(64) NOT NULL,\n            lifecycle_state VARCHAR(24) NOT NULL DEFAULT 'prepared',\n            revision BIGINT UNSIGNED NOT NULL DEFAULT 1,\n            cursor_state LONGTEXT NOT NULL,\n            cursor_fingerprint CHAR(64) NOT NULL,\n            examined_count BIGINT UNSIGNED NOT NULL DEFAULT 0,\n            observed_count BIGINT UNSIGNED NOT NULL DEFAULT 0,\n            finding_count BIGINT UNSIGNED NOT NULL DEFAULT 0,\n            created_by BIGINT UNSIGNED DEFAULT NULL,\n            updated_by BIGINT UNSIGNED DEFAULT NULL,\n            created_at DATETIME NOT NULL,\n            updated_at DATETIME NOT NULL,\n            completed_at DATETIME DEFAULT NULL,\n            PRIMARY KEY (id),\n            UNIQUE KEY scan_fingerprint (scan_fingerprint),\n            KEY source_state (source_id, lifecycle_state, id)\n        ) ENGINE=InnoDB {$charset};";
			$sql['source_scan_entries']  = "CREATE TABLE {$tables['source_scan_entries']} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            scan_id BIGINT UNSIGNED NOT NULL,\n            source_object_id BIGINT UNSIGNED NOT NULL,\n            source_object_observation_revision BIGINT UNSIGNED NOT NULL,\n            entry_state VARCHAR(24) NOT NULL DEFAULT 'observed',\n            evidence_fingerprint CHAR(64) NOT NULL,\n            reason_code VARCHAR(64) DEFAULT NULL,\n            created_at DATETIME NOT NULL,\n            PRIMARY KEY (id),\n            UNIQUE KEY scan_object (scan_id, source_object_id),\n            KEY object_scan (source_object_id, scan_id)\n        ) ENGINE=InnoDB {$charset};";
		}

		if ( 4 <= $version ) {
			$sql['source_scan_entries'] = "CREATE TABLE {$tables['source_scan_entries']} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            scan_id BIGINT UNSIGNED NOT NULL,\n            entry_fingerprint CHAR(64) NOT NULL,\n            source_object_id BIGINT UNSIGNED DEFAULT NULL,\n            source_object_observation_revision BIGINT UNSIGNED DEFAULT NULL,\n            entry_state VARCHAR(24) NOT NULL DEFAULT 'observed',\n            evidence_fingerprint CHAR(64) NOT NULL,\n            reason_code VARCHAR(64) DEFAULT NULL,\n            created_at DATETIME NOT NULL,\n            PRIMARY KEY (id),\n            UNIQUE KEY scan_object (scan_id, source_object_id),\n            KEY object_scan (source_object_id, scan_id),\n            UNIQUE KEY scan_entry (scan_id, entry_fingerprint)\n        ) ENGINE=InnoDB {$charset};";
		}

		if ( 5 <= $version ) {
			$sql['source_scan_spools']        = "CREATE TABLE {$tables['source_scan_spools']} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            spool_uuid CHAR(36) NOT NULL,\n            scan_id BIGINT UNSIGNED NOT NULL,\n            directory_fingerprint CHAR(64) NOT NULL,\n            directory_identity_fingerprint CHAR(64) NOT NULL,\n            producer_kind VARCHAR(32) NOT NULL,\n            producer_contract_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,\n            producer_state_fingerprint CHAR(64) DEFAULT NULL,\n            manifest_fingerprint CHAR(64) DEFAULT NULL,\n            lifecycle_state VARCHAR(24) NOT NULL DEFAULT 'building',\n            revision BIGINT UNSIGNED NOT NULL DEFAULT 1,\n            entry_quota BIGINT UNSIGNED NOT NULL,\n            byte_quota BIGINT UNSIGNED NOT NULL,\n            expected_entry_count BIGINT UNSIGNED DEFAULT NULL,\n            expected_byte_count BIGINT UNSIGNED DEFAULT NULL,\n            persisted_entry_count BIGINT UNSIGNED NOT NULL DEFAULT 0,\n            persisted_byte_count BIGINT UNSIGNED NOT NULL DEFAULT 0,\n            created_by BIGINT UNSIGNED DEFAULT NULL,\n            updated_by BIGINT UNSIGNED DEFAULT NULL,\n            created_at DATETIME NOT NULL,\n            updated_at DATETIME NOT NULL,\n            ready_at DATETIME DEFAULT NULL,\n            terminal_at DATETIME DEFAULT NULL,\n            PRIMARY KEY (id),\n            UNIQUE KEY spool_uuid (spool_uuid),\n            UNIQUE KEY scan_directory (scan_id, directory_fingerprint),\n            KEY scan_state (scan_id, lifecycle_state, id),\n            KEY lifecycle_updated (lifecycle_state, updated_at, id)\n        ) ENGINE=InnoDB {$charset};";
			$sql['source_scan_spool_entries'] = "CREATE TABLE {$tables['source_scan_spool_entries']} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            spool_id BIGINT UNSIGNED NOT NULL,\n            ordinal BIGINT UNSIGNED NOT NULL,\n            entry_name VARBINARY(4096) NOT NULL,\n            entry_fingerprint CHAR(64) NOT NULL,\n            created_at DATETIME NOT NULL,\n            PRIMARY KEY (id),\n            UNIQUE KEY spool_ordinal (spool_id, ordinal),\n            UNIQUE KEY spool_entry (spool_id, entry_fingerprint)\n        ) ENGINE=InnoDB {$charset};";
		}

		if ( 6 <= $version ) {
			$sql['source_scan_entry_analyses']       = "CREATE TABLE {$tables['source_scan_entry_analyses']} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            analysis_uuid CHAR(36) NOT NULL,\n            scan_id BIGINT UNSIGNED NOT NULL,\n            scan_entry_id BIGINT UNSIGNED NOT NULL,\n            source_object_id BIGINT UNSIGNED NOT NULL,\n            source_object_observation_revision BIGINT UNSIGNED NOT NULL,\n            source_configuration_generation BIGINT UNSIGNED NOT NULL,\n            entry_fingerprint CHAR(64) NOT NULL,\n            entry_evidence_fingerprint CHAR(64) NOT NULL,\n            analysis_contract_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,\n            analysis_policy_fingerprint CHAR(64) NOT NULL,\n            analysis_state VARCHAR(24) NOT NULL,\n            reason_code VARCHAR(64) NOT NULL,\n            detected_media_type VARCHAR(191) NOT NULL,\n            classifier_kind VARCHAR(32) NOT NULL,\n            classifier_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,\n            sniffed_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,\n            hashed_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,\n            metadata_status VARCHAR(24) NOT NULL,\n            content_fingerprint_kind VARCHAR(32) DEFAULT NULL,\n            content_fingerprint_key_version BIGINT UNSIGNED DEFAULT NULL,\n            content_fingerprint CHAR(64) DEFAULT NULL,\n            evidence_fingerprint CHAR(64) NOT NULL,\n            created_by BIGINT UNSIGNED NOT NULL,\n            created_at DATETIME NOT NULL,\n            PRIMARY KEY (id),\n            UNIQUE KEY analysis_uuid (analysis_uuid),\n            UNIQUE KEY entry_contract (scan_entry_id, analysis_contract_version, analysis_policy_fingerprint),\n            KEY scan_state (scan_id, analysis_state, id),\n            KEY object_revision (source_object_id, source_object_observation_revision, id),\n            KEY content_candidate (scan_id, content_fingerprint_kind, content_fingerprint_key_version, content_fingerprint, id)\n        ) ENGINE=InnoDB {$charset};";
			$sql['source_scan_duplicate_candidates'] = "CREATE TABLE {$tables['source_scan_duplicate_candidates']} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            candidate_uuid CHAR(36) NOT NULL,\n            scan_id BIGINT UNSIGNED NOT NULL,\n            left_analysis_id BIGINT UNSIGNED NOT NULL,\n            right_analysis_id BIGINT UNSIGNED NOT NULL,\n            basis_kind VARCHAR(32) NOT NULL,\n            basis_fingerprint CHAR(64) NOT NULL,\n            evidence_fingerprint CHAR(64) NOT NULL,\n            created_by BIGINT UNSIGNED NOT NULL,\n            created_at DATETIME NOT NULL,\n            PRIMARY KEY (id),\n            UNIQUE KEY candidate_uuid (candidate_uuid),\n            UNIQUE KEY scan_pair (scan_id, left_analysis_id, right_analysis_id, basis_kind),\n            KEY left_analysis (left_analysis_id, scan_id),\n            KEY right_analysis (right_analysis_id, scan_id)\n        ) ENGINE=InnoDB {$charset};";
		}

		if ( 7 <= $version ) {
			$sql['source_import_reviews']        = "CREATE TABLE {$tables['source_import_reviews']} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            review_uuid CHAR(36) NOT NULL,\n            intent_fingerprint CHAR(64) NOT NULL,\n            snapshot_fingerprint CHAR(64) NOT NULL,\n            scan_id BIGINT UNSIGNED NOT NULL,\n            scan_ref VARCHAR(191) NOT NULL,\n            scan_fingerprint CHAR(64) NOT NULL,\n            source_id BIGINT UNSIGNED NOT NULL,\n            source_configuration_generation BIGINT UNSIGNED NOT NULL,\n            analysis_contract_version SMALLINT UNSIGNED NOT NULL,\n            analysis_policy_fingerprint CHAR(64) NOT NULL,\n            lifecycle_state VARCHAR(24) NOT NULL DEFAULT 'reviewed',\n            revision BIGINT UNSIGNED NOT NULL DEFAULT 1,\n            entry_count SMALLINT UNSIGNED NOT NULL,\n            created_by BIGINT UNSIGNED NOT NULL,\n            updated_by BIGINT UNSIGNED NOT NULL,\n            created_at DATETIME NOT NULL,\n            updated_at DATETIME NOT NULL,\n            PRIMARY KEY (id),\n            UNIQUE KEY review_uuid (review_uuid),\n            UNIQUE KEY snapshot_fingerprint (snapshot_fingerprint),\n            KEY intent_scan (scan_id, intent_fingerprint, id),\n            KEY scan_state (scan_id, lifecycle_state, id),\n            KEY source_state (source_id, source_configuration_generation, lifecycle_state, id)\n        ) ENGINE=InnoDB {$charset};";
			$sql['source_import_review_entries'] = "CREATE TABLE {$tables['source_import_review_entries']} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            review_id BIGINT UNSIGNED NOT NULL,\n            ordinal SMALLINT UNSIGNED NOT NULL,\n            scan_entry_id BIGINT UNSIGNED NOT NULL,\n            entry_fingerprint CHAR(64) NOT NULL,\n            source_object_id BIGINT UNSIGNED NOT NULL,\n            source_object_observation_revision BIGINT UNSIGNED NOT NULL,\n            entry_evidence_fingerprint CHAR(64) NOT NULL,\n            analysis_id BIGINT UNSIGNED NOT NULL,\n            analysis_uuid CHAR(36) NOT NULL,\n            analysis_evidence_fingerprint CHAR(64) NOT NULL,\n            disposition VARCHAR(24) NOT NULL,\n            import_strategy VARCHAR(32) DEFAULT NULL,\n            entry_snapshot_fingerprint CHAR(64) NOT NULL,\n            created_at DATETIME NOT NULL,\n            PRIMARY KEY (id),\n            UNIQUE KEY review_ordinal (review_id, ordinal),\n            UNIQUE KEY review_entry (review_id, entry_fingerprint),\n            UNIQUE KEY review_analysis (review_id, analysis_id),\n            KEY analysis_review (analysis_id, review_id)\n        ) ENGINE=InnoDB {$charset};";
		}

		if ( 8 <= $version ) {
			$sql['source_import_applications'] = "CREATE TABLE {$tables['source_import_applications']} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            application_uuid CHAR(36) NOT NULL,\n            application_fingerprint CHAR(64) NOT NULL,\n            review_id BIGINT UNSIGNED NOT NULL,\n            review_entry_id BIGINT UNSIGNED NOT NULL,\n            target_item_id BIGINT UNSIGNED NOT NULL,\n            target_item_version_id BIGINT UNSIGNED NOT NULL,\n            actor_id BIGINT UNSIGNED NOT NULL,\n            strategy VARCHAR(32) NOT NULL,\n            blob_store_alias VARCHAR(64) DEFAULT NULL,\n            store_kind VARCHAR(32) DEFAULT NULL,\n            store_identity_fingerprint CHAR(64) DEFAULT NULL,\n            lifecycle_state VARCHAR(24) NOT NULL DEFAULT 'prepared',\n            revision BIGINT UNSIGNED NOT NULL DEFAULT 1,\n            managed_blob_uuid CHAR(36) DEFAULT NULL,\n            binding_uuid CHAR(36) DEFAULT NULL,\n            recovery_state VARCHAR(24) NOT NULL DEFAULT 'none',\n            reason_code VARCHAR(64) DEFAULT NULL,\n            created_at DATETIME NOT NULL,\n            updated_at DATETIME NOT NULL,\n            prepared_at DATETIME NOT NULL,\n            blob_ready_at DATETIME DEFAULT NULL,\n            applied_at DATETIME DEFAULT NULL,\n            PRIMARY KEY (id),\n            UNIQUE KEY application_uuid (application_uuid),\n            UNIQUE KEY application_fingerprint (application_fingerprint),\n            UNIQUE KEY binding_uuid (binding_uuid),\n            KEY review_entry_state (review_id, review_entry_id, lifecycle_state, id),\n            KEY target_state (target_item_version_id, lifecycle_state, id),\n            KEY blob_state (managed_blob_uuid, lifecycle_state, id),\n            KEY recovery_state (recovery_state, updated_at, id)\n        ) ENGINE=InnoDB {$charset};";
		}

		if ( 9 <= $version ) {
			$sql['direct_source_delivery_proofs'] = "CREATE TABLE {$tables['direct_source_delivery_proofs']} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            binding_uuid CHAR(36) NOT NULL,\n            proof_contract_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,\n            binding_revision BIGINT UNSIGNED NOT NULL,\n            binding_fingerprint CHAR(64) NOT NULL,\n            source_object_uuid CHAR(36) NOT NULL,\n            source_configuration_generation BIGINT UNSIGNED NOT NULL,\n            source_object_observation_revision BIGINT UNSIGNED NOT NULL,\n            expected_size_bytes BIGINT UNSIGNED NOT NULL,\n            expected_etag_fingerprint CHAR(64) NOT NULL,\n            admission_fingerprint CHAR(64) NOT NULL,\n            proof_fingerprint CHAR(64) NOT NULL,\n            created_by BIGINT UNSIGNED NOT NULL,\n            created_at DATETIME NOT NULL,\n            PRIMARY KEY (id),\n            UNIQUE KEY binding_uuid (binding_uuid),\n            UNIQUE KEY proof_fingerprint (proof_fingerprint),\n            KEY source_observation (source_object_uuid, source_configuration_generation, source_object_observation_revision, id)\n        ) ENGINE=InnoDB {$charset};";
		}

		if ( 10 <= $version ) {
			$sql['source_retention_cases']    = "CREATE TABLE {$tables['source_retention_cases']} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            case_uuid CHAR(36) NOT NULL,\n            case_fingerprint CHAR(64) NOT NULL,\n            binding_uuid CHAR(36) NOT NULL,\n            source_object_uuid CHAR(36) NOT NULL,\n            source_configuration_generation BIGINT UNSIGNED NOT NULL,\n            opening_binding_revision BIGINT UNSIGNED NOT NULL,\n            opening_binding_fingerprint CHAR(64) NOT NULL,\n            lifecycle_state VARCHAR(24) NOT NULL DEFAULT 'open',\n            revision BIGINT UNSIGNED NOT NULL DEFAULT 1,\n            quarantine_review_fingerprint CHAR(64) DEFAULT NULL,\n            quarantine_policy_fingerprint CHAR(64) DEFAULT NULL,\n            quarantine_confirmation_fingerprint CHAR(64) DEFAULT NULL,\n            quarantined_binding_revision BIGINT UNSIGNED DEFAULT NULL,\n            quarantined_binding_fingerprint CHAR(64) DEFAULT NULL,\n            created_at DATETIME NOT NULL,\n            updated_at DATETIME NOT NULL,\n            quarantined_at DATETIME DEFAULT NULL,\n            PRIMARY KEY (id),\n            UNIQUE KEY case_uuid (case_uuid),\n            UNIQUE KEY case_fingerprint (case_fingerprint),\n            UNIQUE KEY binding_uuid (binding_uuid),\n            UNIQUE KEY quarantine_review_fingerprint (quarantine_review_fingerprint),\n            KEY source_lifecycle (source_object_uuid, lifecycle_state, id),\n            KEY lifecycle_updated (lifecycle_state, updated_at, id)\n        ) ENGINE=InnoDB {$charset};";
			$sql['source_retention_evidence'] = "CREATE TABLE {$tables['source_retention_evidence']} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            case_id BIGINT UNSIGNED NOT NULL,\n            binding_uuid CHAR(36) NOT NULL,\n            source_object_uuid CHAR(36) NOT NULL,\n            binding_revision BIGINT UNSIGNED NOT NULL,\n            binding_fingerprint CHAR(64) NOT NULL,\n            source_configuration_generation BIGINT UNSIGNED NOT NULL,\n            source_object_observation_revision BIGINT UNSIGNED NOT NULL,\n            fact_kind VARCHAR(32) NOT NULL,\n            evidence_fingerprint CHAR(64) NOT NULL,\n            created_at DATETIME NOT NULL,\n            PRIMARY KEY (id),\n            UNIQUE KEY evidence_fingerprint (evidence_fingerprint),\n            KEY case_evidence (case_id, id),\n            KEY binding_revision (binding_uuid, binding_revision, id),\n            KEY source_observation (source_object_uuid, source_configuration_generation, source_object_observation_revision, id)\n        ) ENGINE=InnoDB {$charset};";
			$sql['source_retention_reviews']  = "CREATE TABLE {$tables['source_retention_reviews']} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            case_id BIGINT UNSIGNED NOT NULL,\n            evidence_id BIGINT UNSIGNED NOT NULL,\n            binding_uuid CHAR(36) NOT NULL,\n            binding_revision BIGINT UNSIGNED NOT NULL,\n            binding_fingerprint CHAR(64) NOT NULL,\n            evidence_fingerprint CHAR(64) NOT NULL,\n            disposition VARCHAR(32) NOT NULL,\n            actor_id BIGINT UNSIGNED NOT NULL,\n            review_intent_fingerprint CHAR(64) NOT NULL,\n            created_at DATETIME NOT NULL,\n            PRIMARY KEY (id),\n            UNIQUE KEY review_intent_fingerprint (review_intent_fingerprint),\n            KEY case_review (case_id, id),\n            KEY evidence_review (evidence_id, id),\n            KEY actor_created (actor_id, created_at, id)\n        ) ENGINE=InnoDB {$charset};";
		}

		if ( self::V11_SCHEMA_VERSION <= $version ) {
			$sql['managed_blob_cleanup_requests'] = "CREATE TABLE {$tables['managed_blob_cleanup_requests']} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            request_uuid CHAR(36) NOT NULL,\n            request_intent_fingerprint CHAR(64) NOT NULL,\n            request_fingerprint CHAR(64) NOT NULL,\n            blob_uuid CHAR(36) NOT NULL,\n            blob_revision BIGINT UNSIGNED NOT NULL,\n            blob_snapshot_fingerprint CHAR(64) NOT NULL,\n            store_kind VARCHAR(32) NOT NULL,\n            store_ref_fingerprint CHAR(64) NOT NULL,\n            object_ref_fingerprint CHAR(64) NOT NULL,\n            integrity_algorithm VARCHAR(32) NOT NULL,\n            integrity_fingerprint CHAR(64) NOT NULL,\n            size_bytes BIGINT UNSIGNED NOT NULL,\n            media_type VARCHAR(191) DEFAULT NULL,\n            blob_lifecycle_state VARCHAR(24) NOT NULL,\n            binding_reference_count BIGINT UNSIGNED NOT NULL,\n            application_reference_count BIGINT UNSIGNED NOT NULL,\n            cleanup_job_reference_count BIGINT UNSIGNED NOT NULL,\n            reference_audit_fingerprint CHAR(64) NOT NULL,\n            actor_id BIGINT UNSIGNED NOT NULL,\n            lifecycle_state VARCHAR(24) NOT NULL DEFAULT 'requested',\n            revision BIGINT UNSIGNED NOT NULL DEFAULT 1,\n            created_at DATETIME NOT NULL,\n            updated_at DATETIME NOT NULL,\n            PRIMARY KEY (id),\n            UNIQUE KEY request_uuid (request_uuid),\n            UNIQUE KEY request_intent_fingerprint (request_intent_fingerprint),\n            UNIQUE KEY request_fingerprint (request_fingerprint),\n            UNIQUE KEY blob_revision (blob_uuid, blob_revision),\n            UNIQUE KEY reference_audit_fingerprint (reference_audit_fingerprint),\n            KEY actor_created (actor_id, created_at, id),\n            KEY lifecycle_created (lifecycle_state, created_at, id)\n        ) ENGINE=InnoDB {$charset};";
		}

		if ( self::V12_SCHEMA_VERSION <= $version ) {
			$sql['source_objects'] = str_replace(
				"            updated_at DATETIME NOT NULL,\n            PRIMARY KEY (id),",
				"            updated_at DATETIME NOT NULL,\n            provider_file_id VARCHAR(191) DEFAULT NULL,\n            local_identity VARCHAR(64) DEFAULT NULL,\n            sample_fingerprint CHAR(32) DEFAULT NULL,\n            PRIMARY KEY (id),",
				$sql['source_objects']
			);
			$sql['source_objects'] = str_replace(
				"            KEY source_locator (source_id, locator_fingerprint)\n",
				"            KEY source_locator (source_id, locator_fingerprint),\n            KEY source_provider_file (source_id, provider_file_id),\n            KEY source_local_identity (source_id, local_identity),\n            KEY source_size_sample (source_id, size_bytes, sample_fingerprint)\n",
				$sql['source_objects']
			);
			$sql['source_scan_sessions'] = str_replace(
				"            completed_at DATETIME DEFAULT NULL,\n            PRIMARY KEY (id),",
				"            completed_at DATETIME DEFAULT NULL,\n            active_source_id BIGINT UNSIGNED DEFAULT NULL,\n            PRIMARY KEY (id),",
				$sql['source_scan_sessions']
			);
			$sql['source_scan_sessions'] = str_replace(
				"            KEY source_state (source_id, lifecycle_state, id)\n",
				"            KEY source_state (source_id, lifecycle_state, id),\n            UNIQUE KEY active_source (active_source_id)\n",
				$sql['source_scan_sessions']
			);
			$sql['source_version_links'] = "CREATE TABLE {$tables['source_version_links']} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            link_uuid CHAR(36) NOT NULL,\n            item_id BIGINT UNSIGNED NOT NULL,\n            item_version_id BIGINT UNSIGNED NOT NULL,\n            source_id BIGINT UNSIGNED NOT NULL,\n            source_object_id BIGINT UNSIGNED NOT NULL,\n            link_mode VARCHAR(16) NOT NULL,\n            link_state VARCHAR(24) NOT NULL DEFAULT 'current',\n            accepted_observation_revision BIGINT UNSIGNED NOT NULL,\n            accepted_size_bytes BIGINT UNSIGNED DEFAULT NULL,\n            accepted_etag_fingerprint CHAR(64) DEFAULT NULL,\n            accepted_sample_fingerprint CHAR(32) DEFAULT NULL,\n            accepted_full_hash CHAR(32) DEFAULT NULL,\n            revision BIGINT UNSIGNED NOT NULL DEFAULT 1,\n            created_by BIGINT UNSIGNED DEFAULT NULL,\n            updated_by BIGINT UNSIGNED DEFAULT NULL,\n            created_at DATETIME NOT NULL,\n            updated_at DATETIME NOT NULL,\n            PRIMARY KEY (id),\n            UNIQUE KEY link_uuid (link_uuid),\n            UNIQUE KEY item_version (item_version_id),\n            KEY object_state (source_object_id, link_state, id),\n            KEY source_state (source_id, link_state, id),\n            KEY item_links (item_id, id)\n        ) ENGINE=InnoDB {$charset};";
			$sql['source_link_events'] = "CREATE TABLE {$tables['source_link_events']} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            link_id BIGINT UNSIGNED NOT NULL,\n            link_revision BIGINT UNSIGNED NOT NULL,\n            event_kind VARCHAR(24) NOT NULL,\n            from_object_id BIGINT UNSIGNED DEFAULT NULL,\n            to_object_id BIGINT UNSIGNED DEFAULT NULL,\n            evidence_fingerprint CHAR(64) NOT NULL,\n            reason_code VARCHAR(64) DEFAULT NULL,\n            scan_id BIGINT UNSIGNED DEFAULT NULL,\n            actor_id BIGINT UNSIGNED DEFAULT NULL,\n            created_at DATETIME NOT NULL,\n            PRIMARY KEY (id),\n            UNIQUE KEY link_revision (link_id, link_revision),\n            KEY scan_events (scan_id, id)\n        ) ENGINE=InnoDB {$charset};";
			$sql['source_folders'] = "CREATE TABLE {$tables['source_folders']} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            source_id BIGINT UNSIGNED NOT NULL,\n            source_configuration_generation BIGINT UNSIGNED NOT NULL,\n            locator_ref VARBINARY(4096) NOT NULL,\n            locator_fingerprint CHAR(64) NOT NULL,\n            parent_folder_id BIGINT UNSIGNED DEFAULT NULL,\n            folder_state VARCHAR(24) NOT NULL DEFAULT 'present',\n            change_tag_fingerprint CHAR(64) DEFAULT NULL,\n            staged_change_tag_fingerprint CHAR(64) DEFAULT NULL,\n            staged_scan_id BIGINT UNSIGNED DEFAULT NULL,\n            mount_kind VARCHAR(24) DEFAULT NULL,\n            contains_unreliable_mount TINYINT(1) NOT NULL DEFAULT 0,\n            last_listed_scan_id BIGINT UNSIGNED DEFAULT NULL,\n            revision BIGINT UNSIGNED NOT NULL DEFAULT 1,\n            created_at DATETIME NOT NULL,\n            updated_at DATETIME NOT NULL,\n            PRIMARY KEY (id),\n            UNIQUE KEY source_locator (source_id, locator_fingerprint),\n            KEY source_parent (source_id, parent_folder_id, id),\n            KEY staged_scan (staged_scan_id, id)\n        ) ENGINE=InnoDB {$charset};";
			$sql['source_proposals'] = "CREATE TABLE {$tables['source_proposals']} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            proposal_uuid CHAR(36) NOT NULL,\n            source_id BIGINT UNSIGNED NOT NULL,\n            proposal_kind VARCHAR(32) NOT NULL,\n            proposal_state VARCHAR(24) NOT NULL DEFAULT 'open',\n            revision BIGINT UNSIGNED NOT NULL DEFAULT 1,\n            payload LONGTEXT NOT NULL,\n            payload_fingerprint CHAR(64) NOT NULL,\n            first_scan_id BIGINT UNSIGNED NOT NULL,\n            last_scan_id BIGINT UNSIGNED NOT NULL,\n            decided_by BIGINT UNSIGNED DEFAULT NULL,\n            decided_at DATETIME DEFAULT NULL,\n            created_at DATETIME NOT NULL,\n            updated_at DATETIME NOT NULL,\n            PRIMARY KEY (id),\n            UNIQUE KEY proposal_uuid (proposal_uuid),\n            KEY source_state_kind (source_id, proposal_state, proposal_kind, id),\n            KEY last_scan (last_scan_id, id)\n        ) ENGINE=InnoDB {$charset};";
			$sql['source_proposal_objects'] = "CREATE TABLE {$tables['source_proposal_objects']} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            proposal_id BIGINT UNSIGNED NOT NULL,\n            source_object_id BIGINT UNSIGNED NOT NULL,\n            object_role VARCHAR(24) NOT NULL,\n            created_at DATETIME NOT NULL,\n            PRIMARY KEY (id),\n            UNIQUE KEY proposal_object (proposal_id, source_object_id),\n            KEY object_proposals (source_object_id, proposal_id)\n        ) ENGINE=InnoDB {$charset};";
			$sql['source_apply_reservations'] = "CREATE TABLE {$tables['source_apply_reservations']} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            proposal_id BIGINT UNSIGNED NOT NULL,\n            proposal_revision BIGINT UNSIGNED NOT NULL,\n            creation_key CHAR(64) NOT NULL,\n            reservation_state VARCHAR(24) NOT NULL DEFAULT 'reserved',\n            item_id BIGINT UNSIGNED DEFAULT NULL,\n            progress LONGTEXT NOT NULL,\n            actor_id BIGINT UNSIGNED NOT NULL,\n            revision BIGINT UNSIGNED NOT NULL DEFAULT 1,\n            created_at DATETIME NOT NULL,\n            updated_at DATETIME NOT NULL,\n            PRIMARY KEY (id),\n            UNIQUE KEY proposal_id (proposal_id),\n            UNIQUE KEY creation_key (creation_key)\n        ) ENGINE=InnoDB {$charset};";
			$sql['source_ignores'] = "CREATE TABLE {$tables['source_ignores']} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            source_id BIGINT UNSIGNED NOT NULL,\n            locator_fingerprint CHAR(64) NOT NULL,\n            actor_id BIGINT UNSIGNED NOT NULL,\n            created_at DATETIME NOT NULL,\n            PRIMARY KEY (id),\n            UNIQUE KEY source_locator (source_id, locator_fingerprint)\n        ) ENGINE=InnoDB {$charset};";
		}

		if ( self::V13_SCHEMA_VERSION <= $version ) {
			$sql['source_object_analyses'] = "CREATE TABLE {$tables['source_object_analyses']} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            source_object_id BIGINT UNSIGNED NOT NULL,\n            source_id BIGINT UNSIGNED NOT NULL,\n            observation_revision BIGINT UNSIGNED NOT NULL,\n            analyser_version INT UNSIGNED NOT NULL,\n            state VARCHAR(24) NOT NULL,\n            reason_code VARCHAR(64) DEFAULT NULL,\n            attempts INT UNSIGNED NOT NULL,\n            scan_id BIGINT UNSIGNED NOT NULL,\n            format VARCHAR(32) DEFAULT NULL,\n            size_bytes BIGINT UNSIGNED DEFAULT NULL,\n            sample_fingerprint CHAR(32) DEFAULT NULL,\n            full_hash CHAR(32) DEFAULT NULL,\n            metadata LONGTEXT DEFAULT NULL,\n            metadata_fingerprint CHAR(64) DEFAULT NULL,\n            folder_fingerprint CHAR(64) NOT NULL,\n            needs_grouping TINYINT(1) NOT NULL DEFAULT 1,\n            created_at DATETIME NOT NULL,\n            updated_at DATETIME NOT NULL,\n            PRIMARY KEY (id),\n            UNIQUE KEY source_object (source_object_id),\n            KEY source_state (source_id, state, id),\n            KEY full_hash (full_hash),\n            KEY source_folder (source_id, folder_fingerprint),\n            KEY source_grouping (source_id, needs_grouping, folder_fingerprint)\n        ) ENGINE=InnoDB {$charset};";
		}

		if ( self::SCHEMA_VERSION <= $version ) {
			$sql['catalogue_sources'] = str_replace(
				"            updated_at DATETIME NOT NULL,\n            PRIMARY KEY (id),",
				"            updated_at DATETIME NOT NULL,\n            lookups TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,\n            PRIMARY KEY (id),",
				$sql['catalogue_sources']
			);
			$sql['source_lookups']    = "CREATE TABLE {$tables['source_lookups']} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            identifier_kind VARCHAR(8) NOT NULL,\n            identifier VARCHAR(191) NOT NULL,\n            state VARCHAR(24) NOT NULL,\n            record LONGTEXT DEFAULT NULL,\n            provider VARCHAR(32) DEFAULT NULL,\n            attempts INT UNSIGNED NOT NULL,\n            looked_up_at DATETIME NOT NULL,\n            try_again_at DATETIME DEFAULT NULL,\n            PRIMARY KEY (id),\n            UNIQUE KEY identifier (identifier_kind, identifier)\n        ) ENGINE=InnoDB {$charset};";
		}

		return $sql;
	}

	/**
	 * Build the redacted inspection shape for an unavailable schema probe.
	 *
	 * @param string $error Finite reason appended to the inspection or phase errors.
	 * @return array<string,mixed>
	 */
	private static function unavailable_report( string $error ): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'schema_state'   => 'unavailable',
			'tables'         => array(),
			'extra_tables'   => array(),
			'errors'         => array( $error ),
		);
	}

	/**
	 * Validate and combine the per-site prefix with a logical table-family suffix.
	 *
	 * @param mixed  $wpdb WordPress database port.
	 * @param string $family Logical table-family suffix validated before concatenation.
	 * @return string|null
	 */
	private static function prefix_for_family( $wpdb, string $family ): ?string {
		if ( ! isset( $wpdb->prefix ) || ! is_string( $wpdb->prefix ) || ! self::valid_identifier( $wpdb->prefix ) || ! preg_match( '/^[a-z0-9_]+$/i', $family ) ) {
			return null;
		}
		return $wpdb->prefix . self::TABLE_PREFIX_SUFFIX . $family;
	}

	/**
	 * Require a nonempty SQL identifier containing only letters, digits and underscores.
	 *
	 * @param mixed $value Candidate SQL identifier.
	 * @return bool
	 */
	private static function valid_identifier( mixed $value ): bool {
		return is_string( $value ) && '' !== $value && 1 === preg_match( '/^[a-z0-9_]+$/i', $value );
	}

	/**
	 * Bind one validated identifier value into a fixed schema probe.
	 *
	 * @param mixed  $wpdb WordPress database port.
	 * @param string $query Fixed schema-probe template.
	 * @param string $value Identifier value bound to the fixed probe.
	 * @return string|null
	 */
	private static function prepare( $wpdb, string $query, string $value ): ?string {
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return null;
		}
		try {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The helper receives a fixed schema probe and binds its one validated identifier here.
			$prepared = $wpdb->prepare( $query, $value );
			return is_string( $prepared ) && '' !== $prepared ? $prepared : null;
		} catch ( Throwable $exception ) {
			return null;
		}
	}

	/**
	 * Read prepared schema rows without converting a failed probe into an empty result.
	 *
	 * @param mixed       $wpdb WordPress database port.
	 * @param string|null $query Prepared schema probe, or null when preparation failed.
	 * @return array<int,mixed>|null
	 */
	private static function read_results( $wpdb, ?string $query ): ?array {
		if ( ! is_string( $query ) || '' === $query || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_results' ) ) {
			return null;
		}
		try {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The caller supplies a prepared, identifier-safe schema probe.
			$rows = $wpdb->get_results( $query, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
		} catch ( Throwable $exception ) {
			return null;
		}
		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
			return null;
		}
		return $rows;
	}

	/**
	 * Read the selected table engine or retain an unavailable probe result.
	 *
	 * @param mixed  $wpdb WordPress database port.
	 * @param string $table Descriptor-selected table identifier.
	 * @return string|null
	 */
	private static function read_engine( $wpdb, string $table ): ?string {
		$query = self::prepare( $wpdb, 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table );
		if ( null === $query || ! method_exists( $wpdb, 'get_var' ) ) {
			return null;
		}
		try {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The query is prepared immediately above with the validated table identifier.
			$engine = $wpdb->get_var( $query );
		} catch ( Throwable $exception ) {
			return null;
		}
		return ! empty( $wpdb->last_error ) || false === $engine || null === $engine ? null : (string) $engine;
	}

	/**
	 * Extract a string-valued first field from a native probe row.
	 *
	 * @param mixed $row Native scalar-probe row.
	 * @return string
	 */
	private static function row_first_value( mixed $row ): string {
		if ( is_object( $row ) ) {
			$row = get_object_vars( $row );
		}
		if ( ! is_array( $row ) || array() === $row ) {
			return '';
		}
		$value = reset( $row );
		return is_string( $value ) ? $value : '';
	}

	/**
	 * Read a native field through its accepted case variants as a string.
	 *
	 * @param mixed  $row Native column or index row.
	 * @param string $key Native field name, including accepted case variants.
	 * @return string
	 */
	private static function row_value( mixed $row, string $key ): string {
		if ( is_object( $row ) ) {
			$row = get_object_vars( $row );
		}
		if ( ! is_array( $row ) ) {
			return '';
		}
		foreach ( array( $key, strtolower( $key ), strtoupper( $key ) ) as $candidate ) {
			if ( array_key_exists( $candidate, $row ) ) {
				return null === $row[ $candidate ] ? '' : (string) $row[ $candidate ];
			}
		}
		return '';
	}

	/**
	 * Preserve a native field value and distinguish presence from a present null.
	 *
	 * @param mixed  $row Native row whose field presence must remain distinguishable.
	 * @param string $key Native field name, including accepted case variants.
	 * @param bool   $found Receives true for a present field, including null.
	 * @return mixed
	 */
	private static function row_raw_value( mixed $row, string $key, bool &$found ): mixed {
		$found = false;
		if ( is_object( $row ) ) {
			$row = get_object_vars( $row );
		}
		if ( ! is_array( $row ) ) {
			return null;
		}
		foreach ( array( $key, strtolower( $key ), strtoupper( $key ) ) as $candidate ) {
			if ( array_key_exists( $candidate, $row ) ) {
				$found = true;
				return $row[ $candidate ];
			}
		}
		return null;
	}

	/**
	 * Normalize native type spelling and display widths for descriptor comparison.
	 *
	 * @param mixed $type Native column-type spelling.
	 * @return string
	 */
	private static function normalize_type( mixed $type ): string {
		$type = strtolower( trim( (string) $type ) );
		$type = preg_replace( '/\b(tinyint|smallint|mediumint|int|bigint)\(\d+\)/', '$1', $type );
		if ( ! is_string( $type ) ) {
			return '';
		}
		$normalized = preg_replace( '/\s+/', ' ', $type );
		return is_string( $normalized ) ? $normalized : '';
	}

	/**
	 * Cast a present column default to string while retaining null separately.
	 *
	 * @param mixed $default Raw column default; null remains distinct.
	 * @return string|null
	 */
	private static function normalize_default( mixed $default ): ?string {
		if ( null === $default ) {
			return null;
		}
		return (string) $default;
	}

	/**
	 * Normalize index rows while retaining unsupported index-shape markers.
	 *
	 * @param array<int,mixed> $rows Native SHOW INDEX rows requiring complete shape admission.
	 * @return array<string,array<string,mixed>>|null
	 */
	private static function normalize_indexes( array $rows ): ?array {
		$indexes = array();
		foreach ( $rows as $row ) {
			$name             = self::row_value( $row, 'Key_name' );
			$column           = self::row_value( $row, 'Column_name' );
			$sequence         = (int) self::row_value( $row, 'Seq_in_index' );
			$non_unique_value = self::row_value( $row, 'Non_unique' );
			if ( '' === $name || '' === $column || $sequence < 1 || ! in_array( $non_unique_value, array( '0', '1' ), true ) ) {
				return null;
			}
			$non_unique = (int) $non_unique_value;
			if ( ! isset( $indexes[ $name ] ) ) {
				$indexes[ $name ] = array(
					'unique'  => 0 === $non_unique,
					'columns' => array(),
				);
			} elseif ( ( 0 === $non_unique ) !== $indexes[ $name ]['unique'] ) {
				return null;
			}
			if ( isset( $indexes[ $name ]['columns'][ $sequence ] ) ) {
				return null;
			}
			$indexes[ $name ]['columns'][ $sequence ] = $column;

			$sub_part_present = false;
			$sub_part         = self::row_raw_value( $row, 'Sub_part', $sub_part_present );
			if ( $sub_part_present && null !== $sub_part && '' !== (string) $sub_part ) {
				$indexes[ $name ]['has_prefix_length'] = true;
			}
			$index_type = strtoupper( self::row_value( $row, 'Index_type' ) );
			if ( '' !== $index_type && 'BTREE' !== $index_type ) {
				$indexes[ $name ]['non_btree'] = true;
			}
			$collation = strtoupper( self::row_value( $row, 'Collation' ) );
			if ( '' !== $collation && 'A' !== $collation ) {
				$indexes[ $name ]['non_ascending'] = true;
			}
			$visible = strtoupper( self::row_value( $row, 'Visible' ) );
			$ignored = strtoupper( self::row_value( $row, 'Ignored' ) );
			if ( 'NO' === $visible || 'YES' === $ignored ) {
				$indexes[ $name ]['not_visible'] = true;
			}
		}
		foreach ( $indexes as $name => $index ) {
			ksort( $index['columns'] );
			$indexes[ $name ]['columns'] = array_values( $index['columns'] );
		}
		return $indexes;
	}
}
