# ADR-0062: Drive-backed LMS subtitle upload and storage

Status: Accepted for implementation. Local verification and deployment are recorded separately.
Date: 2026-09-17

## Context

LMS subtitle tracks must be validated timed text stored as canonical protected
local WebVTT, with durable Drive originals and canonical archives when Drive is
configured, while standalone installations keep working locally. Two live facts
shaped this decision: production's configured media Drive folder is publicly
shared (so `is_private` uploads under it are not private), and the course
revision advances between upload start (R40) and completion (R41), so a staged
start revision is stale by design at completion time.

## Decision

1. Subtitle Drive start (`get_gdrive_upload_url`, LMS `role=subtitle`) runs a
   subtitle preflight (SRT/VTT basename, matching MIME, 1 byte–2 MiB, optional
   hex digest) and persists the declaration server-side. The declared size also
   binds the provider resumable session (`X-Upload-Content-Length`). The 4 GiB
   video ceiling is unchanged.
2. Subtitle Drive completion keeps the same `library_version_id` while its bytes
   move to a protected local canonical WebVTT (`source_type=local_file`). It
   enforces exact actor/entity/type/language/timeline/size/hash identity plus
   the fresh gateway preflight over the current revision, but never equates the
   stored start revision with the completion revision. Guarded replays return
   the committed receipt without duplicating archives.
3. The server-derived `source_metadata.subtitle_archive` envelope (schema
   version 1) carries original/canonical Drive IDs, digests, sizes, and cue
   count. Client payloads can never supply provider IDs. Edits and UI uploads
   archive the same way when Drive is configured; configured-but-failing
   archives fail closed (safe retry or no row), never as ready success; truly
   unconfigured installations stay local-only.
4. No bytes land under the publicly shared media root. A dedicated
   `free_library_subtitle_archive_folder_id` (`Free Library subtitle archives`)
   is ensured only on explicit subtitle writes: preallocated ID plus
   `add_option` first-writer-wins reservation that is never released, same-ID
   creation on 404, 409 re-read of the winner, clear failure on trashed, and a
   privacy proof across every permission page. The existing root is untouched.
5. `Free_Library_Media_Service::read_canonical_subtitle_contents()` is the one
   public canonical-byte reader: bounded local read with hash verification,
   then only the exact recorded canonical archive (hash and cue-count verified,
   envelope pinned to the version hash). No persistent writes on read paths.
   Archive Drive IDs count as cleanup references; failed pre-commit archives
   are compensated only when provably unreferenced. Old rows are not migrated.
6. Canonical cue validation is strict (bounded timestamps, start < end, ordered
   cues, exactly one timing line, required payload). Real-export acceptance is
   EN 1066 / DE 1099 cues with unchanged canonical digests.

## Consequences

- New unit surface: `tests/lms-drive-subtitle-regression.php` and
  `tests/subtitle-archive-folder-contract.test.php`, both wired into
  `scripts/run-php-contracts.sh`.
- No schema migration, no new runtime construction for dormant Phase 3 stores,
  no host contract change (folder selection is Library-internal).
- Live provider verification and production promotion remain separate,
  explicitly authorized work.
