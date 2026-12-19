# Phase 1 closure record

This is a historical engineering record kept for reference. [README.md](../README.md) and
[ARCHITECTURE.md](../ARCHITECTURE.md) describe the plugin as it is now; the
[current plan](../IMPLEMENTATION_PLAN.md#where-things-stand) owns present status.

**State:** Complete locally on 2026-08-22; not deployed\
**Machine-readable record:**
[`inventory/phase1-closure.v1.json`](inventory/phase1-closure.v1.json)

Phase 1 established the neutral identity/capability vocabulary, canonical item
read and delivery policy, and optional-host/LMS compatibility boundaries needed
before setup becomes writable. It did not add a setup writer, assign
capabilities, change `author_id`, deploy `1.7.19`, apply the original production
migration, or make the repository public-release-ready.

## Exit-gate result

| Gate                                                                           | Result            | Primary evidence                                                        |
| ------------------------------------------------------------------------------ | ----------------- | ----------------------------------------------------------------------- |
| One artifact passes neutral and host compatibility rows                        | Satisfied locally | Opt-in packaged-installation matrix plus host gateway contracts      |
| `author_id` remains WordPress-user ownership                                   | Satisfied         | ADR-0003, installation-context and adoption-planner contracts           |
| Installation identity, bibliographic creators, and permissions remain separate | Satisfied         | ADR-0001/0008 and creator-presentation ownership tests                  |
| Public and protected delivery uses canonical policy                            | Satisfied locally | Item, Reader, upload, media-capability, cover, and MCP/REST regressions |
| Optional hosts and LMS authorities are bounded and fail closed                 | Satisfied locally | Passive adapter matrices and projection/authoring gateway v1 contracts  |
| Existing installs remain additive                                              | Satisfied locally | Inert adoption preview and packaged migration rehearsals                |

The packaged matrix installs one checksum-identical Free Library ZIP into fresh
neutral and host-gateway fixture rows. The host row packages the two exact
gateway files from the host's committed HEAD with source hashes and minimal
deterministic dependencies. This proves compatibility with those gateway
contracts; it is deliberately not a full host activation, production
readiness check, support declaration, or deployment.

The versioned closure inventory keeps sibling-repository evidence separate from
the self-contained exit-gate paths. A standalone checkout therefore remains
valid; when the sibling checkout is present, the contract verifies that the
recorded host commit contains each named compatibility test.

## Scope reconciliation

P1-05 is closed as the optional-integration, external-authority, and
compatibility-adapter boundary. Its old “command bridge” wording did not create
a hidden requirement to build an application-command platform during Phase 1.
The existing MCP remains a compatibility dispatcher through the same REST
routes and policy decisions. Typed commands, WordPress Abilities, command audit
metadata, and the MCP refactor remain Phase 8 work under ADR-0004 and ADR-0009.

Likewise, characterization does not make post-commit activity/provider work
atomic. Durable outboxes, retries, source scans, and cleanup reconciliation
belong to Phase 3. Native workspaces, modern share links, creator relationship
migration, and collaborative mutation semantics belong to Phase 5. These are
explicitly carried constraints, not unfinished Phase 1 promises.

## What remains blocked or deferred

- Phase 2 owns the capability-protected, revisioned setup-state writer,
  presets, existing-install adoption, public identity/copy projection, privacy
  export/erasure, and open-source release baseline.
- Phase 3 owns selectable local and authenticated Nextcloud WebDAV roots,
  scanning/import jobs, reconciliation, and durable optional-host/provider
  cleanup. Writable WebDAV and separately confirmed remote trash remain Phase 6.
- The original production installation still needs its separately authorized, backup-gated
  LMS migration and a fresh readiness check. Local contracts do not authorize
  or substitute for that operation.
- Publication rights, notices, public/private documentation split, governance,
  and retained-release process remain the five fail-closed public-release
  blockers.
- The one-artifact fixture is not a full host/BuddyPress/theme deployment
  test. Existing focused cross-repository contracts and a separately authorized
  development/production verification remain necessary when releasing.

## Phase 2 handoff

The first safe Phase 2 slice is a protected, revisioned setup-state boundary for
the existing installation context. It must be idempotent, use real optimistic
concurrency, remain absent from public runtime/SEO/MCP payloads, and infer
nothing from optional-host presence. The wizard, presets, role/capability
assignment, public copy, and activation changes follow through their explicit
work items rather than entering that first writer accidentally.

The exact forward sequence remains in
[`../IMPLEMENTATION_PLAN.md`](../IMPLEMENTATION_PLAN.md). This record is closure
evidence, not a competing implementation plan.
