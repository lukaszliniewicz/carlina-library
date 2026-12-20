<?php
/**
 * Require-only detached composition for one trusted local source stat.
 *
 * Database authority is loaded and finalized by the retention journal.  This
 * class performs the one provider stat between those operations and never
 * opens or reads source bytes.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! interface_exists( 'Free_Library_Catalogue_Source' ) ) {
	require_once __DIR__ . '/interface-free-library-catalogue-source.php';
}
if ( ! class_exists( 'Free_Library_Direct_Source_Admission_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-direct-source-admission-contract.php';
}
if ( ! class_exists( 'Free_Library_Direct_Source_Registry', false ) ) {
	require_once __DIR__ . '/class-free-library-direct-source-registry.php';
}
if ( ! class_exists( 'Free_Library_Source_Retention_Journal_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-retention-journal-contract.php';
}
if ( ! class_exists( 'Free_Library_Source_Retention_Local_Stat_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-retention-local-stat-contract.php';
}

/** Compose one local-stat result using journal authority and source admission. */
final class Free_Library_Source_Retention_Local_Stat_Composer {
	const SCHEMA_VERSION = 1;

	/**
	 * Direct-source registry dependency.
	 *
	 * @var object
	 */
	private $registry;

	/**
	 * Source-retention journal dependency.
	 *
	 * @var object
	 */
	private $journal;

	/**
	 * Structural dependency-only construction.  Neither dependency is called.
	 *
	 * @param object $registry Direct-source registry-compatible dependency.
	 * @param object $journal Retention journal-compatible dependency.
	 * @throws InvalidArgumentException If a dependency lacks required methods.
	 */
	public function __construct( object $registry, object $journal ) {
		if ( ! method_exists( $registry, 'resolve' ) ) {
			throw new InvalidArgumentException( 'Invalid direct-source registry.' );
		}
		if ( ! method_exists( $journal, 'load_local_stat_authority' ) || ! method_exists( $journal, 'finalize_local_stat_fact' ) ) {
			throw new InvalidArgumentException( 'Invalid source-retention journal.' );
		}
		$this->registry = $registry;
		$this->journal  = $journal;
	}

	/** Return the local-stat composition schema.
	 *
	 * @return array<string,mixed> Schema fields for this composition.
	 */
	public static function schema(): array {
		return array(
			'schema_version'       => self::SCHEMA_VERSION,
			'posture'              => 'require_only_detached_trusted_local_stat_composition',
			'transport_safe'       => false,
			'transport_free'       => true,
			'provider_io'          => true,
			'persistence'          => false,
			'policy'               => false,
			'action'               => false,
			'runtime_registration' => false,
			'flow'                 => array( 'journal_authority', 'registry_resolve', 'source_stat', 'journal_finalize' ),
			'calls'                => array(
				'stat'      => 1,
				'open_read' => 0,
				'read'      => 0,
			),
			'forbidden'            => array( 'open_read', 'read', 'source_bytes', 'path_persistence', 'path_logging', 'policy_evaluation', 'confirmation', 'quarantine', 'delete', 'detach', 'route', 'job', 'runtime_registration' ),
		);
	}

	/**
	 * Record one provider-established local stat fact or exact no-fact result.
	 *
	 * @param array<string,mixed> $request Request payload for the local-stat fact.
	 * @return array<string,mixed> Result returned by the local-stat contract.
	 */
	public function record( array $request ): array {
		$validated = Free_Library_Source_Retention_Local_Stat_Contract::validate_request( $request );
		if ( null === $validated ) {
			return self::result( 'failed', 'invalid_request' );
		}

		$authority_result = $this->call_journal( 'load_local_stat_authority', $validated );
		if ( ! Free_Library_Source_Retention_Local_Stat_Contract::valid_result( $authority_result ) ) {
			return self::result( 'unavailable', 'transient_failure' );
		}
		if ( 'ok' !== $authority_result['state'] ) {
			return self::result( $authority_result['state'], $authority_result['reason_code'] );
		}
		if ( null !== $authority_result['fact'] ) {
			return $authority_result['fact'];
		}
		$authority = $authority_result['authority'];
		if ( ! is_array( $authority ) ) {
			return self::result( 'unavailable', 'transient_failure' );
		}

		$resolved = $this->resolve( $authority );
		if ( 'accepted' !== ( $resolved['state'] ?? null ) ) {
			return self::registry_failure( $resolved );
		}
		if ( ! self::same_admission( $resolved['admission'], $authority ) ) {
			return self::result( 'conflict', 'conflict' );
		}
		$source    = $resolved['source'];
		$reference = Free_Library_Source_Retention_Local_Stat_Contract::source_object_ref_from_authority( $authority );
		if ( null === $reference || ! $source instanceof Free_Library_Catalogue_Source ) {
			return self::result( 'conflict', 'conflict' );
		}

		try {
			$stat = $source->stat( $reference );
		} catch ( Throwable $exception ) {
			return self::result( 'unavailable', 'transient_failure' );
		}
		$receipt_material = self::receipt_material( $stat, $authority, $reference );
		if ( 'receipt' !== ( $receipt_material['kind'] ?? null ) ) {
			return self::result( $receipt_material['state'], $receipt_material['reason_code'] );
		}
		$receipt = Free_Library_Source_Retention_Local_Stat_Contract::materialize_receipt( $receipt_material['receipt'] );
		if ( null === $receipt ) {
			return self::result( 'unavailable', 'transient_failure' );
		}
		$finalized = $this->call_journal( 'finalize_local_stat_fact', $receipt );
		return Free_Library_Source_Retention_Journal_Contract::valid_result( $finalized ) ? $finalized : self::result( 'unavailable', 'transient_failure' );
	}

