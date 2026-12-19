# ADR-0080: Current import selection admission point

**Status:** Accepted

**Date:** 2026-10-03

**Decision scope:** Initial host Library import. Extends ADR-0079's selected
fact admission; does not change later sync or publication decisions.

## Context

A native MySQL importer experiment promotes an initially unselected ready main
version after preparatory REST and before import START. The original selected
version facts and item revision remain unchanged; the importer accepts the old
selection. Parent item-row locks do not cover every version writer. Ordinary
media saves hold an item advisory but normally run under autocommit; internal
subtitle successors and legacy reconciliation can insert candidates without a
retained parent item lock. The version table has item indexes and no parent FK.

An initial import persists explicit pins. Later editorial preference changes are
separate edits; requiring the imported choice to remain the latest preference
until commit would impose a stronger product contract than those pins require.

## Decision

After admitting the prepared selected pins under existing sorted scalar locks,
read each unique consumed item's complete version set through a checked current
`FOR UPDATE` query in the owned import transaction. Visit item IDs in ascending
order. Query the twelve ADR-0079 identity/source/selection columns, order returned
rows by version ID, and perform no provider or cached read. Root versions are not
consumed and require no candidate query. Validate query diagnostics, collection
shape, complete scalar-or-null rows, positive unique IDs and exact item owner.

Apply the same pure selector to prepared and current rows. Every descriptor must
retain its consumed primary choice and, for sessions/occurrences, subtitle choice,
including null/absent choices. Compare selected raw facts before sanitizers;
changed choices return the existing 409 and malformed results the existing 503
before LMS writes. Auxiliary subtitle changes and ignored candidates remain
irrelevant when they do not change a consumed selection. Repeated descriptors
must each agree; query each item only once. Do not silently adopt a new winner.

The successful current selection read is each item's selection admission point.
Exact admitted pins and their copied facts remain protected by row locks through
commit. A newly inserted candidate after that point may be a later edit; import
does not promise the latest editorial preference at commit. No session/isolation
change, global editor lock, provider lock or new writer protocol is introduced.

## Consequences and acceptance

This closes stale winner admission from changes committed before the current
selection read, including a newly populated primary/subtitle set. It adds one
version-set read per unique consumed item. Existing rows gain locking coverage;
range/gap footprints depend on the engine/isolation and must not be described as
a universal global version-ID lock order or serializable whole catalogue.
[MySQL's isolation documentation](https://dev.mysql.com/doc/refman/8.0/en/innodb-transaction-isolation-levels.html)
and [MariaDB's lock documentation](https://mariadb.com/docs/server/server-usage/storage-engines/innodb/innodb-lock-modes)
distinguish current locking reads from snapshot reads and READ COMMITTED's reduced
gap locking. Retain both pinned-engine rehearsals, including actual native races.

Acceptance must show pre-admission promotion/addition refusals with unchanged
item revisions and no LMS DML, positive irrelevant-candidate tolerance, and the
READ COMMITTED later-insertion boundary with unchanged imported pins. A valid
empty set is not a database failure. Candidate query failure/malformed state must
fail closed. Existing scalar pin, privacy, metadata and import/deletion proofs
remain; no broader endpoint, provider, installed-plugin or deployment acceptance
is inferred. Implementation completion belongs in the ledger after those checks.

Author/taxonomy/hierarchy and derived-cover inputs, independent policy inputs,
duplicate admission, hidden helper/cache effects, reconnect and other writer
families remain separate maintenance outcomes before conversion and retirement.
