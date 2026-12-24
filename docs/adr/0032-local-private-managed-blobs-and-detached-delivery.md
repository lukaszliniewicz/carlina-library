# ADR-0032: Own local private blobs separately from detached delivery

**Status:** Superseded by ADR-0196\
**Date:** 2026-08-25\
**Target:** Phase 3 P3-03\
**Builds on:** ADR-0007, ADR-0025, ADR-0026, ADR-0027, and ADR-0031

## Context

The schema-v2 source boundary can persist Library-owned managed blobs and bind
one catalogue item version to one source object or managed blob. The existing
binding resolver can prove that association without evaluating policy or
opening bytes. No concrete blob store or delivery service yet implements the
passive P3-01 interfaces.

Existing production media predates this boundary. `item_versions`,
`Free_Library_Local_Storage`, WordPress attachments, Drive/encrypted objects,
Reader/download controllers, media capabilities, and LMS authoring/projection
contracts remain mature compatibility authorities. Reusing or switching them
inside the first managed-store implementation would combine storage ownership,
policy migration, route behavior, and provider compatibility in one unsafe
change.

Local managed bytes also cross a database/filesystem atomicity gap. PHP and
InnoDB do not share a transaction coordinator, and portable PHP cannot provide
kernel-enforced no-symlink path opens or a crash-durable directory `fsync`.
The implementation must make incomplete work observable and retryable rather
than claim impossible atomicity.

## Decision

### Implement a detached `local_private` store

`Free_Library_Local_Private_Blob_Store` implements the existing blob-store
interface. It is constructed only by a trusted internal composition point from:

- a WordPress-compatible database port and exact site table prefix;
- an injected read-only schema-v2 verifier;
- a stable server-only store identifier matching
  `^[a-z][a-z0-9_-]{0,62}$` and a bounded display label;
- an absolute POSIX private root plus at least one absolute public/web root;
- a configured maximum blob size from 1 byte through 2 GiB; and
- injectable UUID, clock, temporary-token, and native-filesystem ports.

Construction validates only lexical/dependency shape and performs no database
or filesystem work. Normal bootstrap may require the class but never constructs
it, reads configuration, or probes a path.

The private root is server configuration, not an option or browser field. At
use time it must already exist, be readable and writable, be a directory other
than `/`, expose no permissions to group or “other” users, and have no symlink
in any root component. Every configured public root is canonicalized independently.
The private and public roots may not equal, contain, or be contained by each
other. PHP's stat and realpath caches are cleared for the exact path before each
security probe. The store may create only its own fixed `objects`, `tmp`, and
two-level fingerprint-shard directories beneath the accepted root, using
private modes and post-create identity checks. Generated `objects`, shard, and
temporary components are freshly re-walked before publish/stat/open and checked
again after publication/read. These path checks do not make PHP path syscalls
race-free: the private root must be an exclusive deployment mount not writable
by another process identity. A later native `openat2` boundary may strengthen
deployments with a hostile same-owner writer.

The descriptor exposes only schema version, store ID/kind, label, capabilities,
and finite readiness. It never returns the private/public roots, physical
object key, database relation, exception, or filesystem metadata. The first
capabilities are exactly `put`, `stat`, and `read`; deletion is not advertised.

### Use the existing schema-v2 ownership key

No schema change is required. `managed_blobs` already owns the opaque store and
object references, their fingerprints, immutable integrity/size/media facts,
lifecycle/revision, actors, and timestamps. Its unique
`(store_ref_fingerprint, object_ref_fingerprint)` index is the put-idempotency
boundary.

For one exact schema-v1 put request:

- `content_handle` is a caller-owned readable stream positioned at the first
  byte to import; the store never closes it;
- `size_bytes` is a positive integer no greater than the configured maximum;
- `integrity` is exactly lowercase SHA-256;
- `media_type` is null or one bounded parameter-free ASCII media type; and
- `idempotency_fingerprint` is lowercase SHA-256 supplied by the owning
  application command.

`store_ref` is the injected store ID and its fingerprint is SHA-256 of the
exact ID. `object_ref` is `put-v1-<idempotency_fingerprint>` and its fingerprint
is the idempotency fingerprint. The physical object location is generated only
from that fingerprint as `objects/aa/bb/<fingerprint>.blob`; neither durable
opaque reference is a host path. A retry is accepted only when the stored row,
physical bytes, size, media type, store identity, object identity, and integrity
all match exactly. Reusing an idempotency fingerprint for different intent is a
conflict.

### Expose the filesystem/database gap as lifecycle

The first store owns only `pending → available | quarantined`. P3-06 owns
deleting/deleted transitions, reference audit, retry/audit state, and cleanup.
No transition returns a blob to available.

Put validates the complete request and exact schema before database or
filesystem mutation. It reserves or reuses one exact pending row through the
unique ownership key, then streams the handle into an exclusively created
same-root temporary file while computing SHA-256 and exact byte count. It
requires the declared count/digest, flushes and `fsync()`s the file when the
reviewed PHP runtime exposes that primitive, and closes only its temporary
handle.

Publication uses a same-filesystem, non-replacing hard link from the temporary
file to the deterministic final location, followed by removal of the proven
temporary file. The unique database key, non-replacing physical publish, and an
exact pending-revision compare-and-swap own concurrency; an advisory lock is not
required for correctness. If an exact final object already exists, it is reused
only after full integrity/size verification. A conflicting existing target is
never overwritten or deleted and the exact pending row is quarantined when its
CAS can be proven. After physical publication, an exact CAS advances pending to
available and increments revision once; exact readback is required.

