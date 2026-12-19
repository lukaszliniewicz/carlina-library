<?php
/**
 * Host-only Google token coordinator regression execution.
 *
 * @package FreeLibrary
 */

require_once __DIR__ . '/fixtures/google-token-coordinator-runtime.php';

$drive_key   = 'free_library_google_refresh_lock_drive';
$youtube_key = 'free_library_google_refresh_lock_youtube';
$cache_key   = 'free_library_google_access_token_drive';
$database    = google_token_context();
google_token_assert( null === Free_Library_Google_Token_Coordinator::get_cached_access_token( 'drive' ), 'Absent access cache returns null.' );
foreach ( array( null, false, '', array(), array( 'access_token' => '' ) ) as $token ) {
	google_token_assert( false === Free_Library_Google_Token_Coordinator::store_access_token( 'drive', $token ), 'Invalid access tokens retain false acknowledgment.' );
}
$token = array(
	'access_token'  => 'synthetic-access',
	'created'       => time(),
	'expires_in'    => 3600,
	'scope'         => 'fixture',
	'token_type'    => 'Bearer',
	'refresh_token' => 'synthetic-excluded',
	'extra'         => 'excluded',
);
google_token_assert( true === Free_Library_Google_Token_Coordinator::store_access_token( 'drive', $token ) && 3540 === $GLOBALS['google_token_ttls'][ $cache_key ], 'Existing lifetime and TTL margin remain unchanged.' );
google_token_assert( array_diff_key( $token, array_flip( array( 'refresh_token', 'extra' ) ) ) === Free_Library_Google_Token_Coordinator::get_cached_access_token( null ), 'Only permitted token fields are cached and non-YouTube selectors retain Drive normalization.' );
google_token_assert( null === Free_Library_Google_Token_Coordinator::get_cached_access_token( 'youtube' ), 'YouTube and Drive access caches remain isolated.' );
$GLOBALS['google_token_transients'][ $cache_key ]['created'] = time() - 7200;
google_token_assert( null === Free_Library_Google_Token_Coordinator::get_cached_access_token( 'drive' ), 'Expired cached tokens remain unavailable.' );
Free_Library_Google_Token_Coordinator::store_access_token(
	'drive',
	array(
		'access_token' => 'minimum',
		'expires_in'   => 1,
	)
);
google_token_assert( 60 === $GLOBALS['google_token_ttls'][ $cache_key ] && null === Free_Library_Google_Token_Coordinator::get_cached_access_token( 'drive' ), 'Minimum lifetime and freshness margin preserve existing behavior.' );
$GLOBALS['google_token_transient_ack'] = false;
google_token_assert( false === Free_Library_Google_Token_Coordinator::store_access_token( 'youtube', $token ), 'Native transient write failure passes through.' );
unset( $GLOBALS['google_token_transient_ack'] );

$owner = Free_Library_Google_Token_Coordinator::acquire_refresh_lock( 'drive' );
google_token_assert( '' !== $owner && isset( $database->images->rows[ $drive_key ] ) && ! $database->suppressed, 'A clean initial insert grants exactly one bounded lease and restores suppression.' );
$first = $database->images->rows[ $drive_key ];
google_token_assert( '' === Free_Library_Google_Token_Coordinator::acquire_refresh_lock( 'drive' ) && $first === $database->images->rows[ $drive_key ], 'Initial contention does not upsert or grant a second owner.' );
$youtube_owner = Free_Library_Google_Token_Coordinator::acquire_refresh_lock( 'youtube' );
google_token_assert( '' !== $youtube_owner && $youtube_owner !== $owner && isset( $database->images->rows[ $youtube_key ] ), 'Service leases are independent.' );
Free_Library_Google_Token_Coordinator::release_refresh_lock( 'youtube', $owner );
Free_Library_Google_Token_Coordinator::release_refresh_lock( 'drive', 'unknown-owner' );
Free_Library_Google_Token_Coordinator::release_refresh_lock( 'drive', array() );
google_token_assert( $first === $database->images->rows[ $drive_key ] && isset( $database->images->rows[ $youtube_key ] ), 'Wrong owner/service cannot consume another grant or delete its marker.' );
Free_Library_Google_Token_Coordinator::clear( 'drive' );
google_token_assert( ! isset( $GLOBALS['google_token_transients'][ $cache_key ] ) && $first === $database->images->rows[ $drive_key ] && isset( $database->images->rows[ $youtube_key ] ), 'Clearing cached access cannot delete either active refresh lock.' );
Free_Library_Google_Token_Coordinator::release_refresh_lock( 'drive', $owner );
google_token_assert( ! isset( $database->images->rows[ $drive_key ] ) && isset( $database->images->rows[ $youtube_key ] ), 'Releasing one exact grant preserves the other service.' );
Free_Library_Google_Token_Coordinator::release_refresh_lock( 'youtube', $youtube_owner );
google_token_assert( ! isset( $database->images->rows[ $youtube_key ] ), 'Its separate local grant can subsequently release YouTube.' );

