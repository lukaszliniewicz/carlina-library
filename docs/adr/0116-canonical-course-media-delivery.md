# ADR-0116: Canonical course media delivery

**Status:** Accepted (source contract; verification belongs in the ledger)

**Date:** 2026-10-09

## Decision

Course playback and captions consume ready canonical tracks and ready nested
sources. Entity-level YouTube, file, subtitle and URL mirrors cannot manufacture
a track or restore missing media. A YouTube source requires its typed eleven-
character reference; a malformed reference cannot be rescued by a URL. Separate-
video dubs remain recordings, while alternate audio requires its recording.

Syllabus download routing selects canonical Library version pins only. An absent
or ineligible source returns the existing unavailable result, even when an old
flat version pin remains. Working reads preserve their existing principal and
preview gates; published reads use the validated retained snapshot and never
fall through to mutable tracks or syllabus rows.

Public response enrichment exposes only snapshot media to principals with course
content access. Missing or malformed snapshot media is empty. Authorized working
enrichment may use its existing checked working reader. Canonical media delivery
is independent of the translated-text rollout canary: disabling that canary
retains source text and its established language behavior without hiding the
published recording. Overview-only responses expose no media sources. Public
language coverage receives concrete snapshot inputs and cannot fill missing
inputs from working tables.

## Boundary and remaining gates

This retirement changes neither snapshot payloads/checksums nor provider data,
schema, publication approval or policy grants. Projection enrichment, mirror
writers, reference consumers, installed conversion and compatibility storage
have separate retirement gates. Focused source checks precede native and exact
paired package, dev/browser and production acceptance.
