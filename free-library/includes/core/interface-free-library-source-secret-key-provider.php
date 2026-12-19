<?php
/**
 * External key-ring boundary for the protected source-secret store.
 *
 * Implementations are supplied by a later deployment integration.  This
 * interface deliberately has no WordPress, option, filesystem, or provider
 * dependency: callers receive finite envelopes and must fail closed when a
 * provider is absent, malformed, or unavailable.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Supply active and retained keys for protected secret envelopes. */
interface Free_Library_Source_Secret_Key_Provider {
	/**
	 * Return the key selected for new envelopes.
	 *
	 * A successful result is exactly {status, key_id, key}; key is 32 raw
	 * bytes.  A failure is exactly {status, reason_code}, without key data.
	 * Implementations must not throw; the consumer still guards the boundary.
	 *
	 * @return array<string,mixed>
	 */
	public function active_key(): array;

	/**
	 * Resolve a retained key by its external, non-secret identifier.
	 *
	 * @param string $key_id Safe external key identifier.
	 * @return array<string,mixed>
	 */
	public function resolve_key( string $key_id ): array;
}
