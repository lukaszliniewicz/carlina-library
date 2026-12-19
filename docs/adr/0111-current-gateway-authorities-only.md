# ADR-0111: Current gateway authorities only

**Status:** Accepted\
**Date:** 2026-10-08\
**Supersedes:** The gateway-absent legacy authority allowances in ADR-0006 and
ADR-0009; their other boundaries remain in force.

## Context

Both current contract-v1 gateways have completed the compatibility cycle and
are ready on the coordinated development installation. Library callers now use
the adapters for projection, upload, working delivery, references, recovery and
the four finite global authoring decisions. Reconstructing those decisions from
old host services and tables is redundant and preserves two authorities.

## Decision

An externally owned projection requires the current immutable projection
gateway. Its absence produces `unavailable/gateway_absent`, with source `none`;
the cache signature also records unavailable authority. A present incompatible,
unready, malformed or throwing gateway continues to fail closed.

Mutable authoring requires the separate current authoring gateway. Absence
produces the existing operation-specific unavailable result: authorization
failure for upload, working delivery and global operations; `claim_lookup_failed`
for recoverable claims; and `reference_lookup_failed` for reference inspection.
Callers grant a global override only for an exact current gateway allow. They
cannot use old classes, helpers or tables to reconstruct an allow.

Standalone deletion retains its passive absence proof. With no gateway, all
The host class/function markers, integration options and seven authoring tables
must be absent before nonempty reference inspection may return
`allow/no_references/none`. Any marker or uncertain probe remains unavailable.
An empty reference request remains an independent no-op. Detecting a disabled
The host installation is not an authorization fallback.

The retained immutable published-snapshot membership path for working-media
delivery is a separate authority and is unchanged. Current gateway reason codes
that describe retained global LMS rules are protocol values, not retired local
implementations. Neutral Library policy remains independent of the host.

## Completion evidence

Focused fixtures must prove zero old-contract calls when a gateway is absent,
healthy current grants, unhealthy current denial, and genuine standalone versus
disabled or incomplete host reference inspection. Source acceptance and
installed artifact acceptance remain separate ledger entries. Older host
versions without the gateways must be upgraded before installing this Library
release; an externally owned resource cannot fall back during that interval.

Asset conversion, shared-root splitting, compatibility transport/columns and
physical cleanup retain their own gates. Gateway retirement does not close them.
