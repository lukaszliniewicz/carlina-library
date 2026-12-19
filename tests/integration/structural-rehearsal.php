<?php
/**
 * Disposable real-engine structural rehearsal.
 *
 * Runs in the pinned WordPress image against the current checkout mounted
 * read-only. It proves three separate things, each selected through
 * FL_STRUCTURAL_SCOPES:
 *
 * - neutral:        the Library activates and serves on a site with no
 *                   BuddyPress, host, LMS or Google SDK;
 * - contracts:      the committed app request fixtures are accepted by the
 *                   registered REST routes and the real read responses match
 *                   the committed shapes;
 * - query-counts:   list, facet, author and collection reads run the same
 *                   number of queries over small and large catalogues;
 * - cache-schema:   route-schema parameter types reach the public cache key
 *                   builders without changing the served response.
 *
 * It emits bounded result fields only; database credentials, SQL diagnostics,
 * paths and provider data never enter the output.
 *
 * @package Free_Library
 */

declare( strict_types=1 );

// The CLI fixture has no HTTP server, but WordPress installation helpers use
// these request fields to derive a deterministic disposable site URL.
$_SERVER['HTTP_HOST']       = $_SERVER['HTTP_HOST'] ?? 'structural-rehearsal.invalid';
$_SERVER['REQUEST_URI']     = $_SERVER['REQUEST_URI'] ?? '/';
$_SERVER['SERVER_PROTOCOL'] = $_SERVER['SERVER_PROTOCOL'] ?? 'HTTP/1.1';

/**
 * Stop the rehearsal with one bounded failure message.
 *
 * @param bool   $condition Assertion result.
 * @param string $message   Failure label without secrets.
 * @return void
 */
function structural_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, 'Structural rehearsal failed: ' . $message . PHP_EOL );
		exit( 1 );
	}
}

/**
 * Read one environment value.
 *
 * @param string $name Environment variable name.
 * @return string
 */
function structural_env( string $name ): string {
	$value = getenv( $name );
	return is_string( $value ) ? $value : '';
}

/**
 * Load the disposable WordPress installation.
 *
 * @return void
 */
function structural_bootstrap(): void {
	if ( ! defined( 'ABSPATH' ) ) {
		require_once '/var/www/html/wp-load.php';
	}
	structural_assert( is_blog_installed(), 'WordPress was not installed by the rehearsal runner.' );
}

/**
 * Recursively copy one directory tree.
 *
 * @param string $source Source directory.
 * @param string $target Target directory.
 * @return void
 */
function structural_copy_tree( string $source, string $target ): void {
	if ( ! is_dir( $target ) && ! mkdir( $target, 0755, true ) && ! is_dir( $target ) ) {
		throw new RuntimeException( 'Could not create the disposable plugin directory.' );
	}
	foreach ( scandir( $source ) ?: array() as $entry ) {
		if ( '.' === $entry || '..' === $entry ) {
			continue;
		}
		$from = $source . '/' . $entry;
		$to   = $target . '/' . $entry;
		if ( is_link( $from ) ) {
			throw new RuntimeException( 'The disposable plugin copy refuses symbolic links.' );
		}
		if ( is_dir( $from ) ) {
			structural_copy_tree( $from, $to );
			continue;
		}
		if ( ! copy( $from, $to ) ) {
			throw new RuntimeException( 'Could not copy the disposable plugin source.' );
		}
	}
}

/**
 * Normalize volatile values so a committed response shape stays stable.
 *
 * @param mixed $value Raw response value.
 * @return mixed
 */
function structural_normalize( $value ) {
	if ( is_array( $value ) ) {
		$normalized = array();
		foreach ( $value as $key => $item ) {
			if ( in_array( $key, array( 'sharing_token', 'share_token' ), true ) && is_string( $item ) && '' !== $item ) {
				$normalized[ $key ] = '<redacted>';
				continue;
			}
			$normalized[ $key ] = structural_normalize( $item );
		}
		return $normalized;
	}
	if ( is_string( $value ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value ) ) {
		return '<datetime>';
	}
	return $value;
}

/**
 * Write one committed response-shape fixture into the mounted output directory.
 *
 * @param string $name Fixture file name without extension.
 * @param mixed  $data Real response data.
 * @return void
 */
