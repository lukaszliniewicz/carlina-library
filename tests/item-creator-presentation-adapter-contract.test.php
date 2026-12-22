<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Standalone contract fixture with a private error double.

declare(strict_types=1);

/**
 * Contract tests for the passive BuddyPress creator-presentation adapter and
 * the item-read service's legacy format_author() seam.
 *
 * The child-process cases make optional BuddyPress functions genuinely absent
 * or present and keep provider results, exceptions, call arguments, and call
 * order observable without loading the production host.
 */

function creator_presentation_assert( $condition, string $message ): void {
    if ( $condition ) {
        return;
    }

    fwrite( STDERR, "FAIL: {$message}\n" );
    exit( 1 );
}

function creator_presentation_run_child( string $scenario ): array {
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
    creator_presentation_assert( is_resource( $process ), "{$scenario}: child should start" );
    fclose( $pipes[0] );
    $stdout = stream_get_contents( $pipes[1] );
    $stderr = stream_get_contents( $pipes[2] );
    fclose( $pipes[1] );
    fclose( $pipes[2] );
    $exit_code = proc_close( $process );
    creator_presentation_assert( 0 === $exit_code, "{$scenario}: child failed: {$stdout}{$stderr}" );
    creator_presentation_assert( '' === $stderr, "{$scenario}: child wrote stderr: {$stderr}" );
    $result = json_decode( $stdout, true );
    creator_presentation_assert( is_array( $result ), "{$scenario}: child output must be JSON" );
    creator_presentation_assert( ( $result['scenario'] ?? '' ) === $scenario, "{$scenario}: scenario must round-trip" );
    return $result;
}

