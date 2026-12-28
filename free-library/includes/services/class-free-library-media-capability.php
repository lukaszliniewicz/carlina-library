<?php
/**
 * Short-lived credentials for protected Library media.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bind delivery to an exact resource and reprove its current authority.
 *
 * Asset requests may lack a REST nonce, so their signed issuing principal and
 * credential provenance must survive cookie authentication clearing the user.
 * Reusable share secrets never appear in the signed payload or asset URL.
 */
final class Free_Library_Media_Capability {
	/**
	 * Credential format. Earlier credentials lack authority provenance.
	 *
	 * @var int
	 */
	const VERSION = 2;

	/**
	 * OAuth-bound credential format with a compact companion reference.
	 *
	 * @var int
	 */
	const OAUTH_VERSION = 3;

	/**
	 * OAuth-bound capability for one exact working course version.
	 *
	 * @var int
	 */
	const OAUTH_WORKING_VERSION = 4;

	/**
	 * Default credential lifetime in seconds.
	 *
	 * @var int
	 */
	const DEFAULT_TTL = 300;

	/**
	 * Maximum credential lifetime in seconds.
	 *
	 * @var int
	 */
	const MAX_TTL = 900;

	/**
	 * Maximum lifetime of a cover's credential in seconds: pictures are fetched when they are scrolled to, on pages that
	 * stay open. The authority behind it is checked again each time, as for every credential.
	 *
	 * @var int
	 */
	const COVER_TTL = 86400;

	/**
	 * The longest lifetime for an operation.
	 *
	 * @param string $action Cover, download, or reader operation.
	 */
	private static function maximum_ttl( string $action ): int {
		return 'cover' === $action ? self::COVER_TTL : self::MAX_TTL;
	}

	/**
	 * Issue one operation-bound credential after canonical item authorization.
	 *
	 * @param mixed      $item          Current item object or array.
	 * @param mixed      $action        Cover, download, or reader operation.
	 * @param mixed      $resource_type Exact resource kind.
	 * @param int|string $resource_id   Exact resource identifier.
	 * @param int        $ttl           Optional lifetime in seconds.
	 * @param int|null   $now           Optional clock override for tests.
	 * @param mixed      $share_token   Credential used by the authorizing request.
	 * @return string Empty when a credential cannot be issued safely.
	 */
	public static function issue( $item, $action, $resource_type, $resource_id, $ttl = 0, $now = null, $share_token = '' ) {
		try {
			$item = is_array( $item ) ? (object) $item : $item;
			if ( ! is_object( $item ) || ! is_string( $action ) || ! is_string( $resource_type ) ) {
				return '';
			}
			$item_id       = self::positive_id( $item->id ?? null );
			$action        = sanitize_key( $action );
			$resource_type = sanitize_key( $resource_type );
			$resource_id   = self::normalize_resource_id( $resource_id );
			if ( 0 === $item_id || ! self::valid_scope( $action, $resource_type, $resource_id ) || ! class_exists( 'Free_Library_Policy_Service' ) ) {
				return '';
			}
			$context = Free_Library_Policy_Service::media_capability_context( $item, $share_token );
			if ( ! is_array( $context ) ) {
				return '';
			}
			$delegation_reference = null;
			$oauth_actor_id       = 0;
			if ( class_exists( 'Free_Library_OAuth_Context' ) ) {
				$captured_reference = Free_Library_OAuth_Context::capture( array( 'library.read' ) );
				if ( null !== $captured_reference ) {
					if ( ! self::valid_oauth_reference( $captured_reference ) ) {
						return '';
					}
					$oauth_actor_id = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
					$oauth_context  = Free_Library_OAuth_Context::current();
					if ( $oauth_actor_id < 1 || ! is_object( $oauth_context ) || $oauth_context->actorId() !== $oauth_actor_id ) {
						return '';
					}
					$delegation_reference = $captured_reference;
				}
			}

			$now           = null === $now ? time() : (int) $now;
			$requested_ttl = $ttl > 0 ? (int) $ttl : self::DEFAULT_TTL;
			if ( function_exists( 'apply_filters' ) ) {
				$requested_ttl = (int) apply_filters( 'free_library_media_capability_ttl', $requested_ttl, $action, $resource_type, $resource_id, $item );
			}
			$ttl = min( self::maximum_ttl( $action ), max( 30, $requested_ttl ) );
			if ( $now < 1 || $now > PHP_INT_MAX - self::COVER_TTL ) {
				return '';
			}
			$expires_at = $now + $ttl;
			if ( null !== $delegation_reference ) {
				if ( $delegation_reference['exp'] <= $now ) {
					return '';
				}
				$expires_at = min( $expires_at, $delegation_reference['exp'] );
			}

			$claims = array(
				'v'   => null === $delegation_reference ? self::VERSION : self::OAUTH_VERSION,
				'i'   => $item_id,
				'a'   => $action,
				'r'   => $resource_type,
				'n'   => $resource_id,
				'u'   => null === $delegation_reference ? ( function_exists( 'get_current_user_id' ) ? max( 0, (int) get_current_user_id() ) : 0 ) : $oauth_actor_id,
				'iat' => $now,
				'exp' => $expires_at,
				'rev' => self::item_revision( $item ),
				'c'   => $context,
			);
			if ( null !== $delegation_reference ) {
				$claims['d'] = $delegation_reference;
			}
			$json = function_exists( 'wp_json_encode' ) ? wp_json_encode( $claims ) : json_encode( $claims );
			if ( ! is_string( $json ) ) {
				return '';
			}
			$payload   = self::base64_url_encode( $json );
			$signature = hash_hmac( 'sha256', $payload, self::secret(), true );
			$token     = $payload . '.' . self::base64_url_encode( $signature );
			if ( null !== $delegation_reference && strlen( $token ) > 2048 ) {
				return '';
			}
			return $token;
		} catch ( Throwable $error ) {
			return '';
		}
	}

