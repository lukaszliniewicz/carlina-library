# ADR-0164: Prepared source-subtitle revisions with immutable predecessors

Status: Accepted for implementation; verification and deployment remain separate.
Date: 2026-10-31
Depends on: ADR-0009, ADR-0073, ADR-0111, ADR-0161, ADR-0162

## Context

The dedicated host source-subtitle workflow retains useful source identity,
expected-hash/revision fences, targeted translator grants and two-plugin retry
receipts. Generic media replacement does not preserve those guarantees.

Its Library admission instead assumes a positive owning item and primary version.
The host additionally requires a track claim that current uploads do not create.
Current working captions include item-less uploads and canonical references;
neither an item nor primary status identifies the mutable course-source binding.
The old Library implementation also quarantines the predecessor. A published
snapshot can still select that exact ID, while Library's delivery sink correctly
requires its current readiness to remain ready. Merely widening admission would
therefore make a previously obstructed workflow break published delivery.

## Decision

1. Retain the dedicated revision endpoint, source/track IDs, expected course
   revision and Library hash, actor-bound idempotency, audit and reconciliation.
   The same-process Library revision contract becomes version 2; host checks
   that exact capability before preparing a new operation. REST input remains
   unchanged. Existing committed receipt fingerprints remain replayable.
2. the host's prepared revision journal and exact current source binding own the
   mutation authority. Add the optional contract-v1 authoring-gateway operation
   `authorize_source_subtitle_revision(prepared_revision_id, revision_key, user_id)`.
   It requires the original actor, prepared journal, unchanged course revision,
   exact processing source fence and ready default track. It rechecks the current
   manager or the exact saved active source-subtitle grant and enabled target
   language. Staff-based manager checks bypass the ordinary relationship cache
   and use a current locking read; existing administrator and course-manager
   compatibility policy is preserved. Current locking reads retain relevant rows
   during the Library unit.
   Missing, unhealthy, malformed or denied authority never falls back. The new
   method is required only for this operation, preserving other gateway-v1 callers.
3. Library independently proves its exact ready protected-local canonical VTT
   predecessor, language/timeline and hash. Item zero, non-primary status, reference
   lineage and lack of an upload claim are valid existing shapes. They grant no
   authority. The caption language remains the course source language; the target
   language selects a translator grant rather than changing the replacement's
   language. No old provider bytes or original file need modification.
   host and Library share the canonical two-MiB byte ceiling. The host rejects
   oversize input before preparing a journal and hashes the same complete bounded
   upload bytes used for validation; the legacy fingerprint remains unchanged.
4. Create a new owned, item-less, non-primary canonical successor for the host's
   selected source. Keep the complete predecessor row, readiness, primary flag,
   original metadata and bytes unchanged. The host alone rebinds its working source
   and performs existing dependent-target invalidation and revision advancement.
   Published snapshots and their delivery policy remain unchanged. Both version
   IDs stay protected by the immutable Library revision receipt.
5. One Library operation owner handles bounded upload validation, optional private
   archival and canonical local staging outside SQL, followed by an owned checked
   version/audit transaction. Its Media Service entry remains a narrow facade.
   Refuse borrowed/unknown transactions before effects. Retain original principal,
   driver, provider configuration and staged-file identity; host authority
   locks precede Library receipt/predecessor locks. Prove native acknowledgments,
   require transactional versions, receipt and configuration-option storage,
   complete postimages and commit, including a fresh persisted receipt. No provider
   call or target-body read occurs while SQL is owned. An after-commit proof must
   permit another request to have completed host reconciliation already.
6. Preserve the old request fingerprint and finite receipt fields. An identical
   committed request returns its receipt before staging. Missing new authority on
   an unaudited old caller is unavailable, rather than a definitive rejection of
   a possibly recoverable prepared operation. Ambiguous commit or context drift
   retains staged copies and returns reconciliation-pending failure. Never infer
   rollback from an exception or compensate through a replacement connection.
   host cancellation/rejection recovery locks the same prepared journal first
   and requires a clean native zero-row current Library receipt read before it
   may restore the source. A concurrent committed receipt preserves the handoff
   for finalization instead of allowing cancellation to strand it.
7. Source-revision archival explicitly retains its newly created copies on
   partial failure. Existing archive callers retain their established behavior.
   Returned local/archive copies survive failed or racing revision attempts for
   explicit reconciliation; no new physical-cleanup path is introduced. Normal
   receipt replay creates no copies. Canonical version/audit idempotency does not
   promise provider-creation deduplication for simultaneous attempts.

## Acceptance and limits

Require source and native fault proof for item-less/non-primary and referenced
predecessors, unchanged published predecessor delivery, exact source/hash/revision
fences, current/revoked grants, malformed or missing gateways, borrowed transactions,
false acknowledgments, connection/principal drift, retained failed copies and
commit/retry reconciliation. Reuse the existing fault matrix where its invariant
is unchanged. Combine expensive native/package checks on the frozen paired candidate.

There is no new schema, generic command executor, worker, provider connector,
automatic item creation or provider-original deletion. Local declaration and
acceptance do not establish deployment. Physical cleanup and ordinary CBC
retirement keep their separate gates.