if ( '--child' === ( $argv[1] ?? '' ) ) {
    $scenario = (string) ( $argv[2] ?? '' );
    $known_scenarios = array(
        'adapter_absent',
        'adapter_inactive',
        'adapter_getter_absent',
        'adapter_field',
        'adapter_empty',
        'adapter_false',
        'adapter_zero',
        'adapter_null',
        'adapter_malformed',
        'adapter_exception',
        'adapter_avatar_absent',
        'adapter_avatar',
        'adapter_avatar_empty',
        'adapter_avatar_false',
        'adapter_avatar_null',
        'adapter_avatar_malformed',
        'adapter_avatar_exception',
        'adapter_thumbnail_absent',
        'adapter_thumbnail',
        'adapter_thumbnail_empty',
        'adapter_thumbnail_false',
        'adapter_thumbnail_null',
        'adapter_thumbnail_malformed',
        'adapter_thumbnail_exception',
        'formatter_custom_stored',
        'formatter_custom_attachment',
		'formatter_custom_managed',
		'formatter_override_managed',
		'formatter_protected_managed',
		'formatter_network_managed_ignored',
        'formatter_network_profile',
        'formatter_network_fallback',
        'formatter_network_inactive',
        'formatter_network_getter_absent',
        'formatter_network_empty',
        'formatter_network_false',
        'formatter_network_zero',
        'formatter_network_null',
        'formatter_network_malformed',
        'formatter_network_avatar_absent',
        'formatter_network_avatar_empty',
        'formatter_network_avatar_false',
        'formatter_network_avatar_null',
        'formatter_network_avatar_malformed',
		'formatter_network_avatar_credentials',
        'formatter_override',
        'formatter_invalid_id',
        'formatter_public',
        'formatter_editor',
        'formatter_profile_exception',
        'formatter_avatar_exception',
    );

	$biography_scenarios = array(
		'formatter_bio_integer',
		'formatter_bio_true',
		'formatter_bio_empty_array',
		'formatter_bio_object',
		'formatter_bio_error',
		'formatter_bio_stringable',
		'formatter_bio_wp_array',
		'formatter_bio_wp_object',
		'formatter_bio_wp_empty_array',
		'formatter_bio_wp_exception',
	);

	$known_scenarios = array_merge( $known_scenarios, $biography_scenarios );
    if ( ! in_array( $scenario, $known_scenarios, true ) ) {
        fwrite( STDERR, "Unknown creator-presentation scenario.\n" );
        exit( 2 );
    }

    define( 'ABSPATH', dirname( __DIR__ ) . DIRECTORY_SEPARATOR );
    $GLOBALS['creator_presentation_test'] = array(
		'scenario'      => $scenario,
        'events'        => array(),
        'profile_args'  => array(),
        'avatar_args'   => array(),
        'option_reads'  => 0,
        'editor'        => 'formatter_editor' === $scenario,
        'profile_value' => 'bp-profile-bio',
        'avatar_value'  => 'https://bp.example/avatar-full.jpg',
        'field_name'    => 'Bio',
    );

	/**
	 * Unit-only parser shim for admitted avatar strings.
	 *
	 * @param string $url Provider URL.
	 * @return array|false Parsed components.
	 */
	function wp_parse_url( $url ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Isolated unit substitute for the WordPress parser.
		return parse_url( $url );
	}

	// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed -- Standalone fixture keeps its private dependencies local.
	/** Finite WordPress error fixture; provider error details stay private. */
	class Creator_Presentation_Test_Error {
		/**
		 * Capture only the native error fields consumed by this fixture.
		 *
		 * @param mixed $code Error code.
		 * @param mixed $message Error message.
		 * @param mixed $data Error data.
		 */
		public function __construct( public $code, public $message, public $data ) {}
		/**
		 * Read the captured native error code.
		 *
		 * @return mixed Error code.
		 */
		public function get_error_code() {
			return $this->code;
		}
		/**
		 * Read the captured native error message.
		 *
		 * @return mixed Error message.
		 */
		public function get_error_message() {
			return $this->message;
		}
		/**
		 * Read the captured native error data.
		 *
		 * @return mixed Error data.
		 */
		public function get_error_data() {
			return $this->data;
		}
	}
	// phpcs:enable Universal.Files.SeparateFunctionsFromOO.Mixed
	class_alias( Creator_Presentation_Test_Error::class, 'WP_Error' );
	/**
	 * Match the finite native error surface.
	 *
	 * @param mixed $value Returned value.
	 * @return bool Whether the value is a native error.
	 */
	function is_wp_error( $value ): bool {
		return $value instanceof WP_Error;
	}
	/**
	 * Keep finite error text unchanged in this standalone fixture.
	 *
	 * @param string $value Native message.
	 * @param mixed  $domain Unused domain.
	 * @return string Unchanged message.
	 */
	function __( $value, $domain = null ): string {
		unset( $domain );
		return $value;
	}

	$GLOBALS['creator_presentation_test']['wp_value'] = 'WP description';
	$biography_values                                 = array(
		'formatter_bio_integer'     => 7,
		'formatter_bio_true'        => true,
		'formatter_bio_empty_array' => array(),
		'formatter_bio_object'      => new stdClass(),
		'formatter_bio_error'       => new WP_Error(
			'private_provider_code',
			'private provider canary',
			array(
				'status'  => 418,
				'private' => true,
			)
		),
		'formatter_bio_stringable'  => new class() {
			/**
			 * Prove admission never casts the provider object.
			 *
			 * @return never
			 * @throws RuntimeException If conversion is attempted.
			 */
			public function __toString(): string {
				throw new RuntimeException( 'Biography object must not be cast.' );
			}
		},
	);
	if ( array_key_exists( $scenario, $biography_values ) ) {
		$GLOBALS['creator_presentation_test']['profile_value'] = $biography_values[ $scenario ];
	}
	if ( 0 === strpos( $scenario, 'formatter_bio_wp_' ) ) {
		$GLOBALS['creator_presentation_test']['profile_value'] = array();
		$GLOBALS['creator_presentation_test']['wp_value']      = match ( $scenario ) {
			'formatter_bio_wp_array' => array( 'private' => true ),
			'formatter_bio_wp_object' => new stdClass(),
			default => array(),
		};
	}
    function sanitize_key( $value ) {
        return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) );
    }

    function creator_presentation_event( string $event ): void {
        $GLOBALS['creator_presentation_test']['events'][] = $event;
    }

    function get_option( $name, $default = false ) {
        unset( $default );
        creator_presentation_event( 'option' );
        $GLOBALS['creator_presentation_test']['option_reads']++;
        if ( 'free_library_bp_bio_field_name' === $name ) {
            return $GLOBALS['creator_presentation_test']['field_name'];
        }
        return false;
    }

    function get_the_author_meta( $field, $user_id ) {
        unset( $field, $user_id );
        creator_presentation_event( 'wp_description' );
		if ( 'formatter_bio_wp_exception' === $GLOBALS['creator_presentation_test']['scenario'] ) {
			throw new RuntimeException( 'WP description provider failure' );
		}
		return $GLOBALS['creator_presentation_test']['wp_value'];
    }

    function free_library_get_author_permalink( $slug ) {
        return 'permalink:' . (string) $slug;
    }

    function wpautop( $value ) {
        creator_presentation_event( 'wpautop' );
        return 'autop:' . ( is_scalar( $value ) || null === $value ? (string) $value : 'array' );
    }

    function wp_kses_post( $value ) {
        creator_presentation_event( 'wp_kses_post' );
        return is_array( $value ) ? 'kses:array' : 'kses:' . (string) $value;
    }

    function esc_attr( $value ) {
        return 'escaped:' . (string) $value;
    }

    function wp_get_attachment_image_url( $attachment_id, $size ) {
        creator_presentation_event( 'attachment' );
        if ( 'medium' !== $size || 11 !== (int) $attachment_id ) {
            return false;
        }
        return 'attachment-medium:' . (string) $attachment_id;
    }

    function free_library_is_editor_or_admin() {
        return (bool) $GLOBALS['creator_presentation_test']['editor'];
    }

	/**
	 * Observe managed URL precedence and protected-path refusal.
	 *
	 * @param string $value Stored reference.
	 * @return string Finite synthetic URL.
	 */
	function free_library_get_local_file_url( $value ): string {
		creator_presentation_event( 'managed_photo' );
		return 'private://photo' === $value ? '' : 'managed-url:' . (string) $value;
	}

    $profile_host_scenarios = array(
        'adapter_inactive',
        'adapter_getter_absent',
        'adapter_field',
        'adapter_empty',
        'adapter_false',
        'adapter_zero',
        'adapter_null',
        'adapter_malformed',
        'adapter_exception',
        'formatter_network_profile',
        'formatter_network_inactive',
        'formatter_network_getter_absent',
        'formatter_network_empty',
        'formatter_network_false',
        'formatter_network_zero',
        'formatter_network_null',
        'formatter_network_malformed',
        'formatter_profile_exception',
    );
    $profile_active_scenarios = array(
        'adapter_getter_absent',
        'adapter_field',
        'adapter_empty',
        'adapter_false',
        'adapter_zero',
        'adapter_null',
        'adapter_malformed',
        'adapter_exception',
        'formatter_network_profile',
        'formatter_network_empty',
        'formatter_network_false',
        'formatter_network_zero',
        'formatter_network_null',
        'formatter_network_malformed',
        'formatter_profile_exception',
    );

	$profile_host_scenarios   = array_merge( $profile_host_scenarios, $biography_scenarios );
	$profile_active_scenarios = array_merge( $profile_active_scenarios, $biography_scenarios );
    $profile_absent_scenarios = array( 'adapter_absent', 'adapter_inactive', 'formatter_network_fallback', 'formatter_network_avatar_absent', 'formatter_network_avatar_empty', 'formatter_network_avatar_false', 'formatter_network_avatar_null', 'formatter_network_avatar_malformed', 'formatter_network_avatar_credentials', 'formatter_avatar_exception' );

    if ( in_array( $scenario, $profile_host_scenarios, true ) ) {
        eval( 'function bp_is_active( $component ) { creator_presentation_event( "bp_is_active" ); return "xprofile" === $component && ' . ( in_array( $scenario, $profile_active_scenarios, true ) ? 'true' : 'false' ) . '; }' );
    }
    if ( in_array( $scenario, $profile_active_scenarios, true ) ) {
        if ( 'adapter_getter_absent' !== $scenario ) {
            eval( 'function bp_get_profile_field_data( $args ) { creator_presentation_event( "profile" ); $GLOBALS["creator_presentation_test"]["profile_args"][] = $args; if ( "adapter_exception" === "' . $scenario . '" || "formatter_profile_exception" === "' . $scenario . '" ) { throw new RuntimeException( "profile provider failure" ); } if ( "adapter_empty" === "' . $scenario . '" || "formatter_network_empty" === "' . $scenario . '" ) { return ""; } if ( "adapter_false" === "' . $scenario . '" || "formatter_network_false" === "' . $scenario . '" ) { return false; } if ( "adapter_zero" === "' . $scenario . '" || "formatter_network_zero" === "' . $scenario . '" ) { return 0; } if ( "adapter_null" === "' . $scenario . '" || "formatter_network_null" === "' . $scenario . '" ) { return null; } if ( "adapter_malformed" === "' . $scenario . '" || "formatter_network_malformed" === "' . $scenario . '" ) { return array( "unexpected" => true ); } return $GLOBALS["creator_presentation_test"]["profile_value"]; }' );
        }
        require_once __DIR__ . '/fixtures/buddypress-profile-visibility.php';
        bp_visibility_fixture_reset( 'Bio' );
    }

    $avatar_scenarios = array(
        'adapter_avatar',
        'adapter_avatar_empty',
        'adapter_avatar_false',
        'adapter_avatar_null',
        'adapter_avatar_malformed',
        'adapter_avatar_exception',
        'adapter_thumbnail',
        'adapter_thumbnail_empty',
        'adapter_thumbnail_false',
        'adapter_thumbnail_null',
        'adapter_thumbnail_malformed',
        'adapter_thumbnail_exception',
        'formatter_network_profile',
        'formatter_network_avatar_empty',
        'formatter_network_avatar_false',
        'formatter_network_avatar_null',
        'formatter_network_avatar_malformed',
		'formatter_network_avatar_credentials',
        'formatter_avatar_exception',
    );

	$avatar_scenarios = array_merge( $avatar_scenarios, $biography_scenarios );
    if ( in_array( $scenario, $avatar_scenarios, true ) ) {
        eval( 'function bp_core_fetch_avatar( $args ) { creator_presentation_event( "avatar" ); $GLOBALS["creator_presentation_test"]["avatar_args"][] = $args; if ( "adapter_avatar_exception" === "' . $scenario . '" || "adapter_thumbnail_exception" === "' . $scenario . '" || "formatter_avatar_exception" === "' . $scenario . '" ) { throw new RuntimeException( "avatar provider failure" ); } if ( "adapter_avatar_empty" === "' . $scenario . '" || "adapter_thumbnail_empty" === "' . $scenario . '" || "formatter_network_avatar_empty" === "' . $scenario . '" ) { return ""; } if ( "adapter_avatar_false" === "' . $scenario . '" || "adapter_thumbnail_false" === "' . $scenario . '" || "formatter_network_avatar_false" === "' . $scenario . '" ) { return false; } if ( "adapter_avatar_null" === "' . $scenario . '" || "adapter_thumbnail_null" === "' . $scenario . '" || "formatter_network_avatar_null" === "' . $scenario . '" ) { return null; } if ( "adapter_avatar_malformed" === "' . $scenario . '" || "adapter_thumbnail_malformed" === "' . $scenario . '" || "formatter_network_avatar_malformed" === "' . $scenario . '" ) { return array( "unexpected" => true ); } if ( "formatter_network_avatar_credentials" === "' . $scenario . '" ) { return "https://0:secret@bp.example/avatar-full.jpg"; } return $GLOBALS["creator_presentation_test"]["avatar_value"]; }' );
    }

    require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-creator-presentation-adapter.php';
    $result = array( 'scenario' => $scenario );

    $adapter_scenario = 0 === strpos( $scenario, 'adapter_' );
    if ( $adapter_scenario ) {
        try {
            if ( 0 === strpos( $scenario, 'adapter_thumbnail' ) ) {
                $result['value'] = Free_Library_Creator_Presentation_Adapter::thumbnail_avatar_url( 42 );
            } elseif ( 0 === strpos( $scenario, 'adapter_avatar' ) ) {
                $result['value'] = Free_Library_Creator_Presentation_Adapter::full_avatar_url( 42 );
            } else {
                $result['provider_available'] = Free_Library_Creator_Presentation_Adapter::profile_field_provider_available();
                $result['value'] = $result['provider_available']
                    ? Free_Library_Creator_Presentation_Adapter::profile_field_value( 42, 'Bio' )
                    : '';
            }
        } catch ( Throwable $error ) {
            $result['exception'] = get_class( $error );
            $result['message'] = $error->getMessage();
        }
    } else {
        require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-read-service.php';
		$auth = array(
			'id'              => 9,
			'slug'            => 'creator-nine',
			'name'            => 'Creator Nine',
			'display_name'    => 'Creator Display',
			'entity_type'     => 'person',
			'bio'             => '<b>stored bio</b>',
			'author_type'     => 'network',
			'network_user_id' => 42,
			'photo_gdrive_id' => '',
			'photo_id'        => 0,
			'override_bio'    => false,
			'override_photo'  => false,
			'role'            => 'author',
			'is_editor'       => false,
			'date_created'    => '2026-10-25 00:00:00',
			'private_note'    => 'do-not-publish',
		);
        if ( in_array( $scenario, array( 'formatter_custom_stored', 'formatter_custom_attachment' ), true ) ) {
            $auth['author_type'] = 'custom';
            $auth['network_user_id'] = 0;
            $auth['photo_gdrive_id'] = 'formatter_custom_stored' === $scenario ? 'drive-123' : '';
            $auth['photo_id'] = 'formatter_custom_attachment' === $scenario ? 11 : 0;
        }
        if ( 'formatter_override' === $scenario ) {
            $auth['override_bio'] = true;
            $auth['override_photo'] = true;
            $auth['bio'] = 'override <i>bio</i>';
            $auth['photo_gdrive_id'] = 'override-drive';
        }
		if ( in_array( $scenario, array( 'formatter_custom_managed', 'formatter_override_managed', 'formatter_protected_managed', 'formatter_network_managed_ignored' ), true ) ) {
			$auth['author_type']     = 'formatter_override_managed' === $scenario || 'formatter_network_managed_ignored' === $scenario ? 'network' : 'custom';
			$auth['override_bio']    = true;
			$auth['override_photo']  = 'formatter_override_managed' === $scenario;
			$auth['photo_path']      = 'formatter_protected_managed' === $scenario ? 'private://photo' : 'authors/managed photo.jpg';
			$auth['photo_gdrive_id'] = 'retained-drive';
			$auth['photo_id']        = 11;
		}
        if ( 'formatter_invalid_id' === $scenario ) {
            $auth['network_user_id'] = 0;
        }
        if ( 'formatter_public' === $scenario ) {
            $auth['author_type'] = 'custom';
            $auth['network_user_id'] = 0;
            $auth['photo_id'] = 11;
        }
        if ( 'formatter_editor' === $scenario ) {
            $auth['author_type'] = 'custom';
            $auth['network_user_id'] = 0;
            $auth['photo_id'] = 11;
        }

        $method = new ReflectionMethod( 'Free_Library_Item_Read_Service', 'format_author' );
        try {
			$formatted = $method->invoke( new Free_Library_Item_Read_Service(), $auth );
			if ( is_wp_error( $formatted ) ) {
				$result['error'] = array(
					'code'    => $formatted->get_error_code(),
					'message' => $formatted->get_error_message(),
					'data'    => $formatted->get_error_data(),
				);
			} else {
				$result['value'] = $formatted;
			}
        } catch ( Throwable $error ) {
            $result['exception'] = get_class( $error );
            $result['message'] = $error->getMessage();
        }
    }

    echo json_encode(
        array(
            'scenario'      => $scenario,
            'result'        => $result,
            'events'        => $GLOBALS['creator_presentation_test']['events'],
            'profile_args'  => $GLOBALS['creator_presentation_test']['profile_args'],
            'avatar_args'   => $GLOBALS['creator_presentation_test']['avatar_args'],
            'option_reads'  => $GLOBALS['creator_presentation_test']['option_reads'],
        ),
        JSON_THROW_ON_ERROR
    );
    exit( 0 );
}

