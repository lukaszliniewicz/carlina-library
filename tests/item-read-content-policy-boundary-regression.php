<?php

declare(strict_types=1);

/**
 * Characterizes the three item-read content-disclosure boundaries migrated to
 * the canonical policy service. The shared fixture loads the real policy and
 * read services without executing its metadata-specific assertions.
 */

$item_read_content_without_capability = '--without-capability' === (string) ( $argv[1] ?? '' );
if ( $item_read_content_without_capability ) {
	$GLOBALS['item_read_policy_without_capability_class'] = true;
}
$GLOBALS['item_read_policy_fixture_only'] = true;
require_once __DIR__ . '/item-read-policy-boundary-regression.php';
unset( $GLOBALS['item_read_policy_fixture_only'] );
unset( $GLOBALS['item_read_policy_without_capability_class'] );

function item_read_content_assert( bool $condition, string $message ): void {
	if ( $condition ) {
		return;
	}
	fwrite( STDERR, "Item-read content policy regression failed: {$message}\n" );
	exit( 1 );
}

/** @return array<string,mixed> */
function item_read_content_version( array $overrides = array() ): array {
	return array_merge(
		array(
			'id'                    => 101,
			'item_id'               => 1,
			'source_type'           => 'youtube',
			'source_value'          => 'AbCdEf12345',
			'file_type'             => 'video',
			'file_size'             => 100,
			'is_encrypted'          => 0,
			'original_filename'     => 'video.mp4',
			'language_code'         => 'en',
			'variant_label'         => '',
			'version_role'          => 'main',
			'is_primary'            => 1,
			'timeline_group'        => 'original',
			'source_version_id'     => null,
			'source_metadata'       => '',
			'readiness_status'      => 'ready',
			'playback_compatible'   => 1,
			'provider_managed'      => 0,
			'source_hash'           => 'hash',
		),
		$overrides
	);
}

/** @return array<string,mixed> */
function item_read_content_batch_child_fixture( int $id, int $parent_id, array $overrides = array() ): array {
	$marker = 'batch-child-' . $id . '-';
	return array_merge(
		(array) item_read_policy_item(
			array(
				'id'          => $id,
				'parent_id'   => $parent_id,
				'title'       => 'Batch child ' . $id,
				'slug'        => 'batch-child-' . $id,
				'description' => 'Visible child metadata ' . $id,
				'item_author'  => 'Metadata Author ' . $id,
				'date_display' => '1900',
				'date_created' => '2026-10-01 00:00:00',
				'date_modified' => '2026-10-02 00:00:00',
				'publisher'     => 'Metadata Publisher',
				'identifier_1'  => 'metadata-identifier-' . $id,
				'access_level'  => 'public',
			)
		),
		array(
			'source_type'            => 'local_file',
			'source_value'           => $marker . 'local-source-secret',
			'source_url'             => $marker . 'source-url-secret',
			'download_url'           => $marker . 'download-url-secret',
			'is_encrypted'           => 1,
			'youtube_id'             => $marker . 'youtube-id-secret',
			'subtitle_source_type'   => 'local_file',
			'subtitle_source_value'  => $marker . 'subtitle-source-secret',
			'subtitle_language'      => 'en',
			'subtitle_filename'      => $marker . 'subtitle-filename-secret.vtt',
			'original_filename'      => $marker . 'original-filename-secret.pdf',
			'sharing_token'          => $marker . 'sharing-token-secret',
			'thumbnail_id'           => 801,
			'thumbnail_gdrive_id'    => $marker . 'thumbnail-drive-ref-secret',
			'thumbnail_path'         => $marker . 'thumbnail-path-secret',
			'og_thumbnail_id'        => 802,
			'og_image_path'          => $marker . 'og-image-path-secret',
			'source_metadata'        => array( 'source_path' => $marker . 'source-metadata-secret' ),
			'source_hash'            => $marker . 'source-hash-secret',
			'content_revision'       => 44,
			'extra_data'             => wp_json_encode( array( 'internal_payload' => $marker . 'extra-data-secret' ) ),
			'translation_group_id'   => 'batch-private-translation-group',
			'menu_order'             => $id,
			'submission_reason'      => $marker . 'submission-reason-secret',
		),
		$overrides
	);
}

function item_read_content_run_lms_scenario( string $scenario ): void {
	$descriptors = array(
		1 => array( 'pipe', 'w' ),
		2 => array( 'pipe', 'w' ),
	);
	$process = proc_open(
		array( PHP_BINARY, __FILE__, '--content-lms', $scenario ),
		$descriptors,
		$pipes,
		null,
		null,
		array( 'bypass_shell' => true )
	);
	item_read_content_assert( is_resource( $process ), 'gateway scenario process starts: ' . $scenario );
	$stdout = stream_get_contents( $pipes[1] );
	$stderr = stream_get_contents( $pipes[2] );
	fclose( $pipes[1] );
	fclose( $pipes[2] );
	$status = proc_close( $process );
	item_read_content_assert( 0 === $status, 'gateway scenario passes: ' . $scenario . ' ' . trim( $stdout . ' ' . $stderr ) );
}

function item_read_content_run_without_capability(): void {
	$descriptors = array(
		1 => array( 'pipe', 'w' ),
		2 => array( 'pipe', 'w' ),
	);
	$process = proc_open(
		array( PHP_BINARY, __FILE__, '--without-capability' ),
		$descriptors,
		$pipes,
		null,
		null,
		array( 'bypass_shell' => true )
	);
	item_read_content_assert( is_resource( $process ), 'capability-absent process starts' );
	$stdout = stream_get_contents( $pipes[1] );
	$stderr = stream_get_contents( $pipes[2] );
	fclose( $pipes[1] );
	fclose( $pipes[2] );
	$status = proc_close( $process );
	item_read_content_assert( 0 === $status, 'capability-absent scenario passes: ' . trim( $stdout . ' ' . $stderr ) );
}

$item_read_content_scenario = '--content-lms' === (string) ( $argv[1] ?? '' )
	? (string) ( $argv[2] ?? '' )
	: '';

