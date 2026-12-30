<?php
/**
 * Focused regression coverage for the protected source registry.
 */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
define( 'ARRAY_A', 'ARRAY_A' );

final class Source_Registry_Fake_WPDB {
	public $prefix = 'wp_';
	public $last_error = '';
	public $sources = array();
	public $configurations = array();
	public $secrets = array();
	/** Rows the real configuration and secret stores wrote, by their reference. */
	public $rows = array();
	public $in_transaction = false;
	public $fail_start = false;
	public $fail_commit = '';
	public $fail_rollback = '';
	public $rollback_count = 0;
	public $fail_guard_probe = false;
	public $update_noop = false;
	public $fail_reads = false;
	public $write_count = 0;
	public $transaction_start_count = 0;

	private $snapshot = null;
	private $prepared = array();
	private $prepared_sequence = 0;
	private $guard_savepoint = false;
	private $last_diagnostic = null;
	private $errors_suppressed = false;

	public function suppress_errors( $suppress = true ) {
		$previous = $this->errors_suppressed;
		$this->errors_suppressed = (bool) $suppress;
		return $previous;
	}

	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$token = '__registry_prepared_' . ++$this->prepared_sequence;
		$this->prepared[ $token ] = array( 'query' => $query, 'args' => $args );
		return $token;
	}

	public function get_var( $query ) {
		$this->last_error = 'unexpected scalar query';
		return null;
	}

	public function query( $query ) {
		if ( 0 === strpos( $query, 'SAVEPOINT free_library_command_guard_' ) ) {
			if ( $this->fail_guard_probe ) {
				$this->fail_guard_probe = false;
				$this->last_error = 'guard probe unavailable';
				$this->last_diagnostic = array( 'Level' => 'Error', 'Code' => 2013, 'Message' => 'connection unavailable' );
				return false;
			}
			$this->guard_savepoint = $this->in_transaction;
			return 0;
		}
		if ( 0 === strpos( $query, 'RELEASE SAVEPOINT free_library_command_guard_' ) ) {
			if ( $this->guard_savepoint ) {
				$this->guard_savepoint = false;
				return 0;
			}
			$this->last_error = 'SAVEPOINT does not exist';
			$this->last_diagnostic = array( 'Level' => 'Error', 'Code' => 1305, 'Message' => 'SAVEPOINT does not exist' );
			return false;
		}
		if ( 'START TRANSACTION' === $query ) {
			if ( $this->fail_start || $this->in_transaction ) {
				$this->last_error = 'transaction unavailable';
				return false;
			}
			$this->transaction_start_count++;
			$this->snapshot = array( $this->sources, $this->configurations, $this->secrets, $this->rows );
			$this->in_transaction = true;
			return 0;
		}
		if ( 'ROLLBACK AND NO CHAIN NO RELEASE' === $query ) {
			$this->rollback_count++;
			if ( 'throw' === $this->fail_rollback ) {
				$this->fail_rollback = '';
				throw new RuntimeException( 'rollback transport failure' );
			}
			if ( 'error' === $this->fail_rollback ) {
				$this->fail_rollback = '';
				$this->last_error = 'rollback failed';
				return false;
			}
			if ( 'false' === $this->fail_rollback ) {
				$this->fail_rollback = '';
				return false;
			}
			if ( $this->in_transaction && is_array( $this->snapshot ) ) {
				list( $this->sources, $this->configurations, $this->secrets, $this->rows ) = $this->snapshot;
			}
			$this->snapshot = null;
			$this->in_transaction = false;
			return 0;
		}
		if ( 'COMMIT AND NO CHAIN NO RELEASE' === $query ) {
			if ( 'failed' === $this->fail_commit ) {
				$this->fail_commit = '';
				$this->last_error = 'commit failed';
				return false;
			}
			if ( 'rolled_back' === $this->fail_commit ) {
				list( $this->sources, $this->configurations, $this->secrets, $this->rows ) = $this->snapshot;
				$this->snapshot = null;
				$this->in_transaction = false;
				$this->fail_commit = '';
				$this->last_error = 'ambiguous commit';
				return false;
			}
			if ( 'committed' === $this->fail_commit ) {
				$this->snapshot = null;
				$this->in_transaction = false;
				$this->fail_commit = '';
				$this->last_error = 'ambiguous commit';
				return false;
			}
			$this->snapshot = null;
			$this->in_transaction = false;
			return 0;
		}

		$prepared = $this->prepared[ $query ] ?? null;
		if ( ! is_array( $prepared ) ) {
			$this->last_error = 'unprepared write';
			return false;
		}
		$sql = $prepared['query'];
		$args = $prepared['args'];
		if ( 1 === preg_match( '/\AINSERT INTO \S+_(?:configurations|secrets) \(([^)]+)\)/', $sql, $found ) ) {
			$row = array_combine( explode( ', ', $found[1] ), $args );
			$this->rows[ $args[0] ] = $row;
			$this->write_count++;
			return 1;
		}
		if ( 0 === strpos( $sql, 'INSERT INTO ' ) ) {
			$uuid = $args[0];
			if ( isset( $this->sources[ $uuid ] ) ) {
				return 0;
			}
			$this->sources[ $uuid ] = array(
				'source_uuid' => $uuid,
				'source_type' => $args[1],
				'label' => $args[2],
				'enabled' => (int) $args[3],
				'configuration_ref' => $args[4],
				'credential_ref' => '' === $args[5] ? null : $args[5],
				'configuration_generation' => (int) $args[6],
				'readiness_state' => $args[7],
				'readiness_code' => '' === $args[8] ? null : $args[8],
				'cursor_ref' => '' === $args[9] ? null : $args[9],
				'cursor_fingerprint' => '' === $args[10] ? null : $args[10],
				'revision' => (int) $args[11],
				'created_by' => (int) $args[12],
				'updated_by' => (int) $args[13],
				'created_at' => $args[14],
				'updated_at' => $args[15],
			);
			$this->write_count++;
			return 1;
		}
		if ( 0 === strpos( $sql, 'UPDATE ' ) ) {
			if ( $this->update_noop ) {
				$this->update_noop = false;
				return 0;
			}
			$uuid = $args[10];
			$current = $this->sources[ $uuid ] ?? null;
			if ( ! is_array( $current ) || $current['revision'] !== (int) $args[11] || $current['configuration_generation'] !== (int) $args[12] || $current['configuration_ref'] !== $args[13] ) {
				return 0;
			}
			if ( null === $current['credential_ref'] ? 14 !== count( $args ) : ( 15 !== count( $args ) || $current['credential_ref'] !== $args[14] ) ) {
				return 0;
			}
			$current['label'] = $args[0];
			$current['enabled'] = (int) $args[1];
			$current['configuration_ref'] = $args[2];
			$current['credential_ref'] = '' === $args[3] ? null : $args[3];
			$current['configuration_generation'] = (int) $args[4];
			$current['readiness_state'] = $args[5];
			$current['readiness_code'] = '' === $args[6] ? null : $args[6];
			$current['revision'] = (int) $args[7];
			$current['updated_by'] = (int) $args[8];
			$current['updated_at'] = $args[9];
			$this->sources[ $uuid ] = $current;
			$this->write_count++;
			return 1;
		}
		$this->last_error = 'unexpected write';
		return false;
	}

	public function get_row( $query, $format = 'ARRAY_A' ) {
		if ( 'SHOW ERRORS LIMIT 1' === $query ) {
			$diagnostic = $this->last_diagnostic;
			$this->last_error = '';
			return $diagnostic;
		}
		if ( $this->fail_reads ) {
			$this->last_error = 'read unavailable';
			return null;
		}
		$prepared = $this->prepared[ $query ] ?? null;
		if ( is_array( $prepared ) && 1 === preg_match( '/\ASELECT (?:configuration|secret)_ref,/', $prepared['query'] ) ) {
			return $this->rows[ $prepared['args'][0] ] ?? null;
		}
		if ( ! is_array( $prepared ) || 0 !== strpos( $prepared['query'], 'SELECT source_uuid' ) ) {
			$this->last_error = 'unexpected row query';
			return null;
		}
		return $this->sources[ $prepared['args'][0] ] ?? null;
	}
}

