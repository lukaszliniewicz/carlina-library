# ADR-0200: Files in a bucket

**Status:** Accepted; implementation is recorded separately.\
**Date:** 2026-12-24\
**Depends on:** ADR-0004, ADR-0012, ADR-0185, ADR-0188, ADR-0197

## Context

ADR-0197 ends with S3 storage. The Library can already read a bucket as a source, and nothing can write to one. Much of the code
knows a stored file by its `source_type`, so a further type would have to be taught to all of it.

## Decision

1. **A file in the bucket is a private file of the Library at another address.** Its version keeps `source_type = 'local_file'`,
   and the scheme of `source_value` says where the file is: `bucket://` instead of `protected-local://`. The rules for paths are
   the same.
2. **Covers, photographs and previews stay on the server.** They are small, public and served by the web server.
3. **The bucket is private and every file goes through the Library,** with no encryption of the Library's own (ADR-0197). Settings
   are kept only for a bucket that wrote, read, read in part and deleted a trial object, and refused to hand it to a request
   without a signature.
4. **One bucket for a site.** References do not name it, so another address, bucket or folder is refused while files lie in the
   present one. A new secret or key for the same place is not.
5. **Uploads go through the server,** so its upload limit holds. Sending from the browser to the bucket would need the owner to set
   up CORS there; it can come later.
6. **Nothing is overwritten.** A key is asked about before it is written, because some servers ignore `If-None-Match`, and the header
   holds between the question and the writing where it is known. A file up to 16 MB goes in one request, a larger one in parts, and
   the parts are given up after any failure.
7. **The secret key is sealed with the source-secret key,** bound to this use and to the place and key id it is for. Without
   `CARLINA_LIBRARY_SECRETS_KEY` there is no bucket storage.
8. **Requests follow the address rules of sources** (ADR-0012): admitted addresses are pinned and no redirect is followed. A body is
   read from the file piece by piece, and an upload is given up when it stands still, however long it has taken.

## Consequences

- A server without conditional writes has a short moment in which two writers of one name can overwrite each other. The Library
  writes under names it has just found free, on one site, so this needs something else writing to the same folder.
- An answer that is lost after the server received the whole file can leave an object that nothing names. The daily look is to list
  it as not used.
- A process that is killed during a large upload leaves parts that cost space and are no object. A lifecycle rule on the bucket that
  ends unfinished uploads removes them.
- A bucket that keeps versions keeps deleted files.
