# ADR-0233: Uploading a folder

**Status:** Accepted.\
**Date:** 2026-12-30\
**Depends on:** ADR-0202, ADR-0227, ADR-0230

## Context

Books on somebody's own computer came in one at a time, each with its form. A folder on the server or in a Nextcloud was
read as a whole: its files were put together into works, their details were read from them, and a person said yes or no.
Whoever runs a library without access to its server, or without a Nextcloud, had none of that.

## Decision

1. **An uploaded folder is a source.** Its files are laid in a folder of their own in the private storage, with the
   subfolders they had, and the source reads them there like any folder of the server. Scanning, grouping, the review,
   adding everything at once, folders made into collections and whose books they are stay the ones there are.
2. **The root has a name that nobody can configure.** It is not among the folders to choose from, and an address with it
   in it is refused. So nobody can add one uploaded folder a second time or see that of somebody else.
3. **The browser sends only what is of use:** EPUB, PDF, DjVu, MOBI and AZW3, and beside them the metadata files of
   calibre and pictures, which can be covers. Formats that the Library cannot keep are left out, because the folder does
   not last. The server refuses the rest as well. How many files are left out is said before anything is sent.
4. **Every file goes in pieces** of at most 8 MB, or what the server takes if that is less, three files at a time. A
   piece says where it belongs, and the server says how much it has. After a break the same folder is chosen once more,
   and only what is missing is sent. Each window names itself, and pieces of two windows are never put together.
5. **It is scanned once,** when the last file is there or somebody says that what has come is enough. Until then it is
   neither scanned nor given a timetable, and afterwards nothing more is taken. More books are another upload.
6. **Then its files move to where uploads go.** Once works have been added, and once a day, the copying of ADR-0230 is
   started for such a source without anybody asking: to the server, a bucket, a Nextcloud or Google Drive. The original
   is deleted when nothing reads it any more and, for a copy on the server, once the disk has confirmed that it is written. A draft that nobody has edited stays where it is until somebody edits or
   publishes it, since until then it can be taken back.
7. **Removing the source deletes what is left.** While works still read their files there it is refused, for there may be
   no other copy. The folder goes at the very end of the removal, and before that the Library looks once more: if
   somebody has begun to work on a draft meanwhile, the source stays. If the settings of the source are damaged, its folder
   is known by the files that works read.
8. **Only administrators upload a folder,** as with every other source.

## Consequences

- The server needs room for the whole folder, also where files are kept elsewhere. It is asked for before the first file.
- A folder that no source reads is deleted after a day. The sites of a network share the private storage, so each has a
  root of its own there and clears up only that.
- Phones and tablets often cannot choose a folder. There the form says so.
- A folder holds at most 50,000 files.
