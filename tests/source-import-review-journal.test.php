<?php
/**
 * Acceptance coverage for the protected reviewed-import journal.
 *
 * The fake database is intentionally explicit. It records prepared SQL and
 * arguments, models transaction snapshots, and can make each transactional
 * boundary fail independently. The journal is exercised through its public
 * create/inspect commands plus the trusted caller-transaction authority seam.
 */
define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
define( 'ARRAY_A', 'ARRAY_A' );

function source_import_journal_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function source_import_journal_same( $expected, $actual, string $message ): void {
	source_import_journal_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

/** @return array<string,mixed> */
function source_import_journal_ready_report(): array {
	return array(
		'verified' => true,
		'phase' => 'verify',
		'schema_version' => 13,
		'target_schema_version' => 13,
		'status' => 'verified',
		'phase_state' => 'verified',
		'schema_state' => 'ready',
		'marker_state' => 'valid',
		'marker_status' => 'ready',
		'marker_schema_version' => 13,
		'writes' => array( 'tables' => array(), 'options' => array() ),
		'errors' => array(),
	);
}

/** Minimal database guard used to prove malformed requests do not reach DB. */
final class Source_Import_Journal_Guard_WPDB {
	public $last_error = '';
	public $calls = 0;

	public function suppress_errors( $value = true ) { ++$this->calls; return false; }
	public function prepare( $query, ...$args ) { ++$this->calls; return $query; }
	public function query( $query ) { ++$this->calls; return false; }
	public function get_row( $query, $format = 'ARRAY_A' ) { ++$this->calls; return false; }
	public function get_results( $query, $format = 'ARRAY_A' ) { ++$this->calls; return false; }
	public function get_var( $query ) { ++$this->calls; return false; }
}

/**
 * A deterministic WPDB double with independent transaction fault controls.
 * Its public rows model only tables read or written by the journal.
 */
final class Source_Import_Journal_Fake_WPDB {
	public $last_error = '';
	public $sources = array();
	public $sessions = array();
	public $entries = array();
	public $objects = array();
	public $analyses = array();
	public $candidates = array();
	public $reviews = array();
	public $review_entries = array();
	public $write_count = 0;
	public $attempted_write_count = 0;
	public $in_transaction = false;
	public $lock_acquired_count = 0;
	public $lock_released_count = 0;
	public $begin_count = 0;
	public $commit_count = 0;
	public $rollback_count = 0;
	public $prepared_queries = array();
	public $executed_queries = array();
	public $fail_get_lock = false;
	public $fail_start_transaction = false;
	public $fail_commit = false;
	public $commit_durable = false;
	public $rollback_mode = null;
	public $fail_header = false;
	public $fail_entry_on = null;
	public $fail_savepoint = false;
	public $fail_reads = array();
	private $prepared = array();
	private $token = 0;
	private $snapshot = null;
	private $next_review = 1;
	private $next_entry = 1;
	private $entry_write_attempt = 0;

	public function suppress_errors( $value = true ) { return false; }

	public $emulate_wpdb_prepare = false;

	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		if ( $this->emulate_wpdb_prepare ) {
			$args = array_map( static fn( $value ) => null === $value || ! is_scalar( $value ) ? '' : $value, $args );
		}
		$key = '__journal_' . ++$this->token;
		$this->prepared[ $key ] = array( 'sql' => $query, 'args' => $args );
		$this->prepared_queries[] = array( 'sql' => $query, 'args' => $args );
		return $key;
	}

	public function query( $query ) {
		$this->executed_queries[] = array( 'sql' => $query );
		if ( 0 === strpos( $query, 'SAVEPOINT free_library_command_guard_' ) ) {
			if ( $this->fail_savepoint ) {
				$this->last_error = 'savepoint failure';
				return false;
			}
			return 0;
		}
		if ( 0 === strpos( $query, 'RELEASE SAVEPOINT free_library_command_guard_' ) ) {
			if ( ! $this->in_transaction ) {
				$this->last_error = 'SAVEPOINT does not exist';
				return false;
			}
			return 0;
		}
		if ( 'START TRANSACTION' === $query ) {
			++$this->begin_count;
			if ( $this->fail_start_transaction ) {
				$this->last_error = 'transaction start failure';
				return false;
			}
			$this->snapshot = array( $this->reviews, $this->review_entries, $this->next_review, $this->next_entry, $this->entry_write_attempt );
			$this->in_transaction = true;
			return 0;
		}
		if ( 'ROLLBACK AND NO CHAIN NO RELEASE' === $query ) {
			++$this->rollback_count;
			if ( 'throw' === $this->rollback_mode ) {
				$this->rollback_mode = null;
				throw new RuntimeException( 'rollback transport failure' );
			}
			if ( 'error' === $this->rollback_mode ) {
				$this->rollback_mode = null;
				$this->last_error = 'rollback failed';
				return false;
			}
			if ( 'false' === $this->rollback_mode ) {
				$this->rollback_mode = null;
				return false;
			}
			if ( is_array( $this->snapshot ) ) {
				list( $this->reviews, $this->review_entries, $this->next_review, $this->next_entry, $this->entry_write_attempt ) = $this->snapshot;
			}
			$this->snapshot = null;
			$this->in_transaction = false;
			return 0;
		}
		if ( 'COMMIT AND NO CHAIN NO RELEASE' === $query ) {
			++$this->commit_count;
			if ( $this->fail_commit ) {
				if ( $this->commit_durable ) {
					$this->snapshot = null;
					$this->in_transaction = false;
				}
				$this->last_error = 'ambiguous commit';
				return false;
			}
			$this->snapshot = null;
			$this->in_transaction = false;
			return 0;
		}

		$prepared = $this->prepared[ $query ] ?? null;
		if ( ! is_array( $prepared ) ) {
			$this->last_error = 'unprepared query';
			return false;
		}
		$sql = $prepared['sql'];
		$args = $prepared['args'];
		if ( false !== strpos( $sql, 'source_import_reviews' ) ) {
			++$this->attempted_write_count;
			if ( $this->fail_header ) {
				$this->fail_header = false;
				return 0;
			}
			$id = $this->next_review++;
			$this->reviews[ $id ] = array( 'id' => $id, 'review_uuid' => $args[0], 'intent_fingerprint' => $args[1], 'snapshot_fingerprint' => $args[2], 'scan_id' => (int) $args[3], 'scan_ref' => $args[4], 'scan_fingerprint' => $args[5], 'source_id' => (int) $args[6], 'source_configuration_generation' => (int) $args[7], 'analysis_contract_version' => (int) $args[8], 'analysis_policy_fingerprint' => $args[9], 'lifecycle_state' => $args[10], 'revision' => (int) $args[11], 'entry_count' => (int) $args[12], 'created_by' => (int) $args[13], 'updated_by' => (int) $args[14], 'created_at' => $args[15], 'updated_at' => $args[16] );
			++$this->write_count;
			return 1;
		}
		if ( false !== strpos( $sql, 'source_import_entries' ) ) {
			++$this->attempted_write_count;
			++$this->entry_write_attempt;
			if ( null !== $this->fail_entry_on && $this->entry_write_attempt === $this->fail_entry_on ) {
				return 0;
			}
			$id = $this->next_entry++;
			$strategy = '' === $args[11] && false !== strpos( $sql, "NULLIF(%s, '')" ) ? null : $args[11];
			$this->review_entries[ $id ] = array( 'id' => $id, 'review_id' => (int) $args[0], 'ordinal' => (int) $args[1], 'scan_entry_id' => (int) $args[2], 'entry_fingerprint' => $args[3], 'source_object_id' => (int) $args[4], 'source_object_observation_revision' => (int) $args[5], 'entry_evidence_fingerprint' => $args[6], 'analysis_id' => (int) $args[7], 'analysis_uuid' => $args[8], 'analysis_evidence_fingerprint' => $args[9], 'disposition' => $args[10], 'import_strategy' => $strategy, 'entry_snapshot_fingerprint' => $args[12], 'created_at' => $args[13] );
			++$this->write_count;
			return 1;
		}
		$this->last_error = 'unexpected write';
		return false;
	}

	public function get_var( $query ) {
		$prepared = $this->prepared[ $query ] ?? null;
		if ( ! is_array( $prepared ) ) {
			$this->last_error = 'unprepared variable query';
			return null;
		}
		if ( false !== strpos( $prepared['sql'], 'GET_LOCK' ) ) {
			if ( $this->fail_get_lock ) {
				return 0;
			}
			++$this->lock_acquired_count;
			return 1;
		}
		if ( false !== strpos( $prepared['sql'], 'RELEASE_LOCK' ) ) {
			++$this->lock_released_count;
			return 1;
		}
		$this->last_error = 'unexpected variable query';
		return null;
	}

	public function get_row( $query, $format = 'ARRAY_A' ) {
		if ( 'SHOW ERRORS LIMIT 1' === $query ) {
			$this->last_error = '';
			return array( 'Code' => 1305 );
		}
		$prepared = $this->prepared[ $query ] ?? null;
		if ( ! is_array( $prepared ) ) {
			$this->last_error = 'unprepared row query';
			return false;
		}
		$sql = $prepared['sql'];
		$args = $prepared['args'];
		foreach ( $this->fail_reads as $needle ) {
			if ( false !== strpos( $sql, $needle ) ) {
				$this->last_error = 'read failure';
				return false;
			}
		}
		if ( false !== strpos( $sql, 'source_scan_sessions' ) ) {
			if ( false !== strpos( $sql, 'WHERE id = %d' ) ) {
				foreach ( $this->sessions as $row ) {
					if ( $row['id'] === (int) $args[0] ) {
						return $row;
					}
				}
				return null;
			}
			foreach ( $this->sessions as $row ) {
				if ( $row['scan_fingerprint'] === $args[0] && $row['scan_ref'] === $args[1] ) {
					return $row;
				}
			}
			return null;
		}
		if ( false !== strpos( $sql, 'catalogue_sources' ) ) {
			foreach ( $this->sources as $row ) {
				if ( $row['id'] !== (int) $args[0] ) {
					continue;
				}
				if ( false !== strpos( $sql, 'configuration_generation = %d' ) && ( $row['configuration_generation'] !== (int) $args[1] || 1 !== (int) $row['enabled'] ) ) {
					continue;
				}
				if ( false !== strpos( $sql, 'source_type' ) ) {
					return array(
						'id' => $row['id'],
						'source_uuid' => $row['source_uuid'],
						'source_type' => $row['source_type'],
						'enabled' => $row['enabled'],
						'configuration_generation' => $row['configuration_generation'],
						'readiness_state' => $row['readiness_state'],
					);
				}
				return array(
					'id' => $row['id'],
					'source_uuid' => $row['source_uuid'],
					'configuration_generation' => $row['configuration_generation'],
					'enabled' => $row['enabled'],
				);
			}
			return null;
		}
		if ( false !== strpos( $sql, 'source_scan_entries' ) ) {
			if ( false !== strpos( $sql, 'WHERE id = %d' ) ) {
				foreach ( $this->entries as $row ) {
					if ( $row['id'] === (int) $args[0] ) {
						return $row;
					}
				}
				return null;
			}
			foreach ( $this->entries as $row ) {
				if ( $row['scan_id'] === (int) $args[0] && $row['entry_fingerprint'] === $args[1] ) {
					return $row;
				}
			}
			return null;
		}
		if ( false !== strpos( $sql, 'source_objects' ) ) {
			return $this->objects[ (int) $args[0] ] ?? null;
		}
		if ( false !== strpos( $sql, 'source_scan_analyses' ) ) {
			foreach ( $this->analyses as $row ) {
				if ( (int) $row['id'] === (int) $args[0] ) {
					return $row;
				}
			}
			return null;
		}
		if ( false !== strpos( $sql, 'source_import_reviews' ) ) {
			foreach ( $this->reviews as $row ) {
				if ( false !== strpos( $sql, 'review_uuid = %s' ) && $row['review_uuid'] === $args[0] ) {
					return $row;
				}
				if ( false !== strpos( $sql, 'snapshot_fingerprint = %s' ) && $row['snapshot_fingerprint'] === $args[0] ) {
					return $row;
				}
			}
			return null;
		}
		$this->last_error = 'unexpected row query';
		return false;
	}

	public function get_results( $query, $format = 'ARRAY_A' ) {
		$prepared = $this->prepared[ $query ] ?? null;
		if ( ! is_array( $prepared ) ) {
			$this->last_error = 'unprepared result query';
			return false;
		}
		$sql = $prepared['sql'];
		$args = $prepared['args'];
		foreach ( $this->fail_reads as $needle ) {
			if ( false !== strpos( $sql, $needle ) ) {
				$this->last_error = 'read failure';
				return false;
			}
		}
		if ( false !== strpos( $sql, 'source_scan_analyses' ) ) {
			$selected_ids = array_map( 'intval', array_slice( $args, 3 ) );
			$rows = array_values( array_filter( $this->analyses, static function ( $row ) use ( $args, $selected_ids ) {
				return $row['scan_id'] === (int) $args[0] && $row['analysis_contract_version'] === (int) $args[1] && $row['analysis_policy_fingerprint'] === $args[2] && in_array( $row['scan_entry_id'], $selected_ids, true );
			} ) );
			usort( $rows, static function ( $left, $right ) { return $left['id'] <=> $right['id']; } );
			return $rows;
		}
		if ( false !== strpos( $sql, 'source_scan_duplicates' ) ) {
			$scan_id = (int) $args[0];
			$selected_ids = array_map( 'intval', array_slice( $args, 1 ) );
			$rows = array_values( array_filter( $this->candidates, static function ( $row ) use ( $scan_id, $selected_ids ) {
				return $row['scan_id'] === $scan_id && ( in_array( $row['left_analysis_id'], $selected_ids, true ) || in_array( $row['right_analysis_id'], $selected_ids, true ) );
			} ) );
			usort( $rows, static function ( $left, $right ) { return $left['id'] <=> $right['id']; } );
			return array_slice( $rows, 0, 1 );
		}
		if ( false !== strpos( $sql, 'source_import_entries' ) ) {
			$rows = array_values( array_filter( $this->review_entries, static function ( $row ) use ( $args ) { return $row['review_id'] === (int) $args[0]; } ) );
			usort( $rows, static function ( $left, $right ) { return $left['ordinal'] <=> $right['ordinal']; } );
			return $rows;
		}
		$this->last_error = 'unexpected result query';
		return false;
	}
}

