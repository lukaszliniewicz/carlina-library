# ADR-0127: Bibliographic storage retirement

**Status:** Accepted (source and cutover contract; installed acceptance is separate)

**Date:** 2026-10-14

**Supersedes:** ADR-0124's physical date/publisher storage window and the retained
physical windows for the already rejected journal, identifier, part and extent
aliases. Their canonical metadata, precision and input-admission decisions remain.

## Decision

Retire these ten physical item columns: `publisher_name`, `book_isbn`,
`book_publication_date`, `book_publisher`, `book_page_count`, `article_journal`,
`periodical_issn`, `periodical_volume`, `periodical_issue` and `periodical_pages`.
Both fresh schema builders omit them; migration reruns do not recreate them.
Additive updates preserve existing columns and values until explicit maintenance.
Ordinary writes retain their finite alias refusals. Main, edit and public nested
read models omit all ten, including when historical columns are still present.

Canonical metadata remains authoritative, including deliberate blank and NULL
claims, zero values and supplied date precision. There is no automatic backfill,
conflict resolution or precision conversion from obsolete storage. The accepted
course endpoint/type conversion remains a separate historical decision. Provider
search DTOs, opaque `extra_data` keys, WordPress ownership, `book_language`,
`item_author`, operational dates and YouTube storage are outside this retirement.

Physical contraction uses the existing private maintenance pattern from
ADR-0122/0126, without a new public command, worker or migration stream. Require
current administrator authority, a bounded whole census, exact schema and row
preimages, an independently sealed writer hold, an idle connection and a fresh
restore-tested full database backup. Every populated alias must have an explicit
review disposition in the private manifest. Exact duplicates, stale conflicting
claims and previously converted course overloads may be archived there while the
current canonical values remain unchanged; ambiguous uncovered claims stop the
cutover. The manifest retains every old value rather than rewriting or clearing
it before contraction.

Use one fixed item-table ALTER for the ten columns. DDL is not transactionally
reversible. Prove actual absence and unchanged complete canonical rows, ownership,
revisions, versions and references independently after the statement. Unknown or
partial results retain the writer hold and require inspection. Recovery restores
the verified full backup and prior accepted artifact; it never reconstructs
columns automatically or reuses an earlier row inverse after contraction.

## Acceptance boundary

Prove fresh absence, exact preservation of populated historical fields through
additive migration, canonical read/write behavior after actual contraction and
no recreation on rerun. Preserve current metadata, blank/NULL/zero semantics,
identity, policy and revision checks. Canonical native seed helpers do not depend
on obsolete fields; intentional historical witnesses admit their proved schema.

Focused source/native proof, coherent aggregate acceptance, exact package/restore
evidence and dev/production cutovers remain distinct. No provider mutation,
physical media deletion, public support expansion or Maintenance M closure is
implied by this decision.
