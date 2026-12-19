<?php
/**
 * Deterministic outbox lease, access and per-channel behavior without transports.
 *
 * @package FreeLibraryTests
 */

define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );

/** Finite native-style error double. */
class WP_Error {
	/**
	 * Retain finite native-style error fields.
	 *
	 * @param string $code Fixture code.
	 * @param string $message Fixture message.
	 * @param array  $data Fixture data.
	 */
	public function __construct( public string $code, public string $message, public array $data ) {}
}
/** Existing enabled WordPress recipient double. */
class WP_User {
	/**
	 * Fixture ID.
	 *
	 * @var int
	 */
	public int $ID = 11;
	/**
	 * Fixture spam.
	 *
	 * @var string
	 */
	public string $spam = '0';
	/**
	 * Fixture deleted.
	 *
	 * @var string
	 */
	public string $deleted = '0';
	/**
	 * Fixture user status.
	 *
	 * @var string
	 */
	public string $user_status = '0';
}
/**
 * Recognize only the fixture native error.
 *
 * @param mixed $value Fixture value.
 * @return bool
 */
function is_wp_error( mixed $value ): bool {
	return $value instanceof WP_Error;
}
/**
 * Return the selected current recipient.
 *
 * @param int $id Fixture id.
 * @return mixed
 */
function get_userdata( int $id ): mixed {
	nq_assert( 11 === $id, 'The recipient lookup uses the exact invitation user.' );
	return $GLOBALS['nq_user'];
}
/**
 * Parse the canonical URL in this isolated core double.
 *
 * @param string $url Fixture url.
 * @return array|false
 */
function wp_parse_url( string $url ): array|false {
	return parse_url( $url );
}
/**
 * Return the configured installation origin.
 *
 * @param string $path Fixture path.
 * @return string
 */
function home_url( string $path ): string {
	nq_assert( '/' === $path, 'Origin lookup requests the installation root.' );
	return 'https://library.example/';
}
/**
 * Return the current canonical item URL.
 *
 * @param string $slug Fixture slug.
 * @return string
 */
function free_library_get_item_permalink( string $slug ): string {
	nq_assert( 'test' === $slug || '1984' === $slug, 'Canonical URL helpers receive the current entity slug.' );
	return '1984' === $slug ? '' : $GLOBALS['nq_url'];
}
/**
 * Build a numeric or normal item link from its slug without an ID lookup.
 *
 * @param string $slug Fixture slug.
 * @return string
 */
function free_library_get_item_permalink_from_slug( string $slug ): string {
	nq_assert( 'test' === $slug || '1984' === $slug, 'Slug URL helpers receive the current entity slug.' );
	return '1984' === $slug ? 'https://library.example/library/item/1984/' : $GLOBALS['nq_url'];
}
/**
 * Return the current canonical collection URL.
 *
 * @param string $slug Fixture slug.
 * @return string
 */
function free_library_get_collection_permalink( string $slug ): string {
	nq_assert( 'test' === $slug, 'Canonical URL helpers receive the current entity slug.' );
	return $GLOBALS['nq_url'];
}
/**
 * Generate deterministic distinct lease UUIDs.
 *
 * @return string
 */
function wp_generate_uuid4(): string {
	return sprintf( '00000000-0000-4000-8000-%012d', ++$GLOBALS['nq_uuid'] );
}
/**
 * Record explicit worker registration.
 *
 * @param mixed ...$args Fixture args.
 * @return void
 */
function __( string $text, string $domain = '' ): string {
	unset( $domain );
	return ! empty( $GLOBALS['nq_translate'] ) ? '[translated] ' . $text : $text;
}

function add_action( mixed ...$args ): void {
	$GLOBALS['nq_hooks'][] = $args;
}
/**
 * Record explicit schedule registration.
 *
 * @param mixed ...$args Fixture args.
 * @return void
 */
function add_filter( mixed ...$args ): void {
	$GLOBALS['nq_hooks'][] = $args;
}
/**
 * Inspect separate recurring and immediate event identities.
 *
 * @param string $hook Fixture hook.
 * @param array  $args Fixture args.
 * @return int|false
 */
function wp_next_scheduled( string $hook, array $args = array() ): int|false {
	nq_assert( 'free_library_process_share_notifications' === $hook, 'Only the finite worker hook is scheduled.' );
	return $GLOBALS['nq_schedule'][ array() === $args ? '[]' : '["wakeup"]' ] ?? false;
}
/**
 * Record the recurring recovery sweep.
 *
 * @param int    $when Fixture when.
 * @param string $schedule Fixture schedule.
 * @param string $hook Fixture hook.
 * @return bool
 */
