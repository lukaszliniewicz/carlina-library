<?php
declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

require_once dirname( __DIR__ ) . '/free-library/includes/core/interface-free-library-catalogue-source.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-retention-local-stat-composer.php';

function retention_local_stat_composer_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function retention_local_stat_composer_same( $expected, $actual, string $message ): void {
	retention_local_stat_composer_assert( $expected === $actual, $message );
}

function retention_local_stat_composer_uuid( int $suffix ): string {
	return sprintf( '123e4567-e89b-42d3-a456-426614174%03d', $suffix );
}

function retention_local_stat_composer_admission(): array {
	$admission = Free_Library_Direct_Source_Admission_Contract::materialize_admission(
		array(
			'schema_version'                  => 1,
			'source_uuid'                     => retention_local_stat_composer_uuid( 0 ),
			'source_type'                     => 'local_mount',
			'source_configuration_generation' => 7,
			'ownership_model'                 => 'externally_owned',
			'retention_responsibility'         => 'operator_retained',
			'read_only'                       => true,
			'direct_delivery'                 => true,
			'library_delete_authority'        => false,
		)
	);
	retention_local_stat_composer_assert( is_array( $admission ), 'Admission fixture materializes.' );
	return $admission;
}

function retention_local_stat_composer_authority( array $admission ): array {
	$authority = Free_Library_Source_Retention_Local_Stat_Contract::materialize_authority(
		array(
			'schema_version'                  => 1,
			'binding_ref'                     => array(
				'schema_version'      => 1,
				'binding_id'          => retention_local_stat_composer_uuid( 1 ),
				'binding_revision'    => 2,
				'binding_fingerprint' => str_repeat( 'b', 64 ),
			),
			'source_uuid'                     => $admission['source_uuid'],
			'source_type'                     => $admission['source_type'],
			'source_configuration_generation' => $admission['source_configuration_generation'],
			'source_object_id'                => retention_local_stat_composer_uuid( 2 ),
			'source_object_observation_revision' => 3,
			'locator_ref'                     => 'books/sample.pdf',
			'locator_fingerprint'             => hash( 'sha256', 'books/sample.pdf' ),
			'expected_size_bytes'              => 128,
			'expected_etag_fingerprint'       => str_repeat( '1', 64 ),
			'admission_fingerprint'            => $admission['admission_fingerprint'],
		)
	);
	retention_local_stat_composer_assert( is_array( $authority ), 'Authority fixture materializes.' );
	return $authority;
}

function retention_local_stat_composer_request( array $authority ): array {
	return array( 'schema_version' => 1, 'binding_ref' => $authority['binding_ref'] );
}

function retention_local_stat_composer_fact( string $kind ): array {
	return array(
		'schema_version' => 1,
		'state'         => 'ok',
		'case'          => array(
			'case_ref'            => 'source_retention_case_v1_' . retention_local_stat_composer_uuid( 3 ),
			'revision'            => 1,
			'lifecycle_state'     => 'open',
			'fact_kind'           => $kind,
			'evidence_fingerprint' => str_repeat( 'e', 64 ),
		),
		'reason_code'   => 'accepted',
	);
}

final class Retention_Local_Stat_Composer_Test_Source implements Free_Library_Catalogue_Source {
	/** @var mixed */
	public $stat_result = null;
	/** @var int */
	public $stat_calls = 0;
	/** @var int */
	public $open_calls = 0;

	public function descriptor(): array { return array(); }
	public function capabilities(): array { return array(); }
	public function readiness(): array { return array(); }
	public function discover( array $discovery_cursor, int $bounded_limit ): array { return array(); }

	public function stat( array $source_object_ref ): array {
		++$this->stat_calls;
		if ( $this->stat_result instanceof Throwable ) {
			throw $this->stat_result;
		}
		if ( is_array( $this->stat_result ) ) {
			return $this->stat_result;
		}
		return array(
			'schema_version' => 1,
			'state'          => 'ok',
			'observation'    => array(
				'schema_version'       => 1,
				'source_object_ref'    => $source_object_ref,
				'display_name'         => 'sample.pdf',
				'media_type'           => 'application/octet-stream',
				'size_bytes'           => 128,
				'modified_at'          => '2026-08-31 12:00:00',
				'etag_fingerprint'     => str_repeat( '1', 64 ),
				'checksum_fingerprint' => null,
			),
			'reason_code' => 'accepted',
		);
	}

	public function open_read( array $source_object_ref, array $delivery_access_context ): array {
		++$this->open_calls;
		throw new RuntimeException( 'open_read is forbidden.' );
	}
}

final class Retention_Local_Stat_Composer_Test_Registry {
	/** @var array<string,mixed> */
	public $response;
	/** @var int */
	public $calls = 0;

	public function __construct( array $response ) { $this->response = $response; }

	public function resolve( $source_uuid, $source_type, $generation ): array {
		++$this->calls;
		if ( $this->response instanceof Throwable ) { throw $this->response; }
		return $this->response;
	}
}

