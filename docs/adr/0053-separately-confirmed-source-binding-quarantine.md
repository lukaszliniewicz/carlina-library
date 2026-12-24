# ADR-0053: Quarantine one exact reviewed source binding through current policy and confirmation

- **Status:** Superseded by ADR-0196
- **Date:** 2026-08-31
- **Plan:** P3-06d
- **Depends on:** ADR-0027, ADR-0031, ADR-0032, ADR-0048, ADR-0050, ADR-0051, ADR-0052

## Implementation status

P3-06d is complete locally. The require-only pure contract, locked journal
operations, detached one-stat composer, bounded fault/replay suites, package
wiring, and runtime inventory implement this decision. No normal-runtime
construction, route, browser or MCP surface, job, provider write, detach,
delete, trash, blob cleanup, or source-registration mutation was introduced.

## Context

P3-06c can establish database and detached local-provider facts and can append
immutable actor-bound review intent. Neither operation grants permission or
changes a binding. ADR-0051 deliberately reserved one all-null quarantine
field group on the lifelong retention case so the first action could preserve
the exact review, policy, confirmation, and resulting binding identity without
overwriting the immutable evidence or review rows.

A quarantine action cannot rely only on that history. The binding, source,
configuration generation, object observation, and current fact may change
after review. In particular, a prior provider `object_not_found` result cannot
be treated as permanently current. Conversely, re-running a confirmation
authority after a successful commit would make an exact replay depend on an
external confirmation which may correctly have expired or been consumed.

The existing `quarantined` binding state already fails closed in resolution
and delivery. Moving an exact active binding into that state is reversible and
preserves its item/version and source-object relation. It is therefore the only
action P3-06d needs; detachment and deletion would cross a materially different
ownership and recovery boundary.

## Decision

### Accept only one exact quarantine command

The require-only quarantine contract accepts an exact schema-v1 command with:

- the opening active binding reference;
- one immutable `quarantine_binding` review-intent fingerprint;
- one explicit positive WordPress actor who is requesting execution; and
- one opaque confirmation reference issued by a separate trusted authority.

The command carries no fact kind, evidence document, policy decision,
confirmation decision, path, locator, source or object database identifier,
provider response, timestamp, new binding fingerprint, or case mutation. The
journal loads the immutable review row and its evidence itself. The confirming
actor may differ from the review actor; both identities are bound into the
policy and confirmation decision material, and policy must authorize the
explicit confirming actor. This decision does not introduce a two-person
approval rule.

### Keep policy and confirmation as distinct trusted authorities

The quarantine journal receives two optional trusted in-process dependencies.
They remain unconstructed in normal runtime.

The policy producer receives the explicit confirming actor and the exact
current item/version, opening binding, case, evidence, fact, review, and review
actor context. The journal also derives a domain-separated action-audit
fingerprint over the opening and resulting binding references plus the
resulting binding's creation/update principals and timestamps. It must return
the pure schema-v1 decision for operation
`catalogue.source-binding.quarantine`. The decision is non-cacheable, uses a
`wp_user` principal, and has a server-verifiable domain-separated fingerprint.
Only an exact allowed decision may continue.

The confirmation producer is called separately and only after policy allows.
It receives the opaque confirmation reference, confirming actor, exact action
`quarantine_binding`, and the same context plus the accepted policy
fingerprint. It must return an exact confirmed decision for the same operation,
subject, principal, review, evidence, fact, action, and policy. Denied or
expired confirmation fails without a write. A malformed, throwing, mismatched,
or unavailable authority fails closed.

Neither authority is inferred from a fingerprint or caller claim. The
fingerprints authenticate the exact decisions returned by the injected trusted
producers; they do not replace those producers on the first transition.

### Reprove the current fact immediately before transition

Under the existing binding-scoped zero-timeout advisory lock and an owned
transaction, the journal must authenticate:

- the exact active canonical source-object binding and audit fields;
- the complete source object, source registration when present,
  configuration, immutable direct-delivery proof, generation, and observation;
- the open revision-1 lifelong case and immutable opening fingerprint;
- the selected immutable evidence; and
- the exact immutable `quarantine_binding` review and both actors.

It rederives database fact precedence. An exact match to the reviewed evidence
may continue without provider I/O. A different fact, no longer true database
fact, malformed relation, or drift requires a new evidence/review cycle and
causes no write.