function wp_schedule_event( int $when, string $schedule, string $hook ): bool {
	nq_assert( 'free_library_share_notifications' === $schedule && 'free_library_process_share_notifications' === $hook, 'Recovery scheduling uses the finite interval and hook.' );
	$GLOBALS['nq_schedule']['[]'] = $when;
	return true;
}
/**
 * Record one immediate or retry wakeup.
 *
 * @param int    $when Fixture when.
 * @param string $hook Fixture hook.
 * @param array  $args Fixture args.
 * @return bool
 */
function wp_schedule_single_event( int $when, string $hook, array $args ): bool {
	nq_assert( array( 'wakeup' ) === $args && 'free_library_process_share_notifications' === $hook, 'Single-event scheduling uses the finite wakeup tuple.' );
	$GLOBALS['nq_schedule']['["wakeup"]'] = $when;
	return true;
}
/**
 * Replace a later wakeup with an earlier one.
 *
 * @param int    $when Fixture when.
 * @param string $hook Fixture hook.
 * @param array  $args Fixture args.
 * @return bool
 */
function wp_unschedule_event( int $when, string $hook, array $args ): bool {
	nq_assert( array( 'wakeup' ) === $args && 'free_library_process_share_notifications' === $hook && $when > 0, 'Only the exact finite wakeup is unscheduled.' );
	unset( $GLOBALS['nq_schedule']['["wakeup"]'] );
	return true;
}
/** Passive canonical-name map without schema methods. */
class Free_Library_Database {
	/**
	 * Resolve the passive table-map fixture.
	 *
	 * @return self
	 */
	public static function instance(): self {
		return new self();
	}
	/**
	 * Resolve one admitted finite table key.
	 *
	 * @param string $key Fixture key.
	 * @return string
	 */
	public function get_table_name( string $key ): string {
		nq_assert( in_array( $key, array( 'share_notifications', 'shared_access', 'items', 'collections' ), true ), 'Only finite canonical table keys are resolved.' );
		return 'wp_' . $key;
	}
}
/** Explicit-principal policy observer. */
class Free_Library_Policy_Service {
	/**
	 * Observe explicit item recipient and empty credential.
	 *
	 * @param object $item Fixture item.
	 * @param string $token Fixture token.
	 * @param int    $recipient Fixture recipient.
	 * @return array
	 */
	public static function decide_item_metadata_view( object $item, string $token, int $recipient ): array {
		nq_assert( '' === $token && 11 === $recipient && '42' === $item->id, 'Item policy uses the explicit recipient with no credential.' );
		return $GLOBALS['nq_policy'];
	}
	/**
	 * Observe explicit collection recipient and empty credential.
	 *
	 * @param object $item Fixture item.
	 * @param string $token Fixture token.
	 * @param array  $context Fixture context.
	 * @return array
	 */
	public static function decide_collection_metadata_view( object $item, string $token, array $context ): array {
		nq_assert( '42' === $item->id && '' === $token && array( 'principal_id' => 11 ) === $context, 'Collection policy uses only the explicit recipient context.' );
		return $GLOBALS['nq_policy'];
	}
}
/** Prepared-SQL and lease compare-and-swap model. */
class wpdb {
	/**
	 * Fixture last error.
	 *
	 * @var mixed
	 */
	public mixed $last_error = '';
	/**
	 * Fixture suppressed.
	 *
	 * @var bool
	 */
	public bool $suppressed = false;
	/**
	 * Fixture jobs.
	 *
	 * @var array
	 */
	public array $jobs = array();
	/**
	 * Fixture grants.
	 *
	 * @var array
	 */
	public array $grants = array();
	/**
	 * Fixture entities.
	 *
	 * @var array
	 */
	public array $entities = array();
	/**
	 * Fixture prepared.
	 *
	 * @var array
	 */
	public array $prepared = array();
	/**
	 * Fixture reads.
	 *
	 * @var array
	 */
	public array $reads = array();
	/**
	 * Fixture writes.
	 *
	 * @var array
	 */
	public array $writes = array();
	/**
	 * Fixture conflict.
	 *
	 * @var bool
	 */
	public bool $conflict = false;
	/**
	 * Fixture malformed.
	 *
	 * @var bool
	 */
	public bool $malformed = false;
	/**
	 * Fixture diagnostic.
	 *
	 * @var bool
	 */
	public bool $diagnostic = false;
	/**
	 * Fixture throw.
	 *
	 * @var bool
	 */
	public bool $throw = false;
	/**
	 * Fixture channel failure.
	 *
	 * @var bool
	 */
	public bool $channel_failure = false;
	/**
	 * Fixture lose lease.
	 *
	 * @var bool
	 */
	public bool $lose_lease = false;
		/**
		 * Preserve and restore native diagnostic suppression.
		 *
		 * @param bool $value Fixture value.
		 * @return bool
		 */
	public function suppress_errors( bool $value ): bool {
		$old              = $this->suppressed;
		$this->suppressed = $value;
		return $old;
	}
	/**
	 * Retain exact SQL templates and bound values.
	 *
	 * @param string $template Fixture template.
	 * @param mixed  ...$values Fixture values.
	 * @return string
	 */
	public function prepare( string $template, mixed ...$values ): string {
		$key                    = 'q' . count( $this->prepared );
		$this->prepared[ $key ] = array( $template, $values );
		return $key;
	}
	/**
	 * Interpret bounded native reads and selected malformed responses.
	 *
	 * @param string $sql Fixture sql.
	 * @param string $format Fixture format.
	 * @return mixed
	 * @throws RuntimeException For a selected native-read fault.
	 */
	public function get_results( string $sql, string $format ): mixed {
		nq_assert( ARRAY_A === $format, 'Every read requests native associative rows.' );
		[ $template, $args ] = $this->prepared[ $sql ];
		$this->reads[]       = $template;
		if ( $this->throw ) {
			throw new RuntimeException( 'synthetic private failure' );
		}
		if ( $this->diagnostic ) {
			$this->last_error = 'synthetic private diagnostic';
		}
		if ( $this->malformed ) {
			return array( array( 'id' => 'overflow000' ) );
		}
		if ( str_contains( $template, 'INNER JOIN' ) ) {
			$grant = $this->grants[ $args[2] ] ?? null;
			$job   = $this->jobs[ $args[2] ] ?? null;
			return null === $grant || null === $job ? array() : array( $grant + array( 'sender_id' => $job['sender_id'] ) );
		}
		if ( 'wp_shared_access' === $args[0] ) {
			return isset( $this->grants[ $args[1] ] ) ? array( $this->grants[ $args[1] ] ) : array();
		}
		if ( in_array( $args[0], array( 'wp_items', 'wp_collections' ), true ) ) {
			return $this->entities;
		}
		if ( str_contains( $template, 'WHERE id = %d' ) ) {
			if ( $this->lose_lease && isset( $this->jobs[ $args[1] ] ) ) {
				$this->jobs[ $args[1] ]['lease_token'] = 'competitor';
			}
			return isset( $this->jobs[ $args[1] ] ) ? array( $this->jobs[ $args[1] ] ) : array();
		}
		$rows = array_values( array_filter( $this->jobs, static fn( array $row ): bool => in_array( $row['state'], array( 'pending', 'processing' ), true ) ) );
		if ( str_contains( $template, 'LIMIT 25' ) ) {
			$rows = array_values( array_filter( $rows, static fn( array $row ): bool => 'pending' === $row['state'] ? $row['next_attempt_at'] <= $args[1] : $row['lease_until'] <= $args[2] ) );
			usort( $rows, static fn( array $a, array $b ): int => array( $a['next_attempt_at'], $a['id'] ) <=> array( $b['next_attempt_at'], $b['id'] ) );
			return array_slice( $rows, 0, 25 );
		}
		usort( $rows, static fn( array $a, array $b ): int => ( 'processing' === $a['state'] ? $a['lease_until'] : $a['next_attempt_at'] ) <=> ( 'processing' === $b['state'] ? $b['lease_until'] : $b['next_attempt_at'] ) );
		return array_slice( $rows, 0, 1 );
	}
	/**
	 * Apply the selected conditional native lease or channel write.
	 *
	 * @param string $sql Fixture sql.
	 * @return mixed
	 * @throws RuntimeException For a selected native-write fault.
	 */
	public function query( string $sql ): mixed {
		[ $template, $args ] = $this->prepared[ $sql ];
		$this->writes[]      = $template;
		if ( $this->throw ) {
			throw new RuntimeException( 'synthetic private failure' );
		}
		if ( $this->diagnostic ) {
			$this->last_error = 'synthetic private diagnostic';
			return false;
		}
		if ( str_contains( $template, 'attempts = attempts + 1' ) ) {
			$id  = $args[3];
			$row = $this->jobs[ $id ];
			if ( $this->conflict || (int) $row['attempts'] !== $args[4] || ( 'pending' === $row['state'] ? $row['next_attempt_at'] > $args[5] : $row['lease_until'] > $args[6] ) ) {
				return 0;
			}
			$this->jobs[ $id ] = array_replace(
				$row,
				array(
					'state'       => 'processing',
					'attempts'    => (int) $row['attempts'] + 1,
					'lease_token' => $args[1],
					'lease_until' => $args[2],
				)
			);
			return 1;
		}
		if ( str_contains( $template, "SET state = 'failed'" ) ) {
			$this->jobs[ $args[1] ]['state']       = 'failed';
			$this->jobs[ $args[1] ]['lease_token'] = null;
			$this->jobs[ $args[1] ]['lease_until'] = null;
			return 1;
		}
		$channel = str_contains( $template, 'SET %i' );
		$id      = $args[3];
		$row     = $this->jobs[ $id ];
		if ( 'processing' !== $row['state'] || $row['lease_token'] !== $args[4] || $row['lease_until'] <= $args[5] ) {
			return 0;
		}
		if ( $channel ) {
			if ( $this->channel_failure ) {
				return false;
			}
			nq_assert( 'pending' === $row[ $args[1] ], 'Only pending channels are written.' );
			$this->jobs[ $id ][ $args[1] ] = $args[2];
		} else {
			$this->jobs[ $id ] = array_replace(
				$row,
				array(
					'state'           => $args[1],
					'next_attempt_at' => $args[2],
					'lease_token'     => null,
					'lease_until'     => null,
				)
			);
		}
		return 1;
	}
}

