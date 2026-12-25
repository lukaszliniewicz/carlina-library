# ADR-0206: A new issue takes over what it shares with its periodical, once

**Status:** Accepted; implementation is recorded separately.\
**Date:** 2026-12-25\
**Depends on:** ADR-0061, ADR-0203, ADR-0205

## Context

Every issue of a periodical is an item of its own. Whoever adds one types the publisher, the title of the periodical, the language, the categories and the tags again, and nothing says that the
issue is there already. On the server, issues stand in the order in which they were entered; only the browser puts them in order of year and number. An agent that wants to add an issue has to send
a complete item, and a second attempt after a lost answer makes a second issue.

## Decision

1. **Copied once, into the form.** A new issue starts with the publisher, the ISSN, the title of the periodical, the languages, the categories, the tags and the access of its periodical. The person sees them and
   can change them before saving. A later change of the periodical does not reach its issues: publishers change over the years, and an old issue must not change without anybody looking at it.
2. **Never copied:** the description, dates, people and the cover. They belong to the periodical as a whole.
3. **What is copied is visible.** The form of an issue shows publisher, ISSN and title of the periodical even where the settings of the type do not list these fields.
4. **The same number is pointed out, not forbidden.** Two issues of one periodical are the same when volume, number and year agree, however they are written (the rule of Library Doctor). The form warns. The command for
   agents refuses unless it is told that this is meant. Drafts count.
5. **One order.** Where nobody has set an order by hand, issues stand by year, volume, number, then month and day, then title. Browser and server follow the same rule, and one file of examples
   tests both. An issue whose year is not known, or not clear, comes last. The outline for agents keeps its order of position and number, because its pages depend on it.
6. **One command for agents**, with a key. The same key gives the same issue, also after a failure half way: the key is written with the item, and a repeated call finishes what is missing.
   The command makes a draft unless told otherwise. The file is uploaded before and named by its number.

## Consequences

- An issue saved from the form leads on to its table of contents, or to adding the next issue.
- Existing issues are not changed.
- The command is for editors, as the form is: nobody else puts an item below another one.
