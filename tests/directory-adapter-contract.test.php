<?php

declare(strict_types=1);

/**
 * Contract tests for the passive optional directory-avatar presentation seam.
 *
 * Child processes keep the BuddyPress function genuinely absent or present in
 * each scenario and make the legacy call count/order observable.
 */

function directory_adapter_assert( $condition, string $message ): void {
    if ( $condition ) {
        return;
    }

    fwrite( STDERR, "FAIL: {$message}\n" );
    exit( 1 );
}

function directory_adapter_run_child( string $scenario ): array {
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
    directory_adapter_assert( is_resource( $process ), "{$scenario}: child process should start" );
    fclose( $pipes[0] );
    $stdout = stream_get_contents( $pipes[1] );
    $stderr = stream_get_contents( $pipes[2] );
    fclose( $pipes[1] );
    fclose( $pipes[2] );
    $exit_code = proc_close( $process );
    directory_adapter_assert( 0 === $exit_code, "{$scenario}: child failed: {$stdout}{$stderr}" );
    directory_adapter_assert( '' === $stderr, "{$scenario}: child wrote stderr: {$stderr}" );
    $result = json_decode( $stdout, true );
    directory_adapter_assert( is_array( $result ), "{$scenario}: child output must be JSON" );
    directory_adapter_assert( $scenario === ( $result['scenario'] ?? '' ), "{$scenario}: child scenario must round-trip" );
    return $result;
}

