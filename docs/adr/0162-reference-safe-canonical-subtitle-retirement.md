# ADR-0162: Reference-safe canonical subtitle retirement

**Status:** Accepted

**Date:** 2026-10-31

**Supersedes:** ADR-0090's caller-only transaction ownership and unconditional
same-track retirement. Its checked completion, caller contracts and retained-byte
requirements remain in force.

## Decision

Canonical Library subtitle replacement must not make exact working or retained
published course references undeliverable. Current LMS projection copies are
supported alternatives, not redundant canonical Library tracks.

Keep the existing four-argument canonical-subtitle helper and native count/error
result. It borrows an active caller transaction without starting, committing or
rolling it back. With an idle connection it owns only a short retirement
transaction. Unknown state refuses before row effects. Original connection and
WordPress principal remain fixed; this scope grants no new authority. Item and
version tables must be InnoDB. Lock the item before proving the exact ready
keeper and reading ordered current ready competitors for its normalized
language/timeline. Admit at most 1,000 competitors; malformed or excessive results
fail before retirement.

Retain any competitor carrying an `lms_upload_claim`, `lms_projection`,
`lms_source_subtitle_revision` or `lms_resource_copy_claim` metadata key,
regardless of its value. This also protects a claimed successor during a detached
The host revision handoff before its new pin exists. Malformed nonempty metadata
fails closed. Unmarked candidates require the existing checked authoring-adapter
reference decision under the retained current locks. An exact working or retained
published pin refuses retirement. Managed/referenced conflicts return
`subtitle_retirement_referenced`/409 without host identifiers; unavailable
reference authority retains its existing 503. Empty candidate sets return zero
without a reference lookup or retirement write.

Retire only the inspected identities, with exact native affected count and current
competitor-absence proof. Preserve the keeper, other tracks, unready records,
payloads, provider objects and bytes. Borrowed failure remains the caller's
rollback responsibility. Owned completion requires checked native controls and
idle proof; ambiguous completion is never success. No provider, filesystem,
cache or schema work belongs to this unit. Earlier ordinary form writes retain
their existing partial-save semantics.

## Limits

This guard does not replace the host's projection or source-revision workflow,
rewrite immutable snapshots, normalize installed alternatives or authorize
physical cleanup. Existing source-revision retirement and provider-readiness
questions retain their own evidence and disposition. It does not establish
coordination for every reference writer; physical external-media deletion remains
disabled. Local fixtures and native checks are separate from exact-package,
installed asset conversion and deployment acceptance.
