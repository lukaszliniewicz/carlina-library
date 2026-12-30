# External services

Carlina Library runs on your own WordPress installation and keeps its own data
there. It contacts an outside service only for the features below. This page
lists every one, what starts it, what it sends, and how to stop it. It matches
the code in this repository.

## Contacted without an administrator's setting

These calls can happen on a fresh installation, usually because a person used a
feature or a page showed an avatar or a cover. Only the look for a new version
happens by itself.

| Service                   | Host                                           | What starts it                                                                                                                                                                                                      | What is sent                                                                                                                                                                                                        | How to stop it                                                                                                                          |
| ------------------------- | ---------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------- |
| GitHub                    | `api.github.com`                               | WordPress looks for updates, twice a day and when an administrator opens the page of updates. An update that is installed comes from `github.com`.                                                                  | To look: the server's IP address and `Carlina-Library/<version>` as the user agent, not the site's address. To fetch an update: what WordPress sends with every update, its own user agent with the site's address. | `add_filter( 'free_library_update_check', '__return_false' );` Then the site no longer hears of new versions. The container never asks. |
| Open Library              | `openlibrary.org`                              | A signed-in person searches books (`GET /searches/books`). It is used when no Google Books API key is set, or when the search explicitly asks for it, or when page one of an automatic search has no Google result. | The search words, author or ISBN, the page number, and the server's IP address. No account, user ID or API key.                                                                                                     | Block the host with the `pre_http_request` filter below, or do not use book search.                                                     |
| Open Library covers       | `covers.openlibrary.org`                       | A book search result shows a cover, or a member with the `upload_files` capability imports a book with a cover.                                                                                                     | The cover ID in the image URL; the browser or server IP address.                                                                                                                                                    | Block the host, or do not search or import books with covers.                                                                           |
| OpenAlex                  | `api.openalex.org`                             | A signed-in person searches articles (`GET /searches/articles`).                                                                                                                                                    | The search words, author name or DOI, the page number, and the server's IP address. No key.                                                                                                                         | Block the host with the `pre_http_request` filter below, or do not use article search.                                                  |
| Google Books cover images | The image host in the URL Google returns       | A book search result shows a Google cover.                                                                                                                                                                          | The image URL and the browser's IP address.                                                                                                                                                                         | Block the host, or do not use Google Books results.                                                                                     |
| YouTube player            | `www.youtube.com/iframe_api`                   | A page mounts a YouTube video player. The script is loaded in the browser.                                                                                                                                          | The page's origin, the browser's IP address and user agent.                                                                                                                                                         | Do not attach YouTube videos, or block the host.                                                                                        |
| YouTube embed             | `www.youtube-nocookie.com`                     | The visitor plays a YouTube video.                                                                                                                                                                                  | The video ID, player settings (language, captions, origin), the browser's IP address. The nocookie host limits cookies until playback starts.                                                                       | Do not attach YouTube videos, or block the host.                                                                                        |
| Gravatar                  | `secure.gravatar.com` (WordPress core decides) | Any avatar is displayed: comments, collection sharing, the digest, item and author pages. WordPress builds the URL from the user's email hash.                                                                      | A hash of the user's email address, the image size, and the browser's IP address. The plain email address is not sent.                                                                                              | Turn off avatars in **Settings > Discussion**, or replace the avatar URL with a plugin or the `get_avatar_url` filter.                  |
| Google Drive thumbnails   | `drive.google.com`                             | A digest item with a stored Drive cover ID (`thumbnail_gdrive_id`) displays its thumbnail.                                                                                                                          | The Drive file ID and the browser's IP address.                                                                                                                                                                     | Replace or remove the stored Drive cover.                                                                                               |
| Search result thumbnails  | The provider image hosts above                 | Book search results are displayed.                                                                                                                                                                                  | The cover URL and the browser's IP address.                                                                                                                                                                         | Block the hosts, or do not display book search results.                                                                                 |

To block the server-side calls that use the WordPress HTTP API, add a filter in
a small site plugin or `functions.php`:

```php
add_filter(
    'pre_http_request',
    function ( $response, $args, $url ) {
        $blocked = array( 'openlibrary.org', 'api.openalex.org' );
        foreach ( $blocked as $host ) {
            if ( false !== strpos( (string) $url, $host ) ) {
                return new WP_Error( 'external_blocked', 'External request blocked.' );
            }
        }
        return $response;
    },
    10,
    3
);
```

Cover fetching uses its own bounded cURL transport, not the WordPress HTTP API,
so the filter does not cover it. Block the host at the network, DNS or firewall
level for that, or leave covers unimported.

## Never contacted

Carlina Library itself never contacts:

- a font service or a front-end CDN: fonts, scripts, styles and the PDF.js and
  epub.js assets are bundled in the plugin;
- a telemetry, analytics or crash-reporting service;
- an update server of its own: new versions are the releases on GitHub (above);
- an oEmbed provider: the plugin does not call oEmbed, and it removes the
  oEmbed discovery links on its own pages.

