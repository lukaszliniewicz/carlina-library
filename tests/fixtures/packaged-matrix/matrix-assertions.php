<?php
/** Local-only assertions executed through WP-CLI against a fresh matrix row. */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}

function free_library_matrix_assert( $condition, $message ) {
	if ( ! $condition ) {
		fwrite( STDERR, "matrix assertion failed: {$message}\n" );
		exit( 1 );
	}
}

/**
 * Dispatch one JSON request through the installed plugin's real REST routes.
 *
 * @param string            $method          HTTP method.
 * @param string            $route           REST route.
 * @param array<mixed>|null $payload         Exact JSON body, or null for none.
 * @param int               $expected_status Expected HTTP status.
 * @return array<mixed>
 */
function free_library_matrix_rest_json( $method, $route, $payload = null, $expected_status = 200 ) {
	$request = new WP_REST_Request( $method, $route );
	if ( null !== $payload ) {
		$encoded = wp_json_encode( $payload );
		free_library_matrix_assert( is_string( $encoded ), "{$route} request could not be encoded" );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( $encoded );
	}
	$response = rest_do_request( $request );
	free_library_matrix_assert( $response instanceof WP_REST_Response, "{$route} did not return a REST response" );
	free_library_matrix_assert( $expected_status === $response->get_status(), "{$route} returned an unexpected status" );
	$data = $response->get_data();
	free_library_matrix_assert( is_array( $data ), "{$route} did not return an object-shaped payload" );
	return $data;
}

/**
 * Build the exact revision bindings shared by adoption stage commands.
 *
 * @param array<mixed> $operation Current protected operation response.
 * @return array<string,int|string>
 */
function free_library_matrix_adoption_bindings( $operation ) {
	free_library_matrix_assert(
		is_array( $operation )
			&& is_int( $operation['journal_revision'] ?? null )
			&& is_int( $operation['operation_revision'] ?? null )
			&& is_string( $operation['operation_id'] ?? null )
			&& is_string( $operation['plan_fingerprint'] ?? null ),
		'adoption response lacks exact revision bindings'
	);
	return array(
		'expected_journal_revision'   => $operation['journal_revision'],
		'expected_operation_revision' => $operation['operation_revision'],
		'operation_id'                => $operation['operation_id'],
		'plan_fingerprint'            => $operation['plan_fingerprint'],
	);
}

/**
 * @param array<mixed>  $operation      Current protected operation response.
 * @param string        $command         Exact command name.
 * @param int           $command_version Command version.
 * @param array<mixed>  $additional      Command-specific fields.
 * @return array<mixed>
 */
function free_library_matrix_adoption_command( $operation, $command, $command_version, $additional = array() ) {
	$payload = array_merge(
		array(
			'command'         => $command,
			'command_version' => $command_version,
		),
		free_library_matrix_adoption_bindings( $operation ),
		$additional
	);
	ksort( $payload );
	return $payload;
}

/**
 * @param array<mixed> $before                  Previous operation response.
 * @param array<mixed> $after                   New operation response.
 * @param int          $expected_command_version Expected command version.
 * @param string       $expected_status          Expected finite status.
 */
function free_library_matrix_assert_adoption_transition( $before, $after, $expected_command_version, $expected_status ) {
	free_library_matrix_assert(
		( $before['operation_id'] ?? null ) === ( $after['operation_id'] ?? null ),
		'adoption transition changed operation identity'
	);
	$before_command_version = $before['command_version'] ?? null;
	if ( $expected_command_version === $before_command_version ) {
		free_library_matrix_assert(
			( $before['plan_fingerprint'] ?? null ) === ( $after['plan_fingerprint'] ?? null ),
			'same-version adoption transition changed its plan fingerprint'
		);
	} else {
		free_library_matrix_assert(
			1 === $before_command_version
				&& 2 === $expected_command_version
				&& is_string( $after['plan_fingerprint'] ?? null )
				&& 1 === preg_match( '/^[a-f0-9]{64}$/', $after['plan_fingerprint'] )
				&& ( $before['plan_fingerprint'] ?? null ) !== $after['plan_fingerprint'],
			'page-aware command upgrade did not bind a new plan fingerprint'
		);
	}
	free_library_matrix_assert(
		is_int( $after['journal_revision'] ?? null )
			&& $after['journal_revision'] > $before['journal_revision']
			&& is_int( $after['operation_revision'] ?? null )
			&& $after['operation_revision'] > $before['operation_revision'],
		'adoption transition did not advance durable revisions'
	);
	free_library_matrix_assert(
		$expected_command_version === ( $after['command_version'] ?? null )
			&& $expected_status === ( $after['status'] ?? null ),
		'adoption transition returned an unexpected version or status'
	);
}

/**
 * Read an option directly from the database so a stale WordPress option cache
 * cannot turn an activation assertion into a false positive.
 *
 * @param string $option_name Option name.
 * @return array<string,string>|null
 */
function free_library_matrix_raw_option( $option_name ) {
	global $wpdb;
	$row = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT option_value, autoload FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
			$option_name
		),
		ARRAY_A
	);
	return is_array( $row ) ? $row : null;
}

