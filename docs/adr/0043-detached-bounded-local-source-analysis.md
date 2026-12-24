# ADR-0043: Analyze one completed local observation through a bounded detached reader

- **Status:** Superseded by ADR-0196
- **Date:** 2026-08-26
- **Plan:** P3-04d.3
- **Depends on:** ADR-0031, ADR-0033, ADR-0034, ADR-0036, ADR-0041,
  ADR-0042

## Context

ADR-0042 can persist immutable finite analysis evidence, but it deliberately
cannot open source bytes and its public inspection projection cannot reveal a
locator. A local analyzer nevertheless needs the exact protected discovery
preimage, an allowlisted pathname, stable file identity, and the source
observation's size and stat fingerprint before it can produce truthful
evidence.

Putting a locator into a job or transport command would disclose private source
structure and let callers select byte authority. Reusing
`Free_Library_Local_Mount_Source::open_read()` would be equally wrong: that
primitive correctly requires an imported catalogue item, binding, and current
delivery-policy decision which do not exist during pre-import review. Copying
the store's source/session/entry/object joins into an analyzer would create a
second discovery-authority implementation.

The first analyzer must also be modest about media identification. A PDF header
identifies a PDF family, not a valid complete document. A ZIP signature does
not prove a valid archive or an Office document. EPUB's exact OCF `mimetype`
prefix is stronger, but full conformance still needs archive traversal. This
checkpoint must not turn byte sniffing into archive validation, metadata
extraction, or import.

## Decision

### Add one trusted in-process target projection

The existing analysis store owns `load_local_analysis_target()` alongside its
redacted public-style `inspect()` method. Its exact request contains only the
schema version, scan reference, and entry fingerprint. It starts a consistent
read transaction and reproves:

1. exact source-schema-v6 readiness;
2. the full canonical completed scan session and terminal cursor;
3. the enabled source at the exact scan generation and source type
   `local_mount`;
4. one observed entry at the exact fingerprint;
5. the current available source object and discovery evidence at the entry's
   observation revision; and
6. a concrete non-negative size plus the exact recorded stat fingerprint.

An accepted target is ephemeral and contains the source UUID/generation, entry
and discovery fingerprints, object UUID, protected local source-object
reference, size, and stat fingerprint. It is for trusted composition only. It
must never be projected by `inspect()`, a route, browser response, job payload,
MCP command, log, diagnostic, or durable checkpoint. Other connector types
cannot borrow this local locator projection.

### Keep the analyzer require-only and caller-path-free

`Free_Library_Local_Mount_Source_Analyzer` is loaded by declaration but never
constructed by normal bootstrap. Its constructor receives one immutable local
source UUID/generation/allowlist alias, the analysis store, and an optional
passive content-key provider. Construction performs no database, filesystem,
clock, or provider I/O.

Its only command contains the schema version, scan reference, entry
fingerprint, and actor. The caller cannot select a locator, object, MIME type,
analysis policy, key, limit, timestamp, or content fact. The analyzer first
derives the fixed policy for the current optional key version and asks the store
for an existing exact analysis. Accepted evidence replays without target or
filesystem access. Only a finite `not_found` proceeds to the trusted target.

After analysis, the analyzer calls ADR-0042 `record()` at most once. The store
again reproves current database authority and owns every replay or race result.
The analyzer returns only the store's finite redacted envelope and never the
target, path, locator, prefix bytes, digest, key, or dependency diagnostic.

### Make the file read bounded and drift-sensitive

The fixed schema-v1 policy is:

| Property | Value |
| --- | --- |
| classifier | deterministic `signature` version 1 |
| signature set | PDF plus exact EPUB/ZIP container prefixes |
| maximum retained prefix | 1,048,576 bytes |
| stream chunk | 65,536 bytes |
| maximum full content HMAC | 536,870,912 bytes |
| cooperative monotonic budget | 120 seconds |

The policy document includes every limit plus the nullable content-fingerprint
kind and positive key version. Its canonical fingerprint therefore changes on
key rotation. The byte limits are hard maxima rather than caller-controlled
preferences. The time value is a cooperative in-process budget and requires
the separately specified external kill deadline at runtime.

For every non-replay, the analyzer:

1. resolves the recorded locator through the existing server-only allowlist;
2. proves the resolved regular-file stat, size, and stat fingerprint against
   the trusted observation;
3. clears filesystem caches, opens one read-only descriptor, and proves its
   stat and a fresh allowlist resolution against the same identity;