/** Fake parent adapter: all host/standalone selection lives here. */
class Free_Library_Share_Notification_Delivery {
	/**
	 * Re-resolve current access before observing a parent transport.
	 *
	 * @param int    $id Fixture id.
	 * @param string $channel Fixture channel.
	 * @return mixed
	 * @throws Throwable For a selected adapter fault.
	 */
	public static function deliver( int $id, string $channel ): mixed {
		global $wpdb;
		$context = Free_Library_Share_Notification_Access::resolve( $id );
		if ( is_wp_error( $context ) ) {
			return 'retry';
		}
		if ( null === $context ) {
			return 'cancelled';
		}
		$GLOBALS['nq_calls'][] = array( $id, $channel, $GLOBALS['nq_host'] );
		if ( count( $GLOBALS['nq_calls'] ) > 1 ) {
			$previous = $GLOBALS['nq_calls'][ count( $GLOBALS['nq_calls'] ) - 2 ];
			if ( $previous[0] === $id && in_array( $GLOBALS['nq_answers'][ $previous[1] ] ?? 'sent', array( 'sent', 'skipped' ), true ) ) {
				nq_assert( 'pending' !== $wpdb->jobs[ $id ][ $previous[1] . '_status' ], 'A successful prior channel is durable before the next channel.' );
			}
		}
		$answer = $GLOBALS['nq_answers'][ $channel ] ?? 'sent';
		if ( isset( $GLOBALS['nq_after'] ) && is_callable( $GLOBALS['nq_after'] ) ) {
			( $GLOBALS['nq_after'] )( $id, $channel );
		}
		if ( $answer instanceof Throwable ) {
			throw $answer;
		}
		return $answer;
	}
}
require_once __DIR__ . '/../free-library/includes/core/class-free-library-share-notification-store.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-share-notification-access.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-share-notification-queue.php';
/**
 * Fail on a bounded acceptance invariant.
 *
 * @param bool   $value Fixture value.
 * @param string $message Fixture message.
 * @return void
 * @throws RuntimeException When a behavioral invariant fails.
 */