require_once __DIR__ . '/../free-library/includes/core/class-free-library-source-import-review-journal.php';
source_import_journal_assert( class_exists( 'Free_Library_Source_Import_Review_Journal' ), 'journal class loads with only ABSPATH' );
$reflection = new ReflectionClass( 'Free_Library_Source_Import_Review_Journal' );
source_import_journal_assert( $reflection->isFinal(), 'journal class is final' );
source_import_journal_assert( $reflection->hasMethod( 'create' ) && $reflection->hasMethod( 'inspect' ) && $reflection->hasMethod( 'load_direct_probe_authority' ), 'journal exposes create, inspect, and the trusted direct probe seam' );

/** @param array<string,mixed> $overrides @return array<string,mixed> */
function source_import_journal_analysis( array $overrides = array() ): array {
	return array_merge( array( 'analysis_state' => 'complete', 'reason_code' => 'accepted', 'detected_media_type' => 'application/pdf', 'classifier_kind' => 'signature', 'classifier_version' => 1, 'sniffed_bytes' => 10, 'hashed_bytes' => 42, 'metadata_status' => 'not_attempted', 'content_fingerprint_kind' => 'hmac_sha256_installation_v1', 'content_fingerprint_key_version' => 1, 'content_fingerprint' => str_repeat( 'c', 64 ) ), $overrides );
}

/** @param array<string,mixed> $analysis @return array<string,mixed> */
function source_import_journal_add_entry( Source_Import_Journal_Fake_WPDB $db, int $object_id, int $entry_id, int $analysis_id, string $object_uuid, string $analysis_uuid, string $source_uuid, string $scan_ref, string $policy, string $time, array $analysis ): array {
	$locator = 'library/' . $object_id . '.pdf';
	$display = $object_id . '.pdf';
	$media_type = (string) $analysis['detected_media_type'];
	$identity = Free_Library_Source_Canonical_JSON::encode( array( 'identity_kind' => 'source_locator', 'locator_ref' => $locator, 'schema_version' => 1, 'source_id' => $source_uuid ) );
	$object_evidence = Free_Library_Source_Canonical_JSON::encode( array( 'source_uuid' => $source_uuid, 'source_configuration_generation' => 1, 'identity_kind' => 'source_locator', 'identity_fingerprint' => $identity['fingerprint'], 'source_locator' => $locator, 'locator_fingerprint' => hash( 'sha256', $locator ), 'availability' => 'available', 'display_name' => $display, 'media_type' => $media_type, 'size_bytes' => 42, 'modified_at' => null, 'etag_fingerprint' => hash( 'sha256', 'etag-' . $object_id ), 'checksum_algorithm' => null, 'checksum_fingerprint' => null ) );
	$entry_fingerprint = hash( 'sha256', "free-library/source-scan-entry/v1\0{$object_uuid}" );
	$db->objects[ $object_id ] = array( 'id' => $object_id, 'object_uuid' => $object_uuid, 'source_id' => 1, 'source_configuration_generation' => 1, 'identity_kind' => 'source_locator', 'identity_fingerprint' => $identity['fingerprint'], 'locator_ref' => $locator, 'locator_fingerprint' => hash( 'sha256', $locator ), 'observation_revision' => 1, 'observation_state' => 'available', 'display_name' => $display, 'media_type' => $media_type, 'size_bytes' => 42, 'modified_at' => null, 'etag_fingerprint' => hash( 'sha256', 'etag-' . $object_id ), 'checksum_algorithm' => null, 'checksum_fingerprint' => null, 'first_observed_at' => $time, 'last_observed_at' => $time, 'created_at' => $time, 'updated_at' => $time );
	$db->entries[] = array( 'id' => $entry_id, 'scan_id' => 7, 'entry_fingerprint' => $entry_fingerprint, 'source_object_id' => $object_id, 'source_object_observation_revision' => 1, 'entry_state' => 'observed', 'evidence_fingerprint' => $object_evidence['fingerprint'], 'reason_code' => null, 'created_at' => $time );
	$analysis_evidence = Free_Library_Source_Analysis_Evidence_Contract::evidence_fingerprint( array( 'domain' => Free_Library_Source_Analysis_Evidence_Contract::EVIDENCE_DOMAIN, 'scan_ref' => $scan_ref, 'source_uuid' => $source_uuid, 'source_configuration_generation' => 1, 'entry_fingerprint' => $entry_fingerprint, 'entry_evidence_fingerprint' => $object_evidence['fingerprint'], 'source_object_uuid' => $object_uuid, 'source_object_observation_revision' => 1, 'analysis_contract_version' => 1, 'analysis_policy_fingerprint' => $policy, 'analysis' => $analysis ) );
	$db->analyses[] = array( 'id' => $analysis_id, 'analysis_uuid' => $analysis_uuid, 'scan_id' => 7, 'scan_entry_id' => $entry_id, 'source_object_id' => $object_id, 'source_object_observation_revision' => 1, 'source_configuration_generation' => 1, 'entry_fingerprint' => $entry_fingerprint, 'entry_evidence_fingerprint' => $object_evidence['fingerprint'], 'analysis_contract_version' => 1, 'analysis_policy_fingerprint' => $policy, 'analysis_state' => $analysis['analysis_state'], 'reason_code' => $analysis['reason_code'], 'detected_media_type' => $analysis['detected_media_type'], 'classifier_kind' => $analysis['classifier_kind'], 'classifier_version' => $analysis['classifier_version'], 'sniffed_bytes' => $analysis['sniffed_bytes'], 'hashed_bytes' => $analysis['hashed_bytes'], 'metadata_status' => $analysis['metadata_status'], 'content_fingerprint_kind' => $analysis['content_fingerprint_kind'], 'content_fingerprint_key_version' => $analysis['content_fingerprint_key_version'], 'content_fingerprint' => $analysis['content_fingerprint'], 'evidence_fingerprint' => $analysis_evidence, 'created_by' => 9, 'created_at' => $time );
	return array( 'entry_fingerprint' => $entry_fingerprint, 'object_evidence_fingerprint' => $object_evidence['fingerprint'], 'analysis_evidence_fingerprint' => $analysis_evidence );
}

/** @param array<int,array<string,mixed>> $specs @return array<string,mixed> */
function source_import_journal_fixture( array $specs = array() ): array {
	$db = new Source_Import_Journal_Fake_WPDB();
	$time = '2026-08-26 12:00:00';
	$source_uuid = '11111111-1111-4111-8111-111111111111';
	$scan_ref = 'scan_v1_import_review_fixture';
	$policy = str_repeat( 'a', 64 );
	$db->sources[] = array( 'id' => 1, 'source_uuid' => $source_uuid, 'source_type' => 'local_mount', 'configuration_generation' => 1, 'enabled' => 1, 'readiness_state' => 'ready' );
	$cursor = Free_Library_Source_Canonical_JSON::encode( array( 'schema_version' => 1, 'ordering' => 'bytewise-v1', 'frames' => array() ) );
	$db->sessions[] = array( 'id' => 7, 'scan_ref' => $scan_ref, 'scan_fingerprint' => hash( 'sha256', $scan_ref ), 'source_id' => 1, 'source_configuration_generation' => 1, 'traversal_contract_version' => 1, 'traversal_policy_fingerprint' => hash( 'sha256', 'traversal' ), 'lifecycle_state' => 'completed', 'revision' => 3, 'cursor_state' => $cursor['payload'], 'cursor_fingerprint' => $cursor['fingerprint'], 'examined_count' => count( $specs ), 'observed_count' => count( $specs ), 'finding_count' => 0, 'created_by' => 9, 'updated_by' => 9, 'created_at' => $time, 'updated_at' => $time, 'completed_at' => $time );
	$fps = array();
	foreach ( $specs as $index => $spec ) {
		$object_uuid = $spec['object_uuid'] ?? sprintf( '22222222-2222-4222-8222-%012d', $index + 1 );
		$analysis_uuid = $spec['analysis_uuid'] ?? sprintf( '33333333-3333-4333-8333-%012d', $index + 1 );
		$entry = source_import_journal_add_entry( $db, 11 + $index, 21 + $index, 31 + $index, $object_uuid, $analysis_uuid, $source_uuid, $scan_ref, $policy, $time, source_import_journal_analysis( $spec['analysis'] ?? array() ) );
		$entry['disposition'] = $spec['disposition'] ?? 'eligible_for_import';
		$entry['import_strategy'] = 'defer' === $entry['disposition'] ? null : ( $spec['import_strategy'] ?? 'bind_source_object' );
		$fps[] = $entry;
	}
	return array( 'db' => $db, 'time' => $time, 'source_uuid' => $source_uuid, 'scan_ref' => $scan_ref, 'policy' => $policy, 'entries' => $fps );
}

