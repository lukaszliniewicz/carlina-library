# ADR-0082: Initial import copied-credit admission

**Status:** Accepted

**Date:** 2026-10-04

**Decision scope:** Ordered credits copied by the initial host Library import.
Extends ADR-0079–0081; profile/helper outcomes and other import freshness remain
separate maintenance outcomes. Implementation evidence belongs in the ledger.

## Context

A canonical author's name and an item's credit relationships can change after
preparatory REST without advancing the item revision. The native rename preimage
copies the old root fallback name into an imported contributor. Root credit
display uses the relationship override or canonical name with `stripslashes`;
child display is sanitized without that name fallback. The importer promotes
non-organiser credits recursively through `structure`, retains root organisers,
and ignores auxiliary credits. Course-roster deduplication does not eliminate
the separately copied session/occurrence rosters.

Contributor helpers also reread classification, profile and provider fields,
derive default access flags, write a legacy instructor projection and synchronize
enrollment. Their snapshot freshness and unchecked write results are distinct
from the prepared credit values copied by this decision.

## Decision

Compare every prepared consumed credit descriptor: canonical author identity,
sanitized role, sanitized display and original source-array position. Preserve
root organisers, child organiser exclusion and the distinct root/child display
transforms. Traverse recursive structure for promoted credits; do not inspect
auxiliary rosters. Compare repeated descriptors independently. Missing author
lists retain the existing empty-list interpretation, independently checked against
the complete current relationship read. Malformed proof is unavailable 503;
valid changed facts return the established changed 409 before LMS DML.

The focused `IARF_LMS_Library_Import_Credit_Admission` owner performs these reads.
The course coordinator retains engine readiness, placement and the owned checked
transaction. Require current InnoDB readiness for canonical authors and author
relationships alongside the four existing item/media/type tables. No DDL or
compatibility repair runs in admission.

Before category and item locks, lock known prepared canonical profiles in ascending
identity order with shared current reads of `id,name`. Include excluded child
organisers: their joined profile presence determines the original source-array
positions of later copied credits. A missing profile otherwise disappears from
the actual DTO and reindexes those credits. Their display/profile values remain
uncopied. Missing identities refuse
with 409; failed, throwing or malformed reads refuse with 503. This preserves the
profile-first identity protection of author merge/deletion while allowing shared
readers. It does not establish current derived-profile or provider freshness.

After locked item metadata and root category membership, before ordinary policy
reads or LMS DML, read each unique credit item's complete relationships in ascending
item order. Use a checked current shared read of
`id,item_id,author_id,author_role,display_name,sort_order`, ordered by
`sort_order,id`. Validate row identity, owner, scalar/null shape, uniqueness and
ordering. Raw sort order is signed in the existing schema; only its effect on
the consumed order matters. Do not join or acquire an unknown author's profile
after item locks. A newly consumed identity refuses instead of silently being
adopted. Apply the existing root/child transformations using the already locked
known names, then compare the ordered credits exactly.

Each successful relationship read is that item's copied-credit admission point.
Exact admitted rows and known profiles remain locked through the owned commit.
An additional credit inserted later under READ COMMITTED can be a separate edit;
this does not promise the latest complete roster at commit. Deeper promoted
credits do not acquire unrelated item-metadata or hierarchy guarantees.

## Lock-order and acceptance limits

Existing full-form and relation-command writers take the item before author
targets, unlike merge/deletion. This is a confirmed competing order. Preserve
their transactions in this slice, fail closed on import lock/deadlock errors and
do not retry the transaction automatically. This decision is not a universal
writer order or deadlock-freedom claim. Coordinating those writers remains open.
[MySQL's deadlock guidance](https://dev.mysql.com/doc/refman/8.0/en/innodb-deadlocks.html)
and [MariaDB's shared locking reads](https://mariadb.com/docs/server/reference/sql-statements/data-manipulation/selecting-data/lock-in-share-mode)
describe why shared protection and consistent writer order are separate concerns.

First acceptance covers independent pure row/read/error fixtures and twelve
pinned native cases: healthy fallback; pre-admission canonical rename, relation
display/role/order/add/remove and child-display refusals; explicit-display,
child-name, auxiliary-only and unchanged-order tolerance. Retain all prior 69
native import/type cases, exact table deltas and disposable cleanup evidence.

Before closing the broader credit-admission outcome, separately prove blocked
current profile reads despite a retained ordinary snapshot, both actual
import/merge orders, the confirmed item-first writer inversion and the later
READ COMMITTED credit-insertion boundary. First acceptance alone must not be
presented as that concurrency closure. Independent profile/classification/access,
helper writes, hierarchy, cover, policy, duplicate import, conversion/retirement,
installed-plugin behavior and deployment remain open.
