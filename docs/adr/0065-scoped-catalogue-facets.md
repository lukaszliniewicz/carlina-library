# ADR-0065: Scoped catalogue filter availability

- Date: 2026-09-20
- Status: Accepted
- Scope: Read-only catalogue discovery and filter availability (D3)

## Decision

`GET /free-library/v1/items/facets` supplies type, content-category and language
availability through the existing item-read service. The item list and facets
share one private predicate builder, including canonical principal/collection
scope, search, recommendation filters and external LMS authority. This is a
local extraction of existing query logic, not a general query framework.

For each facet, remove only that facet's selection. Language removes both the
`available_in` name and its legacy `language` alias. Keep all other effective
filters and access constraints. Pagination and sorting do not affect counts.
Count distinct item identities in SQL; do not infer availability from a current
result page, global taxonomy totals, or a client-side catalogue download.

The response has three arrays, `type`, `content_category` and `language`, each
containing positive `{value, count}` pairs. It contains no item payloads,
credentials, access grants or source locators. Language availability follows the
list's source-language, published-localization and ready-version semantics and
the same feature gates. Type visibility is recomputed for the facet's effective
query through the existing discovery scope.

The endpoint does not read or populate a shared cache. All responses are
`private, no-store`. Invalid scope or a failed database/projection read produces
an unavailable error, not authoritative zero counts. Existing list failure and
LMS fail-closed behavior remain unchanged; facets add no independent authority.

## Correction (18 December 2026)

The shared-cache sentence above is wrong about the implementation. When the
public read cache is enabled and the request parameters are safe to key on, the
facets endpoint reads and fills the server-side public read cache
(`rest_facets_v1`) through `get_facets_with_authority()`, which reports whether
LMS authority leaves the result cacheable. Browser responses remain
`Cache-Control: private, no-store`; the cache is server-side only. Uncached,
uncacheable and cache-disabled requests behave as this record describes.

## Interface behavior

Offer eligible values while retaining every selected value, including zero-result
and missing vocabulary values, so it can always be removed. During a failed or
pending read, availability is unknown; retain selections and offer retry after
failure. Ignore superseded responses, even if the transport ignores abort.

List and facet requests use the same browser-side discovery parameters.
Discrete filter choices and reset retain browser back/forward history; keyword
edits replace the current entry to avoid one entry per keystroke. Reset is one
atomic update of type, category and language. Existing icons and category
hierarchy remain presentation metadata, never count authority.

## Boundaries and verification

No new schema, write operation, source worker, collection-preview behavior or
sidebar/drawer redesign is included. Those later D3 outcomes retain their own
acceptance. Verify policy/filter parity, distinct aggregate counts, pagination
independence, failure semantics, selected-value removal, request races, browser
history, keyboard focus and small-screen containment. Local verification and
production promotion are recorded separately.
