# Carlina Library

Carlina Library turns a WordPress site into a library that people can browse and
read. You add books, articles, journals and recordings; visitors find them in a
catalogue and read them in the browser, keeping their own highlights, notes and
bookmarks as they go. You decide who sees each thing: everyone, your members, a
group, a few named people or only you.

![The catalogue of a small demo library: search, filters, and the first results shown as cards with their covers](docs/images/catalogue.png)

You can try it without installing anything:
[open the demo in WordPress Playground](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/lukaszliniewicz/carlina-library/main/playground/blueprint.json).
The demo runs entirely in your browser with a few sample books. It is meant for
browsing and reading: Playground stores its data in SQLite, which the plugin
does not support yet, so editing may not work there
([more about the demo](playground/README.md)).

## Who it is for

Carlina Library is written for two kinds of people, and one installation can
serve either:

- **Organisations, communities and publishers** that look after a collection
  for their members or the public: an association's archive, a journal with
  its back issues, a small publisher's list.
- **Scholars and readers** with a research library of their own: books,
  articles and scans, read in the browser with notes and citations, and shared
  with nobody or with a few colleagues.

The setup starts from a library type, from **Just for me** to
**For an organisation**. The choice only fills in ordinary settings, so
every installation runs the same code and receives the same updates.

## What it does

|                                                                                                             |                                                                                                       |
| ----------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------- |
| ![An item page with its cover, author, reading and download options, and description](docs/images/item.png) | ![The reader with a chapter of an EPUB open and the contents panel beside it](docs/images/reader.png) |

- **A catalogue with depth.** Books, articles, journals and their issues, works
  published in several parts, tables of contents with their own contributors,
  and editions and translations linked to one another.
- **Reading in the browser.** EPUB, PDF, MOBI, AZW3 and DjVu, with highlights,
  notes, citations and the place you stopped; video and audio with captions.
  Each reader's notes and progress stay private unless they choose to share
  them. An administrator can let people speak their notes: the text is written
  down on their own device, and no sound leaves it, or by a server that the
  administrator names and each person agrees to.
- **Listening in the browser.** A folder of MP3, M4B or Opus files becomes one
  audiobook with its chapters, its reader and its cover, and details that
  Audiobookshelf wrote beside it are taken over. The player keeps your place on
  every device, goes on behind a locked screen, and has a sleep timer.
- **Your books in a reading app.** Members can browse, search and download from
  KOReader, Readest and other OPDS apps, with a password of its own for each app,
  and KOReader and Readest share your place in a book with the reader here. An
  administrator turns this on.
- **Access that fits.** A new library publishes nothing until you say so.
  After that, each item or collection can be open to the public, to all
  members, to a group or to one person, and secret links are there when you
  need them.
- **More than one language.** Titles and descriptions can be translated and
  reviewed, and the catalogue and reader are available in Dutch, German,
  Hindi, Hungarian, Japanese and Polish as well as English.
- **Collections you can show anywhere.** A collection can be embedded in any
  post or page as a list or a carousel.
- **Community features** when BuddyPress is installed: group libraries,
  activity and notifications.
- **Help from AI assistants, under your control.** An assistant connected
  over MCP can search, catalogue and organise, always with the permissions of
  the person it works for. The translations it drafts wait for review.
- **Files you can account for.** Administrators see where each stored file is,
  how large it is and what uses it, and which files nothing uses any more.
- **Your data stays yours.** There is no hosted account and no telemetry, and
  the whole catalogue can be exported in an open, documented format.

It is deliberately not a lending system with DRM, a library management system
with loans and circulation, or an OCR or conversion engine. Those jobs belong to
other tools; the Library records where a file came from.

## Where it is going

The aim is a library that a single scholar and a large organisation can both
run on an ordinary WordPress host, with the same code: private by default,
complete without any outside service, and never holding anyone's books or data
hostage. Heavier work such as importing thousands of files, making an audiobook
or turning a scan into an EPUB should happen in separate, optional helpers, with
an editor deciding what gets published.

The next steps, roughly in order:

1. **Getting material in.** Folders on the server, Nextcloud, WebDAV and S3
   storage can be scanned and added as drafts; this is experimental and has to be
   proven on large libraries. Since 1.7.198 everything found can be added and
   published in one go, the library can be looked at by its folders, and a
   folder can be made a collection. Since 1.7.199 DjVu, MOBI and AZW3 files are
   taken too, and since 1.7.200 they can be read in the browser. Since 1.7.201 a
   whole folder can be uploaded from a computer, a folder in Google Drive can be
   a source, and assistants can send files.
