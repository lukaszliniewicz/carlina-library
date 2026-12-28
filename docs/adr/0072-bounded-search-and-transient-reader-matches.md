# ADR-0072: Bounded search and transient reader matches

Status: Accepted

Date: 2026-10-02

## Decision

Catalogue clients opt into `search_mode=terms`: every positive word or quoted
phrase must match, and excluded fragments must not match. The parser is owned
by Library and loads without the host. It rejects malformed, oversized and
exclusion-only queries with a public validation error. (Since 28 December 2026
the first ten words and phrases are the ones that must match, and the whole
text decides the order. A longer query was refused before, which stopped
everybody who pasted a long title.) Existing mode-absent
raw search and structured adapter inputs keep their compatibility behavior.
List and facets use the same prepared predicates and selected field scope;
all-fields search includes canonical authors, tags and taxonomy as well as
legacy bibliography. The browser defaults a new search to relevance while
preserving an explicitly chosen sort. One settled query drives list and facets,
immediate submission flushes debounce, and obsolete responses cannot replace
newer results. Retained results are labelled when the latest request fails.

The host consumes a lean policy-scoped Library candidate projection, with batched
authors and terms and no nested content or storage fields. Each authorized status
uses a fixed 100-candidate read. Canonical LMS ownership and discovery decisions
remain authoritative. Provider failure is unavailable, not successful emptiness.
Metadata-only child outlines use an explicit allowlist in both batched catalogue
reads and content-denied recursive reads, including the legacy subtitle/source
locator cases. An authorized content path retains its existing contract.

The sibling host query has finite provider paging (pages 1–10), a stable
120-candidate window for local providers, rank/normalization/deduplication before
page slicing, and partial provider failures. Lower existing remote and compatibility
limits remain in force. This is bounded discovery within candidate windows, not
an exhaustive content index; older courses or post-filtered candidates outside
those windows may not be retrieved. Limited status reports observable truncation;
it cannot prove the exhaustion of an upstream provider. Two-character CJK queries
are supported while existing Latin audience minimums remain unchanged.

## Reader presentation

Reader search retains its result list, labels EPUB hits from headings/TOC, and
navigates exact PDF text-item offsets or EPUB ranges. Previous/Next and
Enter/Shift+Enter cycle hits. Mobile selection collapses the list and leaves
compact navigation below the reading area. Editing, clearing, closing or changing
the source cancels stale work and clears transient highlights.

Normalized text keeps a mapping back to original UTF-16 offsets for ligatures,
accents, whitespace and line-end hyphenation. The per-reader bounded text cache
retains at most 16 units / one million characters; large units are searched
without retention. Search remains cancellable, yields between units, coalesces
progress and caps results at 200. PDF highlights render escaped text-layer marks;
EPUB uses CSS Highlight ranges where supported and inert geometry overlays as
a fallback. Neither approach edits book text nodes or writes saved annotations.
Catalogue excerpts render escaped plain text with transient matching spans.

## Boundaries and verification

No search GET creates schema, repairs data, starts a job, grants access or requires
The host on a neutral Library installation. The host keeps its own published-course
snapshot and principal policy. Its optional Library provider is discovered through
the existing contract; other providers remain independently available.

Parser/bootstrap, prepared SQL, constant-query enrichment, nested locator canaries,
provider ranking/deduplication/paging, course bounds, reader normalization,
cancellation and UI interactions have focused regressions. Parent-operated browser
acceptance covers settled catalogue requests, query errors, snippets, exact EPUB
navigation, desktop/mobile source controls and provider More actions. Deployment
and real production PDF acceptance are recorded separately in the ledger.

Persistent full-text indexing, fuzzy retrieval and complete provider cursor
exhaustion are later work, not implied by this release.
