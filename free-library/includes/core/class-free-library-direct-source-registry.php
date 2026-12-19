<?php
/**
 * Inert server-only registry for admitted direct catalogue sources.
 *
 * The registry accepts already-created source instances and already-
 * materialized admissions from a trusted composition boundary.  Construction
 * performs no source calls.  Resolution performs one descriptor call only;
 * stat, open, discover, capabilities, and readiness are never invoked by
 * this registry.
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

/**
 * Hold admitted direct-source instances and resolve them through one descriptor read.
 */
final class Free_Library_Direct_Source_Registry {
	const RESULT_SCHEMA_VERSION = 1;

	/**
	 * Validated source and admission pairs indexed by source UUID.
	 *
	 * @var array<string,array{source:Free_Library_Catalogue_Source,admission:array<string,mixed>}> Validated source and admission pairs indexed by source UUID.
	 */
	private $sources = array();

	/**
	 * Construct from exact source/admission pairs without inspecting sources.
	 *
	 * @param array<mixed,mixed> $sources Source and complete-admission pairs supplied by the trusted composition boundary.
	 * @throws InvalidArgumentException When a source/admission pair is invalid or duplicates a registered UUID.
	 */
	public function __construct( array $sources = array() ) {
		foreach ( $sources as $candidate ) {
			if ( ! is_array( $candidate ) || array_keys( $candidate ) !== array( 'source', 'admission' ) || ! $candidate['source'] instanceof Free_Library_Catalogue_Source ) {
				throw new InvalidArgumentException( 'Invalid direct-source registry.' );
			}
			$admission = is_array( $candidate['admission'] ) ? Free_Library_Direct_Source_Admission_Contract::validate_complete_admission( $candidate['admission'] ) : null;
			if ( null === $admission ) {
				throw new InvalidArgumentException( 'Invalid direct-source registry.' );
			}
			$source_uuid = $admission['source_uuid'];
			if ( isset( $this->sources[ $source_uuid ] ) ) {
				throw new InvalidArgumentException( 'Invalid direct-source registry.' );
			}
			$this->sources[ $source_uuid ] = array(
				'source'    => $candidate['source'],
				'admission' => $admission,
			);
		}
	}

	/**
	 * Resolve one exact source identity after one descriptor read.
	 *
	 * @param mixed $source_uuid Source UUID to resolve.
	 * @param mixed $source_type Source type expected for the registered admission.
	 * @param mixed $source_configuration_generation Generation expected for the registered admission.
	 * @return array<string,mixed> Accepted source and admission data, or a finite rejection result.
	 */
	public function resolve( $source_uuid, $source_type, $source_configuration_generation ): array {
		if ( ! Free_Library_Direct_Source_Admission_Contract::valid_uuid( $source_uuid )
			|| Free_Library_Direct_Source_Admission_Contract::SOURCE_TYPE !== $source_type
			|| ! Free_Library_Direct_Source_Admission_Contract::valid_positive_int( $source_configuration_generation )
		) {
			return self::failure( 'invalid_request' );
		}
		if ( ! isset( $this->sources[ $source_uuid ] ) ) {
			return self::failure( 'source_not_registered' );
		}

		$registered = $this->sources[ $source_uuid ];
		$admission  = $registered['admission'];
		if ( $admission['source_type'] !== $source_type || $admission['source_configuration_generation'] !== $source_configuration_generation ) {
			return self::failure( 'admission_mismatch' );
		}
		$verified_admission = Free_Library_Direct_Source_Admission_Contract::validate_complete_admission( $admission );
		if ( null === $verified_admission ) {
			return self::failure( 'admission_mismatch' );
		}

		try {
			$descriptor = $registered['source']->descriptor();
		} catch ( Throwable $exception ) {
			return self::failure( 'descriptor_failed' );
		}
		if ( ! self::valid_descriptor( $descriptor, $source_uuid, $source_type, $source_configuration_generation ) ) {
			return self::failure( self::descriptor_reason( $descriptor, $source_uuid, $source_configuration_generation ) );
		}

		return array(
			'state'                 => 'accepted',
			'reason'                => 'accepted',
			'source'                => $registered['source'],
			'admission'             => $verified_admission,
			'admission_fingerprint' => $verified_admission['admission_fingerprint'],
		);
	}

