# ADR-0092: Shared comment activity completion

**Status:** Accepted

**Date:** 2026-10-05

**Supersedes:** Comment cleanup result/exception handling retained by the event
adapter extraction, and the private proof placement in ADR-0091. Other event,
authority and transaction decisions remain unchanged.

## Decision

Share current activity absence proof in one passive helper behind distinct item
and comment operations. Their fixed identity columns remain `item_id` and
`secondary_item_id`; callers cannot select another scope. Preserve exact component
and positive native identity validation, actual host table discovery, checked
current existence reads, boolean provider results, contained exceptions and
restored diagnostic suppression. A genuinely absent host is neutral; a partial
or unverifiable host fails closed. The helper starts no transaction and performs
no direct deletion, DDL, policy inference or retries.

After committed comment-subtree deletion, attempt every actual deleted comment
in descendant-first order, including when a prior activity attempt fails. Healthy
deletion retains the existing response. Unproved cleanup returns
`comment_activity_cleanup_failed`, status 500, target `comment_id`,
`comments_deleted: true`, and only the failed IDs in `activity_comment_ids`.
This reports a committed mutation, without promising rollback or authorizing a
blind repeat of the deletion.

## Limits

A current absence proof prevents neither later concurrent publication nor a
provider's unrelated side effects. Native fixtures use a controlled host; they
are not installed BuddyPress acceptance or deployment. There is no durable retry
or new asset representation. Comment transaction ownership, exact subtree write
completion and reply-versus-deletion coordination remain the next coupled repair.
Existing comment publication/notification, item finalizers and legacy conversion
retain their separate maintenance dispositions.
