<?php
/**
 * The Free Library's answer to the translation review contract (v1).
 *
 * The localization service owns the text, the person rule and the version
 * history; this layer composes them into the contract's routes, provider
 * registration and MCP tool. Queue rows are built from stored columns in one
 * SQL statement per page, never by analysing a source.
 *
 * "review-v1.md section N" in this and the other translation-review files cites
 * docs/contracts/review-v1.md, the contract README at the vendored revision.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Translation_Review_Access', false ) ) {
	require_once __DIR__ . '/class-free-library-translation-review-access.php';
}
if ( ! class_exists( 'Free_Library_Translation_Review_Queue', false ) ) {
	require_once __DIR__ . '/class-free-library-translation-review-queue.php';
}
if ( ! class_exists( 'Free_Library_Translation_Review_Item_View', false ) ) {
	require_once __DIR__ . '/class-free-library-translation-review-item-view.php';
}
if ( ! class_exists( 'Free_Library_Translation_Review_Intents', false ) ) {
	require_once __DIR__ . '/class-free-library-translation-review-intents.php';
}
if ( ! class_exists( 'Free_Library_Translation_Review_Suggestions', false ) ) {
	require_once __DIR__ . '/class-free-library-translation-review-suggestions.php';
}

/**
 * Library items and course items, reviewed through one set of routes.
 */
final class Free_Library_Translation_Review_Provider {

	/** The owner in the review contract. */
	public const OWNER = 'library';

	/** The route base under the Library namespace. */
	public const REST_BASE = 'free-library/v1/translation-review';

	/** The contract revision every response carries. */
	public const VERSION = 1;

	/** The two kinds this owner serves, their labels and how they open. */
	public const KINDS = array(
		'item'        => array( 'label' => 'Library items', 'opens' => 'editor' ),
		'course_item' => array( 'label' => 'Course resources', 'opens' => 'link' ),
	);

	/** A model's own label, as the contract's schema words it. */
	public const WORKER_PATTERN = '^[A-Za-z0-9][A-Za-z0-9 ._:/()+-]{0,79}$';

	/** Every public helper method this file and its CLI call (review-v1.md section 4). */
	public const HELPER_METHODS = array(
		'normalize_language',
		'valid_ref',
		'ref_kind',
		'role',
		'scopes',
		'can',
		'is_person_request',
		'add',
		'withdraw',
		'grants',
		'holders',
		'can_give',
	);

	/** Hook the provider into WordPress. */
	public static function register_hooks(): void {
		add_filter( 'iarf_translation_review_providers', array( self::class, 'filter_providers' ), 10, 1 );
	}

	/**
	 * Declare the owner on the review providers filter (review-v1.md section 6), only while ready.
	 *
	 * @param mixed $providers Providers so far.
	 * @return mixed
	 */
	public static function filter_providers( $providers ) {
		if ( ! is_array( $providers ) || ! self::ready() ) {
			return $providers;
		}
		$kinds = array();
		foreach ( self::KINDS as $kind => $facts ) {
			$kinds[] = array(
				'kind'  => $kind,
				'label' => __( $facts['label'], 'free-library' ),
				'opens' => $facts['opens'],
			);
		}
		$providers[] = array(
			'id'        => self::OWNER,
			'label'     => __( 'Library', 'free-library' ),
			'version'   => self::VERSION,
			'rest_base' => self::REST_BASE,
			'kinds'     => $kinds,
			'features'  => array( 'history', 'suggestions' ),
			'rows'      => array( self::class, 'rows' ),
		);
		return $providers;
	}

	/** Load the vendored helper copy when no loaded copy defines the class. */
	public static function load_helper(): void {
		if ( ! class_exists( 'IARF_Translation_Review_V1', false ) ) {
			$copy = dirname( __DIR__ ) . '/review-v1/class-translation-review-v1.php';
			if ( is_file( $copy ) ) {
				require_once $copy;
			}
		}
	}

	/** Load the translation contract copy when no loaded copy defines the class. */
	public static function load_translation_contract(): void {
		if ( ! class_exists( 'IARF_Translation_Contract_V1', false ) ) {
			$copy = dirname( __DIR__ ) . '/translation-v1/class-translation-contract-v1.php';
			if ( is_file( $copy ) ) {
				require_once $copy;
			}
		}
	}

