# ADR-0084: Current contributor profile inputs

**Status:** Accepted

**Date:** 2026-10-04

**Decision scope:** Canonical profile inputs used by required host course
contributor projection. Extends ADR-0083; producer acceptance remains pending.

## Context

Two native creation scenarios on each pinned MySQL/MariaDB row reproduce stale
biography and image persistence through the actual permission-checked Library
author editor. Both the editor and course actor succeed; exact logical deltas and
cleanup are verified before the desired freshness assertion fails. Omitting
organisers adds the legacy author-61 lookup, but explicit-empty organisers still
reproduce the defect: ordinary contributor normalization also reads the author
before current capture. Removing one earlier lookup would not repair this boundary.

ADR-0083 protects current classification and user-link facts. Its later required
roster join overlays those facts while retaining name, biography and photo inputs
from an ordinary snapshot. The author row is already protected, but its current
presentation inputs are not carried to the consumer. For an unlinked custom first
instructor, those values are copied into the course's legacy override columns.

## Decision

Extend the existing shared current reads, without adding another lock or changing
profile-before-course/item ordering. Capture the complete canonical inputs consumed
by the formatter: `id`, `name`, `slug`, `author_type`, `entity_type`,
`network_user_id`, `bio`, `override_bio`, `photo_id`, `photo_gdrive_id`, `photo_path`
and `override_photo`. Initial import expands its existing known-credit profile
read; owned saves and borrowed creation/update use the existing admission owner.
No CourseService lifecycle rewrite is part of this outcome.

Retain `profile()` as the four-field classification parser used by the sole
registered-person predicate. Add `required_profile()` in the same owner to validate
complete canonical presentation inputs and retain them through borrowed-map
validation. Name/slug are strings. Nullable biography and photo reference strings
retain their historical empty interpretation. Nullable numeric photo/override
fields retain zero; nonnegative integer representations use the existing checked
integer parser. Nonzero override flags retain their existing truthiness. Missing
or malformed required facts fail closed through the existing finite unavailable
error and owned/borrowed rollback boundary.

Required roster consumers overlay only those known canonical author fields before
the existing formatter. They must not replace relationship identity, role, display
name, sort order or explicit flags with author fields. An explicit display name
continues to win. These maps remain immediate transaction-local raw inputs, never
request data, a cache, a serialized grant or an authorization receipt. No profile
lease, provider refresh framework or new runtime mode is introduced.

Keep ordinary public reads, untouched profiles in partial replacements, linked
WordPress/BuddyPress lookups and provider behavior on their existing path. This
repairs the supplied known profiles' database inputs; it does not establish external
provider freshness or physical photo-byte consistency. The hardcoded default
organiser remains separately tracked installation debt, not the repair mechanism.

## Acceptance and limits

Both fixed native creation cases must succeed and persist the newly committed
biography/image on both engines, with stable identity/name and no enrollment. Keep
all 132 retained native cases, exact complete logical deltas, checked actor/editor
ownership and zero HTTP; a fail-closed error is not healthy freshness acceptance.
Synchronize exact query observation only for the deliberately expanded column list,
retaining the schedule and regression assertion.

Pure checks retain classification, role, explicit-flag, current-link and control
coverage. Add complete/malformed/nullable profile parsing, required borrowed-map
validation and stale ordinary-join controls for canonical name/bio/image versus
explicit display overrides. Keep exact import credit comparisons and merge/race
proofs. The new decoder remains inside normal PHPStan/security scope with no
baseline increase; legacy large-service coverage/style debt stays visible.

This decision does not close independent provider or untouched-roster freshness,
attachment/writer coordination, broader update controls, legacy conversion,
maintenance M, installed-plugin/browser acceptance, deployment or public release.
