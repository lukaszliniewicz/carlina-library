# ADR-0211: A library of its own

**Status:** Accepted; built in parts.\
**Date:** 2026-12-27\
**Depends on:** ADR-0017, ADR-0018, ADR-0179, ADR-0190\
**Amends:** ADR-0019\
**Added to:** 2026-12-29 (the name in the bar, point 2)

## Context

ADR-0019 decided that a person without a WordPress site can start the Library as a package: WordPress, a database, the plugin and a small theme.
Nothing of it was built, and it does not say how such an installation is updated, backed up, reached or closed to strangers. A trial with an empty WordPress showed what is missing:
the Library stands in a narrow column under another header, nobody can log out from it, WordPress's sample page is the start page, and the tables follow an update only when somebody opens the administration.

## Decision

1. **A theme of its own, for sites that are only a library.** It gives the application the whole window and styles the login page. It holds looks and nothing else, has its own version and ZIP, is built from
   the same tag, and is never installed or switched on by the plugin.
2. **The plugin offers what a site's header offers elsewhere, and a theme asks for it by name.** `carlina-library-account-menu` adds a menu with the person's name, their profile, the people, WordPress's administration for those who may, and "Log out".
   `carlina-library-name` puts the library's name into the same bar, on every page and as a way to the catalogue; the large heading above the catalogue then goes, and its description stays unless it is switched off.
   `carlina-library-start-page` leads the bare start address to the catalogue when WordPress would show its blog there, and a login that names no destination as well. Any theme can declare either. The plugin never asks how it is installed.
3. **The catalogue keeps an address of its own,** `/library/` in the package. ADR-0019 wanted the root of a site as well. With the catalogue as WordPress's front page its inner addresses do not work yet; that is a
   later part, and until then the start address leads on.
4. **Tables can be brought up to date by a command,** `wp free-library upgrade`, with the same steps, order and lock as the administration uses.
5. **The program is sealed in the image.** WordPress, plugin and theme are in the image and cannot be changed from inside; a new version of any of them is a new image. What runs is what was tested. The image is rebuilt for security
   releases, and it is not recommended to others before that happens by itself. Extra WordPress plugins cannot be added.
6. **Three containers:** the web server, the same image as worker for background jobs, and MariaDB. SQLite is not supported, because the plugin relies on row and named locks.
7. **Backup is part of the first image,** and takes database, files and keys together. Going back to an older version means restoring the backup made before the update, since an older version does not recognise a newer database.
8. **Closed until it is set up, and then as the owner says.** The first visitor needs a code from the log to become the owner. A private library shows strangers the login page: no names of works, of the library or of people. What only the package needs for this lives in
   a must-use plugin of the image, not in the plugin or the theme.

## Consequences

- An ordinary site changes nothing: without a theme that asks, there is no menu and no redirect.
- Somebody with ordinary web hosting gets the same look with the plugin and the theme on an empty WordPress.
- Covers and previews stay readable for whoever knows their exact address (ADR-0202). In the package ADR-0216 changed that.
- Settings that only the host may make (folders, private hosts, the key for other servers) come from the environment and are written as constants, so the plugin reads them as before.

## Alternatives considered

- **WordPress updates itself inside the container.** Better for a forgotten installation, but what runs then differs everywhere, and the web server may change its own program.
- **One container with everything** is simpler to look at and harder to update and to repair.
- **The account menu in the theme.** Then it would need the application's colours, languages and focus handling a second time.
