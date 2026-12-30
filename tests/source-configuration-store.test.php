<?php
declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-boundary-storage.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-boundary-migration.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-canonical-json.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/interface-free-library-source-configuration-handler.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-configuration-handler-registry.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-configuration-store.php';

function source_configuration_test_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function source_configuration_test_failure( array $result, string $reason ): void {
	source_configuration_test_assert( array( 'state', 'reason' ) === array_keys( $result ), 'Failure results must be finite and redacted.' );
	source_configuration_test_assert( 'rejected' === $result['state'] && $reason === $result['reason'], "Expected failure reason {$reason}." );
}

final class Source_Configuration_Test_Handler implements Free_Library_Source_Configuration_Handler {
	public $mode = 'normal';

	public function source_type(): string { return 'local_mount'; }

	public function schema_version(): int { return 1; }

	public function normalize( array $candidate ): array {
		if ( 'throw' === $this->mode ) {
			throw new RuntimeException( 'handler secret/path detail' );
		}
		if ( 'reject' === $this->mode ) {
			return array( 'state' => 'rejected', 'reason' => 'candidate_contains_private_detail' );
		}
		if ( 'malformed' === $this->mode ) {
			return array( 'state' => 'accepted', 'reason' => 'accepted', 'payload' => array( 'not' => 'json' ) );
		}
		if ( 'drift' === $this->mode ) {
			$candidate['handler_added'] = true;
		}
		$encoded = Free_Library_Source_Canonical_JSON::encode( $candidate );
		if ( 'accepted' !== $encoded['state'] ) {
			return array( 'state' => 'rejected', 'reason' => 'candidate_invalid' );
		}
		return array( 'state' => 'accepted', 'reason' => 'accepted', 'payload' => $encoded['payload'] );
	}
}

final class Source_Configuration_Test_Webdav_Handler implements Free_Library_Source_Configuration_Handler {
	public function source_type(): string { return 'webdav'; }
	public function schema_version(): int { return 1; }
	public function normalize( array $candidate ): array {
		$encoded = Free_Library_Source_Canonical_JSON::encode( $candidate );
		return 'accepted' === $encoded['state']
			? array( 'state' => 'accepted', 'reason' => 'accepted', 'payload' => $encoded['payload'] )
			: array( 'state' => 'rejected', 'reason' => 'candidate_invalid' );
	}
}

final class Source_Configuration_Test_Unsupported_Handler implements Free_Library_Source_Configuration_Handler {
	public function source_type(): string { return 'floppy_disk'; }
	public function schema_version(): int { return 1; }
	public function normalize( array $candidate ): array { return array( 'state' => 'rejected', 'reason' => 'nope' ); }
}

final class Source_Configuration_Test_Bad_Version_Handler implements Free_Library_Source_Configuration_Handler {
	public function source_type(): string { return 'local_mount'; }
	public function schema_version(): int { return 2; }
	public function normalize( array $candidate ): array { return array( 'state' => 'rejected', 'reason' => 'nope' ); }
}

final class Source_Configuration_Test_Throwing_Handler implements Free_Library_Source_Configuration_Handler {
	public function source_type(): string { throw new RuntimeException( 'private descriptor' ); }
	public function schema_version(): int { return 1; }
	public function normalize( array $candidate ): array { return array( 'state' => 'rejected', 'reason' => 'nope' ); }
}

final class Source_Configuration_Test_WPDB {
	public $prefix = 'wp_';
	public $options = 'wp_options';
	public $last_error = '';
	public $database_error = false;
	public $ambiguous_insert = false;
	public $false_insert = false;
	public $prepare_calls = array();
	public $queries = array();
	public $configuration_rows = array();
	private $prepared = array();
	private $prepared_counter = 0;
	private $tables = array();
	private $columns = array();
	private $indexes = array();

