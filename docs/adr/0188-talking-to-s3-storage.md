# ADR-0188: Talking to S3-compatible storage

**Status:** Accepted.\
**Date:** 2026-12-22\
**Depends on:** ADR-0012, ADR-0175, ADR-0184

## Context

Step 1 also reads libraries held in a bucket. As with WebDAV, an administrator types the server's address, the request
carries a credential and the answer cannot be trusted. Buckets may hold hundreds of thousands of keys, and a key is any
string of bytes. Nothing calls this layer yet; the source type, the scan and the screen follow.

## Decision

1. **No SDK.** Three requests are needed, ListObjectsV2, HeadObject and GetObject with Range and If-Match, none with a
   body, so AWS Signature Version 4 is a small class of its own. Requests go through the HTTP port of ADR-0184, with
   its egress rules, and follow no redirect.
2. **Settings** are an origin, a region, a bucket, path-style (default) or virtual-hosted addressing, an access key id
   and a secret, each checked before use. The secret is held as a `SensitiveParameterValue`, so dumps, exports and
   traces leave it out, and of an error answer only finite codes and a region name are read.
3. **Keys.** The path is encoded once and the same string is signed and sent: S3 does not normalise it. A key that
   cannot be a locator (ADR-0175) is skipped and counted, never repaired. An empty key ending in `/` marks a folder and
   is no file.
4. **Listings** are read whole or not at all, with no document type declaration. The end is only where the server says
   `IsTruncated` false. Below a prefix, `list_page` gives one page and goes on after the last key, so nothing expires
   between pages; a continuation token is used only to pass over pages that hold no key, 20 at most. Keys that are not in byte order, as
   the protocol has them, are refused: going on after the last one would skip others. One level, for choosing a folder,
   follows tokens.
5. **Folders** exist while a key lies below them. `stat` of a folder is a HEAD that finds nothing and a listing that
   finds something; its entry has no size, time or tag.
6. **The ETag** is a change tag only, treated as ADR-0184 treats it.
7. **States** are those of the WebDAV client, with `no_bucket`, `wrong_region` (with the region where named) and
   `clock_wrong`, which a person must be told. An archived object is `unreadable`, not gone. HEAD has no body, so any
   answer to it other than 200 is followed by a listing that says why: a missing bucket, a wrong key or a clock that
   is off. An account that may not list gets 403 and not 404 for a missing key; that is `refused`, never `not_found`.
   A 403 for one object while listing works is `unreadable`, so it does not hold up a scan.
8. **The probe** lists, reads a range and tries If-Match with a tag that is not the object's. An account that may list
   and may read none of the files tried is `refused`.

## Consequences

- A private endpoint has to be listed in `CARLINA_LIBRARY_ALLOWED_HOSTS`; in virtual-hosted style the name with the
  bucket in front is the one to list.
- A bucket may hold both a file `a` and keys below `a/`. A scan has to keep the two apart.
- Stores that do not list in byte order, such as AWS directory buckets, cannot be connected.
- A `.`, `..` or empty segment makes a key unusable; so do a backslash and more than 255 bytes between slashes.

## Alternatives considered

- **The AWS SDK or `async-aws/s3`.** Large, with their own HTTP clients that would bypass the egress rules, or an
  adapter to write and keep, for three requests.
- **Resuming by continuation token.** A token may not outlive a long pause, and a scan would have to start again.
