# ADR-0087: Failed attachment-cover copy compensation

**Status:** Accepted

**Date:** 2026-10-05

## Context

The ordinary item form can save metadata before copying a Media Library cover.
A later cover-row or attachment-deletion staging failure can leave an orphaned
copy despite a successful database rollback. A newly allocated inode alone does
not prove that a pathname has no retained legacy references: PDF replacement
history can preserve a cover after the item pointer is cleared.

## Decision

Keep ordinary-save ordering and partial effects. Isolate the attachment-cover
copy and its existing short transaction in a private helper. Use a fresh random
copy name and obtain an operation-local receipt from the held exclusive native
reservation. Release the handle on every exit. The ordinary storage-driver
upload API remains unchanged; the additional receipt API is local-copy-only.

Prove idle before taking transaction ownership. Check controls, the exact stored
five-field cover tuple and the exact pending attachment-deletion record before
commit. Clean zero is valid only where the persisted result proves success.
A failed commit attempt is always ambiguous: retain the copy and attachment;
never finalize deletion or queue derivatives through that failure path.

Compensate only a known no-cover-write outcome or a proved owned rollback followed
by clean idle state. Check fresh target and current item/author/version/translation
references plus the derivative queue. Search the copy nonce conservatively,
including decoded JSON replacement history; malformed or unavailable proof retains
the copy. Never use cached reads or a caller's repeatable-read snapshot for proof.
The exact held inode, canonical path, size and original bytes must still match
before deleting the new copy. Missing, substituted, mutated or released identity
is retained. Earlier covers, staged retry sources and provider originals are
outside this compensation authority.

This is an unpublished operation-copy boundary. It adds no reusable authorization,
schema, runtime mode or generic cleanup executor and does not prove coordination
for retiring existing shared paths. The explicit legacy migrator and wider
external-media retirement retain their separate maintenance gates.

## Acceptance

Focused fixtures reproduce the old orphan and retain healthy controls, failure
propagation, reference refusal and native file identity. Thirteen selected cases
pass on both pinned WordPress 7.1.2/PHP 8.2 database rows. They distinguish known
rollback from applied/unapplied ambiguous commit, check independent committed rows
after earlier ordinary progress, and preserve source/unrelated bytes. The previous
94 cases remain in the expanded 107-case scope; its fresh tranche acceptance is
pending. Fixtures capture stored `wpdb` diagnostic cells without lazy loading and
inject cover faults only after the selected transaction starts.

These are local source-mounted results, separate from aggregate, packaged,
deployed and provider readiness. The obsolete duplicate attachment transaction
branch is removed; healthy staged/Drive behavior retains its existing path.
