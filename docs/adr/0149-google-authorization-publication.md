# ADR-0149: Google authorization publication ownership

- Date: 2026-10-20
- Status: Accepted
- Scope: Optional Drive/YouTube refresh and the settings ownership in ADR-0064

## Decision

Explicit token refresh shares the existing installation settings advisory key
with credential saves, OAuth callbacks, disconnects and credential migration.
One nonrecursive request handle captures the native database, table, database
name, prefix, blog and physical connection. Acquisition is zero-wait; an
unavailable or busy owner grants no write authority. Provider I/O holds no SQL
transaction. Native acquisition and release are conditional on that captured
session; cleanup never releases a successor session's lock.

The existing 30-second option lease remains an additional admission marker.
Exact serialized-preimage comparison controls takeover and release. An uncertain
marker is retained, and clearing an access-token cache never deletes an active
lease. The advisory scope, rather than the marker's expiry, coordinates the SDK
operation with supported settings commands.

Refresh and callback completion capture fresh private credential, refresh-token,
client-binding and expiry state before the SDK call and reprove it afterward.
Stale success, invalid-grant and transport results cannot publish or clear a
replacement authorization. Refresh success is staged through option-lease
cleanup and a final current-context check before advisory release. An uncertain
option-marker deletion alone does not invalidate an otherwise current result.
Disconnect also reproves its original context after revocation before local
cleanup. Missing client credentials permit local orphan cleanup without a
provider call, under the same settings owner.

Credential mutators receive the original settings handle, or capture the current
one once at entry. They never acquire or adopt another owner midway. Each
WordPress mutation and checked readback must retain that owner; loss stops
further writes and reports failure. Earlier established effects are retained.
Ordinary expiry/status reads do not delete stored authorization.

SDK clients exposed to ordinary service calls contain access tokens only. The
explicit lifecycle retains refresh-token authority, preventing middleware from
starting an implicit refresh outside this scope. A client is rebuilt when its
credential snapshot changes. Private contexts contain secrets and must never
enter jobs, responses, diagnostics or inventories.

## Limits

This is a supported first-party coordination protocol. It does not make legacy
multi-option saves atomic, pre-empt blocked SDK I/O, change transport timeouts,
or fence arbitrary third-party raw SQL and same-session advisory release and
reacquisition. Before/after WordPress call checks cannot make arbitrary hooks
linearizable. After advisory release, later settings changes may invalidate a
previously returned access token. There is no new scheduler, persistent schema,
provider requirement for neutral installations, or deployment authorization.

Focused host fault fixtures and an opt-in disposable native WordPress rehearsal
own behavioral evidence. Actual SDK requests use mocked HTTP in that rehearsal;
they establish no live provider readiness. Package, installed-site and release
acceptance remain separate.
