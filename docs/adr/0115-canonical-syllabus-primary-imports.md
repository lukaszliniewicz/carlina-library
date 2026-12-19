# ADR-0115: Canonical syllabus primary imports

**Status:** Accepted (source contract; verification belongs in the ledger)

**Date:** 2026-10-09

## Decision

Initial Library imports create one canonical syllabus track and source for each
selected session or occurrence primary. The existing deterministic selection and
current Library ownership, item, version and candidate-set admission remain the
authority. No selectable primary creates no media rows. A selected `dub` retains
that role and uses `separate_video`; it is never relabelled as `main`.

The import consumes the admitted version's normalized language, exact timeline,
provider, trimmed locator, positive version pin, managed flag and valid digest.
Generated delivery URLs and malformed facts are rejected before destination
writes. YouTube requires a valid video ID; other primary sources require current
playback compatibility. These additional consumed facts are compared against
retained current version and candidate-set locks. No provider I/O, copying or
provenance inference occurs.

The course source language comes from current root metadata, with the existing
empty/`und` fallback to `en`. It is not inferred from child media. The owning
import transaction retains one sorted, finite lockset of exact enabled registry
codes for the source and all non-`und` primary languages. Other primary languages
receive explicit draft text targets with zero completion and no assignees or
approval. Missing or disabled languages refuse admission; malformed or failed
reads retain the finite unavailable result.

The course, language targets, syllabus rows, tracks and sources share the existing
outer transaction. Every insert checks its result and new identity. All ten local
import tables must be transactional; caller-owned transactions remain refused.
No nested writer, registry mutation, revision advance or approval is introduced.

## Boundary and remaining gates

This closes the initial-import primary producer gap. Attachment imports keep their
accepted contract. Subtitle compatibility, current flat mirrors, projection and
reference consumers, retained publication history and installed asset conversion
have separate retirement gates. Focused source acceptance precedes fresh native
rollback proof and the final paired package, dev and production checks.
