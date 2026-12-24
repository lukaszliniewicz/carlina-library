# ADR-0047: Apply reviewed imports through a durable staged operation

- **Status:** Superseded by ADR-0196
- **Date:** 2026-08-27
- **Plan:** P3-05c
- **Depends on:** ADR-0025, ADR-0027, ADR-0032, ADR-0043, ADR-0044,
  ADR-0045, ADR-0046

## Context

ADR-0046 authenticates a bounded reviewed snapshot, but deliberately grants no
catalogue, storage, or binding authority. Applying one reviewed entry must also
prove a currently writable existing item/version, a current explicit principal,
storage readiness, binding uniqueness, and the selected strategy. A managed
copy crosses database and filesystem boundaries, so it cannot truthfully be one
SQL transaction.

The current v7 source schema can represent a managed blob and the final active
item-version binding, but it cannot record that a particular reviewed entry was
prepared, copied, rebound, applied, or interrupted. The blob store's own
idempotency does not identify the review, target, actor, strategy, or recovery
state. Without a separate application record, a crash after blob publication
but before binding would be indistinguishable from an unrelated unreferenced
blob and P3-05d would have no known import to reconcile.

Existing catalogue-source `open_read()` is a delivery-only primitive. It
requires an already authorized item/binding access context and must not be used
to fabricate pre-import authority. The local analyzer's protected byte target
is analysis-specific and likewise is not an importer. Legacy item/media writers
remain production compatibility authorities and must not be reinterpreted as
the new source-boundary writer.

## Decision

### Apply one reviewed entry to one existing version

One application intent targets exactly one eligible entry from one immutable
review and one explicitly existing item/version. It binds:

- the opaque review reference and exact review revision;
- one selected entry fingerprint;
- positive target item and item-version identifiers;
- exactly `copy_to_managed_blob` or `bind_source_object`;
- a server-configured blob-store alias only for a managed copy; and
- the explicit positive WordPress-user actor.

The path-free schema-v1 intent receives a domain-separated canonical
fingerprint. Callers cannot provide that fingerprint or inject a source,
source-object, analysis, path, locator, UUID, raw store reference, media claim,
digest, policy decision, confirmation secret, binding, blob, job, timestamp, or
catalogue mutation. A review containing many entries therefore produces many
independently confirmed application operations rather than a target-map batch.

Both strategies remain part of the stable intent vocabulary because ADR-0044
already records the reviewer choice. The first executable application supports
only `copy_to_managed_blob`. `bind_source_object` receives a finite unsupported
outcome until its separate checkpoint proves connector delivery durability,
source retention, and binding behavior without a managed copy.

### Add a durable application record before byte work

Schema v8 appends the logical protected `source_import_applications` store using
the singular physical suffix `source_import_application`, which keeps the
longest supported WordPress prefix within MySQL's 64-byte identifier limit. One
record owns the
unique canonical application fingerprint, opaque application reference,
review/entry relation, target item/version, strategy and server-derived store
identity, actor, lifecycle/revision, known managed blob when present, final
binding when present, bounded failure/recovery state, and exact timestamps.

The schema must not persist a path, locator, credential, source secret,
confirmation plaintext, raw lease token, content bytes, bibliographic metadata,
visibility choice, or duplicate counterpart. Exact v1-v7 shapes remain upgrade
preimages, and the v8 table may be added only through the existing explicit
preflight/apply/verify source-schema maintenance boundary. Runtime bootstrap,
ordinary activation/update, GET, and inspection remain DDL-free.

An application is not an import job. P3-05c owns the durable state machine and
trusted handler composition; P3-07 alone registers and supervises executable
workers, attempts, leases, process kill deadlines, and retry scheduling.

### Require current explicit-principal authority

Review authorship is historical intent, not continuing write permission. Before
any application checkpoint or byte/store mutation, the service must obtain an
exact current `catalogue.import.apply` decision for the explicit WordPress-user
principal and exact existing item/version subject. The decision must bind its
operation, principal, subject, authority, and non-reversible fingerprint.

The service must reject actor mismatch at an authenticated transport boundary
and must not use ambient current-user helpers inside a background handler.
LMS-owned or legacy-owned projections, incompatible or unavailable LMS
authority, ambiguous ownership markers, missing targets, and malformed policy
decisions fail closed. Linked but Library-owned items retain their established
classification. This new operation must not weaken or alias the existing
content-read/download policy path.

### Use a staged copy-before-binding lifecycle

