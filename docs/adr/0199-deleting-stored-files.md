# ADR-0199: Deleting stored files for good

**Status:** Accepted; implementation is recorded separately.\
**Date:** 2026-12-24\
**Depends on:** ADR-0197, ADR-0198

## Context

The Library lists what it has stored and what names each file (ADR-0197). Nothing was ever removed, because many parts of the
code, and other plugins, can name a file without telling whoever would delete it, and because the Library cannot tell which
files in Google Drive it made and which somebody put there.

## Decision

1. **Only a person deletes.** No timer and no daily job starts a deletion. Jobs carry out what a person asked for.
2. **A Google Drive file is deleted only when a record says that the Library made it.** Uploads, processed copies and archives
   are noted from now on, adoption notes the file as somebody's own, and the clean-up queue proves some earlier ones. Every
   other Drive file can only be set aside, that is, taken off the list of unused files. Nothing is deleted past Drive's bin,
   which keeps a file for thirty days.
3. **Attachments are never deleted by the Library.**
4. **A file goes only after a fresh and complete search.** Every text of every table of the site is read for its name,
   escaped or not; then, for each file, the catalogue is read again. Whatever names it keeps it, and a table that cannot be
   read keeps every file of the run. Left out are the Library's own lists of files and jobs, its tables about sources, whose
   files often have the names of their copies, the record of where each file came from, which holds the name it came with,
   the clean-up queue, transients, and the tables of Action Scheduler and Wordfence, which note files without using them.
5. **A use and a deletion meet under a lock.** In one transaction the record is locked, the rows of the catalogue that could
   name the file are read with a shared lock, and the record says that the file is leaving. A save under way is waited for
   and seen. Adoption and deletion of a Drive file take the same named lock, so whoever comes second finds the file in the bin.
6. **A stop at any moment leaves a record that tells the truth.** A file is either there with its record, or gone and recorded
   as gone by the next pass. A pass that finds a file leaving asks again whether it is there and still unused, because a new
   file may have taken its name meanwhile; on the server, size and time of change must be those recorded.
7. **A look and a deletion never run together.**
8. **A file in the file trash** may go once every version that names it has been there long enough. Those versions are purged
   by the item's own command first, with its checks; its refusal is the reason the file stays.

## Consequences

- Deleting takes a search of the whole database, a few minutes on a large site, in short passes.
- A name is searched for by its last word, wherever it stands. When several files have the same name, such as `cover.jpg`, a
  mention in a folder of another name is not taken for this file, and a mention without a folder keeps them all. Keeping a file
  too many is the price of never losing one.
- A link typed or pasted once its table has been read, or a name that a plugin stores compressed or encoded, is not seen. A Drive file can
  be taken back out of the bin; a server file can only be restored from a backup.
- On a multisite installation private server files are not deleted, and only the site's own tables are searched.
- Only tables with the site's prefix are searched. A plugin that keeps its tables under another name is not seen.
- When one of several expired versions of a file cannot be purged, the file stays, and those purged before it stay purged.
- While Google Drive cannot say whether an interrupted file is still there, the run waits, for a day at most. After that the file
  counts as not deleted, and the next look that can read Drive says what is true.
- A deleted file stays in the list for ninety days, with who deleted it.
