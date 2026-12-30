# ADR-0011: Presets as explicit, preview-only default intent

**Status:** Accepted\
**Date:** 2026-08-22\
**Target:** Phase 2, P2-03 and P2-04

## Context

The product architecture names five installation presets, but those presets do
not yet have one executable definition. Several underlying facilities are also
deliberately incomplete: the neutral capability vocabulary is not registered or
assigned, native workspaces and invitations belong to Phase 5, publishing feeds
and workflow remain future work, and activation still owns legacy page/default
creation.

A preset must therefore help an administrator understand and choose defaults
without pretending that a label such as Personal Vault is a runtime mode or an
authorization decision. Existing item and collection visibility, ownership,
share tokens, direct grants, optional group authority, and LMS gateways remain
canonical policy inputs. An organisational installation must retain its current behavior
unless an administrator later confirms a separately reviewed adoption command.

The architecture previously said that Personal Vault assigns every installation
capability to its owner. ADR-0008 intentionally keeps those capabilities inert
until a reversible adoption migration exists. That sentence needs an explicit
temporal meaning so that a descriptor cannot become an accidental role writer.

## Decision

Introduce schema version `1` of two pure, passively loaded contracts:

- `Free_Library_Preset_Contract` defines an ordered, metadata-only description
  of `personal_vault`, `private_circle`, `family_library`, `personal_publisher`,
  `organization_library`, and `iarf_organization`;
- `Free_Library_Exposure_Preview` validates explicit preset/choice input and
  returns an allowlisted, deterministic explanation of default exposure intent.

Both contracts are preview-only. They read no option, principal, role, page,
database row, host integration, provider, or filesystem path. They register no
route or hook and perform no write. Loading them during plugin bootstrap has no
runtime effect.

Each preset descriptor distinguishes three kinds of intent:

- **explicit default:** the architecture already decides a value;
- **choice required:** the assistant must ask rather than infer an optional
  value; and
- **preserve current:** adoption must retain an existing installation's value.

Unknown or malformed preset/choice input fails the preview closed with bounded
reason codes. Arbitrary input is never echoed into the result.

The presets have the following minimum meaning:

- **Personal Vault:** personal identity, neutral compatibility, one owner,
  hidden collaboration, and members-only catalogue/access defaults;
- **Private Circle:** personal identity, neutral compatibility, invite-oriented
  collaboration, with catalogue/access choices required until native workspace
  and invitation behavior exists;
- **Family Library:** personal identity, neutral compatibility, invite-oriented
  collaboration, and members-only catalogue/access defaults; like Private
  Circle it is for people the owner lets in, and families also keep books of
  their own;
- **Personal Publisher:** personal identity, neutral compatibility, one owner
  with optional contributors, and public catalogue/access defaults; publication
  workflow, feed behavior, and draft-versus-published rules remain deferred;
- **Organization Library:** organization identity, neutral compatibility,
  managed members and workspace-oriented collaboration, with optional exposure
  represented as explicit choices rather than guesses; and
- **Organisation profile:** organization identity, host compatibility, and
  preserve-current intent for existing exposure, role, and integration behavior.

Role-template intent may reference only the template keys defined by ADR-0008.
It describes a future adoption target and never a WordPress role slug,
registration, assignment, or effective permission. In particular, Personal
Vault's future target is to give the confirmed owner the administrator template;
no capability is assigned merely by selecting or previewing that preset.

## Exposure preview semantics

The preview accepts only a preset identifier plus explicit exposure choices
where that preset requires them. The two currently owned legacy setting targets
are `catalogue_visibility` and `access_visibility`, each limited to `public` or
`members_only`; the organisation profile instead returns `preserve_current` and no target value.

The result explains five distinct dimensions:

1. discovery;
2. content reading;
3. original or derivative download;
4. interaction such as annotation or comment; and
5. search-engine indexing.

Every dimension is marked conditional. The preview describes only the intended
default and the legacy setting it would eventually target. It is not a policy
decision and cannot promise that every existing resource becomes public or
private. Its stable caveats identify the still-authoritative publication,
resource audience, owner/grant/token, membership/group, LMS, operation-specific,
and indexing factors as appropriate. Interaction remains deferred because the
two global exposure settings do not define annotation or comment authority.

Content reading and download intent reflects both legacy defaults: a
members-only catalogue still denies an anonymous request before a public access
default is considered. Anonymous indexing intent reflects catalogue visibility,
not access visibility, and uses LMS projection classification rather than an LMS
gateway authorization call. Resource-level access overrides can still change a
concrete item's result, which is why every card remains conditional.

The preview contains no identity value, user or resource identifier, credential,
host topology, provider state, raw option value, arbitrary content, or detected
integration.

## Application boundary

Preset application is not part of these contracts. P2-05 and P2-06 must provide
a separate administrator-authorized sequence that:

1. reads a protected current-state snapshot;
2. constructs an allowlisted change journal;
3. shows exposure and compatibility consequences;
4. requires explicit confirmation and expected revisions;
5. applies bounded, idempotent writers;
6. verifies owned postconditions; and
7. exposes rollback and drift status.

That later sequence owns capability adoption, role assignments, page/default
creation, and transitions between presets. It may not reuse the
`free_library_installation_context` compare-and-swap as a fake transaction over
unrelated options. The initial read-only transport and assistant may render the
pure contracts, but they must not imply that previewed intent has been applied.

## Compatibility invariants

- Preset identifiers never become scattered `personal_mode`, `iarf_mode`, or
  equivalent runtime branches.
- Installation identity remains descriptive and grants no permission.
- Existing roles, capabilities, pages, settings, providers, items, collections,
  groups, grants, tokens, and LMS projections are unchanged by contract load or
  preview.
- Organisation exposure and integration behavior is preserved until a separately
  confirmed adoption command proves an explicit target.
- Registration remains external WordPress/site policy in this increment;
  invitations and native workspaces remain Phase 5 work.
- The protected preview is never added to the public catalogue bootstrap, SEO,
  MCP, or identity-free runtime context.
- Neutral and organisational installations consume the same descriptor and preview code.

## Consequences

The setup assistant receives one auditable source of truth for preset labels,
known defaults, unresolved choices, future template intent, and honest exposure
caveats. Tests can freeze those semantics before any migration touches a role,
page, or setting.

This also makes the UI slightly less magical: selecting a preset does not
instantly reconfigure the site. That friction is intentional until the adoption
journal and rollback path exist.

## Relationship to earlier ADRs

ADR-0011 refines the preset consequences of ADR-0008 and the separation of
identity, policy, and configuration in ADR-0003, ADR-0004, ADR-0005, and
ADR-0010. It does not supersede their no-inference, redaction, concurrency, or
authorization rules.

## Rejected alternatives

- **Apply settings while returning the preview:** that combines explanation and
  mutation and cannot provide the required adoption journal or rollback.
- **Treat preset identifiers as runtime modes:** modes would spread conditional
  behavior across callers and make transitions and compatibility untestable.
- **Infer the organisation profile from installed plugins or existing data:** detection is not
  operator intent and may be incomplete or unhealthy.
- **Choose public exposure for every optional preset field:** `Optional` means an
  administrator decision, not permission to guess.
- **Describe exposure as an effective allow/deny result:** only the canonical
  operation policy can decide a concrete request.
- **Assign capabilities from role-template intent:** ADR-0008 requires explicit,
  reversible adoption and parity evidence first.
