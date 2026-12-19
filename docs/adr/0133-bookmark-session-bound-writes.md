# ADR-0133: Bind bookmark writes to their owning database session

Status: Accepted for this bounded implementation; verification and deployment are recorded separately.
Date: 2026-10-16
Supersedes: ADR-0132 only for its WordPress metadata API writer requirement.

## Context

WordPress can reconnect after a lost database connection and replay the original
query. A later transaction-state probe cannot prevent a replayed write from
running in autocommit on the replacement session. A disposable native experiment
reproduced a stale bookmark update overwriting another first-party setter's
committed ID, although the original owner returned an unverified error.

## Decision

Keep the explicit operation, user ownership, existing serialized usermeta format,
per-user row lock, exact reads/postimages and cache invalidation from ADR-0132.
Only this private metadata key's writers change to prepared SQL in its finite
owner. Generic WordPress metadata mutation filters/actions no longer participate
in these bookmark writes; they cannot supply the required in-statement fence.

After idle/autocommit/InnoDB admission, each invocation initializes a fresh random
token in one fixed session-local MySQL variable. Admission reproves idle,
autocommit and the token before attempting its own transaction. Every actual
insert, update and delete includes an exact token predicate in the statement.
Insert uses a conditional `INSERT ... SELECT`; a replacement connection has no
matching variable and therefore cannot replay a persistent write. Actual changed
writes require one affected row and the exact stored postimage.

Owned start, pre-commit, committed completion and rollback retain the existing
transaction-state checks and also require the invocation's token. Session loss
reports an unverified outcome, including when a replayed commit appears successful.
Caller-owned or unknown transactions remain inadmissible. No generic driver,
transaction framework, schema migration, REST or MCP contract change is added.

The token is an execution fence, not authorization. It is neither persisted in
application data nor exposed to clients. The next admitted invocation replaces
the one session variable with a fresh value. WordPress user-meta cache invalidation
remains necessary for existing presentation consumers.

## Limits

Arbitrary third-party SQL, query rewriting and external side effects remain
outside this owner's coordination guarantee. This does not revise the transaction
guarantees of other mutation families; they need their own affected-boundary
evidence. It cannot turn a lost commit acknowledgement into a known outcome.
Profile-settings multi-key completion, cross-client revision checks, full-plugin
and installed acceptance remain separate work.
