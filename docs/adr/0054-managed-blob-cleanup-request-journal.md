# ADR-0054: Persist a managed-blob cleanup request only after an exact all-reference audit

- **Status:** Superseded by ADR-0196
- **Date:** 2026-08-31
- **Plan:** P3-06e
- **Depends on:** ADR-0025, ADR-0026, ADR-0028, ADR-0032, ADR-0047, ADR-0049, ADR-0050, ADR-0051

## Implementation status

P3-06e is complete locally. The schema-v11 append, pure request contract,
locked all-reference journal, replay rules, operational readiness gates, and
authority ceiling are implemented without a runtime caller. P3-06f is complete
locally with a database-only packaged MySQL/MariaDB fault/replay matrix covering
the retention journal, reversible quarantine, and cleanup-request journal.
P3-07 remains the only owner of policy and confirmation for
physical cleanup, execution leases and retries, blob-store deletion requests,
filesystem/provider mutation, and verified postconditions.

## Context

The source boundary can deliberately own a managed blob before any catalogue
binding exists. A managed-copy application may publish the physical blob and
then fail before its application checkpoint or binding is durable. ADR-0049
can reconcile one exact application-keyed known blob, but it intentionally
cannot classify a general orphan or authorize cleanup.

The current schema already contains two canonical managed-blob UUID relations:

- `catalogue_asset_bindings.managed_blob_uuid`, which owns the current
  catalogue item/version target; and
- `source_import_applications.managed_blob_uuid`, which preserves prepared,
  in-flight, recovery, blob-ready, and applied import history.

The durable-job vocabulary also reserves a schema-v1 `blob_cleanup` payload
with an opaque blob ID. No handler or runtime composition exists, so any row in
that namespace is presently ambiguous retained state rather than execution
authority.

LMS and retained compatibility paths refer to Library item/version identities,
provider IDs, attachments, or legacy storage references. They do not have a
contract which persists a managed-blob UUID directly. A blob-backed Library
item/version is therefore already covered by the canonical binding or
application relation. Searching arbitrary legacy text or serialized payloads
for UUID-looking strings would not prove identity and would create both false
authorization and false retention. The exact current source-schema version,
not an untyped string scan, must define the complete direct-reference family.

ADR-0051 deliberately limits schema-v10 retention cases, evidence, and reviews
to direct source-object bindings. Reusing those tables or an application's
`known_blob` recovery marker would mix different ownership and lifecycle
boundaries. The generic `reference_audit` envelope declared in ADR-0025 is also
insufficient: it does not authenticate the complete blob row, enumerate the
current durable reference families, or establish a durable request.

## Decision

### Advance the protected source boundary to schema v11

Source schema v11 appends one relation after the complete v10 surface:

```text
logical name:  managed_blob_cleanup_requests
physical name: <site-prefix>free_library_blob_cleanup_requests
```

The shorter physical suffix keeps the full identifier within MySQL and
MariaDB's 64-byte limit under the supported 26-byte WordPress prefix.

The relation contains:

```text
id                              bigint unsigned auto_increment primary key
request_uuid                    char(36) not null unique
request_intent_fingerprint      char(64) not null unique
request_fingerprint             char(64) not null unique
blob_uuid                       char(36) not null
blob_revision                   bigint unsigned not null
blob_snapshot_fingerprint       char(64) not null
store_kind                      varchar(32) not null
store_ref_fingerprint           char(64) not null
object_ref_fingerprint          char(64) not null
integrity_algorithm             varchar(32) not null
integrity_fingerprint           char(64) not null
size_bytes                      bigint unsigned not null
media_type                      varchar(191) null
blob_lifecycle_state            varchar(24) not null
binding_reference_count         bigint unsigned not null
application_reference_count     bigint unsigned not null
cleanup_job_reference_count     bigint unsigned not null
reference_audit_fingerprint     char(64) not null unique
actor_id                        bigint unsigned not null
lifecycle_state                 varchar(24) not null default 'requested'
revision                        bigint unsigned not null default 1
created_at                      datetime not null
updated_at                      datetime not null
```

