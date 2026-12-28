<?php

declare(strict_types=1);

/**
 * Regression coverage for the shared cover helper's canonical metadata policy
 * boundary.  The helper remains a compatibility surface, but protected cover
 * delivery must use the real Policy Service and preserve its old URL/capability
 * contract.
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'AUTH_SALT', 'free-library-cover-policy-test-salt' );

$cover_mode = (string) ( $argv[1] ?? '' );
$cover_scenario = (string) ( $argv[2] ?? '' );

$GLOBALS['fl_cover_state'] = array(
	'user_id'            => 0,
	'logged_in'          => false,
	'approved'           => true,
	'editor'             => false,
	'principal_reads'    => 0,
	'capability_calls'   => array(),
	'lms_actions'        => array(),
	'lms_allow'          => true,
	);

if ( '--lms' === $cover_mode && 'incompatible' === $cover_scenario ) {
	final class IARF_LMS_Library_Gateway {
		const CONTRACT_VERSION = 2;
	}
} elseif ( '--lms' === $cover_mode ) {
	final class IARF_LMS_Library_Gateway {
		const CONTRACT_VERSION = 1;

		public static function contract_version(): int {
			return 1;
		}

		public static function readiness(): array {
			$ready = 'unready' !== (string) ( $GLOBALS['fl_cover_lms_scenario'] ?? '' );
			return array(
				'contract_version'      => 1,
				'ready'                 => $ready,
				'status'                => $ready ? 'ready' : 'migration_pending',
				'reason'                => $ready ? 'ready' : 'migration_pending',
				'installed_db_version'  => '1',
				'required_db_version'   => '1',
			);
		}

		public static function authorize_projection( $course_id, $action, $user_id = null ): array {
			unset( $user_id );
			$GLOBALS['fl_cover_state']['lms_actions'][] = (string) $action;
			$allow = 'allow' === (string) ( $GLOBALS['fl_cover_lms_scenario'] ?? '' );
			return array(
				'decision'              => $allow ? 'allow' : 'deny',
				'reason'                => $allow ? 'published_public' : 'policy_denied',
				'course_id'             => (int) $course_id,
				'published_revision_id' => 1,
			);
		}

		public static function canonical_url( $course_id, $user_id = 0 ): array {
			unset( $user_id );
			return array(
				'decision'              => 'allow',
				'reason'                => 'published_public',
				'course_id'             => (int) $course_id,
				'published_revision_id' => 1,
				'url'                   => 'https://network.invalid/course/' . (int) $course_id . '/',
			);
		}
	}
}

if ( '--no-capability' !== $cover_mode ) {
	final class Free_Library_Media_Capability {
		const COVER_TTL = 86400;
		public static function issue( $item, $action, $resource_type, $resource_id, $ttl = 0, $now = null, $share_token = '' ): string {
			unset( $now );
			$GLOBALS['fl_cover_state']['capability_token']   = $share_token;
			$GLOBALS['fl_cover_state']['capability_ttl']     = $ttl;
			$GLOBALS['fl_cover_state']['capability_calls'][] = array(
				'item_id'       => (int) ( is_object( $item ) ? ( $item->id ?? 0 ) : ( $item['id'] ?? 0 ) ),
				'action'        => (string) $action,
				'resource_type' => (string) $resource_type,
				'resource_id'   => (string) $resource_id,
			);
			return 'cover-capability';
		}
	}
}

function fl_cover_assert( bool $condition, string $message ): void {
	if ( $condition ) {
		return;
	}
	fwrite( STDERR, "Item-cover policy boundary regression failed: {$message}\n" );
	exit( 1 );
}

function get_current_user_id(): int {
	$GLOBALS['fl_cover_state']['principal_reads']++;
	return (int) $GLOBALS['fl_cover_state']['user_id'];
}

function is_user_logged_in(): bool {
	return (bool) $GLOBALS['fl_cover_state']['logged_in'];
}

function iarf_user_is_approved( $user_id ): bool {
	unset( $user_id );
	return (bool) $GLOBALS['fl_cover_state']['approved'];
}

function current_user_can( $capability ): bool {
	unset( $capability );
	return (bool) $GLOBALS['fl_cover_state']['editor'];
}

function get_option( $name, $default = false ) {
	return 'free_library_catalogue_visibility' === $name ? $GLOBALS['fl_cover_state']['catalogue'] ?? $default : $default;
}

function sanitize_key( $value ): string {
	return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) );
}

function apply_filters( $hook, $value ) {
	return 'free_library_uploads_closed' === $hook ? $GLOBALS['fl_cover_state']['uploads_closed'] ?? $value : $value;
}

function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ): void {
	unset( $hook, $callback, $priority, $accepted_args );
}

function wp_json_encode( $value ): string {
	return (string) json_encode( $value, JSON_UNESCAPED_SLASHES );
}

/**
 * Record any forbidden legacy attachment lookup.
 *
 * @param int    $attachment_id Synthetic legacy ID.
 * @param string $size Requested image size.
 * @return false No attachment is resolved by this fixture.
 */
