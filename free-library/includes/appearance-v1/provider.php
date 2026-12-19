<?php
/**
 * Portable appearance v1 delivery coordinator.
 *
 * @package SitePlatform
 */

if ( ! function_exists( 'iarf_appearance_v1_state' ) ) {
	/**
	 * Return request-local appearance-provider state.
	 *
	 * @return array<string, mixed>
	 */
	function &iarf_appearance_v1_state(): array {
		static $state = array(
			'providers' => array(),
			'conflicts' => array(),
			'delivered' => false,
			'owner'     => null,
			'hooks'     => false,
		);
		return $state;
	}
}

if ( ! function_exists( 'iarf_appearance_v1_diagnostic' ) ) {
	/**
	 * Log an appearance diagnostic only when WordPress debugging is enabled.
	 *
	 * @param string $message Diagnostic supplied by the provider coordinator.
	 */
	function iarf_appearance_v1_diagnostic( string $message ): void {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'IARF appearance v1: ' . $message );
		}
	}
}

if ( ! function_exists( 'iarf_appearance_v1_provider_ids' ) ) {
	/**
	 * Return the provider IDs the appearance registry admits.
	 *
	 * The IARF product family is the default preset. A host with other products
	 * adds them through the `iarf_appearance_v1_provider_ids` filter; an empty or
	 * malformed answer admits nothing rather than everything.
	 *
	 * @return list<string>
	 */
	function iarf_appearance_v1_provider_ids(): array {
		$ids = array( 'iarf-theme', 'iarf-network', 'free-library', 'community-tours', 'pandatask', 'post-library' );
		if ( function_exists( 'apply_filters' ) ) {
			$ids = apply_filters( 'iarf_appearance_v1_provider_ids', $ids );
		}
		if ( ! is_array( $ids ) ) {
			return array();
		}
		$clean = array();
		foreach ( $ids as $id ) {
			if ( is_string( $id ) && '' !== $id && ! in_array( $id, $clean, true ) ) {
				$clean[] = $id;
			}
		}
		return $clean;
	}
}

if ( ! function_exists( 'iarf_appearance_v1_theme_id' ) ) {
	/**
	 * Return the provider ID that may carry the `theme` role.
	 *
	 * `iarf-theme` is the IARF preset; a host that ships another theme declares
	 * it through the `iarf_appearance_v1_theme_id` filter (and admits it in the
	 * provider ID list). The theme owns the document scope when it delivers.
	 *
	 * @return string
	 */
	function iarf_appearance_v1_theme_id(): string {
		$id = 'iarf-theme';
		if ( function_exists( 'apply_filters' ) ) {
			$id = apply_filters( 'iarf_appearance_v1_theme_id', $id );
		}
		return is_string( $id ) && '' !== $id ? $id : 'iarf-theme';
	}
}

if ( ! function_exists( 'iarf_appearance_v1_consent_cookie' ) ) {
	/**
	 * Return the cookie that carries functional consent.
	 *
	 * The IARF host's `iarf_cookie_consent` is the default. A host with another
	 * consent manager declares its cookie through the
	 * `iarf_appearance_v1_consent_cookie` filter; the cookie's payload stays the
	 * host consent contract (`{ "version": "1.0", "functional": true }`).
	 *
	 * @return string
	 */
	function iarf_appearance_v1_consent_cookie(): string {
		$name = 'iarf_cookie_consent';
		if ( function_exists( 'apply_filters' ) ) {
			$name = apply_filters( 'iarf_appearance_v1_consent_cookie', $name );
		}
		return is_string( $name ) && '' !== $name ? $name : 'iarf_cookie_consent';
	}
}

if ( ! function_exists( 'iarf_appearance_v1_register' ) ) {
	/**
	 * Register one independently packaged provider. Conflicting IDs are excluded.
	 *
	 * @param array<array-key,mixed> $provider Raw provider fields before admission.
	 * @return bool Whether this exact provider was admitted.
	 */
	function iarf_appearance_v1_register( array $provider ): bool {
		$state =& iarf_appearance_v1_state();
		$id    = $provider['id'] ?? null;
		if ( ! is_string( $id ) || ! in_array( $id, iarf_appearance_v1_provider_ids(), true ) ) {
			iarf_appearance_v1_diagnostic( 'invalid provider ID' );
			return false;
		}
		if ( isset( $state['conflicts'][ $id ] ) ) {
			return false;
		}
		$role     = $provider['role'] ?? null;
		$contract = $provider['contract'] ?? null;
		$url      = $provider['assetUrl'] ?? null;
		$hash     = $provider['assetHash'] ?? null;
		$policy   = $provider['storagePolicy'] ?? null;
		if ( ( $id === iarf_appearance_v1_theme_id() ? 'theme' !== $role : 'product' !== $role )
			|| ! is_string( $contract ) || ! preg_match( '/^1\.[0-9]+\.[0-9]+$/D', $contract )
			|| ! is_string( $url ) || ! preg_match( '~^(?:https?://[^/]+)?/[^\s<>"\']+$~D', $url )
			|| ! is_string( $hash ) || ! preg_match( '/^[a-f0-9]{64}$/D', $hash )
			|| ! is_string( $policy ) || '' === $policy ) {
			iarf_appearance_v1_diagnostic( 'invalid provider ' . $id );
			return false;
		}
		$normalized = array(
			'id'            => $id,
			'role'          => $role,
			'contract'      => $contract,
			'assetUrl'      => $url,
			'assetHash'     => $hash,
			'storagePolicy' => $policy,
		);
		if ( isset( $state['providers'][ $id ] ) ) {
			if ( $state['providers'][ $id ] === $normalized ) {
				return true;
			}
			unset( $state['providers'][ $id ] );
			$state['conflicts'][ $id ] = true;
			iarf_appearance_v1_diagnostic( 'conflicting provider ' . $id );
			return false;
		}
		if ( $state['delivered'] ) {
			iarf_appearance_v1_diagnostic( 'late provider ' . $id );
			return false;
		}
		$state['providers'][ $id ] = $normalized;
		return true;
	}
}

