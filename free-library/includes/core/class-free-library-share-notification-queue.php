<?php
/**
 * Bounded WP-Cron dispatcher for durable share notification events.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Ordinary scheduling and per-channel dispatch through the parent-owned adapter. */
final class Free_Library_Share_Notification_Queue {
	/**
	 * Register declarations only when explicitly called by the plugin bootloader.
	 *
	 * @return void
	 */
	public static function register_hooks(): void {
		add_action( 'free_library_process_share_notifications', array( self::class, 'process' ) );
		add_filter( 'cron_schedules', array( self::class, 'schedules' ) );
	}

	/**
	 * Add the recovery sweep interval.
	 *
	 * @param array<string,mixed> $schedules Existing intervals.
	 * @return array<string,mixed>
	 */
	public static function schedules( array $schedules ): array {
		$schedules['free_library_share_notifications'] = array(
			'interval' => 300,
			'display'  => __( 'Free Library share notifications', 'free-library' ),
		);
		return $schedules;
	}

	/**
	 * Ensure a recurring recovery event without running schema work.
	 *
	 * @return bool
	 */
	public static function ensure_schedule(): bool {
		try {
			if ( ! function_exists( 'wp_next_scheduled' ) || ! function_exists( 'wp_schedule_event' ) ) {
				return false;
			}
			return false !== wp_next_scheduled( 'free_library_process_share_notifications' ) || true === wp_schedule_event( time() + 300, 'free_library_share_notifications', 'free_library_process_share_notifications' );
		} catch ( Throwable $error ) {
			return false;
		}
	}

	/**
	 * Request a deduplicated immediate wakeup, distinct from the recurring sweep.
	 *
	 * @return bool
	 */
	public static function kick(): bool {
		return self::wake( time() + 1 );
	}

	/**
	 * Schedule one bounded batch or next retry while preserving a sooner wakeup.
	 *
	 * @param int $when UTC timestamp.
	 * @return bool
	 */
	private static function wake( int $when ): bool {
		try {
			if ( ! function_exists( 'wp_next_scheduled' ) || ! function_exists( 'wp_schedule_single_event' ) ) {
				return false;
			}
			$args     = array( 'wakeup' );
			$existing = wp_next_scheduled( 'free_library_process_share_notifications', $args );
			if ( false !== $existing && $existing <= $when ) {
				return true;
			}
			if ( false !== $existing && function_exists( 'wp_unschedule_event' ) ) {
				wp_unschedule_event( $existing, 'free_library_process_share_notifications', $args );
			}
			return true === wp_schedule_single_event( $when, 'free_library_process_share_notifications', $args );
		} catch ( Throwable $error ) {
			return false;
		}
	}

	/**
	 * Deliver only pending channels with persisted success before later channels.
	 *
	 * @return void
	 */
	public static function process(): void {
		self::run( time() );
	}

	/**
	 * Run one batch against a captured UTC clock.
	 *
	 * @param int $now Captured UTC clock.
	 * @return void
	 */
	private static function run( int $now ): void {
		$db = $GLOBALS['wpdb'] ?? null;
		if ( ! $db instanceof wpdb ) {
			return;
		}
		try {
			$store = new Free_Library_Share_Notification_Store( $db, $now );
			$jobs  = $store->claim();
			if ( is_wp_error( $jobs ) ) {
				return;
			}
			foreach ( $jobs as $job ) {
				$state = 'complete';
				$owned = true;
				foreach ( array( 'email', 'in_app', 'push' ) as $channel ) {
					if ( 'pending' !== $job[ $channel . '_status' ] ) {
						continue;
					}
					if ( ! $store->owns( $job ) ) {
						$owned = false;
						break;
					}
					try {
						$result = Free_Library_Share_Notification_Delivery::deliver( (int) $job['id'], $channel );
					} catch ( Throwable $error ) {
						$result = 'retry';
					}
					if ( 'cancelled' === $result ) {
						$state = 'cancelled';
						break;
					}
					if ( in_array( $result, array( 'sent', 'skipped' ), true ) ) {
						if ( ! $store->channel( $job, $channel, $result ) ) {
							$owned = false;
							break;
						}
						$job[ $channel . '_status' ] = $result;
					} else {
						$state = 'retry';
					}
				}
				if ( $owned ) {
					$store->finish( $job, $state );
				}
			}
			$next = $store->next_due();
			if ( is_int( $next ) ) {
				self::wake( max( $now + 1, $next ) );
			}
		} catch ( Throwable $error ) {
			// Durable leases and the recurring sweep recover contained worker failures.
			return;
		}
	}
}
