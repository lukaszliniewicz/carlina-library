<?php
/**
 * Regression for fixed cache completion with retained apply/restore protocol.
 *
 * @package FreeLibrary
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

require __DIR__ . '/youtube-conversion-apply-regression.php';
require __DIR__ . '/../free-library/includes/services/class-free-library-youtube-conversion-command.php';

/**
 * Dispatch the one finite cache fault family around its original effect.
 *
 * @param string           $label Fixed cache effect label.
 * @param callable():mixed $normal Original disposable effect.
 * @return mixed Native result or deliberate uncertainty.
 * @throws RuntimeException For a deliberate effect exception.
 */
function completion_fault( string $label, callable $normal ): mixed {
	$db           = $GLOBALS['wpdb'];
	$db->events[] = $label;
	$fault        = empty( $GLOBALS['completion_faults'][ $label ] ) ? $normal : array_shift( $GLOBALS['completion_faults'][ $label ] );
	if ( is_callable( $fault ) ) {
		return $fault( $db, $normal );
	}
	if ( 'throw' === $fault ) {
		throw new RuntimeException( 'private cache diagnostic' );
	}
	if ( 'error' === $fault ) {
		$result         = $normal();
		$db->last_error = 'private cache diagnostic';
		return $result;
	}
	return $fault;
}

/**
 * Simulate the established bump without any provider, file or extra journal.
 *
 * @return mixed Fixed token or deliberate effect uncertainty.
 */
function free_library_bump_public_cache_version(): mixed {
	++$GLOBALS['completion_bumps'];
	return completion_fault(
		'cache_invalidation',
		static function (): string {
			$db    = $GLOBALS['wpdb'];
			$token = 'completion-' . $GLOBALS['completion_bumps'];
			$db->receipts['free_library_public_cache_version'] = array(
				'option_name'  => 'free_library_public_cache_version',
				'option_value' => $token,
			);
			$GLOBALS['completion_cached_option']               = $token;
			$GLOBALS['completion_object']                      = $token;
			return $token;
		}
	);
}

/**
 * Read the fixed public group through the same passive fault protocol.
 *
 * @return mixed Fixed group or deliberate fault.
 */
function free_library_public_cache_group(): mixed {
	return completion_fault( 'cache_group', static fn(): string => 'free_library_public' );
}

/**
 * Read the option cache independently of native option rows.
 *
 * @param string $name Fixed option name.
 * @param mixed  $fallback Default absent value.
 * @return mixed Controlled cached value.
 */
function get_option( string $name, mixed $fallback = false ): mixed {
	plan_assert( 'free_library_public_cache_version' === $name && '' === $fallback, 'only fixed noncreating cached option proof' );
	return completion_fault( 'cache_get_option', static fn(): mixed => $GLOBALS['completion_cached_option'] );
}

/**
 * Read the fixed object-cache proof.
 *
 * @param string $key Fixed changed key.
 * @param string $group Existing fixed public group.
 * @return mixed Controlled object cache.
 */
function wp_cache_get( string $key, string $group ): mixed {
	plan_assert( 'last_changed' === $key && 'free_library_public' === $group, 'only fixed object-cache proof' );
	return completion_fault( 'cache_object', static fn(): mixed => $GLOBALS['completion_object'] );
}

/**
 * Reset using the unchanged shared native protocol and its admitted connection.
 *
 * The fixed cache option uses only its two SELECT columns in this fake's shared
 * options relation. Core receipts keep their original three-column envelopes.
 *
 * @return Apply_YouTube_DB Shared disposable connection.
 */
function completion_reset(): Apply_YouTube_DB {
	$db = apply_reset();
	$db->receipts['free_library_public_cache_version'] = array(
		'option_name'  => 'free_library_public_cache_version',
		'option_value' => 'previous-cache',
	);
	$GLOBALS['completion_bumps']                       = 0;
	$GLOBALS['completion_faults']                      = array();
	$GLOBALS['completion_cached_option']               = 'previous-cache';
	$GLOBALS['completion_object']                      = 'previous-cache';
	return $db;
}

/**
 * Snapshot only catalogue and immutable core receipt rows, excluding fixed cache.
 *
 * @param Apply_YouTube_DB $db Shared connection.
 * @return array<mixed> Exact persistent core facts.
 */
function completion_core( Apply_YouTube_DB $db ): array {
	return array( $db->items, $db->versions, array_diff_key( $db->receipts, array( 'free_library_public_cache_version' => true ) ) );
}

