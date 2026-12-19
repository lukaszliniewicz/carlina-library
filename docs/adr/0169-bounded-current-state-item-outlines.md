# ADR-0169: Bounded current-state item outlines

**Status:** Accepted; implementation and qualification are recorded separately.\
**Date:** 2026-11-01\
**Depends on:** ADR-0166, ADR-0167, ADR-0168

## Decision

Add a view-only `GET /items/{id}/outline` within the existing REST namespace.
It returns one ordered page of published direct children, including authorized
unlisted children and types excluded from ordinary catalogue discovery. It
does not change that discovery interface or the full/edit representations.

The parent passes the same root publication and metadata admission as other
view reads, including positive ownership and anonymous LMS concealment. Each
visited child receives a fresh metadata decision. Clean denials are skipped;
metadata uncertainty refuses the whole page with the existing 503. Parent
content authority still controls disclosure of auxiliary resources. The page
contains metadata only; it grants no child content, media or edit authority.

`per_page` accepts 1–100 and defaults to 25. Each request reads at most 101 raw
children, consumes at most 100, and stops after the requested number of admitted
entries. The extra row is a continuation sentinel. Ordering is `menu_order`,
then ID, both ascending. A page may be empty yet have continuation. There are
no filtered totals, hidden counts or raw continuation identities in its response.
The existing serialized-output budget applies to the final page; callers can
reduce `per_page` after a size refusal. This bounds returned/visited rows and
serialized data, not database work, PHP heap or request duration.

The exact response contains `schema: "free-library.item-outline.v1"`,
`parent_id`, `items` and nullable `next_cursor`. Each entry contains only `id`,
plain localized `title`, `slug`, `type_name`, `type_slug`, `kind` (`structure` or
`auxiliary`) and `hierarchy_included: false`. It contains no description,
descendants, provider locator, bearer or editable envelope. A slug identifies a
Library entry; it does not replace the optional host canonical-URL authority.

## Continuation

Use a dedicated stateless, authenticated-encrypted cursor for the last consumed
`menu_order`/ID pair. AES-256-GCM uses a random 12-byte nonce, a 16-byte tag and
a domain-separated key derived from the WordPress secure-auth salt. Its context
binds parent, current WordPress principal, a keyed bearer fingerprint, exact
requested language and installation/blog identity. Its maximum age is 900
seconds. Encoded input is at most 1,024 bytes; malformed, mismatched or expired
input is a generic 400. Primitive/key/encoding failure is unavailable. No raw
credential or policy grant is serialized, and no cursor state is persisted.
`per_page` can change without changing the continuation's position.

Every page rechecks current authority and current rows. This is current-state
keyset continuation, not a snapshot: insertions, reordering or reparenting across
the position may omit or repeat entries between requests. Refreshing restarts
the walk. A parent's content revision does not detect those child mutations and
must not be presented as a snapshot guarantee. Opaque positions conceal raw
identities; page/continuation behavior is not a constant-time privacy guarantee.

## Callers and qualification

The detail caller may recover from a full-projection 413 by explicitly reading
the hierarchy-free root and a separate outline page. It must visibly retain
paging and uncertainty and must never feed the outline into complete-form or
complete-tree admission. Ordinary full detail, reader and editor owners remain.

Focused fixtures cover bounded SQL/order, continuation through denied rows,
parent/child revocation and unavailable authority, localization, redaction,
cursor context/expiry/tampering, malformed selectors and output refusal. Native
proof qualifies actual Core/database behavior and unchanged state before the
coherent both-engine/package/browser boundary. No permission cache, new worker,
read-time backfill or generic traversal framework is introduced.
