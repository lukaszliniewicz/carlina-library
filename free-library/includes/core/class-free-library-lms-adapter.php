<?php
/**
 * Adapts the optional LMS gateway to Library authority decisions.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Versioned, fail-closed boundary to the host LMS authority.
 *
 * The Library never derives ownership or permission from plugin installation
 * context. A present but unhealthy gateway is authoritative for failure, and
 * an absent gateway leaves LMS-owned projections unavailable.
 */
final class Free_Library_LMS_Adapter {
	const CONTRACT_VERSION = 1;
	const GATEWAY_CLASS    = 'IARF_LMS_Library_Gateway';

	/**
	 * Cached result of the optional gateway contract readiness check.
	 *
	 * @var array{ready:bool,reason:string}|null
	 */
	private static $gateway_readiness_cache = null;

	/**
	 * Cached public author-course responses indexed by author ID.
	 *
	 * @var array<int,array{contract_version:int,ready:bool,author_id:int,courses:array<int,array<string,mixed>>,reason:string}>
	 */
	private static $public_author_courses_cache = array();

	/**
	 * Read the optional public course projection for a bibliographic author.
	 *
	 * Calls the optional host gateway capability
	 * `IARF_LMS_Library_Gateway::public_author_courses()` and normalizes the
	 * anonymous public-only whitelist. Missing capability, unhealthy gateway,
	 * throwing or malformed responses fail closed with an empty course list.
	 * There is intentionally no legacy fallback: LMS tables are never read
	 * here or elsewhere in Library outside this adapter.
	 *
	 * @param mixed $author_id Raw author identifier cast before validation.
	 * @return array{contract_version:int,ready:bool,author_id:int,courses:array<int,array<string,mixed>>,reason:string}
	 */
	public static function public_author_courses( $author_id ) {
		$author_id = max( 0, (int) $author_id );
		if ( $author_id < 1 ) {
			return array(
				'contract_version' => self::CONTRACT_VERSION,
				'ready'            => false,
				'author_id'        => 0,
				'courses'          => array(),
				'reason'           => 'invalid_author_id',
			);
		}
		if ( array_key_exists( $author_id, self::$public_author_courses_cache ) ) {
			return self::$public_author_courses_cache[ $author_id ];
		}

		if ( ! class_exists( self::GATEWAY_CLASS ) ) {
			$result = array(
				'contract_version' => self::CONTRACT_VERSION,
				'ready'            => false,
				'author_id'        => $author_id,
				'courses'          => array(),
				'reason'           => 'gateway_absent',
			);
			self::$public_author_courses_cache[ $author_id ] = $result;
			return $result;
		}

		$ready = self::gateway_readiness();
		if ( empty( $ready['ready'] ) ) {
			$unavailable_reason = self::safe_key( $ready['reason'] );
			$result             = array(
				'contract_version' => self::CONTRACT_VERSION,
				'ready'            => false,
				'author_id'        => $author_id,
				'courses'          => array(),
				'reason'           => $unavailable_reason ? $unavailable_reason : 'gateway_unready',
			);
			self::$public_author_courses_cache[ $author_id ] = $result;
			return $result;
		}

		if ( ! self::has_public_static_method( self::GATEWAY_CLASS, 'public_author_courses', 1, 1 ) ) {
			$result = array(
				'contract_version' => self::CONTRACT_VERSION,
				'ready'            => false,
				'author_id'        => $author_id,
				'courses'          => array(),
				'reason'           => 'gateway_capability_unavailable',
			);
			self::$public_author_courses_cache[ $author_id ] = $result;
			return $result;
		}

		try {
			$response = call_user_func( array( self::GATEWAY_CLASS, 'public_author_courses' ), $author_id );
		} catch ( Throwable $error ) {
			$result = array(
				'contract_version' => self::CONTRACT_VERSION,
				'ready'            => false,
				'author_id'        => $author_id,
				'courses'          => array(),
				'reason'           => 'gateway_author_courses_error',
			);
			self::$public_author_courses_cache[ $author_id ] = $result;
			return $result;
		}

		$normalized                                      = self::normalize_author_courses( $response, $author_id );
		self::$public_author_courses_cache[ $author_id ] = $normalized;
		return $normalized;
	}

