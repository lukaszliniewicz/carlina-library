<?php
/**
 * Passive provider for an installation-scoped content-analysis key.
 *
 * The provider is deliberately narrower than the source-secret boundary.  It
 * supplies one externally managed, versioned key for blinded content
 * fingerprints and never exposes provider storage or key material to a
 * caller-facing result.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Supply the current key descriptor for blinded content analysis. */
interface Free_Library_Source_Analysis_Content_Key_Provider {
	/**
	 * Return the current key descriptor or a finite unavailable result.
	 *
	 * @return array<string,mixed>
	 */
	public function active_key(): array;
}
