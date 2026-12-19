# ADR-0113: Ordinary item translation input retirement

**Status:** Accepted; verification and deployment are recorded separately.

**Date:** 2026-10-09

**Extends:** ADR-0105's ordinary canonical media input boundary.

## Decision

Ordinary REST and direct item-service writes reject present `translations` and
`delete_translations` keys, including null and empty arrays, through the existing
finite `rest_legacy_media_input` error. The same complete-envelope preflight applies
to active hierarchy children before any persistence. Public structure admission
returns its error before authority reads or cache invalidation. Existing terminal
child detach/delete exemptions, depth bound and successful-write authority remain;
later partial failures still invalidate potentially changed public state.

Canonical `versions` are upserts; omission never requests deletion. Only explicit
`delete_versions` IDs enter the existing ownership, lineage, reference and caption
lifecycle. Remove the root and child translation conversion branches and the
root deletion-list merge. Internal recommendation hardening must not manufacture
the retired input. The retained `translations` response projection is read-only.

Unit and occurrence caption/transcript controls edit canonical version rows and
retain unrelated roles and history. A file replacement uses the uploaded version
identity; a language edit preserves its existing source. Child payloads omit
response aliases. Document translations use the existing separate related-record
flow; auxiliary translated files already stored remain visible for review and
retain their canonical identities.

## Limits

This removes ordinary input compatibility, not old media-table rows, historical
download identifiers, reconciliation/conversion or provider references. Those
families need independent byte, reference and supported-upgrade proof. It grants
no new authority, whole-form atomicity, physical cleanup or production deployment.
