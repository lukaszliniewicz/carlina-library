# ADR-0167: Metadata availability and public concealment

**Status:** Accepted; source and native qualification are recorded separately.\
**Date:** 2026-11-01\
**Depends on:** ADR-0006, ADR-0111, ADR-0119, ADR-0166\
**Supersedes:** ADR-0006's uniform direct-denial treatment of unavailable metadata
and ADR-0166's generic uncertainty response, only for the cases below.

## Decision

Keep access denial separate from unavailable authority. The current immutable
LMS adapter already normalizes missing, incompatible, unready, malformed and
throwing gateways as `unavailable`. Carry that observation through the existing
invocation-local metadata availability flag. Access remains false, the legacy
boolean remains false, and no ordinary Library or old host authorizer may
replace the gateway decision. Clean gateway denial and ambiguous ownership
remain clean denials.

Anonymous direct reads of denied or unavailable `owned`/`ambiguous` roots use
the existing missing-item 404 response without metadata or authority details.
Apply concealment at the earlier unpublished-root admission as well as metadata
admission; a draft must not reveal an externally marked identity through a
different error. This changes no successful grant. Ordinary Library draft denial
retains its existing behavior.

After existing status admission, authenticated direct metadata reads with
unavailable authority return the generic `catalogue_unavailable`/503. A clean
denial retains its existing 403. Reader metadata uses the same root owner.
For an independently authorized parent's full outline, an unavailable child
metadata decision refuses the whole response as 503. It must not manufacture a
complete empty outline; clean child denial still omits that child. No error
contains a partial tree, hidden identity, provider reason, token or raw diagnostic.

Discovery remains separate: its reviewed non-cacheable exclusion on an uncertain
owned-candidate probe is unchanged. Descriptor/content/delivery operations retain
their existing contracts and deferrals. No new health endpoint, permission cache,
read-time repair, schema change or persistent compatibility branch is introduced.
The existing request-stable gateway readiness cache remains adapter-owned.

## Verification

Fixtures distinguish ready, clean denial, absence, incompatibility, unready,
throwing and malformed responses through the real adapter and policy. Root/full
media context, public concealment, nested refusal and unchanged booleans have
separate controls. Native WordPress/Core/database proof uses a synthetic gateway
and explicit request-cache reset/restoration between simulated requests; it does
not qualify an installed host gateway or a same-request readiness transition.
The existing exact-artifact release and optional-installation gates remain.
