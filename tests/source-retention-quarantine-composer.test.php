<?php
declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-retention-quarantine-composer.php';

function retention_quarantine_composer_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function retention_quarantine_composer_same( $expected, $actual, string $message ): void {
	retention_quarantine_composer_assert( $expected === $actual, $message );
}

function retention_quarantine_composer_uuid( int $suffix ): string {
	return sprintf( '123e4567-e89b-42d3-a456-426614174%03d', $suffix );
}

function retention_quarantine_composer_binding(): array {
	$binding = Free_Library_Catalogue_Asset_Binding_Contract::materialize_binding(
		array(
			'schema_version'                  => 1,
			'binding_id'                      => retention_quarantine_composer_uuid( 0 ),
			'binding_revision'                => 1,
			'item_id'                         => 4,
			'item_version_id'                 => 5,
			'asset_kind'                      => 'source_object',
			'source_object_id'                => retention_quarantine_composer_uuid( 7 ),
			'managed_blob_id'                 => null,
			'source_configuration_generation' => 7,
			'state'                           => 'active',
		)
	);
	retention_quarantine_composer_assert( is_array( $binding ), 'Binding fixture materializes.' );
	return $binding;
}

function retention_quarantine_composer_command( array $binding ): array {
	return array(
		'schema_version'            => 1,
		'binding_ref'               => array(
			'schema_version'      => 1,
			'binding_id'          => $binding['binding_id'],
			'binding_revision'    => $binding['binding_revision'],
			'binding_fingerprint' => $binding['binding_fingerprint'],
		),
		'review_intent_fingerprint' => str_repeat( 'a', 64 ),
		'actor'                     => 17,
		'confirmation_ref'          => 'source_retention_confirmation_v1_' . retention_quarantine_composer_uuid( 2 ),
	);
}

function retention_quarantine_composer_authority( array $command, string $fact_kind = 'object_not_found', ?int $actor = null ): array {
	$authority = Free_Library_Source_Retention_Quarantine_Contract::materialize_authority(
		array(
			'schema_version'                  => 1,
			'binding_ref'                     => $command['binding_ref'],
			'case_ref'                        => 'source_retention_case_v1_' . retention_quarantine_composer_uuid( 3 ),
			'evidence_fingerprint'             => str_repeat( 'b', 64 ),
			'review_intent_fingerprint'        => $command['review_intent_fingerprint'],
			'fact_kind'                        => $fact_kind,
			'actor'                            => $actor ?? $command['actor'],
			'confirmation_ref'                 => $command['confirmation_ref'],
			'source_uuid'                      => retention_quarantine_composer_uuid( 6 ),
			'source_type'                      => 'local_mount',
			'source_configuration_generation'  => 7,
			'source_object_id'                 => retention_quarantine_composer_uuid( 7 ),
			'source_object_observation_revision' => 3,
			'locator_ref'                      => 'books/sample.pdf',
			'locator_fingerprint'              => hash( 'sha256', 'books/sample.pdf' ),
			'expected_size_bytes'              => 128,
			'expected_etag_fingerprint'         => str_repeat( '1', 64 ),
			'admission_fingerprint'             => retention_quarantine_composer_admission()['admission_fingerprint'],
		)
	);
	retention_quarantine_composer_assert( is_array( $authority ), 'Authority fixture materializes.' );
	return $authority;
}

function retention_quarantine_composer_admission( int $generation = 7, ?string $source_uuid = null ): array {
	$admission = Free_Library_Direct_Source_Admission_Contract::materialize_admission(
		array(
			'schema_version'                  => 1,
			'source_uuid'                     => $source_uuid ?? retention_quarantine_composer_uuid( 6 ),
			'source_type'                     => 'local_mount',
			'source_configuration_generation' => $generation,
			'ownership_model'                 => 'externally_owned',
			'retention_responsibility'         => 'operator_retained',
			'read_only'                       => true,
			'direct_delivery'                 => true,
			'library_delete_authority'        => false,
		)
	);
	retention_quarantine_composer_assert( is_array( $admission ), 'Admission fixture materializes.' );
	return $admission;
}

function retention_quarantine_composer_authority_result( array $authority ): array {
	return array( 'schema_version' => 1, 'state' => 'ok', 'mode' => 'local_stat', 'authority' => $authority, 'reason_code' => 'accepted' );
}