/** @param string $logical_name Database logical table name. */
function free_library_matrix_table_exists( $logical_name ) {
	global $wpdb;
	$table = Free_Library_Database::instance()->get_table_name( $logical_name );
	if ( ! is_string( $table ) || '' === $table ) {
		return false;
	}
	return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
}

function free_library_matrix_assert_marker( $expected_status ) {
	$row = free_library_matrix_raw_option( 'free_library_installation_lifecycle' );
	free_library_matrix_assert( is_array( $row ), 'activation lifecycle marker is absent' );
	free_library_matrix_assert(
		is_string( $row['autoload'] ?? null )
			&& in_array( strtolower( $row['autoload'] ), array( 'no', 'off', 'auto-off' ), true ),
		'activation lifecycle marker is autoloaded'
	);
	$expected = array(
		'schema_version'   => 1,
		'origin'           => 'fresh_post_p2_06b',
		'bootstrap_status' => $expected_status,
	);
	free_library_matrix_assert(
		serialize( $expected ) === (string) ( $row['option_value'] ?? '' ),
		'activation lifecycle marker does not have the exact schema-v1 payload'
	);
}

function free_library_matrix_assert_storage_ready() {
	global $wpdb;
	foreach ( array( 'items', 'terms', 'authors', 'item_versions' ) as $logical_name ) {
		free_library_matrix_assert(
			free_library_matrix_table_exists( $logical_name ),
			"required {$logical_name} storage table is absent"
		);
	}
	$items            = Free_Library_Database::instance()->get_table_name( 'items' );
	$wpdb->last_error = '';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prove fresh installed schema under the exact packaged consumer.
	$historical_youtube = $wpdb->get_results( $wpdb->prepare( "SHOW COLUMNS FROM %i WHERE Field = 'youtube_id'", $items ), ARRAY_A );
	free_library_matrix_assert( '' === $wpdb->last_error && array() === $historical_youtube && 0 === $wpdb->num_rows, 'current activation recreated the historical YouTube alias' );
	$terms = Free_Library_Database::instance()->get_table_name( 'terms' );
	$book = $wpdb->get_row( $wpdb->prepare( "SELECT term_id, logical_archetype, media_type, type_config FROM {$terms} WHERE taxonomy = %s AND slug = %s LIMIT 1", 'type', 'book' ), ARRAY_A );
	$article = $wpdb->get_var( $wpdb->prepare( "SELECT term_id FROM {$terms} WHERE taxonomy = %s AND slug = %s LIMIT 1", 'type', 'article' ) );
	free_library_matrix_assert( is_array( $book ) && (int) ( $book['term_id'] ?? 0 ) > 0 && (int) $article > 0, 'default Book and Article terms are absent' );
	$book_config = json_decode( (string) ( $book['type_config'] ?? '' ), true );
	free_library_matrix_assert(
		'singular' === ( $book['logical_archetype'] ?? null )
			&& 'document' === ( $book['media_type'] ?? null )
			&& 'google_books_import' === ( $book_config['capabilities'][0] ?? null )
			&& 'ISBN' === ( $book_config['fields']['identifier_1']['label'] ?? null ),
		'default Book term did not receive the current rich bootstrap configuration'
	);
}

function free_library_matrix_assert_lifecycle_options( $expect_feature_defaults = false ) {
	$version = free_library_matrix_raw_option( 'free_library_version' );
	$pending = free_library_matrix_raw_option( 'free_library_localization_migration_pending' );
	free_library_matrix_assert( FREE_LIBRARY_VERSION === get_option( 'free_library_version', '' ), 'stored plugin version is not exact' );
	free_library_matrix_assert( 'no' === get_option( 'free_library_localization_migration_pending', '' ), 'localization migration remains pending' );
	free_library_matrix_assert( is_array( $version ) && is_array( $pending ), 'required lifecycle options are not persisted' );
	foreach ( array( 'free_library_localization_enabled', 'free_library_variant_player_enabled' ) as $flag ) {
		$raw = free_library_matrix_raw_option( $flag );
		if ( $expect_feature_defaults ) {
			free_library_matrix_assert( is_array( $raw ), "{$flag} option is absent on the legacy activation path" );
			free_library_matrix_assert( (string) maybe_serialize( false ) === (string) ( $raw['option_value'] ?? '' ), "{$flag} option does not use WordPress's exact false encoding" );
		} else {
			free_library_matrix_assert( null === $raw, "{$flag} option was written by marked activation" );
		}
		free_library_matrix_assert( false === (bool) get_option( $flag, false ), "{$flag} option does not project to false through its disabled default" );
	}
	free_library_matrix_assert( false !== wp_next_scheduled( 'free_library_daily_gc' ), 'daily garbage-collection cron is not scheduled' );
	free_library_matrix_assert( false !== wp_next_scheduled( 'free_library_refresh_google_tokens' ), 'Google token refresh cron is not scheduled' );
}