	/**
	 * Issue an OAuth capability for one currently authorized working version.
	 *
	 * @param int      $version_id Exact canonical media version.
	 * @param int      $course_id Exact owning course context.
	 * @param string   $authority_kind Expected working or preview authority.
	 * @param int      $ttl Optional local lifetime in seconds.
	 * @param int|null $now Optional clock override for tests.
	 * @return string Empty when current delegated and native authority cannot be proved.
	 */
	public static function issue_working( int $version_id, int $course_id, string $authority_kind, int $ttl = 0, ?int $now = null ): string {
		try {
			if ( $version_id < 1 || $course_id < 1 || ! in_array( $authority_kind, array( 'working', 'preview' ), true )
				|| ! class_exists( 'Free_Library_OAuth_Context' ) || ! class_exists( 'Free_Library_Version_Navigation_Service' )
				|| ! function_exists( 'get_current_user_id' ) ) {
				return '';
			}

			$oauth_context = Free_Library_OAuth_Context::current();
			$ambient_user  = get_current_user_id();
			$actor_id      = self::working_context_actor( $oauth_context );
			if ( 0 === $actor_id || $ambient_user !== $actor_id ) {
				return '';
			}

			$version = ( new Free_Library_Version_Navigation_Service() )->authorize_working_version( $version_id, $course_id, $actor_id );
			if ( ( function_exists( 'is_wp_error' ) && is_wp_error( $version ) )
				|| self::positive_id( $version->id ?? null ) !== $version_id
				|| 'ready' !== ( $version->readiness_status ?? null )
				|| ( $version->_lms_reader_authority ?? null ) !== $authority_kind
				|| ! self::working_context_unchanged( $oauth_context, $actor_id, $ambient_user ) ) {
				return '';
			}

			$binding = self::working_version_binding( $version, $version_id );
			if ( '' === $binding || ! self::working_context_unchanged( $oauth_context, $actor_id, $ambient_user ) ) {
				return '';
			}
			$delegation_reference = Free_Library_OAuth_Context::capture( array( 'library.read' ) );
			if ( ! self::valid_oauth_reference( $delegation_reference )
				|| $delegation_reference['exp'] < 1
				|| ! self::working_context_unchanged( $oauth_context, $actor_id, $ambient_user ) ) {
				return '';
			}

			$now           = null === $now ? time() : $now;
			$requested_ttl = $ttl > 0 ? $ttl : self::DEFAULT_TTL;
			if ( $requested_ttl > self::MAX_TTL || $now < 1 || $now > PHP_INT_MAX - self::MAX_TTL || $delegation_reference['exp'] <= $now ) {
				return '';
			}
			$expires_at = min( $now + max( 30, $requested_ttl ), $delegation_reference['exp'] );
			if ( $expires_at <= $now || $expires_at - $now > self::MAX_TTL ) {
				return '';
			}

			$claims = array(
				'v'   => self::OAUTH_WORKING_VERSION,
				'a'   => 'lms_working_download',
				'c'   => $course_id,
				'n'   => $version_id,
				'm'   => $authority_kind,
				'b'   => $binding,
				'u'   => $actor_id,
				'iat' => $now,
				'exp' => $expires_at,
				'd'   => $delegation_reference,
			);
			$json   = wp_json_encode( $claims );
			if ( ! is_string( $json ) ) {
				return '';
			}
			$payload   = self::base64_url_encode( $json );
			$signature = hash_hmac( 'sha256', $payload, self::secret(), true );
			$token     = $payload . '.' . self::base64_url_encode( $signature );
			return strlen( $token ) <= 2048 && self::working_context_unchanged( $oauth_context, $actor_id, $ambient_user ) ? $token : '';
		} catch ( Throwable $error ) {
			return '';
		}
	}