function structural_output( string $name, $data ): void {
	$encoded = wp_json_encode( structural_normalize( $data ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	structural_assert( is_string( $encoded ), 'Could not encode the ' . $name . ' response fixture.' );
	$path = rtrim( structural_env( 'FL_STRUCTURAL_RESPONSES_DIR' ), '/' ) . '/' . $name . '.json';
	structural_assert( false !== file_put_contents( $path, $encoded . "\n" ), 'Could not write the ' . $name . ' response fixture.' );
}

/**
 * Read one committed request fixture.
 *
 * @param string $name Fixture file name without extension.
 * @return array<string,mixed>
 */
function structural_request( string $name ): array {
	$path = rtrim( structural_env( 'FL_STRUCTURAL_CONTRACT_REQUESTS' ), '/' ) . '/' . $name . '.json';
	structural_assert( is_readable( $path ), 'Missing request fixture: ' . $name . '.' );
	$decoded = json_decode( (string) file_get_contents( $path ), true, 512, JSON_THROW_ON_ERROR );
	structural_assert( is_array( $decoded ), 'Malformed request fixture: ' . $name . '.' );
	return $decoded;
}

/**
 * Dispatch one JSON request through the real registered routes.
 *
 * @param string            $method HTTP method.
 * @param string            $route  REST route.
 * @param array<mixed>|null $body   Exact JSON body, or null.
 * @return array{status:int,data:mixed}
 */
function structural_dispatch( string $method, string $route, ?array $body ): array {
	$path  = $route;
	$query = array();
	if ( str_contains( $route, '?' ) ) {
		list( $path, $query_string ) = explode( '?', $route, 2 );
		parse_str( $query_string, $query );
	}
	$request = new WP_REST_Request( $method, $path );
	foreach ( $query as $name => $value ) {
		$request->set_param( (string) $name, $value );
	}
	if ( null !== $body ) {
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $body ) );
	}
	$response = rest_do_request( $request );
	structural_assert(
		! is_wp_error( $response ),
		$method . ' ' . $route . ' returned ' . ( is_wp_error( $response ) ? (string) $response->get_error_code() : 'an unexpected value' ) . '.'
	);
	return array( 'status' => (int) $response->get_status(), 'data' => $response->get_data() );
}

/**
 * Install and activate the Library from the mounted source copy.
 *
 * @return void
 */
function structural_prepare_library(): void {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	$target = WP_PLUGIN_DIR . '/free-library';
	if ( ! is_dir( $target ) ) {
		structural_copy_tree( '/fixtures/free-library', $target );
	}
	structural_assert( ! file_exists( $target . '/vendor/google' ), 'The neutral plugin copy still contains the Google SDK.' );
	if ( ! is_plugin_active( 'free-library/free-library.php' ) ) {
		$activated = activate_plugin( 'free-library/free-library.php' );
		structural_assert( null === $activated, 'The neutral activation returned an error.' );
	}
	wp_set_current_user( 1 );
}

/**
 * Activate the Library from the neutral plugin copy and prove the host
 * integrations are absent rather than silently assumed.
 *
 * @return void
 */
