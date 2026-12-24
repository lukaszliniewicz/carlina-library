# ADR-0042: Record immutable source-analysis evidence through a detached store

- **Status:** Superseded by ADR-0196
- **Date:** 2026-08-26
- **Plan:** P3-04d.2
- **Supplements:** ADR-0034, ADR-0035, ADR-0036, ADR-0040, ADR-0041

## Context

ADR-0041 added protected schema-v6 space for immutable scan-entry analysis and
same-scan duplicate evidence, but deliberately granted no writer. The first
writer must not read source bytes, obtain a content key, classify a file, run a
job, or decide catalogue ownership. It must accept only an already-produced
finite analysis document, prove that document against one exact completed scan
observation, and either persist the whole fact or write nothing.

That separation matters for both correctness and privacy. A source can be
reconfigured or an object re-observed between discovery and analysis. A
connector checksum is not local content proof. A blinded content fingerprint
can still disclose a relationship if it is projected with its matches, and a
large collision set could otherwise turn one record operation into an
unbounded transaction.

## Decision

### Add a pure contract and one transport-free store

Add two require-only internal declarations:

- `Free_Library_Source_Analysis_Evidence_Contract`, which validates the exact
  schema-v1 analysis vocabulary and owns canonical evidence fingerprints; and
- `Free_Library_Source_Scan_Analysis_Store`, which exposes only `record()`,
  `inspect()`, and `review_status()` against the exact verified source schema
  v6.

Normal bootstrap may load both declarations but must not construct them. They
register no route, hook, Cron event, CLI command, durable-job handler, browser
surface, or MCP tool. Neither declaration opens a source or blob, accesses a
path, calls a provider, resolves a secret, derives a content fingerprint, or
writes catalogue state.

All requests use exact ordered schema-v1 fields. `record()` accepts only a scan
reference, entry fingerprint, analysis-contract version 1, analysis-policy
fingerprint, exact analysis document, and positive WordPress actor. Numeric
database relations, source and object identity, observation revision,
timestamps, analysis UUID, and evidence fingerprints are store-derived.
`inspect()` accepts the same identity without the analysis document or actor.
`review_status()` accepts the scan, contract version, and policy fingerprint.

Results use only the finite `ok|failed|unavailable|conflict` states and the
accepted, invalid-request, not-ready, not-found, conflict, and transient-failure
reasons. Exceptions and database diagnostics never cross the boundary.

### Define one finite analysis-evidence document

The schema-v1 document contains exactly:

```text
analysis_state
reason_code
detected_media_type
classifier_kind
classifier_version
sniffed_bytes
hashed_bytes
metadata_status
content_fingerprint_kind
content_fingerprint_key_version
content_fingerprint
```

The initial finite relationships are:

- `complete` uses reason `accepted`;
- `partial` uses `hash_deferred` or `metadata_deferred`;
- `unsupported` uses `unsupported_media_type` or
  `archive_inspection_deferred`;
- the classifier is exactly `signature` version 1;
- the media type is a bounded lowercase MIME value, with
  `application/octet-stream` as the explicit unknown value;
- sniffing is contract-bounded to at most 1,048,576 bytes; a later analysis
  policy may choose a smaller ceiling but never enlarge this schema-v1 limit;
- metadata status is `not_attempted`, `deferred`, or `unsupported` and carries
  no extracted metadata;
- the content-fingerprint tuple is either entirely null or exactly
  `hmac_sha256_installation_v1`, a positive key version, and 64 lowercase hex
  characters; and
- an absent fingerprint requires zero hashed bytes, while a present fingerprint
  requires the exact known object size to have been hashed and permits no more
  sniffed than hashed bytes.

Allowing `partial/hash_deferred` is intentional. It can truthfully preserve a
completed classification/status pass before P3-04d.3 supplies an injected
keyed analyzer, but it creates no duplicate candidates and never pretends that
content equality was proved. Drift, read uncertainty, key unavailability, and
operational failure remain no-write outcomes rather than persisted analysis
states.

The evidence fingerprint is canonical JSON over a domain-separated v1 document
that includes the scan reference, source UUID and generation, entry fingerprint
and discovery evidence fingerprint, source-object UUID and observation
revision, analysis contract and policy, and the complete canonical analysis
document. It excludes paths, locators, numeric database IDs, caller time, and
connector checksums.

