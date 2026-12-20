<?php

/**
 * Packaged real-database direct-source delivery rehearsal.
 *
 * The runner invokes this fixture in named phases while it owns the temporary
 * source directory. Every source byte operation below is performed by the
 * real local-mount source and delivery/application composition in the pinned
 * Debian WordPress image.
 */
declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	require_once '/var/www/html/wp-load.php';
}

function free_library_direct_source_rehearsal_require( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

/** @param array<string,mixed> $value */
function free_library_direct_source_rehearsal_fingerprint( array $value ): string {
	$encoded = Free_Library_Source_Canonical_JSON::encode( $value );
	free_library_direct_source_rehearsal_require( 'accepted' === ( $encoded['state'] ?? null ) && is_string( $encoded['fingerprint'] ?? null ), 'Rehearsal material was not canonical.' );
	return (string) $encoded['fingerprint'];
}

/** @param array<string,mixed> $rows */
function free_library_direct_source_rehearsal_same( $left, $right, string $message ): void {
	free_library_direct_source_rehearsal_require( $left === $right, $message );
}

/**
 * A fixture-only source decorator records stat/open calls and delegates every
 * other operation to the real local-mount source.
 */
final class Free_Library_Direct_Source_Rehearsal_Source implements Free_Library_Catalogue_Source {
	/** @var Free_Library_Catalogue_Source */
	private $inner;
	/** @var int */
	public $descriptor_calls = 0;
	/** @var int */
	public $stat_calls = 0;
	/** @var int */
	public $open_calls = 0;

	public function __construct( Free_Library_Catalogue_Source $inner ) {
		$this->inner = $inner;
	}

	public function descriptor(): array {
		++$this->descriptor_calls;
		return $this->inner->descriptor();
	}
	public function capabilities(): array { return $this->inner->capabilities(); }
	public function readiness(): array { return $this->inner->readiness(); }
	public function discover( array $discovery_cursor, int $bounded_limit ): array { return $this->inner->discover( $discovery_cursor, $bounded_limit ); }

	public function stat( array $source_object_ref ): array {
		++$this->stat_calls;
		return $this->inner->stat( $source_object_ref );
	}

	public function open_read( array $source_object_ref, array $delivery_access_context ): array {
		++$this->open_calls;
		return $this->inner->open_read( $source_object_ref, $delivery_access_context );
	}
}

/** Increment the authoritative row after a real source stat, before finalize. */
final class Free_Library_Direct_Source_Rehearsal_Race_Source implements Free_Library_Catalogue_Source {
	/** @var Free_Library_Catalogue_Source */
	private $inner;
	/** @var wpdb */
	private $wpdb;
	/** @var string */
	private $table;
	/** @var int */
	private $object_id;

	public function __construct( Free_Library_Catalogue_Source $inner, wpdb $wpdb, string $table, int $object_id ) {
		$this->inner = $inner;
		$this->wpdb = $wpdb;
		$this->table = $table;
		$this->object_id = $object_id;
	}

	public function descriptor(): array { return $this->inner->descriptor(); }
	public function capabilities(): array { return $this->inner->capabilities(); }
	public function readiness(): array { return $this->inner->readiness(); }
	public function discover( array $discovery_cursor, int $bounded_limit ): array { return $this->inner->discover( $discovery_cursor, $bounded_limit ); }

	public function stat( array $source_object_ref ): array {
		$result = $this->inner->stat( $source_object_ref );
		free_library_direct_source_rehearsal_require(
			1 === $this->wpdb->query( $this->wpdb->prepare( "UPDATE {$this->table} SET observation_revision = observation_revision + 1 WHERE id = %d", $this->object_id ) ),
			'Probe-to-commit race could not advance authoritative observation revision.'
		);
		return $result;
	}

	public function open_read( array $source_object_ref, array $delivery_access_context ): array {
		return $this->inner->open_read( $source_object_ref, $delivery_access_context );
	}
}

/** @return array<string,mixed> */
function free_library_direct_source_rehearsal_policy( int $actor, array $subject ): array {
	$decision = array(
		'schema_version' => 1,
		'allowed'        => true,
		'operation'      => Free_Library_Catalogue_Import_Policy_Contract::OPERATION,
		'subject'        => array( 'kind' => 'item_version', 'item_id' => (int) $subject['item_id'], 'item_version_id' => (int) $subject['item_version_id'] ),
		'principal'      => array( 'kind' => 'wp_user', 'user_id' => $actor ),
		'factors'        => array( 'projection_kind' => 'standalone', 'policy_fingerprint' => str_repeat( '0', 64 ) ),
		'reason'         => array( 'code' => 'allowed' ),
		'credential'     => array( 'kind' => 'none' ),
		'cache'          => array( 'cacheable' => false ),
		'authority'      => Free_Library_Catalogue_Import_Policy_Contract::AUTHORITY,
	);
	$decision['factors']['policy_fingerprint'] = Free_Library_Catalogue_Import_Policy_Contract::policy_fingerprint( $decision );
	free_library_direct_source_rehearsal_require( is_string( $decision['factors']['policy_fingerprint'] ), 'Rehearsal policy fingerprint was not derived.' );
	free_library_direct_source_rehearsal_require( null !== Free_Library_Catalogue_Import_Policy_Contract::validate_decision( $decision ), 'Rehearsal policy was not canonical.' );
	return $decision;
}

/** @return array<string,mixed> */
function free_library_direct_source_rehearsal_delivery_policy( int $item_id, string $operation = 'content.read' ): array {
	return array(
		'schema_version' => 1,
		'allowed'        => true,
		'operation'      => $operation,
		'subject'        => array( 'kind' => 'item', 'id' => $item_id ),
		'principal'      => array( 'kind' => 'wp_user' ),
		'factors'        => array( 'visibility' => 'private' ),
		'reason'         => array( 'code' => 'legacy_item_content_allowed' ),
		'credential'     => array( 'kind' => 'none', 'present' => false ),
		'cache'          => array( 'scope' => 'none' ),
		'authority'      => 'canonical_policy_service.item_access',
	);
}

/** @return array<string,mixed> */
function free_library_direct_source_rehearsal_delivery_request( string $operation = 'content.read' ): array {
	return array( 'schema_version' => 1, 'operation' => $operation, 'range' => null, 'response_preference' => 'application_stream' );
}

/** @return array<string,mixed> */
function free_library_direct_source_rehearsal_admission( string $source_uuid, int $generation = 1 ): array {
	$admission = Free_Library_Direct_Source_Admission_Contract::materialize_admission( array(
		'schema_version'                  => 1,
		'source_uuid'                     => $source_uuid,
		'source_type'                     => 'local_mount',
		'source_configuration_generation' => $generation,
		'ownership_model'                 => 'externally_owned',
		'retention_responsibility'        => 'operator_retained',
		'read_only'                       => true,
		'direct_delivery'                 => true,
		'library_delete_authority'        => false,
	) );
	free_library_direct_source_rehearsal_require( is_array( $admission ), 'Source admission was not canonical.' );
	return $admission;
}

/** @return array<string,mixed> */
function free_library_direct_source_rehearsal_source_ref( string $source_uuid, string $locator, int $observation_revision = 1 ): array {
	return array(
		'schema_version'                  => 1,
		'source_id'                       => $source_uuid,
		'source_configuration_generation' => 1,
		'identity_kind'                   => 'source_locator',
		'identity_fingerprint'            => free_library_direct_source_rehearsal_fingerprint( array( 'identity_kind' => 'source_locator', 'locator_ref' => $locator, 'schema_version' => 1, 'source_id' => $source_uuid ) ),
		'locator_ref'                     => $locator,
		'locator_fingerprint'             => hash( 'sha256', $locator ),
		'observation_revision'            => $observation_revision,
	);
}

/** @return array<string,mixed> */
function free_library_direct_source_rehearsal_new_source( string $source_uuid, bool $enabled = true, ?string $label = null ): Free_Library_Direct_Source_Rehearsal_Source {
	$allowlist = new Free_Library_Local_Mount_Allowlist( array( 'library' => '/fixtures/direct-source' ) );
	$source = new Free_Library_Local_Mount_Source( $source_uuid, $label ?? 'Disposable direct source', $enabled, 1, 'library', $allowlist, static function (): string { return '2026-08-28 15:00:00'; } );
	return new Free_Library_Direct_Source_Rehearsal_Source( $source );
}

/** @return array<string,mixed> */
function free_library_direct_source_rehearsal_source_config( string $source_uuid, string $config_ref, int $actor, string $timestamp ): array {
	$payload = Free_Library_Source_Canonical_JSON::encode( array( 'mount_alias' => 'library' ) );
	free_library_direct_source_rehearsal_require( 'accepted' === ( $payload['state'] ?? null ), 'Source configuration payload was not canonical.' );
	return array(
		'configuration_ref'            => $config_ref,
		'source_uuid'                  => $source_uuid,
		'source_type'                 => 'local_mount',
		'configuration_schema_version' => 1,
		'configuration_generation'     => 1,
		'payload'                      => $payload['payload'],
		'payload_fingerprint'          => $payload['fingerprint'],
		'created_by'                   => $actor,
		'created_at'                  => $timestamp,
	);
}

/** @return array<string,string> */
function free_library_direct_source_rehearsal_spec( string $name ): array {
	$specs = array(
		'primary'   => array( 'object_uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa2', 'analysis_uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa3', 'review_uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa4', 'item_slug' => 'direct-source-primary', 'locator' => 'library/primary.pdf' ),
		'secondary' => array( 'object_uuid' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbb2', 'analysis_uuid' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbb3', 'review_uuid' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbb4', 'item_slug' => 'direct-source-secondary', 'locator' => 'library/secondary.pdf' ),
		'race'      => array( 'object_uuid' => 'cccccccc-cccc-4ccc-8ccc-ccccccccccc2', 'analysis_uuid' => 'cccccccc-cccc-4ccc-8ccc-ccccccccccc3', 'review_uuid' => 'cccccccc-cccc-4ccc-8ccc-ccccccccccc4', 'item_slug' => 'direct-source-race', 'locator' => 'library/race.pdf' ),
	);
	free_library_direct_source_rehearsal_require( isset( $specs[ $name ] ), 'Unknown direct-source case.' );
	return $specs[ $name ];
}

function free_library_direct_source_rehearsal_source_uuid(): string {
	return 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa1';
}

function free_library_direct_source_rehearsal_config_ref(): string {
	return 'cfg_v1_direct_source_rehearsal';
}

function free_library_direct_source_rehearsal_scan_ref(): string {
	return 'scan_v1_direct_source_rehearsal_20260828';
}

function free_library_direct_source_rehearsal_timestamp(): string {
	return '2026-08-28 15:00:00';
}

/** @param array<string,string> $tables */
function free_library_direct_source_rehearsal_db_insert( wpdb $wpdb, string $table, array $values, string $message ): int {
	free_library_direct_source_rehearsal_require( 1 === $wpdb->insert( $table, $values ), $message . ( '' !== $wpdb->last_error ? ': ' . $wpdb->last_error : '' ) );
	return (int) $wpdb->insert_id;
}

/** @return array<string,mixed> */
function free_library_direct_source_rehearsal_source_object_row( wpdb $wpdb, Free_Library_Catalogue_Source $source, array $spec, string $timestamp ): array {
	$stat = $source->stat( free_library_direct_source_rehearsal_source_ref( free_library_direct_source_rehearsal_source_uuid(), $spec['locator'] ) );
	free_library_direct_source_rehearsal_require( 'ok' === ( $stat['state'] ?? null ) && is_array( $stat['observation'] ?? null ), 'Real source stat could not seed the direct-source observation.' );
	$observation = $stat['observation'];
	$size = $observation['size_bytes'] ?? null;
	$etag = $observation['etag_fingerprint'] ?? null;
	free_library_direct_source_rehearsal_require( is_int( $size ) && $size > 0 && is_string( $etag ) && 64 === strlen( $etag ), 'Real source stat returned incomplete observation evidence.' );
	$identity = array( 'identity_kind' => 'source_locator', 'locator_ref' => $spec['locator'], 'schema_version' => 1, 'source_id' => free_library_direct_source_rehearsal_source_uuid() );
	$identity_fingerprint = free_library_direct_source_rehearsal_fingerprint( $identity );
	$evidence = array(
		'source_uuid' => free_library_direct_source_rehearsal_source_uuid(),
		'source_configuration_generation' => 1,
		'identity_kind' => 'source_locator',
		'identity_fingerprint' => $identity_fingerprint,
		'source_locator' => $spec['locator'],
		'locator_fingerprint' => hash( 'sha256', $spec['locator'] ),
		'availability' => 'available',
		'display_name' => basename( $spec['locator'] ),
		'media_type' => 'application/pdf',
		'size_bytes' => $size,
		'modified_at' => null,
		'etag_fingerprint' => $etag,
		'checksum_algorithm' => null,
		'checksum_fingerprint' => null,
	);
	return array(
		'row' => array(
			'object_uuid' => $spec['object_uuid'],
			'source_configuration_generation' => 1,
			'identity_kind' => 'source_locator',
			'identity_fingerprint' => $identity_fingerprint,
			'locator_ref' => $spec['locator'],
			'locator_fingerprint' => hash( 'sha256', $spec['locator'] ),
			'observation_revision' => 1,
			'observation_state' => 'available',
			'display_name' => basename( $spec['locator'] ),
			'media_type' => 'application/pdf',
			'size_bytes' => $size,
			'modified_at' => null,
			'etag_fingerprint' => $etag,
			'checksum_algorithm' => null,
			'checksum_fingerprint' => null,
			'first_observed_at' => $timestamp,
			'last_observed_at' => $timestamp,
			'created_at' => $timestamp,
			'updated_at' => $timestamp,
		),
		'entry_fingerprint' => hash( 'sha256', "free-library/source-scan-entry/v1\0{$spec['object_uuid']}" ),
		'evidence_fingerprint' => free_library_direct_source_rehearsal_fingerprint( $evidence ),
		'size' => $size,
		'etag' => $etag,
	);
}

/** @param array<string,string> $tables @param array<string,mixed> $spec */
function free_library_direct_source_rehearsal_seed( wpdb $wpdb, array $tables ): void {
	$timestamp = free_library_direct_source_rehearsal_timestamp();
	$actor = 1;
	$source_uuid = free_library_direct_source_rehearsal_source_uuid();
	$config_ref = free_library_direct_source_rehearsal_config_ref();
	$scan_ref = free_library_direct_source_rehearsal_scan_ref();
	$source = free_library_direct_source_rehearsal_new_source( $source_uuid );
	$config = free_library_direct_source_rehearsal_source_config( $source_uuid, $config_ref, $actor, $timestamp );
	free_library_direct_source_rehearsal_db_insert( $wpdb, $tables['source_configurations'], $config, 'Could not seed direct-source configuration' );
	$source_id = free_library_direct_source_rehearsal_db_insert( $wpdb, $tables['catalogue_sources'], array(
		'source_uuid' => $source_uuid, 'source_type' => 'local_mount', 'label' => 'Disposable direct source', 'enabled' => 1,
		'configuration_ref' => $config_ref, 'credential_ref' => null, 'configuration_generation' => 1, 'readiness_state' => 'ready',
		'readiness_code' => null, 'cursor_ref' => null, 'cursor_fingerprint' => null, 'revision' => 1, 'created_by' => $actor,
		'updated_by' => $actor, 'created_at' => $timestamp, 'updated_at' => $timestamp,
	), 'Could not seed direct-source registration' );
	$cursor = Free_Library_Source_Canonical_JSON::encode( array( 'schema_version' => 1, 'ordering' => 'bytewise-v1', 'frames' => array() ) );
	free_library_direct_source_rehearsal_require( 'accepted' === ( $cursor['state'] ?? null ), 'Completed direct-source cursor was not canonical.' );
	$scan_id = free_library_direct_source_rehearsal_db_insert( $wpdb, $tables['source_scan_sessions'], array(
		'scan_ref' => $scan_ref, 'scan_fingerprint' => hash( 'sha256', $scan_ref ), 'source_id' => $source_id,
		'source_configuration_generation' => 1, 'traversal_contract_version' => 1, 'traversal_policy_fingerprint' => hash( 'sha256', 'direct-source-traversal-v1' ),
		'lifecycle_state' => 'completed', 'revision' => 3, 'cursor_state' => $cursor['payload'], 'cursor_fingerprint' => $cursor['fingerprint'],
		'examined_count' => 3, 'observed_count' => 3, 'finding_count' => 0, 'created_by' => $actor, 'updated_by' => $actor,
		'created_at' => $timestamp, 'updated_at' => $timestamp, 'completed_at' => $timestamp,
	), 'Could not seed completed direct-source scan' );
	$analysis_policy = hash( 'sha256', 'direct-source-analysis-policy-v1' );
	$review_uuids = array( free_library_direct_source_rehearsal_spec( 'primary' )['review_uuid'], free_library_direct_source_rehearsal_spec( 'secondary' )['review_uuid'], free_library_direct_source_rehearsal_spec( 'race' )['review_uuid'] );
	$review_journal = new Free_Library_Source_Import_Review_Journal( $wpdb, $wpdb->prefix, array( 'Free_Library_Source_Boundary_Migration', 'verify' ), static function () use ( &$review_uuids ): string { return (string) array_shift( $review_uuids ); }, static function () use ( $timestamp ): string { return $timestamp; } );
	$analysis_factory = array( 'primary' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa3', 'secondary' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbb3', 'race' => 'cccccccc-cccc-4ccc-8ccc-ccccccccccc3' );
	foreach ( array( 'primary', 'secondary', 'race' ) as $case ) {
		$spec = free_library_direct_source_rehearsal_spec( $case );
		$object = free_library_direct_source_rehearsal_source_object_row( $wpdb, $source, $spec, $timestamp );
		$object_row = $object['row'];
		$object_row['source_id'] = $source_id;
		$object_id = free_library_direct_source_rehearsal_db_insert( $wpdb, $tables['source_objects'], $object_row, "Could not seed {$case} source object" );
		$scan_entry_id = free_library_direct_source_rehearsal_db_insert( $wpdb, $tables['source_scan_entries'], array(
			'scan_id' => $scan_id, 'entry_fingerprint' => $object['entry_fingerprint'], 'source_object_id' => $object_id,
			'source_object_observation_revision' => 1, 'entry_state' => 'observed', 'evidence_fingerprint' => $object['evidence_fingerprint'],
			'reason_code' => null, 'created_at' => $timestamp,
		), "Could not seed {$case} scan entry" );
		$analysis = ( new Free_Library_Source_Scan_Analysis_Store( $wpdb, $wpdb->prefix, array( 'Free_Library_Source_Boundary_Migration', 'verify' ), static function () use ( $analysis_factory, $case ): string { return $analysis_factory[ $case ]; }, static function () use ( $timestamp ): string { return $timestamp; } ) )->record( array(
			'schema_version' => 1, 'scan_ref' => $scan_ref, 'entry_fingerprint' => $object['entry_fingerprint'], 'analysis_contract_version' => 1,
			'analysis_policy_fingerprint' => $analysis_policy, 'analysis' => array(
				'analysis_state' => 'complete', 'reason_code' => 'accepted', 'detected_media_type' => 'application/pdf', 'classifier_kind' => 'signature',
				'classifier_version' => 1, 'sniffed_bytes' => $object['size'], 'hashed_bytes' => $object['size'], 'metadata_status' => 'not_attempted',
				'content_fingerprint_kind' => 'hmac_sha256_installation_v1', 'content_fingerprint_key_version' => 1,
				'content_fingerprint' => hash( 'sha256', 'direct-source-' . $case ),
			), 'actor' => $actor,
		) );
		free_library_direct_source_rehearsal_require( 'ok' === ( $analysis['state'] ?? null ), "Could not record {$case} source analysis: " . serialize( $analysis ) );
		$review = $review_journal->create( array(
			'schema_version' => 1, 'scan_ref' => $scan_ref, 'analysis_contract_version' => 1, 'analysis_policy_fingerprint' => $analysis_policy,
			'entries' => array( array( 'entry_fingerprint' => $object['entry_fingerprint'], 'disposition' => 'eligible_for_import', 'import_strategy' => 'bind_source_object' ) ),
			'actor' => $actor,
		) );
		free_library_direct_source_rehearsal_require( in_array( $review['state'] ?? null, array( 'ok', 'current' ), true ) && is_array( $review['review'] ?? null ), "Could not create {$case} import review: " . serialize( $review ) );
		$item_id = free_library_direct_source_rehearsal_db_insert( $wpdb, $wpdb->prefix . 'free_library_items', array(
			'parent_id' => 0, 'title' => 'Disposable direct-source ' . $case, 'slug' => $spec['item_slug'], 'author_id' => $actor,
			'status' => 'publish', 'date_created' => $timestamp, 'date_modified' => $timestamp, 'lms_mode' => 0, 'extra_data' => null,
		), "Could not seed {$case} target item" );
		free_library_direct_source_rehearsal_db_insert( $wpdb, $wpdb->prefix . 'free_library_item_versions', array( 'item_id' => $item_id, 'author_id' => $actor, 'file_type' => 'pdf', 'readiness_status' => 'ready' ), "Could not seed {$case} target version" );
	}
	free_library_direct_source_rehearsal_require( (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['source_objects']}" ) === 3, 'Direct-source object seed count was not exact.' );
}

/** @return array<string,mixed> */
function free_library_direct_source_rehearsal_stack( Free_Library_Catalogue_Source $source, array $admission, ?array $uuid_values = null ): array {
	global $wpdb;
	$review_journal = new Free_Library_Source_Import_Review_Journal( $wpdb, $wpdb->prefix, array( 'Free_Library_Source_Boundary_Migration', 'verify' ), null, static function (): string { return free_library_direct_source_rehearsal_timestamp(); } );
	$proof_store = new Free_Library_Direct_Source_Delivery_Proof_Store( $wpdb, $wpdb->prefix, array( 'Free_Library_Source_Boundary_Migration', 'verify' ), static function (): string { return free_library_direct_source_rehearsal_timestamp(); } );
	$uuids = is_array( $uuid_values ) ? $uuid_values : array();
	$policy = static function ( $actor, array $subject ): array {
		return free_library_direct_source_rehearsal_policy( (int) $actor, $subject );
	};
	$application = new Free_Library_Source_Import_Application_Journal(
		$wpdb,
		$wpdb->prefix,
		array( 'Free_Library_Source_Boundary_Migration', 'verify' ),
		$review_journal,
		new Free_Library_Blob_Store_Registry(),
		$policy,
		static function () use ( &$uuids ): string { return (string) array_shift( $uuids ); },
		static function (): string { return free_library_direct_source_rehearsal_timestamp(); },
		$proof_store
	);
	$registry = new Free_Library_Direct_Source_Registry( array( array( 'source' => $source, 'admission' => $admission ) ) );
	return array(
		'review_journal' => $review_journal,
		'proof_store' => $proof_store,
		'application' => $application,
		'registry' => $registry,
		'composer' => new Free_Library_Direct_Source_Import_Application_Composer( $registry, $application ),
	);
}

/** @param array<string,string> $tables @return array<string,mixed> */
function free_library_direct_source_rehearsal_case( wpdb $wpdb, array $tables, string $case ): array {
	$spec = free_library_direct_source_rehearsal_spec( $case );
	$object = $wpdb->get_row( $wpdb->prepare( "SELECT id, object_uuid, source_id, source_configuration_generation, identity_kind, identity_fingerprint, locator_ref, locator_fingerprint, observation_revision, observation_state, size_bytes, etag_fingerprint FROM {$tables['source_objects']} WHERE locator_ref = %s LIMIT 1", $spec['locator'] ), ARRAY_A );
	free_library_direct_source_rehearsal_require( is_array( $object ), "{$case} source object was not seeded." );
	foreach ( array( 'id', 'source_id', 'source_configuration_generation', 'observation_revision', 'size_bytes' ) as $key ) {
		$object[ $key ] = (int) $object[ $key ];
	}
	$entry = $wpdb->get_row( $wpdb->prepare( "SELECT id, scan_id, entry_fingerprint, source_object_id, source_object_observation_revision, entry_state, evidence_fingerprint FROM {$tables['source_scan_entries']} WHERE source_object_id = %d LIMIT 1", $object['id'] ), ARRAY_A );
	free_library_direct_source_rehearsal_require( is_array( $entry ), "{$case} scan entry was not seeded." );
	foreach ( array( 'id', 'scan_id', 'source_object_id', 'source_object_observation_revision' ) as $key ) {
		$entry[ $key ] = (int) $entry[ $key ];
	}
	$review_entry = $wpdb->get_row( $wpdb->prepare( "SELECT review_id, ordinal, scan_entry_id, entry_fingerprint, source_object_id, source_object_observation_revision FROM {$tables['source_import_review_entries']} WHERE entry_fingerprint = %s LIMIT 1", $entry['entry_fingerprint'] ), ARRAY_A );
	free_library_direct_source_rehearsal_require( is_array( $review_entry ), "{$case} review entry was not seeded." );
	foreach ( array( 'review_id', 'ordinal', 'scan_entry_id', 'source_object_id', 'source_object_observation_revision' ) as $key ) {
		$review_entry[ $key ] = (int) $review_entry[ $key ];
	}
	$review = $wpdb->get_row( $wpdb->prepare( "SELECT id, review_uuid, scan_ref, revision, entry_count FROM {$tables['source_import_reviews']} WHERE id = %d LIMIT 1", $review_entry['review_id'] ), ARRAY_A );
	free_library_direct_source_rehearsal_require( is_array( $review ), "{$case} review header was not seeded." );
	$review['id'] = (int) $review['id'];
	$review['revision'] = (int) $review['revision'];
	$review['entry_count'] = (int) $review['entry_count'];
	$item = $wpdb->get_row( $wpdb->prepare( "SELECT id, slug FROM {$wpdb->prefix}free_library_items WHERE slug = %s LIMIT 1", $spec['item_slug'] ), ARRAY_A );
	free_library_direct_source_rehearsal_require( is_array( $item ), "{$case} target item was not seeded." );
	$item['id'] = (int) $item['id'];
	$version = $wpdb->get_row( $wpdb->prepare( "SELECT id, item_id, file_type, readiness_status FROM {$wpdb->prefix}free_library_item_versions WHERE item_id = %d ORDER BY id ASC LIMIT 1", $item['id'] ), ARRAY_A );
	free_library_direct_source_rehearsal_require( is_array( $version ), "{$case} target version was not seeded." );
	$version['id'] = (int) $version['id'];
	$version['item_id'] = (int) $version['item_id'];
	$source_uuid = free_library_direct_source_rehearsal_source_uuid();
	$source_ref = free_library_direct_source_rehearsal_source_ref( $source_uuid, $object['locator_ref'], $object['observation_revision'] );
	$intent = array(
		'schema_version' => 1,
		'review_ref' => Free_Library_Source_Import_Review_Journal_Contract::review_ref_from_uuid( $review['review_uuid'] ),
		'review_revision' => $review['revision'],
		'entry_fingerprint' => $entry['entry_fingerprint'],
		'target_item_id' => $item['id'],
		'target_item_version_id' => $version['id'],
		'strategy' => Free_Library_Source_Import_Application_Contract::BIND_SOURCE_OBJECT,
		'blob_store_alias' => null,
		'actor' => 1,
	);
	$app = $wpdb->get_row( $wpdb->prepare( "SELECT id, application_uuid, application_fingerprint, lifecycle_state, revision, binding_uuid, target_item_id, target_item_version_id FROM {$tables['source_import_applications']} WHERE target_item_version_id = %d LIMIT 1", $version['id'] ), ARRAY_A );
	if ( is_array( $app ) ) {
		foreach ( array( 'id', 'revision', 'target_item_id', 'target_item_version_id' ) as $key ) {
			$app[ $key ] = (int) $app[ $key ];
		}
	}
	$binding = null;
	$binding_ref = null;
	if ( is_array( $app ) && is_string( $app['binding_uuid'] ) && '' !== $app['binding_uuid'] ) {
		$binding = $wpdb->get_row( $wpdb->prepare( "SELECT id, binding_uuid, item_id, item_version_id, binding_revision, binding_fingerprint, state FROM {$tables['catalogue_asset_bindings']} WHERE binding_uuid = %s LIMIT 1", $app['binding_uuid'] ), ARRAY_A );
		if ( is_array( $binding ) ) {
			foreach ( array( 'id', 'item_id', 'item_version_id', 'binding_revision' ) as $key ) {
				$binding[ $key ] = (int) $binding[ $key ];
			}
			$binding_ref = array( 'schema_version' => 1, 'binding_id' => $binding['binding_uuid'], 'binding_revision' => $binding['binding_revision'], 'binding_fingerprint' => $binding['binding_fingerprint'] );
		}
	}
	return array(
		'case' => $case, 'spec' => $spec, 'source_uuid' => $source_uuid, 'source_ref' => $source_ref, 'admission' => free_library_direct_source_rehearsal_admission( $source_uuid ),
		'object' => $object, 'entry' => $entry, 'review' => $review, 'review_entry' => $review_entry, 'item_id' => $item['id'], 'version_id' => $version['id'],
		'intent' => $intent, 'application' => $app, 'binding' => $binding, 'binding_ref' => $binding_ref,
	);
}

/** @param array<string,string> $tables @return array<int,array<string,mixed>> */
function free_library_direct_source_rehearsal_rows( wpdb $wpdb, array $tables ): array {
	$rows = array();
	foreach ( array( 'source_import_applications', 'catalogue_asset_bindings', 'direct_source_delivery_proofs' ) as $logical ) {
		$rows[ $logical ] = $wpdb->get_results( "SELECT * FROM {$tables[ $logical ]} ORDER BY id ASC", ARRAY_A );
		free_library_direct_source_rehearsal_require( is_array( $rows[ $logical ] ), "Could not snapshot {$logical}." );
	}
	return $rows;
}

function free_library_direct_source_rehearsal_deliver( wpdb $wpdb, array $context, Free_Library_Catalogue_Source $source, ?array $registry_admission = null ): array {
	$admission = is_array( $registry_admission ) ? $registry_admission : $context['admission'];
	$registry = new Free_Library_Direct_Source_Registry( array( array( 'source' => $source, 'admission' => $admission ) ) );
	$service = new Free_Library_Local_Mount_Direct_Delivery_Service(
		new Free_Library_Catalogue_Asset_Resolver( static function (): string { return free_library_direct_source_rehearsal_timestamp(); }, array( 'Free_Library_Source_Boundary_Migration', 'verify' ) ),
		$registry,
		static function (): string { return free_library_direct_source_rehearsal_timestamp(); },
		static function (): string { return 'direct-source-rehearsal-request'; }
	);
	free_library_direct_source_rehearsal_require( is_array( $context['binding_ref'] ), 'Delivery requires an active binding reference.' );
	return $service->deliver( $context['binding_ref'], free_library_direct_source_rehearsal_delivery_request(), free_library_direct_source_rehearsal_delivery_policy( $context['item_id'] ) );
}

function free_library_direct_source_rehearsal_read_success( array $result, string $expected ): void {
	free_library_direct_source_rehearsal_require( 'ok' === ( $result['state'] ?? null ) && is_resource( $result['delivery_handle'] ?? null ), 'Direct delivery did not return a live success handle: ' . serialize( $result ) );
	$handle = $result['delivery_handle'];
	$bytes = stream_get_contents( $handle );
	free_library_direct_source_rehearsal_require( $bytes === $expected, 'Direct delivery returned unexpected source bytes.' );
	free_library_direct_source_rehearsal_require( true === fclose( $handle ), 'Direct delivery success handle did not close.' );
	free_library_direct_source_rehearsal_require( ! is_resource( $handle ), 'Direct delivery success handle remained open.' );
}

function free_library_direct_source_rehearsal_require_failure( array $result, string $state, string $reason ): void {
	free_library_direct_source_rehearsal_require( $state === ( $result['state'] ?? null ) && $reason === ( $result['reason_code'] ?? null ) && null === ( $result['delivery_handle'] ?? null ), 'Direct delivery failure was not exact: ' . serialize( $result ) );
}

function free_library_direct_source_rehearsal_phase_seed(): void {
	global $wpdb;
	$tables = Free_Library_Source_Boundary_Storage::table_names();
	free_library_direct_source_rehearsal_require( is_array( $tables ) && 28 === count( $tables ), 'Direct-source rehearsal requires the exact twenty-eight-table descriptor.' );
	$schema = Free_Library_Source_Boundary_Migration::verify();
	free_library_direct_source_rehearsal_require( is_array( $schema ) && true === ( $schema['verified'] ?? false ) && 12 === (int) ( $schema['schema_version'] ?? 0 ) && 'ready' === ( $schema['schema_state'] ?? null ), 'Direct-source rehearsal requires verified schema-v12 readiness.' );
	free_library_direct_source_rehearsal_seed( $wpdb, $tables );
	$source = free_library_direct_source_rehearsal_new_source( free_library_direct_source_rehearsal_source_uuid() );
	$admission = free_library_direct_source_rehearsal_admission( free_library_direct_source_rehearsal_source_uuid() );
	$primary = free_library_direct_source_rehearsal_case( $wpdb, $tables, 'primary' );
	$secondary = free_library_direct_source_rehearsal_case( $wpdb, $tables, 'secondary' );
	$stack = free_library_direct_source_rehearsal_stack( $source, $admission, array( 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa5', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa6', 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbb5', 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbb6' ) );
	foreach ( array( $primary, $secondary ) as $context ) {
		$result = $stack['composer']->execute( array( 'schema_version' => 1, 'intent' => $context['intent'], 'admission' => $admission ), 1 );
		free_library_direct_source_rehearsal_require( 'ok' === ( $result['state'] ?? null ) && is_array( $result['application'] ?? null ) && 'applied' === ( $result['application']['lifecycle_state'] ?? null ) && 2 === ( $result['application']['revision'] ?? null ), 'Initial direct-source application did not reach applied r2: ' . serialize( $result ) );
	}
	$primary = free_library_direct_source_rehearsal_case( $wpdb, $tables, 'primary' );
	$delivery = free_library_direct_source_rehearsal_deliver( $wpdb, $primary, $source );
	free_library_direct_source_rehearsal_read_success( $delivery, "Direct-source primary bytes v1.\n" );
	free_library_direct_source_rehearsal_require( 3 === $source->stat_calls && 1 === $source->open_calls, 'Initial composition did not perform the expected stat/open sequence.' );
	$rows = free_library_direct_source_rehearsal_rows( $wpdb, $tables );
	free_library_direct_source_rehearsal_require( 2 === count( $rows['source_import_applications'] ) && 2 === count( $rows['catalogue_asset_bindings'] ) && 2 === count( $rows['direct_source_delivery_proofs'] ), 'Initial direct-source application did not persist exactly two application/binding/proof triples.' );
	foreach ( $rows['source_import_applications'] as $row ) {
		free_library_direct_source_rehearsal_require( 'applied' === $row['lifecycle_state'] && 2 === (int) $row['revision'], 'Initial direct-source application row was not applied r2.' );
	}
	printf( "direct-source seed: ok (applications=%d bindings=%d proofs=%d)\n", count( $rows['source_import_applications'] ), count( $rows['catalogue_asset_bindings'] ), count( $rows['direct_source_delivery_proofs'] ) );
}

function free_library_direct_source_rehearsal_phase_replay(): void {
	global $wpdb;
	$tables = Free_Library_Source_Boundary_Storage::table_names();
	$context = free_library_direct_source_rehearsal_case( $wpdb, $tables, 'primary' );
	$before = free_library_direct_source_rehearsal_rows( $wpdb, $tables );
	$source = free_library_direct_source_rehearsal_new_source( $context['source_uuid'] );
	$stack = free_library_direct_source_rehearsal_stack( $source, $context['admission'] );
	$result = $stack['composer']->execute( array( 'schema_version' => 1, 'intent' => $context['intent'], 'admission' => $context['admission'] ), 1 );
	free_library_direct_source_rehearsal_require( 'ok' === ( $result['state'] ?? null ) && 'applied' === ( $result['application']['lifecycle_state'] ?? null ), 'Exact direct-source composer replay failed: ' . serialize( $result ) );
	$delivery = free_library_direct_source_rehearsal_deliver( $wpdb, $context, $source );
	free_library_direct_source_rehearsal_read_success( $delivery, "Direct-source primary bytes v1.\n" );
	$after = free_library_direct_source_rehearsal_rows( $wpdb, $tables );
	free_library_direct_source_rehearsal_same( $before, $after, 'Exact direct-source composer/delivery replay changed persistent rows.' );
	free_library_direct_source_rehearsal_require( 2 === $source->stat_calls && 1 === $source->open_calls, 'Exact direct-source replay did not perform one fresh stat and one read.' );
	printf( "direct-source replay: ok (zero additional application/binding/proof writes)\n" );
}

function free_library_direct_source_rehearsal_phase_byte_replacement(): void {
	global $wpdb;
	$tables = Free_Library_Source_Boundary_Storage::table_names();
	$context = free_library_direct_source_rehearsal_case( $wpdb, $tables, 'primary' );
	$source = free_library_direct_source_rehearsal_new_source( $context['source_uuid'] );
	$before = free_library_direct_source_rehearsal_rows( $wpdb, $tables );
	$delivery = free_library_direct_source_rehearsal_deliver( $wpdb, $context, $source );
	free_library_direct_source_rehearsal_require_failure( $delivery, 'conflict', 'conflict' );
	free_library_direct_source_rehearsal_require( 1 === $source->stat_calls && 0 === $source->open_calls, 'Atomic replacement did not fail before open.' );
	$stack = free_library_direct_source_rehearsal_stack( $source, $context['admission'] );
	$result = $stack['composer']->execute( array( 'schema_version' => 1, 'intent' => $context['intent'], 'admission' => $context['admission'] ), 1 );
	free_library_direct_source_rehearsal_require( 'conflict' === ( $result['state'] ?? null ) && 'conflict' === ( $result['reason_code'] ?? null ), 'Composer replay accepted an externally replaced source object: ' . serialize( $result ) );
	$after = free_library_direct_source_rehearsal_rows( $wpdb, $tables );
	free_library_direct_source_rehearsal_same( $before, $after, 'Atomic byte replacement changed application/binding/proof rows.' );
	printf( "direct-source byte replacement: ok (conflict before open/finalization)\n" );
}

function free_library_direct_source_rehearsal_phase_observation_drift(): void {
	global $wpdb;
	$tables = Free_Library_Source_Boundary_Storage::table_names();
	$context = free_library_direct_source_rehearsal_case( $wpdb, $tables, 'primary' );
	free_library_direct_source_rehearsal_require( 1 === $wpdb->query( $wpdb->prepare( "UPDATE {$tables['source_objects']} SET observation_revision = 2 WHERE id = %d", $context['object']['id'] ) ), 'Could not stage authoritative observation drift.' );
	$source = free_library_direct_source_rehearsal_new_source( $context['source_uuid'] );
	$delivery = free_library_direct_source_rehearsal_deliver( $wpdb, $context, $source );
	free_library_direct_source_rehearsal_require_failure( $delivery, 'conflict', 'conflict' );
	free_library_direct_source_rehearsal_require( 0 === $source->stat_calls && 0 === $source->open_calls, 'Observation drift reached source I/O.' );
	$stack = free_library_direct_source_rehearsal_stack( $source, $context['admission'] );
	$result = $stack['composer']->execute( array( 'schema_version' => 1, 'intent' => $context['intent'], 'admission' => $context['admission'] ), 1 );
	free_library_direct_source_rehearsal_require( 'conflict' === ( $result['state'] ?? null ), 'Composer accepted authoritative observation drift: ' . serialize( $result ) );
	free_library_direct_source_rehearsal_require( 0 === $source->stat_calls && 0 === $source->open_calls, 'Composer observation drift reached source I/O.' );
	free_library_direct_source_rehearsal_require( 1 === $wpdb->query( $wpdb->prepare( "UPDATE {$tables['source_objects']} SET observation_revision = 1 WHERE id = %d", $context['object']['id'] ) ), 'Could not restore authoritative observation revision.' );
	printf( "direct-source observation drift: ok (rejected before stat/open)\n" );
}

function free_library_direct_source_rehearsal_phase_generation_drift(): void {
	global $wpdb;
	$tables = Free_Library_Source_Boundary_Storage::table_names();
	$context = free_library_direct_source_rehearsal_case( $wpdb, $tables, 'primary' );
	free_library_direct_source_rehearsal_require( 1 === $wpdb->query( $wpdb->prepare( "UPDATE {$tables['catalogue_sources']} SET configuration_generation = 2 WHERE source_uuid = %s", $context['source_uuid'] ) ), 'Could not stage source generation drift.' );
	free_library_direct_source_rehearsal_require( 1 === $wpdb->query( $wpdb->prepare( "UPDATE {$tables['source_configurations']} SET configuration_generation = 2 WHERE configuration_ref = %s", free_library_direct_source_rehearsal_config_ref() ) ), 'Could not stage configuration generation drift.' );
	$source = free_library_direct_source_rehearsal_new_source( $context['source_uuid'] );
	$delivery = free_library_direct_source_rehearsal_deliver( $wpdb, $context, $source );
	free_library_direct_source_rehearsal_require_failure( $delivery, 'conflict', 'stale_generation' );
	free_library_direct_source_rehearsal_require( 0 === $source->stat_calls && 0 === $source->open_calls, 'Generation drift reached source I/O or fallback.' );
	free_library_direct_source_rehearsal_require( 1 === $wpdb->query( $wpdb->prepare( "UPDATE {$tables['catalogue_sources']} SET configuration_generation = 1 WHERE source_uuid = %s", $context['source_uuid'] ) ), 'Could not restore source generation.' );
	free_library_direct_source_rehearsal_require( 1 === $wpdb->query( $wpdb->prepare( "UPDATE {$tables['source_configurations']} SET configuration_generation = 1 WHERE configuration_ref = %s", free_library_direct_source_rehearsal_config_ref() ) ), 'Could not restore configuration generation.' );
	printf( "direct-source generation drift: ok (stale generation before stat/open)\n" );
}

function free_library_direct_source_rehearsal_phase_identity_mismatch(): void {
	global $wpdb;
	$tables = Free_Library_Source_Boundary_Storage::table_names();
	$context = free_library_direct_source_rehearsal_case( $wpdb, $tables, 'primary' );
	$wrong_source = free_library_direct_source_rehearsal_new_source( 'dddddddd-dddd-4ddd-8ddd-ddddddddddd1' );
	$delivery = free_library_direct_source_rehearsal_deliver( $wpdb, $context, $wrong_source );
	free_library_direct_source_rehearsal_require_failure( $delivery, 'conflict', 'stale_generation' );
	free_library_direct_source_rehearsal_require( 0 === $wrong_source->stat_calls && 0 === $wrong_source->open_calls, 'Runtime source identity mismatch reached stat/open.' );
	printf( "direct-source identity mismatch: ok (admission rejected before stat/open)\n" );
}

function free_library_direct_source_rehearsal_phase_admission_drift(): void {
	global $wpdb;
	$tables = Free_Library_Source_Boundary_Storage::table_names();
	$context = free_library_direct_source_rehearsal_case( $wpdb, $tables, 'primary' );
	$source = free_library_direct_source_rehearsal_new_source( $context['source_uuid'] );
	$drifted_admission = free_library_direct_source_rehearsal_admission( $context['source_uuid'], 2 );
	$delivery = free_library_direct_source_rehearsal_deliver( $wpdb, $context, $source, $drifted_admission );
	free_library_direct_source_rehearsal_require_failure( $delivery, 'conflict', 'stale_generation' );
	free_library_direct_source_rehearsal_require( 0 === $source->descriptor_calls && 0 === $source->stat_calls && 0 === $source->open_calls, 'Admission generation drift reached source descriptor/stat/open.' );
	printf( "direct-source admission drift: ok (registry mismatch before descriptor/stat/open)\n" );
}

function free_library_direct_source_rehearsal_phase_disabled(): void {
	global $wpdb;
	$tables = Free_Library_Source_Boundary_Storage::table_names();
	$context = free_library_direct_source_rehearsal_case( $wpdb, $tables, 'primary' );
	$source = free_library_direct_source_rehearsal_new_source( $context['source_uuid'], false );
	$delivery = free_library_direct_source_rehearsal_deliver( $wpdb, $context, $source );
	free_library_direct_source_rehearsal_require_failure( $delivery, 'unavailable', 'not_ready' );
	free_library_direct_source_rehearsal_require( 0 === $source->stat_calls && 0 === $source->open_calls, 'Disabled source reached stat/open.' );
	printf( "direct-source disabled: ok (not_ready before stat/open)\n" );
}

function free_library_direct_source_rehearsal_phase_removal(): void {
	global $wpdb;
	$tables = Free_Library_Source_Boundary_Storage::table_names();
	$context = free_library_direct_source_rehearsal_case( $wpdb, $tables, 'secondary' );
	$source = free_library_direct_source_rehearsal_new_source( $context['source_uuid'] );
	$delivery = free_library_direct_source_rehearsal_deliver( $wpdb, $context, $source );
	free_library_direct_source_rehearsal_require_failure( $delivery, 'unavailable', 'not_found' );
	free_library_direct_source_rehearsal_require( 1 === $source->stat_calls && 0 === $source->open_calls, 'Removed bound source object did not fail as one finite stat-only outcome.' );
	printf( "direct-source removal: ok (finite not_found/no handle/no fallback)\n" );
}

function free_library_direct_source_rehearsal_phase_probe_race(): void {
	global $wpdb;
	$tables = Free_Library_Source_Boundary_Storage::table_names();
	$context = free_library_direct_source_rehearsal_case( $wpdb, $tables, 'race' );
	free_library_direct_source_rehearsal_require( null === $context['application'] && null === $context['binding_ref'], 'Probe-race case already had an application or binding.' );
	$before = free_library_direct_source_rehearsal_rows( $wpdb, $tables );
	$inner = free_library_direct_source_rehearsal_new_source( $context['source_uuid'] );
	$source = new Free_Library_Direct_Source_Rehearsal_Race_Source( $inner, $wpdb, $tables['source_objects'], $context['object']['id'] );
	$stack = free_library_direct_source_rehearsal_stack( $source, $context['admission'], array( 'cccccccc-cccc-4ccc-8ccc-ccccccccccc5', 'cccccccc-cccc-4ccc-8ccc-ccccccccccc6' ) );
	$result = $stack['composer']->execute( array( 'schema_version' => 1, 'intent' => $context['intent'], 'admission' => $context['admission'] ), 1 );
	free_library_direct_source_rehearsal_require( 'conflict' === ( $result['state'] ?? null ) && 'conflict' === ( $result['reason_code'] ?? null ), 'Probe-to-commit race was not refused: ' . serialize( $result ) );
	free_library_direct_source_rehearsal_require( 1 === $inner->stat_calls && 0 === $inner->open_calls, 'Probe-to-commit race did not stat exactly once without opening bytes.' );
	$after = free_library_direct_source_rehearsal_rows( $wpdb, $tables );
	free_library_direct_source_rehearsal_require( count( $before['source_import_applications'] ) + 1 === count( $after['source_import_applications'] ), 'Probe race did not retain one prepared application checkpoint.' );
	free_library_direct_source_rehearsal_same( $before['catalogue_asset_bindings'], $after['catalogue_asset_bindings'], 'Probe race wrote a binding after authoritative drift.' );
	free_library_direct_source_rehearsal_same( $before['direct_source_delivery_proofs'], $after['direct_source_delivery_proofs'], 'Probe race wrote a delivery proof after authoritative drift.' );
	$app = $wpdb->get_row( $wpdb->prepare( "SELECT lifecycle_state, revision, binding_uuid FROM {$tables['source_import_applications']} WHERE target_item_version_id = %d LIMIT 1", $context['version_id'] ), ARRAY_A );
	free_library_direct_source_rehearsal_require( is_array( $app ) && 'prepared' === $app['lifecycle_state'] && 1 === (int) $app['revision'] && ( null === $app['binding_uuid'] || '' === $app['binding_uuid'] ), 'Probe race did not leave prepared r1 without a binding.' );
	free_library_direct_source_rehearsal_require( 1 === $wpdb->query( $wpdb->prepare( "UPDATE {$tables['source_objects']} SET observation_revision = 1 WHERE id = %d", $context['object']['id'] ) ), 'Could not restore probe-race observation revision.' );
	printf( "direct-source probe race: ok (prepared r1 retained; no binding/proof)\n" );
}

$phase = getenv( 'FL_DIRECT_SOURCE_PHASE' );
if ( ! is_string( $phase ) || '' === $phase ) {
	throw new RuntimeException( 'Direct-source rehearsal phase is required.' );
}
switch ( $phase ) {
	case 'seed':
		free_library_direct_source_rehearsal_phase_seed();
		break;
	case 'replay':
		free_library_direct_source_rehearsal_phase_replay();
		break;
	case 'byte-replacement':
		free_library_direct_source_rehearsal_phase_byte_replacement();
		break;
	case 'observation-drift':
		free_library_direct_source_rehearsal_phase_observation_drift();
		break;
	case 'generation-drift':
		free_library_direct_source_rehearsal_phase_generation_drift();
		break;
	case 'identity-mismatch':
		free_library_direct_source_rehearsal_phase_identity_mismatch();
		break;
	case 'admission-drift':
		free_library_direct_source_rehearsal_phase_admission_drift();
		break;
	case 'disabled':
		free_library_direct_source_rehearsal_phase_disabled();
		break;
	case 'removal':
		free_library_direct_source_rehearsal_phase_removal();
		break;
	case 'probe-race':
		free_library_direct_source_rehearsal_phase_probe_race();
		break;
	default:
		throw new RuntimeException( 'Unsupported direct-source rehearsal phase: ' . $phase );
}
