# ADR-0100: Exact YouTube conversion restoration

**Status:** Accepted (focused local and native database proof)

**Date:** 2026-10-06

**Decision scope:** the unregistered inverse of ADR-0099's complete selected
1–25 item database batch. Operational conversion remains gated.

## Decision

Restore only from the exact original reviewed manifest and immutable apply
receipt, with the same explicit administrator and installation. Reprove current
per-item authority and the complete recorded apply postimage. Share the existing
owned transaction, ordered storage locks and current item/version lock protocol;
never take over borrowed or unknown SQL.

For changed items, recover the original literal YouTube value while advancing
the current content revision once and recording the current modification date.
Rewinding a revision could admit an old edit request. Retained items and original
version rows remain unchanged. Refuse revision overflow before any mutation.

Remove only the exact unchanged attachment created by that apply, after current
fail-closed reference inspection. All inbound aliases block removal, including
same-asset aliases. Local reader, TOC, caption, projection/history and existing
source-journal references participate; malformed state or failed reads cannot
prove absence. Use the existing LMS authoring adapter for host authority.
This inverse does not transfer references, stage ordinary deletion or touch a
provider object. Dormant source relations may be clean absent; a present relation
requires exact engine and native current-read admission.

Insert a separate, private `autoload=no` inverse receipt in the catalogue
transaction. Bind it to the original canonical request and exact apply-receipt
bytes; never overwrite either history. Its postimage contains selected-item and
complete-version digests, and its finite result contains identifiers and revisions.
An identical retry reproves current authority and the exact restored postimage
without repeating writes. Restoration can reach the maximum representable
revision and still replay. Later drift refuses replay; uncertain commit remains
unknown until a durable receipt is reproved. Replaying the old apply after
restoration refuses drift rather than reconverting automatically.

## Remaining gate

This is database-only, unregistered work with `followup_required=true`.
Cache/transport completion, remaining supported-writer coordination in both
orders and exact reference/delivery continuity precede registration and installed
conversion. Optimistic projection staging is not made a coordinated reference
writer by this inverse census. Conversion must precede consumer/input retirement.
Local proof grants no deployment, provider mutation or live conversion authority.
