<?php
/**
 * Optional BuddyPress hooks and Library presentation integration.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

// The profile mount prints the shared boot skeleton.
require_once __DIR__ . '/free-library-public-fallback.php';

/** Keep optional host presentation and trusted post-deletion callbacks together. */
class Free_Library_BP_Integration {

	/**
	 * Request-local integration instance.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Return the request-local integration instance.
	 *
	 * @return self Current integration.
	 */
	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/** Register the existing optional-host callbacks in their established order. */
	private function __construct() {
		add_action( 'bp_setup_nav', array( $this, 'setup_profile_nav' ), 100 );

		// Register the existing activity and notification integrations.
		add_action( 'bp_init', array( $this, 'register_buddypress_action' ) );
		add_action( 'bp_init', array( $this, 'register_notifications_handler' ) );
		add_filter( 'bp_get_activity_content_body', array( $this, 'render_library_activity_content' ) );
		add_action( 'groups_delete_group', array( $this, 'on_group_deletion' ) );
	}

	/**
	 * Consume the checked cleanup result at the WordPress action boundary.
	 *
	 * @param mixed $group_id Deleted group identity before existing coercion.
	 * @return void
	 */
	public function on_group_deletion( $group_id ): void {
		$this->handle_group_deletion( $group_id );
	}

