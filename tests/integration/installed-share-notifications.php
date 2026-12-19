<?php
/**
 * Installed share-notification proof for three isolated WP-CLI host modes.
 *
 * Invoke only with FL_PUBLICATION_CONTROL=1 and the installed MU I/O guard.
 * Native rows and captured mail arguments remain in memory. No class doubles,
 * provider calls, presentation assertions or publication-fixture inclusion occur.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! class_exists( 'WP_CLI', false ) || ! defined( 'ABSPATH' ) || '1' !== getenv( 'FL_PUBLICATION_CONTROL' ) ) {
	echo '{"result":"failed","error":"fl_share_environment_refused"}' . "\n";
	exit( 1 );
}

/**
 * Exercise the installed notification-preferences REST contract as the synthetic member.
 *
 * @param int     $recipient Synthetic recipient created by this fixture.
 * @param Closure $check     Fixed-code assertion callback.
 * @return void
 * @throws RuntimeException When the installed REST contract is incomplete.
 */
function fl_share_installed_notification_preferences_rest( int $recipient, Closure $check ): void {
	$saved_principal = get_current_user_id();
	try {
		update_user_meta( $recipient, 'iarf_approval_status', 'approved' );
		$check( 'approved' === get_user_meta( $recipient, 'iarf_approval_status', true ), 'fl_share_preferences_approval_meta_failed' );
		if ( function_exists( 'iarf_user_approval_status' ) ) {
			$check( 'approved' === iarf_user_approval_status( $recipient ), 'fl_share_preferences_approval_service_failed' );
		}
		wp_set_current_user( $recipient );
		$check( 0 === abs( $recipient - get_current_user_id() ), 'fl_share_preferences_principal_failed' );
		$server = rest_get_server();
		$check( $server instanceof WP_REST_Server, 'fl_share_preferences_rest_server_missing' );
		$dispatch                          = static function ( WP_REST_Request $request ) use ( $server, $check ): WP_REST_Response {
			$response = rest_do_request( $request );
			$response = apply_filters( 'rest_post_dispatch', $response, $server, $request );
			if ( ! $response instanceof WP_REST_Response ) {
				throw new RuntimeException( 'fl_share_preferences_rest_response_invalid' );
			}
			$check( 200 === $response->get_status(), 'fl_share_preferences_rest_status_failed' );
			$headers       = $response->get_headers();
			$cache_control = $headers['Cache-Control'] ?? $headers['cache-control'] ?? '';
			$check(
				is_string( $cache_control ) && false !== stripos( $cache_control, 'private' ) && false !== stripos( $cache_control, 'no-store' ),
				'fl_share_preferences_rest_cache_header_failed'
			);
			return $response;
		};
		$read_preferences                  = static function () use ( $dispatch ): array {
			$response = $dispatch( new WP_REST_Request( 'GET', '/iarf/v1/members/me/notifications' ) );
			$data     = $response->get_data();
			if ( ! is_array( $data ) ) {
				throw new RuntimeException( 'fl_share_preferences_rest_get_dto_failed' );
			}
			return $data;
		};
		$assert_library_sharing            = static function ( array $preferences, bool $enabled, string $code ) use ( $check ): void {
			$sharing = $preferences['library_sharing'] ?? null;
			$check( is_array( $sharing ) && ! array_is_list( $sharing ), $code );
			foreach ( array( 'email_enabled', 'in_app_enabled', 'push_enabled' ) as $channel ) {
				$actual = is_array( $sharing ) ? ( $sharing[ $channel ] ?? null ) : null;
				$check( is_bool( $actual ) && ( $enabled ? true === $actual : false === $actual ), $code );
			}
		};
		$assert_library_share_subscription = static function ( $subscriptions, ?bool $enabled, string $code ) use ( $check ): void {
			$check( is_array( $subscriptions ) && ! array_is_list( $subscriptions ), $code );
			$check( true === ( $subscriptions['suppression_available'] ?? null ), $code );
			$streams = $subscriptions['streams'] ?? null;
			$check( is_array( $streams ) && ! array_is_list( $streams ), $code );
			$share  = $streams['library_share'] ?? null;
			$actual = is_array( $share ) ? ( $share['enabled'] ?? null ) : null;
			$check(
				is_array( $share ) && ! array_is_list( $share ) && ( null === $enabled || ( is_bool( $actual ) && ( $enabled ? true === $actual : false === $actual ) ) ),
				$code
			);
		};
		$patch                             = static function ( bool $enabled ) use ( $dispatch ): array {
			$request = new WP_REST_Request( 'POST', '/iarf/v1/members/me/notifications' );
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body(
				(string) wp_json_encode(
					array(
						'library_sharing' => array(
							'email_enabled'  => $enabled,
							'in_app_enabled' => $enabled,
							'push_enabled'   => $enabled,
						),
					)
				)
			);
			$response = $dispatch( $request );
			$data     = $response->get_data();
			if ( ! is_array( $data ) ) {
				throw new RuntimeException( 'fl_share_preferences_rest_post_dto_failed' );
			}
			return $data;
		};
		$other_preferences                 = static function ( array $preferences ): array {
			// GET emits empty maps as objects; the legacy POST envelope retains arrays.
			foreach ( array( 'groups', 'courses' ) as $map ) {
				$preferences[ $map ] = (array) $preferences[ $map ];
			}
			if ( isset( $preferences['library_sharing'] ) && is_array( $preferences['library_sharing'] ) ) {
				unset(
					$preferences['library_sharing']['email_enabled'],
					$preferences['library_sharing']['in_app_enabled'],
					$preferences['library_sharing']['push_enabled']
				);
			}
			unset( $preferences['email_subscriptions'] );
			return $preferences;
		};

		$initial = $read_preferences();
		$check( ! array_is_list( $initial ), 'fl_share_preferences_rest_get_dto_failed' );
		$check(
			defined( 'IARF_NOTIFICATION_PREFERENCES_VERSION' ) && IARF_NOTIFICATION_PREFERENCES_VERSION === ( $initial['schema_version'] ?? null ),
			'fl_share_preferences_rest_version_failed'
		);
		$assert_library_sharing( $initial, true, 'fl_share_preferences_rest_initial_channels_failed' );
		$assert_library_share_subscription( $initial['email_subscriptions'] ?? null, true, 'fl_share_preferences_rest_initial_subscription_failed' );

		$disabled = $patch( false );
		$check( true === ( $disabled['success'] ?? null ) && is_array( $disabled['preferences'] ?? null ), 'fl_share_preferences_rest_post_dto_failed' );
		$disabled_preferences = $disabled['preferences'];
		$assert_library_sharing( $disabled_preferences, false, 'fl_share_preferences_rest_disabled_channels_failed' );
		$check( ( $disabled['email_subscriptions'] ?? null ) === ( $disabled_preferences['email_subscriptions'] ?? null ), 'fl_share_preferences_rest_disabled_subscription_envelope_failed' );
		$assert_library_share_subscription( $disabled_preferences['email_subscriptions'] ?? null, false, 'fl_share_preferences_rest_disabled_subscription_failed' );
		$check( $other_preferences( $initial ) === $other_preferences( $disabled_preferences ), 'fl_share_preferences_rest_disabled_unrelated_preferences_changed' );
		$disabled_readback = $read_preferences();
		$assert_library_sharing( $disabled_readback, false, 'fl_share_preferences_rest_disabled_readback_failed' );
		$assert_library_share_subscription( $disabled_readback['email_subscriptions'] ?? null, false, 'fl_share_preferences_rest_disabled_readback_subscription_failed' );

		$enabled = $patch( true );
		$check( true === ( $enabled['success'] ?? null ) && is_array( $enabled['preferences'] ?? null ), 'fl_share_preferences_rest_enable_dto_failed' );
		$enabled_preferences = $enabled['preferences'];
		$assert_library_sharing( $enabled_preferences, true, 'fl_share_preferences_rest_enabled_channels_failed' );
		$check( ( $enabled['email_subscriptions'] ?? null ) === ( $enabled_preferences['email_subscriptions'] ?? null ), 'fl_share_preferences_rest_enabled_subscription_envelope_failed' );
		$assert_library_share_subscription( $enabled_preferences['email_subscriptions'] ?? null, true, 'fl_share_preferences_rest_enabled_subscription_failed' );
		$check( $other_preferences( $disabled_preferences ) === $other_preferences( $enabled_preferences ), 'fl_share_preferences_rest_enabled_unrelated_preferences_changed' );
		$enabled_readback = $read_preferences();
		$assert_library_sharing( $enabled_readback, true, 'fl_share_preferences_rest_enabled_readback_failed' );
		$assert_library_share_subscription( $enabled_readback['email_subscriptions'] ?? null, true, 'fl_share_preferences_rest_enabled_readback_subscription_failed' );
	} finally {
		wp_set_current_user( $saved_principal );
	}
}

