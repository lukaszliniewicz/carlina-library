# ADR-0132: Explicit bookmark state and checked metadata ownership

Status: Accepted for this bounded implementation; verification and deployment are recorded separately.
Date: 2026-10-16
Depends on: ADR-0073

## Context

The bookmark endpoint toggles membership and ignores metadata-write results.
Repeating an uncertain removal can add the bookmark again. The saved-books view
also calls that endpoint after catalogue deletion, while its star action does not
refresh the saved list. A request-local static snapshot can survive WordPress
metadata-cache invalidation or a principal change.

## Decision

`PUT /users/me/bookmarks/{item_id}` accepts an exact boolean `is_bookmarked` and
returns the URL identity plus the checked desired state. The callback repeats
authentication and targets the current WordPress principal. Addition preserves
the existing item metadata-view policy; removal remains possible for stale or
inaccessible items. Profile tokens never become item credentials.

One finite owner keeps the existing serialized usermeta array. Setters and
bookmark privacy erasure require idle, autocommit-enabled InnoDB storage, lock the
WordPress user row, read fresh state, and verify the exact postimage before checked
owned completion. Repeated desired state preserves unrelated IDs and does not
create an absent row for removal. WordPress metadata APIs remain the writers;
their cache is invalidated around owned mutations, with no plugin static snapshot.
Malformed, duplicate or uncertain storage is retained and reported unavailable.
Serialized arrays must round-trip exactly with object construction disabled;
unusual external encodings are refused rather than silently rewritten.

Bookmark/profile reads distinguish proved absence from failed reads. Profile
visibility and credentials use bounded uncached metadata reads; unknown visibility,
duplicate rows or structured credentials cannot establish a public profile.

Both UI consumers and MCP move together to the explicit operation. The toggle
route and `bookmark_toggle` resource are retired, without a compatibility writer.
MCP tool contract version 2 and its schema hash require client discovery refresh.
The new `bookmark` resource requires a positive integer `id`, exact boolean
`data.is_bookmarked`, and no query parameters. It remains outside revision-bound
item PATCH/command guarantees. Existing bookmark data needs no separate conversion.

The client retains confirmed state while pending, coordinates duplicate action
views, and validates response identity/state. An uncertain response gets one fresh
read rather than another write. If that read fails, the control offers a status
check before another mutation. Completion events are principal-scoped and refresh
the saved workspace. Catalogue deletion has its own refresh callback.

## Limits

This does not coordinate arbitrary third-party metadata writers or external hook
effects, provide cross-client revision checks, or cancel a server mutation already
started. Privacy erasure retains its wider final absence check and may report a
retry/error after a concurrent re-add. Profile-settings multi-key write completion
remains separate maintenance work. Local/native proof does not establish packaged,
browser, deployed or provider acceptance.