if ( '--child' === ( $argv[1] ?? '' ) ) {
    $scenario = (string) ( $argv[2] ?? '' );
    $known_scenarios = array(
        'bootstrap',
        'function_absent',
        'present_nonempty',
        'present_empty',
        'present_false',
        'zero_user',
        'exception',
        'profile_modern',
        'profile_legacy',
        'profile_wp_only',
        'profile_modern_empty',
        'profile_modern_malformed',
        'profile_modern_false',
        'profile_modern_exception',
        'profile_legacy_empty',
        'profile_legacy_malformed',
        'profile_preferred_raw',
        'profile_zero_user',
    );
    if ( ! in_array( $scenario, $known_scenarios, true ) ) {
        fwrite( STDERR, "Unknown directory adapter scenario.\n" );
        exit( 2 );
    }

    define( 'ABSPATH', dirname( __DIR__ ) . DIRECTORY_SEPARATOR );
    $GLOBALS['directory_adapter'] = array(
        'calls'         => 0,
        'args'          => array(),
        'profile_calls' => array(),
    );

    $host_scenarios = array( 'present_nonempty', 'present_empty', 'present_false', 'zero_user', 'exception' );
    if ( in_array( $scenario, $host_scenarios, true ) ) {
        eval( 'function bp_core_fetch_avatar( $args ) { $GLOBALS["directory_adapter"]["calls"]++; $GLOBALS["directory_adapter"]["args"][] = $args; if ( "exception" === "' . $scenario . '" ) { throw new RuntimeException( "legacy avatar failure" ); } if ( "present_empty" === "' . $scenario . '" ) { return ""; } if ( "present_false" === "' . $scenario . '" ) { return false; } return "bp-avatar"; }' );
    }

    $profile_scenarios = array( 'profile_modern', 'profile_legacy', 'profile_wp_only', 'profile_modern_empty', 'profile_modern_malformed', 'profile_modern_false', 'profile_modern_exception', 'profile_legacy_empty', 'profile_legacy_malformed', 'profile_preferred_raw', 'profile_zero_user' );
    if ( in_array( $scenario, $profile_scenarios, true ) ) {
        if ( in_array( $scenario, array( 'profile_modern', 'profile_modern_empty', 'profile_modern_malformed', 'profile_modern_false', 'profile_modern_exception', 'profile_preferred_raw' ), true ) ) {
            $modern_return = 'profile_modern' === $scenario ? 'https://bp.example/members/42/' : ( in_array( $scenario, array( 'profile_modern_empty', 'profile_preferred_raw' ), true ) ? '' : 'not-a-url' );
            $modern_body = 'profile_modern_exception' === $scenario
                ? 'throw new RuntimeException( "modern profile failure" );'
                : ( 'profile_modern_false' === $scenario ? 'return false;' : 'return "' . $modern_return . '";' );
            eval( 'function bp_members_get_user_url( $id ) { $GLOBALS["directory_adapter"]["profile_calls"][] = array( "modern", $id ); ' . $modern_body . ' } function bp_core_get_user_domain( $id ) { $GLOBALS["directory_adapter"]["profile_calls"][] = array( "legacy", $id ); return "https://legacy.example/members/" . $id . "/"; } function get_author_posts_url( $id ) { $GLOBALS["directory_adapter"]["profile_calls"][] = array( "wordpress", $id ); return "/author/" . $id . "/"; }' );
        } elseif ( in_array( $scenario, array( 'profile_legacy', 'profile_legacy_empty', 'profile_legacy_malformed' ), true ) ) {
            $legacy_return = 'profile_legacy' === $scenario ? 'https://legacy.example/members/42/' : ( 'profile_legacy_empty' === $scenario ? '' : 'legacy-not-a-url' );
            eval( 'function bp_core_get_user_domain( $id ) { $GLOBALS["directory_adapter"]["profile_calls"][] = array( "legacy", $id ); return "' . $legacy_return . '"; } function get_author_posts_url( $id ) { $GLOBALS["directory_adapter"]["profile_calls"][] = array( "wordpress", $id ); return "/author/" . $id . "/"; }' );
        } else {
            eval( 'function get_author_posts_url( $id ) { $GLOBALS["directory_adapter"]["profile_calls"][] = array( "wordpress", $id ); return "/author/" . $id . "/"; }' );
        }
    }

    require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-directory-adapter.php';

    $fallback = ( 'function_absent' === $scenario ) ? false : ( ( 'zero_user' === $scenario ) ? 'wp-zero' : 'wp-avatar' );
    $user_id  = in_array( $scenario, array( 'zero_user', 'profile_zero_user' ), true ) ? 0 : 42;
    $result   = array();

    if ( 'bootstrap' === $scenario ) {
        $result['loaded'] = class_exists( 'Free_Library_Directory_Adapter' );
    } elseif ( 'profile_preferred_raw' === $scenario ) {
        try {
            $result['profile_value']           = Free_Library_Directory_Adapter::public_author_profile_url( $user_id );
            $result['preferred_profile_value'] = Free_Library_Directory_Adapter::preferred_profile_url( $user_id );
        } catch ( Throwable $error ) {
            $result['profile_exception'] = get_class( $error );
            $result['profile_message']    = $error->getMessage();
        }
    } elseif ( 0 === strpos( $scenario, 'profile_' ) ) {
        try {
            $result['profile_value'] = Free_Library_Directory_Adapter::public_author_profile_url( $user_id );
        } catch ( Throwable $error ) {
            $result['profile_exception'] = get_class( $error );
            $result['profile_message']    = $error->getMessage();
        }
    } elseif ( 'exception' === $scenario ) {
        try {
            $result['value'] = Free_Library_Directory_Adapter::preferred_avatar_url( $user_id, $fallback );
        } catch ( Throwable $error ) {
            $result['exception'] = get_class( $error );
            $result['message']    = $error->getMessage();
        }
    } else {
        $result['value'] = Free_Library_Directory_Adapter::preferred_avatar_url( $user_id, $fallback );
    }

    echo json_encode(
        array(
            'scenario' => $scenario,
            'result'   => $result,
            'calls'    => $GLOBALS['directory_adapter']['calls'],
            'args'     => $GLOBALS['directory_adapter']['args'],
            'profile_calls' => $GLOBALS['directory_adapter']['profile_calls'],
        ),
        JSON_THROW_ON_ERROR
    );
    exit( 0 );
}