$adapter_source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-creator-presentation-adapter.php' );
$service_source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-read-service.php' );
$bootstrap_source = file_get_contents( dirname( __DIR__ ) . '/free-library/free-library.php' );
$authors_source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-authors-controller.php' );
$searches_source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-searches-controller.php' );
creator_presentation_assert( false !== strpos( $adapter_source, 'class Free_Library_Creator_Presentation_Adapter' ), 'adapter class must exist' );
creator_presentation_assert( false !== strpos( $bootstrap_source, "class-free-library-creator-presentation-adapter.php" ), 'normal bootstrap must load adapter' );
creator_presentation_assert( false !== strpos( $service_source, "class-free-library-creator-presentation-adapter.php" ), 'item-read direct load must load adapter' );
creator_presentation_assert( false !== strpos( $authors_source, "class-free-library-creator-presentation-adapter.php" ), 'author-controller direct load must load adapter' );
creator_presentation_assert( false !== strpos( $searches_source, "class-free-library-creator-presentation-adapter.php" ), 'search-controller direct load must load adapter' );
$format_start = strpos( $service_source, 'private function format_author' );
$format_end = strpos( $service_source, 'private function format_public_submitter', $format_start );
creator_presentation_assert( false !== $format_start && false !== $format_end && $format_end > $format_start, 'format_author source boundary must be present and nonempty' );
$format_source = substr( $service_source, $format_start, $format_end - $format_start );
$edit_start = strpos( $service_source, 'public function get_item_for_edit' );
$edit_end = strpos( $service_source, 'private function project_editable_media', $edit_start );
creator_presentation_assert( false !== $edit_start && false !== $edit_end && $edit_end > $edit_start, 'item edit source boundary must be present and nonempty' );
$edit_source = false === $edit_start || false === $edit_end
    ? ''
    : substr( $service_source, $edit_start, $edit_end - $edit_start );
