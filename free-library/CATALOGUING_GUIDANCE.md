# Books, published parts, and digital copies

This guide is available through MCP at
`free-library://catalogue/structure-guidance`. Read the current tools and item
state before writing. Catalogue work and content ingestion require the user's
authorization; a request to configure the library does not authorize importing
or reorganizing actual books.

## Choose the level of description

- A book issued in a finite set of volumes or booklets is a multipart monograph.
  Preserve original designations such as “Erstes Heft” or “Volume II”. A booklet
  is not automatically a periodical issue.
- Prefer one main catalogue record for the complete publication. Use linked
  part records when parts need their own descriptions, metadata or copies.
  A distinct part title can justify separate description; file count alone cannot.
- Keep intellectual work, publication/edition, published part, physical copy,
  and digital reproduction distinct. A translation or revised edition is not
  the next sequential part. A second scan of Part II is not Part III.
- Use the existing Book type. Do not turn a book into an LMS course or invent a
  new top-level catalogue type for each volume. A collection is a curated grouping,
  not a substitute for a publication's whole/part relationship.
- Record expected extent and missing holdings only from bibliographic evidence.
  Two visible parts do not prove that a publication is complete. Record known
  missing parts in the description/extent; do not expose private records as
  “missing” or create placeholder copies merely to reach an expected count.

## One combined PDF or EPUB

Keep one book record and its combined media version. Use the version-owned TOC
to navigate the published parts and the chapters within them. Mark reviewed
published parts explicitly with `"kind": "part"`; omit `kind` for ordinary
chapters, introductions, articles and other sections. Do not guess from labels,
numbering or the mere presence of children. Top-level marked entries appear in
the public “Parts in this copy” list, in reviewed TOC order.

Preserve chapter/part numbering printed in the source as part of `label`, for
example “Chapter I. Origins” or “II. The Journey”. Do not prepend an invented
sequence number or remove an authentic one. Leave “Preface” and other unnumbered
headings unnumbered. The interface adds no visible list numbering. Do not bulk
strip numeric prefixes from existing labels: they may be titles or original
designations. Page numbers belong in the target fields, not appended to labels.

An EPUB and PDF on the same book have independent version-owned TOCs. Review
and publish each against its own file; PDF pages cannot be reused as EPUB hrefs.
Shared chapter wording does not establish a cross-format location mapping.

Example entry in a synthetic PDF outline:

```json
{
  "label": "First booklet. Journey and arrival",
  "kind": "part",
  "target": { "type": "pdf", "page": 9, "page_label": "1" },
  "children": [
    { "label": "First letter", "target": { "type": "pdf", "page": 11, "page_label": "3" } }
  ]
}
```

PDF `page` is the one-based physical PDF page, while `page_label` is the printed
label. Verify both against the scan. Duplicate scan blocks, front matter,
advertisements and separately paginated booklets make arithmetic guessing unsafe.
EPUB targets remain package-local hrefs. Each target belongs to this exact
version; cross-file targets and end-page ranges are not supported.

Use `library_toc action=read`, then `replace_draft` with the current
`content_revision` as `expected_revision`. This is a **complete replacement**:
preserve existing stable entry IDs, contributors, targets, children and any
unrelated draft work. Omit IDs only for new entries. Do not replace a stale tree
or an existing draft blindly. Review and read back the draft; publish separately
with its newly returned revision when authorized. Extraction does not infer
published-part markers. Re-extraction creates a new draft whose classification
must be reviewed again.

## Separately catalogued parts

Use existing `parent_id` hierarchy, not a new version role. A part's file is a
normal main media version on that part record. Keep alternative copies of the
same content clearly labelled; do not store different sequential parts as
interchangeable main versions of one record.

For the parent Book type, `type_config.display_style = "parts"` selects the
ordered parts list without changing its `logical_archetype` from `singular`.
Configure an allowed child type with archetype `unit`, `unit_mode = "standalone"`,
and the existing subsidiary/catalogue flags appropriate to a part. Do not silently
alter installation-wide type configuration during an individual book import.
Read and preserve the complete type configuration before an authorized update.

Use the child's `title` for its meaningful title and `part_detail_1` for its
original designation. Configure that field as “Part designation” in the child
type; retain other part-specific publication and identifier fields as applicable.
Set the intended sequence through `library_update resource=item_order` with
`data: {"items": [{"id": 101, "menu_order": 1}, {"id": 102, "menu_order": 2}]}`
(synthetic IDs; substitute the actual reviewed part IDs). Read the complete child
list first and read it back after ordering. This existing action has its own
authority and does not inherit scalar PATCH revision guarantees. The parts view
always uses ascending manual order, even if old chronology settings remain in
the type configuration.
The ordinary catalogue remains whole-first; existing searches may return matching
part records independently. A part page links back to its parent.

Hierarchy changes retain their existing full-form write contract: read
`resource=item_edit` before updating an existing record, preserve all unrelated
editable fields and children, and use the current `expected_revision`.
`item_patch` is for supported scalar metadata, not parent assignment or hierarchy
repair. A catalogue-only parent can hold the bibliographic description when files
belong exclusively to its parts. This never grants access to child files.

After any authorized write, read back the whole, affected parts, and TOC state.
Check ordering, original labels, file coverage and visibility. Do not split PDFs,
duplicate uploads, change publication/access, or merge editions as an incidental
cataloguing “cleanup”.

## Bibliographic basis

The [IFLA Library Reference Model](https://www.ifla.org/wp-content/uploads/2019/05/assets/cataloguing/frbr-lrm/ifla-lrm-august-2017_rev201712.pdf)
distinguishes intellectual content, manifestations, copies and whole/part
relationships. [Library of Congress multipart guidance](https://www.loc.gov/aba/rda/mgd/mg-basicCatalogingDecisions.pdf)
illustrates whole-level and part-level descriptions; its agency-specific choices
are not universal requirements. The implementation deliberately supports these
distinctions without requiring a complete bibliographic entity model.
