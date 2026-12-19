<?php
/**
 * Pure schema-v1 contract for detached ordered source-scan producers.
 *
 * This class deliberately has no constructor and performs no host, database,
 * filesystem, process, network, provider, principal, or policy work. It
 * validates finite protocol arrays only; producer implementations own all
 * execution and private state.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validates finite descriptors, commands, and results for ordered spools.
 */
final class Free_Library_Ordered_Spool_Producer_Contract {
	/** Schema version expected in commands and result envelopes. */
	const SCHEMA_VERSION = 1;
	/** Contract version required by producer descriptors. */
	const PRODUCER_CONTRACT_VERSION = 1;
	/** Largest value accepted by the contract's numeric validators. */
	const MAX_COUNT = 9007199254740991;
	/** Lowest step limit accepted by the contract. */
	const MIN_STEP_LIMIT = 1;
	/** Highest step limit accepted by the contract. */
	const MAX_STEP_LIMIT = 10;

	/** Result-state values accepted by this contract.
	 *
	 * @var array<int,string> */
	const STATES = array( 'ready', 'progress', 'released', 'failed', 'unavailable', 'conflict' );

	/** Reason-code values accepted by this contract.
	 *
	 * @var array<int,string> */
	const REASONS = array( 'accepted', 'invalid_request', 'not_ready', 'not_found', 'conflict', 'quota_exceeded', 'timeout', 'busy', 'malformed_state', 'malformed_output', 'process_failed', 'transient_failure', 'unsupported_environment' );

	/** Progress-stage values accepted by this contract.
	 *
	 * @var array<int,string> */
	const STAGES = array( 'created', 'listing', 'listed', 'sequencing', 'manifest_declared', 'ingesting', 'ready', 'released' );

	/**
	 * Validate the exact immutable producer descriptor.
	 *
	 * @param array<string,mixed> $descriptor Producer descriptor to validate.
	 */
	public static function validate_descriptor( array $descriptor ): bool {
		return array_keys( $descriptor ) === array( 'producer_kind', 'producer_contract_version' )
			&& self::valid_producer_kind( $descriptor['producer_kind'] )
			&& self::PRODUCER_CONTRACT_VERSION === $descriptor['producer_contract_version'];
	}

	/**
	 * Validate one exact initial or resume advance command.
	 *
	 * @param array<string,mixed> $command Advance command to validate.
	 */
	public static function validate_advance_command( array $command ): bool {
		$keys = array( 'schema_version', 'scan_ref', 'spool_ref', 'producer_revision', 'producer_fingerprint', 'directory_locator', 'entry_quota', 'byte_quota', 'step_limit', 'actor_id' );
		if ( array_keys( $command ) !== $keys
			|| self::SCHEMA_VERSION !== $command['schema_version']
			|| ! self::valid_scan_ref( $command['scan_ref'] )
			|| ! self::valid_optional_resume_tuple( $command['spool_ref'], $command['producer_revision'], $command['producer_fingerprint'] )
			|| ! self::valid_directory_locator( $command['directory_locator'] )
			|| ! self::valid_positive( $command['entry_quota'] )
			|| ! self::valid_positive( $command['byte_quota'] )
			|| ! self::valid_step_limit( $command['step_limit'] )
			|| ! self::valid_positive( $command['actor_id'] )
		) {
			return false;
		}
		return true;
	}

	/**
	 * Validate one exact producer-state release command.
	 *
	 * @param array<string,mixed> $command Release command to validate.
	 */
	public static function validate_release_command( array $command ): bool {
		return array_keys( $command ) === array( 'schema_version', 'spool_ref', 'producer_revision', 'producer_fingerprint', 'actor_id' )
			&& self::SCHEMA_VERSION === $command['schema_version']
			&& self::valid_spool_ref( $command['spool_ref'] )
			&& self::valid_positive( $command['producer_revision'] )
			&& self::valid_fingerprint( $command['producer_fingerprint'] )
			&& self::valid_positive( $command['actor_id'] );
	}

