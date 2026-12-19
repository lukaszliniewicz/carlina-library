<?php
/**
 * Free Library translation review: review access, grants and permissions.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Review access, grants and permissions */
final class Free_Library_Translation_Review_Access {
	/**
	 * Served languages normalised for this request, or null before the first read.
	 *
	 * @var list<string>|null
	 */
	private static ?array $served_languages_cache = null;

	/** Clear request-local access caches. */
	public static function clear_request_cache(): void {
		self::$served_languages_cache = null;
	}

	/**
	 * The languages this owner serves, normalised with the helper, in registry order.
	 *
	 * @return list<string>
	 */
	public static function served_languages(): array {
		if ( null !== self::$served_languages_cache ) {
			return self::$served_languages_cache;
		}
		Free_Library_Translation_Review_Provider::load_helper();
		$languages = array();
		if ( ! function_exists( 'free_library_get_languages' ) || ! class_exists( 'IARF_Translation_Review_V1', false ) ) {
			return $languages;
		}
		foreach ( (array) free_library_get_languages() as $code => $label ) {
			unset( $label );
			$tag = IARF_Translation_Review_V1::normalize_language( (string) $code );
			if ( null !== $tag && ! in_array( $tag, $languages, true ) ) {
				$languages[] = $tag;
			}
		}
		self::$served_languages_cache = $languages;
		return $languages;
	}

	/**
	 * What a user may read in one language: whole kinds, named refs and named collections.
	 *
	 * @param int    $user_id  User identifier.
	 * @param string $language Canonical language tag.
	 * @return array{role:string,all:bool,kinds:list<string>,refs:list<string>,within_refs:list<string>}|null
	 */
	public static function access( int $user_id, string $language ): ?array {
		if ( $user_id <= 0 || ! in_array( $language, self::served_languages(), true ) ) {
			return null;
		}
		if ( Free_Library_Translation_Review_Provider::is_staff( $user_id ) ) {
			return array(
				'role'        => 'staff',
				'all'         => true,
				'kinds'       => array_keys( Free_Library_Translation_Review_Provider::KINDS ),
				'refs'        => array(),
				'within_refs' => array(),
			);
		}
		Free_Library_Translation_Review_Provider::load_helper();
		if ( ! class_exists( 'IARF_Translation_Review_V1', false ) ) {
			return null;
		}
		$scopes = IARF_Translation_Review_V1::scopes( $user_id, $language, Free_Library_Translation_Review_Provider::OWNER );
		$refs = array();
		$within_refs = array();
		foreach ( $scopes['refs'] as $ref ) {
			$ref = (string) $ref;
			$parsed = Free_Library_Translation_Review_Provider::parse_ref( $ref );
			if ( null !== $parsed ) {
				$refs[] = $ref;
				continue;
			}
			if ( 1 === preg_match( '/^collection\.([1-9][0-9]*)$/D', $ref ) ) {
				$within_refs[] = $ref;
			}
		}
		$all = ! empty( $scopes['all'] );
		$kinds = $all ? array_keys( Free_Library_Translation_Review_Provider::KINDS ) : array_values( array_intersect( array_keys( Free_Library_Translation_Review_Provider::KINDS ), $scopes['kinds'] ) );
		if ( ! $all && array() === $kinds && array() === $refs && array() === $within_refs ) {
			return null;
		}
		$role = IARF_Translation_Review_V1::role( $user_id, $language, Free_Library_Translation_Review_Provider::OWNER );
		if ( null === $role ) {
			return null;
		}
		return array(
			'role'        => $role,
			'all'         => $all,
			'kinds'       => $kinds,
			'refs'        => $refs,
			'within_refs' => $within_refs,
		);
	}

	/**
	 * The languages a user may read, in registry order.
	 *
	 * @param int $user_id User identifier.
	 * @return list<string>
	 */
	public static function languages_for( int $user_id ): array {
		$out = array();
		foreach ( self::served_languages() as $language ) {
			if ( null !== self::access( $user_id, $language ) ) {
				$out[] = $language;
			}
		}
		return $out;
	}

