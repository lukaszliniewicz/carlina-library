# ADR-0185: Nextcloud and WebDAV folders as sources

**Status:** Accepted.\
**Date:** 2026-12-22\
**Depends on:** ADR-0175, ADR-0177, ADR-0181, ADR-0183, ADR-0184

## Context

Everything a scan does was written for a folder on this server: it lists with `lstat`, opens files by path and keeps a
fingerprint of what `stat` says. A folder on a Nextcloud answers slowly, can be away for a while, and hands out bytes
only over HTTP. The review, the drafts and the links need not know the difference.

## Decision

1. **One source type, `webdav`,** for Nextcloud and for other servers. Its configuration is the WebDAV root, the login
   name, which of the two it is, and the folder. The password is the source's credential, encrypted with
   `CARLINA_LIBRARY_SECRETS_KEY`, and never leaves the server again.
2. **Jobs work against `Free_Library_Source_Files`:** does the folder answer, is a file there, read a file, list the
   source. One implementation wraps the server-folder classes, the other the WebDAV client.
3. **Locators** are paths below the WebDAV root and include the folder, as for a server folder. The same rules for names
   hold, and what breaks them is recorded as a finding.
4. **The fingerprint** of a file is a hash of its ETag, or of size and time where a listing gives none.
5. **Listing.** A folder is asked for with everything below it (`Depth: infinity`), which Nextcloud answers in one go.
   Where the server refuses that, or the answer would exceed 8 MB or 20 seconds, the folder is asked for alone and those
   in it are tried in turn. A folder that came back empty is asked for by itself unless the server says that it holds 0 bytes, since some
   servers answer for one level without saying so, and storage that is away can look empty. A folder that cannot be read is a finding; a server
   that is busy or away ends the slice, and the scan goes on later.
6. **Reading for analysis.** A file of up to 100 MB is fetched into a temporary copy, in ranges that all carry its
   ETag, and read like a local one. The first range brings the ETag, which must be the one the scan saw. Of a larger
   file only the three samples are fetched: it has a fingerprint and the details its name gives.
7. **An absent file** is one for which the server answers 404 while the source's folder answers. One that the server
   cannot open at the moment is present. When the server answers for the folder but not for its files, the rest is
   left for the next scan.
8. **Reading in place.** A range asked for by the reader or a download becomes ranges of the source with `If-Match`.
   The ETag is remembered for a few minutes, so that a range costs one request. Nothing is sent before the first bytes
   have arrived, so a changed or unreachable file still gets its proper answer.
9. **Connecting.** An administrator types the address and grants access on the Nextcloud's own page (Login Flow v2), or
   types a login name and an app password for another server. Until the source is added, the connection is kept
   encrypted for twenty minutes, for that person only. The source takes it just before it is written, so a connection
   serves once, and giving it up later withdraws nothing a source uses. A server without byte ranges or `If-Match` is
   refused. An account that holds no file yet cannot be tested and is accepted.
10. **A refused password** is reported on the source, and so is one that cannot be read any more because its key
    changed. Connecting again replaces it. It must be the same server and account. Files whose fingerprint is the same
    as before are not read again.

## Consequences

- The first scan of a large source is bound by its bandwidth, and so is a scan after a folder was renamed: the files at
  the new place are fetched again. File ids can save that later.
- The Library reads with the rights of the account that was connected. A person who may read an item here reads its file
  through that account.

## Alternatives considered

- **Skipping folders whose change tag is the same** would save most of a rescan too. But a tag does not move when
  something changes a file behind Nextcloud's back, as on external storage, so changes would go unseen, and every later
  step would have to know what was skipped. With one request for the whole tree there is little left to save.
- **Mounting the Nextcloud on the server** works today as a server folder, for those who can set it up.
- **A stream wrapper** would have left the reader's code alone, but it hides where a request ends, so it reads too much
  or asks too often.