function free_library_matrix_assert_no_catalogue_mutation() {
	global $wpdb;
	free_library_matrix_assert( null === free_library_matrix_raw_option( 'free_library_page_id' ), 'fresh activation wrote free_library_page_id' );
	free_library_matrix_assert( null === free_library_matrix_raw_option( 'free_library_needs_flush' ), 'fresh activation wrote free_library_needs_flush' );
	$shortcode_pages = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'page' AND post_content LIKE '%[free_library%'" );
	$user_one_pages = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'page' AND post_author = 1 AND post_content LIKE '%[free_library%'" );
	free_library_matrix_assert( 0 === $shortcode_pages, 'fresh activation created a [free_library] page' );
	free_library_matrix_assert( 0 === $user_one_pages, 'fresh activation created a Library page authored by user 1' );
	$rules = get_option( 'rewrite_rules', array() );
	$encoded_rules = strtolower( wp_json_encode( is_array( $rules ) ? $rules : array() ) );
	free_library_matrix_assert( false === strpos( $encoded_rules, 'free_library' ) && false === strpos( $encoded_rules, 'free-library' ), 'fresh activation mutated Library rewrite rules' );
}

function free_library_matrix_public_rest_item() {
	wp_set_current_user( 1 );
	do_action( 'rest_api_init' );
	$request = new WP_REST_Request( 'POST', '/free-library/v1/items' );
	$request->set_body_params( array(
		'title'        => 'Packaged matrix public item',
		'type_slug'    => 'book',
		'access_level' => 'public',
		'visibility'   => 'public',
		'status'       => 'publish',
		'language'     => 'en',
	) );
	$response = rest_do_request( $request );
	free_library_matrix_assert( $response instanceof WP_REST_Response, 'public item REST request did not return a response' );
	free_library_matrix_assert( 201 === $response->get_status(), 'public item REST request did not create an item' );
	$data = $response->get_data();
	free_library_matrix_assert( is_array( $data ) && (int) ( $data['id'] ?? 0 ) > 0, 'public item response lacks an item id' );
	$item = free_library_get_item_for_permissions( (int) $data['id'] );
	free_library_matrix_assert( is_object( $item ), 'created public item is not readable' );
	$metadata = Free_Library_Policy_Service::decide_item_metadata_view( $item, '' );
	free_library_matrix_assert( ! empty( $metadata['allowed'] ), 'public item does not satisfy canonical metadata policy' );
	$index = Free_Library_Policy_Service::decide_item_index( $item );
	free_library_matrix_assert( ! empty( $index['allowed'] ) && 'item_index_allowed' === $index['reason']['code'], 'public item does not satisfy canonical index policy' );

	wp_set_current_user( 0 );
	$list_response = rest_do_request( new WP_REST_Request( 'GET', '/free-library/v1/items' ) );
	free_library_matrix_assert( $list_response instanceof WP_REST_Response && 200 === $list_response->get_status(), 'anonymous catalogue request failed' );
	$listed_ids = array_map(
		static function ( $listed_item ) {
			return is_array( $listed_item ) ? (int) ( $listed_item['id'] ?? 0 ) : 0;
		},
		(array) $list_response->get_data()
	);
	free_library_matrix_assert( in_array( (int) $data['id'], $listed_ids, true ), 'public item is absent from the anonymous catalogue' );

	return (int) $data['id'];
}

/**
 * Prove the protected setup/public-copy/page journey in the neutral package.
 * This deliberately stops before the deferred next-request rewrite flush; a
 * browser root/subpath bootstrap remains separate Phase 4 evidence.
 *
 * @return int Adopted catalogue page ID.
 */
