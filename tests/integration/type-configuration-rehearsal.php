<?php
/**
 * Native JSON representation checks for managed resource-type configuration.
 *
 * The entrypoint is inert until the disposable file-command runner calls it.
 *
 * @package FreeLibrary\Tests\Integration
 */

declare( strict_types=1 );

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This admitted disposable fixture proves exact native table/option preimages and postimages without cached reads.

/**
 * Exercise real REST request decoding and exact persisted configuration bytes.
 *
 * @param array<string,int> $users Existing disposable synthetic user identities.
 * @return array<string,array<string,mixed>> Recorded native behavior observations.
 */
function filecmd_type_configuration_cases( array $users ): array {
	global $wpdb;
	$database = $wpdb;
	filecmd_assert( $database instanceof wpdb && ( $GLOBALS['wpdb'] ?? null ) === $database, 'type_config.original_driver' );
	filecmd_assert( defined( 'DB_NAME' ) && 1 === preg_match( '/\Afl_filecmd_[a-f0-9]{8}\z/D', (string) DB_NAME ), 'type_config.disposable_database' );
	filecmd_assert( defined( 'WP_INSTALLING' ) && true === WP_INSTALLING && true === wp_installing() && false === Free_Library_Transaction_State::is_active( $database ), 'type_config.installing_idle' );
	$actual_database = $database->get_var( 'SELECT DATABASE()' );
	$connection      = $database->get_var( 'SELECT CONNECTION_ID()' );
	$autocommit      = $database->get_var( 'SELECT @@SESSION.autocommit' );
	$terms_table     = filecmd_table( 'terms' );
	$relations_table = filecmd_table( 'term_relationships' );
	$engine          = $database->get_var( $database->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $terms_table ) );
	filecmd_assert( DB_NAME === $actual_database && ctype_digit( (string) $connection ) && '1' === (string) $autocommit && 'InnoDB' === $engine && '' === $database->last_error, 'type_config.native_environment' );
	filecmd_assert( isset( $users['admin'] ) && is_int( $users['admin'] ) && $users['admin'] > 0, 'type_config.synthetic_admin' );
	$original_user        = get_current_user_id();
	$original_suppression = $database->suppress_errors;
	$entry_terms          = $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY term_id ASC', $terms_table ), ARRAY_A );
	$entry_relations      = $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY item_id ASC, term_id ASC', $relations_table ), ARRAY_A );
	$entry_option         = $database->get_row( $database->prepare( 'SELECT * FROM %i WHERE option_name = %s', $database->options, 'free_library_public_cache_version' ), ARRAY_A );
	filecmd_assert( is_array( $entry_terms ) && is_array( $entry_relations ) && ( null === $entry_option || is_array( $entry_option ) ) && '' === $database->last_error, 'type_config.preimages_available' );
	$cache_specs = array(
		array( 'free_library_public_cache_version', 'options' ),
		array( 'alloptions', 'options' ),
		array( 'notoptions', 'options' ),
		array( 'last_changed', free_library_public_cache_group() ),
	);
	$cache_image = static function () use ( $cache_specs ): array {
		$image = array();
		foreach ( $cache_specs as [ $key, $group ] ) {
			$found   = false;
			$value   = wp_cache_get( $key, $group, false, $found );
			$image[] = array(
				'found' => $found,
				'value' => $value,
			);
		}
		return $image;
	};
	$entry_cache = $cache_image();
	$owned_ids   = array();
	$cases       = array();
	$http_calls  = 0;
	$mail_calls  = (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 );
	$deny_http   = static function () use ( &$http_calls ) {
		++$http_calls;
		return new WP_Error( 'fixture_http_forbidden' );
	};
	add_filter( 'pre_http_request', $deny_http, PHP_INT_MAX );
	$database->suppress_errors( true );
	try {
		wp_set_current_user( $users['admin'] );
		filecmd_assert( current_user_can( 'manage_options' ), 'type_config.admin_capability' );
		require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-taxonomies-controller.php';
		$controller = new Free_Library_REST_Taxonomies_Controller();
		$token      = bin2hex( random_bytes( 8 ) );
		$name       = 'Type configuration ' . $token;
		$slug       = sanitize_title( $name );
		$existing   = $database->get_var( $database->prepare( 'SELECT term_id FROM %i WHERE taxonomy = %s AND slug = %s', $terms_table, 'type', $slug ) );
		filecmd_assert( null === $existing && '' === $database->last_error, 'type_config.synthetic_slug_unclaimed' );
		$make_request   = static function ( string $method, string $body, ?int $id = null ): WP_REST_Request {
			$request = new WP_REST_Request( $method, '/free-library/v1/taxonomies/type/terms' . ( null === $id ? '' : '/' . $id ) );
			$request->set_header( 'content-type', 'application/json' );
			$request->set_body( $body );
			$request->set_url_params(
				null === $id ? array( 'taxonomy' => 'type' ) : array(
					'taxonomy' => 'type',
					'id'       => $id,
				)
			);
			return $request;
		};
		$read_config    = static function ( int $id ) use ( $database, $terms_table ): string {
			$row = $database->get_row( $database->prepare( 'SELECT term_id, taxonomy, type_config FROM %i WHERE term_id = %d', $terms_table, $id ), ARRAY_A );
			filecmd_assert( is_array( $row ) && (string) $id === (string) $row['term_id'] && 'type' === $row['taxonomy'] && is_string( $row['type_config'] ) && '' === $database->last_error, 'type_config.exact_native_row' );
			return $row['type_config'];
		};
		$create_config  = '{"fields":{},"custom_fields":[],"extension":{"object":{},"list":[],"nested":[{},[]],"unknown":{"descriptor":{}}}}';
		$create_body    = '{"name":' . wp_json_encode( $name ) . ',"type_config":' . $create_config . '}';
		$create_request = $make_request( 'POST', $create_body );
		$parsed         = $create_request->get_json_params();
		filecmd_assert( is_array( $parsed ) && array() === $parsed['type_config']['extension']['object'] && array() === $parsed['type_config']['extension']['list'], 'type_config.actual_wordpress_associative_decode' );
		$created = $controller->create_term( $create_request );
		// Identify only this fixture's previously absent exact synthetic slug before
		// checking acknowledgment, so an uncertain create remains owned for cleanup.
		$created_id = $database->get_var( $database->prepare( 'SELECT term_id FROM %i WHERE taxonomy = %s AND slug = %s', $terms_table, 'type', $slug ) );
		if ( null !== $created_id && ctype_digit( (string) $created_id ) && (int) $created_id > 0 ) {
			$owned_ids[] = (int) $created_id;
		}
		filecmd_assert( $created instanceof WP_REST_Response && 201 === $created->get_status() && (int) ( $created->get_data()['id'] ?? 0 ) === (int) $created_id && isset( $created->get_data()['message'] ) && 1 === count( $owned_ids ) && '' === $database->last_error, 'type_config.create_acknowledged' );
		$id = $owned_ids[0];
		filecmd_assert( $create_config === $read_config( $id ), 'type_config.create_exact_json_bytes' );
		$decoded = json_decode( $read_config( $id ), false, 512, JSON_THROW_ON_ERROR );
		filecmd_assert( $decoded->fields instanceof stdClass && $decoded->extension->object instanceof stdClass && array() === $decoded->custom_fields && array() === $decoded->extension->list && $decoded->extension->nested[0] instanceof stdClass && array() === $decoded->extension->nested[1] && $decoded->extension->unknown->descriptor instanceof stdClass, 'type_config.create_container_shape' );
		$cases['create_shape'] = array(
			'status'                      => 201,
			'exact_json_bytes'            => true,
			'unknown_extensions_retained' => true,
		);

		$update_config  = '{"fields":{"title":{"enabled":true,"extension":{}}},"custom_fields":[],"extension":{"retained":{},"list":[]}}';
		$update_request = $make_request( 'PUT', '{"name":' . wp_json_encode( $name ) . ',"type_config":' . $update_config . '}', $id );
		$updated        = $controller->update_term( $update_request );
		filecmd_assert( $updated instanceof WP_REST_Response && 200 === $updated->get_status() && (int) ( $updated->get_data()['id'] ?? 0 ) === $id && isset( $updated->get_data()['message'] ) && $update_config === $read_config( $id ), 'type_config.update_exact_json_bytes' );
		$cases['update_shape'] = array(
			'status'           => 200,
			'exact_json_bytes' => true,
		);

		$override_request = $make_request( 'PUT', '{"name":' . wp_json_encode( $name ) . ',"type_config":{"body_only":{}}}', $id );
		$override_request->get_json_params();
		$override_request->set_param(
			'type_config',
			array(
				'override'  => array(),
				'extension' => array( 'retained' => true ),
			)
		);
		$overridden      = $controller->update_term( $override_request );
		$override_config = '{"override":[],"extension":{"retained":true}}';
		filecmd_assert( $overridden instanceof WP_REST_Response && 200 === $overridden->get_status() && (int) ( $overridden->get_data()['id'] ?? 0 ) === $id && $override_config === $read_config( $id ), 'type_config.explicit_parameter_override_dominates' );
		$cases['parameter_override'] = array(
			'status'                      => 200,
			'current_parameter_preserved' => true,
		);

		foreach ( array(
			'omitted' => '',
			'null'    => ',"type_config":null',
			'zero'    => ',"type_config":0',
		) as $label => $config_suffix ) {
			$request  = $make_request( 'PUT', '{"name":' . wp_json_encode( $name ) . $config_suffix . '}', $id );
			$response = $controller->update_term( $request );
			filecmd_assert( $response instanceof WP_REST_Response && 200 === $response->get_status() && (int) ( $response->get_data()['id'] ?? 0 ) === $id && $override_config === $read_config( $id ), 'type_config.' . $label . '_retains_existing_bytes' );
			$cases[ $label ] = array(
				'status'                       => 200,
				'existing_raw_bytes_preserved' => true,
			);
		}
		filecmd_assert( 0 === $http_calls && (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 ) === $mail_calls, 'type_config.no_http_or_mail' );
	} finally {
		remove_filter( 'pre_http_request', $deny_http, PHP_INT_MAX );
		try {
			filecmd_assert( ( $GLOBALS['wpdb'] ?? null ) === $database && $connection === $database->get_var( 'SELECT CONNECTION_ID()' ) && false === Free_Library_Transaction_State::is_active( $database ), 'type_config.original_idle_cleanup_session' );
			foreach ( array_unique( $owned_ids ) as $owned_id ) {
				$deleted = $database->delete( $terms_table, array( 'term_id' => $owned_id ), array( '%d' ) );
				filecmd_assert( in_array( $deleted, array( 0, 1 ), true ) && '' === $database->last_error, 'type_config.owned_term_cleanup' );
			}
			$remaining_terms     = $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY term_id ASC', $terms_table ), ARRAY_A );
			$remaining_relations = $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY item_id ASC, term_id ASC', $relations_table ), ARRAY_A );
			filecmd_assert( $entry_terms === $remaining_terms && $entry_relations === $remaining_relations && '' === $database->last_error, 'type_config.complete_table_preimages_restored' );
			if ( null === $entry_option ) {
				filecmd_assert( false !== $database->delete( $database->options, array( 'option_name' => 'free_library_public_cache_version' ), array( '%s' ) ), 'type_config.option_absence_restored' );
			} else {
				filecmd_assert( false !== $database->update( $database->options, $entry_option, array( 'option_id' => $entry_option['option_id'] ) ), 'type_config.option_row_restored' );
			}
			$restored_option = $database->get_row( $database->prepare( 'SELECT * FROM %i WHERE option_name = %s', $database->options, 'free_library_public_cache_version' ), ARRAY_A );
			filecmd_assert( $entry_option === $restored_option && '' === $database->last_error, 'type_config.exact_option_preimage_restored' );
		} finally {
			foreach ( $cache_specs as $index => [ $key, $group ] ) {
				if ( $entry_cache[ $index ]['found'] ) {
					filecmd_assert( true === wp_cache_set( $key, $entry_cache[ $index ]['value'], $group ), 'type_config.cache_preimage_restored' );
				} else {
					wp_cache_delete( $key, $group );
				}
			}
			$database->suppress_errors( $original_suppression );
			wp_set_current_user( $original_user );
		}
	}
	filecmd_assert( ( $GLOBALS['wpdb'] ?? null ) === $database && $connection === $database->get_var( 'SELECT CONNECTION_ID()' ) && false === Free_Library_Transaction_State::is_active( $database ) && $original_suppression === $database->suppress_errors && get_current_user_id() === $original_user && $entry_cache === $cache_image(), 'type_config.original_context_restored' );
	return $cases;
}
