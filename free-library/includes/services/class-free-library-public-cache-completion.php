<?php
/**
 * Fixed proof of existing public catalogue cache invalidation.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! class_exists( 'Free_Library_Transaction_State' ) ) {
	require_once __DIR__ . '/../core/class-free-library-transaction-state.php';
}

/** Completes only the existing fixed cache operation, outside caller SQL. */
final class Free_Library_Public_Cache_Completion {
	/**
	 * Attempt the fixed invalidation once and prove every admitted cache effect.
	 *
	 * @return bool Whether all fixed effects were verified on idle SQL.
	 */
	public static function complete(): bool {
		global $wpdb;
		$db        = $wpdb;
		$previous  = null;
		$completed = false;
		try {
			self::idle( $db );
			$previous = $db->suppress_errors( true );
			$before   = self::option( $db );
			$token    = self::effect( $db, 'bump' );
			if ( ! is_string( $token ) || '' === $token || ( $before['exists'] && $before['value'] === $token ) ) {
				return false;
			}
			$after = self::option( $db );
			if ( ! $after['exists'] || '' === $after['value'] || ( $before['exists'] && $after['value'] === $before['value'] ) ) {
				return false;
			}
			$admitted_tokens = array( $token, $after['value'] );
			$extra_reads     = 0;
			if ( ! self::admit_token( $db, self::effect( $db, 'option' ), $before, $admitted_tokens, $extra_reads ) ) {
				return false;
			}
			$group = self::effect( $db, 'group' );
			if ( ! is_string( $group ) || ! self::admit_token( $db, self::effect( $db, 'object', $group ), $before, $admitted_tokens, $extra_reads ) ) {
				return false;
			}
			$completed = true;
		} catch ( Throwable $error ) {
			$completed = false;
		} finally {
			if ( null !== $previous ) {
				try {
					$db->suppress_errors( $previous );
					if ( $wpdb !== $db ) {
						$completed = false;
					}
				} catch ( Throwable $error ) {
					$completed = false;
				}
			}
		}
		return $completed;
	}

	/**
	 * Accept an admitted cache token or confirm one observed value with one native read.
	 *
	 * @param wpdb                            $db              Captured WordPress database owner.
	 * @param mixed                           $observed        Observed cached option/object value.
	 * @param array{exists:bool,value:string} $before          Native option before invalidation.
	 * @param array<int,string>               $admitted_tokens Issued or natively observed tokens.
	 * @param int                             $extra_reads     Number of extra native confirmations already used.
	 * @return bool Whether the observation is admitted.
	 */
	private static function admit_token( $db, mixed $observed, array $before, array &$admitted_tokens, int &$extra_reads ): bool {
		if ( ! is_string( $observed ) || '' === $observed || ( $before['exists'] && $observed === $before['value'] ) ) {
			return false;
		}
		if ( in_array( $observed, $admitted_tokens, true ) ) {
			return true;
		}
		if ( 2 <= $extra_reads ) {
			return false;
		}
		++$extra_reads;
		$current = self::option( $db );
		if ( ! $current['exists'] || '' === $current['value'] || ( $before['exists'] && $current['value'] === $before['value'] ) || $current['value'] !== $observed ) {
			return false;
		}
		$admitted_tokens[] = $observed;
		return true;
	}

	/**
	 * Read only the exact native option, without cached or creating getters.
	 *
	 * @param wpdb $db Captured WordPress database owner.
	 * @return array{exists:bool,value:string} Admitted existence/value.
	 * @throws RuntimeException When current native option proof fails.
	 */
	private static function option( $db ): array {
		global $wpdb;
		self::idle( $db );
		$db->last_error  = '';
		$db->last_result = array();
		$sql             = $db->prepare( 'SELECT option_name, option_value FROM %i WHERE option_name=%s LIMIT 2', $db->options, 'free_library_public_cache_version' );
		if ( $wpdb !== $db ) {
			throw new RuntimeException();
		}
		$count    = $db->query( $sql );
		$envelope = get_object_vars( $db );
		self::idle( $db );
		$rows = $envelope['last_result'] ?? null;
		if ( '' !== ( $envelope['last_error'] ?? null ) || ! is_int( $count ) || $count < 0 || $count > 1 || ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) !== $count ) {
			throw new RuntimeException();
		}
		if ( 0 === $count ) {
			return array(
				'exists' => false,
				'value'  => '',
			);
		}
		if ( ! is_object( $rows[0] ) || stdClass::class !== get_class( $rows[0] ) ) {
			throw new RuntimeException();
		}
		$fields = get_object_vars( $rows[0] );
		if ( array( 'option_name', 'option_value' ) !== array_keys( $fields ) || 'free_library_public_cache_version' !== $fields['option_name'] || ! is_string( $fields['option_value'] ) ) {
			throw new RuntimeException();
		}
		return array(
			'exists' => true,
			'value'  => $fields['option_value'],
		);
	}

	/**
	 * Run only the fixed cache effects/proofs, retaining diagnostics before probes.
	 *
	 * @param wpdb   $db Captured WordPress database owner.
	 * @param string $operation Fixed effect/proof selection.
	 * @param string $group Group returned by the existing fixed group helper.
	 * @return mixed Native function result.
	 * @throws RuntimeException When diagnostics or SQL ownership become uncertain.
	 */
	private static function effect( $db, string $operation, string $group = '' ): mixed {
		self::idle( $db );
		$db->last_error = '';
		$result         = match ( $operation ) {
			'bump' => free_library_bump_public_cache_version(),
			'option' => get_option( 'free_library_public_cache_version', '' ),
			'group' => free_library_public_cache_group(),
			'object' => wp_cache_get( 'last_changed', $group ),
			default => throw new RuntimeException(),
		};
		$envelope = get_object_vars( $db );
		self::idle( $db );
		if ( '' !== ( $envelope['last_error'] ?? null ) ) {
			throw new RuntimeException();
		}
		return $result;
	}

	/**
	 * Prove idle SQL without ending any borrowed or uncertain transaction.
	 *
	 * @param wpdb $db Captured WordPress database owner.
	 * @throws RuntimeException When ownership changes or SQL cannot be proved idle.
	 */
	private static function idle( $db ): void {
		global $wpdb;
		if ( $wpdb !== $db || false !== Free_Library_Transaction_State::is_active( $db ) || $wpdb !== $db ) {
			throw new RuntimeException();
		}
	}
}
