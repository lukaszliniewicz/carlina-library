<?php

/**
 * Disposable real-database rehearsal for P3-05c.3's prepared application
 * journal.
 *
 * The review/source/analysis evidence is composed by the preceding reviewed
 * import fixture. This fixture adds only synthetic existing item/version
 * targets and a no-byte managed-store port. It proves the protected prepare
 * boundary against the packaged plugin and a real InnoDB connection.
 */

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	throw new RuntimeException( 'Source-import application rehearsal requires disposable WP-CLI.' );
}

if ( ! class_exists( 'Free_Library_Source_Import_Application_Rehearsal_Blob_Store', false ) ) {
	final class Free_Library_Source_Import_Application_Rehearsal_Blob_Store implements Free_Library_Blob_Store {
		/** @var array<string,int> */
		private $calls = array( 'put' => 0, 'stat' => 0, 'open_read' => 0, 'request_delete' => 0, 'descriptor' => 0 );

		public function descriptor(): array {
			$this->calls['descriptor']++;
			return array(
				'schema_version' => 1,
				'store_id'      => 'application-rehearsal',
				'store_kind'    => Free_Library_Blob_Store_Registry::STORE_KIND_LOCAL,
				'label'         => 'Disposable application rehearsal store',
				'capabilities'  => array( 'schema_version' => 1, 'values' => array( 'put', 'stat', 'read' ) ),
				'readiness'     => array(
					'schema_version'        => 1,
					'state'                 => 'ready',
					'reason_code'           => 'accepted',
					'configuration_generation' => null,
					'checked_at'            => '2026-08-28 12:00:00',
				),
			);
		}

		public function put( array $request ): array {
			$this->calls['put']++;
			return array( 'state' => 'unexpected' );
		}

		public function stat( array $reference ): array {
			$this->calls['stat']++;
			return array( 'state' => 'unexpected' );
		}

		public function open_read( array $reference, array $context ): array {
			$this->calls['open_read']++;
			return array( 'state' => 'unexpected' );
		}

		public function request_delete( array $reference, array $audit ): array {
			$this->calls['request_delete']++;
			return array( 'state' => 'unexpected' );
		}

		/** @return array<string,int> */
		public function calls(): array {
			return $this->calls;
		}
	}
}

