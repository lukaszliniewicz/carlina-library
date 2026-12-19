# Runtime-state inventory

`runtime-state.v1.json` is the machine-searchable Phase 0 inventory of
existing Free Library runtime state. `non-database-side-effects.v1.json` is
the companion inventory of provider and filesystem mutation boundaries,
commit points, compensation, and residual repair posture. Both are
descriptive only: neither is a settings export, migration input, queue, or
browser payload.

`phase0-closure.v1.json` is the machine-checkable closure record for the ten
Phase 0 work items, six exit-gate criteria, and four explicitly carried
external/operator constraints. It is evidence, not a claim that the repository
is public-release-ready. A separately verified production deployment does not
widen that claim or automatically approve a later candidate or public release.

`phase1-closure.v1.json` records the eight Phase 1 work items, the one-artifact
neutral/committed-gateway matrix and other exit criteria, the canonical policy
and optional-authority ownership boundaries, and work explicitly carried into
Phases 2, 3, 5, and 8. It likewise means complete locally—not deployed, not a
full host activation, and not public-release approval.

`eslint-baseline.v1.json` is a different kind of Phase 0 inventory: an exact,
count-only ratchet for the intentionally retained JavaScript/TypeScript warning
set. It contains relative file names and rule/error/warning counts only—never
diagnostic messages, source excerpts, or user data. `npm run lint` rejects both
increases and unreviewed decreases; use `npm run lint:baseline` only after a
deliberate cleanup.

`open-source-readiness.v1.json` is the finite public-release decision ledger.
Its `release_ready` value must agree with the open/closed state of every blocker;
a closed blocker retains concrete closure evidence instead of disappearing.
`public-source-boundary.v1.json` implements ADR-0024's documentation projection:
every tracked Markdown, PowerShell, and public-template surface matches exactly
one public, private, historical, runtime, template, or mixed rule. It records
paths and policy relationships only—never the private content itself. The
documentation audit also rejects public links into excluded records and scans
public source/runtime/template content with redacted failures. Adding or moving
one of those surfaces therefore requires an intentional inventory update.

The inventory deliberately records source paths and stable symbol anchors
rather than line numbers. It contains no configured values, credentials,
tokens, installation identity values, annotation content, or provider paths.

Run `npm run test:phase0-contract-inventory` after changing an option, table
map, user-meta key, REST controller, scheduled hook, capability check, source
type, or localized runtime configuration projection. The test scans direct
literal WordPress option calls and compares the inventory with the PHP
configuration contract.

The display-profile projection records the public WordPress-home identity and
effective storage policy separately from ecosystem appearance. Browser storage
contains only the versioned Library display choice; its owner and environment
adapter are inventoried without configured values or document data.

Some option names are constructed through constants or a normalized provider
service. Those explicit dynamic families are documented under
`scope.option_literal_scan.excluded_dynamic_option_families`; they remain
listed in both the configuration contract and inventory. Do not broaden the
scanner to guess at arbitrary dynamic names—the result should be a reviewable
exception, not an impressive-looking hallucination.

The additive REST ownership expansion remains schema v1 because it records
compatible static metadata only. The contract compares every owned route and
the exact `rest_api_init` registrations that load its controller; the MCP route
family remains separately deferred. Route records preserve exact
method declarations (including the Uploads `GET, HEAD` token) and permission-
callback names. In particular, `__return_true` records only the route-level
callback and does not describe an access policy.

The runtime-state file records 111 scoped first-party runtime-hook
registrations (63 actions, 46 filters, one activation hook, and one
deactivation hook), with
five explicit dynamic-expression exceptions. The JSON is authoritative; these
counts summarise it at the time of writing. The upload processing-memory filter is registered only for its WordPress memory request and removed in `finally`; its lexical record is not a persistent bootstrap hook. It also characterizes current type-
configuration/dynamic-field ownership and migration/lifecycle authority. The
latter contains 39 source-checked records, eleven WP-CLI command surfaces, both
DDL builders, nine explicit conflict/containment notes, and current
write/destructive gates. The Google credential record distinguishes zero-write
non-candidates from serialized, ordered, post-read-verified migration and
fail-closed token cleanup. The shared-access record distinguishes deterministic
grant deduplication, verified staged uniqueness, and one-statement promotion
from a nonexistent cross-DML/DDL transaction. The cover record distinguishes
default local copy/reference/queue work from separately authorized provider
deletion and records a genuinely zero-write dry run. The migration runner record also distinguishes failures that can be
propagated (a non-true canonical result or a stage `Throwable`) from silent
legacy `dbDelta()`/void-helper outcomes that require a real database verification
pass. The reading-workspace records distinguish read-only preflight/verify from
the explicit `--yes`, bounded, stale-safe schema/sort-key apply path. These
records are not instructions: the contract test parses source but never loads
WordPress, runs a migration, contacts a provider, or scans storage.

The side-effect inventory classifies the reviewed mutation paths.
It records the shared, bounded Google Drive cleanup journal used before
canonical reference replacements, its all-reference audit and strict provider
success gate, and the narrow residual interval between a provider assigning a
new object ID and the application durably journalling it. It also keeps open or
best-effort paths visible rather than laundering them into a general rollback
claim. Cover-derivative processing now retains ambiguous files and terminal
repair jobs behind item/queue serialization and exact post-reads. Auxiliary
Drive cover/photo routes now journal provider-qualified Drive and generated OG
attachment ownership before returning their legacy response, with immediate
compensation on journal failure and reference-audited retirement after a
24-hour claim window. Temporary previews, legacy operator migrations, and
local/attachment cleanup retain their own weaker or operator-gated contracts. Update
this inventory and its source-derived test in the same change whenever a listed
path's ordering, ownership, or durability changes.
