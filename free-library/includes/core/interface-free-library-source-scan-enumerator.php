<?php
/**
 * Lists a source page by page into the scan store.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Depth-first listing whose position is the scan session's cursor. */
interface Free_Library_Source_Scan_Enumerator {
	/**
	 * What a new scan session starts with.
	 *
	 * @return array{contract_version:int,policy_fingerprint:string,initial_cursor:array<string,mixed>}
	 */
	public function traversal(): array;

	/**
	 * List the next page and record it.
	 *
	 * @param array<array-key,mixed> $request `{schema_version, scan_ref, expected_revision, expected_cursor_fingerprint, actor, limit}`.
	 * @return array<string,mixed> `{state, reason_code, session}`, as the scan store answers.
	 */
	public function enumerate_page( array $request ): array;
}
