# A library of your own in containers

This runs Carlina Library as an application of its own: for your own books at
home, or for a small group. WordPress is inside and needs no care of its own.
You need a computer with Docker and Docker Compose, and about 1 GB of memory to
spare.

If you have a WordPress site already, install the plugin there instead (see the
[README](../README.md)).

An assistant can do all of this for you, up to the checked details of your books:
see [Setting up a library with an agent](WITH_AN_AGENT.md).

The image is ready-made, for 64-bit Intel, AMD and ARM processors (`amd64` and
`arm64`). GitHub builds it from each release, tries it and signs where it came
from.

## Start

Fetch three small files into a folder of their own, and start:

```bash
mkdir my-library && cd my-library
for file in compose.yaml env.example library; do
    curl -fsSLO "https://raw.githubusercontent.com/lukaszliniewicz/carlina-library/main/container/$file"
done
chmod +x library
./library start
```

It ends with an address that contains a code. Whoever opens it becomes the
owner, once. Until then nobody else gets in. The setup then asks for a name and
where the books are.

The first start makes the settings, in the file `.env`, with a password for the
database. The library answers at `http://localhost:8080`. To change anything,
edit `.env` and run `./library start` again.

`./library` alone lists what it can do. It only calls Docker Compose, so
everything also works without it: `docker compose up -d`, for example, and
`docker compose exec library library help`. On Windows, run it in WSL.

## Your books

There are three ways, and they can be combined.

- **A folder on this computer.** Set `LIBRARY_BOOKS` in `.env`, run
  `./library start` again and add the folder under Library Management >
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

Books, covers and everything else that was uploaded are behind the login. An
account that you remove can still fetch pictures whose exact address it knows,
for two days at most.

## Mail

Without a mail server the library sends nothing, and there is no link for a
forgotten password. With one, it mails invitations and notices about shared
books, and "Lost your password?" appears on the login page.

Set these in `.env`, then run `./library start` again:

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
./library mail you@example.org
```

It shows what the mail server answered, without the password.

## Setting it up from the command line

The guided setup on the screen can also be done in one command. Without
`--type` it says where the setup stands, and `--dry-run` shows every answer
without writing anything:

```bash
./library wp free-library setup \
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
./library update
```

The library copies its database before it changes anything, keeps the last
three copies, and stays closed if an update fails. To go back to the version
before, with the database as it was then:

```bash
./library back
```

What was added to the catalogue since is gone then; files stay. Only an update
that kept the version of the library and of WordPress, such as a repair of PHP,
leaves the database alone, and going back from it loses nothing. The command
says which of the two it is and asks first. The library stays on that image until the next `./library update`. A
version can also be named: `./library update 1.7.195`.

Repairs of WordPress and PHP come as an image too, usually within a day, under
the same version of the library. So it is worth running `./library update` now
and then even when there is nothing new, or letting the computer do it:

```bash
# crontab -e: every Monday at five
0 5 * * 1 cd ~/my-library && ./library update >update.log 2>&1
```

WordPress, the plugin and the theme cannot be changed from inside. Plugins of
your own are not possible here; use an ordinary WordPress for that.

## Backups

One command writes everything that cannot be made again (the database, the keys
and all files that were uploaded) into one file with the date in its name:

```bash
./library backup
```

The file opens the whole library, so keep it as safe as the library itself.
Books in your own folder or on your Nextcloud are not in it.

To bring it back, or to move to another computer, fetch the three files there as
for a first start, then:

```bash
./library start
./library restore library-2027-01-31-0915.tar
```

It takes a backup of the same version or an older one. One whose end is missing
is refused before anything changes. If there is a library already,
`./library restore <file> --replace` puts the backup in its place. The address
may be a different one.

## Moving from an ordinary WordPress, and back

A library that began as a plugin on an ordinary WordPress can move here with all
its accounts, notes, files and links. On that site, with WP-CLI:

```bash
wp free-library move pack ~/library.tar
```

Nobody should delete works while it runs. Then copy the file here, beside
`compose.yaml`, and take it in like a backup:

```bash
./library start
./library restore library.tar
```

The accounts keep their passwords. Other plugins, their data and the theme stay
behind, and so do folders of books on the old server. The site must not have a
newer WordPress or Library than the image. Addresses that somebody wrote into
the text of a page still name the old site; `./library wp search-replace
<old address> <new address>` changes them.

The other way, install the plugin on a new WordPress (one account, nothing
written yet) and give it a backup, as the user that runs the website:

```bash
wp free-library move unpack library-2027-01-31-0915.tar
```

It keeps a copy of the database as it was, and writes the library's keys into
`wp-config.php`. If something fails on the way, the site stays as it was. After a
power failure begin again with another new WordPress; the file is untouched.
Delete the folder `.library-…` beside it, which holds the library too. Only take
in a file that you made yourself, because it brings its own administrators, and
delete it when everything is there: it opens the whole library.

## When something is wrong

| What                     | How                                                                   |
| ------------------------ | --------------------------------------------------------------------- |
| What is it doing?        | `./library log`                                                       |
| I forgot my password     | `./library password <user name>`                                      |
| WordPress's command line | `./library wp <command>`                                              |
| Start again from nothing | `docker compose down --volumes` deletes the library with all its data |

If the log says that the keys are gone, the `files` volume is a new one. Restore
a backup.

## Building the image

You only need this to try a change of your own.

```bash
npm ci && composer install --working-dir=free-library --no-dev
npm run zip && npm run zip:theme
docker build --tag carlina-library:mine --build-context packages=dist container
```

Then set `LIBRARY_IMAGE=carlina-library:mine` in `.env`. `./library update
carlina-library:another` changes to another image of your own, and `./library
back carlina-library:mine` goes back to this one. `container/test.sh
carlina-library:mine playground/demo` uses the image the way an owner would: first start,
first owner, a folder of books, an update, a backup and that backup on another
server. It takes two or three minutes. `container/test-move.sh
carlina-library:mine` moves a library from an ordinary WordPress into the image
and back.

To check where a published image came from, with GitHub's command line tool,
signed in to any account:

```bash
gh attestation verify oci://ghcr.io/lukaszliniewicz/carlina-library:latest \
    --repo lukaszliniewicz/carlina-library
```

The reasons behind the design are in
[ADR-0211](adr/0211-a-library-of-its-own.md) and
[ADR-0217](adr/0217-an-image-that-follows-wordpress.md).
