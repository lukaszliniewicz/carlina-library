# ADR-0216: The uploads of a closed library open with a key of the day

**Status:** Accepted.\
**Date:** 2026-12-28\
**Depends on:** ADR-0202, ADR-0211, ADR-0213

## Context

In a library of its own (ADR-0211) books are behind the login, but covers were not. WordPress keeps pictures in its uploads folder and the web server gives them out without asking anybody, so whoever knew the address of a cover could fetch it, and a cover's address contains the title. Asking WordPress for each picture would close that, at the price of starting WordPress a hundred times for one page of the catalogue, on machines that are often small.

## Decision

1. **The web server compares, WordPress decides.** Whoever is logged in gets a cookie with the key of the day. Apache looks the key up in a list, without starting PHP, and gives out the folder or refuses. The key is made from the site's own secrets and the date, so nothing is stored for it. The cookie's name is made from the library's address, because browsers do not tell two ports of one computer apart.
2. **The key of yesterday still opens,** for pages that stay open over midnight. Any page or request afterwards brings the new one.
3. **A public library has no keys.** The list says `public`, and everybody sees the pictures as before.
4. **When in doubt, closed.** The list is empty after a start and is removed when it cannot be written. Every request that reaches WordPress compares it, and the health check does so twice a minute, so an old key ends on time in a library that nobody visits. Requests change it one at a time and by what the database says at that moment, so one that began before the library was closed cannot open it again. When the list can be neither written nor emptied, the health check fails.
5. **A browser asks before it shows its copy,** because somebody else may sit there next. That costs a short answer for each picture, without PHP.
6. **Whoever has no key gets another address.** A site can say through the filter `free_library_uploads_closed` that the web server keeps the uploads from this person. The Library then gives covers and files the addresses that ask for themselves, which it had already for private works. Such an address of a cover holds for a day, since pages stay open and pictures are fetched when they are scrolled to, and it asks each time whether the person may still see it. So a link shows the cover of its book until the link ends. Reading apps always had an address of their own for covers.
7. **The same door for names.** In a closed library the REST addresses answer a visitor only where a link, an invitation or an address with a key of its own leads: `shared`, `invitation`, `items`, `media`, `reader` and `downloads`, which decide for each work. The others, for example the lists of collections and categories, want a login.

## Consequences

- One key opens every upload whose address somebody knows, not only what this person may see. It keeps strangers out; it does not separate the members of a library from each other. Private works never had a plain address.
- An account that is taken away can still fetch pictures it knows the address of, for two days at most.
- A program that logs in with a password of its own gets the addresses that ask for themselves for covers and files. Photos of authors have no such address, so it cannot fetch those.
- A site icon that the owner chooses lies in the uploads too, so the login page of a closed library cannot show it.
- An ordinary WordPress site stays as it is: there the web server belongs to somebody else.

## Alternatives considered

- **WordPress for every picture.** Simple and exact, and too slow for a page full of covers.
- **Signed addresses for every cover.** Each answer would carry other addresses, so a browser could keep nothing, and the web server would need a module to check them.
- **Keeping the covers with the private files.** The same cost as asking WordPress, and every place that shows a cover would have to change.
