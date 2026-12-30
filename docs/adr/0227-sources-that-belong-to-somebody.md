# ADR-0227: Sources can belong to somebody

**Status:** Accepted.\
**Date:** 2026-12-30\
**Depends on:** ADR-0223, ADR-0226, ADR-0195

## Context

In a family the administrator adds a folder and knows what is in it. A folder on the server, a Nextcloud folder or a bucket holds the books of one person. When its files come into the Library they should belong to that person and be private, as a work added by hand is. A source without an owner stays everybody's.

## Decision

1. **A source may belong to an account.** It then holds that person's books, and its works belong to that person. Without an owner it is everybody's, as before. Nothing changes where no source has an owner.
2. **One option, `free_library_source_owners`, not autoloaded.** It maps source UUIDs to account numbers. A further step in the source tables would stop every source until somebody has run it, and there are a handful of sources. A damaged entry counts as nobody's.
3. **Works are written as their owner.** The account that decided in the review is still the actor, and the review asks about that account as before. The owner is the writer: the current user while a work is made, covered, published and taken back, the author of its item and versions, and the one whom the right to edit is asked about. The link and the origin record keep the actor. A new item starts private, unlisted, with default access and without posting to activity. When the owner may not own a source, the work is given back with the reason `owner`.
4. **Matching sees one's own private works and everybody's.** When books of one's own are kept, matching leaves out a private work of somebody else. The subtitles of a work in the review never name another person's private book. Without books of one's own the matcher matches as before.
5. **While a source belongs to somebody, only administrators look after sources.** The capability to manage sources alone no longer opens the review, because the review shows titles of somebody's books. Anybody with the capability still looks after everybody's sources in the Library by folders.
6. **Folders follow ownership.** A person sees the folders of everybody's sources when they may look after sources by capability, and the folders of their own sources when they own any. Another person's source is never shown, also not to an administrator: it answers 404 and is left out of the start.
7. **An owner can be changed while no work has come from a source.** A link or a reservation that is on its way counts as work. Once a work has come, the owner stays, unless that account is gone. An administrator sets the owner or makes the source everybody's again.
8. **When an account closes, its sources go to the same heir as its works.** When WordPress deletes an account, nothing moves. The source keeps a number without an account, takes no works, gives back what waits with the reason `owner`, and its owner can be set anew.
9. **Removing a source also removes its owner.** The removal job clears the entry when the source goes, and puts it back if deleting the source fails.
10. **People do not connect servers of their own.** An administrator adds a folder or connects a server. Letting any account connect one would let it make the server fetch addresses and store passwords. A source that belongs to somebody starts from an administrator naming that person.
11. **The rule stands in one class,** `Free_Library_Source_Owners`. The owner of a source, who may own one, who sees its folders and the hand-over ask there.

## Consequences

- A source that belongs to somebody takes its works out of the common catalogue until their owner opens them to others. Reviewers do not see another person's private matches.
- The administrator still sees the source and its folder places, and may change the owner before any work has come.
- A source whose owner may no longer keep books of their own gives back the works that wait, and keeps what is already there.
- Add-folder, add-webdav, add-bucket and importing a catalogue file take an owner. So do their REST routes and `wp free-library sources owner`.
- One option more is read when a source is shown, matched or removed. Without any owned source the rules are as before.

## Alternatives considered

- **A column in the source table.** It would need a schema step, and every source waits until that step has run.
- **An owner field on each work only.** The source would still be everybody's, and a rescan could not tell whose new files are.
- **Letting a person connect their own server.** The server would fetch addresses and store passwords on their behalf, for anybody who has an account.
- **Giving the capability to manage sources to owners while others' sources exist.** The review would show titles of books that belong to somebody.
