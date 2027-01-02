<?php

declare(strict_types=1);

require_once __DIR__ . '/fixtures/test-sql-identifiers.php';
require_once __DIR__ . '/fixtures/audio-format-helper.php';

/**
 * Characterizes the five item-read metadata projection boundaries migrated to
 * the canonical policy service.  The fake database is deliberately small and
 * records SQL so this test exercises the real read service, not a replacement
 * policy implementation.
 */

define( 'ABSPATH', __DIR__ . DIRECTORY_SEPARATOR );
define( 'ARRAY_A', 'ARRAY_A' );

$GLOBALS['item_read_policy_state'] = array(
	'user_id'                => 0,
	'member_access'          => false,
	'editor'                 => false,
	'options'                => array(
		'free_library_catalogue_visibility' => 'public',
		'free_library_access_visibility'     => 'public',
	),
	'capability_issues'      => 0,
	'capability_calls'       => array(),
	'localization_requests'  => array(),
	'json_encode_mode'       => 'normal',
	'principal_reads'        => 0,
	'group_membership'       => array(),
	'membership_spy_enabled' => false,
	'membership_sequence'    => array(),
	'membership_calls'       => array(),
	'legacy_lms_calls'       => array(
		'snapshot' => 0,
		'overview' => 0,
		'content'  => 0,
	),
);

$item_read_policy_lms_scenario = (string) ( $argv[1] ?? '' );
if ( '--lms' === $item_read_policy_lms_scenario ) {
	$item_read_policy_lms_scenario = (string) ( $argv[2] ?? '' );
	$GLOBALS['item_read_policy_lms_actions'] = array();
	if ( 'incompatible' === $item_read_policy_lms_scenario ) {
		final class IARF_LMS_Library_Gateway {
			const CONTRACT_VERSION = 2;
		}
	} elseif ( 'absent' !== $item_read_policy_lms_scenario ) {
		final class IARF_LMS_Library_Gateway {
			const CONTRACT_VERSION = 1;
			public static function contract_version(): int { return 1; }
			public static function readiness(): array {
				if ( 'readiness_throw' === $GLOBALS['item_read_policy_lms_scenario'] ) {
					throw new RuntimeException( 'Synthetic gateway readiness failure.' );
				}
				if ( 'malformed_readiness' === $GLOBALS['item_read_policy_lms_scenario'] ) {
					return array( 'ready' => 'unknown' );
				}
				$ready = ! in_array( $GLOBALS['item_read_policy_lms_scenario'], array( 'unready' ), true );
				return array(
					'contract_version' => 1,
					'ready' => $ready,
					'status' => $ready ? 'ready' : 'migration_pending',
					'reason' => $ready ? 'ready' : 'migration_pending',
					'installed_db_version' => '1',
					'required_db_version' => '1',
				);
			}
			public static function authorize_projection( $course_id, $action, $user_id = null ): array {
				unset( $user_id );
				$GLOBALS['item_read_policy_lms_actions'][] = (string) $action;
				if ( 'authorization_throw' === $GLOBALS['item_read_policy_lms_scenario'] ) {
					throw new RuntimeException( 'Synthetic gateway authorization failure.' );
				}
				if ( 'malformed_authorization' === $GLOBALS['item_read_policy_lms_scenario'] ) {
					return array( 'decision' => 'unknown' );
				}
				$allow = 'deny' !== $GLOBALS['item_read_policy_lms_scenario'] && 'overview' === $action;
				return array(
					'decision' => $allow ? 'allow' : 'deny',
					'reason' => $allow ? 'published_public' : 'policy_denied',
					'course_id' => (int) $course_id,
					'published_revision_id' => 1,
				);
			}
			public static function canonical_url( $course_id, $user_id = 0 ): array {
				unset( $user_id );
				return array(
					'decision' => 'allow',
					'reason' => 'published_public',
					'course_id' => (int) $course_id,
					'published_revision_id' => 1,
					'url' => 'https://network.invalid/course/' . (int) $course_id . '/',
				);
			}
		}
	}
}

function item_read_policy_assert( bool $condition, string $message ): void {
	$GLOBALS['item_read_policy_assertions'] = (int) ( $GLOBALS['item_read_policy_assertions'] ?? 0 ) + 1;
	if ( $condition ) {
		return;
	}
	fwrite( STDERR, "Item-read policy boundary regression failed: {$message}\n" );
	exit( 1 );
}

/**
 * Assert the generic 503 response and verify that diagnostics stay private.
 *
 * @param mixed  $result  Policy-protected read result.
 * @param string $context Assertion context.
 * @return void
 */
function item_read_policy_assert_catalogue_unavailable( $result, string $context ): void {
	item_read_policy_assert(
		is_wp_error( $result )
			&& 'catalogue_unavailable' === $result->get_error_code()
			&& 'The catalogue is temporarily unavailable.' === $result->get_error_message()
			&& array( 'status' => 503 ) === $result->get_error_data(),
		$context . ' returns the complete generic catalogue-unavailable response'
	);
	item_read_policy_assert(
		false === strpos( $result->get_error_message(), 'Synthetic native policy read failure' ),
		$context . ' does not expose the native diagnostic'
	);
}

/**
 * Assert that an item response has no unrecognized physical-row canaries.
 *
 * @param array|object $item Item response row.
 * @param string       $context Assertion context.
 */
function item_read_policy_assert_no_unknown_item_columns( $item, string $context ): void {
	$keys            = is_array( $item ) ? array_keys( $item ) : array_keys( get_object_vars( $item ) );
	$unknown_columns = array( 'future_private_locator', 'future_provider_secret', 'future_nested_item_data' );
	item_read_policy_assert( array() === array_intersect( $unknown_columns, $keys ), $context . ' omits unknown item-row columns' );
}

/**
 * Assert exact values for selected response metadata without requiring key order.
 *
 * @param array  $item     Item response row.
 * @param array  $expected Expected metadata fields and values.
 * @param string $context  Assertion context.
 */
function item_read_policy_assert_metadata_fields( array $item, array $expected, string $context ): void {
	foreach ( $expected as $field => $value ) {
		item_read_policy_assert(
			array_key_exists( $field, $item ) && $value === $item[ $field ],
			$context . ' preserves canonical metadata field ' . $field
		);
	}
}

function get_current_user_id(): int {
	$GLOBALS['item_read_policy_state']['principal_reads']++;
	$hook = $GLOBALS['item_read_policy_state']['principal_hook'] ?? null;
	if ( is_callable( $hook ) ) {
		$hook();
	}
	return (int) $GLOBALS['item_read_policy_state']['user_id'];
}

function free_library_current_user_has_member_access(): bool {
	return (bool) $GLOBALS['item_read_policy_state']['member_access'];
}

// Media-capability authorization is deliberately outside this metadata slice.
// Keep the historical bridge available for explicit parity controls.
function free_library_can_user_access_item( $item, $type = 'view', $share_token = '' ): bool {
	return Free_Library_Policy_Service::allows_legacy_item_access( $item, $type, $share_token );
}

function free_library_is_editor_or_admin(): bool {
	return (bool) $GLOBALS['item_read_policy_state']['editor'];
}

function current_user_can( $capability ): bool {
	unset( $capability );
	return false;
}

function is_user_logged_in(): bool {
	return (bool) $GLOBALS['item_read_policy_state']['member_access'];
}
function groups_is_user_member( int $user_id, int $group_id ): bool {
	if ( ! empty( $GLOBALS['item_read_policy_state']['membership_spy_enabled'] ) ) {
		$GLOBALS['item_read_policy_state']['membership_calls'][] = array(
			'user_id'  => $user_id,
			'group_id' => $group_id,
		);
		if ( ! empty( $GLOBALS['item_read_policy_state']['membership_sequence'] ) ) {
			$sequence = &$GLOBALS['item_read_policy_state']['membership_sequence'];
			return (bool) array_shift( $sequence );
		}
	}
	return (bool) ( $GLOBALS['item_read_policy_state']['group_membership'][ $group_id ] ?? false );
}

function get_option( $name, $default = false ) {
	return $GLOBALS['item_read_policy_state']['options'][ (string) $name ] ?? $default;
}

function sanitize_key( $value ): string {
	return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) );
}

function sanitize_text_field( $value ): string {
	return trim( (string) $value );
}

function __( $text, $domain = null ): string {
	unset( $domain );
	return (string) $text;
}

function is_wp_error( $value ): bool {
	return $value instanceof WP_Error;
}

function wp_strip_all_tags( $value ): string {
	return strip_tags( (string) $value );
}

function wpautop( $value ): string {
	return (string) $value;
}

function wp_kses_post( $value ): string {
	$GLOBALS['item_read_policy_kses_calls'][] = (string) $value;
	// The fixture models the allow-list only for the executable markup stored
	// below; real WordPress kses keeps ordinary text and entity spelling.
	return (string) preg_replace( '#<script\b[^>]*>.*?</script>#is', '', (string) $value );
}

function wp_list_pluck( $list, $field ): array {
	$result = array();
	foreach ( (array) $list as $value ) {
		if ( is_array( $value ) && array_key_exists( $field, $value ) ) {
			$result[] = $value[ $field ];
		} elseif ( is_object( $value ) && isset( $value->{$field} ) ) {
			$result[] = $value->{$field};
		}
	}
	return $result;
}

function free_library_reader_format_for_version( $version ): string {
	return array(
		'azw3' => 'epub',
		'djvu' => 'pdf',
		'mobi' => 'epub',
	)[ (string) ( $version['file_type'] ?? '' ) ] ?? '';
}

function free_library_get_item_permalink( $slug ): string {
	return 'https://library.invalid/items/' . rawurlencode( (string) $slug ) . '/';
}

function free_library_get_item_public_url( $item ): string {
	return free_library_get_item_permalink( $item['slug'] ?? '' );
}

function free_library_get_thumbnail_image_data( $item, $size = 'medium', $sizes = '' ) {
	unset( $size, $sizes );
	// Mirror the real helper: no item or no stored cover path yields null.
	return is_object( $item ) && ! empty( $item->thumbnail_path )
		? array( 'src' => 'https://library.invalid/cover.jpg' )
		: null;
}

function free_library_get_item_cover_url( $item, $kind = 'thumbnail', $share_token = '' ): string {
	unset( $item, $kind, $share_token );
	return 'https://library.invalid/cover.jpg';
}

function free_library_normalize_language_code( $value, $fallback = 'und' ): string {
	$value = strtolower( trim( (string) $value ) );
	return '' === $value ? $fallback : $value;
}

/**
 * Read one current synthetic language registry.
 *
 * @return array<string,string> Controlled label map.
 */
function free_library_get_languages(): array {
	$GLOBALS['item_read_policy_state']['language_registry_reads'] = 1 + ( $GLOBALS['item_read_policy_state']['language_registry_reads'] ?? 0 );
	return $GLOBALS['item_read_policy_state']['language_registry'] ?? array();
}

/**
 * Use the supplied fixture map while preserving the default code label.
 *
 * @param mixed $code Controlled language code.
 * @param mixed $languages Optional projection-local map.
 * @return string Fixture label.
 */
function free_library_get_language_label( $code, $languages = null ): string {
	return is_array( $languages ) && isset( $languages[ $code ] ) ? (string) $languages[ $code ] : (string) $code;
}

/**
 * Supply controlled edit authority; projection tests explicitly admit their caller.
 *
 * @param mixed $item Native row or selected identity.
 * @param array $params Unused compatibility parameters.
 * @param int   $user_id Captured actor supplied by the edit reader.
 * @return bool
 */
function free_library_user_can_edit_item( $item, $params = array(), $user_id = 0 ): bool {
	unset( $params );
	$identity = is_array( $item ) ? (int) ( $item['id'] ?? 0 ) : ( is_object( $item ) ? (int) ( $item->id ?? 0 ) : (int) $item );
	$hook     = $GLOBALS['item_read_policy_state']['edit_hook'] ?? null;
	if ( is_callable( $hook ) ) {
		return $hook( $item, $user_id );
	}
	return true === ( $GLOBALS['item_read_policy_state']['edit_allow'] ?? false )
		&& ! in_array( $identity, $GLOBALS['item_read_policy_state']['edit_deny'] ?? array(), true );
}
/**
 * Supply controlled delete capability observations.
 *
 * @param mixed $item Native item input.
 * @param array $params Unused compatibility parameters.
 * @param int   $user_id Explicit captured actor.
 * @return bool
 */
function free_library_user_can_delete_item( $item, $params = array(), $user_id = 0 ): bool {
	unset( $params );
	$hook = $GLOBALS['item_read_policy_state']['capability_hook'] ?? null;
	return is_callable( $hook ) ? $hook( 'delete', $item, $user_id ) : false;
}

/**
 * Supply controlled share capability observations.
 *
 * @param mixed $item Native item input.
 * @param int   $user_id Explicit captured actor.
 * @return bool
 */
function free_library_user_can_share_item( $item, $user_id = 0 ): bool {
	$hook = $GLOBALS['item_read_policy_state']['capability_hook'] ?? null;
	return is_callable( $hook ) ? $hook( 'share', $item, $user_id ) : false;
}
/**
 * Read the resettable localization composition control.
 *
 * @return bool
 */
function free_library_localization_feature_enabled(): bool {
	return true === ( $GLOBALS['item_read_policy_state']['localization_enabled'] ?? false );
}
/**
 * Read the resettable variant composition control.
 *
 * @return bool
 */
function free_library_variant_player_feature_enabled(): bool {
	$GLOBALS['item_read_policy_state']['variant_player_reads'] = 1 + ( $GLOBALS['item_read_policy_state']['variant_player_reads'] ?? 0 );
	return true === ( $GLOBALS['item_read_policy_state']['variant_player_enabled'] ?? false );
}
/**
 * Resolve only public fixture storage references.
 *
 * @param string $value Stored reference.
 * @return string Public URL or protected refusal.
 */
function free_library_uploads_are_closed(): bool {
	return ! empty( $GLOBALS['item_read_policy_state']['uploads_closed'] );
}
function free_library_get_local_file_url( $value ): string {
	return Free_Library_Local_Storage::is_protected_reference( $value ) ? '' : 'https://library.invalid/files/' . rawurlencode( (string) $value );
}
function rest_url( $path ): string { return 'https://library.invalid/wp-json/' . ltrim( (string) $path, '/' ); }
function add_query_arg( $key, $value = null, $url = '' ): string {
	if ( is_array( $key ) ) {
		return (string) $value . '?' . http_build_query( $key );
	}
	return (string) $url . '?' . rawurlencode( (string) $key ) . '=' . rawurlencode( (string) $value );
}
/**
 * Provide the native encoder through the WordPress wrapper for this fixture.
 *
 * @param mixed $value Value to encode.
 * @param int   $flags Encoding flags.
 * @param int   $depth Maximum encoding depth.
 * @return string|false Encoded JSON or an encoding failure.
 * @throws RuntimeException A synthetic failure when the fixture requests one.
 */
function wp_json_encode( $value, $flags = 0, $depth = 512 ): string|false {
	$mode = $GLOBALS['item_read_policy_state']['json_encode_mode'] ?? 'normal';
	if ( 'throw' === $mode ) {
		throw new RuntimeException( 'Synthetic JSON encoder failure.' );
	}
	if ( 'false' === $mode ) {
		return false;
	}
	return json_encode( $value, $flags, $depth ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Minimal wp_json_encode fake with native default encoding flags.
}
if ( ! function_exists( 'rest_sanitize_boolean' ) ) {
	/**
	 * Admit the same finite boolean controls used by catalogue fixtures.
	 *
	 * @param mixed $value Raw boolean control.
	 * @return bool Sanitized boolean.
	 */
	function rest_sanitize_boolean( $value ): bool {
		return false !== $value && 'false' !== $value && '0' !== $value && (bool) $value;
	}
}
/**
 * Supply a synthetic secure-auth salt to actual cursor cryptography.
 *
 * @param string $scheme Requested salt scheme.
 * @return mixed Selected synthetic salt.
 * @throws RuntimeException When the salt fixture requests failure.
 */
function wp_salt( $scheme ) {
	item_read_policy_assert( 'secure_auth' === $scheme, 'Cursor keys use only the secure-auth salt.' );
	if ( ! empty( $GLOBALS['item_outline_salt_throw'] ) ) {
		throw new RuntimeException( 'Synthetic salt failure.' );
	}
	return $GLOBALS['item_outline_salt'] ?? str_repeat( 'synthetic-outline-salt-', 3 );
}
/**
 * Supply the current synthetic blog identity.
 *
 * @return int Blog identity.
 */
function get_current_blog_id(): int {
	return $GLOBALS['item_outline_blog_id'] ?? 1;
}
/**
 * Supply a synthetic installation identity without contacting a host.
 *
 * @param string $path Installation path selector.
 * @return string Synthetic home URL.
 */
function home_url( $path = '/' ): string {
	return ( $GLOBALS['item_outline_home'] ?? 'https://outline.invalid' ) . $path;
}
function wp_get_attachment_url( $value ): string { return 'https://library.invalid/attachment/' . (int) $value; }
/**
 * Return the canonical user identity consumed by optional presentation callers.
 *
 * @param mixed $user_id Requested user ID.
 * @return object Synthetic user record.
 */
function get_userdata( $user_id ): object {
	return (object) array(
		'ID'           => (int) $user_id,
		'display_name' => 'User ' . (int) $user_id,
	);
}
function get_avatar_url( $user_id ): string { return 'https://library.invalid/avatar/' . (int) $user_id; }
function get_author_posts_url( $user_id ): string { return 'https://library.invalid/users/' . (int) $user_id . '/'; }
function free_library_get_author_permalink( $slug ): string { return free_library_get_item_permalink( $slug ); }
function esc_attr( $value ): string { return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); }

final class WP_Error {
	private $code;
	private $message;
	private $data;
	public function __construct( $code, $message = '', $data = array() ) { $this->code = $code; $this->message = $message; $this->data = $data; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}

final class Free_Library_Database {
	public static function instance(): self { return new self(); }
	public function get_table_name( $name ): string { return 'wp_free_library_' . $name; }
}

final class Free_Library_Type_Registry {
	public static function is_container( $archetype ): bool { unset( $archetype ); return false; }
}

final class Free_Library_Local_Storage {
	public static function is_protected_reference( $reference ): bool { return false !== strpos( (string) $reference, 'private://' ); }
}

if ( empty( $GLOBALS['item_read_policy_without_capability_class'] ) ) {
	final class Free_Library_Media_Capability {
		/**
		 * Capture the exact private credential forwarded by the read service.
		 *
		 * @param mixed  $subject Current item.
		 * @param string $action Requested operation.
		 * @param string $resource_type Requested resource kind.
		 * @param mixed  $resource_id Requested resource identity.
		 * @param int    $ttl Unused lifetime.
		 * @param mixed  $now Unused clock.
		 * @param mixed  $share_token Authorizing request credential.
		 * @return string
		 */
		public static function issue( $subject, $action, $resource_type, $resource_id, $ttl = 0, $now = null, $share_token = '' ): string {
			unset( $ttl, $now );
			$GLOBALS['item_read_policy_state']['capability_credential'] = $share_token;

			$GLOBALS['item_read_policy_state']['capability_issues']++;
			$GLOBALS['item_read_policy_state']['capability_calls'][] = array(
				'subject_id'    => (int) ( is_object( $subject ) ? ( $subject->id ?? 0 ) : ( $subject['id'] ?? 0 ) ),
				'action'        => (string) $action,
				'resource_type' => (string) $resource_type,
				'resource_id'   => (int) $resource_id,
			);
			return 'unexpected-media-capability';
		}
	}
}

if ( true !== ( $GLOBALS['item_read_policy_real_localizer'] ?? false ) ) {
	// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- Existing shared fixture co-locates its passive dependency doubles.
	/** Passive localization double retained for default fixture consumers. */
	final class Free_Library_Localization_Service {
		/**
		 * Derived localization fields keyed by item identity.
		 *
		 * @var array<int,array<string,mixed>>
		 */
		public static $decorations_by_item = array();

		/**
		 * Item sets prepared by the current read projection.
		 *
		 * @var list<list<int>>
		 */
		public static $batch_calls = array();

		/**
		 * Finite malformed/throwing producer observations.
		 *
		 * @var string
		 */
		public static $batch_fault = '';

		/**
		 * Prepare the passive double's data through the current production ABI.
		 *
		 * @param array     $item_ids Selected item identifiers.
		 * @param string    $requested_language Requested language.
		 * @param bool      $include_drafts Whether working data is included.
		 * @param bool|null $variant_enabled Observed operation state, or null for a fresh variant observation.
		 * @return array
		 * @throws RuntimeException For the explicitly selected synthetic producer failure.
		 */
		public function prepare_decoration_batch( array $item_ids, $requested_language = '', $include_drafts = false, ?bool $variant_enabled = null ): array {
			$GLOBALS['item_read_policy_state']['localization_requests'][] = (string) $requested_language;
			self::$batch_calls[] = array_values( array_map( 'intval', $item_ids ) );
			$decorations         = self::$decorations_by_item;
			$fault               = self::$batch_fault;
			if ( 'factory_throw' === $fault ) {
				throw new RuntimeException( 'Synthetic localization factory failure.' );
			}
			if ( 'factory_shape' === $fault ) {
				return array( 'decorate' => 'synthetic non-callable' );
			}
			return array(
				'decorate'        => static function ( array $data ) use ( $decorations, $fault ) {
					if ( 'callback_throw' === $fault ) {
						throw new RuntimeException( 'Synthetic localization callback failure.' );
					}
					if ( 'callback_shape' === $fault ) {
						return false;
					}
					if ( ! empty( $GLOBALS['item_read_policy_state']['capture_decoration_inputs'] ) ) {
						$GLOBALS['item_read_policy_state']['decoration_inputs'][] = $data;
					}
					$decorated = array_replace( $data, $decorations[ (int) ( $data['id'] ?? 0 ) ] ?? array() );
					if ( 'callback_missing_title' === $fault ) {
						unset( $decorated['title'] );
					}
					return $decorated;
				},
				'variant_enabled' => $include_drafts || ( $variant_enabled ?? free_library_variant_player_feature_enabled() ),
			);
		}

		/**
		 * Add fixture response fields at the localization boundary.
		 *
		 * @param array|object $data               Canonical item data.
		 * @param string       $requested_language Requested language.
		 * @param bool         $include_sources    Whether sources are included.
		 * @return array
		 */
		public function decorate_item( $data, $requested_language, $include_sources ): array {
			unset( $requested_language, $include_sources );
			$data = (array) $data;
			return array_replace( $data, self::$decorations_by_item[ (int) ( $data['id'] ?? 0 ) ] ?? array() );
		}
		/**
		 * Preserve the passive media-track fixture behavior.
		 *
		 * @param mixed $versions Supplied versions.
		 * @param bool  $public Public projection flag.
		 * @return array
		 */
		public function build_media_tracks( $versions, $public ): array { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.publicFound -- Retained fixture signature.
			unset( $versions, $public );
			return array();
		}
		/**
		 * Preserve the passive playback fixture behavior.
		 *
		 * @param mixed $version Supplied version.
		 * @return bool
		 */
		public function is_playable_version( $version ): bool {
			unset( $version );
			return true;
		}
	}
	// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound
} else {
	require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-localization-service.php';
}

class Item_Read_Policy_DB {
	/**
	 * Native diagnostic privacy for required policy reads.
	 *
	 * @var bool
	 */
	private bool $policy_suppressed = false;

