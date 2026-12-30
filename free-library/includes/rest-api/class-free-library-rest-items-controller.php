<?php
/**
 * Registers and dispatches the existing item REST operations.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Public_Equivalents' ) ) {
	require_once dirname( __DIR__ ) . '/class-free-library-public-equivalents.php';
}

if ( ! class_exists( 'Free_Library_Catalogue_Seed_Service' ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-catalogue-seed-service.php';
}
require_once dirname( __DIR__ ) . '/core/class-free-library-item-outline-cursor.php';
require_once dirname( __DIR__ ) . '/core/class-free-library-own-works.php';

if ( ! class_exists( 'Free_Library_Item_Edit_Read_Context' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-item-edit-read-context.php';
}

if ( ! class_exists( 'Free_Library_Sharing_Input' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-sharing-input.php';
}

if ( ! class_exists( 'Free_Library_Sharing_Service' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-sharing-service.php';
}

if ( ! class_exists( 'Free_Library_Sharing_Removal_Input' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-sharing-removal-input.php';
}

if ( ! class_exists( 'Free_Library_Share_Notification_Store', false ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-share-notification-store.php';
}

if ( ! class_exists( 'Free_Library_Item_Order_Service' ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-item-order-service.php';
}

if ( ! class_exists( 'Free_Library_Item_Input' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-item-input.php';
}
if ( ! class_exists( 'Free_Library_Group_Adapter' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-group-adapter.php';
}

if ( ! class_exists( 'Free_Library_Origins', false ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-origins.php';
}

require_once dirname( __DIR__ ) . '/core/class-free-library-share-link-token.php';
require_once dirname( __DIR__ ) . '/services/class-free-library-work-audience.php';

/**
 * REST API Items Controller.
 */
class Free_Library_REST_Items_Controller extends WP_REST_Controller {

	/**
	 * Current REST namespace.
	 *
	 * @var string
	 */
	protected $namespace;
	/**
	 * Item route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'items';

	/**
	 * Current policy-qualified item reader.
	 *
	 * @var Free_Library_Item_Read_Service
	 */
	protected $read_service;
	/**
	 * Existing full-form item writer.
	 *
	 * @var Free_Library_Item_Write_Service|null
	 */
	protected $write_service = null;

	/**
	 * Initialize the item reader; mutations retain their own writer construction.
	 */
	public function __construct() {
		$this->namespace    = Free_Library_REST_API::instance()->get_namespace();
		$this->read_service = new Free_Library_Item_Read_Service();
	}

	/**
	 * Register the routes for items.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/bulk-update',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'retired_bulk_update_items' ),
					'permission_callback' => array( $this, 'catalogue_write_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/reorder',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'reorder_items' ),
					'permission_callback' => array( $this, 'catalogue_write_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/settings/quick-filters',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_quick_filters' ),
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'retired_quick_filter_write' ),
					'permission_callback' => array( $this, 'catalogue_write_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/facets',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_facets' ),
					'permission_callback' => '__return_true',
					'args'                => $this->get_collection_params() + array(
						// The service trims and measures it.
						'author_search' => array(
							'type'        => 'string',
							'description' => __( 'Only authors whose name or alias contains this text, up to 100 characters.', 'free-library' ),
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => '__return_true',
					'args'                => $this->get_collection_params(),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this, 'create_item_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/shared-with-me',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_shared_with_me' ),
					'permission_callback' => array( $this, 'check_logged_in' ),
					'args'                => $this->get_collection_params(),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)/share',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item_sharing' ),
					'permission_callback' => array( $this, 'share_item_permissions_check' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'share_item' ),
					'permission_callback' => array( $this, 'share_item_permissions_check' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'unshare_item' ),
					'permission_callback' => array( $this, 'share_item_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)/audience',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item_audience' ),
					'permission_callback' => array( $this, 'check_logged_in' ),
				),
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'change_item_audience' ),
					'permission_callback' => array( $this, 'check_logged_in' ),
					'args'                => array(
						'audience' => array(
							'type'        => 'string',
							'enum'        => Free_Library_Work_Audience::CHOICES,
							'required'    => true,
							'description' => 'Who sees the item: me, people (named in people), library (everybody with an account) or internet.',
						),
						'people'   => array(
							'type'        => 'array',
							'items'       => array(
								'type'    => 'integer',
								'minimum' => 1,
							),
							'maxItems'    => 200,
							'default'     => array(),
							'description' => 'The accounts it is shared with, for people. They replace the ones before.',
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/slug/(?P<slug>[^/]+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item_by_slug' ),
					'permission_callback' => '__return_true',
					'args'                => array(
						'hierarchy' => $this->hierarchy_param_schema(),
						'slug'      => array(
							'description' => __( 'The slug for the item.', 'free-library' ),
							'type'        => 'string',
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)/outline',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item_outline' ),
					'permission_callback' => '__return_true',
					'args'                => array(
						'id'       => array(
							'sanitize_callback' => array( $this, 'preserve_outline_argument' ),
							'type'              => 'integer',
							'minimum'           => 1,
						),
						'context'  => array(
							'sanitize_callback' => array( $this, 'preserve_outline_argument' ),
							'type'              => 'string',
							'enum'              => array( 'view' ),
							'default'           => 'view',
						),
						'cursor'   => array(
							'sanitize_callback' => array( $this, 'preserve_outline_argument' ),
							'type'              => 'string',
							'maxLength'         => 1024,
							'default'           => '',
						),
						'per_page' => array(
							'sanitize_callback' => array( $this, 'preserve_outline_argument' ),
							'type'              => 'integer',
							'minimum'           => 1,
							'maximum'           => 100,
							'default'           => 25,
						),
						'lang'     => array(
							'sanitize_callback' => array( $this, 'preserve_outline_argument' ),
							'type'              => 'string',
							'maxLength'         => 64,
							'default'           => '',
						),
					),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => '__return_true',
					'args'                => array(
						'hierarchy' => $this->hierarchy_param_schema(),
						'id'        => array(
							'description' => __( 'Unique identifier for the item.', 'free-library' ),
							'type'        => 'integer',
						),
					),
				),
				array(
					'methods'             => 'POST, PUT',
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( $this, 'write_item_permissions_check' ),
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'patch_item' ),
					'permission_callback' => array( $this, 'write_item_permissions_check' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => array( $this, 'write_item_permissions_check' ),
					'args'                => array(
						'force' => array(
							'type'        => 'boolean',
							'default'     => true,
							'description' => 'Required to be true, as trash is not implemented.',
						),
					),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\\d]+)/relations',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'update_item_relations' ),
					'permission_callback' => array( $this, 'write_item_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\\d]+)/activity',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'publish_item_activity' ),
					'permission_callback' => array( $this, 'write_item_permissions_check' ),
				),
			)
		);
	}

	/**
	 * Dispatch the revision-bound item metadata command.
	 *
	 * @param WP_REST_Request $request Current WordPress REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function patch_item( $request ) {
		$result = ( new Free_Library_Item_Command_Service() )->patch_item( (int) $request['id'], $request->get_json_params(), get_current_user_id() );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * Dispatch the revision-bound item relation command.
	 *
	 * @param WP_REST_Request $request Current WordPress REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_item_relations( $request ) {
		$result = ( new Free_Library_Item_Command_Service() )->update_relations( (int) $request['id'], $request->get_json_params(), get_current_user_id() );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * Dispatch the separate explicit activity publication command.
	 *
	 * @param WP_REST_Request $request Current WordPress REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function publish_item_activity( $request ) {
		$result = ( new Free_Library_Item_Activity_Command() )->publish( (int) $request['id'], $request->get_json_params(), get_current_user_id() );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * Apply the existing authorized item-order batch.
	 *
	 * @param WP_REST_Request $request Current WordPress REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function reorder_items( $request ) {
		global $wpdb;
		$db     = $wpdb;
		$table  = Free_Library_Database::instance()->get_table_name( 'items' );
		$result = ( new Free_Library_Item_Order_Service() )->reorder( $db, $table, $request->get_param( 'items' ), $request->get_param( 'parent_id' ) );
		return is_wp_error( $result ) ? $result : new WP_REST_Response(
			array(
				'message' => __( 'Order saved.', 'free-library' ),
				'items'   => $result,
			),
			200
		);
	}

	/**
	 * Read the policy-qualified item catalogue.
	 *
	 * @param WP_REST_Request $request Current WordPress REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_items( $request ) {
		$hierarchy = $this->requested_hierarchy( $request );
		if ( is_wp_error( $hierarchy ) ) {
			return $hierarchy;
		}
		$params = $this->get_item_discovery_params( $request );
		// Only a language-prefixed listing asks for equivalents. The list read
		// and its cache stay exactly what they are without the flag; the
		// annotation runs after them, so its access checks are never cached.
		$with_equivalents = Free_Library_Public_Equivalents::list_read_wants_equivalents( $params['equivalents'] ?? null, $params['lang'] ?? null );
		unset( $params['equivalents'] );
		$cache_key    = '';
		$cache_params = free_library_public_cache_enabled() && free_library_public_items_cache_params_are_safe( $params ) ? $this->items_cache_params( $params ) : null;

		if ( null !== $cache_params ) {
			$cache_key = free_library_public_cache_key(
				'rest_items_v3',
				array(
					'params' => $cache_params,
				)
			);
			$cached    = free_library_public_cache_get( $cache_key );

			if (
				false !== $cached
				&& is_array( $cached )
				&& isset( $cached['data'], $cached['total'], $cached['pages'] )
				&& free_library_lms_public_cache_result_is_current( $cached )
			) {
				$cached_data = is_array( $cached['data'] ) && 'edit' !== ( $params['context'] ?? '' ) ? $this->project_list_items( $cached['data'] ) : $cached['data'];
				$response    = new WP_REST_Response( $with_equivalents ? $this->with_list_equivalents( $cached_data ) : $cached_data, 200 );
				$response->header( 'X-WP-Total', $cached['total'] );
				$response->header( 'X-WP-TotalPages', $cached['pages'] );

				return $response;
			}
		}

		$result = $this->read_service->get_items( $params );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( 'edit' !== ( $params['context'] ?? '' ) && isset( $result['data'] ) && is_array( $result['data'] ) ) {
			$result['data'] = $this->project_list_items( $result['data'] );
		}

		if (
			'' !== $cache_key
			&& ! empty( $result['_lms_authority']['cacheable'] )
		) {
			// Display URLs for protected media expire within minutes, so the list
			// is kept only while they will still have two minutes to live when
			// it is served last (and not at all when that is under a minute).
			$now        = time();
			$stored_for = Free_Library_Catalogue_Seed_Service::fresh_until( $result['data'], $now, free_library_public_cache_ttl() ) - $now - 90;
			if ( $stored_for >= 60 ) {
				free_library_public_cache_set( $cache_key, $result, $stored_for );
			}
		}

		$response = new WP_REST_Response( $with_equivalents ? $this->with_list_equivalents( $result['data'] ) : $result['data'], 200 );
		$response->header( 'X-WP-Total', $result['total'] );
		$response->header( 'X-WP-TotalPages', $result['pages'] );

		return $response;
	}

	/**
	 * Trim list rows to the fields the catalogue cards and list views read.
	 *
	 * Detail and edit routes keep their full service records and the cache
	 * stores this bounded list projection.
	 *
	 * @param array<int|string,mixed> $items List item rows.
	 * @return array<int|string,mixed> Projected list rows.
	 */
	public function project_list_items( array $items ): array {
		$projected = array();
		foreach ( $items as $index => $item ) {
			if ( ! is_array( $item ) ) {
				$projected[ $index ] = $item;
				continue;
			}
			$card = Free_Library_Catalogue_Card_Projection::item( $item );
			if ( ! is_array( $card ) ) {
				$projected[ $index ] = $card;
				continue;
			}
			// available_languages is the coverage the list equivalents
			// resolver reads; without it every equivalents map is empty.
			// hierarchy_included is the explicit hierarchy=omit marker every
			// omitted projection declares (ADR-0168). cover_url is the host
			// composer's fallback cover when an item has no thumbnail.
			foreach ( array( 'access_level', 'date_created', 'date_modified', 'status', 'parent_id', 'menu_order', 'publisher', 'author_id', 'submitter', 'available_languages', 'hierarchy_included', 'cover_url' ) as $field ) {
				if ( array_key_exists( $field, $item ) ) {
					$card[ $field ] = $item[ $field ];
				}
			}
			if ( isset( $item['authors_full'], $card['authors_full'] ) && is_array( $item['authors_full'] ) && is_array( $card['authors_full'] ) ) {
				$source_credits = array_values( $item['authors_full'] );
				foreach ( $card['authors_full'] as $credit_index => &$credit ) {
					if ( is_array( $credit ) && isset( $source_credits[ $credit_index ] ) && is_array( $source_credits[ $credit_index ] ) && array_key_exists( 'permalink', $source_credits[ $credit_index ] ) ) {
						$credit['permalink'] = (string) $source_credits[ $credit_index ]['permalink'];
					}
				}
				unset( $credit );
			}
			$projected[ $index ] = $card;
		}
		return $projected;
	}

	/**
	 * Add each listed item's `equivalents` map, decided by the single-item rule.
	 *
	 * An item without an equivalent carries an empty map, which stays a JSON
	 * object as it does on single-item reads.
	 *
	 * @param mixed $data List response items.
	 * @return mixed
	 */
	private function with_list_equivalents( $data ) {
		if ( ! is_array( $data ) ) {
			return $data;
		}
		$equivalents = Free_Library_Public_Equivalents::for_list_items( $data );
		foreach ( $data as $index => $item ) {
			if ( is_array( $item ) ) {
				$data[ $index ]['equivalents'] = (object) ( $equivalents[ (int) ( $item['id'] ?? 0 ) ] ?? array() );
			}
		}
		return $data;
	}

