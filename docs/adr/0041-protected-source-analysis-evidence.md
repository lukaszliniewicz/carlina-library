# ADR-0041: Persist source analysis as immutable protected scan evidence

- **Status:** Superseded in part by ADR-0196
- **Date:** 2026-08-26
- **Plan:** P3-04d.1
- **Supplements:** ADR-0025, ADR-0026, ADR-0033, ADR-0034, ADR-0035

## Context

Discovery currently proves that one source object with an exact observation
revision belonged to a completed scan. It does not prove a media type, a local
content fingerprint, metadata-analysis status, or a possible duplicate
relationship. Those facts cannot safely be written back to `source_objects`:
changing that row advances its observation revision and would make the scan
membership being analysed stale.

The scan-entry table is also the wrong owner. It records immutable discovery
membership or a path-free finding, while analysis has its own contract and
policy version and may be repeated under a later policy without rewriting
historical discovery evidence. Durable-job checkpoints, legacy item versions,
and catalogue-asset bindings do not own pre-import evidence either.

Duplicate evidence has a privacy consequence. A raw content digest can become
a confirmation oracle for a known private file, and a cross-scan or
cross-source match can disclose another user's holdings. The first persistence
boundary therefore needs space for a future installation-blinded fingerprint
without creating a raw-hash or public-disclosure contract now.

## Decision

### Add two empty protected schema-v6 tables

The explicit source-boundary schema advances from eleven v5 tables to thirteen
v6 tables by appending:

- `source_scan_entry_analyses`, an immutable analysis result bound to the exact
  scan, scan entry, source object, observation revision, source configuration
  generation, discovery fingerprints, analysis contract, and policy
  fingerprint; and
- `source_scan_duplicate_candidates`, an immutable canonical pair of analysis
  rows within one exact scan and one future reviewed duplicate basis.

The analysis row reserves bounded fields for a finite durable state and reason,
detected media type and classifier version, sniffed/hashed byte counts,
metadata status, an optional fingerprint kind/key version/value tuple, and one
complete evidence fingerprint. The candidate row stores only the two protected
analysis relations, a bounded basis kind, and non-reversible basis/evidence
fingerprints. Neither table stores a path, locator, filename, extracted
metadata, source label, content bytes, secret, raw provider response, or
catalogue identity.

There are no foreign keys or database checks. A later transport-free store must
lock and prove the complete source/session/entry/object preimage, canonical pair
ordering, same-scan membership, exact retry, and finite field relationships in
one reviewed transaction. Schema existence is not write authority.

### Preserve every historical schema and the explicit maintenance boundary

The exact v1 through v5 descriptors and SQL remain addressable upgrade
preimages. Only the confirmed `wp free-library source-schema apply --yes`
maintenance path may create the two new tables or move the private marker to
v6. Activation, update, bootstrap, GET, REST, MCP, setup, and ordinary runtime
reads remain DDL-free.

An exact eleven-table v5 surface with its exact ready or initializing v5 marker
is a valid upgrade even when predecessor tables contain legitimate rows. The
maintenance command first moves the marker to v6 `initializing`, then appends
only the missing analysis tables. Each already-present new table must have the
exact declaration and be empty. A v6-initializing retry accepts only the exact
v5 prefix, that prefix plus the first exact empty analysis table, or the full
exact v6 surface with both analysis tables empty. Fresh initialization retains
the stricter rule that every present table in its ordered prefix is empty.

The retained v3-to-v4 and v4-to-v5 restart stages continue to be re-proved from
database evidence before the v6 append. A v6 ready marker beside any missing,
extra, or malformed current table is post-ready drift and stays write-free.
Preflight, apply, and verify must classify the same evidence consistently.

The public logical table keys remain the names above, but their physical SQL
suffixes are shortened to `source_scan_analyses` and
`source_scan_duplicates`. This preserves v5's existing maximum 26-byte
WordPress prefix contract under MySQL/MariaDB's 64-byte identifier limit.
Storage inspection must reverse-map those physical names to the logical keys;
an overlong prefix fails closed before SQL is produced.

All detached source-registry, resolver, scan, spool, local-private-blob, and
durable-job stores now require the exact read-only v6 verification envelope.
They remain unconstructed by normal runtime, so a normal plugin update changes
no existing host, host/LMS, Reader, provider, media, or catalogue path.

### Keep analysis and duplicate semantics deferred but bounded

P3-04d.1 creates no analysis writer, classifier, byte reader, key provider,
duplicate matcher, job payload, handler, worker, route, hook, CLI worker,
browser/MCP projection, import, binding, deletion, or runtime construction.

A later analysis contract must treat source or observation drift, read
uncertainty, and unavailable key material as a no-write conflict/unavailable
outcome, not immutable evidence. Durable rows may represent only a fully
validated finite terminal result. A connector-supplied checksum remains an
observation hint and must never be reclassified as locally proven analysis.

If content matching is enabled later, the persisted analysis fingerprint must
be domain-separated and installation-blinded through an injected, versioned
external key. Raw SHA-256 is not an accepted fallback. Until such a key provider
exists, content-fingerprint fields remain null and hashing is deferred.
Duplicate candidates are initially limited to exact blinded-fingerprint
equality inside one completed scan. Cross-scan, cross-source, cross-user,
cross-organization, catalogue, browser, and public disclosure require a
separate policy decision.

Metadata analysis initially records status only. Archive traversal, EPUB/Office
container inspection, PDF text extraction, OCR, EXIF, covers, and user-visible
metadata are outside this decision. The existing policy-bound delivery
`open_read()` primitive and upload-oriented EPUB extractor must not be reused as
pre-import analysis authority.

## Consequences

Analysis can evolve without mutating source observations or redefining scan
completion. Reviewed imports can later require exact analysis coverage while
remaining a separate catalogue-ownership decision. The schema supports safe
same-scan duplicate evidence without committing the project to raw hashes or
cross-tenant disclosure.

The cost is another explicit schema upgrade before any existing detached source
service is ready. That is deliberate fail-closed behavior, and the services are
not yet runtime-composed. P3-04d.2 must define the pure evidence contract and
transport-free immutable store; P3-04d.3 may then add a require-only bounded
local analyzer. Production worker composition remains P3-07.

## Rejected alternatives

- **Update `source_objects`.** Rejected because analysis would advance the
  observation revision and invalidate the reviewed membership it is analysing.
- **Add columns to `source_scan_entries`.** Rejected because discovery identity
  and versioned analysis evidence have different lifecycles.
- **Persist analysis in durable-job checkpoints.** Rejected because checkpoints
  are resumable worker state, not reviewable source evidence.
- **Persist raw SHA-256.** Rejected because it creates an avoidable
  confirmation oracle for private holdings.
- **Reuse delivery or upload extraction paths.** Rejected because their policy,
  trust, and archive-processing contexts do not grant pre-import source-analysis
  authority.
