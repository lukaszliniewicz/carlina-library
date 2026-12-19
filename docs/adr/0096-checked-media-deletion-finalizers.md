# ADR-0096: Checked media deletion and independent finalizers

**Status:** Accepted

**Date:** 2026-10-06

**Supersedes:** The direct media exception and shared batch dispositions left open
by ADR-0076/0095. Their admission, authority and writer follow-up rules remain.

## Decision

Owned version deletion, staged cancellation and all-media deletion require checked
transaction controls: native integer completion, a fresh empty diagnostic and the
expected connection state. Commit and rollback explicitly disable chaining and
release. An unsuccessful attempted commit remains unverified even when the
connection becomes idle; it never authorizes physical cleanup. Recovery controls
belong only to the admitted operation and run only while its connection is proved
active. Borrowed staging neither completes nor finalizes the caller's transaction.

After known commit, physical cleanup errors and throws retain logical deletion
success. Tombstones preserve retry identity; fixed diagnostics and the existing
retry hook replace escaping provider details. Scheduling is best effort, so a
pending result must not promise that a retry was scheduled successfully.

Physical finalization first requires an idle connection and validates the selected
tombstone batch before provider work. Each independent row is attempted despite
another row's guard, provider, deletion, checkpoint or scheduler exception. Failed
rows remain pending; responses contain finite codes and fixed messages, while
failure metadata stores a sanitized code. Existing source, lineage, subtitle,
reference and provider deletion authority and ordering remain unchanged.

Generated-cover cleanup and parent enqueueing similarly contain exceptions per
independent target. The cleanup wrapper remains void; a test double must not invent
a returned error contract. Uncertain files are retained and, after the current row is verified, known parents
still receive their reconciliation attempts. This does not add durable generated-file
retry receipts or redesign the collage processor.

## Acceptance boundary

Focused fixtures prove retained uncertainty, continued attempts, exception privacy
and owned/borrowed controls. Native synthetic database and managed-file cases use
an independent observer and chained-session defaults. Aggregate source acceptance,
installed providers, asset conversion and deployment remain separate. This repair
introduces no generic executor, broader cleanup authority or full-form atomicity.