/**
 * Exercise real sharing, outbox, mail interception and optional BP persistence.
 *
 * @param string $mode Exact installed host mode.
 * @return array<string,int|string> Finite result and counts.
 * @throws RuntimeException When an installed invariant or cleanup fails.
 */
function fl_share_installed_notifications( string $mode ): array {
	$check = static function ( bool $condition, string $code ): void {
		if ( ! $condition ) {
			throw new RuntimeException( esc_html( $code ) );
		}
	};
	$check( defined( 'WP_CLI' ) && WP_CLI && defined( 'ABSPATH' ) && '1' === getenv( 'FL_PUBLICATION_CONTROL' ) && function_exists( 'fl_publication_io_counts' ), 'fl_share_environment_refused' );
	$check( in_array( $mode, array( 'network', 'buddypress', 'wordpress' ), true ), 'fl_share_mode_refused' );
	$connection = $GLOBALS['wpdb'] ?? null;
	$check( $connection instanceof wpdb && 'wpdb' === get_class( $connection ) && class_exists( 'Free_Library_Share_Notification_Queue', false ), 'fl_share_runtime_missing' );
	$network    = class_exists( 'IARF_Plugin_Loader', false );
	$gateway    = class_exists( 'IARF_Library_Share_Notification_Gateway', false );
	$bp         = function_exists( 'buddypress' ) && function_exists( 'bp_send_email' );
	$bp_present = function_exists( 'buddypress' ) || function_exists( 'bp_send_email' ) || class_exists( 'BuddyPress', false );
	$check( ( 'network' === $mode ) === $network && $network === $gateway && in_array( $mode, array( 'network', 'buddypress' ), true ) === $bp && $bp_present === $bp, 'fl_share_unexpected_host_presence' );
	if ( $bp ) {
		$check( Free_Library_Share_Notification_BP_Adapter::available(), 'fl_share_bp_notifications_unavailable' );
	}
	if ( $network ) {
		$check( 1 === IARF_Library_Share_Notification_Gateway::contract_version() && function_exists( 'iarf_notification_apply_preferences_update' ) && function_exists( 'iarf_notification_get_preferences' ) && defined( 'IARF_NOTIFICATION_PREFERENCES_META_KEY' ), 'fl_share_network_api_unavailable' );
		$check( class_exists( 'IARF_Email_Schema', false ) && true === IARF_Email_Schema::inspect()['schema_ready'], 'fl_share_email_schema_unavailable' );
	}
	$owner = get_user_by( 'login', 'fl_publication_admin' );
	$check( $owner instanceof WP_User && in_array( 'administrator', $owner->roles, true ), 'fl_share_existing_owner_missing' );
	$initial_principal = get_current_user_id();
	$initial_io        = fl_publication_io_counts();
	$initial_page      = get_option( 'free_library_page_id', null );
	$initial_permalink = get_option( 'permalink_structure' );
	$initial_wakeup    = wp_get_scheduled_event( 'free_library_process_share_notifications', array( 'wakeup' ) );
	$tables            = Free_Library_Database::instance();
	$items             = $tables->get_table_name( 'items' );
	$collections       = $tables->get_table_name( 'collections' );
	$grants            = $tables->get_table_name( 'shared_access' );
	$outbox            = $tables->get_table_name( 'share_notifications' );
	$bp_table          = $bp ? buddypress()->notifications->table_name : '';
	$ledger            = $network ? iarf_notification_delivery_table() : '';
	foreach ( array( $items, $collections, $grants, $outbox ) as $table ) {
		$check( is_string( $table ) && '' !== $table, 'fl_share_table_map_invalid' );
	}
	$pending = $connection->get_var( $connection->prepare( "SELECT COUNT(*) FROM %i WHERE state IN ('pending', 'processing')", $outbox ) );
	$check( '' === $connection->last_error && '0' === $pending && false === Free_Library_Transaction_State::is_active( $connection ), 'fl_share_unrelated_work_present' );
	$recipient        = 0;
	$page             = 0;
	$template_created = 0;
	$entities         = array();
	$event_ids        = array();
	$mails            = array();
	$email_results    = array();
	$prefs_present    = false;
	$prefs_before     = null;
	$capture          = static function ( $short_circuit, array $attributes ) use ( &$mails, $check ): bool {
		$check( in_array( $short_circuit, array( null, false, true ), true ), 'fl_share_mail_filter_shape_invalid' );
		$mails[] = $attributes;
		return true;
	};
	$capture_result   = static function ( array $event ) use ( &$email_results ): void {
		if ( 'library_share' !== ( $event['stream'] ?? null ) || count( $email_results ) >= 6 ) {
			return;
		}
		$result = array();
		foreach ( array( 'outcome', 'failure_code', 'failure_category' ) as $field ) {
			$value            = $event[ $field ] ?? null;
			$result[ $field ] = is_string( $value ) && 1 === preg_match( '/^[a-z0-9_]{1,80}$/D', $value ) ? $value : 'invalid';
		}
		$email_results[] = $result;
	};
	$bp_wp_mail       = static function (): bool {
		return true;
	};
	$read             = static function ( string $sql ) use ( $connection, $check ): array {
		$rows = $connection->get_results( $sql, ARRAY_A );
		$check( is_array( $rows ) && array_is_list( $rows ) && count( $rows ) <= 25 && '' === $connection->last_error, 'fl_share_native_read_failed' );
		return $rows;
	};
	$grant_rows       = static function ( string $kind, int $id ) use ( $connection, $grants, $read ): array {
		return $read( $connection->prepare( 'SELECT * FROM %i WHERE entity_type = %s AND entity_id = %d ORDER BY id LIMIT 25', $grants, $kind, $id ) );
	};
	$event_rows       = static function () use ( $connection, $outbox, &$event_ids, $read ): array {
		if ( array() === $event_ids ) {
			return array();
		}
		$sql = 'SELECT * FROM %i WHERE id IN (' . implode( ', ', array_fill( 0, count( $event_ids ), '%d' ) ) . ') ORDER BY id LIMIT 25';
		return $read( $connection->prepare( $sql, $outbox, ...$event_ids ) );
	};
	$bp_rows          = static function () use ( $connection, $bp, $bp_table, &$recipient, $read ): array {
		return $bp ? $read( $connection->prepare( 'SELECT * FROM %i WHERE user_id = %d AND component_name = %s ORDER BY id LIMIT 25', $bp_table, $recipient, FREE_LIBRARY_PREFIX ) ) : array();
	};
	$share            = static function ( string $kind, int $id ) use ( $owner, &$recipient, $check ): void {
		$result = Free_Library_Sharing_Service::mutate(
			$kind,
			$id,
			array(
				'scope'        => 'share',
				'user_ids'     => array( $recipient ),
				'token_action' => 'none',
			),
			$owner->ID
		);
		$check(
			( 'item' === $kind ? array(
				'id'            => $id,
				'token_changed' => false,
			) : array( 'id' => $id ) ) === $result,
			'fl_share_grant_receipt_failed'
		);
	};
	$revoke           = static function ( int $id ) use ( $owner, &$recipient, $check ): void {
		$result = Free_Library_Sharing_Service::mutate(
			'item',
			$id,
			array(
				'scope'   => 'user',
				'user_id' => $recipient,
			),
			$owner->ID
		);
		$check(
			array(
				'id'            => $id,
				'token_changed' => false,
			) === $result,
			'fl_share_revoke_receipt_failed'
		);
	};
	add_filter( 'pre_wp_mail', $capture, PHP_INT_MAX, 2 );
	add_action( 'iarf_email_delivery_recorded', $capture_result );
	// Select BuddyPress's native WordPress-mail route so the I/O guard owns mail.
	add_filter( 'bp_email_use_wp_mail', $bp_wp_mail, PHP_INT_MAX );
	wp_set_current_user( $owner->ID );
	try {
		$check( current_user_can( 'manage_options' ), 'fl_share_owner_unauthorized' );
		$GLOBALS['wp_rewrite']->set_permalink_structure( '/%postname%/' );
		$unique  = bin2hex( random_bytes( 8 ) );
		$created = wp_insert_user(
			array(
				'user_login' => 'fl_share_' . $unique,
				'user_email' => 'fl-share-' . $unique . '@example.invalid',
				'user_pass'  => wp_generate_password( 32, true, true ),
				'role'       => 'subscriber',
			)
		);
		$check( is_int( $created ) && $created > 0, 'fl_share_recipient_creation_failed' );
		$recipient = $created;
		$check( array() === $mails, 'fl_share_registration_mail_attempted' );
		if ( $network ) {
			$prefs_present = metadata_exists( 'user', $recipient, IARF_NOTIFICATION_PREFERENCES_META_KEY );
			$prefs_before  = get_user_meta( $recipient, IARF_NOTIFICATION_PREFERENCES_META_KEY, true );
			$prefs         = iarf_notification_apply_preferences_update(
				iarf_notification_get_preferences( $recipient, false ),
				array(
					'email_frequency' => 'immediate',
					'in_app_enabled'  => true,
					'push_enabled'    => true,
					'library_sharing' => array(
						'email_enabled'  => true,
						'in_app_enabled' => true,
						'push_enabled'   => true,
					),
				)
			);
			update_user_meta( $recipient, IARF_NOTIFICATION_PREFERENCES_META_KEY, $prefs );
			$check( iarf_notification_get_preferences( $recipient, false ) === $prefs, 'fl_share_preferences_readback_failed' );
		} else {
			$check( '' === get_user_meta( $recipient, 'notification_free_library_sharing', true ), 'fl_share_standalone_defaults_changed' );
		}
		if ( $network ) {
			fl_share_installed_notification_preferences_rest( $recipient, $check );
		}
		$catalogue = is_numeric( $initial_page ) ? get_post( (int) $initial_page ) : null;
		if ( ! $catalogue instanceof WP_Post || 'page' !== $catalogue->post_type || 'publish' !== $catalogue->post_status ) {
			$created = wp_insert_post(
				array(
					'post_type'   => 'page',
					'post_status' => 'publish',
					'post_title'  => 'Synthetic notification catalogue',
					'post_name'   => 'fl-share-catalogue-' . $unique,
					'post_author' => $owner->ID,
				),
				true
			);
			$check( is_int( $created ) && $created > 0, 'fl_share_catalogue_creation_failed' );
			$page = $created;
			update_option( 'free_library_page_id', $page );
			$check( (int) get_option( 'free_library_page_id' ) === $page, 'fl_share_catalogue_readback_failed' );
		}
		if ( $bp ) {
			$template_ids = static function () use ( $connection, $check ): array {
				$sql = $connection->prepare(
					"SELECT p.ID FROM %i p INNER JOIN %i tr ON tr.object_id = p.ID INNER JOIN %i tt ON tt.term_taxonomy_id = tr.term_taxonomy_id INNER JOIN %i t ON t.term_id = tt.term_id WHERE p.post_type = %s AND p.post_status = 'publish' AND tt.taxonomy = %s AND t.slug = %s ORDER BY p.ID LIMIT 2",
					$connection->posts,
					$connection->term_relationships,
					$connection->term_taxonomy,
					$connection->terms,
					bp_get_email_post_type(),
					bp_get_email_tax_type(),
					'free-library-share'
				);
				$ids = $connection->get_col( $sql );
				$check( is_array( $ids ) && count( $ids ) <= 2 && '' === $connection->last_error, 'fl_share_email_template_read_failed' );
				return $ids;
			};
			$before       = $template_ids();
			$check( count( $before ) <= 1, 'fl_share_email_template_ambiguous' );
			Free_Library_Share_Notification_BP_Adapter::install_email();
			$after = $template_ids();
			$check( 1 === count( $after ), 'fl_share_email_template_missing' );
			if ( array() === $before ) {
				$template_created = (int) $after[0];
			} else {
				$check( $before === $after, 'fl_share_preexisting_template_replaced' );
			}
			Free_Library_Share_Notification_BP_Adapter::install_email();
			$check( $template_ids() === $after, 'fl_share_template_second_install_changed_id' );
		}
		foreach ( array( 'item', 'collection' ) as $kind ) {
			$table = 'item' === $kind ? $items : $collections;
			$seed  = array(
				'title'         => 'Synthetic share ' . $kind,
				'slug'          => 'fl-share-' . $kind . '-' . $unique,
				'author_id'     => $owner->ID,
				'visibility'    => 'private',
				'sharing_token' => bin2hex( random_bytes( 16 ) ),
				'date_created'  => '2026-01-01 00:00:00',
				'date_modified' => '2026-01-01 00:00:00',
			);
			if ( 'item' === $kind ) {
				$seed['status']     = 'private';
				$seed['extra_data'] = '{}';
			}
			$check( 1 === $connection->insert( $table, $seed ) && '' === $connection->last_error, 'fl_share_entity_seed_failed' );
			$id                = (int) $connection->insert_id;
			$entities[ $kind ] = array(
				'id'    => $id,
				'table' => $table,
				'token' => $seed['sharing_token'],
			);
			$share( $kind, $id );
			$rows = $grant_rows( $kind, $id );
			$check( 1 === count( $rows ) && $recipient === (int) $rows[0]['user_id'], 'fl_share_native_grant_missing' );
			$event_ids[] = (int) $rows[0]['id'];
		}
		$check( 2 === count( $event_rows() ) && array() === $mails, 'fl_share_producer_delivered_before_worker' );
		Free_Library_Share_Notification_Queue::process();
		$completed = $event_rows();
		if ( 2 !== count( $completed ) || 2 !== count( $mails ) ) {
			$diagnostics = array();
			foreach ( $completed as $job ) {
				$access        = Free_Library_Share_Notification_Access::resolve( (int) $job['id'] );
				$diagnostics[] = array(
					'state'         => $job['state'],
					'attempts'      => $job['attempts'],
					'email_status'  => $job['email_status'],
					'in_app_status' => $job['in_app_status'],
					'push_status'   => $job['push_status'],
					'access'        => is_array( $access ) ? 'allowed' : ( null === $access ? 'denied' : 'unavailable' ),
				);
			}
			WP_CLI::line(
				wp_json_encode(
					array(
						'diagnostic'    => 'initial_delivery_counts',
						'event_count'   => count( $completed ),
						'captured_mail' => count( $mails ),
						'jobs'          => $diagnostics,
						'email_results' => $email_results,
					),
					JSON_UNESCAPED_SLASHES
				)
			);
		}
		$check( 2 === count( $completed ) && 2 === count( $mails ), 'fl_share_initial_delivery_counts_failed' );
		foreach ( $completed as $job ) {
			$check( 'complete' === $job['state'] && 'sent' === $job['email_status'] && ( $bp ? 'sent' : 'skipped' ) === $job['in_app_status'] && ( $network ? in_array( $job['push_status'], array( 'sent', 'skipped' ), true ) : 'skipped' === $job['push_status'] ), 'fl_share_channel_completion_failed' );
		}
		$notifications = $bp_rows();
		$check( ( $bp ? 2 : 0 ) === count( $notifications ), 'fl_share_bp_record_count_failed' );
		if ( $bp ) {
			$notification_grants = array_map( 'intval', array_column( $notifications, 'item_id' ) );
			$expected_grants     = $event_ids;
			sort( $notification_grants, SORT_NUMERIC );
			sort( $expected_grants, SORT_NUMERIC );
			$check( $notification_grants === $expected_grants, 'fl_share_bp_grant_set_failed' );
		}
		foreach ( $notifications as $notification ) {
			$check( in_array( (int) $notification['item_id'], $event_ids, true ) && $recipient === (int) $notification['user_id'] && in_array( $notification['component_action'], array( 'library_item_shared', 'library_collection_shared' ), true ), 'fl_share_bp_record_identity_failed' );
		}
		foreach ( $entities as $kind => $entity ) {
			$share( $kind, $entity['id'] );
		}
		Free_Library_Share_Notification_Queue::process();
		$check( $completed === $event_rows() && $notifications === $bp_rows() && 2 === count( $mails ), 'fl_share_repeat_delivery_detected' );
		$contexts = array();
		wp_set_current_user( $recipient );
		try {
			foreach ( $event_ids as $event_id ) {
				$context = Free_Library_Share_Notification_Access::resolve( $event_id );
				$check( is_array( $context ) && $recipient === $context['recipient_id'] && $event_id === $context['grant_id'] && false === strpos( $context['url'], '?' ) && false === strpos( $context['url'], '#' ), 'fl_share_recipient_access_failed' );
				$contexts[] = $context;
			}
		} finally {
			wp_set_current_user( $owner->ID );
		}
		if ( $bp ) {
			foreach ( $notifications as $notification ) {
				$check(
					1 === $connection->update(
						$bp_table,
						array( 'is_new' => 0 ),
						array(
							'id'      => (int) $notification['id'],
							'user_id' => $recipient,
						)
					),
					'fl_share_bp_mark_read_failed'
				);
			}
			foreach ( $contexts as $context ) {
				$check( Free_Library_Share_Notification_Delivery::add_in_app( $context ), 'fl_share_read_record_dedupe_failed' );
			}
			$read_notifications = $bp_rows();
			$check( 2 === count( $read_notifications ) && array_column( $notifications, 'id' ) === array_column( $read_notifications, 'id' ) && array( '0', '0' ) === array_column( $read_notifications, 'is_new' ), 'fl_share_read_record_recreated' );
		}
		$all_mail = wp_json_encode( $mails, JSON_UNESCAPED_SLASHES );
		$check( is_string( $all_mail ) && false === stripos( $all_mail, 'share_token' ) && false === stripos( $all_mail, 'share_key' ), 'fl_share_mail_contains_bearer_query' );
		foreach ( $contexts as $context ) {
			$check( false !== strpos( $all_mail, $context['url'] ), 'fl_share_canonical_link_missing' );
		}
		foreach ( $entities as $entity ) {
			$check( false === strpos( $all_mail, $entity['token'] ), 'fl_share_mail_contains_entity_secret' );
		}
		$item_id   = $entities['item']['id'];
		$old_event = $event_ids[0];
		$revoke( $item_id );
		$check( null === Free_Library_Share_Notification_Access::resolve( $old_event ), 'fl_share_revoked_incarnation_resolves' );
		$share( 'item', $item_id );
		$rows = $grant_rows( 'item', $item_id );
		$check( 1 === count( $rows ) && (int) $rows[0]['id'] > $old_event, 'fl_share_regrant_incarnation_reused' );
		$event_ids[] = (int) $rows[0]['id'];
		$check( 3 === count( $event_rows() ), 'fl_share_regrant_event_missing' );
		$share( 'item', $item_id );
		$check( 3 === count( $event_rows() ), 'fl_share_repeat_regrant_event_created' );
		$revoke( $item_id );
		Free_Library_Share_Notification_Queue::process();
		$final_jobs = $event_rows();
		$check( 3 === count( $final_jobs ) && 'cancelled' === $final_jobs[2]['state'] && 2 === count( $mails ) && ( $bp ? 2 : 0 ) === count( $bp_rows() ), 'fl_share_revoked_event_transported' );
		$final_io = fl_publication_io_counts();
		$check( 2 === $final_io['mail'] - $initial_io['mail'] && $final_io['http'] === $initial_io['http'] && $final_io['installation_loopback'] === $initial_io['installation_loopback'], 'fl_share_io_counts_failed' );
		return array(
			'mode'             => $mode,
			'result'           => 'passed',
			'mail_attempts'    => 2,
			'captured_mail'    => count( $mails ),
			'bp_notifications' => count( $notifications ),
			'complete_events'  => 2,
			'cancelled_events' => 1,
		);
	} finally {
		$cleanup_io = fl_publication_io_counts();
		foreach ( $entities as $kind => $entity ) {
			foreach ( $grant_rows( $kind, $entity['id'] ) as $grant ) {
				$event_ids[] = (int) $grant['id'];
			}
		}
		foreach ( array_unique( $event_ids ) as $event_id ) {
			if ( $network && $recipient > 0 ) {
				$check(
					false !== $connection->delete(
						$ledger,
						array(
							'source_type'  => 'library_share',
							'source_id'    => $event_id,
							'recipient_id' => $recipient,
						)
					),
					'fl_share_ledger_cleanup_failed'
				);
			}
			$check(
				false !== $connection->delete(
					$outbox,
					array(
						'id'        => $event_id,
						'sender_id' => $owner->ID,
					)
				),
				'fl_share_outbox_cleanup_failed'
			);
		}
		foreach ( $entities as $kind => $entity ) {
			$check(
				false !== $connection->delete(
					$grants,
					array(
						'entity_type' => $kind,
						'entity_id'   => $entity['id'],
					)
				) && false !== $connection->delete(
					$entity['table'],
					array(
						'id'        => $entity['id'],
						'author_id' => $owner->ID,
					)
				),
				'fl_share_entity_cleanup_failed'
			);
		}
		if ( $bp && $recipient > 0 ) {
			$check(
				false !== $connection->delete(
					$bp_table,
					array(
						'user_id'        => $recipient,
						'component_name' => FREE_LIBRARY_PREFIX,
					)
				),
				'fl_share_bp_cleanup_failed'
			);
		}
		if ( $network && $recipient > 0 ) {
			if ( $prefs_present ) {
				update_user_meta( $recipient, IARF_NOTIFICATION_PREFERENCES_META_KEY, $prefs_before );
			} else {
				delete_user_meta( $recipient, IARF_NOTIFICATION_PREFERENCES_META_KEY );
			}
		}
		if ( $recipient > 0 ) {
			if ( ! function_exists( 'wp_delete_user' ) ) {
				require_once ABSPATH . 'wp-admin/includes/user.php';
			}
			$check( wp_delete_user( $recipient ), 'fl_share_recipient_cleanup_failed' );
		}
		if ( null === $initial_page ) {
			delete_option( 'free_library_page_id' );
		} else {
			update_option( 'free_library_page_id', $initial_page );
		}
		if ( $page > 0 ) {
			$check( wp_delete_post( $page, true ) instanceof WP_Post, 'fl_share_catalogue_cleanup_failed' );
		}
		if ( $template_created > 0 ) {
			$check( wp_delete_post( $template_created, true ) instanceof WP_Post, 'fl_share_template_cleanup_failed' );
		}
		$current_wakeup = wp_get_scheduled_event( 'free_library_process_share_notifications', array( 'wakeup' ) );
		if ( ( $current_wakeup ? (array) $current_wakeup : false ) !== ( $initial_wakeup ? (array) $initial_wakeup : false ) ) {
			if ( $current_wakeup ) {
				wp_unschedule_event( $current_wakeup->timestamp, 'free_library_process_share_notifications', array( 'wakeup' ) );
			}
			if ( $initial_wakeup ) {
				wp_schedule_single_event( $initial_wakeup->timestamp, 'free_library_process_share_notifications', array( 'wakeup' ) );
			}
		}
		wp_set_current_user( $initial_principal );
		$GLOBALS['wp_rewrite']->set_permalink_structure( $initial_permalink );
		remove_filter( 'pre_wp_mail', $capture, PHP_INT_MAX );
		remove_action( 'iarf_email_delivery_recorded', $capture_result );
		remove_filter( 'bp_email_use_wp_mail', $bp_wp_mail, PHP_INT_MAX );
		$check( get_option( 'free_library_page_id', null ) === $initial_page && get_current_user_id() === $initial_principal, 'fl_share_context_restore_failed' );
		$restored_io = fl_publication_io_counts();
		$check( $restored_io === $cleanup_io, 'fl_share_cleanup_io_detected' );
	}
}

