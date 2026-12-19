# ADR-0099: Atomic selected YouTube conversion receipts

**Status:** Accepted (focused local database-core acceptance)

**Date:** 2026-10-06

**Decision scope:** the unregistered database apply/replay core following
ADR-0078. Restoration and installation cutover are separate remaining gates.

## Decision

Keep one YouTube-specific core for a complete reviewed batch of 1–25 items.
Reprove the explicit administrator, current per-item authority, installation
binding and signed source/version facts. Acquire existing item storage locks in
ascending order, then own a checked transaction on InnoDB tables. Lock every item
before its bounded version set. Refuse borrowed or unprovable SQL state.

Apply only the exact retain, project or missing-identity backfill proposals.
Preserve opaque source identities, existing version rows and ownership, unrelated
item facts and `extra_data`. Read back the narrow intended writes and original
version proofs before committing the whole batch.

Store one insert-only, `autoload=no` WordPress options receipt keyed by the
canonical request digest, in the same transaction as catalogue changes. Direct
bounded native reads verify its identity, complete bytes and autoload value.
The private receipt holds the reviewed preimage, verified postimage and finite
result. Keeping it outside `extra_data` preserves the signed item and excludes
recovery material from catalogue responses. No schema or general migration/job
framework is added; receipts are never overwritten or automatically evicted.

An identical retry must reprove current authority and match the recorded
postimage before returning the original result. It must not repeat writes.
Later-writer drift refuses replay. Failed or unprovable transaction completion
returns finite `not_committed`, `unknown` or `committed_drift` outcomes; a lost
commit response cannot be described as a rollback. Compensate only owned,
confirmed-active SQL and prove the end state.

## Remaining gate

The core has no bootstrap, CLI, REST, MCP or scheduled registration and no
provider, filesystem, readiness, activity or cache effects. Its success envelope
explicitly carries `followup_required=true`; database completion alone is not
ordinary operational completion.

Before registration and installed asset conversion, prove inverse restoration,
interruption recovery, cache completion, supported-writer races in both orders,
and exact reference/delivery continuity. Shared advisory-lock protocol checks
alone do not establish supported-writer race acceptance. Actual conversion and
consumer migration must precede compatibility-field or input retirement. Local
acceptance grants no deployment, provider mutation or live conversion authority.
