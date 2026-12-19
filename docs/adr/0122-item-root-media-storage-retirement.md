# ADR-0122: Item-root media storage retirement

**Status:** Accepted (source and cutover contract; installed acceptance is separate)

**Date:** 2026-10-11

**Supersedes:** The retained item-root persistence window in ADR-0121. Its
canonical command, historical recovery and original-provider boundaries remain.

## Decision

The seven physical item fields `source_type`, `source_value`, `is_encrypted`,
`original_filename`, `subtitle_source_type`, `subtitle_source_value` and
`subtitle_language` are retired storage. Canonical versions retain their own
source, encryption, filename, language and timeline fields. Item response aliases
remain read-only projections of those versions.

Ordinary item writes omit the retired fields. Fresh schema declarations omit
them, and migrations do not recreate them after contraction. An additive update
does not automatically clear existing values or drop columns. Covers, YouTube
privacy, ownership and other valid item metadata retain their existing meaning.
Reference audits use canonical sources and retained original-source metadata;
invalid or unverifiable metadata remains conservative. Physical cleanup still
requires the separately deferred shared-writer coordination.

Installed conversion is one finite, privately reviewed maintenance operation.
It requires current explicit-principal authority, a complete bounded residual
census, exact preimages, a restore-tested backup and independently proved
quiescence. Existing main versions, quarantine, encryption and filenames stay
exact. Missing captions are staged through the trusted media helper with separate
untouched-original and canonical digests, truthful language and source provenance.
Only reviewed caption versions are added; selected roots are cleared with a
checked revision increment and an immutable non-autoloaded recovery receipt.
Provider I/O stays outside the owned database transaction. Uncertain staging or
commit outcomes require inspection and retain their copies.

Whole-census and file verification must pass before one explicit idle schema
contraction removes the seven columns. Exact inverse recovery is permitted only
inside the same still-sealed pre-contraction window. After contraction or reopening,
recovery uses the verified full database backup and the prior accepted artifact.
The private protocol is not a registered runtime command or a second migration
stream. Development acceptance precedes promotion of the exact candidate.

The historical YouTube repair no longer includes physical root fields in item
proofs. Earlier manifests and receipts remain stored; stale proofs fail closed
and require a fresh plan. This change grants no provider deletion or broader
historical inverse authority.

## Acceptance boundary

Source, focused native checks, aggregate checks, packaged rehearsals and installed
conversion are distinct evidence. This decision does not itself prove converted
assets, contracted live columns or deployment. Remaining normalization and other
maintenance families retain their implementation-plan gates.
