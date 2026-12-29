# ADR-0221: A library of one's own starts differently

**Status:** Accepted.\
**Date:** 2026-12-29\
**Depends on:** ADR-0060, ADR-0182

## Context

The Library was built for organisations that publish to many readers. Somebody who keeps their own books in it found a page for recommendations to nobody, an invitation to feature works on a front page that only they see, and texts about "the public". What they missed was a quick way to say what they thought of a book: the only stars belonged to a public review.

## Decision

1. **A library is for own use when it is a person's and its catalogue is for members.** Both are answers that the setup asks for already. A person who publishes to everybody counts as any other publisher. A library from before the setup, which never answered, counts as before.
2. **That decides only what a switch starts with.** Until somebody chooses, a library for own use has personal ratings and no recommendations, and any other library the reverse. Whoever sets a switch has decided, and changing the kind of library later does not change it back.
3. **Recommendations can be switched off as a whole** (`recommendation_settings.used`). Then there is no page, filter, menu entry or question in the form for them, and none can be made. A work that was recommended stays in the catalogue as any other. What was recorded about it stays stored, a form that is saved meanwhile does not touch it, and it is a recommendation again when they are switched on.
4. **Highlighting is offered where highlights are shown.** The button in the menu of a work comes with the switch for highlights, which is off to begin with.
5. **A personal rating is one to five stars and nothing else.** Nobody but the person sees it, it needs no review, and it is not part of the average of the reviews. It is given on the page of a work or in the menu of its card, shows on the card, and the catalogue can be sorted by it.
6. **Each rating is a record of its own in the person's WordPress user data** (`_free_library_rating_{item}`). It needs no table, two at once do not overwrite one another, and WordPress deletes it with the account. In a network of sites, each site has its own. It goes with a work that is deleted, and the tools for personal data export and erase it.
7. **A work goes into the catalogue at once in a library for own use, and becomes a draft elsewhere.** Both buttons are always there; the kind of library decides which comes first.
8. **Texts say what is true in every library.** "In the catalogue" serves where "publicly available" was wrong for a closed one. The kind of library is asked only where the sense differs.

## Consequences

- Existing libraries of organisations change in nothing until somebody sets a switch.
- An existing library for own use loses its page for recommendations with the update. What was recommended is in its catalogue, and Settings bring the page back.
- Sorting by rating looks up one record for each work of the list. In a catalogue of some thousand works that is not felt.
- A rating stays when its owner loses sight of the work, as a bookmark does, and can still be taken away.

## Alternatives considered

- **Reviews without a text.** They would be public, count in an average, and go through moderation.
- **A choice "personal or community" that changes texts and features together.** One would have to learn what it does. Single switches say it themselves.
- **Asking about each switch in the setup.** Three more questions, before anybody has seen what they are about.
