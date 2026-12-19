# ADR-0076: Verified YouTube projection and deletion ownership

**Status:** Accepted

**Date:** 2026-10-02

**Decision scope:** the complete item form's YouTube compatibility projection,
legacy attachment clearing and the media service's owned deletion transaction.
This extends ADR-0075; its save-family and subtitle decisions remain accepted.

## Context

The primary item write cleared `youtube_id` before required media persistence.
Later projection and legacy detachment reads discarded database failures. The
compatibility-field update also discarded its result. A media deletion could
start and commit over a caller's existing transaction.

The legacy field and input aliases still have active consumers. Removing them
requires verified asset conversion and consumer migration, not just a safer
projection write. The explicit reconciliation converter has unchecked YouTube
writes, and its census accepts exact source matches without proving eligibility
or the final projection. That converter is separate M-03 work.

## Decision

Omit `youtube_id` from the primary INSERT/UPDATE entirely. New rows use the
schema's nullable default; existing fields are untouched until the later checked
projection. Do not copy an earlier possibly stale snapshot back into that field.
The internal cover-only path retains its existing downstream value and skips
compatibility projection I/O.

Read the current ready YouTube `main`/`dub` candidate through prepared identifiers,
`FOR UPDATE`, native affected counts and plain row envelopes. Keep existing value
predicates and primary-descending/ID-ascending order. Clean canonical absence
projects NULL; a failed or malformed read never becomes absence. Require a native
0/1 UPDATE and exact current item-ID/field readback. An unchanged zero succeeds
only when the persisted value matches.

Explicit invalid/empty legacy inputs keep their existing clear trigger and exact
same-item/type/value/main predicate, without new readiness or provider-ownership
filters. Validate every selected row before deletion, retain the existing per-ID
media authority and require checked current absence afterward. Do not retry in
an unbounded loop. Required deletion results must be exact true; existing finite
policy errors propagate. Other failures return `media_compatibility_save_failed`
(500) without database diagnostics. Invalidate public caches on failure because
earlier metadata or detachments can remain.

A nonempty, nondeferred media deletion may start its owned transaction only when
the existing savepoint probe proves autocommit. Active or unknown state returns
`library_media_delete_transaction_failed` before START, COMMIT, ROLLBACK, staging
or provider work. Empty normalized IDs retain their original neutral results;
explicit deferred staging retains caller ownership and its existing API.

## Consequences and limits

This is no whole-form transaction or atomic detachment batch. Current readback
proves state at that boundary, not coordination with every concurrent writer.
A write followed by failed readback can persist, and earlier complete-form metadata
can remain. Reload and inspect before retrying. The deletion guard does not prove
all staging/finalization/cancellation writes, commit recovery or provider cleanup.

Existing finalization never deletes the YouTube video object, but it can delete a
linked managed caption track. Those provider semantics and authority remain.
The provider-free native fixture has no caption bindings and exercises no source
bytes or provider I/O. No new provider request, worker, schema, generic executor,
asset conversion, deployment or public support declaration is added.

The compatibility field and aliases remain until M-03 proves conversion,
projection parity, reference/delivery continuity and no remaining consumers.
Passing the local projection tests does not establish that existing installation
assets have been normalized or that the repository is public-release-ready.
