# ADR-0064: Frontend Library administration

- Date: 2026-09-20
- Status: Accepted
- Scope: Existing Library configuration and administration

## Decision

Library Management is the user-facing home for existing catalogue management,
maintenance, highlights, operational settings, and the installation assistant.
Installation settings retain the existing WordPress `manage_options` boundary;
content editors retain their existing content permissions. WordPress remains
the authentication, REST, plugin lifecycle, and persistence host.

The plugin no longer registers its wp-admin settings menu, Settings API form,
or admin asset enqueue. Existing settings-page bookmarks redirect to a protected
frontend entry. That entry does not depend on a catalogue page, pretty
permalinks, theme installation, or completion of setup. It creates no page and
does not change the active theme. The normal catalogue management view exposes
the same controls. WordPress's plugin-list Settings link opens this entry.

The Google OAuth callback address remains unchanged to preserve registered
clients. Its existing administrator and nonce checks still apply; completion
returns to frontend management. Signed historical migration/disconnect actions
remain compatibility transports. Their old forms are no longer registered.
Legacy rendering/sanitizer methods remain unhooked for one compatibility window.

## Settings boundary

An administrator-only REST snapshot projects a finite set of existing values,
credential-presence booleans, local readiness, and an opaque keyed revision.
It performs no provider call, migration, repair, token refresh, or token cleanup.
Saves validate an explicit partial change set before writing, preserve omitted
values and blank secret inputs, and reject a stale revision under a bounded
settings lock. Every option write is checked by readback; failure is reported
as failure, with a reload required to establish current state. This is not a
claim of an atomic transaction across legacy WordPress options.

Secret removal is explicit. Changing OAuth credentials clears old local
authorizations before switching credentials, so legacy tokens without client
metadata cannot become authority for another client. Connection, disconnection,
and legacy credential migration are separate explicit operations. Credential
updates, callback completion, disconnects, and explicit migration share the same
zero-wait advisory lock, including the existing provider exchange/revocation.
There is no SQL transaction held during provider I/O; a concurrent settings
command fails busy and may be retried. This preserves callback compatibility
without allowing an in-flight old client to relabel its grant after a change.
Historical callback/disconnect/migration transports enter the same boundary.

Encryption keys are absent from snapshots, localized configuration, ordinary
settings saves, and diagnostic exports. An explicit administrator POST may
reveal the existing key for backup in a private, non-cacheable response. The
frontend confirms that disclosure, keeps it in component memory, and hides it
after one minute or section change. Creation is allowed only when no key exists;
this interface cannot clear, replace, or rotate an existing key.

Setup continues to use its existing revisioned preview/confirmation/apply
contracts. Item types, filters, highlights, and maintenance retain their existing
operation boundaries. This change does not activate Phase 3 services, add a
storage connector, widen deletion authority, or administer unrelated WordPress
plugins, themes, users, or site settings.
