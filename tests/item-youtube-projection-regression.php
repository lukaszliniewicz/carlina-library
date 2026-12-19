<?php
// Reuse the existing real-writer harness; all data and media effects remain disposable stubs.
require __DIR__ . '/item-write-visibility-containment-regression.php';
$GLOBALS['editorial_writer_authorized'] = true;

/**
 * Reset the real-writer harness with explicitly selected stored/canonical state.
 *
 * @param array       $rows Canonical versions.
 * @param string|null $old Literal stored alias.
 * @return Visibility_Containment_DB
 */
function youtube_projection_case( $rows = array(), $old = null ) {
	visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'public' ) );
	$db                   = $GLOBALS['wpdb'];
	$db->item->youtube_id = $old;
	$db->versions         = $rows;
	return $db;
}
function youtube_projection_row( $extra = array() ) {
	return (object) array_merge(
		array(
			'id'               => 7,
			'item_id'          => 501,
			'source_type'      => 'youtube',
			'source_value'     => 'new-video',
			'version_role'     => 'main',
			'readiness_status' => 'ready',
			'is_primary'       => 0,
			'provider_managed' => 0,
		),
		$extra
	);
}
function youtube_projection_save( $payload = array() ) {
	return visibility_run_primary_save_logic(
		$GLOBALS['writer'],
		$GLOBALS['primary_save_logic'],
		array_merge(
			array(
				'item_id' => 501,
				'title'   => 'Metadata preceding compatibility stage',
			),
			$payload
		)
	);
}
function youtube_projection_assert( $condition, $message ) {
	$GLOBALS['youtube_projection_assertions'] = ( $GLOBALS['youtube_projection_assertions'] ?? 0 ) + 1;
	visibility_containment_assert( $condition, $message );
}
/**
 * Assert the finite save failure and its phase-specific cache effects.
 *
 * @param WP_Error $result Save failure.
 * @param bool     $partial Whether primary metadata may have persisted.
 * @return void
 */
function youtube_projection_error( $result, $partial = true ) {
	youtube_projection_assert( visibility_containment_error_is( $result, 'media_compatibility_save_failed' ), 'compatibility failure has finite code (actual ' . ( is_wp_error( $result ) ? $result->get_error_code() : get_debug_type( $result ) ) . ', call line ' . ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 1 )[0]['line'] ?? 0 ) . ')' );
	$expected_data = array(
		'status'  => 500,
		'item_id' => 501,
	);
	if ( $partial ) {
		$expected_data = visibility_expected_recovery_data( $expected_data, 501, 'save' );
	}
	youtube_projection_assert(
		$expected_data === $result->get_error_data() && 'The video attachment changes could not be saved.' === $result->get_error_message(),
		'compatibility error carries finite message/status/item without database diagnostics'
	);
	youtube_projection_assert( $partial ? $GLOBALS['visibility_cache_bumps'] > 0 : 0 === $GLOBALS['visibility_cache_bumps'], $partial ? 'partial item save invalidates public cache' : 'failed canonical preimage has no cache effect' );
}
/**
 * Preserve a healthy preimage read before a selected later fault.
 *
 * @param object   $db Synthetic database.
 * @param callable $normal Healthy query implementation.
 * @return mixed Healthy query result.
 */