final class Source_Registry_Fake_Configuration_Store {
	private $db;
	public $fail_next_insert = false;
	public $fail_next_read = false;

	public function __construct( Source_Registry_Fake_WPDB $db ) {
		$this->db = $db;
	}

	public function insert( array $candidate ): array {
		if ( $this->fail_next_insert ) {
			$this->fail_next_insert = false;
			return array( 'state' => 'rejected', 'reason' => 'database_unavailable' );
		}
		$ref = 'cfg_v1_' . str_pad( (string) ( count( $this->db->configurations ) + 1 ), 12, 'a', STR_PAD_LEFT );
		$payload = source_registry_canonical_json( $candidate['payload'] );
		$this->db->configurations[ $ref ] = array(
			'source_uuid' => $candidate['source_uuid'],
			'source_type' => $candidate['source_type'],
			'generation' => $candidate['configuration_generation'],
			'payload' => $payload,
		);
		return array(
			'state' => 'accepted',
			'reason' => 'accepted',
			'configuration_ref' => $ref,
			'source_uuid' => $candidate['source_uuid'],
			'source_type' => $candidate['source_type'],
			'configuration_schema_version' => 1,
			'configuration_generation' => $candidate['configuration_generation'],
			'payload_fingerprint' => hash( 'sha256', $payload ),
			'created_by' => $candidate['actor'],
			'created_at' => '2026-08-25 12:00:00',
		);
	}

