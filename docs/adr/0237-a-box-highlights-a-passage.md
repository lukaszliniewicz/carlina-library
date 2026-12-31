# ADR-0237: A box highlights a passage

**Status:** Accepted.\
**Date:** 2026-12-30\
**Depends on:** ADR-0236

## Context

To highlight a passage on a phone, somebody presses long, drags two small handles to the right letters and finds a
button. That is enough work to let the thought go. A highlight does not have to be exact to the letter: what matters is
that the passage is found again.

## Decision

1. **A marker can be turned on, and then one rough box highlights.** While it is on, a sheet of glass lies over the page.
   A drag draws a box, the words it means light up while it is drawn, and lifting the finger saves them. One finger
   draws, two still zoom. On touch screens the marker has the place of "Note" in the bar at the bottom, and "Note" is in
   the "More" menu; elsewhere it stands beside it, and the H key turns it on and off when nothing is selected.
2. **The words follow a rule, and the box is only a hint.** On one line it is the words the box touches. Over several
   lines it is every sentence of which at least half is inside, filled up by three lines at most. Sentences seldom begin
   where a line does, and saving a few words too many is better than losing some. `readerBoxWords.ts` holds the rule and
   knows nothing of books.
3. **A tap goes through the glass,** to links, notes, saved highlights and the page's edges, with the browser's own click.
   Only a link gets it inside the chapter's frame. The others get it outside, where Safari hears it as well: it calls no
   listener in a frame that may run no scripts (WebKit bug 218086). A swipe turns no page while the marker is on, since
   it is a box.
4. **It is an ordinary highlight.** Its place carries `made: "box"`, so that somebody who tidies up later knows which ones
   were drawn roughly, and a `mark` of its own.
5. **Saving is out of sight and loses nothing.** Each highlight goes out at once and may outlive its page. What does not
   get through stays in this tab, is shown as not saved yet, and goes out when the connection is back or with the next
   one. Before anything is sent a second time, the saved ones are looked through for its `mark`. What the server
   refuses is shown with its reason.
6. **One line in one place** says what became of a box, with "Add note" and "Undo". A note is an extra that somebody may
   leave out. While it is written nothing closes its form but the person who writes, and on a phone it takes the room
   that the keyboard leaves.
7. **Escape lets go of one thing at a press,** the nearest first: the box that is being drawn, which is not saved then; an
   open window or a selection; the chosen highlight; the marker itself.

## Consequences

The marker works in EPUB, and in MOBI and AZW3, which are read as EPUB. PDF and DjVu follow with the same glass, rule
and outbox; they need their own way of listing the words of a page. A page that is a picture has no words to
highlight. A highlight lies in one chapter, also where two share a view. When a page is loaded again in the very
moment in which a highlight is under way, it can be saved twice, because the list that is looked through does not show
it yet; somebody then deletes one.
