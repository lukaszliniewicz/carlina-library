<?php
/**
 * Require-only detached composition for one confirmed source-binding quarantine.
 *
 * Database authority is loaded and finalized by the retention journal.  This
 * class performs one trusted local-provider stat when the journal returns a
 * local-stat authority; it never opens, reads, lists, or mutates a provider.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! interface_exists( 'Free_Library_Catalogue_Source' ) ) {
	require_once __DIR__ . '/interface-free-library-catalogue-source.php';
}
if ( ! class_exists( 'Free_Library_Source_Retention_Quarantine_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-retention-quarantine-contract.php';
}
if ( ! class_exists( 'Free_Library_Direct_Source_Admission_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-direct-source-admission-contract.php';
}

/** Compose a quarantine result from a command and retention-journal authority. */
final class Free_Library_Source_Retention_Quarantine_Composer {
	const SCHEMA_VERSION = 1;

	/**
	 * Source-configuration registry dependency.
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
	 * Journal authority method selected during construction.
	 *
	 * @var string
	 */
	private $authority_method;

	/**
	 * Structural dependency-only construction.  Neither dependency is called.
	 *
	 * @param mixed $registry Trusted source-configuration registry.
	 * @param mixed $journal Source-retention journal.
	 * @throws InvalidArgumentException If the dependencies lack required methods.
	 */
	public function __construct( $registry, $journal ) {
		if ( ! is_object( $registry ) || ! method_exists( $registry, 'resolve' ) ) {
			throw new InvalidArgumentException( 'Invalid source-configuration registry.' );
		}
		$authority_method = null;
		if ( is_object( $journal ) && method_exists( $journal, 'load_quarantine_authority' ) ) {
			$authority_method = 'load_quarantine_authority';
		} elseif ( is_object( $journal ) && method_exists( $journal, 'load_quarantine_local_stat_authority' ) ) {
			$authority_method = 'load_quarantine_local_stat_authority';
		}
		if ( null === $authority_method || ! method_exists( $journal, 'finalize_quarantine' ) ) {
			throw new InvalidArgumentException( 'Invalid source-retention journal.' );
		}
		$this->registry         = $registry;
		$this->journal          = $journal;
		$this->authority_method = $authority_method;
	}

	/** Return the quarantine composition schema.
	 *
	 * @return array<string,mixed> Schema fields for this composition.
	 */
	public static function schema(): array {
		return array(
			'schema_version'       => self::SCHEMA_VERSION,
			'posture'              => 'require_only_detached_trusted_quarantine_composition',
			'transport_safe'       => false,
			'transport_free'       => true,
			'provider_io'          => true,
			'persistence'          => false,
			'policy'               => false,
			'confirmation'         => false,
			'binding_mutation'     => false,
			'runtime_registration' => false,
			'flow'                 => array( 'journal_authority', 'registry_resolve', 'source_stat', 'journal_finalize' ),
			'calls'                => array(
				'stat'      => 1,
				'open_read' => 0,
				'read'      => 0,
				'write'     => 0,
				'delete'    => 0,
				'list'      => 0,
			),
			'forbidden'            => array( 'open_read', 'read', 'write', 'delete', 'list', 'source_bytes', 'path_persistence', 'path_logging', 'policy_evaluation', 'confirmation', 'binding_mutation', 'detach', 'route', 'job', 'runtime_registration' ),
		);
	}

