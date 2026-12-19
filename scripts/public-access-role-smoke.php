<?php
/**
 * Read-only role/privacy smoke test for Free Library item reads.
 *
 * Usage:
 *   wp eval-file scripts/public-access-role-smoke.php
 *
 * The script switches only the current user inside this WP-CLI process. It
 * performs no persistent writes and emits no user or resource identifiers.
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	fwrite( STDERR, "Run this file with WP-CLI.\n" );
	exit( 1 );
}

/**
 * Fail with an operator-facing message.
 *
 * @param bool   $condition Assertion result.
 * @param string $message Failure message.
 * @return void
 */
function free_library_role_smoke_assert( $condition, $message ) {
	if ( $condition ) {
		return;
	}
	WP_CLI::error( $message );
}

/**
 * Find an account class without emitting its identity.
 *
 * @param string $class approved_member, restricted, or administrator.
 * @return int
 */
function free_library_role_smoke_user( $class ) {
	$user_ids = get_users(
		array(
			'number' => 500,
			'fields' => 'ID',
			'orderby'=> 'ID',
			'order'  => 'ASC',
		)
	);
	foreach ( $user_ids as $user_id ) {
		wp_set_current_user( (int) $user_id );
		$is_admin = free_library_is_editor_or_admin();
		$approved = function_exists( 'free_library_current_user_has_member_access' )
			? free_library_current_user_has_member_access()
			: is_user_logged_in();
		$current_class = $is_admin
			? 'administrator'
			: ( $approved ? 'approved_member' : 'restricted' );
		if ( $current_class === $class ) {
			return (int) $user_id;
		}
	}
	wp_set_current_user( 0 );
	return 0;
}

/**
 * Read an item through the production REST controller path.
 *
 * @param int    $item_id Item ID.
 * @param string $context REST context.
 * @return array{ok:bool,status:int,data:array<string,mixed>}
 */
function free_library_role_smoke_read( $item_id, $context = 'view' ) {
	$request = new WP_REST_Request( 'GET', '/free-library/v1/items/' . (int) $item_id );
	$request->set_url_params( array( 'id' => (int) $item_id ) );
	$request->set_param( 'context', $context );
	$result = ( new Free_Library_REST_Items_Controller() )->get_item( $request );
	if ( is_wp_error( $result ) ) {
		return array(
			'ok'     => false,
			'status' => (int) ( $result->get_error_data()['status'] ?? 500 ),
			'data'   => array(),
		);
	}
	$response = rest_ensure_response( $result );
	return array(
		'ok'     => $response->get_status() >= 200 && $response->get_status() < 300,
		'status' => (int) $response->get_status(),
		'data'   => (array) $response->get_data(),
	);
}

/**
 * Assert that an ordinary view payload contains no editor/storage internals.
 *
 * @param array<string,mixed> $data Payload.
 * @param string              $label Actor label.
 * @return void
 */
function free_library_role_smoke_assert_public_projection( $data, $label ) {
	$forbidden = array(
		'author_id',
		'sharing_token',
		'thumbnail_id',
		'thumbnail_gdrive_id',
		'thumbnail_path',
		'og_thumbnail_id',
		'og_image_path',
		'translation_group_id',
		'content_revision',
		'source_hash',
		'edit_status',
		'localizations',
		'post_to_activity',
		'youtube_privacy',
	);
	foreach ( $forbidden as $field ) {
		free_library_role_smoke_assert(
			! array_key_exists( $field, $data ),
			"{$label} view payload exposes {$field}."
		);
	}
	foreach ( (array) ( $data['extra_data'] ?? array() ) as $key => $value ) {
		unset( $value );
		$normalized = sanitize_key( (string) $key );
		free_library_role_smoke_assert(
			0 !== strpos( $normalized, 'lms_' )
				&& ! in_array( $normalized, array( 'source_edit_url', 'managed_by', 'projection_revision' ), true ),
			"{$label} view payload exposes operational extra_data."
		);
	}
}

$original_user_id = get_current_user_id();
$report = array();

