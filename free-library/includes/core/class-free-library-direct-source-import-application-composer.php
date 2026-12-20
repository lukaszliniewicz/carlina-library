<?php
/**
 * Require-only trusted composition for one direct-source application.
 *
 * This class is deliberately detached from plugin bootstrap, routes, jobs,
 * policy, and delivery.  It coordinates the already protected registry and
 * application journal, and performs one source stat between their database
 * operations.  The locator is trusted-process material only and is never
 * returned or persisted.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! interface_exists( 'Free_Library_Catalogue_Source' ) ) {
	require_once __DIR__ . '/interface-free-library-catalogue-source.php';
}
if ( ! class_exists( 'Free_Library_Direct_Source_Registry', false ) ) {
	require_once __DIR__ . '/class-free-library-direct-source-registry.php';
}
if ( ! class_exists( 'Free_Library_Direct_Source_Admission_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-direct-source-admission-contract.php';
}
if ( ! class_exists( 'Free_Library_Direct_Source_Import_Application_Execution_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-direct-source-import-application-execution-contract.php';
}
if ( ! class_exists( 'Free_Library_Source_Import_Direct_Probe_Authority_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-import-direct-probe-authority-contract.php';
}
if ( ! class_exists( 'Free_Library_Source_Import_Application_Journal_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-import-application-journal-contract.php';
}
if ( ! class_exists( 'Free_Library_Source_Canonical_JSON', false ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}

/**
 * Coordinate direct-source application through the registry and journal ports.
 */
final class Free_Library_Direct_Source_Import_Application_Composer {
	const SCHEMA_VERSION = 1;

	/**
	 * Registry used to resolve source admissions.
	 *
	 * @var object
	 */
	private $registry;

	/**
	 * Journal used for prepare, probe, and finalize calls.
	 *
	 * @var object
	 */
	private $journal;

	/**
	 * Dependency-only construction.  Neither dependency is called here.
	 *
	 * Object types are intentionally structural so acceptance tests and future
	 * trusted compositions can provide narrow seams without subclassing the
	 * final registry or journal.
	 *
	 * @param object $registry A Free_Library_Direct_Source_Registry-compatible registry.
	 * @param object $journal A Free_Library_Source_Import_Application_Journal-compatible journal.
	 * @throws InvalidArgumentException When a required dependency lacks the supported methods.
	 */
	public function __construct( object $registry, object $journal ) {
		if ( ! method_exists( $registry, 'resolve' ) ) {
			throw new InvalidArgumentException( 'Invalid direct-source registry.' );
		}
		if ( ! method_exists( $journal, 'prepare_direct' ) || ! method_exists( $journal, 'load_direct_probe_authority' ) || ! method_exists( $journal, 'finalize_direct_binding' ) ) {
			throw new InvalidArgumentException( 'Invalid direct-source application journal.' );
		}
		$this->registry = $registry;
		$this->journal  = $journal;
	}

	/**
	 * Describe the composer schema and its require-only posture.
	 *
	 * @return array<string,mixed> The finite schema and posture descriptor.
	 */
	public static function schema(): array {
		return array(
			'schema_version'       => self::SCHEMA_VERSION,
			'posture'              => 'require_only_trusted_direct_source_composition',
			'transport_safe'       => false,
			'byte_work'            => false,
			'policy'               => false,
			'runtime_registration' => false,
			'flow'                 => array( 'registry_prepare', 'journal_prepare', 'journal_probe', 'registry_stat_reproof', 'source_stat', 'journal_finalize' ),
			'forbidden'            => array( 'open_read', 'source_bytes', 'path_persistence', 'path_logging', 'policy_evaluation', 'route', 'job', 'handler', 'provider_upload', 'provider_delete' ),
		);
	}