function retention_quarantine_composer_database_authority_result(): array {
	return array( 'schema_version' => 1, 'state' => 'ok', 'mode' => 'database', 'authority' => null, 'reason_code' => 'accepted' );
}

function retention_quarantine_composer_final_result(): array {
	return array( 'schema_version' => 1, 'state' => 'conflict', 'quarantine' => null, 'reason_code' => 'conflict' );
}

function retention_quarantine_composer_stat_result( array $reference, string $outcome = 'observed', int $size = 128, string $etag = '' ): array {
	if ( 'not_found' === $outcome ) {
		return array( 'schema_version' => 1, 'state' => 'unavailable', 'observation' => null, 'reason_code' => 'not_found' );
	}
	if ( 'unavailable' === $outcome ) {
		return array( 'schema_version' => 1, 'state' => 'unavailable', 'observation' => null, 'reason_code' => 'not_ready' );
	}
	return array(
		'schema_version' => 1,
		'state'          => 'ok',
		'observation'    => array(
			'schema_version'       => 1,
			'source_object_ref'    => $reference,
			'display_name'         => 'sample.pdf',
			'media_type'           => 'application/octet-stream',
			'size_bytes'           => $size,
			'modified_at'          => '2026-08-31 12:00:00',
			'etag_fingerprint'     => '' === $etag ? str_repeat( '1', 64 ) : $etag,
			'checksum_fingerprint' => null,
		),
		'reason_code'    => 'accepted',
	);
}

final class Retention_Quarantine_Composer_Test_Source implements Free_Library_Catalogue_Source {
	/** @var mixed */
	public $stat_result = null;
	/** @var int */
	public $stat_calls = 0;
	/** @var int */
	public $open_calls = 0;
	/** @var int */
	public $read_calls = 0;
	/** @var int */
	public $write_calls = 0;
	/** @var int */
	public $delete_calls = 0;
	/** @var int */
	public $list_calls = 0;
	/** @var array<string,mixed>|null */
	public $last_reference = null;

	public function descriptor(): array { return array(); }
	public function capabilities(): array { return array(); }
	public function readiness(): array { return array(); }
	public function discover( array $discovery_cursor, int $bounded_limit ): array { ++$this->list_calls; return array(); }

	public function stat( array $source_object_ref ): array {
		++$this->stat_calls;
		$this->last_reference = $source_object_ref;
		if ( $this->stat_result instanceof Throwable ) {
			throw $this->stat_result;
		}
		return is_array( $this->stat_result ) ? $this->stat_result : retention_quarantine_composer_stat_result( $source_object_ref );
	}

	public function open_read( array $source_object_ref, array $delivery_access_context ): array {
		++$this->open_calls;
		throw new RuntimeException( 'open_read is forbidden.' );
	}

	public function read( array $source_object_ref ): array { ++$this->read_calls; return array(); }
	public function write( array $value ): array { ++$this->write_calls; return array(); }
	public function delete( array $value ): array { ++$this->delete_calls; return array(); }
	public function list( array $value ): array { ++$this->list_calls; return array(); }
}

final class Retention_Quarantine_Composer_Test_Registry {
	/** @var mixed */
	public $response;
	/** @var int */
	public $calls = 0;

	public function __construct( $response ) { $this->response = $response; }

	public function resolve( $source_uuid, $source_type, $generation ): array {
		++$this->calls;
		if ( $this->response instanceof Throwable ) {
			throw $this->response;
		}
		return is_callable( $this->response ) ? call_user_func( $this->response, $source_uuid, $source_type, $generation ) : $this->response;
	}
}

final class Retention_Quarantine_Composer_Test_Journal {
	/** @var mixed */
	public $authority_result;
	/** @var mixed */
	public $finalize_result;
	/** @var Throwable|null */
	public $authority_throw = null;
	/** @var Throwable|null */
	public $finalize_throw = null;
	/** @var int */
	public $authority_calls = 0;
	/** @var array<int,array{command:array<string,mixed>,receipt:array<string,mixed>|null}> */
	public $finalize_calls = array();

	public function __construct( $authority_result, $finalize_result ) {
		$this->authority_result = $authority_result;
		$this->finalize_result = $finalize_result;
	}

	public function load_quarantine_authority( array $command ): array {
		++$this->authority_calls;
		if ( null !== $this->authority_throw ) {
			throw $this->authority_throw;
		}
		return $this->authority_result;
	}