/** @param array<int,array<string,mixed>> $entries @return array<string,mixed> */
function source_import_journal_intent( string $scan_ref, array $entries, string $policy, int $actor = 9 ): array {
	usort( $entries, static function ( $left, $right ) { return strcmp( $left['entry_fingerprint'], $right['entry_fingerprint'] ); } );
	$items = array();
	foreach ( $entries as $entry ) {
		$items[] = array( 'entry_fingerprint' => $entry['entry_fingerprint'], 'disposition' => $entry['disposition'], 'import_strategy' => $entry['import_strategy'] );
	}
	return array( 'schema_version' => 1, 'scan_ref' => $scan_ref, 'analysis_contract_version' => 1, 'analysis_policy_fingerprint' => $policy, 'entries' => $items, 'actor' => $actor );
}

/** @param array<string,mixed> $created @param array<string,mixed> $entry */
function source_import_journal_direct_request( array $created, array $entry, string $strategy = 'bind_source_object' ): array {
	return array(
		'schema_version' => 1,
		'review_ref' => $created['review']['review_ref'],
		'review_revision' => 1,
		'entry_fingerprint' => $entry['entry_fingerprint'],
		'import_strategy' => $strategy,
	);
}

/** @return Free_Library_Source_Import_Review_Journal */
function source_import_journal_new( object $db, bool &$schema_ready, array $uuid_values ): Free_Library_Source_Import_Review_Journal {
	$schema = static function () use ( &$schema_ready ): array {
		return $schema_ready ? source_import_journal_ready_report() : array( 'verified' => false );
	};
	return new Free_Library_Source_Import_Review_Journal( $db, 'wp_', $schema, static function () use ( &$uuid_values ) { return array_shift( $uuid_values ); }, static function (): string { return '2026-08-26 12:00:00'; } );
}

/** @param mixed $value @param array<int,string> &$keys */
function source_import_journal_collect_keys( $value, array &$keys ): void {
	if ( ! is_array( $value ) ) {
		return;
	}
	foreach ( $value as $key => $child ) {
		$keys[] = (string) $key;
		source_import_journal_collect_keys( $child, $keys );
	}
}

function source_import_journal_assert_redacted( array $result, string $message ): void {
	$keys = array();
	source_import_journal_collect_keys( $result, $keys );
	$forbidden = array( 'id', 'review_uuid', 'source_uuid', 'object_uuid', 'analysis_uuid', 'source_configuration_generation', 'source_object_observation_revision', 'source_object_id', 'analysis_id', 'scan_id', 'snapshot_fingerprint', 'entry_snapshot_fingerprint', 'evidence_fingerprint', 'entry_evidence_fingerprint', 'analysis_evidence_fingerprint', 'content_fingerprint', 'content_digest', 'candidate_counterpart', 'path', 'locator', 'locator_ref', 'display_name', 'media_type', 'cursor_state', 'cursor_fingerprint', 'spool_ref', 'manifest_fingerprint' );
	foreach ( $forbidden as $field ) {
		source_import_journal_assert( ! in_array( $field, $keys, true ), $message . ': result exposes ' . $field );
	}
}

function source_import_journal_assert_clean( Source_Import_Journal_Fake_WPDB $db, string $message ): void {
	source_import_journal_same( false, $db->in_transaction, $message . ' leaves no transaction' );
}

/* Transport-free declaration and malformed-input guards. */
$source = file_get_contents( __DIR__ . '/../free-library/includes/core/class-free-library-source-import-review-journal.php' );
source_import_journal_assert( false !== $source, 'journal source must be readable' );
foreach ( array( 'add_action(', 'add_filter(', 'register_rest_route(', 'wp_remote_', 'wp_schedule_', 'fopen(', 'file_get_contents(', 'file_put_contents(', 'scandir(', 'proc_open(', 'shell_exec(', 'wp_insert_post', 'wp_update_post', 'wp_delete_post' ) as $forbidden ) {
	source_import_journal_assert( false === stripos( $source, $forbidden ), "journal must not contain {$forbidden}" );
}
foreach ( array( 'catalogue_asset_bindings', 'managed_blobs', 'durable_jobs', 'item_versions' ) as $forbidden_table ) {
	source_import_journal_assert( false === strpos( $source, $forbidden_table ), "journal must not address {$forbidden_table}" );
}

$guard_db = new Source_Import_Journal_Guard_WPDB();
$guard_schema_ready = true;
$guard_uuids = array();
$guard_journal = source_import_journal_new( $guard_db, $guard_schema_ready, $guard_uuids );
$invalid = $guard_journal->create( array() );
source_import_journal_same( 'invalid_request', $invalid['reason_code'], 'malformed create fails before authority' );
source_import_journal_same( 0, $guard_db->calls, 'malformed create does not touch database' );
$invalid_inspect = $guard_journal->inspect( array() );
source_import_journal_same( 'invalid_request', $invalid_inspect['reason_code'], 'malformed inspection fails before authority' );
source_import_journal_same( 0, $guard_db->calls, 'malformed inspection does not touch database' );

/* Shared happy-path fixture. */
$fixture = source_import_journal_fixture( array( array() ) );
$db = $fixture['db'];
$schema_ready = true;
$uuid_values = array( '44444444-4444-4444-8444-444444444444', '55555555-5555-4555-8555-555555555555' );
$journal = source_import_journal_new( $db, $schema_ready, $uuid_values );
$intent = source_import_journal_intent( $fixture['scan_ref'], $fixture['entries'], $fixture['policy'] );
$created = $journal->create( $intent );
source_import_journal_same( 'ok', $created['state'], 'eligible complete PDF persists' );
source_import_journal_same( 'current', $created['review_status'], 'complete PDF is current' );
source_import_journal_same( 1, $created['review']['entry_count'], 'complete PDF entry count' );
source_import_journal_same( 2, $db->write_count, 'one header and one entry are persisted' );
source_import_journal_assert_redacted( $created, 'complete success' );
source_import_journal_assert_clean( $db, 'create success' );
$review_entry_lock_query = '';
foreach ( $db->prepared_queries as $prepared ) {
	if ( false !== strpos( $prepared['sql'], 'source_import_entries' ) && false !== strpos( $prepared['sql'], 'FOR UPDATE' ) ) {
		$review_entry_lock_query = $prepared['sql'];
	}
}
source_import_journal_assert( false !== strpos( $review_entry_lock_query, 'LIMIT 101 FOR UPDATE' ), 'review entry lock query bounds reads before locking' );
$replay = $journal->create( $intent );
source_import_journal_same( $created['review']['review_ref'], $replay['review']['review_ref'], 'exact replay returns original review' );
source_import_journal_same( 2, $db->write_count, 'exact replay is zero-write' );
source_import_journal_assert_clean( $db, 'exact replay' );
$inspection = $journal->inspect( array( 'schema_version' => 1, 'review_ref' => $created['review']['review_ref'] ) );
source_import_journal_same( 'current', $inspection['review_status'], 'current inspection reproves authority' );
source_import_journal_assert_redacted( $inspection, 'inspection success' );
source_import_journal_assert_clean( $db, 'inspection' );

/* The direct probe reuses the complete old authority proof, then adds only
 * the current local-mount observation needed by trusted in-process execution.
 * It owns neither the caller transaction nor any persistent write. */
$db->in_transaction = true;
$direct_before_begin = $db->begin_count;
$direct_before_commit = $db->commit_count;
$direct_before_rollback = $db->rollback_count;
$direct_before_writes = $db->write_count;
$direct = $journal->load_direct_probe_authority( source_import_journal_direct_request( $created, $fixture['entries'][0] ) );
source_import_journal_same( 'ok', $direct['state'], 'direct probe accepts a current local-mount observation' );
source_import_journal_same( 'accepted', $direct['reason_code'], 'direct probe success is accepted' );
source_import_journal_assert( Free_Library_Source_Import_Direct_Probe_Authority_Contract::valid_result( $direct ), 'direct probe success validates as its exact contract result' );
source_import_journal_same( $created['review']['review_ref'], $direct['authority']['review_ref'], 'direct probe retains the legacy review authority' );
source_import_journal_same( 'bind_source_object', $direct['authority']['import_strategy'], 'direct probe accepts only direct strategy' );
source_import_journal_same( 'local_mount', $db->sources[0]['source_type'], 'fixture uses a local-mount source' );
source_import_journal_same( 'library/11.pdf', $direct['authority']['locator_ref'], 'direct probe carries the reviewed locator in-process' );
source_import_journal_same( hash( 'sha256', 'library/11.pdf' ), $direct['authority']['locator_fingerprint'], 'direct probe carries the locator fingerprint' );
source_import_journal_same( 42, $direct['authority']['expected_size_bytes'], 'direct probe carries the bounded size observation' );
source_import_journal_same( hash( 'sha256', 'etag-11' ), $direct['authority']['expected_etag_fingerprint'], 'direct probe carries the ETag fingerprint' );
source_import_journal_same( $direct_before_begin, $db->begin_count, 'direct probe never starts a caller transaction' );
source_import_journal_same( $direct_before_commit, $db->commit_count, 'direct probe never commits a caller transaction' );
source_import_journal_same( $direct_before_rollback, $db->rollback_count, 'direct probe never rolls back a caller transaction' );
source_import_journal_same( $direct_before_writes, $db->write_count, 'direct probe performs no writes' );
source_import_journal_same( true, $db->in_transaction, 'direct probe leaves the caller transaction open' );

$direct_bad_strategy = $journal->load_direct_probe_authority( source_import_journal_direct_request( $created, $fixture['entries'][0], 'copy_to_managed_blob' ) );
source_import_journal_same( 'invalid_request', $direct_bad_strategy['reason_code'], 'direct probe rejects managed-copy strategy before database work' );
source_import_journal_same( $direct_before_writes, $db->write_count, 'invalid direct strategy remains write-free' );
$db->in_transaction = false;

$direct_outside = $journal->load_direct_probe_authority( source_import_journal_direct_request( $created, $fixture['entries'][0] ) );
source_import_journal_same( 'unavailable', $direct_outside['state'], 'direct probe requires a caller transaction' );
source_import_journal_same( 'transient_failure', $direct_outside['reason_code'], 'direct probe outside a transaction is unavailable' );

$direct_source_type_db = clone $db;
$direct_source_type_db->sources[0]['source_type'] = 'webdav';
$direct_source_type_db->in_transaction = true;
$direct_source_type_journal = source_import_journal_new( $direct_source_type_db, $schema_ready, array( '48484848-4848-4484-8484-484848484848' ) );
$direct_source_type = $direct_source_type_journal->load_direct_probe_authority( source_import_journal_direct_request( $created, $fixture['entries'][0] ) );
source_import_journal_same( 'conflict', $direct_source_type['state'], 'non-local source type is a direct probe conflict' );
source_import_journal_same( 2, $direct_source_type_db->write_count, 'source type drift remains write-free' );

