# ADR-0059: Keep document tables of contents version-owned and reviewable

- **Status:** Accepted
- **Date:** 2026-09-06
- **Plan:** Bounded reader and MCP usability interruption; Phase 3 sequencing is unchanged
- **Depends on:** ADR-0004, ADR-0006

## Context

PDF and EPUB navigation belongs to an exact file, not to the abstract catalogue
item. Two versions of one work can have different page numbers, spine hrefs,
headings, or embedded navigation. The reader can currently discover a PDF
outline or EPUB navigation document at runtime, but that data cannot be reviewed,
corrected, displayed in the catalogue, or supplied for a PDF that has no embedded
outline.

EPUB navigation is useful source evidence, not infallible truth. EPUB 3 navigation
documents and EPUB 2 NCX files can be absent, malformed, internally inconsistent,
or interpreted differently by browser and server XML implementations. PDF tables
of contents generally require human or agent analysis. In either case, extraction
must not overwrite reviewed editorial work.

## Decision

### Own one atomic navigation document per file version

Each eligible PDF or EPUB `item_versions` row may own one bounded TOC record. The
record contains a complete draft snapshot and a separately retained published
snapshot, each bound to a server-derived fingerprint of the exact version source.
The complete nested tree is revised atomically with optimistic concurrency; TOC
entries are not independent database rows.

The canonical entry vocabulary is deliberately small:

```text
id
label
contributors[] { name, role }
target: null | { type: pdf, page, page_label? } | { type: epub, href }
children[]
```

IDs are stable within edits and publications. PDF pages are one-based. EPUB hrefs
must remain safe local publication references; parent-relative segments are
retained when a package document is nested below a manifest resource, while
absolute and scheme-bearing references are refused. A targetless entry is a grouping
heading, not an implied link to its first child. Trees, labels, credits, hrefs,
depth, node count, and encoded size are bounded.

Entry credits are contextual display strings with a closed bibliographic role
vocabulary. They do not create or replace canonical item-level author records or
relationships. A later identity-linking feature may add explicit references
without changing these preserved display credits.

### Separate extraction, editing, and publication

Validated EPUB uploads may parse the EPUB 3 navigation document, falling back to
EPUB 2 NCX when necessary, and save the result as an unpublished draft. EPUB 3
navigation takes precedence when both forms are usable. Extraction records finite
warnings and never makes an otherwise valid upload fail merely because navigation
is absent or malformed.

An extraction may initialize an empty TOC or refresh an untouched EPUB-derived
draft before publication. It must never replace a manual or agent-created draft,
or any record with a published snapshot. PDF analysis enters through the same
draft contract with `pdf_agent` provenance. Editors can correct either source and
save it as a manual draft. Publication is always a separate explicit operation.

Re-extraction therefore cannot silently rewrite reviewed catalogue or reader
navigation.

### Publish only navigation for the current exact source

A draft or publication whose source fingerprint no longer matches the version is
stale. Stale state remains visible to an authorized editor, but publication is
refused and an existing stale publication is suppressed from public catalogue and
reader responses. Persisted content hashes and byte-exact canonical JSON are also
checked before publication or reader delivery; a damaged snapshot fails closed.
Provider identifiers and source fingerprints are never exposed through public
REST or MCP projections.

Ordinary reads probe schema without creating or repairing it. Missing TOC storage
degrades to no persisted navigation, preserving existing item and reader access.
Mutations fail with a finite not-ready result until the normal plugin migration
has created the canonical table.

### Reuse existing item and content authority

Attached-version edits require the existing item-edit authority and LMS writable
boundary. An unattached staged upload may be edited only by its uploader or a
Library editor; it cannot be published until attached and ready. Public TOC
metadata follows existing item visibility and share-token rules. Reader links are
included only when the same request may read the underlying content.

MCP exposes read, draft replacement, and publication through the REST boundary.
It does not gain a second policy or persistence implementation.

### Prefer published navigation, retain runtime fallback

The catalogue displays only a current published snapshot. The reader uses that
snapshot as its native Contents navigation and supports stable entry deep links.
When no current publication exists, it retains the existing runtime PDF-outline
or EPUB-navigation discovery as a non-persisted fallback. Reading progress and
annotations remain independently version-scoped.

## Consequences

- EPUB and PDF navigation share one editable and auditable product workflow.
- Catalogue descriptions no longer need to carry navigation semantics, though a
  human-readable contents list may remain in historical descriptions.
- Different file versions can publish different locators without pretending page
  numbers or EPUB hrefs transfer between them.
- Automatic extraction is immediately useful but cannot publish or overwrite
  editorial decisions.
- The first contract intentionally omits search indexing, canonical contributor
  identity links, per-entry annotations, bulk cross-version synchronization, and
  automatic PDF inference.

## Rejected alternatives

### Store the table of contents in item descriptions or `extra_data`

Rejected because item-owned JSON cannot express exact version/source identity,
independent draft/publication revisions, safe locator validation, or stale-source
suppression.

### Store each heading as a relation or child item

Rejected because an intra-document heading is not a catalogue entity, and editing
a bounded ordered tree should be one atomic operation.

### Trust and publish embedded EPUB navigation automatically

Rejected because valid containers can still contain broken or misleading
navigation, and extraction differences must remain reviewable.

### Replace persisted navigation every time a reader opens the file

Rejected because a GET path must not write and runtime parser output must not
erase approved editorial state.
