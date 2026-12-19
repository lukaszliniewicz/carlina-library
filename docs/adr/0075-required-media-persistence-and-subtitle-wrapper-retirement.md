# ADR-0075: Required media persistence and subtitle wrapper retirement

**Status:** Accepted

**Date:** 2026-10-02

**Decision scope:** database completion in the complete item form's media-save
family and its private-claim preflight. This does not replace file-command,
provider, deletion or bibliography authority.

## Context

Existing/staged version updates and URL/YouTube writes discarded their results.
A missing or failed positive-ID lookup could silently omit a requested attachment.
Reference deduplication also conflated failed reads with absence. A subtitle save
could report success after failing to retire other ready logical subtitles.
The unused `save_subtitles()` wrapper discarded the save result before scheduling.

## Decision

Keep the existing media service and item storage lock. Required row reads use
prepared identifiers, current `FOR UPDATE` reads and the native `wpdb` query
result together with its row envelope. Distinguish clean absence from a failed,
throwing or malformed read. A requested positive-ID version that is absent returns
`media_version_not_found`/404; required persistence failures return finite generic
500 errors without SQL or provider details. Retain the existing reference-family
error and the established claim, private-storage, trash and pending-delete errors.

Required updates accept zero affected rows only with exact current readback.
Inserts require a fresh positive identity and exact persisted fields. Nullable
metadata remains nullable. Foreign attachments create or update references without
moving the canonical source or acquiring its provider ownership. Preserve current
URL/YouTube deduplication keys, input aliases, readiness and provider facts.

After saving a ready canonical subtitle, require the retirement write and current
absence of another ready subtitle for the exact item/language/timeline. This is a
completion proof, not a new transaction around subtitle conversion or provider I/O.
The service owns no new transaction, commit or savepoint. A caller retains its
transaction and can roll back its database changes.

The writer requires exact true. On failure it invalidates public caches because
earlier metadata may already have persisted, then propagates the finite error.
An error is not a whole-form rollback receipt. Reload and inspect before retrying.

Remove `save_subtitles()` rather than maintain a second error-discarding workflow.
The active caller census contains only its definition; the archived plan's stub
is historical evidence. Current subtitle callers retain their specific APIs.
This wrapper retirement changes no stored representation and needs no asset
converter. It is not a claim that all legacy media assets are canonical.

## Consequences and limits

No schema, source bytes, provider request, policy bypass, worker registration,
generic executor or deployment is added. Existing provider folder placement,
canonicalization, reference detachment, YouTube item-field projection, cover and
deletion transaction ownership retain separate semantics and maintenance debt.
The public canonical-subtitle helper's other callers are not covered by this
save-family completion proof. Current readback proves state at that boundary;
autocommit reads do not create a whole-form lock or prevent later concurrent
writers. Returned row bounds are not a query-cost or concurrency guarantee.

Pure fixtures and disposable WordPress/database rehearsals establish local
behavior. Provider-byte conversion, an installed ecosystem and deployed asset
conversion require their own evidence and authority. Public release remains
subject to the existing publication blockers.