	/**
	 * Whether the loaded helper has every method used here and localization is enabled.
	 */
	public static function ready(): bool {
		self::load_helper();
		if ( ! function_exists( 'iarf_translation_review_ready_v1' ) ) {
			return false;
		}
		if ( ! iarf_translation_review_ready_v1( 4, self::HELPER_METHODS ) ) {
			return false;
		}
		return function_exists( 'free_library_localization_feature_enabled' )
			&& (bool) free_library_localization_feature_enabled();
	}

	/** Forget request-local reads; a test or a long-running process may swap stores. */
	public static function reset_request_cache(): void {
		Free_Library_Translation_Review_Access::clear_request_cache();
		Free_Library_Translation_Review_Queue::clear_request_cache();
	}

	/**
	 * The database handle.
	 * @return object
	 */
	public static function db() {
		global $wpdb;
		return $wpdb;
	}

	/** The localization service. */
	public static function service(): Free_Library_Localization_Service {
		return new Free_Library_Localization_Service();
	}

	/** Whether a user is staff of this owner: the Library's editors and administrators. */
	public static function is_staff( int $user_id = 0 ): bool {
		return function_exists( 'free_library_is_editor_or_admin' )
			&& (bool) free_library_is_editor_or_admin( $user_id );
	}

	/** Whether the current request is a person's browser session. */
	public static function is_person(): bool {
		self::load_helper();
		return class_exists( 'IARF_Translation_Review_V1', false )
			&& true === IARF_Translation_Review_V1::is_person_request();
	}

	/** The stored form of a canonical tag, as the localization rows keep it. */
	public static function db_tag( string $tag ): string {
		return function_exists( 'free_library_normalize_language_code' )
			? free_library_normalize_language_code( $tag, 'und' )
			: $tag;
	}

	// ------------------------------------------------------------------
	// Refs and kinds
	// ------------------------------------------------------------------

	/** The ref for one item under one kind. */
	public static function ref_of( string $kind, int $id ): string {
		return $kind . '.' . $id;
	}

	/**
	 * A ref as its kind and item identifier.
	 *
	 * @return array{kind:string,id:int}|null Null for anything this owner did not mint.
	 */
	public static function parse_ref( string $ref ): ?array {
		if ( 1 !== preg_match( '/^([a-z][a-z0-9_]{0,31})\.([A-Za-z0-9_-]{1,64})$/D', $ref, $match ) || ! isset( self::KINDS[ $match[1] ] ) ) {
			return null;
		}
		if ( 1 !== preg_match( '/^[1-9][0-9]{0,17}$/D', $match[2] ) ) {
			return null;
		}
		return array(
			'kind' => $match[1],
			'id'   => (int) $match[2],
		);
	}

	/**
	 * The review kind of one item row, or null when the row is left out.
	 *
	 * @param array<string,mixed> $item Item row.
	 */
	public static function kind_of_item( array $item ): ?string {
		if ( ! class_exists( 'Free_Library_LMS_Projection_Classifier', false ) ) {
			return 'item';
		}
		$projection = Free_Library_LMS_Projection_Classifier::classify( $item );
		if ( 'owned' === $projection['kind'] ) {
			return 'course_item';
		}
		if ( in_array( $projection['kind'], array( 'standalone', 'linked' ), true ) ) {
			return 'item';
		}
		return null;
	}

	/**
	 * Whether an access scope covers one item.
	 * @param array<string,mixed> $access
	 * @param list<string> $within_refs
	 */
	public static function covered( array $access, string $kind, int $id, array $within_refs ): bool {
		if ( ! empty( $access['all'] ) || in_array( $kind, (array) ( $access['kinds'] ?? array() ), true ) ) {
			return true;
		}
		if ( in_array( self::ref_of( $kind, $id ), (array) ( $access['refs'] ?? array() ), true ) ) {
			return true;
		}
		return array() !== array_intersect( $within_refs, (array) ( $access['within_refs'] ?? array() ) );
	}