$fl_share_mode = isset( $args[0] ) ? ( is_string( $args[0] ) ? $args[0] : 'invalid' ) : 'network';
try {
	if ( ! isset( $args ) || ! is_array( $args ) || count( $args ) > 1 ) {
		throw new RuntimeException( 'fl_share_arguments_refused' );
	}
	$fl_share_report = fl_share_installed_notifications( $fl_share_mode );
	WP_CLI::line( wp_json_encode( $fl_share_report, JSON_UNESCAPED_SLASHES ) );
} catch ( Throwable $fl_share_error ) {
	$fl_share_message = $fl_share_error->getMessage();
	$fl_share_code    = 1 === preg_match( '/^fl_share_[a-z0-9_]+$/D', $fl_share_message ) ? $fl_share_message : 'fl_share_unexpected_exception';
	WP_CLI::line(
		wp_json_encode(
			array(
				'mode'   => in_array( $fl_share_mode, array( 'network', 'buddypress', 'wordpress' ), true ) ? $fl_share_mode : 'invalid',
				'result' => 'failed',
				'error'  => $fl_share_code,
				'file'   => basename( $fl_share_error->getFile() ),
				'line'   => $fl_share_error->getLine(),
			),
			JSON_UNESCAPED_SLASHES
		)
	);
	exit( 1 );
}