foreach ( array( 'bp_is_active', 'bp_get_profile_field_data', 'bp_core_fetch_avatar' ) as $forbidden_call ) {
    creator_presentation_assert( ! preg_match( '/\\b' . preg_quote( $forbidden_call, '/' ) . '\\s*\\(/', $format_source ), "format_author must delegate {$forbidden_call}" );
}
foreach ( array( 'get_option', 'get_the_author_meta', 'wp_kses_post', 'wpautop', 'add_action', 'update_option', 'wpdb' ) as $forbidden_adapter_call ) {
    creator_presentation_assert( ! preg_match( '/\\b' . preg_quote( $forbidden_adapter_call, '/' ) . '\\s*\\(/', $adapter_source ), "adapter must not own {$forbidden_adapter_call}" );
}
creator_presentation_assert( 1 === substr_count( $adapter_source, 'public static function thumbnail_avatar_url(' ), 'adapter must expose one raw thumbnail-avatar forwarder' );
creator_presentation_assert( 2 === substr_count( $adapter_source, 'bp_core_fetch_avatar(' ), 'adapter must own exactly one full and one thumbnail avatar provider call' );
foreach ( array( $authors_source, $searches_source, $service_source ) as $presentation_caller_source ) {
    creator_presentation_assert( ! preg_match( '/\\bbp_core_fetch_avatar\\s*\\(/', $presentation_caller_source ), 'presentation callers must not invoke the avatar provider directly' );
    creator_presentation_assert( ! preg_match( '/\\bbp_get_profile_field_data\\s*\\(/', $presentation_caller_source ), 'presentation callers must not invoke the profile provider directly' );
}
creator_presentation_assert( 1 === substr_count( $edit_source, 'Free_Library_Creator_Presentation_Adapter::thumbnail_avatar_url(' ), 'item edit preparation must delegate its one network thumbnail avatar' );
$edit_tokens = '';
foreach ( token_get_all( '<?php ' . $edit_source ) as $edit_token ) {
	if ( is_array( $edit_token ) ) {
		if ( in_array( $edit_token[0], array( T_OPEN_TAG, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
			continue;
		}
		$edit_tokens .= $edit_token[1];
	} else {
		$edit_tokens .= $edit_token;
	}
}
creator_presentation_assert( false !== strpos( $edit_tokens, "function_exists('bp_is_active')" ), 'item edit preparation must retain its existing optional-host identity gate' );
creator_presentation_assert( false !== strpos( $edit_tokens, "if('network'===\$author_details['author_type']&&!\$author_details['override_photo']&&!empty(\$author_details['network_user_avatar']))" ), 'item edit preparation must retain the non-empty network-avatar photo promotion rule' );
$edit_gate_position = strpos( $edit_tokens, "function_exists('bp_is_active')" );
$edit_user_position = strpos( $edit_tokens, 'get_userdata($author_details[\'network_user_id\'])' );
$edit_avatar_position = strpos( $edit_tokens, 'Free_Library_Creator_Presentation_Adapter::thumbnail_avatar_url(' );
creator_presentation_assert( false !== $edit_gate_position && false !== $edit_user_position && false !== $edit_avatar_position && $edit_gate_position < $edit_user_position && $edit_user_position < $edit_avatar_position, 'item edit preparation must retain gate, user lookup, then raw thumbnail-provider ordering' );

$provider_owner_contract = array(
    'bp_core_fetch_avatar' => array(
        'includes/core/class-free-library-creator-presentation-adapter.php',
        'includes/core/class-free-library-directory-adapter.php',
    ),
    'bp_get_profile_field_data' => array(
        'includes/core/class-free-library-creator-presentation-adapter.php',
    ),
    'bp_members_get_user_url' => array(
        'includes/core/class-free-library-directory-adapter.php',
    ),
    'bp_core_get_user_domain' => array(
        'includes/core/class-free-library-directory-adapter.php',
    ),
    'bp_core_get_userlink' => array(
        'includes/core/class-free-library-comment-events-adapter.php',
        'includes/core/class-free-library-item-activity-adapter.php',
    ),
);
$library_root = dirname( __DIR__ ) . '/free-library';
$php_files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $library_root, FilesystemIterator::SKIP_DOTS ) );
foreach ( $provider_owner_contract as $provider => $expected_owners ) {
    $actual_owners = array();
    foreach ( $php_files as $php_file ) {
        if ( ! $php_file->isFile() || 'php' !== strtolower( $php_file->getExtension() ) ) continue;
        $contents = file_get_contents( $php_file->getPathname() );
        creator_presentation_assert( false !== $contents, 'Library PHP source must remain readable for the optional-presentation owner ratchet' );
        if ( preg_match( '/\\b' . preg_quote( $provider, '/' ) . '\\s*\\(/', $contents ) ) {
            $actual_owners[] = str_replace( '\\', '/', substr( $php_file->getPathname(), strlen( $library_root ) + 1 ) );
        }
    }
    sort( $actual_owners );
    sort( $expected_owners );
    creator_presentation_assert( $expected_owners === $actual_owners, "{$provider} must remain confined to its reviewed passive adapter owners" );
}