function structural_neutral_scope(): void {
	global $wpdb;

	structural_assert( ! class_exists( 'Google\Client' ), 'The neutral lane must not be able to load the Google client.' );
	structural_assert( ! class_exists( 'Google_Client' ), 'The neutral lane must not be able to load the Google client alias.' );
	structural_assert( ! class_exists( 'BuddyPress' ), 'The neutral lane must not load BuddyPress.' );
	structural_assert( ! class_exists( 'IARF_Network' ), 'The neutral lane must not load the Network.' );

	$diagnostics = array();
	set_error_handler(
		static function ( int $severity, string $message, string $file = '', int $line = 0 ) use ( &$diagnostics ): bool {
			$diagnostics[] = array(
				'severity' => $severity,
				'message'  => $message,
				'file'     => $file,
				'line'     => $line,
			);
			return true;
		}
	);
	try {
		structural_prepare_library();
		structural_assert( ! class_exists( 'Google\Client' ), 'Activation loaded the Google client.' );
		structural_assert( ! class_exists( 'Google_Client' ), 'Activation loaded the Google client alias.' );

		$items = structural_dispatch( 'GET', '/free-library/v1/items', null );
		structural_assert( 200 === $items['status'] && is_array( $items['data'] ), 'The neutral items list did not answer.' );

		$settings = structural_dispatch( 'GET', '/free-library/v1/settings', null );
		structural_assert( 200 === $settings['status'] && is_array( $settings['data'] ), 'The neutral settings read did not answer.' );
		structural_assert( false === ( $settings['data']['status']['google_client_available'] ?? null ), 'The neutral settings read must report the absent Google client.' );
		structural_assert( false === ( $settings['data']['status']['drive']['configured'] ?? null ), 'The neutral settings read must report Drive unconfigured.' );

		$registry = Free_Library_Feature_Registry::get_diagnostic_snapshot();
		$detected = $registry['integrations']['detected'] ?? array();
		structural_assert( false === ( $detected['buddypress'] ?? null ), 'The neutral feature registry detected BuddyPress.' );
		structural_assert( false === ( $detected['iarf_network']['available'] ?? null ), 'The neutral feature registry detected the Network.' );
		structural_assert( false === ( $detected['lms']['available'] ?? null ), 'The neutral feature registry detected the LMS.' );

		$mcp = new Free_Library_MCP_Server();
		$tools = $mcp->get_tools();
		structural_assert( is_array( $tools ) && count( $tools ) > 0, 'The neutral MCP server exposed no tools.' );

		// A local file upload followed by an item that claims it proves the
		// ordinary local-file path does not depend on a provider integration.
		$temp_file = wp_tempnam( 'neutral-local-upload.txt' );
		structural_assert( is_string( $temp_file ) && '' !== $temp_file, 'Could not create the local upload file.' );
		file_put_contents( $temp_file, "Neutral local file\n" );
		$upload_request = new WP_REST_Request( 'POST', '/free-library/v1/uploads/file' );
		$upload_request->set_file_params(
			array(
				'file' => array(
					'name'     => 'neutral-local-upload.txt',
					'tmp_name' => $temp_file,
					'error'    => UPLOAD_ERR_OK,
				),
			)
		);
		$upload_response = rest_do_request( $upload_request );
		@unlink( $temp_file );
		structural_assert( ! is_wp_error( $upload_response ) && 200 === $upload_response->get_status(), 'The neutral local-file upload did not answer.' );
		$upload = $upload_response->get_data();
		structural_assert( is_array( $upload ) && (int) ( $upload['file_id'] ?? 0 ) > 0, 'The neutral local-file upload returned no version id.' );
		$create = structural_dispatch(
			'POST',
			'/free-library/v1/items',
			array(
				'item_title' => 'Neutral local file item',
				'versions'   => array(
					array(
						'id'                 => (int) $upload['file_id'],
						'file_type'          => (string) ( $upload['file_type'] ?? 'txt' ),
						'source_type'        => (string) ( $upload['source_type'] ?? 'local_file' ),
						'source_value'       => (string) ( $upload['source_value'] ?? '' ),
						'original_filename'  => 'neutral-local-upload.txt',
						'is_encrypted'       => false,
						'version_role'       => 'main',
						'is_primary'         => true,
						'timeline_group'     => 'original',
					),
				),
			)
		);
		structural_assert( 200 === $create['status'] || 201 === $create['status'], 'The neutral item create with a local file did not answer (' . $create['status'] . ').' );
		$created = is_array( $create['data'] ) ? (int) ( $create['data']['id'] ?? 0 ) : 0;
		structural_assert( $created > 0, 'The neutral item create returned no identity.' );
		$read = structural_dispatch( 'GET', '/free-library/v1/items/' . $created, null );
		structural_assert( 200 === $read['status'], 'The neutral item read did not answer.' );
		structural_assert( is_array( $read['data'] ) && array() !== ( $read['data']['versions'] ?? array() ), 'The neutral item did not retain its local file version.' );

		// The deploy command's own contract: every preloaded read ends cached.
		$previous_user = get_current_user_id();
		wp_set_current_user( 0 );
		try {
			$warm = Free_Library_Catalogue_Seed_Service::warm_preloads( Free_Library_Catalogue_Seed_Service::seed_languages() );
		} finally {
			wp_set_current_user( $previous_user );
		}
		structural_assert( array() !== $warm, 'warm-public-reads had nothing to warm on the neutral catalogue.' );
		foreach ( $warm as $warm_row ) {
			structural_assert( true === $warm_row['ready'], 'warm-public-reads left ' . $warm_row['read'] . ' uncached.' );
		}
		$GLOBALS['structural_warm_count'] = count( $warm );
	} finally {
		restore_error_handler();
	}
	$plugin_dir = WP_PLUGIN_DIR . '/free-library/';
	$relevant   = array_values(
		array_filter(
			$diagnostics,
			static function ( array $diagnostic ) use ( $plugin_dir ): bool {
				if ( in_array( $diagnostic['severity'], array( E_WARNING, E_USER_WARNING, E_RECOVERABLE_ERROR ), true ) ) {
					return true;
				}
				return str_starts_with( (string) $diagnostic['file'], $plugin_dir );
			}
		)
	);
	structural_assert(
		array() === $relevant,
		'The neutral lane produced PHP diagnostics: ' . implode(
			' | ',
			array_map(
				static fn( array $diagnostic ): string => $diagnostic['severity'] . ':' . $diagnostic['message'] . ':' . basename( (string) $diagnostic['file'] ) . ':' . $diagnostic['line'],
				array_slice( $relevant, 0, 5 )
			)
		)
	);
	$GLOBALS['structural_neutral_result'] = array( 'mcp_tools' => count( $tools ), 'warm_reads' => (int) ( $GLOBALS['structural_warm_count'] ?? 0 ), 'diagnostics' => count( $diagnostics ), 'ignored_core_diagnostics' => count( $diagnostics ) - count( $relevant ), 'activated' => true );
}

