# ADR-0165: Authenticated content and historical cipher recovery

**Status:** Accepted; source, conversion and installed acceptance are recorded separately.\
**Date:** 2026-10-31\
**Depends on:** ADR-0067, ADR-0073, ADR-0120, ADR-0163

## Decision

The ordinary content decoder accepts only the existing authenticated FLG1/GCM
envelope. It retains the current key, binary layout, authenticated context and
error code. An absent or unknown marker is an explicit conversion error, never
an invitation to try unauthenticated CBC. There is no runtime compatibility
switch or second ordinary decoder.

Contract this read only after the installed dependant census has a disposition.
Available admitted content is converted with its decoded identity, canonical
version IDs, navigation and reading state preserved under ADR-0163. Ambiguous
ownership and unavailable objects remain quarantined with their originals and
reference metadata. Unavailability does not prove deletion or authorize physical
cleanup. A retained original need not be ordinarily deliverable.

The explicitly gated pre-1.7 localization import treats an encryption flag as an
unknown format, not byte proof. Existing encrypted versions and newly imported
encrypted translations remain quarantined and non-primary, with a finite warning
requiring explicit validation and conversion. They retain canonical identities,
source references, encryption flags and historical import markers. Existing
language/role/hash normalization and orphan demotion retain their separate rules.
Encrypted inputs do not enter detached subtitle conversion or playback probing.
The import performs no new blob/provider I/O inside SQL and cannot silently
declare an opaque encrypted file ready.

Historical trash receipts retain their accepted canonical restore semantics.
Restoration changes readiness, primary selection and the trash marker; it does
not migrate bytes or repopulate item-root source fields. It does not attest that
the provider object exists or uses a supported cipher. A historical CBC source
must be explicitly converted and verified before returning it to ordinary use;
neither a schema-1 marker nor restore can bypass the authenticated decoder.

Historical conversion is an explicit operator recovery operation with the
original key, retained ciphertext, complete preimages, a verified new copy and an
inverse. CBC decoding occurs only in that reviewed private operation. Preserve
the original and distinguish failed, uncertain and verified outcomes. Do not add
a permanent public recovery endpoint, generic converter or automatic read-time
repair to support a finite installed cutover.

## Verification boundary

Real cryptographic fixtures prove ordinary CBC rejection and explicit CBC-to-GCM
decoded identity while retaining the original. Historical import fixtures prove
quarantine, source preservation, replay and absent conversion/playback effects;
the packaged historical rehearsal includes an encrypted existing-version
witness. Canonical restore tests preserve the source/encryption tuple and never
claim byte conversion. These checks do not replace fresh installed reference,
policy, storage and exact-artifact promotion evidence.
