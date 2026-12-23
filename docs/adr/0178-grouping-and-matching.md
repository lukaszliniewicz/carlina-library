# ADR-0178: Grouping scanned files into works and matching them with the catalogue

**Status:** Accepted.\
**Date:** 2026-12-22\
**Depends on:** ADR-0175, ADR-0176, ADR-0177

## Context

After analysis, each file of a source has a format, a fingerprint and metadata. A person wants to review books and
articles rather than files, to see which of them the library already has, and never to review the same thing twice.

## Decision

1. **The folder is the unit.** Files are grouped within one folder. A folder is grouped again when one of its files was
   analysed anew, or when its proposals no longer describe it: a file of an open or deferred proposal is gone or
   ignored, a book is in no proposal and belongs to no item, or a copy has lost the original it names. These are looked for when
   a matching run starts, so that no part of the site has to remember to flag a folder. A folder with files still to be
   analysed waits, so that a file being read again is not taken for one that left. Grouping is a pure function of the
   folder's files, the person's own arrangements and the files that already belong to an item, so it gives the same
   works in any order and can be repeated at any time.
2. **One name, one work.** Files with the same name apart from the extension, case and punctuation are one work with one
   file per format. Different ISBNs alone never separate them, since an EPUB and a PDF of one book have their own. They
   are separated only when both state identifiers, share none, and their titles share no word.
3. **Where details come from.** Each field comes from the first of Calibre's `metadata.opf`, the EPUB, the PDF and the
   file name that has it. The OPF is first because it holds the corrections a person made in Calibre. The year is the
   exception: one printed in a PDF goes before that of an OPF, which often only says when the file was made. An OPF date
   that is the day a PDF of the work was made is left out, since Calibre writes that where it knows no other. ISBNs are
   collected from all of them. The origin of each field is kept, so the review can say when a title is only a file name.
   Where the title is one, a trailing "(Year)", with or without "-Publisher" before it, gives the year, and a name of the
   form "Author - Title" or "Title - Author" gives the author. A side is the author when the files state that person, or
   when it alone reads as one or more full names. When both or neither do, the name stays whole.
   Translators, editors and other creators are contributors and never authors; a work without authors is matched by
   their family names. Tags are the subjects of a stand-alone OPF only, as those inside an EPUB are mostly a shop's
   categories. Where the file that names the contributors names no author, a later one that calls one of them the author
   is not believed.
4. **Proposals are rows a person decides on.** A proposal is `new_work`, `known_work` (the catalogue has a match),
   `new_version` (a file beside one that already belongs to an item) or `duplicate_file` (every file has the content of
   another). A later run updates an open proposal in place and leaves a person's edits alone, opens a deferred one again
   when its files changed, supersedes one whose files went elsewhere, and never touches one that was accepted or
   applied.
5. **Duplicates** are files of equal size and full hash. The original is the one that belongs to an item, else the one
   found first, so two copies are never each called a copy of the other. An ignored file is nobody's original.
6. **Matching** compares ISBNs in both forms, DOIs, and titles together with an author's family name. A title alone,
   where either side names no author, is listed but leaves the work new and marked for a check. A match suggests; it
   decides nothing. It is stored as an item id with a reason, for items of every owner and status, and what a person may
   see of it is decided when it is shown.
7. **The job.** `source_matching` is a durable job kind that analysis starts when nothing is left to analyse. It takes
   folders in the order in which they were discovered, so that proposals keep the order of the folders.

## Consequences

- An unchanged collection produces no writes, however often it is scanned.
- Matches are those of the last grouping. A book that joins the catalogue later is noticed when its folder is grouped
  again, so whatever creates items from a proposal has to look once more before it does. An item that is deleted is
  noticed by the next scan.
- A moved or renamed file is a new object to the scanner, so edits to a proposal do not follow it.
- Two copies of a book under different names or in different folders stay two proposals unless their bytes are equal.
- Counts and filters in the review rest on the kind and state columns. Finding rows by a detail inside the payload reads
  the payloads, which is acceptable for tens of thousands of proposals and would need a column of its own beyond that.