/**
 * Inject native option faults using the existing shared query queue.
 *
 * Core receipt reads remain untouched. Only the exact two-column cache option
 * row activates this fault, without copying the native query implementation.
 *
 * @param Apply_YouTube_DB $db Shared connection.
 * @param mixed            $fault Native count/envelope/diagnostic fault.
 * @param bool             $after Whether the first cache read remains admitted.
 */
function completion_native_fault( Apply_YouTube_DB $db, mixed $fault, bool $after = false ): void {
	$seen                               = 0;
	$dispatch                           = static function ( Apply_YouTube_DB $db, callable $normal ) use ( $fault, $after, &$seen, &$dispatch ): mixed {
		$result = $normal();
		$rows   = $db->last_result;
		if ( 1 !== count( $rows ) || 'free_library_public_cache_version' !== ( $rows[0]->option_name ?? null ) || ( $after && 0 === $seen++ ) ) {
			$db->apply_faults['receipt_read'][] = $dispatch;
			return $result;
		}
		if ( is_callable( $fault ) ) {
			return $fault( $db, static fn(): int => $result );
		}
		if ( 'throw' === $fault ) {
			throw new RuntimeException( 'private native cache query' );
		}
		if ( 'error' === $fault ) {
			$db->last_error = 'private native cache query';
			return $result;
		}
		return $fault;
	};
	$db->apply_faults['receipt_read'][] = $dispatch;
}

/**
 * Normalize associative ordering alone for exact receipt/result fact comparison.
 *
 * @param mixed $value Original native fact.
 * @return mixed Same values and types, with associative keys ordered.
 */
function completion_facts( mixed $value ): mixed {
	if ( ! is_array( $value ) ) {
		return $value;
	}
	if ( ! array_is_list( $value ) ) {
		ksort( $value );
	}
	foreach ( $value as $key => $entry ) {
		$value[ $key ] = completion_facts( $entry );
	}
	return $value;
}

foreach ( array( 'apply', 'restore' ) as $operation ) {
	$db   = completion_reset();
	$plan = apply_plan();
	if ( 'restore' === $operation ) {
		plan_assert( is_array( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ) ), 'restore completion core setup' );
	}
	$db->events = array();
	$result     = Free_Library_YouTube_Conversion_Command::$operation( $plan, 7 );
	plan_assert( is_array( $result ) && $result['committed'] && $result['cache_completed'] && ! $result['followup_required'] && ! $result['replay'] && 1 === $GLOBALS['completion_bumps'], 'confirmed core success has verified once-only completion' );
	$cache_start = array_search( 'cache_invalidation', $db->events, true );
	plan_assert( array_search( 'commit', $db->events, true ) < $cache_start && array_search( 'release:1114', $db->events, true ) < $cache_start && ! $db->active, 'cache completion begins after core commit and finally lock release' );
	$stored                        = json_decode( array_values( completion_core( $db )[2] )[0]['option_value'], true );
	$expected                      = $stored['result'];
	$expected['cache_completed']   = true;
	$expected['followup_required'] = false;
	if ( 'restore' === $operation ) {
		foreach ( completion_core( $db )[2] as $receipt ) {
			$candidate = json_decode( $receipt['option_value'], true );
			if ( isset( $candidate['apply_receipt_sha256'] ) ) {
				$expected = $candidate['result']; }
		}
		$expected['cache_completed']   = true;
		$expected['followup_required'] = false;
	}
	plan_assert( completion_facts( $expected ) === completion_facts( $result ), 'wrapper preserves all confirmed core facts apart from finite completion fields' );
	$once = completion_core( $db );
	foreach ( $once[2] as $receipt ) {
		plan_assert( true === json_decode( $receipt['option_value'], true )['result']['followup_required'] && ! str_contains( $receipt['option_value'], 'cache_completed' ), 'immutable core receipts retain original follow-up shape' );
	}
	$db->events = array();
	$retry      = Free_Library_YouTube_Conversion_Command::$operation( $plan, 7 );
	plan_assert( is_array( $retry ) && $retry['replay'] && $retry['cache_completed'] && ! $retry['followup_required'] && completion_core( $db ) === $once && 2 === $GLOBALS['completion_bumps'], 'valid replay reproof repeats only cache invalidation' );
	plan_assert( ! array_intersect( array( 'item_update', 'version_insert', 'version_delete', 'receipt_insert' ), $db->events ), 'completed replay writes no catalogue or receipt' );
}