function youtube_projection_pass( $db, $normal ) {
	return $normal();
}
class Youtube_Private_Row {
	public $id               = 7;
	private $item_id         = 501;
	public $source_type      = 'youtube';
	public $source_value     = 'new-video';
	public $version_role     = 'main';
	public $readiness_status = 'ready';
}
$projection_input = array( youtube_projection_row() );
foreach ( array(
	'youtube_id'      => null,
	'item_youtube_id' => '',
	'both'            => array(
		'youtube_id'      => '0',
		'item_youtube_id' => null,
	),
	'nested'          => array( 'structure' => array( array( 'item_youtube_id' => array( 'invalid' ) ) ) ),
) as $case => $legacy_fields ) {
	foreach ( array( 'create_item', 'update_item' ) as $operation ) {
		$db            = youtube_projection_case( $projection_input );
		$payload       = array_merge( array( 'title' => 'Rejected legacy media input' ), is_array( $legacy_fields ) ? $legacy_fields : array( $case => $legacy_fields ) );
		$decode_calls  = (int) ( $GLOBALS['visibility_decode_calls'] ?? 0 );
		$result        = 'create_item' === $operation ? $writer->create_item( $payload ) : $writer->update_item( 501, $payload );
		$expected_path = 'nested' === $case
			? 'structure.0.item_youtube_id'
			: ( 'both' === $case ? 'youtube_id' : $case );
		youtube_projection_assert(
			is_wp_error( $result )
				&& 'rest_legacy_media_input' === $result->get_error_code()
				&& 'Use canonical media versions and explicit deletion IDs.' === $result->get_error_message()
				&& array(
					'status'     => 400,
					'field_path' => $expected_path,
				) === $result->get_error_data(),
			$operation . ' rejects ' . $case . ' aliases through the public writer boundary'
		);
		youtube_projection_assert( (int) ( $GLOBALS['visibility_decode_calls'] ?? 0 ) === $decode_calls, $operation . ' refuses aliases before decoding input' );
		youtube_projection_assert(
			0 === $db->insert_calls && array() === $db->updates && array() === $db->youtube_queries
				&& array() === $GLOBALS['visibility_media_deletions'] && 0 === $GLOBALS['visibility_save_versions_calls']
				&& array() === $GLOBALS['visibility_local_calls'] && array() === $GLOBALS['visibility_attachment_calls']
				&& 0 === $GLOBALS['visibility_cache_bumps'],
			$operation . ' alias refusal has no persistence, media, provider, or cache effects'
		);
	}
}