if ( ! function_exists( 'iarf_appearance_v1_deliver' ) ) {
	/** Select a deterministic owner and the strictest storage policy. */
	function iarf_appearance_v1_deliver(): void {
		$state =& iarf_appearance_v1_state();
		if ( $state['delivered'] || empty( $state['providers'] ) ) {
			return;
		}
		$state['delivered'] = true;
		$providers          = $state['providers'];
		ksort( $providers, SORT_STRING );
		$owner  = $providers[ iarf_appearance_v1_theme_id() ] ?? reset( $providers );
		$policy = empty( $state['conflicts'] ) ? 'allowed' : 'denied';
		foreach ( $providers as $provider ) {
			if ( ! in_array( $provider['storagePolicy'], array( 'allowed', 'functional-consent' ), true ) ) {
				$policy = 'denied';
				break;
			}
			if ( 'denied' !== $policy && 'functional-consent' === $provider['storagePolicy'] ) {
				$policy = 'functional-consent';
			}
		}
		$handle  = 'iarf-appearance-v1';
		$scripts = wp_scripts();
		if ( isset( $scripts->registered[ $handle ] ) ) {
			$existing = $scripts->registered[ $handle ];
			if ( $existing->src !== $owner['assetUrl'] || $existing->ver !== $owner['assetHash']
				|| ! empty( $existing->deps ) || ! empty( $existing->extra['group'] )
				|| ! empty( $existing->extra['strategy'] ) ) {
				iarf_appearance_v1_diagnostic( 'conflicting script handle' );
				return;
			}
		} else {
			wp_register_script( $handle, $owner['assetUrl'], array(), $owner['assetHash'], false );
		}
		$state['owner'] = array(
			'id'     => $owner['id'],
			'scope'  => 'theme' === $owner['role'] ? 'document' : 'products',
			'policy' => $policy,
		);
		wp_enqueue_script( $handle );
	}
}

if ( ! function_exists( 'iarf_appearance_v1_script_tag' ) ) {
	/**
	 * Add the selected appearance-owner attributes to its script tag.
	 *
	 * @param string $tag Original WordPress script tag.
	 * @param string $handle Registered script handle.
	 * @param string $src Source URL supplied by WordPress for this filter.
	 */
	function iarf_appearance_v1_script_tag( string $tag, string $handle, string $src ): string {
		if ( 'iarf-appearance-v1' !== $handle ) {
			return $tag;
		}
		$state =& iarf_appearance_v1_state();
		if ( null === $state['owner'] ) {
			return $tag;
		}
		$owner = $state['owner'];
		// "denied" is the fail-closed wire sentinel for an unknown provider policy.
		// The bootstrap must never treat it as a functional-consent grant.
		$attributes = ' data-iarf-owner="' . esc_attr( $owner['id'] ) . '" data-iarf-scope="' . esc_attr( $owner['scope'] )
			. '" data-iarf-storage-policy="' . esc_attr( $owner['policy'] )
			. '" data-iarf-consent-cookie="' . esc_attr( iarf_appearance_v1_consent_cookie() ) . '"';
		return preg_replace( '/<script\b/', '<script' . $attributes, $tag, 1 ) ?? $tag;
	}
}

if ( function_exists( 'add_action' ) ) {
	$iarf_appearance_v1_state =& iarf_appearance_v1_state();
	if ( ! $iarf_appearance_v1_state['hooks'] ) {
		add_action( 'wp_enqueue_scripts', 'iarf_appearance_v1_deliver', 0 );
		add_action( 'login_enqueue_scripts', 'iarf_appearance_v1_deliver', 0 );
		add_filter( 'script_loader_tag', 'iarf_appearance_v1_script_tag', 10, 3 );
		$iarf_appearance_v1_state['hooks'] = true;
	}
	unset( $iarf_appearance_v1_state );
}
