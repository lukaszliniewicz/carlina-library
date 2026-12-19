# ADR-0077: Required YouTube reconciliation proof

**Status:** Accepted

**Date:** 2026-10-02

**Decision scope:** the existing explicit localization reconciliation workflow's
YouTube census, backfill, compatibility projection, owned transactions and
readiness promotion. This extends ADR-0076 without retiring its compatibility
field or active input aliases.

## Context

The converter discarded INSERT, projection UPDATE and transaction results.
Verification accepted any matching attachment, including a quarantined one, and
did not compare the final compatibility projection. Case-insensitive source
comparison could alias distinct opaque provider IDs. A converter failure could
therefore report success or promote an unconverted installation.

## Decision

Keep one workflow and its existing family order. Extract the YouTube backfill and
late projection into private, database-only helpers at their original positions.
Keep the provider ID as an opaque string. Compare exact legacy identity using
binary equality; retain the existing invalid-value predicate and deterministic
ready main/dub, primary-descending, ID-ascending projection order.

Require checked native query counts, complete plain row envelopes, prepared table
identifiers and current locking reads. Validate selected collections before their
writes. Preserve an existing eligible exact attachment's identity, source facts,
provider ownership and references. If only an ineligible exact attachment exists,
require explicit review; do not promote it, duplicate it or clear the old field.
Backfill only a truly missing exact identity, with the established defaults and
explicit nullable lineage. Prove the inserted ID and exact persisted fields.

Rebuild the compatibility field from the current eligible candidate. Clean absence
projects NULL; database failure never becomes absence. A native zero UPDATE is
successful only after exact current item-ID/value readback. Report only proven
insert/projection counts.

Preflight remains a nonlocking audit. It reports missing exact identities,
ineligible exact conflicts and deterministic projection mismatches. The projection
census also rejects a selected winner with noncanonical source, role or readiness
flags, even when case-insensitive SQL selects it and its video ID matches. Keep
selection order unchanged; do not silently normalize or skip that attachment. New eligibility
counts are unavailable until the additive schema exists. Failed or malformed count
reads remain incomplete and block verification. Audit errors expose bounded copy,
context and a query hash, never raw database diagnostics.

Before migration, schema work or an owned transaction, apply must prove the
connection idle. Never start or end a caller transaction. Check native transaction
results and reprove state after START, COMMIT and owned rollback. On required main
failure, stop before optional Drive work, clear unconfirmed counts, invalidate
caches and report that earlier schema/media effects may remain. A failed rollback
has its own explicit outcome. Preserve confirmed main counts if the later optional
Drive transaction fails.

Verification must prove an idle connection before promoting readiness. Preserve
option order, check the WordPress return protocol and read exact current option
values from the database. An unchanged false return is acceptable only when the
persisted value matches. Failed, incomplete, conflicting or drifting audits do not
promote. Failed promotion remains unverified; an earlier option write can remain.

## Consequences and limits

These are local required-persistence proofs, not a reviewed installation cutover.
The existing apply still covers all items and other legacy normalization families.
A reviewed manifest, stale fences, bounded selected apply, recovery receipts,
reference/delivery verification and consumer migration remain M-03 requirements.
No installation assets are converted by this source change.

Existing subtitle canonicalization and playback/provider work can occur inside
the legacy main transaction. This decision adds no provider I/O and does not claim
those remaining families atomic or repaired. Optional Drive audit can refresh
credentials and is not an operational read-only probe. Physical provider cleanup
retains its separate authority and reference-coordination gate.

Preflight is a snapshot audit; it does not lock every writer or guarantee that an
installation remains unchanged between audit and promotion. The compatibility
field and aliases remain active until the selected cutover proves retirement.
No new schema, worker, generic migration framework, deployment or public support
promise is introduced.
