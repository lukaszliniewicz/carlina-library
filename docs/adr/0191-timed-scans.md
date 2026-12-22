# ADR-0191: Timed scans

**Status:** Accepted.\
**Date:** 2026-12-22\
**Depends on:** ADR-0180, ADR-0183

## Context

A source is read again only when somebody asks, so a folder that grows is noticed late.

## Decision

1. **The recurring WP-Cron event is the setting.** One per source: `free_library_scan_source` with the source UUID,
   `daily` or `weekly`. Off means no event, and an event with another recurrence reads as off. No option or column.
2. **The first run** is one interval after switching on, plus up to an hour that depends on the UUID, so that sources
   switched on together do not start together.
3. **The event does what "Scan now" does**, or joins the open scan. A paused source and missing source tables are left
   alone; a source that is gone loses its event.
4. **Who may manage sources sets it, and no right is asked again when it runs.** The scan store wants an account, so
   a timed scan is recorded for the source's creator, also where somebody else switched it on.
5. **Deactivation keeps the events**, which do nothing without a listener. So does an uninstall that keeps the library's
   data, since the sources and their other settings stay too. Removing the data removes them, on every site of a network.
6. **The brake of ADR-0183 holds:** a timed scan that misses many files marks nothing until a person confirms it.

## Consequences

- A site without visitors or a system cron scans late.
- A run that finds the sources lock taken is skipped until the next one.
- WP-Cron plans the next run before it calls the plugin. A change made while it works through its list can therefore
  leave the old event beside the new one, or after "off". The next change removes both.
- Restoring a database without its `cron` option loses the settings.
