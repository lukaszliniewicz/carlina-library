# ADR-0010: Protected revisioned setup-state boundary

**Status:** Accepted\
**Date:** 2026-08-22\
**Target:** Phase 2, P2-01

## Context

ADR-0001 introduced `free_library_installation_context` as a read-only,
legacy-default normalization boundary. ADR-0005 reserved future writes for a
capability-protected transport with schema validation, optimistic concurrency,
redaction, and idempotency. Phase 1 has now closed with neutral policy and
optional-integration compatibility evidence, so Phase 2 can add the first
explicit setup write without changing legacy behavior implicitly.

WordPress `update_option()` does not accept an expected old value and therefore
cannot by itself prevent two setup clients from overwriting one another. Setup
state also contains personal or organizational identity and must not be exposed
through the public catalogue bootstrap, SEO, MCP, or generic diagnostics.

## Decision

Add a dedicated setup-state service and two protected REST operations:

- `GET /free-library/v1/setup/state` returns the normalized protected state;
- `PUT /free-library/v1/setup/state` executes only the versioned
  `installation_context.replace` command; and
- both operations require the existing `manage_options` authority. The inert
  Free Library capability vocabulary is not registered, assigned, or treated as
  effective authority in this slice.

The sole persisted option remains `free_library_installation_context`, owned by
the setup-state service. Its schema remains version `1` and gains an optional
non-negative integer `revision`. Old readers ignore that additive field. Missing,
malformed, or wrong-schema data continues to normalize to the legacy state at
revision `0` and is never repaired by a read, bootstrap, activation, or upgrade.

An explicit stored value contains only:

```text
schema_version
revision
setup_status: unconfigured | configured
compatibility_profile: neutral | iarf
identity:
  kind: personal | organization | null
  name
  slug
```

`legacy` remains a read compatibility state and cannot be written as operator
intent. `iarf` is selected only by an administrator; detecting host,
BuddyPress, LMS, a theme, or existing organisation-shaped data never selects it.
Configured state requires a valid identity kind and non-empty normalized name.
Unconfigured state stores an empty identity.

The protected response is an allowlisted envelope containing schema and command
versions, revision, `legacy` or `explicit` configuration source, and the
installation fields above. It contains no detected-host topology, credentials,
policy decisions, role assignments, provider state, or arbitrary option data.
The existing public installation-context projection remains identity-free and
does not expose the setup revision.

## Concurrency and idempotency

`PUT` requires the complete desired installation state plus
`expected_revision` and `command_version: 1`.

- Invalid commands or state fail before a database write.
- A mismatched revision returns a stable conflict response and writes nothing.
- At the current revision, an identical desired state is a no-op success and
  does not increment the revision.
- A changed desired state is stored at `revision + 1`.
- An absent-row insert uses WordPress's unique option name as the arbitration
  point. A concurrent insert is re-read and resolved as either the current
  result or a conflict; it is never reported as an unverified success.

For an existing row, the service performs a prepared conditional update against
the exact previously read serialized `option_value`. A zero-row result is a
concurrency conflict unless a bounded readback proves the already-requested
state under the command's idempotency rules. Database errors and unverifiable
outcomes fail closed with redacted errors.

Direct conditional SQL is limited to this one privately owned option because
WordPress has no option-level compare-and-swap API. After a verified insert or
update, the service invalidates the relevant option, all-options, and not-options
cache entries, re-reads the database row, and verifies the exact revisioned
state before returning success. The option is non-autoloaded. This exception
does not establish a generic direct-option writer or bypass authority owned by
existing settings/provider services.

## Compatibility invariants

- No GET, plugin bootstrap, activation, upgrade, or feature detection writes
  setup state.
- Existing missing/malformed options retain legacy behavior until an explicit
  authorized replacement succeeds.
- `items.author_id`, `collections.author_id`, bibliographic creators, BuddyPress
  groups, grants, tokens, and LMS projections are unchanged.
- The command does not register or assign roles/capabilities, create pages,
  enable integrations, alter legacy settings, or invoke optional hosts.
- Identity is descriptive, never an authorization principal or policy input.
- Neither protected request data nor identity appears in public runtime, logs,
  error details, MCP, SEO, inventories, or policy-observation payloads.
- Presets, adoption preview/apply/verify/rollback, activation changes, public
  identity/copy projection, connector secrets, and the assistant remain separate
  Phase 2 work items.

## Consequences

Phase 2 receives a real resumable persistence boundary on which the setup UI and
presets can later depend. Concurrent administrators cannot silently overwrite
one another, and repeating an identical request against the current revision
does not create a new revision.

The service deliberately writes only installation identity and explicit profile
intent. It does not yet make a neutral install useful by itself; preset
application, capability adoption, activation cleanup, and source/container work
remain gated by their own plans and evidence.

## Relationship to earlier ADRs

This ADR activates only the future-writer portions deferred by ADR-0001 and
ADR-0005. Their legacy defaults, ownership distinctions, redaction rules,
no-inference rule, and public-exposure constraints remain accepted and binding.

## Rejected alternatives

- **Use `update_option()` after a revision check:** the check and update are not
  atomic, so a concurrent writer can be overwritten.
- **Serialize setup through an expiring WordPress lock:** lock expiry and delete
  races do not prove compare-and-swap and can strand or overwrite state.
- **Infer the organisation profile during first read:** detection is not operator intent and would
  make an ordinary update change behavior.
- **Expose identity in the existing public bootstrap:** setup identity is
  personal/organizational state; public copy requires its own explicit Phase 2
  projection and exact host compatibility evidence.
- **Fold presets, role adoption, and activation into this command:** doing so
  would turn a bounded identity write into a broad, difficult-to-roll-back
  migration before those owners have separate contracts.
