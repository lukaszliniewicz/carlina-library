<?php
/**
 * Operation-specific current-state item outline continuation.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep opaque read positions separate from authority.
 */
final class Free_Library_Item_Outline_Cursor {

	/** Maximum cursor lifetime in seconds. */
	public const TTL = 900;
	/** Maximum encoded cursor bytes. */
	public const MAX_CURSOR_BYTES = 1024;
	/** GCM nonce bytes. */
	public const NONCE_BYTES = 12;
	/** GCM authentication tag bytes. */
	public const TAG_BYTES = 16;

	/**
	 * Clock returning an integer Unix timestamp.
	 *
	 * @var Closure
	 */
	private Closure $clock;
	/**
	 * Nonce producer taking a byte length.
	 *
	 * @var Closure
	 */
	private Closure $nonce;

	/**
	 * Use production primitives unless deterministic test inputs are supplied.
	 *
	 * @param callable|null $clock Optional test clock.
	 * @param callable|null $nonce Optional test nonce producer.
	 */
	public function __construct( ?callable $clock = null, ?callable $nonce = null ) {
		$this->clock = null === $clock ? static fn(): int => time() : Closure::fromCallable( $clock );
		$this->nonce = null === $nonce ? static fn( int $length ): string => random_bytes( $length ) : Closure::fromCallable( $nonce );
	}

	/**
	 * Encrypt an operation-local current-state position, without any authority grant.
	 *
	 * @param int                 $menu_order Signed native ordering value.
	 * @param int                 $id Positive native item identity.
	 * @param array<string,mixed> $context Exact parent, principal, bearer and language context.
	 * @return string|WP_Error Opaque authenticated position or finite failure.
	 */
	public function encode( int $menu_order, int $id, array $context ): string|WP_Error {
		if ( ! $this->valid_position( $menu_order, $id ) || ! $this->valid_context( $context ) ) {
			return self::invalid_request();
		}
		$material = $this->cryptographic_context( $context );
		if ( is_wp_error( $material ) ) {
			return $material;
		}
		try {
			$now = ( $this->clock )();
			if ( ! is_int( $now ) || $now < 0 || $now > PHP_INT_MAX - self::TTL ) {
				return self::unavailable();
			}
			$plain = wp_json_encode(
				array(
					'menu_order' => $menu_order,
					'id'         => $id,
					'expires'    => $now + self::TTL,
				)
			);
			$nonce = ( $this->nonce )( self::NONCE_BYTES );
			if ( false === $plain || ! is_string( $nonce ) || self::NONCE_BYTES !== strlen( $nonce ) ) {
				return self::unavailable();
			}
			$tag    = '';
			$cipher = openssl_encrypt( $plain, 'aes-256-gcm', $material['key'], OPENSSL_RAW_DATA, $nonce, $tag, $material['aad'], self::TAG_BYTES );
			if ( false === $cipher || self::TAG_BYTES !== strlen( $tag ) ) {
				return self::unavailable();
			}
			// Canonical base64url transports authenticated binary positions, never executable code.
			$cursor = 'v1.' . rtrim( strtr( base64_encode( $nonce . $tag . $cipher ), '+/', '-_' ), '=' );
			return strlen( $cursor ) <= self::MAX_CURSOR_BYTES ? $cursor : self::unavailable();
		} catch ( Throwable $error ) {
			return self::unavailable();
		}
	}

	/**
	 * Authenticate a position against current context and expiry.
	 *
	 * @param string              $cursor Raw opaque cursor.
	 * @param array<string,mixed> $context Exact parent, principal, bearer and language context.
	 * @return array{menu_order:int,id:int}|WP_Error Position or finite refusal.
	 */
	public function decode( string $cursor, array $context ): array|WP_Error {
		if ( ! $this->valid_context( $context ) || strlen( $cursor ) > self::MAX_CURSOR_BYTES || ! str_starts_with( $cursor, 'v1.' ) ) {
			return self::invalid_request();
		}
		$encoded = substr( $cursor, 3 );
		if ( ! preg_match( '/^[A-Za-z0-9_-]+$/D', $encoded ) ) {
			return self::invalid_request();
		}
		// Strict decoding is limited to this versioned, bounded binary wire format.
		$bytes = base64_decode( strtr( $encoded, '-_', '+/' ), true );
		// Round-trip spelling rejects padding and unused-bit aliases.
		if ( false === $bytes || rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' ) !== $encoded || strlen( $bytes ) <= self::NONCE_BYTES + self::TAG_BYTES ) {
			return self::invalid_request();
		}
		$material = $this->cryptographic_context( $context );
		if ( is_wp_error( $material ) ) {
			return $material;
		}
		try {
			$plain = openssl_decrypt( substr( $bytes, self::NONCE_BYTES + self::TAG_BYTES ), 'aes-256-gcm', $material['key'], OPENSSL_RAW_DATA, substr( $bytes, 0, self::NONCE_BYTES ), substr( $bytes, self::NONCE_BYTES, self::TAG_BYTES ), $material['aad'] );
			if ( false === $plain ) {
				return self::invalid_request();
			}
			$position = json_decode( $plain, true, 4 );
			$now      = ( $this->clock )();
			if ( ! is_int( $now ) || $now < 0 || $now > PHP_INT_MAX - self::TTL ) {
				return self::unavailable();
			}
			if ( ! is_array( $position ) || array_keys( $position ) !== array( 'menu_order', 'id', 'expires' )
				|| ! is_int( $position['menu_order'] ) || ! is_int( $position['id'] ) || ! is_int( $position['expires'] )
				|| ! $this->valid_position( $position['menu_order'], $position['id'] ) || $position['expires'] <= $now || $position['expires'] > $now + self::TTL ) {
				return self::invalid_request();
			}
			return array(
				'menu_order' => $position['menu_order'],
				'id'         => $position['id'],
			);
		} catch ( Throwable $error ) {
			return self::unavailable();
		}
	}

