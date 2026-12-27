# ADR-0019: Separate standalone deployment from product configuration

**Status:** Accepted\
**Date:** 2026-08-24\
**Target:** Phases 2–4\
**Clarifies:** ADR-0011, ADR-0012, ADR-0017, and ADR-0018\
**Amended by:** ADR-0211

## Context

The first container milestone has often been called a “Personal Vault
container.” That is a useful first acceptance journey, but it conflates two
independent choices:

1. where Free Library runs—inside an existing WordPress site or in the
   supported standalone WordPress distribution; and
2. what the installation is for—one private owner, an invited circle, personal
   publishing, a community or organization, or the existing organisation profile.

The supported standalone distribution also needs a predictable visual shell.
Leaving the active presentation to whichever default theme happens to ship with
a WordPress image makes the experience version-dependent, while switching a
theme as an ordinary plugin side effect would be unacceptable on the organisation's site and other
embedded WordPress installations.

## Decision

### Two independent axes

“Standalone” describes deployment independence only. It is not a product mode,
authorization shortcut, or synonym for a single-user vault. Every supported
deployment uses the same plugin artifact, WordPress backend, setup contracts,
policy service, migrations, and preset vocabulary.

The product preset remains a separately reviewed choice:

| Deployment presentation | Supported product configurations |
| ----------------------- | -------------------------------- |
| Existing WordPress site | Preserve-current organisation where applicable, or an explicitly adopted neutral preset |
| Standalone root         | Personal Vault, Private Circle, Personal Publisher, or Organization Library |
| Standalone subpath      | Personal Vault, Private Circle, Personal Publisher, or Organization Library |

Presets initialize explicit identity, people/account posture, role intent,
collaboration exposure, and public-catalogue defaults. They never become
scattered `standalone_mode`, `personal_mode`, or `community_mode` branches.
Local-mount and WebDAV/Nextcloud sources are installation capabilities available
to every neutral preset once Phase 3 lands; they are not Personal Vault
features.

### Companion shell theme

The supported standalone distribution includes a separately versioned minimal
block theme. Its sole responsibility is to remove incidental WordPress-theme
presentation from the application shell and provide stable neutral layout and
design-token inputs around plugin-rendered content.

The theme may contain block templates, template parts, `theme.json`, and minimal
presentation assets. It must not own catalogue routing, setup state,
authorization, identity, ingestion, credentials, storage, or application
business logic. The plugin remains usable with any conforming WordPress theme.

The standalone container bootstrap installs and activates this theme as its
deterministic presentation baseline. That action belongs to the standalone
distribution/bootstrap, not plugin activation. Installing, activating, or
updating the plugin in an existing WordPress site—including the host—must
never install, switch, overwrite, or otherwise mutate the active theme.

The theme is built and checksummed as its own artifact from the same source tag
as the plugin and Compose bundle. It is not hidden inside the plugin ZIP.

### Browser-first onboarding

The standalone journey is capability-gated and browser-first:

1. the distribution starts WordPress, its database, the exact plugin artifact,
   and the standalone shell theme;
2. WordPress creates or authenticates the first administrator through its
   supported installation path;
3. the first authenticated administrator is taken to the protected Free Library
   assistant, while anonymous requests reveal no lifecycle or setup state;
4. the assistant keeps deployment presentation separate from product preset,
   then reviews identity, people/account posture, role intent, exposure, and
   canonical root or subpath routing;
5. the standalone bootstrap command family creates or claims the shell page,
   records exact preimages, configures front-page/permalink/rewrite state,
   verifies readback and direct reloads, and resumes or rolls back safely; and
6. after Phase 3, the same journey may configure an allowlisted local mount or
   server-side WebDAV/Nextcloud source, run readiness and dry-run inventory, and
   submit a reviewed durable import job.

Container startup may print or locally open the onboarding URL, but remote
deployments cannot assume that the Docker host owns the administrator's browser.
The stable contract is therefore that the first browser visit and authenticated
administrator journey reach onboarding without manual WordPress page,
permalink, theme, or menu surgery.

## Compatibility and safety invariants

- Plugin activation remains side-effect-minimal and theme-neutral.
- Existing sites retain their current theme, page, front-page, permalink, and
  rewrite settings unless an administrator explicitly invokes the matching
  protected setup operation.
- The organisational preset and ordinary organisation upgrades preserve current behavior.
- Root and subpath routing are separate first-class cases; a front-page shell is
  not treated as though it still had a catalogue slug prefix.
- Setup retries claim the same proven page and never create duplicates.
- Source credentials and arbitrary host paths never enter public or localized
  browser state. Source onboarding exists only after its server-side Phase 3
  registry, secret, egress, and durable-job boundaries exist.
- Theme selection cannot grant a capability or change policy.

## Consequences

The first public alpha can use Personal Vault as its most thoroughly documented
acceptance journey without limiting the standalone distribution to one person.
Additional neutral presets can use the same package as their Phase 5 people,
workspace, sharing, and publishing features mature.

The repository will eventually contain two presentation artifacts—the plugin
and the small shell theme—plus the Compose bundle, all built from one tag. This
adds packaging tests but prevents accidental coupling to WordPress's rotating
default theme and prevents the plugin from taking over unrelated sites.

## Rejected alternatives

- **Call the container a Personal Vault product mode:** deployment and product
  intent are independent and would drift into forks.
- **Rely on the current default WordPress theme:** its layout and defaults are
  outside Free Library's compatibility boundary and can change between images.
- **Bundle and activate a theme from plugin activation:** this would mutate
  existing and organisation sites during a normal update.
- **Move routing or setup logic into the theme:** changing themes would then
  break application behavior and violate plugin/theme separation.
- **Show WebDAV/local-source controls before Phase 3 exists:** a browser form is
  not a safe substitute for a source registry, server-side secrets, egress
  policy, or durable import jobs.
