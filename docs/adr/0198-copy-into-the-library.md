# ADR-0198: Copying the files of a source into the Library

**Status:** Accepted; implementation is recorded separately.\
**Date:** 2026-12-24\
**Depends on:** ADR-0182, ADR-0183, ADR-0195, ADR-0197

## Context

An item that was added from a source reads its file there. When the source is removed, or its disk or server goes, the item stays
without a file. ADR-0195 left the remedy for later: copying the files into the Library's own storage first. The version must stay
the same one, because readers' notes, places and tables of contents hang on it.

## Decision

1. **The version stays and its file changes place.** The file is copied, checked, and then the version names the copy, in one
   transaction with its link. A published table of contents goes on being served. Nothing at the source is touched.
2. **The link stays too, as a copy.** Its mode `copied` was foreseen in ADR-0175 and never used. It keeps the scan from offering the
   file as a new work, also after the file moved. A copied file that changes or goes at the source is no concern of the item any
   more, so it is not marked, held or listed. Removing the source leaves such items alone.
3. **For a whole source, only the files of items that somebody looks after are copied:** published and private items, and drafts that
   somebody has edited. A draft that nobody has edited can still be taken back, and an import may hold thousands of them. They are
   counted and named as left out. A single file can be copied from the item's edit page, whatever its state, by whoever may edit
   the item; such a draft counts as edited from then on.
4. **Copies go where uploads go,** on the server or in Google Drive, by the setting for uploads, encrypted by the same rule. They are
   private files in either place: a linked file was always handed out by the Library, never by an open address.
5. **A job copies, in slices.** What was received stays in a working folder, so that a large file from a slow server goes on where it
   stopped. The size and the room on the disk are said first, and the job stops before the disk is full.
6. **A copy counts only when it is whole:** as long as the source said, from a file that did not change meanwhile, and equal to what the
   Library knew of its content. A file that waits for review because it changed is not copied before somebody has decided.
7. **What could not be copied is listed with the reason,** and the rest goes on. Starting again tries those files again.
8. **Removing a source does not copy by itself.** The dialog offers it as a step before. The numbers of the removal are read anew
   after it, so a person sees what would still lose its file.

## Consequences

- A run goes on when whoever started it loses the right to manage sources, as a scan does. Any administrator can stop it.
- In Google Drive, private means that the Library shares the file with nobody. Whoever may see the upload folder in Drive can see
  the copies in it, as with every private upload.
- Files are stored twice as long as the source has them. That is the purpose, and the Files tab shows how much it takes.
- A source that is removed and added again knows nothing of the copies. Its files are then compared with the catalogue by their
  details, as those of any new source.
- Adding many drafts, publishing them and then removing the source takes two rounds of copying, one after each batch. Copying every
  new item at once was left out until somebody needs it.
