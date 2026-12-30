# ADR-0224: A library can present the work of one person

**Status:** Accepted.\
**Date:** 2026-12-30\
**Depends on:** ADR-0011, ADR-0221, ADR-0228

## Context

Somebody who puts their own books, papers and recordings on the internet has a public library like any other, with one difference: visitors come for the person. They found a list of authors with one name in it, and nothing on the first page said whose work it was.

## Decision

1. **A setting names a person of the catalogue,** `free_library_presented_person`. No name is typed twice: photograph, biography and dates are those of the author's page, and are changed there.
2. **Three things follow from it.** The photograph stands beside the library's name in the bar at the top. The page with the catalogue opens with the photograph, the first 60 words of the biography, and a link to the person's page. While the catalogue names nobody else, the menu says "About" in place of "Authors" and leads there.
3. **Credits go along.** A photograph or text taken from Wikimedia names its maker and licence on that page as well (ADR-0228).
4. **The setup asks whose work it is,** for the kind "I publish for anyone". The answer may stay empty. It finds the person who has this name already, or makes an entry.
5. **It is a setting, and no mode.** Every kind of library can name somebody, and the kinds stay what ADR-0011 made them: answers that the setup fills in once. Nothing asks later which kind it was.
6. **What an account says about itself stays on the person's page,** with the rules for hidden fields of a profile. Above the catalogue stands only what the Library itself keeps.

## Consequences

- A library that is closed shows strangers nothing of the person either.
- While no work of theirs can be found, there is no page of theirs, so the link and "About" are missing.
- When two entries are made one, the setting follows. When the person is deleted, nobody is named.
- Two or three small reads more for each page, only where somebody is named.

## Alternatives considered

- **A page of its own, written by hand.** It would say the same as the author's page and grow old beside it.
- **A profile of the owner's account.** The person may have no account, or have died a hundred years ago.
- **A kind of library with rules of its own.** Every rule would have to be asked twice.
