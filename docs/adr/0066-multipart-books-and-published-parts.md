# ADR-0066: Multipart books and explicit published parts

- Date: 2026-09-20
- Status: Accepted
- Scope: Bounded product interruption before D4
- Extends: ADR-0059's canonical TOC vocabulary; its authority and lifecycle remain unchanged

## Decision

Treat a finite multipart publication as one main catalogue record with optional
separately described parts. Keep the work, edition/publication, issued part,
physical copy and digital reproduction conceptually distinct. File count does
not decide bibliographic record count. Neither alternative scans nor translations
are sequential parts. This does not introduce a general work/edition entity model.

For a combined PDF or EPUB, add optional exact `kind: "part"` to reviewed TOC
entries. Omission retains the historical canonical representation byte-for-byte.
When supplied, the marker is appended after the existing canonical keys; other
values are rejected. Markers do not participate in generated entry IDs, alter
source fingerprints, imply completeness, confer access or create work identities.
They survive the existing complete-draft-replacement and separate publication
path, including nested entries. Extraction never guesses them.

The item page surfaces explicitly marked top-level entries as “Parts in this
copy”, with normal source-current, policy-projected reader links. Ordinary
chapters remain ordinary TOC entries. Selecting a different reading copy changes
the list to that copy's reviewed tree. Nested marked entries remain in the
detailed TOC. No cross-file target or end-page range is added.

Separately described parts reuse `parent_id`, `menu_order` and the existing
generic bibliographic fields. A Book remains `singular`; a configured subsidiary
`unit` type can represent its parts. The parent type's opt-in
`display_style: "parts"` selects a simple ordered list. It always uses ascending
manual order, regardless of retained archive settings. The editor selects one
allowed part type and manages its records separately. Parent full-form saves
omit the separately managed structure so an old parent snapshot cannot replay
child metadata or ordering. Existing child metadata/content policies remain
authoritative; a parent does not grant access to a child.

Original designations use `part_detail_1`; a meaningful part title uses `title`.
Part-specific publication and identifier fields remain on the part. A parent
without its own file uses the existing catalogue-only workflow. Neither type
configuration nor existing catalogue data is automatically migrated.

## Discovery and guidance

The normal catalogue stays whole-first through its existing parent filtering.
Existing searches may return individual matching part records, and part pages
retain the parent breadcrumb. Grouped search-result aggregation is a separate
discovery refinement, not a reason to add a second index here.

MCP exposes `free-library://catalogue/structure-guidance`, backed by the neutral
packaged cataloguing guide. Server instructions, book-import prompt and TOC tool
description link to it. The tool schema advertises the optional marker and its
deterministic hash changes normally. Clients refresh discovery after deployment.
Guidance distinguishes hierarchy full-form writes from scalar PATCH, requires
preserving complete TOC drafts and stable IDs, and keeps bibliographic extent
separate from the count of visible records or files.

## Compatibility and bounded scope

No DDL, stored backfill, new REST route, worker, content import, PDF splitting,
duplicate upload, new access grant or automatic publication is included. Existing
unmarked TOCs and archive/course presentations keep their behavior. A rollback
to a plugin predating this marker suppresses marked TOCs through its existing
unknown-field check; it does not rewrite or discard the stored trees.

D4's author/TOC reference guard remains the next product outcome. Future work
identity must not treat a version-owned part marker as a global identity or
conflate whole/part, translation, edition and reproduction relationships.

## Acceptance

- Historical canonical bytes, IDs and hashes remain valid; malformed markers
  fail; mixed marked/unmarked trees survive draft, publication and public reads.
- Stale-source, integrity and policy failures retain their existing suppression.
- Reader part links preserve reviewed order, exact TOC locators and share context.
- Ordinary chapters are not inferred as parts; alternate copies do not merge trees.
- Book type configuration, parent-save isolation, keyboard access and narrow
  layouts are exercised using synthetic local fixtures.
- MCP advertises and serves the guide and transports markers without changing
  the existing REST authority. No real book record is changed by acceptance.
