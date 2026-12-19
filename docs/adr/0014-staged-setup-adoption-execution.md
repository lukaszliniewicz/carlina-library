# ADR-0014: Execute setup adoption in separately confirmed stages

**Status:** Accepted\
**Date:** 2026-08-23\
**Target:** Phase 2 P2-05 and P2-06\
**Clarifies:** ADR-0013

## Context

ADR-0013 defines setup adoption as a durable preview/apply/verify/rollback saga.
The first implementation persists an identity-free plan with exact setup and
visibility preconditions, but intentionally has no mutation command.

The complete plan can contain installation identity, exposure visibility,
capability adoption, and catalogue-page configuration. Those steps have
different authorities, data shapes, failure modes, and rollback rules. Treating
one confirmation as permission for every present and future step would make a
small exposure change implicitly authorize later role or page mutation. Marking
the entire operation verified after changing only visibility would be equally
misleading.

Installation identity already has its own protected revisioned command. Copying
identity name or slug into the private adoption journal, or accepting those
fields from an apply request, would duplicate that authority and widen the
journal's sensitive-data boundary.

## Decision

Setup adoption is executed as separately confirmed, resumable stages within one
bounded journal operation. Each stage has a finite command and owns only its
allowlisted durable domain.

The first executable stage owns only
`free_library_catalogue_visibility` and
`free_library_access_visibility`. Its commands are:

- `installation_adoption.confirm`;
- `installation_adoption.apply_visibility`; and
- `installation_adoption.rollback_visibility`.

Each command is version 1 and is exposed only through the protected setup REST
controller. Apply and rollback accept the operation ID, expected journal and
operation revisions, plan fingerprint, and an opaque confirmation token. They
do not accept option names, target values, rollback values, identity fields,
role slugs, capability names, or page data.

Confirmation is action-specific, short-lived, and one-use. The server returns
the plaintext token once and stores only its SHA-256 hash, finite action,
canonical expiry, and bindings to the exact active operation. A new
confirmation replaces the previous one. The client keeps the token only in
memory and never renders or persists it in a URL, browser storage, log, status
payload, analytics event, or terminal summary.

The writer re-proves all bindings and preconditions immediately before
mutation: active operation, revisions, plan fingerprint, setup revision and
configured identity/profile facts, Multisite exclusion, and byte-exact
absent-or-present visibility preimages. A mismatch is drift or conflict; it is
never overwritten.

Visibility mutation uses conditional database writes and exact readback. An
absent option remains distinct from an explicitly stored default. Ambiguous
database results invalidate option caches and are classified from fresh
readback. Every verified change invokes Free Library's established public-cache
invalidation semantics.

Apply is resumable from the finite states in which each visibility option is
still at its preimage or already at its target. Any third value fails closed.
Rollback restores a recorded preimage only while the current value is still the
operation's recorded target; otherwise rollback is unavailable. Neither path
invokes arbitrary third-party option hooks.

After visibility verification the operation remains active as
`awaiting_next_step` while later planned stages remain. The exposure step is
`verified`; unexecuted steps remain `planned`. A matching organisation
`preserve_current` plan performs no visibility write and may advance directly
to the same honest stage result. A terminal `verified` summary means every
stage represented by that version of the operation has been verified, not just
the first available writer.

Installation identity remains outside this writer. The administrator first
uses the protected setup-state command, then creates a fresh adoption preview
whose setup precondition matches. Capability and page stages require their own
later commands and confirmations under ADR-0013.

Existing schema-v1 preview journals remain readable after this extension.
Missing execution fields are normalized only in memory; an old journal is
rewritten solely through an explicit journal compare-and-swap. GET/status never
performs a compatibility write.

## Compatibility and safety invariants

- Existing Settings API writes remain valid and are detected as adoption drift,
  not silently overwritten.
- Organisational preserve-current exposure remains a zero-write operation.
- Neutral and organisational installations use the same commands and journal schema.
- No command changes roles, capabilities, pages, activation, host, LMS,
  BuddyPress, providers, items, collections, or public identity payloads.
- Confirmation does not broaden authorization: `manage_options` and the exact
  active-operation checks are both required.
- Mutation errors and database details are mapped to finite, redacted results.

## Consequences

P2-05 can land the visibility stage without pretending P2-06 or capability
adoption is complete. The setup assistant can present a plain-language
confirmation, keep the token ephemerally, show partial verified progress, and
offer rollback only when the server reports it safe.

The additional lifecycle vocabulary is additive:
`confirmation_issued`, `applying`, and `awaiting_next_step` describe active
operations; `rollback_pending` remains active; terminal results remain bounded.
The journal remains an option-backed saga until DDL ownership is consolidated.

## Rejected alternatives

- **One confirmation for the whole preset:** future role/page behavior would be
  authorized before its exact effects exist for review.
- **Apply identity through the journal:** this duplicates the protected setup
  writer and requires identity data in a deliberately identity-free store.
- **Let the client send option targets:** this turns a bounded plan executor
  into a generic settings writer.
- **Declare the operation verified after exposure:** later planned stages would
  be falsely represented as complete.
- **Blindly retry or roll back any current value:** it can overwrite legitimate
  concurrent administrator changes.
