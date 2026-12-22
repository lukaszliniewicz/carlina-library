# ADR-0184: Talking to Nextcloud and WebDAV servers

**Status:** Accepted.\
**Date:** 2026-12-22\
**Depends on:** ADR-0012, ADR-0027, ADR-0175

## Context

Step 1 reads libraries held on Nextcloud and other WebDAV servers. An administrator types the server's address, so
every request leaves for a place the Library did not choose, carries a credential and receives an answer that cannot
be trusted. Files may be hundreds of megabytes and folders may hold tens of thousands of entries. Nothing calls this
layer yet; the source type, the scan and the screen follow.

## Decision

1. **The secrets key** is `CARLINA_LIBRARY_SECRETS_KEY`, 32 random bytes in base64. Anything else means that none is
   configured, and no key is derived from it or from the salts. Its identifier is a short hash of the key, so a changed
   key is reported as a missing key and not as a damaged secret.
2. **Egress.** HTTPS only; plain HTTP only when every address is a loopback address and the environment is `local` or
   `development`. Every A and AAAA answer is checked. One address that is not public refuses the name, unless the host
   or `host:port` is in `CARLINA_LIBRARY_ALLOWED_HOSTS`, loopback included. Link-local addresses, the IPv4 metadata
   range written inside IPv6, and `fd00:ec2::254` are refused even then. The public address rule is the cover
   fetcher's, which now shares it.
3. **Requests go through `wp_remote_request`**, so a site's filters and proxy hold. For the one request, hooks pin the
   admitted addresses, keep TLS verification on and redirects off, and take over the body: the byte limit ends the
   transfer, and a status the caller does not want is left unread. Without cURL nothing is sent, and an answer from a
   transport that did not pin is dropped. Behind a proxy the proxy resolves the name, so the pin cannot hold there.
4. **WebDAV.** A listing is written to a temporary file and read with `XMLReader`, one response element at a time. A
   document type declaration ends the reading, so there are no entities to expand or fetch. An href counts only if it
   is the folder itself or lies directly in it; it is split before it is decoded, and decoded once. Names are kept byte
   for byte; one that is not UTF-8 cannot be part of a path and is counted as odd. `modified_at` is UTC, and a weak
   ETag keeps its `W/`.
5. **Ranges** count only as a 206 with exactly the range asked for and the same ETag. `If-Match` compares strongly
   (RFC 9110), so a weak ETag is refused without a request. sabre/dav, on which Nextcloud is built, reads a last byte
   of 0 as the end of the file, so the first byte alone is asked for together with the second.
   Nextcloud answers 503 both in maintenance mode and for one file its storage will not open, and over WebDAV only the
   exception in the body tells them apart. The latter is `unreadable`, so one such file does not hold up a scan.
6. **Login Flow v2** keeps the account password away from the Library. Both URLs returned, and the server in the grant,
   must have the origin that was typed. One redirect within that origin is followed when the flow starts. Nextcloud
   answers 404 both before the grant and after the token has expired, so the caller ends the polling at the expiry that
   `start` returned. The WebDAV root is built from the user id that OCS reports, which can differ from the login name.
7. **Read only.** Writing, trash and ownCloud Infinite Scale's spaces are not covered.

## Consequences

- A site whose Nextcloud is on a private network has to list it in `wp-config.php`.
- Hosts without the cURL extension cannot connect a server.

## Alternatives considered

- **A WebDAV library.** Flysystem's adapter asks for no ETag and reads no ranges, and a library's own HTTP client
  would bypass WordPress's proxy and filters.
- **cURL directly, as the cover fetcher does.** It refuses to work behind a proxy, which private installations have.
