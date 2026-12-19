# ADR-0078: Selected read-only YouTube conversion plans

**Status:** Accepted (local implementation and acceptance evidence)

**Date:** 2026-10-03

**Decision scope:** the first portion of M-03's reviewed manifest and bounded
YouTube conversion outcome. ADR-0077 remains the history of the existing global
converter. This decision adds no apply command or retirement authority.

## Context

The existing all-item localization apply also runs other normalization families.
Its clean verification promotes readiness options. Neither entrypoint is a
selected, database read-only asset planning boundary.

## Decision

Use a YouTube-specific read model and explicit CLI command rather than a generic
asset conversion framework. Admit 1–25 unique native positive item IDs and an
explicit current WordPress administrator. Reprove Library edit authority for each
current item; owned, legacy-owned and ambiguous LMS records cannot gain local
authority from administrator status. Optional host integrations are not a
requirement for neutral Library items.

Bound item text and version rows/text before collecting snapshots. Keep opaque
provider IDs byte-exact. Reuse native SQL eligibility and deterministic primary
descending, ID ascending selection; a SQL-eligible noncanonical flag, an
ineligible exact identity or an unrepresentable projection remains a review case.
Preserve existing attachment identity and provider ownership. A missing identity
may propose the established legacy attachment defaults; proposing is not writing.

Return ready, review, missing or denied records. Only ready records contain the
minimal projection/revision preimage, proposed values and HMAC proofs over the
selected item facts and every version field. Keep raw metadata, locators, titles,
signing material and installation URLs out of the artifact. Derive the key only
from existing WordPress authentication secrets; never call the secret-generating
`wp_salt()` path. Missing material refuses planning without creating options.
Bind proofs to this installation;
salt or installation identity changes require replanning. Reread every selected
snapshot and reprove authority before returning. Observed drift is a finite
failure, not a usable partially stale plan.

The CLI creates one exclusive mode-0600 JSON artifact in an existing private
directory outside WordPress, plugin and uploads roots. Refuse existing files,
symlink paths, noncanonical paths and unprovable private permissions. Verify the
created file's identity, permissions, complete bytes and digest. On failure remove
only the exact file created by this attempt. Print the digest and finite state
counts; never print the manifest, provider IDs or local paths. The command cannot
convert assets or promote readiness. POSIX private-file checks are a local CLI
capability requirement, not a new platform support declaration.

## Consequences and remaining gate

The read model performs no DDL, transaction, persistent backfill, option mutation
or provider I/O. The artifact is private review material, not a persisted policy
grant or a journal. The snapshot checks detect observed changes; they do not
freeze later writers or prove a cross-row serializable snapshot.

Bounded apply still requires exact current source/revision and authority reproof,
writer coordination proved in both race orders, restorable preimages, database
receipts, interruption/replay and exact reference/delivery continuity. Design that
next executable slice before registering its writer. Do not reuse the old global
verify as read-only verification. Actual installation asset conversion and active
consumer migration must precede compatibility-field/input retirement. This local
planning slice authorizes none of those operations on a live installation.
