# MCP setup, authentication and client configuration

## Protocol negotiation

July 2026 clients begin with `server/discover`, not `initialize`. Every modern
POST must send:

- `Accept: application/json, text/event-stream`;
- `MCP-Protocol-Version: 2026-07-28`;
- `Mcp-Method` equal to the JSON-RPC method;
- `Mcp-Name` for named methods such as `tools/call`; and
- matching `params._meta` protocol-version and client-capabilities fields.

The server returns finite private cache metadata on complete discovery, list,
and read results, and adds `resultType` plus server identity metadata to modern
results. Missing or inconsistent modern routing headers or routing metadata
(for example a mismatched `Mcp-Method`/`Mcp-Name` or protocol header/body
mismatch) fails with `-32020`; a missing or malformed per-request `params._meta`
field (`protocolVersion`, `clientCapabilities`, or malformed `clientInfo`) is a
malformed request and fails with `-32602`; an unsupported modern revision fails
with `-32022` and the supported modern version list.

Legacy clients continue to negotiate one of the three retained revisions with
`initialize`. One request never mixes eras: a modern envelope cannot select a
legacy revision, and a modern negotiation error must not be treated as a reason
to retry the same request through legacy initialization. The `2025-03-26`
revision additionally accepts JSON-RPC batch arrays (bounded to 100 messages).
Notifications in a batch are admitted but produce no response item; a batch of
only notifications returns HTTP 202 with an empty body. Newer revisions require
one JSON-RPC object. The server still answers `ping` on both eras for compatibility,
although 2026-07-28 removed the method. Authorization denials use JSON-RPC code
`-32603` with the HTTP status and `error.data.status`.

Tool arguments follow their published JSON Schema types. Identifiers and version
IDs are JSON integers: digit strings such as `"12"`, negative or fractional
numbers, and arrays are refused with `free_library_mcp_invalid_arguments`
rather than coerced to another value. Other arguments are validated by the
operation's own resolver.

## Authentication and authorization

### Optional OAuth

An operator can install and configure the compatible MCP Connect companion to
enable OAuth for this endpoint. The same adapter works in standalone and
integrated installations. Clients use the advertised protected-resource and
authorization-server metadata; the companion owns consent and individual grants.
OAuth signs in an existing approved WordPress account. Item, collection, group
and course permissions still determine what that account can read or change.

| Scope                    | Additional authority requested                                                       |
| ------------------------ | ------------------------------------------------------------------------------------ |
| `library.read`           | Permitted catalogue, document and reader data; discovery and prompts                 |
| `library.personal.write` | Own progress, bookmarks, annotations, permitted comments and self settings           |
| `library.content.write`  | Content and media changes allowed by native permissions                              |
| `library.sharing`        | Explicit sharing operations and audience-changing content fields                     |
| `library.import`         | Provider upload initiation and private-PDF import, together with content-write scope |

Consent starts with read scope. A client may request additional scopes when an
operation requires them. Tool-level `securitySchemes` advertise the union of
base and conditional scopes for the tool (including operation-specific scopes
such as content-write, personal-write, sharing and import); that advertisement
is guidance for consent selection, while `admit()` still enforces the exact
per-operation scope. Scope consent never grants an otherwise unavailable
editor, administrator, owner, group-manager or course permission. Private-PDF
import retains its editorial requirement.

OAuth previews check native request schemas and route permissions without running
the handler. For annotation, progress, bookmark, collection-membership and some
staged-upload operations, authorization is still inside a mutating handler;
their OAuth previews return `free_library_mcp_preview_unavailable` rather than
claiming permission from login alone. Actual execution retains all native checks.
Provider-initiation previews also check current editor/course authority without
allocating a session. Shared command previews keep their read-only domain checks.

Ordinary OAuth results omit persistent sharing credentials. Explicit sharing
operations can return their documented durable item/collection links; revoke
those links through the sharing controls when needed. Derived managed-file links
are short-lived and recheck the original OAuth grant and current native policy
when fetched. Revocation cannot recall bytes already delivered.