	/**
	 * `GET translation-review/grants` (review-v1.md section 11.3, adapted): who holds
	 * a Library role in one served language, staff only. Entries scoped to
	 * another owner are skipped, as access() skips them. Giving and
	 * withdrawing stay with the CLI on a standalone install.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function route_grants( $request ) {
		$value = Free_Library_Translation_Review_Provider::param( $request, 'language' );
		if ( ! is_string( $value ) || '' === $value ) {
			return Free_Library_Translation_Review_Provider::invalid( array( 'language' ) );
		}
		Free_Library_Translation_Review_Provider::load_helper();
		$tag = class_exists( 'IARF_Translation_Review_V1', false ) ? IARF_Translation_Review_V1::normalize_language( $value ) : null;
		if ( null === $tag || ! in_array( $tag, self::served_languages(), true ) ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_language_unknown', __( 'The Library does not serve that language.', 'free-library' ) );
		}
		if ( ! class_exists( 'IARF_Translation_Review_V1', false ) ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_unavailable', __( 'Reviewing translations is not available here yet.', 'free-library' ) );
		}
		$page     = 1;
		$per_page = 25;
		$invalid  = array();
		foreach ( array( 'page' => array( 1, PHP_INT_MAX ), 'per_page' => array( 1, 50 ) ) as $name => $range ) {
			$argument = Free_Library_Translation_Review_Provider::param( $request, $name );
			if ( null === $argument ) {
				continue;
			}
			if ( ( is_int( $argument ) || ( is_string( $argument ) && 1 === preg_match( '/^[0-9]{1,9}$/D', $argument ) ) ) && (int) $argument >= $range[0] && (int) $argument <= $range[1] ) {
				if ( 'page' === $name ) {
					$page = (int) $argument;
				} else {
					$per_page = (int) $argument;
				}
			} else {
				$invalid[] = $name;
			}
		}
		if ( array() !== $invalid ) {
			return Free_Library_Translation_Review_Provider::invalid( $invalid );
		}
		$people = array();
		foreach ( IARF_Translation_Review_V1::holders( $tag ) as $holder ) {
			foreach ( (array) $holder['entries'] as $entry ) {
				$entry = (array) $entry;
				$scope = (array) ( $entry['scope'] ?? array() );
				// Only entries for this owner count here, as they are the only
				// ones access() honours.
				if ( 'library' !== ( $scope['owner'] ?? 'library' ) ) {
					continue;
				}
				$people[ (int) $holder['user_id'] ][] = self::grant_shape( $entry );
			}
		}
		ksort( $people );
		$total = count( $people );
		$slice = array_slice( $people, ( $page - 1 ) * $per_page, $per_page, true );
		$names = Free_Library_Translation_Review_Provider::user_names( array_keys( $slice ) );
		$out   = array();
		foreach ( $slice as $user_id => $entries ) {
			$out[] = array(
				'user'   => array(
					'id'   => (int) $user_id,
					'name' => (string) ( $names[ $user_id ] ?? '' ),
				),
				'grants' => $entries,
			);
		}
		return rest_ensure_response(
			array(
				'contract' => Free_Library_Translation_Review_Provider::VERSION,
				'page'     => $page,
				'per_page' => $per_page,
				'total'    => $total,
				'people'   => $out,
			)
		);
	}

	/**
	 * One grant entry in the contract's shape.
	 * @param array<string,mixed> $entry Grant entry from the helper.
	 * @return array<string,mixed>
	 */
	private static function grant_shape( array $entry ): array {
		$scope = (array) ( $entry['scope'] ?? array() );
		return array(
			'id'          => (string) ( $entry['id'] ?? '' ),
			'language'    => (string) ( $entry['language'] ?? '' ),
			'role'        => (string) ( $entry['role'] ?? '' ),
			'scope'       => array() === $scope ? new stdClass() : $scope,
			'expires_at'  => $entry['expires_at'] ?? null,
			'granted_by'  => (int) ( $entry['granted_by'] ?? 0 ),
			'granted_at'  => (string) ( $entry['granted_at'] ?? '' ),
			'granted_via' => 'agent' === ( $entry['granted_via'] ?? '' ) ? 'agent' : 'person',
			'assignment'  => isset( $entry['assignment'] ) ? (int) $entry['assignment'] : null,
			'note'        => (string) ( $entry['note'] ?? '' ),
		);
	}

