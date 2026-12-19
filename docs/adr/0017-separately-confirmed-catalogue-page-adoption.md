# ADR-0017: Configure the catalogue page as a separately confirmed adoption stage

**Status:** Accepted\
**Date:** 2026-08-23\
**Target:** Phase 2 P2-06a\
**Clarifies:** ADR-0013, ADR-0014, ADR-0015, and ADR-0016

## Context

Free Library activation currently creates and publishes a page containing the
`[free_library]` shortcode, assigns it to WordPress user ID `1`, writes
`free_library_page_id`, and flushes rewrite rules. Existing installations may
instead have selected a different page through the established Settings API.
The page option controls canonical catalogue URLs, router/rewrite behavior,
SEO, and public-cache invalidation.

ADR-0013 already represents `catalogue_page_configuration` in a neutral setup
adoption plan and requires an explicit choice to preserve the current setting,
use an exact existing page, or create a page. The version-one active operation
does not yet carry page intent, page preconditions, provenance, verification,
or compensation state. Adding optional fields to that exact-key schema would
make existing active journals malformed. A separate page journal would instead
split one adoption across two locks and two sources of truth for the same page
option.

## Decision

Catalogue-page configuration is a separately prepared, separately confirmed,
crash-resumable stage within the existing bounded adoption saga. The private
option remains one schema-version-one journal. Existing command-version-one
active operations and terminal summaries remain readable, execute their
existing visibility commands unchanged, and are never rewritten by GET/status.

### Explicit preparation and version transition

Add `installation_adoption.prepare_catalogue_page` version 1. It accepts only
the exact active-operation bindings plus one finite page choice:

- `preserve_current`;
- `use_existing` with one positive WordPress page ID; or
- `create_new` with no client-supplied title, content, status, author, slug, or
  metadata.

Preparation is the sole command that accepts page intent. While holding the
shared per-operation advisory lock, the service rereads the journal, setup,
visibility result, `free_library_page_id`, and any selected page. It permits an
in-place transition only for a page-bearing, `awaiting_next_step`,
command-version-one operation whose setup and completed visibility evidence
remain exact. Organisational preserve-current operations have no page step and are never
eligible. The still-planned optional role/capability step does not block page
configuration; it remains independently unimplemented and honestly planned.

The transition records canonical page intent and exact preconditions, adds
finite page-stage verification, rollback, and creation-provenance state,
recomputes the target and plan fingerprints, and changes only the active
operation's command version to 2 through the existing byte-exact journal CAS.
The operation ID, actor, setup binding, prior visibility evidence, and journal
schema version do not change. A command-version-two operation cannot be
downgraded or prepared with a different choice; changing intent requires safe
page rollback where applicable, proven-drift archive where eligible, and a new
adoption preview.

The protected active-operation DTO remains redacted but must be reviewable after
a browser reload. It exposes the finite page choice kind, finite page-stage
status, and either `null` or the recorded positive page ID plus bounded display
title needed to identify the selected/current/created page. It does not expose
authors, content, slugs, provenance values, raw page snapshots, timestamps, or
option preimages. Terminal summaries retain no page descriptor.
After a reload, the assistant requires an explicit local acknowledgement of
that protected descriptor before it exposes page or later visibility
confirmation controls. The acknowledgement creates no confirmation, token,
journal write, or other server request.

The protected setup controller separately exposes a bounded, read-only
catalogue-page candidate list to `manage_options` administrators. Each entry
contains only the positive page ID and bounded display title of a currently
published WordPress page containing the Library shortcode. The result reports
whether it was truncated. It performs no write, does not imply that a later
prepare will succeed, and never exposes content, author, provenance, option
preimages, or page snapshots. Preparation remains the authoritative locked
revalidation.

### Confirmation and execution

Extend the existing one-time confirmation boundary with finite
`apply_catalogue_page` and `rollback_catalogue_page` actions. Applying or
rolling back accepts only the exact operation/journal bindings and confirmation
token. It accepts no page choice or page data. Add
`installation_adoption.resume_catalogue_page` version 1; as with visibility
resume, its payload contains no action or token and the durable pending state
selects the only authorized continuation.

All page prepare, initial execution, resume, rollback, and proven-drift archive
paths use the same zero-wait per-operation advisory lock from authoritative
reread through journal finalization. A busy or ambiguous result fails closed
before a token is consumed or another page is created.

The page executor implements exactly these choices:

- `preserve_current` verifies the exact recorded absent-or-present page option
  and performs no page or option write;
- `use_existing` requires the selected object still to be a published
  WordPress `page` containing the exact Free Library shortcode and never edits
  that page; and
- `create_new` creates only the fixed localized `Catalogue` page containing
  `[free_library]`, published by the authorized operation actor. It never uses
  user ID `1` and accepts no presentational fields from the client.

