# ADR-0124: Canonical course dates and publishers

**Status:** Accepted

**Date:** 2026-10-12

**Supersedes:** ADR-0088's implicit legacy course-range effect only. Its container
recency sorting, checked completion and transaction ownership remain unchanged.

## Context

Historical courses put an end date in `book_publisher` and the configured generic
`publisher` field. The structure helper derives a range from legacy child dates,
even though current child saves persist `date_display`. It can therefore compute
a stale range and never updates the canonical endpoint. Ordinary date/publisher
fallbacks also revive obsolete claims when canonical metadata is deliberately
empty. Operational sorting and creation clocks are not publication facts.

## Decision

Course range metadata is explicit `date_display` and nullable `date_end`, using
ADR-0123's admission boundary. Publisher retains its bibliographic meaning. Fresh
course configuration maps End Date to `date_end`. Structure saves no longer derive
or persist a parent range. Child date edits, omission and explicit clearing affect
only their existing canonical save boundaries; they do not rewrite a parent's
date labels, endpoint, publisher or revision. Catalogue recency sorting on child
creation/reassignment remains the distinct checked effect from ADR-0088.

The host owns LMS syllabus/calendar instants and continues to supply its existing
projection and authoring decisions. Library does not infer schedule authority from
a course label or replace those gateways. Neutral installations can store explicit
course metadata without the host. No new range synchronization process, runtime
mode, gateway operation or scheduled worker is introduced.

Ordinary item inputs reject the retired date/publisher aliases through the shared
bounded active-node validator. Read/edit/index projections, configured sorting,
cards and citations use canonical metadata only. The historical `date` sort
selector still means `date_display`; it is configuration, not a data alias.
Deliberate blank, null or absent canonical claims never revive old values.
Provider search/import DTOs and historical recovery retain their separate meaning.

Date presentation preserves supplied precision. Citations do not manufacture a
day from a year or human-readable label. Item publication schema admits only exact
valid ISO days or explicitly zoned ISO date-times, omitting unsupported precision
instead of guessing. Catalogue creation/sorting clocks do not fill an absent
publication claim; a course Start Date is not emitted as `datePublished`.
Schema.org distinguishes [publication dates](https://schema.org/datePublished)
from [creation dates](https://schema.org/dateCreated).

## Conversion and release gate

Source retirement may precede deployment, but the installed cutover requires a
fresh private census and exact preimages. Canonical date/publisher claims remain
authoritative when old storage conflicts. A finite reviewed course repair moves
only the evidenced end-date overload to `date_end`, clears that overloaded
canonical publisher and moves the exact type-field configuration. Preserve
display/start dates, all unrelated row fields, ownership, IDs, versions, media,
references and original legacy claims in the private recovery record.

Owned roots require current explicit-principal host maintenance authority,
gateway readiness and exact course/root ownership mapping; projection visibility
is insufficient. Type configuration separately requires Library administrative
authority. Apply uses the exact reviewed preimage, checked transaction/CAS and
monotonic item revisions; drift or uncertain completion stops for independent
observation. No ordinary read, activation or provider call performs this repair.

This decision retires ordinary consumers, not physical metadata columns or
historical conversion support. Native proofs cover parent preservation and the
retained recency faults. Aggregate/package/browser acceptance and installed
conversion evidence remain separate release gates.
