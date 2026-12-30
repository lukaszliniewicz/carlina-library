# ADR-0230: Uploads in a Nextcloud

**Status:** Accepted.\
**Date:** 2026-12-30\
**Depends on:** ADR-0188, ADR-0197, ADR-0200, ADR-0201

## Context

Who has a Nextcloud at home or at an association has a place for files with a backup and room, and would like the Library
to keep uploads there. ADR-0200 taught the Library one place outside the server, a bucket. Some 45 passages in the code ask
whether a file lies in it: reading, moving, deleting, covers, the daily look, exports.

## Decision

1. **One place elsewhere, of one of two kinds.** It is a bucket or a folder in a Nextcloud. References stay `bucket://` and
   the list of files keeps the word `bucket` for both, so none of those passages changes. Only what a screen is told says
   `nextcloud`. A site cannot have both at once; Google Drive stands beside either, as before.
2. **A client that writes, with two implementations.** What the storage asked of the S3 client is an interface now. The WebDAV
   client for sources still only reads; another one writes and uses it for reading.
3. **The Library makes a folder of its own,** `Carlina Library`, in the one that is chosen. Everything in its place is listed
   as its own and can be deleted there, so nobody's holiday pictures may lie in it.
4. **Connecting is what it is for a source:** access is allowed on the Nextcloud's own page, and the app password is sealed
   and bound to the server, the account and the folder. When the place is let go or gets another password, the old one is
   withdrawn. One that somebody typed is not the Library's to withdraw.
5. **The trial of ADR-0200 holds here too:** a file is written, listed, read, read in part, asked for without the login and
   deleted before the settings are kept.
6. **Large files go to a Nextcloud in parts of 16 MB,** so that its own limits and those of a server in front of it do not
   matter. Another WebDAV server gets them whole. If the answer to putting the parts together comes too late, the file is
   looked for.
7. **The files are listed folder by folder,** in the order of their names. How far the look has come is the name of the last
   folder, so it can go on later, whatever was made or deleted in between.
8. **No source may read the place, and the place may not be in a source.** The Library would find its uploads a second time.
   This holds for buckets now as well. `/remote.php/webdav/`, the older address of a Nextcloud, counts as the newer one.
9. **A new place may not hold files that the library does not know.** They would be another library's: unused here, and
   deleted by somebody who clears up. Files that versions name are welcome, as after bringing a catalogue over. Each
   file is looked at, since newer ones may lie among them. This, too, holds for buckets now.
10. **A name is used once.** It is taken while the place has it, and also while a version or the list of files does. In a
    Nextcloud people move and delete by hand, and a version whose file is gone must not open a later one, which may be
    private.
11. **The library's folder is made when the place is connected, and never by an upload.** A share that is away for an hour
    would otherwise begin anew and empty, and all files would count as missing.
12. **A copy for whose sake the original may go is read back** from a WebDAV server: when files are moved and when files of
    a source are taken over. A bucket checks the signed hash itself. An upload is only measured, since whoever sends it
    has the file.

## Consequences

- A deleted file goes to the deleted files of the Nextcloud, which keeps it as long as it keeps others.
- Another WebDAV server may delete for good, and the question before deleting says so.
- Not every server keeps to "only if it is not there". So the Library holds the name while it writes a new file, in a bucket
  too, and looks before it deletes: a folder that somebody put under the name of a file stays.
- Files in the folder that somebody renames or moves in the Nextcloud are missing for the Library. Under its new name such a
  file is one that nothing uses, and the only copy. So no unused file is deleted, here or on the server, while a work misses
  one of exactly the same size.
- Two libraries that are given the same empty folder at the same time do not notice each other.
- What an upload could cost if the server is broken into is all that the account can open. The screen recommends an account
  that is only for the Library.
- Unfinished parts that a killed process leaves are cleared by the Nextcloud after a day.
- An older version of the Library does not understand the settings and stores new files on the server. The files in the
  Nextcloud cannot be opened until the newer version is back.

## Alternatives considered

- **A scheme and a storage of its own, `nextcloud://`,** would allow both kinds at once. Each of the 45 passages would have
  had to learn it, and nobody has asked for two places.
- **The external storage of Nextcloud, or a mounted folder,** needs somebody who can set up a server.
