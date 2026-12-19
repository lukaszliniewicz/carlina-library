# ADR-0114: Canonical-only attachment consumers

**Status:** Accepted (source contract; verification belongs in the ledger)

**Date:** 2026-10-09

**Supersedes:** ADR-0112's flat attachment fingerprint compatibility window

## Decision

Attachment downloads and document primary selection use only a ready canonical
main track with a ready source pinned to a positive Library version. Missing or
ineligible canonical media cannot revive a flat version, item-level Drive source
or external URL. Required read failures retain their existing finite unavailable
result. Independent curated document alternatives retain their own selection and
authority; a missing primary must not become unpinned version discovery.

Published attachment delivery uses only the retained snapshot's canonical media.
It never falls through to mutable working rows. Retained production revisions
have canonical attachment pins; this retirement neither rewrites their payloads
nor changes their decoder, checksum or lifecycle contracts.

Translation review always uses ADR-0112's canonical material identity. Without a
qualifying source it has version ID zero and a null version identity. Flat mirrors
are neither selected nor required and cannot change that identity. Clean absence
of a selected Library row still retains its canonical ID and null identity.
Stored approval hashes are not adopted or rewritten: changed identities require
explicit review under the existing freshness fence.

## Boundary and remaining gates

This decision introduces no schema, provider operation or background trigger.
Syllabus producers and delivery, active projection enrichment, installed asset
conversion and remaining compatibility writers are separate retirement work.
Focused checks precede fresh native proof and the final paired package, dev and
production gates. Source completion does not establish installed readiness.
