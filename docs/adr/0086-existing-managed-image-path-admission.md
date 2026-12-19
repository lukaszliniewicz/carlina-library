# ADR-0086: Existing managed image path admission

**Status:** Accepted

**Date:** 2026-10-05

**Decision scope:** Permanent local image paths supplied to the public item and
author writers. Implementation is verified locally; release remains separate.

## Context

The item REST path already constrains a submitted cover to the target's existing
path or an owned staged preview. The public writer service can bypass that path
validation and persist another item's permanent cover path. The author writer
also accepts an arbitrary local `photo_path` after text sanitization. These are
additional reference writers that must be understood before deleting copied
covers after failed persistence.

First-party item callers use staged previews or omit the path. The author editor
round-trips an existing path and supplies a numeric Media Library attachment when
changing a photo. Direct permanent-path adoption is unnecessary for these flows.
Existing stored paths may nevertheless have legacy sharing or missing files.

## Decision

Add a pure admission check at each service boundary before preprocessing or
primary persistence. Item admission uses the existing four-field cover resolver
and preserves canonical/legacy/null/clear precedence and path suppression of IDs.
An empty effective path, the exact target row's unchanged stored path, or an
anchored `temp/` or `free-library/temp/` image path may continue. Every other new
permanent path returns the existing `rest_cover_path_invalid` error with status
400. Repeat against the locked update row and at the core save boundary before
corrective private-cover clearing. Existing staged-owner, authority, transaction,
attachment and provider checks retain their current boundaries; this check grants
no authority and does not replace full payload validation.

Author admission follows the successful initial author lookup and name checks,
before WordPress identity lookup or an owned identity transaction. Omitted and
empty sanitized `photo_path` values continue. A supplied nonempty sanitized path
must equal the existing target author's stored path; otherwise return
`rest_author_photo_path_invalid` with status 400 and instruct the caller to select
a Media Library attachment. Preserve attachment-driven copying, existing coercion,
omission/clear semantics, identity transactions, alias processing and hook order.
Editing an unchanged legacy path requires no file-existence check.

The checks perform no I/O, writes, transaction control or cleanup. They introduce
no schema, mode, reusable policy grant or generic reference coordinator. Ordinary
unchanged-path saves may retain their established borrowed transaction behavior.

## Acceptance and limits

Focused fixtures must retain healthy precedence, identity and Media Library
controls and refuse new permanent paths before writes, media work or cleanup.
Cover admission must also refuse non-root `temp/` substrings and reprove a changed
locked row. Author cases cover custom and host identities, both create/update
and borrowed callers. Preserved old sources must fail the new refusal assertions
while retaining the healthy controls.

Add eight native create/update refusal cases across idle and borrowed callers for
the two public writers. Observe exact database preimages, unchanged owned files,
zero writer transaction controls/DML/DDL/hooks, caller sentinel visibility and
caller rollback. Retain the previous 86 native deletion/cover/cancellation cases
on both pinned database engines. Component and native evidence remain distinct.

This deliberately tightens direct service input. Out-of-tree callers changing a
permanent path must move to the supported staged-preview or attachment workflow.
It does not prove exclusive ownership of already stored paths, convert existing
shared assets, coordinate every reference writer or make a full-form save atomic.
The explicit attachment migrator's missing item lock and replacement versions'
retained `prior_cover` references remain separate compensation concerns. Safe
copied-cover retirement requires its own current-reference and rollback proof.
