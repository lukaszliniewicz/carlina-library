# ADR-0150: Optional OAuth MCP delegation

- Status: Accepted for this bounded implementation; qualification and deployment are recorded separately.
- Date: 2026-10-21
- Extends: ADR-0147 without changing native format-2 credentials or Application Password admission.

## Context

Standalone installations and the organisational installation need the same Library
authorization rules. An OAuth consent scope cannot replace current item,
collection, group, account, course or provider workflow authority. File URLs and
resumable sessions can outlive the MCP request that created them, and ordinary
read responses must not disclose persistent sharing credentials.

## Decision

Library optionally registers its exact MCP resource and a finite operation
manifest with the separate MCP Connect companion. Connect owns authorization,
clients, credentials, grants, scope admission and the WordPress identity bridge.
Library owns operation normalization, current native policy, response projection
and derived file/upload capabilities. An approved existing WordPress principal
may use OAuth without a global editorial role; every operation still proves its
own native authority. Installation administration retains its existing rules.

Normalize selectors and preview targets once, before admission, and execute those
same normalized values. Require `library.read` throughout, with additional
`library.personal.write`, `library.content.write`, `library.sharing` and
`library.import` scopes for the corresponding operations. Audience-changing
fields require sharing scope even when nested in a general content update.
Resources, prompts, discovery and inert legacy notification acknowledgements
have explicit admission. Modern protocol validation remains independent.

OAuth previews run native schema and permission callbacks while intercepting the
handler. Operations whose target authorization remains inside a mutating handler
cannot use that callback as a substitute: their OAuth previews fail closed until
a shared read-only domain preflight exists. This includes annotation, progress,
bookmark, collection-membership and selected staged-upload commands. Provider
initiation uses the existing explicit-actor editor/course preflight; shared item
and file commands retain their read-only domain previews. Native MCP previews
keep their existing behavior.

Native Application Password access keeps the approved editor/admin boundary.
A malformed or refused Bearer header never falls back to native access. A
missing or unhealthy companion denies delegated requests and credentials. The
optional adapter adds no WordPress role, alternate policy engine, public token
introspection endpoint or installation-specific fork.

OAuth response projection runs before both text and structured serialization.
It removes incidental item/collection share tokens, profile sharing tokens and
provider credentials, including nested mutation readback. Explicit separately
scoped sharing operations may return their documented durable item/collection
credentials. Such deliberate sharing survives OAuth revocation until its native
sharing lifecycle changes it; the profile sharing credential remains excluded.

OAuth media format 3 extends the signed exact item/action/resource/revision/time
claims with a compact credential reference. Expiry cannot exceed the original
access credential, including its final seconds. Delivery authenticates the
Library signature before checking the current companion credential/grant and
native policy with the signed explicit actor. Exact version and LMS membership
checks remain necessary. Verification never changes the global WordPress user.
Native format 2 keeps its existing independent contract.

OAuth Drive/YouTube initiation reserves encrypted app state before opening a
provider session and returns only a signed local `PUT` URL. The encrypted state
binds actor, credential, provider, size/type, native staged identity and optional
course claim. Each bounded chunk or status request repeats current delegation
and native workflow authority. Provider destinations are fixed and allowlisted;
headers are constructed by the server, redirects are refused and upstream bodies,
session URLs and credentials are not projected. YouTube authorization remains
server-side. No forwarding request marks a Library version ready; native
processing and completion remain separate operations.

Transfers allow at most 4 MiB per chunk with the provider's 256 KiB alignment
except the final chunk. Local capability/state lifetime is at most 900 seconds
and never exceeds the original credential (currently normally 600 seconds).
This packet does not renew generic uploads across access-token expiry. A later
renewal operation must require fresh OAuth and current exact staged authority;
it must not extend an expired credential or silently reuse its authority.
Private-PDF staging also uses the actual configured processing size ceiling.

## Consequences and qualification limits

The capability is a narrow credential in its own right. A new incoming Bearer
token does not replace the actor or reference authenticated by its signature.
Grant revocation, account disablement, permission loss, staged-row changes and
required authority unavailability deny subsequent requests. Already delivered
bytes and a provider request already in flight cannot be recalled.

Provider allocation, encrypted transient publication and Library staging are not
one transaction. Failure after allocation can leave a pending row or provider
session under the existing cleanup posture; it does not justify unproven remote
deletion. Transients are bounded expiring private transfer state, not a durable
upload recovery journal.

Qualification uses the actual installable companion and exact Library archive
over disposable HTTPS WordPress/MySQL, after the companion-absent native lane.
Controlled provider transport proves the app boundary without contacting Google.
Actual provider acceptance, real client consent, optional host/BuddyPress/LMS
roles and deployment remain separate gates. Source and local fixture success
alone do not declare ecosystem adoption or public release complete.

## References

- [OAuth 2.0 Security Best Current Practice](https://www.rfc-editor.org/rfc/rfc9700.html).
- [Drive resumable uploads](https://developers.google.com/workspace/drive/api/guides/manage-uploads).
- [YouTube resumable uploads](https://developers.google.com/youtube/data/guides/using_resumable_upload_protocol).
- [WordPress native dispatch interception](https://developer.wordpress.org/reference/hooks/rest_dispatch_request/).