	public function __construct() {
		$names = array(
			'catalogue_sources' => 'wp_free_library_catalogue_sources',
			'source_objects' => 'wp_free_library_source_objects',
			'managed_blobs' => 'wp_free_library_managed_blobs',
			'durable_jobs' => 'wp_free_library_durable_jobs',
			'source_configurations' => 'wp_free_library_source_configurations',
			'source_secrets' => 'wp_free_library_source_secrets',
			'catalogue_asset_bindings' => 'wp_free_library_catalogue_asset_bindings',
			'source_scan_sessions' => 'wp_free_library_source_scan_sessions',
			'source_scan_entries' => 'wp_free_library_source_scan_entries',
			'source_scan_spools' => 'wp_free_library_source_scan_spools',
			'source_scan_spool_entries' => 'wp_free_library_source_scan_spool_entries',
			'source_scan_entry_analyses' => 'wp_free_library_source_scan_analyses',
			'source_scan_duplicate_candidates' => 'wp_free_library_source_scan_duplicates',
			'source_import_reviews' => 'wp_free_library_source_import_reviews',
			'source_import_review_entries' => 'wp_free_library_source_import_entries',
			'source_import_applications' => 'wp_free_library_source_import_application',
			'direct_source_delivery_proofs' => 'wp_free_library_direct_source_proof',
			'source_retention_cases' => 'wp_free_library_source_retention_cases',
			'source_retention_evidence' => 'wp_free_library_source_retention_evidence',
			'source_retention_reviews' => 'wp_free_library_source_retention_reviews',
			'managed_blob_cleanup_requests' => 'wp_free_library_blob_cleanup_requests',
			'source_version_links' => 'wp_free_library_source_links',
			'source_link_events' => 'wp_free_library_source_link_events',
			'source_folders' => 'wp_free_library_source_folders',
			'source_proposals' => 'wp_free_library_source_proposals',
			'source_proposal_objects' => 'wp_free_library_source_proposal_objects',
			'source_apply_reservations' => 'wp_free_library_source_apply_reservations',
			'source_ignores' => 'wp_free_library_source_ignores',
			'source_object_analyses' => 'wp_free_library_source_object_analyses',
			'source_lookups' => 'wp_free_library_source_lookups',
		);
		$descriptor = Free_Library_Source_Boundary_Storage::schema_descriptor();
		foreach ( $descriptor['tables'] as $logical => $definition ) {
			$table = $names[ $logical ];
			$this->tables[ $table ] = true;
			$this->columns[ $table ] = $this->column_rows( $definition );
			$this->indexes[ $table ] = $this->index_rows( $definition );
		}
	}

	public function prepare( $query, ...$args ) {
		$this->prepare_calls[] = array( $query, $args );
		$key = '__prepared_' . (++$this->prepared_counter);
		$this->prepared[ $key ] = array( 'query' => $query, 'args' => $args );
		return $key;
	}

	public function get_results( $query, $output = null ) {
		$this->queries[] = $query;
		if ( $this->database_error ) {
			$this->last_error = 'private database detail';
			return null;
		}
		$this->last_error = '';
		$prepared = $this->resolve( $query );
		$sql = $prepared['query'];
		if ( false !== stripos( $sql, 'SHOW TABLES LIKE' ) ) {
			$pattern = (string) ( $prepared['args'][0] ?? '' );
			$prefix = rtrim( $pattern, '%' );
			$rows = array();
			foreach ( array_keys( $this->tables ) as $table ) {
				if ( 0 === strpos( $table, $prefix ) ) {
					$rows[] = array( $table );
				}
			}
			return $rows;
		}
		if ( preg_match( '/SHOW COLUMNS FROM ([a-z0-9_]+)/i', $sql, $matches ) ) {
			return $this->columns[ $matches[1] ] ?? array();
		}
		if ( preg_match( '/SHOW INDEX FROM ([a-z0-9_]+)/i', $sql, $matches ) ) {
			return $this->indexes[ $matches[1] ] ?? array();
		}
		return array();
	}

	public function get_var( $query ) {
		$this->queries[] = $query;
		if ( $this->database_error ) {
			$this->last_error = 'private database detail';
			return null;
		}
		$this->last_error = '';
		$prepared = $this->resolve( $query );
		$sql = $prepared['query'];
		if ( false !== stripos( $sql, 'information_schema.TABLES' ) ) {
			return 'InnoDB';
		}
		return null;
	}