4. reads through that descriptor only, retaining at most the one-MiB prefix and
   hashing only an eligible PDF through exact EOF;
5. checks the cooperative monotonic budget before and after every filesystem
   operation and between stream chunks;
6. repeats descriptor stat and fresh allowlist resolution after reading; and
7. closes successfully before recording anything.

Open/read/close uncertainty, premature EOF, exhausted budget, malformed clock, short
full hash, or dependency exception is unavailable and writes nothing. Root,
path, leaf, descriptor, size, observation, or stat-fingerprint drift is a
conflict and writes nothing. The protocol proves stable observable identity at
its boundaries; it does not claim an atomic filesystem snapshot against an
attacker able to alter bytes without changing any observable stat fact. PHP's
native local-stream calls cannot be interrupted after entering the kernel, so
this cooperative budget does not claim to terminate a blocked `fopen`, `fread`,
`fstat`, or `fclose`. P3-07 worker composition must execute source-byte work in
an externally supervised process with a kill deadline before this analyzer can
be registered for production work.

### Use a deliberately small signature vocabulary

The analyzer never consults a filename extension, `finfo`, an operating-system
MIME database, `ZipArchive`, XML, an image/audio decoder, or a subprocess.

- `%PDF-` followed by one ASCII digit, `.`, and one ASCII digit identifies
  `application/pdf`. With a valid key and size within the hash ceiling, the
  result is `complete/accepted`; otherwise it is
  `partial/hash_deferred`.
- An exact EPUB OCF first local-header entry—stored, flags zero, name
  `mimetype`, no extra field, and immediate exact payload
  `application/epub+zip`—identifies only an EPUB container candidate. It stays
  `unsupported/archive_inspection_deferred` with metadata deferred.
- A generic ZIP local header, or the exact 22-byte empty-archive EOCD form, is
  `application/zip` and remains
  `unsupported/archive_inspection_deferred`.
- Every other prefix is `application/octet-stream` with
  `unsupported/unsupported_media_type` and metadata unsupported.

In particular, a `.docx`, `.pptx`, or `.xlsx` filename plus ZIP magic does not
identify an OOXML document. Full archive/package inspection belongs to a later
explicit analyzer version.

The signature rules follow the bounded facts described by the
[W3C EPUB 3.3 OCF specification](https://www.w3.org/TR/epub-33/), the
[PKWARE ZIP APPNOTE](https://pkware.cachefly.net/webdocs/casestudies/APPNOTE.TXT),
and the [Adobe PDF 1.7 reference](https://opensource.adobe.com/dc-acrobat-sdk-docs/pdfstandards/pdfreference1.7old.pdf).

### Blind eligible full-content fingerprints

The optional `Free_Library_Source_Analysis_Content_Key_Provider` returns one
in-memory exact 32-byte installation key with kind
`hmac_sha256_installation_v1` and a positive version. It is independent of
WordPress salts and the source-secret encryption key ring. A configured
provider that throws, is unavailable, or returns malformed state blocks the
analysis with zero byte reads and zero writes; it never silently downgrades to
an unkeyed hash.

For an eligible PDF, the analyzer streams:

```text
HMAC-SHA-256(
  installation_key_material_for_key_version,
  "free-library/content-fingerprint/v1\0" || exact_file_bytes
)
```

Only the lowercase digest and positive key version enter the immutable store.
Key material is never persisted, serialized, returned, or logged. No raw
SHA-256 fallback exists. Keyless and over-limit PDFs may still persist truthful
`partial/hash_deferred` classification with zero hashed bytes; they create no
duplicate candidates.

## Consequences

- One completed local observation can now be analyzed without granting a
  transport caller path or delivery authority.
- Discovery, byte analysis, reviewed import, catalogue binding, delivery,
  missing/deletion policy, and worker scheduling remain separate boundaries.
- Initial duplicate evidence is available only for fully hashed PDFs under the
  same installation key version and analysis policy inside one completed scan.
- EPUB/ZIP and unknown formats remain deliberately incomplete rather than
  acquiring false certainty from extensions or ambient MIME databases.
- There is still no runtime handler, route, hook, Cron/CLI worker, browser/MCP
  surface, setup composition, metadata extraction, archive traversal, import,
  catalogue write, binding, deletion, or deployment change.
- The require-only analyzer itself cannot pre-empt a kernel-blocked filesystem
  call; external worker-process supervision is a mandatory P3-07 acceptance
  condition, especially for 9p/FUSE/WebDAV-backed mounts.
