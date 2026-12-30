# MCP file and media guidance

### Bounded item file commands

`library_upload` additionally publishes strict, finite existing-item file
commands. They carry no query parameters; the revision-bound payload travels in
`data`, with the routing `item_id` embedded in the REST path and never
forwarded in the body. The attached-item commands require the current
positive `expected_revision` and a stable 16–128 character printable ASCII
`idempotency_key`. An identical attached-item request replays its stored receipt;
reusing the key with different input conflicts. Staged cancellation requires
only its staged ID, not an item revision or an operation key.

| Action                | Route                                | Body                                                                                                                                                        |
| --------------------- | ------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `cancel_staged_file`  | `DELETE /uploads/staged-file/{id}`   | `{ "staged_file_id": 73 }` (positive staged row ID; resolves the path, sends no body)                                                                       |
| `rename_item_file`    | `POST /items/42/files/rename`        | `{ "version_id": 73, "file_name": "renamed.pdf", "expected_revision": 5, "idempotency_key": "…" }`                                                          |
| `replace_item_pdf`    | `POST /items/42/files/replace-pdf`   | `{ "old_version_id": 71, "staged_version_id": 73, "expected_revision": 5, "idempotency_key": "…", "expected_sha256": "…", "file_name": "replacement.pdf" }` |
| `rollback_item_pdf`   | `POST /items/42/files/rollback-pdf`  | `{ "replacement_version_id": 74, "expected_revision": 5, "idempotency_key": "…" }`                                                                          |
| `attach_staged_epub`  | `POST /items/42/files/attach-epub`   | `{ "staged_version_id": 73, "expected_revision": 5, "idempotency_key": "…", "expected_sha256": "…", "file_name": "edition.epub" }`                          |
| `replace_item_epub`   | `POST /items/42/files/replace-epub`  | Same fields as PDF replacement, with a staged EPUB                                                                                                          |
| `rollback_item_epub`  | `POST /items/42/files/rollback-epub` | Same fields as PDF rollback                                                                                                                                 |
| `trash_item_file`     | `POST /items/42/files/trash`         | `{ "version_id": 73, "expected_revision": 5, "idempotency_key": "…", "retention_days": 30 }`                                                                |
| `restore_item_file`   | `POST /items/42/files/restore`       | `{ "version_id": 73, "expected_revision": 6, "idempotency_key": "…" }`                                                                                      |
| `purge_item_file`     | `POST /items/42/files/purge`         | `{ "version_id": 73, "expected_revision": 7, "idempotency_key": "…" }`                                                                                      |
| `withdraw_item_file`  | `POST /items/42/files/withdraw`      | `{ "version_id": 73, "expected_revision": 5, "idempotency_key": "…" }`                                                                                      |
| `reinstate_item_file` | `POST /items/42/files/reinstate`     | `{ "version_id": 73, "expected_revision": 6, "idempotency_key": "…" }`                                                                                      |

Every action in this table except `cancel_staged_file` requires the
`data.live_change_authorized: true` transport acknowledgment at execution (the
legacy `iarf_mcp_live_change_authorized` alias is accepted); the Body column
shows only the command fields, and previews need no acknowledgment.

Read `library_get resource=item_file_trash id=42` to list recoverable files;
optional `params.limit` (1–100, default 50) and `params.offset` page the list.
This read requires item edit permission, returns the current `content_revision`,
and omits provider locators.

Trash preserves file bytes, version identity, TOC and annotations while removing
the file from normal reading/downloads and editable file lists. Restore uses the
same version ID and preserves any newer primary-file choice. A superseded file
must be restored with the matching replacement rollback command.

New PDF/EPUB replacements trash the old version for 30 days by default. Optional
`retention_days` accepts 1–3650; **null on replacement** retains the old version
indefinitely with its old reader links available. Standalone trash accepts only
a positive retention period. Existing retained versions are not automatically
moved to trash. The deadline permits **explicit purge**, not automatic deletion;
restore remains possible until purge commits. Current LMS/derived references and
annotations prevent purge even after expiry. Replacement lineage may therefore
keep a predecessor beyond its deadline. Purge permanently detaches the version
and records durable cleanup intent. Managed file, caption and preview deletion
currently stays deferred until shared-reference coordination is complete;
`pending_cleanup` remains true and the assets are retained. Transient cleanup
failures may retry, while coordination deferral does not start an automatic loop.
These commands do not trash catalogue
items, external originals, or LMS-owned files.

