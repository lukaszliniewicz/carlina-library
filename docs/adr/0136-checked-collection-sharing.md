# ADR-0136: Checked collection sharing

- Status: Accepted for this bounded implementation; verification and deployment are recorded separately.
- Date: 2026-10-16

## Context

Collection invitations and secret-link changes used inline transactions that
accepted unchecked completion and zero-row writes. Failed response reads could
look like failed persistence. Recipient and boolean coercion also silently
changed submitted intent. ADR-0135 repaired implicit bulk unsharing; its remaining
transaction and completion work belongs to this decision.

## Decision

One finite sharing owner handles named grants, named/all-user removal and private
secret-link rotation/revocation. It preserves existing collection-management
policy, including the WordPress-user owner and optional group manager. It does
not add a recipient-existence requirement or change existing grant authority.

Sharing accepts a list of at most 200 supplied positive native integer user IDs
before deduplication, sorts the unique IDs, and accepts native boolean link flags.
Revoke still wins when both link flags are true. Empty sharing is an authorized,
checked no-op. Legacy scalar/string recipient coercion and boolean aliases return
400. Unsharing retains ADR-0135's explicit named or boolean all-user intent.
All-user removal observes at most 201 rows and refuses more than 200 invitations;
named removal remains available above that total.

Collection creation and metadata updates reject every present raw `sharing_token`
input with 410, including null. Existing clients already omit it; callers use the
dedicated rotation/revocation operation instead. Stored tokens and authorized
response projections are preserved. Private creation retains its generated
default link; an ordinary private metadata edit never recreates a revoked link.

The owner admits idle, autocommit InnoDB storage with exact primary and unique
entity/user keys. It captures the database object, connection ID and a fresh
private session marker, then locks the exact collection before selected grants.
Each write carries connection and session predicates inside prepared SQL. Only
missing invitations are inserted; existing grant IDs, timestamps and unknown raw
fields are preserved. Grant-only changes never rewrite collection metadata.
Private link actions change only the token and modification date. Removing
invitations never revokes the link or removes collection members.

Exact scoped grant and full collection postimages, current principal/policy and
owned completion are required. Borrowed, unknown or replaced sessions retain
foreign work. A failure receives rollback evidence only after rollback is proved;
otherwise completion remains unverified and carries no identity. Ordinary paths
perform no DDL or compatibility repair.

REST identity comes from the matched URL independently of query/body intent.
Sharing details recheck current authority and required reads, order recipients by
ID, and include the native collection ID. A proved sharing commit followed by a
failed refresh returns `collection_sharing_committed_read_failed`/500 with
`sharing_committed: true` and that exact ID. It supplies no secret token. Existing
public-cache behavior is unchanged.

The shared dialog validates unknown access replies before using links or
recipient controls. Requests belong to the current entity, principal,
credentials and permission context. A local pending action is reserved before
confirmation; superseded confirmation cannot submit. Pending mutations settle
before a deferred refresh; dismissing a dialog does not establish cancellation.
Uncertain or incomplete completion hides stale access data and requires an
explicit fresh read before another action. Visibility still uses the distinct
metadata/item operation and its own acknowledgement.

## Limits

This introduces no cross-client sharing revision, token-rotation idempotency or
coordination with arbitrary SQL writers. Privacy erasure is an independent
bounded remover, not a grant creator. Item sharing retains its existing backend
contract; the shared dialog repair does not establish checked item persistence.
Individual collection deletion and group-root enrollment fencing remain
maintenance work. Native component, source aggregate, packaged/browser acceptance
and deployment remain separate evidence.
