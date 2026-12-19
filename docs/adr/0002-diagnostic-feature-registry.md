# ADR-0002: Diagnostic feature registry before configuration authority

**Status:** Accepted\
**Date:** 2026-08-11\
**Target release:** `1.7.19`

## Context

Free Library already has settings for localization, the variant player, video
providers, and catalogue/access visibility. Their defaults and effective gates
are spread across the current bootstrap, settings, helper, REST, and service
paths. The new installation context provides a versioned description of setup
state, but it deliberately does not own those settings.

The project needs one place to inspect the present configuration before an
installer or preset can safely write it. Making that place authoritative now
would allow an ordinary production update to change access, provider selection,
or host/LMS/BuddyPress behavior before configuration ownership and policy
semantics are settled.

## Decision

Introduce `Free_Library_Feature_Registry` schema version `1` as an inert,
server-side diagnostic boundary.

- The class is required during normal plugin bootstrap so it is available to
  later protected tooling, but normal bootstrap does not request a snapshot.
- A requested snapshot reads the normalized installation context once and
  directly reads exactly these six existing non-secret options:
  `free_library_localization_enabled`,
  `free_library_variant_player_enabled`,
  `free_library_video_stream_provider`,
  `free_library_video_archive_provider`,
  `free_library_catalogue_visibility`, and
  `free_library_access_visibility`.
- It invokes the existing localization-migration readiness gate once. That gate
  retains ownership of its rollout-option and database-schema checks; the
  registry neither duplicates nor replaces them.
- It distinguishes stored configuration from missing legacy defaults, requested
  feature state from migration readiness, detected integrations from operator
  intent, and observed enum values from the accepted current values.
- It reuses only normalized setup status, compatibility profile, and detected
  integrations from the installation context. It omits installation identity.
- Missing settings report their current legacy defaults. The registry does not
  write those defaults or turn them into explicit configuration.
- The snapshot is not added to the public React bootstrap, a REST route, the MCP
  surface, or any other client contract in this release.
- Existing helpers, access checks, settings, providers, and host integrations
  remain the sole runtime authorities. No caller may use this diagnostic
  snapshot as an authorization result.

## Compatibility invariants

- No option, table, user meta, cache, role, capability, route, page, cron event,
  activation path, or upgrade path is created or changed.
- Producing a snapshot performs no option write, current-user/capability check,
  provider call, or host/LMS/BuddyPress method call or instantiation.
- Missing or malformed installation configuration remains the legacy profile.
- Existing public catalogue and access defaults remain `public`.
- Existing video provider defaults remain `youtube` for streaming and
  `google_drive` for the archive.
- Localization and the variant player continue to use the established
  migration-readiness gate plus their existing option values.
- Detected integration availability never implies that the operator enabled or
  selected an integration.

## Consequences

Positive:

- future setup work can compare configured, valid, ready, and detected state
  without scraping unrelated runtime code;
- invalid stored values become observable without being normalized or silently
  repaired;
- test contracts can freeze the legacy defaults and the direct option-read
  boundary before a writer is introduced;
- the class can travel through the normal plugin update artifact without
  changing production behavior.

Costs and follow-up:

- P0-06 remains in progress: this snapshot is not the resolved frontend feature
  contract described by the target architecture;
- an explicit configuration-ownership and persistence decision is still needed
  before presets or an installation wizard can write state;
- capability-protected admin/setup transport and redaction rules remain to be
  designed;
- future runtime resolution must include principal policy and connector health
  without turning diagnostic availability into permission.

## Rejected alternatives

- **Immediately localize the snapshot to React:** this would create a public API
  before its consumers, privacy boundary, and compatibility rules are settled.
- **Have the registry call existing provider and host services:** diagnostics
  would gain side effects and become sensitive to load order and external
  availability.
- **Persist legacy defaults while reading them:** a read-only update would
  silently classify existing installations and complicate rollback.
- **Infer operator intent from detected plugins:** installed or loaded code does
  not prove that an administrator selected it for this library.
- **Use the registry for authorization:** configuration visibility is not an
  access-policy decision, and conflating them would endanger existing sharing,
  LMS, and host behavior.
