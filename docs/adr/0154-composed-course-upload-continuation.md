# ADR-0154: Composed course upload initiation and continuation

- Status: Accepted for bounded implementation; installed qualification is pending.
- Date: 2026-10-21
- Extends: ADR-0111, ADR-0150 and ADR-0153.

## Context

The host course upload initiation calls the native Library provider route. It
does not pass through Library's MCP caller, which owns that caller's upload
reservation and URL replacement. A composed caller must protect its own upload
response before serialization. It cannot forward its access token to Library or
return a provider session URL under a revocable OAuth delegation.

Attaching a newly staged version also advances the course revision. The strict
mutation preflight correctly rejects an old expected revision, but repeating it
for every byte would reject the upload that caused that legitimate advance.

## Decision

The host owns the wrapper around its native Drive and YouTube initiation calls.
It uses Library's existing target authority and delegated-upload service to
reserve the original credential before provider effects and replace the returned
session URL with the local ticket. OAuth initiation requires exact size and MIME
declarations. Method, maximum chunk size and expiry survive the composed response.
Library's own MCP wrapper remains responsible for its existing call path.
Native browser and Application Password behavior remains unchanged.

New mutations retain strict `preflight_media_upload`. A separate read-only
`revalidate_media_upload` gateway operation checks current native management,
migration readiness and the exact entity/role/language/timeline context at
the server's current course revision. The original revision must be positive and
no newer than the current revision. The response echoes the original tuple and
reports the current revision separately; it never rebinds the frozen ticket.

Library exposes this operation only through its existing authoring adapter and
fixed internal continuation helper. A healthy older contract-v1 gateway lacking
the extension retains the existing strict preflight. A present extension that
denies, throws or returns malformed/unavailable data cannot fall back.
HTTP upload request fields cannot select continuation mode.

Before each byte/status request, Library still verifies the original delegation,
actor, scopes, expiry, pending version, provider identity and immutable staged
claim. Current native permission or entity loss denies the request before
provider forwarding. Anonymous transfer keeps the ambient WordPress actor zero.
Stage completion, new mutations and publication retain their existing guards.

## Acceptance

Focused tests distinguish strict mutation freshness from continuation, exercise
older peers, and reject context, stage, account and permission drift. Installed
composition must create the upload through the host, accept its initial local
status request after attachment advances the revision, and deny old tickets on
native permission or grant loss before provider effects. Exact package, client
and live-provider qualification remain separate gates.
