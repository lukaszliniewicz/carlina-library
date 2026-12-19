# ADR-0023: Finalize a proved setup adoption explicitly

**Status:** Accepted\
**Date:** 2026-08-24\
**Target:** Phase 2 P2-05\
**Clarifies:** ADR-0013 through ADR-0017 and ADR-0020

## Context

The adoption saga can preview, separately confirm, apply, verify, resume, and
safely compensate its visibility, catalogue-page, and role-capability stages.
It can also archive one uniquely proved drift condition. A healthy successful
or fully compensated operation, however, remains the journal's single active
operation in `awaiting_next_step`. No command converts that evidence into the
already supported redacted `verified` or `rolled_back` terminal summary.

This prevents another adoption preview even after the administrator has
finished the represented work. Automatically closing after the last executor
would be incorrect: an administrator may still want the bounded rollback
window, and command-version-one or -two operations may still be eligible for a
later role-capability stage. Completion must therefore be explicit, while its
outcome and all postconditions remain server-derived.

Installation identity remains owned by ADR-0010's separate protected state
writer. Its planned step in an adoption record is descriptive; the saga must
not invent an executor or rewrite legacy journals merely to make finalization
possible.

## Decision

### One protected, explicit finalization command

Add `installation_adoption.finalize` command version 1 at
`POST /setup/adoption/finalize`. Its exact payload contains only:

```text
command
command_version
expected_journal_revision
expected_operation_revision
operation_id
plan_fingerprint
```

The client cannot submit a terminal status, reason, setup facts, option value,
page choice, role, capability, target, or preimage. The existing
`manage_options` and single-site boundaries apply. As with drift archival, any
current setup administrator may finalize after the server proves the exact
operation; page and role execution retain their stricter actor checks.

Finalization changes no setup, visibility, page, role, capability, provider,
or public state. It deliberately surrenders the journal's future rollback
authority, so the assistant must obtain an asynchronous local confirmation
before sending the command. It does not issue a second server-side one-time
token: the capability-protected POST, exact operation bindings, post-lock
proof, and byte-exact compare-and-swap are the command boundary, while no
external target mutation follows it. Native `confirm`, `alert`, and `prompt`
remain forbidden.

Finalization is never automatic and never runs from GET/status, activation,
upgrade, setup-state replacement, preset preview, or an executor. A successful
operation may remain active indefinitely until an administrator explicitly
closes it.

### Lock, proof, and terminal transition

The service acquires the same zero-wait per-operation database advisory lock
before its authoritative journal or postcondition reads and holds it through
the terminal journal transition. It rereads and matches every payload binding,
then derives exactly one outcome: `verified` or `rolled_back`.

The journal exposes a dedicated finalization method rather than a general
caller-selected terminal writer. In one raw byte-exact compare-and-swap it:

- increments the journal and operation revisions;
- removes the active operation;
- appends the existing eight-field redacted summary with the server-derived
  status and the operation's already validated reason codes; and
- retains only the newest twenty summaries.

Ambiguous SQL success is accepted only after raw byte-identical readback of the
intended complete journal. A valid competing state is a revision conflict;
missing, malformed, unreadable, overflowed, or ambiguously persisted state is
unavailable. Drift archival remains a separate method and result contract.

### Finite eligible states

The finalizer accepts only stable state and exact current postconditions:

- A command-version-one configured organisational `preserve_current` operation may finish
  `verified` directly from its exact zero-step `previewed` state. Its preset,
  empty step list, two existing reason codes, setup precondition and target,
  and untouched visibility preimages must all still match.
- A normal command-version-one operation cannot finish `verified`, because its
  role and page steps remain planned. It may finish `rolled_back` after the
  visibility rollback is recorded complete and the exact preimages are present;
  this honestly closes only a fully compensated attempt.
- Command version 2 cannot finish `verified`, because role adoption remains
  planned. It may finish `rolled_back` only after every page effect that
  required compensation and the visibility effect are safely compensated in
  page-before-visibility order. A verified no-write page choice may remain
  verified when it introduced nothing to compensate.