2. **Moving a catalogue.** Reading apps can use the Library, and lists of books
   exported by other programs can be imported; the import is experimental.
3. **Storage.** Administrators can see every stored file and what uses it, keep
   files in an S3 bucket, move them between the server, Google Drive and that
   place, copy the files of a source into the Library, and delete what nothing
   uses. This came with 1.7.192. Since 1.7.201 that place can be a Nextcloud or
   another WebDAV server.
4. **A deeper catalogue.** Papers and chapters in the search, with a page for
   everybody a table of contents names; a record of where each file came from;
   new issues of a periodical that start with what they share; and Library
   Doctor, which lists what is broken, odd or missing. This came with 1.7.193.
   Since 1.7.198 the page of an item shows where its details and its cover came
   from, and can look them up again, and since 1.7.201 authors can get a
   photograph and a few lines from Wikimedia.
5. **Derived editions.** EPUBs made from scans, audiobooks and translated
   editions, produced by external tools and brought back with a record of how
   they were made. An EPUB made from a PDF and an audiobook made from a text
   can be brought back, looked at and published, and recordings can be listened
   to in the browser. This came with 1.7.194; translated editions come later.
6. **A library of its own.** A container image and a Docker Compose file with
   everything in it, for people without a WordPress site. It
   [starts with one command](docs/CONTAINER.md) and asks one person two
   questions before it is ready. This came with 1.7.195. Since 1.7.196 a library
   can move between it and an ordinary WordPress site, and the image is
   ready-made. Since 1.7.197 its settings help to connect an assistant, and a
   [guide](docs/ACCESS.md) says how others reach it over the internet; a listing
   on WordPress.org follows.
7. **Sharing.** Links with a name and an end for people without an account,
   invitations, and comments that can wait for approval or be off. This came
   with 1.7.195. Since 1.7.197 each person can be limited to chosen collections
   and categories, and since 1.7.200 the accounts of a small library are looked
   after in the library. Since 1.7.201 the people of a family or a household can
   each keep books of their own in one library.
8. **Assistants on WordPress's own foundations.** Moving the MCP server onto
   the WordPress Abilities API, if a trial shows it works as well.

## Getting started

No WordPress site? With Docker you can start
[a library of your own](docs/CONTAINER.md) with one command. The rest of this
section is about the plugin on a site you already have.

### What you need

WordPress 6.9 or later and PHP 8.2 or later, with MySQL 8.0 or later, or MariaDB 10.6 or later.

PHP needs its `mbstring` extension; without it the plugin stays inactive and says
so. Most hosts already have the others that it uses: `ZipArchive` and
`DOM` for EPUBs, `OpenSSL` for encrypted and private files, `fileinfo` for
checking uploads and `cURL` for fetching covers and talking to Google. A few
optional extras make it better: `Imagick` or Poppler (`pdftoppm`, `pdfinfo` and
`pdftohtml`) for PDF previews and outlines, `cwebp` for lighter cover images and
`GD` as a fallback for image work. Without an optional extra the Library still
runs and says which feature is missing when someone asks for it.

To point the plugin at a particular Poppler installation, add this to
`wp-config.php` (`pdftoppm` and `pdfinfo` must be in the same folder):

```php
define( 'FREE_LIBRARY_PDFTOPPM_BINARY', '/absolute/path/to/poppler/pdftoppm' );
```

Set it to `false` to use Imagick only.

### Installing

