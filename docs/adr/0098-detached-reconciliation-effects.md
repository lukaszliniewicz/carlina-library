# ADR-0098: Detached reconciliation effects

**Status:** Accepted

**Date:** 2026-10-06

**Supersedes:** ADR-0077's single main transaction sequencing and implicit commit,
ADR-0090's in-transaction reconciliation conversion, and ADR-0097's retained
provider-transaction limitation. Their identity, persistence and authority
decisions remain in force.

## Decision

Keep the explicit reconciliation command and its operator authority. Complete
database-only normalization, backfill and compatibility projection first. Commit
new subtitle imports as retained processing records with their legacy identity;
unknown-language imports are quarantined without conversion. No provider or
filesystem preparation occurs inside that main transaction.

Perform each admitted conversion or playback check separately under the existing
item storage advisory lock, with a proven idle SQL connection. Compare the current
version with its selected post-normalization fields before preparation. Capture
complete current item/version snapshots and the uncached archive configuration;
require the converter's configuration read to agree. After preparation, a short
owned transaction locks the item before the version and reproves those snapshots
and configuration before applying an exact persisted-field patch.

Preserve legacy and LMS provenance. Newly inserted canonical subtitle imports
retain their shared keeper/retirement proof. Prior retained imports resume through
the existing-version path. After effects, a database-only transaction selects
duplicate subtitle winners using the existing primary/date/ID order and proves
each competing version's quarantine; zero-owner staging is retained outside that
selection. It acquires no later item locks or provider resources after taking
version locks.

Use explicit COMMIT and ROLLBACK without chaining or releasing the connection.
Compensate only an owned attempted transaction, with no rollback on a proven idle
connection. Count only confirmed commits and preserve earlier confirmed work on
a later failure, including a successfully imported processing record. Count each
pre-existing normalized version once across normalization and effects.

## Failure and remaining boundaries

Drift, uncertain state, malformed input/result or unverified persistence stops the
required family before optional Drive auditing. Diagnostics are finite; provider
messages, configuration and source locators do not enter the report. Retain
materialized bytes on stale or uncertain outcomes. An unlock exception after a
known commit does not erase its confirmed result or authorize rollback. Failure
cache invalidation requires a proven idle connection and contains exceptions;
reporting must not add writes to a provider-created or uncertain transaction.

This is a resumable sequence of confirmed database outcomes, not whole-command
atomicity or provider rollback. The existing all-item entry point still needs its
reviewed bounded installation conversion manifest. Other legacy collection reads,
item/binding/orphan writes, replay lookup, the explicit storage migrator's missing
coordination and installation retirement remain separate maintenance work. No
provider cleanup, new policy grant, schema, worker or deployment is authorized.
