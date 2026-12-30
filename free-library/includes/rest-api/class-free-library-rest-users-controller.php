<?php
/**
 * Profile reads, settings, explicit bookmark state and a person's own ratings.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-own-works.php';

if ( ! class_exists( 'Free_Library_Sharing_Token' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-sharing-token.php';
}
if ( ! class_exists( 'Free_Library_Ratings', false ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-ratings.php';
}

/** Current-principal writes and privacy-filtered profile reads. */
class Free_Library_REST_Users_Controller {
	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	protected $namespace;
	/**
	 * Resource base.
	 *
	 * @var string
	 */
	protected $rest_base = 'users';

	/** Resolve the existing REST namespace. */
	public function __construct() {
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();
	}

	/** Register the finite profile/settings/bookmark routes. */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)/bookmarks',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_user_bookmarks' ),
					'permission_callback' => '__return_true', // The callback proves profile and item visibility.
					'args'                => array(
						'id' => array(
							'description' => __( 'Unique identifier for the user.', 'free-library' ),
							'type'        => 'integer',
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/me/bookmarks/(?P<item_id>[\d]+)',
			array(
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'set_bookmark' ),
					'permission_callback' => array( $this, 'check_logged_in' ),
					'args'                => array(
						'item_id'       => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'is_bookmarked' => array(
							'required'          => true,
							'validate_callback' => static function ( $value ) {
								return is_bool( $value );
							},
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/me/ratings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_ratings' ),
					'permission_callback' => array( $this, 'check_logged_in' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/me/ratings/(?P<item_id>[\d]+)',
			array(
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'set_rating' ),
					'permission_callback' => array( $this, 'check_logged_in' ),
					'args'                => array(
						'item_id' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'stars'   => array(
							'description' => __( 'One to five, or 0 to take the rating away.', 'free-library' ),
							'required'    => true,
							'type'        => 'integer',
							'minimum'     => 0,
							'maximum'     => Free_Library_Ratings::MOST,
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/me/settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => array( $this, 'check_logged_in' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'update_settings' ),
					'permission_callback' => array( $this, 'check_logged_in' ),
				),
			)
		);

	}

	/**
	 * Return the accessible bookmark list for one user when profile visibility admits.
	 *
	 * @param WP_REST_Request $request Request containing the target user ID and optional profile token.
	 * @return WP_REST_Response|WP_Error Bookmark data or a user/catalogue error.
	 */
	public function get_user_bookmarks( $request ) {
		$user_id         = (int) $request['id'];
		$current_user_id = get_current_user_id();
		$share_token     = free_library_get_request_share_token( $request );

		if ( ! get_userdata( $user_id ) ) {
			return new WP_Error( 'rest_user_not_found', __( 'Invalid user ID.', 'free-library' ), array( 'status' => 404 ) );
		}

		$profile = $this->read_profile( $user_id );
		if ( is_wp_error( $profile ) ) {
			return $profile;
		}
		$visibility    = $profile['profile_visibility'];
		$profile_token = $profile['profile_sharing_token'];

		if ( 'private' === $visibility && $user_id !== $current_user_id && ( Free_Library_Own_Works::are_kept() || ! free_library_is_editor_or_admin() ) ) {
			if ( '' === $share_token || '' === $profile_token || ! hash_equals( $profile_token, $share_token ) ) {
				return new WP_Error( 'rest_forbidden', __( 'This library profile is private.', 'free-library' ), array( 'status' => 403 ) );
			}
		}

		$bookmark_ids = Free_Library_Bookmark_Service::read_ids( $user_id );
		if ( is_wp_error( $bookmark_ids ) ) {
			return $bookmark_ids;
		}
		$bookmarks = $this->get_accessible_bookmark_ids( $bookmark_ids );
		if ( is_wp_error( $bookmarks ) ) {
			return $bookmarks;
		}

		return new WP_REST_Response( $bookmarks, 200 );
	}

	/**
	 * Persist an explicit current-user bookmark state, never a toggle.
	 *
	 * @param WP_REST_Request $request Item identity and exact boolean state.
	 * @return WP_REST_Response|WP_Error Checked state or a finite failure.
	 */
	public function set_bookmark( $request ) {
		$user_id = get_current_user_id();
		if ( ! is_user_logged_in() || $user_id <= 0 ) {
			return new WP_Error( 'rest_forbidden', __( 'Authentication required.', 'free-library' ), array( 'status' => 403 ) );
		}
		$raw_item_id   = $request->get_url_params()['item_id'] ?? null;
		$item_id       = is_int( $raw_item_id ) || is_string( $raw_item_id )
			? filter_var( $raw_item_id, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) )
			: false;
		$is_bookmarked = $request->get_param( 'is_bookmarked' );
		if ( false === $item_id || ! is_bool( $is_bookmarked ) ) {
			return new WP_Error( 'bad_request', __( 'Invalid bookmark request.', 'free-library' ), array( 'status' => 400 ) );
		}

		if ( $is_bookmarked ) {
			$seen = $this->check_item_seen( $item_id, $request );
			if ( is_wp_error( $seen ) ) {
				return $seen;
			}
		}

		$saved = Free_Library_Bookmark_Service::set_state( $user_id, $item_id, $is_bookmarked );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		return new WP_REST_Response(
			array(
				'item_id'       => $item_id,
				'is_bookmarked' => $is_bookmarked,
			),
			200
		);
	}

	/**
	 * Whether the current person sees this work, and so may keep it or rate it.
	 *
	 * @param int             $item_id Work.
	 * @param WP_REST_Request $request Request that may carry a sharing token.
	 * @return true|WP_Error
	 */
	private function check_item_seen( int $item_id, $request ): true|WP_Error {
		$item = $this->get_bookmark_item( $item_id );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		$share_token = free_library_get_request_share_token( $request );
		if (
			! $item
			|| ( 'publish' !== (string) $item->status && ! free_library_user_can_edit_item( $item ) )
			|| ! function_exists( 'free_library_can_user_access_item' )
			|| ! class_exists( 'Free_Library_Policy_Service', false )
			|| empty( Free_Library_Policy_Service::decide_item_metadata_view( $item, $share_token )['allowed'] )
		) {
			return new WP_Error( 'rest_not_found', __( 'Library item not found.', 'free-library' ), array( 'status' => 404 ) );
		}
		return true;
	}

	/**
	 * What the current person has rated. Nobody else can ask for it.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_ratings(): WP_REST_Response|WP_Error {
		if ( ! Free_Library_Ratings::are_used() ) {
			return $this->ratings_off();
		}
		// An object also when it is empty or its numbers run from 0.
		return new WP_REST_Response( array( 'ratings' => (object) Free_Library_Ratings::of( get_current_user_id() ) ), 200 );
	}

	/**
	 * Keep the current person's stars for a work.
	 *
	 * @param WP_REST_Request $request Work and stars.
	 * @return WP_REST_Response|WP_Error
	 */
	public function set_rating( $request ): WP_REST_Response|WP_Error {
		if ( ! Free_Library_Ratings::are_used() ) {
			return $this->ratings_off();
		}
		$item_id = (int) ( $request->get_url_params()['item_id'] ?? 0 );
		$stars   = (int) $request->get_param( 'stars' );
		// Taking one's stars away stays possible for a work one no longer sees.
		if ( $stars > 0 ) {
			$seen = $this->check_item_seen( $item_id, $request );
			if ( is_wp_error( $seen ) ) {
				return $seen;
			}
		}
		if ( ! Free_Library_Ratings::set( get_current_user_id(), $item_id, $stars ) ) {
			return new WP_Error( 'rating_not_saved', __( 'The rating could not be saved. Please try again.', 'free-library' ), array( 'status' => 500 ) );
		}
		return new WP_REST_Response(
			array(
				'item_id' => $item_id,
				'stars'   => $stars,
			),
			200
		);
	}

	/** The answer where nobody can rate anything. */
	private function ratings_off(): WP_Error {
		return new WP_Error( 'ratings_off', __( 'Personal ratings are switched off in this library.', 'free-library' ), array( 'status' => 409 ) );
	}

	/**
	 * Read current-user settings without assuming failed metadata is public.
	 *
	 * @param WP_REST_Request $request Unused route request.
	 * @return WP_REST_Response|WP_Error Current settings or a neutral failure.
	 */
	public function get_settings( $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- WordPress route callback signature.
		$user_id = get_current_user_id();
		$profile = $this->read_profile( $user_id );
		if ( is_wp_error( $profile ) ) {
			return $profile;
		}
		// The field stays for its readers; a secret link is never read with the settings.
		$profile['profile_sharing_token'] = '';
		return new WP_REST_Response( $profile, 200 );
	}

	/**
	 * Update the established privacy settings fields.
	 *
	 * @param WP_REST_Request $request Existing settings payload.
	 * @return WP_REST_Response|WP_Error Settings or a finite failure.
	 */
	public function update_settings( $request ) {
		$user_id = get_current_user_id();
		$params  = $request->get_params();

		if ( isset( $params['profile_visibility'] ) ) {
			$visibility = sanitize_key( $params['profile_visibility'] );
			if ( ! in_array( $visibility, array( 'public', 'private' ), true ) ) {
				return new WP_Error( 'bad_request', __( 'Invalid profile visibility.', 'free-library' ), array( 'status' => 400 ) );
			}
			update_user_meta( $user_id, '_free_library_profile_visibility', $visibility );
			if ( 'public' === $visibility ) {
				delete_user_meta( $user_id, '_free_library_profile_sharing_token' );
			}
		}

		return $this->get_settings( $request );
	}

	/**
	 * Check whether WordPress has an authenticated principal.
	 *
	 * @return bool
	 */
	public function check_logged_in(): bool {
		return is_user_logged_in();
	}

	/**
	 * Read exactly the profile boundary, bypassing potentially empty stale caches.
	 *
	 * @param int $user_id Profile principal.
	 * @return array{profile_visibility: string, profile_sharing_token: string}|WP_Error
	 */
	private function read_profile( int $user_id ): array|WP_Error {
		global $wpdb;
		try {
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A bounded uncached privacy decision must distinguish absent metadata from failed reads.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT meta_key, meta_value FROM %i WHERE user_id = %d AND meta_key IN (%s, %s) ORDER BY umeta_id ASC LIMIT 3', $wpdb->usermeta, $user_id, '_free_library_profile_visibility', '_free_library_profile_sharing_token' ), ARRAY_A );
			if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) || count( $rows ) > 2 ) {
				return $this->profile_unavailable();
			}
		} catch ( Throwable $error ) {
			return $this->profile_unavailable();
		}
		$values = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['meta_key'], $row['meta_value'] ) || ! is_string( $row['meta_key'] ) || ! is_string( $row['meta_value'] ) || ! in_array( $row['meta_key'], array( '_free_library_profile_visibility', '_free_library_profile_sharing_token' ), true ) || isset( $values[ $row['meta_key'] ] ) ) {
				return $this->profile_unavailable();
			}
			$values[ $row['meta_key'] ] = $row['meta_value'];
		}
		$visibility = $values['_free_library_profile_visibility'] ?? '';
		$token      = $values['_free_library_profile_sharing_token'] ?? '';
		if ( ! in_array( $visibility, array( '', 'public', 'private' ), true ) || is_serialized( $token ) ) {
			return $this->profile_unavailable();
		}
		return array(
			// Only an explicit stored choice makes the list public; absent state is private.
			'profile_visibility'    => '' === $visibility ? 'private' : $visibility,
			'profile_sharing_token' => $token,
		);
	}

	/**
	 * Return neutral unavailable profile state.
	 *
	 * @return WP_Error
	 */
	private function profile_unavailable(): WP_Error {
		return new WP_Error( 'profile_unavailable', __( 'The library profile is temporarily unavailable.', 'free-library' ), array( 'status' => 503 ) );
	}

	/**
	 * Read and authorize bookmark candidates in bounded batches.
	 *
	 * @param int[] $bookmark_ids Normalized item IDs in profile order.
	 * @return int[]|WP_Error Accessible item IDs or a generic catalogue error.
	 */
	private function get_accessible_bookmark_ids( $bookmark_ids ) {
		if ( empty( $bookmark_ids ) || ! function_exists( 'free_library_can_user_access_item' ) ) {
			return array();
		}

		global $wpdb;
		$items_table = Free_Library_Database::instance()->get_table_name( 'items' );
		$items_by_id = array();

		foreach ( array_chunk( $bookmark_ids, 200 ) as $chunk ) {
			try {
				$wpdb->last_error = '';
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Current requester discovery is intentionally not persisted or shared through a cache.
				$rows = $wpdb->get_results(
					// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Generated integer placeholders match the bounded prepared chunk; table and all values are prepared.
					$wpdb->prepare( 'SELECT * FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $chunk ), '%d' ) ) . ')', $items_table, ...$chunk )
				);
			} catch ( Throwable $error ) {
				$rows = null;
			}
			if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
				return new WP_Error(
					'catalogue_unavailable',
					__( 'The catalogue is temporarily unavailable.', 'free-library' ),
					array( 'status' => 503 )
				);
			}

			foreach ( $rows as $item ) {
				$items_by_id[ (int) $item->id ] = $item;
			}
		}

		$accessible = array();
		foreach ( $bookmark_ids as $bookmark_id ) {
			$item = $items_by_id[ $bookmark_id ] ?? null;
			if ( $item && ! empty( Free_Library_Policy_Service::decide_item_discover( $item )['allowed'] ) ) {
				$accessible[] = $bookmark_id;
			}
		}

		return $accessible;
	}

	/**
	 * Fetch one add candidate without confusing a failed read with absence.
	 *
	 * @param int $item_id Candidate item identity.
	 * @return object|null|WP_Error Item, valid absence, or catalogue failure.
	 */
	private function get_bookmark_item( $item_id ) {
		global $wpdb;
		$items_table = Free_Library_Database::instance()->get_table_name( 'items' );

		try {
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Addition requires a current uncached item authorization candidate.
			$item = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $items_table, $item_id ) );
			if ( empty( $wpdb->last_error ) && ( null === $item || is_object( $item ) ) ) {
				return $item;
			}
		} catch ( Throwable $error ) {
			return new WP_Error( 'catalogue_unavailable', __( 'The catalogue is temporarily unavailable.', 'free-library' ), array( 'status' => 503 ) );
		}
		return new WP_Error( 'catalogue_unavailable', __( 'The catalogue is temporarily unavailable.', 'free-library' ), array( 'status' => 503 ) );
	}
}
