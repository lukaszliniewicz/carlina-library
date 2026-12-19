# ADR-0035: Persist non-reversible source-scan findings

- **Status:** Accepted
- **Date:** 2026-08-25
- **Plan:** P3-04c.1
- **Supersedes:** ADR-0034's provisional schema-v4 direction
- **Supplements:** ADR-0033, ADR-0034

## Context

ADR-0034 made valid source observations atomically resumable, but the schema-v3
membership row requires a source object. A detached enumerator can encounter an
entry which must not become a source object: for example an invalid name, a
symlink, an unsafe locator, or an entry that vanishes during inspection. Storing
the rejected path would violate the source-redaction boundary, while incrementing
only an aggregate counter would leave no exact reviewable evidence.

The schema change must preserve populated schema-v3 scans, remain restart-safe
across MySQL and MariaDB DDL implicit commits, and retain exact v1, v2, and v3
upgrade preimages. It must not introduce enumeration, a connector, a worker, a
transport, or catalogue/import authority.

## Decision

### Extend the existing membership table

Schema v4 retains the same nine source-boundary tables and changes only
`source_scan_entries`:

```text
id                                      BIGINT UNSIGNED NOT NULL
scan_id                                 BIGINT UNSIGNED NOT NULL
entry_fingerprint                       CHAR(64) NOT NULL
source_object_id                        BIGINT UNSIGNED NULL
source_object_observation_revision      BIGINT UNSIGNED NULL
entry_state                             VARCHAR(24) NOT NULL
evidence_fingerprint                    CHAR(64) NOT NULL
reason_code                             VARCHAR(64) NULL
created_at                              DATETIME NOT NULL

UNIQUE scan_object (scan_id, source_object_id)
UNIQUE scan_entry  (scan_id, entry_fingerprint)
KEY    object_scan (source_object_id, scan_id)
```

The existing `scan_object` index remains. MySQL and MariaDB permit multiple
nulls in a unique index, so it continues to protect observation membership while
`scan_entry` supplies the universal per-session identity. Removing an index via
WordPress `dbDelta()` is not a sufficiently portable invariant. Database
`CHECK` constraints are also not used; the protected store and exact migration
verification own the row-shape proof.

There are exactly two durable row forms:

- an observation has `entry_state=observed`, both positive object fields, a
  null reason, and an entry fingerprint derived from the stable object UUID;
- a finding has `entry_state=finding`, both object fields null, one finite
  reason, and a non-reversible encountered-entry fingerprint.

Every mixed form is invalid. An observed-entry fingerprint is exactly
`sha256("free-library/source-scan-entry/v1\0" + object_uuid)`, emitted as 64
lowercase hexadecimal characters. A future finding writer must similarly hash
a versioned, domain-separated document containing
the exact source UUID, source-configuration generation, and encountered
root-relative byte sequence. Those bytes are an in-memory fingerprint input
only and may never be persisted, returned, logged, or included in a durable-job
document.

P3-04c.1 reserves this exact discovery/containment finding vocabulary:

```text
invalid_utf8
locator_too_long
component_too_long
unsafe_locator
symlink
not_regular_file
unreadable
vanished
```

A finding evidence fingerprint will additionally cover its exact reason and
enumeration-evidence contract version. MIME, hash, metadata, and duplicate
analysis remain P3-04d and cannot be smuggled into these reasons.

### Upgrade populated v3 state explicitly

Exact v1, v2, and v3 descriptors remain addressable preimages. Version 4 is the
only current readiness target. The existing confirmed maintenance command and
per-site advisory lock remain the sole write owner.

An exact v1 or v2 predecessor may create the current table shape through the
ordinary explicit DDL path because neither predecessor contains scan rows. An
exact populated v3 predecessor uses a data-preserving staged transition:

1. exact-CAS its ready or initializing marker to v4 `initializing`;
2. make both object columns nullable and add a nullable
   `entry_fingerprint`;
3. in bounded primary-key order, join every membership to its existing source
   object, require the exact v3 observation form, derive the expected object-
   UUID fingerprint, compare-and-set only a null fingerprint, and reread it;
4. refuse promotion while a row is malformed, lacks its object, has a
   conflicting fingerprint, or remains unbackfilled;
5. add the exact `scan_entry` index and make `entry_fingerprint` non-null;
6. independently verify the complete schema-v4 columns, nullability, index
   order/uniqueness, engine, and migrated-row postconditions before exact-CASing
   the marker to v4 `ready`.

DDL may commit between stages. For a populated v3-to-v4 transition, inspection
therefore recognizes only these finite resumable scan-entry surfaces under a v4
initializing marker:

```text
exact_v3
v4_backfill_pending
v4_index_pending
exact_v4
```

Any other partial surface is `unsafe_or_unknown_partial`, remains repair-
required, and receives no guessed repair. Ambiguous writes are accepted only by
exact postcondition readback. Ordinary preflight and verify remain read-only;
ordinary activation, bootstrap, update, GET, REST, MCP, and UI paths remain
write-free.

The finite stages above are resumable only when the post-lock marker was already
exact v4 `initializing`. This does not remove the pre-existing fresh-schema DDL
crash path: a genuinely new apply may retain its exact v4 initializing marker
with an ordered prefix of independently verified current tables followed only
by missing tables, and explicit apply may complete those declarations only
after proving every present prefix table is empty. Query uncertainty, any row,
a non-prefix mixture, or a partial table keeps the surface repair-required. A v4
`ready` marker beside any non-ready current schema is instead post-ready drift,
not interrupted-migration evidence. Explicit apply must report repair-required
without demoting the marker, issuing DDL, recreating a table, or writing rows.

### Preserve the P3-04b observation boundary

`Free_Library_Source_Scan_Store` now requires exact schema-v4 readiness and
writes the deterministic observed-entry fingerprint with each membership. Its
insert, replay, commit-postcondition, membership projection, and review proof
must all validate that fingerprint against the joined object UUID and reject
mixed or finding rows. It still accepts no findings and does not enumerate a
source.

Other protected source services change only their exact source-schema readiness
version from 3 to 4. Their tables, commands, policies, and runtime composition
do not change.

## Verification requirements

- exact v1, v2, v3, and v4 descriptors, with byte-stable predecessor shapes;
- zero-write unconfirmed apply, preflight, verify, bootstrap, and ordinary read;
- populated valid v3 backfill with exact fingerprint and retained scan review;
- malformed, missing-object, mixed, duplicate, conflicting, or unknown partial
  state retains `initializing` or reports repair-required without promotion;
- interruption after each known stage resumes only through its exact
  postcondition;
- exact v4 column order/nullability, both unique indexes, secondary index, and
  InnoDB verification;
- duplicate per-session entry identity is rejected while distinct finding rows
  with null object fields remain representable;
- P3-04b create/page/replay/completion/current-stale review behavior remains
  unchanged except for the new exact observed-entry identity;
- disposable MySQL and MariaDB rehearsals cover populated v3, direct v2, actual
  backfill-pending and index-pending interruption/resume, index/null semantics,
  and absence of path-bearing output.

## Consequences

The source boundary can represent a rejected entry without inventing a source
object or retaining its name. Existing schema-v3 observations remain meaningful
after an explicit migration. P3-04c.2 may now add detached bounded local-mount
enumeration and a protected finding writer, but this decision itself adds
neither. Reviewed import remains P3-05, missing/deletion policy P3-06, and worker
execution P3-07.
