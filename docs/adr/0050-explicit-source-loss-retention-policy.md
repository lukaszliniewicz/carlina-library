# ADR-0050: Separate source-loss evidence, retention review, and destructive execution

- **Status:** Accepted as a rule; its implementation is removed (ADR-0196)
- **Date:** 2026-08-29
- **Plan:** P3-06
- **Depends on:** ADR-0025, ADR-0027, ADR-0032, ADR-0033, ADR-0048, ADR-0049

## Implementation status

P3-06a is complete locally. It adds only a pure, require-only, path-free
source-retention review contract. P3-06b is complete locally under ADR-0051: it
appends the inert protected schema-v10 case, evidence, and review foundation.
ADR-0052 fixes P3-06c's database-journal and detached-provider composition
boundary. P3-06c.1's locked database-only fact journal, P3-06c.2's detached
local stat composition, and P3-06c.3's immutable actor-bound review append are
complete locally. P3-06d is complete locally under ADR-0053 as the first policy,
confirmation, and reversible quarantine transition. Managed-blob reference audit,
dedicated packaged retention evidence, and every executor remain separate.
P3-06e is complete locally under ADR-0054 with a schema-v11 all-reference audit
and immutable cleanup-request state only. Normal runtime requires but does not
construct, register, or advertise a retention or cleanup writer or operation.

## Context

The source stack can already distinguish several kinds of degraded authority:
a source may be disabled or removed, its configuration generation may drift, a
connector may be unavailable, an exact provider stat may report one object not
found, an immutable observation may conflict with current bytes, or a later
scan may omit a previously observed object. Those facts are not equivalent.

An externally retained direct binding deliberately continues to point at the
reviewed source object. Current delivery fails closed when its source,
configuration, observation, admission, or opened bytes no longer match, but it
does not mutate the binding. Managed-copy applications and blobs have a
different ownership and lifecycle boundary. ADR-0049 may retain one exact known
application-keyed blob after an interrupted import, but grants no cleanup
authority.

Conflating these facts with a deletion decision would make a transient mount,
credential, network, or provider failure indistinguishable from intentional
removal. Inferring disappearance from scan membership would be worse: a bounded
or failed scan is evidence about that scan, not proof that an earlier object no
longer exists. A safe policy therefore needs three deliberately separate
layers: trusted facts, reviewed retention intent, and supervised execution.

## Decision

### Preserve state unless an explicit bounded action is proven

The default consequence of missing, incomplete, stale, unavailable, malformed,
or absent retention state is **retain**. No scan, delivery, reconciliation,
setup, route, job, or compatibility path may infer catalogue deletion, binding
detachment, blob cleanup, provider trash, or source-registration removal.

The first source-loss vocabulary is binding-level and non-destructive. It may
record or review only:

- `retain` — preserve the binding and its catalogue relation unchanged;
- `acknowledge_unavailable` — retain the binding while recording that a human
  reviewed its current unavailability; or
- `quarantine_binding` — request a later exact transition from an active direct
  source binding to the existing fail-closed `quarantined` state.

Neither acknowledgement nor quarantine deletes or detaches the binding,
changes the item/version target, copies bytes, mutates a source registration,
or grants provider cleanup. There is deliberately no `delete`, `detach`,
`trash`, or blob-cleanup disposition in the P3-06a contract.

### Keep trusted facts distinct from reviewed intent

P3-06a defines two exact schema-v1 documents in one inert contract.

The trusted fact binds an exact opaque source-object binding reference, the
binding's source-configuration generation, the pinned source-object observation
revision, and one finite fact kind:

- `source_disabled`;
- `source_registration_absent`;
- `stale_generation`;
- `connector_unavailable`;
- `object_not_found`;
- `observation_conflict`; or
- `scan_omission_review_only`.

Only a later trusted composer may classify and submit those facts. The pure
contract neither probes a source nor accepts paths, locators, source or object
identifiers, database row ids, provider responses, or timestamps. Its
domain-separated fingerprint is derived server-side and is never accepted as
caller-supplied output.

The reviewed intent separately binds the exact opaque binding reference, one
trusted evidence fingerprint, one of the three non-destructive dispositions,
and one explicit positive WordPress actor. Its own domain-separated fingerprint
is also server-derived. A reference, fact, actor claim, or review fingerprint is
not authentication, authorization, confirmation, or execution permission.

