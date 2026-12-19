# ADR-0161: Subtitle reference attachment preserves occupied tracks

**Status:** Accepted; verification and deployment are recorded separately.

**Date:** 2026-10-31

**Clarifies:** ADR-0090's canonical-track invariant for the foreign-reference
branch of media save, with ADR-0117's separate exact-version readiness boundary.

## Decision

Attaching a foreign ready subtitle is not authority to replace another ready
version. A positive target item may admit the reference only when no other ready
subtitle occupies its effective normalized language and timeline. Omitted fields
inherit the current source under the existing locked authority checks. An exact
existing reference may retain its identity.

Prove current competitor absence before writing and again after the complete
reference postimage. An occupied track returns
`media_reference_subtitle_track_conflict`, HTTP 409, before any reference write.
The operation neither quarantines competitors nor converts or moves bytes.
Equal hashes and different lineage do not waive this admission rule.

Keep the existing short transaction ownership: owned failure rolls back on its
original connection; borrowed SQL and rollback responsibility remain with the
caller. Principal or driver drift grants no continuation. Advisory-lock
reentrancy belongs to the acquiring connection, and final release uses that
connection even after global context changes.

## Limits

This closes new ambiguous reference admission; it does not choose keepers for
existing groups. Current working and immutable published LMS delivery both require
the exact Library version to remain ready. The older canonical replacement helper
does not inspect those pins. M-03 must reconcile that existing replacement risk
and prove exact references before installed track retirement. No published pin,
provider original, deletion authority or delivery-readiness rule changes here.

Item-less staging remains outside the positive-item track invariant. These
database proofs establish neither provider availability nor deployed acceptance.