Withdraw keeps a ready, non-primary version (any role except subtitles) exactly
as it is and only stops the Library offering it to readers: item and catalogue
payloads, embeds, reader version choices, media tracks, resource-language
discovery and new course links (host link admission and private course
copies) leave it out. Course history, exact reader links, TOCs, annotations and
delivery keep resolving it, so it needs no reference check and works while a
published course revision still pins the version. A primary version is refused
(`item_file_withdraw_primary`), as is a full-form save that would make a
withdrawn version primary. The editable item keeps the row, with
`reader_withdrawal_v1` in its `source_metadata`. Reinstate removes the marker
and keeps the version ID; it never makes the version primary.

`file_name` is optional for replacement and attach; an explicit value controls the
new download basename, otherwise the staged upload's filename is retained. Existing
meaningful variant labels follow the replaced version, rather than being lost
to a staging label. Names are capped at 255 bytes and must preserve a supported
file extension. PDF verification is bounded to 100 MiB; encrypted files that
would exceed the PHP worker's available buffer memory fail with
`item_file_memory_limit` before allocation. EPUB attach verification is bounded
to 100 MiB through the canonical EPUB structural validator; provider identity
and MIME metadata that is missing or mismatched fails closed before any byte
is read. This initial journal
retains at most 20 distinct attached-file operation keys per item; another key
fails with `item_file_receipt_capacity` instead of evicting replay history.

Cancel reuses the existing staged-file controller: owner, unattached, and
reference checks stay authoritative there; logical cancellation retains managed
assets and previews under the same physical-cleanup deferral. Rename, replacement, rollback, and
EPUB attach normalize through the shared file-service contract: bytes,
checksum, readiness, and owner+revision are verified; EPUB attach binds the
actor-owned unattached ready EPUB staged version as an additional non-primary
format with no replacement lineage, keeps the existing primary and cover
untouched, and stores its verified digest separately from the provider-identity
`source_hash`. A PDF or EPUB replacement is attached with
lineage to its recoverable predecessor; the new version becomes the default
projection. Old reader-version links are unavailable while trashed and resume
after rollback; indefinite retention keeps those links available; verified plaintext digests are stored separately and
never overwrite the provider-identity `source_hash`; renames change only the
canonical version's `original_filename`,
never the opaque Drive locator; optional display labels remain `media_variant`
metadata. Replacement does not copy TOCs or bookmarks to the new page
sequence; its table of contents needs review. An EPUB TOC draft persisted at
processing time stays bound to the attached version ID; its publication is a
separate reviewed `library_toc` action. LMS/provider-claimed versions
stay on their existing `gdrive-adopt`/`provider-claim` routes and never enter
this neutral path.

Cancel, rename, replace, rollback, trash, restore, purge, EPUB attach, withdraw and reinstate are mutations; purge is permanent. Preview every command with
`dry_run: true` or `library_preview` first: preview resolves the exact request
and runs the read-only policy, business-rule, and current-revision checks
without dispatching REST, reading provider bytes, contacting OAuth, or writing
to the database. Execution repeats those checks against current state. Attached
rename/replace/rollback/trash/restore/purge/EPUB-attach/withdraw/reinstate execution additionally requires an explicit
`data.live_change_authorized: true` transport acknowledgment. The legacy
`data.iarf_mcp_live_change_authorized: true` alias remains accepted for
compatibility; if both are supplied they must agree, and both are stripped
before the shared normalizers or REST ever see them. Previews, dry runs, and
staged-only steps never require it. The marker is acknowledgment only, never
authorization: the canonical REST permission boundary always runs independently,
including through the host gateway, which enforces the same flag on its
side so neither path lets an agent silently bypass public-write acknowledgment.
No generic upload wildcard, arbitrary headers, or manual raw
`gdrive-adopt`/`provider-claim` workaround is exposed here.

Example file-maintenance pipeline (placeholder IDs; read the live records for
real revisions):

1. Read `library_get resource=item_edit` for the current revision and version IDs.
2. Prepare and inspect the cleaned PDF, and calculate its plaintext SHA-256.
   No migration or maintenance command is required just to replace a file.
3. Stage with `gdrive_upload_url`, upload bytes out of band, then
   `process_gdrive_file`.
