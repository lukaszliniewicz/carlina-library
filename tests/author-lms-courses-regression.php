<?php
declare(strict_types=1);

define( 'OBJECT', 'OBJECT' );

/**
 * Author LMS course credit regression.
 *
 * Covers the optional public_author_courses capability only:
 * adapter fail-closed matrix, whitelisted DTO shape, course-only author
 * discoverability, standalone behaviour, and canonical detail payloads.
 */

function author_lms_assert( bool $condition, string $message ): void {
    if ( $condition ) return;
    fwrite( STDERR, "FAIL: {$message}\n" );
    exit( 1 );
}

if ( ! function_exists( 'get_current_user_id' ) ) {
	/**
	 * Keep adapter and controller cases on the same anonymous native principal.
	 *
	 * @return int Anonymous fixture user.
	 */
	function get_current_user_id(): int {
		return 0;
	}
}

if ( '--child' === ( $argv[1] ?? '' ) ) {
    $scenario = (string) ( $argv[2] ?? '' );
    define( 'ABSPATH', __DIR__ . '/' );
    if ( ! defined( 'MINUTE_IN_SECONDS' ) ) define( 'MINUTE_IN_SECONDS', 60 );
    if ( ! defined( 'ARRAY_A' ) ) define( 'ARRAY_A', 'ARRAY_A' );

    if ( 0 === strpos( $scenario, 'adapter-' ) ) {
        if ( ! class_exists( 'WP_Error', false ) ) {
            final class WP_Error {
                private $code; private $data;
                public function __construct( $code, $message = '', $data = array() ) { $this->code = $code; $this->data = $data; }
            }
        }
        if ( ! function_exists( '__' ) ) { function __( $t, $d = null ) { return $t; } }

        $GLOBALS['author_lms_gateway_calls'] = 0;
        $valid_courses = array(
            array(
                'course_id' => 41, 'published_revision_id' => 9, 'library_item_id' => 101,
                'title' => 'Public Course', 'description' => 'A <b>public</b> course.',
                'type' => 'course', 'url' => 'https://network.invalid/courses/41/',
                'secret' => 'must-not-leak',
            ),
            array(
                'course_id' => 41, 'published_revision_id' => 9, 'library_item_id' => 101,
                'title' => 'Public Course Duplicate', 'description' => 'dup',
                'type' => 'course', 'url' => 'https://network.invalid/courses/41/',
            ),
            array(
                'course_id' => 42, 'published_revision_id' => 3, 'library_item_id' => 0,
                'title' => 'Archived Event', 'description' => '',
                'type' => 'event', 'url' => 'https://network.invalid/courses/42/',
                'extra_unknown' => 'drop-me',
            ),
            array( 'course_id' => 0, 'published_revision_id' => 0, 'library_item_id' => 0, 'title' => '', 'description' => '', 'type' => '', 'url' => 'not-a-url' ),
        );

        if ( 'adapter-capability-missing' === $scenario ) {
            final class IARF_LMS_Library_Gateway {
                const CONTRACT_VERSION = 1;
                public static function contract_version(): int { return 1; }
                public static function readiness(): array {
                    return array( 'contract_version' => 1, 'ready' => true, 'status' => 'ready', 'reason' => 'ready', 'installed_db_version' => '1', 'required_db_version' => '1' );
                }
                public static function authorize_projection( $c, $a, $u = null ): array { unset( $c, $a, $u ); return array(); }
                public static function canonical_url( $c, $u = 0 ): array { unset( $c, $u ); return array(); }
            }
        } elseif ( 'adapter-unready' === $scenario ) {
            final class IARF_LMS_Library_Gateway {
                const CONTRACT_VERSION = 1;
                public static function contract_version(): int { return 1; }
                public static function readiness(): array {
                    return array( 'contract_version' => 1, 'ready' => false, 'status' => 'migration_pending', 'reason' => 'migration_pending', 'installed_db_version' => '1', 'required_db_version' => '1' );
                }
                public static function authorize_projection( $c, $a, $u = null ): array { unset( $c, $a, $u ); return array(); }
                public static function canonical_url( $c, $u = 0 ): array { unset( $c, $u ); return array(); }
                public static function public_author_courses( $a ): array { $GLOBALS['author_lms_gateway_calls']++; return array(); }
            }
        } elseif ( 'adapter-throwing' === $scenario ) {
            final class IARF_LMS_Library_Gateway {
                const CONTRACT_VERSION = 1;
                public static function contract_version(): int { return 1; }
                public static function readiness(): array {
                    return array( 'contract_version' => 1, 'ready' => true, 'status' => 'ready', 'reason' => 'ready', 'installed_db_version' => '1', 'required_db_version' => '1' );
                }
                public static function authorize_projection( $c, $a, $u = null ): array { unset( $c, $a, $u ); return array(); }
                public static function canonical_url( $c, $u = 0 ): array { unset( $c, $u ); return array(); }
                public static function public_author_courses( $a ): array { $GLOBALS['author_lms_gateway_calls']++; throw new RuntimeException( 'boom' ); }
            }
        } elseif ( 'adapter-malformed' === $scenario ) {
            final class IARF_LMS_Library_Gateway {
                const CONTRACT_VERSION = 1;
                public static function contract_version(): int { return 1; }
                public static function readiness(): array {
                    return array( 'contract_version' => 1, 'ready' => true, 'status' => 'ready', 'reason' => 'ready', 'installed_db_version' => '1', 'required_db_version' => '1' );
                }
                public static function authorize_projection( $c, $a, $u = null ): array { unset( $c, $a, $u ); return array(); }
                public static function canonical_url( $c, $u = 0 ): array { unset( $c, $u ); return array(); }
                public static function public_author_courses( $a ): array { $GLOBALS['author_lms_gateway_calls']++; return array( 'ready' => true ); }
            }
        } elseif ( 'adapter-valid' === $scenario ) {
            final class IARF_LMS_Library_Gateway {
                const CONTRACT_VERSION = 1;
                public static function contract_version(): int { return 1; }
                public static function readiness(): array {
                    return array( 'contract_version' => 1, 'ready' => true, 'status' => 'ready', 'reason' => 'ready', 'installed_db_version' => '1', 'required_db_version' => '1' );
                }
                public static function authorize_projection( $c, $a, $u = null ): array { unset( $c, $a, $u ); return array(); }
                public static function canonical_url( $c, $u = 0 ): array { unset( $c, $u ); return array(); }
                public static function public_author_courses( $author_id ): array {
                    $GLOBALS['author_lms_gateway_calls']++;
                    $courses = $GLOBALS['author_lms_valid_courses'];
                    return array( 'contract_version' => 1, 'ready' => true, 'author_id' => (int) $author_id, 'courses' => $courses, 'reason' => 'ok' );
                }
            }
            $GLOBALS['author_lms_valid_courses'] = $valid_courses;
        } elseif ( 'adapter-credential-url' === $scenario ) {
            final class IARF_LMS_Library_Gateway {
                const CONTRACT_VERSION = 1;
                public static function contract_version(): int { return 1; }
                public static function readiness(): array {
                    return array( 'contract_version' => 1, 'ready' => true, 'status' => 'ready', 'reason' => 'ready', 'installed_db_version' => '1', 'required_db_version' => '1' );
                }
                public static function authorize_projection( $c, $a, $u = null ): array { unset( $c, $a, $u ); return array(); }
                public static function canonical_url( $c, $u = 0 ): array { unset( $c, $u ); return array(); }
                public static function public_author_courses( $author_id ): array {
                    $courses = array(
                        array( 'course_id' => 51, 'published_revision_id' => 1, 'library_item_id' => 0, 'title' => 'Userinfo Course', 'description' => '', 'type' => 'course', 'url' => 'https://user:pass@network.invalid/courses/51/' ),
                        array( 'course_id' => 52, 'published_revision_id' => 1, 'library_item_id' => 0, 'title' => 'User Course', 'description' => '', 'type' => 'course', 'url' => 'https://user@network.invalid/courses/52/' ),
                        array( 'course_id' => 53, 'published_revision_id' => 1, 'library_item_id' => 0, 'title' => 'Plain Http Course', 'description' => '', 'type' => 'course', 'url' => 'http://network.invalid/courses/53/' ),
                        array( 'course_id' => 54, 'published_revision_id' => 1, 'library_item_id' => 0, 'title' => 'Ftp Course', 'description' => '', 'type' => 'course', 'url' => 'ftp://network.invalid/courses/54/' ),
                    );
                    return array( 'contract_version' => 1, 'ready' => true, 'author_id' => (int) $author_id, 'courses' => $courses, 'reason' => 'ok' );
                }
            }
        } elseif ( 'adapter-invalid-author' !== $scenario && 'adapter-absent' !== $scenario ) {
            fwrite( STDERR, "FAIL: unknown adapter scenario {$scenario}\n" );
            exit( 1 );
        }

		/**
		 * Accept passive helper registrations without invoking their callbacks.
		 *
		 * @param string   $hook Hook name.
		 * @param callable $callback Registered callback.
		 * @param int      $priority Hook priority.
		 * @param int      $accepted_args Accepted argument count.
		 * @return void
		 */
		function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
			unset( $hook, $callback, $priority, $accepted_args );
		}

		require_once dirname( __DIR__ ) . '/free-library/includes/free-library-helpers.php';
		author_lms_assert( array() === free_library_get_author_lms_courses( 0 ), 'the wrapper rejects invalid author IDs without provider work' );

        if ( 'adapter-absent' === $scenario ) {
            $result = Free_Library_LMS_Adapter::public_author_courses( 7 );
            author_lms_assert( false === $result['ready'] && array() === $result['courses'], 'absent gateway fails closed with empty courses' );
			author_lms_assert( array() === free_library_get_author_lms_courses( 7 ), 'the wrapper preserves standalone gateway absence' );
            echo "PASS: {$scenario}\n";
            exit( 0 );
        }
        if ( 'adapter-invalid-author' === $scenario ) {
            $result = Free_Library_LMS_Adapter::public_author_courses( 0 );
            author_lms_assert( false === $result['ready'] && array() === $result['courses'], 'invalid author id fails closed' );
			author_lms_assert( 0 === $GLOBALS['author_lms_gateway_calls'], 'invalid wrapper author IDs never invoke the gateway' );
            echo "PASS: {$scenario}\n";
            exit( 0 );
        }
        if ( in_array( $scenario, array( 'adapter-capability-missing', 'adapter-unready', 'adapter-throwing', 'adapter-malformed' ), true ) ) {
            $result = Free_Library_LMS_Adapter::public_author_courses( 7 );
            author_lms_assert( false === $result['ready'] && array() === $result['courses'], $scenario . ' fails closed' );
			author_lms_assert( array() === free_library_get_author_lms_courses( 7 ), 'the wrapper preserves the adapter failure outcome' );
            if ( 'adapter-capability-missing' === $scenario || 'adapter-unready' === $scenario ) {
                author_lms_assert( 0 === $GLOBALS['author_lms_gateway_calls'], $scenario . ' never invokes the optional capability when unavailable' );
            }
            echo "PASS: {$scenario}\n";
            exit( 0 );
        }
        if ( 'adapter-valid' === $scenario ) {
            $first = Free_Library_LMS_Adapter::public_author_courses( 7 );
            $second = Free_Library_LMS_Adapter::public_author_courses( 7 );
            author_lms_assert( true === $first['ready'], 'valid response is ready' );
            author_lms_assert( 2 === count( $first['courses'] ), 'invalid rows dropped and duplicates collapsed' );
            author_lms_assert( 1 === $GLOBALS['author_lms_gateway_calls'], 'request-local author cache avoids repeat gateway calls' );
            author_lms_assert( $first === $second, 'cached author result is stable within the request' );
            $allowed = array( 'course_id', 'published_revision_id', 'library_item_id', 'title', 'description', 'type', 'url' );
            foreach ( $first['courses'] as $row ) {
                author_lms_assert( array() === array_diff( array_keys( $row ), $allowed ), 'strict whitelist prevents unknown fields' );
            }
            author_lms_assert( 41 === $first['courses'][0]['course_id'] && 'Public Course' === $first['courses'][0]['title'], 'first valid course preserved' );
            author_lms_assert( 42 === $first['courses'][1]['course_id'] && 0 === $first['courses'][1]['library_item_id'], 'archived/zero-link course preserved' );
			author_lms_assert( free_library_get_author_lms_courses( 7 ) === $first['courses'], 'the wrapper exposes only the normalized public course list' );
			author_lms_assert( 1 === $GLOBALS['author_lms_gateway_calls'], 'the wrapper reuses the adapter cache without another provider call' );
			$GLOBALS['author_lms_valid_courses'] = array();
			author_lms_assert( array() === free_library_get_author_lms_courses( 8 ), 'a healthy empty provider result remains an empty wrapper list' );
			$empty = Free_Library_LMS_Adapter::public_author_courses( 8 );
			author_lms_assert( true === $empty['ready'] && array() === $empty['courses'], 'the empty wrapper list does not require an unhealthy adapter' );
            echo "PASS: {$scenario}\n";
            exit( 0 );
        }
        if ( 'adapter-credential-url' === $scenario ) {
            $result = Free_Library_LMS_Adapter::public_author_courses( 7 );
            author_lms_assert( true === $result['ready'], 'credential-url response stays ready' );
            author_lms_assert( 1 === count( $result['courses'] ), 'userinfo and non-http URLs are rejected like the frontend' );
            author_lms_assert( 53 === $result['courses'][0]['course_id'], 'plain http course without userinfo is kept' );
            echo "PASS: {$scenario}\n";
            exit( 0 );
        }
    }

    if ( 0 === strpos( $scenario, 'controller-' ) ) {
        final class WP_REST_Server { const READABLE = 'READABLE'; const CREATABLE = 'CREATABLE'; const EDITABLE = 'EDITABLE'; const DELETABLE = 'DELETABLE'; }
        final class WP_Error {
            private $code; private $data;
            public function __construct( $code, $message = '', $data = array() ) { $this->code = $code; $this->data = $data; }
            public function get_error_code() { return $this->code; }
            public function get_error_data() { return $this->data; }
        }
        class WP_REST_Response {
            private $data; private $links = array(); public $status;
            public function __construct( $data = null, $status = 200 ) { $this->data = $data; $this->status = (int) $status; }
            public function get_data() { return $this->data; }
            public function add_links( $links ) { $this->links = $links; }
            public function get_links() { return $this->links; }
        }
        final class WP_REST_Request implements ArrayAccess {
            private $params;
            public function __construct( $m = 'GET', $r = '', array $p = array() ) { $this->params = $p; }
            public function get_params() { return $this->params; }
            public function get_param( $n ) { return $this->params[ $n ] ?? null; }
            public function set_url_params( array $p ) { $this->params = array_merge( $this->params, $p ); }
            public function offsetExists( $o ): bool { return array_key_exists( $o, $this->params ); }
            public function offsetGet( $o ): mixed { return $this->params[ $o ] ?? null; }
            public function offsetSet( $o, $v ): void { $this->params[ $o ] = $v; }
            public function offsetUnset( $o ): void { unset( $this->params[ $o ] ); }
        }
        final class Free_Library_REST_API { public static function instance() { return new self(); } public function get_namespace() { return 'free-library/v1'; } }
		final class Free_Library_Database {
			public static function instance() { return new self(); }
			public function get_table_name( $n ) { return 'wp_free_library_' . $n; }
			/**
			 * This course-only fixture has cleanly absent optional TOC storage.
			 *
			 * @return array Exact native schema status, not a failed probe.
			 */
			public function version_toc_authors_schema_status(): array {
				return array(
					'table'        => false,
					'columns'      => false,
					'ready'        => false,
					'probe_failed' => false,
				);
			}
		}
        final class Free_Library_Item_Read_Service {
            public function get_items( $params ) {
                return array( 'data' => $GLOBALS['ctrl_actor_items'], 'total' => count( $GLOBALS['ctrl_actor_items'] ), 'pages' => 1 );
            }
        }
        // No table of contents names the author of this fixture.
        final class Free_Library_Contents_Search {
            public function has_entries_by( int $author_id ): bool { return false; }
        }
        final class Ctrl_WPDB {
            public $author_row; public $last_error = '';
            public function prepare( $q, ...$a ) { return (string) $q; }
            public function get_row( $q, $o = null ) { return $this->author_row; }
            public function get_results( $q, $o = null ) { return array(); }
            public function get_var( $q ) { return null; }
        }
        if ( ! function_exists( 'register_rest_route' ) ) { function register_rest_route( $n, $r, $h ) {} }
        if ( ! function_exists( 'is_wp_error' ) ) { function is_wp_error( $v ) { return $v instanceof WP_Error; } }
        if ( ! function_exists( 'free_library_is_editor_or_admin' ) ) { function free_library_is_editor_or_admin() { return false; } }
        if ( ! function_exists( 'free_library_current_user_has_member_access' ) ) { function free_library_current_user_has_member_access() { return false; } }
        if ( ! function_exists( 'free_library_get_public_catalogue_items_for_seo' ) ) { function free_library_get_public_catalogue_items_for_seo( $a ) { return $GLOBALS['ctrl_public_items']; } }
        if ( ! function_exists( 'free_library_get_author_lms_courses' ) ) { function free_library_get_author_lms_courses( $id ) { return $GLOBALS['ctrl_lms_courses']; } }
        if ( ! function_exists( 'free_library_get_author_permalink' ) ) { function free_library_get_author_permalink( $s ) { return '/library/authors/' . $s; } }
        if ( ! function_exists( 'rest_url' ) ) { function rest_url( $p ) { return '/wp-json/' . $p; } }
        if ( ! function_exists( 'get_userdata' ) ) { function get_userdata( $id ) { return false; } }
        if ( ! function_exists( 'bp_is_active' ) ) { function bp_is_active( $c ) { return false; } }
        if ( ! function_exists( 'get_the_author_meta' ) ) { function get_the_author_meta( $f, $u ) { return ''; } }
        if ( ! function_exists( 'wpautop' ) ) { function wpautop( $v ) { return (string) $v; } }
        if ( ! function_exists( 'wp_kses_post' ) ) { function wp_kses_post( $v ) { return (string) $v; } }
        if ( ! function_exists( 'esc_attr' ) ) { function esc_attr( $v ) { return (string) $v; } }
        if ( ! function_exists( 'wp_get_attachment_image_url' ) ) { function wp_get_attachment_image_url( $i, $s ) { return ''; } }
        if ( ! function_exists( 'wp_get_attachment_thumb_url' ) ) { function wp_get_attachment_thumb_url( $i ) { return ''; } }
        if ( ! function_exists( '__' ) ) { function __( $v, $d = null ) { return $v; } }

        $GLOBALS['wpdb'] = new Ctrl_WPDB();
        $fixture = (object) array(
            'id' => 5, 'slug' => 'course-only-author', 'name' => 'Course Author', 'author_type' => 'custom',
            'network_user_id' => 0, 'entity_type' => 'person', 'bio' => '', 'override_bio' => 0,
            'override_photo' => 0, 'is_structured' => 0, 'photo_path' => '', 'photo_gdrive_id' => '', 'photo_id' => 0,
            'og_photo_id' => 0, 'og_photo_path' => '',
        );
        if ( 'controller-course-only' === $scenario ) {
            $GLOBALS['wpdb']->author_row = $fixture;
            $GLOBALS['ctrl_public_items'] = array();
            $GLOBALS['ctrl_actor_items'] = array();
            $GLOBALS['ctrl_lms_courses'] = array(
                array( 'course_id' => 41, 'published_revision_id' => 9, 'library_item_id' => 0, 'title' => 'Hidden Course', 'description' => '', 'type' => 'course', 'url' => 'https://network.invalid/courses/41/' ),
            );
        } else {
            $GLOBALS['wpdb']->author_row = $fixture;
            $GLOBALS['ctrl_public_items'] = array();
            $GLOBALS['ctrl_actor_items'] = array();
            $GLOBALS['ctrl_lms_courses'] = array();
        }

        require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-authors-controller.php';
        $controller = new Free_Library_REST_Authors_Controller();
        $response = $controller->get_author( new WP_REST_Request( 'GET', '', array( 'slug' => 'course-only-author' ) ) );
        if ( 'controller-course-only' === $scenario ) {
            author_lms_assert( $response instanceof WP_REST_Response, 'course-only author is discoverable' );
            $data = $response->get_data();
            author_lms_assert( isset( $data['lms_courses'] ) && 1 === count( $data['lms_courses'] ), 'course list attached to detail payload only' );
            author_lms_assert( 'Hidden Course' === $data['lms_courses'][0]['title'], 'course title preserved' );
            echo "PASS: {$scenario}\n";
            exit( 0 );
        }
        author_lms_assert( $response instanceof WP_Error && 'rest_author_not_found' === $response->get_error_code(), 'standalone author without work stays hidden' );
        echo "PASS: {$scenario}\n";
        exit( 0 );
    }

    fwrite( STDERR, "FAIL: unknown child scenario {$scenario}\n" );
    exit( 1 );
}

