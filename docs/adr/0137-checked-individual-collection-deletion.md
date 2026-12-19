# ADR-0137: Checked individual collection deletion

- Status: Accepted for this bounded implementation; verification and deployment are recorded separately.
- Date: 2026-10-16

## Context

Individual collection deletion retained inline transaction helpers after the
record, membership and sharing repairs. Those helpers could borrow another
transaction, accept unproved closure and lose track of deletion when cache
completion failed. The management client ignored its acknowledgement.

## Decision

One finite deletion owner preserves existing collection-management authority and
the refusal to delete a collection with children. It admits idle, autocommit
InnoDB storage with the exact collection, parent, relationship and grant keys,
captures the database object, connection and fresh private session marker, and
locks the target before checking children. Existing parent-aware record writers
retain that same target lock through completion.

Deletion removes only the target's direct membership pairs, collection grants and
collection row, in that order. Items, item grants, other collections and children
are retained. Each prepared DELETE contains connection and session predicates.
Zero dependent rows are legitimate; the target must affect exactly one row.
Exact absence, final current-principal policy against the original locked row,
and checked owned commit are required before returning the native target ID.
Rollback is reported only when proved. Replaced, borrowed or unknown sessions
never grant authority to close foreign work; unverified completion has no ID.
Ordinary paths perform no DDL, backfill, provider work or automatic retry.

REST uses the matched URL identity and reads the existing authorized view before
deletion. A checked commit returns that view with the native ID and the existing
success message. Checked public-cache completion follows commit. Its failure
returns `collection_delete_committed_cache_failed`/500 with `delete_committed:
true` and the exact native ID, without the old view. A changed principal receives
no identity or previous-principal view.

The management client reserves pending deletion before confirmation, rechecks the
current principal/credentials/endpoint and visible target before submission, and
lets submitted mutations settle. Only exact success or the finite committed
cache-failure receipt acknowledges deletion. A late reply cannot refresh or
notify a replacement context. Uncertainty requires an explicit successful list
read started after that uncertainty before another deletion. Failed refresh never
turns a known commit into a retryable deletion.

## Limits

Group-root enrollment versus group deletion remains a separate maintenance
boundary. This adds no arbitrary SQL-writer coordination, cross-client revision,
creation idempotency, recursive deletion or complete management pagination.
Native component, source aggregate, packaged/browser and deployment evidence
remain distinct. This supersedes the individual-deletion deferral in ADR-0134
and ADR-0136 only; their other limits remain.