/**
 * Dispatch one fixture-shaped request ({path, method, data}).
 *
 * @param array<string,mixed> $fixture Committed request fixture.
 * @return array{status:int,data:mixed}
 */
function structural_dispatch_fixture( array $fixture ): array {
	return structural_dispatch(
		(string) ( $fixture['method'] ?? 'GET' ),
		'/free-library/v1/' . ltrim( (string) ( $fixture['path'] ?? '' ), '/' ),
		isset( $fixture['data'] ) && is_array( $fixture['data'] ) ? $fixture['data'] : null
	);
}

/**
 * Seed one term with an exact identity so committed numeric fixtures stay literal.
 *
 * @param int    $term_id  Exact term id.
 * @param string $taxonomy Taxonomy name.
 * @param string $name     Display name.
 * @param string $slug     Slug.
 * @return void
 */
function structural_seed_term( int $term_id, string $taxonomy, string $name, string $slug ): void {
	global $wpdb;
	$table = Free_Library_Database::instance()->get_table_name( 'terms' );
	$found = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE term_id = %d', $table, $term_id ) );
	structural_assert( '' === (string) $wpdb->last_error, 'Term census failed.' );
	if ( 0 === $found ) {
		$data = array( 'term_id' => $term_id, 'taxonomy' => $taxonomy, 'name' => $name, 'slug' => $slug );
		if ( 'type' === $taxonomy ) {
			$data += array(
				'media_type'        => 'document',
				'allowed_formats'   => 'pdf,epub',
				'allowed_roles'     => 'Author',
				'is_subsidiary'     => 0,
				'show_in_catalogue' => 1,
			);
		}
		structural_assert( 1 === (int) $wpdb->insert( $table, $data ), 'Term seed failed.' );
	}
}

/**
 * Seed one canonical author with an exact identity.
 *
 * @param int $author_id Exact author id.
 * @return void
 */
function structural_seed_author( int $author_id ): void {
	global $wpdb;
	$table = Free_Library_Database::instance()->get_table_name( 'authors' );
	$found = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d', $table, $author_id ) );
	structural_assert( '' === (string) $wpdb->last_error, 'Author census failed.' );
	if ( 0 === $found ) {
		$timestamp = '2026-01-01 00:00:00';
		structural_assert(
			1 === (int) $wpdb->insert(
				$table,
				array(
					'id'              => $author_id,
					'name'            => 'Contract Author ' . $author_id,
					'slug'            => 'contract-author-' . $author_id,
					'author_type'     => 'custom',
					'entity_type'     => 'person',
					'is_structured'   => 0,
					'network_user_id' => 0,
					'date_created'    => $timestamp,
					'date_modified'   => $timestamp,
				)
			),
			'Author seed failed.'
		);
	}
}

/**
 * Seed one collection with an exact identity.
 *
 * @param int $collection_id Exact collection id.
 * @return void
 */
function structural_seed_collection( int $collection_id ): void {
	global $wpdb;
	$table = Free_Library_Database::instance()->get_table_name( 'collections' );
	$found = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d', $table, $collection_id ) );
	structural_assert( '' === (string) $wpdb->last_error, 'Collection census failed.' );
	if ( 0 === $found ) {
		$timestamp = '2026-01-01 00:00:00';
		structural_assert(
			1 === (int) $wpdb->insert(
				$table,
				array(
					'id'            => $collection_id,
					'title'         => 'Contract Seeded Collection',
					'slug'          => 'contract-seeded-collection',
					'description'   => 'Synthetic collection used by the request contract.',
					'display_mode'  => 'items',
					'author_id'     => 1,
					'visibility'    => 'private',
					'date_created'  => $timestamp,
					'date_modified' => $timestamp,
				)
			),
			'Collection seed failed.'
		);
	}
}

/**
 * Prove the committed app request fixtures are accepted by the real routes and
 * write the committed read-response shapes.
 *
 * @return void
 */
