# ADR-0155: Library-local e-ink display

**Status:** Accepted

**Date:** 2026-10-22

**Decision scope:** Library display ownership and the explicitly selected next tranche

## Context

The maintainer selects an e-ink experience across the Library, initially in an
Onyx Android browser, with possible later PWA/native use. Visibility and stable
interaction matter alongside animation and redraw frequency. Existing appearance
v1 coordinates ecosystem light/dark; it is not a per-product display preference.
Library presentation spans server HTML, independent Shadow DOM roots, portals,
setup and EPUB chapter documents.

## Decision

Implement one explicit `standard` / `eink` browser-local preference in the same
plugin for embedded and standalone installations. It has one dependency-free store,
environment adapter and resolver under `src/display/`. React, early bootstrap and
owned DOM bindings consume that owner. The public WordPress home URL supplied by
the server identifies the installation; normalize its same-origin path once,
including root/subpath and trailing slash, with no origin-wide fallback when
identity is missing or invalid. No user, document or credential data is stored.

Use the existing appearance delivery coordinator's effective storage policy as
an explicit server-projected input. Its public persistence state is not permission.
Missing/unknown policy denies persistence. Functional consent uses the host's
versioned consent cookie and update/resume events through one Library environment
adapter. Denied startup does no storage I/O. Revocation permits only attempted
removal of the owned key, retains visit state and makes that state win on regrant,
including when erasure failed. Unavailable storage preserves in-memory use.
Cross-tab notifications reread current storage so delayed payloads cannot replay
an obsolete preference. Snapshots and subscriptions remain stable between changes.

Apply namespaced metadata only to Library-owned boundaries. A namespaced early
document marker can select first-paint Library CSS, but never changes the shared
appearance capability, host theme or another application's styles. Owned portals,
new roots and EPUB chapters receive explicit bindings; no document-wide observer
or duplicated screen implementation is introduced. Shared e-ink tokens supply
high contrast and non-colour state cues; format-specific reader adapters retain
content/locator ownership. Effective overrides never replace normal saved reader
settings. Honour reduced motion independently of the e-ink switch.

E-ink removes decorative animation/blur/smooth navigation and timed idle reader
auto-hide. Keep status, errors, explicit controls and original illustrations/scans.
Buttons use white backgrounds and 2-pixel dark borders, including legacy primary
actions. Outlines/heavier text distinguish selection; dashed borders and readable
text distinguish disabled controls without large filled areas.
The website does not promise panel refresh control or elimination of ghosting.
Native BOOX controls belong to a future native host; offline protected content,
account synchronization, OCR and permanent scan transformation are separate
decisions. The subsequently selected optional PDF high-contrast preset is a
reversible client-side canvas display filter; it performs no image readback,
server processing or source mutation. It is never enabled implicitly.

The maintainer's explicit next-item instruction supersedes ADR-0073 only for
scheduling this bounded tranche ahead of remaining Maintenance M work. General
maintenance and all policy, recovery, publication and deployment gates remain open.

## Acceptance and limits

Prove storage permission/revocation/failure, installation and root isolation,
cross-tab convergence, preserved normal settings and absence of shared appearance
writes. Parent-owned browser checks cover initial server/client boundaries,
catalogue/reader/portal/setup/embeds, monochrome states, navigation, reflow,
annotations and search. Reuse real EPUB/PDF fixtures and the final aggregate gates.
Physical Onyx visibility/ghosting, installed package qualification and production
promotion remain separate evidence; local browser success cannot establish them.
