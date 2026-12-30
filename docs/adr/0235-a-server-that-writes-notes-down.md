# ADR-0235: A server that writes notes down

**Status:** Accepted.\
**Date:** 2026-12-30\
**Depends on:** ADR-0234

## Context

Notes can be spoken since ADR-0234, and the reader's own device writes them down. That costs a download of about 35 MB for
each group of languages, some memory, and patience on an old telephone. There are seven groups with 21 languages. Whoever
runs a speech model on a server of their own, or has an account with a service, has more languages and better text.

## Decision

1. **An administrator can name one server** that understands `POST …/v1/audio/transcriptions`, the way of OpenAI, which
   audio.cpp, Speaches, LocalAI and others share: its address, the name of a model, and a key if it wants one. The library
   tries it with a second of silence and keeps only a server that answers with a text. The key is sealed as the one of a
   bucket is, and goes to no other server than the one it was given for.
2. **It stands beside the device and never takes its place.** Among the languages somebody can speak there is one more
   entry, "Any language, by" and the name of the server. The library does not change from one to the other by itself.
3. **A person agrees before the first recording goes there,** once on each device and again when the server is another one.
   The text says that this library keeps no recording, and that whoever runs the server may. Each recording says which
   server its speaker agreed to (scheme, host and port), and the library compares that with the settings before it sends
   anything. So nothing goes to a new server from a page that was opened before the change: the note names the new one,
   and asks.
4. **The sound goes through the library,** which has the key, and not from the browser to the server. It is sent when
   somebody has finished, as WAV with one channel and 16,000 samples a second, since not every server takes what browsers
   record. Two minutes at most: 3.8 MB, less than the 8 MB that PHP takes unless it is told otherwise.
5. **What could not be sent is not lost.** The recording stays in the note until it has been written down or somebody
   throws it away.
6. **There is a measure.** One recording at a time for each person and two for the whole library, and an hour a day for
   each person, which the filter `free_library_speech_minutes_a_day` changes. A recording on which the server did no work,
   because it was not reached or refused it, is not counted. The count is a transient: a brake, not a bill. Only somebody who logged in in a browser can
   send one; application passwords cannot.
7. **HTTP without encryption is possible for this server alone,** where its host and port both stand in
   `CARLINA_LIBRARY_ALLOWED_HOSTS` (`LIBRARY_PRIVATE_HOSTS` in the container). Speech servers of one's own often speak
   nothing else, and stand beside the library. The settings say that the way is not encrypted.

## Consequences

- The language is not sent. These models find it out, and one that is wrong about it would not be helped by a list that
  the library cannot know.
- A recording waits in the memory of PHP while the server works, for 55 seconds at most, because web servers often end a
  request after 60. On four cores of a desktop without a graphics card, audio.cpp with Parakeet needed 2 seconds for 13
  seconds of speech and 27 for two minutes. Where it takes longer than 55, only shorter notes can be written down.
- The text appears only at the end, not in parts, and a failure in the middle leaves none.
- A web server in front of PHP that takes less than 4 MB refuses longer recordings. The note says that the server could
  not write it down, and keeps the recording.
