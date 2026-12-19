# ADR-0160: Owned category parent mutations

**Status:** Accepted; qualification and deployment are recorded separately.

**Date:** 2026-10-28

## Decision

Ordinary content-category creation and updates use one category write owner.
Each new bulk-import row uses that same owner; earlier committed rows and the
existing name fallback remain. Resource types and collection types retain their
separate native write port.

The owner requires the original WordPress database object and physical session,
autocommit, a known idle scope and an InnoDB terms table. It refuses an active or
unknown caller transaction before data writes. A private savepoint witnesses the
owned transaction generation; a missing witness never authorizes cleanup of a
successor transaction. Native write acknowledgment and exact submitted-field
readback precede acknowledged commit and an original-session idle proof.
Uncertain completion returns failure without a claimed saved ID or automatic
retry. Only a confirmed owned rollback clears possible effects.

Updates lock the target, then the proposed parent and each ancestor by primary
identity. Creation locks that ancestry and repeats the cycle check against its
actual assigned ID before committing: an old dangling parent can otherwise
become a backreference when the new ID is assigned. These locks remain until
completion. No item or relationship lock is acquired here; deletion and import
retain their existing term-before-item order.

A nonzero direct parent must be an existing content category. A target or
repeated ancestor refuses the mutation. Existing missing or other-taxonomy
ancestors above that direct parent remain orphan boundaries; ordinary saves do
not repair them. Root updates can detach a category from an old cycle. At most
256 ancestor rows are visited; a further nonzero parent returns an explicit
conflict rather than accepting a shortened proof. A root-terminated chain of
256 rows remains valid.

Missing direct parents return 400; cycles and depth overflow return 409. A target
that disappears before its locked read returns the existing 404. Unacknowledged
or malformed database reads remain generic failures, never proved absence.
Native deadlocks have no automatic retry. Existing success bodies and cache
completion remain transport-owned.

## Acceptance and limits

Host fixtures cover admission, ancestry, native acknowledgment and transaction
ownership. Fresh disposable WordPress proofs cover actual persistence and
opposite reparents in both winner orders, using an independent observed lock
wait. Parent deletion retains its existing orphan behavior and lock order.

This adds no schema, graph repair, revision token, idempotency or whole-bulk
transaction. It does not serialize arbitrary database hooks. Existing installed
category graphs require a separate census before promotion. Local qualification
does not establish deployment or close Maintenance M.