$expected = array(
    'bootstrap' => array(
        'result' => array( 'loaded' => true ),
        'calls'  => 0,
        'args'   => array(),
    ),
    'function_absent' => array(
        'result' => array( 'value' => false ),
        'calls'  => 0,
        'args'   => array(),
    ),
    'present_nonempty' => array(
        'result' => array( 'value' => 'bp-avatar' ),
        'calls'  => 1,
        'args'   => array( array( 'item_id' => 42, 'type' => 'thumb', 'html' => false ) ),
    ),
    'present_empty' => array(
        'result' => array( 'value' => 'wp-avatar' ),
        'calls'  => 1,
        'args'   => array( array( 'item_id' => 42, 'type' => 'thumb', 'html' => false ) ),
    ),
    'present_false' => array(
        'result' => array( 'value' => 'wp-avatar' ),
        'calls'  => 1,
        'args'   => array( array( 'item_id' => 42, 'type' => 'thumb', 'html' => false ) ),
    ),
    'zero_user' => array(
        'result' => array( 'value' => 'bp-avatar' ),
        'calls'  => 1,
        'args'   => array( array( 'item_id' => 0, 'type' => 'thumb', 'html' => false ) ),
    ),
    'exception' => array(
        'result' => array( 'exception' => 'RuntimeException', 'message' => 'legacy avatar failure' ),
        'calls'  => 1,
        'args'   => array( array( 'item_id' => 42, 'type' => 'thumb', 'html' => false ) ),
    ),
    'profile_modern' => array(
        'result'        => array( 'profile_value' => 'https://bp.example/members/42/' ),
        'calls'         => 0,
        'args'          => array(),
        'profile_calls' => array( array( 'modern', 42 ) ),
    ),
    'profile_legacy' => array(
        'result'        => array( 'profile_value' => 'https://legacy.example/members/42/' ),
        'calls'         => 0,
        'args'          => array(),
        'profile_calls' => array( array( 'legacy', 42 ) ),
    ),
    'profile_wp_only' => array(
        'result'        => array( 'profile_value' => '/author/42/' ),
        'calls'         => 0,
        'args'          => array(),
        'profile_calls' => array( array( 'wordpress', 42 ) ),
    ),
    'profile_modern_empty' => array(
        'result'        => array( 'profile_value' => '/author/42/' ),
        'calls'         => 0,
        'args'          => array(),
        'profile_calls' => array( array( 'modern', 42 ), array( 'wordpress', 42 ) ),
    ),
    'profile_modern_malformed' => array(
        'result'        => array( 'profile_value' => '/author/42/' ),
        'calls'         => 0,
        'args'          => array(),
        'profile_calls' => array( array( 'modern', 42 ), array( 'wordpress', 42 ) ),
    ),
    'profile_modern_false' => array(
        'result'        => array( 'profile_value' => '/author/42/' ),
        'calls'         => 0,
        'args'          => array(),
        'profile_calls' => array( array( 'modern', 42 ), array( 'wordpress', 42 ) ),
    ),
    'profile_modern_exception' => array(
        'result'        => array( 'profile_exception' => 'RuntimeException', 'profile_message' => 'modern profile failure' ),
        'calls'         => 0,
        'args'          => array(),
        'profile_calls' => array( array( 'modern', 42 ) ),
    ),
    'profile_legacy_empty' => array(
        'result'        => array( 'profile_value' => '/author/42/' ),
        'calls'         => 0,
        'args'          => array(),
        'profile_calls' => array( array( 'legacy', 42 ), array( 'wordpress', 42 ) ),
    ),
    'profile_legacy_malformed' => array(
        'result'        => array( 'profile_value' => '/author/42/' ),
        'calls'         => 0,
        'args'          => array(),
        'profile_calls' => array( array( 'legacy', 42 ), array( 'wordpress', 42 ) ),
    ),
    'profile_preferred_raw' => array(
        'result'        => array( 'profile_value' => '/author/42/', 'preferred_profile_value' => '' ),
        'calls'         => 0,
        'args'          => array(),
        'profile_calls' => array( array( 'modern', 42 ), array( 'wordpress', 42 ), array( 'modern', 42 ) ),
    ),
    'profile_zero_user' => array(
        'result'        => array( 'profile_value' => '/author/0/' ),
        'calls'         => 0,
        'args'          => array(),
        'profile_calls' => array( array( 'wordpress', 0 ) ),
    ),
);