	public function read( array $locator ): array {
		if ( $this->fail_next_read ) {
			$this->fail_next_read = false;
			return array( 'state' => 'rejected', 'reason' => 'database_unavailable' );
		}
		$row = $this->db->configurations[ $locator['configuration_ref'] ] ?? null;
		if ( ! is_array( $row ) || $row['source_uuid'] !== $locator['source_uuid'] || $row['source_type'] !== $locator['source_type'] || $row['generation'] !== $locator['configuration_generation'] ) {
			return array( 'state' => 'rejected', 'reason' => 'configuration_mismatch' );
		}
		return array( 'state' => 'accepted', 'reason' => 'accepted', 'payload' => $row['payload'] );
	}
}

final class Source_Registry_Fake_Secret_Store {
	private $db;
	public $fail_next = false;

	public function __construct( Source_Registry_Fake_WPDB $db ) {
		$this->db = $db;
	}

	public function create( string $uuid, string $kind, string $plaintext, int $actor ): array {
		if ( $this->consume_failure() ) {
			return array( 'status' => 'failed', 'operation' => 'create', 'reason_code' => 'unavailable' );
		}
		$ref = 'sec_v1_' . str_pad( (string) ( count( $this->db->secrets ) + 1 ), 12, 'b', STR_PAD_LEFT );
		$this->db->secrets[ $ref ] = array( 'source_uuid' => $uuid, 'kind' => $kind, 'plaintext' => $plaintext, 'revision' => 1, 'state' => 'active', 'actor' => $actor );
		return array( 'status' => 'ok', 'operation' => 'create', 'state' => 'active', 'secret_ref' => $ref, 'revision' => 1 );
	}

	public function resolve( string $ref, string $uuid, string $kind ): array {
		if ( $this->consume_failure() ) {
			return array( 'status' => 'failed', 'operation' => 'resolve', 'reason_code' => 'unavailable' );
		}
		$row = $this->db->secrets[ $ref ] ?? null;
		if ( ! is_array( $row ) || 'active' !== $row['state'] || $uuid !== $row['source_uuid'] || $kind !== $row['kind'] ) {
			return array( 'status' => 'failed', 'operation' => 'resolve', 'reason_code' => 'secret_context_mismatch' );
		}
		return array( 'status' => 'ok', 'operation' => 'resolve', 'state' => 'active', 'secret_ref' => $ref, 'revision' => $row['revision'], 'plaintext' => $row['plaintext'] );
	}

	public function inspect( string $ref, string $uuid, string $kind ): array {
		if ( $this->consume_failure() ) {
			return array( 'status' => 'failed', 'operation' => 'inspect', 'reason_code' => 'unavailable' );
		}
		$row = $this->db->secrets[ $ref ] ?? null;
		if ( ! is_array( $row ) || 'active' !== $row['state'] || $uuid !== $row['source_uuid'] || $kind !== $row['kind'] ) {
			return array( 'status' => 'failed', 'operation' => 'inspect', 'reason_code' => 'unavailable' );
		}
		return array( 'status' => 'ok', 'operation' => 'inspect', 'state' => 'active', 'secret_ref' => $ref, 'revision' => $row['revision'] );
	}

	public function rotate( string $ref, string $uuid, string $kind, string $plaintext, int $revision, int $actor ): array {
		if ( $this->consume_failure() ) {
			return array( 'status' => 'failed', 'operation' => 'rotate', 'reason_code' => 'unavailable' );
		}
		$row = $this->db->secrets[ $ref ] ?? null;
		if ( ! is_array( $row ) || $row['revision'] !== $revision || $row['source_uuid'] !== $uuid || $row['kind'] !== $kind || 'active' !== $row['state'] ) {
			return array( 'status' => 'failed', 'operation' => 'rotate', 'reason_code' => 'conflict' );
		}
		$row['plaintext'] = $plaintext;
		$row['revision']++;
		$row['actor'] = $actor;
		$this->db->secrets[ $ref ] = $row;
		return array( 'status' => 'ok', 'operation' => 'rotate', 'state' => 'active', 'secret_ref' => $ref, 'revision' => $row['revision'] );
	}