foreach ( array(
	false,
	'error',
	'throw',
	true,
	'0',
	-1,
	2,
	null,
	new WP_Error(
		'raw_db_diagnostic',
		'private provider/SQL diagnostic',
		array(
			'status' => 418,
			'sql'    => 'secret',
		)
	),
	static function ( $db, $normal ) {
		$db->last_result = array();
		return 1; },
	static function ( $db, $normal ) {
		$db->last_result = array( array( 'id' => 7 ) );
		return 1; },
	static function ( $db, $normal ) {
		$db->last_result = array( new Youtube_Private_Row() );
		return 1; },
) as $fault ) {
	foreach ( array( 'preimage', 'projection' ) as $phase ) {
		$db                               = youtube_projection_case( $projection_input );
		$before                           = wp_json_encode( array( $db->item, $db->versions ) );
		$db->youtube_faults['projection'] = 'preimage' === $phase ? array( $fault ) : array( 'youtube_projection_pass', $fault );
		$db->suppress_errors( true );
		youtube_projection_error( youtube_projection_save(), 'projection' === $phase );
		if ( 'preimage' === $phase ) {
			youtube_projection_assert( wp_json_encode( array( $db->item, $db->versions ) ) === $before && array() === $db->updates && 0 === $db->insert_calls && 0 === $GLOBALS['visibility_save_versions_calls'] && array() === $GLOBALS['visibility_media_deletions'] && array() === $GLOBALS['visibility_followup_events'] && array() === $GLOBALS['visibility_local_calls'] && array() === $GLOBALS['visibility_attachment_calls'], 'failed/malformed canonical preimage leaves item, versions, provider and follow-ups unchanged' );
		} else {
			youtube_projection_assert( null === $db->item->youtube_id && 1 === count( $db->updates ), 'failed/malformed current projection read preserves old field and performs only primary metadata update' );
		}
		youtube_projection_assert( true === $db->suppress_errors( false ), $phase . ' read failure restores original suppression' );
	}
}
foreach ( array(
	'id'               => 0,
	'item_id'          => 999,
	'source_type'      => 'url',
	'source_value'     => null,
	'version_role'     => 'subtitle',
	'readiness_status' => 'processing',
) as $field => $value ) {
	$db                               = youtube_projection_case( $projection_input );
	$db->youtube_faults['projection'] = array(
		'youtube_projection_pass',
		static function ( $db, $normal ) use ( $field, $value ) {
			$normal();
			$db->last_result[0]->$field = $value;
			return 1;
		},
	);
	youtube_projection_error( youtube_projection_save() );
	youtube_projection_assert( null === $db->item->youtube_id && 1 === count( $db->updates ), 'wrong projected candidate envelope fails before compatibility write' );
}
foreach ( array( '', '0', 'null', 'undefined', ' NULL ' ) as $value ) {
	$db                               = youtube_projection_case( $projection_input );
	$db->youtube_faults['projection'] = array(
		'youtube_projection_pass',
		static function ( $db, $normal ) use ( $value ) {
			$normal();
			$db->last_result[0]->source_value = $value;
			return 1;
		},
	);
	youtube_projection_error( youtube_projection_save() );
}
// Retirement happens in the primary update, before any canonical mutation.
$db                                 = youtube_projection_case( array( youtube_projection_row( array( 'source_value' => 'old-video' ) ) ), 'old-video' );
$GLOBALS['visibility_media_result'] = false;
$result                             = youtube_projection_save( array( 'versions' => array( array( 'id' => 7 ) ) ) );
youtube_projection_assert( is_wp_error( $result ) && null === $db->item->youtube_id && array_key_exists( 'youtube_id', $db->updates[0]['data'] ), 'required media failure reports partial metadata with an already retired alias' );
foreach ( array( 'bare-video', 'OLD-VIDEO' ) as $old ) {
	$db     = youtube_projection_case( array( youtube_projection_row( array( 'source_value' => 'old-video' ) ) ), $old );
	$before = wp_json_encode( array( $db->item, $db->versions ) );
	$result = youtube_projection_save( array( 'delete_versions' => array( 7 ) ) );
	youtube_projection_assert( visibility_containment_error_is( $result, 'library_youtube_conversion_required' ) && wp_json_encode( array( $db->item, $db->versions ) ) === $before && array() === $db->updates && 0 === $GLOBALS['visibility_save_versions_calls'] && array() === $GLOBALS['visibility_media_deletions'] && array() === $GLOBALS['visibility_followup_events'] && array() === $GLOBALS['visibility_local_calls'] && array() === $GLOBALS['visibility_attachment_calls'] && 0 === $GLOBALS['visibility_cache_bumps'], 'unaccounted or byte-mismatched alias refuses before metadata/media/provider/follow-ups' );
}
foreach ( array(
	false,
	'error',
	'throw',
	true,
	'1',
	0,
	2,
	null,
	static function ( $db, $normal ) {
		$normal();
		$db->last_result[0]->youtube_id = '';
		return 1; },
) as $fault ) {
	$db                             = youtube_projection_case( array( youtube_projection_row( array( 'source_value' => 'old-video' ) ) ), 'old-video' );
	$db->youtube_faults['readback'] = array( $fault );
	$result                         = youtube_projection_save( array( 'delete_versions' => array( 7 ) ) );
	youtube_projection_assert( visibility_containment_error_is( $result, 'library_youtube_retirement_unavailable' ) && null === $db->item->youtube_id && 'Metadata preceding compatibility stage' === $db->item->title && 0 === $GLOBALS['visibility_save_versions_calls'] && array() === $GLOBALS['visibility_media_deletions'] && $GLOBALS['visibility_cache_bumps'] > 0, 'uncertain retirement readback contains media effects and reports persisted partial metadata' );
}
foreach ( array( '', '0', ' NULL ', 'undefined' ) as $old ) {
	$db = youtube_projection_case( array(), $old );
	youtube_projection_assert( 501 === youtube_projection_save() && null === $db->item->youtube_id, 'SQL-ineligible legacy literal retires without invented canonical media' );
}
foreach ( array( 'missing', 'malformed', 'drift' ) as $case ) {
	$db = youtube_projection_case( array( youtube_projection_row( array( 'source_value' => 'old-video' ) ) ), 'old-video' );
	if ( 'missing' === $case ) {
		unset( $db->item->youtube_id ); }
	if ( 'malformed' === $case ) {
		$db->item->youtube_id = 0; }
	if ( 'drift' === $case ) {
		$db->youtube_faults['alias'] = array(
			static function ( $db, $normal ) {
						$normal();
						$db->last_result[0]->youtube_id = ' NULL ';
						$db->last_result[0]->__fl_legacy_valid = 0;
						return 1;
			},
		);
	}
	$result = youtube_projection_save( array( 'delete_versions' => array( 7 ) ) );
	youtube_projection_assert( visibility_containment_error_is( $result, 'library_youtube_retirement_unavailable' ) && array() === $db->updates && 0 === $GLOBALS['visibility_save_versions_calls'] && array() === $GLOBALS['visibility_media_deletions'] && array() === $GLOBALS['visibility_followup_events'], 'missing/malformed/drifting existing alias refuses before any body effect' );
}
// Scheduling depends on the canonical source before and after media persistence.
$first_video  = youtube_projection_row( array( 'source_value' => 'first-video' ) );
$second_video = youtube_projection_row(
	array(
		'id'           => 8,
		'source_value' => 'second-video',
		'version_role' => 'dub',
	)
);
foreach ( array( 'metadata', 'explicit-video', 'subtitle', 'canonical-translated-document', 'primary-change', 'delete-last' ) as $case ) {
	$rows    = 'primary-change' === $case ? array( clone $first_video, clone $second_video ) : array( clone $first_video );
	$db      = youtube_projection_case( $rows, 'primary-change' === $case ? 'second-video' : 'first-video' );
	$payload = array();
	if ( 'explicit-video' === $case ) {
		$payload['versions'] = array( (array) $first_video );
	} elseif ( 'subtitle' === $case ) {
		$payload['versions'] = array(
			array(
				'id'           => 20,
				'version_role' => 'subtitle',
			),
		);
	} elseif ( 'canonical-translated-document' === $case ) {
		$payload['versions'] = array(
			array(
				'id'            => 21,
				'version_role'  => 'translated_document',
				'language_code' => 'de',
			),
		);
	} elseif ( 'primary-change' === $case ) {
		$payload['versions']                     = array(
			array(
				'id'           => 8,
				'is_primary'   => 1,
				'version_role' => 'dub',
			),
		);
		$GLOBALS['visibility_media_save_effect'] = static function ( $item_id, $versions ) {
			youtube_projection_assert( null === $GLOBALS['wpdb']->item->youtube_id, 'alias NULL readback precedes media writes' );
			youtube_projection_assert( 501 === $item_id && 8 === $versions[0]['id'], 'primary selection mutation runs at the writer media stage' );
			$GLOBALS['wpdb']->versions[1]->is_primary = 1;
		};
	} elseif ( 'delete-last' === $case ) {
		$payload['delete_versions'] = array( 7 );
	}
	$result   = youtube_projection_save( $payload );
	$expected = 'delete-last' === $case ? null : ( 'primary-change' === $case ? 'second-video' : 'first-video' );
	$events   = array_values( array_filter( $GLOBALS['visibility_followup_events'], static fn( $event ) => 'subtitle' === $event ) );
	youtube_projection_assert( 501 === $result && null === $db->item->youtube_id, $case . ' retains the exact canonical projection after media persistence' );
	youtube_projection_assert( ( in_array( $case, array( 'metadata', 'delete-last' ), true ) ? 0 : 1 ) === count( $events ), $case . ' schedules only the canonical source or explicit subtitle/media change' );
}
$db = youtube_projection_case( array( clone $first_video, clone $second_video ), 'second-video' );
youtube_projection_assert( 501 === youtube_projection_save() && null === $db->item->youtube_id && ! in_array( 'subtitle', $GLOBALS['visibility_followup_events'], true ), 'accounted nonwinning alias retires without masking canonical metadata-no-work comparison' );
$db = youtube_projection_case();
youtube_projection_assert( ! is_wp_error( youtube_projection_save() ) && null === $db->item->youtube_id, 'clean current absence retains schema NULL' );
youtube_projection_assert( ! array_key_exists( 'youtube_id', $db->updates[0]['data'] ), 'primary UPDATE entirely omits youtube_id' );

