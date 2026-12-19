# ADR-0118: Canonical current media and reference retirement

**Status:** Accepted (source contract; verification belongs in the ledger)

**Date:** 2026-10-09

**Supersedes:** The current flat-media import, publication and live-reference
compatibility paths retained by ADR-0085 and ADR-0115. Historical publication
retention and explicit supported upgrade conversion remain separate.

## Decision

Initial imports persist selected primary and caption versions as canonical
track/source pairs in the existing owned transaction. Captions retain their
known language, timeline, provider identity and readiness; no delivery locator,
approval or provenance is invented. Consumed version facts and enabled secondary
languages are reproved under the existing locks. Flat syllabus and attachment
media columns are not populated by the import.

New publications copy the current structure without its obsolete flat media
fields. Canonical media, document alternatives, independent links and other
editorial metadata retain their existing authority. The working records and
previous immutable revisions remain unchanged. Actual failed structure and
dependency-count reads stop publication, including rollback after a revision
insert; clean empty results remain valid.

Current reference inspection reads Library item identities, canonical media
sources and document options. It does not inspect flat version aliases in
mutable syllabus or attachment records. Older immutable snapshots retain their
existing flat-reference deletion guard. That historical guard does not grant
playback or working authority.

## Cutover and acceptance boundary

The finite coordinated installation cutover requires reviewed conversion and
current canonical correspondence before promotion. This source contract does
not declare arbitrary unconverted installations ready, drop compatibility
columns, rewrite immutable history or authorize physical media deletion.
Explicit upgrade conversion retains its own preflight, recovery and verification.

Focused fixtures cover canonical selection, malformed/read-failure behavior and
historical retention. Native acceptance proves actual persistence, rollback and
reference inspection on both database engines. Packaged, dev/browser and exact
production promotion remain separate acceptance gates.