	/**
	 * Verify exact scope and current policy using the signed issuing authority.
	 *
	 * @param mixed      $token         Signed media credential.
	 * @param mixed      $item          Current item object or array.
	 * @param mixed      $action        Expected operation.
	 * @param mixed      $resource_type Expected resource kind.
	 * @param int|string $resource_id   Expected resource identifier.
	 * @param int|null   $now           Optional clock override for tests.
	 * @return bool
	 */
	public static function verify( $token, $item, $action, $resource_type, $resource_id, $now = null ) {
		return null !== self::verify_authority( $token, $item, $action, $resource_type, $resource_id, $now );
	}

	/**
	 * Detect only whether a failed credential must refuse native fallback.
	 *
	 * Unverified data may restrict access here; it never supplies a principal or
	 * grants access. All positive authority comes from verify_authority().
	 *
	 * @param mixed $token Candidate credential.
	 * @return bool
	 */
	public static function requires_delegation( $token ): bool {
		if ( ! is_string( $token ) || strlen( $token ) > 2048 ) {
			return false;
		}
		$parts = explode( '.', trim( $token ) );
		if ( 2 !== count( $parts ) ) {
			return false;
		}
		$payload = self::base64_url_decode( $parts[0] );
		$claims  = false === $payload ? null : json_decode( $payload, true );
		return is_array( $claims ) && in_array( $claims['v'] ?? null, array( self::OAUTH_VERSION, self::OAUTH_WORKING_VERSION ), true );
	}

