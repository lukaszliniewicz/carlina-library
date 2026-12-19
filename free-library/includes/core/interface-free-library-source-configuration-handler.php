<?php
/**
 * Typed, source-owned normalization boundary for private configuration.
 *
 * Implementations are passive declarations until a connector slice registers
 * one.  They must not perform persistence, provider, filesystem, or network
 * work while normalizing a candidate.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Declare source-specific normalization of private configuration. */
interface Free_Library_Source_Configuration_Handler {
	/**
	 * Return this handler's source type.
	 *
	 * @return string One of the finite passive source types.
	 */
	public function source_type(): string;

	/**
	 * Return this handler's configuration schema version.
	 *
	 * @return int The handler's exact configuration schema version.
	 */
	public function schema_version(): int;

	/**
	 * Normalize a source-specific candidate into canonical JSON.
	 *
	 * A successful result must be exactly
	 * {state:accepted, reason:accepted, payload:<canonical JSON string>}.
	 * A rejected result must contain only state and reason.  The registry
	 * validates this shape and supplies the SHA-256 fingerprint.
	 *
	 * @param array<string,mixed> $candidate Source-specific configuration values.
	 * @return array<string,mixed>
	 */
	public function normalize( array $candidate ): array;
}