	/**
	 * Read current item facets with the existing finite failure response.
	 *
	 * @param WP_REST_Request $request Current WordPress REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_facets( $request ) {
		$params    = $this->get_item_discovery_params( $request );
		$cache_key    = '';
		$cache_params = free_library_public_cache_enabled() && free_library_public_items_cache_params_are_safe( $params ) ? $this->facets_cache_params( $params ) : null;
		if ( null !== $cache_params ) {
			$cache_key = free_library_public_read_cache_key( 'rest_facets_v2', array( 'params' => $cache_params ) );
			$cached    = free_library_public_read_cache_get( $cache_key );
			if ( is_array( $cached ) ) {
				$response = new WP_REST_Response( $cached, 200 );
				$response->header( 'Cache-Control', 'private, no-store' );
				return $response;
			}
		}

		if ( free_library_public_read_cache_only() ) {
			return free_library_public_read_cache_cold();
		}

		$read = $this->read_service->get_facets_with_authority( $params );
		if ( is_wp_error( $read ) ) {
			$error_data = $read->get_error_data();
			if ( is_array( $error_data ) && 400 === (int) ( $error_data['status'] ?? 0 ) ) {
				return $read;
			}
			$response = new WP_REST_Response(
				array(
					'code'    => 'facets_unavailable',
					'message' => __( 'Catalogue facets are temporarily unavailable.', 'free-library' ),
				),
				503
			);
			$response->header( 'Cache-Control', 'private, no-store' );
			return $response;
		}
		if ( '' !== $cache_key && $read['cacheable'] ) {
			free_library_public_read_cache_put( $cache_key, $read['facets'] );
		}

		$response = new WP_REST_Response( $read['facets'], 200 );
		$response->header( 'Cache-Control', 'private, no-store' );
		return $response;
	}

	/**
	 * Name the list request when it is one the catalogue itself sends, else null.
	 *
	 * Only a bounded set of requests is cached: the list without its hierarchy
	 * as the catalogue asks for it, a page up to 5, the two date orders, and at
	 * most two filters (type, content category, source language) each naming a
	 * language or term that exists. Anything a
	 * visitor can vary freely (search text, a deeper page, another page size,
	 * an unknown or undeclared parameter, an unknown term) is computed each
	 * time and stored nowhere, so the cache cannot be filled with distinct
	 * keys. Parameters that only reach WordPress internals are ignored; any
	 * other parameter makes the request uncacheable rather than being dropped
	 * from the key, because the read might act on it. Values are normalised to
	 * one spelling in a fixed order.
	 *
	 * @param array<array-key,mixed> $params Request parameters, without `equivalents`.
	 * @return array<string,string>|null Normalised key parameters, or null when not cacheable.
	 */
	private function items_cache_params( array $params ) {
		foreach ( array( '_locale', '_fields', '_embed', '_envelope', '_jsonp' ) as $internal ) {
			unset( $params[ $internal ] );
		}
		$out    = array();
		$filter = array();
		foreach ( $params as $name => $raw ) {
			if ( 'is_recommendation' === $name && is_bool( $raw ) ) {
				// The route's schema hands the flag over as a boolean (LIB-R-302);
				// key it as the browser sends it.
				$raw = $raw ? '1' : '0';
			}
			// Values are taken exactly as sent: the read does not trim them, and it treats an
			// empty value differently from an absent one for several parameters, so neither
			// padding nor an empty value may share the key of the plain request. Only `lang`
			// may be empty, which the read treats as no language.
			$value = is_scalar( $raw ) && ! is_bool( $raw ) ? (string) $raw : null;
			if ( ! is_string( $name ) || null === $value || $value !== trim( $value ) || ( '' === $value && 'lang' !== $name ) ) {
				return null;
			}
			switch ( $name ) {
				case 'page':
					if ( 1 !== preg_match( '/^[1-5]$/', $value ) ) {
						return null;
					}
					$out['page'] = $value;
					break;
				case 'per_page':
					if ( '10' !== $value ) {
						return null;
					}
					break;
				case 'orderby':
					$value = strtolower( $value );
					if ( 'date_created' !== $value ) {
						return null;
					}
					$out['orderby'] = $value;
					break;
				case 'order':
					$value = strtolower( $value );
					if ( ! in_array( $value, array( 'asc', 'desc' ), true ) ) {
						return null;
					}
					$out['order'] = $value;
					break;
				case 'hierarchy':
					// The route fills in `include` for every request that leaves the
					// parameter out, so it is the plain request and not a variation.
					if ( ! in_array( $value, array( 'include', 'omit' ), true ) ) {
						return null;
					}
					$out['hierarchy'] = $value;
					break;
				case 'status':
					if ( 'publish' !== $value ) {
						return null;
					}
					break;
				case 'context':
					if ( 'view' !== $value ) {
						return null;
					}
					break;
				case 'search_in':
					if ( 'all' !== $value ) {
						return null;
					}
					break;
				case 'is_recommendation':
					if ( ! in_array( $value, array( '0', '1' ), true ) ) {
						return null;
					}
					$out['is_recommendation'] = $value;
					break;
				case 'lang':
					if ( '' !== $value && ! in_array( $value, free_library_public_offered_language_codes(), true ) ) {
						return null;
					}
					$out['lang'] = $value;
					break;
				case 'available_in':
				case 'language':
					if ( ! in_array( $value, free_library_public_offered_language_codes(), true ) ) {
						return null;
					}
					if ( 'available_in' === $name || ! isset( $filter['available_in'] ) ) {
						$filter['available_in'] = $value;
					}
					break;
				case 'type':
				case 'content_category':
					if ( 1 !== preg_match( '/^[a-z0-9_-]{1,80}$/', $value ) || ! free_library_public_known_term_slug( $name, $value ) ) {
						return null;
					}
					$filter[ $name ] = $value;
					break;
				default:
					return null;
			}
		}
		if ( count( $filter ) > 2 ) {
			return null;
		}
		// A parameter at its default is the same request as one left out.
		foreach ( array(
			'page'      => '1',
			'orderby'   => 'date_created',
			'order'     => 'desc',
			'lang'      => '',
			'hierarchy' => 'include',
		) as $name => $default ) {
			if ( isset( $out[ $name ] ) && $default === $out[ $name ] ) {
				unset( $out[ $name ] );
			}
		}
		$out += $filter;
		ksort( $out );
		return $out;
	}

	/**
	 * Name the facets request when it is the unfiltered start-up read, else null.
	 *
	 * Only that read is cached: a filtered, searched or unrecognised request is
	 * open-ended, so an anonymous visitor could otherwise fill the cache with
	 * distinct keys. Transport, paging and ordering parameters the facets never
	 * use, and registered parameters at their default, do not change the answer
	 * and are dropped, so the browser's request and the page preload share a key.
	 *
	 * @param array<array-key,mixed> $params Request parameters.
	 * Only a content language the site offers, and a 0 or 1 recommendation flag, are kept.
	 *
	 * @return array<string,string>|null Content language and recommendation flag, or null when not cacheable.
	 */
	private function facets_cache_params( array $params ) {
		if ( array_key_exists( 'author_search', $params ) || array_key_exists( 'bibliographic_author_ids', $params ) ) {
			return null;
		}
		$registered = $this->get_collection_params();
		$ignored    = array( 'page', 'per_page', 'order', 'orderby', 'count_total', 'search_rank_term' );
		$kept       = array();
		foreach ( free_library_public_read_cache_params( $params ) as $name => $value ) {
			if ( ! is_string( $name ) || ! is_string( $value ) ) {
				return null;
			}
			if ( in_array( $name, $ignored, true ) ) {
				continue;
			}
			if ( 'is_recommendation' === $name && in_array( $value, array( '0', '1' ), true ) ) {
				$kept[ $name ] = $value;
				continue;
			}
			if ( 'lang' === $name && ( '' === $value || in_array( $value, free_library_public_offered_language_codes(), true ) ) ) {
				$kept[ $name ] = $value;
				continue;
			}
			$default = isset( $registered[ $name ] ) ? ( $registered[ $name ]['default'] ?? null ) : null;
			if ( ! is_scalar( $default ) || (string) $default !== $value ) {
				return null;
			}
		}
		return $kept;
	}

	/**
	 * Retain raw discovery parameters and admitted request share tokens.
	 *
	 * @param WP_REST_Request $request Current WordPress REST request.
	 * @return array<array-key,mixed>
	 */
	private function get_item_discovery_params( $request ) {
		$params                 = $request->get_params();
		$share_token            = free_library_get_request_share_token( $request );
		$collection_share_token = free_library_get_request_share_token(
			$request,
			'collection_share_token',
			'X-Free-Library-Collection-Share-Token'
		);
		if ( '' !== $share_token ) {
			$params['share_token'] = $share_token;
		}
		if ( '' !== $collection_share_token ) {
			$params['collection_share_token'] = $collection_share_token;
		}
		// A share link opens nothing in a list, a search or a count.
		foreach ( array( 'share_token', 'collection_share_token' ) as $key ) {
			if ( isset( $params[ $key ] ) ) {
				$params[ $key ] = free_library_without_link_token( $params[ $key ] );
			}
		}
		return $params;
	}

	/**
	 * Reject the retired text-bulk workflow without inspecting its payload.
	 *
	 * @return WP_Error Finite compatibility response for the old route.
	 */
	public function retired_bulk_update_items() {
		return new WP_Error(
			'item_bulk_workflow_retired',
			__( 'The bulk text item workflow has been retired. Use revisioned item relation commands for categories and the complete item edit form for tags.', 'free-library' ),
			array( 'status' => 410 )
		);
	}

	/**
	 * Keep the public legacy read as an alias to the revisioned configuration.
	 *
	 * @param WP_REST_Request $request Current WordPress request, unused.
	 * @return WP_REST_Response|WP_Error Admitted public state or finite refusal.
	 */
	public function get_quick_filters( $request ) {
		unset( $request );
		$state = Free_Library_Quick_Filter_Service::read();
		return is_wp_error( $state ) ? $state : new WP_REST_Response( $state, 200 );
	}

	/**
	 * Refuse the retired writer without reading its obsolete payload.
	 *
	 * @return WP_Error Finite compatibility response.
	 */
	public function retired_quick_filter_write() {
		return new WP_Error(
			'quick_filter_legacy_write_retired',
			__( 'This quick-filter write workflow is retired. Reload settings and use the revisioned quick-filter command.', 'free-library' ),
			array( 'status' => 410 )
		);
	}

	/**
	 * Authorize catalogue-wide writes independently of request item IDs.
	 *
	 * @return bool Whether the current approved principal is an editor or administrator.
	 */
	public function catalogue_write_permissions_check() {
		return free_library_is_editor_or_admin();
	}