Additional indexes are unique `(blob_uuid, blob_revision)` plus non-unique
`(actor_id, created_at, id)` and `(lifecycle_state, created_at, id)`. As with the
rest of the protected source boundary, there are no SQL foreign keys. The
journal authenticates duplicated identity and fingerprint material inside its
own lock and transaction.

An exact populated v10 schema is a valid upgrade predecessor. Explicit
maintenance must persist a v11 `initializing` marker before DDL, append only
the exact empty table, and accept only an absent or exact empty ordered suffix
on resume. A premature, populated, altered, unknown, or non-prefix relation,
or marker drift, remains write-free `repair_required` state. Exact v1-v10
descriptors remain historical preimages. Ordinary reads never run DDL or
backfill the new relation.

All operational source services advance to exact verified v11 readiness.
Historical pure contracts retain the source-schema namespace of the evidence
shape they define; adding this relation does not rewrite their identities.

### Accept only an exact actor-bound request intent

The require-only pure cleanup-request contract accepts one schema-v1 document:

```text
schema_version
blob_ref:
  schema_version
  blob_id
  blob_revision
actor
```

The blob ID is a lowercase RFC 4122 UUID, the revision and actor are positive
integers, the key order is exact, and unknown fields are forbidden. A
domain-separated canonical fingerprint binds the complete intent and is
derived server-side; callers cannot supply or replace it.

The intent contains no store or object reference, integrity value, lifecycle
claim, catalogue target, application, policy decision, confirmation, audit
count, timestamp, path, locator, credential, provider response, job, deletion
reason, or execution authority. The actor records who explicitly requested
the durable review state. Policy and separately trusted confirmation are not
required to record this non-executing request; they are mandatory design work
for P3-07 before physical cleanup can occur.

### Authenticate the complete current local-private blob snapshot

The journal requires exact verified source-schema-v11 readiness, acquires a
blob-scoped zero-timeout advisory lock, and owns one SQL transaction. A new
request locks exactly one managed-blob row by UUID and authenticates its
complete persisted shape.

P3-06e accepts only the currently implemented `local_private` ownership
contract. It validates the raw bounded store and object references against
their stored fingerprints, requires the exact `put-v1-<object fingerprint>`
object identity, validates SHA-256 integrity, positive size and revision,
nullable bounded media type, nullable actor audit, and ordered timestamps.
`available` or `quarantined` revision-2 rows are eligible for the reference
audit. A `pending` row is retained as in-flight state. A missing, duplicate,
malformed, unsupported-store, unknown-lifecycle, or internally inconsistent
row cannot create a request.

A domain-separated blob-snapshot fingerprint covers every non-secret material
field, including the stored reference fingerprints, integrity, size, media
type, lifecycle/revision, actor audit, and timestamps. Raw store and object
references are proved but are not copied into the cleanup-request relation or
returned result.

### Prove the complete v11 direct-reference set is empty

While the blob row remains locked, the journal performs three independent
fail-closed guards:

1. no row in `catalogue_asset_bindings` may contain the blob UUID, regardless
   of binding state, kind, or whether the row is otherwise well formed;
2. no row in `source_import_applications` may contain the blob UUID, regardless
   of lifecycle, recovery state, or whether it also has a binding; and
3. no row of any state may exist in the reserved durable-job
   `blob_cleanup` namespace. Until P3-07 defines an exact request-to-job
   relation, any such row is ambiguous in-flight, recovery, or historical
   compatibility state and retains every candidate blob.

The first two guards cover active, quarantined, historical, in-flight,
recovery, LMS-mediated, and compatibility-mediated Library relations because
those consumers reach the blob only through the canonical item/version binding
or application. The exact-v11 readiness gate makes this list closed. A future
schema, LMS gateway, compatibility adapter, job payload, or store kind which
persists another direct blob identity must advance the reference-audit contract
and schema before the old journal can operate.