	/**
	 * Execute or exactly replay one direct-source application.
	 *
	 * The actor is authenticated out of band.  The command is the existing
	 * path-free direct prepare envelope; all locator and observation material
	 * is derived only after the journal's protected probe succeeds.
	 *
	 * @param array<string,mixed> $request Path-free direct prepare request.
	 * @param mixed               $actor Authenticated actor supplied out of band.
	 * @return array<string,mixed> Finite result descriptor for the application operation.
	 */
	public function execute( array $request, $actor ): array {
		$command = Free_Library_Direct_Source_Import_Application_Execution_Contract::validate_prepare( $request );
		if ( null === $command ) {
			return self::result( 'failed', null, 'invalid_request' );
		}
		if ( ! Free_Library_Source_Import_Application_Journal_Contract::valid_positive_int( $actor ) ) {
			return self::result( 'failed', null, 'invalid_request' );
		}
		if ( $actor !== $command['intent']['actor'] ) {
			return self::result( 'failed', null, 'forbidden' );
		}

		$admission = $command['admission'];
		$resolved  = $this->resolve( $admission );
		if ( 'accepted' !== ( $resolved['state'] ?? null ) ) {
			return self::registry_failure( $resolved );
		}
		if ( ! self::same_admission( $admission, $resolved['admission'] ) ) {
			return self::result( 'conflict', null, 'conflict' );
		}

		$prepared = $this->call_journal( 'prepare_direct', $command, $actor );
		if ( ! self::valid_journal_result( $prepared ) ) {
			return self::result( 'unavailable', null, 'transient_failure' );
		}
		if ( 'ok' !== $prepared['state'] ) {
			return $prepared;
		}
		$application = $prepared['application'];
		if ( ! self::valid_direct_application( $application ) ) {
			return self::result( 'unavailable', null, 'transient_failure' );
		}

		$probe_request = array(
			'schema_version'    => self::SCHEMA_VERSION,
			'application_ref'   => $application['application_ref'],
			'expected_revision' => 1,
			'admission'         => $admission,
		);
		$probe         = $this->call_journal( 'load_direct_probe_authority', $probe_request, $actor );
		if ( ! self::valid_journal_probe_result( $probe ) ) {
			return self::result( 'unavailable', $application, 'transient_failure' );
		}
		if ( 'ok' !== $probe['state'] ) {
			return self::with_application( $probe, $application );
		}
		$authority = $probe['authority'];
		if ( ! self::valid_probe_authority( $authority, $application, $admission ) ) {
			return self::result( 'conflict', $application, 'conflict' );
		}

		/*
		 * Re-resolve immediately before source I/O.  The complete admission is
		 * compared byte-for-byte in canonical array order; the journal probe also
		 * binds source UUID and generation into its protected authority.
		 */
		$fresh = $this->resolve( $admission );
		if ( 'accepted' !== ( $fresh['state'] ?? null ) ) {
			return self::with_application( self::registry_failure( $fresh ), $application );
		}
		if ( ! self::same_admission( $admission, $fresh['admission'] ) || ! self::same_admission( $resolved['admission'], $fresh['admission'] ) || $fresh['admission']['source_uuid'] !== $authority['source_uuid'] || $fresh['admission']['source_configuration_generation'] !== $authority['source_configuration_generation'] ) {
			return self::result( 'conflict', $application, 'conflict' );
		}
		$source = $fresh['source'];
		if ( ! $source instanceof Free_Library_Catalogue_Source ) {
			return self::result( 'unavailable', $application, 'transient_failure' );
		}

		$reference = self::source_object_reference( $authority );
		if ( null === $reference ) {
			return self::result( 'conflict', $application, 'conflict' );
		}
		try {
			$stat = $source->stat( $reference );
		} catch ( Throwable $exception ) {
			return self::result( 'unavailable', $application, 'transient_failure' );
		}
		$observation = self::parse_stat( $stat, $reference, $authority );
		if ( 'accepted' !== ( $observation['reason_code'] ?? null ) ) {
			return self::with_application( $observation, $application );
		}

		$receipt = self::finalization_receipt( $application, $authority, $admission );
		if ( null === $receipt ) {
			return self::result( 'unavailable', $application, 'transient_failure' );
		}
		$finalized = $this->call_journal( 'finalize_direct_binding', $receipt, $actor );
		if ( ! self::valid_journal_result( $finalized ) ) {
			return self::result( 'unavailable', $application, 'transient_failure' );
		}
		if ( 'ok' === $finalized['state'] ) {
			$terminal = $finalized['application'];
			if ( ! self::valid_direct_application( $terminal ) || 'applied' !== $terminal['lifecycle_state'] || 2 !== $terminal['revision'] || $terminal['application_ref'] !== $application['application_ref'] ) {
				return self::result( 'unavailable', $application, 'transient_failure' );
			}
			return $finalized;
		}
		return self::with_application( $finalized, $application );
	}

