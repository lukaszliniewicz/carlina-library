# ADR-0088: Required parent-date completion

**Status:** Accepted

**Date:** 2026-10-05

## Context

The full-form writer refreshes a container's catalogue sorting timestamps when a
child is created or reassigned. The structure service separately derives a legacy
course date range from child dates. Both discarded database failures. The range
helper also overwrote non-course parents' legacy publisher fields, which still
participate in read and citation fallbacks.

## Decision

Treat these as distinct required database effects. Preserve the sorting trigger,
new-parent-only behavior and existing two-field timestamp encoding. Capture one
WordPress clock value. Check classification, writes and exact current readback;
zero affected rows succeeds only when the stored tuple matches.

Only an exact current `course` type may use the historical
`book_publication_date`/`book_publisher` range encoding. Other parent types retain
their publication date and publisher. Preserve existing course parsing and
no-parseable-date retention while checking classification, child reads, writes and
both persisted fields. This guard prevents new publisher corruption; it does not
repair previously overwritten values or convert legacy assets.

Failures return the finite `item_parent_dates_failed`/500 error without database
diagnostics. Stop subsequent save/reference work and invalidate public caches
because earlier metadata or child mutations may already persist. An owned staged
cover save attempts rollback without chaining; ordinary and borrowed callers gain
no transaction controls. The helpers own no transaction, policy or provider work.

## Limits and remaining work

These completion checks preserve partial saves. They do not make hierarchy,
references or the complete form atomic, fence concurrent parent-type changes, or
change parent content revisions. Retained publisher/date fallbacks and the course
end-date overload still require explicit canonical asset conversion and consumer
retirement under M-03. Do not invoke historical bulk migrators on ordinary reads.

Focused helper faults and actual caller/database rehearsals establish local
evidence. Aggregate, package, deployed and migration results remain separate.
