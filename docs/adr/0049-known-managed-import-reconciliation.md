# ADR-0049: Reconcile only application-keyed managed blobs

- **Status:** Superseded by ADR-0196
- **Date:** 2026-08-28
- **Plan:** P3-05d
- **Depends on:** ADR-0025, ADR-0027, ADR-0032, ADR-0046, ADR-0047

## Implementation status

P3-05d.1 through P3-05d.4 are complete locally. The pure
reconciliation contract, journal declaration, and detached stat-only composer
are required by bootstrap and included in the release archive, but normal
runtime never constructs or invokes them. The composer accepts only the
journal's opaque stat probe, performs one exact provider stat outside SQL, and
returns the trusted receipt to the journal; it cannot read a source or acquire
provider write/read/delete authority. No reconciliation handler, route, job, or
runtime registration exists. Source schema v9 already contains the reserved
application recovery fields and index; this decision does not require schema
v10. A dedicated opt-in packaged rehearsal now proves this boundary against
pinned MySQL 8.0.45 and MariaDB 10.11.18 with the real journal, local-private
store, and reconciler in the pinned Debian application image as UID/GID 33.

## Context

A managed-copy application is persisted before source-byte work. Its normal
lifecycle is prepared revision 1, copying revision 2, blob-ready revision 3,
and applied revision 4. The blob store publishes with the canonical application
fingerprint as its provider idempotency key. If execution stops after durable
publication but before the application records or binds that blob, the existing
application journal can identify one exact available application-keyed blob.
That is a known import fact, not an inferred orphan.

The current managed-copy handler can resume while the reviewed source, target,
policy, and store authority remain current. When that authority has drifted, its
protected recovery result can still expose an opaque managed-blob stat probe and
the exact path-free application/blob relation. It deliberately grants no source
read, blob write/delete, lifecycle transition, or binding authority. The
application table reserved `recovery_state` and `reason_code`, but current row
validation accepts only `none` and normal transitions never write those fields.

Without a bounded reconciliation decision, a real published blob may therefore
remain discoverable only during one in-process recovery attempt. Conversely,
treating a missing source or a failed scan as deletion authority would collapse
reconciliation into the still-open P3-06 retention and deletion policy.

## Decision

### Reconcile one exact known application, not storage generally

P3-05d accepts one opaque managed-copy application reference, its exact expected
revision, and the original explicit actor at the protected in-process boundary.
It never enumerates a blob store, scans a source, guesses ownership from names or
paths, or adopts an unkeyed object. Only the existing journal's unique available
blob relation keyed by the canonical application fingerprint is eligible.

Prepared applications have no valid published-blob checkpoint under the
accepted write order. Direct-source applications finalize binding and proof in
one database transaction and therefore have no external blob to reconcile.
Applied managed-copy applications are already terminal. The first executable
reconciliation path is consequently limited to managed-copy revision 2 or 3.

The command and result vocabulary is require-only, transport-free, path-free,
and exact-key validated. Authentication remains out of band and must match the
application's stored actor; an application reference and actor claim are not
permission. Results may project only the established redacted application
descriptor plus finite state/reason values. They never project database IDs,
application fingerprints, aliases, store objects or references, blob identity,
integrity values, source identity, policy material, paths, locators, handles,
credentials, or deletion authority.

### Give the recovery marker one narrow meaning

The existing application columns gain only this finite interpretation:

- `none` requires a null `reason_code` and means no separately reconciled blob
  fact is retained;
- `known_blob` requires exactly `forbidden`, `conflict`, or
  `transient_failure` and means one exact application-keyed available managed
  blob was reproved in the database and by an opaque physical stat probe while
  normal application authority did not permit forward progress.

`known_blob` is evidence for operator-visible recovery and later bounded retry.
It is not a lease, retry schedule, ownership transfer, success state, binding,
delivery credential, cleanup request, or deletion permission. Exact repetition
is a zero-write replay. A different blob, revision, actor, store identity,
application relation, or stored reason conflicts rather than rewriting history.

