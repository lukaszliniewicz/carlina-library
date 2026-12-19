# ADR-0021: Configure public catalogue presentation explicitly

**Status:** Accepted\
**Date:** 2026-08-24\
**Target:** Phase 2 P2-09\
**Clarifies:** ADR-0001, ADR-0005, ADR-0010, ADR-0011, and ADR-0019

## Context

Free Library's protected installation context can describe a personal or
organizational installation, but its public runtime projection deliberately
omits identity. That boundary prevents a person's private installation name
from becoming public catalogue or search-engine copy merely because an
administrator completed setup.

The public catalogue nevertheless contains retained product and organisation-specific
copy in React, anonymous server-rendered HTML, and SEO fallbacks. A neutral or
renamed organizational installation needs one explicit way to control this
copy without changing WordPress site identity, leaking protected setup state,
or coupling presentation to an installed theme or optional host service.

## Decision

### Separate public state

Public catalogue presentation is a separate, non-autoloaded
`free_library_public_presentation` option. It is not part of the private
installation identity, a preset runtime mode, or another setup-adoption saga
stage.

Schema version 1 contains exactly:

```text
schema_version
revision
catalogue_name
catalogue_summary
```

`catalogue_name` is the public product/catalogue label from which owned headings
and descriptive fallbacks are composed. `catalogue_summary` is the public lead
and catalogue-description fallback. Both are required, bounded, plain-text
values. They accept no markup, URLs, identity metadata, theme settings, provider
configuration, or arbitrary extension keys.

The protected setup boundary provides:

- `GET /setup/presentation`; and
- `PUT /setup/presentation` as an exact desired-state replacement.

Both require `manage_options`. Replacement uses an expected revision,
byte-exact database compare-and-swap, idempotent no-op behavior, verified
readback, and finite conflict/error results. Read, activation, upgrade,
bootstrap, host detection, and preset preview never create or normalize the
option persistently.

A single independently owned option does not justify a durable multi-domain
saga. A later clear-to-compatibility command may restore the absent preimage,
but it must be an explicit protected action rather than an inferred reset.

### Privacy and preset behavior

Installation identity is never automatically copied into public presentation.
The setup assistant may visibly prefill a proposed catalogue name, but it saves
that proposal only after administrator review. This intentional duplication
allows a private personal or organizational identity to differ from public
copy.

All neutral product presets may configure the same public presentation. An
explicitly selected organisational profile may opt in as well; it is not
permanently privileged or frozen. Host/BuddyPress/LMS/theme presence
never creates presentation state or selects a name. Until an administrator
explicitly writes the option, an organisation production update preserves current copy
exactly.

### Compatibility projection

A missing, malformed, or unsupported presentation option produces the exact
legacy output at each existing consumer. In particular, the catalogue heading
and lead retain their present text, while the retained SEO fallbacks may keep
 their existing organisation-specific wording. This compatibility state is an
in-memory projection, not an option write.

Once valid explicit state exists, every owned public catalogue consumer uses
the configured name and summary consistently:

- the React catalogue heading and lead;
- the anonymous server-rendered catalogue heading and lead;
- public author and collection index summaries; and
- Free Library-owned item, author, collection, and catalogue SEO fallbacks.

The projection may expose only the two configured public text fields in
`freeLibrarySettings`. It never exposes the protected option revision, private
installation identity, configuration source, setup status, host topology, or
journal state.

Free Library does not take ownership of WordPress `blogname`, `home_url`, the
catalogue page title, root-site `WebSite`/`Organization` schema, or a host
theme's complete SEO document. Generic-theme `og:site_name` continues to use
the WordPress site name. Sitemap URL semantics do not change.

### Cache behavior

After a successful state-changing replacement, the writer invalidates its
option caches and bumps the existing public cache version. It does not claim to
purge an external page cache or CDN. A no-op replacement does neither.

### Deliberate deferrals

This decision does not configure logos, colours, publisher/contact/legal or
social metadata, public identity schema, WordPress admin/plugin labels,
technical logs, provider application names, host provider labels, or the
MCP's retained organisation metadata. The standalone shell theme and container remain
separate Phase 4 presentation/package work and contain no presentation-state
authority.

## Compatibility and safety invariants

- Existing installations have no public-copy change merely by updating or
  activating the plugin.
- Public presentation is explicit public data; private installation identity
  remains protected and identity-free at public runtime.
- Ordinary plugin installations never install, activate, overwrite, or depend
  on the standalone companion theme.
- The same presentation contract works for personal, circle, publisher,
  community, generic organization, container, and organisation configurations.
- Public and server-rendered consumers escape the plain-text projection for
  their output context.
- A malformed option fails to exact compatibility copy and never writes a
  repair from a public request.

## Implementation sequence

1. Land the strict option service, protected revisioned REST writer, cache
   invalidation, runtime ownership inventory, and contract tests.
2. Migrate React, anonymous SSR, index summaries, and Library-owned SEO
   fallbacks to the safe projection while proving missing-state output remains
   exact.
3. Add setup-assistant edit/review/conflict handling without changing the role
   adoption or catalogue-page journals.

## Consequences

Public catalogue identity becomes configurable without turning private setup
identity into public data or making the organisation's installation a fork. The separate state duplicates
a small amount of human-readable identity by design, but that duplication is
the privacy boundary.

## Rejected alternatives

- **Project installation identity automatically:** this can disclose a private
  personal or organizational name and makes unrelated identity edits public.
- **Store presentation inside the adoption journal:** ordinary copy editing is
  one independently owned option and does not need a multi-stage compensation
  saga.
- **Use WordPress site title as the catalogue name:** a plugin embedded in an
  existing site does not own the site's identity.
- **Infer organisation copy from optional integrations or theme presence:** installed
  software is neither identity nor administrator consent.
- **Put presentation authority in the companion theme:** catalogue copy must
  survive theme changes and work identically in embedded plugin mode.
