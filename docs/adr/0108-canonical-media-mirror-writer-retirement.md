# ADR-0108: Canonical media mirror writer retirement

**Status:** Accepted (source contract; verification belongs in the ledger)

**Date:** 2026-10-07

**Supersedes:** ADR-0077's ordinary-save and LMS non-null mirror writes.
ADR-0107's explicit selected conversion and historical recovery remain.

## Decision

Ordinary saves and owned LMS publication no longer project a canonical source
back into `items.youtube_id`. New items rely on the null schema default. Before
clearing a non-null legacy field or changing that item's media, current SQL facts
must prove either that the field is not a valid legacy identity or that its exact
binary identity already has an eligible canonical YouTube version. Literal
source type, ready status and main/dub role must also be canonical. Missing,
ineligible, noncanonical, drifting or uncertain facts refuse; do not synthesize a
version in a normal save or widen owner authority.

A small shared admission/readback owner supplies facts, not policy or transaction
ownership. Ordinary saves retain their storage lock and clear an admitted alias
in their required primary metadata update, proving exact null readback before
media changes. Failures preserve their existing partial-completion semantics.
Private PDF-cover saves preserve unrelated fields. Subtitle scheduling compares
canonical media before and after persistence and retains explicit triggers.

Owned LMS upserts and removed-item archival admit the existing identity before
their own metadata write, clear the field and prove exact null readback before
canonical media is rewritten or retired. Existing publication authority and the
publisher's transaction remain; failures leave rollback to that caller. Linked
catalogue items remain outside owned mutation. No provider or filesystem effects,
new lock mechanism, automatic backfill or schema change are introduced.

Explicit v1 inverse remains a recovery exception under ADR-0107; it is not an
active mirror writer. SQL compatibility storage cannot be removed until recovery,
supported upgrades and finite installed conversion are separately resolved.

## Remaining gates

Prove normal/deletion/source-switch behavior, fault containment, transaction
ownership, both conversion race orders and historical publication on both native
engines. Full aggregate/package/browser acceptance and a separately authorized
backed-up dev cutover precede installed retirement. No live mutation or deployment
is authorized by this source decision.