Managed-copy application uses one site-scoped advisory lock derived from the
canonical application identity and this order:

1. transaction A reproves the authenticated review, selected entry, source,
   object, and analysis in their established order;
2. it then locks and reproves the target item, target version, application row,
   and current binding, and persists an exact prepared checkpoint;
3. after commit, a trusted import reader performs bounded source-byte work and
   calls the blob store outside the application SQL transaction;
4. transaction B repeats current review/source/analysis and target/policy/
   binding proof, verifies the exact available managed blob, creates the active
   managed-blob binding, reads it back, and terminalizes the application; and
5. an interrupted state retains the known blob/application relation for exact
   resume or P3-05d reconciliation.

The blob store requires a declared raw SHA-256 before `put()`, so the first
local implementation performs a bounded two-pass read: prehash with full
identity reproof, then reopen/reprove and stream the exact bytes to the store.
Raw SHA-256 is storage-integrity input only; it is never catalogue duplicate
authority and must not be projected through a transport.

No application transaction may remain open across source I/O or blob-store
filesystem/database work. A different existing binding conflicts. An exact
already applied result replays only after complete readback proof. A known blob
published before binding is not silently deleted or treated as orphaned;
P3-05d may reconcile the known application, while P3-06 remains the only owner
of deletion and reference-audit policy.

### Add a separate trusted import reader

P3-05c introduces a require-only trusted import-read target/reader rather than
fabricating a delivery access context. It accepts only server-derived protected
authority, reproves source generation, object observation revision, locator and
descriptor identity, size/stat evidence, and the supported source type, and
never returns a path, locator, handle, credential, or digest through REST, MCP,
job payloads/checkpoints, logs, or diagnostics.

The first implementation is `local_mount` to `local_private`. WebDAV and
Nextcloud remain first-class planned source/upload configurations, but their
import reader must be connector-owned and separately prove authentication,
remote identity/version, bounded streaming, retry, and trash-independent read
semantics. It must never scan or open Nextcloud's raw data directory.

Because native PHP filesystem calls can block inside the kernel, the reader's
cooperative budget is not a hard timeout. P3-07 must externally supervise the
source-byte handler with a kill deadline before runtime registration,
especially for 9p/FUSE-backed mounts.

### Preserve legacy production behavior

P3-05c does not mutate legacy `item_versions.source_type`, `source_value`,
readiness/provider flags, item metadata, ownership, visibility, activity, LMS
lineage, localization, Reader routes, or current delivery selection. It does
not create bibliographic items or versions. Binding-backed delivery migration
requires its own parity checkpoint after the application writer is proven.

## Checkpoints

1. **P3-05c.1:** pure path-free single-entry application-intent contract;
2. **P3-05c.2:** explicit schema-v8 application persistence foundation;
3. **P3-05c.3:** protected prepare/inspect/resume journal with exact target and
   explicit-principal policy proof, but no byte work, subdivided into:
   - **c.3a:** pure policy-decision validation and server-only blob-store
     alias/identity resolution;
   - **c.3b:** trusted selected-review-entry authority loading without a
     transport-safe projection;
   - **c.3c:** prepared-state journal, exact target/LMS/binding proof, and
     replay; and
   - **c.3d:** database, fault, compatibility, redaction, and audit evidence;
4. **P3-05c.4:** trusted local managed-copy composition, still unregistered by
   runtime, subdivided into:
   - **c.4a.1:** compatibility-preserving canonical binding contract shared by
     the resolver and future writer;
   - **c.4a.2:** application lifecycle and binding-finalization authority,
     subdivided into:
     - **c.4a.2a:** server-only managed-blob store relation derived by the
       validated registry; and
     - **c.4a.2b:** application lifecycle CAS and atomic binding finalization;
   - **c.4b:** import-only local-mount reader with two-pass identity/integrity
     proof; and
   - **c.4c:** handler composition across journal, reader, and blob store;
5. **P3-05c.5:** packaged MySQL/MariaDB, private-volume, read-only-source,
   crash/replay, LMS/host compatibility, and independent audit evidence; and
6. **P3-05c.6:** direct source-object binding only after its separate retention
   and delivery-durability proof.