	/**
	 * Verify an exact course/version capability and repeat all live authority checks.
	 *
	 * @param mixed    $token Signed working media capability.
	 * @param int      $version_id Exact requested media version.
	 * @param int      $course_id Exact requested owning course.
	 * @param mixed    $view Exact descriptor view context.
	 * @param int|null $now Optional clock override for tests.
	 * @return array{actor_id:int,oauth:bool}|null Verified delegated actor or null.
	 */
	public static function verify_working_authority( $token, int $version_id, int $course_id, $view = null, ?int $now = null ): ?array {
		try {
			if ( $version_id < 1 || $course_id < 1 || ! is_string( $token ) || ! in_array( $view, array( null, '', 'working_draft' ), true )
				|| ! function_exists( 'get_current_user_id' ) ) {
				return null;
			}
			$ambient_user = get_current_user_id();
			$token        = trim( $token );
			if ( strlen( $token ) < 40 || strlen( $token ) > 2048 ) {
				return null;
			}
			$parts = explode( '.', $token );
			if ( 2 !== count( $parts ) || ! preg_match( '/^[A-Za-z0-9_-]+$/', $parts[0] ) || ! preg_match( '/^[A-Za-z0-9_-]+$/', $parts[1] ) ) {
				return null;
			}
			$provided_signature = self::base64_url_decode( $parts[1] );
			if ( false === $provided_signature || ! hash_equals( hash_hmac( 'sha256', $parts[0], self::secret(), true ), $provided_signature ) ) {
				return null;
			}
			$json = self::base64_url_decode( $parts[0] );
			if ( false === $json ) {
				return null;
			}
			$claims = json_decode( $json, true );
			if ( ! is_array( $claims ) ) {
				return null;
			}
			$keys = array_keys( $claims );
			sort( $keys );
			if ( array( 'a', 'b', 'c', 'd', 'exp', 'iat', 'm', 'n', 'u', 'v' ) !== $keys ) {
				return null;
			}
			foreach ( array( 'v', 'c', 'n', 'u', 'iat', 'exp' ) as $field ) {
				if ( ! is_int( $claims[ $field ] ) ) {
					return null;
				}
			}
			foreach ( array( 'a', 'b', 'm' ) as $field ) {
				if ( ! is_string( $claims[ $field ] ) ) {
					return null;
				}
			}
			if ( self::OAUTH_WORKING_VERSION !== $claims['v'] || 'lms_working_download' !== $claims['a']
				|| ! in_array( $claims['m'], array( 'working', 'preview' ), true )
				|| 1 !== preg_match( '/^[a-f0-9]{64}$/D', $claims['b'] )
				|| ! self::valid_oauth_reference( $claims['d'] )
				|| $version_id !== $claims['n'] || $course_id !== $claims['c'] || $claims['u'] < 1
				|| ( 0 !== $ambient_user && $claims['u'] !== $ambient_user ) ) {
				return null;
			}
			if ( ( 'working' === $claims['m'] && ! in_array( $view, array( null, '' ), true ) )
				|| ( 'preview' === $claims['m'] && 'working_draft' !== $view ) ) {
				return null;
			}

			$now = null === $now ? time() : $now;
			if ( $now < 1 || $now > PHP_INT_MAX - self::MAX_TTL
				|| $claims['iat'] < 1 || $claims['iat'] > $now + 30
				|| $claims['exp'] <= $now || $claims['exp'] <= $claims['iat']
				|| $claims['exp'] - $claims['iat'] > self::MAX_TTL
				|| $claims['exp'] > $claims['d']['exp'] ) {
				return null;
			}
			if ( ! class_exists( 'Free_Library_OAuth_Context' )
				|| ! class_exists( 'Free_Library_Version_Navigation_Service' ) || get_current_user_id() !== $ambient_user ) {
				return null;
			}

			$version = ( new Free_Library_Version_Navigation_Service() )->authorize_working_version( $version_id, $course_id, $claims['u'] );
			if ( ( function_exists( 'is_wp_error' ) && is_wp_error( $version ) )
				|| self::positive_id( $version->id ?? null ) !== $version_id
				|| 'ready' !== ( $version->readiness_status ?? null )
				|| ( $version->_lms_reader_authority ?? null ) !== $claims['m']
				|| get_current_user_id() !== $ambient_user ) {
				return null;
			}
			$binding = self::working_version_binding( $version, $version_id );
			if ( '' === $binding || ! hash_equals( $claims['b'], $binding ) ) {
				return null;
			}
			if ( get_current_user_id() !== $ambient_user ) {
				return null;
			}
			if ( ! Free_Library_OAuth_Context::verify( $claims['d'], $claims['u'], array( 'library.read' ) )
				|| get_current_user_id() !== $ambient_user ) {
				return null;
			}

			return array(
				'actor_id' => $claims['u'],
				'oauth'    => true,
			);
		} catch ( Throwable $error ) {
			return null;
		}
	}