The reconciliation caller may submit only the exact application/revision and
the server-returned opaque available managed-blob reference after a successful
stat. It may not choose the durable reason. Under the existing per-application
advisory lock and a short transaction, the journal rederives current review,
target, policy, store, application, and blob authority. If normal authority is
current again, reconciliation performs no marker write and reports that the
ordinary managed-copy path must resume. If it remains unavailable in one of the
three accepted ways, the journal records or exactly replays `known_blob` with
the server-derived reason.

### Keep provider I/O outside SQL

The detached reconciler first asks the journal for its existing protected
recovery authority. It closes that short transaction, invokes only the opaque
managed-blob `stat()` operation, validates exact reference and integrity
equality, and then submits the trusted marker receipt. No SQL transaction spans
provider I/O. Stat failure or uncertainty writes nothing.

The marker transaction locks and reproves the application and exact managed
blob, repeats current authority classification, performs a bounded CAS/readback,
and commits before returning. It never calls a source or provider and never
creates a binding. Ordinary successful managed-copy transitions clear a retained
marker back to `none` with a null reason as part of their existing application
CAS; reconciliation itself never finalizes an import.

### Keep execution and destructive policy elsewhere

P3-05d adds no route, browser or MCP command, CLI, Cron hook, durable-job
handler, batch enumerator, runtime construction, source reader, or provider
writer. P3-07 remains the owner of externally supervised execution, bounded
batching, leases, and retry scheduling.

Source omission, source-object disappearance, external replacement, binding
removal, item/version mutation, managed-blob cleanup, reference audit, remote
trash, and every delete/retain consequence remain P3-06 decisions. WebDAV and
Nextcloud reconciliation require their later connector evidence; this slice
does not inspect or mutate either service.

## Checkpoints

1. **P3-05d.1:** pure exact reconciliation request, trusted marker-receipt, and
   redacted result contract; no writer or I/O;
2. **P3-05d.2:** journal-owned `known_blob` CAS/readback, exact replay, dynamic
   authority reproof, and marker clearing on normal forward progress;
3. **P3-05d.3:** detached stat-only managed-copy reconciler with no runtime
   registration; and
4. **P3-05d.4:** focused fault/replay coverage plus packaged MySQL and MariaDB
   evidence against schema v9.

The P3-05d.4 service has no source mount or scan/process scratch state. Its
owner-only private named volume is initialized as UID/GID 33 with mode `0700`,
then the packaged plugin publishes one deterministic real blob before the
fixture freezes provider mutation and read operations. On each engine the
reconciler proves revision-2 and revision-3 marker creation, exact zero-write
replay, restored-authority handoff, ordinary marker clearing, immutable
`blob_ready_at`, actor/revision/blob mismatch refusal, physical-object and
private-root unavailability, and exact stat-reference mismatch. The complete
matrix performs five explicitly accounted stat probes and no reconciliation
`put()`, `open_read()`, or `request_delete()` call. Its generated Compose
project name is checked fail-closed for collisions before any disposable state
or teardown trap exists.

## Consequences

- A published blob interrupted before binding remains a durable, explicit known
  import without being mistaken for an orphan or an applied catalogue asset.
- Recovery cannot silently bypass changed source, target, policy, or store
  authority; restored authority returns control to the ordinary application
  lifecycle.
- The v9 schema and existing application identity remain stable.
- Reconciliation does not grant deletion, cleanup, delivery, or remote-storage
  authority and does not make the source/runtime stack active.

## Rejected alternatives

- **Enumerate storage and infer ownership:** names, paths, timestamps, or hashes
  do not prove one canonical reviewed application relation.
- **Finalize the binding in reconciliation:** the ordinary managed-copy journal
  already owns that transition and its complete current authority proof.
- **Persist the caller's failure reason:** authority classification is a
  server-owned database decision and must be rederived under the final lock.
- **Delete an interrupted blob:** deletion and reference-audit policy remain
  intentionally unresolved in P3-06.
- **Add schema v10:** v9 already reserved the exact finite recovery fields and
  lookup index needed by this bounded state.
