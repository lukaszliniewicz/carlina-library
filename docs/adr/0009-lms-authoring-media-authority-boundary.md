# ADR-0009: Separate LMS authoring and media authority boundary

**Status:** Accepted\
**Date:** 2026-08-22\
**Target:** Phase 1 P1-05 and P1-06; reliability follow-up in Phase 3

## Context

ADR-0006 makes the host authoritative for immutable published LMS
projections. Free Library still contains a second family of direct host
dependencies on protected mutation and working-media paths: upload-context
validation, working-copy download permission, LMS reference checks before
Library deletion, interrupted-upload claim recovery, and broad legacy LMS
manager overrides. Those callers read host-owned tables or invoke host
classes directly.

The projection gateway cannot safely absorb this family. Published snapshot
access is immutable and reader-facing; authoring authority depends on mutable
course, language, media-track, source, revision, and upload-context state. Giving
one gateway both responsibilities would widen its readiness surface, make a
working-state failure hide otherwise valid published material, and blur the
boundary between immutable delivery and editorial work.

Mixed plugin versions are normal. The host and Library must remain independently
upgradeable without falling back from a present-but-broken authority to a more
permissive local rule. The host owns LMS state and policy, while Library owns its
catalogue items, media-version rows, bytes, storage, and delivery implementation.

## Decision

The host exposes a separate, additive, read-only
`IARF_LMS_Library_Authoring_Gateway` contract v1. The existing
`IARF_LMS_Library_Gateway` v1 remains the sole published-projection authority and
is not changed by this decision.

The authoring gateway owns only these finite operations:

- readiness for the host authoring/media dependency set;
- course-authorized, typed media-upload preflight;
- mutable working-media read authority;
- inspection of host references that must block Library item/version deletion;
- validation of host linkage for a bounded interrupted-upload claim; and
- the four explicitly named legacy global authoring decisions currently consumed
  by Library item creation, group hardening, staged-media claims, and localization
  publication.

It does not expose a host REST API, write LMS or Library state, move bytes,
invoke storage providers, publish a revision, commit a media track, or replace the
existing source-subtitle revision service.

### Contract and response boundary

The class exposes `contract_version()`, request-cached read-only `readiness()`,
and operation-specific methods with fixed public signatures. Readiness validates
the exact callable service shape, controlled migration state, database version,
and the courses, syllabus, attachments, course-languages, media-tracks,
media-sources, and course-revisions tables.

Every result is a schema-v1 finite envelope. It includes only normalized input
identity, typed decision/status/reason values, the minimum revision/source ID
needed by a Library caller, or deterministic reference-ID summaries already
required for a deletion conflict. It never exposes credentials, provider
references, URLs, arbitrary course rows, revision payloads, SQL errors, exception
text, stack data, or user/profile data.

Malformed input, a missing or incompatible dependency, pending migration, schema
uncertainty, query failure, malformed persisted payload, or provider exception is
`unavailable` or denied. None can produce an allow result.

### Split responsibility for working delivery

The host may authorize only the current mutable graph: the course, caller, course-
level translator assignment, ready media track, and ready media source. Library
must separately verify that the bound Library-owned version exists and is ready
before delivering it. An authoring-gateway allow is therefore necessary but not
sufficient for byte delivery.

Gateway v1 deliberately preserves the existing course-level translator rule: a
translator assigned to any course language can reach a ready working source for
that course. This is compatibility evidence, not a new least-privilege ideal.
Binding translator authority to the exact track language requires an explicit
later policy decision, migration/communication plan, and parity evidence; it is
not smuggled into this extraction.

Published or retained archived delivery never uses the authoring gateway. It
continues through the immutable projection gateway and its current policy.

### Library adapter and degradation

Free Library consumes the provider only through a validating
`Free_Library_LMS_Authoring_Adapter`. The adapter validates the advertised
contract, method signatures, readiness and operation envelopes, allowed keys and
types, finite decisions/reasons, sorted ID sets, and exact request/response
identity binding. It catches failures and maps safe results to the existing
caller-owned response shapes.

When the new gateway class is present but incompatible, unready, malformed, or
throwing, the affected operation fails closed. A local table/class fallback is
never attempted.

For one mixed-version compatibility cycle, the adapter may use a legacy path only
when the gateway class is genuinely absent and the complete operation-specific
old contract is present. The fallback lives inside the adapter, not scattered
across controllers and services. A partial old contract also fails closed.

### Rollout

1. The host ships the additive, passive gateway and cross-repository contract
   tests. Existing Library versions continue using their old calls.
2. Library ships the validating adapter and moves one protected operation family
   at a time, with ready/unready/malformed/mixed-version matrices.
3. Host-first is the preferred deployment order. Library-first remains safe
   only through the complete-gateway-absent legacy adapter.
4. After at least one supported compatibility cycle and deployment evidence, the
   direct legacy host table/class reads may be removed from Library.

The installation-context and feature-registry projections may report gateway
availability for diagnostics. They are never authorization inputs.

## Consequences

- The host owns interpretation of its mutable schema; Library stops reconstructing
  it in upload, delivery, deletion, claim, and global-authoring callers.
- A host authoring outage can temporarily deny editorial work or retain a
  recoverable claim, but cannot widen access or delete provider data on uncertain
  authority.
- Published projection availability is isolated from mutable authoring readiness.
- Library remains responsible for local version readiness and byte delivery.
- The legacy course-level translator scope remains visible debt instead of an
  accidental contract change.
- Reference inspection remains read-then-act and cannot make cross-plugin state
  atomic. Reservation, retry, outbox, and reconciliation belong to Phase 3.
- Broader collaboration semantics belong to Phase 5; MCP/Abilities exposure must
  consume this same adapter in Phase 8.

## Rejected alternatives

- **Extend the projection gateway:** mutable authoring dependencies would make
  unrelated published reads unavailable and conflate two authority lifecycles.
- **Let Library keep querying host tables:** this preserves schema coupling and
  makes mixed-version readiness impossible to validate centrally.
- **Fall back whenever the gateway errors:** a present-but-broken authority is an
  outage, not permission to use a broader legacy rule.
- **Move Library bytes or rows into the host:** host owns LMS policy, not the
  catalogue/storage implementation.
- **Tighten translator scope during extraction:** desirable least-privilege work
  still requires an explicit compatibility and product decision.