A crash may leave a pending row, proven final object, or private temporary
artifact. An exact retry can complete a matching pending object. Ordinary stat,
read, descriptor, bootstrap, and GET paths never repair, quarantine, delete, or
backfill. Ambiguous and corrupt state fails closed. A later explicit
maintenance/reconciliation slice owns proven temporary/orphan cleanup.

Stat and open read query by blob UUID, require the injected store identity and
exact managed-blob reference, and accept only available local-private rows.
They walk generated components without symlinks, require a private regular file,
compare database size and SHA-256 with a bounded streaming hash, and never
return a physical path. Open read hashes and rewinds the same server-only handle,
then rechecks root/file identity before returning it. A mismatch is unavailable
or corrupt; it is not repaired on read.

`request_delete()` validates its envelopes but returns a finite unavailable
result without a write, file operation, or claim that a reference audit is
sufficient. P3-06 must define that authority first.

### Add detached, policy-bound application streaming

`Free_Library_Local_Private_Delivery_Service` implements the existing delivery
interface from an injected authoritative binding resolver and the exact local
private store. It initially accepts only:

- an exact opaque binding reference;
- `content.read` or `content.download` with null range and
  `application_stream` preference; and
- the current exact schema-v1 canonical policy decision.

Malformed outer envelopes fail before resolution. For a structurally valid
request, delivery resolves the server-owned binding before matching policy. It
requires the exact binding ID/revision/fingerprint, active canonical resolver
authority, positive item subject, `managed_blob` asset kind, `local_private`
store kind, available lifecycle, and exact managed-blob reference. It then
requires strict `allowed === true`, item-access authority, operation equality,
and item-subject equality. Denied, stale, differently scoped, source-object,
unknown-store, malformed, or unavailable input fails closed before blob access.

The service canonicalizes and fingerprints the exact validated policy decision
in memory. It generates a bounded request ID and UTC timestamp, then creates the
non-persisted delivery access context with the resolved binding fingerprint,
null source generation, and null range. Only that context may reach
`open_read()`. The service evaluates no policy, persists no decision/context,
and accepts no nested asset reference, access context, path, handle, or decision
fingerprint from an HTTP client.

The first successful strategy is request-scoped application streaming only.
The result contains the server-only read handle, stored media type/size, null
expiry/token fields, and no URL. Ranges, conditional HTTP responses, protected
routes, internal redirects, signed URLs, response headers, and web-server
offload require their own later transport/composition contract. A malformed
store success closes any supplied handle before failing.

### Remain detached from compatibility runtime

Bootstrap may require both declarations for artifact parity, but it registers
no route, hook, cron event, CLI command, store factory, setup field, binding
writer, job handler, or delivery caller. It does not construct the resolver,
store, or service and does not read or create the private root.

No current item version, local-storage reference, attachment, Drive object,
encryption path, capability, Reader/download response, LMS/host gateway,
queue, tombstone, or provider cleanup behavior changes. P3-04 owns source
observation and validation, P3-05 owns reviewed import/binding creation and the
first protected composition, P3-06 owns deletion, and P3-07 owns worker
execution.

## Verification requirements

- Exact request/ref/result, store-root, path, media-type, size, integrity,
  idempotency, timestamp, and dependency boundaries fail closed and redact
  deployment state.
- Disposable-root tests prove private/public overlap rejection; root,
  intermediate, and leaf symlink rejection; exclusive temporary creation;
  bounded streaming without closing the caller handle; exact digest/size;
  non-replacing publication; idempotent retry; conflicting reuse; pending
  resume; CAS races; target corruption; and real root/leaf replacement.
- Database tests prove exact v2 preflight, pending reservation/readback,
  available/quarantined revision transitions, immutable row matching, and no
  read-path writes.
- Stat/read tests prove strict reference/store/lifecycle checks, private regular
  files, full integrity verification, same-handle rewind, finite failures, and
  no physical path in a result.
- Delivery tests prove resolver-before-policy matching, every strict canonical
  allow predicate, decision fingerprint derivation, non-persistence, exact
  access context, local-private/managed-blob restriction, range/strategy
  rejection, handle cleanup, and zero policy evaluation.
- Bootstrap, packaging, inventory, and source checks prove require-only behavior
  and zero legacy delivery migration. Existing host, host/LMS, Reader,
  upload, media-capability, and policy suites remain compatibility controls.

## Consequences

The product gains an executable Library-owned private-byte boundary and a
single policy-bound delivery composition without changing a production caller.
The schema remains v2. The explicit pending state and non-replacing publish make
the filesystem/database gap recoverable, but crash cleanup and deletion remain
honest later work rather than hidden GET behavior.

Application streaming is the portable correctness baseline, not the final
large-file transport. A later route may add ranges and server offload only after
it preserves the same binding and policy proof.

## Rejected alternatives

- **Reuse `Free_Library_Local_Storage`:** it owns legacy writable upload
  references and public/protected compatibility semantics, not schema-v2 blobs.
- **Store below WordPress uploads or the plugin:** private managed bytes must not
  become static web assets or disappear on plugin replacement.
- **Use a content hash as authorization:** integrity and deduplication do not
  grant item access.
- **Rename over an existing target:** PHP `rename()` may overwrite immutable
  bytes; the first store uses non-replacing publication.
- **Delete by reference count alone:** bindings, jobs, recovery records, and
  concurrent changes require P3-06's canonical audit and durable state machine.
- **Switch Reader/download now:** that would combine storage implementation with
  a production authorization and transport migration.
- **Add internal redirect or signed URL first:** those strategies require
  deployment-specific protection and independent expiry/header/range tests.
