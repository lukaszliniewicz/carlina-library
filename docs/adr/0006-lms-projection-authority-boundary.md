# ADR-0006: LMS projection authority and degradation boundary

**Status:** Accepted\
**Date:** 2026-08-12\
**Target:** Phase 0 P0-09; Phase 1 P1-05 and P1-06

## Context

Free Library can represent ordinary Library resources, Library-owned resources
linked to an LMS course, and derivative projections owned by the LMS. The
current read helper enters LMS policy only when two concrete LMS classes are
present. If either class is absent, an LMS-marked item can fall through to
ordinary Library visibility, membership, grant, or token rules. Reader, media,
search, SEO, and canonical-URL paths inherit parts of that behavior.

The write boundary is more conservative: a valid owned marker remains
LMS-managed even when the LMS services are unavailable. Read and write paths
therefore do not use one ownership classification. The host also currently
marks explicitly linked Library-owned items with `lms_mode`, so treating that
flag alone as external ownership changes their read semantics. The column also
predates projection ownership and is still emitted as a structural-container
flag by the ordinary Library editor. Finally, the LMS access policy deliberately
permits archived published content while the active snapshot lookup accepts
only a currently published course.

Class presence is not runtime readiness. PHP services may be loaded while a
controlled database migration is pending, during a mixed deployment, or with an
incompatible method contract. Free Library must not reconstruct LMS policy or
query LMS-owned tables to compensate.

## Decision

Treat LMS-owned projections as resources governed by an external authority.
Free Library may render and deliver them, but it must never substitute local
Library policy when that authority is unavailable.

### Local projection classification

A pure, no-I/O classifier normalizes every item into one of these states:

| State          | Meaning                                                                   |
| -------------- | ------------------------------------------------------------------------- |
| `standalone`   | Ordinary Library resource, including legacy structural `lms_mode` rows    |
| `linked`       | Library-owned resource associated with an LMS course                      |
| `owned`        | Explicit current LMS-owned projection                                     |
| `legacy_owned` | LMS-owned projection predating the explicit ownership marker              |
| `ambiguous`    | LMS-marked row whose ownership cannot be proved safely from local markers |

Neither an unmarked historical `lms_mode` row nor `linked` transfers authority.
Both remain subject to ordinary Library read, write, sharing, and publication
policy. `owned` and `legacy_owned` remain write-protected independently of LMS
runtime health. `ambiguous` rows have actual LMS marker evidence that cannot be
validated; they are not silently reinterpreted as standalone, public access is
denied, and writes require explicit reconciliation.

### Versioned provider contract

The host exposes a small, additive LMS Library gateway with a versioned
contract. It owns:

- capability-specific readiness, including service shape, database version, and
  controlled migration state;
- immutable published or retained archived snapshot selection;
- LMS overview and content decisions;
- translator/worker policy and other LMS-owned relationships;
- the canonical host course URL and publication revision.

The contract returns stable decision envelopes such as `allow`, `deny`,
`not_published`, and `unavailable`. It does not expose credentials, arbitrary
course rows, exception messages, or LMS table details.

Free Library consumes the gateway through a local adapter that validates the
advertised contract, normalizes every response, and catches runtime failures. A
bounded legacy adapter may use the existing publication/access-policy pair when
the new gateway is not yet installed but the complete callable contract is
healthy. This compatibility path permits either plugin to be updated first. It
must fail closed when the pair is absent, partial, incompatible, or malformed.

The installation-context and feature-registry diagnostics are not
authorization sources and are not consulted for an allow decision.

### Operation behavior

| Projection state      | Public read/discovery behavior                    | Mutation behavior             |
| --------------------- | ------------------------------------------------- | ----------------------------- |
| Standalone or linked  | Existing Library policy                           | Existing Library policy       |
| Owned and ready       | LMS gateway decision                              | Existing LMS-managed conflict |
| Owned and unavailable | Omit from discovery; non-enumerable direct denial | LMS-managed conflict          |
| Ambiguous             | Omit from discovery; non-enumerable direct denial | Reconciliation conflict       |

An unavailable authority must not produce a local Library canonical URL,
sitemap entry, SEO indexability result, public count, search result, Reader
asset, cover, download, or MCP discovery result. Administrative health surfaces
may return a structured `503`; known external ownership continues to return the
existing `409` mutation conflict.

A media capability proves a narrow bearer grant and resource binding. It does
not replace current LMS authority. Reader, download, and cover delivery for an
owned projection revalidate LMS authority at delivery time or bind the
capability to an independently verifiable authority revision.

A WordPress editor or administrator role is not an LMS allow decision. It may
retain redacted catalogue diagnostics for an owned or ambiguous row, but direct
item enrichment and Reader, download, cover, and capability delivery still
require the action-specific LMS decision. Diagnostic responses omit versions,
source/storage locators, cover locators, bearer credentials, and delivery URLs
when content authority denies or is unavailable.

### Caching and transitions

LMS-sensitive decisions are request-local unless a cache key includes the
projection/publication revision, operation, principal or anonymous scope, and an
authority-readiness generation. Publication, withdrawal, migration, activation,
deactivation, and readiness transitions invalidate catalogue, canonical, SEO,
sitemap, and delivery state that could expose an owned projection.

The public catalogue carries a private, pre-scrub classification envelope to
its cache and internal search consumers. The envelope is never part of the REST
representation. Cached lists influenced by externally owned candidates include
an authority-readiness signature and are discarded before use when that
signature changes; standalone-only cache hits do not discover or load the
optional gateway. Aggregate discovery excludes all marker-bearing rows by
default and adds back only classifier-confirmed linked resources from a bounded
candidate scan. A failed candidate scan remains fail closed.

## Compatibility and rollout

1. Add the provider gateway and cross-repository contract tests without removing
   the legacy pair.
2. Add the local classifier/adapter and compare the state matrix in isolated
   tests and production-like preflight.
3. Enforce the boundary for Reader, media, and download delivery, then for
   discovery, SEO, sitemap, MCP, and canonical URLs.
4. Audit current linked and ambiguous rows with preflight/apply/verify tooling.
   Do not rewrite ownership automatically during plugin activation or a web
   request.
5. Stop new linked associations from mutating their canonical Library source;
   retain read-through support for historical linked markers until a controlled
   reconciliation has completed.

The gateway is additive and has no setup, schema, role, identity, or storage
side effect. A neutral installation with no LMS-owned markers behaves exactly as
before. There is one upstream plugin and release stream; the companion gateway
is an extension boundary, not a fork or lockstep deployment requirement.

## Consequences

- A partial or migrating LMS may temporarily hide externally owned content
  rather than disclose it through broader Library rules.
- Operators receive an explicit readiness/reconciliation diagnosis instead of a
  misleading local fallback.
- Free Library no longer needs to know the translator, enrollment, publication,
  or archived-snapshot schema.
- Linked-resource semantics become explicit and testable rather than depending
  on which helper happens to inspect the row.
- The adapter is the LMS-policy input to the eventual canonical policy service;
  it is not a second general policy engine.

## Rejected alternatives

- **Add another `class_exists()` branch:** this cannot prove method, schema,
  migration, or semantic readiness and preserves the ownership split.
- **Treat every `lms_mode` row as LMS-owned:** current linked resources are
  explicitly Library-owned.
- **Fall back for availability:** local membership, grants, and share tokens do
  not have authority over an LMS-owned projection.
- **Return public `503` everywhere:** administrative diagnostics benefit from
  it, but public delivery and discovery should not enumerate protected items.
- **Require synchronized plugin releases:** an additive gateway plus a bounded
  legacy adapter provides independent update order without maintaining forks.
