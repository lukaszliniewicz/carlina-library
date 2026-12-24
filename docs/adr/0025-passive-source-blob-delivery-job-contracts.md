# ADR-0025: Establish passive source, blob, delivery, and durable-job contracts

**Status:** Superseded in part by ADR-0196\
**Date:** 2026-08-25\
**Target:** Phase 3 P3-01\
**Complements:** ADR-0007 and ADR-0012

## Context

ADR-0007 separates externally owned catalogue sources, Library-owned managed
blobs, and policy-gated delivery. ADR-0012 then bounds WebDAV root identity,
credentials, capabilities, and outbound network access. The current runtime
predates both decisions: `item_versions.source_type` and `source_value` locate
legacy local, attachment, Drive, URL, YouTube, encrypted, and LMS media;
`Free_Library_Local_Storage` owns existing protected-reference behavior; and
several purpose-built option queues or tombstones own their own retry semantics.

Those mature compatibility paths must not be renamed into a generic source
registry or job engine. Doing so would confuse discovery with ownership, make a
source disappearance look like deletion, and create a nominal abstraction that
Reader, download, item responses, provider cleanup, and LMS paths do not
actually share.

Phase 3 therefore needs one bounded vocabulary before it adds persistence,
connectors, workers, routes, or setup controls. The vocabulary must be useful to
future implementations while remaining completely inert in ordinary plugin
bootstrap and updates.

## Decision

### Define five interfaces and one exact schema contract

The plugin will package passive PHP interfaces for:

- `Free_Library_Catalogue_Source`;
- `Free_Library_Blob_Store`;
- `Free_Library_Delivery_Service`;
- `Free_Library_Durable_Job_Store`; and
- `Free_Library_Durable_Job_Handler`.

One final `Free_Library_Source_Boundary_Contract` publishes the exact
schema-versioned envelope, finite-value, redaction, ownership, and compatibility
vocabulary used by those interfaces. It is a pure metadata contract: reading it
must not consult WordPress, the database, the filesystem, a provider, a network,
the current principal, or an optional host. Bootstrap requires the declarations
exactly once but never invokes, registers, or instantiates them.

PHP arrays remain the interface transport for compatibility with the existing
WordPress codebase. The central contract compensates for that deliberately loose
transport by defining exact ordered fields and finite result vocabularies. A
future implementation may introduce immutable value objects behind an adapter,
but it must not change the schema-v1 envelopes silently.

### Keep external source references distinct from managed blob references

A source registration is installation-scoped and has a stable local source ID,
source type, label, enabled state, opaque configuration reference, opaque
credential reference, and configuration generation. Full configuration,
credentials, endpoints, and source locators are protected server-side state.
Only a redacted source descriptor may cross a capability-protected
administrative browser or MCP configuration boundary. A source registration has
no public-runtime projection, and inventories, logs, and diagnostics may contain
only generic contract facts or non-reversible fingerprints—not configured
labels, references, paths, or endpoints.

A `SourceObjectRef` identifies an externally owned observation through the
source ID and exact source-configuration generation, an identity kind and
non-reversible identity fingerprint, an opaque protected locator reference plus
its non-reversible fingerprint, and an observation revision. Stat and read must
reject a reference whose generation no longer matches the current source.
Provider IDs are preferred when a deployment probe proves their continuity; a
canonical source-scoped locator is the conservative fallback. ETag, size, media
type, modified time, and optional checksum are change evidence, never ownership
or authorization.

A `ManagedBlobRef` instead identifies bytes intentionally owned by a configured
blob store. It has its own blob ID, store kind, integrity facts, and finite
lifecycle state. A source object becomes a managed blob only through an explicit
future import/copy result. Discovery, enumeration, a matching provider string,
or successful reading never transfers ownership.

The catalogue-source interface may describe itself, report finite
capability/readiness facts, enumerate a bounded discovery page, stat one
source-object reference, and open an authorized read. Enumeration is
observational only: it cannot create catalogue rows, blobs, tombstones, or
deletion work. The blob-store interface may put, stat, open, and request deletion
of managed blobs, but deletion requires a separate canonical reference-audit
proof supplied by the future owning application service.

Schema v1 caps a source discovery page at 100 observations. An out-of-range
limit fails validation; implementations do not silently clamp it.

### Delivery consumes authority; it never invents it

The delivery interface accepts an opaque, revisioned catalogue-asset binding
reference—not a caller-supplied nested source/blob reference—and the current
schema-v1 canonical policy decision unchanged for `content.read` or
`content.download`. Delivery first resolves the binding through the
server-authoritative catalogue association. It then requires a strict
`allowed === true`, the canonical item-access authority, an exact operation
match, and an exact item-subject match between the decision and the resolved
binding. The binding ID, revision, fingerprint, resolver authority, and
kind-specific asset-reference shape must all match. Any missing, stale,
malformed, denied, differently scoped, or differently bound result fails closed.
Authorization results are runtime-only call context: they are not bearer tokens,
connector configuration, source metadata, or durable-job payloads, and they must
not be persisted for later reuse.

Source and blob `open_read()` methods are internal byte primitives, not parallel
Reader, REST, MCP, worker, or controller delivery surfaces. Only a delivery
implementation that has validated the canonical decision may mint their
non-persistable access context. That context binds operation, item subject,
request, source generation where applicable, and the fingerprint derived from
the exact resolved catalogue binding; a connector or store still rejects stale
generation and never evaluates human policy.

