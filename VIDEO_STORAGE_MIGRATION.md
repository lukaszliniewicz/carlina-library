# Video Storage Migration

Free Library treats streaming and archival downloads as separate concerns:

- Canonical media versions identify streams and downloadable originals. Playback
  selects an eligible ready main track, or a dub when the variant player is enabled.
- The retained `items.youtube_id` field stores historical compatibility state.
  Ordinary saves and owned LMS publication use canonical versions, account for
  an existing alias before clearing it, and never recreate a non-null mirror.
  Unaccounted identities require explicit conversion before media changes.
- New videos are never encrypted. Documents may still use configured Drive encryption.
- The default streaming provider is YouTube. The default original-file provider is Google Drive.
- Visibility reconciliation respects the archive provider: Drive video archives stay on Drive, while private local archives use protected local storage.

## Privacy

Unlisted YouTube videos and shareable Google Drive originals are not strictly private because their URLs can be forwarded. For application-controlled privacy, configure both original storage and streaming to use the protected local file. A future S3-compatible driver should use private objects and short-lived signed delivery URLs.

## Audit

Run the read-only inventory before and after deployment:

```bash
wp free-library audit_video_storage
```

The command reports archive versions, legacy encrypted Drive videos, local videos,
and the stored compatibility field. Its missing-ID count is not a canonical
playability or conversion-readiness check. It checks stored metadata only; it does
not contact YouTube to verify that remote videos still exist or remain embeddable.

A current plugin version or successful activation does not prove that historical
bare YouTube fields have canonical versions. Review and convert those assets under
their current owner-specific authority before adopting canonical-only workflows.
Localization apply still owns schema and other-family normalization, but no longer
backfills YouTube attachments or projects every item. Normalize first, then use
`wp --user=<administrator> free-library youtube-conversion-plan` with a bounded
`--item-ids` selection and a new `--manifest` in a private mode-0700 directory.
Review the artifact before explicit `youtube-conversion apply` with `--manifest`,
`--manifest-sha256` and `--yes`; retain it and its immutable receipts for replay or
`restore`. New schema-v2 plans preserve missing canonical identities and clear
the alias; unapplied v1 plans require replanning, while committed v1 receipts
retain exact replay and inverse. Keep the compatibility column for recovery.
Clean localization verify follows conversion and still refuses
unresolved identity or projection debt. LMS-owned items require their owning
system's authority; administrator status does not bypass that boundary.
Registration and local proof do not establish installed conversion or authorize a
live cutover.

When the optional host integration owns an item, its alias-retirement
command (documented with that integration) accepts up to 32 reviewed reciprocal
bindings through `--bindings`, a new private `--plan` path and the exact
`--expected-home`. Complete canonical ownership markers and eligible canonical
versions are prerequisites. Review and retain the private plan; `apply`, `verify`
and `restore` require its exact `--plan-sha256`, and mutations also require
`--yes`. This operation clears only accounted aliases, preserving versions,
revisions and publications; it cannot convert bare-only owned items.
Verify the installed pair and recovery procedure before an authorized cutover.

## Legacy Encrypted Videos

Do not replace encrypted Drive videos in place. Migrate one version at a time:

1. Confirm the item has a working YouTube stream.
2. Download and decrypt the existing Drive archive through an offline or memory-safe migration worker.
3. Upload a new unencrypted Drive original without deleting the encrypted object.
4. Verify filename, byte size, checksum, and a test download.
5. Use an authorized version update with the reviewed source and revision preimage;
   preserve the version identity and references, and set `is_encrypted` to `0`.
6. Retain the encrypted object and a database checkpoint until the new archive has been verified in production.
7. Delete the old encrypted object only in a later cleanup pass with an auditable retry queue.

This migration is intentionally not automatic during plugin deployment.

Encrypted originals are ineligible for file playback. If an eligible YouTube
source remains, the player can use it even when original-file streaming is
preferred. Without an eligible alternative, playback is unavailable; a stored
compatibility ID alone does not establish a usable source.
