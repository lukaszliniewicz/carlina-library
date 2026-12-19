# ADR-0008: Capability vocabulary and role templates before assignment

**Status:** Accepted\
**Date:** 2026-08-21\
**Target:** Phase 1, P1-02

## Context

Free Library currently creates no custom WordPress role or capability. Runtime
authorization instead combines the core `manage_options`, `edit_others_posts`,
and `upload_files` capabilities with WordPress authentication, optional host
approval, BuddyPress group authority, resource ownership and grants, and the
external LMS gateway.

Personal, family, publishing, and organization installations need neutral role
templates, but registering those roles before the canonical policy migration
would create a second authorization system. Assigning permissions from an
installation identity or from detected plugins would be worse: branding and
host availability would silently become access decisions during an ordinary
update.

## Decision

Introduce schema version `1` of `Free_Library_Capability_Contract` as a
metadata-only vocabulary. It is passively loaded and has no runtime assignment
authority.

The capability vocabulary is:

- `free_library_manage_installation`
- `free_library_manage_catalogue`
- `free_library_manage_members`
- `free_library_manage_workspaces`
- `free_library_manage_sources`
- `free_library_create_items`
- `free_library_edit_own_items`
- `free_library_edit_others_items`
- `free_library_delete_own_items`
- `free_library_delete_others_items`
- `free_library_publish_items`
- `free_library_view_private_items`
- `free_library_share_items`
- `free_library_moderate`
- `free_library_annotate`
- `free_library_comment`

The contract defines five neutral templates: `administrator`, `manager`,
`editor`, `contributor`, and `member`. They are template keys, not registered
WordPress role slugs. Each expands to an explicit ordered capability set; there
is no hidden inheritance.

The contract also characterizes the existing WordPress, membership,
BuddyPress, and LMS authorities. That map is descriptive only. It never invokes
those authorities, converts their results into capabilities, or authorizes a
request.

No capability or template is registered or assigned during bootstrap,
activation, or upgrade in this increment. Installation identity and integration
detection never select a role or capability. The existing checks remain
authoritative until a later reviewed adoption migration assigns the vocabulary
and each affected policy operation has compatibility evidence.

A future assignment sequence must be additive and reversible:

1. preserve the legacy authority and ship the inert vocabulary;
2. define explicit WordPress role/capability assignment with an idempotent
   version and rollback behavior;
3. preview existing-install adoption without inferring identity or intent;
4. dual-evaluate affected canonical policy operations against the legacy path;
5. move callers one operation family at a time; and
6. retire a legacy check only after neutral and host parity evidence supports
   doing so.

The protected setup transport in Phase 2 owns installation-identity writes.
Phase 1 may build assignment and adoption mechanics, but it may not create an
identity writer as a shortcut around that transport.

## Compatibility invariants

- Existing WordPress roles and effective permissions do not change in this
  increment.
- `author_id` remains WordPress-user ownership; installation identity and
  bibliographic creators grant nothing.
- Host approval, BuddyPress group authority, and LMS gateway v1 retain their
  current precedence and fail-closed behavior.
- A capability is only one future policy factor. It does not by itself bypass
  ownership, audience, token, publication, non-enumerability, or delivery
  checks.
- The contract adds no option, table, route, hook, job, cache, log, public
  payload, host call, role, capability, or user assignment.
- Neutral and organisational installations load the same contract from the same plugin
  artifact.

## Consequences

Policy and setup work can now name permissions consistently without pretending
they are already enforced. Role-template review can happen before migrations
touch real users, and later presets can reference explicit templates instead of
inventing runtime modes.

The immediate cost is deliberate duplication: legacy checks still decide every
request while the new names do nothing. That is cheaper than granting a
beautifully named capability that accidentally outranks the LMS or turns an
organization logo into a superuser.

## Rejected alternatives

- **Register roles on activation now:** callers do not yet share one policy
  boundary, so assignment could create access without consistent enforcement.
- **Map personal or organization identity to a role:** identity is presentation
  and setup state, never a principal or permission source.
- **Infer roles from host, BuddyPress, or LMS detection:** detection is not
  operator intent, readiness, health, membership, or authorization.
- **Reuse only WordPress core capabilities forever:** their meanings are too
  broad for sources, workspaces, publishing, moderation, and private-library
  operations.
- **Let templates inherit dynamically:** explicit expansion is easier to audit,
  migrate, and compare across versions.