	/**
	 * Last rows from an acknowledged synthetic native SELECT.
	 *
	 * @var list<stdClass>
	 */
	public array $last_result = array();

	public $prefix = 'wp_';
	public $last_error = '';
	public $parents = array();
	public $children = array();
	/**
	 * Root rows returned by catalogue discovery in omission cases.
	 *
	 * @var list<object>
	 */
	public array $catalogue_roots = array();
	/**
	 * Required read faults keyed by fixed query fragments.
	 *
	 * @var array<string,string>
	 */
	public array $read_faults = array();
	/**
	 * Child rows keyed by parent item ID.
	 *
	 * @var array
	 */
	public $children_by_parent = array();
	public $child_types = array();
	public $references = array();
	public $siblings = array();
	public $versions = array();
	/**
	 * Link rows of linked versions.
	 *
	 * @var list<array<string,mixed>>
	 */
	public $links = array();

	/**
	 * Ordered contributor rows for the editable projection.
	 *
	 * @var list<object>
	 */
	public $authors = array();
	/**
	 * Optional per-item contributor rows for recursive editor projections.
	 *
	 * @var array<int,list<mixed>>
	 */
	public $authors_by_item = array();

	public $item = null;
	/**
	 * Optional canonical parent rows keyed by identity.
	 *
	 * @var array<int,object>
	 */
	public array $items_by_id = array();

	public $group_collection_ids = array();
	public $collections_by_item = array();
	public $collection_grants = array();
	public $collection_query_error = '';

	/**
	 * Fault modes keyed by native policy read family.
	 *
	 * @var array<string, string>
	 */
	public $policy_faults = array();

	/**
	 * Native policy read counts keyed by family.
	 *
	 * @var array<string, int>
	 */
	public $policy_reads = array();

	public $queries = array();

	/**
	 * Preserve existing native fixture dispatch for the checked policy boundary.
	 *
	 * @param string $query Exact native SQL.
	 * @param mixed  ...$args Native bindings.
	 * @return mixed Native fixture result.
	 */
	public function prepare( $query, ...$args ): string {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		foreach ( $args as $argument ) {
			$replacement = is_int( $argument ) || ctype_digit( (string) $argument )
				? (string) (int) $argument
				: "'" . addslashes( (string) $argument ) . "'";
			$query       = preg_replace_callback(
				'/%[ids]/',
				static function ( array $parts ) use ( $argument, $replacement ): string {
					return '%i' === $parts[0] ? '`' . str_replace( '`', '``', (string) $argument ) . '`' : $replacement;
				},
				(string) $query,
				1
			);
		}
		return (string) $query;
	}

	public function get_results( $query, $format = null ): array {
		unset( $format );
		$query           = (string) $query;
		$this->queries[] = $query;
		$query           = free_library_test_sql_unquote_identifiers( $query );
		foreach ( $this->read_faults as $fragment => $diagnostic ) {
			if ( str_contains( $query, $fragment ) ) {
				$this->last_error = $diagnostic;
				return array();
			}
		}
		if ( str_starts_with( $query, 'SELECT item_version_id, link_state FROM wp_free_library_source_links ' ) ) {
			return $this->links;
		}
		if ( str_starts_with( $query, 'SELECT DISTINCT i.* FROM wp_free_library_items i' ) ) {
			return $this->catalogue_roots;
		}
		if ( false !== strpos( $query, 'JOIN wp_free_library_collection_relationships r ON r.collection_id = c.id' ) ) {
			if ( '' !== $this->collection_query_error ) {
				$this->last_error = $this->collection_query_error;
				return array();
			}
			$this->last_error = '';
			preg_match( '/r\.item_id = (\d+)/', $query, $matches );
			return $this->collections_by_item[ (int) ( $matches[1] ?? 0 ) ] ?? array();
		}
		if ( false !== strpos( $query, 'translation_group_id' ) ) return $this->siblings;
		if ( preg_match( "/^SELECT \\* FROM wp_free_library_items WHERE id IN \\(([0-9]+(?:,[0-9]+)*)\\) AND status = 'publish' ORDER BY id ASC$/", $query, $matches ) ) {
			$wanted = array_map( 'intval', explode( ',', $matches[1] ) );
			return array_values( array_filter( $this->siblings, static fn( $row ) => in_array( (int) $row->id, $wanted, true ) ) );
		}
		if ( false !== strpos( $query, 'free_library_item_relations' ) ) return $this->references;
		if ( str_starts_with( $query, 'SELECT * FROM wp_free_library_items WHERE parent_id =' ) && str_contains( $query, "AND status = 'publish'" ) && str_ends_with( $query, 'LIMIT 101' ) ) {
			if ( ! preg_match( "/^SELECT \* FROM wp_free_library_items WHERE parent_id = ([0-9]+) AND status = 'publish'(?: AND \(menu_order > (-?[0-9]+) OR \(menu_order = (-?[0-9]+) AND id > ([0-9]+)\)\))? ORDER BY menu_order ASC, id ASC LIMIT 101$/", $query, $matches ) || ( isset( $matches[3] ) && $matches[2] !== $matches[3] ) ) {
				throw new RuntimeException( 'Unexpected bounded outline query.' );
			}
			$parent_id = (int) $matches[1];
			$rows      = $this->children_by_parent[ $parent_id ] ?? ( 1 === $parent_id ? $this->children : array() );
			$rows      = array_values( array_filter( $rows, static fn( $row ): bool => 'publish' === ( $row['status'] ?? '' ) && ( ! isset( $matches[2] ) || (int) $row['menu_order'] > (int) $matches[2] || ( (int) $row['menu_order'] === (int) $matches[2] && (int) $row['id'] > (int) $matches[4] ) ) ) );
			return array_slice( $rows, 0, 101 );
		}
		if ( str_starts_with( $query, 'SELECT r.item_id, t.term_id, t.name, t.slug, t.logical_archetype FROM ' ) ) {
			if ( ! preg_match( "/WHERE r.item_id IN \(([0-9]+(?:,[0-9]+)*)\) AND t.taxonomy = 'type' ORDER BY t.term_id ASC$/", $query, $matches ) ) {
				throw new RuntimeException( 'Unexpected outline type query.' );
			}
			$ids  = array_map( 'intval', explode( ',', $matches[1] ) );
			$rows = array_map( static fn( $row ): array => (array) $row, array_filter( $this->child_types, static fn( $row ): bool => in_array( (int) $row->item_id, $ids, true ) ) );
			usort( $rows, static fn( $a, $b ): int => (int) $a['term_id'] <=> (int) $b['term_id'] );
			return $rows;
		}
		if ( str_starts_with( $query, 'SELECT child.' ) ) {
			if ( ! preg_match( "/^SELECT child\.\*, EXISTS\(SELECT 1 FROM wp_free_library_items descendant WHERE descendant\.parent_id = child\.id AND descendant\.status = 'publish'\) AS _fl_has_published_children FROM wp_free_library_items child WHERE child\.parent_id = ([0-9]+) AND child\.status = 'publish' ORDER BY child\.menu_order ASC, child\.id ASC LIMIT ([1-9][0-9]*)$/", $query, $matches ) ) {
				throw new RuntimeException( 'Unexpected recursive child-presence query.' );
			}
			$parent_id = (int) $matches[1];
			$rows      = $this->children_by_parent[ $parent_id ] ?? ( 1 === $parent_id ? $this->children : array() );
			$rows      = array_values( array_filter( $rows, static fn( $row ): bool => 'publish' === ( $row['status'] ?? '' ) ) );
			$rows      = array_slice( $rows, 0, (int) $matches[2] );
			foreach ( $rows as &$row ) {
				$row['_fl_has_published_children'] = 0;
				foreach ( $this->children_by_parent[ (int) $row['id'] ] ?? array() as $descendant ) {
					if ( 'publish' === ( $descendant['status'] ?? '' ) ) {
						$row['_fl_has_published_children'] = 1;
						break;
					}
				}
			}
			unset( $row );
			return $rows;
		}
		if ( str_starts_with( $query, 'SELECT * FROM wp_free_library_items WHERE parent_id =' ) ) {
			if ( ! preg_match( "/^SELECT \* FROM wp_free_library_items WHERE parent_id = ([0-9]+)( AND status = 'publish')? ORDER BY menu_order ASC, id ASC LIMIT ([1-9][0-9]*)$/", $query, $matches ) ) {
				throw new RuntimeException( 'Unbounded or unexpected terminal/edit child query.' );
			}
			$parent_id = (int) $matches[1];
			$rows      = $this->children_by_parent[ $parent_id ] ?? ( 1 === $parent_id ? $this->children : array() );
			if ( ! empty( $matches[2] ) ) {
				$rows = array_values( array_filter( $rows, static fn( $row ): bool => 'publish' === ( $row['status'] ?? '' ) ) );
			}
			return array_slice( $rows, 0, (int) $matches[3] );
		}
		if ( str_starts_with( $query, 'SELECT * FROM wp_free_library_items WHERE parent_id IN' ) ) {
			if ( ! preg_match( "/^SELECT \* FROM wp_free_library_items WHERE parent_id IN \(([0-9]+(?:, ?[0-9]+)*)\) AND status = 'publish' ORDER BY menu_order ASC, id ASC LIMIT ([1-9][0-9]*)$/", $query, $matches ) ) {
				throw new RuntimeException( 'Unbounded or unexpected direct-child batch query.' );
			}
			$rows = array();
			foreach ( array_map( 'intval', explode( ',', $matches[1] ) ) as $parent_id ) {
				$parent_rows = $this->children_by_parent[ $parent_id ] ?? ( 1 === $parent_id ? $this->children : array() );
				foreach ( $parent_rows as $row ) {
					if ( 'publish' === ( $row['status'] ?? '' ) ) {
						$rows[] = $row;
					}
				}
			}
			return array_slice( $rows, 0, (int) $matches[2] );
		}
		if ( false !== strpos( $query, 'FROM wp_free_library_items' ) && false !== strpos( $query, 'WHERE parent_id' ) ) {
			throw new RuntimeException( 'Unbounded or unexpected child query.' );
		}
		if ( false !== strpos( $query, 'WHERE id IN' ) ) return $this->parents;
		if ( false !== strpos( $query, 'item_versions' ) ) return $this->versions;
		if ( false !== strpos( $query, 'SELECT a.*, r.author_role, r.display_name' ) ) {
			if ( preg_match( '/WHERE r\.item_id = (\d+)/', $query, $matches ) && array_key_exists( (int) $matches[1], $this->authors_by_item ) ) {
				return $this->authors_by_item[ (int) $matches[1] ];
			}
			return $this->authors;
		}
		if ( false !== strpos( $query, 'item_author_relationships' ) || false !== strpos( $query, 'term_relationships' ) ) {
			if ( false !== strpos( $query, 'taxonomy = \'type\'' ) ) return $this->child_types;
			return array();
		}
		return array();
	}

	public function get_row( $query, $format = null ) {
		unset( $format );
		$query           = (string) $query;
		$this->queries[] = $query;
		$hook            = $GLOBALS['item_read_policy_state']['db_read_hook'] ?? null;
		if ( is_callable( $hook ) ) {
			$hook( $query );
		}
		$query = free_library_test_sql_unquote_identifiers( $query );
		if ( preg_match( '/^SELECT \* FROM wp_free_library_items WHERE id = ([0-9]+)$/', $query, $matches ) ) {
			return $this->items_by_id[ (int) $matches[1] ] ?? $this->item;
		}
		if ( preg_match( "/WHERE r\.item_id = (\d+) AND t\.taxonomy = 'type'/", $query, $matches ) ) {
			foreach ( $this->child_types as $child_type ) {
				if ( (int) ( $child_type->item_id ?? 0 ) === (int) $matches[1] ) {
					return $child_type;
				}
			}
		}
		return null;
	}

	/**
	 * Preserve existing native fixture dispatch for the checked policy boundary.
	 *
	 * @param string $query Exact native SQL.
	 * @return mixed Native fixture result.
	 * @throws RuntimeException If the retired auxiliary root workflow is invoked.
	 */
	public function get_var( $query ) {
		$query           = (string) $query;
		$this->queries[] = $query;
		$query           = free_library_test_sql_unquote_identifiers( (string) $query );
		if ( str_starts_with( $query, 'SELECT COUNT(DISTINCT i.id)' ) ) {
			return count( $this->catalogue_roots );
		}
		if ( str_starts_with( $query, "SELECT 1 FROM wp_free_library_shared_access WHERE entity_type = 'item'" ) ) {
			throw new RuntimeException( 'Retired auxiliary root grant lookup was invoked.' );
		}
		$query = preg_replace( '/^SELECT 1 AS can_access FROM /', 'SELECT 1 FROM ', $query );
		if ( false !== strpos( $query, "SELECT 1 FROM wp_free_library_shared_access WHERE entity_type = 'collection'" ) ) {
			preg_match( '/entity_id = (\\d+).*user_id = (\\d+)/', $query, $matches );
			$key = (int) ( $matches[1] ?? 0 ) . ':' . (int) ( $matches[2] ?? 0 );
			return ! empty( $this->collection_grants[ $key ] ) ? '1' : null;
		}
		return 0;
	}

	/**
	 * Preserve existing native fixture dispatch for the checked policy boundary.
	 *
	 * @param string $query Exact native SQL.
	 * @return mixed Native fixture result.
	 */
	public function get_col( $query ): array {
		$this->queries[] = (string) $query;
		$query           = free_library_test_sql_unquote_identifiers( (string) $query );
		if ( false !== strpos( (string) $query, 'c.bp_group_id > 0' ) ) {
			return $this->group_collection_ids;
		}
		return array();
	}

	public function esc_like( $value ): string { return addcslashes( (string) $value, '_%\\' ); }

	/**
	 * Preserve the native error-suppression protocol for policy SELECTs.
	 *
	 * @param bool $value New suppression mode.
	 * @return bool Previous mode.
	 */
	public function suppress_errors( bool $value ): bool {
		$previous                = $this->policy_suppressed;
		$this->policy_suppressed = $value;
		return $previous;
	}

	/**
	 * Acknowledge only exact native SELECT projections used by item policy.
	 *
	 * @param string $query Prepared SQL.
	 * @return int|false Native row count or query refusal.
	 */
	public function query( string $query ): int|false {
		$policy_kind = null;
		if ( str_starts_with( $query, 'SELECT DISTINCT c.bp_group_id FROM ' ) ) {
			$policy_kind = 'groups';
		} elseif ( str_starts_with( $query, 'SELECT c.id, c.sharing_token FROM ' ) ) {
			$policy_kind = 'collection_token';
		} elseif ( str_starts_with( $query, 'SELECT 1 AS can_access FROM ' ) && false !== strpos( $query, "sa.entity_type = 'collection'" ) ) {
			$policy_kind = 'collection_grant';
		} elseif ( str_starts_with( $query, 'SELECT 1 AS can_access FROM ' ) && false !== strpos( $query, "entity_type = 'item'" ) ) {
			$policy_kind = 'item_grant';
		}
		if ( null !== $policy_kind ) {
			$this->policy_reads[ $policy_kind ] = 1 + ( $this->policy_reads[ $policy_kind ] ?? 0 );
			$fault                              = $this->policy_faults[ $policy_kind ] ?? '';
			if ( 'driver' === $fault ) {
				$this->last_error = 'Synthetic native policy read failure.';
				return false;
			}
			if ( 'malformed' === $fault ) {
				$this->last_result = array( (object) array( 'unexpected' => '1' ) );
				return 1;
			}
		}
		if ( str_starts_with( $query, 'SELECT 1 AS can_access FROM ' ) ) {
			$hit = $this->get_var( $query );
			if ( '' !== $this->last_error ) {
				return false; }
			$this->last_result = empty( $hit ) ? array() : array( (object) array( 'can_access' => '1' ) );
			return count( $this->last_result );
		}
		if ( str_starts_with( $query, 'SELECT DISTINCT c.bp_group_id FROM ' ) ) {
			$ids = $this->get_col( $query );
			if ( '' !== $this->last_error ) {
				return false; }
			$this->last_result = array_map( static fn( $id ): stdClass => (object) array( 'bp_group_id' => $id ), $ids );
			return count( $this->last_result );
		}
		if ( str_starts_with( $query, 'SELECT c.id, c.sharing_token FROM ' ) ) {
			$this->get_var( $query );
			if ( '' !== $this->last_error ) {
				return false; }
			$this->last_result = array();
			return 0;
		}
		$this->last_error = 'Unexpected synthetic policy SELECT.';
		return false;
	}
}

final class IARF_LMS_Publication_Service {
	public function get_published_snapshot( $course_id ): array {
		++$GLOBALS['item_read_policy_state']['legacy_lms_calls']['snapshot'];
		return array( 'course' => array( 'id' => (int) $course_id ), 'published_revision_id' => 1 );
	}
}

final class IARF_LMS_Access_Policy {
	public static function can_view_overview( $course, $user_id ): bool {
		unset( $course, $user_id );
		++$GLOBALS['item_read_policy_state']['legacy_lms_calls']['overview'];
		return ! empty( $GLOBALS['item_read_policy_state']['lms_allow'] );
	}
	public static function can_view_content( $course, $user_id ): bool {
		unset( $course, $user_id );
		++$GLOBALS['item_read_policy_state']['legacy_lms_calls']['content'];
		return ! empty( $GLOBALS['item_read_policy_state']['lms_allow'] );
	}
}

/**
 * Standalone fixture for the request-memoised schema probe.
 *
 * The real helper lives in free-library-helpers.php beside the full plugin
 * bootstrap; this suite loads only the read service, so the finite probe keeps
 * the pre-memo SQL shape against the synthetic driver.
 */
if ( ! function_exists( 'free_library_schema_column_exists' ) ) {
	function free_library_schema_column_exists( $table, $column ) {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $table, $column ) );
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-lms-projection-classifier.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-lms-adapter.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-policy-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-item-row-projection.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-read-service.php';

/**
 * Translation relatives are read by the bibliography service; the stub
 * records each read and answers with the configured relative identifiers.
 */
final class Free_Library_Bibliography_Service {
	public static function rights_from_extra( $extra ) {
		unset( $extra );
		return null;
	}

