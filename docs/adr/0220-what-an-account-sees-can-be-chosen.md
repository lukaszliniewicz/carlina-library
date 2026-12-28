# ADR-0220: What an account sees can be chosen

**Status:** Accepted.\
**Date:** 2026-12-28\
**Depends on:** ADR-0214, ADR-0216, ADR-0219

## Context

Whoever lets people into a library of their own had one choice: all of it or none. A shelf for the children, or the books of one club, could only be had by making everything else private and sharing it work by work. Every new book would have to be shared again with everybody.

## Decision

1. **An account sees everything, or only chosen collections and categories.** Everything is what it starts with. The choice brings whatever lies beneath a chosen collection or category, and what is added there later. The parts of a work go with the work, and so do the parts of a part, down to eight levels.
2. **A choice only ever takes away.** It opens nothing that the account would not see without it. A private work still opens only to people it was shared with, also when it stands in a chosen collection.
3. **What everybody sees, a limited account sees too.** Otherwise one would see more by logging out. In a catalogue that is open to everybody the choice counts for what is kept for members, such as the files.
4. **What was given to somebody by name counts, if whoever gave it could.** A work that its owner or a librarian shared with the account opens beside the choice. So does what stands in a collection that a librarian shared, and so do links and the account's own works. Anybody may put works on a shelf of their own and share that shelf. If such shelves counted, an account could lift its own limit, or a friend could.
5. **Librarians and administrators have no limit.** Whoever changes and publishes everything has to see it. A choice that was made before somebody became a librarian rests while they are one.
6. **Out of reach is like not there.** Such a work, collection or author page is answered in the words for one that does not exist. Names are kept back as well: the lists of collections, categories and authors tell only what stands with something within reach. Of a private collection that was chosen, the account sees the public works but not the name. The same holds for writing: a limited account that puts a hidden work on a shelf, or names a hidden author or category by number in a suggestion, is answered as if there were none. The page of a hidden collection comes all the same, as the one for a collection that never was, because the secret of a link is in the part of the address that the server does not see.
7. **What cannot be read opens nothing.** A choice that is damaged, or a database that does not answer, is a limit to nothing and never "everything". An invitation whose choice cannot be kept makes no account.
8. **It is asked in two places that everything goes through:** the decision about one work and the condition for lists. The catalogue, searches, covers, downloads, the reading view, comments, reading apps and agents all ask there. The class `Free_Library_Account_Reach` holds the rule and the metadata `_free_library_reach` of the account.
9. **An administrator chooses, with the invitation or later,** on the screen "People" of the management area. It is there where ADR-0214 lets the Library take people in, and nowhere else.

## Consequences

- The numbers beside categories and filters are those of the works within reach.
- Somebody who loses sight of a work keeps their own bookmarks, progress and notes about it, with its title, as before when a work was made private.
- A work that is in no collection and no category is seen by unlimited accounts only. The screen says that new books in a chosen collection or category appear by themselves, so that a limit is not mistaken for a selection of single books.
- That a file with a certain number exists can still be learnt: whoever cancels an upload that belongs to a work already is told so. Nothing is said of the work.
- Whoever suggests a book and writes out the name of a person whom the library knows gets that person on the suggestion, not a second one of the same name. The account is not told so, and the person's page is still not there for it.
- Types of works and of collections are named to every account, because forms and filters need them.
- An account with a limit costs one more condition in each list. Without one the queries are as before.
- Who may share a work are its owner, librarians and, with BuddyPress, the managers of a group. Accounts are limited only where there is no BuddyPress, so a share is not asked who made it.
- The addresses of uploaded files are as open as the web server leaves them (ADR-0216). In a library in containers they are closed.
- In a catalogue for members, authors were listed to editors only, since the list asked for what strangers find. It asks for what the account finds now. In an open catalogue, members now also find the authors of works that are kept for members.

## Alternatives considered

- **Groups of accounts with rights of their own.** The right thing for an institution. In a library with five people each group would have one member.
- **Marking what somebody must not see.** Whatever is added later would be open until somebody thinks of it.
- **Choosing single works.** Sharing by name does that already.
- **Saying that something is there but closed.** A closed door with a title on it tells the title.