	/**
	 * Validate the exact redacted producer result envelope.
	 *
	 * @param array<string,mixed> $result Result envelope to validate.
	 */
	public static function validate_result( array $result ): bool {
		$keys = array( 'schema_version', 'state', 'producer', 'spool', 'progress', 'reason_code' );
		if ( array_keys( $result ) !== $keys || self::SCHEMA_VERSION !== $result['schema_version'] || ! is_string( $result['state'] ) || ! in_array( $result['state'], self::STATES, true ) || ! is_string( $result['reason_code'] ) || ! in_array( $result['reason_code'], self::REASONS, true ) ) {
			return false;
		}
		if ( ( null !== $result['producer'] && ( ! is_array( $result['producer'] ) || ! self::validate_descriptor( $result['producer'] ) ) ) || ( null !== $result['spool'] && ( ! is_array( $result['spool'] ) || ! self::validate_spool_descriptor( $result['spool'] ) ) ) || ( null !== $result['progress'] && ( ! is_array( $result['progress'] ) || ! self::validate_progress( $result['progress'] ) ) ) ) {
			return false;
		}
		if ( in_array( $result['state'], array( 'ready', 'progress', 'released' ), true ) && 'accepted' !== $result['reason_code'] ) {
			return false;
		}
		if ( 'conflict' === $result['state'] && 'conflict' !== $result['reason_code'] ) {
			return false;
		}
		if ( in_array( $result['state'], array( 'failed', 'unavailable' ), true ) && 'accepted' === $result['reason_code'] ) {
			return false;
		}
		return true;
	}

