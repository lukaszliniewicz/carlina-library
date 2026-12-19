# ADR-0144: Confirmed comment save response completion

- Status: Accepted for this bounded implementation; verification and deployment are recorded separately.
- Date: 2026-10-19
- Extends: ADR-0093's post-commit response boundary. Its transaction and authority guarantees, and ADR-0092's deletion cleanup, remain.

## Context

A comment can commit successfully and then fail while loading its response.
Returning the existing error alone makes a repeat submission look appropriate,
even though it can create a duplicate. Optional publication and notification can
also throw after persistence, preventing the independent remaining follow-ups.

## Decision

Only after the existing verified create or content-update commit, response
hydration errors include `data.comment_saved: true` and the exact committed
positive integer `data.comment_id`. Existing finite error codes, translated
messages and HTTP statuses remain. A missing response row keeps its current
create/update error; a thrown hydration failure becomes the existing finite
`db_error`/500 without exception details. A fresh error carries the completion
data without introducing a second error-data history entry.

Precommit failures, denied operations and unverified transaction outcomes never
gain confirmed-save markers. Delete preflight continues to use the ordinary
reader. The helper performs no write, transaction, authorization, repair or retry.

The comment form validates the completion markers and, for an edit, requires its
exact comment identity, including canonical decimal string IDs from ordinary
reads. It retains the draft, displays the confirmed-save notice
and blocks another submission for that target until refresh. An explicit
`transaction_outcome: unverified` instead displays uncertainty and blocks the same
blind repeat; it takes precedence over any conflicting saved marker. Ordinary
request failures remain editable and retryable. A delayed completion failure for
a previous item, reply or edit does not block a different target.

The three existing private comment publication/notification and moderation
publication helpers contain thrown optional follow-ups as their established
false attempt result. This lets independent follow-ups and the primary response
continue. It does not change raw adapter contracts or prove positive delivery.

## Limits

This adds no cross-client creation idempotency, automatic retry, durable outbox,
whole-form atomicity or guarantee for arbitrary response hooks and transport
loss. Cache/marker completion, positive provider delivery and installed-host
acceptance remain separate. Existing transaction ownership, item-first locking,
policy and reference rules are unchanged. Local fixtures, native core projection,
aggregate source checks, packaged journeys and deployment retain distinct scopes.
