# ADR-0051: Append protected source-retention facts and reviews in schema v10

- **Status:** Accepted; the journal it was made for is removed (ADR-0196), the tables stay
- **Date:** 2026-08-29
- **Plan:** P3-06b
- **Depends on:** ADR-0026, ADR-0027, ADR-0033, ADR-0045, ADR-0048, ADR-0050

## Implementation status

P3-06b is complete locally. This decision owns only the append-only schema
foundation, explicit migration, exact inspection, and package/database
evidence. It adds no
retention journal service, fact writer, policy evaluator, confirmation,
quarantine transition, cleanup request, provider operation, route, job, or
runtime construction. ADR-0052 now owns the completed fact/review journal, and
ADR-0053 fixes the completed P3-06d policy, confirmation, and atomic binding/case
quarantine protocol without changing this schema. ADR-0054 now owns the
separate schema-v11 managed-blob cleanup-request relation and leaves these
source-object histories unchanged.

## Context

ADR-0050 separates trusted source-loss facts, reviewed retention intent, and
later supervised execution. Its P3-06a contract now gives facts and reviews
different exact envelopes and different domain-separated fingerprints. A
durable foundation must preserve that separation too.

Before this decision, the source schema was v9 with seventeen tables. It
already had one
current source-object observation, one current catalogue binding per
item/version, immutable direct-delivery proof, and managed-import recovery
state. None of those rows is an appropriate retention journal: changing their
meaning would make scan or delivery state look like policy, and overwriting a
review into a case header would erase actor-bound history.

A two-table case/evidence design is therefore insufficient. It can retain
machine facts, but not multiple immutable reviews of those facts without either
mutating the case header or mixing structurally different fact and review rows
in a sparse polymorphic event table. P3-06d also needs an exact review receipt
and result snapshot if it later quarantines a binding without destroying the
opening binding history.

## Decision

### Append three source-object-binding-only relations

Source schema v10 appends exactly three ordered relations after the complete v9
surface:

1. `source_retention_cases` / physical suffix `source_retention_cases`;
2. `source_retention_evidence` / physical suffix
   `source_retention_evidence`; and
3. `source_retention_reviews` / physical suffix `source_retention_reviews`.

With the supported twenty-six-byte WordPress table prefix and fixed
`free_library_` component, their complete identifiers are 61, 64, and 63 bytes.
The evidence name intentionally reaches, but does not exceed, the MySQL and
MariaDB 64-byte identifier limit.

All three relations are limited to an exact `source_object` catalogue binding.
They contain no `target_kind`, managed-blob alternative, provider-object target,
or nullable source/blob union. P3-06e requires a different all-reference audit
and will define separate managed-blob cleanup-request persistence only after its
authority contract exists.

### Retain one lifelong case per binding

`source_retention_cases` contains:

```text
id                              bigint unsigned auto_increment primary key
case_uuid                       char(36) not null unique
case_fingerprint                char(64) not null unique
binding_uuid                    char(36) not null unique
source_object_uuid              char(36) not null
source_configuration_generation bigint unsigned not null
opening_binding_revision        bigint unsigned not null
opening_binding_fingerprint     char(64) not null
lifecycle_state                 varchar(24) not null default 'open'
revision                        bigint unsigned not null default 1
quarantine_review_fingerprint   char(64) null unique
quarantine_policy_fingerprint   char(64) null
quarantine_confirmation_fingerprint char(64) null
quarantined_binding_revision    bigint unsigned null
quarantined_binding_fingerprint char(64) null
created_at                      datetime not null
updated_at                      datetime not null
quarantined_at                  datetime null
```

Additional non-unique indexes are
`(source_object_uuid, lifecycle_state, id)` and
`(lifecycle_state, updated_at, id)`.

The case UUID is an opaque durable reference. Its server-derived case
fingerprint binds the complete immutable opening snapshot: exact binding UUID,
revision, fingerprint, source-object UUID, and source-configuration generation.
There is one lifelong case per binding rather than a partial-unique “one open
case” approximation. Later evidence and reviews append to that case; a future
resolution/reopening design must revision the same case explicitly rather than
creating concurrent active histories.

P3-06b creates no row and accepts no lifecycle transition. The reserved
quarantine fields are nullable as a group. P3-06d must define their exact finite
state invariant before writing them: one exact review, policy decision,
action-bound confirmation, resulting quarantined binding revision/fingerprint,
and server time must be persisted atomically with the binding transition. These
fields cannot record retain, acknowledgement, detachment, deletion, trash, or
blob cleanup.

### Append immutable trusted evidence

`source_retention_evidence` contains:

```text
id                                  bigint unsigned auto_increment primary key
case_id                             bigint unsigned not null
binding_uuid                        char(36) not null
source_object_uuid                  char(36) not null
binding_revision                    bigint unsigned not null
binding_fingerprint                 char(64) not null
source_configuration_generation     bigint unsigned not null
source_object_observation_revision  bigint unsigned not null
fact_kind                           varchar(32) not null
evidence_fingerprint                char(64) not null unique
created_at                          datetime not null
```

Its non-unique indexes are `(case_id, id)`,
`(binding_uuid, binding_revision, id)`, and
`(source_object_uuid, source_configuration_generation,
source_object_observation_revision, id)`.