foreach ( $expected as $scenario => $contract ) {
    $actual = directory_adapter_run_child( $scenario );
    directory_adapter_assert( $contract['result'] === ( $actual['result'] ?? null ), "{$scenario}: result shape or value changed" );
    directory_adapter_assert( $contract['calls'] === ( $actual['calls'] ?? null ), "{$scenario}: host call count changed" );
    directory_adapter_assert( $contract['args'] === ( $actual['args'] ?? null ), "{$scenario}: host arguments or key order changed" );
    if ( array_key_exists( 'profile_calls', $contract ) ) {
        directory_adapter_assert( $contract['profile_calls'] === ( $actual['profile_calls'] ?? null ), "{$scenario}: profile host call order/count changed" );
    }
}

function directory_adapter_source( string $relative_path ): string {
    $path = dirname( __DIR__ ) . '/' . $relative_path;
    directory_adapter_assert( is_file( $path ), "Expected source file: {$relative_path}" );
    $source = file_get_contents( $path );
    directory_adapter_assert( false !== $source, "Expected readable source file: {$relative_path}" );
    return $source;
}

function directory_adapter_segment( string $source, string $start, string $end ): string {
    $start_position = strpos( $source, $start );
    directory_adapter_assert( false !== $start_position, "Expected source marker: {$start}" );
    $end_position = strpos( $source, $end, $start_position + strlen( $start ) );
    directory_adapter_assert( false !== $end_position, "Expected source boundary: {$end}" );
    return substr( $source, $start_position, $end_position - $start_position );
}

$adapter_source      = directory_adapter_source( 'free-library/includes/core/class-free-library-directory-adapter.php' );
$bootstrap_source    = directory_adapter_source( 'free-library/free-library.php' );
$helper_source       = directory_adapter_source( 'free-library/includes/free-library-helpers.php' );
$comments_source     = directory_adapter_source( 'free-library/includes/rest-api/class-free-library-rest-comments-controller.php' );
$comment_read_source = directory_adapter_source( 'free-library/includes/services/class-free-library-comment-read-service.php' );
$digest_source       = directory_adapter_source( 'free-library/includes/rest-api/class-free-library-rest-digest-controller.php' );
$read_source         = directory_adapter_source( 'free-library/includes/services/class-free-library-item-read-service.php' );
$authors_source      = directory_adapter_source( 'free-library/includes/rest-api/class-free-library-rest-authors-controller.php' );

directory_adapter_assert( false !== strpos( $adapter_source, 'final class Free_Library_Directory_Adapter' ), 'Directory adapter must remain final.' );
directory_adapter_assert( 1 === substr_count( $adapter_source, 'public static function preferred_avatar_url(' ), 'Directory adapter must expose one public avatar method.' );
directory_adapter_assert( 1 === substr_count( $adapter_source, 'bp_core_fetch_avatar(' ), 'Adapter must contain exactly one optional host call.' );
directory_adapter_assert( 1 === substr_count( $adapter_source, 'public static function preferred_profile_url(' ), 'Directory adapter must preserve one legacy profile method.' );
directory_adapter_assert( 1 === substr_count( $adapter_source, 'public static function public_author_profile_url(' ), 'Directory adapter must expose one validated public-author profile method.' );
directory_adapter_assert( 2 === substr_count( $adapter_source, 'bp_members_get_user_url(' ), 'Adapter must contain one modern profile host call per profile method.' );
directory_adapter_assert( 2 === substr_count( $adapter_source, 'bp_core_get_user_domain(' ), 'Adapter must contain one legacy profile host call per profile method.' );
directory_adapter_assert( 2 === substr_count( $adapter_source, 'get_author_posts_url(' ), 'Adapter must contain one WordPress profile fallback call per profile method.' );
directory_adapter_assert( false !== strpos( $bootstrap_source, 'class-free-library-directory-adapter.php' ), 'Production bootstrap must load the directory adapter.' );
directory_adapter_assert( strpos( $bootstrap_source, 'class-free-library-directory-adapter.php' ) < strpos( $bootstrap_source, 'includes/free-library-helpers.php' ), 'Production bootstrap must load the adapter before helpers.' );
directory_adapter_assert( false !== strpos( $comment_read_source, 'class-free-library-directory-adapter.php' ), 'Direct comment-reader loads must require the directory adapter.' );
directory_adapter_assert( false === strpos( $helper_source, 'class-free-library-directory-adapter.php' ), 'The converted helper facade must retire its unused directory dependency.' );
foreach ( array( 'function __construct(', 'get_option(', 'update_option(', 'add_option(', 'delete_option(', 'add_action(', 'add_filter(', 'get_userdata(', 'get_current_user_id(', 'is_user_logged_in(', 'wp_cache', 'catch (' ) as $forbidden ) {
    directory_adapter_assert( false === stripos( $adapter_source, $forbidden ), "Adapter must not contain {$forbidden}." );
}

