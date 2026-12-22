# Static-analysis and verification policy

## Purpose

Checks cover actual production bodies and useful contracts. The
[implementation plan](../IMPLEMENTATION_PLAN.md#where-things-stand)
owns status and order of work; the [review](MAINTENANCE_REVIEW.md) owns the
maintenance phase's finding dispositions. Passing analyzers supplements behavior/native proof and does not
establish provider readiness, deployment or complete WordPress-style compliance.

## Adopted gates

| Surface              | Locked tool / policy                                                                                              | Scope                                                                                                                                                                |
| -------------------- | ----------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| TypeScript           | 6.0.3; strict, indexed access, exact optional properties, unused/return/fallthrough and side-effect-import checks | All source and registered tests. Opaque input remains `unknown` until consumed-field admission.                                                                      |
| ESLint               | Effective 10.13.0, WordPress preset 28.0.0; empty exact manifest                                                  | Zero errors/warnings; new findings cannot be absorbed into a larger baseline.                                                                                        |
| Dependency graph     | dependency-cruiser 18.5.0                                                                                         | Catalogue, setup-consumer and dependency-free display roots; no production cycles in the declared scope.                                                             |
| Unused code          | Knip 6.39.0                                                                                                       | Reviewed framework entries and actual consumers; no blanket directory ignore.                                                                                        |
| Formatting           | Prettier 3.9.9; exact frozen hashes in `.format-policy.json`                                                      | Format changed owned exceptions and remove them from the manifest; never replace a changed unformatted hash.                                                         |
| PHP syntax           | `php -l` / registered PHP contract runner                                                                         | First-party runtime and registered fixtures; syntax is separate from typing and behavior.                                                                            |
| PHPStan              | 2.3.1, WordPress stubs 7.1.0, extension 2.0.4; no baseline; 768 MiB                                               | 381 level-5 paths, 381 level-6 paths; union 381 production files. Generated asset declarations are excluded. Bootstrap/scan symbols alone are not analyzed coverage. |
| WordPress security   | WPCS 3.4.1 / PHPCS 3.13.6 / installer 1.2.1                                                                       | Exact includes-only security manifest; the broader runtime snapshot below has separate scope.                                                                        |
| Full WordPress style | `--standard=WordPress` on owned runtime files                                                                     | Resolve mechanical errors and individually adjudicate intentional native/query/stream findings. No repository-wide fixer mixed with semantic changes.                |
| Dependencies         | Locked production npm/Composer audits and reviewed install-script inventory                                       | Production findings and upstream-constrained development advisories retain distinct applicability.                                                                   |
| Gettext / appearance | Pinned compiler/vendor contracts                                                                                  | POT keys, configured boundaries, deterministic assets/fonts and production bundle budgets.                                                                           |
| Shell / workflows    | ShellCheck 0.11.0 / actionlint 1.7.12                                                                             | Tracked shell and workflow files.                                                                                                                                    |

## Current quality census

Measured on **2026-11-02**: PHP runtime digest `0c9a4cceed5b`
and frontend digest `8ba2d24aa057`. These are dated source
measurements, not debt budgets or a live-site audit. Exact input lists and full
diagnostic reports remain in the private quality-census receipt. The current census is a fresh, complete, hash-checked 272-file WordPress and
selected-security scan. Every file matches the composed repair census; detailed
fixture-only reports remain separate.

| Measurement                             | Result                                                                                                                                                                                        |
| --------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| PHPStan body ownership                  | Both lanes analyzed all 272 first-party runtime bodies on the frozen candidate with zero findings. Neither lane uses an analyzer baseline.               |
| Selected security checks, broader scope | Zero errors/warnings across the same 279 runtime files. This extends the includes-only ratchet; it is not a general vulnerability scan.                                                       |
| Full WordPress standard                 | 90 errors / 1,716 warnings; 26 files have errors and 121 have findings. All 14 fixable findings are reviewed comparison warnings. Full reports retain individually reviewed native findings. |
| Explicit frontend `any`                 | Zero nodes in 388 source TS/TSX files, excluding `__tests__`, `__mocks__`, `*.test.*` and `*.spec.*`. This is a syntax measurement, not proof of complete runtime admission.                  |
| ESLint / compiler                       | The accepted coherent source gate is zero-warning and retains both strict compiler flags.                                                                                                     |

M-04b mechanical runtime normalization is complete locally. The remaining
fresh-query, stream and native-runtime findings have narrow recorded owners and
justifications; they remain visible in the full report. Do not introduce stale
permission caches, blanket suppressions or a new count budget merely to obtain a
clean report. Test-double style is separate from this runtime census.

Opaque extensions remain `unknown`; consumed fields still need accurate types
and admission. An unchecked assertion or broader ambient SDK stub does not
complete a boundary. Further reader/workspace/editor splitting needs an actual
missing owner; already-qualified composers are not reopened by line count.

## Version and compatibility policy

WordPress Scripts 37.0.0 and preset 28.0.0 retain the explicit WordPress Jest
adapter/preset and pinned Jest 30.5.2/jsdom stack. Its consumer-specific exports
and Babel configuration are part of the accepted tooling contract. A new default
test runner does not implicitly migrate the existing test APIs.

The package's Node range is `^22.22.2 || ^24.15.0 || >=26.0.0`; recorded execution
uses Node 24.18.0/npm 11.16.0. Other admitted versions are not thereby verified.
TypeScript 6.0.3 stays inside the locked parser's supported range below 6.1.
Compiler/framework/runtime upgrades need their own compatibility evidence.

The 2026-10-26 constraint refresh retired compatible development fixes. Recorded
upstream constraints still affect js-yaml, KaTeX, selector-parser,
serialize-javascript and smol-toml. Production audit acceptance does not conceal
that development debt. Review applicability and compatible fixes; do not force a
major transitive override or enlarge a warning manifest.

PHP 8.2 is the minimum; both lanes declare `phpVersion: 80200`. WordPress 7.1.3
is the primary packaged target and 6.9.6 a separately labelled historical row.
The [support matrix](SUPPORT_MATRIX.md) owns executed environments and limits.
A newer analysis host does not widen the supported language/API baseline.

## PHPStan

The configurations own exact paths. Every new runtime body joins both lanes;
generated declarations and third-party code retain their explicit exclusions.
Optional-provider declarations must model actual raw observations and constructed
results, including uncertainty. Native rows remain subject to runtime admission.

Use `npm run check:phpstan -- path/to/file.php` and the corresponding
`check:phpstan:strict` command for configured focused probes. Inspect full deltas,
including findings on neighboring unchanged lines. Reuse checked source hashes;
repeat for changed inputs, relevant environment differences or conflicting proof.

The analysis-only `rest_sanitize_boolean()` correction preserves Core's raw input
and boolean return, including mixed-case false strings. Other native/SDK
corrections must be equally factual; no blanket missing-symbol baseline or cast
may substitute for actual producer/consumer proof.

## WordPress Coding Standards

The narrow security ruleset checks nonce verification, validated/sanitized input,
output escaping and prepared SQL/placeholders. It is an **exact count-only security ratchet**,
separate from full `WordPress` style and from a vulnerability audit.
Review raw diagnostics before `npm run check:phpcs:baseline`; both intentional
increases and decreases require review. No increase may absorb a new defect.

Use fixed identifiers, prepared values and bounded admitted sets. A line-specific
annotation may explain a proved native boundary; it must not hide unchecked SQL,
authority, output or file effects. Current deliberate uncached queries often
protect fresh authority, locks or postimages. Their safety matters more than
silencing the cache advisory. Characterize behavior/effects before normalizing a
module and inspect its complete report afterward.

The remaining errors have finite reviewed owners; their counts are measurements,
not a new allowance or suppression:

| Sites | Owner / finding | Retained reason |
| --- | --- | --- |
| 30 | Private SQLite spool (29), Linux producer (1): PDO | Required native SQLite interface under the private spool contract. |
| 25 | EPUB extractor (22), validator (3): property spelling | DOM and ZipArchive expose these exact native property names. |
| 20 | Empty native catches | The exact owner groups and completion limits are recorded below. |
| 7 | Three discovery state/owner pairs (6), plugin entrypoint (1) | Internal state stays beside its opaque owner; the installed plugin entrypoint retains its identity. |
| 4 | Enumerator (2), source analyzer (1), blob streaming (1): loop sizes | Native array counts and byte lengths retain the existing bounded conditions; these are constant-time operations. |
| 2 | Setup page: full-array comparisons | Preserve the existing structural preflight operands and short-circuit admission. |
| 1 | Privacy: exception tag | The truthful Throwable contract conflicts with the exact-name/count sniff. |
| 1 | Fixed child: display_errors | Errors are disabled before bootstrap to protect the finite child protocol. |

The 14 auto-fixable comparison warnings retain existing input semantics: item
input/writer, structure and item-create form flags; Core integer versus wpdb
numeric-string comment ownership; and equivalent option representations that do
not require a rewrite flush. Tightening admission is a behavior change. The type
registry likewise retains its reviewed auxiliary-membership comparison.

The spool keeps its reviewed direct filesystem, checked-fetch and native JSON
operations. These findings grant no broader storage or deletion authority.

The direct/private delivery `close_unexpected_handle` sites retain native `fclose`
for rejected resources. The GNU runner `drain_stream` retains its checked NUL-
position assignment while parsing a bounded changing buffer. These three findings
remain visible under their existing resource and framing contracts.

The 20 retained catch sites have these specific outcomes:

| Sites | Owner | Result / limit |
| --- | --- | --- |
| 1 | Locale catalogue | Null-cache/source fallback remains available. |
| 1 | Installation lifecycle | Exact raw marker readback decides the operation result. |
| 3 | Configuration store (1), secret store (2) | Exact row readback remains separate from the caller's transaction completion. |
| 3 | Source migration | Two marker readbacks and best-effort lock release preserve redacted outcomes. |
| 3 | Private PDF import | Salt fallback, staged compensation and lock release retain their established finite failures. |
| 9 | Registry (3), analysis (1), review (1), application (2), retention (1), cleanup request (1) | Original-driver, idle and committed-postimage qualification remains required before production writers or workers are registered. Local tracking and same-transaction readback do not prove completion. |

Source-secret Base64URL encoding remains required envelope representation with
bounded canonical decoding. Its two obfuscation warnings stay visible. Native
transaction failure qualification is an explicit P3 gate in the inventory; style
and declaration checks do not complete it.

Canonical JSON `encode` and child-protocol `encode_inner` retain native JSON for
exact key/byte order, numeric/UTF-8 behavior, fingerprints, flags and finite
failures. Their alternative-function warnings remain visible; these pure codecs
do not add a WordPress helper dependency.

Reader REST retains its reviewed current-state queries, native stream/resource
operations and failure logging. Media capabilities retain their JSON fallback
and Base64URL signed-token representation. These findings remain visible;
mechanical cleanup preserves the qualified policy and resource owners.

Privacy retains fresh metadata/batch queries and native `unserialize` with object
creation disabled. Its existing `Throwable` contract covers malformed data and
installation error-handler exceptions. The exact-name throw-tag sniff and native
decoding/query findings remain visible; failures retain the generic privacy error.

Installation-marker CAS retains its catch and uses exact raw readback after cache
invalidation to establish the outcome. Native serialization preserves its fixed
WordPress-option representation; decoding disables class restoration and marker
validation rejects non-arrays. Those scoped catch/query/serialization findings
remain visible under the activation-only lifecycle contract.

## React, TypeScript and lifecycle checks

- Preserve zero-warning ESLint. Do not raise a warning budget to make CI green.
- Admit consumed API/SDK values through exact DTOs and finite result states.
  Preserve omission, NULL, false, zero, opaque metadata and native identities.
- Requests, selections, confirmations, drafts, writes and completion callbacks
  belong to their route/item/query/principal/credential owner. Abort alone does
  not prove that an obsolete result cannot commit.
- Retain focus, native selection, iframe and exact listener/resource cleanup.
  Bound fan-out and optional browser-storage failures without hidden replay.
- Use `useNotifications()` for passive messages and asynchronous confirmation or
  prompt. Native `alert`, `confirm` and `prompt` remain retired; missing/busy
  notification providers fail closed.
- Keep source-cycle roots and framework entry exceptions explicit. Do not add
  tests, fixture dependencies or dead workflows to production bundles.

## Verification and checkpoints

| Level                   | Required work                                                                                                                                                                                                                                  |
| ----------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Repair                  | Syntax, affected behavioral/fault cases, full changed-file WPCS/report deltas and actual analyzer scope. Changed policy/transaction/reference/filesystem boundaries get their relevant native proof immediately.                               |
| Coherent tranche        | One aggregate on the final runtime/fixtures/formatting/generated candidate: tests, quality, both PHPStan lanes, security ratchet, shell/workflow, inventory and build. Focused-only checkpoints explicitly leave aggregate acceptance pending. |
| Release / phase closure | Applicable exact-package native/database/browser/integration/upgrade/restore rows on frozen bytes and dependencies. Local closure, installation conversion, promotion and publication remain separate evidence.                                |
| Documentation only      | Focused links/classification, inventory and affected documentation contracts. Reuse unchanged runtime proof; do not rebuild or repeat database rehearsals for prose changes.                                                                   |

Keep verified Git/ledger checkpoints local between coherent outcomes. Batch
pushes around those outcomes: the configured `main` push workflow runs broad CI,
so each mechanical checkpoint need not start it again.

Preflight the exact tools, archive consumers, mounts, service UID/GID and consumed
locked dependencies before expensive setup. Tracked snapshots omit ignored
Composer packages; required real SDK models must load on the target PHP runtime.
Archive byte equality alone does not prove directory/metadata compatibility.
Root-readable storage does not prove that its actual web worker can use it.

Native fixtures prove Core/bootstrap, actual wpdb returns, realistic payloads and
known constructor writes before faults. Diagnose on one owned disposable database
without changing its schema; reused runs remain diagnostic. Final acceptance uses
fresh databases, the frozen candidate and verified owned-resource cleanup.
Expand a protocol only for a material uncovered case or conflicting evidence.
Keep assertions in the fixture and command/hash/status/timing evidence in one
receipt; do not hand-maintain a second case-count acceptance matrix.

Node packaging contracts temporarily create ignored PHP fixtures. Run them before
PHP source-ownership scans on the shared checkout; independent analyzers can run
concurrently. Keep the private receipt mask out of checkouts and preserve modes
when integrating normal Git/ledger checkpoints. Reuse unaffected acceptance when
consumed hashes match; semantic equivalence is not exact-artifact deployment.

`npm run quality` runs its i18n check with the WP-CLI found by `--wp-cli`, else
`FREE_LIBRARY_WP_CLI`, else `IARF_WP_CLI` (the older variable name, still
accepted), else the pinned `wp-cli-2.12.0.phar` under
`$XDG_DATA_HOME/free-library-tools/` or `~/.local/share/free-library-tools/`
(the older `iarf-tools` directory is still read); a shell launcher
is not a substitute. Prepare changed gettext, third-party and
packaging inventories before freezing. The install-script inventory is an audit,
not npm execution policy; clean-install verification uses `--ignore-scripts`
explicitly. Version/script changes require the relevant generated inventory.

Declared coverage, synthetic transport/native-function tests and packaged rows
retain distinct scopes. Provider availability, full-form cross-system atomicity,
physical devices and new public support claims require their own acceptance.