	/**
	 * Validate the one descriptor envelope returned by a source.
	 *
	 * @param mixed  $descriptor Descriptor returned by the registered source.
	 * @param string $source_uuid Expected source UUID.
	 * @param string $source_type Expected source type.
	 * @param int    $generation Expected configuration generation.
	 * @return bool Whether the descriptor matches the expected source identity and readiness fields.
	 */
	private static function valid_descriptor( $descriptor, string $source_uuid, string $source_type, int $generation ): bool {
		if ( ! is_array( $descriptor )
			|| array_keys( $descriptor ) !== array( 'schema_version', 'source_id', 'source_type', 'label', 'enabled', 'configuration_generation', 'capabilities', 'readiness' )
			|| 1 !== ( $descriptor['schema_version'] ?? null )
			|| ( $descriptor['source_id'] ?? null ) !== $source_uuid
			|| ( $descriptor['source_type'] ?? null ) !== $source_type
			|| ! self::valid_label( $descriptor['label'] ?? null )
			|| true !== ( $descriptor['enabled'] ?? null )
			|| ( $descriptor['configuration_generation'] ?? null ) !== $generation
			|| array( 'stat', 'read' ) !== ( $descriptor['capabilities'] ?? null )
		) {
			return false;
		}

		$readiness = $descriptor['readiness'] ?? null;
		return is_array( $readiness )
			&& array_keys( $readiness ) === array( 'schema_version', 'state', 'reason_code', 'configuration_generation', 'checked_at' )
			&& 1 === ( $readiness['schema_version'] ?? null )
			&& 'ready' === ( $readiness['state'] ?? null )
			&& 'accepted' === ( $readiness['reason_code'] ?? null )
			&& ( $readiness['configuration_generation'] ?? null ) === $generation
			&& self::valid_timestamp( $readiness['checked_at'] ?? null );
	}

	/**
	 * Return a finite reason without exposing descriptor contents.
	 *
	 * @param mixed  $descriptor Descriptor returned by the registered source.
	 * @param string $source_uuid Expected source UUID.
	 * @param int    $generation Expected configuration generation.
	 * @return string Finite reason for rejecting the descriptor.
	 */
	private static function descriptor_reason( $descriptor, string $source_uuid, int $generation ): string {
		if ( ! is_array( $descriptor ) ) {
			return 'malformed_descriptor';
		}
		if ( array_key_exists( 'enabled', $descriptor ) && false === $descriptor['enabled'] ) {
			return 'source_disabled';
		}
		if ( array_key_exists( 'configuration_generation', $descriptor ) && $generation !== $descriptor['configuration_generation'] ) {
			return 'source_mismatch';
		}
		$readiness = $descriptor['readiness'] ?? null;
		if ( is_array( $readiness ) && 'ready' !== ( $readiness['state'] ?? null ) ) {
			return 'source_not_ready';
		}
		if ( array_key_exists( 'source_id', $descriptor ) && $source_uuid !== $descriptor['source_id'] ) {
			return 'source_mismatch';
		}
		return 'malformed_descriptor';
	}

	/**
	 * Check the accepted UTC timestamp representation.
	 *
	 * @param mixed $value Value to validate against the method contract.
	 * @return bool Whether the value matches the accepted UTC timestamp format.
	 */
	private static function valid_timestamp( $value ): bool {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value ) || 1000 > (int) substr( $value, 0, 4 ) ) {
			return false;
		}
		try {
			$parsed = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, new DateTimeZone( 'UTC' ) );
		} catch ( Throwable $exception ) {
			return false;
		}
		return false !== $parsed && $parsed->format( 'Y-m-d H:i:s' ) === $value;
	}

	/**
	 * Check the accepted source label representation.
	 *
	 * @param mixed $value Value to validate against the method contract.
	 * @return bool Whether the value is a valid source label.
	 */
	private static function valid_label( $value ): bool {
		if ( ! is_string( $value ) || '' === $value || trim( $value ) !== $value || 1 !== preg_match( '//u', $value ) || 0 !== preg_match( '/[\\x00-\\x1F\\x7F]/', $value ) ) {
			return false;
		}
		$length = function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : strlen( $value );
		return 191 >= $length;
	}

	/**
	 * Build a finite rejected registry result.
	 *
	 * @param string $reason Reason code to include in the result.
	 * @return array<string,string> Finite failure result envelope.
	 */
	private static function failure( string $reason ): array {
		$allowed = array( 'invalid_request', 'source_not_registered', 'admission_mismatch', 'descriptor_failed', 'malformed_descriptor', 'source_mismatch', 'source_disabled', 'source_not_ready' );
		return array(
			'state'  => 'rejected',
			'reason' => in_array( $reason, $allowed, true ) ? $reason : 'malformed_descriptor',
		);
	}
}
