# ADR-0123: Explicit canonical end-date metadata

- Status: Accepted
- Date: 2026-10-12
- Related: ADR-0061, ADR-0088

## Context

The items table already has nullable `date_end` storage, but ordinary metadata
commands and full-form saves could not set it. Historical course configuration
instead labels `publisher` as End Date, while ADR-0088's course helper writes
legacy publication/publisher columns. That helper does not establish current
canonical child dates or authoritative LMS schedule endpoints.

An explicit destination is needed before the reviewed course values and type
configuration can be converted. Publication labels, catalogue sorting and LMS
scheduled instants have different meanings and must remain separate.

## Decision

Use the existing nullable `date_end` column for explicit end-date metadata.
Add no column, automatic backfill, provider call, runtime mode or new authority.
`date_display` continues to preserve publication/start-label precision;
`date_start` keeps its current derivation and sorting contract.

A shared pure input boundary accepts a valid Gregorian `YYYY-MM-DD` day or
`YYYY-MM-DD HH:MM:SS` date-time with years 1000–9999. A `T` separator is normalized
to a space. A day uses midnight for the existing SQL representation. Zoned or
fractional times, partial dates, labels, invalid dates and other shapes fail with
`rest_invalid_date_end` (400), without echoing the supplied value. The bounded
range follows the supported [MySQL DATETIME range](https://dev.mysql.com/doc/refman/8.4/en/datetime.html)
and [MariaDB DATETIME range](https://mariadb.com/docs/server/reference/data-types/date-and-time-data-types/datetime).

Full-form root and nested saves preserve an omitted or null endpoint; an explicit
empty string clears it to SQL NULL. The scalar revision-checked command remains
string-only: omission preserves, an empty string clears, and null is invalid.
Normalization precedes effects. Existing policy, transaction, revision CAS,
readback and cache rules continue to apply. Endpoint-only PATCH does not change
the display/start fields or publisher. Full-form saves retain their established
partial-completion and sorting-date behavior. The form submits a root endpoint only when
the selected type exposes it and preserves an existing time component.

## Conversion and remaining boundary

This is additive preparation. ADR-0088's legacy helper remains until its stored
values and consumers have been converted and its replacement/retirement is
accepted. No course range is synthesized by this decision, and LMS-owned roots
remain unavailable to ordinary Library editing. Their finite conversion must
prove current host authority and exact preimages, preserve operational sort
dates, and advance revisions monotonically.

Presentation preserves year/month/label precision and treats an ISO civil day
independently of browser timezone. Explicitly zoned instants retain local-time
presentation; this does not convert LMS scheduling into catalogue metadata.