	public function finalize_quarantine( array $command, $receipt = null ): array {
		$this->finalize_calls[] = array( 'command' => $command, 'receipt' => $receipt );
		if ( null !== $this->finalize_throw ) {
			throw $this->finalize_throw;
		}
		return $this->finalize_result;
	}
}

function retention_quarantine_composer_registry_result( Retention_Quarantine_Composer_Test_Source $source, array $admission ): array {
	return array( 'state' => 'accepted', 'reason' => 'accepted', 'source' => $source, 'admission' => $admission, 'admission_fingerprint' => $admission['admission_fingerprint'] );
}

function retention_quarantine_composer_assert_provider_quiet( Retention_Quarantine_Composer_Test_Source $source, string $message ): void {
	retention_quarantine_composer_same( 0, $source->open_calls, "{$message}: open is never called." );
	retention_quarantine_composer_same( 0, $source->read_calls, "{$message}: read is never called." );
	retention_quarantine_composer_same( 0, $source->write_calls, "{$message}: write is never called." );
	retention_quarantine_composer_same( 0, $source->delete_calls, "{$message}: delete is never called." );
	retention_quarantine_composer_same( 0, $source->list_calls, "{$message}: list is never called." );
}

$binding = retention_quarantine_composer_binding();
$command = retention_quarantine_composer_command( $binding );
$authority = retention_quarantine_composer_authority( $command );
$admission = retention_quarantine_composer_admission();
$final_result = retention_quarantine_composer_final_result();

$invalid_dependency_thrown = false;
try {
	new Free_Library_Source_Retention_Quarantine_Composer( new stdClass(), new stdClass() );
} catch ( InvalidArgumentException $exception ) {
	$invalid_dependency_thrown = true;
}
retention_quarantine_composer_assert( $invalid_dependency_thrown, 'Invalid dependencies throw InvalidArgumentException.' );

$db_source = new Retention_Quarantine_Composer_Test_Source();
$db_registry = new Retention_Quarantine_Composer_Test_Registry( array() );
$db_journal = new Retention_Quarantine_Composer_Test_Journal( retention_quarantine_composer_database_authority_result(), $final_result );
$db_result = ( new Free_Library_Source_Retention_Quarantine_Composer( $db_registry, $db_journal ) )->quarantine( $command );
retention_quarantine_composer_same( $final_result, $db_result, 'Database mode returns the journal-controlled finite result.' );
retention_quarantine_composer_same( 0, $db_registry->calls, 'Database mode makes zero registry calls.' );
retention_quarantine_composer_same( 0, $db_source->stat_calls, 'Database mode makes zero provider stat calls.' );
retention_quarantine_composer_same( 1, count( $db_journal->finalize_calls ), 'Database mode finalizes once.' );
retention_quarantine_composer_same( null, $db_journal->finalize_calls[0]['receipt'], 'Database mode finalizes with a null receipt.' );

foreach ( array( 'not_found', 'unavailable' ) as $outcome ) {
	$source = new Retention_Quarantine_Composer_Test_Source();
	$source->stat_result = retention_quarantine_composer_stat_result( array(), $outcome );
	$registry = new Retention_Quarantine_Composer_Test_Registry( retention_quarantine_composer_registry_result( $source, $admission ) );
	$journal = new Retention_Quarantine_Composer_Test_Journal( retention_quarantine_composer_authority_result( $authority ), $final_result );
	$result = ( new Free_Library_Source_Retention_Quarantine_Composer( $registry, $journal ) )->quarantine( $command );
	retention_quarantine_composer_same( $final_result, $result, "{$outcome} provider result remains journal-controlled." );
	retention_quarantine_composer_same( 1, $registry->calls, "{$outcome} resolves the registry once." );
	retention_quarantine_composer_same( 1, $source->stat_calls, "{$outcome} performs one provider stat." );
	retention_quarantine_composer_same( 1, count( $journal->finalize_calls ), "{$outcome} finalizes once with a receipt." );
	retention_quarantine_composer_same( $outcome, $journal->finalize_calls[0]['receipt']['stat_outcome'], "{$outcome} receipt outcome is typed." );
	retention_quarantine_composer_same( $command, $journal->finalize_calls[0]['command'], "{$outcome} finalization remains command-bound." );
	retention_quarantine_composer_assert_provider_quiet( $source, $outcome );
	retention_quarantine_composer_assert( false === strpos( serialize( $result ), 'books/sample.pdf' ) && false === strpos( serialize( $result ), 'locator_ref' ), "{$outcome} result is path-free." );
}

