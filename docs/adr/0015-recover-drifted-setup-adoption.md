# ADR-0015: Recover demonstrably drifted setup-adoption operations

**Status:** Accepted\
**Date:** 2026-08-23\
**Target:** Phase 2 P2-05\
**Clarifies:** ADR-0013 and ADR-0014

## Context

The staged adoption engine proves setup and visibility preconditions before it
issues or consumes a confirmation. A mismatch correctly fails closed, but the
first implementation returns the conflict before changing the journal. The old
operation therefore remains active, while the journal rejects a new preview as
`operation_busy`. The administrator is told to create a fresh preview but has no
safe command that makes that possible.

The interface must not hide this contradiction by retrying, discarding local
state, or asking an administrator to edit a private option. A generic cancel or
delete operation would be unsafe as well: it could erase a healthy operation or
discard a still-available rollback without proving why recovery is necessary.

## Decision

Add one protected command,
`installation_adoption.archive_drifted` version 1, exposed as
`POST /setup/adoption/archive-drifted`. It accepts only the exact active
operation ID, journal revision, operation revision, and plan fingerprint. It
accepts no option values, targets, preimages, status, reason, token, or arbitrary
payload.

The service first acquires the same zero-wait, per-operation database advisory
lock used by initial and resumed visibility execution. It then rereads the
journal and current setup/visibility state while holding that lock through the
archive compare-and-swap. A live executor therefore cannot be archived between
its durable pending checkpoint and finalization. Lock contention returns a
finite operation-busy conflict before journal or visibility reads. It permits
the transition only when it can positively classify one of these finite drift
conditions:

- the protected setup revision or allowlisted setup facts no longer match the
  recorded precondition (`state_drifted`);
- a pre-apply/resumable visibility value is neither its recorded preimage nor
  its target (`option_precondition_conflict`); or
- a post-apply rollback value no longer equals its recorded target
  (`rollback_drifted`).

Database/read uncertainty, malformed state, a healthy active operation, an
absent operation, Multisite, and revision/fingerprint mismatch fail closed. The
command does not change setup state or either visibility option.

After positive proof, the journal performs one byte-exact compare-and-swap. It
removes the unchanged active operation and appends a redacted terminal summary
with status `drifted`, the classified finite reason, and a newly allocated
operation/journal revision. It retains at most the newest 20 summaries. A
concurrent journal change returns a revision conflict; ambiguous persistence is
accepted only when the raw stored bytes exactly equal the intended serialized
terminal state. Semantic equality after deserialization is insufficient.

This is an explicit recovery action, not automatic cleanup. The Setup Assistant
may offer a clearly labelled check-and-archive action for the exact active
operation returned by protected status, including a preserve-current operation
with no visibility step. A local drift response may make that action prominent,
but is not required: the command itself is the authoritative proof and a healthy
operation must refuse without a write. Recovery does not require a plaintext
confirmation or a locally created preview because it cannot discard healthy
state or change setup settings. After a successful archive, the assistant clears
all in-memory operation bindings and requires a new exposure review and adoption
preview. It never archives on load or automatically replays the administrator's
previous choices.

## Compatibility and safety invariants

- Existing healthy previews and safe rollback opportunities cannot be archived.
- Initial execution, resume, and archive share one operation mutex from their
  post-lock authoritative reread through finalization.
- GET/status remains read-only and performs no normalization or recovery write.
- The private journal continues to expose only redacted active/terminal DTOs.
- No role, capability, page, activation, identity, provider, host, LMS,
  BuddyPress, catalogue, or public payload changes.
- Existing Settings API writes remain authoritative external changes; recovery
  records the conflict instead of overwriting those values.
- Confirmation tokens remain one-use and in-memory only; recovery accepts none.
- The recovery control may use only the exact operation/revisions returned by
  protected status and must clearly say that healthy operations are retained.

## Consequences

P2-05 gains a finite escape from a proven drift conflict, allowing a fresh plan
without weakening optimistic concurrency or rollback safety. Terminal summaries
become used by the first executable recovery transition, while the option-backed
journal and its schema version remain unchanged.

## Rejected alternatives

- **Automatically archive on any conflict:** a stale request or transient read
  failure must not discard a healthy operation.
- **Generic cancel/delete:** it lacks positive drift proof and could remove a
  still-valid rollback.
- **Let the client name the reason:** drift classification belongs to current
  server state, not browser claims.
- **Silently retry the preview:** it would hide the active-operation conflict and
  could apply stale administrator intent.
