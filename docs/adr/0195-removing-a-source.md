# ADR-0195: Removing a source

**Status:** Accepted; implementation is recorded separately.\
**Date:** 2026-12-24\
**Depends on:** ADR-0175, ADR-0176, ADR-0181, ADR-0182, ADR-0183\
**Amends:** ADR-0194 (an import with added works can be removed too)

## Context

A source could be paused and never removed. A folder that was added by mistake, a disk that broke or a Nextcloud that
was shut down stayed in the list for good, with its password, its scans and its works to review. Items in the catalogue
may read their files from it, so removing one must not empty a public catalogue by a click.

## Decision

1. **What goes:** the source, its password, its scans, its works in the review, the covers kept for them, and the drafts
   that nobody has edited. An app password that a Nextcloud gave is withdrawn there, unless another source uses it.
   Files at the source are never touched.
2. **What stays:** every published or private item, and every draft that somebody has edited, with its notes and
   the links to it. Only its file is gone, and it is told in the words for any file that is gone.
   Refusing the removal while an item uses the source was the alternative; a server that no longer exists could then
   never be removed.
3. **The numbers are said first**, by kind, and the request carries the number of items that stay as the person saw it. If
   it has changed meanwhile, nothing happens and the person is asked again. When items lose their files, the
   screen asks for the name of the source. Only an administrator can remove a source, as only one can add it.
4. **The request marks, a job removes.** The mark ends scans, sets aside waiting jobs and forgets the password at once. The
   `source_removal` job belongs to no source, since its own is gone when it ends. It deletes in small steps and keeps no
   list: what is done is no longer there, so every step can be repeated. A removal that stopped shows as stopped and
   can go on. Nothing takes the mark back. A source whose own settings are damaged can be removed too; the person is then
   told to withdraw its app password themselves.
5. **Untouched drafts are taken back by the rules of ADR-0182**, one by one, so that there is one definition of a draft that
   nobody has edited. One that cannot be deleted after several tries stays, among the items without a source.
   What was being taken back already, a file added to an item or a draft of an imported list, is taken back first.
6. **A version whose link is gone is a file that is gone.** The version keeps its row, its type and the number of its link,
   and there is no new state to keep in step. These items have a list of their own beside the sources.
7. **Adding the folder again offers its files for the items that stayed.** A file that is attached to such an item takes over the
   version that lost its file, when the format is the same, so readers' notes and positions stay with it. This takes a
   person's decision each time, because the same title may be another edition.
8. **An imported list of books goes the same way.** Its works have no files to lose, so its drafts stay, edited or not.
   They can no longer be taken back from the review.

## Consequences

- The content of the files is not compared when they come back, because what the Library knew of them went with the source.
- The mark is a value of `readiness_state` that nothing else writes. An earlier version of the plugin shows such a source as a
  paused one.
- Copying the files of a source into the Library before it is removed would leave no item without a file. That needs
  storage that sources and uploads share, and is a later decision.
