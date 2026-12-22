# ADR-0190: A guided setup

**Status:** Accepted.\
**Date:** 2026-12-22\
**Depends on:** ADR-0011, ADR-0013, ADR-0014, ADR-0017, ADR-0020, ADR-0021, ADR-0179

## Context

The setup screen shows the server's stages as they are: presets, previews, confirmations and the journal. That is right
for finding out what happened and for recovery, and hard for somebody who has just activated the plugin and wants a
library. It also says nothing about books they already have.

## Decision

1. **Seven questions come first:** kind of library, who can see it, name, where books are already, the catalogue page,
   the roles, and a last page to check and apply. The answers stay in the browser tab until they are applied.
2. **The server is unchanged.** The last page works through the existing stages, each with its own button and its own
   confirmation token: installation and presentation, visibility, roles, page. Nothing new can be changed on a site,
   and nothing is applied without its own press of a button.
3. **What is applied is read from the server,** never remembered by the screen. Leaving the page, another tab or
   another browser therefore continue where the site stands.
4. **There is one undo,** which takes everything back in reverse order and closes the operation. A stage that was
   rolled back cannot be applied again in the same operation, so an undo of only the latest change would leave the
   setup with no way on.
5. **Anything it has no answer to goes to the full screen,** now called the advanced setup: an interrupted or drifted
   stage, or an operation begun with another preset.
6. **Books that are elsewhere are asked for and connected afterwards.** The answer is a wish, not a setting: the page
   that ends the setup leads to the Sources tab, or shows what the host has to allow first. Uploads are kept in the
   library's protected folder, and the setup says so without asking.
7. **It is offered** on a new site that is not set up, which the marker of ADR-0018 tells from an old one, and by a link on the advanced screen when it is
   configured with the neutral profile. Administrators alone are told so. A site that runs with a host's profile, or from before there was a setup, is
   never led into it.

## Consequences

- A kind of library with a fixed visibility says what it is and does not ask.
- The name and description are saved with the first change and stay after an undo.
- The catalogue page is always created with the title "Catalogue", as the server does it.
- In a network of sites the guided setup says that it does not work there, as the stages behind it do not.

## Alternatives considered

- **One button for everything** would be shorter, but would give four different changes to a site one confirmation, and
  a failure in the middle would be harder to explain.
- **Replacing the full screen** would take away what recovery needs.
