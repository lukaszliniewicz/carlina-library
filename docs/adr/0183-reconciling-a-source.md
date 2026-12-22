# ADR-0183: Reconciling a source after a scan

**Status:** Accepted; implementation is recorded separately.\
**Date:** 2026-12-22\
**Depends on:** ADR-0175, ADR-0177, ADR-0178, ADR-0181, ADR-0182\
**Amends:** decisions 2 and 3 of ADR-0175

## Context

A scan records what a folder holds. It does not say what is no longer there, so the works of deleted files stay in the
review and an item whose file was moved loses it. The link store can re-point a link, mark it missing, hold it and
accept a change, but nothing calls it. Since ADR-0181 the reader looks at the file itself and says when it is gone or
changed, so what reconciliation records is for the people who look after the Library: it decides what they see and what
a moved file belongs to, never what a reader is served.

## Decision

1. A job of its own, `source_reconciliation`, runs between analysis and matching. Analysis has to come first, because a
   move is recognised by content; matching has to come after, so that a moved file is not proposed as a new work. It
   works from the state of the tables and not from a list of its own, so that every part can be repeated. A slice that
   has settled nothing goes on past its time, since the next one would start with the same files. A confirmation gets a
   matching run of its own, because the one after the scan is already done.
2. **Absent** is a file that a completed scan did not see and that is then looked for and not found. Not found means
   that the source's folder answers and that the nearest folder that still exists can be listed and does not list the
   next name. A file that is still there but was not seen (it cannot be read any more, say) counts as seen. Anything
   else is unreachable, and ends the check without a mark.
3. **Moved** is an absent file whose whole content (size and full hash) is found in another file of the same source.
   Its link is re-pointed to that file. Several such files are the same bytes, so the choice between them costs nothing:
   one with the same name comes first, then the oldest. A file that already belongs to an item is not used. Where there
   is no full hash, nothing is recognised as moved. A held file is followed by the content it had last, and stays held.
4. **The brake.** Moves left out, up to five files are marked without a question, and up to a fifth of the source where
   that is more, but never more than 50. Beyond that, or when nothing is left of a source, only moves are followed and
   nothing else is marked. The Library then says how many files it did not find, and a person who may manage sources
   either puts them back and scans again or confirms that they are gone. Confirming looks for every file once more.
5. A vanished folder has no rule of its own. In a Calibre library every book has a folder, so a question per folder
   would be a question per book, and the brake covers a folder with many.
6. An absent file is marked missing, and so are its links. Matching then drops its proposal. Nothing else changes: the
   item, its version, notes and collections stay. A file that comes back is seen by the next scan and clears the mark,
   and its link is compared with the accepted content.
7. **Changed.** Other content at the place of a linked file is accepted for a draft and for a private item, and held for
   a published one until somebody accepts it. Whether an item is published is read in the transaction that accepts the
   content, so that publishing at that moment is not missed. It is held for every item when the file may be another book (the format
   differs from the version's, or the item and the file both carry an ISBN, or both a DOI, and none agrees) and when it
   cannot be opened, as while it is still being copied. A held file is decided again after each scan: with its accepted
   content back, or once nothing speaks against it for a draft, it is held no longer. A file that was only touched is
   accepted as it is, so that readers' requests need not compare it again. A copied-in version is never held,
   since the Library has its own bytes.
8. Links that are gone or held are listed with their items. A held one can be accepted by a person who may manage
   sources and edit the item. A missing version is removed in the item editor, by a person.
9. Marks made by a scan carry the person who started the scan, and confirmed ones the person who confirmed.

## Consequences

- ADR-0175 applied one-to-one matches only and left the rest to a person. With equal content there is nothing left to
  decide. That rule stays for weaker evidence, such as a provider's file id.
- ADR-0175 set the brake at a fifth of the source or 50 files, whichever is smaller. The five are new: in a source of
  ten files, deleting three books is ordinary.
- A move loses the edits and the decision of a proposal that nobody has added yet: the file is proposed again.
- Two items with the same bytes that lose their files together share out the files that are left by age.
- What a changed file says about itself does not change the item. Suggesting it is left for later.
