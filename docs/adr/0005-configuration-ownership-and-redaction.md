# ADR-0005: Configuration ownership, persistence, and redaction boundaries

**Status:** Accepted\
**Date:** 2026-08-12\
**Target:** Phase 0, P0-06

## Context

Free Library configuration currently lives in WordPress options, database-backed
type settings, activation/upgrade state, provider credential services, localized
React data, host-plugin contracts, and hard-coded legacy defaults. The read-only
installation context and diagnostic feature registry deliberately observe only a
small part of that state.

An installation wizard and presets will eventually write configuration. Before
that happens, each value needs an owner, sensitivity class, public-exposure rule,
and migration posture. Otherwise a convenient generic settings endpoint would
become an accidental secret exporter and a second authorization system.

## Decision

Introduce schema version `1` of a metadata-only configuration contract and a
machine-searchable runtime-state inventory. They classify current state without
reading, normalizing, persisting, or exposing stored values.

### State distinctions

New code must keep these states separate:

- **stored/configured:** an administrator or legacy writer persisted a value;
- **requested:** the stored value asks for a feature or provider;
- **ready:** migrations and required local schema are usable;
- **detected:** an optional host contract is currently loaded;
- **operator intent:** an administrator explicitly selected an integration;
- **healthy:** a configured dependency passed a bounded runtime health check;
- **effective:** policy permits use and all required configured/ready/healthy
  conditions hold.

Detection never implies intent, readiness, health, or permission. Missing legacy
options retain their current read defaults without being written as explicit
configuration.

### Ownership domains

- **Installation identity:** setup status and personal/organization presentation;
  never an authorization owner.
- **Behavioral configuration:** catalogue/access defaults, feature requests,
  provider selection, pagination, and other legacy settings.
- **Policy configuration:** future audiences, roles, capabilities, and sharing
  defaults; cannot be added until the policy contract is authoritative.
- **Secrets:** OAuth client secrets, refresh tokens, encryption keys, app
  passwords, and equivalent connector credentials.
- **Operational state:** migration markers, cache revisions, locks, cleanup
  queues, retry state, and health observations.
- **External authority:** BuddyPress, host, and LMS contracts. Availability
  is observed locally; their owned policy and publication state is not copied
  into generic Library options.

Existing settings classes, lifecycle code, provider services, and host services
remain the writer authorities until an explicit migration assigns a new owner.
The metadata contract does not itself become a writer.

### Sensitivity and exposure

Each inventoried value is classified as one of:

- `public`: intentionally safe for an anonymous client contract;
- `behavioral`: non-secret but capable of changing product or access behavior;
- `topology`: reveals installed services, paths, IDs, or availability;
- `personal`: identifies a user or contains workspace/research state;
- `server_only_secret`: credential or cryptographic material;
- `operational`: migration, cache, retry, lock, or maintenance state.

Public exposure is separately classified as `none`, `presence_only`,
`protected_admin`, or `public_runtime`. A value is never public merely because it
is non-secret. Secrets may expose only an explicitly designed presence/health
boolean through a protected payload; their values never enter diagnostics,
localized JavaScript, REST/MCP output, logs, inventory files, or policy results.

### Future persistence

A future setup writer must provide:

- a capability-protected admin transport;
- schema version and optimistic concurrency token;
- preview of preset changes before commit;
- explicit separation of identity, behavior, policy, and secret writes;
- validation against the declared contract;
- audit records that redact personal and secret values;
- idempotent adoption of legacy settings and a rollback plan;
- no write inferred solely from plugin detection or visiting a setup page.

Connector credentials should be stored behind server-side secret references.
Ordinary configuration stores only the reference and non-sensitive metadata.

## Compatibility invariants

- The Phase 0 contract and inventory perform no option, database, user, provider,
  filesystem, network, or host-plugin read or write during bootstrap.
- No existing default, setting form, localized key, activation/upgrade action,
  migration marker, OAuth flow, or provider selection changes.
- The diagnostic feature registry retains its exact direct option boundary and
  remains non-authoritative.
- Public catalogue and reader clients receive no new configuration payload in
  this slice.
- Inventory entries contain metadata and source anchors, never production or
  development values.

## Consequences

P0-03 can detect unclassified runtime state in tests, and P0-06 gains an explicit
ownership/redaction boundary before persistence exists. The inventory is a
maintained engineering artifact, not a runtime database or an excuse to expose
every option through a generic API.

The setup wizard remains deferred until policy semantics, capability ownership,
and activation/upgrade characterization are sufficient to authorize writes.

## Rejected alternatives

- **Expose all `free_library_*` options to the setup client:** the namespace
  contains credentials, locks, migration state, paths, and behavior-affecting
  values with different owners.
- **Write inferred defaults during upgrade:** existing installations would be
  silently classified and rollback would no longer restore the previous state.
- **Store connector passwords in the installation context:** identity and secret
  lifecycles, access rules, and redaction requirements differ.
- **Treat provider authorization as health:** a stored token can be expired,
  revoked, wrong-account, or unable to reach the configured source.
- **Let presets remain runtime modes:** presets initialize explicit values; they
  do not become scattered conditional branches.