$mismatch_source = new Retention_Quarantine_Composer_Test_Source();
$mismatch_source->stat_result = retention_quarantine_composer_stat_result( Free_Library_Source_Retention_Quarantine_Contract::source_object_ref_from_authority( $authority ), 'observed', 129 );
$mismatch_registry = new Retention_Quarantine_Composer_Test_Registry( retention_quarantine_composer_registry_result( $mismatch_source, $admission ) );
$mismatch_journal = new Retention_Quarantine_Composer_Test_Journal( retention_quarantine_composer_authority_result( $authority ), $final_result );
$mismatch_result = ( new Free_Library_Source_Retention_Quarantine_Composer( $mismatch_registry, $mismatch_journal ) )->quarantine( $command );
retention_quarantine_composer_same( $final_result, $mismatch_result, 'Observed mismatch reaches journal finalization.' );
retention_quarantine_composer_same( 1, $mismatch_source->stat_calls, 'Observed mismatch performs one stat.' );
retention_quarantine_composer_same( 'observed', $mismatch_journal->finalize_calls[0]['receipt']['stat_outcome'], 'Observed mismatch receipt is typed.' );
retention_quarantine_composer_same( 129, $mismatch_journal->finalize_calls[0]['receipt']['observed_size_bytes'], 'Observed mismatch receipt retains only bounded size evidence.' );
retention_quarantine_composer_assert_provider_quiet( $mismatch_source, 'observed mismatch' );

$exact_source = new Retention_Quarantine_Composer_Test_Source();
$exact_registry = new Retention_Quarantine_Composer_Test_Registry( retention_quarantine_composer_registry_result( $exact_source, $admission ) );
$exact_journal = new Retention_Quarantine_Composer_Test_Journal( retention_quarantine_composer_authority_result( $authority ), $final_result );
$exact_result = ( new Free_Library_Source_Retention_Quarantine_Composer( $exact_registry, $exact_journal ) )->quarantine( $command );
retention_quarantine_composer_same( $final_result, $exact_result, 'Observed exact match remains journal-controlled.' );
retention_quarantine_composer_same( 1, $exact_source->stat_calls, 'Observed exact match performs one stat.' );
retention_quarantine_composer_same( 1, count( $exact_journal->finalize_calls ), 'Observed exact match finalizes once.' );
retention_quarantine_composer_assert_provider_quiet( $exact_source, 'observed exact match' );

$receipt = $exact_journal->finalize_calls[0]['receipt'];
retention_quarantine_composer_same( Free_Library_Source_Retention_Quarantine_Contract::receipt_keys(), array_keys( $receipt ), 'Receipt has the exact quarantine contract keys.' );
retention_quarantine_composer_same( $command['binding_ref'], $receipt['binding_ref'], 'Receipt binds the opening binding.' );
retention_quarantine_composer_same( $command['review_intent_fingerprint'], $receipt['review_intent_fingerprint'], 'Receipt binds review intent.' );
retention_quarantine_composer_same( $command['actor'], $receipt['actor'], 'Receipt binds the confirming actor.' );
retention_quarantine_composer_same( $command['confirmation_ref'], $receipt['confirmation_ref'], 'Receipt binds confirmation.' );
retention_quarantine_composer_assert( false === strpos( serialize( $receipt ), 'locator_ref' ) && false === strpos( serialize( $receipt ), 'books/sample.pdf' ), 'Receipt is exact and path-free.' );
retention_quarantine_composer_assert( false === strpos( serialize( $exact_result ), 'admission' ) && false === strpos( serialize( $exact_result ), 'books/sample.pdf' ), 'Returned result exposes no admission or locator.' );