function free_library_matrix_fresh_setup_journey() {
	global $wpdb;

	$identity = array(
		'kind' => 'personal',
		'name' => 'Matrix Research Library',
		'slug' => 'matrix-research-library',
	);
	$presentation = array(
		'catalogue_name'    => 'Matrix Reading Room',
		'catalogue_summary' => 'A neutral packaged catalogue configured through protected setup.',
	);

	wp_set_current_user( 0 );
	$denied = free_library_matrix_rest_json( 'GET', '/free-library/v1/setup/state', null, 401 );
	free_library_matrix_assert( 'rest_not_logged_in' === ( $denied['code'] ?? null ), 'anonymous setup read did not fail at the authentication boundary' );

	$actor_id = wp_insert_user(
		array(
			'user_login' => 'matrix_setup_actor',
			'user_pass'  => wp_generate_password( 32, true, true ),
			'user_email' => 'matrix-setup@example.invalid',
			'role'       => 'administrator',
		)
	);
	free_library_matrix_assert( ! is_wp_error( $actor_id ) && (int) $actor_id > 1, 'distinct setup administrator could not be created' );
	$actor_id = (int) $actor_id;
	wp_set_current_user( $actor_id );
	free_library_matrix_assert( current_user_can( 'manage_options' ) && current_user_can( 'publish_pages' ), 'setup actor lacks administrator/page authority' );

	$initial_state = free_library_matrix_rest_json( 'GET', '/free-library/v1/setup/state' );
	free_library_matrix_assert(
		0 === ( $initial_state['revision'] ?? null )
			&& 'legacy' === ( $initial_state['configuration_source'] ?? null )
			&& 'legacy' === ( $initial_state['installation']['setup_status'] ?? null )
			&& 'legacy' === ( $initial_state['installation']['compatibility_profile'] ?? null ),
		'fresh setup state was not the exact revision-zero legacy envelope'
	);
	$initial_presentation = free_library_matrix_rest_json( 'GET', '/free-library/v1/setup/presentation' );
	free_library_matrix_assert(
		0 === ( $initial_presentation['revision'] ?? null )
			&& false === ( $initial_presentation['configured'] ?? null )
			&& null === ( $initial_presentation['presentation'] ?? null ),
		'fresh public presentation was not the exact unconfigured envelope'
	);

	$configured_state = free_library_matrix_rest_json(
		'PUT',
		'/free-library/v1/setup/state',
		array(
			'command'           => 'installation_context.replace',
			'command_version'   => 1,
			'expected_revision' => 0,
			'installation'      => array(
				'setup_status'         => 'configured',
				'compatibility_profile' => 'neutral',
				'identity'             => $identity,
			),
		)
	);
	free_library_matrix_assert(
		1 === ( $configured_state['revision'] ?? null )
			&& 'explicit' === ( $configured_state['configuration_source'] ?? null )
			&& array(
				'setup_status'         => 'configured',
				'compatibility_profile' => 'neutral',
				'identity'             => $identity,
			) === ( $configured_state['installation'] ?? null ),
		'protected installation-context replacement was not exact'
	);

	$configured_presentation = free_library_matrix_rest_json(
		'PUT',
		'/free-library/v1/setup/presentation',
		array(
			'command'           => 'public_presentation.replace',
			'command_version'   => 1,
			'expected_revision' => 0,
			'presentation'      => $presentation,
		)
	);
	free_library_matrix_assert(
		1 === ( $configured_presentation['revision'] ?? null )
			&& true === ( $configured_presentation['configured'] ?? null )
			&& $presentation === ( $configured_presentation['presentation'] ?? null ),
		'protected public-presentation replacement was not exact'
	);

	$preview = free_library_matrix_rest_json(
		'POST',
		'/free-library/v1/setup/adoption/preview',
		array(
			'command'                 => 'installation_adoption.preview',
			'command_version'         => 1,
			'expected_setup_revision' => 1,
			'preset_id'               => 'personal_vault',
			'exposure_choices'        => array(),
		)
	);
	free_library_matrix_assert(
		1 === ( $preview['command_version'] ?? null )
			&& 1 === ( $preview['expected_setup_revision'] ?? null )
			&& 'personal_vault' === ( $preview['preset_id'] ?? null )
			&& 'previewed' === ( $preview['status'] ?? null )
			&& 'not_issued_preview_only' === ( $preview['confirmation_posture'] ?? null ),
		'protected adoption preview was not the exact review-only operation'
	);

	$visibility_confirmation = free_library_matrix_rest_json(
		'POST',
		'/free-library/v1/setup/adoption/confirm',
		free_library_matrix_adoption_command(
			$preview,
			'installation_adoption.confirm',
			1,
			array( 'action' => 'apply_visibility' )
		)
	);
	free_library_matrix_assert_adoption_transition( $preview, $visibility_confirmation, 1, 'confirmation_issued' );
	$visibility_token = $visibility_confirmation['confirmation_token'] ?? null;
	free_library_matrix_assert(
		true === ( $visibility_confirmation['apply_ready'] ?? null )
			&& 'issued_once' === ( $visibility_confirmation['confirmation_posture'] ?? null )
			&& is_string( $visibility_token )
			&& '' !== $visibility_token,
		'visibility confirmation did not issue one in-memory token'
	);
	$visibility_applied = free_library_matrix_rest_json(
		'POST',
		'/free-library/v1/setup/adoption/apply-visibility',
		free_library_matrix_adoption_command(
			$visibility_confirmation,
			'installation_adoption.apply_visibility',
			1,
			array( 'confirmation_token' => $visibility_token )
		)
	);
	unset( $visibility_token );
	free_library_matrix_assert_adoption_transition( $visibility_confirmation, $visibility_applied, 1, 'awaiting_next_step' );
	free_library_matrix_assert(
		'verified' === ( $visibility_applied['verification']['status'] ?? null )
			&& 'available' === ( $visibility_applied['rollback']['status'] ?? null )
			&& 'members_only' === get_option( 'free_library_catalogue_visibility' )
			&& 'members_only' === get_option( 'free_library_access_visibility' ),
		'personal-vault visibility stage was not applied and verified exactly'
	);

	$page_prepared = free_library_matrix_rest_json(
		'POST',
		'/free-library/v1/setup/adoption/prepare-catalogue-page',
		free_library_matrix_adoption_command(
			$visibility_applied,
			'installation_adoption.prepare_catalogue_page',
			1,
			array( 'page_choice' => array( 'kind' => 'create_new' ) )
		)
	);
	free_library_matrix_assert_adoption_transition( $visibility_applied, $page_prepared, 2, 'awaiting_next_step' );
	free_library_matrix_assert(
		'create_new' === ( $page_prepared['catalogue_page']['choice']['kind'] ?? null )
			&& null === ( $page_prepared['catalogue_page']['page'] ?? null )
			&& 'planned' === ( $page_prepared['catalogue_page']['status'] ?? null )
			&& 'not_available' === ( $page_prepared['catalogue_page']['rollback']['status'] ?? null ),
		'catalogue-page choice was not durably prepared before confirmation'
	);

	$page_confirmation = free_library_matrix_rest_json(
		'POST',
		'/free-library/v1/setup/adoption/confirm',
		free_library_matrix_adoption_command(
			$page_prepared,
			'installation_adoption.confirm',
			1,
			array( 'action' => 'apply_catalogue_page' )
		)
	);
	free_library_matrix_assert_adoption_transition( $page_prepared, $page_confirmation, 2, 'confirmation_issued' );
	$page_token = $page_confirmation['confirmation_token'] ?? null;
	free_library_matrix_assert( is_string( $page_token ) && '' !== $page_token, 'catalogue-page confirmation did not issue one in-memory token' );
	$page_applied = free_library_matrix_rest_json(
		'POST',
		'/free-library/v1/setup/adoption/apply-catalogue-page',
		free_library_matrix_adoption_command(
			$page_confirmation,
			'installation_adoption.apply_catalogue_page',
			2,
			array( 'confirmation_token' => $page_token )
		)
	);
	unset( $page_token );
	free_library_matrix_assert_adoption_transition( $page_confirmation, $page_applied, 2, 'awaiting_next_step' );
	free_library_matrix_assert(
		'verified' === ( $page_applied['catalogue_page']['status'] ?? null )
			&& 'verified' === ( $page_applied['catalogue_page']['verification']['status'] ?? null )
			&& 'available' === ( $page_applied['catalogue_page']['rollback']['status'] ?? null )
			&& 'not_available' === ( $page_applied['rollback']['status'] ?? null ),
		'confirmed catalogue-page stage was not applied and verified exactly'
	);

	$adoption_status = free_library_matrix_rest_json( 'GET', '/free-library/v1/setup/adoption' );
	free_library_matrix_assert(
		2 === ( $adoption_status['command_version'] ?? null )
			&& ( $page_applied['operation_id'] ?? null ) === ( $adoption_status['active_operation']['operation_id'] ?? null )
			&& 'verified' === ( $adoption_status['active_operation']['catalogue_page']['status'] ?? null ),
		'protected adoption readback did not retain the verified page operation'
	);

	$page_id = (int) get_option( 'free_library_page_id', 0 );
	$page = $page_id > 0 ? get_post( $page_id ) : null;
	free_library_matrix_assert( $page instanceof WP_Post, 'adopted catalogue page does not resolve' );
	free_library_matrix_assert(
		'page' === $page->post_type
			&& 'publish' === $page->post_status
			&& '[free_library]' === $page->post_content
			&& 'Catalogue' === $page->post_title
			&& $actor_id === (int) $page->post_author
			&& 1 !== (int) $page->post_author,
		'adopted catalogue page does not retain the fixed content, title, state, and operation actor'
	);
	$marker = get_post_meta( $page_id, Free_Library_Setup_Adoption_Page::PROVENANCE_META, true );
	free_library_matrix_assert( is_string( $marker ) && 1 === preg_match( '/^fl_adopt_catalogue_[a-f0-9]{32}$/', $marker ), 'created page lacks its private deterministic provenance' );
	$marker_count = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s",
			Free_Library_Setup_Adoption_Page::PROVENANCE_META,
			$marker
		)
	);
	free_library_matrix_assert( 1 === $marker_count, 'created page provenance is not unique' );
	free_library_matrix_assert( (string) get_permalink( $page_id ) === free_library_get_catalogue_url(), 'adopted page is not the canonical catalogue URL' );
	$needs_flush = free_library_matrix_raw_option( 'free_library_needs_flush' );
	free_library_matrix_assert( is_array( $needs_flush ) && 'true' === ( $needs_flush['option_value'] ?? null ), 'page adoption did not schedule the compatible next-request rewrite flush' );

	$state_readback = free_library_matrix_rest_json( 'GET', '/free-library/v1/setup/state' );
	$presentation_readback = free_library_matrix_rest_json( 'GET', '/free-library/v1/setup/presentation' );
	free_library_matrix_assert( 1 === ( $state_readback['revision'] ?? null ) && $identity === ( $state_readback['installation']['identity'] ?? null ), 'protected identity readback changed after adoption' );
	free_library_matrix_assert( 1 === ( $presentation_readback['revision'] ?? null ) && $presentation === ( $presentation_readback['presentation'] ?? null ), 'protected public-copy readback changed after adoption' );

	$public_presentation = Free_Library_Public_Presentation::public_projection();
	free_library_matrix_assert( is_array( $public_presentation ) && array( 'catalogue_name', 'catalogue_summary' ) === array_keys( $public_presentation ), 'public presentation projection exposed protected state' );
	free_library_matrix_assert( $presentation === $public_presentation, 'public presentation projection changed configured copy' );
	$public_runtime = Free_Library_Installation_Context::get_public_runtime();
	free_library_matrix_assert( ! array_key_exists( 'identity', $public_runtime ) && ! array_key_exists( 'revision', $public_runtime ), 'public installation runtime leaked protected identity or revision' );
	free_library_matrix_assert( 'configured' === ( $public_runtime['setup_status'] ?? null ) && 'neutral' === ( $public_runtime['compatibility_profile'] ?? null ), 'public installation runtime lost its non-sensitive configured profile' );

	wp_set_current_user( 0 );
	$shortcode = do_shortcode( '[free_library]' );
	free_library_matrix_assert(
		false !== strpos( $shortcode, $presentation['catalogue_name'] )
			&& false !== strpos( $shortcode, $presentation['catalogue_summary'] ),
		'catalogue noscript fallback did not consume explicit public copy'
	);
	free_library_matrix_assert(
		false === strpos( $shortcode, $identity['name'] )
			&& false === strpos( $shortcode, $identity['slug'] ),
		'catalogue noscript fallback leaked private installation identity'
	);

	return $page_id;
}