	/**
	 * Finish only the already-authorized BuddyPress group-deletion cleanup.
	 *
	 * @param int $group_id Deleted group identity.
	 * @return array|WP_Error|null Checked cleanup result for operational callers.
	 * @phpstan-return array{group_id:int,collection_ids:int[],removed_collections:int,removed_relationships:int,removed_grants:int}|WP_Error|null
	 */
	public function handle_group_deletion( $group_id ) {
		$group_id = (int) $group_id;
		if ( $group_id <= 0 ) {
			return null;
		}
		$result = Free_Library_Group_Collection_Cleanup::remove( $group_id );
		if ( ! is_wp_error( $result ) && $result['removed_collections'] > 0 && ! Free_Library_Public_Cache_Completion::complete() ) {
			$result = new WP_Error(
				'group_collection_cleanup_committed_cache_failed',
				__( 'Group collections were removed, but the catalogue refresh is incomplete.', 'free-library' ),
				array(
					'status'            => 500,
					'cleanup_committed' => true,
				)
			);
		}
		if ( is_wp_error( $result ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- The post-deletion action cannot return an operational failure to BuddyPress; log a fixed message without identity, content or diagnostics.
			error_log( 'Free Library could not complete group collection cleanup.' );
		}
		return $result;
	}

	/**
	 * Register Library navigation on the displayed user's profile.
	 *
	 * @return void
	 */
	public function setup_profile_nav() {
		if ( ! bp_is_user() ) {
			return;
		}

		bp_core_new_nav_item(
			array(
				'name'                => __( 'Library', 'free-library' ),
				'slug'                => 'library',
				'position'            => 80,
				'screen_function'     => array( $this, 'screen_library_content' ),
				'default_subnav_slug' => 'my-library',
			)
		);
	}

	/**
	 * Bind the Library content callback to the current BuddyPress template.
	 *
	 * @return void
	 */
	public function screen_library_content() {
		add_action( 'bp_template_content', array( $this, 'get_library_content' ) );
		bp_core_load_template( apply_filters( 'bp_core_template_plugin', 'members/single/plugins' ) );
	}

	/**
	 * Emit the existing app mount with its displayed-user route.
	 *
	 * @return void
	 */
	public function get_library_content() {
		$user_id             = bp_displayed_user_id();
		$profile_library_url = bp_displayed_user_url( array( 'single_item_component' => 'library' ) );
		$router_base         = wp_parse_url( $profile_library_url, PHP_URL_PATH );
		$router_base         = is_string( $router_base ) && '' !== $router_base ? $router_base : '/';

		Free_Library::instance()->enqueue_app_assets();
		free_library_enqueue_mediaelement_assets();

		$initial_state = array(
			'route'  => 'my-library',
			'params' => array( 'user_id' => $user_id ),
		);

		wp_localize_script( 'free-library-react', 'freeLibraryInitialState', $initial_state );

		?>
		<div id="free-library-app-root"
			class="free-library-app-scope iarf-app iarf-app--free-library free-library-app free-library-app--free-library"
			data-iarf-appearance="v1"
			data-iarf-product="free-library"
			data-iarf-app="free-library"
			data-iarf-product-kind="react-shadow"
			data-free-library-product="free-library"
			data-free-library-app="free-library"
			data-free-library-product-kind="react-shadow"
			data-free-library-route="my-library"
			data-free-library-router-base="<?php echo esc_attr( $router_base ); ?>">
			<?php
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The owned skeleton escapes its only text and prints fixed markup.
			echo free_library_render_boot_skeleton( 'workspace' );
			?>
		</div>
		<?php
	}

	/**
	 * Register the existing activity labels when their provider is available.
	 *
	 * @return void
	 */
	public function register_buddypress_action() {
		if ( function_exists( 'bp_activity_set_action' ) ) {
			bp_activity_set_action( FREE_LIBRARY_PREFIX, 'new_library_item', __( 'A new resource was added to the library', 'free-library' ), false, __( 'New Library Items', 'free-library' ) );
			bp_activity_set_action( FREE_LIBRARY_PREFIX, 'new_library_comment', __( 'A new comment was added to a library item', 'free-library' ), false, __( 'New Library Comments', 'free-library' ) );
			bp_activity_set_action( FREE_LIBRARY_PREFIX, 'new_library_review', __( 'A new review was added to a library item', 'free-library' ), false, __( 'New Library Reviews', 'free-library' ) );
		}
	}

	/**
	 * Register Library formatting through BuddyPress' shared notification filter.
	 *
	 * @return void
	 */
	public function register_notifications_handler() {
		add_filter( 'bp_notifications_get_notifications_for_user', array( $this, 'filter_notifications' ), 10, 8 );
	}

	/**
	 * Adapt BuddyPress' shared filter to the component's existing formatter.
	 *
	 * @param mixed  $content           Output from earlier notification filters.
	 * @param int    $item_id           Comment ID.
	 * @param int    $secondary_item_id Library item ID.
	 * @param int    $total_items       Number of notifications.
	 * @param string $format            Requested output format.
	 * @param string $component_action  Canonical action, independent of content.
	 * @param string $component_name    Notification component.
	 * @param int    $notification_id   Notification ID supplied by BuddyPress.
	 * @return mixed Formatted Library notification or unchanged filter content.
	 */
	public function filter_notifications( $content, $item_id, $secondary_item_id, $total_items, $format, $component_action, $component_name, $notification_id = 0 ) {
		if ( FREE_LIBRARY_PREFIX !== $component_name || ! in_array( $component_action, array( 'new_library_comment_rating', 'library_item_shared', 'library_collection_shared' ), true ) ) {
			return $content;
		}

		return $this->format_notifications( $component_action, $item_id, $secondary_item_id, $total_items, $format );
	}

	/**
	 * Format only currently readable, coherent Library notification details.
	 *
	 * @param mixed $action Raw host action; unknown actions pass through.
	 * @param mixed $item_id Comment or grant identity before existing coercion.
	 * @param mixed $secondary_item_id Referenced Library item identity.
	 * @param mixed $total_items Host notification count, retained for compatibility.
	 * @param mixed $format Requested host format selector.
	 * @return mixed Formatted details, false refusal or the unchanged unknown action.
	 */
	public function format_notifications( $action, $item_id, $secondary_item_id, $total_items, $format = 'string' ) {
		if ( in_array( $action, array( 'library_item_shared', 'library_collection_shared' ), true ) ) {
			return Free_Library_Share_Notification_Presentation::format( (int) $item_id, $format );
		}
		if ( 'new_library_comment_rating' === $action ) {
			$db_manager     = Free_Library_Database::instance();
			$comments_table = $db_manager->get_table_name( 'comments' );
			$items_table    = $db_manager->get_table_name( 'items' );

			$comment = $this->get_notification_row( $comments_table, $item_id );
			if ( ! $comment
				|| 'approved' !== ( $comment->status ?? null )
				|| (int) ( $comment->item_id ?? 0 ) !== (int) $secondary_item_id ) {
				return false;
			}

			$item = $this->get_notification_row( $items_table, $secondary_item_id );
			if ( ! $item ) {
				return false;
			}

			try {
				$metadata_view_decision = Free_Library_Policy_Service::decide_item_metadata_view( $item, '' );
				if ( true !== ( $metadata_view_decision['allowed'] ?? false ) ) {
					return false;
				}
			} catch ( Throwable $error ) {
				return false;
			}

			$commenter_name = bp_core_get_user_displayname( $comment->user_id );
			$item_title     = stripslashes( $item->title );
			$item_link      = free_library_get_item_permalink( $secondary_item_id ) . '#comment-' . $comment->id;

			if ( 'review' === $comment->type ) {
				/* translators: 1: Commenter's display name. 2: Library item title. */
				$text = sprintf( __( '%1$s reviewed your item "%2$s"', 'free-library' ), $commenter_name, $item_title );
			} else {
				/* translators: 1: Commenter's display name. 2: Library item title. */
				$text = sprintf( __( '%1$s commented on your item "%2$s"', 'free-library' ), $commenter_name, $item_title );
			}

			if ( 'string' === $format ) {
				return '<a href="' . esc_url( $item_link ) . '" title="' . esc_attr( $text ) . '">' . esc_html( $text ) . '</a>';
			}
			return array(
				'text' => $text,
				'link' => $item_link,
			);
		}
		return $action;
	}

	/**
	 * Read a notification row with the error state from that exact query.
	 *
	 * @param string $table Canonical Library table name.
	 * @param mixed  $row_id Notification subject identity before native coercion.
	 * @return object|null Native row or unavailable result.
	 * @phpstan-impure
	 */
	private function get_notification_row( string $table, $row_id ): ?object {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $row_id ) );
		return '' === $wpdb->last_error ? $row : null;
	}

	/**
	 * Replace recognized activity markers using existing current access gates.
	 *
	 * @param mixed $content Raw host-filter content before existing marker parsing.
	 * @return mixed Rendered card, empty refusal or unchanged host content.
	 */
	public function render_library_activity_content( $content ) {
		if ( strpos( $content, '[free-library-activity-card' ) !== false ) {
			preg_match( '/item_id="(\d+)"/', $content, $matches );
			if ( ! isset( $matches[1] ) ) {
				return $content;
			}
			$item_id = intval( $matches[1] );

			global $wpdb;
			$db_manager  = Free_Library_Database::instance();
			$items_table = $db_manager->get_table_name( 'items' );
			$item_obj    = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $items_table, $item_id ) );

			if ( ! $item_obj || ! free_library_item_allows_public_activity( $item_obj ) ) {
				return '';
			}
			$metadata_view_decision = Free_Library_Policy_Service::decide_item_metadata_view( $item_obj, '' );
			if ( empty( $metadata_view_decision['allowed'] ) ) {
				return '';
			}
			wp_enqueue_style( 'free-library-activity' );
			$item = (array) $item_obj;

			// The reader's account language decides the card's text; the card
			// falls back to the stored item when no published text exists.
			$locale   = function_exists( 'determine_locale' ) ? (string) determine_locale() : ( function_exists( 'get_locale' ) ? (string) get_locale() : '' );
			$language = class_exists( 'Free_Library_Public_Equivalents' ) ? Free_Library_Public_Equivalents::launched_language( $locale ) : '';

			return free_library_get_activity_card_html(
				$item,
				free_library_activity_card_presentation( $item_id, $item, $language )
			);

		} elseif ( strpos( $content, '[free-library-comment-activity-card' ) !== false ) {
			preg_match( '/comment_id="(\d+)"/', $content, $matches );
			if ( ! isset( $matches[1] ) ) {
				return $content;
			}
			$comment_id = intval( $matches[1] );

			global $wpdb;
			$db_manager     = Free_Library_Database::instance();
			$comments_table = $db_manager->get_table_name( 'comments' );
			$items_table    = $db_manager->get_table_name( 'items' );
			$comment        = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $comments_table, $comment_id ) );

			if ( ! $comment || 'approved' !== (string) ( $comment->status ?? 'approved' ) ) {
				return '';
			}
			$item_obj = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $items_table, (int) $comment->item_id ) );
			if ( ! $item_obj || ! free_library_item_allows_public_activity( $item_obj ) ) {
				return '';
			}
			$metadata_view_decision = Free_Library_Policy_Service::decide_item_metadata_view( $item_obj, '' );
			if ( empty( $metadata_view_decision['allowed'] ) ) {
				return '';
			}
			wp_enqueue_style( 'free-library-activity' );
			return free_library_get_comment_activity_card_html( $comment, $item_obj );
		}
		return $content;
	}
}
