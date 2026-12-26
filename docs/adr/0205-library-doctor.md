# ADR-0205: Library Doctor looks and changes nothing

**Status:** Accepted; implementation is recorded separately.\
**Date:** 2026-12-25\
**Depends on:** ADR-0061, ADR-0197, ADR-0203, ADR-0204

## Context

Somebody who looks after a library finds what is missing or wrong only by opening one item after another: a book without a cover, a file that has gone, a contents list that
no longer fits its file, two records of one person. The data to find these is all there, but no screen asks for it.

## Decision

1. **A tab that lists findings, and nothing else.** Library Doctor writes nothing: it repairs nothing, marks nothing and remembers nothing. Each finding says what was found and leads to the
   place where a person puts it right. Repairs by a button come later, if at all, for findings that have proved to be always right.
2. **It looks when it is asked.** There is no table of findings and no background job. What was put right is gone from the list when it is read again. A pass stops after some seconds and says that it did not
   see everything.
3. **You see what you can put right.** The tab is for editors, and an item counts only if the person may edit it. Private items of other people are left out, although an
   editor has the right to edit them: members keep files there for themselves. Items that a course owns are looked after in the course and are left out too.
4. **Published items, unless drafts are asked for.** A draft is unfinished by nature. After an import they are worth a look.
5. **Few checks that are mostly right.** A check that finds much that is in order teaches people to ignore the page. So an article needs no contents list, a periodical no author, and a year in a file name counts only when it is
   more than one year away from every year of the item. A new check is counted on a real library first.
6. **Three groups:** what readers run into, what does not seem to fit, and what is missing. What is only probable is worded as a question.
7. **People who may be the same are proposed as a group, with the reason.** The rule compares names (spelling, other names, initials), not works or dates. Nothing is merged.
8. **The same answer for agents**, over REST and MCP.

## Consequences

- Something that is right as it is, such as a book that never had a date, stays on the list. If that proves tiresome, a mark "this is right" needs a place to be kept, and a decision of its own.
- Files are missing as of the last daily look at the stored files (ADR-0197). The answer carries its date.
- The rules for issue numbers exist in PHP and in TypeScript. One file of examples tests both.
