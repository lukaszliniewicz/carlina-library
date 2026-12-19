<?php
/**
 * Focused coverage for the inert server-only direct-source registry.
 */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-direct-source-registry.php';

function direct_source_registry_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function direct_source_registry_same( $expected, $actual, string $message ): void {
	direct_source_registry_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

function direct_source_registry_throws( callable $callback, string $message ): void {
	try {
		$callback();
	} catch ( InvalidArgumentException $exception ) {
		return;
	}
	direct_source_registry_assert( false, $message );
}

function direct_source_registry_descriptor( array $overrides = array() ): array {
	$descriptor = array(
		'schema_version' => 1,
		'source_id' => '123e4567-e89b-42d3-a456-426614174000',
		'source_type' => 'local_mount',
		'label' => 'Research Library',
		'enabled' => true,
		'configuration_generation' => 7,
		'capabilities' => array( 'stat', 'read' ),
		'readiness' => array(
			'schema_version' => 1,
			'state' => 'ready',
			'reason_code' => 'accepted',
			'configuration_generation' => 7,
			'checked_at' => '2026-08-28 12:00:00',
		),
	);
	foreach ( $overrides as $key => $value ) {
		$descriptor[ $key ] = $value;
	}
	return $descriptor;
}

function direct_source_registry_admission( array $overrides = array() ): array {
	$material = array(
		'schema_version' => 1,
		'source_uuid' => '123e4567-e89b-42d3-a456-426614174000',
		'source_type' => 'local_mount',
		'source_configuration_generation' => 7,
		'ownership_model' => 'externally_owned',
		'retention_responsibility' => 'operator_retained',
		'read_only' => true,
		'direct_delivery' => true,
		'library_delete_authority' => false,
	);
	foreach ( $overrides as $key => $value ) {
		$material[ $key ] = $value;
	}
	$complete = Free_Library_Direct_Source_Admission_Contract::materialize_admission( $material );
	direct_source_registry_assert( is_array( $complete ), 'The registry fixture admission must materialize.' );
	return $complete;
}

final class Direct_Source_Registry_Test_Source implements Free_Library_Catalogue_Source {
	/** @var array<string,mixed> */
	public $descriptor_value;
	/** @var bool */
	public $throw_descriptor = false;
	/** @var array<string,int> */
	public $calls = array(
		'descriptor' => 0,
		'capabilities' => 0,
		'readiness' => 0,
		'discover' => 0,
		'stat' => 0,
		'open_read' => 0,
	);

	public function __construct( array $descriptor ) {
		$this->descriptor_value = $descriptor;
	}

	public function descriptor(): array {
		++$this->calls['descriptor'];
		if ( $this->throw_descriptor ) {
			throw new RuntimeException( 'descriptor secret must not escape' );
		}
		return $this->descriptor_value;
	}

	public function capabilities(): array {
		++$this->calls['capabilities'];
		return array( 'schema_version' => 1, 'values' => array( 'stat', 'read' ) );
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
		return array();
	}

	public function open_read( array $source_object_ref, array $delivery_access_context ): array {
		++$this->calls['open_read'];
		return array();
	}
}

$class = 'Free_Library_Direct_Source_Registry';
$source = new Direct_Source_Registry_Test_Source( direct_source_registry_descriptor() );
$admission = direct_source_registry_admission();
$registry = new $class( array( array( 'source' => $source, 'admission' => $admission ) ) );
direct_source_registry_same( array_fill_keys( array_keys( $source->calls ), 0 ), $source->calls, 'Construction does not call any source operation.' );

$accepted = $registry->resolve( $admission['source_uuid'], $admission['source_type'], $admission['source_configuration_generation'] );
direct_source_registry_same( array( 'state', 'reason', 'source', 'admission', 'admission_fingerprint' ), array_keys( $accepted ), 'Accepted resolution has an exact redacted envelope.' );
direct_source_registry_same( 'accepted', $accepted['state'], 'Accepted resolution has explicit state.' );
direct_source_registry_same( 'accepted', $accepted['reason'], 'Accepted resolution has explicit reason.' );
direct_source_registry_same( $source, $accepted['source'], 'Accepted resolution retains the composed source object.' );
direct_source_registry_same( $admission, $accepted['admission'], 'Accepted resolution retains the verified admission.' );
direct_source_registry_same( $admission['admission_fingerprint'], $accepted['admission_fingerprint'], 'Accepted resolution exposes the verified admission fingerprint for trusted in-process use.' );
direct_source_registry_same( 1, $source->calls['descriptor'], 'Resolution calls descriptor exactly once.' );
direct_source_registry_same( 0, $source->calls['capabilities'], 'Resolution does not call capabilities separately.' );
direct_source_registry_same( 0, $source->calls['readiness'], 'Resolution does not call readiness separately.' );
direct_source_registry_same( 0, $source->calls['discover'], 'Resolution does not call discover.' );
direct_source_registry_same( 0, $source->calls['stat'], 'Resolution does not call stat.' );
direct_source_registry_same( 0, $source->calls['open_read'], 'Resolution does not call open_read.' );

$metadata = $accepted;
unset( $metadata['source'], $metadata['admission'] );
direct_source_registry_assert( false === strpos( serialize( $metadata ), 'Research Library' ) && false === strpos( serialize( $metadata ), 'local_mount' ), 'Accepted metadata contains no label or source configuration details.' );

$mismatch = $registry->resolve( $admission['source_uuid'], $admission['source_type'], 8 );
direct_source_registry_same( array( 'state', 'reason' ), array_keys( $mismatch ), 'Admission mismatch is redacted.' );
direct_source_registry_same( 'rejected', $mismatch['state'], 'Admission mismatch is rejected.' );
direct_source_registry_same( 'admission_mismatch', $mismatch['reason'], 'Admission mismatch has a finite reason.' );
direct_source_registry_same( 1, $source->calls['descriptor'], 'Admission mismatch does not call the source.' );

$invalid_request = $registry->resolve( strtoupper( $admission['source_uuid'] ), 'local_mount', 7 );
direct_source_registry_same( 'invalid_request', $invalid_request['reason'], 'Malformed UUID requests are rejected before source access.' );
$invalid_request = $registry->resolve( $admission['source_uuid'], 'webdav', 7 );
direct_source_registry_same( 'invalid_request', $invalid_request['reason'], 'Unsupported source types are rejected before source access.' );
$invalid_request = $registry->resolve( $admission['source_uuid'], 'local_mount', '7' );
direct_source_registry_same( 'invalid_request', $invalid_request['reason'], 'Non-integer generations are rejected before source access.' );
$missing = $registry->resolve( '123e4567-e89b-42d3-a456-426614174001', 'local_mount', 7 );
direct_source_registry_same( 'source_not_registered', $missing['reason'], 'Unknown source UUIDs are rejected.' );
direct_source_registry_same( 1, $source->calls['descriptor'], 'Unknown sources do not call a source operation.' );

direct_source_registry_throws(
	static function () use ( $source, $admission, $class ): void {
		new $class(
			array(
				array( 'source' => $source, 'admission' => $admission ),
				array( 'source' => new Direct_Source_Registry_Test_Source( direct_source_registry_descriptor() ), 'admission' => $admission ),
			)
		);
	},
	'Duplicate source UUIDs must fail construction.'
);
direct_source_registry_throws(
	static function () use ( $source, $class ): void {
		new $class( array( array( 'source' => $source, 'admission' => array() ) ) );
	},
	'Malformed admissions must fail construction.'
);
direct_source_registry_throws(
	static function () use ( $admission, $class ): void {
		new $class( array( array( 'source' => new stdClass(), 'admission' => $admission ) ) );
	},
	'Non-source candidates must fail construction.'
);

$descriptor_cases = array(
	'mismatch' => array( 'source_id' => '123e4567-e89b-42d3-a456-426614174001' ),
	'disabled' => array( 'enabled' => false ),
	'unready' => array(
		'readiness' => array(
			'schema_version' => 1,
			'state' => 'unavailable',
			'reason_code' => 'not_ready',
			'configuration_generation' => 7,
			'checked_at' => '2026-08-28 12:00:00',
		),
	),
	'malformed' => array( 'label' => array( 'secret' => 'must not escape' ) ),
	'padded_label' => array( 'label' => ' Research Library' ),
	'capabilities' => array( 'capabilities' => array( 'stat', 'read', 'discover' ) ),
	'readiness_generation' => array(
		'readiness' => array(
			'schema_version' => 1,
			'state' => 'ready',
			'reason_code' => 'accepted',
			'configuration_generation' => 8,
			'checked_at' => '2026-08-28 12:00:00',
		),
	),
	'empty_checked_at' => array(
		'readiness' => array(
			'schema_version' => 1,
			'state' => 'ready',
			'reason_code' => 'accepted',
			'configuration_generation' => 7,
			'checked_at' => '',
		),
	),
	'impossible_checked_at' => array(
		'readiness' => array(
			'schema_version' => 1,
			'state' => 'ready',
			'reason_code' => 'accepted',
			'configuration_generation' => 7,
			'checked_at' => '2026-99-99 12:00:00',
		),
	),
);
foreach ( $descriptor_cases as $label => $overrides ) {
	$case_source = new Direct_Source_Registry_Test_Source( direct_source_registry_descriptor( $overrides ) );
	$case_registry = new $class( array( array( 'source' => $case_source, 'admission' => $admission ) ) );
	$result = $case_registry->resolve( $admission['source_uuid'], 'local_mount', 7 );
	direct_source_registry_same( 'rejected', $result['state'], "{$label} descriptors are rejected." );
	direct_source_registry_same( array( 'state', 'reason' ), array_keys( $result ), "{$label} failures are redacted." );
	direct_source_registry_same( 1, $case_source->calls['descriptor'], "{$label} resolution calls descriptor once." );
	direct_source_registry_same( 0, $case_source->calls['capabilities'], "{$label} resolution does not call capabilities." );
	direct_source_registry_same( 0, $case_source->calls['readiness'], "{$label} resolution does not call readiness." );
	direct_source_registry_same( 0, $case_source->calls['discover'], "{$label} resolution does not call discover." );
	direct_source_registry_same( 0, $case_source->calls['stat'], "{$label} resolution does not call stat." );
	direct_source_registry_same( 0, $case_source->calls['open_read'], "{$label} resolution does not call open_read." );
}

$throwing_source = new Direct_Source_Registry_Test_Source( direct_source_registry_descriptor() );
$throwing_source->throw_descriptor = true;
$throwing_registry = new $class( array( array( 'source' => $throwing_source, 'admission' => $admission ) ) );
$thrown = $throwing_registry->resolve( $admission['source_uuid'], 'local_mount', 7 );
direct_source_registry_same( 'rejected', $thrown['state'], 'Throwing descriptors are rejected.' );
direct_source_registry_same( 'descriptor_failed', $thrown['reason'], 'Throwing descriptors have a finite redacted reason.' );
direct_source_registry_same( 1, $throwing_source->calls['descriptor'], 'Throwing descriptors are called once.' );
direct_source_registry_assert( false === strpos( serialize( $thrown ), 'descriptor secret' ), 'Descriptor exception text never escapes.' );

echo "direct-source-registry: ok\n";
