# ADR-0129: Optional historical YouTube alias storage

**Status:** Accepted (source and contraction contract; installed acceptance is separate)

**Date:** 2026-10-15

**Extends:** ADR-0108's canonical media writers. Supersedes its requirement for
physical alias storage in ordinary saves and owned projections. ADR-0107's
historical Library plans/receipts and ADR-0109's finite host maintenance retain
their exact formats and storage requirements.

## Decision

Canonical item versions remain the media source. The read-only `youtube_id`
response projection and current `youtube_privacy` metadata remain supported.
Both fresh item-schema builders omit the stored `youtube_id` alias. Additive
upgrades preserve an existing column and every historical value; they neither
contract it nor reconstruct it after removal.

The shared alias fact guard distinguishes physical absence from uncertain reads
with a fresh, fixed column probe. An exact empty native result proves absence;
an exact one-column result proves presence. Errors, exceptions, malformed counts
or rows, and ambiguous results refuse admission. Absence additionally requires an
exact current item-ID read, locked when the caller requests it. A missing property
in a cached item is insufficient. The guard owns no policy, transaction, DDL,
backfill, provider call or filesystem effect.

Ordinary saves and owned projection upsert/archive omit alias writes for proved
absence and existing SQL NULL values. Present non-null aliases retain the exact
binary canonical-counterpart or invalid-value admission under ADR-0108; only an
admitted non-null value is cleared. Required completion proves either exact SQL
NULL or physical absence with the current item identity before media mutation.
Ordinary partial completion and the host caller's rollback remain distinct.
Linked catalogue items and private PDF-cover writes retain their boundaries.

Reconciliation reports zero legacy-alias counts only after proved column absence.
It still checks the selected canonical YouTube version's literal source type,
main/dub role and ready status, including values selected by a permissive database
collation. Failed discovery leaves affected critical counts unknown and prevents
readiness promotion. Reads never repair schema or data.

Historical conversion and inverse are explicit compatibility operations while
their storage exists. Library plan schemas 1/2 retain their existing schema-1
receipt envelope, immutable bytes and exact literal inverse. After contraction,
their existing snapshot/reproof failures refuse work before item, version or
receipt writes; a proved rollback reports no commit, while uncertain completion
remains unknown. The host's finite owned-alias commands likewise refuse unavailable
physical snapshots. Neither family recreates storage or becomes an ordinary
fallback. The immutable and mutable host gateway contracts remain unchanged.

Physical contraction requires current administrator authority, a reviewed bounded
whole-census and exact archived preimages, sealed writers, an idle connection and
a fresh checksummed off-host database backup with isolated restore proof. Every
stored alias must already be exactly SQL NULL. A populated or uncertain claim
requires explicit reviewed conversion first. One fixed item-table ALTER removes
only this column; independent canonical data, ownership, revisions, media,
provider-original references and historical receipt bytes must remain exact.
Uncertain or partial DDL retains the writer hold for inspection. Recovery after
contraction uses the verified full backup and prior artifact, never automatic
column recreation or a pre-contraction row inverse.

## Acceptance boundary

Prove fresh absence, additive historical-value preservation, native ordinary and
owned writes after actual removal, failure/transaction containment, canonical
reconciliation under both native engines, historical command refusal and migration
reruns without recreation. Focused, aggregate, exact-package/restore and installed
dev/production evidence remain separate. Provider mutation, physical media cleanup,
new support claims, public publication and Maintenance M closure are not implied.
