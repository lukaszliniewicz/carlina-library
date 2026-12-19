# ADR-0070: Recoverable attached-file trash

Status: Accepted for the bounded file-command implementation; verification and deployment are recorded separately.
Date: 2026-09-30
Supersedes: ADR-0067's default predecessor retention and old-reader availability while a version is trashed.

## Decision

Attached main/dub file versions receive explicit trash, list-trash, restore and
expired-file purge commands. Catalogue-item deletion is outside this change.
Existing complete-form deletion remains a permanent operation; it must not be
described as recoverable trash. The explicit commands provide the safer MCP path.

Trash preserves the attached version ID, bytes, TOC and annotations. Its
`readiness_status` becomes `trashed`; a version-owned `file_trash_v1` record in
existing source metadata records the actor, UTC timestamps, retention and prior
primary/source state. No schema migration or read-time writes are needed.
Ordinary catalogue, edit, reader and download paths exclude trash. An old reader
URL cannot serve a trashed file, even with a previously issued capability.
Restore reuses the same identity and may run after expiry until purge commits.
It must not overwrite another primary/source selected since trashing.

PDF and EPUB replacement share the existing verified staged-file, revision,
idempotency and lineage contract. New replacements trash the predecessor for
30 days by default; an explicit null retention keeps it indefinitely under the
existing superseded-version behavior. A positive retention override is bounded
to 1–3650 days. Existing retained predecessors are not retroactively expired.
Replacement rollback restores the predecessor and trashes the displaced
successor. Restoring a superseded predecessor uses rollback, not an independent
restore that could create two current editions. TOCs and annotations are never
copied to a different file's pagination or EPUB locations.

## Expiry and physical cleanup

The deadline means eligibility for explicit purge, not automatic deletion.
This tranche registers no expiry worker and does not activate the deferred
source-platform cleanup or remote-original trash operations. Purge must prove
current edit authority, revision, expiry and existing LMS/derivation reference
guards; annotations also prevent purge. A referenced expired file stays retained.
In particular, replacement lineage can block predecessor purge; this change does
not erase that lineage to make a cleanup request succeed.

Successful purge stages the established durable deletion tombstone with its
receipt and revision in one transaction. Provider cleanup follows commit;
failure retains the existing retry state and must not be reported as completed
physical deletion. Provider-managed assets may be physically deleted by this
explicit command. External originals, claimed LMS media, subtitle/transcript
history and source-platform bindings gain no new deletion authority.

## Boundaries and acceptance

REST and native MCP share the same canonical service. Mutations require exact
revision and actor-bound idempotency; MCP retains its explicit execution
acknowledgment. Previews perform no provider I/O or writes. Trash listing requires
item edit permission, is paginated and omits provider locators and raw metadata.

Acceptance covers default/indefinite retention, reversible identity, stale and
cross-item rejection, replay, rollback, primary collision, expired purge and
reference refusals, provider failure, delivery denial and full-form reattachment
guards. Local fixtures and source changes do not deploy or mutate live content.
