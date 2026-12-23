# ADR-0192: Reading apps, a password for each app and the catalogue over OPDS

**Status:** Accepted.\
**Date:** 2026-12-23\
**Depends on:** ADR-0181

## Context

Reading apps such as KOReader, Readest, Librera and Thorium can browse a library, download from it and, some of them,
keep the place a person has reached. They ask for an address, a user name and a password, and keep the password on the
device. An account's own password, or a WordPress application password, would give a lost e-reader everything its owner
may do. KOReader's sync could not use either: it sends only the MD5 of the password, never the password.

## Decision

1. **The Library makes a password for each app.** It opens the catalogue feed, its covers, its downloads and the reading
   position, at addresses of their own, and nothing else: no other route of the site recognises it. It has 16 characters
   out of 32 that are hard to confuse (80 random bits), is shown once, and can be withdrawn on its own.
2. **What is stored** is the SHA-256 of the MD5 of the password, so that one value serves both ways of signing in. That is
   enough for a random secret of this length; it would not be for a password a person made up.
3. **The password finds the account, and the user name has to match it** (the login name or the e-mail address, without
   regard to case). The account must still be an approved member each time.
4. **Everything is off until an administrator turns on "Reading apps"** in Library Management. Then every approved member
   may connect up to 20 apps in My Library. Off again, the addresses do not exist and the passwords are kept.
5. **Two addresses.** `<catalogue>/opds/` always asks for the password, because some apps send it only when asked and
   others stay a visitor when a page opens without. `<catalogue>/opds/public/` never asks, ignores credentials and
   cookies, and lists what a visitor may download. It exists only where the catalogue is public.
6. **OPDS 1.2, always.** Some apps prefer 2.0 when a server offers it; one format is enough for all of them.
7. **The site's own rules decide.** The feed reads the catalogue through the service the website uses, as the person the
   password belongs to, and each file is decided again when it is fetched. Left out: works without a file this person
   may download, files at outside addresses (the app might send the password there), and material that belongs to a
   course. A part of a larger work is listed by itself, under the title of the whole and its own, because it is the part
   that has the file. A part whose type the website's catalogue hides is listed only where the whole has no file, as the
   issues of a periodical, and only to someone who sees the whole in the catalogue. Such a whole stands for its parts in
   topics, collections and saved works too.
8. **Wrong passwords are limited** to 10 in ten minutes for a user name from one address, and 60 for the address alone.
   A user name is never locked for everybody, or a stranger could shut a member out.

## Consequences

- A page of the feed can hold fewer works than the others. The link to the next one stays right.
- On a site without HTTPS the password travels in the clear, as the login does. The screen says so.
- A site with plain permalinks has no such addresses. The screen says so too.
- A site behind a proxy that hides visitors' addresses counts all wrong passwords as coming from one.