	/**
	 * Check item-specific write authority before dispatch.
	 *
	 * @param WP_REST_Request $request Current WordPress REST request.
	 * @return bool|WP_Error
	 */
	public function write_item_permissions_check( $request ) {
		if ( ! isset( $request['id'] ) ) {
			return free_library_is_editor_or_admin();
		}

		if ( (int) get_current_user_id() < 1 ) {
			return new WP_Error(
				'rest_not_logged_in',
				__( 'Authentication is required to edit items.', 'free-library' ),
				array( 'status' => 401 )
			);
		}

		$params = $request->get_json_params();
		if ( empty( $params ) ) {
			$params = $request->get_params();
		}

		// An approved editor or administrator reaches the informative LMS
		// ownership diagnostic before the opaque edit refusal; the write stays
		// refused either way. Other principals keep the opaque refusal so this
		// callback never discloses item existence or ownership to them.
		$is_editor = free_library_is_editor_or_admin();
		$writable  = $is_editor ? free_library_assert_item_library_writable( (int) $request['id'] ) : null;
		if ( $is_editor && is_wp_error( $writable ) ) {
			return $writable;
		}

		// Edit authority includes the curation gate for editorial
		// recommendations; an editor is not exempt from it.
		if ( ! free_library_user_can_edit_item( (int) $request['id'], $params ) ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'You do not have permission to edit this item.', 'free-library' ),
				array( 'status' => 403 )
			);
		}

		if ( ! $is_editor ) {
			$writable = free_library_assert_item_library_writable( (int) $request['id'] );
			if ( is_wp_error( $writable ) ) {
				return $writable;
			}
		}

		return true;
	}

	/**
	 * Check the existing editor, recommendation, LMS or group creation authority.
	 *
	 * @param WP_REST_Request $request Current WordPress REST request.
	 * @return true|WP_Error
	 */
	public function create_item_permissions_check( $request ) {
		$params = $request->get_params();
		if ( ! empty( $params['lms_mode'] ) ) {
			$projection_guard = free_library_assert_item_library_writable( $params );
			if ( is_wp_error( $projection_guard ) ) {
				return $projection_guard;
			}
		}

		if ( free_library_is_editor_or_admin() ) {
			return true;
		}

		if ( ! is_user_logged_in() ) {
			return new WP_Error(
				'rest_not_logged_in',
				__( 'Authentication is required.', 'free-library' ),
				array( 'status' => 401 )
			);
		}

		if ( ! empty( $params['is_recommendation'] ) && 1 == $params['is_recommendation'] && Free_Library_Recommendations::are_used() ) {
			return true;
		}

		// Allow LMS instructors to create items in LMS mode through the
		// operation-specific authoring authority.  The neutral/editor and
		// recommendation exits above deliberately do not require LMS health.
		if ( ! empty( $params['lms_mode'] ) && $this->authorize_lms_library_operation( 'lms_item_create', get_current_user_id() ) ) {
			return true;
		}

		$collection_ids = $this->requested_item_collection_ids( $params );
		if ( is_wp_error( $collection_ids ) ) {
			return $collection_ids;
		}

		if ( ! empty( $collection_ids ) ) {
			$authorized_collections = $this->authorize_group_collections( $collection_ids );
			if ( is_wp_error( $authorized_collections ) && 500 === (int) ( $authorized_collections->get_error_data()['status'] ?? 0 ) ) {
				return $authorized_collections;
			}
			if ( ! is_wp_error( $authorized_collections ) && count( $authorized_collections ) === count( $collection_ids ) ) {
				return true;
			}
		}

		// A book of one's own, perhaps for shelves of one's own (ADR-0226).
		if ( empty( $params['lms_mode'] ) && Free_Library_Own_Works::may_add() && $this->are_own_shelves( $collection_ids ) ) {
			return true;
		}

		return new WP_Error( 'rest_forbidden', __( 'You do not have permission to add items.', 'free-library' ), array( 'status' => 403 ) );
	}

	/**
	 * Whether all of these collections belong to the current account, and to no group.
	 *
	 * @param array<array-key,mixed> $ids Collections; none is fine.
	 */
	private function are_own_shelves( array $ids ): bool {
		foreach ( $ids as $id ) {
			$shelf = free_library_get_collection_for_permissions( (int) $id );
			if ( ! is_object( $shelf ) || (int) ( $shelf->author_id ?? 0 ) !== get_current_user_id() || (int) ( $shelf->bp_group_id ?? 0 ) > 0 ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Tell the owner of an item, or a librarian, who sees it and what may be chosen.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_item_audience( $request ) {
		$found = Free_Library_Work_Audience::look( (int) $request['id'], get_current_user_id() );
		return is_wp_error( $found ) ? $found : new WP_REST_Response( $found, 200 );
	}

	/**
	 * Change who sees an item and its parts, in one step.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function change_item_audience( $request ) {
		$people  = array_values( array_map( 'intval', (array) ( $request['people'] ?? array() ) ) );
		$changed = Free_Library_Work_Audience::change( (int) $request['id'], (string) $request['audience'], $people, get_current_user_id() );
		return is_wp_error( $changed ) ? $changed : new WP_REST_Response( $changed, 200 );
	}

	/**
	 * Create an item with the server's independent secret-link policy.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_item( $request ) {
		$params = $this->prepare_item_data_for_save( $request );
		if ( is_wp_error( $params ) ) {
			return $params;
		}

		$allow_secret_links = true;
		$params             = $this->harden_member_recommendation( $params, false, 0, $allow_secret_links );
		if ( is_wp_error( $params ) ) {
			return $params;
		}
		$params = $this->harden_group_member_item( $params, 0, $allow_secret_links );
		if ( is_wp_error( $params ) ) {
			return $params;
		}

		$write_service = $this->write_service ??= new Free_Library_Item_Write_Service();
		$validation    = $write_service->validate_item_payload( $params );
		if ( is_wp_error( $validation ) ) {
			return $validation;
		}

		$item_id = $write_service->create_item( $params, null, $allow_secret_links );
		if ( is_wp_error( $item_id ) ) {
			return $item_id;
		}

		return $this->saved_item_response( $item_id, 201 );
	}

	/**
	 * Update metadata without accepting a raw link token from the request.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_item( $request ) {
		$item_id = (int) $request['id'];
		$params  = $this->prepare_item_data_for_save( $request );
		if ( is_wp_error( $params ) ) {
			return $params;
		}
		$existing_item           = free_library_get_item_for_permissions( $item_id );
		$stored_recommendation   = is_object( $existing_item ) && ! empty( $existing_item->is_recommendation );
		if ( ! free_library_is_editor_or_admin() && ! $stored_recommendation && ! empty( $params['is_recommendation'] ) ) {
			return new WP_Error(
				'rest_recommendation_conversion_forbidden',
				__( 'An existing item cannot be converted into a recommendation.', 'free-library' ),
				array( 'status' => 403 )
			);
		}
		$allow_secret_links = true;
		$params             = $this->harden_member_recommendation( $params, $stored_recommendation, $item_id, $allow_secret_links );
		if ( is_wp_error( $params ) ) {
			return $params;
		}
		$params = $this->harden_group_member_item( $params, $item_id, $allow_secret_links );
		if ( is_wp_error( $params ) ) {
			return $params;
		}

		$write_service = $this->write_service ??= new Free_Library_Item_Write_Service();
		$validation    = $write_service->validate_item_payload( $params, $item_id );
		if ( is_wp_error( $validation ) ) {
			return $validation;
		}

		$result_id = $write_service->update_item( $item_id, $params, null, $allow_secret_links );
		if ( is_wp_error( $result_id ) ) {
			return $result_id;
		}

		return $this->saved_item_response( $item_id, 200 );
	}

	/**
	 * Read a completed save without reporting a failed readback as success.
	 *
	 * The writer has already completed. This boundary does not retry or undo it,
	 * and the error contains no details from the failed read authority.
	 *
	 * @param int $item_id Saved item identity.
	 * @param int $status Successful create/update HTTP status.
	 * @return WP_REST_Response|WP_Error
	 */
	private function saved_item_response( int $item_id, int $status ): WP_REST_Response|WP_Error {
		try {
			$item = $this->read_service->get_item( $item_id );
		} catch ( Throwable ) {
			$item = null;
		}
		if ( null === $item || is_wp_error( $item ) ) {
			return new WP_Error(
				'item_save_response_failed',
				__( 'The item was saved, but its response could not be loaded.', 'free-library' ),
				array(
					'status'         => 500,
					'item_id'        => $item_id,
					'save_committed' => true,
				)
			);
		}
		return new WP_REST_Response( $item, $status );
	}

	/**
	 * Delete an admitted item and retain its prior response projection.
	 *
	 * @param WP_REST_Request $request Current WordPress REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_item( $request ) {
		// Trash is not implemented: an explicit force=false must be refused rather than ignored.
		$force = $request['force'] ?? true;
		if ( true !== $force ) {
			return new WP_Error(
				'rest_trash_not_supported',
				__( 'This item does not support trashing. Set force=true to delete.', 'free-library' ),
				array( 'status' => 501 )
			);
		}
		$item_id = (int) $request['id'];

		$previous_item_response = $this->get_item( $request );
		if ( is_wp_error( $previous_item_response ) ) {
			return $previous_item_response;
		}

		$write_service = $this->write_service ??= new Free_Library_Item_Write_Service();
		$deleted       = $write_service->delete_item( $item_id );
		if ( is_wp_error( $deleted ) ) {
			return $deleted;
		}
		if ( ! $deleted ) {
			return new WP_Error( 'rest_item_deletion_failed', __( 'The item could not be deleted.', 'free-library' ), array( 'status' => 500 ) );
		}

		$data            = $previous_item_response->get_data();
		// A deletion acknowledgement is not a public item read; it retains its
		// established projection without read-only equivalent fields.
		unset( $data['bare_url'], $data['equivalents'] );
		$data['message'] = __( 'Item deleted successfully.', 'free-library' );
		$previous_item_response->set_data( $data );

		return $previous_item_response;
	}

	/**
	 * Map admitted request keys without asserting raw field values.
	 *
	 * @param WP_REST_Request $request Current WordPress REST request.
	 * @return array<string,mixed>|WP_Error
	 */
	private function prepare_item_data_for_save( $request ) {
		$params                    = $request->get_params();
		$requested_collection_ids = $this->requested_item_collection_ids( $params );
		if ( is_wp_error( $requested_collection_ids ) ) {
			return $requested_collection_ids;
		}
		$media_input = Free_Library_Item_Input::validate( $params );
		if ( is_wp_error( $media_input ) ) {
			return $media_input;
		}
		foreach ( array( 'title', 'item_title' ) as $title_key ) {
			if ( array_key_exists( $title_key, $params ) ) {
				if ( ! is_string( $params[ $title_key ] ) || '' === trim( sanitize_text_field( wp_unslash( $params[ $title_key ] ) ) ) ) {
					return new WP_Error( 'rest_title_required', __( 'Title is required.', 'free-library' ), array( 'status' => 400 ) );
				}
				break;
			}
		}
		$data = array();

		$key_map = array(
			'type_slug'                     => 'type_slug',
			'type_term_id'                  => 'type_term_id',
			'title'                         => 'item_title',
			'description'                   => 'item_description',
			'parent_id'                     => 'item_parent_id',
			'thumbnail_id'                  => 'item_image_id',
			'thumbnail_gdrive_id'           => 'item_image_gdrive_id',
			'og_thumbnail_id'               => 'item_og_image_id',
			'thumbnail_path'                => 'thumbnail_path',
			'youtube_privacy'               => 'item_youtube_privacy',
			'publisher'                     => 'publisher',
			'identifier_1'                  => 'identifier_1',
			'identifier_2'                  => 'identifier_2',
			'container_title'               => 'container_title',
			'part_detail_1'                 => 'part_detail_1',
			'part_detail_2'                 => 'part_detail_2',
			'extent'                        => 'extent',
			'date_display'                  => 'date_display',
			'date_end'                      => 'date_end',
			'related_materials'             => 'related_materials',
			'versions'                      => 'versions',
			'access_level'                  => 'access_level',
			'submission_reason'             => 'submission_reason',
			'recommendation_kind'           => 'recommendation_kind',
			'recommendation_provider_name'  => 'recommendation_provider_name',
			'recommendation_provider_url'   => 'recommendation_provider_url',
			'recommendation_editorial_note' => 'recommendation_editorial_note',
			'append_authors'                => 'append_authors',
			'delete_authors'                => 'delete_authors',
			'append_versions'               => 'append_versions',
			'delete_versions'               => 'delete_versions',
			'append_collections'            => 'append_collections',
			'delete_collections'            => 'delete_collections',
			'append_related_materials'      => 'append_related_materials',
			'references'                    => 'references',
			'reference_additions'           => 'reference_additions',
			'structure'                     => 'structure',
			'auxiliary'                     => 'auxiliary',
			'status'                        => 'item_status',
			'extra_data'                    => 'extra_data',
			'visibility'                    => 'visibility',
			'expected_revision'             => 'expected_revision',
		);

		foreach ( $key_map as $schema_key => $form_key ) {
			if ( isset( $params[ $schema_key ] ) ) {
				$data[ $form_key ] = $params[ $schema_key ];
			} elseif ( isset( $params[ $form_key ] ) ) {
				$data[ $form_key ] = $params[ $form_key ];
			}
		}

		if ( isset( $params['collections'] ) || isset( $params['item_collections'] ) ) {
			$data['item_collections'] = $requested_collection_ids;
		}

		if ( array_key_exists( 'authors', $params ) ) {
			$data['authors'] = $params['authors'];
		}

		if ( isset( $params['is_recommendation'] ) ) {
			$data['is_recommendation'] = $params['is_recommendation'] ? '1' : '0';
		}
		if ( isset( $params['is_unlisted'] ) ) {
			$data['is_unlisted'] = $params['is_unlisted'] ? '1' : '0';
		}
		if ( isset( $params['post_to_activity'] ) ) {
			$data['item_buddypress_activity'] = $params['post_to_activity'] ? '1' : '0';
		}
		if ( isset( $params['auto_select_cover'] ) ) {
			$data['auto_select_cover'] = $params['auto_select_cover'];
		}

		if ( isset( $params['tags'] ) && is_array( $params['tags'] ) ) {
			$data['item_tags'] = implode( ', ', $params['tags'] );
		}

		if ( isset( $params['taxonomies'] ) && is_array( $params['taxonomies'] ) ) {
			$data['item_taxonomies'] = array();
			foreach ( $params['taxonomies'] as $tax_slug => $term_ids ) {
				$full_tax_slug                             = strpos( $tax_slug, FREE_LIBRARY_PREFIX ) === 0 ? $tax_slug : FREE_LIBRARY_PREFIX . '_' . $tax_slug;
				$data['item_taxonomies'][ $full_tax_slug ] = $term_ids;
			}
		} elseif ( isset( $params['item_taxonomies'] ) && is_array( $params['item_taxonomies'] ) ) {
			$data['item_taxonomies'] = $params['item_taxonomies'];
		}

		if ( isset( $params['lms_mode'] ) ) {
			$data['lms_mode'] = $params['lms_mode'];
		}
		if ( isset( $params['language_code'] ) ) {
			$data['language_code'] = $params['language_code'];
		} elseif ( isset( $params['language'] ) ) {
			$data['language_code'] = $params['language'];
		}
		if ( isset( $params['translation_of'] ) ) {
			$data['translation_of'] = $params['translation_of'];
		}

		return $data;
	}

	/**
	 * Resolve the requested collection ids from one merged parameter source.
	 *
	 * The schema key keeps its established precedence, but two non-empty aliases
	 * that select different sets are refused rather than silently choosing one.
	 * Empty schema-key aliases retain that precedence and fail closed on create.
	 *
	 * @param array<string,mixed> $params Merged request parameters.
	 * @return list<int>|WP_Error
	 */
	private function requested_item_collection_ids( array $params ) {
		$has_collections      = isset( $params['collections'] );
		$has_item_collections = isset( $params['item_collections'] );
		if ( ! $has_collections && ! $has_item_collections ) {
			return array();
		}

		$collection_ids      = $has_collections ? $this->normalize_collection_ids( $params['collections'] ) : array();
		$item_collection_ids = $has_item_collections ? $this->normalize_collection_ids( $params['item_collections'] ) : array();
		if ( $has_collections && $has_item_collections && ! empty( $collection_ids ) && ! empty( $item_collection_ids ) ) {
			$sorted_collections      = $collection_ids;
			$sorted_item_collections = $item_collection_ids;
			sort( $sorted_collections, SORT_NUMERIC );
			sort( $sorted_item_collections, SORT_NUMERIC );
			if ( $sorted_collections !== $sorted_item_collections ) {
				return new WP_Error(
					'rest_invalid_param',
					__( 'collections and item_collections must select the same collections.', 'free-library' ),
					array( 'status' => 400 )
				);
			}
		}

		return $has_collections ? $collection_ids : $item_collection_ids;
	}

	/**
	 * Normalize one collection identity list.
	 *
	 * @param mixed $collection_ids Raw requested collection identities.
	 * @return list<int>
	 */
	private function normalize_collection_ids( $collection_ids ) {
		return array_values( array_unique( array_filter( array_map( 'intval', (array) $collection_ids ) ) ) );
	}

	/**
	 * Resolve the hardened access level for a group item save.
	 *
	 * Existing non-public levels are preserved; public becomes default and new
	 * items always start at default.
	 *
	 * @param mixed $existing_item Current stored item row on update.
	 * @param int   $item_id Existing identity, or zero for creation.
	 * @return string Hardened access level.
	 */
	private function group_member_access_level( $existing_item, int $item_id ): string {
		if ( $item_id < 1 || ! is_object( $existing_item ) || ! isset( $existing_item->access_level ) || ! is_scalar( $existing_item->access_level ) ) {
			return 'default';
		}
		$stored_access = sanitize_text_field( (string) $existing_item->access_level );
		return '' === $stored_access || 'public' === $stored_access ? 'default' : $stored_access;
	}

	/**
	 * Enforce the server-side counterpart of the group ItemForm policy.
	 *
	 * Ordinary group members may publish resources into their groups, but the
	 * records remain private, unlisted and tied to those group collections.
	 *
	 * @param array<string,mixed> $data Prepared item input.
	 * @param int                 $item_id Existing identity, or zero for creation.
	 * @param bool                $allow_secret_links Server-owned link policy, reduced by this operation.
	 * @return array<string,mixed>|WP_Error
	 */
	private function harden_group_member_item( $data, $item_id = 0, bool &$allow_secret_links = true ) {
		if ( free_library_is_editor_or_admin() ) {
			return $data;
		}

		$requested_lms_mode   = ! empty( $data['lms_mode'] );
		$is_lms_manager_write = $requested_lms_mode
			&& $this->authorize_lms_library_operation( 'lms_item_group_hardening_bypass', get_current_user_id() );
		if ( $is_lms_manager_write ) {
			return $data;
		}

		$collection_ids      = $this->normalize_collection_ids( $data['item_collections'] ?? array() );
		$existing_item       = null;
		$stored_membership_ids = array();
		if ( $item_id > 0 ) {
			$existing_item         = free_library_get_item_for_permissions( $item_id );
			$is_recommendation     = is_object( $existing_item ) && ! empty( $existing_item->is_recommendation );
			$stored_collection_ids = $this->get_group_collection_ids_for_item( $item_id );
			if ( is_wp_error( $stored_collection_ids ) ) {
				return $stored_collection_ids;
			}
			if ( empty( $stored_collection_ids ) ) {
				if ( $is_recommendation ) {
					return $data;
				}
				if (
					! $requested_lms_mode
					&& is_object( $existing_item )
					&& ! empty( $existing_item->lms_mode )
					&& $this->authorize_lms_library_operation( 'lms_item_group_hardening_bypass', get_current_user_id() )
				) {
					unset( $data['lms_mode'] );
					return $data;
				}
				if ( is_object( $existing_item ) && Free_Library_Own_Works::may_add() && (int) ( $existing_item->author_id ?? 0 ) === get_current_user_id() ) {
					return $this->harden_own_work( $data, $existing_item, $allow_secret_links );
				}
				return $this->harden_detached_member_item_update( $data, $item_id, $allow_secret_links );
			}
			$stored_membership_ids = $this->get_stored_collection_ids_for_item( $item_id );
			if ( is_wp_error( $stored_membership_ids ) ) {
				return $stored_membership_ids;
			}
			$collection_ids = $stored_collection_ids;
		} elseif ( empty( $data['is_recommendation'] ) && Free_Library_Own_Works::may_add() && $this->are_own_shelves( $collection_ids ) ) {
			return $this->harden_own_work( $data, null, $allow_secret_links );
		} elseif ( empty( $collection_ids ) ) {
			if ( ! empty( $data['is_recommendation'] ) ) {
				return $data;
			}
			return new WP_Error( 'rest_group_collection_forbidden', __( 'A valid group collection is required.', 'free-library' ), array( 'status' => 403 ) );
		}

		$authorized_collections = $this->authorize_group_collections( $collection_ids );
		if ( is_wp_error( $authorized_collections ) ) {
			return $authorized_collections;
		}

		$stored_status = $item_id > 0 && is_object( $existing_item ) && isset( $existing_item->status ) && is_scalar( $existing_item->status )
			? sanitize_key( (string) $existing_item->status )
			: '';
		if ( $item_id > 0 && 'draft' === $stored_status ) {
			foreach ( array( 'item_status', 'status' ) as $status_key ) {
				if ( ! array_key_exists( $status_key, $data ) ) {
					continue;
				}
				$requested_status = is_scalar( $data[ $status_key ] ) ? sanitize_key( (string) $data[ $status_key ] ) : '';
				if ( '' === $requested_status ) {
					unset( $data[ $status_key ] );
				}
			}
		} else {
			$data['item_status'] = 'publish';
		}

		if ( $item_id > 0 ) {
			$data['item_collections'] = $this->normalize_collection_ids( array_merge( $authorized_collections, $stored_membership_ids ) );
			sort( $data['item_collections'], SORT_NUMERIC );
			unset( $data['item_parent_id'], $data['parent_id'], $data['extra_data'], $data['sharing_token'] );
		} else {
			$allow_secret_links       = false;
			$data['item_parent_id']   = 0;
			$data['extra_data']       = array();
			$data['item_collections'] = $authorized_collections;
		}

		$data['visibility']               = 'private';
		$data['access_level']             = $this->group_member_access_level( $existing_item, $item_id );
		$data['is_unlisted']              = '1';
		$data['item_buddypress_activity'] = '0';
		$data['lms_mode']                 = 0;

		foreach ( array(
			'append_collections',
			'delete_collections',
			'append_related_materials',
			'delete_related_materials',
			'references',
			'reference_additions',
			'structure',
			'auxiliary',
			'related_materials',
			'children',
			'sharing_token',
		) as $privileged_key ) {
			unset( $data[ $privileged_key ] );
		}

		return $data;
	}

	/**
	 * Let somebody save a book of their own, without what is for librarians (ADR-0226).
	 *
	 * A new one is private: who else sees it is chosen in a step of its own, which also looks after files, parts and
	 * links. A saved form therefore leaves that alone.
	 *
	 * @param array<string,mixed> $data Prepared item input.
	 * @param object|null         $existing Stored item, or null for a new one.
	 * @param bool                $allow_secret_links Server-owned link policy, reduced by this operation.
	 * @return array<string,mixed>
	 */
	private function harden_own_work( array $data, ?object $existing, bool &$allow_secret_links ): array {
		$asked = '';
		foreach ( array( 'item_status', 'status' ) as $key ) {
			$asked = '' === $asked && is_scalar( $data[ $key ] ?? null ) ? sanitize_key( (string) $data[ $key ] ) : $asked;
			unset( $data[ $key ] );
		}
		$extra = $this->own_extra_data( $data['extra_data'] ?? null );
		foreach ( array(
			'visibility',
			'is_unlisted',
			'access_level',
			'item_buddypress_activity',
			'post_to_activity',
			'sharing_token',
			'parent_id',
			'item_parent_id',
			'lms_mode',
			'extra_data',
			'translation_of',
			'append_collections',
			'delete_collections',
			'append_related_materials',
			'delete_related_materials',
			'references',
			'reference_additions',
			'structure',
			'auxiliary',
			'related_materials',
			'children',
		) as $privileged_key ) {
			unset( $data[ $privileged_key ] );
		}
		$data['item_buddypress_activity'] = '0';
		if ( null === $existing ) {
			$allow_secret_links  = false;
			$data['item_status'] = 'draft' === $asked ? 'draft' : 'publish';
			$data['visibility']  = 'private';
			$data['is_unlisted'] = '1';
			$data['extra_data']  = $extra;
			return $data;
		}
		unset( $data['item_collections'], $data['collections'] );
		if ( 'publish' === $asked && 'publish' !== (string) ( $existing->status ?? '' ) && 'private' === (string) ( $existing->visibility ?? '' ) ) {
			$data['item_status'] = 'publish';
		}
		if ( array() !== $extra ) {
			$stored             = $this->detached_extra_array( $existing->extra_data ?? null );
			$data['extra_data'] = array_merge( $stored, $extra );
		}
		return $data;
	}

	/**
	 * Fields of a type that somebody filled in: single values, and none by which the Library remembers something itself.
	 *
	 * @param mixed $extra Additional data of a saved form.
	 * @return array<string,string>
	 */
	private function own_extra_data( $extra ): array {
		$own = array();
		foreach ( $this->detached_extra_array( $extra ) as $key => $value ) {
			$name = sanitize_key( (string) $key );
			if ( is_string( $key ) && ( is_string( $value ) || is_int( $value ) ) && strlen( (string) $value ) <= 5000
				&& ! str_starts_with( $name, 'lms_' ) && ! str_starts_with( $name, '_' ) && Free_Library_Recommendations::META_KEY !== $key
				&& ! in_array( $name, array( 'source_edit_url', 'managed_by', 'projection_revision', 'file_operation_receipts_v1', 'periodical_cover_collage_v1', 'issue_request', 'rights' ), true ) ) {
				$own[ $key ] = (string) $value;
			}
		}
		return $own;
	}

	/**
	 * Keep a member item private after its group collection relationship is gone.
	 *
	 * The writer preserves absent status, visibility, listing and access keys on
	 * updates, so widening requests are omitted rather than defaulted. Privileged
	 * member inputs are neutralized independently of stored relationship rows.
	 *
	 * @param array<string,mixed> $data Prepared item input for an existing item.
	 * @param int                 $item_id Existing identity.
	 * @param bool                $allow_secret_links Server-owned link policy, reduced by this operation.
	 * @return array<string,mixed>|WP_Error
	 */
	private function harden_detached_member_item_update( array $data, int $item_id, bool &$allow_secret_links ) {
		$existing_item     = free_library_get_item_for_permissions( $item_id );
		$detached_fields    = $this->assert_detached_member_fields_unchanged( $data, $item_id, $existing_item );
		if ( is_wp_error( $detached_fields ) ) {
			return $detached_fields;
		}
		$stored_status     = is_object( $existing_item ) && isset( $existing_item->status ) ? (string) $existing_item->status : '';
		$stored_visibility = is_object( $existing_item ) && isset( $existing_item->visibility ) ? (string) $existing_item->visibility : 'private';
		$stored_unlisted   = is_object( $existing_item ) && ! empty( $existing_item->is_unlisted );
		$stored_access     = is_object( $existing_item ) && isset( $existing_item->access_level ) && '' !== (string) $existing_item->access_level
			? (string) $existing_item->access_level
			: 'default';

		foreach ( array( 'item_status', 'status' ) as $status_key ) {
			if ( ! array_key_exists( $status_key, $data ) ) {
				continue;
			}
			$requested_status = is_scalar( $data[ $status_key ] ) ? sanitize_key( (string) $data[ $status_key ] ) : '';
			if ( ! $requested_status ) {
				$requested_status = 'publish';
			}
			if ( 'publish' === $requested_status && 'publish' !== $stored_status ) {
				unset( $data[ $status_key ] );
			}
		}
		if ( array_key_exists( 'visibility', $data ) ) {
			$requested_visibility = is_scalar( $data['visibility'] ) ? sanitize_text_field( (string) $data['visibility'] ) : '';
			if ( $requested_visibility !== $stored_visibility && 'private' !== $requested_visibility ) {
				unset( $data['visibility'] );
			}
		}
		if ( array_key_exists( 'is_unlisted', $data ) ) {
			$requested_unlisted = ! empty( $data['is_unlisted'] );
			if ( ! $requested_unlisted && $stored_unlisted ) {
				unset( $data['is_unlisted'] );
			}
		}
		if ( array_key_exists( 'access_level', $data ) ) {
			$requested_access = is_scalar( $data['access_level'] ) ? sanitize_text_field( (string) $data['access_level'] ) : '';
			$non_widening     = $requested_access === $stored_access
				|| 'members_only' === $requested_access
				|| ( 'public' === $stored_access && in_array( $requested_access, array( 'default', 'public_view_private_access' ), true ) );
			if ( ! $non_widening ) {
				unset( $data['access_level'] );
			}
		}

		$data['item_buddypress_activity'] = '0';
		foreach ( array(
			'post_to_activity',
			'sharing_token',
			'item_collections',
			'collections',
			'parent_id',
			'item_parent_id',
			'lms_mode',
			'extra_data',
			'translation_of',
			'append_collections',
			'delete_collections',
			'append_related_materials',
			'delete_related_materials',
			'references',
			'reference_additions',
			'structure',
			'auxiliary',
			'related_materials',
			'children',
		) as $privileged_key ) {
			unset( $data[ $privileged_key ] );
		}

		return $data;
	}

	/**
	 * Refuse detached member updates that would silently lose editable fields.
	 *
	 * Comparison follows the writer's own normalisation: protected and hidden
	 * extra-data keys are handled as the writer and edit projection handle
	 * them, and structure children are compared by the identities and fields
	 * the writer actually persists.
	 *
	 * @param array<string,mixed> $data Prepared item input.
	 * @param int                 $item_id Existing item identity.
	 * @param mixed               $existing_item Current stored item row.
	 * @return true|WP_Error True when nothing changes, otherwise a finite refusal.
	 */
	private function assert_detached_member_fields_unchanged( array $data, int $item_id, $existing_item ) {
		$changed              = array();
		$requested_structure  = array_key_exists( 'structure', $data ) && is_array( $data['structure'] ) && array() !== $data['structure'];
		$requested_auxiliary  = array_key_exists( 'auxiliary', $data ) && is_array( $data['auxiliary'] ) && array() !== $data['auxiliary'];
		$needs_extra          = array_key_exists( 'extra_data', $data );
		$has_stored_extra     = is_object( $existing_item ) && property_exists( $existing_item, 'extra_data' );
		$has_stored_structure = is_object( $existing_item ) && property_exists( $existing_item, 'structure' ) && is_array( $existing_item->structure );
		$has_stored_auxiliary = is_object( $existing_item ) && property_exists( $existing_item, 'auxiliary' ) && is_array( $existing_item->auxiliary );
		$need_edit_snapshot   = ( $needs_extra && ! $has_stored_extra )
			|| ( $requested_structure && ! $has_stored_structure )
			|| ( $requested_auxiliary && ! $has_stored_auxiliary );
		$edit_snapshot        = null;
		if ( $need_edit_snapshot ) {
			try {
				$edit_snapshot = $this->read_service->get_item_for_edit( $item_id );
			} catch ( Throwable $error ) {
				$edit_snapshot = null;
			}
		}

		if ( $needs_extra ) {
			$stored_extra = $has_stored_extra
				? $existing_item->extra_data
				: ( is_array( $edit_snapshot ) && array_key_exists( 'extra_data', $edit_snapshot ) ? $edit_snapshot['extra_data'] : array() );
			if ( $this->detached_extra_changed( $data['extra_data'], $stored_extra ) ) {
				$changed[] = 'extra_data';
			}
		}
		if ( $requested_structure ) {
			$stored_structure = $has_stored_structure
				? $existing_item->structure
				: ( is_array( $edit_snapshot ) && isset( $edit_snapshot['structure'] ) && is_array( $edit_snapshot['structure'] ) ? $edit_snapshot['structure'] : array() );
			if ( $this->detached_hierarchy_changed( $data['structure'], $stored_structure ) ) {
				$changed[] = 'structure';
			}
		}
		if ( $requested_auxiliary ) {
			$stored_auxiliary = $has_stored_auxiliary
				? $existing_item->auxiliary
				: ( is_array( $edit_snapshot ) && isset( $edit_snapshot['auxiliary'] ) && is_array( $edit_snapshot['auxiliary'] ) ? $edit_snapshot['auxiliary'] : array() );
			if ( $this->detached_hierarchy_changed( $data['auxiliary'], $stored_auxiliary ) ) {
				$changed[] = 'auxiliary';
			}
		}
		if ( array() === $changed ) {
			return true;
		}
		return new WP_Error(
			'rest_detached_item_field_forbidden',
			sprintf(
				/* translators: %s: comma-separated list of field names. */
				__( 'This update cannot change these detached item fields: %s.', 'free-library' ),
				implode( ', ', $changed )
			),
			array(
				'status' => 403,
				'fields' => $changed,
			)
		);
	}

	/**
	 * Decode extra_data into the array shape the writer prepares.
	 *
	 * @param mixed $value Raw stored or requested extra_data.
	 * @return array<array-key,mixed> Comparable metadata array.
	 */
	private function detached_extra_array( $value ): array {
		if ( is_string( $value ) ) {
			$decoded = json_decode( $value, true );
			$value   = JSON_ERROR_NONE === json_last_error() && is_array( $decoded ) ? $decoded : array();
		}
		if ( ! is_array( $value ) ) {
			$value = array();
		}
		if ( function_exists( 'free_library_decode_input' ) ) {
			$value = free_library_decode_input( $value );
		}
		return $value;
	}

	/**
	 * Compare extra_data after the writer's protected-key rules.
	 *
	 * Hidden reader keys are only compared when the request explicitly sends
	 * them; protected bibliography keys are always restored from the stored
	 * row when present. Every other key is persisted as supplied.
	 *
	 * @param mixed $requested Requested extra_data.
	 * @param mixed $stored Stored extra_data.
	 * @return bool Whether the writer would change persisted metadata.
	 */
	private function detached_extra_changed( $requested, $stored ): bool {
		$requested = $this->detached_extra_array( $requested );
		$stored    = $this->detached_extra_array( $stored );
		foreach ( array( 'periodical_cover_collage_v1', 'file_operation_receipts_v1', 'recommendation_v1', 'issue_request' ) as $hidden_key ) {
			if ( ! array_key_exists( $hidden_key, $requested ) ) {
				unset( $stored[ $hidden_key ] );
			}
		}
		// Never taken from a request.
		unset( $requested['rights'] );
		foreach ( array( 'bibliography_provenance', 'bibliography_language_codes', 'rights' ) as $protected_key ) {
			if ( array_key_exists( $protected_key, $stored ) ) {
				unset( $requested[ $protected_key ], $stored[ $protected_key ] );
			}
		}
		return $this->detached_compare_sort( $requested ) !== $this->detached_compare_sort( $stored );
	}

	/**
	 * Sort nested associative keys for order-independent comparison.
	 *
	 * @param mixed $value Raw value.
	 * @return mixed Comparable value.
	 */
	private function detached_compare_sort( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		if ( array_is_list( $value ) ) {
			return array_map(
				function ( $entry ) {
					return $this->detached_compare_sort( $entry );
				},
				$value
			);
		}
		ksort( $value, SORT_STRING );
		foreach ( $value as $key => $entry ) {
			$value[ $key ] = $this->detached_compare_sort( $entry );
		}
		return $value;
	}

	/**
	 * Resolve the child identity with the writer's id-then-item_id precedence.
	 *
	 * @param array<array-key,mixed> $child Child payload.
	 * @return int Canonical identity, or zero when absent.
	 */
	private function detached_child_id( array $child ): int {
		if ( isset( $child['id'] ) ) {
			return (int) $child['id'];
		}
		if ( isset( $child['item_id'] ) ) {
			return (int) $child['item_id'];
		}
		return 0;
	}

	/**
	 * Whether a child requests its explicit delete or detach action.
	 *
	 * @param array<array-key,mixed> $child Child payload.
	 * @param string                 $key Action key.
	 * @return bool Whether the writer treats the action as set.
	 */
	private function detached_child_action_set( array $child, string $key ): bool {
		if ( ! array_key_exists( $key, $child ) || null === $child[ $key ] || false === $child[ $key ] ) {
			return false;
		}
		$value = $child[ $key ];
		if ( true === $value || 1 === $value || 1.0 === $value ) {
			return true;
		}
		return is_string( $value ) && is_numeric( $value ) && 1.0 === (float) $value;
	}

	/**
	 * Compare requested hierarchy changes with the stored editable hierarchy.
	 *
	 * @param array<array-key,mixed> $requested Requested child payloads.
	 * @param array<array-key,mixed> $stored Stored editable children.
	 * @return bool Whether the writer would change persisted hierarchy children.
	 */
	private function detached_hierarchy_changed( array $requested, array $stored ): bool {
		$stored_map   = array();
		$stored_order = array();
		foreach ( $stored as $child ) {
			if ( ! is_array( $child ) ) {
				continue;
			}
			$id = $this->detached_child_id( $child );
			if ( $id > 0 ) {
				$stored_map[ $id ] = $child;
				$stored_order[]    = $id;
			}
		}
		$requested_ids = array();
		foreach ( $requested as $child ) {
			if ( ! is_array( $child ) ) {
				return true;
			}
			if ( $this->detached_child_action_set( $child, 'delete' ) || $this->detached_child_action_set( $child, 'detach' ) ) {
				return true;
			}
			$id = $this->detached_child_id( $child );
			if ( $id < 1 || ! isset( $stored_map[ $id ] ) ) {
				return true;
			}
			if ( $this->detached_child_changed( $child, $stored_map[ $id ] ) ) {
				return true;
			}
			$requested_ids[] = $id;
		}
		$filtered_stored = array_values(
			array_filter(
				$stored_order,
				static function ( $id ) use ( $requested_ids ) {
					return in_array( $id, $requested_ids, true );
				}
			)
		);
		return $requested_ids !== $filtered_stored;
	}

	/**
	 * Compare one requested child with its stored editable counterpart.
	 *
	 * @param array<array-key,mixed> $requested Requested child payload.
	 * @param array<array-key,mixed> $stored Stored editable child.
	 * @return bool Whether the writer would change the child.
	 */
	private function detached_child_changed( array $requested, array $stored ): bool {
		$metadata_fields = array( 'publisher', 'container_title', 'identifier_1', 'identifier_2', 'part_detail_1', 'part_detail_2', 'extent' );
		foreach ( $requested as $key => $value ) {
			if ( in_array( $key, array( 'id', 'item_id', 'delete', 'detach', 'type_slug', 'type_term_id' ), true ) ) {
				continue;
			}
			if ( 'delete_versions' === $key ) {
				if ( ! empty( $value ) ) {
					return true;
				}
				continue;
			}
			if ( in_array( $key, array( 'structure', 'auxiliary' ), true ) ) {
				if ( is_array( $value ) ) {
					if ( array() !== $value ) {
						$stored_bucket = isset( $stored[ $key ] ) && is_array( $stored[ $key ] ) ? $stored[ $key ] : array();
						if ( $this->detached_hierarchy_changed( $value, $stored_bucket ) ) {
							return true;
						}
					}
				} elseif ( ! empty( $value ) ) {
					return true;
				}
				continue;
			}
			$stored_value = array_key_exists( $key, $stored ) ? $stored[ $key ] : null;
			if ( 'extra_data' === $key ) {
				if ( $this->detached_extra_changed( $value, $stored_value ) ) {
					return true;
				}
				continue;
			}
			if ( 'authors' === $key ) {
				if ( $this->detached_authors_signature( $value ) !== $this->detached_authors_signature( $stored_value ) ) {
					return true;
				}
				continue;
			}
			if ( 'versions' === $key ) {
				if ( $this->detached_versions_signature( $value ) !== $this->detached_versions_signature( $stored_value ) ) {
					return true;
				}
				continue;
			}
			if ( 'title' === $key ) {
				if ( $this->detached_child_title_changed( $requested, $stored_value ) ) {
					return true;
				}
				continue;
			}
			if ( 'description' === $key ) {
				if ( $this->detached_description_value( $value ) !== $this->detached_description_value( $stored_value ) ) {
					return true;
				}
				continue;
			}
			if ( 'status' === $key ) {
				if ( $this->detached_status_value( $value ) !== $this->detached_status_value( $stored_value ) ) {
					return true;
				}
				continue;
			}
			if ( 'language_code' === $key ) {
				if ( ! array_key_exists( 'language_code', $stored ) && array_key_exists( 'language', $stored ) ) {
					$stored_value = $stored['language'];
				}
				if ( $this->detached_language_value( $value ) !== $this->detached_language_value( $stored_value ) ) {
					return true;
				}
				continue;
			}
			if ( 'date_display' === $key ) {
				if ( null !== $value && $this->detached_text_value( $value ) !== $this->detached_text_value( $stored_value ) ) {
					return true;
				}
				continue;
			}
			if ( 'date_end' === $key ) {
				if ( null !== $value && $this->detached_date_end_value( $value ) !== $this->detached_date_end_value( $stored_value ) ) {
					return true;
				}
				continue;
			}
			if ( in_array( $key, $metadata_fields, true ) ) {
				if ( null !== $value && $this->detached_text_value( $value ) !== $this->detached_text_value( $stored_value ) ) {
					return true;
				}
				continue;
			}
		}
		return $this->detached_child_type_changed( $requested, $stored );
	}

	/**
	 * Compare the effective requested child type with the stored type.
	 *
	 * @param array<array-key,mixed> $requested Requested child payload.
	 * @param array<array-key,mixed> $stored Stored editable child.
	 * @return bool Whether the writer would resolve a different child type.
	 */
	private function detached_child_type_changed( array $requested, array $stored ): bool {
		$requested_slug = array_key_exists( 'type_slug', $requested ) && is_scalar( $requested['type_slug'] )
			? trim( (string) $requested['type_slug'] )
			: '';
		if ( '' !== $requested_slug ) {
			$stored_slug = isset( $stored['type_slug'] ) && is_scalar( $stored['type_slug'] )
				? trim( (string) $stored['type_slug'] )
				: '';
			return $stored_slug !== $requested_slug;
		}
		$requested_term = array_key_exists( 'type_term_id', $requested ) ? (int) $requested['type_term_id'] : 0;
		if ( $requested_term < 1 ) {
			return false;
		}
		$stored_term = isset( $stored['type_term_id'] ) ? (int) $stored['type_term_id'] : 0;
		return $stored_term !== $requested_term;
	}

	/**
	 * Compare the effective child title, including the writer's filename fallback.
	 *
	 * @param array<array-key,mixed> $requested Requested child payload.
	 * @param mixed                  $stored_title Stored child title.
	 * @return bool Whether the writer would change the title.
	 */
	private function detached_child_title_changed( array $requested, $stored_title ): bool {
		$title = $this->detached_text_value( $requested['title'] ?? '' );
		if ( '' === $title && isset( $requested['versions'] ) && is_array( $requested['versions'] ) ) {
			foreach ( $requested['versions'] as $version ) {
				if ( ! is_array( $version ) ) {
					continue;
				}
				foreach ( array( 'original_filename', 'source_media_filename' ) as $filename_key ) {
					if ( ! empty( $version[ $filename_key ] ) ) {
						$title = $this->detached_text_value( $version[ $filename_key ] );
						break 2;
					}
				}
			}
		}
		if ( '' === $title ) {
			return false;
		}
		return $title !== $this->detached_text_value( $stored_title );
	}

	/**
	 * Normalize a child metadata string through the writer's decoding and text cleanup.
	 *
	 * @param mixed $value Raw value.
	 * @return string Comparable text.
	 */
	private function detached_text_value( $value ): string {
		if ( null === $value ) {
			return '';
		}
		if ( is_bool( $value ) ) {
			$value = $value ? '1' : '0';
		}
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$text = (string) $value;
		if ( function_exists( 'free_library_decode_input' ) ) {
			$text = free_library_decode_input( $text );
		}
		if ( function_exists( 'wp_unslash' ) ) {
			$text = wp_unslash( $text );
		}
		return function_exists( 'sanitize_text_field' ) ? sanitize_text_field( $text ) : trim( $text );
	}

	/**
	 * Normalize a child description with the writer's allowed-HTML rules.
	 *
	 * @param mixed $value Raw value.
	 * @return string Comparable description.
	 */
	private function detached_description_value( $value ): string {
		if ( null === $value ) {
			return '';
		}
		if ( is_bool( $value ) ) {
			$value = $value ? '1' : '0';
		}
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$text = (string) $value;
		if ( function_exists( 'free_library_decode_input' ) ) {
			$text = free_library_decode_input( $text );
		}
		if ( function_exists( 'wp_unslash' ) ) {
			$text = wp_unslash( $text );
		}
		if ( function_exists( 'wp_kses_post' ) ) {
			return wp_kses_post( $text );
		}
		return function_exists( 'sanitize_text_field' ) ? sanitize_text_field( $text ) : trim( $text );
	}

	/**
	 * Normalize child status with the writer's sanitize/default rules.
	 *
	 * @param mixed $value Raw status.
	 * @return string Comparable status.
	 */
	private function detached_status_value( $value ): string {
		if ( ! is_scalar( $value ) ) {
			return 'publish';
		}
		$status = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $value ) : strtolower( trim( (string) $value ) );
		return '' === $status ? 'publish' : $status;
	}

	/**
	 * Normalize child language with the item language rules.
	 *
	 * @param mixed $value Raw language code.
	 * @return string Comparable language code.
	 */
	private function detached_language_value( $value ): string {
		if ( function_exists( 'free_library_normalize_language_code' ) ) {
			return (string) free_library_normalize_language_code( $value, 'und' );
		}
		if ( ! is_scalar( $value ) || '' === trim( (string) $value ) ) {
			return 'und';
		}
		return strtolower( trim( (string) $value ) );
	}

	/**
	 * Normalize child end date with the writer's canonical datetime form.
	 *
	 * @param mixed $value Raw date.
	 * @return array<string,mixed> Comparable date envelope.
	 */
	private function detached_date_end_value( $value ): array {
		$normalized = Free_Library_Item_Input::normalize_date_end( $value );
		return is_wp_error( $normalized ) ? array( 'invalid' => $this->detached_scalar_signature( $value ) ) : array( 'date' => $normalized );
	}

	/**
	 * Normalize one scalar child field for comparison.
	 *
	 * @param mixed $value Raw value.
	 * @return mixed Comparable scalar.
	 */
	private function detached_scalar_signature( $value ) {
		if ( null === $value ) {
			return '';
		}
		if ( is_bool( $value ) ) {
			return $value ? '1' : '0';
		}
		if ( is_int( $value ) || is_float( $value ) ) {
			return (string) $value;
		}
		if ( is_string( $value ) ) {
			if ( function_exists( 'free_library_decode_input' ) ) {
				$value = free_library_decode_input( $value );
			}
			return $value;
		}
		return $this->detached_compare_sort( $value );
	}

	/**
	 * Normalize child author references for comparison.
	 *
	 * @param mixed $authors Raw author list.
	 * @return list<array{author_id:int,role:string,display_name:string|null}> Comparable entries.
	 */
	private function detached_authors_signature( $authors ): array {
		if ( ! is_array( $authors ) ) {
			return array();
		}
		$normalized = array();
		foreach ( $authors as $author ) {
			if ( ! is_array( $author ) ) {
				$normalized[] = array(
					'author_id'    => 0,
					'role'         => '',
					'display_name' => $this->detached_scalar_signature( $author ),
				);
				continue;
			}
			$normalized[] = array(
				'author_id'    => (int) ( $author['author_id'] ?? $author['id'] ?? 0 ),
				'role'         => (string) ( $author['role'] ?? 'author' ),
				'display_name' => array_key_exists( 'display_name', $author ) && null !== $author['display_name']
					? $this->detached_scalar_signature( $author['display_name'] )
					: null,
			);
		}
		return $normalized;
	}

	/**
	 * Normalize child media versions for comparison.
	 *
	 * @param mixed $versions Raw version list.
	 * @return list<array<string,mixed>> Comparable entries.
	 */
	private function detached_versions_signature( $versions ): array {
		if ( ! is_array( $versions ) ) {
			return array();
		}
		$normalized = array();
		foreach ( $versions as $version ) {
			if ( ! is_array( $version ) ) {
				$normalized[] = array();
				continue;
			}
			$entry = array();
			foreach ( array( 'id', 'file_type', 'source_type', 'source_value', 'original_filename', 'language_code', 'variant_label', 'version_role', 'timeline_group', 'source_metadata' ) as $field ) {
				$entry[ $field ] = array_key_exists( $field, $version ) ? $this->detached_scalar_signature( $version[ $field ] ) : '';
			}
			foreach ( array( 'is_encrypted', 'is_primary' ) as $field ) {
				$entry[ $field ] = ! empty( $version[ $field ] ) ? '1' : '0';
			}
			$normalized[] = $entry;
		}
		return $normalized;
	}

	/**
	 * Consume one finite LMS authoring decision without leaking its envelope.
	 *
	 * Missing, unavailable, malformed, and throwing authorities all retain
	 * the caller's existing deny or group-hardening path.  Only a complete
	 * contract-v1 allow for the requested action can bypass it.
	 *
	 * @param mixed $action Raw operation label forwarded to the authoring authority.
	 * @param mixed $user_id Explicit principal cast at this existing boundary.
	 * @return bool
	 */
	private function authorize_lms_library_operation( $action, $user_id ) {
		try {
			// A partial host must declare the public static operation itself.
			// Reflection keeps its compatibility return untrusted until admission.
			$method = new ReflectionMethod( 'Free_Library_LMS_Authoring_Adapter', 'authorize_library_operation' );
			if ( ! $method->isPublic() || ! $method->isStatic() ) {
				return false;
			}
			$authority = $method->invoke( null, $action, (int) $user_id );
		} catch ( Throwable $error ) {
			return false;
		}

		if ( ! is_array( $authority ) ) {
			return false;
		}

		$expected_keys = array( 'decision', 'reason', 'action', 'contract_version', 'source' );
		$actual_keys   = array_keys( $authority );
		sort( $actual_keys );
		$sorted_expected_keys = $expected_keys;
		sort( $sorted_expected_keys );

		return $actual_keys === $sorted_expected_keys
			&& 'allow' === ( $authority['decision'] ?? null )
			&& 'legacy_global_lms_authoring' === ( $authority['reason'] ?? null )
			&& ( $authority['action'] ?? null ) === (string) $action
			&& 1 === ( $authority['contract_version'] ?? null )
			&& 'gateway' === ( $authority['source'] ?? null );
	}

	/**
	 * Resolve collection IDs only when every target is a current user's group.
	 *
	 * @param mixed $collection_ids Raw requested collection identities.
	 * @return list<int>|WP_Error
	 */
	private function authorize_group_collections( $collection_ids ) {
		$collection_ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $collection_ids ) ) ) );
		if ( empty( $collection_ids ) || ! function_exists( 'groups_is_user_member' ) ) {
			return new WP_Error( 'rest_group_collection_forbidden', __( 'A valid group collection is required.', 'free-library' ), array( 'status' => 403 ) );
		}

		global $wpdb;
		$collections_table = Free_Library_Database::instance()->get_table_name( 'collections' );
		$rows              = $wpdb->get_results(
			$wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is fixed by Free_Library_Database; normalized IDs use generated integer placeholders.
				"SELECT id, bp_group_id FROM {$collections_table} WHERE id IN (" . implode( ',', array_fill( 0, count( $collection_ids ), '%d' ) ) . ')',
				...$collection_ids
			)
		);
		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'db_error', __( 'The group collections could not be checked.', 'free-library' ), array( 'status' => 500 ) );
		}
		if ( count( (array) $rows ) !== count( $collection_ids ) ) {
			return new WP_Error( 'rest_group_collection_forbidden', __( 'One or more group collections are unavailable.', 'free-library' ), array( 'status' => 403 ) );
		}

		$current_user_id = get_current_user_id();
		$authorized      = array();
		foreach ( $rows as $row ) {
			$group_id = (int) $row->bp_group_id;
			if ( $group_id < 1 || ! Free_Library_Group_Adapter::user_can_submit_to_group_collection( $current_user_id, $group_id ) ) {
				return new WP_Error( 'rest_group_collection_forbidden', __( 'You must belong to every selected group.', 'free-library' ), array( 'status' => 403 ) );
			}
			$authorized[] = (int) $row->id;
		}

		sort( $authorized, SORT_NUMERIC );
		return $authorized;
	}

	/**
	 * Resolve the authoritative group collections currently bound to an item.
	 *
	 * @param mixed $item_id Raw item identity cast for the prepared lookup.
	 * @return list<int>|WP_Error
	 */
	private function get_group_collection_ids_for_item( $item_id ) {
		global $wpdb;
		$db                    = Free_Library_Database::instance();
		$relationships_table   = $db->get_table_name( 'collection_relationships' );
		$collections_table     = $db->get_table_name( 'collections' );
		$stored_collection_ids = $wpdb->get_col(
			$wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Both table identifiers are fixed by Free_Library_Database; item_id remains a prepared value.
				"SELECT c.id FROM {$collections_table} c INNER JOIN {$relationships_table} r ON r.collection_id = c.id WHERE r.item_id = %d AND c.bp_group_id > 0",
				(int) $item_id
			)
		);
		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'db_error', __( 'The item collections could not be checked.', 'free-library' ), array( 'status' => 500 ) );
		}
		return array_values( array_unique( array_filter( array_map( 'intval', (array) $stored_collection_ids ) ) ) );
	}

	/**
	 * Resolve every collection membership currently bound to an item.
	 *
	 * @param mixed $item_id Raw item identity cast for the prepared lookup.
	 * @return list<int>|WP_Error
	 */
	private function get_stored_collection_ids_for_item( $item_id ) {
		global $wpdb;
		$db                    = Free_Library_Database::instance();
		$relationships_table   = $db->get_table_name( 'collection_relationships' );
		$collections_table     = $db->get_table_name( 'collections' );
		$stored_collection_ids = $wpdb->get_col(
			$wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Both table identifiers are fixed by Free_Library_Database; item_id remains a prepared value.
				"SELECT c.id FROM {$collections_table} c INNER JOIN {$relationships_table} r ON r.collection_id = c.id WHERE r.item_id = %d ORDER BY c.id ASC",
				(int) $item_id
			)
		);
		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'db_error', __( 'The item collections could not be checked.', 'free-library' ), array( 'status' => 500 ) );
		}
		return array_values( array_unique( array_filter( array_map( 'intval', (array) $stored_collection_ids ) ) ) );
	}

	/**
	 * The recommendation flag is a narrow submission capability, not a way to
	 * access the full editor payload. Keep member submissions in moderation and
	 * reduce their object graph to the fields the recommendation UI supports.
	 *
	 * @param array<string,mixed> $data Prepared item input.
	 * @param bool                $is_persisted_recommendation Whether the stored item is a recommendation.
	 * @param int                 $item_id Existing identity, or zero for creation.
	 * @param bool                $allow_secret_links Server-owned link policy, reduced by this operation.
	 * @return array<string,mixed>|WP_Error
	 */
	private function harden_member_recommendation( $data, $is_persisted_recommendation = false, $item_id = 0, bool &$allow_secret_links = true ) {
		if ( free_library_is_editor_or_admin() || ( ! $is_persisted_recommendation && empty( $data['is_recommendation'] ) ) ) {
			return $data;
		}

		$requested_collection_ids         = array();
		$detached_recommendation          = false;
		$has_requested_collections        = array_key_exists( 'item_collections', $data );
		$requested_collection_values      = (array) ( $data['item_collections'] ?? array() );
		$normalized_requested_collections = array_values( array_unique( array_filter( array_map( 'intval', $requested_collection_values ) ) ) );
		if ( $has_requested_collections && ! empty( $requested_collection_values ) ) {
			$authorized_collections = $this->authorize_group_collections( $normalized_requested_collections );
			if ( is_wp_error( $authorized_collections ) ) {
				return $authorized_collections;
			}
			$requested_collection_ids = $authorized_collections;
		}
		if ( $is_persisted_recommendation && $item_id > 0 ) {
			$stored_collection_ids = $this->get_group_collection_ids_for_item( $item_id );
			if ( is_wp_error( $stored_collection_ids ) ) {
				return $stored_collection_ids;
			}
			// Member edits preserve the scope selected when the recommendation
			// was created; a public item must not acquire group relationships.
			if ( empty( $stored_collection_ids ) && ! empty( $requested_collection_ids ) ) {
				return new WP_Error( 'rest_recommendation_scope_forbidden', __( 'An existing recommendation must keep its original library scope.', 'free-library' ), array( 'status' => 403 ) );
			}
			$requested_collection_ids = $stored_collection_ids;
			$detached_recommendation  = empty( $stored_collection_ids );
		}

		if ( array_key_exists( 'versions', $data ) ) {
			$safe_versions = array();
			foreach ( (array) $data['versions'] as $version ) {
				if ( ! is_array( $version ) || 'url' !== ( $version['source_type'] ?? '' ) ) {
					continue;
				}
				$url = esc_url_raw( (string) ( $version['source_value'] ?? '' ), array( 'http', 'https' ) );
				if ( ! $url || ! wp_http_validate_url( $url ) ) {
					continue;
				}
				$safe_versions[] = array(
					'source_type'      => 'url',
					'source_value'     => $url,
					'file_type'        => 'url',
					'version_role'     => 'main',
					'language_code'    => free_library_normalize_language_code( $version['language_code'] ?? ( $data['language_code'] ?? 'und' ) ),
					'timeline_group'   => 'original',
					'is_primary'       => empty( $safe_versions ) ? 1 : 0,
					'provider_managed' => 0,
					'readiness_status' => 'ready',
				);
			}
			if ( empty( $safe_versions ) ) {
				return new WP_Error( 'rest_recommendation_url_required', __( 'A recommendation must contain a valid public HTTP or HTTPS link.', 'free-library' ), array( 'status' => 400 ) );
			}
			$data['versions'] = $safe_versions;
		} elseif ( ! $is_persisted_recommendation ) {
			return new WP_Error( 'rest_recommendation_url_required', __( 'A recommendation must contain a valid public HTTP or HTTPS link.', 'free-library' ), array( 'status' => 400 ) );
		}

		if ( array_key_exists( 'authors', $data ) ) {
			if ( is_array( $data['authors'] ) ) {
				$safe_authors = array();
				foreach ( $data['authors'] as $index => $author ) {
					if ( ! is_array( $author ) ) {
						$safe_authors[ $index ] = $author;
						continue;
					}
					$safe_author = array();
					foreach ( array( 'author_id', 'name', 'role', 'display_name' ) as $field ) {
						if ( array_key_exists( $field, $author ) ) {
							$safe_author[ $field ] = $author[ $field ];
						}
					}
					$safe_authors[ $index ] = $safe_author;
				}
				$data['authors'] = $safe_authors;
			}
		} elseif ( ! $is_persisted_recommendation ) {
			$data['authors'] = array();
		}

		$has_thumbnail = array_key_exists( 'item_image_id', $data )
			|| array_key_exists( 'thumbnail_id', $data )
			|| array_key_exists( 'thumbnail_path', $data );
		if ( $has_thumbnail ) {
			$thumbnail_id = (int) ( $data['item_image_id'] ?? ( $data['thumbnail_id'] ?? 0 ) );
			if ( $thumbnail_id > 0 ) {
				$attachment_author = (int) get_post_field( 'post_author', $thumbnail_id );
				if ( 'attachment' !== get_post_type( $thumbnail_id ) || get_current_user_id() !== $attachment_author ) {
					$thumbnail_id = 0;
				}
			}
			$thumbnail_path = (string) ( $data['thumbnail_path'] ?? '' );
			if ( ! preg_match( '#^(?:free-library/)?temp/[A-Za-z0-9._-]+\.(?:jpe?g|png|gif|webp)$#i', $thumbnail_path ) ) {
				$thumbnail_path = '';
			}
			$data['item_image_id']  = $thumbnail_id;
			$data['thumbnail_path'] = $thumbnail_path;
		} elseif ( ! $is_persisted_recommendation ) {
			$data['item_image_id']  = 0;
			$data['thumbnail_path'] = '';
		}

		$stored_recommendation_access_item = $is_persisted_recommendation && $item_id > 0 ? free_library_get_item_for_permissions( $item_id ) : null;
		$data['item_status']              = 'pending';
		$data['is_recommendation']        = '1';
		$data['item_parent_id']           = 0;
		$data['lms_mode']                 = 0;
		$data['visibility']               = 'public';
		$data['access_level']             = $this->group_member_access_level( $stored_recommendation_access_item, $item_id );
		$data['is_unlisted']              = '0';
		$data['item_buddypress_activity'] = '0';
		$allow_secret_links               = false;

		if ( $detached_recommendation ) {
			$stored_recommendation_item = free_library_get_item_for_permissions( $item_id );
			if ( is_object( $stored_recommendation_item ) ) {
				$stored_recommendation_status = isset( $stored_recommendation_item->status ) && is_scalar( $stored_recommendation_item->status )
					? sanitize_key( (string) $stored_recommendation_item->status )
					: '';
				if ( '' !== $stored_recommendation_status ) {
					$data['item_status'] = $stored_recommendation_status;
				}
				$stored_recommendation_visibility = isset( $stored_recommendation_item->visibility ) && is_scalar( $stored_recommendation_item->visibility )
					? sanitize_text_field( (string) $stored_recommendation_item->visibility )
					: '';
				if ( '' !== $stored_recommendation_visibility ) {
					$data['visibility'] = $stored_recommendation_visibility;
				}
				if ( property_exists( $stored_recommendation_item, 'is_unlisted' ) ) {
					$data['is_unlisted'] = ! empty( $stored_recommendation_item->is_unlisted ) ? '1' : '0';
				}
				$stored_recommendation_access = isset( $stored_recommendation_item->access_level ) && is_scalar( $stored_recommendation_item->access_level )
					? sanitize_text_field( (string) $stored_recommendation_item->access_level )
					: '';
				if ( '' !== $stored_recommendation_access ) {
					$data['access_level'] = $stored_recommendation_access;
				}
			}
		}

		if ( ! $is_persisted_recommendation ) {
			$data['item_image_gdrive_id'] = '';
			$data['structure']            = array();
			$data['auxiliary']            = array();
			$data['related_materials']    = array();
			$data['references']           = array();
			$data['extra_data']           = array();
			$data['item_collections']     = $requested_collection_ids;
		} elseif ( ! empty( $requested_collection_ids ) ) {
			$data['item_collections'] = $requested_collection_ids;
		}

		foreach (
			array(
				'item_image_gdrive_id',
				'thumbnail_gdrive_id',
				'og_thumbnail_id',
				'item_og_image_id',
				'youtube_id',
				'item_youtube_id',
				'youtube_privacy',
				'item_youtube_privacy',
				'translation_of',
				'append_authors',
				'delete_authors',
				'append_versions',
				'delete_versions',
				'append_collections',
				'delete_collections',
				'append_related_materials',
				'delete_related_materials',
				'structure',
				'auxiliary',
				'related_materials',
				'children',
				'references',
				'reference_additions',
				'extra_data',
				'item_collections',
				'collections',
			) as $privileged_key
		) {
			$retain_group_collections = 'item_collections' === $privileged_key && ! empty( $requested_collection_ids );
			if (
				( $is_persisted_recommendation && ! $retain_group_collections )
				|| ! in_array(
					$privileged_key,
					array(
						'item_image_gdrive_id',
						'structure',
						'auxiliary',
						'related_materials',
						'references',
						'extra_data',
						'item_collections',
					),
					true
				)
			) {
				unset( $data[ $privileged_key ] );
			}
		}

		return $data;
	}

	/**
	 * Resolve a catalogue slug through the existing item read boundary.
	 *
	 * @param WP_REST_Request $request Current WordPress REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_item_by_slug( $request ) {
		$hierarchy = $this->requested_hierarchy( $request );
		if ( is_wp_error( $hierarchy ) ) {
			return $hierarchy;
		}
		$slug = $request['slug'];
		global $wpdb;
		$db_manager  = Free_Library_Database::instance();
		$items_table = $db_manager->get_table_name( 'items' );
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is fixed by Free_Library_Database; slug remains a prepared value.
		$id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$items_table} WHERE slug = %s", $slug ) );

		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'db_error', __( 'The item could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
		}

		$missing = new WP_Error( 'rest_item_not_found', __( 'Invalid item slug.', 'free-library' ), array( 'status' => 404 ) );
		if ( empty( $id ) ) {
			return $missing;
		}
		$request->set_param( 'id', $id );
		$item = $this->get_item( $request );
		// An address is made of the title. One that is hidden is answered in the words of one that is not there.
		return is_wp_error( $item ) && 'rest_item_not_found' === $item->get_error_code() ? $missing : $item;
	}

	/**
	 * Preserve raw outline selectors for exact callback admission after schema validation.
	 *
	 * @param mixed $value Raw REST selector.
	 * @return mixed Uncoerced selector.
	 */
	public function preserve_outline_argument( $value ) {
		return $value;
	}

	/**
	 * Dispatch the view-only outline using the matched URL parent identity.
	 *
	 * @param WP_REST_Request $request Current WordPress REST request.
	 * @return WP_REST_Response|WP_Error Private outline page or finite refusal.
	 */
	public function get_item_outline( $request ) {
		$params   = $request->get_params();
		$url      = $request->get_url_params();
		$id       = $url['id'] ?? null;
		$cursor   = array_key_exists( 'cursor', $params ) ? $params['cursor'] : '';
		$per_page = array_key_exists( 'per_page', $params ) ? $params['per_page'] : 25;
		$language = array_key_exists( 'lang', $params ) ? $params['lang'] : '';
		$context  = array_key_exists( 'context', $params ) ? $params['context'] : 'view';
		foreach ( array( $id, $per_page ) as $identity ) {
			if ( ( ! is_int( $identity ) && ( ! is_string( $identity ) || ! preg_match( '/^[1-9][0-9]*$/D', $identity ) ) ) || false === filter_var( $identity, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) ) ) {
				return Free_Library_Item_Outline_Cursor::invalid_request();
			}
		}
		if ( 'view' !== $context || (int) $per_page > 100 || ! is_string( $cursor ) || strlen( $cursor ) > 1024 || ! is_string( $language ) || strlen( $language ) > 64
			|| ( array_key_exists( 'share_token', $params ) && ( ! is_string( $params['share_token'] ) || strlen( $params['share_token'] ) > 4096 ) ) ) {
			return Free_Library_Item_Outline_Cursor::invalid_request();
		}
		$share_token = free_library_get_request_share_token( $request );
		if ( strlen( $share_token ) > 4096 ) {
			return Free_Library_Item_Outline_Cursor::invalid_request();
		}
		$data = $this->read_service->get_item_outline( $id, $cursor, $per_page, $share_token, $language );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$response = new WP_REST_Response( $data, 200 );
		$response->header( 'Cache-Control', 'private, no-store' );
		return $response;
	}

	/**
	 * Add where the item's details and files came from, for those who may edit it.
	 *
	 * @param int                 $item_id Item.
	 * @param array<string,mixed> $data    The item as it is edited.
	 * @return array<string,mixed> With `details_origin` and each version's `origin`; null when there is no record or it cannot be read.
	 */
	private function with_origins( int $item_id, array $data ): array {
		$versions = is_array( $data['versions'] ?? null ) ? $data['versions'] : array();
		$origins  = Free_Library_Origins::of_item( $item_id, array_map( 'intval', array_column( $versions, 'id' ) ) );
		foreach ( $versions as $index => $version ) {
			$data['versions'][ $index ]['origin'] = $origins['files'][ (int) $version['id'] ] ?? null;
		}
		$data['details_origin'] = $origins['details'] ?? null;
		return $data;
	}

	/**
	 * Read the current policy-qualified item response.
	 *
	 * @param WP_REST_Request $request Current WordPress REST request.
	 * @return WP_REST_Response|WP_Error
	 * @throws Throwable When the edit read throws while the original context remains current.
	 */
	public function get_item( $request ) {
		$hierarchy = $this->requested_hierarchy( $request );
		if ( is_wp_error( $hierarchy ) ) {
			return $hierarchy;
		}
		$id          = (int) $request['id'];
		$context     = $request->get_param( 'context' );
		$share_token = free_library_get_request_share_token( $request );

		if ( 'edit' === $context ) {
			$edit_context = Free_Library_Item_Edit_Read_Context::capture();
			if ( is_wp_error( $edit_context ) ) {
				return $edit_context;
			}
			$admission = $edit_context->authorize( $id );
			if ( is_wp_error( $admission ) ) {
				return $admission;
			}

			try {
				$data = $this->read_service->get_item_for_edit( $id );
				if ( is_array( $data ) ) {
					$data = $this->with_origins( (int) $id, $data );
				}
			} catch ( Throwable $error ) {
				$context_error = $edit_context->guard();
				if ( null !== $context_error ) {
					return $context_error;
				}
				throw $error;
			}
			$context_error = $edit_context->guard();
			if ( null !== $context_error ) {
				return $context_error;
			}
			if ( is_wp_error( $data ) ) {
				return $data;
			}
			return new WP_REST_Response( $data, 200 );
		}

		$requested_language = $request->get_param( 'lang' );
		$data               = 'omit' === $hierarchy
			? $this->read_service->get_item_root( $id, $share_token, $requested_language ? $requested_language : $request->get_param( 'content_language' ) )
			: $this->read_service->get_item( $id, $share_token, $requested_language ? $requested_language : $request->get_param( 'content_language' ) );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		// Single-item reads expose the bare URL and the public equivalents.
		// List responses deliberately do not. An empty map stays a JSON object.
		// Both are decided from the canonical row: the public response above
		// has its LMS projection markers stripped, so classifying that would
		// call an LMS-owned item standalone and advertise equivalents the
		// router then refuses.
		$data['bare_url']    = Free_Library_Public_Equivalents::bare_url_for_id( $id );
		$data['equivalents'] = (object) Free_Library_Public_Equivalents::for_item_id( $id );

		return new WP_REST_Response( $data, 200 );
	}

	/**
	 * Return the existing item response schema.
	 *
	 * @return array<string,mixed>
	 */
	public function get_item_schema() {
		$schema = array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'item',
			'type'       => 'object',
			'properties' => array(
				'hierarchy_included'            => array(
					'type'     => 'boolean',
					'readonly' => true,
				),
				'id'                            => array(
					'description' => __( 'Unique identifier for the item.', 'free-library' ),
					'type'        => 'integer',
					'context'     => array( 'view', 'edit', 'embed' ),
					'readonly'    => true,
				),
				'title'                         => array(
					'description' => __( 'The title of the item.', 'free-library' ),
					'type'        => 'string',
					'required'    => true,
				),
				'description'                   => array(
					'description' => __( 'The HTML description of the item.', 'free-library' ),
					'type'        => 'string',
				),
				'taxonomies'                    => array(
					'description' => __( 'Taxonomy terms assigned to the item, as an object of taxonomy slugs to array of term IDs.', 'free-library' ),
					'type'        => 'object',
					'required'    => true,
					'properties'  => array(
						FREE_LIBRARY_PREFIX . '_type' => array(
							'description' => __( 'The ID for the item Type.', 'free-library' ),
							'type'        => 'integer',
						),
						FREE_LIBRARY_PREFIX . '_content_category' => array(
							'description' => __( 'Array of term IDs for Content Categories.', 'free-library' ),
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
						),
					),
				),
				'tags'                          => array(
					'description' => __( 'An array of tag strings.', 'free-library' ),
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
				),
				'source_type'                   => array(
					'description' => __( 'Read-only canonical primary source type; use versions for writes.', 'free-library' ),
					'type'        => 'string',
					'enum'        => array( 'media_library_id', 'google_drive', 'local_file', 'url', 'youtube' ),
					'readonly'    => true,
				),
				'source_value'                  => array(
					'description' => __( 'Read-only canonical primary source value; use versions for writes.', 'free-library' ),
					'type'        => 'string',
					'readonly'    => true,
				),
				'is_recommendation'             => array(
					'description' => __( 'Whether the item is a recommendation.', 'free-library' ),
					'type'        => 'boolean',
					'default'     => false,
				),
				'is_unlisted'                   => array(
					'description' => __( 'Whether the item is hidden from public catalogue listings.', 'free-library' ),
					'type'        => 'boolean',
					'default'     => false,
				),
				'versions'                      => array(
					'description' => __( 'Files and media to upsert. Omitting a version does not delete it; YouTube values belong in canonical rows.', 'free-library' ),
					'type'        => 'array',
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'id'                  => array( 'type' => 'integer' ),
							'file_type'           => array( 'type' => 'string' ),
							'source_type'         => array(
								'type' => 'string',
								'enum' => array( 'media_library_id', 'google_drive', 'local_file', 'url', 'youtube', 'file' ),
							),
							'source_value'        => array( 'type' => 'string' ),
							'language_code'       => array( 'type' => array( 'string', 'null' ) ),
							'variant_label'       => array( 'type' => 'string' ),
							'version_role'        => array(
								'type' => 'string',
								'enum' => array( 'main', 'dub', 'subtitle', 'transcript', 'translated_document' ),
							),
							'timeline_group'      => array( 'type' => 'string' ),
							'source_version_id'   => array( 'type' => array( 'integer', 'null' ) ),
							'readiness_status'    => array( 'type' => 'string' ),
							'playback_compatible' => array( 'type' => 'boolean' ),
							'provider_managed'    => array( 'type' => 'boolean' ),
							'is_primary'          => array( 'type' => 'boolean' ),
							'is_encrypted'        => array( 'type' => 'boolean' ),
							'original_filename'   => array( 'type' => 'string' ),
						),
					),
				),
				'delete_versions'               => array(
					'description' => __( 'Positive IDs of canonical media versions to delete explicitly.', 'free-library' ),
					'type'        => 'array',
					'items'       => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
				'related_materials'             => array(
					'description' => __( 'Hierarchy (children) or related items.', 'free-library' ),
					'type'        => 'array',
					'items'       => array( 'type' => 'object' ),
				),
				'translations'                  => array(
					'description' => __( 'Read-only response projection of canonical versions.', 'free-library' ),
					'type'        => 'array',
					'items'       => array( 'type' => 'object' ),
					'readonly'    => true,
				),
				'thumbnail_id'                  => array(
					'description' => __( 'ID of the WordPress attachment used as a thumbnail.', 'free-library' ),
					'type'        => 'integer',
				),
				'recommendation_kind'           => array(
					'description' => __( 'Recommendation provenance, independent of resource type.', 'free-library' ),
					'type'        => 'string',
					'enum'        => array( 'community', 'editorial' ),
				),
				'recommendation_provider_name'  => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'recommendation_provider_url'   => array(
					'type'      => 'string',
					'maxLength' => 2048,
				),
				'recommendation_editorial_note' => array(
					'type'      => 'string',
					'maxLength' => 2000,
				),
				'submission_reason'             => array(
					'description' => __( 'The user provided reason for recommending this item.', 'free-library' ),
					'type'        => 'string',
				),
				'date_end'                      => array( 'type' => array( 'string', 'null' ) ),
				'container_title'               => array( 'type' => 'string' ),
				'identifier_1'                  => array( 'type' => 'string' ),
				'identifier_2'                  => array( 'type' => 'string' ),
				'part_detail_1'                 => array( 'type' => 'string' ),
				'part_detail_2'                 => array( 'type' => 'string' ),
				'extent'                        => array( 'type' => 'string' ),
				'language_code'                 => array(
					'description' => __( 'ISO language code for the item.', 'free-library' ),
					'type'        => 'string',
				),
				'translation_of'                => array(
					'description' => __( 'ID of the original item this is a translation of.', 'free-library' ),
					'type'        => 'integer',
					'context'     => array( 'edit' ),
				),
				'translation_group_id'          => array(
					'description' => __( 'UUID linking translations of the same item.', 'free-library' ),
					'type'        => 'string',
					'readonly'    => true,
				),
				'visibility'                    => array(
					'description' => __( 'Item visibility (public or private).', 'free-library' ),
					'type'        => 'string',
					'enum'        => array( 'public', 'private' ),
				),
				'sharing_token'                 => array(
					'description' => __( 'Token for secret link access.', 'free-library' ),
					'type'        => 'string',
					'context'     => array( 'edit' ),
					'readonly'    => true,
				),
			),
		);
		return $schema;
	}

	/**
	 * Return the exact read-only hierarchy selector schema.
	 *
	 * @return array{type:string,enum:list<string>,default:string} Read selector schema.
	 */
	private function hierarchy_param_schema(): array {
		return array(
			'type'    => 'string',
			'enum'    => array( 'include', 'omit' ),
			'default' => 'include',
		);
	}

	/**
	 * Admit raw selectors even when a callback is invoked without REST validation.
	 *
	 * @param WP_REST_Request $request Current WordPress REST request.
	 * @return string|WP_Error Exact selector or finite invalid-parameter refusal.
	 */
	private function requested_hierarchy( $request ): string|WP_Error {
		$params = $request->get_params();
		if ( array_key_exists( 'hierarchy', $params ) && ! in_array( $params['hierarchy'], array( 'include', 'omit' ), true ) ) {
			return new WP_Error( 'rest_invalid_param', __( 'The selected hierarchy projection is invalid.', 'free-library' ), array( 'status' => 400 ) );
		}
		$hierarchy = $params['hierarchy'] ?? 'include';
		if ( 'omit' === $hierarchy && 'edit' === $request->get_param( 'context' ) ) {
			return new WP_Error( 'rest_invalid_param', __( 'Edit requests require a complete hierarchy.', 'free-library' ), array( 'status' => 400 ) );
		}
		return $hierarchy;
	}

	/**
	 * Return the current catalogue query parameter schema.
	 *
	 * @return array<string,mixed>
	 */
	public function get_collection_params() {
		return array(
			'hierarchy'                => $this->hierarchy_param_schema(),
			'page'                     => array(
				'default'           => 1,
				'sanitize_callback' => 'absint',
			),
			'per_page'                 => array(
				'default'           => 10,
				'sanitize_callback' => 'absint',
			),
			'search'                   => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'search_mode'              => array(
				'type'              => 'string',
				'enum'              => array( 'terms' ),
				'sanitize_callback' => 'sanitize_key',
			),
			'search_in'                => array(
				'type'              => 'string',
				'enum'              => array( 'all', 'title', 'description', 'author' ),
				'default'           => 'all',
				'sanitize_callback' => 'sanitize_key',
			),
			'status'                   => array(
				'default'           => 'publish',
				'sanitize_callback' => 'sanitize_key',
				'description'       => 'publish; draft, also of others for editors; for editors pending, or with_drafts for what is published together with the drafts.',
			),
			'whose'                    => $this->whose_param_schema(),
			'author'                   => array( 'sanitize_callback' => 'sanitize_text_field' ),
			'submitter'                => array( 'sanitize_callback' => 'absint' ),
			'type'                     => array(), // Slugs: text clean-up would strip one that is not in Latin letters.
			'include'                  => array(
				'type'              => 'array',
				'items'             => array( 'type' => 'integer' ),
				'sanitize_callback' => 'rest_sanitize_request_arg',
			),
			'parent_id'                => array( 'sanitize_callback' => 'absint' ),
			'collections'              => array( 'sanitize_callback' => 'sanitize_text_field' ),
			'lang'                     => array( 'sanitize_callback' => 'sanitize_text_field' ),
			'content_language'         => array( 'sanitize_callback' => 'sanitize_text_field' ),
			'equivalents'              => array( 'sanitize_callback' => 'rest_sanitize_boolean' ),
			'available_in'             => array( 'sanitize_callback' => 'sanitize_text_field' ),
			'language'                 => array( 'sanitize_callback' => 'sanitize_text_field' ),
			'bibliographic_author_ids' => array(
				'type'              => 'array',
				'items'             => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
				'minItems'          => 1,
				'maxItems'          => 100,
				'uniqueItems'       => true,
				'sanitize_callback' => array( $this, 'sanitize_bibliographic_author_ids' ),
				'validate_callback' => array( $this, 'validate_bibliographic_author_ids' ),
				'description'       => __( 'Filter by relational bibliographic author IDs, not the owning submitter user ID.', 'free-library' ),
			),
			// Selectors the item read service consumes; each keeps its own
			// service-side sanitisation, so the schema only documents them.
			'orderby'                  => array(
				'type'              => 'string',
				'enum'              => array( 'date_created', 'title', 'author', 'menu_order', 'search_relevance', 'my_rating' ),
				'default'           => 'date_created',
				'sanitize_callback' => 'sanitize_key',
			),
			'order'                    => array(
				'type'              => 'string',
				'enum'              => array( 'asc', 'desc' ),
				'sanitize_callback' => 'sanitize_key',
			),
			'tags'                     => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'is_recommendation'        => array(
				'type'              => 'boolean',
				'sanitize_callback' => 'rest_sanitize_boolean',
			),
			'bp_group_id'              => array(
				'type'              => 'integer',
				'sanitize_callback' => 'absint',
			),
		);
	}

	/**
	 * The choice between one's own works, those of others that one may see, and everybody's (ADR-0226).
	 *
	 * @return array<string,mixed>
	 */
	private function whose_param_schema(): array {
		return array(
			'type'              => 'string',
			'enum'              => Free_Library_Own_Works::WHOSE,
			'sanitize_callback' => 'sanitize_key',
			'description'       => 'Where people have books of their own: mine, shared (with me by others), or everybody (what is private to nobody).',
		);
	}

	/**
	 * Normalize URL query values for the bounded bibliographic-author filter.
	 * Validation remains strict after this transport-level normalization.
	 *
	 * @param mixed $value Raw bibliographic-author query value.
	 * @return mixed
	 */
	public function sanitize_bibliographic_author_ids( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}

		return array_values(
			array_map(
				static function ( $author_id ) {
					if ( is_int( $author_id ) ) {
						return $author_id;
					}
					if ( is_string( $author_id ) && preg_match( '/^\\+?[0-9]+$/', trim( $author_id ) ) ) {
						return (int) $author_id;
					}
					return $author_id;
				},
				$value
			)
		);
	}

	/**
	 * Accept only 1..100 unique positive integer IDs.
	 *
	 * @param mixed $value Raw bibliographic-author query value.
	 * @param mixed $request Unused validation-callback compatibility argument.
	 * @param mixed $param Unused validation-callback compatibility argument.
	 * @return true|WP_Error
	 */
	public function validate_bibliographic_author_ids( $value, $request = null, $param = null ) {
		unset( $request, $param );
		if ( ! is_array( $value ) || count( $value ) < 1 || count( $value ) > 100 ) {
			return new WP_Error( 'rest_invalid_param', __( 'bibliographic_author_ids must contain 1 to 100 IDs.', 'free-library' ) );
		}

		$seen = array();
		foreach ( $value as $author_id ) {
			$is_integer       = is_int( $author_id );
			$is_query_integer = is_string( $author_id ) && 1 === preg_match( '/^[1-9][0-9]*$/D', $author_id );
			if ( ( ! $is_integer && ! $is_query_integer ) || (int) $author_id < 1 || isset( $seen[ (int) $author_id ] ) ) {
				return new WP_Error( 'rest_invalid_param', __( 'bibliographic_author_ids must contain unique positive integer IDs.', 'free-library' ) );
			}
			$seen[ (int) $author_id ] = true;
		}

		return true;
	}

	/**
	 * Return the current WordPress login state.
	 *
	 * @return bool
	 */
	public function check_logged_in() {
		return is_user_logged_in();
	}

	/**
	 * Check sharing authority against the matched URL identity.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return bool|WP_Error
	 */
	public function share_item_permissions_check( $request ) {
		$id = $this->item_sharing_route_target( $request );
		return is_wp_error( $id ) ? $id : is_user_logged_in() && free_library_user_can_share_item( $id );
	}

	/**
	 * Read the current principal's shared catalogue items.
	 *
	 * @param WP_REST_Request $request Current WordPress REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_shared_with_me( $request ) {
		$hierarchy = $this->requested_hierarchy( $request );
		if ( is_wp_error( $hierarchy ) ) {
			return $hierarchy;
		}
		global $wpdb;
		$db_manager          = Free_Library_Database::instance();
		$shared_access_table = $db_manager->get_table_name( 'shared_access' );
		$current_user_id     = get_current_user_id();

		$item_ids = $wpdb->get_col(
			$wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is fixed by Free_Library_Database; current_user_id remains a prepared value.
				"SELECT entity_id FROM {$shared_access_table} WHERE entity_type = 'item' AND user_id = %d",
				$current_user_id
			)
		);

		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'db_error', __( 'Shared items could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
		}

		$with_shelves = Free_Library_Own_Works::on_lent_shelves( $current_user_id );
		if ( null === $with_shelves ) {
			return new WP_Error( 'db_error', __( 'Shared items could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
		}
		$item_ids = array_values( array_unique( array_merge( array_map( 'intval', $item_ids ), $with_shelves ) ) );

		if ( empty( $item_ids ) ) {
			return new WP_REST_Response( array(), 200 );
		}

		$request->set_param( 'include', array_map( 'intval', $item_ids ) );
		// Ensure we bypass standard public filtering but still respect these specific IDs.
		return $this->get_items( $request );
	}

	/**
	 * Read access details for the matched URL identity.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_item_sharing( $request ) {
		$id = $this->item_sharing_route_target( $request );
		return is_wp_error( $id ) ? $id : $this->get_sharing_info( $id );
	}

	/**
	 * Admit explicit named grants and native boolean secret-link actions.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function share_item( $request ) {
		$intent = Free_Library_Sharing_Input::share(
			array_intersect_key(
				$request->get_params(),
				array(
					'user_ids'     => true,
					'create_token' => true,
					'rotate_token' => true,
					'revoke_token' => true,
				)
			),
			'item'
		);
		if ( is_wp_error( $intent ) ) {
			return $intent;
		}
		if ( array() === $intent['user_ids'] && 'none' === $intent['token_action'] ) {
			return $this->get_item_sharing( $request );
		}
		return $this->mutate_item_sharing( $request, $intent );
	}

	/**
	 * Remove only an explicitly selected item invitation scope.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function unshare_item( $request ) {
		$intent = Free_Library_Sharing_Removal_Input::normalize(
			array_intersect_key(
				$request->get_params(),
				array(
					'user_id'   => true,
					'all_users' => true,
				)
			),
			'item'
		);
		return is_wp_error( $intent ) ? $intent : $this->mutate_item_sharing( $request, $intent );
	}

	/**
	 * Keep matched identity independent of body/query sharing intent.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return int|WP_Error
	 */
	private function item_sharing_route_target( $request ) {
		$raw = $request->get_url_params()['id'] ?? null;
		$id  = is_int( $raw ) || is_string( $raw ) ? filter_var( $raw, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) ) : false;
		return false === $id ? new WP_Error( 'bad_request', __( 'Invalid item ID.', 'free-library' ), array( 'status' => 400 ) ) : $id;
	}

	/**
	 * Compose checked persistence with existing cache and response acknowledgement.
	 *
	 * @param WP_REST_Request     $request Current request.
	 * @param array<string,mixed> $intent Normalized finite sharing intent.
	 * @return WP_REST_Response|WP_Error
	 */
	private function mutate_item_sharing( $request, array $intent ): WP_REST_Response|WP_Error {
		$id = $this->item_sharing_route_target( $request );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$actor_id = get_current_user_id();
		try {
			$result = Free_Library_Sharing_Service::mutate( 'item', $id, $intent, $actor_id );
		} catch ( Throwable $error ) {
			return $this->item_sharing_unverified_error();
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$token_changed = $this->item_sharing_receipt_token_changed( $result, $id );
		if (
			null === $token_changed
			|| $actor_id <= 0
			|| get_current_user_id() !== $actor_id
		) {
			return $this->item_sharing_unverified_error();
		}
		if ( $token_changed ) {
			try {
				$cache_completed = Free_Library_Public_Cache_Completion::complete();
			} catch ( Throwable $error ) {
				$cache_completed = false;
			}
			if ( true !== $cache_completed ) {
				return new WP_Error( 'db_error', __( 'The item sharing could not be updated.', 'free-library' ), array( 'status' => 500 ) );
			}
		}
		if ( get_current_user_id() !== $actor_id ) {
			return $this->item_sharing_unverified_error();
		}
		$response = $this->get_sharing_info( $id );
		return get_current_user_id() === $actor_id ? $response : $this->item_sharing_unverified_error();
	}

	/**
	 * Admit the owner's exact item receipt before scheduling a follow-up effect.
	 *
	 * @param mixed $result Owner reply.
	 * @param int   $id Matched target.
	 * @return bool|null Changed token, or null for an unverified reply.
	 */
	private function item_sharing_receipt_token_changed( mixed $result, int $id ): ?bool {
		return is_array( $result )
			&& array_keys( $result ) === array( 'id', 'token_changed' )
			&& $result['id'] === $id
			&& is_bool( $result['token_changed'] )
			? $result['token_changed']
			: null;
	}

	/** Return no identity or durability claim for an unverified owner reply. */
	private function item_sharing_unverified_error(): WP_Error {
		return new WP_Error(
			'db_error',
			__( 'The item sharing could not be updated.', 'free-library' ),
			array(
				'status'              => 500,
				'transaction_outcome' => 'unverified',
			)
		);
	}

	/**
	 * Admit the existing sharing response without treating failed reads as absence.
	 *
	 * @param int $item_id Current item identity.
	 * @return WP_REST_Response|WP_Error Complete sharing details or finite failure.
	 */
	private function get_sharing_info( int $item_id ): WP_REST_Response|WP_Error {
		global $wpdb;
		try {
			$actor_id            = get_current_user_id();
			$db_manager          = Free_Library_Database::instance();
			$shared_access_table = $db_manager->get_table_name( 'shared_access' );
			$items_table         = $db_manager->get_table_name( 'items' );
			if ( ! is_string( $shared_access_table ) || '' === $shared_access_table || ! is_string( $items_table ) || '' === $items_table ) {
				return $this->sharing_read_error();
			}

			$item = $wpdb->get_row(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is fixed by Free_Library_Database; item_id remains a prepared value.
					"SELECT visibility, sharing_token, content_revision FROM {$items_table} WHERE id = %d",
					$item_id
				)
			);
			if ( ! $this->sharing_read_is_clean() ) {
				return $this->sharing_read_error();
			}
			if ( null === $item ) {
				return new WP_Error( 'not_found', __( 'Item not found', 'free-library' ), array( 'status' => 404 ) );
			}
			if (
				! $item instanceof stdClass
				|| ! is_string( $item->visibility ?? null )
				|| ! property_exists( $item, 'sharing_token' )
				|| ( null !== $item->sharing_token && ! is_string( $item->sharing_token ) )
				|| ! property_exists( $item, 'content_revision' )
			) {
				return $this->sharing_read_error();
			}
			$raw_content_revision = $item->content_revision;
			$content_revision     = is_int( $raw_content_revision )
				? $raw_content_revision
				: ( is_string( $raw_content_revision ) && 1 === preg_match( '/^[1-9][0-9]*$/D', $raw_content_revision ) ? (int) $raw_content_revision : 0 );
			if ( $content_revision < 1 ) {
				return $this->sharing_read_error();
			}
			$authority = $this->item_sharing_read_authority( $item_id, $actor_id );
			if ( is_wp_error( $authority ) ) {
				return $authority;
			}

			$shared_users = $wpdb->get_results(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is fixed by Free_Library_Database; item_id remains a prepared value.
					"SELECT user_id FROM {$shared_access_table} WHERE entity_type = 'item' AND entity_id = %d",
					$item_id
				)
			);
			if ( ! $this->sharing_read_is_clean() || ! is_array( $shared_users ) || ! array_is_list( $shared_users ) ) {
				return $this->sharing_read_error();
			}

			$users_data = array();
			foreach ( $shared_users as $row ) {
				if ( ! $row instanceof stdClass ) {
					return $this->sharing_read_error();
				}
				$user_id = $this->sharing_recipient_id( $row->user_id ?? null );
				if ( null === $user_id ) {
					return $this->sharing_read_error();
				}
				$user_data = $this->sharing_recipient_data( get_userdata( $user_id ), $user_id );
				if ( is_wp_error( $user_data ) ) {
					return $user_data;
				}
				if ( null !== $user_data ) {
					$users_data[] = $user_data;
				}
			}

			$authority = $this->item_sharing_read_authority( $item_id, $actor_id );
			if ( is_wp_error( $authority ) ) {
				return $authority;
			}
			$can_issue_secret_link = free_library_user_can_issue_item_secret_link( $item_id, $actor_id );
			if ( ! $this->sharing_read_is_clean() || get_current_user_id() !== $actor_id ) {
				return $this->sharing_read_error();
			}
			return new WP_REST_Response(
				array(
					'visibility'            => $item->visibility,
					'sharing_token'         => $item->sharing_token,
					'shared_users'          => Free_Library_Share_Notification_Store::with_notices( $users_data, 'item', $item_id ),
					'content_revision'      => $content_revision,
					'can_issue_secret_link' => $can_issue_secret_link,
				),
				200
			);
		} catch ( Throwable $error ) {
			return $this->sharing_read_error();
		}
	}

	/**
	 * Reprove the same current principal and existing sharing policy for reads.
	 *
	 * @param int $item_id Target identity.
	 * @param int $actor_id Captured current principal.
	 * @return true|WP_Error
	 */
	private function item_sharing_read_authority( int $item_id, int $actor_id ): true|WP_Error {
		if ( ! $this->sharing_read_is_clean() ) {
			return $this->sharing_read_error();
		}
		if ( $actor_id <= 0 || get_current_user_id() !== $actor_id || ! is_user_logged_in() ) {
			return new WP_Error( 'forbidden', __( 'You do not have permission to share this item.', 'free-library' ), array( 'status' => 403 ) );
		}
		$allowed = free_library_user_can_share_item( $item_id, $actor_id );
		if ( ! $this->sharing_read_is_clean() ) {
			return $this->sharing_read_error();
		}
		return true === $allowed && get_current_user_id() === $actor_id
			? true
			: new WP_Error( 'forbidden', __( 'You do not have permission to share this item.', 'free-library' ), array( 'status' => 403 ) );
	}

	/**
	 * Admit a native or canonical stored recipient ID without overflow or coercion.
	 *
	 * @param mixed $value Stored or provider-supplied identity.
	 * @return positive-int|null Admitted identity or unavailable input.
	 */
	private function sharing_recipient_id( mixed $value ): ?int {
		if ( is_int( $value ) ) {
			return $value > 0 ? $value : null;
		}
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[1-9][0-9]*$/D', $value ) ) {
			return null;
		}
		$id = filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
		return is_int( $id ) ? $id : null;
	}

	/**
	 * Project a present recipient while preserving deleted-user and avatar absence.
	 *
	 * @param mixed $user Raw WordPress user-provider result.
	 * @param int   $expected_id Exact invitation recipient.
	 * @return array{id:positive-int,name:string,avatar:string|false}|WP_Error|null Admitted details, deleted user, or failure.
	 */
	private function sharing_recipient_data( mixed $user, int $expected_id ): array|WP_Error|null {
		if ( ! $this->sharing_read_is_clean() || ( false !== $user && ! is_object( $user ) ) ) {
			return $this->sharing_read_error();
		}
		if ( false === $user ) {
			return null;
		}
		$id   = $this->sharing_recipient_id( $user->ID ?? null );
		$name = $user->display_name ?? null;
		if ( null === $id || $expected_id !== $id || ! is_string( $name ) ) {
			return $this->sharing_read_error();
		}
		/**
		 * Avatar filters may violate the declared return type.
		 *
		 * @var mixed $avatar
		 */
		$avatar = get_avatar_url( $id );
		if ( ! $this->sharing_read_is_clean() || ( false !== $avatar && ! is_string( $avatar ) ) ) {
			return $this->sharing_read_error();
		}
		return array(
			'id'     => $id,
			'name'   => $name,
			'avatar' => $avatar,
		);
	}

	/**
	 * Observe the fresh diagnostic after each native read.
	 *
	 * @return bool Whether the driver reports its known healthy diagnostic.
	 * @phpstan-impure
	 */
	private function sharing_read_is_clean(): bool {
		global $wpdb;
		return '' === $wpdb->last_error;
	}

	/** Return the existing finite read failure without driver or partial data. */
	private function sharing_read_error(): WP_Error {
		return new WP_Error( 'db_error', __( 'The item sharing could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
	}
}
