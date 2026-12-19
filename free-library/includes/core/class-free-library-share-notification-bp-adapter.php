<?php
/**
 * Optional BuddyPress records, email template and recipient preference.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Passive host calls stay separate from Library grant and queue ownership. */
final class Free_Library_Share_Notification_BP_Adapter {
	/** Register only optional hooks; installing an email is an upgrade operation. */
	public static function register_hooks(): void {
		add_filter( 'bp_notifications_get_registered_components', array( self::class, 'components' ) );
		add_filter( 'bp_email_get_schema', array( self::class, 'email_schema' ) );
		add_filter( 'bp_email_get_unsubscribe_type_schema', array( self::class, 'unsubscribe_schema' ) );
		add_action( 'bp_notification_settings', array( self::class, 'settings' ) );
		add_action( 'init', array( self::class, 'handle_unsubscribe_request' ) );
	}

	/**
	 * Whether the account still accepts Library email notifications.
	 *
	 * The stored preference is shared with BuddyPress: an absent value means
	 * yes, exactly like the BuddyPress settings screen.
	 *
	 * @param int $user_id Account ID.
	 * @return bool
	 */
	public static function email_enabled( int $user_id ): bool {
		if ( $user_id < 1 ) {
			return false;
		}
		$value = get_user_meta( $user_id, 'notification_free_library_sharing', true );
		return in_array( $value, array( '', 'yes' ), true );
	}

	/**
	 * Build the signed unsubscribe link used by emails on neutral installs.
	 *
	 * @param int $user_id Account ID.
	 * @return string
	 */
	public static function unsubscribe_url( int $user_id ): string {
		if ( $user_id < 1 ) {
			return '';
		}
		return add_query_arg(
			array(
				'free_library_unsubscribe' => 'sharing',
				'user'                     => $user_id,
				'signature'                => self::unsubscribe_signature( $user_id ),
			),
			home_url( '/' )
		);
	}

	/**
	 * Derive the unforgeable unsubscribe signature from the site secret.
	 *
	 * @param int $user_id Account ID.
	 * @return string
	 */
	private static function unsubscribe_signature( int $user_id ): string {
		return hash_hmac( 'sha256', 'free-library-sharing-unsubscribe|' . $user_id, wp_salt( 'auth' ) );
	}