$registry_failure_source = new Retention_Quarantine_Composer_Test_Source();
$registry_failure_journal = new Retention_Quarantine_Composer_Test_Journal( retention_quarantine_composer_authority_result( $authority ), $final_result );
$registry_failure_registry = new Retention_Quarantine_Composer_Test_Registry( array( 'state' => 'rejected', 'reason' => 'source_not_registered' ) );
$registry_failure_result = ( new Free_Library_Source_Retention_Quarantine_Composer( $registry_failure_registry, $registry_failure_journal ) )->quarantine( $command );
retention_quarantine_composer_same( array( 'unavailable', 'not_ready' ), array( $registry_failure_result['state'], $registry_failure_result['reason_code'] ), 'Registry absence is unavailable action authority, not source-loss evidence.' );
retention_quarantine_composer_same( 0, $registry_failure_source->stat_calls, 'Registry absence makes zero stat calls.' );
retention_quarantine_composer_same( 0, count( $registry_failure_journal->finalize_calls ), 'Registry absence never finalizes.' );

$throwing_registry_journal = new Retention_Quarantine_Composer_Test_Journal( retention_quarantine_composer_authority_result( $authority ), $final_result );
$throwing_registry = new Retention_Quarantine_Composer_Test_Registry( new RuntimeException( 'registry failure' ) );
$throwing_registry_result = ( new Free_Library_Source_Retention_Quarantine_Composer( new Retention_Quarantine_Composer_Test_Registry( new RuntimeException( 'registry failure' ) ), $throwing_registry_journal ) )->quarantine( $command );
retention_quarantine_composer_same( array( 'unavailable', 'transient_failure' ), array( $throwing_registry_result['state'], $throwing_registry_result['reason_code'] ), 'Registry throw fails closed.' );
retention_quarantine_composer_same( 0, count( $throwing_registry_journal->finalize_calls ), 'Registry throw never finalizes.' );

$drift_source = new Retention_Quarantine_Composer_Test_Source();
$drift_admission = retention_quarantine_composer_admission( 7, retention_quarantine_composer_uuid( 8 ) );
$drift_registry = new Retention_Quarantine_Composer_Test_Registry( retention_quarantine_composer_registry_result( $drift_source, $drift_admission ) );
$drift_journal = new Retention_Quarantine_Composer_Test_Journal( retention_quarantine_composer_authority_result( $authority ), $final_result );
$drift_result = ( new Free_Library_Source_Retention_Quarantine_Composer( $drift_registry, $drift_journal ) )->quarantine( $command );
retention_quarantine_composer_same( array( 'conflict', 'conflict' ), array( $drift_result['state'], $drift_result['reason_code'] ), 'Generation/admission drift fails closed.' );
retention_quarantine_composer_same( 0, $drift_source->stat_calls, 'Generation/admission drift makes zero stat calls.' );
retention_quarantine_composer_same( 0, count( $drift_journal->finalize_calls ), 'Generation/admission drift never finalizes.' );

$throwing_source = new Retention_Quarantine_Composer_Test_Source();
$throwing_source->stat_result = new RuntimeException( 'stat failure' );
$throwing_source_journal = new Retention_Quarantine_Composer_Test_Journal( retention_quarantine_composer_authority_result( $authority ), $final_result );
$throwing_source_result = ( new Free_Library_Source_Retention_Quarantine_Composer( new Retention_Quarantine_Composer_Test_Registry( retention_quarantine_composer_registry_result( $throwing_source, $admission ) ), $throwing_source_journal ) )->quarantine( $command );
retention_quarantine_composer_same( array( 'unavailable', 'transient_failure' ), array( $throwing_source_result['state'], $throwing_source_result['reason_code'] ), 'Provider stat throw fails closed.' );
retention_quarantine_composer_same( 1, $throwing_source->stat_calls, 'Provider stat throw performs one stat attempt.' );
retention_quarantine_composer_same( 0, count( $throwing_source_journal->finalize_calls ), 'Provider stat throw never finalizes.' );
retention_quarantine_composer_assert_provider_quiet( $throwing_source, 'provider stat throw' );

$conflict_source = new Retention_Quarantine_Composer_Test_Source();
$conflict_source->stat_result = array( 'schema_version' => 1, 'state' => 'conflict', 'observation' => null, 'reason_code' => 'conflict' );
$conflict_journal = new Retention_Quarantine_Composer_Test_Journal( retention_quarantine_composer_authority_result( $authority ), $final_result );
$conflict_result = ( new Free_Library_Source_Retention_Quarantine_Composer( new Retention_Quarantine_Composer_Test_Registry( retention_quarantine_composer_registry_result( $conflict_source, $admission ) ), $conflict_journal ) )->quarantine( $command );
retention_quarantine_composer_same( array( 'conflict', 'conflict' ), array( $conflict_result['state'], $conflict_result['reason_code'] ), 'A structurally valid provider conflict remains conflict.' );
retention_quarantine_composer_same( 1, $conflict_source->stat_calls, 'Provider conflict performs exactly one stat.' );
retention_quarantine_composer_same( 0, count( $conflict_journal->finalize_calls ), 'Provider conflict never finalizes.' );
retention_quarantine_composer_assert_provider_quiet( $conflict_source, 'provider conflict' );

