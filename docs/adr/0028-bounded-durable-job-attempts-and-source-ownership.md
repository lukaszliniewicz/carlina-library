# ADR-0028: Bind durable-job attempts and source ownership in the command

**Status:** Accepted\
**Date:** 2026-08-25\
**Target:** Phase 3 P3-01d\
**Builds on:** ADR-0025, ADR-0026, and ADR-0027\
**Supersedes:** Only ADR-0025's incomplete durable `job_command` identity and
source-ownership rules

## Context

ADR-0025 defined a passive finite durable-job state machine before a concrete
store existed. ADR-0026 then created an empty `durable_jobs` table through the
explicit source-schema maintenance lifecycle. P3-01d is the first slice that
can persist a command or execute a transition against that table.

Two ambiguities must be resolved before implementation.

First, the accepted command does not carry `max_attempts`, while the table has a
defensive database default of `1`. A successful claim increments `attempt`.
Using the database default implicitly would therefore make the declared retry
and expired-lease recovery transitions unreachable after the first claim.
Choosing a hidden store constant would make retry policy absent from the
idempotent command identity.

Second, the command has nullable `source_id` and
`source_configuration_generation` fields but does not assign their ownership by
job kind. Protected source services expose a stable source UUID, while the
table deliberately stores the internal numeric catalogue-source relation. A
store must not guess whether a cleanup job belongs to a source or expose the
numeric database identity as the command contract.

## Decision

### Attempt policy is explicit and fingerprinted

The schema-v1 `job_command` gains an exact positive integer `max_attempts`
field. Its accepted closed interval is 1–10. Values outside that interval,
numeric strings, booleans, floats, missing fields, and extra fields fail closed;
the store never clamps them.

`max_attempts` participates in the canonical idempotency input beside kind,
payload schema version, source UUID, source configuration generation, and the
exact payload. The caller supplies the lowercase SHA-256 idempotency
fingerprint, and the store recomputes it over that complete command identity
before any insert or reuse decision. Exact reuse must match the complete
canonical command. A same-scope row with different command facts is a conflict.

The database column default remains `1` as a defensive schema fallback, but a
P3-01d store insert always writes the validated command value explicitly. A
one-attempt command is valid and intentionally has no retry after its first
successful claim; a command that needs replay must request more than one attempt
as part of its durable identity.

### Source ownership is exact per job kind

The source fields retain their fixed positions in every exact job-command
envelope, with these per-kind rules:

| Job kind | `source_id` | `source_configuration_generation` |
| --- | --- | --- |
| `source_discovery` | Required lowercase RFC 4122 source UUID | Required positive integer |
| `source_observation` | Required lowercase RFC 4122 source UUID | Required positive integer |
| `blob_import` | Required lowercase RFC 4122 source UUID | Required positive integer |
| `blob_cleanup` | Must be `null` | Must be `null` |

For a source-bound command, enqueue resolves the UUID to exactly one
`catalogue_sources.id` row and proves the command generation equals the current
source configuration generation before inserting. The table stores only that
numeric relation and exact generation. Inspect, claim, and every returned job
envelope join the relation back to the stable source UUID; they never expose the
numeric ID. A missing source or changed generation fails closed. Claim also
rechecks the current generation and quarantines a queued or retry-wait job that
has become stale, as ADR-0025 already requires.

`blob_cleanup` owns Library-managed bytes rather than an external source
observation. It must not acquire a source relation merely because the blob may
historically have originated elsewhere.

### The passive contract remains schema version 1

No concrete durable store, runtime caller, production handler, or persisted job
exists before P3-01d, and no post-hotfix Phase 3 checkpoint has been deployed.
This correction therefore closes an unimplemented schema-v1 command before its
first writer rather than introducing a compatibility migration. The source
boundary table schema remains version 2 and requires no DDL change.

P3-01d may now add an inert handler registry and a transport-free store. It may
not register a production handler, call `handle()`, schedule WP-Cron, add a CLI
worker, scan/import content, contact a provider, open a filesystem path, or
migrate an existing purpose-built queue. Those remain their accepted later
slices.

## Consequences

- Retry and expired-lease recovery are reachable only when the originating
  command explicitly budgets another attempt.
- Changing the attempt budget changes the command fingerprint and cannot
  silently mutate an existing idempotent job.
- Source jobs are generation-stable without exposing internal numeric IDs.
- Managed-blob cleanup stays independent from connector/source lifetime.
- The existing table, explicit maintenance lifecycle, and production queues do
  not change.

## Rejected alternatives

- **Use the table default for every enqueue:** this makes normal retry
  unreachable and leaves caller intent outside the command.
- **Choose a store-wide retry constant:** hidden policy is not idempotent command
  identity and cannot vary safely by operation.
- **Put `max_attempts` only in the payload:** the attempt budget is store
  transition policy shared by every handler, not handler-specific payload data.
- **Persist source UUID directly in `durable_jobs`:** the accepted schema owns a
  numeric internal relation; the store can translate without leaking that
  implementation detail.
- **Attach `blob_cleanup` to its historical source:** managed bytes have
  Library-owned lifecycle independent of a remote observation.