final class Retention_Local_Stat_Composer_Test_Journal {
	/** @var array<string,mixed> */
	public $authority_result;
	/** @var array<string,mixed> */
	public $finalize_result;
	/** @var array<int,array<string,mixed>> */
	public $finalize_calls = array();
	/** @var int */
	public $authority_calls = 0;

	public function __construct( array $authority_result, array $finalize_result ) {
		$this->authority_result = $authority_result;
		$this->finalize_result = $finalize_result;
	}

	public function load_local_stat_authority( array $request ): array {
		++$this->authority_calls;
		return $this->authority_result;
	}

	public function finalize_local_stat_fact( array $receipt ): array {
		$this->finalize_calls[] = $receipt;
		return $this->finalize_result;
	}
}

function retention_local_stat_composer_registry_result( Retention_Local_Stat_Composer_Test_Source $source, array $admission ): array {
	return array( 'state' => 'accepted', 'reason' => 'accepted', 'source' => $source, 'admission' => $admission, 'admission_fingerprint' => $admission['admission_fingerprint'] );
}

function retention_local_stat_composer_authority_result( array $authority ): array {
	return array( 'schema_version' => 1, 'state' => 'ok', 'authority' => $authority, 'fact' => null, 'reason_code' => 'accepted' );
}

$admission = retention_local_stat_composer_admission();
$authority = retention_local_stat_composer_authority( $admission );
$source = new Retention_Local_Stat_Composer_Test_Source();
$registry = new Retention_Local_Stat_Composer_Test_Registry( retention_local_stat_composer_registry_result( $source, $admission ) );
$journal = new Retention_Local_Stat_Composer_Test_Journal( retention_local_stat_composer_authority_result( $authority ), retention_local_stat_composer_fact( 'observation_conflict' ) );
$composer = new Free_Library_Source_Retention_Local_Stat_Composer( $registry, $journal );
$result = $composer->record( retention_local_stat_composer_request( $authority ) );
retention_local_stat_composer_same( 'ok', $result['state'], 'Exact stat observation reaches finalization.' );
retention_local_stat_composer_same( 1, $registry->calls, 'Registry resolves exactly once.' );
retention_local_stat_composer_same( 1, $source->stat_calls, 'Source stat is called exactly once.' );
retention_local_stat_composer_same( 0, $source->open_calls, 'Source bytes are never opened.' );
retention_local_stat_composer_same( 1, count( $journal->finalize_calls ), 'Finalization is called once.' );
retention_local_stat_composer_assert( false === strpos( serialize( $journal->finalize_calls[0] ), 'locator_ref' ), 'Final receipt is path-free.' );

$db_result = retention_local_stat_composer_fact( 'source_disabled' );
$db_journal = new Retention_Local_Stat_Composer_Test_Journal(
	array( 'schema_version' => 1, 'state' => 'ok', 'authority' => null, 'fact' => $db_result, 'reason_code' => 'accepted' ),
	$ret = retention_local_stat_composer_fact( 'source_disabled' )
);
$db_registry = new Retention_Local_Stat_Composer_Test_Registry( array() );
$db_source = new Retention_Local_Stat_Composer_Test_Source();
$db_composer = new Free_Library_Source_Retention_Local_Stat_Composer( $db_registry, $db_journal );
retention_local_stat_composer_same( $db_result, $db_composer->record( retention_local_stat_composer_request( $authority ) ), 'Database fact arm short-circuits exact.' );
retention_local_stat_composer_same( 0, $db_registry->calls, 'Database fact arm makes no registry call.' );
retention_local_stat_composer_same( 0, count( $db_journal->finalize_calls ), 'Database fact arm makes no finalizer call.' );

$not_found_source = new Retention_Local_Stat_Composer_Test_Source();
$not_found_source->stat_result = array( 'schema_version' => 1, 'state' => 'unavailable', 'observation' => null, 'reason_code' => 'not_found' );
$not_found_registry = new Retention_Local_Stat_Composer_Test_Registry( retention_local_stat_composer_registry_result( $not_found_source, $admission ) );
$not_found_journal = new Retention_Local_Stat_Composer_Test_Journal( retention_local_stat_composer_authority_result( $authority ), retention_local_stat_composer_fact( 'object_not_found' ) );
$not_found_result = ( new Free_Library_Source_Retention_Local_Stat_Composer( $not_found_registry, $not_found_journal ) )->record( retention_local_stat_composer_request( $authority ) );
retention_local_stat_composer_same( 'object_not_found', $not_found_result['case']['fact_kind'], 'Provider not-found reaches finalization.' );
retention_local_stat_composer_same( 'not_found', $not_found_journal->finalize_calls[0]['stat_outcome'], 'Not-found receipt is typed.' );

