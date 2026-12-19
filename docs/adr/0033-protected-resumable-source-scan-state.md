# ADR-0033: Persist protected resumable source-scan state separately from jobs and imports

**Status:** Accepted\
**Date:** 2026-08-25\
**Target:** Phase 3 P3-04a\
**Builds on:** ADR-0007, ADR-0025 through ADR-0032

## Context

The local-mount connector can safely stat and open one exact generation-bound
source-object reference, but deliberately does not enumerate. Its discovery
sentinel exists because the schema-v1 cursor envelope can carry only a bounded
opaque reference and fingerprint; it cannot safely contain a recursive
directory stack. `catalogue_sources.cursor_ref` has no writer or backing state,
and the durable-job checkpoint contract expressly forbids filesystem paths,
provider locators, and user content.

P3-04 must produce a resumable dry-run inventory that remains meaningful after
a worker retry and can later support explicit review. Treating a job checkpoint
as the inventory would couple durable execution to product state. Storing a raw
relative path in the job cursor would disclose protected source state, while a
self-contained traversal stack can exceed the 191-byte opaque-ID boundary.
Updating only the source row would also collapse concurrent or historical scans
into one mutable cursor and provide no exact scan-to-observation membership.

The first connector exposed another persistence mismatch before any writer was
added. ADR-0031 accepts exact UTF-8 root-relative locators through 4,096 bytes
and components through 255 bytes, while schema v2 stores `locator_ref` and
`display_name` in 191-character columns. Truncation, lossy normalization, or
replacing the locator with an irreversible hash would make later stat/read
impossible or bind delivery to different bytes.

## Decision

### Advance the explicit source schema to version 3

Schema v3 remains owned exclusively by the existing explicit source-schema
maintenance lifecycle. It preserves addressable schema-v1 and schema-v2 shapes
as exact upgrade preimages and adds no activation, update, bootstrap, GET, REST,
MCP, or setup writer. A fresh install and an exact v1 or v2 preimage may move to
v3 only through confirmed `wp free-library source-schema apply --yes`, the same
zero-wait per-site advisory lock, an exact `initializing` marker checkpoint,
complete current DDL, independent table/column/index/engine verification, and
exact marker compare-and-swap/readback.

Schema v3 has nine per-site InnoDB tables. It retains the seven v2 tables,
changes two protected `source_objects` columns, and adds two initially empty
stores:

- `locator_ref` becomes `VARBINARY(4096)` and `display_name` becomes
  `VARBINARY(764)`. Neither raw value is indexed. The display-name width
  preserves the full byte capacity of the v2 `VARCHAR(191)` under utf8mb4, so
  an explicit upgrade cannot truncate existing data. Future local-mount writes
  remain limited by the connector contract to 255 bytes. Binary columns
  preserve exact validated bytes without collation folding or normalization;
  connector contracts still decide whether a value is valid UTF-8.
- `source_scan_sessions` owns one protected scan identity, exact source and
  configuration generation, traversal contract/policy fingerprint, finite
  lifecycle and revision, canonical private cursor state and fingerprint,
  bounded aggregate counts, actors, and timestamps.
- `source_scan_entries` binds one session to one source object and the exact
  observation revision/evidence fingerprint seen by that session. It is a
  stable membership and review precondition, not a catalogue relation or a
  historical copy of source metadata.

The scan tables deliberately use internal numeric relations without database
foreign keys, matching the existing source boundary. Exact service-level reads,
writes, compare-and-swap predicates, and postcondition rereads remain required
before the tables acquire a writer.

### Keep traversal state private and server-owned

`scan_ref` is a bounded opaque reference; `scan_fingerprint` is its SHA-256 and
the unique external ownership key. The session's canonical `cursor_state` may
contain protected root-relative traversal frames because it never crosses a job
payload, checkpoint, result, public response, generic diagnostic, runtime
inventory, or log. Only a future transport-free scan-session service may encode,
decode, fingerprint, and mutate it.

The source-discovery job's bounded `scan_id` identifies this server-side
session. Its cursor pair is a redacted revision locator, never a directory path,
provider response, or serialized traversal stack. Job leases still own worker
execution; the scan session owns durable inventory progress. Neither one grants
the other authority merely by existing.

### Define inventory as observation, not a filesystem snapshot

A scan is a bounded, best-effort traversal of a mutable external source. It
must never claim a transactional filesystem snapshot. Every page will use a
versioned deterministic ordering and exact source generation, then checkpoint
its observation writes and cursor advance as one service-owned database unit.
A changed, replaced, missing, unreadable, symlinked, or unsupported entry becomes
a finite finding or retry condition. One entry may not crash the whole scan.