4. Replace with `replace_item_pdf` (or rename with `rename_item_file`).
5. Generate a first-page cover with `generate_item_pdf_cover`, then verify the
   canonical image URLs with `library_get` reads.
6. The predecessor is recoverable trash by default; `rollback_item_pdf` restores it only when
   the successor is still canonical.

After an update, refresh `tools/list` or reconnect a long-lived client when the
advertised `contract_version` or `tool_schema_hash` changes. Discovery
advertises `features.item_file_commands=true`, `features.epub_file_commands=true`,
`features.file_trash_commands=true` when the lifecycle service and routes are
available, and `features.reader_file_withdrawal=true` when the withdrawal
service and both reader actions are available. Do not restart a production MCP
process to pick this up; reconnect the client instead.

### EPUB upload over MCP

EPUB bytes never transit MCP JSON: the per-request cap (1 MiB) cannot carry
real book files, and neither a server-side fetch of an agent-supplied URL
(SSRF) nor an arbitrary server-local path (root containment) is an acceptable
substitute. The realistic transport reuses the existing Drive resumable
lifecycle: MCP returns a transient provider `upload_url`, the agent PUTs the
local EPUB bytes to that URL out of band (never persisting the URL in logs,
prompts, or durable client state), and the server validates the bytes with the
canonical EPUB validator during `process_gdrive_file`. The new bounded
`attach_staged_epub` command then binds the processed staged version to an
item without a full-form legacy save.

For a new catalogue record, process the upload first so its reviewed metadata
and embedded cover can be used when creating the item:

1. Calculate the local EPUB's byte count and lowercase hex SHA-256.
2. Stage with `library_upload action=gdrive_upload_url` using the `.epub`
   filename, `application/epub+zip`, and the exact byte count.
3. Upload the bytes directly to the returned resumable URL out of band.
4. Process with `library_upload action=process_gdrive_file` using the exact
   `gdrive_id` and `staged_file_id` from staging and
   `data.auto_select_cover=true`. Processing runs EPUB
   validation, extracts advisory metadata/cover, and initializes the EPUB TOC
   draft when navigation entries exist. When a safe embedded cover exists, the
   response includes `thumbnail_path` and `thumbnail_url`. Keep the returned
   path as an opaque staged reference; the URL is for preview, not persistence.
5. Review the advisory metadata, then create the item with
   `library_create resource=item` (title, language, authors). Include the
   returned `data.thumbnail_path` in that create payload to adopt the embedded
   cover. The ordinary item writer verifies staged-cover ownership and copies
   it into the item's configured public or private storage. If no cover was
   extracted, omit that field. Record the item ID and read
   `library_get resource=item_edit` for the current `expected_revision`.
6. Preview, then execute, `library_upload action=attach_staged_epub` with the
   routing `item_id`, `staged_version_id`, current `expected_revision`, a
   stable `idempotency_key`, the local `expected_sha256`, and
   `data.live_change_authorized=true` (legacy `data.iarf_mcp_live_change_authorized=true` is accepted). The EPUB becomes an additional
   non-primary format; an EPUB-only item remains reader/download selectable
   through the normal role/readiness ordering.
7. Review the extracted TOC with `library_toc action=read` and publish it as
   a separate reviewed action; verify formats with `library_get`
   `resource=document_resource` or `media_variants`.

For an existing item, skip creation in step 5 and read its current revision.
Attaching an EPUB adds its asset; it does not apply the extracted metadata or
cover, and preserves the item's existing cover. Adopting a returned cover for
an existing item is a separate reviewed `library_update resource=item` edit
with `data.thumbnail_path` and the current `data.expected_revision`; do not
silently replace a chosen cover. The staged reference is consumed by the item
writer and must not be reused for another item or treated as a permanent URL.
These upload routes require configured Drive storage; the browser wizard also
supports local original-file storage through its authenticated multipart upload.

To replace an attached EPUB, use `replace_item_epub` with its
`old_version_id` after staging and processing the replacement. Use
`rollback_item_epub` to recover its predecessor. Prefer the explicit trash
command to complete-form `delete_versions`, which remains permanent deletion.

The paginated MCP list resources (`items`, `authors`, `collections`, `reading_progress`, `annotations`, and `digest`) default to 10 records and cap `per_page` at 100; other lists forward their own query contract. Individual MCP tool results are capped at 512 KiB across the complete serialized result, including both the text mirror and structured content; narrow filters, use `response.mode=compact`, or request a smaller page if the cap is reached.

