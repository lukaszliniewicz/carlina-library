<?php
/**
 * Captured edit-read context and whole-tree canonical admission.
 *
 * The existing metadata fixture supplies deterministic ports, not a WordPress
 * installation or a database connection. Real authority has separate native proof.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

$GLOBALS['item_read_policy_fixture_only'] = true;
require_once __DIR__ . '/item-read-policy-boundary-regression.php';
unset( $GLOBALS['item_read_policy_fixture_only'] );

/**
 * Prepare an explicitly admitted root with a finite two-level native row tree.
 *
 * @return array{Free_Library_Item_Read_Service,Item_Read_Policy_DB}
 */
function item_edit_context_fixture(): array {
	item_read_policy_reset();
	$GLOBALS['item_read_policy_state']['user_id']    = 17;
	$GLOBALS['item_read_policy_state']['edit_allow'] = true;
	$db                            = $GLOBALS['wpdb'];
	$db->item                      = item_read_policy_item(
		array(
			'author_id'  => 17,
			'visibility' => 'private',
		)
	);
	$child                         = (array) item_read_policy_item(
		array(
			'id'        => 2,
			'parent_id' => 1,
			'author_id' => 17,
		)
	);
	$child['native_policy_canary'] = 'raw row, not a presentation field';
	$db->children                  = array( $child );
	$db->children_by_parent[2]     = array(
		(array) item_read_policy_item(
			array(
				'id'        => 3,
				'parent_id' => 2,
				'author_id' => 17,
			)
		),
	);
	foreach ( array( 2, 3 ) as $identity ) {
		$db->child_types[] = (object) array(
			'item_id'           => $identity,
			'term_id'           => $identity + 10,
			'slug'              => 'chapter',
			'logical_archetype' => 'unit',
			'media_type'        => 'document',
		);
	}
	return array( new Free_Library_Item_Read_Service(), $db );
}

/**
 * Require a finite failure without a partial payload.
 *
 * @param mixed  $result Actual read outcome.
 * @param string $code Expected finite code.
 * @param int    $status Expected HTTP status.
 * @return void
 */
function item_edit_context_refused( $result, string $code, int $status ): void {
	item_read_policy_assert(
		$result instanceof WP_Error && $code === $result->get_error_code() && array( 'status' => $status ) === $result->get_error_data(),
		'An edit refusal has the exact finite error and no partial root or child data.'
	);
}

list( $service, $database ) = item_edit_context_fixture();
$seen                       = array();
$GLOBALS['item_read_policy_state']['edit_hook'] = static function ( $row, $actor ) use ( &$seen ): bool {
	$identity = is_array( $row ) ? (int) $row['id'] : (int) $row->id;
	$seen[]   = array( $identity, $actor );
	if ( 2 === $identity ) {
		item_read_policy_assert( is_array( $row ) && 'raw row, not a presentation field' === ( $row['native_policy_canary'] ?? null ), 'Child authority receives its original physical preimage.' );
	}
	return true;
};
$complete                                       = $service->get_item_for_edit( 1 );
item_read_policy_assert( is_array( $complete ) && 2 === ( $complete['structure'][0]['id'] ?? null ) && 3 === ( $complete['structure'][0]['structure'][0]['id'] ?? null ), 'All admitted levels retain their original order and structure.' );
item_read_policy_assert( in_array( array( 2, 17 ), $seen, true ) && in_array( array( 3, 17 ), $seen, true ), 'Every included descendant uses the captured explicit actor.' );
item_read_policy_assert( ! isset( $complete['structure'][0]['native_policy_canary'] ), 'Policy preimages do not broaden the emitted field mask.' );