Only a completed session can later participate in reconciliation. Even then,
absence is evidence for review, never authority to delete a catalogue item,
binding, managed blob, or remote original. P3-06 owns missing/deleted-source
policy.

`source_scan_entries` records the exact source-object observation revision used
by the scan. If the current observation revision no longer matches, a later
review/import must fail stale and request a refresh; the membership table does
not duplicate user-facing metadata. This keeps review stable without creating
an unbounded observation-history store in P3-04a.

### Separate the remaining P3-04 checkpoints

P3-04a owns only this ADR and schema-v3 persistence. It adds no scan session,
source object, membership, cursor, job, route, hook, filesystem read, or runtime
composition.

Later P3-04 checkpoints must remain separate:

1. A transport-free scan-session and observation store will define exact
   lifecycle, revision, canonical cursor, transaction, source-generation,
   idempotency, and stale-review behavior.
2. Detached local-mount discovery will add deterministic bounded enumeration
   behind ADR-0031 containment without registering a production handler.
3. Bounded observation/analysis will own media-type evidence, incremental
   hashing budgets, metadata extraction status, and duplicate candidates.
   MIME is evidence, not authorization. Archive extraction is forbidden during
   discovery; later inspection needs its own entry/count/size/ratio/depth/time
   limits.
4. A protected review projection must explicitly decide which filenames and
   metadata may reach an administrator. No browser payload is implied by these
   private tables.

P3-05 alone creates reviewed catalogue/import/reconciliation intent, items,
item versions, managed blobs, or asset bindings. P3-07 alone registers handlers
and executes them through WP-Cron or CLI. Existing purpose-built queues remain
authoritative until separately migrated.

### Preserve connector identity conservatively

Local-mount identity remains the exact source-scoped locator fingerprint. A
rename is a new external identity unless a later connector-specific decision
proves a portable stable identifier. Device/inode values are transient race
evidence and must not be promoted into durable cross-restart identity.

Invalid UTF-8, over-limit, or otherwise unrepresentable names must produce
bounded counts/findings and must not abort sibling traversal or enter public
diagnostics. They are not normalized, truncated, or imported.

## Verification requirements

- Addressable v1, v2, and v3 descriptors and SQL remain exact; unsupported
  versions fail closed.
- Preflight, unconfirmed apply, verify, activation, update, bootstrap, and GET
  remain write-free.
- Fresh v3, exact v1-to-v3, exact v2-to-v3, already-ready v3, and interrupted
  v3-initializing recovery are exercised against real MySQL and MariaDB.
- Exact table, column order/type/null/default, index, and InnoDB verification
  covers all nine tables, the 4,096/764-byte binary columns, a populated v2
  764-byte Unicode display-name upgrade sentinel, and both new stores.
- Malformed markers, mismatched predecessor schemas, ambiguous DDL, failed
  verification, and failed marker readback retain `initializing` or fail closed;
  they never claim readiness.
- Packaging, source-derived runtime inventory, and bootstrap contracts prove
  there is no scan writer, handler, connector enumeration, route, or hook.
- Later session/store tests must prove exact generation and revision CAS,
  bounded cursor encoding, transaction rollback, crash resume, stale review,
  concurrent sessions, and absence-without-delete semantics before a writer is
  composed.

## Consequences

The source boundary gains the durable shape required for resumable inventory
without pretending that a job checkpoint or source row is an inventory. Exact
locators accepted by the connector become persistable and recoverable for later
stat/read. The cost is an explicit schema migration and two empty tables before
enumeration begins; this is preferable to shipping a scanner whose cursor,
review identity, or delivery locator cannot be represented correctly.

Binary protected locator/display columns require every future projection to
perform its own encoding and authorization. That is intentional: database
collation is not a filesystem identity policy.

## Rejected alternatives

- **Put the traversal stack in the durable-job checkpoint:** job documents
  forbid raw locators and are execution audit state, not product inventory.
- **Use `catalogue_sources.cursor_ref` as the entire session:** one bounded row
  cannot own private frames, concurrent/reviewable scans, or stable membership.
- **Persist a relative path directly as the opaque cursor:** it leaks protected
  source state and cannot encode recursive traversal safely.
- **Reduce every locator to 191 bytes:** valid existing connector references
  would become unscannable for an incidental database limit.
- **Store only a hash of a long locator:** the connector needs the exact locator
  to stat and open the external object.
- **Use inode/device as rename identity:** it is not portable or stable across
  mounts, restore, provider transports, and filesystem reuse.
- **Create catalogue records during discovery:** observation never transfers
  ownership or grants import authority.
