# ADR-0048: Pin externally retained direct-source delivery evidence

- **Status:** Superseded by ADR-0196
- **Date:** 2026-08-28
- **Plan:** P3-05c.6
- **Depends on:** ADR-0025, ADR-0027, ADR-0031, ADR-0046, ADR-0047

## Implementation status

P3-05c.6a, P3-05c.6b, P3-05c.6c.1, P3-05c.6c.2, P3-05c.6d, and P3-05c.6e are
complete locally; P3-05d is active. Normal bootstrap requires the pure admission, registry,
proof-contract, proof-store, direct execution, trusted probe-authority, and
composer declarations but constructs or invokes none of them. The registry
authenticates the exact admission and one descriptor/readiness snapshot without
stat, open, discovery, policy, persistence, transport, or runtime registration.
Its accepted source/admission result is trusted in-process composition only and
must never enter a route, MCP response, job payload/checkpoint, log, or
diagnostic. Schema v9 appends the immutable one-to-one proof sidecar while
preserving every v1-v8 descriptor and v1 binding fingerprint. The proof store
requires a caller-owned transaction and an explicit trusted admission; it
reproves the binding, item/version, source, configuration, object observation,
size, ETag/stat evidence, and actor before an exact insert or zero-write replay.
The ordinary resolver remains unchanged, while a separate trusted in-process
operation authenticates the proof without source or policy I/O. The single
application journal now has a protected direct branch:
it prepares a null-blob revision-1 application, returns a short-lived trusted
probe authority, and atomically creates the unchanged v1 source-object binding,
immutable proof, and revision-2 applied checkpoint. It enforces that the proof
store shares the exact database connection and namespace, and an applied replay
can reload the same probe authority so later composition can re-stat before
accepting terminal success. The detached composer resolves admission before
prepare and again immediately before one source stat, derives the exact
finalization receipt, and repeats that path on applied replay. Focused tests
cover registry/stat behavior; packaged MySQL and MariaDB rehearsals prove the
real journal/binding/proof transaction and exact replay. No registry or source
I/O occurs inside the journal, no bytes are opened, and
`bind_source_object` is internally executable only—there is still no runtime
construction, route, job, handler, delivery switch, or production registration.
The detached direct-delivery service consumes the resolver's exact binding/proof
target and the existing canonical policy decision, re-admits the source, stats
once, and opens once only when proof, stat, and opened-handle size/ETag agree.
Every suspicious returned handle is closed and the success envelope projects no
source, locator, proof, admission, or policy material.
The separate opt-in c.6e rehearsal installs the packaged plugin and explicitly
applies/verifies schema v9 on pinned MySQL and MariaDB, then runs the real
composition in the Debian application image as UID/GID 33 against a read-only
source bind. It proves exact replay, external byte replacement, observation,
source/configuration and admission drift, runtime source mismatch, disablement,
removal, and the stat-to-finalize race. It does not register a production
caller or confer deletion authority.

## Context

ADR-0047 deliberately keeps `bind_source_object` non-executable until source
retention and delivery durability are proved separately from managed copy. The
existing schema-v1 catalogue binding can identify one source object and exact
source-configuration generation, and the resolver can prove that relation
against the current source tables. It does not pin the reviewed source-object
observation revision or the file evidence that future delivery must serve.

A later scan may legitimately advance the same source-object row to a new
observation revision, size, or stat fingerprint. The current binding would
still authenticate the same object UUID and configuration generation. The
local source primitive protects containment and checks file identity around
open, but it does not know which reviewed size or stat fingerprint the binding
promised. Enabling the existing direct strategy as-is could therefore make an
unchanged item-version binding serve changed external bytes.

Externally owned source files also have different retention semantics from
Library-owned managed blobs. Free Library cannot truthfully guarantee that an
operator will never replace or remove a mounted file. It can prove that a
deployment explicitly admits the source for externally retained references,
that the Library has no deletion authority over it, and that every bind and
read matches the exact reviewed observation. Missing or changed source bytes
must fail closed without turning source disappearance into deletion policy.

## Decision

### Call the strategy an externally retained reference

The first executable direct strategy is limited to `local_mount`. Its operator
meaning is **externally retained reference**, not durable copy or guaranteed
retention:

