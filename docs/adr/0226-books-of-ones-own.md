# ADR-0226: People can keep books of their own in a library they share

**Status:** Accepted.\
**Date:** 2026-12-29\
**Depends on:** ADR-0214, ADR-0216, ADR-0220, ADR-0221

## Context

In a family everybody has books of their own, and some that all may read. A work could be private before, but librarians and administrators saw every private work, in the midst of the ordinary catalogue. Whoever ran the library had the children's diaries among the novels, and the children knew it.

## Decision

1. **A switch, "Let people keep books of their own".** Off in every library that is there already. It changes no work. It changes who finds the private ones.
2. **A private work is found by its owner and by whom it was lent to.** Librarians and administrators are no exception. They see everything that is not private as before, also drafts and what waits for approval.
3. **Lent is what the owner shared by name,** or what stands on a private shelf that the owner shared, or a part of a private work that was lent, down to three levels. A shelf lends only what belongs to its owner, and a whole only parts of the same owner, so that nobody lends the book of another.
4. **Lending is for reading.** The borrower does not change a work, share it further or make a secret link to it, whatever their role.
5. **To everybody else it is not there.** The answer is the one for a work that never was, in the routes and on the pages. Authors and categories that stand on nothing else are not named, and numbers do not count it. The address of a new private work says nothing of its title, since a second "Diary" would otherwise become `diary-2` and tell of the first.
6. **What belongs to a group is not meant.** Groups have managers of their own. What belongs to nobody (`author_id` 0) is seen by librarians, who can give it a new one. What belongs to a number without an account waits in this list.
7. **One catalogue for all.** Above it one chooses between everything one can read, one's own, what others share, and what is for everybody. Each work lies on one of the last three heaps. A card says who sees a private work: only you, you and so many people, whoever has the link, or from whom it is.
8. **Who adds books, has them.** Contributors, librarians and administrators add books of their own and upload the files; those who only read borrow. A contributor's private book needs nobody's approval, since nobody else sees it.
9. **One question decides who sees a work:** only me, people I choose, everybody in this library, everybody on the internet. Its parts go along, so far as they belong to the same owner, and a new part is stored as its whole is. Only librarians give a work to the internet, and only where strangers read the catalogue at all. "Everybody in this library" is for contributors where strangers read nothing. Otherwise it takes a librarian, as publishing does.
10. **A failure leaves a work with fewer readers, never with more.** A new book is saved private and then opened to others. A change closes the files first, then writes everything that is stored with the works in one step, and adds people last. "Only me" ends shares and links. What it does not end is said: the owner's shelves that others can open and on which the work stands.
11. **An owner may go on changing a work that has become everybody's,** and take it back. The form for a work's details says nothing about who sees it, so that saving it cannot open or close anything by the way.
12. **The rule stands in one class,** `Free_Library_Own_Works`. The decision about one work, the condition for lists and the permissions ask there. Each list that reads the tables itself asks there as well.
13. **An administrator can look at what is kept private**, by title and owner, in one list under Manage. To open a work they let themselves in, and the owner sees their name among the readers. What an account left behind can be given to another.

## Consequences

- Switched off, librarians and administrators find every private work again. The switch says so.
- Whoever runs the server can open every file and the database. The library keeps people from stumbling over each other's books. It does not lock out the person who owns the machine.
- An export of everything stays an export of everything, since it is the backup. So do the list of stored files and the commands on the server, which are for administrators.
- Before two people are made one, the preview counts only the works that the librarian may know of. The change itself reaches all of them.
- Works that were private before the switch keep the address they had. So does a private work that becomes everybody's, since people may have noted the address.
- Lists cost some more conditions. Without the switch the queries are as before, and one option more is read.
- Bookmarks, progress and notes keep the title of a work that is no longer lent (ADR-0220).

## Alternatives considered

- **A catalogue for each person.** Two copies of what everybody reads, two places to look, and a search that finds half.
- **Leaving administrators a way in from the catalogue.** It would be the first thing somebody asks before putting a diary there.
- **Encrypting private works for their owner.** No covers, no search, no reading apps, and a forgotten password would lose the books.
- **Groups with rights of their own.** See ADR-0220.
