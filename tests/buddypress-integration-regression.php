<?php

declare(strict_types=1);

/**
 * Behavioral contracts for the optional BuddyPress integration.
 *
 * Optional-host scenarios run in child processes so absent functions are
 * genuinely absent and hook/call order stays observable. This suite records
 * compatibility behavior; it does not redesign the integration.
 */
function bp_integration_assert( $condition, string $message ): void {
	if ( $condition ) {
		return;
	}

	fwrite( STDERR, "FAIL: {$message}\n" );
	exit( 1 );
}

function bp_integration_run_child( string $scenario ): array {
	$process = proc_open(
		array( PHP_BINARY, __FILE__, '--child', $scenario ),
		array(
			0 => array( 'pipe', 'r' ),
			1 => array( 'pipe', 'w' ),
			2 => array( 'pipe', 'w' ),
		),
		$pipes,
		null,
		null,
		array( 'bypass_shell' => true )
	);
	bp_integration_assert( is_resource( $process ), "{$scenario}: child process should start" );
	fclose( $pipes[0] );
	$stdout = stream_get_contents( $pipes[1] );
	$stderr = stream_get_contents( $pipes[2] );
	fclose( $pipes[1] );
	fclose( $pipes[2] );
	$exit_code = proc_close( $process );
	bp_integration_assert( 0 === $exit_code, "{$scenario}: child failed: {$stdout}{$stderr}" );
	if ( in_array( $scenario, array( 'group_owner_failed', 'group_cache_failed' ), true ) ) {
		bp_integration_assert( 1 === preg_match( '/\A(?:\[[^\r\n]+\] )?Free Library could not complete group collection cleanup\.\r?\n\z/', $stderr ), "{$scenario}: cleanup must log only its fixed operational message." );
	} else {
		bp_integration_assert( '' === $stderr, "{$scenario}: child wrote stderr: {$stderr}" );
	}
	$result = json_decode( $stdout, true );
	bp_integration_assert( is_array( $result ), "{$scenario}: child output must be JSON" );
	bp_integration_assert( $scenario === ( $result['scenario'] ?? '' ), "{$scenario}: scenario must round-trip" );
	return $result;
}

