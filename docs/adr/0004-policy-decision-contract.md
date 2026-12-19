# ADR-0004: Canonical policy decision contract before policy migration

**Status:** Accepted\
**Date:** 2026-08-12\
**Target:** Phase 0, P0-02

## Context

Current authorization is split across boolean helpers, REST permission
callbacks, read/write services, collection SQL, media capabilities, router/SEO
logic, BuddyPress checks, host approval, and LMS policy/publication services.
They return booleans, `WP_Error`, arrays, REST responses, or streamed responses
with different error codes and non-enumerability behavior.

Replacing those paths before characterizing them would turn architectural
cleanup into an access-control rewrite. The project nevertheless needs a stable
operation and result vocabulary so characterization cases can describe the same
thing and later adapters can converge without inventing a second policy model.

## Decision

Introduce schema version `1` of a metadata-only policy contract. It describes a
future decision record but does not evaluate, allow, deny, cache, or replace any
request in Phase 0.

### Operations

The initial operation vocabulary is:

- `discover`
- `metadata.view`
- `content.read`
- `content.download`
- `annotate`
- `edit`
- `delete`
- `audience.manage`
- `share`
- `publish`
- `index`
- `admin`

An operation is intentionally narrower than a role. `edit` does not imply
`publish`; `content.read` does not imply `content.download`; `discover` does not
imply `index`.

### Decision envelope

A future decision contains:

```text
schema_version
allowed
operation
subject { kind, id, optional revision }
principal { kind, optional id, optional approval state }
factors { redacted booleans and stable enums only }
reason { code, optional legacy code, optional HTTP status }
credential { kind, present, optional non-reversible fingerprint }
cache { scope, optional revision dependency, optional TTL }
authority
```

Subject kinds begin with installation, item, collection, creator, localization,
media, annotation, and LMS projection. Principal and credential kinds follow
ADR-0003.

The result must never contain raw share tokens, media capabilities, passwords,
OAuth material, encryption keys, installation identity names, annotation notes
or selected text, provider paths, or arbitrary legacy row payloads.

### Reasons and legacy mapping

Reason codes are stable machine identifiers, not translated messages. During
migration a decision may retain the current `WP_Error` code and HTTP status in
the optional legacy fields. The wrapper must preserve existing 404-versus-403
non-enumerability and streaming behavior until a separate reviewed change says
otherwise.

The initial authority value records which existing path made the decision—for
example a legacy helper, read service, REST callback, media-capability service,
or LMS policy. Diagnostic comparison may observe two authorities, but it may not
override either one.

### Caching

Phase 0 does not cache policy decisions. Any later cache design must bind at
least operation, subject revision, principal, credential presence or a
non-reversible fingerprint, policy/configuration revision, and external LMS or
workspace revision where applicable. Anonymous public discovery may use a
separate least-data cache. User-, token-, group-, or LMS-sensitive decisions
must never share an anonymous cache entry.

## Migration sequence

1. Publish the inert schema and vocabulary.
2. Add table-driven characterization cases for current authorities and exact
   legacy results.
3. Wrap one read-only operation without changing its caller or result.
4. Compare legacy and canonical diagnostics in tests and protected observability.
5. Move callers only when parity is demonstrated, one operation at a time.

MCP, REST, frontend, storage connectors, and assistants must consume the same
eventual policy service. None may become an independent authorization authority.

## Compatibility invariants

- Loading the contract has no runtime side effect and adds no route, option,
  table, cache, role, capability, user lookup, or host call.
- Existing helpers and LMS/BuddyPress/host services remain authoritative.
- No current error code, status, response body, token location, or cache key is
  changed by the contract slice.
- The contract is not localized publicly and cannot be invoked as an allow/deny
  engine.

## Consequences

P0-02 remains in progress until the characterization matrix covers the existing
principals, credentials, groups, LMS states, publication/indexability, and media
delivery paths. The contract gives that matrix a stable language without
pretending parity has already been proved.

## Rejected alternatives

- **Replace `free_library_can_user_access_item()` immediately:** item lists,
  downloads, reader, comments, activity, SEO, host search, and LMS paths do
  not all call it in the same way.
- **Use HTTP verbs as operations:** `GET` can mean discover, metadata, content,
  download, or administrative inspection.
- **Return only `allowed`:** it cannot support parity analysis, safe caching,
  observability, or stable client errors.
- **Log raw factors for debugging:** policy evidence contains credentials,
  ownership, group membership, personal research data, and external topology.