OAuth upload initiation returns a Library-controlled URL rather than a provider
session URL. Send `PUT` chunks of at most 4 MiB with `Content-Range`; non-final
chunks must align to 256 KiB. An empty `PUT` with `Content-Range: bytes */TOTAL`
queries progress. Follow the returned expiry and chunk limit. The URL expires
with its original access token, normally after ten minutes; this version does
not renew generic uploads across token expiry. Native file processing and
completion remain separate operations. Keep all signed upload/file URLs private.

### Application Passwords

Use a separate WordPress Application Password for each human or automation identity:

1. Sign in as the intended WordPress editor or administrator.
2. Open **Users → Profile → Application Passwords**.
3. Create a password named for the client, for example `Codex MCP`.
4. Copy the password once and store it in the client's secret store or environment.
5. Send HTTP Basic authentication with the WordPress username and that Application Password.

Spaces shown in a WordPress Application Password are only for readability and should be removed before Base64 encoding `username:application-password`. Do not use the account's interactive WordPress password.

Application Password admission uses Library's canonical editorial permission check: the current
user needs `edit_others_posts` or `manage_options`. Where a membership approval
adapter is installed, that user must also be approved. Capability checks apply
to custom roles too; role names alone grant nothing. Ordinary users and users
who lose editorial authority receive HTTP 403. Missing or invalid credentials
receive HTTP 401. A browser login cookie alone does not authorize MCP.

Editors can manage content through the same operation permissions as the normal
Library API. Item ownership, sharing, group authority and LMS restrictions still
apply. Installation settings and provider administration retain their separate
administrator requirements. Direct private-PDF imports recheck editorial access
on every action; losing permission does not delete an existing staged import.
Collision details are disclosed only when the current item policy allows them.

Personal private-PDF staging uses an opaque provider file outside the configured
generic Drive folder. The application verifies owner-only access before opening
the upload and again before reissuing a staged session. A shared or unverifiable
stage refuses replay. The requested filename is preserved through processing.

WordPress Application Passwords are individually revocable and record their last
use. Use HTTPS only and keep each password in the client's secret store.

Example PowerShell preparation (keep the result private):

```powershell
$mcpCredentialPair = 'wp_username:xxxx xxxx xxxx xxxx xxxx xxxx'.Replace(' ', '')
$env:FREE_LIBRARY_MCP_AUTH = 'Basic ' + [Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes($mcpCredentialPair))
```

## Client configuration examples

### Codex

Add this to `~/.codex/config.toml` and restart the Codex host:

```toml
[mcp_servers.free_library]
url = "https://library.example.org/wp-json/free-library/v1/mcp"
env_http_headers = { Authorization = "FREE_LIBRARY_MCP_AUTH" }
tool_timeout_sec = 120
```

Codex reads the server instructions and safety annotations. Its `writes` approval mode can distinguish read-only tools from mutations:

```toml
[mcp_servers.free_library]
default_tools_approval_mode = "writes"
```

### Antigravity

Antigravity's shared MCP configuration is `~/.gemini/config/mcp_config.json`. Configure the remote server with an authorization header:

```json
{
    "mcpServers": {
        "free_library": {
            "serverUrl": "https://library.example.org/wp-json/free-library/v1/mcp",
            "headers": {
                "Authorization": "Basic BASE64_USERNAME_AND_APPLICATION_PASSWORD"
            }
        }
    }
}
```

For Gemini CLI-compatible settings, use `httpUrl` instead of `serverUrl`. Keep `trust` disabled so mutations remain confirmable.

### OpenCode

Add the server to `opencode.json`. Disable automatic OAuth discovery because this deployment deliberately uses a preconfigured WordPress Application Password:

```json
{
    "$schema": "https://opencode.ai/config.json",
    "mcp": {
        "free_library": {
            "type": "remote",
            "url": "https://library.example.org/wp-json/free-library/v1/mcp",
            "enabled": true,
            "oauth": false,
            "headers": {
                "Authorization": "{env:FREE_LIBRARY_MCP_AUTH}"
            },
            "timeout": 120000
        }
    }
}
```