$adapter_expectations = array(
    'adapter_absent'          => array( 'value' => '', 'provider_available' => false ),
    'adapter_inactive'        => array( 'value' => '', 'provider_available' => false ),
    'adapter_getter_absent'   => array( 'value' => '', 'provider_available' => false ),
    'adapter_field'           => array( 'value' => 'bp-profile-bio', 'provider_available' => true ),
    'adapter_empty'           => array( 'value' => '', 'provider_available' => true ),
    'adapter_false'           => array( 'value' => false, 'provider_available' => true ),
    'adapter_zero'            => array( 'value' => 0, 'provider_available' => true ),
    'adapter_null'            => array( 'value' => null, 'provider_available' => true ),
    'adapter_malformed'       => array( 'value' => array( 'unexpected' => true ), 'provider_available' => true ),
    'adapter_avatar_absent'   => array( 'value' => '' ),
    'adapter_avatar'          => array( 'value' => 'https://bp.example/avatar-full.jpg' ),
    'adapter_avatar_empty'    => array( 'value' => '' ),
    'adapter_avatar_false'    => array( 'value' => false ),
    'adapter_avatar_null'     => array( 'value' => null ),
    'adapter_avatar_malformed' => array( 'value' => array( 'unexpected' => true ) ),
    'adapter_thumbnail_absent'   => array( 'value' => '' ),
    'adapter_thumbnail'          => array( 'value' => 'https://bp.example/avatar-full.jpg' ),
    'adapter_thumbnail_empty'    => array( 'value' => '' ),
    'adapter_thumbnail_false'    => array( 'value' => false ),
    'adapter_thumbnail_null'     => array( 'value' => null ),
    'adapter_thumbnail_malformed' => array( 'value' => array( 'unexpected' => true ) ),
);
foreach ( $adapter_expectations as $scenario => $expectation ) {
    $child = creator_presentation_run_child( $scenario );
    creator_presentation_assert( array_key_exists( 'value', $child['result'] ), "{$scenario}: value should be returned" );
    creator_presentation_assert( $expectation['value'] === $child['result']['value'], "{$scenario}: raw result must be preserved" );
    if ( array_key_exists( 'provider_available', $expectation ) ) {
        creator_presentation_assert( ( $child['result']['provider_available'] ?? null ) === $expectation['provider_available'], "{$scenario}: provider availability must preserve the host boundary" );
    }
}
foreach ( array( 'adapter_exception', 'adapter_avatar_exception', 'adapter_thumbnail_exception' ) as $scenario ) {
    $child = creator_presentation_run_child( $scenario );
    creator_presentation_assert( 'RuntimeException' === ( $child['result']['exception'] ?? '' ), "{$scenario}: provider exception must propagate" );
}

