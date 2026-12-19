# ADR-0097: Required reconciliation version persistence

**Status:** Accepted

**Date:** 2026-10-06

**Supersedes:** ADR-0090's unverified reconciliation canonical-field write and
ADR-0077's unchecked version-persistence disposition. Their remaining decisions
and provider-transaction limitation remain in force.

## Decision

Keep the explicit reconciliation entry point, family order and transaction owner.
Require checked persistence for existing-version normalization and legacy
translation insertion, canonical patches and conversion-failure quarantine.
Native UPDATE zero or one is accepted only after current locking readback proves
the exact version ID, item owner and every intended field. INSERT requires native
one, a fresh canonical positive ID and the same persisted-field proof. Preserve
NULL/string identity; integer fields admit only representable canonical database
integers. Scope diagnostics and restore suppression after each operation.

Validate the real canonical subtitle result before writing its source tuple.
Preserve the legacy identity marker through canonical metadata replacement.
Require stored-field proof before subtitle retirement or successful counters;
required failures stop the owned family and clear unconfirmed counts. Retain
original records and materialized bytes on uncertain persistence. These helpers
perform database work only and can be reused by detached conversion.

## Remaining boundary

Conversion and playback/provider work still run inside the legacy transaction.
Move them outside it with item coordination and exact stale-state reproof before
selecting asset apply. Other legacy collection reads, item/binding/orphan/duplicate
writes, replay lookup and transaction controls retain separate debt. The all-item
command has no reviewed bounded conversion manifest. This decision introduces no
new provider authority, cleanup, schema, worker, deployment or installation cutover.