/** Assert the committed host gateway fixture classes and v1 contracts are active. */
function free_library_matrix_assert_iarf_gateway_provenance() {
	foreach ( array( 'IARF_LMS_Library_Gateway', 'IARF_LMS_Library_Authoring_Gateway' ) as $gateway ) {
		free_library_matrix_assert( class_exists( $gateway, false ), "{$gateway} was not loaded by the gateway fixture" );
		$reflection = new ReflectionClass( $gateway );
		free_library_matrix_assert( false !== strpos( str_replace( '\\', '/', (string) $reflection->getFileName() ), '/iarf-lms-gateway-fixture/inc/lms/services/' ), "{$gateway} did not originate in the disposable fixture" );
		free_library_matrix_assert( 1 === $gateway::contract_version(), "{$gateway} contract is not v1" );
	}
}

/** Assert healthy gateway projection and authoring behavior for the fixture row. */
function free_library_matrix_assert_iarf_gateway() {
	free_library_matrix_assert_iarf_gateway_provenance();
	$db_version = free_library_matrix_raw_option( 'iarf_lms_db_version' );
	free_library_matrix_assert(
		is_array( $db_version )
			&& '1.0.0' === ( $db_version['option_value'] ?? null )
			&& '1.0.0' === IARF_LMS_DB_Installer::db_version(),
		'gateway fixture schema version is not the exact 1.0.0 version'
	);

	foreach ( array( 'IARF_LMS_Library_Gateway', 'IARF_LMS_Library_Authoring_Gateway' ) as $gateway ) {
		$readiness = $gateway::readiness();
		free_library_matrix_assert(
			is_array( $readiness )
				&& true === ( $readiness['ready'] ?? null )
				&& 'ready' === ( $readiness['status'] ?? null )
				&& 'ready' === ( $readiness['reason'] ?? null )
				&& 1 === ( $readiness['contract_version'] ?? null ),
			"{$gateway} is not ready"
		);
	}

	$projection = Free_Library_LMS_Adapter::authorize_projection( 73, 'overview', 1 );
	free_library_matrix_assert( 'allow' === ( $projection['decision'] ?? null ) && 'gateway' === ( $projection['source'] ?? null ), 'projection adapter did not use the gateway allow decision' );
	$canonical = Free_Library_LMS_Adapter::canonical_url( 73, 1 );
	free_library_matrix_assert( 'allow' === ( $canonical['decision'] ?? null ) && 'gateway' === ( $canonical['source'] ?? null ) && false !== strpos( (string) ( $canonical['url'] ?? '' ), 'matrix-lms/course-73' ), 'canonical projection URL did not come from the gateway' );
	$operation = Free_Library_LMS_Authoring_Adapter::authorize_library_operation( 'lms_item_create', 1 );
	free_library_matrix_assert( 'allow' === ( $operation['decision'] ?? null ) && 'gateway' === ( $operation['source'] ?? null ), 'authoring operation did not use the gateway allow decision' );
	$preflight = Free_Library_LMS_Authoring_Adapter::preflight_media_upload( 73, 'course', 73, 'main', 'en', 'original', 91, 1 );
	free_library_matrix_assert( 'allow' === ( $preflight['decision'] ?? null ) && 'gateway' === ( $preflight['source'] ?? null ), 'media upload preflight did not use the gateway allow decision' );
	$translated_preflight = Free_Library_LMS_Authoring_Adapter::preflight_media_upload( 73, 'attachment', 7, 'translated_document', 'en', 'original', 91, 1 );
	free_library_matrix_assert(
		'deny' === ( $translated_preflight['decision'] ?? null )
			&& 'invalid_media_role' === ( $translated_preflight['reason'] ?? null )
			&& 'gateway' === ( $translated_preflight['source'] ?? null )
			&& 0 === ( $translated_preflight['source_version_id'] ?? null )
			&& 0 === ( $translated_preflight['current_revision'] ?? null )
			&& 91 === ( $translated_preflight['expected_revision'] ?? null )
			&& 73 === ( $translated_preflight['course_id'] ?? null )
			&& 'attachment' === ( $translated_preflight['entity_type'] ?? null )
			&& 7 === ( $translated_preflight['entity_id'] ?? null )
			&& 'translated_document' === ( $translated_preflight['role'] ?? null )
			&& 'en' === ( $translated_preflight['language_code'] ?? null )
			&& 'original' === ( $translated_preflight['timeline_group'] ?? null )
			&& 1 === ( $translated_preflight['contract_version'] ?? null ),
		'retired translated-document upload did not preserve the gateway refusal, zero source grant, and exact request identity'
	);
}