	/**
	 * Resolve one exact server admission through the detached registry.
	 *
	 * @param array<string,mixed> $admission Complete source admission to check.
	 * @return array<string,mixed> Accepted registry result or normalized rejection data.
	 */
	private function resolve( array $admission ): array {
		try {
			$result = $this->registry->resolve( $admission['source_uuid'], $admission['source_type'], $admission['source_configuration_generation'] );
		} catch ( Throwable $exception ) {
			return array(
				'state'  => 'rejected',
				'reason' => 'descriptor_failed',
			);
		}
		if ( ! is_array( $result ) ) {
			return array(
				'state'  => 'rejected',
				'reason' => 'descriptor_failed',
			);
		}
		if ( 'accepted' !== ( $result['state'] ?? null ) ) {
			return array(
				'state'  => 'rejected',
				'reason' => is_string( $result['reason'] ?? null ) ? $result['reason'] : 'descriptor_failed',
			);
		}
		if ( array_keys( $result ) !== array( 'state', 'reason', 'source', 'admission', 'admission_fingerprint' ) || 'accepted' !== $result['reason'] || ! $result['source'] instanceof Free_Library_Catalogue_Source || ! is_array( $result['admission'] ) || ! Free_Library_Direct_Source_Admission_Contract::validate_complete_admission( $result['admission'] ) || ! Free_Library_Source_Import_Direct_Probe_Authority_Contract::valid_fingerprint( $result['admission_fingerprint'] ?? null ) || ! hash_equals( $result['admission']['admission_fingerprint'], $result['admission_fingerprint'] ) ) {
			return array(
				'state'  => 'rejected',
				'reason' => 'descriptor_failed',
			);
		}
		return $result;
	}

	/**
	 * Call one journal method and keep exceptions inside the finite boundary.
	 *
	 * @param string              $method Journal method name to invoke.
	 * @param array<string,mixed> $command Command data passed to the journal method.
	 * @param mixed               $actor Authenticated actor supplied out of band.
	 * @return array<string,mixed> Array result returned by the journal method.
	 */
	private function call_journal( string $method, array $command, $actor ): array {
		try {
			$result = $this->journal->{$method}( $command, $actor );
		} catch ( Throwable $exception ) {
			return array();
		}
		return is_array( $result ) ? $result : array();
	}

	/**
	 * Check a result against the journal result contract.
	 *
	 * @param array<string,mixed> $result Dependency result to validate or normalize.
	 * @return bool Whether the result satisfies the journal contract.
	 */
	private static function valid_journal_result( array $result ): bool {
		return Free_Library_Source_Import_Application_Journal_Contract::valid_result( $result );
	}

	/**
	 * Check the journal probe result fields and state.
	 *
	 * @param array<string,mixed> $result Dependency result to validate or normalize.
	 * @return bool Whether the probe result has an accepted structure.
	 */
	private static function valid_journal_probe_result( array $result ): bool {
		$keys = array( 'schema_version', 'state', 'authority', 'reason_code' );
		if ( array_keys( $result ) !== $keys || self::SCHEMA_VERSION !== ( $result['schema_version'] ?? null ) ) {
			return false;
		}
		if ( 'ok' !== ( $result['state'] ?? null ) ) {
			return in_array( $result['state'] ?? null, array( 'failed', 'conflict', 'unavailable' ), true )
				&& null === ( $result['authority'] ?? null )
				&& self::finite_reason( $result['reason_code'] ?? null )
				&& 'accepted' !== $result['reason_code'];
		}
		return 'accepted' === ( $result['reason_code'] ?? null ) && is_array( $result['authority'] ?? null );
	}

	/**
	 * Validate the direct application descriptor returned by the journal.
	 *
	 * @param mixed $application Application descriptor being checked or returned.
	 * @return bool Whether the application descriptor has an allowed direct lifecycle state.
	 */
	private static function valid_direct_application( $application ): bool {
		return Free_Library_Source_Import_Application_Journal_Contract::valid_descriptor( $application )
			&& Free_Library_Source_Import_Application_Contract::BIND_SOURCE_OBJECT === $application['strategy']
			&& ( ( 'prepared' === $application['lifecycle_state'] && 1 === $application['revision'] ) || ( 'applied' === $application['lifecycle_state'] && 2 === $application['revision'] ) );
	}

