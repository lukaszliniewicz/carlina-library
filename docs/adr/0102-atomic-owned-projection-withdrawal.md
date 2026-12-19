# ADR-0102: Atomic owned-projection withdrawal

Status: Accepted for this bounded implementation; verification and deployment are recorded separately.
Date: 2026-10-06
Depends on: ADR-0006, ADR-0068, ADR-0076

## Context

The host publication withdrawal still hides its Library root through the legacy
ordinary item REST endpoint before starting its course transaction. That endpoint
correctly denies edits of LMS-owned roots, including administrator edits. A fixture
that substitutes a successful REST response cannot establish this integrated path.
The old compensation also cannot provide atomic course/root visibility.

## Decision

The host owns one short, admitted withdrawal transaction. It requires an idle
connection, the explicit current actor, management authority on the locked course,
the expected working revision, a current published lifecycle and no active
publication candidate. Current native reads distinguish absence from failed or
malformed evidence. Courses, course revisions, localizations and course languages
must be transactional.

Library exposes an additive internal `withdraw_projection(course, revision, root)`
boundary through its existing projection service. A small separate implementation
requires the caller transaction and transactional item storage, locks the exact
root, proves matching owned or legacy-owned course markers, and checks an explicit
entity/publication revision when present. Standalone, linked, ambiguous, foreign,
detached and stale explicit markers refuse. Legacy markers need no automatic
rewrite. Only root status, unlisted flag, content revision and modification date
change; exact native readback preserves every other root field. An already hidden
matching root returns its current revision without another write.

The same transaction returns the course to draft and published working language
states to approved. The immutable last-public revision pointer, snapshot rows,
Library graph, versions, credits and ownership bytes remain. Linked courses leave
their canonical Library resource untouched; a course without a root needs no
Library call. An older Library lacking the additive method refuses with finite
unavailability. There is no ordinary REST fallback, permission exception, provider
call, schema repair or independent Library transaction.

Checked precommit failures roll back the proved owner. A failed or lost commit
acknowledgement is unknown: no rollback, REST compensation or success effects
follow the commit attempt. This adds no receipt store; a stale-revision retry
retains its existing conflict and the caller inspects current state. Existing
activity/cache notifications and caption cancellation remain after proved commit;
their durable completion is separate maintenance debt.

## Verification and limits

Shared fault fixtures cover ownership, native-result faults, caller preservation,
rollback and uncertain completion. Native acceptance uses actual public withdrawal,
Library REST denials, persisted observer witnesses and both database engines,
including commit-then-lost-response cases. It does not prove provider cleanup,
all publication races, installed readiness, legacy sync retirement or deployment.
