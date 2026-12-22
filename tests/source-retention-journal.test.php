<?php
define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
define( 'ARRAY_A', 'ARRAY_A' );

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-retention-journal.php';

function retention_journal_assert( $value, string $message ): void {
	if ( ! $value ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function retention_journal_same( $expected, $actual, string $message ): void {
	retention_journal_assert( $expected === $actual, $message );
}

/** @return array<string,mixed> */
function retention_journal_ready(): array {
	return array(
		'verified'              => true,
		'phase'                 => 'verify',
		'schema_version'        => 14,
		'target_schema_version' => 14,
		'status'                => 'verified',
		'phase_state'           => 'verified',
		'schema_state'          => 'ready',
		'marker_state'          => 'valid',
		'marker_status'         => 'ready',
		'marker_schema_version' => 14,
		'writes'                => array( 'tables' => array(), 'options' => array() ),
		'errors'                => array(),
	);
}

final class Retention_Journal_Fake_WPDB {
	/** @var string */
	public $last_error = '';
	/** @var array<string,mixed> */
	public $row = array();
	/** @var array<int,array<string,mixed>> */
	public $cases = array();
	/** @var array<int,array<string,mixed>> */
	public $evidence = array();
	/** @var array<int,array<string,mixed>> */
	public $reviews = array();
	/** @var array<string,array{0:string,1:array<int,mixed>}> */
	public $prepared = array();
	/** @var int */
	public $writes = 0;
	/** @var int */
	public $lock_balance = 0;
	/** @var int */
	public $lock_attempts = 0;
	/** @var bool */
	public $lock_available = true;
	/** @var bool */
	public $session_idle = true;
	/** @var bool */
	public $fail_read = false;
	/** @var bool */
	public $fail_start = false;
	/** @var int */
	public $fail_case_insert = 0;
	/** @var int */
	public $fail_evidence_insert = 0;
	/** @var int */
	public $fail_review_insert = 0;
	/** @var int */
	public $fail_binding_update = 0;
	/** @var int */
	public $fail_case_update = 0;
	/** @var bool */
	public $tamper_case_readback = false;
	/** @var int */
	public $fail_commit = 0;
	/** @var bool */
	public $durable_commit_failure = false;
	/** @var string|null */
	public $rollback_mode = null;
	/** @var int */
	public $rollback_count = 0;
	/** @var int */
	public $start_count = 0;

	/** @var int */
	private $prepared_counter = 0;
	/** @var int */
	private $case_id = 1;
	/** @var int */
	private $evidence_id = 1;
	/** @var int */
	private $review_id = 1;
	/** @var array<int,array<string,mixed>>|null */
	private $case_snapshot = null;
	/** @var array<int,array<string,mixed>>|null */
	private $evidence_snapshot = null;
	/** @var array<int,array<string,mixed>>|null */
	private $review_snapshot = null;
	/** @var array<string,mixed>|null */
	private $row_snapshot = null;
	/** @var bool */
	private $preserve_durable_rows = false;

	public function suppress_errors( $value = true ) {
		return false;
	}

	public function prepare( $sql, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$key                    = 'prepared_' . ++$this->prepared_counter;
		$this->prepared[ $key ] = array( $sql, $args );
		return $key;
	}

	public function query( $query ) {
		if ( 0 === strpos( $query, 'SAVEPOINT free_library_command_guard_' ) ) {
			return 0;
		}
		if ( 0 === strpos( $query, 'RELEASE SAVEPOINT free_library_command_guard_' ) ) {
			if ( $this->session_idle ) {
				$this->last_error = 'savepoint does not exist';
				return false;
			}
			return 0;
		}
		if ( 'START TRANSACTION' === $query ) {
			++$this->start_count;
			if ( $this->fail_start ) {
				return false;
			}
			$this->case_snapshot     = $this->cases;
			$this->evidence_snapshot = $this->evidence;
			$this->review_snapshot   = $this->reviews;
			$this->row_snapshot      = $this->row;
			return 0;
		}
		if ( 'COMMIT AND NO CHAIN NO RELEASE' === $query ) {
			if ( 0 < $this->fail_commit ) {
				--$this->fail_commit;
				$this->preserve_durable_rows = $this->durable_commit_failure;
				return false;
			}
			$this->case_snapshot     = null;
			$this->evidence_snapshot = null;
			$this->review_snapshot   = null;
			$this->row_snapshot      = null;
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
			if ( ! $this->preserve_durable_rows ) {
				$this->cases    = $this->case_snapshot ?? $this->cases;
				$this->evidence = $this->evidence_snapshot ?? $this->evidence;
				$this->reviews  = $this->review_snapshot ?? $this->reviews;
				$this->row      = $this->row_snapshot ?? $this->row;
			}
			$this->preserve_durable_rows = false;
			$this->case_snapshot          = null;
			$this->evidence_snapshot      = null;
			$this->review_snapshot        = null;
			$this->row_snapshot           = null;
			return 0;
		}

		$prepared = $this->prepared[ $query ] ?? null;
		if ( ! is_array( $prepared ) ) {
			$this->last_error = 'unexpected write';
			return false;
		}
		list( $sql, $args ) = $prepared;
		if ( false !== strpos( $sql, 'UPDATE wp_free_library_catalogue_asset_bindings' ) ) {
			if ( 0 < $this->fail_binding_update ) { --$this->fail_binding_update; return false; }
			if ( $this->row['binding_uuid'] !== $args[4] || $this->row['binding_revision'] !== $args[5] || $this->row['binding_fingerprint'] !== $args[6] || 'active' !== $this->row['state'] ) { return 0; }
			$this->row['binding_revision']=$args[0]; $this->row['binding_fingerprint']=$args[1]; $this->row['state']='quarantined'; $this->row['binding_updated_by']=$args[2]; $this->row['binding_updated_at']=$args[3]; ++$this->writes; return 1;
		}
		if ( false !== strpos( $sql, 'UPDATE wp_free_library_source_retention_cases' ) ) {
			if ( 0 < $this->fail_case_update ) { --$this->fail_case_update; return false; }
			foreach ( $this->cases as &$case ) { if ( $case['id'] === $args[7] && 'open' === $case['lifecycle_state'] && 1 === $case['revision'] ) { $case['lifecycle_state']='quarantined'; $case['revision']=2; $case['quarantine_review_fingerprint']=$args[0]; $case['quarantine_policy_fingerprint']=$args[1]; $case['quarantine_confirmation_fingerprint']=$this->tamper_case_readback ? str_repeat( 'f', 64 ) : $args[2]; $case['quarantined_binding_revision']=$args[3]; $case['quarantined_binding_fingerprint']=$args[4]; $case['updated_at']=$args[5]; $case['quarantined_at']=$args[6]; ++$this->writes; return 1; } } unset($case); return 0;
		}
		if ( false !== strpos( $sql, 'INSERT INTO wp_free_library_source_retention_cases' ) ) {
			if ( 0 < $this->fail_case_insert ) {
				--$this->fail_case_insert;
				return false;
			}
			$this->cases[] = array(
				'id'                                  => $this->case_id++,
				'case_uuid'                           => $args[0],
				'case_fingerprint'                    => $args[1],
				'binding_uuid'                        => $args[2],
				'source_object_uuid'                  => $args[3],
				'source_configuration_generation'     => $args[4],
				'opening_binding_revision'             => $args[5],
				'opening_binding_fingerprint'          => $args[6],
				'lifecycle_state'                     => $args[7],
				'revision'                            => $args[8],
				'quarantine_review_fingerprint'        => null,
				'quarantine_policy_fingerprint'        => null,
				'quarantine_confirmation_fingerprint'  => null,
				'quarantined_binding_revision'         => null,
				'quarantined_binding_fingerprint'      => null,
				'created_at'                          => $args[9],
				'updated_at'                          => $args[10],
				'quarantined_at'                      => null,
			);
			++$this->writes;
			return 1;
		}
		if ( false !== strpos( $sql, 'INSERT INTO wp_free_library_source_retention_evidence' ) ) {
			if ( 0 < $this->fail_evidence_insert ) {
				--$this->fail_evidence_insert;
				return false;
			}
			$this->evidence[] = array(
				'id'                                  => $this->evidence_id++,
				'case_id'                             => $args[0],
				'binding_uuid'                        => $args[1],
				'source_object_uuid'                  => $args[2],
				'binding_revision'                    => $args[3],
				'binding_fingerprint'                 => $args[4],
				'source_configuration_generation'     => $args[5],
				'source_object_observation_revision'  => $args[6],
				'fact_kind'                           => $args[7],
				'evidence_fingerprint'                => $args[8],
				'created_at'                          => $args[9],
			);
			++$this->writes;
			return 1;
		}
		if ( false !== strpos( $sql, 'INSERT INTO wp_free_library_source_retention_reviews' ) ) {
			if ( 0 < $this->fail_review_insert ) {
				--$this->fail_review_insert;
				return false;
			}
			$this->reviews[] = array(
				'id'                         => $this->review_id++,
				'case_id'                    => $args[0],
				'evidence_id'                => $args[1],
				'binding_uuid'               => $args[2],
				'binding_revision'           => $args[3],
				'binding_fingerprint'        => $args[4],
				'evidence_fingerprint'       => $args[5],
				'disposition'                => $args[6],
				'actor_id'                   => $args[7],
				'review_intent_fingerprint'  => $args[8],
				'created_at'                 => $args[9],
			);
			++$this->writes;
			return 1;
		}
		$this->last_error = 'unexpected table write';
		return false;
	}

	public function get_var( $query ) {
		$prepared = $this->prepared[ $query ] ?? null;
		if ( ! is_array( $prepared ) ) {
			return null;
		}
		if ( false !== strpos( $prepared[0], 'GET_LOCK' ) ) {
			++$this->lock_attempts;
			if ( ! $this->lock_available ) {
				return '0';
			}
			++$this->lock_balance;
			return '1';
		}
		if ( false !== strpos( $prepared[0], 'RELEASE_LOCK' ) ) {
			$this->lock_balance = max( 0, $this->lock_balance - 1 );
			return '1';
		}
		return null;
	}

	public function get_row( $query, $format = 'ARRAY_A' ) {
		if ( 'SHOW ERRORS LIMIT 1' === $query ) {
			return array( 'Code' => 1305 );
		}
		if ( $this->fail_read ) {
			$this->last_error = 'read failure';
			return false;
		}
		$prepared = $this->prepared[ $query ] ?? null;
		if ( ! is_array( $prepared ) ) {
			$this->last_error = 'unexpected read';
			return false;
		}
		list( $sql, $args ) = $prepared;
		if ( false !== strpos( $sql, 'catalogue_asset_bindings' ) ) {
			return $this->row;
		}
		if ( false !== strpos( $sql, 'source_retention_cases' ) ) {
			foreach ( $this->cases as $row ) {
				if ( $row['binding_uuid'] === $args[0] ) {
					return $row;
				}
			}
		}
		if ( false !== strpos( $sql, 'source_retention_evidence' ) ) {
			foreach ( $this->evidence as $row ) {
				if ( $row['evidence_fingerprint'] === $args[0] ) {
					return $row;
				}
			}
		}
		if ( false !== strpos( $sql, 'source_retention_reviews' ) ) {
			foreach ( $this->reviews as $row ) {
				if ( $row['review_intent_fingerprint'] === $args[0] ) {
					return $row;
				}
			}
		}
		return null;
	}
}

/** @return array<string,mixed> */
function retention_journal_binding( string $state = 'active' ): array {
	$binding = Free_Library_Catalogue_Asset_Binding_Contract::materialize_binding(
		array(
			'schema_version'                  => 1,
			'binding_id'                      => '123e4567-e89b-42d3-a456-426614174002',
			'binding_revision'                => 2,
			'item_id'                         => 4,
			'item_version_id'                 => 5,
			'asset_kind'                      => 'source_object',
			'source_object_id'                => '123e4567-e89b-42d3-a456-426614174001',
			'managed_blob_id'                 => null,
			'source_configuration_generation' => 7,
			'state'                           => $state,
		)
	);
	retention_journal_assert( is_array( $binding ), 'Binding fixture materializes.' );
	return $binding;
}

/** @return array<string,mixed> */
function retention_journal_base_row(): array {
	$source  = '123e4567-e89b-42d3-a456-426614174000';
	$object  = '123e4567-e89b-42d3-a456-426614174001';
	$locator = 'library/one.pdf';
	$binding = retention_journal_binding();
	$payload = Free_Library_Source_Canonical_JSON::encode( array( 'generation' => 7, 'source' => 'local_mount' ) );
	$identity = Free_Library_Source_Canonical_JSON::encode(
		array(
			'identity_kind'  => 'source_locator',
			'locator_ref'    => $locator,
			'schema_version' => 1,
			'source_id'      => $source,
		)
	);
	return array(
		'binding_uuid'                       => $binding['binding_id'],
		'item_id'                            => 4,
		'item_version_id'                    => 5,
		'asset_kind'                         => 'source_object',
		'source_object_uuid'                 => $object,
		'managed_blob_uuid'                  => null,
		'source_configuration_generation'    => 7,
		'binding_revision'                   => 2,
			'binding_fingerprint'                => $binding['binding_fingerprint'],
			'state'                              => 'active',
			'binding_created_by'                 => 4,
			'binding_updated_by'                 => 4,
			'binding_created_at'                 => '2026-08-29 10:00:00',
			'binding_updated_at'                 => '2026-08-29 11:00:00',
		'object_id'                          => 11,
		'object_uuid'                        => $object,
		'source_id'                          => 9,
		'object_generation'                  => 7,
		'identity_kind'                      => 'source_locator',
		'identity_fingerprint'               => $identity['fingerprint'],
		'locator_ref'                        => $locator,
		'locator_fingerprint'                => hash( 'sha256', $locator ),
		'observation_revision'               => 3,
		'observation_state'                  => 'available',
		'display_name'                       => 'one.pdf',
		'media_type'                         => 'application/pdf',
		'size_bytes'                         => 55,
		'modified_at'                        => '2026-08-29 11:00:00',
		'etag_fingerprint'                   => str_repeat( 'a', 64 ),
		'checksum_algorithm'                 => null,
		'checksum_fingerprint'               => null,
		'first_observed_at'                  => '2026-08-29 10:00:00',
		'last_observed_at'                   => '2026-08-29 11:00:00',
		'object_created_at'                  => '2026-08-29 10:00:00',
		'object_updated_at'                  => '2026-08-29 11:00:00',
		'source_id_row'                      => 9,
		'source_uuid'                        => $source,
		'source_type'                        => 'local_mount',
		'enabled'                            => 0,
		'configuration_ref'                  => 'cfg_v1_x',
		'source_generation'                  => 7,
		'readiness_state'                    => 'disabled',
		'config_ref'                         => 'cfg_v1_x',
		'config_source_uuid'                 => $source,
		'config_source_type'                 => 'local_mount',
		'configuration_schema_version'       => 1,
		'config_generation'                  => 7,
		'payload'                            => $payload['payload'],
		'payload_fingerprint'                => $payload['fingerprint'],
		'proof_id'                           => null,
		'proof_binding_uuid'                 => null,
		'proof_contract_version'             => null,
		'proof_binding_revision'             => null,
		'proof_binding_fingerprint'          => null,
		'proof_source_object_uuid'           => null,
		'proof_generation'                   => null,
		'proof_observation_revision'         => null,
		'expected_size_bytes'                => null,
		'expected_etag_fingerprint'          => null,
		'admission_fingerprint'              => null,
		'proof_fingerprint'                  => null,
		'created_by'                         => null,
		'proof_created_at'                   => null,
	);
}

/** @param array<string,mixed> $row @return array<string,mixed> */
function retention_journal_request( array $row ): array {
	return array(
		'schema_version' => 1,
		'binding_ref'    => array(
			'schema_version'      => 1,
			'binding_id'          => $row['binding_uuid'],
			'binding_revision'    => $row['binding_revision'],
			'binding_fingerprint' => $row['binding_fingerprint'],
		),
	);
}

/** @return array<string,mixed> */
function retention_journal_review_intent( array $row, string $evidence_fingerprint, string $disposition = 'retain', int $actor = 17 ): array {
	return array(
		'schema_version'       => 1,
		'binding_ref'          => retention_journal_request( $row )['binding_ref'],
		'evidence_fingerprint' => $evidence_fingerprint,
		'disposition'          => $disposition,
		'actor'                => $actor,
	);
}

function retention_journal_new( Retention_Journal_Fake_WPDB $database, $verifier = 'retention_journal_ready', $clock = null, $policy = null, $confirmation = null ): Free_Library_Source_Retention_Journal {
	if ( null === $clock ) {
		$clock = static function (): string { return '2026-08-29 12:00:00'; };
	}
	return new Free_Library_Source_Retention_Journal(
		$database,
		'wp_',
		$verifier,
		static function (): string { return '123e4567-e89b-42d3-a456-426614174003'; },
		$clock,
		$policy,
		$confirmation
	);
}

/** @return array{0:Retention_Journal_Fake_WPDB,1:Free_Library_Source_Retention_Journal,2:array<string,mixed>} */
function retention_journal_review_fixture(): array {
	$database = new Retention_Journal_Fake_WPDB();
	$database->row = retention_journal_base_row();
	$journal = retention_journal_new( $database );
	$fact = $journal->record_database_fact( retention_journal_request( $database->row ) );
	retention_journal_same( array( 'ok', 'source_disabled' ), array( $fact['state'], $fact['case']['fact_kind'] ), 'Review fixture records its exact database evidence.' );
	return array( $database, $journal, retention_journal_review_intent( $database->row, $database->evidence[0]['evidence_fingerprint'] ) );
}

$database      = new Retention_Journal_Fake_WPDB();
$database->row = retention_journal_base_row();
$request       = retention_journal_request( $database->row );
$journal       = retention_journal_new( $database );

$result = $journal->record_database_fact( $request );
retention_journal_same( 'ok', $result['state'], 'Disabled source creates a fact.' );
retention_journal_same( 'source_disabled', $result['case']['fact_kind'], 'Disabled fact is server-derived.' );
retention_journal_same( 2, $database->writes, 'Case and evidence append.' );
retention_journal_same( 0, $database->lock_balance, 'Successful recording releases its advisory lock.' );
retention_journal_same( $result, $journal->record_database_fact( $request ), 'Exact replay is redacted-identical.' );
retention_journal_same( 2, $database->writes, 'Exact replay is zero-write.' );

$database->row['enabled']         = 1;
$database->row['readiness_state'] = 'ready';
retention_journal_same( 'no_fact', $journal->record_database_fact( $request )['reason_code'], 'Healthy relation is a no-write result.' );
retention_journal_same( 2, $database->writes, 'Healthy relation appends nothing.' );

$database->row['object_generation'] = 6;
$stale = $journal->record_database_fact( $request );
retention_journal_same( 'stale_generation', $stale['case']['fact_kind'], 'Object-generation drift records stale generation.' );

$database->row['object_generation'] = 7;
$database->row['readiness_state']   = 'unavailable';
$unavailable = $journal->record_database_fact( $request );
retention_journal_same( 'connector_unavailable', $unavailable['case']['fact_kind'], 'Connector unavailability remains distinct.' );

$database->row['source_id_row'] = null;
$absent = $journal->record_database_fact( $request );
retention_journal_same( 'source_registration_absent', $absent['case']['fact_kind'], 'Missing source retains the exact object anchor.' );

$database->row = retention_journal_base_row();
$database->row['enabled']         = 1;
$database->row['readiness_state'] = 'ready';
$proof = Free_Library_Direct_Source_Delivery_Proof_Contract::materialize_proof(
	array(
		'proof_contract_version'             => 1,
		'binding_id'                         => $database->row['binding_uuid'],
		'binding_revision'                   => $database->row['binding_revision'],
		'binding_fingerprint'                => $database->row['binding_fingerprint'],
		'source_object_id'                   => $database->row['object_uuid'],
		'source_configuration_generation'    => 7,
		'source_object_observation_revision' => 2,
		'expected_size_bytes'                => 54,
		'expected_etag_fingerprint'          => str_repeat( 'b', 64 ),
		'admission_fingerprint'              => str_repeat( 'c', 64 ),
		'created_by'                         => 4,
	)
);
retention_journal_assert( is_array( $proof ), 'Direct proof fixture materializes.' );
$database->row['proof_id']                   = 17;
$database->row['proof_binding_uuid']         = $proof['binding_id'];
$database->row['proof_contract_version']     = $proof['proof_contract_version'];
$database->row['proof_binding_revision']     = $proof['binding_revision'];
$database->row['proof_binding_fingerprint']  = $proof['binding_fingerprint'];
$database->row['proof_source_object_uuid']   = $proof['source_object_id'];
$database->row['proof_generation']           = $proof['source_configuration_generation'];
$database->row['proof_observation_revision'] = $proof['source_object_observation_revision'];
$database->row['expected_size_bytes']        = $proof['expected_size_bytes'];
$database->row['expected_etag_fingerprint']  = $proof['expected_etag_fingerprint'];
$database->row['admission_fingerprint']      = $proof['admission_fingerprint'];
$database->row['proof_fingerprint']          = $proof['proof_fingerprint'];
$database->row['created_by']                 = $proof['created_by'];
$database->row['proof_created_at']           = '2026-08-29 11:00:00';
$conflict = $journal->record_database_fact( $request );
retention_journal_same( 'observation_conflict', $conflict['case']['fact_kind'], 'Authenticated proof drift records observation conflict.' );

$writes_before = $database->writes;
$database->row['proof_fingerprint'] = str_repeat( 'd', 64 );
$malformed_proof = $journal->record_database_fact( $request );
retention_journal_same( array( 'conflict', 'conflict' ), array( $malformed_proof['state'], $malformed_proof['reason_code'] ), 'Malformed proof fails closed.' );
retention_journal_same( $writes_before, $database->writes, 'Malformed proof is write-free.' );

$database->row = retention_journal_base_row();
$database->row['object_generation'] = 6;
retention_journal_same( 'source_disabled', $journal->record_database_fact( $request )['case']['fact_kind'], 'Disabled fact precedes generation drift.' );
$database->row['source_id_row'] = null;
retention_journal_same( 'conflict', $journal->record_database_fact( $request )['state'], 'Absent source with stale object anchor is refused.' );

$database->row = retention_journal_base_row();
$quarantined = retention_journal_binding( 'quarantined' );
$database->row['state']               = 'quarantined';
$database->row['binding_fingerprint'] = $quarantined['binding_fingerprint'];
$quarantine_request                   = retention_journal_request( $database->row );
retention_journal_same( 'conflict', $journal->record_database_fact( $quarantine_request )['state'], 'Quarantined bindings cannot receive evidence.' );

$database->row = retention_journal_base_row();
$database->row['object_uuid'] = 'not-a-uuid';
retention_journal_same( 'conflict', $journal->record_database_fact( $request )['state'], 'Malformed object relation fails closed.' );

$database->row = retention_journal_base_row();
$database->row['locator_fingerprint'] = str_repeat( 'f', 64 );
$writes_before = $database->writes;
retention_journal_same( 'conflict', $journal->record_database_fact( $request )['state'], 'Tampered object locator fingerprint fails closed.' );
retention_journal_same( $writes_before, $database->writes, 'Tampered object locator is write-free.' );

$database->row = retention_journal_base_row();
$database->row['identity_fingerprint'] = str_repeat( 'f', 64 );
retention_journal_same( 'conflict', $journal->record_database_fact( $request )['state'], 'Tampered object identity fingerprint fails closed.' );

$database->row = retention_journal_base_row();
$database->row['object_updated_at'] = 'not-a-timestamp';
retention_journal_same( 'conflict', $journal->record_database_fact( $request )['state'], 'Malformed object timestamp fails closed.' );

$database->row = retention_journal_base_row();
$database->row['checksum_algorithm'] = 'sha256';
retention_journal_same( 'conflict', $journal->record_database_fact( $request )['state'], 'Partial object checksum tuple fails closed.' );

$database->row = retention_journal_base_row();
$database->row['source_id_row']       = null;
$database->row['locator_fingerprint'] = str_repeat( 'f', 64 );
retention_journal_same( 'conflict', $journal->record_database_fact( $request )['state'], 'Missing source cannot bypass complete object validation.' );

$database->row = retention_journal_base_row();
$database->row['enabled']         = 0;
$database->row['readiness_state'] = 'ready';
retention_journal_same( 'conflict', $journal->record_database_fact( $request )['state'], 'Incoherent disabled/readiness state is not classified.' );

$database->row = retention_journal_base_row();
$database->row['source_type']        = 'unknown_connector';
$database->row['config_source_type'] = 'unknown_connector';
retention_journal_same( 'conflict', $journal->record_database_fact( $request )['state'], 'Unsupported configuration type fails closed.' );

$managed = Free_Library_Catalogue_Asset_Binding_Contract::materialize_binding(
	array(
		'schema_version'                  => 1,
		'binding_id'                      => '123e4567-e89b-42d3-a456-426614174002',
		'binding_revision'                => 2,
		'item_id'                         => 4,
		'item_version_id'                 => 5,
		'asset_kind'                      => 'managed_blob',
		'source_object_id'                => null,
		'managed_blob_id'                 => '123e4567-e89b-42d3-a456-426614174009',
		'source_configuration_generation' => null,
		'state'                           => 'active',
	)
);
retention_journal_assert( is_array( $managed ), 'Managed binding fixture materializes.' );
$database->row = retention_journal_base_row();
$database->row['asset_kind']                      = 'managed_blob';
$database->row['source_object_uuid']              = null;
$database->row['managed_blob_uuid']               = $managed['managed_blob_id'];
$database->row['source_configuration_generation'] = null;
$database->row['binding_fingerprint']             = $managed['binding_fingerprint'];
$managed_request = retention_journal_request( $database->row );
retention_journal_same( 'conflict', $journal->record_database_fact( $managed_request )['state'], 'Managed-blob bindings remain outside source-retention evidence.' );

$missing_database      = new Retention_Journal_Fake_WPDB();
$missing_database->row = null;
$missing_result        = retention_journal_new( $missing_database )->record_database_fact( $request );
retention_journal_same( array( 'failed', 'not_found' ), array( $missing_result['state'], $missing_result['reason_code'] ), 'A genuinely missing binding is not found.' );

$unready_database      = new Retention_Journal_Fake_WPDB();
$unready_database->row = retention_journal_base_row();
$unready = retention_journal_new( $unready_database, static function (): array { return array(); } );
$unready_result = $unready->record_database_fact( $request );
retention_journal_same( array( 'unavailable', 'not_ready' ), array( $unready_result['state'], $unready_result['reason_code'] ), 'Schema drift is not ready.' );

$locked_database                 = new Retention_Journal_Fake_WPDB();
$locked_database->row            = retention_journal_base_row();
$locked_database->lock_available = false;
retention_journal_same( 'unavailable', retention_journal_new( $locked_database )->record_database_fact( $request )['state'], 'Lock contention is unavailable.' );

$start_database             = new Retention_Journal_Fake_WPDB();
$start_database->row        = retention_journal_base_row();
$start_database->fail_start = true;
retention_journal_same( 'unavailable', retention_journal_new( $start_database )->record_database_fact( $request )['state'], 'Transaction-start uncertainty is unavailable.' );
retention_journal_same( 0, $start_database->lock_balance, 'Failed transaction start still releases the advisory lock.' );

$case_retry                   = new Retention_Journal_Fake_WPDB();
$case_retry->row              = retention_journal_base_row();
$case_retry->fail_case_insert = 1;
$case_retry_result = retention_journal_new( $case_retry )->record_database_fact( $request );
retention_journal_same( 'ok', $case_retry_result['state'], 'Ambiguous case insert retries under a fresh lock.' );
retention_journal_same( 0, $case_retry->lock_balance, 'Case retry does not leak advisory locks.' );
retention_journal_same( 2, $case_retry->lock_attempts, 'Case retry reacquires the lock.' );

$evidence_retry                       = new Retention_Journal_Fake_WPDB();
$evidence_retry->row                  = retention_journal_base_row();
$evidence_retry->fail_evidence_insert = 1;
$evidence_retry_result = retention_journal_new( $evidence_retry )->record_database_fact( $request );
retention_journal_same( 'ok', $evidence_retry_result['state'], 'Ambiguous evidence insert retries exactly.' );
retention_journal_same( 1, count( $evidence_retry->cases ), 'Rolled-back case is recreated once.' );
retention_journal_same( 1, count( $evidence_retry->evidence ), 'Evidence is appended once.' );

$durable_commit                         = new Retention_Journal_Fake_WPDB();
$durable_commit->row                    = retention_journal_base_row();
$durable_commit->fail_commit            = 1;
$durable_commit->durable_commit_failure = true;
$durable_result = retention_journal_new( $durable_commit )->record_database_fact( $request );
retention_journal_same( 'ok', $durable_result['state'], 'Durable ambiguous commit recovers by exact replay.' );
retention_journal_same( 2, $durable_commit->writes, 'Durable commit ambiguity adds no duplicate rows.' );
retention_journal_same( 0, $durable_commit->lock_balance, 'Commit replay releases every lock acquisition.' );

$rolled_back_commit              = new Retention_Journal_Fake_WPDB();
$rolled_back_commit->row         = retention_journal_base_row();
$rolled_back_commit->fail_commit = 1;
$rolled_back_result = retention_journal_new( $rolled_back_commit )->record_database_fact( $request );
retention_journal_same( 'ok', $rolled_back_result['state'], 'Non-durable commit ambiguity retries from the rolled-back preimage.' );
retention_journal_same( 1, count( $rolled_back_commit->cases ), 'Non-durable commit leaves one canonical case.' );
retention_journal_same( 1, count( $rolled_back_commit->evidence ), 'Non-durable commit leaves one canonical evidence row.' );

$tampered              = new Retention_Journal_Fake_WPDB();
$tampered->row         = retention_journal_base_row();
$tampered_journal      = retention_journal_new( $tampered );
$tampered_result       = $tampered_journal->record_database_fact( $request );
$original_case_hash    = $tampered->cases[0]['case_fingerprint'];
$tampered->cases[0]['case_fingerprint'] = str_repeat( 'f', 64 );
retention_journal_same( 'conflict', $tampered_journal->record_database_fact( $request )['state'], 'Tampered case fails closed.' );
$tampered->cases[0]['case_fingerprint'] = $original_case_hash;
$tampered->evidence[0]['fact_kind'] = 'connector_unavailable';
retention_journal_same( 'conflict', $tampered_journal->record_database_fact( $request )['state'], 'Tampered evidence fails closed.' );
retention_journal_same( 'source_disabled', $tampered_result['case']['fact_kind'], 'Tamper checks preserve the original result.' );

/* P3-06c.3 review intent is a distinct immutable append/replay arm. */
$review_database = new Retention_Journal_Fake_WPDB();
$review_database->row = retention_journal_base_row();
$review_journal = retention_journal_new( $review_database );
$review_fact = $review_journal->record_database_fact( retention_journal_request( $review_database->row ) );
$review_intent = retention_journal_review_intent( $review_database->row, $review_database->evidence[0]['evidence_fingerprint'] );
$review_writes_before = $review_database->writes;
$invalid_review = $review_intent;
$invalid_review['disposition'] = 'delete';
$invalid_result = $review_journal->append_review_intent( $invalid_review );
retention_journal_same( array( 'failed', 'invalid_request' ), array( $invalid_result['state'], $invalid_result['reason_code'] ), 'Invalid review intent fails before database activity.' );
retention_journal_same( $review_writes_before, $review_database->writes, 'Invalid review intent is write-free.' );
$unready_review_result = retention_journal_new( $review_database, static function (): array { return array(); } )->append_review_intent( $review_intent );
retention_journal_same( array( 'unavailable', 'not_ready' ), array( $unready_review_result['state'], $unready_review_result['reason_code'] ), 'Review append preserves the distinct not-ready result arm.' );
retention_journal_assert( Free_Library_Source_Retention_Journal_Contract::valid_review_result( $unready_review_result ), 'Not-ready review result uses the review envelope.' );
$review_binding_snapshot = $review_database->row;
$review_case_snapshot = $review_database->cases;
$review_evidence_snapshot = $review_database->evidence;
$review_result = $review_journal->append_review_intent( $review_intent );
retention_journal_same( array( 'ok', 'accepted' ), array( $review_result['state'], $review_result['reason_code'] ), 'Valid review intent appends.' );
retention_journal_assert( Free_Library_Source_Retention_Journal_Contract::valid_review_result( $review_result ), 'Review append returns the exact review result contract.' );
retention_journal_same( 1, count( $review_database->reviews ), 'Review append creates one immutable row.' );
retention_journal_same( array( 'id', 'case_id', 'evidence_id', 'binding_uuid', 'binding_revision', 'binding_fingerprint', 'evidence_fingerprint', 'disposition', 'actor_id', 'review_intent_fingerprint', 'created_at' ), array_keys( $review_database->reviews[0] ), 'Review row retains exact schema material.' );
retention_journal_same( $review_binding_snapshot, $review_database->row, 'Accepted review does not mutate the binding/source/object snapshot.' );
retention_journal_same( $review_case_snapshot, $review_database->cases, 'Accepted review does not mutate the lifelong case.' );
retention_journal_same( $review_evidence_snapshot, $review_database->evidence, 'Accepted review does not mutate immutable evidence.' );
retention_journal_same( $review_result, $review_journal->append_review_intent( $review_intent ), 'Exact review replay is redacted-identical.' );
retention_journal_same( 3, $review_database->writes, 'Exact review replay is zero-write.' );
retention_journal_same( $review_binding_snapshot, $review_database->row, 'Review replay does not mutate the binding/source/object snapshot.' );
retention_journal_same( $review_case_snapshot, $review_database->cases, 'Review replay does not mutate the lifelong case.' );
retention_journal_same( $review_evidence_snapshot, $review_database->evidence, 'Review replay does not mutate immutable evidence.' );
foreach ( array( 'acknowledge_unavailable', 'quarantine_binding' ) as $disposition ) {
	$distinct = $review_journal->append_review_intent( retention_journal_review_intent( $review_database->row, $review_intent['evidence_fingerprint'], $disposition ) );
	retention_journal_same( array( 'ok', 'accepted' ), array( $distinct['state'], $distinct['reason_code'] ), "Review disposition {$disposition} appends independently." );
}
$actor_distinct = $review_journal->append_review_intent( retention_journal_review_intent( $review_database->row, $review_intent['evidence_fingerprint'], 'retain', 18 ) );
retention_journal_same( array( 'ok', 'accepted' ), array( $actor_distinct['state'], $actor_distinct['reason_code'] ), 'Changed actor appends a distinct review.' );
retention_journal_same( 4, count( $review_database->reviews ), 'Multiple actor/disposition reviews remain immutable and distinct.' );

$review_insert_retry = new Retention_Journal_Fake_WPDB();
$review_insert_retry->row = retention_journal_base_row();
$review_insert_retry_journal = retention_journal_new( $review_insert_retry );
$review_insert_retry_journal->record_database_fact( retention_journal_request( $review_insert_retry->row ) );
$review_insert_retry->fail_review_insert = 1;
$review_insert_retry_result = $review_insert_retry_journal->append_review_intent( retention_journal_review_intent( $review_insert_retry->row, $review_insert_retry->evidence[0]['evidence_fingerprint'] ) );
retention_journal_same( 'ok', $review_insert_retry_result['state'], 'Ambiguous review insert retries through the review path only.' );
retention_journal_same( 1, count( $review_insert_retry->reviews ), 'Review insert retry leaves one canonical row.' );
retention_journal_same( 3, $review_insert_retry->lock_attempts, 'Review insert retry reacquires exactly one fresh advisory lock.' );

$review_commit_retry = new Retention_Journal_Fake_WPDB();
$review_commit_retry->row = retention_journal_base_row();
$review_commit_retry_journal = retention_journal_new( $review_commit_retry );
$review_commit_retry_journal->record_database_fact( retention_journal_request( $review_commit_retry->row ) );
$review_commit_retry->fail_commit = 1;
$review_commit_retry->durable_commit_failure = true;
$review_commit_retry_result = $review_commit_retry_journal->append_review_intent( retention_journal_review_intent( $review_commit_retry->row, $review_commit_retry->evidence[0]['evidence_fingerprint'] ) );
retention_journal_same( 'ok', $review_commit_retry_result['state'], 'Durable ambiguous review commit recovers by exact replay.' );
retention_journal_same( 1, count( $review_commit_retry->reviews ), 'Durable review commit replay remains one row.' );

$review_terminal = new Retention_Journal_Fake_WPDB();
$review_terminal->row = retention_journal_base_row();
$review_terminal_journal = retention_journal_new( $review_terminal );
$review_terminal_journal->record_database_fact( retention_journal_request( $review_terminal->row ) );
$review_terminal->fail_review_insert = 2;
$review_terminal_result = $review_terminal_journal->append_review_intent( retention_journal_review_intent( $review_terminal->row, $review_terminal->evidence[0]['evidence_fingerprint'] ) );
retention_journal_same( array( 'unavailable', 'transient_failure' ), array( $review_terminal_result['state'], $review_terminal_result['reason_code'] ), 'Repeated ambiguous review insert failures terminate finitely.' );
retention_journal_same( 0, count( $review_terminal->reviews ), 'Terminal review insert failure leaves no partial row.' );

$review_missing_case = new Retention_Journal_Fake_WPDB();
$review_missing_case->row = retention_journal_base_row();
$review_missing_case->evidence = array();
$missing_review_result = retention_journal_new( $review_missing_case )->append_review_intent( $review_intent );
retention_journal_same( array( 'failed', 'not_found' ), array( $missing_review_result['state'], $missing_review_result['reason_code'] ), 'Missing case is not found before evidence lookup.' );
$missing_evidence_fixture = retention_journal_review_fixture();
$missing_evidence_database = $missing_evidence_fixture[0];
$missing_evidence_database->evidence = array();
$missing_evidence_result = $missing_evidence_fixture[1]->append_review_intent( $missing_evidence_fixture[2] );
retention_journal_same( array( 'failed', 'not_found' ), array( $missing_evidence_result['state'], $missing_evidence_result['reason_code'] ), 'Missing evidence is distinct from a missing case.' );

$case_mutations = array(
	'case_fingerprint'             => str_repeat( 'f', 64 ),
	'source_object_uuid'           => '123e4567-e89b-42d3-a456-426614174099',
	'quarantine_review_fingerprint' => str_repeat( 'a', 64 ),
	'lifecycle_state'              => 'closed',
);
foreach ( $case_mutations as $field => $value ) {
	$fixture = retention_journal_review_fixture();
	$fixture[0]->cases[0][ $field ] = $value;
	$writes = $fixture[0]->writes;
	$result = $fixture[1]->append_review_intent( $fixture[2] );
	retention_journal_same( array( 'conflict', 'conflict' ), array( $result['state'], $result['reason_code'] ), "Tampered case {$field} fails closed." );
	retention_journal_same( $writes, $fixture[0]->writes, "Tampered case {$field} is write-free." );
}

$evidence_mutations = array(
	'case_id'                            => 99,
	'binding_uuid'                       => '123e4567-e89b-42d3-a456-426614174099',
	'source_object_uuid'                 => '123e4567-e89b-42d3-a456-426614174099',
	'binding_revision'                   => 9,
	'binding_fingerprint'                => str_repeat( 'f', 64 ),
	'source_configuration_generation'    => 9,
	'source_object_observation_revision' => 4,
	'fact_kind'                          => 'connector_unavailable',
	'created_at'                         => 'not-a-timestamp',
);
foreach ( $evidence_mutations as $field => $value ) {
	$fixture = retention_journal_review_fixture();
	$fixture[0]->evidence[0][ $field ] = $value;
	$writes = $fixture[0]->writes;
	$result = $fixture[1]->append_review_intent( $fixture[2] );
	retention_journal_same( array( 'conflict', 'conflict' ), array( $result['state'], $result['reason_code'] ), "Tampered evidence {$field} fails closed." );
	retention_journal_same( $writes, $fixture[0]->writes, "Tampered evidence {$field} is write-free." );
}

$binding_mutations = array(
	'binding_uuid'                    => '123e4567-e89b-42d3-a456-426614174099',
	'binding_revision'                => 9,
	'binding_fingerprint'             => str_repeat( 'f', 64 ),
	'source_object_uuid'              => '123e4567-e89b-42d3-a456-426614174099',
	'source_configuration_generation' => 9,
	'observation_revision'             => 4,
	'object_uuid'                     => '123e4567-e89b-42d3-a456-426614174099',
);
foreach ( $binding_mutations as $field => $value ) {
	$fixture = retention_journal_review_fixture();
	$fixture[0]->row[ $field ] = $value;
	$writes = $fixture[0]->writes;
	$result = $fixture[1]->append_review_intent( $fixture[2] );
	retention_journal_same( array( 'conflict', 'conflict' ), array( $result['state'], $result['reason_code'] ), "Current binding/object {$field} drift fails closed." );
	retention_journal_same( $writes, $fixture[0]->writes, "Current binding/object {$field} drift is write-free." );
}

$collision_mutations = array(
	'case_id'                   => 99,
	'evidence_id'               => 99,
	'binding_uuid'              => '123e4567-e89b-42d3-a456-426614174099',
	'binding_revision'          => 9,
	'binding_fingerprint'       => str_repeat( 'f', 64 ),
	'evidence_fingerprint'      => str_repeat( 'e', 64 ),
	'disposition'               => 'quarantine_binding',
	'actor_id'                  => 18,
	'created_at'                => 'not-a-timestamp',
);
foreach ( $collision_mutations as $field => $value ) {
	$fixture = retention_journal_review_fixture();
	$review = $fixture[1]->append_review_intent( $fixture[2] );
	retention_journal_same( 'ok', $review['state'], 'Review collision fixture appends before tampering.' );
	$fixture[0]->reviews[0][ $field ] = $value;
	$writes = $fixture[0]->writes;
	$result = $fixture[1]->append_review_intent( $fixture[2] );
	retention_journal_same( array( 'conflict', 'conflict' ), array( $result['state'], $result['reason_code'] ), "Altered review collision {$field} fails closed." );
	retention_journal_same( $writes, $fixture[0]->writes, "Altered review collision {$field} is write-free." );
}

$review_lock_fixture = retention_journal_review_fixture();
$review_lock_fixture[0]->lock_available = false;
$writes = $review_lock_fixture[0]->writes;
$result = $review_lock_fixture[1]->append_review_intent( $review_lock_fixture[2] );
retention_journal_same( array( 'unavailable', 'transient_failure' ), array( $result['state'], $result['reason_code'] ), 'Review advisory-lock failure is unavailable.' );
retention_journal_same( $writes, $review_lock_fixture[0]->writes, 'Review advisory-lock failure is write-free.' );

$review_session_fixture = retention_journal_review_fixture();
$review_session_fixture[0]->session_idle = false;
$writes = $review_session_fixture[0]->writes;
$result = $review_session_fixture[1]->append_review_intent( $review_session_fixture[2] );
retention_journal_same( array( 'unavailable', 'transient_failure' ), array( $result['state'], $result['reason_code'] ), 'Review non-idle session fails closed.' );
retention_journal_same( $writes, $review_session_fixture[0]->writes, 'Review non-idle session is write-free.' );

$review_read_fixture = retention_journal_review_fixture();
$review_read_fixture[0]->fail_read = true;
$writes = $review_read_fixture[0]->writes;
$result = $review_read_fixture[1]->append_review_intent( $review_read_fixture[2] );
retention_journal_same( array( 'unavailable', 'transient_failure' ), array( $result['state'], $result['reason_code'] ), 'Review read failure is unavailable.' );
retention_journal_same( $writes, $review_read_fixture[0]->writes, 'Review read failure is write-free.' );

$review_clock_fixture = retention_journal_review_fixture();
$review_clock_journal = retention_journal_new( $review_clock_fixture[0], 'retention_journal_ready', static function (): string { throw new RuntimeException( 'clock failure' ); } );
$writes = $review_clock_fixture[0]->writes;
$result = $review_clock_journal->append_review_intent( $review_clock_fixture[2] );
retention_journal_same( array( 'unavailable', 'transient_failure' ), array( $result['state'], $result['reason_code'] ), 'Review clock failure is unavailable.' );
retention_journal_same( $writes, $review_clock_fixture[0]->writes, 'Review clock failure is write-free.' );

$review_rollback_fixture = retention_journal_review_fixture();
$review_rollback_fixture[0]->fail_commit = 1;
$writes_before_commit_retry = $review_rollback_fixture[0]->writes;
$rollback_result = $review_rollback_fixture[1]->append_review_intent( $review_rollback_fixture[2] );
retention_journal_same( array( 'ok', 'accepted' ), array( $rollback_result['state'], $rollback_result['reason_code'] ), 'Non-durable review commit rollback retries exactly once.' );
retention_journal_same( $writes_before_commit_retry + 2, $review_rollback_fixture[0]->writes, 'Non-durable review commit retry writes one row after rollback.' );
retention_journal_same( 1, count( $review_rollback_fixture[0]->reviews ), 'Non-durable review commit retry leaves one row.' );

$review_commit_terminal_fixture = retention_journal_review_fixture();
$review_commit_terminal_fixture[0]->fail_commit = 2;
$writes_before_terminal = $review_commit_terminal_fixture[0]->writes;
$terminal_commit_result = $review_commit_terminal_fixture[1]->append_review_intent( $review_commit_terminal_fixture[2] );
retention_journal_same( array( 'unavailable', 'transient_failure' ), array( $terminal_commit_result['state'], $terminal_commit_result['reason_code'] ), 'Repeated review commit ambiguity terminates finitely.' );
retention_journal_same( $writes_before_terminal + 2, $review_commit_terminal_fixture[0]->writes, 'Terminal review commit ambiguity performs only bounded attempted inserts.' );
retention_journal_same( 0, count( $review_commit_terminal_fixture[0]->reviews ), 'Terminal review commit rollback leaves no durable review.' );

/* P3-06c.2 local-stat authority/finalization stays detached from the c.1
 * database-only entry point. */
$local_database = new Retention_Journal_Fake_WPDB();
$local_database->row = retention_journal_base_row();
$local_database->row['enabled'] = 1;
$local_database->row['readiness_state'] = 'ready';
$local_proof = Free_Library_Direct_Source_Delivery_Proof_Contract::materialize_proof(
	array(
		'proof_contract_version'             => 1,
		'binding_id'                         => $local_database->row['binding_uuid'],
		'binding_revision'                   => $local_database->row['binding_revision'],
		'binding_fingerprint'                => $local_database->row['binding_fingerprint'],
		'source_object_id'                   => $local_database->row['object_uuid'],
		'source_configuration_generation'    => 7,
		'source_object_observation_revision' => 3,
		'expected_size_bytes'                => 55,
		'expected_etag_fingerprint'          => str_repeat( 'a', 64 ),
		'admission_fingerprint'              => str_repeat( 'c', 64 ),
		'created_by'                         => 4,
	)
);
retention_journal_assert( is_array( $local_proof ), 'Exact local proof fixture materializes.' );
$local_database->row['proof_id']                   = 17;
$local_database->row['proof_binding_uuid']         = $local_proof['binding_id'];
$local_database->row['proof_contract_version']     = $local_proof['proof_contract_version'];
$local_database->row['proof_binding_revision']     = $local_proof['binding_revision'];
$local_database->row['proof_binding_fingerprint']  = $local_proof['binding_fingerprint'];
$local_database->row['proof_source_object_uuid']   = $local_proof['source_object_id'];
$local_database->row['proof_generation']            = $local_proof['source_configuration_generation'];
$local_database->row['proof_observation_revision']  = $local_proof['source_object_observation_revision'];
$local_database->row['expected_size_bytes']         = $local_proof['expected_size_bytes'];
$local_database->row['expected_etag_fingerprint']   = $local_proof['expected_etag_fingerprint'];
$local_database->row['admission_fingerprint']       = $local_proof['admission_fingerprint'];
$local_database->row['proof_fingerprint']           = $local_proof['proof_fingerprint'];
$local_database->row['created_by']                  = $local_proof['created_by'];
$local_database->row['proof_created_at']            = '2026-08-29 11:00:00';
$local_request = retention_journal_request( $local_database->row );
$local_journal = retention_journal_new( $local_database );
$authority_result = $local_journal->load_local_stat_authority( $local_request );
retention_journal_same( 'ok', $authority_result['state'], 'Healthy relation exposes detached authority.' );
retention_journal_assert( is_array( $authority_result['authority'] ) && null === $authority_result['fact'], 'Authority arm is distinct from database fact arm.' );
retention_journal_same( 0, $local_database->writes, 'Authority load performs no writes.' );
retention_journal_same( 0, $local_database->lock_balance, 'Authority load releases its lock before returning.' );
$authority = $authority_result['authority'];
$not_found_receipt = Free_Library_Source_Retention_Local_Stat_Contract::materialize_receipt(
	array(
		'schema_version'                  => 1,
		'binding_ref'                     => $local_request['binding_ref'],
		'authority_fingerprint'           => $authority['authority_fingerprint'],
		'source_uuid'                     => $authority['source_uuid'],
		'source_type'                     => $authority['source_type'],
		'source_configuration_generation' => $authority['source_configuration_generation'],
		'source_object_id'                => $authority['source_object_id'],
		'source_object_observation_revision' => $authority['source_object_observation_revision'],
		'admission_fingerprint'           => $authority['admission_fingerprint'],
		'stat_outcome'                    => 'not_found',
		'observed_size_bytes'              => null,
		'observed_etag_fingerprint'       => null,
	)
);
retention_journal_assert( is_array( $not_found_receipt ), 'Provider not-found receipt materializes.' );

$disabled_drift = new Retention_Journal_Fake_WPDB();
$disabled_drift->row = $local_database->row;
$disabled_journal = retention_journal_new( $disabled_drift );
retention_journal_same( 'ok', $disabled_journal->load_local_stat_authority( $local_request )['state'], 'Disablement-drift fixture first loads healthy authority.' );
$disabled_drift->row['enabled'] = 0;
$disabled_drift->row['readiness_state'] = 'disabled';
retention_journal_same( 'conflict', $disabled_journal->finalize_local_stat_fact( $not_found_receipt )['state'], 'Source disablement after authority load is write-free drift.' );
retention_journal_same( 0, $disabled_drift->writes, 'Disablement drift appends no evidence.' );

$absent_drift = new Retention_Journal_Fake_WPDB();
$absent_drift->row = $local_database->row;
$absent_journal = retention_journal_new( $absent_drift );
retention_journal_same( 'ok', $absent_journal->load_local_stat_authority( $local_request )['state'], 'Removal-drift fixture first loads healthy authority.' );
$absent_drift->row['source_id_row'] = null;
retention_journal_same( 'conflict', $absent_journal->finalize_local_stat_fact( $not_found_receipt )['state'], 'Source removal after authority load is write-free drift.' );
retention_journal_same( 0, $absent_drift->writes, 'Removal drift appends no evidence.' );

$provider_result = $local_journal->finalize_local_stat_fact( $not_found_receipt );
retention_journal_same( array( 'ok', 'object_not_found' ), array( $provider_result['state'], $provider_result['case']['fact_kind'] ), 'Provider absence is server-derived.' );
retention_journal_same( 2, $local_database->writes, 'Provider fact creates the shared case and evidence.' );
retention_journal_same( 0, $local_database->lock_balance, 'Provider finalization releases its lock.' );
$provider_review_intent = retention_journal_review_intent( $local_database->row, $provider_result['case']['evidence_fingerprint'], 'acknowledge_unavailable', 17 );
$local_database->row['source_type'] = 'malformed-after-provider-fact';
$local_database->row['config_source_type'] = 'malformed-after-provider-fact';
$provider_review = $local_journal->append_review_intent( $provider_review_intent );
retention_journal_same( array( 'ok', 'accepted' ), array( $provider_review['state'], $provider_review['reason_code'] ), 'Persisted provider-derived evidence can be reviewed without reclassification or provider I/O.' );
$local_database->row['source_type'] = 'local_mount';
$local_database->row['config_source_type'] = 'local_mount';
retention_journal_same( $provider_result, $local_journal->finalize_local_stat_fact( $not_found_receipt ), 'Provider replay is redacted-identical.' );
retention_journal_same( 3, $local_database->writes, 'Provider replay is zero-write.' );
$match_receipt = $not_found_receipt;
$match_receipt['stat_outcome'] = 'observed';
$match_receipt['observed_size_bytes'] = 55;
$match_receipt['observed_etag_fingerprint'] = str_repeat( 'a', 64 );
$match_receipt = Free_Library_Source_Retention_Local_Stat_Contract::materialize_receipt( array_filter( $match_receipt, static function ( $key ) { return 'receipt_fingerprint' !== $key; }, ARRAY_FILTER_USE_KEY ) );
retention_journal_same( 'no_fact', $local_journal->finalize_local_stat_fact( $match_receipt )['reason_code'], 'Exact observed stat is a no-fact result.' );
retention_journal_same( 3, $local_database->writes, 'Exact observed stat appends nothing.' );
$local_database->row['enabled'] = 0;
$local_database->row['readiness_state'] = 'disabled';
$database_fact_arm = $local_journal->load_local_stat_authority( $local_request );
retention_journal_same( 'source_disabled', $database_fact_arm['fact']['case']['fact_kind'], 'Database precedence is returned in the fact arm.' );
$proofless = new Retention_Journal_Fake_WPDB();
$proofless->row = retention_journal_base_row();
$proofless->row['enabled'] = 1;
$proofless->row['readiness_state'] = 'ready';
retention_journal_same( 'conflict', retention_journal_new( $proofless )->load_local_stat_authority( retention_journal_request( $proofless->row ) )['state'], 'Missing proof refuses authority.' );
retention_journal_same( 0, $proofless->writes, 'Missing proof is write-free.' );
$provider_retry = new Retention_Journal_Fake_WPDB();
$provider_retry->row = $local_database->row;
$provider_retry->row['enabled'] = 1;
$provider_retry->row['readiness_state'] = 'ready';
$provider_retry->fail_evidence_insert = 1;
$provider_retry_result = retention_journal_new( $provider_retry )->finalize_local_stat_fact( $not_found_receipt );
retention_journal_same( 'object_not_found', $provider_retry_result['case']['fact_kind'], 'Provider evidence-insert ambiguity retries through finalization.' );
retention_journal_same( 2, $provider_retry->lock_attempts, 'Provider evidence retry acquires a fresh lock.' );
retention_journal_same( 1, count( $provider_retry->cases ), 'Provider evidence retry leaves one case.' );
retention_journal_same( 1, count( $provider_retry->evidence ), 'Provider evidence retry leaves one evidence row.' );

/** @return array{0:Retention_Journal_Fake_WPDB,1:Free_Library_Source_Retention_Journal,2:array<string,mixed>} */
function retention_journal_attach_current_proof( Retention_Journal_Fake_WPDB $database ): void {
	$proof = Free_Library_Direct_Source_Delivery_Proof_Contract::materialize_proof(
		array(
			'proof_contract_version'             => 1,
			'binding_id'                         => $database->row['binding_uuid'],
			'binding_revision'                   => $database->row['binding_revision'],
			'binding_fingerprint'                => $database->row['binding_fingerprint'],
			'source_object_id'                   => $database->row['object_uuid'],
			'source_configuration_generation'    => $database->row['source_configuration_generation'],
			'source_object_observation_revision' => $database->row['observation_revision'],
			'expected_size_bytes'                => $database->row['size_bytes'],
			'expected_etag_fingerprint'          => $database->row['etag_fingerprint'],
			'admission_fingerprint'              => str_repeat( 'c', 64 ),
			'created_by'                         => 4,
		)
	);
	retention_journal_assert( is_array( $proof ), 'Current direct proof fixture materializes.' );
	$database->row['proof_id'] = 17;
	$database->row['proof_binding_uuid'] = $proof['binding_id'];
	$database->row['proof_contract_version'] = $proof['proof_contract_version'];
	$database->row['proof_binding_revision'] = $proof['binding_revision'];
	$database->row['proof_binding_fingerprint'] = $proof['binding_fingerprint'];
	$database->row['proof_source_object_uuid'] = $proof['source_object_id'];
	$database->row['proof_generation'] = $proof['source_configuration_generation'];
	$database->row['proof_observation_revision'] = $proof['source_object_observation_revision'];
	$database->row['expected_size_bytes'] = $proof['expected_size_bytes'];
	$database->row['expected_etag_fingerprint'] = $proof['expected_etag_fingerprint'];
	$database->row['admission_fingerprint'] = $proof['admission_fingerprint'];
	$database->row['proof_fingerprint'] = $proof['proof_fingerprint'];
	$database->row['created_by'] = $proof['created_by'];
	$database->row['proof_created_at'] = '2026-08-29 11:00:00';
}

/** @return array{0:Retention_Journal_Fake_WPDB,1:Free_Library_Source_Retention_Journal,2:array<string,mixed>} */
function retention_journal_quarantine_fixture( $policy = null, $confirmation = null ): array {
	$database = new Retention_Journal_Fake_WPDB(); $database->row = retention_journal_base_row();
	retention_journal_attach_current_proof( $database );
	$journal = retention_journal_new( $database, 'retention_journal_ready', null, $policy, $confirmation );
	$fact = $journal->record_database_fact( retention_journal_request( $database->row ) );
	$intent = retention_journal_review_intent( $database->row, $fact['case']['evidence_fingerprint'], 'quarantine_binding', 17 );
	retention_journal_same( 'ok', $journal->append_review_intent( $intent )['state'], 'Quarantine fixture stores reviewed exact intent.' );
	return array( $database, $journal, array( 'schema_version'=>1, 'binding_ref'=>retention_journal_request($database->row)['binding_ref'], 'review_intent_fingerprint'=>Free_Library_Source_Retention_Review_Contract::review_intent_fingerprint($intent), 'actor'=>19, 'confirmation_ref'=>'source_retention_confirmation_v1_123e4567-e89b-42d3-a456-426614174004' ) );
}

/** @param array<string,mixed> $authority @return array<string,mixed> */
function retention_journal_local_receipt( array $authority, string $outcome, ?int $size = null, ?string $etag = null ): array {
	$material = array();
	foreach ( Free_Library_Source_Retention_Local_Stat_Contract::receipt_material_keys() as $key ) {
		if ( 'stat_outcome' === $key ) { $material[ $key ] = $outcome; }
		elseif ( 'observed_size_bytes' === $key ) { $material[ $key ] = $size; }
		elseif ( 'observed_etag_fingerprint' === $key ) { $material[ $key ] = $etag; }
		else { $material[ $key ] = $authority[ $key ]; }
	}
	$receipt = Free_Library_Source_Retention_Local_Stat_Contract::materialize_receipt( $material );
	retention_journal_assert( is_array( $receipt ), 'Local-stat receipt fixture materializes.' );
	return $receipt;
}

/** @param array<string,mixed> $authority @return array<string,mixed> */
function retention_journal_quarantine_receipt( array $authority, string $outcome, ?int $size = null, ?string $etag = null ): array {
	$material = array();
	foreach ( Free_Library_Source_Retention_Quarantine_Contract::receipt_material_keys() as $key ) {
		if ( 'stat_outcome' === $key ) { $material[ $key ] = $outcome; }
		elseif ( 'observed_size_bytes' === $key ) { $material[ $key ] = $size; }
		elseif ( 'observed_etag_fingerprint' === $key ) { $material[ $key ] = $etag; }
		else { $material[ $key ] = $authority[ $key ]; }
	}
	$receipt = Free_Library_Source_Retention_Quarantine_Contract::materialize_receipt( $material );
	retention_journal_assert( is_array( $receipt ), 'Action-bound quarantine receipt fixture materializes.' );
	return $receipt;
}

/**
 * @return array{0:Retention_Journal_Fake_WPDB,1:Free_Library_Source_Retention_Journal,2:array<string,mixed>,3:array<string,mixed>}
 */
function retention_journal_provider_quarantine_fixture( string $fact_kind, $policy, $confirmation ): array {
	$database = new Retention_Journal_Fake_WPDB();
	$database->row = retention_journal_base_row();
	$database->row['enabled'] = 1;
	$database->row['readiness_state'] = 'ready';
	$proof = Free_Library_Direct_Source_Delivery_Proof_Contract::materialize_proof(
		array(
			'proof_contract_version'             => 1,
			'binding_id'                         => $database->row['binding_uuid'],
			'binding_revision'                   => $database->row['binding_revision'],
			'binding_fingerprint'                => $database->row['binding_fingerprint'],
			'source_object_id'                   => $database->row['object_uuid'],
			'source_configuration_generation'    => 7,
			'source_object_observation_revision' => $database->row['observation_revision'],
			'expected_size_bytes'                => $database->row['size_bytes'],
			'expected_etag_fingerprint'          => $database->row['etag_fingerprint'],
			'admission_fingerprint'              => str_repeat( 'c', 64 ),
			'created_by'                         => 4,
		)
	);
	retention_journal_assert( is_array( $proof ), 'Provider quarantine proof fixture materializes.' );
	$database->row['proof_id'] = 17;
	$database->row['proof_binding_uuid'] = $proof['binding_id'];
	$database->row['proof_contract_version'] = $proof['proof_contract_version'];
	$database->row['proof_binding_revision'] = $proof['binding_revision'];
	$database->row['proof_binding_fingerprint'] = $proof['binding_fingerprint'];
	$database->row['proof_source_object_uuid'] = $proof['source_object_id'];
	$database->row['proof_generation'] = $proof['source_configuration_generation'];
	$database->row['proof_observation_revision'] = $proof['source_object_observation_revision'];
	$database->row['expected_size_bytes'] = $proof['expected_size_bytes'];
	$database->row['expected_etag_fingerprint'] = $proof['expected_etag_fingerprint'];
	$database->row['admission_fingerprint'] = $proof['admission_fingerprint'];
	$database->row['proof_fingerprint'] = $proof['proof_fingerprint'];
	$database->row['created_by'] = $proof['created_by'];
	$database->row['proof_created_at'] = '2026-08-29 11:00:00';
	$journal = retention_journal_new( $database, 'retention_journal_ready', null, $policy, $confirmation );
	$request = retention_journal_request( $database->row );
	$local_authority_result = $journal->load_local_stat_authority( $request );
	retention_journal_same( 'ok', $local_authority_result['state'], 'Provider quarantine fixture loads P3-06c authority.' );
	$outcome = 'object_not_found' === $fact_kind ? 'not_found' : ( 'connector_unavailable' === $fact_kind ? 'unavailable' : 'observed' );
	$size = 'observed' === $outcome ? $database->row['size_bytes'] + 1 : null;
	$etag = 'observed' === $outcome ? str_repeat( 'd', 64 ) : null;
	$fact = $journal->finalize_local_stat_fact( retention_journal_local_receipt( $local_authority_result['authority'], $outcome, $size, $etag ) );
	retention_journal_same( $fact_kind, $fact['case']['fact_kind'], 'Provider quarantine fixture stores the requested trusted fact.' );
	$intent = retention_journal_review_intent( $database->row, $fact['case']['evidence_fingerprint'], 'quarantine_binding', 17 );
	retention_journal_same( 'ok', $journal->append_review_intent( $intent )['state'], 'Provider quarantine fixture stores its exact review.' );
	$command = array( 'schema_version'=>1, 'binding_ref'=>$request['binding_ref'], 'review_intent_fingerprint'=>Free_Library_Source_Retention_Review_Contract::review_intent_fingerprint($intent), 'actor'=>19, 'confirmation_ref'=>'source_retention_confirmation_v1_123e4567-e89b-42d3-a456-426614174004' );
	$action_authority = $journal->load_quarantine_authority( $command );
	retention_journal_same( array( 'ok', 'local_stat' ), array( $action_authority['state'], $action_authority['mode'] ), 'Provider-reviewed fact requires a fresh action-bound stat.' );
	return array( $database, $journal, $command, $action_authority['authority'] );
}

$quarantine_database = new Retention_Journal_Fake_WPDB();
$quarantine_database->row = retention_journal_base_row();
retention_journal_attach_current_proof( $quarantine_database );
$quarantine_ref = 'source_retention_confirmation_v1_123e4567-e89b-42d3-a456-426614174004';
$policy_calls = 0; $confirmation_calls = 0;
$quarantine_policy = static function( int $actor, array $context ) use ( &$policy_calls ): array { ++$policy_calls; return Free_Library_Source_Retention_Quarantine_Contract::expected_policy( $context, $actor, true ); };
$quarantine_confirmation = static function( string $ref, int $actor, array $context, string $policy ) use ( &$confirmation_calls ): array { ++$confirmation_calls; return Free_Library_Source_Retention_Quarantine_Contract::expected_confirmation( $context, $actor, $ref, $policy ); };
$quarantine_journal = retention_journal_new( $quarantine_database, 'retention_journal_ready', null, $quarantine_policy, $quarantine_confirmation );
$quarantine_fact = $quarantine_journal->record_database_fact( retention_journal_request( $quarantine_database->row ) );
$quarantine_intent = retention_journal_review_intent( $quarantine_database->row, $quarantine_fact['case']['evidence_fingerprint'], 'quarantine_binding', 17 );
retention_journal_same( 'ok', $quarantine_journal->append_review_intent( $quarantine_intent )['state'], 'Quarantine fixture stores reviewed exact intent.' );
$quarantine_command = array( 'schema_version'=>1, 'binding_ref'=>retention_journal_request($quarantine_database->row)['binding_ref'], 'review_intent_fingerprint'=>Free_Library_Source_Retention_Review_Contract::review_intent_fingerprint($quarantine_intent), 'actor'=>19, 'confirmation_ref'=>$quarantine_ref );
$quarantine_authority = $quarantine_journal->load_quarantine_authority( $quarantine_command );
retention_journal_same( array('ok','database'), array($quarantine_authority['state'],$quarantine_authority['mode']), 'Current matching database evidence permits the database quarantine arm.' );
$quarantine_result = $quarantine_journal->finalize_quarantine( $quarantine_command );
retention_journal_same( array('ok','quarantined',3), array($quarantine_result['state'],$quarantine_database->row['state'],$quarantine_database->row['binding_revision']), 'Quarantine atomically advances the binding to its canonical state.' );
retention_journal_same( array('quarantined',2,$quarantine_command['review_intent_fingerprint']), array($quarantine_database->cases[0]['lifecycle_state'],$quarantine_database->cases[0]['revision'],$quarantine_database->cases[0]['quarantine_review_fingerprint']), 'Quarantine persists the exact linked case transition.' );
$quarantine_database->row['binding_created_by'] = (string) $quarantine_database->row['binding_created_by'];
$quarantine_database->row['binding_updated_by'] = (string) $quarantine_database->row['binding_updated_by'];
$writes_after_quarantine=$quarantine_database->writes; $calls_after_quarantine=array($policy_calls,$confirmation_calls);
retention_journal_same( $quarantine_result, $quarantine_journal->finalize_quarantine( $quarantine_command ), 'Completed quarantine replay normalizes real wpdb numeric strings and remains redacted-identical.' );
retention_journal_same( $writes_after_quarantine, $quarantine_database->writes, 'Completed quarantine replay is zero-write.' );
retention_journal_same( $calls_after_quarantine, array($policy_calls,$confirmation_calls), 'Completed quarantine replay never reuses expiring authorities.' );

list($missing_dependencies_db,$missing_dependencies_journal,$missing_dependencies_command)=retention_journal_quarantine_fixture();
retention_journal_same( array('unavailable','not_ready'), array($missing_dependencies_journal->finalize_quarantine($missing_dependencies_command)['state'],$missing_dependencies_journal->finalize_quarantine($missing_dependencies_command)['reason_code']), 'Open quarantine refuses absent policy or confirmation producers.' );

list($denied_policy_db,$denied_policy_journal,$denied_policy_command)=retention_journal_quarantine_fixture( static function(int $actor,array $context):array{return Free_Library_Source_Retention_Quarantine_Contract::expected_policy($context,$actor,false);}, $quarantine_confirmation );
$denied_policy_writes=$denied_policy_db->writes; retention_journal_same( array('failed','forbidden'), array($denied_policy_journal->finalize_quarantine($denied_policy_command)['state'],$denied_policy_journal->finalize_quarantine($denied_policy_command)['reason_code']), 'A valid policy denial is non-mutating forbidden.' ); retention_journal_same($denied_policy_writes,$denied_policy_db->writes,'Denied policy has no CAS writes.');

list($denied_confirmation_db,$denied_confirmation_journal,$denied_confirmation_command)=retention_journal_quarantine_fixture( $quarantine_policy, static function(string $ref,int $actor,array $context,string $policy):array{return Free_Library_Source_Retention_Quarantine_Contract::expected_confirmation($context,$actor,$ref,$policy,'expired');} );
$denied_confirmation_writes=$denied_confirmation_db->writes; retention_journal_same( array('failed','forbidden'), array($denied_confirmation_journal->finalize_quarantine($denied_confirmation_command)['state'],$denied_confirmation_journal->finalize_quarantine($denied_confirmation_command)['reason_code']), 'Expired confirmation is non-mutating forbidden.' ); retention_journal_same($denied_confirmation_writes,$denied_confirmation_db->writes,'Expired confirmation has no CAS writes.');

$missing_proof_db = new Retention_Journal_Fake_WPDB();
$missing_proof_db->row = retention_journal_base_row();
$missing_proof_journal = retention_journal_new( $missing_proof_db, 'retention_journal_ready', null, $quarantine_policy, $quarantine_confirmation );
$missing_proof_fact = $missing_proof_journal->record_database_fact( retention_journal_request( $missing_proof_db->row ) );
$missing_proof_intent = retention_journal_review_intent( $missing_proof_db->row, $missing_proof_fact['case']['evidence_fingerprint'], 'quarantine_binding', 17 );
retention_journal_same( 'ok', $missing_proof_journal->append_review_intent( $missing_proof_intent )['state'], 'Missing-proof action fixture may still retain and review its database fact.' );
$missing_proof_command = array( 'schema_version'=>1, 'binding_ref'=>retention_journal_request($missing_proof_db->row)['binding_ref'], 'review_intent_fingerprint'=>Free_Library_Source_Retention_Review_Contract::review_intent_fingerprint($missing_proof_intent), 'actor'=>19, 'confirmation_ref'=>$quarantine_ref );
$missing_proof_writes = $missing_proof_db->writes;
retention_journal_same( 'conflict', $missing_proof_journal->finalize_quarantine( $missing_proof_command )['state'], 'Quarantine requires the immutable direct-delivery proof even for a database-established fact.' );
retention_journal_same( $missing_proof_writes, $missing_proof_db->writes, 'Missing direct-delivery proof is an action-free conflict.' );

list($cas_db,$cas_journal,$cas_command)=retention_journal_quarantine_fixture( $quarantine_policy, $quarantine_confirmation ); $cas_db->fail_binding_update=1; $cas_writes=$cas_db->writes; retention_journal_same('conflict',$cas_journal->finalize_quarantine($cas_command)['state'],'Failed binding CAS rolls back rather than repairing.'); retention_journal_same($cas_writes,$cas_db->writes,'Failed binding CAS leaves no partial write.');

list( $case_cas_db, $case_cas_journal, $case_cas_command ) = retention_journal_quarantine_fixture( $quarantine_policy, $quarantine_confirmation );
$case_cas_db->fail_case_update = 1;
$case_cas_before = array( $case_cas_db->row, $case_cas_db->cases );
retention_journal_same( 'conflict', $case_cas_journal->finalize_quarantine( $case_cas_command )['state'], 'Failed case CAS rolls back the preceding binding update.' );
retention_journal_same( $case_cas_before, array( $case_cas_db->row, $case_cas_db->cases ), 'Failed case CAS leaves both durable rows byte-identical.' );

list( $readback_db, $readback_journal, $readback_command ) = retention_journal_quarantine_fixture( $quarantine_policy, $quarantine_confirmation );
$readback_db->tamper_case_readback = true;
$readback_before = array( $readback_db->row, $readback_db->cases );
retention_journal_same( 'conflict', $readback_journal->finalize_quarantine( $readback_command )['state'], 'A mismatched transition readback fails closed.' );
retention_journal_same( $readback_before, array( $readback_db->row, $readback_db->cases ), 'Readback mismatch rolls back the complete pair.' );

list( $nondurable_db, $nondurable_journal, $nondurable_command ) = retention_journal_quarantine_fixture( $quarantine_policy, $quarantine_confirmation );
$nondurable_db->fail_commit = 1;
$nondurable_result = $nondurable_journal->finalize_quarantine( $nondurable_command );
retention_journal_same( array( 'ok', 'quarantined', 3 ), array( $nondurable_result['state'], $nondurable_db->row['state'], $nondurable_db->row['binding_revision'] ), 'Non-durable commit ambiguity retries the complete transition once.' );

list( $durable_db, $durable_journal, $durable_command ) = retention_journal_quarantine_fixture( $quarantine_policy, $quarantine_confirmation );
$durable_db->fail_commit = 1;
$durable_db->durable_commit_failure = true;
$durable_result = $durable_journal->finalize_quarantine( $durable_command );
retention_journal_same( array( 'ok', 'quarantined', 3 ), array( $durable_result['state'], $durable_db->row['state'], $durable_db->row['binding_revision'] ), 'Durable commit ambiguity authenticates completed replay.' );
retention_journal_same( 2, $durable_db->lock_attempts - 2, 'Durable ambiguity performs one fresh action retry after fixture setup.' );

list( $malformed_policy_db, $malformed_policy_journal, $malformed_policy_command ) = retention_journal_quarantine_fixture(
	static function( int $actor, array $context ): array { $decision = Free_Library_Source_Retention_Quarantine_Contract::expected_policy( $context, $actor, true ); $decision['authority'] = 'wrong'; return $decision; },
	$quarantine_confirmation
);
$malformed_policy_writes = $malformed_policy_db->writes;
retention_journal_same( array( 'unavailable', 'transient_failure' ), array_values( array_intersect_key( $malformed_policy_journal->finalize_quarantine( $malformed_policy_command ), array( 'state'=>true, 'reason_code'=>true ) ) ), 'Malformed policy authority fails closed.' );
retention_journal_same( $malformed_policy_writes, $malformed_policy_db->writes, 'Malformed policy authority is write-free.' );

list( $throwing_confirmation_db, $throwing_confirmation_journal, $throwing_confirmation_command ) = retention_journal_quarantine_fixture(
	$quarantine_policy,
	static function(): array { throw new RuntimeException( 'confirmation unavailable' ); }
);
$throwing_confirmation_writes = $throwing_confirmation_db->writes;
$throwing_confirmation_result = $throwing_confirmation_journal->finalize_quarantine( $throwing_confirmation_command );
retention_journal_same( array( 'unavailable', 'transient_failure' ), array( $throwing_confirmation_result['state'], $throwing_confirmation_result['reason_code'] ), 'Throwing confirmation authority fails closed.' );
retention_journal_same( $throwing_confirmation_writes, $throwing_confirmation_db->writes, 'Throwing confirmation authority is write-free.' );

foreach ( array( 'object_not_found'=>'not_found', 'connector_unavailable'=>'unavailable', 'observation_conflict'=>'observed' ) as $provider_fact_kind => $provider_outcome ) {
	list( $provider_db, $provider_journal, $provider_command, $provider_authority ) = retention_journal_provider_quarantine_fixture( $provider_fact_kind, $quarantine_policy, $quarantine_confirmation );
	$provider_size = 'observed' === $provider_outcome ? $provider_authority['expected_size_bytes'] + 1 : null;
	$provider_etag = 'observed' === $provider_outcome ? str_repeat( 'd', 64 ) : null;
	$provider_action_result = $provider_journal->finalize_quarantine( $provider_command, retention_journal_quarantine_receipt( $provider_authority, $provider_outcome, $provider_size, $provider_etag ) );
	retention_journal_same( array( 'ok', 'quarantined', 3 ), array( $provider_action_result['state'], $provider_db->row['state'], $provider_db->row['binding_revision'] ), "Fresh {$provider_fact_kind} receipt may quarantine its exact reviewed binding." );
}

list( $matching_db, $matching_journal, $matching_command, $matching_authority ) = retention_journal_provider_quarantine_fixture( 'observation_conflict', $quarantine_policy, $quarantine_confirmation );
$matching_before = array( $matching_db->row, $matching_db->cases );
$matching_result = $matching_journal->finalize_quarantine( $matching_command, retention_journal_quarantine_receipt( $matching_authority, 'observed', $matching_authority['expected_size_bytes'], $matching_authority['expected_etag_fingerprint'] ) );
retention_journal_same( array( 'conflict', 'conflict' ), array( $matching_result['state'], $matching_result['reason_code'] ), 'An exact observed match disproves the reviewed provider fact.' );
retention_journal_same( $matching_before, array( $matching_db->row, $matching_db->cases ), 'Observed match refusal is write-free.' );

list( $receipt_drift_db, $receipt_drift_journal, $receipt_drift_command, $receipt_drift_authority ) = retention_journal_provider_quarantine_fixture( 'object_not_found', $quarantine_policy, $quarantine_confirmation );
$receipt_drift = retention_journal_quarantine_receipt( $receipt_drift_authority, 'not_found' );
$receipt_drift_material = array(); foreach ( Free_Library_Source_Retention_Quarantine_Contract::receipt_material_keys() as $key ) { $receipt_drift_material[ $key ] = $receipt_drift[ $key ]; }
$receipt_drift_material['actor'] = 20;
$receipt_drift = Free_Library_Source_Retention_Quarantine_Contract::materialize_receipt( $receipt_drift_material );
retention_journal_assert( is_array( $receipt_drift ), 'Drifted action receipt remains structurally valid.' );
$receipt_drift_writes = $receipt_drift_db->writes;
retention_journal_same( 'conflict', $receipt_drift_journal->finalize_quarantine( $receipt_drift_command, $receipt_drift )['state'], 'Action receipt actor drift conflicts.' );
retention_journal_same( $receipt_drift_writes, $receipt_drift_db->writes, 'Action receipt actor drift is write-free.' );

list( $database_drift_db, $database_drift_journal, $database_drift_command, $database_drift_authority ) = retention_journal_provider_quarantine_fixture( 'object_not_found', $quarantine_policy, $quarantine_confirmation );
$database_drift_db->row['enabled'] = 0;
$database_drift_db->row['readiness_state'] = 'disabled';
$database_drift_writes = $database_drift_db->writes;
retention_journal_same( 'conflict', $database_drift_journal->finalize_quarantine( $database_drift_command, retention_journal_quarantine_receipt( $database_drift_authority, 'not_found' ) )['state'], 'Database precedence drift after action authority conflicts.' );
retention_journal_same( $database_drift_writes, $database_drift_db->writes, 'Database precedence drift is write-free.' );

$corrupt_replay_db = $quarantine_database;
$corrupt_replay_db->cases[0]['quarantine_confirmation_fingerprint'] = str_repeat( 'f', 64 );
$corrupt_replay_journal = retention_journal_new( $corrupt_replay_db );
$corrupt_replay_writes = $corrupt_replay_db->writes;
retention_journal_same( 'conflict', $corrupt_replay_journal->finalize_quarantine( $quarantine_command )['state'], 'Malformed completed pair conflicts before absent authorities are considered.' );
retention_journal_same( $corrupt_replay_writes, $corrupt_replay_db->writes, 'Malformed completed pair is never repaired.' );

list( $proof_replay_db, $proof_replay_journal, $proof_replay_command ) = retention_journal_quarantine_fixture( $quarantine_policy, $quarantine_confirmation );
retention_journal_same( 'ok', $proof_replay_journal->finalize_quarantine( $proof_replay_command )['state'], 'Proof replay fixture completes quarantine.' );
$proof_replay_db->row['proof_fingerprint'] = str_repeat( 'f', 64 );
$proof_replay_writes = $proof_replay_db->writes;
retention_journal_same( 'conflict', retention_journal_new( $proof_replay_db )->finalize_quarantine( $proof_replay_command )['state'], 'Completed replay reauthenticates the immutable opening direct-delivery proof.' );
retention_journal_same( $proof_replay_writes, $proof_replay_db->writes, 'Altered replay proof is never repaired.' );

list( $audit_replay_db, $audit_replay_journal, $audit_replay_command ) = retention_journal_quarantine_fixture( $quarantine_policy, $quarantine_confirmation );
retention_journal_same( 'ok', $audit_replay_journal->finalize_quarantine( $audit_replay_command )['state'], 'Audit replay fixture completes quarantine.' );
$audit_replay_db->row['binding_created_by']++;
$audit_replay_writes = $audit_replay_db->writes;
retention_journal_same( 'conflict', retention_journal_new( $audit_replay_db )->finalize_quarantine( $audit_replay_command )['state'], 'Completed replay rejects a coherently valid but altered creation principal.' );
retention_journal_same( $audit_replay_writes, $audit_replay_db->writes, 'Altered creation audit is never repaired.' );

list( $timestamp_replay_db, $timestamp_replay_journal, $timestamp_replay_command ) = retention_journal_quarantine_fixture( $quarantine_policy, $quarantine_confirmation );
retention_journal_same( 'ok', $timestamp_replay_journal->finalize_quarantine( $timestamp_replay_command )['state'], 'Timestamp replay fixture completes quarantine.' );
$altered_action_at = '2026-09-01 12:00:00';
$timestamp_replay_db->row['binding_updated_at'] = $altered_action_at;
$timestamp_replay_db->cases[0]['updated_at'] = $altered_action_at;
$timestamp_replay_db->cases[0]['quarantined_at'] = $altered_action_at;
$timestamp_replay_writes = $timestamp_replay_db->writes;
retention_journal_same( 'conflict', retention_journal_new( $timestamp_replay_db )->finalize_quarantine( $timestamp_replay_command )['state'], 'Completed replay rejects coherently shifted binding and case action timestamps.' );
retention_journal_same( $timestamp_replay_writes, $timestamp_replay_db->writes, 'Altered action timestamp is never repaired.' );

$commit_fault_db = new Retention_Journal_Fake_WPDB();
$commit_fault_db->row = retention_journal_base_row();
$commit_fault_journal = retention_journal_new( $commit_fault_db );
$commit_fault_db->fail_commit = 1;
$commit_fault_db->rollback_mode = 'false';
$commit_fault_starts = $commit_fault_db->start_count;
$commit_fault_result = $commit_fault_journal->record_database_fact( retention_journal_request( $commit_fault_db->row ) );
retention_journal_same( 'rollback_unconfirmed', $commit_fault_result['reason_code'], 'A failed commit with an unconfirmed rollback reports rollback_unconfirmed.' );
retention_journal_same( 'unavailable', $commit_fault_result['state'], 'An unconfirmed rollback is an unavailable outcome.' );
$commit_fault_writes = $commit_fault_db->writes;
$commit_fault_refused = $commit_fault_journal->record_database_fact( retention_journal_request( $commit_fault_db->row ) );
retention_journal_same( $commit_fault_starts + 1, $commit_fault_db->start_count, 'After an unconfirmed rollback no further START TRANSACTION is issued.' );
retention_journal_same( $commit_fault_writes, $commit_fault_db->writes, 'After an unconfirmed rollback no further write is issued.' );
retention_journal_same( 'transient_failure', $commit_fault_refused['reason_code'], 'The refused operation reports its finite begin failure.' );

$throw_fault_db = new Retention_Journal_Fake_WPDB();
$throw_fault_db->row = retention_journal_base_row();
$throw_fault_journal = retention_journal_new( $throw_fault_db );
$throw_fault_db->fail_case_insert = 1;
$throw_fault_db->rollback_mode = 'throw';
$throw_fault_starts = $throw_fault_db->start_count;
$throw_fault_result = $throw_fault_journal->record_database_fact( retention_journal_request( $throw_fault_db->row ) );
retention_journal_same( 'rollback_unconfirmed', $throw_fault_result['reason_code'], 'A mid-operation write failure whose rollback throws reports rollback_unconfirmed.' );
retention_journal_same( 'unavailable', $throw_fault_result['state'], 'A throwing rollback is an unavailable outcome.' );
$throw_fault_writes = $throw_fault_db->writes;
$throw_fault_refused = $throw_fault_journal->record_database_fact( retention_journal_request( $throw_fault_db->row ) );
retention_journal_same( $throw_fault_starts + 1, $throw_fault_db->start_count, 'After a throwing rollback no further START TRANSACTION is issued.' );
retention_journal_same( $throw_fault_writes, $throw_fault_db->writes, 'After a throwing rollback no further write is issued.' );
retention_journal_same( 'transient_failure', $throw_fault_refused['reason_code'], 'The refused operation after a throw reports its finite begin failure.' );

echo "source-retention-journal: ok\n";
