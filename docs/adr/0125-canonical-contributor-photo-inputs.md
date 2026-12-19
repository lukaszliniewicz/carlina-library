# ADR-0125: Canonical contributor photo inputs

**Status:** Accepted (source contract; physical contraction and installed acceptance are separate)

**Date:** 2026-10-14

**Supersedes:** The required stored `photo_id` and `photo_gdrive_id` inputs in
ADR-0084. Its current-profile, transaction, identity and presentation guarantees
remain. ADR-0083 classification and ADR-0085 enrollment boundaries remain.

## Decision

Required host contributor capture and import consume exactly `id`,
`author_type`, `entity_type`, `network_user_id`, `name`, `slug`, `bio`,
`override_bio`, `photo_path` and `override_photo`. The existing complete-profile
validation, nullable interpretation, explicit display credits and current row
locks remain. Missing or malformed canonical facts still fail closed; removed
image markers are neither required facts nor a presentation fallback. Search
uses the same canonical photo path without selecting stored image IDs. This does
not change provider freshness, policy, lock ordering or gateway versions.

Ordinary Library author-photo persistence writes only `photo_path` and
`og_photo_path`. Its checked preimage contains the exact author ID, slug, author
type, WordPress user link and both paths. Keep byte-sensitive and NULL-aware
conditional writes, fresh complete readback, finite conflicts and unavailable
outcomes, retained copies on uncertainty and caller-owned transaction closure.
New author rows explicitly initialize the two paths. Ordinary metadata and photo
writes omit stored `photo_id`, `photo_gdrive_id` and `og_photo_id` entirely.

The request's `photo_id` remains a transient Media Library attachment selector;
the normal checked copy produces canonical paths. This grants no attachment
deletion. Nonempty legacy Drive/OG request inputs retain their existing refusal.
An additive update does not discard preexisting stored markers, including positive
or nullable values. Explicit conversion, historical recovery and reference audits
retain those values until their reviewed retirement gate passes. They do not
control current author presentation or ordinary path persistence.

Physical columns remain until the remaining Library consumers are migrated and
finite preflight, reviewed conversion, verification and contracted-schema proof
permit removal. No ordinary read performs DDL or compatibility backfill. Item
image consumers, original-provider references and physical cleanup keep their
separate implementation-plan gates.

## Acceptance boundary

Keep the existing strict canonical profile, classification, enrollment, import,
photo-copy failure and lost-acknowledgment fixtures. Prove ordinary author writes
work with the stored markers absent and leave present markers untouched, while
canonical drift still refuses. Actual database proof covers exact path writes,
competing edits, borrowed closure and the contracted author schema. It does not
claim filesystem bytes, web-service UID, provider freshness, full-form atomicity,
package or deployment acceptance. Reuse unaffected proof; run the complete paired
release and installed conversion gates on the final candidate.