$direct_readiness_db = clone $db;
$direct_readiness_db->sources[0]['readiness_state'] = 'unavailable';
$direct_readiness_db->in_transaction = true;
$direct_readiness_journal = source_import_journal_new( $direct_readiness_db, $schema_ready, array( '49494949-4949-4494-8494-494949494949' ) );
$direct_readiness = $direct_readiness_journal->load_direct_probe_authority( source_import_journal_direct_request( $created, $fixture['entries'][0] ) );
source_import_journal_same( 'conflict', $direct_readiness['state'], 'unready source is a direct probe conflict' );

$direct_size_db = clone $db;
$direct_size_db->objects[11]['size_bytes'] = 43;
$direct_size_db->in_transaction = true;
$direct_size_journal = source_import_journal_new( $direct_size_db, $schema_ready, array( '4a4a4a4a-4a4a-44a4-84a4-4a4a4a4a4a4a' ) );
$direct_size = $direct_size_journal->load_direct_probe_authority( source_import_journal_direct_request( $created, $fixture['entries'][0] ) );
source_import_journal_same( 'conflict', $direct_size['state'], 'size drift is a direct probe conflict' );

$direct_etag_db = clone $db;
$direct_etag_db->objects[11]['etag_fingerprint'] = str_repeat( 'a', 64 );
$direct_etag_db->in_transaction = true;
$direct_etag_journal = source_import_journal_new( $direct_etag_db, $schema_ready, array( '4b4b4b4b-4b4b-44b4-84b4-4b4b4b4b4b4b' ) );
$direct_etag = $direct_etag_journal->load_direct_probe_authority( source_import_journal_direct_request( $created, $fixture['entries'][0] ) );
source_import_journal_same( 'conflict', $direct_etag['state'], 'ETag drift is a direct probe conflict' );

$direct_generation_db = clone $db;
$direct_generation_db->objects[11]['source_configuration_generation'] = 2;
$direct_generation_db->in_transaction = true;
$direct_generation_journal = source_import_journal_new( $direct_generation_db, $schema_ready, array( '4b4b4b4b-4b4b-44b4-84b4-4b4b4b4b4b4a' ) );
$direct_generation = $direct_generation_journal->load_direct_probe_authority( source_import_journal_direct_request( $created, $fixture['entries'][0] ) );
source_import_journal_same( 'conflict', $direct_generation['state'], 'source generation drift is a direct probe conflict' );

$direct_revision_db = clone $db;
$direct_revision_db->objects[11]['observation_revision'] = 2;
$direct_revision_db->in_transaction = true;
$direct_revision_journal = source_import_journal_new( $direct_revision_db, $schema_ready, array( '4b4b4b4b-4b4b-44b4-84b4-4b4b4b4b4b49' ) );
$direct_revision = $direct_revision_journal->load_direct_probe_authority( source_import_journal_direct_request( $created, $fixture['entries'][0] ) );
source_import_journal_same( 'conflict', $direct_revision['state'], 'observation revision drift is a direct probe conflict' );

$direct_evidence_db = clone $db;
$direct_evidence_db->entries[0]['evidence_fingerprint'] = str_repeat( 'd', 64 );
$direct_evidence_db->in_transaction = true;
$direct_evidence_journal = source_import_journal_new( $direct_evidence_db, $schema_ready, array( '4b4b4b4b-4b4b-44b4-84b4-4b4b4b4b4b48' ) );
$direct_evidence = $direct_evidence_journal->load_direct_probe_authority( source_import_journal_direct_request( $created, $fixture['entries'][0] ) );
source_import_journal_same( 'conflict', $direct_evidence['state'], 'entry evidence drift is a direct probe conflict' );

$direct_locator_db = clone $db;
$direct_locator_db->objects[11]['locator_ref'] = '../escape.pdf';
$direct_locator_db->in_transaction = true;
$direct_locator_journal = source_import_journal_new( $direct_locator_db, $schema_ready, array( '4c4c4c4c-4c4c-44c4-84c4-4c4c4c4c4c4c' ) );
$direct_locator = $direct_locator_journal->load_direct_probe_authority( source_import_journal_direct_request( $created, $fixture['entries'][0] ) );
source_import_journal_same( 'unavailable', $direct_locator['state'], 'malformed locator evidence is unavailable' );

$direct_schema_db = clone $db;
$direct_schema_db->in_transaction = true;
$direct_schema_ready = false;
$direct_schema_journal = source_import_journal_new( $direct_schema_db, $direct_schema_ready, array( '4d4d4d4d-4d4d-44d4-84d4-4d4d4d4d4d4d' ) );
$direct_schema = $direct_schema_journal->load_direct_probe_authority( source_import_journal_direct_request( $created, $fixture['entries'][0] ) );
source_import_journal_same( 'not_ready', $direct_schema['reason_code'], 'direct probe schema failure is not ready' );

$direct_read_db = clone $db;
$direct_read_db->in_transaction = true;
$direct_read_db->fail_reads[] = 'source_objects';
$direct_read_journal = source_import_journal_new( $direct_read_db, $schema_ready, array( '4e4e4e4e-4e4e-44e4-84e4-4e4e4e4e4e4e' ) );
$direct_read = $direct_read_journal->load_direct_probe_authority( source_import_journal_direct_request( $created, $fixture['entries'][0] ) );
source_import_journal_same( 'unavailable', $direct_read['state'], 'direct probe source read failure is unavailable' );

$two_object_fixture = source_import_journal_fixture( array( array(), array() ) );
$two_object_journal = source_import_journal_new( $two_object_fixture['db'], $schema_ready, array( '45454545-4545-4454-8454-454545454544' ) );
$two_object_created = $two_object_journal->create( source_import_journal_intent( $two_object_fixture['scan_ref'], $two_object_fixture['entries'], $two_object_fixture['policy'] ) );
source_import_journal_same( 'current', $two_object_created['review_status'], 'two distinct source objects persist one reviewed snapshot' );
$two_object_inspection = $two_object_journal->inspect( array( 'schema_version' => 1, 'review_ref' => $two_object_created['review']['review_ref'] ) );
source_import_journal_same( 'current', $two_object_inspection['review_status'], 'inspection authenticates each stored entry against its own source object' );
source_import_journal_assert_clean( $two_object_fixture['db'], 'two-object inspection' );

$max_fixture = source_import_journal_fixture( array_fill( 0, 100, array() ) );
$max_journal = source_import_journal_new( $max_fixture['db'], $schema_ready, array( '45454545-4545-4454-8454-454545454545' ) );
$max_result = $max_journal->create( source_import_journal_intent( $max_fixture['scan_ref'], $max_fixture['entries'], $max_fixture['policy'] ) );
source_import_journal_same( 'current', $max_result['review_status'], 'the maximum 100 review entries remain accepted' );
source_import_journal_same( 101, $max_fixture['db']->write_count, 'the maximum 100 review entries persist atomically' );

$oversized_db = clone $db;
for ( $oversized_index = 2; $oversized_index <= 101; ++$oversized_index ) {
	$oversized_db->review_entries[ $oversized_index ] = $oversized_db->review_entries[1];
}
$oversized_journal = source_import_journal_new( $oversized_db, $schema_ready, array( '46464646-4646-4464-8464-464646464646' ) );
$oversized_inspection = $oversized_journal->inspect( array( 'schema_version' => 1, 'review_ref' => $created['review']['review_ref'] ) );
source_import_journal_same( 'unavailable', $oversized_inspection['state'], 'more than 100 stored review entries fail closed' );
$oversized_replay = $oversized_journal->create( $intent );
source_import_journal_same( 'unavailable', $oversized_replay['state'], 'oversized exact replay cannot be accepted' );
$oversized_lock_query = '';
foreach ( $oversized_db->prepared_queries as $prepared ) {
	if ( false !== strpos( $prepared['sql'], 'source_import_entries' ) && false !== strpos( $prepared['sql'], 'FOR UPDATE' ) ) {
		$oversized_lock_query = $prepared['sql'];
	}
}
source_import_journal_assert( false !== strpos( $oversized_lock_query, 'LIMIT 101 FOR UPDATE' ), 'oversized replay locks no more than 101 rows' );

/* Schema and transaction gate failures never reach journal writes. */
$db_not_ready = source_import_journal_fixture( array( array() ) )['db'];
$not_ready = false;
$not_ready_journal = source_import_journal_new( $db_not_ready, $not_ready, $uuid_values );
$not_ready_result = $not_ready_journal->create( $intent );
source_import_journal_same( 'not_ready', $not_ready_result['reason_code'], 'schema not ready fails closed' );
source_import_journal_same( 0, $db_not_ready->attempted_write_count, 'schema not ready has no writes' );
source_import_journal_same( 0, $db_not_ready->begin_count, 'schema not ready has no transaction' );
source_import_journal_same( 0, $db_not_ready->lock_acquired_count, 'schema not ready has no lock' );

$lock_db = source_import_journal_fixture( array( array() ) )['db'];
$lock_db->fail_get_lock = true;
$lock_journal = source_import_journal_new( $lock_db, $schema_ready, $uuid_values );
$lock_result = $lock_journal->create( $intent );
source_import_journal_same( 'unavailable', $lock_result['state'], 'advisory lock failure is unavailable' );
source_import_journal_same( 0, $lock_db->begin_count, 'advisory lock failure has no transaction' );
source_import_journal_same( 0, $lock_db->lock_released_count, 'failed advisory lock is not released as owned' );
source_import_journal_assert_clean( $lock_db, 'advisory lock failure' );

$start_db = source_import_journal_fixture( array( array() ) )['db'];
$start_db->fail_start_transaction = true;
$start_journal = source_import_journal_new( $start_db, $schema_ready, $uuid_values );
$start_result = $start_journal->create( $intent );
source_import_journal_same( 'unavailable', $start_result['state'], 'transaction start failure is unavailable' );
source_import_journal_same( 1, $start_db->lock_acquired_count, 'transaction start failure acquired lock' );
source_import_journal_same( 1, $start_db->lock_released_count, 'transaction start failure releases lock' );
source_import_journal_assert_clean( $start_db, 'transaction start failure' );

/* Hash-deferred eligible PDF persists; metadata-deferred does not. */
$hash_fixture = source_import_journal_fixture( array( array( 'analysis' => array( 'analysis_state' => 'partial', 'reason_code' => 'hash_deferred', 'hashed_bytes' => 0, 'content_fingerprint_kind' => null, 'content_fingerprint_key_version' => null, 'content_fingerprint' => null ) ) ) );
$hash_journal = source_import_journal_new( $hash_fixture['db'], $schema_ready, array( '66666666-6666-4666-8666-666666666666' ) );
$hash_result = $hash_journal->create( source_import_journal_intent( $hash_fixture['scan_ref'], $hash_fixture['entries'], $hash_fixture['policy'] ) );
source_import_journal_same( 'current', $hash_result['review_status'], 'hash-deferred PDF remains eligible' );
source_import_journal_same( 2, $hash_fixture['db']->write_count, 'hash-deferred PDF persists atomically' );
source_import_journal_assert_clean( $hash_fixture['db'], 'hash-deferred PDF' );