// A missing SELECT-* property is admitted only after the physical column is proved absent.
$db                         = youtube_projection_case( array( clone $first_video ) );
$db->youtube_column_present = false;
unset( $db->item->youtube_id );
$result = youtube_projection_save();
youtube_projection_assert( 501 === $result && ! array_key_exists( 'youtube_id', $db->updates[0]['data'] ), 'existing canonical-media item saves against a proved absent alias column without an alias UPDATE' );
youtube_projection_assert( str_starts_with( $db->youtube_queries[0], 'SHOW COLUMNS FROM wp_free_library_items WHERE Field = ' ) && str_starts_with( $db->youtube_queries[1], 'SELECT id FROM wp_free_library_items WHERE id = 501 LIMIT 2' ) && ! str_contains( $db->youtube_queries[1], 'youtube_id' ), 'absent-column save uses fresh schema and identity-only proof' );

$db = youtube_projection_case( array( clone $first_video ) );
unset( $db->item->youtube_id );
$before = wp_json_encode( array( $db->item, $db->versions ) );
$result = youtube_projection_save();
youtube_projection_assert( visibility_containment_error_is( $result, 'library_youtube_retirement_unavailable' ) && array() === $db->updates && wp_json_encode( array( $db->item, $db->versions ) ) === $before && 0 === $GLOBALS['visibility_save_versions_calls'] && array() === $GLOBALS['visibility_media_deletions'] && array() === $GLOBALS['visibility_followup_events'], 'missing cached youtube_id property while the physical column exists refuses before body effects' );
youtube_projection_assert( 1 === count( $db->youtube_queries ) && str_starts_with( $db->youtube_queries[0], 'SHOW COLUMNS ' ), 'present-column refusal does not treat SQL NULL or the missing row property as absence' );

