<?php
/**
 * REST endpoints for localization and media variant operations.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-derived-editions.php';

if ( ! class_exists( 'Free_Library_Input' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-input.php';
}

/**
 * Registers REST endpoints for localization and media variant operations.
 *
 * @package FreeLibrary
 */
class Free_Library_REST_Localizations_Controller extends WP_REST_Controller {
	/**
	 * REST namespace used by the controller.
	 *
	 * @var string
	 */
	protected $namespace;

	/**
	 * Service used for localization operations and media track formatting.
	 *
	 * @var Free_Library_Localization_Service
	 */
	protected $service;

	/**
	 * Initialize the REST namespace and localization service.
	 */
	public function __construct() {
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();
		$this->service   = new Free_Library_Localization_Service();
	}

	/**
	 * Register language, localization and media variant routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/languages',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_languages' ),
					'permission_callback' => array( $this, 'read_languages_permissions_check' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save_language' ),
					'permission_callback' => array( $this, 'manage_languages_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/languages/(?P<language>[A-Za-z0-9_-]{2,35})',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'save_language' ),
					'permission_callback' => array( $this, 'manage_languages_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/items/(?P<id>[\d]+)/localizations',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_localizations' ),
					'permission_callback' => array( $this, 'read_localizations_permissions_check' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save_localization' ),
					'permission_callback' => array( $this, 'write_localization_permissions_check' ),
					'args'                => $this->localization_write_args(),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/items/(?P<id>[\d]+)/localizations/(?P<language>[A-Za-z0-9_-]{2,35})',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_localization' ),
					'permission_callback' => array( $this, 'read_localizations_permissions_check' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'save_localization' ),
					'permission_callback' => array( $this, 'write_localization_permissions_check' ),
					'args'                => $this->localization_write_args(),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/items/(?P<id>[\d]+)/localizations/(?P<language>[A-Za-z0-9_-]{2,35})/transition',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'transition_localization' ),
					'permission_callback' => array( $this, 'write_localization_permissions_check' ),
					'args'                => $this->localization_write_args(),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/items/(?P<id>[\d]+)/localizations/(?P<language>[A-Za-z0-9_-]{2,35})/unpublish',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'unpublish_localization' ),
					'permission_callback' => array( $this, 'publish_localization_permissions_check' ),
					'args'                => $this->localization_write_args(),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/items/(?P<id>[\d]+)/media-variants',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_media_variants' ),
					'permission_callback' => array( $this, 'read_media_variants_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/items/(?P<id>[\d]+)/media-variants/(?P<version_id>[\d]+)',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_media_variant' ),
					'permission_callback' => array( $this, 'write_media_variant_permissions_check' ),
				),
			)
		);
	}

	/**
	 * Describe the localization write fields visible in the REST schema.
	 *
	 * Provenance is accepted for compatibility and ignored: the server records
	 * it from the authenticated channel. Replacing a person's translation is a
	 * deliberate editorial act.
	 *
	 * @return array<string,array<string,mixed>> Route argument schema.
	 */
	private function localization_write_args(): array {
		return array(
			'provenance'             => array(
				'description' => 'Accepted for compatibility and ignored. The server records provenance from the channel: manual for a browser REST save, mcp for the MCP bridge and translation runs.',
			),
			'replace_person_version' => array(
				'type'        => 'boolean',
				'description' => 'Only an editor or administrator may replace or remove a person\'s translation, including publishing a model\'s working text over a person\'s live passage. Without it such a write or publication is refused.',
			),
		);
	}

	/**
	 * Return the existing registry listing, including its display fallback.
	 *
	 * @return WP_REST_Response|WP_Error Language records or migration refusal.
	 */
	public function get_languages() {
		$ready = $this->require_migration();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		return $this->language_records_response( free_library_get_content_language_records() );
	}

	/**
	 * Retain the existing enabled-language filter and response envelope.
	 *
	 * @param array<int, array<string, mixed>> $languages Observed language records.
	 * @return WP_REST_Response Existing language-list response.
	 */
	private function language_records_response( array $languages ): WP_REST_Response {
		if ( ! current_user_can( 'manage_options' ) ) {
			$languages = array_values(
				array_filter(
					$languages,
					static function ( array $language ): bool {
						return ! empty( $language['enabled'] );
					}
				)
			);
		}
		return new WP_REST_Response( array( 'languages' => $languages ), 200 );
	}

