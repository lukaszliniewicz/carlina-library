# ADR-0018: Make only unequivocally fresh activation minimal

**Status:** Accepted\
**Date:** 2026-08-24\
**Target:** Phase 2 P2-06b\
**Clarifies:** ADR-0010, ADR-0013, and ADR-0017

## Context

Plugin activation currently treats a missing items table as a fresh install,
initializes storage, writes disabled feature defaults, creates and publishes a
Catalogue page containing `[free_library]` under WordPress user ID `1`, writes
`free_library_page_id`, registers rewrites, schedules cron, and flushes rewrite
rules. A missing table is not reliable proof that the plugin has never been
installed: an old, failed, partially restored, or operator-modified installation
can also lack it.

ADR-0017 provides an explicit, actor-bound, separately confirmed catalogue-page
writer with safe recovery and rollback. New installations no longer need an
activation-created page, but changing the activation behavior of existing organisation
or standalone sites would violate the additive update rule. Setup identity,
adoption journal state, and plugin installation provenance are separate
concepts, so neither setup context nor the adoption journal can safely double as
a fresh-install marker.

## Decision

Add a private, non-autoloaded schema-version-one installation lifecycle option.
It records only:

```text
origin = fresh_post_p2_06b
bootstrap_status = initializing | ready
```

The marker is neither installation identity nor authorization state and is
never projected publicly. Only plugin activation may create or advance it.
Ordinary bootstrap, GET, setup status, and `upgrade_check()` never write,
normalize, or repair it.

### Fail-legacy origin classification

Activation reads the lifecycle option before running DDL. A strict valid marker
selects the new fresh-install lifecycle and permits an interrupted
`initializing` bootstrap to resume. A malformed marker selects the legacy path.

When the marker is absent, activation may establish `initializing` only after
bounded probes prove that no prior Library footprint exists. Any of the
following selects the legacy-preserve path:

- another `free_library_%` option;
- a current site- or network-prefixed `free_library_%` table;
- a WordPress page whose content conservatively contains `[free_library]`;
- an ambiguous, malformed, or failed database read; or
- a losing or unverifiable marker insert whose winning value is not strictly
  valid.

The marker is atomically established and exactly reread before storage creation.
This ordering ensures that a process exit after DDL cannot make the next
activation misclassify the partially bootstrapped site and create the legacy
page. A concurrent activation may resume only a strictly valid winning marker.

The classification is deliberately asymmetric. A false legacy classification
retains established behavior; a false fresh classification could suppress
expected page behavior on an existing installation. An installation from which
all Library state was deliberately removed is equivalent to a new install.

### Marked fresh activation

An `initializing` marked install runs the existing storage/table/default-term
and composed migration sequence. Those seed paths remain characterized legacy
ownership and are not refactored here. Successful migration retains the current
version and migration-pending writes. The lifecycle marker advances to `ready`
only after raw database reads verify both exact postconditions; ambiguous
`update_option()` results are not treated as success. A failed or unverifiable
migration or state postcondition leaves `initializing`; a later explicit
activation may idempotently resume the same storage bootstrap. The marker's
direct compare-and-swap invalidates the owned WordPress option caches before
exact raw readback.

A `ready` marker normally skips storage bootstrap. If an exact table probe
proves the items table absent, activation must first compare-and-swap the marker
back to `initializing` before running any recovery DDL. A failed or ambiguous
transition suppresses recovery work. Consequently, a crash after recreating the
table still leaves the next activation in the resumable migration path rather
than falsely skipping it because the table now exists.

For any valid marked fresh lifecycle, activation:

- never creates a WordPress page;
- never writes `free_library_page_id`;
- never supplies `post_author => 1`;
- does not register or flush catalogue rewrites during activation; and
- retains the existing disabled feature-option writes and cron scheduling.

ADR-0017 remains the only setup-owned page operation. Selecting or creating a
page through that protected stage schedules the established deferred rewrite
flush. A manually selected valid page through the retained Settings API also
continues to work.

### Legacy-preserve activation

During initial origin classification, an absent or malformed marker plus any
footprint or uncertainty retains the complete pre-P2-06b activation behavior,
including its current storage check,
pre-1.7 migration-pending gate, page repair/creation, rewrite registration and
flush, disabled feature defaults, and cron schedules. No backfill marker is
written to existing installations. Deactivation and `upgrade_check()` remain
unchanged.

This compatibility branch is not automatically retired when the first fresh
install succeeds. Removing it requires a later explicit contract decision and
evidence across standalone and organisation upgrades.

### Pending no-page experience

A marked fresh installation with no configured page has no catalogue rewrite,
canonical catalogue URL, sitemap surface, or public setup projection. The
protected Settings → Free Library assistant remains the primary setup entry.

The current public asset bootstrap must not reinterpret a missing
`free_library_page_id` as the site root. A later bounded P2-06b slice will make
the no-page bootstrap explicit and may show an administrator-only setup hint on
a manually embedded shortcode. Anonymous output must reveal no lifecycle,
identity, topology, or setup details.

## Compatibility and safety invariants

- Existing and ambiguous installations receive the legacy activation path.
- The lifecycle option is private, non-autoloaded, strict, and independent of
  setup identity and the adoption journal.
- Its first write occurs before DDL and only during explicit activation.
- Activation assigns no role or capability. Role-template adoption remains a
  separately confirmed P2-05 stage.
- Default visibility is not changed. Feature flags and taxonomy/type seeds stay
  in their current compatibility paths until their ownership receives a
  separate decision.
- Marked fresh activation never creates a page or uses user ID `1`.
- Existing page settings, host, LMS, BuddyPress, provider, MCP, upgrade, cron,
  and deactivation contracts remain unchanged.
- Database uncertainty during absent-marker origin classification selects
  legacy behavior and never creates or repairs the marker from a read path.
  Once a valid marker exists, uncertain probes/transitions retain that marker
  and suppress the attempted recovery or promotion.

## Implementation sequence

1. **P2-06b.1 — lifecycle and activation:** land the strict marker boundary,
   fail-legacy footprint probes, resumable storage bootstrap, and marked-fresh
   no-page branch with legacy characterization.
2. **P2-06b.2 — pending-page bootstrap/UX:** prevent no-page shortcode/runtime
   bootstrap from treating `/` as the catalogue and guide only authorized
   administrators to protected setup.
3. **P2-06b.3 — packaged evidence:** make fresh package rows prove pending
   no-page setup and add a legacy-footprint reactivation row before widening any
   installation claim.

## Consequences

New installations can enter the explicit setup flow without publishing a page
under an arbitrary account. The compatibility branch is intentionally retained,
so this adds lifecycle code and tests rather than deleting the old path. The
classification probes execute only during activation and bias toward preserving
legacy behavior.

## Rejected alternatives

- **Missing items table means fresh:** failed and restored old installs can lack
  that table.
- **Missing version or setup context means fresh:** both have historical
  absence/normalization semantics and would misclassify old sites.
- **Backfill every existing site:** a write-on-upgrade provenance claim cannot
  prove how the installation originated.
- **Remove all activation defaults and seeds now:** role writes do not exist,
  visibility is already default-read-through, and term/type seeds remain coupled
  to the documented DDL ownership overlap.
- **Reuse the setup context or adoption journal:** installation provenance is
  neither identity nor an operator adoption operation.
- **Delete the legacy page path immediately:** normal plugin updates must not
  silently change established organisation or standalone activation behavior.
