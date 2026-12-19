<?php
/**
 * Passive boundary for a deployment-provided ordered source-scan producer.
 *
 * Implementations may own bounded private enumeration state, but this
 * declaration is intentionally inert.  Loading it must not probe a source,
 * inspect deployment tools, start a process, open a file, register runtime
 * hooks, or persist any state.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Declare bounded ordered enumeration with inert loading. */
interface Free_Library_Ordered_Spool_Producer {
	/**
	 * Return immutable, redacted producer kind and contract facts.
	 *
	 * This method must be pure and must not perform deployment, filesystem,
	 * process, database, provider, or policy I/O.
	 *
	 * @return array{producer_kind:non-empty-string,producer_contract_version:positive-int}
	 * @see Free_Library_Ordered_Spool_Producer_Contract::validate_descriptor()
	 */
	public function descriptor(): array;

	/**
	 * Return one finite, redacted read-only deployment readiness envelope.
	 *
	 * Readiness is not execution authority and must not persist a probe result.
	 * The envelope has exactly schema_version, state, producer, spool,
	 * progress, and reason_code.  Its state is one of ready, progress, released,
	 * failed, unavailable, or conflict; all projections are finite and redacted.
	 *
	 * @return array{schema_version:1,state:'ready'|'progress'|'released'|'failed'|'unavailable'|'conflict',producer:array{producer_kind:non-empty-string,producer_contract_version:1}|null,spool:array<string,mixed>|null,progress:array<string,mixed>|null,reason_code:string}
	 * @see Free_Library_Ordered_Spool_Producer_Contract::validate_result()
	 */
	public function readiness(): array;

	/**
	 * Advance one bounded trusted in-process producer command.
	 *
	 * The result must remain path-free and must not expose raw names, command
	 * output, credentials, provider responses, or private diagnostic text.  The
	 * result uses the exact schema-v1 envelope documented by readiness().
	 *
	 * @param array{schema_version:1,scan_ref:string,spool_ref:string|null,producer_revision:positive-int|null,producer_fingerprint:string|null,directory_locator:string|null,entry_quota:positive-int,byte_quota:positive-int,step_limit:int,actor_id:positive-int} $command Exact server-derived bounded command in protocol order. The three resume fields are all null for an initial command or all populated for a resume.
	 * @return array{schema_version:1,state:'ready'|'progress'|'released'|'failed'|'unavailable'|'conflict',producer:array{producer_kind:non-empty-string,producer_contract_version:1}|null,spool:array<string,mixed>|null,progress:array<string,mixed>|null,reason_code:string}
	 * @see Free_Library_Ordered_Spool_Producer_Contract::validate_advance_command()
	 * @see Free_Library_Ordered_Spool_Producer_Contract::validate_result()
	 */
	public function advance( array $command ): array;

	/**
	 * Release only eligible private producer state after exact spool proof.
	 *
	 * The result uses the exact schema-v1 envelope documented by readiness().
	 *
	 * @param array{schema_version:1,spool_ref:string,producer_revision:positive-int,producer_fingerprint:string,actor_id:positive-int} $command Exact server-derived bounded command in protocol order.
	 * @return array{schema_version:1,state:'ready'|'progress'|'released'|'failed'|'unavailable'|'conflict',producer:array{producer_kind:non-empty-string,producer_contract_version:1}|null,spool:array<string,mixed>|null,progress:array<string,mixed>|null,reason_code:string}
	 * @see Free_Library_Ordered_Spool_Producer_Contract::validate_release_command()
	 * @see Free_Library_Ordered_Spool_Producer_Contract::validate_result()
	 */
	public function release( array $command ): array;
}
