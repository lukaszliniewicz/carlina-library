# ADR-0237: A box highlights a passage

**Status:** Accepted.\
**Date:** 2026-12-30, PDF and DjVu 2026-12-31\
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
7. **In PDF and DjVu the words come from the invisible text over the picture of a page.** It is a heap of runs, each at
   its place, without a word about lines or paragraphs. `readerPdfMarker.ts` puts them together: a gap much wider than a
   space ends a line, so that columns and the cells of a table stay apart; more room, letters of another size or a line
   that ends early begin a new paragraph. A word divided at the end of a line is kept whole, and the figure of a footnote
   after a sentence is left out. Recognised text has a measure of its own, because each word is only as high as it looks.
   Where columns stand side by side, the one in which the box begins is meant, and another one when the box covers half of
   it. A box belongs to the page on which it begins: running heads and page numbers stand between two pages.
8. **In a PDF the glass scrolls along with the pages,** so that a wheel and two fingers still move them.
9. **Escape lets go of one thing at a press,** the nearest first: the box that is being drawn, which is not saved then; an
   open window or a selection; the chosen highlight; the marker itself.

## Consequences

The marker works in every format the reader opens; MOBI and AZW3 are read as EPUB. A page that is a picture has no words to
highlight. The marker says so, and offers a note on the page instead. The kept text of a PDF is as good as what the file
holds, and recognised text brings its mistakes along. In Hebrew and Arabic many files hold the letters in the order of the
page and not of the reading. The kept text is then the wrong way round, and a box over several lines can light up
other sentences than it should. A highlight lies in one chapter, also where two share a view, and in
a PDF on one page. When a page is loaded again in the very
moment in which a highlight is under way, it can be saved twice, because the list that is looked through does not show
it yet; somebody then deletes one.
