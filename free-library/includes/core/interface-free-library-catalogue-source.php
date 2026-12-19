<?php
/**
 * Passive boundary for an externally owned catalogue source.
 *
 * Concrete connectors may be loaded as inert classes, but plugin bootstrap
 * does not register or instantiate them.  This declaration itself does not
 * discover, import, authorize, or persist anything.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface Free_Library_Catalogue_Source {
	/**
	 * Return the redacted source descriptor defined by the schema contract.
	 *
	 * @return array<string,mixed>
	 */
	public function descriptor(): array;

	/**
	 * Return finite capability values for this source.
	 *
	 * @return array<string,mixed>
	 */
	public function capabilities(): array;

	/**
	 * Return finite readiness values for this source.
	 *
	 * @return array<string,mixed>
	 */
	public function readiness(): array;

	/**
	 * Enumerate one bounded, observational discovery page.
	 *
	 * @param array<string,mixed> $discovery_cursor Cursor for this discovery page.
	 * @param int                 $bounded_limit Maximum number of observations requested for this page.
	 * @return array<string,mixed>
	 */
	public function discover( array $discovery_cursor, int $bounded_limit ): array;

	/**
	 * Observe one externally owned source object.
	 *
	 * @param array<string,mixed> $source_object_ref Reference to one externally owned source object.
	 * @return array<string,mixed>
	 */
	public function stat( array $source_object_ref ): array;

	/**
	 * Open a delivery-owned read without making an authorization decision.
	 *
	 * This low-level method is not a controller/Reader/MCP byte-access facade.
	 * Only the delivery service may call it after exact policy/asset binding;
	 * the source must still reject a stale configuration generation.
	 *
	 * @param array<string,mixed> $source_object_ref Reference to the externally owned source object.
	 * @param array<string,mixed> $delivery_access_context Delivery-owned context for the source read.
	 * @return array<string,mixed>
	 */
	public function open_read( array $source_object_ref, array $delivery_access_context ): array;
}
