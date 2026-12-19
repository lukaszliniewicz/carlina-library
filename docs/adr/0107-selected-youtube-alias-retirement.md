# ADR-0107: Selected YouTube alias retirement

**Status:** Accepted (source contract; verification belongs in the ledger)

**Date:** 2026-10-07

**Supersedes:** ADR-0078/0099's new mirror-projection proposals and fresh v1
application, plus ADR-0077's required mirror equality when the field is null.
ADR-0100's exact restoration and ADR-0106's explicit transport,
normalization and operational gates remain in force.

## Decision

New selected plans use manifest schema v2. Preserve the existing bounded native
snapshot, explicit administrator and per-item edit authority, installation-bound
proofs and exact opaque source identities. A valid legacy identity without an
existing matching version proposes one canonical version. Existing ineligible or
noncanonical identities still require review. Do not infer owner authority.

The proposed stored `youtube_id` is always null. Actions are `backfill_and_retire`
for an admitted missing identity, `retire` for another non-null legacy value, and
`retain` for an already-null field. Retirement preserves every original version;
it advances the item revision once and uses the existing modification-date rule.
The canonical winner remains explicit proposal evidence, without writing a mirror
or enforcing the obsolete mirror-column length limit on that winner.

Apply keeps the complete batch's existing locks, checked transaction, current
authority/preimage reproof and exact native readback. No new provider, filesystem,
policy, automatic trigger or reconciliation write is introduced.

The read-only readiness census accepts a null retired alias alongside a valid
canonical winner. A remaining non-null alias must still agree with that winner;
its missing/conflicting identity and the winner's exact literal flags remain
checked. SQL/schema/result uncertainty still blocks promotion. A clean readiness
result is not proof that every matching legacy field has been retired.

A v1 request without its committed apply receipt requires a fresh v2 plan. An
existing v1 receipt may still replay or restore under its original semantics and
current authority/state guards. Historical planning is retained solely for that
structural reproof; the normal planner emits v2 and exposes no legacy selector.
Never relabel or rewrite old manifests or receipt bytes.

The insert-once receipt layout and option prefixes remain v1: their complete
original manifest and digest bind the conversion's semantic version. Core result
schemas follow the manifest version, with the corresponding closed action set.
The existing apply/restore CLI summary envelope remains schema v1. Reject mixed
manifest, postimage or result versions rather than interpreting them heuristically.

Both versions restore the original literal field under ADR-0100, advancing the
revision and deleting only an exact unchanged, reference-free apply-created row.
Restoration is an explicit recovery operation; it does not prove retirement or
installed readiness. A subsequent conversion needs a fresh reviewed preimage.

## Remaining gates

This kernel precedes retirement of ordinary-save and LMS mirror writers. Until
those consumers are converted, a normal save or publication can recreate the
compatibility field. Do not deploy this
intermediate boundary as a completed cutover or drop the column.

Owned bare-only assets need supported host authority and conversion evidence.
Installed cutover, aggregate/package/release acceptance and production promotion
remain separate. This decision authorizes no live mutation or deployment.
