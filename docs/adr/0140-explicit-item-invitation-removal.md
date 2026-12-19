# ADR-0140: Explicit item invitation removal

- Status: Accepted for this bounded implementation; verification and deployment are recorded separately.
- Date: 2026-10-18

## Context

Item unsharing cast its optional recipient to an integer and interpreted every
non-positive result as bulk removal. Missing, null or malformed input could
therefore remove unrelated invitations. The current shared dialog already sends
named positive recipient IDs; MCP forwards explicit request data to REST.

ADR-0135 established explicit collection-removal intent. Its pure admission rules
apply to item invitations too, without sharing either entity's persistence owner.

## Decision

Require exactly one removal scope: a positive native integer or canonical bounded
decimal string user_id, or native boolean all_users=true. Omission returns
item_unshare_intent_required/410; malformed or conflicting fields return
bad_request/400 before table lookup or deletion. Existing canonical query IDs
remain supported. Neither zero nor an implicit cast means everyone.

One passive Free_Library_Sharing_Removal_Input::normalize owner admits both item
and collection removal. The existing collection error codes, messages and valid
normalization remain exact. Convert both controllers and fixtures, then retire
Free_Library_Collection_Sharing_Input::unshare without a forwarding alias.
Collection grant and link-creation input retains its existing owner.

Keep item sharing authority and the two existing exact DELETE scopes. Named
removal selects only that item/user tuple; explicit bulk selects only invitations
for that item. Neither operation changes the item, its secret link, collection
invitations or membership. False deletion remains a server failure and a healthy
zero-row deletion remains idempotent.

## Limits

This retires a destructive input alias, not the item persistence implementation.
Session continuity, transaction ownership/completion, stored-postimage and refresh
acknowledgement remain open. Collection's checked owner and bulk observation
limit are not item guarantees. No schema, provider action, new authorization,
general action executor or cross-client revision is introduced. Native and
packaged acceptance and deployment remain separate evidence.
