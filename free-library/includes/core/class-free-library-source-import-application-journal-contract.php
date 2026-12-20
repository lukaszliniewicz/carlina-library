<?php
/**
 * Pure schema-v1 contract for the protected import-application journal.
 *
 * The contract validates the small public control and redacted result shapes.
 * It does not resolve storage, evaluate policy, query WordPress, or mutate a
 * catalogue, source, binding, blob, or job.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Import_Application_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-import-application-contract.php';
}
if ( ! class_exists( 'Free_Library_Source_Import_Review_Journal_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-import-review-journal-contract.php';
}

/** Validate import-application journal control and result shapes. */
final class Free_Library_Source_Import_Application_Journal_Contract {
	/** Application journal contract schema version. */
	const SCHEMA_VERSION = 1;
	/** Source-boundary schema version associated with the application journal. */
	const SOURCE_SCHEMA_VERSION = 9;
	/** Prefix for opaque application references. */
	const APPLICATION_REF_PREFIX = 'import_application_v1_';
	/** Initial revision for a new application record. */
	const REVISION = 1;

	/**
	 * Accepted application result states.
	 *
	 * @var array<int,string>
	 */
	const STATES = array( 'ok', 'failed', 'conflict', 'unavailable' );
	/**
	 * Accepted application reason codes.
	 *
	 * @var array<int,string>
	 */
	const REASONS = array( 'accepted', 'invalid_request', 'forbidden', 'unsupported', 'not_ready', 'not_found', 'conflict', 'transient_failure', 'rollback_unconfirmed' );

	/** Return the application-journal schema declaration.
	 *
	 * @return array<string,mixed> Request and descriptor schema fields.
	 */
	public static function schema(): array {
		return array(
			'schema_version'        => self::SCHEMA_VERSION,
			'source_schema_version' => self::SOURCE_SCHEMA_VERSION,
			'application_ref'       => 'import_application_v1_lowercase_rfc4122_uuid',
			'inspect_request'       => array( 'exact_keys' => array( 'schema_version', 'application_ref' ) ),
			'resume_request'        => array( 'exact_keys' => array( 'schema_version', 'application_ref', 'expected_revision' ) ),
			'descriptor'            => array(
				'exact_keys' => self::descriptor_keys(),
				'redacted'   => true,
			),
			'runtime'               => array(
				'posture'        => 'require_only',
				'transport_free' => true,
				'byte_work'      => false,
			),
		);
	}

	/** Return descriptor keys in their accepted order.
	 *
	 * @return array<int,string> Ordered descriptor field names.
	 */
	public static function descriptor_keys(): array {
		return array( 'application_ref', 'revision', 'lifecycle_state', 'recovery_state', 'strategy', 'created_at', 'updated_at', 'prepared_at', 'blob_ready_at', 'applied_at' );
	}

	/** Check the exact opaque application-reference form.
	 *
	 * @param mixed $value Candidate application reference.
	 * @return bool Whether the value has the required reference form.
	 */
	public static function valid_application_ref( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^import_application_v1_[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value );
	}

	/** Build an opaque application reference from a valid UUID.
	 *
	 * @param mixed $uuid Candidate application UUID.
	 * @return ?string Application reference, or null for an invalid UUID.
	 */
	public static function ref_from_uuid( $uuid ): ?string {
		return self::valid_uuid( $uuid ) ? self::APPLICATION_REF_PREFIX . $uuid : null;
	}

	/** Extract a UUID from an exact application reference.
	 *
	 * @param mixed $ref Candidate application reference.
	 * @return ?string UUID from the reference, or null when invalid.
	 */
	public static function uuid_from_ref( $ref ): ?string {
		return self::valid_application_ref( $ref ) ? substr( $ref, strlen( self::APPLICATION_REF_PREFIX ) ) : null;
	}