function wp_get_attachment_image_src( $attachment_id, $size ) {
	unset( $size );
	$GLOBALS['fl_cover_attachment_reads'][] = $attachment_id;
	return false;
}

/**
 * Supply independent synthetic managed-image metadata without filesystem work.
 *
 * @param string $reference Managed image reference.
 * @return array<string, int> Known intrinsic dimensions, or no metadata.
 */
function free_library_get_local_image_dimensions( $reference ): array {
	return 'covers/book.png' === $reference ? array(
		'width'  => 64,
		'height' => 32,
	) : array();
}

/**
 * Record passive upload-root resolution without touching the filesystem.
 *
 * @param string|null $time Upload month.
 * @param bool        $create_dir Directory-creation request.
 * @return array<string, string> Synthetic uploads root.
 */
function wp_upload_dir( $time = null, $create_dir = true ): array {
	$GLOBALS['fl_cover_upload_calls'][] = array( $time, $create_dir );
	return array(
		'basedir' => '/tmp/free-library-cover-policy-uploads',
		'baseurl' => 'https://library.invalid/uploads',
	);
}

function trailingslashit( $value ): string {
	return rtrim( (string) $value, '/' ) . '/';
}

function rest_url( $path ): string {
	return 'https://library.invalid/wp-json/' . ltrim( (string) $path, '/' );
}

function add_query_arg( $key, $value = null, $url = '' ): string {
	return (string) $url . '?' . rawurlencode( (string) $key ) . '=' . rawurlencode( (string) $value );
}

function __( $text, $domain = null ): string {
	unset( $domain );
	return (string) $text;
}

final class Free_Library_Database {
	public static function instance(): self {
		return new self();
	}

	public function get_table_name( $name ): string {
		return 'wp_free_library_' . (string) $name;
	}
}

final class Free_Library_Local_Storage {
	public static function is_protected_reference( $reference ): bool {
		return 0 === strpos( (string) $reference, 'private://' );
	}
}

final class FL_Cover_Policy_DB {
	public $prefix = 'wp_';
	/**
	 * Fresh native diagnostic.
	 *
	 * @var string
	 */
	public $last_error = '';
	/**
	 * Exact current SELECT rows; no grants are configured here.
	 *
	 * @var list<stdClass>
	 */
	public $last_result = array();
	/**
	 * Existing diagnostic suppression state.
	 *
	 * @var bool
	 */
	private $suppressed = false;

	public function prepare( $query, ...$args ): string {
		foreach ( $args as $argument ) {
			if ( ! preg_match( '/%[ids]/', $query, $match, PREG_OFFSET_CAPTURE ) ) {
				continue;
			}
			$replacement = match ( $match[0][0] ) {
				'%i' => '`' . str_replace( '`', '``', (string) $argument ) . '`',
				'%d' => (string) (int) $argument,
				'%s' => "'" . str_replace( "'", "''", (string) $argument ) . "'",
			};
			$query = substr_replace( $query, $replacement, $match[0][1], 2 );
		}
		return (string) $query;
	}

	/**
	 * Restore the fixture's diagnostic state like a native wpdb.
	 *
	 * @param bool $suppressed Requested state.
	 * @return bool Previous state.
	 */
	public function suppress_errors( $suppressed ): bool {
		$previous         = $this->suppressed;
		$this->suppressed = $suppressed;
		return $previous;
	}