$expected_profile_args = array( array( 'field' => 'Bio', 'user_id' => 42 ) );
$expected_avatar_args = array( array( 'item_id' => 42, 'type' => 'full', 'html' => false ) );
$child = creator_presentation_run_child( 'adapter_field' );
creator_presentation_assert( array( 'bp_is_active', 'profile' ) === $child['events'], 'profile provider call order must be exact' );
creator_presentation_assert( $expected_profile_args === $child['profile_args'], 'profile provider arguments must be exact' );
$child = creator_presentation_run_child( 'adapter_avatar' );
creator_presentation_assert( array( 'avatar' ) === $child['events'], 'avatar provider call order must be exact' );
creator_presentation_assert( $expected_avatar_args === $child['avatar_args'], 'avatar provider arguments must be exact' );
$child = creator_presentation_run_child( 'adapter_thumbnail' );
creator_presentation_assert( array( 'avatar' ) === $child['events'], 'thumbnail avatar provider call order must be exact' );
creator_presentation_assert( array( array( 'item_id' => 42, 'type' => 'thumb', 'html' => false ) ) === $child['avatar_args'], 'thumbnail avatar provider arguments must be exact' );

$formatter = array();
foreach ( array(
    'formatter_custom_stored',
    'formatter_custom_attachment',
	'formatter_custom_managed',
	'formatter_override_managed',
	'formatter_protected_managed',
	'formatter_network_managed_ignored',
    'formatter_network_profile',
    'formatter_network_fallback',
    'formatter_network_inactive',
    'formatter_network_getter_absent',
    'formatter_network_empty',
    'formatter_network_false',
    'formatter_network_zero',
    'formatter_network_null',
    'formatter_network_malformed',
    'formatter_network_avatar_absent',
    'formatter_network_avatar_empty',
    'formatter_network_avatar_false',
    'formatter_network_avatar_null',
    'formatter_network_avatar_malformed',
	'formatter_network_avatar_credentials',
    'formatter_override',
    'formatter_invalid_id',
    'formatter_public',
    'formatter_editor',
) as $scenario ) {
    $formatter[ $scenario ] = creator_presentation_run_child( $scenario );
}