$metadata_fixture = source_import_journal_fixture( array( array( 'analysis' => array( 'analysis_state' => 'partial', 'reason_code' => 'metadata_deferred', 'metadata_status' => 'deferred' ) ) ) );
$metadata_db = $metadata_fixture['db'];
$metadata_journal = source_import_journal_new( $metadata_db, $schema_ready, array( '77777777-7777-4777-8777-777777777777' ) );
$metadata_before = $metadata_db->attempted_write_count;
$metadata_result = $metadata_journal->create( source_import_journal_intent( $metadata_fixture['scan_ref'], $metadata_fixture['entries'], $metadata_fixture['policy'] ) );
source_import_journal_same( 'ok', $metadata_result['state'], 'metadata-deferred command handling succeeds' );
source_import_journal_same( 'incomplete', $metadata_result['review_status'], 'metadata-deferred is incomplete' );
source_import_journal_same( null, $metadata_result['review'], 'metadata-deferred has no review' );
source_import_journal_same( $metadata_before, $metadata_db->attempted_write_count, 'metadata-deferred has no journal writes' );
source_import_journal_assert_clean( $metadata_db, 'metadata-deferred' );

/* Unsupported analyses are a successful no-review outcome; defer is reviewable. */
$unsupported_fixture = source_import_journal_fixture( array( array( 'analysis' => array( 'analysis_state' => 'unsupported', 'reason_code' => 'unsupported_media_type', 'detected_media_type' => 'application/epub+zip', 'metadata_status' => 'unsupported', 'content_fingerprint_kind' => null, 'content_fingerprint_key_version' => null, 'content_fingerprint' => null, 'hashed_bytes' => 0 ) ) ) );
$unsupported_db = $unsupported_fixture['db'];
$unsupported_journal = source_import_journal_new( $unsupported_db, $schema_ready, array( '88888888-8888-4888-8888-888888888888' ) );
$unsupported_result = $unsupported_journal->create( source_import_journal_intent( $unsupported_fixture['scan_ref'], $unsupported_fixture['entries'], $unsupported_fixture['policy'] ) );
source_import_journal_same( 'ok', $unsupported_result['state'], 'unsupported analysis handled without failure' );
source_import_journal_same( 'unsupported_analysis', $unsupported_result['review_status'], 'unsupported non-PDF has no review' );
source_import_journal_same( null, $unsupported_result['review'], 'unsupported non-PDF persists no review' );
source_import_journal_same( 0, $unsupported_db->write_count, 'unsupported non-PDF is zero-write' );
source_import_journal_assert_clean( $unsupported_db, 'unsupported analysis' );

$defer_fixture = source_import_journal_fixture( array( array( 'disposition' => 'defer', 'analysis' => array( 'analysis_state' => 'unsupported', 'reason_code' => 'unsupported_media_type', 'detected_media_type' => 'application/epub+zip', 'metadata_status' => 'unsupported', 'content_fingerprint_kind' => null, 'content_fingerprint_key_version' => null, 'content_fingerprint' => null, 'hashed_bytes' => 0 ) ) ) );
$defer_db = $defer_fixture['db'];
$defer_journal = source_import_journal_new( $defer_db, $schema_ready, array( '99999999-9999-4999-8999-999999999999' ) );
$defer_result = $defer_journal->create( source_import_journal_intent( $defer_fixture['scan_ref'], $defer_fixture['entries'], $defer_fixture['policy'] ) );
source_import_journal_same( 'current', $defer_result['review_status'], 'deferred unsupported analysis remains current review' );
source_import_journal_same( 2, $defer_db->write_count, 'deferred unsupported analysis persists' );
source_import_journal_assert_redacted( $defer_result, 'deferred review success' );

/* WordPress prepare() turns a PHP null into '', so a deferred entry must bind
 * its null strategy through NULLIF and still normalize back to null on read. */
$defer_null_fixture = source_import_journal_fixture( array( array( 'disposition' => 'defer', 'analysis' => array( 'analysis_state' => 'unsupported', 'reason_code' => 'unsupported_media_type', 'detected_media_type' => 'application/epub+zip', 'metadata_status' => 'unsupported', 'content_fingerprint_kind' => null, 'content_fingerprint_key_version' => null, 'content_fingerprint' => null, 'hashed_bytes' => 0 ) ) ) );
$defer_null_db = $defer_null_fixture['db'];
$defer_null_db->emulate_wpdb_prepare = true;
$defer_null_journal = source_import_journal_new( $defer_null_db, $schema_ready, array( '91919191-9191-4919-8919-919191919191' ) );
$defer_null_result = $defer_null_journal->create( source_import_journal_intent( $defer_null_fixture['scan_ref'], $defer_null_fixture['entries'], $defer_null_fixture['policy'] ) );
source_import_journal_same( 'current', $defer_null_result['review_status'], 'a deferred entry persists when WordPress prepare turns null into an empty string' );
source_import_journal_same( 2, $defer_null_db->write_count, 'the deferred entry and its header are written' );
source_import_journal_same( null, $defer_null_db->review_entries[1]['import_strategy'], 'the stored deferred strategy is SQL NULL' );

