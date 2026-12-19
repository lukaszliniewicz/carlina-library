# ADR-0130: Canonical-only ordinary item media input

Status: Accepted for this bounded implementation; verification and deployment are recorded separately.
Date: 2026-10-15
Supersedes: ADR-0104's retained flat main/subtitle compatibility branch only
Depends on: ADR-0105, ADR-0113, ADR-0122

## Context

The hierarchy mapper still builds media versions and infers deletions from flat
main/subtitle selectors when a canonical array is omitted. Current editor
selection already maintains canonical versions and explicit replacement IDs, but
its child submission also forwards transient selectors. This leaves two write
representations and makes an omitted array capable of selecting destructive
compatibility behavior.

## Decision

Ordinary item input rejects the presence of `file_version_id`, `source_type`,
`source_value`, `subtitle_version_id` or `subtitle_language` on an active item
node, including when the value is empty or NULL or `versions` is also present.
The existing admission boundary returns `rest_legacy_media_input`, HTTP 400 and
the exact field path before that save's persistence. It recursively checks the
existing four child groups within the existing depth bound. Terminal detach or
delete children retain their existing admission rules.

The editor retains transient selection state for its controls and omits these
five item-level fields from child submissions. Canonical `versions` and explicit
`delete_versions` remain the write representation. An omitted versions array
stays omitted; an empty array is an empty upsert list. Neither causes inferred
media removal. The hierarchy mapper removes its flat reconstruction, default
subtitle language and associated cleanup reads. Root REST `source_type` and
`source_value` remain read-only projections of the canonical primary version.
Per-version source fields remain writable within their existing authority.

Validation does not descend into or prune opaque `extra_data` or per-version
metadata. The existing writer and media lifecycle continue to own authorization,
version identity, explicit deletion, lineage, subtitle history, reference guards,
transactions and provider effects. No stored asset conversion is inferred from
input rejection. Historical import/recovery and canonical read projections keep
their separately accepted contracts.

## Limits

Full-form saves retain their established partial-completion behavior; this does
not add a transaction across parent and sibling saves. Role, MIME, readiness and
language normalization remain separate maintenance work. Other retired root
metadata that is currently ignored does not become a new rejection family here.
Native, packaged/browser and installed acceptance remain separate evidence.
