<?php
/**
 * Pure schema-v1 validation shared by durable-job execution boundaries.
 *
 * This contract performs no database, filesystem, process, WordPress, policy,
 * or runtime composition work.  It returns only exact finite validated maps.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Boundary_Contract' ) ) {
	require_once __DIR__ . '/class-free-library-source-boundary-contract.php';
}
if ( ! class_exists( 'Free_Library_Source_Canonical_JSON' ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}
if ( ! class_exists( 'Free_Library_Source_Scalar_Contract' ) ) {
	require_once __DIR__ . '/class-free-library-source-scalar-contract.php';
}

/** Validate exact durable-job execution inputs and results. */
final class Free_Library_Durable_Job_Execution_Contract {
	const SCHEMA_VERSION = 1;
	const MAX_ATTEMPTS   = 10;
	const MAX_COUNT      = 9007199254740991;

	/**
	 * Validate a claimed-job wrapper and return its envelope, token, and reference.
	 *
	 * @param mixed $claimed_job Claimed-job data to validate.
	 * @return array<string,mixed>|null Validated claim fields, or null when invalid.
	 */
	public static function normalize_claim( $claimed_job ): ?array {
		$keys = array( 'schema_version', 'job_envelope', 'lease_token' );
		if ( ! is_array( $claimed_job ) || array_keys( $claimed_job ) !== $keys || self::SCHEMA_VERSION !== $claimed_job['schema_version'] || ! is_string( $claimed_job['lease_token'] ) || ! self::valid_fingerprint( $claimed_job['lease_token'] ) || ! is_array( $claimed_job['job_envelope'] ) ) {
			return null;
		}
		$envelope = self::normalize_job_envelope( $claimed_job['job_envelope'], true );
		if ( null === $envelope ) {
			return null;
		}
		if ( ! hash_equals( $envelope['lease_token_fingerprint'], hash( 'sha256', $claimed_job['lease_token'] ) ) || self::contains_value( $envelope, $claimed_job['lease_token'] ) ) {
			return null;
		}
		return array(
			'job_envelope' => $envelope,
			'lease_token'  => $claimed_job['lease_token'],
			'job_ref'      => array(
				'schema_version'      => self::SCHEMA_VERSION,
				'job_id'              => $envelope['job_id'],
				'lease_token'         => $claimed_job['lease_token'],
				'expected_revision'   => $envelope['revision'],
				'checkpoint_revision' => $envelope['checkpoint_revision'],
			),
		);
	}