	/**
	 * Resolve one exact server admission immediately before source I/O.
	 *
	 * @param array<string,mixed> $authority Authority loaded from the retention journal.
	 * @return array<string,mixed> Registry resolution result.
	 */
	private function resolve( array $authority ): array {
		try {
			$result = $this->registry->resolve( $authority['source_uuid'], $authority['source_type'], $authority['source_configuration_generation'] );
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
		if ( array_keys( $result ) !== array( 'state', 'reason', 'source', 'admission', 'admission_fingerprint' )
			|| 'accepted' !== $result['reason']
			|| ! $result['source'] instanceof Free_Library_Catalogue_Source
			|| ! is_array( $result['admission'] )
			|| null === Free_Library_Direct_Source_Admission_Contract::validate_complete_admission( $result['admission'] )
			|| ! Free_Library_Source_Retention_Local_Stat_Contract::valid_fingerprint( $result['admission_fingerprint'] ?? null )
			|| ! hash_equals( $result['admission']['admission_fingerprint'], $result['admission_fingerprint'] ) ) {
			return array(
				'state'  => 'rejected',
				'reason' => 'descriptor_failed',
			);
		}
		return $result;
	}

	/** Compare a registry admission with the loaded journal authority.
	 *
	 * @param array<string,mixed> $admission Complete admission returned by the registry.
	 * @param array<string,mixed> $authority Authority loaded from the retention journal.
	 * @return bool Whether the selected admission fields match.
	 */
	private static function same_admission( array $admission, array $authority ): bool {
		$validated = Free_Library_Direct_Source_Admission_Contract::validate_complete_admission( $admission );
		return is_array( $validated )
			&& $validated['source_uuid'] === $authority['source_uuid']
			&& $validated['source_type'] === $authority['source_type']
			&& $validated['source_configuration_generation'] === $authority['source_configuration_generation']
			&& $validated['admission_fingerprint'] === $authority['admission_fingerprint'];
	}

	/**
	 * Parse only the exact source stat envelope and turn it into receipt
	 * material.  The observation body is deliberately not retained.
	 *
	 * @param mixed               $stat Provider result returned by the source stat call.
	 * @param array<string,mixed> $authority Authority loaded from the retention journal.
	 * @param array<string,mixed> $reference Source-object reference used for the stat call.
	 * @return array<string,mixed> Receipt material or a finite failure result.
	 */
	private static function receipt_material( $stat, array $authority, array $reference ): array {
		if ( ! is_array( $stat ) || array_keys( $stat ) !== array( 'schema_version', 'state', 'observation', 'reason_code' ) || self::SCHEMA_VERSION !== ( $stat['schema_version'] ?? null ) ) {
			return self::result( 'unavailable', 'transient_failure' );
		}
		$state  = $stat['state'] ?? null;
		$reason = $stat['reason_code'] ?? null;
		if ( 'ok' !== $state ) {
			if ( 'unavailable' === $state && 'not_found' === $reason && null === ( $stat['observation'] ?? null ) ) {
				return array(
					'kind'    => 'receipt',
					'receipt' => self::receipt_base( $authority, 'not_found', null, null ),
				);
			}
			if ( 'unavailable' === $state && in_array( $reason, array( 'not_ready', 'transient_failure' ), true ) && null === ( $stat['observation'] ?? null ) ) {
				return array(
					'kind'    => 'receipt',
					'receipt' => self::receipt_base( $authority, 'unavailable', null, null ),
				);
			}
			if ( 'failed' === $state && in_array( $reason, array( 'invalid_request', 'not_found' ), true ) && null === ( $stat['observation'] ?? null ) ) {
				return self::result( 'failed', $reason );
			}
			if ( 'conflict' === $state && 'conflict' === $reason && null === ( $stat['observation'] ?? null ) ) {
				return self::result( 'conflict', 'conflict' );
			}
			return self::result( 'unavailable', 'transient_failure' );
		}

		$observation = $stat['observation'] ?? null;
		$keys        = array( 'schema_version', 'source_object_ref', 'display_name', 'media_type', 'size_bytes', 'modified_at', 'etag_fingerprint', 'checksum_fingerprint' );
		if ( 'accepted' !== $reason
			|| ! is_array( $observation )
			|| array_keys( $observation ) !== $keys
			|| self::SCHEMA_VERSION !== ( $observation['schema_version'] ?? null )
			|| ( $observation['source_object_ref'] ?? null ) !== $reference
			|| ! self::valid_label( $observation['display_name'] ?? null )
			|| ! self::valid_media_type( $observation['media_type'] ?? null )
			|| ! self::valid_timestamp( $observation['modified_at'] ?? null )
			|| ! Free_Library_Source_Retention_Local_Stat_Contract::valid_size_bytes( $observation['size_bytes'] ?? null )
			|| ! Free_Library_Source_Retention_Local_Stat_Contract::valid_fingerprint( $observation['etag_fingerprint'] ?? null )
			|| null !== ( $observation['checksum_fingerprint'] ?? null ) ) {
			return self::result( 'unavailable', 'transient_failure' );
		}
		return array(
			'kind'    => 'receipt',
			'receipt' => self::receipt_base( $authority, 'observed', $observation['size_bytes'], $observation['etag_fingerprint'] ),
		);
	}

	/** Build receipt fields from authority and normalized stat values.
	 *
	 * @param array<string,mixed> $authority Authority loaded from the retention journal.
	 * @param string              $outcome Finite outcome stored in the receipt.
	 * @param ?int                $size Observed size when the stat result has one.
	 * @param ?string             $etag Observed ETag fingerprint when available.
	 * @return array<string,mixed> Receipt fields passed to the retention contract.
	 */
	private static function receipt_base( array $authority, string $outcome, ?int $size, ?string $etag ): array {
		return array(
			'schema_version'                     => self::SCHEMA_VERSION,
			'binding_ref'                        => $authority['binding_ref'],
			'authority_fingerprint'              => $authority['authority_fingerprint'],
			'source_uuid'                        => $authority['source_uuid'],
			'source_type'                        => $authority['source_type'],
			'source_configuration_generation'    => $authority['source_configuration_generation'],
			'source_object_id'                   => $authority['source_object_id'],
			'source_object_observation_revision' => $authority['source_object_observation_revision'],
			'admission_fingerprint'              => $authority['admission_fingerprint'],
			'stat_outcome'                       => $outcome,
			'observed_size_bytes'                => $size,
			'observed_etag_fingerprint'          => $etag,
		);
	}

	/** Invoke a journal method and keep an array result.
	 *
	 * @param string              $method Journal method name to invoke.
	 * @param array<string,mixed> $value Payload passed to the journal method.
	 * @return array<string,mixed> Journal result, or an empty array on failure.
	 */
	private function call_journal( string $method, array $value ): array {
		try {
			$result = $this->journal->{$method}( $value );
		} catch ( Throwable $exception ) {
			return array();
		}
		return is_array( $result ) ? $result : array();
	}

	/** Map a registry failure to the local-stat result vocabulary.
	 *
	 * @param mixed $result Registry resolution result.
	 * @return array<string,mixed> Finite local-stat failure result.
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
		return self::result( $mapped[0], $mapped[1] );
	}

	/** Check the accepted string shape for a display label.
	 *
	 * @param mixed $value Candidate display label.
	 * @return bool Whether the value passes these label checks.
	 */
	private static function valid_label( $value ): bool {
		if ( ! is_string( $value ) || '' === $value || trim( $value ) !== $value || 1 !== preg_match( '//u', $value ) || 0 !== preg_match( '/[\x00-\x1F\x7F]/', $value ) ) {
			return false;
		}
		return 191 >= ( function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : strlen( $value ) );
	}

	/** Check the string-shape limits used for a media-type field.
	 *
	 * @param mixed $value Candidate media-type value.
	 * @return bool Whether the value passes these string-shape checks.
	 */
	private static function valid_media_type( $value ): bool {
		return is_string( $value ) && '' !== $value && 191 >= strlen( $value ) && 1 === preg_match( '//u', $value ) && false === strpos( $value, "\0" ) && 1 !== preg_match( '/[\x00-\x1F\x7F]/', $value );
	}

	/** Check the fixed timestamp syntax and UTC round-trip used here.
	 *
	 * @param mixed $value Candidate timestamp value.
	 * @return bool Whether the value passes the timestamp checks.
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

	/** Build the finite local-stat failure result shape.
	 *
	 * @param string $state Requested result state.
	 * @param string $reason Requested finite reason code.
	 * @return array<string,mixed> Local-stat failure result.
	 */
	private static function result( string $state, string $reason ): array {
		$states = array( 'failed', 'conflict', 'unavailable' );
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => in_array( $state, $states, true ) ? $state : 'unavailable',
			'case'           => null,
			'reason_code'    => in_array( $reason, array( 'invalid_request', 'not_ready', 'not_found', 'conflict', 'transient_failure', 'rollback_unconfirmed' ), true ) ? $reason : 'transient_failure',
		);
	}
}
