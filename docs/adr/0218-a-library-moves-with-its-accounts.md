# ADR-0218: A library moves whole, with its accounts and keys

**Status:** Accepted.\
**Date:** 2026-12-28\
**Depends on:** ADR-0211, ADR-0217

## Context

Somebody who began with the plugin on an ordinary WordPress may want the image later, because it needs less care. Somebody who began with the image may want a WordPress with other plugins. The catalogue export (JSON, CSV, MARC) does not help with either: it holds works, and neither the readers with their notes and places nor the files, the links and the stored passwords for other servers. A backup of the image holds all of that, but only the image could read it.

## Decision

1. **One kind of file in both directions.** `wp free-library move pack` writes a site's library in the form of the image's backup, and `./library restore` takes it. `wp free-library move unpack` takes such a file, or a backup of the image, into a WordPress.
2. **What moves:** WordPress's own tables and the Library's, with all accounts, pages and settings; everything in the uploads folder and in the private folder; the keys of `wp-config.php`, because logins, share links and stored passwords depend on them. What stays: the tables of other plugins, other plugins and the theme themselves, and folders of books on the old server.
3. **Everything is made ready beside the site, and changes places in one step.** The tables are read in under names of the run, so nothing of the site, or of another WordPress in the same database, is touched. There they get the prefix and the server's own settings. Then the files are copied and the keys written and read back, and one `RENAME TABLE` puts all tables in place. Whatever fails before that leaves the site as it was, its keys and files included: every file that the run brings is noted, with a copy of the one it replaces. An interruption waits between the keys and the tables. Only when the process is killed at that moment, as by a power failure, does the site keep the new keys with its old tables. Then its `wp-config.php` lies in the folder of the run, beside the packed file.
4. **A site is only replaced when it is new:** one account, and no works, texts or private files of its own. The database as it was is kept beside the file.
5. **The packed file opens everything,** so it cannot lie in the website's folder, and only its owner can read it. Keys are read as text, written without being part of a command, and accepted by the image only in the one form that a library writes.
6. **Only a file one made oneself should be taken in.** The database client runs nothing but SQL, a table that is not a library's is refused, and links are not followed. That protects against the wrong file and not against one that somebody made to do harm: it brings its own administrators and files, as any backup does.

## Consequences

- An account keeps its password, its notes and its place in every book. Everybody has to log in again only if the address changes.
- An ordinary site brings all its accounts and pages, also those that have nothing to do with the Library. They can be deleted afterwards.
- What lies behind a link in the uploads comes along as files, because on the new server the link would lead nowhere.
- It takes WP-CLI, GNU `tar` and `mysqldump` on the ordinary site. Where a host offers none of them, a copy of the site on another computer can be packed.
- A network of sites cannot be packed, because its accounts and keys belong to all of them. Nor can a site whose accounts lie in tables with names of their own, which another site may share.

## Alternatives considered

- **Moving only works and files, and making the accounts again.** Notes, places, loans and links belong to accounts, so they would be lost.
- **Reading the tables in under their own names and renaming them one by one.** The first version did that. It took tables of a neighbour whose prefix began alike, and a failure in the middle left neither site.
- **Taking a library into a site that is in use.** Two sets of accounts, numbers of works and settings would have to be joined. The import of a catalogue is the way for works alone.
- **A button in the settings.** A web request ends after a minute or two on many hosts, and a library with its files is often larger than what it can send.
