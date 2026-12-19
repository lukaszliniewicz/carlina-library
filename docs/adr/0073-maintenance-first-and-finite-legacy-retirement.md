# ADR-0073: Maintenance first and finite legacy retirement

**Status:** Accepted

**Date:** 2026-10-02

**Decision scope:** remaining implementation order, quality and compatibility retirement

## Context

The full-feature roadmap has useful foundations but repeated product interruptions
have left old saves, read projections, frontend coordination and documentation
with uneven guarantees. Passing scoped analyzers does not prove the entire product
is typed or normalized. The maintainer requests a completed maintenance phase
before further feature expansion, including conversion of assets still using
legacy workflows, while there is one current operator.

## Decision

Maintenance M is the first remaining executable phase in the sole implementation
plan. Keep historical P0–P8 identities and completion evidence. Repair current
privacy/data-integrity defects first; complete legacy conversion, decomposition,
static/type work, neutrality, documentation and representative runtime acceptance
before resuming new feature tranches or composing dormant workers.

Review and baseline mapping alone do not complete M. Resolve or retire the active
debt in its scoped work items. An explicit later product decision may alter that
gate; incidental feature work does not bypass it. Credible urgent correctness or
security repairs may occur during M and are recorded under it.

Keep one WordPress product and migration stream. The organisation profile remains a configuration and
optional adapter family. Deployment topology and product preset remain independent.
Do not replace the backend/framework, introduce mode flags, or generalize dormant
provider infrastructure as a maintenance shortcut.

Use expand → migrate → contract with a finite family-specific cutover. The sole
operator permits shorter coordinated transitions, not discarded identity or
recovery guarantees. Inspect existing assets and consumers, preserve preimages,
convert through bounded revision-safe maintenance, verify count/identity/bytes,
policy and references, then remove obsolete readers/writers and update inventories
and contracts. Stable external routes can forward to canonical commands; they
need not preserve duplicate implementations. No indefinite alias support by default.

Unreachable historical helper definitions may be removed after current caller,
inventory and supported-upgrade evidence is reconciled. Do not invoke their unsafe
bulk logic to convert active assets. Current archives, optional adapters and
unresolved bibliographic credits are not legacy merely because their names are old.

Use newest compatible pinned analyzers and a current stable WordPress primary
test row. Retain separately labeled historical compatibility rows. Repair new
diagnostics; do not broaden ignore/count baselines or declare full coverage from
scoped lanes. Coding-style normalization follows behavior characterization in
owned modules rather than one unreviewable repository-wide rewrite.

## Consequences and limits

Feature delivery pauses while substantial existing maintenance is completed.
The first tranche may close bounded repairs without claiming M complete.
Public release still has separate rights/notices/governance/history decisions;
local source verification does not close them or authorize publication.

This decision changes current prioritization and defines retirement acceptance.
It does not rewrite earlier ADRs, authorize live/provider deletion, remove active
compatibility before proof, or deploy a locally verified artifact. Source/fixture
implementation, actual asset conversion, integration readiness and deployment
remain separately recorded evidence.
