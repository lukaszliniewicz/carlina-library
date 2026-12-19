# ADR-0026: Create source-boundary persistence only through explicit maintenance

**Status:** Accepted\
**Date:** 2026-08-25\
**Target:** Phase 3 P3-01b\
**Builds on:** ADR-0025

## Context

ADR-0025 established inert contracts for externally owned catalogue sources,
Library-owned managed blobs, policy-gated delivery, and durable jobs. It did not
create persistence. The existing plugin still owns mature production tables,
provider-specific state, and purpose-built option queues through activation and
upgrade paths that must remain compatible with the organisation profile, host, LMS, and neutral
installations.

The new subsystem needs durable identity, observations, owned-blob metadata, and
job state before a registry or connector can be implemented. Adding its tables
to the existing activation or upgrade schema would nevertheless be premature:
ordinary plugin updates would mutate every installation before an administrator
has selected or reviewed a source feature, and a failed `dbDelta()` call could
leave a partial substrate whose existence was mistaken for readiness.

P3-01b therefore needs a persistence boundary that is real and portable enough
for later implementations, but remains unreachable from ordinary requests and
normal plugin lifecycle work.

## Decision

### Create one per-site schema with four tables

Schema version 1 consists of four `$wpdb->prefix` tables created as one unit:

1. `free_library_catalogue_sources` stores a stable source UUID, finite source
   type and readiness state, administrator label, enabled state, opaque
   configuration and optional credential references, exact configuration
   generation, discovery cursor references/fingerprints, revision, actor IDs,
   and application-owned UTC timestamps.
2. `free_library_source_objects` stores a stable object UUID, owning source ID
   and configuration generation, identity kind/fingerprint, opaque locator
   reference/fingerprint, observation revision/state, bounded observed metadata,
   integrity evidence, and application-owned UTC timestamps. It contains no
   catalogue-item or managed-blob ownership claim.
3. `free_library_managed_blobs` stores a stable blob UUID, store kind and opaque
   store/object references plus fingerprints, integrity evidence, byte/media
   facts, finite lifecycle state, revision, actor IDs, and application-owned UTC
   timestamps. A row denotes deliberately Library-owned bytes; it is never
   inferred from source readability.
4. `free_library_durable_jobs` stores a stable job UUID, finite job kind and
   payload schema version, canonical idempotency fingerprint, optional source
   generation, finite state/revision/attempt/progress/scheduling facts, bounded
   canonical payload/checkpoint/result text, reason/error fingerprints, and
   application-owned UTC timestamps. It stores only a lease-owner fingerprint
   and lease-token fingerprint, never the raw lease token.

The exact schema is owned by `Free_Library_Source_Boundary_Storage` and its
source-derived inventory/tests. Source UUIDs, object UUIDs, and job UUIDs are
opaque application-generated identifiers; the database does not generate them.
The schema uses InnoDB, the site's charset/collation, portable scalar columns,
and `LONGTEXT` for future validated canonical envelopes. It uses no foreign
keys, native JSON, enums, `CHECK` constraints, generated columns, automatic
timestamp defaults, or database UUID functions.

Schema v1 has exact named primary, unique, status, source-generation, locator,
availability, and lease-expiry indexes. Job idempotency is unique across
`(job_kind, idempotency_fingerprint)`; the fingerprint input already includes
the payload schema version. Extra or missing owned columns/indexes, a missing
table, and a non-InnoDB engine are drift rather than readiness.

This is per-site storage. network-wide source ownership and cross-site jobs are
out of scope. No foreign keys are added: future application services must prove
references and stale-safe mutations explicitly.

### Make preflight, apply, and verify separate operations

`Free_Library_Source_Boundary_Migration` is the sole schema-lifecycle owner:

- `preflight()` performs exact raw marker and database inspection without a
  write, DDL, cache mutation, or repair;
- `apply(false)` fails with `confirmation_required` before acquiring a lock or
  writing anything;
- `apply(true)` is the only schema writer; and
- `verify()` independently inspects the marker and actual schema without
  promoting or repairing either.

The only initial operator entrypoint is:

```text
wp free-library source-schema preflight
wp free-library source-schema apply --yes
wp free-library source-schema verify
```

Invalid phases fail, and apply without `--yes` is refused. Reports expose only
finite states, logical table names, reason codes, and bounded counts; they do not
emit SQL, database/provider errors, configured references, paths, credentials,
or content.

Ordinary activation, deactivation, update, `admin_init`, bootstrap, REST, MCP,
Reader, cron, and public/admin GET paths do not call this migration. The four
tables remain absent on a fresh or existing installation until the explicit
command is confirmed.

### Use an exact private marker, but trust table inspection

The migration owns one non-autoloaded option:
`free_library_source_boundary_schema`. Its exact raw serialized payload is:

