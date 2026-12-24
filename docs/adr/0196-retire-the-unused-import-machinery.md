# ADR-0196: Retiring the unused import machinery

**Status:** Accepted.\
**Date:** 2026-12-24\
**Depends on:** ADR-0175, ADR-0176, ADR-0177, ADR-0178, ADR-0182, ADR-0183\
**Supersedes:** ADR-0032, ADR-0038 to ADR-0040, ADR-0042 to ADR-0044, ADR-0046 to ADR-0049, ADR-0052 to ADR-0054, ADR-0056 to ADR-0058\
**Supersedes in part:** ADR-0025, ADR-0027, ADR-0037, ADR-0041

## Context

The foundations of a source and import system were built before step 1 (ADR-0025 to ADR-0058). Step 1 took the source
registry, the scans and the job runner from them and built the rest of the journey anew. What the journeys did not take
was loaded on every request, never registered and never run: about 40,000 lines of PHP, 60 classes and interfaces, their
tests and a set of opt-in rehearsals that no gate ran. Code that nothing runs has to be read, analysed and packaged all
the same, and a later change cannot tell whether it still works.

## Decision

The unused code is removed, with the tests, fixtures and rehearsals that tested nothing else.

| Removed | What does the work instead |
| --- | --- |
| Catalogue-asset bindings, direct-source proof and delivery (ADR-0048) | Links between versions and source objects (ADR-0175), read through the linked-file reader (ADR-0181) |
| Private managed blob store, managed-copy job and supervised child (ADR-0032, ADR-0056 to ADR-0058) | Files are read where they are or copied into the protected storage by the existing services; jobs run in the durable job runner (ADR-0176) |
| Review and application journals (ADR-0044, ADR-0046, ADR-0047, ADR-0049) | Proposals a person decides on, and drafts made from them (ADR-0178, ADR-0180, ADR-0182) |
| Analysis evidence store and local analyser (ADR-0041 to ADR-0043) | One analysis row per source object (ADR-0177) |
| Retention, quarantine and clean-up journals (ADR-0052 to ADR-0054) | Reconciliation after each scan, which deletes nothing (ADR-0183) |
| Ordered spools, their producer and enumerator (ADR-0037 to ADR-0040), and the third cursor version of the scan store | The session enumerator: a plain listing was measured to cope with 100,000 files in one folder |
| Source folder store for folder change tags (ADR-0175, decision 4) | Nothing. Folders are not pruned; a later pruning step brings its own code |

The database schema does not change. Every table stays, with its name, the schema version and the migration: sites that
have set up sources already have them, and dropping tables is a separate decision. Uninstalling still removes them.

The rules of ADR-0050 are kept as a document although nothing implements its records: losing a source is evidence for a
person to look at, looking at it destroys nothing, and anything destructive is confirmed and carried out separately.
Whatever removes a source or cleans up files later is held to them.

## Consequences

- `bin/managed-copy-job-child.php` and its `wp-config.php` constant `FREE_LIBRARY_MANAGED_COPY_CHILD_CONFIGURATION`
  are gone. Nothing in the product started the script; a constant left in `wp-config.php` does nothing.
- The source-boundary contract no longer names the blob-store and delivery-service interfaces.
- Several tables are no longer written by anything. The YouTube conversion restore still looks two of them up by name,
  so their names stay with the schema.
- A copy of a linked file that the Library owns, or pruning of unchanged folders, would be built again against the
  journeys as they are now, not restored from here.