Each probe is an existence proof rather than an unbounded diagnostic count.
Any row retains the blob without exposing relation details. A query error,
exception, malformed result, or inability to prove the exact table set is
unavailable and writes nothing. A successful audit persists three literal zero
counts. Its domain-separated audit fingerprint binds the exact blob snapshot,
source-schema and audit-contract versions, the ordered zero-count family, and
one server UTC timestamp.

### Append one immutable requested state per exact blob revision

After the empty audit, the journal creates one opaque request UUID and derives
a request fingerprint over that UUID, the intent fingerprint, complete blob
snapshot, reference-audit fingerprint, actor, immutable `requested` revision 1
state, and common server timestamp. It inserts the complete row and requires
exact readback before commit.

Unique `(blob_uuid, blob_revision)` prevents two actors from creating competing
requests for the same blob snapshot. An exact repeat by the original actor is
a zero-write replay only after authenticating every stored field and all three
fingerprints. Replay is independent of later blob/reference drift because it
authenticates historical requested state; it does not renew the audit or grant
execution. A changed actor, altered snapshot, collision, partial row, malformed
timestamp, failed compare/readback, or ambiguous non-durable write is conflict
or unavailable and is never repaired implicitly.

P3-07 must lock the current blob, re-run the then-current complete reference
audit, obtain its own explicit-principal policy and separately trusted
confirmation, and establish supervised execution before consuming a request.
Neither the request nor its audit fingerprint is a reusable delete token.

### Keep the result redacted and the store inert

The finite result can distinguish accepted requested state, retained
referenced/in-flight state, conflict, not found, not ready, invalid request, and
transient database failure. A successful result exposes only the opaque request
reference, immutable `requested` lifecycle/revision, and the intent, snapshot,
and audit fingerprints. It exposes no actor, blob UUID, store/object reference,
integrity, size, media type, catalogue/application/job identity, counts,
timestamp, database row ID, path, locator, provider material, policy,
confirmation, or execution authority.

The declaration and journal remain transport-free, require-only, and
unconstructed by normal runtime. P3-06e does not call `stat()`, `open_read()`,
`put()`, or `request_delete()`. It does not enqueue a job, register a handler or
route, transition the blob, detach a binding, delete a row or file, or claim
that physical cleanup occurred. The existing blob-store deletion capability
remains unadvertised and its method remains inert.

## Consequences

- An orphan-like blob receives durable cleanup intent only after every current
  canonical reference family is proven empty.
- Any binding, import history, cleanup-job ambiguity, pending blob, schema
  drift, or database uncertainty retains the blob by default.
- LMS and compatibility consumers remain covered through their canonical
  Library item/version relation without unsafe substring searches.
- Exact replay preserves an auditable request without pretending a historical
  zero-reference snapshot is permanent deletion authority.
- P3-07 can add supervised execution without coupling filesystem/provider work
  to the request transaction.

## Rejected alternatives

- **Reuse source-retention cases:** those cases are lifelong direct-source
  binding histories and cannot represent managed-blob ownership.
- **Reuse application `known_blob`:** one recovery fact is not a general
  all-reference audit or actor-bound request.
- **Trust the generic ADR-0025 audit envelope:** aggregate count and expiry do
  not authenticate current relation families or durable state.
- **Search arbitrary legacy text for the blob UUID:** a matching string is not
  a typed relation, while a different encoding would be missed.
- **Parse or enqueue cleanup jobs now:** the request-to-job and execution
  protocol belongs to P3-07; any existing cleanup-job row therefore blocks.
- **Call the blob store after the audit:** SQL commit and physical/provider
  mutation need separate leases, retries, re-audit, and postcondition proof.
- **Treat exact replay as a renewed audit:** a historical request is durable
  evidence, not proof that references have not appeared since creation.