	/**
	 * This fixture has no named or inherited collection access.
	 *
	 * @param string $query Prepared read.
	 * @return int|false Native SELECT acknowledgment.
	 */
	public function query( $query ) {
		$this->last_result = array();
		$this->last_error  = '';
		if ( ! preg_match( '/^SELECT\\b/i', ltrim( $query ) ) ) {
			return false;
		}
		return 0;
	}

	public function get_var( $query ) {
		unset( $query );
		return 0;
	}

	public function get_col( $query ): array {
		unset( $query );
		return array();
	}
}

final class IARF_LMS_Publication_Service {
	public function get_published_snapshot( $course_id ): array {
		return array(
			'course'               => array( 'id' => (int) $course_id ),
			'published_revision_id' => 1,
		);
	}
}

final class IARF_LMS_Access_Policy {
	public static function can_view_overview( $course, $user_id ): bool {
		unset( $course, $user_id );
		return (bool) $GLOBALS['fl_cover_state']['lms_allow'];
	}

	public static function can_view_content( $course, $user_id ): bool {
		return self::can_view_overview( $course, $user_id );
	}
}

$GLOBALS['wpdb'] = new FL_Cover_Policy_DB();
$GLOBALS['fl_cover_lms_scenario'] = $cover_scenario;

require_once dirname( __DIR__ ) . '/free-library/includes/free-library-helpers.php';

function fl_cover_item( array $overrides = array() ): object {
	return (object) array_merge(
		array(
			'id'               => 17,
			'status'           => 'publish',
			'visibility'       => 'public',
			'access_level'     => 'public',
			'author_id'        => 7,
			'sharing_token'    => 'legacy-cover-token',
			'lms_mode'         => 0,
			'extra_data'       => '',
			'thumbnail_path'   => 'covers/book.png',
			'og_image_path'    => 'covers/book-og.png',
			'content_revision' => 3,
			'date_modified'    => '2026-08-22 10:00:00',
		),
		$overrides
	);
}

function fl_cover_reset(): void {
	$GLOBALS['fl_cover_state']['user_id']          = 0;
	$GLOBALS['fl_cover_state']['logged_in']        = false;
	$GLOBALS['fl_cover_state']['approved']         = true;
	$GLOBALS['fl_cover_state']['editor']           = false;
	$GLOBALS['fl_cover_state']['principal_reads']  = 0;
	$GLOBALS['fl_cover_state']['capability_calls'] = array();
	$GLOBALS['fl_cover_state']['capability_token'] = null;
	$GLOBALS['fl_cover_state']['lms_actions']      = array();
	$GLOBALS['fl_cover_state']['lms_allow']        = true;
	$GLOBALS['fl_cover_state']['uploads_closed']   = false;
	$GLOBALS['fl_cover_state']['catalogue']        = 'public';
	$GLOBALS['wpdb']                               = new FL_Cover_Policy_DB();
}

function fl_cover_run_child( string $mode, string $scenario = '' ): array {
	$command = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' ' . escapeshellarg( $mode );
	if ( '' !== $scenario ) {
		$command .= ' ' . escapeshellarg( $scenario );
	}
	$process = proc_open(
		$command,
		array( 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ),
		$pipes,
		dirname( __DIR__ )
	);
	fl_cover_assert( is_resource( $process ), 'child process starts for ' . $mode . ':' . $scenario );
	stream_set_timeout( $pipes[1], 5 );
	stream_set_timeout( $pipes[2], 5 );
	$stdout = stream_get_contents( $pipes[1] );
	$stderr = stream_get_contents( $pipes[2] );
	fclose( $pipes[1] );
	fclose( $pipes[2] );
	return array( proc_close( $process ), trim( (string) $stdout ), trim( (string) $stderr ) );
}

if ( '--no-capability' === $cover_mode ) {
	fl_cover_reset();
	$item = fl_cover_item( array( 'visibility' => 'private', 'thumbnail_path' => 'private://cover' ) );
	fl_cover_assert( '' === free_library_get_item_cover_url( $item ), 'missing capability class fails closed' );
	fl_cover_assert( 0 < (int) $GLOBALS['fl_cover_state']['principal_reads'], 'missing capability still evaluates canonical metadata policy' );
	echo "Item-cover no-capability scenario passed.\n";
	exit( 0 );
}