$malformed_source = new Retention_Quarantine_Composer_Test_Source();
$malformed_source->stat_result = array( 'schema_version' => 1, 'state' => 'ok', 'observation' => null, 'reason_code' => 'accepted' );
$malformed_journal = new Retention_Quarantine_Composer_Test_Journal( retention_quarantine_composer_authority_result( $authority ), $final_result );
$malformed_result = ( new Free_Library_Source_Retention_Quarantine_Composer( new Retention_Quarantine_Composer_Test_Registry( retention_quarantine_composer_registry_result( $malformed_source, $admission ) ), $malformed_journal ) )->quarantine( $command );
retention_quarantine_composer_same( array( 'unavailable', 'transient_failure' ), array( $malformed_result['state'], $malformed_result['reason_code'] ), 'Malformed stat fails closed.' );
retention_quarantine_composer_same( 1, $malformed_source->stat_calls, 'Malformed stat performs one stat.' );
retention_quarantine_composer_same( 0, count( $malformed_journal->finalize_calls ), 'Malformed stat never finalizes.' );
retention_quarantine_composer_assert_provider_quiet( $malformed_source, 'malformed stat' );

$malformed_authority = $authority;
$malformed_authority['authority_fingerprint'] = str_repeat( 'z', 64 );
$malformed_authority_source = new Retention_Quarantine_Composer_Test_Source();
$malformed_authority_journal = new Retention_Quarantine_Composer_Test_Journal( retention_quarantine_composer_authority_result( $malformed_authority ), $final_result );
$malformed_authority_result = ( new Free_Library_Source_Retention_Quarantine_Composer( new Retention_Quarantine_Composer_Test_Registry( retention_quarantine_composer_registry_result( $malformed_authority_source, $admission ) ), $malformed_authority_journal ) )->quarantine( $command );
retention_quarantine_composer_same( array( 'unavailable', 'transient_failure' ), array( $malformed_authority_result['state'], $malformed_authority_result['reason_code'] ), 'Malformed authority fails closed.' );
retention_quarantine_composer_same( 0, $malformed_authority_source->stat_calls, 'Malformed authority makes zero stat calls.' );
retention_quarantine_composer_same( 0, count( $malformed_authority_journal->finalize_calls ), 'Malformed authority never finalizes.' );

$mismatched_authority = retention_quarantine_composer_authority( $command, 'object_not_found', 18 );
$mismatched_authority_source = new Retention_Quarantine_Composer_Test_Source();
$mismatched_authority_journal = new Retention_Quarantine_Composer_Test_Journal( retention_quarantine_composer_authority_result( $mismatched_authority ), $final_result );
$mismatched_authority_result = ( new Free_Library_Source_Retention_Quarantine_Composer( new Retention_Quarantine_Composer_Test_Registry( retention_quarantine_composer_registry_result( $mismatched_authority_source, $admission ) ), $mismatched_authority_journal ) )->quarantine( $command );
retention_quarantine_composer_same( array( 'unavailable', 'transient_failure' ), array( $mismatched_authority_result['state'], $mismatched_authority_result['reason_code'] ), 'Action-mismatched authority fails closed.' );
retention_quarantine_composer_same( 0, $mismatched_authority_source->stat_calls, 'Action-mismatched authority makes zero stat calls.' );
retention_quarantine_composer_same( 0, count( $mismatched_authority_journal->finalize_calls ), 'Action-mismatched authority never finalizes.' );