The evidence fingerprint is exactly P3-06a's
`free-library/source-retention-evidence/v1` identity. A later trusted writer
must lock and reprove the case, current binding, source object, generation,
observation, and complete fingerprint material. An exact unique collision is a
zero-write replay only when every stored field matches. A fact has no actor:
adding one would make the same machine fact actor-dependent and would change the
established P3-06a identity.

### Append immutable reviewed intent

`source_retention_reviews` contains:

```text
id                         bigint unsigned auto_increment primary key
case_id                    bigint unsigned not null
evidence_id                bigint unsigned not null
binding_uuid               char(36) not null
binding_revision           bigint unsigned not null
binding_fingerprint        char(64) not null
evidence_fingerprint       char(64) not null
disposition                varchar(32) not null
actor_id                   bigint unsigned not null
review_intent_fingerprint  char(64) not null unique
created_at                 datetime not null
```

Its non-unique indexes are `(case_id, id)`, `(evidence_id, id)`, and
`(actor_id, created_at, id)`.

The review fingerprint is exactly P3-06a's
`free-library/source-retention-review-intent/v1` identity. A later writer must
authenticate the complete case/evidence/binding relation and explicit actor.
The only valid dispositions remain `retain`, `acknowledge_unavailable`, and
`quarantine_binding`, and a stored review remains intent rather than policy,
confirmation, permission, or execution.

### Duplicate identities deliberately and use no SQL foreign keys

The existing source boundary does not use SQL foreign keys as its trust
boundary. v10 follows that convention. Future writers must prove relations
under their own locks and transactions:

- case to exact source-object binding and opening snapshot;
- evidence to the case, binding snapshot, source generation, and observation;
  and
- review to the exact evidence, case, binding reference, and actor.

Duplicated UUIDs, revisions, and fingerprints are immutable authentication and
replay material. They are not convenience projections and cannot be accepted
from a browser, MCP client, job payload, route, or provider response without the
later trusted writer's full reproof.

### Keep persisted material bounded and non-secret

The three relations may not contain paths, locators, display labels, source or
store configuration documents, credentials or secret references, provider
responses, content digests, policy envelopes, confirmation plaintext, lease or
retry payloads, arbitrary errors, deletion reasons, handles, remote trash
identity, or cleanup authority. They do not change current source, observation,
binding, proof, managed-blob, application, item, version, LMS, or legacy rows.

### Preserve every v1-v9 preimage and migrate only explicitly

Schema v10 has twenty tables. Exact v1 through v9 descriptors and DDL remain
historical preimages. A populated, exact v9 installation is a valid predecessor;
existing application and direct-proof rows are never required to be empty.

An exact v9 ready marker with all three v10 tables absent reports an available
upgrade. Under the existing zero-timeout site advisory lock, apply must CAS the
marker to v10 `initializing` before DDL and append tables strictly as cases,
evidence, then reviews. A retained v10 initializing marker may resume only from
the absent suffix or an exact empty ordered prefix. It finalizes only after all
three tables are exact and empty and the v10 ready marker CAS/readback succeeds.

A v9 ready marker beside any premature v10 table, a non-prefix suffix, a
nonempty or altered new table, unknown table, unavailable inspection, marker
drift, DDL ambiguity, or failed readback remains write-free repair or bounded
retry state according to the existing migration contract. Ordinary preflight,
verify, bootstrap, activation/update, GET, and unconfirmed apply paths remain
DDL-free.

Current operational stores and journals must advance their exact readiness gate
from v9 to v10 so an explicitly upgraded installation remains usable. Pure
historical contracts keep the source-schema namespace they originally bind:
P3-06a retention review, catalogue binding, direct-proof identity, import intent,
and P3-05d reconciliation declarations do not rotate merely because new empty
relations were appended.

## Consequences

- Machine facts and human reviews remain independently immutable and replayable.
- One source binding cannot accumulate concurrent ambiguous retention cases.
- A later quarantine can preserve its exact review, policy, confirmation, and
  resulting binding snapshot without deleting opening history.
- Managed-blob cleanup cannot masquerade as a source-loss case.
- The explicit source-schema command remains the only DDL owner, and a normal
  plugin update remains additive and inert until an operator applies v10.

## Rejected alternatives

- **Two tables with review fields on the case:** overwrites actor-bound review
  history and cannot represent multiple exact reviews of evolving evidence.
- **One sparse fact/review event table:** MySQL application-only checks would
  make structurally different identities easy to confuse.
- **Polymorphic source/blob cases:** source loss and library-owned blob cleanup
  require different proof and reference-audit authority.
- **Multiple cases with an application-enforced single open case:** MySQL has no
  portable partial unique index, and duplicate active histories would be unsafe.
- **Put the review actor on evidence:** actor identity is absent from the trusted
  fact contract and must not change machine-fact replay.
- **Add foreign keys:** current authority depends on exact locked reproof and
  canonical snapshots; introducing inconsistent referential behavior in only
  these tables would not replace it.
- **Reuse binding, proof, application, or scan rows:** those relations own
  current delivery/import facts, not retention policy history.
