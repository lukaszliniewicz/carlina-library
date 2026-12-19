# ADR-0142: One checked sharing owner for items and collections

- Status: Accepted for this bounded implementation; verification and deployment are recorded separately.
- Date: 2026-10-18
- Supersedes: ADR-0136's collection-only implementation boundary. Its collection behavior and limits remain.

## Context

Item invitations retained inline transactions and direct removal. Grant-only
sharing skipped the locked policy check, and removal could change caller-owned
transactions. Collection sharing already had a checked persistence owner. Copying
that protocol into another owner would duplicate its session and completion rules.

## Decision

One finite sharing service accepts only the explicit `item` and `collection`
kinds. It owns their existing tables and operations, with no configurable table,
policy callback, general transaction runner or new authorization path. The old
collection-only service and input parser are retired and their consumers converted.

Both kinds use the established idle/autocommit, InnoDB and exact-key admission;
captured database object, connection ID and fresh private session marker;
in-statement write fences; locked existing policy reproof; complete scoped
postimages; and checked commit/rollback. Replaced or uncertain sessions cannot
authorize foreign completion. A rollback is reported only after proof. An
unverified result contains neither identity nor secret.

The shared input parser retains collection behavior and admits item creation,
rotation and revocation as native boolean actions. Item precedence remains
revoke, rotate, create. Both accept at most 200 supplied positive native integer
recipients before deduplication. Coercing recipient and boolean aliases is retired.
Explicit invitation removal keeps ADR-0140's input rules; bulk removal observes
at most 201 rows and refuses more than 200 invitations, leaving named removal
available. Recipient existence is not a new grant prerequisite.

Item policy remains the existing item helper, including LMS and group boundaries.
Every mutation locks and reproves the item, including grant-only and removal.
Only actual link changes update the token, date and one item revision, with the
old revision included in the fenced statement. Create on an existing token and
revoke on an absent token preserve the complete item row. A requested link action
still requires private visibility before no-op planning. Missing invitations may
need a timestamp even when the link action is a no-op. Item token writes precede
grant writes; collection ordering and token/date behavior remain unchanged.

REST takes sharing identity from the matched URL independently of body/query
intent. The item reader reproves the same principal and current policy around
provider projection. Item cache and read failures preserve earlier commits and
their existing finite errors. Collection acknowledgement contracts remain.
ADR-0141's full-form token omission, explicit server hardening and private-import
no-link creation remain independent constraints.

## Limits

This supplies no cross-client sharing revision, rotation idempotency, whole-form
atomicity or coordination with arbitrary SQL/provider writers. The private
session marker is an execution fence, not an authorization grant. One shared
fault matrix owns the common protocol; controller fixtures own dispatch and
follow-up effects. Focused, native, aggregate, packaged, installed and deployment
evidence retain separate scopes.
