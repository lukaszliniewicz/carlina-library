# ADR-0197: Stored files, and the order in which storage changes

**Status:** Accepted; implementation is recorded separately.\
**Date:** 2026-12-24\
**Depends on:** ADR-0004, ADR-0007, ADR-0195

## Context

The Library puts files on the server or in Google Drive and keeps no list of them. Nobody can see what is stored, how large it is
or what is no longer used, and nothing is ever really deleted, because many parts of the code can start to use a file without
telling the part that would delete it. Reading and saving know both storages in about 33 files of code. Further storages, copying
a scanned source into the Library and deleting for good all need the same thing first: one record for each file.

## Decision

1. **Five parts, each of which can be released by itself:** see the files; one interface to every storage; copy the files of a source
   or an item into the Library; delete for good; S3 as storage, and moving files between storages. Copying comes before deleting,
   because it is the answer to a source that is to be removed.
2. **One record for each stored file, and one for each use of it.** `stored_files` says where a file is, its size, who may see it and
   when it was last seen. `stored_file_uses` says what names it: a version, a cover, a photograph, the history of a course.
3. **Until deleting exists, the records are found by looking.** A background look walks the storages, then reads every field of the
   catalogue that can name a file, then says what is used, not used, missing or in the trash. Names are recognised by their form
   wherever they stand, also in fields that a later version adds, so that a use that nobody thought of counts as a use.
4. **A storage that cannot be read loses nothing.** Its files stay in the list as they were last seen, and the screen says so. A file is
   called missing only after the storage itself has answered that it is not there. What uses a file stands in the catalogue, so that is
   renewed all the same.
5. **What was replaced is not a use.** The original of a file that the Library converted, and a file whose removal was asked for, are
   listed as not used, with the reason beside them. A file in the trash has a list of its own.
6. **Folders that the Library clears itself** (previews, covers of sources and reading apps, lists that are being imported) are counted
   and never called unused.
7. **Only administrators see the list.** It names the files of private items.
8. **When files can be deleted, only a person deletes them,** from the trash or the list of unused files, never a timer. The trash
   keeps a file for at least 30 days. A file that somebody else put into Google Drive, and that the Library took on, is never deleted,
   only forgotten. Whoever starts to use a file and whoever deletes it must hold its record first; both orders are tested before
   anything can go.
9. **S3 storage has no encryption of the Library's own.** Its bucket is private and every file goes through the Library; an encrypted
   file could only be read whole, which makes large PDFs slow.
10. **Nextcloud and WebDAV stay sources.** They are not a storage for uploads until somebody needs it: writing brings locks, quotas and
    servers that differ.

## Consequences

- The list is as old as the last look, which runs every day and on request. A file added since then may be absent, so it is no ground
  for deleting anything; that needs the uses to be written together with what they describe (part 4).
- On a multisite installation the private folder may hold the files of several sites. It is not searched for unused files there.
- Merging equal files, choosing a storage for each item and clearing up by itself are left out.
