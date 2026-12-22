<?php
/**
 * Passive boundary for durable source/storage jobs.
 *
 * This declaration does not create a table, option queue, cron hook, worker,
 * lease, retry, or migration.  Existing purpose-built queues remain owners of
 * their current production work.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Revisioned durable-job operations for explicitly composed callers.
 */
interface Free_Library_Durable_Job_Store {
	/**
	 * Enqueue one schema-versioned, non-secret job envelope.
	 *
	 * @param array<string,mixed> $job_command Schema-versioned durable command envelope.
	 * @return array<string,mixed>
	 */
	public function enqueue( array $job_command ): array;

	/**
	 * Claim one bounded job lease for a system worker.
	 *
	 * @param array<string,mixed> $job_claim_request Worker, kind, batch and lease constraints.
	 * @return array<string,mixed>
	 */
	public function claim( array $job_claim_request ): array;

	/**
	 * Recover one bounded batch of expired leases for the requested declared
	 * kinds through exact state guards.
	 *
	 * @param array<string,mixed> $job_recovery_request Recovery schema, declared kinds and bounded batch size.
	 * @return array<string,mixed>
	 */
	public function recover_expired_leases( array $job_recovery_request ): array;

	/**
	 * Inspect one job through an exact revisioned locator without a lease.
	 *
	 * @param array<string,mixed> $job_locator Exact job identity and expected revision.
	 * @return array<string,mixed>
	 */
	public function inspect( array $job_locator ): array;

	/**
	 * Record a bounded, stale-safe checkpoint.
	 *
	 * @param array<string,mixed> $job_ref Exact current lease and revision reference.
	 * @param array<string,mixed> $job_checkpoint Next checkpoint revision, cursor binding and progress.
	 * @return array<string,mixed>
	 */
	public function checkpoint( array $job_ref, array $job_checkpoint ): array;

	/**
	 * Mark a job successful with a bounded result envelope.
	 *
	 * @param array<string,mixed> $job_ref Exact current lease and revision reference.
	 * @param array<string,mixed> $job_completion Completion reason and progress counts.
	 * @return array<string,mixed>
	 */
	public function complete( array $job_ref, array $job_completion ): array;

	/**
	 * Return a job to bounded retry scheduling.
	 *
	 * @param array<string,mixed> $job_ref Exact current lease and revision reference.
	 * @param array<string,mixed> $job_retry Retry delay, attempt and error fingerprint.
	 * @return array<string,mixed>
	 */
	public function retry( array $job_ref, array $job_retry ): array;

	/**
	 * Record terminal failure with a finite reason code.
	 *
	 * @param array<string,mixed> $job_ref Exact current lease and revision reference.
	 * @param array<string,mixed> $job_failure Terminal failure reason and error fingerprint.
	 * @return array<string,mixed>
	 */
	public function fail( array $job_ref, array $job_failure ): array;

	/**
	 * Quarantine an ambiguous or stale job without deleting audit facts.
	 *
	 * @param array<string,mixed> $job_locator Exact job identity and expected revision.
	 * @param array<string,mixed> $job_quarantine Quarantine reason and error fingerprint.
	 * @return array<string,mixed>
	 */
	public function quarantine( array $job_locator, array $job_quarantine ): array;

	/**
	 * Let the exact current lease quarantine an ambiguous executing job.
	 *
	 * @param array<string,mixed> $job_ref Exact current lease and revision reference.
	 * @param array<string,mixed> $job_quarantine Quarantine reason and error fingerprint.
	 * @return array<string,mixed>
	 */
	public function quarantine_leased( array $job_ref, array $job_quarantine ): array;

	/**
	 * Request cancellation by exact job revision; an unleased job needs no
	 * worker lease, while a leased job records a cooperative request.
	 *
	 * @param array<string,mixed> $job_locator Exact job identity and expected revision.
	 * @param array<string,mixed> $job_cancellation Cooperative cancellation reason.
	 * @return array<string,mixed>
	 */
	public function request_cancel( array $job_locator, array $job_cancellation ): array;

	/**
	 * Let the exact current lease acknowledge a cooperative cancellation.
	 *
	 * @param array<string,mixed> $job_ref Exact current lease and revision reference.
	 * @param array<string,mixed> $job_cancellation Cooperative cancellation reason.
	 * @return array<string,mixed>
	 */
	public function acknowledge_cancel( array $job_ref, array $job_cancellation ): array;

	/**
	 * Read the earliest pending time of queued or retry-wait jobs
	 * (available_at) and leased jobs (lease_expires_at) of the supplied kinds
	 * without taking a lease or writing state.
	 *
	 * @param array<string,mixed> $job_pending_request Declared kinds to inspect, and optionally the source_id whose jobs count.
	 * @return array<string,mixed>
	 */
	public function earliest_pending( array $job_pending_request ): array;

	/**
	 * Count jobs by kind and state without taking a lease or writing state.
	 *
	 * @param array<string,mixed> $job_status_request Bounded status read request.
	 * @return array<string,mixed>
	 */
	public function counts_by_kind_and_state( array $job_status_request ): array;
}
