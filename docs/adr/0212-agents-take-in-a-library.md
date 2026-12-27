# ADR-0212: Agents take in a library and check what was found

**Status:** Accepted.\
**Date:** 2026-12-27\
**Depends on:** ADR-0178, ADR-0190, ADR-0211\
**Related:** ADR-0025, ADR-0176

## Context

Taking in a library had screens and REST routes but no MCP tools, so an agent could look after a catalogue and not fill one.
The scan reads what files say of themselves. In a sample of about two hundred real books and articles that was right for three titles in four and for fewer than half of the years, because the year in a file is often that of the
e-book, a shop or a conversion. The book's own title and copyright pages settle most of it, but reading them takes a model, and the Library runs none.

## Decision

1. **Two tools for what the screens do:** `library_sources` (connect, choose a folder, add, scan, schedule, copy, remove) and `library_source_review` (list, correct, put together, separate, skip, add, take back, publish).
   They call the REST routes and have no rules of their own. Whoever may use the screens may use them.
2. **A person signs in to their storage themselves.** An agent gets the address of the server's login page to pass on, and asks whether it was approved. Passwords and access keys are typed in the Library; the tools refuse them.
3. **Check runs are passive.** `library_source_checks` hands an agent packets of works: what was found and where it came from, folder and file names, and an excerpt of the first pages. The agent answers for each work that it is right,
   what to change, or why it cannot tell. The server chooses the works, checks the form of the answers and writes the corrections. It calls no model and needs no key of one.
4. **The scan keeps the excerpt,** at most 2,300 characters of a file: the beginning, and the lines with an ISBN, a DOI, a copyright or a year. A check then opens no file again, which matters for libraries on another server.
   A page can be asked for as a picture where a scan has no text.
5. **A person's correction stands above an agent's.** What a person has edited is shown to the agent as settled and is never overwritten. The review list says what an agent changed and what stood there before, and a whole check can be undone
   until the works are added.
6. **Nothing is added or published by a check.** That stays a step of its own, by a person or by an agent they ask for it.
7. **No answers from memory.** The instructions of a check allow only what pages, file name and folder show. Online lookups stay the worker's part, by rules that everybody can read.

## Consequences

- The scan reads every file once more after this version, to keep the excerpts.
- Measured through the tool itself, over 206 works with reference answers made from the books, by three agents with a small model side by side: right titles rose from 157 to 191, authors from 167 to 196, years from 91 to 152, languages from
  185 to 204 and ISBNs from 139 to 173. Eight values that had been right were changed, five of them years. It took five minutes and about 3,500 tokens a work, everything included. No answer was refused. Undoing the whole check put every
  value back as it was.
- Most years that are still wrong are not printed on the first pages. A lookup by ISBN can settle some of them.
- A packet names the fields that are missing. In a first round without that, fourteen ISBNs that stood in the excerpts were overlooked.
- Works that are already in the catalogue are not checked this way yet.