	/**
	 * Optional immutable authority for an exact canonical Library version.
	 *
	 * @param mixed $course_id Course identifier.
	 * @param mixed $library_version_id Canonical version identifier.
	 * @param mixed $user_id Explicit principal; zero is anonymous.
	 * @return array<string,mixed>
	 */
	public static function authorize_published_media_read( $course_id, $library_version_id, $user_id = null ) {
		$course_id  = max( 0, self::media_integer( $course_id, 1 ) );
		$version_id = max( 0, self::media_integer( $library_version_id, 1 ) );
		try {
			if ( null === $user_id && function_exists( 'get_current_user_id' ) ) {
				$user_id = get_current_user_id();
			}
			$user_id = self::media_integer( $user_id, 0 );
			if ( $course_id < 1 || $version_id < 1 || $user_id < 0 ) {
				return self::media_result( 'deny', 'invalid_request', $course_id, $version_id );
			}
			$ready = self::gateway_readiness();
			if ( empty( $ready['ready'] ) ) {
				return self::media_result( 'unavailable', $ready['reason'], $course_id, $version_id );
			}
			if ( ! self::has_exact_media_method( __FUNCTION__ ) ) {
				return self::media_result( 'unavailable', 'gateway_capability_unavailable', $course_id, $version_id );
			}
			$response = call_user_func( array( self::GATEWAY_CLASS, __FUNCTION__ ), $course_id, $version_id, $user_id );
			$pairs    = array(
				'allow'       => array( 'published_content_allowed' ),
				'deny'        => array( 'invalid_request', 'course_not_found', 'lifecycle_not_published', 'published_revision_missing', 'published_snapshot_unavailable', 'published_source_not_found', 'published_source_unready', 'policy_denied' ),
				'unavailable' => array( 'incompatible', 'schema_unready', 'migration_pending', 'degraded', 'publication_read_failed', 'authorization_failed' ),
			);
			$keys     = array( 'decision', 'reason', 'course_id', 'library_version_id', 'contract_version' );
			if ( ! is_array( $response ) || count( $response ) !== count( $keys ) || array_diff( $keys, array_keys( $response ) )
				|| ! is_string( $response['decision'] ) || ! is_string( $response['reason'] )
				|| ! isset( $pairs[ $response['decision'] ] ) || ! in_array( $response['reason'], $pairs[ $response['decision'] ], true )
				|| ! is_int( $response['course_id'] ) || $course_id !== $response['course_id']
				|| ! is_int( $response['library_version_id'] ) || $version_id !== $response['library_version_id']
				|| self::CONTRACT_VERSION !== $response['contract_version'] ) {
				return self::media_result( 'unavailable', 'gateway_authorization_malformed', $course_id, $version_id );
			}
			return array_merge( $response, array( 'source' => 'gateway' ) );
		} catch ( Throwable $error ) {
			return self::media_result( 'unavailable', 'gateway_authorization_error', $course_id, $version_id );
		}
	}

	/**
	 * Check the optional exact-principal capability signature.
	 *
	 * @param string $method Method name.
	 * @return bool
	 */
	private static function has_exact_media_method( $method ) {
		if ( ! is_callable( array( self::GATEWAY_CLASS, $method ) ) ) {
			return false;
		}
		$reflection = new ReflectionMethod( self::GATEWAY_CLASS, $method );
		return $reflection->isPublic() && $reflection->isStatic() && ! $reflection->isVariadic()
			&& 3 === $reflection->getNumberOfParameters() && $reflection->getNumberOfRequiredParameters() <= 2;
	}

	/**
	 * Normalize an exact identifier without coercion or overflow.
	 *
	 * @param mixed $value Identifier input.
	 * @param int   $minimum Smallest accepted value.
	 * @return int
	 */
	private static function media_integer( $value, $minimum ) {
		if ( ! is_int( $value ) && ( ! is_string( $value ) || ! preg_match( '/^(?:0|[1-9][0-9]*)$/', $value ) ) ) {
			return -1;
		}
		$value = filter_var( $value, FILTER_VALIDATE_INT );
		return false !== $value && $value >= $minimum ? $value : -1;
	}