	public function get_row( $query, $output = null ) {
		$this->queries[] = $query;
		if ( $this->database_error ) {
			$this->last_error = 'private database detail';
			return null;
		}
		$this->last_error = '';
		$prepared = $this->resolve( $query );
		$sql = $prepared['query'];
		if ( false !== stripos( $sql, 'FROM wp_options' ) ) {
			return array(
				'option_value' => serialize( array( 'schema_version' => 14, 'target_schema_version' => 14, 'status' => 'ready' ) ),
				'autoload' => 'no',
			);
		}
		if ( false !== stripos( $sql, 'FROM wp_free_library_source_configurations' ) ) {
			$reference = (string) ( $prepared['args'][0] ?? '' );
			return $this->configuration_rows[ $reference ] ?? null;
		}
		$this->last_error = 'unexpected private select';
		return null;
	}

	public function query( $query ) {
		$this->queries[] = $query;
		if ( $this->database_error ) {
			$this->last_error = 'private database detail';
			return false;
		}
		$this->last_error = '';
		$prepared = $this->resolve( $query );
		if ( false === stripos( $prepared['query'], 'INSERT INTO wp_free_library_source_configurations' ) ) {
			$this->last_error = 'unexpected private mutation';
			return false;
		}
		$args = $prepared['args'];
		$this->configuration_rows[ (string) $args[0] ] = array(
			'configuration_ref' => (string) $args[0],
			'source_uuid' => (string) $args[1],
			'source_type' => (string) $args[2],
			'configuration_schema_version' => (string) $args[3],
			'configuration_generation' => (string) $args[4],
			'payload' => (string) $args[5],
			'payload_fingerprint' => (string) $args[6],
			'created_by' => (string) $args[7],
			'created_at' => (string) $args[8],
		);
		return $this->false_insert ? false : ( $this->ambiguous_insert ? false : 1 );
	}

	private function resolve( $query ): array {
		return is_string( $query ) && isset( $this->prepared[ $query ] ) ? $this->prepared[ $query ] : array( 'query' => (string) $query, 'args' => array() );
	}

	private function column_rows( array $definition ): array {
		$unique = array();
		foreach ( $definition['indexes'] as $index => $info ) {
			if ( $info['unique'] ) {
				foreach ( $info['columns'] as $column ) {
					$unique[ $column ] = 'PRIMARY' === $index ? 'PRI' : 'UNI';
				}
			}
		}
		$rows = array();
		foreach ( $definition['columns'] as $name => $column ) {
			$key = $unique[ $name ] ?? '';
			if ( '' === $key ) {
				foreach ( $definition['indexes'] as $info ) {
					if ( ! $info['unique'] && in_array( $name, $info['columns'], true ) ) {
						$key = 'MUL';
						break;
					}
				}
			}
			$rows[] = array(
				'Field' => $name,
				'Type' => $column['type'],
				'Null' => $column['null'],
				'Key' => $key,
				'Default' => $column['default'],
				'Extra' => $column['extra'],
			);
		}
		return $rows;
	}

	private function index_rows( array $definition ): array {
		$rows = array();
		foreach ( $definition['indexes'] as $name => $info ) {
			foreach ( $info['columns'] as $position => $column ) {
				$rows[] = array(
					'Key_name' => $name,
					'Non_unique' => $info['unique'] ? '0' : '1',
					'Seq_in_index' => $position + 1,
					'Column_name' => $column,
					'Index_type' => 'BTREE',
					'Collation' => 'A',
				);
			}
		}
		return $rows;
	}
}

global $wpdb;
$wpdb = new Source_Configuration_Test_WPDB();

