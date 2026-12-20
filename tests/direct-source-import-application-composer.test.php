<?php
/**
 * Focused acceptance coverage for detached direct-source application
 * composition.  The fakes model only trusted in-process boundaries; no
 * WordPress runtime, source bytes, or database connection is involved.
 */
declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

require_once dirname( __DIR__ ) . '/free-library/includes/core/interface-free-library-catalogue-source.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-canonical-json.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-local-mount-allowlist.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-import-review-journal-contract.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-analysis-evidence-contract.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-import-review-authority-contract.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-import-application-contract.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-import-application-journal-contract.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-direct-source-admission-contract.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-import-direct-probe-authority-contract.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-direct-source-import-application-execution-contract.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-direct-source-registry.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-direct-source-import-application-composer.php';

function direct_source_composer_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function direct_source_composer_same( $expected, $actual, string $message ): void {
	direct_source_composer_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

function direct_source_composer_uuid( int $suffix ): string {
	return sprintf( '123e4567-e89b-42d3-a456-426614174%03d', $suffix );
}

function direct_source_composer_admission( array $overrides = array() ): array {
	$material = array(
		'schema_version'                  => 1,
		'source_uuid'                     => direct_source_composer_uuid( 0 ),
		'source_type'                     => 'local_mount',
		'source_configuration_generation' => 7,
		'ownership_model'                 => 'externally_owned',
		'retention_responsibility'        => 'operator_retained',
		'read_only'                       => true,
		'direct_delivery'                 => true,
		'library_delete_authority'        => false,
	);
	foreach ( $overrides as $key => $value ) {
		$material[ $key ] = $value;
	}
	$admission = Free_Library_Direct_Source_Admission_Contract::materialize_admission( $material );
	direct_source_composer_assert( is_array( $admission ), 'The admission fixture must materialize.' );
	return $admission;
}

function direct_source_composer_intent(): array {
	return array(
		'schema_version'         => 1,
		'review_ref'             => 'import_review_v1_' . direct_source_composer_uuid( 1 ),
		'review_revision'        => 1,
		'entry_fingerprint'      => str_repeat( 'a', 64 ),
		'target_item_id'         => 41,
		'target_item_version_id' => 42,
		'strategy'               => 'bind_source_object',
		'blob_store_alias'       => null,
		'actor'                  => 9,
	);
}

function direct_source_composer_application( string $lifecycle = 'prepared' ): array {
	$applied = 'applied' === $lifecycle;
	return array(
		'application_ref' => 'import_application_v1_' . direct_source_composer_uuid( 2 ),
		'revision'        => $applied ? 2 : 1,
		'lifecycle_state' => $lifecycle,
		'recovery_state'  => 'none',
		'strategy'        => 'bind_source_object',
		'created_at'      => '2026-08-28 12:00:00',
		'updated_at'      => $applied ? '2026-08-28 12:01:00' : '2026-08-28 12:00:00',
		'prepared_at'     => '2026-08-28 12:00:00',
		'blob_ready_at'   => null,
		'applied_at'      => $applied ? '2026-08-28 12:01:00' : null,
	);
}

function direct_source_composer_legacy_authority( array $admission ): array {
	return array(
		'review_id'                         => 1,
		'review_entry_id'                   => 2,
		'review_ref'                        => 'import_review_v1_' . direct_source_composer_uuid( 1 ),
		'review_revision'                   => 1,
		'review_snapshot_fingerprint'       => str_repeat( 'b', 64 ),
		'review_created_by'                 => 9,
		'scan_id'                           => 3,
		'source_id'                         => 4,
		'source_uuid'                       => $admission['source_uuid'],
		'source_configuration_generation'   => $admission['source_configuration_generation'],
		'scan_entry_id'                     => 5,
		'entry_fingerprint'                 => str_repeat( 'a', 64 ),
		'source_object_id'                  => 6,
		'source_object_uuid'                => direct_source_composer_uuid( 3 ),
		'source_object_observation_revision' => 3,
		'entry_evidence_fingerprint'        => str_repeat( 'c', 64 ),
		'analysis_id'                       => 7,
		'analysis_uuid'                     => direct_source_composer_uuid( 4 ),
		'analysis_evidence_fingerprint'     => str_repeat( 'd', 64 ),
		'analysis_contract_version'         => 1,
		'analysis_policy_fingerprint'       => str_repeat( 'e', 64 ),
		'analysis_state'                    => 'complete',
		'analysis_reason_code'              => 'accepted',
		'detected_media_type'               => 'application/pdf',
		'disposition'                       => 'eligible_for_import',
		'import_strategy'                   => 'bind_source_object',
		'entry_snapshot_fingerprint'        => str_repeat( 'f', 64 ),
	);
}

function direct_source_composer_probe( array $admission, ?array $overrides = null, ?array $application = null ): array {
	$authority = array_merge(
		direct_source_composer_legacy_authority( $admission ),
		array(
			'locator_ref'                => 'books/sample.pdf',
			'locator_fingerprint'        => hash( 'sha256', 'books/sample.pdf' ),
			'expected_size_bytes'        => 128,
			'expected_etag_fingerprint'  => str_repeat( '1', 64 ),
		)
	);
	if ( is_array( $overrides ) ) {
		foreach ( $overrides as $key => $value ) {
			$authority[ $key ] = $value;
		}
	}
	return array(
		'schema_version' => 1,
		'state'          => 'ok',
		'authority'      => array(
			'application'                     => $application ?? direct_source_composer_application(),
			'application_fingerprint'         => str_repeat( '0', 64 ),
			'scan_ref'                        => 'scan_v1_direct_composer',
			'entry_fingerprint'               => $authority['entry_fingerprint'],
			'source_uuid'                     => $authority['source_uuid'],
			'source_object_id'                => $authority['source_object_uuid'],
			'source_configuration_generation' => $authority['source_configuration_generation'],
			'source_object_observation_revision' => $authority['source_object_observation_revision'],
			'expected_size_bytes'              => $authority['expected_size_bytes'],
			'expected_etag_fingerprint'        => $authority['expected_etag_fingerprint'],
			'locator_ref'                      => $authority['locator_ref'],
			'locator_fingerprint'              => $authority['locator_fingerprint'],
		),
		'reason_code'    => 'accepted',
	);
}

function direct_source_composer_request( ?array $admission = null ): array {
	return array(
		'schema_version' => 1,
		'intent'         => direct_source_composer_intent(),
		'admission'      => $admission ?? direct_source_composer_admission(),
	);
}

final class Direct_Source_Composer_Test_Source implements Free_Library_Catalogue_Source {
	/** @var array<string,mixed> */
	public $stat_result;
	/** @var array<string,mixed> */
	public $stat_overrides = array();
	/** @var array<string,int> */
	public $calls = array( 'descriptor' => 0, 'capabilities' => 0, 'readiness' => 0, 'discover' => 0, 'stat' => 0, 'open_read' => 0 );

	public function __construct( ?array $stat_result = null ) {
		$this->stat_result = $stat_result;
	}

	public function descriptor(): array {
		++$this->calls['descriptor'];
		return array();
	}

	public function capabilities(): array {
		++$this->calls['capabilities'];
		return array();
	}

	public function readiness(): array {
		++$this->calls['readiness'];
		return array();
	}

	public function discover( array $discovery_cursor, int $bounded_limit ): array {
		++$this->calls['discover'];
		return array();
	}

	public function stat( array $source_object_ref ): array {
		++$this->calls['stat'];
		if ( null !== $this->stat_result ) {
			return $this->stat_result;
		}
		$result = array(
			'schema_version' => 1,
			'state'          => 'ok',
			'observation'    => array(
				'schema_version'    => 1,
				'source_object_ref' => $source_object_ref,
				'display_name'      => 'sample.pdf',
				'media_type'        => 'application/octet-stream',
				'size_bytes'        => 128,
				'modified_at'       => '2026-08-28 12:00:00',
				'etag_fingerprint'  => str_repeat( '1', 64 ),
				'checksum_fingerprint' => null,
			),
			'reason_code' => 'accepted',
		);
		foreach ( $this->stat_overrides as $key => $value ) {
			if ( array_key_exists( $key, $result['observation'] ) ) {
				$result['observation'][ $key ] = $value;
			}
		}
		return $result;
	}

	public function open_read( array $source_object_ref, array $delivery_access_context ): array {
		++$this->calls['open_read'];
		throw new RuntimeException( 'open_read is outside direct application composition.' );
	}
}

final class Direct_Source_Composer_Test_Registry {
	/** @var array<int,mixed> */
	public $responses;
	/** @var array<int,array<int,mixed>> */
	public $calls = array();

	public function __construct( array $responses ) {
		$this->responses = $responses;
	}

	public function resolve( $source_uuid, $source_type, $generation ): array {
		$this->calls[] = array( $source_uuid, $source_type, $generation );
		$response = array_shift( $this->responses );
		if ( $response instanceof Throwable ) {
			throw $response;
		}
		return is_array( $response ) ? $response : array();
	}
}

final class Direct_Source_Composer_Test_Journal {
	/** @var array<string,mixed> */
	public $prepare_result;
	/** @var array<string,mixed> */
	public $probe_result;
	/** @var array<string,mixed> */
	public $finalize_result;
	/** @var array<int,array<string,mixed>> */
	public $calls = array();

	public function __construct( array $prepare_result, array $probe_result, array $finalize_result ) {
		$this->prepare_result  = $prepare_result;
		$this->probe_result    = $probe_result;
		$this->finalize_result = $finalize_result;
	}

	public function prepare_direct( array $command, $actor ): array {
		$this->calls[] = array( 'method' => 'prepare_direct', 'command' => $command, 'actor' => $actor );
		return $this->prepare_result;
	}

	public function load_direct_probe_authority( array $command, $actor ): array {
		$this->calls[] = array( 'method' => 'load_direct_probe_authority', 'command' => $command, 'actor' => $actor );
		return $this->probe_result;
	}

	public function finalize_direct_binding( array $command, $actor ): array {
		$this->calls[] = array( 'method' => 'finalize_direct_binding', 'command' => $command, 'actor' => $actor );
		return $this->finalize_result;
	}
}

function direct_source_composer_registry_result( Direct_Source_Composer_Test_Source $source, array $admission ): array {
	return array(
		'state'                 => 'accepted',
		'reason'                => 'accepted',
		'source'                => $source,
		'admission'             => $admission,
		'admission_fingerprint' => $admission['admission_fingerprint'],
	);
}

function direct_source_composer_journal_success( array $application ): array {
	return array( 'schema_version' => 1, 'state' => 'ok', 'application' => $application, 'reason_code' => 'accepted' );
}

function direct_source_composer_journal_failure( string $state, string $reason, ?array $application = null ): array {
	return array( 'schema_version' => 1, 'state' => $state, 'application' => $application, 'reason_code' => $reason );
}

function direct_source_composer_probe_failure( string $state, string $reason ): array {
	return array( 'schema_version' => 1, 'state' => $state, 'authority' => null, 'reason_code' => $reason );
}

$admission = direct_source_composer_admission();
$application = direct_source_composer_application();
$applied_application = direct_source_composer_application( 'applied' );
$source = new Direct_Source_Composer_Test_Source();
$registry = new Direct_Source_Composer_Test_Registry(
	array(
		direct_source_composer_registry_result( $source, $admission ),
		direct_source_composer_registry_result( $source, $admission ),
	)
);
$journal = new Direct_Source_Composer_Test_Journal(
	direct_source_composer_journal_success( $application ),
	direct_source_composer_probe( $admission ),
	direct_source_composer_journal_success( $applied_application )
);
$composer = new Free_Library_Direct_Source_Import_Application_Composer( $registry, $journal );
$success = $composer->execute( direct_source_composer_request( $admission ), 9 );
direct_source_composer_same( 'ok', $success['state'], 'A direct source application succeeds after stat proof.' );
direct_source_composer_same( 'accepted', $success['reason_code'], 'A direct source success is accepted.' );
direct_source_composer_same( $applied_application, $success['application'], 'The composer returns the journal terminal descriptor.' );
direct_source_composer_same( 2, count( $registry->calls ), 'The registry is resolved before prepare and again before stat.' );
direct_source_composer_same( array( 'prepare_direct', 'load_direct_probe_authority', 'finalize_direct_binding' ), array_column( $journal->calls, 'method' ), 'The composer uses the journal in the exact order.' );
direct_source_composer_same( 1, $source->calls['stat'], 'The source is statted exactly once.' );
direct_source_composer_same( 0, $source->calls['open_read'], 'Direct application composition never opens source bytes.' );
direct_source_composer_assert( false === strpos( serialize( $success ), 'books/sample.pdf' ), 'The returned result never exposes the protected locator.' );
$final_receipt = $journal->calls[2]['command'];
direct_source_composer_same( array( 'schema_version', 'application_ref', 'expected_revision', 'source_uuid', 'source_object_id', 'source_configuration_generation', 'source_object_observation_revision', 'expected_size_bytes', 'expected_etag_fingerprint', 'admission' ), array_keys( $final_receipt ), 'Finalization receives the exact receipt envelope.' );
direct_source_composer_same( 128, $final_receipt['expected_size_bytes'], 'Finalization receives the stat-proved size.' );
direct_source_composer_same( str_repeat( '1', 64 ), $final_receipt['expected_etag_fingerprint'], 'Finalization receives the stat-proved ETag.' );
direct_source_composer_assert( false === strpos( serialize( $final_receipt ), 'locator_ref' ), 'Finalization receipt does not carry a locator.' );

/* An applied terminal label is insufficient by itself: the replay performs
 * the complete registry/probe/stat path and only then asks the journal to
 * authenticate the terminal replay. */
$replay_source = new Direct_Source_Composer_Test_Source();
$replay_registry = new Direct_Source_Composer_Test_Registry(
	array(
		direct_source_composer_registry_result( $replay_source, $admission ),
		direct_source_composer_registry_result( $replay_source, $admission ),
	)
);
$replay_journal = new Direct_Source_Composer_Test_Journal(
	direct_source_composer_journal_success( $applied_application ),
	direct_source_composer_probe( $admission, null, $applied_application ),
	direct_source_composer_journal_success( $applied_application )
);
$replay = new Free_Library_Direct_Source_Import_Application_Composer( $replay_registry, $replay_journal );
$replay_result = $replay->execute( direct_source_composer_request( $admission ), 9 );
direct_source_composer_same( 'ok', $replay_result['state'], 'An exact applied replay succeeds only after a fresh source stat.' );
direct_source_composer_same( 1, $replay_source->calls['stat'], 'An applied replay repeats source stat.' );
direct_source_composer_same( 0, $replay_source->calls['open_read'], 'An applied replay never opens source bytes.' );

/* Registry/admission drift after preparation closes the operation before any
 * source stat or terminal journal write. */
$drift_source = new Direct_Source_Composer_Test_Source();
$drift_admission = direct_source_composer_admission( array( 'source_configuration_generation' => 8 ) );
$drift_registry = new Direct_Source_Composer_Test_Registry(
	array(
		direct_source_composer_registry_result( $drift_source, $admission ),
		direct_source_composer_registry_result( $drift_source, $drift_admission ),
	)
);
$drift_journal = new Direct_Source_Composer_Test_Journal(
	direct_source_composer_journal_success( $application ),
	direct_source_composer_probe( $admission ),
	direct_source_composer_journal_success( $applied_application )
);
$drift = new Free_Library_Direct_Source_Import_Application_Composer( $drift_registry, $drift_journal );
$drift_result = $drift->execute( direct_source_composer_request( $admission ), 9 );
direct_source_composer_same( 'conflict', $drift_result['state'], 'Admission drift before stat is a conflict.' );
direct_source_composer_same( 0, $drift_source->calls['stat'], 'Admission drift prevents source stat.' );
direct_source_composer_same( 2, count( $drift_journal->calls ), 'Admission drift prevents finalization.' );

/* The source must match both reviewed size and ETag. */
foreach ( array( 'size_bytes' => 129, 'etag_fingerprint' => str_repeat( '2', 64 ) ) as $field => $value ) {
	$drift_source = new Direct_Source_Composer_Test_Source();
	$drift_source->stat_overrides = array( $field => $value );
	$drift_registry = new Direct_Source_Composer_Test_Registry(
		array(
			direct_source_composer_registry_result( $drift_source, $admission ),
			direct_source_composer_registry_result( $drift_source, $admission ),
		)
	);
	$drift_journal = new Direct_Source_Composer_Test_Journal(
		direct_source_composer_journal_success( $application ),
		direct_source_composer_probe( $admission ),
		direct_source_composer_journal_success( $applied_application )
	);
	$drift_composer = new Free_Library_Direct_Source_Import_Application_Composer( $drift_registry, $drift_journal );
	$drift_result = $drift_composer->execute( direct_source_composer_request( $admission ), 9 );
	direct_source_composer_same( 'conflict', $drift_result['state'], "Stat {$field} drift is a conflict." );
	direct_source_composer_same( 2, count( $drift_journal->calls ), "Stat {$field} drift prevents finalization." );
}

/* Malformed/unavailable registry results and source stat results remain finite
 * and redacted. */
$unavailable_registry = new Direct_Source_Composer_Test_Registry( array( array( 'state' => 'rejected', 'reason' => 'source_not_ready' ) ) );
$unavailable_journal = new Direct_Source_Composer_Test_Journal( array(), array(), array() );
$unavailable = new Free_Library_Direct_Source_Import_Application_Composer( $unavailable_registry, $unavailable_journal );
$unavailable_result = $unavailable->execute( direct_source_composer_request( $admission ), 9 );
direct_source_composer_same( 'unavailable', $unavailable_result['state'], 'An unready source is unavailable.' );
direct_source_composer_same( 'not_ready', $unavailable_result['reason_code'], 'An unready source has a finite reason.' );
direct_source_composer_same( 0, count( $unavailable_journal->calls ), 'An unavailable source prevents journal calls.' );

$malformed_registry = new Direct_Source_Composer_Test_Registry( array( array( 'state' => 'accepted', 'reason' => 'accepted' ) ) );
$malformed = new Free_Library_Direct_Source_Import_Application_Composer( $malformed_registry, $unavailable_journal );
direct_source_composer_same( 'unavailable', $malformed->execute( direct_source_composer_request( $admission ), 9 )['state'], 'A malformed registry result fails closed.' );

$stat_source = new Direct_Source_Composer_Test_Source( array( 'schema_version' => 1, 'state' => 'failed', 'observation' => null, 'reason_code' => 'not_found' ) );
$stat_registry = new Direct_Source_Composer_Test_Registry(
	array(
		direct_source_composer_registry_result( $stat_source, $admission ),
		direct_source_composer_registry_result( $stat_source, $admission ),
	)
);
$stat_journal = new Direct_Source_Composer_Test_Journal(
	direct_source_composer_journal_success( $application ),
	direct_source_composer_probe( $admission ),
	direct_source_composer_journal_success( $applied_application )
);
$stat_failure = new Free_Library_Direct_Source_Import_Application_Composer( $stat_registry, $stat_journal );
$stat_failure_result = $stat_failure->execute( direct_source_composer_request( $admission ), 9 );
direct_source_composer_same( 'failed', $stat_failure_result['state'], 'A source not-found result remains a finite failure.' );
direct_source_composer_same( 'not_found', $stat_failure_result['reason_code'], 'A source not-found reason is preserved.' );
direct_source_composer_same( 2, count( $stat_journal->calls ), 'A source stat failure prevents finalization.' );

/* Journal failures are preserved, while malformed journal envelopes fail
 * closed as unavailable. */
$prepare_failure_journal = new Direct_Source_Composer_Test_Journal(
	direct_source_composer_journal_failure( 'conflict', 'conflict' ),
	array(),
	array()
);
$prepare_failure = new Free_Library_Direct_Source_Import_Application_Composer(
	new Direct_Source_Composer_Test_Registry( array( direct_source_composer_registry_result( new Direct_Source_Composer_Test_Source(), $admission ) ) ),
	$prepare_failure_journal
);
direct_source_composer_same( 'conflict', $prepare_failure->execute( direct_source_composer_request( $admission ), 9 )['state'], 'Prepare journal conflicts are preserved.' );

$probe_failure_journal = new Direct_Source_Composer_Test_Journal(
	direct_source_composer_journal_success( $application ),
	direct_source_composer_probe_failure( 'unavailable', 'transient_failure' ),
	array()
);
$probe_failure = new Free_Library_Direct_Source_Import_Application_Composer(
	new Direct_Source_Composer_Test_Registry(
		array(
			direct_source_composer_registry_result( new Direct_Source_Composer_Test_Source(), $admission ),
		)
	),
	$probe_failure_journal
);
$probe_failure_result = $probe_failure->execute( direct_source_composer_request( $admission ), 9 );
direct_source_composer_same( 'unavailable', $probe_failure_result['state'], 'Probe journal failures are preserved.' );
direct_source_composer_same( 'transient_failure', $probe_failure_result['reason_code'], 'Probe journal failure reasons are preserved.' );
direct_source_composer_assert( is_array( $probe_failure_result['application'] ), 'Probe failure retains the prepared application descriptor.' );

$probe_rollback_journal = new Direct_Source_Composer_Test_Journal(
	direct_source_composer_journal_success( $application ),
	direct_source_composer_probe_failure( 'unavailable', 'rollback_unconfirmed' ),
	array()
);
$probe_rollback = new Free_Library_Direct_Source_Import_Application_Composer(
	new Direct_Source_Composer_Test_Registry(
		array(
			direct_source_composer_registry_result( new Direct_Source_Composer_Test_Source(), $admission ),
		)
	),
	$probe_rollback_journal
);
$probe_rollback_result = $probe_rollback->execute( direct_source_composer_request( $admission ), 9 );
direct_source_composer_same( 'unavailable', $probe_rollback_result['state'], 'An unconfirmed rollback probe failure keeps its state.' );
direct_source_composer_same( 'rollback_unconfirmed', $probe_rollback_result['reason_code'], 'An unconfirmed rollback probe failure keeps its reason.' );

$final_failure_journal = new Direct_Source_Composer_Test_Journal(
	direct_source_composer_journal_success( $application ),
	direct_source_composer_probe( $admission ),
	direct_source_composer_journal_failure( 'unavailable', 'transient_failure', $application )
);
$final_failure = new Free_Library_Direct_Source_Import_Application_Composer(
	new Direct_Source_Composer_Test_Registry(
		array(
			direct_source_composer_registry_result( new Direct_Source_Composer_Test_Source(), $admission ),
			direct_source_composer_registry_result( new Direct_Source_Composer_Test_Source(), $admission ),
		)
	),
	$final_failure_journal
);
direct_source_composer_same( 'unavailable', $final_failure->execute( direct_source_composer_request( $admission ), 9 )['state'], 'Finalization journal failures are preserved.' );

$malformed_journal = new Direct_Source_Composer_Test_Journal( array(), array(), array() );
$malformed_journal_composer = new Free_Library_Direct_Source_Import_Application_Composer(
	new Direct_Source_Composer_Test_Registry( array( direct_source_composer_registry_result( new Direct_Source_Composer_Test_Source(), $admission ) ) ),
	$malformed_journal
);
$malformed_journal_result = $malformed_journal_composer->execute( direct_source_composer_request( $admission ), 9 );
direct_source_composer_same( 'unavailable', $malformed_journal_result['state'], 'A malformed journal result fails closed.' );
direct_source_composer_same( 'transient_failure', $malformed_journal_result['reason_code'], 'A malformed journal result is redacted.' );

/* Invalid commands and actors are rejected before registry or journal work. */
$guard_registry = new Direct_Source_Composer_Test_Registry( array() );
$guard_journal = new Direct_Source_Composer_Test_Journal( array(), array(), array() );
$guard = new Free_Library_Direct_Source_Import_Application_Composer( $guard_registry, $guard_journal );
direct_source_composer_same( 'invalid_request', $guard->execute( array(), 9 )['reason_code'], 'Malformed commands fail before I/O.' );
direct_source_composer_same( 'forbidden', $guard->execute( direct_source_composer_request( $admission ), 10 )['reason_code'], 'An actor mismatch fails before I/O.' );
direct_source_composer_same( 0, count( $guard_registry->calls ), 'Invalid commands do not resolve a source.' );

fwrite( STDOUT, "direct-source-import-application-composer: ok\n" );
