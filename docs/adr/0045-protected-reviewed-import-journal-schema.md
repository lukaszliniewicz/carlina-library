# ADR-0045: Append the reviewed-import journal schema before adding its writer

- **Status:** Accepted; the journal it was made for is removed (ADR-0196), the tables stay
- **Date:** 2026-08-26
- **Plan:** P3-05b.1
- **Depends on:** ADR-0026, ADR-0027, ADR-0033, ADR-0035, ADR-0037,
  ADR-0041, ADR-0042, ADR-0044

## Context

ADR-0044 defines a bounded, path-free human review intent but deliberately
grants no persistence or import authority. A durable review must later bind that
intent to the exact completed scan, source generation, selected observation
revisions, and immutable analysis evidence that the server re-proved. Reusing
the intent fingerprint as the durable identity would be wrong: the same human
choice may legitimately be reviewed again after a new scan or changed evidence.

The source-boundary migration is already a restart-safe explicit maintenance
state machine. Adding a journal writer and its transaction/locking protocol in
the same checkpoint would combine two independently subtle write boundaries and
make real-engine migration evidence harder to isolate.

## Decision

### Advance the explicit source boundary to schema v7

The confirmed `wp free-library source-schema apply --yes` command appends two
empty InnoDB tables after the exact thirteen-table v6 predecessor:

1. `source_import_reviews`, the immutable review header; and
2. logical `source_import_review_entries`, stored physically as
   `source_import_entries` so every table name remains at most 64 bytes with the
   supported 26-byte WordPress prefix.

The header records a generated review UUID, the reusable intent fingerprint, a
unique server-derived snapshot fingerprint, exact scan/source-generation and
analysis-policy authority, lifecycle/revision, bounded entry count, actor, and
timestamps. Its indexes provide unique review and snapshot identity plus bounded
scan, intent, lifecycle, and source-generation lookup.

Each entry records its one-based ordinal and the exact protected scan-entry,
source-object observation, analysis, evidence, disposition, strategy, and
entry-snapshot facts. Unique review/ordinal, review/entry, and review/analysis
indexes prevent ambiguous membership. No foreign key, path, locator, display
name, media label, content digest, duplicate counterpart, catalogue item, item
version, binding, blob, or job authority is added.

`intent_fingerprint` is deliberately not unique. A later journal may accept the
same reviewed intent against different current evidence. The unique
`snapshot_fingerprint` will own exact replay after the server derives the full
authority snapshot.

### Preserve exact predecessor and crash semantics

Schema descriptors and DDL for v1 through v6 remain addressable and unchanged.
The migration advances the exact v6 ready marker to v7 initializing before any
v7 DDL. A v7 initializing marker may resume only:

- an exact v6 surface with both review tables absent;
- that surface plus the exact empty review header and a missing entry table;
- the complete exact v7 surface while both review tables remain empty; or
- a fresh ordered prefix of exact empty v7 tables.

Existing v3 scan-entry, v5 spool, and v6 analysis interruption paths remain
available, but their old invariants are not loosened. In particular, a v6
initializing marker cannot legitimize populated then-new analysis tables, and a
v6 ready marker cannot legitimize v7 DDL that appeared before the durable v7
initializing transition. A populated predecessor is accepted only when its
matching ready marker proves that its writer had authority.

Entry-only or otherwise non-prefix tables, nonempty new tables during
initialization, altered declarations, unknown tables, unavailable probes, and a
v7 ready marker beside drift are repair-required. They never authorize guessed
DDL, data deletion, marker demotion, or marker advancement. Final readiness
requires exact schema inspection, proof that both new tables are empty, raw
marker compare-and-swap to v7 ready, and exact readback.

Inspection recognizes a source-boundary table only through the exact canonical
physical-to-logical map. An unknown physical suffix is reported directly as an
extra table and may not alias a logical relation merely because its suffix has
the same text. In particular, the valid shortened `source_import_entries` table
beside a stray long-form `source_import_review_entries` table is partial drift,
not v7 readiness, and explicit apply remains write-free.

Preflight, verify, unconfirmed apply, ordinary activation/update/bootstrap/GET,
and all application transports remain write-free. Every passive source service
now fails closed unless it receives exact verified schema-v7 evidence.

### Keep the journal writer separate

P3-05b.1 adds no journal service, row writer, runtime construction, route,
browser or MCP command, policy decision, source-byte access, catalogue/item or
version mutation, binding, blob allocation, durable job, import application, or
reconciliation. P3-05b.2 owns the protected transport-free journal and its
server-derived snapshots, lock/transaction order, exact replay, staleness, and
redacted results.

## Consequences

- The database can be migrated and rehearsed independently of the later
  stateful journal implementation.
- Existing v6 installations require the explicit confirmed schema maintenance
  command before passive source services accept the new plugin's schema proof.
  This does not alter current production behavior because these services remain
  unconstructed by normal runtime.
- Review intent remains reusable while a future server-derived snapshot owns
  exact durable replay.
- P3-05c still owns separately confirmed application to an existing item and
  version, managed copy before direct binding, and every catalogue/storage
  mutation. P3-05d and P3-06 retain reconciliation and missing/deletion policy;
  P3-07 retains worker execution.