function free_library_source_import_application_rehearsal_require( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

/** @param mixed $value */
function free_library_source_import_application_rehearsal_contains_forbidden( $value, string $forbidden ): bool {
	if ( ! is_array( $value ) ) {
		return false;
	}
	foreach ( $value as $key => $nested ) {
		if ( $forbidden === $key || ( is_string( $nested ) && $forbidden === $nested ) ) {
			return true;
		}
		if ( free_library_source_import_application_rehearsal_contains_forbidden( $nested, $forbidden ) ) {
			return true;
		}
	}
	return false;
}

/** @return array<string,mixed> */
function free_library_source_import_application_rehearsal_policy( int $actor, int $item, int $version, string $kind, bool $allowed ): array {
	$decision = array(
		'schema_version' => 1,
		'allowed'       => $allowed,
		'operation'     => Free_Library_Catalogue_Import_Policy_Contract::OPERATION,
		'subject'       => array( 'kind' => 'item_version', 'item_id' => $item, 'item_version_id' => $version ),
		'principal'     => array( 'kind' => 'wp_user', 'user_id' => $actor ),
		'factors'       => array( 'projection_kind' => $kind, 'policy_fingerprint' => str_repeat( '0', 64 ) ),
		'reason'        => array( 'code' => $allowed ? 'allowed' : 'denied' ),
		'credential'    => array( 'kind' => 'none' ),
		'cache'         => array( 'cacheable' => false ),
		'authority'     => Free_Library_Catalogue_Import_Policy_Contract::AUTHORITY,
	);
	$fingerprint = Free_Library_Catalogue_Import_Policy_Contract::policy_fingerprint( $decision );
	free_library_source_import_application_rehearsal_require( is_string( $fingerprint ), 'Could not derive the exact rehearsal policy fingerprint.' );
	$decision['factors']['policy_fingerprint'] = $fingerprint;
	free_library_source_import_application_rehearsal_require( null !== Free_Library_Catalogue_Import_Policy_Contract::validate_decision( $decision ), 'The rehearsal policy decision was not canonical.' );
	return $decision;
}

/** @return array{item_id:int,version_id:int} */
function free_library_source_import_application_rehearsal_target( wpdb $wpdb, string $items, string $versions, string $slug, string $title, ?string $extra_data, int $lms_mode, string $timestamp ): array {
	free_library_source_import_application_rehearsal_require( 1 === $wpdb->insert( $items, array(
		'parent_id'    => 0,
		'title'        => $title,
		'slug'         => $slug,
		'author_id'    => 9,
		'status'       => 'pending',
		'date_created' => $timestamp,
		'date_modified' => $timestamp,
		'lms_mode'     => $lms_mode,
		'extra_data'   => $extra_data,
	) ), "Could not seed target item {$slug}." );
	$item_id = (int) $wpdb->insert_id;
	free_library_source_import_application_rehearsal_require( 0 < $item_id, "Target item {$slug} did not receive an id." );
	free_library_source_import_application_rehearsal_require( 1 === $wpdb->insert( $versions, array(
		'item_id'        => $item_id,
		'file_type'      => 'application/pdf',
		'readiness_status' => 'ready',
	) ), "Could not seed target version {$slug}." );
	$version_id = (int) $wpdb->insert_id;
	free_library_source_import_application_rehearsal_require( 0 < $version_id, "Target version {$slug} did not receive an id." );
	return array( 'item_id' => $item_id, 'version_id' => $version_id );
}

/** @param array<string,mixed> $row */
function free_library_source_import_application_rehearsal_insert_binding( wpdb $wpdb, string $table, array $row ): void {
	free_library_source_import_application_rehearsal_require( 1 === $wpdb->insert( $table, $row ), 'Could not seed the synthetic catalogue binding.' );
}

/** @return array<string,mixed> */
function free_library_source_import_application_rehearsal_binding( string $binding_uuid, int $item, int $version, string $asset_kind, ?string $managed_blob, string $timestamp ): array {
	return array(
		'binding_uuid'      => $binding_uuid,
		'item_id'           => $item,
		'item_version_id'   => $version,
		'asset_kind'        => $asset_kind,
		'source_object_uuid' => null,
		'managed_blob_uuid' => $managed_blob,
		'source_configuration_generation' => null,
		'binding_revision'  => 1,
		'binding_fingerprint' => hash( 'sha256', "application-binding\0{$item}\0{$version}" ),
		'state'             => 'active',
		'created_by'        => 9,
		'updated_by'        => 9,
		'created_at'        => $timestamp,
		'updated_at'        => $timestamp,
	);
}

function rehearse_source_import_application_journal(): void {
	global $wpdb;
	$tables = Free_Library_Source_Boundary_Storage::table_names();
	free_library_source_import_application_rehearsal_require( is_array( $tables ) && 28 === count( $tables ), 'Application rehearsal requires all twenty-eight source-schema tables.' );
	$schema = Free_Library_Source_Boundary_Migration::verify();
	free_library_source_import_application_rehearsal_require( is_array( $schema ) && true === ( $schema['verified'] ?? false ) && 12 === (int) ( $schema['schema_version'] ?? 0 ) && 'ready' === ( $schema['schema_state'] ?? null ), 'Application rehearsal requires exact ready schema-v12 evidence.' );
	free_library_source_import_application_rehearsal_require( class_exists( 'Free_Library_Source_Import_Application_Journal' ), 'Prepared application journal is not loaded by the packaged plugin.' );

	$timestamp = '2026-08-28 12:00:00';
	$items_table = $wpdb->prefix . 'free_library_items';
	$versions_table = $wpdb->prefix . 'free_library_item_versions';
	$review_uuid = '88888888-8888-4888-8888-888888888887';
	$review_ref = Free_Library_Source_Import_Review_Journal_Contract::review_ref_from_uuid( $review_uuid );
	$review_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['source_import_reviews']} WHERE review_uuid = %s LIMIT 1", $review_uuid ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated fixture table name.
	free_library_source_import_application_rehearsal_require( 0 < $review_id && is_string( $review_ref ), 'The preceding reviewed-import fixture did not create its canonical review.' );
	$entry = $wpdb->get_row( $wpdb->prepare( "SELECT id, entry_fingerprint, disposition, import_strategy FROM {$tables['source_import_review_entries']} WHERE review_id = %d AND import_strategy = %s LIMIT 1", $review_id, Free_Library_Source_Import_Application_Contract::COPY_TO_MANAGED_BLOB ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated fixture table name.
	free_library_source_import_application_rehearsal_require( is_array( $entry ) && Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $entry['entry_fingerprint'] ?? null ) && 'eligible_for_import' === ( $entry['disposition'] ?? null ), 'The reviewed fixture did not expose one eligible managed-copy entry.' );
	$entry_fingerprint = (string) $entry['entry_fingerprint'];

	$standalone = free_library_source_import_application_rehearsal_target( $wpdb, $items_table, $versions_table, 'application-rehearsal-standalone', 'Application rehearsal standalone', null, 0, $timestamp );
	$linked = free_library_source_import_application_rehearsal_target( $wpdb, $items_table, $versions_table, 'application-rehearsal-linked', 'Application rehearsal linked', wp_json_encode( array( 'lms_course_id' => 321, 'lms_sync_mode' => 'linked', 'lms_entity_type' => 'resource' ) ), 1, $timestamp );
	$bound = free_library_source_import_application_rehearsal_target( $wpdb, $items_table, $versions_table, 'application-rehearsal-bound', 'Application rehearsal bound', null, 0, $timestamp );
	$malformed = free_library_source_import_application_rehearsal_target( $wpdb, $items_table, $versions_table, 'application-rehearsal-malformed', 'Application rehearsal malformed binding', null, 0, $timestamp );
	$denied = free_library_source_import_application_rehearsal_target( $wpdb, $items_table, $versions_table, 'application-rehearsal-denied', 'Application rehearsal denied', null, 0, $timestamp );
	$malformed_policy = free_library_source_import_application_rehearsal_target( $wpdb, $items_table, $versions_table, 'application-rehearsal-policy', 'Application rehearsal malformed policy', null, 0, $timestamp );

	$store = new Free_Library_Source_Import_Application_Rehearsal_Blob_Store();
	$registry = new Free_Library_Blob_Store_Registry( array( 'rehearsal' => $store ) );
	$review_journal = new Free_Library_Source_Import_Review_Journal( $wpdb, $wpdb->prefix, array( 'Free_Library_Source_Boundary_Migration', 'verify' ), null, static function () use ( $timestamp ): string { return $timestamp; } );
	$policy_state = 'allow';
	$policy_calls = 0;
	$policy = static function ( $actor, array $subject ) use ( &$policy_state, &$policy_calls ): array {
		$policy_calls++;
		if ( 'malformed' === $policy_state ) {
			return array( 'malformed' => true );
		}
		return free_library_source_import_application_rehearsal_policy( (int) $actor, (int) $subject['item_id'], (int) $subject['item_version_id'], (string) $subject['projection_kind'], 'allow' === $policy_state );
	};
	$application_uuids = array( '88888888-8888-4888-8888-888888888892', '88888888-8888-4888-8888-888888888893' );
	$application = new Free_Library_Source_Import_Application_Journal( $wpdb, $wpdb->prefix, array( 'Free_Library_Source_Boundary_Migration', 'verify' ), $review_journal, $registry, $policy, static function () use ( &$application_uuids ): string { return (string) array_shift( $application_uuids ); }, static function () use ( $timestamp ): string { return $timestamp; } );

	$intent = array(
		'schema_version' => 1,
		'review_ref' => $review_ref,
		'review_revision' => 1,
		'entry_fingerprint' => $entry_fingerprint,
		'target_item_id' => $standalone['item_id'],
		'target_item_version_id' => $standalone['version_id'],
		'strategy' => Free_Library_Source_Import_Application_Contract::COPY_TO_MANAGED_BLOB,
		'blob_store_alias' => 'rehearsal',
		'actor' => 9,
	);
	$before_apps = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['source_import_applications']}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated fixture table name.
	$before_blobs = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['managed_blobs']}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated fixture table name.
	$created = $application->prepare( $intent, 9 );
	free_library_source_import_application_rehearsal_require( 'ok' === ( $created['state'] ?? null ) && 'accepted' === ( $created['reason_code'] ?? null ), 'Fresh managed-copy application was not prepared: ' . serialize( $created ) );
	$descriptor = $created['application'] ?? null;
	free_library_source_import_application_rehearsal_require( Free_Library_Source_Import_Application_Journal_Contract::valid_descriptor( $descriptor ), 'Prepared application descriptor was not exact and redacted.' );
	foreach ( array( 'review_id', 'source_uuid', 'source_object_uuid', 'locator', 'path', 'content_fingerprint', 'policy_decision', 'store_ref', 'managed_blob_uuid', 'binding_uuid' ) as $forbidden ) {
		free_library_source_import_application_rehearsal_require( ! free_library_source_import_application_rehearsal_contains_forbidden( $created, $forbidden ), "Prepared result exposed forbidden {$forbidden}." );
	}
	free_library_source_import_application_rehearsal_require( $before_apps + 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['source_import_applications']}" ) && $before_blobs === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['managed_blobs']}" ), 'Preparation wrote an unexpected application/blob row count.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated fixture table names.

	$replay = $application->prepare( $intent, 9 );
	free_library_source_import_application_rehearsal_require( $replay === $created, 'Exact prepared application replay was not byte-equivalent.' );
	$application_ref = (string) $descriptor['application_ref'];
	$inspection = $application->inspect( array( 'schema_version' => 1, 'application_ref' => $application_ref ), 9 );
	free_library_source_import_application_rehearsal_require( $inspection === $created, 'Application inspection did not reproduce its exact prepared descriptor.' );
	$resumed = $application->resume( array( 'schema_version' => 1, 'application_ref' => $application_ref, 'expected_revision' => 1 ), 9 );
	free_library_source_import_application_rehearsal_require( $resumed === $created, 'Prepared application resume did not reproduce its exact descriptor.' );
	$private = $application->inspect( array( 'schema_version' => 1, 'application_ref' => $application_ref ), 10 );
	free_library_source_import_application_rehearsal_require( 'not_found' === ( $private['reason_code'] ?? null ) && null === ( $private['application'] ?? null ), 'Application inspection leaked existence across actors.' );
	free_library_source_import_application_rehearsal_require( $policy_calls >= 3, 'Fresh/replay/inspection policy authority was not exercised.' );

	$linked_intent = $intent;
	$linked_intent['target_item_id'] = $linked['item_id'];
	$linked_intent['target_item_version_id'] = $linked['version_id'];
	$linked_created = $application->prepare( $linked_intent, 9 );
	free_library_source_import_application_rehearsal_require( 'ok' === ( $linked_created['state'] ?? null ), 'Linked LMS classification was not accepted: ' . serialize( $linked_created ) );

	free_library_source_import_application_rehearsal_insert_binding( $wpdb, $tables['catalogue_asset_bindings'], free_library_source_import_application_rehearsal_binding( '88888888-8888-4888-8888-888888888891', $bound['item_id'], $bound['version_id'], 'managed_blob', '88888888-8888-4888-8888-888888888899', $timestamp ) );
	$bound_intent = $intent;
	$bound_intent['target_item_id'] = $bound['item_id'];
	$bound_intent['target_item_version_id'] = $bound['version_id'];
	$bound_result = $application->prepare( $bound_intent, 9 );
	free_library_source_import_application_rehearsal_require( 'conflict' === ( $bound_result['state'] ?? null ) && 'conflict' === ( $bound_result['reason_code'] ?? null ), 'Existing canonical binding did not block preparation.' );

	free_library_source_import_application_rehearsal_insert_binding( $wpdb, $tables['catalogue_asset_bindings'], free_library_source_import_application_rehearsal_binding( '88888888-8888-4888-8888-888888888894', $malformed['item_id'], $malformed['version_id'], 'invalid_kind', null, $timestamp ) );
	$malformed_intent = $intent;
	$malformed_intent['target_item_id'] = $malformed['item_id'];
	$malformed_intent['target_item_version_id'] = $malformed['version_id'];
	$malformed_result = $application->prepare( $malformed_intent, 9 );
	free_library_source_import_application_rehearsal_require( 'unavailable' === ( $malformed_result['state'] ?? null ) && 'transient_failure' === ( $malformed_result['reason_code'] ?? null ), 'Malformed binding did not fail closed as unavailable.' );

	$policy_state = 'deny';
	$denied_intent = $intent;
	$denied_intent['target_item_id'] = $denied['item_id'];
	$denied_intent['target_item_version_id'] = $denied['version_id'];
	$denied_result = $application->prepare( $denied_intent, 9 );
	free_library_source_import_application_rehearsal_require( 'failed' === ( $denied_result['state'] ?? null ) && 'forbidden' === ( $denied_result['reason_code'] ?? null ), 'Denied policy did not fail closed as forbidden.' );
	$policy_state = 'malformed';
	$malformed_policy_intent = $intent;
	$malformed_policy_intent['target_item_id'] = $malformed_policy['item_id'];
	$malformed_policy_intent['target_item_version_id'] = $malformed_policy['version_id'];
	$malformed_policy_result = $application->prepare( $malformed_policy_intent, 9 );
	free_library_source_import_application_rehearsal_require( 'unavailable' === ( $malformed_policy_result['state'] ?? null ) && 'transient_failure' === ( $malformed_policy_result['reason_code'] ?? null ), 'Malformed policy did not fail closed as unavailable.' );
	$policy_state = 'allow';

	free_library_source_import_application_rehearsal_require( false !== $wpdb->query( 'START TRANSACTION' ), 'Could not start caller-owned transaction.' );
	free_library_source_import_application_rehearsal_require( false !== $wpdb->query( 'SAVEPOINT free_library_application_fixture_before' ) && false !== $wpdb->query( 'RELEASE SAVEPOINT free_library_application_fixture_before' ), 'Caller-owned transaction did not accept its initial savepoint.' );
	$transaction_result = $application->prepare( $intent, 9 );
	$transaction_preserved = false !== $wpdb->query( 'SAVEPOINT free_library_application_fixture_after' ) && false !== $wpdb->query( 'RELEASE SAVEPOINT free_library_application_fixture_after' );
	free_library_source_import_application_rehearsal_require( 'unavailable' === ( $transaction_result['state'] ?? null ) && 'transient_failure' === ( $transaction_result['reason_code'] ?? null ) && $transaction_preserved, 'Caller-owned transaction was not rejected without implicit commit/rollback.' );
	$wpdb->query( 'ROLLBACK' );

	$calls = $store->calls();
	free_library_source_import_application_rehearsal_require( 0 === ( $calls['put'] ?? -1 ) && 0 === ( $calls['stat'] ?? -1 ) && 0 === ( $calls['open_read'] ?? -1 ) && 0 === ( $calls['request_delete'] ?? -1 ), 'Prepared application journal invoked a blob byte operation.' );
	free_library_source_import_application_rehearsal_require( $before_apps + 2 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['source_import_applications']}" ), 'Only standalone and linked successful preparations should persist application rows.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated fixture table name.
	WP_CLI::log( 'Concrete source-import application journal real-database rehearsal passed (schema-v12 package, standalone/linked authority, exact replay, actor privacy, binding/policy failures, caller transaction rejection, redaction, and zero blob-byte calls).' );
}

rehearse_source_import_application_journal();