	/**
	 * Verify the signed capability and return the principal and credential format.
	 *
	 * Format 3 additionally requires current companion delegation reproof after
	 * the local signature, scope, revision, expiry, and item-policy checks pass.
	 *
	 * @param mixed      $token         Signed media credential.
	 * @param mixed      $item          Current item object or array.
	 * @param mixed      $action        Expected operation.
	 * @param mixed      $resource_type Expected resource kind.
	 * @param int|string $resource_id   Expected resource identifier.
	 * @param int|null   $now           Optional clock override for tests.
	 * @return array{actor_id:int,oauth:bool}|null Verified authority or null on any failure.
	 */
	public static function verify_authority( $token, $item, $action, $resource_type, $resource_id, $now = null ) {
		try {
			$item = is_array( $item ) ? (object) $item : $item;
			if ( ! is_object( $item ) || ! is_string( $token ) || ! is_string( $action ) || ! is_string( $resource_type ) ) {
				return null;
			}
			$token         = trim( $token );
			$item_id       = self::positive_id( $item->id ?? null );
			$action        = sanitize_key( $action );
			$resource_type = sanitize_key( $resource_type );
			$resource_id   = self::normalize_resource_id( $resource_id );
			if ( 0 === $item_id || strlen( $token ) < 40 || strlen( $token ) > 2048 || ! self::valid_scope( $action, $resource_type, $resource_id ) ) {
				return null;
			}
			$parts = explode( '.', $token );
			if ( 2 !== count( $parts ) || ! preg_match( '/^[A-Za-z0-9_-]+$/', $parts[0] ) || ! preg_match( '/^[A-Za-z0-9_-]+$/', $parts[1] ) ) {
				return null;
			}
			$provided_signature = self::base64_url_decode( $parts[1] );
			if ( false === $provided_signature || ! hash_equals( hash_hmac( 'sha256', $parts[0], self::secret(), true ), $provided_signature ) ) {
				return null;
			}
			$json = self::base64_url_decode( $parts[0] );
			if ( false === $json ) {
				return null;
			}
			$claims = json_decode( $json, true );
			if ( ! is_array( $claims ) || ! is_int( $claims['v'] ?? null ) ) {
				return null;
			}
			$keys = array_keys( $claims );
			sort( $keys );
			$is_oauth      = self::OAUTH_VERSION === $claims['v'];
			$expected_keys = $is_oauth
				? array( 'a', 'c', 'd', 'exp', 'i', 'iat', 'n', 'r', 'rev', 'u', 'v' )
				: array( 'a', 'c', 'exp', 'i', 'iat', 'n', 'r', 'rev', 'u', 'v' );
			if ( ( ! $is_oauth && self::VERSION !== $claims['v'] ) || $expected_keys !== $keys ) {
				return null;
			}
			foreach ( array( 'v', 'i', 'u', 'iat', 'exp' ) as $field ) {
				if ( ! is_int( $claims[ $field ] ) ) {
					return null;
				}
			}
			foreach ( array( 'a', 'r', 'n', 'rev' ) as $field ) {
				if ( ! is_string( $claims[ $field ] ) ) {
					return null;
				}
			}
			if ( ! is_array( $claims['c'] ) || ( $is_oauth && ! self::valid_oauth_reference( $claims['d'] ?? null ) ) ) {
				return null;
			}
			$now = null === $now ? time() : (int) $now;
			if ( $item_id !== $claims['i']
				|| $action !== $claims['a']
				|| $resource_type !== $claims['r']
				|| $resource_id !== $claims['n']
				|| ( $is_oauth ? $claims['u'] < 1 : $claims['u'] < 0 )
				|| $now < 1
				|| $now > PHP_INT_MAX - self::COVER_TTL
				|| $claims['iat'] < 1
				|| $claims['iat'] > $now + 30
				|| ( $is_oauth ? $claims['exp'] <= $now : $claims['exp'] < $now )
				|| $claims['exp'] <= $claims['iat']
				|| $claims['exp'] - $claims['iat'] > self::maximum_ttl( $action )
				|| ( $is_oauth && $claims['exp'] > $claims['d']['exp'] )
				|| ! hash_equals( self::item_revision( $item ), $claims['rev'] )
			) {
				return null;
			}

			// A nonce-free asset request may have no authenticated user. A different
			// authenticated account still cannot replay a named account's credential.
			$current_user = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
			$issued_user  = $claims['u'];
			if ( 0 !== $current_user && 0 !== $issued_user && $current_user !== $issued_user ) {
				return null;
			}
			if ( ! class_exists( 'Free_Library_Policy_Service' ) ) {
				return null;
			}
			$decision = Free_Library_Policy_Service::decide_media_capability( $item, $action, $issued_user, $claims['c'] );
			if ( true !== ( $decision['allowed'] ?? null ) ) {
				return null;
			}
			if ( $is_oauth ) {
				if ( ! class_exists( 'Free_Library_OAuth_Context' ) || ! Free_Library_OAuth_Context::verify( $claims['d'], $issued_user, array( 'library.read' ) ) ) {
					return null;
				}
			}

			return array(
				'actor_id' => $issued_user,
				'oauth'    => $is_oauth,
			);
		} catch ( Throwable $error ) {
			return null;
		}
	}

	/**
	 * Read the current delegated actor without substituting ambient identity.
	 *
	 * @param mixed $context Current companion-verified request context.
	 * @return int Positive actor ID, or zero when the context is malformed.
	 */
	private static function working_context_actor( $context ) {
		if ( ! is_object( $context ) || ! method_exists( $context, 'actorId' ) ) {
			return 0;
		}
		$actor_id = $context->actorId();
		return is_int( $actor_id ) && $actor_id > 0 ? $actor_id : 0;
	}

