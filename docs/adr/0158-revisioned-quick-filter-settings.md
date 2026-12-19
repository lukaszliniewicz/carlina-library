# ADR-0158: Revisioned quick-filter settings

**Status:** Accepted; source and native verification are recorded separately.

**Date:** 2026-10-26

## Context

Quick filters are public catalogue configuration written by approved editors and
administrators. Their former item-controller writer accepted partial unchecked
option effects and reported success. The editor could also submit before loading
or replace newer settings from a stale page.

## Decision

A dedicated service owns the two existing options. Public `GET /quick-filters`
returns schema version 1, an opaque revision, a native enabled boolean and ordered
label/icon records with string-valued parameter objects. Reads validate physical
state without writeback, salt initialization or provider access. Malformed stored
state is retained and reported unavailable. Unknown parameter keys survive edits;
empty and numeric-only maps remain JSON objects. WordPress's decoded PHP string
maps admit integerized numeric keys; no separate raw-body parser is introduced.

Approved catalogue editors and administrators save a complete configuration with
`expected_revision`. An optional native `expected_user_id` binds the current actor;
the browser always supplies it. Other top-level REST fields are ignored; filter
rows have exactly their three declared fields. MCP uses the same command.

One fixed installation-scoped advisory lock preserves existing driver, principal,
tenant and idle-connection ownership. Fresh physical state must match the revision.
The service sequentially writes through WordPress option APIs and proves each
physical result, including absent false and unchanged values. Earlier effects are
retained on uncertainty; the pair has no transaction or automatic rollback promise.
Success requires complete target proof and verified public-cache completion. Only
a freshly proved complete target can accompany the finite saved/cache-failed result.

The old item-controller GET remains a read alias for cached pages. Its POST returns
410 after the existing permission check; the unsafe writer is retired. The browser
owns its loaded revision, logical rows and session. Failed or uncertain saves retain
the draft and require an explicit reload; a server principal or WordPress nonce refusal requires a fresh
page/session. Mutating requests are never presented as cancelled remotely.

## Acceptance and limits

Focused record/editor fixtures and the shared lock matrix cover admission and
fault behavior. A separate disposable WordPress option/cache rehearsal covers
native absent/no-op writes, partial effects, cache failure, lock contention and
borrowed transactions. Source qualification, packaged acceptance and deployment
remain distinct. This decision adds no host dependency, settings mode, generic
option writer, schema migration or provider operation.