	/**
	 * Return a local failure without claiming gateway provenance.
	 *
	 * @param string $decision Decision.
	 * @param string $reason Admitted refusal reason.
	 * @param int    $course_id Course identifier.
	 * @param int    $version_id Version identifier.
	 * @return array<string,mixed>
	 */
	private static function media_result( $decision, $reason, $course_id, $version_id ) {
		return array(
			'decision'           => $decision,
			'reason'             => $reason,
			'course_id'          => $course_id,
			'library_version_id' => $version_id,
			'contract_version'   => self::CONTRACT_VERSION,
			'source'             => 'none',
		);
	}

	/**
	 * Request an LMS projection decision for a course and explicit principal.
	 *
	 * @param mixed $course_id Raw course identifier cast before validation.
	 * @param mixed $action Raw projection action cast to a string before validation.
	 * @param mixed $user_id Optional principal value; null may resolve to the current WordPress user.
	 * @return array{decision:string,reason:string,course_id:int,published_revision_id:int,source:string}
	 */
	public static function authorize_projection( $course_id, $action, $user_id = null ) {
		$course_id = max( 0, (int) $course_id );
		$action    = (string) $action;
		$user_id   = null === $user_id && function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : (int) $user_id;
		if ( $course_id < 1 ) {
			return self::unavailable( $course_id, 'invalid_course_id' );
		}
		if ( ! in_array( $action, array( 'overview', 'content' ), true ) ) {
			return self::unavailable( $course_id, 'invalid_action' );
		}
		$user_id = max( 0, $user_id );

		if ( class_exists( self::GATEWAY_CLASS ) ) {
			return self::gateway_authorize( $course_id, $action, $user_id );
		}

		return self::unavailable( $course_id, 'gateway_absent' );
	}

	/**
	 * The host course translations workspace, when the LMS integration is
	 * active.
	 *
	 * The editor route belongs to the LMS integration, so it is built here and
	 * nowhere else in the Library. An inactive integration yields no URL.
	 *
	 * @param mixed  $course_id Raw course identifier cast before validation.
	 * @param string $course_identifier Course slug or other stable route segment.
	 * @return string Editor URL, or an empty string when the integration is inactive.
	 */
	public static function course_edit_url( $course_id, $course_identifier ) {
		$course_id         = max( 0, (int) $course_id );
		$course_identifier = trim( (string) $course_identifier );
		if ( $course_id < 1 || '' === $course_identifier || ! class_exists( self::GATEWAY_CLASS ) ) {
			return '';
		}
		return add_query_arg( 'workspace', 'translations', home_url( '/network/courses/' . rawurlencode( $course_identifier ) . '/edit/' ) );
	}

	/**
	 * Request the canonical URL for an LMS course and explicit principal.
	 *
	 * @param mixed $course_id Raw course identifier cast before validation.
	 * @param mixed $user_id Principal identifier cast before the gateway request.
	 * @return array{decision:string,reason:string,course_id:int,published_revision_id:int,url:string,source:string}
	 */
	public static function canonical_url( $course_id, $user_id = 0 ) {		$course_id = max( 0, (int) $course_id );
		$user_id   = max( 0, (int) $user_id );
		if ( $course_id < 1 ) {
			return self::unavailable_canonical( $course_id, 'invalid_course_id' );
		}

		if ( class_exists( self::GATEWAY_CLASS ) ) {
			return self::gateway_canonical_url( $course_id, $user_id );
		}

		return self::unavailable_canonical( $course_id, 'gateway_absent' );
	}

	/**
	 * Return a request-stable cache discriminator for the current authority.
	 *
	 * Cached public catalogue responses use this only when their query was
	 * influenced by an LMS-owned projection. A readiness transition therefore
	 * invalidates the response before it can bypass a fresh authorization
	 * decision, while standalone catalogues do not load optional LMS code.
	 *
	 * @return string
	 */
	public static function cache_signature() {
		if ( class_exists( self::GATEWAY_CLASS ) ) {
			$readiness = self::gateway_readiness();
			return implode(
				':',
				array(
					'gateway',
					(string) self::CONTRACT_VERSION,
					! empty( $readiness['ready'] ) ? 'ready' : 'unready',
					self::safe_key( $readiness['reason'] ),
				)
			);
		}

		return 'absent:' . self::CONTRACT_VERSION . ':unavailable';
	}