/** Assert both gateway adapters fail closed while the schema version is behind. */
function free_library_matrix_assert_iarf_gateway_unready() {
	$db_version = free_library_matrix_raw_option( 'iarf_lms_db_version' );
	free_library_matrix_assert(
		is_array( $db_version ) && '0.0.0' === ( $db_version['option_value'] ?? null ),
		'raw gateway schema version option is not 0.0.0'
	);
	free_library_matrix_assert_iarf_gateway_provenance();

	foreach ( array( 'IARF_LMS_Library_Gateway', 'IARF_LMS_Library_Authoring_Gateway' ) as $gateway ) {
		$readiness = $gateway::readiness();
		free_library_matrix_assert(
			is_array( $readiness )
				&& false === ( $readiness['ready'] ?? null )
				&& 'schema_unready' === ( $readiness['status'] ?? null )
				&& 'db_version_behind' === ( $readiness['reason'] ?? null )
				&& '0.0.0' === ( $readiness['installed_db_version'] ?? null )
				&& '1.0.0' === ( $readiness['required_db_version'] ?? null )
				&& 1 === ( $readiness['contract_version'] ?? null ),
			"{$gateway} did not report the expected schema-unready state"
		);
	}

	$projection = Free_Library_LMS_Adapter::authorize_projection( 73, 'overview', 1 );
	free_library_matrix_assert(
		'unavailable' === ( $projection['decision'] ?? null )
			&& 'db_version_behind' === ( $projection['reason'] ?? null )
			&& 'none' === ( $projection['source'] ?? null )
			&& 73 === ( $projection['course_id'] ?? null )
			&& 0 === ( $projection['published_revision_id'] ?? null ),
		'unready projection adapter did not fail closed with the gateway version reason'
	);
	$canonical = Free_Library_LMS_Adapter::canonical_url( 73, 1 );
	free_library_matrix_assert(
		'unavailable' === ( $canonical['decision'] ?? null )
			&& 'db_version_behind' === ( $canonical['reason'] ?? null )
			&& 'none' === ( $canonical['source'] ?? null )
			&& 73 === ( $canonical['course_id'] ?? null )
			&& 0 === ( $canonical['published_revision_id'] ?? null )
			&& '' === ( $canonical['url'] ?? null ),
		'unready canonical URL adapter did not fail closed with an empty URL'
	);
	$operation = Free_Library_LMS_Authoring_Adapter::authorize_library_operation( 'lms_item_create', 1 );
	free_library_matrix_assert(
		'unavailable' === ( $operation['decision'] ?? null )
			&& 'schema_unready' === ( $operation['reason'] ?? null )
			&& 'none' === ( $operation['source'] ?? null )
			&& 'lms_item_create' === ( $operation['action'] ?? null )
			&& 1 === ( $operation['contract_version'] ?? null ),
		'unready authoring operation did not fail closed with its exact identity'
	);
	$preflight = Free_Library_LMS_Authoring_Adapter::preflight_media_upload( 73, 'course', 73, 'main', 'en', 'original', 91, 1 );
	free_library_matrix_assert(
		'unavailable' === ( $preflight['decision'] ?? null )
			&& 'schema_unready' === ( $preflight['reason'] ?? null )
			&& 'none' === ( $preflight['source'] ?? null )
			&& 0 === ( $preflight['source_version_id'] ?? null )
			&& 0 === ( $preflight['current_revision'] ?? null )
			&& 73 === ( $preflight['course_id'] ?? null )
			&& 'course' === ( $preflight['entity_type'] ?? null )
			&& 73 === ( $preflight['entity_id'] ?? null )
			&& 'main' === ( $preflight['role'] ?? null )
			&& 'en' === ( $preflight['language_code'] ?? null )
			&& 'original' === ( $preflight['timeline_group'] ?? null )
			&& 91 === ( $preflight['expected_revision'] ?? null )
			&& 1 === ( $preflight['contract_version'] ?? null ),
		'unready media preflight did not fail closed with its exact identity'
	);
}