if ( '' !== $item_read_content_scenario ) {
	$GLOBALS['item_read_content_scenario'] = $item_read_content_scenario;
	$GLOBALS['item_read_content_actions'] = array();
	if ( 'incompatible' === $item_read_content_scenario ) {
		final class IARF_LMS_Library_Gateway {
			const CONTRACT_VERSION = 2;
		}
	} else {
		final class IARF_LMS_Library_Gateway {
			const CONTRACT_VERSION = 1;

			public static function contract_version(): int {
				return 1;
			}

			/** @return array<string,mixed> */
			public static function readiness(): array {
				$ready = 'unready' !== $GLOBALS['item_read_content_scenario'];
				return array(
					'contract_version'      => 1,
					'ready'                 => $ready,
					'status'                => $ready ? 'ready' : 'migration_pending',
					'reason'                => $ready ? 'ready' : 'migration_pending',
					'installed_db_version'  => '1',
					'required_db_version'   => '1',
				);
			}

			/** @return array<string,mixed> */
			public static function authorize_projection( $course_id, $action, $user_id = null ): array {
				unset( $user_id );
				$GLOBALS['item_read_content_actions'][] = (string) $action;
				$allow = 'overview' === $action
					|| ( 'content' === $action && 'ready' === $GLOBALS['item_read_content_scenario'] );
				return array(
					'decision'               => $allow ? 'allow' : 'deny',
					'reason'                 => $allow ? 'published_public' : 'policy_denied',
					'course_id'              => (int) $course_id,
					'published_revision_id'  => 1,
				);
			}

			/** @return array<string,mixed> */
			public static function canonical_url( $course_id, $user_id = 0 ): array {
				unset( $user_id );
				return array(
					'decision'               => 'allow',
					'reason'                 => 'published_public',
					'course_id'              => (int) $course_id,
					'published_revision_id'  => 1,
					'url'                    => 'https://network.invalid/course/' . (int) $course_id . '/',
				);
			}
		}
	}
}

