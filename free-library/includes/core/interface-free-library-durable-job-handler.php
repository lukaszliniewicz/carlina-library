<?php
/**
 * Passive boundary for one durable-job kind.
 *
 * A handler is a future system executor.  It does not inherit the original
 * browser principal and must re-check source generation/readiness at runtime.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Declare one job kind and its already-claimed execution step. */
interface Free_Library_Durable_Job_Handler {
	/**
	 * Return the single finite job kind owned by this handler.
	 *
	 * @return string
	 */
	public function job_kind(): string;

	/**
	 * Return the payload schema version handled by this implementation.
	 *
	 * @return int
	 */
	public function schema_version(): int;

	/**
	 * Execute one already-claimed job envelope.
	 *
	 * @param array<string,mixed> $job_envelope Already-claimed job envelope.
	 * @return array<string,mixed>
	 */
	public function handle( array $job_envelope ): array;
}