function free_library_matrix_assert_legacy_catalogue() {
	global $wpdb;
	free_library_matrix_assert( null === free_library_matrix_raw_option( 'free_library_installation_lifecycle' ), 'legacy activation unexpectedly created a fresh lifecycle marker' );
	$sentinel = free_library_matrix_raw_option( 'free_library_matrix_legacy_sentinel' );
	free_library_matrix_assert( is_array( $sentinel ) && 'packaged-matrix-legacy' === $sentinel['option_value'], 'legacy sentinel was not retained' );
	$page_id = (int) get_option( 'free_library_page_id', 0 );
	$page = $page_id > 0 ? get_post( $page_id ) : null;
	free_library_matrix_assert( $page instanceof WP_Post, 'legacy activation did not create a catalogue page' );
	free_library_matrix_assert( 'page' === $page->post_type && 'publish' === $page->post_status, 'legacy catalogue page is not published' );
	free_library_matrix_assert( 1 === (int) $page->post_author, 'legacy catalogue page is not authored by user 1' );
	free_library_matrix_assert( false !== strpos( (string) $page->post_content, '[free_library]' ), 'legacy catalogue page does not contain the shortcode' );
	free_library_matrix_assert( (string) get_permalink( $page_id ) === free_library_get_catalogue_url(), 'legacy catalogue bootstrap did not resolve its configured page' );
	$rules = get_option( 'rewrite_rules', array() );
	$slug = strtolower( (string) $page->post_name );
	$has_catalogue_rule = false;
	foreach ( is_array( $rules ) ? $rules : array() as $rule => $target ) {
		if ( false !== strpos( strtolower( (string) $rule ), $slug ) ) {
			$has_catalogue_rule = true;
			break;
		}
	}
	free_library_matrix_assert( $has_catalogue_rule, 'legacy activation did not flush a rewrite rule for the configured catalogue slug' );
}

