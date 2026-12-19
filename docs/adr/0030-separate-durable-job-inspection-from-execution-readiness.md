# ADR-0030: Separate durable-job inspection from execution readiness

**Status:** Accepted\
**Date:** 2026-08-25\
**Target:** Phase 3 P3-01d\
**Builds on:** ADR-0025 through ADR-0029\
**Supersedes:** Only ADR-0028's ambiguous changed-generation inspection posture
and ADR-0029's incomplete store-mutation reason ownership

## Context

ADR-0028 requires inspect and claim envelopes to reproject a source's stable
UUID while a missing source or changed generation fails closed. ADR-0029 later
requires a leased worker whose revision was staled by cooperative cancellation
to inspect the latest redacted envelope before acknowledging cancellation.

A literal rule that rejects every generation-drifted row during normalization
would make that cancellation path impossible. It would also confuse two
different questions: whether a durable command remains structurally
inspectable for audit and coordination, and whether it is authorized to begin
or continue external work against the source's current configuration.

The direct mutation envelopes also carry finite `reason_code` fields, but the
accepted contract previously fixed reason ownership only for future handler
outcomes. A store must not accept arbitrary finite-looking reasons for terminal
or retry transitions.

## Decision

### Structural inspection is not execution authority

A source-bound job stores the exact source configuration generation from its
canonical command. If the referenced source row still exists, inspect may
reproject its stable UUID and return the verified stored command even when the
source's current configuration generation has advanced. The returned command
continues to expose the stored generation; it does not rewrite history to the
current generation or imply readiness to execute.

Claim remains the execution boundary. Its atomic compare-and-swap must prove
the source UUID relation and current generation match the stored command before
granting a lease. A queued or retry-wait job whose present source generation has
drifted becomes quarantined with `stale_generation` and is never returned as
claimed work. An absent required source still fails closed. Claim may record
that row as quarantined, but no public envelope may fabricate a source UUID
after the relation is absent.

Generation drift does not add a new expired-lease recovery outcome. Recovery
does not execute a handler: it follows ADR-0029's closed state machine and moves
an expired lease only to retry-wait, cancelled, or failed. A recovered retry is
subject to the atomic generation guard on its next claim. This preserves
cooperative cancellation and bounded recovery without silently adding a fourth
recovery result class.

### Direct mutation reasons are exact per operation

Store inputs accept only these reason values:

| Operation                           | Required input reason |
| ----------------------------------- | --------------------- |
| complete                            | `accepted`            |
| retry                               | `transient_failure`   |
| fail                                | `permanent_failure`   |
| quarantine / quarantine_leased      | `quarantined`         |
| request_cancel / acknowledge_cancel | `cancelled`           |

Checkpoint has no input reason. Retry, failure, and explicit quarantine retain
their contract-required error fingerprint; completion and cancellation do not
accept one.

Store-owned transitions use exact finite reasons without inventing caller
facts: stale-generation claim quarantine uses `stale_generation`; exhausted
claim or recovery uses `permanent_failure`; expired-lease retry uses
`transient_failure`; and expired cancellation uses `cancelled`. Because these
transitions have no caller error fact, they persist a null error fingerprint.

## Consequences

- Inspection can support audit and cooperative cancellation without granting
  stale source work execution authority.
- The stored command generation remains immutable historical intent.
- Claim is the single lease-granting generation gate; stale work cannot reach a
  handler.
- Recovery retains ADR-0029's exact three-result contract.
- Direct transition callers cannot smuggle arbitrary reason semantics into the
  durable record.
- No table, option, schema version, route, hook, worker, connector, or existing
  purpose-built queue changes.

## Rejected alternatives

- **Reject drifted jobs from inspect:** this breaks ADR-0029's latest-revision
  cancellation acknowledgement and makes audit state unnecessarily opaque.
- **Rewrite the command to the current source generation:** durable command
  identity and idempotency are immutable; a reconfigured source needs new work.
- **Quarantine generation drift during expired-lease recovery:** recovery does
  not execute work and its accepted result envelope has no quarantine count.
- **Accept any globally finite reason code:** global vocabulary does not grant
  each mutation authority to choose among unrelated meanings.
