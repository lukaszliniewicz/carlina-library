# ADR-0152: OAuth delivery for exact working course versions

- Status: Accepted for this bounded implementation; installed qualification is separate.
- Date: 2026-10-21
- Extends: ADR-0150; item-bound formats 2 and 3 retain their existing contract.

## Context

An actual composed OAuth request can authorize a course manager's working reader
descriptor, but that descriptor still returns a cookie/REST-nonce download URL.
An OAuth client cannot use it without a browser session. A valid working upload
or private course copy may have `item_id=0`; inventing an item or weakening the
ordinary item capability would replace the native ownership boundary.

## Decision

Library owns a distinct format-4 capability for an exact working course/version
download. The existing media capability service owns its signing, bounded wire
format and verification. The payload binds its fixed purpose, course, version,
working-versus-named-preview authority, issuing actor, current version identity
and the same compact OAuth credential reference. Version identity is an opaque
keyed binding of the native source fingerprint and current ownership, lineage,
claim metadata, author, role and readiness fields. It discloses no provider
locator, raw claim or source fingerprint.

Issuance requires the current verified Library OAuth actor and `library.read`,
and reuses `authorize_working_version` with that explicit actor. The current
authority kind must match the descriptor's already-authorized kind. Delivery
authenticates the local signature, exact request course/version/view, bounded
times and current version binding; it repeats native working authorization and
the companion's current credential/grant/account checks. Ambient WordPress
identity must be anonymous or the same actor and must not drift during reproof.
Neither operation rebinds the global user, creates an item, writes authority,
repairs schema or performs provider operations. Expiry cannot exceed the original
access credential; the default/max local lifetimes remain 300/900 seconds.

The OAuth descriptor uses the existing version-download route with this
capability and exact course/view context. It emits no browser nonce and fails
closed when issuance is unavailable. Native cookie/Application Password reader
descriptors retain their current nonce route. The download permission callback
uses the verified explicit actor and still applies its existing LMS authority
and exact Library readiness checks. Invalid delegated credentials do not fall
back to native identity; format 4 cannot authorize item, cover, published-reader
or foreign-course delivery.

## Acceptance

Focused checks distinguish native and OAuth descriptors, reject capability
tampering, scope/actor/course/version/view drift, expiry equality, changed source
or ownership/claim state, native authority loss, unavailable gateways and
credential/grant loss. Existing item media and native preview cases must pass.
Installed HTTPS composition must prove manager and translator cookieless bytes
with the ambient actor remaining zero, followed by old-URL denial after native
permission or OAuth revocation. Group and published learner delivery keep their
separate item-bound contract. Local success does not establish a production or
public release.