	/**
	 * Create or update a content-language registry entry.
	 *
	 * @param WP_REST_Request $request Request containing the route and language data.
	 * @return WP_REST_Response|WP_Error Language response or a finite failure.
	 */
	public function save_language( $request ) {
		global $wpdb;
		$permission = $this->require_callback_permission( $this->manage_languages_permissions_check() );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$data = $request->get_params();
		$code = free_library_normalize_language_code( $request['language'] ?? ( $data['language_code'] ?? '' ), 'und' );
		if ( 'und' === $code ) {
			return new WP_Error( 'invalid_language', __( 'A valid BCP 47 language is required.', 'free-library' ), array( 'status' => 400 ) );
		}

		$table        = Free_Library_Database::instance()->get_table_name( 'content_languages' );
		$table_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		if ( ! empty( $wpdb->last_error ) ) {
			return $this->language_save_failed();
		}
		if ( $table_exists !== $table ) {
			return $this->service->migration_required_error();
		}
		$enabled_input = array_key_exists( 'enabled', $data ) ? $this->sanitize_boolean_input( $data['enabled'], 'enabled' ) : null;
		if ( is_wp_error( $enabled_input ) ) {
			return $enabled_input;
		}
		$default_input = array_key_exists( 'is_default', $data ) ? $this->sanitize_boolean_input( $data['is_default'], 'is_default' ) : null;
		if ( is_wp_error( $default_input ) ) {
			return $default_input;
		}
		if ( false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
			return $this->language_save_failed();
		}
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This owned save requires current storage/row proof and explicit transaction controls; cached facts cannot prove completion.
		$engine = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table ) );
		if ( ! $this->database_diagnostic_is_clear( $wpdb ) || ! is_string( $engine ) || 'innodb' !== strtolower( $engine ) ) {
			return $this->language_save_failed();
		}
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return new WP_Error( 'language_save_failed', __( 'The language registry could not be updated.', 'free-library' ), array( 'status' => 500 ) );
		}
		if ( true !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Registry-owned transaction completion must execute on the current connection; SQL controls cannot use a cache.
			$wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			return $this->language_save_failed();
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table is the fixed content_languages identifier provided by Free_Library_Database; this lock query has no user-controlled values.
		if ( false === $wpdb->query( "SELECT id FROM {$table} ORDER BY id ASC FOR UPDATE" ) ) {
			$wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			return $this->language_save_failed();
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table is the fixed content_languages identifier provided by Free_Library_Database; language_code remains a prepared value.
		$existing = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE language_code = %s", $code ), ARRAY_A );
		if ( ! empty( $wpdb->last_error ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Registry-owned transaction completion must execute on the current connection; SQL controls cannot use a cache.
			$wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			return $this->language_save_failed();
		}
		$enabled         = null !== $enabled_input ? ( $enabled_input ? 1 : 0 ) : (int) ( $existing['enabled'] ?? 1 );
		$language_in_use = ! $enabled ? $this->language_is_in_use( $code ) : false;
		if ( is_wp_error( $language_in_use ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Registry-owned transaction completion must execute on the current connection; SQL controls cannot use a cache.
			$wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			return $language_in_use;
		}
		if ( ! $enabled && $language_in_use && empty( $data['confirm_disable'] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Registry-owned transaction completion must execute on the current connection; SQL controls cannot use a cache.
			$wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			return new WP_Error( 'language_in_use', __( 'This language is in use. Pass confirm_disable=true to hide it without deleting content.', 'free-library' ), array( 'status' => 409 ) );
		}
		$row = array(
			'language_code'  => $code,
			'english_name'   => sanitize_text_field( $data['english_name'] ?? ( $existing['english_name'] ?? strtoupper( $code ) ) ),
			'native_name'    => sanitize_text_field( $data['native_name'] ?? ( $existing['native_name'] ?? strtoupper( $code ) ) ),
			'text_direction' => 'rtl' === ( $data['text_direction'] ?? ( $existing['text_direction'] ?? 'ltr' ) ) ? 'rtl' : 'ltr',
			'enabled'        => $enabled,
			'sort_order'     => isset( $data['sort_order'] ) ? (int) $data['sort_order'] : (int) ( $existing['sort_order'] ?? 0 ),
			'is_default'     => null !== $default_input ? ( $default_input ? 1 : 0 ) : (int) ( $existing['is_default'] ?? 0 ),
			'youtube_code'   => sanitize_key( $data['youtube_code'] ?? ( $existing['youtube_code'] ?? free_library_get_youtube_language_code( $code ) ) ),
			'date_modified'  => current_time( 'mysql' ),
		);
		if ( $row['is_default'] ) {
			$row['enabled'] = 1;
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table is the fixed content_languages identifier provided by Free_Library_Database; this update has no user-controlled values.
			if ( false === $wpdb->query( "UPDATE {$table} SET is_default = 0" ) ) {
				$wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
				return $this->language_save_failed();
			}
		}
		if ( $existing ) {
			$saved = $wpdb->update( $table, $row, array( 'id' => (int) $existing['id'] ) );
		} else {
			$row['date_created'] = current_time( 'mysql' );
			$saved               = $wpdb->insert( $table, $row );
		}
		if ( false === $saved ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Registry-owned transaction completion must execute on the current connection; SQL controls cannot use a cache.
			$wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			return $this->language_save_failed();
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table is the fixed content_languages identifier provided by Free_Library_Database; this lookup has no user-controlled values.
		$default_id = $wpdb->get_var( "SELECT id FROM {$table} WHERE enabled = 1 AND is_default = 1 LIMIT 1" );
		if ( ! empty( $wpdb->last_error ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Registry-owned transaction completion must execute on the current connection; SQL controls cannot use a cache.
			$wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			return $this->language_save_failed();
		}
		if ( ! $default_id ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table is the fixed content_languages identifier provided by Free_Library_Database; this lookup has no user-controlled values.
			$fallback_id = (int) $wpdb->get_var( "SELECT id FROM {$table} WHERE enabled = 1 ORDER BY sort_order ASC, language_code ASC LIMIT 1" );
			if ( ! empty( $wpdb->last_error ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Registry-owned transaction completion must execute on the current connection; SQL controls cannot use a cache.
				$wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
				return $this->language_save_failed();
			}
			if ( $fallback_id > 0 && false === $wpdb->update( $table, array( 'is_default' => 1 ), array( 'id' => $fallback_id ) ) ) {
				$wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
				return $this->language_save_failed();
			}
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Registry-owned transaction completion must execute on the current connection; SQL controls cannot use a cache.
		if ( false === $wpdb->query( 'COMMIT AND NO CHAIN NO RELEASE' ) ) {
			$wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			return $this->language_save_failed();
		}
		if ( function_exists( 'free_library_language_registry_memo_reset' ) ) {
			free_library_language_registry_memo_reset();
		}
		if ( ! Free_Library_Public_Cache_Completion::complete() ) {
			$this->recover_public_cache_after_language_save( $code );
		}
		$ready = $this->require_migration();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		$languages = free_library_read_content_language_records();
		if ( false === $languages ) {
			return $this->language_save_failed();
		}
		foreach ( $languages as $language ) {
			if ( $language['language_code'] === $code ) {
				return $this->language_records_response( $languages );
			}
		}
		return $this->language_save_failed();
	}

	/**
	 * Return localization records using the established public or edit context.
	 *
	 * @param WP_REST_Request $request REST request containing the item ID and context.
	 * @return WP_REST_Response|WP_Error Localization response or a not-found/unavailable error.
	 */
	public function get_localizations( $request ) {
		global $wpdb;
		$enabled = $this->require_localization_feature();
		if ( is_wp_error( $enabled ) ) {
			return $enabled;
		}
		$item = $this->service->get_item_row( (int) $request['id'] );
		if ( ! empty( $wpdb->last_error ) || ( null !== $item && ! is_array( $item ) ) ) {
			return new WP_Error(
				'catalogue_unavailable',
				__( 'The catalogue is temporarily unavailable.', 'free-library' ),
				array( 'status' => 503 )
			);
		}
		if ( ! $item ) {
			return new WP_Error( 'rest_item_not_found', __( 'Invalid item ID.', 'free-library' ), array( 'status' => 404 ) );
		}
		$include_drafts = 'edit' === $request->get_param( 'context' ) && free_library_user_can_edit_item( (int) $request['id'] );
		$localizations  = $this->service->list_localizations( (int) $request['id'], $include_drafts );
		if ( is_wp_error( $localizations ) ) {
			return $localizations;
		}
		return new WP_REST_Response(
			array(
				'item_id'          => (int) $request['id'],
				'source_language'  => free_library_normalize_language_code( $item['language_code'] ?? '', 'und' ),
				'source_hash'      => $this->service->get_source_hash( $item ),
				'content_revision' => (int) ( $item['content_revision'] ?? 1 ),
				'localizations'    => $localizations,
			),
			200
		);
	}

	/**
	 * Return a working row or public snapshot after the established feature gate.
	 *
	 * @param WP_REST_Request $request Item, language and optional edit context.
	 * @return WP_REST_Response|WP_Error Observed localization or a finite failure.
	 */
	public function get_localization( $request ) {
		$enabled = $this->require_localization_feature();
		if ( is_wp_error( $enabled ) ) {
			return $enabled;
		}
		$include_drafts = 'edit' === $request->get_param( 'context' )
			&& free_library_user_can_edit_item( (int) $request['id'] );
		$row            = $include_drafts
			? $this->service->get_localization( (int) $request['id'], $request['language'] )
			: $this->service->get_public_localization( (int) $request['id'], $request['language'] );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( ! $row ) {
			return new WP_Error( 'localization_not_found', __( 'Localization not found.', 'free-library' ), array( 'status' => 404 ) );
		}
		return new WP_REST_Response( $row, 200 );
	}

	/**
	 * Save an item's localization through the localization service.
	 *
	 * @param WP_REST_Request $request Request containing the item and localization data.
	 * @return WP_REST_Response|WP_Error Saved localization or a finite failure.
	 */
	public function save_localization( $request ) {
		$permission = $this->require_callback_permission( $this->write_localization_permissions_check( $request ) );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$data     = $request->get_params();
		$language = $request['language'] ?? ( $data['language_code'] ?? '' );
		$result   = $this->service->save_localization( (int) $request['id'], $language, $data );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * Request a status transition for an item's localization.
	 *
	 * @param WP_REST_Request $request Request containing the item, language and transition data.
	 * @return WP_REST_Response|WP_Error Transition result or a finite failure.
	 */
	public function transition_localization( $request ) {
		$permission = $this->require_callback_permission( $this->write_localization_permissions_check( $request ) );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$result = $this->service->transition(
			(int) $request['id'],
			$request['language'],
			$request->get_param( 'status' ),
			$request->get_param( 'expected_revision' ),
			true === $request->get_param( 'replace_person_version' )
		);
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * Request unpublishing of an item's localization.
	 *
	 * @param WP_REST_Request $request Request containing the item, language and expected revision.
	 * @return WP_REST_Response|WP_Error Unpublish result or a finite failure.
	 */
	public function unpublish_localization( $request ) {
		$permission = $this->require_callback_permission( $this->publish_localization_permissions_check( $request ) );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$result = $this->service->unpublish(
			(int) $request['id'],
			$request['language'],
			$request->get_param( 'expected_revision' ),
			true === $request->get_param( 'replace_person_version' )
		);
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * Return media tracks for the requested public or edit context.
	 *
	 * @param WP_REST_Request $request Request containing the item and optional edit context.
	 * @return WP_REST_Response|WP_Error Media tracks or a finite failure.
	 */
	public function get_media_variants( $request ) {
		$enabled = $this->require_variant_player_feature();
		if ( is_wp_error( $enabled ) ) {
			return $enabled;
		}
		$read            = new Free_Library_Item_Read_Service();
		$include_unready = 'edit' === $request->get_param( 'context' )
			&& free_library_user_can_edit_item( (int) $request['id'] );
		$item            = $include_unready
			? $read->get_item_media_context_for_edit( (int) $request['id'] )
			: $read->get_item_media_context( (int) $request['id'], free_library_get_request_share_token( $request ) );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		return new WP_REST_Response(
			array(
				'item_id'          => (int) $request['id'],
				'content_revision' => (int) ( $item['content_revision'] ?? 1 ),
				'media_tracks'     => $this->service->build_media_tracks( $item['versions'] ?? array(), $include_unready ),
			),
			200
		);
	}

	/**
	 * Save variant metadata in an owned transaction with required subtitle proof.
	 *
	 * @param WP_REST_Request $request Authorized metadata patch.
	 * @return WP_REST_Response|WP_Error Current tracks or finite failure.
	 */
	public function update_media_variant( $request ) {
		global $wpdb;
		$permission = $this->require_callback_permission( $this->write_media_variant_permissions_check( $request ) );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$previous_suppression = $wpdb->suppress_errors( true );
		try {
			// Never let this owned REST save replace or commit a caller transaction.
			if ( false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
				return $this->media_variant_save_failed();
			}
			if ( ! $this->service->schema_ready() ) {
				return $this->service->migration_required_error();
			}
			$item_id    = (int) $request['id'];
			$version_id = (int) $request['version_id'];
			$data       = $request->get_params();
			$items      = Free_Library_Database::instance()->get_table_name( 'items' );
			$versions   = Free_Library_Database::instance()->get_table_name( 'item_versions' );
			foreach ( array( $items, $versions ) as $table ) {
				$wpdb->last_error = '';
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This owned save requires current storage/row proof and explicit transaction controls; cached facts cannot prove completion.
				$engine = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table ) );
				if ( ! $this->database_diagnostic_is_clear( $wpdb ) || ! is_string( $engine ) || 'innodb' !== strtolower( $engine ) ) {
					return $this->media_variant_save_failed();
				}
			}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This owned save requires current storage/row proof and explicit transaction controls; cached facts cannot prove completion.
			$item = $wpdb->get_row( $wpdb->prepare( 'SELECT content_revision FROM %i WHERE id = %d', $items, $item_id ), ARRAY_A );
			if ( ! empty( $wpdb->last_error ) ) {
				return $this->media_variant_save_failed();
			}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This owned save requires current storage/row proof and explicit transaction controls; cached facts cannot prove completion.
			$version = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d AND item_id = %d', $versions, $version_id, $item_id ), ARRAY_A );
			if ( ! empty( $wpdb->last_error ) ) {
				return $this->media_variant_save_failed();
			}
			if ( ! $item || ! $version ) {
				return new WP_Error( 'media_variant_not_found', __( 'Media variant not found.', 'free-library' ), array( 'status' => 404 ) );
			}
			$expected_revision = Free_Library_Input::strict_id( $data['expected_revision'] ?? null ) ?? 0;
			if ( $expected_revision < 1 || $expected_revision !== (int) $item['content_revision'] ) {
				return new WP_Error(
					'item_revision_conflict',
					__( 'The item was changed by another editor.', 'free-library' ),
					array(
						'status'            => 409,
						'expected_revision' => (int) $item['content_revision'],
					)
				);
			}

			$updates = array();
			if ( isset( $data['language_code'] ) ) {
				$updates['language_code'] = free_library_normalize_language_code( $data['language_code'], 'und' );
			}
			if ( isset( $data['timeline_group'] ) ) {
				$timeline_group            = sanitize_key( $data['timeline_group'] );
				$updates['timeline_group'] = '' !== $timeline_group ? $timeline_group : 'original';
			}
			if ( isset( $data['version_role'] ) ) {
				$role = sanitize_key( $data['version_role'] );
				if ( ! in_array( $role, array( 'main', 'dub', 'subtitle', 'transcript', 'translated_document' ), true ) ) {
					return new WP_Error( 'invalid_media_role', __( 'Invalid media role.', 'free-library' ), array( 'status' => 400 ) );
				}
				$updates['version_role'] = $role;
			}
			if ( isset( $data['variant_label'] ) ) {
				$updates['variant_label'] = sanitize_text_field( $data['variant_label'] );
			}
			if ( isset( $data['is_primary'] ) ) {
				$primary_input = $this->sanitize_boolean_input( $data['is_primary'], 'is_primary' );
				if ( is_wp_error( $primary_input ) ) {
					return $primary_input;
				}
				$updates['is_primary'] = $primary_input ? 1 : 0;
			}
			if ( ! empty( $data['validate_playback'] ) ) {
				$validation = ( new Free_Library_Media_Service() )->validate_version_playback( $version );
				if ( is_wp_error( $validation ) ) {
					return $validation;
				}
				$updates['playback_compatible'] = 1;
			}
			if ( empty( $updates ) ) {
				return new WP_Error( 'empty_media_patch', __( 'No supported media metadata was supplied.', 'free-library' ), array( 'status' => 400 ) );
			}

			$effective_version = array_merge( $version, $updates );
			// Neither the main place nor the rewriting of a subtitle may publish an edition (ADR-0209).
			if ( Free_Library_Derived_Editions::WAITING === (string) ( $version['readiness_status'] ?? '' ) && ( ! empty( $updates['is_primary'] ) || 'subtitle' === ( $effective_version['version_role'] ?? '' ) ) ) {
				return new WP_Error( 'media_version_waiting', __( 'An edition that is waiting to be published can be neither the primary file nor a subtitle. Publish it first.', 'free-library' ), array( 'status' => 409 ) );
			}
			if ( 'subtitle' === ( $effective_version['version_role'] ?? 'main' ) ) {
				$is_canonical = 'local_file' === ( $effective_version['source_type'] ?? '' )
				&& 'text/vtt' === ( $effective_version['file_type'] ?? '' )
				&& preg_match( '/\.vtt$/i', (string) ( $effective_version['original_filename'] ?? '' ) )
				&& ! empty( $effective_version['source_hash'] );
				if ( ! $is_canonical ) {
					$canonical = ( new Free_Library_Media_Service() )->canonicalize_subtitle_version(
						(object) $effective_version,
						$item_id,
						$effective_version['language_code'] ?? 'und',
						$effective_version['timeline_group'] ?? 'original'
					);
					if ( is_wp_error( $canonical ) ) {
						return $canonical;
					}
					$updates = array_merge( $updates, $canonical );
				}
			}

			// Canonicalization may have written provider/local bytes. Recheck ownership
			// before starting, and retain those bytes on every uncertain database exit.
			if ( false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
				return $this->media_variant_save_failed();
			}
			$rollback = static function () use ( $wpdb ) {
				try {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This owned save requires current storage/row proof and explicit transaction controls; cached facts cannot prove completion.
					$wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
				} catch ( Throwable $error ) {
					// Retain external bytes when abort completion is uncertain.
					unset( $error );
				}
			};
			try {
				$wpdb->last_error = '';
				try {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This owned save requires current storage/row proof and explicit transaction controls; cached facts cannot prove completion.
					$started = $wpdb->query( 'START TRANSACTION' );
				} catch ( Throwable $error ) {
					$started = false;
				}
				if ( 0 !== $started || ! $this->database_diagnostic_is_clear( $wpdb ) || true !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
					$rollback();
					return $this->media_variant_save_failed();
				}
				$wpdb->last_error = '';
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This owned save requires current storage/row proof and explicit transaction controls; cached facts cannot prove completion.
				$locked_version = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d AND item_id = %d FOR UPDATE', $versions, $version_id, $item_id ), ARRAY_A );
				if ( ! $this->database_diagnostic_is_clear( $wpdb ) || ! is_array( $locked_version ) ) {
					$rollback();
					return $this->media_variant_save_failed();
				}
				if ( $locked_version !== $version ) {
					$rollback();
					return new WP_Error( 'item_revision_conflict', __( 'The item was changed by another editor.', 'free-library' ), array( 'status' => 409 ) );
				}
				$wpdb->last_error = '';
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This owned save requires current storage/row proof and explicit transaction controls; cached facts cannot prove completion.
				$updated = $wpdb->update(
					$versions,
					$updates,
					array(
						'id'      => $version_id,
						'item_id' => $item_id,
					)
				);
				if ( ! $this->database_diagnostic_is_clear( $wpdb ) || ! is_int( $updated ) || ( 0 !== $updated && 1 !== $updated ) ) {
					$rollback();
					return $this->media_variant_save_failed();
				}
				$wpdb->last_error = '';
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This owned save requires current storage/row proof and explicit transaction controls; cached facts cannot prove completion.
				$persisted = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d AND item_id = %d FOR UPDATE', $versions, $version_id, $item_id ), ARRAY_A );
				if ( ! $this->database_diagnostic_is_clear( $wpdb ) || ! is_array( $persisted ) ) {
					$rollback();
					return $this->media_variant_save_failed();
				}
				foreach ( $updates as $field => $value ) {
					if ( ! array_key_exists( $field, $persisted ) || ( $value !== $persisted[ $field ] && ( ! is_int( $value ) || (string) $value !== $persisted[ $field ] ) ) ) {
						$rollback();
						return $this->media_variant_save_failed();
					}
				}
				$wpdb->last_error = '';
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This owned save requires current storage/row proof and explicit transaction controls; cached facts cannot prove completion.
				$revision_updated = $wpdb->query(
					$wpdb->prepare(
						'UPDATE %i SET content_revision = content_revision + 1, date_modified = %s WHERE id = %d AND content_revision = %d',
						$items,
						current_time( 'mysql' ),
						$item_id,
						(int) $item['content_revision']
					)
				);
				if ( ! $this->database_diagnostic_is_clear( $wpdb ) || ( 0 !== $revision_updated && 1 !== $revision_updated ) ) {
					$rollback();
					return $this->media_variant_save_failed();
				}
				if ( 0 === $revision_updated ) {
					$rollback();
					// A failed/ambiguous rollback is not authority to delete canonical bytes.
					return new WP_Error( 'item_revision_conflict', __( 'The item was changed by another editor.', 'free-library' ), array( 'status' => 409 ) );
				}
				$effective_role      = $updates['version_role'] ?? $version['version_role'];
				$effective_readiness = $updates['readiness_status'] ?? ( $version['readiness_status'] ?? 'ready' );
				if ( 'subtitle' === $effective_role && 'ready' === $effective_readiness ) {
					$canonical_enforced = ( new Free_Library_Media_Service() )->enforce_canonical_subtitle(
						$item_id,
						$updates['language_code'] ?? $version['language_code'],
						$updates['timeline_group'] ?? $version['timeline_group'],
						$version_id
					);
					if ( is_wp_error( $canonical_enforced ) || $canonical_enforced < 0 ) {
						$rollback();
						// A failed/ambiguous rollback is not authority to delete canonical bytes.
						return new WP_Error( 'media_variant_save_failed', __( 'The subtitle track could not be made canonical.', 'free-library' ), array( 'status' => 500 ) );
					}
				}
				$wpdb->last_error = '';
				try {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This owned save requires current storage/row proof and explicit transaction controls; cached facts cannot prove completion.
					$committed = $wpdb->query( 'COMMIT AND NO CHAIN NO RELEASE' );
				} catch ( Throwable $error ) {
					$committed = false;
				}
				if ( 0 !== $committed || ! $this->database_diagnostic_is_clear( $wpdb ) || false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
					// COMMIT failure is durability-ambiguous; preserve any new reference that a committed row may need.
					$rollback();
					return $this->media_variant_save_failed();
				}
			} catch ( Throwable $error ) {
				$rollback();
				return $this->media_variant_save_failed();
			}
			free_library_bump_public_cache_version();
			$updated_item = ( new Free_Library_Item_Read_Service() )->get_item_media_context_for_edit( $item_id );
			if ( is_wp_error( $updated_item ) ) {
				return $updated_item;
			}
			return new WP_REST_Response(
				array(
					'item_id'          => $item_id,
					'content_revision' => (int) ( $updated_item['content_revision'] ?? ( (int) $item['content_revision'] + 1 ) ),
					'media_tracks'     => $this->service->build_media_tracks( $updated_item['versions'] ?? array(), true ),
				),
				200
			);
		} catch ( Throwable $error ) {
			return $this->media_variant_save_failed();
		} finally {
			$wpdb->suppress_errors( $previous_suppression );
		}
	}
	/**
	 * Check whether the request may read item localizations.
	 *
	 * @param WP_REST_Request $request Request containing the item and access context.
	 * @return bool|WP_Error Permission decision or an unavailable/not-found error.
	 */
	public function read_localizations_permissions_check( $request ) {
		$enabled = $this->require_localization_feature();
		if ( is_wp_error( $enabled ) ) {
			return $enabled;
		}
		return $this->read_item_permissions_check( $request );
	}

	/**
	 * Check whether the request may write an item's localization.
	 *
	 * @param WP_REST_Request $request Request containing the item ID.
	 * @return bool|WP_Error Permission decision or an unavailable error.
	 */
	public function write_localization_permissions_check( $request ) {
		$enabled = $this->require_localization_feature();
		if ( is_wp_error( $enabled ) ) {
			return $enabled;
		}
		return $this->may_write_item( (int) $request['id'] );
	}

	/**
	 * Check whether the request may publish or unpublish an item's localization.
	 *
	 * @param WP_REST_Request $request Request containing the item ID.
	 * @return bool|WP_Error Permission decision or an unavailable error.
	 */
	public function publish_localization_permissions_check( $request ) {
		$enabled = $this->require_localization_feature();
		if ( is_wp_error( $enabled ) ) {
			return $enabled;
		}
		$allowed = $this->may_write_item( (int) $request['id'] );
		return true === $allowed ? free_library_is_editor_or_admin() || $this->can_manage_lms_projection() : $allowed;
	}

	/**
	 * Check language-registry readiness and language-management capability.
	 *
	 * @return bool|WP_Error Permission decision or a migration error.
	 */
	public function manage_languages_permissions_check() {
		$ready = $this->require_migration();
		return is_wp_error( $ready ) ? $ready : current_user_can( 'manage_options' );
	}

	/**
	 * Check whether language-registry reads are available.
	 *
	 * @return bool|WP_Error Readiness decision or a migration error.
	 */
	public function read_languages_permissions_check() {
		return $this->require_migration();
	}

	/**
	 * Check whether the request may read item media variants.
	 *
	 * @param WP_REST_Request $request Request containing the item and access context.
	 * @return bool|WP_Error Permission decision or an unavailable/not-found error.
	 */
	public function read_media_variants_permissions_check( $request ) {
		$enabled = $this->require_variant_player_feature();
		if ( is_wp_error( $enabled ) ) {
			return $enabled;
		}
		return $this->read_item_permissions_check( $request );
	}

	/**
	 * Check whether the request may update an item's media variant.
	 *
	 * @param WP_REST_Request $request Request containing the item ID.
	 * @return bool|WP_Error Permission decision or an unavailable error.
	 */
	public function write_media_variant_permissions_check( $request ) {
		$enabled = $this->require_variant_player_feature();
		if ( is_wp_error( $enabled ) ) {
			return $enabled;
		}
		return $this->may_write_item( (int) $request['id'] );
	}

	/**
	 * Decode a scalar flag while preserving WordPress null and numeric coercion.
	 *
	 * Callers retain their own omission rules and validate before write effects.
	 *
	 * @param mixed  $value     Raw request value.
	 * @param string $parameter Fixed request field name for a bounded error.
	 * @return bool|WP_Error Normalized scalar flag or an invalid-value error.
	 */
	private function sanitize_boolean_input( $value, string $parameter ): bool|WP_Error {
		if ( null === $value ) {
			return false;
		}
		if ( is_float( $value ) ) {
			return 0.0 !== $value;
		}
		if ( ! is_bool( $value ) && ! is_string( $value ) && ! is_int( $value ) ) {
			return new WP_Error(
				'invalid_boolean_value',
				__( 'Invalid boolean value.', 'free-library' ),
				array(
					'status'    => 400,
					'parameter' => $parameter,
				)
			);
		}
		return rest_sanitize_boolean( $value );
	}

	/**
	 * Observe the current native diagnostic on the operation's exact connection.
	 *
	 * @param wpdb $database Existing operation connection.
	 * @phpstan-impure
	 * @return bool Whether the current diagnostic is exactly the empty string.
	 */
	private function database_diagnostic_is_clear( $database ): bool {
		return '' === $database->last_error;
	}

	/**
	 * Check whether a language code is referenced by item content.
	 *
	 * @param string $code Normalized language code to check.
	 * @return bool|WP_Error Whether the code is in use or a registry error.
	 */
	private function language_is_in_use( $code ) {
		global $wpdb;
		$db            = Free_Library_Database::instance();
		$items         = $db->get_table_name( 'items' );
		$versions      = $db->get_table_name( 'item_versions' );
		$localizations = $db->get_table_name( 'item_localizations' );
		$in_use        = $wpdb->get_var(
			$wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- All three tables are fixed canonical identifiers provided by Free_Library_Database; language codes remain prepared values.
				"SELECT 1 FROM {$items} WHERE language_code = %s UNION SELECT 1 FROM {$versions} WHERE language_code = %s UNION SELECT 1 FROM {$localizations} WHERE language_code = %s LIMIT 1",
				$code,
				$code,
				$code
			)
		);
		return ! empty( $wpdb->last_error ) ? $this->language_save_failed() : (bool) $in_use;
	}

	/**
	 * Build the language-registry save error.
	 *
	 * @return WP_Error Language-registry failure.
	 */
	private function language_save_failed() {
		return new WP_Error( 'language_save_failed', __( 'The language registry could not be updated.', 'free-library' ), array( 'status' => 500 ) );
	}

	/**
	 * Recover the public cache step after a committed language-registry save.
	 *
	 * The save is already committed when this runs, so a failing cache step
	 * must not turn the answer into an error: the readback still answers the
	 * saved registry. A direct generation bump orphans entries cached under
	 * the old generation, and the same invalidation is scheduled again at
	 * shutdown when the plugin's invalidation helper is loaded.
	 *
	 * @param string $code Saved language code, for the log line.
	 */
	private function recover_public_cache_after_language_save( string $code ): void {
		error_log( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Logged after a committed registry save whose cache step failed; the save's own answer stands and the cache retries below.
			sprintf(
				'Free Library localization: public cache completion failed after the committed language registry save for %s; retrying the invalidation directly.',
				$code
			)
		);
		try {
			if ( function_exists( 'free_library_bump_public_cache_version' ) ) {
				free_library_bump_public_cache_version();
			}
		} catch ( Throwable ) {
			error_log( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Logged so a failed cache recovery after a committed save can still be found; the save's own answer stands.
				sprintf( 'Free Library localization: retrying the public cache invalidation also failed after the committed language registry save for %s.', $code )
			);
		}
	}

	/**
	 * Build the media-variant save error.
	 *
	 * @return WP_Error Media-variant failure.
	 */
	private function media_variant_save_failed() {
		return new WP_Error( 'media_variant_save_failed', __( 'The media variant could not be updated.', 'free-library' ), array( 'status' => 500 ) );
	}

	/**
	 * Check edit authority or the existing observed-item metadata policy.
	 *
	 * @param WP_REST_Request $request Item and optional edit/share-token context.
	 * @return bool|WP_Error Permission decision or an unavailable/not-found error.
	 */
	private function read_item_permissions_check( $request ) {
		$item_id = (int) $request['id'];
		if ( 'edit' === $request->get_param( 'context' ) ) {
			return free_library_user_can_edit_item( $item_id );
		}

		$item = $this->service->get_item_row( $item_id );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		if ( ! $item ) {
			return new WP_Error( 'rest_item_not_found', __( 'Invalid item ID.', 'free-library' ), array( 'status' => 404 ) );
		}
		$published = 'publish' === ( $item['status'] ?? '' );
		if ( $published && ! empty( Free_Library_Policy_Service::decide_item_metadata_view( $item, free_library_get_request_share_token( $request ) )['allowed'] ) ) {
			return true;
		}
		if ( Free_Library_Policy_Service::conceals_item( $item ) ) {
			return new WP_Error( 'rest_item_not_found', __( 'Invalid item ID.', 'free-library' ), array( 'status' => 404 ) );
		}
		return $published ? false : new WP_Error( 'rest_forbidden', __( 'You do not have permission to view this item.', 'free-library' ), array( 'status' => 403 ) );
	}

	/**
	 * Whether the current account may write to a work. One that it is not told of
	 * is answered as one that is not there (ADR-0220).
	 *
	 * @param int $item_id Work.
	 * @return bool|WP_Error
	 */
	private function may_write_item( int $item_id ) {
		$writable = free_library_assert_item_library_writable( $item_id );
		if ( is_wp_error( $writable ) ) {
			return $writable;
		}
		if ( free_library_user_can_edit_item( $item_id ) ) {
			return true;
		}
		return Free_Library_Policy_Service::conceals_item( free_library_get_item_for_permissions( $item_id ) )
			? new WP_Error( 'rest_item_not_found', __( 'The Library item does not exist.', 'free-library' ), array( 'status' => 404 ) )
			: false;
	}

	/**
	 * Check whether the localization migration is ready.
	 *
	 * @return bool|WP_Error Readiness result or a migration error.
	 */
	private function require_migration() {
		return free_library_localization_migration_ready()
			? true
			: $this->service->migration_required_error();
	}

	/**
	 * Check migration readiness and localization feature availability.
	 *
	 * @return bool|WP_Error Feature result or an unavailable error.
	 */
	private function require_localization_feature() {
		$ready = $this->require_migration();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		return free_library_localization_feature_enabled()
			? true
			: new WP_Error( 'free_library_feature_disabled', __( 'Library localization is not enabled.', 'free-library' ), array( 'status' => 503 ) );
	}

	/**
	 * Check migration readiness and media variant feature availability.
	 *
	 * @return bool|WP_Error Feature result or an unavailable error.
	 */
	private function require_variant_player_feature() {
		$ready = $this->require_migration();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		return free_library_variant_player_feature_enabled()
			? true
			: new WP_Error( 'free_library_feature_disabled', __( 'Library media variants are not enabled.', 'free-library' ), array( 'status' => 503 ) );
	}

	/**
	 * Require an exact allow result from a REST permission callback.
	 *
	 * @param mixed $permission Permission callback result.
	 * @return bool|WP_Error Allow result or a forbidden/error result.
	 */
	private function require_callback_permission( $permission ) {
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		return true === $permission
			? true
			: new WP_Error( 'rest_forbidden', __( 'You do not have permission to perform this action.', 'free-library' ), array( 'status' => 403 ) );
	}

	/**
	 * Admit only the bundled adapter's exact gateway-backed publishing override.
	 *
	 * @return bool Whether the current principal has the finite override.
	 */
	private function can_manage_lms_projection() {
		if ( ! class_exists( 'Free_Library_LMS_Authoring_Adapter' ) ) {
			return false;
		}
		try {
			$decision = Free_Library_LMS_Authoring_Adapter::authorize_library_operation( 'lms_localization_publish', get_current_user_id() );
		} catch ( Throwable $error ) {
			return false;
		}
		$keys = array_keys( $decision );
		sort( $keys );
		return array( 'action', 'contract_version', 'decision', 'reason', 'source' ) === $keys
			&& 'allow' === ( $decision['decision'] ?? null )
			&& 'legacy_global_lms_authoring' === ( $decision['reason'] ?? null )
			&& 'lms_localization_publish' === ( $decision['action'] ?? null )
			&& 1 === ( $decision['contract_version'] ?? null )
			&& 'gateway' === ( $decision['source'] ?? null );
	}
}