$unavailable_source = new Retention_Local_Stat_Composer_Test_Source();
$unavailable_source->stat_result = array( 'schema_version' => 1, 'state' => 'unavailable', 'observation' => null, 'reason_code' => 'not_ready' );
$unavailable_journal = new Retention_Local_Stat_Composer_Test_Journal( retention_local_stat_composer_authority_result( $authority ), retention_local_stat_composer_fact( 'connector_unavailable' ) );
$unavailable_result = ( new Free_Library_Source_Retention_Local_Stat_Composer( new Retention_Local_Stat_Composer_Test_Registry( retention_local_stat_composer_registry_result( $unavailable_source, $admission ) ), $unavailable_journal ) )->record( retention_local_stat_composer_request( $authority ) );
retention_local_stat_composer_same( 'connector_unavailable', $unavailable_result['case']['fact_kind'], 'Provider unavailable reaches finalization.' );
retention_local_stat_composer_same( 'unavailable', $unavailable_journal->finalize_calls[0]['stat_outcome'], 'Unavailable receipt is typed.' );

$conflict_source = new Retention_Local_Stat_Composer_Test_Source();
$conflict_source->stat_result = array( 'schema_version' => 1, 'state' => 'conflict', 'observation' => null, 'reason_code' => 'conflict' );
$conflict_journal = new Retention_Local_Stat_Composer_Test_Journal( retention_local_stat_composer_authority_result( $authority ), retention_local_stat_composer_fact( 'observation_conflict' ) );
$conflict_registry = new Retention_Local_Stat_Composer_Test_Registry( retention_local_stat_composer_registry_result( $conflict_source, $admission ) );
$conflict_result = ( new Free_Library_Source_Retention_Local_Stat_Composer( $conflict_registry, $conflict_journal ) )->record( retention_local_stat_composer_request( $authority ) );
retention_local_stat_composer_same( array( 'conflict', 'conflict' ), array( $conflict_result['state'], $conflict_result['reason_code'] ), 'Provider conflict is bounded.' );
retention_local_stat_composer_same( 0, count( $conflict_journal->finalize_calls ), 'Provider conflict never finalizes.' );

$malformed_source = new Retention_Local_Stat_Composer_Test_Source();
$malformed_source->stat_result = array( 'schema_version' => 1, 'state' => 'ok', 'observation' => null, 'reason_code' => 'accepted' );
$malformed_journal = new Retention_Local_Stat_Composer_Test_Journal( retention_local_stat_composer_authority_result( $authority ), retention_local_stat_composer_fact( 'observation_conflict' ) );
$malformed_result = ( new Free_Library_Source_Retention_Local_Stat_Composer( new Retention_Local_Stat_Composer_Test_Registry( retention_local_stat_composer_registry_result( $malformed_source, $admission ) ), $malformed_journal ) )->record( retention_local_stat_composer_request( $authority ) );
retention_local_stat_composer_same( array( 'unavailable', 'transient_failure' ), array( $malformed_result['state'], $malformed_result['reason_code'] ), 'Malformed provider result is bounded.' );
retention_local_stat_composer_same( 0, count( $malformed_journal->finalize_calls ), 'Malformed provider result never finalizes.' );

$registry_journal = new Retention_Local_Stat_Composer_Test_Journal( retention_local_stat_composer_authority_result( $authority ), retention_local_stat_composer_fact( 'object_not_found' ) );
$registry = new Retention_Local_Stat_Composer_Test_Registry( array( 'state' => 'rejected', 'reason' => 'source_not_registered' ) );
$registry_result = ( new Free_Library_Source_Retention_Local_Stat_Composer( $registry, $registry_journal ) )->record( retention_local_stat_composer_request( $authority ) );
retention_local_stat_composer_same( array( 'unavailable', 'not_found' ), array( $registry_result['state'], $registry_result['reason_code'] ), 'Registry absence is bounded.' );
retention_local_stat_composer_same( 0, count( $registry_journal->finalize_calls ), 'Registry failure never finalizes.' );

$rollback_journal = new Retention_Local_Stat_Composer_Test_Journal(
	array( 'schema_version' => 1, 'state' => 'unavailable', 'authority' => null, 'fact' => null, 'reason_code' => 'rollback_unconfirmed' ),
	retention_local_stat_composer_fact( 'object_not_found' )
);
$rollback_registry = new Retention_Local_Stat_Composer_Test_Registry( retention_local_stat_composer_registry_result( new Retention_Local_Stat_Composer_Test_Source(), $admission ) );
$rollback_result = ( new Free_Library_Source_Retention_Local_Stat_Composer( $rollback_registry, $rollback_journal ) )->record( retention_local_stat_composer_request( $authority ) );
retention_local_stat_composer_same( array( 'unavailable', 'rollback_unconfirmed' ), array( $rollback_result['state'], $rollback_result['reason_code'] ), 'An unconfirmed rollback authority reason survives the composer.' );
retention_local_stat_composer_same( 0, count( $rollback_journal->finalize_calls ), 'An unconfirmed rollback never finalizes.' );

echo "source-retention-local-stat-composer: ok\n";
