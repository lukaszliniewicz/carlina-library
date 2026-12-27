# ADR-0213: Links for people without an account

**Status:** Accepted.\
**Date:** 2026-12-27\
**Depends on:** ADR-0017, ADR-0211\
**Amends:** the secret links that private works, collections and bookmark lists had before

## Context

Every private work, collection and bookmark list was given one secret link when it was made, whether somebody asked for it or not. It had no name and no end, nobody could see who had used it,
the browser of everybody who could open the work received it, and taking it from one person meant taking it from all. In a library that shows strangers only its login page it did not work at all.

## Decision

1. **A link is made when somebody asks for one.** It opens one work, one collection or one bookmark list, has a name ("Anna") and a last day, a month ahead unless another is chosen; a link without an end is possible. As many as needed, so that each person can have their own and one can be ended without the others.
2. **The library keeps only a fingerprint of it.** The address is shown once, when it is made. Its secret part stands behind the `#`, so no server on the way sees it in a request for the page, and travels in a header of its own afterwards. In a query string, a form or a shortcode it is nobody's.
3. **A link opens what its maker may pass on, asked anew every time.** An owner may pass on their private works, editors and administrators everything that is published. A link rests while its maker may not share the work any more, and a collection's link shows only the works that its maker may share. Drafts stay closed.
4. **One decision.** The policy that decides about every item asks about the link once, in one place. Pages, covers and files get their addresses from it, and those stop working when the link ends. Lists, search, comments, the feed for reading apps and other people's works do not know links.
5. **A page of its own,** `<library>/shared/`, before a theme or a closed door has a say. It carries nothing of the library but the work: no menu, no name of the library, no people, no login. Every link that opens nothing gives the same answer, whatever the reason.
6. **They can be found again.** Whoever made a link sees it beside the work with its last day and when it was last used, to the hour. Editors and administrators see all of them in one list, and an agent can do what the person it works for can.
7. **Earlier links go on working** until somebody ends them. They are no longer made, and ordinary answers no longer contain them.

## Consequences

- The database gets a table with the next version. Until then no link can be made.
- A link needs a published page for the catalogue and readable addresses, because there is nothing to open without them.
- Whoever has a link can pass it on. Its use is not counted by person, and no address of a visitor is kept.
- What a work only points to, such as a video at another address, stays open there after the link has ended.

## Alternatives considered

- **A guest account for every person.** It tells who reads what, which a loan to a friend does not need, and asks the friend for a password.
- **A password on a link.** One more thing to send by the same way as the link; the last day and ending it do more.
- **The secret in the path or the query.** Then it is in the logs of every server on the way and in the history of the next page.