	/**
	 * Confirm issuance callbacks preserved the original context and ambient user.
	 *
	 * @param object $context Original companion-verified context.
	 * @param int    $actor_id Original delegated actor.
	 * @param int    $ambient_user Original WordPress user.
	 * @return bool
	 * @phpstan-impure Reads mutable request context and WordPress identity.
	 */
	private static function working_context_unchanged( $context, int $actor_id, int $ambient_user ): bool {
		if ( ! class_exists( 'Free_Library_OAuth_Context' ) || Free_Library_OAuth_Context::current() !== $context
			|| self::working_context_actor( $context ) !== $actor_id
			|| Free_Library_OAuth_Context::current() !== $context || ! function_exists( 'get_current_user_id' ) ) {
			return false;
		}
		return get_current_user_id() === $ambient_user;
	}

	/**
	 * Bind the exact native version identity without serializing unknown fields.
	 *
	 * @param mixed $version Current native version row.
	 * @param int   $version_id Requested canonical version ID.
	 * @return string Keyed opaque binding, or empty when the row is malformed.
	 */
	private static function working_version_binding( $version, int $version_id ): string {
		if ( ! is_object( $version ) || ! class_exists( 'Free_Library_Version_TOC_Service' ) ) {
			return '';
		}
		foreach ( array( 'id', 'item_id', 'source_version_id', 'source_metadata', 'author_id', 'version_role', 'readiness_status' ) as $field ) {
			if ( ! property_exists( $version, $field ) ) {
				return '';
			}
		}
		foreach ( array( 'source_type', 'source_value', 'source_hash', 'original_filename' ) as $field ) {
			if ( ! property_exists( $version, $field ) || ( ! is_string( $version->{$field} ) && null !== $version->{$field} ) ) {
				return '';
			}
		}
		if ( ! property_exists( $version, 'file_type' ) || ! is_string( $version->file_type )
			|| false === self::canonical_nonnegative_id( $version->is_encrypted ?? null ) ) {
			return '';
		}

		$row_id            = self::positive_id( $version->id );
		$item_id           = self::canonical_nonnegative_id( $version->item_id );
		$source_version_id = self::canonical_nonnegative_id( $version->source_version_id, true );
		$author_id         = self::canonical_nonnegative_id( $version->author_id );
		if ( $row_id !== $version_id || false === $item_id || false === $source_version_id || false === $author_id
			|| ( ! is_string( $version->source_metadata ) && null !== $version->source_metadata )
			|| ! is_string( $version->version_role ) || ! is_string( $version->readiness_status ) ) {
			return '';
		}

		$source_fingerprint = ( new Free_Library_Version_TOC_Service() )->source_fingerprint( $version );
		if ( 1 !== preg_match( '/^[a-f0-9]{64}$/D', $source_fingerprint ) ) {
			return '';
		}
		$identity = array(
			'version_id'         => $row_id,
			'source_fingerprint' => $source_fingerprint,
			'item_id'            => $item_id,
			'source_version_id'  => $source_version_id,
			'source_metadata'    => $version->source_metadata,
			'author_id'          => $author_id,
			'version_role'       => $version->version_role,
			'readiness_status'   => $version->readiness_status,
		);
		$json     = wp_json_encode( $identity );
		return is_string( $json ) ? hash_hmac( 'sha256', $json, self::secret() ) : '';
	}

	/**
	 * Admit a canonical nonnegative native identifier without integer overflow.
	 *
	 * @param mixed $value Candidate database ID.
	 * @param bool  $allow_null Whether a native nullable ID is accepted.
	 * @return int|null|false Canonical integer, preserved null, or false when invalid.
	 */
	private static function canonical_nonnegative_id( $value, bool $allow_null = false ) {
		if ( $allow_null && null === $value ) {
			return null;
		}
		if ( is_int( $value ) ) {
			return $value >= 0 ? $value : false;
		}
		if ( is_string( $value ) && preg_match( '/^(?:0|[1-9][0-9]*)$/D', $value ) ) {
			$id = (int) $value;
			return $id >= 0 && (string) $id === $value ? $id : false;
		}
		return false;
	}

