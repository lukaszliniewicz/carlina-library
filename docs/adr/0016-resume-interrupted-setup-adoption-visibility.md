# ADR-0016: Resume interrupted setup-adoption visibility execution

**Status:** Accepted\
**Date:** 2026-08-23\
**Target:** Phase 2 P2-05\
**Clarifies:** ADR-0014 and ADR-0015

## Context

ADR-0014 consumes a one-time confirmation in the journal before it invokes the
visibility executor. This correctly prevents token replay, but the durable
`applying` and `rollback_pending` checkpoints originally had no continuation
command. A process exit after that consume CAS could therefore leave a healthy,
already-authorized operation permanently active: it could not be confirmed
again, executed, archived as drifted, or replaced with a fresh preview.

Archiving such an operation would be the wrong repair. Its external state may
still be exactly the recorded preimage, target, or finite progress between
them. The journal needs to continue the action whose confirmation it already
consumed, not pretend that healthy resumable state is drift.

## Decision

Add one protected command, `installation_adoption.resume_visibility` version 1,
exposed as `POST /setup/adoption/resume-visibility`. It accepts only the exact
active operation ID, journal revision, operation revision, and plan
fingerprint. It accepts no action, confirmation token, option name, option
value, target, preimage, or arbitrary payload. The current durable status
derives the only eligible action:

- `applying` resumes `apply_visibility`; and
- `rollback_pending` resumes `rollback_visibility`.

Every other lifecycle fails closed. The protected setup facts must still match
the operation. Apply continuation accepts only a current value equal to each
option's recorded preimage or target. Rollback continuation accepts the same
finite per-option states only after the persisted `rollback_pending` checkpoint
proves that an exactly confirmed rollback already began. Before that consume
checkpoint, ordinary rollback confirmation and execution continue to require
the complete recorded target.

Initial execution and resume acquire one zero-wait, per-operation database
advisory lock before their authoritative journal read. That lock remains held
through precondition proof, confirmation consumption or pending-claim CAS,
option execution, verified readback, and journal finalization. Drift archive
uses the same lock. Live requests therefore cannot run duplicate executors or
archive an operation while an executor is between its durable pending
checkpoint and finalization. Lock contention returns `operation_busy` before
journal or visibility reads. A request-local held-lock guard also refuses
reentrant execution. The connection-scoped lock is released in `finally` and
by the database if a process dies.

After acquiring the lock and rereading current state, resume advances the
unchanged pending operation through the journal's byte-exact compare-and-swap,
allocating fresh journal and operation revisions as a durable attempt
checkpoint. That revision change is not treated as an execution mutex. An
ambiguous claim cannot authorize the executor, even when readback appears to
contain the intended state, because ownership of an ambiguous write cannot be
proved. All post-CAS equality is raw serialized byte equality; semantic
deserialization equality is insufficient. A later process exit may leave the
fresh pending revision, which is itself eligible for a new explicit
continuation after the connection lock is gone.

The service then runs the narrow executor and verifies final option states. A
verified result transitions to `awaiting_next_step`. A failed or drifted apply
remains `applying`; a failed or drifted rollback remains `rollback_pending`.
Those pending states retain the finite outcome and any partial preimage/target
progress so a later explicit resume can finish safely or ADR-0015 can archive
only positively proven non-resumable drift.

A completed-but-not-finalized apply is verified as an idempotent no-op when all
values already equal the target. A completed-but-not-finalized rollback is
likewise verified when all values equal their preimages. A finite partial
rollback writes only values still equal to the target and never overwrites a
value outside its recorded target/preimage pair. Any outside value, malformed
state, read uncertainty, setup drift, Multisite request, stale revision, or
ambiguous journal result fails closed. ADR-0015 may archive the operation only
after the server positively proves that non-resumable drift.

The Setup Assistant may offer an explicit continuation control for a loaded
`applying` or `rollback_pending` operation without recreating the original
plaintext confirmation. The persisted pending state is evidence that the
one-time confirmation was already consumed for that exact action; resume
cannot select a new action or target. The interface must still require a fresh
operator click, use exact current revisions, serialize requests, and never
automatically resume on load.

## Compatibility and safety invariants

- Ordinary preview, confirmation, apply, and rollback payloads remain exact and
  unchanged.
- A loaded `previewed` operation still cannot be applied without local review
  and a new one-time confirmation.
- Resume never changes installation identity, roles, capabilities, pages,
  activation, public copy, providers, host, LMS, BuddyPress, or catalogue
  data.
- A journal revision is a durable checkpoint, not live execution ownership;
  only the shared per-operation advisory lock grants that ownership.
- Organisational preserve-current plans have no executable visibility stage and are never
  resume-eligible.
- GET/status remains read-only and never resumes or archives an operation.
- Confirmation plaintext remains ephemeral and is neither reconstructed nor
  persisted by resume.

## Consequences

The first executable adoption stage becomes crash-resumable at both durable
checkpoints without weakening one-time confirmation or drift protection. The
additional command is intentionally stage-specific; later identity,
capability, page, or activation stages must define their own continuation and
compensation semantics.

## Rejected alternatives

- **Archive every pending checkpoint:** healthy authorized work is not drift and
  may still require completion or safe rollback.
- **Reuse or reconstruct the consumed token:** plaintext confirmation is not a
  recovery credential and must not become durable.
- **Let the client select the resumed action:** the journal already records the
  only authorized in-progress action.
- **Automatically resume during GET/bootstrap:** reads must remain free of
  persistent and external side effects.
- **Treat preimage values as rollback-resumable before consumption:** an
  administrator may have changed them independently; the durable
  `rollback_pending` checkpoint is the required distinction.
