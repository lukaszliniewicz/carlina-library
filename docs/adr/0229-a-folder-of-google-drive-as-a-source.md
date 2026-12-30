# ADR-0229: A folder of Google Drive as a source

**Status:** Accepted.\
**Date:** 2026-12-30\
**Depends on:** ADR-0183, ADR-0184, ADR-0185, ADR-0189

## Context

Many people keep their books in Google Drive. The Library can be connected to one Drive already, for uploads, with a
permission that covers all of it. Drive has folders, but it is no file system: it knows files by number, lets two of one
folder share a name, lets a name hold a slash, and holds things that have no bytes, such as documents and shortcuts.

## Decision

1. **A source type `gdrive`.** Its configuration is the account, the number of the folder at the top of that account's
   Drive, and a folder. There is no credential: the connection for uploads is used. Another account that is connected
   later does not know the number, so its sources are refused and nothing counts as missing.
2. **A folder has to be chosen.** The top is where files lie that nobody has sorted. Folders that the Library made for
   uploads are never listed, or it would offer its own files as finds.
3. **Paths are made of names.** Of several files with one name the oldest has the plain name. The others, and files whose
   name cannot stand in a path, have their number in brackets behind it. A new copy beside a book does not give the book
   another path. The number alone would be the better key, but links, scans and reviews all go by paths that people
   can read.
4. **The MD5 that Drive keeps stands for the ETag.** It changes with the bytes and with nothing else. Drive does not
   send it with them, so the file is looked at after its bytes were taken, and the bytes count only if it is still that
   version, in its place.
5. **One walk through folders** for servers that have them. What the WebDAV scan did level by level is a class of its
   own now, which Drive uses as it is.
6. **Where a file was found is remembered for an hour,** so that a reader that asks for one piece after another does not
   look through the folders each time. The look after the bytes says when that has become wrong.

## Consequences

- Renaming or moving a file gives it another path, as on any server. ADR-0183 finds it again by its content.
- If the oldest of two files with one name goes, the next takes its path, and the change of content is a new version to
  review.
- Each piece of a file costs two requests. Google allows far more than a library needs; where it asks to wait, the scan
  waits.
- A version from before this decision refuses the whole list of sources while a Drive folder is among them, as with
  ADR-0189.

## Alternatives considered

- **A connection of its own for each source** would allow several accounts and a permission to read only. It would need a
  second consent for the same Drive, and a place to keep more tokens. It can still come.
- **Shared drives and shortcuts** are left out until somebody needs them. A shortcut may point outside the folder that was
  chosen.
- **Drive's list of changes** would make a second scan quicker, and has to be kept in step with everything else.
