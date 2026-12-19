# ADR-0119: Explicit current projection identities

Status: Accepted for the bounded retirement; verification and deployment are recorded separately.
Date: 2026-10-10
Supersedes: ADR-0006's inferred current ownership and ADR-0102's legacy-root withdrawal admission.
Depends on: ADR-0073, ADR-0110, ADR-0111, ADR-0118.

## Context

The finite migration has explicit ownership-marker and media repair tools, but
ordinary consumers still infer ownership from a course marker when the sync
mode is absent. Current projection lookup also infers entity identities, and
the publisher can separate an old shared course/syllabus root during ordinary
publication. Those transitional paths conceal incomplete current data and keep
conversion mixed into routine authoring.

The coordinated installation cutover can convert the known assets before those
paths are retired. Immutable publications and saved maintenance preimages remain
historical evidence; their decoding does not establish current ownership.

## Decision

The pure Library classifier has four current states: `standalone`, `linked`,
`owned` and `ambiguous`. A validated course marker and structural LMS flag with
missing or empty sync mode produces `ambiguous` with reason
`missing_lms_sync_mode`. It cannot invoke the projection gateway or receive
ordinary Library access through editor roles, membership, sharing or media
capabilities. Writes require explicit reconciliation. Existing malformed-marker
refusals remain distinct. Structural containers without an actual LMS marker
remain ordinary Library records.

Current owned withdrawal requires explicit owned classification and the same
course identity. It retains the existing caller transaction, revision checks,
field preservation and finite conflict results. Optional root identity markers
remain optional: a root with explicit owned course authority does not acquire a
new blanket five-marker requirement.

Projection lookup indexes complete explicit entity tuples only. It does not
infer entity type or ID from a source field, and duplicate tuples refuse. An
explicit course-root pointer may retain absent optional entity markers; present
markers must match. Owned child pointers require the exact entity type, entity
ID and source ID. A root cannot be overwritten as a syllabus child. The locked
row is admitted again before mutation, and archival requires the captured
current identity. Uncertain rows are retained.

the host's existing mutable rows require an exact `owned` or `linked` sync mode.
Missing, null, empty or malformed stored modes return the existing finite
unavailable result. Editor snapshots, previews and writers propagate it before
using the row. Creation defaults remain owned. Canonical linked membership uses
explicit relations; ordinary publication no longer repairs old physical parents
or splits shared root identities.

The reviewed marker-maintenance family remains an explicit exception for saved
preimage proof and finite repair. Missing sync mode is admitted only with the
matching positive course marker, exact reciprocal current binding, explicit
actor, compatible present markers and stale-safe transactional proof. The
existing missing-course exception still requires explicit owned mode and the
matching source identity. Transitional root-alias witnesses still require
explicit owned markers. No exception grants ordinary read or write authority.

Historical immutable snapshot decoding, deletion-reference guards and private
plan/inverse verification remain. They never rewrite old publications or infer
current policy. The current frontend consumes server classification rather than
reconstructing ownership from older response markers.

## Cutover and acceptance

1. Retain the verified expansion pair and its exact artifacts for conversion and
   recovery. Freshly census each installation under the operational holds.
2. Repair only reviewed finite identities and media aliases; separate shared
   roots through normal authenticated publication. Preserve immutable history,
   media references and provider originals, and verify ordinary callback effects.
3. Require no remaining active shared-root or inferred-owner dependency before
   deploying the contraction pair. Local source changes do not establish this
   installed precondition.
4. Verify explicit owned, linked, ambiguous and neutral behavior, locked identity
   drift, maintenance preimage/inverse compatibility and native publication and
   withdrawal boundaries. Run the final paired package and dev/browser gates,
   then promote the same accepted artifacts with restore-tested recovery.

This is one upstream migration stream. It adds no runtime legacy switch, second
backend, automatic read-time repair, schema rewrite, provider mutation or physical
media cleanup. Broader Library legacy families and public-release decisions keep
their own maintenance gates.
