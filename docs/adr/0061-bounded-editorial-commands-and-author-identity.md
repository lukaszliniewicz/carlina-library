# ADR-0061: Bounded editorial commands and LMS author identity

Status: Accepted for implementation. Local verification and deployment are recorded separately.
Date: 2026-09-12

## Decision

Small editorial mutations use explicit commands rather than a partial payload
sent through the legacy full-form writer. The first metadata PATCH accepts a
finite scalar vocabulary, preserves omitted fields, requires the existing item
revision, and commits its item and localization effects together. The existing
POST/PUT form contract remains available. Its callers do not acquire PATCH
guarantees merely by adding a revision token.

Author, category and collection set changes use a distinct relation command with
explicit replace/add/remove semantics. Commands authorize the explicit principal
through existing item, recommendation and LMS boundaries and recheck the current
record before mutation. No read path repairs schema. Provider actions are never
inside a metadata transaction.

Activity publication is a separate, revision-checked command. It changes no
bibliographic columns or relations. Repeated explicit publication may create
another activity entry; uncertain provider outcomes are not automatically retried.
This does not introduce an outbox, a worker, or an exactly-once delivery promise.

MCP preview and execution consume the same normalized command vocabulary.
Canonical taxonomy field names have one shared normalizer with legacy aliases;
conflicting aliases are errors. Internal search uses `term`, while external
metadata search uses `query`. A contract version and deterministic tool-schema
hash identify the advertised interface independently of the plugin release.
Feature flags describe implemented interfaces, never caller permissions.
Clients refetch tool definitions or reconnect after a contract change; the server
continues to advertise no list-change notifications.

## Canonical author identity

Library owns author records and resolution of a WordPress user to a canonical
author. A separate contract-v1 LMS author-identity gateway may authorize only
that resolution for an explicit actor and course context. New-course context
uses global course-authoring authority; an existing course uses its current
management policy. A missing, incompatible, unready or malformed gateway does
not grant a fallback. Ordinary Library editors retain their existing neutral
author-ensure authority without requiring the host.

Resolution locks the existing WordPress user row inside a checked transaction
before inspecting or creating its canonical mapping. Generic author writes that
establish such mappings participate in the same locking convention. A caller's
transaction is never committed by a nested service. Duplicate mappings and
custom records carrying the same user ID require review; namesake custom authors
are not merged or retyped automatically. Lookups that fail cannot become creates.
No new identity table, implicit account, role grant or provider operation is
introduced by ensure.

Identity creation precedes the independently transactional course assignment.
A failed assignment retains the identity because another operation may already
reference it. Canonical IDs remain the contributor-assignment contract, and
public attribution never grants LMS management or learner access.

## Boundaries

This decision does not activate Phase 3 workers or rewrite all legacy mutation
paths. Media lifecycle, hierarchy, moderation, visibility and arbitrary dynamic
configuration remain outside the first scalar command. Their existing dedicated
authorities remain in force. Broad author-authority enrichment and contribution
indexing remain later work. The existing recommendation model in ADR-0060 is
unchanged; editorial selection does not assert a formal partnership.

The active implementation plan owns the exact command fields, sequence and
acceptance cases. The ledger records only completed checks and separately
records any release or migration evidence.

## TOC reference containment

Published author contributions are projected only from a current, verified TOC
snapshot whose source and content fingerprints still match. The normalized
author index alone is insufficient evidence. Existing parent-item discovery
and access policy still apply.

Until a TOC-aware merge is designed in D4, author merge refuses any source author
with draft or published TOC references. Draft and publication writes lock their
canonical author rows, including publication replay, to serialize with author
merge/deletion. This contains dangling stored IDs without rewriting historical
JSON or adding read-time repairs.