if ( '--child' === ( $argv[1] ?? '' ) ) {
	$scenario = (string) ( $argv[2] ?? '' );
	$known    = array(
		'hook_registration_absent',
		'hook_registration_full_host',
		'action_absent',
		'action_present',
		'action_exception',
		'notification_registration',
		'notification_obsolete_registrar',
		'notification_filter_array',
		'notification_filter_object',
		'notification_filter_string',
		'notification_filter_other_component',
		'notification_filter_other_action',
		'notification_filter_missing_comment',
		'profile_nav_normal',
		'profile_nav_not_user',
		'profile_nav_missing_user_provider',
		'profile_content_normal',
		'profile_content_subpath',
		'profile_content_query',
		'profile_content_custom_path',
		'profile_content_empty_url',
		'profile_content_no_path',
		'profile_content_missing_url_provider',
		'profile_content_missing_provider',
		'notification_string',
		'notification_array',
		'notification_missing_comment',
		'notification_missing_item',
		'notification_unknown_action',
		'notification_missing_display_provider',
		'notification_display_exception',
		'notification_policy_denied',
		'notification_policy_nonboolean',
		'notification_policy_throw',
		'notification_filter_policy_denied',
		'notification_pending_comment',
		'notification_mismatched_item',
		'notification_comment_read_failed',
		'notification_item_read_failed',
		'group_invalid',
		'group_action_removed',
		'group_empty',
		'group_removed',
		'group_owner_failed',
		'group_cache_failed',
		'notification_review_string',
		'activity_render',
	);
	if ( ! in_array( $scenario, $known, true ) ) {
		fwrite( STDERR, "Unknown BuddyPress integration scenario.\n" );
		exit( 2 );
	}

	define( 'ABSPATH', dirname( __DIR__ ) . DIRECTORY_SEPARATOR );
	define( 'FREE_LIBRARY_PREFIX', 'free_library' );
	define( 'ARRAY_A', 'ARRAY_A' );
	$GLOBALS['bp_integration'] = array(
		'events'               => array(),
		'actions'              => array(),
		'nav'                  => array(),
		'localized'            => array(),
		'host_calls'           => array(),
		'notification_comment' => null,
		'notification_item'    => null,
		'policy_calls'         => array(),
		'wpdb'                 => array(
			'prepares'     => array(),
			'prepared_sql' => array(),
			'calls'        => array(),
			'rows'         => array( '41', '041', 0, 'not-an-id', 43, -7, 41 ),
			'results'      => array( true, true ),
			'result_index' => 0,
			'throw_first'  => false,
		),
		'auth_reads'           => 0,
		'shared_access_calls'  => 0,
		'cache_calls'          => 0,
		'transaction_calls'    => 0,
		'cleanup_calls'        => array(),
	);

	function bp_integration_normalize_callback( $callback ) {
		if ( is_array( $callback ) && isset( $callback[0] ) && is_object( $callback[0] ) ) {
			return array( get_class( $callback[0] ), $callback[1] );
		}

		return $callback;
	}

	function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
		$GLOBALS['bp_integration']['events'][] = array( 'action', $hook, bp_integration_normalize_callback( $callback ), $priority, $accepted_args );
	}

	function add_filter( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
		$GLOBALS['bp_integration']['events'][] = array( 'filter', $hook, bp_integration_normalize_callback( $callback ), $priority, $accepted_args );
	}

	function absint( $value ) {
		return abs( (int) $value );
	}

	function __( $text, $domain = null ) {
		unset( $domain );
		return (string) $text;
	}

	function esc_html( $value ) {
		return htmlspecialchars( (string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
	}

	// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed, Generic.Files.OneObjectStructurePerFile.MultipleFound -- This bounded child-fixture block declares its WordPress function and finite dependency stand-ins together.
	/** Isolated WordPress error value for the hook boundary. */
	class WP_Error {
		/**
		 * Capture an error without bootstrapping WordPress.
		 *
		 * @param string $code Error code.
		 * @param string $message Display message.
		 * @param array  $data Error metadata.
		 */
		public function __construct( public string $code, public string $message, public array $data ) {}
	}

	/**
	 * Recognize the isolated error value.
	 *
	 * @param mixed $value Candidate result.
	 * @return bool Whether the result is an error.
	 */
	function is_wp_error( $value ) {
		return $value instanceof WP_Error;
	}

	/** Finite cleanup owner stand-in; its SQL behavior has separate fixtures. */
	class Free_Library_Group_Collection_Cleanup {
		/**
		 * Record only the trusted deleted-group identity.
		 *
		 * @param int $group_id Deleted group.
		 * @return array|WP_Error Checked owner outcome.
		 */
		public static function remove( int $group_id ) {
			$GLOBALS['bp_integration']['cleanup_calls'][] = $group_id;
			$GLOBALS['bp_integration']['events'][]        = 'cleanup';
			if ( 'group_owner_failed' === $GLOBALS['bp_integration']['scenario'] ) {
				return new WP_Error( 'group_collection_cleanup_failed', 'Cleanup failed.', array( 'status' => 500 ) );
			}
			return array( 'removed_collections' => 'group_empty' === $GLOBALS['bp_integration']['scenario'] ? 0 : 2 );
		}
	}

	/** Cache follow-up stand-in; no database work belongs to the hook. */
	class Free_Library_Public_Cache_Completion {
		/**
		 * Record the post-commit follow-up.
		 *
		 * @return bool Whether cache completion succeeded.
		 */
		public static function complete() {
			++$GLOBALS['bp_integration']['cache_calls'];
			$GLOBALS['bp_integration']['events'][] = 'cache';
			return 'group_cache_failed' !== $GLOBALS['bp_integration']['scenario'];
		}
	}

	/** Controlled current-policy outcome at the presentation boundary. */
	class Free_Library_Policy_Service {
		/**
		 * Record the full row and current-principal selection without granting stored authority.
		 *
		 * @param object $item Current item row.
		 * @param string $share_token Current share credential.
		 * @return array<string,mixed> Synthetic policy decision.
		 * @throws RuntimeException When the synthetic current policy is unavailable.
		 */
		public static function decide_item_metadata_view( $item, $share_token = '' ) {
			$GLOBALS['bp_integration']['policy_calls'][] = array(
				'item_id'     => $item->id ?? null,
				'visibility'  => $item->visibility ?? null,
				'share_token' => $share_token,
			);
			$scenario                                    = $GLOBALS['bp_integration']['scenario'];
			if ( 'notification_policy_throw' === $scenario ) {
				throw new RuntimeException( 'Synthetic unavailable current policy.' );
			}
			return array(
				'allowed' => 'notification_policy_nonboolean' === $scenario
					? 'true'
					: ! in_array( $scenario, array( 'notification_policy_denied', 'notification_filter_policy_denied' ), true ),
			);
		}
	}

	// phpcs:enable Universal.Files.SeparateFunctionsFromOO.Mixed, Generic.Files.OneObjectStructurePerFile.MultipleFound

	function esc_html_e( $text, $domain = null ) {
		echo esc_html( __( $text, $domain ) );
	}

	function esc_html__( $text, $domain = null ) {
		return esc_html( __( $text, $domain ) );
	}

	function esc_attr( $value ) {
		return esc_html( $value );
	}

	function esc_url( $value ) {
		return (string) $value;
	}

	function wp_parse_url( $value, $component = -1 ) {
		return parse_url( (string) $value, $component );
	}

	function wp_localize_script( $handle, $object_name, $value ) {
		$GLOBALS['bp_integration']['localized'][] = array( $handle, $object_name, $value );
	}

	function wp_enqueue_style( $handle ) {
		$GLOBALS['bp_integration']['host_calls'][] = array( 'wp_enqueue_style', $handle );
	}

	function free_library_enqueue_mediaelement_assets() {
		$GLOBALS['bp_integration']['host_calls'][] = 'free_library_enqueue_mediaelement_assets';
	}

	function free_library_get_item_permalink( $item_id ) {
		$GLOBALS['bp_integration']['host_calls'][] = array( 'free_library_get_item_permalink', (int) $item_id );
		return 'https://example.test/library/' . (int) $item_id . '/';
	}

	function apply_filters( $hook, $value ) {
		$GLOBALS['bp_integration']['host_calls'][] = array( 'apply_filters', $hook, $value );
		return $value;
	}

	function bp_core_load_template( $template ) {
		$GLOBALS['bp_integration']['host_calls'][] = array( 'bp_core_load_template', $template );
	}

	function get_current_user_id() {
		++$GLOBALS['bp_integration']['auth_reads'];
		return 88;
	}

	function current_user_can( $capability ) {
		unset( $capability );
		++$GLOBALS['bp_integration']['auth_reads'];
		return false;
	}

	function get_option( $name, $default = false ) {
		unset( $name );
		return $default;
	}

	class Free_Library_Database {
		public static function instance() {
			return new self();
		}

		public function get_table_name( $name ) {
			return 'wp_free_library_' . $name;
		}
	}

	class Free_Library {
		public static function instance() {
			return new self();
		}

		public function enqueue_app_assets() {
			$GLOBALS['bp_integration']['host_calls'][] = 'Free_Library::enqueue_app_assets';
		}
	}

	class BP_Integration_Test_WPDB {
		/**
		 * Current native-style read failure.
		 *
		 * @var string
		 */
		public $last_error = '';

		public function prepare( $query, ...$args ) {
			$GLOBALS['bp_integration']['wpdb']['prepares'][] = array( (string) $query, $args );
			$prepared                                        = 'prepared-' . count( $GLOBALS['bp_integration']['wpdb']['prepares'] );

			$index    = 0;
			$rendered = preg_replace_callback(
				'/%[ids]/',
				static function ( $parts ) use ( $args, &$index ) {
					$value = $args[ $index++ ] ?? null;
					if ( '%i' === $parts[0] ) {
						return '`' . str_replace( '`', '``', (string) $value ) . '`';
					}
					return '%d' === $parts[0] ? (string) (int) $value : "'" . addslashes( (string) $value ) . "'";
				},
				(string) $query
			);
			$GLOBALS['bp_integration']['wpdb']['prepared_sql'][ $prepared ] = (string) $rendered;
			return $prepared;
		}

		public function get_col( $query ) {
			$this->record( 'get_col', (string) $query );
			return $GLOBALS['bp_integration']['wpdb']['rows'];
		}

		public function get_row( $query ) {
			$this->record( 'get_row', (string) $query );
			$prepared_sql = $GLOBALS['bp_integration']['wpdb']['prepared_sql'][ (string) $query ] ?? (string) $query;
			if ( false !== strpos( $prepared_sql, 'comments' ) ) {
				$this->last_error = 'notification_comment_read_failed' === $GLOBALS['bp_integration']['scenario'] ? 'Synthetic read failure.' : '';
				return $GLOBALS['bp_integration']['notification_comment'];
			}

			$this->last_error = 'notification_item_read_failed' === $GLOBALS['bp_integration']['scenario'] ? 'Synthetic read failure.' : '';
			return $GLOBALS['bp_integration']['notification_item'];
		}

		public function get_results( $query ) {
			$this->record( 'get_results', (string) $query );
			return array();
		}

		public function query( $query ) {
			$this->record( 'query', (string) $query );
			if ( $GLOBALS['bp_integration']['wpdb']['throw_first'] && 0 === $GLOBALS['bp_integration']['wpdb']['result_index'] ) {
				throw new RuntimeException( 'relationship delete failure' );
			}

			$index = $GLOBALS['bp_integration']['wpdb']['result_index'];
			++$GLOBALS['bp_integration']['wpdb']['result_index'];
			return $GLOBALS['bp_integration']['wpdb']['results'][ $index ] ?? null;
		}

		private function record( $type, $query, $args = array() ) {
			$GLOBALS['bp_integration']['wpdb']['calls'][] = array( $type, (string) $query, (array) $args );
		}
	}

	$GLOBALS['wpdb']                       = new BP_Integration_Test_WPDB();
	$GLOBALS['bp_integration']['scenario'] = $scenario;

	if ( in_array( $scenario, array( 'hook_registration_full_host' ), true ) ) {
		eval( 'function bp_is_active( $component = null ) { return true; }' );
	}

	if ( in_array( $scenario, array( 'action_present', 'action_exception' ), true ) ) {
		$body = 'action_exception' === $scenario
			? 'throw new RuntimeException( "action registration failure" );'
			: '$GLOBALS["bp_integration"]["actions"][] = array( $component, $type, $action, $format_callback, $label );';
		eval( 'function bp_activity_set_action( $component, $type, $action, $format_callback = false, $label = "" ) { ' . $body . ' }' );
	}

	if ( 'notification_obsolete_registrar' === $scenario ) {
		eval( 'function bp_notifications_register_notifications_handler( $component, $callback ) { throw new RuntimeException( "Obsolete registrar must not run." ); }' );
	}

	if ( in_array( $scenario, array( 'profile_nav_normal', 'profile_nav_not_user' ), true ) ) {
		eval( 'function bp_is_user() { return "profile_nav_normal" === $GLOBALS["bp_integration"]["scenario"]; }' );
		eval( 'function bp_core_new_nav_item( $args ) { if ( is_array( $args["screen_function"] ?? null ) && isset( $args["screen_function"][0] ) && is_object( $args["screen_function"][0] ) ) { $args["screen_function"] = array( get_class( $args["screen_function"][0] ), $args["screen_function"][1] ); } $GLOBALS["bp_integration"]["nav"][] = $args; }' );
	}

	$profile_urls = array(
		'profile_content_normal'      => 'https://example.test/members/test-user/library/',
		'profile_content_subpath'     => 'https://example.test/community/members/test-user/library/',
		'profile_content_query'       => 'https://example.test/community/?members=test-user&member_component=library',
		'profile_content_custom_path' => 'https://example.test/community/people/test-user/reading/',
		'profile_content_empty_url'   => '',
		'profile_content_no_path'     => 'https://example.test',
	);
	if ( isset( $profile_urls[ $scenario ] ) || 'profile_content_missing_url_provider' === $scenario ) {
		eval( 'function bp_displayed_user_id() { $GLOBALS["bp_integration"]["host_calls"][] = "bp_displayed_user_id"; return 17; }' );
	}
	if ( isset( $profile_urls[ $scenario ] ) ) {
		$GLOBALS['bp_integration']['profile_url'] = $profile_urls[ $scenario ];
		eval( 'function bp_displayed_user_url( $path_chunks = array() ) { $GLOBALS["bp_integration"]["host_calls"][] = array( "bp_displayed_user_url", $path_chunks ); return $GLOBALS["bp_integration"]["profile_url"]; }' );
	}
	if ( str_starts_with( $scenario, 'profile_' ) ) {
		eval( 'function bp_displayed_user_domain() { throw new RuntimeException( "Legacy home-domain concatenation must not run." ); }' );
	}

	$notification_format_scenario = str_starts_with( $scenario, 'notification_' ) && ! in_array( $scenario, array( 'notification_registration', 'notification_obsolete_registrar', 'notification_unknown_action' ), true );
	if ( $notification_format_scenario ) {
		$GLOBALS['bp_integration']['notification_comment'] = in_array( $scenario, array( 'notification_missing_comment', 'notification_filter_missing_comment' ), true )
			? null
			: (object) array(
				'id'      => 5,
				'item_id' => 'notification_mismatched_item' === $scenario ? 7 : 8,
				'user_id' => 9,
				'type'    => 'notification_review_string' === $scenario ? 'review' : 'comment',
				'status'  => 'notification_pending_comment' === $scenario ? 'pending' : 'approved',
			);
		$GLOBALS['bp_integration']['notification_item']    = 'notification_missing_item' === $scenario
			? null
			: (object) array(
				'id'           => 8,
				'title'        => 'A <Book>',
				'author_id'    => 88,
				'visibility'   => 'public',
				'status'       => 'publish',
				'access_level' => 'default',
			);
	}

	if ( $notification_format_scenario && ! in_array( $scenario, array( 'notification_missing_display_provider', 'notification_display_exception' ), true ) ) {
		eval( 'function bp_core_get_user_displayname( $user_id ) { $GLOBALS["bp_integration"]["host_calls"][] = array( "bp_core_get_user_displayname", (int) $user_id ); return "Ada <Lovelace>"; }' );
	} elseif ( 'notification_display_exception' === $scenario ) {
		eval( 'function bp_core_get_user_displayname( $user_id ) { throw new RuntimeException( "display name failure" ); }' );
	}

	if ( 'activity_render' === $scenario ) {
		$GLOBALS['bp_integration']['notification_item']    = (object) array(
			'id'            => 8,
			'title'         => 'A Book',
			'item_author'   => 'Ada',
			'date_display'  => '2024-01-01 00:00:00',
			'thumbnail_path' => '',
			'status'        => 'publish',
			'visibility'    => 'public',
			'is_unlisted'   => 0,
			'access_level'  => 'default',
		);
		$GLOBALS['bp_integration']['notification_comment'] = (object) array(
			'id'      => 5,
			'item_id' => 8,
			'type'    => 'comment',
			'status'  => 'approved',
			'rating'  => 0,
			'content' => 'A comment',
		);
		eval( 'function free_library_item_allows_public_activity( $item ) { return true; }' );
		eval( 'function free_library_activity_card_presentation( $item_id, $item, $language ) { return null; }' );
		eval( 'function free_library_get_activity_card_html( $item, $presentation = null ) { return "item-card"; }' );
		eval( 'function free_library_get_comment_activity_card_html( $comment, $item_obj = null ) { $GLOBALS["bp_integration"]["comment_item_argument"] = $item_obj; return "comment-card"; }' );
		eval( 'function determine_locale() { return "en_US"; }' );
		eval( 'class Free_Library_Public_Equivalents { public static function launched_language( $locale ) { return ""; } }' );
	}

	require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-bp-integration.php';
	$reflection  = new ReflectionClass( Free_Library_BP_Integration::class );
	$integration = $reflection->newInstanceWithoutConstructor();

	if ( in_array( $scenario, array( 'hook_registration_absent', 'hook_registration_full_host' ), true ) ) {
		$constructor = $reflection->getConstructor();
		$constructor->invoke( $integration );
		echo json_encode(
			array(
				'scenario' => $scenario,
				'events'   => $GLOBALS['bp_integration']['events'],
			),
			JSON_THROW_ON_ERROR
		);
		exit( 0 );
	}

	if ( in_array( $scenario, array( 'action_absent', 'action_present', 'action_exception' ), true ) ) {
		try {
			$result = $integration->register_buddypress_action();
			$output = array(
				'result'  => $result,
				'actions' => $GLOBALS['bp_integration']['actions'],
			);
		} catch ( Throwable $error ) {
			$output = array( 'exception' => get_class( $error ) );
		}
		echo json_encode(
			array(
				'scenario' => $scenario,
				'output'   => $output,
			),
			JSON_THROW_ON_ERROR
		);
		exit( 0 );
	}

	if ( 'activity_render' === $scenario ) {
		$GLOBALS['bp_integration']['wpdb']['calls'] = array();
		$item_html                                  = $integration->render_library_activity_content( '[free-library-activity-card item_id="8"]' );
		$comment_html                               = $integration->render_library_activity_content( '[free-library-comment-activity-card comment_id="5"]' );
		echo json_encode(
			array(
				'scenario' => $scenario,
				'output'   => array(
					'item_html'             => $item_html,
					'comment_html'          => $comment_html,
					'calls'                 => $GLOBALS['bp_integration']['wpdb']['calls'],
					'comment_item_argument' => $GLOBALS['bp_integration']['comment_item_argument'] ?? null,
				),
			),
			JSON_THROW_ON_ERROR
		);
		exit( 0 );
	}

	if ( in_array( $scenario, array( 'notification_registration', 'notification_obsolete_registrar' ), true ) ) {
		try {
			$result = $integration->register_notifications_handler();
			$output = array(
				'result' => $result,
				'events' => $GLOBALS['bp_integration']['events'],
			);
		} catch ( Throwable $error ) {
			$output = array( 'exception' => get_class( $error ) );
		}
		echo json_encode(
			array(
				'scenario' => $scenario,
				'output'   => $output,
			),
			JSON_THROW_ON_ERROR
		);
		exit( 0 );
	}

	if ( in_array( $scenario, array( 'profile_nav_normal', 'profile_nav_not_user', 'profile_nav_missing_user_provider' ), true ) ) {
		try {
			$result = $integration->setup_profile_nav();
			$output = array(
				'result'     => $result,
				'nav'        => $GLOBALS['bp_integration']['nav'],
				'host_calls' => $GLOBALS['bp_integration']['host_calls'],
			);
		} catch ( Throwable $error ) {
			$output = array( 'exception' => get_class( $error ) );
		}
		echo json_encode(
			array(
				'scenario' => $scenario,
				'output'   => $output,
			),
			JSON_THROW_ON_ERROR
		);
		exit( 0 );
	}

	if ( str_starts_with( $scenario, 'profile_content_' ) ) {
		ob_start();
		try {
			$result = $integration->get_library_content();
			$html   = ob_get_clean();
			$output = array(
				'result'     => $result,
				'html'       => $html,
				'localized'  => $GLOBALS['bp_integration']['localized'],
				'host_calls' => $GLOBALS['bp_integration']['host_calls'],
			);
		} catch ( Throwable $error ) {
			ob_end_clean();
			$output = array( 'exception' => get_class( $error ) );
		}
		echo json_encode(
			array(
				'scenario' => $scenario,
				'output'   => $output,
			),
			JSON_THROW_ON_ERROR
		);
		exit( 0 );
	}

	if ( str_starts_with( $scenario, 'notification_filter_' ) ) {
		$format   = 'notification_filter_string' === $scenario ? 'string' : ( 'notification_filter_object' === $scenario ? 'object' : 'array' );
		$previous = array(
			'text' => 'Previous formatter content',
			'link' => '/previous',
		);
		$result   = $integration->filter_notifications(
			$previous,
			5,
			8,
			1,
			$format,
			'notification_filter_other_action' === $scenario ? 'other_action' : 'new_library_comment_rating',
			'notification_filter_other_component' === $scenario ? 'pandatask' : 'free_library',
			99
		);
		echo json_encode(
			array(
				'scenario' => $scenario,
				'output'   => array(
					'result'       => $result,
					'previous'     => $previous,
					'calls'        => $GLOBALS['bp_integration']['wpdb']['calls'],
					'policy_calls' => $GLOBALS['bp_integration']['policy_calls'],
					'host_calls'   => $GLOBALS['bp_integration']['host_calls'],
				),
			),
			JSON_THROW_ON_ERROR
		);
		exit( 0 );
	}

	if ( 0 === strpos( $scenario, 'notification_' ) ) {
		$format = 'notification_array' === $scenario ? 'array' : 'string';
		try {
			$result = $integration->format_notifications(
				'notification_unknown_action' === $scenario ? 'other_action' : 'new_library_comment_rating',
				5,
				8,
				1,
				$format
			);
			$output = array(
				'result'       => $result,
				'prepares'     => $GLOBALS['bp_integration']['wpdb']['prepares'],
				'calls'        => $GLOBALS['bp_integration']['wpdb']['calls'],
				'host_calls'   => $GLOBALS['bp_integration']['host_calls'],
				'policy_calls' => $GLOBALS['bp_integration']['policy_calls'],
			);
		} catch ( Throwable $error ) {
			$output = array( 'exception' => get_class( $error ) );
		}
		echo json_encode(
			array(
				'scenario' => $scenario,
				'output'   => $output,
			),
			JSON_THROW_ON_ERROR
		);
		exit( 0 );
	}

	if ( 0 === strpos( $scenario, 'group_' ) ) {
		$GLOBALS['bp_integration']['events'] = array();
		$result                              = 'group_action_removed' === $scenario
			? $integration->on_group_deletion( 17 )
			: $integration->handle_group_deletion( 'group_invalid' === $scenario ? 0 : 17 );
		$output                              = array(
			'result'        => is_wp_error( $result ) ? array(
				'error' => $result->code,
				'data'  => $result->data,
			) : $result,
			'cleanup_calls' => $GLOBALS['bp_integration']['cleanup_calls'],
			'events'        => $GLOBALS['bp_integration']['events'],
		);
		$output['wpdb']                      = $GLOBALS['bp_integration']['wpdb'];
		$output['auth_reads']                = $GLOBALS['bp_integration']['auth_reads'];
		$output['shared_access_calls']       = $GLOBALS['bp_integration']['shared_access_calls'];
		$output['cache_calls']               = $GLOBALS['bp_integration']['cache_calls'];
		$output['transaction_calls']         = $GLOBALS['bp_integration']['transaction_calls'];
		echo json_encode(
			array(
				'scenario' => $scenario,
				'output'   => $output,
			),
			JSON_THROW_ON_ERROR
		);
		exit( 0 );
	}

	echo json_encode(
		array(
			'scenario' => $scenario,
			'output'   => array( 'ok' => true ),
		),
		JSON_THROW_ON_ERROR
	);
	exit( 0 );
}

$source_path   = dirname( __DIR__ ) . '/free-library/includes/class-free-library-bp-integration.php';
$source        = file_get_contents( $source_path );
$plugin_source = file_get_contents( dirname( __DIR__ ) . '/free-library/free-library.php' );
$rest_source   = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/class-free-library-rest-api.php' );
bp_integration_assert( is_string( $source ) && is_string( $plugin_source ) && is_string( $rest_source ), 'Integration and bootstrap sources must be readable.' );

$expected_hooks = array(
	array( 'action', 'bp_setup_nav', array( 'Free_Library_BP_Integration', 'setup_profile_nav' ), 100, 1 ),
	array( 'action', 'bp_init', array( 'Free_Library_BP_Integration', 'register_buddypress_action' ), 10, 1 ),
	array( 'action', 'bp_init', array( 'Free_Library_BP_Integration', 'register_notifications_handler' ), 10, 1 ),
	array( 'filter', 'bp_get_activity_content_body', array( 'Free_Library_BP_Integration', 'render_library_activity_content' ), 10, 1 ),
	array( 'action', 'groups_delete_group', array( 'Free_Library_BP_Integration', 'on_group_deletion' ), 10, 1 ),
);
foreach ( array( 'hook_registration_absent', 'hook_registration_full_host' ) as $hook_scenario ) {
	$hook_result = bp_integration_run_child( $hook_scenario );
	bp_integration_assert( $expected_hooks === $hook_result['events'], "{$hook_scenario}: constructor hook registration must retain exact names, callbacks, priorities, and order." );
}
bp_integration_assert( $hook_result['events'] === bp_integration_run_child( 'hook_registration_absent' )['events'], 'Full-host and absent-host registration must be identical.' );

$activity_render     = bp_integration_run_child( 'activity_render' );
$activity_call_types = array_column( $activity_render['output']['calls'], 0 );
bp_integration_assert( ! in_array( 'get_results', $activity_call_types, true ), 'An item activity card must not read taxonomy terms it never shows.' );
bp_integration_assert( 3 === count( array_filter( $activity_call_types, static fn( $type ) => 'get_row' === $type ) ), 'The item and comment cards read each required row once.' );
bp_integration_assert( is_array( $activity_render['output']['comment_item_argument'] ) && 8 === (int) ( $activity_render['output']['comment_item_argument']['id'] ?? 0 ), 'The comment card receives the parent item row the integration already read.' );

$action_absent = bp_integration_run_child( 'action_absent' );
bp_integration_assert(
	array(
		'result'  => null,
		'actions' => array(),
	) === $action_absent['output'],
	'Absent activity registrar must be a guarded no-op.'
);
$action_present = bp_integration_run_child( 'action_present' );
bp_integration_assert(
	array(
		array( 'free_library', 'new_library_item', 'A new resource was added to the library', false, 'New Library Items' ),
		array( 'free_library', 'new_library_comment', 'A new comment was added to a library item', false, 'New Library Comments' ),
		array( 'free_library', 'new_library_review', 'A new review was added to a library item', false, 'New Library Reviews' ),
	) === $action_present['output']['actions'],
	'Activity registrar must receive the exact three legacy actions in order.'
);
$action_exception = bp_integration_run_child( 'action_exception' );
bp_integration_assert( 'RuntimeException' === $action_exception['output']['exception'], 'Activity registrar exceptions must propagate.' );

foreach ( array( 'notification_registration', 'notification_obsolete_registrar' ) as $registration_scenario ) {
	$notification_registration = bp_integration_run_child( $registration_scenario );
	bp_integration_assert(
		array(
			'result' => null,
			'events' => array( array( 'filter', 'bp_notifications_get_notifications_for_user', array( 'Free_Library_BP_Integration', 'filter_notifications' ), 10, 8 ) ),
		) === $notification_registration['output'],
		'Library must always register the standard eight-argument BuddyPress filter and ignore obsolete registrars.'
	);
}

foreach ( array( 'notification_filter_array', 'notification_filter_object' ) as $filter_scenario ) {
	$filter_result   = bp_integration_run_child( $filter_scenario );
	$original_result = bp_integration_run_child( 'notification_array' );
	bp_integration_assert( $original_result['output']['result'] === $filter_result['output']['result'], 'The shared filter must forward the canonical action even when earlier content is an array.' );
}
$filter_string   = bp_integration_run_child( 'notification_filter_string' );
$original_string = bp_integration_run_child( 'notification_string' );
bp_integration_assert( $original_string['output']['result'] === $filter_string['output']['result'], 'Native string rendering must retain the existing linked notification.' );
foreach ( array( 'notification_filter_other_component', 'notification_filter_other_action' ) as $filter_scenario ) {
	$filter_result = bp_integration_run_child( $filter_scenario );
	bp_integration_assert( $filter_result['output']['previous'] === $filter_result['output']['result'] && array() === $filter_result['output']['calls'], 'Unrelated notifications must pass through without querying Library data.' );
}
$filter_missing = bp_integration_run_child( 'notification_filter_missing_comment' );
bp_integration_assert( false === $filter_missing['output']['result'], 'Missing Library comments must not produce fabricated notification details.' );

$profile_nav = bp_integration_run_child( 'profile_nav_normal' );
bp_integration_assert( null === $profile_nav['output']['result'], 'Profile nav setup returns null on the normal path.' );
bp_integration_assert(
	array(
		'name'                => 'Library',
		'slug'                => 'library',
		'position'            => 80,
		'screen_function'     => array( 'Free_Library_BP_Integration', 'screen_library_content' ),
		'default_subnav_slug' => 'my-library',
	) === $profile_nav['output']['nav'][0],
	'Profile nav must retain identity and callbacks while its provider builds the URL.'
);
$profile_not_user = bp_integration_run_child( 'profile_nav_not_user' );
bp_integration_assert( null === $profile_not_user['output']['result'] && array() === $profile_not_user['output']['nav'], 'Profile nav must no-op when bp_is_user is false.' );
$profile_missing = bp_integration_run_child( 'profile_nav_missing_user_provider' );
bp_integration_assert( 'Error' === $profile_missing['output']['exception'], 'Profile nav missing bp_is_user must retain partial-host failure behavior.' );

$profile_content = bp_integration_run_child( 'profile_content_normal' );
bp_integration_assert( null === $profile_content['output']['result'], 'Profile content returns null after emitting its mount point.' );
bp_integration_assert( false !== strpos( $profile_content['output']['html'], 'id="free-library-app-root"' ), 'Profile content must emit the legacy app mount point.' );
bp_integration_assert( false !== strpos( $profile_content['output']['html'], 'free-library-boot--workspace' ) && false !== strpos( $profile_content['output']['html'], '<span class="free-library-boot__label" role="status">Loading Library...</span>' ), 'Profile content must draw the workspace skeleton with its loading status.' );
bp_integration_assert( false !== strpos( $profile_content['output']['html'], 'data-free-library-router-base="/members/test-user/library/"' ), 'Profile content must retain the legacy router-base data attribute.' );
bp_integration_assert(
	array(
		'free-library-react',
		'freeLibraryInitialState',
		array(
			'route'  => 'my-library',
			'params' => array( 'user_id' => 17 ),
		),
	) === $profile_content['output']['localized'][0],
	'Profile content must localize the exact initial route and displayed user.'
);
foreach (
	array(
		'profile_content_normal'      => '/members/test-user/library/',
		'profile_content_subpath'     => '/community/members/test-user/library/',
		'profile_content_query'       => '/community/',
		'profile_content_custom_path' => '/community/people/test-user/reading/',
		'profile_content_empty_url'   => '/',
		'profile_content_no_path'     => '/',
	) as $profile_scenario => $expected_base
) {
	$profile_result = bp_integration_run_child( $profile_scenario );
	bp_integration_assert( false !== strpos( $profile_result['output']['html'], 'data-free-library-router-base="' . $expected_base . '"' ), 'Profile mount must use the canonical provider path or its existing root fallback.' );
	bp_integration_assert( $profile_content['output']['localized'] === $profile_result['output']['localized'], 'Profile URL form must not change the initial route or principal.' );
	bp_integration_assert(
		array( 'bp_displayed_user_url', array( 'single_item_component' => 'library' ) ) === $profile_result['output']['host_calls'][1],
		'Profile URL provider must receive the Library component without home-domain concatenation.'
	);
}
$profile_url_missing = bp_integration_run_child( 'profile_content_missing_url_provider' );
bp_integration_assert( 'Error' === $profile_url_missing['output']['exception'], 'An incomplete host must not silently substitute a different profile URL provider.' );
$profile_content_missing = bp_integration_run_child( 'profile_content_missing_provider' );
bp_integration_assert( 'Error' === $profile_content_missing['output']['exception'], 'Profile content missing bp_displayed_user_id must retain partial-host failure behavior.' );

$notification_string = bp_integration_run_child( 'notification_string' );
bp_integration_assert( '<a href="https://example.test/library/8/#comment-5" title="Ada &lt;Lovelace&gt; commented on your item &quot;A &lt;Book&gt;&quot;">Ada &lt;Lovelace&gt; commented on your item &quot;A &lt;Book&gt;&quot;</a>' === $notification_string['output']['result'], 'Notification string format must retain exact escaped display text and URL.' );
$notification_array = bp_integration_run_child( 'notification_array' );
bp_integration_assert(
	array(
		'text' => 'Ada <Lovelace> commented on your item "A <Book>"',
		'link' => 'https://example.test/library/8/#comment-5',
	) === $notification_array['output']['result'],
	'Notification array format must retain raw text and link fields.'
);
$notification_review = bp_integration_run_child( 'notification_review_string' );
bp_integration_assert( false !== strpos( $notification_review['output']['result'], 'reviewed your item' ), 'Review notifications must retain their distinct legacy action text.' );
$notification_missing_comment = bp_integration_run_child( 'notification_missing_comment' );
bp_integration_assert( false === $notification_missing_comment['output']['result'] && 1 === count( $notification_missing_comment['output']['prepares'] ), 'Missing notification comment must return false after one comment query.' );
$notification_missing_item = bp_integration_run_child( 'notification_missing_item' );
bp_integration_assert( false === $notification_missing_item['output']['result'] && 2 === count( $notification_missing_item['output']['prepares'] ), 'Missing notification item must return false after comment and item queries.' );
$notification_unknown = bp_integration_run_child( 'notification_unknown_action' );
bp_integration_assert( 'other_action' === $notification_unknown['output']['result'] && array() === $notification_unknown['output']['prepares'], 'Unknown notification actions must pass through without database reads.' );
$notification_missing_display = bp_integration_run_child( 'notification_missing_display_provider' );
bp_integration_assert( 'Error' === $notification_missing_display['output']['exception'], 'Missing display-name provider must retain partial-host failure behavior.' );
$notification_display_exception = bp_integration_run_child( 'notification_display_exception' );
bp_integration_assert( 'RuntimeException' === $notification_display_exception['output']['exception'], 'Display-name provider exceptions must propagate.' );

foreach ( array( 'notification_policy_denied', 'notification_policy_nonboolean', 'notification_policy_throw', 'notification_filter_policy_denied' ) as $policy_scenario ) {
	$policy_result = bp_integration_run_child( $policy_scenario );
	bp_integration_assert( false === $policy_result['output']['result'] && array() === $policy_result['output']['host_calls'], 'Unavailable, denied or malformed current policy must suppress details before display-name and link providers.' );
	bp_integration_assert(
		array(
			array(
				'item_id'     => 8,
				'visibility'  => 'public',
				'share_token' => '',
			),
		) === $policy_result['output']['policy_calls'],
		'Notification policy must receive the complete current row without a stored grant or share credential.'
	);
}
foreach ( array( 'notification_pending_comment', 'notification_mismatched_item', 'notification_comment_read_failed', 'notification_item_read_failed' ) as $unreadable_scenario ) {
	$unreadable_result = bp_integration_run_child( $unreadable_scenario );
	bp_integration_assert( false === $unreadable_result['output']['result'] && array() === $unreadable_result['output']['policy_calls'] && array() === $unreadable_result['output']['host_calls'], 'Unproved comment/item reads must stop before policy and presentation providers.' );
}

$group_action = bp_integration_run_child( 'group_action_removed' );
bp_integration_assert( null === $group_action['output']['result'] && array( 17 ) === $group_action['output']['cleanup_calls'] && array( 'cleanup', 'cache' ) === $group_action['output']['events'], 'The void action callback must delegate the exact trusted group and discard only the operational return value.' );

$group_invalid = bp_integration_run_child( 'group_invalid' );
bp_integration_assert( null === $group_invalid['output']['result'] && array() === $group_invalid['output']['cleanup_calls'] && 0 === $group_invalid['output']['cache_calls'], 'Non-positive group IDs must no-op without calling cleanup or cache.' );
$group_empty = bp_integration_run_child( 'group_empty' );
bp_integration_assert( array( 'removed_collections' => 0 ) === $group_empty['output']['result'] && array( 'cleanup' ) === $group_empty['output']['events'], 'An empty checked cleanup must not invalidate the catalogue.' );
$group_removed = bp_integration_run_child( 'group_removed' );
bp_integration_assert( array( 'removed_collections' => 2 ) === $group_removed['output']['result'] && array( 'cleanup', 'cache' ) === $group_removed['output']['events'], 'Confirmed removal must complete the public cache once after the owner.' );
$group_failed = bp_integration_run_child( 'group_owner_failed' );
bp_integration_assert( 'group_collection_cleanup_failed' === $group_failed['output']['result']['error'] && array( 'cleanup' ) === $group_failed['output']['events'], 'Owner failure must be returned without pretending to complete cache work.' );
$group_cache_failed = bp_integration_run_child( 'group_cache_failed' );
bp_integration_assert(
	array(
		'error' => 'group_collection_cleanup_committed_cache_failed',
		'data'  => array(
			'status'            => 500,
			'cleanup_committed' => true,
		),
	) === $group_cache_failed['output']['result'] && array( 'cleanup', 'cache' ) === $group_cache_failed['output']['events'],
	'Cache failure after removal must retain explicit committed cleanup evidence.'
);
foreach ( array( $group_empty, $group_removed, $group_failed, $group_cache_failed ) as $group_case ) {
	bp_integration_assert( array( 17 ) === $group_case['output']['cleanup_calls'] && array() === $group_case['output']['wpdb']['calls'] && 0 === $group_case['output']['auth_reads'] && 0 === $group_case['output']['transaction_calls'], 'The trusted post-deletion hook must delegate the exact group without raw SQL, actor reads or transaction ownership.' );
}

bp_integration_assert( false !== preg_match( "/if\s*\(\s*function_exists\(\s*['\"]bp_is_active['\"]\s*\)\s*\)\s*\{\s*Free_Library_BP_Integration::instance\(\)/s", $plugin_source ), 'Plugin must instantiate BP integration only behind bp_is_active detection.' );
bp_integration_assert( false !== preg_match( "/if\s*\(\s*function_exists\(\s*['\"]buddypress['\"]\s*\)\s*\)\s*\{\s*buddypress\(\)\s*;\s*\}/s", $rest_source ), 'REST bootstrap must retain optional buddypress() initialization.' );
bp_integration_assert( false === strpos( $rest_source, 'Free_Library_BP_Integration::instance' ), 'REST bootstrap must not select or instantiate the BP profile integration.' );

echo "BuddyPress integration characterization passed.\n";
