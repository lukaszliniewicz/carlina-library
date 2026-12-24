# ADR-0046: Journal reviewed imports as immutable server-reproved snapshots

- **Status:** Superseded by ADR-0196
- **Date:** 2026-08-26
- **Plan:** P3-05b.2
- **Depends on:** ADR-0033, ADR-0034, ADR-0035, ADR-0041, ADR-0042,
  ADR-0044, ADR-0045

## Context

ADR-0044 gives a human reviewer a bounded, path-free way to declare which
completed scan entries should be deferred or may later be imported. That intent
does not prove that the scan, source generation, observation revision, or
analysis evidence is still authoritative. ADR-0045 reserves schema-v7 header
and entry tables for a durable server snapshot, but deliberately adds no writer.

Treating the intent fingerprint as the durable identity would prevent a valid
re-review after evidence changes. Treating a review as import permission would
also collapse human intent, current evidence, catalogue policy, storage
readiness, and item/version mutation into one unsafe command.

## Decision

### Persist one immutable reviewed snapshot

`Free_Library_Source_Import_Review_Journal` is a protected, transport-free
service with only `create()` and `inspect()`. It validates the exact ADR-0044
intent, requires exact read-only schema-v7 proof, and persists one immutable
`reviewed` revision-1 header plus one to 100 ordered entries.

The reusable intent fingerprint records the human choice. A separate unique
snapshot fingerprint binds server-derived authority: the completed scan and
source generation, selected entry and source-object observation revisions,
exact immutable analyses, dispositions, and strategies. Entry and header
fingerprints use distinct fixed canonical-JSON domains. Review UUIDs and
timestamps are deliberately excluded from the snapshot so the unique snapshot
can recover exact replay after an ambiguous write or commit.

The same intent may produce a later distinct review when its authoritative
evidence changes. An exact existing snapshot replays only after every stored
header and entry fact is reread and proven equal. A definite collision is a
conflict; malformed or uncertain evidence is unavailable.

### Reprove only the bounded selected authority

Create acquires a zero-wait advisory lock derived from the site namespace and
intent fingerprint, refuses nested or uncertain transaction ownership, and
uses one transaction. It locks and proves:

1. the exact canonical completed scan session;
2. the exact enabled current source generation;
3. selected observed entries in caller-required fingerprint order;
4. their source objects in ascending numeric identifier order; and
5. only their matching analyses in ascending numeric identifier order.

The analysis query is limited to the selected entry identifiers. Unrelated
analysis rows may not be read, locked, or allowed to poison a bounded review.
Stored review entries are always fetched with a `LIMIT 101` overfull probe, so
both inspection and replay detect a corrupt 101st row without reading or
locking an unbounded relation. Persisted inspection resolves the scan session,
source, scan entries, source objects, and analyses by their immutable numeric
identities, validates their complete canonical rows, and then distinguishes
well-formed current drift from malformed authority.
Every noncommitted exit performs best-effort rollback before the advisory lock
is released. An uncertain commit is followed by rollback/connection cleanup and
may succeed only through exact lookup of the unique server snapshot.

Inspection runs in a consistent read transaction, validates the immutable
journal shape and intent, and then reproves current authority without mutation.
A proven current snapshot is `current`; source generation, observation, or
analysis drift is `stale`. Malformed database or journal evidence is
`unavailable`, not stale.

Schema v7 intentionally does not duplicate source-object UUIDs in each journal
entry or the source UUID in the header. Consequently, when an upstream row has
been removed, only a missing source or source-object row prevents independent
reconstruction of every old snapshot input. Missing scan-session, scan-entry,
or analysis rows cannot bypass header and entry authentication while the stable
source/object UUIDs still exist. A genuinely missing source or source object is
therefore the documented stale limitation; an existing malformed row remains
unavailable rather than being laundered into staleness.
Deletion and retention policy remain P3-06 work; this journal must not invent
historical authority from missing rows.

### Keep eligibility and duplicate evidence non-authoritative

Deferred entries may snapshot any valid immutable analysis. An eligible entry
is currently reviewable only when it has either complete accepted PDF analysis
or partial PDF `hash_deferred` analysis. A partial analysis that still needs
work returns `incomplete`; unsupported or non-PDF analysis returns
`unsupported_analysis`. Those two outcomes are explicit successful review
evaluations with no fabricated review reference and no journal write.

Same-scan blinded duplicate evidence remains private and informational. The
journal examines at most the first candidate touching the selected analyses,
loads its immutable analysis endpoints without extending the selected
authority lock set, recomputes the blinded basis and candidate evidence, and
returns `duplicate_review_required` only for an exact valid pair. Candidate and
peer reads are nonlocking because these rows are append-only in this phase and
the status never gates persistence or import. Missing, malformed, or mismatched
evidence is unavailable. A duplicate never implies equivalence, selection,
merge, replacement, denial, or catalogue ownership.

### Return only a redacted descriptor

Success returns an exact finite envelope with a top-level review status. A
persisted descriptor may contain the opaque review reference, revision,
lifecycle, scan reference, analysis contract and policy, entry count, actor,
timestamps, and ordered entry fingerprint/disposition/strategy choices.

Database identifiers, source and object identity, source generation, analysis
identity, snapshot/evidence/content fingerprints, duplicate counterparts,
paths, locators, display/media facts, cursor state, and database diagnostics are
never projected. The service has no route, browser or MCP command, policy
decision, source-byte access, item/version target, catalogue mutation, binding,
managed blob, durable job, reconciliation, or runtime construction.

## Consequences

- Human review is durable and replayable without becoming import authority.
- A bounded review cannot lock or validate an entire large scan.
- Focused tests cover distinct per-entry source objects, the 100-entry ceiling,
  a corrupt 101st row, fault injection, drift, recursive redaction, and exact
  replay. The packaged plugin runs the same journal rehearsal against pinned
  MySQL and MariaDB after explicit schema-v7 maintenance.
- P3-05c must separately confirm an existing item/version target, reprove this
  review and current policy/storage authority, copy to managed storage before a
  managed binding when selected, and own compensation.
- P3-05d remains limited to reconciliation of known import records. P3-06 owns
  every missing/deletion consequence, and P3-07 owns worker execution.
- Normal plugin bootstrap may require the declarations for packaging and static
  evidence, but must not instantiate the journal or register a transport.