function structural_contracts_scope(): void {
	global $wpdb;
	structural_prepare_library();
	wp_set_current_user( 1 );
	structural_seed_term( 9003, 'content_category', 'Contract Category A', 'contract-category-a' );
	structural_seed_term( 9004, 'content_category', 'Contract Category B', 'contract-category-b' );
	structural_seed_term( 9005, 'type', 'Contract Type', 'contract-type' );
	structural_seed_author( 2 );

	// Collection create and metadata update first, so their literal identities
	// stay stable before the item contract seeds its own collection.
	$collection = structural_dispatch_fixture( structural_request( 'collection-create' ) );
	structural_assert( 201 === $collection['status'], 'Collection create did not answer.' );
	$collection_id = is_array( $collection['data'] ) ? (int) ( $collection['data']['id'] ?? 0 ) : 0;
	structural_assert( 1 === $collection_id, 'The contract collection must be the first collection in the fresh rehearsal database.' );
	$update_fixture = structural_request( 'collection-update' );
	structural_assert( 'collections/' . $collection_id === ( $update_fixture['path'] ?? null ), 'The collection update fixture does not target the created collection.' );
	$updated = structural_dispatch_fixture( $update_fixture );
	structural_assert( 200 === $updated['status'], 'Collection update did not answer.' );
	$collection_row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Free_Library_Database::instance()->get_table_name( 'collections' ), $collection_id ), ARRAY_A );
	structural_assert( is_array( $collection_row ) && 'Contract Collection' === (string) $collection_row['title'] && 'public' === (string) $collection_row['visibility'], 'Collection update did not persist its canonical fields.' );

	structural_seed_collection( 8 );

	// Item save: the exact editor payload, created through the registered route.
	$save = structural_dispatch( 'POST', '/free-library/v1/items', structural_request( 'item-save' ) );
	structural_assert( 201 === $save['status'], 'Item save did not create (status ' . $save['status'] . '): ' . substr( (string) wp_json_encode( $save['data'] ), 0, 500 ) );
	$item_id = is_array( $save['data'] ) ? (int) ( $save['data']['id'] ?? 0 ) : 0;
	structural_assert( 1 === $item_id, 'The contract item must be the first item in the fresh rehearsal database.' );
	$stored = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Free_Library_Database::instance()->get_table_name( 'items' ), $item_id ), ARRAY_A );
	structural_assert( is_array( $stored ), 'The saved item could not be read back.' );
	$request = structural_request( 'item-save' );
	foreach ( array( 'item_title' => 'title', 'item_description' => 'description', 'item_status' => 'status', 'language_code' => 'language_code', 'publisher' => 'publisher', 'identifier_1' => 'identifier_1', 'identifier_2' => 'identifier_2', 'date_display' => 'date_display', 'extent' => 'extent' ) as $sent => $column ) {
		structural_assert( (string) $stored[ $column ] === (string) $request[ $sent ], 'The saved item did not retain ' . $sent . '.' );
	}
	structural_assert( 'contract, synthetic' === (string) $stored['tags'], 'The saved item did not retain its tags.' );
	$stored_extra = json_decode( (string) $stored['extra_data'], true );
	structural_assert( is_array( $stored_extra ) && ( $request['extra_data']['bibliography_provenance'] ?? null ) === ( $stored_extra['bibliography_provenance'] ?? null ), 'The saved item did not retain its real extra_data shape.' );
	$registry = Free_Library_Database::instance();
	$author_relations = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d AND author_id = %d AND author_role = %s', $registry->get_table_name( 'item_author_relationships' ), $item_id, 2, 'author' ) );
	structural_assert( 1 === $author_relations, 'The saved item did not retain its author relation.' );
	$term_relations = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d AND term_id IN (9003, 9004, 9005)', $registry->get_table_name( 'term_relationships' ), $item_id ) );
	structural_assert( 3 === $term_relations, 'The saved item did not retain its type and category relations.' );
	$collection_relations = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d AND collection_id = %d', $registry->get_table_name( 'collection_relationships' ), $item_id, 8 ) );
	structural_assert( 1 === $collection_relations, 'The saved item did not retain its collection relation.' );

	// Sparse visibility patch: one field plus the loaded revision.
	$patch = structural_dispatch_fixture( structural_request( 'item-patch-visibility' ) );
	structural_assert( 200 === $patch['status'], 'The sparse item patch did not answer.' );
	structural_assert( is_array( $patch['data'] ) && 'item_patch' === ( $patch['data']['command'] ?? null ) && 'public' === ( $patch['data']['changes']['visibility'] ?? null ), 'The sparse item patch did not report its visibility change.' );
	$visibility = $wpdb->get_var( $wpdb->prepare( 'SELECT visibility FROM %i WHERE id = %d', Free_Library_Database::instance()->get_table_name( 'items' ), $item_id ) );
	structural_assert( 'public' === (string) $visibility, 'The sparse item patch did not persist visibility.' );

	// Comment create.
	$comment = structural_dispatch_fixture( structural_request( 'comment-create' ) );
	structural_assert( 201 === $comment['status'], 'Comment create did not answer (' . $comment['status'] . ').' );
	$comment_id = is_array( $comment['data'] ) ? (int) ( $comment['data']['id'] ?? 0 ) : 0;
	structural_assert( $comment_id > 0, 'Comment create returned no identity.' );
	$comment_row    = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Free_Library_Database::instance()->get_table_name( 'comments' ), $comment_id ), ARRAY_A );
	$comment_request = structural_request( 'comment-create' )['data'] ?? array();
	structural_assert( is_array( $comment_row ) && (int) $comment_row['item_id'] === $item_id && (string) $comment_row['content'] === (string) ( $comment_request['content'] ?? '' ), 'The created comment did not retain its item and content.' );

	// Translation run start: submit_for_review without an explicit ending must
	// start a review run (LIB-R-656: the route no longer forces ending=draft).
	update_option( 'free_library_localization_enabled', true );
	update_option( 'free_library_translation_runs_enabled', true );
	$run_fixture = structural_request( 'translation-run-start' );
	$run_fixture['item_ids'] = array( $item_id );
	$run = structural_dispatch( 'POST', '/free-library/v1/translation-runs', $run_fixture );
	structural_assert(
		( 200 === $run['status'] || 201 === $run['status'] ) && is_array( $run['data'] ) && 'review' === ( $run['data']['ending'] ?? null ),
		'Translation run start did not start a review run (' . $run['status'] . '): ' . substr( (string) wp_json_encode( $run['data'] ), 0, 300 )
	);
	$translation_result = 'passed';

	// Real read shapes, committed so the app parsers are fed production shapes.
	$reads = array(
		'item-read'       => array( 'GET', '/free-library/v1/items/' . $item_id . '?context=edit' ),
		'items-list'      => array( 'GET', '/free-library/v1/items' ),
		'facets'          => array( 'GET', '/free-library/v1/items/facets' ),
		'authors-list'    => array( 'GET', '/free-library/v1/authors' ),
		'collection-read' => array( 'GET', '/free-library/v1/collections/' . $collection_id ),
	);
	foreach ( $reads as $name => $read ) {
		$response = structural_dispatch( $read[0], $read[1], null );
		structural_assert( 200 === $response['status'], 'The ' . $name . ' read did not answer (' . $response['status'] . '): ' . substr( (string) wp_json_encode( $response['data'] ), 0, 300 ) );
		structural_output( $name, $response['data'] );
	}
	$GLOBALS['structural_contracts_result'] = array(
		'item_id'       => $item_id,
		'collection_id' => $collection_id,
		'comment_id'    => (int) ( $comment['data']['id'] ?? 0 ),
		'translation'   => $translation_result,
	);
}

