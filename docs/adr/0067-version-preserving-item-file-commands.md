# ADR-0067: Version-preserving item file commands

Status: Accepted for this bounded implementation. Verification and deployment are recorded separately.
Date: 2026-09-22
Depends on: ADR-0059, ADR-0061

## Decision

Existing Library items receive finite commands for renaming one stored download
filename, replacing one PDF with an already staged ready file, and reversing a
replacement. These commands are not partial payloads for the legacy item PUT.
They preserve bibliography, relationships, visibility and unrelated metadata.
The normal item edit and LMS ownership boundaries remain authoritative. The
LMS-only upload-adoption routes are not widened to general Library use.

Filename, format and display label are distinct. The format is derived from
recognized file metadata, the optional variant label describes a meaningful
edition, and original_filename is the download basename. Internal roles such
as main must not become reader-facing labels. Renaming does not move storage
objects or change provider IDs. Download headers retain an ASCII fallback and
a UTF-8 filename parameter.

Each mutation requires an exact item revision and an actor-bound idempotency
key. An identical retry returns its receipt without repeating provider work;
changed input with the same key conflicts. Receipt history is bounded and must
refuse additional keys at capacity instead of evicting keys that could be
replayed. No read path creates schema or performs a persistent repair.

## File and navigation identity

A replacement attaches a ready staged version as a successor and retains its
predecessor. The current download projection omits superseded copies, while
existing version-specific reader links continue to resolve the original bytes.
Predecessor retention and source_version_id lineage are preserved across
replacement and rollback. Rollback targets the current successor, not an
intermediate version in a later replacement chain.

The provider reference fingerprint remains source_hash; a separately verified
plaintext SHA-256 receipt records the bytes checked during replacement. Provider
materialization and decryption are bounded and precede the database transaction.
Exact identity, ownership, readiness, revision and operation receipt are checked
again under the existing storage lock and database row locks. A caller-owned
transaction is never implicitly committed by these commands.

Renaming changes no bytes but the current TOC fingerprint includes the filename.
The command may therefore rebind a previously valid draft or published TOC to
the renamed fingerprint within the same transaction, only after the stored
source fingerprint and content hash both verify. Stale or corrupt snapshots
remain stale. Replacement never copies old page targets or annotations onto a
new page sequence; successor navigation needs a separate review.

## Cover and recovery boundary

Replacement of the primary source, or a source explicitly owning the cover,
retains the preceding cover information and removes the obsolete association
before the existing cover-generation and sharing-image steps run. Replacing an
unrelated secondary file must not discard the main cover. Rollback may restore
the preceding cover only where it will not overwrite an unrelated cover edit.
These are guarded sequential steps, not a distributed transaction with Drive.
No original provider object is deleted automatically after replacement.

## MCP and verification boundary

Native Library MCP and the host gateway expose explicit rename, replace,
rollback and staged-cancellation operations, not arbitrary upload routes.
Previews perform no mutation or provider work and explicitly leave byte-level
verification to execution. Attached-file MCP mutations require a separate
explicit live-change acknowledgement; that acknowledgement is not a substitute
for server-side permissions. Command receipts and recovery metadata are not
part of public catalogue projections.

Tests include real disposable database transactions, original-request replay,
provider verification doubles, stale and failed writes, navigation preservation,
rollback and competing writes. A successful local rehearsal neither changes
production content nor authorizes deletion of previously staged live uploads.