## Switched on by an administrator

These services are used only after credentials are entered and an account is
connected in **Manage > Settings**.

| Service          | Host                                                                    | What it adds                                                   | Credentials                                            | Data sent                                                                                   |
| ---------------- | ----------------------------------------------------------------------- | -------------------------------------------------------------- | ------------------------------------------------------ | ------------------------------------------------------------------------------------------- |
| Google Books     | `www.googleapis.com/books/v1`                                           | Google as the preferred book metadata source                   | A Google Books API key (`free_library_google_api_key`) | The search words or ISBN, the page number, the API key, the server's IP address             |
| Google OAuth     | `accounts.google.com`, `oauth2.googleapis.com`, `www.googleapis.com`    | Connecting a Google account for Drive or YouTube               | OAuth client ID and secret                             | The client ID, requested scopes, the authorization code; then the refresh and access tokens |
| Google Drive     | `www.googleapis.com/drive/v3`, `www.googleapis.com/upload/drive/v3`     | Media and cover storage in Drive, direct uploads, Drive covers | The connected Google account                           | The files the operator uploads or downloads, their names and metadata, folder IDs, tokens   |
| YouTube Data API | `www.googleapis.com/youtube/v3`, `www.googleapis.com/upload/youtube/v3` | Video upload, caption tracks and metadata                      | The connected Google account with YouTube permission   | The video and caption files, titles, descriptions, privacy settings, tokens                 |

Removing the credentials or disconnecting the account in Settings stops these
calls. Stored Drive or YouTube media references remain on their items until an
editor removes them.

## Online lookups for a source

**Off by default.** A source manager turns them on for one source, on the
Sources routes or with `wp free-library sources lookups <source-id> on`. From
then on a background job asks on its own for the works of that source that wait
for review, after each scan and, where a scan has ended before, when the switch
is turned on. Answers are kept,
so an identifier that was answered is not sent again.

| Service      | Host                                                                                                   | What starts it                                                        | What is sent                                                                     |
| ------------ | ------------------------------------------------------------------------------------------------------ | --------------------------------------------------------------------- | -------------------------------------------------------------------------------- |
| DOI resolver | `doi.org`, then the HTTPS host it redirects to (the registration agency, such as Crossref or DataCite) | A work with a DOI                                                     | The DOI, the server's IP address, `Carlina-Library/<version>` as the user agent  |
| Open Library | `openlibrary.org`                                                                                      | A work with an ISBN                                                   | The ISBN, the server's IP address, `Carlina-Library/<version>` as the user agent |
| Google Books | `www.googleapis.com/books/v1`                                                                          | An ISBN that Open Library does not know, only where an API key is set | The ISBN, the API key, the server's IP address, the same user agent              |

No file, file name, title or site address is sent, and no cover is fetched.
After the switch is off (`... lookups <source-id> off`) no further identifier is
sent.

## Photographs and biographies of authors

**Off by default.** An administrator turns the lookup on in **Manage > Settings**.
Then an editor can look one author up, or an administrator can have all authors
looked up in the background.

| Service           | Host                                                                   | What starts it                                                     | What is sent                                                                                |
| ----------------- | ---------------------------------------------------------------------- | ------------------------------------------------------------------ | ------------------------------------------------------------------------------------------- |
| Wikidata          | `www.wikidata.org`                                                     | Looking an author up                                               | The author's name, numbers of entries, the language of the library                          |
| Open Library      | `openlibrary.org`                                                      | Looking up an author of works with an ISBN                         | Up to three of these ISBNs, and numbers of records there                                    |
| Wikimedia Commons | `commons.wikimedia.org`, `upload.wikimedia.org`, `thumb.wikimedia.org` | A person was found who has a photograph there, or it is taken over | The name of the file. While somebody chooses, their browser loads the small pictures itself |
| Wikipedia         | `<language>.wikipedia.org`                                             | A person was found who has an article there                        | The title of the article                                                                    |

With each request go the IP address of the server, and the name and version of
this program with the address of its project, as Wikimedia asks of programs. The
address of the site is not sent. A photograph that is taken over is copied into
the library, so that readers load it from there.

## Speaking notes

**Off until an administrator gets a language** in **Manage > Settings**. Then the
server fetches the files of that language once, and browsers load them from the
library, not from GitHub.

| Service | Host                        | What starts it                   | What is sent                                                                                 |
| ------- | --------------------------- | -------------------------------- | -------------------------------------------------------------------------------------------- |
| GitHub  | `raw.githubusercontent.com` | An administrator presses **Get** | The name of the file, the server's IP address, `Carlina-Library/<version>` as the user agent |

What somebody says is written down on their own device. No sound is sent, to the
library or to anybody else, and none is kept.

## A server that writes notes down

