# ADR-0083: Current contributor classification admission

**Status:** Accepted

**Date:** 2026-10-04

**Decision scope:** Classification facts consumed by host course contributor
replacement, initial Library import, creation and update. Extends ADR-0082's known
profile protection; implementation acceptance belongs in the ledger.

## Context

The supported Library author editor can change a linked person's entity type
without advancing an item revision. Native preimages reproduce stale access and
notification defaults, followed by enrollment, in initial MySQL imports and owned
contributor saves on both tested database engines. Protecting profile identity and
name does not make a later ordinary classification query current. Classification
also includes the WordPress user link: correct flags with an old joined user ID
would still target the wrong enrollment outcome.

Course callers establish different orders. Import already protects known profiles
before category/item locks; creation formerly inserted its course first; update
formerly locked its course revision first. Adding late profile locks inside every
borrowed save would retain opposing orders. The existing registered-person
predicate and transaction ownership remain the appropriate boundaries.

## Decision

Capture canonical `id`, `author_type`, `entity_type` and `network_user_id` with
sorted, deduplicated shared current profile reads. Admission requires an actual
active caller transaction and current InnoDB authors storage, with checked
diagnostics and complete scalar validation. A missing known profile is changed
409; unavailable or malformed evidence is 503. A NULL user link retains the
historical no-user interpretation. Empty known sets require an active transaction
but need no authors-engine lookup or profile read. Admission runs no DDL.

`IARF_LMS_Contributor_Classification_Admission` owns capture and the pure four-field
parser. The contributor service retains the single registered-person predicate,
explicit flag clamping, contributor/organiser defaults and ordinary validation.
Owned saves retain preliminary validation, then admit and derive their replacement
groups again inside the owned transaction before locking the course. Checked owned
rollback preserves a finite classification error; borrowed failure leaves rollback
with its caller.

All borrowed course callers acquire known profile protection before their later
course/item locks. Creation admits before its course insert; update admits before
its revision/course lock when relationships are supplied. Import expands its
existing shared `id,name` query with the four classification facts rather than
acquiring another set of late locks. Its credit comparison, root/child transforms,
selected media admission and checked transaction remain intact.

Pass only raw admitted facts through an immediate internal PHP argument. A borrowed
replacement requires valid facts for all known replacement IDs; it must not obtain
unknown profile locks after course/item locks. These arrays are transaction-local
inputs from reviewed callers, never request payloads, cached evidence, persistent
grants, serialized job data or reusable authorization receipts. No lease framework
or second policy boundary is introduced.

Required roster consumers overlay only admitted type, entity type and WordPress
link before existing formatting, legacy instructor projection and enrollment sync.
This avoids losing a newly admitted positive link to an older ordinary join. Names,
biography, images and optional-provider behavior retain their established path.
A positive linked account remains the legacy instructor even when its entity type
becomes organization. Unreplaced profiles and ordinary public readers retain their
existing semantics. No new automatic revocation of existing enrollment is added.

## Acceptance and limits

Retain the earlier native import/type/credit/instructor/enrollment cases. Prove
the original import and owned-save classification experiments green on both
engines, actual creation/update profile-before-course ordering, and current
positive-link defaults, instructor projection and exact enrollment through both
owned save and import. Use the real permission-checked author editor, complete
logical table deltas, checked actor/editor boundaries and full disposable cleanup;
a fail-closed error is not successful classification acceptance.

Pure checks separately cover malformed facts, engine/read/control failures,
mandatory borrowed maps, explicit flags, no-user/custom/organiser behavior and
current link consumption despite an old joined profile. The new owner belongs in
the normal PHPStan and WordPress security paths without raising a baseline.

This is not a universal writer-order or deadlock-freedom claim. Competing Library
item-first writers remain separately coordinated work. Profile/provider freshness,
existing grant conversion/revocation, legacy workflow retirement, wider update
controls, attachment writers, installed-plugin acceptance and deployment remain
open. Native evidence does not establish public runtime support.