foreach ( array( 'false', 'throw', 'error', 'malformed' ) as $fault ) {
	$db = youtube_projection_case( array( clone $first_video ) );
	unset( $db->item->youtube_id );
	$db->youtube_faults['schema'] = array( $fault );
	$before                       = wp_json_encode( array( $db->item, $db->versions ) );
	$result                       = youtube_projection_save();
	youtube_projection_assert( visibility_containment_error_is( $result, 'library_youtube_retirement_unavailable' ) && array() === $db->updates && wp_json_encode( array( $db->item, $db->versions ) ) === $before && 0 === $GLOBALS['visibility_save_versions_calls'] && array() === $GLOBALS['visibility_media_deletions'] && array() === $GLOBALS['visibility_followup_events'], 'failed/malformed schema read (' . $fault . ') refuses before body effects' );
}
$db = youtube_projection_case( array( clone $first_video ) );
unset( $db->item->youtube_id );
$db->youtube_faults['schema'] = array(
	static function ( $db, $normal ) {
		$normal();
		$db->last_result[0]->Field = 'Youtube_id';
		return 1;
	},
);
$result                       = youtube_projection_save();
youtube_projection_assert( visibility_containment_error_is( $result, 'library_youtube_retirement_unavailable' ) && array() === $db->updates && 0 === $GLOBALS['visibility_save_versions_calls'] && array() === $GLOBALS['visibility_media_deletions'], 'case-variant SHOW identity refuses before body effects' );

foreach ( array( 'false', 'throw', 'error', 'malformed' ) as $fault ) {
	$db                         = youtube_projection_case( array( clone $first_video ) );
	$db->youtube_column_present = false;
	unset( $db->item->youtube_id );
	$db->youtube_faults['identity'] = array( $fault );
	$before                         = wp_json_encode( array( $db->item, $db->versions ) );
	$result                         = youtube_projection_save();
	youtube_projection_assert( visibility_containment_error_is( $result, 'library_youtube_retirement_unavailable' ) && array() === $db->updates && wp_json_encode( array( $db->item, $db->versions ) ) === $before && 0 === $GLOBALS['visibility_save_versions_calls'] && array() === $GLOBALS['visibility_media_deletions'] && array() === $GLOBALS['visibility_followup_events'], 'failed/malformed absent-column item identity (' . $fault . ') refuses before body effects' );
}
$db                         = youtube_projection_case( array( clone $first_video ) );
$db->youtube_column_present = false;
unset( $db->item->youtube_id );
$db->youtube_faults['identity'] = array(
	static function ( $db, $normal ) {
		$normal();
		$db->last_result[0]->youtube_id = null;
		return 1;
	},
);
$result                         = youtube_projection_save();
youtube_projection_assert( visibility_containment_error_is( $result, 'library_youtube_retirement_unavailable' ) && array() === $db->updates && 0 === $GLOBALS['visibility_save_versions_calls'] && array() === $GLOBALS['visibility_media_deletions'], 'malformed absent-column identity carrying a youtube_id field refuses before body effects' );

