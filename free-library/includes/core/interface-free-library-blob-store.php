<?php
/**
 * Passive boundary for bytes intentionally owned by a configured blob store.
 *
 * The current WordPress upload/local-storage paths remain authoritative until
 * a separately reviewed adapter migrates a complete caller family.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface Free_Library_Blob_Store {
	/**
	 * Return the redacted store descriptor defined by the schema contract.
	 *
	 * @return array<string,mixed>
	 */
	public function descriptor(): array;

	/**
	 * Copy or put bytes through a future protected application boundary.
	 *
	 * @param array<string,mixed> $blob_put_request Request values for writing one managed blob.
	 * @return array<string,mixed>
	 */
	public function put( array $blob_put_request ): array;

	/**
	 * Return bounded integrity and lifecycle facts for one managed blob.
	 *
	 * @param array<string,mixed> $managed_blob_ref Reference to the managed blob.
	 * @return array<string,mixed>
	 */
	public function stat( array $managed_blob_ref ): array;

	/**
	 * Open a delivery-owned read of one managed blob.
	 *
	 * This is an internal byte primitive, never an alternate public delivery
	 * facade.  Only the policy-bound delivery service may call it.
	 *
	 * @param array<string,mixed> $managed_blob_ref Reference to the managed blob.
	 * @param array<string,mixed> $delivery_access_context Delivery-owned context for reading the managed blob.
	 * @return array<string,mixed>
	 */
	public function open_read( array $managed_blob_ref, array $delivery_access_context ): array;

	/**
	 * Request deletion only after a separate reference-audit proof.
	 *
	 * @param array<string,mixed> $managed_blob_ref Reference to the managed blob.
	 * @param array<string,mixed> $reference_audit Reference-audit values supplied for the deletion request.
	 * @return array<string,mixed>
	 */
	public function request_delete( array $managed_blob_ref, array $reference_audit ): array;
}