Implementation status on 2026-08-28: c.3a through c.5 are complete locally.
The packaged plugin now rehearses the prepared-only journal on pinned MySQL
8.0.45 and MariaDB 10.11.18 after explicit schema-v8 application. The evidence
covers fresh preparation, exact replay, inspection and resume, standalone and
linked LMS authority, actor privacy, binding and policy failures, preservation
of a caller-owned transaction, transport redaction, and zero blob-byte calls.
The rehearsal also caught and fixed a real-WPDB boundary: validated decimal
strings from database integer columns are normalized to integers before exact
row/replay comparison. This evidence does not claim source-byte copy,
private-volume or read-only-source operation, crash recovery during byte work,
or live host gateway composition; those remain c.4 and c.5. P3-05c.4a.1 is
complete locally: one pure contract now owns exact source-object/managed-blob
binding material, driver-independent integer normalization, reference
validation, and the compatibility-preserved legacy-v1 canonical JSON hash. Its
declared contract domain is deliberately not serialized into that historical
hash; rotating fingerprints requires a later explicit algorithm discriminator
and migration. The existing resolver consumes this contract without changing
its output or gaining a writer. P3-05c.4a.2a is also complete: the registry
derives the exact managed-blob `store_ref_fingerprint` from its already
validated raw store ID for trusted in-process relation proof only. It still
projects no raw store identity, and the derived hash is forbidden from
transports, durable commands or checkpoints, logs, and diagnostics. It adds no
writer, blob operation, transition, or runtime construction. P3-05c.4a.2b is
also complete locally. The journal now accepts only three exact trusted
commands, performs prepared→copying→blob-ready→applied CAS, authenticates
the application-specific managed-blob idempotency relation, and creates and
reads back the canonical binding in the same transaction as terminalization.
Every transition freshly reproves the actor, complete review/source/analysis
authority, target/LMS classification, explicit-principal policy, and configured
store identity. It performs no source or provider byte call and remains
unconstructed by runtime. P3-05c.4b is also complete locally. Its separate
require-only local reader performs a full bounded prehash and a fresh reproved
consumer pass from protected scan/entry authority, exposes no path or
application idempotency, and accepts only an exact byte-count/raw-integrity
acknowledgement. In-process privileged receipts are capped at eight and expire
after five monotonic minutes. The callback result is not projected; c.4c captures
and validates the blob-store result before acknowledging the stream.
P3-05c.4c is complete locally. Its require-only handler advances the exact
application lifecycle, performs prehash, reloads all protected authority
immediately before `put()`, and uses only the canonical application fingerprint
as provider idempotency. It never holds SQL across source or provider I/O and
requires provider stat before blob-ready checkpoint and again before binding.
Exact reader success without consumer invocation fails closed. A published blob
survives trailing reader failure, lost caller result, and later authority drift
as a redacted recovery fact. Drift recovery receives only an opaque stat-only
probe, never the mutable store, and therefore cannot read source bytes, put/read/
delete provider bytes, advance the journal, or create a binding. P3-05c.5 is
also complete locally. Its opt-in packaged rehearsal applies and verifies
schema v8 on pinned MySQL 8.0.45 and MariaDB 10.11.18, then executes the real
reader, local-private store, journal, registry, and handler in the pinned Debian
WordPress image as UID/GID 33. `/proc/self/mountinfo` proves the authoritative
source bind is read-only and the named owner-only private volume is writable.
The image supplies PDO SQLite/PHP SQLite but no `sqlite3` CLI. Exact terminal
replay creates no duplicate blob or binding; a trailing reader failure after
publication is safely resumed; and deliberately losing the blob-ready caller
checkpoint permits exact durable-blob rediscovery while later source drift
still forbids the journal transition and binding. Real WPDB execution caught
and fixed WordPress `%s` coercion of null application UUID/timestamp and blob
media-type values to empty strings; these nullable fields now use SQL `NULL`
with exact readback. All six sibling host/LMS contract-v1 suites pass
locally, and independent review found no remaining P1/P2 issue after replacing
a weak writability assertion with exact mount-table proof. This is packaged
local evidence, not a live deployment claim. Normal runtime still constructs
and advertises none of this pipeline. P3-05c.6 is active for direct binding's
separate retention and delivery-durability proof.

## Consequences

- P3-05c becomes resumable and auditable rather than a best-effort copy plus
  binding write.
- Managed bytes may exist before a binding without becoming unknowable state.
- Review, permission, storage integrity, catalogue association, worker
  execution, reconciliation, and deletion remain separate authorities.
- The first useful path is narrower—local managed copy only—but it does not
  paint WebDAV/Nextcloud or direct binding into an unsafe compatibility corner.
- Automatic item/version creation still requires a later explicit metadata,
  ownership, visibility, and attribution contract.
