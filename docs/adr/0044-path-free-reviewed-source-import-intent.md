# ADR-0044: Bind reviewed source-import intent without granting write authority

- **Status:** Superseded by ADR-0196
- **Date:** 2026-08-26
- **Plan:** P3-05a
- **Depends on:** ADR-0025, ADR-0027, ADR-0028, ADR-0030, ADR-0041,
  ADR-0042, ADR-0043

## Context

Phase 3 can now discover, enumerate, and analyze one exact source observation,
but none of those operations owns catalogue state. An analysis row proves what
was observed under one contract and policy; it does not decide that a file
should become a Library asset, that two files are equivalent, or which storage
strategy is appropriate.

The existing `catalogue_asset_bindings` table is deliberately empty
infrastructure. A binding requires a real item and item version, and the
resolver accepts only an exact active server-owned relation. The mature item
write service also carries existing upload, provider, taxonomy, visibility,
LMS, and compatibility semantics. Reusing it as an implicit source importer
would bypass the review boundary and entangle discovery with legacy authoring.

P3-05 therefore needs a stable description of human-reviewed intent before it
adds a journal or writer. Creating a schema-v7 table in the same checkpoint
would prematurely freeze persistence, duplicate handling, target selection,
and item-creation semantics before their transaction contracts have been
reviewed.

## Decision

### Start P3-05 with a pure declaration

`Free_Library_Source_Import_Review_Contract` is a final, static, require-only
schema-v1 declaration. Normal bootstrap loads it but never constructs or calls
it. It has no database, filesystem, network, clock, provider, policy, route,
job, item, version, binding, or blob dependency.

One review intent contains exactly:

1. schema version 1;
2. one restricted `scan_v1_` reference;
3. analysis contract version 1;
4. one lowercase analysis-policy fingerprint;
5. one non-empty list of at most 100 entry decisions; and
6. one positive WordPress actor ID.

Each decision contains only an entry fingerprint, a disposition, and a nullable
import strategy. Entry fingerprints are unique and strictly ascending by their
lowercase hexadecimal bytes. This gives one canonical representation for the
same selected set and rejects ambiguous or reordered input rather than silently
normalizing it.

Paths, locators, source-object IDs, database IDs, media claims, raw or blinded
content digests, duplicate counterparts, catalogue identity, policy decisions,
timestamps, and caller-supplied output fingerprints are forbidden. A later
store must derive every protected relation from the scan and analysis stores.

### Separate review disposition from execution strategy

The initial disposition vocabulary is closed:

- `defer` requires a null strategy;
- `eligible_for_import` requires exactly `bind_source_object` or
  `copy_to_managed_blob`.

`eligible_for_import` is reviewed intent, not permission or proof that an
import can execute. A future application service must still reprove the exact
scan, source generation, entry, object revision, analysis evidence, target
item/version, policy/capability decision, storage readiness, and binding
uniqueness under its own transaction and confirmation boundary.

Both strategies are representable now so the review document does not need a
schema change merely to distinguish stable managed-copy intent from an
authoritative source-object binding. The first real application service will
target an existing item/version and implement managed copy before direct source
binding. Automatic bibliographic item creation needs a separate metadata,
ownership, visibility, title, and attribution contract and is not implied by
this decision.

### Keep format and duplicate conclusions conservative

An accepted signature-v1 PDF may be marked manually eligible. A
`partial/hash_deferred` PDF may also be marked manually eligible, but it cannot
support duplicate automation. EPUB, generic ZIP, and unknown media remain
unsupported for import until a later analyzer version provides the necessary
archive or format proof.

Same-scan blinded duplicate evidence is private review information only. It is
not equivalence, a merge instruction, an automatic selection, a replacement
decision, or an invisible blocker. A later journal/store may return the finite
reason `duplicate_review_required`, but the treatment must be explicitly
reviewed; no counterpart or digest enters this intent.

### Fingerprint the complete intent

The contract computes one SHA-256 over canonical JSON containing the fixed
domain `free-library/source-import-review-intent/v1` and the exact validated
intent. Changing the scan, analysis contract or policy, any entry,
disposition, strategy, or actor changes the fingerprint. The output cannot be
supplied by the caller and is not included in its own material.

The future protected review store owns the finite result vocabulary `current`,
`incomplete`, `stale`, `duplicate_review_required`,
`unsupported_analysis`, `conflict`, and `unavailable`. P3-05a declares those
outcomes but does not produce or persist them.

### Preserve the phase split

- P3-05b owns a protected revisioned review journal and any schema-v7
  migration. It must snapshot exact server-derived scan/analysis authority,
  use bounded entries and revision CAS, and make replay or staleness explicit.
- P3-05c owns separately confirmed application to an existing item/version,
  transaction/lock ordering, idempotent result replay, managed-copy
  orchestration, and later direct-binding support.
- P3-05d owns reconciliation of known import records only.
- P3-06 remains the sole owner of missing/deleted-source policy. Scan omission
  never grants deletion or detachment authority.
- P3-07 remains the sole owner of durable handler execution, retry,
  cancellation, progress, and externally supervised source-byte processes.

## Consequences

- Review intent is canonical and path-free before any import persistence or
  catalogue mutation exists.
- The current source schema remains v6 and ordinary activation, upgrade, GET,
  setup, Reader, LMS, host, MCP, and public behavior remain unchanged.
- A duplicate candidate cannot silently merge, replace, select, or block a
  catalogue asset.
- Item creation, metadata extraction, archive traversal, storage copying,
  binding writes, jobs, routes, browser controls, and reconciliation remain
  explicit later checkpoints.