/**
 * Seed one item's version, translation and highlight relations.
 *
 * @param int $item_id       Item identity.
 * @param int $author_id     Version author.
 * @param int $collection_id Unused relation marker kept explicit.
 * @return void
 */
function structural_seed_item_relations( int $item_id, int $author_id, int $collection_id ): void {
	global $wpdb;
	unset( $collection_id );
	$registry  = Free_Library_Database::instance();
	$timestamp = '2026-01-01 00:00:00';
	structural_assert(
		1 === (int) $wpdb->insert(
			$registry->get_table_name( 'item_versions' ),
			array(
				'item_id'             => $item_id,
				'author_id'           => $author_id,
				'file_type'           => 'pdf',
				'source_type'         => 'local_file',
				'source_value'        => 'protected-local://items/item_' . $item_id . '/main.pdf',
				'original_filename'   => 'main.pdf',
				'language_code'       => 'en',
				'version_role'        => 'main',
				'is_primary'          => 1,
				'timeline_group'      => 'original',
				'readiness_status'    => 'ready',
				'playback_compatible' => 0,
				'provider_managed'    => 1,
				'source_hash'         => str_repeat( 'a', 64 ),
				'date_created'        => $timestamp,
			)
		),
		'Query-count version seed failed.'
	);
	structural_assert(
		1 === (int) $wpdb->insert(
			$registry->get_table_name( 'item_localizations' ),
			array(
				'item_id'        => $item_id,
				'language_code'  => 'pl',
				'title'          => 'Query Count Translation ' . $item_id,
				'description'    => 'Synthetic translation.',
				'workflow_status' => 'draft',
				'source_hash'    => str_repeat( 'b', 64 ),
				'date_created'   => $timestamp,
				'date_modified'  => $timestamp,
			)
		),
		'Query-count translation seed failed.'
	);
	structural_assert(
		1 === (int) $wpdb->insert(
			$registry->get_table_name( 'reading_annotations' ),
			array(
				'user_id'         => 1,
				'item_id'         => $item_id,
				'version_id'      => 0,
				'format'          => '',
				'annotation_type' => 'bookmark',
				'visibility'      => 'private',
				'created_at'      => $timestamp,
				'updated_at'      => $timestamp,
			)
		),
		'Query-count highlight seed failed.'
	);
}

