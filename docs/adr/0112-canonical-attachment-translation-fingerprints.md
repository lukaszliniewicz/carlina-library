# ADR-0112: Canonical attachment translation fingerprints

**Status:** Accepted (source contract; verification belongs in the ledger)

**Date:** 2026-10-09

## Decision

Attachment text review uses the ready canonical main-track Library version
selected by the existing attachment download selector. The source reader checks
course-scoped track/source rows before using that query-free selector, then reads
the effective Library versions in one batch. Required read failures remain the
finite `translation_source_read_failed` (`503`); they cannot establish absence.

A canonical material identity contains a `library_version` discriminator, the
attachment's Library item and synchronization mode, the selected version ID and
the existing normalized version identity. Redundant flat version, Drive, URL and
filename mirrors do not participate. Clearing those mirrors therefore cannot
invalidate a review while the canonical selection and source text stay the same.
Without a qualifying canonical source, the existing flat fingerprint remains
byte-equivalent until that separate compatibility family is converted.

Clean absence of the selected Library row retains the selected ID and a null
version identity; it never selects an old flat version instead. Fingerprinting
grants no delivery authority or readiness. Course and syllabus text hashes retain
their existing bytes, and independently curated document alternatives remain
outside the main-source selector.

Stored approval hashes are never rewritten to adopt this representation. A
changed attachment fingerprint requires review under the existing freshness
fence. New publication candidates require matching current review hashes;
previous immutable published snapshots retain their exact stored payloads.

## Remaining gates

Focused selection, freshness, failed-read and bounded-query proofs precede the
coherent tranche's frozen native and package gates. Installed asset conversion,
remaining Library writers, flat fallback retirement and supported upgrades remain
separate work. This decision introduces no schema, provider operation, background
trigger or production deployment.
