# Reading apps

The catalogue can be browsed and downloaded from reading apps such as KOReader,
Readest, Librera and Thorium, over OPDS 1.2. The decisions behind it are in
[ADR-0192](adr/0192-reading-apps.md).

## Switching it on

An administrator turns on **Reading apps** in Library Management. It is off by
default. Each approved member can then make a password for each of their apps in
**My Library**. A password opens only the catalogue feed and what it offers, is
shown once and can be withdrawn on its own. Switched off again, the addresses no
longer exist and the passwords are kept.

The site needs pretty permalinks. Use HTTPS: without it the password travels in
the clear, as the login does.

## The two addresses

Both sit below the catalogue page. If that page's slug is `library`:

| Address                 | Who sees what                                                                                                |
| ----------------------- | ------------------------------------------------------------------------------------------------------------ |
| `/library/opds/`        | Asks for your user name or email and an app password, and shows what you may download on the website         |
| `/library/opds/public/` | Never asks, ignores passwords and cookies, and shows what a visitor gets. Only where the catalogue is public |

The feed has the newest works, all titles by title, and search.

## Adding the catalogue to an app

Add an OPDS catalogue with the full address of your site followed by one of the
paths above. For the first one, give the user name as well as the password.

- **KOReader:** add it in the OPDS catalogue screen, with user name and password.
- **Readest:** add it among the OPDS catalogues; it sends the password from the start.
- **Librera:** add it as an OPDS catalogue; it sends the password when the site asks, which the first address does.
- **Thorium:** add it as a catalogue feed; it signs in from the site's authentication document.

## What a feed leaves out

- works without a document file that you may download (audio, video and
  subtitles are not documents here);
- files at outside addresses, because an app might send your password there;
- material that belongs to a course;
- parts whose type is hidden from the catalogue.

A page holds thirty works at most and can hold fewer, because what you may not
download is removed after the page is read. There are no covers and no lists by
author, topic, collection or shelf yet.

## If downloads fail

File addresses end in the format, such as `.pdf` or `.epub`, because some apps
read the type from it. A web server rule that serves such endings only from disk
will answer 404 before WordPress is asked; let requests below the `opds` path
reach WordPress. Encrypted files are always sent whole.