	/**
	 * Call and normalize the ready gateway projection authorization method.
	 *
	 * @param int    $course_id Validated course identifier.
	 * @param string $action Validated projection action.
	 * @param int    $user_id Normalized explicit principal identifier.
	 * @return array{decision:string,reason:string,course_id:int,published_revision_id:int,source:string}
	 */
	private static function gateway_authorize( $course_id, $action, $user_id ) {
		$ready = self::gateway_readiness();
		if ( empty( $ready['ready'] ) ) {
			return self::unavailable( $course_id, $ready['reason'] );
		}

		try {
			$response = call_user_func( array( self::GATEWAY_CLASS, 'authorize_projection' ), $course_id, $action, $user_id );
		} catch ( Throwable $error ) {
			return self::unavailable( $course_id, 'gateway_authorization_error' );
		}
		return self::normalize_decision( $response, $course_id, 'gateway' );
	}

	/**
	 * Call and normalize the ready gateway canonical URL method.
	 *
	 * @param int $course_id Validated course identifier.
	 * @param int $user_id Normalized explicit principal identifier.
	 * @return array{decision:string,reason:string,course_id:int,published_revision_id:int,url:string,source:string}
	 */
	private static function gateway_canonical_url( $course_id, $user_id ) {
		$ready = self::gateway_readiness();
		if ( empty( $ready['ready'] ) ) {
			return self::unavailable_canonical( $course_id, $ready['reason'] );
		}

		try {
			$response = call_user_func( array( self::GATEWAY_CLASS, 'canonical_url' ), $course_id, $user_id );
		} catch ( Throwable $error ) {
			return self::unavailable_canonical( $course_id, 'gateway_canonical_error' );
		}
		return self::normalize_canonical( $response, $course_id, 'gateway' );
	}

	/**
	 * Validate and cache the optional gateway contract readiness result.
	 *
	 * @return array{ready:bool,reason:string} Readiness state and guarded reason.
	 */
	private static function gateway_readiness() {
		if ( null !== self::$gateway_readiness_cache ) {
			return self::$gateway_readiness_cache;
		}

		$required = array(
			'contract_version'     => array(
				'minimum' => 0,
				'maximum' => 0,
			),
			'readiness'            => array(
				'minimum' => 0,
				'maximum' => 0,
			),
			'authorize_projection' => array(
				'minimum' => 2,
				'maximum' => 3,
			),
			'canonical_url'        => array(
				'minimum' => 1,
				'maximum' => 2,
			),
		);
		if ( ! defined( self::GATEWAY_CLASS . '::CONTRACT_VERSION' ) || self::CONTRACT_VERSION !== constant( self::GATEWAY_CLASS . '::CONTRACT_VERSION' ) ) {
			$result                        = array(
				'ready'  => false,
				'reason' => 'gateway_contract_constant_mismatch',
			);
			self::$gateway_readiness_cache = $result;
			return $result;
		}
		foreach ( $required as $method => $shape ) {
			if ( ! self::has_public_static_method( self::GATEWAY_CLASS, $method, $shape['minimum'], $shape['maximum'] ) ) {
				$result                        = array(
					'ready'  => false,
					'reason' => 'gateway_method_incompatible',
				);
				self::$gateway_readiness_cache = $result;
				return $result;
			}
		}
		try {
			$version   = call_user_func( array( self::GATEWAY_CLASS, 'contract_version' ) );
			$readiness = call_user_func( array( self::GATEWAY_CLASS, 'readiness' ) );
		} catch ( Throwable $error ) {
			$result                        = array(
				'ready'  => false,
				'reason' => 'gateway_readiness_error',
			);
			self::$gateway_readiness_cache = $result;
			return $result;
		}
		if ( self::CONTRACT_VERSION !== $version || ! is_array( $readiness ) ) {
			$result                        = array(
				'ready'  => false,
				'reason' => 'gateway_contract_version_mismatch',
			);
			self::$gateway_readiness_cache = $result;
			return $result;
		}
		foreach ( array( 'contract_version', 'ready', 'status', 'reason', 'installed_db_version', 'required_db_version' ) as $field ) {
			if ( ! array_key_exists( $field, $readiness ) ) {
				$result                        = array(
					'ready'  => false,
					'reason' => 'gateway_readiness_malformed',
				);
				self::$gateway_readiness_cache = $result;
				return $result;
			}
		}
		$contract_version     = $readiness['contract_version'];
		$ready                = $readiness['ready'];
		$status               = self::safe_key( $readiness['status'] );
		$reason               = self::safe_key( $readiness['reason'] );
		$installed_db_version = $readiness['installed_db_version'];
		$required_db_version  = $readiness['required_db_version'];
		if ( ! is_int( $contract_version ) || ! is_bool( $ready ) || '' === $status || '' === $reason
			|| ! is_string( $installed_db_version ) || ! is_string( $required_db_version ) ) {
			$result                        = array(
				'ready'  => false,
				'reason' => 'gateway_readiness_malformed',
			);
			self::$gateway_readiness_cache = $result;
			return $result;
		}
		if ( self::CONTRACT_VERSION !== $contract_version || true !== $ready || 'ready' !== $status ) {
			$result                        = array(
				'ready'  => false,
				'reason' => $reason ? $reason : 'gateway_unready',
			);
			self::$gateway_readiness_cache = $result;
			return $result;
		}
		$result                        = array(
			'ready'  => true,
			'reason' => 'gateway_ready',
		);
		self::$gateway_readiness_cache = $result;
		return $result;
	}