// A concurrent successful completion can replace any admitted cache token.
foreach (
	array(
		'cache_invalidation' => 'after',
		'cache_get_option'   => 'before',
		'cache_object'       => 'before',
	) as $family => $position
) {
	$db                                      = completion_reset();
	$db->suppressed                          = true;
	$db->events                              = array();
	$before_core                             = completion_core( $db );
	$GLOBALS['completion_peer_result']       = null;
	$GLOBALS['completion_faults'][ $family ] = array(
		static function ( Apply_YouTube_DB $db, callable $normal ) use ( $position ): mixed {
			if ( 'after' === $position ) {
				$issued = $normal();
				$GLOBALS['completion_peer_result'] = Free_Library_Public_Cache_Completion::complete();
				return $issued;
			}
			$GLOBALS['completion_peer_result'] = Free_Library_Public_Cache_Completion::complete();
			return $normal();
		},
	);

	$result = Free_Library_Public_Cache_Completion::complete();
	plan_assert( true === $result && true === $GLOBALS['completion_peer_result'], 'overlapping cache completions both verify a superseding admitted token at ' . $family );
	plan_assert( 2 === $GLOBALS['completion_bumps'], 'overlapping cache completions each issue exactly one invalidation at ' . $family );
	plan_assert( completion_core( $db ) === $before_core && ! $db->active && ! $db->unknown && true === $db->suppressed && ! array_intersect( array( 'start', 'commit', 'rollback' ), $db->events ), 'overlapping cache completion leaves core rows, SQL ownership and prior suppression unchanged at ' . $family );
}

// One shared failure matrix exercises direct fixed completion and both wrappers.
$native_faults = array(
	false,
	true,
	'1',
	-1,
	2,
	'error',
	'throw',
	static function ( $db ): int {
		$db->last_result = array();
		return 1; },
	static function ( $db ): int {
		$db->last_result = array( (array) $db->last_result[0] );
		return 1; },
	static function ( $db ): int {
		$db->last_result = array( 1 => $db->last_result[0] );
		return 1; },
	static function ( $db ): int {
		$db->last_result[0]->option_name = 'other';
		return 1; },
	static function ( $db ): int {
		$db->last_result[0]->extra = 'extra';
		return 1; },
	static function ( $db ): int {
		$db->last_result[0]->option_value = null;
		return 1; },
	static function ( $db ): int {
		$db->active = true;
		return 1; },
	static function ( $db ): int {
		$db->unknown = true;
		return 1; },
	static function ( $db ): int {
		$db->last_error = array();
		return 1; },
);
$cases         = array();
foreach ( $native_faults as $fault ) {
	foreach ( array( false, true ) as $after ) {
		$cases[] = array( 'native', $fault, $after );
	}
}
foreach ( array( '', false, null, 1, array(), 'previous-cache', 'unpersisted-token', 'throw', 'error' ) as $fault ) {
	$cases[] = array( 'cache_invalidation', $fault, false );
}
foreach ( array( 'cache_get_option', 'cache_group', 'cache_object' ) as $family ) {
	foreach ( array( 'wrong-token', 'throw', 'error' ) as $fault ) {
		$cases[] = array( $family, $fault, false );
	}
	foreach ( array( 'active', 'unknown', 'malformed_diagnostic' ) as $state ) {
		$cases[] = array(
			$family,
			static function ( Apply_YouTube_DB $db, callable $normal ) use ( $state ): mixed {
				$result = $normal();
				if ( 'active' === $state ) {
					$db->active = true; } elseif ( 'unknown' === $state ) {
					$db->unknown = true; } else {
						$db->last_error = array(); }
					return $result;
			},
			false,
		);
	}
}
foreach ( array( 'active', 'unknown', 'malformed_diagnostic' ) as $state ) {
	$cases[] = array(
		'cache_invalidation',
		static function ( Apply_YouTube_DB $db, callable $normal ) use ( $state ): mixed {
			$result = $normal();
			if ( 'active' === $state ) {
				$db->active = true; } elseif ( 'unknown' === $state ) {
				$db->unknown = true; } else {
					$db->last_error = array(); }
				return $result;
		},
		false,
	);
}
foreach ( array( 'direct', 'apply', 'restore' ) as $operation ) {
	foreach ( $cases as list( $family, $fault, $after ) ) {
		$db   = completion_reset();
		$plan = apply_plan();
		if ( 'direct' !== $operation ) {
			plan_assert( is_array( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ) ), 'shared cache-fault core setup' );
			if ( 'restore' === $operation ) {
				plan_assert( is_array( Free_Library_YouTube_Conversion_Apply::restore( $plan, 7 ) ), 'shared inverse cache-fault setup' );
			}
		}
		$before = completion_core( $db );
		if ( 'native' === $family ) {
			completion_native_fault( $db, $fault, $after ); } else {
			$GLOBALS['completion_faults'][ $family ] = array( $fault ); }
			$db->events = array();
			$result     = 'direct' === $operation ? Free_Library_Public_Cache_Completion::complete() : Free_Library_YouTube_Conversion_Command::$operation( $plan, 7 );
			plan_assert( 'direct' === $operation ? false === $result : is_array( $result ) && $result['committed'] && $result['followup_required'] && false === $result['cache_completed'], 'uncertain cache proof retains confirmed core success' );
			plan_assert( completion_core( $db ) === $before && ! $db->suppressed && $GLOBALS['completion_bumps'] <= 1 && ! array_intersect( array( 'item_update', 'version_insert', 'version_delete', 'receipt_insert', 'rollback' ), $db->events ), 'uncertain completion never rewrites core/receipts or takes over SQL' );
			$events   = $db->events;
			$failed   = 'native' === $family ? 'receipt_read' : $family;
			$position = array_search( $failed, $events, true );
			if ( 'native' !== $family ) {
				plan_assert( ! array_intersect( array( 'cache_group', 'cache_object' ), array_slice( $events, $position + 1 ) ), 'first uncertain effect stops later cache work' );
			}
	}
}

