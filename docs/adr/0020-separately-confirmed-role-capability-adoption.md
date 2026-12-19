# ADR-0020: Adopt role capabilities as a separately confirmed saga stage

**Status:** Accepted\
**Date:** 2026-08-24\
**Target:** Phase 2 P2-05/P2-06\
**Clarifies:** ADR-0008, ADR-0011, ADR-0013, ADR-0014, and ADR-0017

## Context

Free Library already defines sixteen neutral capabilities and five additive role
templates, but it deliberately does not register, assign, persist, or check
them. The setup adoption plan contains a `role_capability_adoption` step, while
the current executable saga implements only visibility and catalogue-page
stages.

Making private circles, contributors, and organizational installations honest
requires an explicit path from semantic preset roles to existing WordPress
roles. It must not silently change host permissions, let the browser invent
capabilities, or make the new vocabulary authoritative before operation-level
policy migration. Existing command-version-one visibility journals and
command-version-two catalogue-page journals must remain readable and resumable.

## Decision

### Command-version-three envelope

Capability adoption uses command version 3 for the active-operation envelope.
Versions 1 and 2 retain their exact shapes and behavior; no role field is added
to either version.

An eligible operation may be upgraded explicitly:

- v1 → v3 only from stable `awaiting_next_step`, with visibility verified and
  the role step still planned; or
- v2 → v3 only from stable `awaiting_next_step`, with the role step still
  planned and the existing page stage preserved byte-for-byte.

Pending apply, rollback, or recovery work must finish, safely roll back, or be
server-proven drifted before preparation. Version 3 is never created by GET,
normalization, activation, upgrade, optional-host detection, or preset preview.
It is not downgraded.

Version 3 retains the complete version-one visibility and optional version-two
catalogue-page lifecycle. Their existing command payload versions remain
unchanged, but may address a matching version-three active operation. A role
upgrade must therefore not make an otherwise valid visibility or page confirm,
apply, resume, or rollback transition unavailable. The preparation endpoint is
not releasable on its own: it lands with finite role continuation and reversal
so it cannot occupy the journal's single active-operation slot indefinitely.

New flows prepare and complete role adoption before page adoption. The v2 → v3
transition exists solely so already stable page-aware operations can add the
new stage without being discarded.

### Administrator input and server binding

The protected setup API may return a bounded list of existing WordPress role
candidates for one selected non-organisation preset. For each semantic assignment key
declared by that preset—such as `owner`, `members`, `contributors`, or
`managers`—the server returns its fixed template and existing role choices.
Candidate role slugs and display names are protected setup data, capped and
sorted; raw capability maps are never returned.

Preparation accepts only an exact list of:

```text
assignment_key + existing role_slug
```

The server resolves `assignment_key → template` from the selected preset. The
client cannot submit a template definition or capability name. Conventional
fresh-WordPress defaults may be suggested—administrator for owner/
administrators, editor for managers, contributor for contributors, subscriber
for members—but they remain visible review choices rather than hidden
inference. Duplicate semantic assignments or duplicate target roles fail
closed, because silently unioning two templates would obscure intent.

`iarf_organization` exposes no role assignment stage. A matching organisation plan
remains zero-step/preserve-current, and optional host/BuddyPress/LMS
presence never selects mappings.

### Prepared private stage

While holding the existing per-operation advisory lock, preparation proves the
setup and prior-stage preconditions, verifies every selected role still exists,
and snapshots only Free Library capabilities in the selected fixed template.
Each relevant capability records one exact preimage: `absent`, `false`, or
`true`. Unrelated WordPress capabilities are neither copied into the journal nor
rewritten.

The private stage binds the semantic assignment, role slug, fixed template,
ordered additions, exact preimages, per-assignment status, verification, and
rollback lifecycle into the operation fingerprints. Its public DTO contains
only the bounded assignment key, role slug/display label, template name,
addition names/counts, and finite lifecycle results needed for administrator
review. It never exposes raw role capability maps, user IDs, arbitrary input,
confirmation hashes, or preimages.

