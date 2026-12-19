# ADR-0089: Required hierarchy and reference completion

**Status:** Accepted

**Date:** 2026-10-05

## Context

The full-form hierarchy saver built inherited access defaults from unchecked
reads, accepted malformed child-write results, and detached children without
proving the stored result. Its reference helper deleted every relationship family
for a parent and ignored replacement failures. The generic reader also mixed
bibliography links into the editable reference list. LMS-linked resources depend
on that display path and must remain visible under their existing authority.

## Decision

Require checked current parent/child inheritance, membership and flat-media reads
before constructing payloads or selecting version removals. Failed or malformed
facts cannot supply public defaults. Preserve existing healthy inheritance and
terminal detach/delete semantics; missing or foreign children retain the existing
permission refusal. Child saves require an exact native positive item identifier,
and deletion requires exact true. Stop later work and invalidate partial-save
caches on failure.

Detach is a conditional single-row operation. Preserve extra metadata exactly, including
canonical LMS link markers: removing only part of that marker can manufacture
ambiguous ownership. Compare the previous metadata bytes and parent in the write
predicate, then check the exact detached tuple. Metadata conversion belongs to an
explicit migration. Zero changed rows is successful only when current readback proves it.

The canonical item writer owns ordinary reference replacement, using its existing
relationship transaction/savepoint boundary. Validate the ordered list and target
existence before deleting only `reference` rows. Preserve ordered duplicates and
verify the complete resulting sequence. Bibliography, LMS and unknown families
remain untouched. Retire the structure service's duplicate raw writer.

Generic reference presentation admits only ordinary `reference` and passive
`lms_linked` rows. Target metadata policy remains mandatory; an edge grants no
access. Bibliography retains its typed reader. LMS-owned parents retain their
write refusal, and no new route, policy grant or LMS mutation path is introduced.

## Limits

Hierarchy and the complete form remain partial saves. This does not add a global
transaction, revision fence, provider compensation, schema or generic executor.
Borrowed reference transactions retain their outer owner. An error after an
applied commit cannot guarantee restoration of the old reference set. Legacy
asset normalization, wider reference-writer coordination, remaining caller effects
and analyzed PHP coverage remain maintenance work. Local source and database
evidence is distinct from packaged or deployed acceptance.
