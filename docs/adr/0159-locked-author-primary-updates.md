# ADR-0159: Locked author primary updates and structured names

**Status:** Accepted; qualification and deployment are recorded separately.

**Date:** 2026-10-27

## Decision

Existing author primary updates use the checked transaction lifecycle already
used for linked identities. The exact author table must first prove InnoDB;
unknown or nontransactional storage refuses the write without conversion. A save
joins an active caller or owns a proven idle scope, locks and refreshes the
selected author, writes through native WordPress database APIs, and checks
identity and intended name components. Positive user locks remain ordered before
the author lock. Unlinked custom updates require no host, user lock or
zero-user duplicate query.

This short scope includes ordinary metadata updates because omitted defaults
must come from the current row. Otherwise a concurrent metadata save could
restore an old name after a structured edit. New custom creation retains its
existing insert path. Owned completion precedes storage, photo, alias and action
follow-ups; a nested save never completes its caller's transaction.

For a structured person, a name edit derives the name from six ordered
components: honorific prefix, first name, middle name, last-name prefix, last name
and honorific suffix. Supplied non-null scalar components are sanitized once.
Omission and null preserve existing components; an explicit empty string clears
one. Nonempty string zero remains text. Omitted components consumed during an
edit must be present nullable strings on the locked row. Missing or malformed
facts refuse the write. Dates retain their separate semantics.

The composed name and supplied components share one primary write and checked
readback. A conflicting name-only edit of a structured person returns an
addressed 400: the caller must edit components or explicitly choose a plain name.
Complete editor submissions retain their component authority. Plain and
non-person formatting remain separate. Metadata-only saves do not silently
repair historical name composition.

Item by-name preflight rejects malformed component containers before owning-item
effects. Canonical author references remain relationship-only and ignore unused
profile input. REST component or classification edits invoke the existing checked
item-credit refresh without requiring a redundant raw name change.

## Acceptance and limits

Focused fixtures cover normalization, locked-row inheritance, required readback,
transaction faults, caller ownership and credit-refresh triggers. Disposable
WordPress proofs cover native field validation, positive-user preservation,
two-connection stale-read and row-lock ordering, and owned versus borrowed
completion before storage follow-ups.

This adds no schema, revision token, provider operation or runtime mode. It does
not detect a stale complete client replacement, make the whole form atomic,
strengthen physical-session continuity, or roll back later photo/alias effects.
Ambiguous completion retains its existing finite outcome. Source, packaged and
installed qualification remain distinct.
