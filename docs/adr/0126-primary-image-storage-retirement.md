# ADR-0126: Primary image storage retirement

**Status:** Accepted (source and cutover contract; installed acceptance is separate)

**Date:** 2026-10-14

**Supersedes:** The retained physical-image window in ADR-0125. Its canonical
profile, persistence, transient selection, identity and authority guarantees remain.

## Decision

The six physical fields `items.thumbnail_id`, `items.thumbnail_gdrive_id`,
`items.og_thumbnail_id`, `authors.photo_id`, `authors.photo_gdrive_id` and
`authors.og_photo_id` are retired storage. Ordinary presentation and persistence
use the two managed paths on each family. Request attachment IDs remain transient
selectors for checked copies. Canonical version sources and original-provider or
historical recovery metadata retain their separate meaning and reference guards.

Fresh schema declarations omit the six fields; migration reruns do not recreate
them. Additive plugin updates preserve existing fields and values until explicit
maintenance. Converters and audits inspect the current schema, omit only
proved-absent markers, and fail closed on unavailable or malformed proof. Historical
recovery never writes a nonempty marker into an absent field. Ordinary reads perform
no DDL or persistent compatibility repair.

Physical contraction follows ADR-0122's private operator pattern. It is not a new
public runtime command or migration stream. Require a current explicit administrator,
a complete bounded census, exact preimages, a restore-tested full database backup,
an independently sealed maintenance window and an idle connection. All stored marker
values must be empty, zero or NULL. Every fixed historical cover tuple must also
have empty marker claims; nonempty or unverifiable claims require reviewed conversion
before contraction. Existing manual canonical covers retain precedence. Conversion
and reference proof do not authorize provider-original or physical-media deletion.

DDL cannot be rolled back by a surrounding transaction. Do not describe the two
table contractions as one atomic transaction or rely on a table lock surviving
ALTER TABLE. After each fixed statement, prove its actual schema and unchanged
canonical rows, ownership, versions, metadata and references before continuing.
Unknown or partial outcomes keep the sealed window and require inspection.
Post-contraction recovery uses the verified full backup and prior accepted artifact;
it does not automatically reconstruct columns or continue an earlier row inverse.
[MySQL 8.0 transaction rules](https://dev.mysql.com/doc/refman/8.0/en/implicit-commit.html)
and [lock lifetime](https://dev.mysql.com/doc/refman/8.0/en/lock-tables.html) document
these DDL limits; [MariaDB transaction rules](https://mariadb.com/docs/server/reference/sql-statements/transactions/sql-statements-that-cause-an-implicit-commit)
likewise require separate recovery.

## Acceptance boundary

Prove fresh absence, preservation of legacy fields during additive upgrade,
explicit contracted-schema behavior and no recreation on migration rerun.
Retain positive/NULL-marker conversion controls and historical/manual-claim
refusals; prove canonical read/write and recovery paths after actual removal.
Whole-census and retained-data proof precede installed contraction. Local focused
proof, coherent aggregate checks, exact package/restore acceptance, development
cutover and production acceptance remain distinct. This decision itself establishes
no installed readiness, provider freshness, public support or Maintenance M closure.