	/**
	 * Validate probe authority against the application and admission.
	 *
	 * @param array<string,mixed> $authority Journal authority value to validate.
	 * @param array<string,mixed> $application Application descriptor being checked or returned.
	 * @param array<string,mixed> $admission Complete source admission to check.
	 * @return bool Whether the authority matches the application and admission.
	 */
	private static function valid_probe_authority( array $authority, array $application, array $admission ): bool {
		$keys = array( 'application', 'application_fingerprint', 'scan_ref', 'entry_fingerprint', 'source_uuid', 'source_object_id', 'source_configuration_generation', 'source_object_observation_revision', 'expected_size_bytes', 'expected_etag_fingerprint', 'locator_ref', 'locator_fingerprint' );
		return array_keys( $authority ) === $keys
			&& array_key_exists( 'application', $authority )
			&& self::valid_direct_application( $authority['application'] )
			&& $authority['application']['application_ref'] === $application['application_ref']
			&& $authority['application']['revision'] === $application['revision']
			&& Free_Library_Source_Import_Direct_Probe_Authority_Contract::valid_fingerprint( $authority['application_fingerprint'] ?? null )
			&& Free_Library_Source_Analysis_Evidence_Contract::valid_scan_ref( $authority['scan_ref'] ?? null )
			&& Free_Library_Source_Import_Direct_Probe_Authority_Contract::valid_fingerprint( $authority['entry_fingerprint'] ?? null )
			&& Free_Library_Direct_Source_Admission_Contract::valid_uuid( $authority['source_uuid'] ?? null )
			&& $authority['source_uuid'] === $admission['source_uuid']
			&& Free_Library_Direct_Source_Admission_Contract::valid_positive_int( $authority['source_configuration_generation'] ?? null )
			&& $authority['source_configuration_generation'] === $admission['source_configuration_generation']
			&& Free_Library_Source_Import_Direct_Probe_Authority_Contract::valid_locator( $authority['locator_ref'] ?? null )
			&& Free_Library_Source_Import_Direct_Probe_Authority_Contract::valid_fingerprint( $authority['locator_fingerprint'] ?? null )
			&& hash_equals( hash( 'sha256', $authority['locator_ref'] ), $authority['locator_fingerprint'] )
			&& Free_Library_Direct_Source_Admission_Contract::valid_uuid( $authority['source_object_id'] ?? null )
			&& Free_Library_Direct_Source_Admission_Contract::valid_positive_int( $authority['source_object_observation_revision'] ?? null )
			&& Free_Library_Source_Import_Direct_Probe_Authority_Contract::valid_size_bytes( $authority['expected_size_bytes'] ?? null )
			&& Free_Library_Source_Import_Direct_Probe_Authority_Contract::valid_fingerprint( $authority['expected_etag_fingerprint'] ?? null );
	}

	/**
	 * Derive the source-object reference accepted by local-mount source stat().
	 *
	 * @param array<string,mixed> $authority Journal authority value to validate.
	 * @return array<string,mixed>|null Validated source-object reference, or null when identity validation fails.
	 */
	private static function source_object_reference( array $authority ): ?array {
		$identity = self::identity_fingerprint( $authority['source_uuid'], $authority['locator_ref'] );
		if ( null === $identity ) {
			return null;
		}
		$reference = array(
			'schema_version'                  => self::SCHEMA_VERSION,
			'source_id'                       => $authority['source_uuid'],
			'source_configuration_generation' => $authority['source_configuration_generation'],
			'identity_kind'                   => 'source_locator',
			'identity_fingerprint'            => $identity,
			'locator_ref'                     => $authority['locator_ref'],
			'locator_fingerprint'             => $authority['locator_fingerprint'],
			'observation_revision'            => $authority['source_object_observation_revision'],
		);
		return $reference;
	}