foreach ( array(
	null,
	false,
	'',
	'opaque-marker',
	array(),
	array(
		'owner'      => '',
		'expires_at' => 0,
	),
	array(
		'owner'      => 7,
		'expires_at' => 0,
	),
	array(
		'owner'      => 'older',
		'expires_at' => '0',
	),
	array(
		'owner'      => 'older',
		'expires_at' => -1,
	),
	array(
		'owner'      => 'older',
		'expires_at' => 0,
		'extra'      => 'unknown',
	),
	array(
		'owner'      => 'older',
		'expires_at' => 1.0,
	),
	array(
		'owner'      => 'older',
		'expires_at' => time() + 600,
	),
) as $marker ) {
	$database                             = google_token_context();
	$preimage                             = serialize( $marker );
	$database->images->rows[ $drive_key ] = $preimage;
	google_token_assert( '' === Free_Library_Google_Token_Coordinator::acquire_refresh_lock( 'drive' ) && $preimage === $database->images->rows[ $drive_key ] && ! isset( $database->calls['query_replace'] ), 'Malformed or unexpired markers are retained without takeover.' );
}
$database                             = google_token_context();
$expired                              = serialize(
	array(
		'owner'      => 'expired',
		'expires_at' => time() - 600,
	)
);
$database->images->rows[ $drive_key ] = $expired;
$GLOBALS['google_token_option_cache'] = array(
	$drive_key   => serialize(
		array(
			'owner'      => 'stale',
			'expires_at' => time() + 600,
		)
	),
	'alloptions' => array( $drive_key => $expired ),
	'notoptions' => array( $drive_key => true ),
);
$owner                                = Free_Library_Google_Token_Coordinator::acquire_refresh_lock( 'drive' );
google_token_assert( '' !== $owner && $expired !== $database->images->rows[ $drive_key ] && 1 === $database->calls['query_replace'], 'One binary compare-replace recovers a valid expired marker despite stale cache views.' );
$replacement = array_values( array_filter( $database->prepared, static fn( array $bound ): bool => 'replace' === $bound['operation'] ) )[0];
google_token_assert( str_contains( $replacement['template'], 'CAST(option_value AS BINARY)=CAST(%s AS BINARY)' ) && array( 'wp_options', $database->images->rows[ $drive_key ], 'no', $drive_key, $expired ) === $replacement['args'], 'Takeover binds the full exact serialized preimage, new payload and autoload=no.' );
google_token_assert( array( array( $drive_key, 'options' ), array( 'notoptions', 'options' ), array( 'alloptions', 'options' ), array( $drive_key, 'options' ), array( 'notoptions', 'options' ), array( 'alloptions', 'options' ) ) === $GLOBALS['google_token_evictions'], 'Contention and compare-replace each evict all three option cache views.' );
$successor                            = serialize(
	array(
		'owner'      => 'successor',
		'expires_at' => time() + 600,
	)
);
$database->images->rows[ $drive_key ] = $successor;
Free_Library_Google_Token_Coordinator::release_refresh_lock( 'drive', $owner );
google_token_assert( $successor === $database->images->rows[ $drive_key ], 'A stale same-request grant cannot delete a successor.' );
$before = count( $database->queries );
Free_Library_Google_Token_Coordinator::release_refresh_lock( 'drive', $owner );
google_token_assert( count( $database->queries ) === $before, 'A release consumes only its selected context and cannot retry an old grant.' );

