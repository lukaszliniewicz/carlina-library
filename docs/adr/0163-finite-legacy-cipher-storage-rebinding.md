# ADR-0163: Finite legacy-cipher storage rebinding

**Status:** Accepted for the bounded conversion; execution and deployment evidence remain separate.\
**Date:** 2026-10-31\
**Depends on:** ADR-0059, ADR-0067, ADR-0073

## Context

The installed census identifies 36 ready documents using the former CBC format.
Their decoded bytes pass PDF/EPUB parsing and an authenticated GCM round-trip.
They have version-owned navigation and reading state; creating replacement
version identities would strand those references. Prefix classification alone
cannot establish these properties. Provider originals must remain intact.

## Decision

Use a finite private maintenance manifest for this storage-format conversion.
Preserve version/item identities, ownership, roles, language, readiness and decoded
bytes. Allocate new private Drive identities, record intent before creating their
objects, and prove sole-owner permissions before uploading bytes and afterward.
Verify the stored GCM bytes and authenticated decoded identity before binding them.
Provider I/O stays outside SQL transactions; uncertain uploads retain their
recorded identities and never justify blind retries or original-file changes.

Recalculate `source_hash` as SHA-256 of `google_drive:` followed by the new
Drive ID, preserving the existing locator-based convention. This is an identity
fence, not a content digest. Retain the prior
pointer through the recognized `original_source_type`/`original_source_value`
metadata. Preserve other metadata; a conflicting original pointer requires review.

A TOC whose old source fingerprint matches the exact preimage may receive the new
fingerprint only after byte identity is proved. Preserve its trees, entry IDs,
content hashes, publication state, attribution, revisions and timestamps. An
already-stale draft or publication remains stale with its original fingerprint;
conversion does not certify or republish it. Retain it for explicit source/target
review. Ordinary TOC readers keep their exact source checks.

Apply requires a current administrator and the existing item-write decisions,
including the installed membership provider. Retain the original principal and
driver. Prove the selected reference/lineage census, take a checksummed off-host
database backup and verify its isolated restore. Use short ordered item/version/
TOC locks, exact complete preimages, checked native controls and postimages, and a
recorded inverse. Replays distinguish exact old, exact applied and mixed/unknown
state; drift never becomes an update. Cache completion follows the accepted
commit and is reported separately if unproved.

## Limits

This admits the selected document storage conversion, not arbitrary content
replacement, automatic item creation, immutable host snapshot rewriting or
physical deletion. Quarantined captions, incorrect video encryption flags,
unavailable objects and supported historical recovery retain separate
dispositions. Ordinary CBC reads remain until their admitted dependants are
converted and explicit upgrade/recovery behavior is qualified. Local staging,
SQL restore, actual conversion and plugin deployment are distinct results.
