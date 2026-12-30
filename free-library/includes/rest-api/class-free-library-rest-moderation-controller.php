<?php
/**
 * Library moderation REST operations.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-own-works.php';

if ( ! class_exists( 'Free_Library_Item_Activity_Adapter' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-item-activity-adapter.php';
}

/**
 * Own the Library moderation REST boundary.
 */
class Free_Library_REST_Moderation_Controller {
	/**
	 * REST namespace supplied by the shared controller.
	 *
	 * @var string
	 */
	protected $namespace;
	/**
	 * Resource route prefix.
	 *
	 * @var string
	 */
	protected $rest_base = 'moderation';

	/**
	 * Bind the shared REST namespace.
	 */
	public function __construct() {
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();
	}

	/**
	 * Register routes and their existing admission callbacks.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/submissions/(?P<id>[\d]+)/approve',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'approve_submission' ),
					'permission_callback' => array( $this, 'check_editor_admin_caps' ),
					'args'                => array(
						'id' => array(
							'description' => __( 'Unique identifier for the item.', 'free-library' ),
							'type'        => 'integer',
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/submissions/(?P<id>[\d]+)/reject',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'reject_submission' ),
					'permission_callback' => array( $this, 'check_editor_admin_caps' ),
					'args'                => array(
						'id' => array(
							'description' => __( 'Unique identifier for the item.', 'free-library' ),
							'type'        => 'integer',
						),
					),
				),
			)
		);
	}

	/**
	 * Approve a pending submission for an authorized editor.
	 *
	 * @param WP_REST_Request $request Request and submission identity.
	 * @return WP_REST_Response|WP_Error
	 */
	public function approve_submission( $request ) {
		if ( ! $this->check_editor_admin_caps() ) {
			return new WP_Error( 'rest_forbidden', __( 'You are not allowed to moderate Library submissions.', 'free-library' ), array( 'status' => 403 ) );
		}

		$item_id = (int) $request['id'];
		$result  = $this->moderate_submission( $item_id, 'approve' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return new WP_REST_Response( array( 'message' => __( 'Submission approved and published.', 'free-library' ) ), 200 );
	}

	/**
	 * Reject a pending submission for an authorized editor.
	 *
	 * @param WP_REST_Request $request Request and submission identity.
	 * @return WP_REST_Response|WP_Error
	 */
	public function reject_submission( $request ) {
		if ( ! $this->check_editor_admin_caps() ) {
			return new WP_Error( 'rest_forbidden', __( 'You are not allowed to moderate Library submissions.', 'free-library' ), array( 'status' => 403 ) );
		}

		$item_id = (int) $request['id'];
		$result  = $this->moderate_submission( $item_id, 'reject' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return new WP_REST_Response( array( 'message' => __( 'Submission rejected and moved to trash.', 'free-library' ) ), 200 );
	}

	/**
	 * Apply the existing conditional pending-state transition.
	 *
	 * @param int    $item_id Requested item identity.
	 * @param string $action Fixed approve or reject action.
	 * @return true|WP_Error
	 */
	private function moderate_submission( $item_id, $action ) {
		global $wpdb;

		$db_manager  = Free_Library_Database::instance();
		$items_table = $db_manager->get_table_name( 'items' );

		$item = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $items_table, $item_id ) );
		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'db_error', __( 'Could not load the Library item.', 'free-library' ), array( 'status' => 500 ) );
		}

		if ( ! $item || 'pending' !== $item->status || Free_Library_Own_Works::is_anothers( $item ) ) {
			return new WP_Error( 'invalid_item', __( 'Invalid item or item not pending.', 'free-library' ), array( 'status' => 400 ) );
		}

		$writable = free_library_assert_item_library_writable( $item );
		if ( is_wp_error( $writable ) ) {
			return $writable;
		}

		$new_status = ( 'approve' === $action ) ? 'publish' : 'trash';

		$result = $wpdb->update(
			$items_table,
			array(
				'status'        => $new_status,
				'date_modified' => current_time( 'mysql' ),
			),
			array(
				'id'     => $item_id,
				'status' => 'pending',
			),
			array( '%s', '%s' ),
			array( '%d', '%s' )
		);

		if ( false === $result ) {
			return new WP_Error( 'db_error', __( 'Could not update submission status.', 'free-library' ), array( 'status' => 500 ) );
		}
		if ( 0 === $result ) {
			return new WP_Error( 'moderation_transition_conflict', __( 'The submission status changed before it could be moderated.', 'free-library' ), array( 'status' => 409 ) );
		}

		free_library_bump_public_cache_version();

		// BuddyPress persists the activity action separately from the card
		// body. Reuse the strict public-activity policy here so a members-only
		// title cannot be written into the site-wide stream and merely hidden
		// later by the render-time card check. The selected row still carries
		// its pre-transition status, so evaluate an explicit post-transition
		// snapshot.
		$activity_item         = clone $item;
		$activity_item->status = $new_status;
		if (
			$activity_item->post_to_activity
			&& free_library_item_allows_public_activity( $activity_item )
			&& function_exists( 'bp_activity_add' )
			&& function_exists( 'bp_core_get_userlink' )
		) {
			$activity_id = $this->add_buddypress_activity( $activity_item );
			if ( $activity_id && ! is_wp_error( $activity_id ) ) {
				$marker_write = $wpdb->update( $items_table, array( 'post_to_activity' => 0 ), array( 'id' => $item_id ), array( '%d' ), array( '%d' ) );
				if ( ! is_int( $marker_write ) || $marker_write < 0 || $marker_write > 1 || '' !== (string) $wpdb->last_error ) {
					// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- A failed legacy marker write is recorded without retry or provider detail; the published item stands.
					error_log( 'Free Library public activity follow-up deferred.' );
				}
			}
		}

		return true;
	}

	/**
	 * Publish the existing policy-gated moderation activity.
	 *
	 * @param mixed $item Candidate post-transition presentation snapshot.
	 * @return mixed Raw provider result, or false when the attempt cannot complete.
	 */
	private function add_buddypress_activity( $item ) {
		try {
			if ( ! function_exists( 'bp_activity_add' ) || ! function_exists( 'bp_core_get_userlink' ) || ! $item ) {
				return false;
			}

			global $wpdb;
			$db_manager  = Free_Library_Database::instance();
			$terms_table = $db_manager->get_table_name( 'terms' );
			$rel_table   = $db_manager->get_table_name( 'term_relationships' );

			$user_id   = $item->author_id;
			$item_url  = free_library_get_item_permalink( $item->id );
			$user_link = Free_Library_Item_Activity_Adapter::get_moderation_activity_actor_link( $user_id );

			// Fetch the human-readable Type name (e.g., "Book", "Video").
			$type_name = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT t.name FROM %i t JOIN %i r ON t.term_id = r.term_id WHERE r.item_id = %d AND t.taxonomy = 'type' LIMIT 1",
					$terms_table,
					$rel_table,
					$item->id
				)
			);

			$type_display = $type_name ? strtolower( $type_name ) : __( 'resource', 'free-library' );

			if ( ! empty( $item->is_recommendation ) ) {
				/* translators: 1: Publishing user link, 2: Library resource type. */
				$action_text = sprintf( __( '%1$s published a new %2$s recommendation', 'free-library' ), $user_link, $type_display );
			} else {
				/* translators: 1: Publishing user link, 2: Library resource type. */
				$action_text = sprintf( __( '%1$s published a new %2$s', 'free-library' ), $user_link, $type_display );
			}

			$content = '[free-library-activity-card item_id="' . intval( $item->id ) . '"]';

			return Free_Library_Item_Activity_Adapter::publish_moderation_activity(
				array(
					'user_id'           => $user_id,
					'component'         => FREE_LIBRARY_PREFIX,
					'type'              => 'new_library_item',
					'action'            => $action_text,
					'content'           => $content,
					'primary_link'      => $item_url,
					'item_id'           => $item->id,
					'secondary_item_id' => false,
				)
			);
		} catch ( Throwable $error ) {
			return false;
		}
	}

	/**
	 * Check current WordPress editorial authority.
	 *
	 * @return bool
	 */
	public function check_editor_admin_caps() {
		return free_library_is_editor_or_admin();
	}
}