if ( '--lms' === $cover_mode ) {
	$item_markers = array(
		'owned'        => array( 'lms_mode' => 1, 'extra_data' => array( 'lms_course_id' => 701, 'lms_sync_mode' => 'owned', 'lms_entity_type' => 'course' ) ),
		'missing_mode' => array( 'lms_mode' => 1, 'extra_data' => array( 'lms_course_id' => 701, 'lms_entity_type' => 'course' ) ),
	);
	foreach ( $item_markers as $kind => $marker ) {
		fl_cover_reset();
		$item = fl_cover_item( array_merge( $marker, array( 'visibility' => 'private', 'thumbnail_path' => 'private://cover' ) ) );
		$url = free_library_get_item_cover_url( $item, 'thumbnail' );
		$allowed = 'owned' === $kind && 'allow' === $cover_scenario;
		fl_cover_assert( $allowed === ( '' !== $url ), $kind . ' LMS cover scenario ' . $cover_scenario . ' preserves gateway authority' );
		$expected_actions = 'owned' === $kind && in_array( $cover_scenario, array( 'allow', 'deny' ), true ) ? array( 'overview' ) : array();
		fl_cover_assert( $expected_actions === $GLOBALS['fl_cover_state']['lms_actions'], $kind . ' LMS cover uses overview action only when the gateway is callable' );
	}
	echo "Item-cover LMS scenario passed.\n";
	exit( 0 );
}

$GLOBALS['fl_cover_upload_calls'] = array();
fl_cover_assert( 'https://library.invalid/uploads/authors/managed%20photo.jpg' === free_library_get_local_file_url( 'authors/managed photo.jpg' ), 'managed URL preserves path segments and encodes its filename' );
fl_cover_assert( array( array( null, false ) ) === $GLOBALS['fl_cover_upload_calls'], 'managed URL resolution explicitly disables upload-directory creation' );
fl_cover_assert( '' === free_library_get_local_file_url( 'private://photo' ), 'managed URL refuses protected storage references' );
fl_cover_assert( array( array( null, false ) ) === $GLOBALS['fl_cover_upload_calls'], 'protected URL refusal never consults the uploads root' );
fl_cover_assert( 'https://library.invalid/uploads/authors/0/image.jpg' === free_library_get_local_file_url( 'authors//0/image.jpg' ), 'managed URL omits empty path segments and retains a zero-valued segment' );

$helper_source = (string) file_get_contents( dirname( __DIR__ ) . '/free-library/includes/free-library-helpers.php' );
$helper_lines = preg_split( '/\R/', $helper_source );
$helper_reflection = new ReflectionFunction( 'free_library_get_item_cover_url' );
$cover_source = implode( "\n", array_slice( $helper_lines, $helper_reflection->getStartLine() - 1, $helper_reflection->getEndLine() - $helper_reflection->getStartLine() + 1 ) );
fl_cover_assert( 1 === substr_count( $cover_source, 'decide_item_metadata_view' ), 'helper has exactly one canonical metadata decision' );
fl_cover_assert( 0 === substr_count( $cover_source, 'free_library_can_user_access_item' ), 'helper has no direct legacy access call' );
fl_cover_assert( strpos( $cover_source, 'return free_library_get_local_file_url' ) < strpos( $cover_source, 'decide_item_metadata_view' ), 'public unprotected return precedes policy decision' );
fl_cover_assert( false !== strpos( $cover_source, "Free_Library_Media_Capability::issue(" ), 'helper issues a media capability' );
fl_cover_assert( false !== strpos( $cover_source, "cover/%s" ), 'helper preserves the cover REST URL' );

