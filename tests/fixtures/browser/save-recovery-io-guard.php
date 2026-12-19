<?php
/**
 * Finite native database faults for the private packaged editor rehearsal.
 *
 * This file is copied into the disposable site's MU directory, never the plugin
 * archive. The database, loopback installation and synthetic principal gates
 * must all match before a real REST save can arm a one-request query fault.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) || ! defined( 'DB_NAME' ) || ! preg_match( '/^fl_rehearsal_[a-f0-9]{8}$/D', DB_NAME ) ) {
	return;
}

add_filter(
	'rest_request_before_callbacks',
	/**
	 * Arm only an authenticated synthetic save, retaining a private attempt receipt.
	 *
	 * @param mixed           $response Earlier preempted response.
	 * @param array           $handler Registered REST handler.
	 * @param WP_REST_Request $request Current request.
	 * @return mixed Unchanged preempted response.
	 */
	static function ( $response, $handler, WP_REST_Request $request ) {
		if ( null !== $response || 'POST' !== $request->get_method()
			|| '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST )
			|| 'fl_rehearsal_admin' !== wp_get_current_user()->user_login
			|| ! current_user_can( 'manage_options' ) || empty( $handler['callback'] )
		) {
			return $response;
		}
		$fixture = get_option( 'free_library_browser_editor_fixture' );
		if ( ! is_array( $fixture ) ) {
			return $response;
		}
		$mode    = '';
		$item_id = null;
		foreach ( array( 'partial', 'response', 'update_lost' ) as $candidate ) {
			$id = $fixture[ 'recovery_' . $candidate ] ?? null;
			if ( is_int( $id ) && $id > 0 && '/free-library/v1/items/' . $id === $request->get_route() ) {
				$mode    = $candidate;
				$item_id = $id;
				break;
			}
		}
		if ( '/free-library/v1/items' === $request->get_route()
			&& 'browser-editor-lost-create' === $request->get_param( 'item_title' )
		) {
			$mode = 'create_lost';
		}
		if ( '' === $mode ) {
			return $response;
		}
		$receipts = get_option( 'free_library_browser_recovery_faults', array() );
		if ( ! is_array( $receipts ) ) {
			throw new RuntimeException( 'The private recovery fault receipts are malformed.' );
		}
		$receipt              = $receipts[ $mode ] ?? array(
			'attempts' => 0,
			'fired'    => false,
			'item_id'  => $item_id,
		);
		$receipt['attempts'] += 1;
		$receipts[ $mode ]    = $receipt;
		if ( ! update_option( 'free_library_browser_recovery_faults', $receipts, false ) ) {
			throw new RuntimeException( 'Could not record the private save attempt.' );
		}
		if ( $receipt['fired'] ) {
			return $response;
		}

		global $wpdb;
		$items          = Free_Library_Database::instance()->get_table_name( 'items' );
		$metadata_query = $wpdb->prepare( 'SELECT title, item_author FROM %i WHERE id = %d', $items, $item_id ?? 0 );
		$fired          = false;
		add_filter(
			'query',
			/**
			 * Apply a real primary write before losing its acknowledgment, or fail a read.
			 *
			 * @param string $query Native wpdb query.
			 * @return string Original query or exact synthetic failure.
			 */
			static function ( string $query ) use ( $mode, $item_id, $items, $metadata_query, &$fired, $wpdb ): string {
				if ( $fired ) {
					return $query;
				}
				$matches = 'partial' === $mode && $metadata_query === $query;
				if ( 'response' === $mode && str_starts_with( $query, 'SELECT' ) && str_contains( $query, $items ) ) {
					foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 24 ) as $frame ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- Finite synthetic fault distinguishes response readback from required save reads without changing production code.
						if ( 'saved_item_response' === ( $frame['function'] ?? '' ) && 'Free_Library_REST_Items_Controller' === ( $frame['class'] ?? '' ) ) {
							$matches = true;
							break;
						}
					}
				}
				$lost_write = ( 'update_lost' === $mode && str_starts_with( $query, 'UPDATE `' . $items . '` SET ' ) )
					|| ( 'create_lost' === $mode && str_starts_with( $query, 'INSERT INTO `' . $items . '` ' ) );
				if ( ! $matches && ! $lost_write ) {
					return $query;
				}
				$fired = true;
				if ( $lost_write ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Execute the exact wpdb-prepared primary query once, then make the outer call lose its acknowledgment.
					$applied = $wpdb->query( $query );
					if ( 1 !== $applied || '' !== $wpdb->last_error ) {
						throw new RuntimeException( 'The synthetic primary write did not apply exactly once.' );
					}
					if ( 'create_lost' === $mode ) {
						$item_id = $wpdb->insert_id;
						if ( ! is_int( $item_id ) || $item_id < 1 ) {
							throw new RuntimeException( 'The independent synthetic create identity is invalid.' );
						}
					}
				}
				$receipts                     = get_option( 'free_library_browser_recovery_faults' );
				$receipts[ $mode ]['fired']   = true;
				$receipts[ $mode ]['item_id'] = $item_id;
				$receipts[ $mode ]['applied'] = $lost_write;
				if ( ! update_option( 'free_library_browser_recovery_faults', $receipts, false ) ) {
					throw new RuntimeException( 'Could not retain the private fault receipt.' );
				}
				if ( $lost_write ) {
					$wpdb->suppress_errors( true );
					return $wpdb->prepare( 'SELECT fl_browser_missing_column FROM %i LIMIT 0', $items );
				}
				return $wpdb->prepare( 'SELECT * FROM %i WHERE 1 = 0', $items );
			},
			PHP_INT_MAX
		);
		return $response;
	},
	10,
	3
);
