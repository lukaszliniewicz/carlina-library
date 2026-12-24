# Step 1 design: the scanner

Accepted 20 December 2026. The decisions are recorded in
[ADR-0175](../adr/0175-scanned-sources-links-and-reconciliation.md); the plan's step 1 points here. The design builds
on ADR-0012 (WebDAV identity and egress safety), the source and job foundation of ADRs 0025 to 0058, and a study of
how Kavita, Komga, Audiobookshelf, Calibre and Zotero scan folders and extract metadata.

## What it is for

An administrator points the library at books they already have, sees what was found, and gets draft entries to
check and publish. Later scans bring in what was added, notice what changed or moved, and never duplicate or lose
anything. The plan's acceptance test stands: the maintainer's own research library in Nextcloud works end to end (connect,
scan, review, drafts, read, annotate, cite, scan again after changes with nothing duplicated and nothing lost). Added:
a folder of 100,000 files scans within the budget experiment E1 sets, with flat memory; an unchanged rescan writes
nothing but its own session record.

Rules carried from the earlier design: only places an administrator has allowed; never Nextcloud's own data
directory; credentials stay on the server; a source that disappears deletes nothing; a repeated scan duplicates
nothing. Added: a scan never publishes and never rewrites an item it has created; anything uncertain becomes a row
for a person to decide, never an automatic change (ADR-0012's rule for ambiguous identity, applied throughout).

Out of this step: writing to Nextcloud or S3, extracting archives, deleting originals, OPDS and reading apps
(step 2), moving stored files between back ends (step 3). S3 is read-only and comes last in this step.

## Words used here

- **Source**: one connected place. A folder on this server, a folder in one Nextcloud account, or a bucket with an
  optional prefix. Sources may not overlap (ADR-0012): a folder inside another source's folder is refused.
- **Scan**: one pass over a source, in the background.
- **Object**: one file a source holds, identified by its location in the source (as today).
- **Link**: the tie between an item's version and the object its bytes come from, with the evidence that was
  accepted for it. New in this step.
- **Work**: what a catalogue item describes. One work may have several files (the EPUB and the PDF of one book).
- **Proposal**: what a scan suggests: a new work, a change seen in a linked file, a file that went missing, a folder
  that vanished, a likely duplicate, a file that may have been replaced by another.

## What the person does

1. **Sources** (Settings, and the setup wizard's done screen): each source with its state (last scan, works found,
   waiting for review, missing files, a problem if there is one), Scan now, Pause, Remove.
2. **Add a source.** Three kinds:
   - *Folders on this server.* A tree that opens one level at a time, limited to the roots the host allows; tick
     folders; choose "Read them where they are" or "Copy them into the library".
   - *Nextcloud.* The address of the Nextcloud; "Sign in" opens Nextcloud's own login page in a new tab (Login
     Flow v2); the page waits, then shows the account's folders as a tree; tick folders. Files stay in Nextcloud by
     default; copying in is offered. A line recommends a dedicated Nextcloud account, since the app password has
     the account's full access.
   - *S3-compatible storage.* Endpoint, region, bucket, optional prefix, access key and secret; "Test" lists one
     page; read in place or copy. A line recommends a read-only key.

   Each source also has: scan automatically (off, daily, weekly), and "look up missing details online", off by
   default, explaining that only DOIs and ISBNs are sent, and to whom.
3. **Scanning** runs in the background. The source says what it is doing in words and counts (found, new, changed,
   missing), with Cancel. Leaving the page changes nothing.
4. **Review.** One list, filterable by kind of proposal. A row shows the cover, title, authors, year, identifiers,
   its files and where each detail came from. The person can correct a title or authors in the row, merge two rows
   into one work or split one. Actions: Create drafts, Skip for now, Always ignore this file; for missing files and
   vanished folders: Confirm missing, or Keep waiting; for suggested changes: Accept, Ignore. Drafts open in the
   ordinary item editor.
5. **Later scans** add proposals to the same list; nothing is applied without the person.

## How it is built

### What is reused, what is new

