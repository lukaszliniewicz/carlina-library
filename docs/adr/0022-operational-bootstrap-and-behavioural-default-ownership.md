# ADR-0022: Separate operational bootstrap from behavioural defaults

**Status:** Accepted\
**Date:** 2026-08-24\
**Target:** Phase 2 P2-06\
**Clarifies:** ADR-0005\
**Supersedes:** ADR-0018 only for marked-fresh disabled-feature option writes;
all other ADR-0018 decisions remain accepted

## Context

ADR-0018 deliberately retained the established table, term, migration-state,
disabled-feature, and cron writes while it removed page and rewrite mutation
only from unequivocally new installations. P2-06 still needs to decide which of
those remaining writes are operational prerequisites, which are merely a
materialized default, and which become administrator-owned configuration after
initialization.

The current activation and migration paths contain three different concerns:

- storage and migration state needed for the backend to run;
- baseline catalogue vocabulary needed by current readers, authoring, and the
  optional LMS projection adapter; and
- two behavioural feature flags whose missing-value read contract is already
  exactly `false`.

The type vocabulary also has two overlapping historical seed authorities.
`Free_Library_Database::insert_default_terms()` inserts a broad legacy family
only when a taxonomy/slug is absent. `Free_Library_Migration::seed_default_types()`
updates or inserts a smaller rich family and currently overwrites every managed
field of an existing matching row whenever the composed migration runs. Type
terms are editable through existing administrator surfaces, so an ordinary
plugin upgrade cannot safely assume that a matching slug remains system-owned.
Reachable history contains several materially different seed shapes and no
retrospective provenance marker that can distinguish all of them from an
administrator edit.

## Decision

### Operational bootstrap stays outside setup

The following remain operational lifecycle or migration authorities rather
than setup-assistant choices:

- installation-lifecycle provenance;
- canonical and compatibility DDL;
- plugin version and migration-pending state;
- the bounded content-language registry seed; and
- registration of the existing retry/maintenance cron schedules.

Setup presets must not write, confirm, roll back, or display those internal
states as user preferences. Scheduling a dormant provider-maintenance hook does
not infer that a provider is configured, authorized, healthy, or selected.

### Absence is the fresh-install disabled-feature state

For a valid marker-backed installation, activation no longer materializes
`free_library_localization_enabled=false` or
`free_library_variant_player_enabled=false`. Their established readers use an
exact false fallback when the option is absent, and readiness remains a
separate required gate. Absence therefore expresses the same disabled runtime
behavior without manufacturing administrator intent.

The retained legacy activation branch and the pre-1.7 upgrade gate keep their
existing insert-if-absent false writes. This is an additive fresh-install
change, not a normalization or deletion migration for existing sites. A future
administrator may enable or explicitly disable either feature through its
reviewed settings owner or a separately designed setup command; activation does
not become that writer.

### Baseline terms are bootstrap; existing terms are administrator-owned

A lifecycle-proven new storage initialization may create the broad baseline
term family and enrich its overlapping rich type rows to the current seed
shape. This supplies required catalogue and optional LMS vocabulary without
turning type selection into a setup prerequisite.

After initialization, a matching taxonomy/slug does not prove seed ownership.
Generic schema migration and ordinary upgrade paths must preserve existing
term values. A later migration may change an existing term only when it is
versioned separately and its complete managed-field preimage exactly matches a
recorded historical system shape. Ambiguous, partial, customized, missing, or
unreadable state is preserved for explicit review. A newly introduced required
slug likewise needs an explicit versioned migration decision rather than being
smuggled into every schema run.

The retained legacy missing-items-table activation branch remains a documented
compatibility exception until its classification and page behavior can be
retired together. This ADR does not silently change that branch on an organisation or
older standalone reactivation.

Role creation, role assignment, and capability mutation remain outside term
bootstrap and exclusively within their accepted setup/policy boundaries.

## Compatibility and safety invariants

- A normal update of an existing organisation or neutral installation does not delete,
  normalize, or rewrite either feature option.
- Missing feature options and explicitly stored false values remain runtime-
  equivalent, while the configuration inventory can still distinguish them.
- The legacy activation and pre-1.7 upgrade branches retain their established
  disabled-option writes.
- Fresh storage still receives every baseline type and collection-type slug
  currently required by neutral authoring and the LMS adapter.
- Existing type names, archetypes, media types, formats, configuration,
  subsidiary flags, catalogue flags, and allowed roles are not overwritten by
  an undifferentiated schema migration.
- No seed or setup path infers the organisation profile, LMS, BuddyPress, provider, or public-sharing
  intent from optional-host presence.
- Catalogue visibility, page adoption, public presentation, and role
  capabilities retain their existing separately confirmed or revisioned
  owners.

## Implementation sequence

1. Stop the valid marked-fresh activation branch from persisting the two false
   feature flags; characterize exact absence in the package matrix while
   retaining legacy false rows.
2. Split rich type seeding into explicit initialization and preservation
   semantics. Keep fresh initialization complete, make generic existing-site
   migration preservation-only, and characterize retained legacy activation.
3. Add exact-preimage historical enrichment only for a separately reviewed
   compatibility need. Do not guess provenance from a slug, an empty field, or
   a newly written fingerprint.
4. Update the runtime inventory, active architecture/plan, ledger, and packaged
   compatibility evidence with each landed slice.

## Consequences

Fresh installations carry less accidental state, while existing organisation behavior
is preserved. Operational bootstrap remains automatic and boring—the highest
compliment available to bootstrap code. Type configuration stops being treated
as disposable merely because its slug once appeared in a seed array.

Future default-type changes require an explicit migration contract, which is
more work than an unconditional update but makes customization, recovery, and
rollback auditable.

## Rejected alternatives

- **Move DDL, migration flags, or cron into onboarding:** the backend must be
  operational before onboarding can run, and these are not product choices.
- **Persist false because it is harmless:** it collapses “never configured”
  into “administrator selected false” without changing runtime behavior.
- **Treat all type rows with a canonical slug as system-owned:** administrators
  can edit those rows and historical seed shapes are heterogeneous.
- **Write retrospective seed fingerprints and trust them as provenance:** a
  fingerprint written today cannot prove who produced yesterday's value.
- **Update only empty columns:** boolean defaults and legitimate empty values
  cannot distinguish untouched state from an intentional choice.
- **Remove or rewrite the retained legacy activation branch now:** that would
  combine a compatibility migration with fresh-install cleanup and could alter
  normal organisation reactivation behavior.
