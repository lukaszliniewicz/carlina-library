# ADR-0052: Derive source-retention facts before persisting immutable evidence

- **Status:** Superseded by ADR-0196
- **Date:** 2026-08-29
- **Plan:** P3-06c
- **Depends on:** ADR-0027, ADR-0031, ADR-0048, ADR-0050, ADR-0051

## Implementation status

P3-06c is split into bounded, require-only checkpoints. P3-06c.1 is complete
locally: it adds the pure journal result contract and locked database-only fact
journal, with complete source-object persistence authentication and no runtime
construction. P3-06c.2 is also complete locally: it adds the independently
fingerprinted local-stat authority/receipt contract, locked journal
authority/finalization operations, and detached one-`stat()` local-mount
composer. Immutable human review persistence is a separate P3-06c.3 checkpoint
and is complete locally through the journal's exact actor-bound review append.
P3-06d is complete locally under ADR-0053 as the first checkpoint that introduces
policy, confirmation, or quarantine. The P3-06c declarations remain distinct
and retain their original action-free authority ceiling. None is a route, job,
runtime registration, provider writer, deletion operation, or catalogue
mutation.

## Context

ADR-0050 deliberately separates a trusted source-loss fact from a reviewed
retention intent and from any later action. ADR-0051 supplies one lifelong
case, immutable evidence, and immutable review relations, but creates no
writer. A stateful writer must now decide which component owns classification,
what can be established from the database alone, and how local source I/O can
be used without holding a database transaction open.

Accepting a caller-supplied P3-06a evidence document would be too weak. Its
shape and fingerprint prove canonical representation, not that the selected
fact is true. The journal must therefore accept only an exact binding reference
and derive a fact after authenticating the current relation. Provider-derived
facts need an additional detached composer because filesystem or network I/O
must never occur while database locks are held.

The v10 evidence row can identify a binding, source object, generation, and
observation revision, but it cannot identify the completed scan from which an
omission was inferred. Persisting `scan_omission_review_only` without an exact
scan reference, terminal cursor proof, and scan fingerprint would create an
unauditable assertion.

## Decision

### Keep classification APIs narrow

P3-06c.1 adds a pure `Free_Library_Source_Retention_Journal_Contract` and a
require-only `Free_Library_Source_Retention_Journal`.

The database journal exposes one classification entry point:

```text
record_database_fact(schema_version, binding_ref)
```

The caller cannot select a fact kind, provide an evidence fingerprint, provide
a case identity, or supply a source/object/configuration field. The journal
derives the complete P3-06a evidence envelope and its fingerprint only after
locked database reproof. A generic public `record_evidence()` method is
forbidden.

P3-06c.2 adds only trusted in-process authority/finalization methods needed
by the detached local composer. They may accept an exact typed receipt produced
by that composer, but the final journal method must reprove the database
baseline and derive the stored fact itself. The receipt is not a transport,
job, browser, MCP, log, or persistence document.

P3-06c.3 adds the separate `append_review_intent()` operation. It accepts only
the exact P3-06a review intent, derives its fingerprint server-side, and
authenticates the open case and immutable evidence against the current active
binding, object, configuration generation, and observation revision. The
positive actor is exact persisted identity and intent-fingerprint material; the
journal does not query ambient user state or expose the actor in its result.
The append does not reclassify the fact, and it grants no policy, confirmation,
transition, or action authority. Fact recording and review recording remain
distinct operations.

### Authenticate one active direct binding

Fact recording starts only from an exact current P3-06a binding reference. The
journal must authenticate the complete persisted binding fingerprint and
require:

- `asset_kind = source_object`;
- a non-null source-object UUID and null managed-blob UUID;
- `state = active`;
- the exact requested binding revision and fingerprint; and
- a present, well-formed source-object row matching the binding target.

A missing binding is `not_found`. A malformed row, read uncertainty, missing
source object, managed-blob binding, or impossible target relation is a
fail-closed result and writes nothing. A quarantined binding is not eligible
for new P3-06c evidence; its existing history remains available to later
inspection and recovery work.

The case opening snapshot uses the binding's source-configuration generation,
revision, and fingerprint plus the exact source-object UUID. The canonical case
fingerprint uses the domain
`free-library/source-retention-case/v1` and exact server-derived material. The
case reference uses `source_retention_case_v1_` followed by one lowercase
RFC-4122 version-4 UUID. Neither identity is accepted from a caller.

### Derive database facts with fixed precedence

After the binding and source-object relation is structurally authenticated, the
journal applies this exact precedence:

1. `source_registration_absent` when the object retains its exact durable
   source/generation/observation anchor but the referenced catalogue-source row
   is absent;
2. `source_disabled` when a present, valid source/configuration relation is
   explicitly disabled;
3. `stale_generation` when the valid binding, object, source, and configuration
   relation disagrees on the current configuration generation;
4. `connector_unavailable` when the exact enabled source/configuration relation
   is in the finite `unavailable` readiness state;
5. `observation_conflict` when an otherwise authenticated direct-delivery proof
   disagrees with the current valid object observation; or
6. no current database fact.

`incompatible`, `quarantined`, malformed, conflicting, or unknown source and
configuration states are not silently relabelled as connector unavailability.
They return a bounded failure or conflict and create no evidence. A healthy
relation produces the explicit no-fact result and no write.

