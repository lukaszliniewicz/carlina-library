# ADR-0110: Finite legacy LMS owner maintenance witnesses

**Status:** Accepted (contract decision; implementation and verification are separate)

**Date:** 2026-10-07

**Extends:** ADR-0109. Ordinary projection, publication, item editing and the
existing unique reciprocal binding requirement remain unchanged.

## Decision

Extend the two fixed host maintenance families with explicitly selected
ownership witnesses for two persisted legacy shapes. Keep schema 1, its exact
manifest keys, the 32-item limit and existing preimage/replay/inverse contracts.
Existing `course`, `syllabus` and `attachment` selections still require exactly
one reciprocal owned binding. Neither new selection type is a Library entity
type or an ordinary authorization grant.

`course_root_alias` is a transitional witness accepted by marker repair and
accounted alias retirement. Its entity ID equals its course ID. Require exactly
one owned course claim and one owned top-level syllabus claim for the same item
and course, with no other primary claim. The item must already identify an owned
course root through its mode, course and entity-type markers. Existing nonempty
identity markers must agree; marker repair completes the canonical `course`
markers, never writes `course_root_alias`. Bind both complete claim rows into a
domain-separated digest and reprove them under the existing transaction locks.
Missing, linked, nested, additional or foreign claims refuse. This witness does
not make dual primary ownership a supported projection shape. The existing
revisioned publication workflow owns its eventual root/child split; preparing
and proving that conversion remains a separate gate.

`source_container` is accepted only by accounted alias retirement, with entity
ID equal to course ID. Require the migration-generated slug, draft/private/
unlisted state, root parent and zero WordPress owner, structural LMS mode, and
literal existing migration-container markers: true container flag, integer
course ID, owned sync mode and the migration manager. Primary entity markers
must be absent and no course, syllabus or attachment may claim the item.
Preserve the metadata bytes; do not manufacture a reciprocal entity identity.

A container requires at least one current media-source pin into its versions.
Admit the complete ordered source census, capped at 100 rows and 1 MiB of source
URL/reference text, then require every referenced version to belong to the
container and every referenced track to belong to the selected course. Bind
the full source and track rows into a domain-separated digest. The existing
complete version census and its limits still apply. Reprove item, versions,
course, claims, sources and tracks for apply, replay, verification and inverse;
unknown reads, quotas, missing tracks, foreign ownership or drift refuse.

These witnesses use current administrator and course-management authority.
Apply still changes only the selected family's field: compatible marker bytes
or an accounted `youtube_id` to NULL. It preserves all other item columns,
versions, course revisions, working references and publication history. No
provider, new item, schema, automatic trigger or physical cleanup is included.
Current item/course/version/reference locks coordinate with the admitted
writers; this is not universal reference-writer coordination. Global legacy
migration and other uncoordinated maintenance must be quiescent during cutover.

## Verification and remaining gates

Reuse the shared SQL-aware fault and private-CLI matrices; add positive witnesses
and meaningful malformed, drift and authority refusals without copying the
matrix for each shape. Prove real WordPress/MySQL and MariaDB apply, replay,
inverse, unchanged full-row references and both relevant lock race orders.
Freeze and accept the paired artifact before fresh installed planning.

The eight shared roots still need a separately reviewed canonical root/child
conversion. Ordinary publication is broader than marker repair and may perform
provider work; do not invoke it as an identity-only maintenance shortcut. This
decision authorizes no deployment or live write and does not close Maintenance M.
