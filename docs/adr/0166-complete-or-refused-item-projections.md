# ADR-0166: Complete or refused item projections

**Status:** Accepted; implementation and qualification are recorded separately.\
**Date:** 2026-11-01\
**Depends on:** ADR-0073, ADR-0119, ADR-0120

## Decision

An existing full-item or edit response must contain its complete authorized
hierarchy within the representation's budget, or fail as a whole. Reaching a
limit must never manufacture an empty child list or a partially editable tree.
Catalogue lists retain their existing single child-metadata level. Reader/media
context remains a separate finite root projection that does not traverse children.

The current full representation admits four child levels and visits at most
1,000 raw child rows per operation, including denied or otherwise skipped rows.
Preserve this wire shape while adding complete outline continuation separately.
Every child query binds the remaining allowance plus one sentinel and retains
stable `menu_order`, then ID ordering. The sentinel is never projected. The
operation-local budget is shared across recursive siblings and resets for the
next independent read. Canonical identities and parent links must match; cycles,
duplicate rows and malformed identities are unavailable evidence.

At the last public level, a bounded child query and current metadata policy
distinguish an empty/denied continuation from an authorized fifth level. Only the
latter exceeds the depth budget. The edit representation conservatively refuses
any further raw children before enriching them. Existing root edit authority,
content redaction, optional host authority and finite type/grouping semantics
remain; a parent grant never becomes a public child grant.

Traversal exhaustion returns `catalogue_hierarchy_limit`/413. The final emitted
data projection also has a 4,194,304-byte budget under compact default
`wp_json_encode`; excess returns `catalogue_output_limit`/413. Both errors carry
only HTTP status, without partial data, hidden counts or item identities.
Encoding/read/policy uncertainty and invalid traversal retain the generic
`catalogue_unavailable`/503. A completed write whose readback is refused retains
the existing explicit saved-but-response-failed contract; it is never retried or
undone automatically.

These are traversal and serialized-projection limits, not a hard PHP heap,
execution-time, related-table fan-out or final filtered HTTP-byte guarantee.
Encoding occurs before success; no content is sliced or removed to fit. Internal
root-media context checks its final mask, so an unused large description does
not prevent a reader request.

## Remaining maintenance boundary

This guard does not close M-06a. Every authorized outline must also be retrievable
through bounded direct-child continuation with fresh authority on every page.
The ordinary `parent_id` catalogue query is not that contract: it excludes
unlisted/non-catalogue types, enriches another unpaged child level, and does not
authorize the selected parent. Decide that finite continuation interface before
adapting its callers. Do not weaken discovery gates or let a partial outline
become a complete-form save input. No generic traversal framework, permission
cache, read-time repair or dormant source-worker activation is introduced.

## Verification

Behavioral fixtures cover complete boundary trees, denied continuation, explicit
overflow, budget reset, cycles, exact output limits and root-media isolation.
Native WordPress/database proof must qualify the actual bounded SQL, current
policy and unchanged rows/options/principal. Focused local checks, coherent
aggregate acceptance, packaged behavior and installed promotion remain distinct.
