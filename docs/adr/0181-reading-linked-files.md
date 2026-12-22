# ADR-0181: Reading a file that stays in its source

**Status:** Accepted; implementation is recorded separately.\
**Date:** 2026-12-22\
**Depends on:** ADR-0175, ADR-0177

## Context

ADR-0175 ties an item version to a source object through a link and lets the reader and download routes serve it in
place. Nothing creates such versions yet. Serving them needs a form for the version row, a rule for a file that no
longer matches its accepted evidence, and a fingerprint that means the same thing after a restart.

## Decision

1. A linked version has the source type `source_object`, its link's UUID as value, and is neither provider-managed nor
   encrypted.
2. The stat fingerprint leaves the device number out. A btrfs, NFS, CIFS, FUSE or overlay mount is given a new one at
   each mount, so every file of such a folder looked changed after a restart. Checks that a path stays on its mount and
   that an open handle is the file that was checked compare live stats and keep it, as does the local identity.
3. A file whose size and fingerprint equal the accepted ones is served. Otherwise its content is compared by the link
   store's rule and the answer is kept for a day per link, link revision and fingerprint. Different content is served
   for a draft or a private item and refused for a published one until a person accepts it. A held link is refused.
4. Access is checked first, as for a stored file. The bytes come from the handle that was compared with the checked
   name, never from a second open by name. Containment is that of the source file reader, within the source's folder. A
   paused source is still read.
5. Refusals are three fixed sentences: changed (409), missing from a folder that answers (404) and unavailable (503).
   No answer carries a path, a locator or a root alias. The reader's metadata request gives the same refusal, so the
   reader can show it.
6. Deleting a version removes its link and the link's history in the same transaction. The file is never touched.
   Replacing the file and copying the reference to another item are refused; course copies, subtitles and playback
   stay refused. Exports name the type and leave the UUID out.
7. A range request is a request of its own, so a verified source schema is reused for five minutes while its marker
   does not move.

## Consequences

- A file whose content changes while its size, modification time and inode stay the same is not noticed, neither when it
  is read nor by a scan. It takes a program that writes into the file and then puts the old time back.
- The first request for a touched file reads it whole. A file that cannot be hashed within the reader's time limit and
  was accepted with a full hash is unavailable until a scan or a person accepts it again.
- Server folders scanned before this change carry the old fingerprint, so their next scan reads their files again.
