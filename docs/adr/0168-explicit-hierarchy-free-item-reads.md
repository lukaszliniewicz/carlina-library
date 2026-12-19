# ADR-0168: Explicit hierarchy-free item reads

**Status:** Accepted; implementation and qualification are recorded separately.\
**Date:** 2026-11-01\
**Depends on:** ADR-0166, ADR-0167

## Decision

Catalogue/card consumers may explicitly request `hierarchy=omit`. Item-ID and
slug reads offer the same selector. The only admitted values are `include` and
`omit`; omission retains the existing full/list behavior. Invalid values are a
400 refusal. An edit request with `omit` is refused rather than supplying a
partial full-form draft.

The omitted representation skips direct and recursive child-hierarchy reads,
removes `structure` and `auxiliary`, and declares `hierarchy_included: false` on
each projected item. An absent hierarchy is not an assertion that it is empty or
complete. Existing root fields, content redaction, metadata/status admission,
references, siblings, parent context and visible collections retain their owners.
The existing internal media mask remains separate. Full/edit service signatures
and default responses are unchanged.

The final omitted projection, including its marker, retains ADR-0166's output
budget and whole-response refusals. An unused large or unavailable child outline
must not prevent this projection; a required root/reference/policy failure still
refuses it. Discovery, totals, sharing credentials and optional host authority
are unchanged. Public cache identity must distinguish the requested projection;
no permission cache or read-time repair is introduced.

## Boundary

Cards that never consume hierarchy can adopt this interface independently.
Bounded direct-child outline continuation remains a separate M-06a requirement:
its finite interface must be agreed before adapting callers that display or edit
outlines. This decision does not make a partial outline a complete save input,
change hierarchy limits, or authorize an unbounded fallback.

## Verification

Focused fixtures compare retained root fields, exercise full/list defaults and
omission under armed child faults/overflow, preserve required-read errors and
content concealment, and prove edit refusal and REST selector admission. Native
and coherent aggregate/package/browser acceptance remain separately recorded.