$malformed_final_journal = new Retention_Quarantine_Composer_Test_Journal( retention_quarantine_composer_authority_result( $authority ), array( 'malformed' ) );
$malformed_final_source = new Retention_Quarantine_Composer_Test_Source();
$malformed_final_result = ( new Free_Library_Source_Retention_Quarantine_Composer( new Retention_Quarantine_Composer_Test_Registry( retention_quarantine_composer_registry_result( $malformed_final_source, $admission ) ), $malformed_final_journal ) )->quarantine( $command );
retention_quarantine_composer_same( array( 'unavailable', 'transient_failure' ), array( $malformed_final_result['state'], $malformed_final_result['reason_code'] ), 'Malformed final result fails closed.' );
retention_quarantine_composer_same( 1, count( $malformed_final_journal->finalize_calls ), 'Malformed final result is reached only after one stat and receipt.' );
retention_quarantine_composer_assert_provider_quiet( $malformed_final_source, 'malformed final result' );

$throwing_authority_journal = new Retention_Quarantine_Composer_Test_Journal( retention_quarantine_composer_authority_result( $authority ), $final_result );
$throwing_authority_journal->authority_throw = new RuntimeException( 'authority unavailable' );
$throwing_authority_result = ( new Free_Library_Source_Retention_Quarantine_Composer( new Retention_Quarantine_Composer_Test_Registry( array() ), $throwing_authority_journal ) )->quarantine( $command );
retention_quarantine_composer_same( array( 'unavailable', 'transient_failure' ), array( $throwing_authority_result['state'], $throwing_authority_result['reason_code'] ), 'Throwing authority loader fails closed.' );
retention_quarantine_composer_same( 0, count( $throwing_authority_journal->finalize_calls ), 'Throwing authority loader never finalizes.' );

$throwing_finalize_source = new Retention_Quarantine_Composer_Test_Source();
$throwing_finalize_journal = new Retention_Quarantine_Composer_Test_Journal( retention_quarantine_composer_authority_result( $authority ), $final_result );
$throwing_finalize_journal->finalize_throw = new RuntimeException( 'finalization unavailable' );
$throwing_finalize_result = ( new Free_Library_Source_Retention_Quarantine_Composer( new Retention_Quarantine_Composer_Test_Registry( retention_quarantine_composer_registry_result( $throwing_finalize_source, $admission ) ), $throwing_finalize_journal ) )->quarantine( $command );
retention_quarantine_composer_same( array( 'unavailable', 'transient_failure' ), array( $throwing_finalize_result['state'], $throwing_finalize_result['reason_code'] ), 'Throwing finalization fails closed after one trusted stat.' );
retention_quarantine_composer_same( 1, $throwing_finalize_source->stat_calls, 'Throwing finalization follows exactly one stat.' );
retention_quarantine_composer_same( 1, count( $throwing_finalize_journal->finalize_calls ), 'Throwing finalization is attempted exactly once.' );
retention_quarantine_composer_assert_provider_quiet( $throwing_finalize_source, 'throwing finalization' );

$invalid_journal = new Retention_Quarantine_Composer_Test_Journal( retention_quarantine_composer_authority_result( $authority ), $final_result );
$invalid_result = ( new Free_Library_Source_Retention_Quarantine_Composer( new Retention_Quarantine_Composer_Test_Registry( retention_quarantine_composer_registry_result( new Retention_Quarantine_Composer_Test_Source(), $admission ) ), $invalid_journal ) )->quarantine( array( 'schema_version' => 1 ) );
retention_quarantine_composer_same( array( 'failed', 'invalid_request' ), array( $invalid_result['state'], $invalid_result['reason_code'] ), 'Invalid command fails closed.' );
retention_quarantine_composer_same( 0, $invalid_journal->authority_calls, 'Invalid command makes zero authority calls.' );
retention_quarantine_composer_same( 0, count( $invalid_journal->finalize_calls ), 'Invalid command never finalizes.' );

$rollback_authority_journal = new Retention_Quarantine_Composer_Test_Journal(
	array( 'schema_version' => 1, 'state' => 'unavailable', 'mode' => null, 'authority' => null, 'reason_code' => 'rollback_unconfirmed' ),
	$final_result
);
$rollback_authority_result = ( new Free_Library_Source_Retention_Quarantine_Composer( new Retention_Quarantine_Composer_Test_Registry( retention_quarantine_composer_registry_result( new Retention_Quarantine_Composer_Test_Source(), $admission ) ), $rollback_authority_journal ) )->quarantine( $command );
retention_quarantine_composer_same( array( 'unavailable', 'rollback_unconfirmed' ), array( $rollback_authority_result['state'], $rollback_authority_result['reason_code'] ), 'An unconfirmed rollback authority reason survives the composer.' );

echo "source-retention-quarantine-composer: ok\n";