foreach ( array( 'apply', 'restore' ) as $operation ) {
	$db   = completion_reset();
	$plan = apply_plan();
	if ( 'restore' === $operation ) {
		plan_assert( is_array( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ) ), 'inverse failed cache setup' ); }
	$GLOBALS['completion_faults']['cache_object'] = array( false );
	$result                                       = Free_Library_YouTube_Conversion_Command::$operation( $plan, 7 );
	plan_assert( is_array( $result ) && $result['committed'] && ! $result['cache_completed'] && $result['followup_required'], 'cache failure after new confirmed commit remains finite successful core output' );
	$once       = completion_core( $db );
	$db->events = array();
	$retry      = Free_Library_YouTube_Conversion_Command::$operation( $plan, 7 );
	plan_assert( is_array( $retry ) && $retry['replay'] && $retry['cache_completed'] && ! $retry['followup_required'] && completion_core( $db ) === $once && ! array_intersect( array( 'item_update', 'version_insert', 'version_delete', 'receipt_insert' ), $db->events ), 'retry recovers cache completion through durable core reproof alone' );
}
foreach ( array( 'apply', 'restore' ) as $operation ) {
	foreach ( array( 'input', 'admin', 'authority', 'drift' ) as $damage ) {
		$db   = completion_reset();
		$plan = apply_plan();
		if ( 'restore' === $operation || 'drift' === $damage ) {
			plan_assert( is_array( Free_Library_YouTube_Conversion_Apply::apply( $plan, 7 ) ), 'core refusal completion setup' ); }
		if ( 'input' === $damage ) {
			$plan['extra'] = true; } elseif ( 'admin' === $damage ) {
			$GLOBALS['plan_admin'] = false; } elseif ( 'authority' === $damage ) {
				$GLOBALS['plan_authority'] = false; } else {
				$db->versions[200]['source_metadata'] = 'drift'; }
				$before = completion_core( $db );
				$core   = Free_Library_YouTube_Conversion_Apply::$operation( $plan, 7 );
				$result = Free_Library_YouTube_Conversion_Command::$operation( $plan, 7 );
				plan_assert( $result instanceof WP_Error && $core instanceof WP_Error && $core->get_error_code() === $result->get_error_code() && $core->get_error_data() === $result->get_error_data() && $core->get_error_message() === $result->get_error_message() && 0 === $GLOBALS['completion_bumps'] && completion_core( $db ) === $before, 'core invalid/denied/drift envelope passes through without cache work' );
	}
}
foreach ( array( 'missing', 'active', 'unknown', 'suppressed' ) as $entry ) {
	$db = completion_reset();
	if ( 'missing' === $entry ) {
		unset( $db->receipts['free_library_public_cache_version'] ); } elseif ( 'active' === $entry ) {
		$db->active = true; } elseif ( 'unknown' === $entry ) {
			$db->unknown = true; } else {
			$db->suppressed = true; }
			$db->events = array();
			$result     = Free_Library_Public_Cache_Completion::complete();
			plan_assert( in_array( $entry, array( 'missing', 'suppressed' ), true ) === $result && ( in_array( $entry, array( 'missing', 'suppressed' ), true ) ? 1 : 0 ) === $GLOBALS['completion_bumps'] && ! array_intersect( array( 'start', 'commit', 'rollback' ), $db->events ) && ( 'suppressed' === $entry ) === $db->suppressed, 'fixed admission allows native absence, restores prior suppression and leaves borrowed/unknown SQL alone' );
}

