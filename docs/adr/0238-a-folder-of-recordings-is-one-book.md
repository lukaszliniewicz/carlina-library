# ADR-0238: A folder of recordings is one book

**Status:** Accepted.\
**Date:** 2027-01-01\
**Depends on:** ADR-0174, ADR-0175, ADR-0198, ADR-0210

## Context

Most audiobooks are not one file with chapters but a folder of files, one or more for each chapter. Until now the Library
made no works of sound files at all, and had it done so, a book of 40 files would have been 40 works. The scan read every
file whole for its hash, which for a shelf of audiobooks means fetching tens of gigabytes to learn a few kilobytes.

## Decision

1. **A recording is one version, and its other files are versions behind it.** The first file is the version that readers
   see, share and keep their place in. The others have the readiness `part`, which no list, search, feed or download
   shows. `recording_parts` holds the order, the length and the chapters of each file. A file stays a version, so that
   links to a source, copying, reviewing a change and taking back work for it as they are.
2. **Time is that of the whole recording.** The place somebody is at is one number of seconds, and the chapters run
   through. Where the files have no chapters of their own, each file is one. The player has one audio element and changes
   its address at the end of a file; `GET /reader/assets/{id}?part=n` gives each file under the rights of the version.
   A phone that plays behind a locked screen goes on, because nothing waits for a timer or for a new page.
3. **Two sliders, made for a thumb:** the chapter and the whole recording. While one is dragged only the times move, and
   the chapter under the thumb is named; the recording jumps when the thumb lets go. After a jump "Back to" leads to where
   one was. Nothing on the page moves when names or buttons come and go.
4. **The scan reads recordings by short pieces.** Size and a sample of the beginning, the middle and the end stand in for
   the hash of the whole file; the evidence then names the sample twice, and whoever compares content compares samples.
   Tags, chapters, length and the picture are found by their place in the file. On a server far away this is a handful of
   short requests for a file, and a request that fails is tried again later and is not held against the file.
5. **What makes one book.** The playable files of one folder are one recording when they name the same album or none, no
   two authors without an album, and no more than a thousand, and their lengths are known. Discs are told apart by their tag or the end of the album's name. The order is the disc, then
   the number in the tags when every file of the disc has one of its own, otherwise the names as people sort them. Files with albums
   or titles of their own, as in a folder of talks, stay works of their own. An e-book beside the recording is the same work.
   "Separate the files" in the review divides e-books and recordings first, and a single recording into its files.
6. **`metadata.json` of Audiobookshelf counts more than the tags,** because somebody has looked after it: title, authors,
   narrators, series, publisher, year, language, ISBN and description. It is read and never written. Without an album the
   name of the folder is the title.
7. **"Audiobook" is a type, "Narrator" a role.** Both are added once to libraries that exist. Where the type was removed
   since, such works are books.
8. **A file that came later** to a folder whose book is in the catalogue is proposed for that book and takes its place in
   the order. The files that the book has keep theirs, also where one was moved to another folder since; if the new one
   would change that, it goes to the end. So does a file that could not be read at first, once it can be.

## Other ways

- A table of recordings beside the versions: every rule about access, links, copies and taking back would have been
  written a second time.
- Joining the files into one M4B on the server: it writes hundreds of megabytes for each book and changes nothing for the
  better that the player does not do.
- Handing the browser a playlist (HLS): Chrome and Firefox play none without a library of their own, and files in MP3 or
  Opus would have to be cut up first.
- A hash of the whole file, made slowly in the background: it would still fetch every byte once.

## Consequences

- A change in a recording that keeps its size and all three samples is not noticed.
- A place is a number of seconds from the beginning. When a file joins or leaves in the middle of a book, or one is
  exchanged for a longer one, the places behind it are off by its length, and the list of chapters helps to find back.
- `CD1/` and `CD2/` are two folders and so two books. They are named after the folder around them, and nothing joins them yet.
- WAV and FLAC play, but the scan leaves them out: their tags are another format each, and audiobooks seldom use them.
- A recording of several files can be heard, but neither downloaded nor copied to another item; there is no one file to
  give.
- The pause between two files is as long as the next one takes to open, about a second on a phone.
- An older version of the Library shows the first file of such a book alone. The rows behind it stay, and are there again
  after the next update.
