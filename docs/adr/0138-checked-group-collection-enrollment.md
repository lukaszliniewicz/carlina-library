# ADR-0138: Checked group collection enrollment

- Status: Accepted for this bounded implementation; verification and deployment are recorded separately.
- Date: 2026-10-16

## Context

BuddyPress deletes group metadata and members before deleting the group row. Its
`groups_delete_group` action follows that physical deletion. Checked Library
cohort cleanup runs on the action, but a new root collection has no existing
collection row to coordinate with cleanup. A stale positive group ID could
therefore enroll another root after cleanup selected its cohort. The host also
treated a failed collection lookup as absence and attempted creation.

## Decision

The canonical collection-record owner fences every positive group ID on creation
and every explicitly supplied positive group assignment on update, including an
unchanged assignment. Existing target, parent and ancestor locks come first.
The passive group adapter resolves only the active BuddyPress provider's canonical
groups table. The owner proves transactional storage and its exact primary key,
then locks the exact group row through owned completion. Group existence is
necessary and grants no new authority: existing principal, collection, group,
publication and parent policy still apply. Group and parent identity remain
independent. Final policy, provider identity and group-row proof precede commit.

A healthy missing group retains the existing `forbidden`/403 response. Absent or
unready provider/storage returns the existing unavailable result; failed or
malformed proofs return the existing server failure. Owned rollback and uncertain
session rules are unchanged. Zero or omitted group assignments do not resolve the
provider or inspect group storage. No schema, read repair, fallback grant, retry,
job or new host dependency is introduced.

The host enrollment caller captures its explicit principal before settings
callbacks. It accepts only a successful, bounded, fully validated collection list
for that group. Lookup failure cannot become creation. Proven empty results may
submit one create request after checking the actual group identity and name.
Fabricated group-name fallback is retired. Exact creation acknowledgements and
finite Library committed-follow-up failures retain their known identity;
unverified completion grants no identity or automatic retry. Earlier group
settings writes may already have happened and are reported honestly as such.

## Limits

This coordinates first-party collection enrollment with the actual group-row
deletion order. It does not make BuddyPress membership/metadata deletion atomic,
serialize arbitrary SQL writers or establish cross-client creation idempotency.
Existing cohort bounds and outside-child retention remain. Native component,
source aggregate, packaged/browser and deployment evidence stay separate.

This supersedes only the group-root enrollment deferrals in ADR-0136 and
ADR-0137, extending the first-party writer coordination in ADR-0134. Their other
contracts and limits remain in force.