### Confirmation, execution, resume, and rollback

Capability apply and rollback use their own one-use, short-lived confirmation
actions. Confirmation plaintext remains memory-only. Initial execution, resume,
and drift archival share the operation lock and durable journal checkpoints
used by the existing stages.

A prepared but unmutated role stage has an explicit no-write reversal. Once
role application begins, its retained progress determines the only safe resume
or rollback path. New operations complete role adoption before catalogue-page
adoption. A version-two operation upgraded after page preparation retains that
page stage and its existing actions exactly; when compensating an applied flow,
page rollback precedes role rollback, and role rollback precedes visibility
rollback.

Apply is additions-only in deterministic role/capability order. Before each
mutation, current state must equal the recorded preimage or the exact target
`true`; any third state, missing/replaced role, read uncertainty, or ambiguous
write fails closed. Each successful mutation is exactly reread and checkpointed
so interrupted work can resume from only finite preimage/target states.

Rollback runs in reverse order and touches only capabilities this operation
demonstrably changed. It restores `absent` with `remove_cap()` and restores
explicit `false` with `add_cap( $capability, false )`. A preexisting `true`
capability is never changed. Rollback proceeds only while the current value is
still the operation's target `true`; external edits or uncertainty make that
capability and stage unavailable rather than guessing.

The canonical policy service and existing host/WordPress/LMS checks remain
authoritative after assignment. Capability adoption prepares future migration;
it does not create a global bypass or silently change current access.

### Drift and old journals

Existing v1/v2 active rows and terminal summaries remain valid. A read path
does not backfill role data. Role drift may be archived only when it is the one
uniquely proven drift class. Simultaneous setup, visibility, page, role, or read
uncertainty remains unavailable. Terminal summaries stay redacted and do not
gain raw role descriptors.

## Compatibility and safety invariants

- No role/capability mutation occurs on plugin activation/update, GET/status,
  setup-state replacement, preset/exposure preview, or public runtime.
- Only `manage_options` administrators can inspect candidates or invoke role
  adoption; the operation actor must remain the current actor.
- The browser supplies no capability names or template definitions.
- The stage never creates, renames, deletes, or assigns users to WordPress
  roles. Invitations, registration, membership, and workspaces remain later
  work.
- Unrelated WordPress capabilities and all organisation role state remain untouched.
- Additions do not become authorization shortcuts until callers are separately
  migrated through the canonical policy boundary.
- Multisite remains unsupported by the first setup executor.

## Implementation sequence

1. Land the protected role-candidate and command-v3 preparation/readback
   boundary together with separately confirmed apply, exact verification,
   interrupted resume, bounded rollback, and retained v1/v2 visibility/page
   lifecycle tests. Preparation without this finite continuation is not a
   deployable intermediate state.
2. Add strict frontend DTO validation and review/apply/resume/rollback controls.
3. Run packaged neutral and organisation preserve-current evidence before treating role
   adoption as a fresh-install default.

## Consequences

The setup assistant can safely express which existing WordPress roles should
receive neutral Free Library capabilities without pretending that invitations
or native workspaces already exist. The journal gains a third version and more
finite state, but old active operations remain readable and resumable.

## Rejected alternatives

- **Assign templates during activation or upgrade:** operator intent is absent
  and existing sites could gain permissions silently.
- **Infer organisation mappings from installed integrations:** availability is not
  authorization or consent.
- **Let the browser submit capabilities:** this would turn a review UI into an
  arbitrary privilege writer.
- **Create new roles now:** existing-role mapping is sufficient for this stage;
  role creation, user assignment, registration, and invitations have distinct
  lifecycle and policy requirements.
- **Mutate command v1/v2 shapes:** exact journal validation would reject old
  resumable operations.
- **Treat false as absent on rollback:** WordPress role state preserves that
  distinction and exact rollback must do likewise.
