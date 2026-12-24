# ADR-0057: Key supervised managed-copy jobs by reviewed application authority

- **Status:** Superseded by ADR-0196
- **Date:** 2026-08-31
- **Plan:** P3-07c
- **Depends on:** ADR-0028, ADR-0029, ADR-0030, ADR-0047, ADR-0055, ADR-0056

## Implementation status

P3-07c is complete locally. The contract and require-only composition boundary
for the first supervised operation-specific durable-job handler are implemented,
tested, packaged, and not deployed. Normal runtime continues to construct and
register nothing. The fixed production child
bootstrap, packaged database/source/private-store process rehearsal, shared
claim loop, lease renewal, WP-Cron/CLI triggers, and destructive cleanup remain
later P3-07 checkpoints.

## Context

The reserved `blob_import` payload schema v1 identifies a source object,
observation revision, and target store. The existing managed-copy operation is
not keyed by that tuple. It begins from one immutable reviewed-import
application, whose fingerprint also binds the selected review entry, existing
item/version target, managed-copy strategy, configured store alias, and explicit
actor. The application journal accepts only an `application_ref`, expected
revision, and out-of-band actor, and it derives the current source, observation,
policy, store, and binding authority itself.

Consequently, a v1 `blob_import` command cannot select or authenticate one
managed-copy application. Searching by source object and store would be
ambiguous, would omit the reviewed target and actor, and would create a second
authority model beside the application journal. Reinterpreting the already
declared v1 payload would also break exact persisted-command replay.

ADR-0056 supplies a redacted leased-envelope protocol and bounded direct-child
supervisor, but deliberately does not decide which supervision failures are
retryable or how an operation result becomes a durable-job handler result. Its
protocol v1 permits no child cursor text. Managed copy is application-sized and
already has journaled revisions 1 through 4, so it needs no durable-job cursor.

## Decision

### Add `blob_import` payload schema v2 without changing v1

The source-boundary job contract gains one additive `blob_import` payload
schema v2 with these exact ordered fields:

```text
schema_version = 2
application_ref
expected_application_revision = 1
application_actor_id
```

The application reference is the existing opaque
`import_application_v1_<uuid>` reference. The expected revision is exactly the
initial prepared revision, not a caller-selected resume position. The positive
actor is an explicit principal identifier, not an inherited browser session or
serialized authorization decision. The application journal must prove that it
equals the actor already bound into the immutable application fingerprint.

The enclosing job command continues to carry the source UUID and configuration
generation required by the `blob_import` kind. V2 deliberately omits the v1
source-object, observation, and target-store fields: those facts are derived and
re-proved from the application/review/store relations. V1 remains byte-for-byte
valid and inspectable but gains no managed-copy handler.

The handler registry, database store, and shared execution validator may accept
only positive payload versions explicitly declared for that job kind. They must
use the actual version in payload validation and command fingerprinting. This is
an additive JSON-payload capability, not a database-schema migration; existing
v1 rows and identities remain unchanged.

### Re-prove job-to-application source authority before any write or byte work

The application journal adds one read-only, lock-scoped managed-copy job
authority loader. It accepts only the exact application reference, original
revision 1, and explicit actor. Under the existing application lock and short
transaction it authenticates the complete application fingerprint, managed-copy
strategy, current store identity, review entry, source/object/observation,
current import policy, and binding expectation.

An accepted result exposes only the redacted application descriptor plus the
current source UUID and configuration generation needed for comparison with the
job envelope. It exposes no database key, path, locator, store alias/reference,
policy decision, digest, or provider object. It may accept the same application's
prepared, copying, blob-ready, or applied descendant so a job whose child died
after a durable application checkpoint can resume safely. Failure writes
nothing.

The child composition must compare that authority with the exact v2 payload and
the enclosing command's source UUID/generation before calling the managed-copy
handler. A mismatch performs no application transition, source read, or blob
operation. The managed-copy handler then receives the server-derived current
application revision and performs its existing fresh authority checks around
byte and blob I/O. The preflight receipt never replaces those checks.

### Keep operation mapping closed and cursor-free

Add a pure managed-copy job contract and two require-only adapters:

- a child adapter accepts one authenticated protocol request, re-proves the
  exact job/application authority, invokes the existing managed-copy handler at
  most once, maps its finite result, and prepares one request-bound protocol
  response; and
- a parent durable-job handler owns only `blob_import` v2, invokes one injected
  supervised PHP runner, and maps finite supervision failure to a closed handler
  instruction.

Successful applied/replayed managed copy completes one unit. Application
`unavailable`, `recovery_required`, or race-shaped `conflict` results retry with
a fixed bounded delay; the executor's existing attempt ceiling converts the
last retry to permanent failure. Permanent application refusal fails, while an
invalid job/application/source binding quarantines. Timeout, process failure,
unsupported environment, and transient supervision failure retry; invalid
request, quota violation, or malformed child output quarantine. Every non-
success result carries only a domain-separated finite error fingerprint.

Both cursor fields remain null. No managed-copy application state, blob
reference, source identity, or diagnostic text may enter a job checkpoint or
terminal result.

### Stop before runtime/process bootstrap

P3-07c adds declarations and deterministic contract/composition tests only.
Normal plugin bootstrap may require the declarations but must not construct the
journal loader, child adapter, runner, parent handler, registry, executor, or
store, and must not enqueue or claim a job.

The next checkpoint must define the fixed production child entry point and its
trusted WordPress/database/configuration composition, then prove the real v2
job through the packaged MySQL/MariaDB, read-only source mount, owner-only
private blob store, supervised PHP process, application checkpoints, timeout,
and replay matrix. Shared worker loops and triggers remain later still.

## Consequences

- Persisted v1 `blob_import` commands are not silently reinterpreted.
- The reviewed application remains the sole managed-copy selection and policy
  authority.
- A durable worker can carry an explicit principal without inheriting a browser
  session or serializing an authorization result.
- Post-publication child failure remains recoverable through the existing
  application-keyed blob idempotency and journal revisions.
- P3-07c alone still cannot execute anything in normal runtime.

## Rejected alternatives

### Look up an application by the v1 source-object/store tuple

Rejected because it is not unique, omits the reviewed target and actor, and
would bypass the application fingerprint.

### Mutate or reinterpret payload schema v1

Rejected because stored job identity and exact replay include the payload
schema version and canonical payload bytes.

### Put paths, store references, policy decisions, or handles in the job

Rejected because those are server-owned, drift-sensitive, and explicitly
forbidden durable material.

### Use a child-supplied checkpoint for application revision

Rejected because the authoritative resumable state already exists in the
application journal. A second checkpoint would create conflicting state and an
unnecessary transport surface.