- the source remains externally owned and read-only to Free Library;
- the operator admits its exact source UUID, type, and configuration generation
  for direct delivery;
- Free Library has no source delete, trash, replace, or rename authority;
- every bind and read must prove the exact reviewed observation; and
- disappearance, replacement, disablement, reconfiguration, or scan omission
  fails closed but does not delete or detach catalogue state.

WebDAV and Nextcloud direct delivery remain deferred. They require connector-
specific stable remote identity, conditional/range-read, authenticated delivery,
egress, and retention evidence. Importing from WebDAV into a managed blob may
arrive independently and does not grant direct remote delivery authority.

### Keep admission server-only and generation-bound

P3-05c.6a adds one pure admission contract and one inert registry. An exact
admission binds:

- schema and contract version 1;
- a lowercase source UUID;
- source type `local_mount`;
- a positive source-configuration generation;
- ownership `externally_owned`;
- retention responsibility `operator_retained`;
- read-only access true;
- direct delivery admitted true; and
- Library deletion authority false.

The contract derives a domain-separated canonical fingerprint; callers never
supply it. The registry accepts explicitly composed catalogue-source instances
and admissions from a trusted server boundary. At resolution it validates the
exact source descriptor, UUID/type/generation, `stat`/`read`-only capabilities,
current readiness, and admission fingerprint. It performs no stat/open call,
persists nothing, and exposes no mount alias, path, locator, label, option, or
credential through a transport. Normal bootstrap may require the declarations
but constructs no registry or source.

The existing schema-v1 local-mount configuration remains exactly
`{"mount_alias":"..."}`. Admission is deployment authority and must not be
smuggled into that payload or accepted from a browser checkbox. A later setup
surface may configure a reviewed server-owned source policy through its own
explicit writer; c.6a provides no writer.

### Preserve v1 binding bytes and append a v9 proof relation

The historical schema-v1 catalogue-binding fingerprint remains byte-identical.
P3-05c.6 must not add fields to its canonical map, reinterpret an existing
fingerprint, or make legacy source bindings silently delivery-ready.

Schema v9 instead appends one immutable direct-source delivery-proof relation
keyed one-to-one by binding UUID. Its exact c.6b descriptor pins:

- the authenticated v1 binding identity;
- source-object observation revision;
- expected source size and stat/ETag evidence;
- the exact generation-bound admission fingerprint;
- a versioned proof contract and canonical proof fingerprint; and
- creation actor and server time.

The proof contains no locator, path, alias, configuration payload, secret,
credential, item content, policy decision, or transport token. A v1 source
binding without one exact valid proof remains readable by the existing resolver
only for compatibility inspection; it is not eligible for new direct delivery.
Managed-blob bindings require no direct-source proof and retain their current
behavior.

Appending a proof relation is preferred to altering the binding table because
it preserves every exact v1-v8 descriptor and binding fingerprint while making
the new durability evidence independently versioned, immutable, and
authenticatable. Schema v9 remains explicit preflight/apply/verify maintenance;
ordinary activation, update, GET, bootstrap, and compatibility reads stay
DDL-free.

### Reprove database and byte authority independently

Direct application finalization must reprove the immutable review, exact source
object and observation, target item/version and LMS classification, explicit
`catalogue.import.apply` decision, current admission, and binding absence. It
then creates the canonical v1 source-object binding, its immutable direct proof,
and the applied application checkpoint atomically. Direct applications have
null blob-store and managed-blob fields. Exact replay must authenticate both
records and create neither again.

No SQL transaction spans connector I/O. A trusted observation probe may run
outside SQL; the final transaction must then repeat every database authority
check and prove that the probe still matches the reviewed observation.

P3-05c.6c.1 keeps this lifecycle in the existing application journal rather
than creating a second journal. Managed copy retains its exact revision-1 to
revision-4 lifecycle; direct reference uses only prepared revision 1 and applied
revision 2, with every blob/store field SQL `NULL`. The old path-free review
authority remains byte- and shape-compatible. A separate trusted-only loader
adds the protected locator, expected size, and ETag for direct probing after the
complete old review proof succeeds. That material is never transport-safe.
Preparation receives a complete current admission from trusted composition, and
finalization receives a server-derived receipt; the journal never resolves a
registry descriptor, stats or opens a source, or performs provider work.

