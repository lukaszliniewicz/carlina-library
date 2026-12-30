# ADR-0232: Files that agents send

**Status:** Accepted.\
**Date:** 2026-12-30\
**Depends on:** ADR-0154, ADR-0197, ADR-0200, ADR-0202, ADR-0230

## Context

An agent works through the MCP and has no other login. Through it, it could prepare an upload to Google Drive or YouTube.
Where a library keeps its files on the server, in a bucket or in a Nextcloud, the documentation sent it to
`POST /uploads/file`, for which it has no credential. So an agent could describe a book and not bring it.

The bytes do not belong into MCP JSON: they would pass through the model, and a book is megabytes.

## Decision

1. **One way for every place.** `library_upload` with `action=file_upload_url` takes a name and a size and returns an address
   for this one file. The agent sends the bytes there with `PUT`, and the last answer has the `file_id` that an item is made
   from. Where the file goes is what somebody chose for uploads.
2. **The ordinary upload takes the file,** as the person the agent works for. So the formats, the checks of an EPUB, the
   covers, encryption, privacy (ADR-0202) and the record of where a file came from are those of the form.
3. **The address is the permission.** It has a key of 256 bits, of which only a hash is kept. It is good for one file of the
   announced size, for an hour at most, and never longer than the OAuth token that asked for it, which may be a matter of
   minutes: the answer says until when (`expires_at`). With every request the Library looks at the account, at whether it
   may still upload, and at the OAuth connection or the application password that asked for the address: once one of them
   is withdrawn, nothing more is taken.
4. **Whole or in pieces.** A request holds at most 8 MB, or what the server takes if that is less, since WordPress holds it
   in memory. A larger file comes in pieces with `Content-Range`. After a break the library says how much it has.
5. **Asking again is safe.** Storing in a bucket or a Nextcloud can take longer than somebody in between waits. The answer is
   kept as long as the address is good, and the same request gets it again. If the place did not answer, storing is tried
   again without sending the file a second time. Should the first try have stored it all the same, there are two copies, as
   when somebody uploads twice with the form. The daily cleaning deletes the one of which no item is made.
6. **What waits lies in the private folder,** one file and one note for each address, and is deleted a minute after the
   address is over, or when the Library is switched off. At most 20 files wait for one person. An address is given if the
   disk has room for the file twice and for all that others have announced, and 128 MB always stay free.
7. **A PDF that is too large for a cover from its pages is taken** wherever files are kept, as it was for a bucket. In a
   course it is still refused.

## Consequences

- The address is a secret while it lasts, and stands in the access log of the web server like that of ADR-0154.
- An agent that cannot send a request of its own, as in some chat programs, still cannot bring a file.
- Drive keeps its own way beside this one, in which the bytes do not pass through the disk of the server.
- Files of up to 2 GB are taken; `free_library_max_sent_file_bytes` changes that.