try {
	global $wpdb;
	$items_table = Free_Library_Database::instance()->get_table_name( 'items' );
	$items = $wpdb->get_results(
		"SELECT id, visibility, access_level
		 FROM {$items_table}
		 WHERE status = 'publish'
		 ORDER BY id ASC
		 LIMIT 500"
	);
	free_library_role_smoke_assert( $items, 'No published Library items exist for the smoke test.' );

	$member_user_id = free_library_role_smoke_user( 'approved_member' );
	$admin_user_id  = free_library_role_smoke_user( 'administrator' );
	$restricted_user_id = free_library_role_smoke_user( 'restricted' );
	free_library_role_smoke_assert( $member_user_id > 0, 'No approved non-administrator account exists.' );
	free_library_role_smoke_assert( $admin_user_id > 0, 'No administrator account exists.' );

	$public_item_id = 0;
	$member_item_id = 0;
	$private_item_id = 0;
	foreach ( $items as $item ) {
		$item_id = (int) $item->id;
		if ( ! $public_item_id && 'public' === (string) $item->visibility ) {
			wp_set_current_user( 0 );
			$anonymous_candidate = free_library_role_smoke_read( $item_id );
			if ( $anonymous_candidate['ok'] ) {
				$public_item_id = $item_id;
			}
		}
		if ( ! $member_item_id && 'public' === (string) $item->visibility ) {
			wp_set_current_user( 0 );
			$anonymous_candidate = free_library_role_smoke_read( $item_id );
			wp_set_current_user( $member_user_id );
			$member_candidate = free_library_role_smoke_read( $item_id );
			if ( ! $anonymous_candidate['ok'] && $member_candidate['ok'] ) {
				$member_item_id = $item_id;
			}
		}
		if ( ! $private_item_id && 'private' === (string) $item->visibility ) {
			$private_item_id = $item_id;
		}
		if ( $public_item_id && $member_item_id && $private_item_id ) {
			break;
		}
	}

	free_library_role_smoke_assert( $public_item_id > 0, 'No anonymous-readable public item exists.' );

	wp_set_current_user( 0 );
	$anonymous_public = free_library_role_smoke_read( $public_item_id );
	free_library_role_smoke_assert( $anonymous_public['ok'], 'Anonymous user cannot read a public item.' );
	free_library_role_smoke_assert_public_projection( $anonymous_public['data'], 'Anonymous' );
	$report['anonymous'] = array(
		'public_item' => 'allowed',
		'projection'  => 'least-data',
	);

	if ( $restricted_user_id ) {
		wp_set_current_user( $restricted_user_id );
		$restricted_public = free_library_role_smoke_read( $public_item_id );
		free_library_role_smoke_assert( $restricted_public['ok'], 'Restricted account cannot read a public item.' );
		free_library_role_smoke_assert_public_projection( $restricted_public['data'], 'Restricted' );
		$report['restricted'] = array(
			'public_item' => 'allowed',
			'projection'  => 'least-data',
		);
	} else {
		$report['restricted'] = array( 'skipped' => 'No restricted account exists.' );
	}

	wp_set_current_user( $member_user_id );
	$member_public = free_library_role_smoke_read( $public_item_id );
	free_library_role_smoke_assert( $member_public['ok'], 'Approved member cannot read a public item.' );
	free_library_role_smoke_assert_public_projection( $member_public['data'], 'Approved member' );
	$report['approved_member'] = array(
		'public_item' => 'allowed',
		'projection'  => 'least-data',
	);

	if ( $member_item_id ) {
		wp_set_current_user( 0 );
		$anonymous_member_item = free_library_role_smoke_read( $member_item_id );
		free_library_role_smoke_assert( ! $anonymous_member_item['ok'], 'Anonymous user can read a member-gated item.' );
		if ( $restricted_user_id ) {
			wp_set_current_user( $restricted_user_id );
			$restricted_member_item = free_library_role_smoke_read( $member_item_id );
			free_library_role_smoke_assert( ! $restricted_member_item['ok'], 'Restricted account can read a member-gated item.' );
		}
		wp_set_current_user( $member_user_id );
		$member_item = free_library_role_smoke_read( $member_item_id );
		free_library_role_smoke_assert( $member_item['ok'], 'Approved member cannot read a member-gated item.' );
		free_library_role_smoke_assert_public_projection( $member_item['data'], 'Approved member' );
		$report['member_gated_item'] = array(
			'anonymous'       => 'denied',
			'restricted'      => $restricted_user_id ? 'denied' : 'not-tested',
			'approved_member' => 'allowed',
		);
	} else {
		$report['member_gated_item'] = array( 'skipped' => 'No member-gated public item exists.' );
	}

	wp_set_current_user( $admin_user_id );
	$admin_edit = free_library_role_smoke_read( $public_item_id, 'edit' );
	free_library_role_smoke_assert( $admin_edit['ok'], 'Administrator cannot read an item in edit context.' );
	foreach ( array( 'sharing_token', 'thumbnail_path', 'translation_group_id' ) as $editor_field ) {
		free_library_role_smoke_assert(
			array_key_exists( $editor_field, $admin_edit['data'] ),
			"Administrator edit payload is missing {$editor_field}."
		);
	}
	$report['administrator'] = array(
		'edit_context' => 'allowed',
		'projection'   => 'editor-complete',
	);

	if ( $private_item_id ) {
		wp_set_current_user( 0 );
		$anonymous_private = free_library_role_smoke_read( $private_item_id );
		free_library_role_smoke_assert( ! $anonymous_private['ok'], 'Anonymous user can read a private item.' );
		wp_set_current_user( $admin_user_id );
		$admin_private = free_library_role_smoke_read( $private_item_id );
		free_library_role_smoke_assert( $admin_private['ok'], 'Administrator cannot read a private item.' );
		$report['private_item'] = array(
			'anonymous'     => 'denied',
			'administrator' => 'allowed',
		);
	} else {
		$report['private_item'] = array( 'skipped' => 'No published private item exists.' );
	}
} finally {
	wp_set_current_user( $original_user_id );
}

WP_CLI::line( wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
