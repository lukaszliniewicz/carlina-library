# ADR-0180: Reviewing proposals

**Status:** Accepted.\
**Date:** 2026-12-22\
**Depends on:** ADR-0178, ADR-0179

## Context

A person goes through the proposals of a source, often thousands of them, while scans go on and others may be looking
at the same list. What they decide must not be lost, and nothing may be shown that they are not allowed to see.

## Decision

Deciding, editing and arranging check that the account may manage sources in the store itself, not only in the route.

1. **Revisions guard every decision about chosen rows.** A row is decided only at the revision the person saw. A row that moved on is
   counted and named, never overwritten.
2. **"All" is a filter and a highest id.** Selecting every row of a list sends the filter, the search and `up_to_id`,
   the highest proposal id when the list was read, so that works a scan adds meanwhile are left out. A work that was
   listed is decided as it is when its turn comes, also when a scan has added a file to it since: the person decided
   about whatever matches, and can take it back. It is decided in chunks of 200, each in its own transaction. After ten
   seconds, or when a later chunk fails, the answer says what was done and asks for the same request again.
3. **An ignored file is one that scans no longer propose.** Ignoring records the path of each book file of a work and
   keeps the proposal, deferred and marked `ignored`, so that it can be taken back. No scan writes such a proposal or
   groups its folder because of it. Restoring it, as a skipped one is restored, removes the paths, opens the proposal
   and has its folder grouped again by the next matching run.
4. **A match is matched and judged when it is shown.** For the rows of one page the matcher runs again with the
   person's corrections, and each item goes through the policy service for that person. An item they may not see is
   `{ "hidden": true, "reason": ... }` and nothing more.
5. **A read never changes a kind.** The stored kind is what the last grouping found; the filters and counts rest on it.
6. **Corrections are kept apart** from what the files said, in `edits`, so that a later scan keeps them and a
   correction can be taken back.
7. **Arranged by a person stays arranged.** Putting works together or separating their files makes `manual` proposals
   with the same grouper and payload builder a scan uses. A new version of an item is refused, as the item it belongs
   to is known from a linked file that an arrangement does not hold.
8. **Search** looks in titles, authors, file names and the folder. The database finds each word in the payload under
   the site's collation, and the rows are then read to drop words found elsewhere in it.

## Consequences

- A search reads the payload of every candidate. That is acceptable for tens of thousands of proposals.
- Proposals made by separating a work have new ids, so they stand at the end of the list, not beside their folder.
- Corrections to a title or author do not clear a proposal's "worth a look" mark, which describes the files.
