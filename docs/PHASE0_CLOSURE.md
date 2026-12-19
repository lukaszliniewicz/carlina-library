# Phase 0 closure record

This is a historical engineering record kept for reference. [README.md](../README.md) and
[ARCHITECTURE.md](../ARCHITECTURE.md) describe the plugin as it is now; the
[current plan](../IMPLEMENTATION_PLAN.md#where-things-stand) owns present status.

**State:** Complete locally on 2026-08-21; not deployed\
**Machine-readable record:**
[`inventory/phase0-closure.v1.json`](inventory/phase0-closure.v1.json)

Phase 0 established a safe baseline for changing Free Library. It did not make
the repository public-release-ready, deploy `1.7.19`, migrate production LMS
state, or begin the setup wizard and storage connectors.

## Exit-gate result

| Gate                                               | Result                            | Primary evidence                                                                                            |
| -------------------------------------------------- | --------------------------------- | ----------------------------------------------------------------------------------------------------------- |
| Reproducible host compatibility matrix             | Satisfied locally                 | Policy, optional-integration, route, media, Reader, activity, SEO, LMS, and sibling host contract suites |
| Neutral standalone behavior without optional hosts | Satisfied locally                 | Installation-context, feature-registry, legacy-policy, and optional-integration tests                       |
| Accepted ownership and authorization semantics     | Satisfied                         | ADR-0003, ADR-0004, and ADR-0006                                                                            |
| Protected-route changes are observable             | Satisfied locally                 | Exact REST inventory plus controller, Reader, media, download, and LMS regressions                          |
| Public-release blockers are known                  | Satisfied, release remains closed | Fail-closed open-source inventory and release audit                                                         |
| Static-analysis debt cannot grow silently          | Satisfied locally                 | Zero-warning ESLint, PHPStan lanes, shell/workflow checks, and exact PHPCS count ratchet                    |

ADR-0007 closes the final local documentation gap by separating externally
owned catalogue sources, Library-managed blobs, and policy-gated delivery.
Concrete connectors and storage interfaces remain deliberately deferred.

The PHPCS security ratchet closes at 333 diagnostics: 308
`InterpolatedNotPrepared` and 25 `NotPrepared`, with zero warnings across 21
files. This is not a claim that every finding is harmless. Many are the scanner
being unable to prove a fixed internal table identifier, while prior audits of
the same class of finding also exposed genuine database-failure and partial-
write defects. The exact count prevents new debt or silent baseline drift; the
remaining boundaries stay in the technical-debt register and must be retired
with source and failure-behavior evidence during the affected Phase 1 slices.

## What remains blocked or deferred

These are real obligations, not evidence that Phase 0 characterization failed:

- Hosted CI was not available at closure; local Node/PHP and packaged WordPress
  rows remain the evidence, and a remotely retained exact artifact is a later
  release gate.
- A production-derived fixture requires a separately authorized local dump and
  manual privacy/provenance review. Synthetic fixture mechanics are verified;
  no live dump access is authorized by this record.
- Publication rights, artifact-level notice review, the public/private docs
  split, governance/security contacts, and the retained-release process remain
  the five explicit public-release blockers.
- The original production installation still requires its separately authorized,
  backup-gated LMS state migration and a fresh readiness check. Owned LMS
  projections remain fail closed until then.
- The open technical-debt register remains authoritative. Phase 0 made the debt
  visible and bounded; it did not claim that every legacy write is atomic or
  that every database failure has a final Phase 1 result contract.

## Phase 1 handoff

Phase 1 begins with the canonical operation-based policy service and identity/
capability foundations. It must preserve current host behavior, keep
`author_id` as WordPress-user ownership, and migrate callers behind the policy
boundary one operation at a time. Setup persistence, presets, container work,
and source connectors remain later phases.

The exact current sequence lives only in
[`../IMPLEMENTATION_PLAN.md`](../IMPLEMENTATION_PLAN.md). This record is closure
evidence, not a competing forward plan.