Delivery may produce only a finite strategy: application stream, protected
WordPress route, internal redirect, or bounded signed URL. Existing
`Free_Library_Media_Capability`, encryption, GET/HEAD/range, private no-store,
Reader, download, item-response, LMS, and provider behavior remains authoritative
until every relevant caller is migrated with parity evidence. Merely declaring
the interface does not redirect one current byte path through it.

### Durable jobs use versioned non-secret commands and stale-safe ownership

The durable-job store owns enqueue, claim, inspect, checkpoint, success, retry,
terminal failure, quarantine, and cooperative cancellation state. A handler owns
one explicit job kind and payload schema version. Exact job envelopes include an
opaque job ID, kind, schema version, idempotency fingerprint, optional source ID,
source configuration generation, finite state and revision, bounded
attempt/checkpoint/progress facts, scheduling facts, and lease facts.

Each finite job kind maps to an exact handler-owned payload field-and-type schema;
unknown kinds, schema versions, missing fields, extra fields, and forbidden
fields at any depth fail closed. An arbitrary array is not a durable contract.
The idempotency fingerprint is derived from the canonical non-secret command;
exact reuse returns the existing job while conflicting reuse fails closed. Job
payloads, checkpoints, results, and errors may contain opaque IDs,
non-reversible fingerprints, counts, finite reason codes, and bounded timestamps.
They must not contain credentials, secret references, authorization headers, raw
provider responses, full filesystem paths, full WebDAV locators, user content,
or a serialized authorization decision. A worker is a system executor, not the
original browser principal: before connector or storage work, a future handler
must re-read the source generation and readiness and invoke the owning policy or
application boundary where the operation requires human authority.

The state machine has no separate unreachable `running` state: a claimed job is
`leased`. Lease-token, job-revision, and checkpoint-revision guards own worker
mutations. A queued or retry-wait job can be cancelled through an exact
revisioned locator without a lease. A leased job records a cooperative
cancellation request and becomes cancelled only when its exact worker lease
acknowledges it. Succeeded, failed, cancelled, and quarantined states are
immutable. A bounded recovery pass moves an expired lease through exact
compare-and-swap to retry-wait, cancelled, or failed according to cancellation
and attempt state; handlers must make replay idempotent.

Schema v1 caps worker claim and expired-lease recovery batches at 25 jobs and a
source-discovery command at 100 observations. Zero, negative, and over-maximum
values are rejected rather than clamped.

Schema v1 declares job semantics only. It creates no table, option queue, cron
hook, CLI command, worker, lease, retry, or migration. Existing cover,
external-cleanup, Google, staged-upload, and media-deletion queues retain their
current ownership until migrated one family at a time behind explicit parity and
state-transition tests.

### Persistence and connectors remain separate slices

P3-01a lands only declarations, the pure schema contract, bootstrap packaging,
source-derived inventory evidence, and focused tests. It does not persist a
source registration or job.

Later P3-01 slices may add separate `catalogue_sources`, `source_objects`,
`managed_blobs`, and `durable_jobs` logical models through explicit
preflight/apply/verify migration ownership. Ordinary GET/bootstrap paths must
not create or repair those stores. A named deployment mount alias—not a
browser-supplied absolute path—will be the local connector root. The first
Nextcloud connector will use authenticated server-side WebDAV with bounded
`PROPFIND Depth: 1` and `GET`; it will not access the raw data directory or the
ZFS/9p backing mount.

## Compatibility and safety invariants

- No existing `item_versions` value, provider-managed flag, source lineage,
  local-storage reference, media capability, queue, or tombstone is rewritten or
  reclassified.
- No route, option, table, role, capability assignment, scheduled hook, CLI
  command, connector, credential store, network request, filesystem read, scan,
  import, delivery switch, or provider mutation is added in P3-01a.
- Neutral and organisational installations load the same declarations. The contracts do
  not require host, LMS, BuddyPress, Google, YouTube, Nextcloud, or S3.
- Source readability never grants catalogue visibility, reading, downloading,
  upload, trash, or deletion authority.
- A missing, stale, disabled, unavailable, or quarantined source observation
  never deletes a catalogue item, managed blob, annotation, or remote original.
- Secret references are internal configuration handles, not credentials and not
  public DTO fields. The contract does not pretend a secret backend exists.
- Every future implementation must retain bounded batches, exact idempotency,
  stale-safe configuration generations, redacted finite results, and
  source-versus-managed ownership separation.

## Consequences

Phase 3 can implement persistence and connectors against one reviewed language
without perturbing production media delivery. The first checkpoint is
deliberately boring at runtime; its value is preventing four incompatible
provider-specific APIs and another set of magical option queues from becoming
the accidental architecture.

P3-01 remains in progress after P3-01a. Persistence/migration ownership, the
registry/policy facade, and the durable worker implementation need separate
verified slices before P3-01 is complete.

## Rejected alternatives

- **Rename `item_versions` into the source registry:** those rows mix legacy
  delivery locators, owned objects, references, encryption, LMS work, and
  provider-specific behavior.
- **Make current option queues the generic job store:** their payloads, locking,
  retries, and terminal semantics are deliberately different and already own
  production work.
- **Add setup credential/path fields first:** a browser form is not a source
  registry, secret resolver, egress policy, readiness probe, or durable scan.
- **Let interfaces authorize themselves:** connector readability and blob
  existence are not policy decisions.
- **Persist serialized policy decisions in jobs:** authority and relevant state
  can change between enqueue and execution.
- **Introduce tables on activation or read now:** persistence and migration
  failure semantics have not yet been accepted or verified.
