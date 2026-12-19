# ADR-0055: Centralize one lease-guarded durable-job handler step before runtime activation

- **Status:** Accepted
- **Date:** 2026-08-31
- **Plan:** P3-07a
- **Depends on:** ADR-0025, ADR-0028, ADR-0029, ADR-0030, ADR-0047, ADR-0048, ADR-0050, ADR-0054

## Implementation status

P3-07a is complete locally. The executor, focused fake-port contract suite,
bootstrap/package declaration, static-analysis coverage, and runtime inventory
are present without normal-runtime construction. P3-07b remains next for the
externally supervised PHP child protocol and hard kill-deadline evidence before
any source-byte handler is registered.

## Context

P3-01d supplies an inert handler registry and a complete transport-free durable
job store. The store owns command identity, bounded claims, transient raw lease
tokens, checkpoints, retry scheduling, cancellation races, terminal state, and
expired-lease recovery. It deliberately does not call a handler.

P3-07 must eventually let WP-Cron and a CLI worker execute the same registered
handlers. Source-byte handlers also need an externally supervised PHP child
with a hard kill deadline before production registration, and managed-blob
cleanup needs a separate request-to-job relation, current reference re-audit,
policy, confirmation, mutation, and postcondition contract.

Those later transports and capabilities should not each invent how a
`claimed_job` becomes a lease-guarded store transition. In particular, the raw
lease token must stay in worker memory, the handler must receive only the
redacted `job_envelope`, handler results need one exact validator, and a
concurrent cancellation must win without an unbounded search for the latest
row.

The accepted `job_handler_result` includes a checkpoint outcome. One handler
call may therefore leave the same job leased at a new row and checkpoint
revision. Whether a worker immediately takes another step belongs to the later
bounded shared worker loop; it is not a reason for this first execution seam to
hide a loop or lease policy.

## Decision

### Add one transport-free execution step

P3-07a adds a require-only `Free_Library_Durable_Job_Executor`. It receives the
existing durable store, explicit handler registry, and server-UTC clock through
its constructor. Its single `execute(claimed_job)` operation performs at most
one handler call and at most one ordinary lease-guarded state transition.

The executor does not claim, recover, enqueue, discover or construct handlers,
schedule Cron, register CLI, open a source, start a process, access a provider
or blob store, or perform a physical mutation. Normal bootstrap may require the
declaration, but it must not construct it.

An exact successful checkpoint returns the updated still-leased envelope. A
later shared worker loop may pass that envelope and its already-held raw token
into another execution step. P3-07a itself never loops or extends a lease.

### Authenticate execution-critical claim material before a handler call

The input must have the exact schema-v1 `claimed_job` field order and contain
the exact schema-v1 `job_envelope` and `job_command` shapes. The executor
requires a leased, nonterminal job; a lowercase RFC 4122 job UUID; positive
row revision and attempt; an attempt not greater than the matching command and
envelope maximum of 1 through 10; a nonnegative checkpoint revision; the exact
registered job-kind/payload-version pair; and a 64-character lowercase
hexadecimal raw token whose SHA-256 equals the envelope's lease-token
fingerprint.

Malformed claim material fails before any injected port is called. The raw
token is retained only long enough to build an exact store `job_ref`. It is
never passed to a handler, returned by the executor, included in a fingerprint,
logged, persisted, or copied into a checkpoint, result, exception, or error.

Before any handler call, the executor inspects the exact claimed row revision
and requires a strict match with the complete supplied envelope. This prevents
a locally forged or stale command/payload from reaching operation code before
the store's final transition guard. A failed, malformed, unavailable, or
nonmatching exact inspection calls no handler.

The executor then obtains exact server UTC from its injected clock and requires
`lease_expires_at` to be strictly later. An unavailable or malformed clock fails
closed, while an expired lease returns a finite conflict without calling the
handler. The database transition guard remains authoritative after the handler,
where time may have advanced; this pre-handler proof prevents operation code
from starting under a lease that was already dead.

If the authenticated envelope already contains a cancellation request, the
executor does not call the handler. It immediately attempts the existing exact
cancellation acknowledgement with the retained lease. If the pre-handler exact
inspection reports a conflict, the executor may apply the same one-revision
cancellation proof defined below; a proven cancellation is acknowledged before
operation code runs.

### Validate one exact handler instruction

The handler receives only the redacted `job_envelope` and may be called at most
once. Its result must use the exact ordered schema-v1 `job_handler_result`
fields and ADR-0029's closed rules:

