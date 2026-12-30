<?php
/**
 * Registry for typed source-configuration handlers.
 *
 * This registry is deliberately inert: it does not discover or instantiate
 * handlers.  Connector code supplies already-created implementations at a
 * later, explicitly wired boundary.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! interface_exists( 'Free_Library_Source_Configuration_Handler' ) ) {
	require_once __DIR__ . '/interface-free-library-source-configuration-handler.php';
}
if ( ! class_exists( 'Free_Library_Source_Canonical_JSON' ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}

/** Registers and resolves supplied source-configuration handlers. */
final class Free_Library_Source_Configuration_Handler_Registry {
	/** Configuration schema version supported by this registry. */
	const CONFIGURATION_SCHEMA_VERSION = 1;

	/** Registered handlers indexed by source type.
	 *
	 * @var array<string,Free_Library_Source_Configuration_Handler>
	 */
	private $handlers = array();

	/** Results from constructor-time handler registration attempts.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private $registration_results = array();

	/**
	 * Register each supplied, already-created handler.
	 *
	 * @param array<int,mixed> $handlers Already-created handlers only.
	 */
	public function __construct( array $handlers = array() ) {
		foreach ( $handlers as $handler ) {
			$this->registration_results[] = $this->add( $handler );
		}
	}

	/**
	 * Add one handler after validating its descriptor.
	 *
	 * @param mixed $handler Handler instance to validate and register.
	 * @return array<string,mixed> Accepted registration result or finite failure result.
	 */
	public function add( $handler ): array {
		if ( ! $handler instanceof Free_Library_Source_Configuration_Handler ) {
			return self::failure( 'invalid_handler' );
		}

		try {
			$source_type    = $handler->source_type();
			$schema_version = $handler->schema_version();
		} catch ( Throwable $exception ) {
			return self::failure( 'handler_descriptor_failed' );
		}
		if ( ! in_array( $source_type, self::source_types(), true ) ) {
			return self::failure( 'unsupported_source_type' );
		}
		if ( self::CONFIGURATION_SCHEMA_VERSION !== $schema_version ) {
			return self::failure( 'unsupported_schema_version' );
		}
		if ( isset( $this->handlers[ $source_type ] ) ) {
			return self::failure( 'duplicate_source_type' );
		}

		$this->handlers[ $source_type ] = $handler;
		return array(
			'state'          => 'accepted',
			'reason'         => 'accepted',
			'source_type'    => $source_type,
			'schema_version' => self::CONFIGURATION_SCHEMA_VERSION,
		);
	}

	/**
	 * Return an internal handler, if one was registered exactly.
	 *
	 * @param string $source_type Source type requested from the registry.
	 * @param int    $schema_version Configuration schema version requested.
	 * @return Free_Library_Source_Configuration_Handler|null Matching handler, or null when none is registered.
	 */
	public function get( string $source_type, int $schema_version ) {
		if ( self::CONFIGURATION_SCHEMA_VERSION !== $schema_version || ! isset( $this->handlers[ $source_type ] ) ) {
			return null;
		}
		return $this->handlers[ $source_type ];
	}

	/** Returns recorded constructor-time registration results.
	 *
	 * @return array<int,array<string,mixed>> Ordered registration results.
	 */
	public function get_registration_results(): array {
		return $this->registration_results;
	}

	/** Lists the source types supported by this registry.
	 *
	 * @return array<int,string> Ordered source type identifiers.
	 */
	public static function source_types(): array {
		return array( 'local_mount', 'webdav', 's3', 'gdrive', 'catalogue_file' );
	}

	/**
	 * Normalize through one registered handler and verify canonical JSON.
	 *
	 * @param string              $source_type Source type whose handler is requested.
	 * @param int                 $schema_version Configuration schema version requested.
	 * @param array<string,mixed> $candidate Candidate configuration values for the handler.
	 * @return array<string,mixed> Normalized payload result or finite failure result.
	 */
	public function normalize( string $source_type, int $schema_version, array $candidate ): array {
		$handler = $this->get( $source_type, $schema_version );
		if ( null === $handler ) {
			return self::failure( 'handler_not_registered' );
		}

		try {
			$result = $handler->normalize( $candidate );
		} catch ( Throwable $exception ) {
			return self::failure( 'handler_failed' );
		}
		$keys = array_keys( $result );
		if ( array( 'state', 'reason' ) === $keys ) {
			return 'rejected' === ( $result['state'] ?? null )
				? self::failure( 'handler_rejected' )
				: self::failure( 'handler_malformed' );
		}
		if ( array( 'state', 'reason', 'payload' ) !== $keys || 'accepted' !== ( $result['state'] ?? null ) || 'accepted' !== ( $result['reason'] ?? null ) || ! is_string( $result['payload'] ) ) {
			return self::failure( 'handler_malformed' );
		}

		$verified = Free_Library_Source_Canonical_JSON::verify_payload( $result['payload'], hash( 'sha256', $result['payload'] ) );
		if ( 'accepted' !== $verified['state'] || $result['payload'] !== $this->canonical_payload_from_string( $result['payload'] ) ) {
			return self::failure( 'handler_noncanonical' );
		}

		return array(
			'state'          => 'accepted',
			'reason'         => 'accepted',
			'source_type'    => $source_type,
			'schema_version' => $schema_version,
			'payload'        => $result['payload'],
			'fingerprint'    => $verified['fingerprint'],
		);
	}

	/**
	 * Decode and re-encode only to prove byte-exact canonicality.  The return
	 * value is empty on failure so no candidate payload can enter an error.
	 *
	 * @param string $payload Canonical JSON payload string.
	 * @return string Re-encoded canonical payload, or an empty string when invalid.
	 */
	private function canonical_payload_from_string( string $payload ): string {
		try {
			$value = json_decode( $payload, true, Free_Library_Source_Canonical_JSON::MAX_DEPTH, JSON_BIGINT_AS_STRING | JSON_THROW_ON_ERROR );
		} catch ( Throwable $exception ) {
			return '';
		}
		$encoded = Free_Library_Source_Canonical_JSON::encode( $value );
		return 'accepted' === $encoded['state'] && isset( $encoded['payload'] ) ? $encoded['payload'] : '';
	}

	/** Builds a finite rejection result for a supported reason.
	 *
	 * @param string $reason Requested rejection reason.
	 * @return array<string,string> Rejected state and normalized reason.
	 */
	private static function failure( string $reason ): array {
		$allowed = array( 'invalid_handler', 'handler_descriptor_failed', 'unsupported_source_type', 'unsupported_schema_version', 'duplicate_source_type', 'handler_not_registered', 'handler_failed', 'handler_malformed', 'handler_rejected', 'handler_noncanonical' );
		return array(
			'state'  => 'rejected',
			'reason' => in_array( $reason, $allowed, true ) ? $reason : 'handler_malformed',
		);
	}
}
