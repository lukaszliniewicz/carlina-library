# ADR-0179: Setting up sources from the library

**Status:** Accepted.\
**Date:** 2026-12-22\
**Amends:** ADR-0026 (who may apply the source schema)

## Context

ADR-0026 lets only `wp free-library source-schema apply --yes` create the source tables, so that no plugin update or
page view changes an installation that never asked for sources. The Sources tab in Library Management is for people
who add server folders, and many of them cannot run WP-CLI.

## Decision

`POST sources/setup` also applies the schema. It requires `manage_options` and the right to manage sources, and a body
of `{ "confirm": true }`, and it calls the same `apply( true )`, with its advisory lock and postconditions. Like the
command, it then books one worker pass.

Everything else of ADR-0026 stands: activation, updates, page views and every `GET` route leave the tables alone.

## Consequences

An administrator can set sources up from the browser. The change to the database stays a deliberate, confirmed step.
The request lasts as long as the migration; if it is cut off, confirming again resumes it, and `source-schema
preflight` still reports a state that needs repair.