1. Download `free-library.zip` from the
   [latest release](https://github.com/lukaszliniewicz/carlina-library/releases).
   Each release also carries `SHA256SUMS.txt` and a software bill of materials.
2. If you want to check the download, run `sha256sum -c SHA256SUMS.txt`, or
   verify its build provenance with
   `gh attestation verify free-library.zip --repo lukaszliniewicz/carlina-library`
   (the same for `carlina-library-app.zip`, if you use it)
   ([details](docs/RELEASING.md)).
3. In WordPress, go to **Plugins > Add New > Upload Plugin**, choose the ZIP,
   then **Install Now** and **Activate**.

The plugin works with your existing theme and leaves it as it is.

If the site is only a library, also install `carlina-library-app.zip` from the
same release under **Appearance > Themes**. With this theme the Library fills
the window, the start address and the login lead to the catalogue, and the bar
gets a menu with your profile, the way into WordPress and **Log out**.

New versions appear among WordPress's own updates, with the same button. For
that WordPress asks GitHub twice a day for the latest release
([what is sent, and how to stop it](docs/EXTERNAL_SERVICES.md)).

After updating the plugin, `wp free-library upgrade` brings its tables up to date
at once. Without it this happens when somebody next opens wp-admin.

### Setting it up

After activation, a notice on the Dashboard and in the list of plugins leads to
the setup. (It is also at `/?free_library_manage=1&tab=settings&section=setup` on
your site.)

![The guided setup asking for the library type](docs/images/setup.png)

For a library **just for you** it asks for the name and where your books are, and
one button does the rest: visitors have to sign in, comments are off, and the
catalogue gets a page. All of it can be changed in the settings, and "Decide
everything myself" leads to every question.

For the other types, seven short questions cover the library type, who can see
it, its name, where you have books already, the catalogue page and the roles that
look after it. Nothing on your site changes before the last one, where each
change has its own button. You can stop and come back later, and until you finish
you can take back everything but the library type, the name and the description.

The same setup in one command, for scripts and assistants, while a library is
not set up yet:

```bash
wp free-library setup --type=personal_vault --name="My library" --user=<administrator>
```

A library can move later, with its accounts, notes, files and links, to another
WordPress or into the [container](docs/CONTAINER.md) and back:
`wp free-library move pack ~/library.tar` writes it into one file.

**Advanced setup** shows the same changes in full, with what each preset does and
where a change stands. Running the setup again on a library that is already set
up adjusts it without replacing anything.

The catalogue lives on an ordinary page with the `[free_library]` shortcode; the
setup can create that page or use one you already have. It can also be your
site's front page: it keeps its own address then, and the start address leads
there. Then add your first
items, or look books up by ISBN, and arrange them in collections. A new library
publishes nothing until you open something up.

### Embedding a collection

Every collection has its own page in the catalogue.

![A collection's page in the catalogue, with a collage of its covers and the items below](docs/images/collection.png)

**Embed Collection** in the collection manager gives you a shortcode that shows
it in any post or page as a list or a carousel:

```text
[free_library_collection id="123" display="carousel" width="90vw"]
```

`limit` (1 to 100) and `item_ids` (up to 100) narrow what is shown. Embedding
never grants access: visitors see only what they are already allowed to see.
[MCP.md](free-library/MCP.md#collection-embed-shortcodes) describes every
option.

### Optional connections

| Connection            | What it adds                                                                                                 | How to switch it on                                                                                                                         |
| --------------------- | ------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------- |
| BuddyPress            | Group libraries, activity and member directories                                                             | Install BuddyPress; the Library notices it                                                                                                  |
| Google Drive          | Keeping files and covers in Drive                                                                            | Add a Google OAuth client in **Settings**, then connect the Drive account                                                                   |
| YouTube               | Uploading and playing videos, with captions                                                                  | Add YouTube OAuth credentials in **Settings**, then connect the account                                                                     |
| Google Books          | Book details for cataloguing                                                                                 | Add a Google Books API key; without one, Open Library is used                                                                               |
| An AI assistant (MCP) | Searching, cataloguing and organising through an assistant, and [taking in a library](docs/WITH_AN_AGENT.md) | Create an Application Password for the assistant's user and point the MCP client at `https://your-site.example/wp-json/free-library/v1/mcp` |

[External services](docs/EXTERNAL_SERVICES.md) lists every outside service the
plugin can contact, what it sends and how to turn it off.

## About the name

The product is called Carlina Library, but the plugin keeps its older technical
name, `free-library`, wherever changing it would break existing sites: the
plugin folder and ZIP, the text domain, the REST namespace `free-library/v1`,
the `[free_library]` shortcodes, and the stored tables, options and code
prefixes. [ARCHITECTURE.md](ARCHITECTURE.md#names) explains each one.

## Help and support

Carlina Library is looked after by one maintainer, on a best-effort basis, and
only the latest release is supported. If something does not work, please
[open an issue](https://github.com/lukaszliniewicz/carlina-library/issues) with
the version, what you did, and what you expected to happen. Please report
security problems privately, as [SECURITY.md](SECURITY.md) describes.

Further reading:

- [CONTRIBUTING.md](CONTRIBUTING.md) on contributing and the conduct expected
- [ARCHITECTURE.md](ARCHITECTURE.md) on how the plugin is built and why
- [API_REFERENCE.md](free-library/API_REFERENCE.md) on the REST API, with a
  route index, filters and constants
- [MCP.md](free-library/MCP.md) on the MCP server and its tools
- [READING_APPS.md](docs/READING_APPS.md) on the catalogue in reading apps (OPDS) and keeping your place in them
- [SUPPORT_MATRIX.md](docs/SUPPORT_MATRIX.md) on what has been tested
- [RELEASING.md](docs/RELEASING.md) on how releases are made and verified

## Development

The PHP plugin lives in `free-library/`. The editor and reader are written in
TypeScript and React in `src/` and built into `free-library/build/`. Tests are in
`tests/`, and architecture records, inventories and support evidence in `docs/`.

You need Node.js 22.22.2 or later in the 22 series, 24.15 or later in the 24
series, or 26 and later (24.18.0 is the version the project is tested with), and
PHP 8.2 or later. Install the locked dependencies:

```sh
npm ci
composer --working-dir=free-library install
composer --working-dir=tools/phpstan install
composer --working-dir=tools/phpcs install
```

The everyday commands:

```sh
npm run build            # build the assets into free-library/build
npm test                 # JavaScript and PHP contract and regression suites
npm run quality          # formatting, lint, types, cycles and audits
npm run check:phpstan    # static analysis (also check:phpstan:strict)
npm run check:phpcs      # coding standards
npm run zip              # the installable plugin archive
```

The baselines in `docs/inventory/` record existing debt and may only shrink;
[STATIC_ANALYSIS.md](docs/STATIC_ANALYSIS.md) has the details.

Translations use WP-CLI 2.12.0 and GNU gettext. The i18n script finds WP-CLI
through `--wp-cli`, the `FREE_LIBRARY_WP_CLI` variable, or a
`wp-cli-2.12.0.phar` under `~/.local/share/free-library-tools/` (or
`$XDG_DATA_HOME/free-library-tools/`):

```sh
npm run i18n:update      # refresh the template after changing messages
npm run i18n:merge       # bring the language files in step with it
npm run i18n:compile     # check the language files and build MO and JSON files
npm run i18n:check       # confirm everything is current
```

`npm run zip` also needs Python 3, Info-ZIP (`zip` and `unzip`), GNU gettext
and WP-CLI 2.12.0, and stops if one of them is missing.

### Server folders (experimental)

The Library can read books from a folder on the server and leave them there. It
needs the import tables, which `wp free-library source-schema apply --yes` creates,
and folders named in `wp-config.php`:

```php
define( 'CARLINA_LIBRARY_SOURCE_ROOTS', array( 'books' => '/path/to/books' ) );
```

```sh
wp --user=<administrator> free-library sources add-folder --alias=<alias> [--folder=<path>] --label=<label>
wp free-library sources list
wp --user=<account> free-library sources scan <source-id>
wp free-library sources status <source-id>
wp --user=<account> free-library sources cancel <source-id>
```

The account needs the right to manage sources (`free_library_manage_sources`),
which administrators have. `scan` records which files a folder holds, or joins the scan already open for
it, and wakes the background job runner. On a host without a working WP-Cron,
run `wp free-library jobs work` after it. A completed scan is followed by
analysis, in the same background jobs: each new or changed file is read for its
format, fingerprints and metadata, and `status` counts the files waiting,
analysed, unsupported and failed. PDF metadata needs Poppler. From Calibre's
`metadata.opf`, translators and editors are taken as such, and the tags come
along. Then the files of
each folder are grouped into works and compared with the catalogue; `status`
counts the resulting proposals: new works, works the catalogue seems to have,
new files for an item, and copies. `cancel` ends an open scan. A scan never
changes the files and adds nothing to the catalogue.

Library Management has a Sources tab for the same work, for whoever may manage
sources: an administrator creates the tables there and adds a folder, and whoever may manage sources can scan, stop, pause and resume.
There the works that a scan found are also reviewed: a person corrects them,
skips them, puts files together, and adds works to the Library as drafts, one or
all at once. A draft reads its files from the folder, is seen only by people who
look after the Library until it is published, and can be taken back as long as
nobody has worked on it. The tab uses the REST routes under
`free-library/v1/sources` and `free-library/v1/source-proposals`; see the
[API reference](free-library/API_REFERENCE.md).

Books on somebody's own computer come in the same way: with "Upload a folder" an
administrator sends a whole folder, subfolders included, from the browser. It
becomes a source of its own, is scanned once, and its files then move to where
uploads go. An upload that breaks off goes on where it was.

Once works from a source are in the Library, whoever may manage sources also finds
**Folders** in the menu: the same works by the folders their files lie in, one
level at a time. "Make a collection" turns a folder into a collection, with the
works of its subfolders or without.

Each later scan is also compared with what is already in the Library. A moved or
renamed file is followed to its new place, and a deleted one is marked missing.
A changed file is accepted for a draft or a private item and held for review on
a published one; a file that looks like another book is held for either. If a
scan fails to find many files at once (a disk that is not mounted looks like
that), nothing is marked until someone confirms it, on the Sources tab or with
`wp --user=<account> free-library sources confirm-absent <source-id>`.

A source can be scanned by itself, every day or every week. This is off until
somebody chooses it on the Sources tab or with
`wp --user=<account> free-library sources schedule <source-id> <off|daily|weekly>`,
and it needs WP-Cron to run.

A source can also look up missing details online, which is off until somebody
turns it on there or with
`wp --user=<account> free-library sources lookups <source-id> on`: the DOI or
ISBN of a waiting work goes to `doi.org` or Open Library, and the answer fills
what the file does not say. See [external services](docs/EXTERNAL_SERVICES.md).

An administrator can remove a source on the Sources tab or with
`wp --user=<administrator> free-library sources remove <source-id>`, after seeing in
numbers what goes and what stays. The files stay where they are. The source goes
with its password, its scans, its works in the review and the drafts that nobody
has edited. Published and private items and edited drafts stay without
their files, and have a list of their own below the sources. If the same folder
is added again, the review offers its files for them.

### Catalogue files (experimental)

A list of books kept elsewhere can be imported on the Sources tab: a CSV export
of Calibre, Goodreads, LibraryThing, StoryGraph or a spreadsheet, or a RIS or
BibTeX file of a reference manager such as Zotero, EndNote, Mendeley or JabRef.
It needs the import tables only; no folder or key in `wp-config.php`. An
administrator uploads the file, sees what the Library makes of it (encoding,
separator, heading row, what each column is, and the first works) and may
correct that before importing. In a RIS or BibTeX file the fields have names, so
only the encoding can be corrected. A spreadsheet has to be saved as CSV first. A
file may be up to 10 MB, or what the server accepts if that is less, with up to
20,000 works; records without a title are left out and counted. Ratings, notes,
reading status and other personal columns are not read.

The file is read in the background, in the same jobs as a scan, so it needs
WP-Cron or `wp free-library jobs work`. Each work then waits for review like a
scanned one, without a file: it can be corrected, skipped, added as a draft and
taken back, but not ignored, attached to an item, merged or split. A work that
the catalogue seems to have is shown as such, and nothing in the catalogue
changes. An import can be removed like any source; the works that were added
stay as they are.

The uploaded file is kept in the Library's private folder and deleted when it
has been read or the import is discarded, or after a day if nobody went on with
it. That folder is `free-library-private` beside the folder of the website. If
PHP may not write there, name another one outside the website with
`FREE_LIBRARY_PRIVATE_MEDIA_DIR` in `wp-config.php`.

### Nextcloud and WebDAV folders (experimental)

A folder on a Nextcloud, or on another WebDAV server, can be a source too. The
Library reads the files from there when a reader opens them, and changes nothing
on the server. The site needs PHP's cURL extension and a key in `wp-config.php`,
with which it encrypts the passwords for other servers. The Sources tab offers a
ready line, and `openssl rand -base64 32` makes a key as well:

```php
define( 'CARLINA_LIBRARY_SECRETS_KEY', '<32 random bytes in base64>' );
```

Keep the line: with another key, every server has to be connected again. On the
Sources tab an administrator chooses "Connect a Nextcloud", types its address and
allows access on the Nextcloud's own page. The Library gets an app password of
its own, which can be withdrawn in the Nextcloud at any time, and sees what that
account sees. Another WebDAV server is connected with a login name and a
password; it has to send parts of files (byte ranges) and say when a file has
changed (ETags). The same works on the command line, with an app password:

```sh
wp --user=<administrator> free-library sources add-webdav --address=<address> --login=<name> --password-file=<file|-> [--folder=<path>] --label=<label>
```

Only HTTPS and public addresses are allowed. A server on a private network has to
be named:

```php
define( 'CARLINA_LIBRARY_ALLOWED_HOSTS', array( 'cloud.internal' ) );
```

Everything said above about scans, reviews and later changes holds for these
folders as well. A scan reads each new file once, so the first one of a large
collection takes time.

### S3-compatible buckets (experimental)

A folder of a bucket (Amazon S3, Backblaze B2, Wasabi, a storage server of your
own and others that speak the S3 protocol) can be a source in the same way. It
needs the same key in `wp-config.php`. Make an access key that may only list the
bucket and read its files, and choose "Connect S3 storage" on the Sources tab.
The address is the one your provider names for its S3 service; the region and how
the bucket is addressed are found out, and the region can be given where that
fails. On the command line:

```sh
wp --user=<administrator> free-library sources add-bucket --address=<address> --bucket=<bucket> --access-key=<key> --secret-file=<file|-> [--region=<region>] [--folder=<path>] --label=<label>
```

The storage has to send parts of files (byte ranges) and honour `If-Match`.
Everything said above about scans, reviews and later changes holds here too.

### Folders in Google Drive (experimental)

Once the library is connected to Google Drive (Settings, "Google account"), a
folder in "My Drive" can be a source: choose "Use Google Drive" on the Sources
tab. There is nothing to log in to, since the connection for uploads is used, and
the Library only reads there. Shared drives, shortcuts and documents written in
Google Docs are left out. Two files of one name in a folder are told apart by
their number in Drive, in brackets behind the name. On the command line:

```sh
wp --user=<administrator> free-library sources add-drive --folder=<path> --label=<label>
```

A Google project whose consent screen is "in testing" ends every connection after
seven days, and with it the reading of these books. Publish it before you rely on
a source there; for your own use Google need not verify it.

Everything said above about scans, reviews and later changes holds here too.

### Where uploaded files are kept

An uploaded file is private, on the server and in Google Drive, and readers get
it through the site, which asks each time who may read the item. On the server
it lies in `free-library-private`, beside the folder of the website. If PHP may
not write there, name another folder outside the website with
`FREE_LIBRARY_PRIVATE_MEDIA_DIR` in `wp-config.php`. Without one, uploads to the
server work only in a library that visitors may read. In Google Drive it lies in
the folder "Free Library private uploads", which the plugin makes at the first
upload. You can let people into that folder by name, but do not share it by its
link or with a domain: the plugin then refuses further uploads. The folder chosen
in the settings holds the files that anyone may open.

### Keeping files in a bucket or a Nextcloud

New files can also be stored in a bucket or a Nextcloud, in place of the server
or Google Drive. On the Files tab choose "Change" beside the line that says where
new files are stored, connect one of them, then press "Put new files here". Both
need the same key in `wp-config.php`, and there is one such place at a time.

A bucket needs an access key that may list, read, write and delete. In a
Nextcloud, or on another WebDAV server, the Library makes a folder of its own,
"Carlina Library", in the one that you choose. An account that is only for the
Library is safest. Neither place may be one that a source reads. Both have to be
private: the Library tries that, and readers get every file through the site.

The files that items offer to read can be moved there and back, on the same tab
or on the command line. Covers, subtitles, course documents and files of the
media library stay where they are.

```sh
wp --user=<administrator> free-library files move <id>... --to=<server|google_drive|bucket|nextcloud>
```

The originals stay, listed as not used, until somebody deletes them.

## Licence

Carlina Library is free software, licensed under the
[GNU General Public License, version 2 or later](LICENSE). Copyright (C)
2024-2026 Lukasz Liniewicz. The release ZIP includes components under the
Apache License 2.0 (PDF.js, localforage and the Google API client), so the
plugin as distributed is conveyed under version 3 of the GPL or later. Each
release carries an inventory of its components and their
[licence notices](free-library/THIRD_PARTY_NOTICES.md).

Carlina Library was originally developed for the International Association for Religious Freedom, whose [library](https://iarf.net/library/) runs on it.