Every evidence row uses the exact P3-06a evidence envelope. Its generation is
the authenticated binding generation and its observation revision is the
authenticated source-object observation revision. Evidence is actor-free.

### Serialize one lifelong case and immutable evidence

The journal requires exact verified operational source schema v10. It acquires
a zero-timeout advisory lock derived from the site table namespace and binding
UUID, proves that the database session is idle, begins its own transaction, and
retains the lock through commit or exact ambiguous-write readback.

Within the transaction it locks and reproves every binding, object, source,
configuration, direct proof, existing case, and existing evidence row that
participates in the decision. It may then:

- create the one lifelong case for the authenticated binding, immediately read
  it back, and verify every immutable field;
- reuse that case only when its complete opening snapshot and reserved
  quarantine-null invariant authenticate exactly;
- append one immutable evidence row; or
- treat an exact evidence-fingerprint collision as a zero-write replay only
  when every stored relation and snapshot field matches.

Changed collision material, changed case material, an overfull/non-unique read,
malformed reserved quarantine fields, post-lock drift, or uncertain relation is
a no-write conflict or unavailable result. Server UTC owns timestamps. UUID and
clock dependencies are injectable only for deterministic tests.

The journal never changes a binding, source, source object, proof, case
lifecycle, catalogue item/version, managed blob, application, LMS row, or
legacy table.

### Keep local source I/O outside SQL

P3-06c.2 composes the existing server-only direct-source registry and
read-only source interface without adding runtime construction. Its sequence is:

1. ask the journal for one trusted, locator-bearing local-stat authority;
2. release every transaction and advisory lock;
3. resolve the exact registry admission again immediately before I/O;
4. call `stat()` exactly once and never call `open_read()`;
5. pass one typed, path-free classification receipt to the journal; and
6. let the journal rerun the complete locked database precedence before it may
   append evidence.

Only an exact provider `not_found` may derive `object_not_found`. A finite
non-not-found provider availability failure may derive `connector_unavailable`.
A successful stat whose exact size or ETag disagrees with the authenticated
observation may derive `observation_conflict`. A successful exact match creates
no fact. Any newly appearing database fact or configuration, proof, admission,
binding, or observation drift between the authority load and finalization
writes nothing. A fresh authority load may record a newly current database fact;
the stale provider receipt may not.

No path, locator, root, raw provider response, configuration payload, source
UUID, handle, or content byte may enter a case/evidence row or redacted result.

### Defer scan omission until its provenance fits

P3-06c does not persist `scan_omission_review_only`. A later checkpoint may add
an append-only scan-omission proof sidecar only if it can authenticate and
retain the exact completed scan, source generation, traversal contract/policy,
terminal cursor, and absence relation. A directory-scoped or bounded scan may
never be reinterpreted as global source absence.

This deferral does not remove the P3-06a vocabulary; it means no current trusted
composer can establish that fact durably.

### Return only bounded redacted results

The journal contract owns exact finite fact and review result envelopes. Successful fact
recording may expose only an opaque case reference, case revision/lifecycle,
fact kind, and evidence fingerprint needed for a later exact review. A healthy
no-fact result contains no record. Failures use only finite reasons such as
invalid request, not ready, not found, conflict, or transient failure.

Successful review append may expose only the opaque case reference, open
revision/lifecycle, evidence fingerprint, disposition, and server-derived
review-intent fingerprint. Exact replay returns the same descriptor with zero
writes. Review results do not reuse the fact result's case arm.

Results never expose database IDs, source/object UUIDs, configuration
generations, observation revisions, paths, locators, configuration documents,
provider responses, timestamps, policies, confirmations, or deletion material.
An exact replay returns the same redacted descriptor and performs zero writes;
it does not need a caller-visible `replayed` state.

## Checkpoints

1. **P3-06c.1 (complete locally):** pure journal result contract plus locked database-only case and
   evidence persistence;
2. **P3-06c.2 (complete locally):** detached local-mount stat authority, composer, and finalizer;
3. **P3-06c.3 (complete locally):** separate immutable reviewed-intent persistence; and
4. P3-06d supplies the separately authorized reversible quarantine transition
   without widening P3-06c's fact/review authority.

## Consequences

- A caller cannot turn a syntactically valid fact name into trusted evidence.
- Database facts are deterministic and serialized per binding.
- Filesystem or future provider latency cannot hold SQL locks open.
- One lifelong case retains exact replayable evidence without mutating source or
  catalogue state.
- Scan omission remains honest about the proof the schema can actually retain.
- Human review history remains separate from machine classification and from
  later quarantine authority.

## Rejected alternatives

- **Accept a complete evidence document from the caller:** canonical shape is
  not truth and would make fact kind caller-selectable.
- **Run provider stat inside the journal transaction:** remote, 9p, FUSE, or
  filesystem latency would make database locks an execution lease.
- **Persist scan omission without scan identity:** an untraceable omission is
  not durable evidence.
- **Record facts for a missing object row:** without the object generation and
  observation anchor the v10 evidence relation cannot authenticate the claim.
- **Treat quarantined bindings as ordinary current inputs:** quarantine is a
  later exact lifecycle state, not another opportunity to append current facts.
- **Write a review and quarantine in one method:** intent, policy,
  confirmation, and transition must remain independently auditable.
