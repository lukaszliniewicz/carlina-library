# ADR-0217: An image that follows WordPress by itself, and one command for each thing

**Status:** Accepted.\
**Date:** 2026-12-28\
**Depends on:** ADR-0211

## Context

A sealed image (ADR-0211) is a promise. WordPress inside cannot repair itself, so when WordPress, PHP or the system beneath has a security release, the image has to follow within days, for as long as people use it. No maintainer should have to remember that. And what an owner has to do from outside took several Docker commands in the right order: going back after an update was four of them, with a file name to copy.

## Decision

1. **The image is made of a release.** After a release, a workflow takes the plugin and the theme from it, checks who made them, builds the image on Intel/AMD and on ARM, uses each the way an owner would (`container/test.sh`), joins the two, attests them, and only then gives them the names that people use.
2. **It looks every day.** When the WordPress image that ours is built on has changed under its short name (`7.2`), the image of the latest release is built, tried and published again. A new series of WordPress (`7.3`) is a change of the Library and comes with a release.
3. **Three names for an image:** the version (`1.7.195`), which gets the repairs; the version with its WordPress (`1.7.195-wp7.2.1`), to go back to; and `latest`.
4. **Nothing is published until the maintainer says so,** with the repository variable `PUBLISH_IMAGE`. Without it a release still builds and tries the image. (It is on since 28 December 2026, from 1.7.196.)
5. **A small script stands beside the compose file.** `./library start`, `update`, `back`, `backup` and `restore` are one command each. It calls Docker Compose, so the longer way always works too. Before an update it gives the running image a name of its own on that computer and notes in `.env` which copy of the database is the newest. So `back` returns to that very image, and touches the database only if the update did. A restore ends that way back, because the copies were of another library.

## Consequences

- A failed night is a message to the maintainer; people keep the image they have.
- An image is only as new as the last `./library update`. The library does not update itself, because a program that may change its own image could change anything on that computer.
- Between a release and its image lie about twenty minutes.
- GitHub stops daily jobs of a repository in which nothing happened for two months.

## Alternatives considered

- **Building everything again from the sources for the image.** Two builds could differ, and only one of them would be the attested release.
- **Following `latest` of WordPress.** A new series could change how the Library works without anybody having tried it.
- **A container that updates the others** (Watchtower and its like). It needs the right to control Docker. An owner can add one; the image does not ask for it.
