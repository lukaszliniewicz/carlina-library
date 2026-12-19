# ADR-0120: Canonical translation storage retirement

Status: Accepted for the bounded retirement; local and installed acceptance are recorded separately.
Date: 2026-10-11
Supersedes: The relational translation storage and mixed identity reads retained by ADR-0113.
Depends on: ADR-0063, ADR-0073, ADR-0113.

## Context

Ordinary translation input and catalogue responses already use canonical versions
or independent bibliographic resources. The retained relational table has its own
ID sequence, duplicate source records and writers that can change it without
changing the corresponding canonical version. Numeric equality or an ID-only
import marker cannot establish identity. An unreachable helper also refers to an
older table that the supported historical import does not use.

## Decision

Use one explicit, family-specific CLI conversion with private reviewed preimages.
It admits a bounded complete relational census. Every source-bearing row must
have exactly one counterpart with the expected role, normalized language,
encryption and notes, plus an exact direct source tuple or an existing exact
original-source tuple. Marker IDs alone, missing metadata members, newer IDs and
readiness preference never resolve competing candidates.

Admission is limited to 100 legacy rows and 100 canonical versions per item,
65,536 total text bytes per selected row and a 1 MiB private manifest. Oversized
rows are detected in SQL before their bodies are transferred; the whole family
is refused without accepting truncated preimages. Larger families require a
separately reviewed conversion rather than an unbounded fallback.

The converter changes neither canonical versions nor items. Ready local files
require bounded held-file identity and byte proof; converted subtitles require a
WebVTT header. Quarantined counterparts retain quarantine. Source-bearing orphan
rows require an existing quarantined counterpart and never recreate an item.
Source-less rows retain their complete original fields in the private receipt and
create no version. This conversion does not infer bibliographic translation
identity, fetch provider content or delete an original.

Planning is read-only. Apply revalidates the installation, explicit administrator,
present-item operation authority, revisions, complete row/version census, local
file proofs and alias preimage under owned transactional and storage locks. It
archives all nine original fields in an immutable, non-autoloaded database receipt
and removes only the reviewed duplicate rows. Stale or unavailable evidence
refuses the whole batch. Exact replay and inverse retain their own evidence;
uncertain commit outcomes require verification rather than blind retry.

Ordinary or linked present items retain explicit Library edit authority. An
explicitly owned LMS projection requires the current gateway's exact content
allow for the administrator and its published revision; ambiguous ownership or
unavailable authority refuses. This authorizes only redundant-row archival and
alias conversion. It never grants Library editing or changes the projection.

Externally meaningful relational download IDs become finite explicit aliases to
canonical item/version IDs. The alias contains no locator or permission grant.
Delivery reproves the current canonical record, readiness and ordinary item
authority. Competing historical version identities refuse; a reviewed mapping may
establish an equal numeric identity. Placeholder aliases never grant a file.
Routine delivery no longer queries either relational table.

Normal schema creation omits the translation table. Ordinary encryption,
attachment migration, deletion and compensation stop reading or writing it.
Canonical metadata retains original-provider reference protection, including
converted captions; invalid or non-object metadata conservatively retains cleanup
candidates. The unreachable older-table migrator is removed. The supported
pre-1.7 import continues to inspect the optional physical current table through
its explicit CLI lifecycle, followed by this separately reviewed retirement.
An unreviewed nonempty older table blocks contraction rather than being guessed.

## Cutover and recovery

Run source and native preservation/failure checks on the frozen candidate. On each
installation, hold affected writers, retain verified database recovery, review the
private plan, apply, independently verify and prove the legacy census is empty.
Only then contract the empty physical table. Normal activation and upgrade must
not recreate it. No DDL occurs inside conversion transactions or ordinary reads.

The original receipt remains private historical recovery material. Before physical
contraction, the inverse restores the exact rows and alias preimage when current
authority and postimages still match. After contraction, controlled schema or
database recovery precedes any inverse. Local source acceptance, packaged proof,
installation conversion and deployment remain distinct.
