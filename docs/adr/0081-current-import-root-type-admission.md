# ADR-0081: Current import root type admission

**Status:** Accepted

**Date:** 2026-10-03

**Decision scope:** Initial host Library import. Extends ADR-0079 and ADR-0080
without changing subsequent sync or publication decisions.

## Context

A root's assigned type and the shared term's slug can change after preparatory
REST without advancing the item's content revision. The importer can therefore
accept an obsolete eligibility decision or copy the wrong course type. Item-row
locks alone do not protect these separate taxonomy rows. Category deletion locks
the term before related items; an importer taking that term only after item locks
would invert the known deletion order.

Many roots share a category. An exclusive category lock would unnecessarily
serialize otherwise independent imports. The imported course needs a checked
current category identity and membership at admission, with the exact admitted
facts held through commit; it does not need a global catalogue mutex.

## Decision

Require exactly one prepared root `terms.type` row with a positive `term_id` and
exact supported slug (`course`, `webinar`, or `event-recording`), coherent with the
public eligibility `type_slug`. Accept the existing array or plain object term
representation. Missing or malformed proof returns the established unavailable
503; valid ambiguous or incoherent proof returns the established changed 409.
Do not silently adopt a different current category.

The focused `IARF_LMS_Library_Import_Type_Admission` owner performs the two
category reads; the course service owns their placement, finite error callbacks,
engine checks and transaction. Keep this boundary in normal PHPStan and WordPress
security scope without expanding the course coordinator's existing size ceiling.

Check current InnoDB readiness for terms and relationships alongside existing
item/version readiness. Before sorted item locks, perform a checked current
shared `LOCK IN SHARE MODE` scalar read of the known term's primary key,
`taxonomy`, and `slug`. Missing or changed identity, taxonomy, or slug returns 409. Query errors, exceptions, or malformed rows return 503.

After locked item metadata admission and before ordinary policy reads or LMS
DML, read the complete current root type membership with a checked joined shared
locking query. Select relationship owner/term identity and term taxonomy/slug,
filter the exact root and type taxonomy, and order by term identity. Validate
collection shape, diagnostics, positive unique term identities, echoed root and
scalar facts. Empty, multiple or different valid choices return 409; failed or
malformed reads return 503. Names and non-type categories remain unconsumed facts.

The successful membership read is the category admission point. The exact
admitted term and relationship remain protected through the import's owned
commit. Under READ COMMITTED a new additional membership after admission may be
a later edit. This does not promise sole or latest category membership at commit,
serializable policy, universal lock ordering or deadlock freedom. Existing
item/version locks, transactions, explicit importing principal, public policy,
course-type override and title fallback remain unchanged. No new writer protocol,
provider operation, DDL, isolation change or runtime mode is introduced.

[MySQL's locking-read documentation](https://dev.mysql.com/doc/refman/8.0/en/innodb-locking-reads.html)
describes shared current reads and retained locks; its compatibility spelling
`LOCK IN SHARE MODE` is also supported by
[MariaDB](https://mariadb.com/docs/server/reference/sql-statements/data-manipulation/selecting-data/lock-in-share-mode).
Select non-index term facts as well as the key, rather than relying on a covering
secondary-index lock to protect the primary row.

## Consequences and acceptance

This adds two bounded reads per imported root and two current engine checks.
Shared category locks permit distinct roots sharing a category to import
concurrently. Existing category deletion may complete after an admitted import
as a separate edit; no new LMS-reference refusal is invented for that operation.

Acceptance requires focused malformed/read/error and outcome fixtures, then
pinned native MySQL and MariaDB evidence: pre-admission relationship, slug,
taxonomy, ambiguity and removal refusals before LMS DML; an explicit override
must not bypass eligibility reproof. Name/non-type tolerance and the later READ
COMMITTED membership boundary preserve established type mapping. Both actual
import/category-deletion orders must show native lock wait and current-read
behavior despite a retained ordinary REPEATABLE READ snapshot. A second distinct
root must finish importing while the first holds its shared category lock.
Retain the prior 57 native import cases and exact disposable cleanup proofs.
Implementation closure belongs in the ledger after these checks.

Consumed author profiles and credits, hierarchy, derived cover URLs, independent
policy inputs, duplicate admission, hidden helper writes, provider state,
installed-plugin behavior and deployment remain separate maintenance outcomes.
Category admission is not permission to convert or retire legacy assets yet.