```text
schema_version: 1
target_schema_version: 1
status: initializing | ready
```

The marker is a durable crash checkpoint, not schema evidence by itself.
Readiness requires both an exact non-autoloaded `ready` marker and exact table,
column, index, and engine inspection. An absent marker with absent tables is not
applied. Any other mismatch is repair-required or unavailable. A malformed or
autoloaded marker is never normalized or overwritten automatically; apply fails
closed before DDL.

### Make apply resumable and postcondition-driven

Confirmed apply acquires one zero-wait, connection-scoped advisory lock derived
from the fixed subsystem and site prefix. It rereads marker and schema state
after acquiring the lock. An absent marker is inserted exactly as non-autoloaded
`initializing`; a valid ready marker whose tables drifted must exact-CAS back to
`initializing` before DDL; a valid initializing marker resumes.

Only an exact raw initializing readback authorizes DDL. Apply loads WordPress's
upgrade helper when needed, runs the four canonical `dbDelta()` declarations,
and then independently inspects the actual schema. `dbDelta()` messages and
return values are never treated as proof. A failed, ambiguous, partial, or
drifted postcondition retains `initializing` and returns a finite retryable or
unavailable result.

After exact schema proof, apply exact-CASes the raw initializing payload to the
raw ready payload, invalidates owned option caches, and rereads the raw row. An
ambiguous update is accepted only when the exact ready postcondition is visible.
The advisory lock is released in a `finally` path, but correctness comes from
post-lock rereads and exact postconditions because DDL implicitly commits and a
connection may fail after a mutation.

An already exact schema with an exact ready marker returns `already_ready`
without DDL. An exact schema with an absent or initializing marker may establish
or complete the marker without rewriting the tables. A partial table set can be
repaired only while the exact initializing marker is held.

### Persist no source or job data in this slice

P3-01b creates empty stores and no writers beyond schema maintenance. It adds no
source registration, secret backend, asset-binding resolver, connector, scan,
import, blob write/delete, job enqueue/claim/worker, cron event, REST/MCP route,
setup form, or media-delivery integration. Opaque reference columns reserve the
accepted shape; they do not claim that a resolver or credential store exists.

Existing `item_versions`, local storage, media capabilities, host/LMS media,
Google/provider state, cleanup tombstones, and purpose-built queues remain the
only production authorities for their current paths.

## Compatibility and verification requirements

- The same packaged plugin must leave all four tables and the marker absent
  after ordinary fresh activation and `upgrade_check()` on the migration
  rehearsal fixture.
- Explicit preflight and verify must remain read-only; unconfirmed apply and a
  busy lock must remain write-free.
- Apply must be idempotent, resume an initializing marker, repair a partial
  table set where `dbDelta()` can do so, retain initializing after incomplete
  verification, and release its lock after failures.
- Fake-database regressions must cover absent, ready, partial, extra/missing
  column/index, wrong-engine, malformed/autoloaded marker, database uncertainty,
  ambiguous mutation/readback, and post-lock drift.
- The packaged MySQL and MariaDB rehearsals must prove absence before explicit
  apply, exact InnoDB schema after apply, idempotent reapply, clean verify, and
  absence again after restoring the checked pre-apply database backup.
- The runtime inventory must attribute every new table and the marker only to
  explicit source-schema apply and must continue to reject lifecycle/read-path
  ownership.

## Consequences

Phase 3 gains a portable, recoverable persistence foundation without turning a
normal Library update into a source-system migration. Later registry, secret,
resolver, and job-store implementations can build against verified stores, and
standalone onboarding can eventually invoke the same protected maintenance
operation after explicit review.

The cost is a deliberate extra operator step until setup adoption owns this
maintenance safely. This is preferable to silently creating unused operational
tables or letting their mere presence masquerade as a configured source system.

## Rejected alternatives

- **Add the tables to existing activation or upgrade DDL:** this would mutate
  every production installation and make optional Phase 3 infrastructure an
  implicit plugin-lifecycle side effect.
- **Trust a version option without inspecting tables:** options can survive a
  failed DDL, restore, manual change, or partial deployment.
- **Trust `dbDelta()` output:** it does not prove exact columns, indexes, or
  engine state and DDL can succeed ambiguously.
- **Use one serialized option as the job store:** current queues already show
  why unrelated payloads, leases, and retry semantics should not share a magical
  option blob.
- **Persist raw lease tokens, credentials, paths, or WebDAV locators:** durable
  state needs opaque references and non-reversible fingerprints, not reusable
  secrets or topology.
- **Create only one or two tables now:** the four empty stores are one future
  source/blob/job state graph; staging fragments adds lifecycle ambiguity without
  enabling a safe runtime feature.
