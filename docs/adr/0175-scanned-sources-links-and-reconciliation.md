# ADR-0175: Scanned sources: links, identity and reconciliation

**Status:** Accepted; implementation is recorded separately.\
**Date:** 2026-12-20\
**Supersedes in part:** ADR-0048 (for scanned sources, its binding, proof and direct delivery)\
**Depends on:** ADR-0012, ADR-0025, ADR-0026, ADR-0031, ADR-0055\
**Amended by:** ADR-0182 (decision 5: one transaction per work takes the place of the creation key)\
**Amended by:** ADR-0196 (decision 4: the folder store is removed, so folders are not pruned)

## Context

Step 1 of the plan brings existing libraries in from folders on the server, Nextcloud over WebDAV and S3-compatible
storage. Files are either read where they are or copied into the Library's protected storage, and every later scan
must notice additions, changes, moves and losses without duplicating or losing anything. The design is in
[`docs/design/step-1-scanner.md`](../design/step-1-scanner.md).

The source foundation built earlier was checked against that journey:

- `catalogue_asset_bindings` and the ADR-0048 direct-source proof admit only local mounts, demand that the live
  `stat` equals a write-once proof, refuse byte ranges, and allow one binding per version with no path for a move.
  A file that is touched or renamed, or any WebDAV or S3 object, could not be served through them.
- `source_objects` identifies an object by its source and exact locator. Making a provider file id a second identity
  kind would fail a scan whenever one file is seen at two paths (nested shares, or a move during a scan), and would
  duplicate everything when ids change while paths stay.
- `Free_Library_Item_Write_Service::create_item()` has no idempotency key, so a retried job could create a second
  draft.
- Nextcloud propagates folder change tags unreliably under shared, group and external mounts, so skipping unchanged
  folders can hide changes there.

## Decision

1. **Links.** A new link table ties each item version that comes from a source to its object: the mode (read in
   place or copied in), the evidence accepted for it (size, change tag, fingerprint, full hash where known), a
   revision and the history of every re-pointing. Copied-in versions keep their link. The reader and the download
   route gain a branch for linked objects, modelled on the Google Drive branch: they stream the requested range from
   the source with the accepted change tag (`If-Match` on WebDAV and S3, a stat comparison on a local disk). The
   ADR-0048 binding, proof, registry and delivery are not used for scanned sources and stay as they are until the
   step's disposition.
2. **Identity.** Objects keep source-and-locator identity. Provider file ids and local device and inode numbers are
   stored as indexed evidence, never as keys. A file that appears where a linked one went missing is the same object
   at the same locator; otherwise moved, if it has the same provider file id; otherwise moved, if the content evidence
   is strong for that back end; otherwise new. Only one-to-one matches are applied; anything ambiguous, any match
   across sources and any file that may have been replaced by another become rows for a person.
3. **Missing files.** Nothing is marked missing unless the root answered and the scan completed. A file absent from a
   folder that is still there is confirmed with one more `stat`. A vanished folder is one row needing confirmation.
   After move matching, a scan that would mark more than 50 files or 20 per cent of a source's linked objects
   missing, whichever is smaller, marks none and asks. A missing mark clears itself when the file returns. Scans
   never delete.
4. **Folder change tags.** Tags are staged in the scan and promoted only when it completes. Folders at or below
   shared, group or external Nextcloud mounts, and every folder that contains one at any depth, are always listed;
   every seventh scan lists everything, and servers without reliable tags are always listed in full.
5. **Applying a proposal.** The item write service gains an optional creation key, stored with the item in the same
   write under a unique constraint, and returns the existing item when the key is already present; applying passes
   the proposal's key, so a retry after a crash at any point finds the draft instead of creating another. A
   reservation row per proposal records the rest of the job's progress. The job runs as the person who decided. A
   proposal changed since that person saw it is not applied.
6. **After creation, scans never rewrite an item**, drafts included; changed metadata is a suggestion. Changed bytes
   under a published item are held, and the version says it is waiting for review, until a person accepts them; for
   drafts and private items the link follows the file and a suggestion records it.
7. **Configuration.** Folder roots come only from `CARLINA_LIBRARY_SOURCE_ROOTS` in `wp-config.php`; a root inside or
   containing `ABSPATH` or the protected storage, or with Nextcloud's data marker in it or above it, is refused, and
   traversal and path resolution never enter a directory below the root that holds the marker. A server-folder
   source is a root alias plus a folder under it, and its reads are confined to that folder. Credentials for
   Nextcloud and S3 need `CARLINA_LIBRARY_SECRETS_KEY` in `wp-config.php`; there is no fallback derived from the
   salts. Private-network endpoints need `CARLINA_LIBRARY_ALLOWED_HOSTS`. Online DOI and ISBN lookups are off by
   default and offered per source. The source tables are created on first use through a confirmed action, not on
   activation (ADR-0026 stands).
8. **Outbound requests** follow ADR-0012: the saved origin only, mandatory TLS, no redirects on data requests,
   resolved addresses checked and pinned. `Requests::request_multiple` is not used, since it bypasses `WP_Http`.
9. **Scope.** S3-compatible storage is part of step 1, read-only and last.

## Consequences

- New tables: links, folders, proposals and reservations. The scan store gains one active session per source,
  entry rows only for changes, and a repeated sighting that never fails a scan (one file at two paths is a finding
  of the matching stage).
- The durable job store becomes the runner (experiment E6) with chained slices, since each claim counts as an
  attempt.
- The ADR-0048 stack, the private blob store and the review, application and retention journals have no caller in
  step 1; the disposition decides what happens to them.
- The main test is model-based: random sequences of additions, edits, touches, renames, moves, copies,
  replacements, deletions, unmounts, cancelled scans and crashes during apply against a fake source, asserting no
  duplicate item, no lost link, no false missing mark and an unchanged rescan that writes nothing but its session. A
  real Nextcloud runs at the release gate.
- Administrators on hosts without access to `wp-config.php` can use server folders only if the host configures them,
  and cannot connect Nextcloud or S3 until a secrets key is set.
