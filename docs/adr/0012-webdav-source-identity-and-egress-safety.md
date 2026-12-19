# ADR-0012: Bound WebDAV source identity, scope, and network access

**Status:** Accepted\
**Date:** 2026-08-22\
**Target:** Phase 3 source contracts and Phase 6 writable WebDAV

## Context

ADR-0007 separates externally owned catalogue sources from managed blobs and
delivery. The product direction also permits multiple administrator-selected
Nextcloud folders and, later, one explicit upload destination. That boundary
still needs exact rules for source scope, remote identity, moves, connector
capabilities, and outbound HTTP safety. Without them, a folder name can become
an accidental mode, a move can duplicate a book, or an administrator-supplied
endpoint can become an unrestricted server-side request primitive.

## Decision

Phase 3 WebDAV roots are installation-scoped source registrations. Each root
has a stable local source ID, label, canonical DAV root `href`, server-side
credential reference, enabled state, capability/readiness result, cursor, and
reconciliation policy. Folder names and paths are selected explicitly; no
`Library/` name is special. Phase 5 may bind imported resources or sources to
workspaces, but it does not silently reinterpret an installation root.

A remote object is identified primarily by a stable provider file ID when the
server supplies one and the deployment probe proves its continuity. The
deterministic fallback is the tuple of source ID plus canonical encoded DAV
`href`/normalized root-relative path. ETag, modified time, length, and optional
checksum are change evidence, not identity by themselves. Moves update the
known path while preserving identity when the stable remote ID is continuous.
Ambiguous reuse, collision, or identity loss is quarantined for review; it does
not create, replace, or delete catalogue state automatically.

Scans and imports use deterministic idempotency keys derived from the source
registration and remote identity. Overlapping roots must be rejected or follow
one explicit deterministic owner rule. Conflicting concurrent observations are
resolved through recorded version/ETag evidence and bounded retry; uncertainty
is visible and fail-closed.

Connector readiness records a finite capability result, including DAV methods,
conditional and range reads, usable identity properties, and whether the source
is read-only, writable, unavailable, or incompatible. A readable source is not
a writable destination. Before native workspaces exist, at most one registered
root may be explicitly selected as the installation upload default; Phase 5 may
add per-workspace defaults. Changing a default affects future uploads only.

Outbound requests may target only a capability-protected, administrator-saved
connector endpoint. Resource requests are built from the saved origin and
canonical root, never from a browser-supplied absolute URL. TLS verification is
mandatory. Redirects are bounded and must remain within an explicit origin
allowlist. Address resolution and redirect targets are checked against the
deployment's egress policy, including DNS-rebinding protection. Private-network
Nextcloud is permitted only when that origin/network is explicitly configured;
the connector is not a general proxy to arbitrary local services.

Nextcloud Login Flow v2 or an app password authorizes the server-side connector
to access files. It does not authenticate Free Library users and does not imply
Nextcloud SSO. WordPress remains the human principal. Any later OIDC/SSO work is
a separate authentication project.

Catalogue removal never deletes or trashes a remote object. Writable WebDAV and
remote trash remain later, separate capabilities. A remote-trash command needs
distinct authorization, explicit confirmation, reference audit, durable retry
and audit state, and a verified Nextcloud trash-bin postcondition.

## Compatibility invariants

- This ADR adds no connector, route, option, table, credential, request, scan,
  upload, move, trash action, or filesystem access.
- Existing local, Drive, attachment, YouTube, LMS, Reader, and delivery behavior
  remains unchanged until migrated behind explicit contracts.
- Neutral and organisational installations use the same future source identity and egress
  rules.
- Nextcloud's raw data directory and the ZFS/9p backing mount remain outside the
  Library source boundary.

## Consequences

Phase 3 must test selectable multi-root registration, capability discovery,
canonical identity, moves, overlap, retries, conflicts, redirects, TLS, DNS
rebinding, and configured private-network access before claiming connector
support. Phase 6 must not reuse read capability as write or trash authority.

The illustrative `Library/` path may remain in historical evidence or examples
only when it is clearly labelled as a placeholder, never as a required folder.

## Rejected alternatives

- **Use the WebDAV path as the only permanent identity:** moves would look like
  deletion plus creation even when the server retains a stable file ID.
- **Trust any URL returned or submitted by a client:** that creates an SSRF and
  network-egress boundary breach.
- **Make roots workspace-scoped immediately:** native workspaces do not yet
  exist; Phase 3 uses one installation registry and defers resource binding.
- **Treat connector credentials as user SSO:** file-source authorization and
  WordPress principals are separate concerns.
