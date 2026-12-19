# ADR-0174: Unpublished items reach only their editors

**Status:** Accepted; implementation and deployment are recorded separately.\
**Date:** 2026-12-16\
**Supersedes in part:** ADR-0147 (its rule that download keeps its existing checks for an
unpublished item)

## Context

The reader refuses an unpublished item to anyone who cannot edit it. Other routes decided only
from visibility and access rules, so an unpublished item marked public was described, cited and
downloadable by anyone: the document resource returned its title, contributors and versions and
minted a download credential, the bibliography answered, version navigation listed its sections,
and a member could save progress or a note on it and read its title back. ADR-0147 had kept
download credentials outside the reader's publication check.

## Decision

One policy helper, `Free_Library_Policy_Service::allows_publication_state()`, states the rule: a
published item passes for everyone and the ordinary policy then decides; an unpublished item
passes only for an existing, membership-approved account that may currently edit it. Owned and
ambiguous LMS projections are never editable in the Library, so their unpublished rows (items
detached from a course or withdrawn with it) pass for nobody here.

The rule applies to the reader (metadata route and credential verification), the document
resource (every caller of its shared description path), the bibliography read, reading progress
and annotations that name an item, version navigation for standalone and linked items, and the
download route's guard. A download credential for an unpublished item now verifies only while its
signed issuer may edit the item, as the reader's already did; an item or collection link cannot
stand in for that. Cover credentials keep their metadata check.

Refusals reuse each route's existing not-found answer (403 for navigation, as before), so an
unpublished item is not distinguishable from a missing one on the routes that already concealed
missing items. The document resource also leaves unpublished related items out of its related-item
summaries for a caller who may not edit them. A collection link never carried an unpublished item
and still does not.

## Limits

Lists of a member's own progress and annotations, and edits or deletion of their own annotation by
id, are unchanged: they name only items the member read earlier. The LMS working paths (navigation
for course staff, working downloads and previews) keep their own authority. The single item read
keeps its editor-or-author rule; aligning it is separate work. A published item's bibliography can
still name an unpublished source item by id with the editor's own citation text (not the source's
title); hiding it needs care because the editing panel saves the relations it reads.

The check asks for an approved member, as the reader did; the edit routes do not. A member whose
approval has lapsed can therefore still save changes to their own draft but no longer read it
through these routes. A host course choice that points at an unpublished item now reaches
learners as an unavailable choice with no title, the same as a deleted item.
