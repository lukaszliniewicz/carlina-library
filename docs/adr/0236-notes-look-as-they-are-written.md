# ADR-0236: Notes look the way they are written

**Status:** Accepted.\
**Date:** 2026-12-30\
**Depends on:** ADR-0234

## Context

A reader's note is plain text with a few signs: `**bold**`, `*italic*`, `- ` and `1. `. A saved note showed what the signs
stand for. The field in which it was written showed the signs, also after somebody pressed the button for bold. The
field was two to four lines high and did not grow, which spoken notes made plain.

## Decision

1. **The field shows bold words bold and lists as lists.** It is made of Tiptap, which the package has already for the
   descriptions of items. It knows bold, italic and two kinds of lists, and no lists in lists, so that Tab goes on to the
   next control.
2. **A note stays the text it was.** Nothing is migrated, and searches, exports, assistants and older versions read notes
   as before. `readerNoteText.ts` is the only place that reads and writes the signs. Opening a note changes nothing;
   the first change writes its signs in the usual way (`+` becomes `-`, and `1)` becomes `1.`). Numbers stay the ones that
   were written, also `24.` followed by `31.`, and so does the space in front of a line of a list.
3. **What only looks like a sign gets a backslash,** and only where it would be misread: `2 \* 3 \* 4`, `\- 5 degrees`.
   A backslash that stood before a star in an older note is still a backslash, except where somebody had written
   `\*word\*` as in Markdown: that now shows its stars alone, which is what it meant.
4. **Pasted text comes without its looks,** and signs in it count. What was copied from a note keeps its looks.
5. **The reader loads the field a moment after the book,** for those who may keep notes, because a phone opens its keyboard only
   in answer to a touch. Where the field has not come within three seconds, or cannot be had, a plain field takes its place
   until the note is closed, and shows the signs.
6. **The field grows with its text,** up to a part of the screen. On a touch screen the note on marked text fills the
   screen: the passage, the field with all the room there is, and the two buttons at the bottom.

## Consequences

The part of the package that the descriptions and the notes now share is about 400 kB (120 kB on the way). A visitor who
may not keep notes never loads it. An older version of this library shows the few backslashes as they are.