	/**
	 * Validate and normalize the optional public author-course response.
	 *
	 * @param mixed $response Raw gateway response checked against the public course schema.
	 * @param int   $author_id Normalized author identifier expected in the response.
	 * @return array{contract_version:int,ready:bool,author_id:int,courses:list<array<string,mixed>>,reason:string}
	 */
	private static function normalize_author_courses( $response, $author_id ) {
		$malformed = array(
			'contract_version' => self::CONTRACT_VERSION,
			'ready'            => false,
			'author_id'        => $author_id,
			'courses'          => array(),
			'reason'           => 'gateway_author_courses_malformed',
		);
		if ( ! is_array( $response ) ) {
			return $malformed;
		}
		$contract_version   = $response['contract_version'] ?? null;
		$ready              = $response['ready'] ?? null;
		$returned_author_id = self::positive_integer( $response['author_id'] ?? 0 );
		$courses            = $response['courses'] ?? null;
		$reason             = self::safe_key( $response['reason'] ?? '' );
		if ( self::CONTRACT_VERSION !== $contract_version || ! is_bool( $ready )
			|| $returned_author_id !== $author_id || ! is_array( $courses ) || '' === $reason ) {
			return $malformed;
		}
		if ( ! $ready ) {
			return array(
				'contract_version' => self::CONTRACT_VERSION,
				'ready'            => false,
				'author_id'        => $author_id,
				'courses'          => array(),
				'reason'           => $reason,
			);
		}
		$normalized = array();
		$seen       = array();
		foreach ( $courses as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$course_id       = self::positive_integer( $row['course_id'] ?? 0 );
			$revision_id     = self::positive_integer( $row['published_revision_id'] ?? 0 );
			$library_item_id = self::nonnegative_integer( $row['library_item_id'] ?? null );
			$title           = isset( $row['title'] ) && is_string( $row['title'] ) ? trim( $row['title'] ) : '';
			$description     = isset( $row['description'] ) && is_string( $row['description'] ) ? (string) $row['description'] : null;
			$type            = isset( $row['type'] ) && is_string( $row['type'] ) ? trim( $row['type'] ) : '';
			$url             = $row['url'] ?? '';
			if ( $course_id < 1 || $revision_id < 1 || $library_item_id < 0
				|| '' === $title || null === $description || '' === $type || ! self::author_course_url_is_allowed( $url ) ) {
				continue;
			}
			if ( isset( $seen[ $course_id ] ) ) {
				continue;
			}
			$seen[ $course_id ] = true;
			$normalized[]       = array(
				'course_id'             => $course_id,
				'published_revision_id' => $revision_id,
				'library_item_id'       => $library_item_id,
				'title'                 => $title,
				'description'           => $description,
				'type'                  => $type,
				'url'                   => (string) $url,
			);
		}
		return array(
			'contract_version' => self::CONTRACT_VERSION,
			'ready'            => true,
			'author_id'        => $author_id,
			'courses'          => $normalized,
			'reason'           => $reason,
		);
	}

