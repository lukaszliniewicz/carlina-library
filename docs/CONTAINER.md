# A library of your own in containers

This runs Carlina Library as an application of its own: for your own books at
home, or for a small group. WordPress is inside and needs no care of its own.
You need a computer with Docker and Docker Compose, and about 1 GB of memory to
spare.

If you have a WordPress site already, install the plugin there instead (see the
[README](../README.md)).

An assistant can do all of this for you, up to the checked details of your books:
see [Setting up a library with an agent](WITH_AN_AGENT.md).

> The image is not published yet. Until then, build it from the sources as
> described under [Building the image](#building-the-image).

## Start

1. Put [`container/compose.yaml`](../container/compose.yaml) and a copy of
   [`container/env.example`](../container/env.example) named `.env` in a folder
   of their own.
2. In `.env`, set `LIBRARY_ADDRESS` and `LIBRARY_DB_PASSWORD`. `openssl rand -hex 24`
   makes a good password.
3. Start it, and look at its log:

    ```bash
    docker compose up -d
    docker compose logs library
    ```

The log ends with an address that contains a code. Whoever opens it becomes the
owner, once. Until then nobody else gets in. The setup then asks what kind of
library it is, who can see it and where the books are.

## Your books

There are three ways, and they can be combined.

- **A folder on this computer.** Set `LIBRARY_BOOKS` in `.env`, run
  `docker compose up -d` again and add the folder under Library Management >
  Sources. The library reads it and has no way to change it. The files must be
  readable for everybody (`chmod -R a+rX`), or for the user with the number 33.
  On systems with SELinux, Fedora for example, the folder also needs the label
  that lets containers read it: `chcon -Rt container_file_t <folder>`.
  Docker makes an empty folder where it finds none, so look for a misspelt name
  if the library says that the folder is not reachable.
- **A Nextcloud, or S3 storage.** Connect it under Sources. A server with an
  address in your own network has to be named in `LIBRARY_PRIVATE_HOSTS` first.
  It still needs HTTPS. If its certificate comes from an authority of your own,
  name the certificate of that authority in `LIBRARY_AUTHORITY`. The library
  then trusts it for every server it talks to, as a computer does where such a
  certificate is installed.
- **Uploads**, one at a time or many.

## A name and HTTPS

As it comes, the library answers only on the computer it runs on. To read from
other devices, put a web server with a certificate in front (Caddy, nginx or
Traefik) that passes requests to `127.0.0.1:8080`, and set
`LIBRARY_ADDRESS=https://books.example.org`. Let it pass large files:
in nginx, `client_max_body_size 1040m;` and `proxy_read_timeout 300s;`.

Reading apps and agents need HTTPS. The one exception is `http://localhost`.

A library for yourself has no reason to be on the internet. A name that only
resolves at home, or over a VPN, is enough, and it is the safer choice.

## Who sees what

Unless the setup makes the catalogue public, visitors see a login page and
nothing else, not even the library's name. Reading apps log in with passwords of
their own. To lend a book, a collection or your bookmarks to somebody without an
account, make a link under "Share": it opens that and nothing else, until its
last day or until you end it. All links are listed under Manage, Links.

Books are behind the login. Covers and other pictures are not: whoever knows the
exact address of one can fetch it without logging in, and a cover's address
contains the title. Keep a library on your own network if that matters to you.

## Mail

Without a mail server the library sends nothing, and there is no link for a
forgotten password. With one, it mails invitations and notices about shared
books, and "Lost your password?" appears on the login page.

Set these in `.env`, then run `docker compose up -d` again:

```bash
LIBRARY_MAIL_SERVER=mail.example.org:587
LIBRARY_MAIL_USER=library@example.org
LIBRARY_MAIL_FROM=library@example.org
LIBRARY_MAIL_PASSWORD_FILE=./mail-password
```

Port 465 is encrypted from the start. Any other port has to offer STARTTLS;
the library never sends without encryption. A server with a certificate of your
own authority is trusted when `LIBRARY_AUTHORITY` names that authority.

The password stands alone in the file. The library runs as the user with the
number 33, which has to be able to read it: keep the file in a folder that only
you can open and give it `chmod 644`, or give it to that user. With SELinux,
label it as books are labelled (`chcon -t container_file_t mail-password`).

To try the settings:

```bash
docker compose exec library library mail you@example.org
```

It shows what the mail server answered, without the password.

## Setting it up from the command line

The guided setup on the screen can also be done in one command. Without
`--type` it says where the setup stands, and `--dry-run` shows every answer
without writing anything:

```bash
docker compose exec library library wp free-library setup \
    --type=personal_vault --name="My books" --user=ADMINISTRATOR --dry-run
```

## Inviting people

An administrator can invite somebody with a link that works once, within seven
days, and makes a Reader, a Contributor or a Librarian. The setup switches this
on for "For me and people I let in"; otherwise it is a switch in the settings.
The page of an invitation is open to somebody without an account, also in a
closed library. Everything else stays closed.

## Updates

A new version is a new image:

```bash
docker compose pull
docker compose up -d
```

The library copies its database before it changes anything, keeps the last
three copies, and stays closed if an update fails; the log says why. To go back,
name the version you had in `LIBRARY_IMAGE` in `.env`, then:

```bash
docker compose stop library worker
docker compose run --rm library before-update          # lists the copies
docker compose run --rm library before-update <copy>
docker compose up -d
```

What was added to the catalogue after that copy is gone then; files stay.

WordPress, the plugin and the theme cannot be changed from inside. Plugins of
your own are not possible here; use an ordinary WordPress for that.

## Backups

One command writes everything that cannot be made again (the database, the keys
and all files that were uploaded) into one archive:

```bash
docker compose exec -T library library backup > "library-$(date +%F-%H%M).tar"
```

Give each backup a name of its own, as here: writing over the last good one
leaves nothing if the new one breaks off.

The archive opens the whole library, so keep it as safe as the library itself.
Books in your own folder or on your Nextcloud are not in it.

To bring it back, on this computer or another one, with the same version or a
newer one:

```bash
docker compose stop library worker
docker compose run --rm -T library restore < library-2027-01-31-0915.tar
docker compose up -d
```

A backup whose end is missing is refused before anything changes. If there is a
library already, `restore --replace` puts the backup in its place.
The address may be a different one.

## When something is wrong

| What                     | How                                                                   |
| ------------------------ | --------------------------------------------------------------------- |
| What is it doing?        | `docker compose logs --tail 50 library worker`                        |
| I forgot my password     | `docker compose exec library library password <user name>`            |
| WordPress's command line | `docker compose exec library library wp <command>`                    |
| Start again from nothing | `docker compose down --volumes` deletes the library with all its data |

If the log says that the keys are gone, the `files` volume is a new one. Restore
a backup.

## Building the image

```bash
npm ci && composer install --working-dir=free-library --no-dev
npm run zip && npm run zip:theme
docker build --tag carlina-library --build-context packages=dist container
```

Then set `LIBRARY_IMAGE=carlina-library` in `.env`. `container/test.sh
carlina-library playground/demo` uses the image the way an owner would: first start,
first owner, a folder of books, an update, a backup and that backup on another
server. It takes two or three minutes.

The reasons behind the design are in
[ADR-0211](adr/0211-a-library-of-its-own.md).
