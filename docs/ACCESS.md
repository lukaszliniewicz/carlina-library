# Reaching your library from elsewhere

As it comes, a library in [containers](CONTAINER.md) answers only on the
computer it runs on. This page helps you to open it for your other devices, for
people you know, or for everybody.

It is written for the containers. On an ordinary WordPress site the address is
the site's own, and there is nothing to do here.

## Which way?

| Who should reach it                  | Take                                              | You need                               |
| ------------------------------------ | ------------------------------------------------- | -------------------------------------- |
| You, from your own devices           | [Tailscale](#tailscale)                           | A free Tailscale account               |
| You, now and then, from one computer | [An SSH tunnel](#an-ssh-tunnel)                   | SSH access to the server               |
| Family, friends, a small group       | [Tailscale](#tailscale), or [a domain](#a-domain) | Tailscale for each person, or a domain |
| A larger group, or the public        | [A domain](#a-domain)                             | A domain, and ports 80 and 443 open    |
| The same, but you cannot open ports  | [Cloudflare Tunnel](#cloudflare-tunnel)           | A domain at Cloudflare                 |

If you are not sure, begin with Tailscale. Nothing is opened to the internet,
and you can change to a domain later.

Whichever way you take, the library has to know its address. It stands in `.env`
as `LIBRARY_ADDRESS`, and `./library start` puts it to use. Links and invitations
that you gave away before lead to the old address, so choose first and invite
afterwards.

Passwords should only travel over HTTPS, and assistants do not connect without it
(except to `http://localhost`). Every way below takes care of that.

## Tailscale

[Tailscale](https://tailscale.com/) joins your devices in a private network, over
the internet and without open ports.

1. Install it on the server and on your devices, and sign in on each.
2. In the [admin console](https://login.tailscale.com/admin/dns), under DNS,
   switch on MagicDNS and HTTPS Certificates. The name of the server then appears
   in a public register of certificates, so rename the machine first if its name
   says something about you.
3. On the server:

    ```bash
    sudo tailscale serve --bg 8080
    ```

    It answers with an address like `https://server.your-tailnet.ts.net` and stays
    on after a restart. `sudo tailscale serve reset` takes it back.

4. Put that address into `.env` and start the library again:

    ```bash
    LIBRARY_ADDRESS=https://server.your-tailnet.ts.net
    ```

For somebody else, [share the machine](https://tailscale.com/kb/1084/sharing)
from the admin console. They need a Tailscale account and the program on their
device, see only this one machine, and open the same address. Then invite them
into the library as well: Tailscale brings them to the door, and the library asks
who they are.

`tailscale funnel` would open the same address to the whole internet. It works
without a domain, but its speed is limited, so it suits a few readers and small
files.

## A domain

A web server in front of the library receives the visitors, looks after the
certificate and passes everything on. [Caddy](https://caddyserver.com/) does this
with the least work.

1. Point the name, for example `books.example.org`, at the public address of your
   server or your home connection. If that address changes now and then, let your
   router or a small program keep the name up to date ("dynamic DNS").
2. At home, forward ports 80 and 443 in the router to the server. Leave port 8080
   closed.
3. Install Caddy on the server, with this as its whole `Caddyfile`:

    ```
    books.example.org

    reverse_proxy 127.0.0.1:8080
    ```

4. Put the address into `.env` and start the library again:

    ```bash
    LIBRARY_ADDRESS=https://books.example.org
    ```

With nginx or Traefik the same works. In nginx, set `client_max_body_size 1040m;`
and `proxy_read_timeout 300s;` for large files.

### Is it not enough to forward a port?

It would work, but without HTTPS every password crosses the internet in the
clear, and assistants cannot be connected. Put Caddy in front, or take Tailscale.

Forwarding does nothing at all if your provider shares one public address among
several customers. That is so when the router shows another address than a page
that tells you your address, often one that begins with `100.`. Take Tailscale or
Cloudflare Tunnel then.

## Cloudflare Tunnel

A small program on the server, `cloudflared`, keeps a connection to Cloudflare
open, and visitors come in through it. No port is opened. You need a domain that
Cloudflare manages.

Create a tunnel [in Cloudflare's dashboard](https://developers.cloudflare.com/tunnel/setup/),
let it lead to `http://localhost:8080`, and set `LIBRARY_ADDRESS` to the public
address you gave it, with `https://` in front:

```bash
LIBRARY_ADDRESS=https://books.example.org
```

Two things to know: Cloudflare can read what passes through, and on its free plan
an upload can have 100 MB at most. Larger files go into a folder or a Nextcloud
that the library reads.

## An SSH tunnel

For yourself, from a computer that can log in to the server:

```bash
ssh <user>@<server> -N -L 8080:127.0.0.1:8080
```

While it runs, `http://localhost:8080` opens the library. This is for a library
that has no other address yet, so `LIBRARY_ADDRESS` is still
`http://localhost:8080`: the links in it always lead to that one address. The port
has to be the same on both sides, and free on your computer. If it is not, choose
another for `LIBRARY_ADDRESS` and `LIBRARY_LISTEN`, and use it in the command.

## Before you let others in

- Everybody gets an account of their own, by an invitation or because you [add
  them](CONTAINER.md#people). Nobody needs yours. You can choose which collections
  and categories an account sees.
- To lend one book, a link under "Share" is enough. It needs no account and ends
  when you say.
- Use a long password for the owner's account.
- Let updates come by themselves (see [Updates](CONTAINER.md#updates)).
- Whether strangers see the catalogue or only a login page is a setting: Library
  Management > Settings > Default catalogue visibility.