	/**
	 * Validate the exact compact delegation reference carried by format 3.
	 *
	 * @param mixed $reference Candidate delegated credential reference.
	 * @return bool
	 */
	private static function valid_oauth_reference( $reference ) {
		if ( ! is_array( $reference ) || 3 !== count( $reference ) ) {
			return false;
		}
		$keys = array_keys( $reference );
		sort( $keys );
		if ( array( 'binding', 'exp', 'id' ) !== $keys
			|| ! is_string( $reference['id'] )
			|| '' === $reference['id']
			|| strlen( $reference['id'] ) > 2048
			|| 1 !== preg_match( '/^[\x21-\x7E]+$/D', $reference['id'] )
			|| ! is_int( $reference['exp'] )
			|| $reference['exp'] < 1
			|| ! is_string( $reference['binding'] )
			|| 1 !== preg_match( '/^[a-f0-9]{64}$/D', $reference['binding'] ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Admit only the existing finite operation/resource combinations.
	 *
	 * @param string $action Operation.
	 * @param string $resource_type Resource kind.
	 * @param string $resource_id Normalized identifier.
	 * @return bool
	 */
	private static function valid_scope( $action, $resource_type, $resource_id ) {
		if ( '' === $resource_id ) {
			return false;
		}
		$scopes = array(
			'cover'    => array( 'cover' ),
			'download' => array( 'item', 'translation', 'version' ),
			'reader'   => array( 'version' ),
		);
		return isset( $scopes[ $action ] ) && in_array( $resource_type, $scopes[ $action ], true );
	}

	/**
	 * Preserve the existing resource identifier normalization.
	 *
	 * @param mixed $resource_id Candidate identifier.
	 * @return string
	 */
	private static function normalize_resource_id( $resource_id ) {
		if ( ! is_int( $resource_id ) && ! is_string( $resource_id ) ) {
			return '';
		}
		if ( is_int( $resource_id ) || ctype_digit( $resource_id ) ) {
			return (string) max( 0, (int) $resource_id );
		}
		return sanitize_key( $resource_id );
	}

	/**
	 * Admit canonical positive native item identifiers without overflow.
	 *
	 * @param mixed $value Candidate identifier.
	 * @return int
	 */
	private static function positive_id( $value ) {
		if ( is_int( $value ) ) {
			return $value > 0 ? $value : 0;
		}
		if ( is_string( $value ) && preg_match( '/^[1-9][0-9]*$/D', $value ) ) {
			$id = (int) $value;
			return $id > 0 && (string) $id === $value ? $id : 0;
		}
		return 0;
	}

	/**
	 * Bind the credential to the existing current-item revision inputs.
	 *
	 * @param object $item Current item row.
	 * @return string
	 */
	private static function item_revision( $item ) {
		$fields = array(
			(int) ( $item->id ?? 0 ),
			(string) ( $item->status ?? '' ),
			(string) ( $item->visibility ?? '' ),
			(string) ( $item->access_level ?? '' ),
			(string) ( $item->sharing_token ?? '' ),
			(int) ( $item->content_revision ?? 0 ),
			(string) ( $item->date_modified ?? ( $item->date_updated ?? '' ) ),
			! empty( $item->lms_mode ) ? 1 : 0,
		);
		return hash_hmac( 'sha256', implode( "\n", $fields ), self::secret() );
	}

	/**
	 * Derive the existing signing key from WordPress's authentication salt.
	 *
	 * @return string
	 * @throws RuntimeException When the host cannot supply a nonempty salt.
	 */
	private static function secret() {
		$salt = function_exists( 'wp_salt' ) ? wp_salt( 'secure_auth' ) : ( defined( 'AUTH_SALT' ) ? AUTH_SALT : '' );
		if ( ! is_string( $salt ) || '' === $salt ) {
			throw new RuntimeException( 'Media signing authority unavailable.' );
		}
		return hash( 'sha256', 'free-library-media-capability|' . $salt, true );
	}

	/**
	 * Encode one credential component.
	 *
	 * @param string $value Component bytes.
	 * @return string
	 */
	private static function base64_url_encode( $value ) {
		return rtrim( strtr( base64_encode( $value ), '+/', '-_' ), '=' );
	}

	/**
	 * Decode one credential component.
	 *
	 * @param string $value Encoded component.
	 * @return string|false
	 */
	private static function base64_url_decode( $value ) {
		$remainder = strlen( $value ) % 4;
		if ( $remainder ) {
			$value .= str_repeat( '=', 4 - $remainder );
		}
		return base64_decode( strtr( $value, '-_', '+/' ), true );
	}
}
