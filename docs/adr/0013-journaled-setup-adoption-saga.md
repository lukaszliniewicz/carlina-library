# ADR-0013: Journal setup adoption as a bounded saga

**Status:** Accepted\
**Date:** 2026-08-22\
**Target:** Phase 2 P2-05 and P2-06

## Context

ADR-0010 gives installation identity one protected, byte-exact revisioned writer.
ADR-0011 makes presets and exposure pure preview intent. Applying a preset to an
existing installation is a different problem: visibility options, WordPress
roles/capabilities, a catalogue page, installation identity, caches, and rewrite
state are separate durable domains. WordPress does not provide one transaction
across them, and `update_option()` is not an optimistic compare-and-swap.

Pretending that the installation-context revision governs every domain would
permit partial success, stale overwrite, or unsafe rollback. Adding a custom
operation table immediately would also widen the currently characterized split
between canonical database-service DDL and legacy migration DDL.

## Decision

Existing-install adoption is a protected, revisioned saga with a durable,
bounded journal. Its first store is the non-autoloaded private option
`free_library_setup_adoption_journal`, owned only by the adoption journal
service. The option uses byte-exact database compare-and-swap, verified readback,
explicit cache invalidation, one active operation, and at most 20 terminal
summaries. It may move to an append-only table only after DDL ownership is
consolidated through a separate migration decision.

The journal has schema version 1 and its own revision. An active operation has a
server-generated ID, revision, actor WordPress user ID, timestamps, allowlisted
preset ID, expected setup revision, canonical before/target/plan fingerprints,
finite status and reason codes, ordered finite step records, and a hash of an
opaque confirmation token. Responses never expose stored preimages, identity
name/slug, secrets, arbitrary input, database errors, or exception text.

The first slice persists preview/status only. It reads the protected setup state
and allowlisted current configuration, derives a deterministic plan, and records
no mutation step as completed. The organisational `preserve_current` may produce a verified
zero-step plan. No preset selection becomes a runtime mode.

Later apply commands accept only the operation ID, expected operation/setup
revisions, expected plan fingerprint, and the one-time confirmation token. They
reconstruct targets from the journal; the client cannot add mutation fields at
apply time. Retries verify completed postconditions and resume idempotently.
Unexpected current state marks the operation drifted instead of overwriting it.

Each reversible step records an exact preimage and target. Immediately before a
step, the engine proves its precondition; immediately after, it proves its
postcondition. Final verification rereads every owned target. Rollback runs in
reverse and restores a preimage only while current state still equals the
recorded target. Drift makes rollback unavailable rather than destructive.

The later visibility writer is narrowly allowlisted to
`free_library_catalogue_visibility` and `free_library_access_visibility`. It uses
conditional database mutation, exact readback, option-cache invalidation, and
Free Library's known public-cache semantics. It does not become a generic option
writer or synthesize arbitrary third-party option filters/hooks. The established
Settings API remains available and unchanged; concurrent external changes are
detected as drift.

Role/capability adoption remains optional and explicit. Preset role-template
labels are not WordPress role slugs. A later command must name existing role
slugs and approved templates, record each capability's absent/false/true
preimage, add capabilities only, and restore that exact state on a safe rollback.
It never invents a “single owner” by granting or revoking individual accounts.

Page setup is a later explicit command: preserve current, use an exact existing
page ID, or create one. A new page uses the current authorized administrator as
author, never user ID `1`. Safe rollback detaches the configuration and may
return an unchanged newly created page to draft; it never hard-deletes a page.

The first engine supports one WordPress site and fails closed on Multisite.
Supporting network/site scope requires a separate ownership decision.

## Command and result boundary

Initial commands are `installation_adoption.preview` and a protected status
read. Later finite commands are `installation_adoption.apply` and
`installation_adoption.rollback`, each version 1. Stable results contain only:

- schema and command version;
- operation ID/revision and finite status;
- allowlisted preset ID;
- before, target, and plan fingerprints;
- bounded step/verification/rollback summaries; and
- sorted finite reason codes.

Representative finite statuses are `previewed`, `applying`, `verified`,
`failed`, `drifted`, `rollback_pending`, and `rolled_back`. Representative
reasons include `invalid_command`, `setup_revision_conflict`,
`preview_expired`, `operation_busy`, `operation_revision_conflict`,
`confirmation_required`, `confirmation_invalid`, `journal_unavailable`,
`multisite_unsupported`, `option_precondition_conflict`,
`option_write_unverified`, `verification_failed`, `state_drifted`,
`rollback_drifted`, `no_changes_required`, and `iarf_preserve_current`.

## Compatibility invariants

- Preview/status adds no setting, role, capability, page, activation, policy,
  provider, source, public payload, host, LMS, BuddyPress, or MCP mutation.
- Organisation adoption preserves current exposure and role behavior unless a later,
  separately confirmed plan explicitly says otherwise.
- Existing activation and Settings API behavior remain until the page command
  and fresh-install lifecycle marker are proven through expand/migrate/contract.
- The journal is private, non-autoloaded, capability-protected, redacted, and
  included in later personal-data/retention analysis.

## Consequences

P2-05 proceeds as preview/status, exposure apply/rollback, then optional explicit
capability adoption. P2-06 adds the page command before changing activation.
Durable generic jobs/outboxes remain Phase 3; native workspace/account semantics
remain Phase 5; typed public command bridges remain Phase 8.

## Rejected alternatives

- **Use installation-context CAS for the whole preset:** it does not serialize
  options, roles, pages, caches, or concurrent Settings API writes.
- **Add a custom journal table now:** it expands a known DDL ownership split
  before consolidation is complete.
- **Call every step successful after a truthy write:** ambiguous outcomes and
  partial success require exact readback and resumable verification.
- **Blind rollback:** it can overwrite legitimate work performed after apply.
- **Infer WordPress roles from preset labels:** templates describe intent, not
  account assignment or a single-owner guarantee.
