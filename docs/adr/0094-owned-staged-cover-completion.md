# ADR-0094: Owned staged-cover completion

**Status:** Accepted

**Date:** 2026-10-06

**Supersedes:** ADR-0087's statement that staged saves retain their old copy path.
Its attachment-copy and conservative reference/file proof remain unchanged.

## Decision

Keep the full-form save's existing ordered, partial effects. A private wrapper owns
the staged transaction lifecycle and releases its held copy receipt on every exit.
Start requires just-proved idle state, checked native control results and active
state. Commit and rollback use `NO CHAIN NO RELEASE` and exact completion proof.
Never end borrowed or unknown caller work. Preserve existing finite errors; add
unverified transaction outcome when owned closure cannot be proved. A throwing
cleanup hook must not hide a required-write failure or skip receipt release.

Copy staged bytes into an unpredictable destination through the existing held
local-copy API. After verified rollback, compensate only before any commit attempt,
with complete current reference/queue absence and unchanged held file identity.
Missing target admission is limited to this save's rolled-back new creation.
Unknown start, attempted commit, missing/malformed references or changed files
retain the copy. Retry sources, prior covers and provider originals are retained.

An unsafe existing private cover is detached through checked exact five-field
persistence before starting the staged transaction. That detachment remains
durable when the later save fails. Successful staged source cleanup keeps its
existing disposition; later throwing finalizers remain a separate repair.

This introduces no general cleanup authority, schema, runtime mode or full-form
atomicity. Existing shared-path retirement and the explicit legacy migrator keep
their separate gates.

## Evidence and limits

Focused control/reference/file fault fixtures and source-mounted native database
proof are recorded once in the ledger and private receipts. They distinguish
rollback from ambiguous commit and preserve retry bytes. Aggregate acceptance,
installed provider behavior, packaging and deployment remain separate.