| Outcome | Required reason | Cursor | Retry delay | Error fingerprint |
| --- | --- | --- | --- | --- |
| `complete` | `accepted` | null | null | null |
| `checkpoint` | `accepted` | both null, or a bounded opaque ID plus its SHA-256 | null | null |
| `retry` | `transient_failure` | null | 1–86,400 seconds | required SHA-256 |
| `fail` | `permanent_failure` | null | null | required SHA-256 |
| `cancelled` | `cancelled` | null | null | null |
| `quarantine` | `quarantined` | null | null | required SHA-256 |

Every outcome requires a bounded counts map: at most 16 lower-snake-case keys,
exact nonnegative integers no greater than 9,007,199,254,740,991, and
`completed_units <= total_units` when a total is present. Missing, extra,
reordered, malformed, credential-bearing, timestamp-bearing, or
outcome-inconsistent material is not partially interpreted.

The mappings are exact:

- `complete` calls `complete` with counts;
- `checkpoint` calls `checkpoint` with the current and next checkpoint
  revisions, cursor pair, and counts;
- `retry` calls `retry` with the current attempt while another attempt remains,
  otherwise terminally calls `fail` with the handler's error fingerprint;
- `fail` calls `fail`;
- `quarantine` calls `quarantine_leased`; and
- `cancelled` calls `acknowledge_cancel`, whose store guard requires a durable
  cancellation request.

A missing exact handler or malformed handler result is a deployment/protocol
fault and attempts leased quarantine with a deterministic domain-separated
nonsecret error fingerprint. A handler exception uses only a fixed domain,
handler pair, and exception class—not its message or trace—to derive a
nonsecret fingerprint. It retries when the fingerprinted attempt budget has
room and otherwise fails terminally. The executor never serializes arbitrary
handler output or exception material.

### Resolve only the exact one-revision cancellation race

Cancellation of a leased job increments the row revision exactly once and is
the only ordinary external mutation allowed to beat either the worker's
pre-handler inspection or its leased transition. When either operation returns
an exact finite `conflict`, the executor may inspect only
`expected_revision + 1`.

It acknowledges cancellation only when that exact read proves the same leased
job, unchanged checkpoint revision, matching persisted lease-token fingerprint,
and a non-null cancellation request. It does not ask for an unversioned latest
row, scan further revisions, guess a token, or treat another conflict as
cancellation. A missing, malformed, unrelated, differently leased, or
otherwise nonmatching row preserves the finite conflict or fails closed.

### Keep the execution result finite and redacted

The executor returns the existing exact `job_store_result` shape:

```text
schema_version
state
job_envelope
reason_code
```

Only the existing finite store states and reasons are accepted. Malformed or
throwing store/registry ports become `unavailable` / `transient_failure` with a
null envelope. No arbitrary port value, handler output, exception detail, raw
token, protected locator, source byte, policy decision, or provider response is
returned.

## Consequences

- Cron and CLI can later share one audited handler-result and cancellation
  transition seam.
- Handlers remain operation logic rather than lease-credential holders.
- Checkpoint progression is explicit without hiding an unbounded execution
  loop or a lease-extension policy.
- Unexpected handler code receives bounded retry semantics without leaking
  exception details; malformed handler protocol is quarantined.
- P3-07a activates no source, blob, provider, process, Cron, CLI, cleanup, or
  production-handler authority.
- P3-07b must add the protected externally supervised PHP child protocol and
  stalled/FIFO kill-deadline evidence before any source-byte handler is
  registered. Later P3-07 checkpoints still own the shared worker loop and
  triggers, exact operation mappings, and destructive cleanup contract.

## Rejected alternatives

- **Let Cron and CLI translate results independently:** cancellation, retry,
  redaction, and malformed-handler behavior would drift between transports.
- **Pass the raw lease token to handlers:** operation code would become a
  durable-store credential boundary and could leak worker authority.
- **Loop until terminal inside the first executor:** that hides execution and
  lease policy, and a faulty checkpointing handler could monopolize a worker.
- **Retry malformed handler output:** an internal protocol violation is not a
  transient provider failure and repeated execution may repeat external side
  effects.
- **Inspect an unversioned latest row after conflict:** the accepted store is
  revisioned by design; only the exact cancellation increment is safe to
  recognize.
- **Register source-byte or cleanup handlers now:** hard process supervision
  and destructive current-authority contracts remain unresolved P3-07 work.
