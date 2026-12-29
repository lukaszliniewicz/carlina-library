# ADR-0222: Where details came from, and others in their place, from the page of an item

**Status:** Accepted.\
**Date:** 2026-12-29\
**Depends on:** ADR-0040, ADR-0204

## Context

The Library reads a title from an e-book, a year from the first pages of a PDF and a publisher from a catalogue on the web. It keeps a record of that (ADR-0204), but showed it only inside the form for editing, for the item as a whole, and without the cover. Somebody who saw a wrong title or a poor cover had to open the form, search for the book there, and take over everything that was found, the names of translators included.

## Decision

1. **A dialog on the page of the item**, "Details and cover", for whoever may edit it. It shows each detail with the place it came from. A recommendation of a group goes back for approval when its form is saved, so there only editors have it.
2. **It says only what it knows.** Each record keeps a short mark of the value that was written. If the value still has that mark, the place is named. If it has another, the dialog says that it was changed since. For records from before there were marks it compares with what was read from the file, and where that does not settle it, it says where the detail came from when the item was added.
3. **A look in the book catalogues on the web**, by ISBN, or by title where there is none or no catalogue knows it. What was found is shown as it is, with its cover, before anything is chosen.
4. **A person chooses what is replaced.** A detail that is empty is ticked to begin with. One that would be replaced is not, nor is a cover.
5. **The browser names the details and never sends their values.** The server keeps what it found for an hour, for the person and the item, and takes the values from there. So a record that names a catalogue is true, and no address for a cover comes from outside.
6. **Nobody's change is overwritten unseen.** Each chosen detail is sent with the mark that the person saw. If one has changed meanwhile, nothing is saved and the dialog shows the new state. Changes to other details do not matter.
7. **A catalogue names authors only.** Only credits with the role of author are replaced; translators, editors and others stay. The form for editing now does the same when a book or an article is taken over there.
8. **What is taken over gets a row in the record of origins**, with the catalogue of each detail. A usual save writes none. The form for editing goes on showing the record of when the item was made.

## Consequences

- A cover is fetched before the item is changed. If it cannot be had, nothing is changed, and the person may leave it out.
- Articles, videos and other works that the book catalogues do not know show where their details came from and offer no lookup. A lookup by DOI is not part of this.
- Detail by detail, the dialog can be right about one and silent about another. That is better than a guess.

## Alternatives considered

- **Sending the values from the browser**, as the form does. Then a record would only claim that they came from a catalogue.
- **A record of every save.** It would grow with each correction of a comma and answer a question that nobody asked.
- **Replacing everything and offering a way back.** The person sees too late what was lost.