	/**
	 * Apply a signed unsubscribe link without a nonce or a logged-in session.
	 *
	 * Every value is accepted only in its exact numeric or hexadecimal form;
	 * the signature is checked before the preference is written.
	 *
	 * @return void
	 */
	public static function handle_unsubscribe_request(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The signed link is the capability; every value is admitted only in an exact numeric, hexadecimal or fixed-method form, where slashing cannot change a valid value.
		if ( ! isset( $_GET['free_library_unsubscribe'] ) || 'sharing' !== $_GET['free_library_unsubscribe'] ) {
			return;
		}
		$user_id   = isset( $_GET['user'] ) && is_string( $_GET['user'] ) && preg_match( '/\A[1-9][0-9]{0,19}\z/', $_GET['user'] ) ? (int) $_GET['user'] : 0;
		$signature = isset( $_GET['signature'] ) && is_string( $_GET['signature'] ) ? strtolower( $_GET['signature'] ) : '';
		if ( $user_id < 1 || 1 !== preg_match( '/\A[a-f0-9]{64}\z/', $signature ) || ! hash_equals( self::unsubscribe_signature( $user_id ), $signature ) ) {
			wp_die( esc_html__( 'This unsubscribe link is not valid.', 'free-library' ), '', array( 'response' => 400 ) );
		}
		if ( ! function_exists( 'get_userdata' ) || ! get_userdata( $user_id ) ) {
			wp_die( esc_html__( 'This unsubscribe link no longer belongs to an account.', 'free-library' ), '', array( 'response' => 404 ) );
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( $_SERVER['REQUEST_METHOD'] ) : 'GET';
		if ( 'POST' === $method ) {
			update_user_meta( $user_id, 'notification_free_library_sharing', 'no' );
			wp_die( esc_html__( 'You will no longer receive Library sharing emails.', 'free-library' ), '', array( 'response' => 200 ) );
		}

		$action = add_query_arg(
			array(
				'free_library_unsubscribe' => 'sharing',
				'user'                     => $user_id,
				'signature'                => $signature,
			),
			home_url( '/' )
		);
		wp_die(
			'<p>' . esc_html__( 'Stop receiving Library sharing emails?', 'free-library' ) . '</p><form method="post" action="' . esc_url( $action ) . '"><button type="submit">' . esc_html__( 'Unsubscribe', 'free-library' ) . '</button></form>',
			esc_html__( 'Library email preferences', 'free-library' ),
			array( 'response' => 200 )
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	}

	/**
	 * Check whether native BuddyPress notification storage is available.
	 *
	 * @return bool Whether BuddyPress notification storage is active.
	 */
	public static function available(): bool {
		return function_exists( 'bp_is_active' ) && bp_is_active( 'notifications' ) && function_exists( 'bp_notifications_add_notification' ) && class_exists( 'BP_Notifications_Notification' );
	}

	/**
	 * Admit the Library component to BuddyPress notification queries.
	 *
	 * @param array<string> $components Registered component names.
	 * @return array<string>
	 */
	public static function components( array $components ): array {
		$components[] = FREE_LIBRARY_PREFIX;
		return array_values( array_unique( $components ) );
	}

	/**
	 * Create only a record for the exact current grant and recipient.
	 *
	 * @param array<string,mixed> $context Current Library proof.
	 * @return bool Whether the record exists or was created.
	 */
	public static function add_in_app( array $context ): bool {
		if ( ! self::available() ) {
			return false;
		}
		$args = array(
			'user_id'          => $context['recipient_id'],
			'item_id'          => $context['grant_id'],
			'component_name'   => FREE_LIBRARY_PREFIX,
			'component_action' => 'collection' === $context['entity_type'] ? 'library_collection_shared' : 'library_item_shared',
		);
		// A read notification remains a delivery witness after a worker retry.
		$db = $GLOBALS['wpdb'] ?? null;
		if ( ! $db instanceof wpdb ) {
			return false;
		}
		$db->last_error = '';
		$existing       = BP_Notifications_Notification::get(
			array_merge(
				$args,
				array(
					'is_new'   => null,
					'per_page' => 1,
				)
			)
		);
		if ( self::database_failed( $db ) ) {
			return false;
		}
		if ( is_array( $existing ) && array() !== $existing ) {
			return true;
		}
		if ( ! is_array( $existing ) ) {
			return false;
		}
		$result = bp_notifications_add_notification(
			array_merge(
				$args,
				array(
					'secondary_item_id' => $context['entity_id'],
					'date_notified'     => bp_core_current_time(),
					'is_new'            => 1,
				)
			)
		);
		return is_numeric( $result ) && (int) $result > 0;
	}

	/**
	 * Add one share-email type to BuddyPress' normal installer schema.
	 *
	 * @param array<string,array<string,mixed>> $schema Existing templates.
	 * @return array<string,array<string,mixed>>
	 */
	public static function email_schema( array $schema ): array {
		$schema['free-library-share'] = array(
			'post_title'       => '{{share.subject}}',
			'post_content'     => '<p>{{share.text}}</p><p><a href="{{share.url}}">' . esc_html__( 'Open shared resource', 'free-library' ) . '</a></p>',
			'post_excerpt'     => "{{share.text}}\n\n{{share.url}}",
			'situation-label'  => __( 'A Library item or collection is shared with a member.', 'free-library' ),
			'unsubscribe-text' => __( 'Change Library sharing notifications', 'free-library' ),
		);
		return $schema;
	}

	/**
	 * Register the optional email preference with BuddyPress unsubscribe handling.
	 *
	 * @param array<string,array<string,mixed>> $schema Existing unsubscribe types.
	 * @return array<string,array<string,mixed>>
	 */
	public static function unsubscribe_schema( array $schema ): array {
		$schema['free-library-share'] = array(
			'description'      => __( 'A Library resource is shared with you', 'free-library' ),
			'named_salutation' => true,
			'unsubscribe'      => array(
				'meta_key' => 'notification_free_library_sharing',
				'message'  => __( 'You will no longer receive emails when someone shares a Library resource with you.', 'free-library' ),
			),
		);
		return $schema;
	}

	/** Install one missing type only, called by explicit activation/admin upgrade. */
	public static function install_email(): void {
		if ( ! function_exists( 'bp_get_email' ) || ! function_exists( 'bp_get_email_post_type' ) || ! function_exists( 'bp_get_email_tax_type' ) || ! taxonomy_exists( bp_get_email_tax_type() ) ) {
			return;
		}
		$db = $GLOBALS['wpdb'] ?? null;
		if ( ! $db instanceof wpdb ) {
			return;
		}
		$db->last_error = '';
		$email          = bp_get_email( 'free-library-share' );
		if ( self::database_failed( $db ) || ! is_wp_error( $email ) || 'missing_email' !== $email->get_error_code() ) {
			return;
		}
		$template = self::email_schema( array() )['free-library-share'];
		$post_id  = wp_insert_post(
			array(
				'post_type'    => bp_get_email_post_type(),
				'post_title'   => $template['post_title'],
				'post_content' => $template['post_content'],
				'post_excerpt' => $template['post_excerpt'],
				'post_status'  => 'publish',
			),
			true
		);
		if ( is_int( $post_id ) ) {
			$terms = wp_set_object_terms( $post_id, 'free-library-share', bp_get_email_tax_type() );
			if ( is_wp_error( $terms ) || array() === $terms ) {
				wp_delete_post( $post_id, true );
			}
		}
	}

	/**
	 * Observe fresh diagnostics after a native callback can replace global state.
	 *
	 * @param wpdb $db Captured original database handle.
	 * @return bool Whether the call lost its database witness.
	 */
	private static function database_failed( wpdb $db ): bool {
		return ( $GLOBALS['wpdb'] ?? null ) !== $db || '' !== $db->last_error;
	}

	/**
	 * Send through BuddyPress without replacing or reinstalling its other types.
	 *
	 * @param array<string,mixed>  $context Current recipient proof.
	 * @param array<string,string> $message Rendered message.
	 * @return bool Whether BuddyPress accepted delivery.
	 */
	public static function email( array $context, array $message ): bool {
		$result = bp_send_email(
			'free-library-share',
			$context['recipient_id'],
			array(
				'tokens' => array(
					'share.subject' => $message['subject'],
					'share.text'    => $message['text'],
					'share.url'     => $message['link'],
				),
			)
		);
		return true === $result;
	}

	/** Render the custom email preference on standalone BuddyPress installations. */
	public static function settings(): void {
		if ( class_exists( 'IARF_Plugin_Loader', false ) || ! function_exists( 'bp_displayed_user_id' ) ) {
			return;
		}
		$value = get_user_meta( bp_displayed_user_id(), 'notification_free_library_sharing', true );
		$yes   = in_array( $value, array( '', 'yes' ), true );
		?>
		<table class="notification-settings" id="free-library-notification-settings">
			<thead><tr><th class="icon"></th><th class="title"><?php esc_html_e( 'Library sharing', 'free-library' ); ?></th><th class="yes"><?php esc_html_e( 'Yes', 'free-library' ); ?></th><th class="no"><?php esc_html_e( 'No', 'free-library' ); ?></th></tr></thead>
			<tbody><tr>
				<td></td><td><?php esc_html_e( 'Email me when someone shares a Library item or collection with me.', 'free-library' ); ?></td>
				<td><label><span class="screen-reader-text"><?php esc_html_e( 'Enable Library sharing emails', 'free-library' ); ?></span><input type="radio" name="notifications[notification_free_library_sharing]" value="yes" <?php checked( $yes ); ?> /></label></td>
				<td><label><span class="screen-reader-text"><?php esc_html_e( 'Disable Library sharing emails', 'free-library' ); ?></span><input type="radio" name="notifications[notification_free_library_sharing]" value="no" <?php checked( ! $yes ); ?> /></label></td>
			</tr></tbody>
		</table>
		<?php
	}
}