fl_cover_reset();
fl_cover_assert( '' === free_library_get_item_cover_url( null ), 'missing item fails closed' );
fl_cover_assert( '' === free_library_get_item_cover_url( array( 'thumbnail_path' => 'cover.png' ) ), 'missing item ID fails closed' );
fl_cover_assert( '' === free_library_get_item_cover_url( fl_cover_item( array( 'thumbnail_path' => '' ) ) ), 'missing cover reference fails closed' );
fl_cover_assert( 0 === (int) $GLOBALS['fl_cover_state']['principal_reads'], 'missing item/id/reference does not invoke policy' );
fl_cover_assert( array() === $GLOBALS['fl_cover_state']['capability_calls'], 'missing item/id/reference does not issue capabilities' );

$GLOBALS['fl_cover_attachment_reads'] = array();
foreach ( array(
	array(
		'thumbnail_id'        => 91,
		'thumbnail_gdrive_id' => '',
	),
	array(
		'thumbnail_id'        => 0,
		'thumbnail_gdrive_id' => 'retired-drive-image',
	),
) as $legacy_image ) {
	$legacy_image['thumbnail_path'] = '';
	fl_cover_assert( null === free_library_get_thumbnail_image_data( fl_cover_item( $legacy_image ) ), 'retired image IDs do not supply a thumbnail' );
	fl_cover_assert( array() === $GLOBALS['fl_cover_attachment_reads'], 'retired thumbnails do not consult the attachment provider' );
}

fl_cover_reset();
$public_url = free_library_get_item_cover_url( fl_cover_item(), 'thumbnail' );
fl_cover_assert( 'https://library.invalid/uploads/covers/book.png' === $public_url, 'public unprotected cover remains a local URL' );
fl_cover_assert(
	array(
		'src'    => $public_url,
		'width'  => 64,
		'height' => 32,
		'sizes'  => '150px',
	) === free_library_get_thumbnail_image_data( fl_cover_item(), 'medium', '150px' ),
	'Managed thumbnails retain intrinsic dimensions and caller sizes without attachment lookups'
);
fl_cover_assert( array() === $GLOBALS['fl_cover_attachment_reads'], 'managed thumbnails do not consult attachment providers' );
fl_cover_assert( 0 === (int) $GLOBALS['fl_cover_state']['principal_reads'], 'public unprotected cover returns before policy' );
fl_cover_assert( array() === $GLOBALS['fl_cover_state']['capability_calls'], 'public unprotected cover does not issue capabilities' );

fl_cover_reset();
$public_protected = free_library_get_item_cover_url( fl_cover_item( array( 'thumbnail_path' => 'private://cover' ) ) );
fl_cover_assert( 'https://library.invalid/wp-json/free-library/v1/media/items/17/cover/thumbnail?media_cap=cover-capability' === $public_protected, 'public protected cover uses the protected REST URL' );
fl_cover_assert( array( array( 'item_id' => 17, 'action' => 'cover', 'resource_type' => 'cover', 'resource_id' => 'thumbnail' ) ) === $GLOBALS['fl_cover_state']['capability_calls'], 'public protected cover uses exact thumbnail scope' );

fl_cover_reset();
// Where the web server keeps the uploads folder from this person, the plain address would show nothing.
$GLOBALS['fl_cover_state']['uploads_closed'] = true;
fl_cover_assert( 'https://library.invalid/wp-json/free-library/v1/media/items/17/cover/thumbnail?media_cap=cover-capability' === free_library_get_item_cover_url( fl_cover_item() ), 'closed uploads give a public cover the protected REST URL' );
fl_cover_assert( 86400 === $GLOBALS['fl_cover_state']['capability_ttl'], 'which lasts as long as a page may stay open' );
fl_cover_reset();
$GLOBALS['fl_cover_state']['uploads_closed'] = true;
$GLOBALS['fl_cover_state']['catalogue']      = 'members_only';
fl_cover_assert( '' === free_library_get_item_cover_url( fl_cover_item( array( 'access_level' => 'default' ) ) ) && array() === $GLOBALS['fl_cover_state']['capability_calls'], 'closed uploads give no address of a cover this person may not see' );