creator_presentation_assert( 'autop:kses:<b>stored bio</b>' === $formatter['formatter_custom_stored']['result']['value']['bio'], 'custom stored bio formatting must remain unchanged' );
foreach ( array( 'formatter_custom_stored', 'formatter_custom_attachment', 'formatter_override' ) as $scenario ) {
	creator_presentation_assert( '' === $formatter[ $scenario ]['result']['value']['photo_url'], $scenario . ': retired image IDs do not resolve a photo' );
	creator_presentation_assert( array( 'wp_kses_post', 'wpautop' ) === $formatter[ $scenario ]['events'], $scenario . ': retired IDs do not consult attachment or avatar providers' );
}
foreach ( array( 'formatter_custom_managed', 'formatter_override_managed' ) as $scenario ) {
	creator_presentation_assert( 'managed-url:authors/managed photo.jpg' === $formatter[ $scenario ]['result']['value']['photo_url'], $scenario . ': managed photos take precedence over both legacy markers' );
	creator_presentation_assert( array( 'wp_kses_post', 'wpautop', 'managed_photo' ) === $formatter[ $scenario ]['events'], $scenario . ': managed photos do not consult an attachment or avatar provider' );
	creator_presentation_assert( ! array_key_exists( 'photo_path', $formatter[ $scenario ]['result']['value'] ), $scenario . ': public author projection keeps the storage path private' );
}
creator_presentation_assert( '' === $formatter['formatter_protected_managed']['result']['value']['photo_url'], 'protected managed author paths remain undisclosed without a legacy fallback' );
creator_presentation_assert( array( 'wp_kses_post', 'wpautop', 'managed_photo' ) === $formatter['formatter_protected_managed']['events'], 'protected paths do not consult an attachment or avatar provider' );
creator_presentation_assert( '' === $formatter['formatter_network_managed_ignored']['result']['value']['photo_url'] && ! in_array( 'managed_photo', $formatter['formatter_network_managed_ignored']['events'], true ), 'network author without a photo override retains its avatar authority' );
creator_presentation_assert( 'autop:kses:bp-profile-bio' === $formatter['formatter_network_profile']['result']['value']['bio'], 'xProfile bio must be formatted by the caller' );
creator_presentation_assert( 'https://bp.example/avatar-full.jpg' === $formatter['formatter_network_profile']['result']['value']['photo_url'], 'full avatar must be used' );
creator_presentation_assert( 'autop:kses:WP description' === $formatter['formatter_network_fallback']['result']['value']['bio'], 'WP description must remain the xProfile fallback' );
creator_presentation_assert( 0 === $formatter['formatter_network_inactive']['option_reads'] && 0 === $formatter['formatter_network_getter_absent']['option_reads'], 'inactive or partial xProfile hosts must not cause an option read' );
foreach ( array( 'formatter_network_empty', 'formatter_network_false', 'formatter_network_zero', 'formatter_network_null' ) as $scenario ) {
    creator_presentation_assert( 'autop:kses:WP description' === $formatter[ $scenario ]['result']['value']['bio'], "{$scenario}: empty-like xProfile values must use WP fallback" );
}
creator_presentation_assert( 'catalogue_unavailable' === ( $formatter['formatter_network_malformed']['result']['error']['code'] ?? '' ) && 503 === ( $formatter['formatter_network_malformed']['result']['error']['data']['status'] ?? null ), 'malformed xProfile values must stop formatting with the finite catalogue error' );