	/**
	 * Validate and normalize a gateway projection decision response.
	 *
	 * @param mixed  $response Raw gateway response checked for decision fields and identifiers.
	 * @param int    $course_id Normalized course identifier expected in the response.
	 * @param string $source Provenance label included in the normalized result.
	 * @return array{decision:string,reason:string,course_id:int,published_revision_id:int,source:string}
	 */
	private static function normalize_decision( $response, $course_id, $source ) {
		if ( ! is_array( $response ) ) {
			return self::unavailable( $course_id, $source . '_authorization_malformed' );
		}
		$decision           = self::safe_key( $response['decision'] ?? '' );
		$reason             = self::safe_key( $response['reason'] ?? '' );
		$returned_course_id = self::positive_integer( $response['course_id'] ?? 0 );
		$revision_id        = self::nonnegative_integer( $response['published_revision_id'] ?? null );
		if ( ! in_array( $decision, array( 'allow', 'deny', 'not_published', 'unavailable' ), true )
			|| '' === $reason || $returned_course_id !== $course_id || ! array_key_exists( 'published_revision_id', $response ) || $revision_id < 0
		) {
			return self::unavailable( $course_id, $source . '_authorization_malformed' );
		}
		return self::decision( $decision, $reason, $course_id, $revision_id, $source );
	}

	/**
	 * Validate and normalize a gateway canonical URL response.
	 *
	 * @param mixed  $response Raw gateway response checked for decision and URL fields.
	 * @param int    $course_id Normalized course identifier expected in the response.
	 * @param string $source Provenance label included in the normalized result.
	 * @return array{decision:string,reason:string,course_id:int,published_revision_id:int,url:string,source:string}
	 */
	private static function normalize_canonical( $response, $course_id, $source ) {
		$decision = self::normalize_decision( $response, $course_id, $source );
		if ( 'allow' !== $decision['decision'] ) {
			return self::canonical_from_decision( $decision, '' );
		}
		$url = is_array( $response ) ? ( $response['url'] ?? '' ) : '';
		if ( ! self::valid_url( $url ) ) {
			return self::unavailable_canonical( $course_id, $source . '_canonical_malformed' );
		}
		return self::canonical_from_decision( $decision, $url );
	}

	/**
	 * Build the normalized projection decision result.
	 *
	 * @param string $decision Normalized decision state.
	 * @param string $reason Admitted gateway or local reason.
	 * @param int    $course_id Normalized course identifier.
	 * @param int    $revision_id Normalized published revision identifier.
	 * @param string $source Decision provenance label.
	 * @return array{decision:string,reason:string,course_id:int,published_revision_id:int,source:string}
	 */
	private static function decision( $decision, $reason, $course_id, $revision_id, $source ) {
		return array(
			'decision'              => $decision,
			'reason'                => $reason,
			'course_id'             => max( 0, (int) $course_id ),
			'published_revision_id' => max( 0, (int) $revision_id ),
			'source'                => $source,
		);
	}

	/**
	 * Build the established unavailable projection decision.
	 *
	 * @param int    $course_id Normalized course identifier.
	 * @param string $reason Admitted gateway or local refusal reason.
	 * @return array{decision:string,reason:string,course_id:int,published_revision_id:int,source:string}
	 */
	private static function unavailable( $course_id, $reason ) {
		return self::decision( 'unavailable', $reason, $course_id, 0, 'none' );
	}

	/**
	 * Add the canonical URL field to a normalized decision.
	 *
	 * @param array{decision:string,reason:string,course_id:int,published_revision_id:int,source:string} $decision Normalized projection decision fields.
	 * @param string                                                                                     $url Validated canonical URL, or an empty string for refusal.
	 * @return array{decision:string,reason:string,course_id:int,published_revision_id:int,source:string,url:string} Decision fields with the canonical URL.
	 */
	private static function canonical_from_decision( array $decision, $url ) {
		$decision['url'] = (string) $url;
		return $decision;
	}

