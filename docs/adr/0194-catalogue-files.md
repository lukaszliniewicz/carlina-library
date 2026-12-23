# ADR-0194: Importing a catalogue file

**Status:** Accepted.\
**Date:** 2026-12-23\
**Depends on:** ADR-0175, ADR-0176, ADR-0180, ADR-0182\
**Amends:** ADR-0178 (what a proposal is made of)

## Context

People who start a library often have a list of their books already: a spreadsheet, or the export of a reference manager or
of a site for readers. Typing it in again keeps them from starting. Such a list is messier than it looks: columns are named
in any language, encodings are guessed, and nobody notices a wrong guess after two thousand works have been added.

The review of scanned folders already lists proposed works, marks those the catalogue has, turns chosen ones into drafts in
the background and takes them back.

## Decision

1. **A catalogue file is a source.** Its type is `catalogue_file`. Each record becomes a proposal without files, in the same
   list, with the same decisions, except those about files: ignoring, putting together, separating, and adding files to an
   item. No table changes. Such a proposal belongs to no scan: both of its scan ids are 0.
2. **Shown before it is read.** The upload answers with what the Library made of the file: its encoding and separator, each
   column with the field it was taken for and a few of its cells, the number of works, and the first works as they would
   arrive. The person corrects the guesses and sees the result before anything is written. Only then is a source made. RIS and
   BibTeX name their fields themselves: such a file has no columns to correct.
3. **Read in the background, resumable.** `source_import` is a durable job kind. A batch is matched outside the transaction
   and written in one. One record with a title gives one proposal, in the order of the file, so the number of proposals says where
   to go on, also after a crash, and is the progress the screen shows. The source row is locked and the number checked
   again before each write, so two runs cannot write a batch twice.
4. **The file is kept as briefly as possible.** It waits in the protected media root, which the web server does not serve,
   under a random name. It is deleted when its last record has been read, when the import is discarded, and after a day when
   nobody went on with it.
5. **Nothing in the catalogue changes.** A record that matches an item is "already in the library", as in a scan. The same file
   can be imported again; the upload says that it was here before.
6. **Personal details are not read.** Ratings, reading status and dates, reviews and private notes are recognised, named on
   the screen as left out, and never stored. Tags are kept.
7. **An import can be discarded** while none of its works has been added: its proposals and the source are deleted. Works that
   were added are taken back first.
8. **Limits.** 10 MB and 20,000 works a file. A record without a title is left out and counted.
9. **Who.** Uploading needs the right to add sources, reviewing the right to manage them. The Sources tab is shown to
   everybody who may manage sources: a catalogue file needs no line in `wp-config.php`.

## Consequences

- Someone who guessed the columns wrong discards the import and uploads the file again. There is no editing of the columns
  afterwards.
- Two records of one book in the same file are two proposals. The second is sent back as known when it is added, if it states
  an ISBN, a DOI, or a title and an author.
- Works arrive without files and without covers.
- A process without a real cron needs visits to the site to go on, as with every other job.