	public function revoke( string $ref, string $uuid, string $kind, int $revision, int $actor ): array {
		if ( $this->consume_failure() ) {
			return array( 'status' => 'failed', 'operation' => 'revoke', 'reason_code' => 'unavailable' );
		}
		$row = $this->db->secrets[ $ref ] ?? null;
		if ( ! is_array( $row ) || $row['revision'] !== $revision || $row['source_uuid'] !== $uuid || $row['kind'] !== $kind || 'active' !== $row['state'] ) {
			return array( 'status' => 'failed', 'operation' => 'revoke', 'reason_code' => 'conflict' );
		}
		$row['state'] = 'revoked';
		$row['revision']++;
		$row['actor'] = $actor;
		$this->db->secrets[ $ref ] = $row;
		return array( 'status' => 'ok', 'operation' => 'revoke', 'state' => 'revoked', 'secret_ref' => $ref, 'revision' => $row['revision'] );
	}

	private function consume_failure(): bool {
		if ( ! $this->fail_next ) {
			return false;
		}
		$this->fail_next = false;
		return true;
	}
}

function source_registry_canonicalize( $value ) {
	if ( ! is_array( $value ) ) {
		return $value;
	}
	$keys = array_keys( $value );
	if ( array() !== $keys && $keys !== range( 0, count( $keys ) - 1 ) ) {
		ksort( $value, SORT_STRING );
	}
	foreach ( $value as $key => $child ) {
		$value[ $key ] = source_registry_canonicalize( $child );
	}
	return $value;
}