/* A second actor produces a distinct intent and immutable snapshot. */
$actor_fixture = source_import_journal_fixture( array( array() ) );
$actor_db = $actor_fixture['db'];
$actor_values = array( 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb' );
$actor_journal = source_import_journal_new( $actor_db, $schema_ready, $actor_values );
$actor_one = $actor_journal->create( source_import_journal_intent( $actor_fixture['scan_ref'], $actor_fixture['entries'], $actor_fixture['policy'], 9 ) );
$actor_two = $actor_journal->create( source_import_journal_intent( $actor_fixture['scan_ref'], $actor_fixture['entries'], $actor_fixture['policy'], 10 ) );
source_import_journal_assert( $actor_one['review']['review_ref'] !== $actor_two['review']['review_ref'], 'actor-distinct intents produce distinct reviews' );
source_import_journal_same( 4, $actor_db->write_count, 'actor-distinct reviews each persist header and entry' );

/* Exact conflict, partial writes, and ambiguous commit recovery. */
$collision_fixture = source_import_journal_fixture( array( array() ) );
$collision_db = $collision_fixture['db'];
$collision_journal = source_import_journal_new( $collision_db, $schema_ready, array( 'cccccccc-cccc-4ccc-8ccc-cccccccccccc' ) );
$collision_intent = source_import_journal_intent( $collision_fixture['scan_ref'], $collision_fixture['entries'], $collision_fixture['policy'] );
$collision_created = $collision_journal->create( $collision_intent );
$collision_db->reviews[1]['intent_fingerprint'] = str_repeat( 'b', 64 );
$collision_before = count( $collision_db->reviews ) + count( $collision_db->review_entries );
$collision_result = $collision_journal->create( $collision_intent );
source_import_journal_same( 'conflict', $collision_result['state'], 'definite inconsistent snapshot is conflict' );
source_import_journal_same( $collision_before, count( $collision_db->reviews ) + count( $collision_db->review_entries ), 'definite collision does not write' );
source_import_journal_assert_clean( $collision_db, 'definite collision' );

$timestamp_fixture = source_import_journal_fixture( array( array() ) );
$timestamp_db = $timestamp_fixture['db'];
$timestamp_journal = source_import_journal_new( $timestamp_db, $schema_ready, array( 'cacacaca-caca-4cac-8cac-cacacacacaca' ) );
$timestamp_intent = source_import_journal_intent( $timestamp_fixture['scan_ref'], $timestamp_fixture['entries'], $timestamp_fixture['policy'] );
$timestamp_created = $timestamp_journal->create( $timestamp_intent );
$timestamp_db->review_entries[1]['created_at'] = '2026-08-26 12:00:01';
$timestamp_result = $timestamp_journal->create( $timestamp_intent );
source_import_journal_same( 'conflict', $timestamp_result['state'], 'entry/header timestamp mismatch is a definite snapshot collision' );
source_import_journal_assert_clean( $timestamp_db, 'entry/header timestamp collision' );

$uncertain_fixture = source_import_journal_fixture( array( array() ) );
$uncertain_db = $uncertain_fixture['db'];
$uncertain_journal = source_import_journal_new( $uncertain_db, $schema_ready, array( 'cbcbcbcb-cbcb-4bcb-8bcb-cbcbcbcbcbcb' ) );
$uncertain_intent = source_import_journal_intent( $uncertain_fixture['scan_ref'], $uncertain_fixture['entries'], $uncertain_fixture['policy'] );
$uncertain_created = $uncertain_journal->create( $uncertain_intent );
$uncertain_db->fail_reads = array( 'source_import_entries' );
$uncertain_result = $uncertain_journal->create( $uncertain_intent );
source_import_journal_same( 'unavailable', $uncertain_result['state'], 'journal read uncertainty is unavailable, not conflict' );
source_import_journal_assert_clean( $uncertain_db, 'journal read uncertainty' );

$header_failure_fixture = source_import_journal_fixture( array( array() ) );
$header_failure_db = $header_failure_fixture['db'];
$header_failure_db->fail_header = true;
$header_failure_journal = source_import_journal_new( $header_failure_db, $schema_ready, array( 'dddddddd-dddd-4ddd-8ddd-dddddddddddd' ) );
$header_failure_result = $header_failure_journal->create( source_import_journal_intent( $header_failure_fixture['scan_ref'], $header_failure_fixture['entries'], $header_failure_fixture['policy'] ) );
source_import_journal_same( 'unavailable', $header_failure_result['state'], 'header failure is unavailable' );
source_import_journal_same( 0, count( $header_failure_db->reviews ), 'header failure leaves no header' );
source_import_journal_same( 0, count( $header_failure_db->review_entries ), 'header failure leaves no entries' );
source_import_journal_assert_clean( $header_failure_db, 'header failure' );

$entry_failure_fixture = source_import_journal_fixture( array( array(), array( 'object_uuid' => '22222222-2222-4222-8222-222222222222' ) ) );
$entry_failure_db = $entry_failure_fixture['db'];
$entry_failure_db->fail_entry_on = 2;
$entry_failure_journal = source_import_journal_new( $entry_failure_db, $schema_ready, array( 'eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee' ) );
$entry_failure_result = $entry_failure_journal->create( source_import_journal_intent( $entry_failure_fixture['scan_ref'], $entry_failure_fixture['entries'], $entry_failure_fixture['policy'] ) );
source_import_journal_same( 'unavailable', $entry_failure_result['state'], 'entry failure is unavailable' );
source_import_journal_same( 0, count( $entry_failure_db->reviews ), 'entry failure rolls back header' );
source_import_journal_same( 0, count( $entry_failure_db->review_entries ), 'entry failure rolls back earlier entries' );
source_import_journal_assert_clean( $entry_failure_db, 'entry failure' );

$commit_durable_fixture = source_import_journal_fixture( array( array() ) );
$commit_durable_db = $commit_durable_fixture['db'];
$commit_durable_db->fail_commit = true;
$commit_durable_db->commit_durable = true;
$commit_durable_journal = source_import_journal_new( $commit_durable_db, $schema_ready, array( 'ffffffff-ffff-4fff-8fff-ffffffffffff' ) );
$commit_durable_result = $commit_durable_journal->create( source_import_journal_intent( $commit_durable_fixture['scan_ref'], $commit_durable_fixture['entries'], $commit_durable_fixture['policy'] ) );
source_import_journal_same( 'ok', $commit_durable_result['state'], 'durably applied commit failure replays exact snapshot' );
source_import_journal_same( 2, $commit_durable_db->write_count, 'durably applied commit failure adds no writes' );
source_import_journal_assert_clean( $commit_durable_db, 'durable commit ambiguity' );

$commit_rollback_fixture = source_import_journal_fixture( array( array() ) );
$commit_rollback_db = $commit_rollback_fixture['db'];
$commit_rollback_db->fail_commit = true;
$commit_rollback_journal = source_import_journal_new( $commit_rollback_db, $schema_ready, array( '12121212-1212-4212-8212-121212121212' ) );
$commit_rollback_result = $commit_rollback_journal->create( source_import_journal_intent( $commit_rollback_fixture['scan_ref'], $commit_rollback_fixture['entries'], $commit_rollback_fixture['policy'] ) );
source_import_journal_same( 'unavailable', $commit_rollback_result['state'], 'rolled-back commit failure is unavailable' );
source_import_journal_same( 0, count( $commit_rollback_db->reviews ), 'rolled-back commit failure has no durable header' );
source_import_journal_same( 0, count( $commit_rollback_db->review_entries ), 'rolled-back commit failure has no durable entries' );
source_import_journal_assert_clean( $commit_rollback_db, 'rolled-back commit ambiguity' );

/* Current inspection becomes stale on source, object, and analysis drift. */
$drift_fixture = source_import_journal_fixture( array() );
$drift_db = $drift_fixture['db'];
$drift_entry = source_import_journal_add_entry( $drift_db, 11, 21, 31, '22222222-2222-4222-8222-222222222222', '33333333-3333-4333-8333-333333333333', $drift_fixture['source_uuid'], $drift_fixture['scan_ref'], $drift_fixture['policy'], $drift_fixture['time'], source_import_journal_analysis() );
$drift_entry['disposition'] = 'eligible_for_import';
$drift_entry['import_strategy'] = 'bind_source_object';
$drift_db->sessions[0]['examined_count'] = 1;
$drift_db->sessions[0]['observed_count'] = 1;
$drift_db->sessions[0]['finding_count'] = 0;
$drift_journal = source_import_journal_new( $drift_db, $schema_ready, array( '13131313-1313-4313-8313-131313131313' ) );
$drift_created = $drift_journal->create( source_import_journal_intent( $drift_fixture['scan_ref'], array( $drift_entry ), $drift_fixture['policy'] ) );
$drift_writes = $drift_db->write_count;
$drift_db->sources[0]['configuration_generation'] = 2;
$source_stale = $drift_journal->inspect( array( 'schema_version' => 1, 'review_ref' => $drift_created['review']['review_ref'] ) );
source_import_journal_same( 'stale', $source_stale['review_status'], 'source generation drift is stale' );
source_import_journal_same( $drift_writes, $drift_db->write_count, 'source drift inspection does not mutate journal' );
$drift_db->sources[0]['configuration_generation'] = 1;
$drift_db->objects[11]['observation_revision'] = 2;
$object_stale = $drift_journal->inspect( array( 'schema_version' => 1, 'review_ref' => $drift_created['review']['review_ref'] ) );
source_import_journal_same( 'stale', $object_stale['review_status'], 'object observation drift is stale' );
source_import_journal_same( $drift_writes, $drift_db->write_count, 'object drift inspection does not mutate journal' );
$drift_db->objects[11]['observation_revision'] = 1;
$analysis_row = &$drift_db->analyses[0];
$analysis_row['content_fingerprint'] = str_repeat( 'd', 64 );
$analysis_row['evidence_fingerprint'] = Free_Library_Source_Analysis_Evidence_Contract::evidence_fingerprint( array( 'domain' => Free_Library_Source_Analysis_Evidence_Contract::EVIDENCE_DOMAIN, 'scan_ref' => $drift_fixture['scan_ref'], 'source_uuid' => $drift_fixture['source_uuid'], 'source_configuration_generation' => 1, 'entry_fingerprint' => $drift_entry['entry_fingerprint'], 'entry_evidence_fingerprint' => $drift_entry['object_evidence_fingerprint'], 'source_object_uuid' => '22222222-2222-4222-8222-222222222222', 'source_object_observation_revision' => 1, 'analysis_contract_version' => 1, 'analysis_policy_fingerprint' => $drift_fixture['policy'], 'analysis' => source_import_journal_analysis( array( 'content_fingerprint' => str_repeat( 'd', 64 ) ) ) ) );
unset( $analysis_row );
$analysis_stale = $drift_journal->inspect( array( 'schema_version' => 1, 'review_ref' => $drift_created['review']['review_ref'] ) );
source_import_journal_same( 'stale', $analysis_stale['review_status'], 'analysis evidence drift is stale' );
source_import_journal_same( $drift_writes, $drift_db->write_count, 'analysis drift inspection does not mutate journal' );

/* Stored snapshot fingerprints are authenticated before source/object/analysis
 * drift can be classified as stale or incomplete. */
$integrity_fixture = source_import_journal_fixture( array( array() ) );
$integrity_db = $integrity_fixture['db'];
$integrity_journal = source_import_journal_new( $integrity_db, $schema_ready, array( '3a3a3a3a-3a3a-4a3a-8a3a-3a3a3a3a3a3a' ) );
$integrity_entry = $integrity_fixture['entries'][0];
$integrity_created = $integrity_journal->create( source_import_journal_intent( $integrity_fixture['scan_ref'], array( $integrity_entry ), $integrity_fixture['policy'] ) );
$integrity_snapshot = $integrity_db->reviews[1]['snapshot_fingerprint'];
$integrity_db->reviews[1]['snapshot_fingerprint'] = str_repeat( 'f', 64 );
$integrity_db->sources[0]['configuration_generation'] = 2;
$integrity_source_result = $integrity_journal->inspect( array( 'schema_version' => 1, 'review_ref' => $integrity_created['review']['review_ref'] ) );
source_import_journal_same( 'unavailable', $integrity_source_result['state'], 'altered header fingerprint outranks source drift' );
$integrity_db->reviews[1]['snapshot_fingerprint'] = $integrity_snapshot;
$integrity_db->sources[0]['configuration_generation'] = 1;
$integrity_db->objects[11]['observation_revision'] = 2;
$integrity_db->reviews[1]['snapshot_fingerprint'] = str_repeat( 'f', 64 );
$integrity_object_result = $integrity_journal->inspect( array( 'schema_version' => 1, 'review_ref' => $integrity_created['review']['review_ref'] ) );
source_import_journal_same( 'unavailable', $integrity_object_result['state'], 'altered header fingerprint outranks object drift' );
$integrity_db->objects[11]['observation_revision'] = 1;
$integrity_db->reviews[1]['snapshot_fingerprint'] = $integrity_snapshot;
$incomplete = source_import_journal_analysis( array( 'analysis_state' => 'partial', 'reason_code' => 'metadata_deferred', 'metadata_status' => 'deferred' ) );
$integrity_analysis = &$integrity_db->analyses[0];
foreach ( $incomplete as $field => $value ) {
	$integrity_analysis[ $field ] = $value;
}
$integrity_analysis['evidence_fingerprint'] = Free_Library_Source_Analysis_Evidence_Contract::evidence_fingerprint( array( 'domain' => Free_Library_Source_Analysis_Evidence_Contract::EVIDENCE_DOMAIN, 'scan_ref' => $integrity_fixture['scan_ref'], 'source_uuid' => $integrity_fixture['source_uuid'], 'source_configuration_generation' => 1, 'entry_fingerprint' => $integrity_entry['entry_fingerprint'], 'entry_evidence_fingerprint' => $integrity_entry['object_evidence_fingerprint'], 'source_object_uuid' => '22222222-2222-4222-8222-222222222222', 'source_object_observation_revision' => 1, 'analysis_contract_version' => 1, 'analysis_policy_fingerprint' => $integrity_fixture['policy'], 'analysis' => $incomplete ) );
unset( $integrity_analysis );
$integrity_db->review_entries[1]['entry_snapshot_fingerprint'] = str_repeat( 'e', 64 );
$integrity_incomplete_result = $integrity_journal->inspect( array( 'schema_version' => 1, 'review_ref' => $integrity_created['review']['review_ref'] ) );
source_import_journal_same( 'unavailable', $integrity_incomplete_result['state'], 'altered entry fingerprint outranks incomplete analysis' );

$missing_source_db = clone $db;
unset( $missing_source_db->sources[0] );
$missing_source_journal = source_import_journal_new( $missing_source_db, $schema_ready, array( '3b3b3b3b-3b3b-4b3b-8b3b-3b3b3b3b3b3b' ) );
$missing_source_result = $missing_source_journal->inspect( array( 'schema_version' => 1, 'review_ref' => $created['review']['review_ref'] ) );
source_import_journal_same( 'stale', $missing_source_result['review_status'], 'missing source permits only a stale local snapshot result' );

$missing_analysis_db = clone $db;
unset( $missing_analysis_db->analyses[0] );
$missing_analysis_journal = source_import_journal_new( $missing_analysis_db, $schema_ready, array( '3c3c3c3c-3c3c-4c3c-8c3c-3c3c3c3c3c3c' ) );
$missing_analysis_result = $missing_analysis_journal->inspect( array( 'schema_version' => 1, 'review_ref' => $created['review']['review_ref'] ) );
source_import_journal_same( 'stale', $missing_analysis_result['review_status'], 'missing analysis permits only a stale local snapshot result' );

$missing_analysis_entry_db = clone $db;
unset( $missing_analysis_entry_db->analyses[0] );
$missing_analysis_entry_db->review_entries[1]['entry_snapshot_fingerprint'] = str_repeat( 'e', 64 );
$missing_analysis_entry_journal = source_import_journal_new( $missing_analysis_entry_db, $schema_ready, array( '3d3d3d3d-3d3d-4d3d-8d3d-3d3d3d3d3d3d' ) );
$missing_analysis_entry_result = $missing_analysis_entry_journal->inspect( array( 'schema_version' => 1, 'review_ref' => $created['review']['review_ref'] ) );
source_import_journal_same( 'unavailable', $missing_analysis_entry_result['state'], 'altered entry snapshot is unavailable even when analysis is missing' );

$missing_analysis_header_db = clone $db;
unset( $missing_analysis_header_db->analyses[0] );
$missing_analysis_header_db->reviews[1]['snapshot_fingerprint'] = str_repeat( 'f', 64 );
$missing_analysis_header_journal = source_import_journal_new( $missing_analysis_header_db, $schema_ready, array( '3e3e3e3e-3e3e-4e3e-8e3e-3e3e3e3e3e3e' ) );
$missing_analysis_header_result = $missing_analysis_header_journal->inspect( array( 'schema_version' => 1, 'review_ref' => $created['review']['review_ref'] ) );
source_import_journal_same( 'unavailable', $missing_analysis_header_result['state'], 'altered header snapshot is unavailable even when analysis is missing' );

$missing_entry_db = clone $db;
unset( $missing_entry_db->entries[0] );
$missing_entry_db->review_entries[1]['entry_snapshot_fingerprint'] = str_repeat( 'e', 64 );
$missing_entry_journal = source_import_journal_new( $missing_entry_db, $schema_ready, array( '3f3f3f3f-3f3f-4f3f-8f3f-3f3f3f3f3f3f' ) );
$missing_entry_result = $missing_entry_journal->inspect( array( 'schema_version' => 1, 'review_ref' => $created['review']['review_ref'] ) );
source_import_journal_same( 'unavailable', $missing_entry_result['state'], 'altered entry snapshot is unavailable even when scan entry is missing' );

$missing_session_db = clone $db;
unset( $missing_session_db->sessions[0] );
$missing_session_db->reviews[1]['snapshot_fingerprint'] = str_repeat( 'f', 64 );
$missing_session_journal = source_import_journal_new( $missing_session_db, $schema_ready, array( '3f3f3f3f-3f3f-4f3f-8f3f-3f3f3f3f3f3e' ) );
$missing_session_result = $missing_session_journal->inspect( array( 'schema_version' => 1, 'review_ref' => $created['review']['review_ref'] ) );
source_import_journal_same( 'unavailable', $missing_session_result['state'], 'altered header snapshot is unavailable even when scan session is missing' );

$missing_object_db = clone $db;
unset( $missing_object_db->objects[11] );
$missing_object_journal = source_import_journal_new( $missing_object_db, $schema_ready, array( '3f3f3f3f-3f3f-4f3f-8f3f-3f3f3f3f3f3d' ) );
$missing_object_result = $missing_object_journal->inspect( array( 'schema_version' => 1, 'review_ref' => $created['review']['review_ref'] ) );
source_import_journal_same( 'stale', $missing_object_result['review_status'], 'missing source object permits stale after authenticated local snapshot' );

$disabled_source_db = clone $db;
$disabled_source_db->sources[0]['enabled'] = 0;
$disabled_source_journal = source_import_journal_new( $disabled_source_db, $schema_ready, array( '3f3f3f3f-3f3f-4f3f-8f3f-3f3f3f3f3f3c' ) );
$disabled_source_result = $disabled_source_journal->inspect( array( 'schema_version' => 1, 'review_ref' => $created['review']['review_ref'] ) );
source_import_journal_same( 'stale', $disabled_source_result['review_status'], 'disabled source is stale after authenticated local snapshot' );

$unavailable_object_db = clone $db;
$unavailable_object_db->objects[11]['observation_state'] = 'unavailable';
$unavailable_object_journal = source_import_journal_new( $unavailable_object_db, $schema_ready, array( '3f3f3f3f-3f3f-4f3f-8f3f-3f3f3f3f3f3b' ) );
$unavailable_object_result = $unavailable_object_journal->inspect( array( 'schema_version' => 1, 'review_ref' => $created['review']['review_ref'] ) );
source_import_journal_same( 'stale', $unavailable_object_result['review_status'], 'unavailable source object is stale after authenticated local snapshot' );

$altered_session_db = clone $db;
$altered_session_db->sessions[0]['scan_fingerprint'] = str_repeat( 'e', 64 );
$altered_session_journal = source_import_journal_new( $altered_session_db, $schema_ready, array( '3f3f3f3f-3f3f-4f3f-8f3f-3f3f3f3f3f3a' ) );
$altered_session_result = $altered_session_journal->inspect( array( 'schema_version' => 1, 'review_ref' => $created['review']['review_ref'] ) );
source_import_journal_same( 'unavailable', $altered_session_result['state'], 'altered existing session fingerprint is unavailable' );

$malformed_source_db = clone $db;
$malformed_source_db->sources[0]['enabled'] = 2;
$malformed_source_journal = source_import_journal_new( $malformed_source_db, $schema_ready, array( '3f3f3f3f-3f3f-4f3f-8f3f-3f3f3f3f3f39' ) );
$malformed_source_result = $malformed_source_journal->create( $intent );
source_import_journal_same( 'unavailable', $malformed_source_result['state'], 'malformed source enabled value is unavailable during create' );

$disabled_create_db = clone $db;
$disabled_create_db->sources[0]['enabled'] = 0;
$disabled_create_journal = source_import_journal_new( $disabled_create_db, $schema_ready, array( '3f3f3f3f-3f3f-4f3f-8f3f-3f3f3f3f3f38' ) );
$disabled_create_result = $disabled_create_journal->create( $intent );
source_import_journal_same( 'conflict', $disabled_create_result['state'], 'valid disabled source remains a finite create conflict' );

$generation_create_db = clone $db;
$generation_create_db->sources[0]['configuration_generation'] = 2;
$generation_create_journal = source_import_journal_new( $generation_create_db, $schema_ready, array( '3f3f3f3f-3f3f-4f3f-8f3f-3f3f3f3f3f37' ) );
$generation_create_result = $generation_create_journal->create( $intent );
source_import_journal_same( 'conflict', $generation_create_result['state'], 'valid source generation drift remains a finite create conflict' );

/* Candidate and peer reads are informational, unlocked, exact, and bounded. */
$duplicate_fixture = source_import_journal_fixture( array( array(), array( 'object_uuid' => '22222222-2222-4222-8222-222222222222', 'analysis_uuid' => '33333333-3333-4333-8333-333333333332' ) ) );
$duplicate_db = $duplicate_fixture['db'];
$duplicate_entries = $duplicate_fixture['entries'];
$left_id = $duplicate_db->analyses[0]['id'];
$right_id = $duplicate_db->analyses[1]['id'];
$basis = Free_Library_Source_Analysis_Evidence_Contract::duplicate_basis_fingerprint( array( 'domain' => Free_Library_Source_Analysis_Evidence_Contract::DUPLICATE_BASIS_DOMAIN, 'scan_ref' => $duplicate_fixture['scan_ref'], 'content_fingerprint_kind' => 'hmac_sha256_installation_v1', 'content_fingerprint_key_version' => 1, 'content_fingerprint' => str_repeat( 'c', 64 ) ) );
$evidence = Free_Library_Source_Analysis_Evidence_Contract::duplicate_evidence_fingerprint( array( 'domain' => Free_Library_Source_Analysis_Evidence_Contract::DUPLICATE_EVIDENCE_DOMAIN, 'scan_ref' => $duplicate_fixture['scan_ref'], 'basis_fingerprint' => $basis, 'left_analysis_uuid' => $duplicate_db->analyses[0]['analysis_uuid'], 'right_analysis_uuid' => $duplicate_db->analyses[1]['analysis_uuid'], 'left_evidence_fingerprint' => $duplicate_db->analyses[0]['evidence_fingerprint'], 'right_evidence_fingerprint' => $duplicate_db->analyses[1]['evidence_fingerprint'] ) );
$duplicate_db->candidates[] = array( 'id' => 41, 'candidate_uuid' => '41414141-4141-4414-8414-414141414141', 'scan_id' => 7, 'left_analysis_id' => $left_id, 'right_analysis_id' => $right_id, 'basis_kind' => 'blinded_content_v1', 'basis_fingerprint' => $basis, 'evidence_fingerprint' => $evidence, 'created_by' => 9, 'created_at' => $duplicate_fixture['time'] );
$duplicate_journal = source_import_journal_new( $duplicate_db, $schema_ready, array( '42424242-4242-4424-8424-424242424242' ) );
$duplicate_result = $duplicate_journal->create( source_import_journal_intent( $duplicate_fixture['scan_ref'], array( $duplicate_entries[0] ), $duplicate_fixture['policy'] ) );
source_import_journal_same( 'duplicate_review_required', $duplicate_result['review_status'], 'valid same-scan duplicate requires review' );
source_import_journal_same( 2, $duplicate_db->write_count, 'duplicate evidence adds no journal mutation' );
source_import_journal_assert_redacted( $duplicate_result, 'duplicate review success' );
$analysis_query = '';
$candidate_query = '';
$peer_queries = array();
foreach ( $duplicate_db->prepared_queries as $prepared ) {
	if ( false !== strpos( $prepared['sql'], 'source_scan_analyses' ) && false !== strpos( $prepared['sql'], 'IN (' ) ) {
		$analysis_query = $prepared['sql'];
	}
	if ( false !== strpos( $prepared['sql'], 'source_scan_duplicates' ) ) {
		$candidate_query = $prepared['sql'];
	}
	if ( false !== strpos( $prepared['sql'], 'source_scan_analyses' ) && false === strpos( $prepared['sql'], 'IN (' ) ) {
		$peer_queries[] = $prepared['sql'];
	}
}
source_import_journal_assert( false !== strpos( $analysis_query, 'ORDER BY id ASC LIMIT 100 FOR UPDATE' ), 'selected analysis query is ordered, bounded, and locked' );
source_import_journal_assert( false === strpos( $candidate_query, 'FOR UPDATE' ), 'candidate query is nonlocking' );
foreach ( $peer_queries as $peer_query ) {
	source_import_journal_assert( false === strpos( $peer_query, 'FOR UPDATE' ), 'peer query is nonlocking' );
}
$selected_analysis_args = array();
foreach ( $duplicate_db->prepared_queries as $prepared ) {
	if ( false !== strpos( $prepared['sql'], 'source_scan_analyses' ) && false !== strpos( $prepared['sql'], 'IN (' ) ) {
		$selected_analysis_args = array_slice( $prepared['args'], 3 );
	}
}
sort( $selected_analysis_args, SORT_NUMERIC );
source_import_journal_same( array( 21 ), $selected_analysis_args, 'selected analysis query is bounded to the selected entry IDs' );

$bad_basis_db = clone $duplicate_db;
$bad_basis_db->candidates[0]['basis_fingerprint'] = str_repeat( 'e', 64 );
$bad_basis_journal = source_import_journal_new( $bad_basis_db, $schema_ready, array( '43434343-4343-4434-8434-434343434343' ) );
$bad_basis_result = $bad_basis_journal->create( source_import_journal_intent( $duplicate_fixture['scan_ref'], array( $duplicate_entries[0] ), $duplicate_fixture['policy'] ) );
source_import_journal_same( 'unavailable', $bad_basis_result['state'], 'malformed candidate basis is unavailable' );

$bad_evidence_db = clone $duplicate_db;
$bad_evidence_db->candidates[0]['evidence_fingerprint'] = 'not-an-evidence-fingerprint';
$bad_evidence_journal = source_import_journal_new( $bad_evidence_db, $schema_ready, array( '43434343-4343-4434-8434-434343434343' ) );
$bad_evidence_result = $bad_evidence_journal->create( source_import_journal_intent( $duplicate_fixture['scan_ref'], array( $duplicate_entries[0] ), $duplicate_fixture['policy'] ) );
source_import_journal_same( 'unavailable', $bad_evidence_result['state'], 'malformed candidate evidence is unavailable' );

$bad_peer_db = clone $duplicate_db;
$bad_peer_db->analyses[1]['analysis_uuid'] = 'not-a-uuid';
$bad_peer_journal = source_import_journal_new( $bad_peer_db, $schema_ready, array( '44444444-4444-4444-8444-444444444444' ) );
$bad_peer_result = $bad_peer_journal->create( source_import_journal_intent( $duplicate_fixture['scan_ref'], array( $duplicate_entries[0] ), $duplicate_fixture['policy'] ) );
source_import_journal_same( 'unavailable', $bad_peer_result['state'], 'malformed peer is unavailable' );

$missing_peer_db = clone $duplicate_db;
unset( $missing_peer_db->analyses[1] );
$missing_peer_journal = source_import_journal_new( $missing_peer_db, $schema_ready, array( '44444444-4444-4444-8444-444444444444' ) );
$missing_peer_result = $missing_peer_journal->create( source_import_journal_intent( $duplicate_fixture['scan_ref'], array( $duplicate_entries[0] ), $duplicate_fixture['policy'] ) );
source_import_journal_same( 'unavailable', $missing_peer_result['state'], 'missing duplicate peer is unavailable' );

$detached_entry_db = clone $duplicate_db;
$detached_entry_db->analyses[1]['scan_entry_id'] = 999;
$detached_entry_journal = source_import_journal_new( $detached_entry_db, $schema_ready, array( '45454545-4545-4454-8454-454545454545' ) );
$detached_entry_result = $detached_entry_journal->create( source_import_journal_intent( $duplicate_fixture['scan_ref'], array( $duplicate_entries[0] ), $duplicate_fixture['policy'] ) );
source_import_journal_same( 'unavailable', $detached_entry_result['state'], 'detached duplicate peer entry is unavailable' );

$detached_object_db = clone $duplicate_db;
$detached_object_db->analyses[1]['source_object_id'] = $duplicate_db->analyses[0]['source_object_id'];
$detached_object_journal = source_import_journal_new( $detached_object_db, $schema_ready, array( '46464646-4646-4464-8464-464646464646' ) );
$detached_object_result = $detached_object_journal->create( source_import_journal_intent( $duplicate_fixture['scan_ref'], array( $duplicate_entries[0] ), $duplicate_fixture['policy'] ) );
source_import_journal_same( 'unavailable', $detached_object_result['state'], 'detached duplicate peer object is unavailable' );

$detached_evidence_db = clone $duplicate_db;
$detached_evidence_db->analyses[1]['entry_evidence_fingerprint'] = str_repeat( 'f', 64 );
$detached_evidence_journal = source_import_journal_new( $detached_evidence_db, $schema_ready, array( '47474747-4747-4474-8474-474747474747' ) );
$detached_evidence_result = $detached_evidence_journal->create( source_import_journal_intent( $duplicate_fixture['scan_ref'], array( $duplicate_entries[0] ), $duplicate_fixture['policy'] ) );
source_import_journal_same( 'unavailable', $detached_evidence_result['state'], 'detached duplicate peer evidence is unavailable' );

/* Reason-bearing observed rows are malformed authority, not safe stale reads. */
$reason_fixture = source_import_journal_fixture( array( array() ) );
$reason_db = $reason_fixture['db'];
$reason_db->entries[0]['reason_code'] = 'unexpected';
$reason_journal = source_import_journal_new( $reason_db, $schema_ready, array( '45454545-4545-4454-8454-454545454545' ) );
$reason_result = $reason_journal->create( source_import_journal_intent( $reason_fixture['scan_ref'], $reason_fixture['entries'], $reason_fixture['policy'] ) );
source_import_journal_same( 'unavailable', $reason_result['state'], 'observed entry with reason fails closed as unavailable' );
source_import_journal_assert_clean( $reason_db, 'reason-bearing observed row' );

/* Corrupt persisted review header/entry and canonical v3 cursor are unavailable. */
$corrupt_fixture = source_import_journal_fixture( array( array() ) );
$corrupt_db = $corrupt_fixture['db'];
$corrupt_journal = source_import_journal_new( $corrupt_db, $schema_ready, array( '46464646-4646-4464-8464-464646464646' ) );
$corrupt_created = $corrupt_journal->create( source_import_journal_intent( $corrupt_fixture['scan_ref'], $corrupt_fixture['entries'], $corrupt_fixture['policy'] ) );
$corrupt_db->reviews[1]['entry_count'] = 2;
$corrupt_header_result = $corrupt_journal->inspect( array( 'schema_version' => 1, 'review_ref' => $corrupt_created['review']['review_ref'] ) );
source_import_journal_same( 'unavailable', $corrupt_header_result['state'], 'corrupt review header is unavailable' );
$corrupt_db->reviews[1]['entry_count'] = 1;
$corrupt_db->review_entries[1]['entry_snapshot_fingerprint'] = 'not-a-fingerprint';
$corrupt_entry_result = $corrupt_journal->inspect( array( 'schema_version' => 1, 'review_ref' => $corrupt_created['review']['review_ref'] ) );
source_import_journal_same( 'unavailable', $corrupt_entry_result['state'], 'corrupt review entry is unavailable' );

$v3_fixture = source_import_journal_fixture( array( array() ) );
$v3_db = $v3_fixture['db'];
$v3_journal = source_import_journal_new( $v3_db, $schema_ready, array( '47474747-4747-4474-8474-474747474747' ) );
$v3_created = $v3_journal->create( source_import_journal_intent( $v3_fixture['scan_ref'], $v3_fixture['entries'], $v3_fixture['policy'] ) );
$invalid_v3 = Free_Library_Source_Canonical_JSON::encode( array( 'schema_version' => 3, 'ordering' => 'bytewise-v1', 'directory_locator' => null, 'spool_ref' => null, 'spool_revision' => null, 'manifest_fingerprint' => null, 'expected_entry_count' => null, 'expected_byte_count' => null, 'after_ordinal' => 0, 'complete' => true ) );
$v3_db->sessions[0]['traversal_contract_version'] = 3;
$v3_db->sessions[0]['cursor_state'] = $invalid_v3['payload'];
$v3_db->sessions[0]['cursor_fingerprint'] = $invalid_v3['fingerprint'];
$v3_result = $v3_journal->inspect( array( 'schema_version' => 1, 'review_ref' => $v3_created['review']['review_ref'] ) );
source_import_journal_same( 'unavailable', $v3_result['state'], 'canonical but invalid v3 cursor is unavailable' );
source_import_journal_assert_clean( $v3_db, 'invalid v3 cursor' );

/* The shared cursor contract and row-admission readers own the common formats. */
source_import_journal_assert( class_exists( 'Free_Library_Source_Cursor_Contract' ) && class_exists( 'Free_Library_Source_Row_Admission' ), 'shared source cursor and row-admission contracts load with the journal' );
$cursor_v1 = array( 'schema_version' => 1, 'ordering' => 'bytewise-v1', 'frames' => array( array( 'directory' => null, 'after_name_b64url' => 'YQ' ) ) );
$canonical_cursor = Free_Library_Source_Cursor_Contract::canonical_cursor( $cursor_v1, 1 );
source_import_journal_assert( is_array( $canonical_cursor ) && 1 === $canonical_cursor['version'] && $cursor_v1 == Free_Library_Source_Cursor_Contract::cursor_from_payload( $canonical_cursor['payload'], $canonical_cursor['fingerprint'], 1 ), 'the shared cursor contract round-trips a canonical v1 cursor' );
source_import_journal_same( null, Free_Library_Source_Cursor_Contract::canonical_cursor( $cursor_v1, 2 ), 'the shared cursor contract rejects a mismatched traversal version' );
source_import_journal_assert( false === Free_Library_Source_Cursor_Contract::valid_after_name( 'YQ==', 255 ) && true === Free_Library_Source_Cursor_Contract::valid_spool_ref( 'spool_v1_12345678-1234-4234-8234-123456789abc' ), 'the shared cursor validators reject padded names and accept canonical spool refs' );
$scan_initial = Free_Library_Source_Cursor_Contract::canonical_cursor( array( 'schema_version' => 1, 'ordering' => 'bytewise-v1', 'frames' => array( array( 'directory' => null, 'after_name_b64url' => null ) ) ), 1, true );
source_import_journal_assert( is_array( $scan_initial ) && 1 === $scan_initial['version'], 'the shared cursor contract admits the scan store initial-only cursor' );
source_import_journal_assert( null !== Free_Library_Source_Row_Admission::count_db( '12' ) && 12 === Free_Library_Source_Row_Admission::count_db( '12' ) && false === Free_Library_Source_Row_Admission::valid_timestamp( '2026-02-30 00:00:00' ) && true === Free_Library_Source_Row_Admission::valid_timestamp( '2026-08-26 13:00:00' ), 'the shared row admission reads bounded counts and exact UTC timestamps' );
$shared_entry = Free_Library_Source_Row_Admission::normalize_scan_entry( $fixture['db']->entries[0] );
source_import_journal_assert( is_array( $shared_entry ) && isset( $shared_entry['created_at'] ), 'the shared row admission normalizes scan entries with their creation time' );
$shared_session = Free_Library_Source_Row_Admission::normalize_review_session( $fixture['db']->sessions[0] );
source_import_journal_assert( is_array( $shared_session ) && (int) $shared_session['id'] === (int) $fixture['db']->sessions[0]['id'], 'the shared row admission normalizes the journal compact session row' );

source_import_journal_assert_clean( $db, 'final shared fixture' );

$commit_fault_fixture = source_import_journal_fixture( array( array() ) );
$commit_fault_db = $commit_fault_fixture['db'];
$commit_fault_db->fail_commit = true;
$commit_fault_db->rollback_mode = 'false';
$commit_fault_journal = source_import_journal_new( $commit_fault_db, $schema_ready, array( 'abababab-abab-4bab-8bab-abababababab' ) );
$commit_fault_result = $commit_fault_journal->create( source_import_journal_intent( $commit_fault_fixture['scan_ref'], $commit_fault_fixture['entries'], $commit_fault_fixture['policy'] ) );
source_import_journal_same( 'rollback_unconfirmed', $commit_fault_result['reason_code'], 'a failed commit with an unconfirmed rollback reports rollback_unconfirmed' );
source_import_journal_same( 'unavailable', $commit_fault_result['state'], 'an unconfirmed rollback is an unavailable outcome' );
$commit_fault_db->in_transaction = false;
$commit_fault_begins = $commit_fault_db->begin_count;
$commit_fault_writes = $commit_fault_db->write_count;
$commit_fault_refused = $commit_fault_journal->create( source_import_journal_intent( $commit_fault_fixture['scan_ref'], $commit_fault_fixture['entries'], $commit_fault_fixture['policy'] ) );
source_import_journal_same( $commit_fault_begins, $commit_fault_db->begin_count, 'after an unconfirmed rollback no further START TRANSACTION is issued' );
source_import_journal_same( $commit_fault_writes, $commit_fault_db->write_count, 'after an unconfirmed rollback no further write is issued' );
source_import_journal_same( 'unavailable', $commit_fault_refused['state'], 'the refused operation reports its finite begin failure' );

$throw_fault_fixture = source_import_journal_fixture( array( array(), array( 'object_uuid' => '22222222-2222-4222-8222-222222222222' ) ) );
$throw_fault_db = $throw_fault_fixture['db'];
$throw_fault_db->fail_entry_on = 2;
$throw_fault_db->rollback_mode = 'throw';
$throw_fault_journal = source_import_journal_new( $throw_fault_db, $schema_ready, array( 'cdcdcdcd-cdcd-4cdc-8cdc-cdcdcdcdcdcd' ) );
$throw_fault_result = $throw_fault_journal->create( source_import_journal_intent( $throw_fault_fixture['scan_ref'], $throw_fault_fixture['entries'], $throw_fault_fixture['policy'] ) );
source_import_journal_same( 'rollback_unconfirmed', $throw_fault_result['reason_code'], 'a mid-operation write failure whose rollback throws reports rollback_unconfirmed' );
source_import_journal_same( 'unavailable', $throw_fault_result['state'], 'a throwing rollback is an unavailable outcome' );
$throw_fault_db->in_transaction = false;
$throw_fault_begins = $throw_fault_db->begin_count;
$throw_fault_writes = $throw_fault_db->write_count;
$throw_fault_refused = $throw_fault_journal->create( source_import_journal_intent( $throw_fault_fixture['scan_ref'], $throw_fault_fixture['entries'], $throw_fault_fixture['policy'] ) );
source_import_journal_same( $throw_fault_begins, $throw_fault_db->begin_count, 'after a throwing rollback no further START TRANSACTION is issued' );
source_import_journal_same( $throw_fault_writes, $throw_fault_db->write_count, 'after a throwing rollback no further write is issued' );
source_import_journal_same( 'unavailable', $throw_fault_refused['state'], 'the refused operation after a throw reports its finite begin failure' );

fwrite( STDOUT, "Source import review journal acceptance tests passed.\n" );
