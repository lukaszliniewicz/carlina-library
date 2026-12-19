# ADR-0001: Additive installation context with legacy defaults

**Status:** Accepted\
**Date:** 2026-08-11\
**Target release:** `1.7.19`

## Context

Free Library needs explicit personal and organizational installation identity,
setup state, and integration capability discovery. Existing production sites do
not contain that configuration and already rely on the host, LMS,
BuddyPress, ownership, visibility, tokens, routes, and activation/update
behavior.

Inferring a new mode during upgrade or using identity as an authorization input
would make an apparently ordinary plugin update capable of changing access.

## Decision

Introduce `Free_Library_Installation_Context` as a read-only normalization
boundary with schema version `1`.

- The optional storage key is `free_library_installation_context`.
- Missing, malformed, or wrong-schema data normalizes to `legacy` setup status,
  a blank identity, and the `legacy` compatibility profile.
- Valid future states are `unconfigured` and `configured`.
- Identity kinds are `personal` and `organization`.
- A configured identity requires a valid kind and non-empty sanitized name.
- Integration detection reports already-loaded BuddyPress, host, and
  LMS contracts without autoloading, instantiating, or invoking them.
- The context is diagnostic only. It cannot grant access, reassign ownership,
  alter visibility, select a route, enable an integration, or override an
  existing host service.
- Release `1.7.19` adds no option writer, schema migration, activation step,
  setup UI, role, page, cron event, or REST route.
- Existing top-level frontend configuration remains unchanged; the context is
  an additive nested value that current clients may ignore.
- The catalogue bootstrap receives a public runtime projection that omits the
  installation identity, including its name and slug.

The full server-side normalized context contains an identity name and slug for a
future explicit writer. A future setup flow must expose that data only through a
capability-protected admin payload; it must not add identity fields back to the
public catalogue projection merely because the script is enqueued.

## Compatibility invariants

- `items.author_id` and `collections.author_id` continue to identify WordPress
  user ownership.
- `authors.network_user_id` remains only the optional link between a
  bibliographic creator and a host user.
- Existing LMS publication, access-policy, localization, projection, and upload
  services remain the sole LMS authority.
- Existing host approval and host search contracts remain unchanged.
- Existing BuddyPress group IDs, activity, notifications, and cleanup remain
  unchanged.
- No existing option is rewritten, and the new option is read exactly once per
  requested snapshot.
- A host contract not yet loaded reports unavailable diagnostically; the
  Library does not change plugin boot order to discover it.

## Consequences

Positive:

- later setup and identity work receives one versioned input boundary;
- existing installations acquire no inferred identity or behavior;
- optional-host capability drift can be observed and tested without calling the
  host;
- the slice can use the normal plugin version/artifact update path.

Costs and follow-up:

- this is not yet an installer or feature registry;
- activation/upgrade characterization remains required before persisting setup
  state;
- a capability-protected admin/setup payload remains required before any
  identity writer;
- future schema changes need explicit normalization and migration rules.

## Rejected alternatives

- **Infer the organisation profile from installed classes:** installation state would change
  with plugin load order and could conflate detected capability with operator
  intent.
- **Write defaults during activation/upgrade:** existing sites could be silently
  classified and later behave differently.
- **Reuse `author_id` as installation identity:** this would break ownership,
  sharing, activity, LMS projection, and staged-upload contracts.
- **Add the setup REST/UI now:** persistence and authorization would outrun the
  compatibility harness.
