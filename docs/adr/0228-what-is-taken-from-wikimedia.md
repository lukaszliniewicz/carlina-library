# ADR-0228: What is taken from Wikimedia for the people in the catalogue

**Status:** Accepted.\
**Date:** 2026-12-30\
**Depends on:** ADR-0040, ADR-0181, ADR-0222

## Context

A library that was filled from files knows the names of its authors and nothing else. Its page of authors is a list of empty circles. Wikidata knows most people who wrote a printed book, Wikimedia Commons has a photograph of many of them with a licence, and Wikipedia has a first paragraph. Other catalogues have photographs too, but nobody says under which licence.

Asking sends names and ISBNs from somebody's library to a third party. And a wrong person's face beside a name is worse than an empty circle.

## Decision

1. **Off until an administrator switches it on.** The switch says what is sent, and to whom: names of authors to the Wikimedia Foundation, and ISBNs of their books to Open Library, which the Library asks about books already. Readers' browsers never ask either of them for anything.
2. **For one person, somebody looks and picks.** "Look up" shows whom Wikidata knows by that name, and who wrote one of their books according to its ISBN, with dates, occupation, photograph and first paragraph. Whoever looks after the authors picks the person, and chooses what to take over: photograph, text, dates, the number in Wikidata.
3. **For all, a job goes through the list at a gentle pace.** It takes something over by itself only when two ways lead to the same entry: the name, and the ISBN of one of their books. Open Library's record of the book names its author, and the record of the author has the number in Wikidata. Wikidata itself knows the ISBN of few books. Where somebody has noted the number of the entry here, that is enough. Everything else waits as a suggestion, to be picked or put away. It asks for each person once.
4. **Nothing that somebody wrote or uploaded is replaced.** The job fills empty places only. A person who is linked to an account of the site shows what that account says, and is left out.
5. **The photograph is copied**, in one of the widths that Wikimedia offers, into the folder of the author. A page of the library then works without Wikimedia and tells it nothing about readers.
6. **Credit and licence are stored with what was taken, and shown with it**: the maker, the licence with its link, and the page it came from, below the photograph and below the text on the person's page. If somebody changes the text, the line says "based on" instead of "from". It goes when somebody says that the text is their own now, or empties the field.
7. **The browser names what to take and never sends it.** As with the details of an item (ADR-0222), the server keeps what it found for an hour and takes it from there.
8. **The text is in the language of the library**, or in English if Wikipedia has no article in that language. It is the first paragraph as it stands, not a rewriting.
9. **Requests say who asks**: the program, its version and the address of its project, as Wikimedia's rules want it. One request at a time, a pause after each, and a longer one whenever the service asks for it.

## Consequences

- A person with a common name and no printed book under an ISBN gets a suggestion, never a photograph by itself.
- Text from Wikipedia is under CC BY-SA. The line below it is not decoration and cannot be switched off.
- Wikidata's entries change. What was taken stays as it was until somebody looks again.
- A photograph that is deleted at Commons stays in the library until somebody takes it off.

## Alternatives considered

- **Showing Wikimedia's photographs from its own servers.** Then Wikimedia learns who reads what, and a renamed file leaves a hole.
- **Photographs from Open Library.** No licence is stated for them.
- **Taking over by name alone.** Namesakes are common, and the better known one is found first.
- **A summary written by a language model.** Nobody could say where a sentence came from.
