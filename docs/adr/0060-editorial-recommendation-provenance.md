# ADR-0060: Recommendation provenance and editorial presentation

Status: Accepted for implementation; production rollout is a separate operation.
Date: 2026-09-10

## Decision

Recommendation provenance is independent of resource type, collection membership,
creator attribution, and WordPress-user ownership. Built-in kinds are `community`
and `editorial`. Existing `is_recommendation` records remain community recommendations
unless an authorised operator explicitly changes their kind. A recommended Course
remains a Course; a recommended Book remains a Book. Editorial selection does not
assert a partnership, accreditation, or provider approval.

Use the existing item `extra_data` column for a server-owned, versioned
`recommendation_v1` envelope. Do not add DDL, read-time migrations, or infer editorial
status from an administrator uploader. REST and MCP write typed fields through the
canonical item writer. Direct attempts to forge this reserved envelope are rejected.
Unrelated dynamic-field edits preserve it. Item revisions continue through the
existing writer. Community/editorial conversion is explicit and reversible.

Administrators (`manage_options`) and principals explicitly granted
`free_library_curate_recommendations` may curate editorial selections. This does not
grant restricted-file access or override canonical LMS ownership. Ordinary edit,
nested-write, bulk-metadata, and delete permission paths retain this boundary. No
roles are automatically changed.

## Public presentation and configuration

The existing WordPress Settings API stores a bounded
`free_library_recommendation_settings` option: `enabled` (default false), `label`,
`curator_name` (optional explicit public copy), and `show_note`. This uses the existing
administrator-only settings page. Private installation identity is never exposed
or copied into public curator copy automatically. Public labels use translation
functions and contain no host-organisation branding.

Disabling editorial authoring prevents new selections but does not withdraw,
reclassify, or make existing editorial items unmaintainable. Published content
visibility is controlled separately by the existing item policy.

Public projections expose safe recommendation kind/provider/curator/note fields,
not the server-owned provenance envelope. Editorial presentation suppresses the
personal recommendation reason/avatar/profile container, while keeping actual
bibliographic creators. Resource links retain content-access checks and the
main/ready/primary URL rules; a redacted URL is never rebuilt from a source locator.

React item views, cards, server-rendered pages, activity cards and digest projections
use the same distinction. Editorial external courses do not become delivery-LMS
records or display an empty local curriculum. No provider materials are imported.

## Consequences

Two reusable presets avoid multiplying every resource archetype. Custom arbitrary
recommendation-archetype editors and per-field note translations are not introduced
in this tranche. A provider URL is stored separately from the course destination.
Each installation chooses its public curator wording explicitly. Live content
conversion is a reviewed operation after the new framework has been deployed.

## Amendment, 2026-12-29

A library can do without recommendations (ADR-0221). While they are switched off, no
recommendation is shown or accepted, and the envelope and the flag stay stored as they are.