- Command version 3 may finish `verified` only when visibility, role capability,
  and every other represented mutation step are verified at their exact
  targets. A page stage may be absent only when the plan has no page step. It may
  finish `rolled_back` only when every effect introduced by the represented
  stages has been safely compensated in page, role, then visibility order.
  A missing optional page stage is allowed; an unprepared role stage is not.

For every version, the protected setup revision and allowlisted current setup
facts must still equal both the recorded precondition and the plan target.
This proves that ADR-0010 identity configuration was already settled before
the preview; it does not mark or execute the descriptive identity step.

The page boundary gains a read-only applied-state proof that verifies the
selected option and exact recorded page/provenance postcondition without
requiring rollback authority. The role boundary gains semantically named
read-only verified and compensated proofs over every selected capability. A
provider error, third state, target drift, missing/replaced role, missing or
changed page, non-unique provenance, partial compensation, pending confirmation,
pending/failed executor state, or stale binding leaves the active journal bytes
unchanged and returns a finite conflict or unavailable result.

### Protected response and assistant behavior

The successful response reuses the existing terminal summary fields and adds
only `active_operation: null`, the resulting journal revision, schema version,
and finalization command version. It exposes no preimage, actor, raw setup
identity, page provenance, capability state, or secret.

The assistant validates that response strictly and offers either “Complete
adoption” or “Close rolled-back adoption” only for locally recognizable stable
states. The server remains authoritative: a visible button is not a readiness
claim. After local asynchronous confirmation and successful finalization, the
assistant clears operation-bound review/confirmation/recovery state, reloads
protected status, and renders the existing terminal record. A rejected proof
keeps the active operation and its matching local review intact.

## Compatibility and safety invariants

- Existing schema-v1 command-version-one, -two, and -three active operations
  and terminal summaries remain byte-valid and are never normalized by reads.
- Finalization cannot write setup state, visibility options, pages, roles,
  capabilities, rewrites, public copy, providers, storage, host, LMS,
  BuddyPress, or MCP data.
- Organisational preserve-current can close only after exact no-change proof; optional
  host presence never selects or completes it.
- No external drift is overwritten or converted into success.
- A failed, busy, stale, malformed, uncertain, or ineligible finalization
  retains the byte-identical active journal and every safe resume/rollback path.
- A completed terminal summary is redacted and bounded by the existing journal
  retention contract; its private-retention policy remains P2-07 work.

## Implementation sequence

1. Add the page/role proof helpers, service eligibility/proof, dedicated journal
   terminal CAS, and protected REST route with full v1/v2/v3 and failure tests.
2. Add strict TypeScript command/result validation and the asynchronously
   confirmed assistant controls.
3. Run focused setup, aggregate quality/build, inventory, and exact packaged
   compatibility gates before closing P2-05.

## Consequences

The adoption journal finally has a deliberate successful end: administrators
can retain rollback while reviewing an applied setup, close it when satisfied,
and then re-run setup later. The command does not pretend that every future
domain is implemented, and it does not make finalization an accidental side
effect of the last currently known stage.

## Rejected alternatives

- **Finalize automatically after role or page apply:** this would erase the
  explicit rollback window and make the current stage order define product
  completeness forever.
- **Let the client choose `verified` or `rolled_back`:** journal state and
  server-side postconditions are the only authorities for that outcome.
- **Reuse drift archival:** a healthy completion is not drift, carries different
  reasons, and must not weaken the conservative drift proof.
- **Require every descriptive step row to be `verified`:** installation identity
  has a separate writer and deliberately has no saga executor.
- **Mark ordinary v1/v2 apply as verified terminal success:** both command
  versions still carry honestly planned stages, so `verified` would overstate
  what the operation completed. They may close only after full compensation.
- **Discard the active row from GET or after a timeout:** durable rollback and
  recovery authority must never expire through passive reads.