// Canonical ordering and JSON-domain rejection.
$ordered = Free_Library_Source_Canonical_JSON::encode( array( 'z' => 1, 'a' => array( 'second', 'first' ) ) );
source_configuration_test_assert( 'accepted' === $ordered['state'] && '{"a":["second","first"],"z":1}' === $ordered['payload'], 'Map keys must sort while list order remains unchanged.' );
source_configuration_test_assert( $ordered['fingerprint'] === hash( 'sha256', $ordered['payload'] ), 'Canonical fingerprints must be lowercase SHA-256.' );
source_configuration_test_failure( Free_Library_Source_Canonical_JSON::encode( array( 1 => 'numeric-map' ) ), 'numeric_key_map' );
source_configuration_test_failure( Free_Library_Source_Canonical_JSON::encode( array( 0 => 'list', 'mixed' => true ) ), 'numeric_key_map' );
source_configuration_test_failure( Free_Library_Source_Canonical_JSON::encode( new stdClass() ), 'invalid_domain' );
$resource = fopen( 'php://memory', 'rb' );
source_configuration_test_failure( Free_Library_Source_Canonical_JSON::encode( $resource ), 'invalid_domain' );
fclose( $resource );
source_configuration_test_failure( Free_Library_Source_Canonical_JSON::encode( INF ), 'nonfinite_float' );
source_configuration_test_failure( Free_Library_Source_Canonical_JSON::encode( "\xC3\x28" ), 'invalid_utf8' );
source_configuration_test_failure( Free_Library_Source_Canonical_JSON::encode( array( 'payload' => str_repeat( 'x', Free_Library_Source_Canonical_JSON::MAX_ENCODED_BYTES ) ) ), 'payload_too_large' );
$deep = 'leaf';
for ( $index = 0; $index <= Free_Library_Source_Canonical_JSON::MAX_DEPTH; $index++ ) {
	$deep = array( $deep );
}
source_configuration_test_failure( Free_Library_Source_Canonical_JSON::encode( $deep ), 'depth_exceeded' );
source_configuration_test_failure( Free_Library_Source_Canonical_JSON::encode( array( 'safe' => 'value' ), str_repeat( 'a', 64 ) ), 'fingerprint_mismatch' );
$redacted = Free_Library_Source_Canonical_JSON::encode( array( 'private_path' => '/secret/library', 'token' => 'secret-token' ), str_repeat( 'b', 64 ) );
source_configuration_test_assert( false === strpos( serialize( $redacted ), '/secret/library' ) && false === strpos( serialize( $redacted ), 'secret-token' ), 'Canonical failure must not return its input.' );

// Handler registration and normalization remain finite and inert.
$handler = new Source_Configuration_Test_Handler();
$registry = new Free_Library_Source_Configuration_Handler_Registry();
source_configuration_test_assert( 'accepted' === $registry->add( $handler )['state'], 'A valid local-mount handler must register.' );
source_configuration_test_failure( $registry->add( $handler ), 'duplicate_source_type' );
source_configuration_test_failure( $registry->add( new Source_Configuration_Test_Unsupported_Handler() ), 'unsupported_source_type' );
source_configuration_test_failure( $registry->add( new Source_Configuration_Test_Bad_Version_Handler() ), 'unsupported_schema_version' );
source_configuration_test_failure( $registry->add( new Source_Configuration_Test_Throwing_Handler() ), 'handler_descriptor_failed' );
source_configuration_test_failure( $registry->add( new stdClass() ), 'invalid_handler' );
$normalized = $registry->normalize( 'local_mount', 1, array( 'root_ref' => 'opaque-root' ) );
source_configuration_test_assert( 'accepted' === $normalized['state'] && '{"root_ref":"opaque-root"}' === $normalized['payload'], 'Registry must return a canonical handler payload.' );
$handler->mode = 'throw';
source_configuration_test_failure( $registry->normalize( 'local_mount', 1, array( 'root_ref' => 'opaque-root' ) ), 'handler_failed' );
$handler->mode = 'reject';
source_configuration_test_failure( $registry->normalize( 'local_mount', 1, array( 'root_ref' => 'opaque-root' ) ), 'handler_rejected' );
$handler->mode = 'malformed';
source_configuration_test_failure( $registry->normalize( 'local_mount', 1, array( 'root_ref' => 'opaque-root' ) ), 'handler_malformed' );
$handler->mode = 'normal';