function nq_assert( bool $value, string $message ): void {
	$GLOBALS['nq_assertions'] = ( $GLOBALS['nq_assertions'] ?? 0 ) + 1;
	if ( ! $value ) {
		throw new RuntimeException( $message );
	}
}
/**
 * Execute the production worker body against one fixed UTC clock.
 *
 * The public cron callback captures time() and delegates to this same body.
 * Reflection avoids adding a production test hook or changing the cron ABI.
 *
 * @return void
 */
function nq_process(): void {
	$method = new ReflectionMethod( Free_Library_Share_Notification_Queue::class, 'run' );
	$method->invoke( null, 1800000000 );
}

/**
 * Create a complete pending identifier-only event.
 *
 * @param int $id Fixture id.
 * @return array
 */
function nq_job( int $id = 1 ): array {
	return array(
		'id'              => (string) $id,
		'sender_id'       => '7',
		'created_at'      => '2026-01-01 00:00:00',
		'state'           => 'pending',
		'attempts'        => '0',
		'next_attempt_at' => '2026-01-01 00:00:00',
		'lease_token'     => null,
		'lease_until'     => null,
		'email_status'    => 'pending',
		'in_app_status'   => 'pending',
		'push_status'     => 'pending',
	);
}
/**
 * Create a fresh deterministic database and host-adapter context.
 *
 * @param int $count Fixture count.
 * @return wpdb
 */
