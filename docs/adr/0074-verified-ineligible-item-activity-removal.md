# ADR-0074: Verified ineligible item activity removal

**Status:** Accepted

**Date:** 2026-10-02

**Decision scope:** the complete item form's ineligible-activity removal only;
supersedes the raw-forwarding contract for this one adapter method.

## Context

The public action can contain an item title. The writer previously ignored the
activity provider's result. BuddyPress's deletion boolean conflates no matching
rows with failure, and a true result alone cannot prove that a hook did not
recreate activity. Cached/default-filtered activity queries do not prove absence
across all types, principals, hidden and spam rows.

## Decision

Keep eligibility in the Library writer, and provider deletion inside its reviewed
activity adapter. Require exact `component = FREE_LIBRARY_PREFIX` and a positive
integer item ID, with no additional criteria. No loaded activity markers is a
neutral success; a generic BuddyPress core alone is not an activity marker.
A partial activity host is unavailable, not permission to bypass the proof.

Resolve the actual host activity table through `buddypress()->activity->table_name`;
never infer it from the current blog prefix. Perform a prepared, uncached
`SELECT id ... LIMIT 1 FOR UPDATE` through `wpdb::query()` before deletion and
again afterwards. Require exact integer zero/one results and empty database error
state. A failed query with an empty error is still failure. The current locking
read avoids proving absence from a caller's stale consistent snapshot.

A clean initial absence needs no deletion. Otherwise call the existing provider
once with the exact original criteria. Accept only a boolean provider result and
a clean database error state, then require current absence. False followed by
proven absence can succeed; true with retained or recreated rows fails. Errors,
malformed results and exceptions produce a finite false completion result. Restore
the prior database error-suppression flag without exposing provider diagnostics.

The writer requires exact true, otherwise returns the generic
`item_activity_cleanup_failed` error with status 500 and the saved item ID. It
invalidates public caches on failure because earlier metadata may already exist.
Clients must reload and review the record before retrying.

## Consequences and limits

Adapter loading remains passive. This expressly invoked read proof is a narrow
exception to its old database-free forwarding contract. Publication, moderation,
actor links and deleted-item-tree cleanup keep their separate existing semantics.
There is no new transaction ownership, direct SQL deletion, DDL, option, hook,
policy grant, generic executor or durable retry workflow in the adapter.

Absence is proved at the current operation boundary. A surrounding caller can
still roll back provider database deletion, and later concurrent publication can
recreate activity. This is not whole-form atomicity or a cross-provider guarantee.
`LIMIT 1` bounds returned rows, not scanned work; BuddyPress's individual indexes
and existing provider deletion do not establish a fixed query-cost bound. Measure
that separately under maintenance performance work.

This family changes completion reporting, not stored asset representation. No
asset conversion is required for its raw-result workflow retirement. Broader
legacy conversion remains open. Controlled provider fixtures, real `wpdb` engines,
a complete installed BuddyPress runtime and deployed provider evidence remain
distinct; local verification does not authorize deployment or live deletion.