Preparing, confirming, applying, resuming, or rolling back the page stage
additionally requires that the current positive WordPress user ID equal the
operation actor. Creating a published page requires `edit_pages` and
`publish_pages`; drafting the exact created page also requires its ordinary
`edit_post` check. That same current actor becomes `post_author`. The existing
`manage_options` REST boundary remains necessary but is not treated as page-edit
or publishing authority by itself. Existing visibility commands retain their
current operation-sharing behavior; this stronger principal binding is local to
the page stage.

The executor preserves an absent option separately from a present value,
conditionally changes only `free_library_page_id`, invalidates its option cache,
performs the established public-cache bump, schedules the existing deferred
rewrite flush behavior, and verifies exact readback. This is not a generic
option or post writer and it does not synthesize arbitrary third-party hooks.

### Creation provenance and recovery

A create operation records a durable `create_pending` checkpoint before calling
the WordPress post API. The created page receives one private deterministic
operation provenance marker and a canonical creation snapshot. A retry may
adopt only one uniquely matching marker whose page still matches that snapshot.
It never searches for or adopts a page merely because its title or shortcode
looks similar.

Zero marker matches after an unresolved create attempt, multiple matches, an
unexpected page type/status/author/content change, a deleted page, an ambiguous
post result, or an unverifiable marker fails closed and creates no replacement.
This rule intentionally prefers an operator-resolvable orphan over duplicate or
misattributed pages. A completed post creation or option write that preceded a
process exit is recovered from the durable phase, provenance, exact current
state, and idempotent verification.

### Safe rollback and ordering

Page rollback first detaches the configuration by restoring the exact recorded
option preimage, and only while the current option equals the recorded target.
For `use_existing`, rollback never edits the page. For `create_new`, it may then
return the page to draft only when the unique provenance marker remains and the
page is byte-for-byte equivalent to its recorded creation snapshot apart from
the narrowly expected WordPress fields. It never deletes a page. Any operator
edit or ambiguous state makes drafting unavailable and reports finite drift.

A verified page stage remains independently rollback-capable. Visibility
rollback is unavailable while the page stage is applied; the page must first be
rolled back safely. Page rollback does not silently roll visibility back. A
page apply that proves the recorded configuration was already current is an
honest verified no-op: it offers no page rollback, but visibility rollback may
proceed and the final command-version-two lifecycle remains readable. Resume
selects page versus visibility execution from the nested pending state rather
than from the operation command version alone. A
terminal adoption result remains unavailable while other represented stages
are still planned.

ADR-0015 drift recovery is extended to prove page-option precondition drift,
selected/created-page drift, and page rollback drift. A healthy page operation,
a uniquely resumable create/apply/rollback state, or read uncertainty cannot be
archived.

## Compatibility and safety invariants

- Activation remains unchanged in P2-06a. Fresh-install pending setup and
  removal of activation page/default/role writes belong to P2-06b.
- Existing Settings API page selection remains valid; a concurrent change is
  detected as drift rather than overwritten.
- Existing command-version-one journal rows remain byte-preserving on read and
  retain the complete visibility lifecycle defined by ADR-0014 through
  ADR-0016.
- The journal option remains schema version 1 and non-autoloaded; terminal
  summary shape and the 20-summary bound remain unchanged.
- No command changes roles, capabilities, installation identity, activation,
  public copy, catalogue items, providers, storage, host, LMS, BuddyPress,
  MCP, or Multisite behavior.
- Public responses and terminal summaries expose no page IDs, actor IDs, option
  preimages, page snapshots, provenance markers, or confirmation secrets. The
  dedicated protected candidate list and protected active-operation review DTO
  expose only the page ID/title required to select or re-review the exact page.
- Ordinary GET/bootstrap paths remain read-only and perform no repair,
  normalization, page creation, or rewrite flush.

## Consequences

P2-06a can give existing installations an explicit page adoption path without
changing the current production activation lifecycle. The operation journal
needs command-version-dispatched validation and per-stage state, but remains one
bounded saga and one execution mutex. P2-06b can later make activation minimal
only after a fresh-install lifecycle marker and a deliberate no-page pending
setup experience are proven.

## Rejected alternatives

- **A second page-operation journal:** two locks and two recovery models could
  disagree about one `free_library_page_id` owner.
- **Add optional page fields to every version-one row:** exact-key validation
  and semantic fingerprints would make existing active operations unreadable.
- **Accept page details during apply:** confirmation would no longer bind the
  exact reviewed choice.
- **Reuse any page containing the shortcode:** title/content similarity is not
  provenance and can attach an administrator's unrelated page.
- **Delete a created page on rollback:** deletion is needlessly destructive and
  removes WordPress trash/revision recovery choices.
- **Change activation in the same slice:** existing installations must first
  have a proven setup path before legacy activation behavior can contract.
