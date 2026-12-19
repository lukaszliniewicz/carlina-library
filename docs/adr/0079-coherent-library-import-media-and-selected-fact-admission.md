# ADR-0079: Coherent Library import media and selected fact admission

**Status:** Accepted

**Date:** 2026-10-03

**Decision scope:** the host's initial Library course import, its media projection
and current selected-row admission. This extends the maintenance sequencing in
ADR-0073 and does not retire ADR-0076/0077 compatibility fields.

## Context

The importer could pin the first non-subtitle version while copying Drive, URL,
filename or encryption from another row. Subtitle ID, Drive locator and language
could also come from different rows. YouTube was copied without a version pin,
and a child's legacy item field could override a canonical version. Current
ownership/readiness locks did not compare mutable locators under the same ID.

## Decision

Extract a pure import selector. Select one usable ready `main`/`dub` version by
primary descending, then positive version ID ascending. Accept the established
source types `google_drive`, `url`, `youtube`, `local_file` and `media_library_id`,
and reject blank/sentinel source values and a positive PDF replacement marker.
Do not use transcript or translated-document rows as original media. This is
import selection; it does not replace Library's media-type-specific playback
policy or normalize every historical asset.

Copy all primary fields from that row and pin its exact ID, including YouTube.
Only its provider-specific locator is projected. Select one usable ready subtitle
on the primary timeline with the same deterministic order; without a primary,
use the original timeline. Copy subtitle ID, Drive locator and language from that
one row. Missing legacy timeline defaults to `original`, and an absent subtitle
language retains `en`. Do not infer translated variants or provider alternatives.

Canonical primary media takes precedence over the child's legacy `youtube_id`.
When no usable primary is present, retain the existing bare item-field read for
this compatibility window. Compare that consumed value with the current locked
item row. This exception creates no version pin and remains conversion/retirement
work; it does not certify a missing or quarantined canonical media set.

Keep the existing owned transaction, explicit-principal policy, sorted item locks
and globally sorted selected-version locks. Extend the selected locking reads to
include consumed source, filename, encryption, language, primary, timeline and
replacement-marker facts. Compare every descriptor, including repeated item or
version identities. Preserve exact opaque values before persistence sanitizers.
Malformed state is unavailable; changed facts return the existing finite conflict
before LMS writes. No provider work, additional transaction or cached proof is
introduced.

## Consequences and limits

A pin and its copied fields now have one row owner. Selected rows cannot change
those admitted facts while the existing locks are held. This does not fence the
complete candidate set: new rows or promotion of an unselected row require a
separate coordinated selection proof. It also does not close author, taxonomy,
hierarchy, derived-cover, independent policy-input or duplicate-import races.

Sync and publication retain separate selectors and admission boundaries until
reviewed. Do not declare asset conversion, consumer retirement, installation
readiness, endpoint acceptance or deployment from this bounded local repair.
