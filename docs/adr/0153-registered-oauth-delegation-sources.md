# ADR-0153: Registered OAuth delegation sources for composed services

- Status: Accepted for bounded implementation; qualification and deployment remain separate.
- Date: 2026-10-21
- Extends: ADR-0150 and ADR-0152; media formats 2, 3 and 4 remain unchanged.

## Context

A composed application can dispatch to a Library service inside MCP Connect's
verified identity bridge. Library's adapter-local context alone cannot identify
this request. Treating it as native can issue a protected URL without the
originating OAuth credential binding, or a browser nonce unusable by its client.
Token audience still belongs to the original resource; forwarding that token to
another MCP endpoint or pretending it is a Library grant is not permitted.

## Decision

Connect exposes an inert `Plugin::currentContext()` inspection method. It returns
the already-open bridge's current context and never opens a provider, reads keys,
connects to the database, authenticates a request or changes the principal.
Library's `Free_Library_OAuth_Context::current()` recognizes a verified shared
context as well as its own wrapper. Two different simultaneous local/shared
contexts fail closed. Native Basic/cookie requests have no OAuth context.

Library owns a bounded registry of delegation sources through the server-side
`free_library_oauth_delegation_sources` filter. The filter starts with an empty
array of optional sources; Library's built-in `free-library` source and its exact
scope meanings cannot be overridden. An optional source maps its registered
Connect resource ID to a nonempty map of Library logical scope to source scope.
Only the five existing Library scopes are valid keys. Values must be nonempty
strings present in that source's registered scope vocabulary. The source IDs
follow Connect's resource-ID grammar. At most seven optional sources are accepted;
malformed configuration fails closed. This is trusted installation code, never
an HTTP parameter or a caller-selected resource/scope alias.

Capture requires the exact current context resource URI to match a registered
source, maps every required Library scope, and rechecks the original credential
with `Registry::verifyDelegation(source_id, reference)`. The returned actor and
resource must match and contain every mapped scope. Unknown, unregistered,
unsupported or unavailable OAuth sources never mint a native credential.

The app-signed reference remains exactly `id`, `exp`, `binding`. Its cryptographic
binding already includes the credential's complete original resource identity.
Delivery tries only the bounded registered sources and accepts only a matching
current credential/actor/resource/scope proof. A failed candidate cannot authorize
anything; an unavailable provider or missing original source cannot fall back to
native authority. No positive authorization cache or new persistent grant exists.
This preserves existing signed-reference/media formats and permits existing
Library credentials to use their original source without migration.

Library independently rechecks current object/group/course/version/readiness
authority before bytes or upload effects. Native identity, format-2 capabilities,
nonce compatibility and standalone operation remain unchanged. OAuth requests do
not acquire additional native permissions from a scope alias. The source owns
the native operation map and must admit its exact operation before dispatch.

The host owns its optional source registration: `library.read -> network.read`,
`library.content.write -> network.write`, `library.import -> network.write`.
The latter two support only native course-owned upload services reached through
the host's bounded LMS map, with their existing course/actor/revision checks.
They do not make a host token valid at the Library MCP endpoint. No Library
sharing or personal-write alias is registered. All host operations retain
their basic `network.read` ceiling; extra write/publication/sharing/administration
ceilings are still required. New source integrations must require the companion's
shared-context inspection API before enabling their OAuth resource.

## Acceptance

Source tests distinguish native, local Library and shared foreign context;
exercise known/unknown source, scope/actor/resource/reference drift, expiry,
revocation, missing source/provider and nested context restoration. Existing
Library read/upload/media checks retain their assertions. Installed HTTPS must
prove host-derived working and published/group media remain bound to the
host credential, cookieless byte delivery retains ambient actor zero, and
grant or native authority loss denies the old URL. Standalone Library without
optional sources must retain existing behavior. Real providers, actual clients
and production promotion remain later release gates.