	/**
	 * A person's display name from a map read once for the page.
	 * @param mixed $id
	 * @param array<int,string> $users
	 * @return array{id:int,name:string}|null
	 */
	public static function person( $id, array $users ): ?array {
		$id = is_numeric( $id ) ? (int) $id : 0;
		return $id < 1 || ! isset( $users[ $id ] ) ? null : array(
			'id'   => $id,
			'name' => (string) $users[ $id ],
		);
	}

	/**
	 * Display names for the users a page mentions.
	 * @param list<mixed> $ids
	 * @return array<int,string>
	 */
	public static function user_names( array $ids ): array {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ), static fn( $id ) => $id > 0 ) ) );
		if ( array() === $ids ) {
			return array();
		}
		$names = array();
		if ( function_exists( 'get_users' ) ) {
			foreach ( (array) get_users( array( 'include' => $ids, 'fields' => array( 'ID', 'display_name' ) ) ) as $user ) {
				$names[ (int) $user->ID ] = (string) $user->display_name;
			}
			return $names;
		}
		foreach ( $ids as $id ) {
			$user = function_exists( 'get_userdata' ) ? get_userdata( $id ) : null;
			if ( $user ) {
				$names[ $id ] = (string) $user->display_name;
			}
		}
		return $names;
	}

	/**
	 * How many code points a UTF-8 string holds.
	 *
	 * @param string $value Value.
	 */
	public static function codepoints( string $value ): int {
		if ( function_exists( 'mb_strlen' ) ) {
			return (int) mb_strlen( $value, 'UTF-8' );
		}
		$count = preg_match_all( '/./us', $value );
		return false === $count ? strlen( $value ) : (int) $count;
	}

	/**
	 * Convert a stored site-local MySQL time to UTC before shaping it.
	 * @param mixed $stored
	 */
	public static function site_to_utc( $stored ): string {
		if ( ! is_string( $stored ) ) {
			return '';
		}
		if ( 1 !== preg_match( '/^(\d{4}-\d{2}-\d{2}) (\d{2}:\d{2}:\d{2})$/D', $stored ) || str_starts_with( $stored, '0000-00-00' ) ) {
			return $stored;
		}
		if ( function_exists( 'get_gmt_from_date' ) ) {
			$converted = get_gmt_from_date( $stored );
			if ( '' !== $converted ) {
				return $converted;
			}
		}
		return $stored;
	}

	/**
	 * A stored MySQL time in the contract's form, or null.
	 * @param mixed $stored
	 */
	private static function iso( $stored ): ?string {
		if ( ! is_string( $stored ) || 1 !== preg_match( '/^(\d{4}-\d{2}-\d{2}) (\d{2}:\d{2}:\d{2})$/D', $stored, $match ) || str_starts_with( $stored, '0000-00-00' ) ) {
			return null;
		}
		return $match[1] . 'T' . $match[2] . 'Z';
	}

	/**
	 * A contract time from a stored value, an integer timestamp, or now.
	 * @param mixed $stored
	 * @param mixed $fallback
	 */
	public static function required_time( $stored, $fallback = null ): string {
		if ( is_int( $stored ) && $stored > 0 ) {
			return gmdate( 'Y-m-d\TH:i:s\Z', $stored );
		}
		if ( is_string( $stored ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $stored ) ) {
			return $stored;
		}
		if ( is_string( $stored ) && 1 === preg_match( '/^\d{1,12}$/D', $stored ) ) {
			return gmdate( 'Y-m-d\TH:i:s\Z', (int) $stored );
		}
		return self::iso( $stored ) ?? self::iso( $fallback ) ?? gmdate( 'Y-m-d\TH:i:s\Z' );
	}

	/** Whether a language is written right to left. */
	public static function is_rtl( string $language ): bool {
		$primary = strtolower( (string) strtok( $language, '-' ) );
		return in_array( $primary, array( 'ar', 'he', 'fa', 'ur', 'ps', 'sd', 'ug', 'yi', 'dv' ), true );
	}

	/**
	 * A live text's machine check in the contract's shape.
	 * @param mixed $stored
	 * @param array<int,string> $users
	 * @return array{at:string,by:array{id:int,name:string},worker:string|null,note:string,doubts:list<string>}|null
	 */
	public static function machine_check( $stored, array $users ): ?array {
		$check = is_string( $stored ) && '' !== $stored ? json_decode( $stored, true ) : $stored;
		if ( ! is_array( $check ) ) {
			return null;
		}
		$by = self::person( is_array( $check['by'] ?? null ) ? ( $check['by']['id'] ?? null ) : ( $check['by'] ?? null ), $users );
		$at = isset( $check['at'] ) ? self::required_time( $check['at'] ) : null;
		if ( null === $by || null === $at ) {
			return null;
		}
		$worker = is_string( $check['worker'] ?? null ) && 1 === preg_match( '~' . self::WORKER_PATTERN . '~D', $check['worker'] ) ? $check['worker'] : null;
		$doubts = array();
		foreach ( (array) ( $check['doubts'] ?? array() ) as $key ) {
			if ( is_string( $key ) && 1 === preg_match( '/^[A-Za-z0-9_.:-]{1,191}$/D', $key ) && ! in_array( $key, $doubts, true ) && count( $doubts ) < 200 ) {
				$doubts[] = $key;
			}
		}
		$note = (string) ( $check['note'] ?? '' );
		if ( function_exists( 'mb_substr' ) ) {
			$note = mb_substr( $note, 0, 2000 );
		}
		return array(
			'at'     => $at,
			'by'     => $by,
			'worker' => $worker,
			'note'   => $note,
			'doubts' => $doubts,
		);
	}

	/**
	 * A refusal in the contract's shape.
	 * @param array<string,mixed> $data
	 */
	public static function fail( string $code, string $message, array $data = array() ): WP_Error {
		self::load_helper();
		$status = class_exists( 'IARF_Translation_Review_V1', false ) ? (int) ( IARF_Translation_Review_V1::ERRORS[ $code ] ?? 400 ) : 400;
		return new WP_Error( $code, $message, array_merge( array( 'status' => $status ), $data ) );
	}

	/**
	 * A malformed argument or body.
	 * @param list<string> $fields
	 */
	public static function invalid( array $fields, string $detail = '' ): WP_Error {
		return self::fail( 'review_invalid_request', '' !== $detail ? $detail : __( 'The request is not valid.', 'free-library' ), array( 'fields' => array_map( 'strval', $fields ) ) );
	}

	/**
	 * A request parameter.
	 * @param mixed $request
	 * @return mixed
	 */
	public static function param( $request, string $name ) {
		return is_object( $request ) && method_exists( $request, 'get_param' ) ? $request->get_param( $name ) : null;
	}

	/**
	 * A required language the caller may read.
	 *
	 * @param mixed $value   Language argument.
	 * @param int   $user_id User identifier, or 0 for the current user.
	 * @return array{0:string,1:array<string,mixed>}|WP_Error
	 */
	public static function reader_of( $value, int $user_id = 0 ) {
		if ( ! is_string( $value ) || '' === $value ) {
			return self::invalid( array( 'language' ) );
		}
		self::load_helper();
		$tag = class_exists( 'IARF_Translation_Review_V1', false ) ? IARF_Translation_Review_V1::normalize_language( $value ) : null;
		if ( null === $tag || ! in_array( $tag, self::served_languages(), true ) ) {
			return self::fail( 'review_language_unknown', __( 'The Library does not serve that language.', 'free-library' ) );
		}
		$access = self::access( $user_id > 0 ? $user_id : (int) get_current_user_id(), $tag );
		if ( null === $access ) {
			return self::fail( 'review_forbidden', __( 'You may not review this language.', 'free-library' ) );
		}
		return array( $tag, $access );
	}

	// ------------------------------------------------------------------
	// Registration
	// ------------------------------------------------------------------

	/**
	 * The registered routes: path suffix, method, handler, the declared
	 * arguments, and optionally a permission method other than permission().
	 *
	 * @return list<array{0:string,1:string,2:string,3:array<string,mixed>,4?:string}>
	 */
	public static function route_table(): array {
		$ref = '(?P<ref>[a-z][a-z0-9_]{0,31}\.[A-Za-z0-9_-]{1,64})';
		$version = '(?P<version>[1-9][0-9]{0,15})';
		$language = array( 'type' => 'string', 'minLength' => 2, 'maxLength' => 35 );
		self::load_helper();
		$filters = class_exists( 'IARF_Translation_Review_V1', false ) ? (array) IARF_Translation_Review_V1::FILTERS : array();
		return array(
			array( '/summary', 'GET', 'route_summary', array() ),
			array(
				'/grants',
				'GET',
				'route_grants',
				array(
					'language' => $language + array( 'required' => true ),
					'page'     => array( 'type' => 'integer', 'minimum' => 1 ),
					'per_page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50 ),
				),
				'staff_permission',
			),
			array(
				'/items',
				'GET',
				'route_items',
				array(
					'language' => $language + array( 'required' => true ),
					'filter'   => array( 'type' => 'string', 'enum' => $filters ),
					'kind'     => array( 'type' => 'string', 'enum' => array_keys( self::KINDS ) ),
					'search'   => array( 'type' => 'string', 'maxLength' => 100 ),
					'within'   => array( 'type' => 'string' ),
					'refs'     => array( 'type' => 'string' ),
					'orderby'  => array( 'type' => 'string', 'enum' => array( 'title', 'updated' ) ),
					'page'     => array( 'type' => 'integer', 'minimum' => 1 ),
					'per_page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50 ),
				),
			),
			array(
				'/items/' . $ref,
				'GET',
				'route_item',
				array(
					'ref'      => array( 'type' => 'string' ),
					'language' => $language + array( 'required' => true ),
					'filter'   => array( 'type' => 'string', 'enum' => $filters ),
					'kind'     => array( 'type' => 'string', 'enum' => array_keys( self::KINDS ) ),
					'passages' => array( 'type' => 'string', 'enum' => array( 'all', 'changed', 'doubted' ) ),
					'from'     => array( 'type' => 'integer', 'minimum' => 0 ),
					'limit'    => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200 ),
				),
			),
			array(
				'/items/' . $ref,
				'POST',
				'route_intent',
				array(
					'ref'                      => array( 'type' => 'string' ),
					'language'                 => $language + array( 'required' => true ),
					'intent'                   => array( 'type' => 'string', 'enum' => array( 'save', 'mark_reviewed', 'submit', 'publish', 'check', 'accept', 'return', 'withdraw', 'discard' ) ),
					'source_hash'              => array( 'type' => 'string' ),
					'revision'                 => array( 'type' => 'integer', 'minimum' => 0 ),
					'version'                  => array( 'type' => 'integer', 'minimum' => 1 ),
					'passages'                 => array( 'type' => 'array', 'maxItems' => 500 ),
					'note'                     => array( 'type' => 'string', 'maxLength' => 2000 ),
					'as'                       => array( 'type' => 'string', 'enum' => array( 'person', 'model' ) ),
					'check'                    => array( 'type' => 'object' ),
					'doubts'                   => array( 'type' => 'array' ),
					'replace_person_version'   => array( 'type' => 'boolean' ),
					'worker'                   => array( 'type' => 'string', 'maxLength' => 80 ),
				),
			),
			array( '/items/' . $ref . '/history', 'GET', 'route_history', array( 'ref' => array( 'type' => 'string' ), 'language' => $language + array( 'required' => true ) ) ),
			array(
				'/items/' . $ref . '/history/' . $version,
				'GET',
				'route_version',
				array(
					'ref'      => array( 'type' => 'string' ),
					'version'  => array( 'type' => 'integer', 'minimum' => 1 ),
					'language' => $language + array( 'required' => true ),
				),
			),
			array(
				'/items/' . $ref . '/history/' . $version . '/restore',
				'POST',
				'route_restore',
				array(
					'ref'      => array( 'type' => 'string' ),
					'version'  => array( 'type' => 'integer', 'minimum' => 1 ),
					'language' => $language + array( 'required' => true ),
					'revision' => array( 'type' => 'integer', 'minimum' => 0 ),
				),
			),
			array(
				'/confirm',
				'POST',
				'route_confirm',
				array(
					'language' => $language + array( 'required' => true ),
					'items'    => array( 'type' => 'array', 'minItems' => 1, 'maxItems' => 50 ),
				),
			),
			array(
				'/suggestions/passages',
				'GET',
				'route_suggestion_passages',
				array(
					'ref'      => array( 'type' => 'string' ),
					'language' => $language,
				),
				'signed_in_permission',
			),
			array(
				'/suggestions',
				'POST',
				'route_create_suggestion',
				array(
					'language'         => $language,
					'ref'              => array( 'type' => 'string' ),
					'key'              => array( 'type' => 'string' ),
					'fingerprint'      => array( 'type' => 'string' ),
					'live_fingerprint' => array( 'type' => array( 'string', 'null' ) ),
					'text'             => array( 'type' => 'string' ),
					'note'             => array( 'type' => 'string' ),
				),
				'signed_in_permission',
			),
			array(
				'/suggestions',
				'GET',
				'route_suggestions',
				array(
					'language' => $language,
					'ref'      => array( 'type' => 'string' ),
					'state'    => array( 'type' => 'string' ),
					'page'     => array( 'type' => 'integer' ),
					'per_page' => array( 'type' => 'integer' ),
				),
				'signed_in_permission',
			),
			array(
				'/suggestions/(?P<id>[1-9][0-9]{0,15})',
				'POST',
				'route_decide_suggestion',
				array(
					'id'    => array( 'type' => 'integer', 'minimum' => 1 ),
					'state' => array( 'type' => 'string' ),
					'note'  => array( 'type' => 'string' ),
				),
				'signed_in_permission',
			),
		);
	}

	/**
	 * The languages this owner serves, normalised with the helper, in registry order.
	 *
	 * @return list<string>
	 */
	public static function served_languages(): array {
		return Free_Library_Translation_Review_Access::served_languages();
	}

	/**
	 * What a user may read in one language: whole kinds, named refs and named collections.
	 *
	 * @param int    $user_id  User identifier.
	 * @param string $language Canonical language tag.
	 * @return array{role:string,all:bool,kinds:list<string>,refs:list<string>,within_refs:list<string>}|null
	 */
	public static function access( int $user_id, string $language ): ?array {
		return Free_Library_Translation_Review_Access::access($user_id, $language);
	}

	/**
	 * The languages a user may read, in registry order.
	 *
	 * @param int $user_id User identifier.
	 * @return list<string>
	 */
	public static function languages_for( int $user_id ): array {
		return Free_Library_Translation_Review_Access::languages_for($user_id);
	}

	/**
	 * The collections whose membership only staff decide, by identifier to title.
	 *
	 * A collection with bp_group_id = 0, public visibility and a staff author:
	 * members may add items to collections they own or whose group they manage,
	 * so no other collection qualifies. Authors are checked once per request.
	 *
	 * @return array<int,string>
	 */
	public static function qualifying_collections(): array {
		return Free_Library_Translation_Review_Queue::qualifying_collections();
	}

	/**
	 * `GET translation-review/summary` (review-v1.md section 7.1).
	 * @return WP_REST_Response
	 */
	public static function route_summary() {
		return Free_Library_Translation_Review_Queue::route_summary();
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
		return Free_Library_Translation_Review_Access::route_grants($request);
	}

	/**
	 * `GET translation-review/items` (review-v1.md section 7.2).
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function route_items( $request ) {
		return Free_Library_Translation_Review_Queue::route_items($request);
	}

	/**
	 * The provider's `rows` callable (review-v1.md section 6).
	 *
	 * The contract expects an array, so an unavailable read answers an empty
	 * map and is logged; the error itself goes no further.
	 *
	 * @param list<string> $refs
	 * @return array<string,array<string,mixed>>
	 */
	public static function rows( string $language, array $refs, int $user_id ): array {
		$rows = Free_Library_Translation_Review_Queue::rows( $language, $refs, $user_id );
		if ( is_wp_error( $rows ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- A failed read is logged without reaching the contract caller.
			error_log( 'Free Library translation review rows unavailable: ' . $rows->get_error_code() );
			return array();
		}
		return $rows;
	}

	/**
	 * One item as `GET items/{ref}` answers it (review-v1.md section 7.3).
	 *
	 * @param array<string,mixed> $opts passages, from, limit, filter, kind, with_next.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function build_item( string $ref, string $language, array $opts = array() ) {
		return Free_Library_Translation_Review_Item_View::build_item($ref, $language, $opts);
	}

	/**
	 * `GET translation-review/items/{ref}` (review-v1.md section 7.3).
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function route_item( $request ) {
		return Free_Library_Translation_Review_Item_View::route_item($request);
	}

	/**
	 * Read and check a body against review-v1.md section 7.4.
	 *
	 * @param mixed $body Decoded JSON.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function parse_body( $body ) {
		return Free_Library_Translation_Review_Intents::parse_body($body);
	}

	/**
	 * `POST translation-review/items/{ref}` (review-v1.md section 7.4).
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function route_intent( $request ) {
		return Free_Library_Translation_Review_Intents::route_intent($request);
	}

	/**
	 * `GET translation-review/items/{ref}/history` (review-v1.md section 7.5).
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function route_history( $request ) {
		return Free_Library_Translation_Review_Item_View::route_history($request);
	}

	/**
	 * `GET translation-review/items/{ref}/history/{id}` (review-v1.md section 7.5).
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function route_version( $request ) {
		return Free_Library_Translation_Review_Item_View::route_version($request);
	}

	/**
	 * `POST translation-review/items/{ref}/history/{id}/restore` (review-v1.md section 7.5).
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function route_restore( $request ) {
		return Free_Library_Translation_Review_Intents::route_restore($request);
	}

	/**
	 * `POST translation-review/confirm` (review-v1.md section 7.7).
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function route_confirm( $request ) {
		return Free_Library_Translation_Review_Item_View::route_confirm($request);
	}

	/**
	 * `GET translation-review/suggestions/passages` (review-v1.md section 7.6):
	 * every passage of an item a reader may read publicly, with the live
	 * text only.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function route_suggestion_passages( $request ) {
		return Free_Library_Translation_Review_Suggestions::route_suggestion_passages($request);
	}

	/**
	 * `POST translation-review/suggestions` (review-v1.md section 7.6): a
	 * reader's suggestion, checked in the contract's order (signed in; the
	 * public rule; the key; both fingerprints; the text and the note; a
	 * duplicate; the limits; then create). A malformed body is the
	 * precondition no step can run without, as on the intent route.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function route_create_suggestion( $request ) {
		return Free_Library_Translation_Review_Suggestions::route_create_suggestion($request);
	}

	/**
	 * `GET translation-review/suggestions` (review-v1.md section 7.6): one state
	 * at a time, oldest first. With a ref, a caller who may view the item
	 * sees all its suggestions in that state and anyone else only their
	 * own; without one, the caller's scope in the language, so a reader
	 * with no role sees only their own.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function route_suggestions( $request ) {
		return Free_Library_Translation_Review_Suggestions::route_suggestions($request);
	}

	/**
	 * `POST translation-review/suggestions/{id}` (review-v1.md section 7.6):
	 * decide one open suggestion, by whoever may publish or accept its
	 * item. The decision is one conditional update, so two deciders
	 * cannot both succeed.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function route_decide_suggestion( $request ) {
		return Free_Library_Translation_Review_Suggestions::route_decide_suggestion($request);
	}

	/**
	 * Whether a person may review at least one served language: staff, or a
	 * holder of a role in a served language, while the provider is ready.
	 * This is the rule every review route's permission check applies.
	 *
	 * @param int $user_id User identifier.
	 */
	public static function may_review( int $user_id ): bool {
		return Free_Library_Translation_Review_Access::may_review($user_id);
	}

	/**
	 * What the Library's own Translations screen needs before it loads: whether
	 * this person may review, the provider's REST base as declared, the
	 * person's identifier, and today in the site's time zone.
	 *
	 * @return array{access:bool,rest_base:string,user_id:int,today:string,time_zone:string}
	 */
	public static function settings(): array {
		return Free_Library_Translation_Review_Access::settings();
	}

	/**
	 * Every route: a signed-in user who may review at least one served language, and ready.
	 *
	 * @param mixed $request REST request.
	 * @return bool|WP_Error
	 */
	public static function permission( $request = null ) {
		return Free_Library_Translation_Review_Access::permission($request);
	}

	/**
	 * The grants route only: signed-in staff, and ready.
	 *
	 * @param mixed $request REST request.
	 * @return bool|WP_Error
	 */
	public static function staff_permission( $request = null ) {
		return Free_Library_Translation_Review_Access::staff_permission($request);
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
		return Free_Library_Translation_Review_Access::signed_in_permission($request);
	}
}
