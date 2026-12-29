# ADR-0182: Drafts from proposals

**Status:** Accepted; implementation is recorded separately.\
**Date:** 2026-12-22\
**Depends on:** ADR-0175, ADR-0180, ADR-0181\
**Amends:** ADR-0175, decision 5

## Context

A person accepts works from the review list. Something has to make the items, without making one twice when a run is
interrupted, and the person has to be able to undo a run that went wrong.

## Decision

1. **Accepting only records the wish.** `accept` and `attach` move a proposal to `accepted` and write its reservation;
   `take_back` marks the reservation of an applied one. They need the right to manage sources and the right to create
   items. A `source_apply` job does the work, as the person who decided, and checks both rights again.
2. **One transaction per work.** The item, its versions, their links, the reservation and the proposal change together,
   and the item write service and the link store join it. A crash therefore leaves either nothing or the whole draft,
   and no creation key on the item is needed.
   A work that fails five times is given up with the reason `failed`, so that it cannot hold up the others. A
   savepoint set at the start and released before the commit shows that nothing ended the transaction on the way. The
   item write makes no folder at a storage provider here, because that would be an outside call inside a transaction.
   The reservation's creation key only fills its unique column.
3. **Checked again when made.** Files that changed or are linked meanwhile send the work back to be grouped again. A
   new work that the catalogue has by now, such as the same book in a second folder, goes back as a known work. A
   title alone does not count, as in grouping.
4. **The cover comes after the commit**, through the narrow update of the PDF cover. A cover that fails once is left
   out; the draft stands without it.
5. **Taking back deletes only what nobody touched**: a draft at the revision the job left it, with no other file and no
   part under it. The cover the job made goes with it, with the sizes derived from it. For files added to an existing
   item only those versions are removed. Source files are never touched. Authors that a draft created stay. A work that
   the catalogue had only through that draft is new again, in the same transaction.
6. **Nobody is told.** Creating drafts sends no activity post, notification, mail or webhook.
7. **A paused source does not stop the job**, as every file is checked for itself. A pause, a resume and a scan queue
   the job again, because the runner sets aside a job queued for an earlier configuration.
8. **Publishing added drafts needs no job.** `publish` saves each draft through the item write service, in the request
   and in time slices, with the person's right to publish and edit that item, and posts nothing to activity. A work
   that cannot be published is counted and stays a draft, and a draft that only got files from here is not published; a published one is not deleted by taking it back.
   Amended on 2026-12-29: publishing "all" also covers works whose drafts are still being made. They are marked, and
   each is published as soon as its draft is complete. Works can also go straight into the catalogue: accepting
   takes `publish`, and is then both decisions in one.

## Consequences

A source's works are made one after another, and a second decision while a job runs adds a job of its own. A work
accepted on a source whose job was lost shows as stalled until a scan.