function source_registry_canonical_json( array $value ): string {
	return (string) json_encode( source_registry_canonicalize( $value ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
}

function source_registry_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-boundary-storage.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-registry.php';

$db = new Source_Registry_Fake_WPDB();
$GLOBALS['wpdb'] = $db;
$configurations = new Source_Registry_Fake_Configuration_Store( $db );
$secrets = new Source_Registry_Fake_Secret_Store( $db );
$uuids = array(
	'11111111-1111-4111-8111-111111111111',
	'22222222-2222-4222-8222-222222222222',
	'33333333-3333-4333-8333-333333333333',
);
$uuid_factory = static function () use ( &$uuids ) {
	return array_shift( $uuids );
};
$clock_tick = 0;
$clock = static function () use ( &$clock_tick ): string {
	$clock_tick++;
	return sprintf( '2026-08-25 12:00:%02d', $clock_tick );
};
$ready = static function (): array {
	return array( 'status' => 'verified', 'schema_version' => 14, 'verified' => true );
};
$registry = new Free_Library_Source_Registry( $configurations, $secrets, $uuid_factory, $clock, $ready );

$invalid = $registry->create( array( 'schema_version' => 1 ) );
source_registry_assert( 'failed' === $invalid['state'] && 0 === $db->write_count && array() === $db->configurations, 'Malformed create commands must fail before a write.' );

$unready_registry = new Free_Library_Source_Registry( $configurations, $secrets, $uuid_factory, $clock, static function (): array {
	return array( 'status' => 'not_ready', 'schema_version' => 14, 'verified' => false );
} );
$unready = $unready_registry->create(
	array(
		'actor' => 7,
		'configuration' => array( 'root' => 'Library' ),
		'credential' => null,
		'enabled' => false,
		'label' => 'Unready source',
		'schema_version' => 1,
		'source_type' => 'webdav',
	)
);
source_registry_assert( 'schema_not_ready' === $unready['reason_code'] && array() === $db->sources, 'Schema-unready create must remain inert.' );

$created = $registry->create(
	array(
		'actor' => 7,
		'configuration' => array( 'root_alias' => 'research-library' ),
		'credential' => array( 'plaintext' => 'synthetic-password', 'secret_kind' => 'webdav_basic' ),
		'enabled' => false,
		'label' => 'Research library',
		'schema_version' => 1,
		'source_type' => 'webdav',
	)
);
$source_id = '11111111-1111-4111-8111-111111111111';
source_registry_assert( 'ok' === $created['state'] && 1 === $created['revision'] && $source_id === $created['source']['source_id'], 'Create must return the exact redacted source descriptor.' );
$serialized = json_encode( $created );
source_registry_assert( false === strpos( $serialized, 'synthetic-password' ) && false === strpos( $serialized, 'research-library' ) && false === strpos( $serialized, 'cfg_v1_' ) && false === strpos( $serialized, 'sec_v1_' ), 'Registry descriptors must redact configuration and credential material.' );
source_registry_assert( 1 === count( $db->sources ) && 1 === count( $db->configurations ) && 1 === count( $db->secrets ), 'Create must adopt exactly one source, configuration, and secret.' );
$credential = $registry->read_credential( $source_id, 'webdav_basic' );
source_registry_assert( array( 'state' => 'ok', 'plaintext' => 'synthetic-password' ) === $credential, 'The credential of a source must be readable in process.' );
source_registry_assert( 'credential_missing' === $registry->read_credential( $source_id, 'webdav_token' )['reason_code'], 'Another kind of credential must not be answered.' );
source_registry_assert( 'source_not_found' === $registry->read_credential( '99999999-9999-4999-8999-999999999999', 'webdav_basic' )['reason_code'], 'An unknown source has no credential.' );
source_registry_assert( array( 'state' => 'unavailable', 'reason_code' => 'not_ready' ) === $unready_registry->read_credential( $source_id, 'webdav_basic' ), 'Without a verified schema nothing is read.' );

// Only a row that is not there is "not found": a caller may clean up after such a source.
$reason_of = static fn( string $id ): array => array( $registry->read( array( 'actor' => 7, 'schema_version' => 1, 'source_id' => $id ) )['reason_code'], $registry->read_configuration( array( 'schema_version' => 1, 'source_id' => $id ) )['reason_code'] );
$whole     = $db->sources[ $source_id ];
source_registry_assert( array( 'source_not_found', 'source_not_found' ) === $reason_of( '99999999-9999-4999-8999-999999999999' ), 'A source that is not there is not found.' );
$db->sources[ $source_id ]['readiness_state'] = 'unheard of';
source_registry_assert( array( 'malformed_state', 'malformed_state' ) === $reason_of( $source_id ), 'A row that cannot be read is not taken for a missing one.' );
$db->sources[ $source_id ] = $whole;

$invalid_read = $registry->read( array( 'actor' => 0, 'schema_version' => 1, 'source_id' => $source_id ) );
source_registry_assert( 'invalid_command' === $invalid_read['reason_code'], 'Protected reads must require an explicit positive actor.' );
$read = $registry->read( array( 'actor' => 7, 'schema_version' => 1, 'source_id' => $source_id ) );
source_registry_assert( 'ok' === $read['state'] && $created === array_replace( $read, array( 'operation' => 'create' ) ), 'Read must reproduce the same descriptor without protected references.' );

$label_only = $registry->update(
	array(
		'actor' => 8,
		'configuration_change' => array( 'action' => 'preserve' ),
		'credential_change' => array( 'action' => 'preserve' ),
		'enabled' => false,
		'expected_revision' => 1,
		'label' => 'Research archive',
		'schema_version' => 1,
		'source_id' => $source_id,
	)
);
source_registry_assert( 'ok' === $label_only['state'] && 2 === $label_only['revision'] && 1 === $label_only['source']['configuration_generation'] && 1 === count( $db->configurations ), 'A label-only mutation must increment revision without generation.' );

$enabled = $registry->update(
	array(
		'actor' => 8,
		'configuration_change' => array( 'action' => 'preserve' ),
		'credential_change' => array( 'action' => 'preserve' ),
		'enabled' => true,
		'expected_revision' => 2,
		'label' => 'Research archive',
		'schema_version' => 1,
		'source_id' => $source_id,
	)
);
source_registry_assert( 3 === $enabled['revision'] && 2 === $enabled['source']['configuration_generation'] && 'unavailable' === $enabled['source']['readiness']['state'] && null === $enabled['source']['readiness']['checked_at'] && 2 === count( $db->configurations ), 'Enablement must clone configuration, bump generation once, invalidate readiness, and avoid fabricating a probe time.' );

$current_secret_ref = $db->sources[ $source_id ]['credential_ref'];
$reconfigured = $registry->update(
	array(
		'actor' => 9,
		'configuration_change' => array( 'action' => 'replace', 'value' => array( 'root_alias' => 'second-library' ) ),
		'credential_change' => array( 'action' => 'replace', 'current_secret_kind' => 'webdav_basic', 'plaintext' => 'rotated-synthetic-password', 'secret_kind' => 'webdav_basic' ),
		'enabled' => true,
		'expected_revision' => 3,
		'label' => 'Research archive',
		'schema_version' => 1,
		'source_id' => $source_id,
	)
);
source_registry_assert( 4 === $reconfigured['revision'] && 3 === $reconfigured['source']['configuration_generation'] && 3 === count( $db->configurations ), 'Combined configuration and credential mutation must increment generation exactly once.' );
source_registry_assert( 2 === $db->secrets[ $current_secret_ref ]['revision'] && 'rotated-synthetic-password' === $db->secrets[ $current_secret_ref ]['plaintext'], 'Same-kind credential replacement must rotate the existing secret.' );

$counts_before_conflict = array( count( $db->configurations ), count( $db->secrets ), $db->secrets[ $current_secret_ref ]['revision'] );
$conflict = $registry->update(
	array(
		'actor' => 9,
		'configuration_change' => array( 'action' => 'replace', 'value' => array( 'root_alias' => 'stale' ) ),
		'credential_change' => array( 'action' => 'preserve' ),
		'enabled' => true,
		'expected_revision' => 3,
		'label' => 'Stale',
		'schema_version' => 1,
		'source_id' => $source_id,
	)
);
source_registry_assert( 'conflict' === $conflict['state'] && $counts_before_conflict === array( count( $db->configurations ), count( $db->secrets ), $db->secrets[ $current_secret_ref ]['revision'] ), 'A stale source revision must make no dependent writes.' );

$db->update_noop = true;
$rolled_back = $registry->update(
	array(
		'actor' => 10,
		'configuration_change' => array( 'action' => 'replace', 'value' => array( 'root_alias' => 'rollback' ) ),
		'credential_change' => array( 'action' => 'replace', 'current_secret_kind' => 'webdav_basic', 'plaintext' => 'must-rollback', 'secret_kind' => 'webdav_basic' ),
		'enabled' => true,
		'expected_revision' => 4,
		'label' => 'CAS no-op',
		'schema_version' => 1,
		'source_id' => $source_id,
	)
);
source_registry_assert( 'conflict' === $rolled_back['state'] && 3 === count( $db->configurations ) && 2 === $db->secrets[ $current_secret_ref ]['revision'] && 'Research archive' === $db->sources[ $source_id ]['label'], 'A source CAS no-op must roll back configuration and secret mutations.' );

$db->fail_commit = 'rolled_back';
$failed_commit = $registry->update(
	array(
		'actor' => 10,
		'configuration_change' => array( 'action' => 'preserve' ),
		'credential_change' => array( 'action' => 'preserve' ),
		'enabled' => true,
		'expected_revision' => 4,
		'label' => 'Rolled back commit',
		'schema_version' => 1,
		'source_id' => $source_id,
	)
);
source_registry_assert( 'unavailable' === $failed_commit['state'] && 4 === $db->sources[ $source_id ]['revision'], 'A failed non-committed transaction must report unavailable and retain the preimage.' );

$db->fail_commit = 'committed';
$ambiguous_commit = $registry->update(
	array(
		'actor' => 10,
		'configuration_change' => array( 'action' => 'preserve' ),
		'credential_change' => array( 'action' => 'preserve' ),
		'enabled' => true,
		'expected_revision' => 4,
		'label' => 'Committed exact readback',
		'schema_version' => 1,
		'source_id' => $source_id,
	)
);
source_registry_assert( 'ok' === $ambiguous_commit['state'] && 5 === $ambiguous_commit['revision'], 'An ambiguous committed mutation may succeed only through exact postcondition readback.' );

$old_ref = $db->sources[ $source_id ]['credential_ref'];
$changed_kind = $registry->update(
	array(
		'actor' => 11,
		'configuration_change' => array( 'action' => 'preserve' ),
		'credential_change' => array( 'action' => 'replace', 'current_secret_kind' => 'webdav_basic', 'plaintext' => 'synthetic-token', 'secret_kind' => 'webdav_token' ),
		'enabled' => true,
		'expected_revision' => 5,
		'label' => 'Committed exact readback',
		'schema_version' => 1,
		'source_id' => $source_id,
	)
);
$new_ref = $db->sources[ $source_id ]['credential_ref'];
source_registry_assert( 6 === $changed_kind['revision'] && 4 === $changed_kind['source']['configuration_generation'] && $new_ref !== $old_ref && 'revoked' === $db->secrets[ $old_ref ]['state'] && 'active' === $db->secrets[ $new_ref ]['state'], 'Changing credential kind must create the new secret and revoke the old one atomically.' );

$cleared = $registry->update(
	array(
		'actor' => 11,
		'configuration_change' => array( 'action' => 'preserve' ),
		'credential_change' => array( 'action' => 'clear', 'current_secret_kind' => 'webdav_token' ),
		'enabled' => true,
		'expected_revision' => 6,
		'label' => 'Committed exact readback',
		'schema_version' => 1,
		'source_id' => $source_id,
	)
);
source_registry_assert( 7 === $cleared['revision'] && 5 === $cleared['source']['configuration_generation'] && null === $db->sources[ $source_id ]['credential_ref'] && 'revoked' === $db->secrets[ $new_ref ]['state'], 'Credential clearing must revoke the referenced secret and bump generation once.' );

$writes_before_guard = $db->write_count;
$starts_before_guard = $db->transaction_start_count;
$db->in_transaction = true;
$nested = $registry->update(
	array(
		'actor' => 12,
		'configuration_change' => array( 'action' => 'preserve' ),
		'credential_change' => array( 'action' => 'preserve' ),
		'enabled' => true,
		'expected_revision' => 7,
		'label' => 'Must remain unchanged',
		'schema_version' => 1,
		'source_id' => $source_id,
	)
);
source_registry_assert( 'database_unavailable' === $nested['reason_code'] && $db->in_transaction && $writes_before_guard === $db->write_count && $starts_before_guard === $db->transaction_start_count && 7 === $db->sources[ $source_id ]['revision'], 'A caller-owned transaction must be detected without commit, rollback, or registry writes.' );
$db->in_transaction = false;

$db->fail_guard_probe = true;
$uncertain_guard = $registry->update(
	array(
		'actor' => 12,
		'configuration_change' => array( 'action' => 'preserve' ),
		'credential_change' => array( 'action' => 'preserve' ),
		'enabled' => true,
		'expected_revision' => 7,
		'label' => 'Must remain unchanged',
		'schema_version' => 1,
		'source_id' => $source_id,
	)
);
source_registry_assert( 'database_unavailable' === $uncertain_guard['reason_code'] && ! $db->in_transaction && $writes_before_guard === $db->write_count && $starts_before_guard === $db->transaction_start_count && 7 === $db->sources[ $source_id ]['revision'], 'An uncertain transaction-state probe must fail closed before START or writes.' );

$configurations->fail_next_insert = true;
$dependency_failure = $registry->create(
	array(
		'actor' => 12,
		'configuration' => array( 'mount_alias' => 'books' ),
		'credential' => null,
		'enabled' => false,
		'label' => 'Local source',
		'schema_version' => 1,
		'source_type' => 'local_mount',
	)
);
source_registry_assert( 'dependency_unavailable' === $dependency_failure['reason_code'] && 1 === count( $db->sources ), 'A dependent-store failure must roll back the source transaction.' );

$db->fail_reads = true;
$unavailable_read = $registry->read( array( 'actor' => 12, 'schema_version' => 1, 'source_id' => $source_id ) );
$db->fail_reads = false;
source_registry_assert( 'database_unavailable' === $unavailable_read['reason_code'] && null === $unavailable_read['source'], 'Database read uncertainty must fail closed with a redacted result.' );

$private_failure_probe = json_encode( array( $conflict, $rolled_back, $failed_commit, $dependency_failure, $unavailable_read ) );
foreach ( array( 'rotated-synthetic-password', 'synthetic-token', 'cfg_v1_', 'sec_v1_', 'research-library', 'second-library' ) as $forbidden ) {
	source_registry_assert( false === strpos( $private_failure_probe, $forbidden ), 'Failure envelopes must not contain protected values.' );
}

source_registry_assert( ! method_exists( $registry, 'delete' ) && ! method_exists( $registry, 'list' ), 'P3-01c must not add hard deletion or generic listing.' );

/*
 * A rollback that cannot be confirmed blocks the instance: the operation
 * reports the unconfirmed reason and no later call may start a transaction or
 * issue a write.
 */
$fault_fixture = static function () use ( $clock, $ready ): array {
	$database       = new Source_Registry_Fake_WPDB();
	$GLOBALS['wpdb'] = $database;
	$configuration  = new Source_Registry_Fake_Configuration_Store( $database );
	$secret         = new Source_Registry_Fake_Secret_Store( $database );
	$uuids          = array( '44444444-4444-4444-8444-444444444444', '55555555-5555-4555-8555-555555555555' );
	$registry       = new Free_Library_Source_Registry(
		$configuration,
		$secret,
		static function () use ( &$uuids ) {
			return array_shift( $uuids );
		},
		$clock,
		$ready
	);
	$created = $registry->create(
		array(
			'actor'         => 20,
			'configuration' => array( 'mount_alias' => 'fault-library' ),
			'credential'    => null,
			'enabled'       => false,
			'label'         => 'Fault source',
			'schema_version' => 1,
			'source_type'   => 'local_mount',
		)
	);
	source_registry_assert( 'ok' === $created['state'], 'The rollback fault fixture creates its source.' );
	return array( $database, $registry, $created['source']['source_id'] );
};
$fault_update = static function ( string $label, int $revision, string $source_id ): array {
	return array(
		'actor'               => 21,
		'configuration_change' => array( 'action' => 'preserve' ),
		'credential_change'    => array( 'action' => 'preserve' ),
		'enabled'             => false,
		'expected_revision'   => $revision,
		'label'               => $label,
		'schema_version'      => 1,
		'source_id'           => $source_id,
	);
};

list( $commit_fault_db, $commit_fault_registry, $commit_fault_source ) = $fault_fixture();
$commit_fault_db->fail_commit   = 'failed';
$commit_fault_db->fail_rollback = 'false';
$commit_starts                 = $commit_fault_db->transaction_start_count;
$unconfirmed_commit           = $commit_fault_registry->update( $fault_update( 'Unconfirmed commit', 1, $commit_fault_source ) );
source_registry_assert( 'unavailable' === $unconfirmed_commit['state'] && 'rollback_unconfirmed' === $unconfirmed_commit['reason_code'], 'A failed commit with an unconfirmed rollback reports rollback_unconfirmed.' );
source_registry_assert( 1 === $commit_fault_db->rollback_count && $commit_starts + 1 === $commit_fault_db->transaction_start_count, 'The failed operation issues exactly one rollback after its start.' );
$commit_fault_db->in_transaction = false;
$commit_fault_writes            = $commit_fault_db->write_count;
$refused_after_commit           = $commit_fault_registry->update( $fault_update( 'Refused after commit', 1, $commit_fault_source ) );
source_registry_assert( 'unavailable' === $refused_after_commit['state'] && $commit_starts + 1 === $commit_fault_db->transaction_start_count && $commit_fault_writes === $commit_fault_db->write_count, 'After an unconfirmed rollback, a further write is refused without START or a write query.' );

list( $throw_fault_db, $throw_fault_registry, $throw_fault_source ) = $fault_fixture();
$throw_fault_db->update_noop     = true;
$throw_fault_db->fail_rollback   = 'throw';
$throw_starts                   = $throw_fault_db->transaction_start_count;
$thrown_rollback                = $throw_fault_registry->update( $fault_update( 'Thrown rollback', 1, $throw_fault_source ) );
source_registry_assert( 'unavailable' === $thrown_rollback['state'] && 'rollback_unconfirmed' === $thrown_rollback['reason_code'], 'A mid-operation write failure whose rollback throws reports rollback_unconfirmed.' );
$throw_fault_db->in_transaction = false;
$throw_fault_writes            = $throw_fault_db->write_count;
$refused_after_throw          = $throw_fault_registry->update( $fault_update( 'Refused after throw', 1, $throw_fault_source ) );
source_registry_assert( 'unavailable' === $refused_after_throw['state'] && $throw_starts + 1 === $throw_fault_db->transaction_start_count && $throw_fault_writes === $throw_fault_db->write_count, 'After a throwing rollback, a further write is refused without START or a write query.' );

// Through the real composition, so that no type is left without its handler or its kind of credential.
foreach ( array( 'source-composition', 'source-secret-store', 'source-configuration-handler-registry' ) as $name ) {
	require_once dirname( __DIR__ ) . "/free-library/includes/core/class-free-library-{$name}.php";
}
define( 'CARLINA_LIBRARY_SECRETS_KEY', base64_encode( str_repeat( 'k', 32 ) ) );
if ( ! class_exists( 'Free_Library_Source_Boundary_Migration', false ) ) {
	/** The tables are there; only the statements run here. */
	final class Free_Library_Source_Boundary_Migration {
		const SCHEMA_VERSION = 14;
		public static function verify(): array {
			return array(
				'status'         => 'verified',
				'schema_version' => self::SCHEMA_VERSION,
				'verified'       => true,
			);
		}
	}
}
$kept = array(
	'local_mount' => array( array( 'mount_alias' => 'books' ), null ),
	'webdav'      => array(
		array(
			'root'    => 'https://dav.example/files/',
			'login'   => 'reader',
			'service' => 'webdav',
		),
		array(
			'secret_kind' => 'webdav_password',
			'plaintext'   => 'made-up',
		),
	),
	's3'          => array(
		array(
			'endpoint'   => 'https://s3.example',
			'region'     => 'us-east-1',
			'bucket'     => 'books',
			'addressing' => 'path',
		),
		array(
			'secret_kind' => 's3_key',
			'plaintext'   => 'made-up:made-up',
		),
	),
	'gdrive'         => array(
		array(
			'account' => 'reader@example.org',
			'root'    => 'root-of-the-drive',
			'folder'  => 'Books',
		),
		null,
	),
	'catalogue_file' => array(
		array(
			'file'       => str_repeat( 'a', 32 ),
			'name'       => 'books.csv',
			'size_bytes' => 10,
			'sha256'     => str_repeat( 'b', 64 ),
			'format'     => 'csv',
			'encoding'   => 'utf-8',
			'layout'     => array(
				'delimiter'   => ',',
				'has_heading' => true,
				'fields'      => array( 'title' ),
			),
			'records'    => 1,
			'left_out'   => 0,
		),
		null,
	),
);
source_registry_assert( array_keys( $kept ) === Free_Library_Source_Configuration_Handler_Registry::source_types(), 'Every source type is created here.' );
$GLOBALS['wpdb'] = new Source_Registry_Fake_WPDB();
$composed        = Free_Library_Source_Composition::source_registry( $ready );
foreach ( $kept as $type => list( $configuration, $credential ) ) {
	$made = $composed->create(
		array(
			'schema_version' => 1,
			'actor'          => 7,
			'source_type'    => $type,
			'label'          => $type,
			'enabled'        => true,
			'configuration'  => $configuration,
			'credential'     => $credential,
		)
	);
	source_registry_assert( 'ok' === $made['state'], "A {$type} source is created by the composed registry: " . $made['reason_code'] );
}

echo "Source registry tests passed.\n";