$service_source = (string) file_get_contents( dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-read-service.php' );
$content_method_contracts = array(
	'enrich_items'                    => '$item, $item_share_token',
	'format_item_response'            => '$item, $share_token',
	'get_related_materials_recursive' => '$child_obj, $share_token',
);
foreach ( $content_method_contracts as $method => $candidate ) {
	$method_source = item_read_policy_method_source( $service_source, $method );
	item_read_content_assert( 1 === substr_count( $method_source, 'decide_item_content_read' ), $method . ' has one canonical content-read decision' );
	item_read_content_assert( false !== strpos( $method_source, $candidate ), $method . ' preserves its candidate and share token' );
	item_read_content_assert( 0 === preg_match( '/free_library_can_user_access_item\s*\([^;]*,\s*[\'"]download[\'"]\s*,/s', $method_source ), $method . ' has no three-argument legacy download call' );
}
$source_url_source = item_read_policy_method_source( $service_source, 'get_source_url' );
item_read_content_assert( 1 === substr_count( $source_url_source, 'decide_item_content_read' ), 'media capability boundary has one canonical content-read decision' );
item_read_content_assert( false !== strpos( $source_url_source, '$item, $share_token' ), 'media capability decision preserves candidate and share token' );
item_read_content_assert( 0 === preg_match( '/free_library_can_user_access_item\s*\([^;]*,\s*[\'"]download[\'"]\s*,/s', $source_url_source ), 'media capability boundary has no legacy download call' );

$service = new Free_Library_Item_Read_Service();

if ( $item_read_content_without_capability ) {
	item_read_policy_reset();
	$private_item = item_read_policy_item( array( 'id' => 91, 'visibility' => 'private', 'sharing_token' => 'opaque-no-class' ) );
	$without_capability = item_read_policy_invoke( $service, 'get_source_url', array( 'local_file', 'private://without-class', 0, 901, 'version', 'opaque-no-class', 'private', true, $private_item ) );
	item_read_content_assert( false === class_exists( 'Free_Library_Media_Capability', false ), 'capability class is genuinely absent' );
	item_read_content_assert( 0 === (int) $GLOBALS['item_read_policy_state']['principal_reads'], 'absent capability class skips policy evaluation' );
	item_read_content_assert( 'https://library.invalid/wp-json/free-library/v1/downloads/version/901?inline=1' === $without_capability, 'absent capability class preserves the unsigned delivery URL' );
	echo "Item-read content capability-absent scenario passed.\n";
	exit( 0 );
}

if ( '' !== $item_read_content_scenario ) {
	item_read_policy_reset();
	$owned = item_read_policy_item(
		array(
			'id'         => 71,
			'lms_mode'   => 1,
			'extra_data' => wp_json_encode(
				array(
					'lms_course_id'   => 701,
					'lms_sync_mode'   => 'owned',
					'lms_entity_type' => 'course',
				)
			),
		)
	);
	$GLOBALS['wpdb']->versions = array( item_read_content_version( array( 'id' => 0, 'item_id' => 71 ) ) );
	$metadata = Free_Library_Policy_Service::decide_item_metadata_view( $owned, '' );
	$response = item_read_policy_invoke( $service, 'enrich_items', array( array( $owned ), array( 71 ), '', '', array(), true ) );
	$capability_url = item_read_policy_invoke( $service, 'get_source_url', array( 'local_file', 'private://owned-content', 0, 971, 'version', '', 'private', true, $owned ) );
	$ready = 'ready' === $item_read_content_scenario;
	$content_denied = 'content-deny' === $item_read_content_scenario;
	item_read_content_assert( ( $ready || $content_denied ) === (bool) $metadata['allowed'], 'LMS overview authority remains independent for ' . $item_read_content_scenario );
	item_read_content_assert( $ready === ! empty( $response[0]['versions'] ), 'LMS content authority controls root versions for ' . $item_read_content_scenario );
	item_read_content_assert( is_bool( $response[0]['capabilities']['read_content'] ?? null ) && $ready === $response[0]['capabilities']['read_content'], 'LMS content authority controls the native root read-content capability for ' . $item_read_content_scenario );
	item_read_content_assert( $ready === ( false !== strpos( $capability_url, 'media_cap=unexpected-media-capability' ) ), 'LMS content authority controls capability issuance for ' . $item_read_content_scenario );
	$expected_actions = $ready || $content_denied
		? array( 'overview', 'content', 'content', 'content' )
		: array();
	item_read_content_assert( $expected_actions === $GLOBALS['item_read_content_actions'], 'LMS content decisions use the exact action sequence for ' . $item_read_content_scenario );
	item_read_content_assert( $ready ? 1 === count( $GLOBALS['item_read_policy_state']['capability_calls'] ) : array() === $GLOBALS['item_read_policy_state']['capability_calls'], 'LMS capability call count is fail-closed for ' . $item_read_content_scenario );
	item_read_content_assert( false === strpos( wp_json_encode( $response ), 'opaque-' ), 'LMS response does not expose a credential' );
	echo "Item-read content LMS scenario passed.\n";
	exit( 0 );
}

// Capability minting consumes the canonical content decision without changing
// its delivery path, inline flag, action, resource scope, or provider fallback.
item_read_policy_reset();
$GLOBALS['item_read_policy_state']['capability_issues'] = 0;
$GLOBALS['item_read_policy_state']['capability_calls'] = array();
$capability_item = item_read_policy_item(
	array(
		'id'            => 91,
		'visibility'    => 'private',
		'sharing_token' => 'opaque-capability',
	)
);
$denied_capability_url = item_read_policy_invoke( $service, 'get_source_url', array( 'local_file', 'private://denied', 0, 401, 'version', 'wrong-token', 'private', true, $capability_item ) );
item_read_content_assert( 'https://library.invalid/wp-json/free-library/v1/downloads/version/401?inline=1' === $denied_capability_url, 'denied private delivery retains the unsigned inline URL' );
item_read_content_assert( array() === $GLOBALS['item_read_policy_state']['capability_calls'], 'denied private delivery mints no capability' );
$allowed_capability_url = item_read_policy_invoke( $service, 'get_source_url', array( 'local_file', 'private://allowed', 0, 402, 'version', 'opaque-capability', 'private', true, $capability_item ) );
item_read_content_assert( 'https://library.invalid/wp-json/free-library/v1/downloads/version/402?inline=1&media_cap=unexpected-media-capability' === $allowed_capability_url, 'allowed private delivery retains its exact scoped URL' );
item_read_content_assert(
	array(
		array(
			'subject_id'    => 91,
			'action'        => 'download',
			'resource_type' => 'version',
			'resource_id'   => 402,
		),
	) === $GLOBALS['item_read_policy_state']['capability_calls'],
	'allowed private delivery preserves the capability scope'
);
item_read_content_assert( false === strpos( $allowed_capability_url, 'opaque-capability' ), 'delivery URL never contains the raw share credential' );
item_read_content_assert( 'opaque-capability' === $GLOBALS['item_read_policy_state']['capability_credential'], 'capability issuance privately receives the same credential admitted by canonical policy' );

item_read_policy_reset();
$GLOBALS['item_read_policy_state']['capability_calls'] = array();
$zero_id_url = item_read_policy_invoke( $service, 'get_source_url', array( 'url', 'https://provider.invalid/zero-id', 0, 0, 'version', '', 'public', false, item_read_policy_item( array( 'id' => 93 ) ) ) );
item_read_content_assert( 'https://provider.invalid/zero-id' === $zero_id_url, 'zero resource ID preserves the provider fallback' );
item_read_content_assert( 0 === (int) $GLOBALS['item_read_policy_state']['principal_reads'], 'zero resource ID skips policy evaluation' );
item_read_content_assert( array() === $GLOBALS['item_read_policy_state']['capability_calls'], 'zero resource ID mints no capability' );

item_read_policy_reset();
$GLOBALS['item_read_policy_state']['principal_reads'] = 0;
$without_item = item_read_policy_invoke( $service, 'get_source_url', array( 'local_file', 'private://without-item', 0, 403, 'version', 'opaque-unused', 'private', true, null ) );
item_read_content_assert( 'https://library.invalid/wp-json/free-library/v1/downloads/version/403?inline=1' === $without_item, 'missing item preserves the unsigned delivery URL' );
item_read_content_assert( 0 === (int) $GLOBALS['item_read_policy_state']['principal_reads'], 'missing item skips policy evaluation' );

item_read_policy_reset();
$GLOBALS['item_read_policy_state']['principal_reads']   = 0;
$GLOBALS['item_read_policy_state']['capability_calls'] = array();
$provider_url = item_read_policy_invoke( $service, 'get_source_url', array( 'url', 'https://provider.invalid/object', 0, 404, 'version', '', 'public', false, item_read_policy_item( array( 'id' => 92 ) ) ) );
item_read_content_assert( 'https://provider.invalid/object' === $provider_url, 'public provider URL fallback remains unchanged' );
item_read_content_assert( array() === $GLOBALS['item_read_policy_state']['capability_calls'] && 0 === (int) $GLOBALS['item_read_policy_state']['principal_reads'], 'a provider URL fallback evaluates no content decision and mints no unused capability' );
item_read_content_run_without_capability();

// Where the web server keeps the uploads folder from this person, a plain file needs a delivery URL too.
item_read_policy_reset();
$plain_file  = array( 'local_file', 'books/plain.epub', 0, 405, 'version', '', 'public', false, item_read_policy_item( array( 'id' => 94 ) ) );
$library_file = array_replace( $plain_file, array( 'media_library_id', '77' ) );
item_read_content_assert( 'https://library.invalid/files/books%2Fplain.epub' === item_read_policy_invoke( $service, 'get_source_url', $plain_file ), 'a plain file has its own address' );
$GLOBALS['item_read_policy_state']['uploads_closed'] = true;
foreach ( array( $plain_file, $library_file ) as $file ) {
	$closed = item_read_policy_invoke( $service, 'get_source_url', $file );
	item_read_content_assert( str_starts_with( $closed, 'https://library.invalid/wp-json/free-library/v1/downloads/version/405?' ) && str_contains( $closed, 'media_cap=' ), 'closed uploads give a plain file a delivery URL: ' . $closed );
}
$GLOBALS['item_read_policy_state']['uploads_closed'] = false;

// A public catalogue row with member-only acquisition remains visible while
// versions and all derived locators are withheld from an anonymous reader.
item_read_policy_reset();
$GLOBALS['item_read_policy_state']['capability_issues'] = 0;
$GLOBALS['item_read_policy_state']['capability_calls'] = array();
$metadata_only = item_read_policy_item(
	array(
		'id'           => 11,
		'title'        => 'Visible metadata',
		'access_level' => 'public_view_private_access',
	)
);
$GLOBALS['wpdb']->versions = array( item_read_content_version( array( 'id' => 111, 'item_id' => 11 ) ) );
$metadata_only_response = item_read_policy_invoke( $service, 'enrich_items', array( array( $metadata_only ), array( 11 ), '', '', array(), true ) );
item_read_content_assert( 'Visible metadata' === $metadata_only_response[0]['title'], 'content denial retains root metadata' );
item_read_content_assert( false === $metadata_only_response[0]['capabilities']['read_content'] && is_bool( $metadata_only_response[0]['capabilities']['read_content'] ), 'metadata-only root reports a native false read-content capability' );
foreach ( array( 'versions', 'assets', 'translations', 'subtitles', 'transcripts' ) as $bucket ) {
	item_read_content_assert( array() === $metadata_only_response[0][ $bucket ], 'content denial empties root ' . $bucket );
}
foreach ( array( 'source_url', 'download_url', 'source_type', 'source_value', 'youtube_id' ) as $field ) {
	item_read_content_assert( null === $metadata_only_response[0][ $field ], 'content denial clears root ' . $field );
}
item_read_content_assert( 0 === (int) $GLOBALS['item_read_policy_state']['capability_issues'], 'denied root content issues no media capability' );
item_read_content_assert(
	array(
		'readable'     => false,
		'watchable'    => true,
		'downloadable' => true,
	) === $metadata_only_response[0]['content_summary'],
	'denied root exposes the path-free video content summary'
);

item_read_policy_reset();
$public_root          = item_read_policy_item(
	array(
		'id'           => 10,
		'access_level' => 'public',
	)
);
$public_root_response = item_read_policy_invoke( $service, 'enrich_items', array( array( $public_root ), array( 10 ), '', '', array(), true ) );
item_read_content_assert( true === $public_root_response[0]['capabilities']['read_content'] && is_bool( $public_root_response[0]['capabilities']['read_content'] ), 'ordinary public root reports native true content capability' );
item_read_content_assert(
	false === $public_root_response[0]['capabilities']['edit']
		&& false === $public_root_response[0]['capabilities']['delete']
		&& false === $public_root_response[0]['capabilities']['share']
		&& false === $public_root_response[0]['capabilities']['highlight'],
	'content capability preserves existing root edit/delete/share/highlight results'
);

// The summary is derived from the raw version rows before content denial strips
// them, while remaining conservative about source type, role, readiness, and
// source-value validity.
item_read_policy_reset();
$metadata_only_pdf = item_read_policy_item(
	array(
		'id'           => 13,
		'title'        => 'Readable PDF metadata',
		'access_level' => 'public_view_private_access',
	)
);
$GLOBALS['wpdb']->versions = array(
	item_read_content_version(
		array(
			'id'                => 213,
			'item_id'           => 13,
			'source_type'       => 'local_file',
			'source_value'      => 'opaque-pdf-locator',
			'file_type'         => 'application/pdf',
			'original_filename' => 'opaque-readable.pdf',
		)
	),
);
$metadata_only_pdf_response = item_read_policy_invoke( $service, 'enrich_items', array( array( $metadata_only_pdf ), array( 13 ), '', '', array(), true ) );
item_read_content_assert(
	array(
		'readable'     => true,
		'watchable'    => false,
		'downloadable' => true,
	) === $metadata_only_pdf_response[0]['content_summary'],
	'denied root exposes a readable PDF hint without content access'
);

item_read_policy_reset();
$metadata_only_video = item_read_policy_item(
	array(
		'id'           => 14,
		'title'        => 'Watchable video metadata',
		'access_level' => 'public_view_private_access',
	)
);
$GLOBALS['wpdb']->versions = array(
	item_read_content_version(
		array(
			'id'                => 214,
			'item_id'           => 14,
			'source_type'       => 'local_file',
			'source_value'      => 'opaque-video-locator',
			'file_type'         => 'video/mp4',
			'original_filename' => 'opaque-watchable.mp4',
		)
	),
);
$metadata_only_video_response = item_read_policy_invoke( $service, 'enrich_items', array( array( $metadata_only_video ), array( 14 ), '', '', array(), true ) );
item_read_content_assert(
	array(
		'readable'     => false,
		'watchable'    => true,
		'downloadable' => true,
	) === $metadata_only_video_response[0]['content_summary'],
	'denied root exposes a watchable video hint without content access'
);

item_read_policy_reset();
$metadata_only_download = item_read_policy_item(
	array(
		'id'           => 15,
		'title'        => 'Download-only metadata',
		'access_level' => 'public_view_private_access',
	)
);
$GLOBALS['wpdb']->versions = array(
	item_read_content_version(
		array(
			'id'                => 215,
			'item_id'           => 15,
			'source_type'       => 'google_drive',
			'source_value'      => 'opaque-download-locator',
			'file_type'         => 'application/octet-stream',
			'original_filename' => 'opaque-download.bin',
		)
	),
);
$metadata_only_download_response = item_read_policy_invoke( $service, 'enrich_items', array( array( $metadata_only_download ), array( 15 ), '', '', array(), true ) );
item_read_content_assert(
	array(
		'readable'     => false,
		'watchable'    => false,
		'downloadable' => true,
	) === $metadata_only_download_response[0]['content_summary'],
	'denied root exposes a download-only hint without content access'
);

item_read_policy_reset();
$metadata_only_ineligible = item_read_policy_item(
	array(
		'id'           => 16,
		'title'        => 'Ineligible content metadata',
		'access_level' => 'public_view_private_access',
	)
);
$GLOBALS['wpdb']->versions = array(
	item_read_content_version(
		array(
			'id'                => 216,
			'item_id'           => 16,
			'source_type'       => 'local_file',
			'source_value'      => 'opaque-subtitle-locator',
			'file_type'         => 'application/pdf',
			'original_filename' => 'opaque-subtitle.pdf',
			'version_role'      => 'subtitle',
		)
	),
	item_read_content_version(
		array(
			'id'                => 217,
			'item_id'           => 16,
			'source_value'      => 'opaque-transcript-locator',
			'file_type'         => 'video/mp4',
			'original_filename' => 'opaque-transcript.mp4',
			'version_role'      => 'transcript',
		)
	),
	item_read_content_version(
		array(
			'id'                => 218,
			'item_id'           => 16,
			'source_value'      => 'opaque-translation-locator',
			'file_type'         => 'application/epub+zip',
			'original_filename' => 'opaque-translation.epub',
			'version_role'      => 'translated_document',
		)
	),
	item_read_content_version(
		array(
			'id'                => 219,
			'item_id'           => 16,
			'source_value'      => 'opaque-unready-locator',
			'file_type'         => 'application/pdf',
			'original_filename' => 'opaque-unready.pdf',
			'readiness_status'  => 'processing',
		)
	),
	item_read_content_version(
		array(
			'id'                => 220,
			'item_id'           => 16,
			'source_value'      => 'undefined',
			'file_type'         => 'application/pdf',
			'original_filename' => 'opaque-invalid.pdf',
		)
	),
);
$metadata_only_ineligible_response = item_read_policy_invoke( $service, 'enrich_items', array( array( $metadata_only_ineligible ), array( 16 ), '', '', array(), true ) );
item_read_content_assert(
	array(
		'readable'     => false,
		'watchable'    => false,
		'downloadable' => false,
	) === $metadata_only_ineligible_response[0]['content_summary'],
	'subtitle transcript translated unready and invalid versions cannot set hints'
);

// Summary admission consumes canonical array rows, without the old object coercion.
$summary_array_version  = item_read_content_version(
	array(
		'source_type'       => 'local_file',
		'source_value'      => 'opaque-array-summary',
		'file_type'         => 'application/pdf',
		'original_filename' => 'canonical-summary.pdf',
	)
);
$summary_array_preimage = $summary_array_version;
$summary_object_row     = (object) $summary_array_version;
$summary_invalid        = item_read_policy_invoke( $service, 'build_content_summary', array( array( $summary_object_row, null, false, 'legacy-row' ) ) );
item_read_content_assert(
	array(
		'readable'     => false,
		'watchable'    => false,
		'downloadable' => false,
	) === $summary_invalid,
	'Noncanonical object and malformed rows cannot contribute content hints.'
);
$summary_canonical = item_read_policy_invoke( $service, 'build_content_summary', array( array( $summary_array_version, $summary_object_row, null ) ) );
item_read_content_assert(
	array(
		'readable'     => true,
		'watchable'    => false,
		'downloadable' => true,
	) === $summary_canonical,
	'A canonical array row retains its readable/downloadable hints among rejected rows.'
);
item_read_content_assert( $summary_array_preimage === $summary_array_version && $summary_array_preimage === (array) $summary_object_row, 'Content-hint projection leaves every input row unchanged.' );
$metadata_only_ineligible_serialized = wp_json_encode( $metadata_only_ineligible_response );
foreach (
	array(
		'opaque-subtitle-locator',
		'opaque-transcript-locator',
		'opaque-translation-locator',
		'opaque-unready-locator',
		'opaque-invalid.pdf',
	)
	 as $opaque_value ) {
	item_read_content_assert( false === strpos( $metadata_only_ineligible_serialized, $opaque_value ), 'denied summary response omits opaque value ' . $opaque_value );
}

// Multi-root list enrichment attaches child rows as auxiliary DTOs. Metadata
// admission is independent of each child's content admission, so this batch
// projection must never copy storage or delivery fields from the raw row.
$batch_sensitive_fields = array(
	'source_type', 'source_value', 'source_url', 'download_url', 'is_encrypted', 'youtube_id',
	'subtitle_source_type', 'subtitle_source_value', 'subtitle_language', 'subtitle_filename',
	'original_filename', 'sharing_token', 'thumbnail_id', 'thumbnail_gdrive_id',
	'thumbnail_path', 'og_thumbnail_id', 'og_image_path', 'source_metadata', 'source_hash',
	'content_revision', 'extra_data', 'author_id', 'translation_group_id', 'lms_mode',
	'post_to_activity', 'youtube_privacy', 'submission_reason', 'menu_order',
);
$batch_secret_values = array(
	'batch-child-301-local-source-secret',
	'batch-child-302-drive-source-secret',
	'batch-child-301-source-url-secret',
	'batch-child-301-download-url-secret',
	'batch-child-301-youtube-id-secret',
	'batch-child-301-subtitle-source-secret',
	'batch-child-301-subtitle-filename-secret.vtt',
	'batch-child-301-original-filename-secret.pdf',
	'batch-child-301-sharing-token-secret',
	'batch-child-301-thumbnail-drive-ref-secret',
	'batch-child-301-thumbnail-path-secret',
	'batch-child-301-og-image-path-secret',
	'batch-child-301-source-metadata-secret',
	'batch-child-301-source-hash-secret',
	'batch-child-301-extra-data-secret',
	'opaque-batch-share-token',
);

foreach ( array( 'anonymous' => false, 'editor' => true ) as $batch_actor => $is_editor ) {
	item_read_policy_reset();
	$GLOBALS['item_read_policy_state']['editor'] = $is_editor;
	$batch_children = array(
		item_read_content_batch_child_fixture( 301, 1, array( 'access_level' => 'public_view_private_access' ) ),
		item_read_content_batch_child_fixture(
			302,
			1,
			array(
				'source_type'  => 'google_drive',
				'source_value' => 'batch-child-302-drive-source-secret',
			)
		),
		item_read_content_batch_child_fixture(
			303,
			1,
			array(
				'visibility'    => 'private',
				'sharing_token' => 'opaque-batch-share-token',
			)
		),
		item_read_content_batch_child_fixture( 305, 1 ),
		item_read_content_batch_child_fixture( 304, 2 ),
	);
	$GLOBALS['wpdb']->children = $batch_children;
	$GLOBALS['wpdb']->child_types = array(
		(object) array(
			'item_id'           => 305,
			'term_id'           => 5,
			'slug'              => 'periodical-issue',
			'name'              => 'Periodical issue',
			'logical_archetype' => 'singular',
			'type_config'       => '',
			'media_type'        => 'document',
		),
	);

	if ( ! $is_editor ) {
		$metadata_only_child = (object) $batch_children[0];
		$metadata_decision = Free_Library_Policy_Service::decide_item_metadata_view( $metadata_only_child, '' );
		$content_decision = Free_Library_Policy_Service::decide_item_content_read( $metadata_only_child, '' );
		item_read_content_assert( ! empty( $metadata_decision['allowed'] ), 'anonymous batch child metadata is independently allowed' );
		item_read_content_assert( empty( $content_decision['allowed'] ), 'anonymous batch child content remains denied' );
		$token_child_decision = Free_Library_Policy_Service::decide_item_metadata_view( (object) $batch_children[2], '' );
		item_read_content_assert( empty( $token_child_decision['allowed'] ), 'anonymous wrong-token child metadata is denied' );
	}

	$batch_response = item_read_policy_invoke(
		$service,
		'enrich_items',
		array(
			array( item_read_policy_item( array( 'id' => 1 ) ), item_read_policy_item( array( 'id' => 2 ) ) ),
			array( 1, 2 ),
			'',
			'',
		)
	);
	$first_child_ids = array();
	$second_child_ids = array();
	foreach ( $batch_response[0]['auxiliary'] as $child ) {
		$child_data = (array) $child;
		$first_child_ids[] = (int) $child_data['id'];
	}
	foreach ( $batch_response[1]['auxiliary'] as $child ) {
		$child_data = (array) $child;
		$second_child_ids[] = (int) $child_data['id'];
	}
	$expected_first_child_ids = $is_editor ? array( 301, 302, 303 ) : array( 301, 302 );
	item_read_content_assert(
		$expected_first_child_ids === $first_child_ids,
		$batch_actor . ' batch children retain order while denied and periodical-issue rows are omitted'
	);
	item_read_content_assert( array( 304 ) === $second_child_ids, $batch_actor . ' second root retains its related child' );

	$first_child_by_id = array();
	foreach ( $batch_response[0]['auxiliary'] as $child ) {
		$child_data = (array) $child;
		$first_child_by_id[ (int) $child_data['id'] ] = $child_data;
	}
	foreach ( array( 'id', 'parent_id', 'title', 'description', 'slug', 'item_author', 'date_display', 'date_created', 'publisher', 'identifier_1' ) as $field ) {
		item_read_content_assert(
			array_key_exists( $field, $first_child_by_id[301] ),
			$batch_actor . ' child projection preserves metadata field ' . $field
		);
	}
	item_read_content_assert( 'Visible child metadata 301' === $first_child_by_id[301]['description'], $batch_actor . ' metadata-only child keeps its catalogue description' );
	foreach ( $first_child_by_id as $child_id => $child_data ) {
		foreach ( $batch_sensitive_fields as $field ) {
			item_read_content_assert( ! array_key_exists( $field, $child_data ), $batch_actor . ' batch child ' . $child_id . ' omits sensitive field ' . $field );
		}
	}
	$batch_serialized = wp_json_encode( $batch_response );
	foreach ( $batch_secret_values as $secret ) {
		item_read_content_assert( false === strpos( $batch_serialized, $secret ), $batch_actor . ' batch response omits raw storage marker ' . $secret );
	}
}

// The root token is consumed independently by both disclosure decisions. It
// permits the existing private response without becoming response data.
item_read_policy_reset();
$private_root = item_read_policy_item(
	array(
		'id'            => 12,
		'title'         => 'Private root',
		'visibility'    => 'private',
		'sharing_token' => 'opaque-root',
	)
);
$GLOBALS['wpdb']->versions = array(
	item_read_content_version( array( 'id' => 112, 'item_id' => 12, 'is_primary' => 1 ) ),
	item_read_content_version( array( 'id' => 113, 'item_id' => 12, 'source_value' => 'ZyXwVu98765', 'is_primary' => 0 ) ),
);
$private_denied = item_read_policy_invoke( $service, 'enrich_items', array( array( $private_root ), array( 12 ), 'wrong-token', '', array(), true ) );
item_read_content_assert( array() === $private_denied[0]['versions'], 'wrong token withholds private root versions' );
item_read_content_assert( false === $private_denied[0]['capabilities']['read_content'], 'wrong token reports no private root content access' );
item_read_content_assert( 0 === (int) $GLOBALS['item_read_policy_state']['capability_issues'], 'wrong token issues no media capability' );
$private_allowed = item_read_policy_invoke( $service, 'enrich_items', array( array( $private_root ), array( 12 ), 'opaque-root', '', array(), true ) );
item_read_content_assert( array( 112, 113 ) === array_column( $private_allowed[0]['versions'], 'id' ), 'correct token preserves version order' );
item_read_content_assert( true === $private_allowed[0]['capabilities']['read_content'] && is_bool( $private_allowed[0]['capabilities']['read_content'] ), 'exact private root token reports a native true read-content capability' );
item_read_content_assert(
	array(
		'readable'     => false,
		'watchable'    => true,
		'downloadable' => true,
	) === $private_allowed[0]['content_summary'],
	'allowed root exposes the same path-free content summary'
);
item_read_content_assert( false === strpos( wp_json_encode( $private_allowed ), 'opaque-root' ), 'root response never returns the share credential' );

// A direct token grants content on a private published item across the
// supported item/global access settings; it never becomes response data.
foreach (
	array(
		'members_only'                => 'members_only',
		'public_view_private_access'  => 'public_view_private_access',
		'global_members_only_default' => 'default',
	) as $token_case => $access_level
) {
	item_read_policy_reset();
	$GLOBALS['item_read_policy_state']['options']['free_library_catalogue_visibility'] = 'members_only';
	$GLOBALS['item_read_policy_state']['options']['free_library_access_visibility']    = 'members_only';
	$token                                   = 'opaque-private-' . $token_case;
	$root                                    = item_read_policy_item(
		array(
			'id'            => 90,
			'status'        => 'publish',
			'visibility'    => 'private',
			'access_level'  => $access_level,
			'sharing_token' => $token,
		)
	);
	$child                                   = item_read_policy_item(
		array(
			'id'            => 91,
			'parent_id'     => 90,
			'status'        => 'publish',
			'visibility'    => 'private',
			'access_level'  => $access_level,
			'sharing_token' => $token,
			'description'   => 'Permitted private child content',
		)
	);
	$GLOBALS['wpdb']->children_by_parent[90] = array( (array) $child );
	$root_response                           = item_read_policy_invoke( $service, 'enrich_items', array( array( $root ), array( 90 ), $token, '', array(), true ) );
	item_read_content_assert( true === $root_response[0]['capabilities']['read_content'] && is_bool( $root_response[0]['capabilities']['read_content'] ), 'exact private root token allows native content capability for ' . $token_case );
	item_read_content_assert( 1 === count( $root_response[0]['auxiliary'] ) && true === $root_response[0]['auxiliary'][0]['capabilities']['read_content'], 'exact private child token allows its native content capability for ' . $token_case );
	item_read_content_assert( false === strpos( wp_json_encode( $root_response ), $token ), 'private root/child response omits the bearer for ' . $token_case );
}
$GLOBALS['item_read_policy_state']['options']['free_library_catalogue_visibility'] = 'public';
$GLOBALS['item_read_policy_state']['options']['free_library_access_visibility']    = 'public';

// A token does not grant content on a public item whose policy requires a
// member; the path-free availability hint remains independent of that verdict.
item_read_policy_reset();
$public_member_only          = item_read_policy_item(
	array(
		'id'            => 92,
		'visibility'    => 'public',
		'access_level'  => 'public_view_private_access',
		'sharing_token' => 'opaque-public-token',
	)
);
$GLOBALS['wpdb']->versions   = array(
	item_read_content_version(
		array(
			'id'      => 192,
			'item_id' => 92,
		)
	),
);
$public_member_only_response = item_read_policy_invoke( $service, 'enrich_items', array( array( $public_member_only ), array( 92 ), 'opaque-public-token', '', array(), true ) );
item_read_content_assert( false === $public_member_only_response[0]['capabilities']['read_content'], 'public member-only content remains denied despite a matching stored token' );
item_read_content_assert( array() === $public_member_only_response[0]['versions'], 'public member-only token does not reveal media versions' );
item_read_content_assert( true === $public_member_only_response[0]['content_summary']['watchable'], 'public member-only content retains its independent watchability hint' );

// The two existing root checks can observe membership drift. Either mismatch
// must remain denied, with exactly those two evaluations and no related rows.
foreach (
	array(
		'allow_then_deny' => array( true, false ),
		'deny_then_allow' => array( false, true ),
	) as $drift_case => $membership_sequence
) {
	item_read_policy_reset();
	$GLOBALS['item_read_policy_state']['user_id']                = 101;
	$GLOBALS['item_read_policy_state']['member_access']          = true;
	$GLOBALS['item_read_policy_state']['membership_spy_enabled'] = true;
	$GLOBALS['item_read_policy_state']['membership_sequence']    = $membership_sequence;
	$GLOBALS['wpdb']->group_collection_ids                       = array( 201 );
	$group_item     = item_read_policy_item(
		array(
			'id'         => 93,
			'status'     => 'publish',
			'visibility' => 'private',
			'author_id'  => 7,
		)
	);
	$drift_response = item_read_policy_invoke( $service, 'enrich_items', array( array( $group_item ), array( 93 ), '', '', array(), true ) );
	item_read_content_assert( false === $drift_response[0]['capabilities']['read_content'] && is_bool( $drift_response[0]['capabilities']['read_content'] ), 'root membership drift fails closed for ' . $drift_case );
	item_read_content_assert(
		array(
			array(
				'user_id'  => 101,
				'group_id' => 201,
			),
			array(
				'user_id'  => 101,
				'group_id' => 201,
			),
		) === $GLOBALS['item_read_policy_state']['membership_calls'],
		'root content projection observes exactly its two existing membership checks for ' . $drift_case
	);
	item_read_content_assert( array() === $GLOBALS['item_read_policy_state']['membership_sequence'], 'both membership decisions consume the isolated sequence for ' . $drift_case );
}

// Structure is catalogue metadata. Non-structural auxiliary material is
// content, while explicit references retain their independent metadata gate.
item_read_policy_reset();
$container         = (object) array( 'id' => 201, 'archetype' => 'unit', 'title' => 'Outline unit' );
$resource          = (object) array( 'id' => 202, 'archetype' => 'singular', 'title' => 'Protected resource' );
$reference         = (object) array( 'id' => 203, 'title' => 'Reference metadata' );
$structured_denied = item_read_policy_invoke( $service, 'format_item_response', array( $metadata_only, array(), array(), array(), array( $container, $resource ), array( $reference ), null, '', '' ) );
item_read_content_assert( array( 201 ) === array_column( $structured_denied['structure'], 'id' ), 'content denial retains ordered structure' );
item_read_content_assert( array() === $structured_denied['auxiliary'], 'content denial withholds auxiliary resources' );
item_read_content_assert( false === $structured_denied['capabilities']['read_content'] && is_bool( $structured_denied['capabilities']['read_content'] ), 'direct formatter reports its native denied content verdict' );
item_read_content_assert( array( 203 ) === array_column( $structured_denied['references'], 'id' ), 'content denial retains independently authorized reference metadata' );
$structured_allowed = item_read_policy_invoke( $service, 'format_item_response', array( item_read_policy_item(), array(), array(), array(), array( $container, $resource ), array( $reference ), null, '', '' ) );
item_read_content_assert( array( 202 ) === array_column( $structured_allowed['auxiliary'], 'id' ), 'content allow retains auxiliary resources' );
item_read_content_assert( true === $structured_allowed['capabilities']['read_content'] && is_bool( $structured_allowed['capabilities']['read_content'] ), 'direct formatter reports its native allowed content verdict' );

// Recursive content denial preserves an ordered outline record but clears its
// teaching description, media, references, resources, and provider locators.
item_read_policy_reset();
$GLOBALS['item_read_policy_state']['capability_issues'] = 0;
$outline_child = item_read_policy_item(
	array(
		'id'           => 51,
		'parent_id'    => 1,
		'title'        => 'Outline child',
		'description'  => 'Protected teaching description',
		'subtitle_source_value' => 'recursive-subtitle-secret',
		'source_url' => 'recursive-source-url-secret',
		'original_filename' => 'recursive-private-filename.pdf',
		'access_level' => 'public_view_private_access',
	)
);
$GLOBALS['wpdb']->children = array( (array) $outline_child );
$GLOBALS['wpdb']->versions = array( item_read_content_version( array( 'id' => 151, 'item_id' => 51 ) ) );
$GLOBALS['wpdb']->child_types = array(
	(object) array( 'item_id' => 51, 'term_id' => 3, 'slug' => 'unit', 'name' => 'Unit', 'logical_archetype' => 'unit', 'type_config' => '', 'media_type' => 'video' ),
);
$GLOBALS['wpdb']->references = array(
	array_merge( (array) item_read_policy_item( array( 'id' => 61, 'title' => 'Child reference' ) ), array( 'parent_item_id' => 51 ) ),
);
$outline = item_read_policy_invoke( $service, 'get_related_materials_recursive', array( 1, 0, '', '' ) );
item_read_content_assert( 1 === count( $outline ) && 'unit' === $outline[0]->archetype, 'recursive denial retains the outline node' );
item_read_content_assert( '' === $outline[0]->description, 'recursive denial clears the teaching description' );
foreach ( array( 'versions', 'assets', 'translations', 'subtitles', 'resources', 'references' ) as $bucket ) {
	item_read_content_assert( array() === $outline[0]->{$bucket}, 'recursive denial empties ' . $bucket );
}
foreach ( array( 'download_url', 'url', 'source_type', 'source_value', 'youtube_id' ) as $field ) {
	item_read_content_assert( null === $outline[0]->{$field}, 'recursive denial clears ' . $field );
}
item_read_content_assert( false === $outline[0]->capabilities['read_content'] && is_bool( $outline[0]->capabilities['read_content'] ), 'recursive denied outline reports its own native false content capability' );
item_read_content_assert( 0 === (int) $GLOBALS['item_read_policy_state']['capability_issues'], 'denied recursive content issues no media capability' );
foreach ( array( 'recursive-subtitle-secret', 'recursive-source-url-secret', 'recursive-private-filename.pdf' ) as $secret ) {
	item_read_content_assert( false === strpos( wp_json_encode( $outline ), $secret ), 'recursive denial omits legacy locator ' . $secret );
}
item_read_content_assert( 'Outline child' === $outline[0]->title && 51 === (int) $outline[0]->id && isset( $outline[0]->permalink ), 'recursive denial preserves outline identity and navigation' );

// A denied parent's retained outline still carries each visible descendant's
// independently evaluated content verdict.
item_read_policy_reset();
$denied_parent                           = item_read_policy_item(
	array(
		'id'           => 53,
		'parent_id'    => 1,
		'title'        => 'Metadata-only parent',
		'access_level' => 'public_view_private_access',
	)
);
$allowed_descendant                      = item_read_policy_item(
	array(
		'id'           => 54,
		'parent_id'    => 53,
		'title'        => 'Public outline descendant',
		'access_level' => 'public',
	)
);
$GLOBALS['wpdb']->children               = array( (array) $denied_parent );
$GLOBALS['wpdb']->children_by_parent[53] = array( (array) $allowed_descendant );
$GLOBALS['wpdb']->child_types            = array(
	(object) array(
		'item_id'           => 53,
		'term_id'           => 3,
		'slug'              => 'unit',
		'name'              => 'Unit',
		'logical_archetype' => 'unit',
		'type_config'       => '',
		'media_type'        => 'document',
	),
	(object) array(
		'item_id'           => 54,
		'term_id'           => 4,
		'slug'              => 'unit',
		'name'              => 'Unit',
		'logical_archetype' => 'unit',
		'type_config'       => '',
		'media_type'        => 'document',
	),
);
$independent_outline                     = item_read_policy_invoke( $service, 'get_related_materials_recursive', array( 1, 0, '', '' ) );
item_read_content_assert( false === $independent_outline[0]->capabilities['read_content'], 'denied parent retains its own false content verdict' );
item_read_content_assert( 1 === count( $independent_outline[0]->structure ), 'denied parent retains the independently readable descendant outline' );
item_read_content_assert( true === $independent_outline[0]->structure[0]->capabilities['read_content'] && is_bool( $independent_outline[0]->structure[0]->capabilities['read_content'] ), 'descendant reports its own native true content verdict instead of inheriting parent denial' );

// Correct tokens still permit the legacy recursive material shape, and neither
// the child record nor the outer response serializes that bearer value.
item_read_policy_reset();
$private_child = item_read_policy_item(
	array(
		'id'            => 52,
		'parent_id'     => 1,
		'title'         => 'Private child',
		'description'   => 'Permitted description',
		'visibility'    => 'private',
		'sharing_token' => 'opaque-child-content',
	)
);
$GLOBALS['wpdb']->children = array( (array) $private_child );
$GLOBALS['wpdb']->versions = array( item_read_content_version( array( 'id' => 0, 'item_id' => 52 ) ) );
$GLOBALS['wpdb']->child_types = array(
	(object) array( 'item_id' => 52, 'term_id' => 3, 'slug' => 'unit', 'name' => 'Unit', 'logical_archetype' => 'unit', 'type_config' => '', 'media_type' => 'video' ),
);
$GLOBALS['wpdb']->references = array(
	array_merge( (array) item_read_policy_item( array( 'id' => 62, 'title' => 'Permitted reference' ) ), array( 'parent_item_id' => 52 ) ),
);
$private_outline_denied = item_read_policy_invoke( $service, 'get_related_materials_recursive', array( 1, 0, 'wrong-token', '' ) );
item_read_content_assert( array() === $private_outline_denied, 'wrong token omits the private child at its metadata gate' );
$private_outline = item_read_policy_invoke( $service, 'get_related_materials_recursive', array( 1, 0, 'opaque-child-content', '' ) );
item_read_content_assert( 'Permitted description' === $private_outline[0]->description, 'correct token retains child content' );
item_read_content_assert( true === $private_outline[0]->capabilities['read_content'] && is_bool( $private_outline[0]->capabilities['read_content'] ), 'exact private child token reports its own native true content capability' );
item_read_content_assert( 1 === count( $private_outline[0]->versions ) && 1 === count( $private_outline[0]->references ), 'correct token retains child media and references' );
$private_outer_response = item_read_policy_invoke( $service, 'enrich_items', array( array( item_read_policy_item() ), array( 1 ), 'opaque-child-content', '', array(), true ) );
item_read_content_assert( false === strpos( wp_json_encode( $private_outer_response ), 'opaque-child-content' ), 'public outer response never returns the recursive share credential' );

// Ambiguous external ownership never degrades into standalone content access.
$ambiguous = item_read_policy_item( array( 'id' => 81, 'lms_mode' => 1, 'extra_data' => '{"lms_course_id":' ) );
$ambiguous_decision = Free_Library_Policy_Service::decide_item_content_read( $ambiguous, 'opaque-never-returned' );
item_read_content_assert( false === $ambiguous_decision['allowed'], 'ambiguous LMS content fails closed' );
item_read_content_assert( false === strpos( wp_json_encode( $ambiguous_decision ), 'opaque-never-returned' ), 'content decision never returns the credential value' );

foreach ( array( 'ready', 'content-deny', 'unready', 'incompatible' ) as $scenario ) {
	item_read_content_run_lms_scenario( $scenario );
}

echo "Item-read content policy boundary regression passed.\n";