| Piece | Status today | In step 1 |
| --- | --- | --- |
| Source tables (21, schema 11) | installed only by WP-CLI (ADR-0026) | used; installed on first use through a confirmed action |
| Source registry, configurations | built, unused; the local configuration accepts only a root alias | used for all three kinds; the local configuration gains a folder under the root |
| Secret store (XChaCha20-Poly1305) | built, no key provider | used as it is; key provider added |
| Source interface `Free_Library_Catalogue_Source` | built, local implementation | extended (readiness, ranged reads); WebDAV and S3 implement it |
| `source_objects`, identity by source and locator | built, unused | used unchanged; the provider file id is stored as an indexed attribute |
| Scan sessions and entries | built, unused | used, with three changes (below) |
| Local mount enumerator, allowlist | built, unused; roots injected at composition (ADR-0031) | used; roots read from `wp-config.php` at composition |
| Ready-spool enumerator, find + SQLite producer | built (E1 helper) | not used: experiment E1 showed that a plain listing serves flat folders of 100,000 files; part of the disposition |
| Source analyser | type and blinded hash only | extended with fingerprints and metadata extraction |
| EPUB extractor | live (item editor) | reused inside analysis |
| Durable job store and executor | built, no loop; four kinds | the one runner (E6): a loop, chained slices, three more kinds |
| Supervised PHP child | built | not used by analysis, which parses inside the job (ADR-0177); Poppler gets its own timeout |
| Reader byte route `reader/assets/{id}` | live; streams local files and Drive with Range | gains a branch for linked objects, modelled on Drive's |
| Item write service | live; `create_item`, no idempotency key | creates the drafts behind a reservation row |
| `catalogue_asset_bindings`, direct-source proof, registry and delivery (ADR-0048) | built, local only, write-once proof, no ranges, no route | **not used**: the link table replaces them for scanned sources; a short ADR records why |
| Private blob store and managed-copy job (ADR-0032, 0057) | built, no route serves those blobs | not used: copies go to the protected local storage |
| Review, application and retention journals | built, unused | not used in the first journey; decided in the disposition |
| Link table, folder table, proposals, reservations | absent | new |
| WebDAV and S3 sources | absent | new |

Scan-store changes: one active session per source (today sessions are only prepared, active or completed, with no such
rule); a folder table with a parent index and staged change tags (below); and entry rows only for objects that are new,
changed or missing in that scan, so an unchanged rescan does not add a row per file (100,000 files scanned daily would
otherwise be about 36 million rows a year). A second sighting of one object in a scan is never a page failure, so the
scan completes. Object identity is the locator, so within the scan store a repeat is the same path listed twice
(overlapping or replayed pages) and counts as a touch; one file visible at two paths, or a move while the scan runs, is
two objects sharing a provider file id or local identity, which the matching stage records as a finding. An object
counts as seen in a scan when it was observed at or after the scan's creation, so a scan cannot start if another scan
of the same source ended at or after that moment, the same second included; the runner then prepares a new scan once
the clock has moved on. An unchanged object that is still waiting for analysis needs no entry: analysis keeps its own
row per object and finds what is waiting from those rows ([ADR-0177](../adr/0177-source-file-analysis.md)).

### One source interface, three back ends

`Free_Library_Catalogue_Source` stays: `descriptor()`, `capabilities()`, `readiness()`, `discover()`, `stat()`,
`open_read()`. Step 1 extends it:

- `capabilities()` reports folder change tags, stable file ids, conditional and ranged reads, and the precision of
  modification times, detected when the source is connected (one PROPFIND asking for `oc:fileid` and
  `nc:mount-type`, one small Range request) and stored with the source (ADR-0012's finite capability result).
- `readiness()` answers the root check: reachable, refused (permission or credentials) or unreachable, with a reason.
- `open_read()` takes an optional byte range and an expected change tag; it answers with exactly that range of
  exactly that version or fails (a 206 with a matching `Content-Range` and `If-Match` honoured; a 200 with the
  whole file, or a 412, is a failure).

Back ends:

- **Server folders.** The existing allowlist and enumerator. Roots come from a constant in `wp-config.php`, read where
  the allowlist is composed, for example `define( 'CARLINA_LIBRARY_SOURCE_ROOTS', array( 'books' => '/path/to/books' ) );`.
  A source is a root alias plus the folder chosen under it in the tree; its configuration stores both (today it
  accepts only the alias), and discovery, `stat()` and reads are confined to that folder. The allowlist already walks
  each component with `lstat`, refuses links anywhere and checks `realpath()` containment. Refused at composition: a
  root inside or containing `ABSPATH` or the library's protected storage, and a root with Nextcloud's data marker
  (`.ncdata`, or the older `.ocdata`) in it or above it. Below the root, traversal and path resolution, the spool
  path included, refuse to enter a directory that holds either marker and record it as a finding.
- **Nextcloud and other WebDAV servers.** A client of our own over the WordPress HTTP API, one request at a time:
  PROPFIND with `Depth: 1`, depth first in the cursor shape the local enumerator already uses (a bounded stack of
  folder frames), asking for `getetag`, `getlastmodified`, `getcontentlength`, `resourcetype`, `oc:fileid`, `oc:size`
  and `nc:mount-type`. Large responses are parsed as a stream (`XMLReader`), with network access and entities off. A
  generic WebDAV server without `oc:` properties falls back to size and time, and every folder is listed.
- **S3-compatible storage.** ListObjectsV2, 1,000 keys a request, resumed with `start-after` the last key seen (so a
  lost continuation token costs one page, not the scan); a truncated listing without a token is a failed scan. Range
  GET. The ETag is a change tag; it counts as content evidence only in its single-part MD5 form. The client library
  (the AWS SDK cut to S3, or `async-aws/s3`, prefixed with Strauss) is chosen when this back end is built.

### Outbound requests (ADR-0012)

Requests go only to the saved origin of a source, built from its origin and canonical root, never from a URL the
browser supplies. TLS verification is mandatory (loopback excepted during development). Data requests follow no
redirects; the Login Flow follows them only within the saved origin, and its `poll.endpoint` must share the origin
it was started on. The resolved address is checked against the egress policy and pinned for the request, so DNS
rebinding cannot turn a public name into a private address. A private-network Nextcloud or S3 endpoint is allowed
only when its origin is named in a constant (`CARLINA_LIBRARY_ALLOWED_HOSTS`). Concurrency through
`Requests::request_multiple` is not used: it bypasses `WP_Http` and its safety checks.

### The scan, as background jobs

Each stage is a durable job kind. A slice of work stays within a time budget (20 seconds) and a memory budget, saves
its cursor and ends by enqueuing the next slice under a deterministic key (source, scan, stage, slice number), since
the job store counts every claim as an attempt and caps attempts. One active scan per source; a second request
joins the one in progress.

1. **Discover.** Check the root first. List depth first, page by page, and compare each entry with what is known for
   that object; unchanged entries are counted, not written. On Nextcloud, a folder whose change tag has not changed
   since the last completed scan is skipped without being listed, except where pruning is unsafe (below).
2. **Analyse** objects that are new, changed or still waiting for analysis (state per object, so an object in a
   folder skipped later is not forgotten). Identify the format by signature, take a fingerprint, extract metadata.
   Parsing runs inside the job with limits on size and time, and a file that ends the process twice is recorded and
   passed over (ADR-0177); Poppler commands get their own timeout. Where the host forbids `proc_open`, analysis falls
   back to EPUB metadata and the file name, and the source says so.
3. **Group** analysed objects into works.
4. **Match**: compare with the catalogue and with missing linked objects (moves), and write proposals.
5. **Enrich** proposals with DOI and ISBN lookups, only when the source allows it: its own job kind, rate-limited per
   service, results cached.
6. **Apply**, after the person's decision: create drafts and links (below).

### Folder change tags: when pruning is safe

Not built: the store for folder tags was never used and is removed (ADR-0196). This section says what pruning would have
to respect.

Pruning saves the most work on Nextcloud and can also hide changes, so it is fenced four ways:

- A folder's change tag is staged in the scan's own rows while it is listed and promoted to the folder table only
  when the scan completes. A cancelled or failed scan leaves the last completed tags in place, so its unvisited
  subtrees are listed next time.
- Folders at or below a mount whose `nc:mount-type` is `shared`, `group` or `external` are always listed: Nextcloud
  propagates changes unreliably there (its admin manual calls detection on external storage unreliable for deep
  hierarchies). A mount fences itself and every ancestor as soon as a scan sees it, and those ancestors are never
  skipped either, since their own tags may not move when something inside the mount changes. A fence is cleared only
  when the mount folder vanishes or the source is reconfigured: a mount that is merely not reported again keeps it,
  since a failed or partial scan cannot be told apart from a removed mount.
- Every seventh scan of a source, or a scan the person starts with "Scan everything", lists every folder.
- A generic WebDAV server, or one that did not report folder change tags at connection, is always listed in full.

### Identity, links and moves

- **Objects** keep the store's identity: source plus locator (path or key), unchanged. The provider's file id
  (`oc:fileid`) and, on a local disk, the device and inode, are stored as indexed attributes, used as evidence and
  never as keys.
- **Links** are new: one row per item version that comes from a source, holding the object, the mode (read in place,
  or copied in), the evidence accepted when the version was created or last confirmed (size, change tag,
  fingerprint, full hash where known), a revision, and a history of every re-pointing. Copied-in versions keep their
  link too, so the library knows where their bytes came from.
- **One rule for a file that appears where another went missing**, the same for every back end and applied only
  after a completed scan:
  1. Same locator: the same object.
  2. Otherwise the same provider file id: the same file, moved.
  3. Otherwise strong content evidence: the same file, moved. Strong means, per back end: device, inode, size,
     modification time and fingerprint on a local disk; the MD5-form ETag and size on S3; a stored full hash
     anywhere.
  4. Otherwise a new object.

  Candidates are unlinked objects of any age (a move can be seen across two scans) against linked objects now
  missing. Only one-to-one matches are applied, by re-pointing the link and recording it; anything ambiguous (two
  candidates for one missing file, or one candidate for two) becomes a row for the person. A match across two
  sources is only offered.
- **Replaced?** A new file id at an existing locator, a changed format, or embedded identifiers that conflict with
  the item's are shown as "This file may have been replaced", never applied, so `inbox/scan.pdf` replaced by another
  paper does not turn its item into a different work.

### Changes, fingerprints and full hashes

1. Same locator, size, modification time and change tag: unchanged. Nothing is read.
2. Something differs: take the fingerprint (the size plus XXH128 over three 64 KiB samples at the start, middle and
   end, read with Range requests on remote back ends). The same fingerprint: a touch, recorded quietly. A different
   one: the file changed, and it is analysed again.
3. A file under a version whose accepted evidence carries a full hash is confirmed by its full hash, at the strength
   it was accepted with, before a touch or a returning file is accepted quietly: a matching sample does not prove
   the bytes between the samples, and changed bytes under a published item wait for review. Local files are hashed
   whole; remote files are read whole, even when a lowered cap would now leave them out, because the requirement
   follows the accepted evidence and not the current cap. Only a version accepted without a full hash (a remote file
   above the cap at the time) is confirmed by its fingerprint. A move is confirmed the same way: it decides where the
   file is, not whether its bytes are approved.

Kavita's guard is kept: a file whose modification time is not older than the start of the previous scan is checked
again on the next one.

Full hashes (XXH128, about 1.8 GB/s with PHP 8.5 on a workstation) are taken whenever the whole file is read: every local file
analysed, every remote file downloaded for analysis, every copy. EPUBs and PDFs on remote back ends are downloaded
whole up to a cap (50 MB, adjustable) in Range chunks spread across slices, so no single request has to fit a
proxy's timeout; this also removes the need for a Range-reading ZIP parser. Files over the cap keep their
fingerprint only and get the file name as their title; the review says so. The first scan of a large remote
library is therefore bound by bandwidth; later scans read only what changed.

### Missing files and vanished folders

- **Unreachable never means deleted.** Nothing is marked missing unless the root answered and the scan completed.
- **A file absent from a folder that is still there** is checked once more with `stat` before it is marked missing;
  only a definite "not found" counts.
- **A folder that vanished** (or a mount that went away, leaving an empty directory) is one row, "This folder is no
  longer there", covering everything below it, and needs the person's confirmation before anything is marked.
- **The brake** applies after move matching: if a completed scan would still mark more than 50 files or 20 per cent
  of the source's linked objects missing, whichever is smaller, it marks none, and asks the person to check the
  source first. A whole source lost always trips it.
- **Missing** means the version is shown as unavailable (the reader says so plainly) and a row appears in the
  review. The item, its notes, highlights and collections stay; a missing mark clears itself when the file comes
  back. For a copied-in version, "missing" is only information: the library still holds the bytes.
- **Nothing is deleted by a scan, ever.** Removing a version or an item is a person's action.

### Grouping files into works

Within one folder, files whose names share a stem once the extension is removed and case is folded become one work
with several versions (`Dune.epub` and `Dune.pdf`), unless their identifiers and titles conflict (`download.pdf` and
`download.epub` that are different books stay apart). Everything else is one work per file. A Calibre library folder
(`metadata.opf` and `cover.jpg` beside the book files) supplies metadata and cover; the format is read, none of
Calibre's code is used. A lone `cover.*` or `folder.*` image beside one work becomes its cover. Merges and splits in
the review are remembered for later scans of the same objects.
A folder is grouped again when a file in it was analysed anew, or when its proposals no longer describe it
([ADR-0178](../adr/0178-grouping-and-matching.md)).

### Metadata, in order

1. Inside the file. EPUB: the existing extractor. PDF: the Info dictionary and XMP through `pdfinfo`. A Calibre
   `metadata.opf` beside the file.
2. Identifiers in the text: the first five pages of a PDF (`pdftotext -f 1 -l 5`), then the file name. DOIs by
   pattern; ISBNs by pattern and checksum.
3. Online, only when the source allows it: a DOI through `doi.org` with `Accept:
   application/vnd.citationstyles.csl+json` (Crossref and DataCite in one request, no key), then an ISBN through the
   existing Open Library and Google Books service. Only the identifier is sent. `docs/EXTERNAL_SERVICES.md` gains
   the DOI resolver.
4. The cover from the EPUB, else the PDF's first page (`pdftoppm`), else an image beside the file.
5. Nothing found: a title from the file name, cleaned of separators and edition noise.

### Applying a proposal

- **No duplicates on retry.** `Free_Library_Item_Write_Service::create_item()` gains an optional creation key,
  stored with the item in the same write under a unique constraint; when the key already exists it returns that item
  instead of creating another. Applying passes the proposal's key, so a retry after a crash at any point, including
  after the draft was written and before the job recorded it, finds the draft. A reservation row unique per proposal
  (with the proposal revision the person saw) records the rest of the job's progress: versions, links, cover. A
  proposal changed by a later scan since the person saw it is not applied; the row is shown again.
- **Who.** The job runs as the person who decided (the current user is set to them), so the draft's owner and its
  history are right even under cron.
- **The draft.** `status` `draft`: title, authors (the writer already resolves existing records or creates them by
  name), `language_code`, identifiers in the type's slots (a Book's `identifier_1` is its ISBN, an Article's
  `identifier_2` its DOI; a DOI makes an Article proposal, an ISBN a Book, otherwise the source's default type),
  description, cover. Then one version per file: read in place, with `source_type` `source_object` and a link; or
  copied, streamed into the protected local storage as an ordinary `local_file`, through the code the upload
  controller uses today, moved into a service a job can call, also with a link.
- **After creation, scans never rewrite the item**, drafts included. A changed file's new metadata appears in the
  review as a suggestion to accept or ignore. This is simpler than per-field locks, and it cannot put a person's
  notes onto the wrong text.

### Reading a file that stays in its source

The reader already streams local files and Google Drive through `reader/assets/{id}` with Range support, under its
access checks and `Cache-Control: private, no-store`. Linked objects get a branch of the same kind: resolve the
version's link, call the source's `open_read()` with the requested range and the accepted change tag (`If-Match` on
WebDAV and S3, a stat comparison on a local disk), and stream the answer. Downloads gain the same branch.

When the bytes no longer match what was accepted, the reader does not serve them silently. For a draft or a private
item, the link follows the file and a suggestion row records it; for a published item, the version shows
"This file has changed and is waiting for review" until a person accepts the change. A source that is unreachable
answers "not available right now", never an empty file. Private items are always streamed; signed S3 addresses for
public items are left for later.

A short ADR records that scanned sources use links, not the ADR-0048 binding and proof (local only, a write-once
proof, one binding per version with no way to follow a move, delivery refusing any change and any range), and that
ADR-0048's stack stays as it is for the disposition to decide.

### Credentials and the key

The secret store needs a key that is not in the database: a constant in `wp-config.php`,
`CARLINA_LIBRARY_SECRETS_KEY`, which the add-source screen offers to generate and shows once, with the line to add.
Without it, Nextcloud and S3 cannot be connected; server folders need no secret. A secret never goes back to the
browser and never into a log. Disconnecting a Nextcloud source revokes its app password
(`DELETE /ocs/v2.php/core/apppassword`) as well as deleting it here.

### Who may do what

Adding and editing sources needs `free_library_manage_sources`; server folders and the secrets key also need
`manage_options`. The roots themselves come only from `wp-config.php`. Files from a source are untrusted: parsing has
limits on size and time; ZIP entries are bounded (count, sizes, ratio); XML is parsed without network access or
entities.

### Performance

- Background: budgets per slice, chained slices, cursors, one active scan per source, batched writes (100 rows),
  entry rows only for what changed, no whole tree in memory, streamed XML, safe folder pruning, three-sample
  fingerprints for change checks, analysis only of what changed, remote downloads in chunks across slices.
- The runner: a WP-Cron tick claims and runs slices for up to 20 seconds; a loopback wake when a person starts a
  scan, so it begins at once; `wp free-library jobs work` for hosts with a real cron and for large first imports.
- Reading in place: every Range request is a WordPress request plus a request to the source, so the reader asks for
  larger chunks (PDF.js's range chunk size raised for linked files) and `If-Match` keeps each to one source request.
- Screens: the review list is paged on the server (50 rows) and windowed; covers are small derivatives loaded
  lazily; counts come from aggregates; the sources and review screens are their own chunks.
- Experiment E1, widened: walking, stat, fingerprinting and extraction over 10,000, 100,000 and 1,000,000 files on
  local disk, a network mount, Nextcloud and MinIO; PHP alone, PHP with `find` (the existing spool helper), rclone,
  and a small compiled helper (Rust or Go: parallel walk, XXH3, OPF and first-page text). A helper is adopted only
  for a large gain, and a PHP path always remains.

## Order of work

1. **The plan's gate.** The transaction helpers in the source registry, the scan, spool and analysis stores and the
   shared journal database swallow any exception from `ROLLBACK`, so a failed rollback looks like a successful one,
   and the tests' fakes always roll back cleanly. The helpers return an explicit outcome (rolled back, or unknown)
   and stop writing on unknown; tests add rollback faults (returns false, throws) after a forced commit failure and
   mid-operation.
2. **The link model, its ADR and the scan-store changes**, before anything writes a link: the link, folder,
   proposal and reservation tables; one active session per source; entries only for changes; a repeated sighting
   never fails a scan.
3. **The runner (E6):** compose store, registry and executor at runtime; the claim-and-execute loop on WP-Cron and
   WP-CLI with lease renewal and expired-lease recovery; chained slices; the loopback wake; three new job kinds
   (`source_analysis`, `source_enrichment`, `source_apply`).
4. **Server folders end to end:** the roots constant, source tables on first use, discovery (with the spool path
   for large flat folders), analysis, grouping, matching, the review screen, drafts read in place and copied, the
   reader branch.
5. **Reconciliation:** changes, moves, missing files, vanished folders, the brake, replaced files, suggestions.
6. **Nextcloud:** the key, Login Flow v2, the WebDAV client with the egress rules, safe pruning, linked reads.
7. **Online lookups** (DOI, ISBN), opt-in.
8. **S3**, read-only.
9. **The setup wizard's storage step** uses the same add-source pieces (O-10 can ship first; its server-folder choice
   appears once step 4 lands).
10. **The disposition** of what step 1 does not use (the ADR-0048 stack, the private blob store, the review,
    application and retention journals): kept, set aside or removed; removal needs the maintainer's word.

E1 was measured in December 2026 and needs no compiled helper; its numbers are in the plan.

## Tests

- **A model-based test**, the main defence: random sequences of add, edit, touch, rename, move, copy, replace,
  delete, unmount, unshare, a cancelled scan and a crash during apply, against a fake source whose capabilities can
  be switched (stable ids or not, folder tags or not, reliable propagation or not), asserting after every completed
  scan: no duplicate item, no lost link, every link's content as accepted or a proposal saying otherwise, nothing
  missing that is still present, and an unchanged rescan writing nothing but its session.
- Rules as unit tests: the change ladder; the same-second guard; grouping, including conflicting identifiers; the
  move rule and its one-to-one limit; the brake after matching; staged folder tags and never-skipped ancestors of
  unreliable mounts; a crash between writing the draft and recording it, and every other retry of apply.
- WebDAV: recorded responses in unit tests; `rclone serve webdav` in CI for a generic server; a real Nextcloud
  container at the train gate, since only a real server shows ETag propagation, shared and external mounts, and
  what an unavailable mount looks like in a listing.
- S3: MinIO in CI, including a dropped continuation token.
- Security: path traversal and link escape, `.ncdata` and `.ocdata` refusal at the root and in a child folder (on
  both the walk and the spool path), a selected folder that cannot be escaped by `stat()` or reads, roots overlapping `ABSPATH` or the
  protected storage, XML entities, ZIP bombs, refused redirects and private addresses, a rebinding name, secrets
  never in responses or logs.
- Performance: flat memory across 100,000 entries; E1's numbers recorded in the plan.