/**
 * Seed a catalogue at one size through the real create routes.
 *
 * @param int $items      Number of new items.
 * @param int $authors    Number of new authors.
 * @param int $collections Number of new collections.
 * @return void
 */
function structural_seed_catalogue( int $items, int $authors, int $collections ): void {
	global $wpdb;
	wp_set_current_user( 1 );
	$authors_table     = Free_Library_Database::instance()->get_table_name( 'authors' );
	$collections_table = Free_Library_Database::instance()->get_table_name( 'collections' );
	$first_author      = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(MAX(id), 0) + 1 FROM %i', $authors_table ) );
	for ( $offset = 0; $offset < $authors; $offset++ ) {
		structural_seed_author( $first_author + $offset );
	}
	$first_collection = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(MAX(id), 0) + 1 FROM %i', $collections_table ) );
	for ( $offset = 0; $offset < $collections; $offset++ ) {
		$created = structural_dispatch(
			'POST',
			'/free-library/v1/collections',
			array(
				'title'        => 'Query Count Collection ' . ( $first_collection + $offset ),
				'description'  => 'Synthetic query-count collection.',
				'parent_id'    => 0,
				'visibility'   => 'public',
				'display_mode' => 'items',
			)
		);
		structural_assert( 201 === $created['status'], 'Query-count collection seed failed.' );
	}
	for ( $offset = 0; $offset < $items; $offset++ ) {
		$created = structural_dispatch(
			'POST',
			'/free-library/v1/items',
			array(
				'item_title'       => 'Query Count Item ' . $offset,
				'item_description' => 'Synthetic query-count item.',
				'item_status'      => 'publish',
				'visibility'       => 'public',
				'language_code'    => 'en',
				'taxonomies'       => array( 'type' => 9005, 'content_category' => array( 9003, 9004 ) ),
				'authors'          => array(
					array( 'author_id' => $first_author + ( $offset % max( 1, $authors ) ), 'role' => 'author', 'display_name' => null ),
				),
				'item_collections' => array( $first_collection + ( $offset % max( 1, $collections ) ) ),
			)
		);
		structural_assert( 201 === $created['status'], 'Query-count item seed failed (' . $created['status'] . ').' );
		structural_seed_item_relations(
			(int) ( $created['data']['id'] ?? 0 ),
			$first_author + ( $offset % max( 1, $authors ) ),
			$first_collection + ( $offset % max( 1, $collections ) )
		);
	}
}

/**
 * Count the database queries one read performs after a fair warm-up.
 *
 * @param string $route REST route.
 * @return int
 */
function structural_measure_queries( string $route ): int {
	wp_set_current_user( 0 );
	wp_cache_flush();
	structural_dispatch( 'GET', $route, null );
	wp_cache_flush();
	$count  = 0;
	$filter = static function ( string $query ) use ( &$count ): string {
		++$count;
		return $query;
	};
	add_filter( 'query', $filter );
	try {
		$response = structural_dispatch( 'GET', $route, null );
	} finally {
		remove_filter( 'query', $filter );
	}
	structural_assert( 200 === $response['status'], 'Measured read failed: ' . $route . '.' );
	return $count;
}

/**
 * Prove list, facet, author and collection reads keep a stable query count as
 * the catalogue grows.
 *
 * @return void
 */
function structural_query_counts_scope(): void {
	structural_prepare_library();
	structural_seed_term( 9003, 'content_category', 'Contract Category A', 'contract-category-a' );
	structural_seed_term( 9004, 'content_category', 'Contract Category B', 'contract-category-b' );
	structural_seed_term( 9005, 'type', 'Contract Type', 'contract-type' );
	structural_seed_catalogue( 3, 2, 2 );
	$routes = array(
		'items'       => '/free-library/v1/items',
		'facets'      => '/free-library/v1/items/facets',
		'authors'     => '/free-library/v1/authors',
		'collections' => '/free-library/v1/collections',
	);
	$small = array();
	foreach ( $routes as $name => $route ) {
		$small[ $name ] = structural_measure_queries( $route );
	}
	structural_seed_catalogue( 27, 18, 18 );
	$large = array();
	foreach ( $routes as $name => $route ) {
		$large[ $name ] = structural_measure_queries( $route );
	}
	foreach ( $routes as $name => $route ) {
		structural_assert( abs( $large[ $name ] - $small[ $name ] ) <= 2, 'The ' . $name . ' read query count grew with the catalogue (' . $small[ $name ] . ' -> ' . $large[ $name ] . ').' );
	}
	$GLOBALS['structural_query_result'] = array( 'small' => $small, 'large' => $large );
}