	/**
	 * Checks a spool descriptor's keys, values, and lifecycle invariants.
	 *
	 * @param array<string,mixed> $descriptor Spool descriptor to validate.
	 */
	private static function validate_spool_descriptor( array $descriptor ): bool {
		$keys = array( 'spool_ref', 'directory_fingerprint', 'directory_identity_fingerprint', 'producer_kind', 'producer_contract_version', 'lifecycle_state', 'revision', 'entry_quota', 'byte_quota', 'expected_entry_count', 'expected_byte_count', 'manifest_fingerprint', 'sequence_fingerprint', 'persisted_entry_count', 'persisted_byte_count', 'created_by', 'updated_by', 'created_at', 'updated_at', 'ready_at', 'terminal_at' );
		if ( array_keys( $descriptor ) !== $keys
			|| ! self::valid_spool_ref( $descriptor['spool_ref'] )
			|| ! self::valid_fingerprint( $descriptor['directory_fingerprint'] )
			|| ! self::valid_fingerprint( $descriptor['directory_identity_fingerprint'] )
			|| ! self::valid_producer_kind( $descriptor['producer_kind'] )
			|| self::PRODUCER_CONTRACT_VERSION !== $descriptor['producer_contract_version']
			|| ! is_string( $descriptor['lifecycle_state'] )
			|| ! in_array( $descriptor['lifecycle_state'], array( 'building', 'ingesting', 'ready', 'purging', 'purged' ), true )
			|| ! self::valid_positive( $descriptor['revision'] )
			|| ! self::valid_positive( $descriptor['entry_quota'] )
			|| ! self::valid_positive( $descriptor['byte_quota'] )
			|| ! self::valid_nullable_count( $descriptor['expected_entry_count'] )
			|| ! self::valid_nullable_count( $descriptor['expected_byte_count'] )
			|| ! self::valid_nullable_fingerprint( $descriptor['manifest_fingerprint'] )
			|| ! self::valid_nullable_fingerprint( $descriptor['sequence_fingerprint'] )
			|| ! self::valid_count( $descriptor['persisted_entry_count'] )
			|| ! self::valid_count( $descriptor['persisted_byte_count'] )
			|| ! self::valid_positive( $descriptor['created_by'] )
			|| ! self::valid_positive( $descriptor['updated_by'] )
			|| ! self::valid_timestamp( $descriptor['created_at'] )
			|| ! self::valid_timestamp( $descriptor['updated_at'] )
			|| ! self::valid_nullable_timestamp( $descriptor['ready_at'] )
			|| ! self::valid_nullable_timestamp( $descriptor['terminal_at'] )
		) {
			return false;
		}
		if ( $descriptor['entry_quota'] < $descriptor['persisted_entry_count'] || $descriptor['byte_quota'] < $descriptor['persisted_byte_count'] || ( null !== $descriptor['expected_entry_count'] && ( $descriptor['expected_entry_count'] < $descriptor['persisted_entry_count'] || $descriptor['expected_entry_count'] > $descriptor['entry_quota'] ) ) || ( null !== $descriptor['expected_byte_count'] && ( $descriptor['expected_byte_count'] < $descriptor['persisted_byte_count'] || $descriptor['expected_byte_count'] > $descriptor['byte_quota'] ) ) ) {
			return false;
		}
		if ( ( null === $descriptor['expected_entry_count'] ) !== ( null === $descriptor['expected_byte_count'] ) ) {
			return false;
		}
		if ( null !== $descriptor['expected_entry_count'] && ! self::valid_manifest_totals( $descriptor['expected_entry_count'], $descriptor['expected_byte_count'] ) ) {
			return false;
		}
		if ( 'building' === $descriptor['lifecycle_state'] && ( 1 !== $descriptor['revision'] || null !== $descriptor['expected_entry_count'] || null !== $descriptor['manifest_fingerprint'] || null !== $descriptor['sequence_fingerprint'] || 0 !== $descriptor['persisted_entry_count'] || 0 !== $descriptor['persisted_byte_count'] || null !== $descriptor['ready_at'] || null !== $descriptor['terminal_at'] ) ) {
			return false;
		}
		if ( 'ingesting' === $descriptor['lifecycle_state'] && ( null === $descriptor['expected_entry_count'] || null === $descriptor['expected_byte_count'] || null === $descriptor['manifest_fingerprint'] || null === $descriptor['sequence_fingerprint'] || null !== $descriptor['ready_at'] || null !== $descriptor['terminal_at'] ) ) {
			return false;
		}
		if ( 'ready' === $descriptor['lifecycle_state'] && ( null === $descriptor['expected_entry_count'] || null === $descriptor['expected_byte_count'] || null === $descriptor['manifest_fingerprint'] || null === $descriptor['sequence_fingerprint'] || $descriptor['persisted_entry_count'] !== $descriptor['expected_entry_count'] || $descriptor['persisted_byte_count'] !== $descriptor['expected_byte_count'] || null === $descriptor['ready_at'] || null !== $descriptor['terminal_at'] ) ) {
			return false;
		}
		if ( in_array( $descriptor['lifecycle_state'], array( 'purging', 'purged' ), true ) && ( null === $descriptor['terminal_at'] || null !== $descriptor['sequence_fingerprint'] ) ) {
			return false;
		}
		if ( in_array( $descriptor['lifecycle_state'], array( 'purging', 'purged' ), true ) && null === $descriptor['expected_entry_count'] && ( null !== $descriptor['expected_byte_count'] || null !== $descriptor['manifest_fingerprint'] || 0 !== $descriptor['persisted_entry_count'] || 0 !== $descriptor['persisted_byte_count'] || null !== $descriptor['ready_at'] ) ) {
			return false;
		}
		if ( in_array( $descriptor['lifecycle_state'], array( 'purging', 'purged' ), true ) && null !== $descriptor['expected_entry_count'] && ( null === $descriptor['expected_byte_count'] || null === $descriptor['manifest_fingerprint'] ) ) {
			return false;
		}
		if ( 'purged' === $descriptor['lifecycle_state'] && ( 0 !== $descriptor['persisted_entry_count'] || 0 !== $descriptor['persisted_byte_count'] ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Checks a progress descriptor's keys and field values.
	 *
	 * @param array<string,mixed> $progress Progress descriptor to validate.
	 */
	private static function validate_progress( array $progress ): bool {
		return array_keys( $progress ) === array( 'stage', 'revision', 'state_fingerprint', 'entry_count', 'byte_count', 'next_ordinal', 'spool_revision', 'created_at', 'updated_at' )
			&& is_string( $progress['stage'] )
			&& in_array( $progress['stage'], self::STAGES, true )
			&& self::valid_positive( $progress['revision'] )
			&& self::valid_fingerprint( $progress['state_fingerprint'] )
			&& self::valid_count( $progress['entry_count'] )
			&& self::valid_count( $progress['byte_count'] )
			&& self::valid_positive( $progress['next_ordinal'] )
			&& self::valid_positive( $progress['spool_revision'] )
			&& self::valid_timestamp( $progress['created_at'] )
			&& self::valid_timestamp( $progress['updated_at'] );
	}

	/**
	 * Checks that a resume tuple is either fully null or fully valid.
	 *
	 * @param mixed $spool_ref Spool reference value.
	 * @param mixed $revision Producer revision value.
	 * @param mixed $fingerprint Producer fingerprint value.
	 */
	private static function valid_optional_resume_tuple( mixed $spool_ref, mixed $revision, mixed $fingerprint ): bool {
		$all_null  = null === $spool_ref && null === $revision && null === $fingerprint;
		$all_valid = self::valid_spool_ref( $spool_ref ) && self::valid_positive( $revision ) && self::valid_fingerprint( $fingerprint );
		return $all_null || $all_valid;
	}

	/**
	 * Checks for null or a directory locator in the accepted relative form.
	 *
	 * @param mixed $value Directory locator value.
	 */
	private static function valid_directory_locator( mixed $value ): bool {
		if ( null === $value ) {
			return true;
		}
		if ( ! is_string( $value ) || '' === $value || strlen( $value ) > 4096 || 1 !== preg_match( '//u', $value ) || false !== strpos( $value, "\0" ) || false !== strpos( $value, '\\' ) || false !== strpos( $value, '://' ) || 1 === preg_match( '/[\x00-\x1F\x7F]/', $value ) || '/' === $value[0] || '/' === substr( $value, -1 ) || false !== strpos( $value, '//' ) ) {
			return false;
		}
		foreach ( explode( '/', $value ) as $component ) {
			if ( '' === $component || '.' === $component || '..' === $component || strlen( $component ) > 255 ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Checks whether a value has the accepted scan-reference form.
	 *
	 * @param mixed $value Scan reference value.
	 */
	private static function valid_scan_ref( mixed $value ): bool {
		return is_string( $value ) && strlen( $value ) <= 191 && 1 === preg_match( '/^scan_v1_[A-Za-z0-9_-]{8,183}$/D', $value );
	}

	/**
	 * Checks whether a value has the accepted spool-reference form.
	 *
	 * @param mixed $value Spool reference value.
	 */
	private static function valid_spool_ref( mixed $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^spool_v1_[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value );
	}

	/**
	 * Checks whether a value has the accepted producer-kind form.
	 *
	 * @param mixed $value Producer-kind value.
	 */
	private static function valid_producer_kind( mixed $value ): bool {
		return is_string( $value ) && strlen( $value ) <= 32 && 1 === preg_match( '/^[A-Za-z0-9][A-Za-z0-9._:-]{0,31}$/D', $value );
	}

	/**
	 * Checks whether a value is a lowercase SHA-256 fingerprint.
	 *
	 * @param mixed $value Fingerprint value.
	 */
	private static function valid_fingerprint( mixed $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value );
	}

	/**
	 * Checks whether a value is null or an accepted fingerprint.
	 *
	 * @param mixed $value Fingerprint value.
	 */
	private static function valid_nullable_fingerprint( mixed $value ): bool {
		return null === $value || self::valid_fingerprint( $value );
	}

	/**
	 * Checks whether a value is a positive integer within the supported limit.
	 *
	 * @param mixed $value Value to check.
	 */
	private static function valid_positive( mixed $value ): bool {
		return is_int( $value ) && $value > 0 && $value <= self::MAX_COUNT;
	}

	/**
	 * Checks whether a value is a non-negative integer within the limit.
	 *
	 * @param mixed $value Value to check.
	 */
	private static function valid_count( mixed $value ): bool {
		return is_int( $value ) && $value >= 0 && $value <= self::MAX_COUNT;
	}

	/**
	 * Checks whether a value is null or an accepted count.
	 *
	 * @param mixed $value Count value.
	 */
	private static function valid_nullable_count( mixed $value ): bool {
		return null === $value || self::valid_count( $value );
	}

	/**
	 * Checks whether a value falls within the accepted step-limit range.
	 *
	 * @param mixed $value Step-limit value.
	 */
	private static function valid_step_limit( mixed $value ): bool {
		return is_int( $value ) && $value >= self::MIN_STEP_LIMIT && $value <= self::MAX_STEP_LIMIT;
	}

	/**
	 * Checks the contract's empty or positive entry and byte total pair.
	 *
	 * @param int $entry_count Manifest entry count.
	 * @param int $byte_count Manifest byte count.
	 */
	private static function valid_manifest_totals( int $entry_count, int $byte_count ): bool {
		return ( 0 === $entry_count && 0 === $byte_count ) || ( $entry_count > 0 && $byte_count >= $entry_count );
	}

	/**
	 * Checks for a valid calendar timestamp in the accepted UTC text format.
	 *
	 * @param mixed $value Timestamp value.
	 */
	private static function valid_timestamp( mixed $value ): bool {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value ) ) {
			return false;
		}
		try {
			$date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, new DateTimeZone( 'UTC' ) );
		} catch ( Throwable $exception ) {
			return false;
		}
		$errors = DateTimeImmutable::getLastErrors();
		return false !== $date && ( false === $errors || ( 0 === $errors['warning_count'] && 0 === $errors['error_count'] ) ) && $date->format( 'Y-m-d H:i:s' ) === $value;
	}

	/**
	 * Checks whether a value is null or an accepted timestamp.
	 *
	 * @param mixed $value Timestamp value.
	 */
	private static function valid_nullable_timestamp( mixed $value ): bool {
		return null === $value || self::valid_timestamp( $value );
	}
}
