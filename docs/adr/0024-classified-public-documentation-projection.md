# ADR-0024: Publish documentation through a classified projection

**Status:** Accepted for the documentation classification; the projection is retired (December 2026)\
**Date:** 2026-08-24\
**Target:** Phase 2 P2-07 / DOCS-004\
**Complements:** ADR-0019 and the open-source readiness contract

> **Update (December 2026):** this repository is now the public source and
> Library development happens here by pull request. The classified
> documentation boundary remains in force for public surfaces; the source
> projection, the `private_*` classifications and the replacement
> relationships are retired, and operations material lives in a separate
> operations repository.

## Context

The working repository deliberately retains information that is valuable for
maintaining the current deployment: operator runbooks, host-specific
deployment scripts, environment topology, recovery observations, an append-only
implementation ledger, automated-agent guidance, and archived investigations.
Deleting or cosmetically rewriting that material would destroy useful evidence.
Publishing the entire working tree unchanged, however, would expose operational
fingerprints and make host-specific instructions look like generic product
requirements.

The distributable plugin has a narrower but immediate problem. It packages
`free-library/MCP.md` as the MCP help resource, so that document is runtime
product material rather than a private root-level runbook. Its current live deployment
URL, client identifiers, environment-variable names, and deployment framing
would enter every neutral plugin ZIP even though the endpoint and protocol are
already installation-agnostic.

The future public Git history and branch/tag shape remain undecided under
`RELEASE-006`. Documentation classification must be useful now without silently
choosing whether the eventual public repository retains all reachable history or
is produced from a reviewed clean projection.

## Decision

### Keep one authoritative private working repository

The present working repository remains the complete maintenance record. Private
operator and historical material is retained in place until an explicit public
source exporter and repository-history policy are accepted. DOCS-004 does not
delete, relocate, rewrite, or pretend to sanitize the append-only ledger,
archived reviews, environment reference, deployment runbooks, deployment
scripts, or internal agent guide.

Public source is therefore an explicit projection, not an assertion that every
tracked path is suitable for publication. A schema-versioned inventory
classifies every tracked documentation/operator surface as one of:

- `public`: suitable for the future public source projection;
- `public_runtime_document`: shipped in the plugin and required to remain
  neutral;
- `public_template`: a generic replacement for a private operator document;
- `private_operator`: retained operational or coordination material;
- `private_historical`: retained historical evidence; or
- `mixed_requires_projection`: valuable mixed history that is excluded until a
  separately reviewed public projection exists.

The inventory records paths, classifications, replacement relationships, and
stable policy identifiers only. It must not copy hostnames, aliases, paths,
credentials, content, recovery commands, or other sensitive evidence into a
second file.

Every tracked Markdown, PowerShell, and public-template surface must match
exactly one inventory rule. Overlapping rules, missing tracked surfaces,
untracked claimed paths, invalid replacement links, and a public replacement
that is itself private fail the documentation audit. Adding a document or
operator script therefore requires an explicit classification rather than
silently inheriting publication status.

### Neutral public replacements, not fictional runbooks

The public projection uses bounded neutral templates for environment and
deployment configuration. Templates describe required categories, placeholders,
secret-handling rules, verification evidence, and safety boundaries; they do
not claim to describe the maintainer's hosts. The root README links the neutral
product material and explains that private operator/history documents are not
part of the public projection.

`free-library/MCP.md` remains at its exact runtime path and is rewritten as a
neutral product guide. Examples use reserved example domains or explicit
placeholders, neutral client/server keys, and a generic secret variable. The
host installation may configure the same endpoint in its private deployment material, but the
plugin ZIP must not publish a live deployment URL or organisation-branded client setup.
This is documentation-only: the MCP protocol, routes, permissions, tools,
resources, prompts, metadata namespace, and Phase 8 identity work do not change.

### Fail closed in normal quality and packaging paths

A dedicated read-only audit validates the classification inventory and scans
only declared public product/runtime/template surfaces for concrete
infrastructure fingerprints. The scan rejects non-placeholder deployment URLs,
host absolute paths, SSH command examples or aliases, concrete backup artifact
paths, and host-specific runtime setup identifiers while allowing reserved
example domains, standards/documentation links, and explicit placeholders.
Errors report policy IDs and relative paths, never the matched value.

The normal open-source audit invokes this boundary. The plugin archive builder
also validates the source runtime document and the extracted archive copy, so
direct use of the shared builder cannot package a stale branded MCP guide. Node
20 or newer is already the repository build requirement and becomes an explicit
prerequisite of that shared archive builder. Packaging remains local and makes
no external request.

The audit proves classification and neutral public documentation; it does not
create or publish a Git projection. `audit:open-source-release` continues to
fail while any open readiness blocker remains. Closing DOCS-004 therefore does
not close rights, notice, governance, support, trademark, security-contact,
history, or retained-artifact decisions.

## Compatibility and safety invariants

- No runtime PHP, JavaScript, REST, MCP, host, LMS, BuddyPress, setup,
  provider, source, storage, or database behavior changes.
- The plugin ZIP still contains `free-library/MCP.md` at the same path and the
  MCP help resource remains resolvable.
- Private documents and scripts remain available to the maintainer and are not
  rewritten as though their historical evidence were generic.
- The implementation ledger remains append-only; any future public history is a
  derived projection, not a destructive edit of verified history.
- A public template never contains real credentials, endpoints, aliases,
  private paths, user content, or a claim that an example environment was
  verified.
- Classification is exact and fail-closed, but it is not a secret scanner or a
  substitute for the existing reachable-history audit.
- No audit contacts production, development, Nextcloud, Proxmox, a provider, or
  sibling application.

## Consequences

The project can preserve the operational memory needed to keep the host compatible
without treating it as publishable product copy. The runtime artifact becomes
neutral immediately, and future public-source creation has a machine-checkable
input boundary instead of an oral list of files to remember. The eventual
branch/history exporter still needs its own reviewed implementation and release
decision.

## Rejected alternatives

- **Delete the private documents:** this destroys maintenance and incident
  evidence without solving reachable-history policy.
- **Sanitize the existing operator runbooks in place:** placeholders would make
  them less useful to the operator while still leaving archived history and
  mixed records unresolved.
- **Publish the complete repository because no credential signature was found:**
  credentials are not the only sensitive or confusing operational evidence.
- **Exclude `free-library/MCP.md` from the plugin ZIP:** the runtime help resource
  points to that exact product document and should remain useful offline.
- **Make host examples the generic default:** the organisation profile is an optional organizational
  identity and compatibility profile, not the neutral product identity.
- **Choose or rewrite public Git history in this slice:** that decision combines
  provenance, release, downstream-clone, and artifact-retention concerns owned
  by RELEASE-006.
