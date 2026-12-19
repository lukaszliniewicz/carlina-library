<?php
/**
 * Passive boundary for policy-gated media delivery.
 *
 * A delivery implementation consumes the current canonical policy decision,
 * validates its operation and item-subject binding against the asset, and never
 * evaluates or persists policy.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Declare policy-gated media delivery through server-owned bindings. */
interface Free_Library_Delivery_Service {
	/**
	 * Resolve one server-owned catalogue binding to a finite delivery strategy.
	 *
	 * The caller never supplies the nested source/blob reference.  Delivery
	 * resolves the opaque revisioned binding through the authoritative catalogue
	 * association before matching the canonical policy subject.
	 *
	 * @param array<string,mixed> $catalogue_asset_binding_ref Opaque revisioned catalogue binding.
	 * @param array<string,mixed> $delivery_request Requested delivery operation.
	 * @param array<string,mixed> $canonical_policy_decision Current canonical policy decision.
	 * @return array<string,mixed>
	 */
	public function deliver( array $catalogue_asset_binding_ref, array $delivery_request, array $canonical_policy_decision ): array;
}