## Durable private PDF import

`library_private_pdf_import` is the supported MCP path for importing one PDF as
one private, unshared Library item. It is an application workflow, not an MCP
transport session. Choose one printable 16-128 character `idempotency_key` and
reuse it for every action; the raw value is never stored or returned.

The workflow requires the site's server-side PDF encryption setting and a valid
32-character encryption key. `preflight` and `stage` fail with finite
`mcp_private_import_private_storage_unavailable` state before provider or
database writes when that prerequisite is unavailable. Processing also forces
encryption for this workflow and refuses to finalize a plaintext staged version.

1. Call `preflight` with the complete `item` and `file` descriptions. It runs
   owner-aware exact collision inspection across catalogue statuses, including
   trash, and returns a `collision_receipt`. Inaccessible candidates are counted
   but their identifiers and ownership details are redacted.
2. Call `stage` with the same item, file, idempotency key, and receipt. With a
   clean preflight it creates one pending provider-owned version and returns its
   `staged_version_id` plus a transient resumable `upload_url`. If collisions
   exist, the default result is a write-free warning; proceeding requires the
   caller to repeat the current receipt with `accept_collisions: true`.
3. Upload the bytes directly to the returned resumable URL. Do not persist the
   URL in logs, prompts, or durable client state.
4. Call `process` with only the action and idempotency key. It reproves the exact
   staged row, processes it once into encrypted private provider storage,
   preserves the durable operation envelope, and reports storage readiness.
   Exact retries reconcile known partial-success windows without repeating
   provider or item writes.
5. Call `finalize` with the original item/file intent and current receipt. It
   creates or recovers exactly one private, unshared item, attaches the canonical
   version, and returns item/version IDs, owner, privacy, storage, delivery, and
   reader-compatibility dimensions together.
6. Call `status` with only the action and idempotency key to inspect the durable
   state and partial-side-effect/cleanup classification without exposing the
   provider reference, signed upload URL, or raw key.

Failed or malformed collision and operation-recovery result lists return
`mcp_private_import_database_unavailable` (503), rather than an empty match
result. Each item-candidate query admits at most 500 rows; an additional row
causes the same refusal before a collision receipt, upload or catalogue write.
Retrying `stage` with an earlier receipt must pass these checks again.

A preflight is stronger than generic `library_preview`: it performs the
read-only business and collision checks needed by this workflow, while it still
does no provider I/O or writes. `storage_readiness: ready` does not imply delivery
or browser rendering. PDF processing records a bounded static feature list such
as `jpeg2000_jpx` or `jbig2`; `reader_compatibility` remains `not_probed` until a
real deployed reader check succeeds. `assets` is a derived projection of
`versions`, not a second import.

### Bring a file

This is the same wherever the library keeps its files: on its server, in Google Drive, in a bucket or in a Nextcloud.

1. `library_upload action=file_upload_url` with `data.file_name`, `data.file_size` in bytes and, better, `data.sha256`. `data.auto_select_cover=true` makes the first page of a PDF or the cover of an EPUB the cover.
2. `PUT` the bytes to `upload_url`. It needs no login, is good for this one file and lasts an hour at most. Do not show it to anybody. Up to `maximum_piece_bytes` go in one request:

    ```sh
    curl --fail-with-body --header "Content-Type: application/octet-stream" --upload-file book.pdf "$UPLOAD_URL"
    ```

    A larger file goes in pieces, one after the other:

    ```sh
    PIECE=8388608 # maximum_piece_bytes
    size=$(stat --format=%s book.pdf); from=0
    while [ "$from" -lt "$size" ]; do
        to=$((from + PIECE - 1)); [ "$to" -lt "$size" ] || to=$((size - 1))
        tail --bytes=+$((from + 1)) book.pdf | head --bytes=$((to - from + 1)) |
            curl --fail-with-body --request PUT --header "Content-Type: application/octet-stream" \
                --header "Content-Range: bytes $from-$to/$size" --data-binary @- "$UPLOAD_URL" || break
        from=$((to + 1))
    done
    ```

3. The last answer has `complete: true` and the `file_id`. If an answer is lost, send an empty body with `Content-Range: bytes */SIZE`: it says how much has arrived, or gives the last answer again.
4. Use the file within a day: `library_create resource=item` with `data.versions: [{"id": file_id}]`, or as the staged file of `attach_staged_epub`, `replace_item_pdf`, `replace_item_epub` or `attach_edition`. A file nobody uses is deleted.