	/**
	 * Admit only exact internal cursor context cells.
	 *
	 * @param array<string,mixed> $context Raw internal context.
	 * @return bool Whether all context cells have their required types.
	 */
	private function valid_context( array $context ): bool {
		$keys = array_keys( $context );
		sort( $keys );
		return array( 'language', 'parent_id', 'principal_id', 'share_token' ) === $keys
			&& is_int( $context['parent_id'] ) && $context['parent_id'] > 0
			&& is_int( $context['principal_id'] ) && $context['principal_id'] >= 0
			&& is_string( $context['share_token'] ) && strlen( $context['share_token'] ) <= 4096
			&& is_string( $context['language'] ) && strlen( $context['language'] ) <= 64;
	}

	/**
	 * Admit native ordering and positive item identity.
	 *
	 * @param int $menu_order Ordering value.
	 * @param int $id Item identity.
	 * @return bool Whether the position is canonical.
	 */
	private function valid_position( int $menu_order, int $id ): bool {
		return $menu_order >= -2147483648 && $menu_order <= 2147483647 && $id > 0;
	}

	/**
	 * Derive a domain-separated key and exact authenticated context.
	 *
	 * @param array<string,mixed> $context Admitted parent, principal, bearer and language context.
	 * @return array{key:string,aad:string}|WP_Error Cryptographic material or unavailable.
	 */
	private function cryptographic_context( array $context ): array|WP_Error {
		try {
			foreach ( array( 'openssl_encrypt', 'openssl_decrypt', 'openssl_get_cipher_methods', 'random_bytes', 'wp_salt', 'wp_json_encode', 'get_current_blog_id', 'home_url' ) as $primitive ) {
				if ( ! function_exists( $primitive ) ) {
					return self::unavailable();
				}
			}
			if ( ! in_array( 'aes-256-gcm', openssl_get_cipher_methods(), true ) ) {
				return self::unavailable();
			}
			$observed = $this->observe_key_configuration();
			$salt     = $observed['salt'];
			$home     = $observed['home'];
			$blog     = $observed['blog'];
			if ( ! is_string( $salt ) || strlen( $salt ) < 32 || ! is_string( $home ) || '' === $home || ! is_int( $blog ) || $blog < 1 ) {
				return self::unavailable();
			}
			$key = hash_hmac( 'sha256', 'free-library.item-outline.v1:key', $salt, true );
			$aad = wp_json_encode(
				array(
					'purpose'      => 'free-library.item-outline.v1:position',
					'parent_id'    => $context['parent_id'],
					'principal_id' => $context['principal_id'],
					'bearer'       => hash_hmac( 'sha256', 'free-library.item-outline.v1:bearer:' . $context['share_token'], $key ),
					// Preserve exact language bytes even when JSON would repair invalid UTF-8.
					'language'     => base64_encode( $context['language'] ),
					'installation' => hash( 'sha256', $blog . "\0" . $home ),
				)
			);
			return false === $aad ? self::unavailable() : array(
				'key' => $key,
				'aad' => $aad,
			);
		} catch ( Throwable $error ) {
			return self::unavailable();
		}
	}

	/**
	 * Keep WordPress/filter observations opaque until their runtime admission.
	 *
	 * @return array{salt:mixed,home:mixed,blog:mixed} Current unrefined observations.
	 */
	private function observe_key_configuration(): array {
		return array(
			'salt' => wp_salt( 'secure_auth' ),
			'home' => home_url( '/' ),
			'blog' => get_current_blog_id(),
		);
	}

	/**
	 * Refuse invalid request context or continuation without exposing its claims.
	 *
	 * @return WP_Error Generic request refusal.
	 */
	public static function invalid_request(): WP_Error {
		return new WP_Error(
			'catalogue_outline_invalid',
			__( 'The contents request is invalid or has expired. Refresh the contents and try again.', 'free-library' ),
			array( 'status' => 400 )
		);
	}

	/**
	 * Preserve the catalogue's generic unavailable response.
	 *
	 * @return WP_Error Generic availability refusal.
	 */
	public static function unavailable(): WP_Error {
		return new WP_Error(
			'catalogue_unavailable',
			__( 'The catalogue is temporarily unavailable.', 'free-library' ),
			array( 'status' => 503 )
		);
	}
}
