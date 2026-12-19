# ADR-0121: Canonical file-command media authority

**Status:** Accepted (source contract; verification belongs in the ledger)

**Date:** 2026-10-11

**Supersedes:** Root-source inference and mirror writes in the file commands
introduced under ADR-0067. Its policy, revision, recovery, navigation and
provider-retention boundaries remain.

## Decision

Rename, replacement, rollback, trash and restore operate on canonical versions.
They neither update the item's legacy main-source tuple nor use it to infer
primary status, cover ownership or restoration authority. Existing root tuples
remain exact until explicit reviewed asset conversion retires them; empty tuples
stay empty. Canonical primary flags and explicit cover provenance retain their
existing meaning. A nonprimary version that matches a retained root is still
nonprimary and cannot claim another version's cover.

New trash markers use schema 2 under the existing `file_trash_v1` metadata key.
They record retention, actor, timestamp and prior canonical primary status, with
no legacy-source restoration flag. Exact schema-1 markers remain finite recovery
inputs; their legacy flag is validated but confers no source authority. Restore
still checks for another current primary before reinstating a prior primary.
Historical idempotency receipts remain replayable without repeating mutation.
New command responses omit the retired legacy-source effect fields.

Reviewed subtitle conversion may stage separately supplied raw original and
canonical WebVTT bytes through the existing media storage/archive owner. Both
inputs are bounded, and canonical cues must validate before staging. Local
playback and its digest use the canonical bytes; original digests and optional
Drive archives use the untouched original bytes. Configured but unhealthy
archiving remains a failure. This trusted server helper grants no policy or
catalogue authority and adds no client-supplied canonical override.

## Remaining gates

Root asset conversion retains exact item/version preimages, current authority,
stale refusal, original-provider reference guards and recovery. Removing these
ordinary writers does not convert assets, clear stored roots, drop columns or
delete provider originals. Reference, lineage, annotation and subtitle-history
guards remain authoritative. Native persistence and fault checks precede the
family's aggregate, packaged and separately recorded installed acceptance.
