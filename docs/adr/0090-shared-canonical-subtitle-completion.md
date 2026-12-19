# ADR-0090: Shared canonical subtitle completion

**Status:** Accepted

**Date:** 2026-10-05

**Supersedes:** ADR-0075's save-family-only subtitle completion scope. Its other
persistence and partial-save decisions remain in force.

## Decision

The existing canonical-subtitle helper proves the exact current ready keeper
before retiring competing ready subtitles for its normalized item/language/timeline.
Checked current reads distinguish absence from failed or malformed results.
Retirement requires a native nonnegative count and current competitor absence;
zero alone is insufficient. Preserve other tracks and unready versions.

Keep transaction ownership with callers. The helper starts, commits and rolls back
nothing and performs no file/provider I/O. All three current callers require its
completion: media save, media-variant REST update and explicit legacy reconciliation.
A failed reconciliation helper aborts its existing owned database attempt and does
not count the subtitle as completed.

The REST metadata update owns its transaction. Refuse active or unknown caller
state before conversion and again before starting. Require current InnoDB tables,
checked start, a locked unchanged version snapshot, exact persisted patch fields,
revision compare-and-set, shared subtitle proof and checked commit/idle state.
Transaction controls explicitly disable chaining/release. Only accepted commit
reaches cache invalidation and the existing edit response. Preserve existing
permission, feature, migration, revision and missing-version errors.

Canonical conversion may create bytes before the REST transaction. Failed or
ambiguous database completion retains them; rollback is not deletion authority.
No automatic cleanup of a possibly referenced canonical copy is introduced.

## Limits

This is database completion, not installed asset conversion or whole-form atomicity.
The legacy reconciliation branch still writes canonical fields without exact
readback and performs conversion/provider I/O inside its transaction. Those remain
blockers before selecting that asset-conversion path. The shared helper does not
repair them or prevent later uncoordinated writers after an autocommit call.

Local fixtures and native rehearsals do not establish provider-byte delivery,
packaged/deployed acceptance, complete analyzer coverage or public-release readiness.
