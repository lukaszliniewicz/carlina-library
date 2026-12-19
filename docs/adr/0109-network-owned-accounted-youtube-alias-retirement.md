# ADR-0109: host-owned accounted YouTube alias retirement

**Status:** Accepted (contract decision; implementation and verification are separate)

**Date:** 2026-10-07

**Extends:** ADR-0107/0108 with an explicit owner-maintenance operation. Their
ordinary edit, selected conversion, historical recovery and publication contracts
remain unchanged.

## Decision

The host owns a finite CLI maintenance family for selected reciprocal owned Library
identities. It reuses the existing private-plan, current-principal, course-policy,
installation, whole-item/course/binding preimage and owned-transaction engine used
for identity-marker repair. Keep the marker facade, schema and command compatible;
share the implementation through a fixed two-family engine, not an arbitrary
patch executor or a new global Library edit override.

The new family is `lms_owned_youtube_alias_retirement`, schema 1. Its command is
`wp iarf-lms library-owned-youtube-aliases plan|apply|verify|restore`, using the
existing bounded binding tuples, private manifest/digest, expected-home and
explicit mutation confirmation. A marker plan cannot be used as an alias plan or
vice versa. The existing maximum of 32 selected identities remains.

Admission requires complete canonical ownership markers and the current unique
reciprocal owned host binding. This operation does not repair those markers.
A non-null alias must have an exact eligible ready canonical main/dub YouTube
counterpart with literal canonical flags. Missing, invalid, ineligible,
noncanonical or uncertain evidence refuses; no version is synthesized. Already
null aliases may be retained as no-ops. Bind the complete bounded version census
(maximum 100 versions and the existing selected-conversion text budget) into the
private plan and reprove it under current locks for apply, replay and recovery.

Apply changes only `items.youtube_id` to NULL. Preserve every other item column,
including content revision and modification date, all version rows, host
media/bindings/course revision, and published pointers/payloads. This is retirement
of redundant storage metadata with unchanged canonical content, not publication
or a Library content edit. Reuse Library's existing per-item storage lock API,
then the fixed native owned transaction and current item/version/course/binding
locks. Reprove the entire batch before writes and require exact native readback.
Active or unknown caller transactions refuse before acquiring operation locks.

Replay and exact inverse use the reviewed private plan's complete before/after
proofs and unchanged versions. Mixed or drifting states refuse. Inverse restores
only the original literal alias and is an explicit recovery exception, not an
active mirror writer. It adds no version removal, provider operation, persisted
job, schema migration or receipt table. Existing commit-unknown, rollback and
cache-completion distinctions remain; private plans are recovery evidence, not
serialized policy grants or an immutable database receipt.

## Remaining gates

Prove both finite families on actual WordPress/MySQL and MariaDB, including marker
compatibility, unchanged versions/publications/revisions, inverse/replay, finite
fault containment, authority drift and storage-lock contention. Then freeze the
paired release candidate and prepare a fresh installed plan and recovery proof.
The existing Library artifact can be reused if its bytes remain unchanged.

Bare-only owned conversion, compatibility-column removal, provider originals,
full-form atomicity and universal reference-writer coordination remain separate.
This decision authorizes no deployment, live write or automatic trigger.
