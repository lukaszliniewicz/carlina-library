# ADR-0091: Verified deleted-item activity completion

**Status:** Accepted

**Date:** 2026-10-05

**Supersedes:** The deleted-item raw-forwarding and root-only follow-up behavior
retained by ADR-0074 and the activity adapter extraction. Other event contracts
and deletion transaction/authority decisions remain unchanged.

## Decision

Keep distinct ineligible-item and deleted-item public operations, sharing the
existing private proof of exact component/item activity absence. Preserve the
actual host table, checked current reads, boolean provider envelope, contained
exceptions and restored diagnostic suppression. No activity host is neutral;
a partially loaded or unverifiable host fails closed. The adapter starts no
transaction and performs no direct deletion, DDL, policy inference or retries.

Every independently committed item deletion, including the full-form child path,
invalidates public caches and attempts activity removal for every actual deleted
ID in descendant-first order. A failed provider must not stop later activity
attempts or the existing collage/media follow-ups. Preserve commit → cache →
activity → collage → media order and durable media tombstones/deferred cleanup.

After follow-ups, unproved activity removal returns `item_activity_cleanup_failed`
with status 500, the deletion target `item_id`, `catalogue_deleted: true`, and
`activity_item_ids` containing only the exact failed deleted IDs. Healthy deletion
still returns true. REST and structure callers propagate the existing error type.
The error identifies an already committed catalogue mutation; it does not promise
rollback or authorize blindly repeating the deletion.

## Evidence and limits

Pinned [BuddyPress wrapper source](https://github.com/buddypress/buddypress/blob/196e314278d2eef07b23394f8b704590e4f06382/src/bp-activity/bp-activity-functions.php#L2803-L2890)
and [deletion class](https://github.com/buddypress/buddypress/blob/196e314278d2eef07b23394f8b704590e4f06382/src/bp-activity/classes/class-bp-activity-activity.php#L1301-L1472)
confirm independent component/item/secondary-item filters, no implicit activity-type
restriction, and boolean completion with deletion hooks. Static inspection is
separate from an installed provider run; local native fixtures use a controlled host.

This retires raw-result handling without changing stored asset representation.
It adds no durable activity retry/outbox and prevents no later concurrent publication.
Comment-subtree cleanup, other throwing finalizers, provider placement and legacy
asset conversion remain separate maintenance work. Local proof is not deployment,
complete PHP analysis or public-release readiness.
