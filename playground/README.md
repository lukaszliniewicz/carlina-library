# WordPress Playground demo

`blueprint.json` starts a WordPress Playground site with Carlina Library
installed, a catalogue page, six short works with covers and one public
collection. It is meant for trying the plugin in a browser, not for
development.

## What the blueprint does

- Pins PHP 8.2 and WordPress 7.1.
- Installs and activates `free-library.zip` from the latest release of the
  public repository.
- Writes `playground-compat.php` as a Playground-only mu-plugin (see the
  SQLite note below).
- Opens the site signed out; the administrator screens use the Playground
  default `admin` / `password`.
- Runs `seed.php`, which uploads the demo EPUBs with their covers, creates the
  catalogue items, publishes their tables of contents and puts four of them in
  a collection.

The release ZIP is required: `free-library/vendor/` is not tracked, so a plain
git checkout is not installable. The blueprint follows the latest release, so a
blueprint change that depends on newer plugin code must ship with that release.

## Try it

The public link uses the documented `blueprint-url` form:

```text
https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/lukaszliniewicz/carlina-library/main/playground/blueprint.json
```

`raw.githubusercontent.com` serves the JSON with `Access-Control-Allow-Origin: *`.
The release asset is another matter: `github.com` and its release download
hosts do not send CORS headers, so Playground retries cross-origin blueprint
resources through its CORS proxy (`https://wordpress-playground-cors-proxy.net/`,
the deployed `php-cors-proxy` from the Playground repository). That proxy
streams responses up to 100 MB, which is ample for this plugin ZIP.

## How the seed works

Activation already creates the Catalogue page and sets
`free_library_page_id`. The seed then uses the plugin's own REST services:

- `POST /free-library/v1/uploads/file` stages each EPUB as a canonical media
  version through the uploads controller.
- `POST /free-library/v1/items` creates the items and claims those versions.
- `POST /free-library/v1/collections` and `PATCH /free-library/v1/collections/{id}/items`
  create the collection and its membership.

No content is written with direct SQL. There is one storage repair: on SQLite
the plugin's shared-access index promotion (`ALTER TABLE ... RENAME INDEX`)
is unsupported, so the seed replaces the already verified staging unique index
with its canonical name using portable DDL, then reruns the plugin's own
migration and readiness probe.

## SQLite note

WordPress Playground runs WordPress on SQLite, while the plugin targets
MySQL 8.0+ or MariaDB 10.6+. `playground-compat.php` is installed as an
mu-plugin for the demo and maps a closed set of MySQL-only probes to SQLite's
real state: `@@SESSION.autocommit`, the SAVEPOINT/RELEASE/SHOW ERRORS
transaction probe, `GET_LOCK`/`RELEASE_LOCK`/`IS_USED_LOCK`,
`COMMIT AND NO CHAIN NO RELEASE`, `CONNECTION_ID()`, one collection session
token and `JSON_CONTAINS_PATH`. The seed also replaces the plugin's verified
shared-access staging index with its canonical name, because SQLite has no
`RENAME INDEX`.

This is a demo accommodation, not a support claim. Read paths used by the
screenshots work; other write paths may still assume MySQL. It is not part of
the plugin ZIP.

## Regenerate the files

```sh
node playground/make-demo-epubs.mjs
node playground/build-blueprint.mjs
node playground/build-blueprint.mjs --check
```

`make-demo-epubs.mjs` writes `demo/*.epub` from the original sample texts and
renders their covers with Playwright Chromium. `build-blueprint.mjs` embeds the
EPUBs, `seed.php` and `playground-compat.php` into `blueprint.json`. The sample
texts and cover designs are original to this repository and carry the plugin
licence.

## Screenshots

`capture-screenshots.mjs` takes the README screenshots from a running demo:
the catalogue, one item, the reader, the collection and the administrator's
Installation setup screen. It uses the repository's Playwright Chromium in a
light colour scheme at 1280x800 with a device scale factor of 2, and writes to
`docs/images/`. If `oxipng` or `pngquant` is on `PATH`, the PNGs are compressed
afterwards.

```sh
node playground/capture-screenshots.mjs http://127.0.0.1:9400
```

## Test locally

Requirements: Node 22 or 24, PHP 8.2+, Composer, WP-CLI 2.12.0, Info-ZIP and
GNU gettext.

```sh
npm ci
composer --working-dir=free-library install
FREE_LIBRARY_WP_CLI=/path/to/wp-cli-2.12.0.phar npm run zip
python3 -m http.server 8791 --directory dist &
node playground/build-blueprint.mjs \
  --plugin-url http://127.0.0.1:8791/free-library.zip \
  --output ./blueprint.local.json
npx @wp-playground/cli@3.1.71 server \
  --blueprint=./blueprint.local.json --port=9400
```

Open <http://127.0.0.1:9400/catalogue/>. For a headless check, use
`run-blueprint` instead of `server`; it exits when the blueprint finishes.

## Sources

Read on 19 December 2026:

- [Blueprints](https://developer.wordpress.org/playground/blueprints/)
- [Steps](https://developer.wordpress.org/playground/blueprints/steps/)
- [Resources References](https://developer.wordpress.org/playground/blueprints/steps/resources/)
- [Using Blueprints](https://developer.wordpress.org/playground/blueprints/using-blueprints/)
- [`php-cors-proxy`](https://github.com/WordPress/wordpress-playground/tree/trunk/packages/playground/php-cors-proxy)
- [`@wp-playground/cli` on npm](https://www.npmjs.com/package/@wp-playground/cli) (3.1.71)
