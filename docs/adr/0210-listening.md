# ADR-0210: Listening

**Status:** Accepted; implementation is recorded separately.\
**Date:** 2026-12-26\
**Depends on:** ADR-0174, ADR-0193, ADR-0209

## Context

The Library stores recordings and offers them as files to download. Nobody can listen to one where it lies: there are no chapters, the place is forgotten, and the phone does not go on where the computer stopped.

## Decision

1. **A page of its own, `/listen/{version}`.** The text reader is about pages and text. The new page asks the reader's endpoint (`GET /reader/versions/{id}`), so the same rules
   decide who may listen, share links and waiting editions included, and no new route needs a rule of its own. It is an ordinary page of the application, with the site around it.
2. **Which files:** MP3, M4A, M4B, Ogg, Opus, WAV and FLAC; not encrypted (they answer no ranges), not YouTube, not a link to another site. Whether one plays is the browser's to say.
3. **Chapters come from the file and stay there.** The Library reads them when the page opens and remembers the answer for the same bytes. It reads little: box and frame headers, never the sample table or a picture.
   They are not a contents list with times. Wrong chapters are corrected in the file.
4. **Short answers.** A browser asks for everything from a point on and stops reading when it has enough; the PHP process behind it would wait for hours. Such a request for a recording gets at most 1 MiB, about two
   minutes at 64 kbit/s, from Chrome, its relatives and Firefox, which then ask for the rest. WebKit does not: in GNOME's build of it a jump landed at the end of the short answer or ended the recording. Every
   other browser, and a request that names its end, is therefore answered in full. Tried with M4B and MP3 files of one and twelve hours in Chrome and Firefox, and of one hour in WebKit on Linux. Not tried on an Apple device.
5. **An address that runs out** would interrupt a recording that is not public every five minutes. The address of somebody signed in carries the session's nonce and no signature: it goes on with
   their session, the rights are read again for each piece, and it is of no use to anybody else. Only one that came by a share link is signed as well, for the link's permission. A visitor's holds for 15 minutes, the longest there is. After that the page asks for a new one and goes on at the same second.
6. **The place** is kept in `reading_progress` with the format `audio` and a locator in seconds. It is private, as reading places are, and in the personal export. Notes on a recording are not offered.
   A page that stood still asks where the person has gone on since before it plays, and one that could not read the saved place does not write over it. When two devices play at once, or one was
   without a connection, the later save counts, as in the text reader. Lists of places name recordings only for clients that ask
   (`with_recordings=1`), because earlier ones refuse a format they do not know.
7. **Editions of a recording** come back by the command of ADR-0209, with the voice named, and readers are told that a synthetic voice reads them.

## Other ways

- A player inside the text reader: more to carry for both, and little in common.
- Chapters as a reviewed contents list with time targets: it would touch the contents editor, search, MCP and every older version that reads a list, for something nobody edits by hand. It can still become that.
- A redirect to the storage's own address: files on the server and on Drive have none that we could give out, and the rights would be checked only once.
- Audio servers or packaged streams: a second store to run, for what a file and ranges already do.

## Consequences

- Each MiB is a request of its own, so a long book means a few hundred short requests in place of one that lasts as long as the listening.
- Opening a recording for the first time costs a few reads of the file, on Drive or a bucket a few requests.
- A tab of the earlier text reader is not disturbed: recordings are listed apart from the text files.
- Playing on while one browses, playlists of several files, audio in the feed for reading apps, notes at a time and a transcript that follows are left out until somebody misses them.
