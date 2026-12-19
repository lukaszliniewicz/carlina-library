<?php
/**
 * Opaque, stat-only capability for rediscovering one managed blob.
 *
 * The underlying store remains private so drift recovery cannot acquire its
 * put, read, or delete operations. This declaration performs no I/O until the
 * trusted in-process handler invokes stat().
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! interface_exists( 'Free_Library_Blob_Store', false ) ) {
	require_once __DIR__ . '/interface-free-library-blob-store.php';
}

/** Exposes managed-blob stat through a private store reference. */
final class Free_Library_Managed_Blob_Stat_Probe {
	/**
	 * Store used to perform stat lookups.
	 *
	 * @var Free_Library_Blob_Store
	 */
	private Free_Library_Blob_Store $store;

	/**
	 * Retain the supplied store for stat lookups.
	 *
	 * @param Free_Library_Blob_Store $store Already-composed blob store.
	 */
	public function __construct( Free_Library_Blob_Store $store ) {
		$this->store = $store;
	}

	/**
	 * Request stat information for a managed blob reference.
	 *
	 * @param array<string,mixed> $reference Managed blob reference to check.
	 * @return array<string,mixed>
	 */
	public function stat( array $reference ): array {
		return $this->store->stat( $reference );
	}
}