	/**
	 * Quarantine one exact reviewed source binding through journal authority.
	 *
	 * @param array<string,mixed> $command Reviewed action command for the binding.
	 * @return array<string,mixed> Result returned by the quarantine contract.
	 */
	public function quarantine( array $command ): array {
		$validated = Free_Library_Source_Retention_Quarantine_Contract::validate_command( $command );
		if ( null === $validated ) {
			return self::result( 'failed', 'invalid_request' );
		}

		$authority_result = $this->load_authority( $validated );
		if ( null === $authority_result || ! Free_Library_Source_Retention_Quarantine_Contract::valid_authority_result( $authority_result ) ) {
			return self::result( 'unavailable', 'transient_failure' );
		}
		if ( 'ok' !== $authority_result['state'] ) {
			return self::result( $authority_result['state'], $authority_result['reason_code'] );
		}

		if ( 'database' === $authority_result['mode'] ) {
			return $this->finalize_or_failure( $validated, null );
		}

		$authority = $authority_result['authority'];
		if ( ! is_array( $authority ) || null === Free_Library_Source_Retention_Quarantine_Contract::validate_complete_authority( $authority ) || ! self::authority_matches_command( $authority, $validated ) ) {
			return self::result( 'unavailable', 'transient_failure' );
		}
		$reference = Free_Library_Source_Retention_Quarantine_Contract::source_object_ref_from_authority( $authority );
		if ( null === $reference ) {
			return self::result( 'unavailable', 'transient_failure' );
		}

		$resolved = $this->resolve( $authority );
		if ( 'accepted' !== ( $resolved['state'] ?? null ) ) {
			return self::registry_failure( $resolved );
		}
		if ( ! self::same_admission( $resolved['admission'], $authority ) ) {
			return self::result( 'conflict', 'conflict' );
		}
		$source = $resolved['source'];
		if ( ! $source instanceof Free_Library_Catalogue_Source ) {
			return self::result( 'unavailable', 'transient_failure' );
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
		$receipt = Free_Library_Source_Retention_Quarantine_Contract::materialize_receipt( $receipt_material['receipt'] );
		if ( null === $receipt ) {
			return self::result( 'unavailable', 'transient_failure' );
		}
		return $this->finalize_or_failure( $validated, $receipt );
	}

	/**
	 * Load one trusted authority without exposing the journal's protected data.
	 *
	 * @param array<string,mixed> $command Validated quarantine command.
	 * @return array<string,mixed>|null Authority result, or null on call failure.
	 */
	private function load_authority( array $command ): ?array {
		try {
			$result = $this->journal->{$this->authority_method}( $command );
		} catch ( Throwable $exception ) {
			return null;
		}
		return is_array( $result ) ? $result : null;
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
		if ( 'rejected' === ( $result['state'] ?? null ) ) {
			if ( array_keys( $result ) !== array( 'state', 'reason' ) || ! is_string( $result['reason'] ?? null ) ) {
				return array(
					'state'  => 'rejected',
					'reason' => 'descriptor_failed',
				);
			}
			return $result;
		}
		if ( array_keys( $result ) !== array( 'state', 'reason', 'source', 'admission', 'admission_fingerprint' )
			|| 'accepted' !== ( $result['state'] ?? null )
			|| 'accepted' !== $result['reason']
			|| ! $result['source'] instanceof Free_Library_Catalogue_Source
			|| ! is_array( $result['admission'] )
			|| null === Free_Library_Direct_Source_Admission_Contract::validate_complete_admission( $result['admission'] )
			|| ! Free_Library_Source_Retention_Quarantine_Contract::valid_fingerprint( $result['admission_fingerprint'] ?? null )
			|| ! hash_equals( $result['admission']['admission_fingerprint'], $result['admission_fingerprint'] ) ) {
			return array(
				'state'  => 'rejected',
				'reason' => 'descriptor_failed',
			);
		}
		return $result;
	}

	/**
	 * Ensure the journal authority is bound to this exact action command.
	 *
	 * @param array<string,mixed> $authority Authority loaded from the retention journal.
	 * @param array<string,mixed> $command Validated quarantine command.
	 * @return bool Whether the command matches the selected authority fields.
	 */
	private static function authority_matches_command( array $authority, array $command ): bool {
		return $authority['binding_ref'] === $command['binding_ref']
			&& hash_equals( $authority['review_intent_fingerprint'], $command['review_intent_fingerprint'] )
			&& $authority['actor'] === $command['actor']
			&& $authority['confirmation_ref'] === $command['confirmation_ref'];
	}

	/**
	 * Ensure the registry admission is the exact one authenticated by authority.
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
			&& hash_equals( $validated['admission_fingerprint'], $authority['admission_fingerprint'] );
	}

	/**
	 * Map only the existing local-mount stat envelope to a path-free receipt.
	 * The provider observation body is never returned or persisted by this class.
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
		if ( 'unavailable' === $state && null === ( $stat['observation'] ?? null ) ) {
			if ( 'not_found' === $reason ) {
				return array(
					'kind'    => 'receipt',
					'receipt' => self::receipt_base( $authority, 'not_found', null, null ),
				);
			}
			if ( in_array( $reason, array( 'not_ready', 'transient_failure' ), true ) ) {
				return array(
					'kind'    => 'receipt',
					'receipt' => self::receipt_base( $authority, 'unavailable', null, null ),
				);
			}
			return self::result( 'unavailable', 'transient_failure' );
		}
		if ( 'ok' !== $state ) {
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
			|| ! Free_Library_Source_Retention_Quarantine_Contract::valid_size_bytes( $observation['size_bytes'] ?? null )
			|| ! Free_Library_Source_Retention_Quarantine_Contract::valid_fingerprint( $observation['etag_fingerprint'] ?? null )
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
	 * @return array<string,mixed> Receipt fields passed to the quarantine contract.
	 */
	private static function receipt_base( array $authority, string $outcome, ?int $size, ?string $etag ): array {
		return array(
			'schema_version'                     => self::SCHEMA_VERSION,
			'binding_ref'                        => $authority['binding_ref'],
			'case_ref'                           => $authority['case_ref'],
			'evidence_fingerprint'               => $authority['evidence_fingerprint'],
			'review_intent_fingerprint'          => $authority['review_intent_fingerprint'],
			'fact_kind'                          => $authority['fact_kind'],
			'actor'                              => $authority['actor'],
			'confirmation_ref'                   => $authority['confirmation_ref'],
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

	/** Finalize the command through the journal or return a finite failure.
	 *
	 * @param array<string,mixed>      $command Validated quarantine command.
	 * @param array<string,mixed>|null $receipt Receipt material, when local stat was used.
	 * @return array<string,mixed> Result returned by the quarantine contract.
	 */
	private function finalize_or_failure( array $command, ?array $receipt ): array {
		try {
			$result = $this->journal->finalize_quarantine( $command, $receipt );
		} catch ( Throwable $exception ) {
			return self::result( 'unavailable', 'transient_failure' );
		}
		return is_array( $result ) && Free_Library_Source_Retention_Quarantine_Contract::valid_result( $result ) ? $result : self::result( 'unavailable', 'transient_failure' );
	}

	/** Map a registry failure to the quarantine result vocabulary.
	 *
	 * @param mixed $result Registry resolution result.
	 * @return array<string,mixed> Finite quarantine failure result.
	 */
	private static function registry_failure( $result ): array {
		$reason = is_array( $result ) && is_string( $result['reason'] ?? null ) ? $result['reason'] : 'descriptor_failed';
		$map    = array(
			'invalid_request'       => array( 'failed', 'invalid_request' ),
			'source_not_registered' => array( 'unavailable', 'not_ready' ),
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

	/** Build the finite quarantine failure result shape.
	 *
	 * @param string $state Requested result state.
	 * @param string $reason Requested finite reason code.
	 * @return array<string,mixed> Quarantine failure result.
	 */
	private static function result( string $state, string $reason ): array {
		$states  = array( 'failed', 'conflict', 'unavailable' );
		$reasons = array( 'invalid_request', 'not_found', 'forbidden', 'conflict', 'not_ready', 'transient_failure', 'rollback_unconfirmed' );
		if ( ! in_array( $state, $states, true ) || ! in_array( $reason, $reasons, true ) || ( 'failed' === $state && ! in_array( $reason, array( 'invalid_request', 'not_found', 'forbidden' ), true ) ) || ( 'conflict' === $state && 'conflict' !== $reason ) || ( 'unavailable' === $state && ! in_array( $reason, array( 'not_ready', 'transient_failure', 'rollback_unconfirmed' ), true ) ) ) {
			$state  = 'unavailable';
			$reason = 'transient_failure';
		}
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => $state,
			'quarantine'     => null,
			'reason_code'    => $reason,
		);
	}
}