	/** Check for a lowercase RFC 4122 version 4 UUID.
	 *
	 * @param mixed $value Candidate UUID.
	 * @return bool Whether the value has the required UUID form.
	 */
	public static function valid_uuid( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value );
	}

	/**
	 * Validate the exact application inspection request envelope.
	 *
	 * @param array<string,mixed> $request Request envelope.
	 * @return array<string,mixed>|null The unchanged request, or null when invalid.
	 */
	public static function validate_inspect_request( array $request ): ?array {
		return array_keys( $request ) === array( 'schema_version', 'application_ref' )
			&& self::SCHEMA_VERSION === ( $request['schema_version'] ?? null )
			&& self::valid_application_ref( $request['application_ref'] ?? null ) ? $request : null;
	}

	/**
	 * Validate the exact application resume request envelope.
	 *
	 * @param array<string,mixed> $request Request envelope.
	 * @return array<string,mixed>|null The unchanged request, or null when invalid.
	 */
	public static function validate_resume_request( array $request ): ?array {
		return array_keys( $request ) === array( 'schema_version', 'application_ref', 'expected_revision' )
			&& self::SCHEMA_VERSION === ( $request['schema_version'] ?? null )
			&& self::valid_application_ref( $request['application_ref'] ?? null )
			&& self::valid_positive_int( $request['expected_revision'] ?? null ) ? $request : null;
	}

	/** Validate the application result envelope and success descriptor.
	 *
	 * @param array<string,mixed> $result Result envelope to validate.
	 * @return bool Whether the result matches the application contract.
	 */
	public static function valid_result( array $result ): bool {
		if ( array_keys( $result ) !== array( 'schema_version', 'state', 'application', 'reason_code' )
			|| self::SCHEMA_VERSION !== ( $result['schema_version'] ?? null )
			|| ! in_array( $result['state'] ?? null, self::STATES, true )
			|| ! in_array( $result['reason_code'] ?? null, self::REASONS, true ) ) {
			return false;
		}
		if ( 'ok' === $result['state'] ) {
			return 'accepted' === $result['reason_code'] && self::valid_descriptor( $result['application'] ?? null );
		}
		return null === ( $result['application'] ?? null ) && 'accepted' !== $result['reason_code'];
	}

	/** Validate the redacted application descriptor fields.
	 *
	 * @param mixed $descriptor Candidate application descriptor.
	 * @return bool Whether the descriptor matches the journal contract.
	 */
	public static function valid_descriptor( $descriptor ): bool {
		return is_array( $descriptor )
			&& array_keys( $descriptor ) === self::descriptor_keys()
			&& self::valid_application_ref( $descriptor['application_ref'] ?? null )
			&& self::valid_positive_int( $descriptor['revision'] ?? null )
			&& in_array( $descriptor['lifecycle_state'] ?? null, array( 'prepared', 'copying', 'blob_ready', 'applied' ), true )
			&& self::valid_descriptor_recovery( $descriptor )
			&& in_array( $descriptor['strategy'] ?? null, array( Free_Library_Source_Import_Application_Contract::COPY_TO_MANAGED_BLOB, Free_Library_Source_Import_Application_Contract::BIND_SOURCE_OBJECT ), true )
			&& self::valid_timestamp( $descriptor['created_at'] ?? null )
			&& ( $descriptor['prepared_at'] ?? null ) === $descriptor['created_at']
			&& self::valid_descriptor_lifecycle( $descriptor );
	}

	/** Check the recovery-state combination for the descriptor lifecycle.
	 *
	 * @param array<string,mixed> $descriptor Application descriptor fields.
	 * @return bool Whether the recovery fields match this contract.
	 */
	private static function valid_descriptor_recovery( array $descriptor ): bool {
		if ( 'none' === ( $descriptor['recovery_state'] ?? null ) ) {
			return true;
		}
		return 'known_blob' === ( $descriptor['recovery_state'] ?? null )
			&& Free_Library_Source_Import_Application_Contract::COPY_TO_MANAGED_BLOB === ( $descriptor['strategy'] ?? null )
			&& ( ( 'copying' === ( $descriptor['lifecycle_state'] ?? null ) && 2 === ( $descriptor['revision'] ?? null ) )
				|| ( 'blob_ready' === ( $descriptor['lifecycle_state'] ?? null ) && 3 === ( $descriptor['revision'] ?? null ) ) );
	}

	/** Check lifecycle revision and timestamp relationships in a descriptor.
	 *
	 * @param array<string,mixed> $descriptor Application descriptor fields.
	 * @return bool Whether the lifecycle fields match this contract.
	 */
	private static function valid_descriptor_lifecycle( array $descriptor ): bool {
		if ( Free_Library_Source_Import_Application_Contract::BIND_SOURCE_OBJECT === $descriptor['strategy'] ) {
			if ( 'prepared' === $descriptor['lifecycle_state'] ) {
				return self::REVISION === $descriptor['revision'] && $descriptor['updated_at'] === $descriptor['created_at'] && null === $descriptor['blob_ready_at'] && null === $descriptor['applied_at'];
			}
			return 'applied' === $descriptor['lifecycle_state'] && 2 === $descriptor['revision'] && self::valid_timestamp( $descriptor['updated_at'] ) && null === $descriptor['blob_ready_at'] && $descriptor['applied_at'] === $descriptor['updated_at'];
		}

		if ( 'prepared' === $descriptor['lifecycle_state'] ) {
			return self::REVISION === $descriptor['revision'] && $descriptor['updated_at'] === $descriptor['created_at'] && null === $descriptor['blob_ready_at'] && null === $descriptor['applied_at'];
		}
		if ( 'copying' === $descriptor['lifecycle_state'] ) {
			return 2 === $descriptor['revision'] && self::valid_timestamp( $descriptor['updated_at'] ) && null === $descriptor['blob_ready_at'] && null === $descriptor['applied_at'];
		}
		if ( 'blob_ready' === $descriptor['lifecycle_state'] ) {
			return 3 === $descriptor['revision'] && self::valid_timestamp( $descriptor['updated_at'] ) && self::valid_timestamp( $descriptor['blob_ready_at'] ) && ( ( 'known_blob' === $descriptor['recovery_state'] && $descriptor['updated_at'] >= $descriptor['blob_ready_at'] ) || ( 'none' === $descriptor['recovery_state'] && $descriptor['updated_at'] === $descriptor['blob_ready_at'] ) ) && null === $descriptor['applied_at'];
		}
		return 4 === $descriptor['revision'] && self::valid_timestamp( $descriptor['updated_at'] ) && self::valid_timestamp( $descriptor['blob_ready_at'] ) && self::valid_timestamp( $descriptor['applied_at'] ) && $descriptor['updated_at'] === $descriptor['applied_at'];
	}

	/** Check for a bounded positive integer.
	 *
	 * @param mixed $value Candidate integer.
	 * @return bool Whether the value is within the positive range.
	 */
	public static function valid_positive_int( $value ): bool {
		return is_int( $value ) && 0 < $value && $value <= 9007199254740991;
	}

	/** Check fixed UTC timestamp text and its calendar round-trip.
	 *
	 * @param mixed $value Candidate timestamp.
	 * @return bool Whether the value passes the timestamp checks.
	 */
	public static function valid_timestamp( $value ): bool {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value ) ) {
			return false;
		}
		$date   = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, new DateTimeZone( 'UTC' ) );
		$errors = DateTimeImmutable::getLastErrors();
		return false !== $date && ( false === $errors || ( 0 === $errors['warning_count'] && 0 === $errors['error_count'] ) ) && $date->format( 'Y-m-d H:i:s' ) === $value;
	}
}