P3-05c.6c.2 adds the detached composer. It validates the path-free command,
resolves exact current registry admission before prepare, loads the trusted
probe authority, re-resolves the same admission immediately before one source
stat outside SQL, and supplies the exact server-derived size, ETag/stat, and
source identity finalization receipt. An exact applied replay re-runs that
registry/probe/stat path rather than treating the durable terminal label alone
as healthy. Packaged MySQL and MariaDB rehearsals prove atomic success,
zero-write replay, and missing or tampered proof refusal. The real-engine
fixture also fixed strict SQL-driver normalization of the stored source-
configuration generation. The composer never opens bytes and normal bootstrap
never constructs it.

Direct delivery is implemented as a separate detached service. It resolves the opaque binding
and exact proof first, consumes the existing canonical item content-read or
download policy decision unchanged, resolves the admitted source, and only then
invokes the low-level source primitive. The stat result and opened handle must
match the proof's expected size and stat/ETag evidence. Any policy, binding,
proof, generation, revision, readiness, admission, stat, or open-time mismatch
fails closed; every returned failure or suspicious handle is closed. A
well-formed opened-file evidence mismatch is a conflict, while malformed source
metadata is a permanent failure. It never falls back to legacy delivery or
serves changed bytes, and normal bootstrap never constructs it.

The in-process local source still has only a cooperative PHP time budget. P3-07
must externally supervise potentially blocking 9p/FUSE source work with a hard
kill deadline before runtime registration.

### Keep deletion and legacy delivery out of this slice

P3-05c.6 creates no source delete/trash authority. Source disappearance or
external change cannot delete a binding, item, version, annotation, review,
source object, or external original. P3-06 remains the sole owner of missing-
source and deletion consequences, and it must treat direct references as
non-destructive external dependencies.

Legacy Reader/download selection through `item_versions.source_type` and
`source_value`, existing LMS projection delivery, media cleanup, and provider
cleanup remain unchanged. P3-05c.6 stops at require-only composition and
packaged evidence; switching a production delivery caller requires a later
explicit parity checkpoint.

## Checkpoints

1. **P3-05c.6a:** pure local-mount external-retention admission contract and
   inert server-only source registry; no schema or writer;
2. **P3-05c.6b:** explicit schema-v9 immutable direct-proof relation, exact
   v1-v8 upgrade preimages, proof contract/store, and resolver authentication;
3. **P3-05c.6c.1:** pure direct execution/probe contracts and strategy-aware
   direct application prepare/probe/finalize in the single journal, with exact
   shared-transaction proof-store identity and no runtime construction;
4. **P3-05c.6c.2:** detached registry/stat composer plus real MySQL/MariaDB
   atomic success and replay evidence, still without runtime registration;
5. **P3-05c.6d:** detached policy-gated local-mount direct-delivery composition
   with proof-to-stat/open equality and legacy delivery untouched; and
6. **P3-05c.6e:** packaged read-only-mounted-source evidence
   for bind/read replay, changed bytes, observation drift, source disablement or
   removal, configuration/admission drift, and the probe-to-commit race.

## Consequences

- Direct source binding cannot silently turn one item version into different
  bytes after a rescan or external replacement.
- Existing v1 binding fingerprints and managed-copy behavior remain stable.
- Operators can choose low-storage external references without granting the
  Library destructive authority over their source.
- A referenced external file is intentionally less durable than a managed copy;
  the UI must say so when this strategy becomes configurable.
- WebDAV/Nextcloud, runtime workers, legacy delivery migration, reconciliation,
  and missing/deletion policy retain explicit later owners.

## Rejected alternatives

- **Enable the current enum and v8 binding row:** configuration generation does
  not pin the reviewed observation, so the same binding could serve new bytes.
- **Rewrite the v1 binding fingerprint:** this would rotate or reinterpret
  persisted canonical identity and break exact resolver/replay compatibility.
- **Store retention as a local-mount payload flag:** the payload is deliberately
  alias-only and browser-portable; deployment retention authority is separate.
- **Promise permanent retention:** external operators and storage systems remain
  capable of deletion or replacement; only managed copy can transfer byte
  durability into Library ownership.
- **Let direct delivery fall back to legacy media:** authority or evidence drift
  must be visible and fail closed, not silently select a different asset.