	public static function translation_relative_ids( int $item_id, string $group_id, bool $include_relations = true ) {
		global $wpdb;
		$GLOBALS['item_read_policy_relative_reads'][] = array( $item_id, $group_id, $include_relations );
		if ( isset( $GLOBALS['item_read_policy_relative_ids'] ) ) {
			return $GLOBALS['item_read_policy_relative_ids'];
		}
		if ( '' === $group_id ) {
			return array();
		}
		// The group read keeps the shape fault fixtures match on.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE translation_group_id = %s AND id != %d AND status = 'publish'", 'wp_free_library_items', $group_id, $item_id ) );
		if ( ! empty( $wpdb->last_error ) || ! is_array( $rows ) ) {
			return new WP_Error( 'bibliography_relations_unavailable', 'unavailable', array( 'status' => 500 ) );
		}
		return array_map( static fn( $row ) => (int) $row->id, $rows );
	}
}

function item_read_policy_reset(): void {
	$GLOBALS['item_read_policy_state']['user_id']                   = 0;
	$GLOBALS['item_read_policy_state']['member_access']             = false;
	$GLOBALS['item_read_policy_state']['editor']                    = false;
	$GLOBALS['item_read_policy_state']['edit_allow']                = false;
	$GLOBALS['item_read_policy_state']['edit_deny']                 = array();
	$GLOBALS['item_read_policy_state']['edit_hook']                 = null;
	$GLOBALS['item_read_policy_state']['principal_hook']            = null;
	$GLOBALS['item_read_policy_state']['db_read_hook']              = null;
	$GLOBALS['item_read_policy_state']['capability_hook']           = null;
	$GLOBALS['item_read_policy_state']['lms_allow']                 = true;
	$GLOBALS['item_read_policy_state']['principal_reads']           = 0;
	$GLOBALS['item_read_policy_state']['json_encode_mode']          = 'normal';
	$GLOBALS['item_read_policy_state']['capture_decoration_inputs'] = false;
	$GLOBALS['item_read_policy_state']['decoration_inputs']         = array();
	$GLOBALS['item_read_policy_state']['localization_requests']     = array();
	$GLOBALS['item_read_policy_state']['group_membership']          = array();
	$GLOBALS['item_read_policy_state']['membership_spy_enabled']    = false;
	$GLOBALS['item_read_policy_state']['membership_sequence']       = array();
	$GLOBALS['item_read_policy_state']['membership_calls']          = array();
	$GLOBALS['item_read_policy_state']['legacy_lms_calls']          = array(
		'snapshot' => 0,
		'overview' => 0,
		'content'  => 0,
	);
	$GLOBALS['wpdb'] = new Item_Read_Policy_DB();

	$GLOBALS['item_read_policy_state']['language_registry_reads'] = 0;
	$GLOBALS['item_read_policy_state']['language_registry']       = array();

	$GLOBALS['item_read_policy_state']['localization_enabled']   = false;
	$GLOBALS['item_read_policy_state']['variant_player_enabled'] = false;
	$GLOBALS['item_read_policy_state']['variant_player_reads']   = 0;
	if ( true !== ( $GLOBALS['item_read_policy_real_localizer'] ?? false ) ) {
		Free_Library_Localization_Service::$decorations_by_item = array();
		Free_Library_Localization_Service::$batch_calls         = array();
		Free_Library_Localization_Service::$batch_fault         = '';
	}
}

function item_read_policy_item( array $overrides = array() ): object {
	return (object) array_merge(
		array(
			'id' => 1,
			'parent_id' => 0,
			'translation_group_id'  => '',
			'language_code' => 'en',
			'book_language' => 'en',
			'title' => 'Item',
			'slug' => 'item',
			'description' => '',
			'item_author' => '',
			'author_id' => 7,
			'status' => 'publish',
			'visibility' => 'public',
			'sharing_token' => '',
			'access_level' => 'public',
			'lms_mode' => 0,
			'extra_data' => '',
			'is_recommendation' => 0,
			'is_unlisted' => 0,
			'post_to_activity' => 0,
			'thumbnail_id' => 0,
			'thumbnail_gdrive_id' => '',
			'thumbnail_path' => '',
			'og_thumbnail_id' => 0,
			'og_image_path' => '',
			'publisher' => '',
			'book_isbn'             => '',
			'book_publication_date' => '',
			'book_publisher'        => '',
			'book_page_count'       => 0,
			'article_journal'       => '',
			'periodical_issn'       => '',
			'periodical_volume'     => '',
			'periodical_issue'      => '',
			'periodical_pages'      => '',
			'container_title' => '',
			'identifier_1' => '',
			'identifier_2' => '',
			'part_detail_1' => '',
			'part_detail_2' => '',
			'extent' => '',
			'date_display' => '',
			'youtube_privacy' => '',
		),
		$overrides
	);
}

/**
 * Admit a field-projection fixture caller without changing ordinary view authority.
 *
 * @param callable $read Controlled edit read.
 * @return array|WP_Error
 */
function item_read_policy_with_edit_access( callable $read ): array|WP_Error {
	$previous                                        = $GLOBALS['item_read_policy_state']['edit_allow'] ?? false;
	$GLOBALS['item_read_policy_state']['edit_allow'] = true;
	try {
		return $read();
	} finally {
		$GLOBALS['item_read_policy_state']['edit_allow'] = $previous;
	}
}

/**
 * Exercise an admitted edit projection while leaving its field assertions intact.
 *
 * @param Free_Library_Item_Read_Service $service Actual read service.
 * @param mixed                          $identity Selected fixture identity.
 * @return array|WP_Error
 */
function item_read_policy_read_for_edit( Free_Library_Item_Read_Service $service, $identity ): array|WP_Error {
	return item_read_policy_with_edit_access( static fn() => $service->get_item_for_edit( $identity ) );
}
function item_read_policy_invoke( object $service, string $method, array $arguments ) {
	$reflection = new ReflectionMethod( $service, $method );
	if ( 'get_related_materials_for_edit_recursive' === $method ) {
		return item_read_policy_with_edit_access( static fn() => $reflection->invokeArgs( $service, $arguments ) );
	}
	return $reflection->invokeArgs( $service, $arguments );
}

function item_read_policy_method_source( string $source, string $method ): string {
	$reflection = new ReflectionMethod( Free_Library_Item_Read_Service::class, $method );
	$lines = preg_split( '/\R/', $source );
	item_read_policy_assert( is_array( $lines ), 'service source splits into lines' );
	return implode(
		"\n",
		array_slice(
			$lines,
			$reflection->getStartLine() - 1,
			$reflection->getEndLine() - $reflection->getStartLine() + 1
		)
	);
}

function item_read_policy_run_lms_scenario( string $scenario ): void {
	$command = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' --lms ' . escapeshellarg( $scenario );
	$descriptors = array(
		1 => array( 'pipe', 'w' ),
		2 => array( 'pipe', 'w' ),
	);
	$process = proc_open( $command, $descriptors, $pipes );
	item_read_policy_assert( is_resource( $process ), 'gateway scenario process starts: ' . $scenario );
	$stdout = stream_get_contents( $pipes[1] );
	$stderr = stream_get_contents( $pipes[2] );
	fclose( $pipes[1] );
	fclose( $pipes[2] );
	$status = proc_close( $process );
	item_read_policy_assert( 0 === $status, 'gateway scenario passes: ' . $scenario . ' ' . trim( $stdout . ' ' . $stderr ) );
}

// Related policy-boundary tests may reuse this faithful WordPress/database
// fixture without also executing this file's assertions. Define the fixture
// completely before returning so those tests still exercise the real service.
if ( ! empty( $GLOBALS['item_read_policy_fixture_only'] ) ) {
	return;
}

// Keep this migration local: the five metadata boundaries have no legacy view
// helper call, while content and delivery behavior is covered independently.
if ( defined( 'ITEM_OUTLINE_CURSOR_BOOTSTRAP_ONLY' ) ) {
	return;
}

$service_source = (string) file_get_contents( dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-read-service.php' );
item_read_policy_assert( 9 === substr_count( $service_source, 'decide_item_metadata_view' ), 'the shared root admission, existing projections and bounded outline use canonical metadata policy' );
$metadata_method_contracts = array(
	'enrich_items'                    => array(
		'count'      => 2,
		'candidates' => array( '(object) $p, $share_token', '(object) $child, $share_token' ),
	),
	'get_batch_references'            => array(
		'count'      => 1,
		'candidates' => array( '(object) $ref, $share_token' ),
	),
	'format_item_response'            => array(
		'count'      => 2,
		'candidates' => array( '$sibling, $share_token', 'decide_item_metadata_view( $item )' ),
	),
	'get_related_materials_recursive' => array(
		'count'      => 1,
		'candidates' => array( '(object) $child, $share_token' ),
	),
);
foreach ( $metadata_method_contracts as $method => $contract ) {
	$method_source = item_read_policy_method_source( $service_source, $method );
	item_read_policy_assert( $contract['count'] === substr_count( $method_source, 'decide_item_metadata_view' ), $method . ' has the exact canonical metadata decision count' );
	item_read_policy_assert( 0 === preg_match( '/free_library_can_user_access_item\s*\([^;]*,\s*[\'\"]view[\'\"]\s*,/s', $method_source ), $method . ' has no three-argument legacy view call' );
	foreach ( $contract['candidates'] as $candidate ) {
		item_read_policy_assert( false !== strpos( $method_source, $candidate ), $method . ' preserves canonical candidate and share token: ' . $candidate );
	}
}

$service = new Free_Library_Item_Read_Service();

$projection_values = array(
	'id'                   => 17,
	'parent_id'            => '0',
	'translation_group_id' => null,
	'language_code'        => 'FR',
	'content_revision'     => 0,
	'title'                => 'Projection title',
	'slug'                 => 'projection-title',
	'description'          => false,
	'date_display'         => '',
	'date_start'           => null,
	'date_end'             => '2030-01-02 03:04:05',
	'youtube_privacy'      => 'private',
	'author_id'            => 0,
	'status'               => 'publish',
	'date_created'         => '2026-10-15 12:00:00',
	'date_modified'        => null,
	'item_author'          => '0',
	'publisher'            => 'Projection publisher',
	'container_title'      => 'Projection container',
	'identifier_1'         => 'ID-1',
	'identifier_2'         => 'ID-2',
	'part_detail_1'        => 0,
	'part_detail_2'        => '0',
	'extent'               => '12 pages',
	'is_recommendation'    => false,
	'is_unlisted'          => '0',
	'post_to_activity'     => 0,
	'tags'                 => '[]',
	'thumbnail_path'       => null,
	'og_image_path'        => '',
	'access_level'         => 'public',
	'submission_reason'    => false,
	'menu_order'           => 0,
	'lms_mode'             => '0',
	'extra_data'           => array(
		'book_language'      => 'opaque DE',
		'item_book_language' => 'opaque FR',
		'future_private_key' => array( 'source_value' => 'opaque nested value' ),
	),
	'visibility'           => 'public',
	'sharing_token'        => null,
	'localization_source_hash' => str_repeat( 'a', 64 ),
);
$projection_input  = array();
foreach ( array_reverse( $projection_values, true ) as $field => $value ) {
	$projection_input[ $field ] = $value;
	if ( 'extra_data' === $field ) {
		$projection_input['future_private_locator']  = 'future-private-locator-value';
		$projection_input['future_provider_secret']  = 'future-provider-secret-value';
		$projection_input['future_nested_item_data'] = array( 'private_locator' => 'future-nested-locator-value' );
	}
}
$projection_input['book_language']       = 'DE';
$projection_input['item_book_language']  = 'FR';
$projection_input['youtube_id']          = 'retired-youtube-alias';
$projection_input['thumbnail_id']        = 901;
$projection_input['thumbnail_gdrive_id'] = 'retired-drive-marker';
$projection_input['og_thumbnail_id']     = 902;
$projection_input['source_type']         = 'retired-source-type';
$projection_input['source_value']        = 'retired-source-value';
$projection_input_preimage               = $projection_input;
$projection_expected                     = $projection_input;
foreach (
	array(
		'future_private_locator',
		'future_provider_secret',
		'future_nested_item_data',
		'book_language',
		'item_book_language',
		'youtube_id',
		'thumbnail_id',
		'thumbnail_gdrive_id',
		'og_thumbnail_id',
		'source_type',
		'source_value',
	) as $retired_field
) {
	unset( $projection_expected[ $retired_field ] );
}
$projected_row = Free_Library_Item_Row_Projection::project( $projection_input );
item_read_policy_assert( 38 === count( $projection_values ), 'pure row projection fixture covers all 38 supported physical item columns' );
item_read_policy_assert(
	array_keys( $projection_expected ) === array_keys( $projected_row ) && $projection_expected === $projected_row,
	'pure row projection preserves input key order, exact scalar and NULL values, and opaque nested extra_data while dropping unknown and retired columns'
);
item_read_policy_assert( $projection_input_preimage === $projection_input, 'pure row projection does not mutate its input row' );
$partial_projection = array(
	'title'      => '',
	'extra_data' => array( 'opaque' => 'value' ),
);
item_read_policy_assert(
	array(
		'title'      => '',
		'extra_data' => array( 'opaque' => 'value' ),
	) === Free_Library_Item_Row_Projection::project( $partial_projection ),
	'pure row projection leaves empty values intact and does not add absent supported columns'
);

// The row projection admits the English source hash for internal readers, but
// no public response carries it, at the root or in nested rows.
item_read_policy_reset();
$public_hash_row = array(
	'id'                       => 17,
	'title'                    => 'Projection title',
	'content_revision'         => 4,
	'translation_group_id'     => 'group',
	'source_hash'              => 'source',
	'localization_source_hash' => str_repeat( 'a', 64 ),
);
$public_hash_response = item_read_policy_invoke( $service, 'prepare_public_item_response', array( $public_hash_row ) );
item_read_policy_assert(
	17 === $public_hash_response['id']
		&& ! array_key_exists( 'localization_source_hash', $public_hash_response )
		&& ! array_key_exists( 'content_revision', $public_hash_response )
		&& ! array_key_exists( 'source_hash', $public_hash_response ),
	'Public response redaction removes the item source hash with its sibling internal fields'
);
$nested_hash_response = item_read_policy_invoke( $service, 'scrub_nested_public_payload', array( array( 'child' => $public_hash_row ) ) );
item_read_policy_assert(
	! array_key_exists( 'localization_source_hash', $nested_hash_response['child'] ),
	'Nested public payloads remove the item source hash as well'
);
$GLOBALS['item_read_policy_state']['editor'] = true;
item_read_policy_assert(
	$public_hash_row === item_read_policy_invoke( $service, 'prepare_public_item_response', array( $public_hash_row ) ),
	'Editor responses retain the complete row projection'
);

// The edit projection hands the rich-text editor the stored description after
// one allow-list pass. It must not decode entities first: literal entity text
// would become markup, be dropped by kses, and be lost on the next save.
item_read_policy_reset();
$GLOBALS['item_read_policy_kses_calls'] = array();
$GLOBALS['wpdb']->item                  = item_read_policy_item(
	array(
		'id'          => 74,
		'description' => 'a &lt; b and c &gt; d',
	)
);
$entity_edit = item_read_policy_read_for_edit( $service, 74 );
item_read_policy_assert(
	is_array( $entity_edit )
		&& 'a &lt; b and c &gt; d' === $entity_edit['description']
		&& in_array( 'a &lt; b and c &gt; d', $GLOBALS['item_read_policy_kses_calls'], true ),
	'The edit projection keeps stored entity text unchanged instead of decoding it into markup'
);
$GLOBALS['wpdb']->item = item_read_policy_item(
	array(
		'id'          => 75,
		'description' => '<script>alert(1)</script>safe',
	)
);
$script_edit = item_read_policy_read_for_edit( $service, 75 );
item_read_policy_assert(
	is_array( $script_edit ) && 'safe' === $script_edit['description'],
	'The edit projection still runs the allow-list pass over the stored description'
);

item_read_policy_reset();
$edit_item             = item_read_policy_item(
	array(
		'id'              => 72,
		'container_title' => 'Canonical journal',
		'article_journal' => 'Retired journal',
	)
);
$GLOBALS['wpdb']->item = $edit_item;
$edit_data             = item_read_policy_read_for_edit( $service, 72 );
item_read_policy_assert(
	is_array( $edit_data )
		&& 'Canonical journal' === ( $edit_data['container_title'] ?? null )
		&& ! array_key_exists( 'article_journal', $edit_data ),
	'Edit projection returns the canonical journal title without the legacy edit alias'
);
$formatted_journal = item_read_policy_invoke(
	$service,
	'format_item_response',
	array( $edit_item, array(), array(), array(), array(), array(), null, '', '' )
);
item_read_policy_assert(
	'Canonical journal' === ( $formatted_journal['container_title'] ?? null )
		&& ! array_key_exists( 'article_journal', $formatted_journal ),
	'Normal response filtering retains the legacy unset while exposing the canonical journal title'
);

item_read_policy_reset();
$empty_edit_item       = item_read_policy_item(
	array(
		'id'              => 73,
		'container_title' => '',
		'article_journal' => 'Retired journal fallback',
	)
);
$GLOBALS['wpdb']->item = $empty_edit_item;
$empty_edit_data       = item_read_policy_read_for_edit( $service, 73 );
item_read_policy_assert(
	is_array( $empty_edit_data )
		&& '' === ( $empty_edit_data['container_title'] ?? null )
		&& ! array_key_exists( 'article_journal', $empty_edit_data ),
	'Edit projection preserves an empty canonical journal title without reading the legacy fallback'
);

$canonical_issn_item   = item_read_policy_item(
	array(
		'id'              => 78,
		'identifier_1'    => 'ISSN-78',
		'identifier_2'    => 'DOI-78',
		'periodical_issn' => 'Retired ISSN fallback',
	)
);
$GLOBALS['wpdb']->item = $canonical_issn_item;
$canonical_issn_edit   = item_read_policy_read_for_edit( $service, 78 );
item_read_policy_assert(
	'ISSN-78' === ( $canonical_issn_edit['identifier_1'] ?? null )
		&& 'DOI-78' === ( $canonical_issn_edit['identifier_2'] ?? null )
		&& ! array_key_exists( 'periodical_issn', $canonical_issn_edit ),
	'Edit projection uses the canonical identifiers and omits the retired ISSN edit property'
);
foreach ( array(
	'zero'  => '0',
	'empty' => '',
	'null'  => null,
) as $case => $canonical_value ) {
	$issn_item             = item_read_policy_item(
		array(
			'id'              => 79,
			'identifier_1'    => 'ISSN-79',
			'identifier_2'    => $canonical_value,
			'periodical_issn' => 'Must not fall back',
		)
	);
	$GLOBALS['wpdb']->item = $issn_item;
	$issn_edit             = item_read_policy_read_for_edit( $service, 79 );
	item_read_policy_assert(
		( null === $canonical_value ? '' : $canonical_value ) === ( $issn_edit['identifier_2'] ?? null )
			&& ! array_key_exists( 'periodical_issn', $issn_edit ),
		'Edit projection keeps canonical DOI identifier_2 ' . $case . ' without retired fallback'
	);
	$issn_batch = item_read_policy_invoke(
		$service,
		'project_batch_related_material_metadata',
		array(
			array(
				'id'              => 79,
				'identifier_1'    => '0',
				'identifier_2'    => $canonical_value,
				'periodical_issn' => 'Retired batch ISSN',
			),
		)
	);
	item_read_policy_assert(
		array_key_exists( 'identifier_2', $issn_batch )
			&& $canonical_value === $issn_batch['identifier_2']
			&& '0' === $issn_batch['identifier_1']
			&& ! array_key_exists( 'periodical_issn', $issn_batch ),
		'Batch metadata preserves canonical identifier zero/empty/null and omits the retired ISSN ' . $case
	);
	$issn_detail = item_read_policy_invoke(
		$service,
		'format_item_response',
		array( $issn_item, array(), array(), array(), array(), array(), null, '', '' )
	);
	item_read_policy_assert(
		'ISSN-79' === $issn_detail['identifier_1']
			&& ( null === $canonical_value ? '' : $canonical_value ) === $issn_detail['identifier_2']
			&& ! array_key_exists( 'periodical_issn', $issn_detail ),
		'Normal detail metadata returns canonical identifier fields and strips retired ISSN ' . $case
	);
}

foreach ( array(
	'populated' => 'ISBN-1234567890123',
	'zero'      => '0',
	'empty'     => '',
	'null'      => null,
) as $case => $canonical_value ) {
	$isbn_item             = item_read_policy_item(
		array(
			'id'           => 80,
			'identifier_1' => $canonical_value,
			'book_isbn'    => 'Poisoned retired ISBN',
		)
	);
	$GLOBALS['wpdb']->item = $isbn_item;
	$isbn_edit             = item_read_policy_read_for_edit( $service, 80 );
	item_read_policy_assert(
		( null === $canonical_value ? '' : $canonical_value ) === ( $isbn_edit['identifier_1'] ?? null )
			&& ! array_key_exists( 'book_isbn', $isbn_edit ),
		'Edit projection keeps canonical ISBN ' . $case . ' without the retired edit property'
	);
	$isbn_batch = item_read_policy_invoke(
		$service,
		'project_batch_related_material_metadata',
		array(
			array(
				'id'           => 80,
				'identifier_1' => $canonical_value,
				'book_isbn'    => 'Poisoned retired batch ISBN',
			),
		)
	);
	item_read_policy_assert(
		array_key_exists( 'identifier_1', $isbn_batch )
			&& $canonical_value === $isbn_batch['identifier_1']
			&& ! array_key_exists( 'book_isbn', $isbn_batch ),
		'Batch metadata preserves raw canonical ISBN ' . $case . ' and omits the retired column'
	);
	$isbn_detail = item_read_policy_invoke(
		$service,
		'format_item_response',
		array( $isbn_item, array(), array(), array(), array(), array(), null, '', '' )
	);
	item_read_policy_assert(
		( null === $canonical_value ? '' : $canonical_value ) === ( $isbn_detail['identifier_1'] ?? null )
			&& ! array_key_exists( 'book_isbn', $isbn_detail ),
		'Normal detail metadata uses canonical ISBN ' . $case . ' and strips the retired column'
	);
}

$batch_journal = item_read_policy_invoke(
	$service,
	'project_batch_related_material_metadata',
	array(
		array(
			'id'              => 74,
			'container_title' => 'Batch journal',
			'article_journal' => 'Retired batch journal',
		),
	)
);
item_read_policy_assert(
	'Batch journal' === ( $batch_journal['container_title'] ?? null )
		&& ! array_key_exists( 'article_journal', $batch_journal ),
	'Batch related-child metadata keeps the canonical journal title and drops the legacy key'
);

$retired_part_extent_metadata = array(
	'book_page_count',
	'periodical_volume',
	'periodical_issue',
	'periodical_pages',
);
item_read_policy_reset();
$part_extent_edit_item = item_read_policy_item(
	array(
		'id'                => 75,
		'part_detail_1'     => 'Canonical volume',
		'part_detail_2'     => '0',
		'extent'            => '',
		'book_page_count'   => 'Retired book extent',
		'periodical_volume' => 'Retired volume',
		'periodical_issue'  => 'Retired issue',
		'periodical_pages'  => 'Retired periodical extent',
	)
);
$GLOBALS['wpdb']->item = $part_extent_edit_item;
$part_extent_edit_data = item_read_policy_read_for_edit( $service, 75 );
item_read_policy_assert(
	is_array( $part_extent_edit_data )
		&& 'Canonical volume' === ( $part_extent_edit_data['part_detail_1'] ?? null )
		&& '0' === ( $part_extent_edit_data['part_detail_2'] ?? null )
		&& '' === ( $part_extent_edit_data['extent'] ?? null )
		&& array() === array_intersect( $retired_part_extent_metadata, array_keys( $part_extent_edit_data ) ),
	'Edit projection returns only canonical populated, zero, and empty part/extent values without retired properties'
);

item_read_policy_reset();
$null_part_extent_item = item_read_policy_item(
	array(
		'id'                => 76,
		'part_detail_1'     => null,
		'part_detail_2'     => null,
		'extent'            => null,
		'periodical_volume' => 'Must not fall back',
		'periodical_issue'  => 'Must not fall back',
		'periodical_pages'  => 'Must not fall back',
		'book_page_count'   => 'Must not fall back',
	)
);
$GLOBALS['wpdb']->item = $null_part_extent_item;
$null_part_extent_data = item_read_policy_read_for_edit( $service, 76 );
item_read_policy_assert(
	is_array( $null_part_extent_data )
		&& '' === ( $null_part_extent_data['part_detail_1'] ?? null )
		&& '' === ( $null_part_extent_data['part_detail_2'] ?? null )
		&& '' === ( $null_part_extent_data['extent'] ?? null )
		&& array() === array_intersect( $retired_part_extent_metadata, array_keys( $null_part_extent_data ) ),
	'Null canonical part/extent values project as empty strings without reading retired mirrors'
);

$batch_part_extent = item_read_policy_invoke(
	$service,
	'project_batch_related_material_metadata',
	array(
		array(
			'id'                => 77,
			'part_detail_1'     => 'Batch volume',
			'part_detail_2'     => '',
			'extent'            => '42 pages',
			'book_page_count'   => 'Retired book extent',
			'periodical_volume' => 'Retired volume',
			'periodical_issue'  => 'Retired issue',
			'periodical_pages'  => 'Retired periodical extent',
		),
	)
);
item_read_policy_assert(
	'Batch volume' === ( $batch_part_extent['part_detail_1'] ?? null )
		&& '' === ( $batch_part_extent['part_detail_2'] ?? null )
		&& '42 pages' === ( $batch_part_extent['extent'] ?? null )
		&& array() === array_intersect( $retired_part_extent_metadata, array_keys( $batch_part_extent ) ),
	'Batch related-child metadata keeps canonical part/extent fields and drops all four retired keys'
);

$formatted_part_extent = item_read_policy_invoke(
	$service,
	'format_item_response',
	array( $part_extent_edit_item, array(), array(), array(), array(), array(), null, '', '' )
);
item_read_policy_assert(
	'Canonical volume' === ( $formatted_part_extent['part_detail_1'] ?? null )
		&& '0' === ( $formatted_part_extent['part_detail_2'] ?? null )
		&& '' === ( $formatted_part_extent['extent'] ?? null )
		&& array() === array_intersect( $retired_part_extent_metadata, array_keys( $formatted_part_extent ) ),
	'Normal detail response retains its negative legacy-field strip while returning only stored canonical metadata'
);

// A private group recommendation is readable by a non-owner group member
// through the canonical metadata policy, while outsiders and anonymous users
// retain the existing 403 boundary.
item_read_policy_reset();
$group_read_item = item_read_policy_item( array( 'id' => 70, 'visibility' => 'private', 'author_id' => 7, 'is_recommendation' => 1 ) );
$GLOBALS['wpdb']->item = $group_read_item;
$GLOBALS['wpdb']->group_collection_ids = array( 201 );
$GLOBALS['item_read_policy_state']['user_id'] = 101;
$GLOBALS['item_read_policy_state']['member_access'] = true;
$GLOBALS['item_read_policy_state']['group_membership'] = array( 201 => true );
$group_member_read = $service->get_item( 70 );
item_read_policy_assert( ! is_wp_error( $group_member_read ) && 70 === (int) ( $group_member_read['id'] ?? 0 ), 'a non-owner group member can read a private group item through the canonical metadata policy' );

$GLOBALS['item_read_policy_state']['group_membership'] = array( 201 => false );
$group_outsider_read = $service->get_item( 70 );
item_read_policy_assert( is_wp_error( $group_outsider_read ) && 'rest_forbidden' === $group_outsider_read->get_error_code(), 'a non-member cannot read a private group item' );

$GLOBALS['item_read_policy_state']['user_id'] = 0;
$GLOBALS['item_read_policy_state']['member_access'] = false;
$group_anonymous_read = $service->get_item( 70 );
item_read_policy_assert( is_wp_error( $group_anonymous_read ) && 'rest_forbidden' === $group_anonymous_read->get_error_code(), 'an anonymous reader cannot read a private group item' );

if ( '--lms' === (string) ( $argv[1] ?? '' ) ) {
	$item_read_policy_lms_item = item_read_policy_item(
		array(
			'id'         => 71,
			'visibility' => 'private',
			'lms_mode'   => 1,
			'extra_data' => array(
				'lms_course_id'   => 701,
				'lms_sync_mode'   => 'owned',
				'lms_entity_type' => 'course',
			),
		)
	);

	$item_read_policy_lms_decision = Free_Library_Policy_Service::decide_item_metadata_view( $item_read_policy_lms_item, '' );
	$item_read_policy_lms_scenario = (string) ( $argv[2] ?? '' );
	$item_read_policy_lms_allowed = 'ready' === $item_read_policy_lms_scenario;
	item_read_policy_assert( $item_read_policy_lms_allowed === (bool) $item_read_policy_lms_decision['allowed'], 'gateway ' . (string) ( $argv[2] ?? '' ) . ' preserves fail-closed LMS ownership' );
	item_read_policy_assert(
		array(
			'snapshot' => 0,
			'overview' => 0,
			'content'  => 0,
		) === $GLOBALS['item_read_policy_state']['legacy_lms_calls'],
		'current gateway scenario does not call legacy LMS snapshot or policy methods'
	);
	$expected_actions = in_array( $item_read_policy_lms_scenario, array( 'ready', 'deny', 'authorization_throw', 'malformed_authorization' ), true ) ? array( 'overview' ) : array();
	item_read_policy_assert( $expected_actions === $GLOBALS['item_read_policy_lms_actions'], 'metadata decision uses only the LMS overview action for ' . $item_read_policy_lms_scenario );
	$expected_reason = match ( $item_read_policy_lms_scenario ) {
		'ready' => 'legacy_item_metadata_allowed',
		'deny' => 'legacy_item_metadata_denied',
		default => 'legacy_item_metadata_unavailable',
	};
	item_read_policy_assert( $expected_reason === $item_read_policy_lms_decision['reason']['code'], 'gateway metadata distinguishes unavailable evidence from a clean decision: ' . $item_read_policy_lms_scenario );
	$explicit_metadata = Free_Library_Policy_Service::decide_item_metadata_view( $item_read_policy_lms_item, '', 0 );
	item_read_policy_assert( $expected_reason === $explicit_metadata['reason']['code'] && $item_read_policy_lms_allowed === $explicit_metadata['allowed'], 'explicit metadata principal preserves gateway availability and decision: ' . $item_read_policy_lms_scenario );

	$legacy_metadata_allowed = Free_Library_Policy_Service::allows_legacy_item_access( $item_read_policy_lms_item, 'view', '' );
	item_read_policy_assert( $item_read_policy_lms_allowed === $legacy_metadata_allowed, 'legacy boolean remains a boolean denial on unavailable gateway evidence' );

	if ( $item_read_policy_lms_allowed ) {
		$GLOBALS['wpdb']->item = $item_read_policy_lms_item;
		foreach ( array( 'get_item', 'get_item_root', 'get_item_media_context', 'get_item_outline' ) as $read_method ) {
			$private_allowed = $service->$read_method( 71 );
			item_read_policy_assert( is_array( $private_allowed ) && 71 === ( $private_allowed['id'] ?? $private_allowed['parent_id'] ?? null ), 'gateway authorization admits a private projection without the retired root sidecheck' );
		}
	}

	if ( ! $item_read_policy_lms_allowed ) {
		$GLOBALS['wpdb']->item = $item_read_policy_lms_item;
		foreach ( array( 0, 99 ) as $root_principal ) {
			$GLOBALS['item_read_policy_state']['user_id']       = $root_principal;
			$GLOBALS['item_read_policy_state']['member_access'] = 0 < $root_principal;
			foreach ( array( 'get_item', 'get_item_root', 'get_item_media_context', 'get_item_outline' ) as $read_method ) {
				$root_read = $service->$read_method( 71 );
				if ( 0 === $root_principal || 'deny' === $item_read_policy_lms_scenario ) {
					$denial_code   = 0 === $root_principal ? 'rest_item_not_found' : 'rest_forbidden';
					$denial_status = 0 === $root_principal ? 404 : 403;
					item_read_policy_assert( is_wp_error( $root_read ) && $denial_code === $root_read->get_error_code() && array( 'status' => $denial_status ) === $root_read->get_error_data(), 'anonymous LMS concealment and clean authenticated denial remain for ' . $read_method );
				} else {
					item_read_policy_assert_catalogue_unavailable( $root_read, $item_read_policy_lms_scenario . '/' . $read_method );
				}
			}
		}

		item_read_policy_reset();
		$GLOBALS['wpdb']->item = item_read_policy_item();

		$owned_child              = (array) $item_read_policy_lms_item;
		$owned_child['parent_id'] = 1;

		$GLOBALS['wpdb']->children = array( $owned_child );

		$child_read = $service->get_item( 1 );
		if ( 'deny' === $item_read_policy_lms_scenario ) {
			item_read_policy_assert( is_array( $child_read ) && array() === $child_read['structure'] && array() === $child_read['auxiliary'], 'clean LMS child denial preserves the complete empty outline' );
		} else {
			item_read_policy_assert_catalogue_unavailable( $child_read, $item_read_policy_lms_scenario . '/owned-child' );
		}
	}
	echo "Item-read LMS gateway scenario passed.\n";
	exit( 0 );
}

// Prove the capability double is live before using zero issuance as a
// relationship-metadata invariant. The positive control invokes the existing
// content-delivery helper directly, then clears only its observation counter.
item_read_policy_reset();
$capability_subject = item_read_policy_item(
	array(
		'id'            => 91,
		'visibility'    => 'private',
		'sharing_token' => 'capability-positive-control',
	)
);
$capability_url = item_read_policy_invoke(
	$service,
	'get_source_url',
	array( 'local_file', 'private://positive-control', 0, 901, 'version', 'capability-positive-control', 'private', true, $capability_subject )
);
item_read_policy_assert( 1 === (int) $GLOBALS['item_read_policy_state']['capability_issues'], 'positive control reaches media capability issuance' );
item_read_policy_assert( false !== strpos( $capability_url, 'media_cap=unexpected-media-capability' ), 'positive control returns the counting capability' );
$GLOBALS['item_read_policy_state']['capability_issues'] = 0;

// Parent projection: an opaque token permits the private parent and is never
// copied to the parent DTO.
item_read_policy_reset();
$parent = item_read_policy_item( array( 'id' => 10, 'slug' => 'parent', 'title' => 'Parent', 'visibility' => 'private', 'sharing_token' => 'opaque-parent' ) );
$top = item_read_policy_item( array( 'id' => 1, 'parent_id' => 10 ) );
$GLOBALS['wpdb']->parents = array( (array) $parent );
$without_parent = item_read_policy_invoke( $service, 'enrich_items', array( array( $top ), array( 1 ), 'wrong-token', '', array(), true ) );
item_read_policy_assert( null === $without_parent[0]['parent_title'], 'denied private parent is omitted' );
$with_parent = item_read_policy_invoke( $service, 'enrich_items', array( array( $top ), array( 1 ), 'opaque-parent', '', array(), true ) );
item_read_policy_assert( 'Parent' === $with_parent[0]['parent_title'], 'opaque token permits parent metadata projection' );
item_read_policy_assert( false === isset( $with_parent[0]['sharing_token'] ) || 'opaque-parent' !== $with_parent[0]['sharing_token'], 'share token is not returned in parent or public payload' );

// Flat children: policy filtering preserves database order, while the legacy
// periodical-issue omission remains a presentation rule after filtering.
item_read_policy_reset();
$child_allowed = item_read_policy_item( array( 'id' => 21, 'parent_id' => 1, 'slug' => 'allowed-child', 'title' => 'Allowed child', 'visibility' => 'private', 'sharing_token' => 'opaque-child' ) );
$child_denied = item_read_policy_item( array( 'id' => 22, 'parent_id' => 1, 'slug' => 'denied-child', 'visibility' => 'private', 'sharing_token' => 'other' ) );
$child_allowed_second = item_read_policy_item( array( 'id' => 24, 'parent_id' => 1, 'slug' => 'allowed-child-second', 'title' => 'Allowed child second', 'visibility' => 'private', 'sharing_token' => 'opaque-child' ) );
$child_issue = item_read_policy_item( array( 'id' => 23, 'parent_id' => 1, 'slug' => 'issue-child', 'title' => 'Issue child' ) );
$GLOBALS['wpdb']->children = array( (array) $child_allowed, (array) $child_denied, (array) $child_allowed_second, (array) $child_issue );
$GLOBALS['wpdb']->child_types = array( (object) array( 'item_id' => 23, 'term_id' => 8, 'slug' => 'periodical-issue', 'name' => 'Issue', 'logical_archetype' => 'singular', 'type_config' => '', 'media_type' => 'document' ) );
$GLOBALS['item_read_policy_state']['language_registry'] = array( 'en' => 'Current English' );

$flat_without_token = item_read_policy_invoke( $service, 'enrich_items', array( array( $top, item_read_policy_item( array( 'id' => 2 ) ) ), array( 1, 2 ), 'wrong-token', '' ) );
item_read_policy_assert( array() === ( $flat_without_token[0]['auxiliary'] ?? array() ), 'denied flat child is omitted without token' );
item_read_policy_assert(
	1 === $GLOBALS['item_read_policy_state']['language_registry_reads']
		&& array( 'Current English', 'Current English' ) === array_column( $flat_without_token, 'language_label' ),
	'One current registry lookup supplies both roots in a projection batch'
);
item_read_policy_assert( array( array( 1, 2 ) ) === Free_Library_Localization_Service::$batch_calls, 'One localization context supplies both roots in the batch.' );
$GLOBALS['item_read_policy_state']['language_registry'] = array( 'en' => 'Changed English' );

$flat_with_token = item_read_policy_invoke( $service, 'enrich_items', array( array( $top, item_read_policy_item( array( 'id' => 2 ) ) ), array( 1, 2 ), 'opaque-child', '' ) );
item_read_policy_assert(
	2 === $GLOBALS['item_read_policy_state']['language_registry_reads']
		&& array( 'Changed English', 'Changed English' ) === array_column( $flat_with_token, 'language_label' ),
	'A later batch on the same service reloads the registry while retaining its own token policy'
);
item_read_policy_assert( array( array( 1, 2 ), array( 1, 2 ) ) === Free_Library_Localization_Service::$batch_calls, 'A later call prepares fresh localization state on the same service.' );
$flat_ids = array_values( array_map( static function ( $child ) { return (int) ( is_array( $child ) ? ( $child['id'] ?? 0 ) : ( $child->id ?? 0 ) ); }, $flat_with_token[0]['auxiliary'] ?? array() ) );
item_read_policy_assert( array( 21, 24 ) === $flat_ids, 'flat children preserve survivor database order and omit periodical issues' );
item_read_policy_assert( false === strpos( wp_json_encode( $flat_with_token ), 'opaque-child' ), 'flat public response contains no share token' );

// A failed private-child policy read invalidates the complete list projection.
// The old array_filter shape could treat a WP_Error as a truthy allow result.
item_read_policy_reset();
$GLOBALS['item_read_policy_state']['user_id']       = 99;
$GLOBALS['item_read_policy_state']['member_access'] = true;

$list_child_fault = item_read_policy_item(
	array(
		'id'            => 25,
		'parent_id'     => 1,
		'visibility'    => 'private',
		'sharing_token' => 'different-child-token',
	)
);

	$GLOBALS['wpdb']->children                    = array( (array) $list_child_fault );
	$GLOBALS['wpdb']->policy_faults['item_grant'] = 'driver';

$failed_list_children = item_read_policy_invoke(
	$service,
	'enrich_items',
	array( array( item_read_policy_item() ), array( 1 ), 'unavailable-list-child-token', '' )
);
item_read_policy_assert_catalogue_unavailable( $failed_list_children, 'list-child policy failure' );
item_read_policy_assert( 1 === ( $GLOBALS['wpdb']->policy_reads['item_grant'] ?? 0 ), 'list-child policy failure reaches one required grant read' );

// A parent metadata policy failure likewise rejects the whole projection.
item_read_policy_reset();
$parented_item = item_read_policy_item( array( 'parent_id' => 2 ) );

$GLOBALS['wpdb']->parents = array(
	(array) item_read_policy_item(
		array(
			'id'            => 2,
			'visibility'    => 'private',
			'sharing_token' => 'different-parent-token',
		)
	),
);

$GLOBALS['wpdb']->policy_faults['collection_token'] = 'driver';

$failed_parent = item_read_policy_invoke(
	$service,
	'enrich_items',
	array( array( $parented_item ), array( 1 ), 'unavailable-parent-token', '' )
);
item_read_policy_assert_catalogue_unavailable( $failed_parent, 'parent policy failure' );

// References are independently evaluated and retain their SQL order.
item_read_policy_reset();
$GLOBALS['wpdb']->references = array(
	array_merge(
		(array) item_read_policy_item(
			array(
				'id'    => 31,
				'slug'  => 'public-ref',
				'title' => 'Public reference',
			)
		),
		array( 'parent_item_id' => 1 )
	),
	array_merge(
		(array) item_read_policy_item(
			array(
				'id'            => 32,
				'slug'          => 'token-ref',
				'title'         => 'Token reference',
				'visibility'    => 'private',
				'sharing_token' => 'opaque-ref',
			)
		),
		array( 'parent_item_id' => 1 )
	),
	array_merge(
		(array) item_read_policy_item(
			array(
				'id'            => 33,
				'slug'          => 'denied-ref',
				'title'         => 'Denied reference',
				'visibility'    => 'private',
				'sharing_token' => 'other',
			)
		),
		array( 'parent_item_id' => 1 )
	),
);
$refs_without_token = item_read_policy_invoke( $service, 'get_batch_references', array( array( 1 ), 'wrong-token' ) );
item_read_policy_assert( array( 31 ) === array_values( array_map( static function ( $ref ) { return (int) $ref->id; }, $refs_without_token[1] ?? array() ) ), 'denied references are omitted independently' );
$refs_with_token = item_read_policy_invoke( $service, 'get_batch_references', array( array( 1 ), 'opaque-ref' ) );
item_read_policy_assert( array( 31, 32 ) === array_values( array_map( static function ( $ref ) { return (int) $ref->id; }, $refs_with_token[1] ?? array() ) ), 'reference survivors retain database order' );
$reference_query = implode( '', array_filter( $GLOBALS['wpdb']->queries, static fn( $query ) => str_contains( $query, 'r.relation_type, r.menu_order' ) ) );
item_read_policy_assert( str_contains( $reference_query, 'i.status, i.content_revision, i.date_modified' ), 'a reference is read with everything the address of its cover is bound to' );
item_read_policy_assert( array() === array_intersect( array( 'sharing_token', 'status', 'content_revision', 'date_modified' ), array_keys( get_object_vars( $refs_with_token[1][0] ) ) ), 'and answers without it' );
$reference_response = item_read_policy_invoke( $service, 'enrich_items', array( array( item_read_policy_item() ), array( 1 ), 'opaque-ref', '', array(), true ) );
item_read_policy_assert( false === strpos( wp_json_encode( $reference_response ), 'opaque-ref' ), 'reference public response contains no share token' );

item_read_policy_reset();
$GLOBALS['wpdb']->references = array(
	array_merge(
		(array) item_read_policy_item(
			array(
				'id'            => 34,
				'visibility'    => 'private',
				'sharing_token' => 'different-reference-token',
			)
		),
		array( 'parent_item_id' => 1 )
	),
);

$GLOBALS['wpdb']->policy_faults['collection_token'] = 'driver';

$failed_references = item_read_policy_invoke( $service, 'get_batch_references', array( array( 1 ), 'unavailable-reference-token' ) );
item_read_policy_assert_catalogue_unavailable( $failed_references, 'reference policy failure' );

// Translation siblings use the same metadata operation and never expose a
// bearer value in the sibling DTO.
item_read_policy_reset();
$GLOBALS['wpdb']->siblings = array(
	item_read_policy_item(
		array(
			'id'                   => 41,
			'slug'                 => 'sibling-public',
			'title'                => 'Public sibling',
			'translation_group_id' => 'group-1',
			'language_code'        => 'FR',
			'book_language'        => 'DE',
			'item_book_language'   => 'DE',
		)
	),
	item_read_policy_item(
		array(
			'id'                   => 42,
			'slug'                 => 'sibling-token',
			'title'                => 'Token sibling',
			'translation_group_id' => 'group-1',
			'visibility'           => 'private',
			'sharing_token'        => 'opaque-sibling',
			'language_code'        => null,
			'book_language'        => 'DE',
			'item_book_language'   => 'DE',
		)
	),
	item_read_policy_item( array( 'id' => 43, 'slug' => 'sibling-denied', 'title' => 'Denied sibling', 'translation_group_id' => 'group-1', 'visibility' => 'private', 'sharing_token' => 'other' ) ),
);

$main_translation_item = item_read_policy_item(
	array(
		'translation_group_id' => 'group-1',
		'language_code'        => 'PL',
		'book_language'        => 'DE',
		'item_book_language'   => 'DE',
		'extra_data'           => array(
			'bibliography_language_codes' => array( 'DE', 'fr' ),
			'book_language'               => 'opaque extra data',
			'item_book_language'          => 'opaque extra data',
		),
	)
);

$relative_reads_before_list = count( $GLOBALS['item_read_policy_relative_reads'] ?? array() );
$formatted = item_read_policy_invoke( $service, 'format_item_response', array( $main_translation_item, array(), array(), array(), array(), array(), null, 'opaque-sibling', '' ) );
item_read_policy_assert( 1 === $GLOBALS['item_read_policy_state']['language_registry_reads'], 'Sibling and root labels share one lazy registry lookup' );
item_read_policy_assert( array() === ( $formatted['sibling_translations'] ?? null ) && count( $GLOBALS['item_read_policy_relative_reads'] ?? array() ) === $relative_reads_before_list, 'a list read skips the per-item translation census and sibling projection' );

$grouped_detail_labels = null;
$grouped_detail        = item_read_policy_invoke( $service, 'format_item_response', array( $main_translation_item, array(), array(), array(), array(), array(), null, 'opaque-sibling', '', null, &$grouped_detail_labels, null, true ) );
$sibling_ids           = array_values( array_map( static function ( $sibling ) { return (int) $sibling['id']; }, $grouped_detail['sibling_translations'] ?? array() ) );
item_read_policy_assert( array( 41, 42 ) === $sibling_ids, 'sibling survivors retain database order' );

// A source that never joined a group still lists the items translated from it.
$GLOBALS['item_read_policy_relative_ids'] = array( 41 );
$ungrouped_source                          = item_read_policy_item( array( 'translation_group_id' => '', 'language_code' => 'EN' ) );
$detail_labels                              = null;
$ungrouped_formatted                       = item_read_policy_invoke( $service, 'format_item_response', array( $ungrouped_source, array(), array(), array(), array(), array(), null, '', '', null, &$detail_labels, null, true ) );
item_read_policy_assert( array( 41 ) === array_values( array_map( static fn( $sibling ) => (int) $sibling['id'], $ungrouped_formatted['sibling_translations'] ?? array() ) ), 'an ungrouped source lists its translations' );
item_read_policy_assert( array( (int) $ungrouped_source->id, '', true ) === end( $GLOBALS['item_read_policy_relative_reads'] ), 'a detail read a reader may see without a token asks for edge relatives too' );
// A reader holding only the share token of a private translation is not shown its edges.
$token_only   = item_read_policy_item( array( 'id' => 77, 'translation_group_id' => '', 'visibility' => 'private', 'sharing_token' => 'opaque-translation' ) );
$token_labels = null;
item_read_policy_invoke( $service, 'format_item_response', array( $token_only, array(), array(), array(), array(), array(), null, 'opaque-translation', '', null, &$token_labels, null, true ) );
item_read_policy_assert( array( 77, '', false ) === end( $GLOBALS['item_read_policy_relative_reads'] ), 'a token-only detail read asks for group relatives only' );
$GLOBALS['item_read_policy_relative_ids'] = array();
$no_relatives = item_read_policy_invoke( $service, 'format_item_response', array( $ungrouped_source, array(), array(), array(), array(), array(), null, '', '' ) );
item_read_policy_assert( array() === ( $no_relatives['sibling_translations'] ?? null ), 'no relatives make no sibling read' );
unset( $GLOBALS['item_read_policy_relative_ids'] );
item_read_policy_assert(
	'pl' === ( $formatted['language_code'] ?? null )
		&& array() === array_intersect( array( 'book_language', 'item_book_language' ), array_keys( $formatted ) )
		&& array( 'DE', 'fr' ) === ( $formatted['extra_data']['bibliography_language_codes'] ?? null )
		&& 'opaque extra data' === ( $formatted['extra_data']['book_language'] ?? null )
		&& 'opaque extra data' === ( $formatted['extra_data']['item_book_language'] ?? null ),
	'detail uses canonical language and removes only known item aliases while preserving opaque metadata and bibliography language codes'
);
item_read_policy_assert(
	'fr' === ( $grouped_detail['sibling_translations'][0]['language_code'] ?? null )
		&& 'und' === ( $grouped_detail['sibling_translations'][1]['language_code'] ?? null )
		&& array() === array_intersect( array( 'book_language', 'item_book_language' ), array_keys( $grouped_detail['sibling_translations'][0] ) ),
	'sibling DTOs normalize canonical language with und fallback and omit both retired scalar aliases'
);
item_read_policy_assert( false === strpos( wp_json_encode( $grouped_detail ), 'opaque-sibling' ), 'sibling response contains no share token' );

item_read_policy_reset();
$GLOBALS['wpdb']->siblings = array(
	item_read_policy_item(
		array(
			'id'                   => 44,
			'translation_group_id' => 'group-fault',
			'visibility'           => 'private',
			'sharing_token'        => 'different-sibling-token',
		)
	),
);

$GLOBALS['wpdb']->policy_faults['collection_token'] = 'driver';

$failed_sibling_labels = null;
$failed_sibling        = item_read_policy_invoke(
	$service,
	'format_item_response',
	array( item_read_policy_item( array( 'translation_group_id' => 'group-fault' ) ), array(), array(), array(), array(), array(), null, 'unavailable-sibling-token', '', null, &$failed_sibling_labels, null, true )
);
item_read_policy_assert_catalogue_unavailable( $failed_sibling, 'sibling policy failure' );
item_read_policy_reset();

foreach (
	array(
		'empty'   => array(
			'language_code' => '',
			'expected'      => 'und',
		),
		'null'    => array(
			'language_code' => null,
			'expected'      => 'und',
		),
		'missing' => array(
			'expected' => 'und',
		),
		'valid'   => array(
			'language_code' => 'FR',
			'expected'      => 'fr',
		),
	) as $language_case => $language_facts
) {
	$language_item = item_read_policy_item(
		array(
			'book_language'      => 'DE',
			'item_book_language' => 'DE',
		)
	);
	if ( array_key_exists( 'language_code', $language_facts ) ) {
		$language_item->language_code = $language_facts['language_code'];
	} else {
		unset( $language_item->language_code );
	}
	if ( 'missing' === $language_case ) {
		unset( $language_item->book_language, $language_item->item_book_language );
	}
	$language_detail = item_read_policy_invoke( $service, 'format_item_response', array( $language_item, array(), array(), array(), array(), array(), null, '', '' ) );
	item_read_policy_assert(
		( $language_detail['language_code'] ?? null ) === $language_facts['expected']
			&& array() === array_intersect( array( 'book_language', 'item_book_language' ), array_keys( $language_detail ) ),
		'detail canonical language ' . $language_case . ' case ignores retired aliases and emits the expected normalized scalar'
	);
}

foreach (
	array(
		'canonical' => array(
			'language_code'      => 'FR',
			'book_language'      => 'DE',
			'item_book_language' => 'DE',
			'expected'           => 'fr',
		),
		'missing'   => array(
			'book_language'      => 'DE',
			'item_book_language' => 'DE',
			'expected'           => 'und',
		),
	) as $language_case => $language_facts
) {
	$related_language = $language_facts;
	unset( $related_language['expected'] );
	$related_metadata = item_read_policy_invoke( $service, 'project_batch_related_material_metadata', array( $related_language ) );
	item_read_policy_assert(
		( $related_metadata['language_code'] ?? null ) === $language_facts['expected']
			&& array() === array_intersect( array( 'book_language', 'item_book_language' ), array_keys( $related_metadata ) ),
		'list-related metadata ' . $language_case . ' case uses only canonical language and omits both scalar aliases'
	);
}

// Recursive filtering must stop before version/type/reference/deeper-child
// lookups when the direct child is denied; depth four now probes for overflow.
item_read_policy_reset();
$GLOBALS['wpdb']->children = array( (array) item_read_policy_item( array( 'id' => 51, 'parent_id' => 1, 'visibility' => 'private', 'sharing_token' => 'other' ) ) );
$before_recursive_queries = count( $GLOBALS['wpdb']->queries );
$recursive_denied = item_read_policy_invoke( $service, 'get_related_materials_recursive', array( 1, 0, 'wrong-token', '' ) );
item_read_policy_assert( array() === $recursive_denied, 'recursive denial omits the child' );
item_read_policy_assert( 1 === count( $GLOBALS['wpdb']->queries ) - $before_recursive_queries, 'recursive denial happens before deeper lookups' );
$GLOBALS['wpdb']->children = array(
	(array) item_read_policy_item( array( 'id' => 52, 'parent_id' => 1, 'visibility' => 'private', 'sharing_token' => 'opaque-recursive' ) ),
	(array) item_read_policy_item( array( 'id' => 53, 'parent_id' => 1, 'visibility' => 'private', 'sharing_token' => 'other' ) ),
	(array) item_read_policy_item( array( 'id' => 54, 'parent_id' => 1, 'visibility' => 'private', 'sharing_token' => 'opaque-recursive' ) ),
);
$recursive_allowed = item_read_policy_invoke( $service, 'get_related_materials_recursive', array( 1, 0, 'opaque-recursive', '' ) );
item_read_policy_assert( array( 52, 54 ) === array_values( array_map( static function ( $child ) { return (int) $child->id; }, $recursive_allowed ) ), 'opaque token preserves recursive survivor order' );
$recursive_response = item_read_policy_invoke( $service, 'enrich_items', array( array( item_read_policy_item() ), array( 1 ), 'opaque-recursive', '', array(), true ) );
item_read_policy_assert( false === strpos( wp_json_encode( $recursive_response ), 'opaque-recursive' ), 'recursive public response contains no share token' );
$GLOBALS['wpdb']->children = array();
$before_depth_queries      = count( $GLOBALS['wpdb']->queries );
$recursive_depth           = item_read_policy_invoke( $service, 'get_related_materials_recursive', array( 1, 4, 'wrong-token', '' ) );
$terminal_query            = end( $GLOBALS['wpdb']->queries );
item_read_policy_assert(
	array() === $recursive_depth
		&& 1 === count( $GLOBALS['wpdb']->queries ) - $before_depth_queries
		&& preg_match( "/^SELECT \\* FROM wp_free_library_items WHERE parent_id = 1 AND status = 'publish' ORDER BY menu_order ASC, id ASC LIMIT 1001$/", free_library_test_sql_unquote_identifiers( (string) $terminal_query ) ),
	'depth four performs one bounded raw-child probe and preserves the clean empty response'
);
$before_over_depth_queries = count( $GLOBALS['wpdb']->queries );
$recursive_over_depth      = item_read_policy_invoke( $service, 'get_related_materials_recursive', array( 1, 5, 'wrong-token', '' ) );
item_read_policy_assert(
	is_wp_error( $recursive_over_depth )
		&& 'catalogue_hierarchy_limit' === $recursive_over_depth->get_error_code()
		&& array( 'status' => 413 ) === $recursive_over_depth->get_error_data()
		&& 0 === count( $GLOBALS['wpdb']->queries ) - $before_over_depth_queries,
	'depth greater than four returns the finite hierarchy-limit error before SQL'
);

// A private recursive child that cannot be checked makes the full item read
// unavailable, while the clean-denial case above still returns no child.
item_read_policy_reset();
$GLOBALS['item_read_policy_state']['user_id']       = 99;
$GLOBALS['item_read_policy_state']['member_access'] = true;

$GLOBALS['wpdb']->item = item_read_policy_item();

$GLOBALS['wpdb']->children = array(
	(array) item_read_policy_item(
		array(
			'id'            => 58,
			'parent_id'     => 1,
			'visibility'    => 'private',
			'sharing_token' => 'different-recursive-token',
		)
	),
);

$GLOBALS['wpdb']->policy_faults['item_grant'] = 'driver';

$failed_recursive_item = $service->get_item( 1, 'unavailable-recursive-token' );
item_read_policy_assert_catalogue_unavailable( $failed_recursive_item, 'recursive-child policy failure' );
item_read_policy_assert( 1 === ( $GLOBALS['wpdb']->policy_reads['item_grant'] ?? 0 ), 'recursive-child policy failure makes one required grant read' );
item_read_policy_assert(
	array() === array_filter(
		$GLOBALS['wpdb']->queries,
		static fn( $query ) => false !== strpos( $query, 'item_versions' ) && false !== strpos( $query, 'item_id IN (58)' )
	),
	'recursive-child policy failure stops before its child-version read'
);

// The terminal probe must preserve unavailable policy evidence before refusing depth.
item_read_policy_reset();
$GLOBALS['item_read_policy_state']['user_id']       = 99;
$GLOBALS['item_read_policy_state']['member_access'] = true;

$GLOBALS['wpdb']->children = array(
	(array) item_read_policy_item(
		array(
			'id'            => 58,
			'parent_id'     => 1,
			'visibility'    => 'private',
			'sharing_token' => 'terminal-other-token',
		)
	),
);

$GLOBALS['wpdb']->policy_faults['item_grant'] = 'driver';

$terminal_policy_failure = item_read_policy_invoke( $service, 'get_related_materials_recursive', array( 1, 4, 'terminal-request-token', '' ) );
item_read_policy_assert_catalogue_unavailable( $terminal_policy_failure, 'terminal-child policy failure' );
item_read_policy_assert(
	1 === ( $GLOBALS['wpdb']->policy_reads['item_grant'] ?? 0 )
		&& 1 === count( $GLOBALS['wpdb']->queries ),
	'terminal policy failure stops after the bounded child probe and required grant read, before child enrichment'
);

// The same uncertain child policy is irrelevant to a root-only media context.
item_read_policy_reset();
$GLOBALS['item_read_policy_state']['user_id']       = 99;
$GLOBALS['item_read_policy_state']['member_access'] = true;

$GLOBALS['wpdb']->item = item_read_policy_item();

$GLOBALS['wpdb']->children = array(
	(array) item_read_policy_item(
		array(
			'id'            => 58,
			'parent_id'     => 1,
			'visibility'    => 'private',
			'sharing_token' => 'different-recursive-token',
		)
	),
);

$GLOBALS['wpdb']->policy_faults['item_grant'] = 'driver';

$policy_fault_media_context = ( new Free_Library_Item_Read_Service() )->get_item_media_context( 1, 'unavailable-recursive-token' );
item_read_policy_assert(
	is_array( $policy_fault_media_context )
		&& 0 === ( $GLOBALS['wpdb']->policy_reads['item_grant'] ?? 0 )
		&& array() === array_filter( $GLOBALS['wpdb']->queries, static fn( $query ): bool => str_starts_with( (string) $query, 'SELECT child.' ) ),
	'view media context skips both recursive child traversal and its failing child-policy read'
);
item_read_policy_reset();

$recursive_language_child = item_read_policy_item(
	array(
		'id'                 => 55,
		'parent_id'          => 1,
		'language_code'      => '',
		'book_language'      => 'DE',
		'item_book_language' => 'DE',
		'extra_data'         => array(
			'bibliography_language_codes' => array( 'DE', 'fr' ),
			'item_book_language'          => 'opaque extra data',
		),
	)
);

$GLOBALS['wpdb']->children = array( (array) $recursive_language_child );

$recursive_language_result = item_read_policy_invoke( $service, 'get_related_materials_recursive', array( 1, 0, '', '' ) );

$recursive_language_item = $recursive_language_result[0] ?? null;
item_read_policy_assert(
	$recursive_language_item instanceof stdClass
		&& 'und' === ( $recursive_language_item->language_code ?? null )
		&& ! property_exists( $recursive_language_item, 'book_language' )
		&& ! property_exists( $recursive_language_item, 'item_book_language' )
		&& array( 'DE', 'fr' ) === ( $recursive_language_item->extra_data['bibliography_language_codes'] ?? null )
		&& 'opaque extra data' === ( $recursive_language_item->extra_data['item_book_language'] ?? null ),
	'public recursive child normalizes only its canonical scalar and preserves opaque extra data'
);

item_read_policy_reset();
$nested_item_canaries                = array(
	'future_private_locator'  => 'nested-private-locator-value',
	'future_provider_secret'  => 'nested-provider-secret-value',
	'future_nested_item_data' => array( 'private_locator' => 'nested-unknown-column-value' ),
);
$nested_child_row                    = array_merge(
	(array) item_read_policy_item(
		array(
			'id'            => 56,
			'parent_id'     => 1,
			'title'         => 'Shared nested child',
			'visibility'    => 'private',
			'sharing_token' => 'nested-share-token',
		)
	),
	$nested_item_canaries
);
$nested_grandchild_row               = array_merge(
	(array) item_read_policy_item(
		array(
			'id'            => 57,
			'parent_id'     => 56,
			'title'         => 'Shared nested descendant',
			'visibility'    => 'private',
			'sharing_token' => 'nested-share-token',
		)
	),
	$nested_item_canaries
);
$GLOBALS['wpdb']->children_by_parent = array(
	1  => array( $nested_child_row ),
	56 => array( $nested_grandchild_row ),
	57 => array(),
);
$GLOBALS['wpdb']->child_types        = array(
	(object) array(
		'item_id'           => 56,
		'term_id'           => 56,
		'slug'              => 'session',
		'name'              => 'Session',
		'logical_archetype' => 'unit',
		'type_config'       => '',
		'media_type'        => 'video',
	),
	(object) array(
		'item_id'           => 57,
		'term_id'           => 57,
		'slug'              => 'session',
		'name'              => 'Session',
		'logical_archetype' => 'unit',
		'type_config'       => '',
		'media_type'        => 'video',
	),
);
$GLOBALS['wpdb']->item               = item_read_policy_item(
	array(
		'id'    => 1,
		'title' => 'Public root',
	)
);
$nested_public_response              = $service->get_item( 1, 'nested-share-token' );
item_read_policy_assert( is_array( $nested_public_response ), 'nested public read returns the existing response shape' );
$nested_public_child      = $nested_public_response['structure'][0] ?? array();
$nested_public_grandchild = $nested_public_child['structure'][0] ?? array();
item_read_policy_assert( 56 === ( $nested_public_child['id'] ?? null ) && 57 === ( $nested_public_grandchild['id'] ?? null ), 'shared recursive child and descendant retain their existing structure order' );
item_read_policy_assert_no_unknown_item_columns( $nested_public_child, 'recursive public child' );
item_read_policy_assert_no_unknown_item_columns( $nested_public_grandchild, 'recursive public descendant' );
item_read_policy_assert(
	false === strpos( wp_json_encode( $nested_public_response ), 'nested-share-token' ),
	'recursive public projection keeps the existing share-token redaction'
);

// A coverless item keeps null thumbnail fields through a complete read.
item_read_policy_reset();
$GLOBALS['wpdb']->item = item_read_policy_item(
	array(
		'id'    => 78,
		'title' => 'Coverless',
	)
);
$coverless_response = $service->get_item( 78 );
item_read_policy_assert(
	is_array( $coverless_response )
		&& array_key_exists( 'thumbnail_image', $coverless_response )
		&& null === $coverless_response['thumbnail_image']
		&& null === $coverless_response['thumbnail_url'],
	'a coverless item keeps null thumbnail fields through a complete read'
);

// Nested item rows keep only configured public show-in-parent custom fields.
item_read_policy_reset();
$nested_extra_data = array(
	'public_primary'      => 'Visible primary value',
	'public_secondary'    => 'Visible secondary value',
	'public_nested'       => array(
		'label'         => 'Nested label',
		'sharing_token' => 'nested-field-secret',
	),
	'hidden_placement'    => 'Hidden placement value',
	'private_placement'   => 'Private field value',
	'unconfigured_secret' => 'Not configured value',
	'lms_internal_note'   => 'Internal LMS value',
);
$nested_extra_config               = wp_json_encode(
	array(
		'custom_fields' => array(
			array(
				'key'            => 'public_primary',
				'label'          => 'Primary',
				'type'           => 'text',
				'show_in_parent' => 'primary',
			),
			array(
				'key'            => 'public_secondary',
				'label'          => 'Secondary',
				'type'           => 'text',
				'is_public'      => true,
				'show_in_parent' => 'secondary',
			),
			array(
				'key'            => 'public_nested',
				'label'          => 'Nested',
				'type'           => 'text',
				'is_public'      => true,
				'show_in_parent' => 'primary',
			),
			array(
				'key'            => 'hidden_placement',
				'label'          => 'Hidden',
				'type'           => 'text',
				'show_in_parent' => 'hidden',
			),
			array(
				'key'            => 'private_placement',
				'label'          => 'Private',
				'type'           => 'text',
				'is_public'      => false,
				'show_in_parent' => 'primary',
			),
			array(
				'key'            => 'lms_internal_note',
				'label'          => 'Internal',
				'type'           => 'text',
				'is_public'      => true,
				'show_in_parent' => 'primary',
			),
		),
	)
);
$nested_extra_child               = array_merge(
	(array) item_read_policy_item(
		array(
			'id'            => 76,
			'parent_id'     => 75,
			'title'         => 'Nested custom child',
			'visibility'    => 'public',
			'sharing_token' => 'nested-extra-share-token',
			'extra_data'    => wp_json_encode( $nested_extra_data ),
		)
	),
	array( 'future_private_locator' => 'nested-extra-canary' )
);
$GLOBALS['wpdb']->children_by_parent = array(
	75 => array( $nested_extra_child ),
	76 => array(),
);
$GLOBALS['wpdb']->child_types        = array(
	(object) array(
		'item_id'           => 76,
		'term_id'           => 76,
		'slug'              => 'issue',
		'name'              => 'Issue',
		'logical_archetype' => 'unit',
		'type_config'       => $nested_extra_config,
		'media_type'        => 'document',
	),
);
$GLOBALS['wpdb']->item               = item_read_policy_item(
	array(
		'id'         => 75,
		'title'      => 'Nested custom parent',
		'visibility' => 'public',
	)
);

$nested_extra_anonymous_response = $service->get_item( 75 );
$nested_extra_anonymous_child    = $nested_extra_anonymous_response['structure'][0] ?? array();
item_read_policy_assert(
	array( 'public_primary', 'public_secondary', 'public_nested' ) === array_keys( $nested_extra_anonymous_child['extra_data'] ?? array() )
		&& 'Visible primary value' === ( $nested_extra_anonymous_child['extra_data']['public_primary'] ?? null )
		&& 'Visible secondary value' === ( $nested_extra_anonymous_child['extra_data']['public_secondary'] ?? null )
		&& array( 'label' => 'Nested label' ) === ( $nested_extra_anonymous_child['extra_data']['public_nested'] ?? null ),
	'anonymous nested public child exposes only configured public show-in-parent custom fields'
);
item_read_policy_assert(
	! array_key_exists( 'sharing_token', $nested_extra_anonymous_child )
		&& ! array_key_exists( 'future_private_locator', $nested_extra_anonymous_child )
		&& false === strpos( wp_json_encode( $nested_extra_anonymous_response ), 'nested-extra-share-token' )
		&& false === strpos( wp_json_encode( $nested_extra_anonymous_response ), 'nested-extra-canary' )
		&& false === strpos( wp_json_encode( $nested_extra_anonymous_response ), 'Hidden placement value' )
		&& false === strpos( wp_json_encode( $nested_extra_anonymous_response ), 'Private field value' )
		&& false === strpos( wp_json_encode( $nested_extra_anonymous_response ), 'Not configured value' )
		&& false === strpos( wp_json_encode( $nested_extra_anonymous_response ), 'Internal LMS value' )
		&& false === strpos( wp_json_encode( $nested_extra_anonymous_response ), 'nested-field-secret' ),
	'anonymous nested public child still scrubs hidden, private, unconfigured, internal and credential fields'
);

$GLOBALS['item_read_policy_state']['user_id']       = 44;
$GLOBALS['item_read_policy_state']['member_access'] = true;
$nested_extra_member_response                       = $service->get_item( 75 );
$nested_extra_member_child                          = $nested_extra_member_response['structure'][0] ?? array();
item_read_policy_assert(
	$nested_extra_anonymous_child['extra_data'] === ( $nested_extra_member_child['extra_data'] ?? null ),
	'a member sees the same public show-in-parent custom fields as an anonymous reader'
);

$GLOBALS['item_read_policy_state']['editor'] = true;
$nested_extra_editor_response                = $service->get_item( 75 );
$nested_extra_editor_child                   = (array) ( $nested_extra_editor_response['structure'][0] ?? array() );
item_read_policy_assert(
	wp_json_encode( $nested_extra_data ) === ( $nested_extra_editor_child['extra_data'] ?? null ),
	'the editor response keeps the complete nested item extra_data unchanged'
);

// LMS ownership remains an external authority: no legacy-only symbols may
// authorize an absent gateway; current-gateway overview cases run in children.
item_read_policy_reset();
$owned = item_read_policy_item( array( 'id' => 61, 'lms_mode' => 1, 'extra_data' => array( 'lms_course_id' => 601, 'lms_sync_mode' => 'owned', 'lms_entity_type' => 'course' ) ) );
$GLOBALS['item_read_policy_state']['lms_allow'] = true;
$owned_allow = Free_Library_Policy_Service::decide_item_metadata_view( $owned, 'opaque-never-returned' );
item_read_policy_assert( false === $owned_allow['allowed'] && 'owned' === $owned_allow['factors']['projection_kind'], 'LMS-owned overview fails closed when only legacy LMS symbols are available' );
item_read_policy_assert(
	array(
		'snapshot' => 0,
		'overview' => 0,
		'content'  => 0,
	) === $GLOBALS['item_read_policy_state']['legacy_lms_calls'],
	'absent current gateway does not call legacy snapshot or policy methods'
);
$GLOBALS['item_read_policy_state']['lms_allow'] = false;
$owned_deny = Free_Library_Policy_Service::decide_item_metadata_view( $owned, '' );
item_read_policy_assert( false === $owned_deny['allowed'] && 'legacy_item_metadata_unavailable' === $owned_deny['reason']['code'], 'LMS-owned missing authority is unavailable while retaining false access' );
$ambiguous = item_read_policy_item( array( 'id' => 62, 'lms_mode' => 1, 'extra_data' => '{"lms_course_id":' ) );
$ambiguous_decision = Free_Library_Policy_Service::decide_item_metadata_view( $ambiguous, '' );
item_read_policy_assert( false === $ambiguous_decision['allowed'] && 'ambiguous' === $ambiguous_decision['factors']['projection_kind'] && 'legacy_item_metadata_denied' === $ambiguous_decision['reason']['code'], 'ambiguous LMS ownership remains a clean denial' );
item_read_policy_assert( false === strpos( json_encode( $owned_allow ), 'opaque-never-returned' ), 'canonical decision never returns credential value' );
item_read_policy_assert( 0 === (int) $GLOBALS['item_read_policy_state']['capability_issues'], 'metadata filtering does not issue media capabilities' );
// Private and unpublished marked roots share the same canonical concealment.
foreach ( array( $owned, $ambiguous ) as $concealed_projection ) {
	foreach ( array( 'publish', 'draft' ) as $concealed_status ) {
		item_read_policy_reset();
		$concealed_root             = clone $concealed_projection;
		$concealed_root->status     = $concealed_status;
		$concealed_root->visibility = 'private';
		$GLOBALS['wpdb']->item      = $concealed_root;
		foreach ( array( 'get_item', 'get_item_root', 'get_item_media_context', 'get_item_outline' ) as $read_method ) {
			$root_denial = $service->$read_method( $concealed_root->id );
			item_read_policy_assert( is_wp_error( $root_denial ) && 'rest_item_not_found' === $root_denial->get_error_code() && array( 'status' => 404 ) === $root_denial->get_error_data(), 'anonymous private owned/ambiguous roots remain concealed for ' . $concealed_status . '/' . $read_method );
		}
	}
}
item_read_policy_reset();
$GLOBALS['wpdb']->item = item_read_policy_item( array( 'status' => 'draft' ) );
foreach ( array( 'get_item', 'get_item_root', 'get_item_media_context', 'get_item_outline' ) as $read_method ) {
	$ordinary_draft_denial = $service->$read_method( 1 );
	item_read_policy_assert( is_wp_error( $ordinary_draft_denial ) && 'rest_forbidden' === $ordinary_draft_denial->get_error_code() && array( 'status' => 403 ) === $ordinary_draft_denial->get_error_data(), 'ordinary Library draft denial retains its existing403' );
}

foreach ( array( 'ready', 'deny', 'unready', 'incompatible', 'absent', 'readiness_throw', 'authorization_throw', 'malformed_readiness', 'malformed_authorization' ) as $item_read_policy_lms_scenario ) {
	item_read_policy_run_lms_scenario( $item_read_policy_lms_scenario );
}

// Item backlinks use collection authority independently of item visibility.
item_read_policy_reset();
$collection_fixture = static function (int $id, string $visibility, int $author, int $group = 0): object {
    return (object) [ 'id' => $id, 'title' => 'Collection ' . $id, 'slug' => 'collection-' . $id,
        'visibility' => $visibility, 'author_id' => $author, 'bp_group_id' => $group,
        'sharing_token' => 'collection-token-' . $id ];
};
$collections = [ $collection_fixture(11, 'public', 7), $collection_fixture(12, 'private', 7),
    $collection_fixture(13, 'private', 8), $collection_fixture(14, 'private', 9),
    $collection_fixture(15, 'private', 0), $collection_fixture(16, 'private', 9, 201) ];
$cases = [
    [0, false, [], '', [11], []],
    [7, false, [], '', [11, 12], []],
    [101, false, [], '', [11, 13], []],
    [102, false, [], '', [11], []],
    [101, false, [201 => true], '', [11, 13, 16], []],
    [101, true, [], '', [11, 12, 13, 14, 15, 16], []],
    [0, false, [], 'collection-token-14', [11, 14], [14]],
    [0, false, [], 'unrelated-token', [11], []],
    [0, false, [], 'collection-token-15', [11, 15], [15]],
    [7, false, [], 'collection-token-12', [11, 12], []],
];
foreach ($cases as [$principal, $editor, $groups, $token, $expected, $requires_token]) {
    item_read_policy_reset();
    $GLOBALS['item_read_policy_state']['user_id'] = $principal;
    $GLOBALS['item_read_policy_state']['member_access'] = $principal > 0;
    $GLOBALS['item_read_policy_state']['editor'] = $editor;
    $GLOBALS['item_read_policy_state']['group_membership'] = $groups;
    $GLOBALS['wpdb']->collections_by_item[1] = $collections;
    // A historical anonymous grant must not make a private collection discoverable.
    $GLOBALS['wpdb']->collection_grants = ['13:101' => true, '12:0' => true];
    $result = item_read_policy_invoke($service, 'get_visible_collections_for_item', [item_read_policy_item(), $token]);
    item_read_policy_assert(is_array($result) && array_column($result, 'id') === $expected, 'collection discovery isolates public, owner, named grant, group, admin and exact bearer cases for principal ' . $principal);
    $token_rows = array_filter($result, static fn($row) => $row['requires_share_token']);
    item_read_policy_assert(array_column($token_rows, 'id') === $requires_token, 'only bearer-dependent collection links require a token');
    foreach ($result as $row) {
        item_read_policy_assert(array_keys($row) === ['id', 'title', 'slug', 'visibility', 'requires_share_token'], 'membership projection has no credential, author or group fields');
    }
    item_read_policy_assert(strpos(json_encode($result), 'collection-token-') === false, 'membership projection never echoes collection credentials');
}
// Numeric legacy bearers keep their exact string identity; other raw types refuse.
foreach (
	array(
		array( 1234, '1234', array( 11, 14 ) ),
		array( 12.5, '12.5', array( 11, 14 ) ),
		array( null, 'collection-token-14', array( 11 ) ),
		array( false, 'collection-token-14', array( 11 ) ),
		array( true, 'collection-token-14', array( 11 ) ),
		array( array( 'collection-token-14' ), 'collection-token-14', array( 11 ) ),
		array( (object) array( 'token' => 'collection-token-14' ), 'collection-token-14', array( 11 ) ),
	) as list( $raw_collection_token, $stored_collection_token, $expected_collection_ids )
) {
	item_read_policy_reset();
	$raw_token_collections                   = array( $collection_fixture( 11, 'public', 7 ), $collection_fixture( 14, 'private', 9 ) );
	$raw_token_collections[1]->sharing_token = $stored_collection_token;
	$GLOBALS['wpdb']->collections_by_item[1] = $raw_token_collections;
	$raw_token_result                        = item_read_policy_invoke( $service, 'get_visible_collections_for_item', array( item_read_policy_item(), $raw_collection_token ) );
	item_read_policy_assert( is_array( $raw_token_result ) && array_column( $raw_token_result, 'id' ) === $expected_collection_ids, 'Raw collection bearers retain exact numeric identity and reject malformed types without broadening discovery.' );
	$raw_token_required_rows = array_values( array_filter( $raw_token_result, static fn( $row ) => $row['requires_share_token'] ) );
	item_read_policy_assert( ( 1 < count( $expected_collection_ids ) ? array( 14 ) : array() ) === array_column( $raw_token_required_rows, 'id' ), 'Only an admitted exact bearer marks its private navigation row as token-dependent.' );
	foreach ( $raw_token_result as $raw_token_row ) {
		item_read_policy_assert( array( 'id', 'title', 'slug', 'visibility', 'requires_share_token' ) === array_keys( $raw_token_row ), 'Raw bearer handling never adds credential or authority fields to navigation.' );
	}
}
item_read_policy_reset();
$GLOBALS['wpdb']->collections_by_item[1] = $collections;
$GLOBALS['wpdb']->item = item_read_policy_item();
$full_item = $service->get_item(1);
item_read_policy_assert(is_array($full_item) && [11] === array_column($full_item['visible_collections'] ?? [], 'id'), 'ordinary full item reads include authorized collection navigation');
$GLOBALS['wpdb']->queries = [];
$GLOBALS['wpdb']->item = item_read_policy_item(['visibility' => 'private']);
$denied_item = $service->get_item(1);
item_read_policy_assert(is_wp_error($denied_item), 'denied item remains denied');
item_read_policy_assert([] === array_filter($GLOBALS['wpdb']->queries, static fn($query) => str_contains($query, 'JOIN wp_free_library_collection_relationships r ON r.collection_id = c.id')), 'denied item never queries its collection memberships');
item_read_policy_reset();
$GLOBALS['wpdb']->item = item_read_policy_item();
$GLOBALS['wpdb']->collection_query_error = 'private database diagnostic';
$failed_item = $service->get_item(1);
item_read_policy_assert(is_wp_error($failed_item), 'membership database failures fail closed');
item_read_policy_assert($failed_item->get_error_code() === 'db_error' && ($failed_item->get_error_data()['status'] ?? 0) === 500, 'membership database error has the generic error code and HTTP status');
item_read_policy_assert(false === strpos($failed_item->get_error_message(), 'private database diagnostic'), 'membership database diagnostics are not returned');

// Media-context view reads retain the existing root policy and projection but
// do not request any direct or recursive child hierarchy rows.

$ctx_versions      = array(
	array(
		'id'                  => 701,
		'item_id'             => 1,
		'source_type'         => 'local_file',
		'source_value'        => 'private://media-context-main.pdf',
		'file_type'           => 'application/pdf',
		'is_encrypted'        => 0,
		'original_filename'   => '',
		'variant_label'       => '',
		'version_role'        => 'main',
		'language_code'       => 'en',
		'is_primary'          => 1,
		'playback_compatible' => 0,
		'readiness_status'    => 'ready',
		'source_metadata'     => '',
		'provider_managed'    => 0,
		'source_hash'         => '',
	),
	array(
		'id'                  => 702,
		'item_id'             => 1,
		'source_type'         => 'local_file',
		'source_value'        => 'private://media-context-translation.pdf',
		'file_type'           => 'application/pdf',
		'is_encrypted'        => 0,
		'original_filename'   => '',
		'variant_label'       => '',
		'version_role'        => 'translated_document',
		'language_code'       => 'fr',
		'is_primary'          => 0,
		'playback_compatible' => 0,
		'readiness_status'    => 'ready',
		'source_metadata'     => '',
		'provider_managed'    => 0,
		'source_hash'         => '',
	),
);
$configure_context = static function () use ( $ctx_versions ): void {
	item_read_policy_reset();

	$root = item_read_policy_item(
		array(
			'visibility'           => 'private',
			'sharing_token'        => 'media-context-token',
			'translation_group_id' => '',
			'language_code'        => 'en',
			'identifier_2'         => null,
		)
	);

	$child = item_read_policy_item(
		array(
			'id'            => 71,
			'parent_id'     => 1,
			'visibility'    => 'private',
			'sharing_token' => 'media-context-token',
			'title'         => 'Media context child',
		)
	);

	$grandchild = item_read_policy_item(
		array(
			'id'            => 72,
			'parent_id'     => 71,
			'visibility'    => 'private',
			'sharing_token' => 'media-context-token',
			'title'         => 'Media context grandchild',
		)
	);

	$GLOBALS['wpdb']->item = $root;

	$GLOBALS['wpdb']->children_by_parent = array(
		1  => array( (array) $child ),
		71 => array( (array) $grandchild ),
	);

	$GLOBALS['wpdb']->versions = $ctx_versions;

	$GLOBALS['item_read_policy_state']['localization_enabled'] = true;
	Free_Library_Localization_Service::$decorations_by_item    = array(
		1 => array(
			'title'  => 'Localized root title',
			'assets' => null,
		),
	);
};

$configure_context();

$full_view_service = new Free_Library_Item_Read_Service();

$full_view = $full_view_service->get_item( 1, 'media-context-token', 'fr' );

$full_child_queries = array_values(
	array_filter(
		$GLOBALS['wpdb']->queries,
		static fn( $query ): bool => str_starts_with( (string) $query, 'SELECT child.' )
	)
);
item_read_policy_assert(
	is_array( $full_view )
		&& 'Localized root title' === ( $full_view['title'] ?? null )
		&& count( $full_child_queries ) >= 2
		&& array() !== array_merge( $full_view['structure'] ?? array(), $full_view['auxiliary'] ?? array() ),
	'full view still applies the supplied token and language and traverses a nonempty nested child tree'
);

$configure_context();
$root_only          = $service->get_item_root( 1, 'media-context-token', 'fr' );
$expected_root_only = $full_view;
unset( $expected_root_only['structure'], $expected_root_only['auxiliary'] );
$expected_root_only['hierarchy_included'] = false;
item_read_policy_assert( $expected_root_only === $root_only, 'Explicit root reads preserve every nonhierarchy field and append only the false omission marker.' );
item_read_policy_assert( array() === array_filter( $GLOBALS['wpdb']->queries, static fn( $query ): bool => str_contains( $query, 'WHERE child.parent_id' ) || str_contains( $query, 'WHERE parent_id' ) ), 'Explicit root reads issue no child query or presence traversal.' );

$configure_context();

$context_service = new Free_Library_Item_Read_Service();

$context = $context_service->get_item_media_context( 1, 'media-context-token', 'fr' );

$context_keys     = array(
	'id',
	'title',
	'slug',
	'visibility',
	'can_share',
	'can_edit',
	'permalink',
	'authors_full',
	'date_display',
	'publisher',
	'identifier_1',
	'identifier_2',
	'versions',
	'assets',
	'translations',
	'language_code',
	'content_revision',
	'thumbnail_image',
	'thumbnail_url',
);
$expected_context = is_array( $full_view )
	? array_intersect_key( $full_view, array_fill_keys( $context_keys, true ) )
	: array();
item_read_policy_assert(
	is_array( $context )
		&& $expected_context === $context
		&& array_keys( $expected_context ) === array_keys( $context ),
	'view media context preserves exactly the present root media fields, values and nulls from the hierarchy-bearing response'
);
item_read_policy_assert( 'Localized root title' === ( $context['title'] ?? null ), 'view media context preserves localized root title' );
item_read_policy_assert(
	array_key_exists( 'identifier_2', $full_view )
		&& array_key_exists( 'identifier_2', $context )
		&& $full_view['identifier_2'] === $context['identifier_2']
		&& array_key_exists( 'assets', $context )
		&& null === $context['assets'],
	'view media context preserves normalized root metadata and an explicitly present null media field'
);
item_read_policy_assert(
	in_array( 'translated_document', array_column( $context['versions'] ?? array(), 'version_role' ), true ),
	'view media context retains canonical translated version roles'
);
item_read_policy_assert(
	'fr' === ( $GLOBALS['item_read_policy_state']['localization_requests'][0] ?? null ),
	'view media context forwards the requested language to the localization boundary'
);
item_read_policy_assert(
	array() === array_filter(
		$GLOBALS['wpdb']->queries,
		static fn( $query ): bool => str_starts_with( (string) $query, 'SELECT child.' ) || false !== strpos( (string) $query, 'WHERE parent_id' )
	)
		&& false === strpos( (string) wp_json_encode( $context ), 'media-context-token' )
		&& array() === array_intersect( array( 'description', 'parent_id', 'sharing_token', 'structure', 'auxiliary', 'future_private_locator' ), array_keys( $context ) ),
	'view media context skips all child reads and omits credentials, hierarchy, full-form and unknown row fields'
);

item_read_policy_reset();
$GLOBALS['wpdb']->item = item_read_policy_item(
	array(
		'visibility'    => 'private',
		'sharing_token' => 'expected-root-token',
	)
);

$denied_context = ( new Free_Library_Item_Read_Service() )->get_item_media_context( 1, 'wrong-root-token' );
item_read_policy_assert(
	is_wp_error( $denied_context )
		&& 'rest_forbidden' === $denied_context->get_error_code()
		&& array( 'status' => 403 ) === $denied_context->get_error_data(),
	'view media context retains the existing root authorization failure'
);

item_read_policy_reset();
$GLOBALS['item_read_policy_state']['user_id']       = 99;
$GLOBALS['item_read_policy_state']['member_access'] = true;

$GLOBALS['wpdb']->item = item_read_policy_item(
	array(
		'visibility'   => 'private',
		'access_level' => 'members',
	)
);

$GLOBALS['wpdb']->policy_faults['item_grant'] = 'driver';

$failed_root_context = ( new Free_Library_Item_Read_Service() )->get_item_media_context( 1 );
item_read_policy_assert_catalogue_unavailable( $failed_root_context, 'view media-context root policy failure' );
item_read_policy_assert( 1 === ( $GLOBALS['wpdb']->policy_reads['item_grant'] ?? 0 ), 'view media-context root policy failure performs one required grant read' );

item_read_policy_reset();
$GLOBALS['wpdb']->item = item_read_policy_item( array( 'access_level' => 'public_view_private_access' ) );

$GLOBALS['wpdb']->versions = $ctx_versions;

$redacted_full = ( new Free_Library_Item_Read_Service() )->get_item( 1 );
item_read_policy_assert(
	is_array( $redacted_full )
		&& array() === ( $redacted_full['versions'] ?? null )
		&& array() === ( $redacted_full['assets'] ?? null )
		&& array() === ( $redacted_full['translations'] ?? null ),
	'full view keeps private root media redacted when public metadata is readable without content authority'
);

item_read_policy_reset();
$GLOBALS['wpdb']->item = item_read_policy_item( array( 'access_level' => 'public_view_private_access' ) );

$GLOBALS['wpdb']->versions = $ctx_versions;

$redacted_context = ( new Free_Library_Item_Read_Service() )->get_item_media_context( 1 );

$expected_redacted = array_intersect_key( $redacted_full, array_fill_keys( $context_keys, true ) );
item_read_policy_assert(
	is_array( $redacted_context )
		&& $expected_redacted === $redacted_context
		&& array() === ( $redacted_context['versions'] ?? null )
		&& array() === ( $redacted_context['assets'] ?? null )
		&& array() === ( $redacted_context['translations'] ?? null ),
	'view media context applies the same root content-redaction decision as the hierarchy-bearing response'
);

item_read_policy_reset();
$canonical_root_extra_data             = array(
	'bibliography_language_codes' => array( 'DE', 'fr' ),
	'book_language'               => 'opaque root value',
	'item_book_language'          => 'opaque root value',
);
$root_row_with_future_columns          = item_read_policy_item(
	array(
		'publisher'               => 'Canonical publisher',
		'container_title'         => 'Canonical container',
		'identifier_1'            => 'ROOT-ID-1',
		'identifier_2'            => 'ROOT-ID-2',
		'part_detail_1'           => 'Part one',
		'part_detail_2'           => 'Part two',
		'extent'                  => '42 pages',
		'lms_mode'                => 0,
		'extra_data'              => $canonical_root_extra_data,
		'future_private_locator'  => 'future-private-locator-value',
		'future_provider_secret'  => 'future-provider-secret-value',
		'future_nested_item_data' => array( 'private_locator' => 'future-nested-locator-value' ),
	)
);
$root_row_with_future_columns_preimage = (array) $root_row_with_future_columns;
$GLOBALS['wpdb']->item                 = $root_row_with_future_columns;
$root_public_response                  = $service->get_item( 1 );
item_read_policy_assert( is_array( $root_public_response ), 'root public read returns the existing response shape' );
$root_enriched_response                      = item_read_policy_invoke(
	$service,
	'enrich_items',
	array( array( $root_row_with_future_columns ), array( 1 ), '', '', array(), true )
);
$root_formatted_response                     = item_read_policy_invoke(
	$service,
	'format_item_response',
	array( $root_row_with_future_columns, array(), array(), array(), array(), array(), null, '', '' )
);
$GLOBALS['item_read_policy_state']['editor'] = true;
$root_editor_response                        = $service->get_item( 1 );
$root_edit_response                          = item_read_policy_read_for_edit( $service, 1 );
item_read_policy_assert( is_array( $root_editor_response ) && is_array( $root_edit_response ), 'root editor reads return the existing response shapes' );
$expected_public_root_metadata = array(
	'publisher'       => 'Canonical publisher',
	'container_title' => 'Canonical container',
	'identifier_1'    => 'ROOT-ID-1',
	'identifier_2'    => 'ROOT-ID-2',
	'part_detail_1'   => 'Part one',
	'part_detail_2'   => 'Part two',
	'extent'          => '42 pages',
	'lms_mode'        => false,
	'extra_data'      => $canonical_root_extra_data,
);
foreach (
	array(
		'get_item public response' => $root_public_response,
		'enrich_items response'    => $root_enriched_response[0] ?? array(),
		'formatter response'       => $root_formatted_response,
		'get_item editor response' => $root_editor_response,
	) as $context => $response
) {
	item_read_policy_assert_no_unknown_item_columns( $response, $context );
	item_read_policy_assert_metadata_fields( $response, $expected_public_root_metadata, $context );
}
$expected_edit_root_metadata             = $expected_public_root_metadata;
$expected_edit_root_metadata['lms_mode'] = 0;
item_read_policy_assert_no_unknown_item_columns( $root_edit_response, 'get_item_for_edit response' );
item_read_policy_assert_metadata_fields( $root_edit_response, $expected_edit_root_metadata, 'get_item_for_edit response' );
item_read_policy_assert(
	$root_row_with_future_columns_preimage === (array) $root_row_with_future_columns,
	'root item reads leave the raw item row, including unknown future columns, unchanged'
);
$GLOBALS['item_read_policy_state']['editor'] = false;

// Managed photos survive removal of their original Drive/attachment markers.
foreach ( array( 'custom', 'network' ) as $author_type ) {
	foreach ( array( 'authors/managed photo.jpg', 'private://photo' ) as $photo_path ) {
		item_read_policy_reset();
		$GLOBALS['wpdb']->item    = item_read_policy_item();
		$GLOBALS['wpdb']->authors = array(
			(object) array(
				'id'              => 91,
				'name'            => 'Managed creator',
				'display_name'    => null,
				'author_type'     => $author_type,
				'network_user_id' => 42,
				'author_role'     => 'author',
				'override_photo'  => 'network' === $author_type,
				'photo_path'      => $photo_path,
				'photo_gdrive_id' => 'old-drive-marker',
				'photo_id'        => 11,
			),
		);

		$managed_edit = item_read_policy_read_for_edit( $service, 1 );
		$expected_url = 'private://photo' === $photo_path ? '' : 'https://library.invalid/files/authors%2Fmanaged%20photo.jpg';
		item_read_policy_assert(
			is_array( $managed_edit ) && ( $managed_edit['authors'][0]['photo_url'] ?? null ) === $expected_url,
			'Editable ' . $author_type . ' photo uses the managed path and never falls back from a protected path'
		);
	}
}

foreach ( array( 'factory_throw', 'factory_shape', 'callback_throw', 'callback_shape' ) as $batch_fault ) {
	item_read_policy_reset();
	Free_Library_Localization_Service::$batch_fault = $batch_fault;

	$failed_batch = item_read_policy_invoke(
		$service,
		'enrich_items',
		array( array( item_read_policy_item(), item_read_policy_item( array( 'id' => 2 ) ) ), array( 1, 2 ), '', '' )
	);
	item_read_policy_assert(
		is_wp_error( $failed_batch ) && 'catalogue_unavailable' === $failed_batch->get_error_code() && array( 'status' => 503 ) === $failed_batch->get_error_data(),
		$batch_fault . ': the batch rejects malformed or throwing localization producers without returning a partial list'
	);
}

$author_row_canaries         = array(
	'future_private_locator_canary' => 'private://future-contributor-profile-locator-secret',
	'future_provider_marker_canary' => 'future-contributor-provider-marker-secret',
	'future_nested_author_canary'   => array( 'future_nested_contributor_marker_key' => 'future-nested-contributor-marker-secret' ),
);
$author_contributor_preimage = (object) array_merge(
	array(
		'id'              => '91',
		'item_id'         => '501',
		'author_role'     => 'EDITOR',
		'author_type'     => 'custom',
		'entity_type'     => 'person',
		'is_structured'   => '1',
		'name'            => 'Canonical Contributor',
		'display_name'    => 'Native Contributor Display',
		'slug'            => 'canonical-contributor',
		'bio'             => 'Contributor biography',
		'photo_path'      => '',
		'override_bio'    => 0,
		'override_photo'  => 0,
		'network_user_id' => null,
		'photo_id'        => 11,
		'photo_gdrive_id' => 'retired-contributor-photo-marker',
		'og_photo_id'     => 12,
	),
	$author_row_canaries
);
item_read_policy_reset();
$GLOBALS['item_read_policy_state']['editor'] = true;
$editor_contributor_response                 = item_read_policy_invoke( $service, 'format_author', array( $author_contributor_preimage ) );
item_read_policy_assert(
	'91' === ( $editor_contributor_response['id'] ?? null )
		&& '501' === ( $editor_contributor_response['item_id'] ?? null )
		&& 'EDITOR' === ( $editor_contributor_response['author_role'] ?? null )
		&& 'editor' === ( $editor_contributor_response['role'] ?? null )
		&& true === ( $editor_contributor_response['is_editor'] ?? null )
		&& 'Canonical Contributor' === ( $editor_contributor_response['name'] ?? null )
		&& 'Native Contributor Display' === ( $editor_contributor_response['display_name'] ?? null )
		&& 'person' === ( $editor_contributor_response['entity_type'] ?? null )
		&& '1' === ( $editor_contributor_response['is_structured'] ?? null ),
	'Editor contributor formatting preserves native identity, relationship and canonical author values.'
);
item_read_policy_assert(
	array() === array_intersect( array( 'photo_id', 'photo_gdrive_id', 'og_photo_id' ), array_keys( $editor_contributor_response ) ),
	'Editor contributor formatting omits retired stored photo markers.'
);
$GLOBALS['item_read_policy_state']['editor'] = false;
$public_contributor_response                 = item_read_policy_invoke( $service, 'format_author', array( $author_contributor_preimage ) );
item_read_policy_assert(
	10 === count( $public_contributor_response )
		&& '91' === ( $public_contributor_response['id'] ?? null )
		&& 'Native Contributor Display' === ( $public_contributor_response['display_name'] ?? null )
		&& 'editor' === ( $public_contributor_response['role'] ?? null )
		&& true === ( $public_contributor_response['is_editor'] ?? null )
		&& ! array_key_exists( 'item_id', $public_contributor_response )
		&& ! array_key_exists( 'author_role', $public_contributor_response ),
	'Ordinary public contributor formatting retains its finite response and derived attribution fields.'
);

foreach (
	array(
		'editor contributor response'          => $editor_contributor_response,
		'ordinary public contributor response' => $public_contributor_response,
	) as $context => $projection
) {
	$encoded_author_projection = wp_json_encode( $projection );
	item_read_policy_assert( is_string( $encoded_author_projection ) && '' !== $encoded_author_projection, $context . ' serializes for marker inspection' );
	if ( ! is_string( $encoded_author_projection ) || '' === $encoded_author_projection ) {
		continue;
	}
	foreach ( $author_row_canaries as $field => $value ) {
		item_read_policy_assert( false === strpos( $encoded_author_projection, '"' . $field . '"' ), $context . ' omits unknown field ' . $field );
		if ( is_array( $value ) ) {
			foreach ( $value as $nested_field => $nested_value ) {
				item_read_policy_assert( false === strpos( $encoded_author_projection, '"' . $nested_field . '"' ), $context . ' omits nested unknown field ' . $nested_field );
				if ( is_string( $nested_value ) ) {
					item_read_policy_assert( false === strpos( $encoded_author_projection, $nested_value ), $context . ' omits nested marker value ' . $nested_field );
				}
			}
		} elseif ( is_string( $value ) ) {
			item_read_policy_assert( false === strpos( $encoded_author_projection, $value ), $context . ' omits marker value for ' . $field );
		}
	}
}
// Editable relationship credit is a nullable stored field, independent of display fallback.
$credit_profile = array(
	'id'               => '91',
	'name'             => 'Canonical profile name',
	'slug'             => 'canonical-profile',
	'author_type'      => 'custom',
	'entity_type'      => 'person',
	'is_structured'    => '0',
	'honorific_prefix' => null,
	'first_name'       => null,
	'middle_name'      => null,
	'last_name_prefix' => null,
	'last_name'        => null,
	'honorific_suffix' => null,
	'date_of_birth'    => null,
	'date_of_death'    => null,
	'network_user_id'  => '0',
	'bio'              => 'Canonical profile bio',
	'override_bio'     => '0',
	'photo_path'       => null,
	'og_photo_path'    => null,
	'override_photo'   => '0',
	'date_created'     => '2026-10-01 12:00:00',
	'date_modified'    => '2026-10-01 12:00:00',
	'author_role'      => 'author',
);
$credit_cases   = array( null, '', '0', 'Printed credit', "Quoted \"credit\" and apostrophe's", 'Printed \\ literal credit' );
foreach ( $credit_cases as $credit ) {
	item_read_policy_reset();
	$db          = $GLOBALS['wpdb'];
	$db->item    = item_read_policy_item();
	$db->authors = array( (object) array_merge( $credit_profile, array( 'display_name' => $credit ), null === $credit ? $author_row_canaries : array() ) );
	$before      = get_object_vars( $db->authors[0] );
	$edit        = item_read_policy_read_for_edit( $service, 1 );
	item_read_policy_assert( is_array( $edit ) && 1 === count( $edit['authors'] ) && array_key_exists( 'display_name', $edit['authors'][0] ) && $credit === $edit['authors'][0]['display_name'], 'Editable author credits retain exact NULL, empty, zero, text, quotes and literal backslash values' );
	item_read_policy_assert( '91' === $edit['authors'][0]['id'] && 'author' === $edit['authors'][0]['role'] && 'Canonical profile name' === $edit['authors'][0]['name'] && get_object_vars( $db->authors[0] ) === $before, 'Editable credits preserve author identity, role, canonical name and raw profile input' );
	if ( null === $credit ) {
		$expected_profile = array_replace(
			$credit_profile,
			array(
				'override_bio'   => false,
				'override_photo' => false,
			)
		);
		foreach ( $expected_profile as $field => $value ) {
			item_read_policy_assert( array_key_exists( $field, $edit['authors'][0] ) && $value === $edit['authors'][0][ $field ], 'Finite edit authors retain the current physical/relation cell ' . $field );
		}
		foreach ( array_keys( $author_row_canaries ) as $field ) {
			item_read_policy_assert( ! array_key_exists( $field, $edit['authors'][0] ), 'Finite edit authors omit unknown scalar and nested column ' . $field );
		}
	}
	item_read_policy_assert( array() === array_filter( $db->queries, static fn( $sql ) => 1 === preg_match( '/\A\s*(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE)\b/i', $sql ) ), 'Editable credit projection issues no persistent writes' );
}
foreach ( array( 'missing', 0, false, array(), new stdClass() ) as $credit ) {
	item_read_policy_reset();
	$db       = $GLOBALS['wpdb'];
	$db->item = item_read_policy_item();
	$row      = $credit_profile;
	if ( 'missing' !== $credit ) {
		$row['display_name'] = $credit;
	}
	$db->authors = array( (object) $row );
	$edit        = item_read_policy_read_for_edit( $service, 1 );
	item_read_policy_assert( is_wp_error( $edit ) && 'catalogue_unavailable' === $edit->get_error_code() && 'The catalogue is temporarily unavailable.' === $edit->get_error_message() && array( 'status' => 503 ) === $edit->get_error_data(), 'Missing or non-text native edit credit fails with the retained finite unavailable error' );
	item_read_policy_assert( array() === array_filter( $db->queries, static fn( $sql ) => 1 === preg_match( '/\A\s*(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE)\b/i', $sql ) ), 'Malformed editable credit cannot issue persistent writes' );
}

// Zero identities never supply private collection ownership or named-account grants.
foreach ( array(
	array(),
	array( 'principal_id' => 0 ),
	array(
		'principal_id'            => 0,
		'skip_direct_grant_query' => true,
	),
) as $collection_context ) {
	item_read_policy_reset();
	$zero_collection     = (object) array(
		'id'            => 999,
		'author_id'     => 0,
		'visibility'    => 'private',
		'sharing_token' => 'synthetic-orphan-collection-token',
		'bp_group_id'   => 0,
	);
	$zero_owner_decision = Free_Library_Policy_Service::decide_collection_metadata_view( $zero_collection, '', $collection_context );
	item_read_policy_assert( false === $zero_owner_decision['allowed'] && 'legacy_collection_metadata_denied' === $zero_owner_decision['reason']['code'] && array() === $GLOBALS['wpdb']->queries, 'Anonymous zero cannot own a private collection and never queries named grants.' );
	$zero_collection->author_id                  = 88;
	$GLOBALS['wpdb']->collection_grants['999:0'] = true;
	$zero_grant_decision                         = Free_Library_Policy_Service::decide_collection_metadata_view( $zero_collection, '', $collection_context );
	item_read_policy_assert( false === $zero_grant_decision['allowed'] && array() === $GLOBALS['wpdb']->queries, 'A retained malformed named grant to user zero never authorizes anonymous collection metadata.' );
	$secret_decision = Free_Library_Policy_Service::decide_collection_metadata_view( $zero_collection, 'synthetic-orphan-collection-token', $collection_context );
	item_read_policy_assert( true === $secret_decision['allowed'] && array() === $GLOBALS['wpdb']->queries, 'Anonymous valid collection secret links keep their independent authority.' );
}
item_read_policy_reset();
$GLOBALS['item_read_policy_state']['user_id']       = 99;
$GLOBALS['item_read_policy_state']['member_access'] = true;
$zero_collection->author_id                         = 99;
$positive_owner_decision                            = Free_Library_Policy_Service::decide_collection_metadata_view( $zero_collection );
item_read_policy_assert( true === $positive_owner_decision['allowed'] && array() === $GLOBALS['wpdb']->queries, 'Positive WordPress collection owners retain their existing metadata shortcut.' );
$zero_collection->author_id                   = 88;
$GLOBALS['wpdb']->collection_grants['999:99'] = true;
$positive_grant_decision                      = Free_Library_Policy_Service::decide_collection_metadata_view( $zero_collection );
item_read_policy_assert( true === $positive_grant_decision['allowed'] && 1 === count( $GLOBALS['wpdb']->queries ), 'Positive named-account grants still use their original collection policy read.' );
item_read_policy_reset();

// The service is loaded here without the helper that looks for a public work in a collection.
item_read_policy_assert( ! function_exists( 'free_library_collection_is_open' ), 'The service must be tried without the helper for open collections.' );
$open_collection = (object) array(
	'id'          => 999,
	'author_id'   => 88,
	'visibility'  => 'public',
	'bp_group_id' => 0,
);
foreach ( array( array( 'public', false, true ), array( 'members_only', true, true ), array( 'members_only', false, false ) ) as list( $catalogue, $is_member, $may_read ) ) {
	item_read_policy_reset();
	$GLOBALS['item_read_policy_state']['member_access'] = $is_member;
	$GLOBALS['item_read_policy_state']['options']['free_library_catalogue_visibility'] = $catalogue;
	item_read_policy_assert( $may_read === Free_Library_Policy_Service::decide_collection_metadata_view( $open_collection )['allowed'], 'A public collection is told with an open catalogue and to members, and not to strangers without the helper.' );
}
item_read_policy_reset();

// Anonymous zero is never an owner of unpublished ordinary or externally marked roots.
foreach ( array( 'get_item', 'get_item_root', 'get_item_media_context', 'get_item_outline' ) as $read_method ) {
	foreach ( array( 'draft', 'pending', 'trash' ) as $unpublished_status ) {
		item_read_policy_reset();
		$GLOBALS['item_read_policy_state']['user_id'] = 0;
		$GLOBALS['wpdb']->item                        = item_read_policy_item(
			array(
				'author_id' => 0,
				'status'    => $unpublished_status,
			)
		);

		$orphan_denial = $service->$read_method( 1 );
		item_read_policy_assert( is_wp_error( $orphan_denial ) && 'rest_forbidden' === $orphan_denial->get_error_code() && array( 'status' => 403 ) === $orphan_denial->get_error_data(), 'Anonymous zero cannot own an unpublished ordinary root for ' . $read_method . '/' . $unpublished_status );
	}
	item_read_policy_reset();
	$GLOBALS['wpdb']->item = item_read_policy_item( array( 'author_id' => 0 ) );
	$published_orphan      = $service->$read_method( 1 );
	item_read_policy_assert( is_array( $published_orphan ) && 1 === ( $published_orphan['id'] ?? $published_orphan['parent_id'] ?? null ), 'Published public orphan metadata retains its existing access for ' . $read_method );
	item_read_policy_reset();
	$GLOBALS['item_read_policy_state']['user_id']       = 99;
	$GLOBALS['item_read_policy_state']['member_access'] = true;

	$GLOBALS['wpdb']->item = item_read_policy_item(
		array(
			'author_id' => 99,
			'status'    => 'draft',
		)
	);

	$owner_draft = $service->$read_method( 1 );
	item_read_policy_assert( is_array( $owner_draft ) && 1 === ( $owner_draft['id'] ?? $owner_draft['parent_id'] ?? null ), 'A positive authenticated owner retains draft metadata for ' . $read_method );
}
item_read_policy_reset();

// Explicit omission changes projection only; discovery and required root reads remain active.
item_read_policy_reset();
$db                  = $GLOBALS['wpdb'];
$db->item            = item_read_policy_item();
$db->catalogue_roots = array( $db->item );
$db->children        = array(
	(array) item_read_policy_item(
		array(
			'id'        => 2,
			'parent_id' => 1,
		)
	),
);
$list_filters        = array(
	'include' => array( 1 ),
	'status'  => 'publish',
	'orderby' => 'menu_order',
);
$list_default        = $service->get_items( $list_filters );
$default_queries     = $db->queries;
$db->queries         = array();
$list_omit           = $service->get_items( $list_filters + array( 'hierarchy' => 'omit' ) );
$expected_list_root  = $list_default['data'][0];
unset( $expected_list_root['structure'], $expected_list_root['auxiliary'] );
$expected_list_root['hierarchy_included'] = false;
item_read_policy_assert( $expected_list_root === $list_omit['data'][0] && $list_default['total'] === $list_omit['total'] && $list_default['pages'] === $list_omit['pages'], 'List omission preserves all root fields, filters and totals while marking omitted hierarchy.' );
$discovery_query = static fn( $query ): bool => str_starts_with( $query, 'SELECT DISTINCT i.*' ) || str_starts_with( $query, 'SELECT COUNT(DISTINCT i.id)' );
item_read_policy_assert( array_values( array_filter( $default_queries, $discovery_query ) ) === array_values( array_filter( $db->queries, $discovery_query ) ), 'Include and omit use identical discovery/count SQL with the same filters.' );
item_read_policy_assert( array() === array_filter( $db->queries, static fn( $query ): bool => str_contains( $query, 'WHERE parent_id' ) || str_contains( $query, 'WHERE child.parent_id' ) ), 'List omission performs no child query.' );
$db->queries = array();
$search_omit = $service->get_search_items( array( 'hierarchy' => 'omit' ) );
item_read_policy_assert( false === $search_omit['data'][0]['hierarchy_included'], 'Explicit search omission carries the marker without changing default search callers.' );

$db->children = array();
for ( $child_id = 2; $child_id <= 1002; ++$child_id ) {
	$db->children[] = (array) item_read_policy_item(
		array(
			'id'        => $child_id,
			'parent_id' => 1,
		)
	);
}
foreach ( array( 'get_item', 'get_items' ) as $bounded_read ) {
	$result = 'get_item' === $bounded_read ? $service->get_item( 1 ) : $service->get_items( $list_filters );
	item_read_policy_assert( is_wp_error( $result ) && 'catalogue_hierarchy_limit' === $result->get_error_code() && array( 'status' => 413 ) === $result->get_error_data(), 'Default read still refuses 1001 child rows: ' . $bounded_read );
}
$db->read_faults = array(
	'WHERE child.parent_id' => 'unused child fault',
	'WHERE parent_id'       => 'unused child fault',
);
$unused_root     = $service->get_item_root( 1 );
$unused_list     = $service->get_items( $list_filters + array( 'hierarchy' => 'omit' ) );
item_read_policy_assert( is_array( $unused_root ) && false === $unused_root['hierarchy_included'] && false === $unused_list['data'][0]['hierarchy_included'], 'Omission ignores both unused child overflow and an armed native child-read fault.' );
foreach ( array( 'FROM wp_free_library_item_relations', 'FROM wp_free_library_item_versions' ) as $required_read ) {
	$db->last_error  = '';
	$db->read_faults = array( $required_read => 'private required-read diagnostic' );
	item_read_policy_assert_catalogue_unavailable( $service->get_item_root( 1 ), 'omitted root required ' . $required_read );
	$db->last_error = '';
	item_read_policy_assert_catalogue_unavailable( $service->get_items( $list_filters + array( 'hierarchy' => 'omit' ) ), 'omitted list required ' . $required_read );
}
foreach ( array( null, array(), 1, false, '', 'OMIT', 'omit!', 'other' ) as $invalid_hierarchy ) {
	item_read_policy_reset();
	foreach ( array( 'get_items', 'get_search_items' ) as $catalogue_method ) {
		$result = $service->$catalogue_method( array( 'hierarchy' => $invalid_hierarchy ) );
		item_read_policy_assert( is_wp_error( $result ) && 'rest_invalid_param' === $result->get_error_code() && 'The selected hierarchy projection is invalid.' === $result->get_error_message() && array( 'status' => 400 ) === $result->get_error_data() && array() === $GLOBALS['wpdb']->queries, 'Invalid present hierarchy selectors refuse before catalogue discovery.' );
	}
}
item_read_policy_reset();
$db                     = $GLOBALS['wpdb'];
$db->item               = item_read_policy_item( array( 'access_level' => 'public_view_private_access' ) );
$db->versions           = $ctx_versions;
$omitted_redacted       = $service->get_item_root( 1 );
$expected_redacted_root = $redacted_full;
unset( $expected_redacted_root['structure'], $expected_redacted_root['auxiliary'] );
$expected_redacted_root['hierarchy_included'] = false;
item_read_policy_assert( $expected_redacted_root === $omitted_redacted, 'Omitted root projection preserves existing content concealment and every retained root field.' );
item_read_policy_reset();
$GLOBALS['wpdb']->item = item_read_policy_item( array( 'description' => str_repeat( 'x', 4194304 ) ) );
$root_output_limit     = $service->get_item_root( 1 );
item_read_policy_assert( is_wp_error( $root_output_limit ) && 'catalogue_output_limit' === $root_output_limit->get_error_code(), 'Omitted root fields still receive the final serialized response budget.' );
item_read_policy_reset();
// Direct-child pages do not enrich unused root content or descend through trees.
item_read_policy_reset();
$db           = $GLOBALS['wpdb'];
$db->item     = item_read_policy_item( array( 'description' => str_repeat( 'unused-body', 500000 ) ) );
$expected_ids = array();
for ( $child_id = 10; $child_id < 1215; ++$child_id ) {
	$denied            = 0 === $child_id % 7;
	$db->children[]    = (array) item_read_policy_item(
		array(
			'id'          => $child_id,
			'parent_id'   => 1,
			'menu_order'  => -3,
			'slug'        => 'child-' . $child_id,
			'visibility'  => $denied ? 'private' : 'public',
			'is_unlisted' => 1,
			'description' => 'must-not-leak',
		)
	);
	$db->child_types[] = (object) array(
		'item_id'           => $child_id,
		'term_id'           => $child_id,
		'name'              => 'Hidden unit',
		'slug'              => 'hidden-unit',
		'logical_archetype' => 'unit',
		'show_in_catalogue' => 0,
	);
	if ( ! $denied ) {
		$expected_ids[] = $child_id;
	}
}
$actual_ids    = array();
$cursor        = '';
$outline_pages = 0;
do {
	$outline_page = $service->get_item_outline( 1, $cursor, 0 === $outline_pages ? 25 : 100 );
	item_read_policy_assert( is_array( $outline_page ) && array( 'schema', 'parent_id', 'items', 'next_cursor' ) === array_keys( $outline_page ) && 'free-library.item-outline.v1' === $outline_page['schema'], 'Outline continuation retains its exact finite envelope.' );
	foreach ( $outline_page['items'] as $node ) {
		item_read_policy_assert( array( 'id', 'title', 'slug', 'type_name', 'type_slug', 'kind', 'hierarchy_included' ) === array_keys( $node ) && 'structure' === $node['kind'] && false === $node['hierarchy_included'], 'Unlisted/noncatalogue units retain only finite metadata.' );
		$actual_ids[] = $node['id'];
	}
	$cursor = $outline_page['next_cursor'];
	++$outline_pages;
	item_read_policy_assert( $outline_pages < 30, 'Outline calls make bounded forward progress.' );
} while ( null !== $cursor );
item_read_policy_assert( $expected_ids === $actual_ids && count( $actual_ids ) === count( array_unique( $actual_ids ) ), 'Separate calls return every authorized child across more than 1000 raw children.' );
item_read_policy_assert( array() === array_filter( $db->queries, static fn( $query ): bool => str_contains( $query, 'SELECT child.' ) || str_contains( $query, 'item_versions' ) || str_contains( $query, 'item_relations' ) || str_contains( $query, 'item_author_relationships' ) ), 'Outline reads avoid descendants, versions, references and authors.' );
item_read_policy_reset();
$db       = $GLOBALS['wpdb'];
$db->item = item_read_policy_item();
for ( $child_id = 2; $child_id <= 102; ++$child_id ) {
	$db->children[] = (array) item_read_policy_item(
		array(
			'id'         => $child_id,
			'parent_id'  => 1,
			'menu_order' => 0,
			'visibility' => 102 === $child_id ? 'public' : 'private',
		)
	);
}
$db->child_types = array(
	(object) array(
		'item_id'           => 102,
		'term_id'           => 'malformed-sentinel-type',
		'name'              => null,
		'slug'              => null,
		'logical_archetype' => null,
	),
);
$outline_page    = $service->get_item_outline( 1 );
item_read_policy_assert( array() === $outline_page['items'] && is_string( $outline_page['next_cursor'] ), 'Denied-only raw budget returns an empty page with continuation.' );
$position = ( new Free_Library_Item_Outline_Cursor() )->decode(
	$outline_page['next_cursor'],
	array(
		'parent_id'    => 1,
		'principal_id' => 0,
		'share_token'  => '',
		'language'     => '',
	)
);
item_read_policy_assert(
	array(
		'menu_order' => 0,
		'id'         => 101,
	) === $position,
	'Cursor consumes denied rows and leaves sentinel unconsumed.'
);
$db->child_types = array(
	(object) array(
		'item_id'           => 102,
		'term_id'           => 9,
		'name'              => 'Issue',
		'slug'              => 'periodical-issue',
		'logical_archetype' => 'singular',
	),
);
$outline_page    = $service->get_item_outline( 1, $outline_page['next_cursor'], 1 );
item_read_policy_assert( array( 102 ) === array_column( $outline_page['items'], 'id' ) && 'auxiliary' === $outline_page['items'][0]['kind'] && null === $outline_page['next_cursor'], 'Unconsumed sentinel is returned by the next call.' );
item_read_policy_reset();
$db              = $GLOBALS['wpdb'];
$db->item        = item_read_policy_item();
$db->children    = array(
	(array) item_read_policy_item(
		array(
			'id'         => 2,
			'parent_id'  => 1,
			'menu_order' => -1,
			'slug'       => 'internal-slug',
		)
	),
	(array) item_read_policy_item(
		array(
			'id'         => 3,
			'parent_id'  => 1,
			'menu_order' => -1,
		)
	),
);
$db->child_types = array(
	(object) array(
		'item_id'           => 2,
		'term_id'           => 1,
		'name'              => 'Earlier',
		'slug'              => 'earlier',
		'logical_archetype' => 'singular',
	),
	(object) array(
		'item_id'           => 2,
		'term_id'           => 9,
		'name'              => 'Last',
		'slug'              => 'last',
		'logical_archetype' => 'unit',
	),
);
$GLOBALS['item_read_policy_state']['localization_enabled'] = true;
Free_Library_Localization_Service::$decorations_by_item    = array(
	2 => array(
		'title'        => '&lt;b&gt;Localized&lt;/b&gt; &amp; plain',
		'source_value' => 'private-localizer-canary',
		'description'  => 'private-localizer-body',
	),
);
$outline_page = $service->get_item_outline( '1', '', '1', 'outline-token', 'fr' );
item_read_policy_assert(
	array(
		array(
			'id'                 => 2,
			'title'              => 'Localized & plain',
			'slug'               => 'internal-slug',
			'type_name'          => 'Last',
			'type_slug'          => 'last',
			'kind'               => 'structure',
			'hierarchy_included' => false,
		),
	) === $outline_page['items'] && array( array( 2 ) ) === Free_Library_Localization_Service::$batch_calls,
	'Only collected entries receive title decoration and finite masking; last ascending type wins.'
);
$position = ( new Free_Library_Item_Outline_Cursor() )->decode(
	$outline_page['next_cursor'],
	array(
		'parent_id'    => 1,
		'principal_id' => 0,
		'share_token'  => 'outline-token',
		'language'     => 'fr',
	)
);
item_read_policy_assert(
	array(
		'menu_order' => -1,
		'id'         => 2,
	) === $position,
	'Full page never advances past an unreturned authorized node.'
);
$saved_cursor         = $outline_page['next_cursor'];
$db->item->visibility = 'private';
$revoked_parent       = $service->get_item_outline( 1, $saved_cursor, 1, 'outline-token', 'fr' );
item_read_policy_assert( is_wp_error( $revoked_parent ) && 'rest_forbidden' === $revoked_parent->get_error_code(), 'Each continuation rechecks current parent metadata authority.' );
$db->item->visibility          = 'public';
$db->children[1]['visibility'] = 'private';
$revoked_child                 = $service->get_item_outline( 1, $saved_cursor, 1, 'outline-token', 'fr' );
item_read_policy_assert( array() === $revoked_child['items'] && null === $revoked_child['next_cursor'], 'Each continuation rechecks current child metadata authority.' );
Free_Library_Localization_Service::$decorations_by_item = array( 2 => array( 'id' => 999 ) );
item_read_policy_assert_catalogue_unavailable( $service->get_item_outline( 1, '', 1 ), 'outline localized identity drift' );
Free_Library_Localization_Service::$decorations_by_item = array( 2 => array( 'title' => str_repeat( 'x', 4194304 ) ) );
$oversized = $service->get_item_outline( 1, '', 1 );
item_read_policy_assert( is_wp_error( $oversized ) && 'catalogue_output_limit' === $oversized->get_error_code(), 'Outline envelope retains final output bound.' );
item_read_policy_reset();
$db              = $GLOBALS['wpdb'];
$db->item        = item_read_policy_item( array( 'access_level' => 'public_view_private_access' ) );
$db->children    = array(
	(array) item_read_policy_item(
		array(
			'id'         => 2,
			'parent_id'  => 1,
			'menu_order' => 0,
		)
	),
	(array) item_read_policy_item(
		array(
			'id'         => 3,
			'parent_id'  => 1,
			'menu_order' => 0,
		)
	),
);
$db->child_types = array(
	(object) array(
		'item_id'           => 2,
		'term_id'           => 1,
		'name'              => 'Unit',
		'slug'              => 'unit',
		'logical_archetype' => 'unit',
	),
);
$outline_page    = $service->get_item_outline( 1 );
item_read_policy_assert( array( 2 ) === array_column( $outline_page['items'], 'id' ), 'Parent content denial retains structure and conceals auxiliary metadata.' );
$db->item                                     = item_read_policy_item();
$GLOBALS['item_read_policy_state']['user_id'] = 99;
$GLOBALS['item_read_policy_state']['member_access'] = true;
$db->children[1]['visibility']                      = 'private';
$db->policy_faults['item_grant']                    = 'driver';
item_read_policy_assert_catalogue_unavailable( $service->get_item_outline( 1 ), 'outline child metadata uncertainty' );
$db->policy_faults = array();
foreach ( array( 'LIMIT 101', 'ORDER BY t.term_id ASC' ) as $fragment ) {
	$db->last_error  = '';
	$db->read_faults = array( $fragment => 'private SQL diagnostic' );
	item_read_policy_assert_catalogue_unavailable( $service->get_item_outline( 1 ), 'outline native read fault' );
}
item_read_policy_reset();
$db = $GLOBALS['wpdb'];
for ( $parent_id = 1; $parent_id <= 12; ++$parent_id ) {
	$db->items_by_id[ $parent_id ]        = item_read_policy_item( array( 'id' => $parent_id ) );
	$db->children_by_parent[ $parent_id ] = array(
		(array) item_read_policy_item(
			array(
				'id'         => $parent_id + 1,
				'parent_id'  => $parent_id,
				'menu_order' => 0,
			)
		),
	);
	$outline_page                         = $service->get_item_outline( $parent_id );
	item_read_policy_assert( array( $parent_id + 1 ) === array_column( $outline_page['items'], 'id' ) && null === $outline_page['next_cursor'], 'Separate pages follow chains beyond the full-hierarchy depth bound.' );
}
foreach ( array( array( 0 ), array( '01' ), array( true ), array( 1.0 ), array( 1, null ), array( 1, array() ), array( 1, str_repeat( 'x', 1025 ) ), array( 1, '', 0 ), array( 1, '', 101 ), array( 1, '', '01' ), array( 1, '', false ), array( 1, '', 1, null ), array( 1, '', 1, str_repeat( 'x', 4097 ) ), array( 1, '', 1, '', null ), array( 1, '', 1, '', str_repeat( 'x', 65 ) ), array( 1, 'tampered' ) ) as $arguments ) {
	$db->queries = array();
	$result      = $service->get_item_outline( ...$arguments );
	item_read_policy_assert( is_wp_error( $result ) && 'catalogue_outline_invalid' === $result->get_error_code() && array( 'status' => 400 ) === $result->get_error_data() && array() === $db->queries, 'Invalid outline selectors refuse before parent SQL.' );
}
foreach ( array(
	'id'         => '02',
	'parent_id'  => 99,
	'menu_order' => 2147483648,
) as $key => $value ) {
	item_read_policy_reset();
	$db           = $GLOBALS['wpdb'];
	$db->item     = item_read_policy_item();
	$db->children = array(
		(array) item_read_policy_item(
			array(
				'id'         => 2,
				'parent_id'  => 1,
				'menu_order' => 0,
				$key         => $value,
			)
		),
	);
	item_read_policy_assert_catalogue_unavailable( $service->get_item_outline( 1 ), 'malformed native outline row' );
}
item_read_policy_reset();
// Required outline titles preserve presence and type before and after localization.
item_read_policy_reset();
$db                = $GLOBALS['wpdb'];
$db->item          = item_read_policy_item();
$valid_title_child = (array) item_read_policy_item(
	array(
		'id'         => 2,
		'parent_id'  => 1,
		'menu_order' => 0,
		'title'      => '',
	)
);
foreach ( array( 'missing', null, 1, false ) as $bad_title ) {
	$child = $valid_title_child;
	if ( 'missing' === $bad_title ) {
		unset( $child['title'] );
	} else {
		$child['title'] = $bad_title;
	}
	$db->children = array( $child );
	item_read_policy_assert_catalogue_unavailable( $service->get_item_outline( 1 ), 'malformed required native outline title' );
}
$db->children        = array( $valid_title_child );
$empty_title_outline = $service->get_item_outline( 1 );
item_read_policy_assert( '' === $empty_title_outline['items'][0]['title'], 'Legitimate empty native outline title remains present and unchanged.' );
$GLOBALS['item_read_policy_state']['localization_enabled'] = true;
foreach ( array( null, 1, false ) as $bad_title ) {
	Free_Library_Localization_Service::$decorations_by_item = array( 2 => array( 'title' => $bad_title ) );
	item_read_policy_assert_catalogue_unavailable( $service->get_item_outline( 1 ), 'malformed required localized outline title' );
}
Free_Library_Localization_Service::$batch_fault = 'callback_missing_title';
item_read_policy_assert_catalogue_unavailable( $service->get_item_outline( 1 ), 'missing required localized outline title' );
Free_Library_Localization_Service::$batch_fault         = '';
Free_Library_Localization_Service::$decorations_by_item = array( 2 => array( 'title' => '' ) );
$empty_title_outline                                    = $service->get_item_outline( 1 );
item_read_policy_assert( '' === $empty_title_outline['items'][0]['title'], 'Legitimate empty localized outline title remains present and unchanged.' );
item_read_policy_reset();
// Nullable native archetypes retain the existing singular grouping fallback.
item_read_policy_reset();
$db                    = $GLOBALS['wpdb'];
$db->item              = item_read_policy_item();
$db->children          = array(
	(array) item_read_policy_item(
		array(
			'id'         => 2,
			'parent_id'  => 1,
			'menu_order' => 0,
		)
	),
);
$outline_type_row      = array(
	'item_id'           => 2,
	'term_id'           => 9,
	'name'              => 'Nullable type',
	'slug'              => 'nullable-type',
	'logical_archetype' => null,
);
$db->child_types       = array( (object) $outline_type_row );
$nullable_outline_type = $service->get_item_outline( 1 );
item_read_policy_assert( is_array( $nullable_outline_type ) && 'auxiliary' === $nullable_outline_type['items'][0]['kind'] && 'Nullable type' === $nullable_outline_type['items'][0]['type_name'] && 'nullable-type' === $nullable_outline_type['items'][0]['type_slug'], 'Explicit NULL native archetype preserves existing singular grouping and selected type metadata.' );
foreach ( array( 'missing', false, 1, array() ) as $outline_type_value ) {
	$outline_type_case = $outline_type_row;
	if ( 'missing' === $outline_type_value ) {
		unset( $outline_type_case['logical_archetype'] );
	} else {
		$outline_type_case['logical_archetype'] = $outline_type_value;
	}
	$db->child_types = array( (object) $outline_type_case );
	item_read_policy_assert_catalogue_unavailable( $service->get_item_outline( 1 ), 'missing or malformed native outline archetype' );
}
item_read_policy_reset();

// The decorator receives normalized source language without widening wire nodes.
item_read_policy_reset();
$db           = $GLOBALS['wpdb'];
$db->item     = item_read_policy_item();
$db->children = array(
	(array) item_read_policy_item(
		array(
			'id'            => 2,
			'parent_id'     => 1,
			'menu_order'    => 0,
			'language_code' => 'EN',
		)
	),
);
$GLOBALS['item_read_policy_state']['capture_decoration_inputs'] = true;
$language_context_outline                                       = $service->get_item_outline( 1 );
$decorator_language_input                                       = $GLOBALS['item_read_policy_state']['decoration_inputs'][0];
item_read_policy_assert( 'en' === $decorator_language_input['language_code'] && array( 'id', 'title', 'slug', 'type_name', 'type_slug', 'kind', 'hierarchy_included', 'language_code' ) === array_keys( $decorator_language_input ), 'Outline decorator receives only finite node metadata plus normalized canonical source language.' );
item_read_policy_assert( array( 'id', 'title', 'slug', 'type_name', 'type_slug', 'kind', 'hierarchy_included' ) === array_keys( $language_context_outline['items'][0] ), 'Canonical source language remains internal to outline decoration.' );
item_read_policy_reset();

echo 'Item-read policy boundary regression passed (' . (int) $GLOBALS['item_read_policy_assertions'] . " assertions).\n";