	/**
	 * Validate one stat result without returning its source metadata.
	 *
	 * @param mixed               $stat Source stat result to validate.
	 * @param array<string,mixed> $reference Source-object reference used for stat.
	 * @param array<string,mixed> $authority Journal authority value to validate.
	 * @return array<string,mixed> Finite stat result without source metadata.
	 */
	private static function parse_stat( $stat, array $reference, array $authority ): array {
		if ( ! is_array( $stat ) || array_keys( $stat ) !== array( 'schema_version', 'state', 'observation', 'reason_code' ) || self::SCHEMA_VERSION !== ( $stat['schema_version'] ?? null ) ) {
			return self::result( 'unavailable', null, 'transient_failure' );
		}
		if ( 'ok' !== $stat['state'] ) {
			if ( null !== ( $stat['observation'] ?? null ) || ! in_array( $stat['state'] ?? null, array( 'failed', 'conflict', 'unavailable' ), true ) || ! self::finite_reason( $stat['reason_code'] ?? null ) || 'accepted' === $stat['reason_code'] ) {
				return self::result( 'unavailable', null, 'transient_failure' );
			}
			return self::result( 'conflict' === $stat['state'] ? 'conflict' : ( 'failed' === $stat['state'] ? 'failed' : 'unavailable' ), null, $stat['reason_code'] );
		}
		$observation = $stat['observation'] ?? null;
		$keys        = array( 'schema_version', 'source_object_ref', 'display_name', 'media_type', 'size_bytes', 'modified_at', 'etag_fingerprint', 'checksum_fingerprint' );
		if ( 'accepted' !== ( $stat['reason_code'] ?? null ) || ! is_array( $observation ) || array_keys( $observation ) !== $keys || self::SCHEMA_VERSION !== ( $observation['schema_version'] ?? null ) || ( $observation['source_object_ref'] ?? null ) !== $reference || ! is_string( $observation['display_name'] ?? null ) || '' === $observation['display_name'] || ! is_string( $observation['media_type'] ?? null ) || '' === $observation['media_type'] || ! self::valid_timestamp( $observation['modified_at'] ?? null ) || ! Free_Library_Source_Import_Direct_Probe_Authority_Contract::valid_size_bytes( $observation['size_bytes'] ?? null ) || ! Free_Library_Source_Import_Direct_Probe_Authority_Contract::valid_fingerprint( $observation['etag_fingerprint'] ?? null ) || null !== ( $observation['checksum_fingerprint'] ?? null ) ) {
			return self::result( 'unavailable', null, 'transient_failure' );
		}
		if ( $observation['size_bytes'] !== $authority['expected_size_bytes'] || ! hash_equals( $observation['etag_fingerprint'], $authority['expected_etag_fingerprint'] ) ) {
			return self::result( 'conflict', null, 'conflict' );
		}
		return array(
			'state'       => 'ok',
			'reason_code' => 'accepted',
		);
	}

	/**
	 * Build and validate the direct-binding finalization receipt.
	 *
	 * @param array<string,mixed> $application Application descriptor being checked or returned.
	 * @param array<string,mixed> $authority Journal authority value to validate.
	 * @param array<string,mixed> $admission Complete source admission to check.
	 * @return array<string,mixed>|null Validated finalization receipt, or null when validation fails.
	 */
	private static function finalization_receipt( array $application, array $authority, array $admission ): ?array {
		$receipt = array(
			'schema_version'                     => self::SCHEMA_VERSION,
			'application_ref'                    => $application['application_ref'],
			'expected_revision'                  => 1,
			'source_uuid'                        => $authority['source_uuid'],
			'source_object_id'                   => $authority['source_object_id'],
			'source_configuration_generation'    => $authority['source_configuration_generation'],
			'source_object_observation_revision' => $authority['source_object_observation_revision'],
			'expected_size_bytes'                => $authority['expected_size_bytes'],
			'expected_etag_fingerprint'          => $authority['expected_etag_fingerprint'],
			'admission'                          => $admission,
		);
		return Free_Library_Direct_Source_Import_Application_Execution_Contract::validate_finalization_receipt( $receipt );
	}

	/**
	 * Compare two validated complete admission descriptors.
	 *
	 * @param array<string,mixed> $left First admission descriptor to compare.
	 * @param array<string,mixed> $right Second admission descriptor to compare.
	 * @return bool Whether both inputs normalize to the same complete admission.
	 */
	private static function same_admission( array $left, array $right ): bool {
		$left  = Free_Library_Direct_Source_Admission_Contract::validate_complete_admission( $left );
		$right = Free_Library_Direct_Source_Admission_Contract::validate_complete_admission( $right );
		return is_array( $left ) && is_array( $right ) && $left === $right;
	}