foreach ( array( 1, 2, 3 ) as $denied_identity ) {
	list( $service, $database )                     = item_edit_context_fixture();
	$GLOBALS['item_read_policy_state']['edit_deny'] = array( $denied_identity );
	item_edit_context_refused( $service->get_item_for_edit( 1 ), 'rest_forbidden', 403 );
	$blocked_version_query = 'FROM wp_free_library_item_versions WHERE item_id = ' . $denied_identity . ' ORDER BY id ASC';
	item_read_policy_assert( array() === array_filter( $database->queries, static fn( $query ) => false !== strpos( free_library_test_sql_unquote_identifiers( $query ), $blocked_version_query ) ), 'A refused row cannot disclose its version fields.' );
}

foreach ( array( 'periodical-issue', 'missing-type' ) as $exclusion ) {
	list( $service, $database )                     = item_edit_context_fixture();
	$GLOBALS['item_read_policy_state']['edit_deny'] = array( 2 );
	if ( 'missing-type' === $exclusion ) {
		$database->child_types = array();
	} else {
		$database->child_types[0]->slug = 'periodical-issue';
	}
	$result = $service->get_item_for_edit( 1 );
	item_read_policy_assert( is_array( $result ) && array() === $result['structure'] && array() === $result['auxiliary'], 'Established excluded rows stay outside edit authority and projection.' );
}