	/**
	 * Build the established unavailable canonical URL result.
	 *
	 * @param int    $course_id Normalized course identifier.
	 * @param string $reason Admitted gateway or local refusal reason.
	 * @return array{decision:string,reason:string,course_id:int,published_revision_id:int,url:string,source:string}
	 */
	private static function unavailable_canonical( $course_id, $reason ) {
		return self::canonical_from_decision( self::unavailable( $course_id, $reason ), '' );
	}

	/**
	 * Check whether a callable gateway method has the required public static shape.
	 *
	 * @param string $class Gateway class name.
	 * @param string $method Gateway method name.
	 * @param int    $minimum_parameters Minimum accepted parameter count.
	 * @param int    $maximum_parameters Maximum accepted parameter count.
	 * @return bool Whether reflection confirms a compatible public static method.
	 */
	private static function has_public_static_method( $class, $method, $minimum_parameters, $maximum_parameters ) {
		if ( ! class_exists( $class ) || ! is_callable( array( $class, $method ) ) ) {
			return false;
		}
		try {
			$reflection = new ReflectionMethod( $class, $method );
			return $reflection->isPublic()
				&& $reflection->isStatic()
				&& $reflection->getNumberOfRequiredParameters() <= $minimum_parameters
				&& ( $reflection->isVariadic() || $reflection->getNumberOfParameters() >= $minimum_parameters )
				&& ( $reflection->isVariadic() || $reflection->getNumberOfParameters() <= $maximum_parameters );
		} catch ( ReflectionException $error ) {
			return false;
		}
	}

	/**
	 * Parse a native integer or positive decimal string from a raw gateway value.
	 *
	 * @param mixed $value Raw identifier value checked for an accepted integer form.
	 * @return int Parsed native integer, or zero for unsupported input.
	 */
	private static function positive_integer( $value ) {
		return ( is_int( $value ) || ( is_string( $value ) && preg_match( '/^[1-9][0-9]*$/', $value ) ) ) ? (int) $value : 0;
	}

	/**
	 * Parse a nonnegative integer from a raw gateway value.
	 *
	 * @param mixed $value Raw identifier value checked for a nonnegative integer form.
	 * @return int Parsed value, or negative one when invalid.
	 */
	private static function nonnegative_integer( $value ) {
		return ( is_int( $value ) && $value >= 0 ) || ( is_string( $value ) && preg_match( '/^(?:0|[1-9][0-9]*)$/', $value ) ) ? (int) $value : -1;
	}

	/**
	 * Normalize a gateway reason or key value.
	 *
	 * @param mixed $value Raw key value checked for a string or integer form.
	 * @return string Lowercase safe key, or an empty string when invalid.
	 */
	private static function safe_key( $value ) {
		if ( ! is_string( $value ) && ! is_int( $value ) ) {
			return '';
		}
		$value = strtolower( trim( (string) $value ) );
		return preg_match( '/^[a-z0-9_-]+$/', $value ) ? $value : '';
	}

	/**
	 * Check whether a raw value is a nonempty HTTP or HTTPS URL.
	 *
	 * @param mixed $url Raw gateway URL value checked for a string URL.
	 * @return bool Whether the value passes the existing URL checks.
	 */
	private static function valid_url( $url ) {
		return is_string( $url ) && '' !== $url && false !== filter_var( $url, FILTER_VALIDATE_URL ) && preg_match( '#^https?://#i', $url );
	}

	/**
	 * Reject malformed author-course URLs and URLs containing user information.
	 *
	 * Keeps the shared LMS canonical validator unchanged and applies the
	 * stricter userinfo rejection only to the public author-course whitelist.
	 *
	 * @param mixed $url Raw gateway course URL inspected after the canonical URL guard.
	 * @return bool Whether the URL passes both the canonical and userinfo checks.
	 */
	private static function author_course_url_is_allowed( $url ) {
		if ( ! self::valid_url( $url ) ) {
			return false;
		}
		$parts = parse_url( (string) $url );
		if ( ! is_array( $parts ) ) {
			return false;
		}
		return empty( $parts['user'] ) && empty( $parts['pass'] );
	}
}