	/**
	 * Whether a person may review at least one served language: staff, or a
	 * holder of a role in a served language, while the provider is ready.
	 * This is the rule every review route's permission check applies.
	 *
	 * @param int $user_id User identifier.
	 */
	public static function may_review( int $user_id ): bool {
		if ( $user_id <= 0 || ! Free_Library_Translation_Review_Provider::ready() ) {
			return false;
		}
		return Free_Library_Translation_Review_Provider::is_staff( $user_id ) || array() !== self::languages_for( $user_id );
	}

	/**
	 * What the Library's own Translations screen needs before it loads: whether
	 * this person may review, the provider's REST base as declared, the
	 * person's identifier, and today in the site's time zone.
	 *
	 * @return array{access:bool,rest_base:string,user_id:int,today:string,time_zone:string}
	 */
	public static function settings(): array {
		$user_id  = (int) get_current_user_id();
		$timezone = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
		return array(
			'access'    => self::may_review( $user_id ),
			'rest_base' => Free_Library_Translation_Review_Provider::REST_BASE,
			'user_id'   => $user_id,
			'today'     => ( new DateTimeImmutable( 'now', $timezone ) )->format( 'Y-m-d' ),
			'time_zone' => $timezone->getName(),
		);
	}

	/**
	 * The shared permission gate: signed in and ready, then the given rule.
	 *
	 * @param bool $staff_only Whether only staff may pass.
	 * @return bool|WP_Error
	 */
	private static function permission_gate( bool $staff_only ) {
		if ( ! function_exists( 'is_user_logged_in' ) || ! is_user_logged_in() ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_not_signed_in', __( 'Sign in to review translations.', 'free-library' ) );
		}
		if ( ! Free_Library_Translation_Review_Provider::ready() ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_unavailable', __( 'Reviewing translations is not available here yet.', 'free-library' ) );
		}
		$user_id = (int) get_current_user_id();
		$allowed = $staff_only
			? Free_Library_Translation_Review_Provider::is_staff( $user_id )
			: ( Free_Library_Translation_Review_Provider::is_staff( $user_id ) || array() !== self::languages_for( $user_id ) );
		if ( $allowed ) {
			return true;
		}
		return Free_Library_Translation_Review_Provider::fail( 'review_forbidden', __( 'You may not do this.', 'free-library' ) );
	}

	/**
	 * Every route: a signed-in user who may review at least one served language, and ready.
	 *
	 * @param mixed $request REST request.
	 * @return bool|WP_Error
	 */
	public static function permission( $request = null ) {
		unset( $request );
		return self::permission_gate( false );
	}

	/**
	 * The grants route only: signed-in staff, and ready.
	 *
	 * @param mixed $request REST request.
	 * @return bool|WP_Error
	 */
	public static function staff_permission( $request = null ) {
		unset( $request );
		return self::permission_gate( true );
	}

	/**
	 * The suggestion routes: signed in and ready, with no review role
	 * required. Section 7.6 has its own rule for who may suggest, list
	 * and decide, which the handlers apply; a reader with no grant may
	 * still suggest on the public item and list their own suggestions.
	 *
	 * @param mixed $request REST request.
	 * @return bool|WP_Error
	 */
	public static function signed_in_permission( $request = null ) {
		unset( $request );
		if ( ! function_exists( 'is_user_logged_in' ) || ! is_user_logged_in() ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_not_signed_in', __( 'Sign in to review translations.', 'free-library' ) );
		}
		if ( ! Free_Library_Translation_Review_Provider::ready() ) {
			return Free_Library_Translation_Review_Provider::fail( 'review_unavailable', __( 'Reviewing translations is not available here yet.', 'free-library' ) );
		}
		return true;
	}
}
