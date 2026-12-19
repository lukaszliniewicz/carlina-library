<?php
/**
 * Native share/outbox proof, called only by the disposable packaged WP runner.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

/**
 * Prove real grant/event atomicity and revoked-incarnation cancellation.
 *
 * Requires an isolated packaged WordPress database, loaded production classes,
 * the runner's assertion/table helpers and owner/generic/race native principals.
 * Declaration inclusion has no effects. This fixture never invokes a transport:
 * all created events are revoked before the worker is called.
 *
 * @param array<string,int> $users Disposable native principals.
 * @return array<string,int> Bounded non-content measurements.
 * @throws RuntimeException When persistence, rollback, cancellation or cleanup fails.
 */
function editorial_rehearsal_share_notifications( array $users ): array {
	global $wpdb;
	$db                 = $wpdb;
	$original_principal = get_current_user_id();
	$items              = editorial_rehearsal_table( 'items' );
	$collections        = editorial_rehearsal_table( 'collections' );
	$grants             = editorial_rehearsal_table( 'shared_access' );
	$outbox             = editorial_rehearsal_table( 'share_notifications' );
	$entities           = array();
	$event_ids          = array();
	$reject             = null;
	$mail_attempts      = 0;
	$block_mail         = static function () use ( &$mail_attempts ) {
		++$mail_attempts;
		return false;
	};
	$rows               = static function ( string $table ) use ( $db ): array {
		$result = $db->get_results( $db->prepare( 'SELECT * FROM %i ORDER BY id LIMIT 129', $table ), ARRAY_A );
		editorial_rehearsal_assert( is_array( $result ) && count( $result ) <= 128 && '' === $db->last_error, 'Notification rehearsal exact census is unavailable or too large.' );
		return $result;
	};
	$grant_id           = static function ( string $kind, int $entity, int $user ) use ( $db, $grants ): int {
		$id = $db->get_var( $db->prepare( 'SELECT id FROM %i WHERE entity_type = %s AND entity_id = %d AND user_id = %d', $grants, $kind, $entity, $user ) );
		editorial_rehearsal_assert( '' === $db->last_error && false !== Free_Library_Share_Notification_Store::positive_id( $id ), 'Native sharing grant incarnation is unavailable.' );
		return (int) $id;
	};
	$share              = static function ( string $kind, int $id, array $recipients ) use ( $users ): array|WP_Error {
		sort( $recipients, SORT_NUMERIC );
		return Free_Library_Sharing_Service::mutate(
			$kind,
			$id,
			array(
				'scope'        => 'share',
				'user_ids'     => $recipients,
				'token_action' => 'none',
			),
			$users['owner']
		);
	};
	$remove             = static function ( string $kind, int $id ) use ( $users ): array|WP_Error {
		return Free_Library_Sharing_Service::mutate(
			$kind,
			$id,
			array(
				'scope'   => 'user',
				'user_id' => $users['generic'],
			),
			$users['owner']
		);
	};

	editorial_rehearsal_assert( $db instanceof wpdb && false === Free_Library_Transaction_State::is_active( $db ), 'Notification native fixture requires an idle original database.' );
	foreach ( array( 'owner', 'generic', 'race' ) as $key ) {
		editorial_rehearsal_assert( isset( $users[ $key ] ) && get_userdata( $users[ $key ] ) instanceof WP_User, 'Notification native fixture requires real disposable principals.' );
	}
	$initial_outbox = $rows( $outbox );
	editorial_rehearsal_assert( array() === array_filter( $initial_outbox, static fn( array $job ): bool => in_array( $job['state'], array( 'pending', 'processing' ), true ) ), 'Notification worker rehearsal requires no unrelated outstanding event.' );
	wp_set_current_user( $users['owner'] );
	add_filter( 'pre_wp_mail', $block_mail );
	try {
		try {
			Free_Library::instance()->enqueue_app_assets();
		} catch ( Throwable $error ) {
			throw new RuntimeException( 'Synthetic bootstrap failed at ' . basename( $error->getFile() ) . ':' . $error->getLine() . ': ' . $error->getMessage(), 0, $error );
		}
		$inline = wp_scripts()->get_data( 'free-library-react', 'before' );
		$config = null;
		foreach ( is_array( $inline ) ? $inline : array() as $script ) {
			if ( is_string( $script ) && preg_match( '/^var freeLibrarySettings = (.+);$/s', $script, $matches ) ) {
				$config = json_decode( $matches[1], true );
			}
		}
		editorial_rehearsal_assert( is_array( $config ) && true === $config['is_logged_in'] && $users['owner'] === $config['user_id'], 'The real WordPress bootstrap must preserve boolean and integer account identity.' );
		foreach ( array( 'item', 'collection', 'item' ) as $position => $kind ) {
			$table = 'item' === $kind ? $items : $collections;
			$seed  = array(
				'title'         => 'Synthetic notification fixture',
				'slug'          => 'notification-' . bin2hex( random_bytes( 8 ) ),
				'author_id'     => $users['owner'],
				'visibility'    => 'private',
				'date_created'  => '2026-01-01 00:00:00',
				'date_modified' => '2026-01-01 00:00:00',
			);
			if ( 'item' === $kind ) {
				$seed['status']     = 'private';
				$seed['extra_data'] = '{}';
			}
			editorial_rehearsal_assert( 1 === $db->insert( $table, $seed ) && '' === $db->last_error, 'Native notification entity seed failed.' );
			$entities[ $position ] = array( $kind, (int) $db->insert_id, $table );
		}
		[ , $item_id ]       = $entities[0];
		[ , $collection_id ] = $entities[1];
		[ , $failure_id ]    = $entities[2];
		editorial_rehearsal_assert(
			1 === $db->insert(
				$grants,
				array(
					'entity_type' => 'item',
					'entity_id'   => $item_id,
					'user_id'     => $users['race'],
					'date_shared' => '2026-01-01 00:00:00',
				)
			),
			'Historical grant seed failed.'
		);
		$historical_id = (int) $db->insert_id;
		Free_Library_Database::instance()->create_tables();
		editorial_rehearsal_assert( $initial_outbox === $rows( $outbox ), 'Schema upgrade backfilled historical invitations.' );
		$result      = $share( 'item', $item_id, array( $users['owner'], $users['generic'], $users['race'] ) );
		$item_event  = $grant_id( 'item', $item_id, $users['generic'] );
		$event_ids[] = $item_event;
		editorial_rehearsal_assert(
			array(
				'id'            => $item_id,
				'token_changed' => false,
			) === $result,
			'Native item sharing receipt changed.'
		);
		$result           = $share( 'collection', $collection_id, array( $users['generic'] ) );
		$collection_event = $grant_id( 'collection', $collection_id, $users['generic'] );
		$event_ids[]      = $collection_event;
		editorial_rehearsal_assert( array( 'id' => $collection_id ) === $result, 'Native collection sharing receipt changed.' );
		$after_share = $rows( $outbox );
		editorial_rehearsal_assert( count( $after_share ) === count( $initial_outbox ) + 2 && ! in_array( (string) $historical_id, array_column( $after_share, 'id' ), true ), 'Native grants did not create exactly two new incarnation events.' );
		foreach ( $after_share as $job ) {
			if ( in_array( (int) $job['id'], $event_ids, true ) ) {
				editorial_rehearsal_assert( Free_Library_Share_Notification_Store::valid_row( $job ) && 11 === count( $job ) && 'pending' === $job['state'] && (int) $job['sender_id'] === $users['owner'], 'Native notification row is malformed or contains non-contract data.' );
			}
		}
		$share( 'item', $item_id, array( $users['generic'], $users['race'] ) );
		$share( 'collection', $collection_id, array( $users['generic'] ) );
		editorial_rehearsal_assert( $after_share === $rows( $outbox ), 'Repeat sharing replayed notification events.' );
		$before_failure = array( $rows( $items ), $rows( $grants ), $rows( $outbox ) );
		$fault_hits     = 0;
		$reject         = static function ( string $sql ) use ( $outbox, &$fault_hits ): string {
			if ( 1 === preg_match( '/^INSERT INTO `?' . preg_quote( $outbox, '/' ) . '`?\s/i', $sql ) ) {
				++$fault_hits;
				return 'INSERT INTO deliberately_absent_notification_rehearsal_table VALUES (1)';
			}
			return $sql;
		};
		add_filter( 'query', $reject );
		$failed = $share( 'item', $failure_id, array( $users['generic'] ) );
		remove_filter( 'query', $reject );
		$reject = null;
		editorial_rehearsal_assert( 1 === $fault_hits && is_wp_error( $failed ) && 'rolled_back' === ( $failed->get_error_data()['transaction_outcome'] ?? null ), 'Actual outbox INSERT failure did not prove owned rollback.' );
		editorial_rehearsal_assert( array( $rows( $items ), $rows( $grants ), $rows( $outbox ) ) === $before_failure, 'Failed enqueue retained a grant or changed an existing row.' );
		editorial_rehearsal_assert( ! is_wp_error( $remove( 'item', $item_id ) ) && ! is_wp_error( $remove( 'collection', $collection_id ) ), 'Native revocation failed.' );
		editorial_rehearsal_assert( null === Free_Library_Share_Notification_Access::resolve( $item_event ) && null === Free_Library_Share_Notification_Access::resolve( $collection_event ), 'Revoked exact grants still resolve for delivery.' );
		Free_Library_Share_Notification_Queue::process();
		$cancelled = $rows( $outbox );
		foreach ( $cancelled as $job ) {
			if ( in_array( (int) $job['id'], $event_ids, true ) ) {
				editorial_rehearsal_assert( 'cancelled' === $job['state'] && 'pending' === $job['email_status'] && 'pending' === $job['in_app_status'] && 'pending' === $job['push_status'], 'Revocation did not cancel before all transports.' );
			}
		}
		editorial_rehearsal_assert( ! is_wp_error( $share( 'item', $item_id, array( $users['generic'] ) ) ), 'Native regrant failed.' );
		$regrant_event = $grant_id( 'item', $item_id, $users['generic'] );
		$event_ids[]   = $regrant_event;
		editorial_rehearsal_assert( $regrant_event > $item_event && count( $rows( $outbox ) ) === count( $initial_outbox ) + 3, 'Regrant reused its revoked incarnation or omitted the new event.' );
		editorial_rehearsal_assert( ! is_wp_error( $remove( 'item', $item_id ) ), 'Native regrant cleanup revocation failed.' );
		Free_Library_Share_Notification_Queue::process();
		editorial_rehearsal_assert( 0 === $mail_attempts, 'The revoked native fixture attempted real email.' );
		return array(
			'new_events'         => 3,
			'enqueue_fault_hits' => $fault_hits,
			'mail_attempts'      => $mail_attempts,
		);
	} finally {
		if ( null !== $reject ) {
			remove_filter( 'query', $reject );
		}
		remove_filter( 'pre_wp_mail', $block_mail );
		foreach ( $event_ids as $event_id ) {
			editorial_rehearsal_assert( false !== $db->delete( $outbox, array( 'id' => $event_id ) ), 'Native event cleanup failed.' );
		}
		foreach ( $entities as [ $kind, $id, $table ] ) {
			editorial_rehearsal_assert(
				false !== $db->delete(
					$grants,
					array(
						'entity_type' => $kind,
						'entity_id'   => $id,
					)
				) && false !== $db->delete(
					$table,
					array( 'id' => $id )
				),
				'Native grant/entity cleanup failed.'
			);
		}
		wp_set_current_user( $original_principal );
	}
}
