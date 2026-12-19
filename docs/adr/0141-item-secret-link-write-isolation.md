# ADR-0141: Isolate item secret-link writes from metadata

- Status: Accepted for this bounded implementation; verification and deployment are recorded separately.
- Date: 2026-10-18

## Context

Ordinary item updates copied a previously read secret token into their metadata
write. A later save could therefore overwrite a concurrent rotation or restore a
revoked link. Raw form token inputs, server policy hardening and private PDF
import also shared that field despite having different authority and intent.

## Decision

Every supplied `sharing_token` on an active ordinary item node returns
`item_sharing_token_input_retired`/410, including null and empty values. Existing
owned-node traversal, ignored terminal references and opaque metadata boundaries
remain. The REST field is a read-only edit-context projection. User link creation,
rotation and revocation use the dedicated sharing operation.

Ordinary existing-item SQL omits the token field entirely. New private items keep
their existing generated default link. A separate optional server argument controls
whether an ordinary root save permits secret links; it is never taken from request
data. False suppresses the creation default and writes NULL for an existing ordinary
item. Existing group-member and recommendation hardening retain that explicit
no-link policy. Each REST invocation owns its local policy value, and a later
hardener cannot re-enable a decision already reduced to false. The existing
internal PDF-cover field whitelist remains independent.

Private PDF import passes the no-link argument only at creation. Its payload no
longer carries a token, and its later token-clearing method is retired. An existing
or resumed operation with a present link receives the existing verification
conflict and preserves the link. Fresh ownership, storage, version and cover checks
remain before completion. Normalized import intent, fingerprints and stored
operation markers are unchanged.

The editor omits response tokens from recursively prepared child payloads while
preserving identically named opaque provider metadata. Existing stored links are
neither converted nor rotated by this change.

## Limits

This isolates token writes; it does not supply whole-form atomicity, a new revision
protocol or checked item-sharing session/commit/rollback completion. Existing
server hardening remains an authorized token remover within its owning save.
Independent non-CAS metadata revision races remain maintenance work. Local fixture,
native, aggregate, package, installed and provider evidence retain their separate
scopes.