// Schema-unavailable and input validation fail before INSERT.
$store = new Free_Library_Source_Configuration_Store( $registry, static function (): string { return 'cfg_v1_test_0001'; }, static function (): string { return '2026-08-25 12:00:00'; } );
$valid_candidate = array(
	'source_uuid' => '123e4567-e89b-12d3-a456-426614174000',
	'source_type' => 'local_mount',
	'configuration_schema_version' => 1,
	'configuration_generation' => 1,
	'actor' => 7,
	'payload' => array( 'root_ref' => 'opaque-root' ),
);
$wpdb->database_error = true;
source_configuration_test_failure( $store->insert( $valid_candidate ), 'schema_unavailable' );
$wpdb->database_error = false;
source_configuration_test_failure( $store->insert( array_merge( $valid_candidate, array( 'source_uuid' => 'UPPER-UUID' ) ) ), 'invalid_candidate' );
source_configuration_test_failure( $store->insert( array_merge( $valid_candidate, array( 'actor' => 0 ) ) ), 'invalid_candidate' );
source_configuration_test_failure( $store->insert( array_merge( $valid_candidate, array( 'configuration_generation' => 0 ) ) ), 'invalid_candidate' );
source_configuration_test_failure( $store->read( array( 'configuration_ref' => 'cfg_v1_test_0001', 'source_uuid' => 'UPPER-UUID', 'source_type' => 'local_mount', 'configuration_schema_version' => 1, 'configuration_generation' => 1 ) ), 'invalid_locator' );

// Prepared INSERT, exact readback, and an ambiguous false return.
$inserted = $store->insert( $valid_candidate );
source_configuration_test_assert( 'accepted' === $inserted['state'] && 'cfg_v1_test_0001' === $inserted['configuration_ref'], 'Valid configuration must be inserted and reread: ' . serialize( $inserted ) );
$insert_prepare_calls = array_filter( $wpdb->prepare_calls, static function ( $call ) { return false !== strpos( $call[0], 'INSERT INTO' ); } );
source_configuration_test_assert( 1 === count( $insert_prepare_calls ), 'Configuration INSERT must be prepared.' );
$locator = array(
	'configuration_ref' => 'cfg_v1_test_0001',
	'source_uuid' => $valid_candidate['source_uuid'],
	'source_type' => $valid_candidate['source_type'],
	'configuration_schema_version' => 1,
	'configuration_generation' => 1,
);
$read = $store->read( $locator );
source_configuration_test_assert( 'accepted' === $read['state'] && '{"root_ref":"opaque-root"}' === $read['payload'], 'Exact read must return the bounded canonical payload.' );
$wpdb->configuration_rows['cfg_v1_test_0002'] = $wpdb->configuration_rows['cfg_v1_test_0001'];
$wpdb->configuration_rows['cfg_v1_test_0002']['configuration_ref'] = 'cfg_v1_test_0002';
$wpdb->ambiguous_insert = true;
$ambiguous = new Free_Library_Source_Configuration_Store( $registry, static function (): string { return 'cfg_v1_test_0002'; }, static function (): string { return '2026-08-25 12:00:00'; } );
$ambiguous_result = $ambiguous->insert( $valid_candidate );
source_configuration_test_assert( 'accepted' === $ambiguous_result['state'], 'A false/ambiguous insert with exact successful readback must count as success.' );
$wpdb->ambiguous_insert = false;

// Stored fingerprint/canonical/handler drift fails closed with redacted shapes.
$wpdb->configuration_rows['cfg_v1_test_0001']['payload_fingerprint'] = str_repeat( 'a', 64 );
source_configuration_test_failure( $store->read( $locator ), 'configuration_invalid' );
$wpdb->configuration_rows['cfg_v1_test_0001']['payload_fingerprint'] = hash( 'sha256', $wpdb->configuration_rows['cfg_v1_test_0001']['payload'] );
$wpdb->configuration_rows['cfg_v1_test_0001']['payload'] = '{"root_ref":"opaque-root","a":1}';
$wpdb->configuration_rows['cfg_v1_test_0001']['payload_fingerprint'] = hash( 'sha256', $wpdb->configuration_rows['cfg_v1_test_0001']['payload'] );
source_configuration_test_failure( $store->read( $locator ), 'configuration_invalid' );
$wpdb->configuration_rows['cfg_v1_test_0001']['payload'] = '{"root_ref":"opaque-root"}';
$wpdb->configuration_rows['cfg_v1_test_0001']['payload_fingerprint'] = hash( 'sha256', $wpdb->configuration_rows['cfg_v1_test_0001']['payload'] );
$handler->mode = 'drift';
source_configuration_test_failure( $store->read( $locator ), 'configuration_drifted' );

source_configuration_test_assert( false === strpos( serialize( $inserted ), 'private_path' ) && false === strpos( serialize( $inserted ), 'secret-token' ), 'Successful insert envelope must not contain unrequested private input.' );
fwrite( STDOUT, "source configuration store tests passed\n" );