foreach ( array( 'insert', 'replace', 'delete' ) as $operation ) {
	$database = google_token_context();
	$observer = new wpdb( $database->images );
	if ( 'replace' === $operation ) {
		$database->images->rows[ $drive_key ] = serialize(
			array(
				'owner'      => 'expired',
				'expires_at' => 0,
			)
		);
	}
	$owner = 'delete' === $operation ? Free_Library_Google_Token_Coordinator::acquire_refresh_lock( 'drive' ) : '';
	$other = '';
	$database->callbacks[ 'query_' . $operation ][1] = static function ( wpdb $original ) use ( $observer, $drive_key, $operation, &$other ): void {
		if ( 'delete' === $operation ) {
			$original->images->rows[ $drive_key ] = serialize(
				array(
					'owner'      => 'expired-before-successor',
					'expires_at' => 0,
				)
			);
		}
		wpdb::bind( $observer );
		$other = Free_Library_Google_Token_Coordinator::acquire_refresh_lock( 'drive' );
		wpdb::bind( $original );
	};
	if ( 'delete' === $operation ) {
		Free_Library_Google_Token_Coordinator::release_refresh_lock( 'drive', $owner );
	} else {
		$owner = Free_Library_Google_Token_Coordinator::acquire_refresh_lock( 'drive' );
	}
	$physical = unserialize( $database->images->rows[ $drive_key ], array( 'allowed_classes' => false ) );
	google_token_assert( '' !== $other && $other === $physical['owner'] && ( 'delete' === $operation || '' === $owner ), 'One atomic mutation preserves the independently interleaved winner: ' . $operation );
	google_token_assert( ! isset( $GLOBALS['google_token_option_cache']['alloptions'] ) && ! isset( $GLOBALS['google_token_option_cache']['notoptions'] ) && ( ! isset( $GLOBALS['google_token_option_cache'][ $drive_key ] ) || $GLOBALS['google_token_option_cache'][ $drive_key ] === $database->images->rows[ $drive_key ] ), 'A failed compare evicts stale views and permits only a fresh contention read: ' . $operation );
	wpdb::bind( $observer );
	Free_Library_Google_Token_Coordinator::release_refresh_lock( 'drive', $other );
	google_token_assert( ! isset( $observer->images->rows[ $drive_key ] ), 'Only the winning captured observer context may release its lease: ' . $operation );
}


$database                             = google_token_context();
$observer                             = new wpdb( $database->images );
$original_owner                       = Free_Library_Google_Token_Coordinator::acquire_refresh_lock( 'drive' );
$database->images->rows[ $drive_key ] = serialize(
	array(
		'owner'      => $original_owner,
		'expires_at' => 0,
	)
);
wpdb::bind( $observer );
$observer_owner = Free_Library_Google_Token_Coordinator::acquire_refresh_lock( 'drive' );
$successor      = $observer->images->rows[ $drive_key ];
wpdb::bind( $database );
Free_Library_Google_Token_Coordinator::release_refresh_lock( 'drive', $original_owner );
google_token_assert( '' !== $observer_owner && $successor === $database->images->rows[ $drive_key ], 'Two retained request contexts preserve the successor when the stale original is released.' );
wpdb::bind( $observer );
Free_Library_Google_Token_Coordinator::release_refresh_lock( 'drive', $observer_owner );
google_token_assert( ! isset( $observer->images->rows[ $drive_key ] ), 'Consuming the stale original context cannot consume the winning observer context.' );

$database                             = google_token_context();
$owner                                = Free_Library_Google_Token_Coordinator::acquire_refresh_lock( 'drive' );
$changed                              = serialize(
	array(
		'owner'      => $owner,
		'expires_at' => time() + 600,
		'extra'      => 'changed',
	)
);
$database->images->rows[ $drive_key ] = $changed;
Free_Library_Google_Token_Coordinator::release_refresh_lock( 'drive', $owner );
google_token_assert( $changed === $database->images->rows[ $drive_key ], 'Even a matching owner cannot delete a changed complete payload.' );

foreach ( array( 'global', 'table', 'active', 'unknown', 'throw', 'error', 'malformed_error' ) as $fault ) {
	$database                             = google_token_context();
	$database->images->rows[ $drive_key ] = serialize(
		array(
			'owner'      => 'expired',
			'expires_at' => 0,
		)
	);
	$database->faults['get_option'][1]    = $fault;
	google_token_assert( '' === Free_Library_Google_Token_Coordinator::acquire_refresh_lock( 'drive' ) && ! isset( $database->calls['query_replace'] ), 'Contention-read callbacks cannot redirect or borrow a later compare-write: ' . $fault );
	google_token_fences( $database, 'get_option/' . $fault );
}
$database          = google_token_context();
$database->options = '';
google_token_assert( '' === Free_Library_Google_Token_Coordinator::acquire_refresh_lock( 'drive' ) && array() === $database->queries && array() === $database->prepared, 'An empty native options binding cannot fall back to an inferred table.' );

