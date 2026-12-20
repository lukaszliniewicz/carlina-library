# Open-source readiness

## Status

Carlina Library is one GPL-2.0-or-later upstream product. Every recorded owner
decision is closed and the authoritative
[readiness inventory](inventory/open-source-readiness.v1.json) records
`release_ready: true`. `npm run audit:open-source` checks the landed contracts;
`npm run audit:open-source-release` confirms that no blocker remains open.
Passing local maintenance does not publish anything: publication is an owner
operation.

## Landed source/release-hygiene contracts

- The distributable carries the project licence with the copyright line,
  the locked component inventory, the reviewed third-party notices and the
  required licence texts. Lock/install-script drift is checked; metadata
  declarations alone do not establish ownership of contributions.
- Source checks cover tracked sensitive-file patterns, dependency inventories,
  workflow permission/pin policy and neutral packaged MCP examples.
- ADR-0024's [documentation boundary](inventory/public-source-boundary.v1.json)
  classifies every tracked documentation surface. Neutral templates describe
  environment and deployment configuration without naming a host.
- The redacting reachable-history/nested-archive scanner is available. Historical
  scans are dated evidence; first publication needs a fresh reviewed source,
  history/artifact scan and fresh-clone rehearsal.
- The security, contribution, conduct and support policies are in
  [SECURITY.md](../SECURITY.md) and [CONTRIBUTING.md](../CONTRIBUTING.md).
- The public release process is in place: `.github/workflows/release.yml` builds
  the tagged ZIP in the public repository and publishes checksums, a CycloneDX
  SBOM and provenance attestations, `.github/dependabot.yml` keeps dependencies
  current, and [docs/RELEASING.md](RELEASING.md) documents the process.

Completed tooling and historical scan counts belong in their receipts/ledger.
The [plan](../IMPLEMENTATION_PLAN.md#step-o-public-release)
tracks implementation and acceptance; this document tracks publication decisions.

## Owner decisions

The owner decided RIGHTS-001, NOTICE-002, GOV-005 and RELEASE-006 on
17 December 2026. RELEASE-006 closed on 19 December 2026, when the release
workflow and its documentation were in place.

| ID | State and evidence |
| --- | --- |
| RIGHTS-001 | Closed. Publication authority is confirmed. [LICENSE](../LICENSE) carries `Copyright (C) 2024-2026 Lukasz Liniewicz` above the GPL-2.0 text, the project stays GPL-2.0-or-later, and contributions are accepted under the same licence. No AI-provenance statement appears in public files. |
| NOTICE-002 | Closed. My licence review of the npm and Composer inventory, the copyleft and attribution duties and the copied Lucide paths is in [the third-party notices](../free-library/THIRD_PARTY_NOTICES.md), with the lock-derived inventory in `free-library/third-party-components.json`. |
| GOV-005 | Closed. [SECURITY.md](../SECURITY.md) uses GitHub private vulnerability reporting. [CONTRIBUTING.md](../CONTRIBUTING.md) records the inbound GPL terms, best-effort support from one maintainer for the latest release, two conduct lines moderated by the maintainer, and that organisation names and logos are compatibility identifiers only, with no trade-mark grant. The product name is Carlina Library. |
| RELEASE-006 | Closed. The public repository is `lukaszliniewicz/carlina-library`, where Library development happens by pull request; operations material lives in a separate private operations repository. The tag-driven [release workflow](../.github/workflows/release.yml) builds the ZIP from a fresh checkout and publishes SHA-256 checksums, a CycloneDX SBOM and provenance attestations; [RELEASING.md](RELEASING.md) documents it, and `.github/dependabot.yml` handles dependency updates. |

Later doc edits must continue to satisfy DOCS-004. No public branch or rewritten
history is created by this page; those stay owner operations.

## Verification boundary

```bash
npm run audit:public-documentation
npm run audit:open-source
npm run audit:history
npm run audit:open-source-release # no open blocker
```

Refresh `npm run inventory:third-party` deliberately after locked dependency or
script changes; it mechanically rewrites generated inventory. Other audits retain
their documented read-only/source-temporary scope. The history scanner bounds
objects, archive entries/expanded bytes/ratios and time, rejects unsafe entries,
redacts matches and cleans its private temporary directory. Fresh-clone and exact
artifact proof remain separate from a working-tree scan.

A confirmed credential requires revocation/rotation before any proposed history
rewrite. Rewriting history and publishing remain explicit owner operations. These
checks authorize neither deployment, migrations nor provider/storage changes.