visibility_reset_primary_write_case( null );
$GLOBALS['wpdb']->versions = array();
$result                    = visibility_run_primary_save_logic( $writer, $primary_save_logic, array( 'title' => 'New default NULL video' ) );
youtube_projection_assert( ! is_wp_error( $result ) && null === $GLOBALS['wpdb']->item->youtube_id && ! array_key_exists( 'youtube_id', $GLOBALS['wpdb']->youtube_insert_payloads[0] ), 'primary INSERT omits field and relies on canonical NULL default' );
// Both the logical selection and its established ordering are exercised through the real writer.
$db = youtube_projection_case(
	array(
		youtube_projection_row(
			array(
				'id'               => 1,
				'source_value'     => 'pending',
				'is_primary'       => 1,
				'readiness_status' => 'processing',
			)
		),
		youtube_projection_row(
			array(
				'id'           => 2,
				'source_value' => 'subtitle',
				'is_primary'   => 1,
				'version_role' => 'subtitle',
			)
		),
		youtube_projection_row(
			array(
				'id'           => 3,
				'source_value' => 'plain-main',
			)
		),
		youtube_projection_row(
			array(
				'id'           => 4,
				'source_value' => 'chosen-dub',
				'version_role' => 'dub',
				'is_primary'   => 1,
			)
		),
		youtube_projection_row(
			array(
				'id'           => 5,
				'source_value' => 'later-main',
				'is_primary'   => 1,
			)
		),
		youtube_projection_row(
			array(
				'id'           => 6,
				'source_value' => 'foreign',
				'item_id'      => 999,
				'is_primary'   => 1,
			)
		),
		youtube_projection_row(
			array(
				'id'           => 8,
				'source_value' => 'url',
				'source_type'  => 'url',
				'is_primary'   => 1,
			)
		),
		youtube_projection_row(
			array(
				'id'           => 9,
				'source_value' => 'undefined',
				'is_primary'   => 1,
			)
		),
	)
);
youtube_projection_assert( ! is_wp_error( youtube_projection_save() ) && null === $db->item->youtube_id, 'ready main/dub candidates follow primary DESC then positive ID ASC' );
youtube_projection_assert( str_contains( $db->youtube_queries[1], 'ORDER BY is_primary DESC, id ASC LIMIT 1 FOR UPDATE' ), 'post-write selection remains bounded and current' );
youtube_projection_assert( ! str_contains( $db->youtube_queries[0], 'FOR UPDATE' ), 'canonical preimage does not acquire a version row lock before the item write' );

$deletion_rows = array(
	youtube_projection_row(
		array(
			'id'               => 10,
			'source_value'     => 'old-video',
			'readiness_status' => 'processing',
			'provider_managed' => 1,
		)
	),
	youtube_projection_row(
		array(
			'id'               => 11,
			'source_value'     => 'old-video',
			'readiness_status' => 'failed',
		)
	),
	youtube_projection_row(
		array(
			'id'           => 12,
			'source_value' => 'old-video',
			'version_role' => 'dub',
		)
	),
	youtube_projection_row(
		array(
			'id'           => 13,
			'source_value' => 'other-video',
		)
	),
	youtube_projection_row(
		array(
			'id'           => 14,
			'source_value' => 'old-video',
			'item_id'      => 999,
		)
	),
	youtube_projection_row(
		array(
			'id'           => 15,
			'source_value' => 'old-video',
			'source_type'  => 'url',
		)
	),
);
foreach ( array( false, null, 1, array(), new WP_Error( 'library_media_has_derived_versions', 'existing authority failure', array( 'status' => 409 ) ) ) as $media_result ) {
	$db                                        = youtube_projection_case( $deletion_rows );
	$GLOBALS['visibility_delete_media_result'] = $media_result;
	$result                                    = youtube_projection_save( array( 'delete_versions' => array( 10 ) ) );
	if ( is_wp_error( $media_result ) ) {
		youtube_projection_assert( $result === $media_result && $GLOBALS['visibility_cache_bumps'] > 0, 'explicit deletion authority WP_Error propagates unchanged and invalidates cache' );
	} else {
		youtube_projection_error( $result );
	}
	youtube_projection_assert( null === $db->item->youtube_id, 'malformed/failed explicit media deletion stops before projection' );
}
// Cover context keeps the existing downstream field and skips all projection I/O.
$db                               = youtube_projection_case( $projection_input, 'old-video' );
$db->youtube_faults['projection'] = array( 'throw' );
$context                          = array(
	'operation'          => 'item_pdf_cover',
	'source_fingerprint' => str_repeat( 'a', 64 ),
	'version_id'         => 7,
);
$result                           = $primary_save_logic->invoke( $writer, array( 'item_id' => 501 ), null, $context );
youtube_projection_assert( ! is_wp_error( $result ) && array() === $db->youtube_queries && 'old-video' === $db->item->youtube_id, 'internal cover context skips projection reads and writes' );
youtube_projection_assert( ! in_array( 'subtitle', $GLOBALS['visibility_followup_events'], true ), 'internal cover context does not schedule subtitle work for the retained legacy field' );
echo "Item YouTube projection regression passed ({$GLOBALS['youtube_projection_assertions']} assertions).\n";