/**
 * Read the keys currently stored in the public cache group.
 *
 * @return array<int,string>
 */
function structural_public_cache_keys(): array {
	$cache = $GLOBALS['wp_object_cache']->cache ?? array();
	$group = is_array( $cache ) ? ( $cache['free_library_public'] ?? array() ) : array();
	return array_map( 'strval', array_keys( (array) $group ) );
}

/**
 * Prove registered schema types reach the cache-key builders unchanged.
 *
 * @param string            $route REST route.
 * @param string            $param Parameter whose registered type is checked.
 * @param mixed             $typed Value of the registered type.
 * @param mixed             $wire  The same value as the browser sends it.
 * @return void
 */
function structural_cache_key_case( string $route, string $param, $typed, $wire ): void {
	$routes = rest_get_server()->get_routes();
	$args   = $routes[ $route ][0]['args'] ?? array();
	$type   = is_array( $args[ $param ] ?? null ) ? ( $args[ $param ]['type'] ?? '' ) : '';
	structural_assert( 'boolean' === $type, 'The ' . $route . ' route must declare ' . $param . ' as a boolean.' );

	wp_cache_flush();
	$typed_request = new WP_REST_Request( 'GET', $route );
	$typed_request->set_param( $param, $typed );
	$typed_response = rest_do_request( $typed_request );
	structural_assert( ! is_wp_error( $typed_response ) && 200 === $typed_response->get_status(), 'The typed ' . $route . ' read failed.' );
	$typed_keys = structural_public_cache_keys();

	wp_cache_flush();
	$wire_request = new WP_REST_Request( 'GET', $route );
	$wire_request->set_param( $param, $wire );
	$wire_response = rest_do_request( $wire_request );
	structural_assert( ! is_wp_error( $wire_response ) && 200 === $wire_response->get_status(), 'The wire-form ' . $route . ' read failed.' );
	$wire_keys = structural_public_cache_keys();

	structural_assert( array() !== $typed_keys, 'The typed ' . $route . ' read was not cached.' );
	structural_assert( $typed_keys === $wire_keys, 'The ' . $route . ' cache key depends on the parameter PHP type.' );
	structural_assert( $typed_response->get_data() === $wire_response->get_data(), 'The ' . $route . ' response depends on the parameter PHP type.' );
}

/**
 * Dispatch facets and list routes with registered schema types.
 *
 * @return void
 */
function structural_cache_schema_scope(): void {
	structural_prepare_library();
	wp_set_current_user( 0 );
	structural_cache_key_case( '/free-library/v1/items', 'is_recommendation', true, '1' );
	structural_cache_key_case( '/free-library/v1/items/facets', 'is_recommendation', true, '1' );
	$GLOBALS['structural_cache_result'] = array( 'list' => true, 'facets' => true );
}

/**
 * Run the selected scopes in order and print one compact result.
 *
 * @return void
 */
function structural_main(): void {
	structural_bootstrap();
	$scopes = array_values( array_filter( explode( ',', structural_env( 'FL_STRUCTURAL_SCOPES' ) ) ) );
	structural_assert( array() !== $scopes, 'No structural scopes were selected.' );
	$results = array();
	foreach ( $scopes as $scope ) {
		switch ( $scope ) {
			case 'neutral':
				structural_neutral_scope();
				$results['neutral'] = $GLOBALS['structural_neutral_result'];
				break;
			case 'contracts':
				structural_contracts_scope();
				$results['contracts'] = $GLOBALS['structural_contracts_result'];
				break;
			case 'query-counts':
				structural_query_counts_scope();
				$results['query-counts'] = $GLOBALS['structural_query_result'];
				break;
			case 'cache-schema':
				structural_cache_schema_scope();
				$results['cache-schema'] = $GLOBALS['structural_cache_result'];
				break;
			default:
				structural_assert( false, 'Unknown structural scope: ' . $scope );
		}
	}
	echo (string) wp_json_encode(
		array(
			'status'         => 'passed',
			'scopes'         => $results,
			'skipped'        => array_values( array_unique( $GLOBALS['structural_skipped'] ?? array() ) ),
			'source_revision' => structural_env( 'FL_STRUCTURAL_SOURCE_REVISION' ),
			'source_dirty'   => '1' === structural_env( 'FL_STRUCTURAL_SOURCE_DIRTY' ),
		),
		JSON_UNESCAPED_SLASHES
	) . PHP_EOL;
}

structural_main();