$row = getenv( 'FL_MATRIX_ROW' );
free_library_matrix_assert( in_array( $row, array( 'fresh-neutral', 'fresh-iarf', 'legacy', 'ready-missing-items' ), true ), 'unknown matrix row' );
free_library_matrix_assert( class_exists( 'Free_Library' ), 'packaged Free Library plugin did not bootstrap' );

$active_plugins   = get_option( 'active_plugins', array() );
$expected_plugins = array( 'free-library/free-library.php' );
if ( 'fresh-iarf' === $row ) {
	$expected_plugins[] = 'iarf-lms-gateway-fixture/iarf-lms-gateway-fixture.php';
}
sort( $active_plugins );
sort( $expected_plugins );
free_library_matrix_assert( $expected_plugins === $active_plugins, 'matrix row has an unexpected active-plugin set' );

$gateway_phase = getenv( 'FL_MATRIX_GATEWAY_PHASE' );
if ( false === $gateway_phase ) {
	$gateway_phase = '';
}
if ( '' !== $gateway_phase ) {
	free_library_matrix_assert( 'fresh-iarf' === $row, 'gateway phases are only valid for the fresh-iarf row' );
	free_library_matrix_assert( in_array( $gateway_phase, array( 'unready', 'recovered' ), true ), 'unknown host gateway phase' );
	if ( 'unready' === $gateway_phase ) {
		free_library_matrix_assert_iarf_gateway_unready();
		printf( "fresh-iarf unready gateway phase passed: committed v1 gateways fail closed while the raw LMS schema option is behind.\n" );
		return;
	}
	$recovered_version = free_library_matrix_raw_option( 'iarf_lms_db_version' );
	free_library_matrix_assert(
		is_array( $recovered_version ) && '1.0.0' === ( $recovered_version['option_value'] ?? null ),
		'recovered gateway schema version option is not the exact fixture version'
	);
	free_library_matrix_assert_iarf_gateway();
	printf( "fresh-iarf recovered gateway phase passed: committed v1 gateways allow current authoring and retain the retired-role refusal.\n" );
	return;
}

if ( in_array( $row, array( 'fresh-neutral', 'fresh-iarf', 'ready-missing-items' ), true ) ) {
	free_library_matrix_assert_marker( 'ready' );
	free_library_matrix_assert_storage_ready();
	free_library_matrix_assert_lifecycle_options();
	free_library_matrix_assert_no_catalogue_mutation();
	free_library_matrix_assert( '' === free_library_get_catalogue_url(), 'fresh/recovery activation fabricated a catalogue URL without a page' );
}

if ( 'legacy' === $row ) {
	free_library_matrix_assert_storage_ready();
	free_library_matrix_assert_lifecycle_options( true );
	free_library_matrix_assert_legacy_catalogue();
}

$item_id = free_library_matrix_public_rest_item();
free_library_matrix_assert( $item_id > 0, 'public REST item was not retained' );

if ( in_array( $row, array( 'fresh-neutral', 'fresh-iarf', 'ready-missing-items' ), true ) ) {
	free_library_matrix_assert_marker( 'ready' );
	free_library_matrix_assert_no_catalogue_mutation();
}

if ( 'fresh-neutral' === $row ) {
	foreach ( array( 'IARF_LMS_Library_Gateway', 'IARF_LMS_Library_Authoring_Gateway', 'BuddyPress' ) as $optional_class ) {
		free_library_matrix_assert( ! class_exists( $optional_class, false ), "neutral row unexpectedly loaded {$optional_class}" );
	}
	free_library_matrix_assert( ! function_exists( 'bp_is_active' ), 'neutral row unexpectedly has BuddyPress' );
	free_library_matrix_assert( ! function_exists( 'iarf_user_can_manage_lms_courses' ), 'neutral row unexpectedly has IARF LMS' );
	$page_id = free_library_matrix_fresh_setup_journey();
	foreach ( array( 'IARF_LMS_Library_Gateway', 'IARF_LMS_Library_Authoring_Gateway', 'BuddyPress' ) as $optional_class ) {
		free_library_matrix_assert( ! class_exists( $optional_class, false ), "neutral setup journey unexpectedly loaded {$optional_class}" );
	}
	printf( "fresh-neutral row passed: exact no-page activation, public REST item %d, and protected identity/public-copy/catalogue-page setup %d.\n", $item_id, $page_id );
	return;
}

if ( 'fresh-iarf' === $row ) {
	free_library_matrix_assert_iarf_gateway();
	printf( "fresh-iarf row passed: exact lifecycle marker, no-page activation, public REST item %d, v1 gateway projection/authoring/preflight.\n", $item_id );
	return;
}

if ( 'legacy' === $row ) {
	printf( "legacy row passed: retained sentinel, storage, user-1 catalogue page, rewrite, and public REST item %d.\n", $item_id );
	return;
}

printf( "ready-missing-items row passed: recovery marker, storage, no-page activation, and public REST item %d.\n", $item_id );
