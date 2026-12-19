# ADR-0003: Policy vocabulary and legacy field mapping

**Status:** Accepted\
**Date:** 2026-08-12\
**Target:** Phase 0, P0-01

## Context

The current implementation uses `user`, `author`, `owner`, `group`,
`visibility`, `share`, and `access` for several different concepts. Some names
are historical database fields rather than reliable descriptions of their
meaning. In particular, `items.author_id` is the WordPress user who owns a
catalogue record, while bibliographic creators live in the separate `authors`
table.

The planned personal, circle, publisher, organization, and organisation installation
presets need neutral language. Renaming fields before freezing their meanings
would risk changing ownership, sharing, BuddyPress, host attribution, and LMS
semantics during an ordinary plugin update.

## Decision

Use the following vocabulary in new architecture, policy contracts, inventory,
and setup work. Existing fields and APIs remain unchanged until an explicit
migration is accepted and rehearsed.

### Principal

A principal is the actor for a policy decision.

- `anonymous` means no authenticated WordPress user.
- `wp_user` means the current WordPress user ID. Host approval and WordPress
  capabilities are attributes of this principal, not separate identities.
- `service` means a narrowly authenticated automation caller acting through an
  explicit server-side contract. An MCP Application Password authenticates a
  WordPress principal; it does not create a new owner.

### Installation identity

Installation identity describes who operates or presents the installation. Its
kind is `personal` or `organization`. It is branding and setup state, never a
resource owner, bibliographic creator, WordPress principal, or authorization
shortcut.

### Owner

An owner is the WordPress principal recorded in a legacy ownership field.

- `items.author_id` is the owner/submitter of an item record.
- `collections.author_id` is the owner of a collection.
- `item_versions.author_id` is the principal associated with a stored version.

The `author_id` column name is retained for compatibility. New code and
documentation must not describe it as bibliographic authorship.

### Bibliographic creator

A bibliographic creator is an `authors` row linked to an item through
`item_author_relationships`. `authors.network_user_id` optionally associates a
creator record with a host user for attribution and discovery. It does
not grant ownership, editing rights, LMS access, or membership.

### Workspace and BuddyPress group

A workspace is the future neutral collaboration and policy boundary. A
BuddyPress group is an optional adapter for a workspace. Existing
`collections.bp_group_id`, group membership, and group administrator/moderator
checks retain their current meaning; they are not migrated or generalized in
Phase 0.

### Audience, visibility, and discoverability

An audience describes which principals may perform an operation on a resource.
Discoverability describes whether a resource may appear in catalogue, search,
feed, sitemap, or activity surfaces. Existing inputs—including row visibility,
access level, unlisted state, global catalogue/access options, ownership,
approval, grants, tokens, groups, and LMS publication policy—remain legacy
policy factors rather than one canonical field.

`public` must not be assumed to mean indexable, downloadable, editable, or
publishable. Each of those is a separate operation.

### Grant and credential

- A direct grant is a `shared_access` row connecting a WordPress user to an item
  or collection.
- A share token is a revocable bearer credential for a narrowly scoped resource
  audience. Raw tokens must not appear in diagnostics, logs, policy results, or
  cache keys.
- A media capability is a short-lived, operation-bound delivery credential. It
  is not a share token or persistent grant.
- An Application Password authenticates MCP/REST access as a WordPress user. It
  does not grant a Library operation by itself.

### LMS working copy and published projection

An LMS working copy is managed by LMS editing and revision policy. A published
projection is the immutable public/member snapshot exposed by the LMS
publication service. Existing LMS policy and publication services remain the
authority for both. A projected Library item must not fall through to generic
Library ownership or sharing merely because it has an `author_id`.

## Legacy mapping

| Legacy surface                   | Canonical meaning                              | Not equivalent to                                      |
| -------------------------------- | ---------------------------------------------- | ------------------------------------------------------ |
| `items.author_id`                | WordPress owner/submitter principal            | Bibliographic creator or installation identity         |
| `collections.author_id`          | WordPress collection-owner principal           | Organization identity                                  |
| `authors`                        | Bibliographic creator records                  | WordPress accounts or policy principals                |
| `authors.network_user_id`        | Optional attribution/discovery link            | Ownership, membership, approval, or LMS access         |
| `collections.bp_group_id`        | Optional BuddyPress group binding              | A portable workspace identifier                        |
| `shared_access`                  | Direct WordPress-user grant                    | Ownership or public visibility                         |
| `sharing_token`                  | Resource bearer credential                     | Login, media capability, or publication state          |
| item `visibility`/`access_level` | Inputs to current item access policy           | A complete audience or discoverability decision        |
| `is_unlisted`/catalogue options  | Inputs to current catalogue/indexability logic | Content-read or download permission                    |
| LMS projection markers           | External LMS ownership/publication context     | Ordinary Library items that happen to reference a user |

## Compatibility invariants

- No database field, option, route, response key, user meta, token, group ID, or
  LMS marker is renamed or rewritten by this decision.
- Existing WordPress, host, BuddyPress, LMS, reader, media, and MCP
  checks remain authoritative.
- Installation identity is never inferred from a resource owner, creator,
  installed plugin, domain, or currently detected integration.
- New UI labels may use the neutral vocabulary only after their legacy payload
  mappings are explicit and tested.

## Consequences

New APIs and documentation can use precise neutral terms without pretending the
legacy schema already implements the future model. Some awkward names remain in
source until expand/migrate/contract work is safe. That duplication is cheaper
than a clever migration that quietly turns authors into owners or groups into
tenants—the sort of cleverness that tends to end in archaeology.

## Rejected alternatives

- **Rename `author_id` now:** it would touch ownership, queries, tests, activity,
  sharing, and LMS projections before the policy harness is complete.
- **Treat a bibliographic author as an account:** many creators have no local or
  host account, and attribution must not grant access.
- **Use installation identity as a tenant owner:** the current plugin is not a
  tenant-isolated data model, and branding must not become authorization.
- **Define `public` as one universal boolean:** catalogue discovery, content
  reading, downloading, indexing, and publication already have different rules.