Every later store or transition must reprove that the binding is a current
`source_object` binding, authenticate its complete canonical material, and
rederive the referenced source, generation, object, observation, and current
fact under its own lock. The pure contract cannot establish those database or
provider truths.

### Give absence evidence finite strength

An exact `object_not_found` from the correctly configured provider may later be
treated as authoritative evidence that this one remote or local object was not
found at the instant of the probe. It is still not deletion permission and must
be rechecked before any consequential transition.

All other fact kinds are weaker:

- disabled, absent registration, stale generation, and connector unavailability
  prove that the application cannot currently establish source authority;
- observation conflict proves that current evidence no longer matches the
  admitted immutable observation; and
- scan omission proves only that one completed reviewable scan did not contain
  the earlier observation.

None of them proves that catalogue state, a managed blob, or a provider object
should be deleted. Scan omission remains explicitly review-only even when it is
repeated.

### Append protected retention state instead of reinterpreting source rows

P3-06b will advance the explicit source-schema target to v10 by appending
protected retention-case and evidence tables. It will not overload
`catalogue_sources`, `source_objects`, scan membership, bindings, managed blobs,
or application recovery fields with mutable policy meaning. Exact v1-v9 shapes
remain upgrade preimages, and ordinary reads remain DDL-free.

P3-06c will add a trusted fact writer which snapshots and reproves the complete
binding/fact relation without performing an action. P3-06d may add a separately
confirmed, exact-replay quarantine transition only. Detachment and hard deletion
remain unavailable.

P3-06e will define a separate managed-blob reference audit and cleanup-request
state. A cleanup request must prove that no active, quarantined, historical, in-
flight, recovery, LMS, or compatibility relation still references the blob.
Even then it is a request for later execution, not a provider delete call.

P3-06f will provide packaged MySQL and MariaDB evidence for fact replay,
retention defaulting, drift refusal, quarantine idempotency, and reference-audit
fail-closed behavior. P3-07 remains the sole owner of externally supervised
filesystem/provider execution, leases, retries, and verified postconditions.

### Keep provider trash semantics connector-specific

P3-06 adds no WebDAV or Nextcloud request. Nextcloud trash is not a generic
`DELETE` side effect: it needs connector-specific identity, capability,
idempotency, conflict, retention, and verified trash-bin postcondition rules
after the WebDAV source and future writable-storage contracts exist. A selected
source root also does not imply upload or trash authority. Remote trash remains
a later provider operation, while retain/quarantine policy stays shared across
local and remote sources.

## Checkpoints

1. **P3-06a:** pure exact source-loss evidence and non-destructive retention
   review intent; no state or I/O;
2. **P3-06b:** append-only protected source-schema-v10 retention journal;
3. **P3-06c:** trusted database/provider fact classification and immutable
   evidence writer; no action;
4. **P3-06d:** separately confirmed exact direct-binding quarantine, with no
   detach or deletion;
5. **P3-06e:** managed-blob all-reference audit and cleanup-request state, with
   no physical cleanup; and
6. **P3-06f:** focused pure, database, fault, replay, and packaged-engine
   evidence.

## Consequences

- Temporary infrastructure failure cannot silently erase catalogue or storage
  state.
- Operators can distinguish a reviewed retention choice from a machine-observed
  availability fact.
- Direct bindings can later fail closed through a reversible quarantine without
  losing their exact provenance or target relation.
- Managed-blob cleanup gets its own complete reference audit instead of being
  smuggled into source-loss handling.
- Local mounts, Nextcloud/WebDAV, and future providers share policy vocabulary
  without pretending their deletion mechanics are interchangeable.

## Rejected alternatives

- **Delete or detach on scan omission:** bounded scan membership cannot prove
  object disappearance or operator intent.
- **Treat disabled or unavailable as missing:** configuration and transport
  failures are not provider absence.
- **Put `delete` in the review contract but leave it inert:** accepting the
  vocabulary would create premature durable intent before reference and
  execution semantics exist.
- **Reuse managed-import recovery fields:** one known application-keyed blob is
  not a general retention case or orphan record.
- **Call provider delete during policy handling:** database decisions and remote
  side effects need separate locks, leases, retries, and postcondition proof.
- **Make Nextcloud trash the generic model:** writable WebDAV/Nextcloud authority
  is connector-specific and does not exist yet.
