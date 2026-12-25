# ADR-0201: Moving stored files

**Status:** Accepted; implementation is recorded separately.\
**Date:** 2026-12-24\
**Depends on:** ADR-0197, ADR-0198, ADR-0199, ADR-0200

## Context

ADR-0197 lets the Library keep files on its server, in Google Drive and in a bucket, and nothing carries a file from one to
another. A file's place is written into its version (`source_type`, `source_value`), and from these comes the fingerprint that
tables of contents, chosen chapter starts and caches name the file by.

## Decision

1. **A person chooses files or a whole place, and a destination.** It can be stopped: what is done stays done, what waits is let
   go. Nothing is deleted; the old file is left unused and stands in "Not used" until a person deletes it (ADR-0199). A file the
   Library may not delete, such as one adopted from Drive, may be moved, and its original is not touched.
2. **Only the files of versions move.** A file that a cover, photograph, subtitle, kept original, course or anything else uses, a
   file of the Media Library and a file that nothing uses stay. Versions in the file trash that name the file are switched with
   the others.
3. **The destination's rules decide where it may be read and whether it is encrypted:** encryption by the
   site's rule on the server and in Drive, plain in the bucket. A private item keeps no plain file in Drive. A file goes to the
   open folder of the server, or is shared by its link in Drive, only when a visitor may read it in every item that names it. An
   item may be seen by everybody and its file be for members, and visibility alone does not tell.
4. **The copy counts only when it is the same.** It has the length of what was read; a plain copy on the server is hashed again,
   the bucket is sent the hash with the content, and Drive's checksum is compared when it gives one. The old file must be the same
   before and after.
5. **All versions change at once,** in one transaction with their rows locked, and only while they are the same set, each as it was,
   and their items as open as they were. Otherwise the copy is taken back and the file is tried again. The records of stored files
   are written in the same transaction.
6. **Chosen chapter starts keep working.** A version remembers the fingerprints it had (`former_fingerprints`), for as long as its
   present one is the one they led to; a replaced file starts afresh. The places of the navigation service that take a fingerprint
   from outside understand the old ones, and an outline read out of the file is kept under the new one. The same holds for a rename,
   a copy from a source and the storage migration.
7. **One file at a time,** in passes of 20 seconds by WP-Cron, under the lock of the look and the deletion, and not while a look is
   under way. A file from a slow storage goes on where the last pass stopped. When a storage does not answer or the records change,
   the file is tried three times, a minute apart, before it is let go. A file that waits to be moved may not be deleted.

## Consequences

- An encrypted file is decrypted in memory whole, as the readers do it, so one too large for that stays where it is.
- After a move a collage of covers is made once more, the book is fetched again by readers, an export gives the file a new media
  identity, and a finished private import that is replayed answers that it does not match. These are accepted.
- The historical storage migration and reconciliation commands keep no mark while they run. The migration and a move take the same
  lock of an item and compare the rows they lock; the reconciliation's apply is retired.
- A process that dies between storing a copy and switching leaves a file that nothing names, which the look lists as not used.