$comment_read_segment      = directory_adapter_segment( $comment_read_source, 'private static function format_row(', 'private static function projectable_rows(' );
$comment_tree_segment      = directory_adapter_segment( $comment_read_source, 'private static function format_tree(', 'private static function single_failure(' );
$single_comment_segment    = directory_adapter_segment( $comment_read_source, 'public static function format_one(', 'private static function format_row(' );
$digest_controller_segment = directory_adapter_segment( $digest_source, 'private function prepare_item_for_digest(', 'public function check_read_permissions(' );
$submitter_segment         = directory_adapter_segment( $read_source, 'private function format_public_submitter(', 'private function prepare_public_item_response(' );

foreach ( array( $comment_read_segment, $digest_controller_segment, $submitter_segment ) as $selected_segment ) {
    directory_adapter_assert( 1 === substr_count( $selected_segment, 'Free_Library_Directory_Adapter::preferred_avatar_url(' ), 'Each selected fallback site must delegate exactly once.' );
    directory_adapter_assert( false === strpos( $selected_segment, 'bp_core_fetch_avatar(' ), 'Selected fallback sites must not call BuddyPress directly.' );
}
directory_adapter_assert( 0 === substr_count( $comment_tree_segment, 'preferred_avatar_url(' ) && 0 === substr_count( $single_comment_segment, 'preferred_avatar_url(' ), 'Both comment projections share the one fallback site.' );
directory_adapter_assert( 0 === substr_count( $helper_source, 'Free_Library_Directory_Adapter::preferred_avatar_url(' ) && 0 === substr_count( $helper_source, 'function free_library_get_comments_for_item(' ), 'The converted facade must retire its old comment projection.' );
directory_adapter_assert( 1 === substr_count( $comment_read_source, 'Free_Library_Directory_Adapter::preferred_avatar_url(' ), 'The comment reader must keep exactly one shared fallback site.' );
directory_adapter_assert( 0 === substr_count( $comments_source, 'Free_Library_Directory_Adapter::preferred_avatar_url(' ) && 0 === substr_count( $comments_source, 'private function get_comment_data(' ), 'The comments controller must retire its old singular projection.' );
directory_adapter_assert( 1 === substr_count( $digest_source, 'Free_Library_Directory_Adapter::preferred_avatar_url(' ), 'Digest controller must migrate exactly one selected site.' );
directory_adapter_assert( 1 === substr_count( $read_source, 'Free_Library_Directory_Adapter::preferred_avatar_url(' ), 'Item reader must migrate exactly one selected site.' );
directory_adapter_assert( 1 === substr_count( $submitter_segment, 'Free_Library_Directory_Adapter::preferred_profile_url(' ), 'Public submitter must migrate exactly one profile fallback site.' );
directory_adapter_assert( 1 === substr_count( $authors_source, 'Free_Library_Directory_Adapter::public_author_profile_url(' ), 'Public author REST projection must migrate exactly one profile fallback site.' );
directory_adapter_assert( 0 === substr_count( $authors_source, 'bp_members_get_user_url(' ), 'Author REST controller must not retain direct modern profile host calls.' );
directory_adapter_assert( 0 === substr_count( $authors_source, 'bp_core_get_user_domain(' ), 'Author REST controller must not retain direct legacy profile host calls.' );
directory_adapter_assert( 0 === substr_count( $authors_source, 'get_author_posts_url(' ), 'Author REST controller must not retain direct WordPress profile fallback calls.' );
directory_adapter_assert( 0 === substr_count( $read_source, 'bp_members_get_user_url(' ), 'Item reader must not retain a direct modern profile host call.' );
directory_adapter_assert( 0 === substr_count( $read_source, 'bp_core_get_user_domain(' ), 'Item reader must not retain a direct legacy profile host call.' );
directory_adapter_assert( 0 === substr_count( $read_source, 'get_author_posts_url(' ), 'Item reader must not retain a direct WordPress profile fallback call.' );

