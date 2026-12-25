# ADR-0202: Uploads are private files

**Status:** Accepted; implementation is recorded separately.\
**Date:** 2026-12-25\
**Depends on:** ADR-0197, ADR-0198, ADR-0201

## Context

A file is uploaded before its item is saved, and who may read the item is chosen in the last step of the form. Until now the file
followed the "Private item" box alone, as it stood at that moment. Any other upload went to the open folder of the server, or was
shared in Google Drive with whoever has the link. For an item that only members may read, the item's page refused a visitor and the
file's own address did not.

## Decision

1. **Every uploaded file is private.** On the server it lies in the protected folder, in Drive it is shared with nobody, and the
   Library hands it out after asking the item's own rules each time. That is how course files, copies from a source (ADR-0198) and
   files in a bucket (ADR-0200) have been kept.
2. **The upload does not ask who may read the item,** because nobody can know it yet, and it can change later. A version whose file is
   private in Drive carries the mark `library_private`, as a copy from a source does, so that no reader gets Drive's own address.
3. **A library that visitors may read goes on without a protected folder.** Where PHP may not make one, an upload to the server still
   goes to the open folder, if catalogue and files are for visitors by default and the item is not private. Everywhere else such an
   upload is refused and the answer says what is missing.
4. **`visibility` stays in the upload requests.** It decides nothing but the case in 3.

## Consequences

- A file that visitors may read passes through the site too, and no longer comes straight from the web server or from Drive. Playable
  videos, encrypted files and copies did so before.
- Files on the server no longer stand in the way when an item is made private later. Its cover does, and so does a plain file in
  Drive, because whoever may see the upload folder in Drive can see it.
- `wp free-library reconcile_media_storage` opens no private file, although it goes by the visibility of the item: that a visitor
  may see the item does not say that they may read its file.
- Files uploaded earlier stay as they are. Moving a file (ADR-0201) still opens it where a visitor may read it in every item.
- Covers, previews and photographs are shown to whoever sees the item, and stay open.