$completion_owner_cases = array();
foreach ( array( 'cache_invalidation', 'cache_get_option', 'cache_group', 'cache_object' ) as $family ) {
	foreach ( array( false, true ) as $entry_suppressed ) {
		$completion_owner_cases[] = array( $family, $entry_suppressed, false );
	}
}
foreach ( array( false, true ) as $after_native_read ) {
	$completion_owner_cases[] = array( 'native', false, $after_native_read );
}
foreach ( $completion_owner_cases as list( $family, $entry_suppressed, $after_native_read ) ) {
	$db                       = completion_reset();
	$db->suppressed           = $entry_suppressed;
	$db->events               = array();
	$before_core              = completion_core( $db );
	$replacement              = clone $db;
	$replacement->events      = array();
	$replacement->suppressed  = ! $entry_suppressed;
	$replacement->active      = true;
	$replacement->last_error  = 'replacement-owned diagnostic sentinel';
	$replacement->last_result = array( 'replacement_result_sentinel' => true );
	$replacement_before       = array(
		'core'        => completion_core( $replacement ),
		'suppressed'  => $replacement->suppressed,
		'active'      => $replacement->active,
		'unknown'     => $replacement->unknown,
		'last_error'  => $replacement->last_error,
		'last_result' => $replacement->last_result,
		'events'      => $replacement->events,
	);
	$callback_snapshot        = null;
	$replacement_fault        = static function ( Apply_YouTube_DB $original, callable $normal ) use ( $replacement, &$callback_snapshot ): mixed {
		$result            = $normal();
		$callback_snapshot = array(
			'events' => $original->events,
			'core'   => completion_core( $original ),
		);
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The fixture swaps wpdb after the selected native callback.
		$GLOBALS['wpdb'] = $replacement;
		return $result;
	};
	if ( 'native' === $family ) {
		completion_native_fault( $db, $replacement_fault, $after_native_read );
	} else {
		$GLOBALS['completion_faults'][ $family ] = array( $replacement_fault );
	}
	try {
		$result = Free_Library_Public_Cache_Completion::complete();
	} finally {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the fixture connection between isolated ownership cases.
		$GLOBALS['wpdb'] = $db;
	}
	$case_label = 'native' === $family
		? 'native option read at ' . ( $after_native_read ? 'after' : 'before' )
		: $family;
	plan_assert( $entry_suppressed === $db->suppressed, 'global replacement after ' . $case_label . ' restores the original suppression owner.' );
	plan_assert( false === $result, 'global replacement after ' . $case_label . ' rejects cache completion.' );
	$replacement_after = array(
		'core'        => completion_core( $replacement ),
		'suppressed'  => $replacement->suppressed,
		'active'      => $replacement->active,
		'unknown'     => $replacement->unknown,
		'last_error'  => $replacement->last_error,
		'last_result' => $replacement->last_result,
		'events'      => $replacement->events,
	);
	plan_assert(
		$replacement_before === $replacement_after && array() === $replacement->events,
		'global replacement after ' . $case_label . ' remains unprobed and uncontrolled.'
	);
	$expected_bumps = 'native' === $family && ! $after_native_read ? 0 : 1;
	plan_assert(
		is_array( $callback_snapshot )
			&& $callback_snapshot['events'] === $db->events
			&& ! array_intersect( array( 'start', 'commit', 'rollback' ), $db->events )
			&& $callback_snapshot['core'] === $before_core
			&& completion_core( $db ) === $before_core
			&& $expected_bumps === $GLOBALS['completion_bumps'],
		'original effects stop at the replacement callback without changing persistent core state at ' . $case_label . '.'
	);
}

echo esc_html( 'YouTube conversion completion regression passed: ' . $GLOBALS['plan_assertions'] . ' assertions including retained core protocol.' ) . "\n";