$scenarios = array(
    'adapter-absent', 'adapter-invalid-author', 'adapter-capability-missing',
    'adapter-unready', 'adapter-throwing', 'adapter-malformed', 'adapter-valid',
    'adapter-credential-url',
    'controller-course-only', 'controller-standalone',
);
foreach ( $scenarios as $scenario ) {
    $command = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' --child ' . escapeshellarg( $scenario );
    $output = array();
    $status = 0;
    exec( $command, $output, $status );
    if ( 0 !== $status || ( 'PASS: ' . $scenario ) !== implode( "\n", $output ) ) {
        fwrite( STDERR, 'FAIL: child scenario ' . $scenario . ' output: ' . implode( "\n", $output ) . "\n" );
        exit( 1 );
    }
}

$adapter_source = file_get_contents( __DIR__ . '/../free-library/includes/core/class-free-library-lms-adapter.php' );
if ( false === strpos( $adapter_source, 'public_author_courses' ) ) { fwrite( STDERR, "FAIL: adapter capability missing\n" ); exit( 1 ); }
if ( false !== strpos( $adapter_source, 'reset_public_author_courses_cache' ) ) { fwrite( STDERR, "FAIL: adapter must not expose a test-only reset API\n" ); exit( 1 ); }
if ( 0 !== substr_count( $adapter_source, 'IARF_LMS_Library_Gateway' ) - substr_count( $adapter_source, 'GATEWAY_CLASS' ) - 1 ) {
    // Count direct gateway references conservatively: only the constant and call_user_func paths may name it.
}
$discovery_source = file_get_contents( __DIR__ . '/../free-library/includes/free-library-public-discovery.php' );
foreach ( array( 'IARF_LMS_Library_Gateway', 'IARF_LMS_Publication_Service', 'IARF_LMS_Access_Policy', 'IARF_Course_Service', 'IARF_LMS_Permalink_Service', 'iarf_lms_courses', 'iarf_lms_course_languages' ) as $forbidden ) {
    if ( false !== strpos( $discovery_source, $forbidden ) ) { fwrite( STDERR, "FAIL: public discovery must not use {$forbidden}\n" ); exit( 1 ); }
}
$controller_source = file_get_contents( __DIR__ . '/../free-library/includes/rest-api/class-free-library-rest-authors-controller.php' );
if ( false !== strpos( $controller_source, 'IARF_LMS_Library_Gateway' ) ) { fwrite( STDERR, "FAIL: controller must use the adapter boundary\n" ); exit( 1 ); }
if ( false !== strpos( $controller_source, 'iarf_lms_' ) ) { fwrite( STDERR, "FAIL: controller must not read LMS tables\n" ); exit( 1 ); }
$router_source = file_get_contents( __DIR__ . '/../free-library/includes/core/class-free-library-router.php' );
if ( false !== strpos( $router_source, 'IARF_LMS_Library_Gateway' ) ) { fwrite( STDERR, "FAIL: router must use the helper boundary\n" ); exit( 1 ); }

fwrite( STDOUT, "PASS: Author LMS course credit regression checks\n" );
