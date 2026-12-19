<?php
/**
 * Required digest reads against the disposable WordPress database.
 *
 * @package FreeLibrary\Tests\Integration
 */

declare( strict_types=1 );

require_once __DIR__ . '/required-rest-read-rehearsal.php';

/**
 * Preserve valid absence while refusing actual candidate and label SQL failures.
 *
 * @param array<string,int> $users Synthetic WordPress principals.
 * @return array<string,bool> Bounded native evidence.
 */
function filecmd_digest_read_cases( array $users ): array {
	global $wpdb;
	require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-digest-controller.php';
	filecmd_assert( 1 === preg_match( '/\Afl_filecmd_[a-f0-9]{8}\z/', (string) DB_NAME ) && false === Free_Library_Transaction_State::is_active( $wpdb ), 'Digest rehearsal requires its idle disposable database.' );
	$previous_user = get_current_user_id();
	wp_set_current_user( $users['admin'] );
	$items   = filecmd_table( 'items' );
	$item_id = filecmd_item( 'native-digest-' . bin2hex( random_bytes( 6 ) ), $users['admin'], 'publish', 'public' );
	filecmd_assert( 1 === $wpdb->update( $items, array( 'date_created' => '2099-01-01 12:00:00' ), array( 'id' => $item_id ) ) && '' === $wpdb->last_error, 'Digest fixture could not establish its isolated date range.' );
	$controller = new Free_Library_REST_Digest_Controller();
	$request    = new WP_REST_Request( 'GET', '/free-library/v1/digest' );
	$request->set_param( 'page', 1 );
	$request->set_param( 'per_page', 20 );
	$request->set_param( 'after', '2098-12-31T00:00:00Z' );
	$is_mutation = static fn( string $query ): bool => 1 === preg_match( '/\A\s*(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|START|BEGIN|COMMIT|ROLLBACK|SAVEPOINT|RELEASE|SET)\b/i', $query );
	$queries     = array();
	$observe     = static function ( $query ) use ( &$queries ) {
		$queries[] = $query;
		return $query;
	};
	$http_calls  = 0;
	$deny_http   = static function () use ( &$http_calls ) {
		++$http_calls;
		return new WP_Error( 'fixture_http_forbidden', 'External HTTP is unavailable in this fixture.' );
	};
	$mail_before = (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 );
	add_filter( 'pre_http_request', $deny_http );
	try {
		// Initialize core/options/policy before observing the read-only fault cases.
		add_filter( 'query', $observe );
		try {
			$response = $controller->get_digest_items( $request );
		} finally {
			remove_filter( 'query', $observe );
		}
		filecmd_assert( $response instanceof WP_REST_Response && 200 === $response->get_status() && array( $item_id ) === array_column( $response->get_data(), 'id' ), 'Native digest did not return its exact visible fixture item.' );
		filecmd_assert( array() === array_filter( $queries, $is_mutation ), 'Digest initialization made an unexplained persistent or transaction-control write.' );
		filecmd_assert( 'Resource' === $response->get_data()[0]['type'] && '1' === $response->get_headers()['X-WP-Total'] && '1' === $response->get_headers()['X-WP-TotalPages'], 'Native absent label or string cardinality headers changed.' );
		$candidate_queries = array_values( array_filter( $queries, static fn( string $query ): bool => str_starts_with( $query, 'SELECT i.*' ) && 1 === preg_match( '/\bFROM\s+[\x60]?' . preg_quote( $items, '/' ) . '[\x60]?\s+i\b/', $query ) ) );
		$label_queries     = array_values( array_filter( $queries, static fn( string $query ): bool => str_starts_with( $query, 'SELECT r.item_id, t.name' ) && str_contains( $query, 'WHERE r.item_id IN (' . $item_id . ') ' ) ) );
		filecmd_assert( 1 === count( $candidate_queries ) && 1 === count( $label_queries ), 'Digest rehearsal could not identify its exact two required native statements.' );
		$before    = filecmd_row( $items, $item_id );
		$fault_sql = $wpdb->prepare( 'SELECT %i FROM %i', 'fl_digest_missing_probe', $items );
		foreach ( array(
			'candidate' => $candidate_queries[0],
			'label'     => $label_queries[0],
		) as $family => $selected_query ) {
			filecmd_required_read_fault(
				static fn() => $controller->get_digest_items( $request ),
				$selected_query,
				$fault_sql,
				'digest_' . $family
			);
			filecmd_assert( filecmd_row( $items, $item_id ) === $before && false === Free_Library_Transaction_State::is_active( $wpdb ), 'Digest fault changed data or transaction ownership.' );
		}
		$request->set_param( 'after', '2100-01-01T00:00:00Z' );
		$response = $controller->get_digest_items( $request );
		filecmd_assert( $response instanceof WP_REST_Response && array() === $response->get_data() && '0' === $response->get_headers()['X-WP-Total'] && '0' === $response->get_headers()['X-WP-TotalPages'], 'Native valid empty digest became a failure.' );
		filecmd_assert( 0 === $http_calls && (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 ) === $mail_before, 'Digest reads attempted an external follow-up.' );
		return array(
			'valid_empty'              => true,
			'valid_absent_label'       => true,
			'candidate_native_failure' => true,
			'label_native_failure'     => true,
			'read_only_faults'         => true,
			'no_external_io'           => true,
		);
	} finally {
		remove_filter( 'pre_http_request', $deny_http );
		wp_set_current_user( $previous_user );
	}
}