When database precedence produces no fact and the reviewed fact is one that
P3-06c can establish through a local provider (`object_not_found`,
`connector_unavailable`, or `observation_conflict`), the journal may return
only an action-bound local-stat authority. A detached composer must re-resolve
the exact server admission immediately before exactly one `stat()`, perform no
open or byte read, and return an action-bound typed receipt. Finalization
reacquires the lock and repeats the complete database, case, evidence, and
review proof. The receipt must still match the exact command and relation and
must rederive the reviewed fact. An observed match is no fact and cannot
quarantine. Non-local or scan-omission evidence has no executable provider
composer in P3-06d and fails closed.

Policy and confirmation are evaluated only in finalization after this current
fact proof. Provider I/O never occurs while the SQL transaction is open.

### Mutate only the binding and its lifelong case atomically

An accepted transition derives the canonical quarantined binding server-side:

- binding UUID, item, item version, source-object UUID, and source generation
  remain unchanged;
- the managed-blob relation remains null;
- state changes from `active` to `quarantined`;
- binding revision advances exactly by one;
- the binding fingerprint is rederived from the complete canonical material;
- `created_by` and `created_at` remain unchanged; and
- `updated_by` becomes the confirming actor while `updated_at` uses one server
  UTC timestamp.

The same transaction advances the existing case from open revision 1 to
quarantined revision 2 and fills its reserved group with exactly the selected
review fingerprint, accepted policy fingerprint, accepted confirmation
fingerprint, resulting binding revision/fingerprint, and the same server
timestamp. The immutable case opening snapshot, evidence, review, proof, source
object, source registration, configuration, item, and version are not changed.
Both accepted authority fingerprints nest the action-audit fingerprint. This
uses the existing reserved case fields while durably binding the complete
resulting binding audit tuple and shared transition timestamp without a schema
change.

Both updates use exact compare-and-set predicates followed by complete
readback. A partial transition, zero or multiple affected rows, unexpected
field, collision, commit uncertainty without an exact durable result, or
readback mismatch rolls back or returns conflict/unavailable without repair
writes.

### Make completed replay independent of expiring authority

An exact repeat uses the original active binding reference, review fingerprint,
confirming actor, and confirmation reference. If the database already contains
the exact quarantined revision-2 case and matching quarantined binding, the
journal authenticates their complete durable relation and rederives the
expected allowed policy and confirmed confirmation fingerprints from the
stored immutable context. That rederivation reconstructs the nested
action-audit fingerprint from the durable binding and case; coherent edits to
the creation audit or shared action timestamp therefore cannot masquerade as
an exact replay. It then returns the same redacted success with zero writes and
without calling either authority again or reproving a provider fact.

This exception exists only for a proven completed transition. A partial case
or binding state, a different actor or confirmation reference, altered review,
policy, confirmation, result binding, or timestamp, or malformed audit state
is conflict. It must never be treated as replay or repaired implicitly.

### Keep the result and composition private and bounded

The success result may expose only the opaque case reference and revision,
`quarantined` lifecycle, the resulting opaque binding reference, and the
review, policy, and confirmation fingerprints. It exposes no actor, item,
version, source, object, path, locator, provider response, fact provenance,
timestamp, database row identifier, or mutable authority.

The contract, journal operations, and detached local-stat composer remain
require-only and transport-free. P3-06d does not register or advertise a
runtime caller.

## Consequences

- A reviewed but stale provider failure cannot quarantine a binding.
- Policy permission and human confirmation remain independently auditable
  inputs to one reversible action.
- Delivery fails closed through the existing quarantined binding state without
  losing provenance or changing catalogue ownership.
- Exact retry remains available after a confirmation expires, but only for the
  already-proven durable result.
- Future unquarantine needs its own reviewed, policy-bound, confirmed inverse
  transition; it is not silently implied here.

## Rejected alternatives

- **Treat review intent as execution permission:** review deliberately has no
  current policy or confirmation authority.
- **Accept a caller-selected fact:** canonical shape cannot prove the fact is
  current.
- **Reuse a prior P3-06c stat receipt:** it is not action-bound or necessarily
  fresh enough for a consequential transition.
- **Hold SQL locks during provider I/O:** provider latency and failure do not
  belong inside the database transaction.
- **Issue and immediately consume confirmation inside one journal call:** that
  would make confirmation ceremonial rather than separately established.
- **Re-run confirmation on exact replay:** an already-committed action must not
  become uninspectable when its one-time authority expires.
- **Detach or delete after quarantine:** quarantine is a fail-closed reversible
  state, not ownership transfer or erasure authority.