$expected_bio_error = array(
	'code'    => 'catalogue_unavailable',
	'message' => 'The catalogue is temporarily unavailable.',
	'data'    => array( 'status' => 503 ),
);
creator_presentation_assert( $expected_bio_error === $formatter['formatter_network_malformed']['result']['error'] && ! in_array( 'avatar', $formatter['formatter_network_malformed']['events'], true ), 'malformed biography stops before avatar with a finite error' );
$biography_checks = array( 'formatter_bio_integer', 'formatter_bio_true', 'formatter_bio_empty_array', 'formatter_bio_object', 'formatter_bio_error', 'formatter_bio_stringable', 'formatter_bio_wp_array', 'formatter_bio_wp_object', 'formatter_bio_wp_empty_array' );
foreach ( $biography_checks as $scenario ) {
	$child    = creator_presentation_run_child( $scenario );
	$expected = match ( $scenario ) {
		'formatter_bio_integer' => 'autop:kses:7',
		'formatter_bio_true' => 'autop:kses:1',
		'formatter_bio_empty_array' => 'autop:kses:WP description',
		'formatter_bio_wp_empty_array' => 'autop:kses:<b>stored bio</b>',
		default => null,
	};
	creator_presentation_assert( $expected_profile_args === $child['profile_args'], $scenario . ': native profile arguments remain exact' );
	if ( null === $expected ) {
		creator_presentation_assert( ( $child['result']['error'] ?? null ) === $expected_bio_error && ! in_array( 'avatar', $child['events'], true ), $scenario . ': unsupported biography returns only finite unavailable before avatar' );
		creator_presentation_assert( in_array( 'wp_description', $child['events'], true ) === ( 0 === strpos( $scenario, 'formatter_bio_wp_' ) ), $scenario . ': only empty provider cells select WordPress fallback' );
	} else {
		creator_presentation_assert( $expected === ( $child['result']['value']['bio'] ?? null ) && $expected_avatar_args === $child['avatar_args'], $scenario . ': supported/fallback biography preserves formatting and avatar work' );
	}
}
$child = creator_presentation_run_child( 'formatter_bio_wp_exception' );
creator_presentation_assert( 'RuntimeException' === ( $child['result']['exception'] ?? null ) && 'WP description provider failure' === ( $child['result']['message'] ?? null ) && ! in_array( 'avatar', $child['events'], true ), 'WordPress biography provider exception still propagates before avatar' );
creator_presentation_assert( '' === $formatter['formatter_network_avatar_absent']['result']['value']['photo_url'], 'absent avatar host must preserve empty photo fallback' );
creator_presentation_assert( '' === $formatter['formatter_network_avatar_empty']['result']['value']['photo_url'], 'empty avatar result must remain empty' );
creator_presentation_assert( false === $formatter['formatter_network_avatar_false']['result']['value']['photo_url'], 'false avatar result must remain false' );
creator_presentation_assert( null === $formatter['formatter_network_avatar_null']['result']['value']['photo_url'], 'null avatar result must remain null' );
creator_presentation_assert( '' === $formatter['formatter_network_avatar_malformed']['result']['value']['photo_url'], 'malformed avatar result must become empty at the caller' );
creator_presentation_assert( '' === $formatter['formatter_network_avatar_credentials']['result']['value']['photo_url'], 'credential-bearing avatar must become empty at the caller' );
foreach ( array( 'formatter_network_avatar_malformed', 'formatter_network_avatar_credentials', 'formatter_network_avatar_false', 'formatter_network_avatar_null' ) as $scenario ) {
	creator_presentation_assert( $formatter['formatter_network_fallback']['events'] === array_slice( $formatter[ $scenario ]['events'], 0, -1 ) && 'avatar' === end( $formatter[ $scenario ]['events'] ), "{$scenario}: returned-cell admission preserves provider order" );
	creator_presentation_assert( $expected_avatar_args === $formatter[ $scenario ]['avatar_args'], "{$scenario}: full avatar arguments remain exact" );
}
creator_presentation_assert( array( 'wp_kses_post', 'wpautop' ) === $formatter['formatter_override']['events'] && 0 === $formatter['formatter_override']['option_reads'], 'bio and photo overrides must suppress optional provider calls' );
creator_presentation_assert( 0 === $formatter['formatter_invalid_id']['option_reads'] && array() === $formatter['formatter_invalid_id']['profile_args'] && array() === $formatter['formatter_invalid_id']['avatar_args'], 'invalid network IDs must not call providers or read profile options' );

$public = $formatter['formatter_public']['result']['value'];
$public_keys = array_keys( $public );
$expected_public_keys = array( 'id', 'slug', 'name', 'display_name', 'entity_type', 'bio', 'photo_url', 'permalink', 'role', 'is_editor' );
sort( $public_keys );
sort( $expected_public_keys );
creator_presentation_assert( $expected_public_keys === $public_keys, 'public creator projection must retain exactly ten fields' );
$editor = $formatter['formatter_editor']['result']['value'];
creator_presentation_assert(
	'2026-10-25 00:00:00' === ( $editor['date_created'] ?? null )
		&& ! array_key_exists( 'private_note', $editor )
		&& array() === array_intersect( array( 'photo_id', 'photo_gdrive_id', 'og_photo_id' ), array_keys( $editor ) ),
	'editor projection retains canonical source author fields while omitting unknown fields and retired stored photo markers'
);

foreach ( array( 'formatter_profile_exception', 'formatter_avatar_exception' ) as $scenario ) {
    $child = creator_presentation_run_child( $scenario );
    creator_presentation_assert( 'RuntimeException' === ( $child['result']['exception'] ?? '' ), "{$scenario}: provider exception must propagate" );
}

creator_presentation_assert( array( 'wp_kses_post', 'wpautop', 'bp_is_active', 'option', 'profile', 'wp_kses_post', 'wpautop', 'avatar' ) === $formatter['formatter_network_profile']['events'], 'network profile and avatar order must remain exact' );
creator_presentation_assert( $expected_profile_args === $formatter['formatter_network_profile']['profile_args'], 'formatter profile arguments must remain exact' );
creator_presentation_assert( $expected_avatar_args === $formatter['formatter_network_profile']['avatar_args'], 'formatter avatar arguments must remain exact' );

echo "Creator presentation adapter contract passed (" . ( count( $adapter_expectations ) + count( $formatter ) + count( $biography_checks ) + 3 ) . " scenarios).\n";
