# ADR-0117: Gateway-owned exact-version delivery

**Status:** Accepted (source contract; verification belongs in the ledger)

**Date:** 2026-10-09

**Supersedes:** The Library-owned published-snapshot membership implementation
retained by ADR-0111. Mutable and immutable authorities remain separate.

## Decision

An LMS-scoped Library version download uses explicit-principal decisions from
the existing contract-v1 gateways. Library consumes no host course records,
publication service or access policy to reconstruct permission. It independently
proves that the exact echoed Library version is ready before allowing delivery.
Ordinary neutral Library downloads retain their own policy.

The immutable gateway adds an optional `authorize_published_media_read`
capability. It proves membership of the exact version in a ready canonical track
and ready source of the current published snapshot, then applies published
content policy to the explicit principal. This preserves the former delivery
semantics: archived history and the projection-specific translator bypass cannot
grant this operation. The existing snapshot decoder does not establish a new
checksum guarantee.

The authoring gateway retains ordinary manager/assigned-translator working reads
and adds a separate optional `authorize_working_preview_media_read` capability.
The latter requires both current ready canonical membership and a fresh allow
from the existing draft-preview policy, including its login, host membership,
expiry and revocation checks. These optional methods do not change the required
v1 method signatures or make unrelated capabilities unavailable.

Canonical file URLs preserve `lms_course_id` and carry `view=working_draft` only
for an admitted explicit preview. A default request may use ordinary working
authority or immutable published authority. An explicit preview request uses
only preview authority; failure cannot become an ordinary working or published
allow. Unknown view selectors fail closed. File URLs require a positive course
scope and canonical version pin.

Both capabilities return finite decisions with exact integer course/version
identities and contract version. Library adapters reject missing, incompatible,
unready, throwing or malformed capabilities without probing legacy authority.
No decision is persisted as a grant. When the same version has several current
sources, a ready track/source pair takes precedence over unready duplicates in
the single membership query; Library readiness remains a separate proof.

## Acceptance boundary

Focused fixtures prove principal, identity, readiness and failure behavior,
including preview denial without published fallback. Native proof covers actual
duplicate-source ordering and permission dispatch. Exact paired package,
dev/browser and production evidence remains separately required. This decision
does not rewrite retained snapshots, provider originals, schema or policy grants.
