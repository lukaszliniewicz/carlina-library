# ADR-0147: Current-authority media credentials

- Status: Accepted for this bounded implementation; verification and deployment are recorded separately.
- Date: 2026-10-19
- Extends: The existing canonical item policy and protected media delivery. LMS projection, working-media and exact-version authority remain independent.

## Context

Removing a named item invitation preserves the item row and its content revision.
Earlier reader, download and cover credentials consequently remained valid for
their remaining lifetime even though fresh canonical policy denied the recipient.
An item revision alone cannot represent current named grants, account approval,
roles, group membership or collection access.

Asset requests may lack a REST nonce and therefore arrive as user zero. Requiring
the ambient account would break legitimate cookieless delivery. Passing reusable
item or collection secrets in media URLs would expose broader authority than the
exact resource being requested.

## Decision

Format 2 keeps the existing signed item, action, resource, issuing-account,
revision and bounded time claims. It additionally records exactly one authority
context: principal, item link or collection link. It never records a policy allow
or a reusable secret. Link contexts contain a separate domain-keyed HMAC of the
exact current stored token and its entity identity; collection contexts also
identify their collection.

Verification authenticates the complete typed credential and exact scope, then
repeats canonical policy. Cover uses metadata view, reader uses content read and
download uses content download. Principal context supplies the signed explicit
WordPress principal without changing the global user. Ordinary Library account privileges
require the matching existing account, current membership approval and current
capabilities or grants. Explicit zero is anonymous even when the ambient user is
an administrator. A different authenticated account retains the existing refusal
to replay a named account's credential.

An unpublished reader additionally repeats the existing item-edit admission for
the signed issuing account, including account existence and membership approval.
It invokes the editing helper only with a positive explicit principal. Link
provenance still proves anonymous content access separately; it cannot replace
the signed issuer's current draft-edit permission. Cover, download and published
reader behavior retain their existing operation-specific checks.

Link contexts reprove their keyed revision and evaluate the current canonical
operation as anonymous. Collection inheritance retains its existing narrow
published, top-level, private item, same-owner, direct membership, private and
non-group collection rules. Token equality is byte-exact in PHP regardless of
database collation. The inherited string-zero token distinction is preserved;
this repair does not normalize stored secrets or change collection metadata policy.
An unavailable required provenance read cannot mint a credential.

All four existing item-access database read families use one finite reader for
named item grants, group IDs, collection tokens and collection named grants. The
exact collection identity lookup uses that same protocol. Prepared identifiers
and values, native nonnegative SELECT acknowledgments, dense current result rows,
consumed field shapes, fresh diagnostics, captured driver identity and boolean
diagnostic suppression/restoration are required. A failed query cannot reuse a
previous successful result. Other independently verified current authority may
still allow access. No read-time repair, persistent grant cache, schema or new
transaction is introduced.

Owned and ambiguous LMS records retain their existing gateway-first behavior;
link provenance cannot bypass it. Existing delivery checks must still prove the
requested version or resource independently of the item credential.

## Compatibility and limits

Format 1 credentials are refused immediately, and a
fresh authorized metadata request obtains format 2. Their existing maximum
900-second lifetime means no persistent asset conversion is required. Account
and link changes are observed through existing current item lookup and fresh
policy reads; this does not promise a linearizable revocation boundary against
arbitrary concurrent or third-party writers.

Source fixtures, native database checks, byte-delivery checks, packaged/browser
acceptance and installed deployment are separate evidence. A synthetic version
scope in the native policy fixture is not proof of a stored media version or
successful provider delivery.