foreach ( array( 'principal', 'driver', 'throw' ) as $fault ) {
	list( $service, $database )                     = item_edit_context_fixture();
	$GLOBALS['item_read_policy_state']['edit_hook'] = static function ( $row, $actor ) use ( $fault ): bool {
		$identity = is_array( $row ) ? (int) $row['id'] : (int) $row->id;
		item_read_policy_assert( 17 === $actor, 'Authority never substitutes a later actor.' );
		if ( 2 === $identity ) {
			if ( 'principal' === $fault ) {
				$GLOBALS['item_read_policy_state']['user_id'] = 99;
			} elseif ( 'driver' === $fault ) {
				$GLOBALS['wpdb'] = new stdClass(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Controlled synthetic origin fault; the original port is restored in finally.
			} else {
				throw new RuntimeException( 'Synthetic authority unavailable.' );
			}
		}
		return true;
	};
	try {
		item_edit_context_refused( $service->get_item_for_edit( 1 ), 'catalogue_unavailable', 503 );
	} finally {
		$GLOBALS['wpdb']                              = $database; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the exact synthetic port after the owned fault.
		$GLOBALS['item_read_policy_state']['user_id'] = 17;
	}
	item_read_policy_assert( array() === array_filter( $database->queries, static fn( $query ) => false !== strpos( free_library_test_sql_unquote_identifiers( $query ), 'FROM wp_free_library_item_versions WHERE item_id = 2 ORDER BY id ASC' ) ), 'Lost child authority cannot advance to its media read.' );
}

list( $service, $database )                      = item_edit_context_fixture();
$GLOBALS['item_read_policy_state']['edit_allow'] = false;
$media = $service->get_item_media_context_for_edit( 1 );
item_read_policy_assert( is_array( $media ) && false === ( $media['can_edit'] ?? null ) && ! array_key_exists( 'structure', $media ), 'Caller-authorized root media retains its separate operation authority.' );
item_read_policy_assert( array() === array_filter( $database->queries, static fn( $query ) => false !== strpos( $query, 'WHERE parent_id' ) ), 'The root-media path does not probe children.' );
item_edit_context_refused( $service->get_item_for_edit( 1 ), 'rest_forbidden', 403 );

list( $service, $database ) = item_edit_context_fixture();
$context                    = Free_Library_Item_Edit_Read_Context::capture();
item_read_policy_assert( $context instanceof Free_Library_Item_Edit_Read_Context, 'A stable native port and actor can be captured.' );
$GLOBALS['item_read_policy_state']['principal_hook'] = static function (): void {
	$GLOBALS['wpdb'] = new stdClass(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Controlled synthetic origin fault; the original port is restored in finally.
};
try {
	item_edit_context_refused( $context->guard(), 'catalogue_unavailable', 503 );
	item_read_policy_assert( $context->database() === $database, 'An actor lookup cannot replace the captured port.' );
} finally {
	$GLOBALS['wpdb']                                     = $database; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the exact synthetic port after the owned fault.
	$GLOBALS['item_read_policy_state']['principal_hook'] = null;
}

foreach ( array( 'get_item_for_edit', 'get_item_media_context_for_edit' ) as $read_method ) {
	foreach ( array( false, true ) as $with_drift ) {
		list( $service, $database )                        = item_edit_context_fixture();
		$expected_throw                                    = new RuntimeException( 'Original database callback failure.' );
		$GLOBALS['item_read_policy_state']['db_read_hook'] = static function () use ( $with_drift, $expected_throw ): void {
			if ( $with_drift ) {
				$GLOBALS['wpdb'] = new stdClass(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Controlled synthetic origin fault; the original port is restored in finally.
			}
			throw $expected_throw;
		};
		try {
			$result = $service->$read_method( 1 );
			item_read_policy_assert( $with_drift, 'A stable database exception is not converted into success or a different error.' );
			item_edit_context_refused( $result, 'catalogue_unavailable', 503 );
		} catch ( RuntimeException $actual_throw ) {
			item_read_policy_assert( ! $with_drift && $actual_throw === $expected_throw, 'Both public edit boundaries preserve the original stable database exception.' );
		} finally {
			$GLOBALS['wpdb']                                   = $database; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the exact synthetic port after the owned fault.
			$GLOBALS['item_read_policy_state']['db_read_hook'] = null;
		}
	}
}

list( $service, $database ) = item_edit_context_fixture();
$GLOBALS['wpdb']            = new stdClass(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Controlled synthetic origin fault; the original port is restored in finally.
try {
	item_edit_context_refused( $service->get_item_for_edit( 1 ), 'catalogue_unavailable', 503 );
} finally {
	$GLOBALS['wpdb'] = $database; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the exact synthetic port after the owned fault.
}

foreach ( array( 'get_item_for_edit', 'get_item_media_context_for_edit' ) as $read_method ) {
	list( $service, $database ) = item_edit_context_fixture();

	$database->item = (array) $database->item;
	item_edit_context_refused( $service->$read_method( 1 ), 'catalogue_unavailable', 503 );
}

foreach ( array( false, true ) as $authority_result ) {
	list( $service, $database ) = item_edit_context_fixture();

	$GLOBALS['item_read_policy_state']['edit_hook'] = static function ( $row ) use ( $database, $authority_result ): bool {
		if ( is_array( $row ) && 2 === (int) $row['id'] ) {
			$database->last_error = 'Synthetic private authority SQL failure.';
			return $authority_result;
		}
		return true;
	};
	item_edit_context_refused( $service->get_item_for_edit( 1 ), 'catalogue_unavailable', 503 );
}

foreach ( array( 'get_item_for_edit', 'get_item_media_context_for_edit' ) as $read_method ) {
	foreach ( array( 'edit', 'delete', 'share' ) as $capability ) {
		list( $service, $database ) = item_edit_context_fixture();

		$root_checks                                    = 0;
		$GLOBALS['item_read_policy_state']['edit_hook'] = static function ( $row ) use ( $database, $capability, $read_method, &$root_checks ): bool {
			if ( is_object( $row ) && 1 === (int) $row->id ) {
				++$root_checks;
				$capability_call = 'get_item_for_edit' === $read_method ? 2 : 1;
				if ( 'edit' === $capability && $root_checks === $capability_call ) {
					$database->last_error = 'Synthetic edit capability SQL failure.';
				}
			}
			return true;
		};
		$GLOBALS['item_read_policy_state']['capability_hook'] = static function ( $operation, $row, $actor ) use ( $capability, $database ): bool {
			unset( $row );
			item_read_policy_assert( 17 === $actor, 'Capability observations retain the original explicit actor.' );
			if ( $operation === $capability ) {
				$database->last_error = 'Synthetic capability SQL failure.';
			}
			return false;
		};
		item_edit_context_refused( $service->$read_method( 1 ), 'catalogue_unavailable', 503 );
	}
}

echo "Item edit-read context regression passed.\n";