/**
 * Compare PHP call order while preserving literal values and operators.
 *
 * @param string $source Source fragment or expected call.
 * @return string
 */
function directory_adapter_compact_php( string $source ): string {
	$compact = '';
	foreach ( token_get_all( '<?php ' . $source ) as $token ) {
		if ( is_array( $token ) ) {
			if ( in_array( $token[0], array( T_OPEN_TAG, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
				continue;
			}
			$compact .= $token[1];
		} else {
			$compact .= $token;
		}
	}
	return $compact;
}

$ordering_cases = array(
    array( $comment_read_segment, 'get_userdata($comment[\'user_id\'])', 'get_avatar_url($comment[\'user_id\'])', 'author_avatar_url' ),
    array( $digest_controller_segment, 'get_userdata( $item->author_id )', 'get_avatar_url( $user->ID )', "'avatar_url' => " . '$avatar' ),
    array( $submitter_segment, 'get_userdata( $user_id )', 'get_avatar_url( $user_id )', "'avatar_url'" ),
);
foreach ( $ordering_cases as $case ) {
	$source           = directory_adapter_compact_php( $case[0] );
	$user_position    = strpos( $source, directory_adapter_compact_php( $case[1] ) );
	$avatar_position  = strpos( $source, directory_adapter_compact_php( $case[2] ) );
	$adapter_position = strpos( $source, directory_adapter_compact_php( 'Free_Library_Directory_Adapter::preferred_avatar_url(' ) );
    directory_adapter_assert( false !== $user_position && false !== $avatar_position && false !== $adapter_position && $user_position < $avatar_position && $avatar_position < $adapter_position, 'Selected sites must retain user lookup, WordPress avatar lookup, then directory override ordering.' );
	directory_adapter_assert( false !== strpos( $source, directory_adapter_compact_php( $case[3] ) ), 'Selected site output must retain its avatar field.' );
}
$submitter_avatar_position  = strpos( $submitter_segment, 'Free_Library_Directory_Adapter::preferred_avatar_url(' );
$submitter_profile_position = strpos( $submitter_segment, 'Free_Library_Directory_Adapter::preferred_profile_url(' );
directory_adapter_assert( false !== $submitter_avatar_position && false !== $submitter_profile_position && $submitter_avatar_position < $submitter_profile_position, 'Public submitter must retain avatar resolution before profile URL resolution.' );
directory_adapter_assert( false !== strpos( $submitter_segment, "'profile_url' =>" ), 'Public submitter output must retain its profile URL field.' );
directory_adapter_assert( 0 === substr_count( $read_source, 'bp_core_fetch_avatar(' ), 'Item reader must not retain a direct BuddyPress avatar call.' );
directory_adapter_assert( false !== strpos( $read_source, 'Free_Library_Creator_Presentation_Adapter::full_avatar_url(' ), 'format_author() must delegate full creator avatars to the creator-presentation adapter.' );
directory_adapter_assert( false !== strpos( $read_source, 'Free_Library_Creator_Presentation_Adapter::thumbnail_avatar_url(' ), 'Editor author preparation must delegate thumbnail creator avatars to the creator-presentation adapter.' );

fwrite( STDOUT, "Directory adapter contract tests passed.\n" );
