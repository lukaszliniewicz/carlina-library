# ADR-0135: Explicit collection unsharing

- Status: Accepted
- Date: 2026-10-16

## Context

Collection unsharing converted `user_id` with `intval()`. Missing, zero, negative
or malformed values selected removal of every named invitation. A failed recipient
selection could therefore become a broader destructive request. The existing
interface submits named recipients through a numeric query parameter.

## Decision

`DELETE /collections/{id}/share` requires exactly one explicit intent:

- `user_id`: a positive native integer or canonical decimal query string that
  fits the native integer range; remove only that named invitation.
- `all_users: true`: a JSON boolean; remove this collection's named invitations.

Supplying both fields, an invalid recipient or a non-boolean all-users value
returns 400. Omission of both fields retires the implicit bulk workflow with
`collection_unshare_intent_required`/410. Invalid intent stops before persistence.
Route identity and unrelated transport parameters are not mutation intent.

The pure input boundary supplies an explicit `user` or `all` scope. Persistence
never derives bulk scope from a failed integer conversion. Existing route and
locked collection-management authority remain required. Removing invitations
does not revoke the collection's secret link, change its metadata or remove its
members. Link revocation remains a separate operation.

The current interface keeps its named-recipient query requests. First-party
fixture requests that intentionally remove all invitations use the explicit
boolean. This decision adds no bulk interface or new grant authority.

## Limits

This decision repairs admission only. The legacy sharing/unsharing transaction,
reference coordination and completion owner still require repair; it does not
establish safe borrowed-session handling or postcommit acknowledgement. Component
and packaged acceptance remain separate from deployment. ADR-0134 continues to
own direct collection membership and its distinct operation boundary.