foreach ( array( 'insert', 'replace' ) as $operation ) {
	foreach ( array( 'prepare', 'query' ) as $boundary ) {
		$faults = 'prepare' === $boundary ? array( 'false', 'null', 'boolean', 'float', 'array', 'empty', 'whitespace', 'throw', 'error', 'malformed_error', 'global', 'table', 'active', 'unknown' ) : array( 'false', 'null', 'boolean', 'string', 'float', 'array', 'negative', 'multiple', 'throw', 'error', 'malformed_error', 'global', 'table', 'lost_ack' );
		foreach ( $faults as $index => $fault ) {
			$database             = google_token_context();
			$database->suppressed = 0 === $index % 2;
			$prior                = $database->suppressed;
			if ( 'replace' === $operation ) {
				$database->images->rows[ $drive_key ] = serialize(
					array(
						'owner'      => 'expired',
						'expires_at' => 0,
					)
				);
			}
			$point                         = $boundary . '_' . $operation;
			$database->faults[ $point ][1] = $fault;
			$owner                         = Free_Library_Google_Token_Coordinator::acquire_refresh_lock( 'drive' );
			$label                         = $point . '/' . $fault;
			google_token_assert( '' === $owner && $prior === $database->suppressed, 'Uncertain native acquisition never grants and restores known suppression: ' . $label );
			google_token_fences( $database, $label );
		}
	}
}

foreach ( array( 'active', 'unknown' ) as $state ) {
	$database         = google_token_context();
	$database->$state = true;
	google_token_assert( '' === Free_Library_Google_Token_Coordinator::acquire_refresh_lock( 'drive' ) && array() === $database->prepared && array() === $database->images->rows && $database->$state, 'Inherited active/unknown state refuses acquisition without changing caller work: ' . $state );
	google_token_fences( $database, $state );
}
foreach ( array( 'probe_savepoint', 'probe_release', 'show_errors', 'cache_name', 'cache_notoptions', 'cache_alloptions' ) as $point ) {
	foreach ( array( 'global', 'table', 'active', 'unknown', 'throw' ) as $fault ) {
		$database                      = google_token_context();
		$database->faults[ $point ][1] = $fault;
		google_token_assert( '' === Free_Library_Google_Token_Coordinator::acquire_refresh_lock( 'drive' ), 'Trusted probe/cache state movement cannot establish a grant: ' . $point . '/' . $fault );
		google_token_fences( $database, $point . '/' . $fault );
	}
}
foreach ( array( 3, 6 ) as $suppression_call ) {
	foreach ( array( 'null', 'throw', 'error', 'global', 'table' ) as $fault ) {
		$database = google_token_context();
		$database->faults['suppress'][ $suppression_call ] = $fault;
		google_token_assert( '' === Free_Library_Google_Token_Coordinator::acquire_refresh_lock( 'drive' ), 'Malformed suppression entry/restoration never grants: ' . $suppression_call . '/' . $fault );
		google_token_fences( $database, 'suppression' );
	}
}

foreach ( array( 'active', 'unknown', 'table', 'global', 'false', 'null', 'boolean', 'string', 'float', 'negative', 'throw', 'error', 'lost_ack' ) as $fault ) {
	$database           = google_token_context();
	$owner              = Free_Library_Google_Token_Coordinator::acquire_refresh_lock( 'drive' );
	$preimage           = $database->images->rows[ $drive_key ];
	$database->queries  = array();
	$database->prepared = array();
	$database->calls    = array();
	if ( in_array( $fault, array( 'active', 'unknown' ), true ) ) {
		$database->$fault = true;
	} elseif ( 'global' === $fault ) {
		wpdb::bind( new wpdb() );
	} elseif ( 'table' === $fault ) {
		$database->options = 'other_options';
	} else {
		$database->faults['query_delete'][1] = $fault;
	}
	Free_Library_Google_Token_Coordinator::release_refresh_lock( 'drive', $owner );
	if ( in_array( $fault, array( 'active', 'unknown', 'table', 'global' ), true ) ) {
		google_token_assert( $preimage === $database->images->rows[ $drive_key ] && array() === $database->prepared, 'Unavailable original context retains the lease without destructive SQL: ' . $fault );
	}
	google_token_fences( $database, 'release/' . $fault );
	$before = count( $database->queries );
	Free_Library_Google_Token_Coordinator::release_refresh_lock( 'drive', $owner );
	google_token_assert( count( $database->queries ) === $before, 'Uncertain release never retries or compensates: ' . $fault );
}

fwrite( STDOUT, 'Google token coordinator regression passed (' . $GLOBALS['google_token_assertions'] . " assertions).\n" );