	/**
	 * Validate and return one complete job envelope in its original key order.
	 *
	 * @param mixed $envelope        Candidate job envelope to validate.
	 * @param bool  $leased_required Whether the envelope must describe a leased job.
	 * @return array<string,mixed>|null Validated envelope, or null when invalid.
	 */
	public static function normalize_job_envelope( $envelope, bool $leased_required ): ?array {
		$keys = array( 'schema_version', 'job_id', 'command', 'state', 'revision', 'attempt', 'max_attempts', 'checkpoint_revision', 'checkpoint_fingerprint', 'checkpoint', 'completed_units', 'total_units', 'available_at', 'lease_owner_fingerprint', 'lease_token_fingerprint', 'lease_expires_at', 'cancel_requested_at', 'result', 'reason_code', 'error_fingerprint', 'created_at', 'updated_at', 'terminal_at' );
		if ( ! is_array( $envelope ) || array_keys( $envelope ) !== $keys || self::SCHEMA_VERSION !== $envelope['schema_version'] || ! self::valid_uuid( $envelope['job_id'] ) || null === self::valid_command( $envelope['command'] ) ) {
			return null;
		}
		$states = array( 'queued', 'leased', 'retry_wait', 'succeeded', 'failed', 'cancelled', 'quarantined' );
		if ( ! is_string( $envelope['state'] ) || ! in_array( $envelope['state'], $states, true ) || ! is_int( $envelope['revision'] ) || $envelope['revision'] < 1 || ! is_int( $envelope['attempt'] ) || $envelope['attempt'] < 0 || ! is_int( $envelope['max_attempts'] ) || $envelope['max_attempts'] < 1 || $envelope['max_attempts'] > self::MAX_ATTEMPTS || $envelope['attempt'] > $envelope['max_attempts'] || ! is_int( $envelope['checkpoint_revision'] ) || $envelope['checkpoint_revision'] < 0 || ! is_int( $envelope['completed_units'] ) || $envelope['completed_units'] < 0 || $envelope['completed_units'] > self::MAX_COUNT || ( null !== $envelope['total_units'] && ( ! is_int( $envelope['total_units'] ) || $envelope['total_units'] < 0 || $envelope['total_units'] > self::MAX_COUNT || $envelope['completed_units'] > $envelope['total_units'] ) ) ) {
			return null;
		}
		if ( $envelope['max_attempts'] !== $envelope['command']['max_attempts'] || ! self::valid_timestamp( $envelope['available_at'] ) || ! self::valid_timestamp( $envelope['created_at'] ) || ! self::valid_timestamp( $envelope['updated_at'] ) || $envelope['updated_at'] < $envelope['created_at'] || ( null !== $envelope['lease_owner_fingerprint'] && ! self::valid_fingerprint( $envelope['lease_owner_fingerprint'] ) ) || ( null !== $envelope['lease_token_fingerprint'] && ! self::valid_fingerprint( $envelope['lease_token_fingerprint'] ) ) || ( null !== $envelope['lease_expires_at'] && ! self::valid_timestamp( $envelope['lease_expires_at'] ) ) || ( null !== $envelope['cancel_requested_at'] && ! self::valid_timestamp( $envelope['cancel_requested_at'] ) ) || ( null !== $envelope['terminal_at'] && ! self::valid_timestamp( $envelope['terminal_at'] ) ) || ( null !== $envelope['error_fingerprint'] && ! self::valid_fingerprint( $envelope['error_fingerprint'] ) ) ) {
			return null;
		}
		if ( 0 === $envelope['checkpoint_revision'] ) {
			if ( null !== $envelope['checkpoint_fingerprint'] || null !== $envelope['checkpoint'] ) {
				return null;
			}
		} elseif ( ! self::valid_fingerprint( $envelope['checkpoint_fingerprint'] ) || ! self::valid_checkpoint_state( $envelope['checkpoint'], $envelope['checkpoint_revision'], $envelope['checkpoint_fingerprint'], $envelope['updated_at'] ) ) {
			return null;
		} elseif ( 'succeeded' !== $envelope['state'] ) {
			$counts = $envelope['checkpoint']['counts'];
			if ( ( $counts['completed_units'] ?? 0 ) !== $envelope['completed_units'] || ( $counts['total_units'] ?? null ) !== $envelope['total_units'] ) {
				return null;
			}
		}

		$terminal = array( 'succeeded', 'failed', 'cancelled', 'quarantined' );
		if ( 'leased' === $envelope['state'] ) {
			if ( $envelope['attempt'] < 1 || null === $envelope['lease_owner_fingerprint'] || null === $envelope['lease_token_fingerprint'] || null === $envelope['lease_expires_at'] || null !== $envelope['terminal_at'] || null !== $envelope['result'] || null !== $envelope['reason_code'] || null !== $envelope['error_fingerprint'] ) {
				return null;
			}
		} elseif ( $leased_required || ( null !== $envelope['lease_owner_fingerprint'] || null !== $envelope['lease_token_fingerprint'] || null !== $envelope['lease_expires_at'] ) ) {
			return null;
		}
		if ( in_array( $envelope['state'], array( 'queued', 'retry_wait', 'succeeded', 'failed', 'quarantined' ), true ) && null !== $envelope['cancel_requested_at'] ) {
			return null;
		}
		if (
			( in_array( $envelope['state'], $terminal, true ) && ( null === $envelope['terminal_at'] || $envelope['terminal_at'] !== $envelope['updated_at'] ) )
			|| ( ! in_array( $envelope['state'], $terminal, true ) && null !== $envelope['terminal_at'] )
		) {
			return null;
		}
		if ( 'queued' === $envelope['state'] && ( 1 !== $envelope['revision'] || 0 !== $envelope['attempt'] || $envelope['available_at'] !== $envelope['created_at'] || $envelope['available_at'] !== $envelope['updated_at'] || null !== $envelope['reason_code'] || null !== $envelope['error_fingerprint'] ) ) {
			return null;
		}
		if (
			( 'retry_wait' === $envelope['state'] && ( $envelope['attempt'] < 1 || 'transient_failure' !== $envelope['reason_code'] || ( null !== $envelope['error_fingerprint'] && ! self::valid_fingerprint( $envelope['error_fingerprint'] ) ) || null !== $envelope['result'] ) )
			|| ( 'succeeded' === $envelope['state'] && ( 'accepted' !== $envelope['reason_code'] || null === $envelope['result'] || null !== $envelope['error_fingerprint'] || null !== $envelope['cancel_requested_at'] || ! self::valid_result( $envelope['result'], $envelope['terminal_at'] ) ) )
			|| ( 'failed' === $envelope['state'] && ( 'permanent_failure' !== $envelope['reason_code'] || null !== $envelope['result'] || ( null !== $envelope['error_fingerprint'] && ! self::valid_fingerprint( $envelope['error_fingerprint'] ) ) || null !== $envelope['cancel_requested_at'] ) )
			|| ( 'cancelled' === $envelope['state'] && ( 'cancelled' !== $envelope['reason_code'] || null !== $envelope['result'] || null !== $envelope['error_fingerprint'] || null === $envelope['cancel_requested_at'] ) )
			|| ( 'quarantined' === $envelope['state'] && ( null !== $envelope['result'] || null !== $envelope['cancel_requested_at'] || ( 'stale_generation' !== $envelope['reason_code'] && 'quarantined' !== $envelope['reason_code'] ) || ( 'stale_generation' === $envelope['reason_code'] && null !== $envelope['error_fingerprint'] ) || ( 'quarantined' === $envelope['reason_code'] && ! self::valid_fingerprint( $envelope['error_fingerprint'] ) ) ) )
		) {
			return null;
		}
		$progress_counts    = 'succeeded' === $envelope['state'] ? $envelope['result']['counts'] : ( 0 < $envelope['checkpoint_revision'] ? $envelope['checkpoint']['counts'] : null );
		$expected_completed = null === $progress_counts ? 0 : ( $progress_counts['completed_units'] ?? 0 );
		$expected_total     = null === $progress_counts ? null : ( $progress_counts['total_units'] ?? null );
		if ( $envelope['completed_units'] !== $expected_completed || $envelope['total_units'] !== $expected_total ) {
			return null;
		}
		return $envelope;
	}

