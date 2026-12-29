# ADR-0223: The library by the folders its files lie in

**Status:** Accepted.\
**Date:** 2026-12-29\
**Depends on:** ADR-0177, ADR-0181

## Context

Many people keep their books in folders, and the folders say something: Fiction, a course, an author. When the Library takes books from a source it reads the folders and then shows one long catalogue. The order that somebody made over years was only visible while a book waited in the review.

## Decision

1. **A page for the folders**, one level at a time: the folders with the number of works in and under them, then the works that lie here as the catalogue's own cards. The address names the source and the folder, so it can be kept and reloaded.
2. **For people who manage sources.** The names of folders may be private and were never shown to readers. The page is in the menu when something in the library came from a source.
3. **The works are those that the catalogue shows this person**, with drafts for editors. A volume or an issue counts as the work it belongs to, and a work with files in two folders is in both.
4. **A folder that holds one work and is named after it is shown as that work.** Calibre and many people keep each book in a folder of its own, and a page of folders with one book each would say nothing. A shelf that has only one book so far stays a shelf, since its name is not that of the book.
5. **"Make a collection" turns a folder into a collection**, or adds its works to an existing one, with the works of its subfolders or without. The browser does it with the requests that collections already have, 200 works at a time. If it is interrupted the collection keeps what it has, and the same action adds what is missing.
6. **A collection does not follow its folder.** It is made once and belongs to whoever arranges it from then on.
7. **Paths are compared as bytes.** `History` and `history` are two folders where the disk has two, and no character in a name has a meaning of its own.

8. **A tree stands beside the works** (added on 29 December 2026). The first form showed one level as the page itself, and going from one folder to its neighbour meant going back. The tree is read level by level, each folder once while the page is open, and the server says of each folder whether there are folders in it, so that nothing opens to show nothing. The works of a folder include those of the folders inside unless somebody unticks it; most people keep their books at the lowest level, and a page that said "nothing here" would be the usual one. The choice and cards or list are kept in the browser. Where there is no room for two columns the folders are in the page as before, and the tree is in a drawer. The field above the tree looks among the folders that are open, and says so.

## Consequences

- One request reads the paths of a folder and all below it, asks once which works the person sees, and counts in memory. With 50,000 works from sources the first page takes one to two seconds on a small server, and a folder of a thousand works a third of a second. Usual libraries do not notice it.
- The page tells where the files of works lie, and knows nothing of works that were uploaded by hand.
- Files that wait in the review are not on it. The review shows their folders.

## Alternatives considered

- **Collections made from all folders by themselves.** They would be as many as the folders, and every change on the disk would undo what somebody arranged.
- **A filter "folder" in the catalogue.** Its counts and pages would need paths in each of its queries, for the few who may see them.
- **Showing folders to readers.** Nobody asked for it, and the names were never written for them.
