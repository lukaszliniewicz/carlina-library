# ADR-0148: Named-share notification ownership

- Status: Accepted for this implementation; verification and deployment are recorded separately.
- Date: 2026-10-20
- Extends: ADR-0142 checked sharing and ADR-0147 current recipient authority.

## Decision

A newly committed named item or collection grant creates one durable notification
event in the same transaction. The exact `shared_access.id` is the event identity.
Repeating an invitation, inviting oneself, changing a secret link or upgrading
historical grants creates no event. Revoking and later granting access creates a
new grant incarnation and therefore a new event.

Library owns the event and permission lifecycle. The store owns leases, bounded
claims, retries and per-channel completion; the queue owns dispatch and recovery
scheduling. The access resolver loads the current entity and named recipient and
repeats explicit-principal canonical policy before delivery. Collection decisions
must not inherit the worker's ambient administrator privileges. Outbox rows hold
only identities, timestamps and delivery state, never bearer links or content.

The delivery selector delegates all channels to the version-1 host gateway
when the host is active. A missing or unhealthy gateway retries rather than
changing delivery owner. The host owns its preferences, email stream, delivery
ledger and push devices. Its gateway acknowledges only a fresh terminal ledger
record; a still-processing claim is not a successful delivery witness.

Without the host, the optional BuddyPress adapter owns native notification
records, the single Library email template and its unsubscribe preference. It
checks both read and unread records before inserting. WordPress email is the
fallback when BuddyPress is absent. Push is available only through the host.
Presentation is a separate recipient-scoped owner shared by those transports.
Links are authenticated canonical catalogue URLs without reusable credentials.

the host's `library_sharing` category allows email, in-app and push choices. Global
channel switches remain ceilings; email is an immediate optional `library_share`
stream rather than an activity-digest entry. Existing grants are never backfilled.
The sharing dialog acknowledges access and describes preference-controlled
notifications; enqueueing is not proof of inbox or device receipt.

## Bootstrap and settings contracts

The application bootstrap uses typed JSON in an inline script. WordPress script
localization stringifies top-level scalar values, which broke strict account
identity guards. The settings response crosses host through the dedicated
`library_profile.self` projection for the authenticated owner, preserving only
the supported profile fields. Generic member projections retain their own shape.

## Limits

Delivery is bounded to 25 jobs per batch, five attempts and 15-minute leases,
with a five-minute recovery sweep. A transport may accept a message immediately
before the process loses its completion write; email and push cannot promise
exactly-once physical delivery. BuddyPress records and the host's terminal ledger
provide their existing deduplication witnesses. SMTP acceptance is not inbox
receipt, and push still needs an opted-in eligible device.

This decision does not introduce notification campaigns, historical delivery,
private resource excerpts, a separate standalone inbox or changes to course
resource ownership. General queue retention and privacy-maintenance work remains
with the Library maintenance programme; current recipient authorization is
always evaluated afresh.
