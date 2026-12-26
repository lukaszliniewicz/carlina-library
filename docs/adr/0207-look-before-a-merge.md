# ADR-0207: Look before a merge, and say how sure we are who somebody is

**Status:** Accepted; implementation is recorded separately.\
**Date:** 2026-12-26\
**Depends on:** ADR-0061, ADR-0203, ADR-0204, ADR-0205

## Context

A library gathers names as they are printed: "J. Carter", "Josiah Carter", "Carter, J. (Rev.)". Two records of one person can be merged, but the dialog says only that it cannot be undone. It does not say what will move,
what will be lost, or which printed names will change. As soon as one of the two is named in a table of contents, the merge is refused, and most people in a library of journals are. After a merge the old address answers
"not found", and saving an item with the old name makes the old record again. Nothing says whether "J. Carter" is known to be Josiah Carter, or only taken to be.

## Decision

1. **The same request, asked first.** A merge can be tried. The answer lists the works and the entries that move, how each name is printed before and after, what is taken over, what is lost, and what speaks against it.
   It carries a fingerprint of everything it was worked out from. The screen sends it with the real merge, which is refused when anything has changed since.
2. **Tables of contents are rewritten in the same transaction.** Draft and published list keep their text, their dates and their link to the file. Only the number of the person changes, and the revision goes up,
   so that somebody who has the list open is told. The printed name in a list never changes. A list that cannot be read stops the merge.
3. **Nothing disappears silently.** What the remaining record lacks (biography, photograph, dates, identifiers, note) it takes over from the others. What cannot be kept is named before the merge.
4. **Old addresses lead on.** The address of a merged record answers with a permanent redirect to the remaining one.
   So does the address a person had before the name was corrected.
5. **A name that somebody is also known by finds that person.** An item saved with such a name is credited to them, printed as it was given. When several people have exactly the same name, a person has to choose;
   a draft that the Library makes itself takes the oldest record.
6. **How sure we are:** each person is "as printed" (nobody has looked), "probable" or "confirmed", with a note why. Editors see this, readers do not.
7. **Identifiers:** VIAF, Wikidata, ISNI and ORCID, one of each. They are checked for their form and their check digit, not looked up. Readers and search engines get them once a person is confirmed.
8. **Two confirmed people are two people.** Library Doctor no longer proposes them as one, nor people with different identifiers of one kind. The same identifier is the strongest reason to propose them.

## Consequences

- A merge still cannot be undone.
- A place in a course that opens at an entry of a rewritten list is marked for another look, as after any publication of the list.
- Creating a person with a name that exists is refused unless a second person of that name is meant. Until now it changed the existing record.