	/**
	 * Validate one exact handler instruction and return all contract fields.
	 *
	 * @param mixed       $result           Handler result data to validate.
	 * @param string|null $forbidden_secret Secret value that must not occur in the result.
	 * @return array<string,mixed>|null Validated handler result, or null when invalid.
	 */
	public static function normalize_handler_result( $result, ?string $forbidden_secret = null ): ?array {
		$keys = array( 'schema_version', 'outcome', 'reason_code', 'counts', 'cursor_id', 'cursor_fingerprint', 'retry_delay_seconds', 'error_fingerprint' );
		if ( ! is_array( $result ) || array_keys( $result ) !== $keys || self::SCHEMA_VERSION !== $result['schema_version'] || ! is_string( $result['outcome'] ) || ! in_array( $result['outcome'], array( 'complete', 'checkpoint', 'retry', 'fail', 'cancelled', 'quarantine' ), true ) ) {
			return null;
		}
		$counts = self::valid_counts( $result['counts'] );
		if ( null === $counts || ( null !== $forbidden_secret && self::contains_value( $result, $forbidden_secret ) ) ) {
			return null;
		}
		if ( ! self::valid_cursor_pair( $result['cursor_id'], $result['cursor_fingerprint'] ) ) {
			return null;
		}
		$rules = array(
			'complete'   => array( 'accepted', false, false, false ),
			'checkpoint' => array( 'accepted', true, false, false ),
			'retry'      => array( 'transient_failure', false, true, true ),
			'fail'       => array( 'permanent_failure', false, false, true ),
			'cancelled'  => array( 'cancelled', false, false, false ),
			'quarantine' => array( 'quarantined', false, false, true ),
		);
		$rule  = $rules[ $result['outcome'] ];
		if ( $result['reason_code'] !== $rule[0] || ( $rule[1] ? false : null !== $result['cursor_id'] || null !== $result['cursor_fingerprint'] ) || ( $rule[2] ? ( ! is_int( $result['retry_delay_seconds'] ) || $result['retry_delay_seconds'] < 1 || $result['retry_delay_seconds'] > 86400 ) : null !== $result['retry_delay_seconds'] ) || ( $rule[3] ? ! self::valid_fingerprint( $result['error_fingerprint'] ) : null !== $result['error_fingerprint'] ) ) {
			return null;
		}
		return array(
			'schema_version'      => self::SCHEMA_VERSION,
			'outcome'             => $result['outcome'],
			'reason_code'         => $result['reason_code'],
			'counts'              => $counts,
			'cursor_id'           => $result['cursor_id'],
			'cursor_fingerprint'  => $result['cursor_fingerprint'],
			'retry_delay_seconds' => $result['retry_delay_seconds'],
			'error_fingerprint'   => $result['error_fingerprint'],
		);
	}