### Prove the discovery preimage and immutability in one transaction

After complete in-memory validation and exact read-only schema-v6 proof,
`record()` uses the established lock order:

1. scan session;
2. current source;
3. target scan entry;
4. target source object;
5. existing analysis for the entry/contract/policy;
6. matching same-scan analyses in ascending internal-ID order; and
7. canonical duplicate pairs.

Before insertion, the scan must be canonically completed rather than merely
carrying a `completed` lifecycle label. The store revalidates the full protected
session row: exact supported integer traversal contract and matching integer
cursor schema version, canonical cursor payload and fingerprint, balanced counts, positive actors,
valid server timestamps, completed revision at least 3, and the traversal-
specific terminal cursor (`frames=[]` for cursor v1/v2 or `complete=true` for
cursor v3). A malformed session is an unavailable, zero-write authority.

The source must then be enabled at the exact session generation, the entry an
observed membership, and the source object available at the exact captured
observation revision. The store recomputes and proves every discovery
identity/evidence relationship used by the analysis fingerprint. Findings
cannot be analysed through this contract.

An absent analysis is inserted and exactly reread before any candidate write.
An existing byte-equivalent protected row, including its original actor, is an
accepted zero-write replay. Reuse of the same entry/contract/policy identity
with any different protected fact is a zero-write conflict. A unique-insert
race follows the same reread-and-replay rule. Any uncertain query, mutation,
commit, or postcondition is unavailable; no update or deletion operation
exists.

### Keep duplicate evidence private, canonical, and bounded

Only a complete non-null blinded fingerprint tuple participates in matching.
Matches are restricted to distinct observed entries in the same exact scan with
the same fingerprint kind, key version, and blinded value. Connector checksum
fields, null tuples, other scans, and other key versions never match.

Each candidate orders its two analysis IDs canonically, uses the exact
`blinded_content_v1` basis, and commits a domain-separated basis fingerprint
plus both analysis UUIDs and immutable analysis-evidence fingerprints into its
candidate evidence fingerprint. Exact existing pairs replay without a write;
an inconsistent pair conflicts and rolls back the complete record operation.

The store inspects at most 101 matching rows and accepts no more than 100
candidate relationships for one new analysis. A 101st peer makes the operation
a no-write conflict rather than persisting an incomplete match set. This is an
operational bound, not a claim that the files are semantically identical.

Neither read method projects the blinded digest, key version, counterpart,
candidate count, source/object identity, path, locator, filename, or catalogue
identity. `inspect()` returns only an opaque analysis reference, the requested
contract/policy, finite analysis status fields and byte counts, a boolean that
a content fingerprint exists, the evidence fingerprint, actor, and server
timestamp.

`review_status()` returns only bounded observed, analysed, complete, partial,
and unsupported counts plus `current|incomplete|stale|invalid|not_found`.
`current` requires one valid row under the requested contract/policy for every
observed entry of the completed scan and an exact current source generation.
Finding rows are excluded from analysis coverage. Read methods never repair,
refresh, or delete evidence.

## Consequences

P3-04d.2 creates a reviewable immutable boundary without prematurely coupling
database state to filesystem access, secrets, jobs, catalogue imports, or
public disclosure. The later analyzer can concentrate on bounded byte access,
signature classification, drift reproof, and optional blinded hashing while
reusing the store's exact persistence authority.

The cost is deliberate duplication of proof at the persistence boundary and a
hard limit on same-scan collision sets. Duplicate candidates remain private
evidence only; review, disclosure, merge, import, and user decisions need later
contracts. Runtime composition remains deferred to P3-07.

## Rejected alternatives

- **Let the analyzer write tables directly.** Rejected because byte access and
  persistence authority would become inseparable and harder to replay safely.
- **Trust connector checksums or raw SHA-256.** Rejected because neither proves
  locally analysed bytes under the installation privacy boundary.
- **Return duplicate matches from `inspect()`.** Rejected because it would turn
  protected evidence into an accidental holdings-disclosure surface.
- **Create every matching pair without a bound.** Rejected because one repeated
  fingerprint could create an unbounded transaction.
- **Treat changed evidence as a new row for the same policy.** Rejected because
  the unique identity represents one immutable analysis decision; a new policy
  requires a distinct policy fingerprint.