An administrator can name a server that writes down spoken notes, in **Manage >
Settings > What this library offers**: a speech model of your own, or a service
you have an account with. **Nothing is sent until one is named**, and nothing by a
reader who did not choose it and agree to it.

| Service              | Host                | What starts it                                                 | What is sent                                                                                         |
| -------------------- | ------------------- | -------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------- |
| The server you named | The one you entered | An administrator presses **Try and keep**                      | A second of silence, the name of the model, the key, the server's IP address                         |
| The server you named | The one you entered | A reader who chose it stops speaking a note, or sends it again | The recording, two minutes at most, the name of the model, the key, the server's IP address. No name |

The library keeps no recording. Whoever runs that server may, and the terms that
hold are theirs. A server without HTTPS is possible only where its host and port
are listed in the configuration, and then recordings and key travel unencrypted.

## A Nextcloud or WebDAV server you connect

A Nextcloud or other WebDAV server can be a source of the library. **Nothing is
sent until an administrator connects a server**, on the Sources routes or with
`wp free-library sources add-webdav`.

| Sent to                                          | What starts it                                             | What is sent                                                                                                                                                                                    |
| ------------------------------------------------ | ---------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| The server the administrator types, and no other | Connecting with Nextcloud's Login Flow v2                  | A request to start the login, then the poll token; the account's password is entered in the browser on that server and never passes through the Library                                         |
| The same server                                  | Connecting it, choosing a folder, reading it               | The login name and app password, folder and file paths, byte ranges and change tags, the server's IP address, and `Carlina-Library/<version>` as the user agent. The site's address is not sent |
| The same server                                  | Giving up a Nextcloud connection, or reconnecting a source | A request to delete the app password that the login made                                                                                                                                        |

Requests require HTTPS and follow no redirects (one, within the same origin,
when a login starts). A server on a private network must be listed in
`CARLINA_LIBRARY_ALLOWED_HOSTS` (an array, or hosts with commas between them), and
storing a credential needs `CARLINA_LIBRARY_SECRETS_KEY`, both in `wp-config.php`.

## S3-compatible storage you connect

A bucket of S3-compatible storage can be a source of the library. **Nothing is
sent until an administrator connects one**, on the Sources routes or with
`wp free-library sources add-bucket`.

| Sent to                                                                                                                                                  | What starts it                                       | What is sent                                                                                                                                                                                                                    |
| -------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| The endpoint the administrator types, and no other (for Amazon, the address of the bucket's region), with the bucket in the path or in front of the host | Connecting the bucket, choosing a folder, reading it | The access key and request signatures, never the secret; bucket, folder and file names, byte ranges and change tags, the server's IP address, and `Carlina-Library/<version>` as the user agent. The site's address is not sent |

The Library only reads. Give it a key of its own that may list the bucket and
read its files, and nothing else. Requests require HTTPS and follow no redirects.
A server on a private network must be listed in `CARLINA_LIBRARY_ALLOWED_HOSTS`,
with `<bucket>.<host>` as well where the storage wants the bucket in front of the
host, and storing a key needs `CARLINA_LIBRARY_SECRETS_KEY`, both in
`wp-config.php`.

## Where uploads are kept, if you choose a place elsewhere

New files can be kept in a bucket or in a Nextcloud instead of on the server.
**Nothing is sent until an administrator connects one** under "Where new files are
stored". It then gets the files themselves, under names that say when they were
uploaded and what they are called, besides what the two sections above list. Every
file that somebody opens is fetched from there by the server, so readers never
speak to that place. Disconnecting a Nextcloud withdraws the app password that was
made for the Library.

## Folders in Google Drive

A folder of the Google Drive that the library is connected to can be a source.
**Nothing is asked of Google for it until an administrator chooses one**, on the
Sources tab or with `wp free-library sources add-drive`.

| Sent to              | What starts it                                               | What is sent                                                                                                                                                        |
| -------------------- | ------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `www.googleapis.com` | Choosing a folder, scanning it, reading a book that is there | The access token of the connection, numbers and names of files and folders, byte ranges, the server's IP address, and `Carlina-Library/<version>` as the user agent |

The Library only reads there. It uses the one connection that uploads use, whose
permission covers the whole Drive, and leaves out the folders that it made for
uploads.

## Host services, not third parties

- **Mail** goes through `wp_mail`, so it uses whatever mail transport the
  WordPress installation configures, including an SMTP plugin if one is
  installed. Carlina Library does not choose a mail provider.
- **The host and LMS adapter** runs in the same WordPress installation
  as the Library, as PHP contracts between the two plugins. It makes no call of
  its own to the host's site. A delegated upload may send bytes to the upload
  URL the host or LMS supplies, which can be the site itself or a storage
  service the host configured.
- **MCP** is an inbound endpoint at
  `/wp-json/free-library/v1/mcp`, not an outbound service. An agent client
  connects to it with an Application Password or OAuth, and the Library makes no
  call to the agent.
