# ADR-0134: Explicit direct collection membership

Status: Accepted for this bounded implementation; verification and deployment are recorded separately.
Date: 2026-10-16

## Context

Collection detail is a policy-filtered presentation. Ordinary browsing can also
include descendants. Replacing raw membership from that result can remove hidden
direct members and add child-collection items to their parent. Item-owned D2
commands require item-edit authority and cannot replace collection-owner authority.

## Decision

`PATCH /collections/{id}/items` accepts one or both `add_item_ids` and
`remove_item_ids`. Values are lists of native positive integers, with at most 200
supplied entries combined before deduplication. IDs are sorted and deduplicated;
overlap and unknown fields are rejected. Explicit empty lists are authorized
no-ops. Only JSON body fields supply intent; URL identity cannot be overridden by
query or body. WordPress's transport-only `_locale=user` is permitted.

The service requires an explicit current WordPress principal and rechecks the
existing collection-management policy under its collection lock. New attachments
also require the existing item-attachment policy. Removing an explicitly named
relation does not require the item to remain visible or present. Existing named
additions are no-ops. Every omitted relationship, including hidden and child
membership, remains untouched.

After idle/autocommit/InnoDB admission, the owner locks requested item rows in
ascending order, then the collection, then requested pairs. Pair and date writes
carry a fresh session-token predicate; changed pairs require one affected row.
Requested postimages, preserved raw collection fields and owned session completion
are checked. No-op calls do not write dates. Lost completion remains unverified.
The result identifies normalized intent, actual added/removed counts and change.
Existing public-cache completion runs separately after an acknowledged commit;
a failed follow-up carries the exact receipt and an explicit committed marker.

The editor requests `item_scope=direct`, requires the echoed marker and management
hint, and computes intents only from that filtered direct projection. Metadata and
membership are separate operations. Their partial or uncertain outcomes remain
visible; they do not establish whole-form atomicity. Reads, searches and saves
belong to the current editor/principal/credential context. My Books submits the
captured selected IDs directly and reports actual additions.

Collection create/update reject every present `item_ids` replacement with 410.
MCP contract 3 adds `collection_membership`, uses the same pure normalization and
retires that replacement input. Preview validates intent without claiming current
authority or actual changed counts.

Item-owned writers retain their existing authority. A bounded raw census is
followed by sorted collection locks and a fresh locking census before relation
DML; drift or malformed storage refuses the write. Group deletion uses a checked,
session-bound transaction over at most 200 captured group collections, their
direct relations and collection grants. Known children outside the cohort retain
the cohort and cause refusal. The trusted BuddyPress event owns authorization;
this helper is not a new public group-deletion operation.

## Limits

Collection intents do not advance an item revision or provide an optimistic
membership revision. Explicit item-owned replacement can subsequently change its
admitted set. Legacy metadata, hierarchy and sharing owners need their own repair;
in particular, concurrent parented creation is not proved by this decision.
Unknown/replacement group-cleanup sessions are retained as unverified rather than
closed speculatively. Third-party SQL and provider effects are outside the writer
protocol. Component fixtures, packaged acceptance and deployment remain distinct.