function nq_reset( int $count = 1 ): wpdb {
	$GLOBALS['nq_after']    = null;
	$GLOBALS['nq_uuid']     = 0;
	$GLOBALS['nq_hooks']    = array();
	$GLOBALS['nq_schedule'] = array();
	$GLOBALS['nq_calls']    = array();
	$GLOBALS['nq_answers']  = array();
	$GLOBALS['nq_user']     = new WP_User();
	$GLOBALS['nq_url']      = 'https://library.example/library/item/test/';
	$GLOBALS['nq_policy']   = array( 'allowed' => true );
	$GLOBALS['nq_host']     = 'network';
	$db                     = new wpdb();
	$GLOBALS['wpdb']        = $db;
	for ( $id = 1; $id <= $count; ++$id ) {
		$db->jobs[ $id ]   = nq_job( $id );
		$db->grants[ $id ] = array(
			'id'          => (string) $id,
			'entity_type' => 'item',
			'entity_id'   => '42',
			'user_id'     => '11',
		);
	}
	$db->entities = array(
		array(
			'id'            => '42',
			'title'         => 'Canonical title',
			'slug'          => 'test',
			'sharing_token' => 'synthetic-secret',
			'content'       => 'not notification context',
		),
	);
	return $db;
}

$db = nq_reset();
nq_assert( array() === $GLOBALS['nq_hooks'] && array() === $GLOBALS['nq_schedule'], 'Declaration inclusion registers nothing and schedules nothing.' );
Free_Library_Share_Notification_Queue::register_hooks();
nq_assert( 2 === count( $GLOBALS['nq_hooks'] ), 'Explicit registration installs one worker and one interval filter.' );
$GLOBALS['nq_translate'] = true;
$nq_schedules            = Free_Library_Share_Notification_Queue::schedules( array() );
$GLOBALS['nq_translate'] = false;
nq_assert( '[translated] Free Library share notifications' === ( $nq_schedules['free_library_share_notifications']['display'] ?? null ), 'The recovery sweep label reaches translators.' );
nq_assert( Free_Library_Share_Notification_Queue::ensure_schedule() && Free_Library_Share_Notification_Queue::kick() && Free_Library_Share_Notification_Queue::kick() && 2 === count( $GLOBALS['nq_schedule'] ), 'Immediate wakeups dedupe separately from the recurring recovery sweep.' );
$context = Free_Library_Share_Notification_Access::resolve( 1 );
nq_assert( array( 'grant_id', 'entity_type', 'entity_id', 'recipient_id', 'sender_id', 'title', 'url' ) === array_keys( $context ) && 'Canonical title' === $context['title'], 'Access context contains only exact IDs and canonical title/link.' );
$GLOBALS['nq_answers'] = array(
	'email'  => 'sent',
	'in_app' => 'retry',
	'push'   => 'skipped',
);
nq_process();
nq_assert( 'pending' === $db->jobs[1]['state'] && 'sent' === $db->jobs[1]['email_status'] && 'pending' === $db->jobs[1]['in_app_status'] && 'skipped' === $db->jobs[1]['push_status'] && 1 === $db->jobs[1]['attempts'], 'One failed channel leaves only itself pending while independent channels persist.' );
nq_assert( strtotime( $db->jobs[1]['next_attempt_at'] . ' UTC' ) >= 1800000000 + 29, 'First retry is delayed thirty seconds.' );
$db->jobs[1]['next_attempt_at']  = '2026-01-01 00:00:00';
$GLOBALS['nq_answers']['in_app'] = 'sent';
$GLOBALS['nq_calls']             = array();
nq_process();
nq_assert( 'complete' === $db->jobs[1]['state'] && array( array( 1, 'in_app', 'network' ) ) === $GLOBALS['nq_calls'], 'Retries never deliver stored sent or skipped channels again.' );
nq_process();
nq_assert( 1 === count( $GLOBALS['nq_calls'] ), 'Terminal witnesses prevent automatic replay.' );
foreach ( array( array( 'malformed' => true ), new RuntimeException( 'synthetic adapter failure' ) ) as $answer ) {
	$db                    = nq_reset();
	$GLOBALS['nq_answers'] = array(
		'email'  => $answer,
		'in_app' => 'skipped',
		'push'   => 'sent',
	);
	nq_process();
	nq_assert( 'pending' === $db->jobs[1]['state'] && 'pending' === $db->jobs[1]['email_status'] && 'skipped' === $db->jobs[1]['in_app_status'] && 'sent' === $db->jobs[1]['push_status'], 'Unexpected and throwing adapter replies retry without blocking independent channels.' );
}
$db                  = nq_reset();
$GLOBALS['nq_after'] = static function ( int $id, string $channel ) use ( $db ): void {
	if ( 'email' === $channel ) {
		unset( $db->grants[ $id ] );
	} };
