# ADR-0093: Owned comment mutations

**Status:** Accepted

**Date:** 2026-10-05

**Supersedes:** The unchecked comment transaction/write behavior and the deferred
reply/deletion coordination in ADR-0092. Its activity cleanup contract remains.

**Superseded in part (2026-12-18):** Deleting a comment that has replies no longer
deletes them. The comment becomes an authorless, textless "removed" placeholder
(the interface shows a short neutral label) and its replies stay visible and
attributed. A comment without replies is still deleted outright. Only the
removed comment's own public activity is cleaned up. This replaces the
subtree-deletion rule in the Decision below (LIB-R-795).

## Decision

Create, content update and subtree deletion admit only a proved idle connection
and transactional item/comment storage. They own their transaction, check control
results and state, and use explicit `NO CHAIN NO RELEASE` completion. Borrowed or
unknown caller state is refused without ending it; unverified owned completion
returns a finite failure and authorizes no provider follow-up.

Lock the current item before comment rows, matching the existing item-deletion
writer. Reprove current item policy and root owner/editor authority after locking.
Creation/replies require canonical parent identities and an approved same-item
ancestor chain. Updates prove the exact persisted tuple, including zero-row
no-ops. Deletion proves the current root, reads its direct replies under the same
lock, and then either performs one exact row delete with subsequent absence or
writes one exact placeholder tuple (empty content, no author, zero rating,
`removed` status); every invalid read or write rolls back.

Existing item deletion retains comments. Its shared item lock prevents new
comments from committing against a deleted item; comment removal and reply
creation use the same coordination. Existing orphan census/conversion is
M-03 work, with no automatic purge, schema cascade or new migration implied.

Publication, notification, response hydration and ADR-0092 cleanup stay after
verified commit with their separate existing contracts. No outbox, retry or
universal policy/reference serialization is introduced.

## Evidence and limits

Focused fixtures and four observed native item-row race orders pass on both
pinned database engines. The native fixture also proves borrowed-owner refusal,
real rollback, no-op update, corrupt subtree rollback and retained-comment
semantics. Controlled activity evidence is distinct from installed BuddyPress,
release artifacts and deployment. Positive publication/notification completion
and orphan conversion remain open maintenance dispositions.