	/**
	 * Validate and sanitize one finite durable-store result.
	 *
	 * @param mixed       $result           Store result data to validate.
	 * @param string|null $forbidden_secret Secret value that must not occur in the result.
	 * @return array<string,mixed>|null Sanitized store result, or null when invalid.
	 */
	public static function normalize_store_result( $result, ?string $forbidden_secret = null ): ?array {
		$keys    = array( 'schema_version', 'state', 'job_envelope', 'reason_code' );
		$states  = array( 'ok', 'denied', 'unavailable', 'conflict', 'failed' );
		$reasons = array( 'accepted', 'invalid_request', 'not_ready', 'stale_generation', 'not_found', 'forbidden', 'conflict', 'transient_failure', 'permanent_failure', 'cancelled', 'quarantined' );
		if ( ! is_array( $result ) || array_keys( $result ) !== $keys || self::SCHEMA_VERSION !== $result['schema_version'] || ! is_string( $result['state'] ) || ! in_array( $result['state'], $states, true ) || ! is_string( $result['reason_code'] ) || ! in_array( $result['reason_code'], $reasons, true ) ) {
			return null;
		}
		$job_envelope = null;
		if ( null !== $result['job_envelope'] ) {
			if ( ! is_array( $result['job_envelope'] ) ) {
				return null;
			}
			$job_envelope = self::normalize_job_envelope( $result['job_envelope'], false );
			if ( null === $job_envelope || ( null !== $forbidden_secret && self::contains_value( $job_envelope, $forbidden_secret ) ) ) {
				return null;
			}
			if ( 'ok' !== $result['state'] || 'accepted' !== $result['reason_code'] ) {
				return null;
			}
		} elseif ( 'ok' === $result['state'] && 'accepted' === $result['reason_code'] ) {
			return null;
		}
		if ( 'ok' === $result['state'] && ! in_array( $result['reason_code'], array( 'accepted', 'not_found' ), true ) ) {
			return null;
		}
		if ( 'conflict' === $result['state'] && 'conflict' !== $result['reason_code'] ) {
			return null;
		}
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => $result['state'],
			'job_envelope'   => $job_envelope,
			'reason_code'    => $result['reason_code'],
		);
	}

	/**
	 * Check whether a timestamp uses the accepted UTC text format and date range.
	 *
	 * @param mixed $value Timestamp value to validate.
	 * @return bool Whether the timestamp is valid.
	 */
	public static function valid_timestamp( $value ): bool {
		return Free_Library_Source_Scalar_Contract::valid_timestamp( $value );
	}

	/**
	 * Validate a command against the schema's declared job contract.
	 *
	 * @param mixed $command Command data to validate.
	 * @return array<string,mixed>|null Valid command, or null when invalid.
	 */
	private static function valid_command( $command ): ?array {
		$keys = array( 'schema_version', 'kind', 'payload_schema_version', 'max_attempts', 'idempotency_fingerprint', 'source_id', 'source_configuration_generation', 'payload' );
		if ( ! is_array( $command ) || array_keys( $command ) !== $keys || self::SCHEMA_VERSION !== $command['schema_version'] || ! is_string( $command['kind'] ) || ! is_int( $command['payload_schema_version'] ) || $command['payload_schema_version'] < 1 || ! is_int( $command['max_attempts'] ) || $command['max_attempts'] < 1 || $command['max_attempts'] > self::MAX_ATTEMPTS || ! self::valid_fingerprint( $command['idempotency_fingerprint'] ) || ! is_array( $command['payload'] ) ) {
			return null;
		}
		try {
			$schema = Free_Library_Source_Boundary_Contract::get_schema();
		} catch ( Throwable $exception ) {
			return null;
		}
		$finite_values    = $schema['finite_values'] ?? null;
		$declared_kinds   = is_array( $finite_values ) ? ( $finite_values['job_kinds'] ?? null ) : null;
		$payload_schemas  = $schema['job_contract']['payload_schemas'] ?? null;
		$source_ownership = $schema['job_contract']['source_ownership'] ?? null;
		$required_for     = is_array( $source_ownership ) ? ( $source_ownership['required_for'] ?? null ) : null;
		$forbidden_for    = is_array( $source_ownership ) ? ( $source_ownership['forbidden_for'] ?? null ) : null;
		if ( ! self::valid_string_list( $declared_kinds ) || ! is_array( $payload_schemas ) || array_keys( $payload_schemas ) !== $declared_kinds || ! in_array( $command['kind'], $declared_kinds, true ) || ! self::valid_string_list( $required_for ) || ! self::valid_string_list( $forbidden_for ) || array() !== array_intersect( $required_for, $forbidden_for ) || array() !== array_diff( $declared_kinds, array_merge( $required_for, $forbidden_for ) ) || array() !== array_diff( array_merge( $required_for, $forbidden_for ), $declared_kinds ) ) {
			return null;
		}
		$required_source  = in_array( $command['kind'], $required_for, true );
		$forbidden_source = in_array( $command['kind'], $forbidden_for, true );
		if (
			( $required_source && ( ! self::valid_uuid( $command['source_id'] ) || ! is_int( $command['source_configuration_generation'] ) || $command['source_configuration_generation'] < 1 ) )
			|| ( $forbidden_source && ( null !== $command['source_id'] || null !== $command['source_configuration_generation'] ) )
		) {
			return null;
		}
		$declared_types = $schema['job_contract']['payload_field_types'] ?? null;
		$types           = isset( $payload_schemas[ $command['kind'] ] ) && is_array( $payload_schemas[ $command['kind'] ] ) ? ( $payload_schemas[ $command['kind'] ][ $command['payload_schema_version'] ] ?? null ) : null;
		$forbidden       = $schema['redaction']['forbidden_durable_job_fields'] ?? null;
		if ( ! self::valid_field_type_list( $declared_types ) || ! self::valid_payload_schema( $types, $command['payload_schema_version'], $declared_types ) || ! is_array( $forbidden ) || ! self::valid_string_list( $forbidden ) || self::payload_schema_uses_forbidden_field( $types, $forbidden ) || array_keys( $types ) !== array_keys( $command['payload'] ) || self::contains_forbidden( $command['payload'], $forbidden, 0 ) ) {
			return null;
		}
		foreach ( $types as $field => $type ) {
			if ( ! self::valid_field_value( $command['payload'][ $field ], $type ) ) {
				return null;
			}
		}
		$payload_encoded = Free_Library_Source_Canonical_JSON::encode( $command['payload'] );
		if ( 'accepted' !== ( $payload_encoded['state'] ?? null ) ) {
			return null;
		}
		$identity = Free_Library_Source_Canonical_JSON::encode(
			array(
				'kind'                            => $command['kind'],
				'payload_schema_version'          => $command['payload_schema_version'],
				'max_attempts'                    => $command['max_attempts'],
				'source_id'                       => $command['source_id'],
				'source_configuration_generation' => $command['source_configuration_generation'],
				'payload'                         => $command['payload'],
			)
		);
		if ( 'accepted' !== ( $identity['state'] ?? null ) || ! hash_equals( $command['idempotency_fingerprint'], $identity['fingerprint'] ) ) {
			return null;
		}
		return $command;
	}

	/**
	 * Validate one checkpoint against its revision, fingerprint, and timestamp.
	 *
	 * @param mixed  $state       Checkpoint data to validate.
	 * @param int    $revision    Expected checkpoint revision.
	 * @param string $fingerprint Expected checkpoint fingerprint.
	 * @param string $updated_at  Job update timestamp used as an upper bound.
	 * @return bool Whether the checkpoint matches the supplied values.
	 */
	private static function valid_checkpoint_state( $state, int $revision, string $fingerprint, string $updated_at ): bool {
		$keys = array( 'schema_version', 'revision', 'cursor_id', 'cursor_fingerprint', 'counts', 'updated_at' );
		if ( ! is_array( $state ) || array_keys( $state ) !== $keys || self::SCHEMA_VERSION !== $state['schema_version'] || $revision !== $state['revision'] || ! self::valid_timestamp( $state['updated_at'] ) || $state['updated_at'] > $updated_at || ! self::valid_cursor_pair( $state['cursor_id'], $state['cursor_fingerprint'] ) || null === self::valid_counts( $state['counts'] ) ) {
			return false;
		}
		$encoded = Free_Library_Source_Canonical_JSON::encode( $state );
		return 'accepted' === ( $encoded['state'] ?? null ) && hash_equals( $fingerprint, $encoded['fingerprint'] );
	}

	/**
	 * Validate a terminal result against its completion timestamp.
	 *
	 * @param mixed  $result      Result data to validate.
	 * @param string $terminal_at Expected terminal timestamp.
	 * @return bool Whether the result is valid.
	 */
	private static function valid_result( $result, string $terminal_at ): bool {
		$keys = array( 'schema_version', 'reason_code', 'counts', 'completed_at' );
		if ( ! is_array( $result ) || array_keys( $result ) !== $keys || self::SCHEMA_VERSION !== $result['schema_version'] || 'accepted' !== $result['reason_code'] || null === self::valid_counts( $result['counts'] ) || ! self::valid_timestamp( $result['completed_at'] ) || $terminal_at !== $result['completed_at'] ) {
			return false;
		}
		$encoded = Free_Library_Source_Canonical_JSON::encode( $result );
		return 'accepted' === ( $encoded['state'] ?? null );
	}

	/**
	 * Validate a finite map of non-negative integer counters.
	 *
	 * @param mixed $counts Counter data to validate.
	 * @return array<string,int>|null Valid counters, or null when invalid.
	 */
	private static function valid_counts( $counts ): ?array {
		if ( ! is_array( $counts ) || count( $counts ) > 16 ) {
			return null;
		}
		$out = array();
		foreach ( $counts as $key => $value ) {
			if ( ! is_string( $key ) || 1 !== preg_match( '/^[a-z][a-z0-9_]{0,31}$/D', $key ) || ! is_int( $value ) || $value < 0 || $value > self::MAX_COUNT ) {
				return null;
			}
			$out[ $key ] = $value;
		}
		if ( array_key_exists( 'total_units', $out ) && ( ! array_key_exists( 'completed_units', $out ) || $out['completed_units'] > $out['total_units'] ) ) {
			return null;
		}
		return $out;
	}

	/**
	 * Validate the optional cursor identifier and its fingerprint as a pair.
	 *
	 * @param mixed $cursor_id  Cursor identifier to validate.
	 * @param mixed $fingerprint Cursor fingerprint to validate.
	 * @return bool Whether both values form a valid pair.
	 */
	private static function valid_cursor_pair( $cursor_id, $fingerprint ): bool {
		if ( null === $cursor_id && null === $fingerprint ) {
			return true;
		}
		return self::valid_opaque_id( $cursor_id ) && self::valid_fingerprint( $fingerprint ) && hash_equals( $fingerprint, hash( 'sha256', $cursor_id ) );
	}

	/**
	 * Check an opaque identifier against the accepted native string constraints.
	 *
	 * @param mixed $value Identifier value to validate.
	 * @return bool Whether the value is an accepted opaque identifier.
	 */
	private static function valid_opaque_id( $value ): bool {
		return is_string( $value ) && strlen( $value ) >= 1 && strlen( $value ) <= 191 && trim( $value ) === $value && 1 !== preg_match( '/[\x00-\x1F\x7F]/', $value ) && ( function_exists( 'mb_check_encoding' ) ? mb_check_encoding( $value, 'UTF-8' ) : 1 === preg_match( '//u', $value ) );
	}

	/**
	 * Validate a payload value against one declared field type.
	 *
	 * @param mixed  $value Value to validate.
	 * @param string $type  Declared field type.
	 * @return bool Whether the value matches the declared type.
	 */
	private static function valid_field_value( $value, string $type ): bool {
		if ( 1 === preg_match( '/^literal:([1-9][0-9]*)$/D', $type, $matches ) ) {
			return self::positive_decimal_fits_integer( $matches[1] ) && is_int( $value ) && (int) $matches[1] === $value;
		}
		switch ( $type ) {
			case 'opaque_id':
				return self::valid_opaque_id( $value );
			case 'nullable_opaque_id':
				return null === $value || self::valid_opaque_id( $value );
			case 'sha256_lower_hex':
				return self::valid_fingerprint( $value );
			case 'nullable_sha256_lower_hex':
				return null === $value || self::valid_fingerprint( $value );
			case 'positive_int':
				return is_int( $value ) && $value > 0;
		}
		if ( 1 !== preg_match( '/^bounded_positive_int:([1-9][0-9]*)$/D', $type, $matches ) || strlen( $matches[1] ) > strlen( (string) PHP_INT_MAX ) || ( strlen( $matches[1] ) === strlen( (string) PHP_INT_MAX ) && strcmp( $matches[1], (string) PHP_INT_MAX ) > 0 ) ) {
			return false;
		}
		return is_int( $value ) && $value > 0 && $value <= (int) $matches[1];
	}

	/**
	 * Validate one declared payload schema without trusting malformed type
	 * metadata. The first field is an exact literal matching the positive
	 * payload schema version.
	 *
	 * @param mixed             $types         Field-type map to validate.
	 * @param int               $version       Payload schema version to match.
	 * @param array<int,string> $declared_types Allowed field types from the contract.
	 * @return bool Whether the schema is valid for the supplied version.
	 */
	private static function valid_payload_schema( $types, int $version, array $declared_types ): bool {
		if ( ! is_array( $types ) || array() === $types || 'schema_version' !== (string) array_key_first( $types ) ) {
			return false;
		}
		$schema_type = $types['schema_version'] ?? null;
		if ( ! is_string( $schema_type ) || 1 !== preg_match( '/^literal:([1-9][0-9]*)$/D', $schema_type, $matches ) || ! self::positive_decimal_fits_integer( $matches[1] ) || (int) $matches[1] !== $version ) {
			return false;
		}
		foreach ( $types as $field => $type ) {
			if ( ! is_string( $field ) || '' === $field || ! is_string( $type ) || ! in_array( $type, $declared_types, true ) || ! self::valid_field_type( $type ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Check whether a field type is part of the accepted type vocabulary.
	 *
	 * @param string $type Field type to validate.
	 * @return bool Whether the type is supported.
	 */
	private static function valid_field_type( string $type ): bool {
		if ( in_array( $type, array( 'opaque_id', 'nullable_opaque_id', 'sha256_lower_hex', 'nullable_sha256_lower_hex', 'positive_int' ), true ) ) {
			return true;
		}
		if ( 1 === preg_match( '/^literal:([1-9][0-9]*)$/D', $type, $matches ) ) {
			return self::positive_decimal_fits_integer( $matches[1] );
		}
		return 1 === preg_match( '/^bounded_positive_int:([1-9][0-9]*)$/D', $type, $matches ) && self::positive_decimal_fits_integer( $matches[1] );
	}

	/**
	 * Validate a non-empty list of declared field types.
	 *
	 * @param mixed $types Field-type list to validate.
	 * @return bool Whether every list value is supported.
	 */
	private static function valid_field_type_list( $types ): bool {
		if ( ! self::valid_string_list( $types ) ) {
			return false;
		}
		foreach ( $types as $type ) {
			if ( ! self::valid_field_type( $type ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Compare a supplied decimal string with the platform integer maximum.
	 *
	 * @param string $value Decimal text to compare.
	 * @return bool Whether its normalized length and lexical value fit the maximum.
	 */
	private static function positive_decimal_fits_integer( string $value ): bool {
		$maximum = (string) PHP_INT_MAX;
		$value   = ltrim( $value, '0' );
		return '' !== $value && ( strlen( $value ) < strlen( $maximum ) || ( strlen( $value ) === strlen( $maximum ) && strcmp( $value, $maximum ) <= 0 ) );
	}

	/**
	 * Validate a non-empty list of unique non-empty strings.
	 *
	 * @param mixed $values Candidate list to validate.
	 * @return bool Whether the list contains only unique non-empty strings.
	 */
	private static function valid_string_list( $values ): bool {
		if ( ! is_array( $values ) || array_values( $values ) !== $values || array() === $values ) {
			return false;
		}
		$seen = array();
		foreach ( $values as $value ) {
			if ( ! is_string( $value ) || '' === $value || isset( $seen[ $value ] ) ) {
				return false;
			}
			$seen[ $value ] = true;
		}
		return true;
	}

	/**
	 * Check whether any declared field name is forbidden.
	 *
	 * @param array<string,string> $types     Field-type map to inspect.
	 * @param array<int,string>    $forbidden Forbidden field names.
	 * @return bool Whether the map contains a forbidden field.
	 */
	private static function payload_schema_uses_forbidden_field( array $types, array $forbidden ): bool {
		foreach ( array_keys( $types ) as $field ) {
			if ( in_array( $field, $forbidden, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Search nested array keys for forbidden field names within the schema depth.
	 *
	 * @param mixed             $value     Value tree to inspect.
	 * @param array<int,string> $forbidden Forbidden field names.
	 * @param int               $depth     Current traversal depth.
	 * @return bool Whether a forbidden field is present.
	 */
	private static function contains_forbidden( $value, array $forbidden, int $depth ): bool {
		if ( ! is_array( $value ) || $depth > Free_Library_Source_Canonical_JSON::MAX_DEPTH ) {
			return false;
		}
		foreach ( $value as $key => $child ) {
			if ( ( is_string( $key ) && in_array( $key, $forbidden, true ) ) || self::contains_forbidden( $child, $forbidden, $depth + 1 ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Search nested array string values for a supplied secret substring.
	 *
	 * @param mixed  $value  Value tree to inspect.
	 * @param string $needle Secret value to search for.
	 * @return bool Whether the substring occurs in a string value.
	 */
	private static function contains_value( $value, string $needle ): bool {
		if ( is_string( $value ) ) {
			return false !== strpos( $value, $needle );
		}
		if ( ! is_array( $value ) ) {
			return false;
		}
		foreach ( $value as $child ) {
			if ( self::contains_value( $child, $needle ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Check whether a value matches the accepted lowercase UUID form.
	 *
	 * @param mixed $value UUID value to validate.
	 * @return bool Whether the value matches the UUID pattern.
	 */
	private static function valid_uuid( $value ): bool {
		return Free_Library_Source_Scalar_Contract::valid_uuid( $value );
	}

	/**
	 * Check whether a value is a lowercase 64-character hexadecimal fingerprint.
	 *
	 * @param mixed $value Fingerprint value to validate.
	 * @return bool Whether the value matches the fingerprint format.
	 */
	private static function valid_fingerprint( $value ): bool {
		return Free_Library_Source_Scalar_Contract::valid_fingerprint( $value );
	}
}