fl_cover_reset();
$private = fl_cover_item( array( 'visibility' => 'private', 'access_level' => 'default', 'thumbnail_path' => 'private://cover' ) );
fl_cover_assert( '' === free_library_get_item_cover_url( $private, 'thumbnail', 'wrong-token' ), 'private cover rejects a wrong token' );
fl_cover_assert( array() === $GLOBALS['fl_cover_state']['capability_calls'], 'private denial does not issue a capability' );
fl_cover_reset();
$private_exact = free_library_get_item_cover_url( $private, 'thumbnail', 'legacy-cover-token' );
fl_cover_assert( '' !== $private_exact, 'private cover accepts the exact share token' );
fl_cover_assert( 86400 === $GLOBALS['fl_cover_state']['capability_ttl'], 'the cover behind a link lasts as long as a page may stay open' );
fl_cover_assert( 'thumbnail' === ( $GLOBALS['fl_cover_state']['capability_calls'][0]['resource_id'] ?? '' ), 'private exact token keeps thumbnail scope' );
fl_cover_assert( 'legacy-cover-token' === $GLOBALS['fl_cover_state']['capability_token'], 'cover issuance privately receives the credential used by canonical policy' );
fl_cover_assert( false === strpos( $private_exact, 'legacy-cover-token' ), 'protected cover URL does not serialize the share token' );

fl_cover_reset();
$normalized_profile = free_library_get_item_cover_url( $private, 'unsupported-profile', 'legacy-cover-token' );
fl_cover_assert( false !== strpos( $normalized_profile, '/cover/thumbnail?' ), 'unsupported cover profile normalizes to thumbnail delivery' );
fl_cover_assert( 'thumbnail' === ( $GLOBALS['fl_cover_state']['capability_calls'][0]['resource_id'] ?? '' ), 'unsupported cover profile uses thumbnail capability scope' );

fl_cover_reset();
$owner = fl_cover_item( array( 'visibility' => 'private', 'access_level' => 'default', 'thumbnail_path' => 'private://cover', 'author_id' => 41 ) );
$GLOBALS['fl_cover_state']['logged_in'] = true;
$GLOBALS['fl_cover_state']['user_id'] = 41;
fl_cover_assert( '' !== free_library_get_item_cover_url( $owner ), 'approved owner may access a private cover' );
fl_cover_assert( 0 === $GLOBALS['fl_cover_state']['capability_ttl'], 'for the usual short time' );
fl_cover_reset();
$GLOBALS['fl_cover_state']['logged_in'] = true;
$GLOBALS['fl_cover_state']['user_id'] = 41;
$GLOBALS['fl_cover_state']['approved'] = false;
fl_cover_assert( '' === free_library_get_item_cover_url( $owner ), 'pending owner cannot access a private cover' );
fl_cover_reset();
$GLOBALS['fl_cover_state']['logged_in'] = true;
$GLOBALS['fl_cover_state']['user_id'] = 99;
$GLOBALS['fl_cover_state']['editor'] = true;
fl_cover_assert( '' !== free_library_get_item_cover_url( $owner, 'og' ), 'approved editor may access a private cover' );
fl_cover_assert( 'og' === ( $GLOBALS['fl_cover_state']['capability_calls'][0]['resource_id'] ?? '' ), 'editor OG cover keeps OG scope' );

fl_cover_reset();
$ambiguous = fl_cover_item( array( 'visibility' => 'private', 'thumbnail_path' => 'private://cover', 'lms_mode' => 1, 'extra_data' => '{"lms_course_id":' ) );
fl_cover_assert( '' === free_library_get_item_cover_url( $ambiguous ), 'ambiguous LMS ownership fails closed without a gateway' );
fl_cover_assert( false === strpos( wp_json_encode( Free_Library_Policy_Service::decide_item_metadata_view( $private, 'persistent-secret-that-must-not-appear' ) ), 'persistent-secret-that-must-not-appear' ), 'policy decision does not serialize the share token' );
foreach ( array( 'allow', 'deny', 'unready', 'incompatible' ) as $scenario ) {
	$result = fl_cover_run_child( '--lms', $scenario );
	fl_cover_assert( 0 === $result[0], 'LMS scenario passes: ' . $scenario . ' ' . $result[1] . ' ' . $result[2] );
}
$no_capability = fl_cover_run_child( '--no-capability' );
fl_cover_assert( 0 === $no_capability[0], 'capability-absent child scenario passes: ' . $no_capability[1] . ' ' . $no_capability[2] );

echo "Item-cover policy boundary regression passed.\n";
