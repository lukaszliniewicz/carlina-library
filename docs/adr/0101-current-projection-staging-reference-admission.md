# ADR-0101: Current projection staging reference admission

Status: Accepted for this bounded implementation; verification and deployment are recorded separately.
Date: 2026-10-06
Depends on: ADR-0006, ADR-0068, ADR-0076, ADR-0100
Supersedes narrowly: ADR-0068's stage-only prohibition on opening a transaction. Promotion and provider ownership are unchanged.

## Context

The normal host `library_stage` job calls Library staging without a surrounding
transaction. Staging currently validates item/version references through unlocked
snapshot reads, then stores their identities in an immutable projection payload.
An overlapping inverse or media deletion can remove a referenced version between
validation and insertion. A retained projection census alone cannot coordinate
this writer. Public validation and staging therefore need different read posture.

## Decision

`stage_projection()` retains current referenced item/version rows through its
stage insert and exact readback. It borrows a proven active caller transaction or
owns a short checked transaction when the connection is proven idle. Unknown
state refuses before persistent work or transaction controls. Borrowed work stays
caller-pending; the method never commits, rolls back or restarts the caller's SQL.
The current first-party item, version and projection stores must be InnoDB.

Public `validate_projection()` remains read-only and lock-free. Staging uses the
existing semantic validation with sorted current item/version reads. Only the
locked read branches require native count/result/identity proof. Existing stage
lookup is current and exact, including immutable payload bytes, checksum and
predecessor. A new insert requires checked native results and exact persisted
facts. No provider, filesystem, cache, activity, queue or schema-repair operation
enters this scope; existing callers retain their policy authority.

The unique course/revision row is the existing durable retry witness. Identical
retry reproves current references and immutable input without repeating insertion.
Conflicting payload or predecessor retains its established refusal. Failed or
lost owned COMMIT remains unknown; retry inspects the persisted stage rather than
assuming rollback. Before a commit attempt, rollback requires proved ownership
and active state, with checked completion. Diagnostics remain finite and private.

Promotion, caption synchronization and immutable projection delivery keep their
existing authority, ownership and provider boundaries. This change does not
coordinate every host writer, prove delivery, register YouTube conversion or
perform an installation cutover. It adds no general transaction framework,
parallel product backend, new payload quota or separate receipt store.

## Verification and limits

Focused fixtures cover owned/borrowed scopes, exact native admission, readback,
conflicts, uncertain completion and replay while retaining public validation and
promotion behavior. Native acceptance uses current WordPress with both database
engines, including two actual PHP processes in both stage/inverse race orders.
The first process must retain the relevant version lock; the second must prove a
native wait before release. Independent persisted witnesses must show either a
retained stage plus refused inverse or completed inverse plus refused stage.

This is a selected reference boundary, not universal deadlock freedom, complete
The host publication or deployed readiness. Local source/fixture acceptance,
aggregate acceptance and production deployment remain separate ledger evidence.