You can bring what the person you work for may upload. What the item says and who sees it are still theirs to decide.

### Existing original, additional EPUB, separate translation

1. Search for the work and inspect its editions before preparing a new record.
   Establish the intended catalogue visibility and file access with the owner;
   do not infer them from an earlier import or from the word “public”.
2. Keep the original work, a cleaned reading edition, and a translation distinct.
   PDF and EPUB files representing the same edition are formats on that record.
   A separately edited or translated edition receives its own record, credits,
   language, and explicit source relationship.
3. Validate the artifact and its provenance before upload. Calculate the local
   file's actual byte count and SHA-256; retain the upload/staging identifiers
   for recovery. Raw file transfer uses the address from `file_upload_url`, or the
   provider resumable URL returned by staging in Google Drive: the bytes are PUT
   out of band and never sent as MCP JSON, and the server never fetches an agent-supplied URL or reads an arbitrary local path.
   There is no direct handoff from external document tools. New EPUB formats attach with
   the bounded `attach_staged_epub` command; other formats still attach through
   the complete legacy `item` save described below.
4. Prefer `item_patch` for scalar metadata and `item_relations` for explicit
   contributor sets. Use the typed `bibliography` command for source editions.
   These commands require the current revision and preserve unrelated fields.
   A processed staged EPUB attaches with the bounded `attach_staged_epub`
   command instead of a full save. Attaching any other format or changing access
   still uses the complete legacy `item`
   save: obtain the full editable record, preserve unrelated fields, preview,
   and submit its revision. A schema-cached client must refresh `tools/list` to
   obtain the complete `id` and `data` parameters.
5. Inspect the generated TOC. PDF targets use one-based physical scan pages;
   EPUB targets use document anchors, never inferred PDF page numbers.
   Extraction may prepare an EPUB draft; publication is a separate reviewed
   action. Use full TOC reads for editing and compact reads for status checks.
6. Verify the resulting formats and processing readiness, cover, author and
   translator credits, source relationship, published TOC and access settings.
   These remain separate authorized reads; no single all-ready verification
   command is advertised. Do not treat a successful upload as editorial approval.

Catalogue visibility, listing, file access and sharing are separate controls.
`visibility` describes the record's audience; `is_unlisted` removes ordinary
discovery; `access_level` governs file access, subject to the same policy and
installation adapters. A sharing link is a separate grant, not a synonym for a
public record. Report these dimensions together in plain language after checking
the effective permissions. Never print sharing tokens, temporary upload URLs or
media capabilities unless that particular operation requires them.

Every supplied `sharing_token` on an active full-form item node, including empty
or null, returns `item_sharing_token_input_retired` (410). Use the dedicated item
sharing operation to create, rotate or revoke a link; ordinary metadata updates
preserve it. A stale expected revision returns
`item_revision_conflict` (409): reread and reconcile. A database write failure
returns redacted `item_save_failed` (500): do not retry with an invented revision;
inspect the authorized server diagnostics and the submitted constraints.

### Editions made by machine

To give an item an EPUB made from one of its PDFs:

1. Download the original and hash those bytes (SHA-256).
2. Make the edition and hash the result.
3. Upload it when it is finished (`action=file_upload_url`, see “Bring a file”); an upload that nobody attaches is kept for a day.
4. Attach it with `library_upload action=attach_edition` and tell the person where it waits.
5. Use `action=publish_edition` only when the person asks for it. The item has to state by what right it may be published; ask them, never guess.

A recording comes back the same way with `kind` `audio`: one file with its chapters inside (M4B), made from a PDF or EPUB of the item, with the voice and the model in `made_with`. Whether the licence of the voice allows publication is for you to check.

A long book is hundreds of megabytes. `action=file_upload_url` takes it in pieces. Where the site stores on Google Drive, you can also use `action=gdrive_upload_url`, send the bytes to `upload_url` and finish with `action=process_gdrive_file`. Over an OAuth connection the address belongs to the Library, takes chunks of at most 4 MiB (in steps of 256 KiB, except the last) and lasts fifteen minutes at most, so a 300 MB file needs a steady 3 Mbit/s or so.

`library_list resource=editions` shows what waits. The routes, fields and errors are in the API reference under "Editions made by machine". After a lost answer, repeat the call with the same `key`.
