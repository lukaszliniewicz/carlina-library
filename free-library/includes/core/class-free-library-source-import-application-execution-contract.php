<?php
/**
 * Internal schema-v1 command contract for reviewed-import lifecycle writes.
 *
 * This contract is deliberately not a REST, MCP, job, or browser envelope.
 * It validates only bounded command shapes consumed by the trusted in-process
 * application journal after an explicit authenticated actor is supplied.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Import_Application_Journal_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-import-application-journal-contract.php';
}

/** Defines command shapes accepted by the reviewed-import application journal. */
final class Free_Library_Source_Import_Application_Execution_Contract {
	/** Schema version accepted by these application commands. */
	const SCHEMA_VERSION = 1;

	/**
	 * Return the internal command vocabulary.
	 *
	 * @return array<string,mixed>
	 */
	public static function schema(): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'posture'        => 'require_only_internal_trusted_execution',
			'transport_safe' => false,
			'byte_work'      => false,
			'commands'       => array(
				'begin_copy'        => array( 'schema_version', 'application_ref', 'expected_revision' ),
				'record_blob_ready' => array( 'schema_version', 'application_ref', 'expected_revision', 'managed_blob_ref' ),
				'finalize_binding'  => array( 'schema_version', 'application_ref', 'expected_revision', 'managed_blob_ref' ),
			),
		);
	}

	/**
	 * Validate the command shape for beginning a managed copy.
	 *
	 * @param array<string,mixed> $command Internal command.
	 * @return array<string,mixed>|null
	 */
	public static function validate_begin_copy( array $command ): ?array {
		return self::validate_base( $command );
	}

	/**
	 * Validate the command shape for recording an available blob reference.
	 *
	 * @param array<string,mixed> $command Internal command.
	 * @return array<string,mixed>|null
	 */
	public static function validate_record_blob_ready( array $command ): ?array {
		return self::validate_with_blob( $command );
	}

	/**
	 * Validate the command shape for finalizing a binding.
	 *
	 * @param array<string,mixed> $command Internal command.
	 * @return array<string,mixed>|null
	 */
	public static function validate_finalize_binding( array $command ): ?array {
		return self::validate_with_blob( $command );
	}

	/**
	 * Validate the common fields used by application commands.
	 *
	 * @param array<string,mixed> $command Internal command.
	 * @return array<string,mixed>|null
	 */
	private static function validate_base( array $command ): ?array {
		return array_keys( $command ) === array( 'schema_version', 'application_ref', 'expected_revision' )
			&& self::SCHEMA_VERSION === ( $command['schema_version'] ?? null )
			&& Free_Library_Source_Import_Application_Journal_Contract::valid_application_ref( $command['application_ref'] ?? null )
			&& Free_Library_Source_Import_Application_Journal_Contract::valid_positive_int( $command['expected_revision'] ?? null )
			? $command : null;
	}

	/**
	 * Validate an application command that includes a blob reference.
	 *
	 * @param array<string,mixed> $command Internal command.
	 * @return array<string,mixed>|null
	 */
	private static function validate_with_blob( array $command ): ?array {
		if ( array_keys( $command ) !== array( 'schema_version', 'application_ref', 'expected_revision', 'managed_blob_ref' ) ) {
			return null;
		}
		$base = self::validate_base(
			array(
				'schema_version'    => $command['schema_version'] ?? null,
				'application_ref'   => $command['application_ref'] ?? null,
				'expected_revision' => $command['expected_revision'] ?? null,
			)
		);
		return is_array( $base ) && self::valid_available_local_private_blob_ref( $command['managed_blob_ref'] ?? null ) ? $command : null;
	}

	/**
	 * Check whether a value has the exact available local-private blob-reference shape.
	 *
	 * @param mixed $reference Candidate managed blob reference.
	 * @return bool Whether the reference shape is accepted by this contract.
	 */
	public static function valid_available_local_private_blob_ref( $reference ): bool {
		return is_array( $reference )
			&& array_keys( $reference ) === array( 'schema_version', 'blob_id', 'store_kind', 'integrity', 'lifecycle_state' )
			&& self::SCHEMA_VERSION === ( $reference['schema_version'] ?? null )
			&& self::valid_uuid( $reference['blob_id'] ?? null )
			&& 'local_private' === ( $reference['store_kind'] ?? null )
			&& is_array( $reference['integrity'] ?? null )
			&& array_keys( $reference['integrity'] ) === array( 'algorithm', 'fingerprint' )
			&& 'sha256' === ( $reference['integrity']['algorithm'] ?? null )
			&& self::valid_fingerprint( $reference['integrity']['fingerprint'] ?? null )
			&& 'available' === ( $reference['lifecycle_state'] ?? null );
	}

	/**
	 * Check whether a value has the expected lowercase UUID v4 format.
	 *
	 * @param mixed $value Candidate UUID value.
	 * @return bool Whether the value matches the UUID format.
	 */
	private static function valid_uuid( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value );
	}
	/**
	 * Check whether a value has the expected lowercase 64-hex fingerprint format.
	 *
	 * @param mixed $value Candidate fingerprint value.
	 * @return bool Whether the value matches the fingerprint format.
	 */
	private static function valid_fingerprint( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value );
	}
}
