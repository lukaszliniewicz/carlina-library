# ADR-0105: Ordinary canonical media input

Status: Accepted for this bounded implementation; verification and deployment are recorded separately.
Date: 2026-10-07
Depends on: ADR-0096, ADR-0103, ADR-0104
Supersedes: ADR-0104's retained child YouTube alias forwarding only

## Context

The converted editor submits canonical version upserts and explicit saved-owner
deletion IDs. Ordinary saves still synthesize versions from a YouTube alias and
infer attachment removal from an empty alias. REST normalization also discards
present-null aliases before admission. A later child alias could therefore follow
earlier parent or sibling mutations.

## Decision

Ordinary REST and direct item-service creates/updates reject either `youtube_id`
or `item_youtube_id` when present, including null and empty values. REST checks
raw parameters before mapping; the item service checks before input preprocessing
or persistence. Existing writable/schema and private cover guards retain their
own ordering. Direct hierarchy saves validate the complete child envelope before
child or reference mutations.

A shared stateless validator walks only `structure`, `auxiliary`,
`related_materials` and `children`. It retains the existing 256-level bound.
Positive-ID child detach/delete operations ignore stale child media and descendants
using the existing terminal semantics; the depth guard still precedes that skip.
Failures expose only a finite group/index/field address, never the supplied value.

Remove ordinary alias synthesis, alias-triggered detachment and their dedicated
attachment lookup. Canonical `versions` remain upserts: omission, including an
empty array, does not delete media. Explicit `delete_versions` continues through
the existing owner, lineage, reference, caption and transaction lifecycle. The
REST schema documents these operations and staged `file` input; it is advisory,
not newly bound as full write-route validation.

## Limits

The checked current canonical YouTube projection remains. The stored column,
LMS projection, reconciliation, conversion apply/inverse and diagnostic consumers
require separate retirement and supported-upgrade evidence. This decision does
not remove flat main/subtitle compatibility or separate translation mapping,
grant new authority, add whole-form atomicity, or authorize deployment or live
asset/provider writes. YouTube video originals remain references.
