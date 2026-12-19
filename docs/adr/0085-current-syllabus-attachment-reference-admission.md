# ADR-0085: Current syllabus attachment reference admission

**Status:** Accepted

**Date:** 2026-10-04

**Decision scope:** host draft attachment persistence through the existing
syllabus replacement writer. Producer implementation and acceptance remain pending.

## Context

Both pinned source-only MySQL/MariaDB rows reproduce two dangling-reference saves
through actual `update_syllabus()`: independent Library deletion commits after the
actor START and before its first application read/DML, yet primary and curated
option item/version references commit successfully. The eight-case experiment
verifies exact complete deltas and cleanup before failing the desired invariant.
Shape normalization and the course revision lock do not protect Library identity.

Submitted direct version pins are ignored. Existing physical pins are carried from
stored rows, while new attachments keep zero. Options distinguish omission from an
explicit replacement; empty normalized options encode as SQL NULL. A repair must
preserve these semantics rather than teach the old form to author physical media.

## Decision

Add `IARF_LMS_Library_Attachment_Reference_Admission`, a focused host owner called
by `replace_attachments_for_scope()` after existing normalization/data preparation
and immediately before its insert/update. It accepts the actual prepared attachment
and normalized options; ignored submitted direct pins never enter admission.

Collect positive primary/option item IDs and positive stored legacy/option version
IDs. Deduplicate and sort known item IDs, then version IDs. Reference-free metadata
returns success without requiring Library. Positive references require an active
caller transaction proved through the existing optional Library transaction-state
helper and current InnoDB readiness for the consumed canonical tables. Use the
existing WordPress-prefixed Library items/item_versions tables. No cache may supply
current readiness, identity or membership proof.

Use checked shared current primary-key item reads, then version `id,item_id` reads,
retaining locks through the caller's completion. Validate echoed positive IDs,
complete scalar rows and driver diagnostics. Every option version must belong to
that option's item. Stored legacy pins require current existence independently;
do not infer a new association between them and a changed primary/option pointer.
Do not change physical metadata, ready/source/role selection or option pin lists.

Clean missing targets or valid foreign option membership return
`syllabus_library_reference_changed` with status 409. Unavailable helper/schema,
non-InnoDB engine, missing active proof, failed/throwing lookup or malformed evidence
return `syllabus_library_reference_unavailable` with status 503. The existing caller
receives the required error and rolls back; there is no attachment write, revision
advance or success hook for failed admission. A later failure in a multi-row save
must retain the caller's existing rollback of its earlier writes.

The owner performs no DML, DDL, provider call, transaction control, policy grant or
serialization. It does not replace course management authorization, Library delivery
policy, published snapshot validation or readiness. Keep it in normal host
PHPStan/security scope and normalize new code to full WordPress standards without
expanding baselines or blanket formatting the CourseService.

## Acceptance and limits

Retain fourteen reference and four working-media controls on both native engines.
Adapt the eight syllabus cases: healthy/carry/clear saves must remain healthy;
deletion-first must return the exact 409, roll back and preserve the complete host
preimage while retaining committed Library absence. Sequential post-save deletion
refusal remains 409 with zero controls/DML.

Add bounded actual independent deletion attempts after primary and option admission
and before attachment DML. They must demonstrate retained canonical lock protection,
finite established deletion failure, zero deletion DML/rollback, then a valid actor
commit. Check exact full 33-table deltas, idle hooks, session/principal/cache/Cron/
private-file restoration and disposable teardown. Focused checks cover missing,
malformed, foreign, failed and throwing proof, deterministic read order, independent
legacy pins, neutral no-reference behavior and zero controls/writes from the owner.

This proves the selected identity/membership boundary and a bounded timeout schedule,
not arbitrary deadlock freedom, universal writer order, queued deletion resumed after
commit, complete syllabus atomicity, borrowed caller ownership, installed host,
REST permissions, policy freshness or provider bytes. Wider Course lifecycle,
subtitle successor finalization, installed publication, performance measurements,
legacy conversion/retirement and Maintenance M closure remain separate work.
