# ADR-0103: Canonical-only initial Library import media

Status: Accepted for this bounded implementation; verification and deployment are recorded separately.
Date: 2026-10-07
Supersedes: Only ADR-0079's bare item-field YouTube import exception.
Depends on: ADR-0076, ADR-0077, ADR-0080

## Context

Initial host import still accepts an unversioned Library item `youtube_id`
when its canonical selector finds no usable primary. Editable root responses
already derive this alias from versions, but nested editable responses expose
the stored field. The complete current candidate-set admission introduced by
ADR-0080 makes the additional stored-field lock comparison unnecessary once
import consumes only canonical media.

## Decision

Editable roots and children share the existing ready, usable, nonsuperseded
main/dub primary selector, ordered by primary preference then version ID.
Library retains its media-type-specific playback eligibility. The nested
`youtube_id` response alias is the selected YouTube version's source value, or
null when the selected primary is another source or no usable primary exists.
Keep nontrashed version history and other editable input aliases unchanged.
Ordinary reads do not convert or backfill stored state.

The host initial import persists media fields only from its selected canonical
version. No selected primary means empty recording fields and no file-version
pin; a bare Library item alias cannot supply a recording. Keep the host's own
syllabus YouTube projection, derived from the pinned selected version. Remove
the Library compatibility column from import's item lock and comparison.

Retain the existing owned transaction, explicit-principal policy, sorted item
and selected-version locks, and complete current version-set re-selection.
Compare every consumed descriptor, including a selection of no primary, before
LMS writes. No new authority, provider operation or parallel admission path is
introduced.

## Consequences and limits

The initial importer no longer depends on Library's stored `youtube_id`.
This does not remove that column or its remaining writer, reconciliation,
conversion, restoration and owned-projection consumers. Existing bare-only
assets require the explicit reconciliation/conversion path and verified upgrade
readiness before deploying this changed import behavior; do not silently omit
their recordings or repair them on GET.

The reviewed finite dev selection already has exact canonical identities and
matching primary winners, so a no-op conversion is unnecessary there. This is
not evidence that every historical installation is converted. Local fixtures,
native acceptance, installed readiness and deployment remain distinct.
