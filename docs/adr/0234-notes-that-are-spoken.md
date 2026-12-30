# ADR-0234: Notes that are spoken

**Status:** Accepted.\
**Date:** 2026-12-30\
**Depends on:** ADR-0231

## Context

A note beside a book is typed, which is slow on a telephone and hard for some people. Browsers have a speech recognition
of their own, but not all of them, and most send the sound to the maker of the browser. A note on what one reads is
private here, and what is said should be no less so than what is written.

## Decision

1. **Speech becomes text in the reader's own browser.** The program is TinyASR (Apache-2.0), less than 1 MB of WebAssembly
   from a fixed commit, which ships with the package. No sound goes to the library or to anybody else, and none is kept.
   What is saved is the note.
2. **The languages are packs of 32 to 39 MB, and an administrator gets them.** The server fetches a pack from the same
   commit in pieces of 8 MB, compares its SHA-256 with the one in the code, and puts it in the open upload folder, since
   it is a public file. Without a pack nobody sees a microphone, so an update changes nothing by itself.
3. **Whoever speaks chooses the language.** Finding it out would take another model and is wrong now and then. The language
   of the page comes first, and then what the person spoke last on this device.
4. **The browser asks before it loads a pack.** It says how many MB, keeps the pack in a store of its own, and takes away
   what the library no longer offers. The part of the page that listens is loaded only with the first press.
5. **The microphone is heard as it is.** The packs were trained on such sound. Where a device gives only silence that way,
   it is opened once more with the improvements of the browser. It keeps its own sampling rate, because some devices are
   silent at another, and a small script beside the sound brings it to 16 kHz.
6. **Text is written while somebody speaks,** in a worker, so that there is less to wait for at the end. It appears when
   they stop, where the cursor is. One note takes at most five minutes. The worker goes after a minute without use.
7. **Nothing takes the place of a note that somebody is speaking.** The page can be turned. Whatever would close the note
   or put another in its place (marking a passage, a key, another note, the other tab, another format, the way out of the
   book, and in My Library another search or filter) has to wait, and the note says that it is still listening. Cancel,
   Escape and a press outside ask first, as with typed text. When the note goes all the same, the microphone goes off,
   and a text that comes late is dropped. Only one note at a time has the microphone.
8. **When writing breaks off, what was understood is kept.** It goes into the note with a sentence about it, and the
   worker is not used again.

## Consequences

- Browsers give the microphone only to pages with HTTPS, and to `localhost`. Elsewhere there is no button.
- A site whose headers forbid the microphone (`Permissions-Policy`) or WebAssembly (`Content-Security-Policy`) has to
  allow them first. The note says so when somebody presses the button.
- A pack takes about 100 MB of memory while somebody speaks. On a computer of 2026 the text is ready a few seconds after a
  short note; old telephones take longer.
- A tablet that is turned so far that the notes move to another place on the screen loses what is being said, as does
  leaving the page. Typed text is kept there.
- The library does not correct what was written down. It is in the note, where its author can.
- A program on a server of one's own can come beside this later. It would not take over by itself, because then the sound
  would leave the device.