	/**
	 * Map a registry failure to the composer result vocabulary.
	 *
	 * @param mixed $result Dependency result to validate or normalize.
	 * @return array<string,mixed> Composer result mapped from the registry reason.
	 */
	private static function registry_failure( $result ): array {
		$reason = is_array( $result ) && is_string( $result['reason'] ?? null ) ? $result['reason'] : 'descriptor_failed';
		$map    = array(
			'invalid_request'       => array( 'failed', 'invalid_request' ),
			'source_not_registered' => array( 'unavailable', 'not_found' ),
			'admission_mismatch'    => array( 'conflict', 'conflict' ),
			'source_mismatch'       => array( 'conflict', 'conflict' ),
			'malformed_descriptor'  => array( 'unavailable', 'not_ready' ),
			'source_disabled'       => array( 'unavailable', 'not_ready' ),
			'source_not_ready'      => array( 'unavailable', 'not_ready' ),
			'descriptor_failed'     => array( 'unavailable', 'transient_failure' ),
		);
		$mapped = $map[ $reason ] ?? $map['descriptor_failed'];
		return self::result( $mapped[0], null, $mapped[1] );
	}

	/**
	 * Attach an application descriptor to a non-success result.
	 *
	 * @param array<string,mixed>      $result Dependency result to validate or normalize.
	 * @param array<string,mixed>|null $application Application descriptor being checked or returned.
	 * @return array<string,mixed> Result descriptor with the supplied application when applicable.
	 */
	private static function with_application( array $result, ?array $application ): array {
		if ( 'ok' === ( $result['state'] ?? null ) ) {
			return $result;
		}
		return self::result( $result['state'] ?? 'unavailable', $application, self::finite_reason( $result['reason_code'] ?? null ) ? $result['reason_code'] : 'transient_failure' );
	}

	/**
	 * Check whether a reason is in the composer result vocabulary.
	 *
	 * @param mixed $value Value to validate.
	 * @return bool Whether the reason belongs to the allowed vocabulary.
	 */
	private static function finite_reason( $value ): bool {
		return is_string( $value ) && in_array( $value, array( 'accepted', 'invalid_request', 'forbidden', 'not_ready', 'not_found', 'conflict', 'transient_failure', 'rollback_unconfirmed' ), true );
	}

	/**
	 * Validate the accepted UTC timestamp representation.
	 *
	 * @param mixed $value Value to validate.
	 * @return bool Whether the value is a valid UTC timestamp in the accepted format.
	 */
	private static function valid_timestamp( $value ): bool {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value ) || 1000 > (int) substr( $value, 0, 4 ) ) {
			return false;
		}
		try {
			$date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, new DateTimeZone( 'UTC' ) );
		} catch ( Throwable $exception ) {
			return false;
		}
		return false !== $date && $date->format( 'Y-m-d H:i:s' ) === $value;
	}

	/**
	 * Derive the fingerprint for a source UUID and locator.
	 *
	 * @param mixed $source_uuid Source UUID included in the identity input.
	 * @param mixed $locator Trusted locator reference included in the identity input.
	 * @return string|null Identity fingerprint, or null when either input is invalid.
	 */
	private static function identity_fingerprint( $source_uuid, $locator ): ?string {
		if ( ! Free_Library_Direct_Source_Admission_Contract::valid_uuid( $source_uuid ) || ! Free_Library_Source_Import_Direct_Probe_Authority_Contract::valid_locator( $locator ) ) {
			return null;
		}
		$encoded = Free_Library_Source_Canonical_JSON::encode(
			array(
				'identity_kind'  => 'source_locator',
				'locator_ref'    => $locator,
				'schema_version' => self::SCHEMA_VERSION,
				'source_id'      => $source_uuid,
			)
		);
		return 'accepted' === ( $encoded['state'] ?? null ) && is_string( $encoded['payload'] ?? null ) ? hash( 'sha256', $encoded['payload'] ) : null;
	}

	/**
	 * Build a finite direct-source application result descriptor.
	 *
	 * @param string $state Expected or returned lifecycle state.
	 * @param mixed  $application Application descriptor being checked or returned.
	 * @param string $reason Reason code to validate or return.
	 * @return array<string,mixed> Transport-redacted result descriptor.
	 */
	private static function result( string $state, $application, string $reason ): array {
		$states = array( 'ok', 'failed', 'conflict', 'unavailable' );
		$state  = in_array( $state, $states, true ) ? $state : 'unavailable';
		if ( 'ok' === $state ) {
			return array(
				'schema_version' => self::SCHEMA_VERSION,
				'state'          => 'unavailable',
				'application'    => null,
				'reason_code'    => 'transient_failure',
			);
		}
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => $state,
			'application'    => is_array( $application ) ? $application : null,
			'reason_code'    => self::finite_reason( $reason ) && 'accepted' !== $reason ? $reason : 'transient_failure',
		);
	}
}