nq_process();
nq_assert( 'cancelled' === $db->jobs[1]['state'] && 'sent' === $db->jobs[1]['email_status'] && 'pending' === $db->jobs[1]['in_app_status'] && 1 === count( $GLOBALS['nq_calls'] ), 'A revocation between channels is re-resolved and stops later delivery.' );
$db                 = nq_reset();
$GLOBALS['nq_host'] = 'standalone';
nq_process();
nq_assert( 'complete' === $db->jobs[1]['state'] && 'standalone' === $GLOBALS['nq_calls'][0][2], 'The same worker delegates standalone delivery to its parent adapter.' );
foreach ( array( 'revoked', 'missing', 'spam', 'deleted', 'disabled', 'self', 'no_access', 'missing_entity' ) as $case ) {
	$db = nq_reset();
	if ( 'revoked' === $case ) {
		$db->grants = array();
	}
	if ( 'missing' === $case ) {
		$GLOBALS['nq_user'] = false;
	}
	if ( in_array( $case, array( 'spam', 'deleted' ), true ) ) {
		$GLOBALS['nq_user']->$case = '1';
	}
	if ( 'disabled' === $case ) {
		$GLOBALS['nq_user']->user_status = '1';
	}
	if ( 'self' === $case ) {
		$db->jobs[1]['sender_id'] = '11';
	}
	if ( 'no_access' === $case ) {
		$GLOBALS['nq_policy'] = array( 'allowed' => false );
	}
	if ( 'missing_entity' === $case ) {
		$db->entities = array();
	}
	nq_process();
	nq_assert( 'cancelled' === $db->jobs[1]['state'] && array() === $GLOBALS['nq_calls'], 'Gone or ineligible recipients cancel before any transport: ' . $case );
}
foreach ( array( 'https://evil.example/library/', 'https://library.example/?token=secret', 'https://library.example/#secret', 'https://u:p@library.example/library/', 'javascript:alert(1)', '/relative' ) as $url ) {
	$db                = nq_reset();
	$GLOBALS['nq_url'] = $url;
	nq_assert( is_wp_error( Free_Library_Share_Notification_Access::resolve( 1 ) ), 'Unsafe canonical URLs fail closed.' );
}
foreach ( array( 'malformed', 'diagnostic', 'throw' ) as $case ) {
	$db        = nq_reset();
	$db->$case = true;
	nq_process();
	nq_assert( array() === $GLOBALS['nq_calls'] && 'pending' === $db->jobs[1]['state'] && ! $db->suppressed && '' === $db->last_error, 'Failed native reads cannot authorize delivery or leak diagnostics.' );
	nq_assert( is_wp_error( Free_Library_Share_Notification_Access::resolve( 1 ) ), 'Access dependency errors remain retryable.' );
}
$db           = nq_reset();
$db->conflict = true;
nq_process();
nq_assert( array() === $GLOBALS['nq_calls'] && 0 === (int) $db->jobs[1]['attempts'], 'A lost compare-and-swap claim never delivers.' );
$db             = nq_reset();
$db->lose_lease = true;
nq_process();
nq_assert( array() === $GLOBALS['nq_calls'], 'A mismatched readback lease never delivers.' );
$db                  = nq_reset();
$db->channel_failure = true;
nq_process();
nq_assert( 1 === count( $GLOBALS['nq_calls'] ) && 'processing' === $db->jobs[1]['state'], 'Failed success persistence stops later channels and leaves the lease for recovery.' );
$db                    = nq_reset();
$GLOBALS['nq_answers'] = array(
	'email'  => 'retry',
	'in_app' => 'skipped',
	'push'   => 'skipped',
);
for ( $attempt = 1; $attempt <= 5; ++$attempt ) {
	$db->jobs[1]['next_attempt_at'] = '2026-01-01 00:00:00';
	$GLOBALS['nq_calls']            = array();
	nq_process();
	nq_assert( $attempt === $db->jobs[1]['attempts'], 'Each claimed attempt increments once.' );
	nq_assert( strtotime( $db->jobs[1]['next_attempt_at'] . ' UTC' ) >= 1800000000 + min( 240, 30 * 2 ** ( $attempt - 1 ) ) - 1, 'Retry uses bounded exponential delay.' );
}
nq_assert( 'failed' === $db->jobs[1]['state'], 'The fifth automatic failure is terminal.' );
$GLOBALS['nq_calls'] = array();
nq_process();
nq_assert( array() === $GLOBALS['nq_calls'], 'A failed witness cannot enter an infinite automatic loop.' );
$db    = nq_reset();
$store = new Free_Library_Share_Notification_Store( $db, 1800000000 );
$jobs  = $store->claim();
nq_assert( 1 === count( $jobs ) && '2027-01-15 08:15:00' === $jobs[0]['lease_until'], 'Claims carry exactly a fifteen-minute lease on the injected clock.' );
$db->jobs[1]['email_status'] = 'sent';
$store                       = new Free_Library_Share_Notification_Store( $db, 1800000900 );
$jobs                        = $store->claim();
nq_assert( 1 === count( $jobs ) && 2 === $jobs[0]['attempts'] && 'sent' === $jobs[0]['email_status'], 'An expired lease is reclaimed with channel witnesses intact.' );
nq_assert( ! $store->channel( array_replace( $jobs[0], array( 'lease_token' => 'old-worker' ) ), 'push', 'sent' ), 'An old worker cannot persist through the new lease.' );
$db->jobs[1]['attempts']    = '5';
$db->jobs[1]['lease_until'] = '2026-01-01 00:00:00';
$store                      = new Free_Library_Share_Notification_Store( $db, 1800000900 );
nq_assert( array() === $store->claim() && 'failed' === $db->jobs[1]['state'], 'A crashed final attempt becomes terminal after lease expiry.' );
$db = nq_reset( 30 );
nq_process();
nq_assert( 75 === count( $GLOBALS['nq_calls'] ) && 25 === count( array_filter( $db->jobs, static fn( array $job ): bool => 'complete' === $job['state'] ) ), 'One worker invocation claims no more than twenty-five jobs.' );
nq_assert( isset( $GLOBALS['nq_schedule']['["wakeup"]'] ), 'A full bounded batch schedules the remaining jobs.' );
foreach ( array( 0, -1, true, 1.0, '01', '1e2', (string) PHP_INT_MAX . '0' ) as $candidate_id ) {
	nq_assert( false === Free_Library_Share_Notification_Store::positive_id( $candidate_id ), 'Invalid IDs cannot be narrowed into grant incarnations.' );
}
$db                           = nq_reset();
$db->grants[1]['entity_type'] = 'collection';
$GLOBALS['nq_url']            = 'https://library.example/library/collection/test/';
nq_assert( 'collection' === Free_Library_Share_Notification_Access::resolve( 1 )['entity_type'], 'Collection resolution uses the same canonical finite contract.' );
$db                              = nq_reset();
$db->entities[0]['slug']         = '1984';
$numeric_context                 = Free_Library_Share_Notification_Access::resolve( 1 );
nq_assert( is_array( $numeric_context ) && 'https://library.example/library/item/1984/' === $numeric_context['url'], 'Numeric item slugs resolve as slugs in share notification links.' );
echo 'Share notification queue regression passed (' . (int) $GLOBALS['nq_assertions'] . " assertions).\n";
