# ADR-0215: A setup in one go

**Status:** Accepted.\
**Date:** 2026-12-28\
**Depends on:** ADR-0018, ADR-0019, ADR-0211, ADR-0212

## Context

The guided setup asks seven questions, applies four changes with a button each and closes with a fifth. For an organisation that is right: other people live with the answers. For one person with a folder of books, only the name is a real choice. An agent that installs a library could do everything except this setup, because it exists as a screen only. On an ordinary site nothing said that there is a setup at all, apart from a small link in the list of plugins. And a site that made the catalogue its front page got a catalogue whose inner pages failed when they were opened directly.

## Decision

1. **One routine does the whole setup.** It checks every answer before it writes the first, then goes through the stages of the guided setup with the same services, so the record of a setup is the same however it was done. A route, the command `wp free-library setup` and the tool `library_setup` use it.
2. **Only while the setup is open.** A library that is set up, an older site and a network of sites are refused. No command and no agent can set an existing library up again. A setup that broke off goes on with the same answers. One run goes on at a time, and a second one is turned away: the name is saved before there is a record of the setup, so two at once could mix their answers.
3. **"Just for me" is two questions and one button:** the name, and where the books are. Visitors are asked to sign in, comments are off, administrators keep the library, and the catalogue is the page that shows it already, or a new one. "Decide everything myself" leads to all questions. The other types keep theirs.
4. **A notice leads to the setup,** on the Dashboard and the list of plugins, for administrators, until the setup is finished or the person puts it away.
5. **The catalogue keeps its own address as the front page of a site.** WordPress calls the address of a front page `/`. The Library answers with the page's own, `/library/` for example, and leads `/` there. This settles for the plugin what ADR-0019 wanted for the root of a site and ADR-0211 left open.

## Consequences

- After the one button there is no undo, as after "Finish" before. Nothing of it is public, and all of it can be changed in the settings.
- The routine knows the stages, so a new stage of the setup has to be added there as well as on the screen.
- A catalogue at the front of a site has prefixed pages for its languages like any other, which ADR-0171 excluded for a root catalogue.

## Alternatives considered

- **Rules at the root of a site.** They would take `/author/`, `/shared/`, `/item/` and every language's address away from the rest of the site, and the reader gains nothing.
- **Letting the screen press its own five buttons.** Shorter to build, but a command and an agent would each need the same order of steps again.
- **A setup without any question.** A name can be changed later, but nobody looks for a setting they were never told about.
